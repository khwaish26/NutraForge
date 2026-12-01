<?php
/**
 * NutraForge Admin - Manage Orders
 *
 * Lists all orders, updates order status, and displays order line-item details.
 */

require_once __DIR__ . '/../config/session.php';

if (!isAdmin() || empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$pdo = require __DIR__ . '/../config/database.php';

$allowedStatuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

$flashSuccess = '';
$flashError = '';
if (isset($_SESSION['admin_flash_success'])) {
    $flashSuccess = (string) $_SESSION['admin_flash_success'];
    unset($_SESSION['admin_flash_success']);
}
if (isset($_SESSION['admin_flash_error'])) {
    $flashError = (string) $_SESSION['admin_flash_error'];
    unset($_SESSION['admin_flash_error']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? 'update_status');
    if ($action === 'update_status') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        $newStatus = trim((string) ($_POST['status'] ?? ''));
        $returnView = (int) ($_POST['return_view'] ?? 0);

        if ($orderId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
            $_SESSION['admin_flash_error'] = 'Invalid order ID or status.';
        } else {
            $stmtUpd = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
            $stmtUpd->execute([$newStatus, $orderId]);
            $_SESSION['admin_flash_success'] = 'Order #' . $orderId . ' status updated to ' . ucfirst($newStatus) . '.';
        }

        $redirect = 'orders.php' . ($returnView > 0 ? '?view=' . $returnView : '');
        header('Location: ' . $redirect);
        exit;
    }
}

$viewOrder = null;
$viewItems = [];
if (isset($_GET['view'])) {
    $viewId = (int) $_GET['view'];
    if ($viewId > 0) {
        $stmtOrder = $pdo->prepare(
            'SELECT o.*, u.name AS account_name, u.email AS account_email
             FROM orders o
             LEFT JOIN users u ON o.user_id = u.id
             WHERE o.id = ?
             LIMIT 1'
        );
        $stmtOrder->execute([$viewId]);
        $viewOrder = $stmtOrder->fetch() ?: null;

        if ($viewOrder) {
            $stmtItems = $pdo->prepare(
                'SELECT oi.id, oi.product_id, oi.quantity, oi.price, p.name AS product_name
                 FROM order_items oi
                 LEFT JOIN products p ON oi.product_id = p.id
                 WHERE oi.order_id = ?
                 ORDER BY oi.id ASC'
            );
            $stmtItems->execute([$viewId]);
            $viewItems = $stmtItems->fetchAll();
        } else {
            $flashError = 'Order #' . $viewId . ' was not found.';
        }
    }
}

