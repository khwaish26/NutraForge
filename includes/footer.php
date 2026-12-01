<?php
/**
 * Reusable Site Footer
 *
 * Closes the main content wrapper, renders the 4-column footer layout,
 * displays copyright notice, and loads the main application JavaScript.
 */
?>
    </main>

    <footer class="site-footer">
        <div class="container footer-grid">
            <section class="footer-col">
                <h3 class="footer-heading">About NutraForge</h3>
                <p class="footer-text">
                    NutraForge combines science-backed nutritional supplements with intelligent
                    BMI analytics and ML-powered diet planning to help you achieve sustainable
                    health and fitness goals.
                </p>
            </section>

            <section class="footer-col">
                <h3 class="footer-heading">Quick Links</h3>
                <ul class="footer-links">
                    <li><a href="/index.php">Home</a></li>
                    <li><a href="/shop.php">Shop Supplements</a></li>
                    <li><a href="/bmi.php">BMI Calculator</a></li>
                    <li><a href="/diet.php">Diet Generator</a></li>
                    <li><a href="/login.php">Account Login</a></li>
                </ul>
            </section>

            <section class="footer-col">
                <h3 class="footer-heading">Categories</h3>
                <ul class="footer-links">
                    <li><a href="/shop.php?category=1">Proteins</a></li>
                    <li><a href="/shop.php?category=2">Vitamins</a></li>
                    <li><a href="/shop.php?category=3">Ayurvedic Supplements</a></li>
                    <li><a href="/shop.php?category=4">Fitness Foods</a></li>
                </ul>
            </section>

            <section class="footer-col">
                <h3 class="footer-heading">Contact Info</h3>
                <address class="footer-contact">
                    <p>NutraForge Wellness Pvt. Ltd.</p>
                    <p>Email: <a href="mailto:support@nutraforge.com">support@nutraforge.com</a></p>
                    <p>Phone: <a href="tel:+911800123456">+91 1800-123-456</a></p>
                    <p>Hours: Mon - Sat, 9:00 AM - 7:00 PM IST</p>
                </address>
            </section>
        </div>

        <div class="footer-bottom">
            <div class="container">
                <p class="copyright">&copy; <?php echo date('Y'); ?> NutraForge. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <script src="/assets/js/main.js"></script>
</body>
</html>
