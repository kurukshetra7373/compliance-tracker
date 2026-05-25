<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$id    = (int)($input['id'] ?? 0);

if ($id <= 0) sendError('Valid employee ID required.');

$pdo = getDBConnection();

// Verify employee exists
$chk = $pdo->prepare("SELECT id FROM employees WHERE id = ? LIMIT 1");
$chk->execute([$id]);
if (!$chk->fetch()) sendError('Employee not found.', 404);

// Delete physical files for this employee
$fileSql = $pdo->prepare("SELECT file_path FROM employee_documents WHERE employee_id = ? AND file_path IS NOT NULL");
$fileSql->execute([$id]);
foreach ($fileSql->fetchAll() as $row) {
    $filePath = rtrim(UPLOAD_DIR, '/') . '/' . basename($row['file_path']);
    if (file_exists($filePath)) {
        @unlink($filePath);
    }
}

// Delete document records
$pdo->prepare("DELETE FROM employee_documents WHERE employee_id = ?")->execute([$id]);

// Delete the employee
$pdo->prepare("DELETE FROM employees WHERE id = ?")->execute([$id]);

sendSuccess('Employee deleted successfully.');
