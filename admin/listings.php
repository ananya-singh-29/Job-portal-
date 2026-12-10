<?php
/**
 * admin/listings.php - Approve / close / reopen / delete ANY listing.
 * Approving = pending -> open (this is what makes a listing public,
 * together with the company being approved).
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['admin']);
$pdo = db();

// ---------------------------------------------------------------------
// POST actions
// ---------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();

    $action = input('action');
    $jobId  = (int) input('job_id');

    $stmt = $pdo->prepare('SELECT id, title, status FROM jobs WHERE id = :id');
    $stmt->execute([':id' => $jobId]);
    $job = $stmt->fetch();

    if (!$job) {
        flash_set('error', 'Listing not found.');
    } elseif ($action === 'approve') {
        // pending -> open
        $pdo->prepare("UPDATE jobs SET status = 'open' WHERE id = :id AND status = 'pending'")
            ->execute([':id' => $jobId]);
        flash_set('success', '"' . $job['title'] . '" approved and now visible to the public.');
    } elseif ($action === 'close') {
        $pdo->prepare("UPDATE jobs SET status = 'closed' WHERE id = :id AND status = 'open'")
            ->execute([':id' => $jobId]);
        flash_set('success', '"' . $job['title'] . '" closed - no new applications allowed.');
    } elseif ($action === 'reopen') {
        $pdo->prepare("UPDATE jobs SET status = 'open' WHERE id = :id AND status = 'closed'")
            ->execute([':id' => $jobId]);
        flash_set('success', '"' . $job['title'] . '" reopened.');
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM jobs WHERE id = :id')->execute([':id' => $jobId]);
        flash_set('success', 'Listing deleted (its applications were removed too).');
    } else {
        flash_set('error', 'Unknown action.');
    }
    redirect('admin/listings.php' . (input('qs') ? '?' . input('qs') : ''));
}

// ---------------------------------------------------------------------
// Listing with filters
// ---------------------------------------------------------------------
$statusFilter = input('status');
$typeFilter   = input('type');
$q            = input('q');

$where  = '1=1';
$params = [];
if (in_array($statusFilter, ['open', 'closed', 'pending'], true)) {
    $where .= ' AND j.status = :status';
    $params[':status'] = $statusFilter;
}
if (in_array($typeFilter, ['job', 'internship'], true)) {
    $where .= ' AND j.type = :type';
    $params[':type'] = $typeFilter;
}
if ($q !== '') {
    $where .= ' AND (j.title LIKE :q1 OR c.company_name LIKE :q2)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
}

$stmt = $pdo->prepare(
    "SELECT j.*, c.company_name, c.status AS company_status, cat.name AS category_name,
            (SELECT COUNT(*) FROM applications WHERE job_id = j.id) AS applicants
       FROM jobs j
       JOIN companies c ON c.id = j.company_id
       JOIN categories cat ON cat.id = j.category_id
      WHERE $where
      ORDER BY FIELD(j.status, 'pending', 'open', 'closed'), j.created_at DESC"
);
$stmt->execute($params);
$jobs = $stmt->fetchAll();

$qs = http_build_query(array_filter(['status' => $statusFilter, 'type' => $typeFilter, 'q' => $q]));

$pageTitle = 'Manage Listings';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="section-head">
        <h1>Manage Listings (<?= count($jobs) ?>)</h1>
        <form method="get" action="<?= e(url('admin/listings.php')) ?>" class="filter-row">
            <input type="text" name="q" placeholder="Search title or company..."
                   value="<?= e($q) ?>" class="filter-input">
            <select name="status" class="filter-input">
                <option value="">All statuses</option>
                <?php foreach (['pending', 'open', 'closed'] as $s): ?>
                    <option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="type" class="filter-input">
                <option value="">All types</option>
                <option value="job"        <?= $typeFilter === 'job'        ? 'selected' : '' ?>>Jobs</option>
                <option value="internship" <?= $typeFilter === 'internship' ? 'selected' : '' ?>>Internships</option>
            </select>
            <button class="btn btn-sm btn-primary" type="submit">Filter</button>
        </form>
    </div>

    <?php if (empty($jobs)): ?>
        <div class="empty-state">
            <h3>No listings found</h3>
            <p>Try different filter values.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Listing</th><th>Company</th><th>Type</th><th>Status</th>
                        <th>Applicants</th><th>Deadline</th><th style="width:280px">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($jobs as $job): ?>
                        <tr>
                            <td>
                                <strong><?= e($job['title']) ?></strong><br>
                                <small class="muted"><?= e($job['category_name']) ?> &middot; <?= e($job['location']) ?></small>
                            </td>
                            <td>
                                <?= e($job['company_name']) ?>
                                <?php if ($job['company_status'] !== 'approved'): ?>
                                    <br><span class="badge badge-pending">company <?= e($job['company_status']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= $job['type'] === 'internship' ? 'badge-internship' : 'badge-job' ?>">
                                <?= $job['type'] === 'internship' ? 'Internship' : 'Job' ?></span></td>
                            <td><span class="badge badge-<?= e($job['status']) ?>"><?= e(ucfirst($job['status'])) ?></span></td>
                            <td><?= (int) $job['applicants'] ?></td>
                            <td><?= e(date('d M Y', strtotime($job['deadline']))) ?></td>
                            <td>
                                <div class="action-row">
                                    <?php if ($job['status'] === 'pending'): ?>
                                        <form method="post" style="display:inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="approve">
                                            <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                                            <input type="hidden" name="qs" value="<?= e($qs) ?>">
                                            <button class="btn btn-sm btn-success" type="submit">Approve</button>
                                        </form>
                                    <?php elseif ($job['status'] === 'open'): ?>
                                        <form method="post" style="display:inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="close">
                                            <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                                            <input type="hidden" name="qs" value="<?= e($qs) ?>">
                                            <button class="btn btn-sm btn-danger" type="submit">Close</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" style="display:inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="reopen">
                                            <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                                            <input type="hidden" name="qs" value="<?= e($qs) ?>">
                                            <button class="btn btn-sm btn-success" type="submit">Reopen</button>
                                        </form>
                                    <?php endif; ?>

                                    <a class="btn btn-sm btn-outline"
                                       href="<?= e(url('view_job.php')) ?>?id=<?= (int) $job['id'] ?>">View</a>

                                    <form method="post" style="display:inline"
                                          onsubmit="return confirm('Delete this listing permanently?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
                                        <input type="hidden" name="qs" value="<?= e($qs) ?>">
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
