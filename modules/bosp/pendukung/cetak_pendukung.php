<?php
declare(strict_types=1);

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

$doc = trim((string)($_GET['doc'] ?? 'kartu_stok'));
$allowedDocs = [
    'kartu_stok', 'buku_pemakaian', 'ba_opname', 'kib_aset', 'honor_nominatif', 'honor_hadir',
    'lampiran_foto', 'lampiran_struk',
    'rapat_undangan', 'rapat_hadir', 'rapat_notulen', 'rapat_paket',
    'pemeliharaan_foto', 'pemeliharaan_tukang', 'pemeliharaan_ktp', 'pemeliharaan_paket',
    'sppd_surat_tugas', 'sppd_lembar', 'sppd_laporan', 'sppd_paket',
];
if (!in_array($doc, $allowedDocs, true)) {
    $doc = 'kartu_stok';
}

/* Default kertas F4 (215mm x 330mm), tombol switch ke A4 */
$kertas = in_array(($_GET['kertas'] ?? 'F4'), ['F4', 'A4'], true) ? (string)$_GET['kertas'] : 'F4';
$defaultOrient = $doc === 'kib_aset' ? 'landscape' : 'portrait';
$orient = in_array(($_GET['orient'] ?? $defaultOrient), ['portrait', 'landscape'], true) ? (string)($_GET['orient'] ?? $defaultOrient) : $defaultOrient;

