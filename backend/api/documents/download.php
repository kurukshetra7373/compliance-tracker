<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

$token = getAuthToken();
if (!$token || !validateToken($token)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized.']);
    exit;
}

$docId = (int)($_GET['id'] ?? 0);
if ($docId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Document ID required.']);
    exit;
}

$pdo  = getDBConnection();
$stmt = $pdo->prepare('SELECT * FROM employee_documents WHERE id = ? LIMIT 1');
$stmt->execute([$docId]);
$doc  = $stmt->fetch();

if (!$doc || empty($doc['file_path'])) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'File record not found.']);
    exit;
}

$fileName = basename($doc['file_path']);
$filePath = rtrim(UPLOAD_DIR, '/') . '/' . $fileName;

if (!file_exists($filePath)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'File missing from server.']);
    exit;
}

$mime     = $doc['mime_type'] ?? mime_content_type($filePath) ?? 'application/octet-stream';
$safeName = basename($doc['file_name'] ?? $fileName);

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $safeName . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: no-store');

readfile($filePath);
exit;
