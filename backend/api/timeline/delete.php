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

if ($id <= 0) sendError('Valid timeline entry ID required.');

$pdo  = getDBConnection();
$stmt = $pdo->prepare('SELECT id FROM job_timeline WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
if (!$stmt->fetch()) sendError('Timeline entry not found.', 404);

$pdo->prepare('DELETE FROM job_timeline WHERE id = ?')->execute([$id]);

sendSuccess('Timeline entry deleted.');
