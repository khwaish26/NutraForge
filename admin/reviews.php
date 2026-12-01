<?php
/**
 * NutraForge Admin - Manage Reviews
 *
 * Lists all product reviews and allows deleting reviews.
 */

require_once __DIR__ . '/../config/session.php';

if (!isAdmin() || empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$pdo = require __DIR__ . '/../config/database.php';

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
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'delete') {
        $reviewId = (int) ($_POST['id'] ?? 0);
        if ($reviewId > 0) {
            $stmtDel = $pdo->prepare('DELETE FROM reviews WHERE id = ?');
            $stmtDel->execute([$reviewId]);
            $_SESSION['admin_flash_success'] = $stmtDel->rowCount() > 0
                ? 'Review #' . $reviewId . ' deleted successfully.'
                : 'Review not found.';
        } else {
            $_SESSION['admin_flash_error'] = 'Invalid review ID.';
        }
        header('Location: reviews.php');
        exit;
    }
}

$stmtReviews = $pdo->prepare(
    'SELECT r.id, r.rating, r.comment, r.created_at,
            u.name AS user_name,
            p.name AS product_name
     FROM reviews r
     INNER JOIN users u ON r.user_id = u.id
     INNER JOIN products p ON r.product_id = p.id
     ORDER BY r.created_at DESC, r.id DESC'
);
$stmtReviews->execute();
$reviews = $stmtReviews->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Reviews - NutraForge Admin</title>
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
        }
        .admin-card h2 {
            margin: 0 0 1rem;
            font-size: 1.15rem;
            color: #0f172a;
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
        .admin-rating {
            display: inline-block;
            padding: 0.2rem 0.55rem;
            border-radius: 6px;
            background: #fef3c7;
            color: #92400e;
            font-weight: 700;
            font-size: 0.84rem;
            white-space: nowrap;
        }
        .admin-comment-cell {
            max-width: 360px;
            line-height: 1.45;
            color: #374151;
        }
        .admin-btn-danger {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            border-radius: 6px;
            padding: 0.35rem 0.75rem;
            font-size: 0.84rem;
            font-weight: 600;
            cursor: pointer;
        }
        .admin-btn-danger:hover {
            background: #fee2e2;
        }
        .admin-inline-form {
            display: inline;
            margin: 0;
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
                <a href="orders.php">Orders</a>
                <a href="users.php">Users</a>
                <a href="reviews.php" class="admin-nav-active">Reviews</a>
                <a href="../index.php" class="admin-nav-site">View Site</a>
                <a href="logout.php" class="admin-nav-logout">Logout</a>
            </nav>
        </div>
    </header>

    <main class="admin-container">
        <div class="admin-page-head">
            <h1>Manage Reviews</h1>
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

        <section class="admin-card">
            <h2>Customer Reviews (<?php echo count($reviews); ?>)</h2>
            <?php if (empty($reviews)): ?>
                <p class="admin-empty">No product reviews found.</p>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>User</th>
                                <th>Product</th>
                                <th>Rating</th>
                                <th>Comment</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reviews as $review): ?>
                                <tr>
                                    <td>#<?php echo (int) $review['id']; ?></td>
                                    <td><?php echo htmlspecialchars($review['user_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($review['product_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <span class="admin-rating">&#9733; <?php echo (int) $review['rating']; ?>/5</span>
                                    </td>
                                    <td class="admin-comment-cell">
                                        <?php echo !empty($review['comment']) ? nl2br(htmlspecialchars($review['comment'], ENT_QUOTES, 'UTF-8')) : '&mdash;'; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars(date('d M Y, H:i', strtotime((string) $review['created_at'])), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <form
                                            method="post"
                                            action="reviews.php"
                                            class="admin-inline-form"
                                            onsubmit="return confirm('Delete this review?');"
                                        >
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo (int) $review['id']; ?>">
                                            <button type="submit" class="admin-btn-danger">Delete</button>
                                        </form>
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
