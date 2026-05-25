<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

$pdo = getDBConnection();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->query(
        'SELECT ts.id, ts.name, ts.description, ts.created_at, ts.updated_at,
                COUNT(et.id) AS employee_count
         FROM training_streams ts
         LEFT JOIN employee_training et ON et.stream_id = ts.id
         GROUP BY ts.id
         ORDER BY ts.name ASC'
    );
    $streams = $stmt->fetchAll();
    sendSuccess('Streams fetched.', ['streams' => $streams]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input       = json_decode(file_get_contents('php://input'), true) ?? [];
    $id          = (int)($input['id'] ?? 0);
    $name        = trim($input['name']        ?? '');
    $description = trim($input['description'] ?? '');

    if (empty($name)) sendError('Stream name is required.');

    if ($id > 0) {
        // Update existing stream
        $chk = $pdo->prepare('SELECT id FROM training_streams WHERE id = ? LIMIT 1');
        $chk->execute([$id]);
        if (!$chk->fetch()) sendError('Stream not found.', 404);

        $pdo->prepare(
            'UPDATE training_streams SET name = ?, description = ? WHERE id = ?'
        )->execute([$name, $description ?: null, $id]);

        sendSuccess('Stream updated.', ['id' => $id]);
    } else {
        // Create new stream
        $pdo->prepare(
            'INSERT INTO training_streams (name, description) VALUES (?, ?)'
        )->execute([$name, $description ?: null]);

        sendSuccess('Stream created.', ['id' => (int)$pdo->lastInsertId()]);
    }
}

sendError('Method not allowed.', 405);
