-- Skema Referensi Fitur Pendukung SPJ & Bundel BOSP — Tahap 3 (Bundel 1-PDF & Hari Libur)
-- Idempoten (aman dijalankan ulang di MySQL / MariaDB cPanel).
-- Dijalankan otomatis pula oleh bosp_pendukung_ensure_schema() pada _pendukung_helper.php.

CREATE TABLE IF NOT EXISTS bosp_spj_bundles (
    id_bundle BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    tahun INT UNSIGNED NOT NULL DEFAULT 2026,
    bulan TINYINT UNSIGNED NOT NULL DEFAULT 0,
    sumber_dana VARCHAR(60) NOT NULL DEFAULT 'Semua',
    judul VARCHAR(255) NOT NULL DEFAULT 'Bundel SPJ BOSP',
    kertas ENUM('F4','A4') NOT NULL DEFAULT 'F4',
    kualitas ENUM('standar','tajam') NOT NULL DEFAULT 'standar',
    page_numbers TINYINT(1) NOT NULL DEFAULT 1,
    skip_cover_number TINYINT(1) NOT NULL DEFAULT 1,
    status ENUM('draft','siap','selesai') NOT NULL DEFAULT 'draft',
    auto_saved_at DATETIME NULL DEFAULT NULL,
    created_by INT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bosp_bnd_period (school_id, tahun, bulan, sumber_dana)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_spj_bundle_items (
    id_item BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    id_bundle BIGINT UNSIGNED NOT NULL,
    urutan INT UNSIGNED NOT NULL DEFAULT 1,
    tipe_item VARCHAR(40) NOT NULL,
    ref_id BIGINT UNSIGNED NULL DEFAULT NULL,
    ref_meta VARCHAR(255) NOT NULL DEFAULT '',
    judul VARCHAR(255) NOT NULL,
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    override_json LONGTEXT NULL,
    file_path VARCHAR(255) NOT NULL DEFAULT '',
    file_paths_json LONGTEXT NULL,
    images_per_page TINYINT UNSIGNED NOT NULL DEFAULT 1,
    page_count_est INT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bosp_bdi_bundle (school_id, id_bundle, urutan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_hari_libur (
    id_libur INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    tahun INT UNSIGNED NOT NULL DEFAULT 2026,
    tanggal DATE NOT NULL,
    keterangan VARCHAR(180) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_bosp_libur_school_tgl (school_id, tahun, tanggal),
    KEY idx_bosp_libur_tgl (school_id, tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
