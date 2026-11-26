<?php
// POST /api/login.php  { "email": "...", "password": "..." }
require __DIR__ . '/_auth.php';

if (method() !== 'POST') {
    json_error('Method not allowed.', 405);
}

$in       = read_json();
$email    = strtolower(trim((string)($in['email'] ?? '')));
$password = (string)($in['password'] ?? '');

if ($email === '' || $password === '') {
    json_error('Email and password are required.', 422);
}

$user = run_query(
    'SELECT id, full_name, email, password_hash, role FROM users WHERE email = ?',
    [$email]
)->fetch();

// Same message for "no such user" and "wrong password" so nobody can guess emails.
if (!$user || !password_verify($password, $user['password_hash'])) {
    json_error('Wrong email or password.', 401);
}

session_regenerate_id(true);
$_SESSION['user_id'] = (int)$user['id'];

json_out(['user' => [
    'id'        => (int)$user['id'],
    'full_name' => $user['full_name'],
    'email'     => $user['email'],
    'role'      => $user['role'],
]]);
