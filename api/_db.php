<?php
// HELPER FILE: never called directly by React or Postman.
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
        $file = __DIR__ . '/config.local.php';
        if (!file_exists($file)) {
            json_error('Server is not configured: copy api/config.local.example.php to api/config.local.php.', 500);
        }
        $config = require $file;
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
        if (is_int($value)) {
            $type = PDO::PARAM_INT;
        } elseif ($value === null) {
            $type = PDO::PARAM_NULL;
        } else {
            $type = PDO::PARAM_STR;
        }
        $stmt->bindValue($i + 1, $value, $type);
    }
    $stmt->execute();
    return $stmt;
}

function page_params(int $defaultLimit = 20): array
{
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = (int)($_GET['limit'] ?? $defaultLimit);
    $limit = min(100, max(1, $limit));
    return [$page, $limit, ($page - 1) * $limit];
}

function like_term(string $q): string
{
    return '%' . addcslashes(trim($q), '%_\\') . '%';
}

function paged_response(array $rows, int $total, int $page, int $limit): array
{
    return [
        'data' => $rows,
        'page' => $page,
        'limit' => $limit,
        'total' => $total,
        'pages' => (int)ceil($total / $limit),
    ];
}