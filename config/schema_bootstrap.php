<?php
/**
 * Bootstrap skema database.
 * Aman dipanggil setiap koneksi: CREATE/ALTER hanya dijalankan bila diperlukan.
 */
if (!isset($koneksi) || !($koneksi instanceof mysqli)) return;

/* Pastikan tabel dasar tersedia untuk database lama. */
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS tahun_ajaran (id_tahun_ajaran INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tahun_ajaran VARCHAR(20) NOT NULL, semester ENUM('Gasal','Genap') NOT NULL, aktif TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS mata_pelajaran (id_mapel INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kode_mapel VARCHAR(30) NULL UNIQUE, nama_mapel VARCHAR(100) NOT NULL, kelompok VARCHAR(100) NULL, status ENUM('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS guru (id_guru INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nip VARCHAR(30) NULL, nuptk VARCHAR(30) NULL, nik VARCHAR(30) NULL, nama VARCHAR(150) NOT NULL, jenis_kelamin ENUM('L','P') NOT NULL DEFAULT 'L', jabatan VARCHAR(100) NULL, jenis_ptk VARCHAR(100) NULL, no_hp VARCHAR(30) NULL, alamat TEXT NULL, foto VARCHAR(255) NULL, tanda_tangan VARCHAR(255) NULL, status ENUM('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* Kolom tanda tangan untuk database yang sudah terpasang sebelum fitur ini. */
$guru_cols = [];
$qgc = mysqli_query($koneksi, "SHOW COLUMNS FROM guru");
if ($qgc) while ($r = mysqli_fetch_assoc($qgc)) $guru_cols[$r['Field']] = true;
if (!isset($guru_cols['foto'])) {
    mysqli_query($koneksi, "ALTER TABLE guru ADD COLUMN foto VARCHAR(255) NULL");
}
if (!isset($guru_cols['tanda_tangan'])) {
    mysqli_query($koneksi, "ALTER TABLE guru ADD COLUMN tanda_tangan VARCHAR(255) NULL");
}
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS kelas (id_kelas INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, nama_kelas VARCHAR(50) NOT NULL, tingkat TINYINT UNSIGNED NOT NULL, id_wali_kelas INT UNSIGNED NULL, id_tahun_ajaran INT UNSIGNED NOT NULL, status ENUM('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* Tambahkan kolom master Dapodik ke siswa bila belum ada. */
$dap_cols=[
'rombel_dapodik'=>"VARCHAR(100) NULL",'rt'=>"VARCHAR(10) NULL",'rw'=>"VARCHAR(10) NULL",'dusun'=>"VARCHAR(100) NULL",'kelurahan'=>"VARCHAR(150) NULL",'kecamatan'=>"VARCHAR(150) NULL",'kode_pos'=>"VARCHAR(10) NULL",'jenis_tinggal'=>"VARCHAR(100) NULL",'alat_transportasi'=>"VARCHAR(100) NULL",'telepon'=>"VARCHAR(50) NULL",'hp'=>"VARCHAR(50) NULL",'email'=>"VARCHAR(150) NULL",'skhun'=>"VARCHAR(100) NULL",'penerima_kps'=>"VARCHAR(20) NULL",'no_kps'=>"VARCHAR(80) NULL",'ayah_tahun_lahir'=>"VARCHAR(10) NULL",'ayah_pendidikan'=>"VARCHAR(100) NULL",'ayah_pekerjaan'=>"VARCHAR(100) NULL",'ayah_penghasilan'=>"VARCHAR(100) NULL",'ayah_nik'=>"VARCHAR(30) NULL",'ibu_tahun_lahir'=>"VARCHAR(10) NULL",'ibu_pendidikan'=>"VARCHAR(100) NULL",'ibu_pekerjaan'=>"VARCHAR(100) NULL",'ibu_penghasilan'=>"VARCHAR(100) NULL",'ibu_nik'=>"VARCHAR(30) NULL",'wali_tahun_lahir'=>"VARCHAR(10) NULL",'wali_pendidikan'=>"VARCHAR(100) NULL",'wali_pekerjaan'=>"VARCHAR(100) NULL",'wali_penghasilan'=>"VARCHAR(100) NULL",'wali_nik'=>"VARCHAR(30) NULL",'no_peserta_ujian'=>"VARCHAR(100) NULL",'no_ijazah'=>"VARCHAR(100) NULL",'penerima_kip'=>"VARCHAR(20) NULL",'nomor_kip'=>"VARCHAR(50) NULL",'nama_di_kip'=>"VARCHAR(150) NULL",'nomor_kks'=>"VARCHAR(50) NULL",'no_registrasi_akta_lahir'=>"VARCHAR(100) NULL",'bank'=>"VARCHAR(100) NULL",'nomor_rekening_bank'=>"VARCHAR(100) NULL",'rekening_atas_nama'=>"VARCHAR(150) NULL",'layak_pip'=>"VARCHAR(20) NULL",'alasan_layak_pip'=>"VARCHAR(255) NULL",'kebutuhan_khusus'=>"VARCHAR(150) NULL",'sekolah_asal'=>"VARCHAR(150) NULL",'anak_ke'=>"VARCHAR(10) NULL",'lintang'=>"VARCHAR(50) NULL",'bujur'=>"VARCHAR(50) NULL",'no_kk'=>"VARCHAR(30) NULL",'berat_badan'=>"VARCHAR(30) NULL",'tinggi_badan'=>"VARCHAR(30) NULL",'lingkar_kepala'=>"VARCHAR(30) NULL",'jml_saudara_kandung'=>"VARCHAR(30) NULL",'jarak_rumah_km'=>"VARCHAR(30) NULL"];
$qdc=mysqli_query($koneksi,"SHOW COLUMNS FROM siswa"); $existing=[]; if($qdc) while($r=mysqli_fetch_assoc($qdc))$existing[$r['Field']]=1; foreach($dap_cols as $c=>$def) if(!isset($existing[$c])) mysqli_query($koneksi,"ALTER TABLE siswa ADD COLUMN `$c` $def");


mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS users (
    id_user INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    nama VARCHAR(150) NOT NULL,
    role ENUM('Admin','Operator','Guru','Siswa') NOT NULL DEFAULT 'Guru',
    id_guru INT UNSIGNED NULL,
    id_siswa INT UNSIGNED NULL,
    status ENUM('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_users_guru (id_guru)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* Migrasi tabel users untuk akun siswa pada instalasi lama. */
$users_cols = [];
$quc = mysqli_query($koneksi, "SHOW COLUMNS FROM users");
if ($quc) while ($r = mysqli_fetch_assoc($quc)) $users_cols[$r['Field']] = $r['Type'];

if (!isset($users_cols['id_siswa'])) {
    @mysqli_query($koneksi, "ALTER TABLE users ADD COLUMN id_siswa INT UNSIGNED NULL AFTER id_guru");
    @mysqli_query($koneksi, "ALTER TABLE users ADD KEY idx_users_siswa (id_siswa)");
}

if (isset($users_cols['role']) && stripos((string)$users_cols['role'], "'Siswa'") === false) {
    @mysqli_query($koneksi, "ALTER TABLE users MODIFY COLUMN role ENUM('Admin','Operator','Guru','Siswa') NOT NULL DEFAULT 'Guru'");
}

/* Tabel surat izin bila modul surat izin belum pernah dibootstrap. */
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS surat_izin (
    id_surat INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT UNSIGNED NOT NULL,
    tanggal_izin DATE NOT NULL,
    jenis ENUM('Sakit','Izin') NOT NULL DEFAULT 'Sakit',
    keterangan VARCHAR(255) NULL,
    file_surat VARCHAR(255) NULL,
    status ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu',
    catatan_admin VARCHAR(255) NULL,
    diproses_oleh VARCHAR(150) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_surat_siswa (id_siswa),
    KEY idx_surat_status (status),
    CONSTRAINT fk_surat_siswa FOREIGN KEY (id_siswa) REFERENCES siswa(id_siswa) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS buku_induk (
    id_buku_induk INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT UNSIGNED NOT NULL UNIQUE,
    tinggi_badan VARCHAR(30) NULL, berat_badan VARCHAR(30) NULL, lingkar_kepala VARCHAR(30) NULL,
    jarak_rumah_ke_sekolah VARCHAR(50) NULL, golongan_darah VARCHAR(10) NULL,
    penyakit_pernah_diderita TEXT NULL, kelainan_jasmani TEXT NULL, asal_sekolah VARCHAR(150) NULL,
    nomor_peserta_ujian VARCHAR(80) NULL, nomor_ijazah VARCHAR(80) NULL, tanggal_ijazah VARCHAR(30) NULL,
    prestasi TEXT NULL, catatan_wali_kelas TEXT NULL, catatan_kepala_sekolah TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_bi_siswa FOREIGN KEY (id_siswa) REFERENCES siswa(id_siswa) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* Tambahan field agar template Buku Induk baru tersimpan lengkap. */
$bi_extra=[
 'asal_siswa'=>"VARCHAR(150) NULL",'nama_paud'=>"VARCHAR(150) NULL",'alamat_asal'=>"TEXT NULL",'tanggal_nomor_ijazah'=>"VARCHAR(100) NULL",
 'nama_sekolah_asal'=>"VARCHAR(150) NULL",'dari_tingkat'=>"VARCHAR(30) NULL",'diterima_tanggal'=>"VARCHAR(30) NULL",'di_tingkat'=>"VARCHAR(50) NULL",
 'jenis_bea_siswa'=>"VARCHAR(100) NULL",'tahun_tamat'=>"VARCHAR(20) NULL",'melanjutkan_ke_sekolah'=>"VARCHAR(150) NULL",'melanjutkan_di'=>"VARCHAR(150) NULL",
 'pindah_dari_tingkat'=>"VARCHAR(30) NULL",'pindah_ke_sekolah'=>"VARCHAR(150) NULL",'pindah_ke_tingkat'=>"VARCHAR(30) NULL",'tanggal_pindah'=>"VARCHAR(30) NULL",
 'tanggal_keluar'=>"VARCHAR(30) NULL",'alasan_keluar'=>"VARCHAR(255) NULL",'catatan_penting'=>"TEXT NULL",'ranking_kelas'=>"VARCHAR(30) NULL",
 'rangking_kelas'=>"VARCHAR(30) NULL",'kelakuan'=>"VARCHAR(50) NULL",'kerajinan'=>"VARCHAR(50) NULL",'kebersihan'=>"VARCHAR(50) NULL",'status_naik_tingkat'=>"VARCHAR(50) NULL",
 'kewarganegaraan'=>"VARCHAR(50) NULL",'berat_badan_1'=>"VARCHAR(30) NULL",'berat_badan_2'=>"VARCHAR(30) NULL",'berat_badan_3'=>"VARCHAR(30) NULL",'berat_badan_4'=>"VARCHAR(30) NULL",'berat_badan_5'=>"VARCHAR(30) NULL",'berat_badan_6'=>"VARCHAR(30) NULL",
 'tinggi_badan_1'=>"VARCHAR(30) NULL",'tinggi_badan_2'=>"VARCHAR(30) NULL",'tinggi_badan_3'=>"VARCHAR(30) NULL",'tinggi_badan_4'=>"VARCHAR(30) NULL",'tinggi_badan_5'=>"VARCHAR(30) NULL",'tinggi_badan_6'=>"VARCHAR(30) NULL",
 'lingkar_kepala_1'=>"VARCHAR(30) NULL",'lingkar_kepala_2'=>"VARCHAR(30) NULL",'lingkar_kepala_3'=>"VARCHAR(30) NULL",'lingkar_kepala_4'=>"VARCHAR(30) NULL",'lingkar_kepala_5'=>"VARCHAR(30) NULL",'lingkar_kepala_6'=>"VARCHAR(30) NULL",
 'penyakit_1'=>"VARCHAR(100) NULL",'penyakit_2'=>"VARCHAR(100) NULL",'penyakit_3'=>"VARCHAR(100) NULL",'penyakit_4'=>"VARCHAR(100) NULL",'penyakit_5'=>"VARCHAR(100) NULL",'penyakit_6'=>"VARCHAR(100) NULL",
 'kelainan_jasmani_1'=>"VARCHAR(100) NULL",'kelainan_jasmani_2'=>"VARCHAR(100) NULL",'kelainan_jasmani_3'=>"VARCHAR(100) NULL",'kelainan_jasmani_4'=>"VARCHAR(100) NULL",'kelainan_jasmani_5'=>"VARCHAR(100) NULL",'kelainan_jasmani_6'=>"VARCHAR(100) NULL"
];
$qbic=mysqli_query($koneksi,"SHOW COLUMNS FROM buku_induk"); $biex=[]; if($qbic) while($r=mysqli_fetch_assoc($qbic)) $biex[$r['Field']]=1;
foreach($bi_extra as $c=>$def) if(!isset($biex[$c])) @mysqli_query($koneksi,"ALTER TABLE buku_induk ADD COLUMN `$c` $def");

mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS absensi_siswa (
    id_absensi BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT UNSIGNED NOT NULL, id_kelas INT UNSIGNED NOT NULL, id_tahun_ajaran INT UNSIGNED NOT NULL,
    tanggal DATE NOT NULL, status ENUM('Hadir','Sakit','Izin','Alpa') NOT NULL DEFAULT 'Hadir',
    keterangan VARCHAR(255) NULL, jam_masuk TIME NULL, jam_pulang TIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_abs_siswa_tgl (id_siswa,tanggal,id_tahun_ajaran),
    KEY idx_abs_siswa_kelas (id_kelas), KEY idx_abs_siswa_tahun (id_tahun_ajaran),
    CONSTRAINT fk_abs_siswa FOREIGN KEY (id_siswa) REFERENCES siswa(id_siswa) ON DELETE CASCADE,
    CONSTRAINT fk_abs_kelas FOREIGN KEY (id_kelas) REFERENCES kelas(id_kelas) ON DELETE RESTRICT,
    CONSTRAINT fk_abs_tahun FOREIGN KEY (id_tahun_ajaran) REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS absensi_guru (
    id_absensi_guru BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_guru INT UNSIGNED NOT NULL, id_tahun_ajaran INT UNSIGNED NULL, tanggal DATE NOT NULL,
    status ENUM('Hadir','Sakit','Izin','Alpa','Dinas','Cuti') NOT NULL DEFAULT 'Hadir',
    keterangan VARCHAR(255) NULL, jam_masuk TIME NULL, jam_pulang TIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_abs_guru_tgl (id_guru,tanggal,id_tahun_ajaran),
    KEY idx_abs_guru_tahun (id_tahun_ajaran),
    CONSTRAINT fk_abs_guru FOREIGN KEY (id_guru) REFERENCES guru(id_guru) ON DELETE CASCADE,
    CONSTRAINT fk_abs_guru_tahun FOREIGN KEY (id_tahun_ajaran) REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS nilai (
    id_nilai BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_siswa INT UNSIGNED NOT NULL, id_kelas INT UNSIGNED NOT NULL, id_mapel INT UNSIGNED NOT NULL,
    id_tahun_ajaran INT UNSIGNED NOT NULL,
    nilai_tugas DECIMAL(5,2) NULL, nilai_uts DECIMAL(5,2) NULL, nilai_uas DECIMAL(5,2) NULL,
    nilai_akhir DECIMAL(5,2) NULL, nilai_harian DECIMAL(5,2) NULL, nilai_rapor DECIMAL(5,2) NULL,
    keterangan VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_nilai (id_siswa,id_mapel,id_tahun_ajaran),
    KEY idx_nilai_kelas (id_kelas), KEY idx_nilai_mapel (id_mapel),
    CONSTRAINT fk_nilai_siswa FOREIGN KEY (id_siswa) REFERENCES siswa(id_siswa) ON DELETE CASCADE,
    CONSTRAINT fk_nilai_kelas FOREIGN KEY (id_kelas) REFERENCES kelas(id_kelas) ON DELETE RESTRICT,
    CONSTRAINT fk_nilai_mapel FOREIGN KEY (id_mapel) REFERENCES mata_pelajaran(id_mapel) ON DELETE RESTRICT,
    CONSTRAINT fk_nilai_tahun FOREIGN KEY (id_tahun_ajaran) REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* Tambahkan kolom nilai yang mungkin belum ada pada database lama. */
$required = [
    'nilai_tugas'=>"DECIMAL(5,2) NULL",
    'nilai_uts'=>"DECIMAL(5,2) NULL",
    'nilai_uas'=>"DECIMAL(5,2) NULL",
    'nilai_akhir'=>"DECIMAL(5,2) NULL",
    'nilai_harian'=>"DECIMAL(5,2) NULL",
    'nilai_rapor'=>"DECIMAL(5,2) NULL",
    'keterangan'=>"VARCHAR(255) NULL"
];
$q=mysqli_query($koneksi,"SHOW COLUMNS FROM nilai");
$existing=[];
if($q) while($r=mysqli_fetch_assoc($q)) $existing[$r['Field']]=true;
foreach($required as $col=>$def){
    if(!isset($existing[$col])) mysqli_query($koneksi,"ALTER TABLE nilai ADD COLUMN `$col` $def");
}

/* Pastikan semester Gasal/Genap untuk tahun yang sama dapat hidup berdampingan. */
$q=mysqli_query($koneksi,"SHOW INDEX FROM tahun_ajaran");
$singleYearIndex=[];
if($q){
    while($r=mysqli_fetch_assoc($q)){
        if($r['Column_name']==='tahun_ajaran' && $r['Non_unique']==='0' && $r['Key_name']!=='PRIMARY') $singleYearIndex[$r['Key_name']]=true;
    }
}
foreach(array_keys($singleYearIndex) as $key){
    $safe=preg_replace('/[^A-Za-z0-9_]/','',$key);
    if($safe) mysqli_query($koneksi,"ALTER TABLE tahun_ajaran DROP INDEX `$safe`");
}
$q=mysqli_query($koneksi,"SHOW INDEX FROM tahun_ajaran WHERE Key_name='uk_tahun_semester'");
$hasComposite=$q && mysqli_num_rows($q)>0;
if(!$hasComposite) mysqli_query($koneksi,"ALTER TABLE tahun_ajaran ADD UNIQUE KEY uk_tahun_semester (tahun_ajaran,semester)");

/* Admin awal hanya dibuat bila tabel users benar-benar kosong. */
$q=mysqli_query($koneksi,"SELECT COUNT(*) AS jml FROM users");
if($q && ($r=mysqli_fetch_assoc($q)) && (int)$r['jml']===0){
    $hash=password_hash('admin123', PASSWORD_DEFAULT);
    $st=mysqli_prepare($koneksi,"INSERT INTO users(username,password,nama,role,status) VALUES(?,?,?,?,?)");
    if($st){$u='admin';$n='Administrator';$role='Admin';$status='Aktif';mysqli_stmt_bind_param($st,'sssss',$u,$hash,$n,$role,$status);mysqli_stmt_execute($st);mysqli_stmt_close($st);}
}
/* EKSTRAKURIKULER - modul pengelolaan kegiatan, anggota, kehadiran dan dokumentasi. */
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS ekstrakurikuler (
    id_ekskul INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama_ekskul VARCHAR(120) NOT NULL,
    id_guru_pembina INT UNSIGNED NULL,
    hari VARCHAR(30) NULL,
    jam_mulai TIME NULL,
    jam_selesai TIME NULL,
    tempat VARCHAR(150) NULL,
    keterangan TEXT NULL,
    status ENUM('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_ekskul_pembina (id_guru_pembina),
    CONSTRAINT fk_ekskul_pembina FOREIGN KEY (id_guru_pembina) REFERENCES guru(id_guru) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* Master ekstrakurikuler bawaan sekolah SDN Ciburayut 01. Idempoten: hanya dibuat bila belum ada. */
mysqli_query($koneksi, "INSERT INTO ekstrakurikuler (nama_ekskul, status)
    SELECT 'Pramuka', 'Aktif'
    WHERE NOT EXISTS (SELECT 1 FROM ekstrakurikuler WHERE LOWER(TRIM(nama_ekskul)) = 'pramuka')");
mysqli_query($koneksi, "INSERT INTO ekstrakurikuler (nama_ekskul, status)
    SELECT 'Silat', 'Aktif'
    WHERE NOT EXISTS (SELECT 1 FROM ekstrakurikuler WHERE LOWER(TRIM(nama_ekskul)) = 'silat')");
mysqli_query($koneksi, "INSERT INTO ekstrakurikuler (nama_ekskul, status)
    SELECT 'Drumband', 'Aktif'
    WHERE NOT EXISTS (SELECT 1 FROM ekstrakurikuler WHERE LOWER(TRIM(nama_ekskul)) = 'drumband')");
mysqli_query($koneksi, "INSERT INTO ekstrakurikuler (nama_ekskul, status)
    SELECT 'Kaligrafi', 'Aktif'
    WHERE NOT EXISTS (SELECT 1 FROM ekstrakurikuler WHERE LOWER(TRIM(nama_ekskul)) = 'kaligrafi')");
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS ekskul_anggota (
    id_anggota BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_ekskul INT UNSIGNED NOT NULL,
    id_siswa INT UNSIGNED NOT NULL,
    id_tahun_ajaran INT UNSIGNED NOT NULL,
    status ENUM('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_anggota (id_ekskul,id_siswa,id_tahun_ajaran),
    KEY idx_anggota_siswa (id_siswa), KEY idx_anggota_ta (id_tahun_ajaran),
    CONSTRAINT fk_anggota_ekskul FOREIGN KEY (id_ekskul) REFERENCES ekstrakurikuler(id_ekskul) ON DELETE CASCADE,
    CONSTRAINT fk_anggota_siswa FOREIGN KEY (id_siswa) REFERENCES siswa(id_siswa) ON DELETE CASCADE,
    CONSTRAINT fk_anggota_ta FOREIGN KEY (id_tahun_ajaran) REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS ekskul_kehadiran (
    id_kehadiran BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_ekskul INT UNSIGNED NOT NULL,
    id_siswa INT UNSIGNED NOT NULL,
    id_tahun_ajaran INT UNSIGNED NOT NULL,
    tanggal DATE NOT NULL,
    status ENUM('Hadir','Sakit','Izin','Alpa') NOT NULL DEFAULT 'Hadir',
    keterangan VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_kehadiran (id_ekskul,id_siswa,tanggal,id_tahun_ajaran),
    KEY idx_kehadiran_tanggal (tanggal),
    CONSTRAINT fk_kehadiran_ekskul FOREIGN KEY (id_ekskul) REFERENCES ekstrakurikuler(id_ekskul) ON DELETE CASCADE,
    CONSTRAINT fk_kehadiran_siswa FOREIGN KEY (id_siswa) REFERENCES siswa(id_siswa) ON DELETE CASCADE,
    CONSTRAINT fk_kehadiran_ta FOREIGN KEY (id_tahun_ajaran) REFERENCES tahun_ajaran(id_tahun_ajaran) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS ekskul_kegiatan (
    id_kegiatan BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_ekskul INT UNSIGNED NOT NULL,
    tanggal DATE NOT NULL,
    judul VARCHAR(180) NOT NULL,
    uraian TEXT NULL,
    hasil TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_kegiatan_ekskul (id_ekskul), KEY idx_kegiatan_tanggal (tanggal),
    CONSTRAINT fk_kegiatan_ekskul FOREIGN KEY (id_ekskul) REFERENCES ekstrakurikuler(id_ekskul) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS ekskul_foto (
    id_foto BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    id_kegiatan BIGINT UNSIGNED NOT NULL,
    nama_file VARCHAR(255) NOT NULL,
    keterangan VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_foto_kegiatan (id_kegiatan),
    CONSTRAINT fk_foto_kegiatan FOREIGN KEY (id_kegiatan) REFERENCES ekskul_kegiatan(id_kegiatan) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/* Pengaturan tema aplikasi: tema bawaan + CSS kustom yang diunggah Admin. */
mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS app_theme_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    theme_name VARCHAR(50) NOT NULL DEFAULT 'navy',
    custom_css VARCHAR(255) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
mysqli_query($koneksi, "INSERT IGNORE INTO app_theme_settings (id, theme_name) VALUES (1, 'navy')");

/* Kolom tambahan Buku Induk pada master siswa dan tabel buku_induk (migrasi aman). */
if (isset($koneksi) && ($koneksi instanceof mysqli)) {
    $bi_siswa_cols = [
        'nama_panggilan'          => 'VARCHAR(80) NULL',
        'kewarganegaraan'         => 'VARCHAR(50) NULL',
        'jml_saudara_tiri'        => 'VARCHAR(20) NULL',
        'jml_saudara_angkat'      => 'VARCHAR(20) NULL',
        'bahasa_sehari'           => 'VARCHAR(100) NULL',
        'golongan_darah'          => 'VARCHAR(10) NULL',
        'penyakit_pernah_diderita'=> 'VARCHAR(255) NULL',
        'kelainan_jasmani'        => 'VARCHAR(255) NULL',
        'bertempat_tinggal_pada'  => 'VARCHAR(100) NULL',
        'wali_hubungan'           => 'VARCHAR(80) NULL',
        'tahun_lulus'             => 'VARCHAR(20) NULL',
        'no_ijazah'               => 'VARCHAR(100) NULL',
        'melanjutkan_ke'          => 'VARCHAR(150) NULL',
        'alamat_sekolah_lanjutan' => 'VARCHAR(255) NULL',
        'tanggal_keluar'          => 'DATE NULL',
        'no_surat_pindah'         => 'VARCHAR(100) NULL',
        'sekolah_tujuan'          => 'VARCHAR(150) NULL',
        'ke_tingkat'              => 'VARCHAR(40) NULL',
        'alasan_keluar'           => 'VARCHAR(255) NULL',
    ];
    $q_scols = @mysqli_query($koneksi, "SHOW COLUMNS FROM siswa");
    if ($q_scols) {
        $ex_scols = [];
        $status_type = '';
        while ($rc = mysqli_fetch_assoc($q_scols)) {
            $ex_scols[$rc['Field']] = true;
            if ($rc['Field'] === 'status_siswa') {
                $status_type = strtolower((string)($rc['Type'] ?? ''));
            }
        }
        foreach ($bi_siswa_cols as $col => $def) {
            if (!isset($ex_scols[$col])) {
                @mysqli_query($koneksi, "ALTER TABLE siswa ADD COLUMN `$col` $def");
            }
        }
        /* Standardisasi enum status_siswa menjadi ('Aktif','Lulus','Mutasi','Berhenti','Meninggal') secara aman. */
        if ($status_type !== "enum('aktif','lulus','mutasi','berhenti','meninggal')") {
            @mysqli_query($koneksi, "ALTER TABLE siswa MODIFY COLUMN status_siswa ENUM('Aktif','Lulus','Mutasi','Berhenti','Meninggal','Pindah','Tidak Aktif') NOT NULL DEFAULT 'Aktif'");
            @mysqli_query($koneksi, "UPDATE siswa SET status_siswa = 'Mutasi' WHERE status_siswa IN ('Pindah','Tidak Aktif') OR status_siswa IS NULL OR status_siswa = ''");
            $q_rem = @mysqli_query($koneksi, "SELECT COUNT(*) AS jml FROM siswa WHERE status_siswa NOT IN ('Aktif','Lulus','Mutasi','Berhenti','Meninggal')");
            if ($q_rem && ($r_rem = mysqli_fetch_assoc($q_rem)) && (int)$r_rem['jml'] === 0) {
                @mysqli_query($koneksi, "ALTER TABLE siswa MODIFY COLUMN status_siswa ENUM('Aktif','Lulus','Mutasi','Berhenti','Meninggal') NOT NULL DEFAULT 'Aktif'");
            }
        }
    }

    /* Kolom riwayat historis (tahun_ajaran, tingkat_kelas 1-6, semester 1/2) pada absensi_siswa. */
    $q_acols = @mysqli_query($koneksi, "SHOW COLUMNS FROM absensi_siswa");
    if ($q_acols) {
        $ex_acols = [];
        while ($rc = mysqli_fetch_assoc($q_acols)) {
            $ex_acols[$rc['Field']] = true;
        }
        $added_abs_hist = false;
        foreach ([
            'tahun_ajaran'  => 'VARCHAR(20) NULL',
            'tingkat_kelas' => 'TINYINT UNSIGNED NULL',
            'semester'      => 'TINYINT UNSIGNED NULL',
        ] as $col => $def) {
            if (!isset($ex_acols[$col])) {
                if (@mysqli_query($koneksi, "ALTER TABLE absensi_siswa ADD COLUMN `$col` $def")) {
                    $added_abs_hist = true;
                }
            }
        }
        if ($added_abs_hist) {
            $has_aid_kls = isset($ex_acols['id_kelas']);
            $has_aid_ta  = isset($ex_acols['id_tahun_ajaran']);
            $kls_join = $has_aid_kls ? "COALESCE(NULLIF(a.id_kelas,0), s.id_kelas)" : "s.id_kelas";
            $ta_join  = $has_aid_ta ? "LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = a.id_tahun_ajaran" : "LEFT JOIN tahun_ajaran ta ON ta.aktif = 1";
            @mysqli_query(
                $koneksi,
                "UPDATE absensi_siswa a
                 LEFT JOIN siswa s ON s.id_siswa = a.id_siswa
                 LEFT JOIN kelas k ON k.id_kelas = $kls_join
                 $ta_join
                 SET a.tahun_ajaran = COALESCE(NULLIF(a.tahun_ajaran,''), ta.tahun_ajaran),
                     a.tingkat_kelas = COALESCE(a.tingkat_kelas, k.tingkat),
                     a.semester = COALESCE(a.semester, CASE WHEN LOWER(COALESCE(ta.semester,'')) LIKE '%genap%' THEN 2 ELSE 1 END)
                 WHERE a.tingkat_kelas IS NULL OR a.tahun_ajaran IS NULL OR a.semester IS NULL"
            );
        }
    }

    /* Sinkronkan kolom historis tabel e-Rapor bila tabel sudah ada. */
    foreach (['erapor_nilai', 'erapor_catatan', 'erapor_ekskul'] as $etbl) {
        $qt = @mysqli_query($koneksi, "SHOW TABLES LIKE '$etbl'");
        if (!$qt || mysqli_num_rows($qt) === 0) continue;
        $qc = @mysqli_query($koneksi, "SHOW COLUMNS FROM `$etbl`");
        if (!$qc) continue;
        $ex_ec = [];
        while ($rc = mysqli_fetch_assoc($qc)) $ex_ec[$rc['Field']] = true;
        $added_eh = false;
        $ec_defs = [
            'tahun_ajaran'  => 'VARCHAR(20) NULL',
            'tingkat_kelas' => 'TINYINT UNSIGNED NULL',
            'semester'      => 'TINYINT UNSIGNED NULL',
        ];
        if ($etbl === 'erapor_ekskul') {
            $ec_defs = array_merge(['id_kelas' => 'INT UNSIGNED NULL'], $ec_defs);
        }
        foreach ($ec_defs as $col => $def) {
            if (!isset($ex_ec[$col])) {
                if (@mysqli_query($koneksi, "ALTER TABLE `$etbl` ADD COLUMN `$col` $def")) {
                    $added_eh = true;
                }
            }
        }
        if ($added_eh) {
            if ($etbl === 'erapor_ekskul') {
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
                    "UPDATE `$etbl` t
                     LEFT JOIN kelas k ON k.id_kelas = t.id_kelas
                     LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = t.id_tahun_ajaran
                     SET t.tahun_ajaran = COALESCE(NULLIF(t.tahun_ajaran,''), ta.tahun_ajaran),
                         t.tingkat_kelas = COALESCE(t.tingkat_kelas, k.tingkat),
                         t.semester = COALESCE(t.semester, CASE WHEN LOWER(COALESCE(ta.semester,'')) LIKE '%genap%' THEN 2 ELSE 1 END)
                     WHERE t.tingkat_kelas IS NULL OR t.tahun_ajaran IS NULL OR t.semester IS NULL"
                );
            }
        }
    }

    $bi_book_cols = [
        'jml_saudara_tiri'      => 'VARCHAR(20) NULL',
        'jml_saudara_angkat'    => 'VARCHAR(20) NULL',
        'wali_hubungan'         => 'VARCHAR(80) NULL',
        'pindah_tanggal_surat'  => 'VARCHAR(120) NULL',
        'ranking_per_kelas'     => 'TEXT NULL',
        'status_naik_per_kelas' => 'TEXT NULL',
        'lain_lain_per_kelas'   => 'TEXT NULL',
        'jasmani_tahun_1'       => 'VARCHAR(20) NULL',
        'jasmani_tahun_2'       => 'VARCHAR(20) NULL',
        'jasmani_tahun_3'       => 'VARCHAR(20) NULL',
        'jasmani_tahun_4'       => 'VARCHAR(20) NULL',
        'jasmani_tahun_5'       => 'VARCHAR(20) NULL',
        'jasmani_tahun_6'       => 'VARCHAR(20) NULL',
    ];
    $q_bcols = @mysqli_query($koneksi, "SHOW COLUMNS FROM buku_induk");
    if ($q_bcols) {
        $ex_bcols = [];
        while ($rc = mysqli_fetch_assoc($q_bcols)) {
            $ex_bcols[$rc['Field']] = true;
        }
        foreach ($bi_book_cols as $col => $def) {
            if (!isset($ex_bcols[$col])) {
                @mysqli_query($koneksi, "ALTER TABLE buku_induk ADD COLUMN `$col` $def");
            }
        }
    }

    /* ---------- Fondasi Multi-Sekolah (SaaS) ---------- */
    mysqli_query(
        $koneksi,
        "CREATE TABLE IF NOT EXISTS schools (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            npsn VARCHAR(30) NOT NULL UNIQUE,
            nama_sekolah VARCHAR(150) NOT NULL,
            nama_aplikasi VARCHAR(80) NOT NULL DEFAULT 'SICIBU',
            tagline_aplikasi VARCHAR(200) NOT NULL DEFAULT 'Sistem Informasi Cerdas Administrasi & Buku Induk',
            alamat VARCHAR(255) NULL,
            desa_kelurahan VARCHAR(100) NULL,
            kecamatan VARCHAR(100) NULL,
            kabupaten_kota VARCHAR(100) NULL,
            provinsi VARCHAR(100) NULL,
            kepala_sekolah VARCHAR(150) NULL,
            nip_kepala_sekolah VARCHAR(50) NULL,
            logo_sekolah VARCHAR(255) NULL,
            status_aktif TINYINT(1) NOT NULL DEFAULT 1,
            masa_berlaku DATE NULL DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    /* Daftarkan SDN Ciburayut 01 secara otomatis sebagai school_id = 1 dengan mewarisi data sekolah lama bila tersedia */
    $q_sch1 = @mysqli_query($koneksi, "SELECT COUNT(*) AS cnt FROM schools WHERE id = 1");
    if ($q_sch1 && ($r_sch1 = mysqli_fetch_assoc($q_sch1)) && (int)($r_sch1['cnt'] ?? 0) === 0) {
        $def_nama = 'SDN CIBURAYUT 01';
        $def_npsn = '20201005';
        $def_alamat = 'Kp. Ciburayut RT 06 RW 03';
        $def_desa = 'Ciburayut';
        $def_kec = 'Cigombong';
        $def_kab = 'Bogor';
        $def_prov = 'Jawa Barat';
        $def_kepsek = 'Solihat, S.Pd, MM';
        $def_nip = '196910161992122002';
        $def_logo = '';

        $ql_sek = @mysqli_query($koneksi, "SELECT * FROM sekolah ORDER BY id_sekolah ASC LIMIT 1");
        if ($ql_sek && ($r_sek = mysqli_fetch_assoc($ql_sek))) {
            if (!empty($r_sek['nama_sekolah'])) $def_nama = trim((string)$r_sek['nama_sekolah']);
            if (!empty($r_sek['npsn'])) $def_npsn = trim((string)$r_sek['npsn']);
            if (!empty($r_sek['alamat'])) $def_alamat = trim((string)$r_sek['alamat']);
            if (!empty($r_sek['desa'])) $def_desa = trim((string)$r_sek['desa']);
            if (!empty($r_sek['kecamatan'])) $def_kec = trim((string)$r_sek['kecamatan']);
            if (!empty($r_sek['kabupaten'])) $def_kab = trim((string)$r_sek['kabupaten']);
            if (!empty($r_sek['provinsi'])) $def_prov = trim((string)$r_sek['provinsi']);
            if (!empty($r_sek['kepala_sekolah'])) $def_kepsek = trim((string)$r_sek['kepala_sekolah']);
            if (!empty($r_sek['nip_kepala_sekolah'])) $def_nip = trim((string)$r_sek['nip_kepala_sekolah']);
            if (!empty($r_sek['logo'])) $def_logo = trim((string)$r_sek['logo']);
        }

        $st_ins_sch = mysqli_prepare(
            $koneksi,
            "INSERT IGNORE INTO schools (id, npsn, nama_sekolah, nama_aplikasi, tagline_aplikasi, alamat, desa_kelurahan, kecamatan, kabupaten_kota, provinsi, kepala_sekolah, nip_kepala_sekolah, logo_sekolah, status_aktif)
             VALUES (1, ?, ?, 'SICIBU', 'Sistem Informasi Cerdas Administrasi & Buku Induk', ?, ?, ?, ?, ?, ?, ?, ?, 1)"
        );
        if ($st_ins_sch) {
            mysqli_stmt_bind_param(
                $st_ins_sch,
                'ssssssssss',
                $def_npsn,
                $def_nama,
                $def_alamat,
                $def_desa,
                $def_kec,
                $def_kab,
                $def_prov,
                $def_kepsek,
                $def_nip,
                $def_logo
            );
            @mysqli_stmt_execute($st_ins_sch);
            mysqli_stmt_close($st_ins_sch);
        }
    }

    /* Tambahkan kolom school_id (INT, indexed, default 1) ke seluruh tabel operasional yang ada */
    $saas_tables = [
        'users', 'siswa', 'kelas', 'rombel', 'guru', 'mata_pelajaran', 'mapel',
        'absensi_siswa', 'absensi_guru', 'absensi', 'nilai', 'nilai_rapor',
        'sekolah', 'pengaturan_sekolah', 'tahun_ajaran',
        'ekstrakurikuler', 'ekskul_anggota', 'ekskul_kehadiran', 'ekskul_kegiatan', 'ekskul_foto',
        'buku_induk', 'surat_izin', 'app_notifikasi', 'app_theme_settings',
        'erapor_setting', 'erapor_mapel', 'erapor_tp', 'erapor_nilai_tp',
        'erapor_nilai', 'erapor_ekskul', 'erapor_catatan', 'erapor_guru_mapel'
    ];
    foreach ($saas_tables as $tbl_name) {
        $q_tchk = @mysqli_query($koneksi, "SHOW TABLES LIKE '$tbl_name'");
        if (!$q_tchk || mysqli_num_rows($q_tchk) === 0) {
            continue;
        }
        $q_cchk = @mysqli_query($koneksi, "SHOW COLUMNS FROM `$tbl_name` LIKE 'school_id'");
        if (!$q_cchk || mysqli_num_rows($q_cchk) === 0) {
            @mysqli_query($koneksi, "ALTER TABLE `$tbl_name` ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1");
            @mysqli_query($koneksi, "UPDATE `$tbl_name` SET school_id = 1 WHERE school_id IS NULL OR school_id = 0");
        }
        $idx_name = 'idx_' . preg_replace('/[^a-z0-9_]/', '', $tbl_name) . '_school';
        $q_ichk = @mysqli_query($koneksi, "SHOW INDEX FROM `$tbl_name` WHERE Key_name = '$idx_name'");
        if (!$q_ichk || mysqli_num_rows($q_ichk) === 0) {
            @mysqli_query($koneksi, "ALTER TABLE `$tbl_name` ADD KEY `$idx_name` (school_id)");
        }
    }
}

$school_ctx_file = __DIR__ . '/school_context.php';
if (is_file($school_ctx_file)) {
    require_once $school_ctx_file;
}

$media_helper_file = __DIR__ . '/media_helper.php';
if (is_file($media_helper_file)) {
    require_once $media_helper_file;
}

$seed_cp_tp_file = __DIR__ . '/seed_cp_tp.php';
if (is_file($seed_cp_tp_file)) {
    require_once $seed_cp_tp_file;
    seedDefaultCpTp($koneksi);
}

?>
