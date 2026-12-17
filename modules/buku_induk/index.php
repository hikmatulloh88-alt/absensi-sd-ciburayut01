<?php
declare(strict_types=1);

require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/dapodik.php";
require_once "../../config/guru_access.php";
require_once "../../includes/ui_helper.php";

if (!function_exists('app_current_school') && isset($koneksi) && $koneksi instanceof mysqli) {
    $sb_bi = __DIR__ . '/../../config/schema_bootstrap.php';
    if (is_file($sb_bi)) require_once $sb_bi;
}
$bi_sch_id = function_exists('current_school_id') ? current_school_id() : 1;
$bi_sch = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school')) ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN Ciburayut 01'];
$menu_aktif = 'buku_induk';
$page_title = ($bi_sch['nama_aplikasi'] ?? 'SICIBU') . ' — Buku Induk Peserta Didik';

/* Pastikan kolom sinkronisasi Dapodik & Buku Induk tersedia (migrasi aman) */
if (isset($koneksi) && $koneksi instanceof mysqli && function_exists('dapodik_ensure_columns')) {
    dapodik_ensure_columns($koneksi);
}

function bi_h($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function bi_val(array $arr, array $keys, string $default = ''): string
{
    foreach ($keys as $k) {
        if (isset($arr[$k]) && trim((string)$arr[$k]) !== '') {
            return trim((string)$arr[$k]);
        }
    }
    return $default;
}

function bi_foto_url(int $id_siswa, ?string $foto_db = ''): string
{
    $foto_db = trim((string)($foto_db ?? ''));
    if ($foto_db !== '') {
        $rel = ltrim(str_replace('\\', '/', $foto_db), '/');
        if (is_file(__DIR__ . '/../../' . $rel)) {
            return '../../' . $rel;
        }
    }
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        $cand = __DIR__ . '/../../assets/images/siswa/' . $id_siswa . '.' . $ext;
        if (is_file($cand)) {
            return '../../assets/images/siswa/' . $id_siswa . '.' . $ext;
        }
    }
    return '';
}

function bi_clean_str($v, int $max = 250): ?string
{
    $s = trim((string)($v ?? ''));
    if ($s === '') return null;
    return mb_substr($s, 0, $max, 'UTF-8');
}

/* Cek kolom aktual pada tabel siswa dan buku_induk */
$siswa_cols = [];
try {
    $qs_cols = @mysqli_query($koneksi, "SHOW COLUMNS FROM siswa");
    if ($qs_cols) while ($rc = mysqli_fetch_assoc($qs_cols)) $siswa_cols[$rc['Field']] = true;
} catch (Throwable $e) {
    error_log('[buku_induk/index siswa_cols] ' . $e->getMessage());
}

$book_cols = [];
try {
    $qb_cols = @mysqli_query($koneksi, "SHOW COLUMNS FROM buku_induk");
    if ($qb_cols) while ($rc = mysqli_fetch_assoc($qb_cols)) $book_cols[$rc['Field']] = true;
} catch (Throwable $e) {
    error_log('[buku_induk/index book_cols] ' . $e->getMessage());
}

$filter_kelas = (int)($_GET['id_kelas'] ?? ($_POST['filter_kelas'] ?? 0));
$status_filter = trim((string)($_GET['status'] ?? ($_POST['filter_status'] ?? 'Aktif')));
if (!in_array($status_filter, ['Aktif', 'Lulus', 'keluar', 'Mutasi', 'Berhenti', 'Meninggal', 'Semua'], true)) {
    $status_filter = 'Aktif';
}
$tahun_lulus_filter = trim((string)($_GET['tahun_lulus'] ?? ($_POST['filter_tahun_lulus'] ?? '')));
$id = (int)($_GET['id'] ?? ($_GET['id_siswa'] ?? ($_POST['id_siswa'] ?? 0)));
if ($id > 0) {
    guru_wajib_siswa($koneksi, $id);
}

$msg = '';
$msgtype = '';
if (isset($_GET['saved']) && $_GET['saved'] === '1') {
    $msg = 'Data Buku Induk & biodata siswa berhasil disimpan.';
    $msgtype = 'success';
}

