<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

$employeeId = (int)($_GET['employee_id'] ?? 0);
if ($employeeId <= 0) sendError('Valid employee ID required.');

$pdo  = getDBConnection();
$stmt = $pdo->prepare(
    'SELECT * FROM employee_documents
     WHERE employee_id = ?
     ORDER BY document_type, is_current DESC, created_at DESC'
);
$stmt->execute([$employeeId]);
$rows = $stmt->fetchAll();

$noExpiryTypes = ['ssn_card', 'i20_certificate', 'i94', 'company_joining'];
$today         = new DateTime();
$grouped       = [];

foreach ($rows as $doc) {
    $type = $doc['document_type'];

    if (!in_array($type, $noExpiryTypes, true) && !empty($doc['expiry_date'])) {
        $exp  = new DateTime($doc['expiry_date']);
        $diff = (int)$today->diff($exp)->days * ($exp >= $today ? 1 : -1);
        $doc['days_until_expiry'] = $diff;
        if ($diff < 0)       $doc['expiry_status'] = 'expired';
        elseif ($diff <= 30) $doc['expiry_status'] = 'critical';
        elseif ($diff <= 60) $doc['expiry_status'] = 'warning';
        elseif ($diff <= 90) $doc['expiry_status'] = 'notice';
        else                 $doc['expiry_status'] = 'valid';
    } else {
        $doc['days_until_expiry'] = null;
        $doc['expiry_status']     = 'no_expiry';
    }

    if (!isset($grouped[$type])) {
        $grouped[$type] = ['current' => null, 'history' => []];
    }

    if ((int)$doc['is_current'] === 1 && $grouped[$type]['current'] === null) {
        $grouped[$type]['current'] = $doc;
    } else {
        $grouped[$type]['history'][] = $doc;
    }
}

$allTypes = ['driving_license','passport','ssn_card','visa_copy','i20_certificate','i94','company_joining','ead_card'];
foreach ($allTypes as $type) {
    if (!isset($grouped[$type])) {
        $grouped[$type] = ['current' => null, 'history' => []];
    }
}

sendSuccess('Documents fetched.', ['documents' => $grouped]);
