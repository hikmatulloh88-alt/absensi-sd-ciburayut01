<?php
/**
 * Endpoint penerima sinkronisasi Web Service Dapodik (Bridge 1-Klik / API Eksternal).
 * Autentikasi menggunakan Bearer Token atau header X-SICIBU-Token per school_id.
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed. Gunakan POST JSON.']);
    exit;
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/dapodik_ws.php';

if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Koneksi database tidak tersedia.']);
    exit;
}

$extractToken = static function (): string {
    $candidates = [];
    if (!empty($_SERVER['HTTP_X_SICIBU_TOKEN'])) {
        $candidates[] = (string)$_SERVER['HTTP_X_SICIBU_TOKEN'];
    }
    foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $k) {
        if (!empty($_SERVER[$k])) {
            $candidates[] = (string)$_SERVER[$k];
        }
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $hk => $hv) {
            $lk = strtolower((string)$hk);
            if ($lk === 'x-sicibu-token' || $lk === 'authorization') {
                $candidates[] = (string)$hv;
            }
        }
    }
    foreach ($candidates as $raw) {
        $raw = trim($raw);
        if (stripos($raw, 'Bearer ') === 0) {
            return trim(substr($raw, 7));
        }
        if ($raw !== '') {
            return $raw;
        }
    }
    return '';
};

$token = $extractToken();
if ($token === '') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Token autentikasi SICIBU tidak ditemukan.']);
    exit;
}

$cfg = dapodik_ws_find_by_ingest_token($koneksi, $token);
if (!$cfg) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Token API Sinkron SICIBU tidak valid.']);
    exit;
}

$schoolId = max(1, (int)$cfg['school_id']);
$rawBody = file_get_contents('php://input');
if ($rawBody === false || trim($rawBody) === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Body JSON kosong.']);
    exit;
}

$payload = json_decode($rawBody, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Format JSON tidak valid.']);
    exit;
}

$postedNpsn = preg_replace('/[^0-9A-Za-z]/', '', trim((string)($payload['npsn'] ?? '')));
$cfgNpsn = preg_replace('/[^0-9A-Za-z]/', '', trim((string)($cfg['npsn'] ?? '')));
if ($postedNpsn !== '' && $cfgNpsn !== '' && $postedNpsn !== $cfgNpsn) {
    http_response_code(422);
    echo json_encode([
        'ok'    => false,
        'error' => "NPSN tidak cocok dengan pengaturan sekolah di SICIBU (terdaftar: {$cfgNpsn}, dikirim: {$postedNpsn}).",
    ]);
    exit;
}

$action = strtolower(trim((string)($payload['action'] ?? 'sync')));
if ($action === 'ping') {
    echo json_encode([
        'ok'        => true,
        'school_id' => $schoolId,
        'npsn'      => $cfgNpsn,
        'message'   => 'Koneksi SICIBU Web Service siap menerima sinkronisasi Dapodik.',
    ]);
    exit;
}

try {
    $result = dapodik_ws_apply_bundle($koneksi, $schoolId, $payload, 'bridge_1klik', null);
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('[dapodik_ws ingest] ' . $e->getMessage());
    dapodik_ws_record_log($koneksi, $schoolId, 'bridge_1klik', 'all', 'error', [], 'Error sinkronisasi: ' . $e->getMessage(), null);
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Terjadi kesalahan saat memproses sinkronisasi ke database.']);
}
