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
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_bosp_setting_school (school_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_rekanan (
                id_rekanan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                kategori ENUM('toko','ptk','jasa','lainnya') NOT NULL DEFAULT 'toko',
                nama_penerima VARCHAR(160) NOT NULL,
                nama_bank VARCHAR(100) NOT NULL DEFAULT '',
                no_rekening VARCHAR(60) NOT NULL DEFAULT '',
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
        $def = [
            'school_id'             => $school_id,
            'tahun_anggaran'        => (int)date('Y'),
            'nama_bank'             => 'Bank BJB',
            'cabang_bank'           => 'KCP ' . trim((string)($school_ctx['kecamatan'] ?? 'Cigombong')),
            'no_rekening_sekolah'   => '',
            'nama_rekening_sekolah' => 'BOS ' . $namaSekolah,
            'npwp_sekolah'          => '',
            'pagu_tahunan'          => 0,
            'kepsek_nama'           => trim((string)($kop['kepala_sekolah'] ?? $school_ctx['kepala_sekolah'] ?? '')),
            'kepsek_nip'            => trim((string)($kop['nip_kepala'] ?? $school_ctx['nip_kepala_sekolah'] ?? '')),
            'kepsek_nik'            => '',
            'kepsek_hp'             => '',
            'bendahara_nama'        => '',
            'bendahara_nip'         => '',
            'bendahara_nik'         => '',
            'bendahara_hp'          => '',
            'operator_nama'         => '',
            'operator_nip'          => '',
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
                    foreach ($def as $k => $v) {
                        if (array_key_exists($k, $row)) {
                            if (is_int($v)) {
                                $def[$k] = (int)$row[$k];
                            } else {
                                $val = trim((string)($row[$k] ?? ''));
                                if ($val !== '' || !in_array($k, ['kepsek_nama', 'kepsek_nip', 'nama_rekening_sekolah'], true)) {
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
        return sprintf('400.3.5.5/%03d/%s-%d', $seq, $npsn, $year);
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
                    if (preg_match('~(\d{1,4})~', (string)($r['no_bukti'] ?? ''), $m)) {
                        $n = (int)$m[1];
                        if ($n > $maxSeq) $maxSeq = $n;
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

if (!function_exists('bosp_tax_presets')) {
    /**
     * Referensi tarif pajak praktis BOSP (Bendahara Sekolah):
     * Membantu perhitungan cepat DPP, PPN (11%), PPh Ps. 21/22/23.
     */
    function bosp_tax_presets(): array
    {
        return [
            'bebas' => ['label' => 'Tanpa Pungutan Pajak (<= Rp 2 Juta / Non-Objek)', 'ppn_rate' => 0.0, 'pph_jenis' => '', 'pph_rate' => 0.0],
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
    function bosp_bku_summary(mysqli $db, int $school_id, int $tahun, int $bulanMax = 12): array
    {
        $sch = bosp_school_where('', $school_id);
        $bulanMax = max(1, min(12, $bulanMax));
        $endDate = sprintf('%04d-%02d-31', $tahun, $bulanMax);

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
        ];

        try {
            $q = @mysqli_query(
                $db,
                "SELECT jenis, tahap, MONTH(tanggal) AS bln, nominal_bruto, ppn, pph_nilai, status_pajak
                 FROM bosp_transaksi
                 WHERE $sch AND tahun = $tahun AND tanggal <= '$endDate'"
            );
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $nom = (int)($r['nominal_bruto'] ?? 0);
                    $bln = (int)($r['bln'] ?? 0);
                    $thp = trim((string)($r['tahap'] ?? 'Tahap 1'));
                    if (($r['jenis'] ?? '') === 'terima') {
                        $out['terima_total'] += $nom;
                        $out['jml_terima']++;
                        if ($bln === $bulanMax) $out['terima_bulan_ini'] += $nom;
                    } else {
                        $out['belanja_total'] += $nom;
                        $out['jml_belanja']++;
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
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[bosp_bku_summary] ' . $e->getMessage());
        }

        $out['saldo_buku'] = $out['terima_total'] - $out['belanja_total'];
        return $out;
    }
}
