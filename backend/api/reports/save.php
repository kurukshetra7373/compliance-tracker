<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$employeeId    = (int)($_POST['employee_id']    ?? 0);
$reportYear    = (int)($_POST['report_year']    ?? 0);
$reportMonth   = (int)($_POST['report_month']   ?? 0);

if ($employeeId <= 0)               sendError('Valid employee_id required.');
if ($reportYear < 2000)             sendError('Valid report_year required.');
if ($reportMonth < 1 || $reportMonth > 12) sendError('Valid report_month required (1-12).');

$role           = trim($_POST['role']           ?? '');
$client         = trim($_POST['client']         ?? '');
$technology     = trim($_POST['technology']     ?? '');
$vendor         = trim($_POST['vendor']         ?? '');
$description    = trim($_POST['description']    ?? '');
$tools          = trim($_POST['tools']          ?? '');
$i983Change     = isset($_POST['i983_change'])  ? (int)(bool)$_POST['i983_change']   : 0;
$issues         = trim($_POST['issues']         ?? '');
$supervisorCall = isset($_POST['supervisor_call']) ? (int)(bool)$_POST['supervisor_call'] : 0;

$pdo = getDBConnection();

// Verify employee exists
$chk = $pdo->prepare("SELECT id FROM employees WHERE id = ? LIMIT 1");
$chk->execute([$employeeId]);
if (!$chk->fetch()) sendError('Employee not found.', 404);

// Handle file upload
$filePath = null;
$fileName = null;
$mimeType = null;

if (!empty($_FILES['report_file']['name'])) {
    $file     = $_FILES['report_file'];
    $origName = basename($file['name']);
    $mime     = mime_content_type($file['tmp_name']);
    $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    if ($file['size'] > MAX_FILE_SIZE) sendError('File exceeds 10 MB limit.');
    if (!in_array($mime, ALLOWED_MIME_TYPES, true)) sendError('Invalid file type.');
    if (!in_array($ext, ALLOWED_EXTENSIONS, true)) sendError('Invalid file extension.');

    $safeName = 'report_' . $employeeId . '_' . $reportYear . '_' . $reportMonth . '_' . time() . '.' . $ext;
    $destPath = rtrim(UPLOAD_DIR, '/') . '/' . $safeName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) sendError('File upload failed.');

    $filePath = UPLOAD_URL_PATH . $safeName;
    $fileName = $origName;
    $mimeType = $mime;
}

// Upsert report
$existing = $pdo->prepare(
    'SELECT id, file_path FROM monthly_reports WHERE employee_id = ? AND report_year = ? AND report_month = ? LIMIT 1'
);
$existing->execute([$employeeId, $reportYear, $reportMonth]);
$existingRow = $existing->fetch();

if ($existingRow) {
    // Delete old file if replacing
    if ($filePath && !empty($existingRow['file_path'])) {
        $oldFile = rtrim(UPLOAD_DIR, '/') . '/' . basename($existingRow['file_path']);
        if (file_exists($oldFile)) @unlink($oldFile);
    }

    $keepFile  = $filePath ?? $existingRow['file_path'];
    $keepName  = $fileName ?? null;
    $keepMime  = $mimeType ?? null;

    // Keep existing file name/mime if not replaced
    if (!$filePath) {
        $oldDetail = $pdo->prepare('SELECT file_name, mime_type FROM monthly_reports WHERE id = ? LIMIT 1');
        $oldDetail->execute([$existingRow['id']]);
        $od = $oldDetail->fetch();
        $keepName = $od['file_name'] ?? null;
        $keepMime = $od['mime_type'] ?? null;
    }

    $stmt = $pdo->prepare(
        'UPDATE monthly_reports
         SET role = ?, client = ?, technology = ?, vendor = ?, description = ?,
             tools = ?, i983_change = ?, issues = ?, supervisor_call = ?,
             file_path = ?, file_name = ?, mime_type = ?
         WHERE id = ?'
    );
    $stmt->execute([$role, $client, $technology, $vendor, $description,
                    $tools, $i983Change, $issues, $supervisorCall,
                    $keepFile, $keepName, $keepMime,
                    $existingRow['id']]);

    sendSuccess('Report updated.', ['id' => $existingRow['id']]);
} else {
    $stmt = $pdo->prepare(
        'INSERT INTO monthly_reports
         (employee_id, report_year, report_month, role, client, technology, vendor,
          description, tools, i983_change, issues, supervisor_call, file_path, file_name, mime_type)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$employeeId, $reportYear, $reportMonth,
                    $role, $client, $technology, $vendor,
                    $description, $tools, $i983Change, $issues, $supervisorCall,
                    $filePath, $fileName, $mimeType]);

    sendSuccess('Report saved.', ['id' => (int)$pdo->lastInsertId()]);
}
