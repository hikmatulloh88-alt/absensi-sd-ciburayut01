<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/_helper.php';
bosp_csrf_token();
if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01'];

bosp_ensure_schema($koneksi);
$kop = bosp_get_kop($koneksi, $school_id, $school_ctx);
$cfg = bosp_get_setting($koneksi, $school_id, $school_ctx, $kop);

$doc = trim((string)($_GET['doc'] ?? 'si'));
$allowedDocs = ['si', 'kwitansi', 'bast', 'pesanan', 'paket_spj', 'bku', 'kas', 'sptjm', 'cover', 'bundel_laporan'];
if (!in_array($doc, $allowedDocs, true)) {
    $doc = 'si';
}

$kertas = in_array(($_GET['kertas'] ?? 'A4'), ['A4', 'F4'], true) ? (string)$_GET['kertas'] : 'A4';
$tahun = max(2020, min(2050, (int)($_GET['tahun'] ?? $cfg['tahun_anggaran'] ?: date('Y'))));
$bulan = max(0, min(12, (int)($_GET['bulan'] ?? date('n'))));
$tahapRaw = trim((string)($_GET['tahap'] ?? 'Semua'));
$sumberRaw = trim((string)($_GET['sumber'] ?? $tahapRaw));
$sumber = ($sumberRaw === '' || strcasecmp($sumberRaw, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($sumberRaw);
$tahap = ($tahapRaw !== '' && strcasecmp($tahapRaw, 'Semua') !== 0) ? $tahapRaw : $sumber;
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
$paketTrxList = [];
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
} elseif (in_array($doc, ['kwitansi', 'bast', 'pesanan', 'paket_spj'], true)) {
    $idsRaw = trim((string)($_GET['ids'] ?? ''));
    if ($doc === 'paket_spj' && $idsRaw !== '') {
        $idArr = [];
        foreach (explode(',', $idsRaw) as $rawOne) {
            $v = max(0, (int)trim($rawOne));
            if ($v > 0) $idArr[$v] = $v;
        }
        if ($idArr) {
            $inSql = implode(',', array_values($idArr));
            $qList = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE id_trx IN ($inSql) AND $schWhere ORDER BY tanggal ASC, id_trx ASC");
            if ($qList) {
                while ($rP = mysqli_fetch_assoc($qList)) {
                    $decP = !empty($rP['items_json']) ? json_decode((string)$rP['items_json'], true) : [];
                    $paketTrxList[] = ['row' => $rP, 'items' => is_array($decP) ? $decP : []];
                }
            }
        }
    } else {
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
            $paketTrxList[] = ['row' => $trxRow, 'items' => $trxItems];
        }
    }
    if (!$trxRow && !$paketTrxList) {
        $errMsg = 'Data transaksi SPJ tidak ditemukan.';
    }
}

$tempatTtd = trim((string)($kop['tempat_ttd'] ?? 'Cigombong')) ?: 'Cigombong';
$siTempatTtd = !empty($school_ctx['kabupaten_kota']) ? trim((string)$school_ctx['kabupaten_kota']) : ($school_id <= 1 ? 'Bogor' : $tempatTtd);
$kepsekNama = trim((string)($cfg['kepsek_nama'] ?: $kop['kepala_sekolah'])) ?: '________________________';
$kepsekNip  = trim((string)($cfg['kepsek_nip'] ?: $kop['nip_kepala'])) ?: '-';
$bendNama   = trim((string)($cfg['bendahara_nama'] ?? '')) ?: '________________________';
$bendNip    = trim((string)($cfg['bendahara_nip'] ?? '')) ?: '-';

