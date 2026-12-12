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
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_erapor_setting_ta (school_id, id_tahun_ajaran),
        CONSTRAINT fk_erapor_set_ta FOREIGN KEY (id_tahun_ajaran)
            REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_mapel (
        id_erapor_mapel INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_mapel INT UNSIGNED NOT NULL,
        tingkat TINYINT UNSIGNED NOT NULL,
        urutan SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        kelompok ENUM('Wajib','Muatan Lokal','Pilihan') NOT NULL DEFAULT 'Wajib',
        aktif TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_erapor_mapel_tingkat (id_mapel, tingkat),
        CONSTRAINT fk_erapor_mapel_ref FOREIGN KEY (id_mapel)
            REFERENCES mata_pelajaran(id_mapel) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_tp (
        id_tp INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_mapel INT UNSIGNED NOT NULL,
        tingkat TINYINT UNSIGNED NOT NULL,
        semester ENUM('Gasal','Genap') NOT NULL DEFAULT 'Gasal',
        kode_tp VARCHAR(30) NOT NULL,
        deskripsi_tp TEXT NOT NULL,
        aktif TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_erapor_tp_filter (id_mapel, tingkat, semester),
        CONSTRAINT fk_erapor_tp_mapel FOREIGN KEY (id_mapel)
            REFERENCES mata_pelajaran(id_mapel) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_nilai_tp (
        id_nilai_tp BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        id_siswa INT UNSIGNED NOT NULL,
        id_tp INT UNSIGNED NOT NULL,
        id_tahun_ajaran INT UNSIGNED NOT NULL,
        nilai_tp DECIMAL(5,2) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_erapor_nilai_tp (id_siswa, id_tp, id_tahun_ajaran),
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
        UNIQUE KEY uk_erapor_nilai (id_siswa, id_mapel, id_tahun_ajaran),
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
        KEY idx_erapor_ekskul_siswa (id_siswa, id_tahun_ajaran),
        CONSTRAINT fk_erapor_ekskul_siswa FOREIGN KEY (id_siswa)
            REFERENCES siswa(id_siswa) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_ekskul_ta FOREIGN KEY (id_tahun_ajaran)
            REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT fk_erapor_ekskul_ref FOREIGN KEY (id_ekskul)
            REFERENCES ekstrakurikuler(id_ekskul) ON DELETE SET NULL ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

    "CREATE TABLE IF NOT EXISTS erapor_catatan (
        id_erapor_catatan BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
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
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_erapor_catatan (id_siswa, id_tahun_ajaran),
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
        id_guru INT UNSIGNED NOT NULL,
        id_mapel INT UNSIGNED NOT NULL,
        id_kelas INT UNSIGNED NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_erapor_gm (id_guru, id_mapel, id_kelas),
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
        $_q_idx_sc = @mysqli_query($koneksi, "SHOW INDEX FROM `$_etbl_sc` WHERE Key_name = 'idx_{$_etbl_sc}_school'");
        if (!$_q_idx_sc || mysqli_num_rows($_q_idx_sc) === 0) {
            @mysqli_query($koneksi, "ALTER TABLE `$_etbl_sc` ADD KEY idx_{$_etbl_sc}_school (school_id)");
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
                'sakit' => 'INT UNSIGNED NULL DEFAULT NULL',
                'izin'  => 'INT UNSIGNED NULL DEFAULT NULL',
                'alpa'  => 'INT UNSIGNED NULL DEFAULT NULL',
            ]);
        }
        $added_h = false;
        foreach ($need_cols as $col => $def) {
            if (!isset($ex_hc[$col]) && @mysqli_query($koneksi, "ALTER TABLE `$tbl_hist` ADD COLUMN `$col` $def")) {
                if (in_array($col, ['tahun_ajaran', 'tingkat_kelas', 'semester', 'id_kelas'], true)) {
                    $added_h = true;
                }
            }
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

            /* Daftarkan ke mapping erapor_mapel untuk Kelas 1-6 (IPAS & Bahasa Inggris nonaktif default di Kelas 1-2) */
            if ($id_mapel_found > 0) {
                for ($t = 1; $t <= 6; $t++) {
                    $aktif_mapel = (in_array($sm['kode'], ['KM-IPAS', 'KM-BIG'], true) && $t <= 2) ? 0 : 1;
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
        ];
        try {
            /* Pastikan kolom logo_rapor ada pada tabel lama */
            $chkLogo = @mysqli_query($db, "SHOW COLUMNS FROM erapor_setting LIKE 'logo_rapor'");
            if ($chkLogo && mysqli_num_rows($chkLogo) === 0) {
                @mysqli_query($db, "ALTER TABLE erapor_setting ADD COLUMN logo_rapor VARCHAR(255) NULL DEFAULT NULL AFTER nip_kepala");
            }
            if ($default['kepala_sekolah'] === '') {
                $qks = @mysqli_query($db, "SELECT nama, nip FROM guru WHERE school_id = $sch_id AND jabatan LIKE '%Kepala Sekolah%' AND status='Aktif' ORDER BY id_guru DESC LIMIT 1");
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

        try {
            $qw = @mysqli_query($db, "SELECT 1 FROM kelas WHERE id_wali_kelas = $id_guru AND status='Aktif' LIMIT 1");
            if ($qw && mysqli_num_rows($qw) > 0) return 'wali';

            $qm = @mysqli_query($db, "SELECT 1 FROM erapor_guru_mapel WHERE id_guru = $id_guru LIMIT 1");
            if ($qm && mysqli_num_rows($qm) > 0) return 'mapel';
        } catch (Throwable $e) {
            error_log('[erapor_role_type] ' . $e->getMessage());
        }

        return 'wali';
    }
}

if (!function_exists('erapor_guru_mapel_assignments')) {
    function erapor_guru_mapel_assignments(mysqli $db): array
    {
        $id_guru = (int)($_SESSION['id_guru'] ?? 0);
        if ($id_guru <= 0) return [];
        $rows = [];
        try {
            $q = @mysqli_query($db, "SELECT id_kelas, id_mapel FROM erapor_guru_mapel WHERE id_guru = $id_guru");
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
            exit('Akses ditolak: halaman ini hanya untuk Admin, Operator, atau Wali Kelas.');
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