/* ---------- SIMPAN PERUBAHAN BUKU INDUK + BIODATA SISWA ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan') {
    $post_id = (int)($_POST['id_siswa'] ?? 0);
    if ($post_id <= 0) {
        $msg = 'Siswa tidak valid.';
        $msgtype = 'error';
    } else {
        guru_wajib_siswa($koneksi, $post_id);
        $id = $post_id;

        try {
            mysqli_begin_transaction($koneksi);
            /* 1. Kolom pada master siswa yang boleh dilengkapi/diedit */
            $allowed_siswa = [
                'nis' => 40, 'nisn' => 40, 'nik' => 40, 'nama_siswa' => 150, 'nama_panggilan' => 80,
                'jenis_kelamin' => 10, 'tempat_lahir' => 100, 'tanggal_lahir' => 20,
                'no_registrasi_akta_lahir' => 100, 'no_akta' => 100, 'agama' => 40,
                'kewarganegaraan' => 50, 'anak_ke' => 10, 'jml_saudara_kandung' => 20,
                'jml_saudara_tiri' => 20, 'jml_saudara_angkat' => 20, 'bahasa_sehari' => 100,
                'berat_badan' => 30, 'tinggi_badan' => 30, 'lingkar_kepala' => 30,
                'golongan_darah' => 10, 'penyakit_pernah_diderita' => 255, 'kelainan_jasmani' => 255,
                'alamat' => 255, 'rt' => 10, 'rw' => 10, 'dusun' => 100, 'kelurahan' => 150,
                'kecamatan' => 150, 'kode_pos' => 10, 'telepon' => 50, 'hp' => 50, 'no_wa_aktif' => 50,
                'jenis_tinggal' => 100, 'bertempat_tinggal_pada' => 100, 'jarak_rumah_km' => 30,
                'nama_ayah' => 150, 'ayah_nik' => 30, 'ayah_tahun_lahir' => 10,
                'ayah_pendidikan' => 100, 'ayah_pekerjaan' => 100, 'ayah_penghasilan' => 100,
                'nama_ibu' => 150, 'ibu_nik' => 30, 'ibu_tahun_lahir' => 10,
                'ibu_pendidikan' => 100, 'ibu_pekerjaan' => 100, 'ibu_penghasilan' => 100,
                'nama_wali' => 150, 'wali_hubungan' => 80, 'wali_nik' => 30, 'wali_tahun_lahir' => 10,
                'wali_pendidikan' => 100, 'wali_pekerjaan' => 100, 'wali_penghasilan' => 100,
                'sekolah_asal' => 150, 'no_ijazah' => 100, 'no_peserta_ujian' => 100,
                'penerima_kip' => 20, 'nomor_kip' => 50, 'layak_pip' => 20, 'alasan_layak_pip' => 255,
                'status_siswa' => 20, 'tahun_lulus' => 20, 'melanjutkan_ke' => 150,
                'alamat_sekolah_lanjutan' => 255, 'tanggal_keluar' => 20,
                'no_surat_pindah' => 100, 'sekolah_tujuan' => 150, 'ke_tingkat' => 40,
                'alasan_keluar' => 255,
            ];

            $curr_tkt_db = 0;
            $st_tkt = mysqli_prepare($koneksi, "SELECT k.tingkat FROM siswa s LEFT JOIN kelas k ON k.id_kelas = s.id_kelas WHERE s.id_siswa = ? LIMIT 1");
            if ($st_tkt) {
                mysqli_stmt_bind_param($st_tkt, 'i', $post_id);
                mysqli_stmt_execute($st_tkt);
                $rt_k = mysqli_stmt_get_result($st_tkt);
                if ($rt_k && ($rw_tk = mysqli_fetch_assoc($rt_k))) $curr_tkt_db = (int)($rw_tk['tingkat'] ?? 0);
                mysqli_stmt_close($st_tkt);
            }

            $s_sets = [];
            $s_vals = [];
            $s_types = '';
            foreach ($allowed_siswa as $col => $maxLen) {
                if (!isset($siswa_cols[$col])) continue;
                if (!array_key_exists('s_' . $col, $_POST)) continue;
                $raw = $_POST['s_' . $col];
                if ($col === 'nama_siswa' && trim((string)$raw) === '') {
                    throw new RuntimeException('Nama lengkap siswa tidak boleh kosong.');
                }
                if ($col === 'status_siswa') {
                    $raw = trim((string)$raw);
                    if (in_array($raw, ['Pindah', 'Tidak Aktif'], true)) $raw = 'Mutasi';
                    if (!in_array($raw, ['Aktif', 'Lulus', 'Mutasi', 'Berhenti', 'Meninggal'], true)) $raw = 'Aktif';
                    if ($raw === 'Lulus' && $curr_tkt_db !== 6) {
                        throw new RuntimeException('Aturan jenjang: Siswa Kelas 1–5 tidak diperbolehkan memiliki status Lulus. Status Lulus hanya berlaku untuk Kelas 6.');
                    }
                }
                if ($col === 'jenis_kelamin') {
                    $raw = strtoupper(trim((string)$raw));
                    if (!in_array($raw, ['L', 'P'], true)) $raw = 'L';
                }
                if ($col === 'tanggal_lahir' || $col === 'tanggal_keluar') {
                    $dval = trim((string)$raw);
                    if ($dval !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dval)) {
                        $dval = '';
                    }
                    $raw = $dval;
                }
                if ($col === 'no_akta' && isset($_POST['s_no_registrasi_akta_lahir']) && trim((string)$raw) === '') {
                    $raw = $_POST['s_no_registrasi_akta_lahir'];
                }
                $clean = bi_clean_str($raw, $maxLen);
                $s_sets[] = "`$col` = ?";
                $s_types .= 's';
                $s_vals[] = $clean;
            }
            if (isset($siswa_cols['no_akta']) && !isset($_POST['s_no_akta']) && isset($_POST['s_no_registrasi_akta_lahir'])) {
                $s_sets[] = "`no_akta` = ?";
                $s_types .= 's';
                $s_vals[] = bi_clean_str($_POST['s_no_registrasi_akta_lahir'], 100);
            }

            if ($s_sets) {
                $sql_s = "UPDATE siswa SET " . implode(', ', $s_sets) . " WHERE id_siswa = ?";
                $st_s = mysqli_prepare($koneksi, $sql_s);
                if (!$st_s) throw new RuntimeException('Gagal menyiapkan penyimpanan biodata siswa.');
                $s_types .= 'i';
                $s_vals[] = $post_id;
                mysqli_stmt_bind_param($st_s, $s_types, ...$s_vals);
                if (!mysqli_stmt_execute($st_s)) {
                    $err = mysqli_stmt_error($st_s);
                    mysqli_stmt_close($st_s);
                    throw new RuntimeException('Biodata gagal diperbarui (' . ($err ?: 'periksa NISN/NIK duplikat') . ').');
                }
                mysqli_stmt_close($st_s);
            }

            /* 2. Kolom detail pada tabel buku_induk */
            $allowed_book = [
                'kewarganegaraan' => 50, 'jml_saudara_tiri' => 20, 'jml_saudara_angkat' => 20,
                'status_anak' => 50, 'bahasa_keluarga' => 100, 'golongan_darah' => 10,
                'penyakit_pernah_diderita' => 255, 'kelainan_jasmani' => 255,
                'jarak_rumah_ke_sekolah' => 50, 'tinggi_badan' => 30, 'berat_badan' => 30, 'lingkar_kepala' => 30,
                'wali_hubungan' => 80,
                'asal_siswa' => 100, 'nama_paud' => 150, 'alamat_asal' => 255, 'tanggal_nomor_ijazah' => 150,
                'nama_sekolah_asal' => 150, 'dari_tingkat' => 40, 'diterima_tanggal' => 60, 'di_tingkat' => 40,
                'pindah_tanggal_surat' => 120,
                'jenis_bea_siswa' => 255,
                'tahun_tamat' => 40, 'nomor_ijazah' => 120, 'melanjutkan_ke_sekolah' => 150, 'melanjutkan_di' => 150,
                'pindah_dari_tingkat' => 40, 'pindah_ke_sekolah' => 150, 'pindah_ke_tingkat' => 40,
                'tanggal_pindah' => 60, 'tanggal_keluar' => 60, 'alasan_keluar' => 255,
                'catatan_penting' => 1000, 'prestasi' => 1000,
                'catatan_wali_kelas' => 1000, 'catatan_kepala_sekolah' => 1000,
                'kelakuan' => 60, 'kerajinan' => 60, 'kebersihan' => 60,
                'ranking_kelas' => 60, 'status_naik_tingkat' => 100,
            ];
            for ($kls = 1; $kls <= 6; $kls++) {
                $allowed_book['jasmani_tahun_' . $kls] = 20;
                $allowed_book['berat_badan_' . $kls] = 30;
                $allowed_book['tinggi_badan_' . $kls] = 30;
                $allowed_book['lingkar_kepala_' . $kls] = 30;
                $allowed_book['penyakit_' . $kls] = 150;
                $allowed_book['kelainan_jasmani_' . $kls] = 150;
            }

            $b_data = [];
            foreach ($allowed_book as $col => $maxLen) {
                if (!isset($book_cols[$col])) continue;
                if (array_key_exists('b_' . $col, $_POST)) {
                    $b_data[$col] = bi_clean_str($_POST['b_' . $col], $maxLen);
                }
            }
            /* Sinkron field bersama agar tetap konsisten */
            if (isset($book_cols['kewarganegaraan']) && isset($_POST['s_kewarganegaraan'])) {
                $b_data['kewarganegaraan'] = bi_clean_str($_POST['s_kewarganegaraan'], 50);
            }
            if (isset($book_cols['bahasa_keluarga']) && isset($_POST['s_bahasa_sehari'])) {
                $b_data['bahasa_keluarga'] = bi_clean_str($_POST['s_bahasa_sehari'], 100);
            }
            if (isset($book_cols['golongan_darah']) && isset($_POST['s_golongan_darah'])) {
                $b_data['golongan_darah'] = bi_clean_str($_POST['s_golongan_darah'], 10);
            }
            if (isset($book_cols['penyakit_pernah_diderita']) && isset($_POST['s_penyakit_pernah_diderita'])) {
                $b_data['penyakit_pernah_diderita'] = bi_clean_str($_POST['s_penyakit_pernah_diderita'], 255);
            }
            if (isset($book_cols['kelainan_jasmani']) && isset($_POST['s_kelainan_jasmani'])) {
                $b_data['kelainan_jasmani'] = bi_clean_str($_POST['s_kelainan_jasmani'], 255);
            }
            if (isset($book_cols['berat_badan']) && isset($_POST['s_berat_badan'])) {
                $b_data['berat_badan'] = bi_clean_str($_POST['s_berat_badan'], 30);
            }
            if (isset($book_cols['tinggi_badan']) && isset($_POST['s_tinggi_badan'])) {
                $b_data['tinggi_badan'] = bi_clean_str($_POST['s_tinggi_badan'], 30);
            }
            if (isset($book_cols['jarak_rumah_ke_sekolah']) && isset($_POST['s_jarak_rumah_km'])) {
                $b_data['jarak_rumah_ke_sekolah'] = bi_clean_str($_POST['s_jarak_rumah_km'], 50);
            }
            if (isset($book_cols['nomor_ijazah']) && isset($_POST['s_no_ijazah'])) {
                $b_data['nomor_ijazah'] = bi_clean_str($_POST['s_no_ijazah'], 120);
            }
            if (isset($book_cols['tahun_tamat']) && isset($_POST['s_tahun_lulus'])) {
                $b_data['tahun_tamat'] = bi_clean_str($_POST['s_tahun_lulus'], 40);
            }
            if (isset($book_cols['melanjutkan_ke_sekolah']) && isset($_POST['s_melanjutkan_ke'])) {
                $b_data['melanjutkan_ke_sekolah'] = bi_clean_str($_POST['s_melanjutkan_ke'], 150);
            }
            if (isset($book_cols['melanjutkan_di']) && isset($_POST['s_alamat_sekolah_lanjutan'])) {
                $b_data['melanjutkan_di'] = bi_clean_str($_POST['s_alamat_sekolah_lanjutan'], 150);
            }
            if (isset($book_cols['tanggal_keluar']) && isset($_POST['s_tanggal_keluar'])) {
                $b_data['tanggal_keluar'] = bi_clean_str($_POST['s_tanggal_keluar'], 60);
            }
            if (isset($book_cols['alasan_keluar']) && isset($_POST['s_alasan_keluar'])) {
                $b_data['alasan_keluar'] = bi_clean_str($_POST['s_alasan_keluar'], 255);
            }
            if (isset($book_cols['pindah_ke_sekolah']) && isset($_POST['s_sekolah_tujuan']) && trim((string)$_POST['s_sekolah_tujuan']) !== '') {
                $b_data['pindah_ke_sekolah'] = bi_clean_str($_POST['s_sekolah_tujuan'], 150);
            }
            if (isset($book_cols['pindah_ke_tingkat']) && isset($_POST['s_ke_tingkat']) && trim((string)$_POST['s_ke_tingkat']) !== '') {
                $b_data['pindah_ke_tingkat'] = bi_clean_str($_POST['s_ke_tingkat'], 40);
            }
            if (isset($book_cols['pindah_tanggal_surat']) && isset($_POST['s_no_surat_pindah']) && trim((string)$_POST['s_no_surat_pindah']) !== '') {
                $b_data['pindah_tanggal_surat'] = bi_clean_str($_POST['s_no_surat_pindah'], 120);
            }

            /* Data per tingkat Halaman 3 (Ranking, Naik Tingkat, Lain-lain) */
            if (isset($book_cols['ranking_per_kelas']) && isset($_POST['rank_kls']) && is_array($_POST['rank_kls'])) {
                $rkMap = [];
                for ($k = 1; $k <= 6; $k++) {
                    $rkMap[(string)$k] = [
                        '1' => trim((string)($_POST['rank_kls'][$k]['1'] ?? '')),
                        '2' => trim((string)($_POST['rank_kls'][$k]['2'] ?? '')),
                    ];
                }
                $b_data['ranking_per_kelas'] = json_encode($rkMap, JSON_UNESCAPED_UNICODE);
            }
            if (isset($book_cols['status_naik_per_kelas']) && isset($_POST['naik_kls']) && is_array($_POST['naik_kls'])) {
                $nkMap = [];
                for ($k = 1; $k <= 6; $k++) {
                    $nkMap[(string)$k] = trim((string)($_POST['naik_kls'][$k] ?? ''));
                }
                $b_data['status_naik_per_kelas'] = json_encode($nkMap, JSON_UNESCAPED_UNICODE);
            }

            if ($b_data) {
                $existing_bi_id = 0;
                $st_chk_b = mysqli_prepare($koneksi, "SELECT id_buku_induk FROM buku_induk WHERE school_id = $bi_sch_id AND id_siswa = ? ORDER BY id_buku_induk DESC LIMIT 1");
                if ($st_chk_b) {
                    mysqli_stmt_bind_param($st_chk_b, 'i', $post_id);
                    mysqli_stmt_execute($st_chk_b);
                    $res_chk_b = mysqli_stmt_get_result($st_chk_b);
                    if ($res_chk_b && ($row_chk_b = mysqli_fetch_assoc($res_chk_b))) {
                        $existing_bi_id = (int)$row_chk_b['id_buku_induk'];
                    }
                    mysqli_stmt_close($st_chk_b);
                }

                if ($existing_bi_id > 0) {
                    $up_cols = implode(',', array_map(fn($c) => "`$c` = ?", array_keys($b_data)));
                    $sql_b = "UPDATE buku_induk SET $up_cols WHERE id_buku_induk = ?";
                    $st_b = mysqli_prepare($koneksi, $sql_b);
                    if (!$st_b) throw new RuntimeException('Gagal menyiapkan penyimpanan record Buku Induk.');
                    $t_b = str_repeat('s', count($b_data)) . 'i';
                    $v_b = array_merge(array_values($b_data), [$existing_bi_id]);
                    mysqli_stmt_bind_param($st_b, $t_b, ...$v_b);
                } else {
                    $cols = array_merge(['school_id', 'id_siswa'], array_keys($b_data));
                    $ph   = implode(',', array_fill(0, count($cols), '?'));
                    $sql_b = "INSERT INTO buku_induk (`" . implode('`,`', $cols) . "`) VALUES ($ph)";
                    $st_b = mysqli_prepare($koneksi, $sql_b);
                    if (!$st_b) throw new RuntimeException('Gagal menyiapkan penyimpanan record Buku Induk.');
                    $t_b = 'ii' . str_repeat('s', count($b_data));
                    $v_b = array_merge([$bi_sch_id, $post_id], array_values($b_data));
                    mysqli_stmt_bind_param($st_b, $t_b, ...$v_b);
                }
                if (!mysqli_stmt_execute($st_b)) {
                    mysqli_stmt_close($st_b);
                    throw new RuntimeException('Record Buku Induk gagal disimpan.');
                }
                mysqli_stmt_close($st_b);
            }

            mysqli_commit($koneksi);
            $qs_redir = http_build_query(array_filter([
                'id' => $post_id,
                'id_kelas' => $filter_kelas > 0 ? $filter_kelas : null,
                'status' => $status_filter,
                'tahun_lulus' => $tahun_lulus_filter !== '' ? $tahun_lulus_filter : null,
                'saved' => '1',
            ], fn($v) => $v !== null));
            header("Location: index.php?" . $qs_redir . "#editorBukuInduk");
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($koneksi);
            $msg = $e->getMessage() ?: 'Terjadi kesalahan saat menyimpan data Buku Induk.';
            $msgtype = 'error';
        }
    }
}

