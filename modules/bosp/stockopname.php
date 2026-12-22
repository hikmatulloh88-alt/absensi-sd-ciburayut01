<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/layout.php';
$ctx = bosp_boot(false);
/** @var mysqli $koneksi */
$koneksi   = $ctx['koneksi'];
$school_id = $ctx['school_id'];
$schWhere  = $ctx['schWhere'];
$cfg       = $ctx['cfg'];
$tahun     = $ctx['tahun'];
$bulan     = $ctx['bulan'];
$sumber    = $ctx['sumber'];
$uid       = $ctx['uid'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['aksi'] ?? ''), ['simpan_opname', 'hapus_opname'], true)) {
    if (!bosp_verify_csrf()) {
        $ctx['pesan'] = 'Sesi kedaluwarsa, silakan muat ulang.';
        $ctx['tipe'] = 'error';
    } elseif ((string)$_POST['aksi'] === 'hapus_opname') {
        $delId = max(0, (int)($_POST['id_opname'] ?? 0));
        if ($delId > 0) {
            @mysqli_query($koneksi, "DELETE FROM bosp_stok_opname WHERE id_opname = $delId AND $schWhere LIMIT 1");
            $ctx['pesan'] = 'Data Stock Opname berhasil dihapus.';
        }
    } else {
        $idOpn   = max(0, (int)($_POST['id_opname'] ?? 0));
        $tgl     = trim((string)($_POST['tanggal'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = date('Y-m-d');
        $yrOp    = (int)date('Y', strtotime($tgl) ?: time());
        $blOp    = max(1, min(12, (int)($_POST['bulan_opname'] ?? date('n', strtotime($tgl) ?: time()))));
        $srcRaw  = trim((string)($_POST['sumber_dana'] ?? ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler')));
        $srcOp   = strcasecmp($srcRaw, 'Lainnya') === 0 ? 'Lainnya' : bosp_normalize_sumber_dana($srcRaw);
        $noBa    = mb_substr(trim((string)($_POST['nomor_ba'] ?? '')), 0, 120);
        if ($noBa === '') $noBa = sprintf('SO/%04d/%02d/%s', $yrOp, $blOp, substr((string)time(), -3));
        $petugas = mb_substr(trim((string)($_POST['petugas_nama'] ?? ($cfg['operator_nama'] ?: $cfg['bendahara_nama']))), 0, 160);
        $cat     = trim((string)($_POST['catatan'] ?? ''));
        $payload = json_decode((string)($_POST['opname_payload_json'] ?? '{}'), true);

        $cleanItems = [];
        foreach (($payload['items'] ?? []) as $it) {
            if (!is_array($it)) continue;
            $nm = trim((string)($it['nama'] ?? ''));
            if ($nm === '') continue;
            $msk = max(0.0, (float)($it['masuk'] ?? 0));
            $pak = max(0.0, (float)($it['dipakai'] ?? 0));
            $sisa = max(0.0, $msk - $pak);
            $cleanItems[] = [
                'nama'    => $nm,
                'satuan'  => trim((string)($it['satuan'] ?? 'pcs')) ?: 'pcs',
                'masuk'   => $msk,
                'dipakai' => $pak,
                'sisa'    => $sisa,
                'ket'     => trim((string)($it['ket'] ?? '')),
            ];
        }
        $cleanPemakai = [];
        foreach (($payload['pemakai'] ?? []) as $pm) {
            if (!is_array($pm)) continue;
            $nm = trim((string)($pm['nama'] ?? ''));
            if ($nm === '') continue;
            $cleanPemakai[] = [
                'nama'    => $nm,
                'jabatan' => trim((string)($pm['jabatan'] ?? '')),
                'barang'  => trim((string)($pm['barang'] ?? '')),
                'qty'     => trim((string)($pm['qty'] ?? '')),
            ];
        }

        if (!$cleanItems && !$cleanPemakai) {
            $ctx['pesan'] = 'Isi minimal 1 barang atau 1 nama pemakai barang.';
            $ctx['tipe'] = 'error';
        } else {
            $jsonStore = json_encode([
                'sumber_dana' => $srcOp,
                'items'       => $cleanItems,
                'pemakai'     => $cleanPemakai,
            ], JSON_UNESCAPED_UNICODE);

            $savedId = 0;
            if ($idOpn > 0) {
                $st = @mysqli_prepare($koneksi, "UPDATE bosp_stok_opname SET tahun=?, bulan=?, sumber_dana=?, tanggal=?, nomor_ba=?, petugas_nama=?, catatan=?, items_json=? WHERE id_opname=? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iissssssi', $yrOp, $blOp, $srcOp, $tgl, $noBa, $petugas, $cat, $jsonStore, $idOpn);
                    if (mysqli_stmt_execute($st)) $savedId = $idOpn;
                    mysqli_stmt_close($st);
                }
            } else {
                $st = @mysqli_prepare($koneksi, "INSERT INTO bosp_stok_opname (school_id, tahun, bulan, sumber_dana, tanggal, nomor_ba, petugas_nama, catatan, items_json, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iiissssssi', $school_id, $yrOp, $blOp, $srcOp, $tgl, $noBa, $petugas, $cat, $jsonStore, $uid);
                    if (mysqli_stmt_execute($st)) $savedId = (int)mysqli_insert_id($koneksi);
                    mysqli_stmt_close($st);
                }
            }
            if ($savedId > 0) {
                if ((string)($_POST['save_and_print'] ?? '0') === '1') {
                    header('Location: cetak.php?doc=stock_opname&id=' . $savedId . '&' . bosp_qs($ctx));
                    exit;
                }
                $_GET['edit_id'] = $savedId;
                $ctx['pesan'] = "Stock Opname {$noBa} tersimpan (" . count($cleanItems) . " barang, " . count($cleanPemakai) . " pemakai).";
            } else {
                $ctx['pesan'] = 'Gagal menyimpan Stock Opname.';
                $ctx['tipe'] = 'error';
            }
        }
    }
}

// Ambil barang RAPBS (filtered) & PTK sekolah
$bCondR = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
$sCondR = ($sumber !== 'Semua') ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber)) : '';
$rkasList = [];
$qr = @mysqli_query($koneksi, "SELECT id_rkas, bulan, sumber_dana, kode_rekening, nama_rekening, uraian, anggaran FROM bosp_rkas WHERE $schWhere AND tahun = $tahun $bCondR $sCondR ORDER BY (bulan = 0) ASC, bulan ASC, no_urut ASC");
if ($qr) {
    while ($r = mysqli_fetch_assoc($qr)) $rkasList[] = $r;
}
if (!$rkasList && ($bulan > 0 || $sumber !== 'Semua')) {
    $qr2 = @mysqli_query($koneksi, "SELECT id_rkas, bulan, sumber_dana, kode_rekening, nama_rekening, uraian, anggaran FROM bosp_rkas WHERE $schWhere AND tahun = $tahun ORDER BY (bulan = 0) ASC, bulan ASC, no_urut ASC");
    if ($qr2) {
        while ($r = mysqli_fetch_assoc($qr2)) $rkasList[] = $r;
    }
}
$ptkList = bosp_fetch_ptk_list($koneksi, $school_id);

// Edit state
$editId = max(0, (int)($_GET['edit_id'] ?? 0));
$formState = [
    'id_opname'   => 0,
    'tanggal'     => date('Y-m-d'),
    'bulan'       => $bulan > 0 ? $bulan : (int)date('n'),
    'sumber_dana' => $sumber !== 'Semua' ? $sumber : 'BOSP Reguler',
    'nomor_ba'    => '',
    'petugas'     => $cfg['operator_nama'] ?: $cfg['bendahara_nama'] ?: 'Pengurus Barang Sekolah',
    'catatan'     => 'Daftar stock opname bahan habis pakai & tanda terima pemakai.',
];
$initItems = [];
$initPemakai = [];
if ($editId > 0) {
    $qe = @mysqli_query($koneksi, "SELECT * FROM bosp_stok_opname WHERE id_opname = $editId AND $schWhere LIMIT 1");
    if ($qe && ($re = mysqli_fetch_assoc($qe))) {
        $dec = json_decode((string)($re['items_json'] ?? '{}'), true);
        $formState = [
            'id_opname'   => (int)$re['id_opname'],
            'tanggal'     => (string)$re['tanggal'],
            'bulan'       => (int)$re['bulan'],
            'sumber_dana' => (string)($re['sumber_dana'] ?: ($dec['sumber_dana'] ?? 'BOSP Reguler')),
            'nomor_ba'    => (string)$re['nomor_ba'],
            'petugas'     => (string)$re['petugas_nama'],
            'catatan'     => (string)$re['catatan'],
        ];
        if (!empty($dec['items']) && is_array($dec['items'])) $initItems = $dec['items'];
        if (!empty($dec['pemakai']) && is_array($dec['pemakai'])) $initPemakai = $dec['pemakai'];
    }
}
if (!$initItems) $initItems[] = ['nama' => '', 'satuan' => 'pcs', 'masuk' => 0, 'dipakai' => 0, 'sisa' => 0, 'ket' => ''];
if (!$initPemakai) $initPemakai[] = ['nama' => '', 'jabatan' => '', 'barang' => '', 'qty' => ''];

// Arsip Stock Opname
$sCondOp = ($sumber !== 'Semua') ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber)) : '';
$bCondOp = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
$archive = [];
$qa = @mysqli_query($koneksi, "SELECT * FROM bosp_stok_opname WHERE $schWhere AND tahun = $tahun $bCondOp $sCondOp ORDER BY tanggal DESC, id_opname DESC LIMIT 50");
if ($qa) {
    while ($ra = mysqli_fetch_assoc($qa)) $archive[] = $ra;
}

$opnTabDefault = (($_GET['tab'] ?? '') === 'arsip' && $formState['id_opname'] <= 0) ? 'arsip' : 'form';

bosp_render_top(
    $ctx,
    'stockopname',
    '📦 Stock Opname & Tanda Terima Pemakai',
    'Tarik barang dari RAPBS, pilih guru pemakainya, lalu cetak Berita Acara lengkap dengan kolom Tanda Tangan (TTD).'
);
$qsStr = bosp_qs($ctx);
?>

<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px">
  <div class="bs-subtabs" role="tablist">
    <button type="button" class="bs-subtab <?= $opnTabDefault === 'form' ? 'active' : ''; ?> opn-pane-btn" data-pane="form">
      <?= $formState['id_opname'] > 0 ? '✏️ Edit Stock Opname' : '✨ Buat Stock Opname Baru'; ?>
    </button>
    <button type="button" class="bs-subtab <?= $opnTabDefault === 'arsip' ? 'active' : ''; ?> opn-pane-btn" data-pane="arsip">
      🗂️ Arsip Tersimpan (<?= count($archive); ?>)
    </button>
  </div>
  <?php if ($formState['id_opname'] > 0): ?>
    <a class="bs-btn muted sm" href="stockopname.php?<?= bosp_h($qsStr); ?>">➕ Buat Baru</a>
  <?php endif; ?>
</div>

<section class="bs-card" id="opnPaneForm" style="<?= $opnTabDefault === 'form' ? '' : 'display:none;'; ?>">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:12px">
    <h2 style="margin:0"><?= $formState['id_opname'] > 0 ? '✏️ Edit Stock Opname' : '✨ Buat Stock Opname & Daftar Pemakai'; ?></h2>
    <div style="display:flex;gap:6px;flex-wrap:wrap">
      <button type="button" class="bs-btn sm" id="btnPickRkasOpname">📋 Tarik Barang RAPBS (<?= count($rkasList); ?>)</button>
      <button type="button" class="bs-btn save sm" id="btnPickPtkOpname">👩‍🏫 Pilih Guru Pemakai (<?= count($ptkList); ?>)</button>
    </div>
  </div>

  <form method="post" action="?<?= bosp_h($qsStr); ?>" id="formOpname">
    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
    <input type="hidden" name="aksi" value="simpan_opname">
    <input type="hidden" name="id_opname" value="<?= (int)$formState['id_opname']; ?>">
    <input type="hidden" name="opname_payload_json" id="opnamePayloadJson" value="">
    <input type="hidden" name="save_and_print" id="inpOpnPrint" value="0">

    <div class="bs-grid4" style="margin-bottom:10px">
      <div class="bs-field"><label>Tanggal Stock Opname</label><input class="bs-fc" type="date" name="tanggal" value="<?= bosp_h($formState['tanggal']); ?>" required></div>
      <div class="bs-field"><label>Bulan</label>
        <select class="bs-fc" name="bulan_opname">
          <?php for ($m = 1; $m <= 12; $m++): ?>
            <option value="<?= $m; ?>" <?= (int)$formState['bulan'] === $m ? 'selected' : ''; ?>><?= bosp_h(bosp_bulan_nama($m)); ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="bs-field"><label>Sumber Dana</label>
        <select class="bs-fc" name="sumber_dana">
          <?php foreach (['BOSP Reguler', 'BOSP Kinerja', 'SiLPA', 'Lainnya'] as $sd): ?>
            <option value="<?= $sd; ?>" <?= $formState['sumber_dana'] === $sd ? 'selected' : ''; ?>><?= $sd === 'BOSP Kinerja' ? 'BOSKIN (BOSP Kinerja)' : $sd; ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="bs-field"><label>Petugas Pengelola Barang</label><input class="bs-fc" name="petugas_nama" value="<?= bosp_h($formState['petugas']); ?>"></div>
    </div>

    <!-- Tabel 1: Barang dari RAPBS -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin:12px 0 6px">
      <strong style="font-size:13.5px">1️⃣ Daftar Barang (Tarik dari RAPBS atau Ketik Manual)</strong>
      <button type="button" class="bs-btn muted sm" id="btnAddOpnItem">+ Tambah Barang</button>
    </div>
    <div class="bs-tbl-wrap" style="margin-bottom:14px">
      <table class="bs-tbl">
        <thead>
          <tr>
            <th>Nama Barang / ATK</th>
            <th style="width:90px">Satuan</th>
            <th style="width:95px">Masuk</th>
            <th style="width:95px">Dipakai</th>
            <th style="width:85px">Sisa</th>
            <th>Keterangan</th>
            <th style="width:40px">✕</th>
          </tr>
        </thead>
        <tbody id="opnItemsTbody"></tbody>
      </table>
    </div>

    <!-- Tabel 2: Siapa Saja yang Pakai (TTD) -->
    <div style="display:flex;justify-content:space-between;align-items:center;margin:12px 0 6px;flex-wrap:wrap;gap:6px">
      <strong style="font-size:13.5px">2️⃣ Siapa Saja yang Pakai Barang Ini? (Otomatis Punya Kolom TTD di Cetakan)</strong>
      <button type="button" class="bs-btn muted sm" id="btnAddOpnPemakai">+ Tambah Orang Pemakai</button>
    </div>
    <div class="bs-tbl-wrap" style="margin-bottom:12px">
      <table class="bs-tbl">
        <thead>
          <tr>
            <th>Nama Pemakai (Guru / PTK / Kelas)</th>
            <th>Jabatan / Bagian</th>
            <th>Barang yang Dipakai</th>
            <th style="width:110px">Jumlah</th>
            <th style="width:40px">✕</th>
          </tr>
        </thead>
        <tbody id="opnPemakaiTbody"></tbody>
      </table>
    </div>

    <details class="bs-adv">
      <summary>⚙️ Nomor Berita Acara &amp; Catatan (Otomatis jika dikosongkan)</summary>
      <div class="bs-grid2">
        <div class="bs-field" style="margin:0"><label>Nomor Berita Acara</label><input class="bs-fc" name="nomor_ba" value="<?= bosp_h($formState['nomor_ba']); ?>" placeholder="Otomatis terisi..."></div>
        <div class="bs-field" style="margin:0"><label>Catatan</label><input class="bs-fc" name="catatan" value="<?= bosp_h($formState['catatan']); ?>"></div>
      </div>
    </details>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
      <button type="submit" class="bs-btn print" id="btnSaveOpnPrint">⚡ Simpan &amp; Cetak Stock Opname + TTD</button>
      <button type="submit" class="bs-btn save" id="btnSaveOpnDraft">💾 Simpan Saja</button>
    </div>
  </form>
</section>

<section class="bs-card" id="opnPaneArsip" style="<?= $opnTabDefault === 'arsip' ? '' : 'display:none;'; ?>">
  <h2>🗂️ Arsip Stock Opname Tersimpan (<?= count($archive); ?>)</h2>
  <div class="bs-tbl-wrap">
    <table class="bs-tbl">
      <thead><tr><th>Tanggal &amp; Nomor</th><th>Sumber</th><th>Ringkasan Barang &amp; Pemakai</th><th>Aksi</th></tr></thead>
      <tbody>
        <?php foreach ($archive as $ar):
            $decA = json_decode((string)($ar['items_json'] ?? '{}'), true);
            $cBrg = is_array($decA['items'] ?? null) ? count($decA['items']) : 0;
            $cPmk = is_array($decA['pemakai'] ?? null) ? count($decA['pemakai']) : 0;
        ?>
          <tr>
            <td style="white-space:nowrap"><strong><?= bosp_h($ar['nomor_ba']); ?></strong><br><small><?= bosp_h($ar['tanggal']); ?></small></td>
            <td><span class="bs-pill <?= bosp_source_badge_class((string)$ar['sumber_dana']); ?>"><?= bosp_h(bosp_sumber_short_label((string)$ar['sumber_dana'])); ?></span></td>
            <td><?= $cBrg; ?> barang · <?= $cPmk; ?> pemakai bertanda tangan</td>
            <td style="white-space:nowrap">
              <div style="display:flex;gap:5px">
                <a class="bs-btn print sm" href="cetak.php?doc=stock_opname&amp;id=<?= (int)$ar['id_opname']; ?>&amp;<?= bosp_h($qsStr); ?>">🖨️ Cetak TTD</a>
                <a class="bs-btn muted sm" href="stockopname.php?<?= bosp_h($qsStr); ?>&amp;edit_id=<?= (int)$ar['id_opname']; ?>">✏️ Edit</a>
                <form method="post" action="?<?= bosp_h($qsStr); ?>&amp;tab=arsip" style="margin:0" onsubmit="return confirm('Hapus arsip Stock Opname ini?')">
                  <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                  <input type="hidden" name="aksi" value="hapus_opname">
                  <input type="hidden" name="id_opname" value="<?= (int)$ar['id_opname']; ?>">
                  <button type="submit" class="bs-btn danger sm">✕</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$archive): ?>
          <tr><td colspan="4" style="text-align:center;padding:24px;opacity:.75">Belum ada arsip Stock Opname tersimpan.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Modal Tarik Barang RAPBS -->
