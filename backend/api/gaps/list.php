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
    'SELECT * FROM timeline_gaps WHERE employee_id = ? ORDER BY gap_start ASC'
);
$stmt->execute([$employeeId]);
$gaps = $stmt->fetchAll();

sendSuccess('Gaps fetched.', ['gaps' => $gaps]);
