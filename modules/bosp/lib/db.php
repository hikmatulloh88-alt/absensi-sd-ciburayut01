<?php
declare(strict_types=1);

/**
 * Core Database BOSP v2 (SICIBU — SDN Ciburayut 01).
 * 4 Tabel Inti:
 *  1. bosp_upload_pdf : Riwayat upload file PDF RAPBS & BKU ARKAS
 *  2. bosp_rapbs      : Data RAPBS per Sumber Dana (BOSP Reguler, BOSKIN, SiLPA, BOSDA, Lainnya)
 *  3. bosp_penerima   : Data Rekening Penerima (terhubung langsung ke tabel `guru` via id_guru + Toko/VA SIPLah)
 *  4. bosp_bku        : Data Buku Kas Umum (Penerimaan & Pengeluaran per Sumber Dana + id_penerima)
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
            @session_start();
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
            @session_start();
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

if (!function_exists('bosp_bulan_nama')) {
    function bosp_bulan_nama(int $m): string
    {
        $bulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        return $bulan[$m] ?? 'Tahunan';
    }
}

if (!function_exists('bosp_rkas_bulan_label')) {
    function bosp_rkas_bulan_label(int $bulan, bool $short = false): string
    {
        if ($bulan < 1 || $bulan > 12) {
            return $short ? 'Thn' : 'Tahunan';
        }
        $full = bosp_bulan_nama($bulan);
        return $short ? mb_substr($full, 0, 3) : $full;
    }
}

if (!function_exists('bosp_sumber_options')) {
    function bosp_sumber_options(): array
    {
        return [
            'BOSP Reguler' => 'BOSP Reguler',
            'BOSP Kinerja' => 'BOSKIN (BOSP Kinerja)',
            'SiLPA'        => 'SiLPA',
            'BOSP Daerah'  => 'BOSDA (Daerah)',
            'Lainnya'      => 'Sumber Lainnya',
        ];
    }
}

if (!function_exists('bosp_normalize_sumber_dana')) {
    function bosp_normalize_sumber_dana(string $raw): string
    {
        $t = trim($raw);
        if ($t === '') return 'BOSP Reguler';
        $low = strtolower($t);
        if (strpos($low, 'kinerja') !== false || strpos($low, 'boskin') !== false) return 'BOSP Kinerja';
        if (strpos($low, 'reguler') !== false || $low === 'bosp' || $low === 'bos') return 'BOSP Reguler';
        if (strpos($low, 'silpa') !== false) return 'SiLPA';
        if (strpos($low, 'daerah') !== false || strpos($low, 'bosda') !== false) return 'BOSP Daerah';
        if (strpos($low, 'afirmasi') !== false) return 'BOSP Afirmasi';
        if ($low === 'lainnya') return 'Lainnya';
        return $t;
    }
}

if (!function_exists('bosp_sumber_short_label')) {
    function bosp_sumber_short_label(string $sumber): string
    {
        $n = bosp_normalize_sumber_dana($sumber);
        $map = [
            'BOSP Reguler'  => 'BOSP Reguler',
            'BOSP Kinerja'  => 'BOSKIN',
            'SiLPA'         => 'SiLPA',
            'BOSP Daerah'   => 'BOSDA',
            'BOSP Afirmasi' => 'Afirmasi',
            'Lainnya'       => 'Lainnya',
        ];
        return $map[$n] ?? $n;
    }
}

if (!function_exists('bosp_sumber_badge_class')) {
    function bosp_sumber_badge_class(string $sumber): string
    {
        $n = bosp_normalize_sumber_dana($sumber);
        if ($n === 'BOSP Kinerja') return 'warn';
        if ($n === 'BOSP Reguler') return 'info';
        if ($n === 'SiLPA') return 'muted';
        return 'ok';
    }
}

if (!function_exists('bosp_sumber_sql_clause')) {
    function bosp_sumber_sql_clause(mysqli $db, string $col, string $sumber): string
    {
        $t = trim($sumber);
        if ($t === '' || strcasecmp($t, 'Semua') === 0) return '1=1';
        if (strcasecmp($t, 'Lainnya') === 0) {
            return "$col NOT IN ('BOSP Reguler', 'BOSP Kinerja', 'SiLPA', 'BOSP Daerah', '')";
        }
        $norm = bosp_normalize_sumber_dana($t);
        if ($norm === 'BOSP Reguler') {
            return "($col IN ('BOSP Reguler', 'Tahap 1', 'Tahap 2', '') OR $col LIKE '%Reguler%')";
        }
        if ($norm === 'BOSP Kinerja') {
            return "($col = 'BOSP Kinerja' OR $col LIKE '%Kinerja%' OR $col LIKE '%BOSKIN%')";
        }
        if ($norm === 'SiLPA') {
            return "($col = 'SiLPA' OR $col LIKE '%SiLPA%')";
        }
        if ($norm === 'BOSP Daerah') {
            return "($col = 'BOSP Daerah' OR $col LIKE '%Daerah%' OR $col LIKE '%BOSDA%')";
        }
        $esc = mysqli_real_escape_string($db, $norm);
        return "$col = '$esc'";
    }
}

if (!function_exists('bosp_is_siplah_trx')) {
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

if (!function_exists('bosp_parse_id_csv')) {
    function bosp_parse_id_csv(string $csv): array
    {
        $out = [];
        foreach (explode(',', $csv) as $p) {
            $v = max(0, (int)trim($p));
            if ($v > 0) $out[$v] = $v;
        }
        return array_values($out);
    }
}

if (!function_exists('bosp_person_match_keys')) {
    function bosp_person_match_keys(string $name): array
    {
        $raw = strtolower(trim($name));
        if ($raw === '') return [];
        $raw = str_replace('0', 'o', $raw);
        $full = preg_replace('/[^a-z0-9]/', '', $raw) ?? '';
        $beforeComma = explode(',', $raw)[0] ?? $raw;
        $noPrefix = preg_replace('/^\s*(drs|dra|ir|prof|hj|h|kh)\.?\s+/i', '', $beforeComma) ?? $beforeComma;
        $noDeg = preg_replace('/\b(spdi|spd|mpdi|mpd|sag|mag|skom|mkom|ssos|amd|gr|sd|se|mm|msi)\b/i', '', $noPrefix) ?? $noPrefix;
        $base = preg_replace('/[^a-z0-9]/', '', $noDeg) ?? '';
        $collapsed = $base !== '' ? (preg_replace('/(.)\1+/', '$1', $base) ?? $base) : '';
        $keys = [];
        foreach ([$full, $base, $collapsed] as $k) {
            if ($k !== '' && strlen($k) >= 3) $keys[$k] = true;
        }
        return array_keys($keys);
    }
}

if (!function_exists('bosp_ensure_schema')) {
    function bosp_ensure_schema(mysqli $db): void
    {
        // Cek apakah tabel v2 bosp_rapbs sudah ada; jika belum ada, bersihkan tabel v1 lama sekali saja
        try {
            $qNew = @mysqli_query($db, "SHOW TABLES LIKE 'bosp_rapbs'");
            $hasV2 = ($qNew && mysqli_num_rows($qNew) > 0);
            if (!$hasV2) {
                $oldTables = [
                    'bosp_si', 'bosp_stok_opname', 'bosp_honor_bayar',
                    'bosp_transaksi', 'bosp_rkas', 'bosp_rekanan', 'bosp_setting',
                ];
                foreach ($oldTables as $oldT) {
                    @mysqli_query($db, "DROP TABLE IF EXISTS `$oldT`");
                }
            }
        } catch (Throwable $ignored) {}

        $ddl = [
            "CREATE TABLE IF NOT EXISTS bosp_upload_pdf (
                id_upload INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                jenis_dokumen ENUM('RAPBS', 'BKU') NOT NULL,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
                tahun SMALLINT UNSIGNED NOT NULL,
                bulan TINYINT UNSIGNED NOT NULL DEFAULT 0,
                nama_file VARCHAR(255) NOT NULL,
                file_tersimpan VARCHAR(255) NOT NULL DEFAULT '',
                ukuran_file INT UNSIGNED NOT NULL DEFAULT 0,
                file_hash CHAR(64) NOT NULL DEFAULT '',
                jumlah_baris INT UNSIGNED NOT NULL DEFAULT 0,
                total_nominal BIGINT NOT NULL DEFAULT 0,
                keterangan VARCHAR(255) NOT NULL DEFAULT '',
                uploaded_by INT UNSIGNED NULL DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_bosp_up_school (school_id, tahun, jenis_dokumen),
                KEY idx_bosp_up_sumber (school_id, sumber_dana)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_rapbs (
                id_rapbs INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                id_upload INT UNSIGNED NULL DEFAULT NULL,
                tahun SMALLINT UNSIGNED NOT NULL,
                bulan TINYINT UNSIGNED NOT NULL DEFAULT 0,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
                no_urut INT UNSIGNED NOT NULL DEFAULT 0,
                kode_kegiatan VARCHAR(50) NOT NULL DEFAULT '',
                nama_kegiatan VARCHAR(255) NOT NULL DEFAULT '',
                kode_rekening VARCHAR(50) NOT NULL DEFAULT '',
                nama_rekening VARCHAR(255) NOT NULL DEFAULT '',
                kode_item VARCHAR(20) NOT NULL DEFAULT '',
                uraian VARCHAR(255) NOT NULL,
                volume DECIMAL(12,2) NOT NULL DEFAULT 1.00,
                satuan VARCHAR(40) NOT NULL DEFAULT '',
                harga_satuan BIGINT NOT NULL DEFAULT 0,
                jenis_belanja VARCHAR(40) NOT NULL DEFAULT 'Belanja Operasi',
                anggaran BIGINT NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bosp_rapbs_filter (school_id, tahun, sumber_dana, bulan),
                KEY idx_bosp_rapbs_upload (id_upload),
                KEY idx_bosp_rapbs_rek (school_id, tahun, kode_rekening)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_penerima (
                id_penerima INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                id_guru INT UNSIGNED NULL DEFAULT NULL,
                kategori ENUM('guru', 'toko', 'jasa', 'lainnya') NOT NULL DEFAULT 'guru',
                nama_penerima VARCHAR(160) NOT NULL,
                nip VARCHAR(50) NOT NULL DEFAULT '',
                jabatan VARCHAR(100) NOT NULL DEFAULT '',
                jenis_rekening ENUM('Rekening Bank', 'VA SIPLah') NOT NULL DEFAULT 'Rekening Bank',
                nama_bank VARCHAR(100) NOT NULL DEFAULT 'Bank BJB',
                no_rekening VARCHAR(60) NOT NULL DEFAULT '',
                atas_nama VARCHAR(160) NOT NULL DEFAULT '',
                npwp VARCHAR(40) NOT NULL DEFAULT '',
                no_hp VARCHAR(40) NOT NULL DEFAULT '',
                alamat VARCHAR(255) NOT NULL DEFAULT '',
                aktif TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bosp_pen_school_kat (school_id, kategori, aktif),
                KEY idx_bosp_pen_guru (school_id, id_guru),
                KEY idx_bosp_pen_rek (school_id, no_rekening)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_bku (
                id_bku INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                id_upload INT UNSIGNED NULL DEFAULT NULL,
                id_rapbs INT UNSIGNED NULL DEFAULT NULL,
                id_penerima INT UNSIGNED NULL DEFAULT NULL,
                tahun SMALLINT UNSIGNED NOT NULL,
                bulan TINYINT UNSIGNED NOT NULL DEFAULT 1,
                tanggal DATE NOT NULL,
                sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
                no_bukti VARCHAR(80) NOT NULL DEFAULT '',
                kode_kegiatan VARCHAR(60) NOT NULL DEFAULT '',
                kode_rekening VARCHAR(60) NOT NULL DEFAULT '',
                jenis_mutasi ENUM('masuk', 'keluar', 'pajak_pungut', 'pajak_setor') NOT NULL DEFAULT 'keluar',
                uraian VARCHAR(255) NOT NULL,
                penerimaan BIGINT NOT NULL DEFAULT 0,
                pengeluaran BIGINT NOT NULL DEFAULT 0,
                saldo_pdf BIGINT NOT NULL DEFAULT 0,
                penerima_nama VARCHAR(160) NOT NULL DEFAULT '',
                cara_bayar VARCHAR(40) NOT NULL DEFAULT 'Non-Tunai',
                ppn BIGINT NOT NULL DEFAULT 0,
                pph_jenis VARCHAR(30) NOT NULL DEFAULT '',
                pph_nilai BIGINT NOT NULL DEFAULT 0,
                catatan VARCHAR(255) NOT NULL DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bosp_bku_filter (school_id, tahun, sumber_dana, bulan, tanggal),
                KEY idx_bosp_bku_upload (id_upload),
                KEY idx_bosp_bku_penerima (id_penerima),
                KEY idx_bosp_bku_bukti (school_id, tahun, no_bukti)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];

        foreach ($ddl as $sql) {
            try {
                @mysqli_query($db, $sql);
            } catch (Throwable $e) {
                error_log('[bosp_ensure_schema] ' . $e->getMessage());
            }
        }
    }
}

if (!function_exists('bosp_sikasi_preset_accounts')) {
    function bosp_sikasi_preset_accounts(): array
    {
        return [
            ['guru', 'Ading Mulyadi, M.Pd', 'Rekening Bank', 'Bank BJB', '0149890165100', 'Ading Mulyadi', '', '08157127267'],
            ['guru', 'ALIF ABDUL MALIK', 'Rekening Bank', 'Bank BJB', '0119638798100', 'ALIF ABDUL MALIK', 'KP. Cijambu, RT 002 RW 002 Desa Cisalada, Kec. Cigombong', '085716005546'],
            ['guru', 'Dewi Susanti', 'Rekening Bank', 'Bank BJB', '0144775686102', 'Dewi Susanti', 'Kp. Kopeng Rt. 3/5 Desa Cipelang Kec. Cijeruk Kab. Bogor', '08557075704'],
            ['guru', 'Dwi Retnosari', 'Rekening Bank', 'Bank BJB', '0122956504100', 'Dwi Retnosari', 'Kp. Padurenan Rt. 6/4 Desa Ciburayut Kec. Cigombong Kab. Bogor', '083811307030'],
            ['guru', 'HIKMATULLOH', 'Rekening Bank', 'Bank BJB', '0114736651100', 'HIKMATULAH', 'Kp. Ciletuh Girang RT 01 / 04 Desa Wates Jaya Kec. Cigombong Kabupaten Bogor', '085703455889'],
            ['guru', 'Ina Apriliani', 'Rekening Bank', 'Bank BJB', '0146619495100', 'Ina Apriliani', 'Kp. Ciburayut RT 02/06 Desa Ciburayut Kec. Cigombong', ''],
            ['guru', 'Irfan Nurisman', 'Rekening Bank', 'Bank BJB', '0026360781100', 'Irfan Nurisman', 'Kp. Cijambu RT 01 RW 01 Desa Cisalada Kec. Cigombong Kab. Bogor', '085885498746'],
            ['guru', 'MUHAMAD JUNDAN', 'Rekening Bank', 'Bank BJB', '0083832797100', 'MUHAMAD JUNDAN', 'KP. Ciburayut RT 02 RW 06 Desa Ciburayut Kec. Cigombong', '083847467795'],
            ['guru', 'MUHAMMAD HAMID ABDUL MAJID', 'Rekening Bank', 'Bank BJB', '0148184331100', 'MUHAMMAD HAMID ABDUL MAJID', 'Kp. Cilengsir RT 01 / 01 Desa Cisalada Kec. Cigombong', '085892285551'],
            ['guru', 'NURUL HIDAYAH', 'Rekening Bank', 'Bank BJB', '0163712369100', 'NURUL HIDAYAH', 'KP CIBURAYUT RT/RW 002/006', '0895321801728'],
            ['guru', 'PITRIAH', 'Rekening Bank', 'Bank BJB', '0163875391100', 'PITRIAH', 'KP CITIIS RT/RW 003/005', '0895321801728'],
            ['guru', 'Rico Tri Wahono', 'Rekening Bank', 'Bank BJB', '0150426936100', 'Rico Tri Wahono', 'Kp. Padurenan Rt. 6/4 Desa Ciburayut', '081316064984'],
            ['guru', 'SAHRUL HAMDAN', 'Rekening Bank', 'Bank BJB', '0077995633100', 'SAHRUL HAMDAN', 'Kp. Selaawi Ciburayut Kec. Cigombong Kab. Bogor', '085778845262'],
            ['guru', 'Solihat', 'Rekening Bank', 'Bank BJB', '0017578359100', 'Solihat', 'KP. BENTENG TUGU RT 14/4 CIGOMBONG', '082112007335'],
            ['toko', 'CV DYVA TUJUH DELAPAN', 'VA SIPLah', 'Bank BJB', '1151101001682630', 'SIPLah Telkom', 'Jalan Gas Alam Gang Masjid Nurul Amal no.27 RT/07 RW/05, Cimanggis, Kota Depok', '082124519909'],
            ['toko', 'BLANJA EPM', 'VA SIPLah', 'Bank BJB', '1845000011466143', 'SIPLah Toko Ladang', 'JL. Rambutan Ruko Villa Pertiwi Blok H RT 01 RW 16 Sukamaju Cilodong Depok', '081218156686'],
            ['toko', 'CV Pustaka Jaya Utama', 'VA SIPLah', 'Bank BJB', '1845000013632877', 'SIPLah Toko Ladang', 'Jl Ciloto Kp Leuwi Sapi RT 04/05 Desa Lemahduhur Kec Caringin Kab Bogor', '085974815454'],
            ['toko', 'CV Pustaka Jaya Utama', 'VA SIPLah', 'Bank BJB', '1845000011497002', 'SIPLah Toko Ladang', 'Jl Ciloto Kp Leuwi Sapi RT 04/05 Desa Lemahduhur Kec Caringin Kab Bogor', '085974815454'],
            ['toko', 'CV Pustaka Jaya Utama', 'VA SIPLah', 'Bank BJB', '1845000012177119', 'SIPLah Toko Ladang', 'Jl Ciloto Kp Leuwi Sapi RT 04/05 Desa Lemahduhur Kec Caringin Kab Bogor', '085974815454'],
            ['toko', 'CV Pustaka Jaya Utama', 'VA SIPLah', 'Bank BJB', '1845000011466881', 'SIPLah Toko Ladang', 'Jl Ciloto Kp Leuwi Sapi RT 04/05 Desa Lemahduhur Kec Caringin Kab Bogor', '085974815454'],
            ['toko', 'CV Pustaka Jaya Utama', 'VA SIPLah', 'Bank BJB', '1845000013633051', 'SIPLah Toko Ladang', 'Jl Ciloto Kp Leuwi Sapi RT 04/05 Desa Lemahduhur Kec Caringin Kab Bogor', '085974815454'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013271029', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013650382', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013271196', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013852040', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013650528', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013649826', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013650755', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013650943', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013650280', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013269872', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013270114', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000013651195', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'TOKO KRESNA BHAKTI', 'VA SIPLah', 'Bank BJB', '1845000011468709', 'SIPLah Toko Ladang', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong, Kab. Bogor', '08118338861'],
            ['toko', 'Toko Yudhistira', 'VA SIPLah', 'Bank BJB', '1151101001686426', 'SIPLah Telkom', 'Perum Pabuaran Indah, Cibinong, Kab. Bogor', '081283852942'],
            ['toko', 'Toko Yudhistira', 'VA SIPLah', 'Bank BJB', '1845000011496765', 'SIPLah Toko Ladang', 'JL. PRAMUKA RAYA NO.4 PALMERIAM, MATRAMAN, JAKARTA TIMUR', '0818101769'],
            ['jasa', 'BUDI RAHARJO', 'Rekening Bank', 'Bank BJB', '', '', 'Kampung Selaawi RT 07/RW 01, Desa Ciburayut, Kec. Cigombong', '08118338861'],
            ['jasa', 'BUDI SETIAWAN', 'Rekening Bank', 'Bank BJB', '', '', 'Perum Pabuaran Indah, Cibinong, Kab. Bogor', '+6281283852942'],
            ['jasa', 'Kelana Hermawan', 'Rekening Bank', 'Bank BJB', '', '', 'JL. PRAMUKA RAYA NO.4 PALMERIAM, JAKARTA TIMUR', '0818101769'],
            ['jasa', 'MOCH BADARNO', 'Rekening Bank', 'Bank BJB', '', '', 'JL. Rambutan Ruko Villa Pertiwi Blok H Sukamaju Cilodong Depok', '081218156686'],
        ];
    }
}

if (!function_exists('bosp_fetch_guru_master')) {
    /**
     * Ambil daftar seluruh Guru / PTK aktif dari tabel `guru` SICIBU secara aman.
     */
    function bosp_fetch_guru_master(mysqli $db, int $school_id): array
    {
        $sch = bosp_school_where('', $school_id);
        $list = [];
        try {
            $cols = [];
            $qc = @mysqli_query($db, "SHOW COLUMNS FROM guru");
            if ($qc) {
                while ($rc = mysqli_fetch_assoc($qc)) {
                    $f = strtolower((string)($rc['Field'] ?? ''));
                    if ($f !== '') $cols[$f] = (string)$rc['Field'];
                }
            }
            $colNama = $cols['nama'] ?? ($cols['nama_guru'] ?? '');
            if ($colNama === '') return [];

            $selId  = isset($cols['id_guru']) ? ($cols['id_guru'] . ' AS id_guru') : '0 AS id_guru';
            $selNm  = $colNama . ' AS nama';
            $selNip = isset($cols['nip']) ? ($cols['nip'] . ' AS nip') : "'' AS nip";
            $selJab = isset($cols['jabatan']) ? ($cols['jabatan'] . ' AS jabatan') : "'' AS jabatan";
            $selJns = isset($cols['jenis_ptk']) ? ($cols['jenis_ptk'] . ' AS jenis_ptk') : "'' AS jenis_ptk";
            $selHp  = isset($cols['no_hp']) ? ($cols['no_hp'] . ' AS no_hp') : "'' AS no_hp";
            $selAlm = isset($cols['alamat']) ? ($cols['alamat'] . ' AS alamat') : "'' AS alamat";

            $conds = ["TRIM(COALESCE($colNama, '')) <> ''"];
            if (isset($cols['status'])) {
                $stCol = $cols['status'];
                $conds[] = "LOWER(TRIM(COALESCE($stCol, ''))) NOT IN ('tidak aktif','nonaktif','non-aktif','keluar','pensiun','mutasi')";
            }
            $baseWhere = implode(' AND ', $conds);
            $whereSql = isset($cols['school_id']) ? ($baseWhere . ' AND ' . $sch) : $baseWhere;

            $rows = [];
            $q = @mysqli_query($db, "SELECT $selId, $selNm, $selNip, $selJab, $selJns, $selHp, $selAlm FROM guru WHERE $whereSql ORDER BY $colNama ASC");
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) $rows[] = $r;
            }
            if (!$rows && isset($cols['school_id']) && $school_id <= 1) {
                $qFb = @mysqli_query($db, "SELECT $selId, $selNm, $selNip, $selJab, $selJns, $selHp, $selAlm FROM guru WHERE $baseWhere ORDER BY $colNama ASC");
                if ($qFb) {
                    while ($r = mysqli_fetch_assoc($qFb)) $rows[] = $r;
                }
            }

            foreach ($rows as $r) {
                $nm = trim((string)($r['nama'] ?? ''));
                if ($nm === '') continue;
                $jab = trim((string)($r['jabatan'] ?? ''));
                if ($jab === '') $jab = trim((string)($r['jenis_ptk'] ?? ''));
                $list[] = [
                    'id_guru' => (int)($r['id_guru'] ?? 0),
                    'nama'    => $nm,
                    'nip'     => trim((string)($r['nip'] ?? '')),
                    'jabatan' => $jab !== '' ? $jab : 'Guru / PTK',
                    'no_hp'   => trim((string)($r['no_hp'] ?? '')),
                    'alamat'  => trim((string)($r['alamat'] ?? '')),
                ];
            }
        } catch (Throwable $e) {
            error_log('[bosp_fetch_guru_master] ' . $e->getMessage());
        }
        return $list;
    }
}

