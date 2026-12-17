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

$menu_aktif = 'buku_induk';
$page_title = 'SICIBU — Cetak Buku Induk Siswa (3 Halaman)';

function bi_cetak_h($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function bi_cetak_v(array $row, array $keys, string $default = '-'): string
{
    foreach ($keys as $k) {
        if (isset($row[$k]) && trim((string)$row[$k]) !== '') {
            return trim((string)$row[$k]);
        }
    }
    return $default;
}

function bi_cetak_tgl(?string $d): string
{
    $d = trim((string)($d ?? ''));
    if ($d === '' || $d === '0000-00-00') return '-';
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m)) {
        $bulan = [
            '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
            '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
            '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
        ];
        return (int)$m[3] . ' ' . ($bulan[$m[2]] ?? $m[2]) . ' ' . $m[1];
    }
    return $d;
}

function bi_cetak_first_name(?string $n): string
{
    $p = preg_split('/\s+/u', trim((string)($n ?? '')));
    return $p[0] ?? '-';
}

function bi_cetak_foto(int $id_siswa, ?string $foto_db = ''): string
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

/* Info Kepala Sekolah & Pengaturan Dinamis dari `schools` + `erapor_setting` */
if (!function_exists('app_current_school') && isset($koneksi) && $koneksi instanceof mysqli) {
    $_sb_bic = __DIR__ . '/../../config/schema_bootstrap.php';
    if (is_file($_sb_bic)) require_once $_sb_bic;
}
$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school')) ? app_current_school($koneksi) : [];
$tempat_cetak = trim((string)($school_ctx['kecamatan'] ?? 'Cigombong')) ?: 'Cigombong';
$kepsek_nama = trim((string)($school_ctx['kepala_sekolah'] ?? 'Solihat, S.Pd, MM')) ?: 'Solihat, S.Pd, MM';
$kepsek_nip = trim((string)($school_ctx['nip_kepala_sekolah'] ?? ''));

$ta_aktif_ctx = ta_aktif($koneksi);
$active_ta_id = (int)($ta_aktif_ctx['id_tahun_ajaran'] ?? 0);
$active_ta_label = (string)($ta_aktif_ctx['tahun_ajaran'] ?? date('Y') . '/' . (date('Y') + 1));

$format_cetak = trim((string)($_GET['format'] ?? 'standar'));
if (!in_array($format_cetak, ['standar', 'nilai_detail', 'lengkap'], true)) {
    $format_cetak = 'standar';
}
$tingkat_detail = trim((string)($_GET['tingkat_detail'] ?? 'auto'));
if ($tingkat_detail !== 'auto' && $tingkat_detail !== 'all' && !preg_match('/^[1-6]$/', $tingkat_detail)) {
    $tingkat_detail = 'auto';
}
$sem_detail = trim((string)($_GET['sem_detail'] ?? 'both'));
if (!in_array($sem_detail, ['both', '1', '2'], true)) {
    $sem_detail = 'both';
}
if ($format_cetak !== 'standar' && is_file(__DIR__ . '/../erapor/_bootstrap.php')) {
    require_once __DIR__ . '/../erapor/_bootstrap.php';
}

$erapor_setting_by_ta = [];
try {
    $chk_es = @mysqli_query($koneksi, "SHOW TABLES LIKE 'erapor_setting'");
    if ($chk_es && mysqli_num_rows($chk_es) > 0) {
        $qes_all = @mysqli_query($koneksi, "SELECT id_tahun_ajaran, tempat_cetak, tanggal_rapor, kepala_sekolah, nip_kepala FROM erapor_setting WHERE school_id = $school_id ORDER BY id_setting DESC");
        if ($qes_all) {
            while ($res_row = mysqli_fetch_assoc($qes_all)) {
                $rta = (int)($res_row['id_tahun_ajaran'] ?? 0);
                if ($rta > 0 && !isset($erapor_setting_by_ta[$rta])) {
                    $erapor_setting_by_ta[$rta] = $res_row;
                }
            }
        }
    }
    $qkep_set = ($chk_es && mysqli_num_rows($chk_es) > 0)
        ? @mysqli_query($koneksi, "SELECT tempat_cetak, kepala_sekolah, nip_kepala FROM erapor_setting WHERE school_id = $school_id ORDER BY (id_tahun_ajaran = $active_ta_id) DESC, updated_at DESC LIMIT 1")
        : false;
    if ($qkep_set && ($rk = mysqli_fetch_assoc($qkep_set))) {
        if (!empty($rk['tempat_cetak'])) $tempat_cetak = trim((string)$rk['tempat_cetak']);
        if (!empty($rk['kepala_sekolah'])) $kepsek_nama = sicibu_format_nama_gelar((string)$rk['kepala_sekolah']);
        if (!empty($rk['nip_kepala'])) $kepsek_nip = trim((string)$rk['nip_kepala']);
    } elseif ($kepsek_nama === '') {
        $qgk = @mysqli_query($koneksi, "SELECT nama, nip FROM guru WHERE school_id = $school_id AND jabatan LIKE '%Kepala Sekolah%' AND status='Aktif' ORDER BY id_guru DESC LIMIT 1");
        if ($qgk && ($rgk = mysqli_fetch_assoc($qgk))) {
            if (!empty($rgk['nama'])) $kepsek_nama = sicibu_format_nama_gelar((string)$rgk['nama']);
            if (!empty($rgk['nip'])) $kepsek_nip = trim((string)$rgk['nip']);
        }
    }
} catch (Throwable $e) {
}
$kepsek_nama = sicibu_format_nama_gelar($kepsek_nama);

$bi_nama_sekolah = strtoupper(trim((string)($school_ctx['nama_sekolah'] ?? 'SDN CIBURAYUT 01')) ?: 'SDN CIBURAYUT 01');
$bi_npsn = trim((string)($school_ctx['npsn'] ?? '20201005')) ?: '20201005';
$bi_kab_raw = trim((string)($school_ctx['kabupaten_kota'] ?? $school_ctx['kabupaten'] ?? 'Bogor')) ?: 'Bogor';
$bi_kabupaten = strtoupper(trim((string)preg_replace('/^(kab\.?\s*|kabupaten\s+)/i', '', $bi_kab_raw))) ?: 'BOGOR';
$bi_alamat_sek = function_exists('school_full_address') ? school_full_address($school_ctx) : trim((string)($school_ctx['alamat'] ?? ''));

$bi_logo_src = '';
if (stripos($bi_kabupaten, 'BOGOR') !== false && is_file(__DIR__ . '/../../assets/img/logo_kab_bogor.png')) {
    $bi_logo_src = '../../assets/img/logo_kab_bogor.png';
} else {
    $bi_logo_raw = trim((string)($school_ctx['logo_sekolah'] ?? $school_ctx['logo'] ?? ''));
    if ($bi_logo_raw !== '') {
        $bi_logo_clean = ltrim(str_replace('\\', '/', $bi_logo_raw), '/');
        if (is_file(__DIR__ . '/../../' . $bi_logo_clean)) {
            $bi_logo_src = '../../' . $bi_logo_clean;
        }
    }
    if ($bi_logo_src === '' && is_file(__DIR__ . '/../../assets/img/logo_sekolah.png')) {
        $bi_logo_src = '../../assets/img/logo_sekolah.png';
    }
}

/* Filter Kelas & Siswa */
$kelas_list = [];
$kelas_all_map = [];
$wali_by_tingkat = [];
try {
    $qk = @mysqli_query(
        $koneksi,
        "SELECT k.id_kelas, k.nama_kelas, k.tingkat, k.status, k.id_tahun_ajaran, ta.tahun_ajaran,
                g.nama AS nama_wali, g.nip AS nip_wali
         FROM kelas k
         LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = k.id_tahun_ajaran
         LEFT JOIN guru g ON g.id_guru = k.id_wali_kelas
         WHERE k.school_id = $school_id" . guru_scope_sql($koneksi, 'k', 'id_kelas') . "
         ORDER BY (k.status = 'Aktif') DESC, k.tingkat ASC, k.nama_kelas ASC"
    );
    if ($qk) {
        while ($r = mysqli_fetch_assoc($qk)) {
            $kidRow = (int)$r['id_kelas'];
            $tkRow  = (int)$r['tingkat'];
            $kelas_all_map[$kidRow] = $r;
            if (!isset($wali_by_tingkat[$tkRow]) && !empty($r['nama_wali'])) {
                $wali_by_tingkat[$tkRow] = $r;
            }
            if (($r['status'] ?? '') === 'Aktif') {
                $kelas_list[] = $r;
            }
        }
    }
} catch (Throwable $e) {
    error_log('[buku_induk/cetak kelas] ' . $e->getMessage());
}

$id_kelas = (int)($_GET['id_kelas'] ?? 0);
$id_siswa_req = (int)($_GET['id_siswa'] ?? ($_GET['id'] ?? 0));
$status_filter = trim((string)($_GET['status'] ?? 'Aktif'));
if (!in_array($status_filter, ['Aktif', 'Lulus', 'keluar', 'Mutasi', 'Berhenti', 'Meninggal', 'Semua'], true)) {
    $status_filter = 'Aktif';
}
$tahun_lulus_filter = trim((string)($_GET['tahun_lulus'] ?? ''));
$perorangan = (($_GET['perorangan'] ?? '') === '1' || $id_siswa_req > 0);
$massal = (($_GET['massal'] ?? '') === '1');

if ($id_siswa_req > 0) {
    $_bi_sch_id = current_school_id();
    guru_wajib_siswa($koneksi, $id_siswa_req);
    try {
        $st_ks = @mysqli_prepare($koneksi, "SELECT id_kelas, status_siswa FROM siswa WHERE id_siswa = ? AND school_id = ? LIMIT 1");
        if ($st_ks) {
            mysqli_stmt_bind_param($st_ks, 'ii', $id_siswa_req, $_bi_sch_id);
            mysqli_stmt_execute($st_ks);
            $r_ks = mysqli_stmt_get_result($st_ks);
            if ($r_ks && ($row_ks = mysqli_fetch_assoc($r_ks))) {
                if ((int)$row_ks['id_kelas'] > 0 && !isset($_GET['id_kelas'])) {
                    $id_kelas = (int)$row_ks['id_kelas'];
                }
                if (!isset($_GET['status']) && !empty($row_ks['status_siswa'])) {
                    $st_found = trim((string)$row_ks['status_siswa']);
                    if (in_array($st_found, ['Mutasi', 'Berhenti', 'Meninggal'], true)) {
                        $status_filter = 'keluar';
                    } elseif (in_array($st_found, ['Aktif', 'Lulus'], true)) {
                        $status_filter = $st_found;
                    }
                }
            }
            mysqli_stmt_close($st_ks);
        }
    } catch (Throwable $e) {
    }
}
if ($id_kelas <= 0 && !isset($_GET['id_kelas']) && $status_filter === 'Aktif' && $kelas_list) {
    $id_kelas = (int)$kelas_list[0]['id_kelas'];
}
if ($id_kelas > 0) {
    guru_wajib_kelas($koneksi, $id_kelas);
}

$kelas_terpilih = null;
foreach ($kelas_list as $k) {
    if ((int)$k['id_kelas'] === $id_kelas) { $kelas_terpilih = $k; break; }
}

$_bi_sch_id = current_school_id();
$tahun_lulus_opts = [];
try {
    $qtl_c = @mysqli_query($koneksi, "SELECT DISTINCT tahun_lulus FROM siswa WHERE school_id = $_bi_sch_id AND tahun_lulus IS NOT NULL AND TRIM(tahun_lulus) <> '' ORDER BY tahun_lulus DESC");
    if ($qtl_c) while ($rt = mysqli_fetch_assoc($qtl_c)) $tahun_lulus_opts[] = trim((string)$rt['tahun_lulus']);
} catch (Throwable $e) {
}

$siswa_all = [];
$where_sa = "s.school_id = $_bi_sch_id" . guru_scope_sql($koneksi, 's', 'id_kelas');
if ($id_kelas > 0) {
    $where_sa .= " AND s.id_kelas = $id_kelas";
}
if ($status_filter === 'keluar') {
    $where_sa .= " AND s.status_siswa IN ('Mutasi','Berhenti','Meninggal')";
} elseif ($status_filter !== 'Semua') {
    try {
        $st_esc = mysqli_real_escape_string($koneksi, $status_filter);
    } catch (Throwable $e) {
        $st_esc = preg_replace('/[^a-zA-Z]/', '', $status_filter);
    }
    $where_sa .= " AND s.status_siswa = '" . $st_esc . "'";
}
if ($tahun_lulus_filter !== '') {
    try {
        $tl_esc = mysqli_real_escape_string($koneksi, $tahun_lulus_filter);
    } catch (Throwable $e) {
        $tl_esc = preg_replace('/[^0-9\/-]/', '', $tahun_lulus_filter);
    }
    $where_sa .= " AND s.tahun_lulus = '" . $tl_esc . "'";
}
try {
    $qs = @mysqli_query(
        $koneksi,
        "SELECT s.*, k.nama_kelas, k.tingkat AS tingkat_sekarang, ta.tahun_ajaran AS tahun_ajaran_kelas
         FROM siswa s
         LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
         LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = k.id_tahun_ajaran
         WHERE $where_sa
         ORDER BY k.tingkat ASC, k.nama_kelas ASC, s.nama_siswa ASC"
    );
    if ($qs) while ($r = mysqli_fetch_assoc($qs)) $siswa_all[] = $r;
} catch (Throwable $e) {
    error_log('[buku_induk/cetak siswa_all] ' . $e->getMessage());
}

$siswa_to_render = [];
if ($id_siswa_req > 0) {
    foreach ($siswa_all as $sa) {
        if ((int)$sa['id_siswa'] === $id_siswa_req) { $siswa_to_render[] = $sa; break; }
    }
    if (!$siswa_to_render) {
        try {
            $st_one = @mysqli_prepare(
                $koneksi,
                "SELECT s.*, k.nama_kelas, k.tingkat AS tingkat_sekarang, ta.tahun_ajaran AS tahun_ajaran_kelas
                 FROM siswa s
                 LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
                 LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = k.id_tahun_ajaran
                 WHERE s.id_siswa = ? AND s.school_id = ? LIMIT 1"
            );
            if ($st_one) {
                mysqli_stmt_bind_param($st_one, 'ii', $id_siswa_req, $_bi_sch_id);
                mysqli_stmt_execute($st_one);
                $ro = mysqli_stmt_get_result($st_one);
                if ($ro && ($rw = mysqli_fetch_assoc($ro))) $siswa_to_render[] = $rw;
                mysqli_stmt_close($st_one);
            }
        } catch (Throwable $e) {
        }
    }
} elseif ($massal) {
    $siswa_to_render = $siswa_all;
} elseif ($siswa_all) {
    $siswa_to_render = [$siswa_all[0]];
}

/* Cek ketersediaan tabel opsional erapor */
$has_tbl = function(string $tbl) use ($koneksi): bool {
    try {
        $q = @mysqli_query($koneksi, "SHOW TABLES LIKE '$tbl'");
        return $q && mysqli_num_rows($q) > 0;
    } catch (Throwable $e) {
        return false;
    }
};
$has_erapor_mapel   = $has_tbl('erapor_mapel');
$has_erapor_nilai   = $has_tbl('erapor_nilai');
$has_erapor_ekskul  = $has_tbl('erapor_ekskul');
$has_erapor_catatan = $has_tbl('erapor_catatan');
$has_erapor_kok     = $has_tbl('erapor_kokurikuler_siswa') && $has_tbl('erapor_kokurikuler_tema');
$has_em_kelompok    = false;
if ($has_erapor_mapel) {
    try {
        $qcol_em = @mysqli_query($koneksi, "SHOW COLUMNS FROM erapor_mapel LIKE 'kelompok'");
        $has_em_kelompok = ($qcol_em && mysqli_num_rows($qcol_em) > 0);
    } catch (Throwable $e) {
    }
}

