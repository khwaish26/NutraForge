<?php
/**
 * Shopping Cart Page
 *
 * Displays the authenticated user's cart items with editable quantities,
 * item removal, subtotals, cart total, and navigation to shop or checkout.
 */

require_once __DIR__ . '/config/session.php';

redirectIfNotLoggedIn();

$pdo = require __DIR__ . '/config/database.php';
$userId = getCurrentUserId();

$cartSuccess = $_SESSION['cart_success'] ?? null;
$cartError   = $_SESSION['cart_error'] ?? null;
unset($_SESSION['cart_success'], $_SESSION['cart_error']);

$cartItems = [];
$cartTotal = 0.0;

try {
    $stmt = $pdo->prepare(
        'SELECT c.id AS cart_id, c.quantity, p.id AS product_id, p.name, p.price, p.image, p.stock
         FROM cart c
         INNER JOIN products p ON c.product_id = p.id
         WHERE c.user_id = ?
         ORDER BY c.id DESC'
    );
    $stmt->execute([$userId]);
    $cartItems = $stmt->fetchAll();

    foreach ($cartItems as &$item) {
        $item['subtotal'] = (float) $item['price'] * (int) $item['quantity'];
        $cartTotal += $item['subtotal'];
    }
    unset($item);
} catch (PDOException $e) {
    error_log('Failed to load cart items: ' . $e->getMessage());
    $cartError = $cartError ?? 'Unable to load your cart at the moment. Please try again.';
}

$pageTitle = 'Shopping Cart - NutraForge';
include __DIR__ . '/includes/header.php';
?>

<section class="container cart-container">
    <h1 class="page-title">Your Shopping Cart</h1>

    <?php if ($cartSuccess !== null): ?>
        <div class="alert alert-success" role="status">
            <?php echo htmlspecialchars($cartSuccess, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <?php if ($cartError !== null): ?>
        <div class="alert alert-error" role="alert">
            <?php echo htmlspecialchars($cartError, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <?php if (empty($cartItems)): ?>
        <div class="empty-cart">
            <h2>Your cart is empty</h2>
            <p>Looks like you haven't added any supplements or fitness foods yet.</p>
            <a href="/shop.php" class="btn btn-primary">Continue Shopping</a>
        </div>
    <?php else: ?>
        <div class="cart-table-wrapper">
            <table class="cart-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Price</th>
                        <th>Quantity</th>
                        <th>Subtotal</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cartItems as $item): ?>
                        <?php
                            $imageSrc = !empty($item['image'])
                                ? $item['image']
                                : '/assets/images/placeholder-product.jpg';
                            $maxStock = max(1, (int) $item['stock']);
                        ?>
                        <tr class="cart-item">
                            <td class="cart-product-cell">
                                <div class="cart-product-info">
                                    <img
                                        src="<?php echo htmlspecialchars($imageSrc, ENT_QUOTES, 'UTF-8'); ?>"
                                        alt="<?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                        class="cart-product-image"
                                        width="72"
                                        height="72"
                                    >
                                    <div class="cart-product-meta">
                                        <a
                                            href="/product.php?id=<?php echo (int) $item['product_id']; ?>"
                                            class="cart-product-name"
                                        >
                                            <?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                        <?php if ((int) $item['stock'] <= 0): ?>
                                            <span class="stock-warning">Out of stock</span>
                                        <?php elseif ((int) $item['stock'] < (int) $item['quantity']): ?>
                                            <span class="stock-warning">
                                                Only <?php echo (int) $item['stock']; ?> left in stock
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td class="cart-price-cell">
                                &#8377;<?php echo number_format((float) $item['price'], 2); ?>
                            </td>
                            <td class="cart-qty-cell">
                                <form action="/cart_action.php" method="POST" class="cart-qty-form">
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="cart_id" value="<?php echo (int) $item['cart_id']; ?>">
                                    <label
                                        for="qty-<?php echo (int) $item['cart_id']; ?>"
                                        class="sr-only"
                                    >
                                        Quantity for <?php echo htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </label>
                                    <input
                                        type="number"
                                        id="qty-<?php echo (int) $item['cart_id']; ?>"
                                        name="quantity"
                                        value="<?php echo (int) $item['quantity']; ?>"
                                        min="1"
                                        max="<?php echo $maxStock; ?>"
                                        class="cart-qty-input"
                                        required
                                    >
                                    <button type="submit" class="btn-update-qty">Update</button>
                                </form>
                            </td>
                            <td class="cart-subtotal-cell">
                                &#8377;<?php echo number_format((float) $item['subtotal'], 2); ?>
                            </td>
                            <td class="cart-action-cell">
                                <form action="/cart_action.php" method="POST" class="cart-remove-form">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="cart_id" value="<?php echo (int) $item['cart_id']; ?>">
                                    <button type="submit" class="btn-remove">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="cart-summary">
            <div class="cart-total">
                <span class="cart-total-label">Cart Total:</span>
                <span class="cart-total-amount">&#8377;<?php echo number_format($cartTotal, 2); ?></span>
            </div>

            <div class="cart-actions">
                <a href="/shop.php" class="btn-continue-shopping">Continue Shopping</a>
                <a href="/checkout.php" class="btn-checkout">Proceed to Checkout</a>
            </div>
        </div>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
