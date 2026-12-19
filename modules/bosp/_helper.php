<?php
/**
 * Helper Modul Administrasi & SPJ BOSP Sekolah Dasar (SICIBU).
 * Menyediakan skema database BOSP, Terbilang Rupiah, KOP sekolah, preset ARKAS/Pajak,
 * serta kalkulator Buku Kas Umum (BKU), Standing Instruction (SI), dan Penutupan Kas.
 */

if (!function_exists('bosp_h')) {
    function bosp_h($v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('bosp_school_where')) {
    function bosp_school_where(string $alias, int $school_id): string
    {
        $col = $alias !== '' ? ($alias . '.school_id') : 'school_id';
        if ($school_id <= 1) {
            return "($col = 1 OR $col IS NULL OR $col = 0)";
        }
        return "$col = " . (int)$school_id;
    }
}

if (!function_exists('bosp_csrf_token')) {
    function bosp_csrf_token(): string
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (empty($_SESSION['bosp_csrf_token'])) {
            $_SESSION['bosp_csrf_token'] = bin2hex(random_bytes(24));
        }
        return (string)$_SESSION['bosp_csrf_token'];
    }
}

if (!function_exists('bosp_verify_csrf')) {
    function bosp_verify_csrf(): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $sent = (string)($_POST['csrf_token'] ?? '');
        $real = (string)($_SESSION['bosp_csrf_token'] ?? '');
        return $sent !== '' && $real !== '' && hash_equals($real, $sent);
    }
}

if (!function_exists('bosp_rupiah')) {
    function bosp_rupiah($angka): string
    {
        $val = (int)round((float)$angka);
        $prefix = $val < 0 ? '-Rp ' : 'Rp ';
        return $prefix . number_format(abs($val), 0, ',', '.');
    }
}

if (!function_exists('bosp_terbilang_words')) {
    function bosp_terbilang_words(int $n): string
    {
        $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        if ($n < 12) {
            return $satuan[$n] ?? '';
        }
        if ($n < 20) {
            return bosp_terbilang_words($n - 10) . ' belas';
        }
        if ($n < 100) {
            return trim(bosp_terbilang_words((int)($n / 10)) . ' puluh ' . bosp_terbilang_words($n % 10));
        }
        if ($n < 200) {
            return trim('seratus ' . bosp_terbilang_words($n - 100));
        }
        if ($n < 1000) {
            return trim(bosp_terbilang_words((int)($n / 100)) . ' ratus ' . bosp_terbilang_words($n % 100));
        }
        if ($n < 2000) {
            return trim('seribu ' . bosp_terbilang_words($n - 1000));
        }
        if ($n < 1000000) {
            return trim(bosp_terbilang_words((int)($n / 1000)) . ' ribu ' . bosp_terbilang_words($n % 1000));
        }
        if ($n < 1000000000) {
            return trim(bosp_terbilang_words((int)($n / 1000000)) . ' juta ' . bosp_terbilang_words($n % 1000000));
        }
        if ($n < 1000000000000) {
            return trim(bosp_terbilang_words((int)($n / 1000000000)) . ' miliar ' . bosp_terbilang_words($n % 1000000000));
        }
        return trim(bosp_terbilang_words((int)($n / 1000000000000)) . ' triliun ' . bosp_terbilang_words($n % 1000000000000));
    }
}

if (!function_exists('bosp_terbilang')) {
    function bosp_terbilang($angka): string
    {
        $val = (int)round((float)$angka);
        if ($val === 0) {
            return 'Nol Rupiah';
        }
        $sign = $val < 0 ? 'Minus ' : '';
        $words = trim((string)preg_replace('/\s+/', ' ', bosp_terbilang_words(abs($val))));
        return $sign . ucwords($words) . ' Rupiah';
    }
}

if (!function_exists('bosp_tgl_indo')) {
    function bosp_tgl_indo(?string $dateStr): string
    {
        $raw = trim((string)($dateStr ?? ''));
        if ($raw === '' || $raw === '0000-00-00') return '-';
        $ts = strtotime($raw);
        if ($ts === false) return $raw;
        $bulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        return (int)date('j', $ts) . ' ' . ($bulan[(int)date('n', $ts)] ?? date('m', $ts)) . ' ' . date('Y', $ts);
    }
}

if (!function_exists('bosp_hari_indo')) {
    function bosp_hari_indo(?string $dateStr): string
    {
        $ts = strtotime((string)($dateStr ?? ''));
        if ($ts === false) return 'Senin';
        $days = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
        ];
        return $days[date('l', $ts)] ?? 'Senin';
    }
}

if (!function_exists('bosp_bulan_nama')) {
    function bosp_bulan_nama(int $m): string
    {
        $bulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        return $bulan[$m] ?? 'Desember';
    }
}

if (!function_exists('bosp_rkas_bulan_label')) {
    /**
     * Label manusiawi slot bulan RAPBS (0 = Tahunan / 1 Tahun, 1..12 = Januari..Desember).
     */
    function bosp_rkas_bulan_label(int $bulan, bool $short = false): string
    {
        if ($bulan < 1 || $bulan > 12) {
            return $short ? 'Thn' : 'Tahunan (1 Tahun)';
        }
        $full = bosp_bulan_nama($bulan);
        return $short ? mb_substr($full, 0, 3) : $full;
    }
}

if (!function_exists('bosp_normalize_sumber_dana')) {
    /**
     * Seragamkan penamaan sumber dana BOSP (BOSP Reguler, BOSP Kinerja / BOSKIN, Daerah, Afirmasi, SiLPA).
     */
    function bosp_normalize_sumber_dana(string $raw): string
    {
        $t = trim($raw);
        if ($t === '') return 'BOSP Reguler';
        $low = strtolower($t);
        if (strpos($low, 'kinerja') !== false || strpos($low, 'boskin') !== false) return 'BOSP Kinerja';
        if (strpos($low, 'reguler') !== false) return 'BOSP Reguler';
        if (strpos($low, 'daerah') !== false || strpos($low, 'bosda') !== false) return 'BOSP Daerah';
        if (strpos($low, 'afirmasi') !== false) return 'BOSP Afirmasi';
        if (strpos($low, 'silpa') !== false) return 'SiLPA';
        return $t;
    }
}

if (!function_exists('bosp_sumber_short_label')) {
    function bosp_sumber_short_label(string $sumber): string
    {
        $n = bosp_normalize_sumber_dana($sumber);
        $map = [
            'BOSP Reguler'  => 'Reguler',
            'BOSP Kinerja'  => 'BOS Kinerja',
            'BOSP Daerah'   => 'Daerah',
            'BOSP Afirmasi' => 'Afirmasi',
            'SiLPA'         => 'SiLPA',
        ];
        return $map[$n] ?? $n;
    }
}

if (!function_exists('bosp_sumber_sql_clause')) {
    /**
     * Bangun klausa SQL WHERE (tanpa awalan AND) untuk menyaring sumber dana pada tabel bosp_transaksi / bosp_rkas.
     */
    function bosp_sumber_sql_clause(mysqli $db, string $col, string $sumberFilter): string
    {
        $f = trim($sumberFilter);
        if ($f === '' || strcasecmp($f, 'Semua') === 0) return '';
        $norm = bosp_normalize_sumber_dana($f);
        if ($norm === 'BOSP Reguler' && strcasecmp($f, 'Tahap 1') !== 0 && strcasecmp($f, 'Tahap 2') !== 0) {
            return "{$col} IN ('BOSP Reguler','BOS Reguler','Tahap 1','Tahap 2')";
        }
        if ($norm === 'BOSP Kinerja') {
            return "{$col} IN ('BOSP Kinerja','BOS Kinerja','BOSKIN')";
        }
        if ($norm === 'BOSP Afirmasi') {
            return "{$col} IN ('BOSP Afirmasi','Afirmasi')";
        }
        if ($norm === 'BOSP Daerah') {
            return "{$col} IN ('BOSP Daerah','BOS Daerah','BOSDA')";
        }
        return "{$col} = '" . mysqli_real_escape_string($db, $f) . "'";
    }
}

if (!function_exists('bosp_si_sumber_sql_clause')) {
    /**
     * Bangun klausa SQL WHERE (tanpa awalan AND) untuk kolom sumber_dana bosp_si yang berbentuk deskriptif (mis. "Dana BOSP Kinerja Tahun Anggaran 2026").
     */
    function bosp_si_sumber_sql_clause(mysqli $db, string $col, string $sumberFilter): string
    {
        $f = trim($sumberFilter);
        if ($f === '' || strcasecmp($f, 'Semua') === 0) return '';
        $norm = bosp_normalize_sumber_dana($f);
        if ($norm === 'BOSP Reguler' && strcasecmp($f, 'Tahap 1') !== 0 && strcasecmp($f, 'Tahap 2') !== 0) {
            // Sertakan SI lama yang tersimpan sebagai "Dana BOSP Tahun Anggaran ..." selama bukan Kinerja/Daerah/Afirmasi/SiLPA
            return "(LOWER($col) LIKE '%reguler%' OR $col IN ('BOSP Reguler','BOS Reguler','Tahap 1','Tahap 2','') OR (LOWER($col) NOT LIKE '%kinerja%' AND LOWER($col) NOT LIKE '%boskin%' AND LOWER($col) NOT LIKE '%daerah%' AND LOWER($col) NOT LIKE '%bosda%' AND LOWER($col) NOT LIKE '%afirmasi%' AND LOWER($col) NOT LIKE '%silpa%'))";
        }
        if ($norm === 'BOSP Kinerja') {
            return "(LOWER($col) LIKE '%kinerja%' OR LOWER($col) LIKE '%boskin%')";
        }
        if ($norm === 'BOSP Daerah') {
            return "(LOWER($col) LIKE '%daerah%' OR LOWER($col) LIKE '%bosda%')";
        }
        if ($norm === 'BOSP Afirmasi') {
            return "LOWER($col) LIKE '%afirmasi%'";
        }
        if ($norm === 'SiLPA') {
            return "LOWER($col) LIKE '%silpa%'";
        }
        return "$col LIKE '%" . mysqli_real_escape_string($db, $f) . "%'";
    }
}

if (!function_exists('bosp_roman_month')) {
    function bosp_roman_month(int $m): string
    {
        $map = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ];
        return $map[$m] ?? 'I';
    }
}