<div class="bs-modal-bg" id="opnRkasModal">
  <div class="bs-modal" style="max-width:740px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
      <strong>📋 Pilih Barang / ATK dari Data RAPBS</strong>
      <button type="button" class="bs-btn muted sm" onclick="document.getElementById('opnRkasModal').classList.remove('open')">✕</button>
    </div>
    <input type="search" id="opnRkasSearch" class="bs-fc" style="margin-bottom:8px" placeholder="🔍 Cari nama barang (mis: ATK, kertas, spidol, sapu)...">
    <div style="max-height:360px;overflow:auto;border:1px solid var(--play-row-border,#e2e8f0);border-radius:10px;margin-bottom:10px">
      <table class="bs-tbl" id="opnRkasTbl">
        <tbody>
          <?php foreach ($rkasList as $rk): ?>
            <tr data-search="<?= bosp_h(strtolower($rk['uraian'] . ' ' . $rk['nama_rekening'] . ' ' . $rk['sumber_dana'])); ?>">
              <td style="width:30px"><input type="checkbox" class="chk-opn-rkas" value="<?= bosp_h($rk['uraian']); ?>"></td>
              <td><strong><?= bosp_h($rk['uraian']); ?></strong><br><small><?= bosp_h(bosp_rkas_bulan_label((int)$rk['bulan'], true) . ' · ' . bosp_sumber_short_label((string)$rk['sumber_dana']) . ' · ' . bosp_rupiah($rk['anggaran'])); ?></small></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rkasList): ?>
            <tr><td style="text-align:center;padding:20px">Belum ada data RAPBS. Upload PDF RAPBS dulu di Data Awal.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div style="display:flex;justify-content:flex-end">
      <button type="button" class="bs-btn save" id="btnApplyOpnRkas">✓ Masukkan Barang Terpilih</button>
    </div>
  </div>
