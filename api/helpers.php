<?php
require_once __DIR__ . '/_db.php';

function check_hours($h): void {
  if (!is_numeric($h) || $h <= 0 || $h > 24)
    json_out(['error' => 'Hours must be more than 0 and at most 24'], 422);
}

function check_rate($r): void {
  if (!is_numeric($r) || $r <= 0)
    json_out(['error' => 'Hourly rate must be more than 0'], 422);
}

// Returns the project only if it belongs to this freelancer, otherwise 404
function own_project($id, $freelancerId) {
  $st = db()->prepare('SELECT * FROM projects WHERE id = ? AND freelancer_id = ?');
  $st->execute([$id, $freelancerId]);
  $p = $st->fetch();
  if (!$p) json_out(['error' => 'Project not found'], 404);
  return $p;
}