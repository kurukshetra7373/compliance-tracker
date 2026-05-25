<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed.', 405);

$employeeId = (int)($_GET['employee_id'] ?? 0);
if ($employeeId <= 0) sendError('Valid employee_id required.');

$pdo = getDBConnection();

// Verify employee exists
$chk = $pdo->prepare('SELECT id FROM employees WHERE id = ? LIMIT 1');
$chk->execute([$employeeId]);
if (!$chk->fetch()) sendError('Employee not found.', 404);

// Fetch training record joined with stream info
$stmt = $pdo->prepare(
    'SELECT et.id, et.employee_id, et.stream_id, et.start_date, et.status,
            et.supervisor_name, et.supervisor_email, et.notes,
            et.created_at, et.updated_at,
            ts.name AS stream_name, ts.description AS stream_description
     FROM employee_training et
     JOIN training_streams ts ON ts.id = et.stream_id
     WHERE et.employee_id = ?
     LIMIT 1'
);
$stmt->execute([$employeeId]);
$training = $stmt->fetch();

if (!$training) {
    sendSuccess('Training record fetched.', ['training' => null, 'projects' => []]);
}

// Fetch projects for this training record
$projStmt = $pdo->prepare(
    'SELECT id, employee_training_id, project_number, title, description,
            github_url, summary, completed_date, created_at, updated_at
     FROM training_projects
     WHERE employee_training_id = ?
     ORDER BY project_number ASC'
);
$projStmt->execute([$training['id']]);
$projects = $projStmt->fetchAll();

sendSuccess('Training record fetched.', ['training' => $training, 'projects' => $projects]);