</div>

<!-- Modal Pilih PTK Pemakai -->
<div class="bs-modal-bg" id="opnPtkModal">
  <div class="bs-modal" style="max-width:640px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
      <strong>👩‍🏫 Pilih Siapa Saja yang Pakai Barang (Guru / PTK)</strong>
      <button type="button" class="bs-btn muted sm" onclick="document.getElementById('opnPtkModal').classList.remove('open')">✕</button>
    </div>
    <div style="display:flex;gap:8px;margin-bottom:8px">
      <input type="search" id="opnPtkSearch" class="bs-fc" placeholder="🔍 Cari nama guru / jabatan...">
      <button type="button" class="bs-btn sm" id="btnOpnPtkAll">✓ Centang Semua</button>
    </div>
    <div style="max-height:340px;overflow:auto;border:1px solid var(--play-row-border,#e2e8f0);border-radius:10px;margin-bottom:10px">
      <table class="bs-tbl" id="opnPtkTbl">
        <tbody>
          <?php foreach ($ptkList as $pt): ?>
            <tr data-search="<?= bosp_h(strtolower($pt['nama'] . ' ' . ($pt['jabatan'] ?? ''))); ?>">
              <td style="width:30px"><input type="checkbox" class="chk-opn-ptk" data-nama="<?= bosp_h($pt['nama']); ?>" data-jab="<?= bosp_h($pt['jabatan'] ?? 'Guru'); ?>"></td>
              <td><strong><?= bosp_h($pt['nama']); ?></strong><br><small><?= bosp_h($pt['jabatan'] ?: 'Guru / PTK'); ?></small></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$ptkList): ?>
            <tr><td style="text-align:center;padding:18px">Daftar guru belum ada di tabel guru — ketik langsung nama pemakai di tabel.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div style="display:flex;justify-content:flex-end">
      <button type="button" class="bs-btn save" id="btnApplyOpnPtk">✓ Masukkan ke Daftar Pemakai</button>
    </div>
  </div>
