<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$input           = json_decode(file_get_contents('php://input'), true) ?? [];
$employeeId      = (int)($input['employee_id']      ?? 0);
$streamId        = (int)($input['stream_id']        ?? 0);
$startDate       = trim($input['start_date']        ?? '');
$status          = trim($input['status']            ?? 'active');
$supervisorName  = trim($input['supervisor_name']   ?? '');
$supervisorEmail = trim($input['supervisor_email']  ?? '');
$notes           = trim($input['notes']             ?? '');

// ── Validation ────────────────────────────────────────────────────────────────
if ($employeeId <= 0) sendError('Valid employee_id required.');
if ($streamId   <= 0) sendError('Valid stream_id required.');
if (empty($startDate)) sendError('start_date is required.');

$dateObj = DateTime::createFromFormat('Y-m-d', $startDate);
if (!$dateObj || $dateObj->format('Y-m-d') !== $startDate) sendError('Invalid start_date format (YYYY-MM-DD expected).');

$validStatuses = ['active', 'completed', 'paused'];
if (!in_array($status, $validStatuses, true)) sendError('Invalid status. Must be active, completed, or paused.');

$pdo = getDBConnection();

// Verify employee exists
$chk = $pdo->prepare('SELECT id FROM employees WHERE id = ? LIMIT 1');
$chk->execute([$employeeId]);
if (!$chk->fetch()) sendError('Employee not found.', 404);

// Verify stream exists
$chk = $pdo->prepare('SELECT id FROM training_streams WHERE id = ? LIMIT 1');
$chk->execute([$streamId]);
if (!$chk->fetch()) sendError('Training stream not found.', 404);

// Upsert: INSERT ... ON DUPLICATE KEY UPDATE
// The UNIQUE KEY on employee_id ensures one training record per employee.
$stmt = $pdo->prepare(
    'INSERT INTO employee_training
       (employee_id, stream_id, start_date, status, supervisor_name, supervisor_email, notes)
     VALUES (?, ?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE
       stream_id        = VALUES(stream_id),
       start_date       = VALUES(start_date),
       status           = VALUES(status),
       supervisor_name  = VALUES(supervisor_name),
       supervisor_email = VALUES(supervisor_email),
       notes            = VALUES(notes)'
);
$stmt->execute([
    $employeeId,
    $streamId,
    $startDate,
    $status,
    $supervisorName  ?: null,
    $supervisorEmail ?: null,
    $notes           ?: null,
]);

// lastInsertId returns 0 on a pure UPDATE in MySQL; fetch the actual id
$idStmt = $pdo->prepare('SELECT id FROM employee_training WHERE employee_id = ? LIMIT 1');
$idStmt->execute([$employeeId]);
$row = $idStmt->fetch();

sendSuccess('Training assignment saved.', ['id' => (int)$row['id']]);
