<?php
/**
 * NutraForge - Shop by Category & Product Catalog
 *
 * Displays product categories, supports filtering by category (?category_id=X)
 * and searching by product name, and handles Add-to-Cart submissions.
 */

require_once __DIR__ . '/config/session.php';
$pdo = require __DIR__ . '/config/database.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Safely escape output for HTML rendering.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Extract uppercase initial character for placeholder avatars/images.
 */
function getInitial(string $text): string
{
    $trimmed = trim($text);
    if ($trimmed === '') {
        return 'N';
    }
    if (function_exists('mb_substr') && function_exists('mb_strtoupper')) {
        return mb_strtoupper(mb_substr($trimmed, 0, 1, 'UTF-8'), 'UTF-8');
    }
    return strtoupper(substr($trimmed, 0, 1));
}

/**
 * Truncate description text cleanly for product cards.
 */
function truncateText(?string $text, int $limit = 115): string
{
    $clean = trim(preg_replace('/\s+/', ' ', (string) $text));
    if ($clean === '') {
        return '';
    }
    if (function_exists('mb_strlen') && function_exists('mb_strimwidth')) {
        return mb_strlen($clean, 'UTF-8') > $limit
            ? mb_strimwidth($clean, 0, $limit, '...', 'UTF-8')
            : $clean;
    }
    return strlen($clean) > $limit ? substr($clean, 0, $limit - 3) . '...' : $clean;
}

/**
 * Deterministic color palette for product/category initial placeholders.
 */
function getPlaceholderColor(int $seed): string
{
    $palette = [
        '#1b5e20', // Deep Forest Green
        '#0d47a1', // Cobalt Blue
        '#4a148c', // Deep Plum
        '#006064', // Dark Teal
        '#bf360c', // Burnt Amber
        '#2e7d32', // Emerald Green
        '#1565c0', // Ocean Blue
        '#6a1b9a', // Rich Violet
    ];
    return $palette[abs($seed) % count($palette)];
}

/**
 * Check whether an image path exists as a readable file inside the project root.
 */
function resolveImageUrl(?string $relativePath): ?string
{
    $path = trim((string) $relativePath);
    if ($path === '') {
        return null;
    }
    $normalized = ltrim(str_replace('\\', '/', $path), '/');
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
    if (is_file($fullPath)) {
        return '/' . $normalized;
    }
    return null;
}

// Read filter parameters (support category_id primary, fallback to category for footer links)
$categoryId = filter_input(INPUT_GET, 'category_id', FILTER_VALIDATE_INT);
if (!$categoryId) {
    $categoryId = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT);
}
$categoryId = ($categoryId && $categoryId > 0) ? $categoryId : null;

$searchQuery = trim((string) ($_GET['search'] ?? ''));

// Handle Add-to-Cart POST submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_to_cart') {
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        $_SESSION['shop_flash'] = [
            'type' => 'error',
            'message' => 'Invalid request token. Please try again.',
        ];
    } elseif (!isLoggedIn()) {
        $_SESSION['shop_flash'] = [
            'type' => 'error',
            'message' => 'Please log in to add items to your cart.',
        ];
        redirectIfNotLoggedIn('/login.php');
    } else {
        $productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
        $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
        $quantity = ($quantity && $quantity > 0) ? $quantity : 1;

        if (!$productId || $productId <= 0) {
            $_SESSION['shop_flash'] = [
                'type' => 'error',
                'message' => 'Invalid product selected.',
            ];
        } else {
            try {
                $stmtProduct = $pdo->prepare('SELECT id, name, stock FROM products WHERE id = ? LIMIT 1');
                $stmtProduct->execute([$productId]);
                $targetProduct = $stmtProduct->fetch();

                if (!$targetProduct) {
                    $_SESSION['shop_flash'] = [
                        'type' => 'error',
                        'message' => 'The selected product could not be found.',
                    ];
                } elseif ((int) $targetProduct['stock'] <= 0) {
                    $_SESSION['shop_flash'] = [
                        'type' => 'error',
                        'message' => $targetProduct['name'] . ' is currently out of stock.',
                    ];
                } else {
                    $userId = getCurrentUserId();
                    $availableStock = (int) $targetProduct['stock'];

                    $stmtCart = $pdo->prepare('SELECT id, quantity FROM cart WHERE user_id = ? AND product_id = ? LIMIT 1');
                    $stmtCart->execute([$userId, $productId]);
                    $existingItem = $stmtCart->fetch();

                    if ($existingItem) {
                        $newQty = min($availableStock, (int) $existingItem['quantity'] + $quantity);
                        $stmtUpdate = $pdo->prepare('UPDATE cart SET quantity = ? WHERE id = ? AND user_id = ?');
                        $stmtUpdate->execute([$newQty, (int) $existingItem['id'], $userId]);
                    } else {
                        $addQty = min($availableStock, $quantity);
                        $stmtInsert = $pdo->prepare('INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)');
                        $stmtInsert->execute([$userId, $productId, $addQty]);
                    }

                    $_SESSION['shop_flash'] = [
                        'type' => 'success',
                        'message' => $targetProduct['name'] . ' added to your cart.',
                    ];
                }
            } catch (PDOException $ex) {
                error_log('Shop add to cart error: ' . $ex->getMessage());
                $_SESSION['shop_flash'] = [
                    'type' => 'error',
                    'message' => 'Could not update your cart right now. Please try again.',
                ];
            }
        }
    }

    // Preserve active query filters on redirect (PRG)
    $redirectParams = [];
    if ($categoryId !== null) {
        $redirectParams['category_id'] = $categoryId;
    }
    if ($searchQuery !== '') {
        $redirectParams['search'] = $searchQuery;
    }
    $redirectUrl = '/shop.php' . (!empty($redirectParams) ? '?' . http_build_query($redirectParams) : '');
    header('Location: ' . $redirectUrl);
    exit;
}

