<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/layout.php';
$ctx = bosp_boot(false);
/** @var mysqli $koneksi */
$koneksi   = $ctx['koneksi'];
$school_id = $ctx['school_id'];
$schWhere  = $ctx['schWhere'];
$kop       = $ctx['kop'];
$cfg       = $ctx['cfg'];
$tahun     = $ctx['tahun'];

$doc = trim((string)($_GET['doc'] ?? 'si'));
if (!in_array($doc, ['si', 'paket_spj', 'stock_opname', 'honor_eskul'], true)) $doc = 'si';
$kertas = in_array(($_GET['kertas'] ?? 'A4'), ['A4', 'F4'], true) ? (string)$_GET['kertas'] : 'A4';
$tempatTtd = trim((string)($kop['tempat_ttd'] ?? 'Cigombong')) ?: 'Cigombong';

$logoKiriUrl = (!empty($kop['logo_kiri']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kiri'], '/')))
    ? ('/absensi_sd/' . ltrim($kop['logo_kiri'], '/')) : '';
$logoKananUrl = (!empty($kop['logo_kanan']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kanan'], '/')))
    ? ('/absensi_sd/' . ltrim($kop['logo_kanan'], '/')) : '';

$renderKop = function () use ($kop, $logoKiriUrl, $logoKananUrl): string {
    $h = '<header class="bp-kop">';
    $h .= '<div class="bp-kop-logo">' . ($logoKiriUrl !== '' ? '<img src="' . bosp_h($logoKiriUrl) . '" alt="Logo">' : '') . '</div>';
    $h .= '<div class="bp-kop-text">';
    if (!empty($kop['kop_baris_1'])) $h .= '<div class="bp-k1">' . bosp_h($kop['kop_baris_1']) . '</div>';
    if (!empty($kop['kop_baris_2'])) $h .= '<div class="bp-k2">' . bosp_h($kop['kop_baris_2']) . '</div>';
    $h .= '<div class="bp-k3">' . bosp_h($kop['kop_baris_3']) . '</div>';
    if (!empty($kop['kop_alamat'])) $h .= '<div class="bp-k4">' . bosp_h($kop['kop_alamat']) . '</div>';
    if (!empty($kop['kop_kontak'])) $h .= '<div class="bp-k5">' . bosp_h($kop['kop_kontak']) . '</div>';
    $h .= '</div>';
    $h .= '<div class="bp-kop-logo">' . ($logoKananUrl !== '' ? '<img src="' . bosp_h($logoKananUrl) . '" alt="Logo">' : '') . '</div>';
    $h .= '</header>';
    return $h;
};

// Muat data sesuai jenis dokumen cetak
$errMsg = '';
$siRow = null;
$siItems = [];
$trxRow = null;
$trxItems = [];
$opnRow = null;
$opnData = ['items' => [], 'pemakai' => [], 'sumber_dana' => ''];
$honorRows = [];
$honorMeta = [];

if ($doc === 'si') {
    $id = max(0, (int)($_GET['id'] ?? 0));
    $q = $id > 0
        ? @mysqli_query($koneksi, "SELECT * FROM bosp_si WHERE id_si = $id AND $schWhere LIMIT 1")
        : @mysqli_query($koneksi, "SELECT * FROM bosp_si WHERE $schWhere ORDER BY id_si DESC LIMIT 1");
    $siRow = $q ? mysqli_fetch_assoc($q) : null;
    if ($siRow) {
        $siItems = json_decode((string)($siRow['items_json'] ?? '[]'), true) ?: [];
    } else {
        $errMsg = 'Data Standing Instruction belum ditemukan.';
    }
} elseif ($doc === 'paket_spj') {
    $id = max(0, (int)($_GET['id'] ?? 0));
    $q = $id > 0
        ? @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE id_trx = $id AND $schWhere LIMIT 1")
        : @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE $schWhere AND jenis='belanja' ORDER BY id_trx DESC LIMIT 1");
    $trxRow = $q ? mysqli_fetch_assoc($q) : null;
    if ($trxRow) {
        $trxItems = json_decode((string)($trxRow['items_json'] ?? '[]'), true) ?: [];
        if (!$trxItems) {
            $trxItems = [['nama' => $trxRow['uraian'], 'qty' => 1, 'satuan' => 'paket', 'harga' => (int)$trxRow['nominal_bruto'], 'subtotal' => (int)$trxRow['nominal_bruto']]];
        }
    } else {
        $errMsg = 'Data transaksi SPJ tidak ditemukan.';
    }
} elseif ($doc === 'stock_opname') {
    $id = max(0, (int)($_GET['id'] ?? 0));
    $q = $id > 0
        ? @mysqli_query($koneksi, "SELECT * FROM bosp_stok_opname WHERE id_opname = $id AND $schWhere LIMIT 1")
        : @mysqli_query($koneksi, "SELECT * FROM bosp_stok_opname WHERE $schWhere ORDER BY id_opname DESC LIMIT 1");
    $opnRow = $q ? mysqli_fetch_assoc($q) : null;
    if ($opnRow) {
        $dec = json_decode((string)($opnRow['items_json'] ?? '{}'), true);
        if (is_array($dec)) {
            $opnData['items'] = is_array($dec['items'] ?? null) ? $dec['items'] : [];
            $opnData['pemakai'] = is_array($dec['pemakai'] ?? null) ? $dec['pemakai'] : [];
            $opnData['sumber_dana'] = (string)($opnRow['sumber_dana'] ?: ($dec['sumber_dana'] ?? 'BOSP Reguler'));
        }
    } else {
        $errMsg = 'Data Stock Opname belum ditemukan.';
    }
} elseif ($doc === 'honor_eskul') {
    $no = trim((string)($_GET['no'] ?? ''));
    if ($no !== '') {
        $st = @mysqli_prepare($koneksi, "SELECT * FROM bosp_honor_bayar WHERE no_daftar = ? AND $schWhere ORDER BY id_honor ASC");
        if ($st) {
            mysqli_stmt_bind_param($st, 's', $no);
            mysqli_stmt_execute($st);
            $rs = mysqli_stmt_get_result($st);
            while ($rs && ($rw = mysqli_fetch_assoc($rs))) $honorRows[] = $rw;
            mysqli_stmt_close($st);
        }
    } else {
        $qL = @mysqli_query($koneksi, "SELECT no_daftar FROM bosp_honor_bayar WHERE $schWhere ORDER BY id_honor DESC LIMIT 1");
        if ($qL && ($rl = mysqli_fetch_assoc($qL))) {
            $noL = (string)$rl['no_daftar'];
            $st = @mysqli_prepare($koneksi, "SELECT * FROM bosp_honor_bayar WHERE no_daftar = ? AND $schWhere ORDER BY id_honor ASC");
            if ($st) {
                mysqli_stmt_bind_param($st, 's', $noL);
                mysqli_stmt_execute($st);
                $rs = mysqli_stmt_get_result($st);
                while ($rs && ($rw = mysqli_fetch_assoc($rs))) $honorRows[] = $rw;
                mysqli_stmt_close($st);
            }
        }
    }
    if ($honorRows) {
        $honorMeta = $honorRows[0];
    } else {
        $errMsg = 'Data Honorarium Ekskul belum ditemukan.';
    }
}

$pageSizeCss = $kertas === 'F4' ? '215mm 330mm' : '210mm 297mm';
$pageWidthCss = $kertas === 'F4' ? '215mm' : '210mm';
$backUrlMap = ['si' => 'si.php', 'paket_spj' => 'spj.php', 'stock_opname' => 'stockopname.php', 'honor_eskul' => 'honor.php'];
$backUrl = ($backUrlMap[$doc] ?? 'index.php') . '?' . bosp_qs($ctx);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Cetak <?= bosp_h(strtoupper($doc)); ?> — <?= bosp_h($kop['kop_baris_3'] ?? 'SDN Ciburayut 01'); ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#e2e8f0;font-family:"Times New Roman",Times,serif;color:#111;font-size:11.5pt;line-height:1.45}
.bp-toolbar{position:sticky;top:0;z-index:99;background:#0f172a;color:#f8fafc;padding:10px 16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;font-family:Arial,sans-serif;font-size:13px}
.bp-tbtn{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:8px;border:none;font-weight:700;cursor:pointer;text-decoration:none;font-size:12.5px}
.bp-sheet{width:<?= $pageWidthCss; ?>;min-height:285mm;margin:16px auto;background:#fff;padding:14mm 16mm;box-shadow:0 10px 30px rgba(0,0,0,.18);page-break-after:always}
.bp-sheet:last-child{page-break-after:auto}
.bp-kop{display:grid;grid-template-columns:68px 1fr 68px;align-items:center;gap:10px;border-bottom:3px double #111;padding-bottom:8px;margin-bottom:14px;text-align:center}
.bp-kop-logo img{max-width:64px;max-height:64px;object-fit:contain}
.bp-k1{font-size:11pt;font-weight:700;text-transform:uppercase}
.bp-k2{font-size:11.5pt;font-weight:700;text-transform:uppercase}
.bp-k3{font-size:14pt;font-weight:800;text-transform:uppercase}
.bp-k4,.bp-k5{font-size:9.5pt}
.bp-title{text-align:center;font-weight:800;font-size:12.5pt;text-transform:uppercase;text-decoration:underline;margin:8px 0 4px}
.bp-sub{text-align:center;font-size:10.5pt;margin:0 0 12px}
table.bp-ptbl{width:100%;border-collapse:collapse;margin:10px 0;font-size:10.5pt}
table.bp-ptbl th,table.bp-ptbl td{border:1px solid #111;padding:6px 8px;vertical-align:middle}
table.bp-ptbl th{background:#f1f5f9;font-weight:700;text-align:center}
.bp-r{text-align:right;white-space:nowrap}
.bp-c{text-align:center}
.bp-ttd-grid{display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-top:26px;text-align:center}
.bp-ttd-space{height:64px}
@page{size:<?= $pageSizeCss; ?>;margin:10mm}
@media print{
  body{background:#fff}
  .bp-toolbar{display:none!important}
  .bp-sheet{width:auto;min-height:auto;margin:0;padding:0;box-shadow:none}
}
</style>
</head>
<body>
<div class="bp-toolbar">
  <div>🖨️ <strong>Pratinjau Cetak (<?= bosp_h($kertas); ?>)</strong></div>
  <div style="display:flex;gap:8px;flex-wrap:wrap">
    <a class="bp-tbtn" style="background:#334155;color:#fff" href="<?= bosp_h($backUrl); ?>">← Kembali</a>
    <a class="bp-tbtn" style="background:#475569;color:#fff" href="?<?= bosp_h(http_build_query(array_merge($_GET, ['kertas' => $kertas === 'A4' ? 'F4' : 'A4']))); ?>">📄 Ganti <?= $kertas === 'A4' ? 'F4' : 'A4'; ?></a>
    <button type="button" class="bp-tbtn" style="background:#10b981;color:#fff" onclick="window.print()">🖨️ Cetak Sekarang</button>
  </div>
</div>

<?php if ($errMsg !== ''): ?>
  <div class="bp-sheet"><h2>⚠️ <?= bosp_h($errMsg); ?></h2></div>
<?php elseif ($doc === 'si' && $siRow): ?>
  <!-- HALAMAN 1: SURAT STANDING INSTRUCTION -->
  <section class="bp-sheet">
    <?= $renderKop(); ?>
    <div style="display:flex;justify-content:space-between;margin-bottom:14px">
      <table>
        <tr><td style="width:90px">Nomor</td><td>: <?= bosp_h($siRow['nomor_surat']); ?></td></tr>
        <tr><td>Lampiran</td><td>: <?= bosp_h($siRow['lampiran'] ?: '1 berkas'); ?></td></tr>
        <tr><td>Perihal</td><td>: <strong><?= bosp_h($siRow['perihal'] ?: 'Standing Instruction'); ?></strong></td></tr>
      </table>
      <div><?= bosp_h($tempatTtd . ', ' . bosp_tgl_indo($siRow['tanggal_surat'])); ?></div>
    </div>

    <div style="margin-bottom:14px">
      Kepada Yth.<br>
      <strong>Pimpinan <?= bosp_h($siRow['bank_tujuan'] ?: $cfg['nama_bank']); ?></strong><br>
      di Tempat
    </div>

    <p>Dengan hormat,</p>
    <p style="text-align:justify">
      Sehubungan dengan pelaksanaan kegiatan pengelolaan dana <strong><?= bosp_h($siRow['sumber_dana']); ?></strong> pada <strong><?= bosp_h($kop['kop_baris_3']); ?></strong> Tahun Anggaran <strong><?= (int)$siRow['tahun']; ?></strong>, bersama ini kami mohon kepada pihak Bank untuk melakukan pemindahbukuan dana dari rekening sekolah berikut:
    </p>
    <table style="margin:8px 0 12px 18px">
      <tr><td style="width:170px">Nama Rekening</td><td>: <strong><?= bosp_h($cfg['nama_rekening_sekolah']); ?></strong></td></tr>
      <tr><td>Nomor Rekening</td><td>: <strong><?= bosp_h($cfg['no_rekening_sekolah']); ?></strong> (<?= bosp_h($cfg['nama_bank']); ?>)</td></tr>
      <tr><td>Jumlah Total</td><td>: <strong><?= bosp_h(bosp_rupiah($siRow['total_nominal'])); ?></strong> (<em><?= bosp_h(bosp_terbilang($siRow['total_nominal'])); ?></em>)</td></tr>
      <tr><td>Keperluan</td><td>: <?= bosp_h($siRow['tujuan_penggunaan']); ?></td></tr>
    </table>
    <p>Dana tersebut agar dipindahbukukan ke daftar rekening penerima terlampir (<?= count($siItems); ?> tujuan transfer). Atas kerja sama yang baik, kami ucapkan terima kasih.</p>

    <div class="bp-ttd-grid">
      <div>Mengetahui,<br>Kepala Sekolah<div class="bp-ttd-space"></div><strong><u><?= bosp_h($cfg['kepsek_nama']); ?></u></strong><br>NIP. <?= bosp_h($cfg['kepsek_nip'] ?: '-'); ?></div>
      <div>Bendahara Sekolah<div class="bp-ttd-space"></div><strong><u><?= bosp_h($cfg['bendahara_nama']); ?></u></strong><br>NIP. <?= bosp_h($cfg['bendahara_nip'] ?: '-'); ?></div>
    </div>
  </section>

  <!-- HALAMAN 2: LAMPIRAN REKENING TRANSFER SI -->
  <section class="bp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">LAMPIRAN STANDING INSTRUCTION</div>
    <p class="bp-sub">Nomor: <?= bosp_h($siRow['nomor_surat']); ?> · Tanggal: <?= bosp_h(bosp_tgl_indo($siRow['tanggal_surat'])); ?> · Sumber: <?= bosp_h($siRow['sumber_dana']); ?></p>
    <table class="bp-ptbl">
      <thead>
        <tr>
          <th style="width:32px">No</th>
          <th>Nama Penerima / Penyedia</th>
          <th>Bank &amp; No. Rekening / VA</th>
          <th>Uraian Pembayaran</th>
          <th>Nominal (Rp)</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($siItems as $i => $it): ?>
          <tr>
            <td class="bp-c"><?= $i + 1; ?></td>
            <td><strong><?= bosp_h($it['nama'] ?? ''); ?></strong><?= !empty($it['atas_nama']) ? ('<br><small>a.n. ' . bosp_h($it['atas_nama']) . '</small>') : ''; ?></td>
            <td><?= bosp_h($it['bank'] ?? $cfg['nama_bank']); ?><br><strong><?= bosp_h($it['rekening'] ?? '-'); ?></strong> <small>(<?= bosp_h($it['jenis_transfer'] ?? 'Rek'); ?>)</small></td>
            <td><?= bosp_h($it['uraian'] ?? ''); ?></td>
            <td class="bp-r"><strong><?= bosp_h(bosp_rupiah($it['nominal'] ?? 0)); ?></strong></td>
          </tr>
        <?php endforeach; ?>
        <tr>
          <th colspan="4" style="text-align:right">TOTAL PEMINDAHBUKUAN</th>
          <th class="bp-r"><?= bosp_h(bosp_rupiah($siRow['total_nominal'])); ?></th>
        </tr>
      </tbody>
    </table>
    <p><em>Terbilang: <?= bosp_h(bosp_terbilang($siRow['total_nominal'])); ?>.</em></p>
    <div class="bp-ttd-grid">
      <div>Kepala Sekolah<div class="bp-ttd-space"></div><strong><u><?= bosp_h($cfg['kepsek_nama']); ?></u></strong><br>NIP. <?= bosp_h($cfg['kepsek_nip'] ?: '-'); ?></div>
      <div>Bendahara Sekolah<div class="bp-ttd-space"></div><strong><u><?= bosp_h($cfg['bendahara_nama']); ?></u></strong><br>NIP. <?= bosp_h($cfg['bendahara_nip'] ?: '-'); ?></div>
    </div>
  </section>

<?php elseif ($doc === 'paket_spj' && $trxRow):
    $isSiplah = bosp_is_siplah_trx($trxRow);
    $netto = max(0, (int)$trxRow['nominal_bruto'] - (int)$trxRow['ppn'] - (int)$trxRow['pph_nilai']);
?>
  <!-- 1. SURAT PESANAN -->
  <section class="bp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">SURAT PESANAN BARANG / JASA</div>
    <p class="bp-sub">Nomor Bukti: <?= bosp_h($trxRow['no_bukti']); ?> · Tanggal: <?= bosp_h(bosp_tgl_indo($trxRow['tanggal'])); ?></p>
    <p>Kepada Yth. <strong><?= bosp_h($trxRow['penerima_nama'] ?: 'Penyedia Barang/Jasa'); ?></strong><?= !empty($trxRow['penerima_alamat']) ? (' (' . bosp_h($trxRow['penerima_alamat']) . ')') : ''; ?>,</p>
    <p>Harap disediakan barang/jasa untuk keperluan <strong><?= bosp_h($trxRow['uraian']); ?></strong> (Sumber Dana: <?= bosp_h($trxRow['tahap']); ?>) dengan rincian:</p>
    <table class="bp-ptbl">
      <thead><tr><th style="width:32px">No</th><th>Nama Barang / Jasa</th><th style="width:85px">Qty</th><th>Harga Satuan</th><th>Jumlah (Rp)</th></tr></thead>
      <tbody>
        <?php foreach ($trxItems as $idx => $ti): ?>
          <tr>
            <td class="bp-c"><?= $idx + 1; ?></td>
            <td><?= bosp_h($ti['nama'] ?? ''); ?></td>
            <td class="bp-c"><?= bosp_h(($ti['qty'] ?? 1) . ' ' . ($ti['satuan'] ?? '')); ?></td>
            <td class="bp-r"><?= bosp_h(bosp_rupiah($ti['harga'] ?? 0)); ?></td>
            <td class="bp-r"><?= bosp_h(bosp_rupiah($ti['subtotal'] ?? ((float)($ti['qty'] ?? 1) * (int)($ti['harga'] ?? 0)))); ?></td>
          </tr>
        <?php endforeach; ?>
        <tr><th colspan="4" style="text-align:right">TOTAL PESANAN</th><th class="bp-r"><?= bosp_h(bosp_rupiah($trxRow['nominal_bruto'])); ?></th></tr>
      </tbody>
    </table>
    <div class="bp-ttd-grid">
      <div>Penerima Pesanan,<div class="bp-ttd-space"></div><strong><u><?= bosp_h($trxRow['penerima_nama'] ?: 'Penyedia'); ?></u></strong></div>
      <div><?= bosp_h($tempatTtd . ', ' . bosp_tgl_indo($trxRow['tanggal'])); ?><br>Kepala Sekolah<div class="bp-ttd-space"></div><strong><u><?= bosp_h($cfg['kepsek_nama']); ?></u></strong><br>NIP. <?= bosp_h($cfg['kepsek_nip'] ?: '-'); ?></div>
    </div>
  </section>

  <!-- 2. BERITA ACARA SERAH TERIMA (BAST) -->
  <section class="bp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">BERITA ACARA SERAH TERIMA BARANG / JASA</div>
    <p class="bp-sub">Nomor: BAST/<?= bosp_h($trxRow['no_bukti']); ?> · Sumber: <?= bosp_h($trxRow['tahap']); ?></p>
    <p style="text-align:justify">
      Pada hari ini <strong><?= bosp_h(bosp_hari_indo($trxRow['tanggal'])); ?></strong> tanggal <strong><?= bosp_h(bosp_tgl_indo($trxRow['tanggal'])); ?></strong>, telah dilakukan serah terima pekerjaan/barang untuk keperluan <strong><?= bosp_h($trxRow['uraian']); ?></strong> dari pihak penyedia <strong><?= bosp_h($trxRow['penerima_nama'] ?: 'Penyedia'); ?></strong> kepada <strong><?= bosp_h($kop['kop_baris_3']); ?></strong> dalam kondisi baik dan lengkap sesuai pesanan senilai <strong><?= bosp_h(bosp_rupiah($trxRow['nominal_bruto'])); ?></strong>.
    </p>
    <table class="bp-ptbl">
      <thead><tr><th style="width:32px">No</th><th>Uraian Barang / Jasa</th><th style="width:90px">Volume</th><th>Keterangan</th></tr></thead>
      <tbody>
        <?php foreach ($trxItems as $idx => $ti): ?>
          <tr>
            <td class="bp-c"><?= $idx + 1; ?></td>
            <td><?= bosp_h($ti['nama'] ?? ''); ?></td>
            <td class="bp-c"><?= bosp_h(($ti['qty'] ?? 1) . ' ' . ($ti['satuan'] ?? '')); ?></td>
            <td class="bp-c">Diterima baik &amp; lengkap</td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="bp-ttd-grid">
      <div>Yang Menyerahkan (Penyedia),<div class="bp-ttd-space"></div><strong><u><?= bosp_h($trxRow['penerima_nama'] ?: 'Penyedia'); ?></u></strong></div>
      <div>Yang Menerima (Bendahara/Pengelola),<div class="bp-ttd-space"></div><strong><u><?= bosp_h($cfg['bendahara_nama']); ?></u></strong><br>NIP. <?= bosp_h($cfg['bendahara_nip'] ?: '-'); ?></div>
    </div>
  </section>

  <?php if (!$isSiplah): ?>
  <!-- 3. KWITANSI A2 (KHUSUS NON-SIPLAH) -->
  <section class="bp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">KWITANSI PEMBAYARAN (MODEL A2)</div>
    <p class="bp-sub">No. Bukti: <?= bosp_h($trxRow['no_bukti']); ?> · Sumber Dana: <?= bosp_h($trxRow['tahap']); ?> · TA <?= (int)$trxRow['tahun']; ?></p>
    <table style="width:100%;margin:12px 0;line-height:1.8">
      <tr><td style="width:170px">Sudah Terima Dari</td><td>: Bendahara <?= bosp_h($kop['kop_baris_3']); ?></td></tr>
      <tr><td>Banyaknya Uang</td><td>: <strong><em><?= bosp_h(bosp_terbilang($trxRow['nominal_bruto'])); ?></em></strong></td></tr>
      <tr><td>Untuk Pembayaran</td><td>: <?= bosp_h($trxRow['uraian']); ?></td></tr>
      <tr><td>Bruto / Pajak / Netto</td><td>: Bruto <?= bosp_h(bosp_rupiah($trxRow['nominal_bruto'])); ?> · Pajak <?= bosp_h(bosp_rupiah((int)$trxRow['ppn'] + (int)$trxRow['pph_nilai'])); ?> · <strong>Diterima <?= bosp_h(bosp_rupiah($netto)); ?></strong></td></tr>
    </table>
    <div class="bp-ttd-grid" style="grid-template-columns:1fr 1fr 1fr">
      <div>Mengetahui/Setuju Bayar,<br>Kepala Sekolah<div class="bp-ttd-space"></div><strong><u><?= bosp_h($cfg['kepsek_nama']); ?></u></strong><br>NIP. <?= bosp_h($cfg['kepsek_nip'] ?: '-'); ?></div>
      <div>Lunas Dibayar,<br>Bendahara<div class="bp-ttd-space"></div><strong><u><?= bosp_h($cfg['bendahara_nama']); ?></u></strong><br>NIP. <?= bosp_h($cfg['bendahara_nip'] ?: '-'); ?></div>
      <div><?= bosp_h($tempatTtd . ', ' . bosp_tgl_indo($trxRow['tanggal'])); ?><br>Yang Menerima,<div class="bp-ttd-space"></div><strong><u><?= bosp_h($trxRow['penerima_nama'] ?: 'Penerima'); ?></u></strong></div>
    </div>
  </section>
  <?php endif; ?>

<?php elseif ($doc === 'stock_opname' && $opnRow): ?>
  <!-- STOCK OPNAME SIMPEL (BARANG RAPBS + PEMAKAI BERTANDA TANGAN) -->
  <section class="bp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">STOCK OPNAME &amp; TANDA TERIMA PEMAKAI BARANG</div>
    <p class="bp-sub">Nomor: <?= bosp_h($opnRow['nomor_ba']); ?> · Bulan <?= bosp_h(bosp_bulan_nama((int)$opnRow['bulan'])); ?> <?= (int)$opnRow['tahun']; ?> · Sumber: <?= bosp_h($opnData['sumber_dana']); ?></p>

    <?php if (!empty($opnData['items'])): ?>
      <strong style="display:block;margin-top:8px">A. Rekap Barang (Sumber RAPBS)</strong>
      <table class="bp-ptbl">
        <thead>
          <tr><th style="width:32px">No</th><th>Nama Barang</th><th style="width:70px">Satuan</th><th style="width:70px">Masuk</th><th style="width:70px">Dipakai</th><th style="width:70px">Sisa</th><th>Keterangan</th></tr>
        </thead>
        <tbody>
          <?php foreach ($opnData['items'] as $idx => $it): ?>
            <tr>
              <td class="bp-c"><?= $idx + 1; ?></td>
              <td><?= bosp_h($it['nama'] ?? ''); ?></td>
              <td class="bp-c"><?= bosp_h($it['satuan'] ?? 'pcs'); ?></td>
              <td class="bp-c"><?= bosp_h($it['masuk'] ?? 0); ?></td>
              <td class="bp-c"><?= bosp_h($it['dipakai'] ?? 0); ?></td>
              <td class="bp-c"><strong><?= bosp_h($it['sisa'] ?? 0); ?></strong></td>
              <td><?= bosp_h($it['ket'] ?? ''); ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>

    <?php if (!empty($opnData['pemakai'])): ?>
      <strong style="display:block;margin-top:14px">B. Daftar Pemakai / Penerima Barang (Bertanda Tangan)</strong>
      <table class="bp-ptbl">
        <thead>
          <tr><th style="width:32px">No</th><th>Nama Pemakai</th><th>Jabatan / Bagian</th><th>Barang yang Dipakai</th><th style="width:70px">Jumlah</th><th style="width:170px">Tanda Tangan</th></tr>
        </thead>
        <tbody>
          <?php foreach ($opnData['pemakai'] as $idx => $pm): $n = $idx + 1; ?>
            <tr>
              <td class="bp-c" style="height:36px"><?= $n; ?></td>
              <td><strong><?= bosp_h($pm['nama'] ?? ''); ?></strong></td>
              <td><?= bosp_h($pm['jabatan'] ?? ''); ?></td>
              <td><?= bosp_h($pm['barang'] ?? ''); ?></td>
              <td class="bp-c"><?= bosp_h($pm['qty'] ?? ''); ?></td>
              <td style="font-size:9.5pt;vertical-align:top;padding:4px 8px;text-align:<?= ($n % 2 === 1) ? 'left' : 'center'; ?>"><?= $n; ?>. ..............</td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>

    <div class="bp-ttd-grid">
      <div>Mengetahui,<br>Kepala Sekolah<div class="bp-ttd-space"></div><strong><u><?= bosp_h($cfg['kepsek_nama']); ?></u></strong><br>NIP. <?= bosp_h($cfg['kepsek_nip'] ?: '-'); ?></div>
      <div><?= bosp_h($tempatTtd . ', ' . bosp_tgl_indo($opnRow['tanggal'])); ?><br>Pengelola Barang<div class="bp-ttd-space"></div><strong><u><?= bosp_h($opnRow['petugas_nama'] ?: $cfg['bendahara_nama']); ?></u></strong></div>
    </div>
  </section>

<?php elseif ($doc === 'honor_eskul' && $honorMeta):
    $totKotor = 0; $totPajak = 0; $totBersih = 0;
    foreach ($honorRows as $hr) {
        $totKotor += (int)$hr['jumlah_kotor'];
        $totPajak += (int)$hr['potongan_pajak'];
        $totBersih += (int)$hr['jumlah_bersih'];
    }
?>
  <!-- DAFTAR PENERIMAAN HONOR EKSKUL + TTD -->
  <section class="bp-sheet">
    <?= $renderKop(); ?>
    <div class="bp-title">DAFTAR PENERIMAAN HONORARIUM EKSTRAKURIKULER</div>
    <p class="bp-sub">No: <?= bosp_h($honorMeta['no_daftar']); ?> · Bulan <?= bosp_h(bosp_bulan_nama((int)$honorMeta['bulan'])); ?> <?= (int)$honorMeta['tahun']; ?> · Sumber: <?= bosp_h($honorMeta['sumber_dana']); ?></p>
    <table class="bp-ptbl">
      <thead>
        <tr>
          <th style="width:32px">No</th>
          <th>Nama Pembina / Pelatih</th>
          <th>Ekskul</th>
          <th style="width:60px">Hadir</th>
          <th>Tarif (Rp)</th>
          <th>Bruto (Rp)</th>
          <th>PPh (Rp)</th>
          <th>Diterima (Rp)</th>
          <th style="width:160px">Tanda Tangan</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($honorRows as $idx => $hr): $n = $idx + 1; ?>
          <tr>
            <td class="bp-c" style="height:38px"><?= $n; ?></td>
            <td><strong><?= bosp_h($hr['nama_pembina']); ?></strong></td>
            <td><?= bosp_h($hr['nama_ekskul']); ?></td>
            <td class="bp-c"><?= bosp_h(rtrim(rtrim((string)$hr['jumlah_satuan'], '0'), '.')); ?></td>
            <td class="bp-r"><?= bosp_h(bosp_rupiah($hr['tarif_satuan'])); ?></td>
            <td class="bp-r"><?= bosp_h(bosp_rupiah($hr['jumlah_kotor'])); ?></td>
            <td class="bp-r"><?= bosp_h(bosp_rupiah($hr['potongan_pajak'])); ?></td>
            <td class="bp-r"><strong><?= bosp_h(bosp_rupiah($hr['jumlah_bersih'])); ?></strong></td>
            <td style="font-size:9.5pt;vertical-align:top;padding:4px 8px;text-align:<?= ($n % 2 === 1) ? 'left' : 'center'; ?>"><?= $n; ?>. ............</td>
          </tr>
        <?php endforeach; ?>
        <tr>
          <th colspan="5" style="text-align:right">TOTAL</th>
          <th class="bp-r"><?= bosp_h(bosp_rupiah($totKotor)); ?></th>
          <th class="bp-r"><?= bosp_h(bosp_rupiah($totPajak)); ?></th>
          <th class="bp-r"><?= bosp_h(bosp_rupiah($totBersih)); ?></th>
          <th></th>
        </tr>
      </tbody>
    </table>
    <p><em>Terbilang: <?= bosp_h(bosp_terbilang($totBersih)); ?>.</em></p>
    <div class="bp-ttd-grid">
      <div>Mengetahui/Setuju Bayar,<br>Kepala Sekolah<div class="bp-ttd-space"></div><strong><u><?= bosp_h($cfg['kepsek_nama']); ?></u></strong><br>NIP. <?= bosp_h($cfg['kepsek_nip'] ?: '-'); ?></div>
      <div><?= bosp_h($tempatTtd . ', ' . bosp_tgl_indo($honorMeta['tanggal_bayar'])); ?><br>Lunas Dibayar, Bendahara<div class="bp-ttd-space"></div><strong><u><?= bosp_h($cfg['bendahara_nama']); ?></u></strong><br>NIP. <?= bosp_h($cfg['bendahara_nip'] ?: '-'); ?></div>
    </div>
  </section>
<?php endif; ?>
</body>
</html>
