<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/layout.php';
$ctx = bosp_boot(false);
/** @var mysqli $koneksi */
$koneksi   = $ctx['koneksi'];
$school_id = $ctx['school_id'];
$schWhere  = $ctx['schWhere'];
$tahun     = $ctx['tahun'];
$bulan     = $ctx['bulan'];
$sumber    = $ctx['sumber'];
$uid       = $ctx['uid'];

$justAddedCart = null;
$justDeletedIds = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['aksi'] ?? ''), ['simpan_spj', 'hapus_spj', 'hapus_spj_massal'], true)) {
    if (!bosp_verify_csrf()) {
        $ctx['pesan'] = 'Sesi kedaluwarsa, silakan muat ulang.';
        $ctx['tipe'] = 'error';
    } elseif ((string)$_POST['aksi'] === 'hapus_spj') {
        $delId = max(0, (int)($_POST['id_trx'] ?? 0));
        if ($delId > 0) {
            @mysqli_query($koneksi, "DELETE FROM bosp_transaksi WHERE id_trx = $delId AND $schWhere LIMIT 1");
            bosp_recalc_rkas_realisasi($koneksi, $school_id, $tahun);
            $justDeletedIds[] = $delId;
            $ctx['pesan'] = 'Transaksi SPJ dihapus.';
        }
    } elseif ((string)$_POST['aksi'] === 'hapus_spj_massal') {
        $ids = bosp_parse_id_csv((string)($_POST['ids_csv'] ?? ''));
        if ($ids) {
            $inSql = implode(',', $ids);
            @mysqli_query($koneksi, "DELETE FROM bosp_transaksi WHERE id_trx IN ($inSql) AND $schWhere");
            $affS = max(0, (int)mysqli_affected_rows($koneksi));
            bosp_recalc_rkas_realisasi($koneksi, $school_id, $tahun);
            $justDeletedIds = $ids;
            $ctx['pesan'] = "Berhasil menghapus {$affS} transaksi SPJ terpilih.";
        }
    } else {
        $idTrx  = max(0, (int)($_POST['id_trx'] ?? 0));
        $tgl    = trim((string)($_POST['tanggal'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = date('Y-m-d');
        $yrT    = (int)date('Y', strtotime($tgl) ?: time());
        $srcRaw = trim((string)($_POST['tahap'] ?? ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler')));
        $tahap  = strcasecmp($srcRaw, 'Lainnya') === 0 ? 'Lainnya' : bosp_normalize_sumber_dana($srcRaw);
        $noBkt  = mb_substr(trim((string)($_POST['no_bukti'] ?? '')), 0, 80);
        if ($noBkt === '') $noBkt = bosp_next_bukti_no($koneksi, $school_id, $tgl, 'belanja');
        $ur     = mb_substr(trim((string)($_POST['uraian'] ?? '')), 0, 255);
        $idRek  = max(0, (int)($_POST['id_rekanan'] ?? 0));
        $penNm  = mb_substr(trim((string)($_POST['penerima_nama'] ?? '')), 0, 160);
        $penAlm = mb_substr(trim((string)($_POST['penerima_alamat'] ?? '')), 0, 255);
        $penNp  = mb_substr(trim((string)($_POST['penerima_npwp'] ?? '')), 0, 40);
        $cara   = mb_substr(trim((string)($_POST['cara_bayar'] ?? 'Non-Tunai / Bank')), 0, 30);
        $kdKeg  = mb_substr(trim((string)($_POST['kode_kegiatan'] ?? '')), 0, 120);
        $kdRek  = mb_substr(trim((string)($_POST['kode_rekening'] ?? '')), 0, 120);
        $bruto  = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['nominal_bruto'] ?? '0')));
        $ppn    = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['ppn'] ?? '0')));
        $pphJ   = mb_substr(trim((string)($_POST['pph_jenis'] ?? '')), 0, 30);
        $pphN   = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['pph_nilai'] ?? '0')));
        $stPjk  = ($ppn + $pphN) > 0 ? 'belum_setor' : 'none';
        $itemsRaw = json_decode((string)($_POST['spj_items_json'] ?? '[]'), true);
        $cleanIts = [];
        $sumIt = 0;
        if (is_array($itemsRaw)) {
            foreach ($itemsRaw as $it) {
                if (!is_array($it)) continue;
                $nm = trim((string)($it['nama'] ?? ''));
                $qty = max(0.01, (float)($it['qty'] ?? 1));
                $sat = trim((string)($it['satuan'] ?? 'pcs')) ?: 'pcs';
                $hrg = max(0, (int)($it['harga'] ?? 0));
                if ($nm === '' || $hrg <= 0) continue;
                $sub = (int)round($qty * $hrg);
                $cleanIts[] = ['nama' => $nm, 'qty' => $qty, 'satuan' => $sat, 'harga' => $hrg, 'subtotal' => $sub];
                $sumIt += $sub;
            }
        }
        if ($bruto <= 0 && $sumIt > 0) $bruto = $sumIt;
        if (!$cleanIts && $ur !== '' && $bruto > 0) {
            $cleanIts[] = ['nama' => $ur, 'qty' => 1, 'satuan' => 'paket', 'harga' => $bruto, 'subtotal' => $bruto];
        }
        $itemsJson = json_encode($cleanIts, JSON_UNESCAPED_UNICODE);
        $rkasLinks = trim((string)($_POST['rkas_links_json'] ?? ''));

        if ($ur === '' || $bruto <= 0) {
            $ctx['pesan'] = 'Uraian belanja dan nominal bruto wajib diisi.';
            $ctx['tipe'] = 'error';
        } else {
            $savedId = 0;
            if ($idTrx > 0) {
                $st = @mysqli_prepare(
                    $koneksi,
                    "UPDATE bosp_transaksi
                     SET tahun=?, tahap=?, tanggal=?, no_bukti=?, kode_kegiatan=?, kode_rekening=?, uraian=?, id_rekanan=NULLIF(?,0), penerima_nama=?, penerima_alamat=?, penerima_npwp=?, cara_bayar=?, nominal_bruto=?, ppn=?, pph_jenis=?, pph_nilai=?, status_pajak=?, items_json=?, rkas_links_json=?
                     WHERE id_trx=? AND $schWhere LIMIT 1"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'issssssissssiisisssi', $yrT, $tahap, $tgl, $noBkt, $kdKeg, $kdRek, $ur, $idRek, $penNm, $penAlm, $penNp, $cara, $bruto, $ppn, $pphJ, $pphN, $stPjk, $itemsJson, $rkasLinks, $idTrx);
                    if (mysqli_stmt_execute($st)) $savedId = $idTrx;
                    mysqli_stmt_close($st);
                }
            } else {
                $jb = 'Barang & Jasa';
                $st = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_transaksi
                     (school_id, tahun, jenis, tahap, tanggal, no_bukti, kode_kegiatan, kode_rekening, jenis_belanja, uraian, id_rekanan, penerima_nama, penerima_alamat, penerima_npwp, cara_bayar, nominal_bruto, ppn, pph_jenis, pph_nilai, status_pajak, items_json, rkas_links_json, created_by)
                     VALUES (?, ?, 'belanja', ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iisssssssissssiisisssi', $school_id, $yrT, $tahap, $tgl, $noBkt, $kdKeg, $kdRek, $jb, $ur, $idRek, $penNm, $penAlm, $penNp, $cara, $bruto, $ppn, $pphJ, $pphN, $stPjk, $itemsJson, $rkasLinks, $uid);
                    if (mysqli_stmt_execute($st)) $savedId = (int)mysqli_insert_id($koneksi);
                    mysqli_stmt_close($st);
                }
            }
            if ($savedId > 0) {
                bosp_recalc_rkas_realisasi($koneksi, $school_id, $yrT);
                if ((string)($_POST['save_and_print'] ?? '0') === '1') {
                    header('Location: cetak.php?doc=paket_spj&id=' . $savedId . '&' . bosp_qs($ctx));
                    exit;
                }
                if ((string)($_POST['save_and_print'] ?? '0') === '2') {
                    $justAddedCart = [
                        'id'     => $savedId,
                        'uraian' => $ur,
                        'toko'   => $penNm !== '' ? $penNm : 'Penyedia / Toko',
                        'netto'  => max(0, $bruto - $ppn - $pphN),
                        'tahap'  => $tahap,
                    ];
                }
                $_GET['edit_trx'] = $savedId;
                $ctx['pesan'] = ((string)($_POST['save_and_print'] ?? '0') === '2')
                    ? "SPJ {$noBkt} (" . bosp_rupiah($bruto) . ') tersimpan & masuk ke Keranjang SI.'
                    : "SPJ {$noBkt} (" . bosp_rupiah($bruto) . ') tersimpan.';
            } else {
                $ctx['pesan'] = 'Gagal menyimpan SPJ.';
                $ctx['tipe'] = 'error';
            }
        }
    }
}

