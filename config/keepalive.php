<?php
require_once __DIR__ . '/session_helper.php';
app_session_boot();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'logged_out' => true]);
    exit;
}

$_SESSION['_keepalive_ts'] = time();
$bospCsrf = '';
if (!empty($_SESSION['bosp_csrf_token'])) {
    $bospCsrf = (string)$_SESSION['bosp_csrf_token'];
}
session_write_close();

echo json_encode([
    'ok'        => true,
    'ts'        => time(),
    'bosp_csrf' => $bospCsrf,
]);
