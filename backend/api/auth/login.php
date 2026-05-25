<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Method not allowed.', 405);
}

$input    = json_decode(file_get_contents('php://input'), true) ?? [];
$email    = trim($input['email']    ?? '');
$password = trim($input['password'] ?? '');

if (empty($email) || empty($password)) {
    sendError('Email and password are required.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendError('Invalid email format.');
}

$pdo  = getDBConnection();
$stmt = $pdo->prepare('SELECT id, username, email, password FROM admins WHERE email = ? LIMIT 1');
$stmt->execute([$email]);
$admin = $stmt->fetch();

if (!$admin || !password_verify($password, $admin['password'])) {
    sendError('Invalid email or password.', 401);
}

$token     = generateToken();
$expiresAt = date('Y-m-d H:i:s', strtotime('+' . TOKEN_EXPIRY_HOURS . ' hours'));

// Insert a new session row — allows multiple simultaneous logins
$pdo->prepare(
    'INSERT INTO admin_sessions (admin_id, token, expires_at) VALUES (?, ?, ?)'
)->execute([$admin['id'], $token, $expiresAt]);

sendSuccess('Login successful.', [
    'token'      => $token,
    'expires_at' => $expiresAt,
    'admin'      => [
        'id'       => (int)$admin['id'],
        'username' => $admin['username'],
        'email'    => $admin['email'],
    ],
]);