// Consume flash message if present
$flash = $_SESSION['shop_flash'] ?? null;
unset($_SESSION['shop_flash']);

// Fetch all categories along with product counts
$stmtCategories = $pdo->prepare(
    'SELECT c.id, c.name, c.description, c.image, COUNT(p.id) AS product_count
     FROM categories c
     LEFT JOIN products p ON p.category_id = c.id
     GROUP BY c.id, c.name, c.description, c.image
     ORDER BY c.id ASC'
);
$stmtCategories->execute();
$categories = $stmtCategories->fetchAll();

// Determine active category if category_id filter is provided
$activeCategory = null;
if ($categoryId !== null) {
    foreach ($categories as $cat) {
        if ((int) $cat['id'] === $categoryId) {
            $activeCategory = $cat;
            break;
        }
    }
}

// Build filtered products query using prepared statements
$whereClauses = [];
$queryParams = [];

if ($categoryId !== null) {
    $whereClauses[] = 'p.category_id = ?';
    $queryParams[] = $categoryId;
}

if ($searchQuery !== '') {
    // Escape LIKE wildcards so literal % or _ in user search behave safely
    $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $searchQuery);
    $whereClauses[] = 'p.name LIKE ?';
    $queryParams[] = '%' . $escapedSearch . '%';
}

$sqlProducts = 'SELECT p.id, p.name, p.description, p.price, p.image, p.category_id, p.stock,
                       c.name AS category_name,
                       COALESCE(ROUND(AVG(r.rating), 1), 0) AS avg_rating,
                       COUNT(r.id) AS review_count
                FROM products p
                INNER JOIN categories c ON c.id = p.category_id
                LEFT JOIN reviews r ON r.product_id = p.id';

if (!empty($whereClauses)) {
    $sqlProducts .= ' WHERE ' . implode(' AND ', $whereClauses);
}

$sqlProducts .= ' GROUP BY p.id, p.name, p.description, p.price, p.image, p.category_id, p.stock, c.name
                  ORDER BY p.category_id ASC, p.id ASC';

$stmtProducts = $pdo->prepare($sqlProducts);
$stmtProducts->execute($queryParams);
$products = $stmtProducts->fetchAll();

$pageTitle = $activeCategory
    ? e($activeCategory['name']) . ' - Shop | NutraForge'
    : 'Shop Supplements & Fitness Foods | NutraForge';

require_once __DIR__ . '/includes/header.php';
?>