$tahun = max(2020, min(2050, (int)($_GET['tahun'] ?? ($cfg['tahun_anggaran'] ?: date('Y')))));
$bulan = max(0, min(12, (int)($_GET['bulan'] ?? 0)));
$sumberRaw = trim((string)($_GET['sumber'] ?? 'Semua'));
$sumber = ($sumberRaw === '' || strcasecmp($sumberRaw, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($sumberRaw);
$schWhere = bosp_school_where('', $school_id);
$srcCondPlain = bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber);
$srcSqlPlain  = $srcCondPlain !== '' ? (" AND " . $srcCondPlain) : '';
$srcCondMut   = bosp_sumber_sql_clause($koneksi, 'm.sumber_dana', $sumber);
$srcSqlMut    = $srcCondMut !== '' ? (" AND " . $srcCondMut) : '';
$srcCondHb    = bosp_sumber_sql_clause($koneksi, 'hb.sumber_dana', $sumber);
$srcSqlHb     = $srcCondHb !== '' ? (" AND " . $srcCondHb) : '';
$srcCondLmp   = bosp_sumber_sql_clause($koneksi, 'l.sumber_dana', $sumber);
$srcSqlLmp    = $srcCondLmp !== '' ? (" AND " . $srcCondLmp) : '';

$showFoto = !isset($_GET['show_foto']) || $_GET['show_foto'] !== '0';
$showTtd  = isset($_GET['show_ttd']) && $_GET['show_ttd'] === '1';
$useWatermark = !isset($_GET['watermark']) || $_GET['watermark'] !== '0';
$strukLayout = in_array(($_GET['layout'] ?? ''), ['2', '4'], true) ? (string)$_GET['layout'] : '';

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
$opNama     = trim((string)($cfg['operator_nama'] ?: $bendNama));
$opNip      = trim((string)($cfg['operator_nip'] ?: $bendNip));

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

$pageTitleMap = [
    'kartu_stok'          => 'Kartu Persediaan Barang (BHP)',
    'buku_pemakaian'      => 'Buku Pemakaian / Pengambilan Barang',
    'ba_opname'           => 'Berita Acara Stock Opname',
    'kib_aset'            => 'Buku Inventaris Aset / KIB',
    'honor_nominatif'     => 'Daftar Nominatif & Tanda Terima Honor Ekskul',
    'honor_hadir'         => 'Daftar Hadir Pembina Ekstrakurikuler',
    'lampiran_foto'       => 'Dokumentasi Foto Kegiatan (Grid 2×2)',
    'lampiran_struk'      => 'Tempelan Nota / Struk Non-SIPLah',
    'rapat_undangan'      => 'Undangan Rapat Sekolah',
    'rapat_hadir'         => 'Daftar Hadir Peserta Rapat',
    'rapat_notulen'       => 'Notulen Rapat',
    'rapat_paket'         => 'Paket Lengkap Rapat (Undangan + Daftar Hadir + Notulen)',
    'pemeliharaan_foto'   => 'Laporan Foto Progres Pemeliharaan (0%-50%-100%)',
    'pemeliharaan_tukang' => 'Daftar Hadir & Tanda Terima Upah Tukang',
    'pemeliharaan_ktp'    => 'Lampiran Foto / Scan KTP Pekerja',
    'pemeliharaan_paket'  => 'Paket Pemeliharaan Lengkap (Progres + Upah + KTP)',
    'sppd_surat_tugas'    => 'Surat Tugas Perjalanan Dinas',
    'sppd_lembar'         => 'Lembar SPPD',
    'sppd_laporan'        => 'Laporan Singkat Hasil Kegiatan SPPD',
    'sppd_paket'          => 'Paket Surat Tugas, SPPD & Laporan Hasil (3-in-1)',
];
$docTitle = $pageTitleMap[$doc] ?? 'Cetak Dokumen Pendukung BOSP';

if ($kertas === 'F4') {
    $sheetW = $orient === 'landscape' ? '330mm' : '215mm';
    $sheetH = $orient === 'landscape' ? '215mm' : '330mm';
    $pageCssSize = $orient === 'landscape' ? '330mm 215mm' : '215mm 330mm';
} else {
    $sheetW = $orient === 'landscape' ? '297mm' : '210mm';
    $sheetH = $orient === 'landscape' ? '210mm' : '297mm';
    $pageCssSize = $orient === 'landscape' ? 'A4 landscape' : 'A4 portrait';
}

$backTab = in_array($doc, ['honor_nominatif', 'honor_hadir'], true)
    ? 'honor'
    : (in_array($doc, ['kartu_stok', 'buku_pemakaian', 'ba_opname', 'kib_aset'], true) ? 'stok' : 'lampiran');
$backSub = $doc === 'kib_aset' ? 'aset' : 'bhp';
if ($backTab === 'lampiran') {
    $backSub = strpos($doc, 'struk') !== false ? 'struk'
        : (strpos($doc, 'rapat') !== false ? 'rapat'
        : (strpos($doc, 'pemeliharaan') !== false ? 'pemeliharaan'
        : (strpos($doc, 'sppd') !== false ? 'sppd' : 'foto')));
}
$backQs = ['tab' => $backTab, 'tahun' => $tahun];
if ($backTab === 'stok' || $backTab === 'lampiran') $backQs['sub'] = $backSub;
if ($bulan > 0) $backQs['bulan'] = $bulan;
if ($sumber !== 'Semua') $backQs['sumber'] = $sumber;

$buildSelfUrl = static function (array $override): string {
    $q = array_merge($_GET, $override);
    return 'cetak_pendukung.php?' . http_build_query($q);
};
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= bosp_h($docTitle); ?> — <?= bosp_h($kop['kop_baris_3'] ?? 'SICIBU'); ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#e2e8f0;color:#000;font-family:'Times New Roman',Times,serif;font-size:10.5pt;line-height:1.38}
.no-print-bar{
  position:sticky;top:0;z-index:50;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;
  padding:11px 20px;background:#0f172a;color:#fff;font-family:system-ui,-apple-system,sans-serif;box-shadow:0 6px 20px rgba(2,6,23,.25);
}
.bar-left,.bar-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.bar-title{font-weight:700;font-size:14px}
.btn{
  display:inline-flex;align-items:center;gap:5px;padding:7px 13px;border-radius:999px;border:0;
  font:600 12.5px system-ui,sans-serif;cursor:pointer;text-decoration:none;color:#fff;background:#334155;
}
.btn.primary{background:linear-gradient(135deg,#2563eb,#0ea5e9)}
.btn.success{background:linear-gradient(135deg,#10b981,#059669)}
.btn.ghost{background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.22)}
.sheets-host{padding:20px 12px 44px;display:flex;flex-direction:column;gap:20px;align-items:center}
.bosp-sheet{
  width:<?= $sheetW; ?>;
  min-height:<?= $sheetH; ?>;
  background:#fff;padding:12mm 15mm;box-shadow:0 18px 46px rgba(15,23,42,.22);border-radius:4px;
  page-break-after:always;break-after:page;
}
.bosp-sheet:last-child{page-break-after:auto;break-after:auto}

.bp-kop{display:grid;grid-template-columns:19mm 1fr 19mm;align-items:center;gap:8px;padding-bottom:6px;border-bottom:3px solid #000;position:relative;margin-bottom:12px}
.bp-kop::after{content:"";position:absolute;left:0;right:0;bottom:-5px;border-bottom:1px solid #000}
.bp-kop-logo{width:18mm;height:18mm;display:flex;align-items:center;justify-content:center}
.bp-kop-logo img{max-width:18mm;max-height:18mm;object-fit:contain}
.bp-kop-text{text-align:center}
.bp-k1{font-size:11pt;font-weight:700}
.bp-k2{font-size:11.5pt;font-weight:700}
.bp-k3{font-size:14pt;font-weight:800;margin:1px 0}
.bp-k4{font-size:8.8pt;line-height:1.25}
.bp-k5{font-size:8.3pt;font-style:italic}

.bp-title{text-align:center;margin:8px 0 11px}
.bp-title h1{margin:0;font-size:12.5pt;font-weight:700;text-transform:uppercase;text-decoration:underline;text-underline-offset:3px}
.bp-title .sub{font-size:10pt;margin-top:3px;font-weight:700}
.bp-meta{width:100%;border-collapse:collapse;margin:4px 0 9px;font-size:10pt}
.bp-meta td{padding:2px 4px;vertical-align:top}
.bp-tbl{width:100%;border-collapse:collapse;margin:6px 0 10px;font-size:9.3pt}
.bp-tbl th,.bp-tbl td{border:1px solid #000;padding:4px 5px;vertical-align:middle}
.bp-tbl th{background:#f1f5f9;font-weight:700;text-align:center;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.num{text-align:right;white-space:nowrap}
.ctr{text-align:center}
.bp-p{margin:0 0 8px;text-align:justify}
.bp-box{border:1px solid #000;padding:6px 9px;margin:7px 0;background:#f8fafc;-webkit-print-color-adjust:exact;print-color-adjust:exact;font-size:9.8pt}
.bp-sign-2{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-top:16px;font-size:10pt;break-inside:avoid;page-break-inside:avoid}
.bp-sign-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-top:16px;font-size:9.5pt;break-inside:avoid;page-break-inside:avoid}
.bp-sign-gap{height:18mm;display:flex;align-items:center}

/* Kolom tanda tangan zig-zag lega */
td.zz-cell{height:15mm;padding:3px 6px!important;vertical-align:middle!important}
.zz-wrap{display:flex;align-items:flex-end;height:100%;width:100%;font-size:8.8pt}
.zz-wrap.left{justify-content:flex-start}
.zz-wrap.right{justify-content:flex-end;padding-right:4px}
.zz-wrap img{max-height:11mm;max-width:28mm;object-fit:contain;margin-left:4px}

.empty-sheet{text-align:center;padding:34px 20px;border:1px dashed #94a3b8;margin-top:16px;font-family:system-ui,sans-serif;font-size:13px;color:#475569}

/* Grid Foto & Struk */
.photo-grid-2x2{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:8px 0 12px}
.photo-card{border:1px solid #000;padding:6px;display:flex;flex-direction:column;justify-content:space-between;break-inside:avoid;page-break-inside:avoid}
.photo-card img{width:100%;height:74mm;object-fit:contain;background:#f8fafc;display:block}
.photo-cap{font-size:9pt;margin-top:5px;padding-top:4px;border-top:1px dashed #64748b;text-align:center}

.struk-grid-2{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin:8px 0 12px}
.struk-card-2{border:1.5px dashed #334155;padding:8px;display:flex;flex-direction:column;justify-content:space-between;break-inside:avoid;page-break-inside:avoid}
.struk-card-2 img{width:100%;height:175mm;object-fit:contain;background:#f8fafc;display:block}
.struk-grid-4{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:8px 0 12px}
.struk-card-4{border:1.5px dashed #334155;padding:6px;display:flex;flex-direction:column;justify-content:space-between;break-inside:avoid;page-break-inside:avoid}
.struk-card-4 img{width:100%;height:75mm;object-fit:contain;background:#f8fafc;display:block}
.struk-meta{font-size:8.7pt;margin-top:5px;padding-top:4px;border-top:1px solid #cbd5e1;line-height:1.3}

/* Progres 0-50-100 & KTP Watermark */
.pem-3col{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:8px 0 12px}
.pem-stage{border:1px solid #000;padding:6px;break-inside:avoid;page-break-inside:avoid}
.pem-stage-hd{font-weight:700;text-align:center;font-size:9.5pt;background:#f1f5f9;padding:4px;border-bottom:1px solid #000;margin:-6px -6px 6px;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.pem-stage img{width:100%;height:56mm;object-fit:contain;background:#f8fafc;display:block;margin-bottom:4px}

.ktp-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:8px 0 12px}
.ktp-card{border:1px solid #000;padding:7px;break-inside:avoid;page-break-inside:avoid}
.ktp-img-box{position:relative;overflow:hidden;background:#f8fafc;border:1px solid #cbd5e1}
.ktp-img-box img{width:100%;height:54mm;object-fit:contain;display:block}
.ktp-wm{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;pointer-events:none;transform:rotate(-20deg);font:800 10.5pt/1.15 system-ui,sans-serif;letter-spacing:.8px;color:rgba(15,23,42,.24);text-align:center;text-shadow:0 0 2px rgba(255,255,255,.7)}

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

<div class="no-print-bar">
  <div class="bar-left">
    <a class="btn ghost" href="../index.php?<?= bosp_h(http_build_query($backQs)); ?>">← Kembali ke BOSP</a>
    <span class="bar-title"><?= bosp_h($docTitle); ?> (<?= bosp_h($kertas); ?> · <?= $orient === 'landscape' ? 'Landscape' : 'Portrait'; ?>)</span>
  </div>
  <div class="bar-actions">
    <a class="btn <?= $kertas === 'F4' ? 'primary' : 'ghost'; ?>" href="<?= bosp_h($buildSelfUrl(['kertas' => 'F4'])); ?>">📄 F4 (215×330)</a>
    <a class="btn <?= $kertas === 'A4' ? 'primary' : 'ghost'; ?>" href="<?= bosp_h($buildSelfUrl(['kertas' => 'A4'])); ?>">📄 A4 (210×297)</a>
    <a class="btn ghost" href="<?= bosp_h($buildSelfUrl(['orient' => $orient === 'portrait' ? 'landscape' : 'portrait'])); ?>">
      <?= $orient === 'portrait' ? '↔️ Ubah ke Landscape' : '↕️ Ubah ke Portrait'; ?>
    </a>
    <?php if ($doc === 'kib_aset'): ?>
      <a class="btn ghost" href="<?= bosp_h($buildSelfUrl(['show_foto' => $showFoto ? '0' : '1'])); ?>">
        <?= $showFoto ? '🙈 Sembunyikan Foto' : '📷 Tampilkan Foto'; ?>
      </a>
    <?php endif; ?>
    <?php if ($doc === 'honor_nominatif'): ?>
      <a class="btn ghost" href="<?= bosp_h($buildSelfUrl(['show_ttd' => $showTtd ? '0' : '1'])); ?>">
        <?= $showTtd ? '✍️ Kosongkan Kotak TTD' : '🖊️ Tampilkan TTD Digital'; ?>
      </a>
    <?php endif; ?>
    <?php if ($doc === 'lampiran_struk'):
        $curStrukLay = $strukLayout ?: '2';
    ?>
      <a class="btn <?= $curStrukLay === '2' ? 'primary' : 'ghost'; ?>" href="<?= bosp_h($buildSelfUrl(['layout' => '2'])); ?>">2 Struk/Hal</a>
      <a class="btn <?= $curStrukLay === '4' ? 'primary' : 'ghost'; ?>" href="<?= bosp_h($buildSelfUrl(['layout' => '4'])); ?>">4 Struk/Hal</a>
    <?php endif; ?>
    <?php if (in_array($doc, ['pemeliharaan_ktp', 'pemeliharaan_paket'], true)): ?>
      <a class="btn ghost" href="<?= bosp_h($buildSelfUrl(['watermark' => $useWatermark ? '0' : '1'])); ?>">
        <?= $useWatermark ? '🛡️ Watermark KTP: Aktif' : '🛡️ Aktifkan Watermark KTP'; ?>
      </a>
    <?php endif; ?>
    <button type="button" class="btn success" onclick="window.print()">🖨️ Cetak / Simpan PDF</button>
  </div>
</div>

<main class="sheets-host">
<?php
/* ================= 1. KARTU PERSEDIAAN BARANG ================= */
if ($doc === 'kartu_stok'):
    $targetId = max(0, (int)($_GET['id_barang'] ?? 0));
    $barangs = [];
    $sqlB = $targetId > 0
        ? "SELECT * FROM bosp_stok_barang WHERE $schWhere AND id_barang = $targetId LIMIT 1"
        : "SELECT * FROM bosp_stok_barang WHERE $schWhere ORDER BY kategori ASC, nama_barang ASC";
    $qb = @mysqli_query($koneksi, $sqlB);
    if ($qb) while ($r = mysqli_fetch_assoc($qb)) $barangs[] = $r;

    if (!$barangs): ?>
      <article class="bosp-sheet">
        <?= $renderKop(); ?>
        <div class="bp-title"><h1>KARTU PERSEDIAAN BARANG HABIS PAKAI</h1></div>
        <div class="empty-sheet">Belum ada data barang persediaan untuk dicetak.</div>
      </article>
    <?php else:
      $printedKartu = 0;
      foreach ($barangs as $brg):
          $bid = (int)$brg['id_barang'];
          $muts = [];
          $qm = @mysqli_query($koneksi, "SELECT * FROM bosp_stok_mutasi WHERE $schWhere AND id_barang = $bid AND tahun = $tahun $srcSqlPlain ORDER BY tanggal ASC, id_mutasi ASC");
          if ($qm) while ($rm = mysqli_fetch_assoc($qm)) $muts[] = $rm;
          if ($sumber !== 'Semua' && $targetId === 0 && !$muts) continue;
          $printedKartu++;
          $totMasuk = 0.0;
          $totKeluar = 0.0;
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>KARTU PERSEDIAAN BARANG HABIS PAKAI</h1>
      <div class="sub">Tahun Anggaran <?= $tahun; ?><?= $sumber !== 'Semua' ? (' · Sumber Dana: ' . bosp_h($sumber)) : ''; ?></div>
    </div>

    <table class="bp-meta">
      <tr>
        <td style="width:120px"><strong>Nama Barang</strong></td><td style="width:10px">:</td><td><strong><?= bosp_h($brg['nama_barang']); ?></strong></td>
        <td style="width:110px"><strong>Kode Barang</strong></td><td style="width:10px">:</td><td><?= bosp_h($brg['kode_barang'] ?: '-'); ?></td>
      </tr>
      <tr>
        <td><strong>Kategori</strong></td><td>:</td><td><?= bosp_h($brg['kategori']); ?></td>
        <td><strong>Satuan / Sisa</strong></td><td>:</td><td><strong><?= bosp_h(bosp_pendukung_fmt_qty($brg['stok_saat_ini'])); ?> <?= bosp_h($brg['satuan']); ?></strong></td>
      </tr>
    </table>

    <table class="bp-tbl">
      <thead>
        <tr>
          <th style="width:28px">No</th>
          <th style="width:76px">Tanggal</th>
          <th>Uraian / Sumber / Penerima</th>
          <th style="width:62px">Masuk</th>
          <th style="width:62px">Keluar</th>
          <th style="width:65px">Sisa Saldo</th>
          <th style="width:88px">Harga Satuan</th>
          <th style="width:95px">Nilai Saldo (Rp)</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$muts): ?>
          <tr><td colspan="8" class="ctr" style="padding:14px">Belum ada mutasi keluar/masuk barang pada TA <?= $tahun; ?>.</td></tr>
        <?php else: foreach ($muts as $i => $m):
            $isIn = in_array((string)$m['jenis'], ['masuk', 'opname_tambah'], true);
            $qVal = (float)$m['qty'];
            if ($isIn) $totMasuk += $qVal; else $totKeluar += $qVal;
            $nilaiSaldo = (int)round((float)$m['saldo_sesudah'] * (int)($m['harga_satuan'] ?: $brg['harga_terakhir']));
        ?>
          <tr>
            <td class="ctr"><?= $i + 1; ?></td>
            <td class="ctr"><?= bosp_h(date('d/m/Y', strtotime((string)$m['tanggal']))); ?></td>
            <td>
              <?= bosp_h($m['keperluan'] ?: ($isIn ? 'Penerimaan barang' : 'Pemakaian')); ?>
              <?php if (!empty($m['pihak_nama'])): ?> <small>(<?= bosp_h($m['pihak_nama']); ?>)</small><?php endif; ?>
            </td>
            <td class="num"><?= $isIn ? bosp_h(bosp_pendukung_fmt_qty($qVal)) : '-'; ?></td>
            <td class="num"><?= !$isIn ? bosp_h(bosp_pendukung_fmt_qty($qVal)) : '-'; ?></td>
            <td class="num"><strong><?= bosp_h(bosp_pendukung_fmt_qty($m['saldo_sesudah'])); ?></strong></td>
            <td class="num"><?= bosp_h(number_format((int)$m['harga_satuan'], 0, ',', '.')); ?></td>
            <td class="num"><?= bosp_h(number_format($nilaiSaldo, 0, ',', '.')); ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="3" style="text-align:right">TOTAL MUTASI TA <?= $tahun; ?></th>
          <th class="num"><?= bosp_h(bosp_pendukung_fmt_qty($totMasuk)); ?></th>
          <th class="num"><?= bosp_h(bosp_pendukung_fmt_qty($totKeluar)); ?></th>
          <th class="num"><?= bosp_h(bosp_pendukung_fmt_qty($brg['stok_saat_ini'])); ?> <?= bosp_h($brg['satuan']); ?></th>
          <th></th>
          <th class="num"><?= bosp_h(bosp_rupiah((int)round((float)$brg['stok_saat_ini'] * (int)$brg['harga_terakhir']))); ?></th>
        </tr>
      </tfoot>
    </table>

    <div class="bp-sign-2">
      <div>
        <div>Mengetahui,</div>
        <div><strong>Kepala <?= bosp_h($kop['kop_baris_3'] ?? 'Sekolah'); ?></strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo(date('Y-m-d'))); ?></div>
        <div><strong>Pengurus Barang / Bendahara BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>
<?php
      endforeach;
      if ($printedKartu === 0): ?>
        <article class="bosp-sheet">
          <?= $renderKop(); ?>
          <div class="bp-title"><h1>KARTU PERSEDIAAN BARANG HABIS PAKAI</h1></div>
          <div class="empty-sheet">Belum ada mutasi barang persediaan untuk sumber dana <?= bosp_h($sumber); ?> pada TA <?= $tahun; ?>.</div>
        </article>
      <?php endif;
    endif;

/* ================= 2. BUKU PEMAKAIAN BARANG (KOLOM PARAF/TTD) ================= */
elseif ($doc === 'buku_pemakaian'):
    $bCond = $bulan > 0 ? " AND m.bulan = $bulan" : "";
    $rowsK = [];
    $qk = @mysqli_query(
        $koneksi,
        "SELECT m.*, b.nama_barang, b.satuan
         FROM bosp_stok_mutasi m
         JOIN bosp_stok_barang b ON b.id_barang = m.id_barang
         WHERE " . bosp_school_where('m', $school_id) . " AND m.tahun = $tahun AND m.jenis = 'keluar' $bCond $srcSqlMut
         ORDER BY m.tanggal ASC, m.id_mutasi ASC"
    );
    if ($qk) while ($rk = mysqli_fetch_assoc($qk)) $rowsK[] = $rk;
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>BUKU PEMAKAIAN / PENGAMBILAN BARANG PERSEDIAAN</h1>
      <div class="sub">
        Periode: <?= $bulan > 0 ? bosp_h(bosp_bulan_nama($bulan)) . ' ' : ''; ?>TA <?= $tahun; ?>
        <?= $sumber !== 'Semua' ? (' · Sumber Dana: ' . bosp_h($sumber)) : ''; ?>
      </div>
    </div>

    <table class="bp-tbl">
      <thead>
        <tr>
          <th style="width:28px">No</th>
          <th style="width:72px">Tanggal</th>
          <th style="width:145px">Nama Pengambil</th>
          <th>Nama Barang &amp; Satuan</th>
          <th style="width:65px">Jumlah</th>
          <th>Keperluan / Penggunaan</th>
          <th style="width:110px">Paraf / TTD Pengambil</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$rowsK): ?>
          <tr><td colspan="7" class="ctr" style="padding:20px">Belum ada catatan pengambilan / pemakaian barang pada periode ini.</td></tr>
        <?php else: foreach ($rowsK as $i => $rk): ?>
          <tr>
            <td class="ctr"><?= $i + 1; ?></td>
            <td class="ctr"><?= bosp_h(date('d/m/Y', strtotime((string)$rk['tanggal']))); ?></td>
            <td><strong><?= bosp_h($rk['pihak_nama'] ?: '-'); ?></strong></td>
            <td><?= bosp_h($rk['nama_barang']); ?></td>
            <td class="ctr"><strong><?= bosp_h(bosp_pendukung_fmt_qty($rk['qty'])); ?></strong> <?= bosp_h($rk['satuan']); ?></td>
            <td><?= bosp_h($rk['keperluan'] ?: '-'); ?></td>
            <td class="zz-cell">
              <div class="zz-wrap <?= (($i + 1) % 2 === 1) ? 'left' : 'right'; ?>">
                <span><?= ($i + 1); ?>. .................</span>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>

    <div class="bp-sign-2">
      <div>
        <div>Mengetahui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo($bulan > 0 ? bosp_pendukung_default_tgl($tahun, $bulan) : date('Y-m-d'))); ?></div>
        <div><strong>Pengurus Barang / Bendahara</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>

<?php
/* ================= 3. BERITA ACARA STOCK OPNAME ================= */
elseif ($doc === 'ba_opname'):
    $idOp = max(0, (int)($_GET['id_opname'] ?? 0));
    $opRow = null;
    if ($idOp > 0) {
        $qo = @mysqli_query($koneksi, "SELECT * FROM bosp_stok_opname WHERE id_opname=$idOp AND $schWhere LIMIT 1");
        if ($qo) $opRow = mysqli_fetch_assoc($qo);
    } else {
        $qo = @mysqli_query($koneksi, "SELECT * FROM bosp_stok_opname WHERE $schWhere AND tahun=$tahun ORDER BY tanggal DESC, id_opname DESC LIMIT 1");
        if ($qo) $opRow = mysqli_fetch_assoc($qo);
    }
    $opItems = [];
    if ($opRow) {
        $decOp = json_decode((string)$opRow['items_json'], true);
        if (is_array($decOp)) $opItems = $decOp;
    } else {
        $qbFallback = @mysqli_query($koneksi, "SELECT * FROM bosp_stok_barang WHERE $schWhere ORDER BY nama_barang ASC");
        if ($qbFallback) {
            while ($rb = mysqli_fetch_assoc($qbFallback)) {
                $opItems[] = [
                    'nama_barang' => $rb['nama_barang'],
                    'satuan' => $rb['satuan'],
                    'saldo_buku' => (float)$rb['stok_saat_ini'],
                    'fisik' => (float)$rb['stok_saat_ini'],
                    'selisih' => 0.0,
                    'keterangan' => 'Belum disimpan sebagai Berita Acara',
                ];
            }
        }
    }
    $tglBaStr = $opRow ? (string)$opRow['tanggal'] : bosp_pendukung_default_tgl($tahun, $bulan > 0 ? $bulan : (int)date('n'));
    $noBaStr  = $opRow ? (string)$opRow['nomor_ba'] : sprintf('BA-SO/%02d/%d', $bulan > 0 ? $bulan : (int)date('n'), $tahun);
    $petugasBa = ($opRow && !empty($opRow['petugas_nama'])) ? (string)$opRow['petugas_nama'] : $opNama;
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>BERITA ACARA PEMERIKSAAN FISIK / STOCK OPNAME BARANG</h1>
      <div class="sub">Nomor: <?= bosp_h($noBaStr); ?></div>
    </div>

    <p class="bp-p">
      Pada hari ini <strong><?= bosp_h(bosp_hari_indo($tglBaStr)); ?></strong> tanggal <strong><?= bosp_h(bosp_tgl_indo($tglBaStr)); ?></strong>,
      kami telah melaksanakan pemeriksaan fisik (<em>Stock Opname</em>) persediaan barang habis pakai yang dibeli dari Dana BOSP pada
      <strong><?= bosp_h($kop['kop_baris_3'] ?? 'SDN Ciburayut 01'); ?></strong> dengan hasil sebagai berikut:
    </p>

    <table class="bp-tbl">
      <thead>
        <tr>
          <th style="width:28px">No</th>
          <th>Nama Barang Persediaan</th>
          <th style="width:60px">Satuan</th>
          <th style="width:82px">Saldo Buku</th>
          <th style="width:82px">Hitung Fisik</th>
          <th style="width:76px">Selisih</th>
          <th>Keterangan / Kondisi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$opItems): ?>
          <tr><td colspan="7" class="ctr" style="padding:18px">Belum ada data barang persediaan.</td></tr>
        <?php else: foreach ($opItems as $i => $it):
            $sel = (float)($it['selisih'] ?? 0);
        ?>
          <tr>
            <td class="ctr"><?= $i + 1; ?></td>
            <td><?= bosp_h($it['nama_barang'] ?? '-'); ?></td>
            <td class="ctr"><?= bosp_h($it['satuan'] ?? 'pcs'); ?></td>
            <td class="num"><?= bosp_h(bosp_pendukung_fmt_qty($it['saldo_buku'] ?? 0)); ?></td>
            <td class="num"><strong><?= bosp_h(bosp_pendukung_fmt_qty($it['fisik'] ?? 0)); ?></strong></td>
            <td class="num"><?= ($sel > 0 ? '+' : '') . bosp_h(bosp_pendukung_fmt_qty($sel)); ?></td>
            <td><?= bosp_h(($it['keterangan'] ?? '') ?: 'Sesuai'); ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>

    <p class="bp-p">Demikian Berita Acara pemeriksaan persediaan ini dibuat dengan sebenarnya untuk kelengkapan pertanggungjawaban administrasi Dana BOSP Tahun Anggaran <?= $tahun; ?>.</p>

    <div class="bp-sign-3">
      <div>
        <div>Mengetahui / Menyetujui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div>
        <div>Bendahara BOSP,</div>
        <div><strong>Pengelola Keuangan</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
      <div>
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo($tglBaStr)); ?></div>
        <div><strong>Petugas Pemeriksa / Pengurus Barang</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($petugasBa); ?></u></strong></div>
        <div><?= $opNip !== '' && $opNip !== '-' ? ('NIP. ' . bosp_h($opNip)) : 'Pengurus Barang Sekolah'; ?></div>
      </div>
    </div>
  </article>

<?php
/* ================= 4. BUKU INVENTARIS ASET / KIB ================= */
elseif ($doc === 'kib_aset'):
    $srcCondA = $sumber !== 'Semua' ? bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber) : '';
    $srcSqlA = $srcCondA !== '' ? (" AND " . $srcCondA) : '';
    $asets = [];
    $qa = @mysqli_query($koneksi, "SELECT * FROM bosp_aset_inventaris WHERE $schWhere $srcSqlA ORDER BY tahun_perolehan DESC, register ASC, id_aset ASC");
    if ($qa) while ($ra = mysqli_fetch_assoc($qa)) $asets[] = $ra;
    $sumNilaiAset = 0;
    foreach ($asets as $ax) $sumNilaiAset += (int)$ax['total_nilai'];
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>BUKU INVENTARIS BARANG / KARTU INVENTARIS BARANG (KIB)</h1>
      <div class="sub">Pengadaan Aset / Belanja Modal <?= $sumber !== 'Semua' ? ('Sumber Dana ' . bosp_h($sumber)) : 'Dana BOSP'; ?> · Posisi Tahun <?= $tahun; ?></div>
    </div>

    <table class="bp-tbl" style="font-size:8.6pt">
      <thead>
        <tr>
          <th style="width:26px">No</th>
          <th style="width:82px">Kode Barang</th>
          <th style="width:46px">Reg</th>
          <th>Nama Barang &amp; Merk / Tipe</th>
          <th style="width:68px">Tgl / Thn</th>
          <th style="width:82px">Sumber Dana</th>
          <th style="width:105px">Toko / Penyedia</th>
          <th style="width:45px">Jml</th>
          <th style="width:80px">Harga (Rp)</th>
          <th style="width:88px">Total (Rp)</th>
          <th style="width:90px">Lokasi</th>
          <th style="width:68px">Kondisi</th>
          <?php if ($showFoto): ?><th style="width:52px">Foto</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (!$asets): ?>
          <tr><td colspan="<?= $showFoto ? 13 : 12; ?>" class="ctr" style="padding:18px">Belum ada data inventaris aset/modal yang tercatat.</td></tr>
        <?php else: foreach ($asets as $i => $a):
            $fotoUrl = (!empty($a['foto_path']) && is_file($appRoot . '/' . ltrim((string)$a['foto_path'], '/')))
                ? ('/absensi_sd/' . ltrim((string)$a['foto_path'], '/')) : '';
        ?>
          <tr>
            <td class="ctr"><?= $i + 1; ?></td>
            <td><?= bosp_h($a['kode_barang'] ?: '-'); ?></td>
            <td class="ctr"><?= bosp_h($a['register']); ?></td>
            <td>
              <strong><?= bosp_h($a['nama_barang']); ?></strong>
              <?php if (!empty($a['merk_tipe'])): ?><div><small><?= bosp_h($a['merk_tipe']); ?></small></div><?php endif; ?>
            </td>
            <td class="ctr"><?= bosp_h(date('d/m/Y', strtotime((string)$a['tanggal_perolehan']))); ?></td>
            <td><?= bosp_h($a['sumber_dana']); ?></td>
            <td><?= bosp_h($a['toko_nama'] ?: '-'); ?></td>
            <td class="ctr"><?= (int)$a['jumlah']; ?> <?= bosp_h($a['satuan']); ?></td>
            <td class="num"><?= number_format((int)$a['harga_satuan'], 0, ',', '.'); ?></td>
            <td class="num"><strong><?= number_format((int)$a['total_nilai'], 0, ',', '.'); ?></strong></td>
            <td><?= bosp_h($a['lokasi_ruangan'] ?: '-'); ?></td>
            <td class="ctr"><?= bosp_h($a['kondisi']); ?></td>
            <?php if ($showFoto): ?>
              <td class="ctr">
                <?php if ($fotoUrl !== ''): ?>
                  <img src="<?= bosp_h($fotoUrl); ?>" alt="Foto" style="width:42px;height:30px;object-fit:cover;border:1px solid #cbd5e1">
                <?php else: ?>-<?php endif; ?>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="9" style="text-align:right">TOTAL NILAI INVENTARIS ASET</th>
          <th class="num"><?= bosp_h(bosp_rupiah($sumNilaiAset)); ?></th>
          <th colspan="<?= $showFoto ? 3 : 2; ?>"></th>
        </tr>
      </tfoot>
    </table>
    <div class="bp-box"><strong>Terbilang:</strong> <em><?= bosp_h(bosp_terbilang($sumNilaiAset)); ?></em></div>

    <div class="bp-sign-2">
      <div>
        <div>Mengetahui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo(date('Y-m-d'))); ?></div>
        <div><strong>Pengurus Barang / Bendahara BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>

<?php
/* ================= 5. DAFTAR NOMINATIF & TANDA TERIMA HONOR EKSKUL (TTD ZIG-ZAG) ================= */
elseif ($doc === 'honor_nominatif'):
    $noDaftarF = trim((string)($_GET['no_daftar'] ?? ''));
    $whereH = bosp_school_where('hb', $school_id) . " AND hb.tahun = $tahun" . $srcSqlHb;
    if ($bulan > 0) $whereH .= " AND hb.bulan = $bulan";
    if ($noDaftarF !== '') {
        $whereH .= " AND hb.no_daftar = '" . mysqli_real_escape_string($koneksi, $noDaftarF) . "'";
    }
    $hRows = [];
    $qh = @mysqli_query(
        $koneksi,
        "SELECT hb.*, pm.satuan_tarif, pm.nama_bank, pm.no_rekening, pm.npwp, g.nip AS guru_nip, g.tanda_tangan AS guru_ttd
         FROM bosp_honor_bayar hb
         LEFT JOIN bosp_honor_pembina pm ON pm.id_pembina = hb.id_pembina
         LEFT JOIN guru g ON g.id_guru = pm.id_guru
         WHERE $whereH
         ORDER BY hb.bulan ASC, hb.id_honor ASC"
    );
    if ($qh) while ($rh = mysqli_fetch_assoc($qh)) $hRows[] = $rh;

    $sumK = 0; $sumP = 0; $sumB = 0;
    $tglBayarHdr = date('Y-m-d');
    $sumberHdr = $sumber !== 'Semua' ? $sumber : 'BOSP Reguler';
    $noDaftarHdr = $noDaftarF;
    foreach ($hRows as $hr) {
        $sumK += (int)$hr['jumlah_kotor'];
        $sumP += (int)$hr['potongan_pajak'];
        $sumB += (int)$hr['jumlah_bersih'];
        $tglBayarHdr = (string)$hr['tanggal_bayar'];
        $sumberHdr = (string)$hr['sumber_dana'];
        if ($noDaftarHdr === '') $noDaftarHdr = (string)$hr['no_daftar'];
    }
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>DAFTAR NOMINATIF &amp; TANDA TERIMA HONORARIUM PEMBINA EKSTRAKURIKULER</h1>
      <div class="sub">
        Bulan <?= $bulan > 0 ? bosp_h(bosp_bulan_nama($bulan)) : 'Semua Bulan'; ?> Tahun Anggaran <?= $tahun; ?>
        <?= $noDaftarHdr !== '' ? (' · No: ' . bosp_h($noDaftarHdr)) : ''; ?>
      </div>
    </div>

    <table class="bp-meta">
      <tr>
        <td style="width:125px"><strong>Satuan Pendidikan</strong></td><td style="width:10px">:</td><td><?= bosp_h($kop['kop_baris_3'] ?? 'SDN Ciburayut 01'); ?></td>
        <td style="width:110px"><strong>Sumber Dana</strong></td><td style="width:10px">:</td><td><?= bosp_h($sumberHdr); ?></td>
      </tr>
    </table>

    <table class="bp-tbl">
      <thead>
        <tr>
          <th style="width:26px">No</th>
          <th>Nama Pembina / Penerima</th>
          <th style="width:95px">Ekstrakurikuler</th>
          <th style="width:65px">Volume</th>
          <th style="width:76px">Tarif (Rp)</th>
          <th style="width:82px">Jumlah Kotor</th>
          <th style="width:74px">Pot. PPh 21</th>
          <th style="width:85px">Diterima Bersih</th>
          <th style="width:126px">Tanda Tangan Penerima</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$hRows): ?>
          <tr><td colspan="9" class="ctr" style="padding:20px">Belum ada data pembayaran honor ekskul pada periode ini.</td></tr>
        <?php else: foreach ($hRows as $i => $hr):
            $no = $i + 1;
            $isOdd = ($no % 2 === 1);
            $ttdRel = ltrim((string)($hr['guru_ttd'] ?? ''), '/');
            $ttdUrl = ($showTtd && $ttdRel !== '' && is_file($appRoot . '/' . $ttdRel)) ? ('/absensi_sd/' . $ttdRel) : '';
        ?>
          <tr>
            <td class="ctr"><?= $no; ?></td>
            <td>
              <strong><?= bosp_h($hr['nama_pembina']); ?></strong>
              <?php if (!empty($hr['guru_nip']) && $hr['guru_nip'] !== '-'): ?><div><small>NIP. <?= bosp_h($hr['guru_nip']); ?></small></div><?php endif; ?>
              <?php if (!empty($hr['no_rekening'])): ?><div><small><?= bosp_h(($hr['nama_bank'] ?: 'Bank') . ': ' . $hr['no_rekening']); ?></small></div><?php endif; ?>
            </td>
            <td><?= bosp_h($hr['nama_ekskul']); ?></td>
            <td class="ctr"><?= bosp_h(bosp_pendukung_fmt_qty($hr['jumlah_satuan'])); ?> <?= bosp_h(($hr['satuan_tarif'] ?? 'Pertemuan') === 'Bulan' ? 'bln' : 'pert.'); ?></td>
            <td class="num"><?= number_format((int)$hr['tarif_satuan'], 0, ',', '.'); ?></td>
            <td class="num"><?= number_format((int)$hr['jumlah_kotor'], 0, ',', '.'); ?></td>
            <td class="num"><?= number_format((int)$hr['potongan_pajak'], 0, ',', '.'); ?></td>
            <td class="num"><strong><?= number_format((int)$hr['jumlah_bersih'], 0, ',', '.'); ?></strong></td>
            <td class="zz-cell">
              <div class="zz-wrap <?= $isOdd ? 'left' : 'right'; ?>">
                <?php if ($ttdUrl !== ''): ?>
                  <span><?= $no; ?>.</span><img src="<?= bosp_h($ttdUrl); ?>" alt="TTD">
                <?php else: ?>
                  <span><?= $no; ?>. ....................</span>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="5" style="text-align:right">JUMLAH TOTAL</th>
          <th class="num"><?= bosp_h(bosp_rupiah($sumK)); ?></th>
          <th class="num"><?= bosp_h(bosp_rupiah($sumP)); ?></th>
          <th class="num"><?= bosp_h(bosp_rupiah($sumB)); ?></th>
          <th></th>
        </tr>
      </tfoot>
    </table>

    <div class="bp-box">
      <strong>Terbilang Jumlah Bersih Dibayarkan:</strong> <em><?= bosp_h(bosp_terbilang($sumB)); ?></em>
    </div>

    <div class="bp-sign-2">
      <div>
        <div>Mengetahui / Menyetujui,</div>
        <div><strong>Kepala <?= bosp_h($kop['kop_baris_3'] ?? 'Sekolah'); ?></strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo($tglBayarHdr)); ?></div>
        <div><strong>Lunas Dibayar, Bendahara BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>

<?php
/* ================= 6. DAFTAR HADIR PEMBINA EKSTRAKURIKULER ================= */
elseif ($doc === 'honor_hadir'):
    $whereH = bosp_school_where('', $school_id) . " AND tahun = $tahun" . $srcSqlPlain;
    if ($bulan > 0) $whereH .= " AND bulan = $bulan";
    $hRows = [];
    $qh = @mysqli_query($koneksi, "SELECT * FROM bosp_honor_bayar WHERE $whereH ORDER BY bulan ASC, nama_ekskul ASC, id_honor ASC");
    if ($qh) while ($rh = mysqli_fetch_assoc($qh)) $hRows[] = $rh;

    $flatHadir = [];
    foreach ($hRows as $hr) {
        $dates = json_decode((string)($hr['hadir_dates_json'] ?? '[]'), true);
        if (is_array($dates) && count($dates) > 0) {
            foreach ($dates as $dt) {
                $flatHadir[] = [
                    'tanggal' => (string)$dt,
                    'pembina' => (string)$hr['nama_pembina'],
                    'ekskul'  => (string)$hr['nama_ekskul'],
                ];
            }
        } else {
            $cntBlank = max(1, (int)ceil((float)$hr['jumlah_satuan']));
            for ($k = 1; $k <= $cntBlank; $k++) {
                $flatHadir[] = [
                    'tanggal' => 'Pertemuan ke-' . $k . ' (' . bosp_bulan_nama((int)$hr['bulan']) . ')',
                    'pembina' => (string)$hr['nama_pembina'],
                    'ekskul'  => (string)$hr['nama_ekskul'],
                ];
            }
        }
    }
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>DAFTAR HADIR PEMBINA KEGIATAN EKSTRAKURIKULER</h1>
      <div class="sub">Bulan <?= $bulan > 0 ? bosp_h(bosp_bulan_nama($bulan)) : 'Semua Bulan'; ?> Tahun Anggaran <?= $tahun; ?></div>
    </div>

    <table class="bp-tbl">
      <thead>
        <tr>
          <th style="width:28px">No</th>
          <th style="width:130px">Hari / Tanggal Pertemuan</th>
          <th>Nama Pembina</th>
          <th style="width:115px">Ekstrakurikuler</th>
          <th>Materi / Kegiatan Singkat</th>
          <th style="width:115px">Paraf Pembina</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$flatHadir): ?>
          <tr><td colspan="6" class="ctr" style="padding:20px">Belum ada catatan honor &amp; tanggal hadir pembina ekskul pada periode ini.</td></tr>
        <?php else: foreach ($flatHadir as $i => $fh):
            $isDate = (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $fh['tanggal']);
            $tglDisp = $isDate ? (bosp_hari_indo($fh['tanggal']) . ', ' . bosp_tgl_indo($fh['tanggal'])) : $fh['tanggal'];
        ?>
          <tr>
            <td class="ctr"><?= $i + 1; ?></td>
            <td><?= bosp_h($tglDisp); ?></td>
            <td><strong><?= bosp_h($fh['pembina']); ?></strong></td>
            <td><?= bosp_h($fh['ekskul']); ?></td>
            <td>Latihan / Pembinaan <?= bosp_h($fh['ekskul']); ?></td>
            <td class="zz-cell">
              <div class="zz-wrap <?= (($i + 1) % 2 === 1) ? 'left' : 'right'; ?>">
                <span><?= ($i + 1); ?>. .................</span>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>

    <div class="bp-sign-2">
      <div>
        <div>Mengetahui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo($bulan > 0 ? bosp_pendukung_default_tgl($tahun, $bulan) : date('Y-m-d'))); ?></div>
        <div><strong>Bendahara BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>
<?php
/* ================= 7. FOTO KEGIATAN (GRID 2x2) ================= */
elseif ($doc === 'lampiran_foto'):
    $idLmp = max(0, (int)($_GET['id_lampiran'] ?? 0));
    $lmpRows = [];
    if ($idLmp > 0) {
        $ql = @mysqli_query($koneksi, "SELECT l.*, t.no_bukti FROM bosp_lampiran_kegiatan l LEFT JOIN bosp_transaksi t ON t.id_trx=l.id_trx WHERE l.id_lampiran=$idLmp AND " . bosp_school_where('l', $school_id) . " LIMIT 1");
    } else {
        $bCondL = $bulan > 0 ? " AND l.bulan=$bulan" : "";
        $ql = @mysqli_query($koneksi, "SELECT l.*, t.no_bukti FROM bosp_lampiran_kegiatan l LEFT JOIN bosp_transaksi t ON t.id_trx=l.id_trx WHERE " . bosp_school_where('l', $school_id) . " AND l.jenis='foto' AND l.tahun=$tahun $bCondL $srcSqlLmp ORDER BY l.tanggal ASC, l.id_lampiran ASC");
    }
    if ($ql) while ($r = mysqli_fetch_assoc($ql)) $lmpRows[] = $r;

    if (!$lmpRows): ?>
      <article class="bosp-sheet">
        <?= $renderKop(); ?>
        <div class="bp-title"><h1>DOKUMENTASI FOTO KEGIATAN BOSP</h1></div>
        <div class="empty-sheet">Belum ada dokumentasi foto kegiatan pada periode ini.</div>
      </article>
    <?php else:
      foreach ($lmpRows as $lmp):
          $lid = (int)$lmp['id_lampiran'];
          $fRows = [];
          $qf = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_file WHERE id_lampiran=$lid AND $schWhere ORDER BY urutan ASC, id_file ASC");
          if ($qf) while ($rf = mysqli_fetch_assoc($qf)) $fRows[] = $rf;
          $chunks = $fRows ? array_chunk($fRows, 4) : [[]];
          $totalCh = count($chunks);
          foreach ($chunks as $cIdx => $chunk):
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>DOKUMENTASI FOTO KEGIATAN PENGGUNAAN DANA BOSP</h1>
      <div class="sub">Tahun Anggaran <?= (int)$lmp['tahun']; ?><?= $totalCh > 1 ? (' · Halaman Foto ' . ($cIdx + 1) . ' dari ' . $totalCh) : ''; ?></div>
    </div>
    <table class="bp-meta">
      <tr>
        <td style="width:125px"><strong>Nama Kegiatan</strong></td><td style="width:10px">:</td><td><strong><?= bosp_h($lmp['judul']); ?></strong></td>
        <td style="width:110px"><strong>Tanggal</strong></td><td style="width:10px">:</td><td><?= bosp_h(bosp_hari_indo((string)$lmp['tanggal']) . ', ' . bosp_tgl_indo((string)$lmp['tanggal'])); ?></td>
      </tr>
      <tr>
        <td><strong>Tempat / Lokasi</strong></td><td>:</td><td><?= bosp_h($lmp['tempat'] ?: ($kop['kop_baris_3'] ?? '-')); ?></td>
        <td><strong>Bukti SPJ / Sumber</strong></td><td>:</td><td><?= bosp_h(($lmp['no_bukti'] ? ($lmp['no_bukti'] . ' · ') : '') . $lmp['sumber_dana']); ?></td>
      </tr>
    </table>
    <?php if (!empty($lmp['uraian']) && $cIdx === 0): ?>
      <div class="bp-box"><?= nl2br(bosp_h($lmp['uraian'])); ?></div>
    <?php endif; ?>

    <?php if (!$chunk): ?>
      <div class="empty-sheet">Belum ada foto yang diunggah pada kegiatan ini.</div>
    <?php else: ?>
      <div class="photo-grid-2x2">
        <?php foreach ($chunk as $f):
            $fUrl = (!empty($f['file_path']) && is_file($appRoot . '/' . ltrim((string)$f['file_path'], '/')))
                ? ('/absensi_sd/' . ltrim((string)$f['file_path'], '/')) : '';
        ?>
          <div class="photo-card">
            <?php if ($fUrl !== ''): ?><img src="<?= bosp_h($fUrl); ?>" alt="Foto Kegiatan"><?php endif; ?>
            <div class="photo-cap"><?= bosp_h($f['caption'] ?: $lmp['judul']); ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($cIdx === $totalCh - 1): ?>
      <div class="bp-sign-2">
        <div>
          <div>Mengetahui,</div>
          <div><strong>Kepala Sekolah</strong></div>
          <div class="bp-sign-gap"></div>
          <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
          <div>NIP. <?= bosp_h($kepsekNip); ?></div>
        </div>
        <div style="padding-left:20mm">
          <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo((string)$lmp['tanggal'])); ?></div>
          <div><strong>Bendahara / Pelaksana Kegiatan</strong></div>
          <div class="bp-sign-gap"></div>
          <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
          <div>NIP. <?= bosp_h($bendNip); ?></div>
        </div>
      </div>
    <?php endif; ?>
  </article>
<?php
          endforeach;
      endforeach;
    endif;

/* ================= 8. TEMPELAN NOTA / STRUK NON-SIPLAH ================= */
elseif ($doc === 'lampiran_struk'):
    $idLmp = max(0, (int)($_GET['id_lampiran'] ?? 0));
    $lmpRows = [];
    if ($idLmp > 0) {
        $ql = @mysqli_query($koneksi, "SELECT l.*, t.no_bukti FROM bosp_lampiran_kegiatan l LEFT JOIN bosp_transaksi t ON t.id_trx=l.id_trx WHERE l.id_lampiran=$idLmp AND " . bosp_school_where('l', $school_id) . " LIMIT 1");
    } else {
        $bCondL = $bulan > 0 ? " AND l.bulan=$bulan" : "";
        $ql = @mysqli_query($koneksi, "SELECT l.*, t.no_bukti FROM bosp_lampiran_kegiatan l LEFT JOIN bosp_transaksi t ON t.id_trx=l.id_trx WHERE " . bosp_school_where('l', $school_id) . " AND l.jenis='struk' AND l.tahun=$tahun $bCondL $srcSqlLmp ORDER BY l.tanggal ASC, l.id_lampiran ASC");
    }
    if ($ql) while ($r = mysqli_fetch_assoc($ql)) $lmpRows[] = $r;

    $flatStruk = [];
    $firstMetaLay = '2';
    foreach ($lmpRows as $idxL => $lmp) {
        $lid = (int)$lmp['id_lampiran'];
        if ($idxL === 0 && !empty($lmp['meta_json'])) {
            $mj = json_decode((string)$lmp['meta_json'], true);
            if (!empty($mj['layout_cetak']) && in_array($mj['layout_cetak'], ['2', '4'], true)) {
                $firstMetaLay = (string)$mj['layout_cetak'];
            }
        }
        $qf = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_file WHERE id_lampiran=$lid AND $schWhere ORDER BY urutan ASC, id_file ASC");
        if ($qf) {
            while ($rf = mysqli_fetch_assoc($qf)) {
                $flatStruk[] = [
                    'file_path' => (string)$rf['file_path'],
                    'caption'   => (string)$rf['caption'],
                    'judul'     => (string)$lmp['judul'],
                    'toko'      => (string)($lmp['toko_nama'] ?: '-'),
                    'tanggal'   => (string)$lmp['tanggal'],
                    'nominal'   => (int)$lmp['nominal'],
                    'nomor'     => (string)($lmp['nomor_dok'] ?: $lmp['no_bukti'] ?: '-'),
                ];
            }
        }
    }
    $perPage = ($strukLayout ?: $firstMetaLay) === '4' ? 4 : 2;
    $chunks = $flatStruk ? array_chunk($flatStruk, $perPage) : [[]];
    $totalCh = count($chunks);
    foreach ($chunks as $cIdx => $chunk):
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>TEMPELAN BUKTI NOTA / STRUK PEMBELIAN NON-SIPLAH</h1>
      <div class="sub">Tahun Anggaran <?= $tahun; ?><?= $bulan > 0 ? (' · ' . bosp_h(bosp_bulan_nama($bulan))) : ''; ?> (Format <?= $perPage; ?> Struk / Halaman<?= $totalCh > 1 ? (' · Hal ' . ($cIdx + 1) . '/' . $totalCh) : ''; ?>)</div>
    </div>

    <?php if (!$chunk): ?>
      <div class="empty-sheet">Belum ada gambar struk / nota non-SIPLah untuk dicetak pada periode ini.</div>
    <?php else: ?>
      <div class="<?= $perPage === 4 ? 'struk-grid-4' : 'struk-grid-2'; ?>">
        <?php foreach ($chunk as $stItem):
            $sUrl = is_file($appRoot . '/' . ltrim($stItem['file_path'], '/')) ? ('/absensi_sd/' . ltrim($stItem['file_path'], '/')) : '';
        ?>
          <div class="<?= $perPage === 4 ? 'struk-card-4' : 'struk-card-2'; ?>">
            <?php if ($sUrl !== ''): ?><img src="<?= bosp_h($sUrl); ?>" alt="Struk"><?php endif; ?>
            <div class="struk-meta">
              <div><strong><?= bosp_h($stItem['judul']); ?></strong></div>
              <div>Toko: <?= bosp_h($stItem['toko']); ?> · Tgl: <?= bosp_h(bosp_tgl_indo($stItem['tanggal'])); ?></div>
              <div>No. Bukti: <?= bosp_h($stItem['nomor']); ?><?= $stItem['nominal'] > 0 ? (' · <strong>' . bosp_h(bosp_rupiah($stItem['nominal'])) . '</strong>') : ''; ?></div>
              <?php if ($stItem['caption'] !== ''): ?><div><em><?= bosp_h($stItem['caption']); ?></em></div><?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($cIdx === $totalCh - 1): ?>
      <div class="bp-sign-2">
        <div>
          <div>Mengetahui,</div>
          <div><strong>Kepala Sekolah</strong></div>
          <div class="bp-sign-gap"></div>
          <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
          <div>NIP. <?= bosp_h($kepsekNip); ?></div>
        </div>
        <div style="padding-left:20mm">
          <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo($bulan > 0 ? bosp_pendukung_default_tgl($tahun, $bulan) : date('Y-m-d'))); ?></div>
          <div><strong>Bendahara BOSP</strong></div>
          <div class="bp-sign-gap"></div>
          <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
          <div>NIP. <?= bosp_h($bendNip); ?></div>
        </div>
      </div>
    <?php endif; ?>
  </article>
<?php
    endforeach;

/* ================= 9. PAKET RAPAT (UNDANGAN, DAFTAR HADIR, NOTULEN, 3-IN-1) ================= */
elseif (in_array($doc, ['rapat_undangan', 'rapat_hadir', 'rapat_notulen', 'rapat_paket'], true)):
    $idLmp = max(0, (int)($_GET['id_lampiran'] ?? 0));
    $lmp = null;
    if ($idLmp > 0) {
        $ql = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_kegiatan WHERE id_lampiran=$idLmp AND $schWhere LIMIT 1");
    } else {
        $ql = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_kegiatan WHERE $schWhere AND jenis='rapat' AND tahun=$tahun $srcSqlPlain ORDER BY tanggal DESC, id_lampiran DESC LIMIT 1");
    }
    if ($ql) $lmp = mysqli_fetch_assoc($ql) ?: null;

    if (!$lmp): ?>
      <article class="bosp-sheet">
        <?= $renderKop(); ?>
        <div class="bp-title"><h1>DOKUMEN RAPAT DINAS SEKOLAH</h1></div>
        <div class="empty-sheet">Belum ada data rapat yang tersimpan.</div>
      </article>
    <?php else:
      $lid = (int)$lmp['id_lampiran'];
      $metaR = !empty($lmp['meta_json']) ? (json_decode((string)$lmp['meta_json'], true) ?: []) : [];
      $peserta = [];
      $qp = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_personel WHERE id_lampiran=$lid AND $schWhere AND peran='peserta_rapat' ORDER BY urutan ASC, id_personel ASC");
      if ($qp) while ($rp = mysqli_fetch_assoc($qp)) $peserta[] = $rp;

      $pimpinanR = trim((string)($metaR['pimpinan_rapat'] ?? '')) ?: $kepsekNama;
      $notulisR  = trim((string)($metaR['notulis'] ?? '')) ?: $opNama;

      $renderUndangan = static function () use ($lmp, $metaR, $renderKop, $tempatTtd, $kepsekNama, $kepsekNip, $kop): void {
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:14px;margin:10px 0 14px;font-size:10.5pt">
      <table style="border-collapse:collapse">
        <tr><td style="width:22mm">Nomor</td><td style="width:4mm">:</td><td><?= bosp_h($lmp['nomor_dok'] ?: '-'); ?></td></tr>
        <tr><td>Lampiran</td><td>:</td><td><?= bosp_h($metaR['lampiran_ket'] ?? '-'); ?></td></tr>
        <tr><td>Perihal</td><td>:</td><td><strong>Undangan <?= bosp_h($lmp['judul']); ?></strong></td></tr>
      </table>
      <div style="width:45%">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo((string)$lmp['tanggal'])); ?></div>
        <div style="margin-top:6px">Kepada Yth.</div>
        <div><strong>Bapak/Ibu Dewan Guru, Staf &amp; Komite Sekolah</strong></div>
        <div>di Tempat</div>
      </div>
    </div>

    <p class="bp-p"><em>Assalamu'alaikum Wr. Wb. / Salam Sejahtera.</em></p>
    <p class="bp-p">Dengan hormat, mengharap kehadiran Bapak/Ibu pada rapat dinas <strong><?= bosp_h($kop['kop_baris_3'] ?? 'Sekolah'); ?></strong> yang insyaAllah akan dilaksanakan pada:</p>

    <table class="bp-meta" style="margin-left:10mm;width:calc(100% - 10mm)">
      <tr><td style="width:36mm">Hari / Tanggal</td><td style="width:4mm">:</td><td><strong><?= bosp_h(bosp_hari_indo((string)$lmp['tanggal']) . ', ' . bosp_tgl_indo((string)$lmp['tanggal'])); ?></strong></td></tr>
      <tr><td>Waktu</td><td>:</td><td><?= bosp_h($lmp['waktu'] ?: '08.00 WIB - Selesai'); ?></td></tr>
      <tr><td>Tempat</td><td>:</td><td><?= bosp_h($lmp['tempat'] ?: ($kop['kop_baris_3'] ?? 'Sekolah')); ?></td></tr>
      <tr><td>Acara / Agenda</td><td>:</td><td><strong><?= bosp_h($lmp['judul']); ?></strong><?php if (!empty($lmp['uraian'])): ?><div style="margin-top:3px;white-space:pre-line"><?= bosp_h($lmp['uraian']); ?></div><?php endif; ?></td></tr>
    </table>

    <p class="bp-p" style="margin-top:10px">Mengingat pentingnya acara tersebut, dimohon kehadiran Bapak/Ibu tepat pada waktunya. Atas perhatian dan kehadirannya diucapkan terima kasih.</p>

    <div class="bp-sign-2" style="margin-top:22px">
      <div></div>
      <div style="padding-left:16mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo((string)$lmp['tanggal'])); ?></div>
        <div><strong>Kepala <?= bosp_h($kop['kop_baris_3'] ?? 'Sekolah'); ?></strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
    </div>
  </article>
<?php
      };

      $renderHadirRapat = static function () use ($lmp, $peserta, $renderKop, $tempatTtd, $kepsekNama, $kepsekNip, $pimpinanR): void {
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>DAFTAR HADIR RAPAT DINAS SEKOLAH</h1>
      <div class="sub"><?= bosp_h($lmp['judul']); ?></div>
    </div>
    <table class="bp-meta">
      <tr>
        <td style="width:110px"><strong>Hari / Tanggal</strong></td><td style="width:8px">:</td><td><?= bosp_h(bosp_hari_indo((string)$lmp['tanggal']) . ', ' . bosp_tgl_indo((string)$lmp['tanggal'])); ?></td>
        <td style="width:80px"><strong>Waktu</strong></td><td style="width:8px">:</td><td><?= bosp_h($lmp['waktu'] ?: '08.00 WIB - Selesai'); ?></td>
      </tr>
      <tr>
        <td><strong>Tempat</strong></td><td>:</td><td><?= bosp_h($lmp['tempat'] ?: '-'); ?></td>
        <td><strong>Pimpinan</strong></td><td>:</td><td><?= bosp_h($pimpinanR); ?></td>
      </tr>
    </table>

    <table class="bp-tbl">
      <thead>
        <tr>
          <th style="width:28px">No</th>
          <th>Nama Lengkap Peserta</th>
          <th style="width:165px">Jabatan / Unsur</th>
          <th style="width:135px">Tanda Tangan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$peserta): ?>
          <?php for ($k = 1; $k <= 10; $k++): ?>
            <tr>
              <td class="ctr"><?= $k; ?></td><td></td><td></td>
              <td class="zz-cell"><div class="zz-wrap <?= $k % 2 === 1 ? 'left' : 'right'; ?>"><span><?= $k; ?>. ...............</span></div></td>
            </tr>
          <?php endfor; ?>
        <?php else: foreach ($peserta as $i => $ps): $no = $i + 1; ?>
          <tr>
            <td class="ctr"><?= $no; ?></td>
            <td><strong><?= bosp_h($ps['nama']); ?></strong><?php if (!empty($ps['nip_nik']) && $ps['nip_nik'] !== '-'): ?><div><small>NIP. <?= bosp_h($ps['nip_nik']); ?></small></div><?php endif; ?></td>
            <td><?= bosp_h($ps['jabatan'] ?: 'Peserta'); ?></td>
            <td class="zz-cell">
              <div class="zz-wrap <?= $no % 2 === 1 ? 'left' : 'right'; ?>"><span><?= $no; ?>. ...................</span></div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>

    <div class="bp-sign-2">
      <div></div>
      <div style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo((string)$lmp['tanggal'])); ?></div>
        <div><strong>Kepala Sekolah / Pimpinan Rapat</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
    </div>
  </article>
<?php
      };

      $renderNotulen = static function () use ($lmp, $peserta, $renderKop, $tempatTtd, $kepsekNama, $kepsekNip, $pimpinanR, $notulisR): void {
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>NOTULEN RAPAT</h1>
      <div class="sub"><?= bosp_h($lmp['judul']); ?></div>
    </div>
    <table class="bp-meta">
      <tr><td style="width:130px"><strong>Hari / Tanggal</strong></td><td style="width:8px">:</td><td><?= bosp_h(bosp_hari_indo((string)$lmp['tanggal']) . ', ' . bosp_tgl_indo((string)$lmp['tanggal'])); ?></td></tr>
      <tr><td><strong>Waktu &amp; Tempat</strong></td><td>:</td><td><?= bosp_h(($lmp['waktu'] ?: '08.00 WIB') . ' · ' . ($lmp['tempat'] ?: '-')); ?></td></tr>
      <tr><td><strong>Pimpinan Rapat</strong></td><td>:</td><td><?= bosp_h($pimpinanR); ?></td></tr>
      <tr><td><strong>Notulis / Sekretaris</strong></td><td>:</td><td><?= bosp_h($notulisR); ?> · (Jumlah Peserta Hadir: <?= count($peserta); ?> orang)</td></tr>
    </table>

    <div class="bp-box" style="background:#fff">
      <div style="font-weight:700;text-decoration:underline;margin-bottom:5px">A. AGENDA / POKOK BAHASAN RAPAT</div>
      <div style="white-space:pre-line;min-height:24mm"><?= bosp_h($lmp['uraian'] ?: ('Pembahasan ' . $lmp['judul'])); ?></div>
    </div>

    <div class="bp-box" style="background:#fff;margin-top:10px">
      <div style="font-weight:700;text-decoration:underline;margin-bottom:5px">B. HASIL PEMBAHASAN &amp; KEPUTUSAN RAPAT</div>
      <div style="white-space:pre-line;min-height:75mm"><?= bosp_h($lmp['hasil_notulen'] ?: '1. Seluruh peserta menyepakati pelaksanaan kegiatan sesuai RKAS yang ditetapkan.' . "\n" . '2. Pertanggungjawaban keuangan dan bukti fisik dilengkapi tepat waktu.'); ?></div>
    </div>

    <div class="bp-sign-2" style="margin-top:20px">
      <div>
        <div>Mengetahui / Mengesahkan,</div>
        <div><strong>Kepala Sekolah / Pimpinan Rapat</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo((string)$lmp['tanggal'])); ?></div>
        <div><strong>Notulis Rapat</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($notulisR); ?></u></strong></div>
        <div>Sekretaris / Notulis</div>
      </div>
    </div>
  </article>
<?php
      };

      if ($doc === 'rapat_undangan') $renderUndangan();
      elseif ($doc === 'rapat_hadir') $renderHadirRapat();
      elseif ($doc === 'rapat_notulen') $renderNotulen();
      else {
          $renderUndangan();
          $renderHadirRapat();
          $renderNotulen();
      }
    endif;

/* ================= 10. PEMELIHARAAN RINGAN (0%-50%-100%, UPAH TUKANG, KTP, PAKET) ================= */
elseif (in_array($doc, ['pemeliharaan_foto', 'pemeliharaan_tukang', 'pemeliharaan_ktp', 'pemeliharaan_paket'], true)):
    $idLmp = max(0, (int)($_GET['id_lampiran'] ?? 0));
    $lmp = null;
    if ($idLmp > 0) {
        $ql = @mysqli_query($koneksi, "SELECT l.*, t.no_bukti FROM bosp_lampiran_kegiatan l LEFT JOIN bosp_transaksi t ON t.id_trx=l.id_trx WHERE l.id_lampiran=$idLmp AND " . bosp_school_where('l', $school_id) . " LIMIT 1");
    } else {
        $ql = @mysqli_query($koneksi, "SELECT l.*, t.no_bukti FROM bosp_lampiran_kegiatan l LEFT JOIN bosp_transaksi t ON t.id_trx=l.id_trx WHERE " . bosp_school_where('l', $school_id) . " AND l.jenis='pemeliharaan' AND l.tahun=$tahun $srcSqlLmp ORDER BY l.tanggal DESC, l.id_lampiran DESC LIMIT 1");
    }
    if ($ql) $lmp = mysqli_fetch_assoc($ql) ?: null;

    if (!$lmp): ?>
      <article class="bosp-sheet">
        <?= $renderKop(); ?>
        <div class="bp-title"><h1>DOKUMEN PEMELIHARAAN SARANA SEKOLAH</h1></div>
        <div class="empty-sheet">Belum ada data pekerjaan pemeliharaan yang tersimpan.</div>
      </article>
    <?php else:
      $lid = (int)$lmp['id_lampiran'];
      $slots = ['sebelum_0' => [], 'proses_50' => [], 'selesai_100' => []];
      $qf = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_file WHERE id_lampiran=$lid AND $schWhere ORDER BY urutan ASC, id_file ASC");
      if ($qf) {
          while ($rf = mysqli_fetch_assoc($qf)) {
              $sl = (string)($rf['slot_label'] ?? 'sebelum_0');
              if (isset($slots[$sl])) $slots[$sl][] = $rf;
          }
      }
      $tukangs = [];
      $qp = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_personel WHERE id_lampiran=$lid AND $schWhere AND peran='tukang' ORDER BY urutan ASC, id_personel ASC");
      if ($qp) while ($rp = mysqli_fetch_assoc($qp)) $tukangs[] = $rp;

      $tglRange = bosp_tgl_indo((string)$lmp['tanggal']) . (!empty($lmp['tanggal_selesai']) && $lmp['tanggal_selesai'] !== $lmp['tanggal'] ? (' s.d. ' . bosp_tgl_indo((string)$lmp['tanggal_selesai'])) : '');

      $renderPemFoto = static function () use ($lmp, $slots, $tglRange, $renderKop, $appRoot, $tempatTtd, $kepsekNama, $kepsekNip, $bendNama, $bendNip, $kop): void {
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>DOKUMENTASI PROGRES PEMELIHARAAN RINGAN (0% – 50% – 100%)</h1>
      <div class="sub"><?= bosp_h($lmp['judul']); ?></div>
    </div>
    <table class="bp-meta">
      <tr><td style="width:130px"><strong>Nama Pekerjaan</strong></td><td style="width:8px">:</td><td><strong><?= bosp_h($lmp['judul']); ?></strong></td></tr>
      <tr><td><strong>Lokasi Pekerjaan</strong></td><td>:</td><td><?= bosp_h($lmp['tempat'] ?: ($kop['kop_baris_3'] ?? '-')); ?></td></tr>
      <tr><td><strong>Tanggal Pelaksanaan</strong></td><td>:</td><td><?= bosp_h($tglRange); ?> · Sumber: <?= bosp_h($lmp['sumber_dana']); ?><?= !empty($lmp['no_bukti']) ? (' · SPJ ' . bosp_h($lmp['no_bukti'])) : ''; ?></td></tr>
    </table>
    <?php if (!empty($lmp['uraian'])): ?>
      <div class="bp-box"><?= nl2br(bosp_h($lmp['uraian'])); ?></div>
    <?php endif; ?>

    <div class="pem-3col">
      <?php foreach (['sebelum_0' => 'SEBELUM (0%)', 'proses_50' => 'PROSES PENGERJAAN (50%)', 'selesai_100' => 'SELESAI (100%)'] as $sk => $sTitle):
          $sFiles = $slots[$sk];
      ?>
        <div class="pem-stage">
          <div class="pem-stage-hd"><?= $sTitle; ?></div>
          <?php if (!$sFiles): ?>
            <div style="height:56mm;display:flex;align-items:center;justify-content:center;color:#94a3b8;font-size:9pt">Belum ada foto</div>
          <?php else: foreach ($sFiles as $sf):
              $u = is_file($appRoot . '/' . ltrim((string)$sf['file_path'], '/')) ? ('/absensi_sd/' . ltrim((string)$sf['file_path'], '/')) : '';
          ?>
            <?php if ($u !== ''): ?><img src="<?= bosp_h($u); ?>" alt="<?= bosp_h($sTitle); ?>"><?php endif; ?>
            <?php if (!empty($sf['caption'])): ?><div style="font-size:8.2pt;text-align:center;margin-bottom:4px"><?= bosp_h($sf['caption']); ?></div><?php endif; ?>
          <?php endforeach; endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="bp-sign-2">
      <div>
        <div>Mengetahui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo((string)($lmp['tanggal_selesai'] ?: $lmp['tanggal']))); ?></div>
        <div><strong>Bendahara / Penanggung Jawab</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>
<?php
      };

      $renderPemTukang = static function () use ($lmp, $tukangs, $tglRange, $renderKop, $tempatTtd, $kepsekNama, $kepsekNip, $bendNama, $bendNip): void {
          $sumUpah = 0;
          foreach ($tukangs as $tk) $sumUpah += (int)$tk['total_upah'];
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>DAFTAR HADIR &amp; TANDA TERIMA UPAH PEKERJA / TUKANG</h1>
      <div class="sub"><?= bosp_h($lmp['judul']); ?> · Periode <?= bosp_h($tglRange); ?></div>
    </div>

    <table class="bp-meta">
      <tr><td style="width:120px"><strong>Lokasi</strong></td><td style="width:8px">:</td><td><?= bosp_h($lmp['tempat'] ?: '-'); ?></td></tr>
      <tr><td><strong>Sumber Dana</strong></td><td>:</td><td><?= bosp_h($lmp['sumber_dana']); ?><?= !empty($lmp['no_bukti']) ? (' · Bukti SPJ ' . bosp_h($lmp['no_bukti'])) : ''; ?></td></tr>
    </table>

    <table class="bp-tbl">
      <thead>
        <tr>
          <th style="width:28px">No</th>
          <th>Nama Pekerja &amp; NIK</th>
          <th style="width:105px">Tugas / Jabatan</th>
          <th style="width:65px">Jml Hari</th>
          <th style="width:88px">Upah/Hari (Rp)</th>
          <th style="width:98px">Jumlah Diterima</th>
          <th style="width:128px">Tanda Tangan Penerima</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$tukangs): ?>
          <tr><td colspan="7" class="ctr" style="padding:18px">Belum ada daftar tukang yang diinput pada pekerjaan ini.</td></tr>
        <?php else: foreach ($tukangs as $i => $tk): $no = $i + 1; ?>
          <tr>
            <td class="ctr"><?= $no; ?></td>
            <td>
              <strong><?= bosp_h($tk['nama']); ?></strong>
              <?php if (!empty($tk['nip_nik'])): ?><div><small>NIK: <?= bosp_h($tk['nip_nik']); ?></small></div><?php endif; ?>
            </td>
            <td><?= bosp_h($tk['jabatan'] ?: 'Tukang'); ?></td>
            <td class="ctr"><?= bosp_h(bosp_pendukung_fmt_qty($tk['jumlah_hari'])); ?> hr</td>
            <td class="num"><?= number_format((int)$tk['upah_harian'], 0, ',', '.'); ?></td>
            <td class="num"><strong><?= number_format((int)$tk['total_upah'], 0, ',', '.'); ?></strong></td>
            <td class="zz-cell">
              <div class="zz-wrap <?= $no % 2 === 1 ? 'left' : 'right'; ?>"><span><?= $no; ?>. ...................</span></div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="5" style="text-align:right">TOTAL UPAH DIBAYARKAN</th>
          <th class="num"><?= bosp_h(bosp_rupiah($sumUpah)); ?></th>
          <th></th>
        </tr>
      </tfoot>
    </table>

    <div class="bp-box"><strong>Terbilang:</strong> <em><?= bosp_h(bosp_terbilang($sumUpah)); ?></em></div>

    <div class="bp-sign-2">
      <div>
        <div>Mengetahui / Menyetujui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo((string)($lmp['tanggal_selesai'] ?: $lmp['tanggal']))); ?></div>
        <div><strong>Lunas Dibayar, Bendahara BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>
