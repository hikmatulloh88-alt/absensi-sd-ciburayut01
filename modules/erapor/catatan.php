<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/guru_access.php";
require_once __DIR__ . "/_bootstrap.php";
if (isset($koneksi) && $koneksi instanceof mysqli && function_exists('erapor_wajib_wali_atau_admin')) erapor_wajib_wali_atau_admin($koneksi);

$menu_aktif = 'erapor_catatan';
$page_title = 'Catatan Wali & Sinkron Absensi - ' . (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school') ? (app_current_school($koneksi)['nama_sekolah'] ?? 'SDN Ciburayut 01') : 'SDN Ciburayut 01');
$school_id = current_school_id();

/* Tahun ajaran */
$tahun_list = [];
try {
    $qt = @mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC");
    if ($qt) while ($r = mysqli_fetch_assoc($qt)) $tahun_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/catatan ta] ' . $e->getMessage());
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

/* Kelas */
$kelas_list = [];
try {
    $qk = @mysqli_query($koneksi, "SELECT id_kelas, nama_kelas, tingkat FROM kelas WHERE status='Aktif' AND (school_id = $school_id OR school_id IS NULL OR school_id = 0)" . guru_scope_sql($koneksi, 'kelas', 'id_kelas') . " ORDER BY tingkat ASC, nama_kelas ASC");
    if ($qk) while ($r = mysqli_fetch_assoc($qk)) $kelas_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/catatan kelas] ' . $e->getMessage());
}

$id_kelas = (int)($_REQUEST['id_kelas'] ?? 0);
if ($id_kelas <= 0 && $kelas_list) $id_kelas = (int)$kelas_list[0]['id_kelas'];
if ($id_kelas > 0) guru_wajib_kelas($koneksi, $id_kelas);

$kelas_terpilih = null;
foreach ($kelas_list as $k) {
    if ((int)$k['id_kelas'] === $id_kelas) { $kelas_terpilih = $k; break; }
}
$ta_str_snap = (string)($periode['tahun_ajaran'] ?? '');
$sem_num_snap = ($periode && stripos((string)$periode['semester'], 'genap') !== false) ? 2 : 1;
$tingkat_snap = (int)($kelas_terpilih['tingkat'] ?? 1);
if ($tingkat_snap < 1 || $tingkat_snap > 6) $tingkat_snap = 1;
$pmeta_cat = erapor_periode_meta($koneksi, $id_tahun);
$ta_ids_cat = implode(',', array_map('intval', $pmeta_cat['matching_ids'] ?: [$id_tahun]));
$sch_s_cond = erapor_school_where('', $school_id);

/* Daftar Ekstrakurikuler aktif sekolah untuk input langsung Admin/Wali di Catatan Rapor */
$master_ekskul_list = [];
try {
    $qmk = @mysqli_query(
        $koneksi,
        "SELECT id_ekskul, nama_ekskul
         FROM ekstrakurikuler
         WHERE status='Aktif' AND $sch_s_cond
         ORDER BY FIELD(LOWER(TRIM(nama_ekskul)),'pramuka','silat','drumband','kaligrafi')=0,
                  FIELD(LOWER(TRIM(nama_ekskul)),'pramuka','silat','drumband','kaligrafi'),
                  nama_ekskul ASC"
    );
    if ($qmk) while ($r = mysqli_fetch_assoc($qmk)) {
        if (function_exists('erapor_normalize_eskul_name')) {
            $r['nama_ekskul'] = erapor_normalize_eskul_name((string)($r['nama_ekskul'] ?? ''));
        }
        $master_ekskul_list[] = $r;
    }
} catch (Throwable $ignored) {}

if (!function_exists('cat_eskul_default_desc')) {
    function cat_eskul_default_desc(string $predikat, string $namaEskul, ?string $tglLahir = null, int $tingkatKelas = 0, ?string $refDate = null): string
    {
        return erapor_eskul_default_desc($predikat, $namaEskul, $tglLahir, $tingkatKelas, $refDate);
    }
}

$pram_setting = ($id_tahun > 0) ? erapor_get_setting($koneksi, $id_tahun) : [];
$pram_ref_date = trim((string)($pram_setting['tanggal_rapor'] ?? '')) ?: date('Y-m-d');

/* Siswa */
$siswa_list = [];
$siswa_by_id = [];
if ($id_kelas > 0) {
    try {
        $qs = @mysqli_query($koneksi, "SELECT id_siswa, nis, nisn, nama_siswa, tanggal_lahir FROM siswa WHERE status_siswa='Aktif' AND $sch_s_cond AND id_kelas = $id_kelas ORDER BY nama_siswa ASC");
        if ($qs) while ($r = mysqli_fetch_assoc($qs)) {
            $siswa_list[] = $r;
            $siswa_by_id[(int)$r['id_siswa']] = $r;
        }
    } catch (Throwable $e) {
        error_log('[erapor/catatan siswa] ' . $e->getMessage());
    }
}

$pesan = '';
$tipe = '';
$force_sync = isset($_GET['sync_absensi']) && $_GET['sync_absensi'] === '1';

if ($force_sync) {
    if ($siswa_list && $id_tahun > 0) {
        try {
            $ids_sync = implode(',', array_map(fn($x) => (int)$x['id_siswa'], $siswa_list));
            @mysqli_query(
                $koneksi,
                "UPDATE erapor_catatan SET absen_manual = 0, sakit = NULL, izin = NULL, alpa = NULL
                 WHERE $sch_s_cond AND id_tahun_ajaran IN ($ta_ids_cat) AND id_siswa IN ($ids_sync)"
            );
        } catch (Throwable $ignored) {}
    }
    $pesan = 'Mode Auto Harian diaktifkan & angka ketidakhadiran disinkronkan ulang dari absensi harian siswa (absensi_siswa).';
    $tipe = 'success';
}

/* Sinkron Nilai Eskul dari anggota aktif (memastikan Pramuka & anggota ekskul_anggota tampil) */
if (isset($_GET['sync_eskul']) && $_GET['sync_eskul'] === '1' && $siswa_list && $id_tahun > 0) {
    try {
        mysqli_begin_transaction($koneksi);
        $pramuka_id = null;
        $qp = @mysqli_query($koneksi, "SELECT id_ekskul FROM ekstrakurikuler WHERE $sch_s_cond AND LOWER(TRIM(nama_ekskul)) LIKE '%pramuka%' AND status='Aktif' LIMIT 1");
        if ($qp && ($rp = mysqli_fetch_assoc($qp))) $pramuka_id = (int)$rp['id_ekskul'];

        $ids = implode(',', array_map(fn($x) => (int)$x['id_siswa'], $siswa_list));
        $synced_cnt = 0;

        $st_chk_pram = mysqli_prepare($koneksi, "SELECT id_erapor_ekskul, predikat, keterangan FROM erapor_ekskul WHERE $sch_s_cond AND id_siswa=? AND id_tahun_ajaran IN ($ta_ids_cat) AND LOWER(nama_ekskul) LIKE '%pramuka%' ORDER BY (school_id = $school_id) DESC, (id_tahun_ajaran = $id_tahun) DESC, id_erapor_ekskul DESC LIMIT 1");
        $st_ins_pram = mysqli_prepare($koneksi, "INSERT INTO erapor_ekskul (school_id, id_siswa, id_tahun_ajaran, id_kelas, tahun_ajaran, tingkat_kelas, semester, id_ekskul, nama_ekskul, predikat, keterangan) VALUES ($school_id, ?, ?, ?, ?, ?, ?, NULLIF(?,0), 'Pramuka', 'Baik', ?)");
        $st_upd_pram = mysqli_prepare($koneksi, "UPDATE erapor_ekskul SET keterangan = ? WHERE id_erapor_ekskul = ?");
        $pramIdBind = (int)($pramuka_id ?? 0);
        foreach ($siswa_list as $sw) {
            $sid = (int)$sw['id_siswa'];
            $rp_existing = null;
            if ($st_chk_pram) {
                mysqli_stmt_bind_param($st_chk_pram, 'i', $sid);
                mysqli_stmt_execute($st_chk_pram);
                $rp_chk = mysqli_stmt_get_result($st_chk_pram);
                if ($rp_chk && ($row_p = mysqli_fetch_assoc($rp_chk))) {
                    $rp_existing = $row_p;
                }
            }
            if (!$rp_existing && $st_ins_pram) {
                $pramKetSync = cat_eskul_default_desc('Baik', 'Pramuka', $sw['tanggal_lahir'] ?? null, $tingkat_snap, $pram_ref_date);
                mysqli_stmt_bind_param($st_ins_pram, 'iiisiiis', $sid, $id_tahun, $id_kelas, $ta_str_snap, $tingkat_snap, $sem_num_snap, $pramIdBind, $pramKetSync);
                if (mysqli_stmt_execute($st_ins_pram)) $synced_cnt++;
            } elseif ($rp_existing && $st_upd_pram && function_exists('erapor_resolve_eskul_desc')) {
                $curEidRow = (int)($rp_existing['id_erapor_ekskul'] ?? 0);
                $curPred   = in_array(($rp_existing['predikat'] ?? ''), ['Sangat Baik', 'Baik', 'Cukup'], true) ? (string)$rp_existing['predikat'] : 'Baik';
                $curKet    = trim((string)($rp_existing['keterangan'] ?? ''));
                $resKet    = erapor_resolve_eskul_desc($curKet, $curPred, 'Pramuka', $sw['tanggal_lahir'] ?? null, $tingkat_snap, $pram_ref_date);
                if ($curEidRow > 0 && $resKet !== '' && $resKet !== $curKet) {
                    mysqli_stmt_bind_param($st_upd_pram, 'si', $resKet, $curEidRow);
                    if (mysqli_stmt_execute($st_upd_pram)) $synced_cnt++;
                }
            }
        }
        if ($st_chk_pram) mysqli_stmt_close($st_chk_pram);
        if ($st_ins_pram) mysqli_stmt_close($st_ins_pram);
        if ($st_upd_pram) mysqli_stmt_close($st_upd_pram);

        $st_chk_eks = mysqli_prepare($koneksi, "SELECT 1 FROM erapor_ekskul WHERE $sch_s_cond AND id_siswa=? AND id_tahun_ajaran IN ($ta_ids_cat) AND (id_ekskul=? OR LOWER(TRIM(nama_ekskul)) = LOWER(TRIM(?))) LIMIT 1");
        $st_ins_eks = mysqli_prepare($koneksi, "INSERT INTO erapor_ekskul (school_id, id_siswa, id_tahun_ajaran, id_kelas, tahun_ajaran, tingkat_kelas, semester, id_ekskul, nama_ekskul, predikat, keterangan) VALUES ($school_id, ?, ?, ?, ?, ?, ?, NULLIF(?,0), ?, 'Baik', ?)");
        $qang = @mysqli_query(
            $koneksi,
            "SELECT ea.id_siswa, ea.id_ekskul, e.nama_ekskul
             FROM ekskul_anggota ea
             INNER JOIN ekstrakurikuler e ON e.id_ekskul = ea.id_ekskul
             WHERE ea.id_tahun_ajaran IN ($ta_ids_cat) AND " . erapor_school_where('ea', $school_id) . " AND " . erapor_school_where('e', $school_id) . " AND ea.status = 'Aktif' AND ea.id_siswa IN ($ids)"
        );
        if ($qang) {
            while ($ag = mysqli_fetch_assoc($qang)) {
                $sid = (int)$ag['id_siswa'];
                $eid = (int)$ag['id_ekskul'];
                $enm = function_exists('erapor_normalize_eskul_name')
                    ? erapor_normalize_eskul_name((string)($ag['nama_ekskul'] ?? ''))
                    : trim((string)$ag['nama_ekskul']);
                $enm = mb_substr($enm, 0, 100);
                $has_e = false;
                if ($st_chk_eks) {
                    mysqli_stmt_bind_param($st_chk_eks, 'iis', $sid, $eid, $enm);
                    mysqli_stmt_execute($st_chk_eks);
                    $re_chk = mysqli_stmt_get_result($st_chk_eks);
                    $has_e = ($re_chk && mysqli_num_rows($re_chk) > 0);
                }
                if (!$has_e && $st_ins_eks && $enm !== '') {
                    $eksKetSync = cat_eskul_default_desc('Baik', $enm, $siswa_by_id[$sid]['tanggal_lahir'] ?? null, $tingkat_snap, $pram_ref_date);
                    mysqli_stmt_bind_param($st_ins_eks, 'iiisiiiss', $sid, $id_tahun, $id_kelas, $ta_str_snap, $tingkat_snap, $sem_num_snap, $eid, $enm, $eksKetSync);
                    if (mysqli_stmt_execute($st_ins_eks)) $synced_cnt++;
                }
            }
        }
        if ($st_chk_eks) mysqli_stmt_close($st_chk_eks);
        if ($st_ins_eks) mysqli_stmt_close($st_ins_eks);

        mysqli_commit($koneksi);
        $pesan = 'Nilai Ekstrakurikuler berhasil disinkronkan dari data Guru Eskul (' . $synced_cnt . ' entri ditambahkan/diperbarui).';
        $tipe = 'success';
    } catch (Throwable $e) {
        @mysqli_rollback($koneksi);
        error_log('[erapor/catatan sync_eskul] ' . $e->getMessage());
        $pesan = 'Gagal menyinkronkan nilai eskul. Silakan coba lagi.';
        $tipe = 'error';
    }
}

