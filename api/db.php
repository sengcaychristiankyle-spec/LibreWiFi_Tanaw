<?php
// ============================================================
// LibreWiFi Tanaw
// File: api/db.php
// ONE shared bootstrap for every endpoint: CORS, session,
// JSON helpers, database connection and paging helpers.
//
// IMPORTANT: "<?php" must be the very first thing in this file
// (no blank line or space before it), or PHP sends output before
// the headers and the endpoints answer with a 500 error.
// ============================================================

// Never print PHP warnings into the JSON response; log them instead.
ini_set('display_errors', '0');
error_reporting(E_ALL);

date_default_timezone_set('Asia/Manila');

// ------------------------------------------------------------
// CORS (the React app uses relative /api paths, so it is normally
// same-origin; these origins are only for cross-origin testing)
// ------------------------------------------------------------

$allowedOrigins = [
    'https://3c-sengcay-dev.aws-deployhost.online',
    'https://3c-sengcay.aws-deployhost.online',
    'http://localhost:5173',
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}

header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Browser preflight request.
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ------------------------------------------------------------
// JSON RESPONSES
// ------------------------------------------------------------

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Sends {"error": "..."} (plus optional extra fields) and stops. */
function json_error(string $message, int $status = 500, array $extra = []): void
{
    json_out(array_merge(['error' => $message], $extra), $status);
}

// Any uncaught error becomes a clean JSON 500 (the real cause goes to the server error log).
set_exception_handler(function (Throwable $e): void {
    error_log(
        '[LibreWiFi Tanaw API Error] ' . $e->getMessage()
        . ' in ' . $e->getFile() . ':' . $e->getLine()
    );
    if (!headers_sent()) {
        json_error('Server error. Please try again.', 500);
    }
    exit;
});

// ------------------------------------------------------------
// SESSION
// ------------------------------------------------------------

if (session_status() === PHP_SESSION_NONE) {
    $host    = $_SERVER['HTTP_HOST'] ?? '';
    $isLocal = (bool) preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host);

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !$isLocal,   // HTTPS on the live host, plain HTTP on XAMPP
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (!session_start()) {
        error_log('[LibreWiFi Tanaw] session_start() failed. Is the session save path writable?');
        json_error('Session could not be started.', 500);
    }
}

// ------------------------------------------------------------
// REQUEST HELPERS
// ------------------------------------------------------------

function method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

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

/** $in[$key], but null or '' (an empty form field) counts as "not sent" and gives $default. */
function value_or(array $in, string $key, $default)
{
    if (!array_key_exists($key, $in) || $in[$key] === null || $in[$key] === '') {
        return $default;
    }
    return $in[$key];
}

function today(): string
{
    return date('Y-m-d');
}

// ------------------------------------------------------------
// DATABASE CONFIGURATION
// ------------------------------------------------------------

/** True when $c is an array that has every database field. */
function config_is_valid($c): bool
{
    if (!is_array($c)) {
        return false;
    }
    foreach (['db_host', 'db_name', 'db_user', 'db_pass'] as $key) {
        if (!array_key_exists($key, $c)) {
            return false;
        }
    }
    return true;
}

function config(): array
{
    static $config = null;

    if ($config !== null) {
        return $config;
    }

    // 1. config.php kept OUTSIDE the repository on the host.
    //    The IT304 template looks two folders above the repository:  <repo>/../../config.php
    //    The other paths are fallbacks so it also works if the host keeps it elsewhere.
    $files = [
        dirname(__DIR__, 3) . '/config.php',
        dirname(__DIR__, 2) . '/config.php',
        dirname(__DIR__) . '/config.php',
    ];

    foreach ($files as $file) {
        if (is_file($file)) {
            $loaded = require $file;
            if (config_is_valid($loaded)) {
                return $config = $loaded;
            }
        }
    }

    // 2. Environment variables from the host.
    $host = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? '');
    $name = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? '');
    $user = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? '');
    $pass = getenv('DB_PASSWORD');
    if ($pass === false) {
        $pass = getenv('DB_PASS');
    }
    if ($pass === false) {
        $pass = $_ENV['DB_PASSWORD'] ?? ($_ENV['DB_PASS'] ?? '');
    }

    if ($host !== '' && $name !== '' && $user !== '') {
        return $config = [
            'db_host' => $host,
            'db_name' => $name,
            'db_user' => $user,
            'db_pass' => (string) $pass,
        ];
    }

    // 3. Local XAMPP: api/config.local.php (copy config.sample.php and fill it in).
    foreach ([__DIR__ . '/config.local.php', dirname(__DIR__) . '/config.local.php'] as $file) {
        if (is_file($file)) {
            $loaded = require $file;
            if (config_is_valid($loaded)) {
                return $config = $loaded;
            }
        }
    }

    error_log('[LibreWiFi Tanaw] No database configuration found (config.php, DB_* env vars or api/config.local.php).');
    json_error('Server is not configured: database settings are missing.', 500);
}

// ------------------------------------------------------------
// DATABASE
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
        $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::ATTR_TIMEOUT            => 10,
        ]);
        $pdo->exec("SET time_zone = '+08:00'");
    } catch (PDOException $e) {
        error_log('[LibreWiFi Tanaw DB Error] ' . $e->getMessage());
        json_error('Database connection failed. Check the server error log.', 500);
    }

    return $pdo;
}

/** Prepared statement with typed bindings. Always use ? placeholders, never string-concatenate input. */
function run_query(string $sql, array $params = []): PDOStatement
{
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
        $stmt->bindValue($i + 1, $value, $type);
    }

    $stmt->execute();

    return $stmt;
}

// ------------------------------------------------------------
// PAGING / SEARCH HELPERS
// ------------------------------------------------------------

/** Returns [page, limit, offset] from ?page= and ?limit= (limit is 1..100, default 20). */
function page_params(int $defaultLimit = 20): array
{
    $page  = max(1, (int) ($_GET['page'] ?? 1));
    $limit = (int) ($_GET['limit'] ?? $defaultLimit);
    $limit = min(100, max(1, $limit));

    return [$page, $limit, ($page - 1) * $limit];
}

/** Safe LIKE pattern: %term% with % and _ escaped. */
function like_term(string $q): string
{
    return '%' . addcslashes(trim($q), '%_\\') . '%';
}

function paged_response(array $rows, int $total, int $page, int $limit): array
{
    return [
        'data'  => $rows,
        'page'  => $page,
        'limit' => $limit,
        'total' => $total,
        'pages' => (int) ceil($total / $limit),
    ];
}
