<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/guru_access.php";
require_once "../../includes/ui_helper.php";
require_once __DIR__ . "/_bootstrap.php";
if (isset($koneksi) && $koneksi instanceof mysqli && function_exists('erapor_wajib_wali_atau_admin')) erapor_wajib_wali_atau_admin($koneksi);

$menu_aktif = 'erapor_cetak';
$page_title = 'SICIBU — Cetak e-Rapor Kurikulum Merdeka';

function cetak_tgl_indo(string $ymd): string
{
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $ts = strtotime($ymd);
    if (!$ts) return $ymd;
    return date('j', $ts) . ' ' . ($bulan[(int)date('n', $ts)] ?? date('F', $ts)) . ' ' . date('Y', $ts);
}

/* Info Sekolah Dinamis dari tabel SaaS `schools` + fallback `sekolah` */
$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school')) ? app_current_school($koneksi) : [];
$sekolah = [
    'nama_sekolah' => strtoupper(trim((string)($school_ctx['nama_sekolah'] ?? 'SDN CIBURAYUT 01'))),
    'npsn'         => trim((string)($school_ctx['npsn'] ?? '20201005')),
    'alamat'       => function_exists('school_full_address') ? school_full_address($school_ctx) : trim((string)($school_ctx['alamat'] ?? '-')),
    'logo'         => function_exists('school_logo_url') ? school_logo_url($school_ctx) : '',
];

/* Tahun ajaran */
$tahun_list = [];
try {
    $qt = @mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC");
    if ($qt) while ($r = mysqli_fetch_assoc($qt)) $tahun_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/cetak tahun_ajaran] ' . $e->getMessage());
}

$id_tahun = (int)($_GET['id_tahun_ajaran'] ?? 0);
if ($id_tahun <= 0) {
    $ta_ctx = ta_aktif($koneksi);
    $id_tahun = (int)($ta_ctx['id_tahun_ajaran'] ?? 0);
}
if ($id_tahun <= 0 && $tahun_list) $id_tahun = (int)$tahun_list[0]['id_tahun_ajaran'];

$periode = null;
foreach ($tahun_list as $t) {
    if ((int)$t['id_tahun_ajaran'] === $id_tahun) { $periode = $t; break; }
}
$setting = erapor_get_setting($koneksi, $id_tahun);
$logo_rapor_rel = trim((string)($setting['logo_rapor'] ?? ''));
if ($logo_rapor_rel !== '' && is_file(dirname(__DIR__, 2) . '/' . ltrim($logo_rapor_rel, '/'))) {
    $sekolah['logo'] = '/absensi_sd/' . ltrim($logo_rapor_rel, '/');
}

/* Kelas */
$kelas_list = [];
$sch_k_c = erapor_school_where('k', $school_id);
try {
    $qk = @mysqli_query(
        $koneksi,
        "SELECT k.id_kelas, k.nama_kelas, k.tingkat, g.nama AS nama_wali, g.nip AS nip_wali
         FROM kelas k
         LEFT JOIN guru g ON g.id_guru = k.id_wali_kelas
         WHERE k.status='Aktif' AND $sch_k_c" . guru_scope_sql($koneksi, 'k', 'id_kelas') . "
         ORDER BY k.tingkat ASC, k.nama_kelas ASC"
    );
    if ($qk) while ($r = mysqli_fetch_assoc($qk)) $kelas_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/cetak kelas] ' . $e->getMessage());
}

$id_kelas = (int)($_GET['id_kelas'] ?? 0);
if ($id_kelas <= 0 && $kelas_list) $id_kelas = (int)$kelas_list[0]['id_kelas'];
if ($id_kelas > 0) guru_wajib_kelas($koneksi, $id_kelas);

$kelas_terpilih = null;
foreach ($kelas_list as $k) {
    if ((int)$k['id_kelas'] === $id_kelas) { $kelas_terpilih = $k; break; }
}
$tingkat = (int)($kelas_terpilih['tingkat'] ?? 1);
if ($tingkat < 1 || $tingkat > 6) $tingkat = 1;
$fase_label = str_replace('Fase ', '', erapor_fase($tingkat));
$kelas_nama_clean = sicibu_format_kelas((string)($kelas_terpilih['nama_kelas'] ?? '-'));

/* Siswa di kelas (mendukung cetak historis TA lampau bila siswa sudah naik/lulus) */
$_cetak_sch_id = function_exists('current_school_id') ? current_school_id() : 1;
$siswa_opts = ($id_kelas > 0) ? erapor_siswa_by_kelas_periode($koneksi, $_cetak_sch_id, $id_kelas, $id_tahun) : [];

$id_siswa_filter = (int)($_GET['id_siswa'] ?? 0);
$_raw_kertas = (string)($_GET['kertas'] ?? 'A4');
$kertas = in_array($_raw_kertas, ['A4', 'F4'], true) ? $_raw_kertas : 'A4';
$mode = ($_GET['mode'] ?? 'isi') === 'cover' ? 'cover' : 'isi';
$massal = ($_GET['massal'] ?? '') === '1';

/* Pengaturan Huruf Cetak e-Rapor (dapat diubah langsung oleh guru) */
$_fontChoices = [
    'tahoma'  => ['label' => 'Tahoma (Standar Rapor)', 'css' => "Tahoma, Arial, Helvetica, sans-serif"],
    'arial'   => ['label' => 'Arial (Tegas & Jelas)', 'css' => "Arial, Helvetica, sans-serif"],
    'calibri' => ['label' => 'Calibri / Modern Sans', 'css' => "Calibri, 'Segoe UI', Arial, Helvetica, sans-serif"],
    'times'   => ['label' => 'Times New Roman (Formal)', 'css' => "'Times New Roman', Times, serif"],
];
$_fontSizeChoices = [
    'kompak' => ['label' => 'Kompak (~8.5 pt · Hemat Kertas)', 'offset' => '-0.5pt'],
    'normal' => ['label' => 'Standar (~9.5 pt · Seimbang)', 'offset' => '0.4pt'],
    'nyaman' => ['label' => 'Sedang (~10.5 pt · Lebih Jelas)', 'offset' => '1.2pt'],
    'besar'  => ['label' => 'Besar (~11.5 pt · Mudah Dibaca)', 'offset' => '2.0pt'],
    'ekstra' => ['label' => 'Ekstra Besar (~12.5 pt)', 'offset' => '2.8pt'],
];
$_rawFont = (string)($_GET['jenis_huruf'] ?? 'tahoma');
$jenis_huruf = isset($_fontChoices[$_rawFont]) ? $_rawFont : 'tahoma';
$_rawFontSize = (string)($_GET['ukuran_huruf'] ?? 'normal');
$ukuran_huruf = isset($_fontSizeChoices[$_rawFontSize]) ? $_rawFontSize : 'normal';
$kunci_huruf = (($_GET['kunci_huruf'] ?? '') === '1');
$_hasExplicitFontQuery = isset($_GET['jenis_huruf']) || isset($_GET['ukuran_huruf']) || isset($_GET['kunci_huruf']);

/* Daftar siswa untuk dicetak */
$siswa_all = $siswa_opts;
if ($id_siswa_filter > 0) {
    $siswa_all = array_values(array_filter($siswa_opts, fn($s) => (int)$s['id_siswa'] === $id_siswa_filter));
}

/* Default pratinjau layar hanya menampilkan 1 siswa pertama (massal hanya saat tombol Cetak Semua diklik) */
$total_siswa_kelas = count($siswa_all);
$preview_only_first = ($id_siswa_filter === 0 && !$massal && $total_siswa_kelas > 1);
$siswa_list = $preview_only_first ? [$siswa_all[0]] : $siswa_all;

/* Mapel aktif sesuai tingkat (hanya yang aktif di erapor_mapel kelas tersebut) */
$mapel_list = [];
try {
    $sch_em_c = erapor_school_where('em', $_cetak_sch_id);
    $sch_m_c  = erapor_school_where('m', $_cetak_sch_id);
    $qm = @mysqli_query(
        $koneksi,
        "SELECT m.id_mapel, m.nama_mapel, COALESCE(em.kelompok, 'Wajib') AS kelompok
         FROM mata_pelajaran m
         INNER JOIN erapor_mapel em ON em.id_mapel = m.id_mapel AND em.tingkat = $tingkat AND em.aktif = 1 AND $sch_em_c
         WHERE m.status = 'Aktif' AND $sch_m_c
         ORDER BY em.urutan ASC, m.nama_mapel ASC"
    );
    if ($qm) while ($r = mysqli_fetch_assoc($qm)) $mapel_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/cetak mapel] ' . $e->getMessage());
}

/* Muat Nilai e-Rapor, Nilai Legacy (fallback), Ekskul, Catatan, & Absensi */
$erapor_nilai_map = [];
$legacy_nilai_map = [];
$ekskul_map = [];
$catatan_map = [];
$absen_map = [];
$kok_tema_list = [];
$kok_kegiatan_map = [];
$kok_siswa_map = [];

