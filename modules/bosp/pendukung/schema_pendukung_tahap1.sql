-- Skema Referensi Fitur Pendukung SPJ & Bundel BOSP — Tahap 1 (Stok & Inventaris + Honor Ekskul)
-- Idempoten (aman dijalankan ulang di MySQL / MariaDB cPanel).
-- Dijalankan otomatis pula oleh bosp_pendukung_ensure_schema() pada _pendukung_helper.php.

CREATE TABLE IF NOT EXISTS bosp_stok_barang (
    id_barang BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    kode_barang VARCHAR(50) NOT NULL DEFAULT '',
    nama_barang VARCHAR(200) NOT NULL,
    kategori VARCHAR(80) NOT NULL DEFAULT 'ATK',
    satuan VARCHAR(40) NOT NULL DEFAULT 'pcs',
    harga_terakhir BIGINT UNSIGNED NOT NULL DEFAULT 0,
    stok_saat_ini DECIMAL(12,2) NOT NULL DEFAULT 0,
    stok_minimum DECIMAL(12,2) NOT NULL DEFAULT 0,
    catatan VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bosp_stk_school (school_id, kategori, nama_barang)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_stok_mutasi (
    id_mutasi BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    tahun INT UNSIGNED NOT NULL DEFAULT 2026,
    bulan TINYINT UNSIGNED NOT NULL DEFAULT 1,
    sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
    id_barang BIGINT UNSIGNED NOT NULL,
    jenis ENUM('masuk','keluar','opname_tambah','opname_kurang') NOT NULL DEFAULT 'masuk',
    tanggal DATE NOT NULL,
    qty DECIMAL(12,2) NOT NULL DEFAULT 0,
    harga_satuan BIGINT UNSIGNED NOT NULL DEFAULT 0,
    total_nilai BIGINT UNSIGNED NOT NULL DEFAULT 0,
    saldo_sesudah DECIMAL(12,2) NOT NULL DEFAULT 0,
    id_guru INT UNSIGNED NULL DEFAULT NULL,
    pihak_nama VARCHAR(160) NOT NULL DEFAULT '',
    keperluan VARCHAR(255) NOT NULL DEFAULT '',
    id_trx BIGINT UNSIGNED NULL DEFAULT NULL,
    trx_item_hash VARCHAR(64) NULL DEFAULT NULL,
    catatan VARCHAR(255) NOT NULL DEFAULT '',
    created_by INT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bosp_mut_period (school_id, tahun, bulan, jenis),
    KEY idx_bosp_mut_brg (school_id, id_barang, tanggal),
    KEY idx_bosp_mut_trx (school_id, id_trx, trx_item_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_stok_opname (
    id_opname BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    tahun INT UNSIGNED NOT NULL DEFAULT 2026,
    bulan TINYINT UNSIGNED NOT NULL DEFAULT 12,
    tanggal DATE NOT NULL,
    nomor_ba VARCHAR(120) NOT NULL DEFAULT '',
    petugas_nama VARCHAR(160) NOT NULL DEFAULT '',
    catatan TEXT NULL,
    items_json LONGTEXT NOT NULL,
    created_by INT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bosp_opn_period (school_id, tahun, tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_aset_inventaris (
    id_aset BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    tahun_perolehan INT UNSIGNED NOT NULL DEFAULT 2026,
    sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
    kode_barang VARCHAR(60) NOT NULL DEFAULT '',
    register VARCHAR(40) NOT NULL DEFAULT '0001',
    nama_barang VARCHAR(200) NOT NULL,
    merk_tipe VARCHAR(160) NOT NULL DEFAULT '',
    tanggal_perolehan DATE NOT NULL,
    jumlah INT UNSIGNED NOT NULL DEFAULT 1,
    satuan VARCHAR(40) NOT NULL DEFAULT 'unit',
    harga_satuan BIGINT UNSIGNED NOT NULL DEFAULT 0,
    total_nilai BIGINT UNSIGNED NOT NULL DEFAULT 0,
    lokasi_ruangan VARCHAR(120) NOT NULL DEFAULT '',
    kondisi ENUM('Baik','Kurang Baik','Rusak Berat') NOT NULL DEFAULT 'Baik',
    id_rekanan INT UNSIGNED NULL DEFAULT NULL,
    toko_nama VARCHAR(160) NOT NULL DEFAULT '',
    id_trx BIGINT UNSIGNED NULL DEFAULT NULL,
    trx_item_hash VARCHAR(64) NULL DEFAULT NULL,
    foto_path VARCHAR(255) NOT NULL DEFAULT '',
    catatan VARCHAR(255) NOT NULL DEFAULT '',
    created_by INT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bosp_aset_school (school_id, tahun_perolehan, kondisi),
    KEY idx_bosp_aset_trx (school_id, id_trx, trx_item_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_honor_pembina (
    id_pembina INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    id_guru INT UNSIGNED NULL DEFAULT NULL,
    id_ekskul INT UNSIGNED NULL DEFAULT NULL,
    id_rekanan INT UNSIGNED NULL DEFAULT NULL,
    nama_pembina VARCHAR(160) NOT NULL,
    nama_ekskul VARCHAR(120) NOT NULL,
    asal_pembina ENUM('Guru/PTK','Luar Sekolah') NOT NULL DEFAULT 'Guru/PTK',
    npwp VARCHAR(40) NOT NULL DEFAULT '',
    nama_bank VARCHAR(100) NOT NULL DEFAULT '',
    no_rekening VARCHAR(60) NOT NULL DEFAULT '',
    satuan_tarif ENUM('Pertemuan','Bulan') NOT NULL DEFAULT 'Pertemuan',
    tarif_default BIGINT UNSIGNED NOT NULL DEFAULT 0,
    pph_preset VARCHAR(30) NOT NULL DEFAULT 'bebas',
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bosp_hpm_school (school_id, aktif, nama_ekskul)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_honor_bayar (
    id_honor BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    tahun INT UNSIGNED NOT NULL DEFAULT 2026,
    bulan TINYINT UNSIGNED NOT NULL DEFAULT 1,
    sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
    tanggal_bayar DATE NOT NULL,
    no_daftar VARCHAR(100) NOT NULL DEFAULT '',
    id_pembina INT UNSIGNED NOT NULL,
    nama_pembina VARCHAR(160) NOT NULL,
    nama_ekskul VARCHAR(120) NOT NULL,
    jumlah_satuan DECIMAL(8,2) NOT NULL DEFAULT 1,
    tarif_satuan BIGINT UNSIGNED NOT NULL DEFAULT 0,
    jumlah_kotor BIGINT UNSIGNED NOT NULL DEFAULT 0,
    pph_jenis VARCHAR(30) NOT NULL DEFAULT '',
    potongan_pajak BIGINT UNSIGNED NOT NULL DEFAULT 0,
    jumlah_bersih BIGINT UNSIGNED NOT NULL DEFAULT 0,
    hadir_dates_json TEXT NULL,
    id_trx BIGINT UNSIGNED NULL DEFAULT NULL,
    catatan VARCHAR(255) NOT NULL DEFAULT '',
    created_by INT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bosp_hby_period (school_id, tahun, bulan),
    KEY idx_bosp_hby_pembina (school_id, id_pembina)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
