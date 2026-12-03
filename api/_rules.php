<?php
// HELPER FILE: never called directly by React or Postman.
// The business rules from the README live here, so every endpoint uses the same checks.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

const DAILY_MINUTES = 60;   // each resident's daily allowance

function today(): string
{
    return date('Y-m-d');
}

function now_str(): string
{
    return date('Y-m-d H:i:s');
}

/** Rolls back any open transaction, then sends the error. */
function fail(string $message, int $code, array $extra = [])
{
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    json_error($message, $code, $extra);
}

/** Random voucher code, example: WF-3A9F1C2B */
function generate_code(): string
{
    return 'WF-' . strtoupper(bin2hex(random_bytes(4)));
}

/** RULE: total minutes already used on a voucher (optionally ignoring one session when editing it). */
function voucher_used_minutes(int $voucherId, ?int $excludeSessionId = null): int
{
    $sql    = 'SELECT COALESCE(SUM(minutes_used), 0) FROM usage_sessions WHERE voucher_id = ?';
    $params = [$voucherId];
    if ($excludeSessionId !== null) {
        $sql    .= ' AND id <> ?';
        $params[] = $excludeSessionId;
    }
    return (int)run_query($sql, $params)->fetchColumn();
}

/** Adds used_minutes and minutes_left to a voucher row. */
function with_minutes(array $voucher): array
{
    $used = isset($voucher['used_minutes'])
        ? (int)$voucher['used_minutes']
        : voucher_used_minutes((int)$voucher['id']);
    $voucher['used_minutes'] = $used;
    $voucher['minutes_left'] = max(0, (int)$voucher['minutes'] - $used);
    return $voucher;
}

/** RULE: the resident's voucher for a given day (one per resident per day), or null. */
function voucher_for_day(int $residentId, string $day): ?array
{
    $row = run_query(
        'SELECT * FROM vouchers WHERE resident_id = ? AND claim_date = ?',
        [$residentId, $day]
    )->fetch();
    return $row ?: null;
}

/** RULE: a voucher can start sessions only if active and not expired. Returns an error text or null. */
function voucher_problem(array $voucher): ?string
{
    if ($voucher['status'] !== 'active') {
        return 'This voucher is ' . $voucher['status'] . '.';
    }
    if ($voucher['expiry'] <= now_str()) {
        return 'This voucher has expired.';
    }
    return null;
}

/** RULE: sessions can only happen on an active hotspot. Returns an error text or null. */
function hotspot_problem(array $hotspot): ?string
{
    if ($hotspot['status'] !== 'active') {
        return 'This hotspot is ' . $hotspot['status'] . '.';
    }
    return null;
}
