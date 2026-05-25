<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();
requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') sendError('Method not allowed.', 405);

$input  = json_decode(file_get_contents('php://input'), true) ?? [];
$docId  = (int)($input['id'] ?? 0);

if ($docId <= 0) sendError('Valid document ID required.');

$pdo  = getDBConnection();
$stmt = $pdo->prepare('SELECT * FROM employee_documents WHERE id = ? LIMIT 1');
$stmt->execute([$docId]);
$doc  = $stmt->fetch();

if (!$doc) sendError('Document not found.', 404);

$documentNumber = isset($input['document_number']) ? trim($input['document_number']) : $doc['document_number'];
$expiryDate     = isset($input['expiry_date'])     ? trim($input['expiry_date'])     : $doc['expiry_date'];
$startDate      = isset($input['start_date'])      ? trim($input['start_date'])      : $doc['start_date'];

// Coerce empty strings to null for date fields
$expiryDate = $expiryDate ?: null;
$startDate  = $startDate  ?: null;

$pdo->prepare(
    'UPDATE employee_documents SET document_number = ?, expiry_date = ?, start_date = ? WHERE id = ?'
)->execute([$documentNumber, $expiryDate, $startDate, $docId]);

sendSuccess('Document details updated.');
