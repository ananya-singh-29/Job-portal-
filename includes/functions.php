<?php
/**
 * =====================================================================
 *  includes/functions.php  -  helpers shared by EVERY page
 *  Include this first in every PHP page:
 *      require_once __DIR__ . '/../includes/functions.php';
 * =====================================================================
 */

// ---- Start the session (needed for login + CSRF + flash messages) ----
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Escape text before printing it to HTML.
 * Prevents XSS (script injection through names, titles, etc.).
 * ALWAYS use:  echo e($value);
 */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Build a URL that works from ANY folder (root or /student, /admin...).
 * Detects how deep the current page is and adds ../ accordingly,
 * so links keep working whether the project is the MAMP doc root or a subfolder.
 */
function url(string $path = ''): string
{
    static $prefix = null;
    if ($prefix === null) {
        $root = str_replace('\\', '/', dirname(__DIR__));                       // project root
        $dir  = str_replace('\\', '/', dirname($_SERVER['SCRIPT_FILENAME']));   // current page folder
        $prefix = '';
        if ($dir !== $root) {
            $rel     = ltrim(str_replace($root, '', $dir), '/'); // e.g. "student"
            $prefix  = str_repeat('../', substr_count($rel, '/') + 1);
        }
    }
    return $prefix . ltrim($path, '/');
}

/** Redirect the browser to a URL built with url() and stop the script. */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/* --------------------------------------------------------------------
 *  CSRF PROTECTION  (Cross-Site Request Forgery)
 *  Every form prints csrf_field(); every POST handler calls csrf_verify().
 * -------------------------------------------------------------------- */

/** Create (once per session) and return the secret token. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Hidden input to paste inside every <form method="post">. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Reject any POST whose token does not match the session token. */
function csrf_verify(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    $sent     = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    // Both sides must be NON-EMPTY strings, otherwise an attacker could
    // bypass the check simply by having no session of their own.
    if (!is_string($sent) || $sent === '' || !is_string($expected) || $expected === ''
        || !hash_equals($expected, $sent)) {
        http_response_code(403);
        exit('Invalid or missing CSRF token. Please go back, refresh the page and try again.');
    }
}

/* --------------------------------------------------------------------
 *  FLASH MESSAGES  (one-time success / error notices)
 * -------------------------------------------------------------------- */

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Return all pending flash messages and clear them (shown only once). */
function flash_get(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/* --------------------------------------------------------------------
 *  AUTH HELPERS  (used from Phase 2 onwards)
 * -------------------------------------------------------------------- */

function is_logged_in(): bool
{
    return isset($_SESSION['user_id']);
}

/** Returns ['id','name','email','role'] of the logged-in user, or null. */
function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }
    return [
        'id'    => $_SESSION['user_id'],
        'name'  => $_SESSION['user_name']  ?? '',
        'email' => $_SESSION['user_email'] ?? '',
        'role'  => $_SESSION['user_role']  ?? '',
    ];
}

/** Send guests to the login page. */
function require_login(string $redirectTo = ''): void
{
    if (!is_logged_in()) {
        flash_set('error', 'Please log in to continue.');
        $qs = $redirectTo ? '?next=' . urlencode($redirectTo) : '';
        redirect('auth/login.php' . $qs);
    }
}

