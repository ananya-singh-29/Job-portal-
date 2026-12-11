<?php
/**
 * student/apply.php - Handles the "Apply Now" button (POST only).
 *
 * Rules enforced here:
 *   - only logged-in STUDENTS may apply
 *   - the listing must still be open + approved + not expired
 *   - one application per student per listing (DB unique key is the backup)
 *   - CSRF token required
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

// This page only accepts POST - a GET request just goes back home
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect('index.php');
}

csrf_verify();                       // 1) CSRF
require_role(['student']);           // 2) role check (students only)

$pdo   = db();
$uid   = (int) $_SESSION['user_id'];
$jobId = (int) input('job_id');

// Where to send the user back to (always a page WE control, never user input)
$backTo = $jobId > 0 ? 'view_job.php?id=' . $jobId : 'student/search.php';

// 3) The listing must be publicly visible (open + approved + not expired)
$stmt = $pdo->prepare(
    'SELECT j.id, j.title, c.user_id AS owner_id
       FROM jobs j
       JOIN companies c ON c.id = j.company_id
      WHERE j.id = :id AND ' . public_listing_where()
);
$stmt->execute([':id' => $jobId]);
$job = $stmt->fetch();

if (!$job) {
    flash_set('error', 'This listing is no longer open for applications.');
    redirect('student/search.php');
}

// 4) Already applied? (friendly message instead of a database error)
$stmt = $pdo->prepare('SELECT id FROM applications WHERE job_id = :j AND student_id = :s');
$stmt->execute([':j' => $jobId, ':s' => $uid]);
if ($stmt->fetch()) {
    flash_set('info', 'You have already applied to this listing. Track it in My Applications.');
    redirect('student/index.php');
}

// 5) Save the application
try {
    $stmt = $pdo->prepare(
        'INSERT INTO applications (job_id, student_id, status)
         VALUES (:j, :s, \'applied\')'
    );
    $stmt->execute([':j' => $jobId, ':s' => $uid]);
    flash_set('success', 'Application submitted for "' . $job['title'] . '"!');

    // Ring the employer's bell: a new applicant arrived
    notify($pdo, (int) $job['owner_id'], 'application',
        current_user()['name'] . ' applied to "' . $job['title'] . '".',
        'employer/applicants.php?job_id=' . (int) $jobId);
} catch (PDOException $e) {
    // UNIQUE (job_id, student_id) fired = a duplicate slipped past the check above
    flash_set('info', 'You have already applied to this listing.');
}

redirect('student/index.php');
