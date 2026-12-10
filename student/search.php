<?php
/**
 * student/search.php - Advanced search for students.
 * Filters: keyword, location, category, type + simple pagination.
 * Uses the SAME public visibility rule as the home page.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

require_role(['student']);
$pdo = db();

// ---- Filters ----
$q        = input('q');
$location = input('location');
$slug     = input('slug');
$type     = input('type');
$page     = max(1, (int) input('page'));      // current page (min 1)
$perPage  = 10;

$where  = public_listing_where();             // open + approved + not expired
$params = [];

if ($q !== '') {
    $where .= ' AND (j.title LIKE :q1 OR c.company_name LIKE :q2 OR j.description LIKE :q3)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
}
if ($location !== '') {
    $where .= ' AND j.location LIKE :loc';
    $params[':loc'] = '%' . $location . '%';
}
if ($slug !== '') {
    $where .= ' AND cat.slug = :slug';
    $params[':slug'] = $slug;
}
if ($type === 'job' || $type === 'internship') {
    $where .= ' AND j.type = :type';
    $params[':type'] = $type;
}

// ---- Total count (for pagination) ----
$sqlCount = "SELECT COUNT(*)
               FROM jobs j
               JOIN companies  c   ON c.id = j.company_id
               JOIN categories cat ON cat.id = j.category_id
              WHERE $where";
$stmt = $pdo->prepare($sqlCount);
$stmt->execute($params);
$total   = (int) $stmt->fetchColumn();
$pages   = max(1, (int) ceil($total / $perPage));
$page    = min($page, $pages);                // never go past the last page
$offset  = ($page - 1) * $perPage;

// ---- One page of results ----
$sql = "SELECT j.id, j.title, j.location, j.type, j.salary, j.deadline,
               c.company_name, cat.name AS category_name
          FROM jobs j
          JOIN companies  c   ON c.id = j.company_id
          JOIN categories cat ON cat.id = j.category_id
         WHERE $where
         ORDER BY j.created_at DESC
         LIMIT $perPage OFFSET $offset";       // numbers are safe (ints above, not user text)
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$listings = $stmt->fetchAll();

// ---- Which listings has THIS student bookmarked? ----
$savedIds = [];
if (is_logged_in() && current_user()['role'] === 'student') {
    $stmt = $pdo->prepare('SELECT job_id FROM saved_jobs WHERE student_id = :uid');
    $stmt->execute([':uid' => (int) current_user()['id']]);
    $savedIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

// ---- Filter dropdowns ----
$categories = $pdo->query('SELECT name, slug FROM categories ORDER BY name')->fetchAll();
$locations  = $pdo->query(
    'SELECT DISTINCT j.location
       FROM jobs j JOIN companies c ON c.id = j.company_id
      WHERE ' . public_listing_where() . '
      ORDER BY j.location'
)->fetchAll(PDO::FETCH_COLUMN);

/**
 * Rebuild the search URL with (or without) one changed parameter -
 * used by the pagination links so filters are never lost.
 */
function page_url(int $pageNum): string
{
    $qs = $_GET;
    $qs['page'] = $pageNum;
    return url('student/search.php') . '?' . http_build_query($qs);
}

$pageTitle = 'Find Jobs & Internships';
require __DIR__ . '/../includes/header.php';
?>

<section class="section">
    <h1>Find Jobs &amp; Internships</h1>

    <!-- ============ Filter bar ============ -->
    <form class="search-bar" method="get" action="<?= e(url('student/search.php')) ?>"
          style="max-width:none; box-shadow:none; border:1px solid var(--border); margin-bottom:24px;">
        <input type="text" name="q" placeholder="Keyword: PHP, designer, analyst..."
               value="<?= e($q) ?>" aria-label="Keyword">
        <select name="location" aria-label="Location">
            <option value="">All locations</option>
            <?php foreach ($locations as $loc): ?>
                <option value="<?= e($loc) ?>" <?= $loc === $location ? 'selected' : '' ?>><?= e($loc) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="slug" aria-label="Category">
            <option value="">All categories</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= e($cat['slug']) ?>" <?= $cat['slug'] === $slug ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="type" aria-label="Type">
            <option value="">All types</option>
            <option value="job"        <?= $type === 'job'        ? 'selected' : '' ?>>Jobs</option>
            <option value="internship" <?= $type === 'internship' ? 'selected' : '' ?>>Internships</option>
        </select>
        <button class="btn btn-primary" type="submit">Search</button>
    </form>

    <div class="section-head">
        <h2><?= ($q || $location || $slug || $type) ? 'Search Results' : 'All Open Listings' ?></h2>
        <span class="muted"><?= $total ?> listing<?= $total === 1 ? '' : 's' ?> found</span>
    </div>

    <?php if (empty($listings)): ?>
        <div class="empty-state">
            <h3>No listings match your filters</h3>
            <p>Try a different keyword, location or category.</p>
            <a class="btn btn-outline" href="<?= e(url('student/search.php')) ?>">Clear filters</a>
        </div>
    <?php else: ?>
        <div class="job-grid">
            <?php foreach ($listings as $job): ?>
                <article class="job-card">
                    <div>
                        <span class="badge <?= $job['type'] === 'internship' ? 'badge-internship' : 'badge-job' ?>">
                            <?= $job['type'] === 'internship' ? 'Internship' : 'Job' ?>
                        </span>
                        <span class="badge badge-open">Open</span>
                        <?php if (in_array((int) $job['id'], $savedIds, true)): ?>
                            <span class="badge badge-saved">&#128278; Saved</span>
                        <?php endif; ?>
                    </div>
                    <h3><a href="<?= e(url('view_job.php')) ?>?id=<?= (int) $job['id'] ?>"><?= e($job['title']) ?></a></h3>
                    <div class="job-meta">
                        <span>&#128188; <?= e($job['company_name']) ?></span>
                        <span>&#128205; <?= e($job['location']) ?></span>
                        <span>&#128196; <?= e($job['category_name']) ?></span>
                    </div>
                    <?php if ($job['salary']): ?>
                        <div class="salary"><?= e($job['salary']) ?></div>
                    <?php endif; ?>
                    <?php
                        // Same "days left" label as the home page cards
                        $daysLeft = (int) ((strtotime($job['deadline']) - strtotime('today')) / 86400);
                        $daysClass = $daysLeft <= 2 ? 'urgent' : ($daysLeft <= 5 ? 'soon' : '');
                        $daysText  = $daysLeft === 0 ? 'Last day'
                                   : ($daysLeft === 1 ? '1 day left' : $daysLeft . ' days left');
                    ?>
                    <div class="card-footer">
                        <span class="deadline">
                            Apply by <?= e(date('d M Y', strtotime($job['deadline']))) ?>
                            <span class="days-left <?= e($daysClass) ?>"><?= e($daysText) ?></span>
                        </span>
                        <a class="btn btn-sm btn-outline" href="<?= e(url('view_job.php')) ?>?id=<?= (int) $job['id'] ?>">View &amp; Apply</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <!-- ============ Pagination ============ -->
        <?php if ($pages > 1): ?>
            <nav class="pagination mt-3" aria-label="Pagination">
                <?php if ($page > 1): ?>
                    <a class="btn btn-sm btn-outline" href="<?= e(page_url($page - 1)) ?>">&larr; Previous</a>
                <?php endif; ?>
                <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a class="btn btn-sm btn-outline" href="<?= e(page_url($page + 1)) ?>">Next &rarr;</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