/* Simpan Prestasi, Absensi (Auto/Manual), & Catatan Wali Kelas */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan_catatan') {
    if ($id_tahun <= 0 || $id_kelas <= 0) {
        $pesan = 'Pilih Tahun Ajaran dan Kelas terlebih dahulu.';
        $tipe = 'error';
    } else {
        $cat_arr   = $_POST['catatan_wali'] ?? [];
        $p1_arr    = $_POST['prestasi_1'] ?? [];
        $p1k_arr   = $_POST['prestasi_1_ket'] ?? [];
        $p2_arr    = $_POST['prestasi_2'] ?? [];
        $p2k_arr   = $_POST['prestasi_2_ket'] ?? [];
        $kep_arr   = $_POST['keputusan_naik'] ?? [];
        $sakit_arr = $_POST['sakit'] ?? [];
        $izin_arr  = $_POST['izin'] ?? [];
        $alpa_arr  = $_POST['alpa'] ?? [];
        $man_arr   = $_POST['absen_manual'] ?? [];

        /* Ambil absensi_siswa live sebagai pembanding agar tidak mengunci angka 0 secara tidak sengaja */
        $live_abs_post = [];
        if ($siswa_list) {
            $ids_p = implode(',', array_map(fn($x) => (int)$x['id_siswa'], $siswa_list));
            try {
                $qap = @mysqli_query(
                    $koneksi,
                    "SELECT id_siswa, LOWER(status) AS st, COUNT(*) AS jml
                     FROM absensi_siswa
                     WHERE $sch_s_cond AND id_tahun_ajaran IN ($ta_ids_cat) AND id_siswa IN ($ids_p)
                     GROUP BY id_siswa, LOWER(status)"
                );
                if ($qap) while ($rp = mysqli_fetch_assoc($qap)) {
                    $sp = (int)$rp['id_siswa'];
                    $st = trim((string)$rp['st']);
                    if (!isset($live_abs_post[$sp])) $live_abs_post[$sp] = ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
                    if ($st === 'sakit') $live_abs_post[$sp]['sakit'] += (int)$rp['jml'];
                    elseif ($st === 'izin') $live_abs_post[$sp]['izin'] += (int)$rp['jml'];
                    elseif ($st === 'alpa' || $st === 'alpha') $live_abs_post[$sp]['alpa'] += (int)$rp['jml'];
                }
            } catch (Throwable $ignored) {}
        }

        $st_cat = null;
        $st_esk_del = null;
        $st_esk_ins = null;
        $st_ang_ins = null;
        $st_ang_del = null;
        try {
            mysqli_begin_transaction($koneksi);
            $st_cat = mysqli_prepare(
                $koneksi,
                "INSERT INTO erapor_catatan (school_id, id_siswa, id_kelas, id_tahun_ajaran, tahun_ajaran, tingkat_kelas, semester, catatan_wali, prestasi_1, prestasi_1_ket, prestasi_2, prestasi_2_ket, keputusan_naik, sakit, izin, alpa, absen_manual)
                 VALUES ($school_id, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   school_id = VALUES(school_id),
                   id_kelas = VALUES(id_kelas),
                   tahun_ajaran = VALUES(tahun_ajaran),
                   tingkat_kelas = VALUES(tingkat_kelas),
                   semester = VALUES(semester),
                   catatan_wali = VALUES(catatan_wali),
                   prestasi_1 = VALUES(prestasi_1),
                   prestasi_1_ket = VALUES(prestasi_1_ket),
                   prestasi_2 = VALUES(prestasi_2),
                   prestasi_2_ket = VALUES(prestasi_2_ket),
                   keputusan_naik = VALUES(keputusan_naik),
                   sakit = VALUES(sakit),
                   izin = VALUES(izin),
                   alpa = VALUES(alpa),
                   absen_manual = VALUES(absen_manual)"
            );

            $esk_payload_raw = trim((string)($_POST['catatan_esk_payload'] ?? ''));
            $esk_payload = $esk_payload_raw !== '' ? json_decode($esk_payload_raw, true) : null;
            if (is_array($esk_payload) && $esk_payload) {
                $eskIdByName = [];
                foreach ($master_ekskul_list as $mk) {
                    $eskIdByName[strtolower(trim((string)$mk['nama_ekskul']))] = (int)$mk['id_ekskul'];
                }
                $st_esk_del = mysqli_prepare($koneksi, "DELETE FROM erapor_ekskul WHERE $sch_s_cond AND id_siswa = ? AND id_tahun_ajaran IN ($ta_ids_cat) AND (id_ekskul = ? OR LOWER(TRIM(nama_ekskul)) = LOWER(TRIM(?)))");
                $st_esk_ins = mysqli_prepare($koneksi, "INSERT INTO erapor_ekskul (school_id, id_siswa, id_tahun_ajaran, id_kelas, tahun_ajaran, tingkat_kelas, semester, id_ekskul, nama_ekskul, predikat, keterangan) VALUES ($school_id, ?, ?, NULLIF(?,0), ?, NULLIF(?,0), ?, NULLIF(?,0), ?, ?, ?)");
                $st_ang_ins = mysqli_prepare($koneksi, "INSERT IGNORE INTO ekskul_anggota (school_id, id_ekskul, id_siswa, id_tahun_ajaran, status) VALUES ($school_id, ?, ?, ?, 'Aktif')");
                $st_ang_del = mysqli_prepare($koneksi, "DELETE FROM ekskul_anggota WHERE $sch_s_cond AND id_ekskul = ? AND id_siswa = ? AND id_tahun_ajaran IN ($ta_ids_cat)");
            } else {
                $eskIdByName = [];
            }

            $valid_sid_set = [];
            foreach ($siswa_list as $sw_chk) $valid_sid_set[(int)$sw_chk['id_siswa']] = true;

            $saved = 0;
            $saved_esk_rows = 0;
            foreach ($siswa_list as $sw) {
                $sid = (int)$sw['id_siswa'];
                $cw  = trim((string)($cat_arr[$sid] ?? ''));
                $p1  = mb_substr(trim((string)($p1_arr[$sid] ?? '')), 0, 200);
                $p1k = mb_substr(trim((string)($p1k_arr[$sid] ?? '')), 0, 200);
                $p2  = mb_substr(trim((string)($p2_arr[$sid] ?? '')), 0, 200);
                $p2k = mb_substr(trim((string)($p2k_arr[$sid] ?? '')), 0, 200);

                /* Keputusan Kenaikan/Kelulusan hanya valid pada Semester Genap & sesuai jenjang Kelas 1-5 vs Kelas 6 */
                $kep = '';
                if ($sem_num_snap === 2) {
                    $kep = mb_substr(trim((string)($kep_arr[$sid] ?? '')), 0, 100);
                    if ($tingkat_snap < 6 && stripos($kep, 'lulus') !== false) {
                        $kep = '';
                    } elseif ($tingkat_snap === 6 && stripos($kep, 'naik') !== false) {
                        $kep = '';
                    }
                }

                $sk  = max(0, (int)($sakit_arr[$sid] ?? 0));
                $iz  = max(0, (int)($izin_arr[$sid] ?? 0));
                $al  = max(0, (int)($alpa_arr[$sid] ?? 0));
                $auto_ab = $live_abs_post[$sid] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
                $is_manual = ((int)($man_arr[$sid] ?? 0) === 1) ? 1 : 0;
                if ($sk !== (int)$auto_ab['sakit'] || $iz !== (int)$auto_ab['izin'] || $al !== (int)$auto_ab['alpa']) {
                    $is_manual = 1;
                }
                $sk_db = $is_manual === 1 ? $sk : null;
                $iz_db = $is_manual === 1 ? $iz : null;
                $al_db = $is_manual === 1 ? $al : null;

                if ($st_cat) {
                    mysqli_stmt_bind_param($st_cat, 'iiisiissssssiiii', $sid, $id_kelas, $id_tahun, $ta_str_snap, $tingkat_snap, $sem_num_snap, $cw, $p1, $p1k, $p2, $p2k, $kep, $sk_db, $iz_db, $al_db, $is_manual);
                    if (mysqli_stmt_execute($st_cat)) $saved++;
                }

                /* Simpan input langsung Ekstrakurikuler ke erapor_ekskul (+ sinkron ekskul_anggota) */
                if (is_array($esk_payload) && isset($esk_payload[(string)$sid]) && is_array($esk_payload[(string)$sid])) {
                    $seenEskNames = [];
                    foreach ($esk_payload[(string)$sid] as $ekRow) {
                        if (!is_array($ekRow)) continue;
                        $ekNama = function_exists('erapor_normalize_eskul_name')
                            ? erapor_normalize_eskul_name((string)($ekRow['nama'] ?? ''))
                            : trim((string)($ekRow['nama'] ?? ''));
                        $ekNama = mb_substr($ekNama, 0, 100);
                        if ($ekNama === '') continue;
                        $ekLow = strtolower($ekNama);
                        if (isset($seenEskNames[$ekLow])) continue;
                        $seenEskNames[$ekLow] = true;

                        $ekId = max(0, (int)($ekRow['id_ekskul'] ?? 0));
                        if ($ekId <= 0 && isset($eskIdByName[$ekLow])) $ekId = $eskIdByName[$ekLow];
                        $ekPred = trim((string)($ekRow['predikat'] ?? ''));
                        $ekKet  = trim((string)($ekRow['keterangan'] ?? ''));
                        $isDel  = !empty($ekRow['remove']);

                        if ($isDel) {
                            if ($st_esk_del) {
                                mysqli_stmt_bind_param($st_esk_del, 'iis', $sid, $ekId, $ekNama);
                                mysqli_stmt_execute($st_esk_del);
                            }
                            if ($st_ang_del && $ekId > 0 && strpos($ekLow, 'pramuka') === false) {
                                mysqli_stmt_bind_param($st_ang_del, 'ii', $ekId, $sid);
                                mysqli_stmt_execute($st_ang_del);
                            }
                            continue;
                        }

                        if (!in_array($ekPred, ['Sangat Baik', 'Baik', 'Cukup'], true)) {
                            continue;
                        }
                        $ekKet = function_exists('erapor_resolve_eskul_desc')
                            ? erapor_resolve_eskul_desc($ekKet, $ekPred, $ekNama, $siswa_by_id[$sid]['tanggal_lahir'] ?? null, $tingkat_snap, $pram_ref_date)
                            : ($ekKet !== '' ? $ekKet : cat_eskul_default_desc($ekPred, $ekNama, $siswa_by_id[$sid]['tanggal_lahir'] ?? null, $tingkat_snap, $pram_ref_date));
                        if ($st_esk_del) {
                            mysqli_stmt_bind_param($st_esk_del, 'iis', $sid, $ekId, $ekNama);
                            mysqli_stmt_execute($st_esk_del);
                        }
                        if ($st_esk_ins) {
                            mysqli_stmt_bind_param($st_esk_ins, 'iiisiiisss', $sid, $id_tahun, $id_kelas, $ta_str_snap, $tingkat_snap, $sem_num_snap, $ekId, $ekNama, $ekPred, $ekKet);
                            if (mysqli_stmt_execute($st_esk_ins)) $saved_esk_rows++;
                        }
                        if ($st_ang_ins && $ekId > 0) {
                            mysqli_stmt_bind_param($st_ang_ins, 'iii', $ekId, $sid, $id_tahun);
                            mysqli_stmt_execute($st_ang_ins);
                        }
                    }
                }
            }
            mysqli_commit($koneksi);
            if ($st_cat) mysqli_stmt_close($st_cat);
            if ($st_esk_del) mysqli_stmt_close($st_esk_del);
            if ($st_esk_ins) mysqli_stmt_close($st_esk_ins);
            if ($st_ang_ins) mysqli_stmt_close($st_ang_ins);
            if ($st_ang_del) mysqli_stmt_close($st_ang_del);

            $pesan = "Berhasil menyimpan Absensi, Prestasi, Catatan Wali Kelas ($saved siswa)" . ($saved_esk_rows > 0 ? " serta $saved_esk_rows nilai Ekstrakurikuler langsung ke e-Rapor" : '') . ".";
            $tipe = 'success';
        } catch (Throwable $e) {
            @mysqli_rollback($koneksi);
            if ($st_cat) @mysqli_stmt_close($st_cat);
            if ($st_esk_del) @mysqli_stmt_close($st_esk_del);
            if ($st_esk_ins) @mysqli_stmt_close($st_esk_ins);
            if ($st_ang_ins) @mysqli_stmt_close($st_ang_ins);
            if ($st_ang_del) @mysqli_stmt_close($st_ang_del);
            error_log('[erapor/catatan simpan_catatan] ' . $e->getMessage());
            $pesan = 'Terjadi kendala saat menyimpan catatan wali. Pastikan panjang teks tidak melebihi batas dan coba lagi.';
            $tipe = 'error';
        }
    }
}

