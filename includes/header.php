<?php
/**
 * Reusable Site Header
 *
 * Includes HTML5 boilerplate, responsive viewport, stylesheet link,
 * and dynamic navigation bar based on user authentication state.
 */

require_once __DIR__ . '/../config/session.php';

$pageTitle = $pageTitle ?? 'NutraForge - Precision Nutrition & Personalized Diet Plans';
$cartCount = 0;

if (isLoggedIn()) {
    try {
        if (!isset($pdo)) {
            $pdo = require __DIR__ . '/../config/database.php';
        }
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart WHERE user_id = ?');
        $stmt->execute([getCurrentUserId()]);
        $cartCount = (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        $cartCount = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" type="image/svg+xml" href="/assets/images/logo.svg">
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container header-inner">
            <a href="/index.php" class="brand-logo" aria-label="NutraForge Home">
                <svg class="brand-mark" viewBox="0 0 64 64" fill="none" aria-hidden="true">
                    <defs>
                        <linearGradient id="nfHeaderGrad" x1="6" y1="6" x2="58" y2="58" gradientUnits="userSpaceOnUse">
                            <stop offset="0%" stop-color="#15803d"/>
                            <stop offset="55%" stop-color="#22c55e"/>
                            <stop offset="100%" stop-color="#0ea5e9"/>
                        </linearGradient>
                    </defs>
                    <rect x="4" y="4" width="56" height="56" rx="16" fill="url(#nfHeaderGrad)"/>
                    <rect x="5" y="5" width="54" height="54" rx="15" stroke="#ffffff" stroke-opacity="0.25" stroke-width="1.5"/>
                    <path d="M45 18C32.5 18 22.5 24.8 19.5 36.2C18.7 39.2 19.3 42.3 21.1 44.7C23.5 46.5 26.7 47.1 29.8 46.2C40.8 43 46 32.2 45 18Z" fill="#ffffff"/>
                    <path d="M18 46.5C22.5 41.2 28.4 35.8 36.5 29.5" stroke="#15803d" stroke-width="2.8" stroke-linecap="round"/>
                    <path d="M27.5 37L31.5 38.8M32.5 32.5L36.2 34.2" stroke="#15803d" stroke-width="2.4" stroke-linecap="round"/>
                </svg>
                <span class="brand-wordmark">
                    <span class="brand-nutra">Nutra</span><span class="brand-forge">Forge</span>
                </span>
            </a>

            <button
                type="button"
                class="nav-toggle"
                aria-label="Toggle navigation menu"
                aria-expanded="false"
                aria-controls="primary-navigation"
            >
                <span class="nav-toggle-bar"></span>
                <span class="nav-toggle-bar"></span>
                <span class="nav-toggle-bar"></span>
            </button>

            <nav id="primary-navigation" class="main-nav" aria-label="Primary Navigation">
                <ul class="nav-list">
                    <li class="nav-item"><a href="/index.php" class="nav-link">Home</a></li>
                    <li class="nav-item"><a href="/shop.php" class="nav-link">Shop</a></li>
                    <li class="nav-item"><a href="/bmi.php" class="nav-link">BMI Calculator</a></li>
                    <li class="nav-item"><a href="/diet.php" class="nav-link">Diet Generator</a></li>

                    <?php if (isLoggedIn()): ?>
                        <li class="nav-item">
                            <a href="/cart.php" class="nav-link nav-cart-link">
                                Cart
                                <span class="cart-badge" id="cart-count-badge"><?php echo $cartCount; ?></span>
                            </a>
                        </li>
                        <li class="nav-item"><a href="/orders.php" class="nav-link">My Orders</a></li>
                        <li class="nav-item"><a href="/logout.php" class="nav-link nav-link-logout">Logout</a></li>
                    <?php else: ?>
                        <li class="nav-item"><a href="/login.php" class="nav-link">Login</a></li>
                        <li class="nav-item"><a href="/register.php" class="nav-link nav-link-cta">Register</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    </header>

    <main class="main-content">
