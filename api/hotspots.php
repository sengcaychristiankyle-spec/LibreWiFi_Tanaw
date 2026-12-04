<?php
// HOTSPOTS: full CRUD.
//   GET    /api/hotspots.php                 any logged-in user. ?q= &status= &page= &limit=
//   GET    /api/hotspots.php?id=1            any logged-in user
//   GET    /api/hotspots.php?usage=1         IT staff only: usage per hotspot (?date=YYYY-MM-DD optional)
//   POST   /api/hotspots.php                 IT staff only  { name, location, status }
//   PUT    /api/hotspots.php?id=1            IT staff only
//   DELETE /api/hotspots.php?id=1            IT staff only
require __DIR__ . '/_auth.php';
require __DIR__ . '/_rules.php';

const HOTSPOT_STATUSES = ['active', 'inactive', 'maintenance'];

switch (method()) {

    case 'GET':
        $me = require_login();
        $id = query_id();

        if ($id !== null) {
            $row = run_query('SELECT id, name, location, status FROM hotspots WHERE id = ?', [$id])->fetch();
            if (!$row) {
                json_error('Hotspot not found.', 404);
            }
            json_out($row);
        }

        // Usage per hotspot (IT staff only).
        if (isset($_GET['usage'])) {
            require_role('it_staff');
            $params = [];
            $join   = 'LEFT JOIN usage_sessions s ON s.hotspot_id = h.id';
            if (!empty($_GET['date'])) {
                $join    .= ' AND DATE(s.start_time) = ?';
                $params[] = (string)$_GET['date'];
            }
            $rows = run_query(
                "SELECT h.id, h.name, h.location, h.status,
                        COUNT(s.id) AS session_count,
                        COALESCE(SUM(s.minutes_used), 0) AS total_minutes,
                        COUNT(DISTINCT v.resident_id) AS unique_residents
                 FROM hotspots h
                 $join
                 LEFT JOIN vouchers v ON v.id = s.voucher_id
                 GROUP BY h.id
                 ORDER BY h.name",
                $params
            )->fetchAll();
            json_out(['data' => $rows]);
        }

        // Search / filter + pagination.
        [$page, $limit, $offset] = page_params();
        $where  = ' WHERE 1 = 1';
        $params = [];
        if (!empty($_GET['q'])) {
            $where   .= ' AND (name LIKE ? OR location LIKE ?)';
            $like     = like_term((string)$_GET['q']);
            $params[] = $like;
            $params[] = $like;
        }
        if (!empty($_GET['status'])) {
            $where   .= ' AND status = ?';
            $params[] = check_enum($_GET['status'], HOTSPOT_STATUSES, 'status');
        }
        $total = (int)run_query('SELECT COUNT(*) FROM hotspots' . $where, $params)->fetchColumn();
        $rows  = run_query(
            'SELECT id, name, location, status FROM hotspots' . $where . ' ORDER BY name LIMIT ? OFFSET ?',
            array_merge($params, [$limit, $offset])
        )->fetchAll();
        json_out(paged_response($rows, $total, $page, $limit));

    case 'POST':
        require_role('it_staff');
        $in       = read_json();
        $name     = trim((string)($in['name'] ?? ''));
        $location = trim((string)($in['location'] ?? ''));
        $status   = check_enum($in['status'] ?? 'active', HOTSPOT_STATUSES, 'status');
        if ($name === '' || mb_strlen($name) > 100) {
            json_error('Name is required (max 100 characters).', 422);
        }
        if ($location === '' || mb_strlen($location) > 150) {
            json_error('Location is required (max 150 characters).', 422);
        }
        run_query('INSERT INTO hotspots (name, location, status) VALUES (?, ?, ?)', [$name, $location, $status]);
        json_out([
            'id' => (int)db()->lastInsertId(), 'name' => $name, 'location' => $location, 'status' => $status,
        ], 201);

    case 'PUT':
        require_role('it_staff');
        $id = query_id();
        if ($id === null) {
            json_error('id is required.', 400);
        }
        $row = run_query('SELECT id, name, location, status FROM hotspots WHERE id = ?', [$id])->fetch();
        if (!$row) {
            json_error('Hotspot not found.', 404);
        }
        $in       = read_json();
        $name     = trim((string)($in['name'] ?? $row['name']));
        $location = trim((string)($in['location'] ?? $row['location']));
        $status   = check_enum($in['status'] ?? $row['status'], HOTSPOT_STATUSES, 'status');
        if ($name === '' || mb_strlen($name) > 100) {
            json_error('Name is required (max 100 characters).', 422);
        }
        if ($location === '' || mb_strlen($location) > 150) {
            json_error('Location is required (max 150 characters).', 422);
        }
        run_query('UPDATE hotspots SET name = ?, location = ?, status = ? WHERE id = ?', [$name, $location, $status, $id]);
        json_out(['id' => $id, 'name' => $name, 'location' => $location, 'status' => $status]);

    case 'DELETE':
        require_role('it_staff');
        $id = query_id();
        if ($id === null) {
            json_error('id is required.', 400);
        }
        $stmt = run_query('DELETE FROM hotspots WHERE id = ?', [$id]);
        if ($stmt->rowCount() === 0) {
            json_error('Hotspot not found.', 404);
        }
        json_out(['ok' => true]);

    default:
        json_error('Method not allowed.', 405);
}
