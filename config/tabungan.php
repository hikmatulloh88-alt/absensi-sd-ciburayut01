<?php
/**
 * Helper Tabungan Siswa — bootstrap tabel, parsing QR kartu siswa,
 * validasi nominal, transaksi aman (setor/tarik), dan rekap saldo.
 */

if (!function_exists('tabungan_format_rupiah')) {
    function tabungan_format_rupiah($nominal, bool $with_prefix = true): string {
        $angka = (int)round((float)$nominal);
        $negatif = $angka < 0;
        $fmt = number_format(abs($angka), 0, ',', '.');
        if (!$with_prefix) {
            return ($negatif ? '-' : '') . $fmt;
        }
        return ($negatif ? '-Rp ' : 'Rp ') . $fmt;
    }
}

if (!function_exists('tabungan_parse_nominal')) {
    /**
     * Ubah input nominal IDR ("10000", "10.000", "Rp 25.000") menjadi integer > 0.
     * Mengembalikan 0 jika tidak valid atau melewati batas wajar transaksi harian SD.
     */
    function tabungan_parse_nominal($raw): int {
        if (is_int($raw) || is_float($raw)) {
            $val = (int)round((float)$raw);
            return ($val > 0 && $val <= 1000000000) ? $val : 0;
        }
        $s = trim((string)$raw);
        if ($s === '' || strpos($s, '-') !== false) {
            return 0;
        }
        $s = preg_replace('/^rp\.?\s*/i', '', $s);
        $s = trim((string)$s);
        if ($s === '' || !preg_match('/^[0-9][0-9.,\s]*$/', $s)) {
            return 0;
        }
        $digits = preg_replace('/[^0-9]/', '', $s);
        if ($digits === '' || strlen($digits) > 10) {
            return 0;
        }
        $val = (int)$digits;
        return ($val > 0 && $val <= 1000000000) ? $val : 0;
    }
}

if (!function_exists('tabungan_parse_qr_payload')) {
    /**
     * Ekstrak identitas siswa dari string QR Kartu Siswa, NISN, atau NIS.
     * Mendukung:
     * - ABSEN-SDN-CBR01-ID-{id}
     * - PREFIX|ID:{id}|NISN:{nisn}|...
     * - PREFIX|NISN:{nisn}|... / PREFIX|NIS:{nis}|...
     * - Angka NISN / NIS murni (3-20 digit)
     */
    function tabungan_parse_qr_payload(string $kode): array {
        $kode = trim($kode);
        $result = [
            'id_siswa' => 0,
            'nis' => '',
            'nisn' => '',
            'is_guru' => false,
            'raw' => $kode,
        ];
        if ($kode === '') {
            return $result;
        }

        if (
            preg_match('/(?:^|\|)GURU\s*:\s*(\d+)(?:\||$)/i', $kode)
            || preg_match('/^ABSEN-[A-Z0-9-]+-GURU-(\d+)$/i', $kode)
            || preg_match('/(?:^|\|)NIP\s*:/i', $kode)
        ) {
            $result['is_guru'] = true;
            return $result;
        }

        if (preg_match('/^ABSEN-[A-Z0-9-]+-ID-(\d+)$/i', $kode, $m)) {
            $result['id_siswa'] = (int)$m[1];
            return $result;
        }

        if (preg_match('/(?:^|\|)ID\s*:\s*(\d+)(?:\||$)/i', $kode, $m)) {
            $result['id_siswa'] = (int)$m[1];
        }
        if (preg_match('/(?:^|\|)NISN\s*:\s*([0-9]{3,20})(?:\||$)/i', $kode, $m)) {
            $result['nisn'] = $m[1];
        }
        if (preg_match('/(?:^|\|)NIS\s*:\s*([0-9]{3,20})(?:\||$)/i', $kode, $m)) {
            $result['nis'] = $m[1];
        }

        if ($result['id_siswa'] <= 0 && $result['nisn'] === '' && $result['nis'] === '') {
            if (preg_match('/^[0-9]{3,20}$/', $kode)) {
                $result['nisn'] = $kode;
                $result['nis'] = $kode;
            }
        }

        return $result;
    }
}

