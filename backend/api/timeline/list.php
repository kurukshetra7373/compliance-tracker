<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

$employeeId = (int)($_GET['employee_id'] ?? 0);
if ($employeeId <= 0) sendError('Valid employee_id required.');

$pdo = getDBConnection();

$stmt = $pdo->prepare(
    'SELECT * FROM job_timeline WHERE employee_id = ? ORDER BY start_date ASC, id ASC'
);
$stmt->execute([$employeeId]);
$entries = $stmt->fetchAll();

// Fetch company joining date from employee_documents
$joinStmt = $pdo->prepare(
    "SELECT expiry_date FROM employee_documents
     WHERE employee_id = ? AND document_type = 'company_joining' AND is_current = 1 AND status = 'uploaded'
     LIMIT 1"
);
$joinStmt->execute([$employeeId]);
$joinRow     = $joinStmt->fetch();
$joiningDate = $joinRow ? $joinRow['expiry_date'] : null;

sendSuccess('Timeline fetched.', [
    'entries'      => $entries,
    'joining_date' => $joiningDate,
]);
