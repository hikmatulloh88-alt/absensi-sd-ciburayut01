<?php
declare(strict_types=1);

/**
 * Helper Modular Fitur Pendukung SPJ & Bundel BOSP — Tahap 1 (Stok & Inventaris + Honor Ekskul).
 * Dipisahkan agar modules/bosp/_helper.php tetap ramping dan mudah dipelihara.
 */

if (!function_exists('bosp_pendukung_ensure_schema')) {
    function bosp_pendukung_ensure_schema(mysqli $db): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $sig = 'bosp_pendukung_v2_' . (int)@filemtime(__FILE__) . '_' . (int)@filesize(__FILE__);
        if (function_exists('app_schema_needs_migration') && !app_schema_needs_migration($db, 'bosp_pendukung_schema', $sig)) {
            return;
        }

        $ddls = [
            "CREATE TABLE IF NOT EXISTS bosp_stok_barang (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_stok_mutasi (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_stok_opname (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_aset_inventaris (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_honor_pembina (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_honor_bayar (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_lampiran_kegiatan (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_lampiran_file (
                id_file BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                id_lampiran BIGINT UNSIGNED NOT NULL,
                slot_label VARCHAR(40) NOT NULL DEFAULT 'foto',
                file_path VARCHAR(255) NOT NULL,
                caption VARCHAR(255) NOT NULL DEFAULT '',
                urutan INT UNSIGNED NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_bosp_lfl_parent (school_id, id_lampiran, urutan)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_lampiran_personel (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_spj_bundles (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_spj_bundle_items (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS bosp_hari_libur (
                id_libur INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                tahun INT UNSIGNED NOT NULL DEFAULT 2026,
                tanggal DATE NOT NULL,
                keterangan VARCHAR(180) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uk_bosp_libur_school_tgl (school_id, tahun, tanggal),
                KEY idx_bosp_libur_tgl (school_id, tanggal)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];

        foreach ($ddls as $sql) {
            try {
                @mysqli_query($db, $sql);
            } catch (Throwable $e) {
                error_log('[bosp_pendukung_ensure_schema] ' . $e->getMessage());
            }
        }

        if (function_exists('app_schema_meta_set')) {
            app_schema_meta_set($db, 'bosp_pendukung_schema', $sig);
        }
    }
}

if (!function_exists('bosp_pendukung_ensure_upload_dir')) {
    function bosp_pendukung_ensure_upload_dir(int $school_id, string $sub = 'aset'): array
    {
        $parts = array_values(array_filter(array_map(static function ($seg) {
            return preg_replace('/[^a-z0-9_-]/i', '', trim((string)$seg));
        }, explode('/', str_replace('\\', '/', $sub)))));
        $subClean = $parts ? implode('/', $parts) : 'aset';
        $sid = max(1, $school_id);
        $baseDir = dirname(__DIR__) . '/uploads';
        if (!is_dir($baseDir)) {
            @mkdir($baseDir, 0775, true);
        }
        $htRoot = $baseDir . '/.htaccess';
        $htContent = "Options -Indexes\n\n"
            . "<FilesMatch \"\\.(?i:php|phtml|phar|php3|php4|php5|php7|php8|cgi|pl|py|sh|asp|aspx|jsp|shtml|htaccess)$\">\n"
            . "    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n"
            . "    <IfModule !mod_authz_core.c>\n        Order allow,deny\n        Deny from all\n    </IfModule>\n"
            . "</FilesMatch>\n";
        $needWriteHt = !is_file($htRoot);
        if (!$needWriteHt) {
            $curHt = (string)@file_get_contents($htRoot);
            if (stripos($curHt, 'php_flag') !== false) {
                $needWriteHt = true;
            }
        }
        if ($needWriteHt) {
            @file_put_contents($htRoot, $htContent);
        }
        $subDir = $baseDir . '/' . $sid . '/' . $subClean;
        if (!is_dir($subDir)) {
            @mkdir($subDir, 0775, true);
        }
        if (!is_file($subDir . '/index.html')) {
            @file_put_contents($subDir . '/index.html', '');
        }
        return [
            'abs' => $subDir,
            'rel' => 'modules/bosp/uploads/' . $sid . '/' . $subClean,
        ];
    }
}

if (!function_exists('bosp_pendukung_save_photo')) {
    /**
     * Validasi & simpan foto dengan kompresi otomatis (maks lebar 1100px, kualitas 75%).
     */
    function bosp_pendukung_save_photo(array $file, int $school_id, string $sub = 'aset', string $prefix = 'aset'): array
    {
        if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'File foto belum dipilih atau gagal diunggah.'];
        }
        if ((int)($file['size'] ?? 0) > 8 * 1024 * 1024) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'Ukuran file foto terlalu besar (maks. 8 MB sebelum kompresi).'];
        }
        $origName = (string)($file['name'] ?? '');
        $extOrigin = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
        if ($extOrigin !== '' && !in_array($extOrigin, $allowedExt, true)) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.'];
        }
        $mime = '';
        if (class_exists('finfo')) {
            $fi = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string)$fi->file((string)$file['tmp_name']);
        } elseif (function_exists('getimagesize')) {
            $inf = @getimagesize((string)$file['tmp_name']);
            $mime = is_array($inf) ? (string)($inf['mime'] ?? '') : '';
        }
        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        if (!isset($mimeMap[$mime])) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'Isi file bukan gambar JPG/PNG/WEBP yang sah.'];
        }

        $dirs = bosp_pendukung_ensure_upload_dir($school_id, $sub);
        $pfx = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'img';
        $fileName = $pfx . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $mimeMap[$mime];
        $destPath = $dirs['abs'] . '/' . $fileName;

        $mediaHelper = dirname(__DIR__, 3) . '/config/media_helper.php';
        if (is_file($mediaHelper) && !function_exists('app_compress_save_image')) {
            require_once $mediaHelper;
        }
        $saved = function_exists('app_compress_save_image')
            ? app_compress_save_image((string)$file['tmp_name'], $destPath, 1100, 75)
            : @move_uploaded_file((string)$file['tmp_name'], $destPath);

        if (!$saved || !is_file($destPath)) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'Gagal menyimpan file foto ke server.'];
        }
        return [
            'ok'       => true,
            'rel_path' => $dirs['rel'] . '/' . $fileName,
            'error'    => '',
        ];
    }
}

if (!function_exists('bosp_pendukung_remove_file')) {
    function bosp_pendukung_remove_file(?string $relPath): void
    {
        $rel = ltrim(str_replace('\\', '/', trim((string)($relPath ?? ''))), '/');
        if ($rel === '' || strpos($rel, 'modules/bosp/uploads/') !== 0) {
            return;
        }
        $base = realpath(dirname(__DIR__) . '/uploads');
        $target = realpath(dirname(__DIR__, 3) . '/' . $rel);
        if ($base && $target && strpos($target, $base) === 0 && is_file($target)) {
            @unlink($target);
        }
    }
}

if (!function_exists('bosp_pendukung_default_tgl')) {
    function bosp_pendukung_default_tgl(int $tahun, int $bulan): string
    {
        $yr = max(2020, min(2050, $tahun));
        if ($bulan >= 1 && $bulan <= 12) {
            if ($yr === (int)date('Y') && $bulan === (int)date('n')) {
                return date('Y-m-d');
            }
            $maxDay = (int)date('t', strtotime(sprintf('%04d-%02d-01', $yr, $bulan)) ?: time());
            $day = min((int)date('j'), $maxDay);
            return sprintf('%04d-%02d-%02d', $yr, $bulan, $day);
        }
        if ($yr === (int)date('Y')) {
            return date('Y-m-d');
        }
        return sprintf('%04d-%02d-%02d', $yr, (int)date('n'), (int)date('j'));
    }
}

if (!function_exists('bosp_pendukung_fmt_qty')) {
    function bosp_pendukung_fmt_qty($qty): string
    {
        $v = round((float)$qty, 2);
        if (abs($v - round($v)) < 0.005) {
            return number_format($v, 0, ',', '.');
        }
        return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    }
}

if (!function_exists('bosp_stok_kategori_list')) {
    function bosp_stok_kategori_list(): array
    {
        return [
            'ATK',
            'Cetak/Penggandaan',
            'Alat Kebersihan',
            'Bahan Pemeliharaan',
            'Bahan Pembelajaran',
            'Obat/UKS',
            'Konsumsi',
            'Lainnya',
        ];
    }
}

if (!function_exists('bosp_stok_guess_category')) {
    function bosp_stok_guess_category(string $nama, string $kodeRek = ''): string
    {
        $low = mb_strtolower($nama . ' ' . $kodeRek);
        if (preg_match('/(sapu|pel|sabun|pelicin|pewangi|tisu|tissue|lap|kemoceng|sikat|pembersih|karbol|detergen|kebersihan|tempat sampah)/', $low)) {
            return 'Alat Kebersihan';
        }
        if (preg_match('/(id card|name\s*tag|nametag|spanduk|banner|fotokopi|foto copy|jilid|cetak|undangan|rapor|kartu|map\s*ijazah|stempel|brosur)/', $low)) {
            return 'Cetak/Penggandaan';
        }
        if (preg_match('/(cat\b|kuas|thinner|semen|paku|baut|pipa|kran|lampu|saklar|kabel|gembok|engsel|pemeliharaan)/', $low)) {
            return 'Bahan Pemeliharaan';
        }
        if (preg_match('/(p3k|obat|betadine|hansaplast|kapas|uks|alkohol)/', $low)) {
            return 'Obat/UKS';
        }
        if (preg_match('/(snack|nasi|makan|minum|air\s*mineral|kopi|teh|kue|konsumsi)/', $low)) {
            return 'Konsumsi';
        }
        if (preg_match('/(kapur|spidol|prakarya|kertas\s*origami|bola|alat\s*peraga|pembelajaran)/', $low)) {
            return 'Bahan Pembelajaran';
        }
        if (preg_match('/(tinta|hvs|kertas|pulpen|pena|pensil|penghapus|penggaris|map|zipper|block\s*note|buku\s*tulis|stapler|isi\s*stapler|lakban|lem|gunting|ordner|folder|binder|atk|5\.1\.02\.01\.01\.0024|5\.1\.02\.01\.01\.0025)/', $low)) {
            return 'ATK';
        }
        return 'ATK';
    }
}

