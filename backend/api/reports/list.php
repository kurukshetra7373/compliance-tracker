<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

$employeeId = (int)($_GET['employee_id'] ?? 0);
if ($employeeId <= 0) sendError('Valid employee_id required.');

$pdo  = getDBConnection();
$stmt = $pdo->prepare(
    'SELECT * FROM monthly_reports WHERE employee_id = ? ORDER BY report_year ASC, report_month ASC'
);
$stmt->execute([$employeeId]);
$rows = $stmt->fetchAll();

// Key by year_month for easy frontend lookup
$reports = [];
foreach ($rows as $row) {
    $key = $row['report_year'] . '_' . $row['report_month'];
    $reports[$key] = $row;
}

sendSuccess('Reports fetched.', ['reports' => $reports]);
