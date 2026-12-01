<?php
/**
 * Checkout Page
 *
 * Displays the customer's cart order summary and billing/shipping form,
 * pre-filled from user/session data. On submission, atomically creates
 * the order, transfers cart items to order_items, updates stock, clears
 * the cart, and displays confirmation with the generated order ID.
 */

require_once __DIR__ . '/config/session.php';

redirectIfNotLoggedIn();

$pdo = require __DIR__ . '/config/database.php';
$userId = getCurrentUserId();

$errors = [];
$orderPlaced = false;
$placedOrderId = null;
$placedOrderTotal = 0.0;

// Pre-fill user details from session and database
$formData = [
    'name'    => (string) ($_SESSION['user_name'] ?? $_SESSION['name'] ?? ''),
    'email'   => (string) ($_SESSION['user_email'] ?? $_SESSION['email'] ?? ''),
    'phone'   => (string) ($_SESSION['user_phone'] ?? $_SESSION['phone'] ?? ''),
    'address' => '',
    'city'    => '',
    'state'   => '',
    'pincode' => '',
];

try {
    $userStmt = $pdo->prepare('SELECT name, email, phone FROM users WHERE id = ?');
    $userStmt->execute([$userId]);
    $userRecord = $userStmt->fetch();

    if ($userRecord) {
        if ($formData['name'] === '' && !empty($userRecord['name'])) {
            $formData['name'] = $userRecord['name'];
        }
        if ($formData['email'] === '' && !empty($userRecord['email'])) {
            $formData['email'] = $userRecord['email'];
        }
        if ($formData['phone'] === '' && !empty($userRecord['phone'])) {
            $formData['phone'] = $userRecord['phone'];
        }
    }
} catch (PDOException $e) {
    error_log('Failed to load user profile on checkout: ' . $e->getMessage());
}

// Fetch cart items helper
$fetchCartItems = static function (PDO $db, int $uid): array {
    $stmt = $db->prepare(
        'SELECT c.id AS cart_id, c.quantity, p.id AS product_id, p.name, p.price, p.image, p.stock
         FROM cart c
         INNER JOIN products p ON c.product_id = p.id
         WHERE c.user_id = ?
         ORDER BY c.id DESC'
    );
    $stmt->execute([$uid]);
    return $stmt->fetchAll();
};

$cartItems = [];
$cartTotal = 0.0;

try {
    $cartItems = $fetchCartItems($pdo, $userId);
    foreach ($cartItems as &$item) {
        $item['subtotal'] = (float) $item['price'] * (int) $item['quantity'];
        $cartTotal += $item['subtotal'];
    }
    unset($item);
} catch (PDOException $e) {
    error_log('Failed to load cart on checkout: ' . $e->getMessage());
    $errors[] = 'Unable to load your cart items. Please try again.';
}

// Handle checkout form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData['name']    = trim((string) ($_POST['name'] ?? ''));
    $formData['email']   = trim((string) ($_POST['email'] ?? ''));
    $formData['phone']   = trim((string) ($_POST['phone'] ?? ''));
    $formData['address'] = trim((string) ($_POST['address'] ?? ''));
    $formData['city']    = trim((string) ($_POST['city'] ?? ''));
    $formData['state']   = trim((string) ($_POST['state'] ?? ''));
    $formData['pincode'] = trim((string) ($_POST['pincode'] ?? ''));

    if ($formData['name'] === '' || mb_strlen($formData['name']) > 100) {
        $errors[] = 'Please enter your full name (up to 100 characters).';
    }
    if ($formData['email'] === '' || !filter_var($formData['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($formData['email']) > 100) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($formData['phone'] === '' || !preg_match('/^[0-9+\-\s()]{7,15}$/', $formData['phone'])) {
        $errors[] = 'Please enter a valid phone number (7 to 15 characters).';
    }
    if ($formData['address'] === '') {
        $errors[] = 'Please enter your delivery address.';
    }
    if ($formData['city'] === '' || mb_strlen($formData['city']) > 100) {
        $errors[] = 'Please enter your city.';
    }
    if ($formData['state'] === '' || mb_strlen($formData['state']) > 100) {
        $errors[] = 'Please enter your state.';
    }
    if ($formData['pincode'] === '' || !preg_match('/^[A-Za-z0-9\-\s]{4,10}$/', $formData['pincode'])) {
        $errors[] = 'Please enter a valid pincode.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Re-fetch cart items with row lock on products to ensure stock and price consistency
            $lockStmt = $pdo->prepare(
                'SELECT c.id AS cart_id, c.quantity, p.id AS product_id, p.name, p.price, p.stock
                 FROM cart c
                 INNER JOIN products p ON c.product_id = p.id
                 WHERE c.user_id = ?
                 FOR UPDATE'
            );
            $lockStmt->execute([$userId]);
            $lockedItems = $lockStmt->fetchAll();

            if (empty($lockedItems)) {
                $pdo->rollBack();
                $errors[] = 'Your cart is empty. Please add items before placing an order.';
            } else {
                $computedTotal = 0.0;
                foreach ($lockedItems as $lockedItem) {
                    $qty = (int) $lockedItem['quantity'];
                    $stock = (int) $lockedItem['stock'];
                    if ($qty <= 0 || $stock < $qty) {
                        throw new RuntimeException(
                            sprintf(
                                'Insufficient stock for %s (available: %d, requested: %d).',
                                $lockedItem['name'],
                                $stock,
                                $qty
                            )
                        );
                    }
                    $computedTotal += (float) $lockedItem['price'] * $qty;
                }

                $orderStmt = $pdo->prepare(
                    'INSERT INTO orders (user_id, total, status, name, email, phone, address, city, state, pincode)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $orderStmt->execute([
                    $userId,
                    $computedTotal,
                    'pending',
                    $formData['name'],
                    $formData['email'],
                    $formData['phone'],
                    $formData['address'],
                    $formData['city'],
                    $formData['state'],
                    $formData['pincode'],
                ]);

                $newOrderId = (int) $pdo->lastInsertId();

                $orderItemStmt = $pdo->prepare(
                    'INSERT INTO order_items (order_id, product_id, quantity, price)
                     VALUES (?, ?, ?, ?)'
                );
                $stockUpdateStmt = $pdo->prepare(
                    'UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?'
                );

                foreach ($lockedItems as $lockedItem) {
                    $qty = (int) $lockedItem['quantity'];
                    $prodId = (int) $lockedItem['product_id'];
                    $unitPrice = (float) $lockedItem['price'];

                    $orderItemStmt->execute([$newOrderId, $prodId, $qty, $unitPrice]);
                    $stockUpdateStmt->execute([$qty, $prodId, $qty]);

                    if ($stockUpdateStmt->rowCount() === 0) {
                        throw new RuntimeException(
                            sprintf('Stock changed while processing %s. Please try again.', $lockedItem['name'])
                        );
                    }
                }

                $clearCartStmt = $pdo->prepare('DELETE FROM cart WHERE user_id = ?');
                $clearCartStmt->execute([$userId]);

                $pdo->commit();

                $orderPlaced = true;
                $placedOrderId = $newOrderId;
                $placedOrderTotal = $computedTotal;
                $cartItems = [];
                $cartTotal = 0.0;
            }
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Checkout failed: ' . $e->getMessage());
            $errors[] = 'We could not complete your order due to a system error. Please try again.';
        }
    }
}