if (!function_exists('bosp_stok_is_modal_item')) {
    function bosp_stok_is_modal_item(string $nama, string $kodeRek = ''): bool
    {
        if (strpos(trim($kodeRek), '5.2.') === 0) {
            return true;
        }
        $low = mb_strtolower($nama . ' ' . $kodeRek);
        return (bool)preg_match('/(laptop|komputer|pc\b|printer|proyektor|lcd|speaker|sound\s*system|lemari|rak\b|meja|kursi|papan\s*tulis|kipas|ac\b|kamera|mikrofon|etalase|filling\s*cabinet|belanja\s*modal)/', $low);
    }
}

if (!function_exists('bosp_stok_item_hash')) {
    function bosp_stok_item_hash(int $idTrx, int $idx, string $nama, float $qty, int $harga): string
    {
        $norm = preg_replace('/\s+/', ' ', mb_strtolower(trim($nama)));
        return substr(sha1($idTrx . '|' . $idx . '|' . $norm . '|' . round($qty, 2) . '|' . $harga), 0, 32);
    }
}

if (!function_exists('bosp_stok_items_from_trx')) {
    /**
     * Ekstrak rincian item dari bosp_transaksi.items_json lengkap dengan hash unik anti-dobel.
     */
    function bosp_stok_items_from_trx(array $trx): array
    {
        $idTrx = (int)($trx['id_trx'] ?? 0);
        $rawJson = (string)($trx['items_json'] ?? '');
        $dec = $rawJson !== '' ? json_decode($rawJson, true) : [];
        if (!is_array($dec) || !$dec) {
            return [];
        }
        $kdRek = (string)($trx['kode_rekening'] ?? '');
        $out = [];
        foreach ($dec as $idx => $it) {
            if (!is_array($it)) {
                continue;
            }
            $nm = trim((string)($it['nama'] ?? ''));
            $qty = max(0.01, (float)($it['qty'] ?? 1));
            $sat = trim((string)($it['satuan'] ?? 'pcs')) ?: 'pcs';
            $hrg = max(0, (int)($it['harga'] ?? 0));
            if ($nm === '' && $hrg <= 0) {
                continue;
            }
            $idxInt = (int)$idx;
            $out[] = [
                'idx'        => $idxInt,
                'nama'       => $nm,
                'qty'        => $qty,
                'satuan'     => $sat,
                'harga'      => $hrg,
                'subtotal'   => (int)round($qty * $hrg),
                'guess_kat'  => bosp_stok_guess_category($nm, $kdRek),
                'is_modal'   => bosp_stok_is_modal_item($nm, $kdRek),
                'hash'       => bosp_stok_item_hash($idTrx, $idxInt, $nm, $qty, $hrg),
            ];
        }
        return $out;
    }
}

if (!function_exists('bosp_stok_recalc_barang')) {
    /**
     * Hitung ulang saldo berjalan (saldo_sesudah) seluruh mutasi barang berdasarkan urutan tanggal & ID,
     * serta perbarui stok_saat_ini dan harga_terakhir pada tabel bosp_stok_barang.
     */
    function bosp_stok_recalc_barang(mysqli $db, int $school_id, int $id_barang): float
    {
        if ($id_barang <= 0) {
            return 0.0;
        }
        $sch = bosp_school_where('', $school_id);
        $saldo = 0.0;
        $lastHargaMasuk = 0;

        try {
            $q = @mysqli_query(
                $db,
                "SELECT id_mutasi, jenis, qty, harga_satuan, saldo_sesudah
                 FROM bosp_stok_mutasi
                 WHERE $sch AND id_barang = " . (int)$id_barang . "
                 ORDER BY tanggal ASC, id_mutasi ASC"
            );
            $updSt = mysqli_prepare($db, "UPDATE bosp_stok_mutasi SET saldo_sesudah = ? WHERE id_mutasi = ? AND $sch LIMIT 1");
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $qty = (float)($r['qty'] ?? 0);
                    $jns = (string)($r['jenis'] ?? 'masuk');
                    if ($jns === 'masuk' || $jns === 'opname_tambah') {
                        $saldo += $qty;
                        if ($jns === 'masuk' && (int)($r['harga_satuan'] ?? 0) > 0) {
                            $lastHargaMasuk = (int)$r['harga_satuan'];
                        }
                    } else {
                        $saldo -= $qty;
                    }
                    $saldoRnd = round($saldo, 2);
                    if ($updSt && abs($saldoRnd - (float)($r['saldo_sesudah'] ?? 0)) > 0.001) {
                        $mid = (int)$r['id_mutasi'];
                        mysqli_stmt_bind_param($updSt, 'di', $saldoRnd, $mid);
                        @mysqli_stmt_execute($updSt);
                    }
                }
            }
            if ($updSt) {
                mysqli_stmt_close($updSt);
            }

            $finalSaldo = round($saldo, 2);
            if ($lastHargaMasuk > 0) {
                $stBrg = mysqli_prepare($db, "UPDATE bosp_stok_barang SET stok_saat_ini = ?, harga_terakhir = ? WHERE id_barang = ? AND $sch LIMIT 1");
                if ($stBrg) {
                    mysqli_stmt_bind_param($stBrg, 'dii', $finalSaldo, $lastHargaMasuk, $id_barang);
                    @mysqli_stmt_execute($stBrg);
                    mysqli_stmt_close($stBrg);
                }
            } else {
                $stBrg = mysqli_prepare($db, "UPDATE bosp_stok_barang SET stok_saat_ini = ? WHERE id_barang = ? AND $sch LIMIT 1");
                if ($stBrg) {
                    mysqli_stmt_bind_param($stBrg, 'di', $finalSaldo, $id_barang);
                    @mysqli_stmt_execute($stBrg);
                    mysqli_stmt_close($stBrg);
                }
            }
            return $finalSaldo;
        } catch (Throwable $e) {
            error_log('[bosp_stok_recalc_barang] ' . $e->getMessage());
        }
        return round($saldo, 2);
    }
}

if (!function_exists('bosp_aset_next_register')) {
    function bosp_aset_next_register(mysqli $db, int $school_id): string
    {
        $sch = bosp_school_where('', $school_id);
        $max = 0;
        try {
            $q = @mysqli_query($db, "SELECT register FROM bosp_aset_inventaris WHERE $sch");
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $num = (int)preg_replace('/\D/', '', (string)($r['register'] ?? ''));
                    if ($num > $max && $num < 99999) {
                        $max = $num;
                    }
                }
            }
        } catch (Throwable $ignored) {}
        return sprintf('%04d', $max + 1);
    }
}

if (!function_exists('bosp_honor_next_nomor')) {
    function bosp_honor_next_nomor(mysqli $db, int $school_id, int $tahun, int $bulan): string
    {
        $sch = bosp_school_where('', $school_id);
        $rom = function_exists('bosp_roman_month') ? bosp_roman_month(max(1, min(12, $bulan ?: (int)date('n')))) : 'XI';
        $maxSeq = 0;
        try {
            $q = @mysqli_query($db, "SELECT no_daftar FROM bosp_honor_bayar WHERE $sch AND tahun = " . (int)$tahun);
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    if (preg_match('~^\s*(\d{1,4})\b~', (string)($r['no_daftar'] ?? ''), $m)) {
                        $n = (int)$m[1];
                        if ($n > $maxSeq && $n < 1900) {
                            $maxSeq = $n;
                        }
                    }
                }
            }
        } catch (Throwable $ignored) {}
        return sprintf('%03d/HNR-EKSKUL/%s/%d', $maxSeq + 1, $rom, $tahun);
    }
}

if (!function_exists('bosp_pendukung_tax_presets_honor')) {
    /**
     * Ambil pilihan PPh Ps. 21 & bebas pajak langsung dari bosp_tax_presets() modul BOSP utama.
     */
    function bosp_pendukung_tax_presets_honor(): array
    {
        $all = function_exists('bosp_tax_presets') ? bosp_tax_presets() : [];
        $out = [];
        foreach ($all as $k => $v) {
            if ($k === 'bebas' || strpos((string)$k, 'honor_') === 0 || stripos((string)($v['pph_jenis'] ?? ''), '21') !== false) {
                $out[$k] = $v;
            }
        }
        if (!$out) {
            $out['bebas'] = ['label' => 'Tanpa Potongan Pajak (0%)', 'ppn_rate' => 0.0, 'pph_jenis' => '', 'pph_rate' => 0.0];
        }
        return $out;
    }
}

if (!function_exists('bosp_pendukung_calc_honor')) {
    function bosp_pendukung_calc_honor(float $qty, int $tarif, string $presetKey): array
    {
        $presets = bosp_pendukung_tax_presets_honor();
        $pr = $presets[$presetKey] ?? ($presets['bebas'] ?? ['label' => 'Tanpa Pajak', 'pph_jenis' => '', 'pph_rate' => 0.0]);
        $kotor = max(0, (int)round(max(0, $qty) * max(0, $tarif)));
        $rate = (float)($pr['pph_rate'] ?? 0.0);
        $pajak = max(0, (int)round($kotor * $rate));
        $bersih = max(0, $kotor - $pajak);
        return [
            'jumlah_kotor'   => $kotor,
            'pph_jenis'      => (string)($pr['pph_jenis'] ?? ''),
            'pph_rate'       => $rate,
            'potongan_pajak' => $pajak,
            'jumlah_bersih'  => $bersih,
            'label'          => (string)($pr['label'] ?? ''),
        ];
    }
}

