<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/tahun_ajaran.php';
require_once __DIR__ . '/../../includes/ui_helper.php';
require_once __DIR__ . '/../surat/_helper.php';

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_sekolah' => 'SDN CIBURAYUT 01', 'nama_aplikasi' => 'SICIBU'];
surat_ensure_schema($koneksi);
$kop = surat_get_kop($koneksi, $school_id, $school_ctx);

$menu_aktif = 'rekap_siswa_cetak';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Cetak Data & Rekap Peserta Didik (Kelas 1–6)';

$h = static fn($v): string => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$schWhere = static function (string $alias) use ($school_id): string {
    $col = $alias !== '' ? ($alias . '.school_id') : 'school_id';
    return $school_id <= 1 ? "($col = 1 OR $col IS NULL OR $col = 0)" : "$col = " . (int)$school_id;
};

/* Tahun ajaran untuk keterangan periode pada dokumen */
$tahun_list = function_exists('ta_daftar') ? ta_daftar($koneksi) : [];
$id_tahun = (int)($_GET['id_tahun_ajaran'] ?? 0);
if ($id_tahun <= 0) {
    $ta_now = function_exists('ta_aktif') ? ta_aktif($koneksi) : null;
    $id_tahun = (int)($ta_now['id_tahun_ajaran'] ?? 0);
}
if ($id_tahun <= 0 && $tahun_list) {
    $id_tahun = (int)$tahun_list[0]['id_tahun_ajaran'];
}
$periode = null;
foreach ($tahun_list as $t) {
    if ((int)$t['id_tahun_ajaran'] === $id_tahun) {
        $periode = $t;
        break;
    }
}
$ta_label = trim((string)($periode['tahun_ajaran'] ?? date('Y') . '/' . ((int)date('Y') + 1)));
$sem_label = trim((string)($periode['semester'] ?? ''));

$jenis_cetak = (string)($_GET['jenis'] ?? 'lengkap');
if (!in_array($jenis_cetak, ['lengkap', 'daftar', 'rekap'], true)) {
    $jenis_cetak = 'lengkap';
}
$rekap_mode = ($_GET['rekap_mode'] ?? 'tingkat') === 'rombel' ? 'rombel' : 'tingkat';
$filter_kelas = trim((string)($_GET['kelas'] ?? 'all')); // 'all' | 't:1'..'t:6' | 'k:<id_kelas>'
$kertas = ($_GET['kertas'] ?? 'A4') === 'F4' ? 'F4' : 'A4';
$orientasi = ($_GET['orientasi'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';
$margin_presets = [
    'normal' => ['label' => 'Normal (12 / 14 mm)',    'mt' => 12.0, 'mr' => 14.0, 'mb' => 12.0, 'ml' => 14.0],
    'rapat'  => ['label' => 'Rapat (8 / 10 mm)',      'mt' => 8.0,  'mr' => 10.0, 'mb' => 8.0,  'ml' => 10.0],
    'sedang' => ['label' => 'Sedang (15 mm)',         'mt' => 15.0, 'mr' => 15.0, 'mb' => 15.0, 'ml' => 15.0],
    'lebar'  => ['label' => 'Lebar / Jilid (20 mm)',  'mt' => 18.0, 'mr' => 15.0, 'mb' => 15.0, 'ml' => 20.0],
];
$margin_mode = trim((string)($_GET['margin'] ?? 'normal'));
if ($margin_mode !== 'custom' && !isset($margin_presets[$margin_mode])) {
    $margin_mode = 'normal';
}
$clampMargin = static function ($raw, float $fallback): float {
    if ($raw === null || $raw === '' || !is_numeric($raw)) return $fallback;
    $v = round((float)$raw, 1);
    if ($v < 5.0) return 5.0;
    if ($v > 40.0) return 40.0;
    return $v;
};
$fmtMm = static function (float $v): string {
    $s = rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
    return ($s === '' ? '0' : $s);
};
if ($margin_mode === 'custom') {
    $m_top    = $clampMargin($_GET['mt'] ?? null, 12.0);
    $m_right  = $clampMargin($_GET['mr'] ?? null, 14.0);
    $m_bottom = $clampMargin($_GET['mb'] ?? null, 12.0);
    $m_left   = $clampMargin($_GET['ml'] ?? null, 14.0);
} else {
    $mp       = $margin_presets[$margin_mode];
    $m_top    = (float)$mp['mt'];
    $m_right  = (float)$mp['mr'];
    $m_bottom = (float)$mp['mb'];
    $m_left   = (float)$mp['ml'];
}
$marginCss = $fmtMm($m_top) . 'mm ' . $fmtMm($m_right) . 'mm ' . $fmtMm($m_bottom) . 'mm ' . $fmtMm($m_left) . 'mm';
$tgl_cetak = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_cetak)) {
    $tgl_cetak = date('Y-m-d');
}
$tgl_cetak_indo = surat_tgl_indo($tgl_cetak);

