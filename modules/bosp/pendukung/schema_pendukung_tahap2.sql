-- Skema Referensi Fitur Pendukung SPJ & Bundel BOSP — Tahap 2 (Foto & Lampiran)
-- Idempoten (aman dijalankan ulang di MySQL / MariaDB cPanel).
-- Dijalankan otomatis pula oleh bosp_pendukung_ensure_schema() pada _pendukung_helper.php.

CREATE TABLE IF NOT EXISTS bosp_lampiran_kegiatan (
    id_lampiran BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    tahun INT UNSIGNED NOT NULL DEFAULT 2026,
    bulan TINYINT UNSIGNED NOT NULL DEFAULT 1,
    sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
    jenis ENUM('foto','struk','rapat','pemeliharaan','sppd') NOT NULL DEFAULT 'foto',
    tanggal DATE NOT NULL,
    tanggal_selesai DATE NULL DEFAULT NULL,
    nomor_dok VARCHAR(120) NOT NULL DEFAULT '',
    judul VARCHAR(255) NOT NULL,
    tempat VARCHAR(180) NOT NULL DEFAULT '',
    waktu VARCHAR(60) NOT NULL DEFAULT '',
    uraian TEXT NULL,
    hasil_notulen TEXT NULL,
    kendaraan VARCHAR(100) NOT NULL DEFAULT '',
    id_trx BIGINT UNSIGNED NULL DEFAULT NULL,
    id_rekanan INT UNSIGNED NULL DEFAULT NULL,
    toko_nama VARCHAR(160) NOT NULL DEFAULT '',
    nominal BIGINT UNSIGNED NOT NULL DEFAULT 0,
    meta_json LONGTEXT NULL,
    created_by INT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bosp_lmp_period (school_id, tahun, bulan, jenis),
    KEY idx_bosp_lmp_trx (school_id, id_trx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_lampiran_file (
    id_file BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    id_lampiran BIGINT UNSIGNED NOT NULL,
    slot_label VARCHAR(40) NOT NULL DEFAULT 'foto',
    file_path VARCHAR(255) NOT NULL,
    caption VARCHAR(255) NOT NULL DEFAULT '',
    urutan INT UNSIGNED NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bosp_lfl_parent (school_id, id_lampiran, urutan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_lampiran_personel (
    id_personel BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    id_lampiran BIGINT UNSIGNED NOT NULL,
    peran ENUM('peserta_rapat','tukang','pelaksana_sppd') NOT NULL DEFAULT 'peserta_rapat',
    id_guru INT UNSIGNED NULL DEFAULT NULL,
    nama VARCHAR(160) NOT NULL,
    nip_nik VARCHAR(60) NOT NULL DEFAULT '',
    jabatan VARCHAR(120) NOT NULL DEFAULT '',
    jumlah_hari DECIMAL(6,2) NOT NULL DEFAULT 1,
    upah_harian BIGINT UNSIGNED NOT NULL DEFAULT 0,
    total_upah BIGINT UNSIGNED NOT NULL DEFAULT 0,
    ktp_file_path VARCHAR(255) NOT NULL DEFAULT '',
    urutan INT UNSIGNED NOT NULL DEFAULT 1,
    KEY idx_bosp_lpr_parent (school_id, id_lampiran, urutan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
