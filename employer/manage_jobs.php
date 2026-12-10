<?php
/**
 * employer/manage_jobs.php - List ALL of my listings with
 * close / reopen / delete actions.
 * Every action re-checks that the job belongs to this employer's company.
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
$cid = (int) $company['id'];

// ---------------------------------------------------------------------
// POST actions: close / reopen / delete (CSRF + ownership checked)
// ---------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();

    $action = input('action');                 // 'toggle' or 'delete'
    $jobId  = (int) input('job_id');

    // Ownership check: the job must belong to MY company
    $stmt = $pdo->prepare('SELECT id, status FROM jobs WHERE id = :id AND company_id = :cid');
    $stmt->execute([':id' => $jobId, ':cid' => $cid]);
    $job = $stmt->fetch();

    if (!$job) {
        flash_set('error', 'Listing not found in your company.');
    } elseif ($action === 'toggle') {
        if ($job['status'] === 'pending') {
            // A pending listing is waiting for the admin - employers must NOT
            // be able to make it public themselves.
            flash_set('error', 'This listing is waiting for admin approval and cannot be opened or closed yet.');
        } else {
            // open <-> closed
            $newStatus = $job['status'] === 'open' ? 'closed' : 'open';
            $pdo->prepare('UPDATE jobs SET status = :s WHERE id = :id AND company_id = :cid')
                ->execute([':s' => $newStatus, ':id' => $jobId, ':cid' => $cid]);
            flash_set('success', $newStatus === 'open'
                ? 'Listing reopened - it is visible to the public again.'
                : 'Listing closed - students can no longer apply.');
        }
    } elseif ($action === 'delete') {
        // applications are removed automatically (ON DELETE CASCADE)
        $pdo->prepare('DELETE FROM jobs WHERE id = :id AND company_id = :cid')
            ->execute([':id' => $jobId, ':cid' => $cid]);
        flash_set('success', 'Listing deleted.');
    } else {
        flash_set('error', 'Unknown action.');
    }
    redirect('employer/manage_jobs.php');
}

// ---- All my listings + applicant counts ----
$stmt = $pdo->prepare(
    'SELECT j.*, cat.name AS category_name,
            (SELECT COUNT(*) FROM applications WHERE job_id = j.id) AS applicants
       FROM jobs j
       JOIN categories cat ON cat.id = j.category_id
      WHERE j.company_id = :cid
      ORDER BY j.created_at DESC'
);
$stmt->execute([':cid' => $cid]);
$jobs = $stmt->fetchAll();

$pageTitle = 'Manage Listings';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="section-head">
        <h1>My Listings (<?= count($jobs) ?>)</h1>
        <a class="btn btn-primary" href="<?= e(url('employer/job_form.php')) ?>">+ Post New Job</a>
    </div>

    <?php if (empty($jobs)): ?>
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
                        <th>Title</th><th>Category</th><th>Type</th><th>Status</th>
                        <th>Applicants</th><th>Deadline</th><th style="width:290px">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jobs as $job): ?>
                        <tr>
                            <td><strong><?= e($job['title']) ?></strong><br>
                                <small class="muted"><?= e($job['location']) ?></small></td>
                            <td><?= e($job['category_name']) ?></td>
                            <td><span class="badge <?= $job['type'] === 'internship' ? 'badge-internship' : 'badge-job' ?>">
                                <?= $job['type'] === 'internship' ? 'Internship' : 'Job' ?></span></td>
                            <td><span class="badge badge-<?= e($job['status']) ?>"><?= e(ucfirst($job['status'])) ?></span></td>
                            <td><?= (int) $job['applicants'] ?></td>
                            <td><?= e(date('d M Y', strtotime($job['deadline']))) ?></td>
                            <td>
                                <div class="action-row">
                                    <a class="btn btn-sm btn-outline"
                                       href="<?= e(url('employer/job_form.php')) ?>?id=<?= (int) $job['id'] ?>">Edit</a>

                                    <a class="btn btn-sm btn-outline"
                                       href="<?= e(url('employer/applicants.php')) ?>?job_id=<?= (int) $job['id'] ?>">
                                        Applicants (<?= (int) $job['applicants'] ?>)
                                    </a>

                                    <?php if ($job['status'] === 'pending'): ?>
                                        <span class="muted"><small>Awaiting approval</small></span>
                                    <?php else: ?>
                                    <form method="post" style="display:inline"
                                          onsubmit="return confirm('<?= $job['status'] === 'open'
                                              ? 'Close this listing? Students will no longer be able to apply.'
                                              : 'Reopen this listing? It becomes visible to the public again.' ?>')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                                        <button class="btn btn-sm <?= $job['status'] === 'open' ? 'btn-danger' : 'btn-success' ?>" type="submit">
                                            <?= $job['status'] === 'open' ? 'Close' : 'Reopen' ?>
                                        </button>
                                    </form>
                                    <?php endif; ?>

                                    <form method="post" style="display:inline"
                                          onsubmit="return confirm('Delete this listing permanently? All its applications will be removed too.')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                                        <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                                    </form>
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
