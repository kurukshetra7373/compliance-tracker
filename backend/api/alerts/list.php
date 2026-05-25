<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

// Document types that never trigger expiry alerts
define('NO_EXPIRY_ALERT_TYPES', ['ssn_card', 'i20_certificate', 'i94', 'company_joining']);

$pdo = getDBConnection();

// Only fetch CURRENT records (is_current=1) for alert processing
$sql = "
    SELECT
        e.id          AS employee_id,
        e.first_name,
        e.last_name,
        e.email,
        e.category,
        ed.id         AS document_id,
        ed.document_type,
        ed.document_number,
        ed.expiry_date,
        ed.status     AS doc_status,
        ed.is_not_applicable,
        DATEDIFF(ed.expiry_date, CURDATE()) AS days_until_expiry
    FROM employees e
    LEFT JOIN employee_documents ed
           ON ed.employee_id = e.id AND ed.is_current = 1
    WHERE e.status = 'active'
    ORDER BY e.last_name, e.first_name, ed.document_type
";

$rows = $pdo->query($sql)->fetchAll();

$buckets = [
    'expired'  => [],
    'critical' => [],
    'warning'  => [],
    'notice'   => [],
    'missing'  => [],
];
$summary = ['total_expired' => 0, 'total_expiring_soon' => 0, 'total_missing' => 0];

foreach ($rows as $row) {
    if (empty($row['document_type'])) continue;

    $item = [
        'employee_id'        => (int)$row['employee_id'],
        'employee_name'      => $row['first_name'] . ' ' . $row['last_name'],
        'email'              => $row['email'],
        'category'           => $row['category'],
        'document_id'        => (int)$row['document_id'],
        'document_type'      => $row['document_type'],
        'document_number'    => $row['document_number'],
        'expiry_date'        => $row['expiry_date'],
        'days_until_expiry'  => $row['days_until_expiry'] !== null ? (int)$row['days_until_expiry'] : null,
        'is_not_applicable'  => (int)$row['is_not_applicable'],
    ];

    // Skip N/A documents
    if ((int)$row['is_not_applicable'] === 1) continue;

    // Missing documents
    if ($row['doc_status'] === 'pending') {
        $buckets['missing'][] = $item;
        $summary['total_missing']++;
        continue;
    }

    // Skip types that should never show expiry alerts
    if (in_array($row['document_type'], NO_EXPIRY_ALERT_TYPES, true)) continue;
    if (empty($row['expiry_date'])) continue;

    $days = (int)$row['days_until_expiry'];
    if ($days < 0) {
        $buckets['expired'][]  = $item;
        $summary['total_expired']++;
    } elseif ($days <= 30) {
        $buckets['critical'][] = $item;
        $summary['total_expiring_soon']++;
    } elseif ($days <= 60) {
        $buckets['warning'][]  = $item;
        $summary['total_expiring_soon']++;
    } elseif ($days <= 90) {
        $buckets['notice'][]   = $item;
    }
}

// ── I-983 change alerts ───────────────────────────────────────────────────────
$i983Alerts = [];
try {
    // NOT EXISTS is cleaner and avoids LEFT JOIN duplication issues
    $i983Sql = "
        SELECT
            mr.id           AS report_id,
            mr.employee_id,
            mr.report_year,
            mr.report_month,
            mr.role,
            mr.client,
            mr.issues,
            mr.description,
            e.first_name,
            e.last_name,
            e.email,
            e.category
        FROM monthly_reports mr
        JOIN employees e ON e.id = mr.employee_id AND e.status = 'active'
        WHERE mr.i983_change = 1
          AND e.category = 'STEM_OPT'
          AND NOT EXISTS (
              SELECT 1 FROM i983_documents i
              WHERE i.employee_id = mr.employee_id
                AND i.reason != 'initial_stem_opt'
                AND DATE(i.created_at) >= CONCAT(mr.report_year, '-', LPAD(mr.report_month, 2, '0'), '-01')
          )
        ORDER BY e.last_name, e.first_name, mr.report_year DESC, mr.report_month DESC
    ";

    $i983Rows = $pdo->query($i983Sql)->fetchAll();

    foreach ($i983Rows as $row) {
        $i983Alerts[] = [
            'report_id'     => (int)$row['report_id'],
            'employee_id'   => (int)$row['employee_id'],
            'employee_name' => $row['first_name'] . ' ' . $row['last_name'],
            'email'         => $row['email'],
            'category'      => $row['category'],
            'report_year'   => (int)$row['report_year'],
            'report_month'  => (int)$row['report_month'],
            'role'          => $row['role']        ?? '',
            'client'        => $row['client']      ?? '',
            'issues'        => $row['issues']      ?? '',
            'description'   => $row['description'] ?? '',
        ];
    }
} catch (Exception $e) {
    // monthly_reports or i983_documents table may not exist yet (migration pending)
}

$buckets['i983_due'] = $i983Alerts;
$summary['total_i983_due'] = count($i983Alerts);

sendSuccess('Alerts fetched.', ['alerts' => $buckets, 'summary' => $summary]);
