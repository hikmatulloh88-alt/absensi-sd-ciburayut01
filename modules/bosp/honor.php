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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['aksi'] ?? ''), ['simpan_honor', 'hapus_honor'], true)) {
    if (!bosp_verify_csrf()) {
        $ctx['pesan'] = 'Sesi kedaluwarsa, silakan muat ulang.';
        $ctx['tipe'] = 'error';
    } elseif ((string)$_POST['aksi'] === 'hapus_honor') {
        $delNo = trim((string)($_POST['del_no_daftar'] ?? ''));
        if ($delNo !== '') {
            $stD = @mysqli_prepare($koneksi, "DELETE FROM bosp_honor_bayar WHERE no_daftar = ? AND $schWhere");
            if ($stD) {
                mysqli_stmt_bind_param($stD, 's', $delNo);
                mysqli_stmt_execute($stD);
                mysqli_stmt_close($stD);
                $ctx['pesan'] = "Daftar honor {$delNo} dihapus.";
            }
        }
    } else {
        $blnH   = max(1, min(12, (int)($_POST['bulan_honor'] ?? date('n'))));
        $tglH   = trim((string)($_POST['tanggal_bayar'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglH)) $tglH = date('Y-m-d');
        $yrH    = (int)date('Y', strtotime($tglH) ?: time());
        $srcRaw = trim((string)($_POST['sumber_dana'] ?? ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler')));
        $srcH   = strcasecmp($srcRaw, 'Lainnya') === 0 ? 'Lainnya' : bosp_normalize_sumber_dana($srcRaw);
        $oldNo  = trim((string)($_POST['orig_no_daftar'] ?? ''));
        $noDf   = mb_substr(trim((string)($_POST['no_daftar'] ?? '')), 0, 100);
        if ($noDf === '') $noDf = sprintf('HNR-%d-%02d-%s', $yrH, $blnH, substr((string)time(), -3));
        $rows   = json_decode((string)($_POST['honor_rows_json'] ?? '[]'), true);

        $clean = [];
        foreach (($rows ?? []) as $r) {
            if (!is_array($r)) continue;
            $nm = mb_substr(trim((string)($r['nama'] ?? '')), 0, 160);
            $ek = mb_substr(trim((string)($r['ekskul'] ?? '')), 0, 120);
            $qty = max(0.5, (float)($r['qty'] ?? 1));
            $trf = max(0, (int)($r['tarif'] ?? 0));
            $pph = max(0, (int)($r['pajak'] ?? 0));
            if ($nm === '' || $trf <= 0) continue;
            $kotor = (int)round($qty * $trf);
            $bersih = max(0, $kotor - $pph);
            $clean[] = [
                'nama'   => $nm,
                'ekskul' => $ek ?: 'Ekstrakurikuler',
                'qty'    => $qty,
                'tarif'  => $trf,
                'kotor'  => $kotor,
                'pphj'   => $pph > 0 ? 'PPh Ps. 21' : '',
                'pajak'  => $pph,
                'bersih' => $bersih,
                'ket'    => mb_substr(trim((string)($r['ket'] ?? '')), 0, 255),
            ];
        }

        if (!$clean) {
            $ctx['pesan'] = 'Isi minimal 1 pembina ekskul dengan tarif nominal > 0.';
            $ctx['tipe'] = 'error';
        } else {
            if ($oldNo !== '') {
                $stDel = @mysqli_prepare($koneksi, "DELETE FROM bosp_honor_bayar WHERE no_daftar = ? AND $schWhere");
                if ($stDel) {
                    mysqli_stmt_bind_param($stDel, 's', $oldNo);
                    mysqli_stmt_execute($stDel);
                    mysqli_stmt_close($stDel);
                }
            }
            $stIn = @mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_honor_bayar
                 (school_id, tahun, bulan, sumber_dana, tanggal_bayar, no_daftar, id_pembina, nama_pembina, nama_ekskul, jumlah_satuan, tarif_satuan, jumlah_kotor, pph_jenis, potongan_pajak, jumlah_bersih, catatan, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))"
            );
            $ins = 0;
            $totBersih = 0;
            if ($stIn) {
                foreach ($clean as $c) {
                    mysqli_stmt_bind_param(
                        $stIn,
                        'iiisssssdiisiisi',
                        $school_id, $yrH, $blnH, $srcH, $tglH, $noDf,
                        $c['nama'], $c['ekskul'], $c['qty'], $c['tarif'], $c['kotor'], $c['pphj'], $c['pajak'], $c['bersih'], $c['ket'], $uid
                    );
                    if (mysqli_stmt_execute($stIn)) {
                        $ins++;
                        $totBersih += $c['bersih'];
                    }
                }
                mysqli_stmt_close($stIn);
            }
            if ($ins > 0) {
                if ((string)($_POST['save_and_print'] ?? '0') === '1') {
                    header('Location: cetak.php?doc=honor_eskul&no=' . urlencode($noDf) . '&' . bosp_qs($ctx));
                    exit;
                }
                $_GET['edit_no'] = $noDf;
                $ctx['pesan'] = "Daftar Honor {$noDf} tersimpan ({$ins} pembina · Total " . bosp_rupiah($totBersih) . ').';
            } else {
                $ctx['pesan'] = 'Gagal menyimpan daftar honor.';
                $ctx['tipe'] = 'error';
            }
        }
    }
}

$ptkList = bosp_fetch_ptk_list($koneksi, $school_id);
// Ambil daftar ekstrakurikuler aktif dari tabel utama sekolah jika ada
$ekskulPresets = ['Pramuka', 'Pencak Silat', 'Hadroh / Marawis', 'Drumband', 'Tari Tradisional', 'BTQ / Tahfidz', 'Olahraga / Futsal'];
try {
    $qe = @mysqli_query($koneksi, "SELECT e.nama_ekskul, g.nama AS pembina_nama FROM ekstrakurikuler e LEFT JOIN guru g ON g.id_guru = e.id_guru_pembina WHERE e.status='Aktif' ORDER BY e.nama_ekskul ASC");
    if ($qe && mysqli_num_rows($qe) > 0) {
        $fromDb = [];
        while ($re = mysqli_fetch_assoc($qe)) {
            if (!empty($re['nama_ekskul'])) $fromDb[] = $re['nama_ekskul'];
        }
        if ($fromDb) $ekskulPresets = array_values(array_unique(array_merge($fromDb, $ekskulPresets)));
    }
} catch (Throwable $ignored) {}

// State edit
$editNo = trim((string)($_GET['edit_no'] ?? ''));
$formMeta = [
    'orig_no'     => '',
    'no_daftar'   => '',
    'bulan'       => $bulan > 0 ? $bulan : (int)date('n'),
    'tanggal'     => date('Y-m-d'),
    'sumber_dana' => $sumber !== 'Semua' ? $sumber : 'BOSP Reguler',
];
$initRows = [];
if ($editNo !== '') {
    $stE = @mysqli_prepare($koneksi, "SELECT * FROM bosp_honor_bayar WHERE no_daftar = ? AND $schWhere ORDER BY id_honor ASC");
    if ($stE) {
        mysqli_stmt_bind_param($stE, 's', $editNo);
        mysqli_stmt_execute($stE);
        $rsE = mysqli_stmt_get_result($stE);
        while ($rsE && ($rw = mysqli_fetch_assoc($rsE))) {
            if ($formMeta['orig_no'] === '') {
                $formMeta = [
                    'orig_no'     => (string)$rw['no_daftar'],
                    'no_daftar'   => (string)$rw['no_daftar'],
                    'bulan'       => (int)$rw['bulan'],
                    'tanggal'     => (string)$rw['tanggal_bayar'],
                    'sumber_dana' => (string)$rw['sumber_dana'],
                ];
            }
            $initRows[] = [
                'nama'   => (string)$rw['nama_pembina'],
                'ekskul' => (string)$rw['nama_ekskul'],
                'qty'    => (float)$rw['jumlah_satuan'],
                'tarif'  => (int)$rw['tarif_satuan'],
                'pajak'  => (int)$rw['potongan_pajak'],
                'ket'    => (string)$rw['catatan'],
            ];
        }
        mysqli_stmt_close($stE);
    }
}
if (!$initRows) {
    $initRows[] = ['nama' => '', 'ekskul' => $ekskulPresets[0] ?? 'Pramuka', 'qty' => 4, 'tarif' => 50000, 'pajak' => 0, 'ket' => ''];
}

// Arsip per no_daftar
$sCondH = ($sumber !== 'Semua') ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber)) : '';
$bCondH = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
$archiveGroups = [];
$qa = @mysqli_query(
    $koneksi,
    "SELECT no_daftar, MAX(bulan) AS bulan, MAX(sumber_dana) AS sumber_dana, MAX(tanggal_bayar) AS tanggal_bayar, COUNT(*) AS cnt, COALESCE(SUM(jumlah_bersih),0) AS tot
     FROM bosp_honor_bayar
     WHERE $schWhere AND tahun = $tahun $bCondH $sCondH
     GROUP BY no_daftar
     ORDER BY MAX(tanggal_bayar) DESC, MAX(id_honor) DESC
     LIMIT 50"
);
if ($qa) {
    while ($ra = mysqli_fetch_assoc($qa)) $archiveGroups[] = $ra;
}

