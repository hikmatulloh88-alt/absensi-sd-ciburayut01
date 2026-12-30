<?php
require_once __DIR__ . "/config/auth.php";
wajib_login();

require_once __DIR__ . "/config/database.php";
if (isset($koneksi) && $koneksi instanceof mysqli && !function_exists('app_current_school')) {
    $_sb_idx = __DIR__ . "/config/schema_bootstrap.php";
    if (is_file($_sb_idx)) { require_once $_sb_idx; }
}
$_ta_cfg_idx = __DIR__ . "/config/tahun_ajaran.php";
if (is_file($_ta_cfg_idx)) { require_once $_ta_cfg_idx; }
$_pram_hlp_idx = __DIR__ . "/includes/pramuka_helper.php";
if (is_file($_pram_hlp_idx)) { require_once $_pram_hlp_idx; }

$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school')) ? app_current_school($koneksi) : ['id' => 1, 'nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN Ciburayut 01', 'tagline_aplikasi' => 'Sistem Informasi Cerdas Administrasi & Buku Induk'];
$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$menu_aktif = "dashboard";
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . " — " . ($school_ctx['nama_sekolah'] ?? 'SDN Ciburayut 01');

$user_nama = $_SESSION['nama'] ?? $_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'Pengguna';
$user_role = $_SESSION['role'] ?? '';

function dash_safe_count(mysqli $db, string $table, string $where = '', int $schoolId = 1): int
{
    try {
        $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        if ($safeTable === '') return 0;
        $escTable = mysqli_real_escape_string($db, $safeTable);
        $chk = @mysqli_query($db, "SHOW TABLES LIKE '$escTable'");
        if (!$chk || mysqli_num_rows($chk) === 0) {
            return 0;
        }
        $colChk = @mysqli_query($db, "SHOW COLUMNS FROM `$safeTable` LIKE 'school_id'");
        $hasSch = ($colChk && mysqli_num_rows($colChk) > 0);
        $clauses = [];
        if ($hasSch) {
            $clauses[] = "school_id = " . (int)$schoolId;
        }
        if ($where !== '') {
            $clauses[] = "($where)";
        }
        $sql = "SELECT COUNT(*) AS total FROM `$safeTable`" . ($clauses ? " WHERE " . implode(' AND ', $clauses) : '');
        $res = @mysqli_query($db, $sql);
        if ($res && ($row = mysqli_fetch_assoc($res))) {
            return (int)($row['total'] ?? 0);
        }
    } catch (Throwable $e) {
        return 0;
    }
    return 0;
}

$total_siswa = 0;
$total_guru = 0;
$hadir_hari_ini = 0;
$izin_hari_ini = 0;
$sakit_hari_ini = 0;
$terlambat_hari_ini = 0;
$alpa_hari_ini = 0;
$belum_absen = 0;

if (isset($koneksi) && $koneksi instanceof mysqli) {
    $total_siswa = dash_safe_count($koneksi, 'siswa', "status_siswa = 'Aktif'", $school_id);
    if ($total_siswa === 0) {
        $total_siswa = dash_safe_count($koneksi, 'siswa', '', $school_id);
    }
    $total_guru = dash_safe_count($koneksi, 'guru', '', $school_id);

    $today = date('Y-m-d');
    $absensi_table = null;
    try {
        foreach (['absensi_siswa', 'absensi'] as $cand) {
            $chk = @mysqli_query($db = $koneksi, "SHOW TABLES LIKE '$cand'");
            if ($chk && mysqli_num_rows($chk) > 0) {
                $absensi_table = $cand;
                break;
            }
        }
    } catch (Throwable $e) {
        $absensi_table = null;
    }
    if ($absensi_table !== null) {
        $hadir_hari_ini     = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('hadir','h')", $school_id);
        $izin_hari_ini      = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('izin','i')", $school_id);
        $sakit_hari_ini     = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('sakit','s')", $school_id);
        $terlambat_hari_ini = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('terlambat','telat')", $school_id);
        $alpa_hari_ini      = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('alpa','alpha','a')", $school_id);
        $sudah_absen = $hadir_hari_ini + $izin_hari_ini + $sakit_hari_ini + $terlambat_hari_ini + $alpa_hari_ini;
        $belum_absen = max(0, $total_siswa - $sudah_absen);
    } else {
        $belum_absen = $total_siswa;
    }
}

/* Statistik Golongan Pramuka (Pra Siaga, Siaga, Penggalang) & Semua Ekstrakurikuler */
$dash_tbl_cache = [];
$dash_tbl_meta = static function (mysqli $db, string $tbl) use (&$dash_tbl_cache): array {
    if (isset($dash_tbl_cache[$tbl])) return $dash_tbl_cache[$tbl];
    $safe = preg_replace('/[^a-zA-Z0-9_]/', '', $tbl);
    $meta = ['exists' => false, 'has_school' => false];
    if ($safe === '') return $dash_tbl_cache[$tbl] = $meta;
    try {
        $esc = mysqli_real_escape_string($db, $safe);
        $qt = @mysqli_query($db, "SHOW TABLES LIKE '$esc'");
        if ($qt && mysqli_num_rows($qt) > 0) {
            $meta['exists'] = true;
            $qc = @mysqli_query($db, "SHOW COLUMNS FROM `$safe` LIKE 'school_id'");
            $meta['has_school'] = ($qc && mysqli_num_rows($qc) > 0);
        }
    } catch (Throwable $e) {
    }
    return $dash_tbl_cache[$tbl] = $meta;
};

