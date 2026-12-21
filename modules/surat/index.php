<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/tahun_ajaran.php';
if (is_file(__DIR__ . '/../../includes/ui_helper.php')) {
    require_once __DIR__ . '/../../includes/ui_helper.php';
}
require_once __DIR__ . '/_helper.php';
require_once __DIR__ . '/_bmd.php';

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01'];
$menu_aktif = 'buat_surat';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Buat Surat Resmi Sekolah';

surat_ensure_schema($koneksi);
$kop = surat_get_kop($koneksi, $school_id, $school_ctx);
$categories = surat_categories();
$catalog = surat_catalog();
$kode_standards = surat_klasifikasi_standards();
$kode_options = surat_kode_options();

/* AJAX: Nomor Surat Berikutnya sesuai Rumus KODE SURAT / NO SURAT / NPSN-TAHUN BERLAKU */
if (($_GET['ajax'] ?? '') === 'next_nomor') {
    header('Content-Type: application/json; charset=UTF-8');
    $reqJenis = trim((string)($_GET['jenis'] ?? 'sk_aktif'));
    if ($reqJenis !== 'piagam' && !isset($catalog[$reqJenis])) {
        $reqJenis = 'sk_aktif';
    }
    $reqTgl = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $reqTgl)) {
        $reqTgl = date('Y-m-d');
    }
    $reqKode = trim((string)($_GET['kode'] ?? ''));
    $nxt = surat_next_number($koneksi, $school_id, $kop, $reqTgl, $reqJenis, 0, $reqKode);
    echo json_encode([
        'ok'    => true,
        'nomor' => $nxt,
        'kode'  => ($reqKode !== '' ? $reqKode : surat_kode_by_jenis($reqJenis, $kop)),
        'npsn'  => (string)($kop['npsn_nomor'] ?? ''),
        'year'  => (int)date('Y', strtotime($reqTgl) ?: time()),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$ta_ctx = ta_aktif($koneksi);
$tahun_ajaran_str = trim((string)($ta_ctx['tahun_ajaran'] ?? (date('Y') . '/' . (date('Y') + 1))));

$pesan = '';
$tipe = '';

/* Helper upload logo KOP */
function surat_handle_logo_upload(string $field, string $prefix, int $school_id, string &$errOut): ?string
{
    if (!isset($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $f = $_FILES[$field];
    if (($f['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $errOut = 'Upload gambar logo gagal.';
        return null;
    }
    if (($f['size'] ?? 0) > 2 * 1024 * 1024) {
        $errOut = 'Ukuran logo KOP maksimal 2 MB.';
        return null;
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = class_exists('finfo') ? (string)(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : '';
    if (!isset($allowed[$mime])) {
        $errOut = 'Logo KOP harus berformat JPG, PNG, atau WEBP.';
        return null;
    }
    $uploadDir = __DIR__ . '/../../uploads/sekolah';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0775, true);
    }
    if (!is_dir($uploadDir)) {
        $errOut = 'Folder uploads/sekolah tidak dapat dibuat.';
        return null;
    }
    $fname = $prefix . '_' . $school_id . '_' . time() . '_' . bin2hex(random_bytes(2)) . '.' . $allowed[$mime];
    $dest = $uploadDir . '/' . $fname;
    $saved = function_exists('app_compress_save_image')
        ? app_compress_save_image($f['tmp_name'], $dest, 500, 80)
        : @move_uploaded_file($f['tmp_name'], $dest);
    if (!$saved) {
        $errOut = 'Gagal menyimpan file logo ke server.';
        return null;
    }
    return 'uploads/sekolah/' . $fname;
}

/* POST Handlers */
$loaded_surat_id = max(0, (int)($_REQUEST['id_surat'] ?? ($_GET['id'] ?? 0)));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'simpan_kop') {
        $k_baris1 = mb_substr(trim((string)($_POST['kop_baris_1'] ?? '')), 0, 150);
        $k_baris2 = mb_substr(trim((string)($_POST['kop_baris_2'] ?? '')), 0, 150);
        $k_baris3 = mb_substr(trim((string)($_POST['kop_baris_3'] ?? '')), 0, 150);
        $k_alamat = mb_substr(trim((string)($_POST['kop_alamat'] ?? '')), 0, 255);
        $k_kontak = mb_substr(trim((string)($_POST['kop_kontak'] ?? '')), 0, 200);
        $k_kode    = mb_substr(trim((string)($_POST['kode_klasifikasi'] ?? '400.3.5')), 0, 30) ?: '400.3.5';
        $k_standar = trim((string)($_POST['standar_kode'] ?? 'permendagri_83'));
        if (!isset($kode_standards[$k_standar])) $k_standar = 'permendagri_83';
        $k_npsn    = preg_replace('/[^A-Za-z0-9.\-]/', '', mb_substr(trim((string)($_POST['npsn_nomor'] ?? '')), 0, 30));
        if ($k_npsn === '') $k_npsn = (string)($kop['npsn_nomor'] ?? '20201005');
        $k_awal    = max(1, min(9999, (int)($_POST['nomor_awal_tahun'] ?? 1)));
        $k_sing    = mb_substr(trim((string)($_POST['singkatan_instansi'] ?? '')), 0, 40) ?: 'SEKOLAH';
        $k_tempat = mb_substr(trim((string)($_POST['tempat_ttd'] ?? '')), 0, 100);
        $k_kepsek = mb_substr(trim((string)($_POST['kepala_sekolah'] ?? '')), 0, 150);
        $k_nip    = mb_substr(trim((string)($_POST['nip_kepala'] ?? '')), 0, 60);

        $logo_kiri = $kop['logo_kiri'] ?? '';
        $logo_kanan = $kop['logo_kanan'] ?? '';
        if (!empty($_POST['hapus_logo_kiri'])) $logo_kiri = '';
        if (!empty($_POST['hapus_logo_kanan'])) $logo_kanan = '';

        $upErr = '';
        $newL = surat_handle_logo_upload('logo_kiri', 'kop_kiri', $school_id, $upErr);
        if ($newL !== null) $logo_kiri = $newL;
        if ($upErr === '') {
            $newR = surat_handle_logo_upload('logo_kanan', 'kop_kanan', $school_id, $upErr);
            if ($newR !== null) $logo_kanan = $newR;
        }

        if ($upErr !== '') {
            $pesan = $upErr;
            $tipe = 'error';
        } elseif ($k_baris3 === '') {
            $pesan = 'Nama Sekolah pada KOP wajib diisi.';
            $tipe = 'error';
        } else {
            try {
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO surat_setting (school_id, kop_baris_1, kop_baris_2, kop_baris_3, kop_alamat, kop_kontak, kode_klasifikasi, standar_kode, npsn_nomor, nomor_awal_tahun, singkatan_instansi, tempat_ttd, kepala_sekolah, nip_kepala, logo_kiri, logo_kanan)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       kop_baris_1 = VALUES(kop_baris_1),
                       kop_baris_2 = VALUES(kop_baris_2),
                       kop_baris_3 = VALUES(kop_baris_3),
                       kop_alamat = VALUES(kop_alamat),
                       kop_kontak = VALUES(kop_kontak),
                       kode_klasifikasi = VALUES(kode_klasifikasi),
                       standar_kode = VALUES(standar_kode),
                       npsn_nomor = VALUES(npsn_nomor),
                       nomor_awal_tahun = VALUES(nomor_awal_tahun),
                       singkatan_instansi = VALUES(singkatan_instansi),
                       tempat_ttd = VALUES(tempat_ttd),
                       kepala_sekolah = VALUES(kepala_sekolah),
                       nip_kepala = VALUES(nip_kepala),
                       logo_kiri = VALUES(logo_kiri),
                       logo_kanan = VALUES(logo_kanan)"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'issssssssissssss', $school_id, $k_baris1, $k_baris2, $k_baris3, $k_alamat, $k_kontak, $k_kode, $k_standar, $k_npsn, $k_awal, $k_sing, $k_tempat, $k_kepsek, $k_nip, $logo_kiri, $logo_kanan);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = 'Pengaturan KOP & Penandatangan Surat berhasil disimpan.';
                        $tipe = 'success';
                        $kop = surat_get_kop($koneksi, $school_id, $school_ctx);
                    } else {
                        $pesan = 'Gagal menyimpan pengaturan KOP.';
                        $tipe = 'error';
                    }
                    mysqli_stmt_close($st);
                }
            } catch (Throwable $e) {
                error_log('[surat/index simpan_kop] ' . $e->getMessage());
                $pesan = 'Terjadi kesalahan saat menyimpan pengaturan KOP.';
                $tipe = 'error';
            }
        }
    } elseif ($aksi === 'simpan_surat') {
        $jenis = trim((string)($_POST['jenis_surat'] ?? 'sk_aktif'));
        if (!isset($catalog[$jenis])) $jenis = 'sk_aktif';
        $nomor = mb_substr(trim((string)($_POST['nomor_surat'] ?? '')), 0, 120);
        $tgl   = trim((string)($_POST['tanggal_surat'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = date('Y-m-d');
        $perihal = mb_substr(trim((string)($_POST['perihal'] ?? $catalog[$jenis]['perihal'])), 0, 255);
        $kepada  = mb_substr(trim((string)($_POST['kepada'] ?? '')), 0, 255);
        $sid_val = max(0, (int)($_POST['id_siswa'] ?? 0));
        $gid_val = max(0, (int)($_POST['id_guru'] ?? 0));
        $kid_val = max(0, (int)($_POST['id_kelas'] ?? 0));
        $uid_by  = (int)($_SESSION['user_id'] ?? 0);

        $payload = [
            'jenis_surat'   => $jenis,
            'judul_surat'   => trim((string)($_POST['judul_surat'] ?? $catalog[$jenis]['judul'])),
            'format_surat'  => trim((string)($_POST['format_surat'] ?? $catalog[$jenis]['format'])),
            'kertas'        => in_array(($_POST['kertas'] ?? 'A4'), ['A4', 'F4'], true) ? $_POST['kertas'] : 'A4',
            'nomor_surat'   => $nomor,
            'tanggal_surat' => $tgl,
            'perihal'       => $perihal,
            'lampiran'      => trim((string)($_POST['lampiran'] ?? '-')),
            'kepada'        => $kepada,
            'di_tempat'     => trim((string)($_POST['di_tempat'] ?? 'Tempat')),
            'keperluan'     => trim((string)($_POST['keperluan'] ?? '')),
            'isi_pembuka'   => trim((string)($_POST['isi_pembuka'] ?? '')),
            'isi_penutup'   => trim((string)($_POST['isi_penutup'] ?? '')),
            'tembusan'      => trim((string)($_POST['tembusan'] ?? '')),
            'id_siswa'      => $sid_val,
            'id_guru'       => $gid_val,
            'id_kelas'      => $kid_val,
            'bio_nama'      => trim((string)($_POST['bio_nama'] ?? '')),
            'bio_nis'       => trim((string)($_POST['bio_nis'] ?? '')),
            'bio_ttl'       => trim((string)($_POST['bio_ttl'] ?? '')),
            'bio_jk'        => trim((string)($_POST['bio_jk'] ?? '')),
            'bio_kelas'     => trim((string)($_POST['bio_kelas'] ?? '')),
            'bio_ortu'      => trim((string)($_POST['bio_ortu'] ?? '')),
            'bio_alamat'    => trim((string)($_POST['bio_alamat'] ?? '')),
            'bio_nip'       => trim((string)($_POST['bio_nip'] ?? '')),
            'bio_jabatan'   => trim((string)($_POST['bio_jabatan'] ?? '')),
            'acara_hari'    => trim((string)($_POST['acara_hari'] ?? '')),
            'acara_waktu'   => trim((string)($_POST['acara_waktu'] ?? '')),
            'acara_tempat'  => trim((string)($_POST['acara_tempat'] ?? '')),
            'acara_materi'  => trim((string)($_POST['acara_materi'] ?? '')),
            'sppd_subjudul'       => trim((string)($_POST['sppd_subjudul'] ?? '')),
            'sppd_pejabat'        => trim((string)($_POST['sppd_pejabat'] ?? '')),
            'sppd_pangkat'        => trim((string)($_POST['sppd_pangkat'] ?? '')),
            'sppd_instansi'       => trim((string)($_POST['sppd_instansi'] ?? '')),
            'sppd_maksud'         => trim((string)($_POST['sppd_maksud'] ?? '')),
            'sppd_tujuan'         => trim((string)($_POST['sppd_tujuan'] ?? '')),
            'sppd_tgl_berangkat'  => trim((string)($_POST['sppd_tgl_berangkat'] ?? $tgl)),
            'sppd_tgl_kembali'    => trim((string)($_POST['sppd_tgl_kembali'] ?? $tgl)),
            'sppd_lama'           => trim((string)($_POST['sppd_lama'] ?? '')),
            'sppd_biaya'          => trim((string)($_POST['sppd_biaya'] ?? '')),
            'sppd_ket_lain'       => trim((string)($_POST['sppd_ket_lain'] ?? '')),
            'sppd_cetak_belakang' => !empty($_POST['sppd_cetak_belakang']) ? '1' : '0',
            'sppd_mode_belakang'  => trim((string)($_POST['sppd_mode_belakang'] ?? 'auto_dates')),
            'sppd_skip_minggu'    => !empty($_POST['sppd_skip_minggu']) ? '1' : '0',
            'sppd_jml_baris'      => max(2, min(15, (int)($_POST['sppd_jml_baris'] ?? 3))),
            'sppd_pejabat_tujuan' => trim((string)($_POST['sppd_pejabat_tujuan'] ?? '')),
            'sppd_nama_tujuan'    => trim((string)($_POST['sppd_nama_tujuan'] ?? '')),
            'sppd_nip_tujuan'     => trim((string)($_POST['sppd_nip_tujuan'] ?? '')),
            'sppd_ttd_kanan_mode' => trim((string)($_POST['sppd_ttd_kanan_mode'] ?? 'kepsek_i_akhir')),
            'sppd_rute_harian'    => trim((string)($_POST['sppd_rute_harian'] ?? 'pp_sekolah')),
            'sk_tentang'          => trim((string)($_POST['sk_tentang'] ?? '')),
            'sk_menimbang'        => trim((string)($_POST['sk_menimbang'] ?? '')),
            'sk_mengingat'        => trim((string)($_POST['sk_mengingat'] ?? '')),
            'sk_memperhatikan'    => trim((string)($_POST['sk_memperhatikan'] ?? '')),
            'sk_kesatu'           => trim((string)($_POST['sk_kesatu'] ?? '')),
            'sk_kedua'            => trim((string)($_POST['sk_kedua'] ?? '')),
            'sk_ketiga'           => trim((string)($_POST['sk_ketiga'] ?? '')),
            'sk_keempat'          => trim((string)($_POST['sk_keempat'] ?? '')),
        ];

        if (strpos((string)$payload['format_surat'], 'bmd_') === 0) {
            $bmdDefaults = surat_bmd_field_defaults($kop, $school_ctx, $tgl);
            $payload = array_merge($payload, surat_bmd_extract_post($_POST, $bmdDefaults));
        }

        if ($jenis === 'sppd') {
            if ($payload['sppd_maksud'] !== '') {
                $perihal = mb_substr($payload['sppd_maksud'], 0, 255);
                $payload['perihal'] = $perihal;
            }
            $tujuanRingkas = trim($payload['bio_nama'] . ($payload['sppd_tujuan'] !== '' ? ' (' . $payload['sppd_tujuan'] . ')' : ''));
            if ($tujuanRingkas !== '') {
                $kepada = mb_substr($tujuanRingkas, 0, 255);
                $payload['kepada'] = $kepada;
            }
        } elseif (($payload['format_surat'] ?? '') === 'keputusan') {
            if ($payload['sk_tentang'] !== '') {
                $perihal = mb_substr('SK ' . $payload['sk_tentang'], 0, 255);
                $payload['perihal'] = $perihal;
            }
            if (($catalog[$jenis]['target'] ?? '') === 'guru' && $payload['bio_nama'] !== '') {
                $kepada = mb_substr($payload['bio_nama'], 0, 255);
                $payload['kepada'] = $kepada;
            }
        }

        if ($nomor === '') {
            $nomor = surat_next_number($koneksi, $school_id, $kop, $tgl, $jenis);
            $payload['nomor_surat'] = $nomor;
        }
        $data_json = json_encode($payload, JSON_UNESCAPED_UNICODE);

        try {
            if ($loaded_surat_id > 0) {
                $sch_ar = surat_school_where('', $school_id);
                $st = mysqli_prepare(
                    $koneksi,
                    "UPDATE surat_arsip
                     SET jenis_surat=?, nomor_surat=?, perihal=?, tanggal_surat=?, kepada=?, id_siswa=NULLIF(?,0), id_guru=NULLIF(?,0), id_kelas=NULLIF(?,0), data_json=?
                     WHERE id_surat=? AND $sch_ar LIMIT 1"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'sssssiiisi', $jenis, $nomor, $perihal, $tgl, $kepada, $sid_val, $gid_val, $kid_val, $data_json, $loaded_surat_id);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = "Surat nomor {$nomor} berhasil diperbarui di Arsip Surat.";
                        $tipe = 'success';
                    } else {
                        $pesan = 'Gagal memperbarui surat.';
                        $tipe = 'error';
                    }
                    mysqli_stmt_close($st);
                }
            } else {
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO surat_arsip (school_id, jenis_surat, nomor_surat, perihal, tanggal_surat, kepada, id_siswa, id_guru, id_kelas, data_json, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, NULLIF(?,0), NULLIF(?,0), NULLIF(?,0), ?, NULLIF(?,0))"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'isssssiiisi', $school_id, $jenis, $nomor, $perihal, $tgl, $kepada, $sid_val, $gid_val, $kid_val, $data_json, $uid_by);
                    if (mysqli_stmt_execute($st)) {
                        $loaded_surat_id = (int)mysqli_insert_id($koneksi);
                        $pesan = "Surat nomor {$nomor} berhasil disimpan ke Arsip Surat.";
                        $tipe = 'success';
                    } else {
                        $pesan = 'Gagal menyimpan surat ke database.';
                        $tipe = 'error';
                    }
                    mysqli_stmt_close($st);
                }
            }
        } catch (Throwable $e) {
            error_log('[surat/index simpan_surat] ' . $e->getMessage());
            $pesan = 'Terjadi kesalahan saat menyimpan surat.';
            $tipe = 'error';
        }
    } elseif ($aksi === 'hapus_surat') {
        $del_id = max(0, (int)($_POST['del_id_surat'] ?? 0));
        if ($del_id > 0) {
            try {
                $sch_ar = surat_school_where('', $school_id);
                $st = mysqli_prepare($koneksi, "DELETE FROM surat_arsip WHERE id_surat=? AND $sch_ar LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $del_id);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = 'Arsip surat berhasil dihapus.';
                        $tipe = 'success';
                        if ($loaded_surat_id === $del_id) $loaded_surat_id = 0;
                    } else {
                        $pesan = 'Gagal menghapus arsip surat.';
                        $tipe = 'error';
                    }
                    mysqli_stmt_close($st);
                }
            } catch (Throwable $e) {
                error_log('[surat/index hapus_surat] ' . $e->getMessage());
                $pesan = 'Terjadi kendala saat menghapus arsip surat.';
                $tipe = 'error';
            }
        }
    }
}

/* Muat data Siswa, Guru, Kelas untuk Auto-Fill */
$sch_s = surat_school_where('s', $school_id);
$sch_k = surat_school_where('', $school_id);

$kelas_list = [];
try {
    $qk = @mysqli_query($koneksi, "SELECT id_kelas, nama_kelas, tingkat FROM kelas WHERE status='Aktif' AND $sch_k ORDER BY tingkat ASC, nama_kelas ASC");
    if ($qk) {
        while ($r = mysqli_fetch_assoc($qk)) {
            $r['label'] = function_exists('sicibu_format_kelas') ? sicibu_format_kelas((string)$r['nama_kelas']) : (string)$r['nama_kelas'];
            $kelas_list[] = $r;
        }
    }
} catch (Throwable $e) {}

$siswa_list = [];
try {
    $scols = [];
    $qsc = @mysqli_query($koneksi, "SHOW COLUMNS FROM siswa");
    if ($qsc) while ($c = mysqli_fetch_assoc($qsc)) $scols[$c['Field']] = true;
    $wantCols = ['id_siswa', 'nis', 'nisn', 'nama_siswa', 'jenis_kelamin', 'tempat_lahir', 'tanggal_lahir', 'alamat', 'nama_ayah', 'nama_ibu', 'nama_wali', 'id_kelas', 'status_siswa'];
    $selParts = [];
    foreach ($wantCols as $wc) {
        if (isset($scols[$wc])) $selParts[] = "s.`$wc`";
    }
    if ($selParts) {
        $qs = @mysqli_query(
            $koneksi,
            "SELECT " . implode(', ', $selParts) . ", k.nama_kelas
             FROM siswa s
             LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
             WHERE $sch_s AND s.status_siswa IN ('Aktif','Mutasi','Lulus')
             ORDER BY (s.status_siswa='Aktif') DESC, k.tingkat ASC, k.nama_kelas ASC, s.nama_siswa ASC"
        );
        if ($qs) {
            while ($r = mysqli_fetch_assoc($qs)) {
                $kLbl = !empty($r['nama_kelas']) ? (function_exists('sicibu_format_kelas') ? sicibu_format_kelas((string)$r['nama_kelas']) : (string)$r['nama_kelas']) : '-';
                $ttlDate = (!empty($r['tanggal_lahir']) && $r['tanggal_lahir'] !== '0000-00-00') ? surat_tgl_indo((string)$r['tanggal_lahir']) : '';
                $ttlTxt = trim((string)($r['tempat_lahir'] ?? ''));
                if ($ttlTxt !== '' && $ttlDate !== '') $ttlFull = $ttlTxt . ', ' . $ttlDate;
                elseif ($ttlDate !== '') $ttlFull = $ttlDate;
                else $ttlFull = $ttlTxt ?: '-';

                $jkTxt = ($r['jenis_kelamin'] ?? '') === 'P' ? 'Perempuan' : (($r['jenis_kelamin'] ?? '') === 'L' ? 'Laki-laki' : '-');
                $ortuTxt = trim((string)($r['nama_ayah'] ?? ''));
                if ($ortuTxt === '') $ortuTxt = trim((string)($r['nama_ibu'] ?? ''));
                if ($ortuTxt === '') $ortuTxt = trim((string)($r['nama_wali'] ?? ''));

                $siswa_list[] = [
                    'id'     => (int)$r['id_siswa'],
                    'id_kls' => (int)($r['id_kelas'] ?? 0),
                    'nama'   => (string)($r['nama_siswa'] ?? ''),
                    'nis'    => trim((string)($r['nis'] ?? '')),
                    'nisn'   => trim((string)($r['nisn'] ?? '')),
                    'ttl'    => $ttlFull,
                    'jk'     => $jkTxt,
                    'kelas'  => $kLbl,
                    'ortu'   => $ortuTxt ?: '-',
                    'alamat' => trim((string)($r['alamat'] ?? '')) ?: '-',
                    'status' => (string)($r['status_siswa'] ?? 'Aktif'),
                ];
            }
        }
    }
} catch (Throwable $e) {
    error_log('[surat/index siswa] ' . $e->getMessage());
}

$guru_list = [];
try {
    $gcols = [];
    $qgc = @mysqli_query($koneksi, "SHOW COLUMNS FROM guru");
    if ($qgc) while ($c = mysqli_fetch_assoc($qgc)) $gcols[$c['Field']] = true;
    $hasNuptk = isset($gcols['nuptk']);
    $selGuru = "id_guru, nip, " . ($hasNuptk ? "nuptk, " : "") . "nama, jabatan, jenis_ptk";
    $qg = @mysqli_query($koneksi, "SELECT $selGuru FROM guru WHERE status='Aktif' AND $sch_k ORDER BY nama ASC");
    if ($qg) {
        while ($r = mysqli_fetch_assoc($qg)) {
            $nipRaw = trim((string)($r['nip'] ?? ''));
            $nuptkRaw = trim((string)($r['nuptk'] ?? ''));
            $nipDisp = $nipRaw !== '' ? $nipRaw : ($nuptkRaw !== '' ? $nuptkRaw : '-');
            $guru_list[] = [
                'id'      => (int)$r['id_guru'],
                'nama'    => (string)($r['nama'] ?? ''),
                'nip'     => $nipDisp,
                'nuptk'   => $nuptkRaw ?: '-',
                'jabatan' => trim((string)($r['jabatan'] ?? $r['jenis_ptk'] ?? 'Guru')) ?: 'Guru',
            ];
        }
    }
} catch (Throwable $e) {
    error_log('[surat/index guru] ' . $e->getMessage());
}

/* Muat Arsip Surat */
$arsip_list = [];
$arsip_years = [];
$loaded_row = null;
try {
    $sch_a = surat_school_where('', $school_id);
    $qa = @mysqli_query($koneksi, "SELECT id_surat, jenis_surat, nomor_surat, perihal, tanggal_surat, kepada, data_json, created_at FROM surat_arsip WHERE $sch_a ORDER BY id_surat DESC LIMIT 500");
    if ($qa) {
        while ($r = mysqli_fetch_assoc($qa)) {
            if ($loaded_surat_id > 0 && (int)$r['id_surat'] === $loaded_surat_id) {
                $loaded_row = $r;
            }
            $yr = substr((string)($r['tanggal_surat'] ?? ''), 0, 4);
            if (preg_match('/^\d{4}$/', $yr)) {
                $arsip_years[$yr] = true;
            }
            $arsip_list[] = $r;
        }
    }
} catch (Throwable $e) {
    error_log('[surat/index arsip] ' . $e->getMessage());
}
$arsip_years[date('Y')] = true;
$arsip_year_list = array_keys($arsip_years);
rsort($arsip_year_list, SORT_STRING);

/* Tentukan state awal form & pratinjau */
$initData = null;
if ($loaded_row && !empty($loaded_row['data_json'])) {
    $dec = json_decode((string)$loaded_row['data_json'], true);
    if (is_array($dec)) $initData = $dec;
}

$defJenis = ($initData['jenis_surat'] ?? ($_GET['jenis'] ?? 'sk_aktif'));
if (!isset($catalog[$defJenis])) $defJenis = 'sk_aktif';
$defCat = $catalog[$defJenis];
$defTanggal = $initData['tanggal_surat'] ?? date('Y-m-d');
$nextNomor = surat_next_number($koneksi, $school_id, $kop, $defTanggal, $defJenis);

$firstSiswa = $siswa_list[0] ?? ['id' => 0, 'id_kls' => 0, 'nama' => '', 'nis' => '-', 'nisn' => '-', 'ttl' => '-', 'jk' => '-', 'kelas' => '-', 'ortu' => '-', 'alamat' => '-'];
$firstGuru  = $guru_list[0] ?? ['id' => 0, 'nama' => '', 'nip' => '-', 'nuptk' => '-', 'jabatan' => 'Guru'];
$defSppdStart = $initData['sppd_tgl_berangkat'] ?? $defTanggal;
$defSppdEnd   = $initData['sppd_tgl_kembali'] ?? $defSppdStart;

$formState = [
    'id_surat'      => $loaded_row ? (int)$loaded_row['id_surat'] : 0,
    'jenis_surat'   => $defJenis,
    'judul_surat'   => $initData['judul_surat'] ?? $defCat['judul'],
    'format_surat'  => $initData['format_surat'] ?? $defCat['format'],
    'kertas'        => $initData['kertas'] ?? 'A4',
    'nomor_surat'   => $initData['nomor_surat'] ?? $nextNomor,
    'tanggal_surat' => $defTanggal,
    'perihal'       => $initData['perihal'] ?? $defCat['perihal'],
    'lampiran'      => $initData['lampiran'] ?? '-',
    'kepada'        => $initData['kepada'] ?? ($defCat['kepada_default'] ?? ''),
    'di_tempat'     => $initData['di_tempat'] ?? 'Tempat',
    'keperluan'     => $initData['keperluan'] ?? $defCat['keperluan_default'],
    'isi_pembuka'   => $initData['isi_pembuka'] ?? '',
    'isi_penutup'   => $initData['isi_penutup'] ?? '',
    'tembusan'      => $initData['tembusan'] ?? '',
    'id_siswa'      => (int)($initData['id_siswa'] ?? ($firstSiswa['id'] ?? 0)),
    'id_guru'       => (int)($initData['id_guru'] ?? ($firstGuru['id'] ?? 0)),
    'id_kelas'      => (int)($initData['id_kelas'] ?? 0),
    'bio_nama'      => $initData['bio_nama'] ?? ($defCat['target'] === 'guru' ? $firstGuru['nama'] : $firstSiswa['nama']),
    'bio_nis'       => $initData['bio_nis'] ?? (($firstSiswa['nisn'] ?: '-') . ' / ' . ($firstSiswa['nis'] ?: '-')),
    'bio_ttl'       => $initData['bio_ttl'] ?? $firstSiswa['ttl'],
    'bio_jk'        => $initData['bio_jk'] ?? $firstSiswa['jk'],
    'bio_kelas'     => $initData['bio_kelas'] ?? $firstSiswa['kelas'],
    'bio_ortu'      => $initData['bio_ortu'] ?? $firstSiswa['ortu'],
    'bio_alamat'    => $initData['bio_alamat'] ?? $firstSiswa['alamat'],
    'bio_nip'       => $initData['bio_nip'] ?? $firstGuru['nip'],
    'bio_jabatan'   => $initData['bio_jabatan'] ?? $firstGuru['jabatan'],
    'acara_hari'    => $initData['acara_hari'] ?? (surat_hari_indo(date('Y-m-d', strtotime('+2 days'))) . ', ' . surat_tgl_indo(date('Y-m-d', strtotime('+2 days')))),
    'acara_waktu'   => $initData['acara_waktu'] ?? '08.00 WIB s.d. selesai',
    'acara_tempat'  => $initData['acara_tempat'] ?? ($kop['kop_baris_3'] ?? 'SDN Ciburayut 01'),
    'acara_materi'  => $initData['acara_materi'] ?? $defCat['keperluan_default'],
    'sppd_subjudul'       => $initData['sppd_subjudul'] ?? '',
    'sppd_pejabat'        => $initData['sppd_pejabat'] ?? ('Kepala Sekolah ' . ($kop['kop_baris_3'] ?: 'SDN Ciburayut 01')),
    'sppd_pangkat'        => $initData['sppd_pangkat'] ?? ($firstGuru['jabatan'] ?: 'Guru'),
    'sppd_instansi'       => $initData['sppd_instansi'] ?? ($kop['kop_baris_3'] ?: 'SDN Ciburayut 01'),
    'sppd_maksud'         => $initData['sppd_maksud'] ?? 'Mengikuti kegiatan kedinasan / pelatihan / rapat kerja',
    'sppd_tujuan'         => $initData['sppd_tujuan'] ?? 'Dinas Pendidikan / Lokasi Kegiatan',
    'sppd_tgl_berangkat'  => $defSppdStart,
    'sppd_tgl_kembali'    => $defSppdEnd,
    'sppd_lama'           => $initData['sppd_lama'] ?? ('1 hari, tanggal ' . surat_tgl_indo($defSppdStart)),
    'sppd_biaya'          => $initData['sppd_biaya'] ?? 'BOS / APBN / Panitia Penyelenggara',
    'sppd_ket_lain'       => $initData['sppd_ket_lain'] ?? 'Peserta hadir penuh sesuai jadwal kegiatan',
    'sppd_cetak_belakang' => $initData['sppd_cetak_belakang'] ?? '1',
    'sppd_mode_belakang'  => $initData['sppd_mode_belakang'] ?? 'auto_dates',
    'sppd_skip_minggu'    => $initData['sppd_skip_minggu'] ?? '1',
    'sppd_jml_baris'      => (int)($initData['sppd_jml_baris'] ?? 3),
    'sppd_pejabat_tujuan' => $initData['sppd_pejabat_tujuan'] ?? 'Pejabat / Panitia Tujuan',
    'sppd_nama_tujuan'    => $initData['sppd_nama_tujuan'] ?? '',
    'sppd_nip_tujuan'     => $initData['sppd_nip_tujuan'] ?? '',
    'sppd_ttd_kanan_mode' => $initData['sppd_ttd_kanan_mode'] ?? 'kepsek_i_akhir',
    'sppd_rute_harian'    => $initData['sppd_rute_harian'] ?? 'pp_sekolah',
    'sk_tentang'          => $initData['sk_tentang'] ?? ($defCat['sk_tentang'] ?? ''),
    'sk_menimbang'        => $initData['sk_menimbang'] ?? ($defCat['sk_menimbang'] ?? ''),
    'sk_mengingat'        => $initData['sk_mengingat'] ?? ($defCat['sk_mengingat'] ?? ''),
    'sk_memperhatikan'    => $initData['sk_memperhatikan'] ?? ($defCat['sk_memperhatikan'] ?? ''),
    'sk_kesatu'           => $initData['sk_kesatu'] ?? ($defCat['sk_kesatu'] ?? ''),
    'sk_kedua'            => $initData['sk_kedua'] ?? ($defCat['sk_kedua'] ?? ''),
    'sk_ketiga'           => $initData['sk_ketiga'] ?? ($defCat['sk_ketiga'] ?? ''),
    'sk_keempat'          => $initData['sk_keempat'] ?? ($defCat['sk_keempat'] ?? ''),
];
foreach (surat_bmd_field_defaults($kop, $school_ctx, $defTanggal) as $bmdK => $bmdV) {
    $formState[$bmdK] = $initData[$bmdK] ?? $bmdV;
}

$logo_kiri_url  = (!empty($kop['logo_kiri']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kiri'], '/'))) ? ('/absensi_sd/' . ltrim($kop['logo_kiri'], '/')) : '';
$logo_kanan_url = (!empty($kop['logo_kanan']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kanan'], '/'))) ? ('/absensi_sd/' . ltrim($kop['logo_kanan'], '/')) : '';

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>
<style id="suratPageStyle">
.sr-wrap { max-width: 1520px; margin: 0 auto; }
.sr-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 16px; }
.sr-head h1 { margin: 0 0 4px; font-size: 25px; font-weight: 800; color: var(--play-text, #17233c); }
.sr-head p { margin: 0; font-size: 13.5px; color: var(--play-muted, #475569); }
.sr-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 40px; padding: 0 16px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13px; cursor: pointer; text-decoration: none; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); white-space: nowrap; }
.sr-btn.save { background: linear-gradient(135deg, #10b981, #059669); }
.sr-btn.print { background: linear-gradient(135deg, #6366f1, #8b5cf6); }
.sr-btn.muted { background: rgba(148,163,184,0.20); color: var(--play-text, #334155); border: 1px solid var(--play-row-border, #cbd5e1); }
.sr-btn.danger { background: rgba(239,68,68,0.16); color: #dc2626; border: 1px solid rgba(239,68,68,0.34); height: 32px; padding: 0 11px; font-size: 12px; }
.sr-alert { padding: 12px 15px; border-radius: 14px; margin-bottom: 14px; font-weight: 600; font-size: 13.5px; }
.sr-alert.success { background: #dcfce7; color: #166534; }
.sr-alert.error { background: #ffe4e6; color: #be123c; }

.sr-tpl-panel { background: var(--play-glass, #fff); border: 1px solid var(--play-border, rgba(148,163,184,0.28)); border-radius: 16px; padding: 14px 16px; margin-bottom: 16px; box-shadow: var(--play-shadow, 0 6px 20px rgba(15,35,70,.06)); }
.sr-cat-bar { display: flex; flex-wrap: wrap; gap: 7px; align-items: center; justify-content: space-between; margin-bottom: 10px; }
.sr-cat-tabs { display: flex; flex-wrap: wrap; gap: 6px; }
.sr-cat-tab { border: 1px solid var(--play-row-border, rgba(148,163,184,0.35)); background: rgba(148,163,184,0.10); color: var(--play-text, #1e293b); border-radius: 999px; padding: 6px 12px; font-size: 12px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; transition: all .15s ease; }
.sr-cat-tab:hover { border-color: var(--play-accent, #2563eb); }
.sr-cat-tab.active { background: var(--play-cta, #0f4c9c); color: #fff !important; border-color: transparent; }
.sr-tpl-search { width: 260px; max-width: 100%; min-height: 34px; padding: 5px 11px; border: 1px solid var(--play-row-border, #cbd5e1); border-radius: 999px; background: var(--play-input-bg, #fff); color: var(--play-text, #1e293b); font-size: 12.5px; box-sizing: border-box; }
.sr-tpl-bar { display: flex; flex-wrap: wrap; gap: 7px; max-height: 195px; overflow-y: auto; padding: 2px 2px 4px; }
.sr-tpl-btn { border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.35)); background: var(--play-glass, #fff); color: var(--play-text, #1e293b); border-radius: 999px; padding: 7px 13px; font-size: 12px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: all 0.15s ease; text-decoration: none; }
.sr-tpl-btn:hover { border-color: var(--play-accent, #2563eb); transform: translateY(-1px); }
.sr-tpl-btn.active { background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); color: #fff !important; border-color: transparent; box-shadow: 0 6px 16px rgba(2,132,199,0.28); }
.sr-tpl-badge-cnt { font-size: 10.5px; opacity: .78; font-weight: 600; }

/* Format SK Resmi Kepala Sekolah */
.sr-sk-head { text-align: center; margin: 10px 0 12px; color: #000; line-height: 1.35; }
.sr-sk-head .ttl { font-size: 12pt; font-weight: 700; text-transform: uppercase; }
.sr-sk-head .nom { font-size: 11pt; margin: 2px 0 6px; }
.sr-sk-head .tntg { font-size: 11pt; font-weight: 700; margin: 4px 0 2px; }
.sr-sk-head .subt { font-size: 11pt; font-weight: 700; text-transform: uppercase; max-width: 92%; margin: 0 auto 6px; }
.sr-sk-head .jbt { font-size: 11pt; font-weight: 700; text-transform: uppercase; margin-top: 4px; }
.sr-sk-tbl { width: 100%; border-collapse: collapse; font-size: 10.8pt; line-height: 1.38; color: #000; margin: 6px 0; }
.sr-sk-tbl td { padding: 2.5px 3px; vertical-align: top; color: #000; text-align: justify; white-space: pre-line; }
.sr-sk-tbl td.sk-lbl { width: 31mm; font-weight: 600; text-align: left; white-space: nowrap; }
.sr-sk-tbl td.sk-sep { width: 5mm; text-align: center; font-weight: 600; }
.sr-sk-decide { text-align: center; font-size: 11.5pt; font-weight: 700; letter-spacing: 0.6px; margin: 10px 0 6px; color: #000; }
.sr-sk-bio { margin: 4px 0 2px 6mm; width: calc(100% - 6mm); border-collapse: collapse; font-size: 10.5pt; }
.sr-sk-bio td { padding: 1px 3px; vertical-align: top; text-align: left; white-space: normal; }
.sr-sk-bio td.lbl { width: 34mm; }
.sr-sk-bio td.sep { width: 4mm; text-align: center; }

.sr-grid { display: grid; grid-template-columns: 450px minmax(0, 1fr); gap: 18px; align-items: start; margin-bottom: 20px; }
.sr-card { min-width: 0; background: var(--play-glass, #fff); border: 1px solid var(--play-border, rgba(148,163,184,0.28)); border-radius: 18px; padding: 20px; box-shadow: var(--play-shadow, 0 8px 25px rgba(15,35,70,.07)); }
.sr-card h2 { margin: 0 0 14px; font-size: 17.5px; font-weight: 800; color: var(--play-text, #17233c); }
.sr-field { margin-bottom: 11px; }
.sr-field label { display: block; font-size: 11.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.35px; color: var(--play-muted, #475569); margin-bottom: 4px; }
.sr-fc { width: 100%; min-height: 38px; padding: 7px 11px; border: 1px solid var(--play-row-border, #cbd5e1); border-radius: 10px; background: var(--play-input-bg, #fff); color: var(--play-text, #1e293b); font-size: 13px; box-sizing: border-box; font-family: inherit; }
.sr-ta { width: 100%; min-height: 78px; padding: 8px 11px; border: 1px solid var(--play-row-border, #cbd5e1); border-radius: 10px; background: var(--play-input-bg, #fff); color: var(--play-text, #1e293b); font-size: 13px; line-height: 1.45; box-sizing: border-box; font-family: inherit; resize: vertical; }
.sr-row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 9px; }
.sr-sec-title { font-size: 12px; font-weight: 800; color: var(--play-accent, #2563eb); text-transform: uppercase; letter-spacing: 0.4px; margin: 12px 0 8px; padding-top: 10px; border-top: 1px dashed var(--play-row-border, rgba(148,163,184,0.35)); }

/* Live Paper WYSIWYG Preview */
.sr-paper-outer { overflow-x: auto; padding: 8px; border-radius: 16px; background: rgba(15, 23, 42, 0.10); }
.sr-paper {
  width: 210mm;
  min-height: 297mm;
  margin: 0 auto;
  padding: 15mm 18mm;
  box-sizing: border-box;
  background: #ffffff !important;
  color: #000000 !important;
  font-family: 'Times New Roman', Times, serif !important;
  font-size: 11.5pt;
  line-height: 1.45;
  box-shadow: 0 18px 46px rgba(2, 6, 23, 0.25);
  border-radius: 4px;
}
.sr-paper.f4 { width: 215mm; min-height: 330mm; }
.sr-kop { display: grid; grid-template-columns: 22mm 1fr 22mm; align-items: center; gap: 8px; padding-bottom: 8px; border-bottom: 3px solid #000; position: relative; margin-bottom: 14px; }
.sr-kop::after { content: ""; position: absolute; left: 0; right: 0; bottom: -5px; border-bottom: 1px solid #000; }
.sr-kop-logo { width: 20mm; height: 20mm; display: flex; align-items: center; justify-content: center; }
.sr-kop-logo img { max-width: 20mm; max-height: 20mm; object-fit: contain; }
.sr-kop-text { text-align: center; color: #000; }
.sr-kop-1 { font-size: 12pt; font-weight: 700; letter-spacing: 0.3px; }
.sr-kop-2 { font-size: 12.5pt; font-weight: 700; letter-spacing: 0.3px; }
.sr-kop-3 { font-size: 15pt; font-weight: 800; letter-spacing: 0.5px; margin: 1px 0; }
.sr-kop-4 { font-size: 9.5pt; line-height: 1.3; }
.sr-kop-5 { font-size: 9pt; font-style: italic; }

.sr-title-blk { text-align: center; margin: 18px 0 14px; }
.sr-title-blk h3 { margin: 0; font-size: 13pt; font-weight: 700; text-decoration: underline; text-underline-offset: 3px; letter-spacing: 0.4px; }
.sr-title-blk .nom { font-size: 11pt; margin-top: 3px; }

.sr-dinas-hdr { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin: 14px 0 18px; }
.sr-dinas-meta { border-collapse: collapse; font-size: 11pt; }
.sr-dinas-meta td { padding: 1.5px 4px 1.5px 0; vertical-align: top; color: #000; }
.sr-dinas-to { width: 42%; font-size: 11pt; color: #000; }

.sr-p { margin: 0 0 11px; text-align: justify; white-space: pre-line; color: #000; }
.sr-bio-tbl { border-collapse: collapse; margin: 8px 0 14px 14mm; width: calc(100% - 14mm); font-size: 11.5pt; }
.sr-bio-tbl td { padding: 2.5px 4px; vertical-align: top; color: #000; }
.sr-bio-tbl td.lbl { width: 44mm; }
.sr-bio-tbl td.sep { width: 5mm; text-align: center; }

.sr-sign-wrap { margin-top: 22px; display: flex; justify-content: space-between; align-items: flex-end; gap: 20px; break-inside: avoid; page-break-inside: avoid; }
.sr-tembusan { font-size: 9.5pt; color: #000; white-space: pre-line; flex: 1; }
.sr-sign-box { width: 72mm; margin-left: auto; font-size: 11pt; color: #000; text-align: left; }
.sr-sign-space { height: 22mm; }

/* Format SPPD Halaman 1 & Lembar Belakang (I..N) */
#prevSppdBackContainer { display: none; flex-direction: column; gap: 18px; margin-top: 18px; }
.sr-sppd-head { text-align: center; margin: 10px 0 10px; color: #000; }
.sr-sppd-head .ttl { font-size: 12pt; font-weight: 700; letter-spacing: 0.3px; }
.sr-sppd-head .sub { font-size: 10.5pt; font-weight: 700; margin-top: 2px; }
.sr-sppd-head .nom { font-size: 10.5pt; margin-top: 2px; }
.sr-sppd-lead { font-size: 10.5pt; color: #000; margin: 8px 0 8px; line-height: 1.35; }
.sr-sppd-tbl { width: 100%; border-collapse: collapse; font-size: 10.5pt; color: #000; table-layout: fixed; }
.sr-sppd-tbl th, .sr-sppd-tbl td { border: 1px solid #000; padding: 5px 8px; vertical-align: top; color: #000; line-height: 1.35; word-wrap: break-word; }
.sr-sppd-tbl thead th { background: #f1f5f9; font-weight: 700; text-align: left; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.sr-sppd-tbl th:first-child, .sr-sppd-tbl td:first-child { width: 41%; }
.sr-sppd-sign { margin-top: 16px; width: 70mm; margin-left: auto; font-size: 10.5pt; color: #000; text-align: left; break-inside: avoid; page-break-inside: avoid; line-height: 1.35; }
.sr-sppd-sign .sp { height: 17mm; }

.sr-paper.sr-sppd-back { padding: 13mm 16mm; font-size: 10pt; line-height: 1.3; }
.sr-sppd-sec { border-bottom: 1px solid #000; padding: 6px 0 7px; break-inside: avoid; page-break-inside: avoid; color: #000; }
.sr-sppd-sec-title { font-weight: 700; margin-bottom: 3px; font-size: 10pt; }
.sr-sppd-cols { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; align-items: start; }
.sr-sppd-mini { width: 100%; border-collapse: collapse; font-size: 9.8pt; color: #000; }
.sr-sppd-mini td { padding: 1px 2px; vertical-align: top; line-height: 1.28; color: #000; }
.sr-sppd-mini td.lbl { width: 32mm; }
.sr-sppd-mini td.sep { width: 4mm; text-align: center; }
.sr-sppd-back-sign { margin-top: 3px; font-size: 9.8pt; line-height: 1.28; color: #000; }
.sr-sppd-back-sign .gap { height: 11mm; }
.sr-sppd-verify-wrap { margin-top: 10px; border-bottom: 1px solid #000; padding-bottom: 8px; break-inside: avoid; page-break-inside: avoid; color: #000; }
.sr-sppd-verify-box { width: 82mm; margin-left: auto; font-size: 9.8pt; line-height: 1.32; color: #000; }
.sr-sppd-verify-box .gap { height: 13mm; }

/* Arsip & Modal */
.sr-table-wrap { overflow-x: auto; border-radius: 12px; border: 1px solid var(--play-row-border, #e2e8f0); }
.sr-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.sr-table th, .sr-table td { border-bottom: 1px solid var(--play-row-border, #e2e8f0); padding: 9px 10px; text-align: left; color: var(--play-text, #1e293b); }
.sr-table th { background: var(--play-th-bg, #f8fafc); font-size: 11px; text-transform: uppercase; font-weight: 800; }

.sr-modal { display: none; position: fixed; inset: 0; z-index: 1350; background: rgba(6, 13, 26, 0.72); backdrop-filter: blur(8px); align-items: center; justify-content: center; padding: 14px; }
.sr-modal.open { display: flex; }
.sr-modal-card { width: min(740px, 100%); max-height: 90vh; overflow-y: auto; padding: 22px; border-radius: 20px; background: var(--play-glass-strong, #fff); border: 1.5px solid var(--play-border, rgba(148,163,184,0.3)); box-shadow: 0 24px 64px rgba(2,6,23,0.75); color: var(--play-text, #1e293b); }
html[data-theme="cyber"] .sr-modal-card, html[data-ui-theme="cyber"] .sr-modal-card,
html[data-theme="neon"] .sr-modal-card, html[data-ui-theme="neon"] .sr-modal-card { background: rgba(15, 28, 48, 0.97) !important; border-color: rgba(0, 229, 255, 0.42) !important; color: #f8fafc !important; }
html[data-theme="cyber"] .sr-btn.danger, html[data-ui-theme="cyber"] .sr-btn.danger,
html[data-theme="neon"] .sr-btn.danger, html[data-ui-theme="neon"] .sr-btn.danger { background: rgba(239,68,68,0.22); color: #fecaca; border-color: rgba(248,113,113,0.45); }

@media (max-width: 1180px) { .sr-grid { grid-template-columns: 1fr; } }
@media (max-width: 560px) { .sr-row2 { grid-template-columns: 1fr; } .sr-tpl-search { width: 100%; } }
@media print {
  @page { size: A4 portrait; margin: 0; }
  html, body { background: #fff !important; color: #000 !important; margin: 0 !important; padding: 0 !important; }
  .sidebar, .mobile-menu-toggle, .sidebar-overlay, .playful-orbs, .page-nav-bar, .top-right-tools, .app-toast-wrap, .no-print, .sr-modal { display: none !important; }
  .main-content { margin: 0 !important; padding: 0 !important; background: #fff !important; }
  .sr-wrap { max-width: none !important; margin: 0 !important; padding: 0 !important; }
  .sr-grid { display: block !important; margin: 0 !important; }
  .sr-card.preview-host { border: 0 !important; box-shadow: none !important; background: #fff !important; padding: 0 !important; margin: 0 !important; }
  .sr-paper-outer { padding: 0 !important; background: #fff !important; overflow: visible !important; }
  .sr-paper { width: 100% !important; min-height: 0 !important; padding: 13mm 17mm !important; box-shadow: none !important; border-radius: 0 !important; margin: 0 !important; }
  .sr-paper.sr-has-back { page-break-after: always !important; break-after: page !important; }
  #prevSppdBackContainer { display: block !important; margin-top: 0 !important; }
  .sr-paper.sr-sppd-back { padding: 13mm 16mm !important; page-break-after: always !important; break-after: page !important; }
  .sr-paper.sr-sppd-back:last-child { page-break-after: auto !important; break-after: auto !important; }
}
</style>
<?php surat_bmd_render_styles(); ?>
<style id="suratDynamicPageSize"></style>

<main class="main-content">
<div class="sr-wrap">
    <div class="sr-head no-print">
        <div>
            <h1>✉️ Pembuat Surat Resmi Sekolah</h1>
            <p>Pusat tata naskah dinas SD lengkap (<?= count($catalog); ?> template surat resmi + Piagam): Kesiswaan, PIP &amp; Dapodik, Kepegawaian, SK Kepala Sekolah, BOSP, SPTJM, SPPD, BMD/Atisisbada &amp; Arsip.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="sr-btn muted" href="piagam.php">🏆 Piagam Penghargaan</a>
            <button type="button" class="sr-btn muted" id="btnOpenKopModal">⚙️ Pengaturan KOP Surat</button>
            <a class="sr-btn muted" href="index.php">📄 Surat Baru</a>
            <button type="button" class="sr-btn print" id="btnPrintSurat">🖨️ Cetak Surat (<span id="lblKertasTop"><?= surat_h($formState['kertas']); ?></span>)</button>
        </div>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="sr-alert <?= $tipe === 'error' ? 'error' : 'success'; ?> no-print"><?= surat_h($pesan); ?></div>
    <?php endif; ?>

    <!-- Pilihan Cepat Kategori & Template Surat Resmi SD -->
    <section class="sr-tpl-panel no-print">
        <?php
        $catCounts = [];
        foreach ($catalog as $cMetaCnt) {
            $ck = (string)($cMetaCnt['category'] ?? 'kesiswaan');
            $catCounts[$ck] = ($catCounts[$ck] ?? 0) + 1;
        }
        $activeCat = (string)($catalog[$formState['jenis_surat']]['category'] ?? 'kesiswaan');
        ?>
        <div class="sr-cat-bar">
            <div class="sr-cat-tabs" id="suratCatTabs" role="tablist" aria-label="Kategori surat sekolah">
                <button type="button" class="sr-cat-tab" data-cat="all">📚 Semua <span class="sr-tpl-badge-cnt">(<?= count($catalog); ?>)</span></button>
                <?php foreach ($categories as $catKey => $catInfo): ?>
                    <button type="button" class="sr-cat-tab <?= $activeCat === $catKey ? 'active' : ''; ?>" data-cat="<?= surat_h($catKey); ?>">
                        <span><?= $catInfo['icon']; ?></span>
                        <span><?= surat_h($catInfo['label']); ?></span>
                        <span class="sr-tpl-badge-cnt">(<?= (int)($catCounts[$catKey] ?? 0); ?>)</span>
                    </button>
                <?php endforeach; ?>
            </div>
            <input type="search" id="suratTplSearch" class="sr-tpl-search" placeholder="🔍 Cari surat (mis: PIP, SKL, SK, BOSP, BMD, Rumah Dinas, Buku)..." aria-label="Cari template surat">
        </div>

        <div class="sr-tpl-bar" id="suratTemplateBar">
            <?php foreach ($catalog as $cKey => $cMeta):
                $cCat = (string)($cMeta['category'] ?? 'kesiswaan');
                $cSearchHay = strtolower($cKey . ' ' . $cMeta['label'] . ' ' . $cMeta['judul'] . ' ' . ($cMeta['perihal'] ?? ''));
            ?>
                <button type="button"
                        class="sr-tpl-btn <?= $formState['jenis_surat'] === $cKey ? 'active' : ''; ?>"
                        data-tpl="<?= surat_h($cKey); ?>"
                        data-cat="<?= surat_h($cCat); ?>"
                        data-search="<?= surat_h($cSearchHay); ?>">
                    <span><?= $cMeta['icon']; ?></span><span><?= surat_h($cMeta['label']); ?></span>
                </button>
            <?php endforeach; ?>
            <a class="sr-tpl-btn" href="piagam.php" data-cat="kesiswaan" data-search="piagam penghargaan sertifikat juara lomba peringkat ekskul" title="Buat Piagam Penghargaan Peringkat Kelas atau Ekstrakurikuler (Pramuka, Drumband, Kaligrafi, Silat, dll.)">
                <span>🏆</span><span>Piagam Penghargaan (Peringkat &amp; Ekskul)</span>
            </a>
        </div>
    </section>

    <div class="sr-grid">
        <!-- PANEL EDITOR KIRI -->
        <section class="sr-card no-print">
            <h2>📝 Data &amp; Isi Surat <?= $formState['id_surat'] > 0 ? '(Mode Edit Arsip #' . $formState['id_surat'] . ')' : ''; ?></h2>
            <form method="post" id="suratEditorForm">
                <input type="hidden" name="aksi" value="simpan_surat">
                <input type="hidden" name="id_surat" id="inpIdSurat" value="<?= (int)$formState['id_surat']; ?>">
                <input type="hidden" name="jenis_surat" id="inpJenisSurat" value="<?= surat_h($formState['jenis_surat']); ?>">
                <input type="hidden" name="format_surat" id="inpFormatSurat" value="<?= surat_h($formState['format_surat']); ?>">

                <div class="sr-row2">
                    <div class="sr-field">
                        <label>Kode Surat (Perbup Bogor 29/2023) &amp; Nomor Surat</label>
                        <?php $curKodePrefix = explode('/', (string)$formState['nomor_surat'])[0] ?? '400.3.5'; ?>
                        <select class="sr-fc" id="selKodeCepat" style="margin-bottom:5px;font-size:12px" title="Pilih cepat sub-kode resmi SD 400.3.5">
                            <?php foreach ($kode_options as $grp): ?>
                                <optgroup label="<?= surat_h($grp['label']); ?>">
                                    <?php foreach ($grp['items'] as $kCode => $kDesc): ?>
                                        <option value="<?= surat_h($kCode); ?>" <?= $curKodePrefix === $kCode ? 'selected' : ''; ?>><?= surat_h($kDesc); ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                        <div style="display:flex;gap:5px">
                            <input class="sr-fc" name="nomor_surat" id="inpNomorSurat" value="<?= surat_h($formState['nomor_surat']); ?>" required>
                            <button type="button" class="sr-btn muted" id="btnResetNomor" style="height:38px;padding:0 10px" title="Gunakan nomor urut otomatis berikutnya">🔄</button>
                        </div>
                    </div>
                    <div class="sr-field">
                        <label>Tanggal Surat &amp; Kertas</label>
                        <div style="display:flex;gap:5px">
                            <input class="sr-fc" type="date" name="tanggal_surat" id="inpTanggalSurat" value="<?= surat_h($formState['tanggal_surat']); ?>" required>
                            <select class="sr-fc" name="kertas" id="selKertas" style="width:82px;flex:0 0 82px">
                                <option value="A4" <?= $formState['kertas'] === 'A4' ? 'selected' : ''; ?>>A4</option>
                                <option value="F4" <?= $formState['kertas'] === 'F4' ? 'selected' : ''; ?>>F4</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="sr-field" id="fldJudulSuratWrap">
                    <label>Judul / Kepala Surat (di kertas)</label>
                    <input class="sr-fc" name="judul_surat" id="inpJudulSurat" value="<?= surat_h($formState['judul_surat']); ?>">
                </div>

                <!-- Blok Dinas (untuk Undangan / Panggilan / Surat Umum) -->
                <div id="blkDinasFields" style="display:none">
                    <div class="sr-row2">
                        <div class="sr-field">
                            <label>Perihal</label>
                            <input class="sr-fc" name="perihal" id="inpPerihal" value="<?= surat_h($formState['perihal']); ?>">
                        </div>
                        <div class="sr-field">
                            <label>Lampiran</label>
                            <input class="sr-fc" name="lampiran" id="inpLampiran" value="<?= surat_h($formState['lampiran']); ?>">
                        </div>
                    </div>
                    <div class="sr-row2">
                        <div class="sr-field">
                            <label>Kepada Yth.</label>
                            <input class="sr-fc" name="kepada" id="inpKepada" value="<?= surat_h($formState['kepada']); ?>">
                        </div>
                        <div class="sr-field">
                            <label>Di (Tujuan)</label>
                            <input class="sr-fc" name="di_tempat" id="inpDiTempat" value="<?= surat_h($formState['di_tempat']); ?>">
                        </div>
                    </div>
                </div>

                <!-- Picker Siswa -->
                <div id="blkPickerSiswa">
                    <div class="sr-sec-title">👨‍🎓 Ambil Data Siswa Otomatis</div>
                    <div class="sr-row2">
                        <div class="sr-field">
                            <label>Filter Kelas</label>
                            <select class="sr-fc" id="selPickKelasSiswa" name="id_kelas">
                                <option value="0">Semua Kelas (<?= count($siswa_list); ?> siswa)</option>
                                <?php foreach ($kelas_list as $k): ?>
                                    <option value="<?= (int)$k['id_kelas']; ?>" <?= $formState['id_kelas'] === (int)$k['id_kelas'] ? 'selected' : ''; ?>><?= surat_h($k['label']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sr-field">
                            <label>Pilih Siswa</label>
                            <select class="sr-fc" id="selPickSiswa" name="id_siswa">
                                <option value="0">-- Pilih Siswa --</option>
                                <?php foreach ($siswa_list as $sw): ?>
                                    <option value="<?= (int)$sw['id']; ?>" data-kelas-id="<?= (int)$sw['id_kls']; ?>" <?= $formState['id_siswa'] === (int)$sw['id'] ? 'selected' : ''; ?>>
                                        <?= surat_h($sw['nama']); ?> (<?= surat_h($sw['kelas']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="sr-row2">
                        <div class="sr-field"><label>Nama Siswa</label><input class="sr-fc" name="bio_nama" id="inpBioNama" value="<?= surat_h($formState['bio_nama']); ?>"></div>
                        <div class="sr-field"><label>NISN / NIS</label><input class="sr-fc" name="bio_nis" id="inpBioNis" value="<?= surat_h($formState['bio_nis']); ?>"></div>
                    </div>
                    <div class="sr-row2">
                        <div class="sr-field"><label>Tempat, Tgl Lahir</label><input class="sr-fc" name="bio_ttl" id="inpBioTtl" value="<?= surat_h($formState['bio_ttl']); ?>"></div>
                        <div class="sr-field"><label>Jenis Kelamin / Kelas</label>
                            <div style="display:flex;gap:5px">
                                <input class="sr-fc" name="bio_jk" id="inpBioJk" value="<?= surat_h($formState['bio_jk']); ?>" placeholder="L/P">
                                <input class="sr-fc" name="bio_kelas" id="inpBioKelas" value="<?= surat_h($formState['bio_kelas']); ?>" placeholder="Kelas">
                            </div>
                        </div>
                    </div>
                    <div class="sr-row2">
                        <div class="sr-field"><label>Nama Orang Tua / Wali</label><input class="sr-fc" name="bio_ortu" id="inpBioOrtu" value="<?= surat_h($formState['bio_ortu']); ?>"></div>
                        <div class="sr-field"><label>Alamat</label><input class="sr-fc" name="bio_alamat" id="inpBioAlamat" value="<?= surat_h($formState['bio_alamat']); ?>"></div>
                    </div>
                </div>

                <!-- Picker Guru -->
                <div id="blkPickerGuru" style="display:none">
                    <div class="sr-sec-title">🧑‍🏫 Ambil Data Guru / Pegawai</div>
                    <div class="sr-field">
                        <label>Pilih Guru / PTK</label>
                        <select class="sr-fc" id="selPickGuru" name="id_guru">
                            <option value="0">-- Pilih Guru --</option>
                            <?php foreach ($guru_list as $g): ?>
                                <option value="<?= (int)$g['id']; ?>" <?= $formState['id_guru'] === (int)$g['id'] ? 'selected' : ''; ?>>
                                    <?= surat_h($g['nama']); ?><?= $g['nip'] !== '-' ? ' — ' . surat_h($g['nip']) : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="sr-row2">
                        <div class="sr-field"><label>Nama Guru / Pegawai</label><input class="sr-fc" id="inpGuruNama" value="<?= surat_h($formState['bio_nama']); ?>"></div>
                        <div class="sr-field"><label>NIP / NUPTK</label><input class="sr-fc" name="bio_nip" id="inpBioNip" value="<?= surat_h($formState['bio_nip']); ?>"></div>
                    </div>
                    <div class="sr-field"><label>Jabatan / Jenis PTK</label><input class="sr-fc" name="bio_jabatan" id="inpBioJabatan" value="<?= surat_h($formState['bio_jabatan']); ?>"></div>
                </div>

                <!-- Form Khusus SPPD (12 Baris Depan + Lembar Belakang I..N) -->
                <div id="blkSppdFields" style="display:none">
                    <div class="sr-sec-title">🧳 Rincian SPPD (Halaman Depan 12 Baris)</div>
                    <div class="sr-field">
                        <label>Subjudul Program / Kegiatan (Opsional, contoh: PROGRAM BANPEM – PELATIHAN GURU)</label>
                        <input class="sr-fc" name="sppd_subjudul" id="inpSppdSubjudul" value="<?= surat_h($formState['sppd_subjudul']); ?>" placeholder="Kosongkan jika tidak perlu subjudul program">
                    </div>
                    <div class="sr-row2">
                        <div class="sr-field"><label>1. Pejabat Pemberi Perintah</label><input class="sr-fc" name="sppd_pejabat" id="inpSppdPejabat" value="<?= surat_h($formState['sppd_pejabat']); ?>"></div>
                        <div class="sr-field"><label>4. Pangkat / Golongan / Jabatan</label><input class="sr-fc" name="sppd_pangkat" id="inpSppdPangkat" value="<?= surat_h($formState['sppd_pangkat']); ?>"></div>
                    </div>
                    <div class="sr-row2">
                        <div class="sr-field"><label>5. Instansi / Sekolah Asal</label><input class="sr-fc" name="sppd_instansi" id="inpSppdInstansi" value="<?= surat_h($formState['sppd_instansi']); ?>"></div>
                        <div class="sr-field"><label>7. Tempat Tujuan</label><input class="sr-fc" name="sppd_tujuan" id="inpSppdTujuan" value="<?= surat_h($formState['sppd_tujuan']); ?>"></div>
                    </div>
                    <div class="sr-field">
                        <label>6. Maksud Perjalanan Dinas</label>
                        <textarea class="sr-ta" name="sppd_maksud" id="inpSppdMaksud" style="min-height:54px"><?= surat_h($formState['sppd_maksud']); ?></textarea>
                    </div>
                    <div class="sr-row2">
                        <div class="sr-field"><label>9. Tanggal Berangkat</label><input class="sr-fc" type="date" name="sppd_tgl_berangkat" id="inpSppdTglBerangkat" value="<?= surat_h($formState['sppd_tgl_berangkat']); ?>"></div>
                        <div class="sr-field"><label>10. Tanggal Kembali</label><input class="sr-fc" type="date" name="sppd_tgl_kembali" id="inpSppdTglKembali" value="<?= surat_h($formState['sppd_tgl_kembali']); ?>"></div>
                    </div>
                    <div class="sr-field">
                        <label>8. Lama Perjalanan Dinas (Otomatis dari tanggal, dapat diedit bebas)</label>
                        <input class="sr-fc" name="sppd_lama" id="inpSppdLama" value="<?= surat_h($formState['sppd_lama']); ?>">
                    </div>
                    <div class="sr-row2">
                        <div class="sr-field"><label>11. Pembebanan Biaya / Sumber Dana</label><input class="sr-fc" name="sppd_biaya" id="inpSppdBiaya" value="<?= surat_h($formState['sppd_biaya']); ?>"></div>
                        <div class="sr-field"><label>12. Keterangan Lain</label><input class="sr-fc" name="sppd_ket_lain" id="inpSppdKetLain" value="<?= surat_h($formState['sppd_ket_lain']); ?>"></div>
                    </div>

                    <div class="sr-sec-title">📑 Lembar Belakang SPPD (Bagian I – XI / Tiba &amp; Berangkat)</div>
                    <div class="sr-field">
                        <label style="display:flex;align-items:center;gap:8px;text-transform:none;font-size:13px;font-weight:700;cursor:pointer">
                            <input type="checkbox" name="sppd_cetak_belakang" id="chkSppdBelakang" value="1" <?= $formState['sppd_cetak_belakang'] === '1' ? 'checked' : ''; ?>>
                            Sertakan Lembar Belakang SPPD (Halaman 2 – 4 otomatis)
                        </label>
                    </div>
                    <div id="blkSppdBackCfg">
                        <div class="sr-row2">
                            <div class="sr-field">
                                <label>Susunan Baris Lembar Belakang</label>
                                <select class="sr-fc" name="sppd_mode_belakang" id="selSppdModeBelakang">
                                    <option value="auto_dates" <?= $formState['sppd_mode_belakang'] === 'auto_dates' ? 'selected' : ''; ?>>Otomatis per Hari Kegiatan (I..N)</option>
                                    <option value="single" <?= $formState['sppd_mode_belakang'] === 'single' ? 'selected' : ''; ?>>Ringkas 1 Hari (I–III)</option>
                                    <option value="custom_count" <?= $formState['sppd_mode_belakang'] === 'custom_count' ? 'selected' : ''; ?>>Jumlah Baris Manual</option>
                                </select>
                            </div>
                            <div class="sr-field" id="blkSppdCustomCount" style="display:none">
                                <label>Jumlah Baris Tiba (II s.d. ...)</label>
                                <input class="sr-fc" type="number" min="1" max="14" name="sppd_jml_baris" id="inpSppdJmlBaris" value="<?= (int)$formState['sppd_jml_baris']; ?>">
                            </div>
                            <div class="sr-field" id="blkSppdRuteCol">
                                <label>Pola Kolom Kanan (Berangkat)</label>
                                <select class="sr-fc" name="sppd_rute_harian" id="selSppdRute">
                                    <option value="pp_sekolah" <?= $formState['sppd_rute_harian'] === 'pp_sekolah' ? 'selected' : ''; ?>>Pulang-Pergi Harian (Sekolah → Tujuan)</option>
                                    <option value="loka_tujuan" <?= $formState['sppd_rute_harian'] === 'loka_tujuan' ? 'selected' : ''; ?>>Berangkat dari Lokasi Tujuan</option>
                                </select>
                            </div>
                        </div>
                        <div class="sr-field">
                            <label style="display:flex;align-items:center;gap:8px;text-transform:none;font-size:12.5px;font-weight:600;cursor:pointer">
                                <input type="checkbox" name="sppd_skip_minggu" id="chkSppdSkipMinggu" value="1" <?= $formState['sppd_skip_minggu'] === '1' ? 'checked' : ''; ?>>
                                Lewati hari Minggu secara otomatis untuk rentang multi-hari
                            </label>
                        </div>
                        <div class="sr-row2">
                            <div class="sr-field"><label>Jabatan Penandatangan Tujuan (Kiri)</label><input class="sr-fc" name="sppd_pejabat_tujuan" id="inpSppdPejabatTujuan" value="<?= surat_h($formState['sppd_pejabat_tujuan']); ?>" placeholder="Mis: Panitia LPTK PKGSD-MBI"></div>
                            <div class="sr-field">
                                <label>Tanda Tangan Kolom Kanan</label>
                                <select class="sr-fc" name="sppd_ttd_kanan_mode" id="selSppdTtdKanan">
                                    <option value="kepsek_i_akhir" <?= $formState['sppd_ttd_kanan_mode'] === 'kepsek_i_akhir' ? 'selected' : ''; ?>>Isi Kepsek di Bagian I &amp; Akhir</option>
                                    <option value="kepsek_semua" <?= $formState['sppd_ttd_kanan_mode'] === 'kepsek_semua' ? 'selected' : ''; ?>>Isi Nama Kepsek di Semua Baris</option>
                                    <option value="dots" <?= $formState['sppd_ttd_kanan_mode'] === 'dots' ? 'selected' : ''; ?>>Titik-titik (Tulis Tangan Semua)</option>
                                </select>
                            </div>
                        </div>
                        <div class="sr-row2">
                            <div class="sr-field"><label>Nama Pejabat Tujuan (Opsional)</label><input class="sr-fc" name="sppd_nama_tujuan" id="inpSppdNamaTujuan" value="<?= surat_h($formState['sppd_nama_tujuan']); ?>" placeholder="Kosongkan untuk titik-titik TTD"></div>
                            <div class="sr-field"><label>NIK / NIP Pejabat Tujuan (Opsional)</label><input class="sr-fc" name="sppd_nip_tujuan" id="inpSppdNipTujuan" value="<?= surat_h($formState['sppd_nip_tujuan']); ?>" placeholder="Kosongkan untuk titik-titik NIP"></div>
                        </div>
                    </div>
                </div>

                <!-- Form Khusus Surat Keputusan (SK Kepala Sekolah) -->
                <div id="blkSkFields" style="display:none">
                    <div class="sr-sec-title">⚖️ Struktur Surat Keputusan (SK Kepala Sekolah)</div>
                    <div class="sr-field">
                        <label>Tentang (Judul SK setelah TENTANG)</label>
                        <textarea class="sr-ta" name="sk_tentang" id="inpSkTentang" style="min-height:52px"><?= surat_h($formState['sk_tentang']); ?></textarea>
                    </div>
                    <div class="sr-field">
                        <label>Menimbang</label>
                        <textarea class="sr-ta" name="sk_menimbang" id="inpSkMenimbang" style="min-height:74px"><?= surat_h($formState['sk_menimbang']); ?></textarea>
                    </div>
                    <div class="sr-field">
                        <label>Mengingat (Dasar Hukum)</label>
                        <textarea class="sr-ta" name="sk_mengingat" id="inpSkMengingat" style="min-height:74px"><?= surat_h($formState['sk_mengingat']); ?></textarea>
                    </div>
                    <div class="sr-field">
                        <label>Memperhatikan (Opsional)</label>
                        <textarea class="sr-ta" name="sk_memperhatikan" id="inpSkMemperhatikan" style="min-height:46px" placeholder="Kosongkan jika tidak perlu..."><?= surat_h($formState['sk_memperhatikan']); ?></textarea>
                    </div>
                    <div class="sr-field">
                        <label>Diktum KESATU</label>
                        <textarea class="sr-ta" name="sk_kesatu" id="inpSkKesatu" style="min-height:66px"><?= surat_h($formState['sk_kesatu']); ?></textarea>
                    </div>
                    <div class="sr-field">
                        <label>Diktum KEDUA</label>
                        <textarea class="sr-ta" name="sk_kedua" id="inpSkKedua" style="min-height:56px"><?= surat_h($formState['sk_kedua']); ?></textarea>
                    </div>
                    <div class="sr-row2">
                        <div class="sr-field">
                            <label>Diktum KETIGA</label>
                            <textarea class="sr-ta" name="sk_ketiga" id="inpSkKetiga" style="min-height:52px"><?= surat_h($formState['sk_ketiga']); ?></textarea>
                        </div>
                        <div class="sr-field">
                            <label>Diktum KEEMPAT (Opsional)</label>
                            <textarea class="sr-ta" name="sk_keempat" id="inpSkKeempat" style="min-height:52px"><?= surat_h($formState['sk_keempat']); ?></textarea>
                        </div>
                    </div>
                    <?php if ($guru_list): ?>
                    <div class="sr-field" style="display:flex;gap:6px;align-items:center">
                        <select class="sr-fc" id="selSkInsertGuru" style="flex:1">
                            <option value="">+ Sisipkan Nama Guru &amp; NIP ke Diktum KESATU...</option>
                            <?php foreach ($guru_list as $g): ?>
                                <option value="<?= surat_h($g['nama'] . ($g['nip'] !== '-' ? ' (NIP. ' . $g['nip'] . ')' : '') . ' — ' . $g['jabatan']); ?>">
                                    <?= surat_h($g['nama']); ?><?= $g['nip'] !== '-' ? ' · ' . surat_h($g['nip']) : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="sr-btn muted" id="btnSkInsertGuru" style="height:36px;padding:0 12px;font-size:12px">+ Sisipkan</button>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Jadwal Acara (Undangan / Panggilan / Tugas / Edaran / Berita Acara) -->
                <div id="blkAcaraFields" style="display:none">
                    <div class="sr-sec-title">📅 Detail Waktu &amp; Tempat Kegiatan</div>
                    <div class="sr-row2">
                        <div class="sr-field"><label>Hari, Tanggal</label><input class="sr-fc" name="acara_hari" id="inpAcaraHari" value="<?= surat_h($formState['acara_hari']); ?>"></div>
                        <div class="sr-field"><label>Waktu / Pukul</label><input class="sr-fc" name="acara_waktu" id="inpAcaraWaktu" value="<?= surat_h($formState['acara_waktu']); ?>"></div>
                    </div>
                    <div class="sr-row2">
                        <div class="sr-field"><label>Tempat</label><input class="sr-fc" name="acara_tempat" id="inpAcaraTempat" value="<?= surat_h($formState['acara_tempat']); ?>"></div>
                        <div class="sr-field"><label>Acara / Materi</label><input class="sr-fc" name="acara_materi" id="inpAcaraMateri" value="<?= surat_h($formState['acara_materi']); ?>"></div>
                    </div>
                </div>

                <div id="blkRedaksiStandard">
                <div class="sr-sec-title">✍️ Redaksi Isi Surat (Bisa Edit Bebas)</div>
                <div class="sr-field">
                    <label>Keperluan / Keterangan Utama</label>
                    <input class="sr-fc" name="keperluan" id="inpKeperluan" value="<?= surat_h($formState['keperluan']); ?>">
                </div>
                <div class="sr-field">
                    <label>Paragraf Pembuka</label>
                    <textarea class="sr-ta" name="isi_pembuka" id="inpPembuka"><?= surat_h($formState['isi_pembuka']); ?></textarea>
                </div>
                <div class="sr-field">
                    <label>Paragraf Isi &amp; Penutup</label>
                    <textarea class="sr-ta" name="isi_penutup" id="inpPenutup" style="min-height:110px"><?= surat_h($formState['isi_penutup']); ?></textarea>
                </div>
                <div class="sr-field">
                    <label>Tembusan (Opsional, contoh: 1. Arsip)</label>
                    <textarea class="sr-ta" name="tembusan" id="inpTembusan" style="min-height:48px" placeholder="Kosongkan jika tidak perlu tembusan..."><?= surat_h($formState['tembusan']); ?></textarea>
                </div>
                </div>

                <?php surat_bmd_render_editor_fields($formState, $guru_list); ?>

                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
                    <button type="submit" class="sr-btn save" style="flex:1 1 180px">💾 Simpan ke Arsip Surat</button>
                    <button type="button" class="sr-btn print" id="btnPrintSuratBottom" style="flex:1 1 150px">🖨️ Cetak Surat</button>
                </div>
            </form>
        </section>

        <!-- PANEL PRATINJAU KERTAS KANAN -->
        <section class="sr-card preview-host">
            <div class="no-print" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px">
                <h2 style="margin:0">📄 Pratinjau Surat Resmi (<span id="lblKertasPrev"><?= surat_h($formState['kertas']); ?></span>)</h2>
                <span style="font-size:12px;color:var(--play-muted,#475569)">Tampilan kertas sesuai hasil cetak PDF/Printer</span>
            </div>

            <div class="sr-paper-outer">
                <article class="sr-paper <?= $formState['kertas'] === 'F4' ? 'f4' : ''; ?>" id="suratPaper">
                    <!-- KOP SURAT -->
                    <header class="sr-kop">
                        <div class="sr-kop-logo">
                            <?php if ($logo_kiri_url): ?>
                                <img src="<?= surat_h($logo_kiri_url); ?>" alt="Logo Kiri">
                            <?php endif; ?>
                        </div>
                        <div class="sr-kop-text">
                            <?php if (!empty($kop['kop_baris_1'])): ?><div class="sr-kop-1"><?= surat_h($kop['kop_baris_1']); ?></div><?php endif; ?>
                            <?php if (!empty($kop['kop_baris_2'])): ?><div class="sr-kop-2"><?= surat_h($kop['kop_baris_2']); ?></div><?php endif; ?>
                            <div class="sr-kop-3"><?= surat_h($kop['kop_baris_3']); ?></div>
                            <?php if (!empty($kop['kop_alamat'])): ?><div class="sr-kop-4"><?= surat_h($kop['kop_alamat']); ?></div><?php endif; ?>
                            <?php if (!empty($kop['kop_kontak'])): ?><div class="sr-kop-5"><?= surat_h($kop['kop_kontak']); ?></div><?php endif; ?>
                        </div>
                        <div class="sr-kop-logo">
                            <?php if ($logo_kanan_url): ?>
                                <img src="<?= surat_h($logo_kanan_url); ?>" alt="Logo Kanan">
                            <?php endif; ?>
                        </div>
                    </header>

                    <div id="prevStandardWrap">
                    <!-- HEADER JUDUL (Format Keterangan / Tugas) -->
                    <div class="sr-title-blk" id="prevTitleBlk">
                        <h3 id="prevJudul"><?= surat_h($formState['judul_surat']); ?></h3>
                        <div class="nom">Nomor : <span id="prevNomorKet"><?= surat_h($formState['nomor_surat']); ?></span></div>
                    </div>

                    <!-- HEADER DINAS (Format Undangan / Panggilan / Umum) -->
                    <div class="sr-dinas-hdr" id="prevDinasBlk" style="display:none">
                        <table class="sr-dinas-meta">
                            <tr><td style="width:20mm">Nomor</td><td>:</td><td id="prevNomorDinas"><?= surat_h($formState['nomor_surat']); ?></td></tr>
                            <tr><td>Lampiran</td><td>:</td><td id="prevLampiran"><?= surat_h($formState['lampiran']); ?></td></tr>
                            <tr><td>Perihal</td><td>:</td><td><strong id="prevPerihal"><?= surat_h($formState['perihal']); ?></strong></td></tr>
                        </table>
                        <div class="sr-dinas-to">
                            <span id="prevTglAtas"><?= surat_h($kop['tempat_ttd'] ?: 'Cigombong'); ?>, <?= surat_h(surat_tgl_indo($formState['tanggal_surat'])); ?></span><br><br>
                            Kepada<br>
                            <strong id="prevKepada"><?= surat_h($formState['kepada']); ?></strong><br>
                            di <span id="prevDiTempat"><?= surat_h($formState['di_tempat']); ?></span>
                        </div>
                    </div>

                    <p class="sr-p" id="prevPembuka"></p>

                    <!-- BLOK BIODATA / DETAIL ACARA -->
                    <table class="sr-bio-tbl" id="prevBioTable"></table>

                    <p class="sr-p" id="prevPenutup"></p>

                    <!-- TANDA TANGAN -->
                    <div class="sr-sign-wrap">
                        <div class="sr-tembusan" id="prevTembusan"></div>
                        <div class="sr-sign-box">
                            <div id="prevTtdTanggal"><?= surat_h($kop['tempat_ttd'] ?: 'Cigombong'); ?>, <?= surat_h(surat_tgl_indo($formState['tanggal_surat'])); ?></div>
                            <div>Kepala <?= surat_h($kop['kop_baris_3']); ?>,</div>
                            <div class="sr-sign-space"></div>
                            <div><strong><u><?= surat_h($kop['kepala_sekolah'] ?: '________________________'); ?></u></strong></div>
                            <div>NIP. <?= surat_h($kop['nip_kepala'] ?: '-'); ?></div>
                        </div>
                    </div>
                    </div>

                    <!-- FORMAT SURAT KEPUTUSAN (SK KEPALA SEKOLAH) -->
                    <div id="prevSkWrap" style="display:none">
                        <div class="sr-sk-head">
                            <div class="ttl" id="prevSkJudul">KEPUTUSAN KEPALA <?= surat_h($kop['kop_baris_3']); ?></div>
                            <div class="nom">NOMOR : <span id="prevSkNomor"><?= surat_h($formState['nomor_surat']); ?></span></div>
                            <div class="tntg">TENTANG</div>
                            <div class="subt" id="prevSkTentang"></div>
                            <div class="jbt">KEPALA <?= surat_h($kop['kop_baris_3']); ?></div>
                        </div>
                        <table class="sr-sk-tbl">
                            <tr><td class="sk-lbl">Menimbang</td><td class="sk-sep">:</td><td id="prevSkMenimbang"></td></tr>
                            <tr><td class="sk-lbl">Mengingat</td><td class="sk-sep">:</td><td id="prevSkMengingat"></td></tr>
                            <tr id="prevSkMemperhatikanRow"><td class="sk-lbl">Memperhatikan</td><td class="sk-sep">:</td><td id="prevSkMemperhatikan"></td></tr>
                        </table>
                        <div class="sr-sk-decide">MEMUTUSKAN</div>
                        <table class="sr-sk-tbl">
                            <tr><td class="sk-lbl">Menetapkan</td><td class="sk-sep">:</td><td id="prevSkMenetapkanLine"></td></tr>
                            <tr>
                                <td class="sk-lbl">KESATU</td>
                                <td class="sk-sep">:</td>
                                <td>
                                    <div id="prevSkKesatu"></div>
                                    <table class="sr-sk-bio" id="prevSkBioTable" style="display:none"></table>
                                </td>
                            </tr>
                            <tr id="prevSkKeduaRow"><td class="sk-lbl">KEDUA</td><td class="sk-sep">:</td><td id="prevSkKedua"></td></tr>
                            <tr id="prevSkKetigaRow"><td class="sk-lbl">KETIGA</td><td class="sk-sep">:</td><td id="prevSkKetiga"></td></tr>
                            <tr id="prevSkKeempatRow"><td class="sk-lbl">KEEMPAT</td><td class="sk-sep">:</td><td id="prevSkKeempat"></td></tr>
                        </table>
                        <div class="sr-sign-wrap">
                            <div class="sr-tembusan" id="prevSkTembusan"></div>
                            <div class="sr-sign-box">
                                <div>Ditetapkan di : <?= surat_h($kop['tempat_ttd'] ?: 'Cigombong'); ?></div>
                                <div>Pada tanggal : <span id="prevSkTanggal"><?= surat_h(surat_tgl_indo($formState['tanggal_surat'])); ?></span></div>
                                <div style="margin-top:4px">Kepala <?= surat_h($kop['kop_baris_3']); ?>,</div>
                                <div class="sr-sign-space"></div>
                                <div><strong><u><?= surat_h($kop['kepala_sekolah'] ?: '________________________'); ?></u></strong></div>
                                <div>NIP. <?= surat_h($kop['nip_kepala'] ?: '-'); ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- HALAMAN 1 SPPD (FORMAT RESMI 12 BARIS) -->
                    <div id="prevSppdFrontWrap" style="display:none">
                        <div class="sr-sppd-head">
                            <div class="ttl" id="prevSppdJudul">SURAT PERINTAH PERJALANAN DINAS (SPPD)</div>
                            <div class="sub" id="prevSppdSubjudul" style="display:none"></div>
                            <div class="nom">Nomor: <span id="prevSppdNomor"><?= surat_h($formState['nomor_surat']); ?></span></div>
                        </div>
                        <div class="sr-sppd-lead" id="prevSppdLead">Pejabat yang berwenang memerintahkan perjalanan dinas berdasarkan surat tugas/penugasan yang berlaku:</div>
                        <table class="sr-sppd-tbl">
                            <thead>
                                <tr><th>URAIAN</th><th>KETERANGAN</th></tr>
                            </thead>
                            <tbody id="prevSppdRows"></tbody>
                        </table>
                        <div class="sr-sppd-sign">
                            <div>Ditetapkan di: <span id="prevSppdTempat"><?= surat_h($kop['tempat_ttd'] ?: 'Cigombong'); ?></span></div>
                            <div>Tanggal: <span id="prevSppdTanggal"><?= surat_h(surat_tgl_indo($formState['tanggal_surat'])); ?></span></div>
                            <div>Kepala Sekolah</div>
                            <div class="sp"></div>
                            <div>Nama: <strong><?= surat_h($kop['kepala_sekolah'] ?: '________________________'); ?></strong></div>
                            <div>NIP: <?= surat_h($kop['nip_kepala'] ?: '-'); ?></div>
                        </div>
                    </div>

                    <!-- FORMAT BUNDEL ASET & BMD (ATISISBADA / RUMAH DINAS) -->
                    <div id="prevBmdFrontWrap" style="display:none"></div>
                </article>
                <div id="prevSppdBackContainer"></div>
                <div id="prevBmdExtraContainer"></div>
            </div>
        </section>
    </div>

    <!-- ARSIP SURAT TERSIMPAN -->
    <section class="sr-card no-print">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
            <h2 style="margin:0">🗂️ Arsip Surat Keluar (<?= count($arsip_list); ?>)</h2>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <select id="arsipTahunFilter" class="sr-fc" style="width:140px" title="Filter buku agenda surat per tahun">
                    <option value="">Semua Tahun</option>
                    <?php foreach ($arsip_year_list as $yrOpt): ?>
                        <option value="<?= surat_h($yrOpt); ?>">Tahun <?= surat_h($yrOpt); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="search" id="arsipSearch" class="sr-fc" placeholder="🔍 Cari nomor, perihal, atau tujuan surat..." style="width:260px;max-width:100%">
            </div>
        </div>
        <div class="sr-table-wrap">
            <table class="sr-table" id="arsipTable">
                <thead>
                    <tr>
                        <th style="width:40px">#</th>
                        <th>Tanggal</th>
                        <th>Nomor Surat</th>
                        <th>Jenis Surat</th>
                        <th>Perihal / Tujuan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($arsip_list as $idx => $ar):
                        $jLbl = $catalog[$ar['jenis_surat']]['label'] ?? ($ar['jenis_surat'] === 'piagam' ? '🏆 Piagam Penghargaan' : $ar['jenis_surat']);
                        $arYr = substr((string)($ar['tanggal_surat'] ?? ''), 0, 4);
                        $hay = strtolower($ar['nomor_surat'] . ' ' . $jLbl . ' ' . $ar['perihal'] . ' ' . ($ar['kepada'] ?? ''));
                    ?>
                    <tr data-arsip-search="<?= surat_h($hay); ?>" data-arsip-year="<?= surat_h($arYr); ?>">
                        <td><?= $idx + 1; ?></td>
                        <td style="white-space:nowrap"><?= surat_h(surat_tgl_indo($ar['tanggal_surat'])); ?></td>
                        <td style="white-space:nowrap"><strong><?= surat_h($ar['nomor_surat']); ?></strong></td>
                        <td><?= surat_h($jLbl); ?></td>
                        <td>
                            <div><?= surat_h($ar['perihal']); ?></div>
                            <?php if (!empty($ar['kepada'])): ?><small style="opacity:0.75">Kepada: <?= surat_h($ar['kepada']); ?></small><?php endif; ?>
                        </td>
                        <td style="white-space:nowrap">
                            <div style="display:flex;gap:5px">
                                <a class="sr-btn muted" style="height:32px;padding:0 11px;font-size:12px" href="?id=<?= (int)$ar['id_surat']; ?>">✏️ Buka</a>
                                <a class="sr-btn print" style="height:32px;padding:0 11px;font-size:12px" href="?id=<?= (int)$ar['id_surat']; ?>&amp;autoprint=1">🖨️ Cetak</a>
                                <form method="post" style="display:inline" onsubmit="return confirm('Hapus surat ini dari arsip?')">
                                    <input type="hidden" name="aksi" value="hapus_surat">
                                    <input type="hidden" name="del_id_surat" value="<?= (int)$ar['id_surat']; ?>">
                                    <button type="submit" class="sr-btn danger">🗑️ Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (!$arsip_list): ?>
                        <tr><td colspan="6" style="text-align:center;padding:24px;opacity:0.75">Belum ada surat tersimpan di arsip.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
</main>

<!-- Modal Pengaturan KOP Surat -->
<div class="sr-modal" id="kopModal" aria-hidden="true">
    <div class="sr-modal-card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px">
            <h3 style="margin:0;font-size:18px;font-weight:800">⚙️ Pengaturan KOP &amp; Penomoran Surat</h3>
            <button type="button" class="sr-btn muted" id="btnCloseKopModal" style="height:34px;padding:0 11px">✕</button>
        </div>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="aksi" value="simpan_kop">
            <input type="hidden" name="id_surat" value="<?= (int)$formState['id_surat']; ?>">
            <div class="sr-row2">
                <div class="sr-field"><label>Baris 1 KOP (Pemda)</label><input class="sr-fc" name="kop_baris_1" value="<?= surat_h($kop['kop_baris_1']); ?>"></div>
                <div class="sr-field"><label>Baris 2 KOP (Dinas)</label><input class="sr-fc" name="kop_baris_2" value="<?= surat_h($kop['kop_baris_2']); ?>"></div>
            </div>
            <div class="sr-field"><label>Baris 3 KOP (Nama Sekolah Resmi) *</label><input class="sr-fc" name="kop_baris_3" required value="<?= surat_h($kop['kop_baris_3']); ?>"></div>
            <div class="sr-field"><label>Alamat Lengkap pada KOP</label><input class="sr-fc" name="kop_alamat" value="<?= surat_h($kop['kop_alamat']); ?>"></div>
            <div class="sr-field"><label>Kontak / NPSN / Email / Website</label><input class="sr-fc" name="kop_kontak" value="<?= surat_h($kop['kop_kontak']); ?>" placeholder="Mis: NPSN: 20201005 · Email: sdnciburayut01@gmail.com"></div>

            <div class="sr-field">
                <label>Standar Kode Klasifikasi Resmi Surat</label>
                <select class="sr-fc" name="standar_kode">
                    <?php foreach ($kode_standards as $skKey => $skMeta): ?>
                        <option value="<?= surat_h($skKey); ?>" <?= ($kop['standar_kode'] ?? 'permendagri_83') === $skKey ? 'selected' : ''; ?>>
                            <?= surat_h($skMeta['label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="sr-row2">
                <div class="sr-field"><label>NPSN di Nomor Surat (Rumus: KODE/NO/NPSN-TAHUN)</label><input class="sr-fc" name="npsn_nomor" value="<?= surat_h($kop['npsn_nomor']); ?>" placeholder="20201005"></div>
                <div class="sr-field"><label>Mulai Nomor Urut Awal Tahun</label><input class="sr-fc" type="number" min="1" max="9999" name="nomor_awal_tahun" value="<?= (int)($kop['nomor_awal_tahun'] ?? 1); ?>"></div>
            </div>
            <div class="sr-row2">
                <div class="sr-field"><label>Kode Klasifikasi Default / Seragam</label><input class="sr-fc" name="kode_klasifikasi" value="<?= surat_h($kop['kode_klasifikasi']); ?>" placeholder="400.3.5"></div>
                <div class="sr-field"><label>Singkatan Sekolah (Opsional / KOP)</label><input class="sr-fc" name="singkatan_instansi" value="<?= surat_h($kop['singkatan_instansi']); ?>" placeholder="SDN-CBR01"></div>
            </div>
            <div style="margin:2px 0 12px;padding:10px 12px;border-radius:10px;border:1px solid var(--play-row-border,#cbd5e1);background:rgba(2,132,199,0.06);font-size:11.5px;line-height:1.5;color:var(--play-text,#1e293b)">
                <strong>📘 Rujukan Perbup Bogor No. 29/2023 &amp; Permendagri No. 83/2022 (SD = 400.3.5):</strong><br>
                • <code>400.3.5</code> Adm. Umum SD (SK, Mutasi, Surat Sekolah) · <code>400.3.5.1</code> Kurikulum/Bahan Ajar · <code>400.3.5.2</code> Block Grant<br>
                • <code>400.3.5.3</code> Pelatihan/Bimtek/Sosialisasi · <code>400.3.5.4</code> Lomba/Penghargaan (Piagam) · <code>400.3.5.5</code> BOS · <code>400.3.5.6</code> BSM/PIP<br>
                • <strong>Contoh Hasil (Reset 001 tiap 1 Januari):</strong> <code>400.3.5/001/<?= surat_h($kop['npsn_nomor'] ?: '20201005'); ?>-<?= date('Y'); ?></code>
            </div>
            <div class="sr-row2">
                <div class="sr-field"><label>Tempat Tanggal TTD</label><input class="sr-fc" name="tempat_ttd" value="<?= surat_h($kop['tempat_ttd']); ?>"></div>
                <div class="sr-field"><label>Nama Kepala Sekolah</label><input class="sr-fc" name="kepala_sekolah" value="<?= surat_h($kop['kepala_sekolah']); ?>"></div>
            </div>
            <div class="sr-field"><label>NIP Kepala Sekolah</label><input class="sr-fc" name="nip_kepala" value="<?= surat_h($kop['nip_kepala']); ?>"></div>

            <div class="sr-row2">
                <div class="sr-field">
                    <label>Logo Kiri KOP (Kab/Pemda)</label>
                    <input class="sr-fc" type="file" name="logo_kiri" accept="image/jpeg,image/png,image/webp">
                    <?php if ($logo_kiri_url): ?>
                        <label style="margin-top:5px;text-transform:none;font-weight:600;display:flex;align-items:center;gap:6px"><input type="checkbox" name="hapus_logo_kiri" value="1"> Hapus Logo Kiri</label>
                    <?php endif; ?>
                </div>
                <div class="sr-field">
                    <label>Logo Kanan KOP (Opsional)</label>
                    <input class="sr-fc" type="file" name="logo_kanan" accept="image/jpeg,image/png,image/webp">
                    <?php if ($logo_kanan_url): ?>
                        <label style="margin-top:5px;text-transform:none;font-weight:600;display:flex;align-items:center;gap:6px"><input type="checkbox" name="hapus_logo_kanan" value="1"> Hapus Logo Kanan</label>
                    <?php endif; ?>
                </div>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px">
                <button type="button" class="sr-btn muted" id="btnCancelKopModal">Batal</button>
                <button type="submit" class="sr-btn save">💾 Simpan Pengaturan KOP</button>
            </div>
        </form>
    </div>
</div>

<?php surat_bmd_render_js(); ?>
<script>
(function () {
    const CATALOG = <?= json_encode($catalog, JSON_UNESCAPED_UNICODE); ?>;
    const SISWA_DATA = <?= json_encode($siswa_list, JSON_UNESCAPED_UNICODE); ?>;
    const GURU_DATA  = <?= json_encode($guru_list, JSON_UNESCAPED_UNICODE); ?>;
    const KOP_META = <?= json_encode([
        'nama_sekolah'   => (string)$kop['kop_baris_3'],
        'alamat'         => (string)($kop['kop_alamat'] ?? ''),
        'kecamatan'      => (string)($school_ctx['kecamatan'] ?? $kop['tempat_ttd'] ?? 'Cigombong'),
        'kabupaten'      => (string)($school_ctx['kabupaten_kota'] ?? 'Bogor'),
        'tempat_ttd'     => (string)($kop['tempat_ttd'] ?: 'Cigombong'),
        'kepala_sekolah' => (string)($kop['kepala_sekolah'] ?: ''),
        'nip_kepala'     => (string)($kop['nip_kepala'] ?: ''),
        'tahun_ajaran'   => $tahun_ajaran_str,
        'next_nomor'     => $nextNomor,
        'kode'           => (string)$kop['kode_klasifikasi'],
        'npsn'           => (string)($kop['npsn_nomor'] ?? '20201005'),
        'singkatan'      => (string)$kop['singkatan_instansi'],
        'kode_map'       => array_reduce(
            array_merge(array_keys($catalog), ['piagam']),
            function (array $carry, string $k) use ($kop): array {
                $carry[$k] = surat_kode_by_jenis($k, $kop);
                return $carry;
            },
            []
        ),
    ], JSON_UNESCAPED_UNICODE); ?>;
    window.__SURAT_KOP_META = KOP_META;
    const HAS_LOADED_ARCHIVE = <?= $loaded_row ? 'true' : 'false'; ?>;
    let userEditedNomor = HAS_LOADED_ARCHIVE;

    const siswaById = {};
    SISWA_DATA.forEach(function (s) { siswaById[String(s.id)] = s; });
    const guruById = {};
    GURU_DATA.forEach(function (g) { guruById[String(g.id)] = g; });

    const elJenis    = document.getElementById('inpJenisSurat');
    const elFormat   = document.getElementById('inpFormatSurat');
    const elJudul    = document.getElementById('inpJudulSurat');
    const elNomor       = document.getElementById('inpNomorSurat');
    const selKodeCepat  = document.getElementById('selKodeCepat');
    const elTanggal     = document.getElementById('inpTanggalSurat');
    const elKertas   = document.getElementById('selKertas');
    const elPerihal  = document.getElementById('inpPerihal');
    const elLampiran = document.getElementById('inpLampiran');
    const elKepada   = document.getElementById('inpKepada');
    const elDiTempat = document.getElementById('inpDiTempat');
    const elKeperluan= document.getElementById('inpKeperluan');
    const elPembuka  = document.getElementById('inpPembuka');
    const elPenutup  = document.getElementById('inpPenutup');
    const elTembusan = document.getElementById('inpTembusan');

    const selKlsSiswa = document.getElementById('selPickKelasSiswa');
    const selSiswa    = document.getElementById('selPickSiswa');
    const selGuru     = document.getElementById('selPickGuru');

    const inpBioNama    = document.getElementById('inpBioNama');
    const inpBioNis     = document.getElementById('inpBioNis');
    const inpBioTtl     = document.getElementById('inpBioTtl');
    const inpBioJk      = document.getElementById('inpBioJk');
    const inpBioKelas   = document.getElementById('inpBioKelas');
    const inpBioOrtu    = document.getElementById('inpBioOrtu');
    const inpBioAlamat  = document.getElementById('inpBioAlamat');
    const inpGuruNama   = document.getElementById('inpGuruNama');
    const inpBioNip     = document.getElementById('inpBioNip');
    const inpBioJabatan = document.getElementById('inpBioJabatan');

    const inpAcHari   = document.getElementById('inpAcaraHari');
    const inpAcWaktu  = document.getElementById('inpAcaraWaktu');
    const inpAcTempat = document.getElementById('inpAcaraTempat');
    const inpAcMateri = document.getElementById('inpAcaraMateri');

    const blkDinas   = document.getElementById('blkDinasFields');
    const blkSiswa   = document.getElementById('blkPickerSiswa');
    const blkGuru    = document.getElementById('blkPickerGuru');
    const blkSppd    = document.getElementById('blkSppdFields');
    const blkSk      = document.getElementById('blkSkFields');
    const blkAcara   = document.getElementById('blkAcaraFields');
    const blkRedaksi = document.getElementById('blkRedaksiStandard');
    const blkBmd     = document.getElementById('blkBmdFields');

    const inpSkTentang       = document.getElementById('inpSkTentang');
    const inpSkMenimbang     = document.getElementById('inpSkMenimbang');
    const inpSkMengingat     = document.getElementById('inpSkMengingat');
    const inpSkMemperhatikan = document.getElementById('inpSkMemperhatikan');
    const inpSkKesatu        = document.getElementById('inpSkKesatu');
    const inpSkKedua         = document.getElementById('inpSkKedua');
    const inpSkKetiga        = document.getElementById('inpSkKetiga');
    const inpSkKeempat       = document.getElementById('inpSkKeempat');
    const elTembusanWrap     = elTembusan ? elTembusan.closest('.sr-field') : null;

    const inpSppdSubjudul      = document.getElementById('inpSppdSubjudul');
    const inpSppdPejabat       = document.getElementById('inpSppdPejabat');
    const inpSppdPangkat       = document.getElementById('inpSppdPangkat');
    const inpSppdInstansi      = document.getElementById('inpSppdInstansi');
    const inpSppdMaksud        = document.getElementById('inpSppdMaksud');
    const inpSppdTujuan        = document.getElementById('inpSppdTujuan');
    const inpSppdTglBerangkat  = document.getElementById('inpSppdTglBerangkat');
    const inpSppdTglKembali    = document.getElementById('inpSppdTglKembali');
    const inpSppdLama          = document.getElementById('inpSppdLama');
    const inpSppdBiaya         = document.getElementById('inpSppdBiaya');
    const inpSppdKetLain       = document.getElementById('inpSppdKetLain');
    const chkSppdBelakang      = document.getElementById('chkSppdBelakang');
    const selSppdModeBelakang  = document.getElementById('selSppdModeBelakang');
    const inpSppdJmlBaris      = document.getElementById('inpSppdJmlBaris');
    const selSppdRute          = document.getElementById('selSppdRute');
    const chkSppdSkipMinggu    = document.getElementById('chkSppdSkipMinggu');
    const inpSppdPejabatTujuan = document.getElementById('inpSppdPejabatTujuan');
    const selSppdTtdKanan      = document.getElementById('selSppdTtdKanan');
    const inpSppdNamaTujuan    = document.getElementById('inpSppdNamaTujuan');
    const inpSppdNipTujuan     = document.getElementById('inpSppdNipTujuan');

    const paperEl = document.getElementById('suratPaper');
    const dynCss  = document.getElementById('suratDynamicPageSize');

    function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function fmtTglIndo(iso) {
        if (!iso) return '-';
        const p = String(iso).split('-');
        if (p.length !== 3) return iso;
        const b = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        return parseInt(p[2], 10) + ' ' + (b[parseInt(p[1], 10)] || p[1]) + ' ' + p[0];
    }

    function expandTokens(txt) {
        return String(txt || '')
            .replace(/\{NAMA_SEKOLAH\}/g, KOP_META.nama_sekolah)
            .replace(/\{KECAMATAN\}/g, KOP_META.kecamatan)
            .replace(/\{KABUPATEN\}/g, KOP_META.kabupaten)
            .replace(/\{TAHUN_AJARAN\}/g, KOP_META.tahun_ajaran)
            .replace(/\{KEPALA_SEKOLAH\}/g, KOP_META.kepala_sekolah || 'Kepala Sekolah')
            .replace(/\{NIP_KEPALA\}/g, KOP_META.nip_kepala || '-')
            .replace(/\{KEPERLUAN\}/g, (elKeperluan ? elKeperluan.value : '').trim() || 'keperluan administrasi sekolah');
    }

    function syncPaperSize() {
        const k = elKertas ? elKertas.value : 'A4';
        if (paperEl) paperEl.classList.toggle('f4', k === 'F4');
        document.querySelectorAll('.sr-paper.sr-sppd-back, .sr-paper.sr-bmd-extra').forEach(function (el) {
            el.classList.toggle('f4', k === 'F4');
        });
        const lbl1 = document.getElementById('lblKertasTop');
        const lbl2 = document.getElementById('lblKertasPrev');
        if (lbl1) lbl1.textContent = k;
        if (lbl2) lbl2.textContent = k;
        if (dynCss) {
            dynCss.textContent = k === 'F4'
                ? '@media print { @page { size: 215mm 330mm; margin: 0; } }'
                : '@media print { @page { size: A4 portrait; margin: 0; } }';
        }
    }

    function toRoman(num) {
        const table = [[100,'C'],[90,'XC'],[50,'L'],[40,'XL'],[10,'X'],[9,'IX'],[5,'V'],[4,'IV'],[1,'I']];
        let n = Math.max(1, Math.min(399, parseInt(num, 10) || 1));
        let res = '';
        for (let i = 0; i < table.length; i++) {
            while (n >= table[i][0]) { res += table[i][1]; n -= table[i][0]; }
        }
        return res;
    }

    function fmtTglNoYear(iso) {
        if (!iso) return '-';
        const p = String(iso).split('-');
        if (p.length !== 3) return iso;
        const b = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        return parseInt(p[2], 10) + ' ' + (b[parseInt(p[1], 10)] || p[1]);
    }

    function sppdAutoCalcLama() {
        if (!inpSppdTglBerangkat || !inpSppdTglKembali || !inpSppdLama) return;
        const s = inpSppdTglBerangkat.value;
        let e = inpSppdTglKembali.value || s;
        if (!s) return;
        if (e < s) {
            e = s;
            inpSppdTglKembali.value = s;
        }
        const ds = new Date(s + 'T00:00:00');
        const de = new Date(e + 'T00:00:00');
        const diff = Math.round((de - ds) / 86400000);
        if (diff <= 0) {
            inpSppdLama.value = '1 hari, tanggal ' + fmtTglIndo(s);
        } else {
            const sameYear = s.slice(0, 4) === e.slice(0, 4);
            inpSppdLama.value = diff + ' hari, tanggal ' + (sameYear ? fmtTglNoYear(s) : fmtTglIndo(s)) + ' sampai dengan ' + fmtTglIndo(e);
        }
    }

    function getSppdDatesList(startIso, endIso, skipSun, maxItems) {
        const out = [];
        const s = startIso || (elTanggal ? elTanggal.value : '');
        const e = (endIso && endIso >= s) ? endIso : s;
        if (!s) return [''];
        const cur = new Date(s + 'T00:00:00');
        const lim = new Date(e + 'T00:00:00');
        let guard = 0;
        while (cur <= lim && out.length < (maxItems || 15) && guard < 60) {
            guard++;
            if (!skipSun || cur.getDay() !== 0) {
                const y = cur.getFullYear();
                const m = String(cur.getMonth() + 1).padStart(2, '0');
                const d = String(cur.getDate()).padStart(2, '0');
                out.push(y + '-' + m + '-' + d);
            }
            cur.setDate(cur.getDate() + 1);
        }
        if (out.length === 0) out.push(s);
        return out;
    }

    function updateBioVisibility() {
        const jenis = elJenis ? elJenis.value : 'sk_aktif';
        const cfg = CATALOG[jenis] || CATALOG.sk_aktif;
        const isSppd = (cfg.format === 'sppd');
        const isSk   = (cfg.format === 'keputusan');
        const isBmd  = String(cfg.format || '').indexOf('bmd_') === 0;
        if (blkDinas)   blkDinas.style.display   = (cfg.format === 'dinas') ? 'block' : 'none';
        if (blkSiswa)   blkSiswa.style.display   = (cfg.target === 'siswa' || cfg.target === 'kelas') ? 'block' : 'none';
        if (blkGuru)    blkGuru.style.display    = (cfg.target === 'guru') ? 'block' : 'none';
        if (blkSppd)    blkSppd.style.display    = isSppd ? 'block' : 'none';
        if (blkSk)      blkSk.style.display      = isSk ? 'block' : 'none';
        if (blkAcara)   blkAcara.style.display   = cfg.show_acara ? 'block' : 'none';
        if (blkRedaksi) blkRedaksi.style.display = (isSppd || isBmd) ? 'none' : 'block';
        if (blkBmd)     blkBmd.style.display     = isBmd ? 'block' : 'none';
        if (window.syncBmdEditorVisibility) {
            window.syncBmdEditorVisibility(isBmd ? jenis : '');
        }
        if (blkRedaksi) {
            const hideStdTexts = isSk;
            blkRedaksi.querySelectorAll('.sr-field').forEach(function (fld) {
                if (elTembusanWrap && fld === elTembusanWrap) {
                    fld.style.display = 'block';
                } else {
                    fld.style.display = hideStdTexts ? 'none' : 'block';
                }
            });
            const secT = blkRedaksi.querySelector('.sr-sec-title');
            if (secT) secT.style.display = hideStdTexts ? 'none' : 'block';
        }

        const blkBackCfg = document.getElementById('blkSppdBackCfg');
        if (blkBackCfg && chkSppdBelakang) blkBackCfg.style.display = chkSppdBelakang.checked ? 'block' : 'none';
        const blkCnt = document.getElementById('blkSppdCustomCount');
        const blkRute = document.getElementById('blkSppdRuteCol');
        if (selSppdModeBelakang) {
            const isCustom = selSppdModeBelakang.value === 'custom_count';
            if (blkCnt) blkCnt.style.display = isCustom ? 'block' : 'none';
            if (blkRute) blkRute.style.display = isCustom ? 'none' : 'block';
        }

        /* Pada mode undangan kelas, sembunyikan detail biodata individu bila pilih Semua Siswa Kelas */
        const siswaDetailRows = blkSiswa ? blkSiswa.querySelectorAll('.sr-row2') : [];
        if (siswaDetailRows.length > 1) {
            for (let i = 1; i < siswaDetailRows.length; i++) {
                siswaDetailRows[i].style.display = (cfg.target === 'kelas') ? 'none' : 'grid';
            }
        }
        if (selSiswa && selSiswa.parentElement) {
            selSiswa.parentElement.style.display = (cfg.target === 'kelas') ? 'none' : 'block';
        }
    }

    function buildSppdRightSignHtml(jabatanLabel, fillKepsek) {
        const namaK = KOP_META.kepala_sekolah || '...........................................';
        const nipK  = KOP_META.nip_kepala || '...........................................';
        if (fillKepsek) {
            return '<div class="sr-sppd-back-sign">'
                + '<div>' + esc(jabatanLabel) + '</div>'
                + '<div class="gap"></div>'
                + '<div><strong>' + esc(namaK) + '</strong></div>'
                + '<div>NIP. ' + esc(nipK) + '</div>'
                + '</div>';
        }
        return '<div class="sr-sppd-back-sign">'
            + '<div>' + esc(jabatanLabel) + '</div>'
            + '<div class="gap"></div>'
            + '<div>Nama: ......................................</div>'
            + '<div>NIP &nbsp;&nbsp;: ......................................</div>'
            + '</div>';
    }

    function buildSppdLeftSignHtml() {
        const pjb = (inpSppdPejabatTujuan ? inpSppdPejabatTujuan.value.trim() : '') || 'Pejabat / Panitia Tujuan';
        const nm  = inpSppdNamaTujuan ? inpSppdNamaTujuan.value.trim() : '';
        const np  = inpSppdNipTujuan ? inpSppdNipTujuan.value.trim() : '';
        return '<div class="sr-sppd-back-sign">'
            + '<div>' + esc(pjb) + '</div>'
            + '<div class="gap"></div>'
            + '<div>Nama&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: ' + (nm ? '<strong>' + esc(nm) + '</strong>' : '......................................') + '</div>'
            + '<div>NIK./NIP: ' + (np ? esc(np) : '......................................') + '</div>'
            + '</div>';
    }

    function renderSppdPreview() {
        const cfg = CATALOG.sppd || {};
        const instansi = (inpSppdInstansi ? inpSppdInstansi.value.trim() : '') || KOP_META.nama_sekolah;
        const tujuan   = (inpSppdTujuan ? inpSppdTujuan.value.trim() : '') || '-';
        const tglBer   = inpSppdTglBerangkat ? inpSppdTglBerangkat.value : (elTanggal ? elTanggal.value : '');
        const tglKem   = inpSppdTglKembali ? inpSppdTglKembali.value : tglBer;
        const k = elKertas ? elKertas.value : 'A4';

        document.getElementById('prevSppdJudul').textContent = (elJudul ? elJudul.value : cfg.judul) || 'SURAT PERINTAH PERJALANAN DINAS (SPPD)';
        const subEl = document.getElementById('prevSppdSubjudul');
        const subTxt = inpSppdSubjudul ? inpSppdSubjudul.value.trim() : '';
        subEl.textContent = subTxt;
        subEl.style.display = subTxt ? 'block' : 'none';

        document.getElementById('prevSppdNomor').textContent = elNomor ? elNomor.value : '';
        document.getElementById('prevSppdLead').textContent = (elPembuka && elPembuka.value.trim()) ? elPembuka.value.trim() : (cfg.isi_pembuka || '');
        document.getElementById('prevSppdTempat').textContent = KOP_META.tempat_ttd;
        document.getElementById('prevSppdTanggal').textContent = fmtTglIndo(elTanggal ? elTanggal.value : '');

        const sppdRows = [
            ['1. Pejabat pemberi perintah', inpSppdPejabat ? inpSppdPejabat.value : '', false],
            ['2. Nama peserta / pegawai yang diperintahkan', inpBioNama ? inpBioNama.value : '', true],
            ['3. NIP/NUPTK (jika ada)', inpBioNip ? inpBioNip.value : '-', false],
            ['4. Pangkat/Golongan/Jabatan', (inpSppdPangkat && inpSppdPangkat.value.trim()) ? inpSppdPangkat.value : (inpBioJabatan ? inpBioJabatan.value : '-'), false],
            ['5. Instansi / sekolah asal', instansi, false],
            ['6. Maksud perjalanan dinas', inpSppdMaksud ? inpSppdMaksud.value : '-', false],
            ['7. Tempat tujuan', tujuan, false],
            ['8. Lama perjalanan dinas', inpSppdLama ? inpSppdLama.value : '-', false],
            ['9. Tanggal berangkat', fmtTglIndo(tglBer), false],
            ['10. Tanggal kembali/tiba di tempat asal', fmtTglIndo(tglKem), false],
            ['11. Pembebanan biaya / sumber dana', inpSppdBiaya ? inpSppdBiaya.value : '-', false],
            ['12. Keterangan lain', inpSppdKetLain ? inpSppdKetLain.value : '-', false],
        ];
        let tblHtml = '';
        sppdRows.forEach(function (r) {
            tblHtml += '<tr><td>' + esc(r[0]) + '</td><td>' + (r[2] ? '<strong>' + esc(r[1] || '-') + '</strong>' : esc(r[1] || '-')) + '</td></tr>';
        });
        document.getElementById('prevSppdRows').innerHTML = tblHtml;

        const backHost = document.getElementById('prevSppdBackContainer');
        const showBack = !!(chkSppdBelakang && chkSppdBelakang.checked);
        if (!showBack) {
            paperEl.classList.remove('sr-has-back');
            backHost.style.display = 'none';
            backHost.innerHTML = '';
            return;
        }

        const modeBack  = selSppdModeBelakang ? selSppdModeBelakang.value : 'auto_dates';
        const skipSun   = !!(chkSppdSkipMinggu && chkSppdSkipMinggu.checked);
        const ttdMode   = selSppdTtdKanan ? selSppdTtdKanan.value : 'kepsek_i_akhir';
        const ruteMode  = selSppdRute ? selSppdRute.value : 'pp_sekolah';
        const kepLbl    = 'Kepala Sekolah ' + instansi;

        let midRowsDates = [];
        if (modeBack === 'single') {
            midRowsDates = [tglBer, tglKem || tglBer];
        } else if (modeBack === 'custom_count') {
            const cnt = Math.max(1, Math.min(14, parseInt(inpSppdJmlBaris ? inpSppdJmlBaris.value : '3', 10) || 3));
            const rawDates = getSppdDatesList(tglBer, tglKem, skipSun, cnt);
            for (let i = 0; i < cnt; i++) {
                midRowsDates.push(rawDates[Math.min(i, rawDates.length - 1)] || tglBer);
            }
        } else {
            const dList = getSppdDatesList(tglBer, tglKem, skipSun, 14);
            if (dList.length === 1) {
                midRowsDates = [dList[0], tglKem || dList[0]];
            } else {
                midRowsDates = dList;
            }
        }

        const fillRowI     = (ttdMode === 'kepsek_i_akhir' || ttdMode === 'kepsek_semua');
        const fillMidRight = (ttdMode === 'kepsek_semua');
        const fillFinal    = (ttdMode === 'kepsek_i_akhir' || ttdMode === 'kepsek_semua');

        const sections = [];
        // Section I (Right column only)
        sections.push(
            '<div class="sr-sppd-sec"><div class="sr-sppd-cols">'
            + '<div></div>'
            + '<div>'
            + '<table class="sr-sppd-mini">'
            + '<tr><td class="lbl"><strong>I.</strong> Berangkat dari</td><td class="sep">:</td><td>' + esc(instansi) + '</td></tr>'
            + '<tr><td class="lbl">&nbsp;&nbsp;&nbsp;Ke</td><td class="sep">:</td><td>' + esc(tujuan) + '</td></tr>'
            + '<tr><td class="lbl">&nbsp;&nbsp;&nbsp;Pada tanggal</td><td class="sep">:</td><td>' + esc(fmtTglIndo(tglBer)) + '</td></tr>'
            + '</table>'
            + buildSppdRightSignHtml(kepLbl, fillRowI)
            + '</div></div></div>'
        );

        const totalMid = midRowsDates.length;
        for (let idx = 0; idx < totalMid; idx++) {
            const rom = toRoman(idx + 2);
            const dtStr = fmtTglIndo(midRowsDates[idx]);
            const isLast = (idx === totalMid - 1);
            const secHeading = isLast
                ? (rom + '. TIBA DI / TIBA KEMBALI')
                : (rom + '. TIBA DI / BERANGKAT DARI');

            const leftHtml =
                '<table class="sr-sppd-mini">'
                + '<tr><td class="lbl">Tiba di</td><td class="sep">:</td><td>' + esc(tujuan) + '</td></tr>'
                + '<tr><td class="lbl">Pada tanggal</td><td class="sep">:</td><td>' + esc(dtStr) + '</td></tr>'
                + '</table>'
                + buildSppdLeftSignHtml();

            let rightHtml = '';
            if (isLast) {
                rightHtml =
                    '<table class="sr-sppd-mini">'
                    + '<tr><td class="lbl">Tiba kembali</td><td class="sep">:</td><td>' + esc(instansi) + '</td></tr>'
                    + '<tr><td class="lbl">Pada tanggal</td><td class="sep">:</td><td>' + esc(fmtTglIndo(tglKem)) + '</td></tr>'
                    + '</table>'
                    + buildSppdRightSignHtml(kepLbl, fillFinal);
            } else {
                const asalRow = (ruteMode === 'loka_tujuan') ? tujuan : instansi;
                const keRow   = (ruteMode === 'loka_tujuan' && totalMid === 2 && idx === 0) ? instansi : tujuan;
                rightHtml =
                    '<table class="sr-sppd-mini">'
                    + '<tr><td class="lbl">Berangkat dari</td><td class="sep">:</td><td>' + esc(asalRow) + '</td></tr>'
                    + '<tr><td class="lbl">Ke</td><td class="sep">:</td><td>' + esc(keRow) + '</td></tr>'
                    + '<tr><td class="lbl">Pada tanggal</td><td class="sep">:</td><td>' + esc(dtStr) + '</td></tr>'
                    + '</table>'
                    + buildSppdRightSignHtml(kepLbl, fillMidRight);
            }

            sections.push(
                '<div class="sr-sppd-sec">'
                + '<div class="sr-sppd-sec-title">' + esc(secHeading) + '</div>'
                + '<div class="sr-sppd-cols"><div>' + leftHtml + '</div><div>' + rightHtml + '</div></div>'
                + '</div>'
            );
        }

        const verifyTxt = (elPenutup && elPenutup.value.trim()) ? elPenutup.value.trim() : (cfg.isi_penutup || '');
        const verifyHtml =
            '<div class="sr-sppd-verify-wrap">'
            + '<div class="sr-sppd-verify-box">'
            + '<div>' + esc(verifyTxt) + '</div>'
            + '<div style="margin-top:4px">' + esc(kepLbl) + '</div>'
            + '<div class="gap"></div>'
            + '<div><strong>' + esc(KOP_META.kepala_sekolah || '________________________') + '</strong></div>'
            + '<div>NIP: ' + esc(KOP_META.nip_kepala || '-') + '</div>'
            + '</div></div>';

        // Paginate ~4 sections per sheet cleanly (up to 5 on F4) so printing matches official 4-page layout
        const perPage = (k === 'F4') ? 5 : 4;
        const pages = [];
        for (let i = 0; i < sections.length; i += perPage) {
            pages.push(sections.slice(i, i + perPage).join(''));
        }
        if (pages.length === 0) pages.push('');
        pages[pages.length - 1] += verifyHtml;

        let sheetsHtml = '';
        pages.forEach(function (pgHtml) {
            sheetsHtml += '<article class="sr-paper sr-sppd-back' + (k === 'F4' ? ' f4' : '') + '">' + pgHtml + '</article>';
        });

        paperEl.classList.add('sr-has-back');
        backHost.style.display = 'flex';
        backHost.innerHTML = sheetsHtml;
    }

    function renderSkPreview() {
        const tentang = expandTokens(inpSkTentang ? inpSkTentang.value : '');
        const judulSk = expandTokens(elJudul ? elJudul.value : ('KEPUTUSAN KEPALA ' + KOP_META.nama_sekolah));
        document.getElementById('prevSkJudul').textContent = judulSk.toUpperCase();
        document.getElementById('prevSkNomor').textContent = elNomor ? elNomor.value : '';
        document.getElementById('prevSkTentang').textContent = tentang.toUpperCase();
        document.getElementById('prevSkMenimbang').textContent = expandTokens(inpSkMenimbang ? inpSkMenimbang.value : '');
        document.getElementById('prevSkMengingat').textContent = expandTokens(inpSkMengingat ? inpSkMengingat.value : '');

        const mempTxt = expandTokens(inpSkMemperhatikan ? inpSkMemperhatikan.value : '').trim();
        const mempRow = document.getElementById('prevSkMemperhatikanRow');
        if (mempRow) mempRow.style.display = mempTxt ? 'table-row' : 'none';
        document.getElementById('prevSkMemperhatikan').textContent = mempTxt;

        document.getElementById('prevSkMenetapkanLine').textContent = 'KEPUTUSAN KEPALA ' + KOP_META.nama_sekolah + ' TENTANG ' + tentang.toUpperCase();
        document.getElementById('prevSkKesatu').textContent = expandTokens(inpSkKesatu ? inpSkKesatu.value : '');

        const cfg = CATALOG[elJenis ? elJenis.value : ''] || {};
        const skBioTbl = document.getElementById('prevSkBioTable');
        if (skBioTbl) {
            if (cfg.target === 'guru' && inpBioNama && inpBioNama.value.trim() !== '') {
                skBioTbl.innerHTML =
                    '<tr><td class="lbl">Nama Lengkap</td><td class="sep">:</td><td><strong>' + esc(inpBioNama.value) + '</strong></td></tr>'
                    + '<tr><td class="lbl">NIP / NUPTK</td><td class="sep">:</td><td>' + esc(inpBioNip ? inpBioNip.value : '-') + '</td></tr>'
                    + '<tr><td class="lbl">Jabatan / Tugas</td><td class="sep">:</td><td>' + esc(inpBioJabatan ? inpBioJabatan.value : '-') + '</td></tr>'
                    + '<tr><td class="lbl">Unit Kerja</td><td class="sep">:</td><td>' + esc(KOP_META.nama_sekolah) + '</td></tr>';
                skBioTbl.style.display = 'table';
            } else {
                skBioTbl.innerHTML = '';
                skBioTbl.style.display = 'none';
            }
        }

        function setSkRow(rowId, valId, text) {
            const v = expandTokens(text || '').trim();
            const r = document.getElementById(rowId);
            const el = document.getElementById(valId);
            if (r) r.style.display = v ? 'table-row' : 'none';
            if (el) el.textContent = v;
        }
        setSkRow('prevSkKeduaRow', 'prevSkKedua', inpSkKedua ? inpSkKedua.value : '');
        setSkRow('prevSkKetigaRow', 'prevSkKetiga', inpSkKetiga ? inpSkKetiga.value : '');
        setSkRow('prevSkKeempatRow', 'prevSkKeempat', inpSkKeempat ? inpSkKeempat.value : '');

        document.getElementById('prevSkTanggal').textContent = fmtTglIndo(elTanggal ? elTanggal.value : '');
        document.getElementById('prevSkTembusan').textContent = (elTembusan && elTembusan.value.trim() !== '')
            ? ("Tembusan:\n" + elTembusan.value.trim())
            : '';
    }

    function renderPreview() {
        syncPaperSize();
        const jenis = elJenis ? elJenis.value : 'sk_aktif';
        const cfg = CATALOG[jenis] || CATALOG.sk_aktif;
        const isSppd = (cfg.format === 'sppd');
        const isSk   = (cfg.format === 'keputusan');
        const isBmd  = String(cfg.format || '').indexOf('bmd_') === 0;
        const stdWrap = document.getElementById('prevStandardWrap');
        const skWrap  = document.getElementById('prevSkWrap');
        const sppdFrontWrap = document.getElementById('prevSppdFrontWrap');
        const bmdFrontWrap  = document.getElementById('prevBmdFrontWrap');
        const backHost      = document.getElementById('prevSppdBackContainer');
        const bmdExtraHost  = document.getElementById('prevBmdExtraContainer');

        if (!isBmd) {
            if (paperEl) paperEl.style.display = 'block';
            if (bmdFrontWrap) { bmdFrontWrap.style.display = 'none'; bmdFrontWrap.innerHTML = ''; }
            if (bmdExtraHost) { bmdExtraHost.style.display = 'none'; bmdExtraHost.innerHTML = ''; }
        }

        if (isBmd) {
            if (stdWrap) stdWrap.style.display = 'none';
            if (skWrap)  skWrap.style.display = 'none';
            if (sppdFrontWrap) sppdFrontWrap.style.display = 'none';
            if (backHost) { backHost.style.display = 'none'; backHost.innerHTML = ''; }
            if (window.renderBmdPreview) window.renderBmdPreview(jenis, cfg);
            return;
        }
        if (isSppd) {
            if (stdWrap) stdWrap.style.display = 'none';
            if (skWrap)  skWrap.style.display = 'none';
            if (sppdFrontWrap) sppdFrontWrap.style.display = 'block';
            renderSppdPreview();
            return;
        }
        if (isSk) {
            if (stdWrap) stdWrap.style.display = 'none';
            if (sppdFrontWrap) sppdFrontWrap.style.display = 'none';
            if (skWrap)  skWrap.style.display = 'block';
            if (paperEl) paperEl.classList.remove('sr-has-back');
            if (backHost) { backHost.style.display = 'none'; backHost.innerHTML = ''; }
            renderSkPreview();
            return;
        }

        if (stdWrap) stdWrap.style.display = 'block';
        if (skWrap)  skWrap.style.display = 'none';
        if (sppdFrontWrap) sppdFrontWrap.style.display = 'none';
        if (paperEl) paperEl.classList.remove('sr-has-back');
        if (backHost) { backHost.style.display = 'none'; backHost.innerHTML = ''; }

        const isDinas = (cfg.format === 'dinas');

        document.getElementById('prevTitleBlk').style.display = isDinas ? 'none' : 'block';
        document.getElementById('prevDinasBlk').style.display = isDinas ? 'flex' : 'none';

        document.getElementById('prevJudul').textContent = (elJudul ? elJudul.value : cfg.judul) || cfg.judul;
        document.getElementById('prevNomorKet').textContent = elNomor ? elNomor.value : '';
        document.getElementById('prevNomorDinas').textContent = elNomor ? elNomor.value : '';
        document.getElementById('prevLampiran').textContent = elLampiran ? elLampiran.value : '-';
        document.getElementById('prevPerihal').textContent = elPerihal ? elPerihal.value : '';
        document.getElementById('prevKepada').textContent = elKepada ? elKepada.value : '';
        document.getElementById('prevDiTempat').textContent = elDiTempat ? elDiTempat.value : 'Tempat';

        const tglText = KOP_META.tempat_ttd + ', ' + fmtTglIndo(elTanggal ? elTanggal.value : '');
        document.getElementById('prevTglAtas').textContent = tglText;
        document.getElementById('prevTtdTanggal').textContent = tglText;

        document.getElementById('prevPembuka').textContent = expandTokens(elPembuka ? elPembuka.value : '');
        document.getElementById('prevPenutup').textContent = expandTokens(elPenutup ? elPenutup.value : '');
        document.getElementById('prevTembusan').textContent = (elTembusan && elTembusan.value.trim() !== '')
            ? ("Tembusan:\n" + elTembusan.value.trim())
            : '';

        const bioTbl = document.getElementById('prevBioTable');
        let rowsHtml = '';
        function addRow(label, val, boldVal) {
            rowsHtml += '<tr><td class="lbl">' + esc(label) + '</td><td class="sep">:</td><td>' + (boldVal ? '<strong>' + esc(val || '-') + '</strong>' : esc(val || '-')) + '</td></tr>';
        }
        if (cfg.target === 'siswa') {
            addRow('Nama Lengkap', inpBioNama ? inpBioNama.value : '', true);
            addRow('NISN / NIS', inpBioNis ? inpBioNis.value : '', false);
            addRow('Tempat, Tanggal Lahir', inpBioTtl ? inpBioTtl.value : '', false);
            addRow('Jenis Kelamin', inpBioJk ? inpBioJk.value : '', false);
            addRow('Kelas', inpBioKelas ? inpBioKelas.value : '', false);
            addRow('Nama Orang Tua / Wali', inpBioOrtu ? inpBioOrtu.value : '', false);
            addRow('Alamat', inpBioAlamat ? inpBioAlamat.value : '', false);
        } else if (cfg.target === 'guru') {
            addRow('Nama Lengkap', inpBioNama ? inpBioNama.value : '', true);
            addRow('NIP', inpBioNip ? inpBioNip.value : '', false);
            addRow('Jabatan / Tugas', inpBioJabatan ? inpBioJabatan.value : '', false);
            addRow('Unit Kerja', KOP_META.nama_sekolah, false);
        }
        if (cfg.show_acara) {
            addRow('Hari / Tanggal', inpAcHari ? inpAcHari.value : '', false);
            addRow('Waktu', inpAcWaktu ? inpAcWaktu.value : '', false);
            addRow('Tempat', inpAcTempat ? inpAcTempat.value : '', false);
            if (jenis !== 'surat_tugas') {
                addRow('Acara / Kegiatan', inpAcMateri ? inpAcMateri.value : '', false);
            }
        }
        bioTbl.innerHTML = rowsHtml;
        bioTbl.style.display = rowsHtml ? 'table' : 'none';
    }

    function applyTemplateDefaults(jenis, keepBio) {
        const cfg = CATALOG[jenis] || CATALOG.sk_aktif;
        if (elJenis) elJenis.value = jenis;
        if (elFormat) elFormat.value = cfg.format;
        if (elJudul) elJudul.value = expandTokens(cfg.judul);
        if (elPerihal) elPerihal.value = expandTokens(cfg.perihal);
        if (elKeperluan) elKeperluan.value = expandTokens(cfg.keperluan_default);
        if (elPembuka) elPembuka.value = expandTokens(cfg.isi_pembuka);
        if (elPenutup) elPenutup.value = expandTokens(cfg.isi_penutup);
        if (inpSkTentang) inpSkTentang.value = expandTokens(cfg.sk_tentang || '');
        if (inpSkMenimbang) inpSkMenimbang.value = expandTokens(cfg.sk_menimbang || '');
        if (inpSkMengingat) inpSkMengingat.value = expandTokens(cfg.sk_mengingat || '');
        if (inpSkMemperhatikan) inpSkMemperhatikan.value = expandTokens(cfg.sk_memperhatikan || '');
        if (inpSkKesatu) inpSkKesatu.value = expandTokens(cfg.sk_kesatu || '');
        if (inpSkKedua) inpSkKedua.value = expandTokens(cfg.sk_kedua || '');
        if (inpSkKetiga) inpSkKetiga.value = expandTokens(cfg.sk_ketiga || '');
        if (inpSkKeempat) inpSkKeempat.value = expandTokens(cfg.sk_keempat || '');
        if (elKepada) {
            if (cfg.target === 'kelas' && selKlsSiswa) {
                const kTxt = selKlsSiswa.value === '0'
                    ? 'Seluruh Bapak/Ibu Orang Tua / Wali Murid'
                    : ('Bapak/Ibu Orang Tua / Wali Murid ' + selKlsSiswa.options[selKlsSiswa.selectedIndex].textContent);
                elKepada.value = kTxt;
            } else if (jenis === 'panggilan_ortu' && inpBioNama && inpBioNama.value) {
                elKepada.value = 'Orang Tua / Wali dari ' + inpBioNama.value + ' (' + (inpBioKelas ? inpBioKelas.value : '-') + ')';
            } else {
                elKepada.value = expandTokens(cfg.kepada_default || '');
            }
        }
        if (inpAcMateri) inpAcMateri.value = expandTokens(cfg.keperluan_default);
        document.querySelectorAll('#suratTemplateBar .sr-tpl-btn').forEach(function (b) {
            b.classList.toggle('active', b.getAttribute('data-tpl') === jenis);
        });
        if (!keepBio) {
            if (cfg.target === 'guru' && selGuru && guruById[selGuru.value]) {
                fillFromGuru(selGuru.value);
            } else if (cfg.target === 'siswa' && selSiswa && siswaById[selSiswa.value]) {
                fillFromSiswa(selSiswa.value);
            }
        }
        if (!HAS_LOADED_ARCHIVE && !userEditedNomor) {
            refreshNomorFromServer(false);
        }
        updateBioVisibility();
        renderPreview();
    }

    function fillFromSiswa(sid) {
        const s = siswaById[String(sid)];
        if (!s) return;
        if (inpBioNama) inpBioNama.value = s.nama;
        if (inpBioNis) inpBioNis.value = (s.nisn || '-') + ' / ' + (s.nis || '-');
        if (inpBioTtl) inpBioTtl.value = s.ttl || '-';
        if (inpBioJk) inpBioJk.value = s.jk || '-';
        if (inpBioKelas) inpBioKelas.value = s.kelas || '-';
        if (inpBioOrtu) inpBioOrtu.value = s.ortu || '-';
        if (inpBioAlamat) inpBioAlamat.value = s.alamat || '-';
        if (elJenis && elJenis.value === 'panggilan_ortu' && elKepada) {
            elKepada.value = 'Orang Tua / Wali dari ' + s.nama + ' (' + (s.kelas || '-') + ')';
        }
        renderPreview();
    }

    function fillFromGuru(gid) {
        const g = guruById[String(gid)];
        if (!g) return;
        if (inpBioNama) inpBioNama.value = g.nama;
        if (inpGuruNama) inpGuruNama.value = g.nama;
        if (inpBioNip) inpBioNip.value = g.nip || '-';
        if (inpBioJabatan) inpBioJabatan.value = g.jabatan || 'Guru';
        if (inpSppdPangkat) inpSppdPangkat.value = g.jabatan || 'Guru';
        renderPreview();
    }

    /* Filter Kategori & Pencarian Template Surat */
    const tplSearchInp = document.getElementById('suratTplSearch');
    const catTabs = document.querySelectorAll('#suratCatTabs .sr-cat-tab');
    let activeTplCat = (CATALOG[elJenis ? elJenis.value : 'sk_aktif'] || {}).category || 'kesiswaan';

    function filterTemplateButtons() {
        const q = (tplSearchInp ? tplSearchInp.value : '').trim().toLowerCase();
        document.querySelectorAll('#suratTemplateBar .sr-tpl-btn').forEach(function (el) {
            const cat = el.getAttribute('data-cat') || 'kesiswaan';
            const hay = el.getAttribute('data-search') || '';
            const matchCat = (q !== '' || activeTplCat === 'all' || cat === activeTplCat);
            const matchText = (!q || hay.indexOf(q) !== -1);
            el.style.display = (matchCat && matchText) ? 'inline-flex' : 'none';
        });
        catTabs.forEach(function (t) {
            t.classList.toggle('active', !q && t.getAttribute('data-cat') === activeTplCat);
        });
    }

    catTabs.forEach(function (tab) {
        tab.addEventListener('click', function () {
            activeTplCat = tab.getAttribute('data-cat') || 'all';
            if (tplSearchInp) tplSearchInp.value = '';
            filterTemplateButtons();
        });
    });
    if (tplSearchInp) tplSearchInp.addEventListener('input', filterTemplateButtons);
    filterTemplateButtons();

    document.querySelectorAll('#suratTemplateBar .sr-tpl-btn[data-tpl]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const tplKey = btn.getAttribute('data-tpl');
            const btnCat = btn.getAttribute('data-cat');
            if (btnCat) activeTplCat = btnCat;
            applyTemplateDefaults(tplKey, false);
            filterTemplateButtons();
        });
    });

    /* Helper Sisipkan Nama Guru ke Diktum KESATU SK */
    const btnSkIns = document.getElementById('btnSkInsertGuru');
    const selSkIns = document.getElementById('selSkInsertGuru');
    if (btnSkIns && selSkIns && inpSkKesatu) {
        btnSkIns.addEventListener('click', function () {
            const val = selSkIns.value.trim();
            if (!val) return;
            const cur = inpSkKesatu.value.trim();
            inpSkKesatu.value = (cur ? cur + "\n- " : "- ") + val;
            selSkIns.value = '';
            renderPreview();
        });
    }

    if (selKlsSiswa && selSiswa) {
        selKlsSiswa.addEventListener('change', function () {
            const kId = selKlsSiswa.value;
            let firstVisible = null;
            Array.from(selSiswa.options).forEach(function (opt) {
                if (opt.value === '0') return;
                const match = (kId === '0' || opt.getAttribute('data-kelas-id') === kId);
                opt.style.display = match ? '' : 'none';
                if (match && !firstVisible) firstVisible = opt.value;
            });
            if (elJenis && elJenis.value === 'undangan_ortu' && elKepada) {
                elKepada.value = kId === '0'
                    ? 'Seluruh Bapak/Ibu Orang Tua / Wali Murid'
                    : ('Bapak/Ibu Orang Tua / Wali Murid ' + selKlsSiswa.options[selKlsSiswa.selectedIndex].textContent);
            } else if (firstVisible) {
                selSiswa.value = firstVisible;
                fillFromSiswa(firstVisible);
            }
            renderPreview();
        });
        selSiswa.addEventListener('change', function () {
            fillFromSiswa(selSiswa.value);
        });
    }

    if (selGuru) {
        selGuru.addEventListener('change', function () {
            fillFromGuru(selGuru.value);
        });
    }
    if (inpGuruNama && inpBioNama) {
        inpGuruNama.addEventListener('input', function () {
            inpBioNama.value = inpGuruNama.value;
            renderPreview();
        });
    }

    if (elKeperluan) {
        elKeperluan.addEventListener('input', function () {
            const jenis = elJenis ? elJenis.value : 'sk_aktif';
            const cfg = CATALOG[jenis];
            if (cfg && elPenutup) {
                elPenutup.value = expandTokens(cfg.isi_penutup);
            }
            renderPreview();
        });
    }

    let userCustomKode = '';

    function syncKodeCepatFromNomor() {
        if (!selKodeCepat || !elNomor) return;
        const pfx = String(elNomor.value || '').split('/')[0].trim();
        if (!pfx) return;
        const hasOpt = Array.from(selKodeCepat.options).some(function (o) { return o.value === pfx; });
        if (hasOpt) selKodeCepat.value = pfx;
    }

    function buildLocalFallbackNomor(jenis, dStr, kodeOverride) {
        const yrMatch = String(dStr || '').match(/^(\d{4})-/);
        const yr = yrMatch ? yrMatch[1] : String(new Date().getFullYear());
        const kode = kodeOverride || (KOP_META.kode_map && KOP_META.kode_map[jenis]) || KOP_META.kode || '400.3.5';
        const curM = String(elNomor ? elNomor.value : (KOP_META.next_nomor || '')).match(/^[^/]+\/(\d+)/);
        const nextM = String(KOP_META.next_nomor || '').match(/^[^/]+\/(\d+)/);
        const seq = curM ? curM[1] : (nextM ? nextM[1] : '001');
        return kode + '/' + seq + '/' + (KOP_META.npsn || KOP_META.singkatan || '20201005') + '-' + yr;
    }

    function refreshNomorFromServer(force) {
        if (!elNomor) return;
        const jenis = elJenis ? elJenis.value : 'sk_aktif';
        const dStr  = elTanggal ? elTanggal.value : '';
        if (force) userEditedNomor = false;
        const kodeUse = userCustomKode || '';
        elNomor.value = buildLocalFallbackNomor(jenis, dStr, kodeUse);
        syncKodeCepatFromNomor();
        renderPreview();

        const qs = '?ajax=next_nomor&jenis=' + encodeURIComponent(jenis)
            + '&tanggal=' + encodeURIComponent(dStr)
            + (kodeUse ? ('&kode=' + encodeURIComponent(kodeUse)) : '');
        fetch(qs)
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.ok || !res.nomor) return;
                if (force || !userEditedNomor) {
                    elNomor.value = res.nomor;
                    syncKodeCepatFromNomor();
                    renderPreview();
                }
            })
            .catch(function () {});
    }

    if (selKodeCepat && elNomor) {
        selKodeCepat.addEventListener('change', function () {
            const k = selKodeCepat.value || '400.3.5';
            userCustomKode = k;
            const curVal = String(elNomor.value || '').trim();
            const restMatch = curVal.match(/^[^/]+(\/.*)$/);
            if (restMatch) {
                elNomor.value = k + restMatch[1];
            } else {
                elNomor.value = buildLocalFallbackNomor(elJenis ? elJenis.value : 'sk_aktif', elTanggal ? elTanggal.value : '', k);
            }
            renderPreview();
        });
    }

    if (elNomor) {
        elNomor.addEventListener('input', function () {
            userEditedNomor = true;
            syncKodeCepatFromNomor();
        });
        syncKodeCepatFromNomor();
    }
    if (elTanggal) {
        elTanggal.addEventListener('change', function () {
            if (!HAS_LOADED_ARCHIVE && !userEditedNomor) {
                refreshNomorFromServer(false);
            }
        });
    }
    document.getElementById('btnResetNomor')?.addEventListener('click', function () {
        userCustomKode = '';
        refreshNomorFromServer(true);
    });

    const formEl = document.getElementById('suratEditorForm');
    if (formEl) {
        formEl.addEventListener('input', renderPreview);
        formEl.addEventListener('change', function () {
            updateBioVisibility();
            renderPreview();
        });
    }
    if (inpSppdTglBerangkat) {
        inpSppdTglBerangkat.addEventListener('change', function () {
            sppdAutoCalcLama();
            renderPreview();
        });
    }
    if (inpSppdTglKembali) {
        inpSppdTglKembali.addEventListener('change', function () {
            sppdAutoCalcLama();
            renderPreview();
        });
    }

    function doPrintSurat() {
        renderPreview();
        window.print();
    }
    document.getElementById('btnPrintSurat')?.addEventListener('click', doPrintSurat);
    document.getElementById('btnPrintSuratBottom')?.addEventListener('click', doPrintSurat);

    /* Modal KOP */
    const kopModal = document.getElementById('kopModal');
    function openKop() { if (kopModal) { kopModal.classList.add('open'); kopModal.setAttribute('aria-hidden', 'false'); } }
    function closeKop() { if (kopModal) { kopModal.classList.remove('open'); kopModal.setAttribute('aria-hidden', 'true'); } }
    document.getElementById('btnOpenKopModal')?.addEventListener('click', openKop);
    document.getElementById('btnCloseKopModal')?.addEventListener('click', closeKop);
    document.getElementById('btnCancelKopModal')?.addEventListener('click', closeKop);
    kopModal?.addEventListener('click', function (e) { if (e.target === kopModal) closeKop(); });

    /* Filter Arsip (Teks & Tahun Agenda) */
    const arsipSearch = document.getElementById('arsipSearch');
    const arsipTahun  = document.getElementById('arsipTahunFilter');
    function applyArsipFilter() {
        const q = (arsipSearch ? arsipSearch.value : '').trim().toLowerCase();
        const y = arsipTahun ? arsipTahun.value : '';
        document.querySelectorAll('#arsipTable tbody tr[data-arsip-search]').forEach(function (tr) {
            const hay = tr.getAttribute('data-arsip-search') || '';
            const yr  = tr.getAttribute('data-arsip-year') || '';
            const okText = (!q || hay.indexOf(q) !== -1);
            const okYear = (!y || yr === y);
            tr.style.display = (okText && okYear) ? '' : 'none';
        });
    }
    if (arsipSearch) arsipSearch.addEventListener('input', applyArsipFilter);
    if (arsipTahun) arsipTahun.addEventListener('change', applyArsipFilter);

    window.__triggerSuratPreview = renderPreview;

    /* Init */
    const initCfg = CATALOG[elJenis ? elJenis.value : 'sk_aktif'] || CATALOG.sk_aktif;
    const isInitBmd = String(initCfg.format || '').indexOf('bmd_') === 0;
    const hasUnexpandedSk = (initCfg.format === 'keputusan' && (
        (elJudul && elJudul.value.indexOf('{') !== -1) ||
        (inpSkTentang && inpSkTentang.value.indexOf('{') !== -1)
    ));
    const missingStdBody = (!HAS_LOADED_ARCHIVE && initCfg.format !== 'keputusan' && initCfg.format !== 'sppd' && !isInitBmd && (!elPembuka.value.trim() || !elPenutup.value.trim()));
    const missingSkBody  = (!HAS_LOADED_ARCHIVE && initCfg.format === 'keputusan' && (!inpSkTentang || !inpSkTentang.value.trim() || hasUnexpandedSk));
    if (missingStdBody || missingSkBody) {
        applyTemplateDefaults(elJenis ? elJenis.value : 'sk_aktif', true);
    } else {
        updateBioVisibility();
        renderPreview();
    }

    <?php if (($_GET['autoprint'] ?? '') === '1'): ?>
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 200);
    });
    <?php endif; ?>
})();
</script>
</body>
</html>