<style>
    .shop-container {
        max-width: 1200px;
        margin: 0 auto;
        padding: 2rem 1.25rem 3.5rem;
    }
    .shop-header {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: flex-end;
        gap: 1.25rem;
        margin-bottom: 2rem;
    }
    .shop-title {
        margin: 0 0 0.35rem;
        font-size: 2rem;
        color: #1a2e22;
    }
    .shop-subtitle {
        margin: 0;
        color: #52665a;
        font-size: 1rem;
    }
    .search-bar {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        flex: 1 1 320px;
        max-width: 460px;
    }
    .search-bar input[type="search"] {
        flex: 1;
        padding: 0.7rem 0.95rem;
        border: 1px solid #cbd8cf;
        border-radius: 8px;
        font-size: 0.95rem;
        background: #fff;
        color: #1a2e22;
    }
    .search-bar input[type="search"]:focus {
        outline: none;
        border-color: #1b5e20;
        box-shadow: 0 0 0 3px rgba(27, 94, 32, 0.12);
    }
    .search-bar button {
        padding: 0.7rem 1.2rem;
        background: #1b5e20;
        color: #fff;
        border: none;
        border-radius: 8px;
        font-weight: 600;
        cursor: pointer;
    }
    .search-bar button:hover {
        background: #144718;
    }
    .search-clear {
        padding: 0.65rem 0.9rem;
        color: #455a4e;
        text-decoration: none;
        border: 1px solid #d5dfd8;
        border-radius: 8px;
        font-size: 0.9rem;
        background: #f8fbf9;
    }
    .shop-alert {
        padding: 0.9rem 1.15rem;
        border-radius: 8px;
        margin-bottom: 1.5rem;
        font-weight: 500;
    }
    .shop-alert-success {
        background: #e8f5e9;
        color: #1b5e20;
        border: 1px solid #a5d6a7;
    }
    .shop-alert-error {
        background: #ffebee;
        color: #b71c1c;
        border: 1px solid #ef9a9a;
    }
    .section-heading-row {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
        margin: 2rem 0 1rem;
    }
    .section-heading {
        margin: 0;
        font-size: 1.35rem;
        color: #1a2e22;
    }
    .filter-reset-link {
        color: #1b5e20;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.95rem;
    }
    .filter-reset-link:hover {
        text-decoration: underline;
    }
    .category-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
        gap: 1.25rem;
        margin-bottom: 2.5rem;
    }
    .category-card {
        display: flex;
        flex-direction: column;
        background: #fff;
        border: 2px solid #e4ece6;
        border-radius: 12px;
        overflow: hidden;
        text-decoration: none;
        color: inherit;
        transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
    }
    .category-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 22px rgba(17, 45, 28, 0.08);
        border-color: #81c784;
    }
    .category-card.active {
        border-color: #1b5e20;
        box-shadow: 0 8px 20px rgba(27, 94, 32, 0.15);
    }
    .category-media {
        height: 130px;
        width: 100%;
        overflow: hidden;
    }
    .category-media img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .img-initial-placeholder {
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #ffffff;
        font-weight: 700;
        font-size: 3rem;
        letter-spacing: 0.02em;
        user-select: none;
    }
    .category-body {
        padding: 1rem 1.1rem 1.15rem;
        flex: 1;
        display: flex;
        flex-direction: column;
    }
    .category-title-row {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 0.5rem;
        margin-bottom: 0.45rem;
    }
    .category-name {
        margin: 0;
        font-size: 1.1rem;
        color: #1a2e22;
    }
    .category-count {
        font-size: 0.8rem;
        font-weight: 600;
        color: #1b5e20;
        background: #e8f5e9;
        padding: 0.15rem 0.55rem;
        border-radius: 999px;
        white-space: nowrap;
    }
    .category-desc {
        margin: 0;
        font-size: 0.88rem;
        color: #556b5e;
        line-height: 1.45;
    }
    .product-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(265px, 1fr));
        gap: 1.5rem;
    }
    .product-card {
        display: flex;
        flex-direction: column;
        background: #fff;
        border: 1px solid #e2ebe4;
        border-radius: 12px;
        overflow: hidden;
        transition: transform 0.18s ease, box-shadow 0.18s ease;
    }
    .product-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 12px 24px rgba(17, 45, 28, 0.08);
    }
    .product-media {
        position: relative;
        height: 200px;
        width: 100%;
        overflow: hidden;
        background: #f4f7f5;
    }
    .product-media img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .product-category-pill {
        position: absolute;
        top: 0.75rem;
        left: 0.75rem;
        background: rgba(255, 255, 255, 0.92);
        color: #1a2e22;
        font-size: 0.75rem;
        font-weight: 600;
        padding: 0.25rem 0.6rem;
        border-radius: 999px;
    }
    .product-body {
        padding: 1.1rem 1.2rem 1.25rem;
        display: flex;
        flex-direction: column;
        flex: 1;
    }
    .product-title {
        margin: 0 0 0.45rem;
        font-size: 1.05rem;
        line-height: 1.35;
    }
    .product-title a {
        color: #1a2e22;
        text-decoration: none;
    }
    .product-title a:hover {
        color: #1b5e20;
    }
    .product-meta-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 0.65rem;
    }
    .product-price {
        font-size: 1.15rem;
        font-weight: 700;
        color: #1b5e20;
    }
    .product-rating-mini {
        font-size: 0.84rem;
        color: #5c6f63;
    }
    .product-rating-mini .star {
        color: #f59e0b;
    }
    .product-short-desc {
        margin: 0 0 1.1rem;
        font-size: 0.9rem;
        color: #52665a;
        line-height: 1.5;
        flex: 1;
    }
    .product-actions {
        display: flex;
        gap: 0.6rem;
        align-items: center;
        margin-top: auto;
    }
    .product-actions form {
        flex: 1;
        margin: 0;
    }
    .btn-cart {
        width: 100%;
        padding: 0.65rem 0.9rem;
        background: #1b5e20;
        color: #fff;
        border: none;
        border-radius: 8px;
        font-weight: 600;
        font-size: 0.9rem;
        cursor: pointer;
        transition: background-color 0.15s ease;
    }
    .btn-cart:hover:not(:disabled) {
        background: #144718;
    }
    .btn-cart:disabled {
        background: #b0bec5;
        cursor: not-allowed;
    }
    .btn-details {
        padding: 0.63rem 0.9rem;
        border: 1px solid #1b5e20;
        color: #1b5e20;
        background: #fff;
        border-radius: 8px;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.88rem;
        white-space: nowrap;
        text-align: center;
    }
    .btn-details:hover {
        background: #f1f8f2;
    }
    .empty-state {
        background: #f8fbf9;
        border: 1px dashed #c8d6cc;
        border-radius: 12px;
        padding: 2.5rem 1.5rem;
        text-align: center;
        color: #4c6154;
    }
    .empty-state a {
        display: inline-block;
        margin-top: 0.9rem;
        padding: 0.6rem 1.15rem;
        background: #1b5e20;
        color: #fff;
        border-radius: 8px;
        text-decoration: none;
        font-weight: 600;
    }