if (!function_exists('bosp_pendukung_load_ekskul')) {
    function bosp_pendukung_load_ekskul(mysqli $db, int $school_id): array
    {
        $out = [];
        try {
            $hasSch = false;
            $c = @mysqli_query($db, "SHOW COLUMNS FROM ekstrakurikuler LIKE 'school_id'");
            if ($c && mysqli_num_rows($c) > 0) {
                $hasSch = true;
            }
            $whereSch = $hasSch ? bosp_school_where('e', $school_id) : '1=1';
            $sql = "SELECT e.id_ekskul, e.nama_ekskul, e.id_guru_pembina, e.hari, e.status, g.nama AS pembina_nama
                    FROM ekstrakurikuler e
                    LEFT JOIN guru g ON g.id_guru = e.id_guru_pembina
                    WHERE $whereSch AND e.status = 'Aktif'
                    ORDER BY e.nama_ekskul ASC";
            $q = @mysqli_query($db, $sql);
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $out[] = $r;
                }
            }
        } catch (Throwable $ignored) {}
        return $out;
    }
}

if (!function_exists('bosp_pendukung_jurnal_dates')) {
    function bosp_pendukung_jurnal_dates(mysqli $db, int $school_id, int $id_ekskul, int $tahun, int $bulan): array
    {
        if ($id_ekskul <= 0 || $tahun < 2020 || $bulan < 1 || $bulan > 12) {
            return [];
        }
        $out = [];
        try {
            $hasSch = false;
            $c = @mysqli_query($db, "SHOW COLUMNS FROM ekskul_kegiatan LIKE 'school_id'");
            if ($c && mysqli_num_rows($c) > 0) {
                $hasSch = true;
            }
            $whereSch = $hasSch ? bosp_school_where('', $school_id) : '1=1';
            $st = mysqli_prepare(
                $db,
                "SELECT tanggal, judul
                 FROM ekskul_kegiatan
                 WHERE $whereSch AND id_ekskul = ? AND YEAR(tanggal) = ? AND MONTH(tanggal) = ?
                 ORDER BY tanggal ASC, id_kegiatan ASC"
            );
            if ($st) {
                mysqli_stmt_bind_param($st, 'iii', $id_ekskul, $tahun, $bulan);
                mysqli_stmt_execute($st);
                $rs = mysqli_stmt_get_result($st);
                if ($rs) {
                    while ($r = mysqli_fetch_assoc($rs)) {
                        $out[] = [
                            'tanggal' => (string)$r['tanggal'],
                            'judul'   => (string)($r['judul'] ?? ''),
                        ];
                    }
                }
                mysqli_stmt_close($st);
            }
        } catch (Throwable $ignored) {}
        return $out;
    }
}

if (!function_exists('bosp_pendukung_status_summary')) {
    /**
     * Hitung warna lampu status sederhana untuk strip panduan (Hijau/Kuning/Abu-abu).
     */
    function bosp_pendukung_status_summary(mysqli $db, int $school_id, int $tahun, int $bulan, string $sumber, string $tabMode): array
    {
        $sch = bosp_school_where('', $school_id);
        if ($tabMode === 'stok') {
            $cntBrg = 0;
            $cntAset = 0;
            $cntLow = 0;
            $cntUnpulledSpj = 0;
            $pulledHashes = [];

            try {
                $q1 = @mysqli_query($db, "SELECT COUNT(*) AS jml, SUM(CASE WHEN stok_minimum > 0 AND stok_saat_ini <= stok_minimum THEN 1 ELSE 0 END) AS menipis FROM bosp_stok_barang WHERE $sch");
                if ($q1 && ($r1 = mysqli_fetch_assoc($q1))) {
                    $cntBrg = (int)($r1['jml'] ?? 0);
                    $cntLow = (int)($r1['menipis'] ?? 0);
                }
                $q2 = @mysqli_query($db, "SELECT COUNT(*) AS jml FROM bosp_aset_inventaris WHERE $sch AND tahun_perolehan = " . (int)$tahun);
                if ($q2 && ($r2 = mysqli_fetch_assoc($q2))) {
                    $cntAset = (int)($r2['jml'] ?? 0);
                }
                $qm = @mysqli_query($db, "SELECT id_trx, trx_item_hash FROM bosp_stok_mutasi WHERE $sch AND id_trx IS NOT NULL AND trx_item_hash IS NOT NULL");
                if ($qm) {
                    while ($rm = mysqli_fetch_assoc($qm)) {
                        $pulledHashes[(int)$rm['id_trx'] . '|' . (string)$rm['trx_item_hash']] = true;
                    }
                }
                $qa = @mysqli_query($db, "SELECT id_trx, trx_item_hash FROM bosp_aset_inventaris WHERE $sch AND id_trx IS NOT NULL AND trx_item_hash IS NOT NULL");
                if ($qa) {
                    while ($ra = mysqli_fetch_assoc($qa)) {
                        $pulledHashes[(int)$ra['id_trx'] . '|' . (string)$ra['trx_item_hash']] = true;
                    }
                }
                $bFilter = $bulan > 0 ? (" AND MONTH(tanggal) = " . (int)$bulan) : '';
                $sCond = function_exists('bosp_sumber_sql_clause') ? bosp_sumber_sql_clause($db, 'tahap', $sumber) : '';
                $sFilter = $sCond !== '' ? (" AND " . $sCond) : '';
                $qt = @mysqli_query($db, "SELECT id_trx, items_json, kode_rekening, uraian FROM bosp_transaksi WHERE $sch AND tahun = " . (int)$tahun . " AND jenis = 'belanja' $bFilter $sFilter");
                if ($qt) {
                    while ($rt = mysqli_fetch_assoc($qt)) {
                        $items = bosp_stok_items_from_trx($rt);
                        if (!$items) {
                            continue;
                        }
                        $tid = (int)$rt['id_trx'];
                        $hasUnpulled = false;
                        foreach ($items as $it) {
                            if (!isset($pulledHashes[$tid . '|' . $it['hash']])) {
                                $hasUnpulled = true;
                                break;
                            }
                        }
                        if ($hasUnpulled) {
                            $cntUnpulledSpj++;
                        }
                    }
                }
            } catch (Throwable $ignored) {}

            if ($cntBrg === 0 && $cntAset === 0 && $cntUnpulledSpj === 0) {
                return ['color' => 'gray', 'label' => 'Abu-abu · Belum Ada Data', 'note' => 'Belum ada data barang atau aset tercatat di periode ini.'];
            }
            if ($cntUnpulledSpj > 0 || $cntLow > 0) {
                $parts = [];
                if ($cntUnpulledSpj > 0) $parts[] = "{$cntUnpulledSpj} belanja SPJ belum ditarik ke Stok/Aset";
                if ($cntLow > 0) $parts[] = "{$cntLow} barang stok menipis";
                return ['color' => 'yellow', 'label' => 'Kuning · Perlu Dicek', 'note' => implode(' · ', $parts), 'unpulled' => $cntUnpulledSpj];
            }
            return ['color' => 'green', 'label' => 'Hijau · Siap / Lengkap', 'note' => "{$cntBrg} jenis BHP & {$cntAset} aset TA {$tahun} sudah tercatat rapi.", 'unpulled' => 0];
        }

        // Mode Lampiran Foto & Bukti Fisik
        if ($tabMode === 'lampiran') {
            $cntLmp = 0;
            $cntIncompletePem = 0;
            $bCondL = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
            try {
                $ql = @mysqli_query($db, "SELECT id_lampiran, jenis FROM bosp_lampiran_kegiatan WHERE $sch AND tahun = " . (int)$tahun . " $bCondL");
                $pemIds = [];
                if ($ql) {
                    while ($rl = mysqli_fetch_assoc($ql)) {
                        $cntLmp++;
                        if (($rl['jenis'] ?? '') === 'pemeliharaan') {
                            $pemIds[] = (int)$rl['id_lampiran'];
                        }
                    }
                }
                if ($pemIds) {
                    $idList = implode(',', $pemIds);
                    $qf = @mysqli_query($db, "SELECT id_lampiran, slot_label FROM bosp_lampiran_file WHERE $sch AND id_lampiran IN ($idList)");
                    $slotMap = [];
                    if ($qf) {
                        while ($rf = mysqli_fetch_assoc($qf)) {
                            $slotMap[(int)$rf['id_lampiran']][(string)$rf['slot_label']] = true;
                        }
                    }
                    foreach ($pemIds as $pid) {
                        $sm = $slotMap[$pid] ?? [];
                        if (empty($sm['sebelum_0']) || empty($sm['proses_50']) || empty($sm['selesai_100'])) {
                            $cntIncompletePem++;
                        }
                    }
                }
            } catch (Throwable $ignored) {}

            $proofInfo = bosp_pendukung_belanja_proof_status($db, $school_id, $tahun, $bulan, $sumber);
            $cntBel = count($proofInfo['rows']);
            $cntUnproved = (int)$proofInfo['unproved_count'];

            if ($cntLmp === 0 && $cntBel === 0) {
                return ['color' => 'gray', 'label' => 'Abu-abu · Belum Ada Data', 'note' => 'Belum ada foto kegiatan, struk, atau lampiran SPJ di periode ini.'];
            }
            if ($cntUnproved > 0 || $cntIncompletePem > 0) {
                $parts = [];
                if ($cntUnproved > 0) $parts[] = "{$cntUnproved} belanja SPJ belum ada lampiran bukti/foto";
                if ($cntIncompletePem > 0) $parts[] = "{$cntIncompletePem} pekerjaan pemeliharaan belum lengkap foto 0%-50%-100%";
                return ['color' => 'yellow', 'label' => 'Kuning · Perlu Dicek', 'note' => implode(' · ', $parts), 'unproved' => $cntUnproved];
            }
            return ['color' => 'green', 'label' => 'Hijau · Siap / Lengkap', 'note' => "{$cntLmp} lampiran bukti siap dicetak & digabung ke Bundel SPJ.", 'unproved' => 0];
        }

        // Mode Bundel 1-PDF
        if ($tabMode === 'bundel') {
            $radar = bosp_pendukung_radar_warnings($db, $school_id, $tahun, $bulan, $sumber);
            $cands = bosp_pendukung_bundle_candidates($db, $school_id, $tahun, $bulan, $sumber);
            $cntRad = count($radar);
            if (count($cands) <= 2) {
                return ['color' => 'gray', 'label' => 'Abu-abu · Belum Ada Dokumen', 'note' => 'Belum ada transaksi SPJ/Honor/Lampiran di periode ini (hanya Cover & Daftar Isi).'];
            }
            if ($cntRad > 0) {
                return ['color' => 'yellow', 'label' => "Kuning · {$cntRad} Peringatan", 'note' => "Ditemukan {$cntRad} hal yang sebaiknya dicek sebelum mengunduh 1 PDF (tetap bisa lanjut unduh)."];
            }
            return ['color' => 'green', 'label' => 'Hijau · Siap Susun 1-PDF', 'note' => count($cands) . ' komponen dokumen siap disusun menjadi 1 file PDF utuh.'];
        }

        // Mode Honor Ekskul
        $cntPembina = 0;
        $cntBayar = 0;
        $cntDup = 0;
        try {
            $qp = @mysqli_query($db, "SELECT COUNT(*) AS jml FROM bosp_honor_pembina WHERE $sch AND aktif = 1");
            if ($qp && ($rp = mysqli_fetch_assoc($qp))) {
                $cntPembina = (int)($rp['jml'] ?? 0);
            }
            $bCond = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
            $qb = @mysqli_query($db, "SELECT id_pembina, bulan, COUNT(*) AS cnt FROM bosp_honor_bayar WHERE $sch AND tahun = " . (int)$tahun . " $bCond GROUP BY id_pembina, bulan");
            if ($qb) {
                while ($rb = mysqli_fetch_assoc($qb)) {
                    $cntBayar += (int)$rb['cnt'];
                    if ((int)$rb['cnt'] > 1) {
                        $cntDup++;
                    }
                }
            }
        } catch (Throwable $ignored) {}

        if ($cntPembina === 0 && $cntBayar === 0) {
            return ['color' => 'gray', 'label' => 'Abu-abu · Belum Ada', 'note' => 'Tambahkan pembina ekskul dulu, lalu catat honor bulanan.'];
        }
        if ($cntBayar === 0 || $cntDup > 0) {
            $msg = $cntDup > 0 ? "Ada {$cntDup} pembina dengan lebih dari 1 pembayaran di bulan yang sama (cek daftar di bawah)." : "{$cntPembina} pembina siap, tinggal input honor bulan terpilih.";
            return ['color' => 'yellow', 'label' => 'Kuning · Perlu Dicek', 'note' => $msg];
        }
        return ['color' => 'green', 'label' => 'Hijau · Siap / Lengkap', 'note' => "{$cntBayar} catatan honor pembina siap dicetak menjadi Tanda Terima & Daftar Hadir."];
    }
}

