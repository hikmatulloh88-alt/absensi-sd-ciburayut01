<?php
/**
 * Bootstrap & Helper Modul e-Rapor Kurikulum Merdeka (Ala I Nyoman Pasek)
 * Otomatis membuat tabel erapor_* jika belum ada dan melakukan seed Mapel SD standar.
 */

if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    return;
}
if (!function_exists('app_current_school')) {
    $_sb_er = __DIR__ . '/../../config/schema_bootstrap.php';
    if (is_file($_sb_er)) {
        require_once $_sb_er;
    }
}

if (!function_exists('erapor_h')) {
    function erapor_h($v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('erapor_fase')) {
    function erapor_fase(int $tingkat): string
    {
        if ($tingkat >= 1 && $tingkat <= 2) return 'Fase A';
        if ($tingkat >= 3 && $tingkat <= 4) return 'Fase B';
        if ($tingkat >= 5 && $tingkat <= 6) return 'Fase C';
        return '-';
    }
}

/* 1. Pastikan 7 tabel e-Rapor tersedia (idempoten, aman dijalankan berulang) */
$erapor_ddl = [
    "CREATE TABLE IF NOT EXISTS erapor_setting (
        id_setting INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school_id INT UNSIGNED NOT NULL DEFAULT 1,
        id_tahun_ajaran INT UNSIGNED NOT NULL,
        tempat_cetak VARCHAR(100) NOT NULL DEFAULT 'Cigombong',
        tanggal_rapor DATE NOT NULL,
        kepala_sekolah VARCHAR(150) NOT NULL DEFAULT 'Solihat, S.Pd, MM',
        nip_kepala VARCHAR(50) NOT NULL DEFAULT '196910161992122002',
        logo_rapor VARCHAR(255) NULL DEFAULT NULL,
        bobot_slm TINYINT UNSIGNED NOT NULL DEFAULT 50,
        bobot_sas TINYINT UNSIGNED NOT NULL DEFAULT 50,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_erapor_setting_ta (school_id, id_tahun_ajaran),
        CONSTRAINT fk_erapor_set_ta FOREIGN KEY (id_tahun_ajaran)
            REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_mapel (
        id_erapor_mapel INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school_id INT UNSIGNED NOT NULL DEFAULT 1,
        id_mapel INT UNSIGNED NOT NULL,
        tingkat TINYINT UNSIGNED NOT NULL,
        urutan SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        kelompok ENUM('Wajib','Muatan Lokal','Pilihan') NOT NULL DEFAULT 'Wajib',
        aktif TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_erapor_mapel_mid (id_mapel),
        UNIQUE KEY uk_erapor_mapel_tingkat (school_id, id_mapel, tingkat),
        CONSTRAINT fk_erapor_mapel_ref FOREIGN KEY (id_mapel)
            REFERENCES mata_pelajaran(id_mapel) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_tp (
        id_tp INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school_id INT UNSIGNED NOT NULL DEFAULT 1,
        id_mapel INT UNSIGNED NOT NULL,
        tingkat TINYINT UNSIGNED NOT NULL,
        semester ENUM('Gasal','Genap') NOT NULL DEFAULT 'Gasal',
        kode_tp VARCHAR(30) NOT NULL,
        deskripsi_tp TEXT NOT NULL,
        aktif TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_erapor_tp_filter (school_id, id_mapel, tingkat, semester),
        CONSTRAINT fk_erapor_tp_mapel FOREIGN KEY (id_mapel)
            REFERENCES mata_pelajaran(id_mapel) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_nilai_tp (
        id_nilai_tp BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school_id INT UNSIGNED NOT NULL DEFAULT 1,
        id_siswa INT UNSIGNED NOT NULL,
        id_tp INT UNSIGNED NOT NULL,
        id_tahun_ajaran INT UNSIGNED NOT NULL,
        nilai_tp DECIMAL(5,2) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_erapor_ntp_siswa (id_siswa),
        UNIQUE KEY uk_erapor_nilai_tp (school_id, id_siswa, id_tp, id_tahun_ajaran),
        KEY idx_erapor_ntp_tp (id_tp),
        CONSTRAINT fk_erapor_ntp_siswa FOREIGN KEY (id_siswa)
            REFERENCES siswa(id_siswa) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_ntp_tp FOREIGN KEY (id_tp)
            REFERENCES erapor_tp(id_tp) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_ntp_ta FOREIGN KEY (id_tahun_ajaran)
            REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_nilai (
        id_erapor_nilai BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school_id INT UNSIGNED NOT NULL DEFAULT 1,
        id_siswa INT UNSIGNED NOT NULL,
        id_kelas INT UNSIGNED NOT NULL,
        id_mapel INT UNSIGNED NOT NULL,
        id_tahun_ajaran INT UNSIGNED NOT NULL,
        tahun_ajaran VARCHAR(20) NULL,
        tingkat_kelas TINYINT UNSIGNED NULL,
        semester TINYINT UNSIGNED NULL,
        sumatif_lingkup_materi DECIMAL(5,2) NULL,
        sumatif_akhir_semester DECIMAL(5,2) NULL,
        nilai_rapor DECIMAL(5,2) NULL,
        deskripsi_tertinggi TEXT NULL,
        deskripsi_terendah TEXT NULL,
        deskripsi_final TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_erapor_n_siswa (id_siswa),
        UNIQUE KEY uk_erapor_nilai (school_id, id_siswa, id_mapel, id_tahun_ajaran),
        KEY idx_erapor_nilai_kelas (id_kelas, id_tahun_ajaran),
        CONSTRAINT fk_erapor_n_siswa FOREIGN KEY (id_siswa)
            REFERENCES siswa(id_siswa) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_n_kelas FOREIGN KEY (id_kelas)
            REFERENCES kelas(id_kelas) ON DELETE RESTRICT ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_n_mapel FOREIGN KEY (id_mapel)
            REFERENCES mata_pelajaran(id_mapel) ON DELETE RESTRICT ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_n_ta FOREIGN KEY (id_tahun_ajaran)
            REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE RESTRICT ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_ekskul (
        id_erapor_ekskul BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school_id INT UNSIGNED NOT NULL DEFAULT 1,
        id_siswa INT UNSIGNED NOT NULL,
        id_tahun_ajaran INT UNSIGNED NOT NULL,
        id_kelas INT UNSIGNED NULL,
        tahun_ajaran VARCHAR(20) NULL,
        tingkat_kelas TINYINT UNSIGNED NULL,
        semester TINYINT UNSIGNED NULL,
        id_ekskul INT UNSIGNED NULL,
        nama_ekskul VARCHAR(120) NOT NULL,
        predikat VARCHAR(40) NOT NULL DEFAULT 'Baik',
        keterangan TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_erapor_ekskul_siswa (school_id, id_siswa, id_tahun_ajaran),
        CONSTRAINT fk_erapor_ekskul_siswa FOREIGN KEY (id_siswa)
            REFERENCES siswa(id_siswa) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_ekskul_ta FOREIGN KEY (id_tahun_ajaran)
            REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_ekskul_ref FOREIGN KEY (id_ekskul)
            REFERENCES ekstrakurikuler(id_ekskul) ON DELETE SET NULL ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_catatan (
        id_erapor_catatan BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school_id INT UNSIGNED NOT NULL DEFAULT 1,
        id_siswa INT UNSIGNED NOT NULL,
        id_kelas INT UNSIGNED NOT NULL,
        id_tahun_ajaran INT UNSIGNED NOT NULL,
        tahun_ajaran VARCHAR(20) NULL,
        tingkat_kelas TINYINT UNSIGNED NULL,
        semester TINYINT UNSIGNED NULL,
        catatan_wali TEXT NULL,
        prestasi_1 VARCHAR(200) NULL,
        prestasi_1_ket VARCHAR(200) NULL,
        prestasi_2 VARCHAR(200) NULL,
        prestasi_2_ket VARCHAR(200) NULL,
        keputusan_naik VARCHAR(100) NULL,
        sakit INT UNSIGNED NULL DEFAULT NULL,
        izin INT UNSIGNED NULL DEFAULT NULL,
        alpa INT UNSIGNED NULL DEFAULT NULL,
        absen_manual TINYINT(1) NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_erapor_cat_siswa (id_siswa),
        UNIQUE KEY uk_erapor_catatan (school_id, id_siswa, id_tahun_ajaran),
        KEY idx_erapor_catatan_kelas (id_kelas, id_tahun_ajaran),
        CONSTRAINT fk_erapor_cat_siswa FOREIGN KEY (id_siswa)
            REFERENCES siswa(id_siswa) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_cat_kelas FOREIGN KEY (id_kelas)
            REFERENCES kelas(id_kelas) ON DELETE RESTRICT ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_cat_ta FOREIGN KEY (id_tahun_ajaran)
            REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE RESTRICT ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_guru_mapel (
        id_gm INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school_id INT UNSIGNED NOT NULL DEFAULT 1,
        id_guru INT UNSIGNED NOT NULL,
        id_mapel INT UNSIGNED NOT NULL,
        id_kelas INT UNSIGNED NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_erapor_gm_guru (id_guru),
        UNIQUE KEY uk_erapor_gm (school_id, id_guru, id_mapel, id_kelas),
        CONSTRAINT fk_erapor_gm_guru FOREIGN KEY (id_guru)
            REFERENCES guru(id_guru) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_gm_mapel FOREIGN KEY (id_mapel)
            REFERENCES mata_pelajaran(id_mapel) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_gm_kelas FOREIGN KEY (id_kelas)
            REFERENCES kelas(id_kelas) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];

foreach ($erapor_ddl as $sql) {
    try {
        @mysqli_query($koneksi, $sql);
    } catch (Throwable $e) {
        error_log('[erapor/_bootstrap ddl] ' . $e->getMessage());
    }
}

/* Pastikan seluruh tabel erapor_* memiliki school_id (SaaS Multi-Sekolah) & index uk_erapor_setting_ta per sekolah */
foreach (['erapor_setting', 'erapor_mapel', 'erapor_tp', 'erapor_nilai_tp', 'erapor_nilai', 'erapor_ekskul', 'erapor_catatan', 'erapor_guru_mapel'] as $_etbl_sc) {
    try {
        $_qt_sc = @mysqli_query($koneksi, "SHOW TABLES LIKE '$_etbl_sc'");
        if (!$_qt_sc || mysqli_num_rows($_qt_sc) === 0) continue;
        $_q_sc = @mysqli_query($koneksi, "SHOW COLUMNS FROM `$_etbl_sc` LIKE 'school_id'");
        if ($_q_sc && mysqli_num_rows($_q_sc) === 0) {
            @mysqli_query($koneksi, "ALTER TABLE `$_etbl_sc` ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1");
        }
        $_idx_sc_name = 'idx_' . $_etbl_sc . '_school';
        $_q_idx_sc = @mysqli_query($koneksi, "SHOW INDEX FROM `$_etbl_sc` WHERE Key_name = '$_idx_sc_name'");
        if (!$_q_idx_sc || mysqli_num_rows($_q_idx_sc) === 0) {
            @mysqli_query($koneksi, "ALTER TABLE `$_etbl_sc` ADD KEY `$_idx_sc_name` (school_id)");
        }
    } catch (Throwable $e) {
        error_log('[erapor/_bootstrap saas:' . $_etbl_sc . '] ' . $e->getMessage());
    }
}
try {
    $q_idx_set = @mysqli_query($koneksi, "SHOW INDEX FROM erapor_setting WHERE Key_name = 'uk_erapor_setting_ta'");
    if ($q_idx_set && mysqli_num_rows($q_idx_set) === 1) {
        @mysqli_query($koneksi, "ALTER TABLE erapor_setting DROP INDEX uk_erapor_setting_ta");
        @mysqli_query($koneksi, "ALTER TABLE erapor_setting ADD UNIQUE KEY uk_erapor_setting_ta (school_id, id_tahun_ajaran)");
    }
} catch (Throwable $e) {
    error_log('[erapor/_bootstrap uk_erapor_setting_ta] ' . $e->getMessage());
}

/* Pastikan seluruh UNIQUE KEY tabel erapor_* mendukung multi-sekolah (diawali school_id) */
$_erapor_uk_specs = [
    ['table' => 'erapor_mapel',      'sup' => 'idx_erapor_mapel_mid', 'sup_cols' => 'id_mapel', 'uk' => 'uk_erapor_mapel_tingkat', 'uk_cols' => 'school_id, id_mapel, tingkat'],
    ['table' => 'erapor_nilai_tp',   'sup' => 'idx_erapor_ntp_siswa', 'sup_cols' => 'id_siswa', 'uk' => 'uk_erapor_nilai_tp',      'uk_cols' => 'school_id, id_siswa, id_tp, id_tahun_ajaran'],
    ['table' => 'erapor_nilai',      'sup' => 'idx_erapor_n_siswa',   'sup_cols' => 'id_siswa', 'uk' => 'uk_erapor_nilai',         'uk_cols' => 'school_id, id_siswa, id_mapel, id_tahun_ajaran'],
    ['table' => 'erapor_catatan',    'sup' => 'idx_erapor_cat_siswa', 'sup_cols' => 'id_siswa', 'uk' => 'uk_erapor_catatan',       'uk_cols' => 'school_id, id_siswa, id_tahun_ajaran'],
    ['table' => 'erapor_guru_mapel', 'sup' => 'idx_erapor_gm_guru',   'sup_cols' => 'id_guru',  'uk' => 'uk_erapor_gm',            'uk_cols' => 'school_id, id_guru, id_mapel, id_kelas'],
];
foreach ($_erapor_uk_specs as $_uks) {
    try {
        $qt_uk = @mysqli_query($koneksi, "SHOW TABLES LIKE '{$_uks['table']}'");
        if (!$qt_uk || mysqli_num_rows($qt_uk) === 0) continue;
        $q_uk = @mysqli_query($koneksi, "SHOW INDEX FROM `{$_uks['table']}` WHERE Key_name = '{$_uks['uk']}'");
        $first_col = '';
        if ($q_uk) {
            while ($r_uk = mysqli_fetch_assoc($q_uk)) {
                if ((int)($r_uk['Seq_in_index'] ?? 0) === 1 || $first_col === '') {
                    $first_col = (string)($r_uk['Column_name'] ?? '');
                    if ((int)($r_uk['Seq_in_index'] ?? 0) === 1) break;
                }
            }
        }
        if ($first_col !== '' && $first_col !== 'school_id') {
            $q_sup = @mysqli_query($koneksi, "SHOW INDEX FROM `{$_uks['table']}` WHERE Key_name = '{$_uks['sup']}'");
            if (!$q_sup || mysqli_num_rows($q_sup) === 0) {
                @mysqli_query($koneksi, "ALTER TABLE `{$_uks['table']}` ADD KEY `{$_uks['sup']}` ({$_uks['sup_cols']})");
            }
            @mysqli_query($koneksi, "ALTER TABLE `{$_uks['table']}` DROP INDEX `{$_uks['uk']}`");
            @mysqli_query($koneksi, "ALTER TABLE `{$_uks['table']}` ADD UNIQUE KEY `{$_uks['uk']}` ({$_uks['uk_cols']})");
        }
    } catch (Throwable $e) {
        error_log('[erapor/_bootstrap uk:' . $_uks['table'] . '] ' . $e->getMessage());
    }
}

/* Pastikan kolom bobot nilai rapor tersedia pada erapor_setting */
try {
    $cols_set = [];
    $qc_set = @mysqli_query($koneksi, "SHOW COLUMNS FROM erapor_setting");
    if ($qc_set) while ($rs_col = mysqli_fetch_assoc($qc_set)) $cols_set[$rs_col['Field']] = true;
    if ($cols_set) {
        if (!isset($cols_set['bobot_slm'])) {
            @mysqli_query($koneksi, "ALTER TABLE erapor_setting ADD COLUMN bobot_slm TINYINT UNSIGNED NOT NULL DEFAULT 50");
        }
        if (!isset($cols_set['bobot_sas'])) {
            @mysqli_query($koneksi, "ALTER TABLE erapor_setting ADD COLUMN bobot_sas TINYINT UNSIGNED NOT NULL DEFAULT 50");
        }
    }
} catch (Throwable $e) {
    error_log('[erapor/_bootstrap setting_bobot] ' . $e->getMessage());
}

/* Pastikan kolom riwayat historis (tahun_ajaran, tingkat_kelas, semester) & sakit/izin/alpa tersedia */
foreach (['erapor_nilai', 'erapor_catatan', 'erapor_ekskul'] as $tbl_hist) {
    try {
        $qt_h = @mysqli_query($koneksi, "SHOW TABLES LIKE '$tbl_hist'");
        if (!$qt_h || mysqli_num_rows($qt_h) === 0) continue;
        $ex_hc = [];
        $qhc = @mysqli_query($koneksi, "SHOW COLUMNS FROM `$tbl_hist`");
        if ($qhc) while ($r = mysqli_fetch_assoc($qhc)) $ex_hc[$r['Field']] = true;
        $need_cols = [
            'tahun_ajaran'  => 'VARCHAR(20) NULL',
            'tingkat_kelas' => 'TINYINT UNSIGNED NULL',
            'semester'      => 'TINYINT UNSIGNED NULL',
        ];
        if ($tbl_hist === 'erapor_ekskul') {
            $need_cols = array_merge(['id_kelas' => 'INT UNSIGNED NULL'], $need_cols);
        }
        if ($tbl_hist === 'erapor_catatan') {
            $need_cols = array_merge($need_cols, [
                'sakit'        => 'INT UNSIGNED NULL DEFAULT NULL',
                'izin'         => 'INT UNSIGNED NULL DEFAULT NULL',
                'alpa'         => 'INT UNSIGNED NULL DEFAULT NULL',
                'absen_manual' => 'TINYINT(1) NOT NULL DEFAULT 0',
            ]);
        }
        $added_h = false;
        $added_absen_manual = false;
        foreach ($need_cols as $col => $def) {
            if (!isset($ex_hc[$col]) && @mysqli_query($koneksi, "ALTER TABLE `$tbl_hist` ADD COLUMN `$col` $def")) {
                if (in_array($col, ['tahun_ajaran', 'tingkat_kelas', 'semester', 'id_kelas'], true)) {
                    $added_h = true;
                }
                if ($col === 'absen_manual') {
                    $added_absen_manual = true;
                }
            }
        }
        if ($added_absen_manual && $tbl_hist === 'erapor_catatan') {
            @mysqli_query($koneksi, "UPDATE erapor_catatan SET absen_manual = CASE WHEN COALESCE(sakit, 0) > 0 OR COALESCE(izin, 0) > 0 OR COALESCE(alpa, 0) > 0 THEN 1 ELSE 0 END");
        }
        if ($added_h) {
            if ($tbl_hist === 'erapor_ekskul') {
                @mysqli_query(
                    $koneksi,
                    "UPDATE erapor_ekskul ee
                     LEFT JOIN siswa s ON s.id_siswa = ee.id_siswa
                     LEFT JOIN kelas k ON k.id_kelas = COALESCE(ee.id_kelas, s.id_kelas)
                     LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = ee.id_tahun_ajaran
                     SET ee.id_kelas = COALESCE(ee.id_kelas, s.id_kelas),
                         ee.tahun_ajaran = COALESCE(NULLIF(ee.tahun_ajaran,''), ta.tahun_ajaran),
                         ee.tingkat_kelas = COALESCE(ee.tingkat_kelas, k.tingkat),
                         ee.semester = COALESCE(ee.semester, CASE WHEN LOWER(COALESCE(ta.semester,'')) LIKE '%genap%' THEN 2 ELSE 1 END)
                     WHERE ee.tingkat_kelas IS NULL OR ee.tahun_ajaran IS NULL OR ee.semester IS NULL"
                );
            } else {
                @mysqli_query(
                    $koneksi,
                    "UPDATE `$tbl_hist` t
                     LEFT JOIN kelas k ON k.id_kelas = t.id_kelas
                     LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = t.id_tahun_ajaran
                     SET t.tahun_ajaran = COALESCE(NULLIF(t.tahun_ajaran,''), ta.tahun_ajaran),
                         t.tingkat_kelas = COALESCE(t.tingkat_kelas, k.tingkat),
                         t.semester = COALESCE(t.semester, CASE WHEN LOWER(COALESCE(ta.semester,'')) LIKE '%genap%' THEN 2 ELSE 1 END)
                     WHERE t.tingkat_kelas IS NULL OR t.tahun_ajaran IS NULL OR t.semester IS NULL"
                );
            }
        }
    } catch (Throwable $e) {
        error_log('[erapor/_bootstrap hist:' . $tbl_hist . '] ' . $e->getMessage());
    }
}

/* 2. Seed Mata Pelajaran Standar SD Kurikulum Merdeka hanya jika erapor_mapel masih kosong */
$erapor_mapel_count = 0;
try {
    $q_emc = @mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM erapor_mapel");
    if ($q_emc && ($r_emc = mysqli_fetch_assoc($q_emc))) {
        $erapor_mapel_count = (int)($r_emc['jml'] ?? 0);
    }
} catch (Throwable $e) {
    $erapor_mapel_count = 0;
}

if ($erapor_mapel_count === 0) {
    $seed_mapel_kurmer = [
        ['kode' => 'KM-PAI',  'nama' => 'Pendidikan Agama dan Budi Pekerti',          'kelompok' => 'Wajib',        'urutan' => 1],
        ['kode' => 'KM-PP',   'nama' => 'Pendidikan Pancasila',                        'kelompok' => 'Wajib',        'urutan' => 2],
        ['kode' => 'KM-BIN',  'nama' => 'Bahasa Indonesia',                            'kelompok' => 'Wajib',        'urutan' => 3],
        ['kode' => 'KM-MTK',  'nama' => 'Matematika',                                  'kelompok' => 'Wajib',        'urutan' => 4],
        ['kode' => 'KM-IPAS', 'nama' => 'Ilmu Pengetahuan Alam dan Sosial (IPAS)',     'kelompok' => 'Wajib',        'urutan' => 5],
        ['kode' => 'KM-PJOK', 'nama' => 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'kelompok' => 'Wajib',        'urutan' => 6],
        ['kode' => 'KM-SBDP', 'nama' => 'Seni Budaya',                                 'kelompok' => 'Wajib',        'urutan' => 7],
        ['kode' => 'KM-BIG',  'nama' => 'Bahasa Inggris',                              'kelompok' => 'Wajib',        'urutan' => 8],
        ['kode' => 'KM-BSUN', 'nama' => 'Muatan Lokal Bahasa Sunda',                   'kelompok' => 'Muatan Lokal', 'urutan' => 9],
        ['kode' => 'KM-KKA',  'nama' => 'Koding dan Kecerdasan Artifisial',            'kelompok' => 'Pilihan',      'urutan' => 10],
    ];

    foreach ($seed_mapel_kurmer as $sm) {
        try {
            $id_mapel_found = 0;
            $stmt_chk = @mysqli_prepare(
                $koneksi,
                "SELECT id_mapel FROM mata_pelajaran WHERE kode_mapel = ? OR LOWER(TRIM(nama_mapel)) = LOWER(TRIM(?)) LIMIT 1"
            );
            if ($stmt_chk) {
                mysqli_stmt_bind_param($stmt_chk, 'ss', $sm['kode'], $sm['nama']);
                mysqli_stmt_execute($stmt_chk);
                $res_chk = mysqli_stmt_get_result($stmt_chk);
                if ($res_chk && ($row_chk = mysqli_fetch_assoc($res_chk))) {
                    $id_mapel_found = (int)$row_chk['id_mapel'];
                }
                mysqli_stmt_close($stmt_chk);
            }

            if ($id_mapel_found <= 0) {
                $stmt_ins = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO mata_pelajaran (kode_mapel, nama_mapel, kelompok, status) VALUES (?, ?, ?, 'Aktif')"
                );
                if ($stmt_ins) {
                    mysqli_stmt_bind_param($stmt_ins, 'sss', $sm['kode'], $sm['nama'], $sm['kelompok']);
                    if (@mysqli_stmt_execute($stmt_ins)) {
                        $id_mapel_found = (int)mysqli_insert_id($koneksi);
                    }
                    mysqli_stmt_close($stmt_ins);
                }
            }

            /* Daftarkan ke mapping erapor_mapel untuk Kelas 1-6 (IPAS & Bahasa Inggris nonaktif default di Kelas 1-2; KKA Pilihan nonaktif default) */
            if ($id_mapel_found > 0) {
                for ($t = 1; $t <= 6; $t++) {
                    $aktif_mapel = ((in_array($sm['kode'], ['KM-IPAS', 'KM-BIG'], true) && $t <= 2) || $sm['kode'] === 'KM-KKA') ? 0 : 1;
                    $stmt_em = @mysqli_prepare(
                        $koneksi,
                        "INSERT IGNORE INTO erapor_mapel (id_mapel, tingkat, urutan, kelompok, aktif) VALUES (?, ?, ?, ?, ?)"
                    );
                    if ($stmt_em) {
                        mysqli_stmt_bind_param($stmt_em, 'iiisi', $id_mapel_found, $t, $sm['urutan'], $sm['kelompok'], $aktif_mapel);
                        @mysqli_stmt_execute($stmt_em);
                        mysqli_stmt_close($stmt_em);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[erapor/_bootstrap seed_mapel:' . $sm['kode'] . '] ' . $e->getMessage());
        }
    }
}

if (!function_exists('erapor_school_where')) {
    function erapor_school_where(string $alias, int $school_id): string
    {
        $col = $alias !== '' ? ($alias . '.school_id') : 'school_id';
        if ($school_id <= 1) {
            return "($col = 1 OR $col IS NULL OR $col = 0)";
        }
        return "$col = " . (int)$school_id;
    }
}

if (!function_exists('erapor_hitung_nilai_rapor')) {
    function erapor_hitung_nilai_rapor(?float $slm, ?float $sas, int $bobotSlm = 50, int $bobotSas = 50): ?int
    {
        if ($slm === null && $sas === null) {
            return null;
        }
        $wSlm = max(0, min(100, $bobotSlm));
        $wSas = max(0, min(100, $bobotSas));
        if ($wSlm + $wSas <= 0) {
            $wSlm = 50;
            $wSas = 50;
        }
        if ($slm !== null && $sas !== null) {
            if ($wSlm > 0 && $wSas === 0) return (int)round($slm, 0);
            if ($wSas > 0 && $wSlm === 0) return (int)round($sas, 0);
            return (int)round((($slm * $wSlm) + ($sas * $wSas)) / ($wSlm + $wSas), 0);
        }
        if ($slm !== null) {
            return (int)round($slm, 0);
        }
        return (int)round((float)$sas, 0);
    }
}

if (!function_exists('erapor_get_setting')) {
    function erapor_get_setting(mysqli $db, int $id_tahun): array
    {
        $sch_id = function_exists('current_school_id') ? current_school_id() : 1;
        $sch_ctx = function_exists('app_current_school') ? app_current_school($db) : [];
        $default = [
            'school_id' => $sch_id,
            'id_tahun_ajaran' => $id_tahun,
            'tempat_cetak' => trim((string)($sch_ctx['kecamatan'] ?? 'Cigombong')) ?: 'Cigombong',
            'tanggal_rapor' => date('Y-m-d'),
            'kepala_sekolah' => trim((string)($sch_ctx['kepala_sekolah'] ?? 'Solihat, S.Pd, MM')) ?: 'Solihat, S.Pd, MM',
            'nip_kepala' => trim((string)($sch_ctx['nip_kepala_sekolah'] ?? '')),
            'logo_rapor' => trim((string)($sch_ctx['logo_sekolah'] ?? '')),
            'bobot_slm' => 50,
            'bobot_sas' => 50,
        ];
        try {
            /* Pastikan kolom logo_rapor & bobot tersedia pada tabel lama */
            $chkLogo = @mysqli_query($db, "SHOW COLUMNS FROM erapor_setting LIKE 'logo_rapor'");
            if ($chkLogo && mysqli_num_rows($chkLogo) === 0) {
                @mysqli_query($db, "ALTER TABLE erapor_setting ADD COLUMN logo_rapor VARCHAR(255) NULL DEFAULT NULL AFTER nip_kepala");
            }
            if ($default['kepala_sekolah'] === '') {
                $qks = @mysqli_query($db, "SELECT nama, nip FROM guru WHERE " . erapor_school_where('', $sch_id) . " AND jabatan LIKE '%Kepala Sekolah%' AND status='Aktif' ORDER BY id_guru DESC LIMIT 1");
                if ($qks && ($rks = mysqli_fetch_assoc($qks))) {
                    if (!empty($rks['nama'])) $default['kepala_sekolah'] = $rks['nama'];
                    if (!empty($rks['nip'])) $default['nip_kepala'] = $rks['nip'];
                }
            }
            if ($id_tahun > 0) {
                $st = @mysqli_prepare($db, "SELECT * FROM erapor_setting WHERE id_tahun_ajaran = ? AND school_id = ? LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'ii', $id_tahun, $sch_id);
                    mysqli_stmt_execute($st);
                    $res = mysqli_stmt_get_result($st);
                    if ($res && ($row = mysqli_fetch_assoc($res))) {
                        $default = array_merge($default, $row);
                    }
                    mysqli_stmt_close($st);
                }
            }
            if (empty($default['logo_rapor'])) {
                $ql = @mysqli_query($db, "SELECT logo_rapor FROM erapor_setting WHERE school_id = $sch_id AND logo_rapor IS NOT NULL AND logo_rapor <> '' ORDER BY updated_at DESC LIMIT 1");
                if ($ql && ($rl = mysqli_fetch_assoc($ql)) && !empty($rl['logo_rapor'])) {
                    $default['logo_rapor'] = $rl['logo_rapor'];
                }
            }
            $bslm = (int)($default['bobot_slm'] ?? 50);
            $bsas = (int)($default['bobot_sas'] ?? 50);
            if ($bslm < 0 || $bsas < 0 || ($bslm + $bsas) <= 0) {
                $bslm = 50;
                $bsas = 50;
            }
            $default['bobot_slm'] = $bslm;
            $default['bobot_sas'] = $bsas;
        } catch (Throwable $e) {
            error_log('[erapor_get_setting] ' . $e->getMessage());
        }
        return $default;
    }
}

/**
 * RBAC Helper e-Rapor:
 * - Admin / Operator -> akses penuh ('admin')
 * - Guru yang jadi wali kelas -> akses wali kelas ('wali')
 * - Guru yang hanya ditugaskan di erapor_guru_mapel -> akses guru mapel ('mapel')
 * - Guru tanpa kelas wali dan tanpa penugasan mapel -> 'none' (terkunci aman)
 */
if (!function_exists('erapor_role_type')) {
    function erapor_role_type(mysqli $db): string
    {
        $role = strtolower(trim((string)($_SESSION['role'] ?? '')));
        if (in_array($role, ['admin', 'administrator', 'operator'], true)) {
            return 'admin';
        }
        $id_guru = (int)($_SESSION['id_guru'] ?? 0);
        if ($id_guru <= 0) return 'none';
        $sch_id = function_exists('current_school_id') ? current_school_id() : 1;
        $sch_k  = erapor_school_where('', $sch_id);

        try {
            $qw = @mysqli_query($db, "SELECT 1 FROM kelas WHERE id_wali_kelas = $id_guru AND status='Aktif' AND $sch_k LIMIT 1");
            if ($qw && mysqli_num_rows($qw) > 0) return 'wali';

            $qm = @mysqli_query($db, "SELECT 1 FROM erapor_guru_mapel WHERE id_guru = $id_guru AND $sch_k LIMIT 1");
            if ($qm && mysqli_num_rows($qm) > 0) return 'mapel';
        } catch (Throwable $e) {
            error_log('[erapor_role_type] ' . $e->getMessage());
        }

        return 'none';
    }
}

if (!function_exists('erapor_guru_mapel_assignments')) {
    function erapor_guru_mapel_assignments(mysqli $db): array
    {
        $id_guru = (int)($_SESSION['id_guru'] ?? 0);
        if ($id_guru <= 0) return [];
        $sch_id = function_exists('current_school_id') ? current_school_id() : 1;
        $rows = [];
        try {
            $q = @mysqli_query($db, "SELECT id_kelas, id_mapel FROM erapor_guru_mapel WHERE id_guru = $id_guru AND " . erapor_school_where('', $sch_id));
            if ($q) while ($r = mysqli_fetch_assoc($q)) $rows[] = $r;
        } catch (Throwable $e) {
            error_log('[erapor_guru_mapel_assignments] ' . $e->getMessage());
        }
        return $rows;
    }
}

if (!function_exists('erapor_wajib_wali_atau_admin')) {
    function erapor_wajib_wali_atau_admin(mysqli $db): void
    {
        $rt = erapor_role_type($db);
        if (!in_array($rt, ['admin', 'wali'], true)) {
            http_response_code(403);
            exit('Akses ditolak: halaman ini hanya untuk Admin, Operator, atau Wali Kelas aktif.');
        }
    }
}

    $seed_cp_tp_file = __DIR__ . '/../../config/seed_cp_tp.php';
if (is_file($seed_cp_tp_file)) {
    try {
        require_once $seed_cp_tp_file;
        if (function_exists('seedDefaultCpTp')) {
            seedDefaultCpTp($koneksi);
        }
    } catch (Throwable $e) {
        error_log('[erapor/_bootstrap seed_cp_tp] ' . $e->getMessage());
    }
}

if (!function_exists('erapor_normalize_semester_num')) {
    function erapor_normalize_semester_num($semRaw): int
    {
        $s = strtolower(trim((string)($semRaw ?? '')));
        if ($s === '2' || strpos($s, 'genap') !== false || strpos($s, 'semester 2') !== false) {
            return 2;
        }
        return 1;
    }
}

if (!function_exists('erapor_mapel_canon_key')) {
    function erapor_mapel_canon_key(string $namaMapel, bool $strictIpaIps = false): string
    {
        $s = strtolower(trim(preg_replace('/\s+/', ' ', $namaMapel)));
        if ($s === '') return '';
        if (strpos($s, 'agama') !== false || $s === 'pai' || $s === 'pabp') return 'pai';
        if (strpos($s, 'pancasila') !== false || $s === 'ppkn' || $s === 'pkn') return 'pp';
        if (strpos($s, 'indonesia') !== false || $s === 'bin' || $s === 'b. indonesia') return 'bin';
        if (strpos($s, 'matematika') !== false || $s === 'mtk') return 'mtk';
        if (strpos($s, 'ipas') !== false || (strpos($s, 'alam') !== false && strpos($s, 'sosial') !== false)) return 'ipas';
        if (strpos($s, 'ilmu pengetahuan alam') !== false || $s === 'ipa') return 'ipas';
        if (strpos($s, 'ilmu pengetahuan sosial') !== false || $s === 'ips') return $strictIpaIps ? 'ips' : 'ipas';
        if (strpos($s, 'jasmani') !== false || strpos($s, 'pjok') !== false || strpos($s, 'penjas') !== false) return 'pjok';
        if (strpos($s, 'seni') !== false || strpos($s, 'sbdp') !== false || strpos($s, 'sbk') !== false) return 'sbdp';
        if (strpos($s, 'inggris') !== false || $s === 'big' || $s === 'bing') return 'big';
        if (strpos($s, 'sunda') !== false || strpos($s, 'daerah') !== false || strpos($s, 'mulok') !== false) return 'bsun';
        return preg_replace('/[^a-z0-9]+/', '', $s);
    }
}

if (!function_exists('erapor_periode_meta')) {
    function erapor_periode_meta(mysqli $db, int $id_tahun): array
    {
        $meta = [
            'id_tahun' => $id_tahun,
            'tahun_ajaran' => '',
            'semester_num' => 1,
            'semester_str' => 'Gasal',
            'matching_ids' => $id_tahun > 0 ? [$id_tahun] : [],
        ];
        if ($id_tahun <= 0) return $meta;
        try {
            $st = @mysqli_prepare($db, "SELECT id_tahun_ajaran, tahun_ajaran, semester FROM tahun_ajaran WHERE id_tahun_ajaran = ? LIMIT 1");
            if ($st) {
                mysqli_stmt_bind_param($st, 'i', $id_tahun);
                mysqli_stmt_execute($st);
                $rs = mysqli_stmt_get_result($st);
                $row = $rs ? mysqli_fetch_assoc($rs) : null;
                mysqli_stmt_close($st);
                if ($row) {
                    $meta['tahun_ajaran'] = trim((string)($row['tahun_ajaran'] ?? ''));
                    $meta['semester_num'] = erapor_normalize_semester_num($row['semester'] ?? '');
                    $meta['semester_str'] = $meta['semester_num'] === 2 ? 'Genap' : 'Gasal';
                }
            }
            if ($meta['tahun_ajaran'] !== '') {
                $stAll = @mysqli_prepare($db, "SELECT id_tahun_ajaran, semester FROM tahun_ajaran WHERE TRIM(tahun_ajaran) = TRIM(?)");
                if ($stAll) {
                    mysqli_stmt_bind_param($stAll, 's', $meta['tahun_ajaran']);
                    mysqli_stmt_execute($stAll);
                    $rsAll = mysqli_stmt_get_result($stAll);
                    if ($rsAll) {
                        while ($ra = mysqli_fetch_assoc($rsAll)) {
                            if (erapor_normalize_semester_num($ra['semester'] ?? '') === $meta['semester_num']) {
                                $tid = (int)$ra['id_tahun_ajaran'];
                                if ($tid > 0 && !in_array($tid, $meta['matching_ids'], true)) {
                                    $meta['matching_ids'][] = $tid;
                                }
                            }
                        }
                    }
                    mysqli_stmt_close($stAll);
                }
            }
        } catch (Throwable $e) {
            error_log('[erapor_periode_meta] ' . $e->getMessage());
        }
        return $meta;
    }
}

if (!function_exists('erapor_normalize_existing_data')) {
    function erapor_normalize_existing_data(mysqli $db): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        try {
            $sch_id = function_exists('current_school_id') ? current_school_id() : 1;

            /* 1. Normalisasi school_id kosong/0 milik data awal ke sekolah default (id = 1) agar tidak bocor lintas tenant */
            foreach (['erapor_setting', 'erapor_mapel', 'erapor_tp', 'erapor_guru_mapel'] as $t_cfg) {
                @mysqli_query($db, "UPDATE `$t_cfg` SET school_id = 1 WHERE school_id IS NULL OR school_id = 0");
            }
            foreach (['erapor_nilai_tp', 'erapor_nilai', 'erapor_ekskul', 'erapor_catatan', 'nilai'] as $t_stu) {
                $chkT = @mysqli_query($db, "SHOW TABLES LIKE '$t_stu'");
                if (!$chkT || mysqli_num_rows($chkT) === 0) continue;
                @mysqli_query(
                    $db,
                    "UPDATE `$t_stu` t
                     LEFT JOIN siswa s ON s.id_siswa = t.id_siswa
                     SET t.school_id = COALESCE(NULLIF(s.school_id, 0), 1)
                     WHERE t.school_id IS NULL OR t.school_id = 0"
                );
            }

            /* 2. Normalisasi tahun_ajaran, tingkat_kelas, semester pada tabel nilai/catatan/ekskul */
            @mysqli_query(
                $db,
                "UPDATE erapor_nilai en
                 LEFT JOIN siswa s ON s.id_siswa = en.id_siswa
                 LEFT JOIN kelas k ON k.id_kelas = COALESCE(NULLIF(en.id_kelas, 0), s.id_kelas)
                 LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = en.id_tahun_ajaran
                 SET en.id_kelas = CASE WHEN (en.id_kelas IS NULL OR en.id_kelas = 0) AND s.id_kelas IS NOT NULL THEN s.id_kelas ELSE en.id_kelas END,
                     en.tahun_ajaran = COALESCE(NULLIF(TRIM(en.tahun_ajaran), ''), ta.tahun_ajaran),
                     en.tingkat_kelas = COALESCE(NULLIF(en.tingkat_kelas, 0), k.tingkat),
                     en.semester = CASE
                         WHEN en.semester IS NULL OR TRIM(CAST(en.semester AS CHAR)) IN ('', '0') THEN
                             CASE WHEN LOWER(COALESCE(ta.semester, '')) LIKE '%genap%' OR TRIM(COALESCE(ta.semester, '')) = '2' THEN 2 ELSE 1 END
                         WHEN LOWER(TRIM(CAST(en.semester AS CHAR))) IN ('genap', '2', 'semester 2') THEN 2
                         WHEN LOWER(TRIM(CAST(en.semester AS CHAR))) IN ('gasal', 'ganjil', '1', 'semester 1') THEN 1
                         ELSE en.semester
                     END
                 WHERE en.tahun_ajaran IS NULL OR TRIM(en.tahun_ajaran) = ''
                    OR en.tingkat_kelas IS NULL OR en.tingkat_kelas = 0
                    OR en.semester IS NULL OR TRIM(CAST(en.semester AS CHAR)) IN ('', '0', 'Gasal', 'Ganjil', 'Genap')"
            );

            /* 3. Pastikan nilai dari tabel legacy `nilai` (mis. hasil Upload Excel Buku Induk) ikut tersinkron ke `erapor_nilai` */
            $chk_leg = @mysqli_query($db, "SHOW TABLES LIKE 'nilai'");
            if ($chk_leg && mysqli_num_rows($chk_leg) > 0) {
                @mysqli_query(
                    $db,
                    "INSERT IGNORE INTO erapor_nilai (school_id, id_siswa, id_kelas, id_mapel, id_tahun_ajaran, tahun_ajaran, tingkat_kelas, semester, nilai_rapor, deskripsi_final)
                     SELECT COALESCE(NULLIF(n.school_id, 0), NULLIF(s.school_id, 0), $sch_id),
                            n.id_siswa,
                            COALESCE(NULLIF(n.id_kelas, 0), s.id_kelas),
                            n.id_mapel,
                            n.id_tahun_ajaran,
                            ta.tahun_ajaran,
                            k.tingkat,
                            CASE WHEN LOWER(COALESCE(ta.semester, '')) LIKE '%genap%' OR TRIM(COALESCE(ta.semester, '')) = '2' THEN 2 ELSE 1 END,
                            COALESCE(n.nilai_rapor, n.nilai_akhir),
                            COALESCE(n.keterangan, '')
                     FROM nilai n
                     INNER JOIN siswa s ON s.id_siswa = n.id_siswa
                     INNER JOIN erapor_mapel em ON em.id_mapel = n.id_mapel
                     LEFT JOIN kelas k ON k.id_kelas = COALESCE(NULLIF(n.id_kelas, 0), s.id_kelas)
                     LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = n.id_tahun_ajaran
                     WHERE COALESCE(n.nilai_rapor, n.nilai_akhir) IS NOT NULL
                       AND COALESCE(NULLIF(n.id_kelas, 0), s.id_kelas) > 0"
                );
            }
        } catch (Throwable $e) {
            error_log('[erapor_normalize_existing_data] ' . $e->getMessage());
        }
    }
}

if (!function_exists('erapor_load_nilai_index')) {
    function erapor_load_nilai_index(mysqli $db, int $school_id, int $id_tahun, array $student_ids, array $mapel_list): array
    {
        $res = ['erapor' => [], 'legacy' => []];
        $ids_clean = array_values(array_unique(array_filter(array_map('intval', $student_ids), fn($v) => $v > 0)));
        if (!$ids_clean || $id_tahun <= 0) return $res;

        try {
            $ids_sql = implode(',', $ids_clean);
            $pmeta = erapor_periode_meta($db, $id_tahun);
            $ta_ids_sql = implode(',', array_map('intval', $pmeta['matching_ids'] ?: [$id_tahun]));
            $sem_num = (int)$pmeta['semester_num'];
            $ta_str_esc = mysqli_real_escape_string($db, (string)$pmeta['tahun_ajaran']);

            $active_by_id = [];
            $active_by_canon = [];
            foreach ($mapel_list as $m) {
                $mid = (int)$m['id_mapel'];
                $active_by_id[$mid] = true;
                $ck = erapor_mapel_canon_key((string)($m['nama_mapel'] ?? ''), true);
                if ($ck !== '' && !isset($active_by_canon[$ck])) {
                    $active_by_canon[$ck] = $mid;
                }
                $ckLoose = erapor_mapel_canon_key((string)($m['nama_mapel'] ?? ''), false);
                if ($ckLoose !== '' && !isset($active_by_canon[$ckLoose])) {
                    $active_by_canon[$ckLoose] = $mid;
                }
            }

            $resolveMapel = static function (int $rawMid, string $rawName) use ($active_by_id, $active_by_canon): int {
                if (isset($active_by_id[$rawMid])) return $rawMid;
                if ($rawName !== '') {
                    $k1 = erapor_mapel_canon_key($rawName, true);
                    if ($k1 !== '' && isset($active_by_canon[$k1])) return (int)$active_by_canon[$k1];
                    $k2 = erapor_mapel_canon_key($rawName, false);
                    if ($k2 !== '' && isset($active_by_canon[$k2])) return (int)$active_by_canon[$k2];
                }
                return $rawMid;
            };

        try {
            $sem_strs = $sem_num === 2 ? "'2','genap','semester 2'" : "'1','gasal','ganjil','semester 1'";
            $period_cond_en = "(en.id_tahun_ajaran IN ($ta_ids_sql)";
            if ($ta_str_esc !== '') {
                $period_cond_en .= " OR (TRIM(COALESCE(en.tahun_ajaran,'')) = '$ta_str_esc' AND (en.semester = $sem_num OR LOWER(TRIM(CAST(COALESCE(en.semester,'') AS CHAR))) IN ($sem_strs)))";
            }
            $period_cond_en .= ")";

            $sch_en = erapor_school_where('en', $school_id);
            $sql_en = "SELECT en.*, COALESCE(mp.nama_mapel, '') AS mapel_nama_ref
                       FROM erapor_nilai en
                       LEFT JOIN mata_pelajaran mp ON mp.id_mapel = en.id_mapel
                       WHERE $sch_en
                         AND $period_cond_en
                         AND en.id_siswa IN ($ids_sql)
                       ORDER BY (en.school_id = $school_id) DESC, (en.id_tahun_ajaran = $id_tahun) DESC, (en.nilai_rapor IS NOT NULL) DESC, en.updated_at DESC";
            $qn = @mysqli_query($db, $sql_en);
            if ($qn) {
                while ($r = mysqli_fetch_assoc($qn)) {
                    $sid = (int)$r['id_siswa'];
                    $rawMid = (int)$r['id_mapel'];
                    $targetMid = $resolveMapel($rawMid, (string)($r['mapel_nama_ref'] ?? ''));
                    $isExact = isset($active_by_id[$rawMid]);
                    if (!isset($res['erapor'][$sid][$targetMid]) || ($isExact && empty($res['erapor'][$sid][$targetMid]['_exact']))) {
                        $r['_exact'] = $isExact;
                        $res['erapor'][$sid][$targetMid] = $r;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[erapor_load_nilai_index en] ' . $e->getMessage());
        }

        try {
            $chk_leg = @mysqli_query($db, "SHOW TABLES LIKE 'nilai'");
            if ($chk_leg && mysqli_num_rows($chk_leg) > 0) {
                $sch_leg = erapor_school_where('n', $school_id);
                $sql_lg = "SELECT n.id_siswa, n.id_mapel, n.nilai_rapor, n.nilai_akhir, n.keterangan, n.school_id, n.id_tahun_ajaran,
                                  COALESCE(mp.nama_mapel, '') AS mapel_nama_ref
                           FROM nilai n
                           LEFT JOIN mata_pelajaran mp ON mp.id_mapel = n.id_mapel
                           WHERE $sch_leg
                             AND n.id_tahun_ajaran IN ($ta_ids_sql)
                             AND n.id_siswa IN ($ids_sql)
                           ORDER BY (n.school_id = $school_id) DESC, (n.id_tahun_ajaran = $id_tahun) DESC, n.id_nilai DESC";
                $ql = @mysqli_query($db, $sql_lg);
                if ($ql) {
                    while ($r = mysqli_fetch_assoc($ql)) {
                        $sid = (int)$r['id_siswa'];
                        $rawMid = (int)$r['id_mapel'];
                        $targetMid = $resolveMapel($rawMid, (string)($r['mapel_nama_ref'] ?? ''));
                        $isExact = isset($active_by_id[$rawMid]);
                        if (!isset($res['legacy'][$sid][$targetMid]) || ($isExact && empty($res['legacy'][$sid][$targetMid]['_exact']))) {
                            $r['_exact'] = $isExact;
                            $res['legacy'][$sid][$targetMid] = $r;
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[erapor_load_nilai_index lg] ' . $e->getMessage());
        }

        } catch (Throwable $e) {
            error_log('[erapor_load_nilai_index outer] ' . $e->getMessage());
        }
        return $res;
    }
}

if (!function_exists('erapor_siswa_by_kelas_periode')) {
    /**
     * Memuat daftar siswa pada kelas dan periode tertentu.
     * Untuk Tahun Ajaran lampau (atau jika kelas kosong setelah kenaikan/kelulusan),
     * otomatis mengambil riwayat siswa yang tercatat pernah memiliki rapor pada kelas & periode tersebut.
     */
    function erapor_siswa_by_kelas_periode(mysqli $db, int $school_id, int $id_kelas, int $id_tahun): array
    {
        if ($id_kelas <= 0) return [];
        $sch_s = erapor_school_where('s', $school_id);
        $active_rows = [];
        try {
            $qa = @mysqli_query(
                $db,
                "SELECT s.* FROM siswa s
                 WHERE s.status_siswa = 'Aktif' AND $sch_s AND s.id_kelas = $id_kelas
                 ORDER BY s.nama_siswa ASC"
            );
            if ($qa) while ($r = mysqli_fetch_assoc($qa)) $active_rows[] = $r;
        } catch (Throwable $e) {
            error_log('[erapor_siswa_by_kelas_periode active] ' . $e->getMessage());
        }

        if ($id_tahun <= 0) {
            return $active_rows;
        }

        $pmeta = erapor_periode_meta($db, $id_tahun);
        $ta_ids_csv = implode(',', array_map('intval', $pmeta['matching_ids'] ?: [$id_tahun]));
        $active_ta = function_exists('ta_aktif') ? ta_aktif($db) : null;
        $selected_ta_str = trim((string)($pmeta['tahun_ajaran'] ?? ''));
        $active_ta_str   = trim((string)($active_ta['tahun_ajaran'] ?? ''));
        $is_past_year    = ($selected_ta_str !== '' && $active_ta_str !== '' && $selected_ta_str !== $active_ta_str);

        if (!$is_past_year && $active_rows) {
            return $active_rows;
        }

        /* Cari siswa berdasarkan riwayat snapshot pada periode & kelas tersebut */
        $hist_ids = [];
        try {
            $sch_en = erapor_school_where('t', $school_id);
            foreach (['erapor_nilai', 'erapor_catatan', 'erapor_kokurikuler_siswa'] as $tbl) {
                $chkTbl = @mysqli_query($db, "SHOW TABLES LIKE '$tbl'");
                if (!$chkTbl || mysqli_num_rows($chkTbl) === 0) continue;
                $qh = @mysqli_query(
                    $db,
                    "SELECT DISTINCT t.id_siswa
                     FROM `$tbl` t
                     WHERE $sch_en AND t.id_kelas = $id_kelas AND t.id_tahun_ajaran IN ($ta_ids_csv)"
                );
                if ($qh) while ($rh = mysqli_fetch_assoc($qh)) {
                    $sid = (int)$rh['id_siswa'];
                    if ($sid > 0) $hist_ids[$sid] = true;
                }
            }
            $chk_leg = @mysqli_query($db, "SHOW TABLES LIKE 'nilai'");
            if ($chk_leg && mysqli_num_rows($chk_leg) > 0) {
                $qlh = @mysqli_query(
                    $db,
                    "SELECT DISTINCT t.id_siswa
                     FROM nilai t
                     WHERE $sch_en AND t.id_kelas = $id_kelas AND t.id_tahun_ajaran IN ($ta_ids_csv)"
                );
                if ($qlh) while ($rh = mysqli_fetch_assoc($qlh)) {
                    $sid = (int)$rh['id_siswa'];
                    if ($sid > 0) $hist_ids[$sid] = true;
                }
            }
        } catch (Throwable $e) {
            error_log('[erapor_siswa_by_kelas_periode hist] ' . $e->getMessage());
        }

        if ($hist_ids) {
            $ids_csv = implode(',', array_map('intval', array_keys($hist_ids)));
            $hist_rows = [];
            try {
                $qhr = @mysqli_query(
                    $db,
                    "SELECT s.* FROM siswa s WHERE $sch_s AND s.id_siswa IN ($ids_csv) ORDER BY s.nama_siswa ASC"
                );
                if ($qhr) while ($r = mysqli_fetch_assoc($qhr)) $hist_rows[] = $r;
            } catch (Throwable $e) {}
            if ($hist_rows) return $hist_rows;
        }

        return $active_rows;
    }
}

/* ==========================================================================
 * KOKURIKULER (Kurikulum Merdeka) — tabel TERPISAH dari ekstrakurikuler
 *  - erapor_kokurikuler_tema     : master tema per Tahun Ajaran/Semester (alokasi JP, dimensi default)
 *  - erapor_kokurikuler_kegiatan : master kegiatan di bawah tema
 *  - erapor_kokurikuler_siswa    : dimensi profil + deskripsi rapor per siswa
 * Seluruhnya idempoten: CREATE TABLE IF NOT EXISTS + INSERT IGNORE (kunci unik) —
 * data yang ditambah/diedit guru TIDAK PERNAH ditimpa oleh seed.
 * ========================================================================== */
if (!function_exists('erapor_kok_dimensi_master')) {
    /** 8 Dimensi Profil Lulusan (ejaan baku) — urutan baku untuk tampilan & penyimpanan. */
    function erapor_kok_dimensi_master(): array
    {
        return [
            'Keimanan dan Ketakwaan terhadap Tuhan Yang Maha Esa',
            'Kewargaan',
            'Penalaran Kritis',
            'Kreativitas',
            'Kolaborasi',
            'Kemandirian',
            'Kesehatan',
            'Komunikasi',
        ];
    }
}

if (!function_exists('erapor_kok_normalize_dimensi')) {
    /**
     * Menerima array atau string (dipisah koma/titik koma/garis tegak/baris baru),
     * menyaring hanya 8 dimensi baku, menghapus duplikat, dan mengembalikan string
     * "A, B, C" berurutan baku (muat di VARCHAR(255)).
     */
    function erapor_kok_normalize_dimensi($input): string
    {
        if (is_string($input)) {
            $input = preg_split('/[,;|\r\n]+/', $input) ?: [];
        } elseif (!is_array($input)) {
            $input = [];
        }
        $picked = [];
        foreach ($input as $item) {
            if (!is_scalar($item)) continue;
            $k = mb_strtolower(trim((string)$item), 'UTF-8');
            if ($k !== '') $picked[$k] = true;
        }
        $out = [];
        foreach (erapor_kok_dimensi_master() as $nm) {
            if (isset($picked[mb_strtolower($nm, 'UTF-8')])) $out[] = $nm;
        }
        return implode(', ', $out);
    }
}

if (!function_exists('erapor_kok_split_dimensi')) {
    function erapor_kok_split_dimensi($input): array
    {
        $n = erapor_kok_normalize_dimensi($input);
        return $n === '' ? [] : explode(', ', $n);
    }
}

if (!function_exists('erapor_kok_capaian_options')) {
    /** Pilihan capaian keseluruhan Kokurikuler pada rapor resmi. */
    function erapor_kok_capaian_options(): array
    {
        return [
            'sangat baik'        => 'Sangat Baik',
            'baik'               => 'Baik',
            'cukup'              => 'Cukup',
            'perlu pendampingan' => 'Perlu Pendampingan',
        ];
    }
}

if (!function_exists('erapor_kok_level_dimensi_options')) {
    /** Pilihan tingkat penguasaan per dimensi profil lulusan. */
    function erapor_kok_level_dimensi_options(): array
    {
        return [
            'mahir'            => 'Mahir',
            'cakap'            => 'Cakap',
            'berkembang'       => 'Berkembang',
            'mulai berkembang' => 'Mulai Berkembang',
        ];
    }
}

if (!function_exists('erapor_kok_subdimensi_defaults')) {
    /** Saran subdimensi default untuk 8 Dimensi Profil Lulusan. */
    function erapor_kok_subdimensi_defaults(): array
    {
        return [
            'Keimanan dan Ketakwaan terhadap Tuhan Yang Maha Esa' => 'subdimensi hubungan dengan Tuhan Yang Maha Esa',
            'Kewargaan'                                           => 'subdimensi kepedulian sosial dan kepatuhan aturan sekolah',
            'Penalaran Kritis'                                    => 'subdimensi mengidentifikasi dan menganalisis permasalahan lingkungan',
            'Kreativitas'                                         => 'subdimensi menghasilkan gagasan dan karya sederhana yang bermanfaat',
            'Kolaborasi'                                          => 'subdimensi bekerja sama secara aktif dalam kelompok',
            'Kemandirian'                                         => 'subdimensi mengatur diri dan menyelesaikan tugas dengan tanggung jawab',
            'Kesehatan'                                           => 'subdimensi berolahraga, menjaga kebersihan diri, dan pola makan sehat',
            'Komunikasi'                                          => 'subdimensi menyimak dan menyampaikan gagasan dengan santun',
        ];
    }
}

if (!function_exists('erapor_kok_dimensi_phrase')) {
    function erapor_kok_dimensi_phrase(string $dim): string
    {
        $low = mb_strtolower(trim($dim), 'UTF-8');
        return str_replace('tuhan yang maha esa', 'Tuhan Yang Maha Esa', $low);
    }
}

if (!function_exists('erapor_kok_build_narasi')) {
    /**
     * Menyusun narasi Kokurikuler format resmi e-Rapor:
     * "Pada semester ini, ananda menunjukkan capaian yang [predikat] dalam penguatan profil lulusan,
     *  yang ditunjukkan melalui kegiatan kokurikuler [kegiatan].
     *  Pada dimensi [dimensi], ananda [mahir/cakap/...] dalam [subdimensi]."
     */
    function erapor_kok_build_narasi(string $capaian, array $kegiatanNames, array $dimensiDetails, string $fallbackTema = '', string $fallbackDimStr = ''): string
    {
        $capOpts = erapor_kok_capaian_options();
        $capKey = mb_strtolower(trim($capaian), 'UTF-8');
        if (!isset($capOpts[$capKey])) {
            $capKey = 'sangat baik';
        }

        $kegs = [];
        foreach ($kegiatanNames as $kn) {
            $kn = trim((string)$kn);
            if ($kn !== '') $kegs[] = $kn;
        }
        $kegStr = $kegs ? implode(', ', $kegs) : (trim($fallbackTema) !== '' ? trim($fallbackTema) : 'pembelajaran kokurikuler');
        $lines = [
            'Pada semester ini, ananda menunjukkan capaian yang ' . $capKey . ' dalam penguatan profil lulusan, yang ditunjukkan melalui kegiatan kokurikuler ' . rtrim($kegStr, '.') . '.',
        ];

        $lvlOpts = erapor_kok_level_dimensi_options();
        $subDefs = erapor_kok_subdimensi_defaults();
        $addedDim = false;

        foreach (erapor_kok_dimensi_master() as $dimName) {
            if (!isset($dimensiDetails[$dimName]) || !is_array($dimensiDetails[$dimName])) {
                continue;
            }
            $det = $dimensiDetails[$dimName];
            $lvl = mb_strtolower(trim((string)($det['predikat'] ?? 'mahir')), 'UTF-8');
            if (!isset($lvlOpts[$lvl])) {
                $lvl = 'mahir';
            }
            $sub = trim((string)($det['subdimensi'] ?? ''));
            if ($sub === '') {
                $sub = $subDefs[$dimName] ?? 'subdimensi terkait';
            }
            $sub = rtrim($sub, '.');
            $lines[] = 'Pada dimensi ' . erapor_kok_dimensi_phrase($dimName) . ', ananda ' . $lvl . ' dalam ' . $sub . '.';
            $addedDim = true;
        }

        if (!$addedDim && trim($fallbackDimStr) !== '') {
            foreach (erapor_kok_split_dimensi($fallbackDimStr) as $dimName) {
                $sub = rtrim($subDefs[$dimName] ?? 'subdimensi terkait', '.');
                $lines[] = 'Pada dimensi ' . erapor_kok_dimensi_phrase($dimName) . ', ananda mahir dalam ' . $sub . '.';
            }
        }

        return implode("\n", $lines);
    }
}

if (!function_exists('erapor_kok_tema_presets')) {
    /**
     * Daftar template Tema Kokurikuler SD siap pakai (Kurikulum Merdeka & KSP SDN Ciburayut 01).
     * Guru dapat memilih langsung dari dropdown atau membuat tema kustom sendiri.
     */
    function erapor_kok_tema_presets(): array
    {
        $subDefs = erapor_kok_subdimensi_defaults();
        $raw = [
            [
                'key'        => 'ksp_sehat',
                'label'      => 'Lingkungan Ku Sehat, Badan Ku Kuat (KSP SDN Ciburayut 01)',
                'nama_tema'  => 'Lingkungan Ku Sehat, Badan Ku Kuat',
                'alokasi_jp' => 114,
                'dimensi'    => ['Kesehatan', 'Penalaran Kritis', 'Kolaborasi'],
                'kegiatan'   => [
                    'Kegiatan berolahraga, menjaga pola makan sehat, dan membiasakan kebersihan lingkungan',
                    'Gerakan 7 Kebiasaan Anak Indonesia Hebat (G7KAIH)',
                ],
            ],
            [
                'key'        => 'g7kaih',
                'label'      => 'Gerakan 7 Kebiasaan Anak Indonesia Hebat (G7KAIH)',
                'nama_tema'  => 'Gerakan 7 Kebiasaan Anak Indonesia Hebat (G7KAIH)',
                'alokasi_jp' => 114,
                'dimensi'    => ['Keimanan dan Ketakwaan terhadap Tuhan Yang Maha Esa', 'Kemandirian', 'Kesehatan', 'Kewargaan'],
                'kegiatan'   => [
                    'Pembiasaan bangun pagi, beribadah, berolahraga, makan sehat dan bergizi, gemar belajar, bermasyarakat, dan tidur cepat',
                ],
            ],
            [
                'key'        => 'berkelanjutan',
                'label'      => 'Gaya Hidup Berkelanjutan (Peduli Sampah & Penghijauan)',
                'nama_tema'  => 'Gaya Hidup Berkelanjutan',
                'alokasi_jp' => 114,
                'dimensi'    => ['Penalaran Kritis', 'Kreativitas', 'Kolaborasi', 'Kesehatan'],
                'kegiatan'   => [
                    'Kegiatan memilah sampah organik dan anorganik serta penghijauan lingkungan kelas',
                    'Kegiatan mendiskusikan permasalahan lingkungan dan membuat poster kampanye kebersihan',
                ],
            ],
            [
                'key'        => 'kearifan_lokal',
                'label'      => 'Kearifan Lokal & Budaya Sunda',
                'nama_tema'  => 'Kearifan Lokal dan Budaya Sunda',
                'alokasi_jp' => 114,
                'dimensi'    => ['Kewargaan', 'Komunikasi', 'Kreativitas', 'Kolaborasi'],
                'kegiatan'   => [
                    'Pengenalan permainan tradisional, seni budaya daerah, dan tata krama berbahasa Sunda',
                ],
            ],
            [
                'key'        => 'bhinneka',
                'label'      => 'Bhinneka Tunggal Ika & Karakter Pancasila',
                'nama_tema'  => 'Bhinneka Tunggal Ika',
                'alokasi_jp' => 114,
                'dimensi'    => ['Keimanan dan Ketakwaan terhadap Tuhan Yang Maha Esa', 'Kewargaan', 'Kolaborasi', 'Komunikasi'],
                'kegiatan'   => [
                    'Kegiatan berbagi cerita keberagaman budaya dan kerja bakti gotong royong di sekolah',
                ],
            ],
            [
                'key'        => 'jiwa_raga',
                'label'      => 'Bangunlah Jiwa dan Raganya (Hidup Sehat & Anti-Perundungan)',
                'nama_tema'  => 'Bangunlah Jiwa dan Raganya',
                'alokasi_jp' => 114,
                'dimensi'    => ['Kesehatan', 'Keimanan dan Ketakwaan terhadap Tuhan Yang Maha Esa', 'Kemandirian', 'Komunikasi'],
                'kegiatan'   => [
                    'Senam pagi bersama, edukasi jajanan sehat, dan kampanye berteman tanpa perundungan',
                ],
            ],
            [
                'key'        => 'kewirausahaan',
                'label'      => 'Kewirausahaan Cilik & Kreativitas Karya',
                'nama_tema'  => 'Kewirausahaan Cilik',
                'alokasi_jp' => 114,
                'dimensi'    => ['Kreativitas', 'Kemandirian', 'Kolaborasi', 'Penalaran Kritis'],
                'kegiatan'   => [
                    'Proyek pembuatan karya kerajinan sederhana dan bazar kelas melatih kemandirian',
                ],
            ],
            [
                'key'        => 'literasi_sains',
                'label'      => 'Literasi, Numerasi & Rekayasa Teknologi Sederhana',
                'nama_tema'  => 'Berekayasa dan Berteknologi Sederhana',
                'alokasi_jp' => 114,
                'dimensi'    => ['Penalaran Kritis', 'Kreativitas', 'Kemandirian', 'Komunikasi'],
                'kegiatan'   => [
                    'Kegiatan pojok baca aktif, eksperimen sains sederhana, dan presentasi hasil pengamatan',
                ],
            ],
        ];

        $out = [];
        foreach ($raw as $item) {
            $det = [];
            foreach ($item['dimensi'] as $dm) {
                $det[$dm] = ['predikat' => 'mahir', 'subdimensi' => $subDefs[$dm] ?? 'subdimensi terkait'];
            }
            $item['deskripsi_contoh'] = erapor_kok_build_narasi('sangat baik', $item['kegiatan'], $det, $item['nama_tema']);
            $out[$item['key']] = $item;
        }
        return $out;
    }
}

if (!function_exists('erapor_kok_csrf_token')) {
    function erapor_kok_csrf_token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) return '';
        if (empty($_SESSION['erapor_kok_csrf']) || !is_string($_SESSION['erapor_kok_csrf'])) {
            $_SESSION['erapor_kok_csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['erapor_kok_csrf'];
    }
}

if (!function_exists('erapor_kok_csrf_ok')) {
    function erapor_kok_csrf_ok($token): bool
    {
        $sess = (session_status() === PHP_SESSION_ACTIVE && is_string($_SESSION['erapor_kok_csrf'] ?? null))
            ? $_SESSION['erapor_kok_csrf'] : '';
        return $sess !== '' && is_string($token) && hash_equals($sess, $token);
    }
}

$erapor_kok_ddl = [
    "CREATE TABLE IF NOT EXISTS erapor_kokurikuler_tema (
        id_tema INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school_id INT UNSIGNED NOT NULL DEFAULT 1,
        id_tahun_ajaran INT UNSIGNED NOT NULL,
        tahun_ajaran VARCHAR(20) NULL,
        semester TINYINT UNSIGNED NULL,
        kode_tema VARCHAR(40) NOT NULL,
        nama_tema VARCHAR(200) NOT NULL,
        dimensi_profil VARCHAR(255) NULL,
        alokasi_jp SMALLINT UNSIGNED NULL,
        deskripsi_contoh TEXT NULL,
        urutan SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        aktif TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_erapor_kok_tema (school_id, id_tahun_ajaran, kode_tema),
        KEY idx_erapor_kok_tema_ta (id_tahun_ajaran),
        CONSTRAINT fk_erapor_kok_tema_ta FOREIGN KEY (id_tahun_ajaran)
            REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_kokurikuler_kegiatan (
        id_kegiatan INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school_id INT UNSIGNED NOT NULL DEFAULT 1,
        id_tema INT UNSIGNED NOT NULL,
        kode_kegiatan VARCHAR(40) NOT NULL,
        nama_kegiatan VARCHAR(255) NOT NULL,
        deskripsi TEXT NULL,
        urutan SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        aktif TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_erapor_kok_kegiatan (school_id, id_tema, kode_kegiatan),
        KEY idx_erapor_kok_kegiatan_tema (id_tema),
        CONSTRAINT fk_erapor_kok_kegiatan_tema FOREIGN KEY (id_tema)
            REFERENCES erapor_kokurikuler_tema(id_tema) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_kokurikuler_siswa (
        id_kok_siswa BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        school_id INT UNSIGNED NOT NULL DEFAULT 1,
        id_siswa INT UNSIGNED NOT NULL,
        id_kelas INT UNSIGNED NULL,
        id_tahun_ajaran INT UNSIGNED NOT NULL,
        tahun_ajaran VARCHAR(20) NULL,
        tingkat_kelas TINYINT UNSIGNED NULL,
        semester TINYINT UNSIGNED NULL,
        id_tema INT UNSIGNED NOT NULL,
        predikat VARCHAR(50) NULL DEFAULT NULL,
        dimensi_profil VARCHAR(255) NULL,
        dimensi_detail TEXT NULL,
        deskripsi TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_erapor_kok_siswa (school_id, id_siswa, id_tahun_ajaran, id_tema),
        KEY idx_erapor_kok_siswa_siswa (id_siswa),
        KEY idx_erapor_kok_siswa_ta (id_tahun_ajaran),
        KEY idx_erapor_kok_siswa_tema (id_tema),
        CONSTRAINT fk_erapor_kok_siswa_siswa FOREIGN KEY (id_siswa)
            REFERENCES siswa(id_siswa) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_kok_siswa_ta FOREIGN KEY (id_tahun_ajaran)
            REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_kok_siswa_tema FOREIGN KEY (id_tema)
            REFERENCES erapor_kokurikuler_tema(id_tema) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
];
foreach ($erapor_kok_ddl as $_kok_sql) {
    try {
        @mysqli_query($koneksi, $_kok_sql);
    } catch (Throwable $e) {
        error_log('[erapor/_bootstrap kokurikuler ddl] ' . $e->getMessage());
    }
}

/* Tambah kolom predikat & dimensi_detail pada tabel lama jika sudah terlanjur dibuat */
try {
    $_kok_cols = [];
    $_qkc = @mysqli_query($koneksi, "SHOW COLUMNS FROM erapor_kokurikuler_siswa");
    if ($_qkc) while ($_r = mysqli_fetch_assoc($_qkc)) $_kok_cols[$_r['Field']] = true;
    if ($_kok_cols) {
        if (!isset($_kok_cols['predikat'])) {
            @mysqli_query($koneksi, "ALTER TABLE erapor_kokurikuler_siswa ADD COLUMN predikat VARCHAR(50) NULL DEFAULT NULL AFTER id_tema");
        }
        if (!isset($_kok_cols['dimensi_detail'])) {
            @mysqli_query($koneksi, "ALTER TABLE erapor_kokurikuler_siswa ADD COLUMN dimensi_detail TEXT NULL AFTER dimensi_profil");
        }
    }
} catch (Throwable $e) {
    error_log('[erapor/_bootstrap kokurikuler alter] ' . $e->getMessage());
}

if (!function_exists('erapor_kok_seed')) {
    /**
     * Seed awal Kokurikuler acuan KSP SDN Ciburayut 01 TA 2025/2026 & 2026/2027 (school_id = 1).
     * Idempoten: hanya menambah baris yang BELUM ADA (kunci unik kode_tema / kode_kegiatan)
     * dan tidak pernah UPDATE. Tema/kegiatan yang dinonaktifkan guru tetap ada (aktif = 0),
     * sehingga tidak dimunculkan kembali oleh seed.
     */
    function erapor_kok_seed(mysqli $db): void
    {
        static $done = false;
        if ($done) return;
        $done = true;

        $school_id = 1;
        $kode_tema = 'KOK-T1';
        $kegiatan = [
            'KOK-K1' => ['nama' => 'Kegiatan berolahraga, menjaga pola makan, kegiatan mendiskusikan permasalahan lingkungan', 'urutan' => 1],
            'KOK-K2' => ['nama' => 'Gerakan 7 Kebiasaan Anak Indonesia Hebat (G7KAIH)', 'urutan' => 2],
        ];
        $defDims = ['Kesehatan', 'Penalaran Kritis', 'Kolaborasi'];
        $subDefs = erapor_kok_subdimensi_defaults();
        $defDetail = [];
        foreach ($defDims as $dn) {
            $defDetail[$dn] = ['predikat' => 'mahir', 'subdimensi' => $subDefs[$dn] ?? 'subdimensi terkait'];
        }
        $tema = [
            'nama'      => 'Lingkungan Ku Sehat, Badan Ku Kuat',
            'dimensi'   => erapor_kok_normalize_dimensi($defDims),
            'jp'        => 114,
            'contoh'    => erapor_kok_build_narasi('sangat baik', [$kegiatan['KOK-K1']['nama']], $defDetail, 'Lingkungan Ku Sehat, Badan Ku Kuat'),
        ];

        try {
            /* 1. Tema: satu baris per baris tahun_ajaran (2025/2026 & 2026/2027) yang belum punya tema seed */
            $stm = @mysqli_prepare(
                $db,
                "SELECT ta.id_tahun_ajaran, ta.tahun_ajaran, ta.semester
                 FROM tahun_ajaran ta
                 LEFT JOIN erapor_kokurikuler_tema t
                        ON t.id_tahun_ajaran = ta.id_tahun_ajaran AND t.school_id = ? AND t.kode_tema = ?
                 WHERE TRIM(ta.tahun_ajaran) IN ('2025/2026', '2026/2027') AND t.id_tema IS NULL"
            );
            $missing_ta = [];
            if ($stm) {
                mysqli_stmt_bind_param($stm, 'is', $school_id, $kode_tema);
                mysqli_stmt_execute($stm);
                $rs = mysqli_stmt_get_result($stm);
                if ($rs) while ($r = mysqli_fetch_assoc($rs)) $missing_ta[] = $r;
                mysqli_stmt_close($stm);
            }
            if ($missing_ta) {
                $ins = @mysqli_prepare(
                    $db,
                    "INSERT IGNORE INTO erapor_kokurikuler_tema
                        (school_id, id_tahun_ajaran, tahun_ajaran, semester, kode_tema, nama_tema, dimensi_profil, alokasi_jp, deskripsi_contoh, urutan, aktif)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 1)"
                );
                if ($ins) {
                    foreach ($missing_ta as $ta) {
                        $idTa = (int)$ta['id_tahun_ajaran'];
                        $taStr = trim((string)$ta['tahun_ajaran']);
                        $sem = erapor_normalize_semester_num($ta['semester'] ?? '');
                        mysqli_stmt_bind_param($ins, 'iisisssis', $school_id, $idTa, $taStr, $sem, $kode_tema, $tema['nama'], $tema['dimensi'], $tema['jp'], $tema['contoh']);
                        mysqli_stmt_execute($ins);
                    }
                    mysqli_stmt_close($ins);
                }
            }

            /* 2. Kegiatan: hanya kombinasi (tema seed, kode kegiatan) yang belum ada */
            $union = [];
            foreach (array_keys($kegiatan) as $kk) {
                $union[] = "SELECT '" . $kk . "' AS kode";   // kode konstan internal, bukan input pengguna
            }
            $sqlMiss = "SELECT t.id_tema, k.kode
                        FROM erapor_kokurikuler_tema t
                        INNER JOIN (" . implode(' UNION ALL ', $union) . ") k
                        LEFT JOIN erapor_kokurikuler_kegiatan g
                               ON g.school_id = t.school_id AND g.id_tema = t.id_tema AND g.kode_kegiatan = k.kode
                        WHERE t.school_id = " . (int)$school_id . "
                          AND t.kode_tema = '" . $kode_tema . "'
                          AND g.id_kegiatan IS NULL";
            $qm = @mysqli_query($db, $sqlMiss);
            $missing_kg = [];
            if ($qm) while ($r = mysqli_fetch_assoc($qm)) $missing_kg[] = $r;
            if ($missing_kg) {
                $insg = @mysqli_prepare(
                    $db,
                    "INSERT IGNORE INTO erapor_kokurikuler_kegiatan (school_id, id_tema, kode_kegiatan, nama_kegiatan, urutan, aktif)
                     VALUES (?, ?, ?, ?, ?, 1)"
                );
                if ($insg) {
                    foreach ($missing_kg as $mk) {
                        $kode = (string)$mk['kode'];
                        $idTema = (int)$mk['id_tema'];
                        $nm = $kegiatan[$kode]['nama'];
                        $urut = (int)$kegiatan[$kode]['urutan'];
                        mysqli_stmt_bind_param($insg, 'iissi', $school_id, $idTema, $kode, $nm, $urut);
                        mysqli_stmt_execute($insg);
                    }
                    mysqli_stmt_close($insg);
                }
            }
        } catch (Throwable $e) {
            error_log('[erapor_kok_seed] ' . $e->getMessage());
        }
    }
}

if (!function_exists('erapor_kok_load_master')) {
    /** Master tema (+ kegiatannya) untuk periode terpilih (mendukung matching_ids). Return ['tema' => [id=>row], 'kegiatan' => [id_tema=>[rows]]]. */
    function erapor_kok_load_master(mysqli $db, int $school_id, int $id_tahun, bool $only_active = true): array
    {
        $res = ['tema' => [], 'kegiatan' => []];
        if ($id_tahun <= 0) return $res;
        try {
            $pmeta = erapor_periode_meta($db, $id_tahun);
            $try_ids = array_values(array_unique(array_filter(array_map('intval', array_merge([$id_tahun], $pmeta['matching_ids'] ?? [])), fn($v) => $v > 0)));
            foreach ($try_ids as $tid) {
                $sql = "SELECT t.* FROM erapor_kokurikuler_tema t
                        WHERE " . erapor_school_where('t', $school_id) . " AND t.id_tahun_ajaran = ?"
                     . ($only_active ? " AND t.aktif = 1" : "")
                     . " ORDER BY t.urutan ASC, t.id_tema ASC";
                $st = @mysqli_prepare($db, $sql);
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $tid);
                    mysqli_stmt_execute($st);
                    $rs = mysqli_stmt_get_result($st);
                    if ($rs) while ($r = mysqli_fetch_assoc($rs)) $res['tema'][(int)$r['id_tema']] = $r;
                    mysqli_stmt_close($st);
                }
                if ($res['tema']) break;
            }
            if ($res['tema']) {
                $ids = implode(',', array_map('intval', array_keys($res['tema'])));
                $qg = @mysqli_query(
                    $db,
                    "SELECT g.* FROM erapor_kokurikuler_kegiatan g
                     WHERE g.id_tema IN ($ids)" . ($only_active ? " AND g.aktif = 1" : "") . "
                     ORDER BY g.urutan ASC, g.id_kegiatan ASC"
                );
                if ($qg) while ($g = mysqli_fetch_assoc($qg)) $res['kegiatan'][(int)$g['id_tema']][] = $g;
            }
        } catch (Throwable $e) {
            error_log('[erapor_kok_load_master] ' . $e->getMessage());
        }
        return $res;
    }
}

if (!function_exists('erapor_kok_load_siswa')) {
    /** Data kokurikuler per siswa (mendukung matching_ids): [id_siswa][id_tema] => row. */
    function erapor_kok_load_siswa(mysqli $db, int $school_id, int $id_tahun, array $student_ids): array
    {
        $map = [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $student_ids), fn($v) => $v > 0)));
        if (!$ids || $id_tahun <= 0) return $map;
        try {
            $pmeta = erapor_periode_meta($db, $id_tahun);
            $ta_ids = array_values(array_unique(array_filter(array_map('intval', $pmeta['matching_ids'] ?: [$id_tahun]), fn($v) => $v > 0)));
            $ta_csv = implode(',', $ta_ids ?: [$id_tahun]);
            $q = @mysqli_query(
                $db,
                "SELECT * FROM erapor_kokurikuler_siswa
                 WHERE " . erapor_school_where('', $school_id) . "
                   AND id_tahun_ajaran IN ($ta_csv)
                   AND id_siswa IN (" . implode(',', $ids) . ")
                 ORDER BY (school_id = " . (int)$school_id . ") DESC, (id_tahun_ajaran = " . (int)$id_tahun . ") DESC, id_kok_siswa DESC"
            );
            if ($q) while ($r = mysqli_fetch_assoc($q)) {
                $sid = (int)$r['id_siswa'];
                $tid = (int)$r['id_tema'];
                if (!isset($map[$sid][$tid])) {
                    $map[$sid][$tid] = $r;
                }
            }
        } catch (Throwable $e) {
            error_log('[erapor_kok_load_siswa] ' . $e->getMessage());
        }
        return $map;
    }
}

if (!function_exists('erapor_kok_tambah_tema')) {
    /** Tambah tema baru (+ kegiatan awal, satu per baris) pada satu baris tahun_ajaran. Return [bool ok, string pesan]. */
    function erapor_kok_tambah_tema(mysqli $db, int $school_id, int $id_tahun, array $in): array
    {
        $nama = mb_substr(trim((string)($in['nama_tema'] ?? '')), 0, 200);
        if (mb_strlen($nama) < 3) return [false, 'Nama tema kokurikuler minimal 3 karakter.'];
        $dim = erapor_kok_normalize_dimensi($in['dimensi'] ?? []);
        if ($dim === '') return [false, 'Pilih minimal satu Dimensi Profil Lulusan untuk tema.'];
        $jp = max(0, min(999, (int)($in['alokasi_jp'] ?? 0)));
        $contoh = mb_substr(trim((string)($in['deskripsi_contoh'] ?? '')), 0, 2000);
        $meta = erapor_periode_meta($db, $id_tahun);
        if ($meta['tahun_ajaran'] === '') return [false, 'Tahun ajaran tidak valid.'];

        $keg_lines = [];
        foreach (preg_split('/\r\n|\r|\n/', (string)($in['kegiatan'] ?? '')) ?: [] as $ln) {
            $ln = mb_substr(trim((string)$ln), 0, 255);
            if ($ln !== '') $keg_lines[] = $ln;
            if (count($keg_lines) >= 10) break;
        }

        $st = $sk = null;
        try {
            mysqli_begin_transaction($db);
            $urut = 1;
            $qu = @mysqli_query($db, "SELECT COALESCE(MAX(urutan),0)+1 AS u FROM erapor_kokurikuler_tema WHERE school_id = " . (int)$school_id . " AND id_tahun_ajaran = " . (int)$id_tahun);
            if ($qu && ($ru = mysqli_fetch_assoc($qu))) $urut = max(1, (int)$ru['u']);

            $kode = 'USR-' . strtoupper(bin2hex(random_bytes(4)));
            $jp_db = $jp > 0 ? $jp : null;
            $contoh_db = $contoh !== '' ? $contoh : null;
            $ta_str = (string)$meta['tahun_ajaran'];
            $sem = (int)$meta['semester_num'];
            $st = mysqli_prepare(
                $db,
                "INSERT INTO erapor_kokurikuler_tema (school_id, id_tahun_ajaran, tahun_ajaran, semester, kode_tema, nama_tema, dimensi_profil, alokasi_jp, deskripsi_contoh, urutan, aktif)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)"
            );
            mysqli_stmt_bind_param($st, 'iisisssisi', $school_id, $id_tahun, $ta_str, $sem, $kode, $nama, $dim, $jp_db, $contoh_db, $urut);
            mysqli_stmt_execute($st);
            $id_tema = (int)mysqli_insert_id($db);
            mysqli_stmt_close($st);
            $st = null;

            if ($keg_lines) {
                $sk = mysqli_prepare($db, "INSERT INTO erapor_kokurikuler_kegiatan (school_id, id_tema, kode_kegiatan, nama_kegiatan, urutan, aktif) VALUES (?, ?, ?, ?, ?, 1)");
                foreach ($keg_lines as $i => $nmk) {
                    $kk = 'USR-' . strtoupper(bin2hex(random_bytes(4)));
                    $u = $i + 1;
                    mysqli_stmt_bind_param($sk, 'iissi', $school_id, $id_tema, $kk, $nmk, $u);
                    mysqli_stmt_execute($sk);
                }
                mysqli_stmt_close($sk);
                $sk = null;
            }
            mysqli_commit($db);
            return [true, 'Tema kokurikuler "' . $nama . '" berhasil ditambahkan' . ($keg_lines ? ' beserta ' . count($keg_lines) . ' kegiatan' : '') . '.'];
        } catch (Throwable $e) {
            @mysqli_rollback($db);
            if ($st) @mysqli_stmt_close($st);
            if ($sk) @mysqli_stmt_close($sk);
            error_log('[erapor_kok_tambah_tema] ' . $e->getMessage());
            return [false, 'Gagal menambah tema kokurikuler. Silakan coba lagi.'];
        }
    }
}

if (!function_exists('erapor_kok_tambah_kegiatan')) {
    /** Tambah kegiatan ke tema aktif pada tahun_ajaran terpilih. Return [bool ok, string pesan]. */
    function erapor_kok_tambah_kegiatan(mysqli $db, int $school_id, int $id_tahun, int $id_tema, string $nama, string $deskripsi = ''): array
    {
        $nama = mb_substr(trim($nama), 0, 255);
        $deskripsi = mb_substr(trim($deskripsi), 0, 1000);
        if (mb_strlen($nama) < 3) return [false, 'Nama kegiatan kokurikuler minimal 3 karakter.'];
        $master = erapor_kok_load_master($db, $school_id, $id_tahun, true);
        if (!isset($master['tema'][$id_tema])) return [false, 'Tema kokurikuler tidak ditemukan pada periode ini.'];
        $st = null;
        try {
            $qu = @mysqli_query($db, "SELECT COALESCE(MAX(urutan),0)+1 AS u FROM erapor_kokurikuler_kegiatan WHERE id_tema = " . (int)$id_tema);
            $urut = ($qu && ($ru = mysqli_fetch_assoc($qu))) ? max(1, (int)$ru['u']) : 1;
            $kode = 'USR-' . strtoupper(bin2hex(random_bytes(4)));
            $desk_db = $deskripsi !== '' ? $deskripsi : null;
            $st = mysqli_prepare($db, "INSERT INTO erapor_kokurikuler_kegiatan (school_id, id_tema, kode_kegiatan, nama_kegiatan, deskripsi, urutan, aktif) VALUES (?, ?, ?, ?, ?, ?, 1)");
            mysqli_stmt_bind_param($st, 'iisssi', $school_id, $id_tema, $kode, $nama, $desk_db, $urut);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            return [true, 'Kegiatan kokurikuler berhasil ditambahkan.'];
        } catch (Throwable $e) {
            if ($st) @mysqli_stmt_close($st);
            error_log('[erapor_kok_tambah_kegiatan] ' . $e->getMessage());
            return [false, 'Gagal menambah kegiatan kokurikuler. Silakan coba lagi.'];
        }
    }
}

if (!function_exists('erapor_kok_nonaktifkan')) {
    /** Nonaktifkan (soft delete) tema/kegiatan — data siswa & seed tetap aman. $jenis: 'tema' | 'kegiatan'. */
    function erapor_kok_nonaktifkan(mysqli $db, int $school_id, int $id_tahun, string $jenis, int $id): array
    {
        $master = erapor_kok_load_master($db, $school_id, $id_tahun, true);
        try {
            if ($jenis === 'tema') {
                if (!isset($master['tema'][$id])) return [false, 'Tema tidak ditemukan pada periode ini.'];
                $st = mysqli_prepare($db, "UPDATE erapor_kokurikuler_tema SET aktif = 0 WHERE id_tema = ? AND id_tahun_ajaran = ?");
                mysqli_stmt_bind_param($st, 'ii', $id, $id_tahun);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);
                return [true, 'Tema kokurikuler dinonaktifkan (data nilai siswa tetap tersimpan).'];
            }
            if ($jenis === 'kegiatan') {
                $found = false;
                foreach ($master['kegiatan'] as $list) {
                    foreach ($list as $g) { if ((int)$g['id_kegiatan'] === $id) { $found = true; break 2; } }
                }
                if (!$found) return [false, 'Kegiatan tidak ditemukan pada periode ini.'];
                $st = mysqli_prepare($db, "UPDATE erapor_kokurikuler_kegiatan SET aktif = 0 WHERE id_kegiatan = ?");
                mysqli_stmt_bind_param($st, 'i', $id);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);
                return [true, 'Kegiatan kokurikuler dinonaktifkan.'];
            }
        } catch (Throwable $e) {
            error_log('[erapor_kok_nonaktifkan] ' . $e->getMessage());
            return [false, 'Gagal menonaktifkan data kokurikuler.'];
        }
        return [false, 'Aksi tidak dikenali.'];
    }
}

if (!function_exists('erapor_kok_simpan_siswa')) {
    /**
     * Simpan capaian, dimensi profil (+ detail subdimensi), & deskripsi kokurikuler per siswa.
     * Hanya siswa pada $valid_siswa_ids dan tema aktif periode ini yang diterima.
     * Baris baru dibuat hanya bila deskripsi terisi; baris yang sudah ada selalu diperbarui.
     * Return [bool ok, int jumlah_tersimpan, string pesan].
     */
    function erapor_kok_simpan_siswa(mysqli $db, int $school_id, int $id_tahun, int $id_kelas, string $ta_str, int $tingkat, int $sem_num, array $valid_siswa_ids, array $kok_post): array
    {
        $master = erapor_kok_load_master($db, $school_id, $id_tahun, true);
        if (!$master['tema']) return [true, 0, ''];
        $valid = [];
        foreach ($valid_siswa_ids as $v) { $v = (int)$v; if ($v > 0) $valid[$v] = true; }
        $existing = erapor_kok_load_siswa($db, $school_id, $id_tahun, array_keys($valid));

        $capOpts = erapor_kok_capaian_options();
        $lvlOpts = erapor_kok_level_dimensi_options();
        $dimMapLow = [];
        foreach (erapor_kok_dimensi_master() as $dm) {
            $dimMapLow[mb_strtolower($dm, 'UTF-8')] = $dm;
        }

        $st = null;
        try {
            mysqli_begin_transaction($db);
            $st = mysqli_prepare(
                $db,
                "INSERT INTO erapor_kokurikuler_siswa (school_id, id_siswa, id_kelas, id_tahun_ajaran, tahun_ajaran, tingkat_kelas, semester, id_tema, predikat, dimensi_profil, dimensi_detail, deskripsi)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    id_kelas = VALUES(id_kelas),
                    tahun_ajaran = VALUES(tahun_ajaran),
                    tingkat_kelas = VALUES(tingkat_kelas),
                    semester = VALUES(semester),
                    predikat = VALUES(predikat),
                    dimensi_profil = VALUES(dimensi_profil),
                    dimensi_detail = VALUES(dimensi_detail),
                    deskripsi = VALUES(deskripsi)"
            );
            $saved = 0;
            foreach ($kok_post as $sidRaw => $perTema) {
                $sid = (int)$sidRaw;
                if (!isset($valid[$sid]) || !is_array($perTema)) continue;
                foreach ($perTema as $tidRaw => $data) {
                    $tid = (int)$tidRaw;
                    if (!isset($master['tema'][$tid]) || !is_array($data)) continue;
                    $desk = mb_substr(trim((string)($data['deskripsi'] ?? '')), 0, 2000);
                    $dim = erapor_kok_normalize_dimensi($data['dimensi'] ?? []);
                    $pred = mb_strtolower(trim((string)($data['predikat'] ?? 'sangat baik')), 'UTF-8');
                    if (!isset($capOpts[$pred])) $pred = 'sangat baik';

                    $rawDet = $data['dimensi_detail'] ?? [];
                    if (is_string($rawDet)) {
                        $rawDet = json_decode($rawDet, true);
                    }
                    $cleanDet = [];
                    if (is_array($rawDet)) {
                        foreach ($rawDet as $dk => $dv) {
                            if (!is_array($dv)) continue;
                            $dCanon = $dimMapLow[mb_strtolower(trim((string)$dk), 'UTF-8')] ?? null;
                            if ($dCanon === null) continue;
                            $dlvl = mb_strtolower(trim((string)($dv['predikat'] ?? 'mahir')), 'UTF-8');
                            if (!isset($lvlOpts[$dlvl])) $dlvl = 'mahir';
                            $dsub = mb_substr(trim((string)($dv['subdimensi'] ?? '')), 0, 300);
                            $cleanDet[$dCanon] = ['predikat' => $dlvl, 'subdimensi' => $dsub];
                        }
                    }
                    $detJson = $cleanDet ? json_encode($cleanDet, JSON_UNESCAPED_UNICODE) : null;

                    $ada = isset($existing[$sid][$tid]);
                    if (!$ada && $desk === '') continue;
                    mysqli_stmt_bind_param($st, 'iiiisiiissss', $school_id, $sid, $id_kelas, $id_tahun, $ta_str, $tingkat, $sem_num, $tid, $pred, $dim, $detJson, $desk);
                    mysqli_stmt_execute($st);
                    $saved++;
                }
            }
            mysqli_stmt_close($st);
            $st = null;
            mysqli_commit($db);
            return [true, $saved, ''];
        } catch (Throwable $e) {
            @mysqli_rollback($db);
            if ($st) @mysqli_stmt_close($st);
            error_log('[erapor_kok_simpan_siswa] ' . $e->getMessage());
            return [false, 0, 'Terjadi kendala saat menyimpan data Kokurikuler.'];
        }
    }
}

if (!function_exists('erapor_pramuka_templates')) {
    /** Template deskripsi Pramuka per golongan umur (Pra Siaga, Siaga, Penggalang). */
    function erapor_pramuka_templates(): array
    {
        return [
            'Pra Siaga' => [
                'Sangat Baik' => 'Ananda mengikuti kegiatan Pramuka Pra Siaga dengan sangat baik. Sangat antusias dan mandiri dalam mengikuti pengenalan kepramukaan, baris-berbaris sederhana, bernyanyi, serta permainan edukatif bersama teman dengan tertib.',
                'Baik'        => 'Ananda mengikuti kegiatan Pramuka Pra Siaga dengan baik. Mampu mengikuti pengenalan dasar kepramukaan, pembiasaan hidup rapi, serta mengikuti arahan pembina dengan tertib dalam kegiatan bermain sambil belajar.',
                'Cukup'       => 'Ananda cukup aktif mengikuti kegiatan Pramuka Pra Siaga, masih perlu bimbingan untuk meningkatkan keberanian, fokus, dan ketertiban saat mengikuti arahan pembina dan kegiatan kelompok.',
            ],
            'Siaga' => [
                'Sangat Baik' => 'Ananda mengikuti kegiatan Pramuka Siaga dengan sangat baik. Mampu memahami dan mengamalkan nilai-nilai Dwisatya dan Dwidarma dalam keseharian, serta sangat aktif, disiplin, dan cekatan dalam kegiatan baris-berbaris maupun kerja sama barung.',
                'Baik'        => 'Ananda mengikuti kegiatan Pramuka Siaga dengan baik. Sudah mampu memahami dasar-dasar Dwisatya dan Dwidarma, serta mampu mengikuti instruksi pembina dengan tertib dalam kegiatan baris-berbaris maupun permainan kelompok.',
                'Cukup'       => 'Ananda cukup aktif mengikuti kegiatan Pramuka Siaga dan mulai mengenal dasar-dasar Dwisatya dan Dwidarma, namun perlu meningkatkan kehadiran, ketertiban, serta kerja sama dalam kegiatan baris-berbaris dan permainan kelompok.',
            ],
            'Penggalang' => [
                'Sangat Baik' => 'Ananda mengikuti kegiatan Pramuka Penggalang dengan sangat baik. Mampu menghayati dan mengamalkan nilai Trisatya dan Dasadarma, terampil dalam baris-berbaris, tali-temali, serta menunjukkan jiwa kepemimpinan dan kerja sama regu yang sangat baik.',
                'Baik'        => 'Ananda mengikuti kegiatan Pramuka Penggalang dengan baik. Sudah mampu memahami dasar-dasar Trisatya dan Dasadarma, serta aktif dan tertib dalam latihan baris-berbaris, keterampilan kepramukaan, dan kerja sama regu.',
                'Cukup'       => 'Ananda cukup aktif mengikuti kegiatan Pramuka Penggalang dan mulai memahami dasar-dasar Trisatya dan Dasadarma, namun perlu meningkatkan kedisiplinan latihan, kemandirian, serta kekompakan dalam kegiatan regu.',
            ],
        ];
    }
}

if (!function_exists('erapor_pramuka_tingkat')) {
    /**
     * Deteksi golongan Pramuka SD berdasarkan umur (tanggal_lahir vs tanggal acuan):
     * - Pra Siaga  : umur < 7 tahun
     * - Siaga      : umur 7 s.d. 10 tahun
     * - Penggalang : umur >= 11 tahun
     * Fallback bila tanggal_lahir kosong/tidak valid: kelas 5-6 -> Penggalang, lainnya Siaga.
     */
    function erapor_pramuka_tingkat(?string $tglLahir, int $tingkatKelas = 0, ?string $refDate = null): array
    {
        $raw = trim((string)($tglLahir ?? ''));
        $refRaw = trim((string)($refDate ?? ''));
        $umur = null;
        if ($raw !== '' && $raw !== '0000-00-00') {
            try {
                $dob = new DateTimeImmutable($raw);
                $ref = ($refRaw !== '' && $refRaw !== '0000-00-00') ? new DateTimeImmutable($refRaw) : new DateTimeImmutable('today');
                if ($dob <= $ref) {
                    $age = (int)$dob->diff($ref)->y;
                    if ($age >= 0 && $age <= 30) {
                        $umur = $age;
                    }
                }
            } catch (Throwable $ignored) {}
        }

        if ($umur !== null) {
            if ($umur < 7) {
                return ['tingkat' => 'Pra Siaga', 'umur' => $umur, 'sumber' => 'umur'];
            }
            if ($umur <= 10) {
                return ['tingkat' => 'Siaga', 'umur' => $umur, 'sumber' => 'umur'];
            }
            return ['tingkat' => 'Penggalang', 'umur' => $umur, 'sumber' => 'umur'];
        }

        return [
            'tingkat' => ($tingkatKelas >= 5) ? 'Penggalang' : 'Siaga',
            'umur'    => null,
            'sumber'  => 'kelas',
        ];
    }
}

if (!function_exists('erapor_is_generic_eskul_desc')) {
    /** Deteksi apakah deskripsi ekskul masih memakai kalimat bawaan lama yang generik (belum disesuaikan per tingkatan). */
    function erapor_is_generic_eskul_desc(string $desc, string $namaEskul = 'Pramuka'): bool
    {
        $norm = mb_strtolower(trim((string)preg_replace('/\s+/', ' ', $desc)), 'UTF-8');
        if ($norm === '') return true;
        $names = ['ekstrakurikuler'];
        $nm = mb_strtolower(trim($namaEskul), 'UTF-8');
        if ($nm !== '') $names[] = $nm;
        if (!in_array('pramuka', $names, true)) $names[] = 'pramuka';

        $patterns = [
            'aktif mengikuti latihan dan menunjukkan penguasaan keterampilan yang baik dalam kegiatan ekstrakurikuler.',
        ];
        foreach ($names as $n) {
            if ($n === 'ekstrakurikuler') continue;
            $patterns[] = "sangat aktif, disiplin, dan menunjukkan penguasaan keterampilan yang sangat baik dalam kegiatan ekstrakurikuler {$n}.";
            $patterns[] = "cukup aktif mengikuti kegiatan ekstrakurikuler {$n}, perlu meningkatkan kehadiran dan kedisiplinan latihan.";
            $patterns[] = "aktif mengikuti latihan dan menunjukkan penguasaan keterampilan yang baik dalam kegiatan ekstrakurikuler {$n}.";
        }
        $patterns[] = 'sangat aktif, disiplin, dan menunjukkan penguasaan keterampilan yang sangat baik dalam kegiatan ekstrakurikuler.';
        $patterns[] = 'cukup aktif mengikuti kegiatan ekstrakurikuler, perlu meningkatkan kehadiran dan kedisiplinan latihan.';

        return in_array($norm, $patterns, true);
    }
}

if (!function_exists('erapor_is_verbatim_pramuka_template')) {
    /** Cek apakah teks persis salah satu template bawaan Pra Siaga / Siaga / Penggalang (belum diedit manual). */
    function erapor_is_verbatim_pramuka_template(string $desc): bool
    {
        $norm = mb_strtolower(trim((string)preg_replace('/\s+/', ' ', $desc)), 'UTF-8');
        if ($norm === '') return false;
        foreach (erapor_pramuka_templates() as $preds) {
            foreach ($preds as $txt) {
                $tNorm = mb_strtolower(trim((string)preg_replace('/\s+/', ' ', $txt)), 'UTF-8');
                if ($norm === $tNorm) return true;
            }
        }
        return false;
    }
}

if (!function_exists('erapor_resolve_eskul_desc')) {
    /**
     * Kembalikan deskripsi eskul yang tepat:
     * - Untuk Pramuka, teks kosong / kalimat generik lama / template otomatis lama
     *   disesuaikan otomatis ke golongan umur (Pra Siaga / Siaga / Penggalang) & predikatnya.
     * - Deskripsi yang sudah diedit manual oleh guru tetap dipertahankan.
     */
    function erapor_resolve_eskul_desc(?string $storedKet, string $predikat, string $namaEskul, ?string $tglLahir = null, int $tingkatKelas = 0, ?string $refDate = null): string
    {
        $raw = trim((string)($storedKet ?? ''));
        $nm  = trim($namaEskul) ?: 'ekstrakurikuler';
        if (stripos($nm, 'pramuka') !== false) {
            if ($raw === '' || erapor_is_generic_eskul_desc($raw, $nm) || erapor_is_verbatim_pramuka_template($raw)) {
                return erapor_eskul_default_desc($predikat, $nm, $tglLahir, $tingkatKelas, $refDate);
            }
            return $raw;
        }
        return $raw !== '' ? $raw : erapor_eskul_default_desc($predikat, $nm, $tglLahir, $tingkatKelas, $refDate);
    }
}

if (!function_exists('erapor_eskul_default_desc')) {
    function erapor_eskul_default_desc(string $predikat, string $namaEskul, ?string $tglLahir = null, int $tingkatKelas = 0, ?string $refDate = null): string
    {
        $nm = trim($namaEskul) ?: 'ekstrakurikuler';
        $pred = in_array($predikat, ['Sangat Baik', 'Baik', 'Cukup'], true) ? $predikat : 'Baik';
        if (stripos($nm, 'pramuka') !== false) {
            $info = erapor_pramuka_tingkat($tglLahir, $tingkatKelas, $refDate);
            $tpls = erapor_pramuka_templates();
            $t = $info['tingkat'];
            if (isset($tpls[$t][$pred])) {
                return $tpls[$t][$pred];
            }
        }
        if ($pred === 'Sangat Baik') {
            return "Sangat aktif, disiplin, dan menunjukkan penguasaan keterampilan yang sangat baik dalam kegiatan ekstrakurikuler {$nm}.";
        }
        if ($pred === 'Cukup') {
            return "Cukup aktif mengikuti kegiatan ekstrakurikuler {$nm}, perlu meningkatkan kehadiran dan kedisiplinan latihan.";
        }
        return "Aktif mengikuti latihan dan menunjukkan penguasaan keterampilan yang baik dalam kegiatan ekstrakurikuler {$nm}.";
    }
}

erapor_kok_seed($koneksi);

erapor_normalize_existing_data($koneksi);

