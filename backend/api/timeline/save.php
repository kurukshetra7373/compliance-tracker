<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$input      = json_decode(file_get_contents('php://input'), true) ?? [];
$id         = (int)($input['id'] ?? 0);
$employeeId = (int)($input['employee_id'] ?? 0);

if ($employeeId <= 0) sendError('Valid employee_id required.');

$technology = trim($input['technology']   ?? '');
$role       = trim($input['role']         ?? '');
$company    = trim($input['company_name'] ?? '');
$client     = trim($input['client']       ?? '');
$vendor     = trim($input['vendor']       ?? '');
$startDate  = trim($input['start_date']   ?? '');
$endDate    = trim($input['end_date']     ?? '') ?: null;
$isCurrent  = isset($input['is_current']) ? (int)(bool)$input['is_current'] : 0;
$notes      = trim($input['notes']        ?? '');

if (!$technology) sendError('Technology is required.');
if (!$role)       sendError('Role is required.');
if (!$startDate)  sendError('Start date is required.');
if (!$isCurrent && !$endDate) sendError('End date is required when not currently working.');

// Treat ongoing (current) as far future for overlap checks
$endDateCheck = $endDate ?? '9999-12-31';

$pdo = getDBConnection();

// Verify employee exists
$chk = $pdo->prepare("SELECT id FROM employees WHERE id = ? LIMIT 1");
$chk->execute([$employeeId]);
if (!$chk->fetch()) sendError('Employee not found.', 404);

// ── Overlap check ─────────────────────────────────────────────────────────────
// Two entries overlap when: existing.start_date <= new.end_date AND existing.end_date >= new.start_date
$overlapStmt = $pdo->prepare(
    "SELECT id, role, technology, start_date, end_date
     FROM job_timeline
     WHERE employee_id = ?
       AND id != ?
       AND start_date <= ?
       AND (end_date IS NULL OR end_date >= ?)
     LIMIT 1"
);
$overlapStmt->execute([$employeeId, $id, $endDateCheck, $startDate]);
$overlap = $overlapStmt->fetch();

if ($overlap) {
    $overlapLabel = ($overlap['technology'] ?: $overlap['role']) ?: 'another entry';
    $overlapEnd   = $overlap['end_date'] ?? 'present';
    sendError("Date overlap with existing entry \"$overlapLabel\" ($overlap[start_date] – $overlapEnd). Adjust the dates.");
}

// If marking as current, unmark previous current entries
if ($isCurrent) {
    $pdo->prepare('UPDATE job_timeline SET is_current = 0, end_date = CURDATE() WHERE employee_id = ? AND is_current = 1 AND id != ?')
        ->execute([$employeeId, $id]);
}

if ($id > 0) {
    $stmt = $pdo->prepare(
        'UPDATE job_timeline
         SET technology = ?, role = ?, company_name = ?, client = ?, vendor = ?,
             start_date = ?, end_date = ?, is_current = ?, notes = ?
         WHERE id = ? AND employee_id = ?'
    );
    $stmt->execute([$technology, $role, $company, $client, $vendor,
                    $startDate, $endDate, $isCurrent, $notes, $id, $employeeId]);

    sendSuccess('Timeline entry updated.', ['id' => $id]);
} else {
    $stmt = $pdo->prepare(
        'INSERT INTO job_timeline
         (employee_id, technology, role, company_name, client, vendor, start_date, end_date, is_current, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$employeeId, $technology, $role, $company, $client, $vendor,
                    $startDate, $endDate, $isCurrent, $notes]);

    sendSuccess('Timeline entry saved.', ['id' => (int)$pdo->lastInsertId()]);
}
