<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

// Accept multipart/form-data (supports optional file attachment)
$employeeId = (int)($_POST['employee_id']      ?? 0);
$stemUscis  = trim($_POST['stem_uscis_number'] ?? '');
$stemEad    = trim($_POST['stem_ead_number']   ?? '');
$stemStart  = trim($_POST['stem_start_date']   ?? '');
$stemExpiry = trim($_POST['stem_expiry_date']  ?? '');
$stemNotes  = trim($_POST['stem_notes']        ?? '');

if ($employeeId <= 0) sendError('Valid employee ID required.');
if (empty($stemUscis))  sendError('STEM USCIS number is required.');
if (empty($stemEad))    sendError('STEM EAD card number is required.');
if (empty($stemStart))  sendError('STEM OPT start date is required.');
if (empty($stemExpiry)) sendError('STEM OPT expiry date is required.');

$sd = DateTime::createFromFormat('Y-m-d', $stemStart);
if (!$sd || $sd->format('Y-m-d') !== $stemStart) sendError('Invalid start date.');
$ed = DateTime::createFromFormat('Y-m-d', $stemExpiry);
if (!$ed || $ed->format('Y-m-d') !== $stemExpiry) sendError('Invalid expiry date.');
if ($ed <= $sd) sendError('Expiry date must be after start date.');

$pdo = getDBConnection();

$stmt = $pdo->prepare("SELECT id, category, stem_file_path FROM employees WHERE id = ? AND status = 'active' LIMIT 1");
$stmt->execute([$employeeId]);
$emp = $stmt->fetch();

if (!$emp)                           sendError('Employee not found.', 404);
if ($emp['category'] !== 'STEM_OPT') sendError('Employee must be in STEM OPT status.');

// ── Optional document file ────────────────────────────────────────────────────
$filePath = $fileName = $fileMime = null;
if (isset($_FILES['stem_document']) && $_FILES['stem_document']['error'] !== UPLOAD_ERR_NO_FILE) {
    $file = $_FILES['stem_document'];
    if ($file['error'] !== UPLOAD_ERR_OK)  sendError('File upload error (code: ' . $file['error'] . ').');
    if ($file['size'] > MAX_FILE_SIZE)     sendError('File exceeds 10 MB limit.');
    $finfo    = new finfo(FILEINFO_MIME_TYPE);
    $fileMime = $finfo->file($file['tmp_name']);
    if (!in_array($fileMime, ALLOWED_MIME_TYPES, true)) sendError('Only PDF, JPG, PNG allowed.');
    $ext      = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $newName  = $employeeId . '_stem_' . time() . '_' . uniqid() . '.' . $ext;
    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $newName)) sendError('Could not save file.');

    // Delete old stem file if replacing
    if (!empty($emp['stem_file_path'])) {
        $old = rtrim(UPLOAD_DIR, '/') . '/' . basename($emp['stem_file_path']);
        if (file_exists($old)) @unlink($old);
    }

    $filePath = UPLOAD_URL_PATH . $newName;
    $fileName = $file['name'];
}

$fileSet = $filePath ? ', stem_file_path = ?, stem_file_name = ?, stem_mime_type = ?' : '';
$params  = [$stemUscis, $stemEad, $stemStart, $stemExpiry, $stemNotes ?: null, $stemExpiry];
if ($filePath) array_push($params, $filePath, $fileName, $fileMime);
array_push($params, $employeeId);

$pdo->prepare(
    "UPDATE employees SET
       stem_uscis_number = ?,
       stem_ead_number   = ?,
       stem_start_date   = ?,
       stem_expiry_date  = ?,
       stem_notes        = ?,
       ead_expiry_date   = ?
       $fileSet
     WHERE id = ?"
)->execute($params);

sendSuccess('STEM OPT details updated successfully.');