</style>

<div class="shop-container">
    <div class="shop-header">
        <div>
            <h1 class="shop-title">
                <?php echo $activeCategory ? e($activeCategory['name']) : 'Shop NutraForge Catalog'; ?>
            </h1>
            <p class="shop-subtitle">
                <?php if ($activeCategory): ?>
                    <?php echo e($activeCategory['description']); ?>
                <?php else: ?>
                    Science-backed proteins, essential vitamins, Ayurvedic extracts, and clean fitness foods.
                <?php endif; ?>
            </p>
        </div>

        <form class="search-bar" method="get" action="/shop.php" role="search" aria-label="Search products">
            <?php if ($categoryId !== null): ?>
                <input type="hidden" name="category_id" value="<?php echo (int) $categoryId; ?>">
            <?php endif; ?>
            <input
                type="search"
                name="search"
                value="<?php echo e($searchQuery); ?>"
                placeholder="Search products by name..."
                aria-label="Search products by name"
            >
            <button type="submit">Search</button>
            <?php if ($searchQuery !== ''): ?>
                <a class="search-clear" href="/shop.php<?php echo $categoryId !== null ? '?category_id=' . (int) $categoryId : ''; ?>">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($flash): ?>
        <div class="shop-alert <?php echo $flash['type'] === 'success' ? 'shop-alert-success' : 'shop-alert-error'; ?>" role="alert">
            <?php echo e($flash['message']); ?>
        </div>
    <?php endif; ?>

    <section aria-labelledby="categories-heading">
        <div class="section-heading-row">
            <h2 id="categories-heading" class="section-heading">Shop by Category</h2>
            <?php if ($categoryId !== null): ?>
                <a href="/shop.php<?php echo $searchQuery !== '' ? '?search=' . urlencode($searchQuery) : ''; ?>" class="filter-reset-link">
                    Show All Categories &rarr;
                </a>
            <?php endif; ?>
        </div>

        <?php if (!empty($categories)): ?>
            <div class="category-grid">
                <?php foreach ($categories as $category): ?>
                    <?php
                    $catId = (int) $category['id'];
                    $isActive = ($categoryId !== null && $categoryId === $catId);
                    $catImageUrl = resolveImageUrl($category['image']);
                    $catUrlParams = ['category_id' => $catId];
                    if ($searchQuery !== '') {
                        $catUrlParams['search'] = $searchQuery;
                    }
                    $catHref = '/shop.php?' . http_build_query($catUrlParams);
                    ?>
                    <a href="<?php echo e($catHref); ?>" class="category-card<?php echo $isActive ? ' active' : ''; ?>">
                        <div class="category-media">
                            <?php if ($catImageUrl !== null): ?>
                                <img src="<?php echo e($catImageUrl); ?>" alt="<?php echo e($category['name']); ?>">
                            <?php else: ?>
                                <div class="img-initial-placeholder" style="background-color: <?php echo e(getPlaceholderColor($catId)); ?>;">
                                    <?php echo e(getInitial($category['name'])); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="category-body">
                            <div class="category-title-row">
                                <h3 class="category-name"><?php echo e($category['name']); ?></h3>
                                <span class="category-count"><?php echo (int) $category['product_count']; ?> items</span>
                            </div>
                            <p class="category-desc"><?php echo e(truncateText($category['description'], 105)); ?></p>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <p>No categories are available at the moment.</p>
            </div>
        <?php endif; ?>
    </section>

    <section aria-labelledby="products-heading">
        <div class="section-heading-row">
            <h2 id="products-heading" class="section-heading">
                <?php if ($activeCategory && $searchQuery !== ''): ?>
                    <?php echo e($activeCategory['name']); ?> matching "<?php echo e($searchQuery); ?>"
                <?php elseif ($activeCategory): ?>
                    <?php echo e($activeCategory['name']); ?> Products (<?php echo count($products); ?>)
                <?php elseif ($searchQuery !== ''): ?>
                    Search Results for "<?php echo e($searchQuery); ?>" (<?php echo count($products); ?>)
                <?php else: ?>
                    All Products (<?php echo count($products); ?>)
                <?php endif; ?>
            </h2>
            <?php if ($categoryId !== null || $searchQuery !== ''): ?>
                <a href="/shop.php" class="filter-reset-link">Reset All Filters</a>
            <?php endif; ?>
        </div>

        <?php if (!empty($products)): ?>
            <div class="product-grid">
                <?php foreach ($products as $product): ?>
                    <?php
                    $prodId = (int) $product['id'];
                    $prodImageUrl = resolveImageUrl($product['image']);
                    $inStock = (int) $product['stock'] > 0;
                    $reviewCount = (int) $product['review_count'];
                    $avgRating = number_format((float) $product['avg_rating'], 1);
                    ?>
                    <article class="product-card">
                        <a href="/product.php?id=<?php echo $prodId; ?>" class="product-media" aria-label="<?php echo e($product['name']); ?>">
                            <?php if ($prodImageUrl !== null): ?>
                                <img src="<?php echo e($prodImageUrl); ?>" alt="<?php echo e($product['name']); ?>">
                            <?php else: ?>
                                <div class="img-initial-placeholder" style="background-color: <?php echo e(getPlaceholderColor($prodId + 2)); ?>;">
                                    <?php echo e(getInitial($product['name'])); ?>
                                </div>
                            <?php endif; ?>
                            <span class="product-category-pill"><?php echo e($product['category_name']); ?></span>
                        </a>

                        <div class="product-body">
                            <h3 class="product-title">
                                <a href="/product.php?id=<?php echo $prodId; ?>"><?php echo e($product['name']); ?></a>
                            </h3>

                            <div class="product-meta-row">
                                <span class="product-price">&#8377;<?php echo number_format((float) $product['price'], 2); ?></span>
                                <span class="product-rating-mini">
                                    <?php if ($reviewCount > 0): ?>
                                        <span class="star" aria-hidden="true">&#9733;</span> <?php echo $avgRating; ?> (<?php echo $reviewCount; ?>)
                                    <?php else: ?>
                                        No reviews yet
                                    <?php endif; ?>
                                </span>
                            </div>

                            <p class="product-short-desc">
                                <?php echo e(truncateText($product['description'], 115)); ?>
                            </p>

                            <div class="product-actions">
                                <form method="post" action="/shop.php<?php
                                    $actionQuery = [];
                                    if ($categoryId !== null) {
                                        $actionQuery['category_id'] = $categoryId;
                                    }
                                    if ($searchQuery !== '') {
                                        $actionQuery['search'] = $searchQuery;
                                    }
                                    echo !empty($actionQuery) ? '?' . e(http_build_query($actionQuery)) : '';
                                ?>">
                                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="action" value="add_to_cart">
                                    <input type="hidden" name="product_id" value="<?php echo $prodId; ?>">
                                    <input type="hidden" name="quantity" value="1">
                                    <button
                                        type="submit"
                                        class="btn-cart"
                                        data-product-id="<?php echo $prodId; ?>"
                                        <?php echo !$inStock ? 'disabled' : ''; ?>
                                    >
                                        <?php echo $inStock ? 'Add to Cart' : 'Out of Stock'; ?>
                                    </button>
                                </form>
                                <a href="/product.php?id=<?php echo $prodId; ?>" class="btn-details">View Details</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <p>No products matched your current filter or search query.</p>
                <a href="/shop.php">Browse All Products</a>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