<?php
      };

      $renderPemKtp = static function () use ($lmp, $tukangs, $renderKop, $appRoot, $useWatermark): void {
          $ktpRows = array_values(array_filter($tukangs, static function ($tk) {
              return !empty($tk['ktp_file_path']);
          }));
          $chunks = $ktpRows ? array_chunk($ktpRows, 4) : [[]];
          foreach ($chunks as $chunk):
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>LAMPIRAN IDENTITAS (FOTO / SCAN KTP) PEKERJA PEMELIHARAAN</h1>
      <div class="sub"><?= bosp_h($lmp['judul']); ?></div>
    </div>

    <?php if (!$chunk): ?>
      <div class="empty-sheet">Belum ada foto/scan KTP tukang yang diunggah untuk pekerjaan ini.</div>
    <?php else: ?>
      <div class="ktp-grid">
        <?php foreach ($chunk as $tk):
            $u = is_file($appRoot . '/' . ltrim((string)$tk['ktp_file_path'], '/')) ? ('/absensi_sd/' . ltrim((string)$tk['ktp_file_path'], '/')) : '';
        ?>
          <div class="ktp-card">
            <div class="ktp-img-box">
              <?php if ($u !== ''): ?><img src="<?= bosp_h($u); ?>" alt="KTP Pekerja"><?php endif; ?>
              <?php if ($useWatermark): ?><div class="ktp-wm">UNTUK KEPERLUAN SPJ BOSP</div><?php endif; ?>
            </div>
            <div class="struk-meta">
              <strong><?= bosp_h($tk['nama']); ?></strong> (<?= bosp_h($tk['jabatan'] ?: 'Tukang'); ?>)
              <div>NIK: <?= bosp_h($tk['nip_nik'] ?: '-'); ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </article>
<?php
          endforeach;
      };

      if ($doc === 'pemeliharaan_foto') $renderPemFoto();
      elseif ($doc === 'pemeliharaan_tukang') $renderPemTukang();
      elseif ($doc === 'pemeliharaan_ktp') $renderPemKtp();
      else {
          $renderPemFoto();
          $renderPemTukang();
          $renderPemKtp();
      }
    endif;

