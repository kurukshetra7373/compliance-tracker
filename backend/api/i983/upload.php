<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$employeeId    = (int)($_POST['employee_id']     ?? 0);
$reason        = trim($_POST['reason']           ?? '');
$newExpiry     = trim($_POST['new_expiry_date']  ?? '');
$vspSigned     = trim($_POST['vsp_signed_date']  ?? '');
$notes         = trim($_POST['notes']            ?? '');

// initial_stem_opt is allowed during STEM application (Stage 1 and Stage 2)
// All other reasons require full STEM OPT approval
$validReasons = [
    'initial_stem_opt',
    'rate_change','location_change','client_change','hours_change',
    '6_month_review','12_month_review','18_month_review','24_month_review',
];

if ($employeeId <= 0)                               sendError('Valid employee ID required.');
if (!in_array($reason, $validReasons, true))        sendError('Invalid reason.');

if ($newExpiry !== '') {
    $d = DateTime::createFromFormat('Y-m-d', $newExpiry);
    if (!$d || $d->format('Y-m-d') !== $newExpiry) sendError('Invalid expiry date.');
}
if ($vspSigned !== '') {
    $v = DateTime::createFromFormat('Y-m-d', $vspSigned);
    if (!$v || $v->format('Y-m-d') !== $vspSigned) sendError('Invalid VSP signed date.');
}

$pdo = getDBConnection();

$empStmt = $pdo->prepare(
    "SELECT id, category, stem_application_status
     FROM employees WHERE id = ? AND status = 'active' LIMIT 1"
);
$empStmt->execute([$employeeId]);
$emp = $empStmt->fetch();
if (!$emp) sendError('Employee not found.', 404);

// Allow: full STEM OPT employees OR employees who have applied for STEM OPT (Stage 1)
$isStemOpt     = $emp['category'] === 'STEM_OPT';
$hasStemApp    = in_array($emp['stem_application_status'] ?? 'none', ['applied','approved'], true);
if (!$isStemOpt && !$hasStemApp) sendError('Employee must be in STEM OPT status or have a pending STEM OPT application.');

// Non-initial I-983 reasons require full STEM OPT approval
if ($reason !== 'initial_stem_opt' && !$isStemOpt) {
    sendError('Employee must be fully in STEM OPT status to upload this reason type.');
}

if (!isset($_FILES['i983_file']) || $_FILES['i983_file']['error'] === UPLOAD_ERR_NO_FILE)
    sendError('I-983 document file is required.');

$file = $_FILES['i983_file'];
if ($file['error'] !== UPLOAD_ERR_OK)  sendError('Upload error (code: ' . $file['error'] . ').');
if ($file['size'] > MAX_FILE_SIZE)     sendError('File exceeds 10 MB limit.');

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = $finfo->file($file['tmp_name']);
if (!in_array($mime, ALLOWED_MIME_TYPES, true)) sendError('Only PDF, JPG, PNG allowed.');

$ext     = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$newName = $employeeId . '_i983_' . time() . '_' . uniqid() . '.' . $ext;
if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $newName)) sendError('Could not save file.');

$filePath = UPLOAD_URL_PATH . $newName;
$fileName = $file['name'];

$verStmt = $pdo->prepare('SELECT COALESCE(MAX(version),0) FROM i983_documents WHERE employee_id = ?');
$verStmt->execute([$employeeId]);
$version = (int)$verStmt->fetchColumn() + 1;

$pdo->beginTransaction();
try {
    $pdo->prepare(
        "INSERT INTO i983_documents
           (employee_id, file_path, file_name, mime_type, reason, new_expiry_date, vsp_signed_date, notes, version)
         VALUES (?,?,?,?,?,?,?,?,?)"
    )->execute([
        $employeeId, $filePath, $fileName, $mime,
        $reason, $newExpiry ?: null, $vspSigned ?: null,
        $notes ?: null, $version,
    ]);

    if ($newExpiry !== '') {
        $pdo->prepare("UPDATE employees SET ead_expiry_date = ? WHERE id = ?")
            ->execute([$newExpiry, $employeeId]);
    }

    $pdo->commit();
} catch (Exception $e) {
    $pdo->rollBack();
    sendError('Upload failed. Please try again.', 500);
}

sendSuccess('I-983 uploaded successfully.', ['version' => $version]);
