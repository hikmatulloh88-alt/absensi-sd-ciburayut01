-- ============================================================================
-- Skema Baru Database BOSP (SICIBU — SDN Ciburayut 01)
-- Fokus Inti:
--   1. bosp_upload_pdf : Riwayat & arsip file PDF ARKAS yang di-upload (RAPBS / BKU)
--   2. bosp_rapbs      : Data RAPBS / RKAS per Sumber Dana (BOSP Reguler, BOSKIN, SiLPA, BOSDA, Lainnya)
--   3. bosp_penerima   : Data Rekening Penerima (otomatis terhubung ke tabel `guru` via id_guru + Toko / VA SIPLah)
--   4. bosp_bku        : Data Buku Kas Umum (Penerimaan & Pengeluaran per Sumber Dana + relasi id_penerima)
-- ============================================================================

CREATE TABLE IF NOT EXISTS bosp_upload_pdf (
    id_upload INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    jenis_dokumen ENUM('RAPBS', 'BKU') NOT NULL,
    sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler' COMMENT 'BOSP Reguler, BOSP Kinerja (BOSKIN), SiLPA, BOSP Daerah (BOSDA), Lainnya',
    tahun SMALLINT UNSIGNED NOT NULL,
    bulan TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = Tahunan, 1..12 = Januari..Desember',
    nama_file VARCHAR(255) NOT NULL,
    file_tersimpan VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Nama file tersimpan di modules/bosp/uploads/',
    ukuran_file INT UNSIGNED NOT NULL DEFAULT 0,
    file_hash CHAR(64) NOT NULL DEFAULT '',
    jumlah_baris INT UNSIGNED NOT NULL DEFAULT 0,
    total_nominal BIGINT NOT NULL DEFAULT 0,
    keterangan VARCHAR(255) NOT NULL DEFAULT '',
    uploaded_by INT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bosp_up_school (school_id, tahun, jenis_dokumen),
    KEY idx_bosp_up_sumber (school_id, sumber_dana)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_rapbs (
    id_rapbs INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    id_upload INT UNSIGNED NULL DEFAULT NULL,
    tahun SMALLINT UNSIGNED NOT NULL,
    bulan TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT '0 = Tahunan, 1..12 = Januari..Desember',
    sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
    no_urut INT UNSIGNED NOT NULL DEFAULT 0,
    kode_kegiatan VARCHAR(50) NOT NULL DEFAULT '',
    nama_kegiatan VARCHAR(255) NOT NULL DEFAULT '',
    kode_rekening VARCHAR(50) NOT NULL DEFAULT '',
    nama_rekening VARCHAR(255) NOT NULL DEFAULT '',
    kode_item VARCHAR(20) NOT NULL DEFAULT '',
    uraian VARCHAR(255) NOT NULL,
    volume DECIMAL(12,2) NOT NULL DEFAULT 1.00,
    satuan VARCHAR(40) NOT NULL DEFAULT '',
    harga_satuan BIGINT NOT NULL DEFAULT 0,
    jenis_belanja VARCHAR(40) NOT NULL DEFAULT 'Belanja Operasi',
    anggaran BIGINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bosp_rapbs_filter (school_id, tahun, sumber_dana, bulan),
    KEY idx_bosp_rapbs_upload (id_upload),
    KEY idx_bosp_rapbs_rek (school_id, tahun, kode_rekening)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_penerima (
    id_penerima INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    id_guru INT UNSIGNED NULL DEFAULT NULL COMMENT 'Relasi langsung ke guru.id_guru untuk Guru/PTK sekolah',
    kategori ENUM('guru', 'toko', 'jasa', 'lainnya') NOT NULL DEFAULT 'guru',
    nama_penerima VARCHAR(160) NOT NULL,
    nip VARCHAR(50) NOT NULL DEFAULT '',
    jabatan VARCHAR(100) NOT NULL DEFAULT '',
    jenis_rekening ENUM('Rekening Bank', 'VA SIPLah') NOT NULL DEFAULT 'Rekening Bank',
    nama_bank VARCHAR(100) NOT NULL DEFAULT 'Bank BJB',
    no_rekening VARCHAR(60) NOT NULL DEFAULT '',
    atas_nama VARCHAR(160) NOT NULL DEFAULT '',
    npwp VARCHAR(40) NOT NULL DEFAULT '',
    no_hp VARCHAR(40) NOT NULL DEFAULT '',
    alamat VARCHAR(255) NOT NULL DEFAULT '',
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bosp_pen_school_kat (school_id, kategori, aktif),
    KEY idx_bosp_pen_guru (school_id, id_guru),
    KEY idx_bosp_pen_rek (school_id, no_rekening)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bosp_bku (
    id_bku INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    school_id INT UNSIGNED NOT NULL DEFAULT 1,
    id_upload INT UNSIGNED NULL DEFAULT NULL,
    id_rapbs INT UNSIGNED NULL DEFAULT NULL,
    id_penerima INT UNSIGNED NULL DEFAULT NULL COMMENT 'Relasi ke bosp_penerima.id_penerima (Guru / Toko)',
    tahun SMALLINT UNSIGNED NOT NULL,
    bulan TINYINT UNSIGNED NOT NULL DEFAULT 1,
    tanggal DATE NOT NULL,
    sumber_dana VARCHAR(60) NOT NULL DEFAULT 'BOSP Reguler',
    no_bukti VARCHAR(80) NOT NULL DEFAULT '',
    kode_kegiatan VARCHAR(60) NOT NULL DEFAULT '',
    kode_rekening VARCHAR(60) NOT NULL DEFAULT '',
    jenis_mutasi ENUM('masuk', 'keluar', 'pajak_pungut', 'pajak_setor') NOT NULL DEFAULT 'keluar',
    uraian VARCHAR(255) NOT NULL,
    penerimaan BIGINT NOT NULL DEFAULT 0,
    pengeluaran BIGINT NOT NULL DEFAULT 0,
    saldo_pdf BIGINT NOT NULL DEFAULT 0,
    penerima_nama VARCHAR(160) NOT NULL DEFAULT '',
    cara_bayar VARCHAR(40) NOT NULL DEFAULT 'Non-Tunai',
    ppn BIGINT NOT NULL DEFAULT 0,
    pph_jenis VARCHAR(30) NOT NULL DEFAULT '',
    pph_nilai BIGINT NOT NULL DEFAULT 0,
    catatan VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_bosp_bku_filter (school_id, tahun, sumber_dana, bulan, tanggal),
    KEY idx_bosp_bku_upload (id_upload),
    KEY idx_bosp_bku_penerima (id_penerima),
    KEY idx_bosp_bku_bukti (school_id, tahun, no_bukti)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
