<?php
// USAGE SESSIONS: full CRUD + KEY FEATURE (part 2): a session is refused once the day's minutes are used up.
//   GET    /api/sessions.php          IT staff: all. Resident: only their own.
//                                     ?q= &hotspot_id= &voucher_id= &date= &page= &limit=
//   GET    /api/sessions.php?id=1     same visibility rules
//   POST   /api/sessions.php          resident (own voucher) or IT staff { voucher_id, hotspot_id, minutes_used, start_time?, status? }
//   PUT    /api/sessions.php?id=1     IT staff only
//   DELETE /api/sessions.php?id=1     IT staff only
require __DIR__ . '/_auth.php';
require __DIR__ . '/_rules.php';

const SESSION_STATUSES = ['active', 'ended'];

const SESSION_FROM = ' FROM usage_sessions s
                       JOIN vouchers v ON v.id = s.voucher_id
                       JOIN hotspots h ON h.id = s.hotspot_id
                       JOIN users u ON u.id = v.resident_id';

const SESSION_SELECT = 'SELECT s.id, s.voucher_id, s.hotspot_id, s.start_time, s.minutes_used, s.status,
                               v.code AS voucher_code, v.minutes AS voucher_minutes,
                               h.name AS hotspot_name, u.full_name AS resident_name';

