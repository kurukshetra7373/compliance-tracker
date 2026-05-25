<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

$pdo  = getDBConnection();
$stmt = $pdo->prepare(
    "SELECT e.id, e.first_name, e.last_name, e.email, e.category,
            et.id            AS training_id,
            et.stream_id,
            et.start_date    AS training_start,
            et.status        AS training_status,
            et.supervisor_name,
            ts.name          AS stream_name
     FROM employees e
     LEFT JOIN employee_training  et ON et.employee_id = e.id
     LEFT JOIN training_streams   ts ON ts.id = et.stream_id
     WHERE e.status = 'active'
     ORDER BY e.first_name ASC, e.last_name ASC"
);
$stmt->execute();
$rows = $stmt->fetchAll();

sendSuccess('Employees fetched.', ['employees' => $rows]);
