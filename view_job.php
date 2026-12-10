<?php
/**
 * view_job.php - Public listing detail page
 * Shows ONE listing. The same visibility rule as the home page applies,
 * so closed / expired / unapproved listings return a friendly 404-style page.
 * (The Apply button is added in Phase 4 - Student module)
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = db();

$id = (int) input('id');           // casting to int = safe to use in SQL
$isAdmin = is_logged_in() && current_user()['role'] === 'admin';

if ($id <= 0) {
    http_response_code(404);
    $job = null;
} else {
    // Guests, students and employers only ever see listings that pass the
    // public visibility rule. The ADMIN may preview any listing (pending,
    // closed or expired) from the admin listings table.
    $where = $isAdmin ? '1=1' : public_listing_where();

    $stmt = $pdo->prepare(
        "SELECT j.*, c.company_name, c.description AS company_about,
                c.location AS company_location, c.website, c.status AS company_status,
                cat.name AS category_name
           FROM jobs j
           JOIN companies  c   ON c.id = j.company_id
           JOIN categories cat ON cat.id = j.category_id
          WHERE j.id = :id AND $where"
    );
    $stmt->execute([':id' => $id]);
    $job = $stmt->fetch();
}

if (!$job) {
    http_response_code(404);
    $pageTitle = 'Listing Not Found';
    require __DIR__ . '/includes/header.php'; ?>
    <section class="section">
        <div class="empty-state">
            <h3>This listing is not available</h3>
            <p>It may have been closed, expired or removed by the admin.</p>
            <a class="btn btn-primary" href="<?= e(url('index.php')) ?>">Browse other jobs</a>
        </div>
    </section>
    <?php require __DIR__ . '/includes/footer.php';
    exit;
}

$pageTitle = $job['title'];

// ---------------------------------------------------------------------
// POST: a student toggles the bookmark (save <-> remove) on THIS listing
// PRG pattern: redirect after POST so a refresh never repeats the action
// ---------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['bookmark'])) {
    csrf_verify();                                   // token must match the session

    if (!is_logged_in() || current_user()['role'] !== 'student') {
        flash_set('error', 'Only students can save jobs.');
    } else {
        $sid = (int) current_user()['id'];
        $jid = (int) $job['id'];

        // One query tells us if the bookmark already exists (unique key also protects us)
        $stmt = $pdo->prepare('SELECT id FROM saved_jobs WHERE student_id = :s AND job_id = :j');
        $stmt->execute([':s' => $sid, ':j' => $jid]);

        if ($stmt->fetch()) {
            $pdo->prepare('DELETE FROM saved_jobs WHERE student_id = :s AND job_id = :j')
                ->execute([':s' => $sid, ':j' => $jid]);
            flash_set('success', 'Removed from your saved jobs.');
        } else {
            $pdo->prepare('INSERT INTO saved_jobs (student_id, job_id) VALUES (:s, :j)')
                ->execute([':s' => $sid, ':j' => $jid]);
            flash_set('success', 'Job saved - find it under "Saved Jobs" in the menu.');
        }
    }
    redirect('view_job.php?id=' . (int) $job['id']);
}

// ---- Who saved this listing? (shown as a count + my own state) ----
$stmt = $pdo->prepare('SELECT COUNT(*) FROM saved_jobs WHERE job_id = :j');
$stmt->execute([':j' => (int) $job['id']]);
$saveCount = (int) $stmt->fetchColumn();

$isSaved = false;
if (is_logged_in() && current_user()['role'] === 'student') {
    $stmt = $pdo->prepare('SELECT 1 FROM saved_jobs WHERE student_id = :s AND job_id = :j');
    $stmt->execute([':s' => (int) current_user()['id'], ':j' => (int) $job['id']]);
    $isSaved = (bool) $stmt->fetchColumn();
}

require __DIR__ . '/includes/header.php';
?>

<nav class="breadcrumb mt-2">
    <a href="<?= e(url('index.php')) ?>">Home</a> &rsaquo;
    <a href="<?= e(url('index.php')) ?>?slug=<?= e(strtolower(str_replace(' ', '-', $job['category_name']))) ?>"><?= e($job['category_name']) ?></a> &rsaquo;
    <?= e($job['title']) ?>
</nav>

<section class="section" style="padding-top: 0;">
    <div class="container" style="max-width: 820px;">

        <div class="job-detail-head">
            <div class="job-head-row">
                <div class="job-head-main">
                    <div>
                        <span class="badge <?= $job['type'] === 'internship' ? 'badge-internship' : 'badge-job' ?>">
                            <?= $job['type'] === 'internship' ? 'Internship' : 'Job' ?>
                        </span>
                        <span class="badge badge-<?= e($job['status']) ?>"><?= e(ucfirst($job['status'])) ?></span>
                        <?php if ($job['company_status'] !== 'approved'): ?>
                            <span class="badge badge-pending">company <?= e($job['company_status']) ?></span>
                        <?php endif; ?>
                        <span class="badge badge-pending"><?= e($job['category_name']) ?></span>
                    </div>

                    <h1 class="mt-2"><?= e($job['title']) ?></h1>
                    <div class="detail-meta">
                        <span>&#128188; <?= e($job['company_name']) ?></span>
                        <span>&#128205; <?= e($job['location']) ?></span>
                        <?php if ($job['salary']): ?>
                            <span class="salary" style="color: var(--success); font-weight: 700;"><?= e($job['salary']) ?></span>
                        <?php endif; ?>
                        <span>&#128197; Apply by <?= e(date('d M Y', strtotime($job['deadline']))) ?></span>
                    </div>
                </div>

                <!-- ============ Bookmark (save) button ============ -->
                <div class="job-head-actions">
                    <?php if (!is_logged_in()): ?>
                        <a class="bookmark-btn" href="<?= e(url('auth/login.php')) ?>?next=<?= e(url('view_job.php') . '?id=' . (int) $job['id']) ?>"
                           title="Log in to save this job">&#128278; Save</a>
                    <?php elseif (current_user()['role'] === 'student'): ?>
                        <form method="post" class="mb-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="bookmark" value="1">
                            <button class="bookmark-btn <?= $isSaved ? 'is-saved' : '' ?>" type="submit"
                                    title="<?= $isSaved ? 'Remove from saved jobs' : 'Save this job' ?>">
                                <?= $isSaved ? '&#128278; Saved &check;' : '&#128278; Save' ?>
                            </button>
                        </form>
                    <?php endif; ?>
                    <?php if ($saveCount > 0): ?>
                        <span class="save-count"><?= $saveCount ?> student<?= $saveCount === 1 ? '' : 's' ?> saved this</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card mt-3">
            <h2>Job Description</h2>
            <div class="job-description"><?= e($job['description']) ?></div>
        </div>

        <!-- ============ Apply box (state depends on WHO is viewing) ============ -->
        <div class="card mt-3 apply-box">
            <?php if (!is_logged_in()): ?>
                <!-- Guest -->
                <div class="apply-inner">
                    <div>
                        <h3 class="mb-0">Interested in this <?= $job['type'] === 'internship' ? 'internship' : 'job' ?>?</h3>
                        <p class="muted mb-0">Log in with a student account to apply and track your status.</p>
                    </div>
                    <a class="btn btn-primary" href="<?= e(url('auth/login.php')) ?>?next=<?= e(url('view_job.php') . '?id=' . (int) $job['id']) ?>">
                        Log in to Apply
                    </a>
                </div>

            <?php elseif (current_user()['role'] === 'student'): ?>
                <?php
                // Has THIS student already applied?
                $stmt = $pdo->prepare('SELECT id, status FROM applications WHERE job_id = :j AND student_id = :s');
                $stmt->execute([':j' => (int) $job['id'], ':s' => (int) current_user()['id']]);
                $myApplication = $stmt->fetch();
                ?>
                <?php if ($myApplication): ?>
                    <!-- Already applied: show the live status instead of a button -->
                    <div class="apply-inner">
                        <div>
                            <h3 class="mb-0">You have already applied</h3>
                            <p class="muted mb-0">Application status:
                                <span class="badge badge-<?= e($myApplication['status']) ?>">
                                    <?= e(ucfirst($myApplication['status'])) ?>
                                </span>
                            </p>
                        </div>
                        <a class="btn btn-outline" href="<?= e(url('student/index.php')) ?>">Track Status</a>
                    </div>
                <?php else: ?>
                    <!-- Ready to apply -->
                    <div class="apply-inner">
                        <div>
                            <h3 class="mb-0">Apply before <?= e(date('d M Y', strtotime($job['deadline']))) ?></h3>
                            <p class="muted mb-0">Your profile and resume will be shared with the employer.</p>
                        </div>
                        <form method="post" action="<?= e(url('student/apply.php')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                            <button class="btn btn-primary" type="submit">Apply Now</button>
                        </form>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <!-- Logged in as employer/admin: applying is not for them -->
                <div class="apply-inner">
                    <div>
                        <h3 class="mb-0">Only students can apply</h3>
                        <p class="muted mb-0">You are logged in as an <?= e(current_user()['role']) ?>.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="card mt-3">
            <h3>About <?= e($job['company_name']) ?></h3>
            <p class="mb-0 muted">
                <?= e($job['company_about'] ?: 'No company description provided.') ?>
                <?php if ($job['company_location']): ?>
                    <br>&#128205; <?= e($job['company_location']) ?>
                <?php endif; ?>
            </p>
        </div>

        <div class="mt-3">
            <a class="btn btn-outline" href="<?= e(url('index.php')) ?>">&larr; Back to listings</a>
        </div>

    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
