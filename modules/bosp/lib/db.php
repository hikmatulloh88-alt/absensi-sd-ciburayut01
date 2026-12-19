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
        if (strcasecmp($f, 'Lainnya') === 0) {
            return "{$col} NOT IN ('BOSP Reguler','BOS Reguler','Tahap 1','Tahap 2','BOSP Kinerja','BOS Kinerja','BOSKIN','SiLPA')";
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
        if (strcasecmp($f, 'Lainnya') === 0) {
            return "(LOWER($col) NOT LIKE '%reguler%' AND LOWER($col) NOT LIKE '%kinerja%' AND LOWER($col) NOT LIKE '%boskin%' AND LOWER($col) NOT LIKE '%silpa%' AND $col NOT IN ('BOSP Reguler','BOS Reguler','Tahap 1','Tahap 2',''))";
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

        $sig = 'bosp_remake_v3_' . (int)@filemtime(__FILE__) . '_' . (int)@filesize(__FILE__);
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
            "CREATE TABLE IF NOT EXISTS bosp_stok_opname (
                id_opname BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                tahun INT UNSIGNED NOT NULL DEFAULT 2026,
                bulan TINYINT UNSIGNED NOT NULL DEFAULT 12,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
                tanggal DATE NOT NULL,
                nomor_ba VARCHAR(120) NOT NULL DEFAULT '',
                petugas_nama VARCHAR(160) NOT NULL DEFAULT '',
                catatan TEXT NULL,
                items_json LONGTEXT NOT NULL,
                created_by INT UNSIGNED NULL DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bosp_opn_period (school_id, tahun, tanggal)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_honor_bayar (
                id_honor BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                tahun INT UNSIGNED NOT NULL DEFAULT 2026,
                bulan TINYINT UNSIGNED NOT NULL DEFAULT 1,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
                tanggal_bayar DATE NOT NULL,
                no_daftar VARCHAR(100) NOT NULL DEFAULT '',
                id_pembina INT UNSIGNED NOT NULL DEFAULT 0,
                nama_pembina VARCHAR(160) NOT NULL,
                nama_ekskul VARCHAR(120) NOT NULL,
                jumlah_satuan DECIMAL(8,2) NOT NULL DEFAULT 1,
                tarif_satuan BIGINT UNSIGNED NOT NULL DEFAULT 0,
                jumlah_kotor BIGINT UNSIGNED NOT NULL DEFAULT 0,
                pph_jenis VARCHAR(30) NOT NULL DEFAULT '',
                potongan_pajak BIGINT UNSIGNED NOT NULL DEFAULT 0,
                jumlah_bersih BIGINT UNSIGNED NOT NULL DEFAULT 0,
                hadir_dates_json TEXT NULL,
                id_trx BIGINT UNSIGNED NULL DEFAULT NULL,
                catatan VARCHAR(255) NOT NULL DEFAULT '',
                created_by INT UNSIGNED NULL DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bosp_hby_period (school_id, tahun, bulan),
                KEY idx_bosp_hby_pembina (school_id, id_pembina)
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
            ['bosp_stok_opname', 'sumber_dana', "ALTER TABLE bosp_stok_opname ADD COLUMN sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler' AFTER bulan"],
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

