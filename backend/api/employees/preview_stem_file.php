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

$employeeId = (int)($_GET['employee_id'] ?? 0);
if ($employeeId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Employee ID required.']);
    exit;
}

$pdo  = getDBConnection();
$stmt = $pdo->prepare("SELECT stem_file_path, stem_file_name, stem_mime_type FROM employees WHERE id = ? LIMIT 1");
$stmt->execute([$employeeId]);
$emp  = $stmt->fetch();

if (!$emp || empty($emp['stem_file_path'])) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'No STEM document on file.']);
    exit;
}

$fileName = basename($emp['stem_file_path']);
$filePath = rtrim(UPLOAD_DIR, '/') . '/' . $fileName;

if (!file_exists($filePath)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'File missing from server.']);
    exit;
}

$mime = $emp['stem_mime_type'] ?? mime_content_type($filePath) ?? 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . basename($emp['stem_file_name']) . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');

readfile($filePath);
exit;
