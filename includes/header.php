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
    <script>
        /* Apply the saved theme BEFORE the CSS paints - stops a white flash */
        if (localStorage.getItem('theme') === 'dark') {
            document.documentElement.setAttribute('data-theme', 'dark');
        }
    </script>
    <title><?= e($pageTitle) ?> | JobPortal</title>
    <?php // ?v=<file mtime> = cache busting: a changed file always reloads ?>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=<?= (int) @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<script>
    /* Root of the site relative to THIS page ('' at home, '../' in subfolders).
       Used by main.js so AJAX calls work on every page. */
    window.SITE_ROOT = <?= json_encode(url('')) ?>;
</script>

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

            <?php if (is_logged_in()): ?>
                <!-- ============ Notification bell ============ -->
                <?php $notifications = notifications_for_user(db()); ?>
                <li class="bell-wrap">
                    <button class="bell-btn" id="bellBtn" type="button"
                            aria-label="Notifications" aria-expanded="false"
                            data-csrf="<?= e(csrf_token()) ?>">
                        &#128276;
                        <?php if ($notifications['unread'] > 0): ?>
                            <span class="bell-badge"><?= $notifications['unread'] > 99 ? '99+' : $notifications['unread'] ?></span>
                        <?php endif; ?>
                    </button>

                    <div class="bell-menu" id="bellMenu" hidden>
                        <div class="bell-head">
                            <strong>Notifications</strong>
                            <?php if ($notifications['unread'] > 0): ?>
                                <form method="post" action="<?= e(url('notifications.php')) ?>" class="mb-0">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="read_all">
                                    <?php // Where to come back to (a path WE build, never raw user input) ?>
                                    <input type="hidden" name="next"
                                           value="<?= e(ltrim(str_replace(str_replace('\\', '/', dirname(__DIR__)), '', str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'])), '/')) ?>">
                                    <button class="bell-mark" type="submit">Mark all read</button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <?php if (empty($notifications['items'])): ?>
                            <p class="bell-empty">No notifications yet.</p>
                        <?php else: ?>
                            <?php foreach ($notifications['items'] as $n): ?>
                                <a class="bell-item<?= (int) $n['is_read'] ? '' : ' unread' ?>"
                                   href="<?= e(url($n['link'])) ?>" data-id="<?= (int) $n['id'] ?>">
                                    <span class="bell-msg"><?= e($n['message']) ?></span>
                                    <small><?= e(time_ago($n['created_at'])) ?></small>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endif; ?>

            <!-- ============ Light / dark mode toggle ============ -->
            <li>
                <button class="theme-btn" id="themeToggle" type="button"
                        title="Toggle dark mode" aria-label="Toggle dark mode">&#127769;</button>
            </li>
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
