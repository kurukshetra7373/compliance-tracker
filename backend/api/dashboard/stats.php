<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

$pdo = getDBConnection();

// ── Employee counts ───────────────────────────────────────────────────────────
$empRow = $pdo->query("
    SELECT
        COUNT(*)                                    AS total,
        SUM(category = 'OPT')                       AS opt,
        SUM(category = 'STEM_OPT')                  AS stem_opt,
        SUM(category = 'CPT')                       AS cpt
    FROM employees
    WHERE status = 'active'
")->fetch();

// ── Document stats (mirror alerts/list.php logic) ─────────────────────────────
// Only current records, skip N/A, skip non-expiry types for expiry checks
$missing = (int)$pdo->query("
    SELECT COUNT(*) FROM employee_documents ed
    JOIN employees e ON e.id = ed.employee_id
    WHERE e.status = 'active'
      AND ed.is_current = 1
      AND ed.status = 'pending'
      AND ed.is_not_applicable = 0
")->fetchColumn();

$expiring = (int)$pdo->query("
    SELECT COUNT(*) FROM employee_documents ed
    JOIN employees e ON e.id = ed.employee_id
    WHERE e.status = 'active'
      AND ed.is_current = 1
      AND ed.is_not_applicable = 0
      AND ed.status = 'uploaded'
      AND ed.document_type NOT IN ('ssn_card','i20_certificate','i94','company_joining')
      AND ed.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
")->fetchColumn();

$expired = (int)$pdo->query("
    SELECT COUNT(*) FROM employee_documents ed
    JOIN employees e ON e.id = ed.employee_id
    WHERE e.status = 'active'
      AND ed.is_current = 1
      AND ed.is_not_applicable = 0
      AND ed.document_type NOT IN ('ssn_card','i20_certificate','i94','company_joining')
      AND ed.expiry_date < CURDATE()
")->fetchColumn();

// ── Audit readiness (mirror audit/list.php logic) ─────────────────────────────
// ready   = no missing, no expired
// pending = no missing/expired but has expiring-soon or missing expiry date
// critical = has missing or expired docs
$auditRow = $pdo->query("
    SELECT
        COUNT(*)                                                                        AS total,
        SUM(missing_docs = 0 AND expired_docs = 0 AND expiring_docs = 0 AND missing_expiry = 0) AS ready
    FROM (
        SELECT
            e.id,
            SUM(ed.status = 'pending' AND ed.is_not_applicable = 0)                    AS missing_docs,
            SUM(
                ed.expiry_date < CURDATE()
                AND ed.document_type NOT IN ('ssn_card','i20_certificate','i94','company_joining')
                AND ed.is_not_applicable = 0
            )                                                                           AS expired_docs,
            SUM(
                ed.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                AND ed.document_type NOT IN ('ssn_card','i20_certificate','i94','company_joining')
                AND ed.is_not_applicable = 0
            )                                                                           AS expiring_docs,
            SUM(
                ed.expiry_date IS NULL
                AND ed.document_type NOT IN ('ssn_card','i20_certificate','i94','company_joining')
                AND ed.status = 'uploaded'
                AND ed.is_not_applicable = 0
            )                                                                           AS missing_expiry
        FROM employees e
        LEFT JOIN employee_documents ed
               ON ed.employee_id = e.id AND ed.is_current = 1
        WHERE e.status = 'active'
        GROUP BY e.id
    ) stats
")->fetch();

$auditTotal = (int)$auditRow['total'];
$auditReady = (int)$auditRow['ready'];

sendSuccess('Dashboard stats fetched.', [
    'employees' => [
        'total'    => (int)$empRow['total'],
        'opt'      => (int)$empRow['opt'],
        'stem_opt' => (int)$empRow['stem_opt'],
        'cpt'      => (int)$empRow['cpt'],
    ],
    'documents' => [
        'missing'      => $missing,
        'expiring_soon'=> $expiring,
        'expired'      => $expired,
    ],
    'audit' => [
        'total'      => $auditTotal,
        'ready'      => $auditReady,
        'not_ready'  => $auditTotal - $auditReady,
        'percentage' => $auditTotal > 0 ? round(($auditReady / $auditTotal) * 100) : 0,
    ],
]);
