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

$docId    = (int)($_GET['id']   ?? 0);
$fileType = trim($_GET['type']  ?? 'i983'); // i983 or offer_letter

if ($docId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Document ID required.']);
    exit;
}

$pdo  = getDBConnection();
$stmt = $pdo->prepare('SELECT * FROM i983_documents WHERE id = ? LIMIT 1');
$stmt->execute([$docId]);
$doc  = $stmt->fetch();

if (!$doc) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Record not found.']);
    exit;
}

if ($fileType === 'offer_letter') {
    $storedPath = $doc['offer_letter_path'] ?? '';
    $displayName = $doc['offer_letter_name'] ?? 'offer_letter';
} else {
    $storedPath  = $doc['file_path'];
    $displayName = $doc['file_name'];
}

if (empty($storedPath)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'File not found.']);
    exit;
}

$fileName = basename($storedPath);
$filePath = rtrim(UPLOAD_DIR, '/') . '/' . $fileName;

if (!file_exists($filePath)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'File missing from server.']);
    exit;
}

$mime = $doc['mime_type'] ?? mime_content_type($filePath) ?? 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . basename($displayName) . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');

readfile($filePath);
exit;
