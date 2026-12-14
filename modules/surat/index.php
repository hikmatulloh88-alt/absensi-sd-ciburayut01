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

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01'];
$menu_aktif = 'buat_surat';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Buat Surat Resmi Sekolah';

surat_ensure_schema($koneksi);
$kop = surat_get_kop($koneksi, $school_id, $school_ctx);
$catalog = surat_catalog();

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
        $k_kode   = mb_substr(trim((string)($_POST['kode_klasifikasi'] ?? '421.2')), 0, 30) ?: '421.2';
        $k_sing   = mb_substr(trim((string)($_POST['singkatan_instansi'] ?? '')), 0, 40) ?: 'SEKOLAH';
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
                    "INSERT INTO surat_setting (school_id, kop_baris_1, kop_baris_2, kop_baris_3, kop_alamat, kop_kontak, kode_klasifikasi, singkatan_instansi, tempat_ttd, kepala_sekolah, nip_kepala, logo_kiri, logo_kanan)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       kop_baris_1 = VALUES(kop_baris_1),
                       kop_baris_2 = VALUES(kop_baris_2),
                       kop_baris_3 = VALUES(kop_baris_3),
                       kop_alamat = VALUES(kop_alamat),
                       kop_kontak = VALUES(kop_kontak),
                       kode_klasifikasi = VALUES(kode_klasifikasi),
                       singkatan_instansi = VALUES(singkatan_instansi),
                       tempat_ttd = VALUES(tempat_ttd),
                       kepala_sekolah = VALUES(kepala_sekolah),
                       nip_kepala = VALUES(nip_kepala),
                       logo_kiri = VALUES(logo_kiri),
                       logo_kanan = VALUES(logo_kanan)"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'issssssssssss', $school_id, $k_baris1, $k_baris2, $k_baris3, $k_alamat, $k_kontak, $k_kode, $k_sing, $k_tempat, $k_kepsek, $k_nip, $logo_kiri, $logo_kanan);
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
        ];

        if ($nomor === '') {
            $nomor = surat_next_number($koneksi, $school_id, $kop, $tgl);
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
    $qg = @mysqli_query($koneksi, "SELECT id_guru, nip, nama, jabatan, jenis_ptk FROM guru WHERE status='Aktif' AND $sch_k ORDER BY nama ASC");
    if ($qg) {
        while ($r = mysqli_fetch_assoc($qg)) {
            $guru_list[] = [
                'id'      => (int)$r['id_guru'],
                'nama'    => (string)($r['nama'] ?? ''),
                'nip'     => trim((string)($r['nip'] ?? '')) ?: '-',
                'jabatan' => trim((string)($r['jabatan'] ?? $r['jenis_ptk'] ?? 'Guru')) ?: 'Guru',
            ];
        }
    }
} catch (Throwable $e) {
    error_log('[surat/index guru] ' . $e->getMessage());
}

/* Muat Arsip Surat */
$arsip_list = [];
$loaded_row = null;
try {
    $sch_a = surat_school_where('', $school_id);
    $qa = @mysqli_query($koneksi, "SELECT id_surat, jenis_surat, nomor_surat, perihal, tanggal_surat, kepada, data_json, created_at FROM surat_arsip WHERE $sch_a ORDER BY id_surat DESC LIMIT 100");
    if ($qa) {
        while ($r = mysqli_fetch_assoc($qa)) {
            if ($loaded_surat_id > 0 && (int)$r['id_surat'] === $loaded_surat_id) {
                $loaded_row = $r;
            }
            $arsip_list[] = $r;
        }
    }
} catch (Throwable $e) {
    error_log('[surat/index arsip] ' . $e->getMessage());
}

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
$nextNomor = surat_next_number($koneksi, $school_id, $kop, $defTanggal);

$firstSiswa = $siswa_list[0] ?? ['id' => 0, 'id_kls' => 0, 'nama' => '', 'nis' => '-', 'nisn' => '-', 'ttl' => '-', 'jk' => '-', 'kelas' => '-', 'ortu' => '-', 'alamat' => '-'];
$firstGuru  = $guru_list[0] ?? ['id' => 0, 'nama' => '', 'nip' => '-', 'jabatan' => 'Guru'];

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
];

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

