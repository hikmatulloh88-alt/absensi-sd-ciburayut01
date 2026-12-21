<?php
/**
 * Helper Modul Pembuat Surat Resmi Sekolah (SICIBU).
 * Menyediakan skema arsip & KOP surat, penomoran Romawi otomatis, tanggal Indonesia, dan katalog template surat SD.
 */

if (!function_exists('surat_h')) {
    function surat_h($v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('surat_school_where')) {
    function surat_school_where(string $alias, int $school_id): string
    {
        $col = $alias !== '' ? ($alias . '.school_id') : 'school_id';
        if ($school_id <= 1) {
            return "($col = 1 OR $col IS NULL OR $col = 0)";
        }
        return "$col = " . (int)$school_id;
    }
}

if (!function_exists('surat_ensure_schema')) {
    function surat_ensure_schema(mysqli $db): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        $sig = 'surat_v2_' . (int)@filemtime(__FILE__) . '_' . (int)@filesize(__FILE__);
        if (function_exists('app_schema_needs_migration') && !app_schema_needs_migration($db, 'surat_schema', $sig)) {
            return;
        }

        $ddls = [
            "CREATE TABLE IF NOT EXISTS surat_setting (
                id_kop INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                kop_baris_1 VARCHAR(150) NOT NULL DEFAULT 'PEMERINTAH KABUPATEN BOGOR',
                kop_baris_2 VARCHAR(150) NOT NULL DEFAULT 'DINAS PENDIDIKAN',
                kop_baris_3 VARCHAR(150) NOT NULL DEFAULT 'SDN CIBURAYUT 01',
                kop_alamat VARCHAR(255) NOT NULL DEFAULT '',
                kop_kontak VARCHAR(200) NOT NULL DEFAULT '',
                kode_klasifikasi VARCHAR(30) NOT NULL DEFAULT '400.3.5',
                standar_kode VARCHAR(30) NOT NULL DEFAULT 'permendagri_83',
                npsn_nomor VARCHAR(30) NOT NULL DEFAULT '',
                nomor_awal_tahun INT UNSIGNED NOT NULL DEFAULT 1,
                singkatan_instansi VARCHAR(40) NOT NULL DEFAULT 'SDN-CBR01',
                tempat_ttd VARCHAR(100) NOT NULL DEFAULT 'Cigombong',
                kepala_sekolah VARCHAR(150) NOT NULL DEFAULT '',
                nip_kepala VARCHAR(60) NOT NULL DEFAULT '',
                logo_kiri VARCHAR(255) NULL DEFAULT NULL,
                logo_kanan VARCHAR(255) NULL DEFAULT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_surat_kop_school (school_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS surat_arsip (
                id_surat BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                jenis_surat VARCHAR(40) NOT NULL,
                nomor_surat VARCHAR(120) NOT NULL,
                perihal VARCHAR(255) NOT NULL,
                tanggal_surat DATE NOT NULL,
                kepada VARCHAR(255) NULL,
                id_siswa INT UNSIGNED NULL DEFAULT NULL,
                id_guru INT UNSIGNED NULL DEFAULT NULL,
                id_kelas INT UNSIGNED NULL DEFAULT NULL,
                data_json LONGTEXT NULL,
                created_by INT UNSIGNED NULL DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_surat_arsip_school (school_id, tanggal_surat),
                KEY idx_surat_arsip_jenis (school_id, jenis_surat)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];

        foreach ($ddls as $sql) {
            try {
                @mysqli_query($db, $sql);
            } catch (Throwable $e) {
                error_log('[surat_ensure_schema] ' . $e->getMessage());
            }
        }

        /* Migrasi aman kolom penomoran pada instalasi existing */
        try {
            $cols = [];
            $qc = @mysqli_query($db, "SHOW COLUMNS FROM surat_setting");
            if ($qc) {
                while ($r = mysqli_fetch_assoc($qc)) {
                    $cols[strtolower((string)($r['Field'] ?? ''))] = true;
                }
            }
            $adds = [
                'standar_kode'     => "ALTER TABLE surat_setting ADD COLUMN standar_kode VARCHAR(30) NOT NULL DEFAULT 'permendagri_83' AFTER kode_klasifikasi",
                'npsn_nomor'       => "ALTER TABLE surat_setting ADD COLUMN npsn_nomor VARCHAR(30) NOT NULL DEFAULT '' AFTER standar_kode",
                'nomor_awal_tahun' => "ALTER TABLE surat_setting ADD COLUMN nomor_awal_tahun INT UNSIGNED NOT NULL DEFAULT 1 AFTER npsn_nomor",
            ];
            foreach ($adds as $cName => $alterSql) {
                if (!isset($cols[$cName])) {
                    @mysqli_query($db, $alterSql);
                }
            }
            if (function_exists('app_schema_meta_set')) {
                app_schema_meta_set($db, 'surat_schema', $sig);
            }
        } catch (Throwable $e) {
            error_log('[surat_ensure_schema alter] ' . $e->getMessage());
        }
    }
}

if (!function_exists('surat_klasifikasi_standards')) {
    /**
     * Referensi resmi Kode Klasifikasi Surat SD:
     * 1) Perbup Kab. Bogor No. 29 Tahun 2023 & Permendagri No. 83 Tahun 2022 (Rumpun SD 400.3.5)
     * 2) Permendagri No. 83 Tahun 2022 campuran subjek Pemda (400.3.5 / 000.1.5 / 800.1.11.1 / 000.1.2.3)
     * 3) Klasik Permendagri No. 78 Tahun 2012 (421.2 / 422.1 / 005 / 800 / 094)
     * 4) Satu kode seragam
     */
    function surat_klasifikasi_standards(): array
    {
        return [
            'permendagri_83' => [
                'label' => 'Perbup Bogor 29/2023 & Permendagri 83/2022 — Rumpun SD (400.3.5)',
                'desc'  => 'Standar resmi terbaru untuk SD Negeri di bawah Pemda/Dinas Pendidikan Kab. Bogor: 400.3.5 (Administrasi Umum SD) & sub-kode 400.3.5.1 s.d. 400.3.5.6.',
                'codes' => [
                    'sk_aktif'            => '400.3.5',
                    'sk_kelakuan'         => '400.3.5',
                    'sk_mutasi'           => '400.3.5',
                    'surat_terima_mutasi' => '400.3.5',
                    'skl_lulus'           => '400.3.5.1',
                    'spmb_terima'         => '400.3.5',
                    'rekom_lomba_siswa'   => '400.3.5.4',
                    'undangan_ortu'       => '400.3.5',
                    'panggilan_ortu'      => '400.3.5',
                    'edaran_sekolah'      => '400.3.5',
                    'dispensasi_siswa'    => '400.3.5.4',
                    'pengantar_pip'       => '400.3.5.6',
                    'sk_hilang_kip'       => '400.3.5.6',
                    'sk_nisn_dapodik'     => '400.3.5',
                    'surat_tugas'         => '400.3.5',
                    'sppd'                => '400.3.5',
                    'skmt_ptk'            => '400.3.5',
                    'pengantar_kgb_kp'    => '400.3.5',
                    'rekom_ptk'           => '400.3.5',
                    'panggilan_ptk'       => '400.3.5',
                    'sk_pembagian_tugas'  => '400.3.5.1',
                    'sk_spmb_panitia'     => '400.3.5',
                    'sk_operator_dapodik' => '400.3.5',
                    'sk_tim_bos'          => '400.3.5.5',
                    'sk_panitia_asesmen'  => '400.3.5.1',
                    'sk_tpk_kurikulum'    => '400.3.5.1',
                    'sk_ekskul_pembina'   => '400.3.5',
                    'sk_honorer'          => '400.3.5',
                    'sptjm_bos'           => '400.3.5.5',
                    'pengantar_spj'       => '400.3.5.5',
                    'pakta_integritas'     => '400.3.5.5',
                    'berita_acara'         => '400.3.5',
                    'permohonan_sarpras'   => '400.3.5',
                    'surat_kuasa'          => '400.3.5',
                    'surat_umum'           => '400.3.5',
                    'bmd_hapus_rumdin'     => '400.3.5',
                    'bmd_alih_rumdin'      => '400.3.5',
                    'bmd_hilang_rumdin'    => '400.3.5',
                    'bmd_klarifikasi_buku' => '400.3.5',
                    'piagam'               => '400.3.5.4',
                ],
            ],
            'permendagri_83_subjek' => [
                'label' => 'Permendagri 83/2022 Campuran Subjek (400.3.5 / 000 / 800)',
                'desc'  => 'Memisahkan subjek umum Pemda: 400.3.5 (Kesiswaan/SD), 400.3.5.4 (Lomba/Piagam), 400.3.5.5 (BOS), 400.3.5.6 (PIP), 000.1.5 (Undangan), 800.1.11.1 (Surat Tugas), 000.1.2.3 (SPPD).',
                'codes' => [
                    'sk_aktif'            => '400.3.5',
                    'sk_kelakuan'         => '400.3.5',
                    'sk_mutasi'           => '400.3.5',
                    'surat_terima_mutasi' => '400.3.5',
                    'skl_lulus'           => '400.3.5.1',
                    'spmb_terima'         => '400.3.5',
                    'rekom_lomba_siswa'   => '400.3.5.4',
                    'undangan_ortu'       => '000.1.5',
                    'panggilan_ortu'      => '400.3.5',
                    'edaran_sekolah'      => '400.3.5',
                    'dispensasi_siswa'    => '400.3.5.4',
                    'pengantar_pip'       => '400.3.5.6',
                    'sk_hilang_kip'       => '400.3.5.6',
                    'sk_nisn_dapodik'     => '400.3.5',
                    'surat_tugas'         => '800.1.11.1',
                    'sppd'                => '000.1.2.3',
                    'skmt_ptk'            => '800.1.11.1',
                    'pengantar_kgb_kp'    => '800',
                    'rekom_ptk'           => '800',
                    'panggilan_ptk'       => '800',
                    'sk_pembagian_tugas'  => '400.3.5.1',
                    'sk_spmb_panitia'     => '400.3.5',
                    'sk_operator_dapodik' => '800.1.11.1',
                    'sk_tim_bos'          => '400.3.5.5',
                    'sk_panitia_asesmen'  => '400.3.5.1',
                    'sk_tpk_kurikulum'    => '400.3.5.1',
                    'sk_ekskul_pembina'   => '400.3.5',
                    'sk_honorer'          => '800',
                    'sptjm_bos'           => '400.3.5.5',
                    'pengantar_spj'       => '400.3.5.5',
                    'pakta_integritas'     => '400.3.5.5',
                    'berita_acara'         => '400.3.5',
                    'permohonan_sarpras'   => '400.3.5',
                    'surat_kuasa'          => '400.3.5',
                    'surat_umum'           => '400.3.5',
                    'bmd_hapus_rumdin'     => '000.2.4',
                    'bmd_alih_rumdin'      => '000.2.3',
                    'bmd_hilang_rumdin'    => '000.2.3',
                    'bmd_klarifikasi_buku' => '000.2.3',
                    'piagam'               => '400.3.5.4',
                ],
            ],
            'klasik_421' => [
                'label' => 'Klasik SD / Permendagri 78 Tahun 2012 (421.2 / 422.1 / 005 / 800 / 094)',
                'desc'  => 'Pola kode klasifikasi lama SD: 421.2 (SD), 422.1 (Mutasi), 005 (Undangan), 800 (Kepegawaian/Tugas), 094 (SPPD), 900 (Keuangan BOS).',
                'codes' => [
                    'sk_aktif'            => '421.2',
                    'sk_kelakuan'         => '421.2',
                    'sk_mutasi'           => '422.1',
                    'surat_terima_mutasi' => '422.1',
                    'skl_lulus'           => '421.2',
                    'spmb_terima'         => '422.1',
                    'rekom_lomba_siswa'   => '421.2',
                    'undangan_ortu'       => '005',
                    'panggilan_ortu'      => '421.2',
                    'edaran_sekolah'      => '421.2',
                    'dispensasi_siswa'    => '421.2',
                    'pengantar_pip'       => '422.5',
                    'sk_hilang_kip'       => '422.5',
                    'sk_nisn_dapodik'     => '421.2',
                    'surat_tugas'         => '800',
                    'sppd'                => '094',
                    'skmt_ptk'            => '800',
                    'pengantar_kgb_kp'    => '800',
                    'rekom_ptk'           => '800',
                    'panggilan_ptk'       => '800',
                    'sk_pembagian_tugas'  => '800',
                    'sk_spmb_panitia'     => '421.2',
                    'sk_operator_dapodik' => '800',
                    'sk_tim_bos'          => '900',
                    'sk_panitia_asesmen'  => '423.7',
                    'sk_tpk_kurikulum'    => '423.5',
                    'sk_ekskul_pembina'   => '421.2',
                    'sk_honorer'          => '800',
                    'sptjm_bos'           => '900',
                    'pengantar_spj'       => '900',
                    'pakta_integritas'    => '900',
                    'berita_acara'        => '421.2',
                    'permohonan_sarpras'   => '425.1',
                    'surat_kuasa'          => '421.2',
                    'surat_umum'           => '421.2',
                    'bmd_hapus_rumdin'     => '425.1',
                    'bmd_alih_rumdin'      => '425.1',
                    'bmd_hilang_rumdin'    => '425.1',
                    'bmd_klarifikasi_buku' => '425.1',
                    'piagam'               => '421.2',
                ],
            ],
            'tunggal' => [
                'label' => 'Satu Kode Seragam (Pakai Isian Kolom Kode Default)',
                'desc'  => 'Semua jenis surat dan piagam memakai 1 kode klasifikasi induk yang sama.',
                'codes' => [],
            ],
        ];
    }
}

if (!function_exists('surat_kode_options')) {
    /**
     * Pilihan cepat sub-kode klasifikasi SD untuk dropdown di form editor Surat & Piagam.
     */
    function surat_kode_options(): array
    {
        return [
            'sd_400' => [
                'label' => 'Rumpun SD — Perbup Bogor 29/2023 & Permendagri 83/2022',
                'items' => [
                    '400.3.5'   => '400.3.5 — Administrasi Umum SD (SK, Mutasi, Surat Sekolah)',
                    '400.3.5.1' => '400.3.5.1 — Kurikulum & Bahan Ajar',
                    '400.3.5.2' => '400.3.5.2 — Block Grant',
                    '400.3.5.3' => '400.3.5.3 — Pelatihan, Bimtek, Sosialisasi',
                    '400.3.5.4' => '400.3.5.4 — Lomba, Penghargaan, Penganugerahan (Piagam)',
                    '400.3.5.5' => '400.3.5.5 — Bantuan Operasional Sekolah (BOS)',
                    '400.3.5.6' => '400.3.5.6 — Bantuan Siswa Miskin (PIP / BSM)',
                ],
            ],
            'lainnya' => [
                'label' => 'Subjek Kedinasan Lain / Klasik (Opsional)',
                'items' => [
                    '000.1.5'   => '000.1.5 — Rapat / Undangan (Permendagri 83/2022)',
                    '000.2.3'   => '000.2.3 — Inventarisasi & Penertiban BMD (Permendagri 83/2022)',
                    '000.2.4'   => '000.2.4 — Penghapusan & Pemindahtanganan BMD (Permendagri 83/2022)',
                    '800.1.11.1'=> '800.1.11.1 — Surat Tugas Pegawai (Permendagri 83/2022)',
                    '000.1.2.3' => '000.1.2.3 — Perjalanan Dinas Pegawai (Permendagri 83/2022)',
                    '800'       => '800 — Kepegawaian PTK (SKMT / KGB / Cuti / Pangkat)',
                    '900'       => '900 — Keuangan Sekolah / BOSP Klasik',
                    '421.2'     => '421.2 — Sekolah Dasar Klasik (Permendagri 78/2012)',
                    '422.1'     => '422.1 — Mutasi / Penerimaan Siswa Klasik',
                    '425.1'     => '425.1 — Sarpras, Gedung & Inventaris Klasik',
                    '005'       => '005 — Undangan Klasik',
                ],
            ],
        ];
    }
}

if (!function_exists('surat_kode_by_jenis')) {
    function surat_kode_by_jenis(string $jenis, array $kop): string
    {
        $stdKey = trim((string)($kop['standar_kode'] ?? 'permendagri_83'));
        $stds = surat_klasifikasi_standards();
        $fallback = trim((string)($kop['kode_klasifikasi'] ?? '400.3.5')) ?: '400.3.5';
        if ($stdKey !== 'tunggal' && isset($stds[$stdKey]['codes'][$jenis])) {
            return (string)$stds[$stdKey]['codes'][$jenis];
        }
        return $fallback;
    }
}

if (!function_exists('surat_bulan_romawi')) {
    function surat_bulan_romawi(int $month): string
    {
        $map = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ];
        return $map[$month] ?? 'I';
    }
}

if (!function_exists('surat_tgl_indo')) {
    function surat_tgl_indo(?string $dateStr): string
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

if (!function_exists('surat_hari_indo')) {
    function surat_hari_indo(?string $dateStr): string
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

if (!function_exists('surat_singkatan_sekolah')) {
    function surat_singkatan_sekolah(string $namaSekolah): string
    {
        $words = preg_split('/\s+/', strtoupper(trim($namaSekolah)), -1, PREG_SPLIT_NO_EMPTY);
        if (!$words) return 'SEKOLAH';
        $code = '';
        foreach ($words as $w) {
            if (ctype_digit($w)) {
                $code .= $w;
            } elseif (strlen($w) <= 3 && in_array($w, ['SD', 'SDN', 'MI'], true)) {
                $code .= $w . '-';
            } else {
                $code .= substr(preg_replace('/[^A-Z0-9]/', '', $w), 0, 3);
            }
        }
        $clean = trim(preg_replace('/-+/', '-', $code), '-');
        return $clean !== '' ? substr($clean, 0, 18) : 'SEKOLAH';
    }
}

if (!function_exists('surat_get_kop')) {
    function surat_get_kop(mysqli $db, int $school_id, array $school_ctx): array
    {
        $kabRaw = trim((string)($school_ctx['kabupaten_kota'] ?? 'Bogor')) ?: 'Bogor';
        $kab = trim((string)preg_replace('/^(kab\.?\s*|kabupaten\s+)/i', '', $kabRaw)) ?: 'Bogor';
        $kec = trim((string)($school_ctx['kecamatan'] ?? 'Cigombong')) ?: 'Cigombong';
        $desa = trim((string)($school_ctx['desa_kelurahan'] ?? 'Ciburayut'));
        $alamatRaw = trim((string)($school_ctx['alamat'] ?? ''));
        $namaSekolah = strtoupper(trim((string)($school_ctx['nama_sekolah'] ?? 'SDN CIBURAYUT 01'))) ?: 'SDN CIBURAYUT 01';
        $npsn = trim((string)($school_ctx['npsn'] ?? ''));

        $alamatFull = trim(implode(' ', array_filter([
            $alamatRaw,
            $desa !== '' ? ('Desa ' . $desa) : '',
            $kec !== '' ? ('Kec. ' . $kec) : '',
            $kab !== '' ? ('Kab. ' . $kab) : '',
        ])));

        $defaultLogo = '';
        $defaultRightLogo = '';
        $ctxLogo = ltrim(str_replace('\\', '/', trim((string)($school_ctx['logo_sekolah'] ?? ''))), '/');
        $rootDir = dirname(__DIR__, 2);
        $hasBogorLogo = (stripos($kab, 'bogor') !== false && is_file($rootDir . '/assets/img/logo_kab_bogor.png'));
        if ($hasBogorLogo) {
            $defaultLogo = 'assets/img/logo_kab_bogor.png';
            if ($ctxLogo !== '' && is_file($rootDir . '/' . $ctxLogo)) {
                $defaultRightLogo = $ctxLogo;
            }
        } elseif ($ctxLogo !== '' && is_file($rootDir . '/' . $ctxLogo)) {
            $defaultLogo = $ctxLogo;
        } elseif (is_file($rootDir . '/assets/img/logo_sicibu_icon.png')) {
            $defaultLogo = 'assets/img/logo_sicibu_icon.png';
        }

        $npsnFallback = $npsn !== '' ? $npsn : '20201005';
        $kop = [
            'school_id'          => $school_id,
            'kop_baris_1'        => 'PEMERINTAH KABUPATEN ' . strtoupper($kab),
            'kop_baris_2'        => 'DINAS PENDIDIKAN',
            'kop_baris_3'        => $namaSekolah,
            'kop_alamat'         => $alamatFull ?: 'Alamat Sekolah Belum Diisi',
            'kop_kontak'         => $npsn !== '' ? ('NPSN: ' . $npsn) : '',
            'kode_klasifikasi'   => '400.3.5',
            'standar_kode'       => 'permendagri_83',
            'npsn_nomor'         => $npsnFallback,
            'nomor_awal_tahun'   => 1,
            'singkatan_instansi' => surat_singkatan_sekolah($namaSekolah),
            'tempat_ttd'         => $kec,
            'kepala_sekolah'     => trim((string)($school_ctx['kepala_sekolah'] ?? '')),
            'nip_kepala'         => trim((string)($school_ctx['nip_kepala_sekolah'] ?? '')),
            'logo_kiri'          => $defaultLogo,
            'logo_kanan'         => $defaultRightLogo,
        ];

        try {
            $st = @mysqli_prepare($db, "SELECT * FROM surat_setting WHERE school_id = ? LIMIT 1");
            if ($st) {
                mysqli_stmt_bind_param($st, 'i', $school_id);
                mysqli_stmt_execute($st);
                $rs = mysqli_stmt_get_result($st);
                $row = $rs ? mysqli_fetch_assoc($rs) : null;
                mysqli_stmt_close($st);
                if ($row) {
                    foreach (['kop_baris_1', 'kop_baris_2', 'kop_baris_3', 'kop_alamat', 'kop_kontak', 'kode_klasifikasi', 'standar_kode', 'npsn_nomor', 'singkatan_instansi', 'tempat_ttd', 'kepala_sekolah', 'nip_kepala', 'logo_kiri', 'logo_kanan'] as $k) {
                        if (isset($row[$k]) && trim((string)$row[$k]) !== '') {
                            $kop[$k] = trim((string)$row[$k]);
                        } elseif (in_array($k, ['kop_kontak', 'logo_kiri', 'logo_kanan'], true) && array_key_exists($k, $row)) {
                            $kop[$k] = trim((string)($row[$k] ?? ''));
                        }
                    }
                    if (isset($row['nomor_awal_tahun']) && (int)$row['nomor_awal_tahun'] >= 1) {
                        $kop['nomor_awal_tahun'] = (int)$row['nomor_awal_tahun'];
                    }
                    if (!isset(surat_klasifikasi_standards()[$kop['standar_kode']])) {
                        $kop['standar_kode'] = 'permendagri_83';
                    }
                    $kop['kop_baris_1'] = preg_replace('/PEMERINTAH KABUPATEN\s+KAB\.?\s+/i', 'PEMERINTAH KABUPATEN ', $kop['kop_baris_1']) ?? $kop['kop_baris_1'];
                    if ($hasBogorLogo && ($kop['logo_kiri'] === '' || $kop['logo_kiri'] === 'assets/img/logo_sicibu_icon.png' || ($ctxLogo !== '' && $kop['logo_kiri'] === $ctxLogo))) {
                        $kop['logo_kiri'] = $defaultLogo;
                        if ($kop['logo_kanan'] === '' && $defaultRightLogo !== '') {
                            $kop['logo_kanan'] = $defaultRightLogo;
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[surat_get_kop] ' . $e->getMessage());
        }

        if (trim((string)$kop['npsn_nomor']) === '') {
            if (preg_match('/\b(\d{8})\b/', (string)$kop['kop_kontak'], $mn)) {
                $kop['npsn_nomor'] = $mn[1];
            } else {
                $kop['npsn_nomor'] = $npsnFallback;
            }
        }

        return $kop;
    }
}

if (!function_exists('surat_next_number')) {
    /**
     * Menghasilkan nomor surat berikutnya dengan rumus resmi:
     * KODE SURAT / NO SURAT (3 digit, reset Januari tiap tahun) / NPSN-TAHUN BERLAKU.
     * Surat keluar dan Piagam mengikuti urutan agenda yang sama dalam tahun bersangkutan.
     */
    function surat_next_number(mysqli $db, int $school_id, array $kop, string $dateStr, string $jenis = 'sk_aktif', int $extraOffset = 0, string $overrideKode = ''): string
    {
        $ts = strtotime($dateStr) ?: time();
        $year = (int)date('Y', $ts);
        $cleanOver = preg_replace('/[^A-Za-z0-9.\-]/', '', trim($overrideKode));
        $kode = $cleanOver !== '' ? $cleanOver : surat_kode_by_jenis($jenis, $kop);
        $npsnRaw = preg_replace('/[^A-Za-z0-9.\-]/', '', trim((string)($kop['npsn_nomor'] ?? '')));
        $npsn = $npsnRaw !== '' ? $npsnRaw : (trim((string)($kop['singkatan_instansi'] ?? '20201005')) ?: '20201005');
        $minStart = max(1, (int)($kop['nomor_awal_tahun'] ?? 1));

        $seq = $minStart;
        try {
            $sch = surat_school_where('', $school_id);
            $q = @mysqli_query($db, "SELECT nomor_surat FROM surat_arsip WHERE $sch AND YEAR(tanggal_surat) = $year");
            if ($q) {
                $maxSeq = 0;
                while ($r = mysqli_fetch_assoc($q)) {
                    $numStr = (string)($r['nomor_surat'] ?? '');
                    if (preg_match('~^\s*[^/]+/\s*(\d{1,5})(?:\s*/|\s*$)~', $numStr, $m)) {
                        $n = (int)$m[1];
                        if ($n > $maxSeq) $maxSeq = $n;
                    }
                }
                $seq = max($minStart, $maxSeq + 1);
            }
        } catch (Throwable $e) {
            error_log('[surat_next_number] ' . $e->getMessage());
        }

        $seq += max(0, $extraOffset);
        return sprintf('%s/%03d/%s-%d', $kode, $seq, $npsn, $year);
    }
}

if (!function_exists('surat_categories')) {
    /**
     * Pengelompokan kategori surat resmi Sekolah Dasar untuk tab pemilih cepat.
     */
    function surat_categories(): array
    {
        return [
            'kesiswaan'   => ['label' => 'Kesiswaan & Ortu', 'icon' => '🎓'],
            'pip'         => ['label' => 'PIP & Dapodik', 'icon' => '💳'],
            'kepegawaian' => ['label' => 'PTK, Tugas & SPPD', 'icon' => '🧑‍🏫'],
            'sk'          => ['label' => 'SK Kepala Sekolah', 'icon' => '⚖️'],
            'keuangan'    => ['label' => 'BOSP, SPTJM & Acara', 'icon' => '💼'],
            'bmd'         => ['label' => 'Aset & BMD (Atisisbada)', 'icon' => '🏛️'],
        ];
    }
}

if (!function_exists('surat_catalog')) {
    function surat_catalog(): array
    {
        return [
            /* === KATEGORI 1: KESISWAAN & ORANG TUA === */
            'sk_aktif' => [
                'category' => 'kesiswaan',
                'label' => 'Surat Keterangan Aktif Siswa',
                'icon' => '🎓',
                'judul' => 'SURAT KETERANGAN AKTIF BERSEKOLAH',
                'format' => 'keterangan',
                'target' => 'siswa',
                'show_acara' => false,
                'perihal' => 'Surat Keterangan Masih Bersekolah / Aktif',
                'keperluan_default' => 'Persyaratan administrasi beasiswa / PIP / kependudukan / tunjangan orang tua',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, Kecamatan {KECAMATAN}, Kabupaten {KABUPATEN}, menerangkan dengan sebenarnya bahwa:',
                'isi_penutup' => 'Adalah benar-benar peserta didik aktif dan tercatat dalam data pokok pendidikan pada {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN}. Surat keterangan ini dibuat untuk keperluan: {KEPERLUAN}.' . "\n\n" . 'Demikian surat keterangan ini dibuat dengan sebenarnya agar dapat dipergunakan sebagaimana mestinya.',
            ],
            'sk_kelakuan' => [
                'category' => 'kesiswaan',
                'label' => 'Surat Keterangan Berkelakuan Baik',
                'icon' => '🏅',
                'judul' => 'SURAT KETERANGAN BERKELAKUAN BAIK',
                'format' => 'keterangan',
                'target' => 'siswa',
                'show_acara' => false,
                'perihal' => 'Surat Keterangan Berkelakuan Baik',
                'keperluan_default' => 'Persyaratan pendaftaran SMP/MTs / lomba / beasiswa prestasi',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, menerangkan dengan sesungguhnya bahwa:',
                'isi_penutup' => 'Selama menjadi peserta didik di {NAMA_SEKOLAH}, nama tersebut di atas berkelakuan baik, menaati tata tertib sekolah, serta tidak pernah terlibat tindakan pelanggaran disiplin maupun tindak pidana.' . "\n\n" . 'Surat keterangan ini diberikan untuk keperluan: {KEPERLUAN}. Demikian agar dapat dipergunakan seperlunya.',
            ],
            'sk_mutasi' => [
                'category' => 'kesiswaan',
                'label' => 'Surat Pindah / Mutasi Keluar',
                'icon' => '🔄',
                'judul' => 'SURAT KETERANGAN PINDAH SEKOLAH',
                'format' => 'keterangan',
                'target' => 'siswa',
                'show_acara' => false,
                'perihal' => 'Surat Keterangan Pindah / Mutasi Keluar',
                'keperluan_default' => 'Pindah sekolah ke SD tujuan mengikuti perpindahan orang tua/wali',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, menerangkan bahwa peserta didik berikut:',
                'isi_penutup' => 'Berdasarkan surat permohonan orang tua/wali murid karena alasan pindah domisili / keluarga, peserta didik tersebut di atas dinyatakan pindah dari {NAMA_SEKOLAH} menuju sekolah tujuan ({KEPERLUAN}).' . "\n\n" . 'Demikian surat keterangan pindah sekolah ini dibuat untuk digunakan dalam proses administrasi mutasi siswa, buku rapor, dan pemutakhiran data Dapodik.',
            ],
            'surat_terima_mutasi' => [
                'category' => 'kesiswaan',
                'label' => 'Surat Menerima Siswa Pindahan (Mutasi Masuk)',
                'icon' => '📥',
                'judul' => 'SURAT KETERANGAN BERSEDIA MENERIMA SISWA PINDAHAN',
                'format' => 'dinas',
                'target' => 'siswa',
                'show_acara' => false,
                'perihal' => 'Pernyataan Kesediaan Menerima Peserta Didik Pindahan',
                'keperluan_default' => 'Mutasi masuk peserta didik tahun ajaran berjalan sesuai kuota rombel Dapodik',
                'kepada_default' => 'Yth. Kepala SD Asal / Orang Tua Wali Siswa',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Memperhatikan permohonan pindah sekolah dari orang tua/wali peserta didik dan ketersediaan daya tampung rombongan belajar di {NAMA_SEKOLAH}, bersama ini kami menyatakan bersedia menerima peserta didik pindahan berikut:',
                'isi_penutup' => 'Untuk keperluan: {KEPERLUAN}. Selanjutnya mohon kesediaan sekolah asal menerbitkan Surat Keterangan Pindah Sekolah beserta dokumen rapor asli dan pelepasan data pada aplikasi Dapodik.' . "\n\n" . 'Demikian surat keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.',
            ],
            'skl_lulus' => [
                'category' => 'kesiswaan',
                'label' => 'Surat Keterangan Lulus (SKL) Kelas VI',
                'icon' => '📜',
                'judul' => 'SURAT KETERANGAN LULUS (SKL)',
                'format' => 'keterangan',
                'target' => 'siswa',
                'show_acara' => false,
                'perihal' => 'Surat Keterangan Lulus Peserta Didik Kelas VI',
                'keperluan_default' => 'Pendaftaran ke jenjang SMP / MTs Tahun Ajaran berikutnya sambil menunggu penerbitan Ijazah asli',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, Kecamatan {KECAMATAN}, Kabupaten {KABUPATEN}, berdasarkan hasil Rapat Dewan Guru tentang Penetapan Kelulusan Peserta Didik Tahun Ajaran {TAHUN_AJARAN}, menerangkan bahwa:',
                'isi_penutup' => 'Berdasarkan kriteria kelulusan satuan pendidikan, peserta didik tersebut di atas dinyatakan: LULUS dari {NAMA_SEKOLAH}.' . "\n\n" . 'Surat keterangan lulus ini bersifat sementara dan dapat digunakan untuk keperluan: {KEPERLUAN}. Apabila di kemudian hari terdapat kekeliruan akan diperbaiki sebagaimana mestinya.',
            ],
            'spmb_terima' => [
                'category' => 'kesiswaan',
                'label' => 'Surat Keterangan Diterima SPMB / PPDB',
                'icon' => '🎒',
                'judul' => 'SURAT KETERANGAN DITERIMA PESERTA DIDIK BARU',
                'format' => 'keterangan',
                'target' => 'siswa',
                'show_acara' => false,
                'perihal' => 'Surat Keterangan Diterima Seleksi SPMB / PPDB',
                'keperluan_default' => 'Daftar ulang peserta didik baru Tahun Ajaran {TAHUN_AJARAN}',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, berdasarkan hasil seleksi Penerimaan Murid Baru (SPMB / PPDB) Tahun Ajaran {TAHUN_AJARAN}, menerangkan bahwa:',
                'isi_penutup' => 'Nama tersebut di atas dinyatakan DITERIMA sebagai calon peserta didik baru pada {NAMA_SEKOLAH} ({KEPERLUAN}).' . "\n\n" . 'Demikian surat keterangan ini dibuat untuk keperluan daftar ulang dan pemberkasan administrasi sekolah.',
            ],
            'rekom_lomba_siswa' => [
                'category' => 'kesiswaan',
                'label' => 'Rekomendasi Lomba / Beasiswa Siswa',
                'icon' => '🏆',
                'judul' => 'SURAT REKOMENDASI PESERTA DIDIK',
                'format' => 'keterangan',
                'target' => 'siswa',
                'show_acara' => false,
                'perihal' => 'Rekomendasi Peserta Didik Mengikuti Lomba / Beasiswa',
                'keperluan_default' => 'Mengikuti lomba OSN / FLS2N / O2SN / FTBI / Pentas PAI / Jambore Pramuka tingkat Kecamatan',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, memberikan rekomendasi kepada peserta didik berikut ini:',
                'isi_penutup' => 'Peserta didik tersebut memiliki prestasi, minat, dan kedisiplinan yang baik untuk mengikuti kegiatan: {KEPERLUAN}.' . "\n\n" . 'Demikian surat rekomendasi ini dibuat agar dapat dipergunakan sebagaimana mestinya.',
            ],
            'undangan_ortu' => [
                'category' => 'kesiswaan',
                'label' => 'Undangan Rapat / Pembagian Rapor',
                'icon' => '📨',
                'judul' => 'UNDANGAN',
                'format' => 'dinas',
                'target' => 'kelas',
                'show_acara' => true,
                'perihal' => 'Undangan Rapat Orang Tua / Pembagian Rapor',
                'keperluan_default' => 'Rapat koordinasi sekolah & pembagian rapor semester',
                'kepada_default' => 'Yth. Bapak/Ibu Orang Tua / Wali Murid',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Sehubungan dengan agenda kegiatan sekolah, kami mengharap kehadiran Bapak/Ibu Orang Tua/Wali Murid pada:',
                'isi_penutup' => 'Mengingat pentingnya acara tersebut, dimohon Bapak/Ibu hadir tepat pada waktunya. Atas perhatian dan kerja sama Bapak/Ibu kami ucapkan terima kasih.',
            ],
            'panggilan_ortu' => [
                'category' => 'kesiswaan',
                'label' => 'Surat Panggilan Orang Tua / Wali',
                'icon' => '📣',
                'judul' => 'PEMANGGILAN ORANG TUA / WALI',
                'format' => 'dinas',
                'target' => 'siswa',
                'show_acara' => true,
                'perihal' => 'Pemanggilan Orang Tua / Wali Peserta Didik',
                'keperluan_default' => 'Konsultasi kehadiran / pembinaan akademik peserta didik',
                'kepada_default' => 'Yth. Orang Tua / Wali dari Siswa',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Mengharap kehadiran Bapak/Ibu Orang Tua / Wali peserta didik di bawah ini:',
                'isi_penutup' => 'Untuk hadir ke {NAMA_SEKOLAH} guna membahas hal penting terkait: {KEPERLUAN}.' . "\n\n" . 'Atas perhatian dan kehadirannya kami sampaikan terima kasih.',
            ],
            'edaran_sekolah' => [
                'category' => 'kesiswaan',
                'label' => 'Surat Edaran / Pemberitahuan (Libur, STS/SAS)',
                'icon' => '📢',
                'judul' => 'SURAT PEMBERITAHUAN / EDARAN',
                'format' => 'dinas',
                'target' => 'kelas',
                'show_acara' => true,
                'perihal' => 'Pemberitahuan Jadwal Kegiatan / Hari Libur Sekolah',
                'keperluan_default' => 'Pelaksanaan Asesmen Sumatif / Libur Semester / Kegiatan PHBI / Imunisasi BIAS',
                'kepada_default' => 'Yth. Bapak/Ibu Orang Tua / Wali Murid',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Dalam rangka kelancaran program pembelajaran di {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN}, bersama ini kami sampaikan pemberitahuan mengenai {KEPERLUAN} dengan ketentuan sebagai berikut:',
                'isi_penutup' => 'Selama kegiatan berlangsung, dimohon peran aktif Bapak/Ibu Orang Tua/Wali dalam mendampingi dan memantau putra-putrinya di rumah.' . "\n\n" . 'Demikian pemberitahuan ini disampaikan. Atas perhatian dan kerja samanya kami ucapkan terima kasih.',
            ],
            'dispensasi_siswa' => [
                'category' => 'kesiswaan',
                'label' => 'Surat Izin / Dispensasi Kegiatan Siswa',
                'icon' => '🪪',
                'judul' => 'SURAT DISPENSASI / IZIN KEGIATAN PESERTA DIDIK',
                'format' => 'keterangan',
                'target' => 'siswa',
                'show_acara' => true,
                'perihal' => 'Dispensasi Peserta Didik Mengikuti Kegiatan / Lomba',
                'keperluan_default' => 'Mengikuti latihan gabungan / lomba Pramuka / pertandingan mewakili sekolah',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, memberikan izin / dispensasi kepada peserta didik berikut ini:',
                'isi_penutup' => 'Untuk mengikuti kegiatan: {KEPERLUAN}, sehingga yang bersangkutan dibebaskan dari kegiatan pembelajaran reguler pada waktu tersebut dengan tetap menyelesaikan tugas belajar dari guru kelas.' . "\n\n" . 'Demikian surat dispensasi ini dibuat untuk digunakan sebagaimana mestinya.',
            ],

            /* === KATEGORI 2: PIP / BANTUAN & VERVAL DAPODIK === */
            'pengantar_pip' => [
                'category' => 'pip',
                'label' => 'Surat Pengantar Pencairan / Aktivasi PIP',
                'icon' => '💳',
                'judul' => 'SURAT KETERANGAN PENGANTAR PENCAIRAN / AKTIVASI PIP',
                'format' => 'dinas',
                'target' => 'siswa',
                'show_acara' => false,
                'perihal' => 'Surat Pengantar Pencairan / Aktivasi Rekening SimPel PIP',
                'keperluan_default' => 'Aktivasi rekening SimPel dan pencairan dana bantuan Program Indonesia Pintar (PIP) di Bank BRI',
                'kepada_default' => 'Yth. Kepala Unit / Pimpinan Bank Penyalur PIP (Bank BRI)',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, menerangkan bahwa nama peserta didik berikut adalah benar siswa aktif di sekolah kami dan tercantum dalam SK Nominasi / Pemberian Dana Program Indonesia Pintar (PIP):',
                'isi_penutup' => 'Surat pengantar ini diterbitkan sebagai kelengkapan administrasi untuk: {KEPERLUAN} sesuai ketentuan penyaluran PIP Kemendikdasmen.' . "\n\n" . 'Demikian surat pengantar ini dibuat agar dapat dipergunakan sebagaimana mestinya. Atas kerja samanya kami ucapkan terima kasih.',
            ],
            'sk_hilang_kip' => [
                'category' => 'pip',
                'label' => 'Surat Keterangan Pengganti KIP / Buku Rekening Hilang',
                'icon' => '📘',
                'judul' => 'SURAT KETERANGAN PENGGANTI KARTU / REKENING PIP',
                'format' => 'keterangan',
                'target' => 'siswa',
                'show_acara' => false,
                'perihal' => 'Surat Keterangan Kehilangan Buku Tabungan / Kartu PIP',
                'keperluan_default' => 'Pengurusan penggantian buku tabungan SimPel / KIP siswa yang hilang di bank penyalur',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, menerangkan dengan sebenarnya bahwa peserta didik berikut:',
                'isi_penutup' => 'Benar merupakan peserta didik aktif penerima manfaat Program Indonesia Pintar (PIP) pada {NAMA_SEKOLAH}. Berdasarkan keterangan orang tua/wali, buku rekening SimPel / Kartu Indonesia Pintar (KIP) yang bersangkutan hilang/rusak sehingga memerlukan penerbitan ulang untuk keperluan: {KEPERLUAN}.' . "\n\n" . 'Demikian surat keterangan ini dibuat untuk melengkapi persyaratan administrasi bank/instansi terkait.',
            ],
            'sk_nisn_dapodik' => [
                'category' => 'pip',
                'label' => 'Surat Keterangan Verval NISN / Perbaikan Data Dapodik',
                'icon' => '🆔',
                'judul' => 'SURAT KETERANGAN VERVAL IDENTITAS PESERTA DIDIK (DAPODIK)',
                'format' => 'keterangan',
                'target' => 'siswa',
                'show_acara' => false,
                'perihal' => 'Keterangan Perbaikan / Penyesuaian Data NISN pada Dapodik',
                'keperluan_default' => 'Perbaikan data nama, NIK, atau tanggal lahir peserta didik antara Ijazah/Akta Kelahiran dengan sistem VervalPD / Dapodik',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, berdasarkan dokumen Akta Kelahiran / Kartu Keluarga resmi serta arsip Buku Induk Sekolah, menerangkan bahwa peserta didik berikut:',
                'isi_penutup' => 'Merupakan satu orang peserta didik yang sama di {NAMA_SEKOLAH}. Data diri di atas merupakan data sah sesuai dokumen kependudukan untuk keperluan: {KEPERLUAN}.' . "\n\n" . 'Demikian surat keterangan ini dibuat dengan sebenarnya agar dapat digunakan untuk proses verifikasi dan validasi data pendidikan.',
            ],

            /* === KATEGORI 3: KEPEGAWAIAN (PTK), TUGAS & SPPD === */
            'surat_tugas' => [
                'category' => 'kepegawaian',
                'label' => 'Surat Tugas Guru / Pembina / Operator',
                'icon' => '🧑‍🏫',
                'judul' => 'SURAT TUGAS',
                'format' => 'keterangan',
                'target' => 'guru',
                'show_acara' => true,
                'perihal' => 'Surat Tugas Kedinasan Guru / Pegawai',
                'keperluan_default' => 'Mengikuti rapat koordinasi / KKG / bimtek / kegiatan dinas pendidikan',
                'isi_pembuka' => 'Kepala {NAMA_SEKOLAH}, Kecamatan {KECAMATAN}, Kabupaten {KABUPATEN}, dengan ini menugaskan kepada:',
                'isi_penutup' => 'Untuk melaksanakan tugas: {KEPERLUAN}.' . "\n\n" . 'Surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab dan melaporkan hasilnya kepada Kepala Sekolah setelah kegiatan selesai.',
            ],
            'sppd' => [
                'category' => 'kepegawaian',
                'label' => 'Surat Perintah Perjalanan Dinas (SPPD)',
                'icon' => '🧳',
                'judul' => 'SURAT PERINTAH PERJALANAN DINAS (SPPD)',
                'format' => 'sppd',
                'target' => 'guru',
                'show_acara' => false,
                'perihal' => 'Surat Perintah Perjalanan Dinas (SPPD)',
                'keperluan_default' => 'Mengikuti kegiatan kedinasan / pelatihan / rapat kerja',
                'kepada_default' => 'Guru / Pegawai yang Ditugaskan',
                'isi_pembuka' => 'Pejabat yang berwenang memerintahkan perjalanan dinas berdasarkan surat tugas/penugasan yang berlaku:',
                'isi_penutup' => 'Telah diperiksa dengan keterangan bahwa perjalanan tersebut di atas dilakukan atas perintahnya dalam waktu yang sesingkat-singkatnya.',
            ],
            'skmt_ptk' => [
                'category' => 'kepegawaian',
                'label' => 'Surat Keterangan Melaksanakan Tugas (SKMT)',
                'icon' => '📋',
                'judul' => 'SURAT KETERANGAN MELAKSANAKAN TUGAS (SKMT)',
                'format' => 'keterangan',
                'target' => 'guru',
                'show_acara' => false,
                'perihal' => 'Surat Keterangan Melaksanakan Tugas Guru / Tenaga Kependidikan',
                'keperluan_default' => 'Pemberkasan Tunjangan Profesi Guru (TPG / Sertifikasi) / PPG / PPPK / Info GTK Semester {TAHUN_AJARAN}',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, Kecamatan {KECAMATAN}, Kabupaten {KABUPATEN}, menerangkan dengan sesungguhnya bahwa Guru / Tenaga Kependidikan berikut:',
                'isi_penutup' => 'Adalah benar telah melaksanakan tugas mengajar / tugas ketatausahaan dengan aktif dan penuh tanggung jawab pada {NAMA_SEKOLAH} sesuai beban kerja pada Tahun Ajaran {TAHUN_AJARAN}.' . "\n\n" . 'Surat keterangan ini dibuat untuk keperluan: {KEPERLUAN}. Demikian untuk dipergunakan sebagaimana mestinya.',
            ],
            'pengantar_kgb_kp' => [
                'category' => 'kepegawaian',
                'label' => 'Pengantar Usulan KGB / Kenaikan Pangkat / Cuti PTK',
                'icon' => '📑',
                'judul' => 'SURAT PENGANTAR USULAN KEPEGAWAIAN PTK',
                'format' => 'dinas',
                'target' => 'guru',
                'show_acara' => false,
                'perihal' => 'Usulan Kenaikan Gaji Berkala (KGB) / Kenaikan Pangkat / Cuti PTK',
                'keperluan_default' => 'Permohonan proses administrasi Kenaikan Gaji Berkala (KGB) / Kenaikan Pangkat / Cuti Tahunan ASN',
                'kepada_default' => 'Yth. Kepala Dinas Pendidikan Kabupaten {KABUPATEN} / Koordinator Wilayah Pendidikan Kec. {KECAMATAN}',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Bersama ini kami mengajukan berkas usulan administrasi kepegawaian bagi Pendidik / Tenaga Kependidikan di {NAMA_SEKOLAH} sebagai berikut:',
                'isi_penutup' => 'Adapun berkas usulan ini diajukan untuk keperluan: {KEPERLUAN}.' . "\n\n" . 'Demikian surat pengantar ini kami sampaikan, atas perhatian dan persetujuan Bapak/Ibu kami ucapkan terima kasih.',
            ],
            'rekom_ptk' => [
                'category' => 'kepegawaian',
                'label' => 'Rekomendasi / Izin Belajar & Seleksi PTK',
                'icon' => '👩‍🎓',
                'judul' => 'SURAT REKOMENDASI KEPALA SEKOLAH',
                'format' => 'keterangan',
                'target' => 'guru',
                'show_acara' => false,
                'perihal' => 'Surat Rekomendasi / Izin Belajar Pendidik',
                'keperluan_default' => 'Melanjutkan pendidikan / mengikuti seleksi PPG / seleksi Kepala Sekolah / penerbitan NUPTK',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, Kecamatan {KECAMATAN}, Kabupaten {KABUPATEN}, memberikan rekomendasi dan izin kepada:',
                'isi_penutup' => 'Yang bersangkutan menunjukkan dedikasi, kinerja, serta disiplin yang baik dalam bertugas dan diberikan izin untuk: {KEPERLUAN}, sepanjang tidak mengganggu tugas pokok mengajar di sekolah.' . "\n\n" . 'Demikian surat rekomendasi ini dibuat untuk digunakan sebagaimana mestinya.',
            ],
            'panggilan_ptk' => [
                'category' => 'kepegawaian',
                'label' => 'Surat Panggilan / Pembinaan Disiplin PTK',
                'icon' => '⚠️',
                'judul' => 'SURAT PANGGILAN / PEMBINAAN PEGAWAI',
                'format' => 'dinas',
                'target' => 'guru',
                'show_acara' => true,
                'perihal' => 'Panggilan Menghadap Kepala Sekolah (Pembinaan Disiplin Kerja)',
                'keperluan_default' => 'Klarifikasi kehadiran dan pembinaan disiplin pelaksanaan tugas kedinasan',
                'kepada_default' => 'Yth. Saudara/i Guru / Tenaga Kependidikan yang bersangkutan',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Sehubungan dengan penegakan disiplin pegawai dan kelancaran pelaksanaan tugas pelayanan pendidikan di {NAMA_SEKOLAH}, dengan ini kami memanggil Saudara/i:',
                'isi_penutup' => 'Untuk menghadap Kepala Sekolah pada jadwal di atas terkait: {KEPERLUAN}.' . "\n\n" . 'Mengingat pentingnya hal ini agar dapat hadir tepat waktu. Terima kasih.',
            ],

            /* === KATEGORI 4: SURAT KEPUTUSAN (SK) KEPALA SEKOLAH === */
            'sk_pembagian_tugas' => [
                'category' => 'sk',
                'label' => 'SK Pembagian Tugas Mengajar & Tugas Tambahan',
                'icon' => '⚖️',
                'judul' => 'KEPUTUSAN KEPALA {NAMA_SEKOLAH}',
                'format' => 'keputusan',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'SK Pembagian Tugas Mengajar & Tugas Tambahan Guru',
                'keperluan_default' => 'Pembagian Tugas Guru dalam Kegiatan Belajar Mengajar dan Tugas Tambahan Tahun Ajaran {TAHUN_AJARAN}',
                'sk_tentang' => 'PEMBAGIAN TUGAS GURU DALAM KEGIATAN PROSES BELAJAR MENGAJAR, BIMBINGAN, DAN TUGAS TAMBAHAN SEMESTER TAHUN AJARAN {TAHUN_AJARAN}',
                'sk_menimbang' => "a. bahwa dalam rangka memperlancar pelaksanaan proses belajar mengajar dan pelaksanaan tugas di {NAMA_SEKOLAH}, perlu menetapkan pembagian tugas mengajar guru dan tugas tambahan;\nb. bahwa berdasarkan hasil rapat dewan guru, nama-nama yang tercantum dalam keputusan ini dipandang cakap dan memenuhi syarat untuk melaksanakan tugas dimaksud.",
                'sk_mengingat' => "1. Undang-Undang Nomor 20 Tahun 2003 tentang Sistem Pendidikan Nasional;\n2. Peraturan Pemerintah Nomor 4 Tahun 2022 tentang Standar Nasional Pendidikan;\n3. Peraturan Menteri Pendidikan, Kebudayaan, Riset, dan Teknologi tentang Kurikulum pada Pendidikan Anak Usia Dini, Jenjang Pendidikan Dasar, dan Menengah;\n4. Rapat Dinas Dewan Guru {NAMA_SEKOLAH} tentang Persiapan Tahun Ajaran {TAHUN_AJARAN}.",
                'sk_memperhatikan' => 'Kalender Pendidikan Tahun Ajaran {TAHUN_AJARAN} serta jumlah rombongan belajar dan tenaga pendidik aktif pada {NAMA_SEKOLAH}.',
                'sk_kesatu' => 'Menetapkan Pembagian Tugas Mengajar Guru Kelas, Guru Mata Pelajaran (PAIBP & PJOK), Wali Kelas, Guru Piket, dan Pembina Ekstrakurikuler pada {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN} sebagaimana tercantum dalam lampiran keputusan ini.',
                'sk_kedua' => 'Masing-masing guru dan tenaga kependidikan wajib menyusun perangkat pembelajaran, melaksanakan pembelajaran sesuai jadwal, melaksanakan asesmen, serta melaporkan pelaksanaan tugas secara berkala kepada Kepala Sekolah.',
                'sk_ketiga' => 'Segala biaya yang timbul akibat pelaksanaan keputusan ini dibebankan pada anggaran Bantuan Operasional Satuan Pendidikan (BOSP) sesuai ketentuan yang berlaku.',
                'sk_keempat' => 'Keputusan ini mulai berlaku sejak tanggal ditetapkan dan apabila terdapat kekeliruan di kemudian hari akan diadakan perbaikan sebagaimana mestinya.',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],
            'sk_spmb_panitia' => [
                'category' => 'sk',
                'label' => 'SK Panitia SPMB / PPDB Sekolah',
                'icon' => '🧾',
                'judul' => 'KEPUTUSAN KEPALA {NAMA_SEKOLAH}',
                'format' => 'keputusan',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'SK Pembentukan Panitia SPMB / PPDB Sekolah',
                'keperluan_default' => 'Pembentukan Panitia Sistem Penerimaan Murid Baru (SPMB) Tahun Ajaran {TAHUN_AJARAN}',
                'sk_tentang' => 'PEMBENTUKAN PANITIA SISTEM PENERIMAAN MURID BARU (SPMB / PPDB) {NAMA_SEKOLAH} TAHUN AJARAN {TAHUN_AJARAN}',
                'sk_menimbang' => "a. bahwa untuk menjamin kelancaran, ketertiban, transparansi, dan akuntabilitas pelaksanaan Sistem Penerimaan Murid Baru (SPMB) pada {NAMA_SEKOLAH}, perlu dibentuk Panitia SPMB;\nb. bahwa guru dan tenaga kependidikan yang ditunjuk dipandang mampu dan bertanggung jawab melaksanakan tugas kepanitiaan.",
                'sk_mengingat' => "1. Undang-Undang Nomor 20 Tahun 2003 tentang Sistem Pendidikan Nasional;\n2. Peraturan Menteri Pendidikan Dasar dan Menengah Republik Indonesia tentang Sistem Penerimaan Murid Baru;\n3. Petunjuk Teknis SPMB Dinas Pendidikan Kabupaten {KABUPATEN} Tahun Ajaran {TAHUN_AJARAN}.",
                'sk_memperhatikan' => 'Hasil Rapat Dewan Guru dan Tenaga Kependidikan {NAMA_SEKOLAH} tentang Persiapan Pelaksanaan SPMB.',
                'sk_kesatu' => 'Membentuk Panitia Pelaksana Sistem Penerimaan Murid Baru (SPMB) {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN} dengan susunan: Penanggung Jawab (Kepala Sekolah), Ketua Panitia, Sekretaris, Bendahara, dan Seksi Pendaftaran / Verifikasi Berkas / Operator Dapodik.',
                'sk_kedua' => 'Panitia bertugas melaksanakan sosialisasi, pendaftaran, verifikasi berkas persyaratan usia dan domisili, pengumuman hasil seleksi, daftar ulang, serta entry data siswa baru ke Dapodik.',
                'sk_ketiga' => 'Panitia bertanggung jawab dan menyampaikan laporan tertulis hasil pelaksanaan SPMB kepada Kepala Sekolah setelah kegiatan selesai.',
                'sk_keempat' => 'Keputusan ini berlaku sejak tanggal ditetapkan sampai selesainya seluruh rangkaian kegiatan SPMB Tahun Ajaran {TAHUN_AJARAN}.',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],
            'sk_operator_dapodik' => [
                'category' => 'sk',
                'label' => 'SK Penetapan Operator Dapodik / Arsip Sekolah',
                'icon' => '💻',
                'judul' => 'KEPUTUSAN KEPALA {NAMA_SEKOLAH}',
                'format' => 'keputusan',
                'target' => 'guru',
                'show_acara' => false,
                'perihal' => 'SK Pengangkatan / Penugasan Operator Dapodik Sekolah',
                'keperluan_default' => 'Penetapan Operator Data Pokok Pendidikan (Dapodik) dan Pendataan Sekolah',
                'sk_tentang' => 'PENETAPAN OPERATOR DATA POKOK PENDIDIKAN (DAPODIK) DAN SISTEM INFORMASI SEKOLAH PADA {NAMA_SEKOLAH}',
                'sk_menimbang' => "a. bahwa untuk menjamin validitas, kelengkapan, dan keterkinian data satuan pendidikan, peserta didik, pendidik, serta sarana prasarana dalam sistem Dapodik dan aplikasi layanan sekolah, perlu ditunjuk Operator Sekolah;\nb. bahwa saudara yang namanya tercantum di bawah ini dipandang cakap dan berkompeten mengemban tugas tersebut.",
                'sk_mengingat' => "1. Undang-Undang Nomor 20 Tahun 2003 tentang Sistem Pendidikan Nasional;\n2. Peraturan Menteri Pendidikan, Kebudayaan, Riset, dan Teknologi tentang Data Pokok Pendidikan (Dapodik);\n3. Kebutuhan tata kelola administrasi digital pada {NAMA_SEKOLAH}.",
                'sk_memperhatikan' => 'Surat Edaran Dinas Pendidikan tentang Pemutakhiran Data Dapodik dan Verval Data Sekolah.',
                'sk_kesatu' => 'Menunjuk dan menetapkan yang bersangkutan sebagai Operator Dapodik pada {NAMA_SEKOLAH} dengan tugas melakukan penginputan, pembaruan, verifikasi, validasi (VervalPD/PTK/SP), sinkronisasi Dapodik, serta pengelolaan data e-Rapor dan aplikasi sekolah.',
                'sk_kedua' => 'Operator Sekolah wajib menjaga kerahasiaan akun serta keamanan data satuan pendidikan dan melaporkan status validitas data secara berkala kepada Kepala Sekolah.',
                'sk_ketiga' => 'Honorarium / biaya operasional pelaksanaan tugas operator dibebankan pada anggaran BOSP sesuai ketentuan dan juknis yang berlaku.',
                'sk_keempat' => 'Keputusan ini mulai berlaku sejak tanggal ditetapkan dan akan ditinjau kembali apabila diperlukan.',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],
            'sk_tim_bos' => [
                'category' => 'sk',
                'label' => 'SK Tim Manajemen BOSP / BOS Sekolah',
                'icon' => '💰',
                'judul' => 'KEPUTUSAN KEPALA {NAMA_SEKOLAH}',
                'format' => 'keputusan',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'SK Pembentukan Tim Pengelola Dana BOSP Sekolah',
                'keperluan_default' => 'Penetapan Tim Manajemen Bantuan Operasional Satuan Pendidikan (BOSP) Tahun Anggaran berjalan',
                'sk_tentang' => 'PEMBENTUKAN TIM PENGELOLA DANA BANTUAN OPERASIONAL SATUAN PENDIDIKAN (BOSP) {NAMA_SEKOLAH}',
                'sk_menimbang' => "a. bahwa untuk menjamin pengelolaan dana Bantuan Operasional Satuan Pendidikan (BOSP) yang transparan, akuntabel, efektif, dan tepat sasaran, perlu membentuk Tim Pengelola BOSP Sekolah;\nb. bahwa personil yang ditetapkan dipandang cakap dan memenuhi persyaratan sesuai Petunjuk Teknis BOSP.",
                'sk_mengingat' => "1. Undang-Undang Nomor 20 Tahun 2003 tentang Sistem Pendidikan Nasional;\n2. Peraturan Menteri Pendidikan, Kebudayaan, Riset, dan Teknologi tentang Petunjuk Teknis Pengelolaan Dana BOSP;\n3. Rencana Kerja dan Anggaran Sekolah (RKAS) {NAMA_SEKOLAH}.",
                'sk_memperhatikan' => 'Berita Acara Rapat Penyusunan RKAS bersama Dewan Guru dan Komite Sekolah.',
                'sk_kesatu' => 'Membentuk Tim Pengelola Dana BOSP {NAMA_SEKOLAH} dengan susunan: Penanggung Jawab (Kepala Sekolah), Bendahara Pengelola BOSP, Operator ARKAS/Dapodik, serta Anggota unsur Guru dan Komite Sekolah.',
                'sk_kedua' => 'Tim BOSP bertugas menyusun RKAS, melaksanakan pembelanjaan sesuai kebutuhan prioritas sekolah, mencatat pembukuan ARKAS, serta menyusun dan melaporkan SPJ BOSP secara berkala tepat waktu.',
                'sk_ketiga' => 'Dalam melaksanakan tugasnya, Tim BOSP bertanggung jawab penuh kepada Kepala Sekolah dan instansi pembina sesuai aturan perundang-undangan.',
                'sk_keempat' => 'Keputusan ini mulai berlaku sejak tanggal ditetapkan dengan ketentuan apabila terdapat kekeliruan akan diperbaiki seperlunya.',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],
            'sk_panitia_asesmen' => [
                'category' => 'sk',
                'label' => 'SK Panitia Asesmen / Ujian / ANBK',
                'icon' => '📝',
                'judul' => 'KEPUTUSAN KEPALA {NAMA_SEKOLAH}',
                'format' => 'keputusan',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'SK Panitia Penyelenggara Asesmen / Sumatif / ANBK',
                'keperluan_default' => 'Pembentukan Panitia Pelaksanaan Asesmen Sumatif / ANBK Tahun Ajaran {TAHUN_AJARAN}',
                'sk_tentang' => 'PEMBENTUKAN PANITIA PENYELENGGARA ASESMEN SUMATIF / ASESMEN NASIONAL (ANBK) {NAMA_SEKOLAH} TAHUN AJARAN {TAHUN_AJARAN}',
                'sk_menimbang' => "a. bahwa untuk menjamin kelancaran, objektivitas, dan ketertiban pelaksanaan asesmen hasil belajar peserta didik maupun Asesmen Nasional di {NAMA_SEKOLAH}, perlu membentuk Panitia Penyelenggara;\nb. bahwa guru dan tenaga kependidikan yang ditunjuk dipandang cakap menjalankan amanah dimaksud.",
                'sk_mengingat' => "1. Undang-Undang Nomor 20 Tahun 2003 tentang Sistem Pendidikan Nasional;\n2. Peraturan Menteri tentang Standar Penilaian Pendidikan pada Jenjang Dasar dan Menengah;\n3. Kalender Pendidikan {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN}.",
                'sk_memperhatikan' => 'Rapat Koordinasi Dewan Guru Persiapan Pelaksanaan Asesmen Semester / Asesmen Nasional.',
                'sk_kesatu' => 'Menetapkan Panitia Pelaksana, Penyusun Naskah Soal, Proktor/Teknisi, Pengawas Ruang, dan Korektor pada kegiatan Asesmen di {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN}.',
                'sk_kedua' => 'Panitia bertanggung jawab menyiapkan jadwal, ruang ujian/perangkat TIK, tata tertib, berita acara pelaksanaan, hingga rekapitulasi nilai rapor.',
                'sk_ketiga' => 'Segala biaya penyelenggaraan asesmen dibebankan pada anggaran BOSP yang relevan sesuai RKAS sekolah.',
                'sk_keempat' => 'Keputusan ini berlaku sejak tanggal ditetapkan sampai seluruh rangkaian kegiatan asesmen dan pelaporan selesai.',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],
            'sk_tpk_kurikulum' => [
                'category' => 'sk',
                'label' => 'SK Tim Pengembang Kurikulum / SPMI',
                'icon' => '📚',
                'judul' => 'KEPUTUSAN KEPALA {NAMA_SEKOLAH}',
                'format' => 'keputusan',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'SK Tim Pengembang Kurikulum (KSP) & Penjaminan Mutu Sekolah',
                'keperluan_default' => 'Penyusunan Kurikulum Satuan Pendidikan (KSP) & Implementasi SPMI Tahun Ajaran {TAHUN_AJARAN}',
                'sk_tentang' => 'PEMBENTUKAN TIM PENGEMBANG KURIKULUM SATUAN PENDIDIKAN (KSP) DAN TIM PENJAMINAN MUTU INTERNAL (SPMI) {NAMA_SEKOLAH}',
                'sk_menimbang' => "a. bahwa untuk menyusun, menelaah, dan mengevaluasi Kurikulum Satuan Pendidikan (KSP) serta Sistem Penjaminan Mutu Internal (SPMI) secara berkala, perlu dibentuk Tim Pengembang Kurikulum & Mutu Sekolah;\nb. bahwa guru, komite sekolah, dan pihak terkait yang ditunjuk dipandang memiliki kompetensi untuk melaksanakan tugas tersebut.",
                'sk_mengingat' => "1. Undang-Undang Nomor 20 Tahun 2003 tentang Sistem Pendidikan Nasional;\n2. Peraturan Menteri Pendidikan tentang Standar Isi, Standar Proses, dan Kurikulum Merdeka;\n3. Rapor Pendidikan dan Program Kerja {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN}.",
                'sk_memperhatikan' => 'Rapat Kerja Penyusunan Dokumen Kurikulum dan Perencanaan Berbasis Data (PBD) Sekolah.',
                'sk_kesatu' => 'Membentuk Tim Pengembang Kurikulum dan Penjaminan Mutu Internal (SPMI) {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN} yang bertugas merancang KSP, program kokurikuler (G7KAIH), serta memantau mutu pembelajaran.',
                'sk_kedua' => 'Tim wajib melakukan reviu dokumen kurikulum, analisis capaian Rapor Pendidikan, dan menyusun rekomendasi tindak lanjut perbaikan mutu pembelajaran.',
                'sk_ketiga' => 'Keputusan ini mulai berlaku sejak tanggal ditetapkan dan disampaikan kepada pihak yang bersangkutan untuk dilaksanakan sebagaimana mestinya.',
                'sk_keempat' => '',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],
            'sk_ekskul_pembina' => [
                'category' => 'sk',
                'label' => 'SK Pembina Ekstrakurikuler, Pramuka & TPPK',
                'icon' => '⚜️',
                'judul' => 'KEPUTUSAN KEPALA {NAMA_SEKOLAH}',
                'format' => 'keputusan',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'SK Penunjukan Pembina Ekstrakurikuler / Gudep Pramuka / TPPK',
                'keperluan_default' => 'Penetapan Pembina Ekstrakurikuler (Pramuka, Silat, Drumband, Kaligrafi) dan Tim PPK Tahun Ajaran {TAHUN_AJARAN}',
                'sk_tentang' => 'PENETAPAN PEMBINA EKSTRAKURIKULER, GUGUS DEPAN PRAMUKA, DAN TIM PENCEGAHAN & PENANGANAN KEKERASAN (TPPK) {NAMA_SEKOLAH}',
                'sk_menimbang' => "a. bahwa untuk mengembangkan bakat, minat, penguatan karakter, dan pembinaan kepramukaan peserta didik serta mewujudkan lingkungan sekolah yang aman dan nyaman, perlu ditetapkan Pembina Ekstrakurikuler & TPPK;\nb. bahwa guru dan pembina yang namanya tercantum dinilai memiliki keterampilan dan dedikasi yang sesuai.",
                'sk_mengingat' => "1. Undang-Undang Nomor 12 Tahun 2010 tentang Gerakan Pramuka;\n2. Permendikbudristek tentang Kegiatan Ekstrakurikuler serta Pencegahan dan Penanganan Kekerasan di Lingkungan Satuan Pendidikan (TPPK);\n3. Program Kerja Kesiswaan {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN}.",
                'sk_memperhatikan' => 'Rapat Pembagian Tugas Pembina Ekstrakurikuler dan Pembiasaan Sekolah.',
                'sk_kesatu' => 'Menunjuk Pembina Ekstrakurikuler (Pramuka Pra Siaga/Siaga/Penggalang, Pencak Silat, Drumband, Kaligrafi) serta Tim Pencegahan dan Penanganan Kekerasan (TPPK) di {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN}.',
                'sk_kedua' => 'Pembina wajib menyelenggarakan latihan rutin sesuai jadwal, memantau kehadiran anggota, serta menginput penilaian deskripsi ekstrakurikuler ke dalam e-Rapor di setiap akhir semester.',
                'sk_ketiga' => 'Keputusan ini berlaku sejak tanggal ditetapkan dengan ketentuan segala sesuatu akan diubah dan diperbaiki sebagaimana mestinya apabila dikemudian hari terdapat kekeliruan.',
                'sk_keempat' => '',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],
            'sk_honorer' => [
                'category' => 'sk',
                'label' => 'SK Pengangkatan Guru / Tenaga Honorer Sekolah',
                'icon' => '📄',
                'judul' => 'KEPUTUSAN KEPALA {NAMA_SEKOLAH}',
                'format' => 'keputusan',
                'target' => 'guru',
                'show_acara' => false,
                'perihal' => 'SK Penugasan Guru / Pegawai Tidak Tetap Sekolah',
                'keperluan_default' => 'Penugasan Guru / Tenaga Kependidikan Tidak Tetap pada {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN}',
                'sk_tentang' => 'PENUGASAN PENDIDIK / TENAGA KEPENDIDIKAN NON-ASN PADA {NAMA_SEKOLAH} TAHUN AJARAN {TAHUN_AJARAN}',
                'sk_menimbang' => "a. bahwa untuk memenuhi kebutuhan tenaga pendidik/kependidikan guna menjamin kelancaran kegiatan belajar mengajar di {NAMA_SEKOLAH}, perlu menugaskan tenaga pendidik/kependidikan tidak tetap;\nb. bahwa yang namanya tercantum di bawah ini dipandang cakap, berkelakuan baik, serta bersedia melaksanakan tugas sesuai peraturan sekolah.",
                'sk_mengingat' => "1. Undang-Undang Nomor 20 Tahun 2003 tentang Sistem Pendidikan Nasional;\n2. Peraturan Pemerintah tentang Pengelolaan dan Penyelenggaraan Pendidikan;\n3. Rencana Kerja dan Anggaran Sekolah (RKAS) {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN}.",
                'sk_memperhatikan' => 'Kebutuhan formasi guru kelas/mapel dan tenaga administrasi di {NAMA_SEKOLAH}.',
                'sk_kesatu' => 'Menugaskan guru/tenaga kependidikan yang identitasnya tercantum dalam keputusan ini untuk melaksanakan tugas mengajar / administrasi sekolah pada {NAMA_SEKOLAH} terhitung mulai awal Tahun Ajaran {TAHUN_AJARAN}.',
                'sk_kedua' => 'Yang bersangkutan wajib mematuhi jam kerja, menyusun administrasi pembelajaran, dan melaksanakan instruksi kedinasan yang diberikan Kepala Sekolah.',
                'sk_ketiga' => 'Honorarium diberikan sesuai kemampuan anggaran dan ketentuan pengelolaan dana sekolah yang berlaku.',
                'sk_keempat' => 'Keputusan ini mulai berlaku pada tanggal ditetapkan dan berakhir apabila kebutuhan formasi telah terpenuhi oleh ASN atau terjadi pelanggaran disiplin.',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],

            /* === KATEGORI 5: KEUANGAN BOSP, PERNYATAAN, BERITA ACARA & DINAS === */
            'sptjm_bos' => [
                'category' => 'keuangan',
                'label' => 'SPTJM Dana BOSP / Dapodik / PIP',
                'icon' => '🛡️',
                'judul' => 'SURAT PERNYATAAN TANGGUNG JAWAB MUTLAK (SPTJM)',
                'format' => 'keterangan',
                'target' => 'guru',
                'show_acara' => false,
                'perihal' => 'Surat Pernyataan Tanggung Jawab Mutlak (SPTJM)',
                'keperluan_default' => 'Kebenaran data Dapodik, laporan pertanggungjawaban Dana BOSP, dan kelayakan penerima Program Indonesia Pintar (PIP)',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini, selaku Penanggung Jawab Satuan Pendidikan pada {NAMA_SEKOLAH}:',
                'isi_penutup' => 'Dengan ini menyatakan dengan sesungguhnya bahwa saya bertanggung jawab mutlak atas: {KEPERLUAN} sesuai dokumen pendukung yang sah dan peraturan perundang-undangan yang berlaku.' . "\n\n" . 'Apabila di kemudian hari terdapat ketidaksesuaian data maupun penyimpangan, saya bersedia mempertanggungjawabkan secara hukum sesuai ketentuan yang berlaku. Demikian SPTJM ini dibuat dengan sebenarnya.',
            ],
            'pengantar_spj' => [
                'category' => 'keuangan',
                'label' => 'Surat Pengantar SPJ BOSP / Laporan Sekolah',
                'icon' => '📦',
                'judul' => 'SURAT PENGANTAR',
                'format' => 'dinas',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'Penyampaian Laporan Pertanggungjawaban (SPJ) BOSP / Laporan Bulanan',
                'keperluan_default' => 'Laporan Realisasi Anggaran dan SPJ Dana BOSP Tahap / Triwulan Tahun {TAHUN_AJARAN} (1 bundel lengkap)',
                'kepada_default' => 'Yth. Kepala Dinas Pendidikan Kabupaten {KABUPATEN} (u.p. Tim Manajemen BOSP / Korwil Kec. {KECAMATAN})',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Bersama ini kami kirimkan berkas dokumen laporan administrasi keuangan/kegiatan dari {NAMA_SEKOLAH} dengan rincian sebagai berikut:' . "\n\n" . '1. Jenis Berkas : {KEPERLUAN}' . "\n" . '2. Jumlah : 1 (satu) bundel berkas asli / salinan sah' . "\n" . '3. Keterangan : Disampaikan untuk bahan pemeriksaan, verifikasi, dan arsip dinas.',
                'isi_penutup' => 'Demikian surat pengantar ini kami sampaikan. Atas perhatian dan kerja samanya kami ucapkan terima kasih.',
            ],
            'pakta_integritas' => [
                'category' => 'keuangan',
                'label' => 'Pakta Integritas (BOSP / ANBK / SPMB)',
                'icon' => '🤝',
                'judul' => 'PAKTA INTEGRITAS',
                'format' => 'keterangan',
                'target' => 'guru',
                'show_acara' => false,
                'perihal' => 'Pakta Integritas Pelaksanaan Program / Anggaran Sekolah',
                'keperluan_default' => 'Pelaksanaan Pengelolaan Dana BOSP / Penyelenggaraan ANBK / SPMB Tahun {TAHUN_AJARAN} yang bersih dan bebas KKN',
                'isi_pembuka' => 'Saya yang bertanda tangan / identitas pejabat pelaksana tugas di bawah ini pada {NAMA_SEKOLAH}, dalam rangka pelaksanaan {KEPERLUAN}, dengan ini menyatakan berjanji:',
                'isi_penutup' => "1. Akan berperan secara proaktif dalam upaya pencegahan dan pemberantasan Korupsi, Kolusi, dan Nepotisme (KKN) serta tidak melibatkan diri dalam perbuatan tercela;\n2. Tidak meminta atau menerima pemberian secara langsung atau tidak langsung berupa suap, hadiah, bantuan, atau bentuk lainnya yang tidak sesuai ketentuan yang berlaku;\n3. Bersikap transparan, jujur, objektif, dan akuntabel dalam melaksanakan tugas sesuai RKAS dan juknis yang berlaku;\n4. Apabila melanggar hal-hal tersebut di atas, siap menerima sanksi moral, administratif, dan tuntutan hukum sesuai peraturan perundang-undangan.\n\nDemikian Pakta Integritas ini dibuat dengan kesadaran penuh tanpa ada paksaan dari pihak manapun.",
            ],
            'berita_acara' => [
                'category' => 'keuangan',
                'label' => 'Berita Acara Rapat / Kegiatan / Serah Terima',
                'icon' => '📑',
                'judul' => 'BERITA ACARA KEGIATAN / RAPAT DINAS',
                'format' => 'keterangan',
                'target' => 'none',
                'show_acara' => true,
                'perihal' => 'Berita Acara Pelaksanaan Rapat / Serah Terima / Verifikasi',
                'keperluan_default' => 'Rapat Dewan Guru & Komite Sekolah tentang Penyusunan RKAS / Kenaikan Kelas / Kelulusan Siswa',
                'isi_pembuka' => 'Pada hari dan tanggal di bawah ini, telah dilaksanakan kegiatan rapat / serah terima / verifikasi di {NAMA_SEKOLAH}, Kecamatan {KECAMATAN}, Kabupaten {KABUPATEN}, dengan rincian pelaksanaan sebagai berikut:',
                'isi_penutup' => 'Kegiatan berlangsung dengan tertib, lancar, dan menghasilkan kesepakatan bersama untuk ditindaklanjuti sebagaimana mestinya (daftar hadir terlampir).' . "\n\n" . 'Demikian Berita Acara ini dibuat dengan sesungguhnya untuk dapat dipergunakan sebagai dokumen pertanggungjawaban resmi sekolah.',
            ],
            'permohonan_sarpras' => [
                'category' => 'keuangan',
                'label' => 'Permohonan Bantuan / Narasumber / Pinjam Tempat',
                'icon' => '🏫',
                'judul' => 'PERMOHONAN KEGIATAN / KERJASAMA',
                'format' => 'dinas',
                'target' => 'none',
                'show_acara' => true,
                'perihal' => 'Permohonan Bantuan Sarpras / Narasumber / Peminjaman Fasilitas',
                'keperluan_default' => 'Permohonan dukungan narasumber / pemeriksaan kesehatan berkala / peminjaman fasilitas untuk kegiatan sekolah',
                'kepada_default' => 'Yth. Pimpinan Instansi / Puskesmas / Kepala Desa / Ketua Komite Sekolah',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Dalam rangka menunjang kelancaran program pembelajaran dan pembinaan peserta didik pada {NAMA_SEKOLAH}, bersama surat ini kami mengajukan permohonan terkait {KEPERLUAN} yang direncanakan akan dilaksanakan pada:',
                'isi_penutup' => 'Besar harapan kami Bapak/Ibu berkenan mengabulkan permohonan ini demi terselenggaranya kegiatan tersebut dengan baik.' . "\n\n" . 'Atas perhatian, dukungan, dan kerja sama yang baik kami sampaikan terima kasih.',
            ],
            'surat_kuasa' => [
                'category' => 'keuangan',
                'label' => 'Surat Kuasa Pengambilan / Pengurusan Dinas',
                'icon' => '✍️',
                'judul' => 'SURAT KUASA',
                'format' => 'keterangan',
                'target' => 'guru',
                'show_acara' => false,
                'perihal' => 'Surat Kuasa Pengurusan Administrasi / Pencairan Bank Sekolah',
                'keperluan_default' => 'Pengambilan dokumen ijazah / blangko / pengurusan rekening dinas atas nama {NAMA_SEKOLAH}',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH} ({KEPALA_SEKOLAH}, NIP. {NIP_KEPALA}), selaku Pemberi Kuasa, dengan ini memberikan kuasa kepada:',
                'isi_penutup' => 'Untuk bertindak atas nama {NAMA_SEKOLAH} dalam melaksanakan urusan: {KEPERLUAN}, termasuk menandatangani tanda terima dokumen yang sah.' . "\n\n" . 'Demikian Surat Kuasa ini dibuat untuk dipergunakan sebagaimana mestinya.',
            ],
            'surat_umum' => [
                'category' => 'keuangan',
                'label' => 'Surat Keterangan / Dinas Umum (Bebas Edit)',
                'icon' => '📝',
                'judul' => 'SURAT KETERANGAN',
                'format' => 'dinas',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'Surat Pemberitahuan / Keterangan Resmi',
                'keperluan_default' => 'Pemberitahuan resmi kegiatan sekolah',
                'kepada_default' => 'Yth. Bapak/Ibu / Instansi Tujuan',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Melalui surat ini kami sampaikan hal terkait {KEPERLUAN} di {NAMA_SEKOLAH}.',
                'isi_penutup' => 'Demikian surat ini kami sampaikan. Atas perhatian dan kerja sama yang baik kami ucapkan terima kasih.',
            ],

            /* === KATEGORI 6: ASET & BARANG MILIK DAERAH (BMD / ATISISBADA) === */
            'bmd_hapus_rumdin' => [
                'category' => 'bmd',
                'label' => 'Usulan Penghapusan BMD (Rumah Dinas)',
                'icon' => '🏚️',
                'judul' => 'USULAN PENGHAPUSAN BARANG MILIK DAERAH BERUPA RUMAH DINAS',
                'format' => 'bmd_hapus_rumdin',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'Usulan Penghapusan Barang Milik Daerah Berupa Rumah Dinas',
                'keperluan_default' => 'Tindak lanjut usulan penghapusan Barang Milik Daerah berupa bangunan rumah dinas',
                'kepada_default' => 'Yth. Kepala Dinas Pendidikan Kabupaten Bogor',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],
            'bmd_alih_rumdin' => [
                'category' => 'bmd',
                'label' => 'Permohonan Alih Fungsi Rumah Dinas (+ Foto 4 Sisi)',
                'icon' => '🏠',
                'judul' => 'SURAT PERNYATAAN PERMOHONAN ALIH FUNGSI RUMAH DINAS',
                'format' => 'bmd_alih_rumdin',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'Surat Pernyataan Permohonan Alih Fungsi Rumah Dinas',
                'keperluan_default' => 'Permohonan alih fungsi bangunan rumah dinas menjadi fasilitas penunjang kegiatan sekolah',
                'kepada_default' => 'Kepala Dinas Pendidikan Kabupaten Bogor',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],
            'bmd_hilang_rumdin' => [
                'category' => 'bmd',
                'label' => 'Penertiban Rumah Dinas Tidak Diketahui Fisiknya',
                'icon' => '🔎',
                'judul' => 'USULAN PENERTIBAN ADMINISTRASI BMD RUMAH DINAS',
                'format' => 'bmd_hilang_rumdin',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'Usulan Penertiban Administrasi BMD Berupa Rumah Dinas yang Tidak Diketahui Keberadaan Fisiknya',
                'keperluan_default' => 'Penertiban administrasi aset rumah dinas yang tidak diketahui keberadaan fisiknya',
                'kepada_default' => 'Yth. Kepala Dinas Pendidikan Kabupaten Bogor',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],
            'bmd_klarifikasi_buku' => [
                'category' => 'bmd',
                'label' => 'Klarifikasi Buku BMD Atisisbada (Bundel 6 Dokumen)',
                'icon' => '📚',
                'judul' => 'KLARIFIKASI PENCATATAN BARANG MILIK DAERAH BERUPA BUKU',
                'format' => 'bmd_klarifikasi_buku',
                'target' => 'none',
                'show_acara' => false,
                'perihal' => 'Klarifikasi Pencatatan Barang Milik Daerah Berupa Buku',
                'keperluan_default' => 'Klarifikasi dan penertiban administrasi pencatatan buku pelajaran siswa pada aplikasi Atisisbada',
                'kepada_default' => 'Yth. Kepala Dinas Pendidikan Kabupaten Bogor',
                'isi_pembuka' => '',
                'isi_penutup' => '',
            ],
        ];
    }
}

if (!function_exists('surat_int_romawi')) {
    /**
     * Mengubah bilangan bulat positif menjadi angka Romawi (I..C).
     */
    function surat_int_romawi(int $num): string
    {
        if ($num <= 0) return 'I';
        $map = [
            100 => 'C', 90 => 'XC', 50 => 'L', 40 => 'XL',
            10 => 'X', 9 => 'IX', 5 => 'V', 4 => 'IV', 1 => 'I',
        ];
        $res = '';
        $n = min($num, 399);
        foreach ($map as $val => $sym) {
            while ($n >= $val) {
                $res .= $sym;
                $n -= $val;
            }
        }
        return $res;
    }
}

if (!function_exists('surat_sppd_tanggal_list')) {
    /**
     * Menghasilkan daftar tanggal perjalanan dinas (format Y-m-d) untuk rincian Lembar Belakang SPPD.
     */
    function surat_sppd_tanggal_list(string $startDate, string $endDate, bool $skipSunday = true, int $maxRows = 15): array
    {
        $tsStart = strtotime($startDate);
        $tsEnd = strtotime($endDate);
        if (!$tsStart) $tsStart = time();
        if (!$tsEnd || $tsEnd < $tsStart) $tsEnd = $tsStart;

        $dates = [];
        $cur = strtotime(date('Y-m-d', $tsStart));
        $limit = strtotime(date('Y-m-d', $tsEnd));
        $guard = 0;
        while ($cur <= $limit && count($dates) < max(1, $maxRows) && $guard < 60) {
            $guard++;
            if (!$skipSunday || (int)date('w', $cur) !== 0) {
                $dates[] = date('Y-m-d', $cur);
            }
            $cur = strtotime('+1 day', $cur);
        }

        if (empty($dates)) {
            $dates[] = date('Y-m-d', $tsStart);
        }
        return $dates;
    }
}

if (!function_exists('surat_piagam_themes')) {
    /**
     * Tema warna bingkai ornamental Piagam Penghargaan.
     */
    function surat_piagam_themes(): array
    {
        return [
            'emas_klasik' => [
                'label'   => 'Emas & Navy Klasik',
                'primary' => '#1e3a8a',
                'accent'  => '#c59b27',
                'soft'    => '#fef3c7',
                'bg'      => '#fffdf7',
                'ink'     => '#0f172a',
            ],
            'zamrud_islami' => [
                'label'   => 'Zamrud & Emas (Pramuka / Kaligrafi)',
                'primary' => '#065f46',
                'accent'  => '#ca8a04',
                'soft'    => '#d1fae5',
                'bg'      => '#f8fffb',
                'ink'     => '#064e3b',
            ],
            'garuda_merah' => [
                'label'   => 'Merah Emas Nusantara (Lomba / Upacara)',
                'primary' => '#991b1b',
                'accent'  => '#d97706',
                'soft'    => '#fee2e2',
                'bg'      => '#fffafa',
                'ink'     => '#450a0a',
            ],
            'biru_akademik' => [
                'label'   => 'Biru Royal Akademik (Peringkat / OSN)',
                'primary' => '#1d4ed8',
                'accent'  => '#d97706',
                'soft'    => '#dbeafe',
                'bg'      => '#f8fbff',
                'ink'     => '#0f172a',
            ],
            'biru_digital' => [
                'label'   => 'Biru Modern Digital (Ala Kartu Siswa)',
                'primary' => '#0284c7',
                'accent'  => '#00b4d8',
                'soft'    => '#e0f2fe',
                'bg'      => '#f8fbff',
                'ink'     => '#0f172a',
            ],
            'ungu_seni' => [
                'label'   => 'Ungu Emas Seni & Silat / Drumband',
                'primary' => '#6b21a8',
                'accent'  => '#ca8a04',
                'soft'    => '#f3e8ff',
                'bg'      => '#fdfaff',
                'ink'     => '#3b0764',
            ],
        ];
    }
}

if (!function_exists('surat_piagam_presets')) {
    /**
     * Daftar pilihan cepat kategori peringkat kelas & ekstrakurikuler untuk Piagam Penghargaan.
     */
    function surat_piagam_presets(): array
    {
        return [
            'peringkat' => [
                ['key' => 'Peringkat I', 'badge' => 'PERINGKAT I (PERTAMA)', 'uraian' => 'Atas prestasi gemilang meraih Peringkat I (Pertama) di {KELAS} pada Semester {SEMESTER} Tahun Ajaran {TAHUN_AJARAN}. Semoga terus menjadi teladan dan berprestasi lebih tinggi.'],
                ['key' => 'Peringkat II', 'badge' => 'PERINGKAT II (KEDUA)', 'uraian' => 'Atas prestasi membanggakan meraih Peringkat II (Kedua) di {KELAS} pada Semester {SEMESTER} Tahun Ajaran {TAHUN_AJARAN}. Semoga terus meningkatkan semangat belajar dan berprestasi.'],
                ['key' => 'Peringkat III', 'badge' => 'PERINGKAT III (KETIGA)', 'uraian' => 'Atas prestasi membanggakan meraih Peringkat III (Ketiga) di {KELAS} pada Semester {SEMESTER} Tahun Ajaran {TAHUN_AJARAN}. Terus pertahankan ketekunan dan semangat belajarnya.'],
                ['key' => 'Juara Umum', 'badge' => 'JUARA UMUM', 'uraian' => 'Atas prestasi luar biasa meraih predikat Juara Umum dengan capaian nilai terbaik pada Tahun Ajaran {TAHUN_AJARAN}.'],
                ['key' => 'Siswa Teladan', 'badge' => 'SISWA TELADAN & BERPRESTASI', 'uraian' => 'Atas keteladanan sikap, kedisiplinan, akhlak mulia, serta keaktifan belajar di {KELAS} pada Tahun Ajaran {TAHUN_AJARAN}.'],
                ['key' => 'Siswa Terrajin', 'badge' => 'SISWA TERRAJIN & DISIPLIN', 'uraian' => 'Atas kedisiplinan kehadiran dan ketertiban mengikuti pembelajaran di {KELAS} pada Tahun Ajaran {TAHUN_AJARAN}.'],
            ],
            'ekskul_bidang' => [
                ['key' => 'Pramuka', 'theme' => 'zamrud_islami', 'emblem' => '⚜️', 'label' => 'Ekstrakurikuler Pramuka'],
                ['key' => 'Drumband', 'theme' => 'ungu_seni', 'emblem' => '🥁', 'label' => 'Ekstrakurikuler Drumband'],
                ['key' => 'Kaligrafi', 'theme' => 'zamrud_islami', 'emblem' => '✒️', 'label' => 'Ekstrakurikuler Kaligrafi'],
                ['key' => 'Silat', 'theme' => 'garuda_merah', 'emblem' => '🥋', 'label' => 'Ekstrakurikuler Pencak Silat'],
                ['key' => 'Tahfidz', 'theme' => 'zamrud_islami', 'emblem' => '📖', 'label' => 'Ekstrakurikuler Tahfidz Al-Qur\'an'],
                ['key' => 'Paskibra', 'theme' => 'garuda_merah', 'emblem' => '🚩', 'label' => 'Ekstrakurikuler Paskibra'],
                ['key' => 'Olahraga', 'theme' => 'biru_akademik', 'emblem' => '⚽', 'label' => 'Bidang Olahraga & Atletik'],
                ['key' => 'Seni Tari', 'theme' => 'ungu_seni', 'emblem' => '🎭', 'label' => 'Seni Tari / Paduan Suara'],
                ['key' => 'Lomba Mapel', 'theme' => 'emas_klasik', 'emblem' => '🏅', 'label' => 'Lomba Akademik / OSN / FLS2N'],
            ],
            'ekskul_capaian' => [
                ['key' => 'Peserta Terbaik', 'badge' => 'PESERTA TERBAIK {BIDANG}', 'uraian' => 'Atas keaktifan, dedikasi, keterampilan, dan prestasi terbaik dalam kegiatan {BIDANG} Tahun Ajaran {TAHUN_AJARAN}.'],
                ['key' => 'Juara I', 'badge' => 'JUARA I — {BIDANG}', 'uraian' => 'Atas prestasi gemilang meraih Juara I dalam ajang kegiatan / lomba {BIDANG} yang diselenggarakan pada Tahun Ajaran {TAHUN_AJARAN}.'],
                ['key' => 'Juara II', 'badge' => 'JUARA II — {BIDANG}', 'uraian' => 'Atas prestasi membanggakan meraih Juara II dalam ajang kegiatan / lomba {BIDANG} Tahun Ajaran {TAHUN_AJARAN}.'],
                ['key' => 'Juara III', 'badge' => 'JUARA III — {BIDANG}', 'uraian' => 'Atas prestasi membanggakan meraih Juara III dalam ajang kegiatan / lomba {BIDANG} Tahun Ajaran {TAHUN_AJARAN}.'],
                ['key' => 'Anggota Teraktif', 'badge' => 'ANGGOTA TERAKTIF & DISIPLIN — {BIDANG}', 'uraian' => 'Atas semangat, kedisiplinan latihan, dan kontribusi aktif selama mengikuti pembinaan {BIDANG} Tahun Ajaran {TAHUN_AJARAN}.'],
                ['key' => 'Penghargaan Khusus', 'badge' => 'PENGHARGAAN PRESTASI — {BIDANG}', 'uraian' => 'Atas partisipasi aktif dan pencapaian membanggakan dalam bidang {BIDANG} pada Tahun Ajaran {TAHUN_AJARAN}.'],
            ],
        ];
    }
}

if (!function_exists('surat_piagam_fonts')) {
    /**
     * Pilihan gaya tipografi (font) untuk Piagam Penghargaan beserta fallback sistem.
     */
    function surat_piagam_fonts(): array
    {
        return [
            'serif_klasik' => [
                'label'       => 'Klasik Resmi (Georgia / Times)',
                'title'       => "Georgia, 'Times New Roman', serif",
                'name'        => "Georgia, 'Times New Roman', serif",
                'body'        => "Georgia, 'Times New Roman', serif",
                'name_italic' => false,
                'name_scale'  => 1.0,
            ],
            'kaligrafi_emas' => [
                'label'       => 'Elegan + Nama Kaligrafi (Cinzel + Great Vibes)',
                'title'       => "'Cinzel', Georgia, serif",
                'name'        => "'Great Vibes', 'Brush Script MT', Georgia, cursive",
                'body'        => "'Lora', Georgia, serif",
                'name_italic' => false,
                'name_scale'  => 1.25,
            ],
            'script_penghargaan' => [
                'label'       => 'Piagam Artistik (Playfair + Alex Brush)',
                'title'       => "'Playfair Display', Georgia, serif",
                'name'        => "'Alex Brush', 'Monotype Corsiva', 'Times New Roman', cursive",
                'body'        => "'Playfair Display', Georgia, serif",
                'name_italic' => false,
                'name_scale'  => 1.28,
            ],
            'akademik_mewah' => [
                'label'       => 'Mewah Akademik (Playfair Display + Lora)',
                'title'       => "'Playfair Display', Georgia, serif",
                'name'        => "'Playfair Display', Georgia, serif",
                'body'        => "'Lora', Georgia, serif",
                'name_italic' => true,
                'name_scale'  => 1.0,
            ],
            'modern_tegas' => [
                'label'       => 'Modern Bersih (Plus Jakarta Sans)',
                'title'       => "'Plus Jakarta Sans', Arial, sans-serif",
                'name'        => "'Plus Jakarta Sans', Arial, sans-serif",
                'body'        => "'Plus Jakarta Sans', Arial, sans-serif",
                'name_italic' => false,
                'name_scale'  => 0.92,
            ],
            'book_antiqua' => [
                'label'       => 'Klasik Tradisional (Palatino / Antiqua)',
                'title'       => "'Palatino Linotype', 'Book Antiqua', Palatino, serif",
                'name'        => "'Palatino Linotype', 'Book Antiqua', Palatino, serif",
                'body'        => "'Palatino Linotype', 'Book Antiqua', Palatino, serif",
                'name_italic' => false,
                'name_scale'  => 1.0,
            ],
            'digital_futuristik' => [
                'label'       => 'Modern Digital (Orbitron + Plus Jakarta)',
                'title'       => "'Orbitron', 'Plus Jakarta Sans', Arial, sans-serif",
                'name'        => "'Plus Jakarta Sans', 'Segoe UI', Arial, sans-serif",
                'body'        => "'Plus Jakarta Sans', 'Segoe UI', Arial, sans-serif",
                'name_italic' => false,
                'name_scale'  => 0.92,
            ],
        ];
    }
}

if (!function_exists('surat_piagam_styles')) {
    /**
     * Pilihan gaya desain tata letak Piagam Penghargaan (Klasik vs Modern).
     */
    function surat_piagam_styles(): array
    {
        return [
            'klasik' => [
                'label' => '📜 Klasik Formal',
                'desc'  => 'Bingkai ornamen ganda klasik, resmi untuk piagam sekolah.',
            ],
            'modern_geometris' => [
                'label' => '✨ Modern Geometris',
                'desc'  => 'Tata letak kontemporer dengan pita sudut geometris & foto siswa.',
            ],
            'modern_spotlight' => [
                'label' => '💎 Modern Pita Samping',
                'desc'  => 'Pita gradien modern di sisi kiri lengkap dengan bingkai foto siswa.',
            ],
            'modern_digital' => [
                'label' => '💠 Biru Modern Digital',
                'desc'  => 'Nuansa futuristik biru cyan ala Kartu Siswa SICIBU dengan foto siswa.',
            ],
        ];
    }
}