switch (method()) {

    case 'GET':
        $me = require_login();
        $id = query_id();

        // Residents only ever see sessions on their own vouchers.
        $where  = ' WHERE 1 = 1';
        $params = [];
        if ($me['role'] === 'resident') {
            $where   .= ' AND v.resident_id = ?';
            $params[] = (int)$me['id'];
        }

        if ($id !== null) {
            $row = run_query(SESSION_SELECT . SESSION_FROM . $where . ' AND s.id = ?', array_merge($params, [$id]))->fetch();
            if (!$row) {
                json_error('Session not found.', 404);
            }
            json_out($row);
        }

        if (!empty($_GET['q'])) {
            $where   .= ' AND (v.code LIKE ? OR h.name LIKE ? OR u.full_name LIKE ?)';
            $like     = like_term((string)$_GET['q']);
            array_push($params, $like, $like, $like);
        }
        if (!empty($_GET['hotspot_id'])) {
            $where   .= ' AND s.hotspot_id = ?';
            $params[] = check_int($_GET['hotspot_id'], 'hotspot_id', 1, PHP_INT_MAX);
        }
        if (!empty($_GET['voucher_id'])) {
            $where   .= ' AND s.voucher_id = ?';
            $params[] = check_int($_GET['voucher_id'], 'voucher_id', 1, PHP_INT_MAX);
        }
        if (!empty($_GET['date'])) {
            $where   .= ' AND DATE(s.start_time) = ?';
            $params[] = (string)$_GET['date'];
        }

        [$page, $limit, $offset] = page_params();
        $total = (int)run_query('SELECT COUNT(*)' . SESSION_FROM . $where, $params)->fetchColumn();
        $rows  = run_query(
            SESSION_SELECT . SESSION_FROM . $where . ' ORDER BY s.start_time DESC, s.id DESC LIMIT ? OFFSET ?',
            array_merge($params, [$limit, $offset])
        )->fetchAll();
        json_out(paged_response($rows, $total, $page, $limit));

    case 'POST':
        $me = require_role('resident', 'it_staff');
        $in = read_json();

        $voucherId = check_int($in['voucher_id'] ?? null, 'voucher_id', 1, PHP_INT_MAX);
        $hotspotId = check_int($in['hotspot_id'] ?? null, 'hotspot_id', 1, PHP_INT_MAX);
        $requested = check_int($in['minutes_used'] ?? 0, 'minutes_used', 0, 1440);
        $status    = check_enum(value_or($in, 'status', 'ended'), SESSION_STATUSES, 'status');
        $start     = check_datetime(value_or($in, 'start_time', now_str()), 'start_time');

        // The checks and the insert run in ONE transaction, with the voucher row locked,
        // so two requests at the same moment cannot both squeeze past the limit.
        db()->beginTransaction();

        $voucher = run_query('SELECT * FROM vouchers WHERE id = ? FOR UPDATE', [$voucherId])->fetch();
        // A resident asking for someone else's voucher gets the same answer as a missing one.
        if (!$voucher || ($me['role'] === 'resident' && (int)$voucher['resident_id'] !== (int)$me['id'])) {
            fail('Voucher not found.', 404);
        }

        if ($problem = voucher_problem($voucher)) {
            fail($problem, 403);
        }

        $hotspot = run_query('SELECT * FROM hotspots WHERE id = ?', [$hotspotId])->fetch();
        if (!$hotspot) {
            fail('Hotspot not found.', 404);
        }
        if ($problem = hotspot_problem($hotspot)) {
            fail($problem, 409);
        }

        // KEY RULE: refuse the session when the day's minutes are all used up.
        $used = voucher_used_minutes($voucherId);
        $left = (int)$voucher['minutes'] - $used;
        if ($left <= 0) {
            fail('No more minutes for today.', 403, ['minutes_left' => 0]);
        }

        // Never allow the total to go over the allowance: trim the request to what is left.
        $granted = min($requested, $left);
        run_query(
            'INSERT INTO usage_sessions (voucher_id, hotspot_id, start_time, minutes_used, status) VALUES (?, ?, ?, ?, ?)',
            [$voucherId, $hotspotId, $start, $granted, $status]
        );
        $newId = (int)db()->lastInsertId();
        db()->commit();

        $row = run_query(SESSION_SELECT . SESSION_FROM . ' WHERE s.id = ?', [$newId])->fetch();
        $row['minutes_left'] = $left - $granted;
        $row['capped']       = $granted < $requested;
        json_out($row, 201);

    case 'PUT':
        require_role('it_staff');
        $id = query_id();
        if ($id === null) {
            json_error('id is required.', 400);
        }
        $in = read_json();

        db()->beginTransaction();

        $session = run_query('SELECT * FROM usage_sessions WHERE id = ?', [$id])->fetch();
        if (!$session) {
            fail('Session not found.', 404);
        }
        // Lock the voucher so the minutes total cannot change while we check it.
        $voucher = run_query('SELECT * FROM vouchers WHERE id = ? FOR UPDATE', [(int)$session['voucher_id']])->fetch();

        $hotspotId = check_int($in['hotspot_id'] ?? (int)$session['hotspot_id'], 'hotspot_id', 1, PHP_INT_MAX);
        $minutes   = check_int($in['minutes_used'] ?? (int)$session['minutes_used'], 'minutes_used', 0, 1440);
        $status    = check_enum($in['status'] ?? $session['status'], SESSION_STATUSES, 'status');
        $start     = check_datetime($in['start_time'] ?? $session['start_time'], 'start_time');

        if (!run_query('SELECT id FROM hotspots WHERE id = ?', [$hotspotId])->fetch()) {
            fail('Hotspot not found.', 404);
        }

        // Same rule as POST: the voucher's total can never go over its minutes.
        $others  = voucher_used_minutes((int)$voucher['id'], $id);
        $maxHere = (int)$voucher['minutes'] - $others;
        if ($minutes > $maxHere) {
            fail("minutes_used cannot be more than $maxHere for this voucher.", 422, ['max_minutes' => max(0, $maxHere)]);
        }

        run_query(
            'UPDATE usage_sessions SET hotspot_id = ?, start_time = ?, minutes_used = ?, status = ? WHERE id = ?',
            [$hotspotId, $start, $minutes, $status, $id]
        );
        db()->commit();

        $row = run_query(SESSION_SELECT . SESSION_FROM . ' WHERE s.id = ?', [$id])->fetch();
        json_out($row);

    case 'DELETE':
        require_role('it_staff');
        $id = query_id();
        if ($id === null) {
            json_error('id is required.', 400);
        }
        $stmt = run_query('DELETE FROM usage_sessions WHERE id = ?', [$id]);
        if ($stmt->rowCount() === 0) {
            json_error('Session not found.', 404);
        }
        json_out(['ok' => true]);

    default:
        json_error('Method not allowed.', 405);
}
