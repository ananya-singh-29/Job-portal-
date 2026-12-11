<?php
/**
 * api/suggest.php - JSON endpoint that powers the live search typeahead.
 *   GET api/suggest.php?q=php
 *   -> {"results":[{"id":5,"title":"...","company":"...","location":"..."}]}
 * Only PUBLIC listings are returned (same visibility rule as the home page),
 * and the keyword goes through a prepared statement - no SQL injection.
 */
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');      // browsers must not guess the type

$q = trim(input('q'));
if ($q === '') {
    echo json_encode(['results' => []]);
    exit;
}

$pdo = db();
$stmt = $pdo->prepare(
    "SELECT j.id, j.title, c.company_name, j.location
       FROM jobs j
       JOIN companies c ON c.id = j.company_id
      WHERE " . public_listing_where() . "
        AND (j.title LIKE :q1 OR c.company_name LIKE :q2 OR j.location LIKE :q3)
      ORDER BY j.created_at DESC
      LIMIT 8"
);
$stmt->execute([
    ':q1' => '%' . $q . '%',
    ':q2' => '%' . $q . '%',
    ':q3' => '%' . $q . '%',
]);

// json_encode escapes quotes/backslashes for us = safe to print as JSON
echo json_encode(['results' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
