# NutraForge — AI-Powered Nutrition & Wellness Guide

NutraForge is a web-based nutrition, fitness, and supplement e-commerce platform built with **PHP**, **MySQL**, **HTML/CSS/JavaScript**, and a **Python** diet recommendation engine.

## Features

- **BMI Calculator (`bmi.php`)** — Computes Body Mass Index from height, weight, age, gender, and activity level, displays health classification and scale indicator, and saves BMI history for logged-in users.
- **ML-Based Diet Generator (`diet.php`, `ml/diet_generator.py`)** — Generates personalized daily calorie targets, macronutrient breakdowns, and meal plans based on BMI, age, gender, activity level, fitness goal, and dietary preference.
- **Shop by Category (`shop.php`, `product.php`)** — Browse and search supplements and fitness foods across four categories: **Proteins**, **Vitamins**, **Ayurvedic Supplements**, and **Fitness Foods**.
- **User Authentication & Reviews (`register.php`, `login.php`, `product.php`)** — Account registration, session login, and product star ratings/reviews.
- **Shopping Cart & Checkout (`cart.php`, `checkout.php`, `orders.php`)** — Add/update/remove cart items, place orders, and view order history.
- **Admin Panel (`admin/`)** — Manage products, orders, users, and reviews.

## Tech Stack

- **Backend:** PHP 8.x (PDO)
- **Database:** MySQL 8.x
- **Frontend:** HTML5, CSS3, JavaScript
- **Machine Learning:** Python 3 (`ml/diet_generator.py`)

## Local Setup

1. **Import the Database:**
   ```sql
   mysql -u root -p < database/schema.sql
   mysql -u root -p < database/seed.sql
   ```
2. **Configure Database Connection:**
   Update credentials in `config/database.php` if needed (defaults to `127.0.0.1`, database `nutraforge_db`, user `root`, empty password).
3. **Start the PHP Development Server:**
   ```bash
   php -S localhost:8000
   ```
4. **Open in Browser:**
   - Storefront: `http://localhost:8000`
   - Admin Panel: `http://localhost:8000/admin/login.php` (default username: `admin`, password: `password`)