/* ===== KOKURIKULER: aksi master (tambah tema/kegiatan, nonaktifkan) & simpan data per siswa ===== */
$kok_token = erapor_kok_csrf_token();
$kok_open_master = false;
$kok_old_tema = [
    'preset'           => '',
    'nama_tema'        => '',
    'alokasi_jp'       => '',
    'dimensi'          => [],
    'kegiatan'         => '',
    'deskripsi_contoh' => '',
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kok_aksi = (string)($_POST['aksi'] ?? '');
    $kok_str = static fn(string $k): string => is_string($_POST[$k] ?? null) ? (string)$_POST[$k] : '';
    if (in_array($kok_aksi, ['kok_tambah_tema', 'kok_tambah_kegiatan', 'kok_nonaktif_tema', 'kok_nonaktif_kegiatan'], true)) {
        $kok_open_master = true;
        if (!erapor_kok_csrf_ok($_POST['kok_csrf'] ?? '')) {
            $pesan = 'Sesi formulir Kokurikuler tidak valid. Muat ulang halaman lalu coba lagi.';
            $tipe = 'error';
        } elseif ($id_tahun <= 0) {
            $pesan = 'Pilih Tahun Ajaran terlebih dahulu.';
            $tipe = 'error';
        } else {
            if ($kok_aksi === 'kok_tambah_tema') {
                $kok_old_tema = [
                    'preset'           => $kok_str('kok_tema_preset'),
                    'nama_tema'        => $kok_str('kok_nama_tema'),
                    'alokasi_jp'       => $kok_str('kok_alokasi_jp'),
                    'dimensi'          => is_array($_POST['kok_dimensi'] ?? null) ? $_POST['kok_dimensi'] : [],
                    'kegiatan'         => $kok_str('kok_kegiatan_awal'),
                    'deskripsi_contoh' => $kok_str('kok_deskripsi_contoh'),
                ];
                [$kok_ok, $kok_msg] = erapor_kok_tambah_tema($koneksi, $school_id, $id_tahun, [
                    'nama_tema'        => $kok_old_tema['nama_tema'],
                    'dimensi'          => $kok_old_tema['dimensi'],
                    'alokasi_jp'       => (int)$kok_old_tema['alokasi_jp'],
                    'deskripsi_contoh' => $kok_old_tema['deskripsi_contoh'],
                    'kegiatan'         => $kok_old_tema['kegiatan'],
                ]);
                if ($kok_ok) {
                    $kok_old_tema = ['preset' => '', 'nama_tema' => '', 'alokasi_jp' => '', 'dimensi' => [], 'kegiatan' => '', 'deskripsi_contoh' => ''];
                }
            } elseif ($kok_aksi === 'kok_tambah_kegiatan') {
                [$kok_ok, $kok_msg] = erapor_kok_tambah_kegiatan($koneksi, $school_id, $id_tahun, (int)$kok_str('kok_id_tema'), $kok_str('kok_nama_kegiatan'));
            } elseif ($kok_aksi === 'kok_nonaktif_tema') {
                [$kok_ok, $kok_msg] = erapor_kok_nonaktifkan($koneksi, $school_id, $id_tahun, 'tema', (int)$kok_str('kok_id'));
            } else {
                [$kok_ok, $kok_msg] = erapor_kok_nonaktifkan($koneksi, $school_id, $id_tahun, 'kegiatan', (int)$kok_str('kok_id'));
            }
            $pesan = $kok_msg;
            $tipe = $kok_ok ? 'success' : 'error';
        }
    } elseif ($kok_aksi === 'simpan_catatan' && $id_tahun > 0 && $id_kelas > 0) {
        $kok_raw_payload = trim((string)($_POST['kok_payload'] ?? ''));
        $kok_decoded = $kok_raw_payload !== '' ? json_decode($kok_raw_payload, true) : null;
        $kok_data_in = is_array($kok_decoded) ? $kok_decoded : (is_array($_POST['kok'] ?? null) ? $_POST['kok'] : null);
        if ($kok_data_in !== null) {
            if (!erapor_kok_csrf_ok($_POST['kok_csrf'] ?? '')) {
                $pesan = trim($pesan . ' Data Kokurikuler tidak disimpan karena sesi formulir tidak valid; muat ulang halaman lalu simpan kembali.');
                $tipe = 'error';
            } else {
                [$kok_ok, $kok_n, $kok_msg] = erapor_kok_simpan_siswa(
                    $koneksi, $school_id, $id_tahun, $id_kelas, $ta_str_snap, $tingkat_snap, $sem_num_snap,
                    array_map(fn($x) => (int)$x['id_siswa'], $siswa_list),
                    $kok_data_in
                );
                if ($kok_ok) {
                    if ($kok_n > 0) $pesan = trim($pesan . " Kokurikuler: $kok_n data siswa tersimpan.");
                } else {
                    $pesan = trim($pesan . ' ' . $kok_msg);
                    $tipe = 'error';
                }
            }
        }
    }
}

/* Muat data absensi, catatan, & nilai eskul (read-only dari Guru Eskul) */
$absen_map = [];
$catatan_map = [];
$ekskul_map = [];

if ($siswa_list && $id_tahun > 0) {
    $ids = implode(',', array_map(fn($x) => (int)$x['id_siswa'], $siswa_list));

    try {
        $qa = @mysqli_query(
            $koneksi,
            "SELECT id_siswa, LOWER(status) AS st, COUNT(*) AS jml
             FROM absensi_siswa
             WHERE $sch_s_cond AND id_tahun_ajaran IN ($ta_ids_cat) AND id_siswa IN ($ids)
             GROUP BY id_siswa, LOWER(status)"
        );
        if ($qa) {
            while ($r = mysqli_fetch_assoc($qa)) {
                $sid = (int)$r['id_siswa'];
                $st  = trim((string)$r['st']);
                $jml = (int)$r['jml'];
                if (!isset($absen_map[$sid])) $absen_map[$sid] = ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
                if ($st === 'sakit') $absen_map[$sid]['sakit'] += $jml;
                elseif ($st === 'izin') $absen_map[$sid]['izin'] += $jml;
                elseif ($st === 'alpa' || $st === 'alpha') $absen_map[$sid]['alpa'] += $jml;
            }
        }
    } catch (Throwable $e) {}

    try {
        $qc = @mysqli_query($koneksi, "SELECT * FROM erapor_catatan WHERE $sch_s_cond AND id_tahun_ajaran IN ($ta_ids_cat) AND id_siswa IN ($ids) ORDER BY (school_id = $school_id) DESC, (id_tahun_ajaran = $id_tahun) DESC");
        if ($qc) while ($r = mysqli_fetch_assoc($qc)) {
            if (!isset($catatan_map[(int)$r['id_siswa']])) $catatan_map[(int)$r['id_siswa']] = $r;
        }
    } catch (Throwable $e) {}

    try {
        $qe = @mysqli_query(
            $koneksi,
            "SELECT * FROM erapor_ekskul
             WHERE $sch_s_cond AND id_tahun_ajaran IN ($ta_ids_cat) AND id_siswa IN ($ids)
             ORDER BY (CASE WHEN LOWER(nama_ekskul) LIKE '%pramuka%' THEN 0 ELSE 1 END),
                      (school_id = $school_id) DESC,
                      (id_tahun_ajaran = $id_tahun) DESC,
                      id_erapor_ekskul DESC"
        );
        if ($qe) {
            $seen_ek = [];
            while ($r = mysqli_fetch_assoc($qe)) {
                $esid = (int)$r['id_siswa'];
                $ekKey = $esid . '::' . strtolower(trim((string)($r['nama_ekskul'] ?? '')));
                if (isset($seen_ek[$ekKey])) continue;
                $seen_ek[$ekKey] = true;
                $ekskul_map[$esid][] = $r;
            }
        }
    } catch (Throwable $e) {}
}

$final_absen = [];
$absen_manual_flags = [];
foreach ($siswa_list as $sw) {
    $sid = (int)$sw['id_siswa'];
    $ab_auto = $absen_map[$sid] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
    $cat = $catatan_map[$sid] ?? [];
    $has_manual = !$force_sync && ((int)($cat['absen_manual'] ?? 0) === 1) && isset($cat['sakit']) && $cat['sakit'] !== null;
    $absen_manual_flags[$sid] = $has_manual ? 1 : 0;
    if ($has_manual) {
        $final_absen[$sid] = [
            'sakit' => (int)$cat['sakit'],
            'izin'  => (int)($cat['izin'] ?? 0),
            'alpa'  => (int)($cat['alpa'] ?? 0),
        ];
    } else {
        $final_absen[$sid] = $ab_auto;
    }
}

/* Kokurikuler: master tema/kegiatan periode terpilih + data per siswa */
$kok_master = erapor_kok_load_master($koneksi, $school_id, $id_tahun, true);
$kok_tema_list = $kok_master['tema'];
$kok_kegiatan_map = $kok_master['kegiatan'];
$kok_siswa_map = $siswa_list
    ? erapor_kok_load_siswa($koneksi, $school_id, $id_tahun, array_map(fn($x) => (int)$x['id_siswa'], $siswa_list))
    : [];
