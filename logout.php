<?php
/**
 * User Logout Handler
 *
 * Clears all session data, invalidates the session cookie, destroys the
 * active session, and redirects the user to the login page.
 */

require_once __DIR__ . '/config/session.php';

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

header('Location: /login.php');
exit;