.sr-tpl-bar { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 16px; }
.sr-tpl-btn { border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.35)); background: var(--play-glass, #fff); color: var(--play-text, #1e293b); border-radius: 999px; padding: 8px 14px; font-size: 12.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: all 0.15s ease; }
.sr-tpl-btn:hover { border-color: var(--play-accent, #2563eb); transform: translateY(-1px); }
.sr-tpl-btn.active { background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); color: #fff !important; border-color: transparent; box-shadow: 0 6px 16px rgba(2,132,199,0.28); }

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
@media (max-width: 560px) { .sr-row2 { grid-template-columns: 1fr; } }
@media print {
  @page { size: A4 portrait; margin: 0; }
  html, body { background: #fff !important; color: #000 !important; margin: 0 !important; padding: 0 !important; }
  .sidebar, .mobile-menu-toggle, .sidebar-overlay, .playful-orbs, .page-nav-bar, .top-right-tools, .app-toast-wrap, .no-print, .sr-modal { display: none !important; }
  .main-content { margin: 0 !important; padding: 0 !important; background: #fff !important; }
  .sr-wrap { max-width: none !important; margin: 0 !important; padding: 0 !important; }
  .sr-grid { display: block !important; margin: 0 !important; }
  .sr-card.preview-host { border: 0 !important; box-shadow: none !important; background: #fff !important; padding: 0 !important; margin: 0 !important; }
  .sr-paper-outer { padding: 0 !important; background: #fff !important; overflow: visible !important; }
  .sr-paper { width: 100% !important; min-height: 0 !important; padding: 14mm 18mm !important; box-shadow: none !important; border-radius: 0 !important; }
}
</style>
<style id="suratDynamicPageSize"></style>

<main class="main-content">
<div class="sr-wrap">
    <div class="sr-head no-print">
        <div>
            <h1>✉️ Pembuat Surat Resmi Sekolah</h1>
            <p>Buat surat keterangan, undangan wali murid, pemanggilan, dan surat tugas otomatis dari data SICIBU — lengkap dengan KOP &amp; Arsip Penomoran.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="sr-btn muted" id="btnOpenKopModal">⚙️ Pengaturan KOP Surat</button>
            <a class="sr-btn muted" href="index.php">📄 Surat Baru</a>
            <button type="button" class="sr-btn print" id="btnPrintSurat">🖨️ Cetak Surat (<span id="lblKertasTop"><?= surat_h($formState['kertas']); ?></span>)</button>
        </div>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="sr-alert <?= $tipe === 'error' ? 'error' : 'success'; ?> no-print"><?= surat_h($pesan); ?></div>
    <?php endif; ?>

    <!-- Pilihan Cepat 7 Template Surat -->
    <div class="sr-tpl-bar no-print" id="suratTemplateBar">
        <?php foreach ($catalog as $cKey => $cMeta): ?>
            <button type="button"
                    class="sr-tpl-btn <?= $formState['jenis_surat'] === $cKey ? 'active' : ''; ?>"
                    data-tpl="<?= surat_h($cKey); ?>">
                <span><?= $cMeta['icon']; ?></span><span><?= surat_h($cMeta['label']); ?></span>
            </button>
        <?php endforeach; ?>
    </div>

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
                        <label>Nomor Surat</label>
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

                <div class="sr-field">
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
                        <div class="sr-field"><label>NIP</label><input class="sr-fc" name="bio_nip" id="inpBioNip" value="<?= surat_h($formState['bio_nip']); ?>"></div>
                    </div>
                    <div class="sr-field"><label>Jabatan / Jenis PTK</label><input class="sr-fc" name="bio_jabatan" id="inpBioJabatan" value="<?= surat_h($formState['bio_jabatan']); ?>"></div>
                </div>

                <!-- Jadwal Acara (Undangan / Panggilan / Tugas) -->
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
                </article>
            </div>
        </section>
    </div>

    <!-- ARSIP SURAT TERSIMPAN -->
    <section class="sr-card no-print">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
            <h2 style="margin:0">🗂️ Arsip Surat Keluar (<?= count($arsip_list); ?>)</h2>
            <input type="search" id="arsipSearch" class="sr-fc" placeholder="🔍 Cari nomor, perihal, atau tujuan surat..." style="width:280px;max-width:100%">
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
                        $jLbl = $catalog[$ar['jenis_surat']]['label'] ?? $ar['jenis_surat'];
                        $hay = strtolower($ar['nomor_surat'] . ' ' . $jLbl . ' ' . $ar['perihal'] . ' ' . ($ar['kepada'] ?? ''));
                    ?>
                    <tr data-arsip-search="<?= surat_h($hay); ?>">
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

            <div class="sr-row2">
                <div class="sr-field"><label>Kode Klasifikasi Surat</label><input class="sr-fc" name="kode_klasifikasi" value="<?= surat_h($kop['kode_klasifikasi']); ?>" placeholder="421.2"></div>
                <div class="sr-field"><label>Singkatan Sekolah di Nomor Surat</label><input class="sr-fc" name="singkatan_instansi" value="<?= surat_h($kop['singkatan_instansi']); ?>" placeholder="SDN-CBR01"></div>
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

<script>
(function () {
    const CATALOG = <?= json_encode($catalog, JSON_UNESCAPED_UNICODE); ?>;
    const SISWA_DATA = <?= json_encode($siswa_list, JSON_UNESCAPED_UNICODE); ?>;
    const GURU_DATA  = <?= json_encode($guru_list, JSON_UNESCAPED_UNICODE); ?>;
    const KOP_META = <?= json_encode([
        'nama_sekolah' => (string)$kop['kop_baris_3'],
        'kecamatan'    => (string)($school_ctx['kecamatan'] ?? $kop['tempat_ttd'] ?? 'Cigombong'),
        'kabupaten'    => (string)($school_ctx['kabupaten_kota'] ?? 'Bogor'),
        'tempat_ttd'   => (string)($kop['tempat_ttd'] ?: 'Cigombong'),
        'tahun_ajaran' => $tahun_ajaran_str,
        'next_nomor'   => $nextNomor,
        'kode'         => (string)$kop['kode_klasifikasi'],
        'singkatan'    => (string)$kop['singkatan_instansi'],
    ], JSON_UNESCAPED_UNICODE); ?>;
    const HAS_LOADED_ARCHIVE = <?= $loaded_row ? 'true' : 'false'; ?>;

    const siswaById = {};
    SISWA_DATA.forEach(function (s) { siswaById[String(s.id)] = s; });
    const guruById = {};
    GURU_DATA.forEach(function (g) { guruById[String(g.id)] = g; });

    const elJenis    = document.getElementById('inpJenisSurat');
    const elFormat   = document.getElementById('inpFormatSurat');
    const elJudul    = document.getElementById('inpJudulSurat');
    const elNomor    = document.getElementById('inpNomorSurat');
    const elTanggal  = document.getElementById('inpTanggalSurat');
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

    const blkDinas  = document.getElementById('blkDinasFields');
    const blkSiswa  = document.getElementById('blkPickerSiswa');
    const blkGuru   = document.getElementById('blkPickerGuru');
    const blkAcara  = document.getElementById('blkAcaraFields');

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
            .replace(/\{KEPERLUAN\}/g, (elKeperluan ? elKeperluan.value : '').trim() || 'keperluan administrasi sekolah');
    }

    function syncPaperSize() {
        const k = elKertas ? elKertas.value : 'A4';
        if (paperEl) paperEl.classList.toggle('f4', k === 'F4');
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

    function updateBioVisibility() {
        const jenis = elJenis ? elJenis.value : 'sk_aktif';
        const cfg = CATALOG[jenis] || CATALOG.sk_aktif;
        if (blkDinas) blkDinas.style.display = (cfg.format === 'dinas') ? 'block' : 'none';
        if (blkSiswa) blkSiswa.style.display = (cfg.target === 'siswa' || cfg.target === 'kelas') ? 'block' : 'none';
        if (blkGuru)  blkGuru.style.display  = (cfg.target === 'guru') ? 'block' : 'none';
        if (blkAcara) blkAcara.style.display = (jenis === 'undangan_ortu' || jenis === 'panggilan_ortu' || jenis === 'surat_tugas') ? 'block' : 'none';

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

    function renderPreview() {
        syncPaperSize();
        const jenis = elJenis ? elJenis.value : 'sk_aktif';
        const cfg = CATALOG[jenis] || CATALOG.sk_aktif;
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
        if (jenis === 'undangan_ortu' || jenis === 'panggilan_ortu' || jenis === 'surat_tugas') {
            addRow('Hari / Tanggal', inpAcHari ? inpAcHari.value : '', false);
            addRow('Waktu', inpAcWaktu ? inpAcWaktu.value : '', false);
            addRow('Tempat', inpAcTempat ? inpAcTempat.value : '', false);
            if (jenis !== 'surat_tugas') {
                addRow('Acara / Keperluan', inpAcMateri ? inpAcMateri.value : '', false);
            }
        }
        bioTbl.innerHTML = rowsHtml;
        bioTbl.style.display = rowsHtml ? 'table' : 'none';
    }

    function applyTemplateDefaults(jenis, keepBio) {
        const cfg = CATALOG[jenis] || CATALOG.sk_aktif;
        if (elJenis) elJenis.value = jenis;
        if (elFormat) elFormat.value = cfg.format;
        if (elJudul) elJudul.value = cfg.judul;
        if (elPerihal) elPerihal.value = cfg.perihal;
        if (elKeperluan) elKeperluan.value = cfg.keperluan_default;
        if (elPembuka) elPembuka.value = expandTokens(cfg.isi_pembuka);
        if (elPenutup) elPenutup.value = expandTokens(cfg.isi_penutup);
        if (elKepada) {
            if (cfg.target === 'kelas' && selKlsSiswa) {
                const kTxt = selKlsSiswa.value === '0'
                    ? 'Seluruh Bapak/Ibu Orang Tua / Wali Murid'
                    : ('Bapak/Ibu Orang Tua / Wali Murid ' + selKlsSiswa.options[selKlsSiswa.selectedIndex].textContent);
                elKepada.value = kTxt;
            } else if (jenis === 'panggilan_ortu' && inpBioNama && inpBioNama.value) {
                elKepada.value = 'Orang Tua / Wali dari ' + inpBioNama.value + ' (' + (inpBioKelas ? inpBioKelas.value : '-') + ')';
            } else {
                elKepada.value = cfg.kepada_default || '';
            }
        }
        if (inpAcMateri) inpAcMateri.value = cfg.keperluan_default;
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
        renderPreview();
    }

    document.querySelectorAll('#suratTemplateBar .sr-tpl-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            applyTemplateDefaults(btn.getAttribute('data-tpl'), false);
        });
    });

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

    document.getElementById('btnResetNomor')?.addEventListener('click', function () {
        if (!elNomor) return;
        const dStr = elTanggal ? elTanggal.value : '';
        const p = dStr.split('-');
        const roms = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
        if (p.length === 3) {
            const seqMatch = (KOP_META.next_nomor || '').match(/^[^/]+\/(\d+)\//);
            const seq = seqMatch ? seqMatch[1] : '001';
            elNomor.value = KOP_META.kode + '/' + seq + '/' + KOP_META.singkatan + '/' + (roms[parseInt(p[1], 10)] || 'I') + '/' + p[0];
        } else {
            elNomor.value = KOP_META.next_nomor;
        }
        renderPreview();
    });

    const formEl = document.getElementById('suratEditorForm');
    if (formEl) {
        formEl.addEventListener('input', renderPreview);
        formEl.addEventListener('change', renderPreview);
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

    /* Filter Arsip */
    const arsipSearch = document.getElementById('arsipSearch');
    if (arsipSearch) {
        arsipSearch.addEventListener('input', function () {
            const q = (arsipSearch.value || '').trim().toLowerCase();
            document.querySelectorAll('#arsipTable tbody tr[data-arsip-search]').forEach(function (tr) {
                const hay = tr.getAttribute('data-arsip-search') || '';
                tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    /* Init */
    if (!HAS_LOADED_ARCHIVE && (!elPembuka.value.trim() || !elPenutup.value.trim())) {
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