if (!function_exists('bosp_pendukung_render_guide_strip')) {
    function bosp_pendukung_render_guide_strip(string $tabMode, array $statusInfo, array $helpPoints): void
    {
        $badgeStyle = [
            'green'  => 'background:rgba(16,185,129,.16);color:#047857;border:1px solid rgba(16,185,129,.35)',
            'yellow' => 'background:rgba(245,158,11,.18);color:#b45309;border:1px solid rgba(245,158,11,.38)',
            'gray'   => 'background:rgba(148,163,184,.18);color:var(--play-muted,#475569);border:1px solid rgba(148,163,184,.35)',
        ];
        $dotColor = ['green' => '#10b981', 'yellow' => '#f59e0b', 'gray' => '#94a3b8'];
        $clr = (string)($statusInfo['color'] ?? 'gray');
        $modalId = 'bpHelpBox_' . preg_replace('/[^a-z0-9]/i', '', $tabMode);
        ?>
        <div class="bp-card" style="padding:7px 13px;margin-bottom:10px">
          <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;font-size:12px">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
              <span class="bp-pill" style="<?= $badgeStyle[$clr] ?? $badgeStyle['gray']; ?>;gap:5px;padding:3px 9px;font-size:11px">
                <i style="display:inline-block;width:7px;height:7px;border-radius:50%;background:<?= $dotColor[$clr] ?? '#94a3b8'; ?>"></i>
                <?= bosp_h($statusInfo['label'] ?? 'Status'); ?>
              </span>
              <?php if (!empty($statusInfo['note'])): ?>
                <span style="color:var(--play-muted,#475569)"><?= bosp_h($statusInfo['note']); ?></span>
              <?php endif; ?>
            </div>
            <div style="display:flex;align-items:center;gap:6px">
              <span style="font-size:11px;color:var(--play-muted,#64748b);font-weight:600">1. Lengkapi → 2. Cek → 3. 1-PDF</span>
              <button type="button" class="bp-btn muted sm" style="height:26px;min-width:28px;padding:0 8px" title="Cara Pakai" onclick="var b=document.getElementById('<?= bosp_h($modalId); ?>');if(b){b.style.display=b.style.display==='none'?'block':'none';}">?</button>
            </div>
          </div>
          <div id="<?= bosp_h($modalId); ?>" style="display:none;margin-top:8px;padding:8px 12px;border-radius:10px;background:rgba(37,99,235,.07);border:1px solid rgba(37,99,235,.22);font-size:12px">
            <strong style="display:block;margin-bottom:3px">Panduan Singkat Operator:</strong>
            <ol style="margin:0 0 0 18px;padding:0;line-height:1.45">
              <?php foreach ($helpPoints as $hp): ?>
                <li><?= $hp; ?></li>
              <?php endforeach; ?>
            </ol>
          </div>
        </div>
        <?php
    }
}


if (!function_exists('bosp_pendukung_copy_local_image')) {
    /**
     * Salin dan kompres ulang gambar lokal (mis. dari galeri Jurnal Ekskul) ke folder uploads BOSP
     * agar lampiran SPJ tetap mandiri jika foto sumber dihapus/diubah.
     */
    function bosp_pendukung_copy_local_image(string $srcRelPath, int $school_id, string $sub = 'lampiran/foto', string $prefix = 'jurnal'): array
    {
        $appRoot = realpath(dirname(__DIR__, 3));
        $relClean = ltrim(str_replace('\\', '/', trim($srcRelPath)), '/');
        if (!$appRoot || $relClean === '') {
            return ['ok' => false, 'rel_path' => '', 'error' => 'Path file sumber kosong.'];
        }
        $srcAbs = realpath($appRoot . '/' . $relClean);
        if (!$srcAbs || strpos($srcAbs, $appRoot) !== 0 || !is_file($srcAbs)) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'File foto sumber tidak ditemukan.'];
        }
        $mime = '';
        if (class_exists('finfo')) {
            $fi = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string)$fi->file($srcAbs);
        }
        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/pjpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        if (!isset($mimeMap[$mime])) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'File sumber bukan gambar JPG/PNG/WEBP.'];
        }

        $dirs = bosp_pendukung_ensure_upload_dir($school_id, $sub);
        $pfx = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'img';
        $fileName = $pfx . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $mimeMap[$mime];
        $destPath = $dirs['abs'] . '/' . $fileName;

        $mediaHelper = dirname(__DIR__, 3) . '/config/media_helper.php';
        if (is_file($mediaHelper) && !function_exists('app_compress_save_image')) {
            require_once $mediaHelper;
        }
        $saved = function_exists('app_compress_save_image')
            ? app_compress_save_image($srcAbs, $destPath, 1100, 75)
            : @copy($srcAbs, $destPath);

        if (!$saved || !is_file($destPath)) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'Gagal menyalin gambar ke folder lampiran.'];
        }
        return [
            'ok'       => true,
            'rel_path' => $dirs['rel'] . '/' . $fileName,
            'error'    => '',
        ];
    }
}

if (!function_exists('bosp_pendukung_calc_upah')) {
    function bosp_pendukung_calc_upah(float $hari, int $upahHarian): int
    {
        return max(0, (int)round(max(0.0, $hari) * max(0, $upahHarian)));
    }
}

if (!function_exists('bosp_pendukung_calc_lama_sppd')) {
    /**
     * Hitung lama perjalanan dinas secara inklusif (minimal 1 hari).
     */
    function bosp_pendukung_calc_lama_sppd(?string $tglBerangkat, ?string $tglKembali): int
    {
        $b = trim((string)($tglBerangkat ?? ''));
        $k = trim((string)($tglKembali ?? ''));
        if ($b === '' || $k === '') {
            return 1;
        }
        $tb = strtotime($b);
        $tk = strtotime($k);
        if ($tb === false || $tk === false || $tk < $tb) {
            return 1;
        }
        return max(1, (int)floor(($tk - $tb) / 86400) + 1);
    }
}

if (!function_exists('bosp_pendukung_next_lampiran_nomor')) {
    function bosp_pendukung_next_lampiran_nomor(mysqli $db, int $school_id, array $kop, int $tahun, string $jenis): string
    {
        $sch = bosp_school_where('', $school_id);
        $npsn = preg_replace('/[^A-Za-z0-9]/', '', (string)($kop['npsn_nomor'] ?? '20201005'));
        $kodeUnit = ($school_id <= 1 || $npsn === '20201005') ? 'SDNCBR01' : $npsn;
        $maxSeq = 0;
        try {
            $jEsc = mysqli_real_escape_string($db, $jenis);
            $q = @mysqli_query($db, "SELECT nomor_dok FROM bosp_lampiran_kegiatan WHERE $sch AND tahun = " . (int)$tahun . " AND jenis = '$jEsc'");
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    if (preg_match('~(?:^|/)(\d{1,4})(?:/|$)~', (string)($r['nomor_dok'] ?? ''), $m)) {
                        $n = (int)$m[1];
                        if ($n > $maxSeq && $n < 1900) {
                            $maxSeq = $n;
                        }
                    }
                }
            }
        } catch (Throwable $ignored) {}
        $seq = $maxSeq + 1;
        if ($jenis === 'rapat') {
            return sprintf('400.3.5.5/%03d/%s-UND/%d', $seq, $kodeUnit, $tahun);
        }
        if ($jenis === 'sppd') {
            return sprintf('800.1.11.1/%03d/%s-ST/%d', $seq, $kodeUnit, $tahun);
        }
        return sprintf('%03d/%s/%d', $seq, $kodeUnit, $tahun);
    }
}

