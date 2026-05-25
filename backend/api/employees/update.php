<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$input = json_decode(file_get_contents('php://input'), true) ?? [];

$id          = (int)($input['id']              ?? 0);
$firstName   = trim($input['first_name']       ?? '');
$lastName    = trim($input['last_name']        ?? '');
$dob         = trim($input['date_of_birth']    ?? '');
$email       = trim($input['email']            ?? '');
$countryCode = trim($input['country_code']     ?? '+1');
$phone       = trim($input['phone']            ?? '');
$address     = trim($input['current_address']  ?? '');
$category    = trim($input['category']         ?? '');
$uscisNumber = trim($input['uscis_number']     ?? '');
$eadExpiry   = trim($input['ead_expiry_date']  ?? '');

if ($id <= 0)      sendError('Valid employee ID required.');
if (empty($firstName)) sendError('First name is required.');
if (empty($lastName))  sendError('Last name is required.');
if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) sendError('Valid email required.');

if (!preg_match('/^\+\d{1,4}$/', $countryCode)) sendError('Valid country code required.');
$digitsOnly = preg_replace('/\D/', '', $phone);
if (strlen($digitsOnly) !== 10) sendError('Phone must be exactly 10 digits.');

if (!in_array($category, ['OPT','STEM_OPT','CPT'], true)) sendError('Invalid category.');
if (empty($uscisNumber)) sendError('USCIS number required.');

$dateObj = DateTime::createFromFormat('Y-m-d', $eadExpiry);
if (!$dateObj || $dateObj->format('Y-m-d') !== $eadExpiry) sendError('Invalid EAD expiry date.');

if ($dob !== '') {
    $dobObj = DateTime::createFromFormat('Y-m-d', $dob);
    if (!$dobObj || $dobObj->format('Y-m-d') !== $dob) sendError('Invalid date of birth.');
}

$pdo = getDBConnection();
$chk = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND status = 'active' LIMIT 1");
$chk->execute([$id]);
if (!$chk->fetch()) sendError('Employee not found.', 404);

$dup = $pdo->prepare('SELECT id FROM employees WHERE email = ? AND id != ? LIMIT 1');
$dup->execute([$email, $id]);
if ($dup->fetch()) sendError('Another employee already uses this email.');

$pdo->prepare(
    'UPDATE employees
     SET first_name=?, last_name=?, date_of_birth=?, email=?, phone=?, country_code=?,
         current_address=?, category=?, uscis_number=?, ead_expiry_date=?
     WHERE id=?'
)->execute([
    $firstName, $lastName, $dob ?: null, $email,
    $digitsOnly, $countryCode, $address ?: null,
    $category, $uscisNumber, $eadExpiry, $id,
]);

sendSuccess('Employee updated successfully.');