$hnrTabDefault = (($_GET['tab'] ?? '') === 'arsip' && $formMeta['orig_no'] === '') ? 'arsip' : 'form';

bosp_render_top(
    $ctx,
    'honor',
    '🎓 Honorarium Ekskul + TTD',
    'Pilih pembina ekskul, isi jumlah hadir & tarif, lalu cetak daftar penerimaan lengkap dengan kolom Tanda Tangan.'
);
$qsStr = bosp_qs($ctx);
?>

<datalist id="dlEkskulList">
  <?php foreach ($ekskulPresets as $ep): ?><option value="<?= bosp_h($ep); ?>"><?php endforeach; ?>
</datalist>
<datalist id="dlPtkHonor">
  <?php foreach ($ptkList as $pt): ?><option value="<?= bosp_h($pt['nama']); ?>"><?php endforeach; ?>
</datalist>

<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px">
  <div class="bs-subtabs" role="tablist">
    <button type="button" class="bs-subtab <?= $hnrTabDefault === 'form' ? 'active' : ''; ?> hnr-pane-btn" data-pane="form">
      <?= $formMeta['orig_no'] !== '' ? ('✏️ Edit Daftar ' . bosp_h($formMeta['orig_no'])) : '✨ Buat Daftar Honor'; ?>
    </button>
    <button type="button" class="bs-subtab <?= $hnrTabDefault === 'arsip' ? 'active' : ''; ?> hnr-pane-btn" data-pane="arsip">
      🗂️ Arsip Tersimpan (<?= count($archiveGroups); ?>)
    </button>
  </div>
  <?php if ($formMeta['orig_no'] !== ''): ?>
    <a class="bs-btn muted sm" href="honor.php?<?= bosp_h($qsStr); ?>">➕ Buat Daftar Baru</a>
  <?php endif; ?>
