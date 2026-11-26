<?php
date_default_timezone_set('Asia/Manila');
session_start();
header('Content-Type: application/json');

function respond($data, $code = 200) {
  http_response_code($code);
  echo json_encode($data);
  exit;
}
function requireLogin() {
  if (empty($_SESSION['user'])) respond(['error' => 'Not logged in'], 401);
  return $_SESSION['user'];
}
function requireRole($role) {
  $u = requireLogin();
  if ($u['role'] !== $role) respond(['error' => 'Forbidden'], 403);
  return $u;
}
function body() {
  return json_decode(file_get_contents('php://input'), true) ?? [];
}