</div>

<script>
(function () {
    var itemsTb = document.getElementById('opnItemsTbody');
    var pemTb = document.getElementById('opnPemakaiTbody');
    var opnPF = document.getElementById('opnPaneForm');
    var opnPA = document.getElementById('opnPaneArsip');
    document.querySelectorAll('.opn-pane-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var p = this.getAttribute('data-pane');
            document.querySelectorAll('.opn-pane-btn').forEach(function (b) { b.classList.toggle('active', b === btn); });
            if (opnPF) opnPF.style.display = p === 'form' ? '' : 'none';
            if (opnPA) opnPA.style.display = p === 'arsip' ? '' : 'none';
        });
    });
    var initItems = <?= json_encode($initItems, JSON_UNESCAPED_UNICODE); ?>;
    var initPemakai = <?= json_encode($initPemakai, JSON_UNESCAPED_UNICODE); ?>;

    function addItemRow(d) {
        d = d || {};
        var tr = document.createElement('tr');
        var msk = parseFloat(d.masuk || 0) || 0;
        var pak = parseFloat(d.dipakai || 0) || 0;
        var sis = Math.max(0, msk - pak);
        tr.innerHTML =
            '<td><input class="bs-fc o-nm" style="min-height:32px;font-size:12.5px" placeholder="Nama Barang..." value="' + window.bospEsc(d.nama || '') + '"></td>'
            + '<td><input class="bs-fc o-sat" style="min-height:32px;font-size:12px" value="' + window.bospEsc(d.satuan || 'pcs') + '"></td>'
            + '<td><input class="bs-fc o-msk" type="number" step="0.01" min="0" style="min-height:32px;font-size:12.5px" value="' + msk + '"></td>'
            + '<td><input class="bs-fc o-pak" type="number" step="0.01" min="0" style="min-height:32px;font-size:12.5px" value="' + pak + '"></td>'
            + '<td><input class="bs-fc o-sis" readonly style="min-height:32px;font-size:12.5px;font-weight:700;background:rgba(148,163,184,.1)" value="' + sis + '"></td>'
            + '<td><input class="bs-fc o-ket" style="min-height:32px;font-size:12px" value="' + window.bospEsc(d.ket || '') + '" placeholder="Baik / Habis"></td>'
            + '<td><button type="button" class="bs-btn danger sm o-del">✕</button></td>';
        var recalcSisa = function () {
            var a = parseFloat(tr.querySelector('.o-msk').value || 0) || 0;
            var b = parseFloat(tr.querySelector('.o-pak').value || 0) || 0;
            tr.querySelector('.o-sis').value = Math.max(0, Math.round((a - b) * 100) / 100);
        };
        tr.querySelector('.o-msk').addEventListener('input', recalcSisa);
        tr.querySelector('.o-pak').addEventListener('input', recalcSisa);
        tr.querySelector('.o-del').addEventListener('click', function () {
            if (itemsTb.children.length > 1) tr.remove();
        });
        itemsTb.appendChild(tr);
    }

    function addPemakaiRow(d) {
        d = d || {};
        var tr = document.createElement('tr');
        tr.innerHTML =
            '<td><input class="bs-fc p-nm" style="min-height:32px;font-size:12.5px" placeholder="Nama Guru / Pemakai..." value="' + window.bospEsc(d.nama || '') + '"></td>'
            + '<td><input class="bs-fc p-jab" style="min-height:32px;font-size:12px" placeholder="Wali Kelas / TU" value="' + window.bospEsc(d.jabatan || '') + '"></td>'
            + '<td><input class="bs-fc p-brg" style="min-height:32px;font-size:12px" placeholder="Contoh: Kertas HVS, Spidol..." value="' + window.bospEsc(d.barang || '') + '"></td>'
            + '<td><input class="bs-fc p-qty" style="min-height:32px;font-size:12px" placeholder="1 rim / 2 bh" value="' + window.bospEsc(d.qty || '') + '"></td>'
            + '<td><button type="button" class="bs-btn danger sm p-del">✕</button></td>';
        tr.querySelector('.p-del').addEventListener('click', function () {
            if (pemTb.children.length > 1) tr.remove();
        });
        pemTb.appendChild(tr);
    }

    initItems.forEach(addItemRow);
    initPemakai.forEach(addPemakaiRow);
    document.getElementById('btnAddOpnItem')?.addEventListener('click', function () { addItemRow({}); });
    document.getElementById('btnAddOpnPemakai')?.addEventListener('click', function () { addPemakaiRow({}); });

    // Modals
    var rkasM = document.getElementById('opnRkasModal');
    var ptkM = document.getElementById('opnPtkModal');
    document.getElementById('btnPickRkasOpname')?.addEventListener('click', function () { rkasM.classList.add('open'); });
    document.getElementById('btnPickPtkOpname')?.addEventListener('click', function () { ptkM.classList.add('open'); });
    document.getElementById('opnRkasSearch')?.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('#opnRkasTbl tr[data-search]').forEach(function (tr) {
            tr.style.display = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
        });
    });
    document.getElementById('opnPtkSearch')?.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('#opnPtkTbl tr[data-search]').forEach(function (tr) {
            tr.style.display = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
        });
    });
    document.getElementById('btnOpnPtkAll')?.addEventListener('click', function () {
        document.querySelectorAll('.chk-opn-ptk').forEach(function (cb) { cb.checked = true; });
    });

    document.getElementById('btnApplyOpnRkas')?.addEventListener('click', function () {
        var picked = [];
        document.querySelectorAll('.chk-opn-rkas:checked').forEach(function (cb) {
            picked.push(cb.value);
            cb.checked = false;
        });
        if (picked.length) {
            if (itemsTb.children.length === 1 && !itemsTb.children[0].querySelector('.o-nm').value.trim()) {
                itemsTb.innerHTML = '';
            }
            picked.forEach(function (nm) {
                addItemRow({ nama: nm, satuan: 'paket', masuk: 1, dipakai: 1, ket: 'Baik / Terpakai' });
            });
        }
        rkasM.classList.remove('open');
    });

    document.getElementById('btnApplyOpnPtk')?.addEventListener('click', function () {
        var picked = [];
        document.querySelectorAll('.chk-opn-ptk:checked').forEach(function (cb) {
            picked.push({ nama: cb.getAttribute('data-nama') || '', jabatan: cb.getAttribute('data-jab') || '' });
            cb.checked = false;
        });
        if (picked.length) {
            if (pemTb.children.length === 1 && !pemTb.children[0].querySelector('.p-nm').value.trim()) {
                pemTb.innerHTML = '';
            }
            picked.forEach(function (p) {
                addPemakaiRow({ nama: p.nama, jabatan: p.jabatan, barang: 'ATK / Bahan Operasional', qty: '1 paket' });
            });
        }
        ptkM.classList.remove('open');
    });

    var inpPrint = document.getElementById('inpOpnPrint');
    document.getElementById('btnSaveOpnPrint')?.addEventListener('click', function () { inpPrint.value = '1'; });
    document.getElementById('btnSaveOpnDraft')?.addEventListener('click', function () { inpPrint.value = '0'; });
    document.getElementById('formOpname')?.addEventListener('submit', function (e) {
        if (e.submitter) inpPrint.value = e.submitter.id === 'btnSaveOpnPrint' ? '1' : '0';
        var items = [];
        itemsTb.querySelectorAll('tr').forEach(function (tr) {
            var nm = tr.querySelector('.o-nm').value.trim();
            if (!nm) return;
            items.push({
                nama: nm,
                satuan: tr.querySelector('.o-sat').value.trim() || 'pcs',
                masuk: parseFloat(tr.querySelector('.o-msk').value || 0) || 0,
                dipakai: parseFloat(tr.querySelector('.o-pak').value || 0) || 0,
                ket: tr.querySelector('.o-ket').value.trim()
            });
        });
        var pemakai = [];
        pemTb.querySelectorAll('tr').forEach(function (tr) {
            var nm = tr.querySelector('.p-nm').value.trim();
            if (!nm) return;
            pemakai.push({
                nama: nm,
                jabatan: tr.querySelector('.p-jab').value.trim(),
                barang: tr.querySelector('.p-brg').value.trim(),
                qty: tr.querySelector('.p-qty').value.trim()
            });
        });
        document.getElementById('opnamePayloadJson').value = JSON.stringify({ items: items, pemakai: pemakai });
    });
})();
</script>

<?php bosp_render_bottom($ctx); ?>
