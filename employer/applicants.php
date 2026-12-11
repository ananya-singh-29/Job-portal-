<?php
/**
 * employer/applicants.php - View applicants for ONE of my listings.
 * ?job_id=12
 * Actions: shortlist / reject / select (POST, CSRF + ownership checked)
 * Resumes are downloaded through resume.php (permission-checked script).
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
$cid   = (int) $company['id'];
$jobId = (int) input('job_id');

// ---- The listing must exist AND belong to my company ----
$stmt = $pdo->prepare(
    'SELECT j.* FROM jobs j
      WHERE j.id = :id AND j.company_id = :cid'
);
$stmt->execute([':id' => $jobId, ':cid' => $cid]);
$job = $stmt->fetch();
if (!$job) {
    http_response_code(404);
    exit('<h2>404 - Listing not found</h2>
          <p>It does not belong to your company.
          <a href="' . e(url('employer/manage_jobs.php')) . '">Back to my listings</a></p>');
}

// ---------------------------------------------------------------------
// POST: change an application's status
// ---------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();

    $appId  = (int) input('application_id');
    $status = input('status');
    $allowed = ['shortlisted', 'rejected', 'selected'];   // whitelist

    if (!in_array($status, $allowed, true)) {
        flash_set('error', 'Invalid status.');
    } else {
        // Ownership: application -> my job -> my company (checked in ONE query)
        // The same row gives us the student + title so we can alert them below.
        $stmt = $pdo->prepare(
            'UPDATE applications a
               JOIN jobs j ON j.id = a.job_id
               SET a.status = :status
             WHERE a.id = :aid AND j.company_id = :cid'
        );
        $stmt->execute([':status' => $status, ':aid' => $appId, ':cid' => $cid]);

        if ($stmt->rowCount()) {
            // Fetch who this application belongs to (still ownership-checked)
            $info = $pdo->prepare(
                'SELECT a.student_id, j.title
                   FROM applications a JOIN jobs j ON j.id = a.job_id
                  WHERE a.id = :aid AND j.company_id = :cid'
            );
            $info->execute([':aid' => $appId, ':cid' => $cid]);
            if ($row = $info->fetch()) {
                notify($pdo, (int) $row['student_id'], 'status',
                    'Your application for "' . $row['title'] . '" is now ' . $status . '.',
                    'student/index.php');
            }
            flash_set('success', 'Applicant marked as ' . $status . '.');
        } else {
            flash_set('error', 'Application not found.');
        }
    }
    redirect('employer/applicants.php?job_id=' . $jobId);
}

// ---- Applicants for this listing ----
$stmt = $pdo->prepare(
    'SELECT a.id AS application_id, a.status, a.applied_at,
            u.id AS student_id, u.name, u.email,
            p.education, p.skills, p.phone, p.resume_file
       FROM applications a
       JOIN users u ON u.id = a.student_id
       LEFT JOIN student_profiles p ON p.user_id = u.id
      WHERE a.job_id = :jid
      ORDER BY a.applied_at DESC'
);
$stmt->execute([':jid' => $jobId]);
$applicants = $stmt->fetchAll();

$pageTitle = 'Applicants';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <nav class="breadcrumb">
        <a href="<?= e(url('employer/manage_jobs.php')) ?>">My Listings</a> &rsaquo;
        Applicants for &ldquo;<?= e($job['title']) ?>&rdquo;
    </nav>

    <div class="section-head">
        <div>
            <h1><?= e($job['title']) ?></h1>
            <p class="muted mb-0">
                <?= count($applicants) ?> application<?= count($applicants) === 1 ? '' : 's' ?> &middot;
                <span class="badge badge-<?= e($job['status']) ?>"><?= e(ucfirst($job['status'])) ?></span>
            </p>
        </div>
        <a class="btn btn-outline" href="<?= e(url('employer/job_form.php')) ?>?id=<?= (int) $job['id'] ?>">Edit Listing</a>
    </div>

    <?php if (empty($applicants)): ?>
        <div class="empty-state">
            <h3>No applications yet</h3>
            <p>When students apply to this listing, they will appear here.</p>
            <a class="btn btn-outline" href="<?= e(url('employer/manage_jobs.php')) ?>">&larr; Back to my listings</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Student</th><th>Education</th><th>Skills</th>
                        <th>Applied</th><th>Status</th><th>Resume</th><th style="width:280px">Update Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($applicants as $a): ?>
                        <tr>
                            <td>
                                <strong><?= e($a['name']) ?></strong><br>
                                <a href="mailto:<?= e($a['email']) ?>"><?= e($a['email']) ?></a>
                            </td>
                            <td><?= e($a['education'] ?: '-') ?></td>
                            <td><?= e($a['skills'] ?: '-') ?></td>
                            <td><?= e(date('d M Y', strtotime($a['applied_at']))) ?></td>
                            <td><span class="badge badge-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span></td>
                            <td>
                                <?php if ($a['resume_file']): ?>
                                    <a class="btn btn-sm btn-outline"
                                       href="<?= e(url('resume.php')) ?>?app=<?= (int) $a['application_id'] ?>"
                                       target="_blank">View PDF</a>
                                <?php else: ?>
                                    <span class="muted">Not uploaded</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-row">
                                    <?php // Three buttons - only the CURRENT status is disabled ?>
                                    <?php foreach (['shortlisted' => 'Shortlist', 'rejected' => 'Reject', 'selected' => 'Select'] as $value => $label): ?>
                                        <form method="post" style="display:inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="application_id" value="<?= (int) $a['application_id'] ?>">
                                            <input type="hidden" name="status" value="<?= e($value) ?>">
                                            <button class="btn btn-sm <?= $value === 'shortlisted' ? 'btn-primary' : ($value === 'selected' ? 'btn-success' : 'btn-danger') ?>"
                                                    type="submit"
                                                    <?= $a['status'] === $value ? 'disabled' : '' ?>>
                                                <?= $a['status'] === $value ? '✓ ' . $label : $label ?>
                                            </button>
                                        </form>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
