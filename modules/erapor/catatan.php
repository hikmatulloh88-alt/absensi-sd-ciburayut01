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

/* Siswa */
$siswa_list = [];
if ($id_kelas > 0) {
    try {
        $qs = @mysqli_query($koneksi, "SELECT id_siswa, nis, nisn, nama_siswa FROM siswa WHERE status_siswa='Aktif' AND $sch_s_cond AND id_kelas = $id_kelas ORDER BY nama_siswa ASC");
        if ($qs) while ($r = mysqli_fetch_assoc($qs)) $siswa_list[] = $r;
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

        $st_chk_pram = mysqli_prepare($koneksi, "SELECT 1 FROM erapor_ekskul WHERE $sch_s_cond AND id_siswa=? AND id_tahun_ajaran IN ($ta_ids_cat) AND LOWER(nama_ekskul) LIKE '%pramuka%' LIMIT 1");
        $st_ins_pram = mysqli_prepare($koneksi, "INSERT INTO erapor_ekskul (school_id, id_siswa, id_tahun_ajaran, id_kelas, tahun_ajaran, tingkat_kelas, semester, id_ekskul, nama_ekskul, predikat, keterangan) VALUES ($school_id, ?, ?, ?, ?, ?, ?, ?, 'Pramuka', 'Baik', 'Aktif mengikuti latihan dan menunjukkan penguasaan keterampilan yang baik dalam kegiatan ekstrakurikuler Pramuka.')");
        foreach ($siswa_list as $sw) {
            $sid = (int)$sw['id_siswa'];
            $has_p = false;
            if ($st_chk_pram) {
                mysqli_stmt_bind_param($st_chk_pram, 'i', $sid);
                mysqli_stmt_execute($st_chk_pram);
                $rp_chk = mysqli_stmt_get_result($st_chk_pram);
                $has_p = ($rp_chk && mysqli_num_rows($rp_chk) > 0);
            }
            if (!$has_p && $st_ins_pram) {
                mysqli_stmt_bind_param($st_ins_pram, 'iiisiii', $sid, $id_tahun, $id_kelas, $ta_str_snap, $tingkat_snap, $sem_num_snap, $pramuka_id);
                if (mysqli_stmt_execute($st_ins_pram)) $synced_cnt++;
            }
        }
        if ($st_chk_pram) mysqli_stmt_close($st_chk_pram);
        if ($st_ins_pram) mysqli_stmt_close($st_ins_pram);

        $st_chk_eks = mysqli_prepare($koneksi, "SELECT 1 FROM erapor_ekskul WHERE $sch_s_cond AND id_siswa=? AND id_tahun_ajaran IN ($ta_ids_cat) AND (id_ekskul=? OR LOWER(TRIM(nama_ekskul)) = LOWER(TRIM(?))) LIMIT 1");
        $st_ins_eks = mysqli_prepare($koneksi, "INSERT INTO erapor_ekskul (school_id, id_siswa, id_tahun_ajaran, id_kelas, tahun_ajaran, tingkat_kelas, semester, id_ekskul, nama_ekskul, predikat, keterangan) VALUES ($school_id, ?, ?, ?, ?, ?, ?, ?, ?, 'Baik', 'Aktif mengikuti latihan dan menunjukkan penguasaan keterampilan yang baik dalam kegiatan ekstrakurikuler.')");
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
                $enm = mb_substr(trim((string)$ag['nama_ekskul']), 0, 100);
                $has_e = false;
                if ($st_chk_eks) {
                    mysqli_stmt_bind_param($st_chk_eks, 'iis', $sid, $eid, $enm);
                    mysqli_stmt_execute($st_chk_eks);
                    $re_chk = mysqli_stmt_get_result($st_chk_eks);
                    $has_e = ($re_chk && mysqli_num_rows($re_chk) > 0);
                }
                if (!$has_e && $st_ins_eks && $enm !== '') {
                    mysqli_stmt_bind_param($st_ins_eks, 'iiisiiis', $sid, $id_tahun, $id_kelas, $ta_str_snap, $tingkat_snap, $sem_num_snap, $eid, $enm);
                    if (mysqli_stmt_execute($st_ins_eks)) $synced_cnt++;
                }
            }
        }
        if ($st_chk_eks) mysqli_stmt_close($st_chk_eks);
        if ($st_ins_eks) mysqli_stmt_close($st_ins_eks);

        mysqli_commit($koneksi);
        $pesan = 'Nilai Ekstrakurikuler berhasil disinkronkan dari data Guru Eskul (' . $synced_cnt . ' entri baru ditambahkan).';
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

            $saved = 0;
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
            }
            mysqli_commit($koneksi);
            if ($st_cat) mysqli_stmt_close($st_cat);

            $pesan = "Berhasil menyimpan Absensi, Prestasi, & Catatan Wali Kelas untuk $saved siswa.";
            $tipe = 'success';
        } catch (Throwable $e) {
            @mysqli_rollback($koneksi);
            if ($st_cat) @mysqli_stmt_close($st_cat);
            error_log('[erapor/catatan simpan_catatan] ' . $e->getMessage());
            $pesan = 'Terjadi kendala saat menyimpan catatan wali. Pastikan panjang teks tidak melebihi batas dan coba lagi.';
            $tipe = 'error';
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
        $qe = @mysqli_query($koneksi, "SELECT * FROM erapor_ekskul WHERE $sch_s_cond AND id_tahun_ajaran IN ($ta_ids_cat) AND id_siswa IN ($ids) ORDER BY (CASE WHEN LOWER(nama_ekskul) LIKE '%pramuka%' THEN 0 ELSE 1 END), nama_ekskul ASC");
        if ($qe) while ($r = mysqli_fetch_assoc($qe)) $ekskul_map[(int)$r['id_siswa']][] = $r;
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
.ec-esk-ro { padding: 9px 12px; border-radius: 12px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.25)); margin-bottom: 7px; font-size: 12.5px; background: rgba(148,163,184,0.08); }
@media (max-width: 1020px) { .ec-filters, .ec-grid-3 { grid-template-columns: 1fr; } }
</style>

