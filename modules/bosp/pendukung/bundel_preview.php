<?php
declare(strict_types=1);

/**
 * Renderer Pratinjau & Sumber Lembar (.bosp-sheet) untuk Bundel 1-PDF:
 * - cover (Cover Ordner Bundel SPJ)
 * - daftar_isi (Daftar Isi Otomatis)
 * - teks_kustom (Halaman Teks Bebas ber-Kop + opsional TTD, sanitasi XSS)
 * - file_gambar (1, 2, atau 4 gambar scan nota per halaman)
 * - override_render (Pembungkus override_json aman untuk item yang sudah diedit cepat)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator');
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../_helper.php';
require_once __DIR__ . '/_pendukung_helper.php';

$school_id = function_exists('current_school_id') ? (int)current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01'];

bosp_ensure_schema($koneksi);
bosp_pendukung_ensure_schema($koneksi);

$kop = bosp_get_kop($koneksi, $school_id, $school_ctx);
$cfg = bosp_get_setting($koneksi, $school_id, $school_ctx, $kop);

$schWhere = bosp_school_where('', $school_id);
$kertas = in_array(($_GET['kertas'] ?? 'F4'), ['F4', 'A4'], true) ? (string)$_GET['kertas'] : 'F4';
$tahun = max(2020, min(2050, (int)($_GET['tahun'] ?? ($cfg['tahun_anggaran'] ?: date('Y')))));
$bulan = max(0, min(12, (int)($_GET['bulan'] ?? 0)));
$sumberRaw = trim((string)($_GET['sumber'] ?? 'Semua'));
$sumber = ($sumberRaw === '' || strcasecmp($sumberRaw, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($sumberRaw);

$idBundle = max(0, (int)($_GET['id_bundle'] ?? 0));
$idItem = max(0, (int)($_GET['id_item'] ?? 0));
$doc = trim((string)($_GET['doc'] ?? 'cover'));

$itemRow = null;
if ($idItem > 0) {
    $stI = mysqli_prepare($koneksi, "SELECT * FROM bosp_spj_bundle_items WHERE id_item=? AND $schWhere LIMIT 1");
    if ($stI) {
        mysqli_stmt_bind_param($stI, 'i', $idItem);
        mysqli_stmt_execute($stI);
        $ri = mysqli_stmt_get_result($stI);
        $itemRow = $ri ? mysqli_fetch_assoc($ri) : null;
        mysqli_stmt_close($stI);
    }
    if ($itemRow) {
        $idBundle = (int)$itemRow['id_bundle'];
        $doc = (string)$itemRow['tipe_item'];
    }
}

$bundleRow = null;
if ($idBundle > 0) {
    $stB = mysqli_prepare($koneksi, "SELECT * FROM bosp_spj_bundles WHERE id_bundle=? AND $schWhere LIMIT 1");
    if ($stB) {
        mysqli_stmt_bind_param($stB, 'i', $idBundle);
        mysqli_stmt_execute($stB);
        $rb = mysqli_stmt_get_result($stB);
        $bundleRow = $rb ? mysqli_fetch_assoc($rb) : null;
        mysqli_stmt_close($stB);
    }
    if ($bundleRow) {
        $kertas = in_array(($bundleRow['kertas'] ?? 'F4'), ['F4', 'A4'], true) ? (string)$bundleRow['kertas'] : $kertas;
        $tahun = (int)$bundleRow['tahun'];
        $bulan = (int)$bundleRow['bulan'];
        $sumber = (string)$bundleRow['sumber_dana'];
    }
}

$appRoot = dirname(__DIR__, 3);
$logoKiriUrl = (!empty($kop['logo_kiri']) && is_file($appRoot . '/' . ltrim((string)$kop['logo_kiri'], '/')))
    ? ('/absensi_sd/' . ltrim((string)$kop['logo_kiri'], '/')) : '';
$logoKananUrl = (!empty($kop['logo_kanan']) && is_file($appRoot . '/' . ltrim((string)$kop['logo_kanan'], '/')))
    ? ('/absensi_sd/' . ltrim((string)$kop['logo_kanan'], '/')) : '';

$tempatTtd = trim((string)($kop['tempat_ttd'] ?? 'Kab. Bogor')) ?: 'Kab. Bogor';
$kepsekNama = trim((string)($cfg['kepsek_nama'] ?: $kop['kepala_sekolah'] ?: 'Kepala Sekolah'));
$kepsekNip  = trim((string)($cfg['kepsek_nip'] ?: $kop['nip_kepala'] ?: '-'));
$bendNama   = trim((string)($cfg['bendahara_nama'] ?: 'Bendahara BOSP'));
$bendNip    = trim((string)($cfg['bendahara_nip'] ?: '-'));

$renderKop = static function () use ($kop, $logoKiriUrl, $logoKananUrl): string {
    $html = '<header class="bp-kop">';
    $html .= '<div class="bp-kop-logo">' . ($logoKiriUrl !== '' ? '<img src="' . bosp_h($logoKiriUrl) . '" alt="Logo Kiri">' : '') . '</div>';
    $html .= '<div class="bp-kop-text">';
    if (!empty($kop['kop_baris_1'])) $html .= '<div class="bp-k1">' . bosp_h($kop['kop_baris_1']) . '</div>';
    if (!empty($kop['kop_baris_2'])) $html .= '<div class="bp-k2">' . bosp_h($kop['kop_baris_2']) . '</div>';
    $html .= '<div class="bp-k3">' . bosp_h($kop['kop_baris_3'] ?? 'SDN CIBURAYUT 01') . '</div>';
    if (!empty($kop['kop_alamat'])) $html .= '<div class="bp-k4">' . bosp_h($kop['kop_alamat']) . '</div>';
    if (!empty($kop['kop_kontak'])) $html .= '<div class="bp-k5">' . bosp_h($kop['kop_kontak']) . '</div>';
    $html .= '</div>';
    $html .= '<div class="bp-kop-logo">' . ($logoKananUrl !== '' ? '<img src="' . bosp_h($logoKananUrl) . '" alt="Logo Kanan">' : '') . '</div>';
    $html .= '</header>';
    return $html;
};

$sheetW = $kertas === 'F4' ? '215mm' : '210mm';
$sheetH = $kertas === 'F4' ? '330mm' : '297mm';
$frameH = $kertas === 'F4' ? '302mm' : '270mm';
$pageCssSize = $kertas === 'F4' ? '215mm 330mm' : 'A4 portrait';

$ovData = ($itemRow && !empty($itemRow['override_json']))
    ? (json_decode((string)$itemRow['override_json'], true) ?: [])
    : [];
$hasOverrideHtml = !empty($ovData['html']) && $doc !== 'teks_kustom';
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Pratinjau Bundel SPJ — <?= bosp_h($kop['kop_baris_3'] ?? 'SICIBU'); ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#e2e8f0;color:#000;font-family:'Times New Roman',Times,serif;font-size:10.8pt;line-height:1.4}
.sheets-host{padding:12px;display:flex;flex-direction:column;gap:16px;align-items:center}
.bosp-sheet{
  width:<?= $sheetW; ?>;
  min-height:<?= $sheetH; ?>;
  background:#fff;padding:12mm 15mm;box-shadow:0 12px 34px rgba(15,23,42,.18);border-radius:4px;
  page-break-after:always;break-after:page;
}
.bosp-sheet:last-child{page-break-after:auto;break-after:auto}

.bp-kop{display:grid;grid-template-columns:19mm 1fr 19mm;align-items:center;gap:8px;padding-bottom:6px;border-bottom:3px solid #000;position:relative;margin-bottom:13px}
.bp-kop::after{content:"";position:absolute;left:0;right:0;bottom:-5px;border-bottom:1px solid #000}
.bp-kop-logo{width:18mm;height:18mm;display:flex;align-items:center;justify-content:center}
.bp-kop-logo img{max-width:18mm;max-height:18mm;object-fit:contain}
.bp-kop-text{text-align:center}
.bp-k1{font-size:11pt;font-weight:700}
.bp-k2{font-size:11.5pt;font-weight:700}
.bp-k3{font-size:14pt;font-weight:800;margin:1px 0}
.bp-k4{font-size:8.8pt;line-height:1.25}
.bp-k5{font-size:8.3pt;font-style:italic}

.bp-title{text-align:center;margin:10px 0 12px}
.bp-title h1{margin:0;font-size:13pt;font-weight:700;text-transform:uppercase;text-decoration:underline;text-underline-offset:3px}
.bp-title .sub{font-size:10.5pt;margin-top:3px;font-weight:700}
.bp-tbl{width:100%;border-collapse:collapse;margin:8px 0 12px;font-size:9.8pt}
.bp-tbl th,.bp-tbl td{border:1px solid #000;padding:5px 7px;vertical-align:top}
.bp-tbl th{background:#f1f5f9;font-weight:700;text-align:center;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.ctr{text-align:center}
.num{text-align:right;white-space:nowrap}
.bp-p{margin:0 0 8px;text-align:justify}
.bp-box{border:1px solid #000;padding:6px 9px;margin:7px 0;background:#f8fafc;-webkit-print-color-adjust:exact;print-color-adjust:exact;font-size:9.8pt}
.bp-bio{width:100%;border-collapse:collapse;margin:5px 0 9px;font-size:10.5pt}
.bp-bio td{padding:2px 4px;vertical-align:top}
.bp-bio td.lbl{width:48mm}
.bp-bio td.sep{width:5mm;text-align:center}
.bp-bio.indent{margin-left:10mm;width:calc(100% - 10mm)}
.bp-meta{width:100%;border-collapse:collapse;margin:4px 0 9px;font-size:10pt}
.bp-meta td{padding:2px 4px;vertical-align:top}
.bp-meta-hdr{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;margin:10px 0 12px;font-size:10.5pt}
.bp-meta-tbl{border-collapse:collapse}
.bp-meta-tbl td{padding:1px 4px 1px 0;vertical-align:top}
.bp-to-box{width:44%}
.bp-list{margin:4px 0 8px 18px;padding:0}
.bp-list li{margin-bottom:4px;text-align:justify}
.bp-materai{display:inline-block;border:1px dashed #475569;padding:3px 7px;font-size:8pt;color:#475569}
.si-p1-title{text-align:center;margin:10px 0 12px;font-size:12.5pt;font-weight:700;letter-spacing:.3px;text-transform:uppercase}
.si-mini-bio{width:100%;border-collapse:collapse;margin:4px 0 10px;font-size:10.8pt;line-height:1.35}
.si-mini-bio td{padding:1px 4px;vertical-align:top}
.si-lamp-hdr{font-size:11pt;font-weight:700;margin:0 0 8px;display:flex;justify-content:space-between;align-items:baseline}
.si-lamp-tbl{width:100%;border-collapse:collapse;margin:4px 0 12px;font-size:9.2pt}
.si-lamp-tbl th,.si-lamp-tbl td{border:1px solid #000;padding:4px 5px;vertical-align:middle}
.si-lamp-tbl th{background:#f8fafc;font-weight:700;text-align:center;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.si-lamp-tbl td.ket-cell{vertical-align:top;white-space:normal;word-break:break-word;line-height:1.3}
.bp-sign-2{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:20px;font-size:10.3pt;break-inside:avoid;page-break-inside:avoid}
.bp-sign-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-top:16px;font-size:9.5pt;break-inside:avoid;page-break-inside:avoid}
.bp-sign-gap{height:18mm;display:flex;align-items:center}
td.zz-cell{height:15mm;padding:3px 6px!important;vertical-align:middle!important}
.zz-wrap{display:flex;align-items:flex-end;height:100%;width:100%;font-size:8.8pt}
.zz-wrap.left{justify-content:flex-start}
.zz-wrap.right{justify-content:flex-end;padding-right:4px}
.photo-grid-2x2{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:8px 0 12px}
.photo-card{border:1px solid #000;padding:6px;display:flex;flex-direction:column;justify-content:space-between}
.photo-card img{width:100%;height:74mm;object-fit:contain;background:#f8fafc;display:block}
.photo-cap{font-size:9pt;margin-top:5px;padding-top:4px;border-top:1px dashed #64748b;text-align:center}
.struk-grid-2,.struk-grid-4,.ktp-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:8px 0 12px}
.struk-card-2,.struk-card-4,.ktp-card{border:1.5px dashed #334155;padding:7px}
.struk-card-2 img{width:100%;height:175mm;object-fit:contain;background:#f8fafc}
.struk-card-4 img{width:100%;height:75mm;object-fit:contain;background:#f8fafc}
.pem-3col{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:8px 0 12px}
.pem-stage{border:1px solid #000;padding:6px}
.pem-stage-hd{font-weight:700;text-align:center;font-size:9.5pt;background:#f1f5f9;padding:4px;border-bottom:1px solid #000;margin:-6px -6px 6px}
.pem-stage img{width:100%;height:56mm;object-fit:contain;background:#f8fafc}
.ktp-img-box{position:relative;overflow:hidden;background:#f8fafc;border:1px solid #cbd5e1}
.ktp-img-box img{width:100%;height:54mm;object-fit:contain;display:block}
.ktp-wm{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;pointer-events:none;transform:rotate(-20deg);font:800 10.5pt/1.15 system-ui,sans-serif;color:rgba(15,23,42,.24);text-align:center}
.bp-cover-frame{
  border:3px double #000;padding:18mm 14mm;min-height:<?= $frameH; ?>;
  display:flex;flex-direction:column;justify-content:space-between;text-align:center
}
.custom-body table{width:100%;border-collapse:collapse;margin:8px 0}
.custom-body th,.custom-body td{border:1px solid #000;padding:4px 6px}
.scan-grid-1{display:grid;grid-template-columns:1fr;gap:12px}
.scan-grid-2{display:grid;grid-template-columns:1fr;gap:14px}
.scan-grid-4{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.scan-box{border:1px solid #000;padding:6px;text-align:center;break-inside:avoid;page-break-inside:avoid}
.scan-grid-1 .scan-box img{width:100%;max-height:245mm;object-fit:contain;background:#f8fafc}
.scan-grid-2 .scan-box img{width:100%;max-height:115mm;object-fit:contain;background:#f8fafc}
.scan-grid-4 .scan-box img{width:100%;max-height:105mm;object-fit:contain;background:#f8fafc}
.scan-cap{font-size:9pt;margin-top:5px;border-top:1px dashed #64748b;padding-top:4px}
.no-print-bar{
  position:sticky;top:0;z-index:50;display:none;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;
  padding:10px 18px;background:#0f172a;color:#fff;font-family:system-ui,-apple-system,sans-serif;box-shadow:0 6px 20px rgba(2,6,23,.25);
}
.no-print-bar a,.no-print-bar button{
  display:inline-flex;align-items:center;gap:5px;padding:7px 13px;border-radius:999px;border:0;
  font:600 12.5px system-ui,sans-serif;cursor:pointer;text-decoration:none;color:#fff;background:#334155;
}
.no-print-bar button{background:linear-gradient(135deg,#10b981,#059669)}

@media print{
  @page{size:<?= $pageCssSize; ?>;margin:0}
  body{background:#fff}
  .no-print-bar{display:none!important}
  .sheets-host{padding:0;gap:0;display:block}
  .bosp-sheet{width:100%;min-height:0;margin:0;padding:11mm 14mm;box-shadow:none;border-radius:0}
}
</style>
</head>
<body>
<?php
  $backBundelQs = ['tab' => 'bundel', 'tahun' => $tahun, 'mode' => 'manual'];
  if ($bulan > 0) $backBundelQs['bulan'] = $bulan;
  if ($sumber !== 'Semua') $backBundelQs['sumber'] = $sumber;
  if ($idBundle > 0) $backBundelQs['id_bundle'] = $idBundle;
?>
<div class="no-print-bar" id="bpBundelPreviewBar">
  <div style="display:flex;align-items:center;gap:10px">
    <a href="/absensi_sd/modules/bosp/index.php?<?= bosp_h(http_build_query($backBundelQs)); ?>">← Kembali ke Bundel SPJ</a>
    <strong style="font-size:13.5px">Pratinjau Halaman Bundel (<?= bosp_h($kertas); ?>)</strong>
  </div>
  <button type="button" onclick="window.print()">🖨️ Cetak / Simpan PDF</button>
</div>
<main class="sheets-host">
<?php
/* ================= OVERRIDE HALAMAN (HASIL EDIT CEPAT TER-SANITASI) ================= */
if ($hasOverrideHtml):
    $cleanOvHtml = bosp_pendukung_sanitize_html((string)$ovData['html']);
    if (strpos($cleanOvHtml, 'bosp-sheet') !== false) {
        echo $cleanOvHtml;
    } else {
?>
  <article class="bosp-sheet">
    <div class="bp-editable-root custom-body">
      <?= $cleanOvHtml; ?>
    </div>
  </article>
<?php
    }
