<?php
// POST /api/register.php  { "full_name": "...", "email": "...", "password": "..." }
// Public sign-up. The role is ALWAYS 'resident'; IT staff accounts are never created here.
require __DIR__ . '/_auth.php';

if (method() !== 'POST') {
    json_error('Method not allowed.', 405);
}

$in       = read_json();
$name     = trim((string)($in['full_name'] ?? ''));
$email    = strtolower(trim((string)($in['email'] ?? '')));
$password = (string)($in['password'] ?? '');

if ($name === '' || mb_strlen($name) > 100) {
    json_error('Full name is required (max 100 characters).', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
    json_error('Please enter a valid email.', 422);
}
if (strlen($password) < 8) {
    json_error('Password must be at least 8 characters.', 422);
}

$exists = run_query('SELECT id FROM users WHERE email = ?', [$email])->fetch();
if ($exists) {
    json_error('That email is already registered.', 409);
}

try {
    run_query(
        'INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)',
        [$name, $email, password_hash($password, PASSWORD_DEFAULT), 'resident']
    );
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? 0) === 1062) {   // two people registered the same email at once
        json_error('That email is already registered.', 409);
    }
    throw $e;
}

$id = (int)db()->lastInsertId();
session_regenerate_id(true);
$_SESSION['user_id'] = $id;

json_out(['user' => ['id' => $id, 'full_name' => $name, 'email' => $email, 'role' => 'resident']], 201);
