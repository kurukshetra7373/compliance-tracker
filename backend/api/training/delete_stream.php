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

if ($id <= 0) sendError('Valid stream ID required.');

$pdo  = getDBConnection();
$stmt = $pdo->prepare('SELECT id FROM training_streams WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
if (!$stmt->fetch()) sendError('Stream not found.', 404);

$pdo->prepare('DELETE FROM training_streams WHERE id = ?')->execute([$id]);

sendSuccess('Stream deleted.');
