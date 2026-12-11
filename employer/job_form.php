<?php
/**
 * employer/job_form.php - Shared form to ADD (no id) or EDIT (?id=) a listing.
 * New listings always start as 'pending' - the admin makes them public.
 * Ownership: an employer can only edit jobs belonging to THEIR company.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['employer']);
$pdo     = db();
$company = employer_company($pdo);
if (!$company) {
    flash_set('info', 'Please create your company profile first.');
    redirect('employer/company.php');
}

$id      = (int) input('id');
$isEdit  = $id > 0;
$job     = null;

// ---- Load the listing (ownership enforced in the query itself) ----
if ($isEdit) {
    $stmt = $pdo->prepare(
        'SELECT j.* FROM jobs j
           JOIN companies c ON c.id = j.company_id
          WHERE j.id = :id AND c.user_id = :uid'
    );
    $stmt->execute([':id' => $id, ':uid' => (int) $_SESSION['user_id']]);
    $job = $stmt->fetch();
    if (!$job) {
        http_response_code(404);
        exit('<h2>404 - Listing not found</h2><p>It does not belong to your company.</p>');
    }
}

$errors = [];
$old = [
    'title'       => $job['title'] ?? '',
    'category_id' => $job['category_id'] ?? '',
    'location'    => $job['location'] ?? '',
    'type'        => $job['type'] ?? 'job',
    'salary'      => $job['salary'] ?? '',
    'deadline'    => $job['deadline'] ?? date('Y-m-d', strtotime('+30 days')),
    'description' => $job['description'] ?? '',
];

$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();

    $old['title']       = input('title');
    $old['category_id'] = (int) input('category_id');
    $old['location']    = input('location');
    $old['type']        = input('type');
    $old['salary']      = input('salary');
    $old['deadline']    = input('deadline');
    $old['description'] = (string) ($_POST['description'] ?? '');

    // ---- Server-side validation ----
    if (mb_strlen($old['title']) < 3) {
        $errors['title'] = 'Title must be at least 3 characters.';
    }
    if ($old['location'] === '') {
        $errors['location'] = 'Please enter the job location.';
    }
    if (!in_array($old['type'], ['job', 'internship'], true)) {
        $errors['type'] = 'Please choose a valid listing type.';
    }
    if (!in_array($old['category_id'], array_column($categories, 'id'), true)) {
        $errors['category_id'] = 'Please choose a category.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $old['deadline']) || strtotime($old['deadline']) === false) {
        $errors['deadline'] = 'Please choose a valid deadline.';
    } elseif (strtotime($old['deadline']) < strtotime(date('Y-m-d'))) {
        $errors['deadline'] = 'Deadline cannot be in the past.';
    }
    if (mb_strlen($old['description']) < 20) {
        $errors['description'] = 'Description must be at least 20 characters.';
    }

    if (!$errors) {
        if ($isEdit) {
            // Edit keeps the current status (admin approval is not lost)
            $stmt = $pdo->prepare(
                'UPDATE jobs SET title = :t, category_id = :cat, location = :loc,
                        type = :type, salary = :sal, deadline = :dl, description = :d
                  WHERE id = :id AND company_id = :cid'
            );
            $stmt->execute([
                ':t'   => $old['title'],   ':cat' => $old['category_id'],
                ':loc' => $old['location'], ':type'=> $old['type'],
                ':sal' => $old['salary'],  ':dl'  => $old['deadline'],
                ':d'   => $old['description'],
                ':id'  => $id, ':cid' => (int) $company['id'],
            ]);
            flash_set('success', 'Listing updated.');
        } else {
            // New listings always start as 'pending'
            $stmt = $pdo->prepare(
                "INSERT INTO jobs (company_id, category_id, title, description, location,
                                   type, salary, deadline, status)
                 VALUES (:cid, :cat, :t, :d, :loc, :type, :sal, :dl, 'pending')"
            );
            $stmt->execute([
                ':cid' => (int) $company['id'], ':cat' => $old['category_id'],
                ':t'   => $old['title'],        ':d'   => $old['description'],
                ':loc' => $old['location'],     ':type'=> $old['type'],
                ':sal' => $old['salary'],       ':dl'  => $old['deadline'],
            ]);
            flash_set('success', 'Listing submitted! It will go live once the admin approves it.');

            // Ring every admin's bell: something needs approval
            notify($pdo, admin_ids($pdo), 'approval',
                'New listing "' . $old['title'] . '" from ' . $company['company_name'] . ' is waiting for approval.',
                'admin/listings.php?status=pending');
        }
        redirect('employer/manage_jobs.php');
    }
}

$pageTitle = $isEdit ? 'Edit Listing' : 'Post a Job / Internship';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="card form-card wide">
        <h1 class="text-center"><?= $isEdit ? 'Edit Listing' : 'Post a Job / Internship' ?></h1>

        <form method="post" id="jobForm" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="title">Title *</label>
                <input type="text" id="title" name="title"
                       placeholder="e.g. Junior PHP Developer"
                       value="<?= e($old['title']) ?>" required>
                <p class="form-error">Title must be at least 3 characters.</p>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="category_id">Category *</label>
                    <select id="category_id" name="category_id" required>
                        <option value="">Select a category</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>"
                                <?= (int) $old['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                                <?= e($cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="form-error">Please choose a category.</p>
                </div>
                <div class="form-group">
                    <label for="type">Type *</label>
                    <select id="type" name="type" required>
                        <option value="job"        <?= $old['type'] === 'job'        ? 'selected' : '' ?>>Job (full-time)</option>
                        <option value="internship" <?= $old['type'] === 'internship' ? 'selected' : '' ?>>Internship</option>
                    </select>
                    <p class="form-error">Please choose a valid listing type.</p>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="location">Location *</label>
                    <input type="text" id="location" name="location"
                           placeholder="e.g. Mumbai" value="<?= e($old['location']) ?>" required>
                    <p class="form-error">Please enter the job location.</p>
                </div>
                <div class="form-group">
                    <label for="salary">Salary / Stipend</label>
                    <input type="text" id="salary" name="salary"
                           placeholder="e.g. ₹5-7 LPA or ₹15,000/month"
                           value="<?= e($old['salary']) ?>">
                    <p class="hint">Optional - leave blank to hide it.</p>
                </div>
            </div>

            <div class="form-group">
                <label for="deadline">Application deadline *</label>
                <input type="date" id="deadline" name="deadline"
                       value="<?= e($old['deadline']) ?>" required>
                <p class="form-error">Please choose a valid deadline (not in the past).</p>
            </div>

            <div class="form-group">
                <label for="description">Description *</label>
                <textarea id="description" name="description" rows="7"
                          placeholder="Role, responsibilities, requirements..."
                          required><?= e($old['description']) ?></textarea>
                <p class="form-error">Description must be at least 20 characters.</p>
            </div>

            <?php foreach ($errors as $msg): ?>
                <div class="alert alert-error" style="margin-top:0"><?= e($msg) ?></div>
            <?php endforeach; ?>

            <div class="form-footer">
                <button class="btn btn-primary btn-block" type="submit">
                    <?= $isEdit ? 'Save Changes' : 'Submit for Approval' ?>
                </button>
                <p class="mt-2">
                    <a href="<?= e(url('employer/manage_jobs.php')) ?>">&larr; Back to my listings</a>
                </p>
            </div>
        </form>
    </div>
</section>

<script>
document.getElementById('jobForm').addEventListener('submit', function (event) {
    const ok = validateForm(this, {
        'input[name="title"]':       'Title must be at least 3 characters.',
        'input[name="location"]':    'Please enter the job location.',
        'input[name="deadline"]':    'Please choose a valid deadline.',
        'textarea[name="description"]': 'Description must be at least 20 characters.'
    });

    // Extra rules: a category must be picked and the deadline cannot be past
    const cat = this.category_id.value !== '';
    const dl  = this.deadline.value !== '' && this.deadline.value >= new Date().toISOString().slice(0, 10);
    [['category_id', cat], ['deadline', dl]].forEach(([name, valid]) => {
        const group = this[name].closest('.form-group');
        group.classList.toggle('invalid', !valid);
    });

    if (!ok || !cat || !dl) event.preventDefault();
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
