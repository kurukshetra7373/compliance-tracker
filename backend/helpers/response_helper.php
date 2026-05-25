<?php
/**
 * Sets CORS + JSON headers and handles OPTIONS pre-flight.
 * Must be called at the very top of every API file.
 *
 * Allows any origin listed in CORS_ALLOWED_ORIGINS.
 * Falls back to * when the request origin is not in the list.
 */
function setCORSHeaders(): void {
    $allowed = defined('CORS_ALLOWED_ORIGINS') ? CORS_ALLOWED_ORIGINS : ['*'];
    $origin  = $_SERVER['HTTP_ORIGIN'] ?? '';

    if (in_array('*', $allowed, true)) {
        // Wildcard mode – open for local dev / internal tools
        header('Access-Control-Allow-Origin: *');
    } elseif ($origin !== '' && in_array($origin, $allowed, true)) {
        // Reflect the exact matching origin back (required when credentials are sent)
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
    } else {
        // Default to first allowed origin
        header('Access-Control-Allow-Origin: ' . ($allowed[0] ?? '*'));
    }

    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    header('Access-Control-Max-Age: 86400');   // cache preflight 24 h
    header('Content-Type: application/json; charset=UTF-8');

    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
}

/** Sends a JSON response and terminates. */
function sendResponse(bool $success, string $message, $data = null, int $statusCode = 200): void {
    http_response_code($statusCode);
    $body = ['success' => $success, 'message' => $message];
    if ($data !== null) {
        $body['data'] = $data;
    }
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function sendSuccess(string $message, $data = null): void {
    sendResponse(true, $message, $data);
}

function sendError(string $message, int $statusCode = 400): void {
    sendResponse(false, $message, null, $statusCode);
}
