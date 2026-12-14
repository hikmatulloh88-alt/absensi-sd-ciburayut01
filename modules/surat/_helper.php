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
                'desc'  => 'Standar resmi terbaru untuk SD Negeri di bawah Pemda/Dinas Pendidikan Kab. Bogor: 400.3.5 (Administrasi Umum SD) & sub-kode 400.3.5.1 s.d. 400.3.5.6 (400.3.5.4 untuk Piagam/Penghargaan).',
                'codes' => [
                    'sk_aktif'       => '400.3.5',
                    'sk_kelakuan'    => '400.3.5',
                    'sk_mutasi'      => '400.3.5',
                    'panggilan_ortu' => '400.3.5',
                    'undangan_ortu'  => '400.3.5',
                    'surat_tugas'    => '400.3.5',
                    'sppd'           => '400.3.5',
                    'surat_umum'     => '400.3.5',
                    'piagam'         => '400.3.5.4',
                ],
            ],
            'permendagri_83_subjek' => [
                'label' => 'Permendagri 83/2022 Campuran Subjek (400.3.5 / 000 / 800)',
                'desc'  => 'Memisahkan subjek umum Pemda: 400.3.5 (Kesiswaan/SD), 400.3.5.4 (Piagam), 000.1.5 (Undangan), 800.1.11.1 (Surat Tugas Pegawai), 000.1.2.3 (Perjalanan Dinas).',
                'codes' => [
                    'sk_aktif'       => '400.3.5',
                    'sk_kelakuan'    => '400.3.5',
                    'sk_mutasi'      => '400.3.5',
                    'panggilan_ortu' => '400.3.5',
                    'surat_umum'     => '400.3.5',
                    'undangan_ortu'  => '000.1.5',
                    'surat_tugas'    => '800.1.11.1',
                    'sppd'           => '000.1.2.3',
                    'piagam'         => '400.3.5.4',
                ],
            ],
            'klasik_421' => [
                'label' => 'Klasik SD / Permendagri 78 Tahun 2012 (421.2 / 005 / 800 / 094)',
                'desc'  => 'Pola kode klasifikasi lama SD yang masih sering dipakai: 421.2 (SD), 422.1 (Mutasi), 005 (Undangan), 800 (Tugas), 094 (SPPD).',
                'codes' => [
                    'sk_aktif'       => '421.2',
                    'sk_kelakuan'    => '421.2',
                    'sk_mutasi'      => '422.1',
                    'panggilan_ortu' => '421.2',
                    'surat_umum'     => '421.2',
                    'undangan_ortu'  => '005',
                    'surat_tugas'    => '800',
                    'sppd'           => '094',
                    'piagam'         => '421.2',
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
                    '800.1.11.1'=> '800.1.11.1 — Surat Tugas Pegawai (Permendagri 83/2022)',
                    '000.1.2.3' => '000.1.2.3 — Perjalanan Dinas Pegawai (Permendagri 83/2022)',
                    '421.2'     => '421.2 — Sekolah Dasar Klasik (Permendagri 78/2012)',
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

if (!function_exists('surat_catalog')) {
    function surat_catalog(): array
    {
        return [
            'sk_aktif' => [
                'label' => 'Surat Keterangan Aktif Siswa',
                'icon' => '🎓',
                'judul' => 'SURAT KETERANGAN AKTIF BERSEKOLAH',
                'format' => 'keterangan',
                'target' => 'siswa',
                'perihal' => 'Surat Keterangan Masih Bersekolah / Aktif',
                'keperluan_default' => 'Persyaratan administrasi beasiswa / PIP / kependudukan',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, Kecamatan {KECAMATAN}, Kabupaten {KABUPATEN}, menerangkan dengan sebenarnya bahwa:',
                'isi_penutup' => 'Adalah benar-benar peserta didik aktif pada {NAMA_SEKOLAH} Tahun Ajaran {TAHUN_AJARAN}. Surat keterangan ini dibuat untuk keperluan: {KEPERLUAN}.' . "\n\n" . 'Demikian surat keterangan ini dibuat dengan sebenarnya agar dapat dipergunakan sebagaimana mestinya.',
            ],
            'sk_kelakuan' => [
                'label' => 'Surat Keterangan Berkelakuan Baik',
                'icon' => '🏅',
                'judul' => 'SURAT KETERANGAN BERKELAKUAN BAIK',
                'format' => 'keterangan',
                'target' => 'siswa',
                'perihal' => 'Surat Keterangan Berkelakuan Baik',
                'keperluan_default' => 'Persyaratan pendaftaran peserta didik baru / lomba / beasiswa',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, menerangkan dengan sesungguhnya bahwa:',
                'isi_penutup' => 'Selama menjadi peserta didik di {NAMA_SEKOLAH}, nama tersebut di atas berkelakuan baik, menaati tata tertib sekolah, serta tidak pernah terlibat tindakan pelanggaran disiplin maupun tindak pidana.' . "\n\n" . 'Surat keterangan ini diberikan untuk keperluan: {KEPERLUAN}. Demikian agar dapat dipergunakan seperlunya.',
            ],
            'sk_mutasi' => [
                'label' => 'Surat Keterangan Pindah / Mutasi',
                'icon' => '🔄',
                'judul' => 'SURAT KETERANGAN PINDAH SEKOLAH',
                'format' => 'keterangan',
                'target' => 'siswa',
                'perihal' => 'Surat Keterangan Pindah / Mutasi Keluar',
                'keperluan_default' => 'Pindah sekolah ke SD tujuan mengikuti orang tua/wali',
                'isi_pembuka' => 'Yang bertanda tangan di bawah ini Kepala {NAMA_SEKOLAH}, menerangkan bahwa peserta didik berikut:',
                'isi_penutup' => 'Berdasarkan permohonan orang tua/wali murid karena alasan pindah domisili / keluarga, peserta didik tersebut dinyatakan pindah dari {NAMA_SEKOLAH} menuju sekolah tujuan ({KEPERLUAN}).' . "\n\n" . 'Demikian surat keterangan pindah sekolah ini dibuat untuk digunakan dalam proses administrasi mutasi siswa dan Dapodik.',
            ],
            'undangan_ortu' => [
                'label' => 'Undangan Rapat / Pembagian Rapor',
                'icon' => '📨',
                'judul' => 'UNDANGAN',
                'format' => 'dinas',
                'target' => 'kelas',
                'perihal' => 'Undangan Rapat Orang Tua / Pembagian Rapor',
                'keperluan_default' => 'Rapat koordinasi sekolah & pembagian rapor semester',
                'kepada_default' => 'Yth. Bapak/Ibu Orang Tua / Wali Murid',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Sehubungan dengan agenda kegiatan sekolah, kami mengharap kehadiran Bapak/Ibu Orang Tua/Wali Murid pada:',
                'isi_penutup' => 'Mengingat pentingnya acara tersebut, dimohon Bapak/Ibu hadir tepat pada waktunya. Atas perhatian dan kerja sama Bapak/Ibu kami ucapkan terima kasih.',
            ],
            'panggilan_ortu' => [
                'label' => 'Surat Panggilan Orang Tua / Wali',
                'icon' => '📣',
                'judul' => 'PEMANGGILAN ORANG TUA / WALI',
                'format' => 'dinas',
                'target' => 'siswa',
                'perihal' => 'Pemanggilan Orang Tua / Wali Peserta Didik',
                'keperluan_default' => 'Konsultasi kehadiran / pembinaan akademik peserta didik',
                'kepada_default' => 'Yth. Orang Tua / Wali dari Siswa',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Mengharap kehadiran Bapak/Ibu Orang Tua / Wali peserta didik di bawah ini:',
                'isi_penutup' => 'Untuk hadir ke {NAMA_SEKOLAH} guna membahas hal penting terkait: {KEPERLUAN}.' . "\n\n" . 'Atas perhatian dan kehadirannya kami sampaikan terima kasih.',
            ],
            'surat_tugas' => [
                'label' => 'Surat Tugas Guru / Pembina',
                'icon' => '🧑‍🏫',
                'judul' => 'SURAT TUGAS',
                'format' => 'keterangan',
                'target' => 'guru',
                'perihal' => 'Surat Tugas Kedinasan Guru / Pegawai',
                'keperluan_default' => 'Mengikuti rapat koordinasi / KKG / kegiatan dinas pendidikan',
                'isi_pembuka' => 'Kepala {NAMA_SEKOLAH}, Kecamatan {KECAMATAN}, Kabupaten {KABUPATEN}, dengan ini menugaskan kepada:',
                'isi_penutup' => 'Untuk melaksanakan tugas: {KEPERLUAN}.' . "\n\n" . 'Surat tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab dan melaporkan hasilnya setelah kegiatan selesai.',
            ],
            'sppd' => [
                'label' => 'Surat Perintah Perjalanan Dinas (SPPD)',
                'icon' => '🧳',
                'judul' => 'SURAT PERINTAH PERJALANAN DINAS (SPPD)',
                'format' => 'sppd',
                'target' => 'guru',
                'perihal' => 'Surat Perintah Perjalanan Dinas (SPPD)',
                'keperluan_default' => 'Mengikuti kegiatan kedinasan / pelatihan / rapat kerja',
                'kepada_default' => 'Guru / Pegawai yang Ditugaskan',
                'isi_pembuka' => 'Pejabat yang berwenang memerintahkan perjalanan dinas berdasarkan surat tugas/penugasan yang berlaku:',
                'isi_penutup' => 'Telah diperiksa dengan keterangan bahwa perjalanan tersebut di atas dilakukan atas perintahnya dalam waktu yang sesingkat-singkatnya.',
            ],
            'surat_umum' => [
                'label' => 'Surat Keterangan / Dinas Umum',
                'icon' => '📝',
                'judul' => 'SURAT KETERANGAN',
                'format' => 'dinas',
                'target' => 'none',
                'perihal' => 'Surat Pemberitahuan / Keterangan Resmi',
                'keperluan_default' => 'Pemberitahuan resmi kegiatan sekolah',
                'kepada_default' => 'Yth. Bapak/Ibu / Instansi Tujuan',
                'isi_pembuka' => 'Dengan hormat,' . "\n" . 'Melalui surat ini kami sampaikan hal terkait {KEPERLUAN} di {NAMA_SEKOLAH}.',
                'isi_penutup' => 'Demikian surat ini kami sampaikan. Atas perhatian dan kerja sama yang baik kami ucapkan terima kasih.',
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
