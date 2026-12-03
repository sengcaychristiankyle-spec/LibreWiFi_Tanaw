<?php
// POST /api/logout.php
require __DIR__ . '/_auth.php';

if (method() !== 'POST') {
    json_error('Method not allowed.', 405);
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

json_out(['ok' => true]);
