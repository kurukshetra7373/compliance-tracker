<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) sendError('Valid employee ID required.');

$pdo  = getDBConnection();
$stmt = $pdo->prepare("SELECT * FROM employees WHERE id = ? AND status = 'active' LIMIT 1");
$stmt->execute([$id]);
$employee = $stmt->fetch();
if (!$employee) sendError('Employee not found.', 404);

// All document records (all versions) ordered by type then newest first
$docStmt = $pdo->prepare(
    'SELECT * FROM employee_documents
     WHERE employee_id = ?
     ORDER BY document_type, is_current DESC, created_at DESC'
);
$docStmt->execute([$id]);
$allDocs = $docStmt->fetchAll();

// Group into current + history per type
$today    = new DateTime();
$grouped  = [];

foreach ($allDocs as $doc) {
    $type = $doc['document_type'];
    if (!isset($grouped[$type])) {
        $grouped[$type] = ['current' => null, 'history' => []];
    }

    // Enrich with expiry status
    $doc = enrichDocExpiry($doc, $today);

    if ((int)$doc['is_current'] === 1 && $grouped[$type]['current'] === null) {
        $grouped[$type]['current'] = $doc;
    } else {
        $grouped[$type]['history'][] = $doc;
    }
}

$employee['documents'] = $grouped;

// For display/alerts: if there is a current EAD card document with an expiry date,
// use that as the effective EAD expiry (keeps employees.ead_expiry_date as OPT record)
if (!empty($grouped['ead_card']['current']['expiry_date'])) {
    $employee['ead_expiry_date'] = $grouped['ead_card']['current']['expiry_date'];
}

sendSuccess('Employee fetched.', ['employee' => $employee]);

// ── Helper ────────────────────────────────────────────────────────────────────
function enrichDocExpiry(array $doc, DateTime $today): array {
    // Docs without meaningful expiry
    $noExpiry = ['ssn_card','i20_certificate','i94','company_joining'];
    if (in_array($doc['document_type'], $noExpiry, true) || empty($doc['expiry_date'])) {
        $doc['days_until_expiry'] = null;
        $doc['expiry_status']     = 'no_expiry';
        return $doc;
    }
    $exp  = new DateTime($doc['expiry_date']);
    $diff = (int)$today->diff($exp)->days * ($exp >= $today ? 1 : -1);
    $doc['days_until_expiry'] = $diff;
    if ($diff < 0)       $doc['expiry_status'] = 'expired';
    elseif ($diff <= 30) $doc['expiry_status'] = 'critical';
    elseif ($diff <= 60) $doc['expiry_status'] = 'warning';
    elseif ($diff <= 90) $doc['expiry_status'] = 'notice';
    else                 $doc['expiry_status'] = 'valid';
    return $doc;
}