/* Ambil daftar mapel aktif per tingkat dari DB (untuk kebutuhan tata letak dinamis anti-ganti kurikulum) */
$mapel_per_tingkat = [];
if ($has_erapor_mapel) {
    try {
        $kelColSel = $has_em_kelompok ? "COALESCE(em.kelompok, 'Wajib') AS kelompok" : "'Wajib' AS kelompok";
        $qm_em = @mysqli_query(
            $koneksi,
            "SELECT em.tingkat, m.id_mapel, m.nama_mapel, em.urutan, $kelColSel
             FROM erapor_mapel em
             INNER JOIN mata_pelajaran m ON m.id_mapel = em.id_mapel
             WHERE em.aktif = 1 AND m.status = 'Aktif' AND em.school_id = $_bi_sch_id AND m.school_id = $_bi_sch_id
             ORDER BY em.tingkat ASC, em.urutan ASC, m.nama_mapel ASC"
        );
        if ($qm_em) {
            while ($rm = mysqli_fetch_assoc($qm_em)) {
                $t = (int)$rm['tingkat'];
                $mapel_per_tingkat[$t][] = [
                    'id_mapel' => (int)$rm['id_mapel'],
                    'nama_mapel' => trim((string)$rm['nama_mapel']),
                    'urutan' => (int)$rm['urutan'],
                    'kelompok' => trim((string)($rm['kelompok'] ?? 'Wajib')) ?: 'Wajib',
                ];
            }
        }
    } catch (Throwable $e) {
    }
}
$master_mapel_aktif = [];
try {
    $qmm = @mysqli_query($koneksi, "SELECT id_mapel, nama_mapel FROM mata_pelajaran WHERE status='Aktif' AND school_id = $_bi_sch_id ORDER BY id_mapel ASC");
    if ($qmm) while ($rm = mysqli_fetch_assoc($qmm)) {
        $master_mapel_aktif[] = ['id_mapel' => (int)$rm['id_mapel'], 'nama_mapel' => trim((string)$rm['nama_mapel']), 'urutan' => 999, 'kelompok' => 'Wajib'];
    }
} catch (Throwable $e) {
}

/* Muat data batch untuk siswa yang akan dirender */
$bi_map = [];
$scores_by_student = [];
$ekskul_by_student = [];
$catatan_by_student = [];
$absensi_by_student = [];
$kok_by_student = [];
$ta_level_sem_map = []; // [id_siswa][id_tahun_ajaran] => ['tingkat' => t, 'sem' => 1|2, 'tahun_ajaran' => '2026/2027']
$period_by_lvl_sem = []; // [id_siswa][lvl][sn] => ['id_tahun_ajaran' => ta, 'tahun_ajaran' => ..., 'id_kelas' => ..., 'nama_kelas' => ...]

$trackPeriodMeta = static function (int $sid, int $lvl, int $sn, int $taId, string $taStr, int $idKelasHist, string $namaKelasHist) use (&$period_by_lvl_sem): void {
    if ($sid <= 0 || $lvl < 1 || $lvl > 6 || $sn < 1 || $sn > 2) return;
    $cur = $period_by_lvl_sem[$sid][$lvl][$sn] ?? ['id_tahun_ajaran' => 0, 'tahun_ajaran' => '', 'id_kelas' => 0, 'nama_kelas' => ''];
    if ($cur['id_tahun_ajaran'] <= 0 && $taId > 0) $cur['id_tahun_ajaran'] = $taId;
    if ($cur['tahun_ajaran'] === '' && $taStr !== '') $cur['tahun_ajaran'] = $taStr;
    if ($cur['id_kelas'] <= 0 && $idKelasHist > 0) $cur['id_kelas'] = $idKelasHist;
    if ($cur['nama_kelas'] === '' && $namaKelasHist !== '') $cur['nama_kelas'] = $namaKelasHist;
    $period_by_lvl_sem[$sid][$lvl][$sn] = $cur;
};

if ($siswa_to_render) {
    $ids_csv = implode(',', array_map(fn($x) => (int)$x['id_siswa'], $siswa_to_render));

    try {
        $qbi = @mysqli_query($koneksi, "SELECT * FROM buku_induk WHERE school_id = $_bi_sch_id AND id_siswa IN ($ids_csv) ORDER BY id_buku_induk ASC");
        if ($qbi) while ($rb = mysqli_fetch_assoc($qbi)) $bi_map[(int)$rb['id_siswa']] = $rb;
    } catch (Throwable $e) {
    }

    /* 1. Nilai e-Rapor (berbasis riwayat historis tingkat_kelas, semester, tahun_ajaran) */
    if ($has_erapor_nilai) {
        try {
            $kelColJoin = $has_em_kelompok ? "COALESCE(em.kelompok, 'Wajib') AS kelompok" : "'Wajib' AS kelompok";
            $qen = @mysqli_query(
                $koneksi,
                "SELECT en.id_siswa, en.id_tahun_ajaran, en.id_kelas AS id_kelas_hist,
                        COALESCE(k.nama_kelas, '') AS nama_kelas_hist,
                        COALESCE(NULLIF(en.tahun_ajaran,''), ta.tahun_ajaran, '') AS ta_hist,
                        COALESCE(NULLIF(en.tingkat_kelas,0), k.tingkat, 0) AS tingkat_hist,
                        COALESCE(NULLIF(en.semester,0), CASE WHEN LOWER(COALESCE(ta.semester,'')) LIKE '%genap%' THEN 2 ELSE 1 END) AS sem_hist,
                        m.id_mapel, m.nama_mapel,
                        COALESCE(em.urutan, 999) AS urutan, $kelColJoin, en.nilai_rapor, en.deskripsi_final
                 FROM erapor_nilai en
                 LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = en.id_tahun_ajaran
                 LEFT JOIN kelas k ON k.id_kelas = en.id_kelas
                 INNER JOIN mata_pelajaran m ON m.id_mapel = en.id_mapel
                 LEFT JOIN erapor_mapel em ON em.id_mapel = en.id_mapel AND em.tingkat = COALESCE(NULLIF(en.tingkat_kelas,0), k.tingkat) AND em.school_id = $_bi_sch_id
                 WHERE en.school_id = $_bi_sch_id AND en.id_siswa IN ($ids_csv)
                 ORDER BY tingkat_hist ASC, urutan ASC, m.nama_mapel ASC"
            );
            if ($qen) {
                while ($rn = mysqli_fetch_assoc($qen)) {
                    $sid = (int)$rn['id_siswa'];
                    $lvl = (int)$rn['tingkat_hist'];
                    $sn  = (int)$rn['sem_hist'];
                    $ta  = (int)$rn['id_tahun_ajaran'];
                    $ta_str = trim((string)$rn['ta_hist']);
                    $idKlsH = (int)($rn['id_kelas_hist'] ?? 0);
                    $nmKlsH = trim((string)($rn['nama_kelas_hist'] ?? ''));
                    if ($ta > 0 && $lvl >= 1 && $lvl <= 6) {
                        $ta_level_sem_map[$sid][$ta] = ['tingkat' => $lvl, 'sem' => $sn, 'tahun_ajaran' => $ta_str];
                    }
                    $trackPeriodMeta($sid, $lvl, $sn, $ta, $ta_str, $idKlsH, $nmKlsH);
                    $scores_by_student[$sid][] = [
                        'source' => 'erapor',
                        'tingkat' => $lvl,
                        'sem' => $sn,
                        'tahun_ajaran' => $ta_str,
                        'id_mapel' => (int)$rn['id_mapel'],
                        'nama_mapel' => trim((string)$rn['nama_mapel']),
                        'urutan' => (int)$rn['urutan'],
                        'kelompok' => trim((string)($rn['kelompok'] ?? 'Wajib')) ?: 'Wajib',
                        'nilai' => $rn['nilai_rapor'],
                        'deskripsi' => trim((string)($rn['deskripsi_final'] ?? '')),
                    ];
                }
            }
        } catch (Throwable $e) {
        }
    }

    /* 2. Nilai Legacy (fallback jika erapor_nilai belum ada untuk mapel/semester tersebut) */
    try {
        $kelColLg = ($has_erapor_mapel && $has_em_kelompok) ? "COALESCE(em.kelompok, 'Wajib') AS kelompok" : "'Wajib' AS kelompok";
        $qlg = @mysqli_query(
            $koneksi,
            "SELECT n.id_siswa, n.id_tahun_ajaran, n.id_kelas AS id_kelas_hist,
                    COALESCE(k.nama_kelas, '') AS nama_kelas_hist,
                    ta.tahun_ajaran, ta.semester,
                    k.tingkat, m.id_mapel, m.nama_mapel,
                    " . ($has_erapor_mapel ? "COALESCE(em.urutan, 999)" : "999") . " AS urutan,
                    $kelColLg,
                    COALESCE(n.nilai_rapor, n.nilai_akhir) AS nilai_val,
                    COALESCE(n.keterangan, '') AS deskripsi_val
             FROM nilai n
             LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = n.id_tahun_ajaran
             LEFT JOIN kelas k ON k.id_kelas = n.id_kelas
             INNER JOIN mata_pelajaran m ON m.id_mapel = n.id_mapel
             " . ($has_erapor_mapel ? "LEFT JOIN erapor_mapel em ON em.id_mapel = n.id_mapel AND em.tingkat = k.tingkat AND em.school_id = $_bi_sch_id" : "") . "
             WHERE n.school_id = $_bi_sch_id AND n.id_siswa IN ($ids_csv)
             ORDER BY k.tingkat ASC, urutan ASC, m.nama_mapel ASC"
        );
        if ($qlg) {
            while ($rn = mysqli_fetch_assoc($qlg)) {
                $sid = (int)$rn['id_siswa'];
                $lvl = (int)($rn['tingkat'] ?? 0);
                $sn  = stripos((string)($rn['semester'] ?? ''), 'genap') !== false ? 2 : 1;
                $ta  = (int)$rn['id_tahun_ajaran'];
                $ta_str = trim((string)($rn['tahun_ajaran'] ?? ''));
                $idKlsH = (int)($rn['id_kelas_hist'] ?? 0);
                $nmKlsH = trim((string)($rn['nama_kelas_hist'] ?? ''));
                if ($ta > 0 && $lvl >= 1 && $lvl <= 6 && !isset($ta_level_sem_map[$sid][$ta])) {
                    $ta_level_sem_map[$sid][$ta] = ['tingkat' => $lvl, 'sem' => $sn, 'tahun_ajaran' => $ta_str];
                }
                $trackPeriodMeta($sid, $lvl, $sn, $ta, $ta_str, $idKlsH, $nmKlsH);
                $scores_by_student[$sid][] = [
                    'source' => 'legacy',
                    'tingkat' => $lvl,
                    'sem' => $sn,
                    'tahun_ajaran' => $ta_str,
                    'id_mapel' => (int)$rn['id_mapel'],
                    'nama_mapel' => trim((string)$rn['nama_mapel']),
                    'urutan' => (int)$rn['urutan'],
                    'kelompok' => trim((string)($rn['kelompok'] ?? 'Wajib')) ?: 'Wajib',
                    'nilai' => $rn['nilai_val'],
                    'deskripsi' => trim((string)($rn['deskripsi_val'] ?? '')),
                ];
            }
        }
    } catch (Throwable $e) {
    }

    /* 3. Catatan Wali + Sakit/Izin/Alpa Manual e-Rapor (snapshot per tingkat_kelas & semester) */
    if ($has_erapor_catatan) {
        try {
            $qc = @mysqli_query(
                $koneksi,
                "SELECT c.*,
                        COALESCE(k.nama_kelas, '') AS nama_kelas_hist,
                        COALESCE(NULLIF(c.tahun_ajaran,''), ta.tahun_ajaran, '') AS ta_hist,
                        COALESCE(NULLIF(c.tingkat_kelas,0), k.tingkat, 0) AS tingkat_hist,
                        COALESCE(NULLIF(c.semester,0), CASE WHEN LOWER(COALESCE(ta.semester,'')) LIKE '%genap%' THEN 2 ELSE 1 END) AS sem_hist
                 FROM erapor_catatan c
                 LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = c.id_tahun_ajaran
                 LEFT JOIN kelas k ON k.id_kelas = c.id_kelas
                 WHERE c.school_id = $_bi_sch_id AND c.id_siswa IN ($ids_csv)"
            );
            if ($qc) {
                while ($rc = mysqli_fetch_assoc($qc)) {
                    $sid = (int)$rc['id_siswa'];
                    $lvl = (int)$rc['tingkat_hist'];
                    $sn  = (int)$rc['sem_hist'];
                    $ta  = (int)$rc['id_tahun_ajaran'];
                    $ta_str = trim((string)$rc['ta_hist']);
                    if ($ta > 0 && $lvl >= 1 && $lvl <= 6 && !isset($ta_level_sem_map[$sid][$ta])) {
                        $ta_level_sem_map[$sid][$ta] = ['tingkat' => $lvl, 'sem' => $sn, 'tahun_ajaran' => $ta_str];
                    }
                    $trackPeriodMeta($sid, $lvl, $sn, $ta, $ta_str, (int)($rc['id_kelas'] ?? 0), trim((string)($rc['nama_kelas_hist'] ?? '')));
                    if ($lvl >= 1 && $lvl <= 6) {
                        $catatan_by_student[$sid][$lvl][$sn] = $rc;
                    }
                }
            }
        } catch (Throwable $e) {
        }
    }

    /* 4. Ekskul / Pengembangan Diri dari erapor_ekskul */
    if ($has_erapor_ekskul) {
        try {
            $qe = @mysqli_query(
                $koneksi,
                "SELECT ee.*,
                        COALESCE(k.nama_kelas, '') AS nama_kelas_hist,
                        COALESCE(NULLIF(ee.tahun_ajaran,''), ta.tahun_ajaran, '') AS ta_hist,
                        COALESCE(NULLIF(ee.tingkat_kelas,0), k.tingkat, 0) AS tingkat_hist,
                        COALESCE(NULLIF(ee.semester,0), CASE WHEN LOWER(COALESCE(ta.semester,'')) LIKE '%genap%' THEN 2 ELSE 1 END) AS sem_hist
                 FROM erapor_ekskul ee
                 LEFT JOIN kelas k ON k.id_kelas = ee.id_kelas
                 LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = ee.id_tahun_ajaran
                 WHERE ee.school_id = $_bi_sch_id AND ee.id_siswa IN ($ids_csv)
                 ORDER BY ee.id_erapor_ekskul ASC"
            );
            if ($qe) {
                while ($re = mysqli_fetch_assoc($qe)) {
                    $esid = (int)$re['id_siswa'];
                    $ekscLvl = (int)($re['tingkat_hist'] ?? 0);
                    $ekscSem = (int)($re['sem_hist'] ?? 0);
                    $trackPeriodMeta($esid, $ekscLvl, $ekscSem, (int)($re['id_tahun_ajaran'] ?? 0), trim((string)($re['ta_hist'] ?? '')), (int)($re['id_kelas'] ?? 0), trim((string)($re['nama_kelas_hist'] ?? '')));
                    $ekskul_by_student[$esid][] = $re;
                }
            }
        } catch (Throwable $e) {
        }
    }

    /* 4b. Kokurikuler per (tingkat, semester) untuk Lampiran Nilai Lintas Kurikulum */
    if ($has_erapor_kok && $format_cetak !== 'standar') {
        try {
            $qkok = @mysqli_query(
                $koneksi,
                "SELECT ks.id_siswa, ks.id_tahun_ajaran, ks.id_kelas,
                        COALESCE(k.nama_kelas, '') AS nama_kelas_hist,
                        COALESCE(NULLIF(ks.tahun_ajaran,''), ta.tahun_ajaran, '') AS ta_hist,
                        COALESCE(NULLIF(ks.tingkat_kelas,0), k.tingkat, 0) AS tingkat_hist,
                        COALESCE(NULLIF(ks.semester,0), CASE WHEN LOWER(COALESCE(ta.semester,'')) LIKE '%genap%' THEN 2 ELSE 1 END) AS sem_hist,
                        kt.nama_tema, ks.predikat, ks.deskripsi
                 FROM erapor_kokurikuler_siswa ks
                 INNER JOIN erapor_kokurikuler_tema kt ON kt.id_tema = ks.id_tema
                 LEFT JOIN kelas k ON k.id_kelas = ks.id_kelas
                 LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = ks.id_tahun_ajaran
                 WHERE ks.school_id = $_bi_sch_id AND ks.id_siswa IN ($ids_csv)
                 ORDER BY kt.urutan ASC, kt.id_tema ASC"
            );
            if ($qkok) {
                while ($rk = mysqli_fetch_assoc($qkok)) {
                    $ksid = (int)$rk['id_siswa'];
                    $klvl = (int)$rk['tingkat_hist'];
                    $ksn  = (int)$rk['sem_hist'];
                    if ($klvl >= 1 && $klvl <= 6 && ($ksn === 1 || $ksn === 2)) {
                        $trackPeriodMeta($ksid, $klvl, $ksn, (int)($rk['id_tahun_ajaran'] ?? 0), trim((string)($rk['ta_hist'] ?? '')), (int)($rk['id_kelas'] ?? 0), trim((string)($rk['nama_kelas_hist'] ?? '')));
                        $kDesk = trim((string)($rk['deskripsi'] ?? ''));
                        if ($kDesk !== '') {
                            $kok_by_student[$ksid][$klvl][$ksn][] = [
                                'tema' => trim((string)($rk['nama_tema'] ?? '')),
                                'deskripsi' => $kDesk,
                            ];
                        }
                    }
                }
            }
        } catch (Throwable $e) {
        }
    }

    /* 5. Rekap Absensi Siswa per (tingkat_kelas, semester) */
    try {
        $qa = @mysqli_query(
            $koneksi,
            "SELECT a.id_siswa, a.id_tahun_ajaran,
                    COALESCE(NULLIF(a.tingkat_kelas,0), k.tingkat, 0) AS lvl,
                    COALESCE(NULLIF(a.semester,0), CASE WHEN LOWER(COALESCE(ta.semester,'')) LIKE '%genap%' THEN 2 ELSE 1 END) AS sn,
                    LOWER(a.status) AS st, COUNT(*) AS jml
             FROM absensi_siswa a
             LEFT JOIN kelas k ON k.id_kelas = a.id_kelas
             LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = a.id_tahun_ajaran
             WHERE a.school_id = $_bi_sch_id AND a.id_siswa IN ($ids_csv)
             GROUP BY a.id_siswa, a.id_tahun_ajaran, lvl, sn, LOWER(a.status)"
        );
        if ($qa) {
            while ($ra = mysqli_fetch_assoc($qa)) {
                $sid = (int)$ra['id_siswa'];
                $lvl = (int)$ra['lvl'];
                $sn  = (int)$ra['sn'];
                $ta  = (int)$ra['id_tahun_ajaran'];
                if ($lvl <= 0 && $ta > 0 && isset($ta_level_sem_map[$sid][$ta])) {
                    $lvl = (int)$ta_level_sem_map[$sid][$ta]['tingkat'];
                }
                if ($lvl < 1 || $lvl > 6) continue;
                $st  = trim((string)$ra['st']);
                $jml = (int)$ra['jml'];
                if (!isset($absensi_by_student[$sid][$lvl][$sn])) {
                    $absensi_by_student[$sid][$lvl][$sn] = ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
                }
                if ($st === 'sakit') $absensi_by_student[$sid][$lvl][$sn]['sakit'] += $jml;
                elseif ($st === 'izin') $absensi_by_student[$sid][$lvl][$sn]['izin'] += $jml;
                elseif ($st === 'alpa' || $st === 'alpha') $absensi_by_student[$sid][$lvl][$sn]['alpa'] += $jml;
            }
        }
    } catch (Throwable $e) {
    }
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
/* ---------- Screen UI (SICIBU Glassmorphism & 4 Themes) ---------- */
.bi-cetak-page { max-width: 1240px; margin: 0 auto; }
.bi-cetak-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px; padding: 20px 22px; margin-bottom: 16px; }
.bi-cetak-head h1 { margin: 0 0 4px; font-size: 22px; font-weight: 800; color: var(--play-text); }
.bi-cetak-head p { margin: 0; font-size: 13.5px; color: var(--play-muted); }

