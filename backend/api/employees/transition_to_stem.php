<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$employeeId   = (int)($_POST['employee_id']    ?? 0);
$newEadExpiry = trim($_POST['new_ead_expiry']  ?? '');
$notes        = trim($_POST['notes']           ?? '');

if ($employeeId <= 0) sendError('Valid employee ID required.');

$pdo = getDBConnection();

// Verify employee is currently OPT
$empStmt = $pdo->prepare("SELECT id, category FROM employees WHERE id = ? AND status = 'active' LIMIT 1");
$empStmt->execute([$employeeId]);
$emp = $empStmt->fetch();
if (!$emp)                       sendError('Employee not found.', 404);
if ($emp['category'] !== 'OPT') sendError('Employee must be in OPT status to transition to STEM OPT.');

// I-983 is mandatory
if (!isset($_FILES['i983_file']) || $_FILES['i983_file']['error'] === UPLOAD_ERR_NO_FILE)
    sendError('I-983 document is required for STEM OPT transition.');

$file = $_FILES['i983_file'];
if ($file['error'] !== UPLOAD_ERR_OK)  sendError('I-983 upload error (code: ' . $file['error'] . ').');
if ($file['size'] > MAX_FILE_SIZE)     sendError('File exceeds 10 MB limit.');

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = $finfo->file($file['tmp_name']);
if (!in_array($mime, ALLOWED_MIME_TYPES, true)) sendError('Only PDF, JPG, PNG allowed.');

$ext        = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$i983Name   = $employeeId . '_i983_' . time() . '_' . uniqid() . '.' . $ext;
if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $i983Name)) sendError('Could not save I-983 file.');
$i983Path     = UPLOAD_URL_PATH . $i983Name;
$i983FileName = $file['name'];

// Optional offer letter
$offerPath = $offerFileName = null;
if (isset($_FILES['offer_letter']) && $_FILES['offer_letter']['error'] === UPLOAD_ERR_OK) {
    $ol = $_FILES['offer_letter'];
    if ($ol['size'] > MAX_FILE_SIZE) sendError('Offer letter exceeds 10 MB limit.');
    $olMime = $finfo->file($ol['tmp_name']);
    if (!in_array($olMime, ALLOWED_MIME_TYPES, true)) sendError('Only PDF, JPG, PNG allowed for offer letter.');
    $olExt      = strtolower(pathinfo($ol['name'], PATHINFO_EXTENSION));
    $olName     = $employeeId . '_stem_offer_' . time() . '_' . uniqid() . '.' . $olExt;
    if (!move_uploaded_file($ol['tmp_name'], UPLOAD_DIR . $olName)) sendError('Could not save offer letter.');
    $offerPath     = UPLOAD_URL_PATH . $olName;
    $offerFileName = $ol['name'];
}

// Validate new EAD expiry if provided
if ($newEadExpiry !== '') {
    $d = DateTime::createFromFormat('Y-m-d', $newEadExpiry);
    if (!$d || $d->format('Y-m-d') !== $newEadExpiry) sendError('Invalid EAD expiry date.');
}

$pdo->beginTransaction();
try {
    // Get I-983 version for this employee
    $verStmt = $pdo->prepare('SELECT COALESCE(MAX(version),0) FROM i983_documents WHERE employee_id = ?');
    $verStmt->execute([$employeeId]);
    $i983Version = (int)$verStmt->fetchColumn() + 1;

    // Save I-983 record
    $pdo->prepare(
        "INSERT INTO i983_documents
           (employee_id, file_path, file_name, mime_type, reason,
            new_expiry_date, offer_letter_path, offer_letter_name, notes, version)
         VALUES (?,?,?,?,'initial_stem_opt',?,?,?,?,?)"
    )->execute([
        $employeeId, $i983Path, $i983FileName, $mime,
        $newEadExpiry ?: null,
        $offerPath, $offerFileName,
        $notes ?: null,
        $i983Version,
    ]);

    // Close current OPT visa history record
    $pdo->prepare(
        "UPDATE visa_status_history
         SET end_date = CURDATE(), transitioned_to = 'STEM_OPT'
         WHERE employee_id = ? AND category = 'OPT' AND end_date IS NULL"
    )->execute([$employeeId]);

    // If no OPT history record existed yet, insert a closed one
    $pdo->prepare(
        "INSERT INTO visa_status_history (employee_id, category, start_date, end_date, transitioned_to, notes)
         SELECT ?, 'OPT', created_at, CURDATE(), 'STEM_OPT', 'Retroactively recorded at STEM OPT transition'
         FROM employees WHERE id = ?
         AND NOT EXISTS (
           SELECT 1 FROM visa_status_history
           WHERE employee_id = ? AND category = 'OPT'
         )"
    )->execute([$employeeId, $employeeId, $employeeId]);

    // Open STEM_OPT history record
    $pdo->prepare(
        "INSERT INTO visa_status_history (employee_id, category, start_date, notes)
         VALUES (?, 'STEM_OPT', CURDATE(), ?)"
    )->execute([$employeeId, $notes ?: 'Transitioned from OPT']);

    // Update employee category + EAD expiry
    if ($newEadExpiry !== '') {
        $pdo->prepare("UPDATE employees SET category = 'STEM_OPT', ead_expiry_date = ? WHERE id = ?")
            ->execute([$newEadExpiry, $employeeId]);
    } else {
        $pdo->prepare("UPDATE employees SET category = 'STEM_OPT' WHERE id = ?")
            ->execute([$employeeId]);
    }

    $pdo->commit();
} catch (Exception $e) {
    $pdo->rollBack();
    sendError('Transition failed. Please try again.', 500);
}

sendSuccess('Employee successfully transitioned to STEM OPT.');