if (!function_exists('bosp_ensure_schema')) {
    function bosp_ensure_schema(mysqli $db): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        $sig = 'bosp_v2_' . (int)@filemtime(__FILE__) . '_' . (int)@filesize(__FILE__);
        if (function_exists('app_schema_needs_migration') && !app_schema_needs_migration($db, 'bosp_schema', $sig)) {
            return;
        }

        $ddls = [
            "CREATE TABLE IF NOT EXISTS bosp_setting (
                id_setting INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                tahun_anggaran INT UNSIGNED NOT NULL DEFAULT 2026,
                nama_bank VARCHAR(120) NOT NULL DEFAULT 'Bank BJB',
                cabang_bank VARCHAR(120) NOT NULL DEFAULT 'KCP Cigombong',
                no_rekening_sekolah VARCHAR(60) NOT NULL DEFAULT '',
                nama_rekening_sekolah VARCHAR(150) NOT NULL DEFAULT '',
                npwp_sekolah VARCHAR(40) NOT NULL DEFAULT '',
                pagu_tahunan BIGINT UNSIGNED NOT NULL DEFAULT 0,
                kepsek_nama VARCHAR(150) NOT NULL DEFAULT '',
                kepsek_nip VARCHAR(60) NOT NULL DEFAULT '',
                kepsek_nik VARCHAR(40) NOT NULL DEFAULT '',
                kepsek_hp VARCHAR(30) NOT NULL DEFAULT '',
                bendahara_nama VARCHAR(150) NOT NULL DEFAULT '',
                bendahara_nip VARCHAR(60) NOT NULL DEFAULT '',
                bendahara_nik VARCHAR(40) NOT NULL DEFAULT '',
                bendahara_hp VARCHAR(30) NOT NULL DEFAULT '',
                operator_nama VARCHAR(150) NOT NULL DEFAULT '',
                operator_nip VARCHAR(60) NOT NULL DEFAULT '',
                komite_nama VARCHAR(150) NOT NULL DEFAULT '',
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_bosp_setting_school (school_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_rkas (
                id_rkas BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                tahun INT UNSIGNED NOT NULL DEFAULT 2026,
                bulan TINYINT UNSIGNED NOT NULL DEFAULT 0,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
                no_urut INT UNSIGNED NOT NULL DEFAULT 0,
                kode_kegiatan VARCHAR(40) NOT NULL DEFAULT '',
                nama_kegiatan VARCHAR(255) NOT NULL DEFAULT '',
                kode_rekening VARCHAR(40) NOT NULL DEFAULT '',
                nama_rekening VARCHAR(255) NOT NULL DEFAULT '',
                kode_item VARCHAR(20) NOT NULL DEFAULT '',
                uraian VARCHAR(255) NOT NULL,
                jenis_belanja VARCHAR(40) NOT NULL DEFAULT 'Belanja Operasi',
                anggaran BIGINT NOT NULL DEFAULT 0,
                realisasi BIGINT NOT NULL DEFAULT 0,
                status_spj ENUM('belum','sebagian','selesai') NOT NULL DEFAULT 'belum',
                catatan VARCHAR(255) NOT NULL DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bosp_rkas_school (school_id, tahun, kode_kegiatan, kode_rekening),
                KEY idx_bosp_rkas_bulan (school_id, tahun, bulan)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_rekanan (
                id_rekanan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                kategori ENUM('toko','ptk','jasa','lainnya') NOT NULL DEFAULT 'toko',
                nama_penerima VARCHAR(160) NOT NULL,
                jenis_transfer ENUM('Rekening Bank','VA') NOT NULL DEFAULT 'Rekening Bank',
                nama_bank VARCHAR(100) NOT NULL DEFAULT '',
                no_rekening VARCHAR(60) NOT NULL DEFAULT '',
                atas_nama VARCHAR(160) NOT NULL DEFAULT '',
                npwp VARCHAR(40) NOT NULL DEFAULT '',
                alamat VARCHAR(255) NOT NULL DEFAULT '',
                no_hp VARCHAR(30) NOT NULL DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_bosp_rek_school (school_id, kategori, nama_penerima)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_si (
                id_si BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                tahun INT UNSIGNED NOT NULL DEFAULT 2026,
                nomor_surat VARCHAR(120) NOT NULL,
                tanggal_surat DATE NOT NULL,
                lampiran VARCHAR(120) NOT NULL DEFAULT '1 (Satu) Berkas Rincian Rekening',
                perihal VARCHAR(255) NOT NULL DEFAULT 'Permohonan Pemindahbukuan / Transfer Dana BOSP',
                bank_tujuan VARCHAR(160) NOT NULL DEFAULT '',
                sumber_dana VARCHAR(160) NOT NULL DEFAULT 'Dana BOSP Reguler',
                tujuan_penggunaan VARCHAR(255) NOT NULL DEFAULT '',
                total_nominal BIGINT UNSIGNED NOT NULL DEFAULT 0,
                catatan TEXT NULL,
                items_json LONGTEXT NULL,
                created_by INT UNSIGNED NULL DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bosp_si_school (school_id, tahun, tanggal_surat)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_transaksi (
                id_trx BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                tahun INT UNSIGNED NOT NULL DEFAULT 2026,
                jenis ENUM('terima','belanja') NOT NULL DEFAULT 'belanja',
                tahap VARCHAR(40) NOT NULL DEFAULT 'Tahap 1',
                tanggal DATE NOT NULL,
                no_bukti VARCHAR(80) NOT NULL,
                kode_kegiatan VARCHAR(120) NOT NULL DEFAULT '',
                kode_rekening VARCHAR(120) NOT NULL DEFAULT '',
                jenis_belanja VARCHAR(60) NOT NULL DEFAULT 'Barang & Jasa',
                uraian VARCHAR(255) NOT NULL,
                id_rekanan INT UNSIGNED NULL DEFAULT NULL,
                penerima_nama VARCHAR(160) NOT NULL DEFAULT '',
                penerima_alamat VARCHAR(255) NOT NULL DEFAULT '',
                penerima_npwp VARCHAR(40) NOT NULL DEFAULT '',
                cara_bayar VARCHAR(30) NOT NULL DEFAULT 'Non-Tunai / Bank',
                nominal_bruto BIGINT NOT NULL DEFAULT 0,
                ppn BIGINT NOT NULL DEFAULT 0,
                pph_jenis VARCHAR(30) NOT NULL DEFAULT '',
                pph_nilai BIGINT NOT NULL DEFAULT 0,
                status_pajak ENUM('none','belum_setor','sudah_setor') NOT NULL DEFAULT 'none',
                ntpn VARCHAR(60) NOT NULL DEFAULT '',
                tgl_setor_pajak DATE NULL DEFAULT NULL,
                items_json LONGTEXT NULL,
                rkas_links_json TEXT NULL,
                catatan TEXT NULL,
                created_by INT UNSIGNED NULL DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bosp_trx_school (school_id, tahun, tanggal),
                KEY idx_bosp_trx_jenis (school_id, jenis, tanggal)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];

        foreach ($ddls as $sql) {
            try {
                @mysqli_query($db, $sql);
            } catch (Throwable $e) {
                error_log('[bosp_ensure_schema] ' . $e->getMessage());
            }
        }

        // Tambah kolom baru jika instalasi lama belum memiliki kolom tersebut
        $alters = [
            ['bosp_rkas', 'bulan', "ALTER TABLE bosp_rkas ADD COLUMN bulan TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER tahun, ADD KEY idx_bosp_rkas_bulan (school_id, tahun, bulan)"],
            ['bosp_setting', 'komite_nama', "ALTER TABLE bosp_setting ADD COLUMN komite_nama VARCHAR(150) NOT NULL DEFAULT '' AFTER operator_nip"],
            ['bosp_setting', 'kepsek_nik', "ALTER TABLE bosp_setting ADD COLUMN kepsek_nik VARCHAR(40) NOT NULL DEFAULT '' AFTER kepsek_nip"],
            ['bosp_setting', 'kepsek_hp', "ALTER TABLE bosp_setting ADD COLUMN kepsek_hp VARCHAR(30) NOT NULL DEFAULT '' AFTER kepsek_nik"],
            ['bosp_setting', 'bendahara_nik', "ALTER TABLE bosp_setting ADD COLUMN bendahara_nik VARCHAR(40) NOT NULL DEFAULT '' AFTER bendahara_nip"],
            ['bosp_setting', 'bendahara_hp', "ALTER TABLE bosp_setting ADD COLUMN bendahara_hp VARCHAR(30) NOT NULL DEFAULT '' AFTER bendahara_nik"],
            ['bosp_transaksi', 'rkas_links_json', "ALTER TABLE bosp_transaksi ADD COLUMN rkas_links_json TEXT NULL AFTER items_json"],
            ['bosp_rekanan', 'jenis_transfer', "ALTER TABLE bosp_rekanan ADD COLUMN jenis_transfer ENUM('Rekening Bank','VA') NOT NULL DEFAULT 'Rekening Bank' AFTER nama_penerima"],
            ['bosp_rekanan', 'atas_nama', "ALTER TABLE bosp_rekanan ADD COLUMN atas_nama VARCHAR(160) NOT NULL DEFAULT '' AFTER no_rekening"],
        ];
        foreach ($alters as $alt) {
            try {
                $chk = @mysqli_query($db, "SHOW COLUMNS FROM {$alt[0]} LIKE '{$alt[1]}'");
                if ($chk && mysqli_num_rows($chk) === 0) {
                    @mysqli_query($db, $alt[2]);
                }
            } catch (Throwable $ignored) {}
        }

        if (function_exists('app_schema_meta_set')) {
            app_schema_meta_set($db, 'bosp_schema', $sig);
        }
    }
}

if (!function_exists('bosp_get_kop')) {
    function bosp_get_kop(mysqli $db, int $school_id, array $school_ctx): array
    {
        $suratHelper = __DIR__ . '/../surat/_helper.php';
        if (is_file($suratHelper)) {
            require_once $suratHelper;
            if (function_exists('surat_ensure_schema') && function_exists('surat_get_kop')) {
                surat_ensure_schema($db);
                return surat_get_kop($db, $school_id, $school_ctx);
            }
        }
        $namaSekolah = strtoupper(trim((string)($school_ctx['nama_sekolah'] ?? 'SDN CIBURAYUT 01'))) ?: 'SDN CIBURAYUT 01';
        $kec = trim((string)($school_ctx['kecamatan'] ?? 'Cigombong')) ?: 'Cigombong';
        $kab = trim((string)($school_ctx['kabupaten_kota'] ?? 'Bogor')) ?: 'Bogor';
        return [
            'kop_baris_1'        => 'PEMERINTAH KABUPATEN ' . strtoupper($kab),
            'kop_baris_2'        => 'DINAS PENDIDIKAN',
            'kop_baris_3'        => $namaSekolah,
            'kop_alamat'         => trim((string)($school_ctx['alamat'] ?? '')),
            'kop_kontak'         => !empty($school_ctx['npsn']) ? ('NPSN: ' . $school_ctx['npsn']) : '',
            'npsn_nomor'         => trim((string)($school_ctx['npsn'] ?? '20201005')),
            'tempat_ttd'         => $kec,
            'kepala_sekolah'     => trim((string)($school_ctx['kepala_sekolah'] ?? '')),
            'nip_kepala'         => trim((string)($school_ctx['nip_kepala_sekolah'] ?? '')),
            'logo_kiri'          => '',
            'logo_kanan'         => '',
        ];
    }
}

if (!function_exists('bosp_get_setting')) {
    function bosp_get_setting(mysqli $db, int $school_id, array $school_ctx, array $kop = []): array
    {
        $namaSekolah = strtoupper(trim((string)($kop['kop_baris_3'] ?? $school_ctx['nama_sekolah'] ?? 'SDN CIBURAYUT 01'))) ?: 'SDN CIBURAYUT 01';
        $isCiburayut01 = ($school_id <= 1 || trim((string)($kop['npsn_nomor'] ?? ($school_ctx['npsn'] ?? ''))) === '20201005');
        $def = [
            'school_id'             => $school_id,
            'tahun_anggaran'        => (int)date('Y'),
            'nama_bank'             => 'Bank BJB',
            'cabang_bank'           => $isCiburayut01 ? 'KCP Ciawi' : ('KCP ' . trim((string)($school_ctx['kecamatan'] ?? 'Cigombong'))),
            'no_rekening_sekolah'   => $isCiburayut01 ? '0120544535100' : '',
            'nama_rekening_sekolah' => $isCiburayut01 ? '20201005 SD N CIBURAYUT 01' : ('BOS ' . $namaSekolah),
            'npwp_sekolah'          => $isCiburayut01 ? '005295837434000' : '',
            'pagu_tahunan'          => 0,
            'kepsek_nama'           => trim((string)($kop['kepala_sekolah'] ?? $school_ctx['kepala_sekolah'] ?? '')) ?: ($isCiburayut01 ? 'SOLIHAT, S.Pd, MM.' : ''),
            'kepsek_nip'            => trim((string)($kop['nip_kepala'] ?? $school_ctx['nip_kepala_sekolah'] ?? '')) ?: ($isCiburayut01 ? '196910161992122001' : ''),
            'kepsek_nik'            => $isCiburayut01 ? '3201275610690006' : '',
            'kepsek_hp'             => $isCiburayut01 ? '082112007335' : '',
            'bendahara_nama'        => $isCiburayut01 ? 'IRFAN NURISMAN S.Pd.' : '',
            'bendahara_nip'         => $isCiburayut01 ? '198510242023211004' : '',
            'bendahara_nik'         => $isCiburayut01 ? '3201382410850001' : '',
            'bendahara_hp'          => $isCiburayut01 ? '085885498746' : '',
            'operator_nama'         => '',
            'operator_nip'          => '',
            'komite_nama'           => '',
        ];

        try {
            $st = @mysqli_prepare($db, "SELECT * FROM bosp_setting WHERE school_id = ? LIMIT 1");
            if ($st) {
                mysqli_stmt_bind_param($st, 'i', $school_id);
                mysqli_stmt_execute($st);
                $rs = mysqli_stmt_get_result($st);
                $row = $rs ? mysqli_fetch_assoc($rs) : null;
                mysqli_stmt_close($st);
                if ($row) {
                    $preserveIfEmpty = [
                        'cabang_bank', 'no_rekening_sekolah', 'nama_rekening_sekolah', 'npwp_sekolah',
                        'kepsek_nama', 'kepsek_nip', 'kepsek_nik', 'kepsek_hp',
                        'bendahara_nama', 'bendahara_nip', 'bendahara_nik', 'bendahara_hp',
                    ];
                    foreach ($def as $k => $v) {
                        if (array_key_exists($k, $row)) {
                            if (is_int($v)) {
                                $def[$k] = (int)$row[$k];
                            } else {
                                $val = trim((string)($row[$k] ?? ''));
                                if ($val !== '' || !in_array($k, $preserveIfEmpty, true)) {
                                    $def[$k] = $val;
                                }
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[bosp_get_setting] ' . $e->getMessage());
        }

        return $def;
    }
}

if (!function_exists('bosp_next_si_nomor')) {
    function bosp_next_si_nomor(mysqli $db, int $school_id, array $kop, string $dateStr): string
    {
        $ts = strtotime($dateStr) ?: time();
        $year = (int)date('Y', $ts);
        $npsn = preg_replace('/[^A-Za-z0-9.\-]/', '', trim((string)($kop['npsn_nomor'] ?? '20201005'))) ?: '20201005';
        $maxSeq = 0;

        try {
            $sch = bosp_school_where('', $school_id);
            $q = @mysqli_query($db, "SELECT nomor_surat FROM bosp_si WHERE $sch AND YEAR(tanggal_surat) = $year");
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    if (preg_match('~^\s*[^/]+/\s*(\d{1,5})(?:\s*/|\s*$)~', (string)($r['nomor_surat'] ?? ''), $m)) {
                        $n = (int)$m[1];
                        if ($n > $maxSeq) $maxSeq = $n;
                    }
                }
            }
            $qa = @mysqli_query($db, "SELECT nomor_surat FROM surat_arsip WHERE $sch AND YEAR(tanggal_surat) = $year");
            if ($qa) {
                while ($r = mysqli_fetch_assoc($qa)) {
                    if (preg_match('~^\s*[^/]+/\s*(\d{1,5})(?:\s*/|\s*$)~', (string)($r['nomor_surat'] ?? ''), $m)) {
                        $n = (int)$m[1];
                        if ($n > $maxSeq) $maxSeq = $n;
                    }
                }
            }
        } catch (Throwable $ignored) {}

        $minStart = max(1, (int)($kop['nomor_awal_tahun'] ?? 1));
        $seq = max($minStart, $maxSeq + 1);
        $kodeUnit = ($school_id <= 1 || $npsn === '20201005') ? 'SDNCBR01-Keu' : ($npsn . '-Keu');
        return sprintf('400.3.5.5/%03d/%s/%d', $seq, $kodeUnit, $year);
    }
}

if (!function_exists('bosp_next_bukti_no')) {
    function bosp_next_bukti_no(mysqli $db, int $school_id, string $dateStr, string $jenis = 'belanja'): string
    {
        $ts = strtotime($dateStr) ?: time();
        $year = (int)date('Y', $ts);
        $mon = (int)date('n', $ts);
        $rom = bosp_roman_month($mon);
        $prefix = $jenis === 'terima' ? 'BKM' : 'BKU';
        $maxSeq = 0;

        try {
            $sch = bosp_school_where('', $school_id);
            $q = @mysqli_query($db, "SELECT no_bukti FROM bosp_transaksi WHERE $sch AND tahun = $year AND jenis = '" . ($jenis === 'terima' ? 'terima' : 'belanja') . "'");
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $nb = (string)($r['no_bukti'] ?? '');
                    if (preg_match('~(?:BKU|BKM|KW|BPU)[-\/\s]*(\d{1,4})\b~i', $nb, $m)) {
                        $n = (int)$m[1];
                        if ($n < 1900 && $n > $maxSeq) $maxSeq = $n;
                    } elseif (preg_match_all('~\b(\d{1,4})\b~', $nb, $ms)) {
                        foreach ($ms[1] as $cand) {
                            $n = (int)$cand;
                            if ($n > 0 && $n < 1900 && $n > $maxSeq) {
                                $maxSeq = $n;
                                break;
                            }
                        }
                    }
                }
            }
        } catch (Throwable $ignored) {}

        return sprintf('%s-%03d/BOSP/%s/%d', $prefix, $maxSeq + 1, $rom, $year);
    }
}

if (!function_exists('bosp_kode_kegiatan_presets')) {
    function bosp_kode_kegiatan_presets(): array
    {
        return [
            '03.03 — Pelaksanaan Kegiatan Pembelajaran & Ekstrakurikuler',
            '04.06 — Pengembangan Profesi Guru & Tenaga Kependidikan',
            '05.05 — Pelaksanaan Administrasi Kegiatan Sekolah (ATK/Cetak/Rapat)',
            '05.08 — Pemeliharaan Sarana dan Prasarana Sekolah',
            '06.07 — Pembiayaan Langganan Daya dan Jasa (Listrik/Internet/Air)',
            '07.12 — Pembayaran Honor Guru & Tenaga Kependidikan Non-ASN',
            '08.04 — Pelaksanaan Asesmen / Evaluasi Pembelajaran (ANBK/STS/SAS)',
            '02.02 — Pengembangan Perpustakaan & Pojok Baca',
            '03.01 — Pelaksanaan Sistem Penerimaan Murid Baru (SPMB/PPDB)',
            '05.09 — Penyediaan Alat Multi Media Pembelajaran (TIK/Modal)',
        ];
    }
}

if (!function_exists('bosp_kode_rekening_presets')) {
    function bosp_kode_rekening_presets(): array
    {
        return [
            '5.1.02.01.01.0024 — Belanja Alat/Bahan untuk Kegiatan Kantor - Alat Tulis Kantor',
            '5.1.02.01.01.0026 — Belanja Alat/Bahan untuk Kegiatan Kantor - Bahan Cetak/Penggandaan',
            '5.1.02.01.01.0052 — Belanja Makanan dan Minuman Rapat / Kegiatan Sekolah',
            '5.1.02.01.01.0012 — Belanja Bahan Lainnya / Perlengkapan Pemeliharaan & Kebersihan',
            '5.1.02.02.01.0013 — Belanja Jasa Tenaga Pendidikan / Honorarium PTK Non-ASN',
            '5.1.02.02.01.0061 — Belanja Tagihan Listrik / Internet / PDAM',
            '5.1.02.02.01.0003 — Honorarium Narasumber / Jasa Pemeliharaan / Kebersihan',
            '5.1.02.03.02.0036 — Belanja Pemeliharaan Bangunan / Sarpras Sekolah',
            '5.1.02.04.01.0001 — Belanja Perjalanan Dinas Dalam Daerah (SPPD)',
            '5.2.02.10.01.0002 — Belanja Modal Peralatan Personal Komputer / TIK',
            '5.2.05.01.01.0001 — Belanja Modal Buku Perpustakaan / Bahan Pustaka',
        ];
    }
}

if (!function_exists('bosp_rkas_known_rekening_map')) {
    /**
     * Peta kode_rekening => nama_rekening dari preset resmi & data RKAS sekolah yang sudah tersimpan.
     */
    function bosp_rkas_known_rekening_map(mysqli $db, int $school_id, int $tahun): array
    {
        $map = [];
        foreach (bosp_kode_rekening_presets() as $row) {
            $parts = explode('—', $row, 2);
            if (count($parts) === 2) {
                $k = trim($parts[0]);
                $v = trim($parts[1]);
                if ($k !== '' && $v !== '') $map[$k] = $v;
            }
        }
        try {
            $sch = bosp_school_where('', $school_id);
            $q = @mysqli_query(
                $db,
                "SELECT kode_rekening, MAX(nama_rekening) AS nama_rekening
                 FROM bosp_rkas
                 WHERE $sch AND tahun = " . (int)$tahun . " AND kode_rekening <> '' AND nama_rekening <> ''
                 GROUP BY kode_rekening"
            );
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $k = trim((string)($r['kode_rekening'] ?? ''));
                    $v = trim((string)($r['nama_rekening'] ?? ''));
                    if ($k !== '' && $v !== '') $map[$k] = $v;
                }
            }
        } catch (Throwable $ignored) {}
        return $map;
    }
}

if (!function_exists('bosp_tax_presets')) {
    /**
     * Referensi tarif pajak praktis BOSP (Bendahara Sekolah):
     * Membantu perhitungan cepat DPP, PPN (11%), PPh Ps. 21/22/23.
     */
    function bosp_tax_presets(): array
    {
        return [
            'bebas' => ['label' => 'Tanpa Pungutan Pajak (<= Rp 2 Juta / Non-Objek)', 'ppn_rate' => 0.0, 'pph_jenis' => '', 'pph_rate' => 0.0],
            'siplah_pmk58' => ['label' => 'SIPLah Marketplace PMK 58 (Dipungut Sistem SIPLah · Sekolah Rp 0)', 'ppn_rate' => 0.0, 'pph_jenis' => '', 'pph_rate' => 0.0],
            'ppn11_only' => ['label' => 'PPN 11% Saja (DPP = Bruto / 1.11)', 'ppn_rate' => 0.11, 'pph_jenis' => '', 'pph_rate' => 0.0],
            'barang_pkp_npwp' => ['label' => 'Belanja Barang > 2 Jt PKP ber-NPWP (PPN 11% + PPh 22 1,5%)', 'ppn_rate' => 0.11, 'pph_jenis' => 'PPh Ps. 22', 'pph_rate' => 0.015],
            'barang_pkp_non_npwp' => ['label' => 'Belanja Barang > 2 Jt Non-NPWP (PPN 11% + PPh 22 3%)', 'ppn_rate' => 0.11, 'pph_jenis' => 'PPh Ps. 22', 'pph_rate' => 0.03],
            'pph22_nonpkp' => ['label' => 'Belanja Barang Non-PKP (PPh Ps. 22 1,5% Saja)', 'ppn_rate' => 0.0, 'pph_jenis' => 'PPh Ps. 22', 'pph_rate' => 0.015],
            'jasa_npwp' => ['label' => 'Belanja Jasa / Sewa ber-NPWP (PPh Ps. 23 2%)', 'ppn_rate' => 0.0, 'pph_jenis' => 'PPh Ps. 23', 'pph_rate' => 0.02],
            'jasa_non_npwp' => ['label' => 'Belanja Jasa / Sewa Non-NPWP (PPh Ps. 23 4%)', 'ppn_rate' => 0.0, 'pph_jenis' => 'PPh Ps. 23', 'pph_rate' => 0.04],
            'honor_21_5' => ['label' => 'Honorarium / Narasumber Gol III / ber-NPWP (PPh Ps. 21 5%)', 'ppn_rate' => 0.0, 'pph_jenis' => 'PPh Ps. 21', 'pph_rate' => 0.05],
            'honor_21_6' => ['label' => 'Honorarium Non-NPWP (PPh Ps. 21 6%)', 'ppn_rate' => 0.0, 'pph_jenis' => 'PPh Ps. 21', 'pph_rate' => 0.06],
            'honor_21_15' => ['label' => 'Honorarium PNS Gol IV (PPh Ps. 21 15%)', 'ppn_rate' => 0.0, 'pph_jenis' => 'PPh Ps. 21', 'pph_rate' => 0.15],
        ];
    }
}

if (!function_exists('bosp_bku_summary')) {
    function bosp_bku_summary(mysqli $db, int $school_id, int $tahun, int $bulanMax = 12, string $sumberFilter = 'Semua'): array
    {
        $sch = bosp_school_where('', $school_id);
        $bulanMax = max(1, min(12, $bulanMax));
        $endDate = sprintf('%04d-%02d-31', $tahun, $bulanMax);
        $srcCond = bosp_sumber_sql_clause($db, 'tahap', $sumberFilter);
        $srcSql = $srcCond !== '' ? (' AND ' . $srcCond) : '';

        $out = [
            'terima_total'        => 0,
            'belanja_total'       => 0,
            'saldo_buku'          => 0,
            'terima_bulan_ini'    => 0,
            'belanja_bulan_ini'   => 0,
            'ppn_total'           => 0,
            'pph_total'           => 0,
            'pajak_total'         => 0,
            'pajak_sudah_setor'   => 0,
            'pajak_belum_setor'   => 0,
            'jml_terima'          => 0,
            'jml_belanja'         => 0,
            'tahap_totals'        => [],
            'by_sumber'           => [],
        ];

        try {
            $q = @mysqli_query(
                $db,
                "SELECT jenis, tahap, MONTH(tanggal) AS bln, nominal_bruto, ppn, pph_nilai, status_pajak
                 FROM bosp_transaksi
                 WHERE $sch AND tahun = $tahun AND tanggal <= '$endDate' $srcSql"
            );
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $nom = (int)($r['nominal_bruto'] ?? 0);
                    $bln = (int)($r['bln'] ?? 0);
                    $thp = trim((string)($r['tahap'] ?? 'Tahap 1'));
                    $fam = in_array($thp, ['Tahap 1', 'Tahap 2'], true) ? 'BOSP Reguler' : bosp_normalize_sumber_dana($thp);
                    if (!isset($out['by_sumber'][$fam])) {
                        $out['by_sumber'][$fam] = ['terima' => 0, 'belanja' => 0, 'saldo' => 0, 'pajak_belum' => 0];
                    }
                    if (($r['jenis'] ?? '') === 'terima') {
                        $out['terima_total'] += $nom;
                        $out['jml_terima']++;
                        $out['by_sumber'][$fam]['terima'] += $nom;
                        if ($bln === $bulanMax) $out['terima_bulan_ini'] += $nom;
                    } else {
                        $out['belanja_total'] += $nom;
                        $out['jml_belanja']++;
                        $out['by_sumber'][$fam]['belanja'] += $nom;
                        if ($bln === $bulanMax) $out['belanja_bulan_ini'] += $nom;
                        $out['tahap_totals'][$thp] = ($out['tahap_totals'][$thp] ?? 0) + $nom;

                        $ppn = max(0, (int)($r['ppn'] ?? 0));
                        $pph = max(0, (int)($r['pph_nilai'] ?? 0));
                        $pjk = $ppn + $pph;
                        if ($pjk > 0) {
                            $out['ppn_total'] += $ppn;
                            $out['pph_total'] += $pph;
                            $out['pajak_total'] += $pjk;
                            if (($r['status_pajak'] ?? '') === 'sudah_setor') {
                                $out['pajak_sudah_setor'] += $pjk;
                            } else {
                                $out['pajak_belum_setor'] += $pjk;
                                $out['by_sumber'][$fam]['pajak_belum'] += $pjk;
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[bosp_bku_summary] ' . $e->getMessage());
        }

        foreach ($out['by_sumber'] as $k => $v) {
            $out['by_sumber'][$k]['saldo'] = $v['terima'] - $v['belanja'];
        }
        $out['saldo_buku'] = $out['terima_total'] - $out['belanja_total'];
        return $out;
    }
}

if (!function_exists('bosp_recalc_rkas_realisasi')) {
    /**
     * Hitung ulang realisasi anggaran setiap baris bosp_rkas dari transaksi belanja BOSP.
     */
    function bosp_recalc_rkas_realisasi(mysqli $db, int $school_id, int $tahun): void
    {
        $sch = bosp_school_where('', $school_id);
        $realMap = [];
        try {
            $q = @mysqli_query(
                $db,
                "SELECT nominal_bruto, rkas_links_json
                 FROM bosp_transaksi
                 WHERE $sch AND tahun = $tahun AND jenis = 'belanja' AND rkas_links_json IS NOT NULL AND rkas_links_json <> ''"
            );
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $links = json_decode((string)$r['rkas_links_json'], true);
                    if (!is_array($links)) continue;
                    foreach ($links as $lk) {
                        if (is_array($lk)) {
                            $rid = (int)($lk['id_rkas'] ?? 0);
                            $nom = max(0, (int)($lk['nominal'] ?? 0));
                        } else {
                            $rid = (int)$lk;
                            $nom = count($links) === 1 ? max(0, (int)$r['nominal_bruto']) : 0;
                        }
                        if ($rid > 0 && $nom > 0) {
                            $realMap[$rid] = ($realMap[$rid] ?? 0) + $nom;
                        }
                    }
                }
            }
            $qr = @mysqli_query($db, "SELECT id_rkas, anggaran FROM bosp_rkas WHERE $sch AND tahun = $tahun");
            if ($qr) {
                $st = @mysqli_prepare($db, "UPDATE bosp_rkas SET realisasi = ?, status_spj = ? WHERE id_rkas = ? AND $sch LIMIT 1");
                while ($rk = mysqli_fetch_assoc($qr)) {
                    $rid = (int)$rk['id_rkas'];
                    $ang = (int)$rk['anggaran'];
                    $rel = (int)($realMap[$rid] ?? 0);
                    $status = $rel <= 0 ? 'belum' : ($rel >= $ang ? 'selesai' : 'sebagian');
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'isi', $rel, $status, $rid);
                        @mysqli_stmt_execute($st);
                    }
                }
                if ($st) mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
            error_log('[bosp_recalc_rkas_realisasi] ' . $e->getMessage());
        }
    }
}

if (!function_exists('bosp_rkas_si_usage_map')) {
    /**
     * Hitung nominal per id_rkas yang sudah dialokasikan/dipakai di dokumen Standing Instruction (bosp_si).
     * Mengecualikan baris yang ditandai from_spj (karena sudah dihitung lewat bosp_transaksi/realisasi)
     * serta $excludeSiId saat sedang mengedit SI tertentu agar sisa hitungannya dinamis.
     */
    function bosp_rkas_si_usage_map(mysqli $db, int $school_id, int $tahun, int $excludeSiId = 0): array
    {
        $sch = bosp_school_where('', $school_id);
        $usage = [];
        try {
            // Bangun indeks pencocokan teks unik untuk arsip SI lama yang belum menyimpan rkas_links
            $uniqueTextMap = [];
            $textDupes = [];
            $qr = @mysqli_query($db, "SELECT id_rkas, kode_rekening, uraian FROM bosp_rkas WHERE $sch AND tahun = $tahun");
            if ($qr) {
                while ($rr = mysqli_fetch_assoc($qr)) {
                    $rid = (int)$rr['id_rkas'];
                    $txtFull = strtolower(trim((string)$rr['uraian'] . ($rr['kode_rekening'] !== '' ? (' (' . $rr['kode_rekening'] . ')') : '')));
                    if ($txtFull !== '') {
                        if (isset($uniqueTextMap[$txtFull])) {
                            $textDupes[$txtFull] = true;
                        } else {
                            $uniqueTextMap[$txtFull] = $rid;
                        }
                    }
                }
                foreach (array_keys($textDupes) as $dk) {
                    unset($uniqueTextMap[$dk]);
                }
            }

            $exclSql = $excludeSiId > 0 ? (" AND id_si <> " . (int)$excludeSiId) : '';
            $qs = @mysqli_query(
                $db,
                "SELECT id_si, items_json FROM bosp_si WHERE $sch AND (tahun = $tahun OR YEAR(tanggal_surat) = $tahun OR tahun = 0) $exclSql"
            );
            if ($qs) {
                while ($rs = mysqli_fetch_assoc($qs)) {
                    $items = json_decode((string)($rs['items_json'] ?? '[]'), true);
                    if (!is_array($items)) continue;
                    foreach ($items as $it) {
                        if (!is_array($it)) continue;
                        if (!empty($it['from_spj'])) continue;
                        $nomRow = max(0, (int)($it['nominal'] ?? 0));
                        $links = $it['rkas_links'] ?? null;
                        if (is_array($links) && $links) {
                            foreach ($links as $lk) {
                                if (!is_array($lk)) continue;
                                $rid = max(0, (int)($lk['id_rkas'] ?? 0));
                                $nom = max(0, (int)($lk['nominal'] ?? 0));
                                if ($rid > 0 && $nom > 0) {
                                    $usage[$rid] = ($usage[$rid] ?? 0) + $nom;
                                }
                            }
                        } elseif ($nomRow > 0) {
                            $urLow = strtolower(trim((string)($it['uraian'] ?? '')));
                            if ($urLow !== '' && isset($uniqueTextMap[$urLow])) {
                                $rid = (int)$uniqueTextMap[$urLow];
                                $usage[$rid] = ($usage[$rid] ?? 0) + $nomRow;
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[bosp_rkas_si_usage_map] ' . $e->getMessage());
        }
        return $usage;
    }
}

if (!function_exists('bosp_decode_pdf_bt_text')) {
    /**
     * Dekode isi teks dari blok BT ... ET PDF (mendukung <hex> Tj, (...) Tj, [...] TJ dengan nested/escaped parens).
     */
    function bosp_decode_pdf_bt_text(string $bt, array $map = []): string
    {
        $decodeHex = function (string $hex) use ($map): string {
            $hex = strtoupper($hex);
            $txt = '';
            $len = strlen($hex);
            $step = (!empty($map) && strlen((string)key($map)) === 2) ? 2 : 4;
            for ($k = 0; $k + $step - 1 < $len; $k += $step) {
                $code = substr($hex, $k, $step);
                if (isset($map[$code])) {
                    $txt .= $map[$code];
                } elseif ($step === 4) {
                    $cp = hexdec($code);
                    if ($cp >= 32 && $cp < 127) $txt .= chr($cp);
                }
            }
            return $txt;
        };

        $readLit = function (string $src, int &$pos): string {
            // $src[$pos] === '(' saat masuk
            $pos++;
            $depth = 1;
            $out = '';
            $n = strlen($src);
            while ($pos < $n && $depth > 0) {
                $ch = $src[$pos];
                if ($ch === '\\') {
                    $pos++;
                    if ($pos >= $n) break;
                    $nx = $src[$pos];
                    if ($nx === 'n' || $nx === 'r' || $nx === 't') {
                        $out .= ' ';
                    } elseif ($nx >= '0' && $nx <= '7') {
                        $oct = $nx;
                        for ($j = 0; $j < 2 && ($pos + 1 < $n) && $src[$pos + 1] >= '0' && $src[$pos + 1] <= '7'; $j++) {
                            $pos++;
                            $oct .= $src[$pos];
                        }
                        $cp = octdec($oct);
                        $out .= ($cp >= 32 && $cp < 127) ? chr($cp) : ' ';
                    } else {
                        $out .= $nx;
                    }
                    $pos++;
                    continue;
                }
                if ($ch === '(') {
                    $depth++;
                    $out .= '(';
                } elseif ($ch === ')') {
                    $depth--;
                    if ($depth > 0) $out .= ')';
                } else {
                    $out .= $ch;
                }
                $pos++;
            }
            return $out;
        };

        $n = strlen($bt);
        $i = 0;
        $out = '';
        while ($i < $n) {
            $ch = $bt[$i];
            if ($ch === '(') {
                $lit = $readLit($bt, $i);
                while ($i < $n && ctype_space($bt[$i])) $i++;
                if (substr($bt, $i, 2) === 'Tj' || substr($bt, $i, 1) === "'" || substr($bt, $i, 1) === '"') {
                    $out .= $lit;
                }
                continue;
            }
            if ($ch === '[') {
                $i++;
                $arrOut = '';
                while ($i < $n && $bt[$i] !== ']') {
                    $c2 = $bt[$i];
                    if ($c2 === '(') {
                        $arrOut .= $readLit($bt, $i);
                    } elseif ($c2 === '<') {
                        $end = strpos($bt, '>', $i + 1);
                        if ($end === false) break;
                        $arrOut .= $decodeHex(substr($bt, $i + 1, $end - $i - 1));
                        $i = $end + 1;
                    } elseif ($c2 === '-' || ctype_digit($c2)) {
                        $num = '';
                        while ($i < $n && (ctype_digit($bt[$i]) || $bt[$i] === '-' || $bt[$i] === '.')) {
                            $num .= $bt[$i];
                            $i++;
                        }
                        if ($num !== '' && (float)$num < -120) $arrOut .= ' ';
                    } else {
                        $i++;
                    }
                }
                if ($i < $n && $bt[$i] === ']') $i++;
                while ($i < $n && ctype_space($bt[$i])) $i++;
                if (substr($bt, $i, 2) === 'TJ') {
                    $out .= $arrOut;
                }
                continue;
            }
            if ($ch === '<' && ($i + 1 >= $n || $bt[$i + 1] !== '<')) {
                $end = strpos($bt, '>', $i + 1);
                if ($end !== false) {
                    $hex = substr($bt, $i + 1, $end - $i - 1);
                    $j = $end + 1;
                    while ($j < $n && ctype_space($bt[$j])) $j++;
                    if (substr($bt, $j, 2) === 'Tj') {
                        $out .= $decodeHex($hex);
                        $i = $j + 2;
                        continue;
                    }
                    $i = $end + 1;
                    continue;
                }
            }
            $i++;
        }

        return trim((string)preg_replace('/\s+/', ' ', $out));
    }
}

if (!function_exists('bosp_parse_pdf_to_pages')) {
    /**
     * Ekstrak baris koordinat (x, y, t) dari PDF vektor (ARKAS, dompdf/SIPLah, dll).
     */
    function bosp_parse_pdf_to_pages(string $pdfBytes): array
    {
        if (strpos($pdfBytes, '%PDF') === false) {
            return ['ok' => false, 'pages' => [], 'error' => 'Berkas bukan dokumen PDF yang valid.'];
        }
        if (!preg_match_all('/(\d+)\s+\d+\s+obj\b(.*?)endobj/s', $pdfBytes, $mObjs, PREG_SET_ORDER)) {
            return ['ok' => false, 'pages' => [], 'error' => 'Struktur objek PDF tidak dapat dibaca di server.'];
        }
        $objs = [];
        foreach ($mObjs as $m) {
            $objs[(int)$m[1]] = $m[2];
        }

        $decStream = function (string $body): string {
            if (!preg_match('/stream\r?\n(.*?)\r?\nendstream/s', $body, $sm)) return '';
            $raw = $sm[1];
            if (strpos($body, '/FlateDecode') !== false && function_exists('gzuncompress')) {
                $dec = @gzuncompress($raw);
                if ($dec !== false) return $dec;
                $dec2 = @gzinflate(substr($raw, 2));
                if ($dec2 !== false) return $dec2;
            }
            return $raw;
        };

        $utf16ToUtf8 = function (string $hex): string {
            $out = '';
            $len = strlen($hex);
            for ($k = 0; $k + 3 < $len; $k += 4) {
                $pair = pack('H*', substr($hex, $k, 4));
                if (function_exists('mb_convert_encoding')) {
                    $out .= mb_convert_encoding($pair, 'UTF-8', 'UTF-16BE');
                } else {
                    $cp = hexdec(substr($hex, $k, 4));
                    $out .= ($cp >= 32 && $cp < 127) ? chr($cp) : ' ';
                }
            }
            return $out;
        };

        $fontMaps = [];
        foreach ($objs as $oid => $body) {
            if (preg_match('/\/ToUnicode\s+(\d+)\s+\d+\s+R/', $body, $tm)) {
                $cmap = $decStream($objs[(int)$tm[1]] ?? '');
                $map = [];
                if (preg_match_all('/beginbfchar\s*(.*?)\s*endbfchar/s', $cmap, $bm)) {
                    foreach ($bm[1] as $blk) {
                        if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $blk, $pairs, PREG_SET_ORDER)) {
                            foreach ($pairs as $p) {
                                $map[strtoupper($p[1])] = $utf16ToUtf8($p[2]);
                            }
                        }
                    }
                }
                if (preg_match_all('/beginbfrange\s*(.*?)\s*endbfrange/s', $cmap, $rm)) {
                    foreach ($rm[1] as $blk) {
                        if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $blk, $rng, PREG_SET_ORDER)) {
                            foreach ($rng as $r) {
                                $s = hexdec($r[1]);
                                $e = hexdec($r[2]);
                                $u = hexdec($r[3]);
                                for ($c = $s; $c <= $e; $c++, $u++) {
                                    $code = strtoupper(str_pad(dechex($c), 4, '0', STR_PAD_LEFT));
                                    $map[$code] = function_exists('mb_chr') ? mb_chr($u, 'UTF-8') : chr($u & 0xFF);
                                }
                            }
                        }
                    }
                }
                $fontMaps[(int)$oid] = $map;
            }
        }

        $extractResFonts = function (string $nodeBody) use ($objs, $fontMaps): array {
            $target = $nodeBody;
            if (preg_match('/\/Resources\s+(\d+)\s+\d+\s+R/', $nodeBody, $rm)) {
                $target = $objs[(int)$rm[1]] ?? $nodeBody;
            }
            $fontSrc = '';
            if (preg_match('/\/Font\s+(\d+)\s+\d+\s+R/', $target, $fRef)) {
                $fontSrc = $objs[(int)$fRef[1]] ?? '';
            } elseif (preg_match('/\/Font\s*<<([^>]+)>>/s', $target, $fm)) {
                $fontSrc = $fm[1];
            }
            $out = [];
            if ($fontSrc !== '' && preg_match_all('/\/([A-Za-z0-9_]+)\s+(\d+)\s+\d+\s+R/', $fontSrc, $rf, PREG_SET_ORDER)) {
                foreach ($rf as $r) {
                    $out[$r[1]] = $fontMaps[(int)$r[2]] ?? [];
                }
            }
            return $out;
        };

        // Kumpulkan /Font dari /Pages (untuk pewarisan /Resources) dan tiap /Page
        $parentFonts = [];
        foreach ($objs as $oid => $body) {
            if (preg_match('/\/Type\s*\/Pages\b/', $body)) {
                $pf = $extractResFonts($body);
                if ($pf) $parentFonts[(int)$oid] = $pf;
            }
        }

        // Urutkan halaman sesuai /Kids jika ada
        $pageOrder = [];
        foreach ($objs as $oid => $body) {
            if (preg_match('/\/Type\s*\/Pages\b/', $body) && preg_match('/\/Kids\s*\[([^\]]+)\]/s', $body, $km)) {
                if (preg_match_all('/(\d+)\s+\d+\s+R/', $km[1], $kids)) {
                    foreach ($kids[1] as $kidId) {
                        $k = (int)$kidId;
                        if (isset($objs[$k]) && preg_match('/\/Type\s*\/Page\b/', $objs[$k])) {
                            $pageOrder[] = $k;
                        }
                    }
                }
            }
        }
        if (!$pageOrder) {
            foreach ($objs as $oid => $body) {
                if (preg_match('/\/Type\s*\/Page\b/', $body)) $pageOrder[] = (int)$oid;
            }
        }

        $pages = [];
        foreach ($pageOrder as $oid) {
            $body = $objs[$oid] ?? '';
            $resFonts = [];
            if (preg_match('/\/Parent\s+(\d+)\s+\d+\s+R/', $body, $pm) && isset($parentFonts[(int)$pm[1]])) {
                $resFonts = $parentFonts[(int)$pm[1]];
            }
            $ownFonts = $extractResFonts($body);
            if ($ownFonts) {
                $resFonts = $ownFonts + $resFonts;
            }

            $content = '';
            if (preg_match('/\/Contents\s+(\d+)\s+\d+\s+R/', $body, $cm)) {
                $content = $decStream($objs[(int)$cm[1]] ?? '');
            } elseif (preg_match('/\/Contents\s*\[([^\]]+)\]/s', $body, $cmArr)) {
                if (preg_match_all('/(\d+)\s+\d+\s+R/', $cmArr[1], $cIds)) {
                    foreach ($cIds[1] as $cid) {
                        $content .= "\n" . $decStream($objs[(int)$cid] ?? '');
                    }
                }
            }
            if ($content === '') continue;

            $bts = [];
            $cLen = strlen($content);
            $ci = 0;
            $inBt = false;
            $btStart = 0;
            while ($ci < $cLen) {
                $ch = $content[$ci];
                if ($ch === '(') {
                    $ci++;
                    $depth = 1;
                    while ($ci < $cLen && $depth > 0) {
                        if ($content[$ci] === '\\') {
                            $ci += 2;
                            continue;
                        }
                        if ($content[$ci] === '(') $depth++;
                        elseif ($content[$ci] === ')') $depth--;
                        $ci++;
                    }
                    continue;
                }
                if ($ch === '<' && ($ci + 1 >= $cLen || $content[$ci + 1] !== '<')) {
                    $endH = strpos($content, '>', $ci + 1);
                    $ci = ($endH !== false) ? ($endH + 1) : ($ci + 1);
                    continue;
                }
                if (!$inBt && $ch === 'B' && $ci + 1 < $cLen && $content[$ci + 1] === 'T') {
                    $okL = ($ci === 0 || ctype_space($content[$ci - 1]) || strpos('])>}', $content[$ci - 1]) !== false);
                    $okR = ($ci + 2 >= $cLen || ctype_space($content[$ci + 2]) || strpos('[/(<{%', $content[$ci + 2]) !== false);
                    if ($okL && $okR) {
                        $inBt = true;
                        $btStart = $ci + 2;
                        $ci += 2;
                        continue;
                    }
                } elseif ($inBt && $ch === 'E' && $ci + 1 < $cLen && $content[$ci + 1] === 'T') {
                    $okL = ($ci === 0 || ctype_space($content[$ci - 1]) || strpos('])>}', $content[$ci - 1]) !== false);
                    $okR = ($ci + 2 >= $cLen || ctype_space($content[$ci + 2]) || strpos('[/(<{%', $content[$ci + 2]) !== false);
                    if ($okL && $okR) {
                        $bts[] = substr($content, $btStart, $ci - $btStart);
                        $inBt = false;
                        $ci += 2;
                        continue;
                    }
                }
                $ci++;
            }
            $items = [];
            foreach ($bts as $bt) {
                $f = '';
                if (preg_match('/\/([A-Za-z0-9_]+)\s+[\d.]+\s+Tf/', $bt, $mF)) $f = $mF[1];
                $x = 0.0;
                $y = 0.0;
                if (preg_match('/([-+]?\d*\.?\d+)\s+([-+]?\d*\.?\d+)\s+T[dD]/', $bt, $mTd)) {
                    $x = (float)$mTd[1];
                    $y = (float)$mTd[2];
                } elseif (preg_match('/[-+]?\d*\.?\d+\s+[-+]?\d*\.?\d+\s+[-+]?\d*\.?\d+\s+[-+]?\d*\.?\d+\s+([-+]?\d*\.?\d+)\s+([-+]?\d*\.?\d+)\s+Tm/', $bt, $mTm)) {
                    $x = (float)$mTm[1];
                    $y = (float)$mTm[2];
                }
                $txt = bosp_decode_pdf_bt_text($bt, $resFonts[$f] ?? []);
                if ($txt !== '') {
                    $items[] = ['x' => round($x, 1), 'y' => round($y, 1), 't' => $txt];
                }
            }
            if (!$items) continue;
            usort($items, function ($a, $b) {
                if (abs($b['y'] - $a['y']) > 2.2) return $b['y'] <=> $a['y'];
                return $a['x'] <=> $b['x'];
            });
            $rows = [];
            foreach ($items as $it) {
                $placed = false;
                foreach ($rows as &$r) {
                    if (abs($r['y'] - $it['y']) <= 2.4) {
                        $r['cells'][] = $it;
                        $placed = true;
                        break;
                    }
                }
                if (!$placed) $rows[] = ['y' => $it['y'], 'cells' => [$it]];
            }
            unset($r);
            $pages[] = $rows;
        }

        if (!$pages) {
            return ['ok' => false, 'pages' => [], 'error' => 'Teks PDF terenkripsi / berbentuk scan gambar.'];
        }
        return ['ok' => true, 'pages' => $pages, 'error' => ''];
    }
}

if (!function_exists('bosp_parse_arkas_pdf')) {
    /**
     * Parser server-side fallback untuk PDF Kertas Kerja RKAS ARKAS.
     */
    function bosp_parse_arkas_pdf(string $pdfBytes): array
    {
        $parsed = bosp_parse_pdf_to_pages($pdfBytes);
        if (empty($parsed['ok'])) {
            return ['ok' => false, 'error' => (string)($parsed['error'] ?? 'Gagal membaca PDF.')];
        }
        return bosp_interpret_arkas_pages($parsed['pages']);
    }
}

if (!function_exists('bosp_parse_pdf_rupiah')) {
    /**
     * Ubah teks angka rupiah PDF (termasuk desimal ,00 / .00) menjadi integer rupiah.
     */
    function bosp_parse_pdf_rupiah(string $raw): int
    {
        $s = trim($raw);
        if ($s === '' || $s === '-' || $s === '–') return 0;
        $s = (string)preg_replace('/^(?:Rp\.?|IDR)\s*/i', '', $s);
        $s = trim($s);
        $s = rtrim($s, ',- ');
        if (preg_match('/^[\d.]+,\d{1,2}$/', $s)) {
            $s = (string)preg_replace('/,\d{1,2}$/', '', $s);
        } elseif (preg_match('/^[\d,]+(?:\.\d{2})$/', $s) && strpos($s, ',') !== false) {
            $s = (string)preg_replace('/\.\d{2}$/', '', $s);
        } elseif (preg_match('/^\d+\.\d{2}$/', $s)) {
            $s = (string)preg_replace('/\.\d{2}$/', '', $s);
        }
        $digits = (string)preg_replace('/[^0-9]/', '', $s);
        return $digits !== '' ? (int)$digits : 0;
    }
}

if (!function_exists('bosp_interpret_arkas_pages')) {
    /**
     * Tafsirkan baris koordinat halaman Kertas Kerja RKAS / RAPBS ARKAS (Tahunan, Bulanan, maupun Split PDF).
     */
    function bosp_interpret_arkas_pages(array $pages): array
    {
        $meta = [
            'tahun'             => (int)date('Y'),
            'npsn'              => '',
            'nama_sekolah'      => '',
            'alamat'            => '',
            'kabupaten'         => '',
            'provinsi'          => '',
            'kepsek_nama'       => '',
            'kepsek_nip'        => '',
            'bendahara_nama'    => '',
            'bendahara_nip'     => '',
            'komite_nama'       => '',
            'tempat_tanggal'    => '',
            'sumber_utama'      => 'BOSP Reguler',
            'bulan_terdeteksi'     => 0,
            'total_penerimaan'     => 0,
            'total_pdf_belanja'    => 0,
            'total_parsed_belanja' => 0,
            'selisih_belanja'      => 0,
        ];
        $penerimaan = [];
        $items = [];
        $kegNames = [];
        $rekNames = [];
        $headerSumber = '';

        $inPenerimaan = false;
        $inBelanja = false;

        $defaultSourceHeaders = [
            ['name' => 'BOSP Reguler', 'x_min' => 372.0, 'x_max' => 464.0, 'op_max' => 418.0],
            ['name' => 'BOSP Daerah',  'x_min' => 464.0, 'x_max' => 556.0, 'op_max' => 510.0],
            ['name' => 'Afirmasi',     'x_min' => 556.0, 'x_max' => 644.0, 'op_max' => 600.0],
            ['name' => 'BOSP Kinerja', 'x_min' => 644.0, 'x_max' => 744.0, 'op_max' => 694.0],
            ['name' => 'SiLPA',        'x_min' => 744.0, 'x_max' => 838.0, 'op_max' => 791.0],
            ['name' => 'BOSP Lainnya', 'x_min' => 838.0, 'x_max' => 980.0, 'op_max' => 886.0],
        ];

        $layout = [
            'detected'       => false,
            'mode'           => 'tahunan', // 'tahunan' | 'rincian' | 'simple'
            'no_max'         => 35.0,
            'ura_min'        => 138.0,
            'ura_max'        => 312.0,
            'vol_range'      => null,
            'sat_range'      => null,
            'harga_range'    => null,
            'jml_range'      => [312.0, 372.0],
            'alloc_min'      => 372.0,
            'source_headers' => $defaultSourceHeaders,
        ];

        $maxCellX = 0.0;
        $totalTextRows = 0;
        $sampleLines = [];
        foreach ($pages as $pg) {
            if (!is_array($pg)) continue;
            foreach ($pg as $r) {
                $totalTextRows++;
                $rowTxt = [];
                foreach (($r['cells'] ?? []) as $c) {
                    $cx = (float)($c['x'] ?? 0);
                    if ($cx > $maxCellX) $maxCellX = $cx;
                    $ct = trim((string)($c['t'] ?? ''));
                    if ($ct !== '') $rowTxt[] = $ct;
                }
                if ($rowTxt && count($sampleLines) < 3) {
                    $joined = implode(' ', $rowTxt);
                    if (strlen($joined) >= 6) {
                        $sampleLines[] = mb_substr($joined, 0, 55);
                    }
                }
            }
        }
        $isPortraitLike = ($maxCellX > 0 && $maxCellX < 680.0);

        $classifyHeaderToken = function (string $txt): string {
            $t = trim((string)preg_replace('/\s+/', ' ', $txt));
            if ($t === '') return '';
            if (preg_match('/^(?:no\.?|urut|no\.?\s*urut)$/i', $t)) return 'no';
            if (preg_match('/^(?:kode\s+rek(?:ening)?|rekening|kd\.?\s*rek)$/i', $t)) return 'kode_rek';
            if (preg_match('/^(?:kode\s+(?:sub\s+)?keg(?:iatan)?|kode\s+prog(?:ram)?|(?:sub\s+)?kegiatan|program|komponen|kd\.?\s*keg)$/i', $t)) return 'kode_keg';
            if (preg_match('/^kode$/i', $t)) return 'kode';
            if (preg_match('/^(?:uraian\b.*|nama\s+barang\b.*|barang\s*\/\s*jasa|rincian(?:\s+belanja)?)$/i', $t)) return 'uraian';
            if (preg_match('/^(?:vol(?:ume)?|qty|kuantitas)$/i', $t)) return 'volume';
            if (preg_match('/^(?:sat(?:uan)?|unit)$/i', $t)) return 'satuan';
            if (preg_match('/^(?:tarif(?:\s+harga)?|harga(?:\s+satuan)?|harga\s*\(rp\)|tarif\s*\(rp\))$/i', $t)) return 'harga';
            if (preg_match('/^(?:jumlah(?:\s*\(rp\))?|total(?:\s*(?:harga|biaya|anggaran|\(rp\)))?|anggaran|pagu)$/i', $t)) return 'jumlah';
            if (preg_match('/^(?:BOSP?\s+REGULER|BOSP?\s+DAERAH|AFIRMASI|BOSP?\s+AFIRMASI|BOSP?\s+KINERJA|BOSKIN|SiLPA|SILPA|BOSP?\s+LAINNYA|LAINNYA)$/i', $t)) return 'sumber';
            if (preg_match('/^operasi$/i', $t)) return 'operasi';
            if (preg_match('/^modal$/i', $t)) return 'modal';
            if (preg_match('/^(?:sumber\s+dana(?:\s+dan\s+alokasi)?|rincian\s+perhitungan|belanja|operasi\s+modal)$/i', $t)) return 'noise';
            return '';
        };

        $applyHeaderBuffer = function (array $buf) use (&$layout, $defaultSourceHeaders) {
            if (!$buf) return;
            $pos = [];
            $sumberCols = [];
            $opXs = [];
            $modXs = [];
            foreach ($buf as $cell) {
                $role = $cell['role'];
                $cx = (float)$cell['x'];
                $ct = trim((string)$cell['t']);
                if ($role === 'sumber') {
                    $sName = stripos($ct, 'lainnya') !== false ? 'BOSP Lainnya'
                        : (stripos($ct, 'afirmasi') !== false ? 'Afirmasi' : bosp_normalize_sumber_dana($ct));
                    $sumberCols[] = ['name' => $sName, 'x' => $cx];
                } elseif ($role === 'operasi') {
                    $opXs[] = $cx;
                } elseif ($role === 'modal') {
                    $modXs[] = $cx;
                } elseif ($role !== 'noise') {
                    if ($role === 'satuan' && isset($pos['harga']) && abs($cx - $pos['harga']) < 14.0) {
                        continue; // "Harga\nSatuan" terpecah 2 baris di X yang sama
                    }
                    if (!isset($pos[$role])) $pos[$role] = $cx;
                }
            }

            if (empty($pos['uraian']) && empty($pos['jumlah']) && empty($pos['volume']) && empty($pos['harga'])) {
                return;
            }

            $layout['detected'] = true;
            $lastCodeX = 0.0;
            foreach (['no', 'kode', 'kode_rek', 'kode_keg'] as $lk) {
                if (!empty($pos[$lk]) && $pos[$lk] > $lastCodeX) {
                    $lastCodeX = $pos[$lk];
                }
            }
            if (!empty($pos['no'])) {
                $nextLeftX = null;
                foreach (['kode', 'kode_rek', 'kode_keg', 'uraian'] as $lk) {
                    if (!empty($pos[$lk]) && $pos[$lk] > $pos['no'] + 5.0) {
                        $nextLeftX = $nextLeftX === null ? $pos[$lk] : min($nextLeftX, $pos[$lk]);
                    }
                }
                $layout['no_max'] = $nextLeftX !== null
                    ? min($pos['no'] + 22.0, ($pos['no'] + $nextLeftX) / 2.0)
                    : ($pos['no'] + 20.0);
            }

            $rightCols = [];
            foreach (['volume', 'satuan', 'harga', 'jumlah'] as $rk) {
                if (!empty($pos[$rk])) {
                    $rightCols[] = ['role' => $rk, 'x' => $pos[$rk]];
                }
            }
            usort($rightCols, function ($a, $b) { return $a['x'] <=> $b['x']; });

            $sumberMinX = null;
            if (!empty($sumberCols)) {
                usort($sumberCols, function ($a, $b) { return $a['x'] <=> $b['x']; });
                $sumberMinX = $sumberCols[0]['x'];
            }
            sort($opXs);
            sort($modXs);
            $opMinX = !empty($opXs) ? $opXs[0] : null;

            $uraAnchor = !empty($pos['uraian']) ? $pos['uraian'] : ($lastCodeX > 0 ? $lastCodeX + 35.0 : 150.0);
            $layout['ura_min'] = $lastCodeX > 0 ? min($uraAnchor, $lastCodeX + 25.0) : max(110.0, $uraAnchor - 12.0);
            if (!empty($rightCols)) {
                $firstR = $rightCols[0];
                $pad = ($firstR['role'] === 'volume' || $firstR['role'] === 'satuan') ? 16.0 : 28.0;
                $layout['ura_max'] = max($uraAnchor + 30.0, $firstR['x'] - $pad);
            } elseif ($sumberMinX !== null) {
                $layout['ura_max'] = max($uraAnchor + 30.0, $sumberMinX - 35.0);
            }

            // Reset rincian ranges
            $layout['vol_range'] = null;
            $layout['sat_range'] = null;
            $layout['harga_range'] = null;

            if (!empty($sumberCols)) {
                $layout['mode'] = 'tahunan';
                $jX = !empty($pos['jumlah']) ? $pos['jumlah'] : ($layout['ura_max'] + 10.0);
                $allocStart = $opMinX !== null
                    ? max($jX + 25.0, $opMinX - 6.0)
                    : max($jX + 25.0, $sumberMinX - 32.0);
                $layout['jml_range'] = [$layout['ura_max'], $allocStart];
                $layout['alloc_min'] = $allocStart;

                if (count($sumberCols) >= 2) {
                    $builtSrc = [];
                    $cntS = count($sumberCols);
                    for ($si = 0; $si < $cntS; $si++) {
                        $sxMin = ($si === 0)
                            ? $allocStart
                            : (($sumberCols[$si - 1]['x'] + $sumberCols[$si]['x']) / 2.0);
                        $sxMax = ($si + 1 < $cntS)
                            ? (($sumberCols[$si]['x'] + $sumberCols[$si + 1]['x']) / 2.0)
                            : 1200.0;
                        $opMax = ($sxMin + $sxMax) / 2.0;
                        if (isset($opXs[$si], $modXs[$si]) && $modXs[$si] > $opXs[$si]) {
                            $opMax = ($opXs[$si] + $modXs[$si]) / 2.0;
                        }
                        $builtSrc[] = [
                            'name'   => $sumberCols[$si]['name'],
                            'x_min'  => $sxMin,
                            'x_max'  => $sxMax,
                            'op_max' => $opMax,
                        ];
                    }
                    $layout['source_headers'] = $builtSrc;
                } else {
                    $layout['source_headers'] = $defaultSourceHeaders;
                }
            } elseif (!empty($pos['volume']) || !empty($pos['harga']) || !empty($pos['satuan'])) {
                $layout['mode'] = 'rincian';
                $layout['alloc_min'] = 99999.0;
                $cntR = count($rightCols);
                for ($ri = 0; $ri < $cntR; $ri++) {
                    $rRole = $rightCols[$ri]['role'];
                    $rx = $rightCols[$ri]['x'];
                    $minB = ($ri === 0)
                        ? $layout['ura_max']
                        : (($rightCols[$ri - 1]['x'] + $rx) / 2.0);
                    if ($rRole === 'jumlah' && $ri > 0) {
                        $minB = min($minB, $rx - 22.0);
                        if ($rightCols[$ri - 1]['role'] !== '') {
                            $minB = max($minB, $rightCols[$ri - 1]['x'] + 12.0);
                        }
                    }
                    $maxB = ($ri + 1 < $cntR)
                        ? (($rx + $rightCols[$ri + 1]['x']) / 2.0)
                        : 99999.0;
                    if ($rRole === 'volume') $layout['vol_range'] = [$minB, $maxB];
                    elseif ($rRole === 'satuan') $layout['sat_range'] = [$minB, $maxB];
                    elseif ($rRole === 'harga') $layout['harga_range'] = [$minB, $maxB];
                    elseif ($rRole === 'jumlah') $layout['jml_range'] = [$minB, $maxB];
                }
                if (empty($pos['jumlah']) && $cntR > 0) {
                    $lastR = $rightCols[$cntR - 1];
                    $layout['jml_range'] = [$lastR['x'] - 25.0, 99999.0];
                }
            } else {
                $layout['mode'] = 'simple';
                $layout['alloc_min'] = 99999.0;
                $jX = !empty($pos['jumlah']) ? $pos['jumlah'] : ($layout['ura_max'] + 10.0);
                $layout['jml_range'] = [min($layout['ura_max'], $jX - 30.0), 99999.0];
            }
        };

        $signLabels = [];
        $lastPageIndex = count($pages) - 1;
        $monthsMap = [
            'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
            'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
        ];

        $getRowY = function (array $row, array $cells): ?float {
            if (isset($row['y']) && is_numeric($row['y']) && (float)$row['y'] > 0) {
                return (float)$row['y'];
            }
            foreach ($cells as $c) {
                if (isset($c['y']) && is_numeric($c['y']) && (float)$c['y'] > 0) {
                    return (float)$c['y'];
                }
            }
            return null;
        };

        $detectHeaderRow = function (array $cells, string $full, bool $inBelanjaNow, bool $inHeaderBlkNow) use ($classifyHeaderToken): array {
            $rowHdrHits = [];
            $hasSpendingCodeOrAmount = false;
            foreach ($cells as $c) {
                $ct = trim((string)($c['t'] ?? ''));
                if ($ct === '') continue;
                if (preg_match('/^5\.[12]\.\d+/', $ct) || preg_match('/^\d{3}\.\s+/', $ct)) {
                    $hasSpendingCodeOrAmount = true;
                    break;
                }
                $role = $classifyHeaderToken($ct);
                if ($role !== '') {
                    $rowHdrHits[] = ['role' => $role, 'x' => (float)($c['x'] ?? 0), 't' => $ct];
                }
            }
            $strongRoles = array_values(array_filter($rowHdrHits, function ($h) {
                return $h['role'] !== 'noise';
            }));
            $isLegacyHdrLine = (bool)preg_match('/^(No\.\s+Kode|No\.?\s*$|Urut$|Kode$|Kode\s+Kegiatan$|Kode\s+Rekening\b|Uraian\s+Kegiatan\b|Sumber\s+Dana\s+dan\s+Alokasi|BOSP\s+REGULER|(?:Belanja\s*){2,}|(?:Operasi\s*Modal\s*)+)/i', $full);
            $hasBelanjaMarker = false;
            foreach ($rowHdrHits as $hh) {
                if (in_array($hh['role'], ['uraian', 'kode_rek', 'kode_keg', 'volume', 'harga', 'sumber'], true)) {
                    $hasBelanjaMarker = true;
                    break;
                }
            }
            $looksLikePenerimaanHdr = (stripos($full, 'Penerimaan') !== false && stripos($full, 'Rekening') === false);
            $matched = !$hasSpendingCodeOrAmount && !$looksLikePenerimaanHdr && (
                ($isLegacyHdrLine && (count($rowHdrHits) >= 1 || $inBelanjaNow))
                || (count($strongRoles) >= 2 && ($hasBelanjaMarker || $inBelanjaNow))
                || ($inHeaderBlkNow && count($rowHdrHits) >= 1)
            );
            return [
                'matched'           => $matched,
                'hits'              => $rowHdrHits,
                'strong_count'      => count($strongRoles),
                'has_belanja_mark'  => $hasBelanjaMarker,
            ];
        };

        $extractBelanjaCells = function (array $cells) use (&$layout): array {
            $noUrut = '';
            $kdRek = '';
            $kdKeg = '';
            $ura = '';
            $volStr = '';
            $satStr = '';
            $hargaStr = '';
            $jmlStr = '';
            $rightMoneyCells = [];
            $allocCells = [];
            $sumberHint = '';

            foreach ($cells as $c) {
                $cx = (float)($c['x'] ?? 0);
                $ct = trim((string)($c['t'] ?? ''));
                if ($ct === '') continue;

                if ($cx < $layout['ura_max']) {
                    // Pecah jika PDF converter menggabungkan no_urut / kode_rekening / kode_kegiatan / uraian dalam 1 span
                    if ($noUrut === '' && $cx < $layout['no_max'] && preg_match('/^([1-9]\d{0,4})\.?\s+(.+)$/', $ct, $mn) && !preg_match('/^0\d/', $ct)) {
                        $noUrut = $mn[1];
                        $ct = trim($mn[2]);
                    }
                    if ($kdRek === '' && preg_match('/^(.*?)\b([45]\.\d+(?:\.\d+){2,5})\.?(?:\s+(.*))?$/', $ct, $mr)) {
                        $kdRek = rtrim($mr[2], '.');
                        $before = trim($mr[1]);
                        $after = trim((string)($mr[3] ?? ''));
                        if ($kdKeg === '' && $before !== '' && preg_match('/^\d{2}(?:\.\s*\d{2}){0,3}\.?$/', $before)) {
                            $kdKeg = (string)preg_replace('/\s+/', '', rtrim($before, '.'));
                            $before = '';
                        }
                        $ct = trim($before . ($before !== '' && $after !== '' ? ' ' : '') . $after);
                        if ($ct === '') continue;
                    }
                    if ($kdKeg === '' && preg_match('/^((?:\d{2}(?:\.\s*\d{2}){1,3}|0[1-9]))\.?\s+(.+)$/', $ct, $mk)) {
                        $kdKeg = (string)preg_replace('/\s+/', '', rtrim($mk[1], '.'));
                        $ct = trim($mk[2]);
                        if ($ct === '') continue;
                    }

                    $isNoCand = ($cx < $layout['no_max'] && preg_match('/^[1-9]\d{0,4}\.?$/', $ct));
                    $isKegStrict = preg_match('/^(?:0[1-9]|\d{2}(?:\.\s*\d{2}){1,3})\.?$/', $ct);
                    $isKegLoose = ($cx >= $layout['no_max'] && preg_match('/^\d{2}(?:\.\s*\d{2}){0,3}\.?$/', $ct));

                    if ($noUrut === '' && $isNoCand && !$isKegStrict) {
                        $noUrut = rtrim($ct, '.');
                    } elseif ($kdRek === '' && preg_match('/^\d+\.\d+\.\d+\.\d+(?:\.\d+)*\.?$/', $ct)) {
                        $kdRek = rtrim($ct, '.');
                    } elseif (($isKegStrict || $isKegLoose) && $cx < ($layout['ura_min'] + 45.0)) {
                        $cleanSeg = (string)preg_replace('/\s+/', '', rtrim($ct, '.'));
                        if ($kdKeg === '') {
                            $kdKeg = $cleanSeg;
                        } elseif ($cx >= $layout['no_max'] && strlen($kdKeg) <= 5 && preg_match('/^\d{2}(?:\.\d{2})?$/', $cleanSeg)) {
                            $kdKeg .= '.' . $cleanSeg;
                        } else {
                            $ura .= ($ura !== '' ? ' ' : '') . $ct;
                        }
                    } else {
                        $ura .= ($ura !== '' ? ' ' : '') . $ct;
                    }
                } else {
                    if ($layout['mode'] === 'tahunan') {
                        if ($cx < $layout['alloc_min']) {
                            $jmlStr = $ct;
                        } else {
                            $allocCells[] = ['x' => $cx, 'val' => bosp_parse_pdf_rupiah($ct)];
                        }
                    } else {
                        $inVol = $layout['vol_range'] !== null && $cx >= $layout['vol_range'][0] && $cx < $layout['vol_range'][1];
                        $inSat = $layout['sat_range'] !== null && $cx >= $layout['sat_range'][0] && $cx < $layout['sat_range'][1];
                        $inHrg = $layout['harga_range'] !== null && $cx >= $layout['harga_range'][0] && $cx < $layout['harga_range'][1];
                        $inJml = $cx >= $layout['jml_range'][0] && $cx < $layout['jml_range'][1];

                        if ($inJml && preg_match('/\d/', $ct)) {
                            $jmlStr = $ct;
                            $rightMoneyCells[] = ['x' => $cx, 't' => $ct];
                        } elseif ($inHrg) {
                            $hargaStr = $ct;
                            if (preg_match('/\d/', $ct)) $rightMoneyCells[] = ['x' => $cx, 't' => $ct];
                        } elseif ($inVol || $inSat) {
                            if (preg_match('/^\d+(?:[.,]\d+)?$/', $ct) && $volStr === '') {
                                $volStr = $ct;
                            } else {
                                $satStr .= ($satStr !== '' ? ' ' : '') . $ct;
                            }
                        } elseif (preg_match('/\d/', $ct)) {
                            $rightMoneyCells[] = ['x' => $cx, 't' => $ct];
                        } elseif (stripos($ct, 'bosp') !== false || stripos($ct, 'bos') !== false || stripos($ct, 'silpa') !== false || stripos($ct, 'kinerja') !== false || stripos($ct, 'reguler') !== false) {
                            $sumberHint = bosp_normalize_sumber_dana($ct);
                        }
                    }
                }
            }

            if ($layout['mode'] !== 'tahunan' && $jmlStr === '' && !empty($rightMoneyCells)) {
                $lastM = $rightMoneyCells[count($rightMoneyCells) - 1];
                if ($layout['harga_range'] === null || $lastM['x'] >= $layout['harga_range'][1] - 18.0 || count($rightMoneyCells) >= 2) {
                    $jmlStr = $lastM['t'];
                }
            }

            $ura = trim((string)preg_replace('/\s+/', ' ', $ura));
            $kdKegCleanPre = rtrim((string)preg_replace('/\s+/', '', $kdKeg), '.');

            return [
                'noUrut'          => $noUrut,
                'kdRek'           => $kdRek,
                'kdKeg'           => $kdKeg,
                'kdKegCleanPre'   => $kdKegCleanPre,
                'ura'             => $ura,
                'volStr'          => $volStr,
                'satStr'          => $satStr,
                'hargaStr'        => $hargaStr,
                'jmlStr'          => $jmlStr,
                'rightMoneyCells' => $rightMoneyCells,
                'allocCells'      => $allocCells,
                'sumberHint'      => $sumberHint,
            ];
        };

        $isPureContCells = function (array $ex): bool {
            return $ex['noUrut'] === ''
                && $ex['kdRek'] === ''
                && $ex['kdKeg'] === ''
                && $ex['jmlStr'] === ''
                && $ex['volStr'] === ''
                && $ex['hargaStr'] === ''
                && empty($ex['allocCells'])
                && $ex['ura'] !== '';
        };

        $activeKdKeg = '';
        $activeKdRek = '';
        $pendingRekGroup = null;
        $prevKegNameBackup = null;
        $headerBuffer = [];
        $inHeaderBlock = false;

        foreach ($pages as $pIdx => $rows) {
            $curType = ''; // 'item' | 'rekening' | 'kegiatan'
            $curItem = null;
            $curGroupCode = '';
            $lastDataRowY = null;
            $pendingPreUra = [];
            $contAssignments = [];
            $rowCount = count($rows);

            $flushPendingRek = function () use (&$pendingRekGroup, &$items) {
                if ($pendingRekGroup !== null) {
                    $items[] = $pendingRekGroup;
                    $pendingRekGroup = null;
                }
            };

            $flushItem = function () use (&$curItem, &$items) {
                if ($curItem !== null) {
                    $curItem['uraian'] = trim((string)preg_replace('/\s+/', ' ', $curItem['uraian']));
                    $items[] = $curItem;
                    $curItem = null;
                }
            };

            foreach ($rows as $rIdx => $r) {
                $cells = is_array($r['cells'] ?? null) ? $r['cells'] : [];
                $full = trim(implode(' ', array_map(function ($c) { return (string)($c['t'] ?? ''); }, $cells)));
                if ($full === '') continue;
                $rowY = $getRowY($r, $cells);

                // Identitas Header
                if (preg_match('/(?:TAHUN\s+ANGGARAN|TAHUN)\s*[:.]\s*(\d{4})/i', $full, $m)) {
                    $meta['tahun'] = (int)$m[1];
                }
                if ($meta['bulan_terdeteksi'] === 0 && !$inBelanja && !preg_match('/,\s*\d{1,2}\s+[A-Za-z]+\s+\d{4}/', $full)) {
                    if (preg_match('/(?:^(?:Periode|Bulan)\s*[:.\s]+\s*(Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\b|(?:Kertas\s+Kerja|RKAS|RAPBS|Anggaran\s+Kas)(?:\s+(?:Per\s+)?Bulan)?(?:\s+\w+){0,4}?\s+(?:Bulan\s+)?(Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\b|^Bulan\s+(Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)(?:\s+\d{4})?$)/i', $full, $mb)) {
                        $mTxt = strtolower(trim((string)($mb[1] ?: ($mb[2] ?: ($mb[3] ?? '')))));
                        if (isset($monthsMap[$mTxt])) {
                            $meta['bulan_terdeteksi'] = $monthsMap[$mTxt];
                        }
                    }
                }
                if ($headerSumber === '' && !$inBelanja && preg_match('/^(?:Sumber\s+Dana|Jenis\s+Dana)\s*[:.]?\s*(.+)$/i', $full, $msd)) {
                    $candSrc = trim((string)ltrim($msd[1], ':. '));
                    if ($candSrc !== '' && stripos($candSrc, 'Alokasi') === false) {
                        $headerSumber = bosp_normalize_sumber_dana($candSrc);
                    }
                }
                if (preg_match('/^NPSN\s*[:.]\s*(.+)$/i', $full, $m)) {
                    $meta['npsn'] = trim($m[1]);
                } elseif (preg_match('/^Nama\s+Sekolah\s*[:.]\s*(.+)$/i', $full, $m)) {
                    $meta['nama_sekolah'] = trim($m[1]);
                } elseif (preg_match('/^Alamat\s*[:.]\s*(.+)$/i', $full, $m)) {
                    $meta['alamat'] = trim($m[1]);
                } elseif (preg_match('/^Kabupaten(?:\/Kota)?\s*[:.]\s*(.+)$/i', $full, $m)) {
                    $meta['kabupaten'] = trim($m[1]);
                } elseif (preg_match('/^Provinsi\s*[:.]\s*(.+)$/i', $full, $m)) {
                    $meta['provinsi'] = trim($m[1]);
                }

                // Tempat & Tanggal Pengesahan (halaman terakhir)
                if ($pIdx === $lastPageIndex) {
                    foreach ($cells as $c) {
                        $ct = trim((string)$c['t']);
                        if (preg_match('/,\s*\d{1,2}\s+(Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\s+\d{4}$/i', $ct)) {
                            $meta['tempat_tanggal'] = $ct;
                        }
                    }
                }

                // Tanda tangan halaman terakhir
                foreach ($cells as $c) {
                    $ct = trim((string)$c['t']);
                    $cx = (float)$c['x'];
                    $cy = (float)($c['y'] ?? $r['y'] ?? 0);
                    if (stripos($ct, 'Komite Sekolah') !== false) $signLabels['komite'] = ['x' => $cx, 'y' => $cy];
                    elseif (stripos($ct, 'Kepala Sekolah') !== false) $signLabels['kepsek'] = ['x' => $cx, 'y' => $cy];
                    elseif (stripos($ct, 'Bendahara Sekolah') !== false || preg_match('/^Bendahara\b/i', $ct)) $signLabels['bendahara'] = ['x' => $cx, 'y' => $cy];
                }

                if ($pIdx === $lastPageIndex && !empty($signLabels)) {
                    foreach ($cells as $c) {
                        $ct = trim((string)$c['t']);
                        $cx = (float)$c['x'];
                        $cy = (float)($c['y'] ?? $r['y'] ?? 0);
                        if ($ct === '' || stripos($ct, 'Halaman') !== false || stripos($ct, 'Kertas Kerja') !== false) continue;
                        if (preg_match('/^(Komite Sekolah|Kepala Sekolah|Bendahara Sekolah|Bendahara)$/i', $ct)) continue;
                        if ($meta['tempat_tanggal'] !== '' && $ct === $meta['tempat_tanggal']) continue;
                        $bestRole = '';
                        $bestDist = 9999.0;
                        foreach ($signLabels as $role => $pos) {
                            if ($cy < $pos['y'] - 2.0) {
                                $dx = abs($cx - $pos['x']);
                                if ($dx < 110.0 && $dx < $bestDist) {
                                    $bestDist = $dx;
                                    $bestRole = $role;
                                }
                            }
                        }
                        if ($bestRole !== '') {
                            if (preg_match('/^NIP\s*[:.]?\s*(.+)$/i', $ct, $mn)) {
                                if ($bestRole === 'kepsek') $meta['kepsek_nip'] = trim($mn[1]);
                                elseif ($bestRole === 'bendahara') $meta['bendahara_nip'] = trim($mn[1]);
                            } else {
                                if ($bestRole === 'kepsek' && $meta['kepsek_nama'] === '') $meta['kepsek_nama'] = $ct;
                                elseif ($bestRole === 'bendahara' && $meta['bendahara_nama'] === '') $meta['bendahara_nama'] = $ct;
                                elseif ($bestRole === 'komite' && $meta['komite_nama'] === '') $meta['komite_nama'] = $ct;
                            }
                        }
                    }
                }

                // Bagian A. PENERIMAAN / B. BELANJA
                if (preg_match('/^A\.\s*PENERIMAAN/i', $full)) {
                    $inPenerimaan = true;
                    $inBelanja = false;
                    $inHeaderBlock = false;
                    $headerBuffer = [];
                    $lastDataRowY = null;
                    $pendingPreUra = [];
                    continue;
                }
                if (preg_match('/^B\.\s*(?:RINCIAN\s+)?BELANJA/i', $full)) {
                    $inPenerimaan = false;
                    $inBelanja = true;
                    $inHeaderBlock = false;
                    $headerBuffer = [];
                    $lastDataRowY = null;
                    $pendingPreUra = [];
                    continue;
                }

                if ($inPenerimaan) {
                    if (preg_match('/Total\s+Penerimaan\s+([0-9.\,]+)/i', $full, $mt)) {
                        $meta['total_penerimaan'] = bosp_parse_pdf_rupiah($mt[1]);
                        continue;
                    }
                    $pKode = '';
                    $pNama = '';
                    $pNom = 0;
                    foreach ($cells as $c) {
                        $ct = trim((string)$c['t']);
                        $cx = (float)$c['x'];
                        if ($cx < 85 && preg_match('/^\d+\.\d+\.\d+/', $ct)) $pKode = $ct;
                        elseif ($cx >= 80 && $cx < 440 && !preg_match('/^(Penerimaan|No\. Kode)/i', $ct)) $pNama .= ($pNama !== '' ? ' ' : '') . $ct;
                        elseif ($cx >= 435) $pNom = bosp_parse_pdf_rupiah($ct);
                    }
                    $pNama = trim(str_replace(['**', '*'], '', $pNama));
                    if ($pKode !== '' && $pNama !== '') {
                        $penerimaan[] = ['kode' => rtrim($pKode, '.'), 'nama' => $pNama, 'jumlah' => $pNom];
                    }
                    continue;
                }

                // Abaikan footer / header halaman
                if (preg_match('/Halaman\s+\d+\s+dari\s+\d+/i', $full) || preg_match('/^Kertas\s+Kerja\s*(?:-|per\s*Bulan)/i', $full) || preg_match('/^Dicetak\s+(?:dari|melalui|pada)/i', $full)) {
                    $flushItem();
                    $curType = '';
                    $inHeaderBlock = false;
                    $lastDataRowY = null;
                    $pendingPreUra = [];
                    continue;
                }

                // Deteksi baris header kolom tabel Belanja (sekalian memicu $inBelanja jika PDF tanpa "B. BELANJA")
                $hdrInfo = $detectHeaderRow($cells, $full, $inBelanja, $inHeaderBlock);
                if ($hdrInfo['matched']) {
                    if (!$inBelanja && ($hdrInfo['has_belanja_mark'] || $hdrInfo['strong_count'] >= 3)) {
                        $inBelanja = true;
                    }
                    if ($inBelanja) {
                        if (!$inHeaderBlock) {
                            $headerBuffer = [];
                            $inHeaderBlock = true;
                        }
                        foreach ($hdrInfo['hits'] as $hh) {
                            $headerBuffer[] = $hh;
                        }
                        $applyHeaderBuffer($headerBuffer);
                        $lastDataRowY = null;
                        $pendingPreUra = [];
                        continue;
                    }
                }
                $inHeaderBlock = false;

                // Fallback: PDF potongan/bulanan tanpa baris header yang jelas, langsung mulai di kode rekening 5.1/5.2 atau item 001.
                if (!$inBelanja) {
                    $autoEnter = false;
                    foreach ($cells as $c) {
                        $ct = trim((string)$c['t']);
                        if (preg_match('/^5\.[12]\.\d+\.\d+/', $ct) || preg_match('/^\d{3}\.\s+\S/', $ct)) {
                            $autoEnter = true;
                            break;
                        }
                    }
                    if (!$autoEnter) continue;
                    $inBelanja = true;
                    if ($isPortraitLike && !$layout['detected']) {
                        $layout['mode'] = 'simple';
                        $layout['alloc_min'] = 99999.0;
                    }
                }

                // Ekstrak sel baris B. BELANJA berdasarkan layout dinamis + pola ARKAS
                $ex = $extractBelanjaCells($cells);
                $noUrut = $ex['noUrut'];
                $kdRek = $ex['kdRek'];
                $kdKeg = $ex['kdKeg'];
                $kdKegCleanPre = $ex['kdKegCleanPre'];
                $ura = $ex['ura'];
                $volStr = $ex['volStr'];
                $satStr = $ex['satStr'];
                $hargaStr = $ex['hargaStr'];
                $jmlStr = $ex['jmlStr'];
                $allocCells = $ex['allocCells'];
                $sumberHint = $ex['sumberHint'];

                // Baris total paling bawah / subtotal B. BELANJA
                if ($noUrut === '' && $kdRek === '' && $kdKeg === '' && preg_match('/^(?:Jumlah|Total|Grand\s+Total)(?:\s+(?:Belanja|Pengeluaran|Anggaran|Keseluruhan|Semua))?$/i', $ura)) {
                    $flushItem();
                    $flushPendingRek();
                    $curType = '';
                    $lastDataRowY = null;
                    $pendingPreUra = [];
                    $totCand = bosp_parse_pdf_rupiah($jmlStr);
                    if ($totCand <= 0 && !empty($allocCells)) {
                        foreach ($allocCells as $ac) $totCand += (int)$ac['val'];
                    }
                    if ($totCand > 0) {
                        $meta['total_pdf_belanja'] = max((int)$meta['total_pdf_belanja'], $totCand);
                    }
                    if ($pIdx === $lastPageIndex) {
                        $inBelanja = false;
                    }
                    continue;
                }
                if ($noUrut === '' && $kdRek === '' && $kdKeg === '' && preg_match('/^(?:Sub\s*Total|Subtotal|Jumlah\s+(?:Dipindahkan|Halaman|Per\s+)|Total\s+Per\s+)/i', $ura)) {
                    $flushItem();
                    $curType = '';
                    $lastDataRowY = null;
                    $pendingPreUra = [];
                    continue;
                }

                // Hentikan tangkapan jika memasuki blok tanda tangan di halaman terakhir tanpa baris Jumlah
                if ($pIdx === $lastPageIndex && $noUrut === '' && $kdRek === '' && $kdKeg === '' && $jmlStr === '' && $ura !== ''
                    && preg_match('/^(?:Mengetahui|Disetujui|Komite Sekolah|Kepala Sekolah|Bendahara Sekolah|Bendahara\b|NIP\s*[:.]|.*,\s*\d{1,2}\s+[A-Za-z]+\s+\d{4}$)/i', $ura)) {
                    $flushItem();
                    $flushPendingRek();
                    $curType = '';
                    $lastDataRowY = null;
                    $pendingPreUra = [];
                    $inBelanja = false;
                    continue;
                }

                // Baris lanjutan teks yang terbungkus ke bawah (termasuk kode_kegiatan 2-baris seperti "04. 06." + "02.")
                if ($noUrut === '' && $kdRek === '' && $jmlStr === '' && $volStr === '' && $hargaStr === ''
                    && $kdKegCleanPre !== '' && preg_match('/^\d{2}$/', $kdKegCleanPre)
                    && (($curType === 'item' && $curItem !== null && strlen((string)$curItem['kode_kegiatan']) === 5)
                        || ($curType === 'kegiatan' && strlen($curGroupCode) === 5))
                ) {
                    if ($curType === 'item' && $curItem !== null) {
                        $newKegCode = $curItem['kode_kegiatan'] . '.' . $kdKegCleanPre;
                        $curItem['kode_kegiatan'] = $newKegCode;
                        $activeKdKeg = $newKegCode;
                        $progCode = substr($newKegCode, 0, 5);
                        $kegLabel = $kegNames[$newKegCode] ?? '';
                        if (isset($kegNames[$progCode]) && stripos($kegLabel, $kegNames[$progCode]) === false) {
                            $kegLabel = $kegNames[$progCode] . ($kegLabel !== '' ? ' — ' . $kegLabel : '');
                        }
                        $curItem['nama_kegiatan'] = trim($kegLabel);
                        if ($ura !== '') {
                            $curItem['uraian'] .= ' ' . $ura;
                        }
                    } elseif ($curType === 'kegiatan') {
                        $oldCode = $curGroupCode;
                        $newKegCode = $oldCode . '.' . $kdKegCleanPre;
                        $curVal = $kegNames[$oldCode] ?? '';
                        if ($prevKegNameBackup !== null && $prevKegNameBackup['code'] === $oldCode) {
                            if ($prevKegNameBackup['had']) {
                                $kegNames[$oldCode] = $prevKegNameBackup['val'];
                            } else {
                                unset($kegNames[$oldCode]);
                            }
                            $prevKegNameBackup = null;
                        }
                        $kegNames[$newKegCode] = trim($curVal . ($ura !== '' ? ' ' . $ura : ''));
                        $curGroupCode = $newKegCode;
                        $activeKdKeg = $newKegCode;
                    }
                    if ($rowY !== null) $lastDataRowY = $rowY;
                    continue;
                }

                // Baris teks Uraian murni (bisa merupakan sambungan baris di atasNYA ATAU baris atas sel Uraian yang vertically-centered sebelum baris jangkar!)
                if ($isPureContCells($ex)) {
                    if (!isset($contAssignments[$rIdx])) {
                        $blockIndices = [$rIdx];
                        $blockYs = [$rowY];
                        $anchorIdx = null;
                        $anchorY = null;
                        $anchorHasUra = false;

                        for ($j = $rIdx + 1; $j < $rowCount && ($j - $rIdx) <= 7; $j++) {
                            $nRow = $rows[$j];
                            $nCells = is_array($nRow['cells'] ?? null) ? $nRow['cells'] : [];
                            $nFull = trim(implode(' ', array_map(function ($c) { return (string)($c['t'] ?? ''); }, $nCells)));
                            if ($nFull === '') continue;

                            if (preg_match('/^(?:A\.\s*PENERIMAAN|B\.\s*(?:RINCIAN\s+)?BELANJA)/i', $nFull)
                                || preg_match('/Halaman\s+\d+\s+dari\s+\d+/i', $nFull)
                                || preg_match('/^Kertas\s+Kerja\s*(?:-|per\s*Bulan)/i', $nFull)
                                || preg_match('/^Dicetak\s+(?:dari|melalui|pada)/i', $nFull)
                            ) {
                                break;
                            }
                            $nHdr = $detectHeaderRow($nCells, $nFull, $inBelanja, false);
                            if ($nHdr['matched']) {
                                break;
                            }

                            $nEx = $extractBelanjaCells($nCells);
                            if ($nEx['noUrut'] === '' && $nEx['kdRek'] === '' && $nEx['kdKeg'] === ''
                                && preg_match('/^(?:Jumlah|Total|Grand\s+Total|Sub\s*Total|Subtotal|Mengetahui|Disetujui|Komite Sekolah|Kepala Sekolah|Bendahara\b|NIP\s*[:.])/i', $nEx['ura'])
                            ) {
                                break;
                            }

                            if ($isPureContCells($nEx)) {
                                $blockIndices[] = $j;
                                $blockYs[] = $getRowY($nRow, $nCells);
                                continue;
                            }

                            $hasAnchorData = ($nEx['noUrut'] !== '' || $nEx['kdRek'] !== '' || $nEx['kdKeg'] !== ''
                                || $nEx['jmlStr'] !== '' || $nEx['volStr'] !== '' || $nEx['hargaStr'] !== ''
                                || !empty($nEx['allocCells']));
                            if ($hasAnchorData) {
                                $anchorIdx = $j;
                                $anchorY = $getRowY($nRow, $nCells);
                                $anchorHasUra = ($nEx['ura'] !== '');
                            }
                            break;
                        }

                        $m = count($blockIndices);
                        $splitIdx = $m; // default: semua 'append' ke baris sebelumnya
                        if ($anchorIdx !== null) {
                            $hasPrevOpen = ($curType !== '' && ($curType !== 'item' || $curItem !== null));
                            if (!$hasPrevOpen) {
                                $splitIdx = !$anchorHasUra ? 0 : $m;
                            } else {
                                $allHaveY = ($lastDataRowY !== null && $anchorY !== null);
                                foreach ($blockYs as $by) {
                                    if ($by === null) {
                                        $allHaveY = false;
                                        break;
                                    }
                                }
                                if ($allHaveY) {
                                    $ysSeq = array_merge([$lastDataRowY], $blockYs, [$anchorY]);
                                    $gaps = [];
                                    for ($g = 0; $g < $m + 1; $g++) {
                                        $gaps[$g] = $ysSeq[$g] - $ysSeq[$g + 1];
                                    }
                                    $maxGap = -99999.0;
                                    $bestGapIdx = $m;
                                    for ($g = 0; $g < $m + 1; $g++) {
                                        if ($gaps[$g] > $maxGap) {
                                            $maxGap = $gaps[$g];
                                            $bestGapIdx = $g;
                                        }
                                    }
                                    if (!$anchorHasUra) {
                                        // Jangkar punya kolom Uraian kosong: baris sesudah jeda vertikal terbesar milik jangkar tsb
                                        $splitIdx = ($bestGapIdx < $m) ? $bestGapIdx : 0;
                                    } elseif ($bestGapIdx < $m && $gaps[$m] > 0 && $gaps[$m] <= 12.8 && $maxGap > ($gaps[$m] + 1.0)) {
                                        // Sel 3/5 baris centered: baris tengah duduk sejajar jangkar, baris atas rapat <= 12.8pt dgn jangkar
                                        $allPreCompact = true;
                                        for ($g = $bestGapIdx + 1; $g < $m + 1; $g++) {
                                            if ($gaps[$g] <= 0 || $gaps[$g] > 12.8) {
                                                $allPreCompact = false;
                                                break;
                                            }
                                        }
                                        if ($allPreCompact) {
                                            $splitIdx = $bestGapIdx;
                                        }
                                    }
                                } elseif (!$anchorHasUra) {
                                    $splitIdx = 0;
                                }
                            }
                        }

                        for ($k = 0; $k < $m; $k++) {
                            $contAssignments[$blockIndices[$k]] = ($k >= $splitIdx) ? 'pre' : 'append';
                        }
                    }

                    if (($contAssignments[$rIdx] ?? 'append') === 'pre') {
                        $pendingPreUra[] = $ura;
                    } else {
                        if ($curType === 'item' && $curItem !== null) {
                            $curItem['uraian'] .= ' ' . $ura;
                        } elseif ($curType === 'rekening' && $curGroupCode !== '' && isset($rekNames[$curGroupCode])) {
                            $rekNames[$curGroupCode] .= ' ' . $ura;
                            if ($pendingRekGroup !== null && ($pendingRekGroup['kode_rekening'] ?? '') === $curGroupCode) {
                                $pendingRekGroup['uraian'] = $rekNames[$curGroupCode];
                                $pendingRekGroup['nama_rekening'] = $rekNames[$curGroupCode];
                            }
                        } elseif ($curType === 'kegiatan' && $curGroupCode !== '' && isset($kegNames[$curGroupCode])) {
                            $kegNames[$curGroupCode] .= ' ' . $ura;
                        }
                    }
                    if ($rowY !== null) $lastDataRowY = $rowY;
                    continue;
                }

                if (!empty($pendingPreUra)) {
                    $preTxt = trim(implode(' ', $pendingPreUra));
                    $ura = trim($preTxt . ($ura !== '' ? ' ' . $ura : ''));
                    $pendingPreUra = [];
                }
                if ($rowY !== null) $lastDataRowY = $rowY;

                $flushItem();
                $prevKegNameBackup = null;

                $kdKegClean = $kdKegCleanPre;
                if ($kdKegClean !== '') {
                    if ($kdKegClean !== $activeKdKeg && strlen($kdKegClean) >= 8) {
                        $activeKdRek = '';
                    }
                    $activeKdKeg = $kdKegClean;
                }

                $nom = bosp_parse_pdf_rupiah($jmlStr);
                if ($nom <= 0 && !empty($allocCells)) {
                    foreach ($allocCells as $ac) $nom += (int)$ac['val'];
                }
                if ($nom <= 0 && $volStr !== '' && $hargaStr !== '') {
                    $vNum = (float)str_replace(',', '.', (string)preg_replace('/[^0-9.,]/', '', $volStr));
                    $hNum = bosp_parse_pdf_rupiah($hargaStr);
                    if ($vNum > 0 && $hNum > 0) $nom = (int)round($vNum * $hNum);
                }

                $hasRincianCols = ($volStr !== '' || $hargaStr !== '');
                $hasThreeDigitPrefix = (bool)preg_match('/^\d{3}\.\s*/', $ura);
                $startsWithBelanja = (bool)preg_match('/^(?:Belanja|Beban)\b/i', $ura);

                // 1) Baris Header Kegiatan / Program (ada kode kegiatan, tidak ada kode rekening, bukan baris item ber-rincian)
                if ($kdKegClean !== '' && $kdRek === '' && $ura !== '' && !$hasRincianCols && !$hasThreeDigitPrefix) {
                    $flushPendingRek();
                    $prevKegNameBackup = [
                        'code' => $kdKegClean,
                        'had'  => array_key_exists($kdKegClean, $kegNames),
                        'val'  => $kegNames[$kdKegClean] ?? '',
                    ];
                    $kegNames[$kdKegClean] = $ura;
                    $curType = 'kegiatan';
                    $curGroupCode = $kdKegClean;
                    continue;
                }

                // 2) Baris Header Rekening vs Item
                $effKdKeg = $kdKegClean !== '' ? $kdKegClean : $activeKdKeg;
                $effKdRek = $kdRek !== '' ? $kdRek : $activeKdRek;

                if ($kdRek !== '' && $ura !== '' && !$hasThreeDigitPrefix && !$hasRincianCols && (
                    $startsWithBelanja || $nom <= 0 || $layout['mode'] === 'tahunan'
                )) {
                    $flushPendingRek();
                    $rekNames[$kdRek] = $ura;
                    $activeKdRek = $kdRek;
                    $curType = 'rekening';
                    $curGroupCode = $kdRek;
                    if ($layout['mode'] !== 'tahunan' && $nom > 0) {
                        $progCode = strlen($effKdKeg) >= 5 ? substr($effKdKeg, 0, 5) : $effKdKeg;
                        $kegLabel = $kegNames[$effKdKeg] ?? '';
                        if ($progCode !== $effKdKeg && isset($kegNames[$progCode]) && stripos($kegLabel, $kegNames[$progCode]) === false) {
                            $kegLabel = $kegNames[$progCode] . ($kegLabel !== '' ? ' — ' . $kegLabel : '');
                        }
                        $pendingRekGroup = [
                            'no_urut'       => (int)$noUrut,
                            'sumber_dana'   => $sumberHint !== '' ? $sumberHint : ($headerSumber !== '' ? $headerSumber : ''),
                            'kode_kegiatan' => $effKdKeg,
                            'nama_kegiatan' => trim($kegLabel),
                            'kode_rekening' => $kdRek,
                            'nama_rekening' => trim($ura),
                            'kode_item'     => '',
                            'uraian'        => trim($ura),
                            'jenis_belanja' => strpos($kdRek, '5.2.') === 0 ? 'Belanja Modal' : 'Belanja Operasi',
                            'anggaran'      => $nom,
                        ];
                    }
                    continue;
                }

                // 3) Baris Item Belanja (baik format Tahunan ber-001., maupun Bulanan ber-Volume/Harga, maupun tabel ringkas tanpa 001.)
                $canBeItem = ($ura !== '' && ($nom > 0 || $hasThreeDigitPrefix || $hasRincianCols))
                    && ($effKdRek !== '' || $effKdKeg !== '' || $hasRincianCols || $hasThreeDigitPrefix);

                if ($canBeItem) {
                    if ($pendingRekGroup !== null) {
                        $sameRek = ($effKdRek === ($pendingRekGroup['kode_rekening'] ?? ''));
                        $sameKeg = (($pendingRekGroup['kode_kegiatan'] ?? '') === '' || $effKdKeg === ($pendingRekGroup['kode_kegiatan'] ?? ''));
                        if ($sameRek && $sameKeg) {
                            $pendingRekGroup = null;
                        } else {
                            $flushPendingRek();
                        }
                    }
                    if ($kdRek !== '') {
                        $activeKdRek = $kdRek;
                    }
                    $kdItem = '';
                    $uraClean = $ura;
                    if (preg_match('/^(\d{3})\.\s*(.+)$/', $ura, $mu)) {
                        $kdItem = $mu[1];
                        $uraClean = $mu[2];
                    }

                    // Deteksi sumber dana & operasi/modal dari kolom kanan (mode tahunan)
                    $sumberItem = $sumberHint !== '' ? $sumberHint : $headerSumber;
                    $jenisBelanja = strpos($effKdRek, '5.2.') === 0 ? 'Belanja Modal' : 'Belanja Operasi';
                    $maxAlloc = 0;
                    foreach ($allocCells as $ac) {
                        if ($ac['val'] > $maxAlloc) {
                            $maxAlloc = $ac['val'];
                            foreach ($layout['source_headers'] as $sh) {
                                if ($ac['x'] >= $sh['x_min'] && $ac['x'] < $sh['x_max']) {
                                    $sumberItem = $sh['name'];
                                    $jenisBelanja = $ac['x'] < $sh['op_max'] ? 'Belanja Operasi' : 'Belanja Modal';
                                    break;
                                }
                            }
                        }
                    }

                    // Susun nama kegiatan gabungan (program + sub kegiatan jika tersedia)
                    $progCode = strlen($effKdKeg) >= 5 ? substr($effKdKeg, 0, 5) : $effKdKeg;
                    $kegLabel = $kegNames[$effKdKeg] ?? '';
                    if ($progCode !== $effKdKeg && isset($kegNames[$progCode]) && stripos($kegLabel, $kegNames[$progCode]) === false) {
                        $kegLabel = $kegNames[$progCode] . ($kegLabel !== '' ? ' — ' . $kegLabel : '');
                    }

                    $curItem = [
                        'no_urut'       => (int)$noUrut,
                        'sumber_dana'   => $sumberItem !== '' ? bosp_normalize_sumber_dana($sumberItem) : '',
                        'kode_kegiatan' => $effKdKeg,
                        'nama_kegiatan' => trim($kegLabel),
                        'kode_rekening' => $effKdRek,
                        'nama_rekening' => trim($rekNames[$effKdRek] ?? ''),
                        'kode_item'     => $kdItem,
                        'uraian'        => $uraClean,
                        'jenis_belanja' => $jenisBelanja,
                        'anggaran'      => $nom,
                    ];
                    $curType = 'item';
                }
            }
            $flushItem();
        }
        $flushPendingRek();

        // Lengkapi nama_rekening & sumber_dana
        $posPenerimaan = array_values(array_filter($penerimaan, function ($p) { return ($p['jumlah'] ?? 0) > 0; }));
        $singlePosSrc = count($posPenerimaan) === 1 ? bosp_normalize_sumber_dana((string)($posPenerimaan[0]['nama'] ?? '')) : '';
        $fallbackSrc = $singlePosSrc !== '' ? $singlePosSrc : ($headerSumber !== '' ? $headerSumber : 'BOSP Reguler');

        $sumParsed = 0;
        foreach ($items as &$it) {
            if ($it['nama_rekening'] === '' && isset($rekNames[$it['kode_rekening']])) {
                $it['nama_rekening'] = trim($rekNames[$it['kode_rekening']]);
            }
            if ($it['sumber_dana'] === '') {
                $it['sumber_dana'] = $fallbackSrc;
            }
            $sumParsed += (int)($it['anggaran'] ?? 0);
        }
        unset($it);

        $meta['total_parsed_belanja'] = $sumParsed;
        $meta['selisih_belanja'] = ($meta['total_pdf_belanja'] > 0)
            ? ($meta['total_pdf_belanja'] - $sumParsed)
            : 0;

        // Sumber utama dari penerimaan yang > 0 atau header sumber
        if (count($posPenerimaan) === 1) {
            $meta['sumber_utama'] = $singlePosSrc;
        } elseif (count($posPenerimaan) > 1) {
            $meta['sumber_utama'] = implode(' + ', array_map(function ($p) {
                return bosp_normalize_sumber_dana((string)($p['nama'] ?? ''));
            }, $posPenerimaan));
        } elseif ($headerSumber !== '') {
            $meta['sumber_utama'] = $headerSumber;
        } elseif (!empty($items)) {
            $meta['sumber_utama'] = $items[0]['sumber_dana'];
        }

        $errMsg = '';
        if (empty($items)) {
            if ($totalTextRows === 0) {
                $errMsg = 'PDF ini tidak mengandung teks yang bisa dibaca (kemungkinan hasil scan/gambar). Gunakan PDF asli hasil ekspor ARKAS atau file Excel (.xlsx).';
            } else {
                $hint = $sampleLines ? (' Contoh teks terbaca: "' . implode(' | ', $sampleLines) . '"') : '';
                $errMsg = 'Tidak ditemukan baris rincian belanja RKAS di PDF ini (' . count($pages) . ' hal, ' . $totalTextRows . ' baris).' . $hint;
            }
        }

        return [
            'ok'         => !empty($items),
            'meta'       => $meta,
            'penerimaan' => $penerimaan,
            'items'      => $items,
            'error'      => $errMsg,
        ];
    }
}

if (!function_exists('bosp_sikasi_preset_accounts')) {
    /**
     * Daftar 42 List Akun Bank dari Aplikasi SIKASI (SDN Ciburayut 01 - NPSN 20201005).
     */
    function bosp_sikasi_preset_accounts(): array
    {
        return [
            ['toko', 'CV DYVA TUJUH DELAPAN', 'VA', 'Bank BJB', '1151101001682630', 'siplah telkom', 'Jalan Gas Alam Gang Masjid Nurul Amal no.27 RT/07 RW/05, Cimanggis, Kota Depok, Jawa Barat, 16453', '082124519909'],
            ['toko', 'CV pustakajayautama', 'VA', 'Bank BJB', '1845000013632877', 'SIPLah Toko Ladang', 'Jl Ciloto kp Leuwi sapi RT 04/05 desa lemahduhur kec Caringin kabupaten Bogor', '085974815454'],
            ['ptk', 'Ading Mulyadi,M.Pd', 'Rekening Bank', 'Bank BJB', '0149890165100', 'Ading Mulyadi', 'Ading Mulyadi,M.Pd', '08157127267'],
            ['ptk', 'ALIF ABDUL MALIK', 'Rekening Bank', 'Bank BJB', '0119638798100', 'ALIF ABDUL MALIK', 'KP. Cijambu, RT 002 RW 002 Desa Cisalada, Kec. Cigombong', '085716005546'],
            ['toko', 'BLANJA EPM', 'VA', 'Bank BJB', '1845000011466143', 'siplah toko ladang', 'JL. Rambutan Ruko Villa Pertiwi Blok H RT 01 RW 16 Sukamaju Cilodong Depok', '081218156686'],
            ['jasa', 'BUDI RAHARJO', 'VA', '', '', '', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['jasa', 'BUDI SETIAWAN', 'VA', '', '', '', 'Perum Pabuaran Indah, Pabuaran, Bogor, West Java, Indonesia, Cibinong, Kab. Bogor, Jawa Barat 16916', '+6281283852942'],
            ['toko', 'cv Pustaka Jaya Utama', 'VA', '', '', '', 'Jl Ciloto kp Leuwi sapi RT 04/05 desa lemahduhur kec Caringin kabupaten Bogor', '085974815454'],
            ['toko', 'cv Pustaka Jaya Utama', 'VA', 'Bank BJB', '1845000011497002', 'siplah toko ladang', 'Jl Ciloto kp Leuwi sapi RT 04/05 desa lemahduhur kec Caringin kabupaten Bogor', '085974815454'],
            ['toko', 'cv Pustaka Jaya Utama', 'VA', 'Bank BJB', '1845000012177119', 'siplah toko ladang', 'Jl Ciloto kp Leuwi sapi RT 04/05 desa lemahduhur kec Caringin kabupaten Bogor', '085974815454'],
            ['toko', 'cv Pustaka Jaya Utama', 'VA', 'Bank BJB', '1845000011466881', 'siplah toko ladang', 'Jl Ciloto kp Leuwi sapi RT 04/05 desa lemahduhur kec Caringin kabupaten Bogor', '085974815454'],
            ['toko', 'CV pustakajayautama', 'VA', 'Bank BJB', '1845000013633051', 'SIPLah Toko Ladang', 'Jl Ciloto kp Leuwi sapi RT 04/05 desa lemahduhur kec Caringin kabupaten Bogor', '085974815454'],
            ['ptk', 'Dewi Susanti', 'Rekening Bank', 'Bank BJB', '0144775686102', 'Dewi Susanti', 'Kp. Kopeng Rt. 3/5 Desa.Cipelang Kec. Cijeruk Kab. Bogor', '08557075704'],
            ['ptk', 'Dwi Retnosari', 'Rekening Bank', 'Bank BJB', '0122956504100', 'Dwi Retnosari', 'Kp. Padurenan Rt. 6/4 DesaCiburayut Kec. Cigombong Kab. Bogor', '083811307030'],
            ['ptk', 'HIKMATUL0H', 'Rekening Bank', 'Bank BJB', '0114736651100', 'HIKMATULAH', 'Kp. Ciletuh Girang RT 01 / 04 Desa Wates jaya Kec. Cigombong Kabupaten Bogor', '085703455889'],
            ['ptk', 'Ina Apriliani', 'Rekening Bank', 'Bank BJB', '0146619495100', 'Ina Apriliani', 'Kp. Ciburayut RT 02/06 Desa Ciburayut Kec. Cigombong', '0146619495100'],
            ['ptk', 'Irfan Nurisman', 'Rekening Bank', 'Bank BJB', '0026360781100', 'Irfan Nurisman', 'Kp. Cijambu RT 01 RW 01 Desa Cisalada Kec.Cigombong Kab. Bogor', '085885498746'],
            ['jasa', 'Kelana Hermawan', 'VA', '', '', '', 'JL. PRAMUKA RAYA NO.4 PALMERIAM, MATRAMA, JAKARTA TIMUR, DKI JAKARTA RAYA', '0818101769'],
            ['jasa', 'MOCH BADARNO', 'VA', '', '', '', 'JL. Rambutan Ruko Villa Pertiwi Blok H RT 01 RW 16 Sukamaju Cilodong Depok', '081218156686'],
            ['ptk', 'MUHAMAD JUNDAN', 'Rekening Bank', 'Bank BJB', '0083832797100', 'MUHAMAD JUNDAN', 'KP. Ciburayut RT 02 RW 06 Desa Ciburayut Kec. Cigombong', '083847467795'],
            ['ptk', 'MUHAMMAD HAMID ABDUL MAJID', 'Rekening Bank', 'Bank BJB', '0148184331100', 'MUHAMMAD HAMID ABDUL MAJID', 'Kp. Cilengsir RT 01 / 01 Desa Cisalada Kec. Cigombong', '085892285551'],
            ['ptk', 'NURUL HIDAYAH', 'Rekening Bank', 'Bank BJB', '0163712369100', 'NURUL HIDAYAH', 'KP CIBURAYUT RT/RW 002/006', '0895321801728'],
            ['toko', 'OKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013271029', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['ptk', 'PITRIAH', 'Rekening Bank', 'Bank BJB', '0163875391100', 'PITRIAH', 'KP CITIIS RT/RW 003/005', '0895321801728'],
            ['ptk', 'Rico Tri Wahono', 'Rekening Bank', 'Bank BJB', '0150426936100', 'Rico Tri Wahono', 'Kp. Padurenan Rt. 6/4 DesaCiburayut', '081316064984'],
            ['ptk', 'SAHRUL HAMDAN', 'Rekening Bank', 'Bank BJB', '0077995633100', 'SAHRUL HAMDAN', 'Kp. Selaawi Ciburayut Kec.Cigombong Kab. Bogor', '085778845262'],
            ['ptk', 'Solihat', 'Rekening Bank', 'Bank BJB', '0017578359100', 'Solihat', 'KP. BENTENG TUGU RT 14/4 CIGOMBONG', '082112007335'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013650382', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013271196', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013852040', 'siplah toko Ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013650528', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013649826', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013650755', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013650943', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013650280', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013269872', 'siplah toko ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013270114', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000013651195', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA', 'Bank BJB', '1845000011468709', 'siplah toko ladang', 'Kampung Selaawi RT 07/RW01, Desa Ciburayut, Kecamatan Cigombong, Kabupaten Bogor', '08118338861'],
            ['toko', 'Toko Yudhistira', 'VA', 'Bank BJB', '0818101769', 'siplah toko ladang', 'JL. PRAMUKA RAYA NO.4 PALMERIAM, MATRAMA, JAKARTA TIMUR, DKI JAKARTA RAYA', '0818101769'],
            ['toko', 'Toko Yudhistira', 'VA', 'Bank BJB', '1151101001686426', 'siplah telkom', 'Perum Pabuaran Indah, Pabuaran, Bogor, West Java, Indonesia, Cibinong, Kab. Bogor, Jawa Barat 16916', '081283852942'],
            ['toko', 'Toko Yudhistira', 'VA', 'Bank BJB', '1845000011496765', 'siplah toko ladang', 'JL. PRAMUKA RAYA NO.4 PALMERIAM, MATRAMA, JAKARTA TIMUR, DKI JAKARTA RAYA', '0818101769'],
        ];
    }
}

if (!function_exists('bosp_seed_sikasi_accounts')) {
    /**
     * Muat Daftar Akun Bank SIKASI (42 entri SDN Ciburayut 01) tanpa duplikasi.
     */
    function bosp_seed_sikasi_accounts(mysqli $db, int $school_id, bool $onlyIfEmpty = false): int
    {
        $sch = bosp_school_where('', $school_id);
        if ($onlyIfEmpty) {
            try {
                $qChk = @mysqli_query($db, "SELECT 1 FROM bosp_rekanan WHERE $sch LIMIT 1");
                if ($qChk && mysqli_num_rows($qChk) > 0) {
                    return 0;
                }
            } catch (Throwable $ignored) {}
        }

        $existing = [];
        try {
            $q = @mysqli_query($db, "SELECT nama_penerima, no_rekening FROM bosp_rekanan WHERE $sch");
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $key = strtolower(trim((string)$r['nama_penerima']) . '|' . trim((string)$r['no_rekening']));
                    $existing[$key] = true;
                }
            }
        } catch (Throwable $ignored) {}

        $inserted = 0;
        $st = @mysqli_prepare(
            $db,
            "INSERT INTO bosp_rekanan (school_id, kategori, nama_penerima, jenis_transfer, nama_bank, no_rekening, atas_nama, npwp, alamat, no_hp)
             VALUES (?, ?, ?, ?, ?, ?, ?, '', ?, ?)"
        );
        if (!$st) return 0;
        foreach (bosp_sikasi_preset_accounts() as $row) {
            [$kat, $nama, $jns, $bank, $rek, $an, $alm, $hp] = $row;
            $key = strtolower(trim($nama) . '|' . trim($rek));
            if (isset($existing[$key])) continue;
            mysqli_stmt_bind_param($st, 'issssssss', $school_id, $kat, $nama, $jns, $bank, $rek, $an, $alm, $hp);
            if (@mysqli_stmt_execute($st)) {
                $existing[$key] = true;
                $inserted++;
            }
        }
        mysqli_stmt_close($st);
        return $inserted;
    }
}

if (!function_exists('bosp_smart_rkas_match_item')) {
    /**
     * Cocokkan otomatis 1 item Invoice SIPLah ke baris bosp_rkas paling relevan berdasarkan kemiripan kata & nominal.
     */
    function bosp_smart_rkas_match_item(string $itemName, int $subtotal, array $rkasList, int $preferredBulan = 0): array
    {
        if (!$rkasList) return [];
        $norm = function (string $s): string {
            $s = strtolower($s);
            $s = (string)preg_replace('/[^a-z0-9]+/', ' ', $s);
            $s = trim((string)preg_replace('/\s+/', ' ', $s));
            $s = strtr($s, [
                'name tag'          => 'nametag idcard',
                'id card'           => 'nametag idcard',
                'bolpen'            => 'pulpen',
                'ballpoint'         => 'pulpen',
                'joyko'             => 'pulpen',
                'standar'           => 'pulpen',
                'standard'          => 'pulpen',
                'snowmen'           => 'spidol',
                'snowman'           => 'spidol',
                'snack bock'        => 'makan minum snack',
                'snack box'         => 'makan minum snack',
                'nasi kotak'        => 'makan minum nasi',
                'nasi box'          => 'makan minum nasi',
                'konsumsi'          => 'makan minum',
                'kudapan'           => 'makan minum snack',
                'snack'             => 'makan minum snack',
                'bahan fleksi'      => 'cetak spanduk',
                'fleksi'            => 'cetak spanduk',
                'flexi'             => 'cetak spanduk',
                'spanduk'           => 'cetak spanduk',
                'banner'            => 'cetak spanduk',
                'baliho'            => 'cetak spanduk',
                'fotokopi'          => 'cetak penggandaan',
                'fotocopy'          => 'cetak penggandaan',
                'foto copy'         => 'cetak penggandaan',
                'jilid'             => 'cetak penggandaan',
                'kertas hvs'        => 'kertas hvs atk',
                'hvs'               => 'kertas hvs',
                'folio'             => 'kertas atk',
                'amplop'            => 'kertas atk',
                'tinta epson'       => 'tinta printer',
                'toner'             => 'tinta printer',
                'cartridge'         => 'tinta printer',
                'plastik transparan'=> 'atk plastik mika',
                'zipper bag'        => 'map plastik atk',
                'sapu'              => 'kebersihan sapu',
                'pel'               => 'kebersihan pel',
                'sabun'             => 'kebersihan sabun',
                'tisu'              => 'kebersihan tisu',
                'tissue'            => 'kebersihan tisu',
                'disinfektan'       => 'kebersihan disinfektan',
                'karbol'            => 'kebersihan karbol',
                'cat tembok'        => 'pemeliharaan cat',
                'kuas'              => 'pemeliharaan kuas',
                'lampu'             => 'listrik lampu',
                'kabel'             => 'listrik kabel',
            ]);
            return trim((string)preg_replace('/\s+/', ' ', $s));
        };
        $stop = ['dan', 'untuk', 'yang', 'atau', 'ukuran', 'gram', 'bahan', 'hitam', 'warna', 'pcs', 'pack', 'box', 'buah', 'rim', 'botol', 'lembar', 'meter', 'cina', 'bock', 'jk', '100', '80'];
        $invNorm = $norm($itemName);
        $invTokens = array_values(array_filter(explode(' ', $invNorm), function ($w) use ($stop) {
            return strlen($w) >= 3 && !in_array($w, $stop, true);
        }));

        $best = [];
        $bestScore = 0;
        foreach ($rkasList as $rk) {
            $rkText = trim((string)($rk['uraian'] ?? '') . ' ' . (string)($rk['nama_rekening'] ?? ''));
            $rkNorm = $norm($rkText);
            $rkTokens = array_values(array_filter(explode(' ', $norm((string)($rk['uraian'] ?? ''))), function ($w) use ($stop) {
                return strlen($w) >= 3 && !in_array($w, $stop, true);
            }));

            $score = 0;
            foreach ($invTokens as $tok) {
                if (in_array($tok, $rkTokens, true)) {
                    $score += 18;
                } elseif (strpos($rkNorm, $tok) !== false) {
                    $score += 10;
                }
            }
            foreach ($rkTokens as $rt) {
                if (!in_array($rt, $invTokens, true) && strpos($invNorm, $rt) !== false) {
                    $score += 8;
                }
            }

            if ($score <= 0) continue;

            $ang = (int)($rk['anggaran'] ?? 0);
            $rel = (int)($rk['realisasi'] ?? 0);
            $sisa = max(0, $ang - $rel);
            if ($subtotal > 0 && $ang > 0) {
                if ($subtotal === $sisa || $subtotal === $ang) {
                    $score += 22;
                } elseif ($subtotal > $ang && ($subtotal % $ang) === 0) {
                    $score += 14;
                } elseif ($ang >= $subtotal) {
                    $score += 4;
                }
            }
            if (($rk['status_spj'] ?? 'belum') !== 'selesai') {
                $score += 5;
            }
            $rkBln = (int)($rk['bulan'] ?? 0);
            if ($preferredBulan > 0) {
                if ($rkBln === $preferredBulan) {
                    $score += 14;
                } elseif ($rkBln === 0) {
                    $score += 4;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $rk;
            }
        }

        if (!$best || $bestScore < 12) return [];
        return [
            'id_rkas'       => (int)($best['id_rkas'] ?? 0),
            'bulan'         => (int)($best['bulan'] ?? 0),
            'kode_kegiatan' => (string)($best['kode_kegiatan'] ?? ''),
            'nama_kegiatan' => (string)($best['nama_kegiatan'] ?? ''),
            'kode_rekening' => (string)($best['kode_rekening'] ?? ''),
            'nama_rekening' => (string)($best['nama_rekening'] ?? ''),
            'sumber_dana'   => (string)($best['sumber_dana'] ?? 'BOSP Reguler'),
            'uraian_rkas'   => (string)($best['uraian'] ?? ''),
            'score'         => $bestScore,
        ];
    }
}

if (!function_exists('bosp_ordered_sumber_dana')) {
    /**
     * Urutkan pilihan Sumber Dana dengan mengutamakan sumber yang tersimpan di Data Inti RAPBS sekolah.
     */
    function bosp_ordered_sumber_dana(array $rkasStats, array $defaults = ['BOSP Reguler', 'Tahap 1', 'Tahap 2', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA']): array
    {
        $fromRkas = array_keys($rkasStats['sources'] ?? []);
        $out = [];
        foreach (array_merge($fromRkas, $defaults) as $s) {
            $s = trim((string)$s);
            if ($s !== '' && !in_array($s, $out, true)) {
                $out[] = $s;
            }
        }
        return $out;
    }
}

if (!function_exists('bosp_render_rkas_select_options')) {
    /**
     * Render daftar <optgroup>/<option> Data Inti RAPBS (termasuk label Bulan) untuk dropdown cepat SPJ atau SI.
     * $mode: 'paket' | 'items' | 'si_all'
     */
    function bosp_render_rkas_select_options(array $rkasStats, array $rkasList, string $mode = 'items', int $focusBulan = 0, string $focusSumber = 'Semua'): string
    {
        $html = '';
        $paketGroups = $rkasStats['paket_groups'] ?? [];
        $hasMultiSumber = count($rkasStats['sources'] ?? []) > 1;
        $focusSrcNorm = ($focusSumber !== '' && strcasecmp($focusSumber, 'Semua') !== 0)
            ? bosp_normalize_sumber_dana($focusSumber) : '';

        $rankBulan = function (int $b, string $s = '') use ($focusBulan, $focusSrcNorm): int {
            $srcPenalty = ($focusSrcNorm !== '' && bosp_normalize_sumber_dana($s) !== $focusSrcNorm) ? 1000 : 0;
            if ($focusBulan > 0 && $b === $focusBulan) return $srcPenalty - 1;
            return $srcPenalty + (($b === 0) ? 99 : $b);
        };
        $fmtPaketOpt = function (array $pkg, string $prefix = '') use ($hasMultiSumber): string {
            $ids = array_values(array_filter(array_map('intval', (array)($pkg['ids'] ?? []))));
            if (!$ids) return '';
            $b = (int)($pkg['bulan'] ?? 0);
            $src = trim((string)($pkg['sumber_dana'] ?? ''));
            $tag = bosp_rkas_bulan_label($b, true) . ($hasMultiSumber && $src !== '' ? (' · ' . bosp_sumber_short_label($src)) : '');
            $val = $prefix . implode(',', $ids);
            $keg = trim((string)($pkg['kode_kegiatan'] ?? ''));
            $rek = trim((string)($pkg['kode_rekening'] ?? ''));
            $namaRek = trim((string)($pkg['nama_rekening'] ?? ''));
            $cnt = (int)($pkg['count'] ?? count($ids));
            $sisa = (int)($pkg['total_sisa'] ?? 0);
            $lbl = '[' . $tag . '] '
                . ($keg !== '' ? $keg . ' · ' : '')
                . ($namaRek !== '' ? $namaRek : $rek)
                . ($rek !== '' && $namaRek !== '' ? ' (' . $rek . ')' : '')
                . ' — ' . $cnt . ' item · Sisa ' . bosp_rupiah($sisa);
            return '<option value="' . bosp_h($val) . '" data-bulan="' . $b . '">' . bosp_h($lbl) . '</option>';
        };

        if (($mode === 'paket' || $mode === 'si_all') && $paketGroups) {
            $sortedPkgs = array_values($paketGroups);
            usort($sortedPkgs, function ($a, $b) use ($rankBulan) {
                $ra = $rankBulan((int)($a['bulan'] ?? 0), (string)($a['sumber_dana'] ?? ''));
                $rb = $rankBulan((int)($b['bulan'] ?? 0), (string)($b['sumber_dana'] ?? ''));
                if ($ra !== $rb) return $ra <=> $rb;
                return strcmp((string)($a['kode_kegiatan'] ?? ''), (string)($b['kode_kegiatan'] ?? ''));
            });
            if ($mode === 'si_all') {
                $html .= '<optgroup label="📦 Paket per Kode Rekening (Gabung 1 Baris SI)">';
                foreach ($sortedPkgs as $pkg) $html .= $fmtPaketOpt($pkg, 'pkg:');
                $html .= '</optgroup>';
            } else {
                $byPkgGroup = [];
                foreach ($sortedPkgs as $pkg) {
                    $b = (int)($pkg['bulan'] ?? 0);
                    $src = trim((string)($pkg['sumber_dana'] ?? 'BOSP Reguler'));
                    $gk = $b . '|' . ($hasMultiSumber ? bosp_sumber_short_label($src) : '');
                    if (!isset($byPkgGroup[$gk])) $byPkgGroup[$gk] = ['bulan' => $b, 'src' => $src, 'rows' => []];
                    $byPkgGroup[$gk]['rows'][] = $pkg;
                }
                if (count($byPkgGroup) > 1) {
                    foreach ($byPkgGroup as $grp) {
                        $b = (int)$grp['bulan'];
                        $bLbl = ($focusBulan > 0 && $b === $focusBulan ? '★ ' : '📅 ')
                            . bosp_rkas_bulan_label($b)
                            . ($hasMultiSumber ? (' — ' . bosp_sumber_short_label($grp['src'])) : '');
                        $html .= '<optgroup label="' . bosp_h($bLbl) . '">';
                        foreach ($grp['rows'] as $pkg) $html .= $fmtPaketOpt($pkg);
                        $html .= '</optgroup>';
                    }
                } else {
                    foreach ($sortedPkgs as $pkg) $html .= $fmtPaketOpt($pkg);
                }
            }
        }

        if (($mode === 'items' || $mode === 'si_all') && $rkasList) {
            $sortedItems = $rkasList;
            usort($sortedItems, function ($a, $b) use ($rankBulan) {
                $ra = $rankBulan((int)($a['bulan'] ?? 0), (string)($a['sumber_dana'] ?? ''));
                $rb = $rankBulan((int)($b['bulan'] ?? 0), (string)($b['sumber_dana'] ?? ''));
                if ($ra !== $rb) return $ra <=> $rb;
                $ka = (string)($a['kode_kegiatan'] ?? '');
                $kb = (string)($b['kode_kegiatan'] ?? '');
                if ($ka !== $kb) return strcmp($ka, $kb);
                return ((int)($a['no_urut'] ?? 0)) <=> ((int)($b['no_urut'] ?? 0));
            });
            $byGroup = [];
            foreach ($sortedItems as $rk) {
                $b = (int)($rk['bulan'] ?? 0);
                $src = trim((string)($rk['sumber_dana'] ?? 'BOSP Reguler'));
                $bName = bosp_rkas_bulan_label($b) . ($hasMultiSumber ? (' · ' . bosp_sumber_short_label($src)) : '');
                $kk = trim((string)($rk['kode_kegiatan'] ?? '')) ?: 'Umum';
                $nk = trim((string)($rk['nama_kegiatan'] ?? ''));
                $gKey = ($focusBulan > 0 && $b === $focusBulan ? '★ [' . $bName . '] ' : '📅 [' . $bName . '] ')
                    . $kk . ($nk !== '' ? ' — ' . mb_substr($nk, 0, 50) : '');
                if (!isset($byGroup[$gKey])) $byGroup[$gKey] = [];
                $byGroup[$gKey][] = $rk;
            }
            foreach ($byGroup as $groupLabel => $rows) {
                $html .= '<optgroup label="' . bosp_h($groupLabel) . '">';
                foreach ($rows as $rk) {
                    $id = (int)($rk['id_rkas'] ?? 0);
                    if ($id <= 0) continue;
                    $b = (int)($rk['bulan'] ?? 0);
                    $src = trim((string)($rk['sumber_dana'] ?? ''));
                    $tag = bosp_rkas_bulan_label($b, true) . ($hasMultiSumber && $src !== '' ? (' · ' . bosp_sumber_short_label($src)) : '');
                    $ang = (int)($rk['anggaran'] ?? 0);
                    $rel = (int)($rk['realisasi'] ?? 0);
                    $sisa = max(0, $ang - $rel);
                    $rek = trim((string)($rk['kode_rekening'] ?? ''));
                    $ur = trim((string)($rk['uraian'] ?? ''));
                    $sisaTxt = $sisa <= 0 ? ' ✓ Lunas (Pagu ' . bosp_rupiah($ang) . ')' : ' — Sisa ' . bosp_rupiah($sisa);
                    $lbl = '[' . $tag . '] ' . ($rek !== '' ? $rek . ' · ' : '') . mb_substr($ur, 0, 64) . $sisaTxt;
                    $val = ($mode === 'si_all' ? 'item:' : '') . $id;
                    $html .= '<option value="' . bosp_h($val) . '" data-bulan="' . $b . '">' . bosp_h($lbl) . '</option>';
                }
                $html .= '</optgroup>';
            }
        }
        return $html;
    }
}

if (!function_exists('bosp_interpret_siplah_invoice_pages')) {
    /**
     * Tafsirkan halaman koordinat Invoice / Proforma Invoice SIPLah (Toko Ladang, Telkom, Blibli, dll).
     */
    function bosp_interpret_siplah_invoice_pages(array $pages, array $rkasList = [], array $rekananList = []): array
    {
        $meta = [
            'dokumen_judul'    => 'INVOICE SIPLah',
            'platform'         => 'SIPLah',
            'nomor_invoice'    => '',
            'tanggal'          => date('Y-m-d'),
            'penyedia_nama'    => '',
            'penyedia_alamat'  => '',
            'penyedia_hp'      => '',
            'penyedia_npwp'    => '',
            'bank_nama'        => 'Bank BJB',
            'va_nomor'         => '',
            'jenis_transfer'   => 'VA',
            'atas_nama'        => '',
            'id_rekanan'       => 0,
            'ppn_info'         => 0,
            'pph22_info'       => 0,
            'grand_total'      => 0,
        ];

        $items = [];
        $inTable = false;
        $curItem = null;
        $colX = ['no_max' => 58.0, 'barang_max' => 220.0, 'qty_min' => 380.0, 'qty_max' => 480.0, 'total_min' => 475.0];
        $monthsMap = [
            'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6,
            'juli' => 7, 'agustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
        ];

        $flushInvItem = function () use (&$curItem, &$items) {
            if ($curItem !== null) {
                $curItem['nama'] = trim((string)preg_replace('/\s+/', ' ', $curItem['nama']));
                if ($curItem['subtotal'] <= 0 && $curItem['qty'] > 0 && $curItem['harga'] > 0) {
                    $curItem['subtotal'] = (int)round($curItem['qty'] * $curItem['harga']);
                }
                if ($curItem['qty'] <= 0) $curItem['qty'] = 1;
                if ($curItem['harga'] <= 0 && $curItem['subtotal'] > 0) {
                    $curItem['harga'] = (int)round($curItem['subtotal'] / $curItem['qty']);
                }
                if ($curItem['nama'] !== '' && $curItem['subtotal'] > 0) {
                    $items[] = $curItem;
                }
                $curItem = null;
            }
        };

        $capAddr = '';
        foreach ($pages as $rows) {
            foreach ($rows as $r) {
                $full = trim(implode(' ', array_map(function ($c) { return (string)($c['t'] ?? ''); }, $r['cells'])));
                if ($full === '') continue;

                // Header Metadata (cek per-cell agar kiri "Dari" tidak tercampur kanan "Untuk")
                if (preg_match('/^(PROFORMA INVOICE|INVOICE)$/i', $full)) {
                    $meta['dokumen_judul'] = strtoupper($full);
                }
                if (stripos($full, 'SIPLah') !== false && $meta['platform'] === 'SIPLah') {
                    foreach ($r['cells'] as $c) {
                        if (stripos($c['t'], 'SIPLah') !== false) {
                            $meta['platform'] = trim($c['t']);
                            break;
                        }
                    }
                }
                if (preg_match('/\bNO\s*[:.]\s*([A-Za-z0-9\/_-]+)/i', $full, $m)) {
                    if ($meta['nomor_invoice'] === '') $meta['nomor_invoice'] = trim($m[1]);
                }
                if (preg_match('/Tanggal(?:\s+Dokumen)?\s*[:.]\s*(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/i', $full, $m)) {
                    $meta['tanggal'] = sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
                } elseif (preg_match('/Tanggal(?:\s+Dokumen)?\s*[:.]\s*(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})/i', $full, $m)) {
                    $bl = $monthsMap[strtolower($m[2])] ?? 0;
                    if ($bl > 0) $meta['tanggal'] = sprintf('%04d-%02d-%02d', (int)$m[3], $bl, (int)$m[1]);
                }

                // Cek kolom kiri (x < 285) vs kanan
                $leftTxt = '';
                foreach ($r['cells'] as $c) {
                    if ((float)$c['x'] < 285.0) $leftTxt .= ($leftTxt !== '' ? ' ' : '') . trim((string)$c['t']);
                }
                if (preg_match('/Nama Penyedia\s*[:.]\s*(.+)$/i', $leftTxt, $m)) {
                    $meta['penyedia_nama'] = trim($m[1]);
                    $capAddr = '';
                } elseif (preg_match('/Alamat Penyedia\s*[:.]\s*(.+)$/i', $leftTxt, $m)) {
                    $meta['penyedia_alamat'] = trim($m[1]);
                    $capAddr = 'alamat';
                } elseif (preg_match('/Kontak Penyedia\s*[:.]\s*(.+)$/i', $leftTxt, $m)) {
                    $meta['penyedia_hp'] = trim($m[1]);
                    $capAddr = '';
                } elseif (preg_match('/NPWP Penyedia\s*[:.]\s*(.+)$/i', $leftTxt, $m)) {
                    $meta['penyedia_npwp'] = trim($m[1]);
                    $capAddr = '';
                } elseif ($capAddr === 'alamat' && $leftTxt !== '' && stripos($leftTxt, 'Pembayaran') === false) {
                    $meta['penyedia_alamat'] .= ' ' . trim($leftTxt);
                }

                if (preg_match('/Virtual\s*Akun\s*(?:\(([^)]+)\))?\s*[:.]?\s*([0-9]{6,30})/i', $full, $m)) {
                    if (!empty($m[1])) $meta['bank_nama'] = trim($m[1]);
                    $meta['va_nomor'] = trim($m[2]);
                    $meta['jenis_transfer'] = 'VA';
                } elseif (preg_match('/No\.?\s*Rekening\s*[:.]?\s*([0-9]{6,30})/i', $full, $m) && $meta['va_nomor'] === '') {
                    $meta['va_nomor'] = trim($m[1]);
                    $meta['jenis_transfer'] = 'Rekening Bank';
                }

                // Deteksi header tabel Barang/jasa
                if (preg_match('/^No\.?\s+(?:Barang\/jasa|Uraian|Nama Barang)/i', $full)) {
                    $inTable = true;
                    $noHeaderX = 0.0;
                    $barangHeaderX = 0.0;
                    foreach ($r['cells'] as $c) {
                        $cx = (float)$c['x'];
                        $ct = trim((string)$c['t']);
                        if (preg_match('/^No\.?$/i', $ct)) $noHeaderX = $cx;
                        if (stripos($ct, 'Barang') !== false || stripos($ct, 'Uraian') !== false || stripos($ct, 'Nama Barang') !== false) $barangHeaderX = $cx;
                        if (stripos($ct, 'Harga') !== false && stripos($ct, 'Total') === false) $colX['barang_max'] = max(180.0, $cx - 20.0);
                        if (stripos($ct, 'Kuantitas') !== false || stripos($ct, 'Qty') !== false) $colX['qty_min'] = max(300.0, $cx - 25.0);
                        if (stripos($ct, 'Total Harga') !== false) $colX['total_min'] = max(420.0, $cx - 18.0);
                    }
                    if ($noHeaderX > 0) {
                        $colX['no_max'] = $barangHeaderX > $noHeaderX ? min($noHeaderX + 16.0, $barangHeaderX - 8.0) : ($noHeaderX + 16.0);
                    } elseif ($barangHeaderX > 0) {
                        $colX['no_max'] = max(45.0, min(60.0, $barangHeaderX - 8.0));
                    }
                    continue;
                }

                // Ringkasan Total & Pajak di bawah tabel
                if (preg_match('/^GRAND\s+TOTAL\s+Rp\.?\s*([0-9.,]+)/i', $full, $m)) {
                    $flushInvItem();
                    $inTable = false;
                    $meta['grand_total'] = (int)preg_replace('/[^0-9]/', '', $m[1]);
                    continue;
                }
                if (preg_match('/^PPN\s*(?:\(\d+%\))?\s+Rp\.?\s*([0-9.,]+)/i', $full, $m)) {
                    $vPpn = (int)preg_replace('/[^0-9]/', '', $m[1]);
                    if ($vPpn > 0) $meta['ppn_info'] += $vPpn;
                    continue;
                }
                if (preg_match('/^PPh\s+Pasal\s*22\s+Rp\.?\s*([0-9.,]+)/i', $full, $m)) {
                    $vPph = (int)preg_replace('/[^0-9]/', '', $m[1]);
                    if ($vPph > 0) $meta['pph22_info'] += $vPph;
                    continue;
                }
                if (preg_match('/^Tagihan yang perlu dibayarkan/i', $full)) {
                    continue;
                }
                if ($meta['grand_total'] === 0 && preg_match('/^Rp\.?\s*([0-9.,]+)$/i', $full, $m)) {
                    $cand = (int)preg_replace('/[^0-9]/', '', $m[1]);
                    if ($cand > 0) $meta['grand_total'] = $cand;
                }

                if (!$inTable) continue;
                if (preg_match('/^(sebelum PPN|per Item|Pesan\s+Terima|DPP\s+Nilai\s+Lain)/i', $full)) continue;
                if (preg_match('/^(https?:\/\/|Halaman\s+\d+|\*PPN yang)/i', $full)) {
                    $flushInvItem();
                    continue;
                }

                $noCell = '';
                $barangCell = '';
                $rpCells = [];
                $qtyVals = [];
                foreach ($r['cells'] as $c) {
                    $cx = (float)$c['x'];
                    $ct = trim((string)$c['t']);
                    if ($ct === '') continue;
                    if ($cx < $colX['no_max'] && preg_match('/^\d{1,3}$/', $ct)) {
                        $noCell = $ct;
                    } elseif ($cx >= $colX['no_max'] && $cx < $colX['barang_max']) {
                        $barangCell .= ($barangCell !== '' ? ' ' : '') . $ct;
                    } elseif ($cx >= $colX['qty_min'] && $cx < $colX['total_min'] && preg_match('/^\d+(?:[.,]\d+)?$/', $ct)) {
                        $qtyVals[] = (float)str_replace(',', '.', $ct);
                    } elseif ($cx >= $colX['barang_max'] && preg_match('/Rp/i', $ct)) {
                        $rpCells[] = ['x' => $cx, 'val' => (int)preg_replace('/[^0-9]/', '', $ct)];
                    }
                }

                if ($noCell !== '') {
                    $flushInvItem();
                    $qUse = !empty($qtyVals) ? $qtyVals[count($qtyVals) - 1] : 1;
                    $curItem = [
                        'no'          => (int)$noCell,
                        'nama'        => $barangCell,
                        'qty'         => $qUse,
                        'satuan'      => 'pcs',
                        'harga'       => 0,
                        'subtotal'    => 0,
                        '_fallback'   => !empty($rpCells) ? (int)$rpCells[count($rpCells) - 1]['val'] : 0,
                    ];
                } elseif ($curItem !== null && $barangCell !== '') {
                    // Format Toko Ladang: "32 X Rp. 15,000" dan "= Rp. 480,000"
                    if (preg_match('/^([0-9]+(?:[.,][0-9]+)?)\s*[xX×]\s*Rp\.?\s*([0-9.,]+)$/i', $barangCell, $mq)) {
                        $curItem['qty'] = (float)str_replace(',', '.', $mq[1]);
                        $curItem['harga'] = (int)preg_replace('/[^0-9]/', '', $mq[2]);
                    } elseif (preg_match('/^=\s*Rp\.?\s*([0-9.,]+)$/i', $barangCell, $ms)) {
                        $curItem['subtotal'] = (int)preg_replace('/[^0-9]/', '', $ms[1]);
                    } else {
                        $curItem['nama'] .= ' ' . $barangCell;
                    }
                }
            }
            $flushInvItem();
        }

        // Fallback harga sebelum PPN jika format non-Toko-Ladang tidak punya baris "X Rp" / "= Rp"
        $invBulan = preg_match('/^\d{4}-(\d{2})-\d{2}$/', (string)($meta['tanggal'] ?? ''), $md)
            ? max(0, min(12, (int)$md[1])) : 0;
        foreach ($items as &$it) {
            if ($it['subtotal'] <= 0 && !empty($it['_fallback'])) {
                $it['subtotal'] = (int)$it['_fallback'];
            }
            unset($it['_fallback']);

            $match = bosp_smart_rkas_match_item($it['nama'], (int)$it['subtotal'], $rkasList, $invBulan);
            $it['id_rkas']          = $match['id_rkas'] ?? 0;
            $it['bulan_rkas']       = (int)($match['bulan'] ?? 0);
            $it['bulan_rkas_label'] = bosp_rkas_bulan_label((int)($match['bulan'] ?? 0), true);
            $it['kode_kegiatan']    = $match['kode_kegiatan'] ?? '';
            $it['nama_kegiatan']    = $match['nama_kegiatan'] ?? '';
            $it['kode_rekening']    = $match['kode_rekening'] ?? '';
            $it['nama_rekening']    = $match['nama_rekening'] ?? '';
            $it['sumber_dana']      = $match['sumber_dana'] ?? 'BOSP Reguler';
            $it['uraian_rkas']      = $match['uraian_rkas'] ?? '';
            $it['match_score']      = $match['score'] ?? 0;
        }
        unset($it);

        if ($meta['grand_total'] <= 0 && $items) {
            $meta['grand_total'] = array_sum(array_column($items, 'subtotal'));
        }

        // Cocokkan VA / penyedia ke List Akun Bank (bosp_rekanan)
        if ($rekananList) {
            $vaClean = preg_replace('/[^0-9]/', '', $meta['va_nomor']);
            foreach ($rekananList as $rk) {
                $rkId   = (int)($rk['id_rekanan'] ?? 0);
                $rkNo   = preg_replace('/[^0-9]/', '', (string)($rk['no_rekening'] ?? ($rk['rekening'] ?? '')));
                $rkNama = trim((string)($rk['nama_penerima'] ?? ($rk['nama'] ?? '')));
                $rkBank = trim((string)($rk['nama_bank'] ?? ($rk['bank'] ?? '')));
                $rkJns  = trim((string)($rk['jenis_transfer'] ?? ($rk['jenis'] ?? 'VA')));
                $rkAtas = trim((string)($rk['atas_nama'] ?? ''));
                if ($vaClean !== '' && $rkNo === $vaClean) {
                    $meta['id_rekanan']     = $rkId;
                    $meta['atas_nama']      = $rkAtas;
                    $meta['jenis_transfer'] = $rkJns !== '' ? $rkJns : 'VA';
                    if ($meta['penyedia_nama'] === '' && $rkNama !== '') $meta['penyedia_nama'] = $rkNama;
                    if ($meta['bank_nama'] === '' && $rkBank !== '') $meta['bank_nama'] = $rkBank;
                    break;
                }
            }
            if ($meta['id_rekanan'] === 0 && $meta['penyedia_nama'] !== '') {
                foreach ($rekananList as $rk) {
                    $rkNo   = trim((string)($rk['no_rekening'] ?? ($rk['rekening'] ?? '')));
                    $rkNama = trim((string)($rk['nama_penerima'] ?? ($rk['nama'] ?? '')));
                    $rkAtas = trim((string)($rk['atas_nama'] ?? ''));
                    if ($rkNama !== '' && strcasecmp($rkNama, trim($meta['penyedia_nama'])) === 0 && $rkNo !== '') {
                        $meta['id_rekanan'] = (int)($rk['id_rekanan'] ?? 0);
                        $meta['atas_nama']  = $rkAtas;
                        break;
                    }
                }
            }
        }
        if ($meta['atas_nama'] === '' && stripos($meta['platform'], 'Toko Ladang') !== false) {
            $meta['atas_nama'] = 'SIPLah Toko Ladang';
        }

        return [
            'ok'    => !empty($items),
            'meta'  => $meta,
            'items' => $items,
            'error' => empty($items) ? 'Tidak ditemukan tabel rincian barang/jasa Invoice pada PDF ini.' : '',
        ];
    }
}

if (!function_exists('bosp_parse_siplah_invoice_pdf')) {
    /**
     * Ekstrak & tafsirkan file PDF Invoice SIPLah secara langsung.
     */
    function bosp_parse_siplah_invoice_pdf(string $pdfBytes, array $rkasList = [], array $rekananList = []): array
    {
        $parsed = bosp_parse_pdf_to_pages($pdfBytes);
        if (empty($parsed['ok'])) {
            return ['ok' => false, 'error' => (string)($parsed['error'] ?? 'Gagal membaca PDF Invoice.')];
        }
        return bosp_interpret_siplah_invoice_pages($parsed['pages'], $rkasList, $rekananList);
    }
}

if (!function_exists('bosp_build_gemini_context')) {
    /**
     * Susun ringkasan konteks lengkap Modul BOSP & Keuangan (fitur + data live RKAS/BKU/SPJ/SI)
     * agar siap 1-klik disalin ke clipboard atau diunduh (.md) untuk diskusi dengan Gemini AI.
     */
    function bosp_build_gemini_context(array $ctx): string
    {
        $tahun    = (int)($ctx['tahun'] ?? date('Y'));
        $bulan    = max(0, min(12, (int)($ctx['bulan'] ?? 0)));
        $sumber   = trim((string)($ctx['sumber'] ?? 'Semua')) ?: 'Semua';
        $tab      = trim((string)($ctx['tab'] ?? 'rkas'));
        $kop      = is_array($ctx['kop'] ?? null) ? $ctx['kop'] : [];
        $cfg      = is_array($ctx['cfg'] ?? null) ? $ctx['cfg'] : [];
        $rStats   = is_array($ctx['rkasStats'] ?? null) ? $ctx['rkasStats'] : [];
        $rList    = is_array($ctx['rkasList'] ?? null) ? $ctx['rkasList'] : [];
        $summary  = is_array($ctx['summary'] ?? null) ? $ctx['summary'] : [];
        $trxList  = is_array($ctx['trxList'] ?? null) ? $ctx['trxList'] : [];
        $siList   = is_array($ctx['siList'] ?? null) ? $ctx['siList'] : [];
        $rekList  = is_array($ctx['rekananList'] ?? null) ? $ctx['rekananList'] : [];

        $namaSek = trim((string)($kop['kop_baris_3'] ?? 'SD Negeri')) ?: 'Sekolah Dasar';
        $npsn    = trim((string)($kop['npsn_nomor'] ?? '-')) ?: '-';
        $blnTxt  = $bulan > 0 ? bosp_bulan_nama($bulan) : 'Semua Bulan (1 Tahun)';
        $srcTxt  = $sumber === 'Semua' ? 'Semua Dana (BOSP Reguler + BOS Kinerja + Lainnya)' : $sumber;

        $lines = [];
        $lines[] = '# KONTEKS BOSP & KEUANGAN — ' . strtoupper($namaSek) . ' (SICIBU)';
        $lines[] = 'Gunakan konteks ini sebagai acuan diskusi. Saya adalah operator/bendahara BOSP di aplikasi web **SICIBU** (`modules/bosp/`). Jawab pertanyaan saya dengan merujuk pada menu/tab dan data nyata sekolah berikut ini.';
        $lines[] = '';
        $lines[] = '## 1. Identitas & Filter Aktif';
        $lines[] = '- **Sekolah / NPSN**: ' . $namaSek . ' / NPSN ' . $npsn;
        $lines[] = '- **Bank Sekolah**: ' . trim((string)($cfg['nama_bank'] ?? 'Bank BJB') . ' ' . ($cfg['cabang_bank'] ?? '')) . (!empty($cfg['no_rekening_sekolah']) ? (' (Rek: ' . $cfg['no_rekening_sekolah'] . ')') : '');
        $lines[] = '- **Kepala Sekolah**: ' . trim((string)($cfg['kepsek_nama'] ?? '-')) . ' | **Bendahara**: ' . trim((string)($cfg['bendahara_nama'] ?? '-'));
        $lines[] = '- **Periode / Filter Dibuka**: TA `' . $tahun . '` · Bulan `' . $blnTxt . '` · Sumber Dana `' . $srcTxt . '` · Tab aktif `' . $tab . '`';
        $lines[] = '';
        $lines[] = '## 2. Peta Fitur & Aturan di Menu "BOSP & KEUANGAN" SICIBU';
        $lines[] = '1. **Data Inti RAPBS (`?tab=rkas`)**: upload PDF Kertas Kerja RKAS ARKAS / Excel, memilih **Jenis Dana** (`BOSP Reguler`, `BOSP Kinerja`, `BOSP Daerah`, `BOSP Afirmasi`, `SiLPA`) & **Folder Bulan** (`Tahunan` / `Januari–Desember`), tersimpan di lemari folder 13 slot tanpa saling menimpa; jadi acuan di seluruh menu lain.';
        $lines[] = '2. **Upload Invoice VA (`?tab=invoice`)**: upload 1 atau banyak PDF Invoice SIPLah sekaligus (`multiple`), auto-match barang ke RKAS (termasuk sinonim & prioritas bulan invoice) dan VA ke List Akun Bank, lalu otomatis pecah SPJ per Kode Rekening + gabung VA ke 1 Standing Instruction.';
        $lines[] = '3. **Standing Instruction (`?tab=si`)**: format Bank BJB (Halaman 1 Portrait dengan **Materai Rp10.000,- di tengah** antara Kepsek & Bendahara; Halaman 2 **LAMPIRAN : I Portrait**), auto-fill penerima via `<datalist>` List Akun Bank, ambil cepat RAPBS, tarik dari SPJ, duplikat SI, gabung VA sama.';
        $lines[] = '4. **List Akun Bank (`?tab=bank`)**: master Rekening Bank & Virtual Account (Toko/SIPLah, PTK, Jasa), preset 42 akun SIKASI, impor/ekspor Excel, kirim multi-akun ke SI.';
        $lines[] = '5. **SPJ, Kwitansi A2 & BAST (`?tab=spj`)**: ambil cepat paket/item dari Data Inti RAPBS, rekomendasi & kalkulator pajak (`bebas`, `siplah_pmk58`, `barang_pkp_npwp`, `jasa_npwp`, `honor_21_5`, dll.), tombol `📅 Pakai Tgl [Bulan]`, cetak `📦 1 Paket` (Pesanan+BAST+A2) tanpa tab baru.';
        $lines[] = '6. **BKU, Pajak & ARKAS (`?tab=bku`)**: catat penerimaan dengan preset terpisah **BOSP Reguler (Tahap 1/2)** vs **BOS Kinerja (100%)**, impor BKU Excel ARKAS 4, ekspor Excel, setor pajak NTPN, verifikasi realisasi per Kode Rekening.';
        $lines[] = '7. **Tutup Kas, SPTJM & Cover (`?tab=laporan`)**: Berita Acara Kas K7C, SPTJM Kepala Sekolah, Cover Ordner F4/A4, dan Bundel Laporan Lengkap 1 klik (Cover+BKU+Pajak+K7C+SPTJM) terpisah per sumber dana.';
        $lines[] = '8. **Rekening & Pejabat (`?tab=setting`)**: profil rekening bank sekolah, tahun anggaran, pagu, Kepsek (NIK/HP), Bendahara (pilih dari Guru + NIK/HP), Operator, Komite.';
        $lines[] = '';
        $lines[] = '## 3. Ringkasan Keuangan Live (TA ' . $tahun . ')';
        $lines[] = '- **Total Pagu RKAS Tersimpan**: ' . bosp_rupiah((int)($rStats['anggaran'] ?? 0)) . ' (' . (int)($rStats['count'] ?? 0) . ' item; Realisasi RKAS: ' . bosp_rupiah((int)($rStats['realisasi'] ?? 0)) . '; Sisa RKAS: ' . bosp_rupiah((int)($rStats['sisa'] ?? 0)) . ')';
        $srcMap = $rStats['sources'] ?? [];
        if ($srcMap) {
            $pParts = [];
            foreach ($srcMap as $sk => $sv) $pParts[] = $sk . ': ' . bosp_rupiah((int)$sv);
            $lines[] = '- **Pagu RKAS per Sumber Dana**: ' . implode(' | ', $pParts);
        }
        $lines[] = '- **Ringkasan BKU (`' . $srcTxt . '`, s.d. ' . $blnTxt . ')**: Diterima ' . bosp_rupiah((int)($summary['terima_total'] ?? 0)) . ' (' . (int)($summary['jml_terima'] ?? 0) . 'x) | Belanja SPJ ' . bosp_rupiah((int)($summary['belanja_total'] ?? 0)) . ' (' . (int)($summary['jml_belanja'] ?? 0) . 'x) | **Saldo BKU: ' . bosp_rupiah((int)($summary['saldo_buku'] ?? 0)) . '** | Pajak total ' . bosp_rupiah((int)($summary['pajak_total'] ?? 0)) . ' (Belum setor: ' . bosp_rupiah((int)($summary['pajak_belum_setor'] ?? 0)) . ')';

        $byBulan = $rStats['by_bulan'] ?? [];
        if ($byBulan) {
            $mLines = [];
            foreach (array_merge([0], range(1, 12)) as $bm) {
                if (empty($byBulan[$bm]['count'])) continue;
                $inf = $byBulan[$bm];
                $mSrcs = [];
                foreach (($inf['sources'] ?? []) as $msk => $msi) {
                    $mSrcs[] = bosp_sumber_short_label((string)$msk) . ' ' . (int)($msi['count'] ?? 0) . ' item (' . bosp_rupiah((int)($msi['anggaran'] ?? 0)) . ')';
                }
                $mLines[] = '  - **' . bosp_rkas_bulan_label($bm) . '**: ' . (int)$inf['count'] . ' item, Pagu ' . bosp_rupiah((int)$inf['anggaran']) . ', Sisa ' . bosp_rupiah((int)$inf['sisa']) . ($mSrcs ? ' [' . implode('; ', $mSrcs) . ']' : '');
            }
            if ($mLines) {
                $lines[] = '- **Folder Penyimpanan RAPBS Terisi**:';
                foreach ($mLines as $ml) $lines[] = $ml;
            }
        }

        $lines[] = '';
        $lines[] = '## 4. Rincian Item Data Inti RAPBS (Aktif Sesuai Filter / Sisa Pagu)';
        $filteredRkas = array_values(array_filter($rList, function ($rk) use ($bulan, $sumber) {
            $bMatch = ($bulan <= 0) || ((int)($rk['bulan'] ?? 0) === $bulan);
            $sMatch = ($sumber === 'Semua') || (bosp_normalize_sumber_dana((string)($rk['sumber_dana'] ?? '')) === $sumber);
            return $bMatch && $sMatch;
        }));
        if (!$filteredRkas) $filteredRkas = $rList;
        if ($filteredRkas) {
            $cap = 100;
            foreach (array_slice($filteredRkas, 0, $cap) as $idx => $rk) {
                $ang = (int)($rk['anggaran'] ?? 0);
                $rel = (int)($rk['realisasi'] ?? 0);
                $sisa = max(0, $ang - $rel);
                $bTag = bosp_rkas_bulan_label((int)($rk['bulan'] ?? 0), true);
                $sTag = bosp_sumber_short_label((string)($rk['sumber_dana'] ?? 'BOSP Reguler'));
                $lines[] = ($idx + 1) . '. `[' . $bTag . ' · ' . $sTag . ']` `' . ($rk['kode_kegiatan'] ?: '-') . '` / `' . ($rk['kode_rekening'] ?: '-') . '` — ' . $rk['uraian'] . ' | Pagu ' . bosp_rupiah($ang) . ' | Sisa ' . bosp_rupiah($sisa) . ' (' . ($rk['status_spj'] ?? 'belum') . ')';
            }
            if (count($filteredRkas) > $cap) {
                $lines[] = '_(...dan ' . (count($filteredRkas) - $cap) . ' item lainnya di database)_';
            }
        } else {
            $lines[] = '_(Belum ada item RAPBS tersimpan untuk filter ini)_';
        }

        $lines[] = '';
        $lines[] = '## 5. Ringkasan SPJ, BKU, SI & Akun Bank Terkini';
        $lines[] = '- **Total Arsip SI TA ' . $tahun . '**: ' . count($siList) . ' dokumen | **List Akun Bank Tersimpan**: ' . count($rekList) . ' rekening/VA';
        if ($trxList) {
            $lines[] = '- **Transaksi Terakhir (maks. 12 terbaru pada periode filter)**:';
            foreach (array_slice(array_reverse($trxList), 0, 12) as $tx) {
                $pjk = (int)($tx['ppn'] ?? 0) + (int)($tx['pph_nilai'] ?? 0);
                $lines[] = '  - `' . ($tx['tanggal'] ?? '') . '` [' . strtoupper((string)($tx['jenis'] ?? 'belanja')) . ' · ' . ($tx['tahap'] ?? '') . '] `' . ($tx['no_bukti'] ?? '') . '` ' . ($tx['uraian'] ?? '') . ' — ' . bosp_rupiah((int)($tx['nominal_bruto'] ?? 0)) . ($pjk > 0 ? (' (Pajak ' . bosp_rupiah($pjk) . ', ' . ($tx['status_pajak'] ?? '') . ')') : '');
            }
        }
        $lines[] = '';
        $lines[] = '---';
        $lines[] = 'Pertanyaan / Tugas saya untuk Gemini AI:';
        $lines[] = '[Tulis pertanyaan atau pekerjaan BOSP/SPJ yang ingin dibantu di sini]';

        return implode("\n", $lines);
    }
}

if (!function_exists('bosp_is_siplah_trx')) {
    /**
     * Deteksi apakah transaksi berasal dari platform SIPLah (tidak menggunakan Kwitansi A2 sekolah).
     */
    function bosp_is_siplah_trx(array $row): bool
    {
        $cara = strtolower(trim((string)($row['cara_bayar'] ?? '')));
        if ($cara !== '' && (strpos($cara, 'siplah') !== false || preg_match('/(?:non-tunai\s*\/\s*va|^va$|\bva\b)/i', $cara))) {
            return true;
        }
        foreach (['penerima_nama', 'uraian', 'catatan'] as $fld) {
            $val = strtolower(trim((string)($row[$fld] ?? '')));
            if ($val !== '' && preg_match('/\bsiplah\b/i', $val)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('bosp_parse_bku_pdf')) {
    /**
     * Parser server-side fallback untuk PDF Buku Kas Umum (BKU) ARKAS 8 kolom.
     */
    function bosp_parse_bku_pdf(string $pdfBytes): array
    {
        $parsed = bosp_parse_pdf_to_pages($pdfBytes);
        if (empty($parsed['ok'])) {
            return ['ok' => false, 'error' => (string)($parsed['error'] ?? 'Gagal membaca PDF BKU.')];
        }
        return bosp_interpret_bku_pages($parsed['pages']);
    }
}

if (!function_exists('bosp_interpret_bku_pages')) {
    /**
     * Tafsirkan koordinat halaman PDF Buku Kas Umum (BKU) ARKAS (8 kolom) menjadi daftar transaksi & ringkasan kas.
     */
    function bosp_interpret_bku_pages(array $pages): array
    {
        $meta = [
            'tahun'                    => (int)date('Y'),
            'bulan'                    => 0,
            'npsn'                     => '',
            'nama_sekolah'             => '',
            'alamat'                   => '',
            'kabupaten'                => '',
            'provinsi'                 => '',
            'sumber_dana'              => 'BOSP Reguler',
            'sumber_raw'               => '',
            'kepsek_nama'              => '',
            'kepsek_nip'               => '',
            'bendahara_nama'           => '',
            'bendahara_nip'            => '',
            'tempat_tanggal'           => '',
            'total_pdf_penerimaan'     => 0,
            'total_pdf_pengeluaran'    => 0,
            'saldo_akhir_pdf'          => 0,
            'saldo_bank_pdf'           => 0,
            'saldo_tunai_pdf'          => 0,
            'has_closing_summary'      => false,
            'total_parsed_penerimaan'  => 0,
            'total_parsed_pengeluaran' => 0,
            'selisih_penerimaan'       => 0,
            'selisih_pengeluaran'      => 0,
            'pajak_pungut_total'       => 0,
            'pajak_setor_total'        => 0,
        ];

        $monthsMap = [
            'januari' => 1, 'februari' => 2, 'maret' => 3, 'april' => 4,
            'mei' => 5, 'juni' => 6, 'juli' => 7, 'agustus' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
        ];

        $maxCellX = 0.0;
        $totalTextRows = 0;
        $sawBkuMarker = false;
        foreach ($pages as $pg) {
            if (!is_array($pg)) continue;
            foreach ($pg as $r) {
                $totalTextRows++;
                $cells = is_array($r['cells'] ?? null) ? $r['cells'] : [];
                $rowParts = [];
                foreach ($cells as $c) {
                    $cx = (float)($c['x'] ?? 0);
                    if ($cx > $maxCellX) $maxCellX = $cx;
                    $t = trim((string)($c['t'] ?? ''));
                    if ($t !== '') $rowParts[] = $t;
                }
                $full = implode(' ', $rowParts);
                if (preg_match('/B\s*U\s*K\s*U\s+K\s*A\s*S\s+U\s*M\s*U\s*M|^BKU\b|\bTANGGAL\b.*\bURAIAN\b.*\bPENERIMAAN\b.*\bPENGELUARAN\b/i', $full)) {
                    $sawBkuMarker = true;
                }
            }
        }

        if ($totalTextRows === 0) {
            return [
                'ok'    => false,
                'meta'  => $meta,
                'rows'  => [],
                'error' => 'PDF BKU ini tidak mengandung teks yang bisa dibaca (kemungkinan hasil scan/gambar). Gunakan PDF BKU asli hasil ekspor ARKAS.',
            ];
        }

        $scaleHint = ($maxCellX > 855.0) ? ($maxCellX / 806.0) : 1.0;
        $layout = [
            'detected'        => false,
            'tgl_max'         => 79.0 * $scaleHint,
            'keg_max'         => 134.0 * $scaleHint,
            'rek_max'         => 190.0 * $scaleHint,
            'bukti_max'       => 240.0 * $scaleHint,
            'ura_max'         => 595.0 * $scaleHint,
            'penerimaan_max'  => 673.0 * $scaleHint,
            'pengeluaran_max' => 744.0 * $scaleHint,
        ];

        $applyBkuHeaderCols = function (array $colNumCenters, array $hdrLabels) use (&$layout): void {
            if (count($colNumCenters) >= 7 && isset($colNumCenters[1], $colNumCenters[2], $colNumCenters[3], $colNumCenters[4], $colNumCenters[6], $colNumCenters[7], $colNumCenters[8])) {
                $c1 = $colNumCenters[1];
                $c2 = $colNumCenters[2];
                $c3 = $colNumCenters[3];
                $c4 = $colNumCenters[4];
                $c6 = $colNumCenters[6];
                $c7 = $colNumCenters[7];
                $c8 = $colNumCenters[8];
                $layout['tgl_max']         = ($c1 + $c2) / 2.0;
                $layout['keg_max']         = ($c2 + $c3) / 2.0;
                $layout['rek_max']         = ($c3 + $c4) / 2.0;
                $layout['bukti_max']       = $c4 + max(18.0, ($c4 - $c3) * 0.42);
                $moneySpan                 = ($c7 - $c6) > 25.0 ? ($c7 - $c6) : 70.0;
                $layout['ura_max']         = $c6 - ($moneySpan * 0.56);
                $layout['penerimaan_max']  = ($c6 + $c7) / 2.0;
                $layout['pengeluaran_max'] = ($c7 + $c8) / 2.0;
                $layout['detected']        = true;
                return;
            }
            if (!empty($hdrLabels['tgl']) && !empty($hdrLabels['terima']) && !empty($hdrLabels['keluar']) && !empty($hdrLabels['saldo'])) {
                $xIn  = $hdrLabels['terima'];
                $xOut = $hdrLabels['keluar'];
                $xSal = $hdrLabels['saldo'];
                if (!empty($hdrLabels['keg']))   $layout['tgl_max']   = ($hdrLabels['tgl'] + $hdrLabels['keg']) / 2.0 + 4.0;
                if (!empty($hdrLabels['keg']) && !empty($hdrLabels['rek'])) $layout['keg_max'] = ($hdrLabels['keg'] + $hdrLabels['rek']) / 2.0 + 4.0;
                if (!empty($hdrLabels['rek']) && !empty($hdrLabels['bukti'])) $layout['rek_max'] = ($hdrLabels['rek'] + $hdrLabels['bukti']) / 2.0;
                if (!empty($hdrLabels['bukti'])) $layout['bukti_max'] = $hdrLabels['bukti'] + 38.0;
                $layout['ura_max']         = $xIn - 22.0;
                $layout['penerimaan_max']  = ($xIn + $xOut) / 2.0 + 14.0;
                $layout['pengeluaran_max'] = ($xOut + $xSal) / 2.0 + 12.0;
                $layout['detected']        = true;
            }
        };

        $getRowY = function (array $row, array $cells): ?float {
            if (isset($row['y']) && is_numeric($row['y']) && (float)$row['y'] > 0) {
                return (float)$row['y'];
            }
            foreach ($cells as $c) {
                if (isset($c['y']) && is_numeric($c['y']) && (float)$c['y'] > 0) {
                    return (float)$c['y'];
                }
            }
            return null;
        };

        $extractBkuCells = function (array $cells) use (&$layout): array {
            $tgl = '';
            $kdKeg = '';
            $kdRek = '';
            $noBukti = '';
            $ura = '';
            $inStr = '';
            $outStr = '';
            $saldoStr = '';
            $hasIn = false;
            $hasOut = false;
            $hasSaldo = false;

            foreach ($cells as $c) {
                $cx = (float)($c['x'] ?? 0);
                $ct = trim((string)($c['t'] ?? ''));
                if ($ct === '') continue;

                if ($cx < $layout['tgl_max']) {
                    if ($tgl === '' && preg_match('/^\d{2}[\/\-]\d{2}[\/\-]\d{4}$/', $ct)) {
                        $tgl = $ct;
                    } else {
                        $ura .= ($ura !== '' ? ' ' : '') . $ct;
                    }
                } elseif ($cx < $layout['keg_max']) {
                    if (preg_match('/^\d{2}(?:\.\s*\d{2}){0,3}\.?$/', $ct)) {
                        $seg = (string)preg_replace('/\s+/', '', rtrim($ct, '.'));
                        $kdKeg = $kdKeg !== '' ? ($kdKeg . '.' . $seg) : $seg;
                    } else {
                        $ura .= ($ura !== '' ? ' ' : '') . $ct;
                    }
                } elseif ($cx < $layout['rek_max']) {
                    if (preg_match('/^[45](?:\.\d+){1,5}\.?$/', $ct)) {
                        $kdRek = rtrim($ct, '.');
                    } elseif (preg_match('/^\d{2}(?:\.\d{2}){0,2}\.?$/', $ct)) {
                        $seg = (string)preg_replace('/\s+/', '', rtrim($ct, '.'));
                        $kdRek = $kdRek !== '' ? ($kdRek . '.' . $seg) : $seg;
                    } else {
                        $ura .= ($ura !== '' ? ' ' : '') . $ct;
                    }
                } elseif ($cx < $layout['bukti_max']) {
                    if ($noBukti === '' && preg_match('/^[A-Za-z0-9._\/-]{2,24}$/', $ct) && preg_match('/\d/', $ct)) {
                        $noBukti = $ct;
                    } elseif ($noBukti === '' && preg_match('/^[A-Z]{2,8}$/', $ct)) {
                        $noBukti = $ct;
                    } else {
                        $ura .= ($ura !== '' ? ' ' : '') . $ct;
                    }
                } elseif ($cx < $layout['ura_max']) {
                    if ($noBukti === '' && $cx < ($layout['bukti_max'] + 16.0) && preg_match('/^(?:B[A-Z]{1,3}|KK|KP|ST)[0-9A-Z\/_-]*$/i', $ct) && preg_match('/\d/', $ct)) {
                        $noBukti = $ct;
                    } else {
                        $ura .= ($ura !== '' ? ' ' : '') . $ct;
                    }
                } elseif ($cx < $layout['penerimaan_max']) {
                    $ctNum = (string)preg_replace('/^Rp\.?\s*/i', '', $ct);
                    if (preg_match('/^(?:\d{1,3}(?:[.,]\d{3})*(?:[.,]\d{1,2})?|\d+|-)$/', $ctNum)) {
                        $inStr = $ctNum;
                        $hasIn = true;
                    }
                } elseif ($cx < $layout['pengeluaran_max']) {
                    $ctNum = (string)preg_replace('/^Rp\.?\s*/i', '', $ct);
                    if (preg_match('/^(?:\d{1,3}(?:[.,]\d{3})*(?:[.,]\d{1,2})?|\d+|-)$/', $ctNum)) {
                        $outStr = $ctNum;
                        $hasOut = true;
                    }
                } else {
                    $ctNum = (string)preg_replace('/^Rp\.?\s*/i', '', $ct);
                    if (preg_match('/^(?:\d{1,3}(?:[.,]\d{3})*(?:[.,]\d{1,2})?|\d+|-)$/', $ctNum)) {
                        $saldoStr = $ctNum;
                        $hasSaldo = true;
                    }
                }
            }

            $ura = trim((string)preg_replace('/\s+/', ' ', $ura));
            return [
                'tgl'      => $tgl,
                'kdKeg'    => rtrim($kdKeg, '.'),
                'kdRek'    => rtrim($kdRek, '.'),
                'noBukti'  => $noBukti,
                'ura'      => $ura,
                'inStr'    => $inStr,
                'outStr'   => $outStr,
                'saldoStr' => $saldoStr,
                'hasIn'    => $hasIn,
                'hasOut'   => $hasOut,
                'hasSaldo' => $hasSaldo,
            ];
        };

        $isPureCont = function (array $ex): bool {
            return $ex['tgl'] === ''
                && $ex['kdKeg'] === ''
                && $ex['kdRek'] === ''
                && $ex['noBukti'] === ''
                && !$ex['hasIn']
                && !$ex['hasOut']
                && !$ex['hasSaldo']
                && $ex['ura'] !== '';
        };

        $detectHeaderLine = function (array $cells, string $full): array {
            if (preg_match('/^1\s+2\s+3\s+4\s+5\s+6\s+7\s+8$/', $full)) {
                $cols = [];
                foreach ($cells as $c) {
                    $t = trim((string)($c['t'] ?? ''));
                    if (preg_match('/^[1-8]$/', $t)) {
                        $cols[(int)$t] = (float)($c['x'] ?? 0);
                    }
                }
                if (count($cols) >= 7) {
                    return ['type' => 'colnum', 'cols' => $cols];
                }
            }
            $lblHits = [];
            foreach ($cells as $c) {
                $t = strtoupper(trim((string)($c['t'] ?? '')));
                $cx = (float)($c['x'] ?? 0);
                if ($t === 'TANGGAL') $lblHits['tgl'] = $cx;
                elseif ($t === 'KODE' && $cx < 140) $lblHits['keg'] = $cx;
                elseif ($t === 'KEGIATAN') $lblHits['keg'] = $cx;
                elseif ($t === 'REKENING' || $t === 'KODE REKENING') $lblHits['rek'] = $cx;
                elseif (preg_match('/^NO\.?\s*BUKTI$/', $t)) $lblHits['bukti'] = $cx;
                elseif ($t === 'URAIAN') $lblHits['ura'] = $cx;
                elseif ($t === 'PENERIMAAN') $lblHits['terima'] = $cx;
                elseif ($t === 'PENGELUARAN') $lblHits['keluar'] = $cx;
                elseif ($t === 'SALDO') $lblHits['saldo'] = $cx;
            }
            if ((isset($lblHits['tgl']) && (isset($lblHits['ura']) || isset($lblHits['terima'])))
                || (isset($lblHits['terima']) && isset($lblHits['keluar']) && isset($lblHits['saldo']))
                || preg_match('/^(?:KODE\s+KODE|KEGIATAN\s+REKENING)$/i', $full)
            ) {
                return ['type' => 'labels', 'labels' => $lblHits];
            }
            return ['type' => ''];
        };

        $parsedRows = [];
        $inTable = false;
        $inClosing = false;
        $hdrLabelsAcc = [];
        $lastPageIdx = count($pages) - 1;
        $signLabels = [];

        foreach ($pages as $pIdx => $rows) {
            if (!is_array($rows)) continue;
            $inTable = false;
            $curTx = null;
            $lastDataRowY = null;
            $pendingPreUra = [];
            $contAssignments = [];
            $rowCount = count($rows);

            $flushTx = function () use (&$curTx, &$parsedRows): void {
                if ($curTx !== null) {
                    $curTx['uraian'] = trim((string)preg_replace('/\s+/', ' ', $curTx['uraian']));
                    $parsedRows[] = $curTx;
                    $curTx = null;
                }
            };

            foreach ($rows as $rIdx => $r) {
                $cells = is_array($r['cells'] ?? null) ? $r['cells'] : [];
                $full = trim(implode(' ', array_map(function ($c) { return trim((string)($c['t'] ?? '')); }, $cells)));
                if ($full === '' || strpos($full, "\0") !== false) continue;
                $rowY = $getRowY($r, $cells);

                // Metadata Header BKU
                if (preg_match('/BULAN\s*[:.]\s*([A-Za-z]+)\s+TAHUN\s*[:.]\s*(\d{4})/i', $full, $mb)) {
                    $mKey = strtolower(trim($mb[1]));
                    if (isset($monthsMap[$mKey])) $meta['bulan'] = $monthsMap[$mKey];
                    $meta['tahun'] = (int)$mb[2];
                    continue;
                }
                if (preg_match('/^NPSN\s*[:.]\s*([0-9A-Za-z]+)/i', $full, $mn)) {
                    $meta['npsn'] = trim($mn[1]);
                    continue;
                }
                if (preg_match('/^Nama\s+Sekolah\s*[:.]\s*(.+)$/i', $full, $ms)) {
                    $meta['nama_sekolah'] = trim($ms[1]);
                    continue;
                }
                if (preg_match('/^Desa\/?Kecamatan\s*[:.]\s*(.+)$/i', $full, $ma)) {
                    $meta['alamat'] = trim($ma[1]);
                    continue;
                }
                if (preg_match('/^Kabupaten\s*\/?\s*Kota\s*[:.]\s*(.+)$/i', $full, $mk)) {
                    $meta['kabupaten'] = trim($mk[1]);
                    continue;
                }
                if (preg_match('/^Provinsi\s*[:.]\s*(.+)$/i', $full, $mp)) {
                    $meta['provinsi'] = trim($mp[1]);
                    continue;
                }
                if (preg_match('/^Sumber\s+Dana\s*[:.]\s*(.+)$/i', $full, $msd)) {
                    $rawSrc = trim($msd[1]);
                    $meta['sumber_raw'] = $rawSrc;
                    $meta['sumber_dana'] = bosp_normalize_sumber_dana($rawSrc);
                    continue;
                }
                if (preg_match('/^BKU\s+(Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\s+(\d{4})/i', $full, $mf)) {
                    if ($meta['bulan'] === 0 && isset($monthsMap[strtolower($mf[1])])) {
                        $meta['bulan'] = $monthsMap[strtolower($mf[1])];
                    }
                    $flushTx();
                    $lastDataRowY = null;
                    $pendingPreUra = [];
                    continue;
                }
                if (preg_match('/Halaman\s+\d+\s+dari\s+\d+/i', $full)) {
                    $flushTx();
                    $lastDataRowY = null;
                    $pendingPreUra = [];
                    continue;
                }

                // Blok Penutupan BKU & Tanda Tangan (biasanya halaman terakhir)
                if (preg_match('/Pada\s+hari\s+ini.*Buku\s+Kas\s+Umum/i', $full) || preg_match('/^Saldo\s+Buku\s+Kas\s+Umum\b/i', $full)) {
                    $flushTx();
                    $inTable = false;
                    $inClosing = true;
                    $meta['has_closing_summary'] = true;
                }
                if ($inClosing || $pIdx === $lastPageIdx) {
                    if (preg_match('/Saldo\s+Buku\s+Kas\s+Umum\s*[:.]\s*(?:Rp\.?\s*)?([0-9.,]+)/i', $full, $ms1)) {
                        $meta['saldo_akhir_pdf'] = bosp_parse_pdf_rupiah($ms1[1]);
                        $meta['has_closing_summary'] = true;
                        continue;
                    }
                    if (preg_match('/Saldo\s+Bank\s*[:.]\s*(?:Rp\.?\s*)?([0-9.,]+)/i', $full, $ms2)) {
                        $meta['saldo_bank_pdf'] = bosp_parse_pdf_rupiah($ms2[1]);
                        $meta['has_closing_summary'] = true;
                        continue;
                    }
                    if (preg_match('/Saldo\s+Kas\s+Tunai\s*[:.]\s*(?:Rp\.?\s*)?([0-9.,]+)/i', $full, $ms3)) {
                        $meta['saldo_tunai_pdf'] = bosp_parse_pdf_rupiah($ms3[1]);
                        $meta['has_closing_summary'] = true;
                        continue;
                    }
                    foreach ($cells as $c) {
                        $ct = trim((string)($c['t'] ?? ''));
                        $cx = (float)($c['x'] ?? 0);
                        $cy = (float)($c['y'] ?? $rowY ?? 0);
                        if (stripos($ct, 'Kepala Sekolah') !== false) $signLabels['kepsek'] = ['x' => $cx, 'y' => $cy];
                        elseif (preg_match('/^Bendahara\b/i', $ct)) $signLabels['bendahara'] = ['x' => $cx, 'y' => $cy];
                        if (preg_match('/,\s*\d{1,2}\s+(?:Januari|Februari|Maret|April|Mei|Juni|Juli|Agustus|September|Oktober|November|Desember)\s+\d{4}$/i', $ct)) {
                            $meta['tempat_tanggal'] = $ct;
                        }
                    }
                    if (!empty($signLabels)) {
                        foreach ($cells as $c) {
                            $ct = trim((string)($c['t'] ?? ''));
                            $cx = (float)($c['x'] ?? 0);
                            $cy = (float)($c['y'] ?? $rowY ?? 0);
                            if ($ct === '' || preg_match('/^(?:Menyetujui|Mengetahui|Kepala Sekolah|Bendahara,?|Halaman|BKU\s+)/i', $ct)) continue;
                            if ($meta['tempat_tanggal'] !== '' && $ct === $meta['tempat_tanggal']) continue;
                            $bestRole = '';
                            $bestDist = 9999.0;
                            foreach ($signLabels as $role => $pos) {
                                if ($cy < $pos['y'] - 2.0) {
                                    $dx = abs($cx - $pos['x']);
                                    if ($dx < 110.0 && $dx < $bestDist) {
                                        $bestDist = $dx;
                                        $bestRole = $role;
                                    }
                                }
                            }
                            if ($bestRole !== '') {
                                if (preg_match('/^NIP\.?\s*[:.]?\s*(.+)$/i', $ct, $mnip)) {
                                    if ($bestRole === 'kepsek') $meta['kepsek_nip'] = trim($mnip[1]);
                                    elseif ($bestRole === 'bendahara') $meta['bendahara_nip'] = trim($mnip[1]);
                                } else {
                                    if ($bestRole === 'kepsek' && $meta['kepsek_nama'] === '') $meta['kepsek_nama'] = $ct;
                                    elseif ($bestRole === 'bendahara' && $meta['bendahara_nama'] === '') $meta['bendahara_nama'] = $ct;
                                }
                            }
                        }
                    }
                    if ($inClosing) continue;
                }

                // Header kolom tabel 8 kolom
                $hdrChk = $detectHeaderLine($cells, $full);
                if ($hdrChk['type'] === 'labels') {
                    foreach ($hdrChk['labels'] as $lk => $lx) $hdrLabelsAcc[$lk] = $lx;
                    $applyBkuHeaderCols([], $hdrLabelsAcc);
                    $inTable = true;
                    $inClosing = false;
                    $sawBkuMarker = true;
                    $lastDataRowY = null;
                    $pendingPreUra = [];
                    continue;
                }
                if ($hdrChk['type'] === 'colnum') {
                    $applyBkuHeaderCols($hdrChk['cols'], $hdrLabelsAcc);
                    $inTable = true;
                    $inClosing = false;
                    $sawBkuMarker = true;
                    $lastDataRowY = null;
                    $pendingPreUra = [];
                    continue;
                }

                // Fallback: langsung masuk tabel jika baris dimulai tanggal DD-MM-YYYY
                if (!$inTable && preg_match('/^\d{2}[\/\-]\d{2}[\/\-]\d{4}\b/', $full)) {
                    $inTable = true;
                }
                if (!$inTable) continue;

                $ex = $extractBkuCells($cells);

                // Baris Total "Jumlah"
                if ($ex['tgl'] === '' && $ex['noBukti'] === '' && $ex['kdKeg'] === '' && $ex['kdRek'] === ''
                    && preg_match('/^(?:Jumlah|Total|Jumlah\s+Dipindahkan)(?:\s+Bulan)?$/i', $ex['ura'])
                ) {
                    $flushTx();
                    $lastDataRowY = null;
                    $pendingPreUra = [];
                    if (!preg_match('/Dipindahkan/i', $ex['ura'])) {
                        if ($ex['hasIn']) $meta['total_pdf_penerimaan'] = bosp_parse_pdf_rupiah($ex['inStr']);
                        if ($ex['hasOut']) $meta['total_pdf_pengeluaran'] = bosp_parse_pdf_rupiah($ex['outStr']);
                        if ($ex['hasSaldo']) $meta['saldo_akhir_pdf'] = bosp_parse_pdf_rupiah($ex['saldoStr']);
                        $inTable = false;
                    }
                    continue;
                }

                // Baris Uraian terbungkus (Y-gap lookahead untuk vertikal centered cells)
                if ($isPureCont($ex)) {
                    if (!isset($contAssignments[$rIdx])) {
                        $blockIndices = [$rIdx];
                        $blockYs = [$rowY];
                        $anchorIdx = null;
                        $anchorY = null;
                        $anchorHasUra = false;

                        for ($j = $rIdx + 1; $j < $rowCount && ($j - $rIdx) <= 7; $j++) {
                            $nRow = $rows[$j];
                            $nCells = is_array($nRow['cells'] ?? null) ? $nRow['cells'] : [];
                            $nFull = trim(implode(' ', array_map(function ($c) { return trim((string)($c['t'] ?? '')); }, $nCells)));
                            if ($nFull === '') continue;
                            if (preg_match('/Halaman\s+\d+\s+dari\s+\d+|^BKU\s+|Pada\s+hari\s+ini/i', $nFull)) break;
                            $nHdr = $detectHeaderLine($nCells, $nFull);
                            if ($nHdr['type'] !== '') break;
                            $nEx = $extractBkuCells($nCells);
                            if ($nEx['tgl'] === '' && $nEx['noBukti'] === '' && preg_match('/^(?:Jumlah|Total)\b/i', $nEx['ura'])) break;

                            if ($isPureCont($nEx)) {
                                $blockIndices[] = $j;
                                $blockYs[] = $getRowY($nRow, $nCells);
                                continue;
                            }
                            $hasAnchor = ($nEx['tgl'] !== '' || $nEx['noBukti'] !== '' || $nEx['hasIn'] || $nEx['hasOut'] || $nEx['hasSaldo']);
                            if ($hasAnchor) {
                                $anchorIdx = $j;
                                $anchorY = $getRowY($nRow, $nCells);
                                $anchorHasUra = ($nEx['ura'] !== '');
                            }
                            break;
                        }

                        $m = count($blockIndices);
                        $splitIdx = $m;
                        if ($anchorIdx !== null) {
                            if ($curTx === null) {
                                $splitIdx = !$anchorHasUra ? 0 : $m;
                            } else {
                                $allHaveY = ($lastDataRowY !== null && $anchorY !== null);
                                foreach ($blockYs as $by) {
                                    if ($by === null) {
                                        $allHaveY = false;
                                        break;
                                    }
                                }
                                if ($allHaveY) {
                                    $ysSeq = array_merge([$lastDataRowY], $blockYs, [$anchorY]);
                                    $gaps = [];
                                    for ($g = 0; $g < $m + 1; $g++) $gaps[$g] = $ysSeq[$g] - $ysSeq[$g + 1];
                                    $maxGap = -99999.0;
                                    $bestGapIdx = $m;
                                    for ($g = 0; $g < $m + 1; $g++) {
                                        if ($gaps[$g] > $maxGap) {
                                            $maxGap = $gaps[$g];
                                            $bestGapIdx = $g;
                                        }
                                    }
                                    if (!$anchorHasUra) {
                                        $splitIdx = ($bestGapIdx < $m) ? $bestGapIdx : 0;
                                    } elseif ($bestGapIdx < $m && $gaps[$m] > 0 && $gaps[$m] <= 12.8 && $maxGap > ($gaps[$m] + 1.0)) {
                                        $allPreCompact = true;
                                        for ($g = $bestGapIdx + 1; $g < $m + 1; $g++) {
                                            if ($gaps[$g] <= 0 || $gaps[$g] > 12.8) {
                                                $allPreCompact = false;
                                                break;
                                            }
                                        }
                                        if ($allPreCompact) $splitIdx = $bestGapIdx;
                                    }
                                } elseif (!$anchorHasUra) {
                                    $splitIdx = 0;
                                }
                            }
                        }
                        for ($k = 0; $k < $m; $k++) {
                            $contAssignments[$blockIndices[$k]] = ($k >= $splitIdx) ? 'pre' : 'append';
                        }
                    }

                    if (($contAssignments[$rIdx] ?? 'append') === 'pre') {
                        $pendingPreUra[] = $ex['ura'];
                    } elseif ($curTx !== null) {
                        $curTx['uraian'] .= ' ' . $ex['ura'];
                    }
                    if ($rowY !== null) $lastDataRowY = $rowY;
                    continue;
                }

                if (!empty($pendingPreUra)) {
                    $preTxt = trim(implode(' ', $pendingPreUra));
                    $ex['ura'] = trim($preTxt . ($ex['ura'] !== '' ? ' ' . $ex['ura'] : ''));
                    $pendingPreUra = [];
                }
                if ($rowY !== null) $lastDataRowY = $rowY;

                // Hanya anggap baris transaksi valid bila memiliki tanggal atau angka penerimaan/pengeluaran/saldo
                $hasTxSignal = ($ex['tgl'] !== '' || $ex['hasIn'] || $ex['hasOut']);
                if (!$hasTxSignal) continue;

                $flushTx();

                $tglIso = date('Y-m-d');
                if (preg_match('/^(\d{2})[\/\-](\d{2})[\/\-](\d{4})$/', $ex['tgl'], $md)) {
                    $tglIso = $md[3] . '-' . $md[2] . '-' . $md[1];
                    if ($meta['bulan'] === 0) $meta['bulan'] = (int)$md[2];
                    $meta['tahun'] = (int)$md[3];
                }

                $nomIn  = $ex['hasIn'] ? bosp_parse_pdf_rupiah($ex['inStr']) : 0;
                $nomOut = $ex['hasOut'] ? bosp_parse_pdf_rupiah($ex['outStr']) : 0;
                $nomSal = $ex['hasSaldo'] ? bosp_parse_pdf_rupiah($ex['saldoStr']) : 0;

                $curTx = [
                    'tanggal'        => $tglIso,
                    'tanggal_raw'    => $ex['tgl'],
                    'kode_kegiatan'  => $ex['kdKeg'],
                    'kode_rekening'  => $ex['kdRek'],
                    'no_bukti'       => $ex['noBukti'],
                    'uraian'         => $ex['ura'],
                    'penerimaan'     => $nomIn,
                    'pengeluaran'    => $nomOut,
                    'saldo'          => $nomSal,
                    'kategori'       => 'zero',
                    'jenis_trx'      => '',
                    'nominal'        => 0,
                    'is_siplah'      => false,
                    'include_default'=> false,
                    'ppn'            => 0,
                    'pph_jenis'      => '',
                    'pph_nilai'      => 0,
                    'status_pajak'   => 'none',
                    'ket_pajak'      => '',
                ];
            }
            $flushTx();
        }

        if (!$sawBkuMarker && empty($parsedRows)) {
            return [
                'ok'    => false,
                'meta'  => $meta,
                'rows'  => [],
                'error' => 'File PDF ini tidak terbaca sebagai Buku Kas Umum (BKU) ARKAS. Untuk RAPBS/RKAS gunakan tab 📋 Data Inti RAPBS.',
            ];
        }

        // Klasifikasi kategori BKU + hitung total rekonsiliasi + pasangkan baris PPN/PPh ke belanja
        $sumIn = 0;
        $sumOut = 0;
        $pajakPungutRows = [];
        $pajakSetorRows = [];
        $belanjaIndices = [];

        foreach ($parsedRows as $idx => &$pr) {
            $u = trim((string)$pr['uraian']);
            $uLow = strtolower($u);
            $in = (int)$pr['penerimaan'];
            $out = (int)$pr['pengeluaran'];
            $sumIn += $in;
            $sumOut += $out;

            if ($in === 0 && $out === 0) {
                $pr['kategori'] = 'zero';
                $pr['include_default'] = false;
                continue;
            }

            if (preg_match('/^Saldo\s+(?:Bank|Kas\s+Tunai|Tunai|Awal)\b/i', $u)) {
                $pr['kategori'] = 'saldo_awal';
                $pr['include_default'] = false;
                continue;
            }

            if (preg_match('/^(?:Tarik\s+Tunai|Setor\s+Tunai|Pergeseran\s+Uang|Pemindahan\s+Dana|Mutasi\s+Kas)\b/i', $u)) {
                $pr['kategori'] = 'mutasi_kas';
                $pr['include_default'] = false;
                continue;
            }

            if (preg_match('/^Pajak\s+Bunga\b/i', $u)) {
                $pr['kategori'] = 'bunga_pajak';
                $pr['include_default'] = false;
                continue;
            }

            if (preg_match('/^Bunga\s+Bank\b|^Jasa\s+Giro\b/i', $u)) {
                $pr['kategori'] = 'bunga_bank';
                $pr['include_default'] = false;
                continue;
            }

            if ($in > 0 && $out === 0 && preg_match('/^(?:Terima|Pungut|Pemungutan)\s+(?:Pajak\s+)?(PPN|PPh[^\s,]*|Pajak\s+Daerah|PBJT|Pajak)\b/i', $u, $mp)) {
                $pr['kategori'] = 'pajak_pungut';
                $pr['nominal'] = $in;
                $pr['include_default'] = false;
                $meta['pajak_pungut_total'] += $in;
                $pajakPungutRows[] = ['idx' => $idx, 'label' => strtoupper($mp[1]), 'nom' => $in, 'uraian' => $u, 'tanggal' => $pr['tanggal'], 'no_bukti' => $pr['no_bukti']];
                continue;
            }

            if ($out > 0 && $in === 0 && preg_match('/^(?:Setor|Penyetoran|Bayar)\s+(?:Pajak\s+)?(PPN|PPh[^\s,]*|Pajak\s+Daerah|PBJT|Pajak)\b/i', $u, $ms)) {
                $pr['kategori'] = 'pajak_setor';
                $pr['nominal'] = $out;
                $pr['include_default'] = false;
                $meta['pajak_setor_total'] += $out;
                $pajakSetorRows[] = ['idx' => $idx, 'label' => strtoupper($ms[1]), 'nom' => $out, 'uraian' => $u, 'tanggal' => $pr['tanggal'], 'no_bukti' => $pr['no_bukti']];
                continue;
            }

            if ($in > 0 && $out === 0) {
                $pr['kategori'] = 'terima';
                $pr['jenis_trx'] = 'terima';
                $pr['nominal'] = $in;
                $pr['include_default'] = true;
            } elseif ($out > 0) {
                $pr['kategori'] = 'belanja';
                $pr['jenis_trx'] = 'belanja';
                $pr['nominal'] = $out;
                $pr['is_siplah'] = bosp_is_siplah_trx(['cara_bayar' => '', 'uraian' => $u, 'penerima_nama' => '', 'catatan' => '']);
                $pr['include_default'] = true;
                $belanjaIndices[] = $idx;
            }
        }
        unset($pr);

        // Pasangkan pajak pungut & setor ke baris belanja berdasarkan no_bukti yang mirip atau tanggal yang sama
        $attachTaxToRow = function (array $tax, bool $isSetor) use (&$parsedRows, $belanjaIndices): void {
            $tUra = strtolower((string)$tax['uraian']);
            $tBuk = strtolower((string)$tax['no_bukti']);
            $bestIdx = null;
            foreach ($belanjaIndices as $bIdx) {
                $bBuk = strtolower((string)$parsedRows[$bIdx]['no_bukti']);
                if ($bBuk !== '' && (strpos($tUra, $bBuk) !== false || ($tBuk !== '' && strpos($tBuk, $bBuk) !== false))) {
                    $bestIdx = $bIdx;
                    break;
                }
            }
            if ($bestIdx === null) {
                $sameDate = [];
                foreach ($belanjaIndices as $bIdx) {
                    if ($parsedRows[$bIdx]['tanggal'] === $tax['tanggal']) {
                        $sameDate[] = $bIdx;
                    }
                }
                if (count($sameDate) === 1) {
                    $bestIdx = $sameDate[0];
                }
            }
            if ($bestIdx !== null) {
                $isPpn = (strpos($tUra, 'ppn') !== false);
                if (!$isSetor) {
                    if ($isPpn) {
                        $parsedRows[$bestIdx]['ppn'] += (int)$tax['nom'];
                    } else {
                        $parsedRows[$bestIdx]['pph_nilai'] += (int)$tax['nom'];
                        if ($parsedRows[$bestIdx]['pph_jenis'] === '') {
                            if (preg_match('/(PPh\s*(?:Ps\.?|Pasal)?\s*\d+|Pajak\s+Daerah|PBJT)/i', $tax['uraian'], $mpj)) {
                                $parsedRows[$bestIdx]['pph_jenis'] = trim($mpj[1]);
                            } else {
                                $parsedRows[$bestIdx]['pph_jenis'] = 'PPh';
                            }
                        }
                    }
                    if ($parsedRows[$bestIdx]['status_pajak'] === 'none') {
                        $parsedRows[$bestIdx]['status_pajak'] = 'belum_setor';
                    }
                } else {
                    $parsedRows[$bestIdx]['status_pajak'] = 'sudah_setor';
                    if ($parsedRows[$bestIdx]['ppn'] === 0 && $parsedRows[$bestIdx]['pph_nilai'] === 0) {
                        if ($isPpn) $parsedRows[$bestIdx]['ppn'] = (int)$tax['nom'];
                        else {
                            $parsedRows[$bestIdx]['pph_nilai'] = (int)$tax['nom'];
                            if ($parsedRows[$bestIdx]['pph_jenis'] === '') $parsedRows[$bestIdx]['pph_jenis'] = 'PPh';
                        }
                    }
                }
            }
        };
        foreach ($pajakPungutRows as $tp) $attachTaxToRow($tp, false);
        foreach ($pajakSetorRows as $ts) $attachTaxToRow($ts, true);

        $meta['total_parsed_penerimaan']  = $sumIn;
        $meta['total_parsed_pengeluaran'] = $sumOut;
        $meta['selisih_penerimaan']       = $meta['total_pdf_penerimaan'] > 0 ? ($meta['total_pdf_penerimaan'] - $sumIn) : 0;
        $meta['selisih_pengeluaran']      = $meta['total_pdf_pengeluaran'] > 0 ? ($meta['total_pdf_pengeluaran'] - $sumOut) : 0;

        $errMsg = '';
        if (empty($parsedRows)) {
            $errMsg = 'Tidak ditemukan baris transaksi BKU pada PDF ini.';
        }

        return [
            'ok'    => !empty($parsedRows),
            'meta'  => $meta,
            'rows'  => $parsedRows,
            'error' => $errMsg,
        ];
    }
}
