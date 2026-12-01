<?php
/**
 * NutraForge - Product Detail Page
 *
 * Accepts ?id=X, displays full product details, quantity-enabled Add to Cart,
 * average rating, customer reviews, and an authenticated review submission form.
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
 * Extract uppercase initial character for placeholder images.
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
 * Deterministic color palette for product initial placeholders.
 */
function getPlaceholderColor(int $seed): string
{
    $palette = [
        '#1b5e20',
        '#0d47a1',
        '#4a148c',
        '#006064',
        '#bf360c',
        '#2e7d32',
        '#1565c0',
        '#6a1b9a',
    ];
    return $palette[abs($seed) % count($palette)];
}

/**
 * Check whether an image file exists inside the project root.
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

/**
 * Render accessible 5-star visual rating markup.
 */
function renderStars(float $rating): string
{
    $rounded = (int) round($rating);
    $rounded = max(0, min(5, $rounded));
    $output = '';
    for ($i = 1; $i <= 5; $i++) {
        if ($i <= $rounded) {
            $output .= '<span class="star-filled" aria-hidden="true">&#9733;</span>';
        } else {
            $output .= '<span class="star-empty" aria-hidden="true">&#9734;</span>';
        }
    }
    return $output;
}

$productId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$product = null;

if ($productId && $productId > 0) {
    $stmtProduct = $pdo->prepare(
        'SELECT p.id, p.name, p.description, p.price, p.image, p.category_id, p.stock, p.created_at,
                c.name AS category_name
         FROM products p
         INNER JOIN categories c ON c.id = p.category_id
         WHERE p.id = ?
         LIMIT 1'
    );
    $stmtProduct->execute([$productId]);
    $product = $stmtProduct->fetch();
}

// Handle POST actions (Add to Cart & Review Submission) when a valid product exists
if ($product && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['csrf_token'], $submittedToken)) {
        $_SESSION['product_flash'] = [
            'type' => 'error',
            'message' => 'Invalid security token. Please refresh and try again.',
        ];
        header('Location: /product.php?id=' . (int) $product['id']);
        exit;
    }

    if ($action === 'add_to_cart') {
        if (!isLoggedIn()) {
            $_SESSION['product_flash'] = [
                'type' => 'error',
                'message' => 'Please log in to add items to your cart.',
            ];
            redirectIfNotLoggedIn('/login.php');
        }

        $quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
        $availableStock = (int) $product['stock'];

        if ($availableStock <= 0) {
            $_SESSION['product_flash'] = [
                'type' => 'error',
                'message' => 'Sorry, this product is currently out of stock.',
            ];
        } elseif (!$quantity || $quantity < 1) {
            $_SESSION['product_flash'] = [
                'type' => 'error',
                'message' => 'Please enter a valid quantity of at least 1.',
            ];
        } else {
            $quantity = min($quantity, $availableStock);
            $userId = getCurrentUserId();

            try {
                $stmtCheck = $pdo->prepare('SELECT id, quantity FROM cart WHERE user_id = ? AND product_id = ? LIMIT 1');
                $stmtCheck->execute([$userId, (int) $product['id']]);
                $existingCart = $stmtCheck->fetch();

                if ($existingCart) {
                    $updatedQty = min($availableStock, (int) $existingCart['quantity'] + $quantity);
                    $stmtUpdate = $pdo->prepare('UPDATE cart SET quantity = ? WHERE id = ? AND user_id = ?');
                    $stmtUpdate->execute([$updatedQty, (int) $existingCart['id'], $userId]);
                } else {
                    $stmtInsert = $pdo->prepare('INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)');
                    $stmtInsert->execute([$userId, (int) $product['id'], $quantity]);
                }

                $_SESSION['product_flash'] = [
                    'type' => 'success',
                    'message' => $quantity . ' x ' . $product['name'] . ' added to your cart.',
                ];
            } catch (PDOException $ex) {
                error_log('Product add to cart error: ' . $ex->getMessage());
                $_SESSION['product_flash'] = [
                    'type' => 'error',
                    'message' => 'Unable to add item to cart right now. Please try again.',
                ];
            }
        }

        header('Location: /product.php?id=' . (int) $product['id']);
        exit;
    }

    if ($action === 'submit_review') {
        if (!isLoggedIn()) {
            $_SESSION['product_flash'] = [
                'type' => 'error',
                'message' => 'You must be logged in to submit a review.',
            ];
            redirectIfNotLoggedIn('/login.php');
        }

        $rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
        $comment = trim((string) ($_POST['comment'] ?? ''));

        if (!$rating || $rating < 1 || $rating > 5) {
            $_SESSION['product_flash'] = [
                'type' => 'error',
                'message' => 'Please select a star rating between 1 and 5.',
            ];
        } elseif ($comment === '') {
            $_SESSION['product_flash'] = [
                'type' => 'error',
                'message' => 'Please enter a review comment before submitting.',
            ];
        } else {
            try {
                $stmtInsertReview = $pdo->prepare(
                    'INSERT INTO reviews (user_id, product_id, rating, comment) VALUES (?, ?, ?, ?)'
                );
                $stmtInsertReview->execute([
                    getCurrentUserId(),
                    (int) $product['id'],
                    $rating,
                    $comment,
                ]);

                $_SESSION['product_flash'] = [
                    'type' => 'success',
                    'message' => 'Thank you! Your review has been published.',
                ];
            } catch (PDOException $ex) {
                error_log('Review insert error: ' . $ex->getMessage());
                $_SESSION['product_flash'] = [
                    'type' => 'error',
                    'message' => 'Failed to save your review. Please try again.',
                ];
            }
        }

        header('Location: /product.php?id=' . (int) $product['id'] . '#reviews');
        exit;
    }
}

