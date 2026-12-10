<?php
/**
 * admin/index.php - Admin dashboard
 * Totals for users, listings and applications + the two approval queues.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['admin']);
$pdo = db();

// ---- Overall totals (one query, no user input involved) ----
$totals = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM users)                          AS total_users,
        (SELECT COUNT(*) FROM users WHERE role = 'student')   AS students,
        (SELECT COUNT(*) FROM users WHERE role = 'employer')  AS employers,
        (SELECT COUNT(*) FROM jobs)                           AS total_jobs,
        (SELECT COUNT(*) FROM jobs WHERE status = 'open')     AS open_jobs,
        (SELECT COUNT(*) FROM jobs WHERE status = 'pending')  AS pending_jobs,
        (SELECT COUNT(*) FROM applications)                   AS total_apps,
        (SELECT COUNT(*) FROM companies WHERE status = 'pending') AS pending_companies"
)->fetch();

// ---- Approval queue 1: companies waiting for approval ----
$pendingCompanies = $pdo->query(
    "SELECT u.id AS user_id, u.name, u.email, c.company_name, c.location, u.created_at
       FROM companies c JOIN users u ON u.id = c.user_id
      WHERE c.status = 'pending'
      ORDER BY c.created_at"
)->fetchAll();

// ---- Approval queue 2: listings waiting for approval ----
$pendingJobs = $pdo->query(
    "SELECT j.id, j.title, j.type, j.location, c.company_name, c.status AS company_status
       FROM jobs j JOIN companies c ON c.id = j.company_id
      WHERE j.status = 'pending'
      ORDER BY j.created_at"
)->fetchAll();

// ---- Latest registrations ----
$recentUsers = $pdo->query(
    "SELECT name, email, role, status, created_at
       FROM users ORDER BY created_at DESC LIMIT 5"
)->fetchAll();

// ---------------------------------------------------------------------
// CHART DATA (3 small queries -> rendered as CSS bars, no JS library)
// ---------------------------------------------------------------------

// Chart 1: applications split by status
$appsByStatus = ['applied' => 0, 'shortlisted' => 0, 'rejected' => 0, 'selected' => 0];
foreach ($pdo->query('SELECT status, COUNT(*) AS c FROM applications GROUP BY status') as $r) {
    $appsByStatus[$r['status']] = (int) $r['c'];
}
$appsTotal = array_sum($appsByStatus);
$maxStatus = max(1, max($appsByStatus));        // never divide by zero

// Chart 2: listings per category (busiest first, top 8)
$jobsByCat = $pdo->query(
    "SELECT cat.name AS name, COUNT(j.id) AS c
       FROM categories cat
       LEFT JOIN jobs j ON j.category_id = cat.id
      GROUP BY cat.id, cat.name
      ORDER BY c DESC, cat.name
      LIMIT 8"
)->fetchAll();
$maxCat = 1;
foreach ($jobsByCat as $row) {
    $maxCat = max($maxCat, (int) $row['c']);
}

// Chart 3: new registrations per month for the last 6 months
// (seed the array first so months with 0 sign-ups still show a bar)
$monthly = [];
for ($i = 5; $i >= 0; $i--) {
    $monthly[date('Y-m', strtotime("-{$i} months"))] = 0;
}
foreach ($pdo->query(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS c
       FROM users
      WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
      GROUP BY m"
) as $r) {
    if (isset($monthly[$r['m']])) {
        $monthly[$r['m']] = (int) $r['c'];
    }
}
$maxMonth = max(1, max($monthly));

$pageTitle = 'Admin Dashboard';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="section-head">
        <div>
            <h1>Admin Dashboard</h1>
            <p class="muted mb-0">Welcome, <?= e(current_user()['name']) ?>. Here is the platform at a glance.</p>
        </div>
    </div>

    <!-- ============ Stat cards ============ -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Total Users</div>
            <div class="stat-value"><?= (int) $totals['total_users'] ?></div>
            <small class="muted"><?= (int) $totals['students'] ?> students &middot; <?= (int) $totals['employers'] ?> employers</small>
        </div>
        <div class="stat-card green">
            <div class="stat-label">Total Listings</div>
            <div class="stat-value"><?= (int) $totals['total_jobs'] ?></div>
            <small class="muted"><?= (int) $totals['open_jobs'] ?> open</small>
        </div>
        <div class="stat-card amber">
            <div class="stat-label">Pending Listings</div>
            <div class="stat-value"><?= (int) $totals['pending_jobs'] ?></div>
            <small class="muted">awaiting your approval</small>
        </div>
        <div class="stat-card amber">
            <div class="stat-label">Pending Employers</div>
            <div class="stat-value"><?= (int) $totals['pending_companies'] ?></div>
            <small class="muted">companies to review</small>
        </div>
        <div class="stat-card">
            <div class="stat-label">Applications</div>
            <div class="stat-value"><?= (int) $totals['total_apps'] ?></div>
            <small class="muted">all time</small>
        </div>
        <div class="stat-card red">
            <div class="stat-label">Blocked Users</div>
            <div class="stat-value"><?= (int) $pdo->query("SELECT COUNT(*) FROM users WHERE status='blocked'")->fetchColumn() ?></div>
            <small class="muted">cannot log in</small>
        </div>
    </div>

    <!-- ============ Charts ============ -->
    <div class="charts-grid mt-3">
        <!-- Chart 1: applications by status -->
        <div class="card chart-card">
            <h3>Applications by Status</h3>
            <?php if ($appsTotal === 0): ?>
                <p class="muted mb-0">No applications yet.</p>
            <?php else: ?>
                <p class="muted"><?= $appsTotal ?> total</p>
                <?php foreach ($appsByStatus as $status => $count): ?>
                    <div class="bar-row">
                        <span class="bar-label"><?= e(ucfirst($status)) ?></span>
                        <span class="bar-track">
                            <span class="bar-fill fill-<?= e($status) ?>"
                                  style="width: <?= (int) round($count / $maxStatus * 100) ?>%"></span>
                        </span>
                        <span class="bar-value"><?= $count ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Chart 2: listings per category -->
        <div class="card chart-card">
            <h3>Listings by Category</h3>
            <p class="muted"><?= (int) $totals['total_jobs'] ?> listings in total</p>
            <?php foreach ($jobsByCat as $row): ?>
                <div class="bar-row">
                    <span class="bar-label"><?= e($row['name']) ?></span>
                    <span class="bar-track">
                        <span class="bar-fill fill-cat"
                              style="width: <?= (int) round((int) $row['c'] / $maxCat * 100) ?>%"></span>
                    </span>
                    <span class="bar-value"><?= (int) $row['c'] ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Chart 3: sign-ups per month (full width) -->
        <div class="card chart-card span-2">
            <h3>New Users &mdash; Last 6 Months</h3>
            <p class="muted">Student and employer registrations</p>
            <div class="col-chart">
                <?php foreach ($monthly as $month => $count): ?>
                    <div class="col">
                        <span class="col-value"><?= $count ?></span>
                        <span class="col-fill" style="height: <?= max(2, (int) round($count / $maxMonth * 100)) ?>%"></span>
                        <span class="col-label"><?= e(date('M y', strtotime($month . '-01'))) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- ============ Approval queues ============ -->
    <div class="two-col mt-3">
        <div>
            <div class="section-head">
                <h2>Employers to Approve</h2>
                <a href="<?= e(url('admin/users.php')) ?>?role=employer">Manage users &rarr;</a>
            </div>
            <?php if (empty($pendingCompanies)): ?>
                <div class="empty-state"><p class="mb-0">No companies waiting for approval. &#10003;</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>Company</th><th>Owner</th><th>Location</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($pendingCompanies as $c): ?>
                                <tr>
                                    <td><strong><?= e($c['company_name']) ?></strong></td>
                                    <td><?= e($c['name']) ?><br><small class="muted"><?= e($c['email']) ?></small></td>
                                    <td><?= e($c['location']) ?></td>
                                    <td><a class="btn btn-sm btn-primary" href="<?= e(url('admin/users.php')) ?>?role=employer">Review</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div>
            <div class="section-head">
                <h2>Listings to Approve</h2>
                <a href="<?= e(url('admin/listings.php')) ?>?status=pending">Manage listings &rarr;</a>
            </div>
            <?php if (empty($pendingJobs)): ?>
                <div class="empty-state"><p class="mb-0">No listings waiting for approval. &#10003;</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data">
                        <thead><tr><th>Title</th><th>Company</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($pendingJobs as $j): ?>
                                <tr>
                                    <td><strong><?= e($j['title']) ?></strong><br>
                                        <small class="muted"><?= e($j['location']) ?></small></td>
                                    <td><?= e($j['company_name']) ?>
                                        <?php if ($j['company_status'] !== 'approved'): ?>
                                            <br><span class="badge badge-pending">company unapproved</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><a class="btn btn-sm btn-primary" href="<?= e(url('admin/listings.php')) ?>?status=pending">Review</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ============ Latest users ============ -->
    <div class="section-head mt-3">
        <h2>Latest Registrations</h2>
        <a href="<?= e(url('admin/users.php')) ?>">All users &rarr;</a>
    </div>
    <div class="table-wrap">
        <table class="data">
            <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Registered</th></tr></thead>
            <tbody>
                <?php foreach ($recentUsers as $u): ?>
                    <tr>
                        <td><?= e($u['name']) ?></td>
                        <td><?= e($u['email']) ?></td>
                        <td><span class="badge badge-job"><?= e(ucfirst($u['role'])) ?></span></td>
                        <td><span class="badge badge-<?= e($u['status']) ?>"><?= e(ucfirst($u['status'])) ?></span></td>
                        <td><?= e(date('d M Y', strtotime($u['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