</div>

<section class="bs-card" id="hnrPaneForm" style="<?= $hnrTabDefault === 'form' ? '' : 'display:none;'; ?>">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px">
    <h2 style="margin:0"><?= $formMeta['orig_no'] !== '' ? ('✏️ Edit Daftar Honor ' . bosp_h($formMeta['orig_no'])) : '✨ Buat Daftar Penerimaan Honor Ekskul'; ?></h2>
    <div style="display:flex;gap:6px;flex-wrap:wrap">
      <button type="button" class="bs-btn save sm" id="btnPickPtkHonor">👩‍🏫 Tarik Guru / Pembina (<?= count($ptkList); ?>)</button>
      <button type="button" class="bs-btn muted sm" id="btnAddHonorRow">+ Tambah Baris</button>
    </div>
  </div>

  <form method="post" action="?<?= bosp_h($qsStr); ?>" id="formHonor">
    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
    <input type="hidden" name="aksi" value="simpan_honor">
    <input type="hidden" name="orig_no_daftar" value="<?= bosp_h($formMeta['orig_no']); ?>">
    <input type="hidden" name="honor_rows_json" id="honorRowsJson" value="">
    <input type="hidden" name="save_and_print" id="inpHnrPrint" value="0">

    <div class="bs-grid4" style="margin-bottom:10px">
      <div class="bs-field"><label>Bulan Kegiatan</label>
        <select class="bs-fc" name="bulan_honor">
          <?php for ($m = 1; $m <= 12; $m++): ?>
            <option value="<?= $m; ?>" <?= (int)$formMeta['bulan'] === $m ? 'selected' : ''; ?>><?= bosp_h(bosp_bulan_nama($m)); ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="bs-field"><label>Tanggal Pembayaran</label><input class="bs-fc" type="date" name="tanggal_bayar" value="<?= bosp_h($formMeta['tanggal']); ?>" required></div>
      <div class="bs-field"><label>Sumber Dana</label>
        <select class="bs-fc" name="sumber_dana">
          <?php foreach (['BOSP Reguler', 'BOSP Kinerja', 'SiLPA', 'Lainnya'] as $sd): ?>
            <option value="<?= $sd; ?>" <?= $formMeta['sumber_dana'] === $sd ? 'selected' : ''; ?>><?= $sd === 'BOSP Kinerja' ? 'BOSKIN (BOSP Kinerja)' : $sd; ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="bs-field"><label>Nomor Daftar (otomatis jika kosong)</label><input class="bs-fc" name="no_daftar" value="<?= bosp_h($formMeta['no_daftar']); ?>" placeholder="HNR-..."></div>
    </div>

    <div class="bs-tbl-wrap" style="margin-bottom:10px">
      <table class="bs-tbl">
        <thead>
          <tr>
            <th>Nama Pembina / Pelatih *</th>
            <th>Nama Ekskul</th>
            <th style="width:90px">Jml Hadir</th>
            <th style="width:125px">Tarif (Rp)</th>
            <th style="width:115px">Pot. PPh</th>
            <th class="bs-num" style="width:125px">Diterima</th>
            <th style="width:40px">✕</th>
          </tr>
        </thead>
        <tbody id="honorTbody"></tbody>
      </table>
    </div>

    <div class="bs-summary" style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px">
      <div>Bruto: <strong id="hnrTotKotor">Rp 0</strong> · Pajak: <strong id="hnrTotPajak">Rp 0</strong> · <strong>Total Dibayarkan: <span id="hnrTotBersih">Rp 0</span></strong></div>
      <div><em>Kolom Tanda Tangan (TTD) otomatis disiapkan di lembar cetak.</em></div>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <button type="submit" class="bs-btn print" id="btnHnrPrint">⚡ Simpan &amp; Cetak Daftar Honor (TTD)</button>
      <button type="submit" class="bs-btn save" id="btnHnrSave">💾 Simpan Saja</button>
    </div>
  </form>
