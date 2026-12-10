-- ============================================================================
-- Migrasi Modul e-Rapor Full Kurikulum Merdeka (Ala I Nyoman Pasek)
-- SDN Ciburayut 01
-- Kompatibel dengan skema existing (id_siswa, id_kelas, id_mapel, id_tahun_ajaran INT UNSIGNED)
-- ============================================================================

CREATE TABLE IF NOT EXISTS erapor_setting (
    id_setting INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_tahun_ajaran INT UNSIGNED NOT NULL,
    tempat_cetak VARCHAR(100) NOT NULL DEFAULT 'Cigombong',
    tanggal_rapor DATE NOT NULL,
    kepala_sekolah VARCHAR(150) NOT NULL DEFAULT 'Solihat, S.Pd, MM',
    nip_kepala VARCHAR(50) NOT NULL DEFAULT '196910161992122002',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_erapor_setting_ta (id_tahun_ajaran),
    CONSTRAINT fk_erapor_set_ta FOREIGN KEY (id_tahun_ajaran)
        REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS erapor_mapel (
    id_erapor_mapel INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_mapel INT UNSIGNED NOT NULL,
    tingkat TINYINT UNSIGNED NOT NULL COMMENT 'Kelas 1-6',
    urutan SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    kelompok ENUM('Wajib','Muatan Lokal','Pilihan') NOT NULL DEFAULT 'Wajib',
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_erapor_mapel_tingkat (id_mapel, tingkat),
    CONSTRAINT fk_erapor_mapel_ref FOREIGN KEY (id_mapel)
        REFERENCES mata_pelajaran(id_mapel) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS erapor_tp (
    id_tp INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_mapel INT UNSIGNED NOT NULL,
    tingkat TINYINT UNSIGNED NOT NULL COMMENT 'Kelas 1-6 (Fase A:1-2, B:3-4, C:5-6)',
    semester ENUM('Gasal','Genap') NOT NULL DEFAULT 'Gasal',
    kode_tp VARCHAR(30) NOT NULL,
    deskripsi_tp TEXT NOT NULL COMMENT 'Frasa ringkas TP untuk generator deskripsi rapor',
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_erapor_tp_filter (id_mapel, tingkat, semester),
    CONSTRAINT fk_erapor_tp_mapel FOREIGN KEY (id_mapel)
        REFERENCES mata_pelajaran(id_mapel) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS erapor_nilai_tp (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS erapor_nilai (
    id_erapor_nilai BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT UNSIGNED NOT NULL,
    id_kelas INT UNSIGNED NOT NULL,
    id_mapel INT UNSIGNED NOT NULL,
    id_tahun_ajaran INT UNSIGNED NOT NULL,
    sumatif_lingkup_materi DECIMAL(5,2) NULL COMMENT 'Rata-rata Sumatif Lingkup Materi / TP',
    sumatif_akhir_semester DECIMAL(5,2) NULL COMMENT 'Nilai SAS / Sumatif Akhir Semester',
    nilai_rapor DECIMAL(5,2) NULL COMMENT 'Nilai Akhir Rapor',
    deskripsi_tertinggi TEXT NULL COMMENT 'Kalimat otomatis capaian tertinggi',
    deskripsi_terendah TEXT NULL COMMENT 'Kalimat otomatis perlu pendampingan',
    deskripsi_final TEXT NULL COMMENT 'Deskripsi final yang bisa diedit manual guru',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS erapor_ekskul (
    id_erapor_ekskul BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT UNSIGNED NOT NULL,
    id_tahun_ajaran INT UNSIGNED NOT NULL,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS erapor_catatan (
    id_erapor_catatan BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT UNSIGNED NOT NULL,
    id_kelas INT UNSIGNED NOT NULL,
    id_tahun_ajaran INT UNSIGNED NOT NULL,
    catatan_wali TEXT NULL,
    prestasi_1 VARCHAR(200) NULL,
    prestasi_1_ket VARCHAR(200) NULL,
    prestasi_2 VARCHAR(200) NULL,
    prestasi_2_ket VARCHAR(200) NULL,
    keputusan_naik VARCHAR(100) NULL COMMENT 'Naik ke kelas ... / Lulus / Tinggal di kelas ...',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
