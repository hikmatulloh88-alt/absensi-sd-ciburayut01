<?php
declare(strict_types=1);

/**
 * Tampilan Tab ?tab=stok — Stok Barang Habis Pakai (BHP) & Inventaris Aset / KIB.
 * Di-include dari modules/bosp/index.php (memiliki $koneksi, $school_id, $schWhere, $tahun, $bulan, $sumber, $sumberQs, $guruList, $rekananList, $cfg).
 */

bosp_pendukung_ensure_schema($koneksi);

$sub = in_array(($_REQUEST['sub'] ?? $_POST['sub_tab'] ?? 'bhp'), ['bhp', 'aset'], true)
    ? (string)($_REQUEST['sub'] ?? $_POST['sub_tab'] ?? 'bhp')
    : 'bhp';

$defaultTglPeriode = bosp_pendukung_default_tgl($tahun, $bulan);
$tglCepatLbl = $bulan > 0 ? ('Pakai Tgl ' . bosp_bulan_nama($bulan)) : 'Pakai Tgl Hari Ini';
$srcDefault = $sumber !== 'Semua' ? $sumber : 'BOSP Reguler';

$statusStok = bosp_pendukung_status_summary($koneksi, $school_id, $tahun, $bulan, $sumber, 'stok');
bosp_pendukung_render_guide_strip('stok', $statusStok, [
    'Klik <strong>Ambil dari Belanja SPJ</strong> untuk menarik rincian barang dari belanja BOSP (seperti ATK/SIPLah) tanpa ketik ulang dan anti-dobel.',
    'Catat pemakaian barang tiap guru/staf mengambil barang agar sisa stok &amp; <strong>Buku Pemakaian (kolom paraf)</strong> selalu rapi.',
    'Lakukan <strong>Stock Opname</strong> di akhir bulan/triwulan atau lengkapi <strong>Inventaris Aset (KIB)</strong> jika ada Belanja Modal.',
]);

/* Muat data BHP */
$barangList = [];
$barangById = [];
$totalNilaiStok = 0;
try {
    $qb = @mysqli_query($koneksi, "SELECT * FROM bosp_stok_barang WHERE $schWhere ORDER BY nama_barang ASC, id_barang ASC");
    if ($qb) {
        while ($r = mysqli_fetch_assoc($qb)) {
            $bid = (int)$r['id_barang'];
            $totalNilaiStok += (int)round((float)$r['stok_saat_ini'] * (int)$r['harga_terakhir']);
            $barangList[] = $r;
            $barangById[$bid] = $r;
        }
    }
} catch (Throwable $ignored) {}

$mutasiList = [];
try {
    $bMutCond = $bulan > 0 ? (" AND m.bulan = " . (int)$bulan) : '';
    $sMutCond = bosp_sumber_sql_clause($koneksi, 'm.sumber_dana', $sumber);
    $sMutSql  = $sMutCond !== '' ? (" AND " . $sMutCond) : '';
    $qm = @mysqli_query(
        $koneksi,
        "SELECT m.*, b.nama_barang, b.satuan, b.kategori
         FROM bosp_stok_mutasi m
         JOIN bosp_stok_barang b ON b.id_barang = m.id_barang
         WHERE " . bosp_school_where('m', $school_id) . " AND m.tahun = " . (int)$tahun . " $bMutCond $sMutSql
         ORDER BY m.tanggal DESC, m.id_mutasi DESC
         LIMIT 250"
    );
    if ($qm) {
        while ($r = mysqli_fetch_assoc($qm)) {
            $mutasiList[] = $r;
        }
    }
} catch (Throwable $ignored) {}

$opnameList = [];
try {
    $qo = @mysqli_query($koneksi, "SELECT * FROM bosp_stok_opname WHERE $schWhere AND tahun = " . (int)$tahun . " ORDER BY tanggal DESC, id_opname DESC LIMIT 40");
    if ($qo) {
        while ($r = mysqli_fetch_assoc($qo)) {
            $opnameList[] = $r;
        }
    }
} catch (Throwable $ignored) {}

/* Muat data Aset / KIB */
$asetList = [];
$editAset = null;
$editAsetId = max(0, (int)($_GET['edit_aset'] ?? 0));
$totalNilaiAset = 0;
try {
    $sAsetCond = bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber);
    $sAsetSql  = $sAsetCond !== '' ? (" AND ($sAsetCond" . ($editAsetId > 0 ? " OR id_aset = $editAsetId" : '') . ")") : '';
    $qa = @mysqli_query($koneksi, "SELECT * FROM bosp_aset_inventaris WHERE $schWhere $sAsetSql ORDER BY tahun_perolehan DESC, register ASC, id_aset ASC");
    if ($qa) {
        while ($r = mysqli_fetch_assoc($qa)) {
            if ($editAsetId > 0 && (int)$r['id_aset'] === $editAsetId) {
                $editAset = $r;
            }
            $totalNilaiAset += (int)$r['total_nilai'];
            $asetList[] = $r;
        }
    }
} catch (Throwable $ignored) {}

$nextRegister = bosp_aset_next_register($koneksi, $school_id);

/* Hash anti-dobel untuk SPJ -> Stok & SPJ -> Aset */
$pulledStokHashes = [];
$pulledAsetHashes = [];
try {
    $qh1 = @mysqli_query($koneksi, "SELECT id_trx, trx_item_hash FROM bosp_stok_mutasi WHERE $schWhere AND id_trx IS NOT NULL AND trx_item_hash IS NOT NULL");
    if ($qh1) {
        while ($r = mysqli_fetch_assoc($qh1)) {
            $pulledStokHashes[(int)$r['id_trx'] . '|' . (string)$r['trx_item_hash']] = true;
        }
    }
    $qh2 = @mysqli_query($koneksi, "SELECT id_trx, trx_item_hash FROM bosp_aset_inventaris WHERE $schWhere AND id_trx IS NOT NULL AND trx_item_hash IS NOT NULL");
    if ($qh2) {
        while ($r = mysqli_fetch_assoc($qh2)) {
            $pulledAsetHashes[(int)$r['id_trx'] . '|' . (string)$r['trx_item_hash']] = true;
        }
    }
} catch (Throwable $ignored) {}

/* Daftar SPJ Belanja TA aktif untuk modal "Ambil dari Belanja SPJ" */
$spjBelanjaAll = [];
try {
    $sCondSpj = bosp_sumber_sql_clause($koneksi, 'tahap', $sumber);
    $sSqlSpj = $sCondSpj !== '' ? (" AND " . $sCondSpj) : '';
    $qspj = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE $schWhere AND tahun = " . (int)$tahun . " AND jenis = 'belanja' $sSqlSpj ORDER BY tanggal DESC, id_trx DESC");
    if ($qspj) {
        while ($r = mysqli_fetch_assoc($qspj)) {
            $spjBelanjaAll[] = $r;
        }
    }
} catch (Throwable $ignored) {}

/* Daftar Toko dari bosp_rekanan */
$tokoList = array_values(array_filter($rekananList, static function ($rk) {
    return ($rk['kategori'] ?? '') === 'toko';
}));
if (!$tokoList) {
    $tokoList = $rekananList;
}

$printBaseUrl = '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?tahun=' . (int)$tahun . '&bulan=' . (int)$bulan . ($sumber !== 'Semua' ? '&sumber=' . urlencode($sumber) : '');
$katList = bosp_stok_kategori_list();
?>

