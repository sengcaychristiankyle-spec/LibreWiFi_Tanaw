
<?php

// ============================================================
// LibreWiFi Tanaw - Shared API Authentication and Database
// File: api/_auth.php
// ============================================================

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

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

// Handle browser preflight requests.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ------------------------------------------------------------
// SESSION CONFIGURATION
// ------------------------------------------------------------

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

// ------------------------------------------------------------
// JSON RESPONSE
// ------------------------------------------------------------

function json_out($data, $code = 200)
{
    http_response_code($code);

    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

function json_error($message, $code = 500)
{
    json_out([
        'error' => $message
    ], $code);
}

// ------------------------------------------------------------
// REQUIRE LOGIN
// ------------------------------------------------------------

function require_login(): array
{
    // Check if the user has an active login session.
    if (
        !isset($_SESSION['user_id']) ||
        !is_numeric($_SESSION['user_id'])
    ) {
        json_error('Please sign in first.', 401);
    }

    // Find the logged-in user in the database.
    $user = run_query(
        'SELECT id, full_name, email, role FROM users WHERE id = ?',
        [(int) $_SESSION['user_id']]
    )->fetch();

    // If the account no longer exists, clear the session.
    if (!$user) {
        unset($_SESSION['user_id']);
        json_error('User account not found. Please sign in again.', 401);
    }

    return $user;
}


// ------------------------------------------------------------
// READ JSON REQUEST BODY
// ------------------------------------------------------------

function read_json(): array
{
    $raw = file_get_contents('php://input');

    if ($raw === false || trim($raw) === '') {
        json_error('Request body is empty.', 400);
    }

    $data = json_decode($raw, true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        json_error('Invalid JSON request.', 400);
    }

    return $data;
}

// ------------------------------------------------------------
// DATABASE CONFIGURATION
// ------------------------------------------------------------

function config(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    // First: server-level config.php.
    $serverConfig = dirname(__DIR__) . '/config.php';

    // Second: local configuration.
    $candidates = [
        __DIR__ . '/config.local.php',
        dirname(__DIR__) . '/config.local.php'
    ];

    if (is_file($serverConfig)) {
        $loaded = require $serverConfig;

        if (!is_array($loaded)) {
            json_error('Invalid database configuration.', 500);
        }

        $config = $loaded;

    } else {

        $found = null;

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $found = $candidate;
                break;
            }
        }

        if ($found !== null) {
            $loaded = require $found;

            if (!is_array($loaded)) {
                json_error('Invalid database configuration.', 500);
            }

            $config = $loaded;

        } else {

            // Third: environment variables from hosting.
            $host = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? '');
            $name = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? '');
            $user = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? '');

            $password = getenv('DB_PASSWORD')
                ?: (getenv('DB_PASS') ?: ($_ENV['DB_PASSWORD'] ?? ''));

            if ($host === '' || $name === '' || $user === '') {
                json_error(
                    'Database configuration is missing. Check hosting environment variables.',
                    500
                );
            }

            $config = [
                'db_host' => $host,
                'db_name' => $name,
                'db_user' => $user,
                'db_pass' => $password
            ];
        }
    }

    $required = [
        'db_host',
        'db_name',
        'db_user',
        'db_pass'
    ];

    foreach ($required as $key) {
        if (!array_key_exists($key, $config)) {
            json_error('Database configuration is incomplete.', 500);
        }
    }

    return $config;
}

// ------------------------------------------------------------
// DATABASE CONNECTION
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
            '[LibreWiFi Tanaw DB ERROR] ' . $e->getMessage()
        );

        json_error(
            'Database connection failed. Check the server error log.',
            500
        );
    }
}

// ------------------------------------------------------------
// PREPARED SQL QUERIES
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
// REQUEST METHOD
// ------------------------------------------------------------

function method(): string
{
    return strtoupper(
        $_SERVER['REQUEST_METHOD'] ?? 'GET'
    );
}

// ------------------------------------------------------------
// DATE HELPER
// ------------------------------------------------------------

function today(): string
{
    return date('Y-m-d');
}

// ============================================================
// END OF SHARED API AUTHENTICATION FILE
// ============================================================
