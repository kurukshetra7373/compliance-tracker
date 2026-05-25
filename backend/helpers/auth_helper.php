<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response_helper.php';

/** Generates a cryptographically secure random token. */
function generateToken(): string {
    return bin2hex(random_bytes(32));
}

/**
 * Validates a Bearer token against the database.
 * Returns the admin row on success, false otherwise.
 */
function validateToken(string $token): array|false {
    if (empty($token)) return false;

    $pdo  = getDBConnection();
    $stmt = $pdo->prepare(
        'SELECT a.id, a.username, a.email
         FROM admin_sessions s
         JOIN admins a ON a.id = s.admin_id
         WHERE s.token = ? AND s.expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([$token]);
    return $stmt->fetch() ?: false;
}

/** Extracts the Bearer token from the Authorization header or query string. */
function getAuthToken(): string {
    $headers = function_exists('getallheaders') ? getallheaders() : [];

    // Case-insensitive header search
    foreach ($headers as $name => $value) {
        if (strtolower($name) === 'authorization') {
            if (preg_match('/Bearer\s+(.+)/i', $value, $m)) {
                return $m[1];
            }
        }
    }

    // Fallback: token in query string (used for direct file downloads)
    return $_GET['token'] ?? '';
}

/**
 * Enforces authentication.
 * Returns the admin array if valid, otherwise sends a 401 and exits.
 */
function requireAuth(): array {
    $token = getAuthToken();
    if (!$token) {
        sendError('Authentication required.', 401);
    }

    $admin = validateToken($token);
    if (!$admin) {
        sendError('Invalid or expired token. Please log in again.', 401);
    }

    return $admin;
}