$pageTitleMap = [
    'si'             => 'Cetak Standing Instruction (SI) BOSP',
    'kwitansi'       => 'Cetak Kwitansi A2 / Bukti Kas Pengeluaran BOSP',
    'bast'           => 'Cetak Berita Acara Serah Terima (BAST) BOSP',
    'pesanan'        => 'Cetak Surat Pesanan Barang/Jasa BOSP',
    'paket_spj'      => 'Cetak Paket Lengkap SPJ (Pesanan + BAST + Kwitansi A2 Non-SIPLah)',
    'bku'            => 'Cetak Buku Kas Umum (BKU) & Buku Pajak BOSP',
    'kas'            => 'Cetak Berita Acara Pemeriksaan & Penutupan Kas BOSP',
    'sptjm'          => 'Cetak SPTJM Realisasi Dana BOSP',
    'cover'          => 'Cetak Cover Ordner Berkas SPJ BOSP',
    'bundel_laporan' => 'Cetak Bundel Laporan BOSP (Cover + BKU + Pajak + Kas K7C + SPTJM)',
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
.si-p1-title{text-align:center;margin:10px 0 12px;font-size:12.5pt;font-weight:700;letter-spacing:.3px;text-transform:uppercase}
.si-mini-bio{width:100%;border-collapse:collapse;margin:4px 0 10px;font-size:10.8pt;line-height:1.35}
.si-mini-bio td{padding:1px 4px;vertical-align:top}
.si-lamp-hdr{font-size:11pt;font-weight:700;margin:0 0 8px;display:flex;justify-content:space-between;align-items:baseline}
.si-lamp-tbl{width:100%;border-collapse:collapse;margin:4px 0 12px;font-size:9.2pt}
.si-lamp-tbl th,.si-lamp-tbl td{border:1px solid #000;padding:4px 5px;vertical-align:middle}
.si-lamp-tbl th{background:#f8fafc;font-weight:700;text-align:center;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.si-lamp-tbl td.ket-cell{vertical-align:top;white-space:normal;word-break:break-word;line-height:1.3}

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
<?php
  $backTab = in_array($doc, ['si'], true) ? 'si' : (in_array($doc, ['kwitansi', 'bast', 'pesanan', 'paket_spj'], true) ? 'spj' : ($doc === 'bku' ? 'bku' : 'laporan'));
  $backQs = ['tab' => $backTab, 'tahun' => $tahun];
  if ($bulan > 0) $backQs['bulan'] = $bulan;
  if ($sumber !== 'Semua') $backQs['sumber'] = $sumber;
  if ($doc === 'si' && $siRow) $backQs['edit_si'] = (int)$siRow['id_si'];
  if (in_array($doc, ['kwitansi', 'bast', 'pesanan'], true) && $trxRow) $backQs['edit_trx'] = (int)$trxRow['id_trx'];
?>
<div class="no-print-bar">
  <div class="bar-left">
    <a class="btn ghost" href="index.php?<?= bosp_h(http_build_query($backQs)); ?>">← Kembali ke BOSP</a>
    <span class="bar-title"><?= bosp_h($docTitle); ?></span>
  </div>
  <div class="bar-actions">
    <?php
      $qsOther = $_GET;
      $qsOther['kertas'] = ($kertas === 'A4') ? 'F4' : 'A4';
    ?>
    <a class="btn ghost" href="?<?= bosp_h(http_build_query($qsOther)); ?>">📄 Kertas: <?= bosp_h($kertas); ?> (Ubah ke <?= $kertas === 'A4' ? 'F4' : 'A4'; ?>)</a>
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
    $siBankKepada = trim((string)($siRow['bank_tujuan'] ?: ($cfg['nama_bank'] . ' ' . $cfg['cabang_bank'])));
    $siLampShort = trim((string)($siRow['lampiran'] ?? '1 lampiran')) ?: '1 lampiran';
    $siPerihalShort = trim((string)($siRow['perihal'] ?? 'Standing Instruction')) ?: 'Standing Instruction';
    $siNoRekSek = trim((string)($cfg['no_rekening_sekolah'] ?? '')) ?: '________________________';
    $siNmRekSek = trim((string)($cfg['nama_rekening_sekolah'] ?? '')) ?: ('BOS ' . $kop['kop_baris_3']);
    $siSumbStr = trim((string)($siRow['sumber_dana'] ?? 'BOS Reguler'));
    $siSumbClean = trim((string)preg_replace('/^(?:Dana\s+)?(.*?)(?:\s+Tahun\s+Anggaran\s+\d{4})?$/i', '$1', $siSumbStr)) ?: $siSumbStr;
    $siTujClean = trim((string)($siRow['tujuan_penggunaan'] ?? '')) ?: 'Operasional / Pengelolaan Sekolah';
    $allPtkOnly = !empty($siItems);
    foreach ($siItems as $chkIt) {
        $jnsTmp = strtolower(trim((string)($chkIt['jenis_transfer'] ?? '')));
        $anTmp = strtolower(trim((string)($chkIt['atas_nama'] ?? '')));
        if ($jnsTmp === 'va' || strpos($anTmp, 'siplah') !== false) {
            $allPtkOnly = false;
            break;
        }
    }
    $siTargetPhrase = $allPtkOnly ? 'rekening masing-masing pegawai' : 'rekening masing-masing penerima / toko / pegawai';
    $unitShortLabel = ($school_id <= 1 && stripos((string)$kop['kop_baris_3'], 'CIBURAYUT 01') !== false)
        ? 'SDN Ciburayut 01'
        : ucwords(strtolower((string)$kop['kop_baris_3']));
?>
  <!-- HALAMAN 1: SURAT STANDING INSTRUCTION (FORMAT BANK BJB) -->
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="si-p1-title">STANDING INSTRUCTION</div>

    <div class="bp-meta-hdr" style="margin-bottom:14px">
      <table class="bp-meta-tbl">
        <tr><td style="width:21mm">Nomor</td><td style="width:4mm">:</td><td><?= bosp_h($siRow['nomor_surat']); ?></td></tr>
        <tr><td>Perihal</td><td>:</td><td><strong><?= bosp_h($siPerihalShort); ?></strong></td></tr>
        <tr><td>Lampiran</td><td>:</td><td><?= bosp_h($siLampShort); ?></td></tr>
      </table>
      <div class="bp-to-box" style="width:40%">
        Kepada Yth.<br>
        <?= bosp_h($siBankKepada); ?><br>
        Di Tempat
      </div>
    </div>

    <p class="bp-p" style="margin-bottom:4px"><em>Dengan Hormat,</em></p>
    <p class="bp-p" style="margin-bottom:6px">Yang bertanda tangan dibawah ini :</p>

    <table class="si-mini-bio" style="margin-left:6mm;width:calc(100% - 6mm)">
      <tr><td style="width:7mm">1.</td><td style="width:25mm">Nama</td><td style="width:4mm">:</td><td><strong><?= bosp_h($kepsekNama); ?></strong></td></tr>
      <tr><td></td><td>No KTP</td><td>:</td><td><?= bosp_h($cfg['kepsek_nik'] ?: '-'); ?></td></tr>
      <tr><td></td><td>Jabatan</td><td>:</td><td>Kepala Sekolah</td></tr>
      <tr><td></td><td>No</td><td>:</td><td><?= bosp_h($cfg['kepsek_hp'] ?: '-'); ?></td></tr>
      <tr><td colspan="4" style="height:8px"></td></tr>
      <tr><td>2.</td><td>Nama</td><td>:</td><td><strong><?= bosp_h($bendNama); ?></strong></td></tr>
      <tr><td></td><td>No KTP</td><td>:</td><td><?= bosp_h($cfg['bendahara_nik'] ?: '-'); ?></td></tr>
      <tr><td></td><td>Jabatan</td><td>:</td><td>Bendahara Sekolah</td></tr>
      <tr><td></td><td>No</td><td>:</td><td><?= bosp_h($cfg['bendahara_hp'] ?: '-'); ?></td></tr>
    </table>

    <p class="bp-p" style="margin-top:12px">
      Dengan ini menginstruksikan kepada <strong><?= bosp_h($siBankKepada); ?></strong> untuk Mendebet rekening
      <strong><?= bosp_h($siNoRekSek); ?></strong> atas nama <strong><?= bosp_h($siNmRekSek); ?></strong>
      Sebesar <strong>Rp <?= number_format($siTotal, 0, ',', '.'); ?>,- (<?= bosp_h(bosp_terbilang($siTotal)); ?>)</strong>
      yang bersumber dari dana <?= bosp_h($siSumbClean); ?> untuk pembayaran <?= bosp_h($siTujClean); ?>
      dan mohon untuk ditransfer ke <?= bosp_h($siTargetPhrase); ?>.
    </p>

    <p class="bp-p" style="margin-top:10px;margin-bottom:4px">Dengan adanya <em>standing Instruction</em> ini, maka :</p>
    <ol class="bp-list" style="margin-bottom:10px">
      <li>Bank Bjb dibebaskan dari segala akibat yang mungkin timbul dari pelaksanaan pemindahbukuan berdasarkan <em>standing Instruction</em> ini;</li>
      <li>Saya/kami meyakini atas kebenaran data dan informasi pada <em>standing Instruction</em> ini.</li>
    </ol>
    <p class="bp-p">Demikian Surat ini saya buat untuk dipergunakan sebagaimana mestinya.</p>

    <div style="margin-top:14px;text-align:right;font-size:10.5pt;padding-right:8mm">
      <?= bosp_h($siTempatTtd); ?>, <?= bosp_h($siTglIndo); ?>
    </div>
    <div style="text-align:center;font-size:10.5pt;margin-top:2px">Yang memberikan Instruction</div>

    <div style="display:grid;grid-template-columns:1fr auto 1fr;gap:8px;align-items:stretch;margin-top:6px;padding:0 8mm;font-size:10.5pt;break-inside:avoid;page-break-inside:avoid">
      <div class="bp-sign-col">
        <div>Kepala Sekolah</div>
        <div><?= bosp_h($unitShortLabel); ?></div>
        <div class="bp-sign-gap"></div>
        <div><strong><?= bosp_h($kepsekNama); ?></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div style="display:flex;align-items:center;justify-content:center;padding:0 3mm">
        <span class="bp-materai" style="white-space:nowrap;opacity:.8">Materai Rp10.000,-</span>
      </div>
      <div class="bp-sign-col" style="justify-self:end">
        <div>Bendahara BOS</div>
        <div>&nbsp;</div>
        <div class="bp-sign-gap"></div>
        <div><strong><?= bosp_h($bendNama); ?></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>

  <!-- HALAMAN 2: LAMPIRAN : I (FORMAT PORTRAIT) -->
  <article class="bosp-sheet">
    <div class="si-lamp-hdr">
      <span><u>LAMPIRAN : I</u></span>
      <small style="font-weight:400;font-size:9pt">SI No: <?= bosp_h($siRow['nomor_surat']); ?></small>
    </div>

    <table class="si-lamp-tbl">
      <thead>
        <tr>
          <th style="width:26px">No</th>
          <th style="width:108px">Nomor Rekening</th>
          <th style="width:118px">Nama</th>
          <th style="width:48px">Nama Bank</th>
          <th style="width:74px">Nominal</th>
          <th>Ket.</th>
          <th style="width:26px">KB</th>
        </tr>
      </thead>
      <tbody>
        <?php $sumCheck = 0; foreach ($siItems as $idx => $it):
            $nom = (int)($it['nominal'] ?? 0);
            $sumCheck += $nom;
            $itAn = trim((string)($it['atas_nama'] ?? ''));
            $itNama = trim((string)($it['nama'] ?? ''));
            $itJns = trim((string)($it['jenis_transfer'] ?? ''));
            $isVaRow = (strcasecmp($itJns, 'VA') === 0 || stripos($itAn, 'siplah') !== false);
            $dispNama = ($isVaRow && $itAn !== '') ? $itAn : ($itNama !== '' ? $itNama : $itAn);
            $bankDisp = trim((string)($it['bank'] ?? 'BJB'));
            if (strcasecmp($bankDisp, 'Bank BJB') === 0) $bankDisp = 'BJB';
        ?>
        <tr>
          <td class="ctr"><?= $idx + 1; ?></td>
          <td style="font-family:monospace;font-size:8.8pt;white-space:nowrap"><?= bosp_h($it['rekening'] ?? '-'); ?></td>
          <td>
            <?= bosp_h($dispNama ?: '-'); ?>
            <?php if ($isVaRow && $itNama !== '' && strcasecmp($itNama, $dispNama) !== 0 && stripos($itNama, 'siplah') === false): ?>
              <div><small style="color:#475569">(<?= bosp_h($itNama); ?>)</small></div>
            <?php endif; ?>
          </td>
          <td class="ctr"><?= bosp_h($bankDisp ?: 'BJB'); ?></td>
          <td class="num"><?= number_format($nom, 0, ',', '.'); ?></td>
          <td class="ket-cell"><?= bosp_h($it['uraian'] ?? '-'); ?></td>
          <td></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$siItems): ?>
          <tr><td colspan="7" class="ctr">Belum ada baris penerima.</td></tr>
        <?php endif; ?>
        <?php $totLamp = $sumCheck > 0 ? $sumCheck : $siTotal; ?>
        <tr>
          <td colspan="4" class="ctr"><strong>Jumlah</strong></td>
          <td class="num"><strong><?= number_format($totLamp, 0, ',', '.'); ?></strong></td>
          <td class="ctr"><strong><?= bosp_h(bosp_terbilang($totLamp)); ?></strong></td>
          <td></td>
        </tr>
      </tbody>
    </table>

    <div style="margin-top:12px;text-align:right;font-size:10.5pt;padding-right:8mm">
      <?= bosp_h($siTempatTtd); ?>, <?= bosp_h($siTglIndo); ?>
    </div>
    <div style="text-align:center;font-size:10.5pt;margin-top:2px">Yang memberikan Instruction</div>

    <div class="bp-sign-2" style="margin-top:6px;padding:0 8mm">
      <div class="bp-sign-col">
        <div>Kepala Sekolah</div>
        <div><?= bosp_h($unitShortLabel); ?></div>
        <div class="bp-sign-gap" style="height:17mm"></div>
        <div><strong><?= bosp_h($kepsekNama); ?></strong></div>
        <div>NIP. <?= bosp_h($kepsekNip); ?></div>
      </div>
      <div class="bp-sign-col" style="justify-self:end">
        <div>Bendahara BOS</div>
        <div>&nbsp;</div>
        <div class="bp-sign-gap" style="height:17mm"></div>
        <div><strong><?= bosp_h($bendNama); ?></strong></div>
        <div>NIP. <?= bosp_h($bendNip); ?></div>
      </div>
    </div>
  </article>

<?php else:
    $renderKwitansiSheet = function (array $row, array $items) use ($renderKop, $kop, $tempatTtd, $kepsekNama, $kepsekNip, $bendNama, $bendNip): void {
        $bruto = (int)($row['nominal_bruto'] ?? 0);
        $ppn   = (int)($row['ppn'] ?? 0);
        $pph   = (int)($row['pph_nilai'] ?? 0);
        $pajakTot = $ppn + $pph;
        $netto = max(0, $bruto - $pajakTot);
        $tglTrx = bosp_tgl_indo((string)$row['tanggal']);
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>BUKTI KAS PENGELUARAN / KWITANSI (FORMAT A2)</h1>
      <div class="sub">Nomor Bukti: <?= bosp_h($row['no_bukti']); ?> · Tahun Anggaran <?= (int)$row['tahun']; ?></div>
    </div>

    <table class="bp-bio" style="font-size:10.3pt">
      <tr><td class="lbl">Sumber Dana / Tahap</td><td class="sep">:</td><td><?= bosp_h(stripos((string)$row['tahap'], 'BOSP') !== false ? (string)$row['tahap'] : ('Dana BOSP Reguler — ' . (string)$row['tahap'])); ?> (<?= bosp_h($row['cara_bayar']); ?>)</td></tr>
      <tr><td class="lbl">Kegiatan / Program SNP</td><td class="sep">:</td><td><?= bosp_h($row['kode_kegiatan'] ?: '-'); ?></td></tr>
      <tr><td class="lbl">Kode Rekening Belanja</td><td class="sep">:</td><td><?= bosp_h($row['kode_rekening'] ?: '-'); ?></td></tr>
      <tr><td class="lbl">Sudah Terima Dari</td><td class="sep">:</td><td>Kepala Sekolah / Bendahara BOSP <?= bosp_h($kop['kop_baris_3']); ?></td></tr>
      <tr><td class="lbl">Banyaknya Uang (Bruto)</td><td class="sep">:</td><td><strong><em><?= bosp_h(bosp_terbilang($bruto)); ?></em></strong></td></tr>
      <tr><td class="lbl">Untuk Pembayaran</td><td class="sep">:</td><td><strong><?= bosp_h($row['uraian']); ?></strong></td></tr>
      <tr><td class="lbl">Penerima / Penyedia</td><td class="sep">:</td><td><?= bosp_h($row['penerima_nama'] ?: '-'); ?><?= !empty($row['penerima_npwp']) ? ' (NPWP: ' . bosp_h($row['penerima_npwp']) . ')' : ''; ?></td></tr>
    </table>

    <?php if ($items): ?>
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
          <?php foreach ($items as $idx => $item):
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
            <?= $pph > 0 ? bosp_h($row['pph_jenis'] ?: 'PPh') . ' ' . bosp_h(bosp_rupiah($pph)) : ''; ?>
            · <strong>Netto Diterima: <?= bosp_h(bosp_rupiah($netto)); ?></strong>
            <?= !empty($row['ntpn']) ? ' · NTPN: ' . bosp_h($row['ntpn']) : ''; ?>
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
        <div><strong><u><?= bosp_h($row['penerima_nama'] ?: '________________________'); ?></u></strong></div>
        <div><?= !empty($row['penerima_alamat']) ? bosp_h($row['penerima_alamat']) : 'Toko / Pihak Ketiga'; ?></div>
      </div>
    </div>
  </article>
<?php
    };

    $renderBastSheet = function (array $row, array $items) use ($renderKop, $kop, $kepsekNama, $kepsekNip): void {
        $tglTrx = (string)$row['tanggal'];
        $tglIndo = bosp_tgl_indo($tglTrx);
        $hariIndo = bosp_hari_indo($tglTrx);
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>BERITA ACARA SERAH TERIMA BARANG / JASA (BAST)</h1>
      <div class="sub">Nomor: BAST/<?= bosp_h($row['no_bukti']); ?></div>
    </div>

    <p class="bp-p">Pada hari ini <strong><?= bosp_h($hariIndo); ?></strong> tanggal <strong><?= bosp_h($tglIndo); ?></strong>, kami yang bertanda tangan di bawah ini:</p>

    <table class="bp-bio indent">
      <tr><td class="lbl">1. Nama / Penyedia</td><td class="sep">:</td><td><strong><?= bosp_h($row['penerima_nama'] ?: 'Penyedia Barang/Jasa'); ?></strong> (Pihak Kedua / Penyerah)</td></tr>
      <tr><td class="lbl">Alamat / NPWP</td><td class="sep">:</td><td><?= bosp_h($row['penerima_alamat'] ?: '-'); ?><?= !empty($row['penerima_npwp']) ? ' · NPWP: ' . bosp_h($row['penerima_npwp']) : ''; ?></td></tr>
      <tr><td colspan="3" style="height:4px"></td></tr>
      <tr><td class="lbl">2. Nama Kepala Sekolah</td><td class="sep">:</td><td><strong><?= bosp_h($kepsekNama); ?></strong> (Pihak Pertama / Penerima)</td></tr>
      <tr><td class="lbl">NIP / Jabatan</td><td class="sep">:</td><td>NIP. <?= bosp_h($kepsekNip); ?> · Kepala <?= bosp_h($kop['kop_baris_3']); ?></td></tr>
    </table>

    <p class="bp-p">Berdasarkan Bukti Belanja / Surat Pesanan Nomor <strong><?= bosp_h($row['no_bukti']); ?></strong> untuk kegiatan <strong><?= bosp_h($row['uraian']); ?></strong> (Kode Rekening: <?= bosp_h($row['kode_rekening'] ?: '-'); ?>), Pihak Kedua telah menyerahkan barang/hasil pekerjaan kepada Pihak Pertama dan telah diperiksa dalam keadaan lengkap serta baik:</p>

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
        <?php if ($items): foreach ($items as $idx => $item):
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
            <td><?= bosp_h($row['uraian']); ?></td>
            <td class="ctr">1</td>
            <td class="ctr">Paket</td>
            <td class="num"><?= number_format((int)$row['nominal_bruto'], 0, ',', '.'); ?></td>
            <td class="ctr">Baik / Sesuai</td>
          </tr>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="4" style="text-align:right">TOTAL NILAI PENYERAHAN</th>
          <th class="num"><?= bosp_h(bosp_rupiah($row['nominal_bruto'])); ?></th>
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
        <div><strong><u><?= bosp_h($row['penerima_nama'] ?: '________________________'); ?></u></strong></div>
        <div><?= bosp_h($row['penerima_alamat'] ?: 'Penyedia Barang/Jasa'); ?></div>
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
<?php
    };

    $renderPesananSheet = function (array $row, array $items) use ($renderKop, $kop, $tempatTtd, $kepsekNama, $kepsekNip, $bendNama, $bendNip): void {
        $tglIndo = bosp_tgl_indo((string)$row['tanggal']);
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-meta-hdr">
      <table class="bp-meta-tbl">
        <tr><td style="width:20mm">Nomor</td><td style="width:4mm">:</td><td>SP/<?= bosp_h($row['no_bukti']); ?></td></tr>
        <tr><td>Lampiran</td><td>:</td><td>-</td></tr>
        <tr><td>Perihal</td><td>:</td><td><strong>Surat Pesanan Pengadaan Barang / Jasa</strong></td></tr>
      </table>
      <div class="bp-to-box">
        <?= bosp_h($tempatTtd); ?>, <?= bosp_h($tglIndo); ?><br><br>
        Kepada Yth.<br>
        <strong><?= bosp_h($row['penerima_nama'] ?: 'Pimpinan Toko / Penyedia'); ?></strong><br>
        <?= bosp_h($row['penerima_alamat'] ?: 'di Tempat'); ?>
      </div>
    </div>

    <div class="bp-title"><h1>SURAT PESANAN BARANG / JASA</h1></div>

    <p class="bp-p">Dengan hormat,<br>Untuk menunjang pelaksanaan kegiatan <strong><?= bosp_h($row['kode_kegiatan'] ?: $row['uraian']); ?></strong> pada <?= bosp_h($kop['kop_baris_3']); ?> Tahun Anggaran <?= (int)$row['tahun']; ?>, mohon dapat dikirimkan barang/jasa dengan rincian sebagai berikut:</p>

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
        <?php if ($items): foreach ($items as $idx => $item):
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
            <td><?= bosp_h($row['uraian']); ?></td>
            <td class="ctr">1</td>
            <td class="ctr">Paket</td>
            <td class="num"><?= number_format((int)$row['nominal_bruto'], 0, ',', '.'); ?></td>
            <td class="num"><?= number_format((int)$row['nominal_bruto'], 0, ',', '.'); ?></td>
          </tr>
        <?php endif; ?>
      </tbody>
      <tfoot>
        <tr>
          <th colspan="5" style="text-align:right">TOTAL PERKIRAAN PEMESANAN</th>
          <th class="num"><?= bosp_h(bosp_rupiah($row['nominal_bruto'])); ?></th>
        </tr>
      </tfoot>
    </table>

    <p class="bp-p">Barang pesanan harap dikirimkan ke alamat <?= bosp_h($kop['kop_baris_3']); ?> disertai nota/faktur resmi dan kwitansi bermaterai apabila diperlukan. Pembayaran dilakukan melalui <?= bosp_h($row['cara_bayar']); ?> setelah barang diterima dengan baik.</p>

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
<?php
    };

    $renderBkuAndPajakSheets = function () use ($koneksi, $schWhere, $school_id, $tahun, $bulan, $sumber, $renderKop, $tempatTtd, $kepsekNama, $kepsekNip, $bendNama, $bendNip): void {
        $rowsBku = [];
        $saldoAwal = 0;
        $srcCondBku = bosp_sumber_sql_clause($koneksi, 'tahap', $sumber);
        $srcSqlBku = $srcCondBku !== '' ? (' AND ' . $srcCondBku) : '';
        if ($bulan > 0) {
            $prevSum = $bulan > 1 ? bosp_bku_summary($koneksi, $school_id, $tahun, $bulan - 1, $sumber) : ['saldo_buku' => 0];
            $saldoAwal = (int)($prevSum['saldo_buku'] ?? 0);
            $qBku = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE $schWhere AND tahun = $tahun AND MONTH(tanggal) = $bulan $srcSqlBku ORDER BY tanggal ASC, id_trx ASC");
        } else {
            $qBku = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE $schWhere AND tahun = $tahun $srcSqlBku ORDER BY tanggal ASC, id_trx ASC");
        }
        if ($qBku) while ($r = mysqli_fetch_assoc($qBku)) $rowsBku[] = $r;
        $srcLblBku = $sumber !== 'Semua' ? (strtoupper($sumber) . ' · ') : '';
        $periodeLbl = $srcLblBku . ($bulan > 0 ? ('Bulan ' . bosp_bulan_nama($bulan) . ' ') : '') . 'Tahun Anggaran ' . $tahun;
        $pajakRows = array_values(array_filter($rowsBku, function ($r) {
            return ($r['jenis'] ?? '') === 'belanja' && ((int)($r['ppn'] ?? 0) + (int)($r['pph_nilai'] ?? 0)) > 0;
        }));
?>
  <!-- LEMBAR BUKU KAS UMUM (BKU) -->
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>BUKU KAS UMUM (BKU) <?= $sumber !== 'Semua' ? bosp_h(strtoupper($sumber)) : 'DANA BOSP'; ?></h1>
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

  <!-- LEMBAR BUKU PEMBANTU PAJAK -->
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
<?php
    };

    $renderKasSheet = function () use ($koneksi, $school_id, $tahun, $bulan, $sumber, $cfg, $kop, $renderKop, $tempatTtd, $kepsekNama, $kepsekNip, $bendNama, $bendNip): void {
        $blnKas = $bulan > 0 ? $bulan : (int)date('n');
        $sumKas = bosp_bku_summary($koneksi, $school_id, $tahun, $blnKas, $sumber);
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
      <h1>BERITA ACARA PEMERIKSAAN KAS &amp; PENUTUPAN KAS <?= $sumber !== 'Semua' ? bosp_h(strtoupper($sumber)) : 'BOSP'; ?></h1>
      <div class="sub"><?= $sumber !== 'Semua' ? (bosp_h($sumber) . ' · ') : ''; ?>Periode Bulan <?= bosp_h(bosp_bulan_nama($blnKas)); ?> Tahun Anggaran <?= $tahun; ?> (Format K7B / K7C)</div>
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
<?php
    };

    $renderSptjmSheet = function () use ($koneksi, $schWhere, $school_id, $tahun, $tahap, $cfg, $kop, $renderKop, $tempatTtd, $kepsekNama, $kepsekNip): void {
        $sumAll = bosp_bku_summary($koneksi, $school_id, $tahun, 12, $tahap);
        $diterima = (int)$sumAll['terima_total'];
        $dibelanjakan = (int)$sumAll['belanja_total'];
        $sisa = max(0, $diterima - $dibelanjakan);
        $paguSptjm = (int)$cfg['pagu_tahunan'];
        if ($tahap !== 'Semua') {
            $srcCondR = bosp_sumber_sql_clause($koneksi, 'sumber_dana', $tahap);
            if ($srcCondR !== '') {
                $qPg = @mysqli_query($koneksi, "SELECT COALESCE(SUM(anggaran),0) AS tot FROM bosp_rkas WHERE $schWhere AND tahun = $tahun AND $srcCondR");
                if ($qPg && ($rp = mysqli_fetch_assoc($qPg)) && (int)$rp['tot'] > 0) {
                    $paguSptjm = (int)$rp['tot'];
                }
            }
        }
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>SURAT PERNYATAAN TANGGUNG JAWAB MUTLAK (SPTJM)</h1>
      <div class="sub">PENGELOLAAN DANA <?= $tahap !== 'Semua' ? bosp_h(strtoupper($tahap)) : 'BANTUAN OPERASIONAL SATUAN PENDIDIKAN (BOSP)'; ?> TAHUN ANGGARAN <?= $tahun; ?></div>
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
      <tr><td class="lbl">Pagu <?= $tahap !== 'Semua' ? bosp_h($tahap) : 'BOSP'; ?> Tahun <?= $tahun; ?></td><td class="sep">:</td><td><?= bosp_h(bosp_rupiah($paguSptjm)); ?></td></tr>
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
<?php
    };

    $renderCoverSheet = function () use ($koneksi, $schWhere, $school_id, $tahun, $bulan, $tahap, $cfg, $kop, $logoKiriUrl, $kepsekNama, $kepsekNip, $bendNama, $bendNip): void {
        $blnCov = $bulan;
        $sumCov = bosp_bku_summary($koneksi, $school_id, $tahun, $blnCov > 0 ? $blnCov : 12, $tahap);
        $paguCov = (int)$cfg['pagu_tahunan'];
        if ($tahap !== 'Semua') {
            $srcCondC = bosp_sumber_sql_clause($koneksi, 'sumber_dana', $tahap);
            if ($srcCondC !== '') {
                $qPgC = @mysqli_query($koneksi, "SELECT COALESCE(SUM(anggaran),0) AS tot FROM bosp_rkas WHERE $schWhere AND tahun = $tahun AND $srcCondC");
                if ($qPgC && ($rcPg = mysqli_fetch_assoc($qPgC)) && (int)$rcPg['tot'] > 0) $paguCov = (int)$rcPg['tot'];
            }
        }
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
              $qCovSrc = @mysqli_query($koneksi, "SELECT DISTINCT sumber_dana FROM bosp_rkas WHERE $schWhere AND tahun = $tahun LIMIT 4");
              $srcs = [];
              if ($qCovSrc) while ($rc = mysqli_fetch_assoc($qCovSrc)) $srcs[] = strtoupper((string)$rc['sumber_dana']);
              $srcs = array_values(array_unique($srcs));
              if (count($srcs) === 1) $coverSumber = 'DANA ' . $srcs[0];
              elseif (count($srcs) > 1) $coverSumber = 'DANA BOSP (' . implode(' & ', $srcs) . ')';
          }
        ?>
        <div style="font-size:18pt;font-weight:800;letter-spacing:.6px;line-height:1.35">SURAT PERTANGGUNGJAWABAN (SPJ)<br><?= bosp_h($coverSumber); ?></div>
        <div style="margin:10px auto;padding:7px 18px;border:2px solid #000;display:inline-block;font-size:12pt;font-weight:700"><?= bosp_h($periodeTxt); ?></div>

        <table class="bp-tbl" style="width:86%;margin:16px auto;text-align:left;font-size:10.5pt">
          <tr><td style="width:45%"><strong>Pagu Anggaran <?= $tahap !== 'Semua' ? bosp_h($tahap) : 'BOSP'; ?></strong></td><td class="num"><strong><?= bosp_h(bosp_rupiah($paguCov)); ?></strong></td></tr>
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
<?php
    };

    if ($doc === 'kwitansi' && $trxRow) {
        if (bosp_is_siplah_trx($trxRow)) {
?>
  <article class="bosp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">
      <h1>INFO DOKUMEN SPJ SIPLah (TANPA KWITANSI A2)</h1>
      <div class="sub">Nomor Bukti: <?= bosp_h($trxRow['no_bukti']); ?> · Tahun Anggaran <?= (int)$trxRow['tahun']; ?></div>
    </div>
    <div class="bp-box" style="margin:14px 0;font-size:11pt;line-height:1.65">
      <strong>Transaksi ini tercatat melalui SIPLah / Virtual Account (<?= bosp_h($trxRow['cara_bayar'] ?: 'SIPLah'); ?>).</strong><br>
      Sesuai ketentuan SPJ BOSP, pembelian barang/jasa melalui platform <strong>SIPLah</strong> menggunakan bukti resmi dari platform (Invoice / Faktur &amp; BAST SIPLah + Bukti Transfer VA), sehingga <strong>Kwitansi A2 internal sekolah tidak dipakai</strong>.
    </div>
    <table class="bp-bio" style="font-size:10.3pt">
      <tr><td class="lbl">Tanggal</td><td class="sep">:</td><td><?= bosp_h(bosp_tgl_indo((string)$trxRow['tanggal'])); ?></td></tr>
      <tr><td class="lbl">Uraian</td><td class="sep">:</td><td><strong><?= bosp_h($trxRow['uraian']); ?></strong></td></tr>
      <tr><td class="lbl">Penyedia / Toko</td><td class="sep">:</td><td><?= bosp_h($trxRow['penerima_nama'] ?: '-'); ?></td></tr>
      <tr><td class="lbl">Nominal Bruto</td><td class="sep">:</td><td><strong><?= bosp_h(bosp_rupiah($trxRow['nominal_bruto'])); ?></strong></td></tr>
    </table>
    <div class="no-print-bar" style="position:static;background:transparent;box-shadow:none;padding:12px 0 0;justify-content:flex-start;gap:8px">
      <a class="btn primary" href="cetak.php?doc=bast&amp;id=<?= (int)$trxRow['id_trx']; ?>&amp;kertas=<?= bosp_h($kertas); ?>">📄 Buka BAST</a>
      <a class="btn ghost" style="color:#0f172a;border-color:#94a3b8" href="cetak.php?doc=pesanan&amp;id=<?= (int)$trxRow['id_trx']; ?>&amp;kertas=<?= bosp_h($kertas); ?>">📋 Buka Surat Pesanan</a>
      <a class="btn ghost" style="color:#0f172a;border-color:#94a3b8" href="index.php?tab=spj&amp;edit_trx=<?= (int)$trxRow['id_trx']; ?>&amp;tahun=<?= $tahun; ?>">← Kembali ke SPJ</a>
    </div>
  </article>
<?php
        } else {
            $renderKwitansiSheet($trxRow, $trxItems);
        }
    } elseif ($doc === 'bast' && $trxRow) {
        $renderBastSheet($trxRow, $trxItems);
    } elseif ($doc === 'pesanan' && $trxRow) {
        $renderPesananSheet($trxRow, $trxItems);
    } elseif ($doc === 'paket_spj' && $paketTrxList) {
        foreach ($paketTrxList as $pkItem) {
            $renderPesananSheet($pkItem['row'], $pkItem['items']);
            $renderBastSheet($pkItem['row'], $pkItem['items']);
            if (!bosp_is_siplah_trx($pkItem['row'])) {
                $renderKwitansiSheet($pkItem['row'], $pkItem['items']);
            }
        }
    } elseif ($doc === 'bku') {
        $renderBkuAndPajakSheets();
    } elseif ($doc === 'kas') {
        $renderKasSheet();
    } elseif ($doc === 'sptjm') {
        $renderSptjmSheet();
    } elseif ($doc === 'cover') {
        $renderCoverSheet();
    } elseif ($doc === 'bundel_laporan') {
        $renderCoverSheet();
        $renderBkuAndPajakSheets();
        $renderKasSheet();
        $renderSptjmSheet();
    }
endif;
?>

</div>
<?php endif; ?>

<?php if (($_GET['autoprint'] ?? '') === '1' && $errMsg === ''): ?>
<script>window.addEventListener('load', function(){ setTimeout(function(){ window.print(); }, 250); });</script>
<?php endif; ?>
</body>
</html>
