<?php
/**
 * NutraForge Admin - Manage Products
 *
 * Lists all products and handles adding, editing, and deleting products via POST.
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

$stmtCats = $pdo->prepare('SELECT id, name FROM categories ORDER BY name ASC');
$stmtCats->execute();
$categories = $stmtCats->fetchAll();
$categoryIds = array_map(static fn(array $c): int => (int) $c['id'], $categories);

$formData = [
    'id' => 0,
    'name' => '',
    'description' => '',
    'price' => '',
    'category_id' => $categoryIds[0] ?? 0,
    'stock' => '0',
    'image' => '',
];
$isEditing = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'delete') {
        $productId = (int) ($_POST['id'] ?? 0);
        if ($productId > 0) {
            $stmtDel = $pdo->prepare('DELETE FROM products WHERE id = ?');
            $stmtDel->execute([$productId]);
            $_SESSION['admin_flash_success'] = $stmtDel->rowCount() > 0
                ? 'Product deleted successfully.'
                : 'Product not found.';
        } else {
            $_SESSION['admin_flash_error'] = 'Invalid product ID.';
        }
        header('Location: products.php');
        exit;
    }

    if ($action === 'add' || $action === 'edit') {
        $productId = (int) ($_POST['id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $priceRaw = trim((string) ($_POST['price'] ?? ''));
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $stockRaw = trim((string) ($_POST['stock'] ?? '0'));
        $image = trim((string) ($_POST['image'] ?? ''));

        $formData = [
            'id' => $productId,
            'name' => $name,
            'description' => $description,
            'price' => $priceRaw,
            'category_id' => $categoryId,
            'stock' => $stockRaw,
            'image' => $image,
        ];
        $isEditing = ($action === 'edit');

        if ($action === 'edit' && $productId <= 0) {
            $flashError = 'Invalid product ID for update.';
        } elseif ($name === '') {
            $flashError = 'Product name is required.';
        } elseif (!is_numeric($priceRaw) || (float) $priceRaw < 0) {
            $flashError = 'Please enter a valid non-negative price.';
        } elseif (!in_array($categoryId, $categoryIds, true)) {
            $flashError = 'Please select a valid category.';
        } elseif (filter_var($stockRaw, FILTER_VALIDATE_INT) === false || (int) $stockRaw < 0) {
            $flashError = 'Stock must be a non-negative whole number.';
        } else {
            $price = round((float) $priceRaw, 2);
            $stock = (int) $stockRaw;
            $imageVal = $image !== '' ? $image : null;

            if ($action === 'add') {
                $stmtIns = $pdo->prepare(
                    'INSERT INTO products (name, description, price, image, category_id, stock)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmtIns->execute([$name, $description, $price, $imageVal, $categoryId, $stock]);
                $_SESSION['admin_flash_success'] = 'Product added successfully.';
            } else {
                $stmtUpd = $pdo->prepare(
                    'UPDATE products
                     SET name = ?, description = ?, price = ?, image = ?, category_id = ?, stock = ?
                     WHERE id = ?'
                );
                $stmtUpd->execute([$name, $description, $price, $imageVal, $categoryId, $stock, $productId]);
                $_SESSION['admin_flash_success'] = 'Product updated successfully.';
            }

            header('Location: products.php');
            exit;
        }
    }
} elseif (isset($_GET['edit'])) {
    $editId = (int) $_GET['edit'];
    if ($editId > 0) {
        $stmtOne = $pdo->prepare(
            'SELECT id, name, description, price, image, category_id, stock FROM products WHERE id = ? LIMIT 1'
        );
        $stmtOne->execute([$editId]);
        $productRow = $stmtOne->fetch();
        if ($productRow) {
            $isEditing = true;
            $formData = [
                'id' => (int) $productRow['id'],
                'name' => (string) $productRow['name'],
                'description' => (string) ($productRow['description'] ?? ''),
                'price' => (string) $productRow['price'],
                'category_id' => (int) $productRow['category_id'],
                'stock' => (string) $productRow['stock'],
                'image' => (string) ($productRow['image'] ?? ''),
            ];
        } else {
            $flashError = 'Requested product was not found.';
        }
    }
}

$stmtProducts = $pdo->prepare(
    'SELECT p.id, p.name, p.description, p.price, p.image, p.stock, p.category_id, c.name AS category_name
     FROM products p
     INNER JOIN categories c ON p.category_id = c.id
     ORDER BY p.id DESC'
);
$stmtProducts->execute();
$products = $stmtProducts->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Products - NutraForge Admin</title>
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
        .admin-card h2 {
            margin: 0 0 1.15rem;
            font-size: 1.15rem;
            color: #0f172a;
        }
        .admin-form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 1rem;
        }
        .admin-form-group {
            display: flex;
            flex-direction: column;
        }
        .admin-form-group-full {
            grid-column: 1 / -1;
        }
        .admin-form-group label {
            margin-bottom: 0.35rem;
            font-size: 0.86rem;
            font-weight: 600;
            color: #374151;
        }
        .admin-form-group input,
        .admin-form-group select,
        .admin-form-group textarea {
            padding: 0.6rem 0.75rem;
            border: 1px solid #d1d5db;
            border-radius: 7px;
            font-size: 0.92rem;
            font-family: inherit;
        }
        .admin-form-group textarea {
            min-height: 90px;
            resize: vertical;
        }
        .admin-form-group input:focus,
        .admin-form-group select:focus,
        .admin-form-group textarea:focus {
            outline: none;
            border-color: #059669;
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.14);
        }
        .admin-form-actions {
            margin-top: 1.15rem;
            display: flex;
            gap: 0.75rem;
            align-items: center;
        }
        .admin-btn {
            display: inline-block;
            padding: 0.55rem 1.1rem;
            border: none;
            border-radius: 7px;
            font-size: 0.9rem;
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
        .admin-btn-edit {
            background: #eff6ff;
            color: #1d4ed8;
            padding: 0.35rem 0.75rem;
            font-size: 0.84rem;
        }
        .admin-btn-edit:hover {
            background: #dbeafe;
        }
        .admin-btn-danger {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            padding: 0.35rem 0.75rem;
            font-size: 0.84rem;
        }
        .admin-btn-danger:hover {
            background: #fee2e2;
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
        .admin-product-thumb {
            width: 48px;
            height: 48px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid #e5e7eb;
            background: #f9fafb;
            display: block;
        }
        .admin-thumb-placeholder {
            width: 48px;
            height: 48px;
            border-radius: 6px;
            background: #f1f5f9;
            color: #64748b;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #e2e8f0;
        }
        .admin-actions-cell {
            display: flex;
            gap: 0.5rem;
            align-items: center;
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
                <a href="products.php" class="admin-nav-active">Products</a>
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
            <h1>Manage Products</h1>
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

        <section class="admin-card" id="product-form-section">
            <h2><?php echo $isEditing ? 'Edit Product #' . (int) $formData['id'] : 'Add New Product'; ?></h2>

            <?php if (empty($categories)): ?>
                <p class="admin-empty">No categories exist yet. Please create at least one category in the database before adding products.</p>
            <?php else: ?>
                <form method="post" action="products.php">
                    <input type="hidden" name="action" value="<?php echo $isEditing ? 'edit' : 'add'; ?>">
                    <?php if ($isEditing): ?>
                        <input type="hidden" name="id" value="<?php echo (int) $formData['id']; ?>">
                    <?php endif; ?>

                    <div class="admin-form-grid">
                        <div class="admin-form-group">
                            <label for="product-name">Product Name</label>
                            <input
                                type="text"
                                id="product-name"
                                name="name"
                                maxlength="200"
                                value="<?php echo htmlspecialchars($formData['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>

                        <div class="admin-form-group">
                            <label for="product-category">Category</label>
                            <select id="product-category" name="category_id" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option
                                        value="<?php echo (int) $cat['id']; ?>"
                                        <?php echo ((int) $formData['category_id'] === (int) $cat['id']) ? 'selected' : ''; ?>
                                    >
                                        <?php echo htmlspecialchars($cat['name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="admin-form-group">
                            <label for="product-price">Price (&#8377;)</label>
                            <input
                                type="number"
                                id="product-price"
                                name="price"
                                step="0.01"
                                min="0"
                                value="<?php echo htmlspecialchars($formData['price'], ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>

                        <div class="admin-form-group">
                            <label for="product-stock">Stock</label>
                            <input
                                type="number"
                                id="product-stock"
                                name="stock"
                                min="0"
                                step="1"
                                value="<?php echo htmlspecialchars($formData['stock'], ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>

                        <div class="admin-form-group admin-form-group-full">
                            <label for="product-image">Image URL</label>
                            <input
                                type="text"
                                id="product-image"
                                name="image"
                                maxlength="255"
                                placeholder="/assets/images/products/example.jpg or https://..."
                                value="<?php echo htmlspecialchars($formData['image'], ENT_QUOTES, 'UTF-8'); ?>"
                            >
                        </div>

                        <div class="admin-form-group admin-form-group-full">
                            <label for="product-description">Description</label>
                            <textarea id="product-description" name="description"><?php echo htmlspecialchars($formData['description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                    </div>

                    <div class="admin-form-actions">
                        <button type="submit" class="admin-btn admin-btn-primary">
                            <?php echo $isEditing ? 'Update Product' : 'Add Product'; ?>
                        </button>
                        <?php if ($isEditing): ?>
                            <a href="products.php" class="admin-btn admin-btn-secondary">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            <?php endif; ?>
        </section>

        <section class="admin-card">
            <h2>All Products (<?php echo count($products); ?>)</h2>
            <?php if (empty($products)): ?>
                <p class="admin-empty">No products found.</p>
            <?php else: ?>
                <div class="admin-table-wrap">
                    <table class="admin-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Image</th>
                                <th>Name</th>
                                <th>Category</th>
                                <th>Price</th>
                                <th>Stock</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $product): ?>
                                <tr>
                                    <td>#<?php echo (int) $product['id']; ?></td>
                                    <td>
                                        <?php if (!empty($product['image'])): ?>
                                            <img
                                                src="<?php echo htmlspecialchars($product['image'], ENT_QUOTES, 'UTF-8'); ?>"
                                                alt="<?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                class="admin-product-thumb"
                                                onerror="this.style.display='none'"
                                            >
                                        <?php else: ?>
                                            <span class="admin-thumb-placeholder">No Img</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </td>
                                    <td><?php echo htmlspecialchars($product['category_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>&#8377;<?php echo number_format((float) $product['price'], 2); ?></td>
                                    <td><?php echo (int) $product['stock']; ?></td>
                                    <td>
                                        <div class="admin-actions-cell">
                                            <a
                                                href="products.php?edit=<?php echo (int) $product['id']; ?>#product-form-section"
                                                class="admin-btn admin-btn-edit"
                                            >
                                                Edit
                                            </a>
                                            <form
                                                method="post"
                                                action="products.php"
                                                class="admin-inline-form"
                                                onsubmit="return confirm('Delete this product? This action cannot be undone.');"
                                            >
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?php echo (int) $product['id']; ?>">
                                                <button type="submit" class="admin-btn admin-btn-danger">Delete</button>
                                            </form>
                                        </div>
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