/* ---------- DATA KELAS & DAFTAR SISWA ---------- */
$kelas_list = [];
try {
    $qk = @mysqli_query(
        $koneksi,
        "SELECT id_kelas, nama_kelas, tingkat
         FROM kelas
         WHERE status='Aktif' AND school_id = $bi_sch_id" . guru_scope_sql($koneksi, 'kelas', 'id_kelas') . "
         ORDER BY tingkat ASC, nama_kelas ASC"
    );
    if ($qk) while ($r = mysqli_fetch_assoc($qk)) $kelas_list[] = $r;
} catch (Throwable $e) {
    error_log('[buku_induk/index kelas] ' . $e->getMessage());
}

/* Hitung status siswa & daftar tahun lulus */
$scope_bi = " AND s.school_id = $bi_sch_id" . guru_scope_sql($koneksi, 's', 'id_kelas');
$status_counts = ['Aktif' => 0, 'Lulus' => 0, 'keluar' => 0, 'Semua' => 0];
try {
    $qc_bi = @mysqli_query($koneksi, "SELECT s.status_siswa, COUNT(*) AS jml FROM siswa s WHERE 1=1 $scope_bi GROUP BY s.status_siswa");
    if ($qc_bi) {
        while ($rc = mysqli_fetch_assoc($qc_bi)) {
            $sk = (string)$rc['status_siswa'];
            if (in_array($sk, ['Mutasi', 'Berhenti', 'Meninggal', 'Pindah', 'Tidak Aktif'], true)) {
                $status_counts['keluar'] += (int)$rc['jml'];
            } elseif (isset($status_counts[$sk])) {
                $status_counts[$sk] += (int)$rc['jml'];
            }
            $status_counts['Semua'] += (int)$rc['jml'];
        }
    }
} catch (Throwable $e) {
    error_log('[buku_induk/index counts] ' . $e->getMessage());
}
$tahun_lulus_opts = [];
try {
    $qtl_bi = @mysqli_query($koneksi, "SELECT DISTINCT tahun_lulus FROM siswa WHERE school_id = $bi_sch_id AND tahun_lulus IS NOT NULL AND TRIM(tahun_lulus) <> '' ORDER BY tahun_lulus DESC");
    if ($qtl_bi) while ($rt = mysqli_fetch_assoc($qtl_bi)) $tahun_lulus_opts[] = trim((string)$rt['tahun_lulus']);
} catch (Throwable $e) {
}

$where_s = "1=1" . $scope_bi;
if ($status_filter === 'keluar') {
    $where_s .= " AND s.status_siswa IN ('Mutasi','Berhenti','Meninggal')";
} elseif ($status_filter !== 'Semua') {
    try {
        $safe_st = mysqli_real_escape_string($koneksi, $status_filter);
    } catch (Throwable $e) {
        $safe_st = preg_replace('/[^a-zA-Z]/', '', $status_filter);
    }
    $where_s .= " AND s.status_siswa = '$safe_st'";
}
if ($tahun_lulus_filter !== '') {
    try {
        $safe_tl = mysqli_real_escape_string($koneksi, $tahun_lulus_filter);
    } catch (Throwable $e) {
        $safe_tl = preg_replace('/[^0-9\/-]/', '', $tahun_lulus_filter);
    }
    $where_s .= " AND s.tahun_lulus = '$safe_tl'";
}
if ($filter_kelas > 0) {
    $where_s .= " AND s.id_kelas = $filter_kelas";
}

$students = [];
try {
    $qs = @mysqli_query(
        $koneksi,
        "SELECT s.id_siswa, s.nis, s.nisn, s.nik, s.nama_siswa, s.nama_panggilan, s.jenis_kelamin,
                s.tempat_lahir, s.tanggal_lahir, s.id_kelas, s.status_siswa, s.tahun_lulus,
                s.no_ijazah, s.melanjutkan_ke, s.nama_ayah, s.nama_ibu,
                k.nama_kelas, k.tingkat,
                bi.id_buku_induk, bi.tahun_tamat, bi.catatan_penting
         FROM siswa s
         LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
         LEFT JOIN buku_induk bi ON bi.id_siswa = s.id_siswa
         WHERE $where_s
         ORDER BY s.status_siswa='Aktif' DESC, k.tingkat ASC, k.nama_kelas ASC, s.nama_siswa ASC"
    );
    if ($qs) while ($r = mysqli_fetch_assoc($qs)) $students[] = $r;
} catch (Throwable $e) {
    error_log('[buku_induk/index students] ' . $e->getMessage());
}

