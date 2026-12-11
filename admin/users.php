<?php
/**
 * admin/users.php - Manage every account:
 *   - approve / reject EMPLOYER companies
 *   - block / unblock users
 *   - delete users (cascades to their profile, company, listings, applications)
 * Safety rule: an admin can never block or delete their OWN account.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['admin']);
$pdo     = db();
$adminId = (int) $_SESSION['user_id'];

// ---------------------------------------------------------------------
// POST actions
// ---------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();

    $action   = input('action');
    $targetId = (int) input('user_id');

    // Self-protection: block / delete / approval actions never target yourself
    if (in_array($action, ['block', 'unblock', 'delete'], true) && $targetId === $adminId) {
        flash_set('error', 'You cannot block or delete your own account.');
        redirect('admin/users.php');
    }

    // Make sure the target exists
    $stmt = $pdo->prepare('SELECT id, name, role FROM users WHERE id = :id');
    $stmt->execute([':id' => $targetId]);
    $target = $stmt->fetch();

    if (!$target) {
        flash_set('error', 'User not found.');
    } elseif ($action === 'block') {
        $pdo->prepare("UPDATE users SET status = 'blocked' WHERE id = :id")
            ->execute([':id' => $targetId]);
        flash_set('success', $target['name'] . ' has been blocked and cannot log in.');
    } elseif ($action === 'unblock') {
        $pdo->prepare("UPDATE users SET status = 'active' WHERE id = :id")
            ->execute([':id' => $targetId]);
        flash_set('success', $target['name'] . ' has been unblocked.');
    } elseif ($action === 'delete') {
        // 1) Delete the user's resume FILE first (the DB row goes via cascade)
        $stmt = $pdo->prepare('SELECT resume_file FROM student_profiles WHERE user_id = :id');
        $stmt->execute([':id' => $targetId]);
        $resumeFile = $stmt->fetchColumn();
        if ($resumeFile) {
            $dir      = realpath(__DIR__ . '/../uploads/resumes');
            $filePath = realpath($dir . '/' . basename((string) $resumeFile));
            if ($dir && $filePath && strpos($filePath, $dir) === 0 && is_file($filePath)) {
                unlink($filePath);
            }
        }

        // 2) ON DELETE CASCADE removes their profile / company / listings / applications
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $targetId]);
        flash_set('success', $target['name'] . ' and all related data have been deleted.');
    } elseif ($action === 'company') {
        // Approve or reject the company owned by this user
        $status = input('status');
        if (!in_array($status, ['approved', 'rejected'], true)) {
            flash_set('error', 'Invalid company status.');
        } else {
            $stmt = $pdo->prepare(
                'UPDATE companies SET status = :s WHERE user_id = :uid AND status <> :s2'
            );
            $stmt->execute([':s' => $status, ':uid' => $targetId, ':s2' => $status]);
            flash_set('success', $stmt->rowCount()
                ? 'Company of ' . $target['name'] . ' marked as ' . $status . '.'
                : 'This user has no company to update.');

            if ($stmt->rowCount()) {
                // Tell the employer the verdict (approval = their listings go live)
                notify($pdo, $targetId, 'status',
                    $status === 'approved'
                        ? 'Your company has been approved - your listings can now go live!'
                        : 'Your company was rejected. Contact the admin for details.',
                    'employer/index.php');
            }
        }
    } else {
        flash_set('error', 'Unknown action.');
    }
    redirect('admin/users.php' . (input('qs') ? '?' . input('qs') : ''));
}

// ---------------------------------------------------------------------
// Listing with filters (?role=&status=)
// ---------------------------------------------------------------------
$roleFilter   = input('role');
$statusFilter = input('status');

$where  = '1=1';
$params = [];
if (in_array($roleFilter, ['student', 'employer', 'admin'], true)) {
    $where .= ' AND u.role = :role';
    $params[':role'] = $roleFilter;
}
if (in_array($statusFilter, ['active', 'blocked'], true)) {
    $where .= ' AND u.status = :status';
    $params[':status'] = $statusFilter;
}

$stmt = $pdo->prepare(
    "SELECT u.*, c.id AS company_id, c.company_name, c.status AS company_status
       FROM users u
       LEFT JOIN companies c ON c.user_id = u.id
      WHERE $where
      ORDER BY u.created_at DESC"
);
$stmt->execute($params);
$users = $stmt->fetchAll();

// Query string to keep the filters after an action
$qs = http_build_query(array_filter(['role' => $roleFilter, 'status' => $statusFilter]));

$pageTitle = 'Manage Users';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="section-head">
        <h1>Manage Users (<?= count($users) ?>)</h1>
        <div class="filter-row">
            <a class="btn btn-sm <?= $roleFilter === '' ? 'btn-primary' : 'btn-outline' ?>"
               href="<?= e(url('admin/users.php')) ?>">All</a>
            <a class="btn btn-sm <?= $roleFilter === 'student' ? 'btn-primary' : 'btn-outline' ?>"
               href="<?= e(url('admin/users.php')) ?>?role=student">Students</a>
            <a class="btn btn-sm <?= $roleFilter === 'employer' ? 'btn-primary' : 'btn-outline' ?>"
               href="<?= e(url('admin/users.php')) ?>?role=employer">Employers</a>
            <a class="btn btn-sm <?= $statusFilter === 'blocked' ? 'btn-danger' : 'btn-outline' ?>"
               href="<?= e(url('admin/users.php')) ?>?status=blocked">Blocked</a>
        </div>
    </div>

    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr>
                    <th>User</th><th>Role</th><th>Status</th><th>Company</th><th>Registered</th><th style="width:330px">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <?php $isSelf = (int) $u['id'] === $adminId; ?>
                    <tr>
                        <td>
                            <strong><?= e($u['name']) ?></strong><?= $isSelf ? ' <span class="badge badge-open">you</span>' : '' ?><br>
                            <small class="muted"><?= e($u['email']) ?></small>
                        </td>
                        <td><span class="badge badge-job"><?= e(ucfirst($u['role'])) ?></span></td>
                        <td><span class="badge badge-<?= e($u['status']) ?>"><?= e(ucfirst($u['status'])) ?></span></td>
                        <td>
                            <?php if ($u['company_id']): ?>
                                <?= e($u['company_name']) ?><br>
                                <span class="badge badge-<?= $u['company_status'] === 'approved' ? 'open' : 'pending' ?>">
                                    <?= e(ucfirst($u['company_status'])) ?>
                                </span>
                            <?php else: ?>
                                <span class="muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e(date('d M Y', strtotime($u['created_at']))) ?></td>
                        <td>
                            <div class="action-row">
                                <?php // ---- Company approval (employers only) ---- ?>
                                <?php if ($u['role'] === 'employer' && $u['company_id']): ?>
                                    <?php if ($u['company_status'] !== 'approved'): ?>
                                        <form method="post" style="display:inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="company">
                                            <input type="hidden" name="status" value="approved">
                                            <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                            <input type="hidden" name="qs" value="<?= e($qs) ?>">
                                            <button class="btn btn-sm btn-success" type="submit">Approve</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($u['company_status'] !== 'rejected'): ?>
                                        <form method="post" style="display:inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="company">
                                            <input type="hidden" name="status" value="rejected">
                                            <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                            <input type="hidden" name="qs" value="<?= e($qs) ?>">
                                            <button class="btn btn-sm btn-outline" type="submit">Reject</button>
                                        </form>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <?php // ---- Block / unblock (never for yourself) ---- ?>
                                <?php if (!$isSelf): ?>
                                    <form method="post" style="display:inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="<?= $u['status'] === 'active' ? 'block' : 'unblock' ?>">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="qs" value="<?= e($qs) ?>">
                                        <button class="btn btn-sm <?= $u['status'] === 'active' ? 'btn-danger' : 'btn-success' ?>" type="submit">
                                            <?= $u['status'] === 'active' ? 'Block' : 'Unblock' ?>
                                        </button>
                                    </form>

                                    <form method="post" style="display:inline"
                                          onsubmit="return confirm('Delete ' + <?= e(json_encode((string) $u['name'])) ?> + ' permanently? All their listings and applications will be removed too.')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                        <input type="hidden" name="qs" value="<?= e($qs) ?>">
                                        <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