</section>

<section class="bs-card" id="hnrPaneArsip" style="<?= $hnrTabDefault === 'arsip' ? '' : 'display:none;'; ?>">
  <h2>🗂️ Arsip Daftar Honor Ekskul (<?= count($archiveGroups); ?>)</h2>
  <div class="bs-tbl-wrap">
    <table class="bs-tbl">
      <thead><tr><th>Nomor &amp; Tanggal</th><th>Bulan / Sumber</th><th>Penerima</th><th class="bs-num">Total Dibayar</th><th>Aksi</th></tr></thead>
      <tbody>
        <?php foreach ($archiveGroups as $ag): ?>
          <tr>
            <td style="white-space:nowrap"><strong><?= bosp_h($ag['no_daftar']); ?></strong><br><small><?= bosp_h($ag['tanggal_bayar']); ?></small></td>
            <td><span class="bs-pill info"><?= bosp_h(bosp_bulan_nama((int)$ag['bulan'])); ?></span> <span class="bs-pill <?= bosp_source_badge_class((string)$ag['sumber_dana']); ?>"><?= bosp_h(bosp_sumber_short_label((string)$ag['sumber_dana'])); ?></span></td>
            <td><?= (int)$ag['cnt']; ?> pembina</td>
            <td class="bs-num"><strong><?= bosp_h(bosp_rupiah($ag['tot'])); ?></strong></td>
            <td style="white-space:nowrap">
              <div style="display:flex;gap:5px">
                <a class="bs-btn print sm" href="cetak.php?doc=honor_eskul&amp;no=<?= urlencode((string)$ag['no_daftar']); ?>&amp;<?= bosp_h($qsStr); ?>">🖨️ Cetak TTD</a>
                <a class="bs-btn muted sm" href="honor.php?<?= bosp_h($qsStr); ?>&amp;edit_no=<?= urlencode((string)$ag['no_daftar']); ?>">✏️ Edit</a>
                <form method="post" action="?<?= bosp_h($qsStr); ?>&amp;tab=arsip" style="margin:0" onsubmit="return confirm('Hapus daftar honor ini?')">
                  <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                  <input type="hidden" name="aksi" value="hapus_honor">
                  <input type="hidden" name="del_no_daftar" value="<?= bosp_h($ag['no_daftar']); ?>">
                  <button type="submit" class="bs-btn danger sm">✕</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$archiveGroups): ?>
          <tr><td colspan="5" style="text-align:center;padding:24px;opacity:.75">Belum ada daftar honor ekskul tersimpan.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Modal Pilih PTK -->
