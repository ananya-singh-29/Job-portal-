<?php
/**
 * employer/company.php - Create or edit the company profile.
 * New companies always start as 'pending' (the admin approves them).
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['employer']);
$pdo     = db();
$company = employer_company($pdo);      // null on first visit

$errors = [];
$old    = [
    'company_name' => $company['company_name'] ?? '',
    'location'     => $company['location'] ?? '',
    'website'      => $company['website'] ?? '',
    'description'  => $company['description'] ?? '',
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();

    $old['company_name'] = input('company_name');
    $old['location']     = input('location');
    $old['website']      = input('website');
    $old['description']  = (string) ($_POST['description'] ?? '');

    // ---- Server-side validation ----
    if (mb_strlen($old['company_name']) < 2) {
        $errors['company_name'] = 'Company name must be at least 2 characters.';
    }
    if ($old['location'] === '') {
        $errors['location'] = 'Please enter your company location.';
    }
    if ($old['description'] !== '' && mb_strlen($old['description']) < 10) {
        $errors['description'] = 'Description must be at least 10 characters (or leave it empty).';
    }
    if ($old['website'] !== '' && !filter_var($old['website'], FILTER_VALIDATE_URL)) {
        $errors['website'] = 'Please enter a full URL like https://example.com';
    }

    if (!$errors) {
        if ($company) {
            // ---- Update existing profile ----
            $stmt = $pdo->prepare(
                'UPDATE companies
                    SET company_name = :name, location = :loc, website = :web,
                        description = :desc
                  WHERE user_id = :uid'
            );
            $stmt->execute([
                ':name' => $old['company_name'], ':loc' => $old['location'],
                ':web'  => $old['website'],      ':desc'=> $old['description'],
                ':uid'  => (int) $_SESSION['user_id'],
            ]);
            flash_set('success', 'Company profile updated.');
        } else {
            // ---- First time: create it as 'pending' ----
            $stmt = $pdo->prepare(
                "INSERT INTO companies (user_id, company_name, location, website, description, status)
                 VALUES (:uid, :name, :loc, :web, :desc, 'pending')"
            );
            $stmt->execute([
                ':uid'  => (int) $_SESSION['user_id'],
                ':name' => $old['company_name'], ':loc' => $old['location'],
                ':web'  => $old['website'],      ':desc'=> $old['description'],
            ]);
            flash_set('success', 'Company profile created! The admin will review it shortly.');

            // Ring every admin's bell: a new employer is waiting
            notify($pdo, admin_ids($pdo), 'approval',
                'New company "' . $old['company_name'] . '" is waiting for approval.',
                'admin/users.php?role=employer');
        }
        redirect('employer/index.php');
    }
}

$pageTitle = $company ? 'Edit Company Profile' : 'Create Company Profile';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="card form-card wide">
        <h1 class="text-center"><?= $company ? 'Edit Company Profile' : 'Create Company Profile' ?></h1>
        <p class="muted text-center">This information is shown to students on your listings.</p>

        <form method="post" id="companyForm" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="company_name">Company name *</label>
                <input type="text" id="company_name" name="company_name"
                       placeholder="e.g. TechMint Solutions"
                       value="<?= e($old['company_name']) ?>" required>
                <p class="form-error">Company name must be at least 2 characters.</p>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="location">Location *</label>
                    <input type="text" id="location" name="location"
                           placeholder="e.g. Bengaluru" value="<?= e($old['location']) ?>" required>
                    <p class="form-error">Please enter your company location.</p>
                </div>
                <div class="form-group">
                    <label for="website">Website</label>
                    <input type="url" id="website" name="website"
                           placeholder="https://example.com" value="<?= e($old['website']) ?>">
                    <p class="form-error">Please enter a full URL like https://example.com</p>
                </div>
            </div>

            <div class="form-group">
                <label for="description">About the company</label>
                <textarea id="description" name="description"
                          placeholder="What does your company do?"><?= e($old['description']) ?></textarea>
                <p class="form-error">Description must be at least 10 characters (or leave it empty).</p>
            </div>

            <?php foreach ($errors as $msg): ?>
                <div class="alert alert-error" style="margin-top:0"><?= e($msg) ?></div>
            <?php endforeach; ?>

            <div class="form-footer">
                <button class="btn btn-primary btn-block" type="submit">
                    <?= $company ? 'Save Changes' : 'Create Profile' ?>
                </button>
            </div>
        </form>
    </div>
</section>

<script>
document.getElementById('companyForm').addEventListener('submit', function (event) {
    const ok = validateForm(this, {
        'input[name="company_name"]': 'Company name must be at least 2 characters.',
        'input[name="location"]':     'Please enter your company location.'
    });
    if (!ok) event.preventDefault();
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