if (!function_exists('bosp_pendukung_load_ekskul_fotos')) {
    function bosp_pendukung_load_ekskul_fotos(mysqli $db, int $school_id, int $tahun, int $bulan): array
    {
        $out = [];
        try {
            $hasSchF = false;
            $cf = @mysqli_query($db, "SHOW COLUMNS FROM ekskul_foto LIKE 'school_id'");
            if ($cf && mysqli_num_rows($cf) > 0) {
                $hasSchF = true;
            }
            $whereSch = $hasSchF ? bosp_school_where('f', $school_id) : '1=1';
            $bCond = $bulan > 0 ? (" AND MONTH(k.tanggal) = " . (int)$bulan) : '';
            $sql = "SELECT f.id_foto, f.id_kegiatan, f.nama_file, f.keterangan, k.tanggal, k.judul, e.tempat, e.nama_ekskul
                    FROM ekskul_foto f
                    JOIN ekskul_kegiatan k ON k.id_kegiatan = f.id_kegiatan
                    LEFT JOIN ekstrakurikuler e ON e.id_ekskul = k.id_ekskul
                    WHERE $whereSch AND YEAR(k.tanggal) = " . (int)$tahun . " $bCond
                    ORDER BY k.tanggal DESC, f.id_foto DESC
                    LIMIT 80";
            $q = @mysqli_query($db, $sql);
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $out[] = $r;
                }
            }
        } catch (Throwable $ignored) {}
        return $out;
    }
}

if (!function_exists('bosp_pendukung_belanja_proof_status')) {
    /**
     * Evaluasi apakah setiap transaksi belanja SPJ di periode aktif sudah punya lampiran/foto/struk.
     */
    function bosp_pendukung_belanja_proof_status(mysqli $db, int $school_id, int $tahun, int $bulan, string $sumber): array
    {
        $sch = bosp_school_where('', $school_id);
        $bFilter = $bulan > 0 ? (" AND MONTH(tanggal) = " . (int)$bulan) : '';
        $sCond = function_exists('bosp_sumber_sql_clause') ? bosp_sumber_sql_clause($db, 'tahap', $sumber) : '';
        $sFilter = $sCond !== '' ? (" AND " . $sCond) : '';

        $trxRows = [];
        $trxIds = [];
        try {
            $qt = @mysqli_query(
                $db,
                "SELECT id_trx, no_bukti, tanggal, tahap, uraian, penerima_nama, nominal_bruto, kode_rekening
                 FROM bosp_transaksi
                 WHERE $sch AND tahun = " . (int)$tahun . " AND jenis = 'belanja' $bFilter $sFilter
                 ORDER BY tanggal DESC, id_trx DESC"
            );
            if ($qt) {
                while ($r = mysqli_fetch_assoc($qt)) {
                    $tid = (int)$r['id_trx'];
                    $trxRows[$tid] = $r;
                    $trxIds[] = $tid;
                }
            }
        } catch (Throwable $ignored) {}

        $attachedMap = [];
        if ($trxIds) {
            try {
                $idList = implode(',', $trxIds);
                $ql = @mysqli_query(
                    $db,
                    "SELECT k.id_lampiran, k.id_trx, k.jenis, k.judul, COUNT(f.id_file) AS jml_file
                     FROM bosp_lampiran_kegiatan k
                     LEFT JOIN bosp_lampiran_file f ON f.id_lampiran = k.id_lampiran
                     WHERE " . bosp_school_where('k', $school_id) . " AND k.id_trx IN ($idList)
                     GROUP BY k.id_lampiran"
                );
                if ($ql) {
                    while ($rl = mysqli_fetch_assoc($ql)) {
                        $tid = (int)$rl['id_trx'];
                        $jns = (string)$rl['jenis'];
                        $hasEvidence = in_array($jns, ['rapat', 'sppd'], true) || (int)$rl['jml_file'] > 0;
                        if (!isset($attachedMap[$tid])) {
                            $attachedMap[$tid] = ['count' => 0, 'types' => [], 'has_evidence' => false];
                        }
                        $attachedMap[$tid]['count']++;
                        $attachedMap[$tid]['types'][$jns] = true;
                        if ($hasEvidence) {
                            $attachedMap[$tid]['has_evidence'] = true;
                        }
                    }
                }
            } catch (Throwable $ignored) {}
        }

        $outRows = [];
        $unproved = 0;
        foreach ($trxRows as $tid => $tr) {
            $att = $attachedMap[$tid] ?? ['count' => 0, 'types' => [], 'has_evidence' => false];
            $hasProof = (bool)$att['has_evidence'];
            if (!$hasProof) {
                $unproved++;
            }
            $suggestSub = 'foto';
            $lowUr = mb_strtolower((string)$tr['uraian'] . ' ' . (string)$tr['kode_rekening']);
            if (preg_match('/(rapat|makan|minum|snack|konsumsi|nasi)/', $lowUr)) {
                $suggestSub = 'rapat';
            } elseif (preg_match('/(pemeliharaan|cat\b|perbaikan|tukang|renovasi|5\.1\.02\.03)/', $lowUr)) {
                $suggestSub = 'pemeliharaan';
            } elseif (preg_match('/(perjalanan dinas|sppd|transport|5\.1\.02\.04)/', $lowUr)) {
                $suggestSub = 'sppd';
            } elseif (preg_match('/(listrik|internet|air|pulsa|token|fotokopi|tunai|warung)/', $lowUr)) {
                $suggestSub = 'struk';
            }
            $tr['has_proof'] = $hasProof;
            $tr['lampiran_count'] = (int)$att['count'];
            $tr['lampiran_types'] = array_keys($att['types']);
            $tr['suggest_sub'] = $suggestSub;
            $outRows[] = $tr;
        }

        return [
            'rows'           => $outRows,
            'unproved_count' => $unproved,
            'proved_count'   => count($outRows) - $unproved,
        ];
    }
}


if (!function_exists('bosp_pendukung_sanitize_html')) {
    /**
     * Sanitasi HTML untuk halaman Teks Bebas dan Edit Cepat (override_json) agar aman dari XSS.
     */
    function bosp_pendukung_sanitize_html(?string $html): string
    {
        $raw = (string)($html ?? '');
        if (trim($raw) === '') {
            return '';
        }

        $allowedTags = [
            'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'del',
            'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5',
            'blockquote', 'pre', 'code', 'hr', 'article', 'header',
            'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
            'div', 'span', 'small', 'sub', 'sup', 'img',
        ];
        $allowedMap = array_flip($allowedTags);
        $allowedAttrs = ['class', 'style', 'colspan', 'rowspan', 'border', 'cellpadding', 'cellspacing', 'align', 'width', 'height', 'alt', 'title', 'src'];
        $attrMap = array_flip($allowedAttrs);

        if (class_exists('DOMDocument')) {
            $dom = new DOMDocument('1.0', 'UTF-8');
            $prevErr = libxml_use_internal_errors(true);
            $wrapped = '<!doctype html><html><head><meta charset="utf-8"></head><body><div id="__bosp_san_root">' . $raw . '</div></body></html>';
            @$dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            libxml_clear_errors();
            libxml_use_internal_errors($prevErr);

            $root = $dom->getElementById('__bosp_san_root');
            if ($root) {
                $stripDangerous = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'link', 'meta', 'form', 'input', 'button', 'textarea', 'select', 'base'];
                foreach ($stripDangerous as $dTag) {
                    $nodes = $root->getElementsByTagName($dTag);
                    while ($nodes->length > 0) {
                        $n = $nodes->item(0);
                        if ($n && $n->parentNode) {
                            $n->parentNode->removeChild($n);
                        } else {
                            break;
                        }
                    }
                }

                $walk = static function (DOMNode $node) use (&$walk, $allowedMap, $attrMap): void {
                    $children = [];
                    foreach ($node->childNodes as $ch) {
                        $children[] = $ch;
                    }
                    foreach ($children as $ch) {
                        if ($ch->nodeType === XML_ELEMENT_NODE && $ch instanceof DOMElement) {
                            $tag = strtolower($ch->tagName);
                            $walk($ch);
                            if (!isset($allowedMap[$tag])) {
                                $frag = $ch->ownerDocument->createDocumentFragment();
                                while ($ch->firstChild) {
                                    $frag->appendChild($ch->firstChild);
                                }
                                if ($ch->parentNode) {
                                    $ch->parentNode->replaceChild($frag, $ch);
                                }
                                continue;
                            }
                            $toRemove = [];
                            foreach ($ch->attributes as $attr) {
                                $aname = strtolower($attr->name);
                                $aval = (string)$attr->value;
                                if (strpos($aname, 'on') === 0 || !isset($attrMap[$aname])) {
                                    $toRemove[] = $attr->name;
                                    continue;
                                }
                                if ($aname === 'src') {
                                    $trimSrc = ltrim($aval);
                                    if ($tag !== 'img' || preg_match('/^\s*(?:javascript|vbscript|data):/i', $trimSrc)) {
                                        $toRemove[] = $attr->name;
                                        continue;
                                    }
                                    if (!preg_match('~^(?:/absensi_sd/|modules/bosp/|uploads/)~i', $trimSrc)) {
                                        $toRemove[] = $attr->name;
                                    }
                                } elseif ($aname === 'style') {
                                    if (preg_match('/(?:expression\s*\(|javascript:|vbscript:|url\s*\(|-moz-binding|behavior\s*:)/i', $aval)) {
                                        $toRemove[] = $attr->name;
                                    }
                                }
                            }
                            foreach ($toRemove as $rn) {
                                $ch->removeAttribute($rn);
                            }
                        } elseif ($ch->nodeType === XML_COMMENT_NODE && $ch->parentNode) {
                            $ch->parentNode->removeChild($ch);
                        }
                    }
                };
                $walk($root);

                $out = '';
                foreach ($root->childNodes as $ch) {
                    $out .= $dom->saveHTML($ch);
                }
                return trim($out);
            }
        }

        // Fallback sederhana jika ekstensi DOM tidak tersedia
        $clean = preg_replace('/<(script|style|iframe|object|embed|svg)\b[^>]*>.*?<\/\1>/is', '', $raw) ?? '';
        $clean = strip_tags($clean, '<p><br><b><strong><i><em><u><s><ul><ol><li><h1><h2><h3><h4><h5><blockquote><pre><code><hr><table><thead><tbody><tfoot><tr><th><td><div><span><small><sub><sup><img>');
        $clean = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? '';
        $clean = preg_replace('/(?:javascript|vbscript):/i', '', $clean) ?? '';
        return trim($clean);
    }
}