<div class="bs-modal-bg" id="hnrPtkModal">
  <div class="bs-modal" style="max-width:600px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
      <strong>👩‍🏫 Pilih Pembina Ekskul dari PTK / Guru</strong>
      <button type="button" class="bs-btn muted sm" onclick="document.getElementById('hnrPtkModal').classList.remove('open')">✕</button>
    </div>
    <input type="search" id="hnrPtkSearch" class="bs-fc" style="margin-bottom:8px" placeholder="🔍 Cari nama guru...">
    <div style="max-height:330px;overflow:auto;border:1px solid var(--play-row-border,#e2e8f0);border-radius:10px;margin-bottom:10px">
      <table class="bs-tbl" id="hnrPtkTbl">
        <tbody>
          <?php foreach ($ptkList as $pt): ?>
            <tr data-search="<?= bosp_h(strtolower($pt['nama'])); ?>">
              <td style="width:30px"><input type="checkbox" class="chk-hnr-ptk" value="<?= bosp_h($pt['nama']); ?>"></td>
              <td><strong><?= bosp_h($pt['nama']); ?></strong><br><small><?= bosp_h($pt['jabatan'] ?: 'Guru / PTK'); ?></small></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div style="display:flex;justify-content:flex-end">
      <button type="button" class="bs-btn save" id="btnApplyHnrPtk">✓ Masukkan ke Daftar</button>
    </div>
  </div>
</div>

