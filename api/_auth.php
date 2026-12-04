<?php
// HELPER FILE: never called directly by React or Postman.
// Login / role checks and input validators used by the endpoints.
// It loads db.php, which holds CORS, session, JSON and database functions.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/db.php';

/**
 * Logged-in user, re-read from the database on every request so a deleted
 * user or a changed role takes effect immediately. Returns null if not logged in.
 */
function current_user(): ?array
{
    $id = $_SESSION['user_id'] ?? null;
    if ($id === null || !is_numeric($id)) {
        return null;
    }

    $user = run_query(
        'SELECT id, full_name, email, role FROM users WHERE id = ?',
        [(int) $id]
    )->fetch();

    if (!$user) {
        unset($_SESSION['user_id']);   // the account no longer exists
        return null;
    }

    return $user;
}

/** 401 if nobody is logged in. */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        json_error('Please sign in first.', 401);
    }
    return $user;
}

/** 401 if not logged in, 403 if the role is not allowed. Example: require_role('it_staff'). */
function require_role(string ...$roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        json_error('You are not allowed to do this.', 403);
    }
    return $user;
}

/** Id from ?id= (positive int) or null. */
function query_id(): ?int
{
    if (!isset($_GET['id']) || $_GET['id'] === '') {
        return null;
    }
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        json_error('Invalid id.', 400);
    }
    return $id;
}

/** Validates an ENUM value against its allowed list. */
function check_enum($value, array $allowed, string $field): string
{
    if (!is_string($value) || !in_array($value, $allowed, true)) {
        json_error("$field must be one of: " . implode(', ', $allowed) . '.', 422);
    }
    return $value;
}

/** Validates 'YYYY-MM-DD HH:MM:SS' and returns it, or 422. */
function check_datetime($value, string $field): string
{
    $d = is_string($value) ? DateTime::createFromFormat('Y-m-d H:i:s', $value) : false;
    if (!$d || $d->format('Y-m-d H:i:s') !== $value) {
        json_error("$field must look like YYYY-MM-DD HH:MM:SS.", 422);
    }
    return $value;
}

/** Validates a whole number in a range, or 422. */
function check_int($value, string $field, int $min = 0, int $max = 1440): int
{
    if (is_string($value) && preg_match('/^-?\d+$/', $value)) {
        $value = (int) $value;
    }
    if (!is_int($value) || $value < $min || $value > $max) {
        json_error("$field must be a whole number from $min to $max.", 422);
    }
    return $value;
}
