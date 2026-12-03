<?php
// GET /api/me.php  -> the logged-in user (React uses this to protect pages)
require __DIR__ . '/_auth.php';

if (method() !== 'GET') {
    json_error('Method not allowed.', 405);
}

$user = require_login();
json_out(['user' => [
    'id'        => (int)$user['id'],
    'full_name' => $user['full_name'],
    'email'     => $user['email'],
    'role'      => $user['role'],
]]);
