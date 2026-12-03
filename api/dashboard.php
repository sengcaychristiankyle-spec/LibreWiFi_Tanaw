
<?php
require __DIR__ . '/_auth.php';

if (method() !== 'GET') {
    json_error('Method not allowed.', 405);
}

require_role('it_staff');

$residents = (int) run_query(
    "SELECT COUNT(*) FROM users WHERE role = 'resident'"
)->fetchColumn();

$hotspots = (int) run_query(
    "SELECT COUNT(*) FROM hotspots"
)->fetchColumn();

$activeHotspots = (int) run_query(
    "SELECT COUNT(*) FROM hotspots WHERE status = 'active'"
)->fetchColumn();

$vouchers = (int) run_query(
    "SELECT COUNT(*) FROM vouchers"
)->fetchColumn();

$sessions = (int) run_query(
    "SELECT COUNT(*) FROM usage_sessions"
)->fetchColumn();

json_out([
    'residents' => $residents,
    'hotspots' => $hotspots,
    'active_hotspots' => $activeHotspots,
    'vouchers' => $vouchers,
    'sessions' => $sessions
]);
