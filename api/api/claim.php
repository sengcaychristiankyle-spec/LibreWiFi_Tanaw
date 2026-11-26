<?php
// KEY FEATURE (part 1): each resident can claim ONE voucher per day.
//   GET  /api/claim.php   resident only: today's voucher (or null) and whether they can still claim
//   POST /api/claim.php   resident only: claim today's voucher (409 if already claimed today)
// The resident is always taken from the login session, never from the request body.
require __DIR__ . '/_auth.php';
require __DIR__ . '/_rules.php';

$me  = require_role('resident');
$day = today();

switch (method()) {

    case 'GET':
        $v = voucher_for_day((int)$me['id'], $day);
        json_out([
            'date'      => $day,
            'can_claim' => $v === null,
            'voucher'   => $v ? with_minutes($v) : null,
        ]);

    case 'POST':
        // Friendly check first...
        if (voucher_for_day((int)$me['id'], $day) !== null) {
            json_error('You already claimed a voucher today. Come back tomorrow.', 409);
        }

        // ...and the UNIQUE (resident_id, claim_date) key in the database catches a double click
        // or two devices claiming at the same moment.
        $newId = null;
        for ($try = 0; $try < 3 && $newId === null; $try++) {
            try {
                run_query(
                    'INSERT INTO vouchers (code, minutes, expiry, resident_id, claim_date, status)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [generate_code(), DAILY_MINUTES, $day . ' 23:59:59', (int)$me['id'], $day, 'active']
                );
                $newId = (int)db()->lastInsertId();
            } catch (PDOException $e) {
                if (($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
                if (voucher_for_day((int)$me['id'], $day) !== null) {
                    json_error('You already claimed a voucher today. Come back tomorrow.', 409);
                }
                // otherwise the random code collided: loop and try a new code
            }
        }
        if ($newId === null) {
            json_error('Could not create a voucher. Please try again.', 500);
        }

        $v = run_query('SELECT * FROM vouchers WHERE id = ?', [$newId])->fetch();
        json_out(with_minutes($v), 201);

    default:
        json_error('Method not allowed.', 405);
}
