<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$input              = json_decode(file_get_contents('php://input'), true) ?? [];
$id                 = (int)($input['id']                   ?? 0);
$employeeTrainingId = (int)($input['employee_training_id'] ?? 0);
$projectNumber      = isset($input['project_number']) ? (int)$input['project_number'] : 0;
$title              = trim($input['title']          ?? '');
$description        = trim($input['description']    ?? '');
$githubUrl          = trim($input['github_url']     ?? '');
$summary            = trim($input['summary']        ?? '');
$completedDate      = trim($input['completed_date'] ?? '');

// ── Validation ────────────────────────────────────────────────────────────────
if ($employeeTrainingId <= 0) sendError('Valid employee_training_id required.');
if (empty($title))            sendError('Project title is required.');

if ($completedDate !== '') {
    $dateObj = DateTime::createFromFormat('Y-m-d', $completedDate);
    if (!$dateObj || $dateObj->format('Y-m-d') !== $completedDate) {
        sendError('Invalid completed_date format (YYYY-MM-DD expected).');
    }
}

$pdo = getDBConnection();

// Verify employee_training record exists
$chk = $pdo->prepare('SELECT id FROM employee_training WHERE id = ? LIMIT 1');
$chk->execute([$employeeTrainingId]);
if (!$chk->fetch()) sendError('Training record not found.', 404);

if ($id > 0) {
    // ── UPDATE existing project ────────────────────────────────────────────────
    $chk = $pdo->prepare('SELECT id FROM training_projects WHERE id = ? AND employee_training_id = ? LIMIT 1');
    $chk->execute([$id, $employeeTrainingId]);
    if (!$chk->fetch()) sendError('Project not found.', 404);

    $pdo->prepare(
        'UPDATE training_projects
         SET title = ?, description = ?, github_url = ?, summary = ?, completed_date = ?
         WHERE id = ?'
    )->execute([
        $title,
        $description    ?: null,
        $githubUrl      ?: null,
        $summary        ?: null,
        $completedDate  ?: null,
        $id,
    ]);

    sendSuccess('Project updated.', ['id' => $id]);
} else {
    // ── INSERT new project ─────────────────────────────────────────────────────
    // Auto-assign project_number if not provided
    if ($projectNumber <= 0) {
        $maxStmt = $pdo->prepare(
            'SELECT COALESCE(MAX(project_number), 0) AS max_num
             FROM training_projects
             WHERE employee_training_id = ?'
        );
        $maxStmt->execute([$employeeTrainingId]);
        $projectNumber = (int)$maxStmt->fetchColumn() + 1;
    }

    $pdo->prepare(
        'INSERT INTO training_projects
           (employee_training_id, project_number, title, description, github_url, summary, completed_date)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $employeeTrainingId,
        $projectNumber,
        $title,
        $description   ?: null,
        $githubUrl     ?: null,
        $summary       ?: null,
        $completedDate ?: null,
    ]);

    sendSuccess('Project created.', ['id' => (int)$pdo->lastInsertId(), 'project_number' => $projectNumber]);
}