if ($id <= 0 && $students) {
    $id = (int)$students[0]['id_siswa'];
}

$total = count($students);
$filled = 0;
foreach ($students as $stRow) {
    if (!empty($stRow['id_buku_induk'])) $filled++;
}

/* Ambil detail lengkap 1 siswa terpilih */
$student = null;
$book = [];
if ($id > 0) {
    try {
        $st_det = @mysqli_prepare(
            $koneksi,
            "SELECT s.*, k.nama_kelas, k.tingkat, g.nama AS nama_wali_kelas
             FROM siswa s
             LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
             LEFT JOIN guru g ON g.id_guru = k.id_wali_kelas
             WHERE s.id_siswa = ? AND s.school_id = $bi_sch_id LIMIT 1"
        );
        if ($st_det) {
            mysqli_stmt_bind_param($st_det, 'i', $id);
            mysqli_stmt_execute($st_det);
            $res_det = mysqli_stmt_get_result($st_det);
            $student = $res_det ? mysqli_fetch_assoc($res_det) : null;
            mysqli_stmt_close($st_det);
        }

        $st_bi = @mysqli_prepare($koneksi, "SELECT * FROM buku_induk WHERE school_id = $bi_sch_id AND id_siswa = ? LIMIT 1");
        if ($st_bi) {
            mysqli_stmt_bind_param($st_bi, 'i', $id);
            mysqli_stmt_execute($st_bi);
            $res_bi = mysqli_stmt_get_result($st_bi);
            $book = ($res_bi && ($rb = mysqli_fetch_assoc($res_bi))) ? $rb : [];
            mysqli_stmt_close($st_bi);
        }
    } catch (Throwable $e) {
        error_log('[buku_induk/index detail] ' . $e->getMessage());
    }
}

$rank_per_kelas = [];
if (!empty($book['ranking_per_kelas'])) {
    $dec = json_decode((string)$book['ranking_per_kelas'], true);
    if (is_array($dec)) $rank_per_kelas = $dec;
}
$naik_per_kelas = [];
if (!empty($book['status_naik_per_kelas'])) {
    $dec = json_decode((string)$book['status_naik_per_kelas'], true);
    if (is_array($dec)) $naik_per_kelas = $dec;
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.bi-page { max-width: 1280px; margin: 0 auto; }
.bi-hero {
  padding: 22px 24px;
  margin-bottom: 18px;
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 14px;
}
.bi-hero h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; color: var(--play-text); }
.bi-hero p { margin: 0; font-size: 13.5px; color: var(--play-muted); }
.bi-actions-top { display: flex; flex-wrap: wrap; gap: 10px; }

.bi-stats {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 14px;
  margin-bottom: 18px;
}
.bi-stat {
  padding: 16px 18px;
  border-radius: 20px;
}
.bi-stat b { display: block; font-size: 26px; font-weight: 800; color: var(--play-text); line-height: 1.1; }
.bi-stat span { display: block; margin-top: 4px; font-size: 12px; font-weight: 700; color: var(--play-muted); }

.bi-card { padding: 20px; margin-bottom: 18px; }
.bi-card-head {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  margin-bottom: 14px;
}
.bi-card-head h2 { margin: 0; font-size: 17.5px; font-weight: 800; color: var(--play-text); }

.bi-filter-row {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  align-items: center;
}
.bi-fc {
  height: 40px;
  border-radius: 12px;
  padding: 0 12px;
  border: 1.5px solid var(--play-border);
  background: rgba(255, 255, 255, 0.72);
  color: var(--play-text);
  font-size: 13.5px;
  box-sizing: border-box;
}
textarea.bi-fc {
  min-height: 76px;
  height: auto;
  padding: 10px 12px;
  resize: vertical;
}

