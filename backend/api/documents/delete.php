<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$docId = (int)($input['id'] ?? 0);

if ($docId <= 0) sendError('Valid document ID required.');

$pdo  = getDBConnection();
$stmt = $pdo->prepare('SELECT * FROM employee_documents WHERE id = ? LIMIT 1');
$stmt->execute([$docId]);
$doc  = $stmt->fetch();

if (!$doc) sendError('Document not found.', 404);

$employeeId = (int)$doc['employee_id'];
$docType    = $doc['document_type'];
$isCurrent  = (int)$doc['is_current'] === 1;

// Delete physical file if it exists
if (!empty($doc['file_path'])) {
    $filePath = rtrim(UPLOAD_DIR, '/') . '/' . basename($doc['file_path']);
    if (file_exists($filePath)) @unlink($filePath);
}

// Delete the DB record
$pdo->prepare('DELETE FROM employee_documents WHERE id = ?')->execute([$docId]);

// If we deleted the current record, promote the most recent history item
if ($isCurrent) {
    $prev = $pdo->prepare(
        'SELECT id FROM employee_documents
         WHERE employee_id = ? AND document_type = ? AND is_current = 0
         ORDER BY version DESC, created_at DESC LIMIT 1'
    );
    $prev->execute([$employeeId, $docType]);
    $prevRow = $prev->fetch();

    if ($prevRow) {
        $pdo->prepare('UPDATE employee_documents SET is_current = 1 WHERE id = ?')
            ->execute([$prevRow['id']]);
    } else {
        // No history left — re-insert a pending placeholder so the slot still shows
        $pdo->prepare(
            "INSERT INTO employee_documents (employee_id, document_type, status, is_current, version)
             VALUES (?, ?, 'pending', 1, 1)"
        )->execute([$employeeId, $docType]);
    }
}

sendSuccess('Document deleted successfully.');
