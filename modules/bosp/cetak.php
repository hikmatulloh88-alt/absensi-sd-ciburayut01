<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/_helper.php';

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01'];

bosp_ensure_schema($koneksi);
$kop = bosp_get_kop($koneksi, $school_id, $school_ctx);
$cfg = bosp_get_setting($koneksi, $school_id, $school_ctx, $kop);

$doc = trim((string)($_GET['doc'] ?? 'si'));
$allowedDocs = ['si', 'kwitansi', 'bast', 'pesanan', 'bku', 'kas', 'sptjm', 'cover'];
if (!in_array($doc, $allowedDocs, true)) {
    $doc = 'si';
}

$kertas = in_array(($_GET['kertas'] ?? 'A4'), ['A4', 'F4'], true) ? (string)$_GET['kertas'] : 'A4';
$tahun = max(2020, min(2050, (int)($_GET['tahun'] ?? $cfg['tahun_anggaran'] ?: date('Y'))));
$bulan = max(0, min(12, (int)($_GET['bulan'] ?? date('n'))));
$tahap = trim((string)($_GET['tahap'] ?? 'Semua'));
$schWhere = bosp_school_where('', $school_id);

$logoKiriUrl = (!empty($kop['logo_kiri']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kiri'], '/')))
    ? ('/absensi_sd/' . ltrim($kop['logo_kiri'], '/')) : '';
$logoKananUrl = (!empty($kop['logo_kanan']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kanan'], '/')))
    ? ('/absensi_sd/' . ltrim($kop['logo_kanan'], '/')) : '';

$renderKop = function () use ($kop, $logoKiriUrl, $logoKananUrl): string {
    $html = '<header class="bp-kop">';
    $html .= '<div class="bp-kop-logo">' . ($logoKiriUrl !== '' ? '<img src="' . bosp_h($logoKiriUrl) . '" alt="Logo Kiri">' : '') . '</div>';
    $html .= '<div class="bp-kop-text">';
    if (!empty($kop['kop_baris_1'])) $html .= '<div class="bp-k1">' . bosp_h($kop['kop_baris_1']) . '</div>';
    if (!empty($kop['kop_baris_2'])) $html .= '<div class="bp-k2">' . bosp_h($kop['kop_baris_2']) . '</div>';
    $html .= '<div class="bp-k3">' . bosp_h($kop['kop_baris_3']) . '</div>';
    if (!empty($kop['kop_alamat'])) $html .= '<div class="bp-k4">' . bosp_h($kop['kop_alamat']) . '</div>';
    if (!empty($kop['kop_kontak'])) $html .= '<div class="bp-k5">' . bosp_h($kop['kop_kontak']) . '</div>';
    $html .= '</div>';
    $html .= '<div class="bp-kop-logo">' . ($logoKananUrl !== '' ? '<img src="' . bosp_h($logoKananUrl) . '" alt="Logo Kanan">' : '') . '</div>';
    $html .= '</header>';
    return $html;
};

$siRow = null;
$siItems = [];
$trxRow = null;
$trxItems = [];
$errMsg = '';

if ($doc === 'si') {
    $idSi = max(0, (int)($_GET['id'] ?? 0));
    if ($idSi > 0) {
        $st = @mysqli_prepare($koneksi, "SELECT * FROM bosp_si WHERE id_si = ? AND $schWhere LIMIT 1");
        if ($st) {
            mysqli_stmt_bind_param($st, 'i', $idSi);
            mysqli_stmt_execute($st);
            $rs = mysqli_stmt_get_result($st);
            $siRow = $rs ? mysqli_fetch_assoc($rs) : null;
            mysqli_stmt_close($st);
        }
    } else {
        $qLatest = @mysqli_query($koneksi, "SELECT * FROM bosp_si WHERE $schWhere ORDER BY id_si DESC LIMIT 1");
        if ($qLatest) $siRow = mysqli_fetch_assoc($qLatest);
    }
    if ($siRow) {
        $dec = !empty($siRow['items_json']) ? json_decode((string)$siRow['items_json'], true) : [];
        if (is_array($dec)) $siItems = $dec;
    } else {
        $errMsg = 'Data Standing Instruction belum ditemukan.';
    }
} elseif (in_array($doc, ['kwitansi', 'bast', 'pesanan'], true)) {
    $idTrx = max(0, (int)($_GET['id'] ?? 0));
    if ($idTrx > 0) {
        $st = @mysqli_prepare($koneksi, "SELECT * FROM bosp_transaksi WHERE id_trx = ? AND $schWhere LIMIT 1");
        if ($st) {
            mysqli_stmt_bind_param($st, 'i', $idTrx);
            mysqli_stmt_execute($st);
            $rs = mysqli_stmt_get_result($st);
            $trxRow = $rs ? mysqli_fetch_assoc($rs) : null;
            mysqli_stmt_close($st);
        }
    }
    if ($trxRow) {
        $dec = !empty($trxRow['items_json']) ? json_decode((string)$trxRow['items_json'], true) : [];
        if (is_array($dec)) $trxItems = $dec;
    } else {
        $errMsg = 'Data transaksi SPJ tidak ditemukan.';
    }
}

$tempatTtd = trim((string)($kop['tempat_ttd'] ?? 'Cigombong')) ?: 'Cigombong';
$kepsekNama = trim((string)($cfg['kepsek_nama'] ?: $kop['kepala_sekolah'])) ?: '________________________';
$kepsekNip  = trim((string)($cfg['kepsek_nip'] ?: $kop['nip_kepala'])) ?: '-';
$bendNama   = trim((string)($cfg['bendahara_nama'] ?? '')) ?: '________________________';
$bendNip    = trim((string)($cfg['bendahara_nip'] ?? '')) ?: '-';

$pageTitleMap = [
    'si'       => 'Cetak Standing Instruction (SI) BOSP',
    'kwitansi' => 'Cetak Kwitansi A2 / Bukti Kas Pengeluaran BOSP',
    'bast'     => 'Cetak Berita Acara Serah Terima (BAST) BOSP',
    'pesanan'  => 'Cetak Surat Pesanan Barang/Jasa BOSP',
    'bku'      => 'Cetak Buku Kas Umum (BKU) & Buku Pajak BOSP',
    'kas'      => 'Cetak Berita Acara Pemeriksaan & Penutupan Kas BOSP',
    'sptjm'    => 'Cetak SPTJM Realisasi Dana BOSP',
    'cover'    => 'Cetak Cover Ordner Berkas SPJ BOSP',
];
$docTitle = $pageTitleMap[$doc] ?? 'Dokumen BOSP';
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= bosp_h($docTitle); ?> — <?= bosp_h($kop['kop_baris_3']); ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#e2e8f0;color:#000;font-family:'Times New Roman',Times,serif;font-size:11pt;line-height:1.42}
.no-print-bar{
  position:sticky;top:0;z-index:50;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;
  padding:11px 20px;background:#0f172a;color:#fff;font-family:system-ui,-apple-system,sans-serif;box-shadow:0 6px 20px rgba(2,6,23,.25);
}
.bar-left{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.bar-title{font-weight:700;font-size:14px}
.bar-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.btn{
  display:inline-flex;align-items:center;gap:6px;padding:8px 15px;border-radius:999px;border:0;
  font:600 13px system-ui,sans-serif;cursor:pointer;text-decoration:none;color:#fff;background:#334155;
}
.btn.primary{background:linear-gradient(135deg,#2563eb,#0ea5e9)}
.btn.success{background:linear-gradient(135deg,#10b981,#059669)}
.btn.ghost{background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.22)}
.sheets-host{padding:20px 12px 44px;display:flex;flex-direction:column;gap:20px;align-items:center}
.bosp-sheet{
  width:<?= $kertas === 'F4' ? '215mm' : '210mm'; ?>;
  min-height:<?= $kertas === 'F4' ? '330mm' : '297mm'; ?>;
  background:#fff;padding:13mm 16mm;box-shadow:0 18px 46px rgba(15,23,42,.22);border-radius:4px;
  page-break-after:always;break-after:page;
}
.bosp-sheet:last-child{page-break-after:auto;break-after:auto}

.bp-kop{display:grid;grid-template-columns:20mm 1fr 20mm;align-items:center;gap:8px;padding-bottom:7px;border-bottom:3px solid #000;position:relative;margin-bottom:13px}
.bp-kop::after{content:"";position:absolute;left:0;right:0;bottom:-5px;border-bottom:1px solid #000}
.bp-kop-logo{width:19mm;height:19mm;display:flex;align-items:center;justify-content:center}
.bp-kop-logo img{max-width:19mm;max-height:19mm;object-fit:contain}
.bp-kop-text{text-align:center}
.bp-k1{font-size:11.5pt;font-weight:700}
.bp-k2{font-size:12pt;font-weight:700}
.bp-k3{font-size:14.5pt;font-weight:800;margin:1px 0}
.bp-k4{font-size:9pt;line-height:1.25}
.bp-k5{font-size:8.5pt;font-style:italic}

.bp-title{text-align:center;margin:10px 0 12px}
.bp-title h1{margin:0;font-size:13pt;font-weight:700;text-transform:uppercase;text-decoration:underline;text-underline-offset:3px}
.bp-title .sub{font-size:10.5pt;margin-top:3px;font-weight:700}
.bp-meta-hdr{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;margin:10px 0 12px;font-size:10.8pt}
.bp-meta-tbl{border-collapse:collapse}
.bp-meta-tbl td{padding:1px 4px 1px 0;vertical-align:top}
.bp-to-box{width:44%}
.bp-p{margin:0 0 8px;text-align:justify}
.bp-bio{width:100%;border-collapse:collapse;margin:5px 0 9px;font-size:10.8pt}
.bp-bio td{padding:2px 4px;vertical-align:top}
.bp-bio td.lbl{width:48mm}
.bp-bio td.sep{width:5mm;text-align:center}
.bp-bio.indent{margin-left:10mm;width:calc(100% - 10mm)}
.bp-tbl{width:100%;border-collapse:collapse;margin:8px 0 10px;font-size:10pt}
.bp-tbl th,.bp-tbl td{border:1px solid #000;padding:4.5px 6px;vertical-align:top}
.bp-tbl th{background:#f1f5f9;font-weight:700;text-align:center;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.num{text-align:right;white-space:nowrap}
.ctr{text-align:center}
.bp-box{border:1px solid #000;padding:7px 10px;margin:8px 0;background:#f8fafc;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.bp-sign-2{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-top:16px;font-size:10.5pt;break-inside:avoid;page-break-inside:avoid}
.bp-sign-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px;margin-top:16px;font-size:10pt;break-inside:avoid;page-break-inside:avoid}
.bp-sign-col{text-align:left}
.bp-sign-gap{height:19mm;display:flex;align-items:center}
.bp-materai{display:inline-block;border:1px dashed #475569;padding:3px 7px;font-size:8pt;color:#475569}
.bp-list{margin:4px 0 8px 18px;padding:0}
.bp-list li{margin-bottom:4px;text-align:justify}
.bp-cover-frame{border:3px double #000;padding:18mm 14mm;min-height:<?= $kertas === 'F4' ? '300mm' : '268mm'; ?>;display:flex;flex-direction:column;justify-content:space-between;text-align:center}
.err-card{max-width:560px;margin:60px auto;padding:24px;border-radius:14px;background:#fff;font-family:system-ui,sans-serif;text-align:center;box-shadow:0 12px 30px rgba(0,0,0,.15)}

@media print{
  @page{size:<?= $kertas === 'F4' ? '215mm 330mm' : 'A4 portrait'; ?>;margin:0}
  body{background:#fff}
  .no-print-bar{display:none!important}
  .sheets-host{padding:0;gap:0;display:block}
  .bosp-sheet{width:100%;min-height:0;margin:0;padding:12mm 15mm;box-shadow:none;border-radius:0}
  .bosp-cover-frame{min-height:<?= $kertas === 'F4' ? '296mm' : '266mm'; ?>}
}
</style>
</head>
<body>
<div class="no-print-bar">
  <div class="bar-left">
    <a class="btn ghost" href="index.php?tab=<?= bosp_h(in_array($doc, ['si'], true) ? 'si' : (in_array($doc, ['kwitansi', 'bast', 'pesanan'], true) ? 'spj' : ($doc === 'bku' ? 'bku' : 'laporan'))); ?>">← Kembali ke BOSP</a>
    <span class="bar-title"><?= bosp_h($docTitle); ?></span>
  </div>
  <div class="bar-actions">
    <?php
      $qsOther = $_GET;
      $qsOther['kertas'] = ($kertas === 'A4') ? 'F4' : 'A4';
    ?>
    <a class="btn ghost" href="?<?= bosp_h(http_build_query($qsOther)); ?>">📄 Kertas: <?= bosp_h($kertas); ?> (Klik ubah ke <?= $kertas === 'A4' ? 'F4' : 'A4'; ?>)</a>
    <button type="button" class="btn success" onclick="window.print()">🖨️ Cetak / Simpan PDF</button>
  </div>
</div>

<?php if ($errMsg !== ''): ?>
  <div class="err-card">
    <h2><?= bosp_h($errMsg); ?></h2>
    <p><a class="btn primary" href="index.php">Kembali ke Menu BOSP</a></p>
  </div>
<?php else: ?>
<div class="sheets-host">

<?php if ($doc === 'si' && $siRow):
    $siTglIndo = bosp_tgl_indo((string)$siRow['tanggal_surat']);
    $siTotal = (int)($siRow['total_nominal'] ?? 0);
?>
  <!-- HALAMAN 1: SURAT STANDING INSTRUCTION -->
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-meta-hdr">
      <table class="bp-meta-tbl">
        <tr><td style="width:20mm">Nomor</td><td style="width:4mm">:</td><td><strong><?= bosp_h($siRow['nomor_surat']); ?></strong></td></tr>
        <tr><td>Lampiran</td><td>:</td><td><?= bosp_h($siRow['lampiran']); ?></td></tr>
        <tr><td>Perihal</td><td>:</td><td><strong><?= bosp_h($siRow['perihal']); ?></strong></td></tr>
      </table>
      <div class="bp-to-box">
        <?= bosp_h($tempatTtd); ?>, <?= bosp_h($siTglIndo); ?><br><br>
        Kepada Yth.<br>
        <strong>Pimpinan <?= bosp_h($siRow['bank_tujuan'] ?: ($cfg['nama_bank'] . ' ' . $cfg['cabang_bank'])); ?></strong><br>
        di Tempat
      </div>
    </div>

    <div class="bp-title"><h1>STANDING INSTRUCTION</h1></div>

    <p class="bp-p">Yang bertanda tangan di bawah ini:</p>
    <table class="bp-bio indent">
      <tr><td class="lbl"><strong>1. Nama Lengkap</strong></td><td class="sep">:</td><td><strong><?= bosp_h($kepsekNama); ?></strong></td></tr>
      <tr><td class="lbl">No. Identitas (NIK/NIP)</td><td class="sep">:</td><td><?= bosp_h(($cfg['kepsek_nik'] ?: '-') . ' / NIP. ' . $kepsekNip); ?></td></tr>
      <tr><td class="lbl">Jabatan / No. HP</td><td class="sep">:</td><td>Kepala Sekolah <?= bosp_h($kop['kop_baris_3']); ?><?= !empty($cfg['kepsek_hp']) ? ' · HP. ' . bosp_h($cfg['kepsek_hp']) : ''; ?></td></tr>
      <tr><td colspan="3" style="height:4px"></td></tr>
      <tr><td class="lbl"><strong>2. Nama Lengkap</strong></td><td class="sep">:</td><td><strong><?= bosp_h($bendNama); ?></strong></td></tr>
      <tr><td class="lbl">No. Identitas (NIK/NIP)</td><td class="sep">:</td><td><?= bosp_h(($cfg['bendahara_nik'] ?: '-') . ' / NIP. ' . $bendNip); ?></td></tr>
      <tr><td class="lbl">Jabatan / No. HP</td><td class="sep">:</td><td>Bendahara BOSP <?= bosp_h($kop['kop_baris_3']); ?><?= !empty($cfg['bendahara_hp']) ? ' · HP. ' . bosp_h($cfg['bendahara_hp']) : ''; ?></td></tr>
    </table>

    <p class="bp-p">Selaku pemegang otoritas rekening sekolah, dengan ini memberikan instruksi tetap (<em>Standing Instruction</em>) untuk melakukan pendebetan dan pemindahbukuan / transfer dana dari rekening berikut:</p>

    <table class="bp-bio indent">
      <tr><td class="lbl">Nama Pemilik Rekening</td><td class="sep">:</td><td><strong><?= bosp_h($cfg['nama_rekening_sekolah'] ?: ('BOS ' . $kop['kop_baris_3'])); ?></strong></td></tr>
      <tr><td class="lbl">Nomor Rekening Sekolah</td><td class="sep">:</td><td><strong><?= bosp_h($cfg['no_rekening_sekolah'] ?: '________________________'); ?></strong></td></tr>
      <tr><td class="lbl">Sumber Dana</td><td class="sep">:</td><td><?= bosp_h($siRow['sumber_dana']); ?></td></tr>
      <tr><td class="lbl">Tujuan Penggunaan Dana</td><td class="sep">:</td><td><?= bosp_h($siRow['tujuan_penggunaan'] ?: '-'); ?></td></tr>
      <tr><td class="lbl">Jumlah Total Transfer</td><td class="sep">:</td><td><strong><?= bosp_h(bosp_rupiah($siTotal)); ?></strong></td></tr>
      <tr><td class="lbl">Terbilang</td><td class="sep">:</td><td><em>(<?= bosp_h(bosp_terbilang($siTotal)); ?>)</em></td></tr>
    </table>

    <p class="bp-p">Kepada daftar rekening penerima / penyedia barang-jasa / PTK sebanyak <strong><?= count($siItems); ?></strong> penerima sebagaimana tercantum lengkap dalam lampiran surat ini.</p>
    <p class="bp-p">Dengan diterbitkannya <em>Standing Instruction</em> ini, maka:</p>
    <ol class="bp-list">
      <li>Pihak Bank dibebaskan dari segala tuntutan maupun akibat hukum yang timbul dari pelaksanaan pemindahbukuan/transfer dana sesuai data instruksi ini.</li>
      <li>Kami menyatakan bertanggung jawab penuh atas kebenaran nomor rekening tujuan, nominal, serta kelengkapan dokumen pendukung transaksi BOSP tersebut di atas.</li>
    </ol>
    <p class="bp-p">Demikian surat instruksi pemindahbukuan ini kami buat agar dapat diproses sebagaimana mestinya. Atas kerja samanya kami ucapkan terima kasih.</p>

    <div class="bp-sign-2">
      <div class="bp-sign-col">
        <div>Mengetahui / Menyetujui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"><span class="bp-materai">Materai Rp10.000,-</span></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div class="bp-sign-col" style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h($siTglIndo); ?></div>
        <div><strong>Bendahara BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>

  <!-- HALAMAN 2: LAMPIRAN RINCIAN REKENING PENERIMA -->
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>LAMPIRAN STANDING INSTRUCTION</h1>
      <div class="sub">Nomor: <?= bosp_h($siRow['nomor_surat']); ?> · Tanggal: <?= bosp_h($siTglIndo); ?></div>
    </div>
    <p class="bp-p">Rincian daftar rekening penerima pemindahbukuan / transfer <strong><?= bosp_h($siRow['sumber_dana']); ?></strong> dari Rekening <strong><?= bosp_h($cfg['no_rekening_sekolah'] ?: '-'); ?></strong> (<?= bosp_h($cfg['nama_rekening_sekolah']); ?>):</p>

    <table class="bp-tbl">
      <thead>
        <tr>
          <th style="width:28px">No</th>
          <th>Nama Penerima / Toko / PTK</th>
          <th style="width:95px">Bank Tujuan</th>
          <th style="width:125px">No. Rekening / VA</th>
          <th>Uraian / Keterangan Pembayaran</th>
          <th style="width:110px">Nominal (Rp)</th>
        </tr>
      </thead>
      <tbody>
        <?php $sumCheck = 0; foreach ($siItems as $idx => $it):
            $nom = (int)($it['nominal'] ?? 0);
            $sumCheck += $nom;
            $itAn = trim((string)($it['atas_nama'] ?? ''));
            $itJns = trim((string)($it['jenis_transfer'] ?? ''));
        ?>
        <tr>
          <td class="ctr"><?= $idx + 1; ?></td>
          <td>
            <strong><?= bosp_h($it['nama'] ?? '-'); ?></strong>
            <?php if ($itAn !== '' && strcasecmp($itAn, (string)($it['nama'] ?? '')) !== 0): ?>
              <br><small>a.n. <?= bosp_h($itAn); ?></small>
            <?php endif; ?>
          </td>
          <td>
            <?= bosp_h($it['bank'] ?? '-'); ?>
            <?php if ($itJns !== ''): ?><br><small>(<?= bosp_h($itJns); ?>)</small><?php endif; ?>
          </td>
          <td style="font-family:monospace;font-size:9.5pt"><?= bosp_h($it['rekening'] ?? '-'); ?></td>
          <td><?= bosp_h($it['uraian'] ?? '-'); ?></td>
          <td class="num"><?= number_format($nom, 0, ',', '.'); ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$siItems): ?>
          <tr><td colspan="6" class="ctr">Belum ada baris penerima.</td></tr>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="5" style="text-align:right">JUMLAH TOTAL TRANSFER</th>
          <th class="num"><?= bosp_h(bosp_rupiah($sumCheck > 0 ? $sumCheck : $siTotal)); ?></th>
        </tr>
      </tfoot>
    </table>

    <div class="bp-box">
      <strong>Terbilang:</strong> <em><?= bosp_h(bosp_terbilang($sumCheck > 0 ? $sumCheck : $siTotal)); ?></em>
      <?php if (!empty($siRow['catatan'])): ?>
        <div style="margin-top:4px;font-size:9.5pt"><strong>Catatan:</strong> <?= bosp_h($siRow['catatan']); ?></div>
      <?php endif; ?>
    </div>

    <div class="bp-sign-2">
      <div class="bp-sign-col">
        <div>Menyetujui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div class="bp-sign-col" style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h($siTglIndo); ?></div>
        <div><strong>Bendahara BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>

<?php elseif ($doc === 'kwitansi' && $trxRow):
    $bruto = (int)($trxRow['nominal_bruto'] ?? 0);
    $ppn   = (int)($trxRow['ppn'] ?? 0);
    $pph   = (int)($trxRow['pph_nilai'] ?? 0);
    $pajakTot = $ppn + $pph;
    $netto = max(0, $bruto - $pajakTot);
    $tglTrx = bosp_tgl_indo((string)$trxRow['tanggal']);
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>BUKTI KAS PENGELUARAN / KWITANSI (FORMAT A2)</h1>
      <div class="sub">Nomor Bukti: <?= bosp_h($trxRow['no_bukti']); ?> · Tahun Anggaran <?= (int)$trxRow['tahun']; ?></div>
    </div>

    <table class="bp-bio" style="font-size:10.3pt">
      <tr><td class="lbl">Sumber Dana / Tahap</td><td class="sep">:</td><td><?= bosp_h(stripos((string)$trxRow['tahap'], 'BOSP') !== false ? (string)$trxRow['tahap'] : ('Dana BOSP Reguler — ' . (string)$trxRow['tahap'])); ?> (<?= bosp_h($trxRow['cara_bayar']); ?>)</td></tr>
      <tr><td class="lbl">Kegiatan / Program SNP</td><td class="sep">:</td><td><?= bosp_h($trxRow['kode_kegiatan'] ?: '-'); ?></td></tr>
      <tr><td class="lbl">Kode Rekening Belanja</td><td class="sep">:</td><td><?= bosp_h($trxRow['kode_rekening'] ?: '-'); ?></td></tr>
      <tr><td class="lbl">Sudah Terima Dari</td><td class="sep">:</td><td>Kepala Sekolah / Bendahara BOSP <?= bosp_h($kop['kop_baris_3']); ?></td></tr>
      <tr><td class="lbl">Banyaknya Uang (Bruto)</td><td class="sep">:</td><td><strong><em><?= bosp_h(bosp_terbilang($bruto)); ?></em></strong></td></tr>
      <tr><td class="lbl">Untuk Pembayaran</td><td class="sep">:</td><td><strong><?= bosp_h($trxRow['uraian']); ?></strong></td></tr>
      <tr><td class="lbl">Penerima / Penyedia</td><td class="sep">:</td><td><?= bosp_h($trxRow['penerima_nama'] ?: '-'); ?><?= !empty($trxRow['penerima_npwp']) ? ' (NPWP: ' . bosp_h($trxRow['penerima_npwp']) . ')' : ''; ?></td></tr>
    </table>

    <?php if ($trxItems): ?>
      <table class="bp-tbl">
        <thead>
          <tr>
            <th style="width:28px">No</th>
            <th>Nama Barang / Uraian Pekerjaan</th>
            <th style="width:55px">Vol</th>
            <th style="width:65px">Satuan</th>
            <th style="width:95px">Harga Satuan</th>
            <th style="width:105px">Jumlah (Rp)</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($trxItems as $idx => $item):
              $vol = (float)($item['qty'] ?? 1);
              $hrg = (int)($item['harga'] ?? 0);
              $sub = (int)round($vol * $hrg);
          ?>
          <tr>
            <td class="ctr"><?= $idx + 1; ?></td>
            <td><?= bosp_h($item['nama'] ?? '-'); ?></td>
            <td class="ctr"><?= bosp_h((string)$vol); ?></td>
            <td class="ctr"><?= bosp_h($item['satuan'] ?? 'pcs'); ?></td>
            <td class="num"><?= number_format($hrg, 0, ',', '.'); ?></td>
            <td class="num"><?= number_format($sub, 0, ',', '.'); ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>

    <div class="bp-box" style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap">
      <div>
        <div style="font-size:13pt;font-weight:700">Jumlah Bruto : <?= bosp_h(bosp_rupiah($bruto)); ?></div>
        <?php if ($pajakTot > 0): ?>
          <div style="font-size:9.5pt;margin-top:3px">
            Potongan Pajak: <?= $ppn > 0 ? 'PPN ' . bosp_h(bosp_rupiah($ppn)) : ''; ?>
            <?= ($ppn > 0 && $pph > 0) ? ' + ' : ''; ?>
            <?= $pph > 0 ? bosp_h($trxRow['pph_jenis'] ?: 'PPh') . ' ' . bosp_h(bosp_rupiah($pph)) : ''; ?>
            · <strong>Netto Diterima: <?= bosp_h(bosp_rupiah($netto)); ?></strong>
            <?= !empty($trxRow['ntpn']) ? ' · NTPN: ' . bosp_h($trxRow['ntpn']) : ''; ?>
          </div>
        <?php else: ?>
          <div style="font-size:9.5pt;margin-top:2px">Pajak: Rp 0 (Tidak dipungut pajak)</div>
        <?php endif; ?>
      </div>
      <div style="text-align:right;font-size:9.5pt">
        <?= bosp_h($tempatTtd); ?>, <?= bosp_h($tglTrx); ?>
      </div>
    </div>

    <div class="bp-sign-3">
      <div class="bp-sign-col">
        <div>Mengetahui / Menyetujui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div class="bp-sign-col">
        <div>Lunas Dibayar (<?= bosp_h($tglTrx); ?>),</div>
        <div><strong>Bendahara BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
      <div class="bp-sign-col">
        <div>Yang Menerima,</div>
        <div><strong>Penyedia / Penerima</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($trxRow['penerima_nama'] ?: '________________________'); ?></u></strong></div>
        <div><?= !empty($trxRow['penerima_alamat']) ? bosp_h($trxRow['penerima_alamat']) : 'Toko / Pihak Ketiga'; ?></div>
      </div>
    </div>
  </article>

<?php elseif ($doc === 'bast' && $trxRow):
    $tglTrx = (string)$trxRow['tanggal'];
    $tglIndo = bosp_tgl_indo($tglTrx);
    $hariIndo = bosp_hari_indo($tglTrx);
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>BERITA ACARA SERAH TERIMA BARANG / JASA (BAST)</h1>
      <div class="sub">Nomor: BAST/<?= bosp_h($trxRow['no_bukti']); ?></div>
    </div>

    <p class="bp-p">Pada hari ini <strong><?= bosp_h($hariIndo); ?></strong> tanggal <strong><?= bosp_h($tglIndo); ?></strong>, kami yang bertanda tangan di bawah ini:</p>

    <table class="bp-bio indent">
      <tr><td class="lbl">1. Nama / Penyedia</td><td class="sep">:</td><td><strong><?= bosp_h($trxRow['penerima_nama'] ?: 'Penyedia Barang/Jasa'); ?></strong> (Pihak Kedua / Penyerah)</td></tr>
      <tr><td class="lbl">Alamat / NPWP</td><td class="sep">:</td><td><?= bosp_h($trxRow['penerima_alamat'] ?: '-'); ?><?= !empty($trxRow['penerima_npwp']) ? ' · NPWP: ' . bosp_h($trxRow['penerima_npwp']) : ''; ?></td></tr>
      <tr><td colspan="3" style="height:4px"></td></tr>
      <tr><td class="lbl">2. Nama Kepala Sekolah</td><td class="sep">:</td><td><strong><?= bosp_h($kepsekNama); ?></strong> (Pihak Pertama / Penerima)</td></tr>
      <tr><td class="lbl">NIP / Jabatan</td><td class="sep">:</td><td>NIP. <?= bosp_h($kepsekNip); ?> · Kepala <?= bosp_h($kop['kop_baris_3']); ?></td></tr>
    </table>

    <p class="bp-p">Berdasarkan Bukti Belanja / Surat Pesanan Nomor <strong><?= bosp_h($trxRow['no_bukti']); ?></strong> untuk kegiatan <strong><?= bosp_h($trxRow['uraian']); ?></strong> (Kode Rekening: <?= bosp_h($trxRow['kode_rekening'] ?: '-'); ?>), Pihak Kedua telah menyerahkan barang/hasil pekerjaan kepada Pihak Pertama dan telah diperiksa dalam keadaan lengkap serta baik:</p>

    <table class="bp-tbl">
      <thead>
        <tr>
          <th style="width:28px">No</th>
          <th>Jenis Barang / Jasa &amp; Spesifikasi</th>
          <th style="width:65px">Volume</th>
          <th style="width:65px">Satuan</th>
          <th style="width:105px">Nilai (Rp)</th>
          <th style="width:95px">Kondisi</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($trxItems): foreach ($trxItems as $idx => $item):
            $vol = (float)($item['qty'] ?? 1);
            $hrg = (int)($item['harga'] ?? 0);
            $sub = (int)round($vol * $hrg);
        ?>
          <tr>
            <td class="ctr"><?= $idx + 1; ?></td>
            <td><?= bosp_h($item['nama'] ?? '-'); ?></td>
            <td class="ctr"><?= bosp_h((string)$vol); ?></td>
            <td class="ctr"><?= bosp_h($item['satuan'] ?? 'pcs'); ?></td>
            <td class="num"><?= number_format($sub, 0, ',', '.'); ?></td>
            <td class="ctr">Baik / Sesuai</td>
          </tr>
        <?php endforeach; else: ?>
          <tr>
            <td class="ctr">1</td>
            <td><?= bosp_h($trxRow['uraian']); ?></td>
            <td class="ctr">1</td>
            <td class="ctr">Paket</td>
            <td class="num"><?= number_format((int)$trxRow['nominal_bruto'], 0, ',', '.'); ?></td>
            <td class="ctr">Baik / Sesuai</td>
          </tr>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="4" style="text-align:right">TOTAL NILAI PENYERAHAN</th>
          <th class="num"><?= bosp_h(bosp_rupiah($trxRow['nominal_bruto'])); ?></th>
          <th>LENGKAP</th>
        </tr>
      </tfoot>
    </table>

    <p class="bp-p">Demikian Berita Acara Serah Terima ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya dalam administrasi SPJ Dana BOSP.</p>

    <div class="bp-sign-2">
      <div class="bp-sign-col">
        <div>Yang Menyerahkan (Pihak Kedua),</div>
        <div><strong>Penyedia / Toko</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($trxRow['penerima_nama'] ?: '________________________'); ?></u></strong></div>
        <div><?= bosp_h($trxRow['penerima_alamat'] ?: 'Penyedia Barang/Jasa'); ?></div>
      </div>
      <div class="bp-sign-col" style="padding-left:20mm">
        <div>Yang Menerima (Pihak Pertama),</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
    </div>
  </article>

<?php elseif ($doc === 'pesanan' && $trxRow):
    $tglIndo = bosp_tgl_indo((string)$trxRow['tanggal']);
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-meta-hdr">
      <table class="bp-meta-tbl">
        <tr><td style="width:20mm">Nomor</td><td style="width:4mm">:</td><td>SP/<?= bosp_h($trxRow['no_bukti']); ?></td></tr>
        <tr><td>Lampiran</td><td>:</td><td>-</td></tr>
        <tr><td>Perihal</td><td>:</td><td><strong>Surat Pesanan Pengadaan Barang / Jasa</strong></td></tr>
      </table>
      <div class="bp-to-box">
        <?= bosp_h($tempatTtd); ?>, <?= bosp_h($tglIndo); ?><br><br>
        Kepada Yth.<br>
        <strong><?= bosp_h($trxRow['penerima_nama'] ?: 'Pimpinan Toko / Penyedia'); ?></strong><br>
        <?= bosp_h($trxRow['penerima_alamat'] ?: 'di Tempat'); ?>
      </div>
    </div>

    <div class="bp-title"><h1>SURAT PESANAN BARANG / JASA</h1></div>

    <p class="bp-p">Dengan hormat,<br>Untuk menunjang pelaksanaan kegiatan <strong><?= bosp_h($trxRow['kode_kegiatan'] ?: $trxRow['uraian']); ?></strong> pada <?= bosp_h($kop['kop_baris_3']); ?> Tahun Anggaran <?= (int)$trxRow['tahun']; ?>, mohon dapat dikirimkan barang/jasa dengan rincian sebagai berikut:</p>

    <table class="bp-tbl">
      <thead>
        <tr>
          <th style="width:28px">No</th>
          <th>Nama Barang / Jasa yang Dipesan</th>
          <th style="width:65px">Volume</th>
          <th style="width:65px">Satuan</th>
          <th style="width:105px">Harga Satuan</th>
          <th style="width:105px">Jumlah (Rp)</th>
        </tr>
      </thead>
      <tbody>
        <?php if ($trxItems): foreach ($trxItems as $idx => $item):
            $vol = (float)($item['qty'] ?? 1);
            $hrg = (int)($item['harga'] ?? 0);
            $sub = (int)round($vol * $hrg);
        ?>
          <tr>
            <td class="ctr"><?= $idx + 1; ?></td>
            <td><?= bosp_h($item['nama'] ?? '-'); ?></td>
            <td class="ctr"><?= bosp_h((string)$vol); ?></td>
            <td class="ctr"><?= bosp_h($item['satuan'] ?? 'pcs'); ?></td>
            <td class="num"><?= number_format($hrg, 0, ',', '.'); ?></td>
            <td class="num"><?= number_format($sub, 0, ',', '.'); ?></td>
          </tr>
        <?php endforeach; else: ?>
          <tr>
            <td class="ctr">1</td>
            <td><?= bosp_h($trxRow['uraian']); ?></td>
            <td class="ctr">1</td>
            <td class="ctr">Paket</td>
            <td class="num"><?= number_format((int)$trxRow['nominal_bruto'], 0, ',', '.'); ?></td>
            <td class="num"><?= number_format((int)$trxRow['nominal_bruto'], 0, ',', '.'); ?></td>
          </tr>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="5" style="text-align:right">TOTAL PERKIRAAN PEMESANAN</th>
          <th class="num"><?= bosp_h(bosp_rupiah($trxRow['nominal_bruto'])); ?></th>
        </tr>
      </tfoot>
    </table>

    <p class="bp-p">Barang pesanan harap dikirimkan ke alamat <?= bosp_h($kop['kop_baris_3']); ?> disertai nota/faktur resmi dan kwitansi bermaterai apabila diperlukan. Pembayaran dilakukan melalui <?= bosp_h($trxRow['cara_bayar']); ?> setelah barang diterima dengan baik.</p>

    <div class="bp-sign-2">
      <div class="bp-sign-col">
        <div>Menyetujui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div class="bp-sign-col" style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h($tglIndo); ?></div>
        <div><strong>Bendahara / Pengadaan BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>

<?php elseif ($doc === 'bku'):
    $rowsBku = [];
    $saldoAwal = 0;
    if ($bulan > 0) {
        $prevSum = $bulan > 1 ? bosp_bku_summary($koneksi, $school_id, $tahun, $bulan - 1) : ['saldo_buku' => 0];
        $saldoAwal = (int)($prevSum['saldo_buku'] ?? 0);
        $qBku = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE $schWhere AND tahun = $tahun AND MONTH(tanggal) = $bulan ORDER BY tanggal ASC, id_trx ASC");
    } else {
        $qBku = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE $schWhere AND tahun = $tahun ORDER BY tanggal ASC, id_trx ASC");
    }
    if ($qBku) while ($r = mysqli_fetch_assoc($qBku)) $rowsBku[] = $r;
    $periodeLbl = ($bulan > 0 ? ('Bulan ' . bosp_bulan_nama($bulan) . ' ') : '') . 'Tahun Anggaran ' . $tahun;
    $pajakRows = array_values(array_filter($rowsBku, function ($r) {
        return ($r['jenis'] ?? '') === 'belanja' && ((int)($r['ppn'] ?? 0) + (int)($r['pph_nilai'] ?? 0)) > 0;
    }));
?>
  <!-- LEMBAR 1: BUKU KAS UMUM (BKU) -->
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>BUKU KAS UMUM (BKU) DANA BOSP</h1>
      <div class="sub"><?= bosp_h($periodeLbl); ?></div>
    </div>

    <table class="bp-tbl" style="font-size:9.3pt">
      <thead>
        <tr>
          <th style="width:26px">No</th>
          <th style="width:70px">Tanggal</th>
          <th style="width:100px">No. Bukti</th>
          <th>Uraian / Kode Rekening</th>
          <th style="width:88px">Penerimaan</th>
          <th style="width:88px">Pengeluaran</th>
          <th style="width:94px">Saldo (Rp)</th>
        </tr>
      </thead>
      <tbody>
        <?php $saldo = $saldoAwal; $totMasuk = 0; $totKeluar = 0; ?>
        <?php if ($bulan > 0): ?>
          <tr>
            <td class="ctr">-</td>
            <td class="ctr"><?= sprintf('01/%02d/%04d', $bulan, $tahun); ?></td>
            <td>-</td>
            <td><em>Saldo Awal Bulan <?= bosp_h(bosp_bulan_nama($bulan)); ?></em></td>
            <td class="num"><?= $saldoAwal > 0 ? number_format($saldoAwal, 0, ',', '.') : '-'; ?></td>
            <td class="num">-</td>
            <td class="num"><strong><?= number_format($saldo, 0, ',', '.'); ?></strong></td>
          </tr>
        <?php endif; ?>
        <?php foreach ($rowsBku as $i => $rb):
            $isIn = ($rb['jenis'] ?? '') === 'terima';
            $nom = (int)($rb['nominal_bruto'] ?? 0);
            if ($isIn) { $totMasuk += $nom; $saldo += $nom; }
            else { $totKeluar += $nom; $saldo -= $nom; }
        ?>
          <tr>
            <td class="ctr"><?= $i + 1; ?></td>
            <td class="ctr"><?= date('d/m/Y', strtotime((string)$rb['tanggal'])); ?></td>
            <td><?= bosp_h($rb['no_bukti']); ?></td>
            <td>
              <?= bosp_h($rb['uraian']); ?>
              <?php if (!empty($rb['kode_rekening'])): ?><br><small>Rek: <?= bosp_h($rb['kode_rekening']); ?></small><?php endif; ?>
            </td>
            <td class="num"><?= $isIn ? number_format($nom, 0, ',', '.') : '-'; ?></td>
            <td class="num"><?= !$isIn ? number_format($nom, 0, ',', '.') : '-'; ?></td>
            <td class="num"><?= number_format($saldo, 0, ',', '.'); ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rowsBku): ?>
          <tr><td colspan="7" class="ctr">Belum ada transaksi tercatat pada periode ini.</td></tr>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="4" style="text-align:right">JUMLAH PERIODE INI<?= $bulan > 0 ? ' (TIDAK TERMASUK SALDO AWAL)' : ''; ?></th>
          <th class="num"><?= number_format($totMasuk, 0, ',', '.'); ?></th>
          <th class="num"><?= number_format($totKeluar, 0, ',', '.'); ?></th>
          <th class="num"><?= bosp_h(bosp_rupiah($saldo)); ?></th>
        </tr>
      </tfoot>
    </table>

    <div class="bp-sign-2">
      <div class="bp-sign-col">
        <div>Mengetahui,</div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div class="bp-sign-col" style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo(date('Y-m-d'))); ?></div>
        <div><strong>Bendahara BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>

  <!-- LEMBAR 2: BUKU PEMBANTU PAJAK -->
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>BUKU PEMBANTU PAJAK (PPN &amp; PPh) BOSP</h1>
      <div class="sub"><?= bosp_h($periodeLbl); ?></div>
    </div>

    <table class="bp-tbl" style="font-size:9.5pt">
      <thead>
        <tr>
          <th style="width:26px">No</th>
          <th style="width:70px">Tanggal</th>
          <th style="width:95px">No. Bukti</th>
          <th>Uraian / Toko / NPWP</th>
          <th style="width:78px">PPN (Rp)</th>
          <th style="width:88px">PPh (Rp)</th>
          <th style="width:115px">Status / NTPN</th>
        </tr>
      </thead>
      <tbody>
        <?php $sumPpn = 0; $sumPph = 0; $sumSetor = 0; foreach ($pajakRows as $pi => $pr):
            $pp = (int)$pr['ppn'];
            $ph = (int)$pr['pph_nilai'];
            $sumPpn += $pp; $sumPph += $ph;
            if (($pr['status_pajak'] ?? '') === 'sudah_setor') $sumSetor += ($pp + $ph);
        ?>
          <tr>
            <td class="ctr"><?= $pi + 1; ?></td>
            <td class="ctr"><?= date('d/m/Y', strtotime((string)$pr['tanggal'])); ?></td>
            <td><?= bosp_h($pr['no_bukti']); ?></td>
            <td><?= bosp_h($pr['uraian']); ?> · <?= bosp_h($pr['penerima_nama'] ?: '-'); ?></td>
            <td class="num"><?= $pp > 0 ? number_format($pp, 0, ',', '.') : '-'; ?></td>
            <td class="num"><?= $ph > 0 ? number_format($ph, 0, ',', '.') . ($pr['pph_jenis'] ? ' (' . bosp_h($pr['pph_jenis']) . ')' : '') : '-'; ?></td>
            <td class="ctr"><?= ($pr['status_pajak'] ?? '') === 'sudah_setor' ? ('Disetor: ' . bosp_h($pr['ntpn'] ?: 'Lunas')) : 'Belum Disetor'; ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$pajakRows): ?>
          <tr><td colspan="7" class="ctr">Tidak ada transaksi kena pajak pada periode ini.</td></tr>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="4" style="text-align:right">TOTAL PUNGUTAN PAJAK</th>
          <th class="num"><?= number_format($sumPpn, 0, ',', '.'); ?></th>
          <th class="num"><?= number_format($sumPph, 0, ',', '.'); ?></th>
          <th class="num">Total: <?= bosp_h(bosp_rupiah($sumPpn + $sumPph)); ?></th>
        </tr>
      </tfoot>
    </table>
    <div class="bp-box">
      <strong>Ringkasan Pajak:</strong> Total Dipungut = <strong><?= bosp_h(bosp_rupiah($sumPpn + $sumPph)); ?></strong> · Sudah Disetor = <strong><?= bosp_h(bosp_rupiah($sumSetor)); ?></strong> · Sisa Belum Disetor = <strong><?= bosp_h(bosp_rupiah(($sumPpn + $sumPph) - $sumSetor)); ?></strong>
    </div>

    <div class="bp-sign-2">
      <div class="bp-sign-col">
        <div>Mengetahui,</div><div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div><div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div class="bp-sign-col" style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo(date('Y-m-d'))); ?></div><div><strong>Bendahara BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div><div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>

<?php elseif ($doc === 'kas'):
    $blnKas = $bulan > 0 ? $bulan : (int)date('n');
    $sumKas = bosp_bku_summary($koneksi, $school_id, $tahun, $blnKas);
    $saldoBuku = (int)$sumKas['saldo_buku'];
    $saldoBank = isset($_GET['bank']) ? max(0, (int)$_GET['bank']) : max(0, $saldoBuku);
    $saldoTunai = isset($_GET['tunai']) ? max(0, (int)$_GET['tunai']) : 0;
    $saldoPajak = isset($_GET['pajak']) ? max(0, (int)$_GET['pajak']) : (int)$sumKas['pajak_belum_setor'];
    $totalFisik = $saldoBank + $saldoTunai;
    $selisih = $saldoBuku - $totalFisik;
    $tglTutup = trim((string)($_GET['tgl_tutup'] ?? date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $tahun, $blnKas)))));
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>BERITA ACARA PEMERIKSAAN KAS &amp; PENUTUPAN KAS BOSP</h1>
      <div class="sub">Periode Bulan <?= bosp_h(bosp_bulan_nama($blnKas)); ?> Tahun Anggaran <?= $tahun; ?> (Format K7B / K7C)</div>
    </div>

    <p class="bp-p">Pada hari ini <strong><?= bosp_h(bosp_hari_indo($tglTutup)); ?></strong> tanggal <strong><?= bosp_h(bosp_tgl_indo($tglTutup)); ?></strong>, Kepala <?= bosp_h($kop['kop_baris_3']); ?> selaku atasan langsung Bendahara BOSP telah melakukan pemeriksaan kas kepada:</p>

    <table class="bp-bio indent">
      <tr><td class="lbl">Nama Bendahara BOSP</td><td class="sep">:</td><td><strong><?= bosp_h($bendNama); ?></strong></td></tr>
      <tr><td class="lbl">NIP</td><td class="sep">:</td><td><?= bosp_h($bendNip); ?></td></tr>
      <tr><td class="lbl">Nama Bank / No. Rekening</td><td class="sep">:</td><td><?= bosp_h($cfg['nama_bank'] . ' ' . $cfg['cabang_bank']); ?> · No. Rek: <?= bosp_h($cfg['no_rekening_sekolah'] ?: '-'); ?></td></tr>
    </table>

    <table class="bp-tbl">
      <thead>
        <tr><th style="width:32px">No</th><th>Uraian Hasil Pemeriksaan Kas</th><th style="width:140px">Jumlah (Rp)</th></tr>
      </thead>
      <tbody>
        <tr><td class="ctr">1</td><td>Jumlah Penerimaan BOSP s.d. Bulan <?= bosp_h(bosp_bulan_nama($blnKas)); ?> <?= $tahun; ?></td><td class="num"><?= number_format((int)$sumKas['terima_total'], 0, ',', '.'); ?></td></tr>
        <tr><td class="ctr">2</td><td>Jumlah Pengeluaran / Realisasi SPJ s.d. Bulan <?= bosp_h(bosp_bulan_nama($blnKas)); ?> <?= $tahun; ?></td><td class="num"><?= number_format((int)$sumKas['belanja_total'], 0, ',', '.'); ?></td></tr>
        <tr><td class="ctr"><strong>3</strong></td><td><strong>Saldo Buku Menurut BKU (1 - 2)</strong></td><td class="num"><strong><?= bosp_h(bosp_rupiah($saldoBuku)); ?></strong></td></tr>
        <tr><td class="ctr">4</td><td>Saldo Kas di Bank (Rekening Koran / Buku Bank Sekolah)</td><td class="num"><?= number_format($saldoBank, 0, ',', '.'); ?></td></tr>
        <tr><td class="ctr">5</td><td>Uang Tunai di Kas / Brankas Sekolah</td><td class="num"><?= number_format($saldoTunai, 0, ',', '.'); ?></td></tr>
        <tr><td class="ctr"><strong>6</strong></td><td><strong>Total Fisik Kas (4 + 5)</strong></td><td class="num"><strong><?= bosp_h(bosp_rupiah($totalFisik)); ?></strong></td></tr>
        <tr><td class="ctr">7</td><td>Perbedaan / Selisih (Saldo Buku - Total Fisik Kas)</td><td class="num"><strong><?= $selisih === 0 ? 'Rp 0 (Nihil)' : bosp_h(bosp_rupiah($selisih)); ?></strong></td></tr>
        <tr><td class="ctr">8</td><td>Saldo Pajak PPN/PPh yang Belum Disetor ke Kas Negara</td><td class="num"><?= bosp_h(bosp_rupiah($saldoPajak)); ?></td></tr>
      </tbody>
    </table>

    <p class="bp-p">Demikian Berita Acara Pemeriksaan Kas dan Register Penutupan Kas ini dibuat dengan sesungguhnya dan ditutup dalam keadaan <?= $selisih === 0 ? 'sesuai / tertib (selisih nihil)' : 'tercatat sebagaimana angka di atas'; ?>.</p>

    <div class="bp-sign-2">
      <div class="bp-sign-col">
        <div>Yang Memeriksa,</div><div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div><div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div class="bp-sign-col" style="padding-left:20mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo($tglTutup)); ?></div><div><strong>Yang Diperiksa / Bendahara BOSP</strong></div>
        <div class="bp-sign-gap"></div>
        <div><strong><u><?= bosp_h($bendNama); ?></u></strong></div><div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>

<?php elseif ($doc === 'sptjm'):
    $sumAll = bosp_bku_summary($koneksi, $school_id, $tahun, 12);
    $diterima = $sumAll['terima_total'];
    $dibelanjakan = $sumAll['belanja_total'];
    if ($tahap !== 'Semua' && isset($sumAll['tahap_totals'][$tahap])) {
        $dibelanjakan = $sumAll['tahap_totals'][$tahap];
    }
    $sisa = max(0, $diterima - $sumAll['belanja_total']);
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>SURAT PERNYATAAN TANGGUNG JAWAB MUTLAK (SPTJM)</h1>
      <div class="sub">PENGELOLAAN DANA BANTUAN OPERASIONAL SATUAN PENDIDIKAN (BOSP) TAHUN ANGGARAN <?= $tahun; ?></div>
    </div>

    <p class="bp-p">Yang bertanda tangan di bawah ini:</p>
    <table class="bp-bio indent">
      <tr><td class="lbl">Nama Lengkap</td><td class="sep">:</td><td><strong><?= bosp_h($kepsekNama); ?></strong></td></tr>
      <tr><td class="lbl">NIP</td><td class="sep">:</td><td><?= bosp_h($kepsekNip); ?></td></tr>
      <tr><td class="lbl">Jabatan</td><td class="sep">:</td><td>Kepala <?= bosp_h($kop['kop_baris_3']); ?></td></tr>
      <tr><td class="lbl">NPSN / Alamat</td><td class="sep">:</td><td><?= bosp_h($kop['npsn_nomor'] ?: '-'); ?> · <?= bosp_h($kop['kop_alamat'] ?: '-'); ?></td></tr>
    </table>

    <p class="bp-p">Menyatakan dengan sesungguhnya bahwa saya bertanggung jawab penuh atas penggunaan Dana BOSP Tahun Anggaran <?= $tahun; ?> (<?= bosp_h($tahap); ?>) dengan ringkasan realisasi sebagai berikut:</p>
    <table class="bp-bio indent">
      <tr><td class="lbl">Pagu BOSP Tahun <?= $tahun; ?></td><td class="sep">:</td><td><?= bosp_h(bosp_rupiah($cfg['pagu_tahunan'])); ?></td></tr>
      <tr><td class="lbl">Total Dana Diterima</td><td class="sep">:</td><td><strong><?= bosp_h(bosp_rupiah($diterima)); ?></strong></td></tr>
      <tr><td class="lbl">Realisasi Pengeluaran</td><td class="sep">:</td><td><strong><?= bosp_h(bosp_rupiah($dibelanjakan)); ?></strong></td></tr>
      <tr><td class="lbl">Sisa Saldo Dana</td><td class="sep">:</td><td><?= bosp_h(bosp_rupiah($sisa)); ?></td></tr>
    </table>

    <ol class="bp-list">
      <li>Seluruh dana BOSP telah dikelola dan dibelanjakan sesuai Rencana Kegiatan dan Anggaran Sekolah (RKAS) ARKAS serta Petunjuk Teknis pengelolaan dana BOSP yang berlaku.</li>
      <li>Bukti-bukti pengeluaran (Kwitansi A2, Faktur/Nota, BAST, dan Bukti Setor Pajak/NTPN) telah diarsipkan secara lengkap dan sah di sekolah serta dapat dipertanggungjawabkan apabila dilakukan pemeriksaan oleh instansi berwenang.</li>
      <li>Apabila di kemudian hari ditemukan penyimpangan atau ketidaksesuaian, saya bersedia menerima sanksi dan mengembalikan kerugian negara sesuai peraturan perundang-undangan.</li>
    </ol>
    <p class="bp-p">Demikian Surat Pernyataan Tanggung Jawab Mutlak (SPTJM) ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.</p>

    <div class="bp-sign-2">
      <div></div>
      <div class="bp-sign-col" style="padding-left:14mm">
        <div><?= bosp_h($tempatTtd); ?>, <?= bosp_h(bosp_tgl_indo(date('Y-m-d'))); ?></div>
        <div><strong>Kepala Sekolah</strong></div>
        <div class="bp-sign-gap"><span class="bp-materai">Materai Rp10.000,-</span></div>
        <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
    </div>
  </article>

<?php elseif ($doc === 'cover'):
    $blnCov = $bulan;
    $sumCov = bosp_bku_summary($koneksi, $school_id, $tahun, $blnCov > 0 ? $blnCov : 12);
    $periodeTxt = $blnCov > 0 ? ('BULAN ' . strtoupper(bosp_bulan_nama($blnCov)) . ' TAHUN ANGGARAN ' . $tahun) : ('TAHUN ANGGARAN ' . $tahun);
?>
  <article class="bosp-sheet">
    <div class="bosp-cover-frame">
      <div>
        <?php if ($logoKiriUrl): ?>
          <img src="<?= bosp_h($logoKiriUrl); ?>" alt="Logo" style="width:24mm;height:24mm;object-fit:contain;margin-bottom:8px">
        <?php endif; ?>
        <div style="font-size:12pt;font-weight:700"><?= bosp_h($kop['kop_baris_1']); ?><br><?= bosp_h($kop['kop_baris_2']); ?></div>
      </div>

      <div>
        <?php
          $coverSumber = 'DANA BOSP';
          if ($tahap !== '' && $tahap !== 'Semua') {
              $coverSumber = stripos($tahap, 'BOSP') !== false ? strtoupper($tahap) : ('DANA BOSP — ' . strtoupper($tahap));
          } else {
              $qCovSrc = @mysqli_query($koneksi, "SELECT DISTINCT sumber_dana FROM bosp_rkas WHERE $schWhere AND tahun = $tahun LIMIT 2");
              $srcs = [];
              if ($qCovSrc) while ($rc = mysqli_fetch_assoc($qCovSrc)) $srcs[] = strtoupper((string)$rc['sumber_dana']);
              if (count($srcs) === 1) $coverSumber = 'DANA ' . $srcs[0];
              elseif (count($srcs) > 1) $coverSumber = 'DANA BOSP (' . implode(' & ', $srcs) . ')';
          }
        ?>
        <div style="font-size:18pt;font-weight:800;letter-spacing:.6px;line-height:1.35">SURAT PERTANGGUNGJAWABAN (SPJ)<br><?= bosp_h($coverSumber); ?></div>
        <div style="margin:10px auto;padding:7px 18px;border:2px solid #000;display:inline-block;font-size:12pt;font-weight:700"><?= bosp_h($periodeTxt); ?></div>

        <table class="bp-tbl" style="width:86%;margin:16px auto;text-align:left;font-size:10.5pt">
          <tr><td style="width:45%"><strong>Pagu Anggaran BOSP</strong></td><td class="num"><strong><?= bosp_h(bosp_rupiah($cfg['pagu_tahunan'])); ?></strong></td></tr>
          <tr><td><strong>Total Penerimaan s.d. Periode</strong></td><td class="num"><?= bosp_h(bosp_rupiah($sumCov['terima_total'])); ?></td></tr>
          <tr><td><strong>Total Realisasi Belanja</strong></td><td class="num"><?= bosp_h(bosp_rupiah($sumCov['belanja_total'])); ?></td></tr>
          <tr><td><strong>Saldo Kas Akhir (BKU)</strong></td><td class="num"><?= bosp_h(bosp_rupiah($sumCov['saldo_buku'])); ?></td></tr>
          <tr><td><strong>Total Pajak PPN / PPh</strong></td><td class="num"><?= bosp_h(bosp_rupiah($sumCov['pajak_total'])); ?></td></tr>
        </table>

        <div style="width:86%;margin:0 auto;text-align:left;font-size:9.8pt;line-height:1.5">
          <strong>Kelengkapan Berkas SPJ:</strong><br>
          [ &check; ] Buku Kas Umum (BKU) &amp; Buku Pembantu Pajak &nbsp;&nbsp; [ &check; ] Berita Acara Pemeriksaan Kas<br>
          [ &check; ] Kwitansi A2, Nota/Faktur Toko &amp; BAST &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; [ &check; ] Standing Instruction &amp; Bukti Transfer<br>
          [ &check; ] Kode Billing &amp; BPN/NTPN Setoran Pajak &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; [ &check; ] SPTJM Kepala Sekolah
        </div>
      </div>

      <div>
        <div style="font-size:14pt;font-weight:800"><?= bosp_h($kop['kop_baris_3']); ?></div>
        <div style="font-size:10pt">NPSN: <?= bosp_h($kop['npsn_nomor'] ?: '-'); ?> · <?= bosp_h($kop['kop_alamat'] ?: '-'); ?></div>
        <div class="bp-sign-2" style="margin-top:16px">
          <div class="bp-sign-col" style="text-align:center">
            <div>Mengetahui,<br><strong>Kepala Sekolah</strong></div>
            <div class="bp-sign-gap"></div>
            <div><strong><u><?= bosp_h($kepsekNama); ?></u></strong><br>NIP. <?= bosp_h($kepsekNip); ?></div>
          </div>
          <div class="bp-sign-col" style="text-align:center">
            <div>Disusun Oleh,<br><strong>Bendahara BOSP</strong></div>
            <div class="bp-sign-gap"></div>
            <div><strong><u><?= bosp_h($bendNama); ?></u></strong><br>NIP. <?= bosp_h($bendNip); ?></div>
          </div>
        </div>
      </div>
    </div>
  </article>
<?php endif; ?>

</div>
<?php endif; ?>

<?php if (($_GET['autoprint'] ?? '') === '1' && $errMsg === ''): ?>
<script>window.addEventListener('load', function(){ setTimeout(function(){ window.print(); }, 250); });</script>
<?php endif; ?>
</body>
</html>
