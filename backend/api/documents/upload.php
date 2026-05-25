<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$employeeId      = (int)($_POST['employee_id']       ?? 0);
$documentType    = trim($_POST['document_type']       ?? '');
$docNumber       = trim($_POST['document_number']     ?? '');
$startDate       = trim($_POST['start_date']          ?? '');
$expiryDate      = trim($_POST['expiry_date']         ?? '');
$isNotApplicable = (int)($_POST['is_not_applicable']  ?? 0);

$validTypes    = ['driving_license','passport','ssn_card','visa_copy','i20_certificate','i94','company_joining','ead_card'];
$noExpiryTypes = ['ssn_card','i20_certificate','i94','company_joining'];

if ($employeeId <= 0)                               sendError('Valid employee ID required.');
if (!in_array($documentType, $validTypes, true))    sendError('Invalid document type.');

if (!in_array($documentType, $noExpiryTypes, true) && !$isNotApplicable && $expiryDate !== '') {
    $d = DateTime::createFromFormat('Y-m-d', $expiryDate);
    if (!$d || $d->format('Y-m-d') !== $expiryDate) sendError('Invalid expiry date. Use YYYY-MM-DD.');
}

if ($documentType === 'ead_card' && !$isNotApplicable) {
    if (empty($docNumber))  sendError('EAD Number is required.');
    if (empty($startDate))  sendError('EAD Start Date is required.');
    if (empty($expiryDate)) sendError('EAD Expiry Date is required.');
    $sd = DateTime::createFromFormat('Y-m-d', $startDate);
    if (!$sd || $sd->format('Y-m-d') !== $startDate) sendError('Invalid EAD start date.');
}

$pdo = getDBConnection();
$chk = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND status = 'active' LIMIT 1");
$chk->execute([$employeeId]);
if (!$chk->fetch()) sendError('Employee not found.', 404);

// ── Handle file upload ────────────────────────────────────────────────────────
$filePath = $fileName = $fileSize = $mimeType = null;

if (!$isNotApplicable && isset($_FILES['document_file'])
    && $_FILES['document_file']['error'] !== UPLOAD_ERR_NO_FILE) {

    $file = $_FILES['document_file'];
    if ($file['error'] !== UPLOAD_ERR_OK)  sendError('File upload error (code: ' . $file['error'] . ').');
    if ($file['size'] > MAX_FILE_SIZE)     sendError('File exceeds the 10 MB limit.');

    $finfo        = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = $finfo->file($file['tmp_name']);
    if (!in_array($detectedMime, ALLOWED_MIME_TYPES, true))
        sendError('Only PDF, JPG, and PNG files are allowed.');

    $ext     = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $newName = $employeeId . '_' . $documentType . '_' . time() . '_' . uniqid() . '.' . $ext;

    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $newName)) sendError('Could not save file.');

    $filePath = UPLOAD_URL_PATH . $newName;
    $fileName = $file['name'];
    $fileSize = $file['size'];
    $mimeType = $detectedMime;
}

// ── Get current version number ────────────────────────────────────────────────
$verStmt = $pdo->prepare(
    'SELECT COALESCE(MAX(version), 0) FROM employee_documents WHERE employee_id = ? AND document_type = ?'
);
$verStmt->execute([$employeeId, $documentType]);
$nextVersion = (int)$verStmt->fetchColumn() + 1;

// ── Mark existing current records as historical ───────────────────────────────
$pdo->prepare(
    'UPDATE employee_documents SET is_current = 0 WHERE employee_id = ? AND document_type = ? AND is_current = 1'
)->execute([$employeeId, $documentType]);

// ── Determine status ──────────────────────────────────────────────────────────
$status = 'pending';
if ($isNotApplicable)  $status = 'uploaded';
elseif ($filePath)     $status = 'uploaded';
elseif ($documentType === 'company_joining' && $expiryDate !== '') $status = 'uploaded';

// ── Insert new document record ────────────────────────────────────────────────
$pdo->prepare("
    INSERT INTO employee_documents
      (employee_id, document_type, document_number, start_date, expiry_date,
       file_path, file_name, file_size, mime_type,
       status, is_current, is_not_applicable, version)
    VALUES (?,?,?,?,?,?,?,?,?,?,1,?,?)
")->execute([
    $employeeId, $documentType,
    $docNumber  ?: null,
    $startDate  ?: null,
    $expiryDate ?: null,
    $filePath, $fileName, $fileSize, $mimeType,
    $status, $isNotApplicable, $nextVersion,
]);

$newId = (int)$pdo->lastInsertId();

// Save STEM USCIS number if provided (does not touch ead_expiry_date — kept as OPT record)
$stemUscis = trim($_POST['stem_uscis_number'] ?? '');
if ($stemUscis !== '' && $documentType === 'ead_card') {
    $pdo->prepare("UPDATE employees SET stem_uscis_number = ? WHERE id = ?")
        ->execute([$stemUscis, $employeeId]);
}

sendSuccess('Document saved successfully.', [
    'document_id' => $newId,
    'file_path'   => $filePath,
    'status'      => $status,
    'version'     => $nextVersion,
]);
