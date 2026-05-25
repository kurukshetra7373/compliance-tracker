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

// Use UPLOAD_DIR (absolute path from config) + just the filename from the stored path
// Stored path is like: uploads/5_passport_1716230000_abc.pdf
// UPLOAD_DIR is the absolute path to the uploads folder
$fileName = basename($doc['file_path']);
$filePath = rtrim(UPLOAD_DIR, '/') . '/' . $fileName;

if (!file_exists($filePath)) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'File missing from server.',
        'debug'   => $filePath  // remove this line in production
    ]);
    exit;
}

$mime     = $doc['mime_type'] ?? mime_content_type($filePath) ?? 'application/octet-stream';
$safeName = basename($doc['file_name'] ?? $fileName);

// inline = browser renders PDF/image instead of downloading
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $safeName . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');

readfile($filePath);
exit;
