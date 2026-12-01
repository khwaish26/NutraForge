<?php
/**
 * NutraForge Home Page
 *
 * Landing page featuring the hero banner, product categories, featured database
 * products, 3-step workflow overview, and platform value propositions.
 */

$pageTitle = 'NutraForge - AI-Powered Nutrition & Wellness Guide';

include 'includes/header.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $pdo = require 'config/database.php';
}

// Default category definitions matching schema.sql (ids 1..4)
$categories = [
    [
        'id'          => 1,
        'name'        => 'Proteins',
        'description' => 'Ultra-filtered whey isolates, plant protein blends, and sustained-release recovery formulas.',
        'badge'       => 'Muscle & Recovery',
        'icon'        => 'protein',
        'image'       => 'assets/images/categories/proteins.jpg',
    ],
    [
        'id'          => 2,
        'name'        => 'Vitamins',
        'description' => 'Daily multivitamins, triple-strength omega-3s, and essential micronutrients for immunity.',
        'badge'       => 'Daily Vitality',
        'icon'        => 'vitamin',
        'image'       => 'assets/images/categories/vitamins.jpg',
    ],
    [
        'id'          => 3,
        'name'        => 'Ayurvedic Supplements',
        'description' => 'Clinically standardized ashwagandha, pure shilajit, and botanicals for stress & stamina.',
        'badge'       => 'Herbal Science',
        'icon'        => 'ayurvedic',
        'image'       => 'assets/images/categories/ayurvedic.jpg',
    ],
    [
        'id'          => 4,
        'name'        => 'Fitness Foods',
        'description' => 'High-protein nut butters, whole-grain supermixes, and clean snack bars for active days.',
        'badge'       => 'Clean Fuel',
        'icon'        => 'food',
        'image'       => 'assets/images/categories/fitness-foods.jpg',
    ],
];

// Fetch 6 featured products from the database
$featuredProducts = [];
try {
    $stmt = $pdo->query(
        'SELECT p.id, p.name, p.description, p.price, p.image, p.category_id, p.stock,
                c.name AS category_name
         FROM products p
         LEFT JOIN categories c ON p.category_id = c.id
         ORDER BY p.id ASC
         LIMIT 6'
    );
    $featuredProducts = $stmt->fetchAll();
} catch (Throwable $e) {
    error_log('Home page featured products query failed: ' . $e->getMessage());
    $featuredProducts = [];
}

/**
 * Render an inline SVG icon for category and feature cards.
 */
function renderCategoryIcon(string $type): string
{
    switch ($type) {
        case 'protein':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6.5 6.5h11v11h-11z"/><path d="M3 9v6"/><path d="M21 9v6"/><path d="M9 3h6"/><path d="M12 10v4"/><path d="M10 12h4"/></svg>';
        case 'vitamin':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m10.5 20.5 10-10a4.95 4.95 0 1 0-7-7l-10 10a4.95 4.95 0 1 0 7 7Z"/><path d="m8.5 8.5 7 7"/></svg>';
        case 'ayurvedic':
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>';
        case 'food':
        default:
            return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a4 4 0 0 0-4 4v2H6a2 2 0 0 0-2 2v9a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-9a2 2 0 0 0-2-2h-2V6a4 4 0 0 0-4-4Z"/><path d="M9 13h6"/><path d="M12 10v6"/></svg>';
    }
}
?>

