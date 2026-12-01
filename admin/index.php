<?php
/**
 * NutraForge Admin Dashboard
 *
 * Displays key store metrics, quick management links, and recent orders.
 */

require_once __DIR__ . '/../config/session.php';

if (!isAdmin() || empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$pdo = require __DIR__ . '/../config/database.php';

$stmtUsers = $pdo->prepare('SELECT COUNT(*) FROM users');
$stmtUsers->execute();
$totalUsers = (int) $stmtUsers->fetchColumn();

$stmtProducts = $pdo->prepare('SELECT COUNT(*) FROM products');
$stmtProducts->execute();
$totalProducts = (int) $stmtProducts->fetchColumn();

$stmtOrders = $pdo->prepare('SELECT COUNT(*) FROM orders');
$stmtOrders->execute();
$totalOrders = (int) $stmtOrders->fetchColumn();

$stmtRevenue = $pdo->prepare("SELECT COALESCE(SUM(total), 0) FROM orders WHERE status <> 'cancelled'");
$stmtRevenue->execute();
$totalRevenue = (float) $stmtRevenue->fetchColumn();

$stmtRecent = $pdo->prepare(
    'SELECT id, name, email, total, status, created_at
     FROM orders
     ORDER BY created_at DESC, id DESC
     LIMIT 5'
);
$stmtRecent->execute();
$recentOrders = $stmtRecent->fetchAll();

$adminUsername = (string) ($_SESSION['admin_username'] ?? 'Admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - NutraForge Admin</title>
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
            letter-spacing: 0.01em;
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
            transition: background 0.15s ease, color 0.15s ease;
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
        .admin-welcome {
            font-size: 0.92rem;
            color: #4b5563;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1.25rem;
            margin-bottom: 2rem;
        }
        .stat-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 1.35rem 1.5rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
        }
        .stat-card-label {
            font-size: 0.85rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #6b7280;
            margin-bottom: 0.5rem;
        }
        .stat-card-value {
            font-size: 1.85rem;
            font-weight: 700;
            color: #0f172a;
        }
        .admin-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 1.5rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            margin-bottom: 1.75rem;
        }
        .admin-card h2 {
            margin: 0 0 1rem;
            font-size: 1.15rem;
            color: #0f172a;
        }
        .admin-quick-links {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 1rem;
        }
        .admin-quick-link {
            display: block;
            padding: 1rem 1.15rem;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            text-decoration: none;
            color: #0f172a;
            font-weight: 600;
            transition: border-color 0.15s ease, background 0.15s ease;
        }
        .admin-quick-link span {
            display: block;
            margin-top: 0.25rem;
            font-size: 0.82rem;
            font-weight: 400;
            color: #64748b;
        }
        .admin-quick-link:hover {
            border-color: #059669;
            background: #ecfdf5;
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
        .admin-link-btn {
            color: #059669;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.86rem;
        }
        .admin-link-btn:hover {
            text-decoration: underline;
        }
        .admin-empty {
            margin: 0;
            color: #6b7280;
            font-size: 0.95rem;
        }
    </style>
</head>
<body class="admin-body">
    <header class="admin-header">
        <div class="admin-header-inner">
            <a href="index.php" class="admin-logo">NutraForge Admin</a>
            <nav class="admin-nav" aria-label="Admin Navigation">
                <a href="index.php" class="admin-nav-active">Dashboard</a>
                <a href="products.php">Products</a>
                <a href="orders.php">Orders</a>
                <a href="users.php">Users</a>
                <a href="reviews.php">Reviews</a>
                <a href="../index.php" class="admin-nav-site">View Site</a>
                <a href="logout.php" class="admin-nav-logout">Logout</a>
            </nav>
        </div>
    </header>

    <main class="admin-container">
        <div class="admin-page-head">
            <h1>Dashboard</h1>
            <span class="admin-welcome">Signed in as <strong><?php echo htmlspecialchars($adminUsername, ENT_QUOTES, 'UTF-8'); ?></strong></span>
        </div>

        <section class="stats-grid" aria-label="Store Statistics">
            <div class="stat-card">
                <div class="stat-card-label">Total Users</div>
                <div class="stat-card-value"><?php echo number_format($totalUsers); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-card-label">Total Products</div>
                <div class="stat-card-value"><?php echo number_format($totalProducts); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-card-label">Total Orders</div>
                <div class="stat-card-value"><?php echo number_format($totalOrders); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-card-label">Total Revenue</div>
                <div class="stat-card-value">&#8377;<?php echo number_format($totalRevenue, 2); ?></div>
            </div>
        </section>

        <section class="admin-card" aria-label="Quick Links">
            <h2>Quick Management</h2>
            <div class="admin-quick-links">
                <a href="products.php" class="admin-quick-link">
                    Manage Products
                    <span>Add, edit, or remove catalog items</span>
                </a>
                <a href="orders.php" class="admin-quick-link">
                    Manage Orders
                    <span>Inspect order items and update status</span>
                </a>
                <a href="users.php" class="admin-quick-link">
                    Manage Users
                    <span>View registered customer accounts</span>
                </a>
                <a href="reviews.php" class="admin-quick-link">
                    Manage Reviews
                    <span>Moderate customer product reviews</span>
                </a>
            </div>
        </section>

        <section class="admin-card recent-orders" aria-label="Recent Orders">
            <h2>Recent Orders</h2>
            <?php if (empty($recentOrders)): ?>
                <p class="admin-empty">No orders have been placed yet.</p>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Customer</th>
                                <th>Email</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentOrders as $order): ?>
                                <?php $status = (string) $order['status']; ?>
                                <tr>
                                    <td>#<?php echo (int) $order['id']; ?></td>
                                    <td><?php echo htmlspecialchars($order['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($order['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>&#8377;<?php echo number_format((float) $order['total'], 2); ?></td>
                                    <td>
                                        <span class="admin-badge admin-badge-<?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars(date('d M Y, H:i', strtotime((string) $order['created_at'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <a href="orders.php?view=<?php echo (int) $order['id']; ?>" class="admin-link-btn">View</a>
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
