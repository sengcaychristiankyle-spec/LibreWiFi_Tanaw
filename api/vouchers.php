<?php
// VOUCHERS: full CRUD.
// Residents CLAIM their own voucher through claim.php. Here they can only READ their own.
//   GET    /api/vouchers.php            IT staff: all. Resident: only their own. ?q= &status= &page= &limit=
//   GET    /api/vouchers.php?id=1       same visibility rules
//   POST   /api/vouchers.php            IT staff only { resident_id, minutes?, expiry?, claim_date?, status?, code? }
//   PUT    /api/vouchers.php?id=1       IT staff only { minutes?, expiry?, status? }
//   DELETE /api/vouchers.php?id=1       IT staff only
require __DIR__ . '/_auth.php';
require __DIR__ . '/_rules.php';

const VOUCHER_STATUSES = ['active', 'expired', 'revoked'];

// Columns shared by the list and the single-voucher read.
const VOUCHER_SELECT = "v.id, v.code, v.minutes, v.expiry, v.resident_id, v.claim_date, v.status,
                        u.full_name AS resident_name,
                        (SELECT COALESCE(SUM(s.minutes_used), 0) FROM usage_sessions s WHERE s.voucher_id = v.id) AS used_minutes";

switch (method()) {

    case 'GET':
        $me = require_login();
        $id = query_id();

        // Residents are always limited to their own rows, whatever the URL says.
        $where  = ' WHERE 1 = 1';
        $params = [];
        if ($me['role'] === 'resident') {
            $where   .= ' AND v.resident_id = ?';
            $params[] = (int)$me['id'];
        }

        if ($id !== null) {
            $row = run_query(
                'SELECT ' . VOUCHER_SELECT . ' FROM vouchers v JOIN users u ON u.id = v.resident_id' . $where . ' AND v.id = ?',
                array_merge($params, [$id])
            )->fetch();
            if (!$row) {
                json_error('Voucher not found.', 404);   // also returned for another resident's voucher
            }
            json_out(with_minutes($row));
        }

        if (!empty($_GET['q'])) {
            $where   .= ' AND (v.code LIKE ? OR u.full_name LIKE ?)';
            $like     = like_term((string)$_GET['q']);
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($_GET['status'])) {
            $where   .= ' AND v.status = ?';
            $params[] = check_enum($_GET['status'], VOUCHER_STATUSES, 'status');
        }
        if (!empty($_GET['date'])) {
            $where   .= ' AND v.claim_date = ?';
            $params[] = (string)$_GET['date'];
        }

        [$page, $limit, $offset] = page_params();
        $from  = ' FROM vouchers v JOIN users u ON u.id = v.resident_id';
        $total = (int)run_query('SELECT COUNT(*)' . $from . $where, $params)->fetchColumn();
        $rows  = run_query(
            'SELECT ' . VOUCHER_SELECT . $from . $where . ' ORDER BY v.claim_date DESC, v.id DESC LIMIT ? OFFSET ?',
            array_merge($params, [$limit, $offset])
        )->fetchAll();
        json_out(paged_response(array_map('with_minutes', $rows), $total, $page, $limit));

    case 'POST':
        require_role('it_staff');
        $in = read_json();

        $residentId = check_int($in['resident_id'] ?? null, 'resident_id', 1, PHP_INT_MAX);
        $resident   = run_query('SELECT id, role FROM users WHERE id = ?', [$residentId])->fetch();
        if (!$resident || $resident['role'] !== 'resident') {
            json_error('resident_id must be an existing resident.', 422);
        }

        $claimDate = (string)value_or($in, 'claim_date', today());
        $d = DateTime::createFromFormat('Y-m-d', $claimDate);
        if (!$d || $d->format('Y-m-d') !== $claimDate) {
            json_error('claim_date must look like YYYY-MM-DD.', 422);
        }
        $minutes = check_int(value_or($in, 'minutes', DAILY_MINUTES), 'minutes', 1, 1440);
        $expiry  = check_datetime(value_or($in, 'expiry', $claimDate . ' 23:59:59'), 'expiry');
        $status  = check_enum(value_or($in, 'status', 'active'), VOUCHER_STATUSES, 'status');
        $code    = strtoupper(trim((string)value_or($in, 'code', '')));
        if ($code === '') {
            $code = generate_code();
        } elseif (!preg_match('/^[A-Z0-9-]{4,20}$/', $code)) {
            json_error('code must be 4 to 20 letters, numbers or dashes.', 422);
        }

        // RULE: one voucher per resident per day (the UNIQUE key in the database is the backup guard).
        if (voucher_for_day($residentId, $claimDate) !== null) {
            json_error('This resident already has a voucher for that day.', 409);
        }

        try {
            run_query(
                'INSERT INTO vouchers (code, minutes, expiry, resident_id, claim_date, status) VALUES (?, ?, ?, ?, ?, ?)',
                [$code, $minutes, $expiry, $residentId, $claimDate, $status]
            );
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                json_error('That code or day is already taken for this resident.', 409);
            }
            throw $e;
        }
        $newId = (int)db()->lastInsertId();
        $row   = run_query(
            'SELECT ' . VOUCHER_SELECT . ' FROM vouchers v JOIN users u ON u.id = v.resident_id WHERE v.id = ?',
            [$newId]
        )->fetch();
        json_out(with_minutes($row), 201);

    case 'PUT':
        require_role('it_staff');
        $id = query_id();
        if ($id === null) {
            json_error('id is required.', 400);
        }
        $row = run_query('SELECT * FROM vouchers WHERE id = ?', [$id])->fetch();
        if (!$row) {
            json_error('Voucher not found.', 404);
        }
        $in      = read_json();
        $minutes = check_int($in['minutes'] ?? (int)$row['minutes'], 'minutes', 1, 1440);
        $expiry  = check_datetime($in['expiry'] ?? $row['expiry'], 'expiry');
        $status  = check_enum($in['status'] ?? $row['status'], VOUCHER_STATUSES, 'status');

        $used = voucher_used_minutes($id);
        if ($minutes < $used) {
            json_error("minutes cannot be lower than the $used minutes already used.", 422);
        }
        run_query(
            'UPDATE vouchers SET minutes = ?, expiry = ?, status = ? WHERE id = ?',
            [$minutes, $expiry, $status, $id]
        );
        $fresh = run_query(
            'SELECT ' . VOUCHER_SELECT . ' FROM vouchers v JOIN users u ON u.id = v.resident_id WHERE v.id = ?',
            [$id]
        )->fetch();
        json_out(with_minutes($fresh));

    case 'DELETE':
        require_role('it_staff');
        $id = query_id();
        if ($id === null) {
            json_error('id is required.', 400);
        }
        $stmt = run_query('DELETE FROM vouchers WHERE id = ?', [$id]);
        if ($stmt->rowCount() === 0) {
            json_error('Voucher not found.', 404);
        }
        json_out(['ok' => true]);

    default:
        json_error('Method not allowed.', 405);
}