.bi-cetak-panel { padding: 18px 20px; margin-bottom: 16px; }
.bi-cetak-filters { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; }
.bi-cetak-filters .fld { flex: 1 1 240px; }
.bi-cetak-filters label { display: block; font-size: 11.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; color: var(--play-muted); margin-bottom: 5px; }
.bi-fc { width: 100%; height: 42px; border-radius: 12px; padding: 0 12px; border: 1.5px solid var(--play-border); background: rgba(255,255,255,0.75); color: var(--play-text); font-size: 13.5px; box-sizing: border-box; }
.bi-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-height: 40px; border: 1.5px solid var(--play-border); border-radius: 999px; padding: 0 18px; font-weight: 700; font-size: 13px; cursor: pointer; text-decoration: none; background: rgba(255,255,255,0.78); color: var(--play-text); }
.bi-btn.primary { background: var(--play-cta); color: #fff !important; border-color: transparent; box-shadow: 0 8px 20px rgba(37,99,235,0.25); }
.bi-btn.emerald { background: linear-gradient(135deg, #10b981, #059669); color: #fff !important; border-color: transparent; }
.bi-btn.purple { background: linear-gradient(135deg, #6366f1, #8b5cf6); color: #fff !important; border-color: transparent; }
.bi-btn.sm { min-height: 32px; padding: 0 12px; font-size: 12px; }

.bi-note { padding: 12px 15px; border-radius: 14px; background: rgba(14,165,233,0.12); border: 1px solid rgba(14,165,233,0.28); color: var(--play-text); font-size: 13px; margin-bottom: 14px; }

.bi-table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; border-radius: 14px; border: 1px solid var(--play-border); }
.bi-dir-tbl { width: 100%; min-width: 680px; border-collapse: collapse; font-size: 13px; }
.bi-dir-tbl th { text-align: left; padding: 10px 12px; font-size: 11.5px; font-weight: 800; text-transform: uppercase; color: var(--play-muted); background: rgba(148,163,184,0.12); border-bottom: 1px solid var(--play-border); }
.bi-dir-tbl td { padding: 9px 12px; color: var(--play-text); border-bottom: 1px solid var(--play-border); vertical-align: middle; }
.bi-dir-tbl tr.active td { background: rgba(37,99,235,0.10); }

html[data-theme="neon"] .bi-fc,
html[data-ui-theme="neon"] .bi-fc,
html[data-theme="cyber"] .bi-fc,
html[data-ui-theme="cyber"] .bi-fc { background: #0F1E36 !important; color: #FFFFFF !important; border-color: rgba(0, 229, 255, 0.32) !important; }
html[data-theme="neon"] .bi-btn:not(.primary):not(.emerald):not(.purple),
html[data-ui-theme="neon"] .bi-btn:not(.primary):not(.emerald):not(.purple),
html[data-theme="cyber"] .bi-btn:not(.primary):not(.emerald):not(.purple),
html[data-ui-theme="cyber"] .bi-btn:not(.primary):not(.emerald):not(.purple) { background: #0F1E36 !important; color: #F8FAFC !important; border-color: rgba(0, 229, 255, 0.34) !important; }

/* Preview horizontal scroll wrapper so A4 Landscape fits mobile/tablet screens */
.bi-preview-scroll { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; padding-bottom: 12px; }

/* ---------- Official Print Sheets (Clean Black-on-White, NO Outer Frame, Full Balanced A4 Layout) ---------- */
.bi-sheet {
  background: #ffffff;
  color: #000000;
  font-family: 'Times New Roman', Times, serif;
  margin: 0 auto 22px;
  box-sizing: border-box;
  box-shadow: 0 18px 46px rgba(15, 23, 42, 0.20);
  border-radius: 6px;
}
.bi-sheet.bi-portrait {
  width: 210mm;
  min-height: 296mm;
  padding: 10.5mm 14mm 10mm;
  font-size: 9.6pt;
  line-height: 1.32;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 6px;
  page-break-after: always;
  break-after: page;
}
.bi-sheet.bi-landscape {
  width: 297mm;
  min-height: 209mm;
  padding: 9mm 12mm 8.5mm;
  font-size: 8.6pt;
  line-height: 1.24;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 6px;
  page-break-after: always;
  break-after: page;
}
.bi-sheet:last-child { page-break-after: auto; break-after: auto; }

.bi-flex-top, .bi-flex-mid, .bi-flex-bot { width: 100%; }
.bi-flex-mid { flex: 1 0 auto; display: flex; flex-direction: column; justify-content: flex-start; }

/* Kop Sekolah Resmi Halaman 1 */
.bi-kop {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
  padding-bottom: 6px;
  margin-bottom: 7px;
  border-bottom: 3px double #000000;
  position: relative;
}
.bi-kop-logo {
  width: 50px;
  height: 50px;
  object-fit: contain;
  flex: 0 0 50px;
}
.bi-kop-txt {
  text-align: center;
  line-height: 1.22;
}
.bi-kop-inst { font-size: 10pt; font-weight: 700; letter-spacing: 0.4px; text-transform: uppercase; }
.bi-kop-sch { font-size: 13pt; font-weight: 700; letter-spacing: 0.6px; text-transform: uppercase; margin: 1px 0; }
.bi-kop-addr { font-size: 8.6pt; color: #111827; }

.bi-doc-title {
  text-align: center;
  font-size: 12pt;
  font-weight: 700;
  letter-spacing: 0.9px;
  text-transform: uppercase;
  margin: 2px 0 6px;
}

/* Strip Identitas Kunci 4 Kolom */
.bi-key-strip {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  border: 1px solid #475569;
  border-radius: 3px;
  margin-bottom: 6px;
  background: #f8fafc;
}
.bi-key-cell {
  padding: 4px 7px;
  border-right: 1px solid #cbd5e1;
}
.bi-key-cell:last-child { border-right: 0; }
.bi-key-lbl { font-size: 7.6pt; text-transform: uppercase; letter-spacing: 0.3px; color: #475569; font-weight: 700; }
.bi-key-val { font-size: 9.5pt; font-weight: 700; color: #000000; margin-top: 1px; word-break: break-word; }

/* Strip Header Halaman 2 */
.bi-p2-top {
  display: flex;
  justify-content: space-between;
  align-items: baseline;
  gap: 8px;
  border-bottom: 1.5px solid #000000;
  padding-bottom: 4px;
  margin-bottom: 5px;
  font-size: 8.3pt;
  white-space: nowrap;
}
.bi-p2-top strong.ttl { font-size: 9.2pt; text-transform: uppercase; letter-spacing: 0.3px; }

/* Section Banner */
.bi-p-sec {
  font-size: 9.8pt;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.35px;
  margin: 8px 0 4px;
  padding: 3.5px 8px;
  background: #f1f5f9;
  border-left: 3px solid #000000;
  border-top: 1px solid #94a3b8;
  border-bottom: 1px solid #94a3b8;
}
.bi-p1-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 31mm;
  gap: 4.5mm;
  align-items: start;
}
.bi-photo-box {
  width: 30mm;
  height: 40mm;
  border: 1px solid #000;
  display: flex;
  align-items: center;
  justify-content: center;
  text-align: center;
  font-size: 8.5pt;
  color: #444;
  overflow: hidden;
  background: #fff;
  margin-top: 2px;
}
.bi-photo-box img { width: 100%; height: 100%; object-fit: cover; }

.bi-list-tbl {
  width: 100%;
  border-collapse: collapse;
  font-size: 9.5pt;
}
.bi-list-tbl td {
  padding: 2.2px 2px;
  vertical-align: top;
  border-bottom: 1px dotted #d1d5db;
}
.bi-list-tbl tr.no-line td { border-bottom: 0; font-weight: 700; padding-top: 4px; }
.bi-list-tbl tr:last-child td { border-bottom: 0; }
.bi-list-tbl td.no { width: 22px; text-align: left; }
.bi-list-tbl td.subno { width: 22px; padding-left: 10px; }
.bi-list-tbl td.lbl { width: 208px; }
.bi-list-tbl td.lbl-wide { width: 255px; white-space: nowrap; }
.bi-list-tbl td.sep { width: 12px; text-align: center; }
.bi-list-tbl td.val { word-break: break-word; }

/* Jasmani & Plain Tables */
.bi-grid-tbl {
  width: 100%;
  border-collapse: collapse;
  margin: 4px 0 7px;
  font-size: 8.9pt;
}
.bi-grid-tbl th, .bi-grid-tbl td {
  border: 1px solid #000;
  padding: 4px 5px;
  vertical-align: middle;
  text-align: center;
}
.bi-grid-tbl th { font-weight: 700; background: #f1f5f9; }
.bi-grid-tbl td.left, .bi-grid-tbl th.left { text-align: left; }

.bi-p2-bottom-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 31mm;
  gap: 5mm;
  align-items: start;
}

/* Blok Pengesahan / Tanda Tangan Portrait (Halaman 1 & 2) */
.bi-sign-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14mm;
  padding-top: 6px;
  border-top: 1px solid #94a3b8;
  font-size: 9.2pt;
  line-height: 1.3;
  break-inside: avoid;
}
.bi-sign-col { text-align: left; }
.bi-sign-col.right { padding-left: 18mm; }
.bi-sign-space { height: 34px; }
.bi-meta-reg { font-size: 8.6pt; color: #334155; margin-bottom: 5px; line-height: 1.35; }
.bi-page-foot {
  margin-top: 6px;
  padding-top: 3px;
  border-top: 1px solid #cbd5e1;
  display: flex;
  justify-content: space-between;
  font-size: 7.8pt;
  color: #475569;
}

/* Page 3 Landscape Score Recap */
.bi-p3-head {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: baseline;
  padding-bottom: 4px;
  border-bottom: 1.5px solid #000000;
  margin-bottom: 2px;
}
.bi-p3-title {
  font-size: 11pt;
  font-weight: 700;
  text-transform: uppercase;
  margin: 0;
}
.bi-p3-ident {
  font-size: 9pt;
}
.bi-p3-ident span { margin-left: 12px; }

.bi-recap-tbl {
  width: 100%;
  border-collapse: collapse;
  table-layout: fixed;
  font-size: 7.7pt;
  line-height: 1.15;
}
.bi-recap-tbl th, .bi-recap-tbl td {
  border: 1px solid #000;
  padding: 1.8px 3px;
  text-align: center;
  vertical-align: middle;
  word-wrap: break-word;
}
.bi-recap-tbl th { font-weight: 700; background: #f1f5f9 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.bi-recap-tbl td.left, .bi-recap-tbl th.left { text-align: left; padding-left: 5px; line-height: 1.12; }
.bi-recap-tbl tr.sec-row td { font-weight: 700; background: #e2e8f0 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.bi-recap-tbl tr.sum-row td { font-weight: 700; }

.bi-p3-sign-wrap {
  margin-top: 4px;
  display: flex;
  justify-content: space-between;
  align-items: flex-end;
  gap: 14px;
  font-size: 8.6pt;
  break-inside: avoid;
}
.bi-p3-catatan {
  max-width: 155mm;
  font-size: 7.8pt;
  color: #334155;
  line-height: 1.3;
}
.bi-p3-sign-box {
  width: 235px;
  text-align: left;
  line-height: 1.28;
}
.bi-p3-sign-space { height: 26px; }

/* ---------- Lampiran Data Nilai Lengkap per Kelas (Semester 1 & 2 — Lintas Kurikulum) ---------- */
.bi-sheet.bi-portrait.bi-nilai-sheet {
  padding: 9.5mm 13mm 9mm;
  font-size: 8.7pt;
  line-height: 1.25;
  gap: 4px;
}
.bi-nilai-kop {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  padding-bottom: 4px;
  border-bottom: 2.5px double #000000;
  margin-bottom: 4px;
}
.bi-nilai-kop-left { font-size: 8.2pt; line-height: 1.2; }
.bi-nilai-kop-left b { font-size: 9.5pt; letter-spacing: 0.3px; display: block; }
.bi-nilai-kop-right { text-align: right; font-size: 7.8pt; color: #334155; }
.bi-nilai-title {
  text-align: center;
  font-size: 11pt;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.55px;
  margin: 2px 0 4px;
}
.bi-nilai-meta {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 4px;
  font-size: 8.7pt;
}
.bi-nilai-meta td {
  padding: 1.2px 4px;
  vertical-align: top;
}
.bi-nilai-meta td.lbl { width: 92px; font-weight: 700; }
.bi-nilai-meta td.sep { width: 10px; text-align: center; }

.bi-nilai-sec {
  font-size: 8.4pt;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.2px;
  margin: 4px 0 2px;
}
.bi-nilai-tbl {
  width: 100%;
  border-collapse: collapse;
  margin-bottom: 4px;
  font-size: 8pt;
  line-height: 1.22;
  color: #000000;
}
.bi-nilai-tbl th, .bi-nilai-tbl td {
  border: 1px solid #000000;
  padding: 2.4px 5px;
  vertical-align: top;
  color: #000000;
  background: #ffffff;
}
.bi-nilai-tbl thead th {
  background: #f1f5f9 !important;
  font-weight: 700;
  text-align: center;
  vertical-align: middle;
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}
.bi-nilai-tbl td.no { width: 25px; text-align: center; }
.bi-nilai-tbl td.val { width: 42px; text-align: center; font-weight: 700; vertical-align: middle; }
.bi-nilai-tbl td.pred { width: 72px; text-align: center; vertical-align: middle; }
.bi-nilai-tbl tr.grp td {
  font-weight: 700;
  background: #e2e8f0 !important;
  padding: 2px 5px;
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}
.bi-nilai-tbl tr.sum td {
  font-weight: 700;
  background: #f8fafc !important;
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}
.bi-nilai-box {
  border: 1px solid #000000;
  padding: 3.5px 6px;
  margin-bottom: 4px;
  font-size: 8pt;
  line-height: 1.25;
}
.bi-nilai-box-row + .bi-nilai-box-row {
  margin-top: 3px;
  padding-top: 3px;
  border-top: 1px dashed #94a3b8;
}
.bi-nilai-blank-line {
  border-bottom: 1px dotted #94a3b8;
  height: 12px;
  margin-top: 1px;
}
.bi-nilai-bottom-grid {
  display: grid;
  grid-template-columns: 175px 1fr;
  gap: 8px;
  align-items: stretch;
  margin-top: 3px;
  break-inside: avoid;
}
.bi-nilai-abs-tbl {
  width: 100%;
  border-collapse: collapse;
  font-size: 8pt;
}
.bi-nilai-abs-tbl th, .bi-nilai-abs-tbl td {
  border: 1px solid #000000;
  padding: 2.2px 5px;
}
.bi-nilai-abs-tbl th {
  background: #f1f5f9 !important;
  font-weight: 700;
  text-align: center;
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}
.bi-nilai-decision {
  border: 1px solid #000000;
  padding: 4px 7px;
  font-size: 8pt;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
}
.bi-nilai-sign-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 24px;
  margin-top: 6px;
  font-size: 8.3pt;
  line-height: 1.24;
  break-inside: avoid;
}
.bi-nilai-sign-col { text-align: left; padding-left: 16px; }
.bi-nilai-sign-space { height: 28px; }

/* ---------- CSS @page Named Pages (Portrait Pages 1-2, Landscape Page 3, Detail Portrait) ---------- */
@page biPortrait {
  size: A4 portrait;
  margin: 0;
}
@page biLandscape {
  size: A4 landscape;
  margin: 0;
}
@page biDetail {
  size: A4 portrait;
  margin: 10mm 13mm;
}

@media print {
  html, body {
    width: auto !important;
    height: auto !important;
    background: #ffffff !important;
    color: #000000 !important;
    margin: 0 !important;
    padding: 0 !important;
    overflow: visible !important;
  }
  .main-content {
    margin: 0 !important;
    padding: 0 !important;
    width: auto !important;
    min-width: 0 !important;
  }
  .bi-cetak-page, .bi-preview-scroll, .print-only {
    max-width: none !important;
    width: auto !important;
    margin: 0 !important;
    padding: 0 !important;
    overflow: visible !important;
  }
  .no-print { display: none !important; }

  .bi-sheet {
    margin: 0 !important;
    border: none !important;
    border-radius: 0 !important;
    box-shadow: none !important;
    background: #ffffff !important;
    color: #000000 !important;
  }
  .bi-sheet.bi-portrait {
    page: biPortrait;
    width: 210mm !important;
    height: 296mm !important;
    min-height: 296mm !important;
    display: flex !important;
    flex-direction: column !important;
    justify-content: space-between !important;
    padding: 10.5mm 14mm 9.5mm !important;
    page-break-inside: avoid !important;
    break-inside: avoid !important;
  }
  .bi-sheet.bi-landscape {
    page: biLandscape;
    width: 297mm !important;
    height: 209mm !important;
    min-height: 209mm !important;
    display: flex !important;
    flex-direction: column !important;
    justify-content: space-between !important;
    padding: 7mm 11mm 6mm !important;
    page-break-inside: avoid !important;
    break-inside: avoid !important;
  }
  .bi-sheet.bi-portrait.bi-nilai-sheet {
    page: biDetail !important;
    width: 100% !important;
    height: auto !important;
    min-height: 0 !important;
    padding: 0 !important;
    display: block !important;
    page-break-inside: auto !important;
    break-inside: auto !important;
    page-break-after: always !important;
    break-after: page !important;
  }
  .bi-sheet:last-child,
  .bi-sheet.bi-portrait.bi-nilai-sheet:last-child {
    page-break-after: auto !important;
    break-after: auto !important;
  }
  .bi-nilai-tbl thead { display: table-header-group; }
  .bi-nilai-tbl tr { break-inside: avoid; page-break-inside: avoid; }
}
</style>

<main class="main-content">
<div class="bi-cetak-page">

  <div class="bi-cetak-head glass-card no-print">
    <div>
      <h1>🖨️ Cetak Buku Induk &amp; Data Nilai Siswa</h1>
      <p>Mendukung format standar 3 Halaman (Biodata + Rekap 1–6) maupun Lampiran Data Nilai Lengkap Semester 1 &amp; 2 per kelas (Lintas Kurikulum).</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a class="bi-btn" href="index.php<?= $id_siswa_req > 0 ? '?id=' . $id_siswa_req : ($id_kelas > 0 ? '?id_kelas=' . $id_kelas : '') ?>">← Kembali ke Editor</a>
      <?php if ($siswa_to_render):
        $printBtnTxt = $massal
            ? 'Semua (' . count($siswa_to_render) . ' Siswa)'
            : ($format_cetak === 'nilai_detail' ? 'Data Nilai S.1 & S.2' : ($format_cetak === 'lengkap' ? 'Buku Induk Lengkap' : 'Pratinjau Ini (3 Hal)'));
      ?>
        <button type="button" class="bi-btn emerald" onclick="window.print()">🖨️ Cetak <?= bi_cetak_h($printBtnTxt) ?></button>
      <?php endif; ?>
      <?php if (count($siswa_all) > 1):
        $mass_url = 'cetak_masal.php?' . http_build_query(array_filter([
            'id_kelas' => $id_kelas > 0 ? $id_kelas : null,
            'status' => $status_filter,
            'tahun_lulus' => $tahun_lulus_filter !== '' ? $tahun_lulus_filter : null,
            'format' => $format_cetak !== 'standar' ? $format_cetak : null,
            'tingkat_detail' => $tingkat_detail !== 'auto' ? $tingkat_detail : null,
            'sem_detail' => $sem_detail !== 'both' ? $sem_detail : null,
            'massal' => '1',
        ], fn($v) => $v !== null));
      ?>
        <a class="bi-btn purple" href="<?= bi_cetak_h($mass_url) ?>" onclick="return confirm('Muat &amp; cetak seluruh <?= count($siswa_all) ?> siswa sesuai filter &amp; format ini?')">
          📚 Cetak Semua Filter Ini (<?= count($siswa_all) ?> Siswa)
        </a>
      <?php endif; ?>
    </div>
  </div>

  <div class="bi-cetak-panel glass-card no-print">
    <form method="get" action="cetak_masal.php" class="bi-cetak-filters">
      <div class="fld">
        <label>Format Cetak</label>
        <select name="format" class="bi-fc" onchange="this.form.submit()">
          <option value="standar" <?= $format_cetak === 'standar' ? 'selected' : '' ?>>Standar 3 Hal (Biodata + Rekap 1–6)</option>
          <option value="nilai_detail" <?= $format_cetak === 'nilai_detail' ? 'selected' : '' ?>>Data Nilai S.1 &amp; S.2 per Kelas (Lintas Zaman)</option>
          <option value="lengkap" <?= $format_cetak === 'lengkap' ? 'selected' : '' ?>>Lengkap (3 Hal + Data Nilai S.1 &amp; S.2)</option>
        </select>
      </div>
      <?php if ($format_cetak !== 'standar'): ?>
      <div class="fld" style="flex:1 1 190px">
        <label>Tingkat Nilai</label>
        <select name="tingkat_detail" class="bi-fc" onchange="this.form.submit()">
          <option value="auto" <?= $tingkat_detail === 'auto' ? 'selected' : '' ?>>Otomatis (Kelas Ada Data/Aktif)</option>
          <option value="all" <?= $tingkat_detail === 'all' ? 'selected' : '' ?>>Semua Kelas 1–6 (Termasuk Blangko)</option>
          <?php for ($tkD = 1; $tkD <= 6; $tkD++): ?>
            <option value="<?= $tkD ?>" <?= $tingkat_detail === (string)$tkD ? 'selected' : '' ?>>Khusus Kelas <?= $tkD ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="fld" style="flex:1 1 170px">
        <label>Semester Nilai</label>
        <select name="sem_detail" class="bi-fc" onchange="this.form.submit()">
          <option value="both" <?= $sem_detail === 'both' ? 'selected' : '' ?>>Semester 1 &amp; Semester 2</option>
          <option value="1" <?= $sem_detail === '1' ? 'selected' : '' ?>>Semester 1 (Ganjil) Saja</option>
          <option value="2" <?= $sem_detail === '2' ? 'selected' : '' ?>>Semester 2 (Genap) Saja</option>
        </select>
      </div>
      <?php endif; ?>
      <div class="fld">
        <label>Status Siswa</label>
        <select name="status" class="bi-fc" onchange="this.form.submit()">
          <?php foreach (['Aktif' => 'Aktif', 'Lulus' => 'Lulus / Alumni', 'keluar' => 'Mutasi / Keluar', 'Semua' => 'Semua Status'] as $stK => $stV): ?>
            <option value="<?= $stK ?>" <?= $status_filter === $stK ? 'selected' : '' ?>><?= $stV ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fld">
        <label>Pilih Kelas</label>
        <select name="id_kelas" class="bi-fc" onchange="this.form.submit()">
          <option value="0">— Semua Kelas —</option>
          <?php foreach ($kelas_list as $k): ?>
            <option value="<?= (int)$k['id_kelas'] ?>" <?= $id_kelas === (int)$k['id_kelas'] ? 'selected' : '' ?>>
              <?= bi_cetak_h(sicibu_format_kelas((string)$k['nama_kelas'])) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fld">
        <label>Tahun Lulus (Alumni)</label>
        <select name="tahun_lulus" class="bi-fc" onchange="this.form.submit()">
          <option value="">Semua Tahun Lulus</option>
          <?php foreach ($tahun_lulus_opts as $tlOpt): ?>
            <option value="<?= bi_cetak_h($tlOpt) ?>" <?= $tahun_lulus_filter === $tlOpt ? 'selected' : '' ?>>Lulus <?= bi_cetak_h($tlOpt) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fld">
        <label>Filter 1 Siswa (Opsional)</label>
        <select name="id_siswa" class="bi-fc" onchange="this.form.submit()">
          <option value="0">— Tampilkan Pratinjau Siswa Pertama —</option>
          <?php foreach ($siswa_all as $sa): ?>
            <option value="<?= (int)$sa['id_siswa'] ?>" <?= $id_siswa_req === (int)$sa['id_siswa'] ? 'selected' : '' ?>>
              <?= bi_cetak_h($sa['nama_siswa']) ?> (NIS: <?= bi_cetak_h($sa['nis'] ?: '-') ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <button type="submit" class="bi-btn primary">🔍 Tampilkan</button>
      </div>
    </form>

    <?php if ($siswa_all && !$massal && $id_siswa_req === 0 && count($siswa_all) > 1): ?>
      <div class="bi-note" style="margin-top:14px;margin-bottom:0;">
        📄 Sedang menampilkan pratinjau <strong>1 siswa pertama</strong><?= $format_cetak === 'standar' ? ' (3 halaman)' : ($format_cetak === 'nilai_detail' ? ' (Lampiran Data Nilai S.1 &amp; S.2)' : ' (Lengkap)') ?> agar ringan saat dibuka. Pilih siswa dari daftar di bawah untuk cetak per siswa, atau klik tombol <strong>Cetak Semua Filter Ini (<?= count($siswa_all) ?> Siswa)</strong> di kanan atas.
      </div>
    <?php endif; ?>
  </div>

  <?php if ($siswa_all): ?>
    <div class="bi-cetak-panel glass-card no-print">
      <div style="font-size:15px;font-weight:800;margin-bottom:10px;color:var(--play-text);">
        Daftar Siswa <?= $id_kelas > 0 ? bi_cetak_h(sicibu_format_kelas((string)($kelas_terpilih['nama_kelas'] ?? '-'))) : 'Semua Kelas' ?> · Status: <?= bi_cetak_h($status_filter) ?> (<?= count($siswa_all) ?> Siswa)
      </div>
      <div class="bi-table-wrap">
        <table class="bi-dir-tbl">
          <thead>
            <tr>
              <th style="width:45px">No</th>
              <th>Nama Siswa</th>
              <th>NIPD / NISN</th>
              <th>NIK</th>
              <th style="width:220px">Aksi Cetak / Edit</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($siswa_all as $idx => $sa):
              $sidRow = (int)$sa['id_siswa'];
              $is_curr = ($id_siswa_req === $sidRow || ($id_siswa_req === 0 && !$massal && $idx === 0));
            ?>
              <tr class="<?= $is_curr ? 'active' : '' ?>">
                <td><?= $idx + 1 ?></td>
                <td><strong><?= bi_cetak_h($sa['nama_siswa']) ?></strong></td>
                <td><?= bi_cetak_h($sa['nis'] ?: '-') ?> / <?= bi_cetak_h($sa['nisn'] ?: '-') ?></td>
                <td><?= bi_cetak_h($sa['nik'] ?: '-') ?></td>
                <td>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <a class="bi-btn sm primary" href="cetak_masal.php?id_kelas=<?= $id_kelas ?>&id_siswa=<?= $sidRow ?>&perorangan=1&format=standar">🖨️ 3 Hal</a>
                    <a class="bi-btn sm emerald" href="cetak_masal.php?id_kelas=<?= $id_kelas ?>&id_siswa=<?= $sidRow ?>&perorangan=1&format=nilai_detail">📋 Nilai S.1–S.2</a>
                    <a class="bi-btn sm" href="index.php?id=<?= $sidRow ?>&id_kelas=<?= $id_kelas ?>#editorBukuInduk">✏️ Edit</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <div class="bi-preview-scroll">
  <div class="print-only">
  <?php if (!$siswa_to_render): ?>
    <div class="glass-card" style="padding:36px;text-align:center;color:var(--play-muted);">
      Belum ada peserta didik pada kelas terpilih.
    </div>
  <?php endif; ?>

  <?php foreach ($siswa_to_render as $s):
      $sid = (int)$s['id_siswa'];
      $book = $bi_map[$sid] ?? [];
      $d = array_merge($s, $book);
      $get = fn(array $keys, string $def = '-') => bi_cetak_v($d, $keys, $def);

      $foto = bi_cetak_foto($sid, $s['foto'] ?? '');
      $jk_str = strtoupper($get(['jenis_kelamin'], '')) === 'P' ? 'Perempuan' : (strtoupper($get(['jenis_kelamin'], '')) === 'L' ? 'Laki-laki' : '-');

      $ttl_tempat = $get(['tempat_lahir'], '');
      $ttl_tgl = bi_cetak_tgl($get(['tanggal_lahir'], ''));
      $ttl_full = ($ttl_tempat !== '' && $ttl_tgl !== '-') ? ($ttl_tempat . ', ' . $ttl_tgl) : ($ttl_tempat ?: $ttl_tgl);

      $akta = $get(['no_registrasi_akta_lahir', 'no_akta'], '');
      $ttl_akta = $ttl_full . ($akta !== '' ? ' (Akta: ' . $akta . ')' : '');

      $alamat_parts = array_filter([
          $get(['alamat'], ''),
          ($get(['rt'], '') !== '' || $get(['rw'], '') !== '') ? 'RT ' . $get(['rt'], '-') . '/RW ' . $get(['rw'], '-') : '',
          $get(['dusun'], ''),
          $get(['kelurahan'], ''),
          $get(['kecamatan'], ''),
      ], fn($x) => trim($x) !== '' && trim($x) !== '-');
      $alamat_lengkap = $alamat_parts ? implode(', ', $alamat_parts) : '-';

      $curr_tingkat = (int)($s['tingkat_sekarang'] ?? 1);
      if ($curr_tingkat < 1 || $curr_tingkat > 6) $curr_tingkat = 1;
      $curr_ta = trim((string)($s['tahun_ajaran_kelas'] ?? '')) ?: $active_ta_label;

      /* Peta Tahun Ajaran per Tingkat 1..6 */
      $ta_per_tingkat = [];
      $ta_level_sem_map[$sid] = $ta_level_sem_map[$sid] ?? [];
      if ($active_ta_id > 0 && !isset($ta_level_sem_map[$sid][$active_ta_id])) {
          $sn_act = stripos((string)($ta_aktif_ctx['semester'] ?? ''), 'genap') !== false ? 2 : 1;
          $ta_level_sem_map[$sid][$active_ta_id] = ['tingkat' => $curr_tingkat, 'sem' => $sn_act, 'tahun_ajaran' => $curr_ta];
      }
      foreach ($ta_level_sem_map[$sid] as $info) {
          $t = (int)$info['tingkat'];
          if ($t >= 1 && $t <= 6 && !empty($info['tahun_ajaran'])) {
              $ta_per_tingkat[$t] = $info['tahun_ajaran'];
          }
      }
      for ($k = 1; $k <= 6; $k++) {
          $manual_yr = trim((string)($book['jasmani_tahun_' . $k] ?? ''));
          if ($manual_yr !== '') $ta_per_tingkat[$k] = $manual_yr;
      }
      if (empty($ta_per_tingkat[$curr_tingkat])) {
          $ta_per_tingkat[$curr_tingkat] = $curr_ta;
      }

      /* Status keluar/lulus siswa saat ini + helper keputusan naik tingkat (dipakai Hal. 3 & Lampiran Nilai) */
      $st_siswa_curr = trim((string)($s['status_siswa'] ?? 'Aktif'));
      $is_lulus     = (strcasecmp($st_siswa_curr, 'Lulus') === 0);
      $is_mutasi    = in_array(strtolower($st_siswa_curr), ['mutasi', 'pindah'], true);
      $is_berhenti  = (strcasecmp($st_siswa_curr, 'Berhenti') === 0);
      $is_meninggal = (strcasecmp($st_siswa_curr, 'Meninggal') === 0);
      $is_keluar    = ($is_berhenti || $is_meninggal);

      /* Agregasi Nilai Dinamis Lintas Kurikulum (Halaman 3 & Lampiran Detail S.1/S.2) */
      $raw_scores = $scores_by_student[$sid] ?? [];
      $score_grid = []; // [mapel_key][tingkat][sem] = numeric|string
      $detail_scores = []; // [tingkat][sem][mapel_key] => ['nama_mapel'=>..,'kelompok'=>..,'urutan'=>..,'nilai'=>..,'deskripsi'=>..]
      $ordered_subjects = []; // [mapel_key] => ['name' => ..., 'urutan' => ...]

      foreach ($raw_scores as $rs) {
          $lvl = (int)$rs['tingkat'];
          $sn  = (int)$rs['sem'];
          if ($lvl < 1 || $lvl > 6) continue;
          $mname = trim((string)$rs['nama_mapel']);
          if ($mname === '') continue;
          $mkey = mb_strtolower(preg_replace('/\s+/u', ' ', $mname), 'UTF-8');
          $mkel = trim((string)($rs['kelompok'] ?? 'Wajib')) ?: 'Wajib';
          $murt = (int)($rs['urutan'] ?? 999);
          $mdesk = trim((string)($rs['deskripsi'] ?? ''));

          if (!isset($ordered_subjects[$mkey])) {
              $ordered_subjects[$mkey] = ['name' => $mname, 'urutan' => $murt];
          }
          $valFmt = '';
          if ($rs['nilai'] !== null && $rs['nilai'] !== '') {
              $valFmt = is_numeric($rs['nilai'])
                  ? (fmod((float)$rs['nilai'], 1.0) == 0.0 ? (string)(int)round((float)$rs['nilai']) : number_format((float)$rs['nilai'], 1, '.', ''))
                  : trim((string)$rs['nilai']);
              /* Prioritaskan erapor di atas legacy jika ada duplikat */
              if ($rs['source'] === 'erapor' || !isset($score_grid[$mkey][$lvl][$sn])) {
                  $score_grid[$mkey][$lvl][$sn] = $valFmt;
              }
          }
          if ($sn === 1 || $sn === 2) {
              $prevDet = $detail_scores[$lvl][$sn][$mkey] ?? null;
              if ($prevDet === null) {
                  $detail_scores[$lvl][$sn][$mkey] = [
                      'nama_mapel' => $mname,
                      'kelompok'   => $mkel,
                      'urutan'     => $murt,
                      'nilai'      => $valFmt,
                      'deskripsi'  => $mdesk,
                  ];
              } else {
                  if ($rs['source'] === 'erapor' && $valFmt !== '') {
                      $detail_scores[$lvl][$sn][$mkey]['nilai'] = $valFmt;
                  } elseif ($detail_scores[$lvl][$sn][$mkey]['nilai'] === '' && $valFmt !== '') {
                      $detail_scores[$lvl][$sn][$mkey]['nilai'] = $valFmt;
                  }
                  if ($rs['source'] === 'erapor' && $mdesk !== '') {
                      $detail_scores[$lvl][$sn][$mkey]['deskripsi'] = $mdesk;
                  } elseif ($detail_scores[$lvl][$sn][$mkey]['deskripsi'] === '' && $mdesk !== '') {
                      $detail_scores[$lvl][$sn][$mkey]['deskripsi'] = $mdesk;
                  }
              }
          }
      }

      /* Gabungkan mapel aktif untuk tingkat siswa saat ini agar otomatis mengikuti kurikulum yang berjalan */
      $curr_mapels = $mapel_per_tingkat[$curr_tingkat] ?? $master_mapel_aktif;
      foreach ($curr_mapels as $cm) {
          $mname = trim((string)$cm['nama_mapel']);
          if ($mname === '') continue;
          $mkey = mb_strtolower(preg_replace('/\s+/u', ' ', $mname), 'UTF-8');
          if (!isset($ordered_subjects[$mkey])) {
              $ordered_subjects[$mkey] = ['name' => $mname, 'urutan' => (int)$cm['urutan']];
          } else {
              $ordered_subjects[$mkey]['urutan'] = min($ordered_subjects[$mkey]['urutan'], (int)$cm['urutan']);
          }
      }

      $subject_list = array_values($ordered_subjects);
      usort($subject_list, function($a, $b) {
          if ($a['urutan'] !== $b['urutan']) return $a['urutan'] <=> $b['urutan'];
          return strcasecmp($a['name'], $b['name']);
      });

      /* Minimal 12 baris agar siap tulis tangan jika dicetak sebagai blangko */
      $total_mapel_rows = max(12, count($subject_list));

      /* Hitung Jumlah & Rata-rata per Kolom Semester */
      $col_sum = [];
      $col_cnt = [];
      foreach ($subject_list as $sub) {
          $mk = mb_strtolower(preg_replace('/\s+/u', ' ', $sub['name']), 'UTF-8');
          for ($lvl = 1; $lvl <= 6; $lvl++) {
              for ($sn = 1; $sn <= 2; $sn++) {
                  $val = $score_grid[$mk][$lvl][$sn] ?? null;
                  if ($val !== null && is_numeric($val)) {
                      $col_sum[$lvl][$sn] = ($col_sum[$lvl][$sn] ?? 0.0) + (float)$val;
                      $col_cnt[$lvl][$sn] = ($col_cnt[$lvl][$sn] ?? 0) + 1;
                  }
              }
          }
      }

      /* Ranking Kelas & Naik Tingkat per Kelas */
      $rank_pk = !empty($book['ranking_per_kelas']) ? json_decode((string)$book['ranking_per_kelas'], true) : [];
      if (!is_array($rank_pk)) $rank_pk = [];
      $naik_pk = !empty($book['status_naik_per_kelas']) ? json_decode((string)$book['status_naik_per_kelas'], true) : [];
      if (!is_array($naik_pk)) $naik_pk = [];

      /* Lain-lain / Pengembangan Diri (3 baris dinamis dari erapor_ekskul atau sikap buku induk) */
      $eks_items = []; // [name_key] => ['label' => ..., 'grid' => [lvl][sn] => predikat]
      $detail_ekskul = []; // [lvl][sn][] => ['nama'=>..,'predikat'=>..,'keterangan'=>..,'ta_id'=>..]
      foreach ($ekskul_by_student[$sid] ?? [] as $ee) {
          $taId = (int)($ee['id_tahun_ajaran'] ?? 0);
          $lvl  = (int)($ee['tingkat_hist'] ?? 0);
          $sn   = (int)($ee['sem_hist'] ?? 0);
          if ($lvl < 1 || $lvl > 6) {
              $info = $ta_level_sem_map[$sid][$taId] ?? null;
              if ($info) {
                  $lvl = (int)$info['tingkat'];
                  if ($sn <= 0) $sn = (int)$info['sem'];
              } else {
                  $lvl = $curr_tingkat;
              }
          }
          if ($sn < 1 || $sn > 2) {
              $sn = stripos((string)($ee['semester'] ?? ''), 'genap') !== false ? 2 : 1;
          }
          $ename = trim((string)($ee['nama_ekskul'] ?? ''));
          if ($ename === '') continue;
          $ekey = mb_strtolower($ename, 'UTF-8');
          $epred = trim((string)($ee['predikat'] ?? 'Baik'));
          $eket  = trim((string)($ee['keterangan'] ?? ''));
          if (!isset($eks_items[$ekey])) {
              $eks_items[$ekey] = ['label' => $ename, 'grid' => []];
          }
          $eks_items[$ekey]['grid'][$lvl][$sn] = $epred;
          if ($lvl >= 1 && $lvl <= 6 && ($sn === 1 || $sn === 2)) {
              $detail_ekskul[$lvl][$sn][$ekey] = [
                  'nama' => $ename,
                  'predikat' => $epred,
                  'keterangan' => $eket,
                  'ta_id' => $taId,
              ];
          }
      }
      /* Jika ekskul belum diisi, fallback jika buku induk punya sikap lama */
      if (!$eks_items) {
          foreach ([['kelakuan', 'Kelakuan / Sikap'], ['kerajinan', 'Kerajinan / Kokurikuler'], ['kebersihan', 'Kebersihan / Kesehatan']] as [$colAttr, $lblAttr]) {
              $valAttr = trim((string)($book[$colAttr] ?? ''));
              if ($valAttr !== '') {
                  $eks_items[$colAttr] = ['label' => $lblAttr, 'grid' => [$curr_tingkat => [1 => $valAttr]]];
              }
          }
      }
      $lain_rows = array_slice(array_values($eks_items), 0, 3);
      while (count($lain_rows) < 3) {
          $lain_rows[] = ['label' => '', 'grid' => []];
      }

      /* Tidak Hadir per (lvl, sn): Prioritas manual erapor_catatan, fallback live absensi_siswa */
      $abs_grid = [];
      for ($lvl = 1; $lvl <= 6; $lvl++) {
          for ($sn = 1; $sn <= 2; $sn++) {
              $cat = $catatan_by_student[$sid][$lvl][$sn] ?? null;
              $has_abs_flag = $cat && (!array_key_exists('absen_manual', $cat) || (int)$cat['absen_manual'] === 1);
              if ($has_abs_flag && ($cat['sakit'] !== null || $cat['izin'] !== null || $cat['alpa'] !== null)) {
                  $abs_grid[$lvl][$sn] = [
                      'sakit' => (int)($cat['sakit'] ?? 0),
                      'izin'  => (int)($cat['izin'] ?? 0),
                      'alpa'  => (int)($cat['alpa'] ?? 0),
                  ];
              }
          }
      }
      foreach ($absensi_by_student[$sid] ?? [] as $lvl => $semRows) {
          foreach ($semRows as $sn => $abVals) {
              if (!isset($abs_grid[$lvl][$sn])) {
                  $abs_grid[$lvl][$sn] = $abVals;
              }
          }
      }

      /* Shared resolver keputusan kenaikan/kelulusan per tingkat */
      $resolveNaikLabel = function (int $lvl) use ($naik_pk, $catatan_by_student, $sid, $curr_tingkat, $book, $is_mutasi, $is_berhenti, $is_meninggal, $is_lulus, $col_cnt): string {
          $naikVal = trim((string)($naik_pk[(string)$lvl] ?? ''));
          if ($naikVal === '' && !empty($catatan_by_student[$sid][$lvl][2]['keputusan_naik'])) {
              $naikVal = trim((string)$catatan_by_student[$sid][$lvl][2]['keputusan_naik']);
          }
          if ($naikVal === '' && !empty($catatan_by_student[$sid][$lvl][1]['keputusan_naik'])) {
              $naikVal = trim((string)$catatan_by_student[$sid][$lvl][1]['keputusan_naik']);
          }
          if ($naikVal === '' && $lvl === $curr_tingkat) {
              $naikVal = trim((string)($book['status_naik_tingkat'] ?? ''));
          }
          if ($lvl === $curr_tingkat) {
              if ($is_mutasi) $naikVal = 'PINDAH';
              elseif ($is_berhenti) $naikVal = 'BERHENTI';
              elseif ($is_meninggal) $naikVal = 'MENINGGAL';
              elseif ($lvl === 6 && $is_lulus) $naikVal = 'LULUS';
          }
          if ($naikVal === '' && $lvl < $curr_tingkat && ((($col_cnt[$lvl][1] ?? 0) + ($col_cnt[$lvl][2] ?? 0)) > 0)) {
              $naikVal = 'NAIK TINGKAT';
          }
          if ($lvl < 6 && $naikVal !== '') {
              $up = strtoupper($naikVal);
              if (str_contains($up, 'PINDAH') || str_contains($up, 'MUTASI')) $naikVal = 'PINDAH';
              elseif (str_contains($up, 'BERHENTI') || str_contains($up, 'PUTUS')) $naikVal = 'BERHENTI';
              elseif (str_contains($up, 'MENINGGAL')) $naikVal = 'MENINGGAL';
              elseif (str_contains($up, 'TIDAK NAIK') || str_contains($up, 'TINGGAL')) $naikVal = 'TIDAK NAIK';
              elseif (str_contains($up, 'NAIK')) $naikVal = 'NAIK TINGKAT';
              elseif (str_contains($up, 'LULUS')) $naikVal = '';
          } elseif ($lvl === 6 && $naikVal !== '') {
              $up = strtoupper($naikVal);
              if (str_contains($up, 'PINDAH') || str_contains($up, 'MUTASI')) $naikVal = 'PINDAH';
              elseif (str_contains($up, 'BERHENTI') || str_contains($up, 'PUTUS')) $naikVal = 'BERHENTI';
              elseif (str_contains($up, 'MENINGGAL')) $naikVal = 'MENINGGAL';
              elseif (str_contains($up, 'TIDAK LULUS')) $naikVal = 'TIDAK LULUS';
              elseif (str_contains($up, 'LULUS')) $naikVal = 'LULUS';
              elseif (str_contains($up, 'NAIK')) $naikVal = '';
          }
          return $naikVal;
      };
  ?>

  <?php if ($format_cetak === 'standar' || $format_cetak === 'lengkap'): ?>
  <!-- ===================== HALAMAN 1 (PORTRAIT - HALAMAN KIRI) ===================== -->
  <section class="bi-sheet bi-portrait">
    <div class="bi-flex-top">
      <div class="bi-kop">
        <?php if ($bi_logo_src !== ''): ?>
          <img class="bi-kop-logo" src="<?= bi_cetak_h($bi_logo_src) ?>" alt="Logo Kabupaten" onerror="this.style.display='none'">
        <?php endif; ?>
        <div class="bi-kop-txt">
          <div class="bi-kop-inst">PEMERINTAH KABUPATEN <?= bi_cetak_h($bi_kabupaten) ?> &bull; DINAS PENDIDIKAN</div>
          <div class="bi-kop-sch"><?= bi_cetak_h($bi_nama_sekolah) ?></div>
          <div class="bi-kop-addr">
            <?= bi_cetak_h($bi_alamat_sek) ?> &bull; NPSN: <?= bi_cetak_h($bi_npsn) ?>
          </div>
        </div>
      </div>

      <div class="bi-doc-title">BUKU INDUK PESERTA DIDIK</div>

      <div class="bi-key-strip">
        <div class="bi-key-cell">
          <div class="bi-key-lbl">Nomor Induk / NIPD</div>
          <div class="bi-key-val"><?= bi_cetak_h($get(['nis'])) ?></div>
        </div>
        <div class="bi-key-cell">
          <div class="bi-key-lbl">NISN</div>
          <div class="bi-key-val"><?= bi_cetak_h($get(['nisn'])) ?></div>
        </div>
        <div class="bi-key-cell">
          <div class="bi-key-lbl">NIK</div>
          <div class="bi-key-val"><?= bi_cetak_h($get(['nik'])) ?></div>
        </div>
        <div class="bi-key-cell">
          <div class="bi-key-lbl">Rombel / Status</div>
          <div class="bi-key-val"><?= bi_cetak_h(!empty($s['nama_kelas']) ? sicibu_format_kelas((string)$s['nama_kelas']) : '-') ?> (<?= bi_cetak_h($s['status_siswa'] ?? 'Aktif') ?>)</div>
        </div>
      </div>
    </div>

    <div class="bi-flex-mid">
      <div class="bi-p-sec" style="margin-top:2px;">A. KETERANGAN PRIBADI SISWA</div>
      <div class="bi-p1-grid">
        <table class="bi-list-tbl">
          <tr><td class="no">1.</td><td class="lbl">Nama Lengkap</td><td class="sep">:</td><td class="val"><b><?= bi_cetak_h($get(['nama_siswa'])) ?></b></td></tr>
          <tr><td class="no"></td><td class="lbl">Nama Panggilan</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['nama_panggilan'], bi_cetak_first_name($get(['nama_siswa'], '')))) ?></td></tr>
          <tr><td class="no">2.</td><td class="lbl">Jenis Kelamin</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($jk_str) ?></td></tr>
          <tr><td class="no">3.</td><td class="lbl">Tempat &amp; Tanggal Lahir / No. Akta</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($ttl_akta) ?></td></tr>
          <tr><td class="no">4.</td><td class="lbl">Agama</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['agama'])) ?></td></tr>
          <tr><td class="no">5.</td><td class="lbl">Kewarganegaraan</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['kewarganegaraan'], 'Indonesia')) ?></td></tr>
          <tr><td class="no">6.</td><td class="lbl">Anak keberapa</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['anak_ke'])) ?></td></tr>
          <tr><td class="no">7.</td><td class="lbl">Jumlah Saudara</td><td class="sep">:</td><td class="val">Kandung: <?= bi_cetak_h($get(['jml_saudara_kandung'], '-')) ?> | Tiri: <?= bi_cetak_h($get(['jml_saudara_tiri'], '-')) ?> | Angkat: <?= bi_cetak_h($get(['jml_saudara_angkat'], '-')) ?></td></tr>
          <tr><td class="no">8.</td><td class="lbl">Bahasa Sehari-hari di Rumah</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['bahasa_sehari', 'bahasa_keluarga'], 'Indonesia / Sunda')) ?></td></tr>
          <tr><td class="no">9.</td><td class="lbl">Keadaan Jasmani &amp; Kesehatan</td><td class="sep">:</td><td class="val">
            BB: <?= bi_cetak_h($get(['berat_badan'], '-')) ?> kg | TB: <?= bi_cetak_h($get(['tinggi_badan'], '-')) ?> cm | Gol. Darah: <?= bi_cetak_h($get(['golongan_darah'], '-')) ?>
          </td></tr>
          <tr><td class="no"></td><td class="lbl">Penyakit yang Pernah Diderita</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['penyakit_pernah_diderita', 'penyakit_1'], '-')) ?></td></tr>
          <tr><td class="no"></td><td class="lbl">Kelainan Jasmani</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['kelainan_jasmani', 'kelainan_jasmani_1'], '-')) ?></td></tr>
          <tr><td class="no">10.</td><td class="lbl">Alamat Lengkap</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($alamat_lengkap) ?></td></tr>
          <tr><td class="no"></td><td class="lbl">Nomor Telepon / HP</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['hp', 'no_wa_aktif', 'telepon'])) ?></td></tr>
          <tr><td class="no">11.</td><td class="lbl">Bertempat Tinggal Pada</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['bertempat_tinggal_pada', 'jenis_tinggal'], 'Orang Tua')) ?></td></tr>
          <tr><td class="no"></td><td class="lbl">Jarak Tempat Tinggal ke Sekolah</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['jarak_rumah_ke_sekolah', 'jarak_rumah_km'])) ?> km</td></tr>
        </table>

        <div class="bi-photo-box">
          <?php if ($foto !== ''): ?>
            <img src="<?= bi_cetak_h($foto) ?>" alt="Pas Foto 3x4" onerror="this.parentNode.innerHTML='Pas Foto<br>3 x 4'">
          <?php else: ?>
            Pas Foto<br>3 x 4
          <?php endif; ?>
        </div>
      </div>

      <div class="bi-p-sec" style="margin-top:10px;">B. KETERANGAN ORANG TUA / WALI SISWA</div>
      <table class="bi-list-tbl">
        <tr class="no-line"><td class="no">1.</td><td class="lbl-wide">Nama Orang Tua Kandung</td><td class="sep"></td><td class="val"></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">a. Ayah</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['nama_ayah'])) ?></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">b. Ibu</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['nama_ibu'])) ?></td></tr>

        <tr class="no-line"><td class="no">2.</td><td class="lbl-wide">Pendidikan Tertinggi</td><td class="sep"></td><td class="val"></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">a. Ayah</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['ayah_pendidikan'])) ?></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">b. Ibu</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['ibu_pendidikan'])) ?></td></tr>

        <tr class="no-line"><td class="no">3.</td><td class="lbl-wide">Pekerjaan</td><td class="sep"></td><td class="val"></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">a. Ayah</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['ayah_pekerjaan'])) ?></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">b. Ibu</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['ibu_pekerjaan'])) ?></td></tr>

        <?php
        $wali_nama_raw = trim($get(['nama_wali'], ''));
        $has_wali = ($wali_nama_raw !== '' && $wali_nama_raw !== '-' && strcasecmp($wali_nama_raw, 'Tidak ada') !== 0);
        $wali_nama_disp = $has_wali ? $wali_nama_raw : '-';
        $wali_hub_disp  = $has_wali ? $get(['wali_hubungan']) : '-';
        $wali_pend_disp = $has_wali ? $get(['wali_pendidikan']) : '-';
        $wali_pek_disp  = $has_wali ? $get(['wali_pekerjaan']) : '-';
        $tgl_diterima_p1 = bi_cetak_tgl($get(['diterima_tanggal', 'tanggal_masuk'], ''));
        $ortu_ttd_lbl = ($get(['nama_ayah'], '') !== '' && $get(['nama_ayah'], '-') !== '-')
            ? $get(['nama_ayah'])
            : (($get(['nama_ibu'], '') !== '' && $get(['nama_ibu'], '-') !== '-') ? $get(['nama_ibu']) : '........................................');
        ?>
        <tr class="no-line"><td class="no">4.</td><td class="lbl-wide">Wali Siswa (Bila Ada)</td><td class="sep"></td><td class="val"></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">a. Nama Wali</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($wali_nama_disp) ?></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">b. Hubungan Keluarga dengan Siswa</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($wali_hub_disp) ?></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">c. Pendidikan Tertinggi</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($wali_pend_disp) ?></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">d. Pekerjaan</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($wali_pek_disp) ?></td></tr>
      </table>
    </div>

    <div class="bi-flex-bot">
      <div class="bi-sign-grid">
        <div class="bi-sign-col">
          <div class="bi-meta-reg">
            <b>Registrasi Awal:</b> Diterima Tgl: <?= bi_cetak_h($tgl_diterima_p1) ?> &bull; Kelas Awal: <?= bi_cetak_h($get(['di_tingkat'], 'Kelas ' . $curr_tingkat)) ?>
          </div>
          <div>Orang Tua / Wali Siswa,</div>
          <div class="bi-sign-space"></div>
          <div><b><u><?= bi_cetak_h($ortu_ttd_lbl) ?></u></b></div>
        </div>
        <div class="bi-sign-col right">
          <div><?= bi_cetak_h($tempat_cetak) ?>, ............................</div>
          <div>Mengetahui, Kepala Sekolah</div>
          <div class="bi-sign-space"></div>
          <div><b><u><?= bi_cetak_h($kepsek_nama) ?></u></b></div>
          <div>NIP. <?= bi_cetak_h($kepsek_nip ?: '-') ?></div>
        </div>
      </div>
      <div class="bi-page-foot">
        <span>Buku Induk Peserta Didik &bull; <?= bi_cetak_h($bi_nama_sekolah) ?></span>
        <span>Lembar 1 dari 3 (Biodata &amp; Orang Tua/Wali)</span>
      </div>
    </div>
  </section>

  <!-- ===================== HALAMAN 2 (PORTRAIT - HALAMAN KANAN) ===================== -->
  <section class="bi-sheet bi-portrait">
    <div class="bi-flex-top">
      <div class="bi-p2-top">
        <strong class="ttl">BUKU INDUK PESERTA DIDIK &mdash; PERKEMBANGAN &amp; RIWAYAT</strong>
        <span><b><?= bi_cetak_h($get(['nama_siswa'])) ?></b> &bull; NIPD: <?= bi_cetak_h($get(['nis'])) ?> &bull; NISN: <?= bi_cetak_h($get(['nisn'])) ?></span>
      </div>
    </div>

    <div class="bi-flex-mid">
      <div class="bi-p-sec" style="margin-top:2px;">C. PERKEMBANGAN SISWA</div>
      <table class="bi-list-tbl">
        <tr class="no-line"><td class="no">1.</td><td class="lbl-wide">Pendidikan Sebelumnya</td><td class="sep"></td><td class="val"></td></tr>
        <tr class="no-line"><td class="no"></td><td class="lbl-wide">a. Masuk menjadi siswa baru Tingkat I</td><td class="sep"></td><td class="val"></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">&nbsp;&nbsp;&nbsp;&nbsp;1) Asal Siswa (PAUD / TK)</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['nama_paud', 'asal_siswa', 'sekolah_asal'])) ?></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">&nbsp;&nbsp;&nbsp;&nbsp;2) Alamat Pendidikan Sebelumnya</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['alamat_asal'])) ?></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">&nbsp;&nbsp;&nbsp;&nbsp;3) Tanggal &amp; Nomor Surat/Ijazah</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['tanggal_nomor_ijazah'])) ?></td></tr>
        <tr class="no-line"><td class="no"></td><td class="lbl-wide">b. Pindahan dari Sekolah Lain</td><td class="sep"></td><td class="val"></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">&nbsp;&nbsp;&nbsp;&nbsp;1) Nama Sekolah Asal</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['nama_sekolah_asal'])) ?></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">&nbsp;&nbsp;&nbsp;&nbsp;2) Dari Tingkat / Di Tingkat</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['dari_tingkat'])) ?> / <?= bi_cetak_h($get(['di_tingkat'])) ?></td></tr>
        <tr><td class="no"></td><td class="lbl-wide">&nbsp;&nbsp;&nbsp;&nbsp;3) Diterima Tanggal / No. Surat Pindah</td><td class="sep">:</td><td class="val"><?= bi_cetak_h(bi_cetak_tgl($get(['diterima_tanggal'], '')) ?: '-') ?> / <?= bi_cetak_h($get(['pindah_tanggal_surat'])) ?></td></tr>
        <tr><td class="no">2.</td><td class="lbl-wide">Prestasi Belajar</td><td class="sep">:</td><td class="val"><i>(terlampir pada Lembar 3 &mdash; Rekapitulasi Hasil Belajar)</i></td></tr>
        <tr class="no-line"><td class="no">3.</td><td class="lbl-wide">Keadaan Jasmani (Per Tahun Pelajaran / Kelas)</td><td class="sep"></td><td class="val"></td></tr>
      </table>

      <table class="bi-grid-tbl">
        <thead>
          <tr>
            <th rowspan="2" style="width:28px;">No</th>
            <th rowspan="2" style="width:145px;">Aspek Kesehatan</th>
            <th colspan="6">Tahun Pelajaran / Kelas</th>
          </tr>
          <tr>
            <?php for ($k = 1; $k <= 6; $k++): ?>
              <th>Kls <?= $k ?><br><small style="font-weight:400;"><?= bi_cetak_h($ta_per_tingkat[$k] ?? '..../....') ?></small></th>
            <?php endfor; ?>
          </tr>
        </thead>
        <tbody>
          <?php
          $jas_rows = [
              ['Berat badan (kg)', 'berat_badan'],
              ['Tinggi badan (cm)', 'tinggi_badan'],
              ['Penyakit yang diderita', 'penyakit'],
              ['Kelainan jasmani', 'kelainan_jasmani'],
          ];
          foreach ($jas_rows as $ji => [$jLbl, $jCol]): ?>
            <tr>
              <td><?= $ji + 1 ?></td>
              <td class="left"><?= bi_cetak_h($jLbl) ?></td>
              <?php for ($k = 1; $k <= 6; $k++):
                $jVal = trim((string)($book[$jCol . '_' . $k] ?? ($k === 1 ? ($d[$jCol] ?? '') : '')));
              ?>
                <td><?= $jVal !== '' ? bi_cetak_h($jVal) : '-' ?></td>
              <?php endfor; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div class="bi-p-sec">D. BEA SISWA</div>
      <?php
      $pip_auto = ($get(['layak_pip'], '') === 'Ya' || $get(['penerima_kip'], '') === 'Ya')
          ? ('Penerima PIP / KIP' . ($get(['nomor_kip'], '') !== '' ? ' (No. ' . $get(['nomor_kip'], '') . ')' : ''))
          : '-';
      $beasiswa_str = $get(['jenis_bea_siswa'], $pip_auto);
      ?>
      <table class="bi-list-tbl">
        <tr><td class="no"></td><td class="lbl-wide">Jenis Bea Siswa / PIP (Tahun &amp; Kelas)</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($beasiswa_str) ?></td></tr>
      </table>

      <div class="bi-p-sec" style="margin-top:8px;">E. MENINGGALKAN SEKOLAH</div>
      <?php
      $e_tamat_thn     = $is_lulus ? $get(['tahun_lulus', 'tahun_tamat']) : '-';
      $e_tamat_ijz     = $is_lulus ? $get(['no_ijazah', 'nomor_ijazah']) : '-';
      $e_tamat_lanj_nm = $is_lulus ? $get(['melanjutkan_ke', 'melanjutkan_ke_sekolah']) : '-';
      $e_tamat_lanj_al = $is_lulus ? $get(['alamat_sekolah_lanjutan', 'melanjutkan_di'], '') : '';

      $e_pindah_dari   = $is_mutasi ? $get(['pindah_dari_tingkat'], 'Kelas ' . $curr_tingkat) : '-';
      $e_pindah_ke_tkt = $is_mutasi ? $get(['ke_tingkat', 'pindah_ke_tingkat']) : '-';
      $e_pindah_sek    = $is_mutasi ? $get(['sekolah_tujuan', 'pindah_ke_sekolah', 'melanjutkan_ke']) : '-';
      $e_pindah_surat  = $is_mutasi ? $get(['no_surat_pindah', 'pindah_tanggal_surat'], '') : '';
      $e_pindah_tgl_raw = $is_mutasi ? bi_cetak_tgl($get(['tanggal_keluar', 'tanggal_pindah'], '')) : '-';
      $e_pindah_tgl    = ($is_mutasi && $e_pindah_surat !== '') ? ($e_pindah_tgl_raw . ' (No. ' . $e_pindah_surat . ')') : $e_pindah_tgl_raw;

      $e_keluar_tgl = $is_keluar ? bi_cetak_tgl($get(['tanggal_keluar'], '')) : '-';
      if ($is_meninggal) {
          $als_m = $get(['alasan_keluar'], '');
          $e_keluar_als = ($als_m !== '' && $als_m !== '-')
              ? (stripos($als_m, 'meninggal') !== false ? $als_m : 'Meninggal Dunia (' . $als_m . ')')
              : 'Meninggal Dunia';
      } elseif ($is_berhenti) {
          $als_b = $get(['alasan_keluar'], '');
          $e_keluar_als = ($als_b !== '' && $als_b !== '-') ? $als_b : 'Putus Sekolah / Berhenti';
      } else {
          $e_keluar_als = '-';
      }
      ?>
      <div class="bi-p2-bottom-grid">
        <table class="bi-list-tbl">
          <tr class="no-line"><td class="no">1.</td><td class="lbl-wide">Tamat Belajar</td><td class="sep"></td><td class="val"></td></tr>
          <tr><td class="no"></td><td class="lbl-wide">a. Tahun Tamat</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($e_tamat_thn) ?></td></tr>
          <tr><td class="no"></td><td class="lbl-wide">b. Nomor Ijazah / STTB</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($e_tamat_ijz) ?></td></tr>
          <tr><td class="no"></td><td class="lbl-wide">c. Melanjutkan ke Sekolah</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($e_tamat_lanj_nm) ?><?= $e_tamat_lanj_al !== '' ? ' (' . bi_cetak_h($e_tamat_lanj_al) . ')' : '' ?></td></tr>

          <tr class="no-line"><td class="no">2.</td><td class="lbl-wide">Pindah Sekolah</td><td class="sep"></td><td class="val"></td></tr>
          <tr><td class="no"></td><td class="lbl-wide">a. Dari Tingkat / Ke Tingkat</td><td class="sep">:</td><td class="val"><?= $is_mutasi ? (bi_cetak_h($e_pindah_dari) . ' / ' . bi_cetak_h($e_pindah_ke_tkt)) : '-' ?></td></tr>
          <tr><td class="no"></td><td class="lbl-wide">b. Ke Sekolah Tujuan</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($e_pindah_sek) ?><?= ($is_mutasi && $get(['alamat_sekolah_lanjutan'], '') !== '') ? ' (' . bi_cetak_h($get(['alamat_sekolah_lanjutan'], '')) . ')' : '' ?></td></tr>
          <tr><td class="no"></td><td class="lbl-wide">c. Tanggal Pindah</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($e_pindah_tgl) ?></td></tr>

          <tr class="no-line"><td class="no">3.</td><td class="lbl-wide">Keluar Sekolah</td><td class="sep"></td><td class="val"></td></tr>
          <tr><td class="no"></td><td class="lbl-wide">a. Tanggal Keluar</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($e_keluar_tgl) ?></td></tr>
          <tr><td class="no"></td><td class="lbl-wide">b. Sebab / Alasan Keluar</td><td class="sep">:</td><td class="val"><?= bi_cetak_h($e_keluar_als) ?></td></tr>

          <tr><td class="no"></td><td class="lbl-wide"><b>Catatan yang penting</b></td><td class="sep">:</td><td class="val"><?= bi_cetak_h($get(['catatan_penting', 'prestasi', 'catatan_wali_kelas'])) ?></td></tr>
        </table>

        <div class="bi-photo-box">
          <?php if ($foto !== ''): ?>
            <img src="<?= bi_cetak_h($foto) ?>" alt="Pas Foto 3x4" onerror="this.parentNode.innerHTML='Pas Foto<br>3 x 4'">
          <?php else: ?>
            Pas Foto<br>3 x 4
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="bi-flex-bot">
      <div class="bi-sign-grid">
        <div class="bi-sign-col">
          <div class="bi-meta-reg">
            <b>Status Terkini:</b> <?= bi_cetak_h($st_siswa_curr) ?><?= !empty($s['nama_kelas']) ? ' (' . bi_cetak_h(sicibu_format_kelas((string)$s['nama_kelas'])) . ')' : '' ?><br>
            Diarsipkan dalam Buku Induk <?= bi_cetak_h($bi_nama_sekolah) ?> sebagai dokumen resmi riwayat pendidikan peserta didik.
          </div>
        </div>
        <div class="bi-sign-col right">
          <div><?= bi_cetak_h($tempat_cetak) ?>, ............................</div>
          <div>Kepala <?= bi_cetak_h($bi_nama_sekolah) ?></div>
          <div class="bi-sign-space"></div>
          <div><b><u><?= bi_cetak_h($kepsek_nama) ?></u></b></div>
          <div>NIP. <?= bi_cetak_h($kepsek_nip ?: '-') ?></div>
        </div>
      </div>
      <div class="bi-page-foot">
        <span>Buku Induk Peserta Didik &bull; <?= bi_cetak_h($bi_nama_sekolah) ?></span>
        <span>Lembar 2 dari 3 (Perkembangan, Jasmani &amp; Meninggalkan Sekolah)</span>
      </div>
    </div>
  </section>

  <!-- ===================== HALAMAN 3 (LANDSCAPE - REKAP NILAI LINTAS KURIKULUM) ===================== -->
  <section class="bi-sheet bi-landscape">
    <div class="bi-flex-top">
      <div class="bi-p3-head">
        <h2 class="bi-p3-title">F. REKAPITULASI HASIL BELAJAR &mdash; <?= bi_cetak_h($bi_nama_sekolah) ?></h2>
        <div class="bi-p3-ident">
          <strong>Nama Siswa:</strong> <?= bi_cetak_h($get(['nama_siswa'])) ?>
          <span><strong>Nomor Induk:</strong> <?= bi_cetak_h($get(['nis'])) ?></span>
          <span><strong>NISN:</strong> <?= bi_cetak_h($get(['nisn'])) ?></span>
        </div>
      </div>
    </div>

    <div class="bi-flex-mid" style="justify-content:center;">

    <table class="bi-recap-tbl">
      <colgroup>
        <col style="width:248px;">
        <?php for ($i = 0; $i < 12; $i++): ?>
          <col style="width:auto;">
        <?php endfor; ?>
      </colgroup>
      <thead>
        <tr>
          <th class="left">TAHUN AJARAN</th>
          <?php for ($lvl = 1; $lvl <= 6; $lvl++): ?>
            <th colspan="2"><?= bi_cetak_h($ta_per_tingkat[$lvl] ?? '....../......') ?></th>
          <?php endfor; ?>
        </tr>
        <tr>
          <th class="left" rowspan="2">MATA PELAJARAN</th>
          <?php for ($lvl = 1; $lvl <= 6; $lvl++): ?>
            <th colspan="2">Kelas <?= $lvl ?></th>
          <?php endfor; ?>
        </tr>
        <tr>
          <?php for ($lvl = 1; $lvl <= 6; $lvl++): ?>
            <th>S.1</th>
            <th>S.2</th>
          <?php endfor; ?>
        </tr>
      </thead>
      <tbody>
        <!-- Baris 1..12 Mata Pelajaran Dinamis Lintas Kurikulum -->
        <?php for ($rowIdx = 0; $rowIdx < $total_mapel_rows; $rowIdx++):
            $subName = $subject_list[$rowIdx]['name'] ?? '';
            $mk = $subName !== '' ? mb_strtolower(preg_replace('/\s+/u', ' ', $subName), 'UTF-8') : '';
        ?>
          <tr>
            <td class="left"><?= ($rowIdx + 1) . '. ' . ($subName !== '' ? bi_cetak_h($subName) : '') ?></td>
            <?php for ($lvl = 1; $lvl <= 6; $lvl++):
                for ($sn = 1; $sn <= 2; $sn++):
                    $sc = ($mk !== '' && isset($score_grid[$mk][$lvl][$sn])) ? $score_grid[$mk][$lvl][$sn] : '';
            ?>
              <td><?= bi_cetak_h($sc) ?></td>
            <?php endfor; endfor; ?>
          </tr>
        <?php endfor; ?>

        <!-- JUMLAH NILAI -->
        <tr class="sum-row">
          <td class="left">JUMLAH NILAI</td>
          <?php for ($lvl = 1; $lvl <= 6; $lvl++):
              for ($sn = 1; $sn <= 2; $sn++):
                  $cnt = $col_cnt[$lvl][$sn] ?? 0;
                  $sum = $col_sum[$lvl][$sn] ?? 0;
                  $txt = $cnt > 0 ? (fmod((float)$sum, 1.0) == 0.0 ? (string)(int)round($sum) : number_format($sum, 1, '.', '')) : '';
          ?>
            <td><?= bi_cetak_h($txt) ?></td>
          <?php endfor; endfor; ?>
        </tr>

        <!-- Nilai rata-rata -->
        <tr class="sum-row">
          <td class="left">Nilai rata-rata</td>
          <?php for ($lvl = 1; $lvl <= 6; $lvl++):
              for ($sn = 1; $sn <= 2; $sn++):
                  $cnt = $col_cnt[$lvl][$sn] ?? 0;
                  $sum = $col_sum[$lvl][$sn] ?? 0;
                  $txt = $cnt > 0 ? number_format($sum / $cnt, 1, '.', '') : '';
          ?>
            <td><?= bi_cetak_h($txt) ?></td>
          <?php endfor; endfor; ?>
        </tr>

        <!-- RANGKING KELAS -->
        <tr>
          <td class="left"><b>RANGKING KELAS</b></td>
          <?php for ($lvl = 1; $lvl <= 6; $lvl++):
              for ($sn = 1; $sn <= 2; $sn++):
                  $rkVal = trim((string)($rank_pk[(string)$lvl][(string)$sn] ?? ''));
                  if ($rkVal === '' && $lvl === $curr_tingkat && $sn === 2) {
                      $rkVal = trim((string)($book['ranking_kelas'] ?? ''));
                  }
                  if ($rkVal === '' && (($col_cnt[$lvl][$sn] ?? 0) > 0)) {
                      $rkVal = '-';
                  }
          ?>
            <td><?= bi_cetak_h($rkVal) ?></td>
          <?php endfor; endfor; ?>
        </tr>

        <!-- LAIN-LAIN / PENGEMBANGAN DIRI (3 baris dinamis) -->
        <tr class="sec-row">
          <td class="left" colspan="13">LAIN-LAIN / PENGEMBANGAN DIRI</td>
        </tr>
        <?php foreach ($lain_rows as $lrIdx => $lr): ?>
          <tr>
            <td class="left"><?= ($lrIdx + 1) . '. ' . bi_cetak_h($lr['label']) ?></td>
            <?php for ($lvl = 1; $lvl <= 6; $lvl++):
                for ($sn = 1; $sn <= 2; $sn++):
                    $ev = $lr['grid'][$lvl][$sn] ?? '';
            ?>
              <td><?= bi_cetak_h($ev) ?></td>
            <?php endfor; endfor; ?>
          </tr>
        <?php endforeach; ?>

        <!-- TIDAK HADIR -->
        <tr class="sec-row">
          <td class="left" colspan="13">TIDAK HADIR</td>
        </tr>
        <?php foreach ([['sakit', '- Sakit'], ['izin', '- Izin'], ['alpa', '- Tanpa Keterangan']] as [$abKey, $abLabel]): ?>
          <tr>
            <td class="left"><?= $abLabel ?></td>
            <?php for ($lvl = 1; $lvl <= 6; $lvl++):
                for ($sn = 1; $sn <= 2; $sn++):
                    $hasAbs = isset($abs_grid[$lvl][$sn]);
            ?>
              <td><?= $hasAbs ? (int)$abs_grid[$lvl][$sn][$abKey] : '' ?></td>
            <?php endfor; endfor; ?>
          </tr>
        <?php endforeach; ?>

        <!-- NAIK / TIDAK NAIK TINGKAT -->
        <tr class="sum-row">
          <td class="left">NAIK / TIDAK NAIK TINGKAT</td>
          <?php for ($lvl = 1; $lvl <= 6; $lvl++): ?>
            <td colspan="2"><?= bi_cetak_h($resolveNaikLabel($lvl)) ?></td>
          <?php endfor; ?>
        </tr>
      </tbody>
    </table>
    </div>

    <!-- Tanda tangan Kepala Sekolah & Footer Lembar 3 -->
    <div class="bi-flex-bot">
      <div class="bi-p3-sign-wrap">
        <div class="bi-p3-catatan">
          <b>Keterangan:</b> Rekapitulasi nilai berasal dari e-Rapor Kurikulum berjalan lintas tahun ajaran &amp; kelas beserta rekap ketidakhadiran dan keputusan kenaikan/kelulusan.
        </div>
        <div class="bi-p3-sign-box">
          <div><?= bi_cetak_h($tempat_cetak) ?>, ............................</div>
          <div>Kepala <?= bi_cetak_h($bi_nama_sekolah) ?></div>
          <div class="bi-p3-sign-space"></div>
          <div><b><u><?= bi_cetak_h($kepsek_nama) ?></u></b></div>
          <div>NIP. <?= bi_cetak_h($kepsek_nip ?: '-') ?></div>
        </div>
      </div>
      <div class="bi-page-foot">
        <span>Buku Induk Peserta Didik &bull; <?= bi_cetak_h($bi_nama_sekolah) ?></span>
        <span>Lembar 3 dari 3 (Rekapitulasi Hasil Belajar Kelas 1 s.d. 6)</span>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($format_cetak === 'nilai_detail' || $format_cetak === 'lengkap'):
      $lvls_detail = [];
      if ($tingkat_detail === 'all') {
          $lvls_detail = [1, 2, 3, 4, 5, 6];
      } elseif (preg_match('/^[1-6]$/', $tingkat_detail)) {
          $lvls_detail = [(int)$tingkat_detail];
      } else {
          for ($kChk = 1; $kChk <= 6; $kChk++) {
              $hasAnyK = !empty($detail_scores[$kChk])
                  || !empty($catatan_by_student[$sid][$kChk])
                  || !empty($detail_ekskul[$kChk])
                  || !empty($abs_grid[$kChk])
                  || !empty($kok_by_student[$sid][$kChk])
                  || ($kChk === $curr_tingkat);
              if ($hasAnyK) $lvls_detail[] = $kChk;
          }
          if (!$lvls_detail) $lvls_detail = [$curr_tingkat];
      }
      $sems_detail = $sem_detail === '1' ? [1] : ($sem_detail === '2' ? [2] : [1, 2]);

      foreach ($lvls_detail as $dLvl):
          foreach ($sems_detail as $dSn):
              $pMeta = $period_by_lvl_sem[$sid][$dLvl][$dSn] ?? ($period_by_lvl_sem[$sid][$dLvl][3 - $dSn] ?? ['id_tahun_ajaran' => 0, 'tahun_ajaran' => '', 'id_kelas' => 0, 'nama_kelas' => '']);
              $dTaId = (int)($pMeta['id_tahun_ajaran'] ?? 0);
              if ($dTaId <= 0 && $dLvl === $curr_tingkat) $dTaId = $active_ta_id;
              $dTaStr = trim((string)($pMeta['tahun_ajaran'] ?? ''));
              if ($dTaStr === '') $dTaStr = trim((string)($ta_per_tingkat[$dLvl] ?? ''));
              if ($dTaStr === '' && $dLvl === $curr_tingkat) $dTaStr = $curr_ta;

              $dKelasId = (int)($pMeta['id_kelas'] ?? 0);
              if ($dKelasId <= 0 && $dLvl === $curr_tingkat) $dKelasId = (int)($s['id_kelas'] ?? 0);
              $dKelasNamaRaw = trim((string)($pMeta['nama_kelas'] ?? ''));
              if ($dKelasNamaRaw === '' && $dKelasId > 0 && isset($kelas_all_map[$dKelasId])) {
                  $dKelasNamaRaw = trim((string)$kelas_all_map[$dKelasId]['nama_kelas']);
              }
              if ($dKelasNamaRaw === '' && $dLvl === $curr_tingkat) {
                  $dKelasNamaRaw = trim((string)($s['nama_kelas'] ?? ''));
              }
              $dKelasDisp = $dKelasNamaRaw !== '' ? sicibu_format_kelas($dKelasNamaRaw) : ('Kelas ' . $dLvl);

              $dSetRow = ($dTaId > 0 && isset($erapor_setting_by_ta[$dTaId])) ? $erapor_setting_by_ta[$dTaId] : null;
              $dTempat = trim((string)($dSetRow['tempat_cetak'] ?? $tempat_cetak)) ?: $tempat_cetak;
              $dKepsekNama = !empty($dSetRow['kepala_sekolah']) ? sicibu_format_nama_gelar((string)$dSetRow['kepala_sekolah']) : $kepsek_nama;
              $dKepsekNip  = !empty($dSetRow['nip_kepala']) ? trim((string)$dSetRow['nip_kepala']) : $kepsek_nip;
              $dTglRaw = trim((string)($dSetRow['tanggal_rapor'] ?? ''));
              $dHasRealData = !empty($detail_scores[$dLvl][$dSn]) || !empty($catatan_by_student[$sid][$dLvl][$dSn]) || !empty($detail_ekskul[$dLvl][$dSn]) || !empty($kok_by_student[$sid][$dLvl][$dSn]);
              $dTglDisp = ($dHasRealData && $dTglRaw !== '' && $dTglRaw !== '0000-00-00') ? bi_cetak_tgl($dTglRaw) : '........................';
              $dTglRef = ($dTglRaw !== '' && $dTglRaw !== '0000-00-00') ? $dTglRaw : date('Y-m-d');

              $dWaliRow = ($dKelasId > 0 && isset($kelas_all_map[$dKelasId])) ? $kelas_all_map[$dKelasId] : ($wali_by_tingkat[$dLvl] ?? null);
              $dWaliNamaRaw = trim((string)($dWaliRow['nama_wali'] ?? ''));
              $dWaliNama = $dWaliNamaRaw !== '' ? sicibu_format_nama_gelar($dWaliNamaRaw) : '..............................';
              $dWaliNip = trim((string)($dWaliRow['nip_wali'] ?? ''));

              /* Susun daftar mapel + nilai + capaian untuk (dLvl, dSn) */
              $dMapelPool = [];
              foreach ($detail_scores[$dLvl][$dSn] ?? [] as $mk => $dv) {
                  $dMapelPool[$mk] = $dv;
              }
              $dCurrMapels = $mapel_per_tingkat[$dLvl] ?? ($dLvl === $curr_tingkat ? $master_mapel_aktif : []);
              foreach ($dCurrMapels as $cm) {
                  $mn = trim((string)$cm['nama_mapel']);
                  if ($mn === '') continue;
                  $mk = mb_strtolower(preg_replace('/\s+/u', ' ', $mn), 'UTF-8');
                  $mkKel = trim((string)($cm['kelompok'] ?? 'Wajib')) ?: 'Wajib';
                  $mkUrt = (int)($cm['urutan'] ?? 999);
                  if (!isset($dMapelPool[$mk])) {
                      $dMapelPool[$mk] = [
                          'nama_mapel' => $mn,
                          'kelompok'   => $mkKel,
                          'urutan'     => $mkUrt,
                          'nilai'      => '',
                          'deskripsi'  => '',
                      ];
                  } else {
                      $dMapelPool[$mk]['kelompok'] = $mkKel;
                      $dMapelPool[$mk]['urutan'] = min((int)$dMapelPool[$mk]['urutan'], $mkUrt);
                  }
              }
              $dWajibRows = [];
              $dPilRows = [];
              foreach ($dMapelPool as $dmItem) {
                  $klLow = strtolower(trim((string)($dmItem['kelompok'] ?? 'Wajib')));
                  if (in_array($klLow, ['muatan lokal', 'pilihan'], true)) {
                      $dPilRows[] = $dmItem;
                  } else {
                      $dWajibRows[] = $dmItem;
                  }
              }
              $dSortFn = static function ($a, $b) {
                  if ((int)$a['urutan'] !== (int)$b['urutan']) return (int)$a['urutan'] <=> (int)$b['urutan'];
                  return strcasecmp((string)$a['nama_mapel'], (string)$b['nama_mapel']);
              };
              usort($dWajibRows, $dSortFn);
              usort($dPilRows, $dSortFn);
              $dTotalSubjects = count($dWajibRows) + count($dPilRows);
              $dBlankExtra = max(0, 8 - $dTotalSubjects);

              $dSum = $col_sum[$dLvl][$dSn] ?? 0.0;
              $dCnt = $col_cnt[$dLvl][$dSn] ?? 0;
              $dSumTxt = $dCnt > 0 ? (fmod((float)$dSum, 1.0) == 0.0 ? (string)(int)round((float)$dSum) : number_format((float)$dSum, 1, '.', '')) : '';
              $dAvgTxt = $dCnt > 0 ? number_format((float)$dSum / $dCnt, 1, '.', '') : '';
              $dRankTxt = trim((string)($rank_pk[(string)$dLvl][(string)$dSn] ?? ''));
              if ($dRankTxt === '' && $dLvl === $curr_tingkat && $dSn === 2) {
                  $dRankTxt = trim((string)($book['ranking_kelas'] ?? ''));
              }

              $dCatRow = $catatan_by_student[$sid][$dLvl][$dSn] ?? null;
              $dCatatanWali = trim((string)($dCatRow['catatan_wali'] ?? ''));
              $dKokList = $kok_by_student[$sid][$dLvl][$dSn] ?? [];
              $dKokJoined = '';
              if ($dKokList) {
                  $kParts = [];
                  foreach ($dKokList as $kk) {
                      $kParts[] = ($kk['tema'] !== '' ? $kk['tema'] . ': ' : '') . $kk['deskripsi'];
                  }
                  $dKokJoined = implode(' | ', $kParts);
              } elseif ($dLvl === $curr_tingkat && $dSn === 1) {
                  $legacyAtt = array_filter([
                      trim((string)($book['kelakuan'] ?? '')) !== '' ? 'Kelakuan: ' . trim((string)$book['kelakuan']) : '',
                      trim((string)($book['kerajinan'] ?? '')) !== '' ? 'Kerajinan: ' . trim((string)$book['kerajinan']) : '',
                      trim((string)($book['kebersihan'] ?? '')) !== '' ? 'Kebersihan: ' . trim((string)$book['kebersihan']) : '',
                  ]);
                  if ($legacyAtt) $dKokJoined = implode('; ', $legacyAtt);
              }

              /* Ekstrakurikuler periode (dLvl, dSn), Pramuka di atas dengan resolusi golongan umur */
              $dEksList = array_values($detail_ekskul[$dLvl][$dSn] ?? []);
              usort($dEksList, static function ($a, $b) {
                  $ap = stripos((string)$a['nama'], 'pramuka') !== false ? 0 : 1;
                  $bp = stripos((string)$b['nama'], 'pramuka') !== false ? 0 : 1;
                  if ($ap !== $bp) return $ap <=> $bp;
                  return strcasecmp((string)$a['nama'], (string)$b['nama']);
              });
              foreach ($dEksList as &$dEkItem) {
                  if (stripos((string)$dEkItem['nama'], 'pramuka') !== false && function_exists('erapor_resolve_eskul_desc')) {
                      $ePredD = in_array($dEkItem['predikat'], ['Sangat Baik', 'Baik', 'Cukup'], true) ? $dEkItem['predikat'] : 'Baik';
                      $dEkItem['keterangan'] = erapor_resolve_eskul_desc($dEkItem['keterangan'], $ePredD, $dEkItem['nama'], $s['tanggal_lahir'] ?? null, (int)$dLvl, $dTglRef);
                  }
              }
              unset($dEkItem);
              if (!$dEksList) {
                  $dEksList = [
                      ['nama' => 'Pramuka', 'predikat' => '', 'keterangan' => ''],
                      ['nama' => '', 'predikat' => '', 'keterangan' => ''],
                  ];
              } elseif (count($dEksList) < 2) {
                  $dEksList[] = ['nama' => '', 'predikat' => '', 'keterangan' => ''];
              }

              /* Prestasi periode (dLvl, dSn) */
              $dPresRows = [
                  ['jenis' => trim((string)($dCatRow['prestasi_1'] ?? '')), 'ket' => trim((string)($dCatRow['prestasi_1_ket'] ?? ''))],
                  ['jenis' => trim((string)($dCatRow['prestasi_2'] ?? '')), 'ket' => trim((string)($dCatRow['prestasi_2_ket'] ?? ''))],
              ];
              if ($dPresRows[0]['jenis'] === '' && $dLvl === $curr_tingkat && trim((string)($book['prestasi'] ?? '')) !== '') {
                  $dPresRows[0]['jenis'] = trim((string)$book['prestasi']);
              }

              $dAbs = $abs_grid[$dLvl][$dSn] ?? null;
              $dKeputusanTxt = '';
              if ($dSn === 2) {
                  $nkD = $resolveNaikLabel((int)$dLvl);
                  if ($nkD === 'NAIK TINGKAT' && $dLvl < 6) {
                      $dKeputusanTxt = 'Naik ke Kelas ' . ($dLvl + 1);
                  } elseif ($nkD === 'TIDAK NAIK') {
                      $dKeputusanTxt = 'Tinggal di Kelas ' . $dLvl;
                  } elseif ($nkD !== '') {
                      $dKeputusanTxt = $nkD;
                  }
              } elseif ($dHasRealData) {
                  $dKeputusanTxt = 'Berlanjut ke Semester 2';
              }
  ?>
  <!-- ===================== LAMPIRAN DATA NILAI: KELAS <?= (int)$dLvl ?> SEMESTER <?= (int)$dSn ?> ===================== -->
  <section class="bi-sheet bi-portrait bi-nilai-sheet">
    <div>
      <div class="bi-nilai-kop">
        <div class="bi-nilai-kop-left">
          <b><?= bi_cetak_h($bi_nama_sekolah) ?></b>
          <span><?= bi_cetak_h($bi_alamat_sek) ?> &bull; NPSN: <?= bi_cetak_h($bi_npsn) ?></span>
        </div>
        <div class="bi-nilai-kop-right">
          Lampiran Buku Induk<br>
          Format Lintas Kurikulum
        </div>
      </div>

      <div class="bi-nilai-title">DATA NILAI HASIL BELAJAR PESERTA DIDIK</div>

      <table class="bi-nilai-meta">
        <tr>
          <td class="lbl">Nama Siswa</td><td class="sep">:</td><td><strong><?= bi_cetak_h($get(['nama_siswa'])) ?></strong></td>
          <td class="lbl" style="width:98px">Kelas</td><td class="sep">:</td><td style="width:155px"><strong><?= bi_cetak_h($dKelasDisp) ?></strong></td>
        </tr>
        <tr>
          <td class="lbl">NIS / NISN</td><td class="sep">:</td><td><?= bi_cetak_h($get(['nis'])) ?> / <?= bi_cetak_h($get(['nisn'])) ?></td>
          <td class="lbl">Semester</td><td class="sep">:</td><td><strong><?= $dSn === 2 ? '2 (Genap)' : '1 (Ganjil)' ?></strong> &bull; TA: <?= bi_cetak_h($dTaStr !== '' ? $dTaStr : '....../......') ?></td>
        </tr>
      </table>

      <div class="bi-nilai-sec">A. Sikap, Karakter, Kokurikuler &amp; Catatan Perkembangan</div>
      <div class="bi-nilai-box">
        <div class="bi-nilai-box-row">
          <strong>Karakter / Kokurikuler / Sikap:</strong>
          <?php if ($dKokJoined !== ''): ?>
            <?= bi_cetak_h($dKokJoined) ?>
          <?php else: ?>
            <div class="bi-nilai-blank-line"></div>
          <?php endif; ?>
        </div>
        <div class="bi-nilai-box-row">
          <strong>Catatan Perkembangan (Wali Kelas):</strong>
          <?php if ($dCatatanWali !== ''): ?>
            <?= nl2br(bi_cetak_h($dCatatanWali)) ?>
          <?php else: ?>
            <div class="bi-nilai-blank-line"></div>
          <?php endif; ?>
        </div>
      </div>

      <div class="bi-nilai-sec">B. Capaian Hasil Belajar Mata Pelajaran</div>
      <table class="bi-nilai-tbl">
        <thead>
          <tr>
            <th style="width:25px">No</th>
            <th style="width:142px">Mata Pelajaran</th>
            <th style="width:42px">Nilai</th>
            <th>Capaian Kompetensi / Deskripsi</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($dWajibRows && $dPilRows): ?>
            <tr class="grp"><td colspan="4">Kelompok Mata Pelajaran Umum / Wajib</td></tr>
          <?php endif; ?>
          <?php $noM = 1; foreach ($dWajibRows as $mr): ?>
            <tr>
              <td class="no"><?= $noM++ ?></td>
              <td><?= bi_cetak_h($mr['nama_mapel']) ?></td>
              <td class="val"><?= bi_cetak_h($mr['nilai']) ?></td>
              <td><?= $mr['deskripsi'] !== '' ? nl2br(bi_cetak_h($mr['deskripsi'])) : '' ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if ($dPilRows): ?>
            <tr class="grp"><td colspan="4">Mata Pelajaran Pilihan / Muatan Lokal</td></tr>
            <?php $noP = 1; foreach ($dPilRows as $mr): ?>
              <tr>
                <td class="no"><?= $noP++ ?></td>
                <td><?= bi_cetak_h($mr['nama_mapel']) ?></td>
                <td class="val"><?= bi_cetak_h($mr['nilai']) ?></td>
                <td><?= $mr['deskripsi'] !== '' ? nl2br(bi_cetak_h($mr['deskripsi'])) : '' ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
          <?php for ($be = 0; $be < $dBlankExtra; $be++): ?>
            <tr>
              <td class="no"><?= $noM++ ?></td>
              <td>&nbsp;</td>
              <td class="val"></td>
              <td></td>
            </tr>
          <?php endfor; ?>
          <tr class="sum">
            <td colspan="2" style="text-align:right;padding-right:8px">JUMLAH NILAI / RATA-RATA</td>
            <td class="val"><?= bi_cetak_h($dSumTxt) ?></td>
            <td>
              Rata-rata: <strong><?= bi_cetak_h($dAvgTxt !== '' ? $dAvgTxt : '......') ?></strong>
              <?php if ($dRankTxt !== ''): ?>
                &nbsp;&bull;&nbsp; Peringkat Kelas: <strong><?= bi_cetak_h($dRankTxt) ?></strong>
              <?php endif; ?>
            </td>
          </tr>
        </tbody>
      </table>

      <div class="bi-nilai-sec">C. Ekstrakurikuler</div>
      <table class="bi-nilai-tbl">
        <thead>
          <tr>
            <th style="width:25px">No</th>
            <th style="width:142px">Kegiatan Ekstrakurikuler</th>
            <th style="width:72px">Predikat</th>
            <th>Keterangan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($dEksList as $eiD => $ekD): ?>
            <tr>
              <td class="no"><?= $eiD + 1 ?></td>
              <td><?= bi_cetak_h($ekD['nama']) ?></td>
              <td class="pred"><?= bi_cetak_h($ekD['predikat']) ?></td>
              <td><?= $ekD['keterangan'] !== '' ? nl2br(bi_cetak_h($ekD['keterangan'])) : '' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div class="bi-nilai-sec">D. Prestasi Peserta Didik</div>
      <table class="bi-nilai-tbl">
        <thead>
          <tr>
            <th style="width:25px">No</th>
            <th style="width:170px">Jenis Prestasi</th>
            <th>Keterangan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($dPresRows as $piD => $prD): ?>
            <tr>
              <td class="no"><?= $piD + 1 ?></td>
              <td><?= bi_cetak_h($prD['jenis']) ?></td>
              <td><?= bi_cetak_h($prD['ket']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <div class="bi-nilai-bottom-grid">
        <table class="bi-nilai-abs-tbl">
          <thead><tr><th colspan="2">KETIDAKHADIRAN</th></tr></thead>
          <tbody>
            <tr><td>1. Sakit</td><td style="width:52px;text-align:center"><?= $dAbs !== null ? ((int)$dAbs['sakit'] . ' hari') : '.... hari' ?></td></tr>
            <tr><td>2. Izin</td><td style="text-align:center"><?= $dAbs !== null ? ((int)$dAbs['izin'] . ' hari') : '.... hari' ?></td></tr>
            <tr><td>3. Tanpa Keterangan</td><td style="text-align:center"><?= $dAbs !== null ? ((int)$dAbs['alpa'] . ' hari') : '.... hari' ?></td></tr>
          </tbody>
        </table>
        <div class="bi-nilai-decision">
          <div>
            <strong>KEPUTUSAN / KETERANGAN <?= $dSn === 2 ? '(AKHIR TAHUN)' : '(TENGAH TAHUN)' ?>:</strong><br>
            <?php if ($dKeputusanTxt !== ''): ?>
              <span style="font-size:8.6pt;font-weight:700"><?= bi_cetak_h($dKeputusanTxt) ?></span>
            <?php else: ?>
              <div class="bi-nilai-blank-line" style="margin-top:4px"></div>
            <?php endif; ?>
          </div>
          <div style="font-size:7.4pt;color:#475569;margin-top:3px">
            Buku Induk &bull; Kelas <?= (int)$dLvl ?> Semester <?= (int)$dSn ?> (<?= bi_cetak_h($dTaStr ?: '-') ?>)
          </div>
        </div>
      </div>

      <div class="bi-nilai-sign-grid">
        <div class="bi-nilai-sign-col">
          <div>Mengetahui,</div>
          <div>Kepala <?= bi_cetak_h($bi_nama_sekolah) ?></div>
          <div class="bi-nilai-sign-space"></div>
          <div><b><u><?= bi_cetak_h($dKepsekNama) ?></u></b></div>
          <div>NIP. <?= bi_cetak_h($dKepsekNip ?: '-') ?></div>
        </div>
        <div class="bi-nilai-sign-col">
          <div><?= bi_cetak_h($dTempat) ?>, <?= bi_cetak_h($dTglDisp) ?></div>
          <div>Guru Kelas / Wali Kelas</div>
          <div class="bi-nilai-sign-space"></div>
          <div><b><u><?= bi_cetak_h($dWaliNama) ?></u></b></div>
          <div>NIP. <?= bi_cetak_h($dWaliNip ?: '-') ?></div>
        </div>
      </div>
    </div>
  </section>
  <?php endforeach; endforeach; endif; ?>

  <?php endforeach; ?>
  </div>
  </div>

</div>
</main>
</body></html>