$pageTitle = 'Checkout - NutraForge';
include __DIR__ . '/includes/header.php';
?>

<section class="container checkout-container">
    <h1 class="page-title">Checkout</h1>

    <?php if ($orderPlaced): ?>
        <div class="alert alert-success order-confirmation" role="status">
            <h2>Order Placed Successfully!</h2>
            <p>
                Thank you, <strong><?php echo htmlspecialchars($formData['name'], ENT_QUOTES, 'UTF-8'); ?></strong>.
                Your order <strong>#<?php echo (int) $placedOrderId; ?></strong> has been received and is now pending.
            </p>
            <p>
                <strong>Order Total:</strong> &#8377;<?php echo number_format($placedOrderTotal, 2); ?>
            </p>
            <div class="checkout-success-actions">
                <a href="/orders.php" class="btn-primary">View My Orders</a>
                <a href="/shop.php" class="btn-secondary">Continue Shopping</a>
            </div>
        </div>
    <?php elseif (empty($cartItems)): ?>
        <div class="empty-cart">
            <h2>Your cart is empty</h2>
            <p>Add supplements or fitness foods to your cart before proceeding to checkout.</p>
            <a href="/shop.php" class="btn-primary">Browse Shop</a>
        </div>
    <?php else: ?>
        <?php if (!empty($errors)): ?>
            <div class="alert alert-error" role="alert">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="checkout-layout">
            <div class="billing-form">
                <h2>Billing &amp; Shipping Details</h2>
                <form action="/checkout.php" method="POST" novalidate>
                    <div class="form-group">
                        <label for="billing-name">Full Name</label>
                        <input
                            type="text"
                            id="billing-name"
                            name="name"
                            maxlength="100"
                            value="<?php echo htmlspecialchars($formData['name'], ENT_QUOTES, 'UTF-8'); ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="billing-email">Email</label>
                        <input
                            type="email"
                            id="billing-email"
                            name="email"
                            maxlength="100"
                            value="<?php echo htmlspecialchars($formData['email'], ENT_QUOTES, 'UTF-8'); ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="billing-phone">Phone</label>
                        <input
                            type="tel"
                            id="billing-phone"
                            name="phone"
                            maxlength="15"
                            value="<?php echo htmlspecialchars($formData['phone'], ENT_QUOTES, 'UTF-8'); ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="billing-address">Address</label>
                        <textarea
                            id="billing-address"
                            name="address"
                            rows="3"
                            required
                        ><?php echo htmlspecialchars($formData['address'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="billing-city">City</label>
                            <input
                                type="text"
                                id="billing-city"
                                name="city"
                                maxlength="100"
                                value="<?php echo htmlspecialchars($formData['city'], ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="billing-state">State</label>
                            <input
                                type="text"
                                id="billing-state"
                                name="state"
                                maxlength="100"
                                value="<?php echo htmlspecialchars($formData['state'], ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="billing-pincode">Pincode</label>
                            <input
                                type="text"
                                id="billing-pincode"
                                name="pincode"
                                maxlength="10"
                                value="<?php echo htmlspecialchars($formData['pincode'], ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-actions">
                        <a href="/cart.php" class="btn-back-cart">Back to Cart</a>
                        <button type="submit" class="btn-place-order">Place Order</button>
                    </div>
                </form>
            </div>

            <aside class="order-summary">
                <h2>Order Summary</h2>
                <ul class="order-summary-list">
                    <?php foreach ($cartItems as $item): ?>
                        <li class="order-summary-item">
                            <div class="order-summary-item-info">
                                <span class="order-summary-item-name">
                                    <?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <span class="order-summary-item-qty">
                                    Qty: <?php echo (int) $item['quantity']; ?> &times; &#8377;<?php echo number_format((float) $item['price'], 2); ?>
                                </span>
                            </div>
                            <span class="order-summary-item-subtotal">
                                &#8377;<?php echo number_format((float) $item['subtotal'], 2); ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <div class="order-summary-total">
                    <span>Total</span>
                    <strong>&#8377;<?php echo number_format($cartTotal, 2); ?></strong>
                </div>
            </aside>
        </div>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
