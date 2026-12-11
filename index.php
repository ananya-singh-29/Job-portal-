<?php
/**
 * index.php - Public home page
 * - Hero search form (GET, no login needed)
 * - Category tiles with live counts
 * - Latest listings
 * Only OPEN listings from APPROVED companies that are not expired are shown.
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = db();

// ---- Read search filters from the query string ----
$q        = input('q');          // keyword (title or company)
$location = input('location');
$category = input('slug');       // category slug from a tile click
$type     = input('type');       // 'job' | 'internship'

// ---- Build WHERE clause step by step (always parameterised!) ----
$where  = public_listing_where();          // open + approved + not expired
$params = [];

if ($q !== '') {
    // Two separate placeholders because native prepared statements
    // do not allow reusing the same named parameter twice.
    $where .= ' AND (j.title LIKE :q1 OR c.company_name LIKE :q2 OR j.description LIKE :q3)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
}
if ($location !== '') {
    $where .= ' AND j.location LIKE :loc';
    $params[':loc'] = '%' . $location . '%';
}
if ($category !== '') {
    $where .= ' AND cat.slug = :cat';
    $params[':cat'] = $category;
}
if ($type === 'job' || $type === 'internship') {
    $where .= ' AND j.type = :type';
    $params[':type'] = $type;
}

// ---- Latest listings (max 9, unless the "View all" button was clicked) ----
$showAll = input('show') === 'all';     // ?show=all removes the 9-row limit

$sql = "SELECT j.id, j.title, j.location, j.type, j.salary, j.deadline,
               c.company_name, cat.name AS category_name
        FROM jobs j
        JOIN companies  c   ON c.id = j.company_id
        JOIN categories cat ON cat.id = j.category_id
        WHERE $where
        ORDER BY j.created_at DESC";
if (!$showAll) {
    $sql .= ' LIMIT 9';
}
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$listings = $stmt->fetchAll();

// Total number of live listings (for the hero text) - same filters apply
$countSql = "SELECT COUNT(*)
               FROM jobs j
               JOIN companies  c   ON c.id = j.company_id
               JOIN categories cat ON cat.id = j.category_id
              WHERE $where";
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$totalLive = (int) $stmt->fetchColumn();

// ---- Which listings has THIS student bookmarked? (guests/employers: none) ----
$savedIds = [];
if (is_logged_in() && current_user()['role'] === 'student') {
    $stmt = $pdo->prepare('SELECT job_id FROM saved_jobs WHERE student_id = :uid');
    $stmt->execute([':uid' => (int) current_user()['id']]);
    $savedIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

// "View all" URL - keeps whatever filters are active, only drops the row limit
$viewAllUrl = url('index.php') . '?' . http_build_query(array_filter([
    'q'        => $q,
    'location' => $location,
    'slug'     => $category,
    'type'     => $type,
    'show'     => 'all',
]));

// ---- Categories with a count of visible listings each ----
$categories = $pdo->query(
    "SELECT cat.id, cat.name, cat.slug,
            (SELECT COUNT(*)
               FROM jobs j
               JOIN companies c ON c.id = j.company_id
              WHERE j.category_id = cat.id
                AND j.status = 'open'
                AND c.status = 'approved'
                AND j.deadline >= CURDATE()) AS job_count
       FROM categories cat
      ORDER BY cat.name"
)->fetchAll();

// ---- Distinct locations (for the filter dropdown) ----
$locations = $pdo->query(
    "SELECT DISTINCT j.location
       FROM jobs j JOIN companies c ON c.id = j.company_id
      WHERE " . public_listing_where() . "
      ORDER BY j.location"
)->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Find Jobs & Internships';
require __DIR__ . '/includes/header.php';
?>

<!-- ============ Hero with search ============ -->
<section class="hero">
    <div class="container">
        <h1>Find the Job or Internship That Fits Your Future</h1>
        <p>Search <?= e((string) $totalLive) ?> live opportunities from approved companies across India.</p>

        <form class="search-bar" method="get" action="<?= e(url('index.php')) ?>">
            <div class="suggest-wrap">
                <input type="text" name="q" id="searchKeyword" placeholder="Keyword: PHP, designer, analyst..."
                       value="<?= e($q) ?>" aria-label="Keyword" autocomplete="off">
                <!-- Live suggestions injected here by main.js -->
                <ul class="suggest-list" id="suggestList" hidden></ul>
            </div>
            <select name="location" aria-label="Location">
                <option value="">All locations</option>
                <?php foreach ($locations as $loc): ?>
                    <option value="<?= e($loc) ?>" <?= $loc === $location ? 'selected' : '' ?>>
                        <?= e($loc) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="slug" aria-label="Category">
                <option value="">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= e($cat['slug']) ?>" <?= $cat['slug'] === $category ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="type" aria-label="Type">
                <option value="">All types</option>
                <option value="job"        <?= $type === 'job'        ? 'selected' : '' ?>>Jobs</option>
                <option value="internship" <?= $type === 'internship' ? 'selected' : '' ?>>Internships</option>
            </select>
            <button class="btn btn-primary" type="submit">Search</button>
        </form>
    </div>
</section>

<!-- ============ Categories ============ -->
<section class="section" id="categories">
    <div class="container">
        <div class="section-head">
            <h2>Browse by Category</h2>
            <a href="<?= e(url('index.php')) ?>">Clear filters &amp; view all</a>
        </div>
        <div class="category-grid">
            <?php foreach ($categories as $cat): ?>
                <a class="category-card" href="<?= e(url('index.php')) ?>?slug=<?= e($cat['slug']) ?>">
                    <span><?= e($cat['name']) ?></span>
                    <span class="count"><?= (int) $cat['job_count'] ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ============ Latest listings ============ -->
<section class="section" id="latest" style="padding-top: 0;">
    <div class="container">
        <div class="section-head">
            <h2><?= ($q || $location || $category || $type) ? 'Search Results' : 'Latest Jobs & Internships' ?></h2>
            <div class="section-head-right">
                <?php if (count($listings) < $totalLive): ?>
                    <!-- Show the REAL total (13), not just the 9 cards on screen -->
                    <span class="muted">Showing <?= count($listings) ?> of <?= $totalLive ?> listings</span>
                    <a class="btn btn-sm btn-outline" href="<?= e($viewAllUrl) ?>">View all</a>
                <?php else: ?>
                    <span class="muted"><?= $totalLive ?> listing<?= $totalLive === 1 ? '' : 's' ?></span>
                <?php endif; ?>
            </div>
        </div>

        <?php if (empty($listings)): ?>
            <!-- Empty state -->
            <div class="empty-state">
                <h3>No listings found</h3>
                <p>Try a different keyword or clear your filters.</p>
                <a class="btn btn-outline" href="<?= e(url('index.php')) ?>">Clear filters</a>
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
                            // "Days left" = deadline minus today (public listings always
                            // have a future deadline, so this is never negative)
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
                            <a class="btn btn-sm btn-outline" href="<?= e(url('view_job.php')) ?>?id=<?= (int) $job['id'] ?>">View</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
