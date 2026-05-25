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

$reportId = (int)($_GET['id'] ?? 0);
if ($reportId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Report ID required.']);
    exit;
}

$pdo  = getDBConnection();
$stmt = $pdo->prepare('SELECT * FROM monthly_reports WHERE id = ? LIMIT 1');
$stmt->execute([$reportId]);
$report = $stmt->fetch();

if (!$report || empty($report['file_path'])) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'File not found.']);
    exit;
}

$fileName = basename($report['file_path']);
$filePath = rtrim(UPLOAD_DIR, '/') . '/' . $fileName;

if (!file_exists($filePath)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'File missing from server.']);
    exit;
}

$mime = $report['mime_type'] ?? mime_content_type($filePath) ?? 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . basename($report['file_name'] ?? $fileName) . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');

readfile($filePath);
exit;
