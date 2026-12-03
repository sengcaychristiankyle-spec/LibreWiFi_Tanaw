<?php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Asia/Manila');

function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function json_error($message, $code = 500) {
    json_out(['error' => $message], $code);
}

function config(): array
{
    static $config = null;
    if ($config === null) {
        // 1. Server config sa labas (kung meron)
        $serverConfig = dirname(__DIR__) . '/config.php';
        if (is_file($serverConfig)) {
            $config = require $serverConfig;
        } else {
            // 2. Env variables galing sa deployhost
            $envHost = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? null);
            if ($envHost) {
                $config = [
                    'db_host' => $envHost,
                    'db_name' => getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? ''),
                    'db_user' => getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? ''),
                    'db_pass' => getenv('DB_PASSWORD') ?: getenv('DB_PASS') ?: ($_ENV['DB_PASSWORD'] ?? ''),
                    'allowed_origins' => ['https://3c-sengcay-dev.aws-deployhost.online'],
                ];
            } else {
                // 3. FIXED FALLBACK - walang duplicate require na
                $candidates = [
                    __DIR__ . '/config.local.php',
                    dirname(__DIR__) . '/config.local.php',
                    __DIR__ . '/config.sample.php',
                    dirname(__DIR__) . '/config.sample.php',
                    __DIR__ . '/config.local.example.php',
                    dirname(__DIR__) . '/config.local.example.php',
                ];

                $found = null;
                foreach ($candidates as $candidate) {
                    if (is_file($candidate)) {
                        $found = $candidate;
                        break;
                    }
                }

                if ($found === null) {
                    json_error('Server is not configured: copy api/config.local.example.php to api/config.local.php.', 500);
                }

                $config = require $found;
            }
        }
    }
    return $config;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config();
        $dsn = 'mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+08:00'");
    }
    return $pdo;
}

function run_query(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    foreach (array_values($params) as $i => $value) {
        if (is_int($value)) $type = PDO::PARAM_INT;
        elseif ($value === null) $type = PDO::PARAM_NULL;
        else $type = PDO::PARAM_STR;
        $stmt->bindValue($i + 1, $value, $type);
    }
    $stmt->execute();
    return $stmt;
}

function method(): string {
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function today(): string {
    return date('Y-m-d');
}