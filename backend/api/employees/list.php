<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

$pdo = getDBConnection();

$page     = max(1, (int)($_GET['page']     ?? 1));
$limit    = min(50, max(1, (int)($_GET['limit'] ?? 10)));
$offset   = ($page - 1) * $limit;
$search   = trim($_GET['search']   ?? '');
$category = trim($_GET['category'] ?? '');

// ── Sorting ───────────────────────────────────────────────────────────────────
$allowedSort = [
    'name'       => 'e.first_name',
    'email'      => 'e.email',
    'ead_expiry' => 'e.ead_expiry_date',
    'created_at' => 'e.created_at',
];
$sortBy    = $allowedSort[$_GET['sort'] ?? ''] ?? 'e.created_at';
$sortOrder = strtoupper($_GET['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

// ── Build WHERE clause ────────────────────────────────────────────────────────
$conditions = ["e.status = 'active'"];
$params     = [];

if ($search !== '') {
    $like = '%' . $search . '%';
    $conditions[] = '(e.first_name LIKE ? OR e.last_name LIKE ? OR e.email LIKE ? OR e.phone LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}

if (in_array($category, ['OPT', 'STEM_OPT', 'CPT'], true)) {
    $conditions[] = 'e.category = ?';
    $params[]     = $category;
}

$where = 'WHERE ' . implode(' AND ', $conditions);

// ── Count total ───────────────────────────────────────────────────────────────
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM employees e $where");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();

// ── Fetch employees with document stats ──────────────────────────────────────
$sql = "
    SELECT
        e.*,
        COUNT(ed.id)                                                          AS total_docs,
        SUM(ed.status = 'uploaded')                                           AS uploaded_docs,
        SUM(ed.expiry_date IS NOT NULL AND ed.expiry_date < CURDATE())        AS expired_docs,
        SUM(
            ed.expiry_date IS NOT NULL
            AND ed.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
        )                                                                     AS expiring_soon
    FROM employees e
    LEFT JOIN employee_documents ed ON ed.employee_id = e.id AND ed.is_current = 1
    $where
    GROUP BY e.id
    ORDER BY $sortBy $sortOrder
    LIMIT ? OFFSET ?
";

$listParams = array_merge($params, [$limit, $offset]);
$stmt       = $pdo->prepare($sql);
$stmt->execute($listParams);
$employees  = $stmt->fetchAll();

foreach ($employees as &$emp) {
    $emp['id']            = (int)$emp['id'];
    $emp['total_docs']    = (int)$emp['total_docs'];
    $emp['uploaded_docs'] = (int)$emp['uploaded_docs'];
    $emp['expired_docs']  = (int)$emp['expired_docs'];
    $emp['expiring_soon'] = (int)$emp['expiring_soon'];
    $emp['completion_pct'] = $emp['total_docs'] > 0
        ? round(($emp['uploaded_docs'] / $emp['total_docs']) * 100)
        : 0;
}
unset($emp);

sendSuccess('Employees fetched.', [
    'employees'  => $employees,
    'pagination' => [
        'current_page' => $page,
        'per_page'     => $limit,
        'total'        => $total,
        'total_pages'  => (int)ceil($total / $limit),
    ],
]);