/** Allow only specific roles (admin / employer / student). */
function require_role(array $roles): void
{
    require_login();

    // Re-check the account in the DATABASE: the admin may have blocked or
    // deleted this user AFTER they logged in - kick them out immediately.
    $stmt = db()->prepare('SELECT status FROM users WHERE id = :id');
    $stmt->execute([':id' => (int) $_SESSION['user_id']]);
    $status = $stmt->fetchColumn();

    if ($status !== 'active') {
        unset($_SESSION['user_id'], $_SESSION['user_name'],
              $_SESSION['user_email'], $_SESSION['user_role']);
        flash_set('error', 'Your account is no longer active. Please contact the admin.');
        redirect('auth/login.php');
    }

    if (!in_array($_SESSION['user_role'] ?? '', $roles, true)) {
        http_response_code(403);
        exit('<h2>403 - Access denied</h2>
              <p>You do not have permission to view this page.
              <a href="' . e(url('index.php')) . '">Go back home</a></p>');
    }
}

/* --------------------------------------------------------------------
 *  SMALL INPUT HELPERS
 * -------------------------------------------------------------------- */

/** Trimmed string from GET/POST, or '' if missing. */
function input(string $key): string
{
    return trim((string) ($_REQUEST[$key] ?? ''));
}

/** URL-friendly slug: "UI/UX Design" -> "ui-ux-design". */
function slugify(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    return trim((string) $slug, '-');
}

/**
 * The single rule that decides what the public may see:
 * listing is open + company is approved + deadline not passed
 * + the company owner's account is still active (a blocked employer's
 *   listings disappear from the public site automatically).
 * Used by the home page, search, job details and applications.
 */
function public_listing_where(): string
{
    return "j.status = 'open' AND c.status = 'approved' AND j.deadline >= CURDATE()
            AND EXISTS (SELECT 1 FROM users u WHERE u.id = c.user_id AND u.status = 'active')";
}

/**
 * Fetch the company row that belongs to the logged-in employer,
 * or null if they have not created their profile yet.
 * Every employer page starts with this = automatic ownership check.
 */
function employer_company(PDO $pdo): ?array
{
    if (!is_logged_in() || ($_SESSION['user_role'] ?? '') !== 'employer') {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM companies WHERE user_id = :uid');
    $stmt->execute([':uid' => (int) $_SESSION['user_id']]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/* --------------------------------------------------------------------
 * NOTIFICATIONS  (the bell in the navbar)
 * -------------------------------------------------------------------- */

/**
 * Store an in-app notification for ONE user or an ARRAY of user ids.
 * Never throws: a failed alert must not break the action that triggered it
 * (e.g. an application must still save even if the bell write fails).
 */
function notify(PDO $pdo, $userIds, string $type, string $message, string $link = ''): void
{
    $userIds = array_filter(array_map('intval', (array) $userIds));
    if (!$userIds) {
        return;
    }
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO notifications (user_id, type, message, link)
             VALUES (:uid, :type, :msg, :link)'
        );
        foreach ($userIds as $uid) {
            $stmt->execute([':uid' => $uid, ':type' => $type, ':msg' => $message, ':link' => $link]);
        }
    } catch (PDOException $e) {
        // Swallow: the main feature keeps working, only the alert is lost.
    }
}

/**
 * The latest notifications for the logged-in user + how many are unread.
 * Used by header.php to print the bell and its red badge.
 */
function notifications_for_user(PDO $pdo, int $limit = 8): array
{
    $empty = ['items' => [], 'unread' => 0];
    if (!is_logged_in()) {
        return $empty;
    }
    $uid = (int) $_SESSION['user_id'];

    $stmt = $pdo->prepare(
        'SELECT id, type, message, link, is_read, created_at
           FROM notifications
          WHERE user_id = :uid
          ORDER BY created_at DESC
          LIMIT ' . $limit
    );
    $stmt->execute([':uid' => $uid]);
    $items = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0');
    $stmt->execute([':uid' => $uid]);

    return ['items' => $items, 'unread' => (int) $stmt->fetchColumn()];
}

/** All active admin user ids - used when something needs admin attention. */
function admin_ids(PDO $pdo): array
{
    return array_map('intval', $pdo->query(
        "SELECT id FROM users WHERE role = 'admin' AND status = 'active'"
    )->fetchAll(PDO::FETCH_COLUMN));
}

/** "2 hours ago" / "3 days ago" - used by the notification bell. */
function time_ago(string $datetime): string
{
    $diff = time() - strtotime($datetime);
    if ($diff < 60) {
        return 'just now';
    }
    $units = [86400 => 'day', 3600 => 'hour', 60 => 'minute'];
    foreach ($units as $seconds => $label) {
        if ($diff >= $seconds) {
            $n = (int) floor($diff / $seconds);
            return $n . ' ' . $label . ($n === 1 ? '' : 's') . ' ago';
        }
    }
    return 'just now';
}
