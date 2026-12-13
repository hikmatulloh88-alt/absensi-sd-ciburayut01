<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/guru_access.php";
require_once __DIR__ . "/_bootstrap.php";

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school')) ? app_current_school($koneksi) : [];
$menu_aktif = 'erapor_nilai';
$page_title = 'Input Nilai Sumatif & Deskripsi e-Rapor - ' . ($school_ctx['nama_sekolah'] ?? 'SDN Ciburayut 01');

/* Tahun ajaran */
$tahun_list = [];
try {
    $qt = @mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC");
    if ($qt) while ($r = mysqli_fetch_assoc($qt)) $tahun_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/nilai tahun_ajaran] ' . $e->getMessage());
}

$id_tahun = (int)($_REQUEST['id_tahun_ajaran'] ?? 0);
if ($id_tahun <= 0) {
    $ta_ctx = ta_aktif($koneksi);
    $id_tahun = (int)($ta_ctx['id_tahun_ajaran'] ?? 0);
}
if ($id_tahun <= 0 && $tahun_list) $id_tahun = (int)$tahun_list[0]['id_tahun_ajaran'];

$periode = null;
foreach ($tahun_list as $t) {
    if ((int)$t['id_tahun_ajaran'] === $id_tahun) { $periode = $t; break; }
}
$semester_str = erapor_normalize_semester_num($periode['semester'] ?? '') === 2 ? 'Genap' : 'Gasal';
$setting_er = erapor_get_setting($koneksi, $id_tahun);
$bobot_slm = (int)($setting_er['bobot_slm'] ?? 50);
$bobot_sas = (int)($setting_er['bobot_sas'] ?? 50);

/* Kelas (Admin/Operator: semua; Wali Kelas: kelasnya; Guru Mapel: kelas yang ditugaskan; Lainnya: terkunci) */
$gm_assignments = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('erapor_guru_mapel_assignments')) ? erapor_guru_mapel_assignments($koneksi) : [];
$role_type = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('erapor_role_type')) ? erapor_role_type($koneksi) : 'none';
if ($role_type === 'none') {
    http_response_code(403);
    exit('Akses ditolak: akun Guru Anda belum ditugaskan sebagai Wali Kelas atau Guru Mapel. Hubungi Admin/Operator.');
}
$wali_kelas_ids = ($role_type === 'wali') ? guru_kelas_ids($koneksi) : [];
$allowed_kelas_ids = $wali_kelas_ids;
foreach ($gm_assignments as $gm) {
    $allowed_kelas_ids[] = (int)$gm['id_kelas'];
}
$allowed_kelas_ids = array_values(array_unique(array_filter($allowed_kelas_ids)));

$sch_k_cond = erapor_school_where('', $school_id);
$kelas_where = "WHERE status='Aktif' AND $sch_k_cond";
if ($role_type !== 'admin') {
    $kelas_where .= $allowed_kelas_ids ? " AND id_kelas IN (" . implode(',', $allowed_kelas_ids) . ")" : " AND 1=0";
}

$kelas_list = [];
try {
    $qk = @mysqli_query($koneksi, "SELECT id_kelas, nama_kelas, tingkat FROM kelas $kelas_where ORDER BY tingkat ASC, nama_kelas ASC");
    if ($qk) while ($r = mysqli_fetch_assoc($qk)) $kelas_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/nilai kelas] ' . $e->getMessage());
}

$id_kelas = (int)($_REQUEST['id_kelas'] ?? 0);
if ($id_kelas <= 0 && $kelas_list) $id_kelas = (int)$kelas_list[0]['id_kelas'];
if ($role_type !== 'admin' && $id_kelas > 0 && !in_array($id_kelas, $allowed_kelas_ids, true)) {
    http_response_code(403);
    exit('Akses ditolak: Anda tidak memiliki akses ke kelas ini.');
}

$is_wali_di_kelas = in_array($id_kelas, $wali_kelas_ids, true);
$allowed_mapel_kelas = [];
foreach ($gm_assignments as $gm) {
    if ((int)$gm['id_kelas'] === $id_kelas) {
        $allowed_mapel_kelas[(int)$gm['id_mapel']] = true;
    }
}

$kelas_terpilih = null;
foreach ($kelas_list as $k) {
    if ((int)$k['id_kelas'] === $id_kelas) { $kelas_terpilih = $k; break; }
}
$tingkat = (int)($kelas_terpilih['tingkat'] ?? 1);
if ($tingkat < 1 || $tingkat > 6) $tingkat = 1;
$ta_str_snap = (string)($periode['tahun_ajaran'] ?? '');
$sem_num_snap = ($semester_str === 'Genap') ? 2 : 1;

/* Mapel aktif sesuai tingkat & hak akses guru */
$mapel_list = [];
try {
    $sch_em_cond = erapor_school_where('em', $school_id);
    $sch_m_cond  = erapor_school_where('m', $school_id);
    $qm = @mysqli_query(
        $koneksi,
        "SELECT m.id_mapel, m.nama_mapel, COALESCE(em.kelompok, 'Wajib') AS kelompok
         FROM mata_pelajaran m
         INNER JOIN erapor_mapel em ON em.id_mapel = m.id_mapel AND em.tingkat = $tingkat AND em.aktif = 1 AND $sch_em_cond
         WHERE m.status = 'Aktif' AND $sch_m_cond
         ORDER BY em.urutan ASC, m.nama_mapel ASC"
    );
    if ($qm) {
        while ($r = mysqli_fetch_assoc($qm)) {
            $mid_r = (int)$r['id_mapel'];
            if ($role_type === 'admin' || $is_wali_di_kelas || isset($allowed_mapel_kelas[$mid_r])) {
                $mapel_list[] = $r;
            }
        }
    }
} catch (Throwable $e) {
    error_log('[erapor/nilai mapel] ' . $e->getMessage());
}

$valid_mapel_ids = array_map(fn($x) => (int)$x['id_mapel'], $mapel_list);
$id_mapel = (int)($_REQUEST['id_mapel'] ?? 0);
if (($id_mapel <= 0 || !in_array($id_mapel, $valid_mapel_ids, true)) && $mapel_list) {
    $id_mapel = (int)$mapel_list[0]['id_mapel'];
}
$can_edit_mapel = ($id_mapel > 0 && in_array($id_mapel, $valid_mapel_ids, true));

$mapel_nama = 'Mata Pelajaran';
foreach ($mapel_list as $m) {
    if ((int)$m['id_mapel'] === $id_mapel) { $mapel_nama = (string)$m['nama_mapel']; break; }
}

/* Tujuan Pembelajaran (TP) per sekolah */
$tp_list = [];
if ($id_mapel > 0) {
    try {
        $sch_tp_cond = erapor_school_where('', $school_id);
        $st_tp = @mysqli_prepare($koneksi, "SELECT id_tp, kode_tp, deskripsi_tp FROM erapor_tp WHERE $sch_tp_cond AND id_mapel = ? AND tingkat = ? AND semester = ? AND aktif = 1 ORDER BY kode_tp ASC, id_tp ASC");
        if ($st_tp) {
            mysqli_stmt_bind_param($st_tp, 'iis', $id_mapel, $tingkat, $semester_str);
            mysqli_stmt_execute($st_tp);
            $rt = mysqli_stmt_get_result($st_tp);
            if ($rt) while ($r = mysqli_fetch_assoc($rt)) $tp_list[] = $r;
            mysqli_stmt_close($st_tp);
        }
    } catch (Throwable $e) {
        error_log('[erapor/nilai tp] ' . $e->getMessage());
    }
}

/* Siswa di kelas */
$siswa_list = [];
if ($id_kelas > 0) {
    try {
        $sch_s_cond = erapor_school_where('', $school_id);
        $qs = @mysqli_query($koneksi, "SELECT id_siswa, nis, nisn, nama_siswa FROM siswa WHERE status_siswa='Aktif' AND $sch_s_cond AND id_kelas = $id_kelas ORDER BY nama_siswa ASC");
        if ($qs) while ($r = mysqli_fetch_assoc($qs)) $siswa_list[] = $r;
    } catch (Throwable $e) {
        error_log('[erapor/nilai siswa] ' . $e->getMessage());
    }
}

$pesan = '';
$tipe = '';

