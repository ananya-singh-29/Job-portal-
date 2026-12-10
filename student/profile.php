<?php
/**
 * student/profile.php - Education, skills and resume upload.
 *
 * Upload security (server side - the browser is never trusted):
 *   1. size check           -> max 2 MB
 *   2. extension check      -> .pdf only
 *   3. real MIME check      -> finfo must say application/pdf
 *   4. rename               -> 32 random hex chars + .pdf (original name discarded)
 *   5. stored in            -> /uploads/resumes/ (blocked by .htaccess)
 *   6. served back ONLY via -> resume.php (permission checked)
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['student']);
$pdo = db();
$uid = (int) $_SESSION['user_id'];

// ---- Load the profile row (created at registration; create it if missing) ----
$stmt = $pdo->prepare('SELECT * FROM student_profiles WHERE user_id = :uid');
$stmt->execute([':uid' => $uid]);
$profile = $stmt->fetch();
if (!$profile) {
    $pdo->prepare('INSERT INTO student_profiles (user_id) VALUES (:uid)')->execute([':uid' => $uid]);
    $stmt->execute([':uid' => $uid]);
    $profile = $stmt->fetch();
}

$errors = [];
$old = [
    'phone'     => $profile['phone'] ?? '',
    'education' => $profile['education'] ?? '',
    'skills'    => $profile['skills'] ?? '',
];
$newResumeFile = null;          // filename to save (null = keep the current one)

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();

    $old['phone']     = input('phone');
    $old['education'] = (string) ($_POST['education'] ?? '');
    $old['skills']    = (string) ($_POST['skills'] ?? '');

    // ---- 1) Text field validation ----
    if ($old['phone'] !== '' && !preg_match('/^[0-9+\s-]{10,15}$/', $old['phone'])) {
        $errors['phone'] = 'Please enter a valid phone number (10-15 digits).';
    }
    if ($old['education'] !== '' && mb_strlen($old['education']) < 3) {
        $errors['education'] = 'Education entry looks too short.';
    }
    if ($old['skills'] !== '' && mb_strlen($old['skills']) > 500) {
        $errors['skills'] = 'Skills must be 500 characters or fewer.';
    }

    // ---- 2) Resume upload validation (only if a file was chosen) ----
    $file = $_FILES['resume'] ?? null;
    if ($file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors['resume'] = 'Upload failed (error code ' . (int) $file['error'] . '). Please try again.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $errors['resume'] = 'Resume must be 2 MB or smaller (your file is '
                . round($file['size'] / 1024 / 1024, 1) . ' MB).';
        } else {
            $ext  = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            if ($ext !== 'pdf' || $mime !== 'application/pdf') {
                $errors['resume'] = 'Only PDF files are allowed (received: ' . e($mime) . ').';
            } else {
                // Everything passed -> give the file a RANDOM name (never trust the original)
                $newResumeFile = bin2hex(random_bytes(16)) . '.pdf';
                $dest = __DIR__ . '/../uploads/resumes/' . $newResumeFile;
                if (!move_uploaded_file($file['tmp_name'], $dest)) {
                    $errors['resume'] = 'Could not save the uploaded file.';
                    $newResumeFile = null;
                }
            }
        }
    }

    // ---- 3) Save ----
    if (!$errors) {
        // Replace: delete the OLD file once the new one is safely stored
        if ($newResumeFile && !empty($profile['resume_file'])) {
            $oldPath = realpath(__DIR__ . '/../uploads/resumes/' . basename($profile['resume_file']));
            $dir     = realpath(__DIR__ . '/../uploads/resumes');
            if ($oldPath && $dir && strpos($oldPath, $dir) === 0 && is_file($oldPath)) {
                unlink($oldPath);
            }
        }

        $stmt = $pdo->prepare(
            'UPDATE student_profiles
                SET phone = :phone, education = :edu, skills = :skills,
                    resume_file = COALESCE(:resume, resume_file)
              WHERE user_id = :uid'
        );
        $stmt->execute([
            ':phone'   => $old['phone'],
            ':edu'     => $old['education'],
            ':skills'  => $old['skills'],
            ':resume'  => $newResumeFile,      // null keeps the old value (COALESCE)
            ':uid'     => $uid,
        ]);

        flash_set('success', $newResumeFile
            ? 'Profile saved and resume uploaded!'
            : 'Profile saved.');
        redirect('student/profile.php');
    }
    // On errors: the uploaded temp file is discarded automatically by PHP
}

$hasResume = !empty($profile['resume_file']);
$pageTitle = 'My Profile';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="card form-card wide">
        <h1 class="text-center">My Profile</h1>
        <p class="muted text-center">Employers see these details when you apply.</p>

        <?php if ($hasResume && !$newResumeFile): ?>
            <div class="alert alert-success">
                Current resume: <strong><?= e($profile['resume_file']) ?></strong>
                &mdash; <a href="<?= e(url('resume.php')) ?>?mine=1" target="_blank"><strong>View PDF</strong></a>
                <br><small>Uploading a new file below will replace it.</small>
            </div>
        <?php endif; ?>

        <form method="post" id="profileForm" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="phone">Phone number</label>
                <input type="tel" id="phone" name="phone" placeholder="e.g. 9876543210"
                       value="<?= e($old['phone']) ?>">
                <p class="form-error">Please enter a valid phone number (10-15 digits).</p>
            </div>

            <div class="form-group">
                <label for="education">Education</label>
                <textarea id="education" name="education" rows="3"
                          placeholder="e.g. B.Tech Computer Science, VTU, 2025 - 8.2 CGPA"><?= e($old['education']) ?></textarea>
                <p class="form-error">Education entry looks too short.</p>
            </div>

            <div class="form-group">
                <label for="skills">Skills</label>
                <textarea id="skills" name="skills" rows="3"
                          placeholder="e.g. PHP, MySQL, JavaScript"><?= e($old['skills']) ?></textarea>
                <p class="form-error">Skills must be 500 characters or fewer.</p>
            </div>

            <div class="form-group">
                <label for="resume">Resume (PDF, max 2 MB)</label>
                <input type="file" id="resume" name="resume" accept="application/pdf,.pdf">
                <p class="hint">Only PDF files up to 2 MB. The file is stored with a random name and is never linked directly.</p>
                <p class="form-error">Only PDF files up to 2 MB are allowed.</p>
            </div>

            <?php foreach ($errors as $msg): ?>
                <div class="alert alert-error" style="margin-top:0"><?= e($msg) ?></div>
            <?php endforeach; ?>

            <div class="form-footer">
                <button class="btn btn-primary btn-block" type="submit">Save Profile</button>
            </div>
        </form>
    </div>
</section>

<script>
document.getElementById('profileForm').addEventListener('submit', function (event) {
    // Phone is optional, but if typed it must look like a phone number
    const phone = this.phone.value.trim();
    let phoneOk = phone === '' || /^[0-9+\s-]{10,15}$/.test(phone);

    // Resume is optional, but if chosen it must be a small PDF
    const file = this.resume.files[0];
    let fileOk = true;
    if (file) {
        fileOk = file.type === 'application/pdf'
              && /\.pdf$/i.test(file.name)
              && file.size <= 2 * 1024 * 1024;
    }

    this.phone.closest('.form-group').classList.toggle('invalid', !phoneOk);
    this.resume.closest('.form-group').classList.toggle('invalid', !fileOk);
    if (!fileOk) {
        this.resume.closest('.form-group').querySelector('.form-error').textContent =
            'Only PDF files up to 2 MB are allowed.';
    }

    if (!phoneOk || !fileOk) event.preventDefault();
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
