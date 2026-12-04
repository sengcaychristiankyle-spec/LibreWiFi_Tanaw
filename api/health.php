<?php
// Quick check: open /api/health.php in the browser.
// "db": "ok" means PHP can reach your database.
require __DIR__ . '/db.php';

try {
    db()->query('SELECT 1');
    $dbStatus = 'ok';
} catch (Throwable $e) {
    error_log($e->getMessage());
    $dbStatus = 'error';
}

json_out([
    'api'  => 'ok',
    'db'   => $dbStatus,
    'php'  => PHP_VERSION,
    'time' => date('c'),
]);
