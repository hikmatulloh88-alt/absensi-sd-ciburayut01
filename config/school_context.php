<?php
/**
 * Multi-School (SaaS) Context & Dynamic School Identity Helper untuk SICIBU.
 */

if (!function_exists('current_school_id')) {
    function current_school_id(): int
    {
        $sid = (int)($_SESSION['school_id'] ?? 1);
        return $sid > 0 ? $sid : 1;
    }
}

if (!function_exists('school_scope_sql')) {
    function school_scope_sql(string $alias = '', string $col = 'school_id'): string
    {
        $sid = current_school_id();
        $prefix = $alias !== '' ? $alias . '.' : '';
        return " AND {$prefix}`{$col}` = {$sid}";
    }
}

if (!function_exists('app_current_school')) {
    /**
     * Mengambil data profil sekolah aktif dari tabel `schools` berdasarkan $_SESSION['school_id'].
     */
    function app_current_school(mysqli $db, bool $forceRefresh = false): array
    {
        static $cache = [];
        $sid = current_school_id();
        if (!$forceRefresh && isset($cache[$sid])) {
            return $cache[$sid];
        }

        $row = null;
        $st = @mysqli_prepare($db, "SELECT * FROM schools WHERE id = ? LIMIT 1");
        if ($st) {
            mysqli_stmt_bind_param($st, 'i', $sid);
            mysqli_stmt_execute($st);
            $res = mysqli_stmt_get_result($st);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($st);
        }
        if (!$row && $sid !== 1) {
            $q1 = @mysqli_query($db, "SELECT * FROM schools WHERE id = 1 LIMIT 1");
            if ($q1) {
                $row = mysqli_fetch_assoc($q1);
            }
        }
        if (!$row) {
            $row = [
                'id'                 => $sid,
                'npsn'               => '20201005',
                'nama_sekolah'       => 'SDN CIBURAYUT 01',
                'nama_aplikasi'      => 'SICIBU',
                'tagline_aplikasi'   => 'Sistem Informasi Cerdas Administrasi & Buku Induk',
                'alamat'             => 'Kp. Ciburayut RT 06 RW 03',
                'desa_kelurahan'     => 'Ciburayut',
                'kecamatan'          => 'Cigombong',
                'kabupaten_kota'     => 'Bogor',
                'provinsi'           => 'Jawa Barat',
                'kepala_sekolah'     => 'Solihat, S.Pd, MM',
                'nip_kepala_sekolah' => '196910161992122002',
                'logo_sekolah'       => '',
                'status_aktif'       => 1,
                'masa_berlaku'       => null,
            ];
        }

        /* Lengkapi fallback kosong dari tabel legacy `sekolah` bila perlu */
        if (empty($row['alamat']) || empty($row['logo_sekolah'])) {
            $qs = @mysqli_query($db, "SELECT * FROM sekolah WHERE school_id = $sid OR id_sekolah = $sid ORDER BY (school_id = $sid) DESC, id_sekolah ASC LIMIT 1");
            if ($qs && ($rs = mysqli_fetch_assoc($qs))) {
                if (empty($row['alamat']) && !empty($rs['alamat'])) $row['alamat'] = $rs['alamat'];
                if (empty($row['desa_kelurahan']) && !empty($rs['desa'])) $row['desa_kelurahan'] = $rs['desa'];
                if (empty($row['kecamatan']) && !empty($rs['kecamatan'])) $row['kecamatan'] = $rs['kecamatan'];
                if (empty($row['kabupaten_kota']) && !empty($rs['kabupaten'])) $row['kabupaten_kota'] = $rs['kabupaten'];
                if (empty($row['provinsi']) && !empty($rs['provinsi'])) $row['provinsi'] = $rs['provinsi'];
                if (empty($row['kepala_sekolah']) && !empty($rs['kepala_sekolah'])) $row['kepala_sekolah'] = $rs['kepala_sekolah'];
                if (empty($row['nip_kepala_sekolah']) && !empty($rs['nip_kepala_sekolah'])) $row['nip_kepala_sekolah'] = $rs['nip_kepala_sekolah'];
                if (empty($row['logo_sekolah']) && !empty($rs['logo'])) $row['logo_sekolah'] = $rs['logo'];
            }
        }

        if (trim((string)($row['nama_aplikasi'] ?? '')) === '') {
            $row['nama_aplikasi'] = 'SICIBU';
        }
        if (trim((string)($row['tagline_aplikasi'] ?? '')) === '') {
            $row['tagline_aplikasi'] = 'Sistem Informasi Cerdas Administrasi & Buku Induk';
        }
        if (trim((string)($row['nama_sekolah'] ?? '')) === '') {
            $row['nama_sekolah'] = 'SDN CIBURAYUT 01';
        }

        $cache[$sid] = $row;
        return $row;
    }
}

if (!function_exists('school_full_address')) {
    function school_full_address(array $sch): string
    {
        $parts = [];
        foreach (['alamat', 'desa_kelurahan'] as $k) {
            $v = trim((string)($sch[$k] ?? ''));
            if ($v !== '') $parts[] = $v;
        }
        $kec = trim((string)($sch['kecamatan'] ?? ''));
        if ($kec !== '') {
            $parts[] = stripos($kec, 'kec') === 0 ? $kec : 'Kec. ' . $kec;
        }
        $kab = trim((string)($sch['kabupaten_kota'] ?? ''));
        if ($kab !== '') {
            $parts[] = (stripos($kab, 'kab') === 0 || stripos($kab, 'kota') === 0) ? $kab : 'Kab. ' . $kab;
        }
        return $parts ? implode(', ', $parts) : '-';
    }
}

if (!function_exists('school_logo_url')) {
    function school_logo_url(array $sch): string
    {
        $rel = trim((string)($sch['logo_sekolah'] ?? ''));
        if ($rel !== '') {
            $clean = ltrim(str_replace('\\', '/', $rel), '/');
            if (is_file(__DIR__ . '/../' . $clean)) {
                return '/absensi_sd/' . $clean;
            }
        }
        return '';
    }
}