if (!function_exists('bosp_pendukung_ini_bytes')) {
    function bosp_pendukung_ini_bytes(string $val): int
    {
        $s = trim($val);
        if ($s === '') return 8 * 1024 * 1024;
        $unit = strtolower(substr($s, -1));
        $num = (float)$s;
        if ($unit === 'g') return (int)($num * 1024 * 1024 * 1024);
        if ($unit === 'm') return (int)($num * 1024 * 1024);
        if ($unit === 'k') return (int)($num * 1024);
        return max(1024 * 1024, (int)$num);
    }
}

if (!function_exists('bosp_pendukung_upload_limit_info')) {
    function bosp_pendukung_upload_limit_info(): array
    {
        $upB = bosp_pendukung_ini_bytes((string)@ini_get('upload_max_filesize'));
        $poB = bosp_pendukung_ini_bytes((string)@ini_get('post_max_size'));
        $capB = min(16 * 1024 * 1024, $upB, $poB);
        $mb = max(1, round($capB / (1024 * 1024), 1));
        $mbStr = (abs($mb - round($mb)) < 0.05) ? (string)(int)round($mb) : number_format($mb, 1, ',', '.');
        return [
            'max_bytes'     => $capB,
            'max_mb_label'  => $mbStr . ' MB',
            'server_up_mb'  => round($upB / (1024 * 1024), 1),
            'server_post_mb'=> round($poB / (1024 * 1024), 1),
        ];
    }
}

if (!function_exists('bosp_pendukung_save_bundle_pdf')) {
    /**
     * Validasi & simpan PDF sisipan (ekstensi, MIME, ukuran, dan magic header %PDF-).
     */
    function bosp_pendukung_save_bundle_pdf(array $file, int $school_id, string $prefix = 'sisipan'): array
    {
        if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'File PDF belum dipilih atau gagal diunggah.'];
        }
        $limit = bosp_pendukung_upload_limit_info();
        if ((int)($file['size'] ?? 0) > $limit['max_bytes']) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'Ukuran PDF melebihi batas (' . $limit['max_mb_label'] . ').'];
        }
        $origName = (string)($file['name'] ?? '');
        $extOrigin = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($extOrigin !== 'pdf') {
            return ['ok' => false, 'rel_path' => '', 'error' => 'Hanya file berekstensi .pdf yang diperbolehkan.'];
        }
        $mime = '';
        if (class_exists('finfo')) {
            $fi = new finfo(FILEINFO_MIME_TYPE);
            $mime = strtolower((string)$fi->file((string)$file['tmp_name']));
        }
        $allowedPdfMime = ['application/pdf', 'application/x-pdf', 'application/acrobat', 'applications/vnd.pdf', 'text/pdf'];
        if ($mime !== '' && !in_array($mime, $allowedPdfMime, true)) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'Isi file bukan dokumen PDF yang valid (' . $mime . ').'];
        }
        $fh = @fopen((string)$file['tmp_name'], 'rb');
        $head = $fh ? (string)@fread($fh, 1024) : '';
        if ($fh) {
            @fclose($fh);
        }
        if (strpos($head, '%PDF-') === false) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'Header file PDF tidak valid (tidak ditemukan penanda %PDF-).'];
        }

        $dirs = bosp_pendukung_ensure_upload_dir($school_id, 'bundel/pdf');
        $pfx = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'pdf';
        $fileName = $pfx . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.pdf';
        $destPath = $dirs['abs'] . '/' . $fileName;

        $moved = is_uploaded_file((string)$file['tmp_name'])
            ? @move_uploaded_file((string)$file['tmp_name'], $destPath)
            : @copy((string)$file['tmp_name'], $destPath);
        if (!$moved || !is_file($destPath)) {
            return ['ok' => false, 'rel_path' => '', 'error' => 'Gagal menyimpan file PDF ke server.'];
        }
        return [
            'ok'       => true,
            'rel_path' => $dirs['rel'] . '/' . $fileName,
            'error'    => '',
        ];
    }
}

if (!function_exists('bosp_pendukung_seed_hari_libur')) {
    function bosp_pendukung_seed_hari_libur(mysqli $db, int $school_id, int $tahun): void
    {
        $sch = bosp_school_where('', $school_id);
        $cnt = 0;
        try {
            $qc = @mysqli_query($db, "SELECT COUNT(*) AS jml FROM bosp_hari_libur WHERE $sch AND tahun = " . (int)$tahun);
            if ($qc && ($rc = mysqli_fetch_assoc($qc))) {
                $cnt = (int)($rc['jml'] ?? 0);
            }
            if ($cnt > 0) {
                return;
            }
            $fixed = [
                [sprintf('%04d-01-01', $tahun), 'Tahun Baru Masehi'],
                [sprintf('%04d-05-01', $tahun), 'Hari Buruh Internasional'],
                [sprintf('%04d-06-01', $tahun), 'Hari Lahir Pancasila'],
                [sprintf('%04d-08-17', $tahun), 'Hari Kemerdekaan Republik Indonesia'],
                [sprintf('%04d-12-25', $tahun), 'Hari Raya Natal'],
            ];
            $st = mysqli_prepare($db, "INSERT IGNORE INTO bosp_hari_libur (school_id, tahun, tanggal, keterangan) VALUES (?, ?, ?, ?)");
            if ($st) {
                foreach ($fixed as $fx) {
                    mysqli_stmt_bind_param($st, 'iiss', $school_id, $tahun, $fx[0], $fx[1]);
                    @mysqli_stmt_execute($st);
                }
                mysqli_stmt_close($st);
            }
        } catch (Throwable $ignored) {}
    }
}

if (!function_exists('bosp_pendukung_load_hari_libur')) {
    function bosp_pendukung_load_hari_libur(mysqli $db, int $school_id, int $tahun): array
    {
        bosp_pendukung_seed_hari_libur($db, $school_id, $tahun);
        $sch = bosp_school_where('', $school_id);
        $rows = [];
        try {
            $q = @mysqli_query($db, "SELECT * FROM bosp_hari_libur WHERE $sch AND tahun = " . (int)$tahun . " ORDER BY tanggal ASC, id_libur ASC");
            if ($q) {
                while ($r = mysqli_fetch_assoc($q)) {
                    $rows[] = $r;
                }
            }
        } catch (Throwable $ignored) {}
        return $rows;
    }
}

if (!function_exists('bosp_pendukung_check_tanggal_libur')) {
    /**
     * Cek apakah tanggal jatuh pada hari Minggu atau daftar tanggal merah.
     */
    function bosp_pendukung_check_tanggal_libur(string $tgl, array $holidayMap): ?string
    {
        $ts = strtotime($tgl);
        if ($ts === false) {
            return null;
        }
        $ymd = date('Y-m-d', $ts);
        if (isset($holidayMap[$ymd])) {
            return 'Hari Libur Nasional: ' . $holidayMap[$ymd];
        }
        if ((int)date('w', $ts) === 0) {
            return 'Hari Minggu';
        }
        return null;
    }
}

