<?php
require __DIR__ . '/_auth.php';

if (method() !== 'GET') {
    json_error('Method not allowed.', 405);
}

require_role('it_staff');

[$page, $limit, $offset] = page_params();
$where = " WHERE role = 'resident'";
$params = [];
if (!empty($_GET['q'])) {
    $where .= ' AND (full_name LIKE ? OR email LIKE ?)';
    $like = like_term((string)$_GET['q']);
    $params[] = $like;
    $params[] = $like;
}

$total = (int)run_query('SELECT COUNT(*) FROM users' . $where, $params)->fetchColumn();
$rows = run_query(
    'SELECT id, full_name, email FROM users' . $where . ' ORDER BY full_name LIMIT ? OFFSET ?',
    array_merge($params, [$limit, $offset])
)->fetchAll();

json_out(paged_response($rows, $total, $page, $limit));