/* Daftar kelas aktif 1-6 */
$kelas_list = [];
$kelas_by_id = [];
try {
    $sch_k = $schWhere('k');
    $qk = @mysqli_query(
        $koneksi,
        "SELECT k.id_kelas, k.nama_kelas, k.tingkat
         FROM kelas k
         WHERE k.status = 'Aktif' AND $sch_k AND k.tingkat BETWEEN 1 AND 6
         ORDER BY k.tingkat ASC, k.nama_kelas ASC"
    );
    if ($qk) {
        while ($rk = mysqli_fetch_assoc($qk)) {
            $kid = (int)$rk['id_kelas'];
            $rk['label'] = function_exists('sicibu_format_kelas') ? sicibu_format_kelas((string)$rk['nama_kelas']) : (string)$rk['nama_kelas'];
            $kelas_list[] = $rk;
            $kelas_by_id[$kid] = $rk;
        }
    }
} catch (Throwable $e) {
    error_log('[laporan/cetak_rekap_siswa kelas] ' . $e->getMessage());
}

/* Tentukan filter tingkat / id_kelas yang dipilih */
$filter_tingkat = 0;
$filter_id_kelas = 0;
$filter_label = 'Kelas 1 s.d. Kelas 6';
if (preg_match('/^t:([1-6])$/', $filter_kelas, $m)) {
    $filter_tingkat = (int)$m[1];
    $filter_label = 'Kelas ' . $filter_tingkat;
} elseif (preg_match('/^k:(\d+)$/', $filter_kelas, $m)) {
    $cid = (int)$m[1];
    if (isset($kelas_by_id[$cid])) {
        $filter_id_kelas = $cid;
        $filter_label = $kelas_by_id[$cid]['label'];
    } else {
        $filter_kelas = 'all';
    }
} else {
    $filter_kelas = 'all';
}

/* Query rincian siswa aktif kelas 1 s.d. 6 */
$rombel_stats = [];
foreach ($kelas_list as $kl) {
    $kid = (int)$kl['id_kelas'];
    $rombel_stats[$kid] = [
        'id_kelas' => $kid,
        'tingkat'  => (int)$kl['tingkat'],
        'label'    => $kl['label'],
        'l'        => 0,
        'p'        => 0,
        'total'    => 0,
        'siswa'    => [],
    ];
}
$tingkat_agg = [];
for ($tk = 1; $tk <= 6; $tk++) {
    $tingkat_agg[$tk] = [
        'tingkat' => $tk,
        'label'   => 'Kelas ' . $tk,
        'l'       => 0,
        'p'       => 0,
        'total'   => 0,
    ];
}

try {
    $sch_s = $schWhere('s');
    $sch_k = $schWhere('k');
    $qs = @mysqli_query(
        $koneksi,
        "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.jenis_kelamin, s.tempat_lahir, s.tanggal_lahir, s.alamat,
                k.id_kelas, k.nama_kelas, k.tingkat
         FROM siswa s
         INNER JOIN kelas k ON k.id_kelas = s.id_kelas AND k.status = 'Aktif' AND $sch_k AND k.tingkat BETWEEN 1 AND 6
         WHERE s.status_siswa = 'Aktif' AND $sch_s
         ORDER BY k.tingkat ASC, k.nama_kelas ASC, s.nama_siswa ASC"
    );
    if ($qs) {
        while ($r = mysqli_fetch_assoc($qs)) {
            $kid = (int)$r['id_kelas'];
            $tk = (int)$r['tingkat'];
            $jkRaw = strtoupper(trim((string)($r['jenis_kelamin'] ?? '')));
            $isL = in_array($jkRaw, ['L', 'LAKI-LAKI'], true);
            $isP = in_array($jkRaw, ['P', 'PEREMPUAN'], true);
            $r['jk_short'] = $isL ? 'L' : ($isP ? 'P' : '-');

            if (isset($rombel_stats[$kid])) {
                $rombel_stats[$kid]['siswa'][] = $r;
                if ($isL) $rombel_stats[$kid]['l']++;
                if ($isP) $rombel_stats[$kid]['p']++;
                $rombel_stats[$kid]['total']++;
            }
            if (isset($tingkat_agg[$tk])) {
                if ($isL) $tingkat_agg[$tk]['l']++;
                if ($isP) $tingkat_agg[$tk]['p']++;
                $tingkat_agg[$tk]['total']++;
            }
        }
    }
} catch (Throwable $e) {
    error_log('[laporan/cetak_rekap_siswa siswa] ' . $e->getMessage());
}