/* ================= 1. COVER BUNDEL SPJ ================= */
elseif ($doc === 'cover'):
    $judulBnd = $bundleRow ? (string)$bundleRow['judul'] : 'DOKUMEN PERTANGGUNGJAWABAN (SPJ) DANA BOSP';
    $perStr = ($bulan > 0 ? ('BULAN ' . strtoupper(bosp_bulan_nama($bulan)) . ' ') : '') . 'TAHUN ANGGARAN ' . $tahun;
    $sumJudul = $sumber !== 'Semua' ? strtoupper($sumber) : 'BANTUAN OPERASIONAL SATUAN PENDIDIKAN (BOSP)';
    $activeList = [];
    if ($idBundle > 0) {
        $qa = @mysqli_query($koneksi, "SELECT judul FROM bosp_spj_bundle_items WHERE id_bundle=$idBundle AND $schWhere AND aktif=1 AND tipe_item NOT IN ('cover','daftar_isi') ORDER BY urutan ASC LIMIT 12");
        if ($qa) while ($ra = mysqli_fetch_assoc($qa)) $activeList[] = (string)$ra['judul'];
    }
?>
  <article class="bosp-sheet">
    <div class="bp-cover-frame bp-editable-root">
      <div>
        <?php if ($logoKiriUrl !== ''): ?>
          <img src="<?= bosp_h($logoKiriUrl); ?>" alt="Logo" style="height:26mm;margin-bottom:8px">
        <?php endif; ?>
        <div style="font-size:13pt;font-weight:700;text-transform:uppercase"><?= bosp_h($kop['kop_baris_1'] ?? 'PEMERINTAH DAERAH'); ?></div>
        <div style="font-size:14pt;font-weight:700;text-transform:uppercase"><?= bosp_h($kop['kop_baris_2'] ?? 'DINAS PENDIDIKAN'); ?></div>
        <div style="font-size:18pt;font-weight:800;margin-top:4px;text-transform:uppercase"><?= bosp_h($kop['kop_baris_3'] ?? 'SDN CIBURAYUT 01'); ?></div>
        <div style="font-size:10pt;margin-top:3px">NPSN: <?= bosp_h($kop['npsn_nomor'] ?? '20201005'); ?> · <?= bosp_h($kop['kop_alamat'] ?? ''); ?></div>
      </div>

      <div style="padding:14mm 8mm;border-top:2px solid #000;border-bottom:2px solid #000">
        <div style="font-size:17pt;font-weight:800;letter-spacing:.6px;text-transform:uppercase">SURAT PERTANGGUNGJAWABAN (SPJ)</div>
        <div style="font-size:13.5pt;font-weight:700;margin-top:5px"><?= bosp_h($sumJudul); ?></div>
        <div style="font-size:13pt;font-weight:700;margin-top:4px"><?= bosp_h($perStr); ?></div>
        <?php if ($bundleRow && trim($judulBnd) !== ''): ?>
          <div style="font-size:11pt;margin-top:8px;font-style:italic">"<?= bosp_h($judulBnd); ?>"</div>
        <?php endif; ?>
        <?php if ($activeList): ?>
          <div style="text-align:left;margin:14px auto 0;max-width:140mm;font-size:9.8pt;line-height:1.45">
            <strong>Isi Berkas:</strong>
            <ol style="margin:4px 0 0 18px;padding:0">
              <?php foreach ($activeList as $al): ?>
                <li><?= bosp_h($al); ?></li>
              <?php endforeach; ?>
            </ol>
          </div>
        <?php endif; ?>
      </div>

      <div style="text-align:left">
        <table style="width:100%;font-size:10.5pt;border-collapse:collapse">
          <tr><td style="width:45mm">Kepala Sekolah</td><td style="width:5mm">:</td><td><strong><?= bosp_h($kepsekNama); ?></strong> (NIP. <?= bosp_h($kepsekNip); ?>)</td></tr>
          <tr><td>Bendahara BOSP</td><td>:</td><td><strong><?= bosp_h($bendNama); ?></strong> (NIP. <?= bosp_h($bendNip); ?>)</td></tr>
          <tr><td>Rekening Sekolah</td><td>:</td><td><?= bosp_h($cfg['nama_bank'] . ' ' . $cfg['cabang_bank']); ?> · <?= bosp_h($cfg['no_rekening_sekolah'] ?: '-'); ?></td></tr>
        </table>
      </div>
    </div>
  </article>

