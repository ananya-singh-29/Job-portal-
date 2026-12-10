<?php
/**
 * employer/index.php - Employer dashboard
 * Shows stat cards + the employer's own listings.
 * Ownership: everything is filtered by the company that belongs to THIS user.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['employer']);          // only employers may open this page
$pdo     = db();
$company = employer_company($pdo);

// No company profile yet -> they must create it before anything else
if (!$company) {
    flash_set('info', 'Please create your company profile to get started.');
    redirect('employer/company.php');
}

// ---- Stats for this company only ----
$cid = (int) $company['id'];
$stmt = $pdo->prepare(
    "SELECT
        (SELECT COUNT(*) FROM jobs WHERE company_id = :c1)                        AS total_jobs,
        (SELECT COUNT(*) FROM jobs WHERE company_id = :c2 AND status = 'open')     AS open_jobs,
        (SELECT COUNT(*) FROM jobs WHERE company_id = :c3 AND status = 'pending')  AS pending_jobs,
        (SELECT COUNT(*) FROM applications a
           JOIN jobs j ON j.id = a.job_id
          WHERE j.company_id = :c4)                                                AS total_applicants,
        (SELECT COUNT(*) FROM applications a
           JOIN jobs j ON j.id = a.job_id
          WHERE j.company_id = :c5 AND a.status = 'shortlisted')                   AS shortlisted"
);
$stmt->execute([':c1' => $cid, ':c2' => $cid, ':c3' => $cid, ':c4' => $cid, ':c5' => $cid]);
$stats = $stmt->fetch();

// ---- Latest 5 listings of this company ----
$stmt = $pdo->prepare(
    "SELECT j.id, j.title, j.location, j.type, j.status, j.deadline,
            (SELECT COUNT(*) FROM applications WHERE job_id = j.id) AS applicants
       FROM jobs j
      WHERE j.company_id = :cid
      ORDER BY j.created_at DESC
      LIMIT 5"
);
$stmt->execute([':cid' => $cid]);
$recent = $stmt->fetchAll();

$pageTitle = 'Employer Dashboard';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="section-head">
        <div>
            <h1><?= e($company['company_name']) ?></h1>
            <p class="muted mb-0">
                Company status:
                <span class="badge badge-<?= $company['status'] === 'approved' ? 'open' : ($company['status'] === 'pending' ? 'pending' : 'rejected') ?>">
                    <?= e(ucfirst($company['status'])) ?>
                </span>
                <?php if ($company['status'] !== 'approved'): ?>
                    &mdash; your listings stay hidden from the public until the admin approves you.
                <?php endif; ?>
            </p>
        </div>
        <a class="btn btn-primary" href="<?= e(url('employer/job_form.php')) ?>">+ Post New Job</a>
    </div>

    <!-- ============ Stat cards ============ -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">My Listings</div>
            <div class="stat-value"><?= (int) $stats['total_jobs'] ?></div>
        </div>
        <div class="stat-card green">
            <div class="stat-label">Open</div>
            <div class="stat-value"><?= (int) $stats['open_jobs'] ?></div>
        </div>
        <div class="stat-card amber">
            <div class="stat-label">Awaiting Approval</div>
            <div class="stat-value"><?= (int) $stats['pending_jobs'] ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total Applicants</div>
            <div class="stat-value"><?= (int) $stats['total_applicants'] ?></div>
        </div>
        <div class="stat-card green">
            <div class="stat-label">Shortlisted</div>
            <div class="stat-value"><?= (int) $stats['shortlisted'] ?></div>
        </div>
    </div>

    <!-- ============ Recent listings ============ -->
    <div class="section-head mt-3">
        <h2>Recent Listings</h2>
        <a href="<?= e(url('employer/manage_jobs.php')) ?>">Manage all listings &rarr;</a>
    </div>

    <?php if (empty($recent)): ?>
        <div class="empty-state">
            <h3>No listings yet</h3>
            <p>Post your first job or internship to start receiving applications.</p>
            <a class="btn btn-primary" href="<?= e(url('employer/job_form.php')) ?>">+ Post New Job</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Title</th><th>Type</th><th>Location</th>
                        <th>Status</th><th>Applicants</th><th>Deadline</th><th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent as $job): ?>
                        <tr>
                            <td><strong><?= e($job['title']) ?></strong></td>
                            <td><span class="badge <?= $job['type'] === 'internship' ? 'badge-internship' : 'badge-job' ?>">
                                <?= $job['type'] === 'internship' ? 'Internship' : 'Job' ?></span></td>
                            <td><?= e($job['location']) ?></td>
                            <td><span class="badge badge-<?= e($job['status']) ?>"><?= e(ucfirst($job['status'])) ?></span></td>
                            <td><?= (int) $job['applicants'] ?></td>
                            <td><?= e(date('d M Y', strtotime($job['deadline']))) ?></td>
                            <td>
                                <a class="btn btn-sm btn-outline" href="<?= e(url('employer/applicants.php')) ?>?job_id=<?= (int) $job['id'] ?>">
                                    Applicants
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
