<?php
/**
 * Order History Page
 *
 * Displays all orders placed by the authenticated customer, including
 * order summary metadata (ID, date, total, status, item count) and
 * expandable order details listing purchased items and shipping info.
 */

require_once __DIR__ . '/config/session.php';

redirectIfNotLoggedIn();

$pdo = require __DIR__ . '/config/database.php';
$userId = getCurrentUserId();

$orders = [];
$itemsByOrder = [];
$loadError = null;
$expandedOrderId = filter_input(INPUT_GET, 'order_id', FILTER_VALIDATE_INT) ?: 0;

try {
    $ordersStmt = $pdo->prepare(
        'SELECT id, total, status, name, email, phone, address, city, state, pincode, created_at
         FROM orders
         WHERE user_id = ?
         ORDER BY created_at DESC, id DESC'
    );
    $ordersStmt->execute([$userId]);
    $orders = $ordersStmt->fetchAll();

    if (!empty($orders)) {
        $orderIds = array_map(static fn(array $order): int => (int) $order['id'], $orders);
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));

        $itemsStmt = $pdo->prepare(
            "SELECT oi.order_id, oi.product_id, oi.quantity, oi.price, p.name AS product_name, p.image AS product_image
             FROM order_items oi
             INNER JOIN products p ON oi.product_id = p.id
             WHERE oi.order_id IN ({$placeholders})
             ORDER BY oi.id ASC"
        );
        $itemsStmt->execute($orderIds);
        $allItems = $itemsStmt->fetchAll();

        foreach ($allItems as $item) {
            $oid = (int) $item['order_id'];
            $itemsByOrder[$oid][] = $item;
        }
    }
} catch (PDOException $e) {
    error_log('Failed to load orders: ' . $e->getMessage());
    $loadError = 'Unable to load your order history right now. Please try again later.';
}

$pageTitle = 'My Orders - NutraForge';
include __DIR__ . '/includes/header.php';
?>

