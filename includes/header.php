<?php
/**
 * includes/header.php  -  printed at the TOP of every page.
 * A page must set $pageTitle before including this file.
 * Also prints any pending flash (success/error) messages.
 */
if (!isset($pageTitle)) {
    $pageTitle = 'Job & Internship Portal';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | JobPortal</title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>

<!-- ============ Navbar ============ -->
<header class="site-header">
    <nav class="navbar container">
        <a class="logo" href="<?= e(url('index.php')) ?>">
            <span class="logo-icon">J</span> JobPortal
        </a>

        <button class="nav-toggle" id="navToggle" aria-label="Toggle menu" aria-expanded="false">
            &#9776;
        </button>

        <ul class="nav-links" id="navLinks">
            <li><a href="<?= e(url('index.php')) ?>">Home</a></li>
            <li><a href="<?= e(url('index.php')) ?>#categories">Categories</a></li>
            <li><a href="<?= e(url('index.php')) ?>#latest">Browse Jobs</a></li>

            <?php if (is_logged_in()): ?>
                <!-- Logged-in menu: each role's dashboard link is added as its module is built -->
                <?php if (current_user()['role'] === 'employer'): ?>
                    <li><a href="<?= e(url('employer/index.php')) ?>">Dashboard</a></li>
                <?php elseif (current_user()['role'] === 'student'): ?>
                    <li><a href="<?= e(url('student/search.php')) ?>">Find Jobs</a></li>
                    <li><a href="<?= e(url('student/index.php')) ?>">My Applications</a></li>
                    <li><a href="<?= e(url('student/saved.php')) ?>">&#128278; Saved</a></li>
                <?php elseif (current_user()['role'] === 'admin'): ?>
                    <li><a href="<?= e(url('admin/index.php')) ?>">Admin</a></li>
                <?php endif; ?>
                <li><span class="nav-user">&#128100; <?= e(current_user()['name']) ?></span></li>
                <li><a class="btn btn-outline btn-sm" href="<?= e(url('logout.php')) ?>">Logout</a></li>
            <?php else: ?>
                <li><a href="<?= e(url('auth/login.php')) ?>">Login</a></li>
                <li><a class="btn btn-primary btn-sm" href="<?= e(url('auth/register.php')) ?>">Register</a></li>
            <?php endif; ?>
        </ul>
    </nav>
</header>

<main class="site-main">
    <div class="container">
        <?php // ---- One-time success / error messages ---- ?>
        <?php foreach (flash_get() as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>">
                <?= e($flash['message']) ?>
                <button class="alert-close" type="button" aria-label="Dismiss">&times;</button>
            </div>
        <?php endforeach; ?>
