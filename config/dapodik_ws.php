<?php
/**
 * Web Service Dapodik Lokal Integration Helper & Sync Engine (Multi-School SaaS Ready).
 *
 * Fitur ini menggunakan jalur Web Service Lokal resmi Dapodik (read-only: getSekolah,
 * getGtk/getPTK, getRombonganBelajar, getPesertaDidik) memakai Token milik sekolah sendiri.
 */

require_once __DIR__ . '/dapodik.php';

if (!function_exists('dapodik_ws_ensure_schema')) {
    function dapodik_ws_ensure_schema(mysqli $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            @mysqli_query(
                $db,
                "CREATE TABLE IF NOT EXISTS dapodik_ws_config (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    school_id INT UNSIGNED NOT NULL UNIQUE,
                    nama_koneksi VARCHAR(100) NOT NULL DEFAULT 'SICIBU',
                    npsn VARCHAR(30) NOT NULL DEFAULT '',
                    url_dapodik VARCHAR(255) NOT NULL DEFAULT 'http://localhost:5774',
                    dapodik_token VARCHAR(255) NOT NULL DEFAULT '',
                    sicibu_ingest_token VARCHAR(128) NOT NULL DEFAULT '',
                    last_sync_at DATETIME NULL DEFAULT NULL,
                    last_sync_mode VARCHAR(30) NULL DEFAULT NULL,
                    last_sync_status VARCHAR(30) NULL DEFAULT NULL,
                    last_sync_summary TEXT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    KEY idx_dws_ingest_token (sicibu_ingest_token)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );

            @mysqli_query(
                $db,
                "CREATE TABLE IF NOT EXISTS dapodik_ws_logs (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    school_id INT UNSIGNED NOT NULL,
                    mode VARCHAR(30) NOT NULL DEFAULT 'bridge',
                    endpoint VARCHAR(50) NOT NULL DEFAULT 'all',
                    status ENUM('success','error') NOT NULL DEFAULT 'success',
                    jml_sekolah INT UNSIGNED NOT NULL DEFAULT 0,
                    jml_guru INT UNSIGNED NOT NULL DEFAULT 0,
                    jml_rombel INT UNSIGNED NOT NULL DEFAULT 0,
                    jml_siswa INT UNSIGNED NOT NULL DEFAULT 0,
                    pesan TEXT NULL,
                    created_by INT UNSIGNED NULL DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    KEY idx_dws_logs_sch (school_id, id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (Throwable $e) {
            error_log('[dapodik_ws_ensure_schema] ' . $e->getMessage());
        }
    }
}

if (!function_exists('dapodik_ws_generate_token')) {
    function dapodik_ws_generate_token(): string
    {
        try {
            return bin2hex(random_bytes(32));
        } catch (Throwable $e) {
            return hash('sha256', uniqid('sicibu_dws_', true) . mt_rand());
        }
    }
}

if (!function_exists('dapodik_ws_get_config')) {
    function dapodik_ws_get_config(mysqli $db, int $schoolId): array
    {
        dapodik_ws_ensure_schema($db);
        $schoolId = max(1, $schoolId);
        $row = null;

        try {
            $st = @mysqli_prepare($db, "SELECT * FROM dapodik_ws_config WHERE school_id = ? LIMIT 1");
            if ($st) {
                mysqli_stmt_bind_param($st, 'i', $schoolId);
                mysqli_stmt_execute($st);
                $res = mysqli_stmt_get_result($st);
                $row = $res ? mysqli_fetch_assoc($res) : null;
                mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
            error_log('[dapodik_ws_get_config select] ' . $e->getMessage());
        }

        if ($row) {
            if (trim((string)($row['sicibu_ingest_token'] ?? '')) === '') {
                $newTok = dapodik_ws_generate_token();
                try {
                    $up = @mysqli_prepare($db, "UPDATE dapodik_ws_config SET sicibu_ingest_token = ? WHERE school_id = ?");
                    if ($up) {
                        mysqli_stmt_bind_param($up, 'si', $newTok, $schoolId);
                        mysqli_stmt_execute($up);
                        mysqli_stmt_close($up);
                        $row['sicibu_ingest_token'] = $newTok;
                    }
                } catch (Throwable $e) {
                }
            }
            return $row;
        }

        $defaultNpsn = '';
        try {
            if (function_exists('app_current_school')) {
                $sch = app_current_school($db);
                $defaultNpsn = trim((string)($sch['npsn'] ?? ''));
            }
        } catch (Throwable $e) {
        }

        $tok = dapodik_ws_generate_token();
        $row = [
            'school_id'           => $schoolId,
            'nama_koneksi'        => 'SICIBU',
            'npsn'                => $defaultNpsn,
            'url_dapodik'         => 'http://localhost:5774',
            'dapodik_token'       => '',
            'sicibu_ingest_token' => $tok,
            'last_sync_at'        => null,
            'last_sync_mode'      => null,
            'last_sync_status'    => null,
            'last_sync_summary'   => null,
        ];

        try {
            $ins = @mysqli_prepare(
                $db,
                "INSERT IGNORE INTO dapodik_ws_config (school_id, nama_koneksi, npsn, url_dapodik, dapodik_token, sicibu_ingest_token)
                 VALUES (?, ?, ?, ?, '', ?)"
            );
            if ($ins) {
                mysqli_stmt_bind_param(
                    $ins,
                    'issss',
                    $schoolId,
                    $row['nama_koneksi'],
                    $row['npsn'],
                    $row['url_dapodik'],
                    $row['sicibu_ingest_token']
                );
                mysqli_stmt_execute($ins);
                mysqli_stmt_close($ins);
            }
        } catch (Throwable $e) {
            error_log('[dapodik_ws_get_config insert] ' . $e->getMessage());
        }

        return $row;
    }
}

if (!function_exists('dapodik_ws_save_config')) {
    function dapodik_ws_save_config(mysqli $db, int $schoolId, array $input): bool
    {
        $cfg = dapodik_ws_get_config($db, $schoolId);
        $nama = trim((string)($input['nama_koneksi'] ?? $cfg['nama_koneksi'] ?? 'SICIBU'));
        if ($nama === '') {
            $nama = 'SICIBU';
        }
        $nama = mb_substr($nama, 0, 100);

        $npsn = preg_replace('/[^0-9A-Za-z]/', '', trim((string)($input['npsn'] ?? $cfg['npsn'] ?? '')));
        $url = rtrim(trim((string)($input['url_dapodik'] ?? $cfg['url_dapodik'] ?? 'http://localhost:5774')), '/');
        if ($url === '') {
            $url = 'http://localhost:5774';
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'http://' . $url;
        }
        $token = trim((string)($input['dapodik_token'] ?? $cfg['dapodik_token'] ?? ''));

        try {
            $st = mysqli_prepare(
                $db,
                "UPDATE dapodik_ws_config
                 SET nama_koneksi = ?, npsn = ?, url_dapodik = ?, dapodik_token = ?
                 WHERE school_id = ?"
            );
            if (!$st) {
                return false;
            }
            mysqli_stmt_bind_param($st, 'ssssi', $nama, $npsn, $url, $token, $schoolId);
            $ok = mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            return (bool)$ok;
        } catch (Throwable $e) {
            error_log('[dapodik_ws_save_config] ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('dapodik_ws_regenerate_ingest_token')) {
    function dapodik_ws_regenerate_ingest_token(mysqli $db, int $schoolId): string
    {
        dapodik_ws_get_config($db, $schoolId);
        $tok = dapodik_ws_generate_token();
        try {
            $st = mysqli_prepare($db, "UPDATE dapodik_ws_config SET sicibu_ingest_token = ? WHERE school_id = ?");
            if ($st) {
                mysqli_stmt_bind_param($st, 'si', $tok, $schoolId);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
            error_log('[dapodik_ws_regenerate_ingest_token] ' . $e->getMessage());
        }
        return $tok;
    }
}

if (!function_exists('dapodik_ws_find_by_ingest_token')) {
    function dapodik_ws_find_by_ingest_token(mysqli $db, string $bearerToken): ?array
    {
        dapodik_ws_ensure_schema($db);
        $tok = trim($bearerToken);
        if (strlen($tok) < 32) {
            return null;
        }

        try {
            $q = @mysqli_query($db, "SELECT * FROM dapodik_ws_config WHERE sicibu_ingest_token <> ''");
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $cand = trim((string)($r['sicibu_ingest_token'] ?? ''));
                    if ($cand !== '' && hash_equals($cand, $tok)) {
                        return $r;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[dapodik_ws_find_by_ingest_token] ' . $e->getMessage());
        }
        return null;
    }
}

if (!function_exists('dapodik_ws_is_local_host_url')) {
    function dapodik_ws_is_local_host_url(string $url): bool
    {
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
        if ($host === '' || $host === 'localhost' || $host === '127.0.0.1' || $host === '::1') {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('dapodik_ws_server_is_local')) {
    function dapodik_ws_server_is_local(): bool
    {
        $srv = strtolower((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost'));
        $host = preg_replace('/:\d+$/', '', $srv);
        return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }
}

if (!function_exists('dapodik_ws_normalize_rows')) {
    /**
     * Ekstrak daftar record `rows` dari berbagai bentuk respons JSON Dapodik WebService.
     */
    function dapodik_ws_normalize_rows($decoded): array
    {
        if (!is_array($decoded)) {
            return [];
        }
        if (isset($decoded['rows']) && is_array($decoded['rows'])) {
            return array_values(array_filter($decoded['rows'], 'is_array'));
        }
        if (isset($decoded['results']) && is_array($decoded['results'])) {
            return array_values(array_filter($decoded['results'], 'is_array'));
        }
        if (isset($decoded['data']) && is_array($decoded['data'])) {
            if (isset($decoded['data']['rows']) && is_array($decoded['data']['rows'])) {
                return array_values(array_filter($decoded['data']['rows'], 'is_array'));
            }
            if (array_keys($decoded['data']) === range(0, count($decoded['data']) - 1)) {
                return array_values(array_filter($decoded['data'], 'is_array'));
            }
            return [$decoded['data']];
        }
        if ($decoded && array_keys($decoded) === range(0, count($decoded) - 1)) {
            return array_values(array_filter($decoded, 'is_array'));
        }
        if (isset($decoded['nama']) || isset($decoded['npsn']) || isset($decoded['peserta_didik_id']) || isset($decoded['ptk_id'])) {
            return [$decoded];
        }
        return [];
    }
}

if (!function_exists('dapodik_ws_field')) {
    /**
     * Ambil nilai field JSON secara case-insensitive dari daftar alias key Dapodik.
     */
    function dapodik_ws_field(array $row, array $aliases, string $default = ''): string
    {
        static $lowerCache = [];
        $hash = md5(implode('|', array_keys($row)));
        if (!isset($lowerCache[$hash])) {
            $map = [];
            foreach ($row as $k => $v) {
                $lk = strtolower(trim((string)$k));
                if (!isset($map[$lk])) {
                    $map[$lk] = $k;
                }
            }
            if (count($lowerCache) > 120) {
                $lowerCache = [];
            }
            $lowerCache[$hash] = $map;
        }
        $keyMap = $lowerCache[$hash];

        foreach ($aliases as $alias) {
            $lk = strtolower(trim($alias));
            $val = null;
            if (array_key_exists($alias, $row)) {
                $val = $row[$alias];
            } elseif (isset($keyMap[$lk])) {
                $val = $row[$keyMap[$lk]];
            }
            if ($val !== null && !is_array($val) && !is_object($val)) {
                $s = trim((string)$val);
                if ($s !== '' && strtolower($s) !== 'null') {
                    return $s;
                }
            }
        }
        return $default;
    }
}

if (!function_exists('dapodik_ws_fetch_endpoint')) {
    /**
     * Memanggil endpoint Web Service Dapodik langsung (cocok untuk server lokal/LAN atau Tunnel HTTPS).
     */
    function dapodik_ws_fetch_endpoint(string $baseUrl, string $endpoint, string $npsn, string $token): array
    {
        $baseUrl = rtrim(trim($baseUrl), '/');
        $npsn = trim($npsn);
        if ($baseUrl === '' || $npsn === '' || $token === '') {
            return ['ok' => false, 'error' => 'URL Dapodik, NPSN, dan Token Web Service wajib diisi.', 'rows' => []];
        }

        // Blokir metadata cloud agar aman dari SSRF, dan beri penjelasan jika hosting memanggil localhost
        $host = strtolower((string)(parse_url($baseUrl, PHP_URL_HOST) ?? ''));
        if ($host === '169.254.169.254' || $host === 'metadata.google.internal') {
            return ['ok' => false, 'error' => 'Alamat host tidak diizinkan.', 'rows' => []];
        }
        if (dapodik_ws_is_local_host_url($baseUrl) && !dapodik_ws_server_is_local()) {
            return [
                'ok'    => false,
                'error' => 'Server hosting internet tidak bisa langsung menghubungi "' . $host . '" di laptop operator. Gunakan tombol Unduh Sinkron 1-Klik (.bat) di laptop operator atau isi URL Tunnel HTTPS.',
                'rows'  => [],
            ];
        }

        $epClean = ltrim($endpoint, '/');
        if (stripos($epClean, 'webservice/') !== 0) {
            $epClean = 'WebService/' . $epClean;
        }
        $url = $baseUrl . '/' . $epClean . '?npsn=' . rawurlencode($npsn);

        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'Ekstensi PHP cURL belum aktif di server.', 'rows' => []];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $token,
                'Accept: application/json',
            ],
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $body === '') {
            return ['ok' => false, 'error' => 'Gagal menghubungi Web Service Dapodik (' . ($err ?: 'timeout/refused') . ').', 'rows' => []];
        }
        if ($code === 401 || $code === 403) {
            return ['ok' => false, 'error' => 'Token Web Service Dapodik ditolak (HTTP ' . $code . '). Periksa kembali Token di Pengaturan Dapodik.', 'rows' => []];
        }
        if ($code >= 400) {
            return ['ok' => false, 'error' => 'Server Dapodik membalas HTTP ' . $code . '.', 'rows' => []];
        }

        $decoded = json_decode((string)$body, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => 'Respons Dapodik bukan JSON yang valid.', 'rows' => []];
        }
        if (isset($decoded['success']) && $decoded['success'] === false) {
            $msg = (string)($decoded['message'] ?? $decoded['pesan'] ?? 'Permintaan ditolak oleh Web Service Dapodik.');
            return ['ok' => false, 'error' => $msg, 'rows' => []];
        }

        $rows = dapodik_ws_normalize_rows($decoded);
        return ['ok' => true, 'error' => '', 'rows' => $rows, 'raw' => $decoded];
    }
}

if (!function_exists('dapodik_ws_sync_sekolah')) {
    function dapodik_ws_sync_sekolah(mysqli $db, int $schoolId, array $rows): array
    {
        $rows = dapodik_ws_normalize_rows($rows);
        if (!$rows) {
            return ['processed' => 0, 'updated' => 0];
        }
        $r = $rows[0];
        $schoolId = max(1, $schoolId);

        $nama   = dapodik_ws_field($r, ['nama', 'nama_sekolah']);
        $npsn   = dapodik_ws_field($r, ['npsn']);
        $alamat = dapodik_ws_field($r, ['alamat_jalan', 'alamat']);
        $desa   = dapodik_ws_field($r, ['desa_kelurahan', 'desa', 'kelurahan']);
        $kec    = dapodik_ws_field($r, ['kecamatan']);
        $kab    = dapodik_ws_field($r, ['kabupaten_kota', 'kabupaten']);
        $prov   = dapodik_ws_field($r, ['provinsi']);
        $kdpos  = dapodik_ws_field($r, ['kode_pos']);
        $kepsek = dapodik_ws_field($r, ['kepala_sekolah', 'nama_kepala_sekolah']);
        $nipKs  = dapodik_ws_field($r, ['nip_kepala_sekolah', 'nip_kepsek']);

        $updated = 0;

        // 1) Sinkronkan tabel SaaS `schools`
        try {
            $qt = @mysqli_query($db, "SHOW TABLES LIKE 'schools'");
            if ($qt && mysqli_num_rows($qt) > 0) {
                $pairs = [
                    'nama_sekolah'       => $nama,
                    'npsn'               => $npsn,
                    'alamat'             => $alamat,
                    'desa_kelurahan'     => $desa,
                    'kecamatan'          => $kec,
                    'kabupaten_kota'     => $kab,
                    'provinsi'           => $prov,
                    'kepala_sekolah'     => $kepsek,
                    'nip_kepala_sekolah' => $nipKs,
                ];
                $sets = [];
                $vals = [];
                foreach ($pairs as $col => $val) {
                    if ($val !== '') {
                        $sets[] = "`$col` = ?";
                        $vals[] = $val;
                    }
                }
                if ($sets) {
                    $st = mysqli_prepare($db, "UPDATE schools SET " . implode(', ', $sets) . " WHERE id = ?");
                    if ($st) {
                        $types = str_repeat('s', count($vals)) . 'i';
                        $vals[] = $schoolId;
                        mysqli_stmt_bind_param($st, $types, ...$vals);
                        if (@mysqli_stmt_execute($st)) {
                            $updated = 1;
                        }
                        mysqli_stmt_close($st);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[dapodik_ws_sync_sekolah schools] ' . $e->getMessage());
        }

        // 2) Sinkronkan tabel legacy `sekolah`
        try {
            $qt2 = @mysqli_query($db, "SHOW TABLES LIKE 'sekolah'");
            if ($qt2 && mysqli_num_rows($qt2) > 0) {
                $cols = [];
                $qc = @mysqli_query($db, "SHOW COLUMNS FROM sekolah");
                if ($qc) {
                    while ($c = mysqli_fetch_assoc($qc)) {
                        $cols[$c['Field']] = true;
                    }
                }
                $mapLeg = [
                    'nama_sekolah'       => $nama,
                    'npsn'               => $npsn,
                    'alamat'             => $alamat,
                    'desa'               => $desa,
                    'kecamatan'          => $kec,
                    'kabupaten'          => $kab,
                    'provinsi'           => $prov,
                    'kode_pos'           => $kdpos,
                    'kepala_sekolah'     => $kepsek,
                    'nip_kepala_sekolah' => $nipKs,
                ];
                $sets = [];
                $vals = [];
                foreach ($mapLeg as $col => $val) {
                    if ($val !== '' && isset($cols[$col])) {
                        $sets[] = "`$col` = ?";
                        $vals[] = $val;
                    }
                }
                if ($sets) {
                    $where = isset($cols['school_id']) ? "WHERE school_id = ?" : "LIMIT 1";
                    $st = mysqli_prepare($db, "UPDATE sekolah SET " . implode(', ', $sets) . " $where");
                    if ($st) {
                        if (isset($cols['school_id'])) {
                            $types = str_repeat('s', count($vals)) . 'i';
                            $vals[] = $schoolId;
                        } else {
                            $types = str_repeat('s', count($vals));
                        }
                        mysqli_stmt_bind_param($st, $types, ...$vals);
                        if (@mysqli_stmt_execute($st)) {
                            $updated = 1;
                        }
                        mysqli_stmt_close($st);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[dapodik_ws_sync_sekolah sekolah] ' . $e->getMessage());
        }

        return ['processed' => 1, 'updated' => $updated];
    }
}

if (!function_exists('dapodik_ws_sync_guru')) {
    function dapodik_ws_sync_guru(mysqli $db, int $schoolId, array $rows): array
    {
        $rows = dapodik_ws_normalize_rows($rows);
        $schoolId = max(1, $schoolId);
        $stats = ['processed' => 0, 'inserted' => 0, 'updated' => 0, 'failed' => 0];
        if (!$rows) {
            return $stats;
        }

        $gCols = [];
        try {
            $qc = @mysqli_query($db, "SHOW COLUMNS FROM guru");
            if ($qc) {
                while ($c = mysqli_fetch_assoc($qc)) {
                    $gCols[$c['Field']] = true;
                }
            }
        } catch (Throwable $e) {
            return $stats;
        }
        $hasSch = isset($gCols['school_id']);

        foreach ($rows as $r) {
            $nama = dapodik_ws_field($r, ['nama', 'nama_ptk', 'nama_gtk']);
            if ($nama === '') {
                continue;
            }
            $stats['processed']++;

            $nip = dapodik_ws_field($r, ['nip']);
            $nuptk = dapodik_ws_field($r, ['nuptk']);
            $nik = dapodik_ws_field($r, ['nik']);
            $jkRaw = strtoupper(dapodik_ws_field($r, ['jenis_kelamin', 'jk'], 'L'));
            $jk = ($jkRaw === 'P' || strpos($jkRaw, 'PEREMPUAN') !== false) ? 'P' : 'L';
            $jenisPtk = dapodik_ws_field($r, ['jenis_ptk_id_str', 'jenis_ptk', 'jenis_ptk_str']);
            $tugas = dapodik_ws_field($r, ['tugas_tambahan', 'jabatan_ptk']);
            $jabatan = $tugas !== '' ? $tugas : $jenisPtk;
            $noHp = dapodik_ws_field($r, ['no_hp', 'nomor_telepon_hp', 'hp', 'no_telepon', 'telepon']);
            $alamat = dapodik_ws_field($r, ['alamat_jalan', 'alamat']);

            $idGuru = 0;
            foreach ([['nip', $nip], ['nuptk', $nuptk], ['nik', $nik]] as [$fld, $val]) {
                if ($val === '' || !isset($gCols[$fld])) {
                    continue;
                }
                try {
                    $sql = "SELECT id_guru FROM guru WHERE `$fld` = ?" . ($hasSch ? " AND school_id = ?" : "") . " LIMIT 1";
                    $st = mysqli_prepare($db, $sql);
                    if ($st) {
                        if ($hasSch) {
                            mysqli_stmt_bind_param($st, 'si', $val, $schoolId);
                        } else {
                            mysqli_stmt_bind_param($st, 's', $val);
                        }
                        mysqli_stmt_execute($st);
                        $res = mysqli_stmt_get_result($st);
                        if ($res && ($f = mysqli_fetch_assoc($res))) {
                            $idGuru = (int)$f['id_guru'];
                        }
                        mysqli_stmt_close($st);
                    }
                } catch (Throwable $e) {
                }
                if ($idGuru > 0) {
                    break;
                }
            }

            if ($idGuru === 0) {
                try {
                    $sql = "SELECT id_guru FROM guru WHERE LOWER(TRIM(nama)) = LOWER(TRIM(?))" . ($hasSch ? " AND school_id = ?" : "") . " LIMIT 1";
                    $st = mysqli_prepare($db, $sql);
                    if ($st) {
                        if ($hasSch) {
                            mysqli_stmt_bind_param($st, 'si', $nama, $schoolId);
                        } else {
                            mysqli_stmt_bind_param($st, 's', $nama);
                        }
                        mysqli_stmt_execute($st);
                        $res = mysqli_stmt_get_result($st);
                        if ($res && ($f = mysqli_fetch_assoc($res))) {
                            $idGuru = (int)$f['id_guru'];
                        }
                        mysqli_stmt_close($st);
                    }
                } catch (Throwable $e) {
                }
            }

            try {
                if ($idGuru > 0) {
                    $upData = [
                        'nama'          => $nama,
                        'jenis_kelamin' => $jk,
                    ];
                    if ($nip !== '') $upData['nip'] = $nip;
                    if ($nuptk !== '') $upData['nuptk'] = $nuptk;
                    if ($nik !== '') $upData['nik'] = $nik;
                    if ($jabatan !== '') $upData['jabatan'] = $jabatan;
                    if ($jenisPtk !== '') $upData['jenis_ptk'] = $jenisPtk;
                    if ($noHp !== '') $upData['no_hp'] = $noHp;
                    if ($alamat !== '') $upData['alamat'] = $alamat;

                    $sets = [];
                    $vals = [];
                    foreach ($upData as $col => $val) {
                        if (isset($gCols[$col])) {
                            $sets[] = "`$col` = ?";
                            $vals[] = $val;
                        }
                    }
                    if ($sets) {
                        $sql = "UPDATE guru SET " . implode(', ', $sets) . " WHERE id_guru = ?" . ($hasSch ? " AND school_id = ?" : "");
                        $st = mysqli_prepare($db, $sql);
                        if ($st) {
                            $types = str_repeat('s', count($vals)) . ($hasSch ? 'ii' : 'i');
                            $vals[] = $idGuru;
                            if ($hasSch) {
                                $vals[] = $schoolId;
                            }
                            mysqli_stmt_bind_param($st, $types, ...$vals);
                            if (mysqli_stmt_execute($st)) {
                                $stats['updated']++;
                            } else {
                                $stats['failed']++;
                            }
                            mysqli_stmt_close($st);
                        }
                    }
                } else {
                    $insData = [
                        'nip'           => $nip !== '' ? $nip : null,
                        'nuptk'         => $nuptk !== '' ? $nuptk : null,
                        'nik'           => $nik !== '' ? $nik : null,
                        'nama'          => $nama,
                        'jenis_kelamin' => $jk,
                        'jabatan'       => $jabatan !== '' ? $jabatan : null,
                        'jenis_ptk'     => $jenisPtk !== '' ? $jenisPtk : null,
                        'no_hp'         => $noHp !== '' ? $noHp : null,
                        'alamat'        => $alamat !== '' ? $alamat : null,
                        'status'        => 'Aktif',
                    ];
                    if ($hasSch) {
                        $insData = array_merge(['school_id' => $schoolId], $insData);
                    }
                    $colsSql = [];
                    $vals = [];
                    $types = '';
                    foreach ($insData as $col => $val) {
                        if (!isset($gCols[$col])) {
                            continue;
                        }
                        $colsSql[] = "`$col`";
                        $vals[] = $val;
                        $types .= ($col === 'school_id') ? 'i' : 's';
                    }
                    $marks = implode(',', array_fill(0, count($colsSql), '?'));
                    $st = mysqli_prepare($db, "INSERT INTO guru (" . implode(',', $colsSql) . ") VALUES ($marks)");
                    if ($st) {
                        mysqli_stmt_bind_param($st, $types, ...$vals);
                        if (mysqli_stmt_execute($st)) {
                            $stats['inserted']++;
                        } else {
                            $stats['failed']++;
                        }
                        mysqli_stmt_close($st);
                    }
                }
            } catch (Throwable $e) {
                $stats['failed']++;
                error_log('[dapodik_ws_sync_guru] ' . $e->getMessage());
            }
        }

        return $stats;
    }
}

if (!function_exists('dapodik_ws_sync_rombel')) {
    /**
     * Sinkronkan Rombongan Belajar SD dari getRombonganBelajar dan bangun peta anggota rombel -> siswa.
     */
    function dapodik_ws_sync_rombel(mysqli $db, int $schoolId, array $rows): array
    {
        $rows = dapodik_ws_normalize_rows($rows);
        $schoolId = max(1, $schoolId);
        $stats = ['processed' => 0, 'synced' => 0, 'members_mapped' => 0, 'member_map' => []];
        if (!$rows) {
            return $stats;
        }

        // Pastikan current_school_id context cocok bila dipanggil dari endpoint ingest token
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
        $_SESSION['school_id'] = $schoolId;

        foreach ($rows as $r) {
            $namaRombel = dapodik_ws_field($r, ['nama', 'nama_rombel', 'rombongan_belajar']);
            if ($namaRombel === '') {
                continue;
            }
            $tingkatRaw = dapodik_ws_field($r, ['tingkat_pendidikan_id', 'tingkat', 'tingkat_pendidikan_id_str']);
            $tingkat = 0;
            if (preg_match('/([1-6])/', $tingkatRaw, $tm)) {
                $tingkat = (int)$tm[1];
            } elseif (preg_match('/([1-6])/', dapodik_norm_text($namaRombel), $tm)) {
                $tingkat = (int)$tm[1];
            }
            // Abaikan rombel non-reguler SD yang tidak berada di tingkat 1-6 (kecuali ekstrakurikuler tidak punya tingkat 1-6)
            $jenisRombel = dapodik_ws_field($r, ['jenis_rombel', 'jenis_rombel_str']);
            if ($jenisRombel !== '' && !in_array($jenisRombel, ['1', 'Reguler', 'Kelas'], true) && $tingkat === 0) {
                continue;
            }
            if ($tingkat < 1 || $tingkat > 6) {
                continue;
            }

            $stats['processed']++;
            $idKelas = dapodik_find_class_id($db, $namaRombel, true);
            if ($idKelas > 0) {
                $stats['synced']++;
                // Hubungkan wali kelas jika tersedia dan kelas belum punya wali kelas
                $waliNama = dapodik_ws_field($r, ['ptk_id_str', 'nama_wali_kelas', 'wali_kelas']);
                if ($waliNama !== '') {
                    try {
                        $qGuru = mysqli_prepare($db, "SELECT id_guru FROM guru WHERE LOWER(TRIM(nama)) = LOWER(TRIM(?)) AND school_id = ? LIMIT 1");
                        if ($qGuru) {
                            mysqli_stmt_bind_param($qGuru, 'si', $waliNama, $schoolId);
                            mysqli_stmt_execute($qGuru);
                            $rg = mysqli_stmt_get_result($qGuru);
                            $gr = $rg ? mysqli_fetch_assoc($rg) : null;
                            mysqli_stmt_close($qGuru);
                            if ($gr && !empty($gr['id_guru'])) {
                                $idWali = (int)$gr['id_guru'];
                                $upW = mysqli_prepare($db, "UPDATE kelas SET id_wali_kelas = ? WHERE id_kelas = ? AND school_id = ? AND (id_wali_kelas IS NULL OR id_wali_kelas = 0)");
                                if ($upW) {
                                    mysqli_stmt_bind_param($upW, 'iii', $idWali, $idKelas, $schoolId);
                                    @mysqli_stmt_execute($upW);
                                    mysqli_stmt_close($upW);
                                }
                            }
                        }
                    } catch (Throwable $e) {
                    }
                }
            }

            // Kumpulkan anggota_rombel agar siswa bisa langsung dipetakan ke kelas
            if (!empty($r['anggota_rombel']) && is_array($r['anggota_rombel'])) {
                foreach ($r['anggota_rombel'] as $ag) {
                    if (!is_array($ag)) {
                        continue;
                    }
                    $pdId = dapodik_ws_field($ag, ['peserta_didik_id', 'pesertaDidikId']);
                    $nisn = dapodik_ws_field($ag, ['nisn']);
                    $nipd = dapodik_ws_field($ag, ['nipd', 'nis']);
                    if ($pdId !== '') {
                        $stats['member_map']['pd:' . strtolower($pdId)] = $namaRombel;
                        $stats['members_mapped']++;
                    }
                    if ($nisn !== '') {
                        $stats['member_map']['nisn:' . $nisn] = $namaRombel;
                    }
                    if ($nipd !== '') {
                        $stats['member_map']['nipd:' . $nipd] = $namaRombel;
                    }
                }
            }
        }

        return $stats;
    }
}

if (!function_exists('dapodik_ws_sync_siswa')) {
    function dapodik_ws_sync_siswa(mysqli $db, int $schoolId, array $rows, array $rombelMemberMap = []): array
    {
        $rows = dapodik_ws_normalize_rows($rows);
        $schoolId = max(1, $schoolId);
        $stats = ['processed' => 0, 'inserted' => 0, 'updated' => 0, 'failed' => 0];
        if (!$rows) {
            return $stats;
        }

        dapodik_ensure_columns($db);
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
        $_SESSION['school_id'] = $schoolId;

        $sCols = [];
        try {
            $qc = @mysqli_query($db, "SHOW COLUMNS FROM siswa");
            if ($qc) {
                while ($c = mysqli_fetch_assoc($qc)) {
                    $sCols[$c['Field']] = true;
                }
            }
        } catch (Throwable $e) {
            return $stats;
        }
        $hasSch = isset($sCols['school_id']);

        foreach ($rows as $r) {
            $nama = dapodik_ws_field($r, ['nama', 'nama_siswa', 'nama_lengkap']);
            if ($nama === '') {
                continue;
            }
            $stats['processed']++;

            $pdId = dapodik_ws_field($r, ['peserta_didik_id', 'pesertaDidikId']);
            $nisn = dapodik_ws_field($r, ['nisn']);
            $nik  = dapodik_ws_field($r, ['nik']);
            $nis  = dapodik_ws_field($r, ['nipd', 'nis', 'no_induk']);
            $jkRaw = strtoupper(dapodik_ws_field($r, ['jenis_kelamin', 'jk'], 'L'));
            $jk = ($jkRaw === 'P' || strpos($jkRaw, 'PEREMPUAN') !== false) ? 'P' : 'L';

            $rombel = dapodik_ws_field($r, ['nama_rombel', 'rombel_saat_ini', 'rombel']);
            if ($rombel === '' && $pdId !== '' && isset($rombelMemberMap['pd:' . strtolower($pdId)])) {
                $rombel = $rombelMemberMap['pd:' . strtolower($pdId)];
            }
            if ($rombel === '' && $nisn !== '' && isset($rombelMemberMap['nisn:' . $nisn])) {
                $rombel = $rombelMemberMap['nisn:' . $nisn];
            }
            if ($rombel === '' && $nis !== '' && isset($rombelMemberMap['nipd:' . $nis])) {
                $rombel = $rombelMemberMap['nipd:' . $nis];
            }

            $idKelas = ($rombel !== '') ? dapodik_find_class_id($db, $rombel, true) : 0;

            $vals = [
                'nama_siswa'            => $nama,
                'jenis_kelamin'         => $jk,
                'nis'                   => $nis,
                'nisn'                  => $nisn,
                'nik'                   => $nik,
                'tempat_lahir'          => dapodik_ws_field($r, ['tempat_lahir']),
                'tanggal_lahir'         => (string)(dapodik_date(dapodik_ws_field($r, ['tanggal_lahir'])) ?? ''),
                'agama'                 => dapodik_ws_field($r, ['agama_id_str', 'agama']),
                'alamat'                => dapodik_ws_field($r, ['alamat_jalan', 'alamat']),
                'rombel_dapodik'        => $rombel,
                'rt'                    => dapodik_ws_field($r, ['rt']),
                'rw'                    => dapodik_ws_field($r, ['rw']),
                'dusun'                 => dapodik_ws_field($r, ['nama_dusun', 'dusun']),
                'kelurahan'             => dapodik_ws_field($r, ['desa_kelurahan', 'kelurahan']),
                'kecamatan'             => dapodik_ws_field($r, ['kecamatan']),
                'kode_pos'              => dapodik_ws_field($r, ['kode_pos']),
                'jenis_tinggal'         => dapodik_ws_field($r, ['jenis_tinggal_id_str', 'jenis_tinggal']),
                'alat_transportasi'     => dapodik_ws_field($r, ['alat_transportasi_id_str', 'alat_transportasi']),
                'telepon'               => dapodik_ws_field($r, ['nomor_telepon_rumah', 'telepon']),
                'hp'                    => dapodik_ws_field($r, ['nomor_telepon_seluler', 'nomor_telepon_hp', 'no_hp', 'hp']),
                'email'                 => dapodik_ws_field($r, ['email']),
                'no_kk'                 => dapodik_ws_field($r, ['no_kk', 'nomor_kk']),
                'no_registrasi_akta_lahir' => dapodik_ws_field($r, ['no_registrasi_akta_lahir', 'reg_akta_lahir']),
                'sekolah_asal'          => dapodik_ws_field($r, ['sekolah_asal']),
                'anak_ke'               => dapodik_ws_field($r, ['anak_keberapa', 'anak_ke']),
                'berat_badan'           => dapodik_ws_field($r, ['berat_badan']),
                'tinggi_badan'          => dapodik_ws_field($r, ['tinggi_badan']),
                'lingkar_kepala'        => dapodik_ws_field($r, ['lingkar_kepala']),
                'jml_saudara_kandung'   => dapodik_ws_field($r, ['jumlah_saudara_kandung', 'jml_saudara_kandung']),
                'jarak_rumah_km'        => dapodik_ws_field($r, ['jarak_rumah_ke_sekolah', 'jarak_rumah_km']),
                'nama_ayah'             => dapodik_ws_field($r, ['nama_ayah']),
                'ayah_tahun_lahir'      => dapodik_ws_field($r, ['tahun_lahir_ayah', 'ayah_tahun_lahir']),
                'ayah_pendidikan'       => dapodik_ws_field($r, ['jenjang_pendidikan_ayah_str', 'pendidikan_ayah_id_str', 'ayah_pendidikan']),
                'ayah_pekerjaan'        => dapodik_ws_field($r, ['pekerjaan_ayah_id_str', 'pekerjaan_ayah', 'ayah_pekerjaan']),
                'ayah_penghasilan'      => dapodik_ws_field($r, ['penghasilan_ayah_id_str', 'penghasilan_ayah', 'ayah_penghasilan']),
                'ayah_nik'              => dapodik_ws_field($r, ['nik_ayah', 'ayah_nik']),
                'nama_ibu'              => dapodik_ws_field($r, ['nama_ibu_kandung', 'nama_ibu']),
                'ibu_tahun_lahir'       => dapodik_ws_field($r, ['tahun_lahir_ibu', 'ibu_tahun_lahir']),
                'ibu_pendidikan'        => dapodik_ws_field($r, ['jenjang_pendidikan_ibu_str', 'pendidikan_ibu_id_str', 'ibu_pendidikan']),
                'ibu_pekerjaan'         => dapodik_ws_field($r, ['pekerjaan_ibu_id_str', 'pekerjaan_ibu', 'ibu_pekerjaan']),
                'ibu_penghasilan'       => dapodik_ws_field($r, ['penghasilan_ibu_id_str', 'penghasilan_ibu', 'ibu_penghasilan']),
                'ibu_nik'               => dapodik_ws_field($r, ['nik_ibu', 'ibu_nik']),
                'nama_wali'             => dapodik_ws_field($r, ['nama_wali']),
                'wali_tahun_lahir'      => dapodik_ws_field($r, ['tahun_lahir_wali', 'wali_tahun_lahir']),
                'wali_pendidikan'       => dapodik_ws_field($r, ['jenjang_pendidikan_wali_str', 'pendidikan_wali_id_str', 'wali_pendidikan']),
                'wali_pekerjaan'        => dapodik_ws_field($r, ['pekerjaan_wali_id_str', 'pekerjaan_wali', 'wali_pekerjaan']),
                'wali_penghasilan'      => dapodik_ws_field($r, ['penghasilan_wali_id_str', 'penghasilan_wali', 'wali_penghasilan']),
                'wali_nik'              => dapodik_ws_field($r, ['nik_wali', 'wali_nik']),
            ];

            $existingRow = null;
            foreach ([['nisn', $nisn], ['nik', $nik], ['nis', $nis]] as [$fld, $val]) {
                if ($val === '' || !isset($sCols[$fld])) {
                    continue;
                }
                try {
                    $sql = "SELECT id_siswa, status_siswa FROM siswa WHERE `$fld` = ?" . ($hasSch ? " AND school_id = ?" : "") . " LIMIT 1";
                    $st = mysqli_prepare($db, $sql);
                    if ($st) {
                        if ($hasSch) {
                            mysqli_stmt_bind_param($st, 'si', $val, $schoolId);
                        } else {
                            mysqli_stmt_bind_param($st, 's', $val);
                        }
                        mysqli_stmt_execute($st);
                        $res = mysqli_stmt_get_result($st);
                        $f = $res ? mysqli_fetch_assoc($res) : null;
                        mysqli_stmt_close($st);
                        if ($f) {
                            $existingRow = $f;
                            break;
                        }
                    }
                } catch (Throwable $e) {
                }
            }

            try {
                if ($existingRow) {
                    $existingId = (int)$existingRow['id_siswa'];
                    $statusNow = (string)($existingRow['status_siswa'] ?? 'Aktif');
                    $sets = [];
                    $params = [];
                    $types = '';
                    foreach ($vals as $col => $val) {
                        if ($val === '' || !isset($sCols[$col])) {
                            continue;
                        }
                        $sets[] = "`$col` = ?";
                        $params[] = $val;
                        $types .= 's';
                    }
                    // Hanya perbarui id_kelas jika siswa berstatus Aktif agar alumni/mutasi tetap aman
                    if ($idKelas > 0 && $statusNow === 'Aktif' && isset($sCols['id_kelas'])) {
                        $sets[] = "`id_kelas` = ?";
                        $params[] = $idKelas;
                        $types .= 'i';
                    }
                    if ($sets) {
                        $sql = "UPDATE siswa SET " . implode(', ', $sets) . " WHERE id_siswa = ?" . ($hasSch ? " AND school_id = ?" : "");
                        $st = mysqli_prepare($db, $sql);
                        if ($st) {
                            $params[] = $existingId;
                            $types .= 'i';
                            if ($hasSch) {
                                $params[] = $schoolId;
                                $types .= 'i';
                            }
                            mysqli_stmt_bind_param($st, $types, ...$params);
                            if (mysqli_stmt_execute($st)) {
                                $stats['updated']++;
                            } else {
                                $stats['failed']++;
                            }
                            mysqli_stmt_close($st);
                        }
                    } else {
                        $stats['updated']++;
                    }
                } else {
                    $insCols = [];
                    $params = [];
                    $types = '';
                    if ($hasSch) {
                        $insCols[] = '`school_id`';
                        $params[] = $schoolId;
                        $types .= 'i';
                    }
                    if ($idKelas > 0 && isset($sCols['id_kelas'])) {
                        $insCols[] = '`id_kelas`';
                        $params[] = $idKelas;
                        $types .= 'i';
                    }
                    if (isset($sCols['status_siswa'])) {
                        $insCols[] = '`status_siswa`';
                        $params[] = 'Aktif';
                        $types .= 's';
                    }
                    foreach ($vals as $col => $val) {
                        if (!isset($sCols[$col]) || $val === '') {
                            continue;
                        }
                        $insCols[] = "`$col`";
                        $params[] = $val;
                        $types .= 's';
                    }
                    $marks = implode(',', array_fill(0, count($insCols), '?'));
                    $st = mysqli_prepare($db, "INSERT INTO siswa (" . implode(',', $insCols) . ") VALUES ($marks)");
                    if ($st) {
                        mysqli_stmt_bind_param($st, $types, ...$params);
                        if (mysqli_stmt_execute($st)) {
                            $stats['inserted']++;
                        } else {
                            $stats['failed']++;
                        }
                        mysqli_stmt_close($st);
                    }
                }
            } catch (Throwable $e) {
                $stats['failed']++;
                error_log('[dapodik_ws_sync_siswa] ' . $e->getMessage());
            }
        }

        return $stats;
    }
}

if (!function_exists('dapodik_ws_record_log')) {
    function dapodik_ws_record_log(mysqli $db, int $schoolId, string $mode, string $endpoint, string $status, array $counts, string $pesan, ?int $userId = null): void
    {
        dapodik_ws_ensure_schema($db);
        $schoolId = max(1, $schoolId);
        $st = $status === 'error' ? 'error' : 'success';
        $nSch = (int)($counts['sekolah'] ?? 0);
        $nGr  = (int)($counts['guru'] ?? 0);
        $nRm  = (int)($counts['rombel'] ?? 0);
        $nSw  = (int)($counts['siswa'] ?? 0);

        try {
            $stmt = @mysqli_prepare(
                $db,
                "INSERT INTO dapodik_ws_logs (school_id, mode, endpoint, status, jml_sekolah, jml_guru, jml_rombel, jml_siswa, pesan, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stmt) {
                $uid = $userId ?? 0;
                mysqli_stmt_bind_param($stmt, 'isssiiiisi', $schoolId, $mode, $endpoint, $st, $nSch, $nGr, $nRm, $nSw, $pesan, $uid);
                @mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }

            $up = @mysqli_prepare(
                $db,
                "UPDATE dapodik_ws_config
                 SET last_sync_at = NOW(), last_sync_mode = ?, last_sync_status = ?, last_sync_summary = ?
                 WHERE school_id = ?"
            );
            if ($up) {
                mysqli_stmt_bind_param($up, 'sssi', $mode, $st, $pesan, $schoolId);
                @mysqli_stmt_execute($up);
                mysqli_stmt_close($up);
            }
        } catch (Throwable $e) {
            error_log('[dapodik_ws_record_log] ' . $e->getMessage());
        }
    }
}

if (!function_exists('dapodik_ws_recent_logs')) {
    function dapodik_ws_recent_logs(mysqli $db, int $schoolId, int $limit = 12): array
    {
        dapodik_ws_ensure_schema($db);
        $rows = [];
        try {
            $st = @mysqli_prepare($db, "SELECT * FROM dapodik_ws_logs WHERE school_id = ? ORDER BY id DESC LIMIT ?");
            if ($st) {
                mysqli_stmt_bind_param($st, 'ii', $schoolId, $limit);
                mysqli_stmt_execute($st);
                $res = mysqli_stmt_get_result($st);
                if ($res) {
                    while ($r = mysqli_fetch_assoc($res)) {
                        $rows[] = $r;
                    }
                }
                mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
        }
        return $rows;
    }
}

if (!function_exists('dapodik_ws_apply_bundle')) {
    /**
     * Proses payload sinkronisasi lengkap dari Bridge Lokal, Fetch Langsung, atau JSON upload.
     */
    function dapodik_ws_apply_bundle(mysqli $db, int $schoolId, array $bundle, string $mode = 'bridge', ?int $userId = null): array
    {
        $resSekolah = ['processed' => 0, 'updated' => 0];
        $resGuru    = ['processed' => 0, 'inserted' => 0, 'updated' => 0, 'failed' => 0];
        $resRombel  = ['processed' => 0, 'synced' => 0, 'members_mapped' => 0, 'member_map' => []];
        $resSiswa   = ['processed' => 0, 'inserted' => 0, 'updated' => 0, 'failed' => 0];

        if (!empty($bundle['sekolah']) && is_array($bundle['sekolah'])) {
            $resSekolah = dapodik_ws_sync_sekolah($db, $schoolId, $bundle['sekolah']);
        }
        $guruRows = $bundle['gtk'] ?? ($bundle['ptk'] ?? ($bundle['guru'] ?? []));
        if (is_array($guruRows) && $guruRows) {
            $resGuru = dapodik_ws_sync_guru($db, $schoolId, $guruRows);
        }
        $rombelRows = $bundle['rombel'] ?? ($bundle['rombongan_belajar'] ?? []);
        if (is_array($rombelRows) && $rombelRows) {
            $resRombel = dapodik_ws_sync_rombel($db, $schoolId, $rombelRows);
        }
        $siswaRows = $bundle['peserta_didik'] ?? ($bundle['siswa'] ?? []);
        if (is_array($siswaRows) && $siswaRows) {
            $resSiswa = dapodik_ws_sync_siswa($db, $schoolId, $siswaRows, $resRombel['member_map'] ?? []);
        }

        $parts = [];
        if ($resSekolah['processed'] > 0) $parts[] = "Sekolah: {$resSekolah['updated']} diperbarui";
        if ($resGuru['processed'] > 0)    $parts[] = "GTK: {$resGuru['inserted']} baru, {$resGuru['updated']} diperbarui";
        if ($resRombel['processed'] > 0)  $parts[] = "Rombel: {$resRombel['synced']} kelas aktif";
        if ($resSiswa['processed'] > 0)   $parts[] = "Siswa: {$resSiswa['inserted']} baru, {$resSiswa['updated']} diperbarui";

        $summary = $parts ? implode(' · ', $parts) : 'Tidak ada record data Dapodik yang diproses.';
        $endpointTag = (string)($bundle['endpoint'] ?? 'all');

        dapodik_ws_record_log(
            $db,
            $schoolId,
            $mode,
            $endpointTag,
            'success',
            [
                'sekolah' => $resSekolah['updated'],
                'guru'    => $resGuru['inserted'] + $resGuru['updated'],
                'rombel'  => $resRombel['synced'],
                'siswa'   => $resSiswa['inserted'] + $resSiswa['updated'],
            ],
            $summary,
            $userId
        );

        return [
            'ok'      => true,
            'summary' => $summary,
            'sekolah' => $resSekolah,
            'guru'    => $resGuru,
            'rombel'  => [
                'processed'      => $resRombel['processed'],
                'synced'         => $resRombel['synced'],
                'members_mapped' => $resRombel['members_mapped'],
            ],
            'siswa'   => $resSiswa,
        ];
    }
}