$bCond = $bulan > 0 ? (" AND MONTH(tanggal) = " . (int)$bulan) : '';
$sCond = ($sumber !== 'Semua') ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'tahap', $sumber)) : '';
$spjList = [];
$qs = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE $schWhere AND jenis='belanja' AND tahun = $tahun $bCond $sCond ORDER BY tanggal DESC, id_trx DESC LIMIT 120");
if ($qs) {
    while ($rw = mysqli_fetch_assoc($qs)) $spjList[] = $rw;
}

$bCondR = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
$sCondR = ($sumber !== 'Semua') ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber)) : '';
$rkasList = [];
$qr = @mysqli_query($koneksi, "SELECT id_rkas, bulan, sumber_dana, kode_kegiatan, kode_rekening, uraian, anggaran FROM bosp_rkas WHERE $schWhere AND tahun = $tahun $bCondR $sCondR ORDER BY (bulan = 0) ASC, bulan ASC, no_urut ASC");
if ($qr) {
    while ($rk = mysqli_fetch_assoc($qr)) $rkasList[] = $rk;
}

// Edit state
$editTrx = null;
$editId = max(0, (int)($_GET['edit_trx'] ?? 0));
if ($editId > 0) {
    $qe = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE id_trx = $editId AND $schWhere LIMIT 1");
    if ($qe) $editTrx = mysqli_fetch_assoc($qe) ?: null;
}
$spjState = [
    'id_trx'          => $editTrx ? (int)$editTrx['id_trx'] : 0,
    'tanggal'         => $editTrx ? (string)$editTrx['tanggal'] : date('Y-m-d'),
    'no_bukti'        => $editTrx ? (string)$editTrx['no_bukti'] : '',
    'tahap'           => $editTrx ? bosp_normalize_sumber_dana((string)$editTrx['tahap']) : ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler'),
    'kode_kegiatan'   => $editTrx ? (string)$editTrx['kode_kegiatan'] : '',
    'kode_rekening'   => $editTrx ? (string)$editTrx['kode_rekening'] : '',
    'uraian'          => $editTrx ? (string)$editTrx['uraian'] : '',
    'id_rekanan'      => $editTrx ? (int)$editTrx['id_rekanan'] : 0,
    'penerima_nama'   => $editTrx ? (string)$editTrx['penerima_nama'] : '',
    'penerima_alamat' => $editTrx ? (string)$editTrx['penerima_alamat'] : '',
    'penerima_npwp'   => $editTrx ? (string)$editTrx['penerima_npwp'] : '',
    'cara_bayar'      => $editTrx ? (string)$editTrx['cara_bayar'] : 'Non-Tunai / Bank',
    'nominal_bruto'   => $editTrx ? (int)$editTrx['nominal_bruto'] : 0,
    'ppn'             => $editTrx ? (int)$editTrx['ppn'] : 0,
    'pph_jenis'       => $editTrx ? (string)$editTrx['pph_jenis'] : '',
    'pph_nilai'       => $editTrx ? (int)$editTrx['pph_nilai'] : 0,
    'rkas_links_json' => $editTrx ? (string)$editTrx['rkas_links_json'] : '',
];
$initItems = [];
if ($editTrx && !empty($editTrx['items_json'])) {
    $dec = json_decode((string)$editTrx['items_json'], true);
    if (is_array($dec)) $initItems = $dec;
}
if (!$initItems) $initItems[] = ['nama' => '', 'qty' => 1, 'satuan' => 'paket', 'harga' => 0];