if (!function_exists('bosp_sync_penerima')) {
    /**
     * Sinkronisasi otomatis tabel `guru` -> `bosp_penerima` (kategori='guru')
     * sekaligus melengkapi rekening BJB SIKASI bila cocok atau saat inisialisasi awal.
     */
    function bosp_sync_penerima(mysqli $db, int $school_id, array $guruList, bool $seedPresets = false, bool $onlyIfTableEmpty = false): int
    {
        $sch = bosp_school_where('', $school_id);
        $existing = [];
        try {
            $q = @mysqli_query($db, "SELECT * FROM bosp_penerima WHERE $sch");
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) $existing[] = $r;
            }
        } catch (Throwable $ignored) {}

        $wasEmpty = empty($existing);
        $doSeedPresets = $seedPresets && (!$onlyIfTableEmpty || $wasEmpty);

        // Siapkan kamus rekening guru dari preset SIKASI (untuk SDN Ciburayut 01 / school_id <= 1)
        $presetGuruByKey = [];
        $presets = ($school_id <= 1) ? bosp_sikasi_preset_accounts() : [];
        foreach ($presets as $pr) {
            if ($pr[0] !== 'guru') continue;
            foreach (bosp_person_match_keys($pr[1]) as $mk) {
                if (!isset($presetGuruByKey[$mk])) $presetGuruByKey[$mk] = $pr;
            }
        }

        $byGuruId = [];
        $byPersonKey = [];
        $byExactRek = [];
        foreach ($existing as $ex) {
            $gid = (int)($ex['id_guru'] ?? 0);
            if ($gid > 0) $byGuruId[$gid] = $ex;
            if (($ex['kategori'] ?? '') === 'guru') {
                foreach (bosp_person_match_keys((string)$ex['nama_penerima']) as $mk) {
                    if (!isset($byPersonKey[$mk])) $byPersonKey[$mk] = $ex;
                }
            }
            $rkKey = strtolower(trim((string)$ex['nama_penerima']) . '|' . trim((string)$ex['no_rekening']));
            $byExactRek[$rkKey] = true;
        }

        $added = 0;
        $stIns = @mysqli_prepare(
            $db,
            "INSERT INTO bosp_penerima
             (school_id, id_guru, kategori, nama_penerima, nip, jabatan, jenis_rekening, nama_bank, no_rekening, atas_nama, no_hp, alamat)
             VALUES (?, NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        // 1. Pastikan semua Guru aktif dari tabel `guru` tercatat di `bosp_penerima`
        foreach ($guruList as $g) {
            $gid = (int)$g['id_guru'];
            $nm  = (string)$g['nama'];
            $mKeys = bosp_person_match_keys($nm);

            $hit = ($gid > 0 && isset($byGuruId[$gid])) ? $byGuruId[$gid] : null;
            if (!$hit) {
                foreach ($mKeys as $mk) {
                    if (isset($byPersonKey[$mk])) {
                        $hit = $byPersonKey[$mk];
                        break;
                    }
                }
            }

            $prHit = null;
            foreach ($mKeys as $mk) {
                if (isset($presetGuruByKey[$mk])) {
                    $prHit = $presetGuruByKey[$mk];
                    break;
                }
            }

            if ($hit) {
                // Lengkapi id_guru / nip / jabatan / rekening bila di baris existing masih kosong
                $idPen = (int)$hit['id_penerima'];
                $sets = [];
                if ($gid > 0 && (int)($hit['id_guru'] ?? 0) === 0) $sets[] = "id_guru = $gid";
                if (trim((string)$hit['nip']) === '' && $g['nip'] !== '') {
                    $sets[] = "nip = '" . mysqli_real_escape_string($db, $g['nip']) . "'";
                }
                if (trim((string)$hit['jabatan']) === '' && $g['jabatan'] !== '') {
                    $sets[] = "jabatan = '" . mysqli_real_escape_string($db, $g['jabatan']) . "'";
                }
                if (trim((string)$hit['no_rekening']) === '' && $prHit && $prHit[4] !== '') {
                    $sets[] = "no_rekening = '" . mysqli_real_escape_string($db, $prHit[4]) . "'";
                    $sets[] = "atas_nama = '" . mysqli_real_escape_string($db, $prHit[5] ?: $nm) . "'";
                }
                if ($sets) {
                    @mysqli_query($db, "UPDATE bosp_penerima SET " . implode(', ', $sets) . " WHERE id_penerima = $idPen LIMIT 1");
                }
                continue;
            }

            if ($stIns) {
                $kat  = 'guru';
                $nip  = (string)$g['nip'];
                $jab  = (string)$g['jabatan'];
                $jns  = 'Rekening Bank';
                $bank = $prHit ? ($prHit[3] ?: 'Bank BJB') : 'Bank BJB';
                $rek  = $prHit ? (string)$prHit[4] : '';
                $atas = $prHit && $prHit[5] !== '' ? (string)$prHit[5] : $nm;
                $hp   = $g['no_hp'] !== '' ? $g['no_hp'] : ($prHit ? (string)$prHit[7] : '');
                $alm  = $g['alamat'] !== '' ? $g['alamat'] : ($prHit ? (string)$prHit[6] : '');
                mysqli_stmt_bind_param($stIns, 'iissssssssss', $school_id, $gid, $kat, $nm, $nip, $jab, $jns, $bank, $rek, $atas, $hp, $alm);
                if (@mysqli_stmt_execute($stIns)) {
                    $added++;
                    foreach ($mKeys as $mk) $byPersonKey[$mk] = ['id_penerima' => 1, 'nama_penerima' => $nm];
                    $byExactRek[strtolower($nm . '|' . $rek)] = true;
                }
            }
        }

        // 2. Muat preset SIKASI (guru yang belum ada di tabel guru + daftar Toko / VA SIPLah)
        if ($doSeedPresets && $stIns && $presets) {
            foreach ($presets as $pr) {
                [$kat, $nm, $jns, $bank, $rek, $atas, $alm, $hp] = $pr;
                $rkKey = strtolower(trim($nm) . '|' . trim($rek));
                if (isset($byExactRek[$rkKey])) continue;
                if ($kat === 'guru') {
                    $alreadyGuru = false;
                    foreach (bosp_person_match_keys($nm) as $mk) {
                        if (isset($byPersonKey[$mk])) {
                            $alreadyGuru = true;
                            break;
                        }
                    }
                    if ($alreadyGuru) continue;
                }
                $gid0 = 0;
                $nip0 = '';
                $jab0 = $kat === 'guru' ? 'Guru / PTK' : '';
                $bankVal = $bank !== '' ? $bank : 'Bank BJB';
                $atasVal = $atas !== '' ? $atas : $nm;
                mysqli_stmt_bind_param($stIns, 'iissssssssss', $school_id, $gid0, $kat, $nm, $nip0, $jab0, $jns, $bankVal, $rek, $atasVal, $hp, $alm);
                if (@mysqli_stmt_execute($stIns)) {
                    $added++;
                    $byExactRek[$rkKey] = true;
                    if ($kat === 'guru') {
                        foreach (bosp_person_match_keys($nm) as $mk) $byPersonKey[$mk] = ['id_penerima' => 1];
                    }
                }
            }
        }

        if ($stIns) {
            mysqli_stmt_close($stIns);
        }
        return $added;
    }
}
