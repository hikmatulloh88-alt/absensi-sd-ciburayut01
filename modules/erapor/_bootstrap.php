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
            foreach (['erapor_nilai', 'erapor_catatan'] as $tbl) {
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

erapor_normalize_existing_data($koneksi);

