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
if (empty($stemStart))  sendError('STEM OPT start date is required.');
if (empty($stemExpiry)) sendError('STEM OPT expiry date is required.');

$sd = DateTime::createFromFormat('Y-m-d', $stemStart);
if (!$sd || $sd->format('Y-m-d') !== $stemStart) sendError('Invalid start date.');
$ed = DateTime::createFromFormat('Y-m-d', $stemExpiry);
if (!$ed || $ed->format('Y-m-d') !== $stemExpiry) sendError('Invalid expiry date.');
if ($ed <= $sd) sendError('Expiry date must be after start date.');

$pdo = getDBConnection();

$stmt = $pdo->prepare(
    "SELECT id, category, stem_application_status
     FROM employees WHERE id = ? AND status = 'active' LIMIT 1"
);
$stmt->execute([$employeeId]);
$emp = $stmt->fetch();

if (!$emp) sendError('Employee not found.', 404);
if ($emp['stem_application_status'] !== 'applied') sendError('Employee must have a pending STEM OPT application.');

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
    $filePath = UPLOAD_URL_PATH . $newName;
    $fileName = $file['name'];
}

$pdo->beginTransaction();
try {
    $fileSet = $filePath
        ? ', stem_file_path = ?, stem_file_name = ?, stem_mime_type = ?'
        : '';
    $params = [$stemUscis, $stemEad, $stemStart, $stemExpiry, $stemNotes ?: null, $stemExpiry];
    if ($filePath) array_push($params, $filePath, $fileName, $fileMime);
    array_push($params, $employeeId);

    $pdo->prepare(
        "UPDATE employees SET
           category                = 'STEM_OPT',
           stem_application_status = 'approved',
           stem_uscis_number       = ?,
           stem_ead_number         = ?,
           stem_start_date         = ?,
           stem_expiry_date        = ?,
           stem_notes              = ?,
           ead_expiry_date         = ?
           $fileSet
         WHERE id = ?"
    )->execute($params);

    // Close the open OPT visa history
    $pdo->prepare(
        "UPDATE visa_status_history
         SET end_date = ?, transitioned_to = 'STEM_OPT'
         WHERE employee_id = ? AND category = 'OPT' AND end_date IS NULL"
    )->execute([$stemStart, $employeeId]);

    // Insert STEM_OPT visa history record (only created on approval, not on application)
    $pdo->prepare(
        "INSERT INTO visa_status_history (employee_id, category, start_date, notes)
         VALUES (?, 'STEM_OPT', ?, ?)"
    )->execute([$employeeId, $stemStart, $stemNotes ?: 'Approved STEM OPT']);

    $pdo->commit();
} catch (Exception $e) {
    $pdo->rollBack();
    sendError('Failed to approve STEM OPT.', 500);
}

sendSuccess('STEM OPT approved successfully.');