<!-- Hero Section -->
<section class="hero">
    <div class="container hero-inner">
        <div class="hero-content">
            <span class="hero-eyebrow">Precision Health &amp; Smart Supplementation</span>
            <h1>NutraForge</h1>
            <p class="hero-tagline">AI-Powered Nutrition &amp; Wellness Guide</p>
            <p class="hero-description">
                Analyze your body metrics in seconds, generate personalized macro-balanced diet
                plans, and fuel your routine with clean, lab-tested supplements tailored to your goals.
            </p>
            <div class="hero-actions">
                <a href="bmi.php" class="btn btn-primary btn-lg">Calculate BMI</a>
                <a href="shop.php" class="btn btn-secondary btn-lg">Shop Now</a>
            </div>
            <div class="hero-metrics">
                <div class="hero-metric">
                    <strong>AI-Guided</strong>
                    <span>Custom Diet Blueprints</span>
                </div>
                <div class="hero-metric">
                    <strong>100% Pure</strong>
                    <span>Lab-Tested Formulas</span>
                </div>
                <div class="hero-metric">
                    <strong>4 Core Lines</strong>
                    <span>Targeted Daily Nutrition</span>
                </div>
            </div>
        </div>

        <div class="hero-visual">
            <div class="hero-photo-frame">
                <img src="assets/images/sections/hero-wellness.jpg" alt="Fresh balanced nutrition bowl">
            </div>
            <div class="hero-card hero-card-primary" aria-hidden="true">
                <div class="hero-card-label">Live Wellness Snapshot</div>
                <div class="hero-card-title">Personalized Daily Targets</div>
                <div class="hero-macro-preview">
                    <div class="hero-macro-row">
                        <span>Protein</span>
                        <span>145g</span>
                    </div>
                    <div class="hero-macro-bar"><span style="width: 78%;"></span></div>
                    <div class="hero-macro-row">
                        <span>Complex Carbs</span>
                        <span>220g</span>
                    </div>
                    <div class="hero-macro-bar"><span class="bar-blue" style="width: 65%;"></span></div>
                    <div class="hero-macro-row">
                        <span>Healthy Fats</span>
                        <span>60g</span>
                    </div>
                    <div class="hero-macro-bar"><span class="bar-amber" style="width: 52%;"></span></div>
                </div>
                <div class="hero-card-footer">
                    <span class="status-dot"></span> Synced with BMI &amp; Activity Profile
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Shop by Category Section -->
<section class="section categories-section" id="categories">
    <div class="container">
        <div class="section-header text-center">
            <span class="section-kicker">Curated Catalog</span>
            <h2>Shop by Category</h2>
            <p class="section-subtitle">
                Targeted formulations across sports nutrition, daily micronutrients, Ayurveda, and clean whole foods.
            </p>
        </div>

        <div class="category-grid">
            <?php foreach ($categories as $category): ?>
                <a href="shop.php?category_id=<?php echo (int) $category['id']; ?>" class="category-card">
                    <?php if (!empty($category['image']) && file_exists(__DIR__ . '/' . $category['image'])): ?>
                        <div class="home-category-media">
                            <img src="<?php echo htmlspecialchars($category['image'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8'); ?>" loading="lazy">
                        </div>
                    <?php else: ?>
                        <div class="category-icon">
                            <?php echo renderCategoryIcon($category['icon']); ?>
                        </div>
                    <?php endif; ?>
                    <span class="category-badge"><?php echo htmlspecialchars($category['badge'], ENT_QUOTES, 'UTF-8'); ?></span>
                    <h3><?php echo htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8'); ?></h3>
                    <p><?php echo htmlspecialchars($category['description'], ENT_QUOTES, 'UTF-8'); ?></p>
                    <span class="category-link-text">Explore Collection &rarr;</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Featured Products Section -->
<section class="section featured-section" id="featured-products">
    <div class="container">
        <div class="section-header section-header-split">
            <div>
                <span class="section-kicker">Top Formulations</span>
                <h2>Featured Products</h2>
                <p class="section-subtitle">
                    Clean, high-bioavailability nutrition essentials trusted by our wellness community.
                </p>
            </div>
            <a href="shop.php" class="btn btn-outline">View All Products</a>
        </div>

        <?php if (!empty($featuredProducts)): ?>
            <div class="product-grid">
                <?php foreach ($featuredProducts as $product): ?>
                    <?php
                        $productId = (int) $product['id'];
                        $productName = htmlspecialchars($product['name'], ENT_QUOTES, 'UTF-8');
                        $categoryName = htmlspecialchars($product['category_name'] ?? 'Supplements', ENT_QUOTES, 'UTF-8');
                        $rawDescription = trim((string) ($product['description'] ?? ''));
                        $shortDescription = mb_strlen($rawDescription) > 105
                            ? mb_substr($rawDescription, 0, 102) . '...'
                            : $rawDescription;
                        $price = number_format((float) $product['price'], 2);
                        $stock = (int) ($product['stock'] ?? 0);
                        $imagePath = ltrim((string) ($product['image'] ?? ''), '/');
                        $hasLocalImage = $imagePath !== '' && file_exists(__DIR__ . '/' . $imagePath);
                    ?>
                    <article class="product-card">
                        <a href="product.php?id=<?php echo $productId; ?>" class="product-image-wrap">
                            <?php if ($hasLocalImage): ?>
                                <img src="<?php echo htmlspecialchars($imagePath, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo $productName; ?>" loading="lazy">
                            <?php else: ?>
                                <div class="product-image-placeholder" aria-label="<?php echo $productName; ?>">
                                    <span><?php echo $categoryName; ?></span>
                                    <strong>NutraForge</strong>
                                </div>
                            <?php endif; ?>
                            <span class="product-badge"><?php echo $categoryName; ?></span>
                        </a>

                        <div class="product-card-body">
                            <h3>
                                <a href="product.php?id=<?php echo $productId; ?>"><?php echo $productName; ?></a>
                            </h3>
                            <p class="product-excerpt">
                                <?php echo htmlspecialchars($shortDescription, ENT_QUOTES, 'UTF-8'); ?>
                            </p>

                            <div class="product-meta-row">
                                <span class="price">&#8377;<?php echo $price; ?></span>
                                <span class="stock-badge <?php echo $stock > 0 ? 'in-stock' : 'out-of-stock'; ?>">
                                    <?php echo $stock > 0 ? 'In Stock' : 'Out of Stock'; ?>
                                </span>
                            </div>

                            <div class="product-card-actions">
                                <a href="product.php?id=<?php echo $productId; ?>" class="btn btn-outline btn-sm">Details</a>
                                <?php if ($stock > 0): ?>
                                    <form action="cart.php" method="POST" class="inline-cart-form">
                                        <input type="hidden" name="action" value="add">
                                        <input type="hidden" name="product_id" value="<?php echo $productId; ?>">
                                        <input type="hidden" name="quantity" value="1">
                                        <button type="submit" class="btn btn-primary btn-sm btn-cart">Add to Cart</button>
                                    </form>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary btn-sm btn-cart" disabled>Unavailable</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <h3>Catalog Loading Soon</h3>
                <p>No featured products are currently available. Visit the shop to browse upcoming formulations.</p>
                <a href="shop.php" class="btn btn-primary mt-2">Go to Shop</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- How It Works Section -->