<section class="container orders-container">
    <h1 class="page-title">My Orders</h1>

    <?php if ($loadError !== null): ?>
        <div class="alert alert-error" role="alert">
            <?php echo htmlspecialchars($loadError, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php elseif (empty($orders)): ?>
        <div class="empty-orders">
            <h2>No orders yet</h2>
            <p>You haven't placed any orders yet. Explore our supplements and fitness foods to get started.</p>
            <a href="/shop.php" class="btn-primary">Shop Now</a>
        </div>
    <?php else: ?>
        <div class="orders-list">
            <?php foreach ($orders as $order): ?>
                <?php
                    $orderId = (int) $order['id'];
                    $orderItems = $itemsByOrder[$orderId] ?? [];
                    $totalQuantity = 0;
                    foreach ($orderItems as $oi) {
                        $totalQuantity += (int) $oi['quantity'];
                    }
                    $distinctCount = count($orderItems);
                    $isExpanded = ($expandedOrderId === $orderId);
                    $formattedDate = !empty($order['created_at'])
                        ? date('M d, Y h:i A', strtotime($order['created_at']))
                        : 'N/A';
                    $statusSlug = strtolower((string) $order['status']);
                ?>
                <article class="order-card" data-order-id="<?php echo $orderId; ?>">
                    <div class="order-card-header">
                        <div class="order-meta">
                            <div class="order-meta-item">
                                <span class="order-meta-label">Order ID</span>
                                <strong class="order-id">#<?php echo $orderId; ?></strong>
                            </div>
                            <div class="order-meta-item">
                                <span class="order-meta-label">Date</span>
                                <span class="order-date"><?php echo htmlspecialchars($formattedDate, ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="order-meta-item">
                                <span class="order-meta-label">Items</span>
                                <span class="order-item-count">
                                    <?php echo $totalQuantity; ?> <?php echo $totalQuantity === 1 ? 'item' : 'items'; ?>
                                    <?php if ($distinctCount > 0 && $distinctCount !== $totalQuantity): ?>
                                        (<?php echo $distinctCount; ?> products)
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="order-meta-item">
                                <span class="order-meta-label">Total</span>
                                <strong class="order-total">&#8377;<?php echo number_format((float) $order['total'], 2); ?></strong>
                            </div>
                            <div class="order-meta-item">
                                <span class="order-meta-label">Status</span>
                                <span class="order-status status-<?php echo htmlspecialchars($statusSlug, ENT_QUOTES, 'UTF-8'); ?>">
                                    <?php echo htmlspecialchars(ucfirst($statusSlug), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="order-toggle-btn"
                            aria-expanded="<?php echo $isExpanded ? 'true' : 'false'; ?>"
                            aria-controls="order-details-<?php echo $orderId; ?>"
                        >
                            <?php echo $isExpanded ? 'Hide Details' : 'View Details'; ?>
                        </button>
                    </div>

                    <div
                        id="order-details-<?php echo $orderId; ?>"
                        class="order-details"
                        <?php echo $isExpanded ? '' : 'hidden'; ?>
                    >
                        <div class="order-shipping-info">
                            <h3>Delivery Details</h3>
                            <p>
                                <strong><?php echo htmlspecialchars($order['name'], ENT_QUOTES, 'UTF-8'); ?></strong><br>
                                <?php echo nl2br(htmlspecialchars($order['address'], ENT_QUOTES, 'UTF-8')); ?><br>
                                <?php echo htmlspecialchars($order['city'], ENT_QUOTES, 'UTF-8'); ?>,
                                <?php echo htmlspecialchars($order['state'], ENT_QUOTES, 'UTF-8'); ?> -
                                <?php echo htmlspecialchars($order['pincode'], ENT_QUOTES, 'UTF-8'); ?><br>
                                Phone: <?php echo htmlspecialchars($order['phone'], ENT_QUOTES, 'UTF-8'); ?> |
                                Email: <?php echo htmlspecialchars($order['email'], ENT_QUOTES, 'UTF-8'); ?>
                            </p>
                        </div>

                        <div class="order-items-wrapper">
                            <h3>Ordered Items</h3>
                            <?php if (empty($orderItems)): ?>
                                <p>No item records found for this order.</p>
                            <?php else: ?>
                                <table class="order-items-table">
                                    <thead>
                                        <tr>
                                            <th>Product</th>
                                            <th>Unit Price</th>
                                            <th>Quantity</th>
                                            <th>Subtotal</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($orderItems as $item): ?>
                                            <?php
                                                $itemSubtotal = (float) $item['price'] * (int) $item['quantity'];
                                                $imageSrc = !empty($item['product_image'])
                                                    ? $item['product_image']
                                                    : '/assets/images/placeholder-product.jpg';
                                            ?>
                                            <tr>
                                                <td class="order-item-product">
                                                    <img
                                                        src="<?php echo htmlspecialchars($imageSrc, ENT_QUOTES, 'UTF-8'); ?>"
                                                        alt="<?php echo htmlspecialchars($item['product_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                        class="order-item-image"
                                                        width="48"
                                                        height="48"
                                                    >
                                                    <a href="/product.php?id=<?php echo (int) $item['product_id']; ?>">
                                                        <?php echo htmlspecialchars($item['product_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </a>
                                                </td>
                                                <td>&#8377;<?php echo number_format((float) $item['price'], 2); ?></td>
                                                <td><?php echo (int) $item['quantity']; ?></td>
                                                <td>&#8377;<?php echo number_format($itemSubtotal, 2); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var toggleButtons = document.querySelectorAll('.order-toggle-btn');

    toggleButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            var targetId = button.getAttribute('aria-controls');
            var detailsEl = targetId ? document.getElementById(targetId) : null;
            if (!detailsEl) {
                return;
            }

            var isCurrentlyHidden = detailsEl.hasAttribute('hidden');
            if (isCurrentlyHidden) {
                detailsEl.removeAttribute('hidden');
                button.setAttribute('aria-expanded', 'true');
                button.textContent = 'Hide Details';
            } else {
                detailsEl.setAttribute('hidden', '');
                button.setAttribute('aria-expanded', 'false');
                button.textContent = 'View Details';
            }
        });
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
