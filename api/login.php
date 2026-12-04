<?php
// POST /api/login.php  { "email": "...", "password": "..." }
// Signs the user in and starts the PHP session.
require __DIR__ . '/_auth.php';

if (method() !== 'POST') {
    header('Allow: POST, OPTIONS');
    json_error('Method not allowed.', 405);
}

$in       = read_json();
$email    = strtolower(trim((string) ($in['email'] ?? '')));
$password = (string) ($in['password'] ?? '');

if ($email === '' || $password === '') {
    json_error('Email and password are required.', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_error('Please enter a valid email address.', 422);
}

$user = run_query(
    'SELECT id, full_name, email, password_hash, role FROM users WHERE email = ? LIMIT 1',
    [$email]
)->fetch();

// Same answer for "no such email" and "wrong password", so emails cannot be guessed.
if (!$user || !password_verify($password, $user['password_hash'])) {
    json_error('Wrong email or password.', 401);
}

// New session id after login (prevents session fixation).
session_regenerate_id(true);
$_SESSION['user_id'] = (int) $user['id'];

json_out([
    'success' => true,
    'message' => 'Login successful.',
    'user'    => [
        'id'        => (int) $user['id'],
        'full_name' => $user['full_name'],
        'email'     => $user['email'],
        'role'      => $user['role'],
    ],
]);