$hasAdvSpj = ($spjState['ppn'] > 0 || $spjState['pph_nilai'] > 0 || $spjState['pph_jenis'] !== '' || $spjState['penerima_npwp'] !== '');
if ($justAddedCart !== null) {
    $spjTabDefault = 'list';
} elseif ($spjState['id_trx'] > 0 || ($_GET['tab'] ?? '') === 'form' || !$spjList) {
    $spjTabDefault = 'form';
} else {
    $spjTabDefault = 'list';
}

bosp_render_top(
    $ctx,
    'spj',
    '🧾 Cetak SPJ Belanja',
    'Pilih transaksi belanja untuk langsung dicetak atau dilengkapi. Transaksi SIPLah otomatis tanpa Kwitansi A2.'
);
$qsStr = bosp_qs($ctx);
?>

<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px">
  <div class="bs-subtabs" role="tablist">
    <button type="button" class="bs-subtab <?= $spjTabDefault === 'list' ? 'active' : ''; ?> spj-pane-btn" data-pane="list">
      📚 Daftar Belanja &amp; Cetak SPJ (<?= count($spjList); ?>)
    </button>
    <button type="button" class="bs-subtab <?= $spjTabDefault === 'form' ? 'active' : ''; ?> spj-pane-btn" data-pane="form">
      <?= $spjState['id_trx'] > 0 ? ('✏️ Lengkapi SPJ (' . bosp_h($spjState['no_bukti']) . ')') : '✨ Tambah SPJ Manual'; ?>
    </button>
  </div>
  <?php if ($spjState['id_trx'] > 0): ?>
    <a class="bs-btn muted sm" href="spj.php?<?= bosp_h($qsStr); ?>&amp;tab=form">➕ Buat SPJ Baru</a>
  <?php endif; ?>
</div>

