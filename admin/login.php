<?php
/**
 * NutraForge Admin Login
 *
 * Self-contained authentication page for administrators.
 */

require_once __DIR__ . '/../config/session.php';

if (isAdmin() && !empty($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Please enter both username and password.';
    } else {
        $pdo = require __DIR__ . '/../config/database.php';

        $stmt = $pdo->prepare('SELECT id, username, password FROM admin WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $admin['id'];
            $_SESSION['admin_username'] = $admin['username'];
            header('Location: index.php');
            exit;
        }

        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - NutraForge</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body.admin-login-body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #111827;
        }
        .admin-login-card {
            width: 100%;
            max-width: 420px;
            background: #ffffff;
            border-radius: 12px;
            padding: 2rem;
            box-shadow: 0 20px 45px rgba(0, 0, 0, 0.35);
        }
        .admin-login-brand {
            text-align: center;
            margin-bottom: 1.5rem;
        }
        .admin-login-brand h1 {
            margin: 0 0 0.25rem;
            font-size: 1.5rem;
            color: #0f172a;
        }
        .admin-login-brand p {
            margin: 0;
            font-size: 0.9rem;
            color: #6b7280;
        }
        .admin-alert-error {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            border-radius: 8px;
            padding: 0.75rem 1rem;
            margin-bottom: 1.25rem;
            font-size: 0.9rem;
        }
        .admin-form-group {
            margin-bottom: 1rem;
        }
        .admin-form-group label {
            display: block;
            margin-bottom: 0.4rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #374151;
        }
        .admin-form-group input {
            width: 100%;
            padding: 0.65rem 0.85rem;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 0.95rem;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .admin-form-group input:focus {
            outline: none;
            border-color: #059669;
            box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.15);
        }
        .admin-btn-primary {
            width: 100%;
            padding: 0.75rem 1rem;
            margin-top: 0.5rem;
            border: none;
            border-radius: 8px;
            background: #059669;
            color: #ffffff;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.15s ease;
        }
        .admin-btn-primary:hover {
            background: #047857;
        }
        .admin-login-footer {
            margin-top: 1.25rem;
            text-align: center;
            font-size: 0.875rem;
        }
        .admin-login-footer a {
            color: #059669;
            text-decoration: none;
            font-weight: 500;
        }
        .admin-login-footer a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body class="admin-login-body">
    <div class="admin-login-card">
        <div class="admin-login-brand">
            <h1>NutraForge Admin</h1>
            <p>Sign in to manage store operations</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="admin-alert-error" role="alert">
                <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form method="post" action="login.php" novalidate>
            <div class="admin-form-group">
                <label for="username">Username</label>
                <input
                    type="text"
                    id="username"
                    name="username"
                    value="<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>"
                    required
                    autocomplete="username"
                    autofocus
                >
            </div>

            <div class="admin-form-group">
                <label for="password">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                >
            </div>

            <button type="submit" class="admin-btn-primary">Sign In</button>
        </form>

        <div class="admin-login-footer">
            <a href="../index.php">&larr; Back to NutraForge Store</a>
        </div>
    </div>
</body>
</html>
