<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$id    = (int)($input['id'] ?? 0);

if ($id <= 0) sendError('Valid project ID required.');

$pdo = getDBConnection();

// Fetch the project to get its training context and current number
$stmt = $pdo->prepare('SELECT id, employee_training_id, project_number FROM training_projects WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$project = $stmt->fetch();
if (!$project) sendError('Project not found.', 404);

$employeeTrainingId = (int)$project['employee_training_id'];
$deletedNumber      = (int)$project['project_number'];

// Delete the project
$pdo->prepare('DELETE FROM training_projects WHERE id = ?')->execute([$id]);

// Renumber remaining projects that had a higher project_number so numbering stays sequential
// e.g. if project 2 of 3 was deleted, project 3 becomes project 2
$renumberStmt = $pdo->prepare(
    'UPDATE training_projects
     SET project_number = project_number - 1
     WHERE employee_training_id = ? AND project_number > ?'
);
$renumberStmt->execute([$employeeTrainingId, $deletedNumber]);

sendSuccess('Project deleted and remaining projects renumbered.');
