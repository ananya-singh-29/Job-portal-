<?php
/**
 * admin/categories.php - Add, rename and delete job categories.
 * - The slug is generated automatically from the name (slugify()).
 * - A category that is used by listings CANNOT be deleted (blocked in PHP
 *   before MySQL's foreign key RESTRICT ever fires).
 * - Renaming keeps the old slug so existing links keep working.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['admin']);
$pdo = db();

// ---------------------------------------------------------------------
// POST actions: add / rename / delete
// ---------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_verify();

    $action = input('action');

    if ($action === 'add' || $action === 'rename') {
        $name   = input('name');
        $catId  = (int) input('category_id');

        if (mb_strlen($name) < 2) {
            flash_set('error', 'Category name must be at least 2 characters.');
            redirect('admin/categories.php');
        }

        // Name must be unique (MySQL also has a UNIQUE key as backup)
        $stmt = $pdo->prepare(
            'SELECT id FROM categories WHERE name = :name AND id <> :id'
        );
        $stmt->execute([':name' => $name, ':id' => $action === 'rename' ? $catId : 0]);
        if ($stmt->fetch()) {
            flash_set('error', 'A category called "' . $name . '" already exists.');
            redirect('admin/categories.php');
        }

        if ($action === 'add') {
            $slug = slugify($name);
            if ($slug === '') {
                flash_set('error', 'Please use letters and numbers in the name.');
                redirect('admin/categories.php');
            }
            $stmt = $pdo->prepare('INSERT INTO categories (name, slug) VALUES (:n, :s)');
            $stmt->execute([':n' => $name, ':s' => $slug]);
            flash_set('success', 'Category "' . $name . '" added.');
        } else {
            // Rename: name changes, slug STAYS so old links never break
            $stmt = $pdo->prepare('UPDATE categories SET name = :n WHERE id = :id');
            $stmt->execute([':n' => $name, ':id' => $catId]);
            flash_set('success', $stmt->rowCount() ? 'Category renamed.' : 'Category not found.');
        }
    } elseif ($action === 'delete') {
        $catId = (int) input('category_id');

        // Check usage first -> friendly message instead of a database error
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM jobs WHERE category_id = :id');
        $stmt->execute([':id' => $catId]);
        $used = (int) $stmt->fetchColumn();

        if ($used > 0) {
            flash_set('error', 'Cannot delete: this category is used by ' . $used . ' listing(s).');
        } else {
            $pdo->prepare('DELETE FROM categories WHERE id = :id')->execute([':id' => $catId]);
            flash_set('success', 'Category deleted.');
        }
    } else {
        flash_set('error', 'Unknown action.');
    }
    redirect('admin/categories.php');
}

// ---- All categories with usage counts ----
$categories = $pdo->query(
    'SELECT c.*, (SELECT COUNT(*) FROM jobs WHERE category_id = c.id) AS job_count
       FROM categories c
      ORDER BY c.name'
)->fetchAll();

$pageTitle = 'Manage Categories';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <div class="section-head">
        <h1>Manage Categories (<?= count($categories) ?>)</h1>
    </div>

    <!-- ============ Add form ============ -->
    <div class="card mb-0" style="margin-bottom:24px">
        <h3>Add a category</h3>
        <form method="post" id="addForm" class="filter-row" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <input type="text" name="name" id="newCatName" class="filter-input"
                   placeholder="e.g. Quality Assurance" required>
            <button class="btn btn-primary" type="submit">Add Category</button>
            <p class="form-error" id="addError" style="display:none">Please enter at least 2 characters.</p>
        </form>
    </div>

    <!-- ============ Category list ============ -->
    <div class="table-wrap">
        <table class="data">
            <thead>
                <tr><th style="width:70px">ID</th><th>Name</th><th>Slug</th><th>Listings</th><th style="width:300px">Actions</th></tr>
            </thead>
            <tbody>
                <?php foreach ($categories as $cat): ?>
                    <tr>
                        <td><?= (int) $cat['id'] ?></td>
                        <td>
                            <form method="post" class="filter-row" style="margin:0" novalidate>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="rename">
                                <input type="hidden" name="category_id" value="<?= (int) $cat['id'] ?>">
                                <input type="text" name="name" value="<?= e($cat['name']) ?>" class="filter-input" required>
                                <button class="btn btn-sm btn-outline" type="submit">Rename</button>
                            </form>
                        </td>
                        <td><code><?= e($cat['slug']) ?></code></td>
                        <td><span class="count-pill"><?= (int) $cat['job_count'] ?></span></td>
                        <td>
                            <form method="post" style="display:inline"
                                  onsubmit="return confirm('Delete the category ' + <?= e(json_encode((string) $cat['name'])) ?> + '?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="category_id" value="<?= (int) $cat['id'] ?>">
                                <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<script>
document.getElementById('addForm').addEventListener('submit', function (event) {
    const ok = this.name.value.trim().length >= 2;
    document.getElementById('addError').style.display = ok ? 'none' : 'block';
    if (!ok) event.preventDefault();
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
