<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

$employeeId = (int)($_GET['employee_id'] ?? 0);
if ($employeeId <= 0) sendError('Valid employee ID required.');

$pdo  = getDBConnection();
$stmt = $pdo->prepare(
    'SELECT * FROM i983_documents WHERE employee_id = ? ORDER BY created_at DESC'
);
$stmt->execute([$employeeId]);
$docs = $stmt->fetchAll();

sendSuccess('I-983 documents fetched.', ['documents' => $docs]);