<section class="bs-card" id="spjPaneList" style="<?= $spjTabDefault === 'list' ? '' : 'display:none;'; ?>">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px">
    <h2 style="margin:0">📚 Daftar Belanja Siap Cetak SPJ (<?= count($spjList); ?>)</h2>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <input type="search" id="spjListSearch" class="bs-fc" style="width:230px;min-height:34px;font-size:12.5px" placeholder="🔍 Cari uraian / toko / bukti...">
      <?php if ($spjList): ?>
        <form method="post" action="?<?= bosp_h($qsStr); ?>" style="margin:0" id="formBulkDelSpj" data-no-lock="1">
          <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
          <input type="hidden" name="aksi" value="hapus_spj_massal">
          <input type="hidden" name="ids_csv" id="spjBulkIdsCsv" value="">
          <button type="button" class="bs-btn danger sm" id="btnBulkDelSpj" disabled style="display:none;background:#dc2626;color:#fff">🗑️ Hapus Terpilih (0)</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <!-- Keranjang Belanja SPJ -> Bikin SI -->
  <div id="spjCartPanel" style="display:none;background:rgba(124,58,237,.10);border:1.5px solid rgba(124,58,237,.42);border-radius:12px;padding:12px;margin-bottom:12px">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px">
      <strong style="font-size:13.5px">🛒 Dipilih untuk Buat SI (<span id="cartItemCnt">0</span> item · Total Netto <span id="cartItemTot">Rp 0</span>)</strong>
      <button type="button" class="bs-btn muted sm" id="btnClearSpjCart">✕ Kosongkan Pilihan</button>
    </div>
    <div id="spjCartItemsList" style="display:grid;gap:5px;margin-bottom:10px;max-height:175px;overflow:auto"></div>
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
      <label style="font-size:12px;display:inline-flex;align-items:center;gap:5px;cursor:pointer">
        <input type="checkbox" id="chkCartMergeSame" checked> Gabung otomatis yang toko / rekeningnya sama
      </label>
      <a href="#" class="bs-btn print sm" id="btnCartGoSi">💸 Lanjut Buat Surat SI →</a>
    </div>
  </div>

  <div class="bs-tbl-wrap">
    <table class="bs-tbl" id="tblSpjList">
      <thead>
        <tr>
          <th style="width:32px;text-align:center"><input type="checkbox" id="chkSpjAll" title="Pilih semua yang tampil"></th>
          <th>Tanggal &amp; Bukti</th>
          <th>Uraian Belanja &amp; Toko</th>
          <th class="bs-num">Nominal Bruto</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($spjList as $sp):
            $isSip = bosp_is_siplah_trx($sp);
            $netSp = max(0, (int)$sp['nominal_bruto'] - (int)$sp['ppn'] - (int)$sp['pph_nilai']);
            $haySp = strtolower($sp['no_bukti'] . ' ' . $sp['tanggal'] . ' ' . $sp['uraian'] . ' ' . $sp['penerima_nama'] . ' ' . $sp['tahap']);
        ?>
          <tr data-search="<?= bosp_h($haySp); ?>">
            <td style="text-align:center">
              <input type="checkbox" class="chk-spj-row"
                     value="<?= (int)$sp['id_trx']; ?>"
                     data-uraian="<?= bosp_h($sp['uraian']); ?>"
                     data-toko="<?= bosp_h($sp['penerima_nama'] ?: 'Penyedia / Toko'); ?>"
                     data-netto="<?= $netSp; ?>"
                     data-tahap="<?= bosp_h($sp['tahap']); ?>">
            </td>
            <td style="white-space:nowrap"><strong><?= bosp_h($sp['no_bukti']); ?></strong><br><small><?= bosp_h($sp['tanggal']); ?></small></td>
            <td>
              <strong><?= bosp_h($sp['uraian']); ?></strong>
              <div style="margin-top:2px">
                <span class="bs-pill <?= bosp_source_badge_class((string)$sp['tahap']); ?>"><?= bosp_h(bosp_sumber_short_label((string)$sp['tahap'])); ?></span>
                <?php if ($isSip): ?><span class="bs-pill info">🛒 SIPLah</span><?php endif; ?>
                <small style="margin-left:4px"><?= $sp['penerima_nama'] ? ('🏪 ' . bosp_h($sp['penerima_nama'])) : 'Toko belum diisi'; ?></small>
              </div>
            </td>
            <td class="bs-num"><strong><?= bosp_h(bosp_rupiah($sp['nominal_bruto'])); ?></strong></td>
            <td style="white-space:nowrap">
              <div style="display:inline-flex;gap:4px;align-items:center">
                <a class="bs-btn print sm" href="cetak.php?doc=paket_spj&amp;id=<?= (int)$sp['id_trx']; ?>&amp;<?= bosp_h($qsStr); ?>" title="Cetak Paket SPJ">🖨️ Cetak</a>
                <a class="bs-btn muted sm" href="spj.php?<?= bosp_h($qsStr); ?>&amp;edit_trx=<?= (int)$sp['id_trx']; ?>" title="Lengkapi Toko &amp; Rincian Barang">✏️</a>
                <button type="button" class="bs-btn muted sm btn-toggle-cart" data-id="<?= (int)$sp['id_trx']; ?>" title="Pilih untuk digabung ke Surat SI">🛒</button>
                <form method="post" action="?<?= bosp_h($qsStr); ?>" style="margin:0" onsubmit="return confirm('Hapus SPJ ini?')">
                  <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                  <input type="hidden" name="aksi" value="hapus_spj">
                  <input type="hidden" name="id_trx" value="<?= (int)$sp['id_trx']; ?>">
                  <button type="submit" class="bs-btn danger sm" title="Hapus">✕</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$spjList): ?>
          <tr><td colspan="5" style="text-align:center;padding:24px;opacity:.75">Belum ada transaksi belanja SPJ pada filter ini. Upload BKU di Data Awal atau klik tab Tambah SPJ Manual.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="bs-card" id="spjPaneForm" style="<?= $spjTabDefault === 'form' ? '' : 'display:none;'; ?>">
  <h2><?= $spjState['id_trx'] > 0 ? ('✏️ Lengkapi SPJ (' . bosp_h($spjState['no_bukti']) . ')') : '✨ Tambah SPJ Belanja Manual'; ?></h2>
  <form method="post" action="?<?= bosp_h($qsStr); ?>" id="formSpj">
    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
    <input type="hidden" name="aksi" value="simpan_spj">
    <input type="hidden" name="id_trx" value="<?= (int)$spjState['id_trx']; ?>">
    <input type="hidden" name="kode_kegiatan" id="inpSpjKeg" value="<?= bosp_h($spjState['kode_kegiatan']); ?>">
    <input type="hidden" name="kode_rekening" id="inpSpjRek" value="<?= bosp_h($spjState['kode_rekening']); ?>">
    <input type="hidden" name="rkas_links_json" id="inpSpjLinks" value="<?= bosp_h($spjState['rkas_links_json']); ?>">
    <input type="hidden" name="spj_items_json" id="spjItemsJson" value="">
    <input type="hidden" name="save_and_print" id="inpSpjPrint" value="0">

    <?php if ($rkasList): ?>
      <div class="bs-field">
        <label>📌 Ambil Cepat dari RAPBS (Opsional)</label>
        <select class="bs-fc" id="selQuickRkasSpj">
          <option value="">-- Pilih item RAPBS untuk mengisi otomatis --</option>
          <?php foreach ($rkasList as $rk):
              $p = json_encode(['id_rkas' => (int)$rk['id_rkas'], 'uraian' => $rk['uraian'], 'anggaran' => (int)$rk['anggaran'], 'tahap' => $rk['sumber_dana'], 'kode_kegiatan' => $rk['kode_kegiatan'], 'kode_rekening' => $rk['kode_rekening']], JSON_UNESCAPED_UNICODE);
          ?>
            <option value="<?= bosp_h($p); ?>"><?= bosp_h('[' . bosp_sumber_short_label((string)$rk['sumber_dana']) . '] ' . $rk['uraian'] . ' — ' . bosp_rupiah($rk['anggaran'])); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <div class="bs-grid3">
      <div class="bs-field"><label>Tanggal Belanja *</label><input class="bs-fc" type="date" name="tanggal" value="<?= bosp_h($spjState['tanggal']); ?>" required></div>
      <div class="bs-field"><label>Sumber Dana</label>
        <select class="bs-fc" name="tahap" id="selSpjTahap">
          <?php foreach (['BOSP Reguler', 'BOSP Kinerja', 'SiLPA', 'Lainnya'] as $sd): ?>
            <option value="<?= $sd; ?>" <?= $spjState['tahap'] === $sd ? 'selected' : ''; ?>><?= $sd === 'BOSP Kinerja' ? 'BOSKIN (BOSP Kinerja)' : $sd; ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="bs-field"><label>Cara Bayar</label>
        <select class="bs-fc" name="cara_bayar" id="selSpjCara">
          <?php foreach (['Non-Tunai / Bank', 'Tunai', 'SIPLah Transfer'] as $cb): ?>
            <option value="<?= $cb; ?>" <?= $spjState['cara_bayar'] === $cb ? 'selected' : ''; ?>><?= $cb; ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="bs-grid2">
      <div class="bs-field"><label>Uraian Belanja *</label><input class="bs-fc" name="uraian" id="inpSpjUraian" required value="<?= bosp_h($spjState['uraian']); ?>" placeholder="Contoh: Belanja ATK Sekolah"></div>
      <div class="bs-field"><label>Nominal Bruto (Rp) *</label><input class="bs-fc" type="number" min="1" name="nominal_bruto" id="inpSpjBruto" required value="<?= $spjState['nominal_bruto'] ?: ''; ?>"></div>
    </div>

    <div class="bs-grid2">
      <div class="bs-field">
        <label>Pilih dari Daftar Toko / Guru</label>
        <select class="bs-fc" id="selSpjBank" name="id_rekanan">
          <option value="0">-- Ketik manual di kanan atau pilih dari daftar --</option>
          <?php foreach ($ctx['rekananList'] as $rk): ?>
            <option value="<?= (int)$rk['id_rekanan']; ?>"
                    data-nama="<?= bosp_h($rk['nama_penerima']); ?>"
                    data-alamat="<?= bosp_h($rk['alamat']); ?>"
                    data-npwp="<?= bosp_h($rk['npwp']); ?>"
                    <?= $spjState['id_rekanan'] === (int)$rk['id_rekanan'] ? 'selected' : ''; ?>>
              <?= bosp_h($rk['nama_penerima']); ?> (<?= bosp_h($rk['no_rekening'] ?: $rk['kategori']); ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="bs-field"><label>Nama Toko / Penerima</label><input class="bs-fc" name="penerima_nama" id="inpSpjToko" value="<?= bosp_h($spjState['penerima_nama']); ?>" placeholder="Nama toko / penyedia"></div>
    </div>

    <div style="display:flex;justify-content:space-between;align-items:center;margin:8px 0 6px">
      <strong style="font-size:13px">📦 Rincian Barang / Jasa (Untuk Surat Pesanan &amp; BAST)</strong>
      <button type="button" class="bs-btn muted sm" id="btnAddSpjItem">+ Tambah Item</button>
    </div>
    <div id="spjItemsWrap" style="display:grid;gap:6px;margin-bottom:10px"></div>

    <details class="bs-adv" <?= $hasAdvSpj ? 'open' : ''; ?>>
      <summary>⚙️ Pajak (PPN / PPh) &amp; Detail Alamat / No. Bukti (Opsional)</summary>
      <div class="bs-grid3">
        <div class="bs-field"><label>Alamat Toko (BAST / SP)</label><input class="bs-fc" name="penerima_alamat" id="inpSpjAlamat" value="<?= bosp_h($spjState['penerima_alamat']); ?>"></div>
        <div class="bs-field"><label>No. Bukti BKU</label><input class="bs-fc" name="no_bukti" value="<?= bosp_h($spjState['no_bukti']); ?>" placeholder="Otomatis jika kosong"></div>
        <div class="bs-field"><label>NPWP Toko</label><input class="bs-fc" name="penerima_npwp" id="inpSpjNpwp" value="<?= bosp_h($spjState['penerima_npwp']); ?>"></div>
      </div>
      <div class="bs-grid3">
        <div class="bs-field" style="margin:0"><label>PPN (Rp)</label><input class="bs-fc" type="number" min="0" name="ppn" value="<?= (int)$spjState['ppn']; ?>"></div>
        <div class="bs-field" style="margin:0"><label>Jenis PPh (21/22/23)</label><input class="bs-fc" name="pph_jenis" value="<?= bosp_h($spjState['pph_jenis']); ?>"></div>
        <div class="bs-field" style="margin:0"><label>Nilai PPh (Rp)</label><input class="bs-fc" type="number" min="0" name="pph_nilai" value="<?= (int)$spjState['pph_nilai']; ?>"></div>
      </div>
    </details>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
      <button type="submit" class="bs-btn print" id="btnSpjPrint">⚡ Simpan &amp; Cetak Paket SPJ</button>
      <button type="submit" class="bs-btn" id="btnSpjSaveCart">🛒 Simpan &amp; Masuk Pilihan SI</button>
      <button type="submit" class="bs-btn save" id="btnSpjSave">💾 Simpan Saja</button>
    </div>
  </form>
</section>

<script>
(function () {
    var wrap = document.getElementById('spjItemsWrap');
    var init = <?= json_encode($initItems, JSON_UNESCAPED_UNICODE); ?>;

    var paneL = document.getElementById('spjPaneList');
    var paneF = document.getElementById('spjPaneForm');
    document.querySelectorAll('.spj-pane-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var p = this.getAttribute('data-pane');
            document.querySelectorAll('.spj-pane-btn').forEach(function (b) { b.classList.toggle('active', b === btn); });
            if (paneL) paneL.style.display = p === 'list' ? '' : 'none';
            if (paneF) paneF.style.display = p === 'form' ? '' : 'none';
        });
    });
    document.getElementById('spjListSearch')?.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('#tblSpjList tbody tr[data-search]').forEach(function (tr) {
            tr.style.display = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
        });
        bulkSpj?.sync();
    });

    function addItem(d) {
        d = d || {};
        var div = document.createElement('div');
        div.style.cssText = 'display:grid;grid-template-columns:1.6fr 0.6fr 0.7fr 0.9fr auto;gap:6px';
        div.innerHTML =
            '<input class="bs-fc i-nm" style="min-height:32px;font-size:12px" placeholder="Nama Barang..." value="' + window.bospEsc(d.nama || '') + '">'
            + '<input class="bs-fc i-qty" type="number" step="0.01" min="0.01" style="min-height:32px;font-size:12px" value="' + (parseFloat(d.qty || 1) || 1) + '">'
            + '<input class="bs-fc i-sat" style="min-height:32px;font-size:12px" value="' + window.bospEsc(d.satuan || 'paket') + '">'
            + '<input class="bs-fc i-hrg" type="number" min="0" style="min-height:32px;font-size:12px" placeholder="Harga" value="' + (parseInt(d.harga || 0, 10) || '') + '">'
            + '<button type="button" class="bs-btn danger sm i-del">✕</button>';
        var syncSum = function () {
            var s = 0;
            wrap.querySelectorAll('.i-qty').forEach(function (qEl, idx) {
                var row = qEl.parentElement;
                s += Math.round((parseFloat(qEl.value || 1) || 1) * (parseInt(row.querySelector('.i-hrg').value || 0, 10) || 0));
            });
            if (s > 0) document.getElementById('inpSpjBruto').value = s;
        };
        div.querySelector('.i-qty').addEventListener('input', syncSum);
        div.querySelector('.i-hrg').addEventListener('input', syncSum);
        div.querySelector('.i-del').addEventListener('click', function () {
            if (wrap.children.length > 1) div.remove();
            syncSum();
        });
        wrap.appendChild(div);
    }
    init.forEach(addItem);
    document.getElementById('btnAddSpjItem')?.addEventListener('click', function () { addItem({}); });

    document.getElementById('selSpjBank')?.addEventListener('change', function () {
        var opt = this.options[this.selectedIndex];
        if (!opt || this.value === '0') return;
        document.getElementById('inpSpjToko').value = opt.getAttribute('data-nama') || '';
        document.getElementById('inpSpjAlamat').value = opt.getAttribute('data-alamat') || '';
        document.getElementById('inpSpjNpwp').value = opt.getAttribute('data-npwp') || '';
    });

    document.getElementById('selQuickRkasSpj')?.addEventListener('change', function () {
        if (!this.value) return;
        try {
            var d = JSON.parse(this.value);
            document.getElementById('inpSpjUraian').value = d.uraian || '';
            document.getElementById('inpSpjBruto').value = d.anggaran || 0;
            document.getElementById('inpSpjKeg').value = d.kode_kegiatan || '';
            document.getElementById('inpSpjRek').value = d.kode_rekening || '';
            document.getElementById('inpSpjLinks').value = JSON.stringify([{ id_rkas: d.id_rkas, nominal: d.anggaran }]);
            wrap.innerHTML = '';
            addItem({ nama: d.uraian, qty: 1, satuan: 'paket', harga: d.anggaran });
        } catch (_e) {}
    });

    var inpP = document.getElementById('inpSpjPrint');
    document.getElementById('btnSpjPrint')?.addEventListener('click', function () { inpP.value = '1'; });
    document.getElementById('btnSpjSaveCart')?.addEventListener('click', function () { inpP.value = '2'; });
    document.getElementById('btnSpjSave')?.addEventListener('click', function () { inpP.value = '0'; });
    document.getElementById('formSpj')?.addEventListener('submit', function (e) {
        if (e.submitter) {
            inpP.value = e.submitter.id === 'btnSpjPrint' ? '1' : (e.submitter.id === 'btnSpjSaveCart' ? '2' : '0');
        }
        var arr = [];
        wrap.querySelectorAll('div').forEach(function (div) {
            var nm = div.querySelector('.i-nm').value.trim();
            var hrg = parseInt(div.querySelector('.i-hrg').value || 0, 10) || 0;
            if (!nm || hrg <= 0) return;
            arr.push({
                nama: nm,
                qty: parseFloat(div.querySelector('.i-qty').value || 1) || 1,
                satuan: div.querySelector('.i-sat').value.trim() || 'paket',
                harga: hrg
            });
        });
        document.getElementById('spjItemsJson').value = JSON.stringify(arr);
    });

    // === KERANJANG SPJ -> SI & HAPUS MASSAL ===
    var cartKey = 'sicibu_spj_cart_<?= (int)$school_id; ?>_<?= (int)$tahun; ?>';
    var cartMap = {};
    try {
        var savedCart = JSON.parse(sessionStorage.getItem(cartKey) || '{}');
        if (savedCart && typeof savedCart === 'object') cartMap = savedCart;
    } catch (_e) {}

    var justAdded = <?= json_encode($justAddedCart, JSON_UNESCAPED_UNICODE); ?>;
    if (justAdded && justAdded.id) {
        cartMap[String(justAdded.id)] = justAdded;
    }
    var justDeleted = <?= json_encode($justDeletedIds, JSON_UNESCAPED_UNICODE); ?>;
    if (Array.isArray(justDeleted)) {
        justDeleted.forEach(function (did) { delete cartMap[String(did)]; });
    }

    // Sinkronkan info baris dari tabel yang tampil & buang ID yang sudah dihapus dari DB
    var existingVisible = {};
    document.querySelectorAll('.chk-spj-row').forEach(function (cb) {
        var idStr = String(cb.value);
        existingVisible[idStr] = true;
        if (cartMap[idStr]) {
            cartMap[idStr] = {
                id: parseInt(idStr, 10),
                uraian: cb.getAttribute('data-uraian') || '',
                toko: cb.getAttribute('data-toko') || '',
                netto: parseInt(cb.getAttribute('data-netto') || '0', 10) || 0,
                tahap: cb.getAttribute('data-tahap') || ''
            };
        }
    });

    function saveCart() {
        try { sessionStorage.setItem(cartKey, JSON.stringify(cartMap)); } catch (_e) {}
    }

    function renderCartPanel() {
        saveCart();
        var keys = Object.keys(cartMap).filter(function (k) { return cartMap[k] && cartMap[k].id; });
        var panel = document.getElementById('spjCartPanel');
        var listEl = document.getElementById('spjCartItemsList');
        var tot = 0;

        document.querySelectorAll('.btn-toggle-cart').forEach(function (btn) {
            var k = String(btn.getAttribute('data-id') || '');
            var inCart = !!cartMap[k];
            btn.classList.toggle('save', inCart);
            btn.classList.toggle('muted', !inCart);
            btn.textContent = inCart ? '✓🛒' : '🛒';
        });

        if (!panel || !listEl) return;
        if (!keys.length) {
            panel.style.display = 'none';
            return;
        }
        listEl.innerHTML = keys.map(function (k) {
            var it = cartMap[k];
            tot += parseInt(it.netto || 0, 10) || 0;
            return '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:5px 8px;border-radius:8px;background:var(--play-glass,#fff);border:1px solid var(--play-row-border,#e2e8f0);font-size:12px">'
                + '<span><strong>' + window.bospEsc(it.uraian) + '</strong> <small style="opacity:.78">(' + window.bospEsc(it.toko) + ')</small></span>'
                + '<span style="display:inline-flex;align-items:center;gap:6px;white-space:nowrap"><strong>' + window.bospFmtRp(it.netto) + '</strong>'
                + '<button type="button" class="bs-btn danger sm btn-cart-rm" data-id="' + window.bospEsc(k) + '" style="min-height:22px;padding:0 6px;font-size:11px">✕</button></span>'
                + '</div>';
        }).join('');
        document.getElementById('cartItemCnt').textContent = String(keys.length);
        document.getElementById('cartItemTot').textContent = window.bospFmtRp(tot);

        var goBtn = document.getElementById('btnCartGoSi');
        var mergeOn = document.getElementById('chkCartMergeSame')?.checked ? '1' : '0';
        if (goBtn) goBtn.href = 'si.php?<?= $qsStr; ?>&cart_trx=' + encodeURIComponent(keys.join(',')) + '&merge_same=' + mergeOn;
        panel.style.display = 'block';

        listEl.querySelectorAll('.btn-cart-rm').forEach(function (rmBtn) {
            rmBtn.addEventListener('click', function () {
                var idRm = String(this.getAttribute('data-id') || '');
                delete cartMap[idRm];
                var cb = document.querySelector('.chk-spj-row[value="' + idRm + '"]');
                if (cb) cb.checked = false;
                bulkSpj?.sync();
                renderCartPanel();
            });
        });
    }

    document.getElementById('chkCartMergeSame')?.addEventListener('change', renderCartPanel);
    document.getElementById('btnClearSpjCart')?.addEventListener('click', function () {
        cartMap = {};
        document.querySelectorAll('.chk-spj-row').forEach(function (cb) { cb.checked = false; });
        bulkSpj?.sync();
        renderCartPanel();
    });

    document.querySelectorAll('.btn-toggle-cart').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var k = String(this.getAttribute('data-id') || '');
            var cb = document.querySelector('.chk-spj-row[value="' + k + '"]');
            if (cartMap[k]) {
                delete cartMap[k];
                if (cb) cb.checked = false;
            } else if (cb) {
                cb.checked = true;
                cartMap[k] = {
                    id: parseInt(k, 10),
                    uraian: cb.getAttribute('data-uraian') || '',
                    toko: cb.getAttribute('data-toko') || '',
                    netto: parseInt(cb.getAttribute('data-netto') || '0', 10) || 0,
                    tahap: cb.getAttribute('data-tahap') || ''
                };
            }
            bulkSpj?.sync();
            renderCartPanel();
        });
    });

    // Saat halaman dibuka, centang baris yang memang sudah ada di keranjang
    document.querySelectorAll('.chk-spj-row').forEach(function (cb) {
        if (cartMap[String(cb.value)]) cb.checked = true;
    });

    var bulkSpj = window.bospBindBulkTable ? window.bospBindBulkTable({
        checkAllId: 'chkSpjAll',
        rowSel: '.chk-spj-row',
        btnDelId: 'btnBulkDelSpj',
        formId: 'formBulkDelSpj',
        idsInpId: 'spjBulkIdsCsv',
        label: '🗑️ Hapus Terpilih',
        onChange: function (checkedList) {
            // Hanya sinkronkan checkbox tabel ke cart bila user mencentang/melepas baris yang tampil
            document.querySelectorAll('.chk-spj-row').forEach(function (cb) {
                var k = String(cb.value);
                if (cb.checked) {
                    cartMap[k] = {
                        id: parseInt(k, 10),
                        uraian: cb.getAttribute('data-uraian') || '',
                        toko: cb.getAttribute('data-toko') || '',
                        netto: parseInt(cb.getAttribute('data-netto') || '0', 10) || 0,
                        tahap: cb.getAttribute('data-tahap') || ''
                    };
                } else if (existingVisible[k]) {
                    delete cartMap[k];
                }
            });
            renderCartPanel();
        }
    }) : null;
    renderCartPanel();
})();
</script>

<?php bosp_render_bottom($ctx); ?>
