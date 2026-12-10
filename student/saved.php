<?php
/**
 * student/saved.php - Jobs the student has bookmarked (saved_jobs table)
 * - Shows every saved listing, even if it later closed (with a badge)
 * - Remove = POST + CSRF + ownership (only YOUR bookmarks can be deleted)
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['student']);
$pdo = db();
$uid = (int) $_SESSION['user_id'];

// ---------------------------------------------------------------------
// POST: remove ONE bookmark - ownership is part of the WHERE clause
// ---------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['remove'])) {
    csrf_verify();
    $stmt = $pdo->prepare('DELETE FROM saved_jobs WHERE id = :id AND student_id = :uid');
    $stmt->execute([':id' => (int) input('save_id'), ':uid' => $uid]);
    flash_set('success', $stmt->rowCount() ? 'Removed from your saved jobs.'
                                          : 'That bookmark no longer exists.');
    redirect('student/saved.php');                 // PRG: refresh will not repeat it
}

// ---- All saved listings for THIS student (ownership inside the SQL) ----
$stmt = $pdo->prepare(
    "SELECT s.id AS save_id, s.saved_at,
            j.id AS job_id, j.title, j.location, j.type, j.salary, j.deadline, j.status,
            c.company_name, cat.name AS category_name,
            EXISTS(SELECT 1 FROM applications a
                    WHERE a.job_id = j.id AND a.student_id = :uid2) AS already_applied
       FROM saved_jobs s
       JOIN jobs j       ON j.id = s.job_id
       JOIN companies c  ON c.id = j.company_id
       JOIN categories cat ON cat.id = j.category_id
      WHERE s.student_id = :uid
      ORDER BY s.saved_at DESC"
);
$stmt->execute([':uid' => $uid, ':uid2' => $uid]);
$saved = $stmt->fetchAll();

$pageTitle = 'Saved Jobs';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="section-head">
        <div>
            <h1>Saved Jobs</h1>
            <p class="muted mb-0">Bookmarks you have kept for later - nothing is applied automatically.</p>
        </div>
        <a class="btn btn-primary" href="<?= e(url('student/search.php')) ?>">Find Jobs</a>
    </div>

    <?php if (empty($saved)): ?>
        <div class="empty-state">
            <h3>No saved jobs yet</h3>
            <p>Tap the &#128278; <strong>Save</strong> button on any listing to keep it here for later.</p>
            <a class="btn btn-primary" href="<?= e(url('index.php')) ?>">Browse Listings</a>
        </div>
    <?php else: ?>
        <p class="muted"><?= count($saved) ?> saved listing<?= count($saved) === 1 ? '' : 's' ?></p>

        <div class="job-grid">
            <?php foreach ($saved as $job): ?>
                <?php
                    // Same "days left" maths as the other listing cards
                    $daysLeft  = (int) ((strtotime($job['deadline']) - strtotime('today')) / 86400);
                    $daysClass = $daysLeft <= 2 ? 'urgent' : ($daysLeft <= 5 ? 'soon' : '');
                    $daysText  = $daysLeft < 0 ? 'Expired'
                               : ($daysLeft === 0 ? 'Last day'
                               : ($daysLeft === 1 ? '1 day left' : $daysLeft . ' days left'));
                ?>
                <article class="job-card">
                    <div>
                        <span class="badge <?= $job['type'] === 'internship' ? 'badge-internship' : 'badge-job' ?>">
                            <?= $job['type'] === 'internship' ? 'Internship' : 'Job' ?>
                        </span>
                        <span class="badge badge-<?= e($job['status']) ?>"><?= e(ucfirst($job['status'])) ?></span>
                        <span class="badge badge-saved">&#128278; Saved</span>
                    </div>

                    <h3><a href="<?= e(url('view_job.php')) ?>?id=<?= (int) $job['job_id'] ?>"><?= e($job['title']) ?></a></h3>

                    <div class="job-meta">
                        <span>&#128188; <?= e($job['company_name']) ?></span>
                        <span>&#128205; <?= e($job['location']) ?></span>
                        <span>&#128196; <?= e($job['category_name']) ?></span>
                    </div>

                    <?php if ($job['salary']): ?>
                        <div class="salary"><?= e($job['salary']) ?></div>
                    <?php endif; ?>

                    <div class="card-footer">
                        <span class="deadline">
                            Apply by <?= e(date('d M Y', strtotime($job['deadline']))) ?>
                            <span class="days-left <?= e($daysClass) ?>"><?= e($daysText) ?></span>
                        </span>
                    </div>

                    <div class="action-row">
                        <a class="btn btn-sm btn-primary"
                           href="<?= e(url('view_job.php')) ?>?id=<?= (int) $job['job_id'] ?>">
                            <?= $job['already_applied'] ? 'Track Status' : 'View' ?>
                        </a>

                        <!-- Remove bookmark: POST + CSRF, deletes only MY row -->
                        <form method="post" style="display:inline" class="mb-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="save_id" value="<?= (int) $job['save_id'] ?>">
                            <input type="hidden" name="remove" value="1">
                            <button class="btn btn-sm btn-outline" type="submit">Remove</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
