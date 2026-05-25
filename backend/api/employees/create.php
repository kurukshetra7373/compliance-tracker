<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$input = json_decode(file_get_contents('php://input'), true) ?? [];

$firstName   = trim($input['first_name']     ?? '');
$lastName    = trim($input['last_name']      ?? '');
$dob         = trim($input['date_of_birth']  ?? '');
$email       = trim($input['email']          ?? '');
$countryCode = trim($input['country_code']   ?? '+1');
$phone       = trim($input['phone']          ?? '');
$address     = trim($input['current_address'] ?? '');
$category    = trim($input['category']       ?? '');
$uscisNumber = trim($input['uscis_number']   ?? '');
$eadExpiry   = trim($input['ead_expiry_date'] ?? '');

// ── Validation ────────────────────────────────────────────────────────────────
if (empty($firstName))  sendError('First name is required.');
if (empty($lastName))   sendError('Last name is required.');
if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) sendError('Valid email is required.');

// Country code: must start with +
if (empty($countryCode) || !preg_match('/^\+\d{1,4}$/', $countryCode)) {
    sendError('Valid country code is required (e.g. +1).');
}
// Phone: exactly 10 digits
$digitsOnly = preg_replace('/\D/', '', $phone);
if (strlen($digitsOnly) !== 10) sendError('Phone number must be exactly 10 digits.');

if (!in_array($category, ['OPT', 'STEM_OPT', 'CPT'], true)) sendError('Invalid category.');
if (empty($uscisNumber)) sendError('USCIS number is required.');
if (empty($eadExpiry))   sendError('EAD expiry date is required.');

$dateObj = DateTime::createFromFormat('Y-m-d', $eadExpiry);
if (!$dateObj || $dateObj->format('Y-m-d') !== $eadExpiry) sendError('Invalid EAD expiry date.');

// Optional DOB validation
if ($dob !== '') {
    $dobObj = DateTime::createFromFormat('Y-m-d', $dob);
    if (!$dobObj || $dobObj->format('Y-m-d') !== $dob) sendError('Invalid date of birth.');
}

$pdo  = getDBConnection();
$chk  = $pdo->prepare('SELECT id FROM employees WHERE email = ? LIMIT 1');
$chk->execute([$email]);
if ($chk->fetch()) sendError('An employee with this email already exists.');

$pdo->prepare(
    'INSERT INTO employees
       (first_name, last_name, date_of_birth, email, phone, country_code, current_address,
        category, uscis_number, ead_expiry_date)
     VALUES (?,?,?,?,?,?,?,?,?,?)'
)->execute([
    $firstName,
    $lastName,
    $dob ?: null,
    $email,
    $digitsOnly,           // store digits only
    $countryCode,
    $address ?: null,
    $category,
    $uscisNumber,
    $eadExpiry,
]);

$employeeId = (int)$pdo->lastInsertId();

// Initialise one pending slot per document type
$docTypes = ['driving_license','passport','ssn_card','visa_copy','i20_certificate','i94','company_joining','ead_card'];
$stmt     = $pdo->prepare(
    "INSERT INTO employee_documents (employee_id, document_type, status, is_current, version)
     VALUES (?, ?, 'pending', 1, 1)"
);
foreach ($docTypes as $type) {
    $stmt->execute([$employeeId, $type]);
}

// Seed visa status history
$pdo->prepare(
    "INSERT INTO visa_status_history (employee_id, category, start_date, notes)
     VALUES (?, ?, CURDATE(), 'Initial status at onboarding')"
)->execute([$employeeId, $category]);

sendSuccess('Employee created successfully.', ['employee_id' => $employeeId]);