$stmtAll = $pdo->prepare(
    'SELECT id, user_id, total, status, name, email, phone, created_at
     FROM orders
     ORDER BY created_at DESC, id DESC'
);
$stmtAll->execute();
$orders = $stmtAll->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Orders - NutraForge Admin</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body.admin-body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f3f4f6;
            color: #111827;
        }
        .admin-header {
            background: #0f172a;
            color: #ffffff;
            padding: 0 1.5rem;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.15);
        }
        .admin-header-inner {
            max-width: 1240px;
            margin: 0 auto;
            min-height: 64px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .admin-logo {
            color: #ffffff;
            text-decoration: none;
            font-size: 1.2rem;
            font-weight: 700;
        }
        .admin-nav {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 0.4rem;
        }
        .admin-nav a {
            color: #cbd5e1;
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            padding: 0.45rem 0.75rem;
            border-radius: 6px;
        }
        .admin-nav a:hover {
            background: rgba(255, 255, 255, 0.1);
            color: #ffffff;
        }
        .admin-nav a.admin-nav-active {
            background: #059669;
            color: #ffffff;
        }
        .admin-nav a.admin-nav-site {
            border: 1px solid #475569;
            color: #e2e8f0;
        }
        .admin-nav a.admin-nav-logout {
            color: #fca5a5;
        }
        .admin-container {
            max-width: 1240px;
            margin: 2rem auto;
            padding: 0 1.5rem;
        }
        .admin-page-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        .admin-page-head h1 {
            margin: 0;
            font-size: 1.65rem;
            color: #0f172a;
        }
        .admin-alert {
            padding: 0.8rem 1rem;
            border-radius: 8px;
            margin-bottom: 1.25rem;
            font-size: 0.92rem;
        }
        .admin-alert-success {
            background: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        .admin-alert-error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }
        .admin-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            margin-bottom: 1.75rem;
        }
        .admin-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-bottom: 1rem;
        }
        .admin-card h2 {
            margin: 0;
            font-size: 1.15rem;
            color: #0f172a;
        }
        .admin-order-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1rem;
            padding: 1rem;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            margin-bottom: 1.25rem;
            font-size: 0.9rem;
        }
        .admin-order-meta p {
            margin: 0.2rem 0;
        }
        .admin-table-wrap {
            overflow-x: auto;
        }
        .admin-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.92rem;
        }
        .admin-table th,
        .admin-table td {
            text-align: left;
            padding: 0.75rem 0.9rem;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: middle;
        }
        .admin-table th {
            background: #f9fafb;
            font-weight: 600;
            color: #374151;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .admin-badge {
            display: inline-block;
            padding: 0.22rem 0.6rem;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 600;
            text-transform: capitalize;
        }
        .admin-badge-pending { background: #fef3c7; color: #92400e; }
        .admin-badge-processing { background: #dbeafe; color: #1e40af; }
        .admin-badge-shipped { background: #e0e7ff; color: #3730a3; }
        .admin-badge-delivered { background: #d1fae5; color: #065f46; }
        .admin-badge-cancelled { background: #fee2e2; color: #991b1b; }
        .admin-status-form {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            margin: 0;
        }
        .admin-status-select {
            padding: 0.35rem 0.5rem;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 0.85rem;
            background: #ffffff;
        }
        .admin-btn {
            display: inline-block;
            padding: 0.38rem 0.75rem;
            border: none;
            border-radius: 6px;
            font-size: 0.84rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }
        .admin-btn-primary {
            background: #059669;
            color: #ffffff;
        }
        .admin-btn-primary:hover {
            background: #047857;
        }
        .admin-btn-secondary {
            background: #e5e7eb;
            color: #1f2937;
        }
        .admin-btn-secondary:hover {
            background: #d1d5db;
        }
        .admin-btn-view {
            background: #eff6ff;
            color: #1d4ed8;
        }
        .admin-btn-view:hover {
            background: #dbeafe;
        }
        .admin-empty {
            margin: 0;
            color: #6b7280;
        }
    </style>
</head>
<body class="admin-body">
    <header class="admin-header">
        <div class="admin-header-inner">
            <a href="index.php" class="admin-logo">NutraForge Admin</a>
            <nav class="admin-nav" aria-label="Admin Navigation">
                <a href="index.php">Dashboard</a>
                <a href="products.php">Products</a>
                <a href="orders.php" class="admin-nav-active">Orders</a>
                <a href="users.php">Users</a>
                <a href="reviews.php">Reviews</a>
                <a href="../index.php" class="admin-nav-site">View Site</a>
                <a href="logout.php" class="admin-nav-logout">Logout</a>
            </nav>
        </div>
    </header>

    <main class="admin-container">
        <div class="admin-page-head">
            <h1>Manage Orders</h1>
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="admin-alert admin-alert-success" role="status">
                <?php echo htmlspecialchars($flashSuccess, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <?php if ($flashError !== ''): ?>
            <div class="admin-alert admin-alert-error" role="alert">
                <?php echo htmlspecialchars($flashError, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <?php if ($viewOrder): ?>
            <section class="admin-card" aria-label="Order Details">
                <div class="admin-card-header">
                    <h2>Order #<?php echo (int) $viewOrder['id']; ?> Details</h2>
                    <a href="orders.php" class="admin-btn admin-btn-secondary">Close Details</a>
                </div>

                <div class="admin-order-meta">
                    <div>
                        <p><strong>Customer:</strong> <?php echo htmlspecialchars($viewOrder['name'], ENT_QUOTES, 'UTF-8'); ?></p>
                        <p><strong>Email:</strong> <?php echo htmlspecialchars($viewOrder['email'], ENT_QUOTES, 'UTF-8'); ?></p>
                        <p><strong>Phone:</strong> <?php echo htmlspecialchars($viewOrder['phone'], ENT_QUOTES, 'UTF-8'); ?></p>
                    </div>
                    <div>
                        <p><strong>Shipping Address:</strong></p>
                        <p><?php echo nl2br(htmlspecialchars($viewOrder['address'], ENT_QUOTES, 'UTF-8')); ?></p>
                        <p>
                            <?php echo htmlspecialchars($viewOrder['city'] . ', ' . $viewOrder['state'] . ' - ' . $viewOrder['pincode'], ENT_QUOTES, 'UTF-8'); ?>
                        </p>
                    </div>
                    <div>
                        <p>
                            <strong>Status:</strong>
                            <span class="admin-badge admin-badge-<?php echo htmlspecialchars($viewOrder['status'], ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars($viewOrder['status'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </p>
                        <p><strong>Order Date:</strong> <?php echo htmlspecialchars(date('d M Y, H:i', strtotime((string) $viewOrder['created_at'])), ENT_QUOTES, 'UTF-8'); ?></p>
                        <p><strong>Order Total:</strong> &#8377;<?php echo number_format((float) $viewOrder['total'], 2); ?></p>
                    </div>
                </div>

                <?php if (empty($viewItems)): ?>
                    <p class="admin-empty">No line items recorded for this order.</p>
                <?php else: ?>
                    <div class="admin-table-wrap">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Unit Price</th>
                                    <th>Quantity</th>
                                    <th>Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($viewItems as $item): ?>
                                    <?php $subtotal = (float) $item['price'] * (int) $item['quantity']; ?>
                                    <tr>
                                        <td>
                                            <?php echo htmlspecialchars($item['product_name'] ?? ('Product #' . (int) $item['product_id']), ENT_QUOTES, 'UTF-8'); ?>
                                        </td>
                                        <td>&#8377;<?php echo number_format((float) $item['price'], 2); ?></td>
                                        <td><?php echo (int) $item['quantity']; ?></td>
                                        <td>&#8377;<?php echo number_format($subtotal, 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="admin-card">
            <h2>All Orders (<?php echo count($orders); ?>)</h2>
            <?php if (empty($orders)): ?>
                <p class="admin-empty">No orders found.</p>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Customer Name</th>
                                <th>Email</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <?php $status = (string) $order['status']; ?>
                                <tr>
                                    <td>#<?php echo (int) $order['id']; ?></td>
                                    <td><?php echo htmlspecialchars($order['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($order['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>&#8377;<?php echo number_format((float) $order['total'], 2); ?></td>
                                    <td>
                                        <form method="post" action="orders.php" class="admin-status-form">
                                            <input type="hidden" name="action" value="update_status">
                                            <input type="hidden" name="order_id" value="<?php echo (int) $order['id']; ?>">
                                            <?php if ($viewOrder): ?>
                                                <input type="hidden" name="return_view" value="<?php echo (int) $viewOrder['id']; ?>">
                                            <?php endif; ?>
                                            <select name="status" class="admin-status-select" aria-label="Order #<?php echo (int) $order['id']; ?> status">
                                                <?php foreach ($allowedStatuses as $opt): ?>
                                                    <option value="<?php echo htmlspecialchars($opt, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($status === $opt) ? 'selected' : ''; ?>>
                                                        <?php echo htmlspecialchars(ucfirst($opt), ENT_QUOTES, 'UTF-8'); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" class="admin-btn admin-btn-primary">Update</button>
                                        </form>
                                    </td>
                                    <td><?php echo htmlspecialchars(date('d M Y, H:i', strtotime((string) $order['created_at'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <a href="orders.php?view=<?php echo (int) $order['id']; ?>" class="admin-btn admin-btn-view">View Items</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