<!-- Info Nilai & Switch Cepat BHP / Aset -->
<div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;font-size:12.5px;color:var(--play-muted,#475569)">
  <div>
    <strong><?= $sub === 'bhp' ? ('📦 Stok BHP (' . count($barangList) . ' jenis)') : ('🏛️ Inventaris Aset / KIB (' . count($asetList) . ' aset)'); ?></strong> ·
    <?= $sub === 'bhp'
        ? ('Total Nilai Stok: <strong style="color:#059669">' . bosp_h(bosp_rupiah($totalNilaiStok)) . '</strong>')
        : ('Total Nilai Aset: <strong style="color:#2563eb">' . bosp_h(bosp_rupiah($totalNilaiAset)) . '</strong>'); ?>
  </div>
  <a class="bp-btn muted sm" href="?tab=stok&amp;sub=<?= $sub === 'bhp' ? 'aset' : 'bhp'; ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">
    <?= $sub === 'bhp' ? '🏛️ Pindah ke Aset KIB (' . count($asetList) . ')' : '📦 Pindah ke Stok BHP (' . count($barangList) . ')'; ?>
  </a>
</div>

<?php if ($sub === 'bhp'): ?>
<!-- ==================== SUB-TAB A: BARANG HABIS PAKAI (BHP) ==================== -->
<section class="bp-card" style="padding:14px 18px">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
      <button type="button" class="bp-btn" id="btnOpenPullSpjStok" style="background:linear-gradient(135deg,#0284c7,#2563eb)">
        📥 Ambil dari Belanja SPJ
        <?php if (!empty($statusStok['unpulled'])): ?>
          <span class="bp-pill" style="background:#fef3c7;color:#92400e;margin-left:2px"><?= (int)$statusStok['unpulled']; ?> baru</span>
        <?php endif; ?>
      </button>
      <button type="button" class="bp-btn save" id="btnToggleMasukManual">➕ Tambah Barang / Masuk Manual</button>
      <a class="bp-btn muted" href="#secStockOpname">📋 Stock Opname</a>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:7px;align-items:center">
      <a class="bp-btn print sm" href="<?= bosp_h($printBaseUrl); ?>&amp;doc=kartu_stok&amp;kertas=F4">🖨️ Kartu Persediaan</a>
      <a class="bp-btn print sm" href="<?= bosp_h($printBaseUrl); ?>&amp;doc=buku_pemakaian&amp;kertas=F4">🖨️ Buku Pemakaian (TTD)</a>
      <a class="bp-btn print sm" href="<?= bosp_h($printBaseUrl); ?>&amp;doc=ba_opname&amp;kertas=F4">🖨️ BA Stock Opname</a>
      <button type="button" class="bp-btn sm" id="btnExportBhpXlsx" style="background:linear-gradient(135deg,#15803d,#16a34a)">📊 Ekspor Excel (.xlsx)</button>
    </div>
  </div>
</section>

<div class="bp-grid2">
  <!-- KIRI: FORM PEMAKAIAN BARANG (KELUAR) -->
  <section class="bp-card">
    <h2>📤 Catat Pemakaian / Pengambilan Barang</h2>
    <p style="font-size:12.5px;color:var(--play-muted,#475569);margin:-4px 0 12px">
      Catat setiap guru atau staf mengambil ATK/bahan. Saldo otomatis berkurang dan siap dicetak di <strong>Buku Pemakaian (kolom paraf)</strong>.
    </p>
    <?php if (!$barangList): ?>
      <div style="padding:18px;border-radius:14px;border:1.5px dashed var(--play-row-border,#cbd5e1);text-align:center">
        <div style="font-size:14px;font-weight:700;margin-bottom:6px">Belum ada barang di daftar stok</div>
        <div style="font-size:12.5px;color:var(--play-muted,#64748b);margin-bottom:12px">Tarik rincian barang dari belanja SPJ BOSP atau tambah barang secara manual terlebih dahulu.</div>
        <button type="button" class="bp-btn sm" onclick="document.getElementById('btnOpenPullSpjStok')?.click()">📥 Ambil dari Belanja SPJ</button>
      </div>
    <?php else: ?>
      <form method="post" id="formStokKeluar">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="pendukung_stok_save_keluar">
        <input type="hidden" name="active_tab" value="stok">
        <input type="hidden" name="sub_tab" value="bhp">

        <div class="bp-row2">
          <div class="bp-field">
            <label>Tanggal Pengambilan</label>
            <div style="display:flex;gap:6px">
              <input class="bp-fc" type="date" name="tanggal" id="inpKeluarTgl" value="<?= bosp_h($defaultTglPeriode); ?>" required>
              <button type="button" class="bp-btn muted sm" onclick="document.getElementById('inpKeluarTgl').value='<?= bosp_h($defaultTglPeriode); ?>'">📅 <?= bosp_h($tglCepatLbl); ?></button>
            </div>
          </div>
          <div class="bp-field">
            <label>Nama Pengambil (Guru / Staf)</label>
            <input class="bp-fc" name="pihak_nama" list="dlGuruBhp" required placeholder="Pilih dari daftar guru atau ketik nama">
            <datalist id="dlGuruBhp">
              <?php foreach ($guruList as $gr): ?>
                <option value="<?= bosp_h($gr['nama']); ?>"><?= bosp_h(($gr['jabatan'] ?? '') ?: 'Guru/PTK'); ?></option>
              <?php endforeach; ?>
            </datalist>
          </div>
        </div>

        <div class="bp-row2">
          <div class="bp-field">
            <label>Barang yang Diambil *</label>
            <select class="bp-fc" name="id_barang" id="selKeluarBarang" required>
              <option value="">— Pilih Barang —</option>
              <?php foreach ($barangList as $b):
                  $sisaB = (float)$b['stok_saat_ini'];
              ?>
                <option value="<?= (int)$b['id_barang']; ?>" data-sisa="<?= bosp_h((string)$sisaB); ?>" data-satuan="<?= bosp_h($b['satuan']); ?>" <?= $sisaB <= 0 ? 'disabled' : ''; ?>>
                  <?= bosp_h($b['nama_barang']); ?> (Sisa: <?= bosp_h(bosp_pendukung_fmt_qty($sisaB)); ?> <?= bosp_h($b['satuan']); ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="bp-field">
            <label>Jumlah Keluar <span id="lblSisaHint" style="font-weight:600;color:#2563eb;text-transform:none"></span></label>
            <input class="bp-fc" type="number" step="0.01" min="0.01" name="qty" id="inpKeluarQty" required placeholder="Mis: 2">
          </div>
        </div>
        <div id="warnKeluarMelebihi" class="bp-alert error" style="display:none;padding:8px 12px;font-size:12.5px"></div>

        <div class="bp-row2">
          <div class="bp-field">
            <label>Untuk Keperluan</label>
            <input class="bp-fc" name="keperluan" placeholder="Mis: Administrasi ujian / kebutuhan kelas 1A">
          </div>
          <div class="bp-field">
            <label>Sumber Dana</label>
            <select class="bp-fc" name="sumber_dana">
              <?php foreach (['BOSP Reguler', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA'] as $sd): ?>
                <option value="<?= bosp_h($sd); ?>" <?= $srcDefault === $sd ? 'selected' : ''; ?>><?= bosp_h($sd); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <button type="submit" class="bp-btn" id="btnSimpanKeluar">💾 Catat Pemakaian Barang</button>
      </form>
    <?php endif; ?>
  </section>

  <!-- KANAN: BARANG MASUK MANUAL / MASTER BARU -->
  <section class="bp-card" id="secMasukManual">
    <h2>➕ Barang Masuk Manual / Master Barang Baru</h2>
    <p style="font-size:12.5px;color:var(--play-muted,#475569);margin:-4px 0 12px">
      Gunakan ini untuk mencatat barang di luar SPJ SIPLah (mis. beli tunai di toko sekitar atau saldo awal gudang).
    </p>
    <form method="post" id="formMasukManual">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="pendukung_stok_save_masuk">
      <input type="hidden" name="active_tab" value="stok">
      <input type="hidden" name="sub_tab" value="bhp">

      <div class="bp-row2">
        <div class="bp-field">
          <label>Tanggal Masuk</label>
          <div style="display:flex;gap:6px">
            <input class="bp-fc" type="date" name="tanggal" id="inpMasukTgl" value="<?= bosp_h($defaultTglPeriode); ?>" required>
            <button type="button" class="bp-btn muted sm" onclick="document.getElementById('inpMasukTgl').value='<?= bosp_h($defaultTglPeriode); ?>'">📅 <?= bosp_h($tglCepatLbl); ?></button>
          </div>
        </div>
        <div class="bp-field">
          <label>Pilih Barang / Buat Baru</label>
          <select class="bp-fc" name="id_barang" id="selMasukBarang">
            <option value="0">+ Buat Jenis Barang Baru...</option>
            <?php foreach ($barangList as $b): ?>
              <option value="<?= (int)$b['id_barang']; ?>" data-harga="<?= (int)$b['harga_terakhir']; ?>">
                <?= bosp_h($b['nama_barang']); ?> (<?= bosp_h($b['satuan']); ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div id="boxBarangBaru" class="bp-row3" style="padding:10px;border-radius:12px;background:rgba(16,185,129,.06);border:1px solid rgba(16,185,129,.22);margin-bottom:10px">
        <div class="bp-field" style="margin-bottom:0">
          <label>Nama Barang Baru *</label>
          <input class="bp-fc" name="nama_barang_baru" id="inpNmBrgBaru" placeholder="Mis: Kertas HVS F4 70gr">
        </div>
        <div class="bp-field" style="margin-bottom:0">
          <label>Kategori</label>
          <select class="bp-fc" name="kategori_baru">
            <?php foreach ($katList as $kt): ?>
              <option value="<?= bosp_h($kt); ?>"><?= bosp_h($kt); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="bp-field" style="margin-bottom:0">
          <label>Satuan</label>
          <input class="bp-fc" name="satuan_baru" value="pcs" placeholder="pcs / rim / botol">
        </div>
      </div>

      <div class="bp-row3">
        <div class="bp-field">
          <label>Jumlah Masuk *</label>
          <input class="bp-fc" type="number" step="0.01" min="0.01" name="qty" required placeholder="Mis: 5">
        </div>
        <div class="bp-field">
          <label>Harga Satuan (Rp)</label>
          <input class="bp-fc" type="number" min="0" name="harga_satuan" id="inpMasukHarga" placeholder="Mis: 55000">
        </div>
        <div class="bp-field">
          <label>Toko / Sumber</label>
          <input class="bp-fc" name="pihak_nama" list="dlTokoStok" placeholder="Mis: Toko Kresna Bhakti">
          <datalist id="dlTokoStok">
            <?php foreach ($tokoList as $tk): ?>
              <option value="<?= bosp_h($tk['nama_penerima']); ?>">
            <?php endforeach; ?>
          </datalist>
        </div>
      </div>

      <div class="bp-row2">
        <div class="bp-field">
          <label>Catatan / No. Nota</label>
          <input class="bp-fc" name="keperluan" placeholder="Mis: Pembelian tunai nota no. 012">
        </div>
        <div class="bp-field">
          <label>Sumber Dana</label>
          <select class="bp-fc" name="sumber_dana">
            <?php foreach (['BOSP Reguler', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA'] as $sd): ?>
              <option value="<?= bosp_h($sd); ?>" <?= $srcDefault === $sd ? 'selected' : ''; ?>><?= bosp_h($sd); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <button type="submit" class="bp-btn save">💾 Simpan Barang Masuk</button>
    </form>
  </section>
</div>

<!-- MASTER & RINGKASAN STOK BHP -->
<section class="bp-card">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:10px">
    <h2 style="margin:0">📦 Daftar Persediaan &amp; Sisa Stok Barang (<?= count($barangList); ?>)</h2>
    <input class="bp-fc" type="search" id="inpSearchStok" placeholder="🔍 Cari nama barang atau kategori..." style="width:260px">
  </div>
  <?php if (!$barangList): ?>
    <div style="padding:26px;text-align:center;color:var(--play-muted,#64748b)">
      Belum ada data persediaan barang. Klik <strong>📥 Ambil dari Belanja SPJ</strong> di atas untuk langsung mengisi dari BOSP.
    </div>
  <?php else: ?>
    <div class="bp-tbl-wrap">
      <table class="bp-tbl" id="tblMasterStok">
        <thead>
          <tr>
            <th style="width:38px">No</th>
            <th>Nama Barang &amp; Kode</th>
            <th>Kategori</th>
            <th>Sisa Stok</th>
            <th class="bp-num">Harga Terakhir</th>
            <th class="bp-num">Nilai Persediaan</th>
            <th style="width:185px">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($barangList as $idx => $b):
              $sisaB = (float)$b['stok_saat_ini'];
              $minB = (float)$b['stok_minimum'];
              $nilaiB = (int)round($sisaB * (int)$b['harga_terakhir']);
              $isMenipis = $minB > 0 && $sisaB <= $minB;
              $isHabis = $sisaB <= 0.0001;
          ?>
            <tr class="row-stok-item" data-q="<?= bosp_h(mb_strtolower($b['nama_barang'] . ' ' . $b['kategori'] . ' ' . $b['kode_barang'])); ?>">
              <td><?= $idx + 1; ?></td>
              <td>
                <strong><?= bosp_h($b['nama_barang']); ?></strong>
                <?php if ($b['kode_barang'] !== ''): ?><div><small>Kode: <?= bosp_h($b['kode_barang']); ?></small></div><?php endif; ?>
              </td>
              <td><span class="bp-pill info"><?= bosp_h($b['kategori']); ?></span></td>
              <td>
                <strong><?= bosp_h(bosp_pendukung_fmt_qty($sisaB)); ?> <?= bosp_h($b['satuan']); ?></strong>
                <?php if ($isHabis): ?>
                  <span class="bp-pill" style="background:rgba(239,68,68,.16);color:#b91c1c">Habis</span>
                <?php elseif ($isMenipis): ?>
                  <span class="bp-pill warn">Stok Menipis</span>
                <?php endif; ?>
              </td>
              <td class="bp-num"><?= bosp_h(bosp_rupiah($b['harga_terakhir'])); ?></td>
              <td class="bp-num"><strong><?= bosp_h(bosp_rupiah($nilaiB)); ?></strong></td>
              <td>
                <div style="display:flex;gap:5px;flex-wrap:wrap">
                  <a class="bp-btn print sm" href="<?= bosp_h($printBaseUrl); ?>&amp;doc=kartu_stok&amp;id_barang=<?= (int)$b['id_barang']; ?>&amp;kertas=F4" title="Cetak Kartu Persediaan Barang Ini">🖨️ Kartu</a>
                  <button type="button" class="bp-btn muted sm btnEditBrg"
                    data-id="<?= (int)$b['id_barang']; ?>"
                    data-kode="<?= bosp_h($b['kode_barang']); ?>"
                    data-nama="<?= bosp_h($b['nama_barang']); ?>"
                    data-kat="<?= bosp_h($b['kategori']); ?>"
                    data-sat="<?= bosp_h($b['satuan']); ?>"
                    data-hrg="<?= (int)$b['harga_terakhir']; ?>"
                    data-min="<?= bosp_h((string)$b['stok_minimum']); ?>"
                    data-cat="<?= bosp_h($b['catatan']); ?>">✏️</button>
                  <form method="post" style="display:inline" onsubmit="return confirm('Hapus barang ini beserta seluruh riwayat masuk/keluarnya?');">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="pendukung_stok_delete_barang">
                    <input type="hidden" name="active_tab" value="stok">
                    <input type="hidden" name="sub_tab" value="bhp">
                    <input type="hidden" name="id_barang" value="<?= (int)$b['id_barang']; ?>">
                    <button type="submit" class="bp-btn danger" title="Hapus barang">🗑️</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- RIWAYAT MUTASI MASUK & KELUAR -->
<section class="bp-card">
  <h2>📑 Riwayat Barang Masuk &amp; Pemakaian (TA <?= $tahun; ?><?= $bulan > 0 ? (' · ' . bosp_h(bosp_bulan_nama($bulan))) : ''; ?>)</h2>
  <?php if (!$mutasiList): ?>
    <div style="padding:18px;text-align:center;color:var(--play-muted,#64748b)">Belum ada transaksi keluar/masuk barang pada periode ini.</div>
  <?php else: ?>
    <div class="bp-tbl-wrap" style="max-height:380px;overflow-y:auto">
      <table class="bp-tbl">
        <thead>
          <tr>
            <th>Tanggal</th>
            <th>Jenis</th>
            <th>Nama Barang</th>
            <th class="bp-num">Qty</th>
            <th class="bp-num">Saldo Sesudah</th>
            <th>Pengambil / Toko</th>
            <th>Keperluan / Sumber SPJ</th>
            <th style="width:60px">Hapus</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($mutasiList as $m):
              $jns = (string)$m['jenis'];
              $badgeCls = ($jns === 'masuk' || $jns === 'opname_tambah') ? 'ok' : 'warn';
              $badgeTxt = $jns === 'masuk' ? 'Masuk' : ($jns === 'keluar' ? 'Keluar' : ($jns === 'opname_tambah' ? 'Opname +' : 'Opname -'));
              $mSrcNorm = bosp_normalize_sumber_dana((string)($m['sumber_dana'] ?? 'BOSP Reguler'));
              $mSrcCls = $mSrcNorm === 'BOSP Kinerja' ? 'src-kin' : ($mSrcNorm === 'BOSP Reguler' ? 'src-reg' : 'src-oth');
          ?>
            <tr>
              <td style="white-space:nowrap"><?= bosp_h(date('d/m/Y', strtotime((string)$m['tanggal']))); ?></td>
              <td>
                <span class="bp-pill <?= $badgeCls; ?>"><?= $badgeTxt; ?></span>
                <div style="margin-top:2px"><span class="bp-pill <?= $mSrcCls; ?>" style="font-size:9.5px"><?= bosp_h(bosp_sumber_short_label($mSrcNorm)); ?></span></div>
              </td>
              <td><strong><?= bosp_h($m['nama_barang']); ?></strong></td>
              <td class="bp-num"><strong><?= ($jns === 'keluar' || $jns === 'opname_kurang' ? '−' : '+') . bosp_h(bosp_pendukung_fmt_qty($m['qty'])); ?></strong> <?= bosp_h($m['satuan']); ?></td>
              <td class="bp-num"><?= bosp_h(bosp_pendukung_fmt_qty($m['saldo_sesudah'])); ?> <?= bosp_h($m['satuan']); ?></td>
              <td><?= bosp_h($m['pihak_nama'] ?: '-'); ?></td>
              <td><?= bosp_h($m['keperluan'] ?: '-'); ?></td>
              <td>
                <form method="post" onsubmit="return confirm('Hapus catatan mutasi ini saja? Saldo stok barang akan otomatis dihitung ulang.');">
                  <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                  <input type="hidden" name="aksi" value="pendukung_stok_delete_mutasi">
                  <input type="hidden" name="active_tab" value="stok">
                  <input type="hidden" name="sub_tab" value="bhp">
                  <input type="hidden" name="id_mutasi" value="<?= (int)$m['id_mutasi']; ?>">
                  <button type="submit" class="bp-btn danger" title="Hapus catatan ini">🗑️</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- STOCK OPNAME PERIODIK -->
<section class="bp-card" id="secStockOpname">
  <h2>📋 Stock Opname Periodik (Cocokkan Buku vs Fisik Gudang)</h2>
  <?php if (!$barangList): ?>
    <div style="padding:14px;color:var(--play-muted,#64748b)">Tambahkan minimal 1 barang terlebih dahulu untuk melakukan Stock Opname.</div>
  <?php else: ?>
    <form method="post" id="formStockOpname">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="pendukung_stok_save_opname">
      <input type="hidden" name="active_tab" value="stok">
      <input type="hidden" name="sub_tab" value="bhp">

      <div class="bp-row3">
        <div class="bp-field">
          <label>Tanggal Stock Opname</label>
          <input class="bp-fc" type="date" name="tanggal" value="<?= bosp_h($defaultTglPeriode); ?>" required>
        </div>
        <div class="bp-field">
          <label>Nomor Berita Acara</label>
          <input class="bp-fc" name="nomor_ba" value="<?= bosp_h(sprintf('BA-SO/%02d/%d', $bulan > 0 ? $bulan : (int)date('n'), $tahun)); ?>" placeholder="Mis: BA-SO/11/2026">
        </div>
        <div class="bp-field">
          <label>Petugas Pemeriksa / Pengurus Barang</label>
          <input class="bp-fc" name="petugas_nama" list="dlGuruBhp" value="<?= bosp_h($cfg['bendahara_nama'] ?: ''); ?>" placeholder="Nama petugas opname">
        </div>
      </div>

      <div class="bp-tbl-wrap" style="margin-bottom:10px;max-height:340px;overflow-y:auto">
        <table class="bp-tbl">
          <thead>
            <tr>
              <th>Nama Barang</th>
              <th class="bp-num" style="width:110px">Saldo Buku</th>
              <th style="width:130px">Hitung Fisik</th>
              <th class="bp-num" style="width:105px">Selisih</th>
              <th>Keterangan Kondisi / Selisih</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($barangList as $b):
                $sb = round((float)$b['stok_saat_ini'], 2);
            ?>
              <tr>
                <td>
                  <strong><?= bosp_h($b['nama_barang']); ?></strong> <small>(<?= bosp_h($b['satuan']); ?>)</small>
                  <input type="hidden" name="op_id_barang[]" value="<?= (int)$b['id_barang']; ?>">
                </td>
                <td class="bp-num op-buku" data-buku="<?= bosp_h((string)$sb); ?>"><?= bosp_h(bosp_pendukung_fmt_qty($sb)); ?></td>
                <td><input class="bp-fc op-fisik" type="number" step="0.01" min="0" name="op_fisik[]" value="<?= bosp_h((string)$sb); ?>" style="min-height:32px;padding:4px 8px"></td>
                <td class="bp-num op-selisih" style="font-weight:700">0 (Pas)</td>
                <td><input class="bp-fc" name="op_ket[]" placeholder="Mis: Kondisi baik / susut pemakaian" style="min-height:32px;padding:4px 8px"></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
        <label style="display:flex;align-items:center;gap:8px;font-size:13px;font-weight:600;cursor:pointer">
          <input type="checkbox" name="sesuaikan_saldo" value="1">
          Sekaligus sesuaikan Saldo Buku agar sama persis dengan Hitung Fisik di atas
        </label>
        <button type="submit" class="bp-btn save">💾 Simpan Berita Acara Opname</button>
      </div>
    </form>
  <?php endif; ?>

  <?php if ($opnameList): ?>
    <div style="margin-top:16px">
      <h3 style="font-size:14px;margin:0 0 8px">Riwayat Berita Acara Stock Opname</h3>
      <div class="bp-tbl-wrap">
        <table class="bp-tbl">
          <thead><tr><th>Tanggal</th><th>Nomor BA</th><th>Petugas</th><th>Jumlah Barang</th><th>Aksi</th></tr></thead>
          <tbody>
            <?php foreach ($opnameList as $op):
                $opIt = json_decode((string)$op['items_json'], true);
                $cntOp = is_array($opIt) ? count($opIt) : 0;
            ?>
              <tr>
                <td><?= bosp_h(bosp_tgl_indo((string)$op['tanggal'])); ?></td>
                <td><strong><?= bosp_h($op['nomor_ba']); ?></strong></td>
                <td><?= bosp_h($op['petugas_nama'] ?: '-'); ?></td>
                <td><?= $cntOp; ?> jenis barang</td>
                <td>
                  <div style="display:flex;gap:6px">
                    <a class="bp-btn print sm" href="<?= bosp_h($printBaseUrl); ?>&amp;doc=ba_opname&amp;id_opname=<?= (int)$op['id_opname']; ?>&amp;kertas=F4">🖨️ Cetak BA</a>
                    <form method="post" onsubmit="return confirm('Hapus catatan Berita Acara Stock Opname ini?');">
                      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                      <input type="hidden" name="aksi" value="pendukung_stok_delete_opname">
                      <input type="hidden" name="active_tab" value="stok">
                      <input type="hidden" name="sub_tab" value="bhp">
                      <input type="hidden" name="id_opname" value="<?= (int)$op['id_opname']; ?>">
                      <button type="submit" class="bp-btn danger">🗑️</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</section>

<!-- MODAL AMBIL DARI BELANJA SPJ -> STOK BHP -->
<div class="bp-modal-bg" id="modalPullSpjStok" role="dialog" aria-modal="true" aria-labelledby="ttlPullSpjStok">
  <div class="bp-modal" style="max-width:980px">
    <div class="bp-modal-hd">
      <div>
        <strong id="ttlPullSpjStok" style="font-size:15.5px">📥 Ambil Barang dari Belanja SPJ BOSP (TA <?= $tahun; ?>)</strong>
        <div style="font-size:12px;color:var(--play-muted,#64748b)">Setiap item yang sudah pernah ditarik ditandai hijau <strong>Sudah Masuk Stok</strong> agar tidak dobel.</div>
      </div>
      <button type="button" class="bp-btn muted sm" onclick="document.getElementById('modalPullSpjStok').classList.remove('open')">✕ Tutup</button>
    </div>
    <div class="bp-modal-bd">
      <?php if (!$spjBelanjaAll): ?>
        <div style="padding:24px;text-align:center">Belum ada transaksi belanja SPJ di TA <?= $tahun; ?>. Silakan input SPJ atau upload invoice terlebih dahulu.</div>
      <?php else: ?>
        <?php foreach ($spjBelanjaAll as $trx):
            $idTrx = (int)$trx['id_trx'];
            $itemsTrx = bosp_stok_items_from_trx($trx);
            $hasJson = count($itemsTrx) > 0;
            $hasAnyPulledStok = false;
            foreach ($pulledStokHashes as $hk => $_hv) {
                if (strpos((string)$hk, $idTrx . '|') === 0) {
                    $hasAnyPulledStok = true;
                    break;
                }
            }
        ?>
          <div class="bp-card pull-trx-card" style="padding:14px;margin-bottom:12px;border:1px solid var(--play-row-border,#cbd5e1)">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:8px;margin-bottom:10px">
              <div>
                <strong><?= bosp_h($trx['no_bukti']); ?></strong> · <?= bosp_h(bosp_tgl_indo((string)$trx['tanggal'])); ?> ·
                <span class="bp-pill info"><?= bosp_h($trx['tahap']); ?></span>
                <div style="font-size:12.5px;margin-top:3px"><?= bosp_h($trx['uraian']); ?></div>
                <small style="color:var(--play-muted,#64748b)">Penyedia/Toko: <?= bosp_h($trx['penerima_nama'] ?: '-'); ?> · Total <?= bosp_h(bosp_rupiah($trx['nominal_bruto'])); ?></small>
              </div>
              <form method="post" class="form-pull-trx" onsubmit="return window.bpSubmitPullStok(this);">
                <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                <input type="hidden" name="aksi" value="pendukung_stok_pull_spj">
                <input type="hidden" name="active_tab" value="stok">
                <input type="hidden" name="sub_tab" value="bhp">
                <input type="hidden" name="id_trx" value="<?= $idTrx; ?>">
                <input type="hidden" name="tanggal_masuk" value="<?= bosp_h((string)$trx['tanggal']); ?>">
                <input type="hidden" name="pull_items_json" value="[]">
                <button type="submit" class="bp-btn save sm">📥 Masukkan Item Tercentang ke Stok</button>
              </form>
            </div>

            <?php if ($hasJson): ?>
              <div class="bp-tbl-wrap">
                <table class="bp-tbl" style="font-size:12px">
                  <thead>
                    <tr>
                      <th style="width:32px">Pilih</th>
                      <th>Nama Barang</th>
                      <th style="width:75px">Qty</th>
                      <th style="width:75px">Satuan</th>
                      <th class="bp-num" style="width:105px">Harga</th>
                      <th style="width:135px">Kategori</th>
                      <th style="width:170px">Status / Cocokkan Barang</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($itemsTrx as $it):
                        $alreadyStok = isset($pulledStokHashes[$idTrx . '|' . $it['hash']]);
                        $alreadyAset = isset($pulledAsetHashes[$idTrx . '|' . $it['hash']]);
                    ?>
                      <tr class="pull-item-row">
                        <td style="text-align:center">
                          <input type="checkbox" class="pull-chk"
                            <?= $alreadyStok ? 'disabled' : ($it['is_modal'] ? '' : 'checked'); ?>
                            data-hash="<?= bosp_h($it['hash']); ?>">
                        </td>
                        <td><input class="bp-fc pull-nama" value="<?= bosp_h($it['nama']); ?>" style="min-height:30px;padding:3px 7px;font-size:12px" <?= $alreadyStok ? 'readonly' : ''; ?>></td>
                        <td><input class="bp-fc pull-qty" type="number" step="0.01" min="0.01" value="<?= bosp_h((string)$it['qty']); ?>" style="min-height:30px;padding:3px 6px;font-size:12px" <?= $alreadyStok ? 'readonly' : ''; ?>></td>
                        <td><input class="bp-fc pull-sat" value="<?= bosp_h($it['satuan']); ?>" style="min-height:30px;padding:3px 6px;font-size:12px" <?= $alreadyStok ? 'readonly' : ''; ?>></td>
                        <td class="bp-num">
                          <input type="hidden" class="pull-hrg" value="<?= (int)$it['harga']; ?>">
                          <?= bosp_h(bosp_rupiah($it['harga'])); ?>
                        </td>
                        <td>
                          <select class="bp-fc pull-kat" style="min-height:30px;padding:3px 6px;font-size:12px" <?= $alreadyStok ? 'disabled' : ''; ?>>
                            <?php foreach ($katList as $kt): ?>
                              <option value="<?= bosp_h($kt); ?>" <?= $it['guess_kat'] === $kt ? 'selected' : ''; ?>><?= bosp_h($kt); ?></option>
                            <?php endforeach; ?>
                          </select>
                        </td>
                        <td>
                          <?php if ($alreadyStok): ?>
                            <span class="bp-pill ok">✓ Sudah Masuk Stok</span>
                          <?php elseif ($alreadyAset): ?>
                            <span class="bp-pill info">✓ Masuk ke Aset/KIB</span>
                          <?php else: ?>
                            <select class="bp-fc pull-target" style="min-height:30px;padding:3px 6px;font-size:11.5px">
                              <option value="0">+ Otomatis / Buat Barang Baru</option>
                              <?php foreach ($barangList as $bx): ?>
                                <option value="<?= (int)$bx['id_barang']; ?>" <?= strcasecmp(trim((string)$bx['nama_barang']), trim($it['nama'])) === 0 ? 'selected' : ''; ?>>
                                  Gabung: <?= bosp_h($bx['nama_barang']); ?>
                                </option>
                              <?php endforeach; ?>
                            </select>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php else: ?>
              <?php $fallbackHash = bosp_stok_item_hash($idTrx, 900, (string)$trx['uraian'], 1.0, (int)$trx['nominal_bruto']); ?>
              <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:8px 10px;border-radius:10px;background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.3);font-size:12px;margin-bottom:6px">
                <span>
                  Transaksi ini belum memiliki rincian item (BKU impor). Pecah cepat menjadi item barang:
                  <?php if ($hasAnyPulledStok): ?><span class="bp-pill ok" style="margin-left:4px">✓ Sudah pernah ditarik ke Stok</span><?php endif; ?>
                </span>
                <button type="button" class="bp-btn muted sm" onclick="window.bpAddSplitRow(this)">+ Tambah Pecahan Item</button>
              </div>
              <div class="bp-tbl-wrap">
                <table class="bp-tbl manual-split-tbl" style="font-size:12px">
                  <thead><tr><th>Pilih</th><th>Nama Barang</th><th style="width:75px">Qty</th><th style="width:75px">Satuan</th><th style="width:110px">Harga</th><th>Kategori</th></tr></thead>
                  <tbody>
                    <tr class="pull-item-row">
                      <td style="text-align:center"><input type="checkbox" class="pull-chk" checked data-hash="<?= bosp_h($fallbackHash); ?>"></td>
                      <td><input class="bp-fc pull-nama" value="<?= bosp_h($trx['uraian']); ?>" style="min-height:30px;padding:3px 7px;font-size:12px"></td>
                      <td><input class="bp-fc pull-qty" type="number" step="0.01" value="1" style="min-height:30px;padding:3px 6px;font-size:12px"></td>
                      <td><input class="bp-fc pull-sat" value="paket" style="min-height:30px;padding:3px 6px;font-size:12px"></td>
                      <td><input class="bp-fc pull-hrg" type="number" value="<?= (int)$trx['nominal_bruto']; ?>" style="min-height:30px;padding:3px 6px;font-size:12px"></td>
                      <td>
                        <select class="bp-fc pull-kat" style="min-height:30px;padding:3px 6px;font-size:12px">
                          <?php foreach ($katList as $kt): ?><option value="<?= bosp_h($kt); ?>"><?= bosp_h($kt); ?></option><?php endforeach; ?>
                        </select>
                        <input type="hidden" class="pull-target" value="0">
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- MODAL EDIT MASTER BARANG -->
<div class="bp-modal-bg" id="modalEditBarang" role="dialog" aria-modal="true" aria-labelledby="ttlEditBrg">
  <div class="bp-modal" style="max-width:560px">
    <div class="bp-modal-hd">
      <strong id="ttlEditBrg">✏️ Edit Data Barang Persediaan</strong>
      <button type="button" class="bp-btn muted sm" onclick="document.getElementById('modalEditBarang').classList.remove('open')">✕ Tutup</button>
    </div>
    <div class="bp-modal-bd">
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="pendukung_stok_save_barang">
        <input type="hidden" name="active_tab" value="stok">
        <input type="hidden" name="sub_tab" value="bhp">
        <input type="hidden" name="id_barang" id="edBrgId" value="0">

        <div class="bp-row2">
          <div class="bp-field"><label>Kode Barang (Opsional)</label><input class="bp-fc" name="kode_barang" id="edBrgKode"></div>
          <div class="bp-field"><label>Kategori</label>
            <select class="bp-fc" name="kategori" id="edBrgKat">
              <?php foreach ($katList as $kt): ?><option value="<?= bosp_h($kt); ?>"><?= bosp_h($kt); ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="bp-field"><label>Nama Barang *</label><input class="bp-fc" name="nama_barang" id="edBrgNama" required></div>
        <div class="bp-row3">
          <div class="bp-field"><label>Satuan</label><input class="bp-fc" name="satuan" id="edBrgSat" required></div>
          <div class="bp-field"><label>Harga Terakhir (Rp)</label><input class="bp-fc" type="number" min="0" name="harga_terakhir" id="edBrgHrg"></div>
          <div class="bp-field"><label>Stok Minimum</label><input class="bp-fc" type="number" step="0.01" min="0" name="stok_minimum" id="edBrgMin"></div>
        </div>
        <div class="bp-field"><label>Catatan</label><input class="bp-fc" name="catatan" id="edBrgCat"></div>
        <button type="submit" class="bp-btn save">💾 Simpan Perubahan</button>
      </form>
    </div>
  </div>
</div>

<?php else: ?>
<!-- ==================== SUB-TAB B: INVENTARIS ASET / BELANJA MODAL (KIB) ==================== -->
<section class="bp-card" style="padding:14px 18px">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
      <button type="button" class="bp-btn" id="btnOpenPullSpjAset" style="background:linear-gradient(135deg,#0284c7,#2563eb)">📥 Ambil Aset dari Belanja SPJ</button>
      <a class="bp-btn save" href="#secFormAset">➕ <?= $editAset ? 'Edit Aset Terpilih' : 'Tambah Aset Manual'; ?></a>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:7px;align-items:center">
      <a class="bp-btn print sm" href="<?= bosp_h($printBaseUrl); ?>&amp;doc=kib_aset&amp;kertas=F4&amp;orient=landscape">🖨️ Cetak KIB / Inventaris (F4)</a>
      <button type="button" class="bp-btn sm" id="btnExportAsetXlsx" style="background:linear-gradient(135deg,#15803d,#16a34a)">📊 Ekspor Excel KIB (.xlsx)</button>
    </div>
  </div>
</section>

<div class="bp-grid2">
  <section class="bp-card" id="secFormAset">
    <h2><?= $editAset ? '✏️ Edit Data Aset / KIB' : '🏛️ Tambah Inventaris Aset / Belanja Modal'; ?></h2>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="pendukung_aset_save">
      <input type="hidden" name="active_tab" value="stok">
      <input type="hidden" name="sub_tab" value="aset">
      <input type="hidden" name="id_aset" value="<?= (int)($editAset['id_aset'] ?? 0); ?>">

      <div class="bp-row3">
        <div class="bp-field">
          <label>Kode Barang / Rekening</label>
          <input class="bp-fc" name="kode_barang" value="<?= bosp_h($editAset['kode_barang'] ?? ''); ?>" placeholder="Mis: 5.2.02.10.01.0002">
        </div>
        <div class="bp-field">
          <label>No. Register (Otomatis)</label>
          <input class="bp-fc" name="register" value="<?= bosp_h($editAset['register'] ?? $nextRegister); ?>" placeholder="0001">
        </div>
        <div class="bp-field">
          <label>Tahun Perolehan</label>
          <input class="bp-fc" type="number" name="tahun_perolehan" value="<?= (int)($editAset['tahun_perolehan'] ?? $tahun); ?>">
        </div>
      </div>

      <div class="bp-row2">
        <div class="bp-field">
          <label>Nama Barang / Aset *</label>
          <input class="bp-fc" name="nama_barang" value="<?= bosp_h($editAset['nama_barang'] ?? ''); ?>" required placeholder="Mis: Printer Epson L3210 / Laptop">
        </div>
        <div class="bp-field">
          <label>Merk / Tipe / Spesifikasi</label>
          <input class="bp-fc" name="merk_tipe" value="<?= bosp_h($editAset['merk_tipe'] ?? ''); ?>" placeholder="Mis: Epson EcoTank L3210 All-in-One">
        </div>
      </div>

      <div class="bp-row3">
        <div class="bp-field">
          <label>Tanggal Perolehan</label>
          <input class="bp-fc" type="date" name="tanggal_perolehan" id="inpAsetTgl" value="<?= bosp_h($editAset['tanggal_perolehan'] ?? $defaultTglPeriode); ?>" required>
        </div>
        <div class="bp-field">
          <label>Sumber Dana</label>
          <select class="bp-fc" name="sumber_dana">
            <?php $curSrcA = (string)($editAset['sumber_dana'] ?? $srcDefault);
            foreach (['BOSP Reguler', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA'] as $sd): ?>
              <option value="<?= bosp_h($sd); ?>" <?= $curSrcA === $sd ? 'selected' : ''; ?>><?= bosp_h($sd); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="bp-field">
          <label>Kondisi Aset</label>
          <?php $curKon = (string)($editAset['kondisi'] ?? 'Baik'); ?>
          <select class="bp-fc" name="kondisi">
            <option value="Baik" <?= $curKon === 'Baik' ? 'selected' : ''; ?>>Baik</option>
            <option value="Kurang Baik" <?= $curKon === 'Kurang Baik' ? 'selected' : ''; ?>>Kurang Baik</option>
            <option value="Rusak Berat" <?= $curKon === 'Rusak Berat' ? 'selected' : ''; ?>>Rusak Berat</option>
          </select>
        </div>
      </div>

      <div class="bp-row3">
        <div class="bp-field"><label>Jumlah</label><input class="bp-fc" type="number" min="1" name="jumlah" id="inpAsetJml" value="<?= (int)($editAset['jumlah'] ?? 1); ?>"></div>
        <div class="bp-field"><label>Satuan</label><input class="bp-fc" name="satuan" value="<?= bosp_h($editAset['satuan'] ?? 'unit'); ?>" placeholder="unit / buah"></div>
        <div class="bp-field"><label>Harga Satuan (Rp)</label><input class="bp-fc" type="number" min="0" name="harga_satuan" id="inpAsetHrg" value="<?= (int)($editAset['harga_satuan'] ?? 0); ?>"></div>
      </div>

      <div class="bp-row2">
        <div class="bp-field">
          <label>Lokasi Ruangan</label>
          <input class="bp-fc" name="lokasi_ruangan" value="<?= bosp_h($editAset['lokasi_ruangan'] ?? ''); ?>" placeholder="Mis: Ruang Kepala Sekolah / Kelas 1A">
        </div>
        <div class="bp-field">
          <label>Pilih Toko (dari List Akun Bank)</label>
          <select class="bp-fc" name="id_rekanan" id="selAsetToko">
            <option value="0">— Pilih Toko atau ketik di sebelah —</option>
            <?php foreach ($tokoList as $tk): ?>
              <option value="<?= (int)$tk['id_rekanan']; ?>" data-nama="<?= bosp_h($tk['nama_penerima']); ?>" <?= (int)($editAset['id_rekanan'] ?? 0) === (int)$tk['id_rekanan'] ? 'selected' : ''; ?>>
                <?= bosp_h($tk['nama_penerima']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="bp-row2">
        <div class="bp-field">
          <label>Nama Toko / Penyedia</label>
          <input class="bp-fc" name="toko_nama" id="inpAsetTokoNm" value="<?= bosp_h($editAset['toko_nama'] ?? ''); ?>" placeholder="Terisi otomatis dari pilihan Toko atau ketik bebas">
        </div>
        <div class="bp-field">
          <label>Catatan</label>
          <input class="bp-fc" name="catatan" value="<?= bosp_h($editAset['catatan'] ?? ''); ?>" placeholder="Mis: No. seri / garansi">
        </div>
      </div>

      <div class="bp-field">
        <label>📷 Foto Aset (Bisa langsung kamera HP, otomatis dikompres)</label>
        <label style="display:flex;align-items:center;justify-content:center;gap:10px;min-height:58px;padding:12px;border:2px dashed rgba(37,99,235,.4);border-radius:14px;background:rgba(37,99,235,.05);cursor:pointer;text-align:center;font-weight:700;text-transform:none;font-size:13px;color:#2563eb">
          <span>📷 Ambil / Pilih Foto Aset (JPG/PNG/WEBP)</span>
          <input type="file" name="foto_aset" accept="image/*" capture="environment" style="display:none" onchange="var s=this.parentElement.querySelector('span');if(this.files[0])s.textContent='✓ Dipilih: '+this.files[0].name;">
        </label>
        <?php if (!empty($editAset['foto_path'])): ?>
          <div style="margin-top:8px;display:flex;align-items:center;gap:10px">
            <img src="/absensi_sd/<?= bosp_h($editAset['foto_path']); ?>" alt="Foto Aset" style="width:72px;height:56px;object-fit:cover;border-radius:8px;border:1px solid #cbd5e1">
            <label style="display:flex;align-items:center;gap:5px;text-transform:none;font-weight:600;margin:0"><input type="checkbox" name="hapus_foto" value="1"> Hapus foto lama</label>
          </div>
        <?php endif; ?>
      </div>

      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="submit" class="bp-btn save">💾 <?= $editAset ? 'Simpan Perubahan Aset' : 'Simpan ke Daftar Aset'; ?></button>
        <?php if ($editAset): ?>
          <a class="bp-btn muted" href="?tab=stok&amp;sub=aset&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">Batal Edit</a>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <!-- KANAN: DAFTAR INVENTARIS ASET / KIB -->
  <section class="bp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;flex-wrap:wrap">
      <h2 style="margin:0">📚 Daftar Inventaris Aset / KIB (<?= count($asetList); ?>)</h2>
      <input class="bp-fc" type="search" id="inpSearchAset" placeholder="🔍 Cari aset / lokasi / toko..." style="width:220px">
    </div>
    <?php if (!$asetList): ?>
      <div style="padding:26px;text-align:center;color:var(--play-muted,#64748b)">
        Belum ada data inventaris aset/modal. Isi form di sebelah kiri atau tarik dari belanja modal SPJ.
      </div>
    <?php else: ?>
      <div class="bp-tbl-wrap" style="max-height:600px;overflow-y:auto">
        <table class="bp-tbl" id="tblMasterAset">
          <thead>
            <tr>
              <th>Reg &amp; Foto</th>
              <th>Barang, Merk &amp; Toko</th>
              <th>Lokasi &amp; Kondisi</th>
              <th class="bp-num">Total Nilai</th>
              <th style="width:95px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($asetList as $a):
                $konClr = $a['kondisi'] === 'Baik' ? 'ok' : ($a['kondisi'] === 'Kurang Baik' ? 'warn' : 'info');
            ?>
              <tr class="row-aset-item" data-q="<?= bosp_h(mb_strtolower($a['nama_barang'] . ' ' . $a['merk_tipe'] . ' ' . $a['lokasi_ruangan'] . ' ' . $a['toko_nama'] . ' ' . $a['register'])); ?>">
                <td>
                  <strong>#<?= bosp_h($a['register']); ?></strong>
                  <div><small><?= (int)$a['tahun_perolehan']; ?></small></div>
                  <?php if (!empty($a['foto_path'])): ?>
                    <a href="/absensi_sd/<?= bosp_h($a['foto_path']); ?>" data-title="Foto Aset: <?= bosp_h($a['nama_barang']); ?>" onclick="return window.bpOpenImgPreview ? window.bpOpenImgPreview(this.href, this.getAttribute('data-title')) : true;" title="Lihat foto ukuran penuh">
                      <img src="/absensi_sd/<?= bosp_h($a['foto_path']); ?>" alt="Foto" style="width:52px;height:40px;object-fit:cover;border-radius:6px;margin-top:4px;border:1px solid #cbd5e1">
                    </a>
                  <?php endif; ?>
                </td>
                <td>
                  <strong><?= bosp_h($a['nama_barang']); ?></strong>
                  <?php if ($a['merk_tipe'] !== ''): ?><div><small><?= bosp_h($a['merk_tipe']); ?></small></div><?php endif; ?>
                  <?php
                    $aSrcNorm = bosp_normalize_sumber_dana((string)($a['sumber_dana'] ?? 'BOSP Reguler'));
                    $aSrcCls = $aSrcNorm === 'BOSP Kinerja' ? 'src-kin' : ($aSrcNorm === 'BOSP Reguler' ? 'src-reg' : 'src-oth');
                  ?>
                  <div style="margin-top:2px;display:flex;gap:5px;flex-wrap:wrap;align-items:center">
                    <span class="bp-pill <?= $aSrcCls; ?>" style="font-size:9.5px"><?= bosp_h(bosp_sumber_short_label($aSrcNorm)); ?></span>
                    <small style="color:var(--play-muted,#64748b)"><?= bosp_h($a['toko_nama'] ?: '-'); ?></small>
                  </div>
                </td>
                <td>
                  <div><?= bosp_h($a['lokasi_ruangan'] ?: '-'); ?></div>
                  <span class="bp-pill <?= $konClr; ?>"><?= bosp_h($a['kondisi']); ?></span>
                </td>
                <td class="bp-num">
                  <strong><?= bosp_h(bosp_rupiah($a['total_nilai'])); ?></strong>
                  <div><small><?= (int)$a['jumlah']; ?> <?= bosp_h($a['satuan']); ?> × <?= bosp_h(bosp_rupiah($a['harga_satuan'])); ?></small></div>
                </td>
                <td>
                  <div style="display:flex;gap:4px">
                    <a class="bp-btn muted sm" href="?tab=stok&amp;sub=aset&amp;edit_aset=<?= (int)$a['id_aset']; ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>#secFormAset">✏️</a>
                    <form method="post" onsubmit="return confirm('Hapus aset ini dari Buku Inventaris KIB?');">
                      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                      <input type="hidden" name="aksi" value="pendukung_aset_delete">
                      <input type="hidden" name="active_tab" value="stok">
                      <input type="hidden" name="sub_tab" value="aset">
                      <input type="hidden" name="id_aset" value="<?= (int)$a['id_aset']; ?>">
                      <button type="submit" class="bp-btn danger">🗑️</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<!-- MODAL AMBIL ASET DARI BELANJA SPJ -->
<div class="bp-modal-bg" id="modalPullSpjAset" role="dialog" aria-modal="true" aria-labelledby="ttlPullSpjAset">
  <div class="bp-modal" style="max-width:940px">
    <div class="bp-modal-hd">
      <div>
        <strong id="ttlPullSpjAset">📥 Ambil Aset / Belanja Modal dari SPJ BOSP (TA <?= $tahun; ?>)</strong>
        <div style="font-size:12px;color:var(--play-muted,#64748b)">Centang barang modal (laptop, printer, mebel, buku perpustakaan, dll.) untuk dimasukkan ke KIB.</div>
      </div>
      <button type="button" class="bp-btn muted sm" onclick="document.getElementById('modalPullSpjAset').classList.remove('open')">✕ Tutup</button>
    </div>
    <div class="bp-modal-bd">
      <?php if (!$spjBelanjaAll): ?>
        <div style="padding:24px;text-align:center">Belum ada transaksi belanja SPJ pada TA <?= $tahun; ?>.</div>
      <?php else: ?>
        <?php foreach ($spjBelanjaAll as $trx):
            $idTrx = (int)$trx['id_trx'];
            $itemsTrx = bosp_stok_items_from_trx($trx);
            if (!$itemsTrx) {
                $itemsTrx[] = [
                    'idx' => 0, 'nama' => (string)$trx['uraian'], 'qty' => 1, 'satuan' => 'unit',
                    'harga' => (int)$trx['nominal_bruto'], 'is_modal' => bosp_stok_is_modal_item((string)$trx['uraian'], (string)$trx['kode_rekening']),
                    'hash' => bosp_stok_item_hash($idTrx, 950, (string)$trx['uraian'], 1.0, (int)$trx['nominal_bruto']),
                ];
            }
        ?>
          <div class="bp-card pull-aset-card" style="padding:12px;margin-bottom:10px;border:1px solid var(--play-row-border,#cbd5e1)">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px">
              <div>
                <strong><?= bosp_h($trx['no_bukti']); ?></strong> · <?= bosp_h(bosp_tgl_indo((string)$trx['tanggal'])); ?> ·
                <span><?= bosp_h($trx['penerima_nama'] ?: '-'); ?></span>
              </div>
              <form method="post" onsubmit="return window.bpSubmitPullAset(this);">
                <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                <input type="hidden" name="aksi" value="pendukung_aset_pull_spj">
                <input type="hidden" name="active_tab" value="stok">
                <input type="hidden" name="sub_tab" value="aset">
                <input type="hidden" name="id_trx" value="<?= $idTrx; ?>">
                <input type="hidden" name="pull_aset_json" value="[]">
                <button type="submit" class="bp-btn save sm">📥 Masukkan ke KIB</button>
              </form>
            </div>
            <div class="bp-tbl-wrap">
              <table class="bp-tbl" style="font-size:12px">
                <thead><tr><th style="width:32px">Pilih</th><th>Nama Aset</th><th style="width:65px">Jml</th><th>Merk / Tipe</th><th>Lokasi Ruangan</th><th class="bp-num">Harga</th></tr></thead>
                <tbody>
                  <?php foreach ($itemsTrx as $it):
                      $alreadyA = isset($pulledAsetHashes[$idTrx . '|' . $it['hash']]);
                      $alreadyS = isset($pulledStokHashes[$idTrx . '|' . $it['hash']]);
                  ?>
                    <tr class="pull-aset-row">
                      <td style="text-align:center">
                        <input type="checkbox" class="pa-chk" <?= $alreadyA ? 'disabled' : ($it['is_modal'] ? 'checked' : ''); ?> data-hash="<?= bosp_h($it['hash']); ?>">
                      </td>
                      <td>
                        <input class="bp-fc pa-nama" value="<?= bosp_h($it['nama']); ?>" style="min-height:28px;padding:2px 6px;font-size:12px">
                        <?php if ($alreadyA): ?><span class="bp-pill ok">✓ Sudah Masuk KIB</span><?php elseif ($alreadyS): ?><span class="bp-pill info">Masuk Stok BHP</span><?php endif; ?>
                      </td>
                      <td><input class="bp-fc pa-qty" type="number" min="1" value="<?= max(1, (int)round((float)$it['qty'])); ?>" style="min-height:28px;padding:2px 6px;font-size:12px"></td>
                      <td><input class="bp-fc pa-merk" placeholder="Merk/tipe..." style="min-height:28px;padding:2px 6px;font-size:12px"></td>
                      <td><input class="bp-fc pa-lok" placeholder="Mis: Ruang Kelas" style="min-height:28px;padding:2px 6px;font-size:12px"></td>
                      <td class="bp-num">
                        <input type="hidden" class="pa-sat" value="<?= bosp_h($it['satuan']); ?>">
                        <input type="hidden" class="pa-hrg" value="<?= (int)$it['harga']; ?>">
                        <?= bosp_h(bosp_rupiah($it['harga'])); ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
(function () {
    /* Modal Triggers */
    document.getElementById('btnOpenPullSpjStok')?.addEventListener('click', function () {
        document.getElementById('modalPullSpjStok')?.classList.add('open');
    });
    document.getElementById('btnOpenPullSpjAset')?.addEventListener('click', function () {
        document.getElementById('modalPullSpjAset')?.classList.add('open');
    });
    document.getElementById('btnToggleMasukManual')?.addEventListener('click', function () {
        document.getElementById('secMasukManual')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        document.getElementById('inpNmBrgBaru')?.focus();
    });

    /* Toggle kotak barang baru vs barang existing pada form masuk manual */
    var selMasuk = document.getElementById('selMasukBarang');
    var boxBaru = document.getElementById('boxBarangBaru');
    var inpHrgMasuk = document.getElementById('inpMasukHarga');
    if (selMasuk && boxBaru) {
        function syncMasukBox() {
            var isNew = selMasuk.value === '0';
            boxBaru.style.display = isNew ? 'grid' : 'none';
            if (!isNew && inpHrgMasuk) {
                var opt = selMasuk.options[selMasuk.selectedIndex];
                var h = parseInt(opt?.getAttribute('data-harga') || '0', 10);
                if (h > 0 && !inpHrgMasuk.value) inpHrgMasuk.value = h;
            }
        }
        selMasuk.addEventListener('change', syncMasukBox);
        syncMasukBox();
    }

    /* Validasi sisa stok pada Pemakaian Barang */
    var selKeluar = document.getElementById('selKeluarBarang');
    var inpQtyKel = document.getElementById('inpKeluarQty');
    var lblHint = document.getElementById('lblSisaHint');
    var warnEl = document.getElementById('warnKeluarMelebihi');
    var btnKel = document.getElementById('btnSimpanKeluar');
    function checkSisaStok() {
        if (!selKeluar || !inpQtyKel) return;
        var opt = selKeluar.options[selKeluar.selectedIndex];
        var sisa = parseFloat(opt?.getAttribute('data-sisa') || '0');
        var sat = opt?.getAttribute('data-satuan') || '';
        var qty = parseFloat(inpQtyKel.value || '0');
        if (lblHint) {
            lblHint.textContent = opt && opt.value ? ('(Maks. sisa: ' + sisa + ' ' + sat + ')') : '';
        }
        if (opt && opt.value && qty > sisa + 0.0001) {
            if (warnEl) {
                warnEl.style.display = 'block';
                warnEl.textContent = 'Jumlah keluar melebihi sisa stok (' + sisa + ' ' + sat + '). Kurangi jumlah atau tambah barang masuk dahulu.';
            }
            if (btnKel) btnKel.disabled = true;
        } else {
            if (warnEl) warnEl.style.display = 'none';
            if (btnKel) btnKel.disabled = false;
        }
    }
    selKeluar?.addEventListener('change', checkSisaStok);
    inpQtyKel?.addEventListener('input', checkSisaStok);

    /* Edit Master Barang Modal */
    document.querySelectorAll('.btnEditBrg').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('edBrgId').value = this.getAttribute('data-id') || '0';
            document.getElementById('edBrgKode').value = this.getAttribute('data-kode') || '';
            document.getElementById('edBrgNama').value = this.getAttribute('data-nama') || '';
            document.getElementById('edBrgKat').value = this.getAttribute('data-kat') || 'ATK';
            document.getElementById('edBrgSat').value = this.getAttribute('data-sat') || 'pcs';
            document.getElementById('edBrgHrg').value = this.getAttribute('data-hrg') || '0';
            document.getElementById('edBrgMin').value = this.getAttribute('data-min') || '0';
            document.getElementById('edBrgCat').value = this.getAttribute('data-cat') || '';
            document.getElementById('modalEditBarang')?.classList.add('open');
        });
    });

    /* Live Hitung Selisih Stock Opname */
    document.querySelectorAll('.op-fisik').forEach(function (inp) {
        inp.addEventListener('input', function () {
            var tr = this.closest('tr');
            if (!tr) return;
            var buku = parseFloat(tr.querySelector('.op-buku')?.getAttribute('data-buku') || '0');
            var fisik = parseFloat(this.value || '0') || 0;
            var diff = Math.round((fisik - buku) * 100) / 100;
            var cell = tr.querySelector('.op-selisih');
            if (!cell) return;
            if (Math.abs(diff) < 0.01) {
                cell.textContent = '0 (Pas)';
                cell.style.color = '#059669';
            } else if (diff > 0) {
                cell.textContent = '+' + diff + ' (Lebih)';
                cell.style.color = '#2563eb';
            } else {
                cell.textContent = diff + ' (Kurang)';
                cell.style.color = '#dc2626';
            }
        });
    });

    /* Auto-fill Nama Toko dari Select Toko Aset */
    document.getElementById('selAsetToko')?.addEventListener('change', function () {
        var opt = this.options[this.selectedIndex];
        var nm = opt?.getAttribute('data-nama') || '';
        var inp = document.getElementById('inpAsetTokoNm');
        if (nm && inp) inp.value = nm;
    });

    /* Live Pencarian Tabel */
    document.getElementById('inpSearchStok')?.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('.row-stok-item').forEach(function (tr) {
            var hay = tr.getAttribute('data-q') || '';
            tr.style.display = !q || hay.indexOf(q) !== -1 ? '' : 'none';
        });
    });
    document.getElementById('inpSearchAset')?.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('.row-aset-item').forEach(function (tr) {
            var hay = tr.getAttribute('data-q') || '';
            tr.style.display = !q || hay.indexOf(q) !== -1 ? '' : 'none';
        });
    });

    /* Submit Pull SPJ -> Stok */
    window.bpAddSplitRow = function (btn) {
        var card = btn.closest('.pull-trx-card');
        var tbody = card?.querySelector('table.manual-split-tbl tbody');
        var first = tbody?.querySelector('tr.pull-item-row');
        if (!tbody || !first) return;
        var clone = first.cloneNode(true);
        var idx = tbody.querySelectorAll('tr.pull-item-row').length + 1;
        var chk = clone.querySelector('.pull-chk');
        if (chk) {
            chk.checked = true;
            chk.disabled = false;
            chk.setAttribute('data-hash', '');
        }
        var nm = clone.querySelector('.pull-nama');
        var qt = clone.querySelector('.pull-qty');
        var hr = clone.querySelector('.pull-hrg');
        if (nm) nm.value = '';
        if (qt) qt.value = '1';
        if (hr) hr.value = '0';
        tbody.appendChild(clone);
    };

    window.bpSubmitPullStok = function (form) {
        var card = form.closest('.pull-trx-card');
        if (!card) return false;
        var arr = [];
        card.querySelectorAll('tr.pull-item-row').forEach(function (tr) {
            var chk = tr.querySelector('.pull-chk');
            if (!chk || !chk.checked || chk.disabled) return;
            arr.push({
                hash: chk.getAttribute('data-hash') || '',
                nama: tr.querySelector('.pull-nama')?.value || '',
                qty: tr.querySelector('.pull-qty')?.value || 1,
                satuan: tr.querySelector('.pull-sat')?.value || 'pcs',
                harga: parseInt(tr.querySelector('.pull-hrg')?.value || '0', 10) || 0,
                kategori: tr.querySelector('.pull-kat')?.value || 'ATK',
                target_id_barang: parseInt(tr.querySelector('.pull-target')?.value || '0', 10) || 0
            });
        });
        if (!arr.length) {
            alert('Centang minimal 1 barang yang belum masuk stok.');
            return false;
        }
        form.querySelector('input[name="pull_items_json"]').value = JSON.stringify(arr);
        return true;
    };

    /* Submit Pull SPJ -> Aset */
    window.bpSubmitPullAset = function (form) {
        var card = form.closest('.pull-aset-card');
        if (!card) return false;
        var arr = [];
        card.querySelectorAll('tr.pull-aset-row').forEach(function (tr) {
            var chk = tr.querySelector('.pa-chk');
            if (!chk || !chk.checked || chk.disabled) return;
            arr.push({
                hash: chk.getAttribute('data-hash') || '',
                nama: tr.querySelector('.pa-nama')?.value || '',
                qty: parseInt(tr.querySelector('.pa-qty')?.value || '1', 10) || 1,
                merk: tr.querySelector('.pa-merk')?.value || '',
                lokasi: tr.querySelector('.pa-lok')?.value || '',
                satuan: tr.querySelector('.pa-sat')?.value || 'unit',
                harga: parseInt(tr.querySelector('.pa-hrg')?.value || '0', 10) || 0
            });
        });
        if (!arr.length) {
            alert('Centang minimal 1 item aset untuk dimasukkan ke KIB.');
            return false;
        }
        form.querySelector('input[name="pull_aset_json"]').value = JSON.stringify(arr);
        return true;
    };

    /* Ekspor Excel (.xlsx) menggunakan SheetJS lokal */
    document.getElementById('btnExportBhpXlsx')?.addEventListener('click', function () {
        if (typeof XLSX === 'undefined') {
            alert('Library Excel belum termuat. Silakan muat ulang halaman.');
            return;
        }
        var stokData = <?= json_encode(array_values(array_map(static function ($b) {
            return [
                'Kode' => (string)$b['kode_barang'],
                'Nama Barang' => (string)$b['nama_barang'],
                'Kategori' => (string)$b['kategori'],
                'Satuan' => (string)$b['satuan'],
                'Stok Saat Ini' => (float)$b['stok_saat_ini'],
                'Harga Terakhir' => (int)$b['harga_terakhir'],
                'Nilai Stok (Rp)' => (int)round((float)$b['stok_saat_ini'] * (int)$b['harga_terakhir']),
            ];
        }, $barangList)), JSON_UNESCAPED_UNICODE); ?>;
        var mutasiData = <?= json_encode(array_values(array_map(static function ($m) {
            return [
                'Tanggal' => (string)$m['tanggal'],
                'Jenis' => (string)$m['jenis'],
                'Barang' => (string)$m['nama_barang'],
                'Qty' => (float)$m['qty'],
                'Satuan' => (string)$m['satuan'],
                'Saldo Sesudah' => (float)$m['saldo_sesudah'],
                'Pihak / Pengambil' => (string)$m['pihak_nama'],
                'Keperluan / Keterangan' => (string)$m['keperluan'],
            ];
        }, $mutasiList)), JSON_UNESCAPED_UNICODE); ?>;

        var wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, XLSX.utils.json_to_sheet(stokData.length ? stokData : [{'Info': 'Belum ada data stok'}]), 'Ringkasan Stok');
        XLSX.utils.book_append_sheet(wb, XLSX.utils.json_to_sheet(mutasiData.length ? mutasiData : [{'Info': 'Belum ada riwayat mutasi'}]), 'Riwayat Mutasi');
        XLSX.writeFile(wb, 'Stok-BHP-BOSP-TA<?= (int)$tahun; ?>.xlsx');
    });

    document.getElementById('btnExportAsetXlsx')?.addEventListener('click', function () {
        if (typeof XLSX === 'undefined') {
            alert('Library Excel belum termuat. Silakan muat ulang halaman.');
            return;
        }
        var asetData = <?= json_encode(array_values(array_map(static function ($a) {
            return [
                'No. Register' => (string)$a['register'],
                'Kode Barang' => (string)$a['kode_barang'],
                'Nama Barang' => (string)$a['nama_barang'],
                'Merk / Tipe' => (string)$a['merk_tipe'],
                'Tahun Perolehan' => (int)$a['tahun_perolehan'],
                'Tanggal' => (string)$a['tanggal_perolehan'],
                'Sumber Dana' => (string)$a['sumber_dana'],
                'Toko / Penyedia' => (string)$a['toko_nama'],
                'Jumlah' => (int)$a['jumlah'],
                'Satuan' => (string)$a['satuan'],
                'Harga Satuan (Rp)' => (int)$a['harga_satuan'],
                'Total Nilai (Rp)' => (int)$a['total_nilai'],
                'Lokasi Ruangan' => (string)$a['lokasi_ruangan'],
                'Kondisi' => (string)$a['kondisi'],
            ];
        }, $asetList)), JSON_UNESCAPED_UNICODE); ?>;
        var wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, XLSX.utils.json_to_sheet(asetData.length ? asetData : [{'Info': 'Belum ada data aset'}]), 'Inventaris Aset KIB');
        XLSX.writeFile(wb, 'Inventaris-Aset-KIB-TA<?= (int)$tahun; ?>.xlsx');
    });
})();
</script>