<?php
/* ================= 2. DAFTAR ISI OTOMATIS ================= */
elseif ($doc === 'daftar_isi'):
    $tocRows = [];
    if ($idBundle > 0) {
        $qtoc = @mysqli_query($koneksi, "SELECT * FROM bosp_spj_bundle_items WHERE id_bundle=$idBundle AND $schWhere AND aktif=1 ORDER BY urutan ASC, id_item ASC");
        if ($qtoc) while ($r = mysqli_fetch_assoc($qtoc)) $tocRows[] = $r;
    }
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-editable-root">
      <div class="bp-title">
        <h1>DAFTAR ISI BERKAS SPJ BOSP</h1>
        <div class="sub"><?= $bundleRow ? bosp_h($bundleRow['judul']) : ('Tahun Anggaran ' . $tahun); ?></div>
      </div>

      <table class="bp-tbl">
        <thead>
          <tr>
            <th style="width:34px">No</th>
            <th>Nama Dokumen / Bagian Lampiran</th>
            <th style="width:125px">Kategori</th>
            <th style="width:95px">Estimasi Hal.</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$tocRows): ?>
            <tr><td colspan="4" class="ctr" style="padding:18px">Daftar isi akan terisi otomatis setelah item ditambahkan ke bundel.</td></tr>
          <?php else:
              $runningPg = 1;
              $katLabelMap = [
                  'cover' => 'Pembuka', 'daftar_isi' => 'Pembuka',
                  'laporan_bku' => 'Keuangan', 'bku_only' => 'Keuangan', 'kas_k7c' => 'Keuangan', 'sptjm' => 'Keuangan', 'si' => 'Keuangan', 'paket_spj' => 'Keuangan',
                  'kartu_stok' => 'Stok BHP', 'buku_pemakaian' => 'Stok BHP', 'ba_opname' => 'Stock Opname', 'kib_aset' => 'Inventaris Aset',
                  'honor_nominatif' => 'Honor Ekskul', 'honor_hadir' => 'Honor Ekskul',
                  'lampiran_foto' => 'Foto Kegiatan', 'lampiran_struk' => 'Struk/Nota', 'rapat_paket' => 'Paket Rapat', 'pemeliharaan_paket' => 'Pemeliharaan', 'sppd_paket' => 'SPPD',
                  'teks_kustom' => 'Tambahan', 'file_pdf' => 'PDF Sisipan', 'file_gambar' => 'Scan Gambar',
              ];
              foreach ($tocRows as $idx => $tr):
                  $est = max(1, (int)($tr['page_count_est'] ?? 1));
                  $halLbl = $est > 1 ? ($runningPg . ' – ' . ($runningPg + $est - 1)) : (string)$runningPg;
                  $runningPg += $est;
                  $tp = (string)$tr['tipe_item'];
          ?>
            <tr>
              <td class="ctr"><?= $idx + 1; ?></td>
              <td><strong><?= bosp_h($tr['judul']); ?></strong></td>
              <td class="ctr"><?= bosp_h($katLabelMap[$tp] ?? 'Lampiran'); ?></td>
              <td class="ctr">Bag. <?= $idx + 1; ?> (est. <?= bosp_h($halLbl); ?>)</td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
      <p style="font-size:9.3pt;font-style:italic">Catatan: Nomor halaman aktual tercetak otomatis di pojok kanan bawah seluruh halaman dokumen gabungan.</p>

      <div class="bp-sign-2">
        <div>
          <div>Mengetahui,</div><div><strong>Kepala Sekolah</strong></div>
          <div class="bp-sign-gap"></div>
          <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div><div>NIP. <?= bosp_h($kepsekNip); ?></div>
        </div>
        <div style="padding-left:20mm">
          <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo(date('Y-m-d'))); ?></div><div><strong>Bendahara BOSP</strong></div>
          <div class="bp-sign-gap"></div>
          <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div><div>NIP. <?= bosp_h($bendNip); ?></div>
        </div>
      </div>
    </div>
  </article>