$flash = $_SESSION['product_flash'] ?? null;
unset($_SESSION['product_flash']);

$reviews = [];
$reviewCount = 0;
$averageRating = 0.0;

if ($product) {
    $stmtAvg = $pdo->prepare(
        'SELECT COUNT(*) AS total_reviews, COALESCE(AVG(rating), 0) AS avg_rating
         FROM reviews
         WHERE product_id = ?'
    );
    $stmtAvg->execute([(int) $product['id']]);
    $ratingStats = $stmtAvg->fetch();
    $reviewCount = (int) ($ratingStats['total_reviews'] ?? 0);
    $averageRating = (float) ($ratingStats['avg_rating'] ?? 0.0);

    $stmtReviews = $pdo->prepare(
        'SELECT r.id, r.rating, r.comment, r.created_at, u.name AS user_name
         FROM reviews r
         INNER JOIN users u ON u.id = r.user_id
         WHERE r.product_id = ?
         ORDER BY r.created_at DESC, r.id DESC'
    );
    $stmtReviews->execute([(int) $product['id']]);
    $reviews = $stmtReviews->fetchAll();

    $pageTitle = e($product['name']) . ' | NutraForge';
} else {
    http_response_code(404);
    $pageTitle = 'Product Not Found | NutraForge';
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
    .product-page-container {
        max-width: 1120px;
        margin: 0 auto;
        padding: 2rem 1.25rem 3.5rem;
    }
    .breadcrumb-nav {
        font-size: 0.9rem;
        color: #5a6f62;
        margin-bottom: 1.5rem;
    }
    .breadcrumb-nav a {
        color: #1b5e20;
        text-decoration: none;
        font-weight: 500;
    }
    .breadcrumb-nav a:hover {
        text-decoration: underline;
    }
    .product-alert {
        padding: 0.9rem 1.15rem;
        border-radius: 8px;
        margin-bottom: 1.5rem;
        font-weight: 500;
    }
    .product-alert-success {
        background: #e8f5e9;
        color: #1b5e20;
        border: 1px solid #a5d6a7;
    }
    .product-alert-error {
        background: #ffebee;
        color: #b71c1c;
        border: 1px solid #ef9a9a;
    }
    .product-detail {
        display: grid;
        grid-template-columns: minmax(280px, 1fr) minmax(300px, 1.15fr);
        gap: 2.25rem;
        background: #fff;
        border: 1px solid #e2ebe4;
        border-radius: 14px;
        padding: 2rem;
        margin-bottom: 2.5rem;
    }
    @media (max-width: 780px) {
        .product-detail {
            grid-template-columns: 1fr;
            padding: 1.25rem;
        }
    }
    .product-image {
        border-radius: 12px;
        overflow: hidden;
        min-height: 360px;
        background: #f4f7f5;
        display: flex;
        align-items: stretch;
    }
    .product-image img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .product-image-placeholder {
        width: 100%;
        min-height: 360px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #ffffff;
        font-size: 6.5rem;
        font-weight: 700;
        user-select: none;
    }
    .product-info {
        display: flex;
        flex-direction: column;
    }
    .product-category-link {
        display: inline-block;
        align-self: flex-start;
        background: #e8f5e9;
        color: #1b5e20;
        padding: 0.3rem 0.75rem;
        border-radius: 999px;
        font-size: 0.82rem;
        font-weight: 600;
        text-decoration: none;
        margin-bottom: 0.75rem;
    }
    .product-category-link:hover {
        background: #d7eed9;
    }
    .product-info h1 {
        margin: 0 0 0.75rem;
        font-size: 1.85rem;
        color: #1a2e22;
        line-height: 1.25;
    }
    .product-rating-summary {
        display: flex;
        align-items: center;
        gap: 0.55rem;
        margin-bottom: 1rem;
        font-size: 0.95rem;
        color: #4f6457;
    }
    .star-rating {
        display: inline-flex;
        align-items: center;
        gap: 0.1rem;
        font-size: 1.15rem;
        line-height: 1;
    }
    .star-rating .star-filled {
        color: #f59e0b;
    }
    .star-rating .star-empty {
        color: #cbd5e1;
    }
    .product-detail-price {
        font-size: 1.75rem;
        font-weight: 700;
        color: #1b5e20;
        margin-bottom: 0.75rem;
    }
    .stock-badge {
        display: inline-block;
        font-size: 0.85rem;
        font-weight: 600;
        margin-bottom: 1.25rem;
    }
    .stock-in {
        color: #2e7d32;
    }
    .stock-out {
        color: #c62828;
    }
    .product-description {
        color: #3e5245;
        line-height: 1.65;
        font-size: 1rem;
        margin: 0 0 1.75rem;
    }
    .add-to-cart-form {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.85rem;
        margin-top: auto;
        padding-top: 1rem;
        border-top: 1px solid #ecf2ed;
    }
    .qty-label {
        font-weight: 600;
        color: #1a2e22;
        font-size: 0.95rem;
    }
    .qty-input {
        width: 82px;
        padding: 0.65rem 0.75rem;
        border: 1px solid #cbd8cf;
        border-radius: 8px;
        font-size: 1rem;
        text-align: center;
    }
    .btn-cart {
        padding: 0.75rem 1.65rem;
        background: #1b5e20;
        color: #fff;
        border: none;
        border-radius: 8px;
        font-weight: 600;
        font-size: 1rem;
        cursor: pointer;
    }
    .btn-cart:hover:not(:disabled) {
        background: #144718;
    }
    .btn-cart:disabled {
        background: #b0bec5;
        cursor: not-allowed;
    }
    .review-section {
        background: #fff;
        border: 1px solid #e2ebe4;
        border-radius: 14px;
        padding: 2rem;
    }
    .review-section-header {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        padding-bottom: 1.25rem;
        margin-bottom: 1.5rem;
        border-bottom: 1px solid #e7efe9;
    }
    .review-section-header h2 {
        margin: 0;
        font-size: 1.45rem;
        color: #1a2e22;
    }
    .average-rating-box {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        background: #f6faf7;
        padding: 0.55rem 1rem;
        border-radius: 10px;
        border: 1px solid #dfeae2;
    }
    .average-rating-score {
        font-size: 1.2rem;
        font-weight: 700;
        color: #1a2e22;
    }
    .review-form-box {
        background: #f8fbf9;
        border: 1px solid #dfeae2;
        border-radius: 10px;
        padding: 1.35rem;
        margin-bottom: 1.75rem;
    }
    .review-form-box h3 {
        margin: 0 0 1rem;
        font-size: 1.1rem;
        color: #1a2e22;
    }
    .rating-radio-group {
        display: flex;
        flex-wrap: wrap;
        gap: 0.85rem;
        margin-bottom: 1rem;
    }
    .rating-radio-option {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        background: #fff;
        border: 1px solid #d5e1d8;
        padding: 0.4rem 0.75rem;
        border-radius: 8px;
        cursor: pointer;
        font-size: 0.92rem;
    }
    .review-textarea {
        width: 100%;
        box-sizing: border-box;
        min-height: 95px;
        padding: 0.75rem;
        border: 1px solid #cbd8cf;
        border-radius: 8px;
        font-family: inherit;
        font-size: 0.95rem;
        margin-bottom: 0.9rem;
        resize: vertical;
    }
    .btn-submit-review {
        padding: 0.68rem 1.35rem;
        background: #1b5e20;
        color: #fff;
        border: none;
        border-radius: 8px;
        font-weight: 600;
        cursor: pointer;
    }
    .btn-submit-review:hover {
        background: #144718;
    }
    .review-login-prompt {
        background: #f8fbf9;
        border: 1px dashed #c8d6cc;
        border-radius: 10px;
        padding: 1rem 1.25rem;
        margin-bottom: 1.5rem;
        color: #4b6053;
    }
    .review-login-prompt a {
        color: #1b5e20;
        font-weight: 600;
    }
    .review-list {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }
    .review-card {
        border: 1px solid #e6eee8;
        border-radius: 10px;
        padding: 1.15rem 1.25rem;
        background: #fcfefd;
    }
    .review-card-top {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 0.5rem;
        margin-bottom: 0.5rem;
    }
    .review-author {
        font-weight: 700;
        color: #1a2e22;
    }
    .review-date {
        font-size: 0.84rem;
        color: #6a7e72;
    }
    .review-comment {
        margin: 0.55rem 0 0;
        color: #36493d;
        line-height: 1.55;
    }
    .not-found-box {
        background: #fff;
        border: 1px solid #e2ebe4;
        border-radius: 12px;
        padding: 3rem 1.5rem;
        text-align: center;
    }
    .not-found-box a {
        display: inline-block;
        margin-top: 1rem;
        padding: 0.65rem 1.25rem;
        background: #1b5e20;
        color: #fff;
        border-radius: 8px;
        text-decoration: none;
        font-weight: 600;
    }
</style>

<div class="product-page-container">
    <?php if (!$product): ?>
        <div class="not-found-box">
            <h1>Product Not Found</h1>
            <p>The product you are looking for does not exist or may have been removed.</p>
            <a href="/shop.php">Return to Shop</a>
        </div>
    <?php else: ?>
        <?php
        $prodId = (int) $product['id'];
        $prodStock = (int) $product['stock'];
        $prodImageUrl = resolveImageUrl($product['image']);
        ?>
        <nav class="breadcrumb-nav" aria-label="Breadcrumb">
            <a href="/shop.php">Shop</a> &rsaquo;
            <a href="/shop.php?category_id=<?php echo (int) $product['category_id']; ?>">
                <?php echo e($product['category_name']); ?>
            </a> &rsaquo;
            <span><?php echo e($product['name']); ?></span>
        </nav>

        <?php if ($flash): ?>
            <div class="product-alert <?php echo $flash['type'] === 'success' ? 'product-alert-success' : 'product-alert-error'; ?>" role="alert">
                <?php echo e($flash['message']); ?>
            </div>
        <?php endif; ?>

        <section class="product-detail">
            <div class="product-image">
                <?php if ($prodImageUrl !== null): ?>
                    <img src="<?php echo e($prodImageUrl); ?>" alt="<?php echo e($product['name']); ?>">
                <?php else: ?>
                    <div class="product-image-placeholder" style="background-color: <?php echo e(getPlaceholderColor($prodId + 2)); ?>;">
                        <?php echo e(getInitial($product['name'])); ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="product-info">
                <a href="/shop.php?category_id=<?php echo (int) $product['category_id']; ?>" class="product-category-link">
                    <?php echo e($product['category_name']); ?>
                </a>

                <h1><?php echo e($product['name']); ?></h1>

                <div class="product-rating-summary">
                    <div class="star-rating" aria-label="Average rating <?php echo number_format($averageRating, 1); ?> out of 5">
                        <?php echo renderStars($averageRating); ?>
                    </div>
                    <span>
                        <?php if ($reviewCount > 0): ?>
                            <?php echo number_format($averageRating, 1); ?> / 5 (<?php echo $reviewCount; ?> <?php echo $reviewCount === 1 ? 'review' : 'reviews'; ?>)
                        <?php else: ?>
                            No reviews yet
                        <?php endif; ?>
                    </span>
                </div>

                <div class="product-detail-price">&#8377;<?php echo number_format((float) $product['price'], 2); ?></div>

                <div class="stock-badge <?php echo $prodStock > 0 ? 'stock-in' : 'stock-out'; ?>">
                    <?php if ($prodStock > 0): ?>
                        In Stock (<?php echo $prodStock; ?> available)
                    <?php else: ?>
                        Out of Stock
                    <?php endif; ?>
                </div>

                <p class="product-description">
                    <?php echo nl2br(e($product['description'])); ?>
                </p>

                <form class="add-to-cart-form" method="post" action="/product.php?id=<?php echo $prodId; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                    <input type="hidden" name="action" value="add_to_cart">
                    <input type="hidden" name="product_id" value="<?php echo $prodId; ?>">

                    <label for="product-quantity" class="qty-label">Quantity:</label>
                    <input
                        id="product-quantity"
                        class="qty-input"
                        type="number"
                        name="quantity"
                        value="1"
                        min="1"
                        max="<?php echo max(1, $prodStock); ?>"
                        <?php echo $prodStock <= 0 ? 'disabled' : ''; ?>
                    >

                    <button
                        type="submit"
                        class="btn-cart"
                        data-product-id="<?php echo $prodId; ?>"
                        <?php echo $prodStock <= 0 ? 'disabled' : ''; ?>
                    >
                        <?php echo $prodStock > 0 ? 'Add to Cart' : 'Out of Stock'; ?>
                    </button>
                </form>
            </div>
        </section>

        <section id="reviews" class="review-section" aria-labelledby="reviews-heading">
            <div class="review-section-header">
                <h2 id="reviews-heading">Customer Reviews</h2>
                <div class="average-rating-box">
                    <div class="star-rating" aria-label="Average rating <?php echo number_format($averageRating, 1); ?> out of 5">
                        <?php echo renderStars($averageRating); ?>
                    </div>
                    <span class="average-rating-score"><?php echo number_format($averageRating, 1); ?> / 5</span>
                    <span>(<?php echo $reviewCount; ?>)</span>
                </div>
            </div>

            <?php if (isLoggedIn()): ?>
                <div class="review-form-box">
                    <h3>Write a Review</h3>
                    <form method="post" action="/product.php?id=<?php echo $prodId; ?>#reviews">
                        <input type="hidden" name="csrf_token" value="<?php echo e($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="action" value="submit_review">

                        <div class="rating-radio-group" role="radiogroup" aria-label="Star rating">
                            <?php for ($star = 5; $star >= 1; $star--): ?>
                                <label class="rating-radio-option">
                                    <input
                                        type="radio"
                                        name="rating"
                                        value="<?php echo $star; ?>"
                                        <?php echo $star === 5 ? 'checked' : ''; ?>
                                        required
                                    >
                                    <span><?php echo $star; ?> <?php echo $star === 1 ? 'Star' : 'Stars'; ?></span>
                                </label>
                            <?php endfor; ?>
                        </div>

                        <label for="review-comment" style="display:block;font-weight:600;margin-bottom:0.4rem;color:#1a2e22;">
                            Your Review
                        </label>
                        <textarea
                            id="review-comment"
                            name="comment"
                            class="review-textarea"
                            placeholder="Share your experience with this product..."
                            required
                        ></textarea>

                        <button type="submit" class="btn-submit-review">Submit Review</button>
                    </form>
                </div>
            <?php else: ?>
                <div class="review-login-prompt">
                    Please <a href="/login.php">log in</a> to share your rating and review for this product.
                </div>
            <?php endif; ?>

            <?php if (!empty($reviews)): ?>
                <div class="review-list">
                    <?php foreach ($reviews as $review): ?>
                        <?php $revRating = (int) $review['rating']; ?>
                        <article class="review-card">
                            <div class="review-card-top">
                                <span class="review-author"><?php echo e($review['user_name']); ?></span>
                                <span class="review-date">
                                    <?php echo e(date('M j, Y', strtotime((string) $review['created_at']))); ?>
                                </span>
                            </div>
                            <div class="star-rating" aria-label="Rated <?php echo $revRating; ?> out of 5 stars">
                                <?php echo renderStars((float) $revRating); ?>
                            </div>
                            <p class="review-comment"><?php echo nl2br(e($review['comment'])); ?></p>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p>No reviews yet. Be the first to review <?php echo e($product['name']); ?>!</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