.bi-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  min-height: 40px;
  padding: 0 16px;
  border-radius: 999px;
  border: 1.5px solid var(--play-border);
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
  text-decoration: none;
  background: rgba(255, 255, 255, 0.78);
  color: var(--play-text);
  transition: transform 0.22s cubic-bezier(0.34, 1.56, 0.64, 1), filter 0.2s;
}
.bi-btn:hover { transform: translateY(-2px); filter: brightness(1.04); }
.bi-btn.primary {
  background: var(--play-cta);
  color: #ffffff !important;
  border-color: transparent;
  box-shadow: 0 10px 22px rgba(37, 99, 235, 0.24);
}
.bi-btn.emerald {
  background: linear-gradient(135deg, #10b981, #059669);
  color: #ffffff !important;
  border-color: transparent;
}
.bi-btn.sm { min-height: 32px; padding: 0 11px; font-size: 12px; }

.bi-table-wrap {
  width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  border-radius: 14px;
  border: 1px solid var(--play-border);
}
.bi-table {
  width: 100%;
  min-width: 780px;
  border-collapse: collapse;
  font-size: 13px;
}
.bi-table th {
  text-align: left;
  padding: 11px 12px;
  font-size: 11.5px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.4px;
  color: var(--play-muted);
  background: rgba(148, 163, 184, 0.12);
  border-bottom: 1px solid var(--play-border);
}
.bi-table td {
  padding: 10px 12px;
  color: var(--play-text);
  border-bottom: 1px solid var(--play-border);
  vertical-align: middle;
}
.bi-table tr.is-active td { background: rgba(37, 99, 235, 0.10); }
.bi-badge {
  display: inline-flex;
  align-items: center;
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 11.5px;
  font-weight: 700;
}
.bi-badge.ok { background: rgba(16, 185, 129, 0.16); color: #047857; }
.bi-badge.warn { background: rgba(245, 158, 11, 0.18); color: #b45309; }

.bi-notice {
  padding: 13px 16px;
  border-radius: 14px;
  margin-bottom: 16px;
  font-size: 13.5px;
  font-weight: 600;
}
.bi-notice.success { background: rgba(16, 185, 129, 0.16); border: 1px solid rgba(16, 185, 129, 0.35); color: #065f46; }
.bi-notice.error { background: rgba(244, 63, 94, 0.16); border: 1px solid rgba(244, 63, 94, 0.35); color: #be123c; }
.bi-notice.info { background: rgba(14, 165, 233, 0.12); border: 1px solid rgba(14, 165, 233, 0.28); color: var(--play-text); font-weight: 500; }

.bi-summary-banner {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  align-items: center;
  padding: 16px;
  border-radius: 16px;
  background: rgba(37, 99, 235, 0.08);
  border: 1px solid var(--play-border);
  margin-bottom: 18px;
}
.bi-avatar {
  width: 66px;
  height: 86px;
  border-radius: 12px;
  border: 1.5px solid var(--play-border);
  overflow: hidden;
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(255, 255, 255, 0.65);
  color: var(--play-muted);
  font-size: 11px;
  font-weight: 700;
  flex-shrink: 0;
}
.bi-avatar img { width: 100%; height: 100%; object-fit: cover; }

.bi-section-title {
  margin: 22px 0 10px;
  padding: 8px 14px;
  border-radius: 12px;
  background: rgba(37, 99, 235, 0.12);
  color: var(--play-text);
  font-size: 13px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.4px;
}
.bi-fields {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
}
.bi-field label {
  display: block;
  font-size: 12px;
  font-weight: 700;
  color: var(--play-muted);
  margin-bottom: 5px;
}
.bi-field.full { grid-column: 1 / -1; }
.bi-form-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 22px;
  padding-top: 16px;
  border-top: 1px solid var(--play-border);
}

html[data-theme="neon"] .bi-fc,
html[data-ui-theme="neon"] .bi-fc,
html[data-theme="cyber"] .bi-fc,
html[data-ui-theme="cyber"] .bi-fc {
  background: #0F1E36 !important;
  color: #FFFFFF !important;
  border-color: rgba(0, 229, 255, 0.32) !important;
}
html[data-theme="neon"] .bi-btn:not(.primary):not(.emerald),
html[data-ui-theme="neon"] .bi-btn:not(.primary):not(.emerald),
html[data-theme="cyber"] .bi-btn:not(.primary):not(.emerald),
html[data-ui-theme="cyber"] .bi-btn:not(.primary):not(.emerald) {
  background: #0F1E36 !important;
  color: #F8FAFC !important;
  border-color: rgba(0, 229, 255, 0.34) !important;
}
html[data-theme="neon"] .bi-badge.ok,
html[data-theme="cyber"] .bi-badge.ok,
html[data-ui-theme="cyber"] .bi-badge.ok { background: rgba(16, 185, 129, 0.24); color: #6ee7b7; }
html[data-theme="neon"] .bi-badge.warn,
html[data-theme="cyber"] .bi-badge.warn,
html[data-ui-theme="cyber"] .bi-badge.warn { background: rgba(255, 179, 0, 0.22); color: #fde68a; }
html[data-theme="neon"] .bi-notice.success,
html[data-theme="cyber"] .bi-notice.success,
html[data-ui-theme="cyber"] .bi-notice.success { color: #6ee7b7; }
html[data-theme="neon"] .bi-notice.error,
html[data-theme="cyber"] .bi-notice.error,
html[data-ui-theme="cyber"] .bi-notice.error { color: #fda4af; }

@media (max-width: 980px) {
  .bi-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .bi-fields { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 680px) {
  .bi-stats, .bi-fields { grid-template-columns: 1fr; }
  .bi-filter-row { width: 100%; }
  .bi-filter-row .bi-fc { width: 100%; min-width: 0 !important; }
  .bi-actions-top { width: 100%; }
  .bi-actions-top .bi-btn { flex: 1 1 auto; }
}
</style>

<main class="main-content">
<div class="bi-page">

  <div class="bi-hero glass-card">
    <div>
      <h1>📖 Buku Induk Peserta Didik</h1>
      <p>Terintegrasi otomatis dengan Master Siswa, Impor Excel Dapodik, dan e-Rapor Kurikulum Merdeka.</p>
    </div>
    <div class="bi-actions-top">
      <a class="bi-btn" href="../siswa/index.php">📥 Impor / Data Dapodik</a>
      <?php if ($student): ?>
        <a class="bi-btn emerald" href="cetak_masal.php?id_siswa=<?= (int)$student['id_siswa'] ?>&id_kelas=<?= (int)($student['id_kelas'] ?? 0) ?>&perorangan=1">
          🖨️ Cetak Siswa Ini (3 Hal)
        </a>
        <a class="bi-btn" href="cetak_masal.php?id_siswa=<?= (int)$student['id_siswa'] ?>&id_kelas=<?= (int)($student['id_kelas'] ?? 0) ?>&perorangan=1&format=nilai_detail">
          📋 Data Nilai S.1 &amp; S.2
        </a>
      <?php endif; ?>
      <a class="bi-btn primary" href="cetak_masal.php<?= $filter_kelas > 0 ? '?id_kelas=' . $filter_kelas : '' ?>">
        🖨️ Cetak Per Kelas
      </a>
    </div>
  </div>

  <?php if ($msg !== ''): ?>
    <div class="bi-notice <?= $msgtype === 'success' ? 'success' : 'error' ?>"><?= bi_h($msg) ?></div>
  <?php endif; ?>

  <div class="bi-stats">
    <div class="bi-stat glass-card">
      <b><?= $total ?></b>
      <span>Total Peserta Didik</span>
    </div>
    <div class="bi-stat glass-card">
      <b><?= $filled ?></b>
      <span>Record Buku Induk Terisi</span>
    </div>
    <div class="bi-stat glass-card">
      <b><?= max(0, $total - $filled) ?></b>
      <span>Belum Dilengkapi Detailnya</span>
    </div>
    <div class="bi-stat glass-card">
      <b><?= $total > 0 ? round(($filled / $total) * 100) : 0 ?>%</b>
      <span>Kesiapan Arsip Buku Induk</span>
    </div>
  </div>

  <!-- Daftar Siswa (Responsive overflow-x: auto untuk HP) -->
  <section class="bi-card glass-card">
    <div class="bi-card-head">
      <h2>👨‍🎓 Daftar Siswa &amp; Akses Cepat</h2>
      <form method="get" action="index.php" class="bi-filter-row" id="biFilterForm">
        <input type="hidden" name="status" value="<?= bi_h($status_filter) ?>">
        <select name="id_kelas" class="bi-fc" onchange="this.form.submit()">
          <option value="0">Semua Kelas</option>
          <?php foreach ($kelas_list as $k): ?>
            <option value="<?= (int)$k['id_kelas'] ?>" <?= $filter_kelas === (int)$k['id_kelas'] ? 'selected' : '' ?>>
              <?= bi_h(sicibu_format_kelas((string)$k['nama_kelas'])) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <select name="tahun_lulus" class="bi-fc" onchange="this.form.submit()">
          <option value="">Semua Tahun Lulus</option>
          <?php foreach ($tahun_lulus_opts as $tlOpt): ?>
            <option value="<?= bi_h($tlOpt) ?>" <?= $tahun_lulus_filter === $tlOpt ? 'selected' : '' ?>>
              Tahun Lulus <?= bi_h($tlOpt) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <input type="text" id="biSearchInput" class="bi-fc" placeholder="Cari nama, NIPD, NISN, NIK...">
      </form>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
      <?php foreach (['Aktif' => '✅ Aktif', 'Lulus' => '🎓 Lulus', 'keluar' => '🚪 Mutasi / Keluar', 'Semua' => '📋 Semua'] as $stK => $stL):
        $tabHref = 'index.php?' . http_build_query(array_filter([
            'status' => $stK,
            'id_kelas' => $filter_kelas > 0 ? $filter_kelas : null,
            'tahun_lulus' => $tahun_lulus_filter !== '' ? $tahun_lulus_filter : null,
        ], fn($v) => $v !== null));
      ?>
        <a class="bi-btn sm <?= $status_filter === $stK ? 'primary' : '' ?>" href="<?= bi_h($tabHref) ?>">
          <?= $stL ?> (<?= (int)($status_counts[$stK] ?? 0) ?>)
        </a>
      <?php endforeach; ?>
    </div>

    <div class="bi-table-wrap">
      <table class="bi-table" id="biStudentTable">
        <thead>
          <tr>
            <th style="width:46px">No</th>
            <th>NIPD / NISN</th>
            <th>Nama Lengkap</th>
            <th>Kelas</th>
            <th>Status Siswa</th>
            <th>Status Buku Induk</th>
            <th style="width:240px">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$students): ?>
            <tr><td colspan="7" style="text-align:center;padding:28px;color:var(--play-muted);">Belum ada data peserta didik sesuai filter status/kelas ini.</td></tr>
          <?php else: ?>
            <?php $no = 1; foreach ($students as $s):
              $sid = (int)$s['id_siswa'];
              $is_sel = ($sid === $id);
              $has_rec = !empty($s['id_buku_induk']);
              $st_siswa = (string)($s['status_siswa'] ?? 'Aktif');
              $search_key = strtolower(trim(($s['nama_siswa'] ?? '') . ' ' . ($s['nis'] ?? '') . ' ' . ($s['nisn'] ?? '') . ' ' . ($s['nik'] ?? '') . ' ' . ($s['nama_kelas'] ?? '') . ' ' . ($s['tahun_lulus'] ?? '')));
            ?>
              <tr class="bi-row <?= $is_sel ? 'is-active' : '' ?>" data-search="<?= bi_h($search_key) ?>">
                <td><?= $no++ ?></td>
                <td>
                  <strong><?= bi_h($s['nis'] ?: '-') ?></strong><br>
                  <small style="color:var(--play-muted)">NISN: <?= bi_h($s['nisn'] ?: '-') ?></small>
                </td>
                <td>
                  <strong><?= bi_h($s['nama_siswa']) ?></strong>
                  <?php if (!empty($s['nama_panggilan'])): ?>
                    <br><small style="color:var(--play-muted)">Panggilan: <?= bi_h($s['nama_panggilan']) ?></small>
                  <?php endif; ?>
                </td>
                <td><?= bi_h(sicibu_format_kelas((string)($s['nama_kelas'] ?? '-'))) ?></td>
                <td>
                  <span class="bi-badge <?= $st_siswa === 'Aktif' ? 'ok' : 'warn' ?>"><?= bi_h($st_siswa) ?></span>
                  <?php if ($st_siswa === 'Lulus' && !empty($s['tahun_lulus'])): ?>
                    <br><small style="color:var(--play-muted)">Lulus <?= bi_h($s['tahun_lulus']) ?></small>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($has_rec): ?>
                    <span class="bi-badge ok">✓ Tersimpan</span>
                  <?php else: ?>
                    <span class="bi-badge warn">Perlu Dilengkapi</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <a class="bi-btn sm <?= $is_sel ? 'primary' : '' ?>" href="index.php?id=<?= $sid ?>&status=<?= urlencode($status_filter) ?><?= $filter_kelas > 0 ? '&id_kelas=' . $filter_kelas : '' ?><?= $tahun_lulus_filter !== '' ? '&tahun_lulus=' . urlencode($tahun_lulus_filter) : '' ?>#editorBukuInduk">
                      ✏️ <?= $is_sel ? 'Sedang Dibuka' : 'Lengkapi' ?>
                    </a>
                    <a class="bi-btn sm emerald" href="cetak_masal.php?id_siswa=<?= $sid ?>&id_kelas=<?= (int)($s['id_kelas'] ?? 0) ?>&perorangan=1">
                      🖨️ 3 Hal
                    </a>
                    <a class="bi-btn sm" href="cetak_masal.php?id_siswa=<?= $sid ?>&id_kelas=<?= (int)($s['id_kelas'] ?? 0) ?>&perorangan=1&format=nilai_detail">
                      📋 Nilai S.1–S.2
                    </a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- Editor Lengkap Biodata & Perkembangan Buku Induk -->
  <section class="bi-card glass-card" id="editorBukuInduk">
    <?php if (!$student): ?>
      <div style="text-align:center;padding:40px 16px;color:var(--play-muted);">Pilih peserta didik pada daftar di atas untuk melengkapi dan mencetak Buku Induk.</div>
    <?php else:
      $foto_url = bi_foto_url($id, $student['foto'] ?? '');
      $vSiswa = fn(string $col, string $def = '') => bi_val($student, [$col], $def);
      $vBook  = fn(string $col, string $def = '') => bi_val($book, [$col], $def);
      $vAny   = fn(array $bookKeys, array $siswaKeys, string $def = '') =>
          bi_val($book, $bookKeys, bi_val($student, $siswaKeys, $def));
    ?>
      <div class="bi-card-head">
        <h2>📝 Lengkapi Detail Buku Induk Siswa</h2>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <a class="bi-btn emerald" href="cetak_masal.php?id_siswa=<?= $id ?>&id_kelas=<?= (int)($student['id_kelas'] ?? 0) ?>&perorangan=1">
            🖨️ Cetak 3 Halaman (Portrait + Landscape)
          </a>
          <a class="bi-btn" href="cetak_masal.php?id_siswa=<?= $id ?>&id_kelas=<?= (int)($student['id_kelas'] ?? 0) ?>&perorangan=1&format=nilai_detail">
            📋 Cetak Data Nilai S.1 &amp; S.2
          </a>
        </div>
      </div>

      <div class="bi-summary-banner">
        <div class="bi-avatar">
          <?php if ($foto_url !== ''): ?>
            <img src="<?= bi_h($foto_url) ?>" alt="Foto Siswa">
          <?php else: ?>
            Foto 3x4
          <?php endif; ?>
        </div>
        <div style="flex:1;min-width:220px;">
          <div style="font-size:18px;font-weight:800;color:var(--play-text);"><?= bi_h($student['nama_siswa']) ?></div>
          <div style="font-size:13px;color:var(--play-muted);margin-top:3px;">
            NIPD/No. Induk: <strong><?= bi_h($vSiswa('nis', '-')) ?></strong> ·
            NISN: <strong><?= bi_h($vSiswa('nisn', '-')) ?></strong> ·
            NIK: <strong><?= bi_h($vSiswa('nik', '-')) ?></strong>
          </div>
          <div style="font-size:13px;color:var(--play-muted);margin-top:2px;">
            Kelas: <strong><?= bi_h(sicibu_format_kelas((string)($student['nama_kelas'] ?? '-'))) ?></strong> ·
            Wali Kelas: <strong><?= bi_h(sicibu_format_nama_gelar((string)($student['nama_wali_kelas'] ?? '')) ?: 'Belum ditentukan') ?></strong>
          </div>
        </div>
      </div>

      <div class="bi-notice info">
        💡 Data utama sudah otomatis ditarik dari hasil <strong>Impor Excel Dapodik</strong>. Silakan lengkapi kolom yang masih kosong (seperti Nama Panggilan, Saudara Tiri/Angkat, Golongan Darah, Pendidikan Sebelumnya, Data Kesehatan Kelas 1–6, Bea Siswa, atau Mutasi/Tamat) lalu klik <strong>Simpan Buku Induk</strong>.
      </div>

      <form method="post" action="index.php#editorBukuInduk" id="biFormSave">
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id_siswa" value="<?= $id ?>">
        <input type="hidden" name="filter_kelas" value="<?= $filter_kelas ?>">
        <input type="hidden" name="filter_status" value="<?= bi_h($status_filter) ?>">
        <input type="hidden" name="filter_tahun_lulus" value="<?= bi_h($tahun_lulus_filter) ?>">

        <!-- BAGIAN A: KETERANGAN PRIBADI SISWA -->
        <div class="bi-section-title">A. Keterangan Pribadi Siswa</div>
        <div class="bi-fields">
          <div class="bi-field"><label>Nomor Induk (NIPD)</label><input class="bi-fc" name="s_nis" value="<?= bi_h($vSiswa('nis')) ?>"></div>
          <div class="bi-field"><label>NISN</label><input class="bi-fc" name="s_nisn" value="<?= bi_h($vSiswa('nisn')) ?>"></div>
          <div class="bi-field"><label>NIK</label><input class="bi-fc" name="s_nik" value="<?= bi_h($vSiswa('nik')) ?>"></div>

          <div class="bi-field full"><label>1. Nama Lengkap Siswa *</label><input class="bi-fc" name="s_nama_siswa" required value="<?= bi_h($vSiswa('nama_siswa')) ?>"></div>
          <div class="bi-field"><label>Nama Panggilan</label><input class="bi-fc" name="s_nama_panggilan" placeholder="Contoh: Alfan" value="<?= bi_h($vSiswa('nama_panggilan')) ?>"></div>
          <div class="bi-field">
            <label>2. Jenis Kelamin</label>
            <select class="bi-fc" name="s_jenis_kelamin">
              <option value="L" <?= $vSiswa('jenis_kelamin', 'L') === 'L' ? 'selected' : '' ?>>Laki-laki</option>
              <option value="P" <?= $vSiswa('jenis_kelamin', 'L') === 'P' ? 'selected' : '' ?>>Perempuan</option>
            </select>
          </div>
          <div class="bi-field"><label>3. Tempat Lahir</label><input class="bi-fc" name="s_tempat_lahir" value="<?= bi_h($vSiswa('tempat_lahir')) ?>"></div>
          <div class="bi-field"><label>Tanggal Lahir</label><input type="date" class="bi-fc" name="s_tanggal_lahir" value="<?= bi_h($vSiswa('tanggal_lahir')) ?>"></div>
          <div class="bi-field"><label>No. Registrasi Akta Lahir</label><input class="bi-fc" name="s_no_registrasi_akta_lahir" value="<?= bi_h($vAny([], ['no_registrasi_akta_lahir', 'no_akta'])) ?>"></div>
          <div class="bi-field"><label>4. Agama</label><input class="bi-fc" name="s_agama" value="<?= bi_h($vSiswa('agama', 'Islam')) ?>"></div>

          <div class="bi-field"><label>5. Kewarganegaraan</label><input class="bi-fc" name="s_kewarganegaraan" value="<?= bi_h($vAny(['kewarganegaraan'], ['kewarganegaraan'], 'Indonesia')) ?>"></div>
          <div class="bi-field"><label>6. Anak ke-</label><input class="bi-fc" name="s_anak_ke" value="<?= bi_h($vSiswa('anak_ke')) ?>"></div>
          <div class="bi-field"><label>Status Anak (Yatim/Piatu/Yatim Piatu/Kandung)</label><input class="bi-fc" name="b_status_anak" value="<?= bi_h($vBook('status_anak')) ?>" placeholder="-"></div>

          <div class="bi-field"><label>7a. Jumlah Saudara Kandung</label><input class="bi-fc" name="s_jml_saudara_kandung" value="<?= bi_h($vSiswa('jml_saudara_kandung')) ?>"></div>
          <div class="bi-field"><label>7b. Jumlah Saudara Tiri</label><input class="bi-fc" name="s_jml_saudara_tiri" value="<?= bi_h($vAny(['jml_saudara_tiri'], ['jml_saudara_tiri'])) ?>"></div>
          <div class="bi-field"><label>7c. Jumlah Saudara Angkat</label><input class="bi-fc" name="s_jml_saudara_angkat" value="<?= bi_h($vAny(['jml_saudara_angkat'], ['jml_saudara_angkat'])) ?>"></div>

          <div class="bi-field"><label>8. Bahasa Sehari-hari</label><input class="bi-fc" name="s_bahasa_sehari" value="<?= bi_h($vAny(['bahasa_keluarga'], ['bahasa_sehari'], 'Indonesia / Sunda')) ?>"></div>
          <div class="bi-field"><label>9a. Berat Badan Saat Masuk (kg)</label><input class="bi-fc" name="s_berat_badan" value="<?= bi_h($vAny(['berat_badan'], ['berat_badan'])) ?>"></div>
          <div class="bi-field"><label>9b. Tinggi Badan Saat Masuk (cm)</label><input class="bi-fc" name="s_tinggi_badan" value="<?= bi_h($vAny(['tinggi_badan'], ['tinggi_badan'])) ?>"></div>

          <div class="bi-field"><label>9c. Golongan Darah</label><input class="bi-fc" name="s_golongan_darah" placeholder="A / B / AB / O / -" value="<?= bi_h($vAny(['golongan_darah'], ['golongan_darah'])) ?>"></div>
          <div class="bi-field"><label>9d. Penyakit yang Pernah Diderita</label><input class="bi-fc" name="s_penyakit_pernah_diderita" value="<?= bi_h($vAny(['penyakit_pernah_diderita'], ['penyakit_pernah_diderita'])) ?>"></div>
          <div class="bi-field"><label>9e. Kelainan Jasmani</label><input class="bi-fc" name="s_kelainan_jasmani" value="<?= bi_h($vAny(['kelainan_jasmani'], ['kelainan_jasmani'])) ?>"></div>

          <div class="bi-field full"><label>10a. Alamat Lengkap</label><input class="bi-fc" name="s_alamat" value="<?= bi_h($vSiswa('alamat')) ?>"></div>
          <div class="bi-field"><label>RT</label><input class="bi-fc" name="s_rt" value="<?= bi_h($vSiswa('rt')) ?>"></div>
          <div class="bi-field"><label>RW</label><input class="bi-fc" name="s_rw" value="<?= bi_h($vSiswa('rw')) ?>"></div>
          <div class="bi-field"><label>Desa / Kelurahan</label><input class="bi-fc" name="s_kelurahan" value="<?= bi_h($vSiswa('kelurahan')) ?>"></div>
          <div class="bi-field"><label>Kecamatan</label><input class="bi-fc" name="s_kecamatan" value="<?= bi_h($vSiswa('kecamatan')) ?>"></div>
          <div class="bi-field"><label>Kode Pos</label><input class="bi-fc" name="s_kode_pos" value="<?= bi_h($vSiswa('kode_pos')) ?>"></div>
          <div class="bi-field"><label>10b. No. Telepon / HP / WA</label><input class="bi-fc" name="s_hp" value="<?= bi_h($vAny([], ['hp', 'no_wa_aktif', 'telepon'])) ?>"></div>

          <div class="bi-field"><label>11a. Bertempat Tinggal Pada (Orang Tua / Wali / Lainnya)</label><input class="bi-fc" name="s_bertempat_tinggal_pada" value="<?= bi_h($vAny([], ['bertempat_tinggal_pada', 'jenis_tinggal'], 'Orang Tua')) ?>"></div>
          <div class="bi-field"><label>11b. Jarak Tempat Tinggal ke Sekolah (KM)</label><input class="bi-fc" name="s_jarak_rumah_km" value="<?= bi_h($vAny(['jarak_rumah_ke_sekolah'], ['jarak_rumah_km'])) ?>"></div>
        </div>

        <!-- BAGIAN B: KETERANGAN ORANG TUA / WALI SISWA -->
        <div class="bi-section-title">B. Keterangan Orang Tua / Wali Siswa</div>
        <div class="bi-fields">
          <div class="bi-field"><label>1a. Nama Ayah Kandung</label><input class="bi-fc" name="s_nama_ayah" value="<?= bi_h($vSiswa('nama_ayah')) ?>"></div>
          <div class="bi-field"><label>2a. Pendidikan Tertinggi Ayah</label><input class="bi-fc" name="s_ayah_pendidikan" value="<?= bi_h($vSiswa('ayah_pendidikan')) ?>"></div>
          <div class="bi-field"><label>3a. Pekerjaan Ayah</label><input class="bi-fc" name="s_ayah_pekerjaan" value="<?= bi_h($vSiswa('ayah_pekerjaan')) ?>"></div>

          <div class="bi-field"><label>1b. Nama Ibu Kandung</label><input class="bi-fc" name="s_nama_ibu" value="<?= bi_h($vSiswa('nama_ibu')) ?>"></div>
          <div class="bi-field"><label>2b. Pendidikan Tertinggi Ibu</label><input class="bi-fc" name="s_ibu_pendidikan" value="<?= bi_h($vSiswa('ibu_pendidikan')) ?>"></div>
          <div class="bi-field"><label>3b. Pekerjaan Ibu</label><input class="bi-fc" name="s_ibu_pekerjaan" value="<?= bi_h($vSiswa('ibu_pekerjaan')) ?>"></div>

          <div class="bi-field"><label>4a. Nama Wali Siswa (Jika Ada)</label><input class="bi-fc" name="s_nama_wali" value="<?= bi_h($vSiswa('nama_wali')) ?>"></div>
          <div class="bi-field"><label>4b. Hubungan Keluarga dengan Siswa</label><input class="bi-fc" name="s_wali_hubungan" placeholder="Paman / Nenek / Kakak" value="<?= bi_h($vAny(['wali_hubungan'], ['wali_hubungan'])) ?>"></div>
          <div class="bi-field"><label>4c. Pendidikan Tertinggi Wali</label><input class="bi-fc" name="s_wali_pendidikan" value="<?= bi_h($vSiswa('wali_pendidikan')) ?>"></div>
          <div class="bi-field"><label>4d. Pekerjaan Wali</label><input class="bi-fc" name="s_wali_pekerjaan" value="<?= bi_h($vSiswa('wali_pekerjaan')) ?>"></div>
        </div>

        <!-- BAGIAN C: PERKEMBANGAN SISWA (PENDIDIKAN SEBELUMNYA & JASMANI) -->
        <div class="bi-section-title">C. Perkembangan Siswa — 1. Pendidikan Sebelumnya</div>
        <div class="bi-fields">
          <div class="bi-field"><label>Asal Siswa Baru Tingkat I (PAUD / TK / Rumah Tangga)</label><input class="bi-fc" name="b_nama_paud" value="<?= bi_h($vAny(['nama_paud', 'asal_siswa'], ['sekolah_asal'])) ?>" placeholder="Nama TK / PAUD"></div>
          <div class="bi-field"><label>Tanggal &amp; Nomor Surat Keterangan / Ijazah TK/PAUD</label><input class="bi-fc" name="b_tanggal_nomor_ijazah" value="<?= bi_h($vBook('tanggal_nomor_ijazah')) ?>"></div>
          <div class="bi-field"><label>Alamat Pendidikan Sebelumnya</label><input class="bi-fc" name="b_alamat_asal" value="<?= bi_h($vBook('alamat_asal')) ?>"></div>

          <div class="bi-field"><label>Pindahan dari Sekolah Lain (Nama Sekolah Asal)</label><input class="bi-fc" name="b_nama_sekolah_asal" value="<?= bi_h($vBook('nama_sekolah_asal')) ?>"></div>
          <div class="bi-field"><label>Pindahan Dari Tingkat / Diterima di Tingkat</label><input class="bi-fc" name="b_dari_tingkat" placeholder="Mis. Kelas 3" value="<?= bi_h($vBook('dari_tingkat')) ?>"></div>
          <div class="bi-field"><label>Diterima Tanggal (Pindahan)</label><input class="bi-fc" name="b_diterima_tanggal" placeholder="YYYY-MM-DD / Teks" value="<?= bi_h($vBook('diterima_tanggal')) ?>"></div>
          <div class="bi-field"><label>Diterima di Tingkat</label><input class="bi-fc" name="b_di_tingkat" placeholder="Mis. Kelas 3" value="<?= bi_h($vBook('di_tingkat')) ?>"></div>
          <div class="bi-field"><label>Tanggal &amp; Nomor Surat Pindah</label><input class="bi-fc" name="b_pindah_tanggal_surat" value="<?= bi_h($vBook('pindah_tanggal_surat')) ?>"></div>
        </div>

        <div class="bi-section-title">C.3. Keadaan Jasmani Berkala (Kelas 1 s.d. Kelas 6)</div>
        <div class="bi-table-wrap">
          <table class="bi-table" style="min-width:720px;">
            <thead>
              <tr>
                <th>Tingkat</th>
                <th>Tahun Pelajaran</th>
                <th>Berat Badan (kg)</th>
                <th>Tinggi Badan (cm)</th>
                <th>Penyakit</th>
                <th>Kelainan Jasmani</th>
              </tr>
            </thead>
            <tbody>
              <?php for ($k = 1; $k <= 6; $k++): ?>
                <tr>
                  <td><strong>Kelas <?= $k ?></strong></td>
                  <td><input class="bi-fc" name="b_jasmani_tahun_<?= $k ?>" placeholder="20../20.." value="<?= bi_h($vBook('jasmani_tahun_' . $k)) ?>"></td>
                  <td><input class="bi-fc" name="b_berat_badan_<?= $k ?>" placeholder="kg" value="<?= bi_h($vBook('berat_badan_' . $k, $k === 1 ? $vSiswa('berat_badan') : '')) ?>"></td>
                  <td><input class="bi-fc" name="b_tinggi_badan_<?= $k ?>" placeholder="cm" value="<?= bi_h($vBook('tinggi_badan_' . $k, $k === 1 ? $vSiswa('tinggi_badan') : '')) ?>"></td>
                  <td><input class="bi-fc" name="b_penyakit_<?= $k ?>" value="<?= bi_h($vBook('penyakit_' . $k)) ?>"></td>
                  <td><input class="bi-fc" name="b_kelainan_jasmani_<?= $k ?>" value="<?= bi_h($vBook('kelainan_jasmani_' . $k)) ?>"></td>
                </tr>
              <?php endfor; ?>
            </tbody>
          </table>
        </div>

        <!-- BAGIAN D & E: BEA SISWA & MENINGGALKAN SEKOLAH -->
        <div class="bi-section-title">D. Bea Siswa / PIP &amp; E. Meninggalkan Sekolah</div>
        <div class="bi-fields">
          <div class="bi-field full"><label>D. Jenis Bea Siswa / Bantuan Pendidikan (PIP / KIP / Tahun / Kelas)</label><input class="bi-fc" name="b_jenis_bea_siswa" placeholder="Contoh: PIP Kemendikbud Tahun 2026 / Nomor KIP ..." value="<?= bi_h($vBook('jenis_bea_siswa') ?: (($vSiswa('layak_pip') === 'Ya' || $vSiswa('penerima_kip') === 'Ya') ? ('PIP / KIP ' . $vSiswa('nomor_kip')) : '')) ?>"></div>

          <?php $tkt_edit_curr = (int)($student['tingkat'] ?? 0); ?>
          <div class="bi-field">
            <label>Status Siswa (Master Data)</label>
            <select class="bi-fc" name="s_status_siswa">
              <?php foreach (['Aktif', 'Lulus', 'Mutasi', 'Berhenti', 'Meninggal'] as $stOpt):
                $dis_lulus = ($stOpt === 'Lulus' && $tkt_edit_curr !== 6);
              ?>
                <option value="<?= $stOpt ?>" <?= $vSiswa('status_siswa', 'Aktif') === $stOpt ? 'selected' : '' ?> <?= $dis_lulus ? 'disabled' : '' ?>>
                  <?= $stOpt ?><?= $dis_lulus ? ' (Khusus Kelas 6)' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="bi-field"><label>E.1a. Tamat Belajar / Tahun Lulus</label><input class="bi-fc" name="s_tahun_lulus" placeholder="Contoh: 2026" value="<?= bi_h($vAny(['tahun_tamat'], ['tahun_lulus'])) ?>"></div>
          <div class="bi-field"><label>E.1b. Nomor Seri Ijazah / STTB</label><input class="bi-fc" name="s_no_ijazah" value="<?= bi_h($vAny(['nomor_ijazah'], ['no_ijazah'])) ?>"></div>

          <div class="bi-field"><label>E.1c. Melanjutkan ke Sekolah (SMP/MTs)</label><input class="bi-fc" name="s_melanjutkan_ke" value="<?= bi_h($vAny(['melanjutkan_ke_sekolah'], ['melanjutkan_ke'])) ?>"></div>
          <div class="bi-field"><label>Alamat Sekolah Lanjutan</label><input class="bi-fc" name="s_alamat_sekolah_lanjutan" value="<?= bi_h($vAny(['melanjutkan_di'], ['alamat_sekolah_lanjutan'])) ?>"></div>
          <div class="bi-field"><label>Tanggal Lulus / Keluar Sekolah</label><input type="date" class="bi-fc" name="s_tanggal_keluar" value="<?= bi_h($vSiswa('tanggal_keluar')) ?>"></div>

          <div class="bi-field"><label>E.2a. Pindah dari Tingkat</label><input class="bi-fc" name="b_pindah_dari_tingkat" value="<?= bi_h($vBook('pindah_dari_tingkat')) ?>"></div>
          <div class="bi-field"><label>E.2b. Pindah ke Sekolah Tujuan</label><input class="bi-fc" name="s_sekolah_tujuan" value="<?= bi_h($vAny(['pindah_ke_sekolah'], ['sekolah_tujuan', 'melanjutkan_ke'])) ?>"></div>
          <div class="bi-field"><label>E.2c. Pindah Ke Tingkat</label><input class="bi-fc" name="s_ke_tingkat" value="<?= bi_h($vAny(['pindah_ke_tingkat'], ['ke_tingkat'])) ?>"></div>
          <div class="bi-field"><label>E.2d. Tanggal &amp; No. Surat Pindah</label><input class="bi-fc" name="s_no_surat_pindah" value="<?= bi_h($vAny(['pindah_tanggal_surat'], ['no_surat_pindah'])) ?>"></div>
          <div class="bi-field"><label>E.2e. Tanggal Pindah (Jika Berbeda)</label><input class="bi-fc" name="b_tanggal_pindah" value="<?= bi_h($vBook('tanggal_pindah', $vSiswa('tanggal_keluar'))) ?>"></div>

          <div class="bi-field"><label>E.3b. Sebab / Alasan Keluar / Mutasi</label><input class="bi-fc" name="s_alasan_keluar" value="<?= bi_h($vAny(['alasan_keluar'], ['alasan_keluar'])) ?>"></div>
          <div class="bi-field"><label>Prestasi Akademik / Non-Akademik</label><input class="bi-fc" name="b_prestasi" value="<?= bi_h($vBook('prestasi')) ?>"></div>

          <div class="bi-field full"><label>Catatan yang Penting</label><textarea class="bi-fc" name="b_catatan_penting"><?= bi_h($vBook('catatan_penting')) ?></textarea></div>
        </div>

        <!-- OPSIONAL HALAMAN 3: RANGKING & NAIK TINGKAT PER KELAS -->
        <div class="bi-section-title">F. Pengisian Tambahan Rekap Hal. 3 (Rangking &amp; Naik Tingkat per Kelas)</div>
        <div class="bi-table-wrap">
          <table class="bi-table" style="min-width:680px;">
            <thead>
              <tr>
                <th>Tingkat</th>
                <th>Rangking Semester 1</th>
                <th>Rangking Semester 2</th>
                <th>Status Naik / Tidak Naik Tingkat</th>
              </tr>
            </thead>
            <tbody>
              <?php for ($k = 1; $k <= 6; $k++):
                $rk1 = (string)($rank_per_kelas[(string)$k]['1'] ?? '');
                $rk2 = (string)($rank_per_kelas[(string)$k]['2'] ?? '');
                $nk  = (string)($naik_per_kelas[(string)$k] ?? '');
              ?>
                <tr>
                  <td><strong>Kelas <?= $k ?></strong></td>
                  <td><input class="bi-fc" name="rank_kls[<?= $k ?>][1]" placeholder="-" value="<?= bi_h($rk1) ?>"></td>
                  <td><input class="bi-fc" name="rank_kls[<?= $k ?>][2]" placeholder="-" value="<?= bi_h($rk2) ?>"></td>
                  <td><input class="bi-fc" name="naik_kls[<?= $k ?>]" placeholder="Naik Tingkat / Lulus" value="<?= bi_h($nk) ?>"></td>
                </tr>
              <?php endfor; ?>
            </tbody>
          </table>
        </div>

        <div class="bi-form-actions">
          <button type="submit" class="bi-btn primary" id="biSubmitBtn">💾 Simpan Buku Induk &amp; Biodata</button>
          <a class="bi-btn emerald" href="cetak_masal.php?id_siswa=<?= $id ?>&id_kelas=<?= (int)($student['id_kelas'] ?? 0) ?>&perorangan=1">
            🖨️ Cetak Buku Induk (3 Hal)
          </a>
          <a class="bi-btn" href="cetak_masal.php?id_siswa=<?= $id ?>&id_kelas=<?= (int)($student['id_kelas'] ?? 0) ?>&perorangan=1&format=nilai_detail">
            📋 Data Nilai S.1 &amp; S.2
          </a>
        </div>
      </form>
    <?php endif; ?>
  </section>

</div>
</main>

<script>
(function(){
  const inp = document.getElementById('biSearchInput');
  if (inp) {
    inp.addEventListener('input', function(){
      const q = (inp.value || '').toLowerCase().trim();
      document.querySelectorAll('#biStudentTable tbody tr.bi-row').forEach(function(tr){
        const key = tr.getAttribute('data-search') || '';
        tr.style.display = (!q || key.indexOf(q) !== -1) ? '' : 'none';
      });
    });
  }
  const form = document.getElementById('biFormSave');
  const btn = document.getElementById('biSubmitBtn');
  if (form && btn) {
    form.addEventListener('submit', function(){
      btn.disabled = true;
      btn.textContent = '⏳ Menyimpan...';
    });
  }
})();
</script>
</body></html>