<?php
/* ================= 3. HALAMAN TEKS BEBAS BER-KOP ================= */
elseif ($doc === 'teks_kustom'):
    $jdlCustom = trim((string)($ovData['judul_halaman'] ?? ($itemRow['judul'] ?? 'SURAT KETERANGAN / CATATAN')));
    $jdlCustom = preg_replace('/^📝\s*/u', '', $jdlCustom) ?: $jdlCustom;
    $pakaiKop = !isset($ovData['pakai_kop']) || !empty($ovData['pakai_kop']);
    $pakaiTtd = !empty($ovData['pakai_ttd']);
    $bodySanitized = bosp_pendukung_sanitize_html((string)($ovData['html'] ?? '<p>Isi halaman tambahan...</p>'));
?>
  <article class="bosp-sheet">
    <?php if ($pakaiKop) echo $renderKop(); ?>
    <div class="bp-editable-root">
      <div class="bp-title">
        <h1><?= bosp_h($jdlCustom); ?></h1>
      </div>
      <div class="custom-body" style="min-height:110mm">
        <?= $bodySanitized; ?>
      </div>
      <?php if ($pakaiTtd): ?>
        <div class="bp-sign-2">
          <div>
            <div>Mengetahui,</div><div><strong>Kepala Sekolah</strong></div>
            <div class="bp-sign-gap"></div>
            <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div><div>NIP. <?= bosp_h($kepsekNip); ?></div>
          </div>
          <div style="padding-left:20mm">
            <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo(date('Y-m-d'))); ?></div><div><strong>Bendahara BOSP</strong></div>
            <div class="bp-sign-gap"></div>
            <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div><div>NIP. <?= bosp_h($bendNip); ?></div>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </article>

