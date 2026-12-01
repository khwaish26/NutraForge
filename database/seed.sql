-- NutraForge Seed Data
-- Run after schema.sql to populate sample users and product reviews.

USE nutraforge_db;

-- Sample users (password for both accounts is 'password' using PHP default bcrypt)
INSERT INTO users (id, name, email, password, phone) VALUES
(1, 'Aarav Sharma', 'aarav.sharma@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '9876543210'),
(2, 'Priya Nair', 'priya.nair@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', '9123456780');

-- Sample product reviews
INSERT INTO reviews (user_id, product_id, rating, comment) VALUES
(1, 1, 5, 'Mixes effortlessly in water without clumps and tastes great after heavy lifting sessions.'),
(2, 2, 4, 'Finally a plant protein that is easy on the stomach and has a smooth texture.'),
(1, 4, 5, 'Noticeable improvement in daily energy levels within two weeks of starting these multivitamins.'),
(2, 7, 5, 'KSM-66 Ashwagandha really helped my sleep quality and recovery after evening workouts.'),
(1, 10, 5, 'Great consistency and extra protein boost in my morning oats.'),
(2, 12, 4, 'Convenient post-gym snack with solid macros and not overly sweet.');