if (!function_exists('tabungan_csrf_token')) {
    function tabungan_csrf_token(): string {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (empty($_SESSION['tabungan_csrf_token'])) {
            try {
                $_SESSION['tabungan_csrf_token'] = bin2hex(random_bytes(24));
            } catch (Throwable $e) {
                $_SESSION['tabungan_csrf_token'] = hash('sha256', uniqid('tab_', true) . mt_rand());
            }
        }
        return (string)$_SESSION['tabungan_csrf_token'];
    }
}

if (!function_exists('tabungan_verify_csrf')) {
    function tabungan_verify_csrf(string $token): bool {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $expected = (string)($_SESSION['tabungan_csrf_token'] ?? '');
        return $expected !== '' && $token !== '' && hash_equals($expected, $token);
    }
}

if (!function_exists('tabungan_bootstrap')) {
    function tabungan_bootstrap(mysqli $db): bool {
        static $ready = false;
        if ($ready) {
            return true;
        }
        $sql = "CREATE TABLE IF NOT EXISTS tabungan_transaksi (
            id_transaksi BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            school_id INT UNSIGNED NOT NULL DEFAULT 1,
            id_siswa INT NOT NULL,
            id_kelas INT NULL,
            id_tahun_ajaran INT NULL,
            jenis ENUM('setor','tarik') NOT NULL DEFAULT 'setor',
            nominal BIGINT UNSIGNED NOT NULL DEFAULT 0,
            keterangan VARCHAR(255) NOT NULL DEFAULT '',
            metode ENUM('scan_qr','manual') NOT NULL DEFAULT 'scan_qr',
            tanggal DATE NOT NULL,
            waktu TIME NOT NULL,
            petugas_id INT NULL,
            petugas_nama VARCHAR(120) NOT NULL DEFAULT '',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_tabungan_school_siswa (school_id, id_siswa),
            INDEX idx_tabungan_school_tgl (school_id, tanggal, id_transaksi),
            INDEX idx_tabungan_school_kelas (school_id, id_kelas)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        try {
            $ok = @mysqli_query($db, $sql);
            if ($ok) {
                $ready = true;
            }
            return (bool)$ok;
        } catch (Throwable $e) {
            error_log('[tabungan_bootstrap] ' . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('tabungan_active_tahun_ajaran')) {
    function tabungan_active_tahun_ajaran(mysqli $db, int $school_id): int {
        try {
            $has_sch = false;
            $qcol = @mysqli_query($db, "SHOW COLUMNS FROM tahun_ajaran LIKE 'school_id'");
            if ($qcol && mysqli_num_rows($qcol) > 0) {
                $has_sch = true;
            }
            $sql = $has_sch
                ? "SELECT id_tahun_ajaran FROM tahun_ajaran WHERE aktif = 1 AND school_id = ? ORDER BY id_tahun_ajaran DESC LIMIT 1"
                : "SELECT id_tahun_ajaran FROM tahun_ajaran WHERE aktif = 1 ORDER BY id_tahun_ajaran DESC LIMIT 1";
            $st = @mysqli_prepare($db, $sql);
            if (!$st) {
                return 0;
            }
            if ($has_sch) {
                mysqli_stmt_bind_param($st, 'i', $school_id);
            }
            mysqli_stmt_execute($st);
            $rs = mysqli_stmt_get_result($st);
            $row = $rs ? mysqli_fetch_assoc($rs) : null;
            mysqli_stmt_close($st);
            return (int)($row['id_tahun_ajaran'] ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }
}

if (!function_exists('tabungan_get_siswa_by_id')) {
    function tabungan_get_siswa_by_id(mysqli $db, int $school_id, int $id_siswa): ?array {
        if ($id_siswa <= 0) {
            return null;
        }
        try {
            $sql = "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.foto_siswa, s.id_kelas, s.status_siswa, k.nama_kelas
                    FROM siswa s
                    LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
                    WHERE s.id_siswa = ? AND s.school_id = ?
                    LIMIT 1";
            $st = @mysqli_prepare($db, $sql);
            if (!$st) {
                return null;
            }
            mysqli_stmt_bind_param($st, 'ii', $id_siswa, $school_id);
            mysqli_stmt_execute($st);
            $rs = mysqli_stmt_get_result($st);
            $row = $rs ? mysqli_fetch_assoc($rs) : null;
            mysqli_stmt_close($st);
            return $row ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('tabungan_resolve_siswa_qr')) {
    function tabungan_resolve_siswa_qr(mysqli $db, int $school_id, string $kode, string $nama_sekolah = 'SDN Ciburayut 01'): array {
        $parsed = tabungan_parse_qr_payload($kode);
        if (!empty($parsed['is_guru'])) {
            return ['ok' => false, 'message' => 'Ini adalah QR Guru/PTK. Gunakan QR Kartu Siswa, NISN, atau NIS untuk Tabungan.', 'siswa' => null];
        }

        $siswa = null;
        $id_siswa = (int)($parsed['id_siswa'] ?? 0);
        $nisn = (string)($parsed['nisn'] ?? '');
        $nis = (string)($parsed['nis'] ?? '');

        if ($id_siswa > 0) {
            $siswa = tabungan_get_siswa_by_id($db, $school_id, $id_siswa);
        } elseif ($nisn !== '' || $nis !== '') {
            try {
                $sql = "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.foto_siswa, s.id_kelas, s.status_siswa, k.nama_kelas
                        FROM siswa s
                        LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
                        WHERE s.school_id = ? AND (s.nisn = ? OR s.nis = ?)
                        ORDER BY (s.status_siswa = 'Aktif') DESC, s.id_siswa DESC
                        LIMIT 1";
                $st = @mysqli_prepare($db, $sql);
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iss', $school_id, $nisn, $nis);
                    mysqli_stmt_execute($st);
                    $rs = mysqli_stmt_get_result($st);
                    $siswa = $rs ? mysqli_fetch_assoc($rs) : null;
                    mysqli_stmt_close($st);
                }
            } catch (Throwable $e) {
                $siswa = null;
            }
        } else {
            return ['ok' => false, 'message' => 'QR tidak dikenali. Gunakan QR Kartu Siswa ' . $nama_sekolah . ' atau masukkan NIS/NISN.', 'siswa' => null];
        }

        if (!$siswa) {
            return ['ok' => false, 'message' => 'Data siswa pada QR / NISN tersebut tidak ditemukan di sekolah ini.', 'siswa' => null];
        }
        if (strcasecmp((string)($siswa['status_siswa'] ?? ''), 'Aktif') !== 0) {
            return ['ok' => false, 'message' => 'Siswa ' . ($siswa['nama_siswa'] ?? '-') . ' tidak berstatus Aktif.', 'siswa' => null];
        }

        return ['ok' => true, 'message' => 'Siswa dikenali.', 'siswa' => $siswa];
    }
}

if (!function_exists('tabungan_ringkasan_siswa')) {
    function tabungan_ringkasan_siswa(mysqli $db, int $school_id, int $id_siswa): array {
        $empty = [
            'total_setor' => 0,
            'total_tarik' => 0,
            'saldo' => 0,
            'jumlah_transaksi' => 0,
            'last_transaksi' => null,
        ];
        if ($id_siswa <= 0 || !tabungan_bootstrap($db)) {
            return $empty;
        }
        try {
            $sql = "SELECT
                        COALESCE(SUM(CASE WHEN jenis = 'setor' THEN nominal ELSE 0 END), 0) AS total_setor,
                        COALESCE(SUM(CASE WHEN jenis = 'tarik' THEN nominal ELSE 0 END), 0) AS total_tarik,
                        COUNT(*) AS jumlah_transaksi,
                        MAX(CONCAT(tanggal, ' ', waktu)) AS last_transaksi
                    FROM tabungan_transaksi
                    WHERE school_id = ? AND id_siswa = ?";
            $st = @mysqli_prepare($db, $sql);
            if (!$st) {
                return $empty;
            }
            mysqli_stmt_bind_param($st, 'ii', $school_id, $id_siswa);
            mysqli_stmt_execute($st);
            $rs = mysqli_stmt_get_result($st);
            $row = $rs ? mysqli_fetch_assoc($rs) : null;
            mysqli_stmt_close($st);
            if (!$row) {
                return $empty;
            }
            $setor = (int)$row['total_setor'];
            $tarik = (int)$row['total_tarik'];
            return [
                'total_setor' => $setor,
                'total_tarik' => $tarik,
                'saldo' => $setor - $tarik,
                'jumlah_transaksi' => (int)$row['jumlah_transaksi'],
                'last_transaksi' => $row['last_transaksi'] ?: null,
            ];
        } catch (Throwable $e) {
            return $empty;
        }
    }
}

if (!function_exists('tabungan_riwayat_siswa')) {
    function tabungan_riwayat_siswa(mysqli $db, int $school_id, int $id_siswa, array $filters = []): array {
        if ($id_siswa <= 0 || !tabungan_bootstrap($db)) {
            return [];
        }
        $bulan = trim((string)($filters['bulan'] ?? ''));
        $jenis = trim((string)($filters['jenis'] ?? ''));
        $limit = max(1, min(500, (int)($filters['limit'] ?? 100)));

        $where = ['school_id = ?', 'id_siswa = ?'];
        $types = 'ii';
        $vals = [$school_id, $id_siswa];

        if ($bulan !== '' && preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            $awal = $bulan . '-01';
            $akhir = date('Y-m-t', strtotime($awal));
            $where[] = 'tanggal BETWEEN ? AND ?';
            $types .= 'ss';
            $vals[] = $awal;
            $vals[] = $akhir;
        }
        if (in_array($jenis, ['setor', 'tarik'], true)) {
            $where[] = 'jenis = ?';
            $types .= 's';
            $vals[] = $jenis;
        }

        $sql = "SELECT id_transaksi, jenis, nominal, keterangan, metode, tanggal, waktu, petugas_id, petugas_nama
                FROM tabungan_transaksi
                WHERE " . implode(' AND ', $where) . "
                ORDER BY tanggal DESC, waktu DESC, id_transaksi DESC
                LIMIT ?";
        $types .= 'i';
        $vals[] = $limit;

        $rows = [];
        try {
            $st = @mysqli_prepare($db, $sql);
            if (!$st) {
                return [];
            }
            mysqli_stmt_bind_param($st, $types, ...$vals);
            mysqli_stmt_execute($st);
            $rs = mysqli_stmt_get_result($st);
            if ($rs) {
                while ($r = mysqli_fetch_assoc($rs)) {
                    $rows[] = $r;
                }
            }
            mysqli_stmt_close($st);
        } catch (Throwable $e) {
            return [];
        }
        return $rows;
    }
}

if (!function_exists('tabungan_catat_transaksi')) {
    /**
     * Catat transaksi setor / tarik tabungan secara atomik dengan lock per-siswa
     * agar saldo penarikan tidak pernah menjadi negatif.
     */
    function tabungan_catat_transaksi(mysqli $db, int $school_id, array $params): array {
        if (!tabungan_bootstrap($db)) {
            return ['ok' => false, 'message' => 'Tabel tabungan belum dapat disiapkan.'];
        }

        $id_siswa = (int)($params['id_siswa'] ?? 0);
        $jenis = strtolower(trim((string)($params['jenis'] ?? 'setor')));
        $nominal = tabungan_parse_nominal($params['nominal'] ?? 0);
        $keterangan = trim((string)($params['keterangan'] ?? ''));
        if (mb_strlen($keterangan, 'UTF-8') > 255) {
            $keterangan = mb_substr($keterangan, 0, 255, 'UTF-8');
        }
        $metode = ($params['metode'] ?? 'scan_qr') === 'manual' ? 'manual' : 'scan_qr';
        $tanggal = trim((string)($params['tanggal'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $tanggal = date('Y-m-d');
        }
        $waktu = date('H:i:s');
        $petugas_id = isset($params['petugas_id']) ? (int)$params['petugas_id'] : null;
        if ($petugas_id !== null && $petugas_id <= 0) {
            $petugas_id = null;
        }
        $petugas_nama = trim((string)($params['petugas_nama'] ?? 'Petugas'));
        if (mb_strlen($petugas_nama, 'UTF-8') > 120) {
            $petugas_nama = mb_substr($petugas_nama, 0, 120, 'UTF-8');
        }

        if ($id_siswa <= 0) {
            return ['ok' => false, 'message' => 'Siswa tidak valid.'];
        }
        if (!in_array($jenis, ['setor', 'tarik'], true)) {
            return ['ok' => false, 'message' => 'Jenis transaksi harus setor atau tarik.'];
        }
        if ($nominal <= 0) {
            return ['ok' => false, 'message' => 'Nominal tabungan harus lebih dari Rp 0.'];
        }

        $siswa = tabungan_get_siswa_by_id($db, $school_id, $id_siswa);
        if (!$siswa) {
            return ['ok' => false, 'message' => 'Siswa tidak ditemukan pada sekolah aktif.'];
        }
        if (strcasecmp((string)($siswa['status_siswa'] ?? ''), 'Aktif') !== 0) {
            return ['ok' => false, 'message' => 'Siswa ' . ($siswa['nama_siswa'] ?? '-') . ' tidak berstatus Aktif.'];
        }

        $lockKey = "tabungan_s_{$school_id}_{$id_siswa}";
        $locked = false;
        $in_tx = false;

        try {
            $ql = @mysqli_query($db, "SELECT GET_LOCK('" . mysqli_real_escape_string($db, $lockKey) . "', 5) AS lck");
            $lr = $ql ? mysqli_fetch_assoc($ql) : null;
            if ($lr && (int)($lr['lck'] ?? 0) === 1) {
                $locked = true;
            }

            mysqli_begin_transaction($db);
            $in_tx = true;

            $ringkasan = tabungan_ringkasan_siswa($db, $school_id, $id_siswa);
            $saldo_sebelum = (int)$ringkasan['saldo'];

            if ($jenis === 'tarik' && $nominal > $saldo_sebelum) {
                mysqli_rollback($db);
                $in_tx = false;
                return [
                    'ok' => false,
                    'message' => 'Saldo tidak mencukupi untuk penarikan ' . tabungan_format_rupiah($nominal) . '. Saldo ' . ($siswa['nama_siswa'] ?? '') . ' saat ini ' . tabungan_format_rupiah($saldo_sebelum) . '.',
                    'saldo' => $saldo_sebelum,
                    'saldo_fmt' => tabungan_format_rupiah($saldo_sebelum),
                ];
            }

            $id_kelas = (int)($siswa['id_kelas'] ?? 0);
            $id_tahun_ajaran = tabungan_active_tahun_ajaran($db, $school_id);
            $kelas_val = $id_kelas > 0 ? $id_kelas : null;
            $ta_val = $id_tahun_ajaran > 0 ? $id_tahun_ajaran : null;

            $sql = "INSERT INTO tabungan_transaksi
                    (school_id, id_siswa, id_kelas, id_tahun_ajaran, jenis, nominal, keterangan, metode, tanggal, waktu, petugas_id, petugas_nama)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $st = mysqli_prepare($db, $sql);
            if (!$st) {
                throw new RuntimeException('Gagal menyiapkan penyimpanan transaksi tabungan.');
            }
            mysqli_stmt_bind_param(
                $st,
                'iiiisissssis',
                $school_id,
                $id_siswa,
                $kelas_val,
                $ta_val,
                $jenis,
                $nominal,
                $keterangan,
                $metode,
                $tanggal,
                $waktu,
                $petugas_id,
                $petugas_nama
            );
            mysqli_stmt_execute($st);
            $id_transaksi = (int)mysqli_insert_id($db);
            mysqli_stmt_close($st);

            mysqli_commit($db);
            $in_tx = false;

            $saldo_sesudah = $jenis === 'setor' ? ($saldo_sebelum + $nominal) : ($saldo_sebelum - $nominal);
            $label_aksi = $jenis === 'setor' ? 'Setoran tabungan berhasil dicatat.' : 'Penarikan tabungan berhasil dicatat.';

            return [
                'ok' => true,
                'message' => $label_aksi,
                'data' => [
                    'id_transaksi' => $id_transaksi,
                    'id_siswa' => $id_siswa,
                    'nama_siswa' => (string)$siswa['nama_siswa'],
                    'nis' => (string)($siswa['nis'] ?? ''),
                    'nisn' => (string)($siswa['nisn'] ?? ''),
                    'nama_kelas' => (string)($siswa['nama_kelas'] ?? '-'),
                    'jenis' => $jenis,
                    'nominal' => $nominal,
                    'nominal_fmt' => tabungan_format_rupiah($nominal),
                    'saldo_sebelum' => $saldo_sebelum,
                    'saldo_sesudah' => $saldo_sesudah,
                    'saldo_fmt' => tabungan_format_rupiah($saldo_sesudah),
                    'keterangan' => $keterangan,
                    'metode' => $metode,
                    'tanggal' => $tanggal,
                    'waktu' => $waktu,
                    'petugas_nama' => $petugas_nama,
                ],
            ];
        } catch (Throwable $e) {
            if ($in_tx) {
                @mysqli_rollback($db);
            }
            error_log('[tabungan_catat_transaksi] ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Gagal menyimpan transaksi tabungan: ' . $e->getMessage()];
        } finally {
            if ($locked) {
                @mysqli_query($db, "SELECT RELEASE_LOCK('" . mysqli_real_escape_string($db, $lockKey) . "')");
            }
        }
    }
}

if (!function_exists('tabungan_hapus_transaksi')) {
    /**
     * Hapus transaksi tabungan dengan validasi hak akses serta menjaga saldo tidak minus.
     */
    function tabungan_hapus_transaksi(mysqli $db, int $school_id, int $id_transaksi, array $actor): array {
        if ($id_transaksi <= 0 || !tabungan_bootstrap($db)) {
            return ['ok' => false, 'message' => 'ID transaksi tidak valid.'];
        }

        $role = strtolower(trim((string)($actor['role'] ?? '')));
        $actor_id = (int)($actor['id'] ?? 0);
        if (!in_array($role, ['admin', 'operator', 'guru'], true)) {
            return ['ok' => false, 'message' => 'Anda tidak memiliki izin menghapus transaksi tabungan.'];
        }

        $tx = null;
        try {
            $st = @mysqli_prepare($db, "SELECT id_transaksi, id_siswa, jenis, nominal, tanggal, petugas_id FROM tabungan_transaksi WHERE id_transaksi = ? AND school_id = ? LIMIT 1");
            if ($st) {
                mysqli_stmt_bind_param($st, 'ii', $id_transaksi, $school_id);
                mysqli_stmt_execute($st);
                $rs = mysqli_stmt_get_result($st);
                $tx = $rs ? mysqli_fetch_assoc($rs) : null;
                mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'Gagal membaca data transaksi.'];
        }

        if (!$tx) {
            return ['ok' => false, 'message' => 'Transaksi tidak ditemukan.'];
        }

        if ($role === 'guru') {
            $today = date('Y-m-d');
            if ((int)($tx['petugas_id'] ?? 0) !== $actor_id || (string)($tx['tanggal'] ?? '') !== $today) {
                return ['ok' => false, 'message' => 'Guru hanya dapat membatalkan transaksi yang diinput sendiri pada hari ini.'];
            }
        }

        $id_siswa = (int)$tx['id_siswa'];
        $lockKey = "tabungan_s_{$school_id}_{$id_siswa}";
        $locked = false;
        $in_tx = false;

        try {
            $ql = @mysqli_query($db, "SELECT GET_LOCK('" . mysqli_real_escape_string($db, $lockKey) . "', 5) AS lck");
            $lr = $ql ? mysqli_fetch_assoc($ql) : null;
            if ($lr && (int)($lr['lck'] ?? 0) === 1) {
                $locked = true;
            }

            mysqli_begin_transaction($db);
            $in_tx = true;

            $ringkasan = tabungan_ringkasan_siswa($db, $school_id, $id_siswa);
            $saldo_sekarang = (int)$ringkasan['saldo'];
            $nominal = (int)$tx['nominal'];

            if (($tx['jenis'] ?? '') === 'setor' && ($saldo_sekarang - $nominal) < 0) {
                mysqli_rollback($db);
                $in_tx = false;
                return [
                    'ok' => false,
                    'message' => 'Setoran tidak dapat dihapus karena sebagian saldo sudah ditarik siswa (sisa saldo akan menjadi negatif).',
                ];
            }

            $del = mysqli_prepare($db, "DELETE FROM tabungan_transaksi WHERE id_transaksi = ? AND school_id = ? LIMIT 1");
            if (!$del) {
                throw new RuntimeException('Gagal menyiapkan penghapusan transaksi.');
            }
            mysqli_stmt_bind_param($del, 'ii', $id_transaksi, $school_id);
            mysqli_stmt_execute($del);
            $affected = mysqli_stmt_affected_rows($del);
            mysqli_stmt_close($del);

            if ($affected <= 0) {
                mysqli_rollback($db);
                $in_tx = false;
                return ['ok' => false, 'message' => 'Transaksi sudah tidak tersedia.'];
            }

            mysqli_commit($db);
            $in_tx = false;
            return ['ok' => true, 'message' => 'Transaksi tabungan berhasil dibatalkan / dihapus.'];
        } catch (Throwable $e) {
            if ($in_tx) {
                @mysqli_rollback($db);
            }
            error_log('[tabungan_hapus_transaksi] ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Gagal menghapus transaksi: ' . $e->getMessage()];
        } finally {
            if ($locked) {
                @mysqli_query($db, "SELECT RELEASE_LOCK('" . mysqli_real_escape_string($db, $lockKey) . "')");
            }
        }
    }
}

if (!function_exists('tabungan_rekap_harian_stats')) {
    function tabungan_rekap_harian_stats(mysqli $db, int $school_id, string $tanggal = ''): array {
        $stats = [
            'tanggal' => $tanggal !== '' ? $tanggal : date('Y-m-d'),
            'setor_hari_ini' => 0,
            'tarik_hari_ini' => 0,
            'transaksi_hari_ini' => 0,
            'total_saldo_sekolah' => 0,
            'jumlah_penabung' => 0,
        ];
        if (!tabungan_bootstrap($db)) {
            return $stats;
        }
        $tgl = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) ? $tanggal : date('Y-m-d');
        $stats['tanggal'] = $tgl;
        try {
            $st = @mysqli_prepare(
                $db,
                "SELECT
                    COALESCE(SUM(CASE WHEN jenis = 'setor' THEN nominal ELSE 0 END), 0) AS setor_tgl,
                    COALESCE(SUM(CASE WHEN jenis = 'tarik' THEN nominal ELSE 0 END), 0) AS tarik_tgl,
                    COUNT(*) AS cnt_tgl
                 FROM tabungan_transaksi
                 WHERE school_id = ? AND tanggal = ?"
            );
            if ($st) {
                mysqli_stmt_bind_param($st, 'is', $school_id, $tgl);
                mysqli_stmt_execute($st);
                $rs = mysqli_stmt_get_result($st);
                if ($r = ($rs ? mysqli_fetch_assoc($rs) : null)) {
                    $stats['setor_hari_ini'] = (int)$r['setor_tgl'];
                    $stats['tarik_hari_ini'] = (int)$r['tarik_tgl'];
                    $stats['transaksi_hari_ini'] = (int)$r['cnt_tgl'];
                }
                mysqli_stmt_close($st);
            }

            $st2 = @mysqli_prepare(
                $db,
                "SELECT
                    COALESCE(SUM(CASE WHEN t.jenis = 'setor' THEN t.nominal ELSE -t.nominal END), 0) AS total_saldo,
                    COUNT(DISTINCT t.id_siswa) AS penabung
                 FROM tabungan_transaksi t
                 JOIN siswa s ON s.id_siswa = t.id_siswa AND s.school_id = t.school_id
                 WHERE t.school_id = ? AND s.status_siswa = 'Aktif'"
            );
            if ($st2) {
                mysqli_stmt_bind_param($st2, 'i', $school_id);
                mysqli_stmt_execute($st2);
                $rs2 = mysqli_stmt_get_result($st2);
                if ($r2 = ($rs2 ? mysqli_fetch_assoc($rs2) : null)) {
                    $stats['total_saldo_sekolah'] = (int)$r2['total_saldo'];
                    $stats['jumlah_penabung'] = (int)$r2['penabung'];
                }
                mysqli_stmt_close($st2);
            }
        } catch (Throwable $e) {
            error_log('[tabungan_rekap_harian_stats] ' . $e->getMessage());
        }
        return $stats;
    }
}

if (!function_exists('tabungan_riwayat_harian')) {
    function tabungan_riwayat_harian(mysqli $db, int $school_id, string $tanggal = '', int $id_kelas = 0, int $limit = 60): array {
        if (!tabungan_bootstrap($db)) {
            return [];
        }
        $where = ['t.school_id = ?'];
        $types = 'i';
        $vals = [$school_id];

        if ($tanggal !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            $where[] = 't.tanggal = ?';
            $types .= 's';
            $vals[] = $tanggal;
        }
        if ($id_kelas > 0) {
            $where[] = 'COALESCE(s.id_kelas, t.id_kelas) = ?';
            $types .= 'i';
            $vals[] = $id_kelas;
        }

        $limit = max(1, min(300, $limit));
        $sql = "SELECT t.id_transaksi, t.id_siswa, t.jenis, t.nominal, t.keterangan, t.metode,
                       t.tanggal, t.waktu, t.petugas_id, t.petugas_nama,
                       s.nama_siswa, s.nis, s.nisn, k.nama_kelas
                FROM tabungan_transaksi t
                JOIN siswa s ON s.id_siswa = t.id_siswa AND s.school_id = t.school_id
                LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
                WHERE " . implode(' AND ', $where) . "
                ORDER BY t.tanggal DESC, t.waktu DESC, t.id_transaksi DESC
                LIMIT ?";
        $types .= 'i';
        $vals[] = $limit;

        $rows = [];
        try {
            $st = @mysqli_prepare($db, $sql);
            if ($st) {
                mysqli_stmt_bind_param($st, $types, ...$vals);
                mysqli_stmt_execute($st);
                $rs = mysqli_stmt_get_result($st);
                if ($rs) {
                    while ($r = mysqli_fetch_assoc($rs)) {
                        $rows[] = $r;
                    }
                }
                mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
            return [];
        }
        return $rows;
    }
}

if (!function_exists('tabungan_daftar_saldo_siswa')) {
    function tabungan_daftar_saldo_siswa(mysqli $db, int $school_id, int $id_kelas = 0, string $cari = ''): array {
        if (!tabungan_bootstrap($db)) {
            return [];
        }
        $where = ["s.school_id = ?", "s.status_siswa = 'Aktif'"];
        $types = 'i';
        $vals = [$school_id];

        if ($id_kelas > 0) {
            $where[] = 's.id_kelas = ?';
            $types .= 'i';
            $vals[] = $id_kelas;
        }
        $cari = trim($cari);
        if ($cari !== '') {
            $like = '%' . $cari . '%';
            $where[] = '(s.nama_siswa LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)';
            $types .= 'sss';
            $vals[] = $like;
            $vals[] = $like;
            $vals[] = $like;
        }

        $sql = "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.id_kelas, k.nama_kelas,
                       COALESCE(SUM(CASE WHEN t.jenis = 'setor' THEN t.nominal ELSE 0 END), 0) AS total_setor,
                       COALESCE(SUM(CASE WHEN t.jenis = 'tarik' THEN t.nominal ELSE 0 END), 0) AS total_tarik,
                       COALESCE(SUM(CASE WHEN t.jenis = 'setor' THEN t.nominal ELSE -t.nominal END), 0) AS saldo,
                       COUNT(t.id_transaksi) AS jumlah_transaksi,
                       MAX(t.tanggal) AS terakhir_nabung
                FROM siswa s
                LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
                LEFT JOIN tabungan_transaksi t ON t.id_siswa = s.id_siswa AND t.school_id = s.school_id
                WHERE " . implode(' AND ', $where) . "
                GROUP BY s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.id_kelas, k.nama_kelas
                ORDER BY COALESCE(k.tingkat, 99) ASC, k.nama_kelas ASC, s.nama_siswa ASC";

        $rows = [];
        try {
            $st = @mysqli_prepare($db, $sql);
            if ($st) {
                mysqli_stmt_bind_param($st, $types, ...$vals);
                mysqli_stmt_execute($st);
                $rs = mysqli_stmt_get_result($st);
                if ($rs) {
                    while ($r = mysqli_fetch_assoc($rs)) {
                        $rows[] = $r;
                    }
                }
                mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
            return [];
        }
        return $rows;
    }
}
