<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$data       = json_decode(file_get_contents('php://input'), true) ?? [];
$id         = (int)($data['id']              ?? 0);
$newExpiry  = trim($data['new_expiry_date']  ?? '');
$vspSigned  = trim($data['vsp_signed_date']  ?? '');
$notes      = trim($data['notes']            ?? '');

if ($id <= 0) sendError('Valid I-983 ID required.');

if ($newExpiry !== '') {
    $d = DateTime::createFromFormat('Y-m-d', $newExpiry);
    if (!$d || $d->format('Y-m-d') !== $newExpiry) sendError('Invalid expiry date.');
}
if ($vspSigned !== '') {
    $v = DateTime::createFromFormat('Y-m-d', $vspSigned);
    if (!$v || $v->format('Y-m-d') !== $vspSigned) sendError('Invalid VSP signed date.');
}

$pdo = getDBConnection();

$stmt = $pdo->prepare("SELECT id FROM i983_documents WHERE id = ? LIMIT 1");
$stmt->execute([$id]);
if (!$stmt->fetch()) sendError('I-983 record not found.', 404);

$pdo->prepare(
    "UPDATE i983_documents
     SET new_expiry_date = ?, vsp_signed_date = ?, notes = ?
     WHERE id = ?"
)->execute([
    $newExpiry ?: null,
    $vspSigned ?: null,
    $notes     ?: null,
    $id,
]);

sendSuccess('I-983 updated successfully.');