if (!function_exists('bosp_pendukung_radar_warnings')) {
    /**
     * Radar Anti-Salah: pemeriksaan otomatis 5 potensi masalah SPJ periode aktif beserta link aksi cepat.
     */
    function bosp_pendukung_radar_warnings(mysqli $db, int $school_id, int $tahun, int $bulan, string $sumber): array
    {
        $sch = bosp_school_where('', $school_id);
        $warnings = [];
        $sumberQs = $sumber !== 'Semua' ? ('&sumber=' . urlencode($sumber)) : '';
        $basePrefix = "?tahun={$tahun}&bulan={$bulan}{$sumberQs}";

        $liburRows = bosp_pendukung_load_hari_libur($db, $school_id, $tahun);
        $holidayMap = [];
        foreach ($liburRows as $lr) {
            $holidayMap[(string)$lr['tanggal']] = (string)$lr['keterangan'];
        }

        $bTrxCond = $bulan > 0 ? (" AND MONTH(tanggal) = " . (int)$bulan) : '';
        $bBlnCond = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
        $sCondTrx = function_exists('bosp_sumber_sql_clause') ? bosp_sumber_sql_clause($db, 'tahap', $sumber) : '';
        $sSqlTrx  = $sCondTrx !== '' ? (" AND " . $sCondTrx) : '';
        $sCondSrc = function_exists('bosp_sumber_sql_clause') ? bosp_sumber_sql_clause($db, 'sumber_dana', $sumber) : '';
        $sSqlSrc  = $sCondSrc !== '' ? (" AND " . $sCondSrc) : '';

        try {
            // 1a. Tanggal merah / Minggu pada bosp_transaksi
            $qt = @mysqli_query($db, "SELECT id_trx, no_bukti, tanggal, uraian FROM bosp_transaksi WHERE $sch AND tahun = " . (int)$tahun . " $bTrxCond $sSqlTrx ORDER BY tanggal ASC");
            if ($qt) {
                while ($r = mysqli_fetch_assoc($qt)) {
                    $ketLib = bosp_pendukung_check_tanggal_libur((string)$r['tanggal'], $holidayMap);
                    if ($ketLib !== null) {
                        $warnings[] = [
                            'kode'   => 'hari_libur',
                            'level'  => 'warning',
                            'judul'  => "Tanggal {$r['no_bukti']} jatuh pada {$ketLib}",
                            'detail' => bosp_tgl_indo((string)$r['tanggal']) . ' — ' . mb_substr((string)$r['uraian'], 0, 75),
                            'aksi'   => 'Ubah Tanggal SPJ',
                            'url'    => $basePrefix . "&tab=spj&edit_trx=" . (int)$r['id_trx'],
                        ];
                    }
                }
            }
            // 1b. Tanggal merah / Minggu pada bosp_honor_bayar
            $qh = @mysqli_query($db, "SELECT id_honor, no_daftar, tanggal_bayar, nama_pembina FROM bosp_honor_bayar WHERE $sch AND tahun = " . (int)$tahun . " $bBlnCond $sSqlSrc");
            if ($qh) {
                while ($r = mysqli_fetch_assoc($qh)) {
                    $ketLib = bosp_pendukung_check_tanggal_libur((string)$r['tanggal_bayar'], $holidayMap);
                    if ($ketLib !== null) {
                        $warnings[] = [
                            'kode'   => 'hari_libur',
                            'level'  => 'warning',
                            'judul'  => "Tanggal bayar Honor ({$r['nama_pembina']}) jatuh pada {$ketLib}",
                            'detail' => bosp_tgl_indo((string)$r['tanggal_bayar']) . " · No. {$r['no_daftar']}",
                            'aksi'   => 'Buka Honor Ekskul',
                            'url'    => $basePrefix . "&tab=honor",
                        ];
                    }
                }
            }
            // 1c. Tanggal merah / Minggu pada bosp_lampiran_kegiatan
            $ql = @mysqli_query($db, "SELECT id_lampiran, jenis, tanggal, judul FROM bosp_lampiran_kegiatan WHERE $sch AND tahun = " . (int)$tahun . " $bBlnCond $sSqlSrc");
            if ($ql) {
                while ($r = mysqli_fetch_assoc($ql)) {
                    $ketLib = bosp_pendukung_check_tanggal_libur((string)$r['tanggal'], $holidayMap);
                    if ($ketLib !== null) {
                        $warnings[] = [
                            'kode'   => 'hari_libur',
                            'level'  => 'warning',
                            'judul'  => "Tanggal lampiran \"{$r['judul']}\" jatuh pada {$ketLib}",
                            'detail' => bosp_tgl_indo((string)$r['tanggal']) . " (Menu {$r['jenis']})",
                            'aksi'   => 'Ubah Tanggal',
                            'url'    => $basePrefix . "&tab=lampiran&sub=" . urlencode((string)$r['jenis']) . "&edit_lmp=" . (int)$r['id_lampiran'] . "#secFormLampiran",
                        ];
                    }
                }
            }
        } catch (Throwable $ignored) {}

        // 2. Belanja SPJ belum ada bukti lampiran
        $proofInfo = bosp_pendukung_belanja_proof_status($db, $school_id, $tahun, $bulan, $sumber);
        foreach ($proofInfo['rows'] as $pr) {
            if (empty($pr['has_proof'])) {
                $sug = (string)$pr['suggest_sub'];
                $btnLbl = $sug === 'struk' ? '+ Tempel Struk' : ($sug === 'rapat' ? '+ Paket Rapat' : ($sug === 'pemeliharaan' ? '+ Foto 0-50-100%' : ($sug === 'sppd' ? '+ Surat Tugas/SPPD' : '+ Upload Foto')));
                $warnings[] = [
                    'kode'   => 'belum_bukti',
                    'level'  => 'warning',
                    'judul'  => "Belanja {$pr['no_bukti']} belum memiliki lampiran foto/bukti",
                    'detail' => mb_substr((string)$pr['uraian'], 0, 80) . ' (' . bosp_rupiah($pr['nominal_bruto']) . ')',
                    'aksi'   => $btnLbl,
                    'url'    => $basePrefix . "&tab=lampiran&sub=" . urlencode($sug) . "&from_trx=" . (int)$pr['id_trx'] . "#secFormLampiran",
                ];
            }
        }

        // 3. Saldo BKU Negatif
        if (function_exists('bosp_bku_summary')) {
            $sum = bosp_bku_summary($db, $school_id, $tahun, $bulan > 0 ? $bulan : 12, $sumber);
            if ((int)($sum['saldo_buku'] ?? 0) < 0) {
                $warnings[] = [
                    'kode'   => 'saldo_negatif',
                    'level'  => 'warning',
                    'judul'  => 'Saldo Kas / Bank (BKU) periode ini minus (' . bosp_rupiah($sum['saldo_buku']) . ')',
                    'detail' => 'Pastikan transaksi Dana Diterima (Penerimaan BOSP) sudah dicatat di BKU sebelum belanja.',
                    'aksi'   => 'Buka BKU',
                    'url'    => $basePrefix . '&tab=bku',
                ];
            }
        }

        // 4. Transaksi belanja ber-items_json yang sama sekali belum ditarik ke Stok BHP maupun Aset KIB
        try {
            $pulledTrx = [];
            $qm = @mysqli_query($db, "SELECT DISTINCT id_trx FROM bosp_stok_mutasi WHERE $sch AND id_trx IS NOT NULL");
            if ($qm) while ($rm = mysqli_fetch_assoc($qm)) $pulledTrx[(int)$rm['id_trx']] = true;
            $qa = @mysqli_query($db, "SELECT DISTINCT id_trx FROM bosp_aset_inventaris WHERE $sch AND id_trx IS NOT NULL");
            if ($qa) while ($ra = mysqli_fetch_assoc($qa)) $pulledTrx[(int)$ra['id_trx']] = true;

            $qtItems = @mysqli_query($db, "SELECT id_trx, no_bukti, tanggal, uraian, items_json, nominal_bruto, kode_rekening FROM bosp_transaksi WHERE $sch AND tahun = " . (int)$tahun . " AND jenis='belanja' $bTrxCond $sSqlTrx");
            if ($qtItems) {
                while ($rt = mysqli_fetch_assoc($qtItems)) {
                    $tid = (int)$rt['id_trx'];
                    if (isset($pulledTrx[$tid])) continue;
                    $its = bosp_stok_items_from_trx($rt);
                    if (!$its) continue;
                    // Cek apakah ada minimal 1 item non-konsumsi/non-jasa (ATK, cetak, kebersihan, dll.)
                    $warnings[] = [
                        'kode'   => 'belum_stok',
                        'level'  => 'warning',
                        'judul'  => "Rincian barang {$rt['no_bukti']} belum masuk ke Stok / Inventaris",
                        'detail' => count($its) . ' rincian item (' . mb_substr((string)$rt['uraian'], 0, 75) . ')',
                        'aksi'   => 'Tarik ke Stok',
                        'url'    => $basePrefix . '&tab=stok&sub=bhp',
                    ];
                }
            }
        } catch (Throwable $ignored) {}

        // 5. Pemeliharaan belum lengkap foto 0%-50%-100% atau KTP tukang kosong
        try {
            $qp = @mysqli_query($db, "SELECT id_lampiran, judul, tanggal FROM bosp_lampiran_kegiatan WHERE $sch AND jenis='pemeliharaan' AND tahun = " . (int)$tahun . " $bBlnCond $sSqlSrc");
            if ($qp) {
                while ($rp = mysqli_fetch_assoc($qp)) {
                    $lid = (int)$rp['id_lampiran'];
                    $slots = [];
                    $qf = @mysqli_query($db, "SELECT slot_label FROM bosp_lampiran_file WHERE id_lampiran=$lid AND $sch");
                    if ($qf) while ($rf = mysqli_fetch_assoc($qf)) $slots[(string)$rf['slot_label']] = true;
                    $miss = [];
                    if (empty($slots['sebelum_0'])) $miss[] = '0% Sebelum';
                    if (empty($slots['proses_50'])) $miss[] = '50% Proses';
                    if (empty($slots['selesai_100'])) $miss[] = '100% Selesai';

                    $noKtpTukang = 0;
                    $qtk = @mysqli_query($db, "SELECT ktp_file_path FROM bosp_lampiran_personel WHERE id_lampiran=$lid AND $sch AND peran='tukang'");
                    if ($qtk) {
                        while ($rtk = mysqli_fetch_assoc($qtk)) {
                            if (empty($rtk['ktp_file_path'])) $noKtpTukang++;
                        }
                    }
                    if ($miss || $noKtpTukang > 0) {
                        $notes = [];
                        if ($miss) $notes[] = 'Belum ada foto: ' . implode(', ', $miss);
                        if ($noKtpTukang > 0) $notes[] = "{$noKtpTukang} tukang belum upload foto KTP";
                        $warnings[] = [
                            'kode'   => 'pemeliharaan_kurang',
                            'level'  => 'warning',
                            'judul'  => "Pemeliharaan \"{$rp['judul']}\" belum lengkap",
                            'detail' => implode(' · ', $notes),
                            'aksi'   => 'Lengkapi Pemeliharaan',
                            'url'    => $basePrefix . "&tab=lampiran&sub=pemeliharaan&edit_lmp={$lid}#secFormLampiran",
                        ];
                    }
                }
            }
        } catch (Throwable $ignored) {}

        return $warnings;
    }
}

