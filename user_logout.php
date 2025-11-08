<?php
// user_logout.php

// Start session if not already started
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// --- Remove only user-side session data (keep admin session intact) ---
unset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['user_type']);

// Optionally, if you want to fully end the session ONLY when no admin is logged in:
if (empty($_SESSION['admin_logged_in'])) {
    // Clear all session data
    $_SESSION = [];

    // Delete the session cookie (if any)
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

    // Destroy the session storage
    session_destroy();
} else {
    // If admin is still logged in, keep the session but rotate the ID
    session_regenerate_id(true);
}

// Redirect to user login page with a status flag
header('Location: user_login.php?status=loggedout');
exit;