$unassigned_cnt = 0;
try {
    $sch_s0 = $schWhere('s');
    $sch_k0 = $schWhere('k');
    $qu = @mysqli_query(
        $koneksi,
        "SELECT COUNT(*) AS jml
         FROM siswa s
         LEFT JOIN kelas k ON k.id_kelas = s.id_kelas AND k.status = 'Aktif' AND $sch_k0 AND k.tingkat BETWEEN 1 AND 6
         WHERE s.status_siswa = 'Aktif' AND $sch_s0 AND k.id_kelas IS NULL"
    );
    if ($qu && ($ru = mysqli_fetch_assoc($qu))) {
        $unassigned_cnt = (int)$ru['jml'];
    }
} catch (Throwable $ignored) {}

/* Data rekap sesuai filter */
$rekap_rows = [];
if ($filter_id_kelas > 0 && isset($rombel_stats[$filter_id_kelas])) {
    $rekap_rows[] = $rombel_stats[$filter_id_kelas];
} elseif ($filter_tingkat > 0) {
    if ($rekap_mode === 'rombel') {
        foreach ($rombel_stats as $rb) {
            if ($rb['tingkat'] === $filter_tingkat) $rekap_rows[] = $rb;
        }
    } else {
        $rekap_rows[] = $tingkat_agg[$filter_tingkat];
    }
} else {
    $rekap_rows = ($rekap_mode === 'rombel' && $rombel_stats) ? array_values($rombel_stats) : array_values($tingkat_agg);
}
$sum_l = 0;
$sum_p = 0;
$sum_all = 0;
foreach ($rekap_rows as $dr) {
    $sum_l += (int)$dr['l'];
    $sum_p += (int)$dr['p'];
    $sum_all += (int)$dr['total'];
}

/* Data kelompok daftar siswa sesuai filter */
$daftar_groups = [];
foreach ($rombel_stats as $rb) {
    if ($filter_id_kelas > 0 && $rb['id_kelas'] !== $filter_id_kelas) continue;
    if ($filter_tingkat > 0 && $rb['tingkat'] !== $filter_tingkat) continue;
    $daftar_groups[] = $rb;
}

$formatTtl = static function (array $s): string {
    $tmp = trim((string)($s['tempat_lahir'] ?? ''));
    $rawTgl = trim((string)($s['tanggal_lahir'] ?? ''));
    $tgl = ($rawTgl !== '' && $rawTgl !== '0000-00-00') ? surat_tgl_indo($rawTgl) : '';
    if ($tmp !== '' && $tgl !== '') return $tmp . ', ' . $tgl;
    if ($tmp !== '') return $tmp;
    if ($tgl !== '') return $tgl;
    return '-';
};

