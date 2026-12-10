<?php
/**
 * logout.php - Destroys the session and returns to the home page.
 * Works from any folder because we clear the session first.
 */
require_once __DIR__ . '/includes/functions.php';

// Remove every session variable and the session cookie itself
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params['path'], $params['domain'],
        (bool) $params['secure'], (bool) ($params['httponly'] ?? true));
}
session_destroy();

flash_set('success', 'You have been logged out.');
redirect('index.php');