<section class="section how-it-works" id="how-it-works">
    <div class="container">
        <div class="section-header text-center">
            <span class="section-kicker">3-Step Guided Flow</span>
            <h2>How It Works</h2>
            <p class="section-subtitle">
                From body composition metrics to daily meal planning and targeted supplementation in minutes.
            </p>
        </div>

        <div class="steps-grid">
            <article class="step-card">
                <div class="step-number">01</div>
                <h3>Calculate BMI</h3>
                <p>
                    Enter your height, weight, age, gender, and activity level to compute your BMI score
                    and understand your baseline metabolic category.
                </p>
                <a href="bmi.php" class="step-link">Start Assessment &rarr;</a>
            </article>

            <article class="step-card">
                <div class="step-number">02</div>
                <h3>Get Diet Plan</h3>
                <p>
                    Our AI-powered planner converts your BMI record into a structured daily meal schedule
                    with balanced protein, carb, and healthy fat targets.
                </p>
                <a href="diet.php" class="step-link">Generate Plan &rarr;</a>
            </article>

            <article class="step-card">
                <div class="step-number">03</div>
                <h3>Shop Supplements</h3>
                <p>
                    Fill daily nutritional gaps effortlessly with pure whey isolates, essential vitamins,
                    Ayurvedic adaptogens, and clean fitness foods.
                </p>
                <a href="shop.php" class="step-link">Browse Store &rarr;</a>
            </article>
        </div>
    </div>
</section>

<!-- Why NutraForge Section -->
<section class="section features-section" id="why-nutraforge">
    <div class="container">
        <div class="section-header text-center">
            <span class="section-kicker">The NutraForge Advantage</span>
            <h2>Why NutraForge</h2>
            <p class="section-subtitle">
                Built to bridge intelligent nutrition science with clean everyday supplementation.
            </p>
        </div>

        <div class="feature-grid">
            <article class="feature-card">
                <div class="feature-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2v4"/><path d="M12 18v4"/><path d="M4.93 4.93l2.83 2.83"/><path d="M16.24 16.24l2.83 2.83"/><path d="M2 12h4"/><path d="M18 12h4"/><path d="M4.93 19.07l2.83-2.83"/><path d="M16.24 7.76l2.83-2.83"/><circle cx="12" cy="12" r="4"/></svg>
                </div>
                <h3>AI-Powered</h3>
                <p>
                    Intelligent calorie and macronutrient modeling dynamically adapts recommendations
                    based on your body profile and activity level.
                </p>
            </article>

            <article class="feature-card">
                <div class="feature-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                </div>
                <h3>Personalized</h3>
                <p>
                    No generic templates—every diet blueprint and supplement pick aligns with your
                    recorded BMI history and wellness targets.
                </p>
            </article>

            <article class="feature-card">
                <div class="feature-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 3h6"/><path d="M10 3v5l-5 8.5A2 2 0 0 0 6.72 19.5h10.56a2 2 0 0 0 1.72-3L14 8V3"/><path d="M8.5 14h7"/></svg>
                </div>
                <h3>Science-Backed</h3>
                <p>
                    Formulas feature clinically studied dosages, transparent ingredient labels, and
                    standardized botanicals with zero unnecessary fillers.
                </p>
            </article>

            <article class="feature-card">
                <div class="feature-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="m9 12 2 2 4-4"/></svg>
                </div>
                <h3>Easy to Use</h3>
                <p>
                    Track your BMI progress, revisit saved meal plans, manage your cart, and follow
                    orders from one fast, mobile-ready interface.
                </p>
            </article>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
