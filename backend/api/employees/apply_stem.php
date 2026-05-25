<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$input      = json_decode(file_get_contents('php://input'), true) ?? [];
$employeeId = (int)($input['employee_id'] ?? 0);
$notes      = trim($input['notes'] ?? '');

if ($employeeId <= 0) sendError('Valid employee ID required.');

$pdo = getDBConnection();

$stmt = $pdo->prepare(
    "SELECT id, category, stem_application_status
     FROM employees WHERE id = ? AND status = 'active' LIMIT 1"
);
$stmt->execute([$employeeId]);
$emp = $stmt->fetch();

if (!$emp) sendError('Employee not found.', 404);
if ($emp['category'] !== 'OPT') sendError('Only OPT employees can apply for STEM OPT.');
if ($emp['stem_application_status'] !== 'none') sendError('STEM OPT application is already in progress.');

$pdo->beginTransaction();
try {
    $pdo->prepare("UPDATE employees SET stem_application_status = 'applied' WHERE id = ?")
        ->execute([$employeeId]);

    $pdo->commit();
} catch (Exception $e) {
    $pdo->rollBack();
    sendError('Failed to submit STEM OPT application.', 500);
}

sendSuccess('STEM OPT application submitted successfully.');
