<?php
/**
 * auth/register.php - Public registration for STUDENTS and EMPLOYERS only.
 * The role comes from a whitelist: it is impossible to register as 'admin'
 * (even if the hidden field is tampered with in the browser).
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (is_logged_in()) {
    redirect('index.php');
}

$pdo = db();
$errors = [];
$old    = ['name' => '', 'email' => '', 'role' => 'student'];

// ---------------------------------------------------------------------
// Handle the POST (registration)
// ---------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();                                   // 1) CSRF check

    $old['name']  = input('name');
    $old['email'] = input('email');
    $old['role']  = input('role');
    $password     = (string) ($_POST['password'] ?? '');
    $confirm      = (string) ($_POST['confirm_password'] ?? '');

    // 2) Server-side validation (JS does the same, but PHP is the real gate)
    if (mb_strlen($old['name']) < 2) {
        $errors['name'] = 'Please enter your full name (at least 2 characters).';
    }
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 6) {
        $errors['password'] = 'Password must be at least 6 characters.';
    }
    if ($password !== $confirm) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }
    // WHITELIST: only these two roles can ever be created by the public.
    if (!in_array($old['role'], ['student', 'employer'], true)) {
        $errors['role'] = 'Please choose a valid account type.';
    }

    // 3) Email must be unique (also protected by the UNIQUE key in MySQL)
    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email');
        $stmt->execute([':email' => $old['email']]);
        if ($stmt->fetch()) {
            $errors['email'] = 'An account with this email already exists.';
        }
    }

    // 4) Save
    if (!$errors) {
        $stmt = $pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role)
             VALUES (:name, :email, :hash, :role)'
        );
        $stmt->execute([
            ':name'  => $old['name'],
            ':email' => $old['email'],
            ':hash'  => password_hash($password, PASSWORD_DEFAULT), // never store plain text
            ':role'  => $old['role'],
        ]);
        $userId = (int) $pdo->lastInsertId();

        // Students get an empty profile row straight away (edited later)
        if ($old['role'] === 'student') {
            $pdo->prepare('INSERT INTO student_profiles (user_id) VALUES (:uid)')
                ->execute([':uid' => $userId]);
        }
        // Employers get their company row in Phase 3 (employer/company.php)

        flash_set('success', 'Account created successfully! Please log in.');
        redirect('auth/login.php');
    }
}

$pageTitle = 'Create an Account';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="card form-card">
        <h1 class="text-center">Create an Account</h1>
        <p class="muted text-center">Join as a student or an employer.</p>

        <form method="post" id="registerForm" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="name">Full name</label>
                <input type="text" id="name" name="name" placeholder="e.g. Arjun Patel"
                       value="<?= e($old['name']) ?>" required>
                <p class="form-error">Please enter your full name (at least 2 characters).</p>
            </div>

            <div class="form-group">
                <label for="email">Email address</label>
                <input type="email" id="email" name="email" placeholder="you@example.com"
                       value="<?= e($old['email']) ?>" required>
                <p class="form-error">Please enter a valid email address.</p>
            </div>

            <div class="form-group">
                <label for="role">I am registering as</label>
                <select id="role" name="role" required>
                    <option value="student"   <?= $old['role'] === 'student'   ? 'selected' : '' ?>>Student - find jobs &amp; internships</option>
                    <option value="employer"  <?= $old['role'] === 'employer'  ? 'selected' : '' ?>>Employer - post jobs &amp; hire</option>
                </select>
                <?php if (isset($errors['role'])): ?>
                    <p class="form-error" style="display:block"><?= e($errors['role']) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Minimum 6 characters" required>
                <p class="form-error">Password must be at least 6 characters.</p>
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm password</label>
                <input type="password" id="confirm_password" name="confirm_password" placeholder="Repeat your password" required>
                <p class="form-error">Passwords do not match.</p>
            </div>

            <?php // Show PHP-side errors (email uniqueness, role tampering) ?>
            <?php foreach (['email', 'role', 'name', 'password', 'confirm_password'] as $field): ?>
                <?php if (isset($errors[$field]) && $field !== 'role'): ?>
                    <div class="alert alert-error" style="margin-top:0"><?= e($errors[$field]) ?></div>
                <?php endif; ?>
            <?php endforeach; ?>

            <div class="form-footer">
                <button class="btn btn-primary btn-block" type="submit">Register</button>
                <p class="mt-2 muted">Already have an account? <a href="<?= e(url('auth/login.php')) ?>">Log in</a></p>
            </div>
        </form>
    </div>
</section>

<script>
// Client-side validation (fast feedback; PHP re-checks everything)
document.getElementById('registerForm').addEventListener('submit', function (event) {
    const ok = validateForm(this, {
        'input[name="name"]':  'Please enter your full name (at least 2 characters).',
        'input[name="email"]': 'Please enter a valid email address.',
        'input[name="password"]': 'Password must be at least 6 characters.'
    });

    // Extra rule: both passwords must match
    const pass = this.password.value.trim();
    const confirm = this.confirm_password.value.trim();
    let matchOk = pass !== '' && pass === confirm;
    const group = this.confirm_password.closest('.form-group');
    group.classList.toggle('invalid', !matchOk);
    if (!matchOk) {
        group.querySelector('.form-error').textContent = 'Passwords do not match.';
    }

    if (!ok || !matchOk) event.preventDefault();
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
