<?php
// HELPER FILE: never called directly by React or Postman.
// Every endpoint requires this file first. It handles JSON output, CORS,
// the PHP session, and the role checks (this is where roles are enforced).
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/_db.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function json_out($data, int $code = 200)
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function json_error(string $message, int $code = 400, array $extra = [])
{
    json_out(array_merge(['error' => $message], $extra), $code);
}

// Any unexpected PHP/DB error becomes a clean 500 (details go to the server log only).
set_exception_handler(function (Throwable $e) {
    error_log('[LibreWiFi] ' . $e->getMessage());
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo json_encode(['error' => 'Server error. Please try again.']);
    exit;
});

// Optional CORS for local dev when React runs on another port (see config 'allowed_origins').
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && in_array($origin, config()['allowed_origins'] ?? [], true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Vary: Origin');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();

function method(): string
{
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

/** Reads the JSON body as an array ([] when empty). */
function read_json(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_error('Request body must be valid JSON.', 400);
    }
    return $data;
}

/**
 * Logged-in user, re-read from the database on every request so a deleted
 * user or a changed role takes effect immediately. Returns null if not logged in.
 */
function current_user(): ?array
{
    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id)) {
        return null;
    }
    $user = run_query('SELECT id, full_name, email, role FROM users WHERE id = ?', [$id])->fetch();
    return $user ?: null;
}

/** 401 if nobody is logged in. */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        json_error('Please log in first.', 401);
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
        $value = (int)$value;
    }
    if (!is_int($value) || $value < $min || $value > $max) {
        json_error("$field must be a whole number from $min to $max.", 422);
    }
    return $value;
}
