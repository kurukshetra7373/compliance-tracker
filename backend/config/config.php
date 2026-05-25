<?php
// ── Upload settings ───────────────────────────────────────────────────────────
define('UPLOAD_DIR',       dirname(__DIR__) . '/uploads/');
define('UPLOAD_URL_PATH',  'uploads/');           // relative path for DB storage
define('MAX_FILE_SIZE',    20 * 1024 * 1024);      // 20 MB

define('ALLOWED_MIME_TYPES', [
    'image/jpeg',
    'image/png',
    'application/pdf',
]);
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'pdf']);

// ── Auth settings ─────────────────────────────────────────────────────────────
define('TOKEN_EXPIRY_HOURS', 24);

// ── CORS ──────────────────────────────────────────────────────────────────────
// Add any origin that should be allowed to call the API.
// Use ['*'] to allow all origins (fine for internal/admin tools).
define('CORS_ALLOWED_ORIGINS', [
    'https://compliance.kurukshetraanalytics.com',
    'http://localhost:3000',   // local dev — remove this line once fully live
]);