$logo_kiri_url  = (!empty($kop['logo_kiri']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kiri'], '/'))) ? ('/absensi_sd/' . ltrim($kop['logo_kiri'], '/')) : '';
$logo_kanan_url = (!empty($kop['logo_kanan']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kanan'], '/'))) ? ('/absensi_sd/' . ltrim($kop['logo_kanan'], '/')) : '';
$kepsek_nama = function_exists('sicibu_format_nama_gelar')
    ? sicibu_format_nama_gelar((string)($kop['kepala_sekolah'] ?? ''))
    : trim((string)($kop['kepala_sekolah'] ?? ''));

if ($kertas === 'F4') {
    $paperWidth = $orientasi === 'landscape' ? '330mm' : '215mm';
    $paperMinHeight = $orientasi === 'landscape' ? '215mm' : '330mm';
    $pageSizeCss = $orientasi === 'landscape' ? '330mm 215mm' : '215mm 330mm';
} else {
    $paperWidth = $orientasi === 'landscape' ? '297mm' : '210mm';
    $paperMinHeight = $orientasi === 'landscape' ? '210mm' : '297mm';
    $pageSizeCss = 'A4 ' . $orientasi;
}

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<style>
.rk-wrap { max-width: 1280px; margin: 0 auto; }
.rk-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.rk-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
.rk-head p { margin: 0; font-size: 13.5px; opacity: 0.85; }
.rk-panel { padding: 18px 20px; margin-bottom: 16px; }
.rk-filters { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px 12px; align-items: end; }
.rk-custom-margins { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px 12px; margin-top: 10px; padding-top: 10px; border-top: 1px dashed rgba(148,163,184,0.35); align-items: end; }
.rk-print-hint { margin-top: 10px; font-size: 12px; opacity: 0.8; }
.rk-field label { display: block; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.35px; margin-bottom: 5px; }
.rk-fc { width: 100%; height: 40px; padding: 0 10px; font-size: 12.5px; box-sizing: border-box; }
.rk-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 40px; padding: 0 16px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; white-space: nowrap; }
.rk-btn-print { background: linear-gradient(135deg, #10b981, #059669); }
.rk-btn-muted { background: rgba(148,163,184,0.22); color: inherit; }
.rk-alert { padding: 11px 15px; border-radius: 14px; margin-bottom: 14px; font-size: 13px; border-left: 4px solid #f59e0b; }

.rk-paper-outer { overflow-x: auto; padding: 6px 0 24px; }
.rk-paper {
  background: #ffffff !important;
  color: #000000 !important;
  font-family: 'Times New Roman', Times, serif !important;
  width: <?= $paperWidth; ?>;
  min-height: <?= $paperMinHeight; ?>;
  margin: 0 auto;
  padding: <?= $marginCss; ?>;
  box-sizing: border-box;
  border-radius: 6px;
  box-shadow: 0 18px 46px rgba(15, 23, 42, 0.16);
  font-size: 10pt;
  line-height: 1.38;
}

.rk-kop { display: grid; grid-template-columns: 20mm 1fr 20mm; align-items: center; gap: 8px; padding-bottom: 7px; border-bottom: 3px solid #000; position: relative; margin-bottom: 14px; }
.rk-kop::after { content: ""; position: absolute; left: 0; right: 0; bottom: -5px; border-bottom: 1px solid #000; }
.rk-kop-logo { width: 19mm; height: 19mm; display: flex; align-items: center; justify-content: center; }
.rk-kop-logo img { max-width: 19mm; max-height: 19mm; object-fit: contain; }
.rk-kop-text { text-align: center; color: #000; }
.rk-kop-1 { font-size: 11.5pt; font-weight: 700; letter-spacing: 0.3px; }
.rk-kop-2 { font-size: 12pt; font-weight: 700; letter-spacing: 0.3px; }
.rk-kop-3 { font-size: 14.5pt; font-weight: 800; letter-spacing: 0.5px; margin: 1px 0; }
.rk-kop-4 { font-size: 9pt; line-height: 1.28; }
.rk-kop-5 { font-size: 8.8pt; font-style: italic; }

.rk-title-blk { text-align: center; margin: 12px 0 14px; color: #000; }
.rk-title-blk h2 { margin: 0; font-size: 12.5pt; font-weight: 700; text-decoration: underline; text-underline-offset: 3px; text-transform: uppercase; letter-spacing: 0.35px; }
.rk-title-blk p { margin: 3px 0 0; font-size: 10pt; font-weight: 700; }

.rk-sec-title { font-size: 10.5pt; font-weight: 700; margin: 12px 0 5px; color: #000; break-after: avoid; page-break-after: avoid; }
.rk-tbl { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 9.5pt; color: #000; }
.rk-tbl th, .rk-tbl td { border: 1px solid #000; padding: 4.5px 6px; color: #000; vertical-align: top; }
.rk-tbl thead th { background: #eef1f5; font-weight: 700; text-align: center; vertical-align: middle; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.rk-tbl tr { break-inside: avoid; page-break-inside: avoid; }
.rk-tbl td.no { width: 30px; text-align: center; }
.rk-tbl td.num { width: 90px; text-align: center; }
.rk-tbl td.tot-col { font-weight: 700; }
.rk-tbl tfoot td { background: #f8fafc; font-weight: 700; -webkit-print-color-adjust: exact; print-color-adjust: exact; }

html body .rk-paper table.rk-tbl { background: transparent !important; color: #000000 !important; }
html body .rk-paper table.rk-tbl thead th { background: #eef1f5 !important; color: #000000 !important; border: 1px solid #000 !important; }
html body .rk-paper table.rk-tbl td { background: #ffffff !important; color: #000000 !important; border: 1px solid #000 !important; }
html body .rk-paper table.rk-tbl tfoot td { background: #f8fafc !important; color: #000000 !important; border: 1px solid #000 !important; }
html body .rk-paper table.rk-tbl thead tr.rk-grp-th-row th {
  background: transparent !important;
  color: #000000 !important;
  border-width: 0 0 1px 0 !important;
  border-style: none none solid none !important;
  border-color: transparent transparent #000 transparent !important;
  padding: 5px 0 4px !important;
  text-align: left !important;
}

.rk-daftar-tbl { font-size: 8.8pt; }
.rk-daftar-tbl th, .rk-daftar-tbl td { padding: 3.8px 5px; }
.rk-daftar-tbl td.nis { width: 72px; text-align: center; }
.rk-daftar-tbl td.nisn { width: 82px; text-align: center; }
.rk-daftar-tbl td.lp { width: 28px; text-align: center; }
.rk-daftar-tbl td.ttl { width: 138px; }
.rk-grp-block { margin-bottom: 10px; }
.rk-grp-head { font-size: 10pt; font-weight: 700; color: #000; text-align: left; }
.rk-grp-head::after { content: ""; display: table; clear: both; }
.rk-grp-sub { float: right; font-size: 9pt; font-weight: 400; }

.rk-sign-wrap { margin-top: 22px; display: flex; justify-content: flex-end; break-inside: avoid; page-break-inside: avoid; }
.rk-sign-box { width: 72mm; text-align: left; font-size: 10.5pt; color: #000; line-height: 1.38; }
.rk-sign-space { height: 20mm; }

@media screen and (max-width: 1120px) {
  .rk-filters, .rk-custom-margins { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media screen and (max-width: 720px) {
  .rk-filters, .rk-custom-margins { grid-template-columns: 1fr; }
  .rk-paper { width: 100%; min-height: auto; padding: 14px; }
}

@media print {
  @page { size: <?= $pageSizeCss; ?>; margin: <?= $marginCss; ?>; }
  html, body {
    margin: 0 !important;
    padding: 0 !important;
    background: #fff !important;
    color: #000 !important;
    overflow: visible !important;
    max-width: none !important;
    min-height: 0 !important;
    height: auto !important;
  }
  .playful-orbs, .sidebar, .sidebar-overlay, .mobile-menu-toggle, .page-nav-bar, .top-right-tools, .global-ta, .app-notif, .app-toast-wrap, .no-print { display: none !important; }
  html body .main-content, main.main-content {
    position: static !important;
    margin: 0 !important;
    padding: 0 !important;
    background: #fff !important;
    width: auto !important;
    max-width: none !important;
    min-height: 0 !important;
    height: auto !important;
    overflow: visible !important;
  }
  .rk-wrap { max-width: none !important; margin: 0 !important; padding: 0 !important; }
  .rk-paper-outer { padding: 0 !important; overflow: visible !important; }
  .rk-paper {
    width: 100% !important;
    min-height: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
    border-radius: 0 !important;
    box-shadow: none !important;
  }
  .rk-tbl thead { display: table-header-group; break-inside: avoid; page-break-inside: avoid; break-after: avoid; page-break-after: avoid; }
  .rk-tbl tfoot { display: table-row-group; }
  .rk-tbl tbody tr { break-inside: avoid; page-break-inside: avoid; }
  .rk-tbl tbody tr:first-child { break-before: avoid; page-break-before: avoid; }
}
</style>

<main class="main-content">
<div class="rk-wrap">
    <div class="rk-head no-print">
        <div>
            <h1>📊 Cetak Data &amp; Rekap Peserta Didik (Kelas 1–6)</h1>
            <p>Cetak daftar peserta didik (Nama, NIS, NISN, Tempat &amp; Tanggal Lahir, Alamat) dan rekap jumlah L/P dengan KOP Sekolah &amp; TTD Kepala Sekolah.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="rk-btn rk-btn-print" onclick="window.print()">🖨️ Cetak Sekarang</button>
            <a href="pusat_cetak.php" class="rk-btn rk-btn-muted">← Pusat Cetak</a>
        </div>
    </div>

    <section class="rk-panel glass no-print">
        <form method="get">
            <div class="rk-filters">
                <div class="rk-field">
                    <label>Jenis Laporan</label>
                    <select class="rk-fc fc" name="jenis" onchange="this.form.submit()">
                        <option value="lengkap" <?= $jenis_cetak === 'lengkap' ? 'selected' : ''; ?>>Rekap Jumlah + Daftar Siswa</option>
                        <option value="daftar" <?= $jenis_cetak === 'daftar' ? 'selected' : ''; ?>>Daftar Peserta Didik Saja</option>
                        <option value="rekap" <?= $jenis_cetak === 'rekap' ? 'selected' : ''; ?>>Rekap Jumlah Saja (1–6)</option>
                    </select>
                </div>

                <div class="rk-field">
                    <label>Filter Kelas</label>
                    <select class="rk-fc fc" name="kelas" onchange="this.form.submit()">
                        <option value="all" <?= $filter_kelas === 'all' ? 'selected' : ''; ?>>Semua Kelas (Kelas 1–6)</option>
                        <?php for ($tk = 1; $tk <= 6; $tk++): ?>
                            <option value="t:<?= $tk; ?>" <?= $filter_kelas === 't:' . $tk ? 'selected' : ''; ?>>Semua Kelas <?= $tk; ?></option>
                        <?php endfor; ?>
                        <?php if ($kelas_list): ?>
                            <optgroup label="Per Rombel">
                                <?php foreach ($kelas_list as $kl): ?>
                                    <option value="k:<?= (int)$kl['id_kelas']; ?>" <?= $filter_kelas === 'k:' . (int)$kl['id_kelas'] ? 'selected' : ''; ?>><?= $h($kl['label']); ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="rk-field">
                    <label>Ringkasan Jumlah</label>
                    <select class="rk-fc fc" name="rekap_mode" onchange="this.form.submit()">
                        <option value="tingkat" <?= $rekap_mode === 'tingkat' ? 'selected' : ''; ?>>Per Tingkat (Kelas 1–6)</option>
                        <option value="rombel" <?= $rekap_mode === 'rombel' ? 'selected' : ''; ?>>Per Rombel</option>
                    </select>
                </div>

                <div class="rk-field">
                    <label>Tahun Pelajaran</label>
                    <select class="rk-fc fc" name="id_tahun_ajaran" onchange="this.form.submit()">
                        <?php foreach ($tahun_list as $t): ?>
                            <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                                <?= $h($t['tahun_ajaran']); ?><?= !empty($t['semester']) ? ' — ' . $h($t['semester']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if (!$tahun_list): ?>
                            <option value="0"><?= $h($ta_label); ?></option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="rk-field">
                    <label>Tanggal TTD</label>
                    <input type="date" class="rk-fc fc" name="tanggal" value="<?= $h($tgl_cetak); ?>">
                </div>

                <div class="rk-field">
                    <label>Kertas &amp; Posisi</label>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px">
                        <select class="rk-fc fc" name="kertas" onchange="this.form.submit()">
                            <option value="A4" <?= $kertas === 'A4' ? 'selected' : ''; ?>>A4</option>
                            <option value="F4" <?= $kertas === 'F4' ? 'selected' : ''; ?>>F4</option>
                        </select>
                        <select class="rk-fc fc" name="orientasi" onchange="this.form.submit()">
                            <option value="portrait" <?= $orientasi === 'portrait' ? 'selected' : ''; ?>>Tegak</option>
                            <option value="landscape" <?= $orientasi === 'landscape' ? 'selected' : ''; ?>>Mendatar</option>
                        </select>
                    </div>
                </div>

                <div class="rk-field">
                    <label>Margin Cetak</label>
                    <select class="rk-fc fc" name="margin" id="rkMarginSel" onchange="rkOnMarginChange(this)">
                        <?php foreach ($margin_presets as $mk => $mv): ?>
                            <option value="<?= $h($mk); ?>" <?= $margin_mode === $mk ? 'selected' : ''; ?>><?= $h($mv['label']); ?></option>
                        <?php endforeach; ?>
                        <option value="custom" <?= $margin_mode === 'custom' ? 'selected' : ''; ?>>Kustom (atur mm)</option>
                    </select>
                </div>

                <div class="rk-field">
                    <label style="visibility:hidden">Terapkan</label>
                    <button type="submit" class="rk-btn" style="width:100%">🔄 Terapkan</button>
                </div>
            </div>

            <div class="rk-custom-margins" id="rkCustomMargins" style="display:<?= $margin_mode === 'custom' ? 'grid' : 'none'; ?>">
                <div class="rk-field">
                    <label>Margin Atas (mm)</label>
                    <input type="number" step="1" min="5" max="40" class="rk-fc fc" name="mt" value="<?= $h($fmtMm($m_top)); ?>">
                </div>
                <div class="rk-field">
                    <label>Margin Kanan (mm)</label>
                    <input type="number" step="1" min="5" max="40" class="rk-fc fc" name="mr" value="<?= $h($fmtMm($m_right)); ?>">
                </div>
                <div class="rk-field">
                    <label>Margin Bawah (mm)</label>
                    <input type="number" step="1" min="5" max="40" class="rk-fc fc" name="mb" value="<?= $h($fmtMm($m_bottom)); ?>">
                </div>
                <div class="rk-field">
                    <label>Margin Kiri (mm)</label>
                    <input type="number" step="1" min="5" max="40" class="rk-fc fc" name="ml" value="<?= $h($fmtMm($m_left)); ?>">
                </div>
            </div>

            <div class="rk-print-hint">
                💡 Margin aktif: Atas <strong><?= $h($fmtMm($m_top)); ?> mm</strong> · Kanan <strong><?= $h($fmtMm($m_right)); ?> mm</strong> · Bawah <strong><?= $h($fmtMm($m_bottom)); ?> mm</strong> · Kiri <strong><?= $h($fmtMm($m_left)); ?> mm</strong>. Pada jendela Print, biarkan <strong>Margins: Default</strong> (dan matikan <em>Headers and footers</em> bila tidak ingin tanggal/URL browser ikut tercetak).
            </div>
        </form>
        <script>
        function rkOnMarginChange(sel) {
            var box = document.getElementById('rkCustomMargins');
            if (sel.value === 'custom') {
                if (box) box.style.display = 'grid';
            } else {
                if (box) box.style.display = 'none';
                sel.form.submit();
            }
        }
        </script>
    </section>

    <?php if ($unassigned_cnt > 0): ?>
        <section class="rk-alert glass no-print">
            ℹ️ Terdapat <strong><?= $unassigned_cnt; ?></strong> siswa aktif yang belum ditempatkan di kelas aktif tingkat 1–6 (tidak masuk ke data di bawah). Periksa di menu <a href="../siswa/" style="font-weight:800">Data Siswa →</a>.
        </section>
    <?php endif; ?>

    <div class="rk-paper-outer">
        <article class="rk-paper">
            <!-- KOP SEKOLAH -->
            <header class="rk-kop">
                <div class="rk-kop-logo">
                    <?php if ($logo_kiri_url): ?>
                        <img src="<?= $h($logo_kiri_url); ?>" alt="Logo Kiri">
                    <?php endif; ?>
                </div>
                <div class="rk-kop-text">
                    <?php if (!empty($kop['kop_baris_1'])): ?><div class="rk-kop-1"><?= $h($kop['kop_baris_1']); ?></div><?php endif; ?>
                    <?php if (!empty($kop['kop_baris_2'])): ?><div class="rk-kop-2"><?= $h($kop['kop_baris_2']); ?></div><?php endif; ?>
                    <div class="rk-kop-3"><?= $h($kop['kop_baris_3']); ?></div>
                    <?php if (!empty($kop['kop_alamat'])): ?><div class="rk-kop-4"><?= $h($kop['kop_alamat']); ?></div><?php endif; ?>
                    <?php if (!empty($kop['kop_kontak'])): ?><div class="rk-kop-5"><?= $h($kop['kop_kontak']); ?></div><?php endif; ?>
                </div>
                <div class="rk-kop-logo">
                    <?php if ($logo_kanan_url): ?>
                        <img src="<?= $h($logo_kanan_url); ?>" alt="Logo Kanan">
                    <?php endif; ?>
                </div>
            </header>

            <!-- JUDUL -->
            <div class="rk-title-blk">
                <h2><?= $jenis_cetak === 'rekap' ? 'REKAPITULASI JUMLAH PESERTA DIDIK' : 'DAFTAR DATA PESERTA DIDIK'; ?></h2>
                <p><?= $h(strtoupper($filter_label)); ?> · TAHUN PELAJARAN <?= $h($ta_label); ?><?= $sem_label !== '' ? ' (' . $h(strtoupper($sem_label)) . ')' : ''; ?></p>
            </div>

            <?php if ($jenis_cetak === 'lengkap' || $jenis_cetak === 'rekap'): ?>
                <?php if ($jenis_cetak === 'lengkap'): ?>
                    <div class="rk-sec-title">A. Rekapitulasi Jumlah Peserta Didik</div>
                <?php endif; ?>
                <table class="rk-tbl">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Kelas</th>
                            <th>Laki-laki (L)</th>
                            <th>Perempuan (P)</th>
                            <th>Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rekap_rows as $idx => $row): ?>
                            <tr>
                                <td class="no"><?= $idx + 1; ?></td>
                                <td><?= $h($row['label']); ?></td>
                                <td class="num"><?= (int)$row['l']; ?></td>
                                <td class="num"><?= (int)$row['p']; ?></td>
                                <td class="num tot-col"><?= (int)$row['total']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$rekap_rows): ?>
                            <tr><td colspan="5" style="text-align:center">Belum ada kelas aktif untuk filter ini.</td></tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2" style="text-align:center">JUMLAH TOTAL</td>
                            <td class="num"><?= $sum_l; ?></td>
                            <td class="num"><?= $sum_p; ?></td>
                            <td class="num"><?= $sum_all; ?></td>
                        </tr>
                    </tfoot>
                </table>
            <?php endif; ?>

            <?php if ($jenis_cetak === 'lengkap' || $jenis_cetak === 'daftar'): ?>
                <?php if ($jenis_cetak === 'lengkap'): ?>
                    <div class="rk-sec-title">B. Daftar Peserta Didik</div>
                <?php endif; ?>
                <?php if (!$daftar_groups): ?>
                    <table class="rk-tbl rk-daftar-tbl">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Siswa</th>
                                <th>NIS</th>
                                <th>NISN</th>
                                <th>L/P</th>
                                <th>Tempat, Tanggal Lahir</th>
                                <th>Alamat</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr><td colspan="7" style="text-align:center">Belum ada data peserta didik aktif pada pilihan kelas ini.</td></tr>
                        </tbody>
                    </table>
                <?php else: foreach ($daftar_groups as $grp): ?>
                    <div class="rk-grp-block">
                        <table class="rk-tbl rk-daftar-tbl">
                            <thead>
                                <tr class="rk-grp-th-row">
                                    <th colspan="7">
                                        <div class="rk-grp-head">
                                            <span><?= $h($grp['label']); ?></span>
                                            <span class="rk-grp-sub">Jumlah: <strong><?= (int)$grp['total']; ?></strong> siswa (L: <?= (int)$grp['l']; ?> · P: <?= (int)$grp['p']; ?>)</span>
                                        </div>
                                    </th>
                                </tr>
                                <tr>
                                    <th>No</th>
                                    <th>Nama Siswa</th>
                                    <th>NIS</th>
                                    <th>NISN</th>
                                    <th>L/P</th>
                                    <th>Tempat, Tanggal Lahir</th>
                                    <th>Alamat</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$grp['siswa']): ?>
                                    <tr><td colspan="7" style="text-align:center">Belum ada siswa aktif pada kelas ini.</td></tr>
                                <?php else: foreach ($grp['siswa'] as $si => $sw): ?>
                                    <tr>
                                        <td class="no"><?= $si + 1; ?></td>
                                        <td><?= $h($sw['nama_siswa']); ?></td>
                                        <td class="nis"><?= $h(($sw['nis'] ?? '') !== '' ? $sw['nis'] : '-'); ?></td>
                                        <td class="nisn"><?= $h(($sw['nisn'] ?? '') !== '' ? $sw['nisn'] : '-'); ?></td>
                                        <td class="lp"><?= $h($sw['jk_short']); ?></td>
                                        <td class="ttl"><?= $h($formatTtl($sw)); ?></td>
                                        <td><?= $h(($sw['alamat'] ?? '') !== '' ? $sw['alamat'] : '-'); ?></td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endforeach; endif; ?>
            <?php endif; ?>

            <!-- TANDA TANGAN KEPALA SEKOLAH -->
            <div class="rk-sign-wrap">
                <div class="rk-sign-box">
                    <div><?= $h($kop['tempat_ttd'] ?: 'Cigombong'); ?>, <?= $h($tgl_cetak_indo); ?></div>
                    <div>Kepala <?= $h($kop['kop_baris_3']); ?>,</div>
                    <div class="rk-sign-space"></div>
                    <div><strong><u><?= $h($kepsek_nama ?: '________________________'); ?></u></strong></div>
                    <div>NIP. <?= $h($kop['nip_kepala'] ?: '-'); ?></div>
                </div>
            </div>
        </article>
    </div>
</div>
</main>
</body>
</html>
