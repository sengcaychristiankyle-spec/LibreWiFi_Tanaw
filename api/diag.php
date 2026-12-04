<?php
// TEMPORARY diagnostic. Open /api/diag.php, copy the output, then DELETE this file.
// Standalone on purpose: it does not use db.php, so it still works when db.php is broken.
ini_set('display_errors', '1');
error_reporting(E_ALL);
header('Content-Type: text/plain; charset=utf-8');

echo "PHP version: " . PHP_VERSION . "\n";
echo "pdo_mysql loaded: " . (extension_loaded('pdo_mysql') ? 'yes' : 'NO') . "\n";
echo "api folder: " . __DIR__ . "\n\n";

echo "== files in api/ (name, size, first 8 bytes in hex) ==\n";
foreach (scandir(__DIR__) as $f) {
    if ($f === '.' || $f === '..') continue;
    $p = __DIR__ . '/' . $f;
    $head = is_file($p) ? bin2hex((string) file_get_contents($p, false, null, 0, 8)) : '';
    echo str_pad("[$f]", 28) . str_pad((string) (is_file($p) ? filesize($p) : 'dir'), 8) . $head . "\n";
}
echo "(a good .php file starts with 3c3f706870 = '<?php'. 0d0a or 0a3c3f = blank line before it = BAD)\n\n";

echo "== config.php lookup ==\n";
$cands = [
    dirname(__DIR__, 3) . '/config.php',
    dirname(__DIR__, 2) . '/config.php',
    dirname(__DIR__) . '/config.php',
    __DIR__ . '/config.local.php',
];
$found = null;
foreach ($cands as $c) {
    $ok = is_file($c);
    echo ($ok ? 'FOUND   ' : 'missing ') . $c . "\n";
    if ($ok && $found === null) $found = $c;
}
echo "\n== DB_* environment variables (yes/no only) ==\n";
foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_PASS'] as $k) {
    $v = getenv($k) ?: ($_ENV[$k] ?? '');
    echo "$k: " . ($v !== '' ? 'set' : 'not set') . "\n";
}

echo "\n== database connection test ==\n";
$cfg = null;
if ($found !== null) {
    try { $cfg = require $found; } catch (Throwable $e) { echo "config file error: " . $e->getMessage() . "\n"; }
}
if (!is_array($cfg)) {
    $cfg = [
        'db_host' => getenv('DB_HOST') ?: '',
        'db_name' => getenv('DB_NAME') ?: '',
        'db_user' => getenv('DB_USER') ?: '',
        'db_pass' => getenv('DB_PASSWORD') ?: (getenv('DB_PASS') ?: ''),
    ];
    echo "(no config file returned an array, trying env vars)\n";
}
echo "host: " . ($cfg['db_host'] ?? '?') . " | db: " . ($cfg['db_name'] ?? '?') . " | user: " . ($cfg['db_user'] ?? '?') . "\n";
try {
    $pdo = new PDO(
        'mysql:host=' . ($cfg['db_host'] ?? '') . ';dbname=' . ($cfg['db_name'] ?? '') . ';charset=utf8mb4',
        $cfg['db_user'] ?? '', $cfg['db_pass'] ?? '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
    );
    echo "CONNECTED.\n";
    foreach (['users', 'hotspots', 'vouchers', 'usage_sessions'] as $t) {
        try {
            $n = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
            echo "table $t: $n rows\n";
        } catch (Throwable $e) {
            echo "table $t: MISSING (" . $e->getMessage() . ")\n";
        }
    }
} catch (Throwable $e) {
    echo "FAILED: " . $e->getMessage() . "\n";
}

echo "\n== session ==\n";
$sp = session_save_path() ?: sys_get_temp_dir();
echo "session save path: $sp | writable: " . (is_writable($sp) ? 'yes' : 'NO') . "\n";
echo "\n== syntax check of key files (php -l equivalent) ==\n";
foreach (['db.php', '_auth.php', '_rules.php', 'login.php', 'me.php'] as $f) {
    $p = __DIR__ . '/' . $f;
    if (!is_file($p)) { echo "$f: MISSING\n"; continue; }
    $src = file_get_contents($p);
    try { token_get_all($src, TOKEN_PARSE); echo "$f: syntax ok\n"; }
    catch (Throwable $e) { echo "$f: SYNTAX ERROR " . $e->getMessage() . " line " . $e->getLine() . "\n"; }
}
echo "\nDONE. Now delete api/diag.php.\n";
