<?php
/**
 * Session Management and Authentication Helpers
 *
 * Initializes the PHP session if not already started and provides
 * helper functions for checking user/admin authentication state.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Check whether a customer user is currently logged in.
 *
 * @return bool
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Check whether an administrator is currently logged in.
 *
 * @return bool
 */
function isAdmin(): bool
{
    return (isset($_SESSION['admin_id']) && !empty($_SESSION['admin_id']))
        || (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');
}

/**
 * Redirect the visitor to the login page if they are not authenticated.
 *
 * @param string $redirectPath Path to redirect unauthenticated users to.
 * @return void
 */
function redirectIfNotLoggedIn(string $redirectPath = '/login.php'): void
{
    if (!isLoggedIn()) {
        header('Location: ' . $redirectPath);
        exit;
    }
}

/**
 * Get the authenticated user's ID, or null if not logged in.
 *
 * @return int|null
 */
function getCurrentUserId(): ?int
{
    return isLoggedIn() ? (int) $_SESSION['user_id'] : null;
}