if ($siswa_list && $id_tahun > 0) {
    $ids_arr = array_map(fn($x) => (int)$x['id_siswa'], $siswa_list);
    $ids = implode(',', $ids_arr);
    $pmeta_c = erapor_periode_meta($koneksi, $id_tahun);
    $ta_ids_c = implode(',', array_map('intval', $pmeta_c['matching_ids'] ?: [$id_tahun]));
    $sch_c_cond = erapor_school_where('', $_cetak_sch_id);

    $loaded_nilai = erapor_load_nilai_index($koneksi, $_cetak_sch_id, $id_tahun, $ids_arr, $mapel_list);
    $erapor_nilai_map = $loaded_nilai['erapor'] ?? [];
    $legacy_nilai_map = $loaded_nilai['legacy'] ?? [];

    try {
        $qe = @mysqli_query(
            $koneksi,
            "SELECT * FROM erapor_ekskul
             WHERE $sch_c_cond AND id_tahun_ajaran IN ($ta_ids_c) AND id_siswa IN ($ids)
             ORDER BY (CASE WHEN LOWER(nama_ekskul) LIKE '%pramuka%' THEN 0 ELSE 1 END),
                      (school_id = $_cetak_sch_id) DESC,
                      (id_tahun_ajaran = $id_tahun) DESC,
                      id_erapor_ekskul DESC"
        );
        if ($qe) {
            $seen_ek_c = [];
            while ($r = mysqli_fetch_assoc($qe)) {
                $esid = (int)$r['id_siswa'];
                $ekKey = $esid . '::' . strtolower(trim((string)($r['nama_ekskul'] ?? '')));
                if (isset($seen_ek_c[$ekKey])) continue;
                $seen_ek_c[$ekKey] = true;
                $ekskul_map[$esid][] = $r;
            }
        }
    } catch (Throwable $e) {}

    try {
        $qc = @mysqli_query($koneksi, "SELECT * FROM erapor_catatan WHERE $sch_c_cond AND id_tahun_ajaran IN ($ta_ids_c) AND id_siswa IN ($ids) ORDER BY (school_id = $_cetak_sch_id) DESC, (id_tahun_ajaran = $id_tahun) DESC");
        if ($qc) while ($r = mysqli_fetch_assoc($qc)) {
            if (!isset($catatan_map[(int)$r['id_siswa']])) $catatan_map[(int)$r['id_siswa']] = $r;
        }
    } catch (Throwable $e) {}

    try {
        $qa = @mysqli_query($koneksi, "SELECT id_siswa, LOWER(status) AS st, COUNT(*) AS jml FROM absensi_siswa WHERE $sch_c_cond AND id_tahun_ajaran IN ($ta_ids_c) AND id_siswa IN ($ids) GROUP BY id_siswa, LOWER(status)");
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

    /* Kokurikuler: master tema/kegiatan periode terpilih + deskripsi per siswa */
    $kok_master_c = erapor_kok_load_master($koneksi, $_cetak_sch_id, $id_tahun, true);
    $kok_tema_list = $kok_master_c['tema'];
    $kok_kegiatan_map = $kok_master_c['kegiatan'];
    $kok_siswa_map = erapor_kok_load_siswa($koneksi, $_cetak_sch_id, $id_tahun, $ids_arr);
}

$sem_str = (string)($periode['semester'] ?? 'Gasal');
$sem_num_cetak = erapor_normalize_semester_num($sem_str);
$sem_label = $sem_num_cetak === 2 ? '2 (Genap)' : '1 (Ganjil)';
$tgl_rapor_indo = cetak_tgl_indo((string)$setting['tanggal_rapor']);
$kepsek_nama = sicibu_format_nama_gelar((string)($setting['kepala_sekolah'] ?? '')) ?: '____________________________';
$wali_nama = sicibu_format_nama_gelar((string)($kelas_terpilih['nama_wali'] ?? '')) ?: '____________________________';
$wali_nip = trim((string)($kelas_terpilih['nip_wali'] ?? '')) ?: '__________________________';

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<?php
$_paperMm = ($kertas === 'F4') ? 330 : 297;
$_sheetWidthCss = ($kertas === 'F4') ? '215mm' : '210mm';
$_safeHeightCss = ($_paperMm - 5) . 'mm';
?>
<style>
.cr-wrap { max-width: 1180px; margin: 0 auto; }
.cr-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.cr-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
.cr-head p { margin: 0; font-size: 13.5px; }
.cr-panel { padding: 20px; margin-bottom: 16px; }
.cr-filters { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; align-items: end; }
.cr-field label { display: block; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 5px; }
.cr-fc { width: 100%; height: 42px; padding: 0 12px; font-size: 13px; box-sizing: border-box; }
.cr-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 42px; padding: 0 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13.5px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; }
.cr-btn-print { background: linear-gradient(135deg, #10b981, #059669); }
.cr-btn-mass { background: linear-gradient(135deg, #6366f1, #8b5cf6); }
.cr-font-bar {
  margin-top: 14px;
  padding-top: 14px;
  border-top: 1px dashed var(--play-row-border, rgba(148, 163, 184, 0.32));
  display: grid;
  grid-template-columns: 1.1fr 1.3fr auto auto;
  gap: 10px 12px;
  align-items: end;
}
.cr-size-stepper { display: flex; gap: 6px; align-items: center; }
.cr-step-btn {
  flex: none;
  min-width: 40px;
  height: 42px;
  padding: 0 10px;
  border: 1px solid var(--play-row-border, rgba(148, 163, 184, 0.38));
  border-radius: 12px;
  background: rgba(148, 163, 184, 0.14);
  color: inherit;
  font-weight: 800;
  font-size: 13px;
  cursor: pointer;
  transition: transform .12s ease, background .15s ease;
}
.cr-step-btn:hover { background: rgba(59, 130, 246, 0.18); transform: translateY(-1px); }
.cr-font-lock {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  height: 42px;
  padding: 0 12px;
  border-radius: 12px;
  border: 1px solid var(--play-row-border, rgba(148, 163, 184, 0.32));
  background: rgba(148, 163, 184, 0.08);
  font-size: 12.5px;
  font-weight: 600;
  cursor: pointer;
  user-select: none;
  box-sizing: border-box;
}
.cr-font-lock input { width: 16px; height: 16px; accent-color: #2563eb; cursor: pointer; }
.cr-wrap.er-lock-font .er-sheet.er-sheet-isi,
.cr-wrap.er-lock-font .er-sheet.er-sheet-isi.er-density-1,
.cr-wrap.er-lock-font .er-sheet.er-sheet-isi.er-density-2 {
  --er-tier-shrink: 0pt !important;
}

/* Paper Sheet (A4 / F4) & Adaptive Aesthetic Print Tiers */
.er-student-pack { margin-bottom: 26px; }
.er-layout-status {
  width: <?= $_sheetWidthCss; ?>;
  max-width: 100%;
  margin: 0 auto 8px;
  padding: 6px 12px;
  border-radius: 10px;
  font-size: 12px;
  font-weight: 600;
  color: var(--play-ink, #0f172a);
  background: rgba(16, 185, 129, 0.12);
  border: 1px solid rgba(16, 185, 129, 0.32);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  box-sizing: border-box;
}
.er-layout-status.is-flow {
  background: rgba(59, 130, 246, 0.12);
  border-color: rgba(59, 130, 246, 0.32);
}
.er-sheet {
  background: #ffffff;
  color: #000000;
  font-family: 'Times New Roman', Times, serif;
  width: <?= $_sheetWidthCss; ?>;
  min-height: <?= $_paperMm; ?>mm;
  margin: 0 auto 20px;
  padding: 15mm 16mm;
  box-sizing: border-box;
  border-radius: 8px;
  box-shadow: 0 18px 46px rgba(15, 23, 42, 0.14);
  font-size: 10.5pt;
  line-height: 1.38;
  page-break-after: always;
  break-after: page;
}
.er-sheet.er-sheet-flow {
  min-height: auto;
  padding: 9mm 13mm 8mm;
}
.er-sheet.er-sheet-isi {
  --er-tier-shrink: 0pt;
  font-family: var(--er-isi-font, Tahoma, Arial, Helvetica, sans-serif);
  font-size: calc(9pt + var(--er-fs-offset, 0.4pt) + var(--er-tier-shrink, 0pt));
  line-height: 1.28;
  padding: 9mm 13mm 8mm;
  min-height: auto;
  display: block;
}
.er-sheet.er-sheet-isi.er-fit-onepage {
  min-height: <?= $_safeHeightCss; ?>;
  display: flex;
  flex-direction: column;
}
.er-sheet.er-last-sheet { page-break-after: auto; break-after: auto; }
.er-keep-together {
  break-inside: avoid;
  page-break-inside: avoid;
}
.er-tbl tr {
  break-inside: avoid;
  page-break-inside: avoid;
}
.er-flow-sec { margin-top: 7px; }
.er-flow-sec .er-tbl { margin-bottom: 0; }
.er-p2-slot-ekskul .er-ekskul-sec { margin-top: 0; margin-bottom: 7px; }

/* Cover Page */
.er-cover {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: space-between;
  text-align: center;
  border: none;
  padding: 20mm 15mm;
  height: <?= $kertas === 'F4' ? '305mm' : '275mm'; ?>;
  box-sizing: border-box;
  margin-bottom: 0;
}
.er-cover-logo { width: 92px; height: 92px; object-fit: contain; margin-bottom: 12px; }
.er-cover h2 { margin: 0; font-size: 15.5pt; font-weight: 700; text-transform: uppercase; line-height: 1.4; }
.er-cover-box { border: 1px solid #000; border-radius: 4px; padding: 9px 20px; min-width: 290px; max-width: 420px; margin: 8px auto; font-size: 12pt; font-weight: 700; text-align: center; }
.er-cover-label { font-size: 10.5pt; margin-top: 14px; }
.er-cover-foot { font-size: 11.5pt; font-weight: 700; text-transform: uppercase; line-height: 1.5; }

.er-h-title { text-align: center; font-size: 13pt; font-weight: 700; text-transform: uppercase; margin: 0 0 12px; padding-bottom: 6px; border-bottom: 2px solid #000; }
.er-h-title-isi { text-align: center; font-size: calc(11pt + var(--er-fs-offset, 0.4pt) + var(--er-tier-shrink, 0pt)); font-weight: 700; text-transform: uppercase; margin: 3px 0 6px; padding: 0; border: 0; }
.er-id-tbl { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 10.5pt; }
.er-id-tbl td { padding: 3.5px 4px; vertical-align: top; }
.er-id-tbl td.no { width: 26px; }
.er-id-tbl td.lbl { width: 195px; }
.er-id-tbl td.sep { width: 14px; text-align: center; }

.er-meta { display: grid; grid-template-columns: 1.25fr 0.75fr; gap: 14px; margin-bottom: 7px; font-size: calc(8.8pt + var(--er-fs-offset, 0.4pt) + (var(--er-tier-shrink, 0pt) * 0.6)); line-height: 1.26; }
.er-meta table { width: 100%; border-collapse: collapse; }
.er-meta td { padding: 1px 3px 1px 0; vertical-align: top; }
.er-meta td.lbl { width: auto; min-width: 90px; padding-right: 6px; white-space: nowrap; }
.er-meta td.sep { width: 10px; text-align: center; }

.er-tbl { width: 100%; border-collapse: collapse; margin-bottom: 7px; font-size: calc(8.6pt + var(--er-fs-offset, 0.4pt) + var(--er-tier-shrink, 0pt)); }
.er-tbl th, .er-tbl td { border: 1px solid #000; padding: 3.5px 5.5px; vertical-align: middle; }
.er-tbl th { background: #eef1f5; font-weight: 700; text-align: center; }
.er-tbl td.no { width: 30px; text-align: center; }
.er-tbl td.num { width: 68px; text-align: center; font-weight: 400; }
.er-tbl td.cap { font-size: calc(8.4pt + var(--er-fs-offset, 0.4pt) + var(--er-tier-shrink, 0pt)); line-height: 1.25; text-align: left; }
.er-tbl td.er-grp-row { font-weight: 700; font-size: calc(8.6pt + var(--er-fs-offset, 0.4pt) + var(--er-tier-shrink, 0pt)); text-align: left; padding: 3.5px 5.5px; background: #fff; }

.er-subhead { font-size: 10pt; font-weight: 700; margin: 8px 0 4px; }
.er-kok-narasi { font-size: calc(8.4pt + var(--er-fs-offset, 0.4pt) + var(--er-tier-shrink, 0pt)); line-height: 1.26; text-align: left; padding: 4.5px 7px !important; }
.er-kok-p { margin: 0 0 3px; }
.er-kok-p:last-child { margin-bottom: 0; }
.er-p2-grid { display: grid; grid-template-columns: 0.37fr 0.63fr; gap: 12px; align-items: stretch; margin-top: 4px; margin-bottom: 7px; }
.er-p2-grid .er-tbl { margin-bottom: 0; height: 100%; }
.er-p2-grid .er-tbl thead th { height: 21px; }
.er-p2-grid .er-tbl tbody { height: 100%; }
.er-absen-tbl td { padding: 3.5px 7px; font-size: calc(8.6pt + var(--er-fs-offset, 0.4pt) + var(--er-tier-shrink, 0pt)); }
.er-absen-tbl td:first-child { border-right: 0; }
.er-cat-cell { vertical-align: top !important; text-align: left; font-size: calc(8.6pt + var(--er-fs-offset, 0.4pt) + var(--er-tier-shrink, 0pt)); line-height: 1.3; padding: 5px 7px !important; height: 100%; }
.er-naik-box { border: 1px solid #000; padding: 5px 9px; text-align: center; font-size: calc(9pt + var(--er-fs-offset, 0.4pt) + var(--er-tier-shrink, 0pt)); font-weight: 700; margin-bottom: 7px; }
.er-box-note { border: 1px solid #000; min-height: 44px; padding: 7px 10px; font-size: 9.5pt; margin-bottom: 10px; }
.er-tanggapan-td { height: 48px; }

.er-sign-top { display: flex; justify-content: space-between; gap: 22px; margin-top: 11px; font-size: calc(9pt + var(--er-fs-offset, 0.4pt) + var(--er-tier-shrink, 0pt)); }
.er-sign-box { width: 235px; text-align: left; }
.er-sign-space { height: 44px; }
.er-sign-center { display: flex; justify-content: center; margin-top: 8px; font-size: calc(9pt + var(--er-fs-offset, 0.4pt) + var(--er-tier-shrink, 0pt)); }
.er-page-foot { margin-top: 10px; padding-top: 6px; border-top: 0; display: flex; justify-content: space-between; align-items: center; font-size: calc(7.8pt + (var(--er-fs-offset, 0.4pt) * 0.35)); font-style: italic; color: #334155; }
.er-sheet-isi.er-fit-onepage > .er-page-foot { margin-top: auto; }

/* Tier 1: Kompak Estetik (teks cukup banyak) */
.er-sheet-isi.er-density-1 { --er-tier-shrink: -0.4pt; padding: 7.5mm 12.5mm 6.5mm; line-height: 1.22; }
.er-sheet-isi.er-density-1 .er-meta { margin-bottom: 5px; line-height: 1.2; }
.er-sheet-isi.er-density-1 .er-h-title-isi { margin: 2px 0 5px; }
.er-sheet-isi.er-density-1 .er-tbl { margin-bottom: 5px; }
.er-sheet-isi.er-density-1 .er-tbl th,
.er-sheet-isi.er-density-1 .er-tbl td { padding: 2.6px 5px; }
.er-sheet-isi.er-density-1 .er-tbl td.cap { line-height: 1.2; }
.er-sheet-isi.er-density-1 .er-tbl td.er-grp-row { padding: 2.6px 5px; }
.er-sheet-isi.er-density-1 .er-flow-sec { margin-top: 5px; }
.er-sheet-isi.er-density-1 .er-p2-slot-ekskul .er-ekskul-sec { margin-bottom: 5px; }
.er-sheet-isi.er-density-1 .er-kok-narasi { line-height: 1.22; padding: 4px 6.5px !important; }
.er-sheet-isi.er-density-1 .er-kok-p { margin-bottom: 2px; }
.er-sheet-isi.er-density-1 .er-p2-grid { margin-top: 3px; margin-bottom: 5px; }
.er-sheet-isi.er-density-1 .er-absen-tbl td { padding: 2.8px 6px; }
.er-sheet-isi.er-density-1 .er-cat-cell { line-height: 1.24; padding: 4px 6px !important; }
.er-sheet-isi.er-density-1 .er-naik-box { padding: 4px 8px; margin-bottom: 5px; }
.er-sheet-isi.er-density-1 .er-tanggapan-td { height: 40px; }
.er-sheet-isi.er-density-1 .er-sign-top { margin-top: 8px; }
.er-sheet-isi.er-density-1 .er-sign-space { height: 38px; }
.er-sheet-isi.er-density-1 .er-sign-center { margin-top: 6px; }

/* Tier 2: Padat Terbaca (batas minimum estetis agar muat 1 lembar) */
.er-sheet-isi.er-density-2 { --er-tier-shrink: -0.8pt; padding: 6.5mm 12mm 5.5mm; line-height: 1.18; }
.er-sheet-isi.er-density-2 .er-meta { margin-bottom: 4px; line-height: 1.16; }
.er-sheet-isi.er-density-2 .er-meta td { padding: 0.5px 3px 0.5px 0; }
.er-sheet-isi.er-density-2 .er-h-title-isi { margin: 1px 0 4px; }
.er-sheet-isi.er-density-2 .er-tbl { margin-bottom: 4px; }
.er-sheet-isi.er-density-2 .er-tbl th,
.er-sheet-isi.er-density-2 .er-tbl td { padding: 2px 4.5px; }
.er-sheet-isi.er-density-2 .er-tbl td.cap { line-height: 1.17; }
.er-sheet-isi.er-density-2 .er-tbl td.er-grp-row { padding: 2px 4.5px; }
.er-sheet-isi.er-density-2 .er-flow-sec { margin-top: 4px; }
.er-sheet-isi.er-density-2 .er-p2-slot-ekskul .er-ekskul-sec { margin-bottom: 4px; }
.er-sheet-isi.er-density-2 .er-kok-narasi { line-height: 1.18; padding: 3px 6px !important; }
.er-sheet-isi.er-density-2 .er-kok-p { margin-bottom: 2px; }
.er-sheet-isi.er-density-2 .er-p2-grid { margin-top: 2px; margin-bottom: 4px; }
.er-sheet-isi.er-density-2 .er-absen-tbl td { padding: 2.2px 5px; }
.er-sheet-isi.er-density-2 .er-cat-cell { line-height: 1.19; padding: 3.5px 5.5px !important; }
.er-sheet-isi.er-density-2 .er-naik-box { padding: 3.5px 7px; margin-bottom: 4px; }
.er-sheet-isi.er-density-2 .er-tanggapan-td { height: 34px; }
.er-sheet-isi.er-density-2 .er-sign-top { margin-top: 6px; }
.er-sheet-isi.er-density-2 .er-sign-space { height: 33px; }
.er-sheet-isi.er-density-2 .er-sign-center { margin-top: 4px; }

/* Tier 4: Mode Alir Berkelanjutan (bila teks sangat panjang melewati 2 halaman) */
.er-student-pack.er-flow-continuous .er-sheet-p1 {
  page-break-after: auto !important;
  break-after: auto !important;
  padding-bottom: 4px;
  margin-bottom: 0;
  border-bottom-left-radius: 0;
  border-bottom-right-radius: 0;
}
.er-student-pack.er-flow-continuous .er-sheet-p1 > .er-page-foot { display: none !important; }
.er-student-pack.er-flow-continuous .er-sheet-p2 {
  padding-top: 4px;
  margin-top: 0;
  border-top-left-radius: 0;
  border-top-right-radius: 0;
}
.er-student-pack.er-flow-continuous .er-sheet-p2 > .er-meta { display: none !important; }

/* Helper saat mengukur dimensi fisik kertas A4/F4 */
body.er-is-measuring .er-sheet.er-sheet-isi {
  width: <?= $_sheetWidthCss; ?> !important;
  max-width: none !important;
  min-height: 0 !important;
  height: auto !important;
  display: flex !important;
  flex-direction: column !important;
  box-sizing: border-box !important;
}
body.er-is-measuring .er-sheet.er-sheet-isi .er-meta {
  display: grid !important;
  grid-template-columns: 1.25fr 0.75fr !important;
}
body.er-is-measuring .er-sheet.er-sheet-isi .er-p2-grid {
  display: grid !important;
  grid-template-columns: 0.37fr 0.63fr !important;
}

@media screen and (max-width: 960px) {
  .cr-filters { grid-template-columns: 1fr 1fr; }
  .cr-font-bar { grid-template-columns: 1fr 1fr; }
  .er-meta, .er-p2-grid { grid-template-columns: 1fr; }
  .er-sheet, .er-sheet.er-sheet-isi, .er-sheet.er-sheet-isi.er-fit-onepage { width: 100%; padding: 14px; min-height: auto; height: auto; }
}
@media screen and (max-width: 560px) { .cr-filters, .cr-font-bar { grid-template-columns: 1fr; } }

@media print {
  @page { size: <?= $kertas === 'F4' ? '215mm 330mm' : 'A4 portrait'; ?>; margin: 0; }
  html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; color: #000 !important; }
  .playful-orbs, .sidebar, .no-print, .cr-head, .cr-panel, .page-nav-bar, .top-right-tools, .mobile-menu-toggle, .app-toast-wrap, .er-layout-status { display: none !important; }
  .main-content { margin: 0 !important; padding: 0 !important; }
  .cr-wrap { max-width: none !important; margin: 0 !important; }
  .er-student-pack { margin: 0 !important; padding: 0 !important; }
  .er-sheet {
    width: 100% !important;
    min-height: 0 !important;
    margin: 0 !important;
    border-radius: 0 !important;
    box-shadow: none !important;
    page-break-after: always !important;
    break-after: page !important;
  }
  .er-sheet:not(.er-sheet-isi) {
    padding: 10mm 14mm !important;
  }
  .er-sheet.er-sheet-isi.er-fit-onepage {
    height: <?= $_safeHeightCss; ?> !important;
    min-height: <?= $_safeHeightCss; ?> !important;
    display: flex !important;
    flex-direction: column !important;
    box-sizing: border-box !important;
  }
  .er-sheet.er-sheet-isi.er-fit-onepage > .er-page-foot {
    margin-top: auto !important;
  }
  .er-sheet.er-sheet-isi:not(.er-fit-onepage) {
    min-height: 0 !important;
    height: auto !important;
    display: block !important;
    -webkit-box-decoration-break: clone;
    box-decoration-break: clone;
  }
  .er-student-pack.er-flow-continuous .er-sheet-p1 {
    page-break-after: auto !important;
    break-after: auto !important;
    padding-bottom: 4px !important;
  }
  .er-student-pack.er-flow-continuous .er-sheet-p2 {
    padding-top: 4px !important;
  }
  .er-sheet.er-sheet-cover { padding: 10mm 14mm !important; }
  .er-sheet.er-last-sheet { page-break-after: auto !important; break-after: auto !important; }
  .er-sheet .er-meta { display: grid !important; grid-template-columns: 1.25fr 0.75fr !important; }
  .er-sheet .er-p2-grid { display: grid !important; grid-template-columns: 0.37fr 0.63fr !important; }
  .er-tbl thead { display: table-header-group; }
  .er-tbl tr, .er-box-note, .er-keep-together {
    break-inside: avoid !important;
    page-break-inside: avoid !important;
  }
  .er-cover { height: <?= $kertas === 'F4' ? '305mm' : '275mm'; ?> !important; padding: 20mm 15mm !important; margin-bottom: 0 !important; border: none !important; }
}
</style>

<main class="main-content">
<div id="crWrap"
     class="cr-wrap<?= $kunci_huruf ? ' er-lock-font' : ''; ?>"
     data-explicit-font="<?= $_hasExplicitFontQuery ? '1' : '0'; ?>"
     style="--er-isi-font: <?= erapor_h($_fontChoices[$jenis_huruf]['css']); ?>; --er-fs-offset: <?= erapor_h($_fontSizeChoices[$ukuran_huruf]['offset']); ?>;">
    <?php
        $qBase = [
            'id_tahun_ajaran' => $id_tahun,
            'id_kelas' => $id_kelas,
            'id_siswa' => $id_siswa_filter,
            'kertas' => $kertas,
            'jenis_huruf' => $jenis_huruf,
            'ukuran_huruf' => $ukuran_huruf,
            'kunci_huruf' => $kunci_huruf ? '1' : '0',
        ];
        $urlIsi = '?' . http_build_query($qBase + ['mode' => 'isi']);
        $urlCover = '?' . http_build_query($qBase + ['mode' => 'cover']);
        $urlMassal = '?' . http_build_query([
            'id_tahun_ajaran' => $id_tahun,
            'id_kelas' => $id_kelas,
            'id_siswa' => 0,
            'kertas' => $kertas,
            'jenis_huruf' => $jenis_huruf,
            'ukuran_huruf' => $ukuran_huruf,
            'kunci_huruf' => $kunci_huruf ? '1' : '0',
            'mode' => $mode,
            'massal' => '1',
            'auto_print' => '1',
        ]);
    ?>

    <div class="cr-head no-print">
        <div>
            <h1>🖨️ Cetak e-Rapor Kurikulum Merdeka</h1>
            <p>
                <?= $mode === 'cover'
                    ? 'Mode Cover &amp; Identitas Siswa (Khusus Kelas 1 / Siswa Baru) · Logo dapat diganti di Pengaturan Rapor.'
                    : 'Mode Isi Rapor Semester (Kelas 1 s.d. Kelas 6) · Nilai, Capaian Kompetensi, Ekskul, Absensi &amp; Tanda Tangan 3 Pihak.'; ?>
            </p>
        </div>
        <?php if ($siswa_list): ?>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button type="button" class="cr-btn cr-btn-print" onclick="window.print()">
                    <?= $massal
                        ? '🖨️ Cetak Sekarang (' . count($siswa_list) . ' Siswa)'
                        : ($mode === 'cover' ? '🖨️ Cetak Cover (1 Siswa)' : '🖨️ Cetak Isi Rapor (1 Siswa)'); ?>
                </button>
                <?php if ($total_siswa_kelas > 1 && !$massal): ?>
                    <a href="<?= erapor_h($urlMassal); ?>" class="cr-btn cr-btn-mass">
                        🖨️ Cetak Semua (1 Kelas — <?= $total_siswa_kelas; ?> Siswa)
                    </a>
                <?php elseif ($massal): ?>
                    <a href="?<?= erapor_h(http_build_query($qBase + ['mode' => $mode])); ?>" class="cr-btn" style="background:rgba(148,163,184,0.28);color:inherit">
                        👁️ Kembali ke Pratinjau 1 Siswa
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="no-print" style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px">
        <a href="<?= erapor_h($urlIsi); ?>"
           class="cr-btn"
           style="<?= $mode === 'isi' ? '' : 'background:rgba(148,163,184,0.22);color:inherit;box-shadow:none'; ?>">
            📄 Cetak Isi Rapor (Semester)
        </a>
        <a href="<?= erapor_h($urlCover); ?>"
           class="cr-btn"
           style="<?= $mode === 'cover' ? '' : 'background:rgba(148,163,184,0.22);color:inherit;box-shadow:none'; ?>">
            📘 Cetak Cover &amp; Identitas (Kelas 1 / Siswa Baru)
        </a>
        <a href="../laporan/cetak_daftar_hadir_rapot.php?id_kelas=<?= (int)$id_kelas; ?>&amp;id_tahun_ajaran=<?= (int)$id_tahun; ?>"
           class="cr-btn"
           style="background:rgba(16,185,129,0.18);color:var(--play-text,#047857);box-shadow:none">
            📋 Daftar Hadir Pengambilan Rapor
        </a>
    </div>

    <section class="cr-panel glass no-print">
        <form method="get">
            <input type="hidden" name="mode" value="<?= erapor_h($mode); ?>">
            <div class="cr-filters">
                <div class="cr-field">
                    <label>Tahun Ajaran / Semester</label>
                    <select class="cr-fc fc" name="id_tahun_ajaran">
                        <?php foreach ($tahun_list as $t): ?>
                            <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                                <?= erapor_h($t['tahun_ajaran']); ?> — <?= erapor_h($t['semester']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="cr-field">
                    <label>Kelas</label>
                    <select class="cr-fc fc" name="id_kelas" onchange="this.form.submit()">
                        <?php foreach ($kelas_list as $k):
                            $kLabel = sicibu_format_kelas((string)$k['nama_kelas']);
                        ?>
                            <option value="<?= (int)$k['id_kelas']; ?>" <?= $id_kelas === (int)$k['id_kelas'] ? 'selected' : ''; ?>>
                                <?= erapor_h($kLabel); ?> (<?= erapor_fase((int)$k['tingkat']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="cr-field">
                    <label>Pilih Siswa</label>
                    <select class="cr-fc fc" name="id_siswa">
                        <option value="0">Semua Siswa (<?= count($siswa_opts); ?>)</option>
                        <?php foreach ($siswa_opts as $so): ?>
                            <option value="<?= (int)$so['id_siswa']; ?>" <?= $id_siswa_filter === (int)$so['id_siswa'] ? 'selected' : ''; ?>>
                                <?= erapor_h($so['nama_siswa']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="cr-field">
                    <label>Ukuran Kertas</label>
                    <select class="cr-fc fc" name="kertas">
                        <option value="A4" <?= $kertas === 'A4' ? 'selected' : ''; ?>>A4 (210 x 297 mm)</option>
                        <option value="F4" <?= $kertas === 'F4' ? 'selected' : ''; ?>>F4 / Folio (215 x 330 mm)</option>
                    </select>
                </div>

                <button type="submit" class="cr-btn">🔎 Tampilkan Pratinjau</button>
            </div>

            <?php if ($mode === 'isi'): ?>
            <div class="cr-font-bar">
                <div class="cr-field">
                    <label for="erFontSelect">Jenis Huruf Cetak</label>
                    <select class="cr-fc fc" id="erFontSelect" name="jenis_huruf">
                        <?php foreach ($_fontChoices as $_fKey => $_fCfg): ?>
                            <option value="<?= erapor_h($_fKey); ?>" data-css="<?= erapor_h($_fCfg['css']); ?>" <?= $jenis_huruf === $_fKey ? 'selected' : ''; ?>>
                                <?= erapor_h($_fCfg['label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="cr-field">
                    <label for="erFontSizeSelect">Ukuran Huruf Isi Rapor</label>
                    <div class="cr-size-stepper">
                        <button type="button" class="cr-step-btn" id="erFontMinus" title="Perkecil huruf" aria-label="Perkecil huruf">A−</button>
                        <select class="cr-fc fc" id="erFontSizeSelect" name="ukuran_huruf">
                            <?php foreach ($_fontSizeChoices as $_sKey => $_sCfg): ?>
                                <option value="<?= erapor_h($_sKey); ?>" data-offset="<?= erapor_h($_sCfg['offset']); ?>" <?= $ukuran_huruf === $_sKey ? 'selected' : ''; ?>>
                                    <?= erapor_h($_sCfg['label']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="cr-step-btn" id="erFontPlus" title="Perbesar huruf" aria-label="Perbesar huruf">A+</button>
                    </div>
                </div>

                <label class="cr-font-lock" title="Centang agar huruf tidak dikecilkan otomatis meski isi rapor panjang">
                    <input type="checkbox" id="erLockFontCheck" name="kunci_huruf" value="1" <?= $kunci_huruf ? 'checked' : ''; ?>>
                    <span>Jaga huruf tetap besar (jangan kecilkan otomatis)</span>
                </label>

                <button type="button" class="cr-step-btn" id="erFontReset" title="Kembalikan pengaturan huruf awal">↺ Standar</button>
            </div>
            <?php else: ?>
                <input type="hidden" name="jenis_huruf" value="<?= erapor_h($jenis_huruf); ?>">
                <input type="hidden" name="ukuran_huruf" value="<?= erapor_h($ukuran_huruf); ?>">
                <?php if ($kunci_huruf): ?><input type="hidden" name="kunci_huruf" value="1"><?php endif; ?>
            <?php endif; ?>
        </form>
    </section>

    <?php if ($siswa_opts): ?>
    <section class="cr-panel glass no-print" style="padding:14px 18px">
        <details>
            <summary style="cursor:pointer;font-weight:800;font-size:13.5px;display:flex;align-items:center;justify-content:space-between;list-style:none">
                <span>👤 Cetak Cepat Per Siswa (1 Siswa = 2 Lembar) — <?= count($siswa_opts); ?> Siswa di Kelas Ini</span>
                <span style="font-size:12px;opacity:0.75">Klik untuk buka daftar siswa ▾</span>
            </summary>
            <div style="margin-top:12px;max-height:260px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:8px">
                <?php foreach ($siswa_opts as $idx => $so):
                    $soId = (int)$so['id_siswa'];
                    $soBase = ['id_tahun_ajaran' => $id_tahun, 'id_kelas' => $id_kelas, 'id_siswa' => $soId, 'kertas' => $kertas, 'jenis_huruf' => $jenis_huruf, 'ukuran_huruf' => $ukuran_huruf, 'kunci_huruf' => $kunci_huruf ? '1' : '0', 'auto_print' => '1'];
                ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 11px;border-radius:12px;border:1px solid var(--play-row-border,rgba(148,163,184,0.25))">
                        <div style="min-width:0">
                            <div style="font-weight:700;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= $idx + 1; ?>. <?= erapor_h($so['nama_siswa']); ?></div>
                            <small style="font-size:11px">NIS: <?= erapor_h($so['nis'] ?: '-'); ?></small>
                        </div>
                        <div style="display:flex;gap:5px;flex-shrink:0">
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'cover'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:rgba(14,165,233,0.18);color:var(--play-accent,#0284c7)">📘 Cetak Cover</a>
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'isi'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:linear-gradient(135deg,#10b981,#059669)">📄 Cetak Isi Rapor</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
    </section>
    <?php endif; ?>

    <?php if ($preview_only_first): ?>
        <section class="cr-panel glass no-print" style="padding:12px 18px;font-size:13px;font-weight:600">
            👁️ Pratinjau layar hanya menampilkan <strong>1 siswa pertama (<?= erapor_h($siswa_list[0]['nama_siswa']); ?>)</strong> agar halaman ringan.
            Klik tombol <strong>Cetak Semua (1 Kelas — <?= $total_siswa_kelas; ?> Siswa)</strong> di kanan atas untuk mencetak seluruh kelas, atau pilih siswa tertentu di atas.
        </section>
    <?php endif; ?>

    <?php if ($siswa_list && $mode === 'isi'):
        $miss_nilai = 0; $miss_cat = 0; $miss_pram = 0;
        foreach ($siswa_list as $_swChk) {
            $_sidChk = (int)$_swChk['id_siswa'];
            foreach ($mapel_list as $_mChk) {
                $_midChk = (int)$_mChk['id_mapel'];
                $_enChk = $erapor_nilai_map[$_sidChk][$_midChk] ?? null;
                $_lgChk = $legacy_nilai_map[$_sidChk][$_midChk] ?? null;
                $_hasVal = ($_enChk && $_enChk['nilai_rapor'] !== null && $_enChk['nilai_rapor'] !== '')
                    || ($_lgChk && (($_lgChk['nilai_rapor'] ?? $_lgChk['nilai_akhir'] ?? 0) > 0));
                if (!$_hasVal) $miss_nilai++;
            }
            $_catChk = $catatan_map[$_sidChk] ?? [];
            if (trim((string)($_catChk['catatan_wali'] ?? '')) === '') $miss_cat++;
            $_eksChk = $ekskul_map[$_sidChk] ?? [];
            $_hp = false;
            foreach ($_eksChk as $_ekC) { if (stripos((string)$_ekC['nama_ekskul'], 'pramuka') !== false) { $_hp = true; break; } }
            if (!$_hp) $miss_pram++;
        }
        if ($miss_nilai > 0 || $miss_cat > 0 || $miss_pram > 0):
    ?>
        <section class="cr-panel glass no-print" style="padding:12px 18px;font-size:13px;border-left:4px solid #f59e0b">
            <strong>⚠️ Cek Kelengkapan Sebelum Cetak (untuk <?= count($siswa_list); ?> siswa ditampilkan):</strong>
            <span style="display:inline-flex;gap:10px;flex-wrap:wrap;margin-left:6px">
                <?php if ($miss_nilai > 0): ?><span>• <?= $miss_nilai; ?> sel nilai mapel masih kosong (<a href="nilai.php?id_kelas=<?= $id_kelas; ?>&amp;id_tahun_ajaran=<?= $id_tahun; ?>" style="font-weight:800">Isi Nilai →</a>)</span><?php endif; ?>
                <?php if ($miss_cat > 0): ?><span>• <?= $miss_cat; ?> catatan wali kosong (<a href="catatan.php?id_kelas=<?= $id_kelas; ?>&amp;id_tahun_ajaran=<?= $id_tahun; ?>" style="font-weight:800">Isi Catatan →</a>)</span><?php endif; ?>
                <?php if ($miss_pram > 0): ?><span>• <?= $miss_pram; ?> nilai Pramuka belum diinput pembina (<a href="../ekstrakurikuler/nilai.php?id_kelas=<?= $id_kelas; ?>&amp;id_tahun_ajaran=<?= $id_tahun; ?>" style="font-weight:800">Input di Menu Eskul →</a> · <a href="catatan.php?id_kelas=<?= $id_kelas; ?>&amp;id_tahun_ajaran=<?= $id_tahun; ?>" style="font-weight:800">Isi Langsung di Catatan →</a>)</span><?php endif; ?>
            </span>
        </section>
    <?php endif; endif; ?>

    <?php if (!$siswa_list): ?>
        <section class="cr-panel glass"><p style="margin:0;text-align:center;padding:24px">Belum ada siswa pada kelas / tahun ajaran yang dipilih.</p></section>
    <?php else: ?>
        <?php $_totalSwPrint = count($siswa_list); foreach ($siswa_list as $_swIdx => $sw):
            $_isLastStudent = ($_swIdx === $_totalSwPrint - 1);
            $sid = (int)$sw['id_siswa'];
            $eks = $ekskul_map[$sid] ?? [];
            $cat = $catatan_map[$sid] ?? [];
            if (((int)($cat['absen_manual'] ?? 0) === 1) && isset($cat['sakit']) && $cat['sakit'] !== null) {
                $ab = ['sakit' => (int)$cat['sakit'], 'izin' => (int)($cat['izin'] ?? 0), 'alpa' => (int)($cat['alpa'] ?? 0)];
            } else {
                $ab = $absen_map[$sid] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
            }
            $jk = ($sw['jenis_kelamin'] ?? '') === 'P' ? 'Perempuan' : (($sw['jenis_kelamin'] ?? '') === 'L' ? 'Laki-laki' : '-');
            $ttl_tgl = (!empty($sw['tanggal_lahir']) && $sw['tanggal_lahir'] !== '0000-00-00') ? cetak_tgl_indo((string)$sw['tanggal_lahir']) : '-';
            $ttl = trim((string)($sw['tempat_lahir'] ?? '-')) . ', ' . $ttl_tgl;
        ?>

        <?php if ($mode === 'cover'): ?>
        <!-- HALAMAN 1A: COVER RAPOR -->
        <section class="er-sheet er-sheet-cover">
            <div class="er-cover">
                <div>
                    <?php if ($sekolah['logo']): ?>
                        <img src="<?= erapor_h($sekolah['logo']); ?>" alt="Logo" class="er-cover-logo" onerror="this.style.display='none'">
                    <?php else: ?>
                        <div style="font-size:52px;margin-bottom:8px">🎓</div>
                    <?php endif; ?>
                    <h2>RAPOR<br>PESERTA DIDIK<br>SEKOLAH DASAR<br>(SD)</h2>
                </div>

                <div style="width:100%">
                    <div class="er-cover-label">Nama Peserta Didik:</div>
                    <div class="er-cover-box"><?= erapor_h($sw['nama_siswa']); ?></div>

                    <div class="er-cover-label">NISN / NIS:</div>
                    <div class="er-cover-box"><?= erapor_h(($sw['nisn'] ?: '-') . ' / ' . ($sw['nis'] ?: '-')); ?></div>
                </div>

                <div class="er-cover-foot">
                    KEMENTERIAN PENDIDIKAN, KEBUDAYAAN, RISET, DAN TEKNOLOGI<br>
                    REPUBLIK INDONESIA<br><br>
                    <?= erapor_h($sekolah['nama_sekolah']); ?><br>
                    <span style="font-size:10pt;font-weight:400;text-transform:none">NPSN: <?= erapor_h($sekolah['npsn']); ?> · <?= erapor_h($sekolah['alamat']); ?></span>
                </div>
            </div>
        </section>

        <!-- HALAMAN 1B: IDENTITAS PESERTA DIDIK -->
        <section class="er-sheet<?= $_isLastStudent ? ' er-last-sheet' : ''; ?>">
            <h2 class="er-h-title">IDENTITAS PESERTA DIDIK</h2>
            <table class="er-id-tbl">
                <tr><td class="no">1.</td><td class="lbl">Nama Peserta Didik (Lengkap)</td><td class="sep">:</td><td><strong><?= erapor_h($sw['nama_siswa']); ?></strong></td></tr>
                <tr><td class="no">2.</td><td class="lbl">NISN / NIS</td><td class="sep">:</td><td><?= erapor_h(($sw['nisn'] ?: '-') . ' / ' . ($sw['nis'] ?: '-')); ?></td></tr>
                <tr><td class="no">3.</td><td class="lbl">Tempat, Tanggal Lahir</td><td class="sep">:</td><td><?= erapor_h($ttl); ?></td></tr>
                <tr><td class="no">4.</td><td class="lbl">Jenis Kelamin</td><td class="sep">:</td><td><?= erapor_h($jk); ?></td></tr>
                <tr><td class="no">5.</td><td class="lbl">Agama</td><td class="sep">:</td><td><?= erapor_h($sw['agama'] ?? '-'); ?></td></tr>
                <tr><td class="no">6.</td><td class="lbl">Pendidikan Sebelumnya</td><td class="sep">:</td><td><?= erapor_h($sw['sekolah_asal'] ?? '-'); ?></td></tr>
                <tr><td class="no">7.</td><td class="lbl">Alamat Peserta Didik</td><td class="sep">:</td><td><?= erapor_h($sw['alamat'] ?? '-'); ?></td></tr>
                <tr><td class="no">8.</td><td class="lbl">Nama Orang Tua</td><td class="sep"></td><td></td></tr>
                <tr><td class="no"></td><td class="lbl" style="padding-left:14px">a. Ayah</td><td class="sep">:</td><td><?= erapor_h($sw['nama_ayah'] ?? '-'); ?></td></tr>
                <tr><td class="no"></td><td class="lbl" style="padding-left:14px">b. Ibu</td><td class="sep">:</td><td><?= erapor_h($sw['nama_ibu'] ?? '-'); ?></td></tr>
                <tr><td class="no">9.</td><td class="lbl">Pekerjaan Orang Tua</td><td class="sep"></td><td></td></tr>
                <tr><td class="no"></td><td class="lbl" style="padding-left:14px">a. Ayah</td><td class="sep">:</td><td><?= erapor_h($sw['ayah_pekerjaan'] ?? '-'); ?></td></tr>
                <tr><td class="no"></td><td class="lbl" style="padding-left:14px">b. Ibu</td><td class="sep">:</td><td><?= erapor_h($sw['ibu_pekerjaan'] ?? '-'); ?></td></tr>
                <tr><td class="no">10.</td><td class="lbl">Nama Wali Peserta Didik</td><td class="sep">:</td><td><?= erapor_h($sw['nama_wali'] ?? '-'); ?></td></tr>
                <tr><td class="no">11.</td><td class="lbl">Pekerjaan Wali</td><td class="sep">:</td><td><?= erapor_h($sw['wali_pekerjaan'] ?? '-'); ?></td></tr>
                <tr><td class="no">12.</td><td class="lbl">No. Telepon / HP</td><td class="sep">:</td><td><?= erapor_h($sw['no_wa_aktif'] ?? $sw['hp'] ?? $sw['telepon'] ?? '-'); ?></td></tr>
            </table>

            <div class="er-sign-top" style="margin-top:28px">
                <div style="width:30mm;height:40mm;border:1px solid #000;display:flex;align-items:center;justify-content:center;font-size:9pt">Pas Foto<br>3 x 4</div>
                <div class="er-sign-box">
                    <?= erapor_h($setting['tempat_cetak']); ?>, <?= erapor_h($tgl_rapor_indo); ?><br>
                    Kepala <?= erapor_h($sekolah['nama_sekolah']); ?>,
                    <div class="er-sign-space"></div>
                    <strong><u><?= erapor_h($kepsek_nama); ?></u></strong><br>
                    NIP. <?= erapor_h($setting['nip_kepala']); ?>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($mode === 'isi'):
            $metaHtml = '<div class="er-meta">'
                . '<table>'
                . '<tr><td class="lbl">Nama Murid</td><td class="sep">:</td><td>' . erapor_h($sw['nama_siswa']) . '</td></tr>'
                . '<tr><td class="lbl">NIS/NISN</td><td class="sep">:</td><td>' . erapor_h(($sw['nis'] ?: '-') . ' / ' . ($sw['nisn'] ?: '-')) . '</td></tr>'
                . '<tr><td class="lbl">Sekolah</td><td class="sep">:</td><td>' . erapor_h($sekolah['nama_sekolah']) . '</td></tr>'
                . '<tr><td class="lbl">Alamat</td><td class="sep">:</td><td>' . erapor_h($sekolah['alamat']) . '</td></tr>'
                . '</table>'
                . '<table>'
                . '<tr><td class="lbl">Kelas</td><td class="sep">:</td><td>' . erapor_h($kelas_nama_clean) . '</td></tr>'
                . '<tr><td class="lbl">Fase</td><td class="sep">:</td><td>' . erapor_h($fase_label) . '</td></tr>'
                . '<tr><td class="lbl">Semester</td><td class="sep">:</td><td>' . erapor_h((string)$sem_num_cetak) . '</td></tr>'
                . '<tr><td class="lbl">Tahun Ajaran</td><td class="sep">:</td><td>' . erapor_h($periode['tahun_ajaran'] ?? '-') . '</td></tr>'
                . '</table>'
                . '</div>';

            $mapel_wajib = [];
            $mapel_pilihan = [];
            foreach ($mapel_list as $_mItem) {
                $_kelLow = strtolower(trim((string)($_mItem['kelompok'] ?? 'Wajib')));
                if (in_array($_kelLow, ['muatan lokal', 'pilihan'], true)) {
                    $mapel_pilihan[] = $_mItem;
                } else {
                    $mapel_wajib[] = $_mItem;
                }
            }
            $mapel_groups = [];
            if ($mapel_wajib) $mapel_groups[] = ['label' => 'Kelompok A', 'rows' => $mapel_wajib];
            if ($mapel_pilihan) $mapel_groups[] = ['label' => 'Mata Pelajaran Pilihan', 'rows' => $mapel_pilihan];

            $kok_paragraphs = [];
            foreach ($kok_tema_list as $ktId => $kt) {
                $krow = $kok_siswa_map[$sid][(int)$ktId] ?? null;
                $kDesc = trim((string)($krow['deskripsi'] ?? ''));
                if ($kDesc !== '') $kok_paragraphs[] = $kDesc;
            }

            $eks_print = [];
            $has_pramuka = false;
            foreach ($eks as $ek) {
                if (stripos((string)$ek['nama_ekskul'], 'pramuka') !== false) {
                    $has_pramuka = true;
                    array_unshift($eks_print, $ek);
                } else {
                    $eks_print[] = $ek;
                }
            }
            if (!$has_pramuka) {
                array_unshift($eks_print, [
                    'nama_ekskul' => 'Pramuka',
                    'predikat' => '-',
                    'keterangan' => 'Belum dinilai pembina ekstrakurikuler.',
                ]);
            }
            $footLeft = erapor_h($kelas_nama_clean . ' | ' . $sw['nama_siswa'] . ' | ' . ($sw['nis'] ?: '-'));
        ?>
        <div class="er-student-pack" data-paper-mm="<?= (int)$_paperMm; ?>">
        <div class="er-layout-status no-print">
            <span>🖨️ <strong><?= erapor_h($sw['nama_siswa']); ?></strong> · <span class="er-layout-msg">Menghitung kepadatan cetak <?= erapor_h($kertas); ?>...</span></span>
            <span style="opacity:.75;font-size:11px">Pratinjau otomatis menyesuaikan mode cetak</span>
        </div>
        <!-- HALAMAN 1: LAPORAN HASIL BELAJAR, KOKURIKULER, EKSTRAKURIKULER -->
        <section class="er-sheet er-sheet-flow er-sheet-isi er-sheet-p1 er-density-0">
            <?= $metaHtml; ?>
            <h2 class="er-h-title-isi">LAPORAN HASIL BELAJAR</h2>

            <table class="er-tbl">
                <thead>
                    <tr>
                        <th style="width:34px">No</th>
                        <th style="width:180px">Mata Pelajaran</th>
                        <th style="width:76px">Nilai Akhir</th>
                        <th>Capaian Kompetensi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mapel_groups as $grp): ?>
                        <tr><td colspan="4" class="er-grp-row"><?= erapor_h($grp['label']); ?></td></tr>
                        <?php $no = 1; foreach ($grp['rows'] as $m):
                            $mid = (int)$m['id_mapel'];
                            $en = $erapor_nilai_map[$sid][$mid] ?? null;
                            $lg = $legacy_nilai_map[$sid][$mid] ?? null;

                            $nilai_val = null;
                            if ($en && $en['nilai_rapor'] !== null && $en['nilai_rapor'] !== '' && is_numeric($en['nilai_rapor'])) {
                                $nilai_val = (float)$en['nilai_rapor'];
                            } elseif ($lg) {
                                $lg_raw = $lg['nilai_rapor'] ?? $lg['nilai_akhir'] ?? null;
                                if ($lg_raw !== null && $lg_raw !== '' && is_numeric($lg_raw) && (float)$lg_raw > 0) {
                                    $nilai_val = (float)$lg_raw;
                                }
                            }

                            $desc = trim((string)($en['deskripsi_final'] ?? ''));
                            if ($desc === '' && $en) {
                                $desc = trim((string)($en['deskripsi_tertinggi'] ?? '') . ' ' . (string)($en['deskripsi_terendah'] ?? ''));
                            }
                            if ($desc === '' && $lg && !empty($lg['keterangan'])) {
                                $desc = trim((string)$lg['keterangan']);
                            }
                            if ($desc === '') $desc = '-';
                        ?>
                        <tr>
                            <td class="no"><?= $no++; ?></td>
                            <td><?= erapor_h($m['nama_mapel']); ?></td>
                            <td class="num"><?= $nilai_val !== null ? (int)round($nilai_val) : '-'; ?></td>
                            <td class="cap"><?= nl2br(erapor_h($desc)); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="er-flow-sec er-kok-sec">
                <table class="er-tbl">
                    <thead>
                        <tr>
                            <th>Kokurikuler</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="cap er-kok-narasi">
                                <?php if ($kok_paragraphs): foreach ($kok_paragraphs as $kp): ?>
                                    <p class="er-kok-p"><?= nl2br(erapor_h($kp)); ?></p>
                                <?php endforeach; else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="er-flow-sec er-ekskul-sec">
                <table class="er-tbl">
                    <thead>
                        <tr>
                            <th style="width:34px">No</th>
                            <th style="width:185px">Ekstrakurikuler</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $pram_ref_cetak = trim((string)($setting['tanggal_rapor'] ?? '')) ?: date('Y-m-d');
                        foreach ($eks_print as $ei => $ek):
                            $ekNamaPrint = function_exists('erapor_normalize_eskul_name')
                                ? erapor_normalize_eskul_name((string)($ek['nama_ekskul'] ?? ''))
                                : trim((string)($ek['nama_ekskul'] ?? ''));
                            $ekKet = trim((string)($ek['keterangan'] ?? ''));
                            $ekPredVal = trim((string)($ek['predikat'] ?? ''));
                            if (stripos($ekNamaPrint, 'pramuka') !== false && $ekPredVal !== '-' && $ekPredVal !== '' && function_exists('erapor_resolve_eskul_desc')) {
                                $ekKet = erapor_resolve_eskul_desc($ekKet, $ekPredVal, $ekNamaPrint, $sw['tanggal_lahir'] ?? null, $tingkat, $pram_ref_cetak);
                            } elseif ($ekKet === '') {
                                $ekKet = $ekPredVal;
                            }
                        ?>
                            <tr>
                                <td class="no"><?= $ei + 1; ?></td>
                                <td><?= erapor_h($ekNamaPrint); ?></td>
                                <td class="cap"><?= $ekKet !== '' ? nl2br(erapor_h($ekKet)) : '-'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="er-ekskul-anchor" hidden></div>
            <div class="er-page-foot">
                <span><?= $footLeft; ?></span>
                <span class="er-foot-pnum" data-default-label="Halaman : 1">Halaman : 1</span>
            </div>
        </section>

        <!-- HALAMAN 2: KETIDAKHADIRAN, CATATAN WALI, KENAIKAN, TANGGAPAN ORANG TUA, TTD -->
        <section class="er-sheet er-sheet-flow er-sheet-isi er-sheet-p2 er-density-0<?= $_isLastStudent ? ' er-last-sheet' : ''; ?>">
            <?= $metaHtml; ?>
            <div class="er-p2-slot-ekskul"></div>

            <div class="er-p2-grid er-keep-together">
                <div>
                    <table class="er-tbl er-absen-tbl">
                        <thead>
                            <tr><th colspan="3">Ketidakhadiran</th></tr>
                        </thead>
                        <tbody>
                            <tr><td>Sakit</td><td style="width:12px;text-align:center;border-left:0;border-right:0">:</td><td style="width:64px;border-left:0"><?= (int)$ab['sakit']; ?> hari</td></tr>
                            <tr><td>Izin</td><td style="text-align:center;border-left:0;border-right:0">:</td><td style="border-left:0"><?= (int)$ab['izin']; ?> hari</td></tr>
                            <tr><td>Tanpa Keterangan</td><td style="text-align:center;border-left:0;border-right:0">:</td><td style="border-left:0"><?= (int)$ab['alpa']; ?> hari</td></tr>
                        </tbody>
                    </table>
                </div>
                <div>
                    <table class="er-tbl">
                        <thead>
                            <tr><th>Catatan Wali Kelas</th></tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="er-cat-cell">
                                    <?= trim((string)($cat['catatan_wali'] ?? '')) !== '' ? nl2br(erapor_h($cat['catatan_wali'])) : '-'; ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if ($sem_num_cetak === 2 && !empty($cat['keputusan_naik'])):
                $kepTxt = trim((string)$cat['keputusan_naik']);
                if (strtoupper($kepTxt) === 'NAIK TINGKAT' && $tingkat < 6) $kepTxt = 'Naik ke Kelas ' . ($tingkat + 1);
                elseif (strtoupper($kepTxt) === 'TIDAK NAIK') $kepTxt = 'Tinggal di Kelas ' . $tingkat;
                elseif (strtoupper($kepTxt) === 'LULUS') $kepTxt = 'Lulus';
                elseif (strtoupper($kepTxt) === 'TIDAK LULUS') $kepTxt = 'Tidak Lulus';
                $kepLabel = ($tingkat === 6 && stripos($kepTxt, 'lulus') !== false) ? 'Keterangan Kelulusan' : 'Keterangan Kenaikan Kelas';
            ?>
                <div class="er-naik-box er-keep-together">
                    <?= erapor_h($kepLabel); ?> : <?= erapor_h($kepTxt); ?>
                </div>
            <?php endif; ?>

            <?php
                $hasPrestasi = trim((string)($cat['prestasi_1'] ?? '')) !== '' || trim((string)($cat['prestasi_2'] ?? '')) !== '';
                if ($hasPrestasi):
            ?>
            <div class="er-keep-together" style="margin-bottom:9px">
                <table class="er-tbl" style="margin-bottom:0">
                    <thead>
                        <tr>
                            <th style="width:34px">No</th>
                            <th style="width:210px">Jenis Prestasi</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (trim((string)($cat['prestasi_1'] ?? '')) !== ''): ?>
                            <tr><td class="no">1</td><td><?= erapor_h($cat['prestasi_1']); ?></td><td class="cap"><?= erapor_h(($cat['prestasi_1_ket'] ?? '') !== '' ? $cat['prestasi_1_ket'] : '-'); ?></td></tr>
                        <?php endif; ?>
                        <?php if (trim((string)($cat['prestasi_2'] ?? '')) !== ''): ?>
                            <tr><td class="no"><?= trim((string)($cat['prestasi_1'] ?? '')) !== '' ? 2 : 1; ?></td><td><?= erapor_h($cat['prestasi_2']); ?></td><td class="cap"><?= erapor_h(($cat['prestasi_2_ket'] ?? '') !== '' ? $cat['prestasi_2_ket'] : '-'); ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <div class="er-keep-together">
                <table class="er-tbl">
                    <thead>
                        <tr><th>Tanggapan Orang Tua/Wali Murid</th></tr>
                    </thead>
                    <tbody>
                        <tr><td class="er-tanggapan-td"></td></tr>
                    </tbody>
                </table>
            </div>

            <div class="er-keep-together">
                <div class="er-sign-top">
                    <div class="er-sign-box">
                        <br>
                        Orang Tua Murid
                        <div class="er-sign-space"></div>
                        ......................................................
                    </div>
                    <div class="er-sign-box">
                        <?= erapor_h($setting['tempat_cetak']); ?>, <?= erapor_h($tgl_rapor_indo); ?><br>
                        Wali Kelas
                        <div class="er-sign-space"></div>
                        <strong><u><?= erapor_h($wali_nama); ?></u></strong><br>
                        NIP. <?= erapor_h($wali_nip); ?>
                    </div>
                </div>

                <div class="er-sign-center">
                    <div class="er-sign-box">
                        Kepala Sekolah
                        <div class="er-sign-space"></div>
                        <strong><u><?= erapor_h($kepsek_nama); ?></u></strong><br>
                        NIP. <?= erapor_h($setting['nip_kepala']); ?>
                    </div>
                </div>
            </div>

            <div class="er-page-foot">
                <span><?= $footLeft; ?></span>
                <span class="er-foot-pnum" data-default-label="Halaman : 2">Halaman : 2</span>
            </div>
        </section>
        </div>
        <?php endif; ?>

        <?php endforeach; ?>
    <?php endif; ?>
</div>
</main>
<script>
(function () {
    var STORAGE_KEY = 'sicibu_erapor_font_v1';
    var wrap = document.getElementById('crWrap');
    var fontSelect = document.getElementById('erFontSelect');
    var sizeSelect = document.getElementById('erFontSizeSelect');
    var minusBtn = document.getElementById('erFontMinus');
    var plusBtn = document.getElementById('erFontPlus');
    var lockCheck = document.getElementById('erLockFontCheck');
    var resetBtn = document.getElementById('erFontReset');
    var packs = document.querySelectorAll('.er-student-pack');

    var SIZE_ORDER = ['kompak', 'normal', 'nyaman', 'besar', 'ekstra'];
    var FONT_CSS = {
        tahoma: "Tahoma, Arial, Helvetica, sans-serif",
        arial: "Arial, Helvetica, sans-serif",
        calibri: "Calibri, 'Segoe UI', Arial, Helvetica, sans-serif",
        times: "'Times New Roman', Times, serif"
    };
    var SIZE_OFFSET = {
        kompak: '-0.5pt',
        normal: '0.4pt',
        nyaman: '1.2pt',
        besar: '2.0pt',
        ekstra: '2.8pt'
    };

    function getPxPerMm() {
        var ruler = document.createElement('div');
        ruler.style.cssText = 'position:absolute;left:-9999px;top:0;width:100mm;height:100mm;visibility:hidden;pointer-events:none;';
        document.body.appendChild(ruler);
        var px = ruler.getBoundingClientRect().height / 100;
        document.body.removeChild(ruler);
        return (px && px > 1) ? px : (96 / 25.4);
    }

    function setDensity(sheet, level) {
        sheet.classList.remove('er-density-0', 'er-density-1', 'er-density-2');
        sheet.classList.add('er-density-' + level);
    }

    function fitSheetSinglePage(sheet, maxPx, preferredLevels) {
        for (var i = 0; i < preferredLevels.length; i++) {
            var lv = preferredLevels[i];
            setDensity(sheet, lv);
            if (sheet.scrollHeight <= maxPx) {
                return { fits: true, level: lv };
            }
        }
        return { fits: false, level: preferredLevels[preferredLevels.length - 1] };
    }

    function adjustAllPrintLayouts() {
        if (!packs.length) return;
        var pxPerMm = getPxPerMm();
        var fontLocked = wrap ? wrap.classList.contains('er-lock-font') : false;
        document.body.classList.add('er-is-measuring');

        packs.forEach(function (pack) {
            var p1 = pack.querySelector('.er-sheet-p1');
            var p2 = pack.querySelector('.er-sheet-p2');
            var ekskul = pack.querySelector('.er-ekskul-sec');
            var ekskulAnchor = pack.querySelector('.er-ekskul-anchor');
            var p2Slot = pack.querySelector('.er-p2-slot-ekskul');
            var statusBar = pack.querySelector('.er-layout-status');
            var msgEl = pack.querySelector('.er-layout-msg');
            if (!p1 || !p2) return;

            var paperMm = parseFloat(pack.getAttribute('data-paper-mm') || '297');
            var safePx = (paperMm - 5) * pxPerMm;

            /* Reset DOM & classes before re-measuring */
            pack.classList.remove('er-flow-continuous');
            p1.classList.remove('er-fit-onepage');
            p2.classList.remove('er-fit-onepage');
            if (statusBar) statusBar.classList.remove('is-flow');
            if (ekskul && ekskulAnchor && ekskul.parentNode !== ekskulAnchor.parentNode) {
                ekskulAnchor.parentNode.insertBefore(ekskul, ekskulAnchor);
            }
            var p2FootNum = p2.querySelector('.er-foot-pnum');
            if (p2FootNum) p2FootNum.textContent = p2FootNum.getAttribute('data-default-label') || 'Halaman : 2';

            /* 1. Coba skema standar (Hal. 1: Nilai+Kokurikuler+Ekskul, Hal. 2: Absen+Catatan+TTD) */
            var r1 = fitSheetSinglePage(p1, safePx, [0, 1, 2]);
            var r2 = fitSheetSinglePage(p2, safePx, [0, 1, 2]);

            if (r1.fits && r2.fits) {
                p1.classList.add('er-fit-onepage');
                p2.classList.add('er-fit-onepage');
                var maxLv = Math.max(r1.level, r2.level);
                if (msgEl) {
                    if (maxLv === 0) {
                        msgEl.textContent = '2 lembar pas (Tata letak nyaman standar)';
                    } else if (fontLocked) {
                        msgEl.textContent = '2 lembar pas (Jarak dirapikan, ukuran huruf tetap)';
                    } else {
                        msgEl.textContent = maxLv === 1
                            ? '2 lembar pas (Dipadatkan ringan & rapi)'
                            : '2 lembar pas (Dipadatkan ekstra agar muat 2 halaman)';
                    }
                }
                return;
            }

            /* 2. Jika Hal. 1 meluber hanya karena Ekskul ikut turun, seimbangkan Ekskul ke atas Hal. 2 */
            if (!r1.fits && ekskul && p2Slot) {
                p2Slot.appendChild(ekskul);
                var r1Reb = fitSheetSinglePage(p1, safePx, [0, 1, 2]);
                var r2Reb = fitSheetSinglePage(p2, safePx, [0, 1, 2]);
                if (r1Reb.fits && r2Reb.fits) {
                    p1.classList.add('er-fit-onepage');
                    p2.classList.add('er-fit-onepage');
                    if (msgEl) {
                        msgEl.textContent = fontLocked
                            ? '2 lembar pas (Ekskul ke Hal. 2, ukuran huruf tetap)'
                            : '2 lembar pas (Ekskul diseimbangkan ke Hal. 2 agar tidak ada celah kosong)';
                    }
                    return;
                }
                if (ekskulAnchor) {
                    ekskulAnchor.parentNode.insertBefore(ekskul, ekskulAnchor);
                }
            }

            /* 3. Teks sangat panjang atau huruf besar terkunci: alirkan kontinu tanpa jeda kosong */
            setDensity(p1, 1);
            setDensity(p2, 1);
            pack.classList.add('er-flow-continuous');
            if (statusBar) statusBar.classList.add('is-flow');
            if (p2FootNum) p2FootNum.textContent = 'Akhir Rapor Semester';
            if (msgEl) {
                msgEl.textContent = fontLocked
                    ? 'Mode alir estetik (ukuran huruf terjaga besar, mengalir rapi tanpa celah kosong)'
                    : 'Mode alir estetik (teks sangat panjang, mengalir rapi tanpa celah kosong)';
            }
        });

        document.body.classList.remove('er-is-measuring');
    }

    function syncPrintLinks(fontKey, sizeKey, locked) {
        if (!wrap) return;
        var links = wrap.querySelectorAll('a[href*="?"]');
        links.forEach(function (a) {
            var href = a.getAttribute('href') || '';
            if (href.indexOf('mode=') === -1 && href.indexOf('auto_print=') === -1) return;
            try {
                var u = new URL(href, window.location.href);
                u.searchParams.set('jenis_huruf', fontKey);
                u.searchParams.set('ukuran_huruf', sizeKey);
                u.searchParams.set('kunci_huruf', locked ? '1' : '0');
                a.setAttribute('href', u.pathname + u.search);
            } catch (_e) {}
        });
    }

    function applyTypography(persist) {
        if (!wrap || !fontSelect || !sizeSelect) return;
        var fKey = FONT_CSS[fontSelect.value] ? fontSelect.value : 'tahoma';
        var sKey = SIZE_OFFSET[sizeSelect.value] ? sizeSelect.value : 'normal';
        var locked = !!(lockCheck && lockCheck.checked);

        wrap.style.setProperty('--er-isi-font', FONT_CSS[fKey]);
        wrap.style.setProperty('--er-fs-offset', SIZE_OFFSET[sKey]);
        wrap.classList.toggle('er-lock-font', locked);

        if (minusBtn) minusBtn.disabled = (SIZE_ORDER.indexOf(sKey) <= 0);
        if (plusBtn) plusBtn.disabled = (SIZE_ORDER.indexOf(sKey) >= SIZE_ORDER.length - 1);

        syncPrintLinks(fKey, sKey, locked);

        if (persist) {
            try {
                localStorage.setItem(STORAGE_KEY, JSON.stringify({
                    font: fKey,
                    size: sKey,
                    lock: locked
                }));
            } catch (_e) {}
        }

        adjustAllPrintLayouts();
    }

    function restoreSavedTypography() {
        if (!wrap) return;
        if (!fontSelect || !sizeSelect) {
            if (wrap.getAttribute('data-explicit-font') !== '1') {
                try {
                    var rawCover = localStorage.getItem(STORAGE_KEY);
                    if (rawCover) {
                        var savedCover = JSON.parse(rawCover);
                        if (savedCover && FONT_CSS[savedCover.font] && SIZE_OFFSET[savedCover.size]) {
                            syncPrintLinks(savedCover.font, savedCover.size, !!savedCover.lock);
                        }
                    }
                } catch (_e) {}
            }
            return;
        }
        if (wrap.getAttribute('data-explicit-font') === '1') {
            applyTypography(true);
            return;
        }
        try {
            var raw = localStorage.getItem(STORAGE_KEY);
            if (raw) {
                var saved = JSON.parse(raw);
                if (saved && FONT_CSS[saved.font]) fontSelect.value = saved.font;
                if (saved && SIZE_OFFSET[saved.size]) sizeSelect.value = saved.size;
                if (saved && typeof saved.lock === 'boolean' && lockCheck) lockCheck.checked = saved.lock;
            }
        } catch (_e) {}
        applyTypography(false);
    }

    if (fontSelect) fontSelect.addEventListener('change', function () { applyTypography(true); });
    if (sizeSelect) sizeSelect.addEventListener('change', function () { applyTypography(true); });
    if (lockCheck) lockCheck.addEventListener('change', function () { applyTypography(true); });
    if (minusBtn && sizeSelect) {
        minusBtn.addEventListener('click', function () {
            var idx = SIZE_ORDER.indexOf(sizeSelect.value);
            if (idx > 0) {
                sizeSelect.value = SIZE_ORDER[idx - 1];
                applyTypography(true);
            }
        });
    }
    if (plusBtn && sizeSelect) {
        plusBtn.addEventListener('click', function () {
            var idx = SIZE_ORDER.indexOf(sizeSelect.value);
            if (idx >= 0 && idx < SIZE_ORDER.length - 1) {
                sizeSelect.value = SIZE_ORDER[idx + 1];
                applyTypography(true);
            }
        });
    }
    if (resetBtn && fontSelect && sizeSelect) {
        resetBtn.addEventListener('click', function () {
            fontSelect.value = 'tahoma';
            sizeSelect.value = 'normal';
            if (lockCheck) lockCheck.checked = false;
            try { localStorage.removeItem(STORAGE_KEY); } catch (_e) {}
            applyTypography(false);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', restoreSavedTypography);
    } else {
        restoreSavedTypography();
    }
    window.addEventListener('load', adjustAllPrintLayouts);
    window.addEventListener('beforeprint', adjustAllPrintLayouts);
})();
</script>
<?php if (($_GET['auto_print'] ?? '') === '1' && $siswa_list): ?>
<script>
window.addEventListener('load', function () {
    setTimeout(function () { window.print(); }, 300);
});
</script>
<?php endif; ?>
</body>
</html>
