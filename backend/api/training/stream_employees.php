<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') sendError('Method not allowed.', 405);

$streamId = (int)($_GET['stream_id'] ?? 0);
if ($streamId <= 0) sendError('Valid stream_id required.');

$pdo = getDBConnection();

// Verify stream exists
$chk = $pdo->prepare('SELECT id FROM training_streams WHERE id = ? LIMIT 1');
$chk->execute([$streamId]);
if (!$chk->fetch()) sendError('Stream not found.', 404);

$stmt = $pdo->prepare(
    'SELECT e.id, e.first_name, e.last_name, e.email, e.category,
            et.start_date, et.status, et.supervisor_name
     FROM employee_training et
     JOIN employees e ON e.id = et.employee_id
     WHERE et.stream_id = ?
     ORDER BY e.last_name ASC, e.first_name ASC'
);
$stmt->execute([$streamId]);
$employees = $stmt->fetchAll();

sendSuccess('Stream employees fetched.', ['employees' => $employees]);
