<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

$employeeId = (int)($_GET['employee_id'] ?? 0);
if ($employeeId <= 0) sendError('Valid employee ID required.');

$pdo = getDBConnection();

// ── 1. Fetch employee context (always needed, even when history is empty) ─────
$empStmt = $pdo->prepare(
    "SELECT e.category, e.stem_application_status,
            e.stem_start_date, e.stem_expiry_date,
            e.ead_expiry_date, e.created_at,
            ed.expiry_date AS company_joining_date
     FROM employees e
     LEFT JOIN employee_documents ed
       ON ed.employee_id = e.id
      AND ed.document_type = 'company_joining'
      AND ed.is_current = 1
      AND ed.status = 'uploaded'
     WHERE e.id = ? LIMIT 1"
);
$empStmt->execute([$employeeId]);
$emp = $empStmt->fetch();
if (!$emp) sendError('Employee not found.', 404);

// ── 2. Fetch raw visa history rows ────────────────────────────────────────────
$stmt = $pdo->prepare(
    "SELECT * FROM visa_status_history
     WHERE employee_id = ?
     ORDER BY start_date ASC, id ASC"
);
$stmt->execute([$employeeId]);
$rows = $stmt->fetchAll();

$today  = new DateTime();
$result = [];

$hasOpt     = false;
$hasStemOpt = false;
$firstStemStart = null;  // earliest STEM_OPT start in DB

foreach ($rows as $row) {
    // Skip STEM_OPT entries while the application is still pending (not yet USCIS-approved)
    if ($row['category'] === 'STEM_OPT' && $emp['stem_application_status'] === 'applied') {
        continue;
    }

    if ($row['category'] === 'OPT')      $hasOpt = true;
    if ($row['category'] === 'STEM_OPT') {
        $hasStemOpt = true;
        if ($firstStemStart === null) $firstStemStart = $row['start_date'];
    }

    // OPT: use company joining date as the displayed start
    if ($row['category'] === 'OPT' && !empty($emp['company_joining_date'])) {
        $row['start_date'] = $emp['company_joining_date'];
    }

    $start = new DateTime($row['start_date']);

    if ($row['end_date']) {
        $end = new DateTime($row['end_date']);
        $row['days']       = (int)$start->diff($end)->days;
        $row['is_current'] = false;
    } else {
        $expiryStr = null;
        if ($row['category'] === 'OPT') {
            $expiryStr = $emp['ead_expiry_date'] ?? null;
        } elseif ($row['category'] === 'STEM_OPT') {
            $expiryStr = $emp['stem_expiry_date'] ?? null;
        }

        if ($expiryStr) {
            $end = new DateTime($expiryStr);
            $row['days']        = (int)$start->diff($end)->days;
            $row['expiry_date'] = $expiryStr;
        } else {
            $row['days'] = (int)$start->diff($today)->days;
        }
        $row['is_current'] = true;
    }

    $result[] = $row;
}

// ── 3. Synthesize missing OPT row ─────────────────────────────────────────────
// Needed when: employee is OPT or STEM_OPT but no OPT row exists in history
if (!$hasOpt && in_array($emp['category'], ['OPT', 'STEM_OPT'], true)) {
    // Best start date: company joining date → ead_expiry - 12 months → created_at
    $optStart = $emp['company_joining_date'] ?? null;
    if (!$optStart && !empty($emp['ead_expiry_date'])) {
        $d = new DateTime($emp['ead_expiry_date']);
        $d->modify('-12 months');
        $optStart = $d->format('Y-m-d');
    }
    if (!$optStart && !empty($emp['created_at'])) {
        $optStart = date('Y-m-d', strtotime($emp['created_at']));
    }

    if ($optStart) {
        // End of OPT: when STEM started (from DB row or employees.stem_start_date)
        $optEnd = $firstStemStart ?? $emp['stem_start_date'] ?? null;

        $synOpt = [
            'id'             => null,
            'employee_id'    => $employeeId,
            'category'       => 'OPT',
            'start_date'     => $optStart,
            'end_date'       => $optEnd,
            'notes'          => null,
            'transitioned_to'=> $hasStemOpt ? 'STEM_OPT' : null,
            'is_synthetic'   => true,
        ];

        $start = new DateTime($optStart);
        if ($optEnd) {
            $end = new DateTime($optEnd);
            $synOpt['days']       = (int)$start->diff($end)->days;
            $synOpt['is_current'] = false;
        } else {
            $expiryStr = $emp['ead_expiry_date'] ?? null;
            if ($expiryStr) {
                $end = new DateTime($expiryStr);
                $synOpt['days']        = (int)$start->diff($end)->days;
                $synOpt['expiry_date'] = $expiryStr;
            } else {
                $synOpt['days'] = (int)$start->diff($today)->days;
            }
            $synOpt['is_current'] = true;
        }

        // OPT always comes first
        array_unshift($result, $synOpt);
    }
}

// ── 4. Synthesize missing STEM_OPT row ────────────────────────────────────────
// Needed when: employee is approved STEM_OPT but DB has no STEM_OPT row
if (!$hasStemOpt
    && $emp['category'] === 'STEM_OPT'
    && $emp['stem_application_status'] === 'approved'
    && !empty($emp['stem_start_date'])
) {
    $stemStart = $emp['stem_start_date'];
    $synStem = [
        'id'             => null,
        'employee_id'    => $employeeId,
        'category'       => 'STEM_OPT',
        'start_date'     => $stemStart,
        'end_date'       => null,
        'notes'          => null,
        'transitioned_to'=> null,
        'is_current'     => true,
        'is_synthetic'   => true,
    ];

    $start     = new DateTime($stemStart);
    $expiryStr = $emp['stem_expiry_date'] ?? null;
    if ($expiryStr) {
        $end = new DateTime($expiryStr);
        $synStem['days']        = (int)$start->diff($end)->days;
        $synStem['expiry_date'] = $expiryStr;
    } else {
        $synStem['days'] = (int)$start->diff($today)->days;
    }

    $result[] = $synStem;
}

// Keep OPT before STEM_OPT
usort($result, function($a, $b) {
    return strcmp($a['start_date'] ?? '', $b['start_date'] ?? '');
});

sendSuccess('Visa history fetched.', ['history' => $result]);
