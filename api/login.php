
<?php

// ============================================================
// LibreWiFi Tanaw
// File: api/login.php
// Method: POST
// Endpoint: /api/login.php
// ============================================================

// Load database and authentication helpers.
require_once __DIR__ . '/db.php';

// ------------------------------------------------------------
// CHECK REQUEST METHOD
// ------------------------------------------------------------

if (method() !== 'POST') {

    header('Allow: POST, OPTIONS');

    json_error(
        'Method not allowed.',
        405
    );
}

// ------------------------------------------------------------
// READ REQUEST BODY
// ------------------------------------------------------------

$in = read_json();

// ------------------------------------------------------------
// GET LOGIN INFORMATION
// ------------------------------------------------------------

$email = strtolower(
    trim((string)($in['email'] ?? ''))
);

$password = (string)($in['password'] ?? '');

// ------------------------------------------------------------
// VALIDATE INPUT
// ------------------------------------------------------------

if ($email === '' || $password === '') {

    json_error(
        'Email and password are required.',
        422
    );
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

    json_error(
        'Please enter a valid email address.',
        422
    );
}

// ------------------------------------------------------------
// FIND USER IN DATABASE
// ------------------------------------------------------------

$user = run_query(
    'SELECT id, full_name, email, password_hash, role
     FROM users
     WHERE email = ?
     LIMIT 1',
    [$email]
)->fetch();

// ------------------------------------------------------------
// VERIFY PASSWORD
// ------------------------------------------------------------

if (
    !$user ||
    !password_verify($password, $user['password_hash'])
) {

    json_error(
        'Wrong email or password.',
        401
    );
}

// ------------------------------------------------------------
// REGENERATE SESSION ID
// ------------------------------------------------------------

if (session_status() !== PHP_SESSION_ACTIVE) {

    json_error(
        'Session initialization failed.',
        500
    );
}

session_regenerate_id(true);

// ------------------------------------------------------------
// SAVE USER SESSION
// ------------------------------------------------------------

$_SESSION['user_id'] = (int)$user['id'];

$_SESSION['user_role'] = $user['role'];

$_SESSION['user_email'] = $user['email'];

// ------------------------------------------------------------
// RETURN USER INFORMATION
// ------------------------------------------------------------

json_out([
    'success' => true,

    'message' => 'Login successful.',

    'user' => [
        'id' => (int)$user['id'],

        'full_name' => $user['full_name'],

        'email' => $user['email'],

        'role' => $user['role']
    ]
]);

// ============================================================
// END OF LOGIN.PHP
// ============================================================
