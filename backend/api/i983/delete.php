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
$stmt = $pdo->prepare('SELECT * FROM i983_documents WHERE id = ? LIMIT 1');
$stmt->execute([$docId]);
$doc  = $stmt->fetch();

if (!$doc) sendError('I-983 record not found.', 404);

// Delete I-983 file
if (!empty($doc['file_path'])) {
    $fp = rtrim(UPLOAD_DIR, '/') . '/' . basename($doc['file_path']);
    if (file_exists($fp)) @unlink($fp);
}

// Delete offer letter file if present
if (!empty($doc['offer_letter_path'])) {
    $op = rtrim(UPLOAD_DIR, '/') . '/' . basename($doc['offer_letter_path']);
    if (file_exists($op)) @unlink($op);
}

$pdo->prepare('DELETE FROM i983_documents WHERE id = ?')->execute([$docId]);

sendSuccess('I-983 record deleted successfully.');
