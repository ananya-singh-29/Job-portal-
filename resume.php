<?php
/**
 * resume.php - The ONLY way to download a resume.
 * Files in /uploads/resumes/ are blocked by .htaccess; this script
 * re-checks WHO is asking before it streams the PDF.
 *
 * Modes:
 *   resume.php?app=12  -> view the resume attached to application 12
 *                         (allowed: the employer who owns that listing,
 *                          the student who applied, or the admin)
 *   resume.php?mine=1  -> a student viewing their OWN resume
 *
 * Security:
 *   - role check on every request
 *   - ownership check in SQL (never from user input)
 *   - filename taken from the database, basename() + realpath() to block
 *     path traversal (e.g. ../../etc/passwd)
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pdo = db();
$resumeFile = null;
$label      = 'resume';

if (!is_logged_in()) {
    http_response_code(403);
    exit('Please log in to view resumes.');
}

// ---------------------------------------------------------------------
// Mode 1: the student's own resume
// ---------------------------------------------------------------------
if (input('mine')) {
    if (($_SESSION['user_role'] ?? '') !== 'student') {
        http_response_code(403);
        exit('Only students can view their own resume.');
    }
    $stmt = $pdo->prepare('SELECT resume_file FROM student_profiles WHERE user_id = :uid');
    $stmt->execute([':uid' => (int) $_SESSION['user_id']]);
    $resumeFile = $stmt->fetchColumn() ?: null;
}
// ---------------------------------------------------------------------
// Mode 2: resume attached to an application (permission checked)
// ---------------------------------------------------------------------
else {
    $appId = (int) input('app');
    if ($appId <= 0) {
        http_response_code(404);
        exit('Resume not found.');
    }

    $stmt = $pdo->prepare(
        'SELECT p.resume_file, u.name, c.user_id AS owner_id, a.student_id
           FROM applications a
           JOIN users u ON u.id = a.student_id
           JOIN jobs j ON j.id = a.job_id
           JOIN companies c ON c.id = j.company_id
           JOIN student_profiles p ON p.user_id = a.student_id
          WHERE a.id = :aid'
    );
    $stmt->execute([':aid' => $appId]);
    $row = $stmt->fetch();

    if (!$row) {
        http_response_code(404);
        exit('Resume not found.');
    }

    // ---- THE permission check ----
    $role       = $_SESSION['user_role'] ?? '';
    $userId     = (int) $_SESSION['user_id'];
    $isOwner    = $role === 'employer' && (int) $row['owner_id'] === $userId; // employer of this listing
    $isStudent  = $role === 'student'  && (int) $row['student_id'] === $userId; // the applicant
    $isAdmin    = $role === 'admin';

    if (!$isOwner && !$isStudent && !$isAdmin) {
        http_response_code(403);
        exit('You do not have permission to view this resume.');
    }

    $resumeFile = $row['resume_file'] ?: null;
    $label      = preg_replace('/[^A-Za-z0-9]+/', '-', $row['name']) . '-resume';
}

// ---------------------------------------------------------------------
// Stream the PDF (after the checks above)
// ---------------------------------------------------------------------
if (!$resumeFile) {
    http_response_code(404);
    exit('No resume has been uploaded yet.');
}

$dir       = realpath(__DIR__ . '/uploads/resumes');
$fullPath  = realpath($dir . '/' . basename($resumeFile)); // basename() kills ../ tricks

// realpath() must land INSIDE the resumes folder
if ($fullPath === false || strpos($fullPath, $dir) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit('Resume file missing on the server.');
}

header('Content-Type: application/pdf');
header('Content-Length: ' . filesize($fullPath));
header('Content-Disposition: inline; filename="' . $label . '.pdf"');
header('X-Content-Type-Options: nosniff');
readfile($fullPath);
exit;
