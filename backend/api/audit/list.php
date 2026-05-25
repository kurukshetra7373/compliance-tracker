<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

$pdo = getDBConnection();

// Only look at current (is_current=1) non-NA records for compliance checks
$sql = "
    SELECT
        e.id,
        e.first_name,
        e.last_name,
        e.email,
        e.category,
        e.uscis_number,
        e.ead_expiry_date,
        COUNT(ed.id)                                                         AS total_docs,
        SUM(ed.status = 'uploaded' OR ed.is_not_applicable = 1)             AS uploaded_docs,
        SUM(ed.status = 'pending'  AND ed.is_not_applicable = 0)            AS missing_docs,
        SUM(
            ed.expiry_date IS NULL
            AND ed.document_type NOT IN ('ssn_card','i20_certificate','i94','company_joining')
            AND ed.status = 'uploaded'
            AND ed.is_not_applicable = 0
        )                                                                    AS missing_expiry,
        SUM(
            ed.expiry_date < CURDATE()
            AND ed.document_type NOT IN ('ssn_card','i20_certificate','i94','company_joining')
            AND ed.is_not_applicable = 0
        )                                                                    AS expired_docs,
        SUM(
            ed.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
            AND ed.document_type NOT IN ('ssn_card','i20_certificate','i94','company_joining')
            AND ed.is_not_applicable = 0
        )                                                                    AS expiring_critical
    FROM employees e
    LEFT JOIN employee_documents ed
           ON ed.employee_id = e.id AND ed.is_current = 1
    WHERE e.status = 'active'
    GROUP BY e.id
    ORDER BY e.last_name, e.first_name
";

$employees = $pdo->query($sql)->fetchAll();

$list = [];
foreach ($employees as $emp) {
    $total    = (int)$emp['total_docs'];
    $uploaded = (int)$emp['uploaded_docs'];
    $missing  = (int)$emp['missing_docs'];
    $noExpiry = (int)$emp['missing_expiry'];
    $expired  = (int)$emp['expired_docs'];
    $critical = (int)$emp['expiring_critical'];

    $pct = $total > 0 ? round(($uploaded / $total) * 100) : 0;

    if ($missing > 0 || $expired > 0)      $status = 'critical';
    elseif ($critical > 0 || $noExpiry > 0) $status = 'pending';
    else                                     $status = 'ready';

    $list[] = [
        'id'                => (int)$emp['id'],
        'first_name'        => $emp['first_name'],
        'last_name'         => $emp['last_name'],
        'email'             => $emp['email'],
        'category'          => $emp['category'],
        'uscis_number'      => $emp['uscis_number'],
        'ead_expiry_date'   => $emp['ead_expiry_date'],
        'total_docs'        => $total,
        'uploaded_docs'     => $uploaded,
        'missing_docs'      => $missing,
        'missing_expiry'    => $noExpiry,
        'expired_docs'      => $expired,
        'expiring_critical' => $critical,
        'completion_pct'    => $pct,
        'status'            => $status,
    ];
}

$total   = count($list);
$ready   = count(array_filter($list, fn($e) => $e['status'] === 'ready'));
$pending = count(array_filter($list, fn($e) => $e['status'] === 'pending'));
$crit    = count(array_filter($list, fn($e) => $e['status'] === 'critical'));
$avgPct  = $total > 0
    ? round(array_sum(array_column($list, 'completion_pct')) / $total)
    : 0;

sendSuccess('Audit data fetched.', [
    'employees' => $list,
    'summary'   => [
        'total'          => $total,
        'ready'          => $ready,
        'pending'        => $pending,
        'critical'       => $crit,
        'avg_completion' => $avgPct,
    ],
]);