$ta_dash = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('ta_aktif')) ? ta_aktif($koneksi) : null;
$ta_id_now = (int)($ta_dash['id_tahun_ajaran'] ?? 0);
$ta_str_now = trim((string)($ta_dash['tahun_ajaran'] ?? ''));
$ta_sem_now = trim((string)($ta_dash['semester'] ?? ''));
$ta_match_ids = $ta_id_now > 0 ? [$ta_id_now] : [];
if (isset($koneksi) && $koneksi instanceof mysqli && $ta_str_now !== '') {
    try {
        $stTa = @mysqli_prepare($koneksi, "SELECT id_tahun_ajaran FROM tahun_ajaran WHERE TRIM(tahun_ajaran) = TRIM(?)");
        if ($stTa) {
            mysqli_stmt_bind_param($stTa, 's', $ta_str_now);
            mysqli_stmt_execute($stTa);
            $rTa = mysqli_stmt_get_result($stTa);
            if ($rTa) {
                while ($rowTa = mysqli_fetch_assoc($rTa)) {
                    $tid = (int)($rowTa['id_tahun_ajaran'] ?? 0);
                    if ($tid > 0 && !in_array($tid, $ta_match_ids, true)) $ta_match_ids[] = $tid;
                }
            }
            mysqli_stmt_close($stTa);
        }
    } catch (Throwable $e) {
    }
}
$ta_ids_csv = $ta_match_ids ? implode(',', array_map('intval', $ta_match_ids)) : '';

$pram_ref_date = date('Y-m-d');
$pram_stats = [
    'Pra Siaga'  => ['label' => 'Pra Siaga',  'rentang' => '< 7 tahun',   'total' => 0, 'l' => 0, 'p' => 0, 'fallback' => 0, 'icon' => '🌱', 'slug' => 'prasiaga'],
    'Siaga'      => ['label' => 'Siaga',      'rentang' => '7–10 tahun',  'total' => 0, 'l' => 0, 'p' => 0, 'fallback' => 0, 'icon' => '⚜️', 'slug' => 'siaga'],
    'Penggalang' => ['label' => 'Penggalang', 'rentang' => '≥ 11 tahun',  'total' => 0, 'l' => 0, 'p' => 0, 'fallback' => 0, 'icon' => '🏕️', 'slug' => 'penggalang'],
];
$pram_total_siswa = 0;
$pram_fallback_total = 0;
$active_siswa_map = [];
$eskul_stats = [];
$pramuka_eskul_id = 0;

