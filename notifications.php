<?php
/**
 * notifications.php - POST only endpoint for the bell.
 *   action=read_all  -> mark EVERY notification of this user as read
 *   action=read      -> mark ONE notification (must belong to this user)
 * The redirect target is rebuilt by us: only local paths are allowed,
 * so the ?next= field can never become an open redirect.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

// This endpoint only accepts POST - a GET just goes back home
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect('index.php');
}

csrf_verify();                       // token must match the session
require_login();                     // guests have nothing to mark

$pdo    = db();
$uid    = (int) $_SESSION['user_id'];
$action = input('action');

if ($action === 'read_all') {
    $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND is_read = 0');
    $stmt->execute([':uid' => $uid]);
    flash_set('success', 'All notifications marked as read.');
} elseif ($action === 'read') {
    // Ownership is part of the WHERE clause: you can only clear YOUR bell
    $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :uid');
    $stmt->execute([':id' => (int) input('id'), ':uid' => $uid]);
    flash_set('success', 'Notification marked as read.');
} else {
    flash_set('error', 'Unknown notification action.');
}

// ---- Safe redirect: only paths inside this site ----
$next = input('next');
if ($next === '' || strpos($next, '://') !== false || strpos($next, '//') === 0
    || strpos($next, "\n") !== false || strpos($next, "\r") !== false) {
    $next = 'index.php';
}
redirect($next);