/* ================= 11. SURAT TUGAS, SPPD & LAPORAN HASIL ================= */
elseif (in_array($doc, ['sppd_surat_tugas', 'sppd_lembar', 'sppd_laporan', 'sppd_paket'], true)):
    $idLmp = max(0, (int)($_GET['id_lampiran'] ?? 0));
    $lmp = null;
    if ($idLmp > 0) {
        $ql = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_kegiatan WHERE id_lampiran=$idLmp AND $schWhere LIMIT 1");
    } else {
        $ql = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_kegiatan WHERE $schWhere AND jenis='sppd' AND tahun=$tahun $srcSqlPlain ORDER BY tanggal DESC, id_lampiran DESC LIMIT 1");
    }
    if ($ql) $lmp = mysqli_fetch_assoc($ql) ?: null;

    if (!$lmp): ?>
      <article class="bosp-sheet">
        <?= $renderKop(); ?>
        <div class="bp-title"><h1>SURAT TUGAS &amp; SPPD</h1></div>
        <div class="empty-sheet">Belum ada data Surat Tugas &amp; SPPD yang tersimpan.</div>
      </article>
    <?php else:
      $lid = (int)$lmp['id_lampiran'];
      $metaS = !empty($lmp['meta_json']) ? (json_decode((string)$lmp['meta_json'], true) ?: []) : [];
      $pelaksana = [];
      $qp = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_personel WHERE id_lampiran=$lid AND $schWhere AND peran='pelaksana_sppd' ORDER BY urutan ASC, id_personel ASC");
      if ($qp) while ($rp = mysqli_fetch_assoc($qp)) $pelaksana[] = $rp;

      $tglBerangkat = (string)$lmp['tanggal'];
      $tglKembali   = (string)($lmp['tanggal_selesai'] ?: $lmp['tanggal']);
      $lamaHari     = bosp_pendukung_calc_lama_sppd($tglBerangkat, $tglKembali);
      $noSt         = trim((string)($lmp['nomor_dok'] ?: '-'));
      $noSppd       = trim((string)($metaS['no_sppd'] ?? str_replace('-ST/', '-SPPD/', $noSt)));
      $asalTempat   = trim((string)($metaS['berangkat_dari'] ?? ($kop['kop_baris_3'] ?? 'SDN Ciburayut 01')));
      $pejabatPerintah = trim((string)($metaS['pejabat_perintah'] ?? '')) ?: $kepsekNama;
      $pelUtama = $pelaksana[0] ?? ['nama' => $bendNama, 'nip_nik' => $bendNip, 'jabatan' => 'Guru / Staf Sekolah'];

      $renderSt = static function () use ($lmp, $pelaksana, $noSt, $tglBerangkat, $tglKembali, $lamaHari, $renderKop, $tempatTtd, $kepsekNama, $kepsekNip, $kop): void {
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>SURAT PERINTAH TUGAS</h1>
      <div class="sub">Nomor: <?= bosp_h($noSt); ?></div>
    </div>

    <p class="bp-p">Yang bertanda tangan di bawah ini Kepala <strong><?= bosp_h($kop['kop_baris_3'] ?? 'SDN Ciburayut 01'); ?></strong>, dengan ini memberikan tugas kepada:</p>

    <table class="bp-tbl">
      <thead><tr><th style="width:28px">No</th><th>Nama Pegawai</th><th style="width:155px">NIP / NIK</th><th>Jabatan</th></tr></thead>
      <tbody>
        <?php if (!$pelaksana): ?>
          <tr><td class="ctr">1</td><td>______________________</td><td>________________</td><td>________________</td></tr>
        <?php else: foreach ($pelaksana as $i => $pl): ?>
          <tr>
            <td class="ctr"><?= $i + 1; ?></td>
            <td><strong><?= bosp_h($pl['nama']); ?></strong></td>
            <td><?= bosp_h($pl['nip_nik'] ?: '-'); ?></td>
            <td><?= bosp_h($pl['jabatan'] ?: 'Guru / Staf'); ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>

    <table class="bp-meta" style="margin-top:8px">
      <tr><td style="width:42mm"><strong>Untuk / Maksud Tugas</strong></td><td style="width:5mm">:</td><td><strong><?= bosp_h($lmp['judul']); ?></strong></td></tr>
      <tr><td><strong>Tempat Tujuan</strong></td><td>:</td><td><?= bosp_h($lmp['tempat'] ?: '-'); ?></td></tr>
      <tr><td><strong>Hari / Tanggal</strong></td><td>:</td><td><?= bosp_h(bosp_hari_indo($tglBerangkat) . ', ' . bosp_tgl_indo($tglBerangkat)); ?><?= $tglKembali !== $tglBerangkat ? (' s.d. ' . bosp_h(bosp_tgl_indo($tglKembali))) : ''; ?> (<?= $lamaHari; ?> hari)</td></tr>
      <tr><td><strong>Alat Transportasi</strong></td><td>:</td><td><?= bosp_h($lmp['kendaraan'] ?: 'Kendaraan Umum'); ?></td></tr>
    </table>

    <p class="bp-p" style="margin-top:10px">Demikian Surat Tugas ini dibuat untuk dilaksanakan dengan penuh tanggung jawab dan menyampaikan laporan setelah selesai melaksanakan tugas.</p>

    <div class="bp-sign-2" style="margin-top:20px">
      <div></div>
      <div style="padding-left:18mm">
        <div>Dikeluarkan di <?= bosp_h($tempatTtd); ?></div>
        <div>Pada tanggal <?= bosp_h(bosp_tgl_indo($tglBerangkat)); ?></div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
    </div>
  </article>
<?php
      };

      $renderLembarSppd = static function () use ($lmp, $pelaksana, $pelUtama, $noSppd, $asalTempat, $pejabatPerintah, $tglBerangkat, $tglKembali, $lamaHari, $renderKop, $tempatTtd, $kepsekNama, $kepsekNip): void {
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div style="display:flex;justify-content:flex-end;font-size:9pt;margin-bottom:4px">
      <table><tr><td>Nomor SPPD</td><td>: <?= bosp_h($noSppd); ?></td></tr><tr><td>Lembar ke</td><td>: 1 (Satu)</td></tr></table>
    </div>
    <div class="bp-title" style="margin-top:2px"><h1>SURAT PERJALANAN DINAS (SPPD)</h1></div>

    <table class="bp-tbl" style="font-size:9.3pt">
      <tbody>
        <tr><td class="ctr" style="width:24px">1</td><td style="width:185px">Pejabat yang memberi perintah</td><td colspan="2"><strong><?= bosp_h($pejabatPerintah); ?></strong></td></tr>
        <tr><td class="ctr">2</td><td>Nama / NIP Pegawai yang melaksanakan</td><td colspan="2"><strong><?= bosp_h($pelUtama['nama']); ?></strong><?= !empty($pelUtama['nip_nik']) ? (' (NIP. ' . bosp_h($pelUtama['nip_nik']) . ')') : ''; ?></td></tr>
        <tr><td class="ctr">3</td><td>a. Jabatan / Instansi<br>b. Pengikut / Anggota</td><td colspan="2">a. <?= bosp_h($pelUtama['jabatan'] ?: 'Guru / Staf Sekolah'); ?><br>b. <?= count($pelaksana) > 1 ? bosp_h(implode(', ', array_map(static function ($x) { return $x['nama']; }, array_slice($pelaksana, 1)))) : '-'; ?></td></tr>
        <tr><td class="ctr">4</td><td>Maksud Perjalanan Dinas</td><td colspan="2"><strong><?= bosp_h($lmp['judul']); ?></strong></td></tr>
        <tr><td class="ctr">5</td><td>Alat Angkutan yang dipergunakan</td><td colspan="2"><?= bosp_h($lmp['kendaraan'] ?: 'Kendaraan Umum / Pribadi'); ?></td></tr>
        <tr><td class="ctr">6</td><td>a. Tempat Berangkat<br>b. Tempat Tujuan</td><td colspan="2">a. <?= bosp_h($asalTempat); ?><br>b. <strong><?= bosp_h($lmp['tempat'] ?: '-'); ?></strong></td></tr>
        <tr><td class="ctr">7</td><td>a. Lamanya Perjalanan Dinas<br>b. Tanggal Berangkat<br>c. Tanggal Harus Kembali</td><td colspan="2">a. <?= $lamaHari; ?> (<?= bosp_h(trim(bosp_terbilang_words($lamaHari))); ?>) hari<br>b. <?= bosp_h(bosp_tgl_indo($tglBerangkat)); ?><br>c. <?= bosp_h(bosp_tgl_indo($tglKembali)); ?></td></tr>
        <tr><td class="ctr">8</td><td>Pembebanan Anggaran</td><td colspan="2">Dana <?= bosp_h($lmp['sumber_dana']); ?> Tahun Anggaran <?= (int)$lmp['tahun']; ?></td></tr>
      </tbody>
    </table>

    <table class="bp-tbl" style="font-size:8.7pt;margin-top:8px">
      <tbody>
        <tr>
          <td style="width:50%;vertical-align:top">
            <div><strong>I. Berangkat dari:</strong> <?= bosp_h($asalTempat); ?></div>
            <div>Pada tanggal: <?= bosp_h(bosp_tgl_indo($tglBerangkat)); ?></div>
            <div><strong>Kepala Sekolah,</strong></div>
            <div style="height:14mm"></div>
            <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong><br>NIP. <?= bosp_h($kepsekNip); ?></div>
          </td>
          <td style="width:50%;vertical-align:top">
            <div><strong>II. Tiba di:</strong> <?= bosp_h($lmp['tempat'] ?: 'Tempat Tujuan'); ?></div>
            <div>Pada tanggal: <?= bosp_h(bosp_tgl_indo($tglBerangkat)); ?></div>
            <div><strong>Pejabat / Panitia Penerima,</strong></div>
            <div style="height:14mm"></div>
            <div>(..........................................)<br>NIP. ..................................</div>
          </td>
        </tr>
        <tr>
          <td style="vertical-align:top">
            <div><strong>III. Berangkat kembali dari:</strong> <?= bosp_h($lmp['tempat'] ?: 'Tempat Tujuan'); ?></div>
            <div>Pada tanggal: <?= bosp_h(bosp_tgl_indo($tglKembali)); ?></div>
            <div><strong>Pejabat / Panitia,</strong></div>
            <div style="height:14mm"></div>
            <div>(..........................................)<br>NIP. ..................................</div>
          </td>
          <td style="vertical-align:top">
            <div><strong>IV. Tiba kembali di:</strong> <?= bosp_h($asalTempat); ?></div>
            <div>Pada tanggal: <?= bosp_h(bosp_tgl_indo($tglKembali)); ?></div>
            <div><strong>Kepala Sekolah,</strong></div>
            <div style="height:14mm"></div>
            <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong><br>NIP. <?= bosp_h($kepsekNip); ?></div>
          </td>
        </tr>
      </tbody>
    </table>
  </article>
<?php
      };

      $renderLaporanSppd = static function () use ($lmp, $metaS, $pelaksana, $pelUtama, $noSt, $noSppd, $tglBerangkat, $tglKembali, $lamaHari, $renderKop, $tempatTtd, $kepsekNama, $kepsekNip): void {
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>LAPORAN SINGKAT HASIL PERJALANAN DINAS / KEGIATAN</h1>
      <div class="sub">Dasar Surat Tugas: <?= bosp_h($noSt); ?> · SPPD: <?= bosp_h($noSppd); ?></div>
    </div>

    <table class="bp-meta">
      <tr><td style="width:135px"><strong>Pelaksana Tugas</strong></td><td style="width:8px">:</td><td><strong><?= bosp_h(implode(', ', array_map(static function ($x) { return $x['nama']; }, $pelaksana)) ?: $pelUtama['nama']); ?></strong></td></tr>
      <tr><td><strong>Hari / Tanggal</strong></td><td>:</td><td><?= bosp_h(bosp_hari_indo($tglBerangkat) . ', ' . bosp_tgl_indo($tglBerangkat)); ?><?= $tglKembali !== $tglBerangkat ? (' s.d. ' . bosp_h(bosp_tgl_indo($tglKembali))) : ''; ?> (<?= $lamaHari; ?> hari)</td></tr>
      <tr><td><strong>Tempat Tujuan</strong></td><td>:</td><td><?= bosp_h($lmp['tempat'] ?: '-'); ?></td></tr>
    </table>

    <div class="bp-box" style="background:#fff">
      <div style="font-weight:700;text-decoration:underline;margin-bottom:4px">A. MAKSUD / TUJUAN KEGIATAN</div>
      <div><?= bosp_h(trim((string)($metaS['laporan_tujuan'] ?? '')) ?: $lmp['judul']); ?></div>
    </div>
    <div class="bp-box" style="background:#fff;margin-top:9px">
      <div style="font-weight:700;text-decoration:underline;margin-bottom:4px">B. RINGKASAN HASIL KEGIATAN</div>
      <div style="white-space:pre-line;min-height:60mm"><?= bosp_h(trim((string)($metaS['laporan_hasil'] ?? '')) ?: 'Kegiatan berjalan dengan lancar sesuai jadwal dan arahan instansi penyelenggara.'); ?></div>
    </div>
    <div class="bp-box" style="background:#fff;margin-top:9px">
      <div style="font-weight:700;text-decoration:underline;margin-bottom:4px">C. RENCANA TINDAK LANJUT</div>
      <div style="white-space:pre-line;min-height:22mm"><?= bosp_h(trim((string)($metaS['laporan_tindak_lanjut'] ?? '')) ?: 'Melaporkan hasil kegiatan kepada Kepala Sekolah dan menerapkan di satuan pendidikan.'); ?></div>
    </div>

    <div class="bp-sign-2" style="margin-top:20px">
      <div>
        <div>Mengetahui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo($tglKembali)); ?></div>
        <div><strong>Pelaksana / Pembuat Laporan</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($pelUtama['nama']); ?></u></strong></div>
        <div><?= !empty($pelUtama['nip_nik']) && $pelUtama['nip_nik'] !== '-' ? ('NIP. ' . bosp_h($pelUtama['nip_nik'])) : 'Pelaksana Tugas'; ?></div>
      </div>
    </div>
  </article>
<?php
      };

      if ($doc === 'sppd_surat_tugas') $renderSt();
      elseif ($doc === 'sppd_lembar') $renderLembarSppd();
      elseif ($doc === 'sppd_laporan') $renderLaporanSppd();
      else {
          $renderSt();
          $renderLembarSppd();
          $renderLaporanSppd();
      }
    endif;
endif; ?>
</main>
</body>
</html>