if (isset($koneksi) && $koneksi instanceof mysqli) {
    /* Tanggal acuan golongan Pramuka (samakan dengan setting e-Rapor aktif jika ada) */
    $mSet = $dash_tbl_meta($koneksi, 'erapor_setting');
    if ($mSet['exists'] && $ta_id_now > 0) {
        try {
            $schSet = $mSet['has_school'] ? "AND school_id = $school_id" : '';
            $qRef = @mysqli_query($koneksi, "SELECT tanggal_rapor FROM erapor_setting WHERE id_tahun_ajaran = $ta_id_now $schSet ORDER BY id_setting DESC LIMIT 1");
            if ($qRef && ($rRef = mysqli_fetch_assoc($qRef))) {
                $dtRef = trim((string)($rRef['tanggal_rapor'] ?? ''));
                if ($dtRef !== '' && $dtRef !== '0000-00-00') $pram_ref_date = $dtRef;
            }
        } catch (Throwable $e) {
        }
    }

    /* Muat siswa aktif + hitung distribusi Pra Siaga, Siaga, Penggalang */
    $mSis = $dash_tbl_meta($koneksi, 'siswa');
    $mKls = $dash_tbl_meta($koneksi, 'kelas');
    if ($mSis['exists']) {
        try {
            $schSis = $mSis['has_school'] ? "s.school_id = $school_id" : "1=1";
            $joinKls = $mKls['exists'] ? "LEFT JOIN kelas k ON k.id_kelas = s.id_kelas" : "";
            $colTkt = $mKls['exists'] ? "COALESCE(k.tingkat, 0)" : "0";
            $qSw = @mysqli_query(
                $koneksi,
                "SELECT s.id_siswa, s.jenis_kelamin, s.tanggal_lahir, $colTkt AS tingkat
                 FROM siswa s $joinKls
                 WHERE $schSis AND s.status_siswa = 'Aktif'"
            );
            $swRows = [];
            if ($qSw) while ($r = mysqli_fetch_assoc($qSw)) $swRows[] = $r;
            if (!$swRows) {
                $qSwAll = @mysqli_query($koneksi, "SELECT s.id_siswa, s.jenis_kelamin, s.tanggal_lahir, $colTkt AS tingkat FROM siswa s $joinKls WHERE $schSis");
                if ($qSwAll) while ($r = mysqli_fetch_assoc($qSwAll)) $swRows[] = $r;
            }
            foreach ($swRows as $sw) {
                $sid = (int)$sw['id_siswa'];
                $active_siswa_map[$sid] = true;
                $pram_total_siswa++;
                $jkRaw = strtoupper(trim((string)($sw['jenis_kelamin'] ?? '')));
                $isL = in_array($jkRaw, ['L', 'LAKI-LAKI'], true);
                $isP = in_array($jkRaw, ['P', 'PEREMPUAN'], true);

                $info = function_exists('erapor_pramuka_tingkat')
                    ? erapor_pramuka_tingkat($sw['tanggal_lahir'] ?? null, (int)($sw['tingkat'] ?? 0), $pram_ref_date)
                    : ['tingkat' => ((int)($sw['tingkat'] ?? 0) >= 5 ? 'Penggalang' : 'Siaga'), 'sumber' => 'kelas'];
                $gKey = $info['tingkat'];
                if (!isset($pram_stats[$gKey])) $gKey = 'Siaga';
                $pram_stats[$gKey]['total']++;
                if ($isL) $pram_stats[$gKey]['l']++;
                if ($isP) $pram_stats[$gKey]['p']++;
                if (($info['sumber'] ?? '') === 'kelas') {
                    $pram_stats[$gKey]['fallback']++;
                    $pram_fallback_total++;
                }
            }
        } catch (Throwable $e) {
        }
    }

    /* Muat seluruh ekstrakurikuler aktif + peserta, nilai predikat, & pertemuan */
    $mEsk = $dash_tbl_meta($koneksi, 'ekstrakurikuler');
    if ($mEsk['exists']) {
        try {
            $schEsk = $mEsk['has_school'] ? "AND e.school_id = $school_id" : '';
            $mGur = $dash_tbl_meta($koneksi, 'guru');
            $joinGur = $mGur['exists'] ? "LEFT JOIN guru g ON g.id_guru = e.id_guru_pembina" : "";
            $colPemb = $mGur['exists'] ? "g.nama AS nama_pembina" : "'' AS nama_pembina";
            $qEk = @mysqli_query(
                $koneksi,
                "SELECT e.id_ekskul, e.nama_ekskul, e.hari, e.tempat, $colPemb
                 FROM ekstrakurikuler e $joinGur
                 WHERE e.status = 'Aktif' $schEsk
                 ORDER BY FIELD(LOWER(TRIM(e.nama_ekskul)),'pramuka','silat','drumband','kaligrafi')=0,
                          FIELD(LOWER(TRIM(e.nama_ekskul)),'pramuka','silat','drumband','kaligrafi'),
                          e.nama_ekskul ASC"
            );
            $eskul_by_id = [];
            $eskul_id_by_name = [];
            if ($qEk) {
                while ($ek = mysqli_fetch_assoc($qEk)) {
                    $eid = (int)$ek['id_ekskul'];
                    $enm = trim((string)$ek['nama_ekskul']);
                    if ($eid <= 0 || $enm === '') continue;
                    $isPram = stripos($enm, 'pramuka') !== false;
                    if ($isPram && $pramuka_eskul_id === 0) $pramuka_eskul_id = $eid;
                    $eskul_by_id[$eid] = [
                        'id_ekskul'   => $eid,
                        'nama'        => $enm,
                        'is_pramuka'  => $isPram,
                        'pembina'     => trim((string)($ek['nama_pembina'] ?? '')),
                        'hari'        => trim((string)($ek['hari'] ?? '')),
                        'tempat'      => trim((string)($ek['tempat'] ?? '')),
                        'peserta'     => $isPram ? $active_siswa_map : [],
                        'dinilai'     => [],
                        'sb'          => 0,
                        'baik'        => 0,
                        'cukup'       => 0,
                        'pertemuan'   => 0,
                        'hadir_log'   => 0,
                        'total_log'   => 0,
                    ];
                    $eskul_id_by_name[strtolower($enm)] = $eid;
                }
            }

            if ($eskul_by_id && $ta_ids_csv !== '') {
                /* 1. Anggota terdaftar di ekskul_anggota */
                $mAng = $dash_tbl_meta($koneksi, 'ekskul_anggota');
                if ($mAng['exists']) {
                    $schAng = $mAng['has_school'] ? "AND school_id = $school_id" : '';
                    $qAng = @mysqli_query(
                        $koneksi,
                        "SELECT id_ekskul, id_siswa
                         FROM ekskul_anggota
                         WHERE status = 'Aktif' AND id_tahun_ajaran IN ($ta_ids_csv) $schAng"
                    );
                    if ($qAng) {
                        while ($ra = mysqli_fetch_assoc($qAng)) {
                            $eid = (int)$ra['id_ekskul'];
                            $sid = (int)$ra['id_siswa'];
                            if (isset($eskul_by_id[$eid]) && isset($active_siswa_map[$sid])) {
                                $eskul_by_id[$eid]['peserta'][$sid] = true;
                            }
                        }
                    }
                }

                /* 2. Penilaian & predikat dari erapor_ekskul */
                $mErEk = $dash_tbl_meta($koneksi, 'erapor_ekskul');
                if ($mErEk['exists']) {
                    $schEE = $mErEk['has_school'] ? "AND school_id = $school_id" : '';
                    $qEE = @mysqli_query(
                        $koneksi,
                        "SELECT id_siswa, id_ekskul, nama_ekskul, predikat
                         FROM erapor_ekskul
                         WHERE id_tahun_ajaran IN ($ta_ids_csv) $schEE
                         ORDER BY (id_tahun_ajaran = $ta_id_now) DESC, id_erapor_ekskul DESC"
                    );
                    if ($qEE) {
                        while ($re = mysqli_fetch_assoc($qEE)) {
                            $sid = (int)$re['id_siswa'];
                            if (!isset($active_siswa_map[$sid])) continue;
                            $eid = (int)($re['id_ekskul'] ?? 0);
                            if (!isset($eskul_by_id[$eid])) {
                                $nmKey = strtolower(trim((string)($re['nama_ekskul'] ?? '')));
                                $eid = $eskul_id_by_name[$nmKey] ?? 0;
                            }
                            if ($eid <= 0 || !isset($eskul_by_id[$eid])) continue;
                            $eskul_by_id[$eid]['peserta'][$sid] = true;
                            if (!isset($eskul_by_id[$eid]['dinilai'][$sid])) {
                                $pred = trim((string)($re['predikat'] ?? 'Baik'));
                                if (!in_array($pred, ['Sangat Baik', 'Baik', 'Cukup'], true)) $pred = 'Baik';
                                $eskul_by_id[$eid]['dinilai'][$sid] = $pred;
                                if ($pred === 'Sangat Baik') $eskul_by_id[$eid]['sb']++;
                                elseif ($pred === 'Cukup') $eskul_by_id[$eid]['cukup']++;
                                else $eskul_by_id[$eid]['baik']++;
                            }
                        }
                    }
                }

                /* 3. Statistik pertemuan & kehadiran ekskul */
                $mKh = $dash_tbl_meta($koneksi, 'ekskul_kehadiran');
                if ($mKh['exists']) {
                    $schKh = $mKh['has_school'] ? "AND school_id = $school_id" : '';
                    $qKh = @mysqli_query(
                        $koneksi,
                        "SELECT id_ekskul,
                                COUNT(DISTINCT tanggal) AS jml_pertemuan,
                                SUM(CASE WHEN LOWER(status) = 'hadir' THEN 1 ELSE 0 END) AS jml_hadir,
                                COUNT(*) AS jml_log
                         FROM ekskul_kehadiran
                         WHERE id_tahun_ajaran IN ($ta_ids_csv) $schKh
                         GROUP BY id_ekskul"
                    );
                    if ($qKh) {
                        while ($rk = mysqli_fetch_assoc($qKh)) {
                            $eid = (int)$rk['id_ekskul'];
                            if (isset($eskul_by_id[$eid])) {
                                $eskul_by_id[$eid]['pertemuan'] = (int)$rk['jml_pertemuan'];
                                $eskul_by_id[$eid]['hadir_log'] = (int)$rk['jml_hadir'];
                                $eskul_by_id[$eid]['total_log'] = (int)$rk['jml_log'];
                            }
                        }
                    }
                }
            }
            $eskul_stats = array_values($eskul_by_id);
        } catch (Throwable $e) {
        }
    }
}

