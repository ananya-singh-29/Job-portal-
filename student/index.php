<?php
/**
 * student/index.php - Student dashboard
 * Shows application stats + every application with its live status.
 * All queries filter by THIS student's id (ownership built into the SQL).
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['student']);
$pdo = db();
$uid = (int) $_SESSION['user_id'];

// ---- Stats for this student only ----
$stmt = $pdo->prepare(
    "SELECT
        COUNT(*)                                                        AS total,
        SUM(status = 'applied')     AS under_review,
        SUM(status = 'shortlisted') AS shortlisted,
        SUM(status = 'selected')    AS selected,
        SUM(status = 'rejected')    AS rejected
       FROM applications WHERE student_id = :uid"
);
$stmt->execute([':uid' => $uid]);
$stats = $stmt->fetch();

// ---- Is the profile complete? (used for the reminder banner) ----
$stmt = $pdo->prepare('SELECT education, resume_file FROM student_profiles WHERE user_id = :uid');
$stmt->execute([':uid' => $uid]);
$profile = $stmt->fetch();
$profileComplete = $profile && $profile['education'] && $profile['resume_file'];

// ---- Every application, newest first ----
$stmt = $pdo->prepare(
    "SELECT a.id, a.status, a.applied_at,
            j.id AS job_id, j.title, j.location, j.type, j.deadline,
            c.company_name
       FROM applications a
       JOIN jobs j ON j.id = a.job_id
       JOIN companies c ON c.id = j.company_id
      WHERE a.student_id = :uid
      ORDER BY a.applied_at DESC"
);
$stmt->execute([':uid' => $uid]);
$applications = $stmt->fetchAll();

$pageTitle = 'My Applications';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="section-head">
        <div>
            <h1>Hello, <?= e(current_user()['name']) ?></h1>
            <p class="muted mb-0">Track every application you have made.</p>
        </div>
        <a class="btn btn-primary" href="<?= e(url('student/search.php')) ?>">Find Jobs</a>
    </div>

    <?php if (!$profileComplete): ?>
        <div class="alert alert-info">
            Your profile is incomplete<?= !$profile['education'] ? ' - add your education' : '' ?><?= !$profile['resume_file'] ? ' and upload a resume' : '' ?>.
            Employers can only see your details if they are filled in.
            <a href="<?= e(url('student/profile.php')) ?>"><strong>Complete your profile &rarr;</strong></a>
        </div>
    <?php endif; ?>

    <!-- ============ Stat cards ============ -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Applications</div>
            <div class="stat-value"><?= (int) $stats['total'] ?></div>
        </div>
        <div class="stat-card amber">
            <div class="stat-label">Under Review</div>
            <div class="stat-value"><?= (int) $stats['under_review'] ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Shortlisted</div>
            <div class="stat-value"><?= (int) $stats['shortlisted'] ?></div>
        </div>
        <div class="stat-card green">
            <div class="stat-label">Selected</div>
            <div class="stat-value"><?= (int) $stats['selected'] ?></div>
        </div>
        <div class="stat-card red">
            <div class="stat-label">Rejected</div>
            <div class="stat-value"><?= (int) $stats['rejected'] ?></div>
        </div>
    </div>

    <!-- ============ Application list ============ -->
    <div class="section-head mt-3">
        <h2>Application History</h2>
    </div>

    <?php if (empty($applications)): ?>
        <div class="empty-state">
            <h3>You have not applied anywhere yet</h3>
            <p>Browse open jobs and internships and start applying.</p>
            <a class="btn btn-primary" href="<?= e(url('student/search.php')) ?>">Find Jobs</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Listing</th><th>Company</th><th>Type</th>
                        <th>Applied On</th><th>Status</th><th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($applications as $app): ?>
                        <tr>
                            <td>
                                <strong><?= e($app['title']) ?></strong><br>
                                <small class="muted">&#128205; <?= e($app['location']) ?></small>
                            </td>
                            <td><?= e($app['company_name']) ?></td>
                            <td><span class="badge <?= $app['type'] === 'internship' ? 'badge-internship' : 'badge-job' ?>">
                                <?= $app['type'] === 'internship' ? 'Internship' : 'Job' ?></span></td>
                            <td><?= e(date('d M Y', strtotime($app['applied_at']))) ?></td>
                            <td>
                                <?php
                                    // Visual pipeline: Applied -> Shortlisted -> Selected
                                    // 'rejected' branches off in red after Applied.
                                    $st = $app['status'];
                                ?>
                                <?php if ($st === 'rejected'): ?>
                                    <div class="status-steps is-rejected">
                                        <span class="step done">Applied</span>
                                        <span class="step rejected">Rejected</span>
                                    </div>
                                <?php else: ?>
                                    <div class="status-steps">
                                        <span class="step <?= in_array($st, ['shortlisted', 'selected'], true) ? 'done' : 'current' ?>">Applied</span>
                                        <span class="step <?= $st === 'shortlisted' ? 'current' : ($st === 'selected' ? 'done' : '') ?>">Shortlisted</span>
                                        <span class="step <?= $st === 'selected' ? 'current' : '' ?>">Selected</span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a class="btn btn-sm btn-outline"
                                   href="<?= e(url('view_job.php')) ?>?id=<?= (int) $app['job_id'] ?>">View Listing</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