<script>
(function () {
    var tb = document.getElementById('honorTbody');
    var initRows = <?= json_encode($initRows, JSON_UNESCAPED_UNICODE); ?>;
    var hnrPF = document.getElementById('hnrPaneForm');
    var hnrPA = document.getElementById('hnrPaneArsip');
    document.querySelectorAll('.hnr-pane-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var p = this.getAttribute('data-pane');
            document.querySelectorAll('.hnr-pane-btn').forEach(function (b) { b.classList.toggle('active', b === btn); });
            if (hnrPF) hnrPF.style.display = p === 'form' ? '' : 'none';
            if (hnrPA) hnrPA.style.display = p === 'arsip' ? '' : 'none';
        });
    });

    function recalcAll() {
        var totK = 0, totP = 0, totB = 0;
        tb.querySelectorAll('tr').forEach(function (tr) {
            var q = parseFloat(tr.querySelector('.h-qty').value || 0) || 0;
            var t = parseInt(tr.querySelector('.h-trf').value || 0, 10) || 0;
            var p = parseInt(tr.querySelector('.h-pjk').value || 0, 10) || 0;
            var k = Math.round(q * t);
            var b = Math.max(0, k - p);
            tr.querySelector('.h-net').textContent = window.bospFmtRp(b);
            totK += k; totP += p; totB += b;
        });
        document.getElementById('hnrTotKotor').textContent = window.bospFmtRp(totK);
        document.getElementById('hnrTotPajak').textContent = window.bospFmtRp(totP);
        document.getElementById('hnrTotBersih').textContent = window.bospFmtRp(totB);
    }

    function addRow(d) {
        d = d || {};
        var tr = document.createElement('tr');
        tr.innerHTML =
            '<td><input class="bs-fc h-nm" list="dlPtkHonor" style="min-height:32px;font-size:12.5px" placeholder="Nama Pembina..." value="' + window.bospEsc(d.nama || '') + '"></td>'
            + '<td><input class="bs-fc h-eks" list="dlEkskulList" style="min-height:32px;font-size:12.5px" placeholder="Nama Ekskul..." value="' + window.bospEsc(d.ekskul || 'Pramuka') + '"></td>'
            + '<td><input class="bs-fc h-qty" type="number" step="0.5" min="0.5" style="min-height:32px;font-size:12.5px" value="' + (parseFloat(d.qty || 4) || 4) + '"></td>'
            + '<td><input class="bs-fc h-trf" type="number" min="0" style="min-height:32px;font-size:12.5px" value="' + (parseInt(d.tarif || 50000, 10) || 0) + '"></td>'
            + '<td><input class="bs-fc h-pjk" type="number" min="0" style="min-height:32px;font-size:12.5px" value="' + (parseInt(d.pajak || 0, 10) || 0) + '"></td>'
            + '<td class="bs-num"><strong class="h-net">Rp 0</strong></td>'
            + '<td><button type="button" class="bs-btn danger sm h-del">✕</button></td>';
        ['.h-qty', '.h-trf', '.h-pjk'].forEach(function (cls) {
            tr.querySelector(cls).addEventListener('input', recalcAll);
        });
        tr.querySelector('.h-del').addEventListener('click', function () {
            if (tb.children.length > 1) tr.remove();
            recalcAll();
        });
        tb.appendChild(tr);
        recalcAll();
    }

    initRows.forEach(addRow);
    document.getElementById('btnAddHonorRow')?.addEventListener('click', function () { addRow({}); });

    var ptkM = document.getElementById('hnrPtkModal');
    document.getElementById('btnPickPtkHonor')?.addEventListener('click', function () { ptkM.classList.add('open'); });
    document.getElementById('hnrPtkSearch')?.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('#hnrPtkTbl tr[data-search]').forEach(function (tr) {
            tr.style.display = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
        });
    });
    document.getElementById('btnApplyHnrPtk')?.addEventListener('click', function () {
        var picked = [];
        document.querySelectorAll('.chk-hnr-ptk:checked').forEach(function (cb) {
            picked.push(cb.value);
            cb.checked = false;
        });
        if (picked.length) {
            if (tb.children.length === 1 && !tb.children[0].querySelector('.h-nm').value.trim()) tb.innerHTML = '';
            picked.forEach(function (nm) { addRow({ nama: nm, ekskul: 'Pramuka', qty: 4, tarif: 50000, pajak: 0 }); });
        }
        ptkM.classList.remove('open');
    });

    var inpP = document.getElementById('inpHnrPrint');
    document.getElementById('btnHnrPrint')?.addEventListener('click', function () { inpP.value = '1'; });
    document.getElementById('btnHnrSave')?.addEventListener('click', function () { inpP.value = '0'; });
    document.getElementById('formHonor')?.addEventListener('submit', function (e) {
        if (e.submitter) inpP.value = e.submitter.id === 'btnHnrPrint' ? '1' : '0';
        var arr = [];
        tb.querySelectorAll('tr').forEach(function (tr) {
            var nm = tr.querySelector('.h-nm').value.trim();
            var trf = parseInt(tr.querySelector('.h-trf').value || 0, 10) || 0;
            if (!nm || trf <= 0) return;
            arr.push({
                nama: nm,
                ekskul: tr.querySelector('.h-eks').value.trim() || 'Ekstrakurikuler',
                qty: parseFloat(tr.querySelector('.h-qty').value || 1) || 1,
                tarif: trf,
                pajak: parseInt(tr.querySelector('.h-pjk').value || 0, 10) || 0
            });
        });
        document.getElementById('honorRowsJson').value = JSON.stringify(arr);
    });
})();
</script>

<?php bosp_render_bottom($ctx); ?>
