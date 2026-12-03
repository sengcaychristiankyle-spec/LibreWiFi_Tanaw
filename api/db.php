
<?php

// ============================================================
// LibreWiFi Tanaw
// File: api/db.php
// Shared database, JSON, request and session functions
// ============================================================

declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

// ------------------------------------------------------------
// CORS CONFIGURATION
// ------------------------------------------------------------

$allowedOrigin = 'https://3c-sengcay-dev.aws-deployhost.online';
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if ($origin === $allowedOrigin) {
    header('Access-Control-Allow-Origin: ' . $allowedOrigin);
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}

header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Handle CORS preflight.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ------------------------------------------------------------
// SESSION INITIALIZATION
// ------------------------------------------------------------

if (session_status() === PHP_SESSION_NONE) {

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// ------------------------------------------------------------
// JSON RESPONSE
// ------------------------------------------------------------

function json_out($data, int $status = 200): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

// ------------------------------------------------------------
// JSON ERROR RESPONSE
// ------------------------------------------------------------

function json_error(string $message, int $status = 500): void
{
    json_out([
        'error' => $message
    ], $status);
}

// ------------------------------------------------------------
// READ JSON INPUT
// ------------------------------------------------------------

function read_json(): array
{
    $raw = file_get_contents('php://input');

    if ($raw === false || trim($raw) === '') {
        json_error('Request body is empty.', 400);
    }

    $data = json_decode($raw, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        json_error('Invalid JSON request.', 400);
    }

    if (!is_array($data)) {
        json_error('Invalid request data.', 400);
    }

    return $data;
}

// ------------------------------------------------------------
// REQUEST METHOD
// ------------------------------------------------------------

function method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

// ------------------------------------------------------------
// LOAD DATABASE CONFIGURATION
// ------------------------------------------------------------

function config(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    // 1. Server configuration file.
    // Expected location: project-root/config.php

    $serverConfig = dirname(__DIR__) . '/config.php';

    if (is_file($serverConfig)) {

        $loaded = require $serverConfig;

        if (!is_array($loaded)) {
            throw new RuntimeException(
                'Invalid server database configuration.'
            );
        }

        $config = $loaded;

    } else {

        // 2. Environment variables from hosting.

        $host = getenv('DB_HOST');
        $name = getenv('DB_NAME');
        $user = getenv('DB_USER');

        $password = getenv('DB_PASSWORD');

        if ($password === false) {
            $password = getenv('DB_PASS');
        }

        // Also check PHP environment array.
        if (!$host) {
            $host = $_ENV['DB_HOST'] ?? '';
        }

        if (!$name) {
            $name = $_ENV['DB_NAME'] ?? '';
        }

        if (!$user) {
            $user = $_ENV['DB_USER'] ?? '';
        }

        if ($password === false || $password === '') {
            $password = $_ENV['DB_PASSWORD'] ?? '';
        }

        if (!$host || !$name || !$user) {
            throw new RuntimeException(
                'Database configuration is missing. Check DB_HOST, DB_NAME, DB_USER and DB_PASSWORD.'
            );
        }

        $config = [
            'db_host' => $host,
            'db_name' => $name,
            'db_user' => $user,
            'db_pass' => $password
        ];
    }

    // Validate required configuration fields.

    $required = [
        'db_host',
        'db_name',
        'db_user',
        'db_pass'
    ];

    foreach ($required as $key) {

        if (!array_key_exists($key, $config)) {
            throw new RuntimeException(
                'Missing database configuration field: ' . $key
            );
        }
    }

    return $config;
}

// ------------------------------------------------------------
// MYSQL DATABASE CONNECTION
// ------------------------------------------------------------

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $c = config();

    $dsn = 'mysql:host=' . $c['db_host']
         . ';dbname=' . $c['db_name']
         . ';charset=utf8mb4';

    try {

        $pdo = new PDO(
            $dsn,
            $c['db_user'],
            $c['db_pass'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 10
            ]
        );

        $pdo->exec("SET time_zone = '+08:00'");

        return $pdo;

    } catch (PDOException $e) {

        error_log(
            '[LibreWiFi Tanaw Database Error] ' .
            $e->getMessage()
        );

        throw new RuntimeException(
            'Database connection failed.',
            0,
            $e
        );
    }
}

// ------------------------------------------------------------
// PREPARED SQL QUERY
// ------------------------------------------------------------

function run_query(
    string $sql,
    array $params = []
): PDOStatement {

    $stmt = db()->prepare($sql);

    foreach (array_values($params) as $i => $value) {

        if (is_int($value)) {
            $type = PDO::PARAM_INT;

        } elseif ($value === null) {
            $type = PDO::PARAM_NULL;

        } elseif (is_bool($value)) {
            $type = PDO::PARAM_BOOL;

        } else {
            $type = PDO::PARAM_STR;
        }

        $stmt->bindValue(
            $i + 1,
            $value,
            $type
        );
    }

    $stmt->execute();

    return $stmt;
}

// ------------------------------------------------------------
// DATE HELPER
// ------------------------------------------------------------

function today(): string
{
    return date('Y-m-d');
}

// ------------------------------------------------------------
// EXCEPTION HANDLER
// ------------------------------------------------------------

set_exception_handler(function (Throwable $e): void {

    error_log(
        '[LibreWiFi Tanaw API Error] ' .
        $e->getMessage() .
        ' in ' .
        $e->getFile() .
        ':' .
        $e->getLine()
    );

    if (!headers_sent()) {
        json_error('Server error. Please try again.', 500);
    }

    exit;
});

// ============================================================
// END OF DB.PHP
// ============================================================