<?php
/* ================= 4. HALAMAN GAMBAR / SCAN NOTA SISIPAN (1, 2, 4 / HALAMAN) ================= */
elseif ($doc === 'file_gambar'):
    $perPage = in_array((int)($itemRow['images_per_page'] ?? 1), [1, 2, 4], true) ? (int)$itemRow['images_per_page'] : 1;
    $filesArr = [];
    if ($itemRow && !empty($itemRow['file_paths_json'])) {
        $dec = json_decode((string)$itemRow['file_paths_json'], true);
        if (is_array($dec)) $filesArr = $dec;
    } elseif ($itemRow && !empty($itemRow['file_path'])) {
        $filesArr[] = ['path' => (string)$itemRow['file_path'], 'caption' => (string)$itemRow['judul']];
    }
    $chunks = $filesArr ? array_chunk($filesArr, $perPage) : [[]];
    $jdlImg = preg_replace('/^🖼️\s*Scan\/Gambar:\s*/u', '', (string)($itemRow['judul'] ?? 'Lampiran Gambar'));
    $totalCh = count($chunks);
    foreach ($chunks as $cIdx => $chunk):
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title" style="margin-bottom:8px">
      <h1><?= bosp_h($jdlImg); ?></h1>
      <?php if ($totalCh > 1): ?><div class="sub">Lembar <?= $cIdx + 1; ?> dari <?= $totalCh; ?></div><?php endif; ?>
    </div>
    <?php if (!$chunk): ?>
      <div style="text-align:center;padding:30px;border:1px dashed #94a3b8">Tidak ada file gambar pada item ini.</div>
    <?php else: ?>
      <div class="scan-grid-<?= $perPage; ?>">
        <?php foreach ($chunk as $fOffset => $fRow):
            $absIdx = ($cIdx * $perPage) + $fOffset;
            $serveUrl = '/absensi_sd/modules/bosp/pendukung/aksi_bundel.php?serve_file=1&id_item=' . (int)$idItem . '&idx=' . $absIdx;
        ?>
          <div class="scan-box">
            <img src="<?= bosp_h($serveUrl); ?>" alt="Scan Lampiran">
            <?php if (!empty($fRow['caption'])): ?>
              <div class="scan-cap"><?= bosp_h($fRow['caption']); ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </article>
<?php
    endforeach;
endif; ?>
</main>
<script>
if (window.self === window.top) {
  var b = document.getElementById('bpBundelPreviewBar');
  if (b) b.style.display = 'flex';
}
</script>
</body>
</html>
