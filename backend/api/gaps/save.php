<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$input      = json_decode(file_get_contents('php://input'), true) ?? [];
$id         = (int)($input['id']          ?? 0);
$employeeId = (int)($input['employee_id'] ?? 0);
$gapStart   = trim($input['gap_start']    ?? '');
$gapEnd     = trim($input['gap_end']      ?? '');
$reason     = trim($input['reason']       ?? '');

if ($employeeId <= 0) sendError('Valid employee_id required.');
if (!$gapStart)       sendError('Gap start date required.');
if (!$gapEnd)         sendError('Gap end date required.');
if (!$reason)         sendError('Gap reason is required.');

$pdo = getDBConnection();

// Verify employee exists
$chk = $pdo->prepare("SELECT id FROM employees WHERE id = ? LIMIT 1");
$chk->execute([$employeeId]);
if (!$chk->fetch()) sendError('Employee not found.', 404);

if ($id > 0) {
    $stmt = $pdo->prepare(
        'UPDATE timeline_gaps SET gap_start = ?, gap_end = ?, reason = ? WHERE id = ? AND employee_id = ?'
    );
    $stmt->execute([$gapStart, $gapEnd, $reason, $id, $employeeId]);
    sendSuccess('Gap reason updated.', ['id' => $id]);
} else {
    // Check if a gap record already exists for this date range
    $existing = $pdo->prepare(
        'SELECT id FROM timeline_gaps WHERE employee_id = ? AND gap_start = ? AND gap_end = ? LIMIT 1'
    );
    $existing->execute([$employeeId, $gapStart, $gapEnd]);
    $row = $existing->fetch();

    if ($row) {
        $pdo->prepare('UPDATE timeline_gaps SET reason = ? WHERE id = ?')->execute([$reason, $row['id']]);
        sendSuccess('Gap reason updated.', ['id' => $row['id']]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO timeline_gaps (employee_id, gap_start, gap_end, reason) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$employeeId, $gapStart, $gapEnd, $reason]);
        sendSuccess('Gap reason saved.', ['id' => (int)$pdo->lastInsertId()]);
    }
}
