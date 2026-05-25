<?php
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../helpers/response_helper.php';
require_once __DIR__ . '/../../helpers/auth_helper.php';

setCORSHeaders();

$token = getAuthToken();
if (!$token) sendError('Authentication required.', 401);

// Delete only this specific session token
getDBConnection()
    ->prepare('DELETE FROM admin_sessions WHERE token = ?')
    ->execute([$token]);

sendSuccess('Logged out successfully.');