$kok_dimensi_all = erapor_kok_dimensi_master();
$kok_cap_opts = erapor_kok_capaian_options();
$kok_lvl_opts = erapor_kok_level_dimensi_options();
$kok_sub_defs = erapor_kok_subdimensi_defaults();
$kok_tema_presets = erapor_kok_tema_presets();
$kok_existing_names = [];
foreach ($kok_tema_list as $_ktEx) {
    $kok_existing_names[mb_strtolower(trim((string)($_ktEx['nama_tema'] ?? '')), 'UTF-8')] = true;
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.ec-wrap { max-width: 1460px; margin: 0 auto; }
.ec-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.ec-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
.ec-head p { margin: 0; font-size: 13.5px; }
.ec-card { padding: 20px; margin-bottom: 16px; }
.ec-filters { display: grid; grid-template-columns: 1fr 1fr auto; gap: 12px; align-items: end; }
.ec-field label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px; }
.ec-fc { width: 100%; height: 42px; padding: 0 12px; font-size: 13.5px; box-sizing: border-box; }
.ec-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 42px; padding: 0 16px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; }
.ec-btn-sync { background: linear-gradient(135deg, #f59e0b, #ea580c); }
.ec-btn-esk { background: linear-gradient(135deg, #8b5cf6, #6366f1); }
.ec-btn-save { background: linear-gradient(135deg, #10b981, #059669); height: 46px; padding: 0 26px; font-size: 14.5px; }
.ec-alert { padding: 13px 16px; border-radius: 16px; margin-bottom: 14px; font-weight: 600; font-size: 13.5px; }
.ec-alert.alert-success { background: #dcfce7; color: #166534; }
.ec-alert.alert-error { background: #ffe4e6; color: #be123c; }
.ec-num-inp { width: 84px; height: 36px; text-align: center; font-weight: 700; font-size: 13.5px; border-radius: 10px !important; padding: 0 6px; }
.ec-student-card { padding: 18px; margin-bottom: 14px; border-radius: 20px; }
.ec-student-top { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; padding-bottom: 12px; margin-bottom: 14px; border-bottom: 1px solid var(--play-row-border, rgba(148,163,184,0.22)); }
.ec-grid-3 { display: grid; grid-template-columns: 1.05fr 1fr 1.05fr; gap: 14px; }
.ec-inp { width: 100%; height: 38px; padding: 0 10px; border-radius: 11px !important; font-size: 13px; box-sizing: border-box; margin-bottom: 6px; }
.ec-ta { width: 100%; min-height: 76px; padding: 8px 11px; border-radius: 12px; font-family: inherit; font-size: 13px; background: var(--play-input-bg, #fff); border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.3)); color: var(--play-text, #1e293b); box-sizing: border-box; }
.ec-esk-ro { padding: 9px 12px; border-radius: 12px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.28)); margin-bottom: 7px; font-size: 12.5px; background: rgba(148,163,184,0.08); }
.ec-esk-row-head { display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 6px; flex-wrap: wrap; }
.ec-esk-add { display: grid; grid-template-columns: 1fr auto auto; gap: 6px; align-items: center; margin-top: 6px; }
.ec-esk-del { border: 1px solid rgba(239,68,68,0.35); background: rgba(239,68,68,0.12); color: #dc2626; border-radius: 8px; padding: 2px 7px; font-size: 11px; font-weight: 700; cursor: pointer; }
html[data-theme="cyber"] .ec-esk-del, html[data-ui-theme="cyber"] .ec-esk-del,
html[data-theme="neon"] .ec-esk-del, html[data-ui-theme="neon"] .ec-esk-del { color: #fca5a5; border-color: rgba(248,113,113,0.45); background: rgba(239,68,68,0.2); }
.ec-kok-hint { display: block; margin-top: 5px; font-size: 11.5px; opacity: 0.78; }
.ec-btn-kok { background: linear-gradient(135deg, #14b8a6, #0d9488); }
.ec-kok-sum { cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 10px; font-weight: 800; font-size: 15px; list-style: none; }
.ec-kok-sum::-webkit-details-marker { display: none; }
.ec-kok-sum-hint { font-size: 12px; font-weight: 600; opacity: 0.75; }
.ec-kok-tema { padding: 12px 14px; margin-top: 12px; border-radius: 16px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.28)); background: rgba(148,163,184,0.06); }
.ec-kok-tema-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap; }
.ec-kok-meta { font-size: 12px; opacity: 0.82; margin-top: 3px; }
.ec-kok-keg { margin: 8px 0 8px; padding-left: 18px; font-size: 13px; }
.ec-kok-keg li { margin-bottom: 4px; }
.ec-kok-inline { display: inline; margin-left: 6px; }
.ec-kok-addkeg { display: grid; grid-template-columns: 1fr auto; gap: 6px; align-items: center; }
.ec-kok-addtema { display: grid; grid-template-columns: 1.3fr 0.7fr; gap: 12px; margin-top: 14px; padding-top: 14px; border-top: 1px dashed var(--play-row-border, rgba(148,163,184,0.32)); }
.ec-kok-addtema .ec-kok-full { grid-column: 1 / -1; }
.ec-kok-wrap { margin-top: 14px; padding-top: 12px; border-top: 1px dashed var(--play-row-border, rgba(148,163,184,0.32)); display: grid; gap: 10px; }
.ec-kok-item { padding: 10px 12px; border-radius: 14px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.28)); background: rgba(148,163,184,0.06); }
.ec-kok-item-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px; }
.ec-kok-title { font-size: 12.5px; font-weight: 800; margin-bottom: 2px; }
.ec-kok-sub { font-size: 11.5px; opacity: 0.8; }
.ec-kok-ctrl { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.ec-kok-dims { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
.ec-kok-chip { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 999px; font-size: 11.5px; font-weight: 600; border: 1px solid var(--play-row-border, rgba(148,163,184,0.35)); cursor: pointer; }
.ec-kok-chip input { margin: 0; }
.ec-kok-details { display: grid; gap: 6px; margin-bottom: 8px; }
.ec-kok-det-row { display: grid; grid-template-columns: minmax(180px, 1.1fr) 150px minmax(200px, 1.6fr); gap: 6px; align-items: center; padding: 6px 8px; border-radius: 10px; background: rgba(148,163,184,0.08); }
.ec-kok-det-lbl { font-size: 11.5px; font-weight: 700; }
@media (max-width: 1020px) { .ec-kok-addtema, .ec-kok-addkeg, .ec-kok-det-row { grid-template-columns: 1fr; } }
@media (max-width: 1020px) { .ec-filters, .ec-grid-3 { grid-template-columns: 1fr; } }
</style>

<main class="main-content">
<div class="ec-wrap">
    <div class="ec-head">
        <div>
            <h1>📝 Catatan Wali, Ekskul, Prestasi &amp; Absensi Rapor</h1>
            <p>Nilai Ekstrakurikuler ditarik otomatis dari Guru Eskul — Admin &amp; Wali Kelas juga dapat mengisi atau mengubah langsung ke Rapor di sini.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <?php if ($siswa_list): ?>
                <button type="button" class="ec-btn" id="btnDlCatatanXlsx" style="background:linear-gradient(135deg,#0ea5e9,#0284c7)">📥 Template Excel (.xlsx)</button>
            <?php endif; ?>
            <a class="ec-btn ec-btn-esk" href="catatan.php?id_tahun_ajaran=<?= $id_tahun; ?>&amp;id_kelas=<?= $id_kelas; ?>&amp;sync_eskul=1">🔄 Sinkron Nilai Eskul</a>
            <a class="ec-btn ec-btn-sync" href="catatan.php?id_tahun_ajaran=<?= $id_tahun; ?>&amp;id_kelas=<?= $id_kelas; ?>&amp;sync_absensi=1">🔄 Sinkron Absensi</a>
            <a class="ec-btn" href="nilai.php?id_tahun_ajaran=<?= $id_tahun; ?>&amp;id_kelas=<?= $id_kelas; ?>">← Input Nilai</a>
        </div>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="ec-alert <?= $tipe === 'error' ? 'alert-error' : 'alert-success'; ?>"><?= erapor_h($pesan); ?></div>
    <?php endif; ?>

    <!-- Filter -->
    <section class="ec-card glass">
        <form method="get">
            <div class="ec-filters">
                <div class="ec-field">
                    <label>Tahun Ajaran &amp; Semester</label>
                    <select class="ec-fc fc" name="id_tahun_ajaran" onchange="this.form.submit()">
                        <?php foreach ($tahun_list as $t): ?>
                            <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                                <?= erapor_h($t['tahun_ajaran']); ?> — <?= erapor_h($t['semester']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="ec-field">
                    <label>Kelas</label>
                    <select class="ec-fc fc" name="id_kelas" onchange="this.form.submit()">
                        <?php foreach ($kelas_list as $k):
                            $kLabel = sicibu_format_kelas((string)$k['nama_kelas']);
                        ?>
                            <option value="<?= (int)$k['id_kelas']; ?>" <?= $id_kelas === (int)$k['id_kelas'] ? 'selected' : ''; ?>>
                                <?= erapor_h($kLabel); ?> (<?= erapor_fase((int)$k['tingkat']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="ec-btn">🔎 Muat Data Siswa</button>
            </div>
        </form>
    </section>

    <?php if ($id_tahun > 0):
        $kok_hidden = '<input type="hidden" name="id_tahun_ajaran" value="' . (int)$id_tahun . '">'
                    . '<input type="hidden" name="id_kelas" value="' . (int)$id_kelas . '">'
                    . '<input type="hidden" name="kok_csrf" value="' . erapor_h($kok_token) . '">';
    ?>
    <!-- Kokurikuler: Master Tema & Kegiatan -->
    <section class="ec-card glass" id="kokMasterCard">
        <details <?= ($kok_open_master || !$kok_tema_list) ? 'open' : ''; ?>>
            <summary class="ec-kok-sum">
                <span>🌱 Kokurikuler — Tema &amp; Kegiatan (<?= erapor_h($periode['tahun_ajaran'] ?? '-'); ?> · <?= erapor_h($periode['semester'] ?? '-'); ?>)</span>
                <span class="ec-kok-sum-hint">Klik untuk kelola ▾</span>
            </summary>

            <?php if (!$kok_tema_list): ?>
                <p style="margin:12px 0 0;font-size:13px">Belum ada tema kokurikuler pada periode ini. Tambahkan tema di bawah.</p>
            <?php endif; ?>

            <?php foreach ($kok_tema_list as $kt):
                $ktId = (int)$kt['id_tema'];
                $ktDims = erapor_kok_split_dimensi($kt['dimensi_profil'] ?? '');
            ?>
                <div class="ec-kok-tema">
                    <div class="ec-kok-tema-head">
                        <div>
                            <strong style="font-size:14.5px">Tema: <?= erapor_h($kt['nama_tema']); ?></strong>
                            <div class="ec-kok-meta">
                                <?= (int)($kt['alokasi_jp'] ?? 0) > 0 ? 'Alokasi: ' . (int)$kt['alokasi_jp'] . ' JP/semester · ' : ''; ?>
                                Dimensi: <?= $ktDims ? erapor_h(implode(', ', $ktDims)) : '-'; ?>
                            </div>
                        </div>
                        <form method="post" class="ec-kok-inline" onsubmit="return confirm('Nonaktifkan tema ini? Data kokurikuler siswa yang sudah tersimpan tidak dihapus.');">
                            <?= $kok_hidden; ?>
                            <input type="hidden" name="aksi" value="kok_nonaktif_tema">
                            <input type="hidden" name="kok_id" value="<?= $ktId; ?>">
                            <button type="submit" class="ec-esk-del">✕ Nonaktifkan Tema</button>
                        </form>
                    </div>

                    <ul class="ec-kok-keg">
                        <?php foreach (($kok_kegiatan_map[$ktId] ?? []) as $kg): ?>
                            <li>
                                <?= erapor_h($kg['nama_kegiatan']); ?>
                                <form method="post" class="ec-kok-inline" onsubmit="return confirm('Nonaktifkan kegiatan ini?');">
                                    <?= $kok_hidden; ?>
                                    <input type="hidden" name="aksi" value="kok_nonaktif_kegiatan">
                                    <input type="hidden" name="kok_id" value="<?= (int)$kg['id_kegiatan']; ?>">
                                    <button type="submit" class="ec-esk-del">✕</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                        <?php if (empty($kok_kegiatan_map[$ktId])): ?>
                            <li style="list-style:none;margin-left:-18px;opacity:0.75">Belum ada kegiatan pada tema ini.</li>
                        <?php endif; ?>
                    </ul>

                    <form method="post" class="ec-kok-addkeg">
                        <?= $kok_hidden; ?>
                        <input type="hidden" name="aksi" value="kok_tambah_kegiatan">
                        <input type="hidden" name="kok_id_tema" value="<?= $ktId; ?>">
                        <input class="ec-inp fc" style="margin-bottom:0;height:36px" type="text" name="kok_nama_kegiatan" maxlength="255" placeholder="+ Tambah kegiatan baru pada tema ini..." required>
                        <button type="submit" class="ec-btn ec-btn-kok" style="height:36px;padding:0 14px;font-size:12.5px">+ Kegiatan</button>
                    </form>
                </div>
            <?php endforeach; ?>

            <form method="post" class="ec-kok-addtema" id="kokAddTemaForm">
                <?= $kok_hidden; ?>
                <input type="hidden" name="aksi" value="kok_tambah_tema">
                <div class="ec-field ec-kok-full">
                    <label for="kokTemaPreset">Pilih Tema Kokurikuler (Siap Pakai atau Buat Sendiri)</label>
                    <select class="ec-fc fc" id="kokTemaPreset" name="kok_tema_preset">
                        <option value="">-- Pilih Tema Siap Pakai (Otomatis Terisi) --</option>
                        <?php foreach ($kok_tema_presets as $pk => $pr):
                            $isUsed = isset($kok_existing_names[mb_strtolower(trim($pr['nama_tema']), 'UTF-8')]);
                        ?>
                            <option value="<?= erapor_h($pk); ?>" <?= $kok_old_tema['preset'] === $pk ? 'selected' : ''; ?>>
                                <?= erapor_h($pr['label']); ?><?= $isUsed ? ' — (Sudah Aktif)' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                        <option value="__custom__" <?= $kok_old_tema['preset'] === '__custom__' ? 'selected' : ''; ?>>✏️ Buat Tema Sendiri (Ketik Manual)</option>
                    </select>
                    <small class="ec-kok-hint">Pilih dari daftar tema di atas untuk mengisi nama tema, JP, dimensi, dan kegiatan secara otomatis, atau pilih "Buat Tema Sendiri" untuk menulis tema baru secara manual.</small>
                </div>
                <div class="ec-field">
                    <label for="kokNamaTema">Nama Tema Kokurikuler</label>
                    <input class="ec-fc fc" id="kokNamaTema" type="text" name="kok_nama_tema" maxlength="200" value="<?= erapor_h($kok_old_tema['nama_tema']); ?>" placeholder="Contoh: Lingkungan Ku Sehat, Badan Ku Kuat" required>
                </div>
                <div class="ec-field">
                    <label for="kokAlokasiJp">Alokasi JP / Semester</label>
                    <input class="ec-fc fc" id="kokAlokasiJp" type="number" name="kok_alokasi_jp" min="0" max="999" value="<?= erapor_h($kok_old_tema['alokasi_jp']); ?>" placeholder="Contoh: 114">
                </div>
                <div class="ec-field ec-kok-full">
                    <label>Dimensi Profil Lulusan (boleh lebih dari satu)</label>
                    <div class="ec-kok-dims" style="margin-bottom:0">
                        <?php foreach ($kok_dimensi_all as $dm): ?>
                            <label class="ec-kok-chip"><input type="checkbox" class="ec-kok-add-dim" name="kok_dimensi[]" value="<?= erapor_h($dm); ?>" <?= in_array($dm, $kok_old_tema['dimensi'], true) ? 'checked' : ''; ?>> <?= erapor_h($dm); ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="ec-field ec-kok-full">
                    <label for="kokKegiatanAwal">Kegiatan Awal (opsional — satu kegiatan per baris)</label>
                    <textarea class="ec-ta" id="kokKegiatanAwal" name="kok_kegiatan_awal" placeholder="Kegiatan berolahraga, menjaga pola makan sehat...&#10;Gerakan 7 Kebiasaan Anak Indonesia Hebat (G7KAIH)"><?= erapor_h($kok_old_tema['kegiatan']); ?></textarea>
                </div>
                <div class="ec-field ec-kok-full">
                    <label for="kokDeskripsiContoh">Contoh Deskripsi Rapor (opsional)</label>
                    <textarea class="ec-ta" id="kokDeskripsiContoh" name="kok_deskripsi_contoh" maxlength="2000" placeholder="Pada semester ini, ananda menunjukkan capaian yang ..."><?= erapor_h($kok_old_tema['deskripsi_contoh']); ?></textarea>
                </div>
                <div class="ec-kok-full"><button type="submit" class="ec-btn ec-btn-kok">➕ Tambah Tema</button></div>
            </form>
        </details>
    </section>
    <?php endif; ?>

    <?php if ($siswa_list): ?>
    <!-- Import Excel Bar -->
    <section class="ec-card glass" style="padding:14px 18px">
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px">
            <div style="font-size:13px;font-weight:700">📤 Import Cepat dari File Excel (<code>.xlsx</code> / <code>.xls</code>) — isi Sakit, Izin, Alfa, Prestasi, &amp; Catatan Wali Kelas.</div>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <input type="file" id="catatanExcelFile" accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" style="font-size:13px">
                <button type="button" class="ec-btn" id="btnImportCatatanXlsx" style="height:38px">📤 Import Excel (.xlsx)</button>
            </div>
        </div>
    </section>

    <form method="post" id="catatanForm">
        <input type="hidden" name="aksi" value="simpan_catatan">
        <input type="hidden" name="id_tahun_ajaran" value="<?= $id_tahun; ?>">
        <input type="hidden" name="id_kelas" value="<?= $id_kelas; ?>">
        <input type="hidden" name="catatan_esk_payload" id="catatanEskPayload" value="">
        <input type="hidden" name="kok_payload" id="kokPayload" value="">
        <input type="hidden" name="kok_csrf" value="<?= erapor_h($kok_token); ?>">

        <!-- Ringkasan Ketidakhadiran Editable (Auto Harian vs Manual Rapor) -->
        <section class="ec-card glass">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px">
                <div>
                    <h2 style="margin:0;font-size:17px">📊 Ringkasan Ketidakhadiran Rapor (Auto Harian / Manual)</h2>
                    <small>Mode <strong>Auto Harian</strong> selalu menarik absensi harian terbaru secara otomatis; ubah angka untuk beralih ke <strong>Manual</strong>.</small>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <button type="button" class="ec-btn" id="btnFillPramukaBaik" style="height:36px;font-size:12.5px;background:linear-gradient(135deg,#0ea5e9,#2563eb)">⚡ Isi Pramuka "Baik" yang Kosong</button>
                    <button type="button" class="ec-btn" id="btnFillDefaultCat" style="height:36px;font-size:12.5px;background:linear-gradient(135deg,#8b5cf6,#6366f1)">✨ Isi Catatan Default yang Kosong</button>
                    <?php if ($kok_tema_list): ?>
                        <button type="button" class="ec-btn ec-btn-kok" id="btnFillKokContoh" style="height:36px;font-size:12.5px">🌱 Susun Narasi Kokurikuler yang Kosong</button>
                    <?php endif; ?>
                </div>
            </div>
            <div style="overflow-x:auto">
                <table class="dt" id="absenInputTable" style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr>
                            <th style="width:45px">No</th>
                            <th>Nama Siswa</th>
                            <th style="text-align:center;width:130px">Mode Sumber</th>
                            <th style="text-align:center">Sakit (Hari)</th>
                            <th style="text-align:center">Izin (Hari)</th>
                            <th style="text-align:center">Tanpa Keterangan / Alfa (Hari)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($siswa_list as $i => $sw):
                            $sid = (int)$sw['id_siswa'];
                            $ab = $final_absen[$sid];
                            $abAuto = $absen_map[$sid] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
                            $isMan = (int)($absen_manual_flags[$sid] ?? 0);
                        ?>
                        <tr data-sid="<?= $sid; ?>" data-nis="<?= erapor_h($sw['nis'] ?: '-'); ?>" data-nama="<?= erapor_h($sw['nama_siswa']); ?>">
                            <td><?= $i + 1; ?></td>
                            <td>
                                <strong><?= erapor_h($sw['nama_siswa']); ?></strong> <small>(NIS: <?= erapor_h($sw['nis'] ?: '-'); ?>)</small>
                                <div style="font-size:11px;opacity:0.78">Absensi Harian: S <?= (int)$abAuto['sakit']; ?> · I <?= (int)$abAuto['izin']; ?> · A <?= (int)$abAuto['alpa']; ?></div>
                            </td>
                            <td style="text-align:center">
                                <input type="hidden" name="absen_manual[<?= $sid; ?>]" id="absen-manual-<?= $sid; ?>" value="<?= $isMan; ?>">
                                <span class="st-badge <?= $isMan ? 'izin' : 'hadir'; ?>" id="absen-mode-badge-<?= $sid; ?>"><?= $isMan ? 'Manual' : 'Auto Harian'; ?></span>
                            </td>
                            <td style="text-align:center">
                                <input type="number" min="0" class="ec-num-inp abs-inp" data-kind="sakit" data-sid="<?= $sid; ?>" name="sakit[<?= $sid; ?>]" value="<?= (int)$ab['sakit']; ?>">
                            </td>
                            <td style="text-align:center">
                                <input type="number" min="0" class="ec-num-inp abs-inp" data-kind="izin" data-sid="<?= $sid; ?>" name="izin[<?= $sid; ?>]" value="<?= (int)$ab['izin']; ?>">
                            </td>
                            <td style="text-align:center">
                                <input type="number" min="0" class="ec-num-inp abs-inp" data-kind="alpa" data-sid="<?= $sid; ?>" name="alpa[<?= $sid; ?>]" value="<?= (int)$ab['alpa']; ?>">
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Kartu Siswa: Read-Only Eskul + Editable Prestasi & Catatan Wali -->
        <?php foreach ($siswa_list as $i => $sw):
            $sid = (int)$sw['id_siswa'];
            $ab = $final_absen[$sid];
            $cat = $catatan_map[$sid] ?? [];
            $eks = $ekskul_map[$sid] ?? [];
            $has_pramuka = false;
            foreach ($eks as $ek) {
                if (stripos((string)$ek['nama_ekskul'], 'pramuka') !== false) { $has_pramuka = true; break; }
            }
        ?>
        <section class="ec-student-card glass" data-card-sid="<?= $sid; ?>">
            <div class="ec-student-top">
                <div>
                    <strong style="font-size:16px"><?= ($i + 1) . '. ' . erapor_h($sw['nama_siswa']); ?></strong>
                    <div style="font-size:12.5px">NIS: <?= erapor_h($sw['nis'] ?: '-'); ?> · NISN: <?= erapor_h($sw['nisn'] ?: '-'); ?></div>
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    <span class="st-badge sakit" id="badge-sakit-<?= $sid; ?>">Sakit: <?= (int)$ab['sakit']; ?></span>
                    <span class="st-badge izin" id="badge-izin-<?= $sid; ?>">Izin: <?= (int)$ab['izin']; ?></span>
                    <span class="st-badge alpa" id="badge-alpa-<?= $sid; ?>">Alfa: <?= (int)$ab['alpa']; ?></span>
                </div>
            </div>

            <div class="ec-grid-3">
                <div>
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;gap:6px;flex-wrap:wrap">
                        <label style="font-size:12px;font-weight:700">🏅 Ekstrakurikuler (Guru Eskul / Input Langsung)</label>
                        <a href="../ekstrakurikuler/nilai.php?id_kelas=<?= $id_kelas; ?>&amp;id_tahun_ajaran=<?= $id_tahun; ?>" style="font-size:11.5px;font-weight:700;text-decoration:none;color:var(--play-accent,#2563eb)">Menu Eskul →</a>
                    </div>
                    <?php
                        $pramInfo = erapor_pramuka_tingkat($sw['tanggal_lahir'] ?? null, $tingkat_snap, $pram_ref_date);
                        $pramTingkat = $pramInfo['tingkat'];
                        $pramBadge = $pramTingkat . ($pramInfo['umur'] !== null ? ' · ' . $pramInfo['umur'] . ' th' : '');
                    ?>
                    <div class="ec-esk-list" data-esk-sid="<?= $sid; ?>" data-pramuka-tingkat="<?= erapor_h($pramTingkat); ?>">
                    <?php if (!$has_pramuka): ?>
                        <div class="ec-esk-ro ec-esk-item" style="border-style:dashed" data-ek-id="0" data-ek-nama="Pramuka" data-pramuka-tingkat="<?= erapor_h($pramTingkat); ?>">
                            <div class="ec-esk-row-head">
                                <span><strong>Pramuka (Wajib)</strong> <span class="st-badge hadir" title="Golongan Pramuka berdasarkan umur"><?= erapor_h($pramBadge); ?></span> <span class="st-badge izin">Belum Dinilai</span></span>
                            </div>
                            <select class="ec-inp fc ec-esk-pred" style="height:34px;margin-bottom:5px">
                                <option value="">-- Belum diisi (Pilih Predikat untuk Isi Langsung) --</option>
                                <option value="Sangat Baik">Sangat Baik</option>
                                <option value="Baik">Baik</option>
                                <option value="Cukup">Cukup</option>
                            </select>
                            <input type="text" class="ec-inp fc ec-esk-ket" style="height:34px;margin-bottom:0" value="" placeholder="Keterangan Pramuka <?= erapor_h($pramTingkat); ?> (otomatis terisi saat pilih predikat)...">
                        </div>
                    <?php endif; ?>
                    <?php foreach ($eks as $ek):
                        $ekNamaDisp = function_exists('erapor_normalize_eskul_name')
                            ? erapor_normalize_eskul_name((string)($ek['nama_ekskul'] ?? ''))
                            : trim((string)($ek['nama_ekskul'] ?? ''));
                        $ekPred = in_array(($ek['predikat'] ?? ''), ['Sangat Baik', 'Baik', 'Cukup'], true) ? (string)$ek['predikat'] : 'Baik';
                        $ekIsPram = stripos($ekNamaDisp, 'pramuka') !== false;
                        $ekKetVal = ($ekIsPram && function_exists('erapor_resolve_eskul_desc'))
                            ? erapor_resolve_eskul_desc((string)($ek['keterangan'] ?? ''), $ekPred, $ekNamaDisp, $sw['tanggal_lahir'] ?? null, $tingkat_snap, $pram_ref_date)
                            : (string)($ek['keterangan'] ?? '');
                    ?>
                        <div class="ec-esk-ro ec-esk-item" data-ek-id="<?= (int)($ek['id_ekskul'] ?? 0); ?>" data-ek-nama="<?= erapor_h($ekNamaDisp); ?>"<?= $ekIsPram ? ' data-pramuka-tingkat="' . erapor_h($pramTingkat) . '"' : ''; ?>>
                            <div class="ec-esk-row-head">
                                <span><strong><?= erapor_h($ekNamaDisp); ?></strong><?php if ($ekIsPram): ?> <span class="st-badge hadir" title="Golongan Pramuka berdasarkan umur"><?= erapor_h($pramBadge); ?></span><?php endif; ?></span>
                                <?php if (!$ekIsPram): ?>
                                    <button type="button" class="ec-esk-del" title="Hapus ekskul ini dari rapor siswa">✕ Hapus</button>
                                <?php endif; ?>
                            </div>
                            <select class="ec-inp fc ec-esk-pred" style="height:34px;margin-bottom:5px">
                                <?php foreach (['Sangat Baik', 'Baik', 'Cukup'] as $pOpt): ?>
                                    <option value="<?= $pOpt; ?>" <?= $ekPred === $pOpt ? 'selected' : ''; ?>><?= $pOpt; ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" class="ec-inp fc ec-esk-ket" style="height:34px;margin-bottom:0" value="<?= erapor_h($ekKetVal); ?>" placeholder="Keterangan capaian ekstrakurikuler...">
                        </div>
                    <?php endforeach; ?>
                    </div>
                    <?php if ($master_ekskul_list): ?>
                        <div class="ec-esk-add">
                            <select class="ec-inp fc ec-add-ek-id" style="height:34px;margin-bottom:0;font-size:12px">
                                <option value="">+ Tambah Eskul Lain...</option>
                                <?php foreach ($master_ekskul_list as $mk): ?>
                                    <option value="<?= (int)$mk['id_ekskul']; ?>" data-nama="<?= erapor_h($mk['nama_ekskul']); ?>"><?= erapor_h($mk['nama_ekskul']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select class="ec-inp fc ec-add-ek-pred" style="height:34px;margin-bottom:0;font-size:12px;width:112px">
                                <option value="Baik">Baik</option>
                                <option value="Sangat Baik">Sangat Baik</option>
                                <option value="Cukup">Cukup</option>
                            </select>
                            <button type="button" class="ec-btn ec-add-ek-btn" data-sid="<?= $sid; ?>" style="height:34px;padding:0 12px;font-size:12px">+ Tambah</button>
                        </div>
                    <?php endif; ?>
                </div>

                <div>
                    <label style="font-size:12px;font-weight:700;display:block;margin-bottom:6px">🏆 Prestasi</label>
                    <input class="ec-inp fc" type="text" name="prestasi_1[<?= $sid; ?>]" value="<?= erapor_h($cat['prestasi_1'] ?? ''); ?>" placeholder="Jenis Prestasi 1 (opsional)">
                    <input class="ec-inp fc" type="text" name="prestasi_1_ket[<?= $sid; ?>]" value="<?= erapor_h($cat['prestasi_1_ket'] ?? ''); ?>" placeholder="Keterangan / Juara 1...">
                    <input class="ec-inp fc" type="text" name="prestasi_2[<?= $sid; ?>]" value="<?= erapor_h($cat['prestasi_2'] ?? ''); ?>" placeholder="Jenis Prestasi 2 (opsional)">
                    <input class="ec-inp fc" type="text" name="prestasi_2_ket[<?= $sid; ?>]" value="<?= erapor_h($cat['prestasi_2_ket'] ?? ''); ?>" placeholder="Keterangan / Juara 2...">
                </div>

                <div>
                    <label style="font-size:12px;font-weight:700;display:block;margin-bottom:6px">📝 Catatan Wali Kelas<?= $sem_num_snap === 2 ? ' &amp; Keputusan' : ''; ?></label>
                    <textarea class="ec-ta" name="catatan_wali[<?= $sid; ?>]" placeholder="Contoh: Terus tingkatkan semangat belajar dan kedisiplinan di sekolah."><?= erapor_h($cat['catatan_wali'] ?? ''); ?></textarea>
                    <?php if ($sem_num_snap === 2):
                        $curKep = trim((string)($cat['keputusan_naik'] ?? ''));
                        $kepOpts = ($tingkat_snap < 6)
                            ? [
                                '' => '-- Belum ditentukan / Ikuti Proses Akhir Tahun --',
                                'Naik ke Kelas ' . ($tingkat_snap + 1) => 'Naik ke Kelas ' . ($tingkat_snap + 1),
                                'Tinggal di Kelas ' . $tingkat_snap => 'Tinggal di Kelas ' . $tingkat_snap,
                              ]
                            : [
                                '' => '-- Belum ditentukan / Ikuti Proses Akhir Tahun --',
                                'Lulus' => 'Lulus (Tamat Belajar)',
                                'Tidak Lulus' => 'Tidak Lulus (Mengulang Kelas 6)',
                              ];
                        $matchedOpt = false;
                        foreach ($kepOpts as $ov => $ol) {
                            if (strcasecmp($curKep, $ov) === 0 || ($ov !== '' && strtoupper($curKep) === 'NAIK TINGKAT' && stripos($ov, 'Naik ke') === 0) || (strtoupper($curKep) === 'TIDAK NAIK' && stripos($ov, 'Tinggal di') === 0)) {
                                $matchedOpt = true;
                                break;
                            }
                        }
                    ?>
                        <select class="ec-inp fc" style="margin-top:6px" name="keputusan_naik[<?= $sid; ?>]">
                            <?php foreach ($kepOpts as $ov => $ol):
                                $isSel = ($curKep === $ov)
                                    || ($ov !== '' && strtoupper($curKep) === 'NAIK TINGKAT' && stripos($ov, 'Naik ke') === 0)
                                    || ($ov !== '' && strtoupper($curKep) === 'TIDAK NAIK' && stripos($ov, 'Tinggal di') === 0)
                                    || ($ov !== '' && strcasecmp($curKep, $ov) === 0);
                            ?>
                                <option value="<?= erapor_h($ov); ?>" <?= $isSel ? 'selected' : ''; ?>><?= erapor_h($ol); ?></option>
                            <?php endforeach; ?>
                            <?php if ($curKep !== '' && !$matchedOpt): ?>
                                <option value="<?= erapor_h($curKep); ?>" selected><?= erapor_h($curKep); ?></option>
                            <?php endif; ?>
                        </select>
                    <?php else: ?>
                        <div style="margin-top:6px;font-size:11.5px;opacity:0.75">ℹ️ Keputusan kenaikan kelas / kelulusan hanya aktif pada Semester Genap.</div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($kok_tema_list): ?>
            <div class="ec-kok-wrap">
                <?php foreach ($kok_tema_list as $kt):
                    $ktId = (int)$kt['id_tema'];
                    $krow = $kok_siswa_map[$sid][$ktId] ?? null;
                    $kDimSrc = ($krow !== null && trim((string)($krow['dimensi_profil'] ?? '')) !== '') ? $krow['dimensi_profil'] : ($kt['dimensi_profil'] ?? '');
                    $kDimSel = erapor_kok_split_dimensi($kDimSrc);
                    $kPred = mb_strtolower(trim((string)($krow['predikat'] ?? 'sangat baik')), 'UTF-8');
                    if (!isset($kok_cap_opts[$kPred])) $kPred = 'sangat baik';
                    $kDetRaw = !empty($krow['dimensi_detail']) ? json_decode((string)$krow['dimensi_detail'], true) : [];
                    if (!is_array($kDetRaw)) $kDetRaw = [];
                    $kKeg = array_map(fn($g) => (string)$g['nama_kegiatan'], $kok_kegiatan_map[$ktId] ?? []);
                    $kContoh = trim((string)($kt['deskripsi_contoh'] ?? ''));
                ?>
                <div class="ec-kok-item"
                     data-sid="<?= $sid; ?>"
                     data-tid="<?= $ktId; ?>"
                     data-tema="<?= erapor_h($kt['nama_tema']); ?>"
                     data-kegiatan="<?= erapor_h(json_encode(array_values($kKeg), JSON_UNESCAPED_UNICODE)); ?>">
                    <div class="ec-kok-item-head">
                        <div>
                            <div class="ec-kok-title">🌱 Kokurikuler — Tema: <?= erapor_h($kt['nama_tema']); ?></div>
                            <?php if ($kKeg || (int)($kt['alokasi_jp'] ?? 0) > 0): ?>
                                <div class="ec-kok-sub">
                                    <?= $kKeg ? 'Kegiatan: ' . erapor_h(implode(' · ', $kKeg)) : ''; ?>
                                    <?= (int)($kt['alokasi_jp'] ?? 0) > 0 ? ($kKeg ? ' — ' : '') . 'Alokasi ' . (int)$kt['alokasi_jp'] . ' JP/semester' : ''; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="ec-kok-ctrl">
                            <select class="ec-inp fc ec-kok-pred" style="height:34px;margin-bottom:0;width:auto;min-width:155px;font-size:12px">
                                <?php foreach ($kok_cap_opts as $ck => $cl): ?>
                                    <option value="<?= erapor_h($ck); ?>" <?= $kPred === $ck ? 'selected' : ''; ?>>Capaian: <?= erapor_h($cl); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="ec-btn ec-btn-kok ec-kok-gen" style="height:34px;padding:0 12px;font-size:12px">✨ Susun Narasi</button>
                        </div>
                    </div>
                    <div class="ec-kok-dims">
                        <?php foreach ($kok_dimensi_all as $dm):
                            $isChk = in_array($dm, $kDimSel, true);
                        ?>
                            <label class="ec-kok-chip">
                                <input type="checkbox" class="ec-kok-dim-chk" value="<?= erapor_h($dm); ?>" <?= $isChk ? 'checked' : ''; ?>>
                                <?= erapor_h($dm); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="ec-kok-details">
                        <?php foreach ($kok_dimensi_all as $dm):
                            $isChk = in_array($dm, $kDimSel, true);
                            $detRow = is_array($kDetRaw[$dm] ?? null) ? $kDetRaw[$dm] : [];
                            $detLvl = mb_strtolower(trim((string)($detRow['predikat'] ?? 'mahir')), 'UTF-8');
                            if (!isset($kok_lvl_opts[$detLvl])) $detLvl = 'mahir';
                            $detSub = trim((string)($detRow['subdimensi'] ?? ($kok_sub_defs[$dm] ?? 'subdimensi terkait')));
                        ?>
                        <div class="ec-kok-det-row" data-dim="<?= erapor_h($dm); ?>" style="<?= $isChk ? '' : 'display:none'; ?>">
                            <span class="ec-kok-det-lbl">Dimensi <?= erapor_h($dm); ?></span>
                            <select class="ec-inp fc ec-kok-dim-lvl" style="height:32px;margin-bottom:0;font-size:12px">
                                <?php foreach ($kok_lvl_opts as $lk => $ll): ?>
                                    <option value="<?= erapor_h($lk); ?>" <?= $detLvl === $lk ? 'selected' : ''; ?>><?= erapor_h($ll); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" class="ec-inp fc ec-kok-dim-sub" style="height:32px;margin-bottom:0;font-size:12px" maxlength="300"
                                   value="<?= erapor_h($detSub); ?>"
                                   placeholder="Subdimensi / fokus capaian...">
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <textarea class="ec-ta ec-kok-ta" name="kok[<?= $sid; ?>][<?= $ktId; ?>][deskripsi]" maxlength="2000"
                              data-contoh="<?= erapor_h($kContoh); ?>"
                              placeholder="<?= erapor_h($kContoh !== '' ? 'Contoh format rapor: ' . $kContoh : 'Narasi capaian kokurikuler yang dicetak pada rapor...'); ?>"><?= erapor_h($krow['deskripsi'] ?? ''); ?></textarea>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>
        <?php endforeach; ?>

        <div style="display:flex;justify-content:flex-end;margin:18px 0 28px">
            <button type="submit" class="ec-btn ec-btn-save">💾 Simpan Semua Kokurikuler, Ekskul, Absensi, Prestasi &amp; Catatan</button>
        </div>
    </form>
    <?php endif; ?>
</div>
</main>

<script src="/absensi_sd/assets/js/xlsx.full.min.js"></script>
<script>
(function () {
    const PRAMUKA_TEMPLATES = <?= json_encode(erapor_pramuka_templates(), JSON_UNESCAPED_UNICODE); ?>;
    function defaultEskulDesc(pred, namaEskul, pramTingkat) {
        const nm = String(namaEskul || 'ekstrakurikuler').trim();
        if (nm.toLowerCase().indexOf('pramuka') !== -1 && pramTingkat && PRAMUKA_TEMPLATES[pramTingkat] && PRAMUKA_TEMPLATES[pramTingkat][pred]) {
            return PRAMUKA_TEMPLATES[pramTingkat][pred];
        }
        if (pred === 'Sangat Baik') return 'Sangat aktif, disiplin, dan menunjukkan penguasaan keterampilan yang sangat baik dalam kegiatan ekstrakurikuler ' + nm + '.';
        if (pred === 'Cukup') return 'Cukup aktif mengikuti kegiatan ekstrakurikuler ' + nm + ', perlu meningkatkan kehadiran dan kedisiplinan latihan.';
        if (pred === 'Baik') return 'Aktif mengikuti latihan dan menunjukkan penguasaan keterampilan yang baik dalam kegiatan ekstrakurikuler ' + nm + '.';
        return '';
    }

    function wireEskulCardEvents(rowEl) {
        if (!rowEl || rowEl.dataset.wired) return;
        rowEl.dataset.wired = '1';
        const predSel = rowEl.querySelector('.ec-esk-pred');
        const ketInp  = rowEl.querySelector('.ec-esk-ket');
        const delBtn  = rowEl.querySelector('.ec-esk-del');
        const nm      = rowEl.getAttribute('data-ek-nama') || '';
        const listEl  = rowEl.closest('.ec-esk-list');
        const pramTkt = rowEl.getAttribute('data-pramuka-tingkat') || (listEl ? listEl.getAttribute('data-pramuka-tingkat') : '') || '';
        if (predSel && ketInp) {
            predSel.addEventListener('change', function () {
                const p = predSel.value;
                if (!p) return;
                ketInp.value = defaultEskulDesc(p, nm, pramTkt);
            });
        }
        if (delBtn) {
            delBtn.addEventListener('click', function () {
                if (rowEl.getAttribute('data-ek-unsaved') === '1') {
                    rowEl.remove();
                    return;
                }
                rowEl.setAttribute('data-ek-remove', '1');
                rowEl.style.display = 'none';
            });
        }
    }
    document.querySelectorAll('.ec-esk-item').forEach(wireEskulCardEvents);

    document.querySelectorAll('.ec-add-ek-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const box = btn.closest('.ec-esk-add');
            const col = box ? box.parentElement : null;
            const list = col ? col.querySelector('.ec-esk-list') : null;
            const selEk = box ? box.querySelector('.ec-add-ek-id') : null;
            const selPred = box ? box.querySelector('.ec-add-ek-pred') : null;
            if (!list || !selEk || !selEk.value) {
                if (window.showAppToast) window.showAppToast('Pilih ekstrakurikuler yang ingin ditambahkan terlebih dahulu.', 'info');
                return;
            }
            const opt = selEk.options[selEk.selectedIndex];
            const ekId = selEk.value;
            const ekNm = opt.getAttribute('data-nama') || opt.textContent.trim();
            const pred = selPred ? selPred.value : 'Baik';
            const pramTkt = list.getAttribute('data-pramuka-tingkat') || '';

            let existing = null;
            list.querySelectorAll('.ec-esk-item').forEach(function (item) {
                if ((item.getAttribute('data-ek-nama') || '').toLowerCase() === ekNm.toLowerCase()) {
                    existing = item;
                }
            });
            if (existing) {
                existing.style.display = '';
                existing.removeAttribute('data-ek-remove');
                const pSel = existing.querySelector('.ec-esk-pred');
                const kInp = existing.querySelector('.ec-esk-ket');
                if (pSel) pSel.value = pred;
                if (kInp) kInp.value = defaultEskulDesc(pred, ekNm, pramTkt);
                selEk.value = '';
                return;
            }

            const div = document.createElement('div');
            div.className = 'ec-esk-ro ec-esk-item';
            div.setAttribute('data-ek-id', ekId);
            div.setAttribute('data-ek-nama', ekNm);
            if (ekNm.toLowerCase().indexOf('pramuka') !== -1 && pramTkt) {
                div.setAttribute('data-pramuka-tingkat', pramTkt);
            }
            div.setAttribute('data-ek-unsaved', '1');
            div.innerHTML = '<div class="ec-esk-row-head">'
                + '<span><strong></strong></span>'
                + '<button type="button" class="ec-esk-del" title="Hapus ekskul ini">✕ Hapus</button>'
                + '</div>'
                + '<select class="ec-inp fc ec-esk-pred" style="height:34px;margin-bottom:5px">'
                + '<option value="Sangat Baik">Sangat Baik</option>'
                + '<option value="Baik">Baik</option>'
                + '<option value="Cukup">Cukup</option>'
                + '</select>'
                + '<input type="text" class="ec-inp fc ec-esk-ket" style="height:34px;margin-bottom:0" value="">';
            div.querySelector('strong').textContent = ekNm;
            div.querySelector('.ec-esk-pred').value = pred;
            div.querySelector('.ec-esk-ket').value = defaultEskulDesc(pred, ekNm, pramTkt);
            list.appendChild(div);
            wireEskulCardEvents(div);
            selEk.value = '';
        });
    });

    function isGenericPramukaText(val) {
        const s = String(val || '').replace(/\s+/g, ' ').trim().toLowerCase();
        if (!s) return true;
        return s.indexOf('dalam kegiatan ekstrakurikuler') !== -1 && (
            s.indexOf('aktif mengikuti latihan') === 0 ||
            s.indexOf('sangat aktif, disiplin') === 0 ||
            s.indexOf('cukup aktif mengikuti kegiatan ekstrakurikuler') === 0
        );
    }

    document.getElementById('btnFillPramukaBaik')?.addEventListener('click', function () {
        let filled = 0;
        document.querySelectorAll('.ec-esk-item').forEach(function (item) {
            const rawNm = item.getAttribute('data-ek-nama') || 'Pramuka';
            const nm = rawNm.toLowerCase();
            if (nm.indexOf('pramuka') === -1) return;
            const pSel = item.querySelector('.ec-esk-pred');
            const kInp = item.querySelector('.ec-esk-ket');
            const listEl = item.closest('.ec-esk-list');
            const pramTkt = item.getAttribute('data-pramuka-tingkat') || (listEl ? listEl.getAttribute('data-pramuka-tingkat') : '') || '';
            if (pSel && pSel.value === '') {
                pSel.value = 'Baik';
                if (kInp && (kInp.value.trim() === '' || isGenericPramukaText(kInp.value))) {
                    kInp.value = defaultEskulDesc('Baik', rawNm, pramTkt);
                }
                filled++;
            } else if (pSel && pSel.value !== '' && kInp && (kInp.value.trim() === '' || isGenericPramukaText(kInp.value))) {
                kInp.value = defaultEskulDesc(pSel.value, rawNm, pramTkt);
                filled++;
            }
        });
        if (window.showAppToast) {
            window.showAppToast(filled > 0 ? ('Deskripsi Pramuka sesuai golongan diperbarui untuk ' + filled + ' siswa. Klik Simpan untuk menyimpan ke Rapor.') : 'Seluruh siswa sudah memiliki deskripsi Pramuka sesuai golongan.', filled > 0 ? 'success' : 'info');
        }
    });

    const catForm = document.getElementById('catatanForm');
    const eskPayloadInp = document.getElementById('catatanEskPayload');
    const kokPayloadInp = document.getElementById('kokPayload');
    if (catForm && eskPayloadInp) {
        catForm.addEventListener('submit', function () {
            const out = {};
            document.querySelectorAll('.ec-esk-list[data-esk-sid]').forEach(function (list) {
                const sid = list.getAttribute('data-esk-sid');
                if (!sid) return;
                const rows = [];
                list.querySelectorAll('.ec-esk-item').forEach(function (item) {
                    const isRemoved = item.getAttribute('data-ek-remove') === '1';
                    const pSel = item.querySelector('.ec-esk-pred');
                    const kInp = item.querySelector('.ec-esk-ket');
                    const pred = pSel ? pSel.value : '';
                    if (!isRemoved && !pred) return;
                    rows.push({
                        id_ekskul: parseInt(item.getAttribute('data-ek-id') || '0', 10) || 0,
                        nama: item.getAttribute('data-ek-nama') || '',
                        predikat: pred,
                        keterangan: kInp ? kInp.value : '',
                        remove: isRemoved ? 1 : 0
                    });
                });
                if (rows.length) out[sid] = rows;
            });
            eskPayloadInp.value = JSON.stringify(out);

            if (kokPayloadInp) {
                const kokOut = {};
                document.querySelectorAll('.ec-kok-item[data-sid][data-tid]').forEach(function (box) {
                    const sid = box.getAttribute('data-sid');
                    const tid = box.getAttribute('data-tid');
                    if (!sid || !tid) return;
                    const predSel = box.querySelector('.ec-kok-pred');
                    const ta = box.querySelector('.ec-kok-ta');
                    const dims = [];
                    const det = {};
                    box.querySelectorAll('.ec-kok-dim-chk').forEach(function (chk) {
                        if (!chk.checked) return;
                        const dm = chk.value;
                        dims.push(dm);
                        const row = Array.from(box.querySelectorAll('.ec-kok-det-row')).find(function (r) {
                            return r.getAttribute('data-dim') === dm;
                        });
                        if (row) {
                            const lvlEl = row.querySelector('.ec-kok-dim-lvl');
                            const subEl = row.querySelector('.ec-kok-dim-sub');
                            det[dm] = {
                                predikat: lvlEl ? lvlEl.value : 'mahir',
                                subdimensi: subEl ? subEl.value.trim() : ''
                            };
                        }
                    });
                    if (!kokOut[sid]) kokOut[sid] = {};
                    kokOut[sid][tid] = {
                        predikat: predSel ? predSel.value : 'sangat baik',
                        dimensi: dims,
                        dimensi_detail: det,
                        deskripsi: ta ? ta.value : ''
                    };
                });
                kokPayloadInp.value = JSON.stringify(kokOut);
            }
        });
    }
    document.querySelectorAll('.abs-inp').forEach(function (inp) {
        inp.addEventListener('input', function () {
            const sid = inp.getAttribute('data-sid');
            const kind = inp.getAttribute('data-kind');
            const badge = document.getElementById('badge-' + kind + '-' + sid);
            if (badge) {
                const label = kind === 'sakit' ? 'Sakit' : (kind === 'izin' ? 'Izin' : 'Alfa');
                badge.textContent = label + ': ' + (parseInt(inp.value, 10) || 0);
            }
            const manInp = document.getElementById('absen-manual-' + sid);
            const manBadge = document.getElementById('absen-mode-badge-' + sid);
            if (manInp) manInp.value = '1';
            if (manBadge) {
                manBadge.className = 'st-badge izin';
                manBadge.textContent = 'Manual';
            }
        });
    });

    const btnDefCat = document.getElementById('btnFillDefaultCat');
    if (btnDefCat) {
        btnDefCat.addEventListener('click', function () {
            let filled = 0;
            document.querySelectorAll('textarea[name^="catatan_wali["]').forEach(function (ta) {
                if (ta.value.trim() === '') {
                    ta.value = 'Terus tingkatkan semangat belajar, kedisiplinan, dan keaktifan di sekolah.';
                    filled++;
                }
            });
            if (window.showAppToast) {
                window.showAppToast(filled > 0 ? ('Catatan default diisi ke ' + filled + ' siswa.') : 'Seluruh siswa sudah memiliki catatan wali.', filled > 0 ? 'success' : 'info');
            }
        });
    }

    function kokDimPhrase(dim) {
        return String(dim || '').trim().toLowerCase().replace(/tuhan yang maha esa/g, 'Tuhan Yang Maha Esa');
    }

    function buildKokNarasi(box) {
        const predSel = box.querySelector('.ec-kok-pred');
        const cap = predSel ? predSel.value : 'sangat baik';
        let kegArr = [];
        try { kegArr = JSON.parse(box.getAttribute('data-kegiatan') || '[]'); } catch (e) { kegArr = []; }
        const tema = (box.getAttribute('data-tema') || '').trim();
        const kegTxt = (Array.isArray(kegArr) && kegArr.length)
            ? kegArr.join(', ')
            : (tema !== '' ? tema : 'pembelajaran kokurikuler');
        const lines = [
            'Pada semester ini, ananda menunjukkan capaian yang ' + cap + ' dalam penguatan profil lulusan, yang ditunjukkan melalui kegiatan kokurikuler ' + kegTxt.replace(/\.+$/, '') + '.'
        ];
        box.querySelectorAll('.ec-kok-dim-chk').forEach(function (chk) {
            if (!chk.checked) return;
            const dm = chk.value;
            const row = Array.from(box.querySelectorAll('.ec-kok-det-row')).find(function (r) {
                return r.getAttribute('data-dim') === dm;
            });
            const lvl = row && row.querySelector('.ec-kok-dim-lvl') ? row.querySelector('.ec-kok-dim-lvl').value : 'mahir';
            let sub = row && row.querySelector('.ec-kok-dim-sub') ? row.querySelector('.ec-kok-dim-sub').value.trim() : '';
            if (!sub) sub = 'subdimensi terkait';
            lines.push('Pada dimensi ' + kokDimPhrase(dm) + ', ananda ' + lvl + ' dalam ' + sub.replace(/\.+$/, '') + '.');
        });
        return lines.join('\n');
    }

    document.querySelectorAll('.ec-kok-item').forEach(function (box) {
        box.querySelectorAll('.ec-kok-dim-chk').forEach(function (chk) {
            chk.addEventListener('change', function () {
                const dm = chk.value;
                const row = Array.from(box.querySelectorAll('.ec-kok-det-row')).find(function (r) {
                    return r.getAttribute('data-dim') === dm;
                });
                if (row) row.style.display = chk.checked ? '' : 'none';
            });
        });
        const genBtn = box.querySelector('.ec-kok-gen');
        const ta = box.querySelector('.ec-kok-ta');
        if (genBtn && ta) {
            genBtn.addEventListener('click', function () {
                ta.value = buildKokNarasi(box);
            });
        }
    });

    const btnKokContoh = document.getElementById('btnFillKokContoh');
    if (btnKokContoh) {
        btnKokContoh.addEventListener('click', function () {
            let filled = 0;
            document.querySelectorAll('.ec-kok-item').forEach(function (box) {
                const ta = box.querySelector('.ec-kok-ta');
                if (ta && ta.value.trim() === '') {
                    ta.value = buildKokNarasi(box);
                    filled++;
                }
            });
            if (window.showAppToast) {
                window.showAppToast(filled > 0 ? ('Narasi kokurikuler format rapor disusun ke ' + filled + ' kolom. Sesuaikan bila perlu lalu klik Simpan.') : 'Seluruh deskripsi kokurikuler sudah terisi.', filled > 0 ? 'success' : 'info');
            }
        });
    }

    const kokTemaPresets = <?= json_encode($kok_tema_presets, JSON_UNESCAPED_UNICODE); ?>;
    const presetSel = document.getElementById('kokTemaPreset');
    const namaTemaInp = document.getElementById('kokNamaTema');
    const jpInp = document.getElementById('kokAlokasiJp');
    const kegAwalTa = document.getElementById('kokKegiatanAwal');
    const contohTa = document.getElementById('kokDeskripsiContoh');
    if (presetSel && namaTemaInp) {
        presetSel.addEventListener('change', function () {
            const key = presetSel.value;
            if (key === '__custom__') {
                namaTemaInp.value = '';
                if (jpInp) jpInp.value = '';
                if (kegAwalTa) kegAwalTa.value = '';
                if (contohTa) contohTa.value = '';
                document.querySelectorAll('.ec-kok-add-dim').forEach(function (chk) { chk.checked = false; });
                namaTemaInp.focus();
                return;
            }
            const p = kokTemaPresets && kokTemaPresets[key] ? kokTemaPresets[key] : null;
            if (!p) return;
            namaTemaInp.value = p.nama_tema || '';
            if (jpInp) jpInp.value = p.alokasi_jp || '';
            if (kegAwalTa) kegAwalTa.value = Array.isArray(p.kegiatan) ? p.kegiatan.join('\n') : '';
            if (contohTa) contohTa.value = p.deskripsi_contoh || '';
            const picked = Array.isArray(p.dimensi) ? p.dimensi : [];
            document.querySelectorAll('.ec-kok-add-dim').forEach(function (chk) {
                chk.checked = picked.indexOf(chk.value) !== -1;
            });
        });
        namaTemaInp.addEventListener('input', function () {
            const key = presetSel.value;
            const p = kokTemaPresets && kokTemaPresets[key] ? kokTemaPresets[key] : null;
            if (p && namaTemaInp.value.trim() !== String(p.nama_tema || '').trim()) {
                presetSel.value = '__custom__';
            }
        });
    }

    const klsName = <?= json_encode((string)($kelas_terpilih['nama_kelas'] ?? 'Kelas')); ?>;
    const semName = <?= json_encode((string)($periode['semester'] ?? 'Semester')); ?>;

    function getVal(name) {
        const el = document.querySelector('[name="' + name + '"]');
        return el ? el.value : '';
    }
    function setVal(name, val) {
        const el = document.querySelector('[name="' + name + '"]');
        if (!el) return;
        if (el.tagName === 'SELECT') {
            const raw = String(val || '').trim();
            let matched = false;
            for (let i = 0; i < el.options.length; i++) {
                if (el.options[i].value.toLowerCase() === raw.toLowerCase()) {
                    el.selectedIndex = i;
                    matched = true;
                    break;
                }
            }
            if (!matched && raw !== '') {
                const opt = document.createElement('option');
                opt.value = raw;
                opt.textContent = raw;
                el.appendChild(opt);
                el.value = raw;
            } else if (!matched) {
                el.selectedIndex = 0;
            }
        } else {
            el.value = val;
        }
        if (el.classList.contains('abs-inp')) el.dispatchEvent(new Event('input'));
    }

    const dlBtn = document.getElementById('btnDlCatatanXlsx');
    if (dlBtn) {
        dlBtn.addEventListener('click', function () {
            if (typeof XLSX === 'undefined') { alert('Library SheetJS belum termuat.'); return; }
            const hdr = ['No', 'NIS', 'Nama Siswa', 'Sakit', 'Izin', 'Alfa', 'Prestasi', 'Catatan Wali Kelas', 'Keputusan'];
            const aoa = [hdr];
            document.querySelectorAll('#absenInputTable tbody tr').forEach(function (tr, i) {
                const sid  = tr.getAttribute('data-sid');
                const nis  = tr.getAttribute('data-nis');
                const nama = tr.getAttribute('data-nama');
                const p1 = getVal('prestasi_1[' + sid + ']');
                const p1k = getVal('prestasi_1_ket[' + sid + ']');
                const pres = p1 ? (p1 + (p1k ? ' (' + p1k + ')' : '')) : '';

                aoa.push([
                    i + 1, nis, nama,
                    parseInt(getVal('sakit[' + sid + ']'), 10) || 0,
                    parseInt(getVal('izin[' + sid + ']'), 10) || 0,
                    parseInt(getVal('alpa[' + sid + ']'), 10) || 0,
                    pres,
                    getVal('catatan_wali[' + sid + ']'),
                    getVal('keputusan_naik[' + sid + ']')
                ]);
            });

            const ws = XLSX.utils.aoa_to_sheet(aoa);
            ws['!cols'] = [
                { wch: 5 }, { wch: 14 }, { wch: 28 }, { wch: 8 }, { wch: 8 }, { wch: 8 },
                { wch: 26 }, { wch: 42 }, { wch: 24 }
            ];
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Absensi & Catatan');
            const safeKls = klsName.replace(/[^A-Za-z0-9_-]+/g, '_');
            const safeSem = semName.replace(/[^A-Za-z0-9_-]+/g, '_');
            XLSX.writeFile(wb, 'Template_Absensi_Catatan_' + safeKls + '_' + safeSem + '.xlsx');
            if (window.showAppToast) window.showAppToast('Template Excel Absensi & Catatan berhasil diunduh.', 'success');
        });
    }

    const impBtn = document.getElementById('btnImportCatatanXlsx');
    const impFile = document.getElementById('catatanExcelFile');
    if (impBtn && impFile) {
        impBtn.addEventListener('click', function () {
            if (!impFile.files || !impFile.files[0]) {
                if (window.showAppToast) window.showAppToast('Pilih file Excel (.xlsx / .xls) terlebih dahulu.', 'error');
                return;
            }
            if (typeof XLSX === 'undefined') {
                if (window.showAppToast) window.showAppToast('Library Excel belum termuat. Muat ulang halaman.', 'error');
                return;
            }
            const origBtnHtml = impBtn.innerHTML;
            impBtn.disabled = true;
            impBtn.textContent = '⏳ Membaca Excel...';
            const resetImpBtn = function () {
                impBtn.disabled = false;
                impBtn.innerHTML = origBtnHtml;
                impFile.value = '';
            };
            const reader = new FileReader();
            reader.onerror = function () {
                resetImpBtn();
                if (window.showAppToast) window.showAppToast('File Excel gagal dibaca.', 'error');
            };
            reader.onload = function (ev) {
                try {
                    const wb = XLSX.read(new Uint8Array(ev.target.result), { type: 'array' });
                    if (!wb || !wb.SheetNames || !wb.SheetNames.length || !wb.Sheets[wb.SheetNames[0]]) {
                        if (window.showAppToast) window.showAppToast('File Excel tidak memiliki lembar data yang valid.', 'error');
                        resetImpBtn();
                        return;
                    }
                    const rows = XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]], { defval: '' });
                    if (!rows.length) {
                        if (window.showAppToast) window.showAppToast('File Excel kosong.', 'error');
                        resetImpBtn();
                        return;
                    }

                    const byNis = {}, byNama = {};
                    document.querySelectorAll('#absenInputTable tbody tr').forEach(function (tr) {
                        const sid = tr.getAttribute('data-sid');
                        const ns = (tr.getAttribute('data-nis') || '').trim().toLowerCase();
                        const nm = (tr.getAttribute('data-nama') || '').trim().toLowerCase();
                        if (ns && ns !== '-') byNis[ns] = sid;
                        if (nm) byNama[nm] = sid;
                    });

                    let matched = 0;
                    rows.forEach(function (obj) {
                        const norm = {};
                        Object.keys(obj).forEach(function (k) { norm[String(k).trim().toLowerCase()] = obj[k]; });
                        const nisV = String(norm['nis'] ?? '').trim().toLowerCase();
                        const nmV  = String(norm['nama siswa'] ?? norm['nama'] ?? '').trim().toLowerCase();
                        const sid = (nisV && byNis[nisV]) ? byNis[nisV] : (nmV && byNama[nmV] ? byNama[nmV] : null);
                        if (!sid) return;

                        if (norm['sakit'] !== undefined && norm['sakit'] !== '') setVal('sakit[' + sid + ']', Math.max(0, parseInt(norm['sakit'], 10) || 0));
                        if (norm['izin'] !== undefined && norm['izin'] !== '')   setVal('izin[' + sid + ']', Math.max(0, parseInt(norm['izin'], 10) || 0));
                        if (norm['alfa'] !== undefined && norm['alfa'] !== '')   setVal('alpa[' + sid + ']', Math.max(0, parseInt(norm['alfa'], 10) || 0));
                        else if (norm['alpa'] !== undefined && norm['alpa'] !== '') setVal('alpa[' + sid + ']', Math.max(0, parseInt(norm['alpa'], 10) || 0));

                        if (norm['prestasi'] !== undefined) {
                            const pv = String(norm['prestasi']).trim();
                            const m = pv.match(/^(.+?)\s*\((.+)\)$/);
                            if (m) { setVal('prestasi_1[' + sid + ']', m[1].trim()); setVal('prestasi_1_ket[' + sid + ']', m[2].trim()); }
                            else { setVal('prestasi_1[' + sid + ']', pv); }
                        }
                        if (norm['catatan wali kelas'] !== undefined) setVal('catatan_wali[' + sid + ']', String(norm['catatan wali kelas']).trim());
                        if (norm['keputusan'] !== undefined) setVal('keputusan_naik[' + sid + ']', String(norm['keputusan']).trim());
                        matched++;
                    });

                    if (window.showAppToast) {
                        if (matched > 0) {
                            window.showAppToast(matched + ' siswa dimuat dari Excel! Klik tombol Simpan di bawah untuk menyimpan ke database.', 'success');
                        } else {
                            window.showAppToast('Tidak ada siswa yang cocok! Gunakan Template Excel kelas ini (kolom NIS / Nama Siswa).', 'error');
                        }
                    }
                    resetImpBtn();
                } catch (err) {
                    resetImpBtn();
                    if (window.showAppToast) window.showAppToast('Format file Excel tidak dikenali atau rusak.', 'error');
                }
            };
            reader.readAsArrayBuffer(impFile.files[0]);
        });
    }
})();
</script>
</body>
</html>
