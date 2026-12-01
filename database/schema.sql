-- NutraForge MySQL Database Schema
-- Compatible with MySQL 8.0+ / MariaDB 10.4+

CREATE DATABASE IF NOT EXISTS nutraforge_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE nutraforge_db;

-- Drop tables in reverse dependency order for clean re-imports
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS diet_plans;
DROP TABLE IF EXISTS bmi_records;
DROP TABLE IF EXISTS reviews;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS cart;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS admin;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    phone VARCHAR(15) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Admin table
CREATE TABLE admin (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Categories table
CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    image VARCHAR(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Products table
CREATE TABLE products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL,
    image VARCHAR(255) DEFAULT NULL,
    category_id INT NOT NULL,
    stock INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_products_category
        FOREIGN KEY (category_id) REFERENCES categories(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Cart table
CREATE TABLE cart (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT DEFAULT 1,
    CONSTRAINT fk_cart_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_cart_product
        FOREIGN KEY (product_id) REFERENCES products(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Orders table
CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    total DECIMAL(10,2) NOT NULL,
    status ENUM('pending', 'processing', 'shipped', 'delivered', 'cancelled') DEFAULT 'pending',
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL,
    phone VARCHAR(15) NOT NULL,
    address TEXT NOT NULL,
    city VARCHAR(100) NOT NULL,
    state VARCHAR(100) NOT NULL,
    pincode VARCHAR(10) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_orders_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Order items table
CREATE TABLE order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    CONSTRAINT fk_order_items_order
        FOREIGN KEY (order_id) REFERENCES orders(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_order_items_product
        FOREIGN KEY (product_id) REFERENCES products(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Reviews table
CREATE TABLE reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    comment TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reviews_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_reviews_product
        FOREIGN KEY (product_id) REFERENCES products(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. BMI records table
CREATE TABLE bmi_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    height DECIMAL(5,2) NOT NULL,
    weight DECIMAL(5,2) NOT NULL,
    age INT NOT NULL,
    gender ENUM('male', 'female') NOT NULL,
    activity_level ENUM('sedentary', 'light', 'moderate', 'active', 'very_active') NOT NULL,
    bmi_value DECIMAL(5,2) NOT NULL,
    category VARCHAR(20) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_bmi_records_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Diet plans table
CREATE TABLE diet_plans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    bmi_record_id INT NOT NULL,
    plan_data JSON NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_diet_plans_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_diet_plans_bmi_record
        FOREIGN KEY (bmi_record_id) REFERENCES bmi_records(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Default Data
-- ============================================================================

-- Default admin account (bcrypt hash of 'password')
INSERT INTO admin VALUES(1, 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- Default categories
INSERT INTO categories (id, name, description, image) VALUES
(1, 'Proteins', 'High-purity whey isolates, plant protein blends, and recovery formulas to support lean muscle growth and strength.', '/assets/images/categories/proteins.jpg'),
(2, 'Vitamins', 'Essential daily multivitamins, omega fatty acids, and targeted micronutrients for immunity, energy, and overall wellness.', '/assets/images/categories/vitamins.jpg'),
(3, 'Ayurvedic Supplements', 'Traditional botanical extracts and adaptogenic herbs formulated to boost vitality, stress resilience, and metabolic balance.', '/assets/images/categories/ayurvedic.jpg'),
(4, 'Fitness Foods', 'Nutrient-dense superfoods, high-protein snacks, and clean energy fuels crafted for active lifestyles and daily nutrition.', '/assets/images/categories/fitness-foods.jpg');

-- Sample products (3 per category = 12 products)
INSERT INTO products (id, name, description, price, image, category_id, stock) VALUES
-- Proteins (category_id = 1)
(1, 'NutraForge Gold Whey Protein Isolate (1 kg)', 'Ultra-filtered 100% whey protein isolate delivering 27g protein and 6g BCAAs per scoop with zero added sugar for rapid post-workout recovery.', 2499.00, '/assets/images/products/whey-isolate.jpg', 1, 45),
(2, 'PlantForce Pea & Brown Rice Protein (1 kg)', 'Complete vegan amino acid profile combining organic yellow pea and sprouted brown rice protein, fortified with digestive enzymes.', 1899.00, '/assets/images/products/plant-protein.jpg', 1, 32),
(3, 'NightCore Micellar Casein Protein (900 g)', 'Slow-digesting micellar casein providing sustained amino acid release over 8 hours to prevent overnight muscle breakdown.', 2299.00, '/assets/images/products/micellar-casein.jpg', 1, 28),

-- Vitamins (category_id = 2)
(4, 'VitalShield Daily Multivitamin (60 Tablets)', 'Comprehensive blend of 24 essential vitamins and minerals with zinc and vitamin D3 to support daily energy, immunity, and focus.', 649.00, '/assets/images/products/daily-multivitamin.jpg', 2, 80),
(5, 'DeepSea Triple Strength Omega-3 Fish Oil (60 Softgels)', 'Molecularly distilled fish oil delivering 900mg EPA and DHA per serving for cardiovascular, joint, and cognitive health.', 799.00, '/assets/images/products/omega3-fish-oil.jpg', 2, 65),
(6, 'SunBoost Vitamin D3 + K2 MK-7 (60 Capsules)', 'Synergistic vitamin D3 (2000 IU) and vitamin K2 formula to optimize calcium absorption, bone density, and immune resilience.', 549.00, '/assets/images/products/vitamin-d3-k2.jpg', 2, 70),

-- Ayurvedic Supplements (category_id = 3)
(7, 'KSM-66 Organic Ashwagandha Root Extract (60 Capsules)', 'Clinically standardized full-spectrum ashwagandha extract (600mg) to help manage cortisol, reduce stress, and improve stamina.', 699.00, '/assets/images/products/ashwagandha-ksm66.jpg', 3, 55),
(8, 'Pure Himalayan Shilajit Resin (20 g)', 'Purified high-altitude shilajit rich in fulvic acid and 84+ trace minerals to naturally elevate vitality, strength, and endurance.', 1299.00, '/assets/images/products/shilajit-resin.jpg', 3, 30),
(9, 'Triphala & Turmeric Gut Balance (90 Capsules)', 'Traditional triphala three-fruit blend paired with 95% curcuminoids and black pepper extract for digestion and inflammation support.', 499.00, '/assets/images/products/triphala-turmeric.jpg', 3, 60),

-- Fitness Foods (category_id = 4)
(10, 'ForgeCrunch High-Protein Peanut Butter (1 kg)', 'Slow-roasted stone-ground peanut butter infused with whey concentrate delivering 32g protein per 100g with no hydrogenated oils.', 599.00, '/assets/images/products/protein-peanut-butter.jpg', 4, 90),
(11, 'PowerOats Rolled Oats & Chia Supermix (1 kg)', 'Whole-grain rolled oats blended with black chia seeds, flaxseeds, and pumpkin seeds for sustained complex carbohydrate energy.', 399.00, '/assets/images/products/power-oats-chia.jpg', 4, 75),
(12, 'NutraBar Dark Chocolate Almond Protein Bars (Box of 6)', 'Chewy, guilt-free protein bars packed with 20g protein, roasted almonds, and prebiotic fiber with only 2g net sugar.', 699.00, '/assets/images/products/protein-bars-box.jpg', 4, 50);