if (!function_exists('bosp_pendukung_bundle_candidates')) {
    /**
     * Daftar dokumen tersedia pada periode aktif untuk Mode Cepat & tombol "Ambil Semua dari Periode Ini".
     */
    function bosp_pendukung_bundle_candidates(mysqli $db, int $school_id, int $tahun, int $bulan, string $sumber): array
    {
        $sch = bosp_school_where('', $school_id);
        $perLbl = ($bulan > 0 ? (bosp_bulan_nama($bulan) . ' ') : '') . 'TA ' . $tahun;
        $srcLbl = $sumber !== 'Semua' ? (' · ' . bosp_sumber_short_label($sumber)) : '';
        $bTrxCond = $bulan > 0 ? (" AND MONTH(tanggal) = " . (int)$bulan) : '';
        $bBlnCond = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
        $sCondTrx = function_exists('bosp_sumber_sql_clause') ? bosp_sumber_sql_clause($db, 'tahap', $sumber) : '';
        $sSqlTrx  = $sCondTrx !== '' ? (" AND " . $sCondTrx) : '';
        $sCondSrc = function_exists('bosp_sumber_sql_clause') ? bosp_sumber_sql_clause($db, 'sumber_dana', $sumber) : '';
        $sSqlSrc  = $sCondSrc !== '' ? (" AND " . $sCondSrc) : '';

        $cands = [
            ['tipe_item' => 'cover', 'ref_id' => 0, 'ref_meta' => '', 'judul' => "Cover Bundel SPJ ({$perLbl}{$srcLbl})", 'ikon' => '📕', 'grup' => 'Pembuka'],
            ['tipe_item' => 'daftar_isi', 'ref_id' => 0, 'ref_meta' => '', 'judul' => 'Daftar Isi Bundel Otomatis', 'ikon' => '📑', 'grup' => 'Pembuka'],
        ];

        // Laporan Keuangan BKU, K7C, SPTJM (cetak.php?doc=bundel_laporan atau bku)
        $hasTrxAny = false;
        $spjIds = [];
        try {
            $qt = @mysqli_query($db, "SELECT id_trx, jenis, no_bukti FROM bosp_transaksi WHERE $sch AND tahun = " . (int)$tahun . " $bTrxCond $sSqlTrx ORDER BY tanggal ASC, id_trx ASC");
            if ($qt) {
                while ($r = mysqli_fetch_assoc($qt)) {
                    $hasTrxAny = true;
                    if (($r['jenis'] ?? '') === 'belanja') {
                        $spjIds[] = (int)$r['id_trx'];
                    }
                }
            }
        } catch (Throwable $ignored) {}

        if ($hasTrxAny) {
            $cands[] = ['tipe_item' => 'bku_only', 'ref_id' => 0, 'ref_meta' => '', 'judul' => "Buku Kas Umum (BKU) & Buku Pajak ({$perLbl})", 'ikon' => '📒', 'grup' => 'Keuangan'];
            $cands[] = ['tipe_item' => 'kas_k7c', 'ref_id' => 0, 'ref_meta' => '', 'judul' => "Berita Acara Penutupan Kas (K7C) ({$perLbl})", 'ikon' => '🏛️', 'grup' => 'Keuangan'];
            $cands[] = ['tipe_item' => 'sptjm', 'ref_id' => 0, 'ref_meta' => '', 'judul' => "SPTJM Realisasi Dana BOSP ({$perLbl})", 'ikon' => '📜', 'grup' => 'Keuangan'];
        }

        // Standing Instruction (SI)
        try {
            $bSiCond = $bulan > 0 ? (" AND MONTH(tanggal_surat) = " . (int)$bulan) : '';
            $sCondSi = function_exists('bosp_si_sumber_sql_clause') ? bosp_si_sumber_sql_clause($db, 'sumber_dana', $sumber) : '';
            $sSqlSi  = $sCondSi !== '' ? (" AND " . $sCondSi) : '';
            $qsi = @mysqli_query($db, "SELECT id_si, nomor_surat, tanggal_surat, total_nominal FROM bosp_si WHERE $sch AND tahun = " . (int)$tahun . " $bSiCond $sSqlSi ORDER BY tanggal_surat ASC, id_si ASC");
            if ($qsi) {
                while ($rsi = mysqli_fetch_assoc($qsi)) {
                    $cands[] = [
                        'tipe_item' => 'si',
                        'ref_id'    => (int)$rsi['id_si'],
                        'ref_meta'  => '',
                        'judul'     => "Standing Instruction ({$rsi['nomor_surat']} · " . bosp_rupiah($rsi['total_nominal']) . ')',
                        'ikon'      => '💸',
                        'grup'      => 'Keuangan',
                    ];
                }
            }
        } catch (Throwable $ignored) {}

        // Paket SPJ (Pesanan + BAST + Kwitansi A2 Non-SIPLah)
        if ($spjIds) {
            $cands[] = [
                'tipe_item' => 'paket_spj',
                'ref_id'    => 0,
                'ref_meta'  => implode(',', $spjIds),
                'judul'     => 'Paket SPJ Belanja: Pesanan + BAST (+ Kwitansi A2 Non-SIPLah) (' . count($spjIds) . ' transaksi)',
                'ikon'      => '🧾',
                'grup'      => 'Keuangan',
            ];
        }

        // Stok & Aset
        try {
            $qsb = @mysqli_query($db, "SELECT COUNT(*) AS c FROM bosp_stok_barang WHERE $sch");
            $cntSb = ($qsb && ($rsb = mysqli_fetch_assoc($qsb))) ? (int)$rsb['c'] : 0;
            $qsm = @mysqli_query($db, "SELECT COUNT(*) AS c FROM bosp_stok_mutasi WHERE $sch AND tahun = " . (int)$tahun . " AND jenis='keluar' $bBlnCond $sSqlSrc");
            $cntKel = ($qsm && ($rsm = mysqli_fetch_assoc($qsm))) ? (int)$rsm['c'] : 0;
            if ($cntSb > 0) {
                $cands[] = ['tipe_item' => 'kartu_stok', 'ref_id' => 0, 'ref_meta' => '', 'judul' => "Kartu Persediaan Barang BHP ({$cntSb} jenis barang)", 'ikon' => '📦', 'grup' => 'Stok & Aset'];
            }
            if ($cntKel > 0) {
                $cands[] = ['tipe_item' => 'buku_pemakaian', 'ref_id' => 0, 'ref_meta' => '', 'judul' => "Buku Pemakaian Barang (Paraf Pengambil) ({$perLbl})", 'ikon' => '📋', 'grup' => 'Stok & Aset'];
            }
            $qop = @mysqli_query($db, "SELECT id_opname, nomor_ba, tanggal FROM bosp_stok_opname WHERE $sch AND tahun = " . (int)$tahun . " $bBlnCond ORDER BY tanggal DESC LIMIT 5");
            if ($qop) {
                while ($rop = mysqli_fetch_assoc($qop)) {
                    $cands[] = ['tipe_item' => 'ba_opname', 'ref_id' => (int)$rop['id_opname'], 'ref_meta' => '', 'judul' => "Berita Acara Stock Opname ({$rop['nomor_ba']})", 'ikon' => '📊', 'grup' => 'Stok & Aset'];
                }
            }
            $qas = @mysqli_query($db, "SELECT COUNT(*) AS c FROM bosp_aset_inventaris WHERE $sch $sSqlSrc");
            if ($qas && ($ras = mysqli_fetch_assoc($qas)) && (int)$ras['c'] > 0) {
                $cands[] = ['tipe_item' => 'kib_aset', 'ref_id' => 0, 'ref_meta' => '', 'judul' => "Buku Inventaris Aset / KIB ({$ras['c']} aset)", 'ikon' => '🏛️', 'grup' => 'Stok & Aset'];
            }
        } catch (Throwable $ignored) {}

        // Honor Ekskul
        try {
            $qhn = @mysqli_query($db, "SELECT COUNT(*) AS c FROM bosp_honor_bayar WHERE $sch AND tahun = " . (int)$tahun . " $bBlnCond $sSqlSrc");
            if ($qhn && ($rhn = mysqli_fetch_assoc($qhn)) && (int)$rhn['c'] > 0) {
                $cands[] = ['tipe_item' => 'honor_nominatif', 'ref_id' => 0, 'ref_meta' => '', 'judul' => "Daftar Nominatif & Tanda Terima Honor Ekskul ({$perLbl})", 'ikon' => '🎓', 'grup' => 'Honor'];
                $cands[] = ['tipe_item' => 'honor_hadir', 'ref_id' => 0, 'ref_meta' => '', 'judul' => "Daftar Hadir Pembina Ekstrakurikuler ({$perLbl})", 'ikon' => '✍️', 'grup' => 'Honor'];
            }
        } catch (Throwable $ignored) {}

        // Lampiran (Foto, Struk, Rapat, Pemeliharaan, SPPD)
        try {
            $ql = @mysqli_query($db, "SELECT id_lampiran, jenis, judul, tanggal FROM bosp_lampiran_kegiatan WHERE $sch AND tahun = " . (int)$tahun . " $bBlnCond $sSqlSrc ORDER BY jenis ASC, tanggal ASC, id_lampiran ASC");
            $hasStruk = false;
            if ($ql) {
                while ($rl = mysqli_fetch_assoc($ql)) {
                    $lid = (int)$rl['id_lampiran'];
                    $j = (string)$rl['jenis'];
                    if ($j === 'struk') {
                        $hasStruk = true;
                        continue;
                    }
                    $mapJenis = [
                        'foto'         => ['lampiran_foto', '📷', 'Foto Kegiatan: '],
                        'rapat'        => ['rapat_paket', '🤝', 'Paket Rapat (3-in-1): '],
                        'pemeliharaan' => ['pemeliharaan_paket', '🔨', 'Paket Pemeliharaan: '],
                        'sppd'         => ['sppd_paket', '🚗', 'Paket SPPD (3-in-1): '],
                    ];
                    if (isset($mapJenis[$j])) {
                        $m = $mapJenis[$j];
                        $cands[] = [
                            'tipe_item' => $m[0],
                            'ref_id'    => $lid,
                            'ref_meta'  => '',
                            'judul'     => $m[2] . $rl['judul'],
                            'ikon'      => $m[1],
                            'grup'      => 'Lampiran',
                        ];
                    }
                }
            }
            if ($hasStruk) {
                $cands[] = ['tipe_item' => 'lampiran_struk', 'ref_id' => 0, 'ref_meta' => 'layout=2', 'judul' => "Tempelan Nota / Struk Non-SIPLah ({$perLbl})", 'ikon' => '🧾', 'grup' => 'Lampiran'];
            }
        } catch (Throwable $ignored) {}

        return $cands;
    }
}