/* TAMBAH / RESET / HAPUS BANK TP KURIKULUM MERDEKA */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'reset_bank_tp') {
    if ($role_type !== 'admin') {
        $pesan = 'Hanya Admin/Operator yang dapat memuat ulang Bank CP & TP bawaan.';
        $tipe = 'error';
    } else {
        try {
            seedDefaultCpTp($koneksi, true);
            $pesan = 'Bank CP & TP bawaan Kurikulum Merdeka (Acuan BSKAP No. 046/H/KR/2025 & BKPDM No. 020 Tahun 2026) berhasil dimuat ulang tanpa menghapus TP kustom.';
            $tipe = 'success';
        } catch (Throwable $e) {
            error_log('[erapor/nilai reset_bank_tp] ' . $e->getMessage());
            $pesan = 'Gagal memuat ulang Bank CP & TP bawaan.';
            $tipe = 'error';
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah_tp_kustom') {
    if (!$can_edit_mapel) {
        $pesan = 'Anda tidak memiliki hak akses untuk menambah TP pada mata pelajaran ini.';
        $tipe = 'error';
    } else {
    $cust_elemen = mb_substr(trim((string)($_POST['cust_elemen'] ?? 'Kustom')), 0, 120);
    if ($cust_elemen === '') $cust_elemen = 'Kustom';
    $cust_cp = trim((string)($_POST['cust_cp'] ?? ''));
    if ($cust_cp === '') $cust_cp = 'Tujuan pembelajaran kustom yang disusun oleh guru kelas/mapel.';
    $cust_tp = trim((string)($_POST['cust_tp'] ?? ''));

    if ($id_mapel <= 0 || $cust_tp === '') {
        $pesan = 'Isi kalimat Tujuan Pembelajaran kustom terlebih dahulu.';
        $tipe = 'error';
    } else {
        try {
            bank_tp_ensure_schema($koneksi);
            $fase_k = erapor_fase($tingkat);
            $canon_m = bank_tp_canonical_mapel($mapel_nama);
            if ($canon_m === '') $canon_m = $mapel_nama;
            $kode_k = 'KST-K' . $tingkat . 'S' . $sem_num_snap . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            $st_k = mysqli_prepare(
                $koneksi,
                "INSERT INTO bank_tp (school_id, kode_tp, fase, tingkat_kelas, semester, nama_mapel, elemen, capaian_pembelajaran, tujuan_pembelajaran, acuan_regulasi, is_custom, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Kustom Sekolah', 1, 'Aktif')"
            );
            if ($st_k) {
                mysqli_stmt_bind_param($st_k, 'issiissss', $school_id, $kode_k, $fase_k, $tingkat, $sem_num_snap, $canon_m, $cust_elemen, $cust_cp, $cust_tp);
                if (mysqli_stmt_execute($st_k)) {
                    $pesan = "TP Kustom berhasil ditambahkan ke Bank TP ({$kode_k}).";
                    $tipe = 'success';
                } else {
                    $pesan = 'Gagal menambahkan TP Kustom.';
                    $tipe = 'error';
                }
                mysqli_stmt_close($st_k);
            }
        } catch (Throwable $e) {
            error_log('[erapor/nilai tambah_tp_kustom] ' . $e->getMessage());
            $pesan = 'Terjadi kesalahan saat menyimpan TP Kustom.';
            $tipe = 'error';
        }
    }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hapus_tp_kustom') {
    if (!$can_edit_mapel) {
        $pesan = 'Anda tidak memiliki hak akses untuk menghapus TP mapel ini.';
        $tipe = 'error';
    } else {
    $del_btp_id = (int)($_POST['del_bank_tp_id'] ?? 0);
    if ($del_btp_id > 0) {
        try {
            $st_dbtp = mysqli_prepare($koneksi, "DELETE FROM bank_tp WHERE id = ? AND is_custom = 1 AND " . erapor_school_where('', $school_id));
            if ($st_dbtp) {
                mysqli_stmt_bind_param($st_dbtp, 'i', $del_btp_id);
                mysqli_stmt_execute($st_dbtp);
                mysqli_stmt_close($st_dbtp);
                $pesan = 'TP Kustom dihapus dari Bank TP.';
                $tipe = 'success';
            }
        } catch (Throwable $e) {
            error_log('[erapor/nilai hapus_tp_kustom] ' . $e->getMessage());
            $pesan = 'Gagal menghapus TP Kustom.';
            $tipe = 'error';
        }
    }
    }
}

/* DOWNLOAD TEMPLATE CSV NILAI */
if (isset($_GET['download_template']) && $_GET['download_template'] === '1' && $siswa_list) {
    $kls_slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($kelas_terpilih['nama_kelas'] ?? 'kelas'));
    $mpl_slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', $mapel_nama);
    $fname = 'template_nilai_' . $kls_slug . '_' . $mpl_slug . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    $hdr = ['No', 'NIS', 'Nama Siswa'];
    foreach ($tp_list as $tp) $hdr[] = $tp['kode_tp'];
    $hdr = array_merge($hdr, ['SLM', 'SAS', 'Nilai Rapor', 'Deskripsi']);
    fputcsv($out, $hdr);
    foreach ($siswa_list as $i => $sw) {
        $row = [$i + 1, $sw['nis'] ?: '-', $sw['nama_siswa']];
        foreach ($tp_list as $tp) $row[] = '';
        array_push($row, '', '', '', '');
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

/* IMPORT NILAI DARI CSV */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'import_csv') {
    if (!$can_edit_mapel) {
        $pesan = 'Anda tidak memiliki hak akses untuk mengimpor nilai pada mata pelajaran ini.';
        $tipe = 'error';
    } elseif ($id_tahun <= 0 || $id_kelas <= 0 || $id_mapel <= 0) {
        $pesan = 'Pilih Tahun Ajaran, Kelas, dan Mata Pelajaran terlebih dahulu.';
        $tipe = 'error';
    } elseif (!isset($_FILES['file_csv']) || $_FILES['file_csv']['error'] !== UPLOAD_ERR_OK) {
        $pesan = 'Pilih file CSV yang valid untuk diimpor.';
        $tipe = 'error';
    } else {
        $fh = fopen($_FILES['file_csv']['tmp_name'], 'rb');
        $first = $fh ? fgets($fh) : false;
        $delim = ($first !== false && substr_count($first, ';') > substr_count($first, ',')) ? ';' : ',';
        if ($fh) rewind($fh);
        $header = $fh ? fgetcsv($fh, 0, $delim, '"', '\\') : false;
        if (!$fh || !is_array($header)) {
            $pesan = 'Header CSV tidak terbaca.';
            $tipe = 'error';
        } else {
            $norm = function ($s) {
                $s = preg_replace('/\x{FEFF}/u', '', (string)$s) ?? (string)$s;
                return strtolower(trim($s));
            };
            $colMap = [];
            foreach ($header as $idx => $hName) $colMap[$norm($hName)] = $idx;

            $byId = [];
            $byNis = [];
            $byNisn = [];
            $byNama = [];
            $normName = function ($v) {
                return strtolower(trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-zA-Z0-9\s]+/', ' ', (string)$v))));
            };
            foreach ($siswa_list as $sw) {
                $sidSw = (int)$sw['id_siswa'];
                $byId[(string)$sidSw] = $sidSw;
                if (!empty($sw['nis'])) {
                    $nisK = strtolower(trim((string)$sw['nis']));
                    $byNis[$nisK] = $sidSw;
                    $nisTrim = ltrim($nisK, '0');
                    if ($nisTrim !== '') $byNis[$nisTrim] = $sidSw;
                }
                if (!empty($sw['nisn'])) {
                    $nisnK = strtolower(trim((string)$sw['nisn']));
                    $byNisn[$nisnK] = $sidSw;
                    $nisnTrim = ltrim($nisnK, '0');
                    if ($nisnTrim !== '') $byNisn[$nisnTrim] = $sidSw;
                }
                $byNama[$normName($sw['nama_siswa'])] = $sidSw;
                $byNama[strtolower(trim((string)$sw['nama_siswa']))] = $sidSw;
            }

            $st_tp_up = null;
            $st_nr_up = null;
            $st_leg = null;
            $imported = 0;
            $affected_csv = 0;
            try {
            mysqli_begin_transaction($koneksi);
            $st_tp_up = mysqli_prepare($koneksi, "INSERT INTO erapor_nilai_tp (school_id, id_siswa, id_tp, id_tahun_ajaran, nilai_tp) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE school_id=VALUES(school_id), nilai_tp=VALUES(nilai_tp)");
            $st_nr_up = mysqli_prepare($koneksi, "INSERT INTO erapor_nilai (school_id, id_siswa, id_kelas, id_mapel, id_tahun_ajaran, tahun_ajaran, tingkat_kelas, semester, sumatif_lingkup_materi, sumatif_akhir_semester, nilai_rapor, deskripsi_tertinggi, deskripsi_terendah, deskripsi_final) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE school_id=VALUES(school_id), id_kelas=VALUES(id_kelas), tahun_ajaran=VALUES(tahun_ajaran), tingkat_kelas=VALUES(tingkat_kelas), semester=VALUES(semester), sumatif_lingkup_materi=VALUES(sumatif_lingkup_materi), sumatif_akhir_semester=VALUES(sumatif_akhir_semester), nilai_rapor=VALUES(nilai_rapor), deskripsi_tertinggi=VALUES(deskripsi_tertinggi), deskripsi_terendah=VALUES(deskripsi_terendah), deskripsi_final=VALUES(deskripsi_final)");
            $st_leg_chk = null;
            $st_leg_upd = null;
            $st_leg_ins = null;
            try {
                $chk_leg_tbl = @mysqli_query($koneksi, "SHOW TABLES LIKE 'nilai'");
                if ($chk_leg_tbl && mysqli_num_rows($chk_leg_tbl) > 0) {
                    $st_leg_chk = @mysqli_prepare($koneksi, "SELECT id_nilai FROM nilai WHERE school_id=? AND id_siswa=? AND id_mapel=? AND id_tahun_ajaran=? LIMIT 1");
                    $st_leg_upd = @mysqli_prepare($koneksi, "UPDATE nilai SET id_kelas=?, nilai_akhir=?, nilai_rapor=?, keterangan=? WHERE id_nilai=?");
                    $st_leg_ins = @mysqli_prepare($koneksi, "INSERT INTO nilai (school_id, id_siswa, id_kelas, id_mapel, id_tahun_ajaran, nilai_akhir, nilai_rapor, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                }
            } catch (Throwable $ignored) {}
            while (($row = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
                if ($row === [null] || count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) continue;
                $idVal = (string)(int)trim((string)($row[$colMap['id siswa'] ?? $colMap['id_siswa'] ?? -1] ?? '0'));
                $nisVal = isset($colMap['nis']) ? strtolower(trim((string)($row[$colMap['nis']] ?? ''))) : '';
                $nisnVal = isset($colMap['nisn']) ? strtolower(trim((string)($row[$colMap['nisn']] ?? ''))) : '';
                $namaRawVal = (string)($row[$colMap['nama siswa'] ?? $colMap['nama_siswa'] ?? $colMap['nama'] ?? -1] ?? '');
                $sid = ($idVal !== '0' && isset($byId[$idVal])) ? $byId[$idVal]
                    : ($nisVal !== '' ? ($byNis[$nisVal] ?? ($byNis[ltrim($nisVal, '0')] ?? 0)) : 0);
                if ($sid <= 0 && $nisnVal !== '') $sid = $byNisn[$nisnVal] ?? ($byNisn[ltrim($nisnVal, '0')] ?? 0);
                if ($sid <= 0 && $namaRawVal !== '') $sid = $byNama[strtolower(trim($namaRawVal))] ?? ($byNama[$normName($namaRawVal)] ?? 0);
                if ($sid <= 0) continue;

                $tp_vals = [];
                $max_tp = null;
                $min_tp = null;
                foreach ($tp_list as $tp) {
                    $k = strtolower(trim((string)$tp['kode_tp']));
                    if (!isset($colMap[$k])) continue;
                    $raw = str_replace(',', '.', trim((string)($row[$colMap[$k]] ?? '')));
                    $val = ($raw !== '' && is_numeric($raw)) ? max(0.0, min(100.0, (float)$raw)) : null;
                    if ($st_tp_up) {
                        $tpid = (int)$tp['id_tp'];
                        mysqli_stmt_bind_param($st_tp_up, 'iiiid', $school_id, $sid, $tpid, $id_tahun, $val);
                        mysqli_stmt_execute($st_tp_up);
                    }
                    if ($val !== null) {
                        $tp_vals[] = $val;
                        if ($max_tp === null || $val > $max_tp['val']) $max_tp = ['val' => $val, 'text' => (string)$tp['deskripsi_tp']];
                        if ($min_tp === null || $val < $min_tp['val']) $min_tp = ['val' => $val, 'text' => (string)$tp['deskripsi_tp']];
                    }
                }

                $raw_slm = isset($colMap['slm']) ? str_replace(',', '.', trim((string)($row[$colMap['slm']] ?? ''))) : '';
                $slm = $tp_vals ? round(array_sum($tp_vals) / count($tp_vals), 2) : (($raw_slm !== '' && is_numeric($raw_slm)) ? max(0.0, min(100.0, (float)$raw_slm)) : null);
                $raw_sas = isset($colMap['sas']) ? str_replace(',', '.', trim((string)($row[$colMap['sas']] ?? ''))) : '';
                $sas = ($raw_sas !== '' && is_numeric($raw_sas)) ? max(0.0, min(100.0, (float)$raw_sas)) : null;
                $nr_col_idx = $colMap['nilai rapor'] ?? $colMap['nilai_rapor'] ?? $colMap['nilai akhir'] ?? $colMap['nilai_akhir'] ?? null;
                $raw_nr = ($nr_col_idx !== null) ? str_replace(',', '.', trim((string)($row[$nr_col_idx] ?? ''))) : '';
                if ($raw_nr !== '' && is_numeric($raw_nr)) $nr = (float)round(max(0.0, min(100.0, (float)$raw_nr)), 0);
                else $nr = erapor_hitung_nilai_rapor($slm, $sas, $bobot_slm, $bobot_sas);

                $d_hi = $max_tp ? ('Menunjukkan penguasaan yang baik dalam ' . lcfirst(trim($max_tp['text'], " .")) . '.') : '';
                $d_lo = ($min_tp && $max_tp && $min_tp['text'] !== $max_tp['text']) ? ('Perlu bimbingan dalam ' . lcfirst(trim($min_tp['text'], " .")) . '.') : '';
                $d_final = isset($colMap['deskripsi']) ? trim((string)($row[$colMap['deskripsi']] ?? '')) : '';
                if ($d_final === '' && $d_hi !== '') $d_final = trim($d_hi . ' ' . $d_lo);

                if ($st_nr_up) {
                    mysqli_stmt_bind_param($st_nr_up, 'iiiiisiidddsss', $school_id, $sid, $id_kelas, $id_mapel, $id_tahun, $ta_str_snap, $tingkat, $sem_num_snap, $slm, $sas, $nr, $d_hi, $d_lo, $d_final);
                    if (mysqli_stmt_execute($st_nr_up)) {
                        $imported++;
                        $aff = mysqli_stmt_affected_rows($st_nr_up);
                        if ($aff > 0) $affected_csv += $aff;
                    }
                }
                if ($st_leg_chk && $nr !== null) {
                    try {
                        $ket_short = mb_substr($d_final, 0, 250);
                        $nr_f = (float)$nr;
                        mysqli_stmt_bind_param($st_leg_chk, 'iiii', $school_id, $sid, $id_mapel, $id_tahun);
                        mysqli_stmt_execute($st_leg_chk);
                        $rlg = mysqli_stmt_get_result($st_leg_chk);
                        $row_lg = $rlg ? mysqli_fetch_assoc($rlg) : null;
                        if ($row_lg && $st_leg_upd) {
                            $id_lg = (int)$row_lg['id_nilai'];
                            mysqli_stmt_bind_param($st_leg_upd, 'iddsi', $id_kelas, $nr_f, $nr_f, $ket_short, $id_lg);
                            @mysqli_stmt_execute($st_leg_upd);
                        } elseif ($st_leg_ins) {
                            mysqli_stmt_bind_param($st_leg_ins, 'iiiiidds', $school_id, $sid, $id_kelas, $id_mapel, $id_tahun, $nr_f, $nr_f, $ket_short);
                            @mysqli_stmt_execute($st_leg_ins);
                        }
                    } catch (Throwable $ignored) {}
                }
            }
            mysqli_commit($koneksi);
            if ($st_tp_up) mysqli_stmt_close($st_tp_up);
            if ($st_nr_up) mysqli_stmt_close($st_nr_up);
            if ($st_leg_chk) @mysqli_stmt_close($st_leg_chk);
            if ($st_leg_upd) @mysqli_stmt_close($st_leg_upd);
            if ($st_leg_ins) @mysqli_stmt_close($st_leg_ins);
            fclose($fh);
            $pesan = $imported > 0
                ? "Import CSV selesai: $imported siswa diproses (affected rows DB: $affected_csv)."
                : 'Tidak ada baris siswa yang cocok dari file CSV. Pastikan kolom NIS, NISN, atau Nama Siswa sesuai.';
            $tipe = $imported > 0 ? 'success' : 'error';
            } catch (Throwable $e) {
                @mysqli_rollback($koneksi);
                if ($st_tp_up) @mysqli_stmt_close($st_tp_up);
                if ($st_nr_up) @mysqli_stmt_close($st_nr_up);
                if ($st_leg_chk) @mysqli_stmt_close($st_leg_chk);
                if ($st_leg_upd) @mysqli_stmt_close($st_leg_upd);
                if ($st_leg_ins) @mysqli_stmt_close($st_leg_ins);
                if ($fh) @fclose($fh);
                error_log('[erapor/nilai import_csv] ' . $e->getMessage());
                $pesan = 'Gagal mengimpor file CSV. Periksa kembali format data dan coba lagi.';
                $tipe = 'error';
            }
        }
    }
}

/* SIMPAN MASSAL GAYA SPREADSHEET */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan_nilai') {
    if (!$can_edit_mapel) {
        $pesan = 'Anda tidak memiliki hak akses untuk menyimpan nilai pada mata pelajaran ini.';
        $tipe = 'error';
    } elseif ($id_tahun <= 0 || $id_kelas <= 0 || $id_mapel <= 0) {
        $pesan = 'Pilih Tahun Ajaran, Kelas, dan Mata Pelajaran terlebih dahulu.';
        $tipe = 'error';
    } else {
        $tp_scores = is_array($_POST['tp'] ?? null) ? $_POST['tp'] : [];
        $slm_arr = is_array($_POST['slm'] ?? null) ? $_POST['slm'] : [];
        $sas_arr = is_array($_POST['sas'] ?? null) ? $_POST['sas'] : [];
        $rapor_arr = is_array($_POST['rapor'] ?? null) ? $_POST['rapor'] : [];
        $desc_arr = is_array($_POST['desc'] ?? null) ? $_POST['desc'] : [];

        /* Gabungkan payload JSON terstruktur agar kebal terhadap batas max_input_vars di PHP */
        $payload_raw = trim((string)($_POST['sheet_payload_json'] ?? ''));
        if ($payload_raw !== '') {
            $payload_decoded = json_decode($payload_raw, true);
            if (is_array($payload_decoded)) {
                foreach ($payload_decoded as $pSidRaw => $pRow) {
                    $pSid = (int)$pSidRaw;
                    if ($pSid <= 0 || !is_array($pRow)) continue;
                    if (isset($pRow['tp']) && is_array($pRow['tp'])) {
                        foreach ($pRow['tp'] as $pTpId => $pTpVal) {
                            $tp_scores[$pSid][(int)$pTpId] = $pTpVal;
                        }
                    }
                    if (array_key_exists('slm', $pRow))   $slm_arr[$pSid]   = $pRow['slm'];
                    if (array_key_exists('sas', $pRow))   $sas_arr[$pSid]   = $pRow['sas'];
                    if (array_key_exists('rapor', $pRow)) $rapor_arr[$pSid] = $pRow['rapor'];
                    if (array_key_exists('desc', $pRow))  $desc_arr[$pSid]  = $pRow['desc'];
                }
            }
        }

        $saved = 0;
        $with_nilai = 0;
        $affected_total = 0;
        $already_saved_nr = [];
        if ($siswa_list) {
            $ids_chk = implode(',', array_map(fn($x) => (int)$x['id_siswa'], $siswa_list));
            $sch_chk = erapor_school_where('', $school_id);
            try {
                $q_ex = @mysqli_query($koneksi, "SELECT id_siswa FROM erapor_nilai WHERE $sch_chk AND id_tahun_ajaran = $id_tahun AND id_mapel = $id_mapel AND id_siswa IN ($ids_chk)");
                if ($q_ex) while ($rex = mysqli_fetch_assoc($q_ex)) $already_saved_nr[(int)$rex['id_siswa']] = true;
            } catch (Throwable $ignored) {}
        }

        $st_tp_up = null;
        $st_nr_up = null;
        $st_leg_chk = null;
        $st_leg_upd = null;
        $st_leg_ins = null;
        $st_leg_del = null;
        try {
            mysqli_begin_transaction($koneksi);
            $st_tp_up = mysqli_prepare(
                $koneksi,
                "INSERT INTO erapor_nilai_tp (school_id, id_siswa, id_tp, id_tahun_ajaran, nilai_tp)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   school_id = VALUES(school_id),
                   nilai_tp = VALUES(nilai_tp)"
            );
            $st_nr_up = mysqli_prepare(
                $koneksi,
                "INSERT INTO erapor_nilai (school_id, id_siswa, id_kelas, id_mapel, id_tahun_ajaran, tahun_ajaran, tingkat_kelas, semester, sumatif_lingkup_materi, sumatif_akhir_semester, nilai_rapor, deskripsi_tertinggi, deskripsi_terendah, deskripsi_final)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   school_id = VALUES(school_id),
                   id_kelas = VALUES(id_kelas),
                   tahun_ajaran = VALUES(tahun_ajaran),
                   tingkat_kelas = VALUES(tingkat_kelas),
                   semester = VALUES(semester),
                   sumatif_lingkup_materi = VALUES(sumatif_lingkup_materi),
                   sumatif_akhir_semester = VALUES(sumatif_akhir_semester),
                   nilai_rapor = VALUES(nilai_rapor),
                   deskripsi_tertinggi = VALUES(deskripsi_tertinggi),
                   deskripsi_terendah = VALUES(deskripsi_terendah),
                   deskripsi_final = VALUES(deskripsi_final)"
            );
            try {
                $chk_leg_tbl = @mysqli_query($koneksi, "SHOW TABLES LIKE 'nilai'");
                if ($chk_leg_tbl && mysqli_num_rows($chk_leg_tbl) > 0) {
                    $sch_lg_sim = erapor_school_where('', $school_id);
                    $st_leg_chk = @mysqli_prepare($koneksi, "SELECT id_nilai FROM nilai WHERE school_id=? AND id_siswa=? AND id_mapel=? AND id_tahun_ajaran=? LIMIT 1");
                    $st_leg_upd = @mysqli_prepare($koneksi, "UPDATE nilai SET id_kelas=?, nilai_akhir=?, nilai_rapor=?, keterangan=? WHERE id_nilai=?");
                    $st_leg_ins = @mysqli_prepare($koneksi, "INSERT INTO nilai (school_id, id_siswa, id_kelas, id_mapel, id_tahun_ajaran, nilai_akhir, nilai_rapor, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $st_leg_del = @mysqli_prepare($koneksi, "DELETE FROM nilai WHERE $sch_lg_sim AND id_siswa=? AND id_mapel=? AND id_tahun_ajaran=?");
                }
            } catch (Throwable $ignored) {}

            foreach ($siswa_list as $sw) {
                $sid = (int)$sw['id_siswa'];
                $tp_vals = [];
                $max_tp = null;
                $min_tp = null;

                foreach ($tp_list as $tp) {
                    $tpid = (int)$tp['id_tp'];
                    $raw = str_replace(',', '.', trim((string)($tp_scores[$sid][$tpid] ?? '')));
                    $val = ($raw !== '' && is_numeric($raw)) ? max(0.0, min(100.0, (float)$raw)) : null;
                    if ($st_tp_up && ($val !== null || isset($already_saved_nr[$sid]))) {
                        mysqli_stmt_bind_param($st_tp_up, 'iiiid', $school_id, $sid, $tpid, $id_tahun, $val);
                        mysqli_stmt_execute($st_tp_up);
                    }
                    if ($val !== null) {
                        $tp_vals[] = $val;
                        if ($max_tp === null || $val > $max_tp['val']) $max_tp = ['val' => $val, 'text' => (string)$tp['deskripsi_tp']];
                        if ($min_tp === null || $val < $min_tp['val']) $min_tp = ['val' => $val, 'text' => (string)$tp['deskripsi_tp']];
                    }
                }

                $raw_slm = str_replace(',', '.', trim((string)($slm_arr[$sid] ?? '')));
                $slm = $tp_vals ? round(array_sum($tp_vals) / count($tp_vals), 2) : (($raw_slm !== '' && is_numeric($raw_slm)) ? max(0.0, min(100.0, (float)$raw_slm)) : null);

                $raw_sas = str_replace(',', '.', trim((string)($sas_arr[$sid] ?? '')));
                $sas = ($raw_sas !== '' && is_numeric($raw_sas)) ? max(0.0, min(100.0, (float)$raw_sas)) : null;

                $raw_rapor = str_replace(',', '.', trim((string)($rapor_arr[$sid] ?? '')));
                if ($raw_rapor !== '' && is_numeric($raw_rapor)) {
                    $nr = (float)round(max(0.0, min(100.0, (float)$raw_rapor)), 0);
                } else {
                    $nr = erapor_hitung_nilai_rapor($slm, $sas, $bobot_slm, $bobot_sas);
                }

                $d_hi = $max_tp ? ('Menunjukkan penguasaan yang baik dalam ' . lcfirst(trim($max_tp['text'], " .")) . '.') : '';
                $d_lo = ($min_tp && $max_tp && $min_tp['text'] !== $max_tp['text'])
                    ? ('Perlu bimbingan dalam ' . lcfirst(trim($min_tp['text'], " .")) . '.')
                    : '';
                $d_final = trim((string)($desc_arr[$sid] ?? ''));
                if ($d_final === '' && $d_hi !== '') {
                    $d_final = trim($d_hi . ' ' . $d_lo);
                }

                $has_any_val = ($slm !== null || $sas !== null || $nr !== null || $d_final !== '' || !empty($tp_vals));
                if (!$has_any_val && !isset($already_saved_nr[$sid])) {
                    continue;
                }

                if ($st_nr_up) {
                    mysqli_stmt_bind_param($st_nr_up, 'iiiiisiidddsss', $school_id, $sid, $id_kelas, $id_mapel, $id_tahun, $ta_str_snap, $tingkat, $sem_num_snap, $slm, $sas, $nr, $d_hi, $d_lo, $d_final);
                    if (mysqli_stmt_execute($st_nr_up)) {
                        $saved++;
                        if ($nr !== null) $with_nilai++;
                        $aff = mysqli_stmt_affected_rows($st_nr_up);
                        if ($aff > 0) $affected_total += $aff;
                    }
                }

                if ($st_leg_chk && $nr !== null) {
                    try {
                        $ket_short = mb_substr($d_final, 0, 250);
                        $nr_f = (float)$nr;
                        mysqli_stmt_bind_param($st_leg_chk, 'iiii', $school_id, $sid, $id_mapel, $id_tahun);
                        mysqli_stmt_execute($st_leg_chk);
                        $rlg = mysqli_stmt_get_result($st_leg_chk);
                        $row_lg = $rlg ? mysqli_fetch_assoc($rlg) : null;
                        if ($row_lg && $st_leg_upd) {
                            $id_lg = (int)$row_lg['id_nilai'];
                            mysqli_stmt_bind_param($st_leg_upd, 'iddsi', $id_kelas, $nr_f, $nr_f, $ket_short, $id_lg);
                            @mysqli_stmt_execute($st_leg_upd);
                        } elseif ($st_leg_ins) {
                            mysqli_stmt_bind_param($st_leg_ins, 'iiiiidds', $school_id, $sid, $id_kelas, $id_mapel, $id_tahun, $nr_f, $nr_f, $ket_short);
                            @mysqli_stmt_execute($st_leg_ins);
                        }
                    } catch (Throwable $ignored) {}
                } elseif ($st_leg_del && !$has_any_val) {
                    try {
                        mysqli_stmt_bind_param($st_leg_del, 'iii', $sid, $id_mapel, $id_tahun);
                        @mysqli_stmt_execute($st_leg_del);
                    } catch (Throwable $ignored) {}
                }
            }
            mysqli_commit($koneksi);

            if ($st_tp_up) mysqli_stmt_close($st_tp_up);
            if ($st_nr_up) mysqli_stmt_close($st_nr_up);
            if ($st_leg_chk) @mysqli_stmt_close($st_leg_chk);
            if ($st_leg_upd) @mysqli_stmt_close($st_leg_upd);
            if ($st_leg_ins) @mysqli_stmt_close($st_leg_ins);
            if ($st_leg_del) @mysqli_stmt_close($st_leg_del);

            if ($with_nilai > 0) {
                $pesan = "Berhasil menyimpan nilai & deskripsi: $with_nilai siswa bernilai tersimpan (diproses: $saved siswa, affected rows DB: $affected_total).";
                $tipe = 'success';
            } elseif ($saved > 0) {
                $pesan = "Data siswa berhasil diperbarui ($saved baris diproses, affected rows DB: $affected_total), namun belum ada angka Nilai Rapor terisi.";
                $tipe = 'success';
            } else {
                $pesan = 'Tidak ada nilai terisi yang dikirim untuk disimpan. Pastikan Anda sudah mengisi/mengimpor nilai lalu klik Simpan.';
                $tipe = 'error';
            }
        } catch (Throwable $e) {
            @mysqli_rollback($koneksi);
            if ($st_tp_up) @mysqli_stmt_close($st_tp_up);
            if ($st_nr_up) @mysqli_stmt_close($st_nr_up);
            if ($st_leg_chk) @mysqli_stmt_close($st_leg_chk);
            if ($st_leg_upd) @mysqli_stmt_close($st_leg_upd);
            if ($st_leg_ins) @mysqli_stmt_close($st_leg_ins);
            if ($st_leg_del) @mysqli_stmt_close($st_leg_del);
            error_log('[erapor/nilai simpan_nilai] ' . $e->getMessage());
            $pesan = 'Terjadi kendala saat menyimpan nilai ke database. Data tidak berubah; silakan coba lagi.';
            $tipe = 'error';
        }
    }
}

/* HAPUS NILAI MAPEL (SEMUA ATAU SISWA TERPILIH) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hapus_nilai') {
    if (!$can_edit_mapel) {
        $pesan = 'Anda tidak memiliki hak akses untuk menghapus nilai pada mata pelajaran ini.';
        $tipe = 'error';
    } elseif ($id_tahun <= 0 || $id_kelas <= 0 || $id_mapel <= 0) {
        $pesan = 'Pilih Tahun Ajaran, Kelas, dan Mata Pelajaran terlebih dahulu.';
        $tipe = 'error';
    } elseif (!$siswa_list) {
        $pesan = 'Tidak ada daftar siswa aktif di kelas ini.';
        $tipe = 'error';
    } else {
        $hapus_mode = (($_POST['hapus_mode'] ?? 'all') === 'selected') ? 'selected' : 'all';
        $valid_sids = array_map(fn($x) => (int)$x['id_siswa'], $siswa_list);

        if ($hapus_mode === 'selected') {
            $raw_sids = is_array($_POST['hapus_sids'] ?? null) ? $_POST['hapus_sids'] : [];
            $target_sids = array_values(array_unique(array_filter(array_map('intval', $raw_sids), fn($sid) => $sid > 0 && in_array($sid, $valid_sids, true))));
        } else {
            $target_sids = $valid_sids;
        }

        if (!$target_sids) {
            $pesan = 'Pilih minimal satu siswa yang nilainya akan dihapus.';
            $tipe = 'error';
        } else {
            $pmeta_del = erapor_periode_meta($koneksi, $id_tahun);
            $ta_ids_del = array_values(array_unique(array_filter(array_map('intval', $pmeta_del['matching_ids'] ?: [$id_tahun]), fn($v) => $v > 0)));
            if (!$ta_ids_del) $ta_ids_del = [$id_tahun];
            $ta_ids_del_sql = implode(',', $ta_ids_del);
            $target_sids_sql = implode(',', $target_sids);
            $ta_str_del = trim((string)($pmeta_del['tahun_ajaran'] ?? $ta_str_snap));
            $sem_num_del = (int)($pmeta_del['semester_num'] ?? $sem_num_snap);
            $sem_strs_del = $sem_num_del === 2 ? "'2','genap','semester 2'" : "'1','gasal','ganjil','semester 1'";

            $del_tp_rows = 0;
            $del_nr_rows = 0;
            $del_lg_rows = 0;

            $st_del_tp = null;
            $st_del_nr = null;
            $st_del_lg = null;
            try {
                mysqli_begin_transaction($koneksi);

                $sch_ntp_cond = erapor_school_where('ntp', $school_id);
                $sch_tp_join = erapor_school_where('tp', $school_id);
                $st_del_tp = mysqli_prepare(
                    $koneksi,
                    "DELETE ntp FROM erapor_nilai_tp ntp
                     INNER JOIN erapor_tp tp ON tp.id_tp = ntp.id_tp
                     WHERE $sch_ntp_cond
                       AND $sch_tp_join
                       AND ntp.id_siswa IN ($target_sids_sql)
                       AND ntp.id_tahun_ajaran IN ($ta_ids_del_sql)
                       AND tp.id_mapel = ?
                       AND tp.tingkat = ?
                       AND tp.semester = ?"
                );
                if ($st_del_tp) {
                    mysqli_stmt_bind_param($st_del_tp, 'iis', $id_mapel, $tingkat, $semester_str);
                    mysqli_stmt_execute($st_del_tp);
                    $del_tp_rows = max(0, (int)mysqli_stmt_affected_rows($st_del_tp));
                }

                $sch_en_cond = erapor_school_where('', $school_id);
                if ($ta_str_del !== '') {
                    $st_del_nr = mysqli_prepare(
                        $koneksi,
                        "DELETE FROM erapor_nilai
                         WHERE $sch_en_cond
                           AND id_siswa IN ($target_sids_sql)
                           AND id_mapel = ?
                           AND (id_tahun_ajaran IN ($ta_ids_del_sql)
                                OR (TRIM(COALESCE(tahun_ajaran, '')) = ?
                                    AND (semester = ? OR LOWER(TRIM(CAST(COALESCE(semester, '') AS CHAR))) IN ($sem_strs_del))))"
                    );
                    if ($st_del_nr) {
                        mysqli_stmt_bind_param($st_del_nr, 'isi', $id_mapel, $ta_str_del, $sem_num_del);
                        mysqli_stmt_execute($st_del_nr);
                        $del_nr_rows = max(0, (int)mysqli_stmt_affected_rows($st_del_nr));
                    }
                } else {
                    $st_del_nr = mysqli_prepare(
                        $koneksi,
                        "DELETE FROM erapor_nilai
                         WHERE $sch_en_cond
                           AND id_siswa IN ($target_sids_sql)
                           AND id_mapel = ?
                           AND id_tahun_ajaran IN ($ta_ids_del_sql)"
                    );
                    if ($st_del_nr) {
                        mysqli_stmt_bind_param($st_del_nr, 'i', $id_mapel);
                        mysqli_stmt_execute($st_del_nr);
                        $del_nr_rows = max(0, (int)mysqli_stmt_affected_rows($st_del_nr));
                    }
                }

                try {
                    $chk_leg_del = @mysqli_query($koneksi, "SHOW TABLES LIKE 'nilai'");
                    if ($chk_leg_del && mysqli_num_rows($chk_leg_del) > 0) {
                        $sch_lg_cond = erapor_school_where('', $school_id);
                        $st_del_lg = @mysqli_prepare(
                            $koneksi,
                            "DELETE FROM nilai
                             WHERE $sch_lg_cond
                               AND id_siswa IN ($target_sids_sql)
                               AND id_mapel = ?
                               AND id_tahun_ajaran IN ($ta_ids_del_sql)"
                        );
                        if ($st_del_lg) {
                            mysqli_stmt_bind_param($st_del_lg, 'i', $id_mapel);
                            mysqli_stmt_execute($st_del_lg);
                            $del_lg_rows = max(0, (int)mysqli_stmt_affected_rows($st_del_lg));
                        }
                    }
                } catch (Throwable $ignored) {}

                mysqli_commit($koneksi);
                if ($st_del_tp) mysqli_stmt_close($st_del_tp);
                if ($st_del_nr) mysqli_stmt_close($st_del_nr);
                if ($st_del_lg) @mysqli_stmt_close($st_del_lg);

                $jml_target = count($target_sids);
                $total_deleted = $del_tp_rows + $del_nr_rows + $del_lg_rows;
                if ($total_deleted > 0) {
                    $extra_lg = $del_lg_rows > 0 ? ", Leger Legacy: {$del_lg_rows}" : '';
                    $pesan = $hapus_mode === 'all'
                        ? "Berhasil menghapus seluruh nilai {$mapel_nama} untuk {$jml_target} siswa (TP: {$del_tp_rows}, Nilai Rapor: {$del_nr_rows}{$extra_lg})."
                        : "Berhasil menghapus nilai {$mapel_nama} untuk {$jml_target} siswa terpilih (TP: {$del_tp_rows}, Nilai Rapor: {$del_nr_rows}{$extra_lg}).";
                } else {
                    $pesan = "Tabel nilai {$mapel_nama} sudah bersih (belum ada data tersimpan di database untuk siswa yang dipilih).";
                }
                $tipe = 'success';
            } catch (Throwable $e) {
                @mysqli_rollback($koneksi);
                if ($st_del_tp) @mysqli_stmt_close($st_del_tp);
                if ($st_del_nr) @mysqli_stmt_close($st_del_nr);
                if ($st_del_lg) @mysqli_stmt_close($st_del_lg);
                error_log('[erapor/nilai hapus_nilai] ' . $e->getMessage());
                $pesan = 'Gagal menghapus nilai dari database. Data tetap aman; silakan coba lagi.';
                $tipe = 'error';
            }
        }
    }
}

/* Load nilai tersimpan (konsisten dengan filter school_id + tahun_ajaran + mapel di cetak & leger) */
$saved_tp = [];
$saved_nr = [];
if ($siswa_list && $id_mapel > 0 && $id_tahun > 0) {
    $ids_arr = array_map(fn($x) => (int)$x['id_siswa'], $siswa_list);
    $ids = implode(',', $ids_arr);
    $pmeta_load = erapor_periode_meta($koneksi, $id_tahun);
    $ta_ids_load = implode(',', array_map('intval', $pmeta_load['matching_ids'] ?: [$id_tahun]));
    $sch_ntp_cond = erapor_school_where('', $school_id);
    try {
        $qntp = @mysqli_query($koneksi, "SELECT id_siswa, id_tp, nilai_tp FROM erapor_nilai_tp WHERE $sch_ntp_cond AND id_tahun_ajaran IN ($ta_ids_load) AND id_siswa IN ($ids)");
        if ($qntp) while ($r = mysqli_fetch_assoc($qntp)) $saved_tp[(int)$r['id_siswa']][(int)$r['id_tp']] = $r['nilai_tp'];
    } catch (Throwable $e) {
    }

    $loaded_ctx = erapor_load_nilai_index($koneksi, $school_id, $id_tahun, $ids_arr, $mapel_list);
    foreach ($siswa_list as $sw_l) {
        $sid_l = (int)$sw_l['id_siswa'];
        if (isset($loaded_ctx['erapor'][$sid_l][$id_mapel])) {
            $saved_nr[$sid_l] = $loaded_ctx['erapor'][$sid_l][$id_mapel];
        } elseif (isset($loaded_ctx['legacy'][$sid_l][$id_mapel])) {
            $lg_r = $loaded_ctx['legacy'][$sid_l][$id_mapel];
            $saved_nr[$sid_l] = [
                'nilai_rapor' => $lg_r['nilai_rapor'] ?? $lg_r['nilai_akhir'] ?? '',
                'deskripsi_final' => $lg_r['keterangan'] ?? '',
            ];
        }
    }
}

/* Muat Bank CP & TP Kurikulum Merdeka bawaan + kustom sesuai Kelas, Semester, & Mapel aktif */
$bank_tp_list = ($id_mapel > 0 && function_exists('bank_tp_for_context'))
    ? bank_tp_for_context($koneksi, $tingkat, $sem_num_snap, $mapel_nama)
    : [];
$bank_cp_groups = [];
$bank_acuan_list = [];
$arts_branch_order = ['Seni Rupa', 'Seni Musik', 'Seni Tari', 'Seni Teater'];
$detect_arts_branch = static function (string $el) use ($arts_branch_order): string {
    $low = strtolower(trim($el));
    foreach ($arts_branch_order as $br) {
        if (strpos($low, strtolower($br)) !== false) {
            return $br;
        }
    }
    return '';
};
$is_seni_budaya_ctx = ($id_mapel > 0 && function_exists('bank_tp_canonical_mapel') && bank_tp_canonical_mapel($mapel_nama) === 'Seni Budaya');
$arts_branches_avail = [];

foreach ($bank_tp_list as $btp) {
    $elName = trim((string)($btp['elemen'] ?? 'Umum')) ?: 'Umum';
    $cpTxt = trim((string)($btp['capaian_pembelajaran'] ?? ''));
    if ($cpTxt !== '' && !isset($bank_cp_groups[$elName])) {
        $bank_cp_groups[$elName] = [
            'cp' => $cpTxt,
            'branch' => $detect_arts_branch($elName),
        ];
    }
    $acuanTxt = trim((string)($btp['acuan_regulasi'] ?? ''));
    if ($acuanTxt !== '' && !in_array($acuanTxt, $bank_acuan_list, true)) {
        $bank_acuan_list[] = $acuanTxt;
    }
    if ($is_seni_budaya_ctx) {
        $brName = $detect_arts_branch($elName);
        if ($brName !== '') {
            $arts_branches_avail[$brName] = ($arts_branches_avail[$brName] ?? 0) + 1;
        }
    }
}
/* Pertahankan urutan cabang seni standar: Seni Rupa, Seni Musik, Seni Tari, Seni Teater */
if ($arts_branches_avail) {
    $orderedArts = [];
    foreach ($arts_branch_order as $br) {
        if (isset($arts_branches_avail[$br])) {
            $orderedArts[$br] = $arts_branches_avail[$br];
        }
    }
    $arts_branches_avail = $orderedArts;
}
$has_arts_filter = count($arts_branches_avail) > 1;
$active_arts_branch = trim((string)($_GET['cabang_seni'] ?? ''));
if ($has_arts_filter && !isset($arts_branches_avail[$active_arts_branch])) {
    $active_arts_branch = (string)array_key_first($arts_branches_avail);
}
$visible_bank_tp_count = 0;
foreach ($bank_tp_list as $btp) {
    $brItem = $has_arts_filter ? $detect_arts_branch((string)($btp['elemen'] ?? '')) : '';
    if (!$has_arts_filter || $brItem === '' || $brItem === $active_arts_branch) {
        $visible_bank_tp_count++;
    }
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.en-wrap { max-width: 1480px; margin: 0 auto; }
.en-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.en-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
.en-head p { margin: 0; font-size: 13.5px; }
.en-card { padding: 20px; margin-bottom: 16px; }
.en-filters { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; align-items: end; }
.en-field label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px; }
.en-fc { width: 100%; height: 42px; padding: 0 12px; font-size: 13.5px; box-sizing: border-box; }
.en-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 42px; padding: 0 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13.5px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; }
.en-btn-gen { background: linear-gradient(135deg, #8b5cf6, #ec4899); }
.en-btn-save { background: linear-gradient(135deg, #10b981, #059669); height: 46px; padding: 0 26px; font-size: 14.5px; }
.en-btn-danger { background: linear-gradient(135deg, #ef4444, #dc2626); color: #fff !important; height: 46px; padding: 0 22px; font-size: 14.5px; box-shadow: 0 8px 20px rgba(220, 38, 38, 0.25); }
.en-btn-danger:hover { filter: brightness(1.06); }
.en-bottom-actions { margin-top: 18px; display: flex; justify-content: flex-end; align-items: center; gap: 10px; flex-wrap: wrap; }
.hn-mode-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 12px; }
.hn-mode-card { display: flex; align-items: flex-start; gap: 9px; padding: 11px 13px; border-radius: 14px; border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.35)); background: var(--play-input-bg, #f8fafc); color: var(--play-text, #1e293b); cursor: pointer; transition: all 0.15s ease; }
.hn-mode-card input { margin-top: 3px; accent-color: #ef4444; }
.hn-mode-card.active { border-color: #ef4444; background: rgba(239, 68, 68, 0.10); }
.hn-warn-box { padding: 11px 14px; border-radius: 13px; border: 1px solid rgba(239, 68, 68, 0.35); background: rgba(239, 68, 68, 0.10); color: #b91c1c; font-size: 12.5px; font-weight: 600; line-height: 1.45; margin-bottom: 12px; }
.hn-stu-box { display: none; border: 1px solid var(--play-row-border, rgba(148,163,184,0.28)); border-radius: 14px; padding: 10px; background: var(--play-input-bg, #f8fafc); margin-bottom: 12px; }
.hn-stu-box.open { display: block; }
.hn-stu-list { max-height: 250px; overflow-y: auto; display: grid; gap: 6px; margin-top: 8px; }
.hn-stu-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 10px; border-radius: 10px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.22)); cursor: pointer; font-size: 13px; color: var(--play-text, #1e293b); }
.hn-stu-row:hover { border-color: #ef4444; }
.hn-stu-badge { font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 999px; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #2563eb); white-space: nowrap; }
.hn-stu-badge.empty { background: rgba(148,163,184,0.18); color: var(--play-muted, #64748b); }
html[data-theme="cyber"] .hn-warn-box, html[data-ui-theme="cyber"] .hn-warn-box,
html[data-theme="neon"] .hn-warn-box, html[data-ui-theme="neon"] .hn-warn-box { background: rgba(239, 68, 68, 0.16); color: #fecaca; border-color: rgba(248, 113, 113, 0.42); }
html[data-theme="cyber"] .hn-mode-card, html[data-ui-theme="cyber"] .hn-mode-card,
html[data-theme="neon"] .hn-mode-card, html[data-ui-theme="neon"] .hn-mode-card { background: rgba(15, 30, 54, 0.85); color: #f8fafc; }
html[data-theme="cyber"] .hn-mode-card.active, html[data-ui-theme="cyber"] .hn-mode-card.active,
html[data-theme="neon"] .hn-mode-card.active, html[data-ui-theme="neon"] .hn-mode-card.active { background: rgba(239, 68, 68, 0.18); border-color: #f87171; }
html[data-theme="cyber"] .hn-stu-box, html[data-ui-theme="cyber"] .hn-stu-box,
html[data-theme="neon"] .hn-stu-box, html[data-ui-theme="neon"] .hn-stu-box { background: rgba(15, 30, 54, 0.72); }
html[data-theme="cyber"] .hn-stu-row, html[data-ui-theme="cyber"] .hn-stu-row,
html[data-theme="neon"] .hn-stu-row, html[data-ui-theme="neon"] .hn-stu-row { color: #f8fafc; }
.en-alert { padding: 13px 16px; border-radius: 16px; margin-bottom: 14px; font-weight: 600; font-size: 13.5px; }
.en-alert.alert-success { background: #dcfce7; color: #166534; }
.en-alert.alert-error { background: #ffe4e6; color: #be123c; }
.en-toolbar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 12px; }
.en-hint { font-size: 12.5px; padding: 8px 13px; border-radius: 12px; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #2563eb); font-weight: 600; }
.en-sheet-wrap { overflow-x: auto; border-radius: 16px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.25)); }
.en-table { width: 100%; border-collapse: collapse; min-width: 900px; }
.en-table th, .en-table td { padding: 8px 8px; border-bottom: 1px solid var(--play-row-border, rgba(148,163,184,0.22)); border-right: 1px solid var(--play-row-border, rgba(148,163,184,0.16)); vertical-align: middle; font-size: 13px; }
.en-table th { background: var(--play-th-bg, rgba(219,234,254,0.6)); font-weight: 700; text-align: center; white-space: nowrap; }
.en-table th.left, .en-table td.left { text-align: left; }
.en-table td.sticky-name { min-width: 195px; }
.en-table th.sticky-name { min-width: 195px; }
.en-cell-input { width: 68px; height: 36px; text-align: center; font-weight: 700; font-size: 13.5px; border-radius: 10px !important; padding: 0 4px; }
.en-cell-input:focus { outline: 2px solid var(--play-accent, #2563eb); transform: scale(1.03); }
.en-rapor-badge { display: inline-flex; min-width: 52px; height: 34px; align-items: center; justify-content: center; border-radius: 10px; font-weight: 800; font-size: 14px; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #2563eb); }
.erapor-desc { width: 100%; min-width: 280px; min-height: 54px; padding: 7px 10px; border-radius: 11px; font-family: inherit; font-size: 12.5px; line-height: 1.38; resize: vertical; background: var(--play-input-bg, #fff); border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.3)); color: var(--play-text, #1e293b); box-sizing: border-box; }
.btp-panel { padding: 18px 20px; margin-bottom: 16px; }
.btp-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 12px; }
.btp-badges { display: flex; flex-wrap: wrap; gap: 7px; align-items: center; margin-top: 6px; }
.btp-pill { display: inline-flex; align-items: center; gap: 5px; padding: 4px 11px; border-radius: 999px; font-size: 12px; font-weight: 700; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #2563eb); border: 1px solid var(--play-border, rgba(37,99,235,0.2)); }
.btp-pill.amber { background: rgba(245, 158, 11, 0.16); color: #b45309; border-color: rgba(245, 158, 11, 0.35); }
.btp-elem-custom { background: rgba(139, 92, 246, 0.14); color: #6d28d9; border: 1px solid rgba(139, 92, 246, 0.28); }
html[data-theme="cyber"] .btp-pill.amber, html[data-ui-theme="cyber"] .btp-pill.amber,
html[data-theme="neon"] .btp-pill.amber, html[data-ui-theme="neon"] .btp-pill.amber { background: rgba(255, 179, 0, 0.18); color: #FDE68A; border-color: rgba(255, 179, 0, 0.38); }
html[data-theme="cyber"] .btp-elem-custom, html[data-ui-theme="cyber"] .btp-elem-custom,
html[data-theme="neon"] .btp-elem-custom, html[data-ui-theme="neon"] .btp-elem-custom { background: rgba(139, 92, 246, 0.24); color: #ddd6fe; border-color: rgba(167, 139, 250, 0.40); }
.btp-cp-details { margin-bottom: 12px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.25)); border-radius: 14px; padding: 10px 14px; background: var(--play-input-bg, rgba(255,255,255,0.5)); }
.btp-cp-details summary { cursor: pointer; font-weight: 700; font-size: 13px; color: var(--play-text, #1e293b); }
.btp-cp-list { margin-top: 9px; display: grid; gap: 7px; font-size: 12.5px; line-height: 1.45; color: var(--play-muted, #475569); }
.btp-custom-box { display: none; margin-bottom: 14px; padding: 14px; border-radius: 14px; border: 1px dashed var(--play-accent, #2563eb); background: var(--play-input-bg, #f8fafc); }
.btp-custom-box.open { display: block; }
.btp-custom-grid { display: grid; grid-template-columns: 220px 1fr; gap: 10px; margin-bottom: 10px; }
.btp-list { display: grid; gap: 8px; }
.btp-item { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; padding: 11px 14px; border-radius: 14px; background: var(--play-input-bg, #fff); border: 1px solid var(--play-row-border, rgba(148,163,184,0.24)); }
.btp-item-info { flex: 1 1 320px; min-width: 0; }
.btp-item-meta { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-bottom: 4px; }
.btp-code { font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 999px; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #2563eb); }
.btp-elem { font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: rgba(255, 179, 0, 0.16); color: #d97706; }
.btp-txt { font-size: 13.5px; font-weight: 600; line-height: 1.42; color: var(--play-text, #1e293b); }
.btp-checks { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.btp-chk-lbl { display: inline-flex; align-items: center; gap: 6px; min-height: 38px; padding: 6px 12px; border-radius: 999px; font-size: 12.5px; font-weight: 700; cursor: pointer; border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.35)); background: transparent; color: var(--play-text, #1e293b); user-select: none; transition: all 0.15s ease; }
.btp-chk-lbl input { width: 16px; height: 16px; margin: 0; cursor: pointer; accent-color: #00E5FF; }
.btp-chk-lbl.mastered.checked { background: rgba(16, 185, 129, 0.22); border-color: #10b981; color: #047857; }
.btp-chk-lbl.need.checked { background: rgba(255, 179, 0, 0.22); border-color: #FFB300; color: #b45309; }
.btp-preview-bar { margin-top: 12px; padding: 13px 15px; border-radius: 14px; border: 1px solid var(--play-border, rgba(148,163,184,0.28)); background: var(--play-input-bg, #f8fafc); }
.btp-preview-txt { font-size: 13px; line-height: 1.5; color: var(--play-text, #1e293b); margin: 6px 0 10px; padding: 9px 12px; border-radius: 10px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.2)); min-height: 38px; }
.btp-row-actions { display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 5px; }
.btp-row-pick-btn { border: 1px solid var(--play-border, rgba(37,99,235,0.35)); background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #2563eb); border-radius: 999px; padding: 4px 11px; font-size: 11.5px; font-weight: 800; cursor: pointer; }
.btp-row-clear-btn { border: 1px solid var(--play-row-border, rgba(148,163,184,0.3)); background: transparent; color: var(--play-muted, #64748b); border-radius: 999px; padding: 3px 8px; font-size: 11px; font-weight: 700; cursor: pointer; }
.btp-modal { display: none; position: fixed; inset: 0; z-index: 1350; background: rgba(6, 13, 26, 0.72); backdrop-filter: blur(8px); align-items: center; justify-content: center; padding: 14px; }
.btp-modal.open { display: flex; }
.btp-modal-card { width: min(760px, 100%); max-height: 90vh; overflow-y: auto; padding: 22px; border-radius: 20px; background: var(--play-glass-strong, #fff); border: 1.5px solid var(--play-border, rgba(148,163,184,0.3)); box-shadow: 0 24px 64px rgba(2,6,23,0.75); color: var(--play-text, #1e293b); }
html[data-theme="cyber"] .btp-elem, html[data-ui-theme="cyber"] .btp-elem,
html[data-theme="neon"] .btp-elem, html[data-ui-theme="neon"] .btp-elem { color: #FDE68A; }
html[data-theme="cyber"] .btp-chk-lbl.mastered.checked, html[data-ui-theme="cyber"] .btp-chk-lbl.mastered.checked,
html[data-theme="neon"] .btp-chk-lbl.mastered.checked, html[data-ui-theme="neon"] .btp-chk-lbl.mastered.checked { color: #6EE7B7; }
html[data-theme="cyber"] .btp-chk-lbl.need.checked, html[data-ui-theme="cyber"] .btp-chk-lbl.need.checked,
html[data-theme="neon"] .btp-chk-lbl.need.checked, html[data-ui-theme="neon"] .btp-chk-lbl.need.checked { color: #FDE68A; }
html[data-theme="cyber"] .btp-modal-card, html[data-ui-theme="cyber"] .btp-modal-card,
html[data-theme="neon"] .btp-modal-card, html[data-ui-theme="neon"] .btp-modal-card { background: rgba(15, 28, 48, 0.97) !important; border-color: rgba(0, 229, 255, 0.42) !important; color: #f8fafc !important; }
.btp-acuan { font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: rgba(16, 185, 129, 0.14); color: #047857; border: 1px solid rgba(16, 185, 129, 0.28); }
html[data-theme="cyber"] .btp-acuan, html[data-ui-theme="cyber"] .btp-acuan,
html[data-theme="neon"] .btp-acuan, html[data-ui-theme="neon"] .btp-acuan { color: #6EE7B7; border-color: rgba(110, 231, 183, 0.35); }
.btp-arts-bar { margin-bottom: 12px; padding: 12px 14px; border-radius: 14px; border: 1.5px solid var(--play-border, rgba(37,99,235,0.28)); background: var(--play-accent-soft, rgba(219,234,254,0.45)); display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.btp-arts-lbl { font-size: 12.5px; font-weight: 800; color: var(--play-text, #1e293b); }
.btp-arts-pills { display: flex; flex-wrap: wrap; gap: 7px; }
.btp-arts-btn { border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.4)); background: var(--play-input-bg, #fff); color: var(--play-text, #1e293b); padding: 7px 14px; border-radius: 999px; font-size: 12.5px; font-weight: 700; cursor: pointer; transition: all 0.16s ease; display: inline-flex; align-items: center; gap: 6px; }
.btp-arts-btn:hover { border-color: var(--play-accent, #0284c7); transform: translateY(-1px); }
.btp-arts-btn.active { background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); color: #ffffff !important; border-color: transparent; box-shadow: 0 6px 16px rgba(2,132,199,0.28); }
.btp-arts-btn small { opacity: 0.85; font-weight: 800; }
html[data-theme="cyber"] .btp-arts-bar, html[data-ui-theme="cyber"] .btp-arts-bar,
html[data-theme="neon"] .btp-arts-bar, html[data-ui-theme="neon"] .btp-arts-bar { background: rgba(15, 30, 54, 0.9); border-color: rgba(0, 229, 255, 0.32); }
html[data-theme="cyber"] .btp-arts-btn, html[data-ui-theme="cyber"] .btp-arts-btn,
html[data-theme="neon"] .btp-arts-btn, html[data-ui-theme="neon"] .btp-arts-btn { background: #0B172A; color: #E2E8F0; border-color: rgba(0, 229, 255, 0.28); }
@media screen and (max-width: 980px) { .en-filters { grid-template-columns: 1fr 1fr; } .btp-custom-grid { grid-template-columns: 1fr; } }
@media screen and (max-width: 768px) { .en-filters { grid-template-columns: 1fr; } .hn-mode-grid { grid-template-columns: 1fr; } .en-bottom-actions { flex-direction: column-reverse; align-items: stretch; } .en-bottom-actions .en-btn { width: 100%; } .btp-checks { width: 100%; } .btp-chk-lbl { flex: 1 1 auto; justify-content: center; } }
</style>

<main class="main-content">
<div class="en-wrap">
    <div class="en-head">
        <div>
            <h1>📝 Input Nilai Sumatif &amp; Deskripsi e-Rapor</h1>
            <p>Mode Spreadsheet cepat · Navigasi panah/Enter seperti Excel · Generator deskripsi capaian otomatis.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="en-btn" style="background:rgba(148,163,184,0.24);color:inherit" href="tp.php?id_mapel=<?= $id_mapel; ?>&amp;tingkat=<?= $tingkat; ?>&amp;semester=<?= urlencode($semester_str); ?>">🎯 Kelola TP</a>
            <?php if ($siswa_list): ?>
                <button type="button" class="en-btn" id="btnDownloadXlsx" style="background:linear-gradient(135deg,#0ea5e9,#0284c7)">📥 Download Template Excel (.xlsx)</button>
            <?php endif; ?>
            <?php if (in_array($role_type, ['admin', 'wali'], true)): ?>
                <a class="en-btn" href="catatan.php?id_kelas=<?= $id_kelas; ?>&amp;id_tahun_ajaran=<?= $id_tahun; ?>">🏅 Ekskul &amp; Catatan</a>
                <a class="en-btn" style="background:linear-gradient(135deg,#10b981,#059669)" href="cetak.php?id_kelas=<?= $id_kelas; ?>&amp;id_tahun_ajaran=<?= $id_tahun; ?>">🖨️ Cetak Rapor</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($siswa_list): ?>
    <section class="en-card glass" style="padding:14px 18px">
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px">
            <div>
                <div style="font-size:13px;font-weight:700">📤 Upload / Import Nilai dari File Excel (<code>.xlsx</code> / <code>.xls</code>) — mendukung Template Nilai e-Rapor maupun <code>TEMPLATE_UPLOAD_NILAI_*.xlsx</code>.</div>
                <div id="excelImportStatus" style="margin-top:4px;font-size:12.5px;font-weight:700;display:none"></div>
            </div>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <input type="file" id="excelImportFile" accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" style="font-size:13px">
                <button type="button" class="en-btn" id="btnImportXlsx" style="height:38px">📤 Muat File Excel ke Tabel</button>
                <button type="button" class="en-btn en-btn-save" id="btnQuickSaveUpload" style="height:38px;padding:0 18px;font-size:13px;display:none">💾 Simpan Sekarang ke Database</button>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($pesan !== ''): ?>
        <div class="en-alert <?= $tipe === 'error' ? 'alert-error' : 'alert-success'; ?>" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
            <span><?= erapor_h($pesan); ?></span>
            <?php if ($tipe === 'success' && in_array($role_type, ['admin', 'wali'], true) && $id_kelas > 0): ?>
                <span style="display:inline-flex;gap:8px;flex-wrap:wrap">
                    <a class="en-btn" style="height:34px;font-size:12px;padding:0 14px;background:linear-gradient(135deg,#059669,#047857)" href="cetak.php?id_kelas=<?= $id_kelas; ?>&amp;id_tahun_ajaran=<?= $id_tahun; ?>">🖨️ Cek &amp; Cetak Rapor Kelas Ini</a>
                    <a class="en-btn" style="height:34px;font-size:12px;padding:0 14px;background:linear-gradient(135deg,#2563eb,#0284c7)" href="leger.php?id_kelas=<?= $id_kelas; ?>&amp;id_tahun_ajaran=<?= $id_tahun; ?>">📑 Buka Leger</a>
                </span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Filter -->
    <section class="en-card glass">
        <form method="get">
            <div class="en-filters">
                <div class="en-field">
                    <label>Tahun Ajaran &amp; Semester</label>
                    <select class="en-fc fc" name="id_tahun_ajaran" onchange="this.form.submit()">
                        <?php foreach ($tahun_list as $t): ?>
                            <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                                <?= erapor_h($t['tahun_ajaran']); ?> — <?= erapor_h($t['semester']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="en-field">
                    <label>Kelas</label>
                    <select class="en-fc fc" name="id_kelas" onchange="this.form.submit()">
                        <?php foreach ($kelas_list as $k):
                            $kLabel = sicibu_format_kelas((string)$k['nama_kelas']);
                        ?>
                            <option value="<?= (int)$k['id_kelas']; ?>" <?= $id_kelas === (int)$k['id_kelas'] ? 'selected' : ''; ?>>
                                <?= erapor_h($kLabel); ?> (<?= erapor_fase((int)$k['tingkat']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="en-field">
                    <label>Mata Pelajaran</label>
                    <select class="en-fc fc" name="id_mapel" onchange="this.form.submit()">
                        <?php foreach ($mapel_list as $m): ?>
                            <option value="<?= (int)$m['id_mapel']; ?>" <?= $id_mapel === (int)$m['id_mapel'] ? 'selected' : ''; ?>>
                                <?= erapor_h($m['nama_mapel']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="en-btn">🔎 Muat Tabel Nilai</button>
            </div>
        </form>
    </section>

    <?php if (!$siswa_list): ?>
        <section class="en-card glass">
            <p style="margin:0;text-align:center;padding:24px">Belum ada siswa aktif di kelas ini.</p>
        </section>
    <?php elseif ($id_mapel <= 0 || !$mapel_list): ?>
        <section class="en-card glass">
            <p style="margin:0;text-align:center;padding:24px">Belum ada Mata Pelajaran aktif untuk kelas ini. Silakan aktifkan mapel di menu <a href="tp.php?tingkat=<?= $tingkat; ?>">Mapel &amp; TP</a>.</p>
        </section>
    <?php else: ?>
    <!-- Panel Built-in Bank CP & TP (Tinggal Klik) -->
    <section class="en-card glass btp-panel">
        <div class="btp-head">
            <div>
                <h2 style="margin:0;font-size:17.5px;font-weight:800">🎯 Bank Tujuan Pembelajaran (TP) &amp; Capaian Pembelajaran (CP)</h2>
                <div class="btp-badges">
                    <span class="btp-pill">📘 <?= erapor_h(erapor_fase($tingkat)); ?> · Kelas <?= $tingkat; ?> · Semester <?= $sem_num_snap; ?> (<?= erapor_h($semester_str); ?>)</span>
                    <span class="btp-pill">📚 <?= erapor_h($mapel_nama); ?></span>
                    <span class="btp-pill amber" id="btpCountPill"><?= $has_arts_filter ? ($visible_bank_tp_count . ' Butir TP · ' . erapor_h($active_arts_branch)) : ($visible_bank_tp_count . ' Butir TP Siap Pilih'); ?></span>
                    <?php foreach ($bank_acuan_list as $acBadge): ?>
                        <span class="btp-pill">📜 <?= erapor_h($acBadge); ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="button" class="en-btn" id="btnToggleCustomTp" style="height:38px;font-size:12.5px;background:rgba(148,163,184,0.22);color:inherit">+ Tambah TP Kustom</button>
                <?php if ($role_type === 'admin'): ?>
                <form method="post" style="display:inline" onsubmit="return confirm('Muat ulang seluruh data Bank CP & TP bawaan Kurikulum Merdeka? TP kustom Anda tetap aman.')">
                    <input type="hidden" name="aksi" value="reset_bank_tp">
                    <input type="hidden" name="id_tahun_ajaran" value="<?= $id_tahun; ?>">
                    <input type="hidden" name="id_kelas" value="<?= $id_kelas; ?>">
                    <input type="hidden" name="id_mapel" value="<?= $id_mapel; ?>">
                    <button type="submit" class="en-btn" style="height:38px;font-size:12.5px;background:linear-gradient(135deg,#f59e0b,#d97706)">🔄 Reset/Muat Ulang Bank TP Bawaan</button>
                </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="btp-custom-box" id="customTpBox">
            <form method="post">
                <input type="hidden" name="aksi" value="tambah_tp_kustom">
                <input type="hidden" name="id_tahun_ajaran" value="<?= $id_tahun; ?>">
                <input type="hidden" name="id_kelas" value="<?= $id_kelas; ?>">
                <input type="hidden" name="id_mapel" value="<?= $id_mapel; ?>">
                <div class="btp-custom-grid">
                    <div class="en-field">
                        <label>Elemen / Topik</label>
                        <input type="text" class="en-fc fc" id="custElemenInput" name="cust_elemen" value="<?= erapor_h($has_arts_filter ? $active_arts_branch : ''); ?>" placeholder="Mis: Bilangan / Akhlak / Seni Rupa">
                    </div>
                    <div class="en-field">
                        <label>Kalimat Tujuan Pembelajaran (TP) *</label>
                        <input type="text" class="en-fc fc" name="cust_tp" required placeholder="Contoh: menyelesaikan soal cerita pecahan senilai dengan tepat">
                    </div>
                </div>
                <div class="en-field" style="margin-bottom:10px">
                    <label>Capaian Pembelajaran / CP (Opsional)</label>
                    <input type="text" class="en-fc fc" name="cust_cp" placeholder="Ringkasan CP terkait (boleh dikosongkan)">
                </div>
                <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap">
                    <button type="button" class="en-btn" id="btnCancelCustomTp" style="height:36px;font-size:12.5px;background:rgba(148,163,184,0.25);color:inherit">Batal</button>
                    <button type="submit" class="en-btn en-btn-save" style="height:36px;font-size:12.5px;padding:0 18px">💾 Simpan TP Kustom</button>
                </div>
            </form>
        </div>

        <?php if ($has_arts_filter): ?>
        <div class="btp-arts-bar" id="btpArtsFilterBar" role="group" aria-label="Filter Cabang Seni Budaya">
            <span class="btp-arts-lbl">🎨 Pilih Cabang Seni yang Diajarkan di Sekolah (tidak tercampur):</span>
            <div class="btp-arts-pills">
                <?php
                $artsIcons = ['Seni Rupa' => '🎨', 'Seni Musik' => '🎵', 'Seni Tari' => '💃', 'Seni Teater' => '🎭'];
                foreach ($arts_branches_avail as $brName => $brCnt):
                ?>
                    <button type="button"
                            class="btp-arts-btn <?= $active_arts_branch === $brName ? 'active' : ''; ?>"
                            data-arts-opt="<?= erapor_h($brName); ?>">
                        <?= $artsIcons[$brName] ?? '✨'; ?> <?= erapor_h($brName); ?> <small>(<?= (int)$brCnt; ?>)</small>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($bank_cp_groups): ?>
        <details class="btp-cp-details">
            <summary>📖 Lihat Capaian Pembelajaran (CP) Resmi <?= erapor_h($mapel_nama); ?> — <?= erapor_h(erapor_fase($tingkat)); ?> (<?= count($bank_cp_groups); ?> Elemen)</summary>
            <div class="btp-cp-list">
                <?php foreach ($bank_cp_groups as $elTitle => $cpMeta):
                    $cpBr = (string)($cpMeta['branch'] ?? '');
                    $cpHide = $has_arts_filter && $cpBr !== '' && $cpBr !== $active_arts_branch;
                ?>
                    <div class="btp-cp-row" data-arts-branch="<?= erapor_h($cpBr); ?>"<?= $cpHide ? ' style="display:none"' : ''; ?>><strong style="color:var(--play-accent,#00E5FF)"><?= erapor_h($elTitle); ?>:</strong> <?= erapor_h((string)($cpMeta['cp'] ?? '')); ?></div>
                <?php endforeach; ?>
            </div>
        </details>
        <?php endif; ?>

        <?php if ($bank_tp_list): ?>
            <div class="btp-list" id="bankTpChecklist">
                <?php foreach ($bank_tp_list as $bIdx => $btp):
                    $btpBr = $has_arts_filter ? $detect_arts_branch((string)($btp['elemen'] ?? '')) : '';
                    $btpHidden = $has_arts_filter && $btpBr !== '' && $btpBr !== $active_arts_branch;
                ?>
                <div class="btp-item" data-btp-idx="<?= $bIdx; ?>" data-arts-branch="<?= erapor_h($btpBr); ?>"<?= $btpHidden ? ' style="display:none"' : ''; ?>>
                    <div class="btp-item-info">
                        <div class="btp-item-meta">
                            <span class="btp-code"><?= erapor_h($btp['kode_tp']); ?></span>
                            <?php if (!empty($btp['elemen'])): ?>
                                <span class="btp-elem"><?= erapor_h($btp['elemen']); ?></span>
                            <?php endif; ?>
                            <?php if (!empty($btp['acuan_regulasi'])): ?>
                                <span class="btp-acuan"><?= erapor_h($btp['acuan_regulasi']); ?></span>
                            <?php endif; ?>
                            <?php if ((int)($btp['is_custom'] ?? 0) === 1): ?>
                                <span class="btp-elem btp-elem-custom">Kustom</span>
                            <?php endif; ?>
                        </div>
                        <div class="btp-txt"><?= erapor_h($btp['tujuan_pembelajaran']); ?></div>
                    </div>
                    <div class="btp-checks">
                        <label class="btp-chk-lbl mastered">
                            <input type="checkbox" class="btp-chk btp-mastered" data-scope="global" data-idx="<?= $bIdx; ?>" data-tp-text="<?= erapor_h($btp['tujuan_pembelajaran']); ?>">
                            <span>✓ Sudah Dikuasai</span>
                        </label>
                        <label class="btp-chk-lbl need">
                            <input type="checkbox" class="btp-chk btp-need" data-scope="global" data-idx="<?= $bIdx; ?>" data-tp-text="<?= erapor_h($btp['tujuan_pembelajaran']); ?>">
                            <span>! Perlu Bimbingan</span>
                        </label>
                        <?php if ((int)($btp['is_custom'] ?? 0) === 1): ?>
                            <form method="post" style="display:inline" onsubmit="return confirm('Hapus TP kustom ini?')">
                                <input type="hidden" name="aksi" value="hapus_tp_kustom">
                                <input type="hidden" name="del_bank_tp_id" value="<?= (int)$btp['id']; ?>">
                                <input type="hidden" name="id_tahun_ajaran" value="<?= $id_tahun; ?>">
                                <input type="hidden" name="id_kelas" value="<?= $id_kelas; ?>">
                                <input type="hidden" name="id_mapel" value="<?= $id_mapel; ?>">
                                <button type="submit" class="btp-row-clear-btn" title="Hapus TP kustom">🗑️</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="btp-preview-bar">
                <div style="font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:0.4px;color:var(--play-accent,#00E5FF)">Pratinjau Kalimat Deskripsi Otomatis:</div>
                <div class="btp-preview-txt" id="btpGlobalPreview">Centang "Sudah Dikuasai" dan/atau "Perlu Bimbingan" pada daftar TP di atas — kalimat deskripsi rapor otomatis terangkai di sini, atau klik tombol "🎯 Pilih TP Siswa" pada masing-masing baris siswa.</div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <button type="button" class="en-btn" id="btnApplyBankAll" style="height:38px;font-size:12.5px">✨ Terapkan ke Semua Siswa</button>
                    <button type="button" class="en-btn" id="btnApplyBankEmpty" style="height:38px;font-size:12.5px;background:linear-gradient(135deg,#10b981,#059669)">✨ Isi yang Deskripsinya Kosong</button>
                    <button type="button" class="en-btn" id="btnClearBankChk" style="height:38px;font-size:12.5px;background:rgba(148,163,184,0.22);color:inherit">🧹 Reset Centangan</button>
                </div>
            </div>
        <?php else: ?>
            <p style="margin:6px 0 0;font-size:13px">Belum ada butir Bank TP yang cocok untuk mapel <strong><?= erapor_h($mapel_nama); ?></strong> di Kelas <?= $tingkat; ?> Semester <?= $sem_num_snap; ?>. Klik <strong>"+ Tambah TP Kustom"</strong> atau <strong>"Reset/Muat Ulang Bank TP Bawaan"</strong>.</p>
        <?php endif; ?>
    </section>

    <section class="en-card glass">
        <div class="en-toolbar">
            <div class="en-hint">
                ⌨️ Tips Excel: Pakai <strong>Panah (← ↑ → ↓)</strong> / <strong>Enter</strong> · Bobot aktif: <strong>SLM <?= $bobot_slm; ?>% + SAS <?= $bobot_sas; ?>%</strong>.
                <?php if (!$tp_list && $bank_tp_list): ?>
                    &nbsp;|&nbsp; 💡 <em>Kolom nilai TP spesifik belum ditarik — isi langsung kolom SLM/SAS, atau <a href="tp.php?id_mapel=<?= $id_mapel; ?>&amp;tingkat=<?= $tingkat; ?>&amp;semester=<?= urlencode($semester_str); ?>" style="color:inherit;font-weight:800">Tarik Bank TP ke kolom nilai</a>.</em>
                <?php elseif (!$tp_list): ?>
                    &nbsp;|&nbsp; ⚠️ Belum ada TP untuk mapel ini — <a href="tp.php?id_mapel=<?= $id_mapel; ?>&amp;tingkat=<?= $tingkat; ?>&amp;semester=<?= urlencode($semester_str); ?>" style="color:inherit;font-weight:800">Tambah TP dulu</a> agar deskripsi otomatis lebih spesifik.
                <?php endif; ?>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                <input type="search" id="filterNamaSiswa" class="en-fc fc" placeholder="🔍 Cari nama / NIS siswa..." style="width:210px;height:38px;font-size:12.5px">
                <button type="button" class="en-btn en-btn-gen" id="btnGenerateAllDesc">✨ Generate Semua Deskripsi Otomatis</button>
            </div>
        </div>

        <form method="post" id="eraporNilaiForm">
            <input type="hidden" name="aksi" value="simpan_nilai">
            <input type="hidden" name="id_tahun_ajaran" value="<?= $id_tahun; ?>">
            <input type="hidden" name="id_kelas" value="<?= $id_kelas; ?>">
            <input type="hidden" name="id_mapel" value="<?= $id_mapel; ?>">
            <input type="hidden" name="sheet_payload_json" id="sheetPayloadJson" value="">

            <div class="en-sheet-wrap">
                <table class="en-table" id="eraporSheet" data-mapel="<?= erapor_h($mapel_nama); ?>">
                    <thead>
                        <tr>
                            <th style="width:42px">No</th>
                            <th class="left sticky-name">Nama Siswa</th>
                            <?php foreach ($tp_list as $tp): ?>
                                <th title="<?= erapor_h($tp['deskripsi_tp']); ?>" data-tp-id="<?= (int)$tp['id_tp']; ?>" data-tp-desc="<?= erapor_h($tp['deskripsi_tp']); ?>">
                                    <?= erapor_h($tp['kode_tp']); ?>
                                    <div style="font-size:10px;font-weight:500;max-width:95px;overflow:hidden;text-overflow:ellipsis"><?= erapor_h($tp['deskripsi_tp']); ?></div>
                                </th>
                            <?php endforeach; ?>
                            <th>SLM<div style="font-size:10px;font-weight:500">(<?= $bobot_slm; ?>% · Rata TP)</div></th>
                            <th>SAS<div style="font-size:10px;font-weight:500">(<?= $bobot_sas; ?>% · Akhir)</div></th>
                            <th>Nilai Rapor</th>
                            <th class="left">Deskripsi Capaian Kompetensi (Bisa Edit Manual)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($siswa_list as $rIdx => $sw):
                            $sid = (int)$sw['id_siswa'];
                            $rowN = $saved_nr[$sid] ?? [];
                            $slmVal = $rowN['sumatif_lingkup_materi'] ?? '';
                            $sasVal = $rowN['sumatif_akhir_semester'] ?? '';
                            $nrVal  = $rowN['nilai_rapor'] ?? '';
                            $descVal = $rowN['deskripsi_final'] ?? '';
                            $colIdx = 0;
                        ?>
                        <tr data-sid="<?= $sid; ?>" data-nis="<?= erapor_h($sw['nis'] ?: ''); ?>" data-nisn="<?= erapor_h($sw['nisn'] ?: ''); ?>" data-nama="<?= erapor_h($sw['nama_siswa']); ?>" data-row="<?= $rIdx; ?>">
                            <td style="text-align:center"><?= $rIdx + 1; ?></td>
                            <td class="left sticky-name">
                                <div style="font-weight:700"><?= erapor_h($sw['nama_siswa']); ?></div>
                                <small>NIS: <?= erapor_h($sw['nis'] ?: '-'); ?></small>
                            </td>
                            <?php foreach ($tp_list as $tp):
                                $tpid = (int)$tp['id_tp'];
                                $vtp = $saved_tp[$sid][$tpid] ?? '';
                                $vtpDisp = ($vtp !== '' && $vtp !== null) ? rtrim(rtrim(number_format((float)$vtp, 2, '.', ''), '0'), '.') : '';
                            ?>
                                <td style="text-align:center">
                                    <input type="number" step="0.01" min="0" max="100"
                                           class="en-cell-input nav-cell tp-input"
                                           name="tp[<?= $sid; ?>][<?= $tpid; ?>]"
                                           value="<?= erapor_h($vtpDisp); ?>"
                                           data-row="<?= $rIdx; ?>" data-col="<?= $colIdx++; ?>"
                                           data-tp-desc="<?= erapor_h($tp['deskripsi_tp']); ?>">
                                </td>
                            <?php endforeach; ?>
                            <td style="text-align:center">
                                <input type="number" step="0.01" min="0" max="100"
                                       class="en-cell-input nav-cell slm-input"
                                       name="slm[<?= $sid; ?>]"
                                       value="<?= $slmVal !== '' && $slmVal !== null ? erapor_h(rtrim(rtrim(number_format((float)$slmVal, 2, '.', ''), '0'), '.')) : ''; ?>"
                                       data-row="<?= $rIdx; ?>" data-col="<?= $colIdx++; ?>"
                                       <?= $tp_list ? 'readonly title="Dihitung otomatis dari rata-rata TP"' : ''; ?>>
                            </td>
                            <td style="text-align:center">
                                <input type="number" step="0.01" min="0" max="100"
                                       class="en-cell-input nav-cell sas-input"
                                       name="sas[<?= $sid; ?>]"
                                       value="<?= $sasVal !== '' && $sasVal !== null ? erapor_h(rtrim(rtrim(number_format((float)$sasVal, 2, '.', ''), '0'), '.')) : ''; ?>"
                                       data-row="<?= $rIdx; ?>" data-col="<?= $colIdx++; ?>">
                            </td>
                            <td style="text-align:center">
                                <input type="number" step="1" min="0" max="100"
                                       class="en-cell-input nav-cell rapor-input"
                                       name="rapor[<?= $sid; ?>]"
                                       value="<?= $nrVal !== '' && $nrVal !== null ? (int)round((float)$nrVal) : ''; ?>"
                                       data-row="<?= $rIdx; ?>" data-col="<?= $colIdx++; ?>"
                                       style="font-weight:800;background:var(--play-accent-soft,#dbeafe)">
                            </td>
                            <td>
                                <?php if ($bank_tp_list): ?>
                                <div class="btp-row-actions">
                                    <button type="button" class="btp-row-pick-btn" data-sid="<?= $sid; ?>" data-nama="<?= erapor_h($sw['nama_siswa']); ?>">🎯 Pilih TP Siswa</button>
                                    <button type="button" class="btp-row-clear-btn" data-sid="<?= $sid; ?>" title="Kosongkan deskripsi">✕</button>
                                </div>
                                <?php endif; ?>
                                <textarea class="erapor-desc" id="desc_siswa_<?= $sid; ?>" name="desc[<?= $sid; ?>]" placeholder="Klik 'Pilih TP Siswa' atau 'Generate Semua Deskripsi Otomatis' atau ketik manual..."><?= erapor_h($descVal); ?></textarea>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="en-bottom-actions">
                <button type="button" class="en-btn en-btn-danger" id="btnOpenHapusNilai">🗑️ Hapus Nilai</button>
                <button type="submit" class="en-btn en-btn-save">💾 Simpan Semua Nilai &amp; Deskripsi</button>
            </div>
        </form>
    </section>
    <?php endif; ?>
</div>
</main>

<!-- Modal Hapus Nilai -->
<?php if ($siswa_list && $id_mapel > 0 && $mapel_list): ?>
<div class="btp-modal" id="modalHapusNilai" aria-hidden="true">
    <div class="btp-modal-card" style="width:min(640px,100%)">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px">
            <div>
                <h3 style="margin:0;font-size:17.5px;font-weight:800">🗑️ Hapus Nilai Mata Pelajaran</h3>
                <div style="font-size:13px;font-weight:700;color:var(--play-accent,#00E5FF);margin-top:2px">
                    <?= erapor_h($mapel_nama); ?> · <?= erapor_h(sicibu_format_kelas((string)($kelas_terpilih['nama_kelas'] ?? ''))); ?> · <?= erapor_h(($periode['tahun_ajaran'] ?? '') . ' (' . $semester_str . ')'); ?>
                </div>
            </div>
            <button type="button" class="btp-row-clear-btn" id="btnCloseModalHapus" style="font-size:16px;padding:4px 10px">✕</button>
        </div>

        <div class="hn-warn-box">
            ⚠️ Tindakan ini menghapus Nilai TP, SLM, SAS, Nilai Rapor, dan Deskripsi untuk mata pelajaran ini di database (termasuk sinkronisasi Leger &amp; Cetak Rapor). Mapel dan kelas lain tidak terpengaruh.
        </div>

        <form method="post" id="formHapusNilai">
            <input type="hidden" name="aksi" value="hapus_nilai">
            <input type="hidden" name="id_tahun_ajaran" value="<?= $id_tahun; ?>">
            <input type="hidden" name="id_kelas" value="<?= $id_kelas; ?>">
            <input type="hidden" name="id_mapel" value="<?= $id_mapel; ?>">

            <div class="hn-mode-grid">
                <label class="hn-mode-card active" data-hn-card="all">
                    <input type="radio" name="hapus_mode" value="all" checked>
                    <div>
                        <div style="font-weight:800;font-size:13.5px">Hapus Semua Nilai</div>
                        <div style="font-size:12px;opacity:0.82">Kosongkan seluruh <?= count($siswa_list); ?> siswa di mapel ini</div>
                    </div>
                </label>
                <label class="hn-mode-card" data-hn-card="selected">
                    <input type="radio" name="hapus_mode" value="selected">
                    <div>
                        <div style="font-weight:800;font-size:13.5px">Pilih Siswa Tertentu</div>
                        <div style="font-size:12px;opacity:0.82">Centang 1 atau beberapa siswa saja</div>
                    </div>
                </label>
            </div>

            <div class="hn-stu-box" id="hnStudentBox">
                <input type="search" id="hnFilterStu" class="en-fc fc" placeholder="🔍 Cari nama / NIS siswa..." style="height:36px;font-size:12.5px;margin-bottom:8px">
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    <button type="button" class="btp-row-pick-btn" id="btnHnPickFilled">✓ Pilih yang Ada Nilai</button>
                    <button type="button" class="btp-row-pick-btn" id="btnHnPickAll">Pilih Semua</button>
                    <button type="button" class="btp-row-clear-btn" id="btnHnPickNone">Kosongkan Pilihan</button>
                </div>
                <div class="hn-stu-list" id="hnStudentList"></div>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap;margin-top:6px">
                <button type="button" class="en-btn" id="btnCancelModalHapus" style="height:42px;background:rgba(148,163,184,0.24);color:inherit">Batal</button>
                <button type="submit" class="en-btn en-btn-danger" id="btnConfirmHapusNilai" style="height:42px">🗑️ Ya, Hapus Semua Nilai (<?= count($siswa_list); ?> Siswa)</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal Pilih TP Per Siswa -->
<div class="btp-modal" id="modalBankTpSiswa" aria-hidden="true">
    <div class="btp-modal-card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:10px">
            <div>
                <h3 style="margin:0;font-size:17.5px;font-weight:800">🎯 Pilih TP Rapor Siswa</h3>
                <div id="modalBtpStudentName" style="font-size:13px;font-weight:700;color:var(--play-accent,#00E5FF);margin-top:2px"></div>
            </div>
            <button type="button" class="btp-row-clear-btn" id="btnCloseModalBtp" style="font-size:16px;padding:4px 10px">✕</button>
        </div>
        <div id="modalBtpArtsBar" class="btp-arts-bar" style="display:none;margin-bottom:10px"></div>
        <div class="btp-list" id="modalBtpList"></div>
        <div class="btp-preview-bar" style="margin-top:12px">
            <div style="font-size:11.5px;font-weight:800;text-transform:uppercase;color:var(--play-accent,#00E5FF)">Pratinjau Deskripsi Siswa Ini:</div>
            <div class="btp-preview-txt" id="modalBtpPreview">Centang TP yang dikuasai dan/atau perlu bimbingan di atas.</div>
            <div style="display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap">
                <button type="button" class="en-btn" id="btnClearModalBtp" style="height:38px;font-size:12.5px;background:rgba(148,163,184,0.22);color:inherit">🧹 Kosongkan Centangan</button>
                <button type="button" class="en-btn en-btn-save" id="btnApplyModalBtp" style="height:38px;font-size:13px;padding:0 18px">✅ Pasang ke Rapor Siswa</button>
            </div>
        </div>
    </div>
</div>

<script>
const BANK_TP_ITEMS = <?= json_encode(array_values(array_map(fn($x) => [
    'id' => (int)$x['id'],
    'kode' => (string)$x['kode_tp'],
    'elemen' => (string)($x['elemen'] ?? ''),
    'branch' => $has_arts_filter ? $detect_arts_branch((string)($x['elemen'] ?? '')) : '',
    'acuan' => (string)($x['acuan_regulasi'] ?? ''),
    'tp' => (string)$x['tujuan_pembelajaran'],
    'is_custom' => (int)($x['is_custom'] ?? 0),
], $bank_tp_list))); ?>;
const BANK_TP_ARTS = <?= json_encode([
    'enabled' => $has_arts_filter,
    'branches' => array_keys($arts_branches_avail),
    'active' => $active_arts_branch,
    'tingkat' => $tingkat,
    'explicit' => isset($_GET['cabang_seni']) && $_GET['cabang_seni'] !== '',
]); ?>;
const SLM_WEIGHT = <?= (int)$bobot_slm; ?>;
const SAS_WEIGHT = <?= (int)$bobot_sas; ?>;
</script>

<script>
(function () {
    const sheet = document.getElementById('eraporSheet');
    if (!sheet) return;
    const mapelName = sheet.getAttribute('data-mapel') || 'mata pelajaran ini';

    function calcWeightedRapor(slm, sas) {
        const wSlm = SLM_WEIGHT;
        const wSas = SAS_WEIGHT;
        const wTot = (wSlm + wSas) > 0 ? (wSlm + wSas) : 100;
        if (slm !== null && sas !== null) {
            if (wSlm > 0 && wSas === 0) return Math.round(slm);
            if (wSas > 0 && wSlm === 0) return Math.round(sas);
            return Math.round(((slm * wSlm) + (sas * wSas)) / wTot);
        }
        if (slm !== null) return Math.round(slm);
        if (sas !== null) return Math.round(sas);
        return '';
    }

    function recalcRow(tr) {
        const tpInputs = tr.querySelectorAll('.tp-input');
        const slmInput = tr.querySelector('.slm-input');
        const sasInput = tr.querySelector('.sas-input');
        const raporInput = tr.querySelector('.rapor-input');

        let slm = null;
        if (tpInputs.length > 0) {
            let sum = 0, cnt = 0;
            tpInputs.forEach(function (inp) {
                const v = parseFloat(inp.value);
                if (!isNaN(v)) { sum += Math.max(0, Math.min(100, v)); cnt++; }
            });
            if (cnt > 0) {
                slm = Math.round((sum / cnt) * 100) / 100;
                if (slmInput) slmInput.value = slm;
            } else if (slmInput) {
                slmInput.value = '';
            }
        } else if (slmInput) {
            const v = parseFloat(slmInput.value);
            if (!isNaN(v)) slm = Math.max(0, Math.min(100, v));
        }

        let sas = null;
        if (sasInput) {
            const v = parseFloat(sasInput.value);
            if (!isNaN(v)) sas = Math.max(0, Math.min(100, v));
        }

        if (raporInput) {
            raporInput.value = calcWeightedRapor(slm, sas);
        }
    }

    /* Filter cepat nama / NIS siswa di tabel spreadsheet */
    const filterInp = document.getElementById('filterNamaSiswa');
    if (filterInp) {
        filterInp.addEventListener('input', function () {
            const q = (filterInp.value || '').trim().toLowerCase();
            sheet.querySelectorAll('tbody tr').forEach(function (tr) {
                const nm = (tr.getAttribute('data-nama') || '').toLowerCase();
                const ns = (tr.getAttribute('data-nis') || '').toLowerCase();
                tr.style.display = (!q || nm.indexOf(q) !== -1 || ns.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    sheet.addEventListener('input', function (e) {
        if (e.target.classList.contains('tp-input') || e.target.classList.contains('slm-input') || e.target.classList.contains('sas-input')) {
            const tr = e.target.closest('tr');
            if (tr) recalcRow(tr);
        }
    });

    /* Navigasi Excel-style (Arrow keys + Enter) */
    sheet.addEventListener('keydown', function (e) {
        const target = e.target;
        if (!target.classList.contains('nav-cell')) return;
        const r = parseInt(target.getAttribute('data-row'), 10);
        const c = parseInt(target.getAttribute('data-col'), 10);
        let nr = r, nc = c;
        if (e.key === 'ArrowRight') nc = c + 1;
        else if (e.key === 'ArrowLeft') nc = c - 1;
        else if (e.key === 'ArrowDown' || e.key === 'Enter') nr = r + 1;
        else if (e.key === 'ArrowUp') nr = r - 1;
        else return;

        const nextEl = sheet.querySelector('.nav-cell[data-row="' + nr + '"][data-col="' + nc + '"]');
        if (nextEl) {
            e.preventDefault();
            nextEl.focus();
            if (typeof nextEl.select === 'function') nextEl.select();
        }
    });

    function cleanPhrase(txt) {
        txt = (txt || '').trim().replace(/\.+$/, '');
        if (!txt) return '';
        if (txt.length > 1 && /^[A-Z]{2}/.test(txt)) return txt;
        return txt.charAt(0).toLowerCase() + txt.slice(1);
    }

    function activeBankTpPhrases() {
        if (typeof BANK_TP_ITEMS === 'undefined' || !BANK_TP_ITEMS.length) return [];
        const useArts = (typeof BANK_TP_ARTS !== 'undefined' && BANK_TP_ARTS.enabled);
        const curBranch = (document.querySelector('#btpArtsFilterBar .btp-arts-btn.active') || {}).getAttribute
            ? (document.querySelector('#btpArtsFilterBar .btp-arts-btn.active').getAttribute('data-arts-opt') || BANK_TP_ARTS.active)
            : '';
        const list = [];
        BANK_TP_ITEMS.forEach(function (it) {
            if (useArts && it.branch && curBranch && it.branch !== curBranch) return;
            const p = cleanPhrase(it.tp);
            if (p) list.push(p);
        });
        return list;
    }

    function autoDescFromScoreFallback(rv, bankPhrases) {
        if (bankPhrases && bankPhrases.length > 0) {
            if (rv >= 85) {
                const pick = bankPhrases.slice(0, 2);
                const joined = pick.length > 1 ? (pick[0] + ' serta ' + pick[1]) : pick[0];
                return 'Menunjukkan penguasaan yang sangat baik dalam ' + joined + '.';
            }
            if (rv >= 70) {
                const hi = bankPhrases[0];
                const lo = bankPhrases.length > 1 ? bankPhrases[1] : '';
                return 'Menunjukkan penguasaan yang baik dalam ' + hi + '.' + (lo ? (' Perlu bimbingan dalam ' + lo + '.') : '');
            }
            const needList = bankPhrases.slice(0, 2);
            const needJoined = needList.length > 1 ? (needList[0] + ' serta ' + needList[1]) : needList[0];
            return 'Perlu bimbingan dalam ' + needJoined + '.';
        }
        if (rv >= 85) return 'Menunjukkan penguasaan yang sangat baik dalam memahami dan menerapkan materi ' + mapelName + '.';
        if (rv >= 70) return 'Menunjukkan penguasaan yang baik dalam pembelajaran ' + mapelName + ', perlu penguatan pada beberapa topik.';
        return 'Perlu bimbingan lebih lanjut dalam memahami kompetensi dasar ' + mapelName + '.';
    }

    /* Generator Semua Deskripsi Otomatis */
    const genBtn = document.getElementById('btnGenerateAllDesc');
    if (genBtn) {
        genBtn.addEventListener('click', function () {
            const bankPhrases = activeBankTpPhrases();
            let updated = 0;
            sheet.querySelectorAll('tbody tr').forEach(function (tr) {
                const descEl = tr.querySelector('textarea.erapor-desc');
                if (!descEl) return;
                const tpInputs = tr.querySelectorAll('.tp-input');
                let items = [];
                tpInputs.forEach(function (inp) {
                    const v = parseFloat(inp.value);
                    const d = cleanPhrase(inp.getAttribute('data-tp-desc'));
                    if (!isNaN(v) && d) items.push({ val: v, desc: d });
                });

                if (items.length > 0) {
                    items.sort(function (a, b) { return b.val - a.val; });
                    const hi = items[0];
                    const lo = items[items.length - 1];
                    let text = 'Menunjukkan penguasaan yang baik dalam ' + hi.desc + '.';
                    if (items.length > 1 && lo.desc !== hi.desc && lo.val < hi.val) {
                        text += ' Perlu bimbingan dalam ' + lo.desc + '.';
                    }
                    descEl.value = text;
                    updated++;
                } else {
                    const raporVal = parseFloat((tr.querySelector('.rapor-input') || {}).value);
                    if (!isNaN(raporVal)) {
                        descEl.value = autoDescFromScoreFallback(raporVal, bankPhrases);
                        updated++;
                    }
                }
            });
            if (window.showAppToast) {
                window.showAppToast('Deskripsi otomatis berhasil dibuat untuk ' + updated + ' siswa.', 'success');
            }
        });
    }

    /* ---------- Export Template Excel (.xlsx) & Import Excel (.xlsx/.xls) via SheetJS ---------- */
    const klsName = <?= json_encode((string)($kelas_terpilih['nama_kelas'] ?? 'Kelas')); ?>;
    const mplName = <?= json_encode($mapel_nama); ?>;
    const tpHeaders = <?= json_encode(array_map(fn($x) => (string)$x['kode_tp'], $tp_list)); ?>;

    function colLetter(idx) {
        let s = '';
        idx += 1;
        while (idx > 0) {
            const m = (idx - 1) % 26;
            s = String.fromCharCode(65 + m) + s;
            idx = Math.floor((idx - 1) / 26);
        }
        return s;
    }

    const dlBtn = document.getElementById('btnDownloadXlsx');
    if (dlBtn) {
        dlBtn.addEventListener('click', function () {
            if (typeof XLSX === 'undefined') {
                alert('Library SheetJS belum termuat. Muat ulang halaman.');
                return;
            }
            const headers = ['No', 'NIS', 'Nama Siswa'].concat(tpHeaders).concat(['SLM', 'SAS', 'Nilai Rapor', 'Deskripsi']);
            const tpStartCol = 3;
            const tpEndCol = 3 + tpHeaders.length - 1;
            const slmCol = 3 + tpHeaders.length;
            const sasCol = slmCol + 1;
            const nrCol  = slmCol + 2;

            const aoa = [headers];
            const rows = sheet.querySelectorAll('tbody tr');
            rows.forEach(function (tr, idx) {
                const nameEl = tr.querySelector('td.sticky-name div');
                const nisEl  = tr.querySelector('td.sticky-name small');
                const nama = nameEl ? nameEl.textContent.trim() : '';
                const nis  = nisEl ? nisEl.textContent.replace(/^NIS:\s*/i, '').trim() : '-';
                const row = [idx + 1, nis, nama];

                tr.querySelectorAll('.tp-input').forEach(function (inp) {
                    const v = parseFloat(inp.value);
                    row.push(!isNaN(v) ? v : '');
                });

                const slmInp = tr.querySelector('.slm-input');
                const sasInp = tr.querySelector('.sas-input');
                const descEl = tr.querySelector('textarea.erapor-desc');

                const slmV = slmInp && slmInp.value !== '' ? parseFloat(slmInp.value) : '';
                const sasV = sasInp && sasInp.value !== '' ? parseFloat(sasInp.value) : '';

                row.push(slmV);
                row.push(sasV);
                row.push(''); // Nilai Rapor (diisi formula di bawah)
                row.push(descEl ? descEl.value : '');
                aoa.push(row);
            });

            const ws = XLSX.utils.aoa_to_sheet(aoa);

            // Pasang rumus Excel otomatis per baris
            for (let r = 1; r < aoa.length; r++) {
                const excelRow = r + 1;
                const slmAddr = colLetter(slmCol) + excelRow;
                const sasAddr = colLetter(sasCol) + excelRow;
                const nrAddr  = colLetter(nrCol) + excelRow;

                if (tpHeaders.length > 0) {
                    const tpRange = colLetter(tpStartCol) + excelRow + ':' + colLetter(tpEndCol) + excelRow;
                    ws[slmAddr] = {
                        t: 'n',
                        f: 'IF(COUNT(' + tpRange + ')>0,ROUND(AVERAGE(' + tpRange + '),2),"")'
                    };
                }
                const wSum = (SLM_WEIGHT + SAS_WEIGHT) > 0 ? (SLM_WEIGHT + SAS_WEIGHT) : 100;
                ws[nrAddr] = {
                    t: 'n',
                    f: 'IF(AND(ISNUMBER(' + slmAddr + '),ISNUMBER(' + sasAddr + ')),ROUND((' + slmAddr + '*' + SLM_WEIGHT + '+' + sasAddr + '*' + SAS_WEIGHT + ')/' + wSum + ',0),IF(ISNUMBER(' + slmAddr + '),ROUND(' + slmAddr + ',0),IF(ISNUMBER(' + sasAddr + '),ROUND(' + sasAddr + ',0),"")))'
                };
            }

            // Lebar kolom otomatis agar rapi di Microsoft Excel
            const cols = [
                { wch: 5 },
                { wch: 15 },
                { wch: 30 }
            ];
            tpHeaders.forEach(function () { cols.push({ wch: 10 }); });
            cols.push({ wch: 10 }, { wch: 10 }, { wch: 13 }, { wch: 48 });
            ws['!cols'] = cols;

            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Nilai e-Rapor');
            const safeKls = klsName.replace(/[^A-Za-z0-9_-]+/g, '_');
            const safeMpl = mplName.replace(/[^A-Za-z0-9_-]+/g, '_');
            XLSX.writeFile(wb, 'Template_Nilai_' + safeKls + '_' + safeMpl + '.xlsx');
            if (window.showAppToast) {
                window.showAppToast('Template Excel (.xlsx) berhasil diunduh.', 'success');
            }
        });
    }

    const impBtn = document.getElementById('btnImportXlsx');
    const impFile = document.getElementById('excelImportFile');
    const impStatus = document.getElementById('excelImportStatus');
    const quickSaveBtn = document.getElementById('btnQuickSaveUpload');
    const nilaiForm = document.getElementById('eraporNilaiForm');
    const payloadInput = document.getElementById('sheetPayloadJson');

    function serializeSheetPayload() {
        const out = {};
        sheet.querySelectorAll('tbody tr').forEach(function (tr) {
            const sid = tr.getAttribute('data-sid');
            if (!sid) return;
            const tpMap = {};
            tr.querySelectorAll('.tp-input').forEach(function (inp) {
                const m = (inp.name || '').match(/^tp\[\d+\]\[(\d+)\]$/);
                if (m && inp.value !== '') tpMap[m[1]] = inp.value;
            });
            const slmEl = tr.querySelector('.slm-input');
            const sasEl = tr.querySelector('.sas-input');
            const nrEl  = tr.querySelector('.rapor-input');
            const dEl   = tr.querySelector('textarea.erapor-desc');
            out[sid] = {
                tp: tpMap,
                slm: slmEl ? slmEl.value : '',
                sas: sasEl ? sasEl.value : '',
                rapor: nrEl ? nrEl.value : '',
                desc: dEl ? dEl.value : ''
            };
        });
        return JSON.stringify(out);
    }

    if (nilaiForm && payloadInput) {
        nilaiForm.addEventListener('submit', function () {
            payloadInput.value = serializeSheetPayload();
        });
    }
    if (quickSaveBtn && nilaiForm) {
        quickSaveBtn.addEventListener('click', function () {
            if (payloadInput) payloadInput.value = serializeSheetPayload();
            if (typeof nilaiForm.requestSubmit === 'function') nilaiForm.requestSubmit();
            else nilaiForm.submit();
        });
    }

    function normStudentStr(v) {
        return String(v || '').toLowerCase().replace(/[^a-z0-9\s]+/g, ' ').replace(/\s+/g, ' ').trim();
    }
    function canonSubjectKey(v) {
        const s = String(v || '').toLowerCase().replace(/\s+/g, ' ').trim();
        if (!s) return '';
        if (s.indexOf('agama') !== -1 || s === 'pai' || s === 'pabp') return 'pai';
        if (s.indexOf('pancasila') !== -1 || s === 'ppkn' || s === 'pkn') return 'pp';
        if (s.indexOf('indonesia') !== -1 || s === 'bin') return 'bin';
        if (s.indexOf('matematika') !== -1 || s === 'mtk') return 'mtk';
        if (s.indexOf('ipas') !== -1 || s.indexOf('ilmu pengetahuan alam') !== -1 || s === 'ipa') return 'ipas';
        if (s.indexOf('ilmu pengetahuan sosial') !== -1 || s === 'ips') return 'ips';
        if (s.indexOf('jasmani') !== -1 || s.indexOf('pjok') !== -1 || s.indexOf('penjas') !== -1) return 'pjok';
        if (s.indexOf('seni') !== -1 || s.indexOf('sbdp') !== -1) return 'sbdp';
        if (s.indexOf('inggris') !== -1 || s === 'big' || s === 'bing') return 'big';
        if (s.indexOf('sunda') !== -1 || s.indexOf('daerah') !== -1 || s.indexOf('mulok') !== -1) return 'bsun';
        return s.replace(/[^a-z0-9]+/g, '');
    }
    function normHeaderKey(v) {
        return String(v || '').replace(/\uFEFF/g, '').trim().toLowerCase().replace(/[_\s]+/g, ' ');
    }
    function parseScoreVal(v) {
        if (v === null || v === undefined || v === '') return NaN;
        const n = parseFloat(String(v).replace(',', '.').trim());
        return isNaN(n) ? NaN : Math.max(0, Math.min(100, n));
    }

    function runExcelImport() {
        if (!impFile || !impFile.files || !impFile.files[0]) {
            if (window.showAppToast) window.showAppToast('Pilih file Excel (.xlsx / .xls) terlebih dahulu.', 'error');
            return;
        }
        if (typeof XLSX === 'undefined') {
            if (window.showAppToast) window.showAppToast('Library Excel belum termuat. Muat ulang halaman.', 'error');
            return;
        }
        const origBtnHtml = impBtn ? impBtn.innerHTML : '';
        if (impBtn) {
            impBtn.disabled = true;
            impBtn.textContent = '⏳ Membaca Excel...';
        }
        const resetImpBtn = function () {
            if (impBtn) {
                impBtn.disabled = false;
                impBtn.innerHTML = origBtnHtml;
            }
        };
        const reader = new FileReader();
        reader.onerror = function () {
            resetImpBtn();
            if (window.showAppToast) window.showAppToast('File Excel gagal dibaca oleh browser.', 'error');
        };
        reader.onload = function (ev) {
            try {
                const data = new Uint8Array(ev.target.result);
                const wb = XLSX.read(data, { type: 'array' });
                if (!wb || !wb.SheetNames || !wb.SheetNames.length) {
                    if (window.showAppToast) window.showAppToast('Workbook Excel kosong.', 'error');
                    resetImpBtn();
                    return;
                }
                let aoaRows = [];
                for (let sIdx = 0; sIdx < wb.SheetNames.length; sIdx++) {
                    const candSheet = wb.Sheets[wb.SheetNames[sIdx]];
                    if (!candSheet) continue;
                    const candRows = XLSX.utils.sheet_to_json(candSheet, { header: 1, defval: '' });
                    if (candRows && candRows.length >= 2) {
                        aoaRows = candRows;
                        break;
                    }
                }
                if (!aoaRows || aoaRows.length < 2) {
                    if (window.showAppToast) window.showAppToast('File Excel kosong atau belum berisi baris data.', 'error');
                    resetImpBtn();
                    return;
                }

                /* Deteksi baris header otomatis (tahan terhadap baris judul di atas tabel) */
                let headerIdx = 0;
                const scanLimit = Math.min(10, aoaRows.length);
                for (let rIdx = 0; rIdx < scanLimit; rIdx++) {
                    const rowArr = (aoaRows[rIdx] || []).map(normHeaderKey);
                    const hasIdent = rowArr.some(c => c === 'nis' || c === 'nisn' || c === 'id siswa' || c === 'nama siswa' || c === 'nama');
                    const hasScore = rowArr.some(c => c === 'nilai rapor' || c === 'nilai akhir' || c === 'slm' || c === 'sas' || c === 'nilai' || c === 'ppkn' || c === 'matematika' || c === 'bahasa indonesia');
                    if (hasIdent && (hasScore || rowArr.length >= 3)) {
                        headerIdx = rIdx;
                        break;
                    }
                }

                const hdrArr = (aoaRows[headerIdx] || []).map(normHeaderKey);
                const rows = [];
                for (let rIdx = headerIdx + 1; rIdx < aoaRows.length; rIdx++) {
                    const rawRow = aoaRows[rIdx] || [];
                    const hasAnyCell = rawRow.some(cell => String(cell ?? '').trim() !== '');
                    if (!hasAnyCell) continue;
                    const obj = {};
                    hdrArr.forEach(function (hKey, cIdx) {
                        if (hKey !== '') obj[hKey] = rawRow[cIdx] ?? '';
                    });
                    rows.push(obj);
                }
                if (!rows.length) {
                    if (window.showAppToast) window.showAppToast('Tidak ada baris data siswa di file Excel.', 'error');
                    resetImpBtn();
                    return;
                }

                /* Indeks siswa di DOM by ID Siswa, NIS, NISN, dan Nama */
                const bySid = {};
                const byNis = {};
                const byNisn = {};
                const byNama = {};
                sheet.querySelectorAll('tbody tr').forEach(function (tr) {
                    const sidAttr  = (tr.getAttribute('data-sid') || '').trim();
                    const nisAttr  = (tr.getAttribute('data-nis') || '').trim().toLowerCase();
                    const nisnAttr = (tr.getAttribute('data-nisn') || '').trim().toLowerCase();
                    const nameEl   = tr.querySelector('td.sticky-name div');
                    const nm       = (nameEl ? nameEl.textContent : (tr.getAttribute('data-nama') || '')).trim();
                    if (sidAttr) bySid[sidAttr] = tr;
                    if (nisAttr && nisAttr !== '-') {
                        byNis[nisAttr] = tr;
                        const nisTrim = nisAttr.replace(/^0+/, '');
                        if (nisTrim) byNis[nisTrim] = tr;
                    }
                    if (nisnAttr && nisnAttr !== '-') {
                        byNisn[nisnAttr] = tr;
                        const nisnTrim = nisnAttr.replace(/^0+/, '');
                        if (nisnTrim) byNisn[nisnTrim] = tr;
                    }
                    if (nm) {
                        byNama[nm.toLowerCase()] = tr;
                        byNama[normStudentStr(nm)] = tr;
                    }
                });

                const activeMapelLow = String(mapelName || '').trim().toLowerCase();
                const activeMapelCanon = canonSubjectKey(mapelName);
                let matched = 0;
                let filledScores = 0;
                let needsAutoDesc = false;

                rows.forEach(function (normObj) {
                    const sidV  = String(normObj['id siswa'] ?? normObj['idsiswa'] ?? '').trim();
                    const nisRaw = String(normObj['nis'] ?? normObj['no induk'] ?? normObj['nipd'] ?? '').trim().toLowerCase();
                    const nisnRaw = String(normObj['nisn'] ?? '').trim().toLowerCase();
                    const nmRaw = String(normObj['nama siswa'] ?? normObj['nama lengkap'] ?? normObj['nama'] ?? '').trim();

                    let tr = null;
                    if (sidV && bySid[sidV]) tr = bySid[sidV];
                    if (!tr && nisRaw) tr = byNis[nisRaw] || byNis[nisRaw.replace(/^0+/, '')] || null;
                    if (!tr && nisnRaw) tr = byNisn[nisnRaw] || byNisn[nisnRaw.replace(/^0+/, '')] || null;
                    if (!tr && nmRaw) tr = byNama[nmRaw.toLowerCase()] || byNama[normStudentStr(nmRaw)] || null;
                    if (!tr) return;

                    const tpInputs = tr.querySelectorAll('.tp-input');
                    let anyTpFilled = false;
                    tpInputs.forEach(function (inp, idx) {
                        const code = String(tpHeaders[idx] || '').trim().toLowerCase();
                        if (code && normObj[code] !== undefined && normObj[code] !== '') {
                            const v = parseScoreVal(normObj[code]);
                            if (!isNaN(v)) {
                                inp.value = v;
                                anyTpFilled = true;
                            }
                        }
                    });

                    const slmInp = tr.querySelector('.slm-input');
                    const slmExcel = parseScoreVal(normObj['slm'] ?? normObj['rata tp'] ?? normObj['sumatif lingkup materi'] ?? normObj['nilai tugas']);
                    if (slmInp && !anyTpFilled && !isNaN(slmExcel)) {
                        slmInp.value = slmExcel;
                    }

                    const sasInp = tr.querySelector('.sas-input');
                    const sasExcel = parseScoreVal(normObj['sas'] ?? normObj['sumatif akhir semester'] ?? normObj['nilai uas'] ?? normObj['uas']);
                    if (sasInp && !isNaN(sasExcel)) {
                        sasInp.value = sasExcel;
                    }

                    if (anyTpFilled) {
                        recalcRow(tr);
                    } else if (!isNaN(slmExcel) || !isNaN(sasExcel)) {
                        const nrInpTmp = tr.querySelector('.rapor-input');
                        if (nrInpTmp) {
                            nrInpTmp.value = calcWeightedRapor(isNaN(slmExcel) ? null : slmExcel, isNaN(sasExcel) ? null : sasExcel);
                        }
                    }

                    /* Cari nilai akhir / nilai rapor / kolom mapel langsung (termasuk format TEMPLATE_UPLOAD_NILAI) */
                    let directNr = parseScoreVal(
                        normObj['nilai rapor'] ?? normObj['nilai akhir'] ?? normObj['na'] ?? normObj['nilai']
                    );
                    if (isNaN(directNr) && normObj[activeMapelLow] !== undefined && normObj[activeMapelLow] !== '') {
                        directNr = parseScoreVal(normObj[activeMapelLow]);
                    }
                    if (isNaN(directNr) && activeMapelCanon) {
                        for (const k of Object.keys(normObj)) {
                            if (['no', 'nis', 'nisn', 'id siswa', 'nama siswa', 'nama', 'kelas', 'tahun ajaran', 'semester'].indexOf(k) !== -1) continue;
                            if (canonSubjectKey(k) === activeMapelCanon) {
                                const cand = parseScoreVal(normObj[k]);
                                if (!isNaN(cand)) { directNr = cand; break; }
                            }
                        }
                    }
                    const nrInp = tr.querySelector('.rapor-input');
                    if (nrInp && !isNaN(directNr)) {
                        nrInp.value = Math.round(directNr);
                    }
                    if (nrInp && nrInp.value !== '') {
                        filledScores++;
                    }

                    const descEl = tr.querySelector('textarea.erapor-desc');
                    if (descEl) {
                        const dVal = String(normObj['deskripsi'] ?? normObj['capaian kompetensi'] ?? normObj['keterangan'] ?? '').trim();
                        if (dVal !== '') {
                            descEl.value = dVal;
                        } else {
                            needsAutoDesc = true;
                        }
                    }
                    matched++;
                });

                if (needsAutoDesc) {
                    const bankPhrases = activeBankTpPhrases();
                    sheet.querySelectorAll('tbody tr').forEach(function (tr) {
                        const descEl = tr.querySelector('textarea.erapor-desc');
                        if (!descEl || descEl.value.trim() !== '') return;
                        const tpInputs = tr.querySelectorAll('.tp-input');
                        let items = [];
                        tpInputs.forEach(function (inp) {
                            const v = parseFloat(inp.value);
                            const d = cleanPhrase(inp.getAttribute('data-tp-desc'));
                            if (!isNaN(v) && d) items.push({ val: v, desc: d });
                        });
                        if (items.length > 0) {
                            items.sort(function (a, b) { return b.val - a.val; });
                            const hi = items[0], lo = items[items.length - 1];
                            let txt = 'Menunjukkan penguasaan yang baik dalam ' + hi.desc + '.';
                            if (items.length > 1 && lo.desc !== hi.desc && lo.val < hi.val) txt += ' Perlu bimbingan dalam ' + lo.desc + '.';
                            descEl.value = txt;
                        } else {
                            const rv = parseFloat((tr.querySelector('.rapor-input') || {}).value);
                            if (!isNaN(rv)) {
                                descEl.value = autoDescFromScoreFallback(rv, bankPhrases);
                            }
                        }
                    });
                }

                if (impStatus) {
                    if (matched > 0 && filledScores > 0) {
                        impStatus.style.display = 'block';
                        impStatus.style.color = '#10b981';
                        impStatus.textContent = '✅ ' + matched + ' siswa cocok (' + filledScores + ' nilai terisi di pratinjau). Klik "Simpan Sekarang ke Database" untuk menyimpan permanen!';
                        if (quickSaveBtn) quickSaveBtn.style.display = 'inline-flex';
                    } else if (matched > 0) {
                        impStatus.style.display = 'block';
                        impStatus.style.color = '#f59e0b';
                        impStatus.textContent = '⚠️ ' + matched + ' nama siswa cocok, tetapi kolom nilai untuk mapel "' + mapelName + '" kosong/tidak ditemukan di file Excel.';
                        if (quickSaveBtn) quickSaveBtn.style.display = 'none';
                    } else {
                        impStatus.style.display = 'block';
                        impStatus.style.color = '#f43f5e';
                        impStatus.textContent = '❌ Tidak ada siswa di kelas ini yang cocok dengan data di file Excel.';
                        if (quickSaveBtn) quickSaveBtn.style.display = 'none';
                    }
                }

                if (window.showAppToast) {
                    if (matched > 0 && filledScores > 0) {
                        window.showAppToast(filledScores + ' nilai siswa dimuat dari Excel. Klik "Simpan Sekarang ke Database" untuk menyimpan!', 'success');
                    } else if (matched > 0) {
                        window.showAppToast('Siswa cocok (' + matched + '), tetapi angka nilai untuk ' + mapelName + ' tidak terbaca di kolom Excel.', 'error');
                    } else {
                        window.showAppToast('Tidak ada siswa yang cocok! Pastikan file Excel sesuai kelas & format (NIS / NISN / Nama Siswa).', 'error');
                    }
                }
                resetImpBtn();
            } catch (err) {
                resetImpBtn();
                if (window.showAppToast) window.showAppToast('Format file Excel tidak dikenali atau rusak.', 'error');
            }
        };
        reader.readAsArrayBuffer(impFile.files[0]);
    }

    if (impBtn && impFile) {
        impBtn.addEventListener('click', runExcelImport);
        impFile.addEventListener('change', function () {
            if (impFile.files && impFile.files[0]) runExcelImport();
        });
    }

    /* ---------- Bank CP/TP Tinggal Klik: Global + Per-Siswa Modal ---------- */
    const toggleCustBtn = document.getElementById('btnToggleCustomTp');
    const cancelCustBtn = document.getElementById('btnCancelCustomTp');
    const custBox = document.getElementById('customTpBox');
    if (toggleCustBtn && custBox) {
        toggleCustBtn.addEventListener('click', function () {
            custBox.classList.toggle('open');
        });
    }
    if (cancelCustBtn && custBox) {
        cancelCustBtn.addEventListener('click', function () {
            custBox.classList.remove('open');
        });
    }

    function joinIndonesianPhrases(arr) {
        const list = arr.map(function (s) { return cleanPhrase(s); }).filter(Boolean);
        if (!list.length) return '';
        if (list.length === 1) return list[0];
        if (list.length === 2) return list[0] + ' serta ' + list[1];
        return list.slice(0, -1).join(', ') + ', serta ' + list[list.length - 1];
    }

    function buildSentenceFromContainer(containerEl) {
        if (!containerEl) return '';
        const mastered = [];
        const need = [];
        containerEl.querySelectorAll('.btp-mastered:checked').forEach(function (chk) {
            const t = chk.getAttribute('data-tp-text') || '';
            if (t) mastered.push(t);
        });
        containerEl.querySelectorAll('.btp-need:checked').forEach(function (chk) {
            const t = chk.getAttribute('data-tp-text') || '';
            if (t) need.push(t);
        });
        const parts = [];
        const mTxt = joinIndonesianPhrases(mastered);
        const nTxt = joinIndonesianPhrases(need);
        if (mTxt) parts.push('Menunjukkan penguasaan yang baik dalam ' + mTxt + '.');
        if (nTxt) parts.push('Perlu bimbingan dalam ' + nTxt + '.');
        return parts.join(' ');
    }

    function syncCheckVisuals(containerEl) {
        if (!containerEl) return;
        containerEl.querySelectorAll('.btp-chk-lbl').forEach(function (lbl) {
            const inp = lbl.querySelector('input[type="checkbox"]');
            lbl.classList.toggle('checked', Boolean(inp && inp.checked));
        });
    }

    function wireMutualExclusion(containerEl, previewEl, defaultPlaceholder) {
        if (!containerEl) return;
        containerEl.addEventListener('change', function (e) {
            const chk = e.target;
            if (!chk.classList.contains('btp-chk')) return;
            const idx = chk.getAttribute('data-idx');
            if (chk.checked && idx !== null) {
                const otherSel = chk.classList.contains('btp-mastered')
                    ? '.btp-need[data-idx="' + idx + '"]'
                    : '.btp-mastered[data-idx="' + idx + '"]';
                const other = containerEl.querySelector(otherSel);
                if (other) other.checked = false;
            }
            syncCheckVisuals(containerEl);
            if (previewEl) {
                const sentence = buildSentenceFromContainer(containerEl);
                previewEl.textContent = sentence || defaultPlaceholder;
            }
        });
    }

    const globalChecklist = document.getElementById('bankTpChecklist');
    const globalPreview = document.getElementById('btpGlobalPreview');
    const globalDefMsg = 'Centang "Sudah Dikuasai" dan/atau "Perlu Bimbingan" pada daftar TP di atas — kalimat deskripsi rapor otomatis terangkai di sini, atau klik tombol "🎯 Pilih TP Siswa" pada masing-masing baris siswa.';
    wireMutualExclusion(globalChecklist, globalPreview, globalDefMsg);

    let activeArtsBranch = (typeof BANK_TP_ARTS !== 'undefined' && BANK_TP_ARTS.enabled) ? BANK_TP_ARTS.active : '';
    const artsStorageKey = (typeof BANK_TP_ARTS !== 'undefined') ? ('sicibu_arts_branch_k' + BANK_TP_ARTS.tingkat) : '';

    function applyArtsFilterToPage(branch, resetHiddenChecks) {
        if (typeof BANK_TP_ARTS === 'undefined' || !BANK_TP_ARTS.enabled) return;
        if (BANK_TP_ARTS.branches.indexOf(branch) === -1) return;
        activeArtsBranch = branch;

        document.querySelectorAll('#btpArtsFilterBar [data-arts-opt]').forEach(function (btn) {
            btn.classList.toggle('active', btn.getAttribute('data-arts-opt') === branch);
        });

        let visibleCount = 0;
        if (globalChecklist) {
            globalChecklist.querySelectorAll('.btp-item').forEach(function (itemEl) {
                const br = itemEl.getAttribute('data-arts-branch') || '';
                const show = (br === '' || br === branch);
                itemEl.style.display = show ? '' : 'none';
                if (show) {
                    visibleCount++;
                } else if (resetHiddenChecks) {
                    itemEl.querySelectorAll('.btp-chk').forEach(function (c) { c.checked = false; });
                }
            });
            syncCheckVisuals(globalChecklist);
        }

        document.querySelectorAll('.btp-cp-row[data-arts-branch]').forEach(function (rowEl) {
            const br = rowEl.getAttribute('data-arts-branch') || '';
            rowEl.style.display = (br === '' || br === branch) ? '' : 'none';
        });

        const countPill = document.getElementById('btpCountPill');
        if (countPill) {
            countPill.textContent = visibleCount + ' Butir TP · ' + branch;
        }
        const custElInp = document.getElementById('custElemenInput');
        if (custElInp && (!custElInp.value.trim() || BANK_TP_ARTS.branches.indexOf(custElInp.value.trim()) !== -1)) {
            custElInp.value = branch;
        }
        if (globalPreview) {
            globalPreview.textContent = buildSentenceFromContainer(globalChecklist) || globalDefMsg;
        }

        try {
            if (artsStorageKey) localStorage.setItem(artsStorageKey, branch);
            const cur = new URL(window.location.href);
            cur.searchParams.set('cabang_seni', branch);
            window.history.replaceState({}, '', cur.pathname + cur.search);
        } catch (e) {}
    }

    const artsBarEl = document.getElementById('btpArtsFilterBar');
    if (artsBarEl) {
        artsBarEl.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-arts-opt]');
            if (btn) applyArtsFilterToPage(btn.getAttribute('data-arts-opt'), true);
        });
        if (typeof BANK_TP_ARTS !== 'undefined' && BANK_TP_ARTS.enabled && !BANK_TP_ARTS.explicit && artsStorageKey) {
            try {
                const savedBr = localStorage.getItem(artsStorageKey);
                if (savedBr && BANK_TP_ARTS.branches.indexOf(savedBr) !== -1 && savedBr !== activeArtsBranch) {
                    applyArtsFilterToPage(savedBr, false);
                }
            } catch (e) {}
        }
    }

    function applyGlobalBankSentence(onlyEmpty) {
        const sentence = buildSentenceFromContainer(globalChecklist);
        if (!sentence) {
            if (window.showAppToast) window.showAppToast('Centang minimal satu TP (Sudah Dikuasai atau Perlu Bimbingan) terlebih dahulu.', 'error');
            return;
        }
        let cnt = 0;
        sheet.querySelectorAll('textarea.erapor-desc').forEach(function (ta) {
            if (!onlyEmpty || ta.value.trim() === '') {
                ta.value = sentence;
                cnt++;
            }
        });
        if (window.showAppToast) {
            window.showAppToast('Deskripsi dari Bank TP dipasang ke ' + cnt + ' siswa.', 'success');
        }
    }

    document.getElementById('btnApplyBankAll')?.addEventListener('click', function () { applyGlobalBankSentence(false); });
    document.getElementById('btnApplyBankEmpty')?.addEventListener('click', function () { applyGlobalBankSentence(true); });
    document.getElementById('btnClearBankChk')?.addEventListener('click', function () {
        if (!globalChecklist) return;
        globalChecklist.querySelectorAll('.btp-chk').forEach(function (c) { c.checked = false; });
        syncCheckVisuals(globalChecklist);
        if (globalPreview) globalPreview.textContent = globalDefMsg;
    });

    /* Per-row Clear button & Per-Student Modal */
    const modal = document.getElementById('modalBankTpSiswa');
    const modalList = document.getElementById('modalBtpList');
    const modalArtsBar = document.getElementById('modalBtpArtsBar');
    const modalPreview = document.getElementById('modalBtpPreview');
    const modalNameEl = document.getElementById('modalBtpStudentName');
    let activeSid = null;

    function escHtml(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function renderStudentModalItems(sid) {
        const ta = document.getElementById('desc_siswa_' + sid);
        const curText = ta ? ta.value.toLowerCase() : '';
        const useArts = (typeof BANK_TP_ARTS !== 'undefined' && BANK_TP_ARTS.enabled && activeArtsBranch);

        if (modalArtsBar) {
            if (useArts) {
                const icons = { 'Seni Rupa': '🎨', 'Seni Musik': '🎵', 'Seni Tari': '💃', 'Seni Teater': '🎭' };
                let barHtml = '<span class="btp-arts-lbl">🎨 Cabang Seni:</span><div class="btp-arts-pills">';
                BANK_TP_ARTS.branches.forEach(function (br) {
                    barHtml += '<button type="button" class="btp-arts-btn' + (activeArtsBranch === br ? ' active' : '') + '" data-modal-arts="' + escHtml(br) + '">' + (icons[br] || '✨') + ' ' + escHtml(br) + '</button>';
                });
                barHtml += '</div>';
                modalArtsBar.innerHTML = barHtml;
                modalArtsBar.style.display = 'flex';
            } else {
                modalArtsBar.innerHTML = '';
                modalArtsBar.style.display = 'none';
            }
        }

        let html = '';
        BANK_TP_ITEMS.forEach(function (item, idx) {
            if (useArts && item.branch && item.branch !== activeArtsBranch) return;
            const tpLow = cleanPhrase(item.tp).toLowerCase();
            let isMast = false, isNeed = false;
            if (curText && tpLow && curText.indexOf(tpLow) !== -1) {
                const needPosB = curText.indexOf('perlu bimbingan');
                const needPosP = curText.indexOf('perlu pendampingan');
                const needPosQ = curText.indexOf('perlu penguatan');
                const cands = [needPosB, needPosP, needPosQ].filter(function (p) { return p !== -1; });
                const needPos = cands.length ? Math.min.apply(null, cands) : -1;
                const hitPos = curText.indexOf(tpLow);
                if (needPos !== -1 && hitPos > needPos) isNeed = true;
                else isMast = true;
            }
            html += '<div class="btp-item">'
                + '<div class="btp-item-info">'
                + '<div class="btp-item-meta"><span class="btp-code">' + escHtml(item.kode) + '</span>'
                + (item.elemen ? '<span class="btp-elem">' + escHtml(item.elemen) + '</span>' : '')
                + (item.acuan ? '<span class="btp-acuan">' + escHtml(item.acuan) + '</span>' : '')
                + '</div><div class="btp-txt">' + escHtml(item.tp) + '</div></div>'
                + '<div class="btp-checks">'
                + '<label class="btp-chk-lbl mastered' + (isMast ? ' checked' : '') + '"><input type="checkbox" class="btp-chk btp-mastered" data-idx="' + idx + '" data-tp-text="' + escHtml(item.tp) + '"' + (isMast ? ' checked' : '') + '><span>✓ Sudah Dikuasai</span></label>'
                + '<label class="btp-chk-lbl need' + (isNeed ? ' checked' : '') + '"><input type="checkbox" class="btp-chk btp-need" data-idx="' + idx + '" data-tp-text="' + escHtml(item.tp) + '"' + (isNeed ? ' checked' : '') + '><span>! Perlu Bimbingan</span></label>'
                + '</div></div>';
        });
        modalList.innerHTML = html;
        syncCheckVisuals(modalList);
        if (modalPreview) modalPreview.textContent = buildSentenceFromContainer(modalList) || 'Centang TP yang dikuasai dan/atau perlu bimbingan di atas.';
    }

    if (modalArtsBar) {
        modalArtsBar.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-modal-arts]');
            if (!btn || !activeSid) return;
            applyArtsFilterToPage(btn.getAttribute('data-modal-arts'), true);
            renderStudentModalItems(activeSid);
        });
    }

    function openStudentTpModal(sid, nama) {
        if (!modal || !modalList || typeof BANK_TP_ITEMS === 'undefined' || !BANK_TP_ITEMS.length) return;
        activeSid = sid;
        if (modalNameEl) modalNameEl.textContent = 'Siswa: ' + nama;
        renderStudentModalItems(sid);
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
    }

    wireMutualExclusion(modalList, modalPreview, 'Centang TP yang dikuasai dan/atau perlu bimbingan di atas.');

    sheet.addEventListener('click', function (e) {
        const pick = e.target.closest('.btp-row-pick-btn');
        if (pick) {
            openStudentTpModal(pick.getAttribute('data-sid'), pick.getAttribute('data-nama') || '');
            return;
        }
        const clr = e.target.closest('.btp-row-clear-btn');
        if (clr) {
            const ta = document.getElementById('desc_siswa_' + clr.getAttribute('data-sid'));
            if (ta) ta.value = '';
        }
    });

    function closeStudentModal() {
        if (!modal) return;
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
        activeSid = null;
    }

    document.getElementById('btnCloseModalBtp')?.addEventListener('click', closeStudentModal);
    modal?.addEventListener('click', function (e) { if (e.target === modal) closeStudentModal(); });
    document.getElementById('btnClearModalBtp')?.addEventListener('click', function () {
        if (!modalList) return;
        modalList.querySelectorAll('.btp-chk').forEach(function (c) { c.checked = false; });
        syncCheckVisuals(modalList);
        if (modalPreview) modalPreview.textContent = 'Centang TP yang dikuasai dan/atau perlu bimbingan di atas.';
    });
    document.getElementById('btnApplyModalBtp')?.addEventListener('click', function () {
        if (!activeSid) return;
        const sentence = buildSentenceFromContainer(modalList);
        if (!sentence) {
            if (window.showAppToast) window.showAppToast('Pilih minimal satu TP terlebih dahulu.', 'error');
            return;
        }
        const ta = document.getElementById('desc_siswa_' + activeSid);
        if (ta) ta.value = sentence;
        closeStudentModal();
        if (window.showAppToast) window.showAppToast('Deskripsi siswa diperbarui dari Bank TP. Jangan lupa klik Simpan!', 'success');
    });

    /* ---------- Modal Hapus Nilai ---------- */
    const hapusModal = document.getElementById('modalHapusNilai');
    const hapusForm = document.getElementById('formHapusNilai');
    const hapusOpenBtn = document.getElementById('btnOpenHapusNilai');
    const hapusStuBox = document.getElementById('hnStudentBox');
    const hapusStuList = document.getElementById('hnStudentList');
    const hapusFilterInp = document.getElementById('hnFilterStu');
    const hapusConfirmBtn = document.getElementById('btnConfirmHapusNilai');
    const totalSiswaSheet = sheet.querySelectorAll('tbody tr').length;

    function currentHapusMode() {
        const chk = hapusForm ? hapusForm.querySelector('input[name="hapus_mode"]:checked') : null;
        return chk ? chk.value : 'all';
    }

    function updateHapusConfirmBtn() {
        if (!hapusConfirmBtn) return;
        const mode = currentHapusMode();
        if (hapusForm) {
            hapusForm.querySelectorAll('.hn-mode-card').forEach(function (card) {
                card.classList.toggle('active', card.getAttribute('data-hn-card') === mode);
            });
        }
        if (hapusStuBox) {
            hapusStuBox.classList.toggle('open', mode === 'selected');
        }
        if (mode === 'all') {
            hapusConfirmBtn.textContent = '🗑️ Ya, Hapus Semua Nilai (' + totalSiswaSheet + ' Siswa)';
        } else {
            const cnt = hapusStuList ? hapusStuList.querySelectorAll('input[name="hapus_sids[]"]:checked').length : 0;
            hapusConfirmBtn.textContent = '🗑️ Ya, Hapus Nilai (' + cnt + ' Siswa Terpilih)';
        }
    }

    function populateHapusStudentList() {
        if (!hapusStuList) return;
        let html = '';
        sheet.querySelectorAll('tbody tr').forEach(function (tr) {
            const sid = tr.getAttribute('data-sid') || '';
            const nama = tr.getAttribute('data-nama') || '';
            const nis = tr.getAttribute('data-nis') || '-';
            const nrVal = ((tr.querySelector('.rapor-input') || {}).value || '').trim();
            const slmVal = ((tr.querySelector('.slm-input') || {}).value || '').trim();
            const sasVal = ((tr.querySelector('.sas-input') || {}).value || '').trim();
            const descVal = ((tr.querySelector('textarea.erapor-desc') || {}).value || '').trim();
            let anyTp = false;
            tr.querySelectorAll('.tp-input').forEach(function (inp) {
                if ((inp.value || '').trim() !== '') anyTp = true;
            });
            const hasData = Boolean(nrVal || slmVal || sasVal || descVal || anyTp);
            const badgeText = nrVal ? ('Rapor: ' + nrVal) : (hasData ? 'Terisi sebagian' : 'Kosong');
            html += '<label class="hn-stu-row" data-hn-search="' + escHtml((nama + ' ' + nis).toLowerCase()) + '" data-hn-filled="' + (hasData ? '1' : '0') + '">'
                + '<span style="display:flex;align-items:center;gap:8px;min-width:0">'
                + '<input type="checkbox" name="hapus_sids[]" value="' + escHtml(sid) + '" style="width:16px;height:16px;accent-color:#ef4444">'
                + '<span style="overflow:hidden;text-overflow:ellipsis">'
                + '<strong>' + escHtml(nama) + '</strong>'
                + ' <small style="opacity:0.7">(' + escHtml(nis || '-') + ')</small>'
                + '</span></span>'
                + '<span class="hn-stu-badge' + (hasData ? '' : ' empty') + '">' + escHtml(badgeText) + '</span>'
                + '</label>';
        });
        hapusStuList.innerHTML = html;
        if (hapusFilterInp) hapusFilterInp.value = '';
    }

    function openHapusModal() {
        if (!hapusModal || !hapusForm) return;
        const allRadio = hapusForm.querySelector('input[name="hapus_mode"][value="all"]');
        if (allRadio) allRadio.checked = true;
        populateHapusStudentList();
        updateHapusConfirmBtn();
        hapusModal.classList.add('open');
        hapusModal.setAttribute('aria-hidden', 'false');
    }

    function closeHapusModal() {
        if (!hapusModal) return;
        hapusModal.classList.remove('open');
        hapusModal.setAttribute('aria-hidden', 'true');
    }

    if (hapusOpenBtn) hapusOpenBtn.addEventListener('click', openHapusModal);
    document.getElementById('btnCloseModalHapus')?.addEventListener('click', closeHapusModal);
    document.getElementById('btnCancelModalHapus')?.addEventListener('click', closeHapusModal);
    hapusModal?.addEventListener('click', function (e) { if (e.target === hapusModal) closeHapusModal(); });

    if (hapusForm) {
        hapusForm.addEventListener('change', function (e) {
            if (e.target && (e.target.name === 'hapus_mode' || e.target.name === 'hapus_sids[]')) {
                updateHapusConfirmBtn();
            }
        });
        hapusForm.addEventListener('submit', function (e) {
            if (currentHapusMode() === 'selected') {
                const cnt = hapusStuList ? hapusStuList.querySelectorAll('input[name="hapus_sids[]"]:checked').length : 0;
                if (cnt === 0) {
                    e.preventDefault();
                    if (window.showAppToast) window.showAppToast('Pilih minimal satu siswa yang nilainya akan dihapus.', 'error');
                }
            }
        });
    }

    if (hapusFilterInp && hapusStuList) {
        hapusFilterInp.addEventListener('input', function () {
            const q = (hapusFilterInp.value || '').trim().toLowerCase();
            hapusStuList.querySelectorAll('.hn-stu-row').forEach(function (rowEl) {
                const hay = rowEl.getAttribute('data-hn-search') || '';
                rowEl.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    document.getElementById('btnHnPickFilled')?.addEventListener('click', function () {
        if (!hapusStuList) return;
        hapusStuList.querySelectorAll('.hn-stu-row').forEach(function (rowEl) {
            const cb = rowEl.querySelector('input[type="checkbox"]');
            if (cb) cb.checked = (rowEl.getAttribute('data-hn-filled') === '1');
        });
        updateHapusConfirmBtn();
    });
    document.getElementById('btnHnPickAll')?.addEventListener('click', function () {
        if (!hapusStuList) return;
        hapusStuList.querySelectorAll('input[type="checkbox"]').forEach(function (cb) { cb.checked = true; });
        updateHapusConfirmBtn();
    });
    document.getElementById('btnHnPickNone')?.addEventListener('click', function () {
        if (!hapusStuList) return;
        hapusStuList.querySelectorAll('input[type="checkbox"]').forEach(function (cb) { cb.checked = false; });
        updateHapusConfirmBtn();
    });
})();
</script>
<script src="/absensi_sd/assets/js/xlsx.full.min.js"></script>
</body>
</html>