<main class="main-content">
<div class="ec-wrap">
    <div class="ec-head">
        <div>
            <h1>📝 Catatan Wali, Prestasi &amp; Absensi Rapor</h1>
            <p>Nilai Ekstrakurikuler ditarik otomatis dari inputan Guru Eskul. Wali kelas cukup fokus pada Absensi, Prestasi, &amp; Catatan.</p>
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

        <!-- Ringkasan Ketidakhadiran Editable (Auto Harian vs Manual Rapor) -->
        <section class="ec-card glass">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px">
                <div>
                    <h2 style="margin:0;font-size:17px">📊 Ringkasan Ketidakhadiran Rapor (Auto Harian / Manual)</h2>
                    <small>Mode <strong>Auto Harian</strong> selalu menarik absensi harian terbaru secara otomatis; ubah angka untuk beralih ke <strong>Manual</strong>.</small>
                </div>
                <button type="button" class="ec-btn" id="btnFillDefaultCat" style="height:36px;font-size:12.5px;background:linear-gradient(135deg,#8b5cf6,#6366f1)">✨ Isi Catatan Default yang Kosong</button>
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
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                        <label style="font-size:12px;font-weight:700">🏅 Ekstrakurikuler (Otomatis dari Guru Eskul)</label>
                        <a href="../ekstrakurikuler/nilai.php" style="font-size:11.5px;font-weight:700;text-decoration:none;color:var(--play-accent,#2563eb)">Input Nilai Eskul →</a>
                    </div>
                    <?php if (!$has_pramuka): ?>
                        <div class="ec-esk-ro" style="border-style:dashed">
                            <strong>Pramuka (Wajib)</strong> · <span class="st-badge izin">Belum Dinilai Guru Eskul</span>
                            <div style="margin-top:3px;font-size:11.5px">Silakan isi nilai melalui menu Input Nilai Eskul atau klik Sinkron Nilai Eskul.</div>
                        </div>
                    <?php endif; ?>
                    <?php foreach ($eks as $ek): ?>
                        <div class="ec-esk-ro">
                            <strong><?= erapor_h($ek['nama_ekskul']); ?></strong> · <span class="st-badge hadir"><?= erapor_h($ek['predikat']); ?></span>
                            <?php if (!empty($ek['keterangan'])): ?>
                                <div style="margin-top:3px;font-size:11.5px"><?= erapor_h($ek['keterangan']); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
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
        </section>
        <?php endforeach; ?>

        <div style="display:flex;justify-content:flex-end;margin:18px 0 28px">
            <button type="submit" class="ec-btn ec-btn-save">💾 Simpan Semua Absensi, Prestasi &amp; Catatan</button>
        </div>
    </form>
    <?php endif; ?>
</div>
</main>

<script src="/absensi_sd/assets/js/xlsx.full.min.js"></script>
<script>
(function () {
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
