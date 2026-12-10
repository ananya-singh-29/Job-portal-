<?php
/**
 * auth/login.php - Log in with email + password.
 * - password_verify() checks the hash
 * - blocked users are refused
 * - session_regenerate_id() prevents session fixation
 * - After login the user goes to the home page; each role's dashboard
 *   is wired up in Phases 3-5.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    redirect('index.php');
}

$pdo   = db();
$error = '';
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();                                   // 1) CSRF check

    $email    = input('email');
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        // 2) Fetch the account
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email');
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        // Same message for "no such user" and "wrong password"
        // so attackers cannot guess which emails exist.
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid email or password.';
        } elseif ($user['status'] === 'blocked') {
            $error = 'Your account has been blocked. Please contact the admin.';
        } else {
            // 3) Success -> build a fresh session
            session_regenerate_id(true);             // anti session-fixation
            $_SESSION['user_id']   = (int) $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_email']= $user['email'];
            $_SESSION['user_role'] = $user['role'];

            flash_set('success', 'Welcome back, ' . $user['name'] . '!');

            // Which page should each role land on after login?
            $home = 'index.php';
            if ($user['role'] === 'employer') {
                $home = 'employer/index.php';
            } elseif ($user['role'] === 'student') {
                $home = 'student/index.php';
            } elseif ($user['role'] === 'admin') {
                $home = 'admin/index.php';
            }

            $next = input('next');
            if ($next !== '' && strpos($next, '://') === false && strpos($next, '//') !== 0) {
                redirect($next);                     // local path only - no open redirect
            }
            redirect($home);
        }
    }
}

$pageTitle = 'Log In';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="card form-card">
        <h1 class="text-center">Welcome Back</h1>
        <p class="muted text-center">Log in to your account.</p>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" id="loginForm" novalidate>
            <?= csrf_field() ?>
            <?php if (input('next')): ?>
                <input type="hidden" name="next" value="<?= e(input('next')) ?>">
            <?php endif; ?>

            <div class="form-group">
                <label for="email">Email address</label>
                <input type="email" id="email" name="email" placeholder="you@example.com"
                       value="<?= e($email) ?>" required>
                <p class="form-error">Please enter a valid email address.</p>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Your password" required>
                <p class="form-error">Please enter your password.</p>
            </div>

            <div class="form-footer">
                <button class="btn btn-primary btn-block" type="submit">Log In</button>
                <p class="mt-2 muted">New here? <a href="<?= e(url('auth/register.php')) ?>">Create an account</a></p>
            </div>
        </form>
    </div>
</section>

<script>
document.getElementById('loginForm').addEventListener('submit', function (event) {
    const ok = validateForm(this, {
        'input[name="email"]':    'Please enter a valid email address.',
        'input[name="password"]': 'Please enter your password.'
    });
    if (!ok) event.preventDefault();
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