require_once __DIR__ . "/includes/header.php";
require_once __DIR__ . "/includes/sidebar.php";
?>

<style>
.dash-pram-wrap { margin-top: 22px; }
.dash-pram-bar-outer {
  height: 10px;
  border-radius: 999px;
  background: rgba(148, 163, 184, 0.22);
  overflow: hidden;
  display: flex;
  margin-bottom: 12px;
}
.dash-pram-seg { height: 100%; transition: width 0.3s ease; }
.dash-pram-seg.prasiaga { background: linear-gradient(90deg, #0ea5e9, #38bdf8); }
.dash-pram-seg.siaga { background: linear-gradient(90deg, #10b981, #34d399); }
.dash-pram-seg.penggalang { background: linear-gradient(90deg, #f59e0b, #fbbf24); }

.dash-pram-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 14px;
}
.dash-pram-card,
html[data-theme] .dash-pram-card.prasiaga,
html[data-ui-theme] .dash-pram-card.prasiaga {
  padding: 16px 18px;
  border-radius: 20px;
  border-top: 3px solid #0ea5e9 !important;
  transition: transform 0.2s ease;
}
.dash-pram-card:hover { transform: translateY(-4px); }
.dash-pram-card.siaga,
html[data-theme] .dash-pram-card.siaga,
html[data-ui-theme] .dash-pram-card.siaga { border-top: 3px solid #10b981 !important; }
.dash-pram-card.penggalang,
html[data-theme] .dash-pram-card.penggalang,
html[data-ui-theme] .dash-pram-card.penggalang { border-top: 3px solid #f59e0b !important; }
.dash-pram-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
.dash-pram-name { font-size: 13px; font-weight: 800; letter-spacing: 0.3px; color: var(--play-text); display: flex; align-items: center; gap: 6px; }
.dash-pram-age { font-size: 11px; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: rgba(148, 163, 184, 0.18); color: var(--play-muted); }
.dash-pram-val-row { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
.dash-pram-val { font-size: 30px; font-weight: 800; line-height: 1.05; color: var(--play-text); }
.dash-pram-pct { font-size: 13px; font-weight: 800; color: var(--play-accent, #2563eb); }
.dash-pram-track { height: 6px; border-radius: 999px; background: rgba(148, 163, 184, 0.2); overflow: hidden; margin-bottom: 9px; }
.dash-pram-fill { height: 100%; border-radius: 999px; }
.dash-pram-card.prasiaga .dash-pram-fill { background: linear-gradient(90deg, #0ea5e9, #38bdf8); }
.dash-pram-card.siaga .dash-pram-fill { background: linear-gradient(90deg, #10b981, #34d399); }
.dash-pram-card.penggalang .dash-pram-fill { background: linear-gradient(90deg, #f59e0b, #fbbf24); }
.dash-pram-meta { display: flex; flex-wrap: wrap; gap: 6px; font-size: 12px; color: var(--play-muted); }
.dash-chip { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 999px; background: rgba(148, 163, 184, 0.14); font-size: 11.5px; font-weight: 700; color: var(--play-text); }
.dash-chip.sb { background: rgba(16, 185, 129, 0.16); color: #047857; }
.dash-chip.b { background: rgba(37, 99, 235, 0.14); color: #1d4ed8; }
.dash-chip.c { background: rgba(245, 158, 11, 0.16); color: #b45309; }

.dash-eskul-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(265px, 1fr));
  gap: 14px;
}
.dash-eskul-card {
  padding: 16px 18px;
  border-radius: 20px;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 10px;
}
.dash-eskul-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
.dash-eskul-title { margin: 0 0 3px; font-size: 16px; font-weight: 800; color: var(--play-text); display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.dash-eskul-tag { font-size: 10.5px; font-weight: 800; padding: 2px 7px; border-radius: 999px; background: rgba(37, 99, 235, 0.14); color: #1d4ed8; text-transform: uppercase; }
.dash-eskul-tag.wajib { background: rgba(16, 185, 129, 0.16); color: #047857; }
.dash-eskul-count { text-align: right; flex-shrink: 0; }
.dash-eskul-count strong { display: block; font-size: 22px; font-weight: 800; line-height: 1; color: var(--play-text); }
.dash-eskul-count small { font-size: 11px; color: var(--play-muted); }
.dash-eskul-info { font-size: 12px; color: var(--play-muted); line-height: 1.4; }
.dash-eskul-prog-lbl { display: flex; justify-content: space-between; font-size: 11.5px; font-weight: 700; color: var(--play-muted); margin-bottom: 4px; }
.dash-eskul-actions { display: flex; gap: 7px; flex-wrap: wrap; margin-top: 2px; }
.dash-eskul-link {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 5px 11px; border-radius: 999px;
  font-size: 11.5px; font-weight: 700; text-decoration: none;
  background: rgba(148, 163, 184, 0.16); color: var(--play-text);
  border: 1px solid rgba(148, 163, 184, 0.25);
}
.dash-eskul-link:hover { border-color: var(--play-accent, #2563eb); }

html[data-theme="neon"] .dash-chip.sb,
html[data-ui-theme="neon"] .dash-chip.sb,
html[data-theme="cyber"] .dash-chip.sb,
html[data-ui-theme="cyber"] .dash-chip.sb,
html[data-theme="neon"] .dash-eskul-tag.wajib,
html[data-ui-theme="neon"] .dash-eskul-tag.wajib,
html[data-theme="cyber"] .dash-eskul-tag.wajib,
html[data-ui-theme="cyber"] .dash-eskul-tag.wajib { background: rgba(16, 185, 129, 0.22); color: #6ee7b7; }
html[data-theme="neon"] .dash-chip.b,
html[data-ui-theme="neon"] .dash-chip.b,
html[data-theme="cyber"] .dash-chip.b,
html[data-ui-theme="cyber"] .dash-chip.b,
html[data-theme="neon"] .dash-eskul-tag,
html[data-ui-theme="neon"] .dash-eskul-tag,
html[data-theme="cyber"] .dash-eskul-tag,
html[data-ui-theme="cyber"] .dash-eskul-tag { background: rgba(0, 229, 255, 0.18); color: #7dd3fc; }
html[data-theme="neon"] .dash-chip.c,
html[data-ui-theme="neon"] .dash-chip.c,
html[data-theme="cyber"] .dash-chip.c,
html[data-ui-theme="cyber"] .dash-chip.c { background: rgba(245, 158, 11, 0.22); color: #fcd34d; }

@media (max-width: 820px) {
  .dash-pram-grid { grid-template-columns: 1fr; gap: 10px; }
}
</style>

<main class="main-content">
    <section class="dash-hero">
        <div>
            <span class="dash-hero-badge">● <?= htmlspecialchars(strtoupper((string)$user_role ?: 'PENGGUNA'), ENT_QUOTES, 'UTF-8'); ?> · <?= number_format($total_siswa, 0, ',', '.'); ?> Siswa &amp; <?= number_format($total_guru, 0, ',', '.'); ?> Guru</span>
            <h1><?= htmlspecialchars((string)($school_ctx['nama_aplikasi'] ?? 'SICIBU'), ENT_QUOTES, 'UTF-8'); ?></h1>
            <p style="margin-bottom:4px;font-weight:700;"><?= htmlspecialchars((string)($school_ctx['tagline_aplikasi'] ?? 'Sistem Informasi Cerdas Administrasi & Buku Induk'), ENT_QUOTES, 'UTF-8'); ?> — <?= htmlspecialchars((string)($school_ctx['nama_sekolah'] ?? 'SDN Ciburayut 01'), ENT_QUOTES, 'UTF-8'); ?></p>
            <p>Selamat datang, <strong><?= htmlspecialchars((string)$user_nama, ENT_QUOTES, 'UTF-8'); ?></strong>. Absensi, e-Rapor Merdeka, Ekstrakurikuler &amp; Buku Induk.</p>
        </div>
        <div class="dash-clock-box">
            <div class="dash-clock-time" id="dashClock">--:--:--</div>
            <div class="dash-clock-date" id="dashDate">Memuat tanggal...</div>
        </div>
    </section>

    <h3 class="dash-section-title">Ringkasan Kehadiran Hari Ini</h3>
    <section class="dash-stats-grid" aria-label="Statistik Kehadiran Hari Ini">
        <article class="dash-stat-card glass st-hadir">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Total Hadir</span>
                <div class="dash-stat-icon hadir">✅</div>
            </div>
            <div class="dash-stat-value"><?= number_format($hadir_hari_ini, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Siswa hadir hari ini</div>
        </article>

        <article class="dash-stat-card glass st-izin">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Izin</span>
                <div class="dash-stat-icon izin">📝</div>
            </div>
            <div class="dash-stat-value"><?= number_format($izin_hari_ini, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Siswa berizin hari ini</div>
        </article>

        <article class="dash-stat-card glass st-sakit">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Sakit</span>
                <div class="dash-stat-icon sakit">🤒</div>
            </div>
            <div class="dash-stat-value"><?= number_format($sakit_hari_ini, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Siswa sakit hari ini</div>
        </article>

        <article class="dash-stat-card glass st-telat">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Terlambat</span>
                <div class="dash-stat-icon telat">⏱️</div>
            </div>
            <div class="dash-stat-value"><?= number_format($terlambat_hari_ini, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Datang terlambat</div>
        </article>

        <article class="dash-stat-card glass st-belum">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Belum Absen</span>
                <div class="dash-stat-icon belum">⏳</div>
            </div>
            <div class="dash-stat-value"><?= number_format($belum_absen, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Alpa: <?= number_format($alpa_hari_ini, 0, ',', '.'); ?> · Belum tercatat</div>
        </article>
    </section>

    <div class="dash-pram-wrap">
        <h3 class="dash-section-title" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
            <span>Statistik Golongan Pramuka (Pra Siaga · Siaga · Penggalang)</span>
            <a href="/absensi_sd/modules/ekstrakurikuler/nilai.php<?= $pramuka_eskul_id > 0 ? '?id_ekskul=' . $pramuka_eskul_id : ''; ?>" style="font-size:12px;text-decoration:none;color:var(--play-accent,#2563eb)">Kelola Nilai Pramuka →</a>
        </h3>
        <?php if ($pram_total_siswa > 0): ?>
            <div class="dash-pram-bar-outer" title="Sebaran golongan Pramuka dari <?= $pram_total_siswa; ?> siswa aktif">
                <?php foreach ($pram_stats as $ps):
                    $wPct = round(($ps['total'] / $pram_total_siswa) * 100, 1);
                ?>
                    <div class="dash-pram-seg <?= $ps['slug']; ?>" style="width:<?= $wPct; ?>%"></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <section class="dash-pram-grid" aria-label="Statistik Golongan Pramuka">
            <?php foreach ($pram_stats as $ps):
                $pPct = $pram_total_siswa > 0 ? round(($ps['total'] / $pram_total_siswa) * 100, 1) : 0;
            ?>
                <article class="dash-pram-card glass <?= $ps['slug']; ?>">
                    <div class="dash-pram-top">
                        <span class="dash-pram-name"><?= $ps['icon']; ?> <?= htmlspecialchars($ps['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <span class="dash-pram-age"><?= htmlspecialchars($ps['rentang'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <div class="dash-pram-val-row">
                        <span class="dash-pram-val"><?= number_format($ps['total'], 0, ',', '.'); ?></span>
                        <span class="dash-pram-pct"><?= $pPct; ?>%</span>
                    </div>
                    <div class="dash-pram-track">
                        <div class="dash-pram-fill" style="width:<?= min(100, $pPct); ?>%"></div>
                    </div>
                    <div class="dash-pram-meta">
                        <span class="dash-chip">L: <?= number_format($ps['l'], 0, ',', '.'); ?></span>
                        <span class="dash-chip">P: <?= number_format($ps['p'], 0, ',', '.'); ?></span>
                        <?php if ($ps['fallback'] > 0): ?>
                            <span title="Diperkirakan dari tingkat kelas karena tanggal lahir kosong">Est. kelas: <?= (int)$ps['fallback']; ?></span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
        <?php if ($pram_fallback_total > 0): ?>
            <p style="margin:7px 2px 0;font-size:11.5px;color:var(--play-muted);">ℹ️ <?= number_format($pram_fallback_total, 0, ',', '.'); ?> siswa belum memiliki tanggal lahir valid (acuan tanggal: <?= htmlspecialchars($pram_ref_date, ENT_QUOTES, 'UTF-8'); ?>), sehingga golongannya diperkirakan dari tingkat kelas.</p>
        <?php endif; ?>
    </div>

    <?php if ($eskul_stats): ?>
    <div style="margin-top:22px">
        <h3 class="dash-section-title" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
            <span>Statistik Semua Ekstrakurikuler<?= $ta_str_now !== '' ? ' (' . htmlspecialchars($ta_str_now . ($ta_sem_now !== '' ? ' · ' . $ta_sem_now : ''), ENT_QUOTES, 'UTF-8') . ')' : ''; ?></span>
            <a href="/absensi_sd/modules/ekstrakurikuler/nilai.php" style="font-size:12px;text-decoration:none;color:var(--play-accent,#2563eb)">Input Nilai Ekskul →</a>
        </h3>
        <section class="dash-eskul-grid" aria-label="Statistik Ekstrakurikuler">
            <?php foreach ($eskul_stats as $es):
                $totP = count($es['peserta']);
                $totD = count($es['dinilai']);
                $dPct = $totP > 0 ? min(100, (int)round(($totD / $totP) * 100)) : 0;
                $khPct = $es['total_log'] > 0 ? (int)round(($es['hadir_log'] / $es['total_log']) * 100) : null;
                $ekSlug = $es['is_pramuka'] ? 'siaga' : 'prasiaga';
            ?>
                <article class="dash-eskul-card glass">
                    <div>
                        <div class="dash-eskul-head">
                            <div>
                                <h4 class="dash-eskul-title">
                                    <span><?= $es['is_pramuka'] ? '⛺' : '🏅'; ?> <?= htmlspecialchars($es['nama'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="dash-eskul-tag <?= $es['is_pramuka'] ? 'wajib' : ''; ?>"><?= $es['is_pramuka'] ? 'Wajib' : 'Pilihan'; ?></span>
                                </h4>
                                <div class="dash-eskul-info">
                                    <?= $es['pembina'] !== '' ? 'Pembina: ' . htmlspecialchars($es['pembina'], ENT_QUOTES, 'UTF-8') : 'Pembina belum diatur'; ?>
                                    <?= $es['hari'] !== '' ? ' · ' . htmlspecialchars($es['hari'], ENT_QUOTES, 'UTF-8') : ''; ?>
                                </div>
                            </div>
                            <div class="dash-eskul-count">
                                <strong><?= number_format($totP, 0, ',', '.'); ?></strong>
                                <small>Peserta</small>
                            </div>
                        </div>

                        <div style="margin-top:10px">
                            <div class="dash-eskul-prog-lbl">
                                <span>Dinilai e-Rapor</span>
                                <span><?= number_format($totD, 0, ',', '.'); ?> / <?= number_format($totP, 0, ',', '.'); ?> (<?= $dPct; ?>%)</span>
                            </div>
                            <div class="dash-pram-track" style="margin-bottom:8px">
                                <div class="dash-pram-fill" style="width:<?= $dPct; ?>%;background:<?= $es['is_pramuka'] ? 'linear-gradient(90deg,#10b981,#34d399)' : 'linear-gradient(90deg,#3b82f6,#0ea5e9)'; ?>"></div>
                            </div>
                        </div>

                        <div class="dash-pram-meta">
                            <span class="dash-chip sb" title="Predikat Sangat Baik">SB: <?= (int)$es['sb']; ?></span>
                            <span class="dash-chip b" title="Predikat Baik">B: <?= (int)$es['baik']; ?></span>
                            <span class="dash-chip c" title="Predikat Cukup">C: <?= (int)$es['cukup']; ?></span>
                            <?php if ($es['pertemuan'] > 0): ?>
                                <span class="dash-chip" title="Pertemuan tercatat di Kehadiran Eskul">🗓️ <?= (int)$es['pertemuan']; ?>x<?= $khPct !== null ? ' (' . $khPct . '% hadir)' : ''; ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="dash-eskul-actions">
                        <a class="dash-eskul-link" href="/absensi_sd/modules/ekstrakurikuler/nilai.php?id_ekskul=<?= (int)$es['id_ekskul']; ?>">⭐ Nilai</a>
                        <a class="dash-eskul-link" href="/absensi_sd/modules/ekstrakurikuler/kehadiran.php?id_ekskul=<?= (int)$es['id_ekskul']; ?>">📋 Kehadiran</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    </div>
    <?php endif; ?>

    <h3 class="dash-section-title" style="margin-top:24px;">Aksi Utama Absensi &amp; Administrasi</h3>
    <section class="dash-actions-grid" aria-label="Menu Cepat">
        <a href="/absensi_sd/modules/absensi/index.php" class="dash-action-card primary-cta">
            <div class="dash-action-icon">📋</div>
            <div class="dash-action-meta">
                <h3>Input Absensi Siswa</h3>
                <p>Check-In / catat kehadiran kelas</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/absensi/scan_qr.php" class="dash-action-card glass">
            <div class="dash-action-icon">📷</div>
            <div class="dash-action-meta">
                <h3>Scan Kartu QR</h3>
                <p>Absensi cepat lewat kamera HP</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/absensi/absensi_wajah_siswa.php" class="dash-action-card glass">
            <div class="dash-action-icon">🤳</div>
            <div class="dash-action-meta">
                <h3>Absensi Wajah</h3>
                <p>Presensi kamera deteksi wajah</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/guru/absensi.php" class="dash-action-card glass">
            <div class="dash-action-icon">🧑‍🏫</div>
            <div class="dash-action-meta">
                <h3>Absensi Guru &amp; Staf</h3>
                <p>Check-In / Check-Out GTK</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/rekap/index.php" class="dash-action-card glass">
            <div class="dash-action-icon">📊</div>
            <div class="dash-action-meta">
                <h3>Rekap &amp; Export CSV</h3>
                <p>Filter tanggal, cari nama, ekspor</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/laporan/pusat_cetak.php" class="dash-action-card glass">
            <div class="dash-action-icon">🖨️</div>
            <div class="dash-action-meta">
                <h3>Pusat Cetak &amp; e-Rapor</h3>
                <p>e-Rapor, Buku Induk S-4, Kartu</p>
            </div>
        </a>

        <?php if (function_exists('izin_menu') && izin_menu('sambung_video')): ?>
        <a href="/absensi_sd/modules/sambung_video/index.php" class="dash-action-card glass">
            <div class="dash-action-icon">🎬</div>
            <div class="dash-action-meta">
                <h3>Sambung Video</h3>
                <p>Gabung banyak klip, atur posisi &amp; transisi</p>
            </div>
        </a>
        <?php endif; ?>

        <?php if (function_exists('izin_menu') && izin_menu('studio_drama')): ?>
        <a href="/absensi_sd/modules/studio_drama/index.php" class="dash-action-card glass">
            <div class="dash-action-icon">✨</div>
            <div class="dash-action-meta">
                <h3>Prompt Flow &amp; Nuvgen</h3>
                <p>Buat prompt video bagus 8 dtk &amp; sambung adegan</p>
            </div>
        </a>
        <?php endif; ?>
    </section>

    <?php if (in_array(strtolower((string)$user_role), ['admin', 'administrator', 'operator'], true)):
        $mon_rows = [];
        try {
            $ta_id_now = 0;
            $qta = @mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester FROM tahun_ajaran WHERE aktif=1 ORDER BY id_tahun_ajaran DESC LIMIT 1");
            if ($qta && ($rta = mysqli_fetch_assoc($qta))) $ta_id_now = (int)$rta['id_tahun_ajaran'];
            $chk_er = @mysqli_query($koneksi, "SHOW TABLES LIKE 'erapor_nilai'");
            $chk_em = @mysqli_query($koneksi, "SHOW TABLES LIKE 'erapor_mapel'");
            $has_er = ($chk_er && mysqli_num_rows($chk_er) > 0 && $chk_em && mysqli_num_rows($chk_em) > 0);
            if ($has_er && $ta_id_now > 0) {
                $qmk = @mysqli_query($koneksi, "SELECT k.id_kelas, k.nama_kelas, k.tingkat, (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas=k.id_kelas AND s.status_siswa='Aktif' AND s.school_id=$school_id) AS jml_s FROM kelas k WHERE k.status='Aktif' AND k.school_id=$school_id ORDER BY k.tingkat ASC, k.nama_kelas ASC");
                if ($qmk) {
                    while ($kr = mysqli_fetch_assoc($qmk)) {
                        $idk = (int)$kr['id_kelas'];
                        $js = (int)$kr['jml_s'];
                        $tng = (int)$kr['tingkat'];
                        $jm = 0;
                        $qmc = @mysqli_query($koneksi, "SELECT COUNT(*) c FROM mata_pelajaran m LEFT JOIN erapor_mapel em ON em.id_mapel=m.id_mapel AND em.tingkat=$tng AND em.school_id=$school_id WHERE m.status='Aktif' AND m.school_id=$school_id AND COALESCE(em.aktif,1)=1");
                        if ($qmc && ($rmc = mysqli_fetch_assoc($qmc))) $jm = (int)$rmc['c'];
                        $trg = $js * $jm;
                        $trs = 0;
                        $qnc = @mysqli_query($koneksi, "SELECT COUNT(*) c FROM erapor_nilai en INNER JOIN siswa s ON s.id_siswa=en.id_siswa AND s.status_siswa='Aktif' AND s.school_id=$school_id AND s.id_kelas=$idk WHERE en.id_tahun_ajaran=$ta_id_now AND en.school_id=$school_id AND en.nilai_rapor IS NOT NULL");
                        if ($qnc && ($rnc = mysqli_fetch_assoc($qnc))) $trs = (int)$rnc['c'];
                        $pct = $trg > 0 ? min(100, (int)round(($trs / $trg) * 100)) : 0;
                        $mon_rows[] = ['id_kelas' => $idk, 'nama' => $kr['nama_kelas'], 'pct' => $pct, 'trs' => $trs, 'trg' => $trg];
                    }
                }
            }
        } catch (Throwable $e) {
            $mon_rows = [];
        }
        if ($mon_rows):
    ?>
    <h3 class="dash-section-title" style="margin-top:24px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
        <span>Monitoring Progres e-Rapor</span>
        <a href="/absensi_sd/modules/erapor/monitoring.php" style="font-size:12px;text-decoration:none;color:var(--play-accent,#2563eb)">Lihat Detail →</a>
    </h3>
    <section class="glass dash-mon-grid" style="padding:16px">
        <?php foreach ($mon_rows as $mr):
            $cls = ($mr['trg'] > 0 && $mr['trs'] >= $mr['trg']) ? 'terlambat' : ($mr['trs'] > 0 ? 'izin' : 'alpa');
        ?>
        <a href="/absensi_sd/modules/erapor/monitoring.php" style="text-decoration:none;color:inherit;padding:12px 14px;border-radius:16px;border:1px solid var(--play-row-border,rgba(148,163,184,0.22));display:block">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                <strong>Kelas <?= htmlspecialchars((string)$mr['nama'], ENT_QUOTES, 'UTF-8'); ?></strong>
                <span class="st-badge <?= $cls; ?>"><?= $mr['pct']; ?>%</span>
            </div>
            <small><?= $mr['trs']; ?> / <?= $mr['trg']; ?> nilai terisi</small>
        </a>
        <?php endforeach; ?>
    </section>
    <?php endif; endif; ?>
</main>

<script>
(function () {
    const timeEl = document.getElementById('dashClock');
    const dateEl = document.getElementById('dashDate');
    if (!timeEl || !dateEl) return;
    function updateClock() {
        const now = new Date();
        timeEl.textContent = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        dateEl.textContent = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    }
    updateClock();
    setInterval(updateClock, 1000);
})();
</script>
</body>
</html>
