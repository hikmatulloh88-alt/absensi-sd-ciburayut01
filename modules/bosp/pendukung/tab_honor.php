<?php
declare(strict_types=1);

/**
 * Tampilan Tab ?tab=honor — Master Pembina, Pembayaran Honor Bulanan & Cetak Nominatif / Daftar Hadir.
 */

bosp_pendukung_ensure_schema($koneksi);

$bulanHonor = $bulan > 0 ? $bulan : (int)date('n');
$defaultTglHonor = bosp_pendukung_default_tgl($tahun, $bulanHonor);
$tglCepatHonorLbl = 'Pakai Tgl ' . bosp_bulan_nama($bulanHonor);
$srcDefault = $sumber !== 'Semua' ? $sumber : 'BOSP Reguler';

$statusHonor = bosp_pendukung_status_summary($koneksi, $school_id, $tahun, $bulan, $sumber, 'honor');
bosp_pendukung_render_guide_strip('honor', $statusHonor, [
    'Tambahkan <strong>Master Pembina Ekskul</strong> sekali saja (bisa langsung pilih Guru/PTK, Ekskul &amp; Akun Bank yang sudah ada).',
    'Setiap bulan, klik <strong>Tarik dari Jurnal Ekskul</strong> untuk mengisi otomatis jumlah pertemuan &amp; tanggal hadir, lalu simpan.',
    'Cetak <strong>Tanda Terima Honor (TTD Zig-Zag)</strong> dan <strong>Daftar Hadir Pembina</strong> langsung di kertas F4/A4.',
]);

$ekskulList = bosp_pendukung_load_ekskul($koneksi, $school_id);
$honorTaxPresets = bosp_pendukung_tax_presets_honor();
$nextNoDaftar = bosp_honor_next_nomor($koneksi, $school_id, $tahun, $bulanHonor);

$pembinaList = [];
$pembinaAktif = [];
$editPembina = null;
$editPmbId = max(0, (int)($_GET['edit_pembina'] ?? 0));
try {
    $qp = @mysqli_query($koneksi, "SELECT * FROM bosp_honor_pembina WHERE $schWhere ORDER BY aktif DESC, nama_ekskul ASC, nama_pembina ASC");
    if ($qp) {
        while ($r = mysqli_fetch_assoc($qp)) {
            if ($editPmbId > 0 && (int)$r['id_pembina'] === $editPmbId) {
                $editPembina = $r;
            }
            $pembinaList[] = $r;
            if ((int)$r['aktif'] === 1) {
                $pembinaAktif[] = $r;
            }
        }
    }
} catch (Throwable $ignored) {}

/* Muat pembayaran honor TA aktif & peta cek duplikasi per bulan */
$honorList = [];
$paidMonthsByPembina = [];
$totalHonorKotor = 0;
$totalHonorPajak = 0;
$totalHonorBersih = 0;
try {
    $bCondH = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
    $sCondH = bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber);
    $sSqlH  = $sCondH !== '' ? (" AND " . $sCondH) : '';
    $qhAll = @mysqli_query($koneksi, "SELECT id_pembina, bulan FROM bosp_honor_bayar WHERE $schWhere AND tahun = " . (int)$tahun . $sSqlH);
    if ($qhAll) {
        while ($rh = mysqli_fetch_assoc($qhAll)) {
            $paidMonthsByPembina[(int)$rh['id_pembina'] . ':' . (int)$rh['bulan']] = true;
        }
    }

    $qh = @mysqli_query(
        $koneksi,
        "SELECT * FROM bosp_honor_bayar WHERE $schWhere AND tahun = " . (int)$tahun . " $bCondH $sSqlH ORDER BY bulan DESC, tanggal_bayar DESC, id_honor DESC"
    );
    if ($qh) {
        while ($r = mysqli_fetch_assoc($qh)) {
            $honorList[] = $r;
            $totalHonorKotor += (int)$r['jumlah_kotor'];
            $totalHonorPajak += (int)$r['potongan_pajak'];
            $totalHonorBersih += (int)$r['jumlah_bersih'];
        }
    }
} catch (Throwable $ignored) {}

/* Daftar transaksi belanja untuk relasi opsional SPJ/BKU */
$spjHonorOpts = [];
try {
    $sCondTxH = bosp_sumber_sql_clause($koneksi, 'tahap', $sumber);
    $sSqlTxH  = $sCondTxH !== '' ? (" AND " . $sCondTxH) : '';
    $qtx = @mysqli_query($koneksi, "SELECT id_trx, no_bukti, tanggal, uraian, nominal_bruto FROM bosp_transaksi WHERE $schWhere AND tahun = " . (int)$tahun . " AND jenis='belanja' $sSqlTxH ORDER BY tanggal DESC, id_trx DESC LIMIT 80");
    if ($qtx) {
        while ($r = mysqli_fetch_assoc($qtx)) {
            $spjHonorOpts[] = $r;
        }
    }
} catch (Throwable $ignored) {}

$rekananPtkOrJasa = $rekananList;
$printHonorBase = '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?tahun=' . (int)$tahun . '&bulan=' . (int)$bulanHonor . ($sumber !== 'Semua' ? '&sumber=' . urlencode($sumber) : '');
?>

<!-- RINGKASAN & TOMBOL CETAK HONOR -->
<section class="bp-card" style="padding:14px 18px">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
    <div style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;font-size:13px">
      <span><strong>Total Kotor:</strong> <?= bosp_h(bosp_rupiah($totalHonorKotor)); ?></span>
      <span><strong>Total Pajak:</strong> <span style="color:#d97706"><?= bosp_h(bosp_rupiah($totalHonorPajak)); ?></span></span>
      <span><strong>Total Bersih:</strong> <strong style="color:#059669"><?= bosp_h(bosp_rupiah($totalHonorBersih)); ?></strong></span>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
      <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;cursor:pointer">
        <input type="checkbox" id="chkShowTtdDigital"> Sertakan gambar TTD digital dari data Guru
      </label>
      <a class="bp-btn print sm" id="lnkCetakNominatifAll" data-base="<?= bosp_h($printHonorBase); ?>&amp;doc=honor_nominatif&amp;kertas=F4" href="<?= bosp_h($printHonorBase); ?>&amp;doc=honor_nominatif&amp;kertas=F4">🖨️ Tanda Terima (TTD Zig-Zag)</a>
      <a class="bp-btn print sm" href="<?= bosp_h($printHonorBase); ?>&amp;doc=honor_hadir&amp;kertas=F4">🖨️ Daftar Hadir Pembina</a>
    </div>
  </div>
</section>

<!-- PANEL 1: PEMBAYARAN HONOR BULANAN (CHECKLIST CEPAT) -->
<section class="bp-card">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:10px">
    <div>
      <h2 style="margin:0 0 3px">🎓 Input Pembayaran Honor Ekskul Bulanan</h2>
      <p style="font-size:12.5px;color:var(--play-muted,#475569);margin:0">
        Centang pembina yang dibayar, klik <strong>Tarik dari Jurnal Ekskul</strong> untuk mengisi otomatis jumlah pertemuan &amp; tanggal latihan, lalu simpan.
      </p>
    </div>
    <button type="button" class="bp-btn" id="btnTarikJurnalEkskul" style="background:linear-gradient(135deg,#0284c7,#2563eb)">📖 Tarik dari Jurnal Ekskul</button>
  </div>

  <?php if (!$pembinaAktif): ?>
    <div style="padding:22px;border-radius:14px;border:1.5px dashed var(--play-row-border,#cbd5e1);text-align:center">
      <div style="font-size:14.5px;font-weight:700;margin-bottom:6px">Belum ada pembina ekskul aktif</div>
      <div style="font-size:12.5px;color:var(--play-muted,#64748b);margin-bottom:12px">Tambahkan pembina ekskul di formulir <strong>Master Pembina Ekskul</strong> di bawah terlebih dahulu.</div>
      <a class="bp-btn save sm" href="#secFormPembina">➕ Tambah Pembina Ekskul</a>
    </div>
  <?php else: ?>
    <div id="jurnalFetchAlert" class="bp-alert success" style="display:none;margin-bottom:10px"></div>
    <form method="post" id="formHonorBatch">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="pendukung_honor_save_bayar_batch">
      <input type="hidden" name="active_tab" value="honor">

      <div class="bp-row3">
        <div class="bp-field">
          <label>Bulan &amp; Tahun Honor</label>
          <div style="display:flex;gap:6px">
            <select class="bp-fc" name="bulan_honor" id="selHonorBulan">
              <?php for ($m = 1; $m <= 12; $m++): ?>
                <option value="<?= $m; ?>" <?= $bulanHonor === $m ? 'selected' : ''; ?>><?= bosp_h(bosp_bulan_nama($m)); ?></option>
              <?php endfor; ?>
            </select>
            <input class="bp-fc" type="number" name="tahun_honor" id="inpHonorTahun" value="<?= (int)$tahun; ?>" style="width:92px">
          </div>
        </div>
        <div class="bp-field">
          <label>Tanggal Bayar</label>
          <div style="display:flex;gap:6px">
            <input class="bp-fc" type="date" name="tanggal_bayar" id="inpHonorTgl" value="<?= bosp_h($defaultTglHonor); ?>" required>
            <button type="button" class="bp-btn muted sm" onclick="document.getElementById('inpHonorTgl').value='<?= bosp_h($defaultTglHonor); ?>'">📅 <?= bosp_h($tglCepatHonorLbl); ?></button>
          </div>
        </div>
        <div class="bp-field">
          <label>Nomor Daftar Honor</label>
          <input class="bp-fc" name="no_daftar" value="<?= bosp_h($nextNoDaftar); ?>" placeholder="001/HNR-EKSKUL/XI/2026">
        </div>
      </div>

      <div class="bp-row3">
        <div class="bp-field">
          <label>Sumber Dana</label>
          <select class="bp-fc" name="sumber_dana">
            <?php foreach (['BOSP Reguler', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA'] as $sd): ?>
              <option value="<?= bosp_h($sd); ?>" <?= $srcDefault === $sd ? 'selected' : ''; ?>><?= bosp_h($sd); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="bp-field">
          <label>Relasi Belanja SPJ / BKU (Opsional)</label>
          <select class="bp-fc" name="id_trx">
            <option value="0">— Tidak ditautkan (Berdiri sendiri) —</option>
            <?php foreach ($spjHonorOpts as $tx): ?>
              <option value="<?= (int)$tx['id_trx']; ?>"><?= bosp_h($tx['no_bukti']); ?> · <?= bosp_h(mb_substr((string)$tx['uraian'], 0, 48)); ?> (<?= bosp_h(bosp_rupiah($tx['nominal_bruto'])); ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="bp-field">
          <label>Catatan Daftar Honor (Opsional)</label>
          <input class="bp-fc" name="catatan_batch" placeholder="Mis: Honor pembinaan semester ganjil">
        </div>
      </div>

      <div class="bp-tbl-wrap" style="margin-bottom:10px">
        <table class="bp-tbl" id="tblHonorBatch">
          <thead>
            <tr>
              <th style="width:38px"><input type="checkbox" id="chkHonorAll" checked title="Pilih semua"></th>
              <th>Pembina &amp; Ekskul</th>
              <th style="width:92px">Volume</th>
              <th style="width:120px">Tarif (Rp)</th>
              <th style="width:175px">Aturan Pajak (PPh 21)</th>
              <th class="bp-num" style="width:105px">Kotor</th>
              <th class="bp-num" style="width:95px">Potongan</th>
              <th class="bp-num" style="width:110px">Bersih</th>
              <th style="width:210px">Tanggal Pertemuan (Untuk Daftar Hadir)</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pembinaAktif as $pm):
                $pid = (int)$pm['id_pembina'];
                $eid = (int)($pm['id_ekskul'] ?? 0);
                $sudahAdaBulanIni = isset($paidMonthsByPembina[$pid . ':' . $bulanHonor]);
            ?>
              <tr class="honor-batch-row" data-pid="<?= $pid; ?>" data-eid="<?= $eid; ?>">
                <td style="text-align:center">
                  <input type="checkbox" class="hb-chk" name="bayar_check[]" value="<?= $pid; ?>" checked>
                </td>
                <td>
                  <strong><?= bosp_h($pm['nama_pembina']); ?></strong>
                  <div><small><?= bosp_h($pm['nama_ekskul']); ?> · <?= bosp_h($pm['satuan_tarif']); ?></small></div>
                  <div class="hb-dup-badge" style="<?= $sudahAdaBulanIni ? '' : 'display:none'; ?>margin-top:3px">
                    <span class="bp-pill warn">⚠️ Sudah ada pembayaran di bulan ini</span>
                  </div>
                </td>
                <td>
                  <input class="bp-fc hb-qty" type="number" step="0.5" min="0" name="bayar_qty[<?= $pid; ?>]" value="<?= $pm['satuan_tarif'] === 'Bulan' ? '1' : '4'; ?>" style="min-height:32px;padding:4px 6px">
                </td>
                <td>
                  <input class="bp-fc hb-tarif" type="number" min="0" name="bayar_tarif[<?= $pid; ?>]" value="<?= (int)$pm['tarif_default']; ?>" style="min-height:32px;padding:4px 6px">
                </td>
                <td>
                  <select class="bp-fc hb-preset" name="bayar_preset[<?= $pid; ?>]" style="min-height:32px;padding:3px 6px;font-size:12px">
                    <?php foreach ($honorTaxPresets as $pk => $pv): ?>
                      <option value="<?= bosp_h($pk); ?>" data-rate="<?= (float)($pv['pph_rate'] ?? 0); ?>" <?= ($pm['pph_preset'] ?? 'bebas') === $pk ? 'selected' : ''; ?>>
                        <?= bosp_h($pv['label']); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </td>
                <td class="bp-num hb-kotor">Rp 0</td>
                <td class="bp-num hb-pajak" style="color:#d97706">Rp 0</td>
                <td class="bp-num"><strong class="hb-bersih" style="color:#059669">Rp 0</strong></td>
                <td>
                  <input class="bp-fc hb-dates" name="bayar_dates[<?= $pid; ?>]" placeholder="Mis: 2026-11-06, 2026-11-13" style="min-height:32px;padding:4px 7px;font-size:11.5px">
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="bp-summary-box" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px">
        <div style="display:flex;flex-wrap:wrap;gap:16px">
          <span>Kotor Dipilih: <strong id="lblBatchKotor">Rp 0</strong></span>
          <span>Potongan Pajak: <strong id="lblBatchPajak" style="color:#d97706">Rp 0</strong></span>
          <span>Bersih Dibayar: <strong id="lblBatchBersih" style="color:#059669">Rp 0</strong></span>
        </div>
        <button type="submit" class="bp-btn save">💾 Simpan Pembayaran Honor</button>
      </div>
    </form>
  <?php endif; ?>
</section>

<!-- PANEL 2: RIWAYAT PEMBAYARAN HONOR -->
<section class="bp-card">
  <h2>🧾 Riwayat Pembayaran Honor Ekskul (TA <?= $tahun; ?><?= $bulan > 0 ? (' · ' . bosp_h(bosp_bulan_nama($bulan))) : ''; ?>)</h2>
  <?php if (!$honorList): ?>
    <div style="padding:20px;text-align:center;color:var(--play-muted,#64748b)">
      Belum ada catatan pembayaran honor pada periode ini. Centang pembina pada formulir di atas lalu klik Simpan.
    </div>
  <?php else: ?>
    <div class="bp-tbl-wrap">
      <table class="bp-tbl">
        <thead>
          <tr>
            <th>Periode &amp; No. Daftar</th>
            <th>Pembina &amp; Ekskul</th>
            <th>Volume × Tarif</th>
            <th class="bp-num">Jumlah Kotor</th>
            <th class="bp-num">Pajak</th>
            <th class="bp-num">Jumlah Bersih</th>
            <th style="width:140px">Cetak / Hapus</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($honorList as $h):
              $blnH = (int)$h['bulan'];
              $datesArr = json_decode((string)($h['hadir_dates_json'] ?? '[]'), true);
              $cntDt = is_array($datesArr) ? count($datesArr) : 0;
              $hSrcNorm = bosp_normalize_sumber_dana((string)($h['sumber_dana'] ?? 'BOSP Reguler'));
              $hSrcCls = $hSrcNorm === 'BOSP Kinerja' ? 'src-kin' : ($hSrcNorm === 'BOSP Reguler' ? 'src-reg' : 'src-oth');
              $rowPrintUrl = '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=honor_nominatif&kertas=F4&tahun=' . (int)$h['tahun'] . '&bulan=' . $blnH . '&no_daftar=' . urlencode((string)$h['no_daftar']) . '&sumber=' . urlencode($sumber !== 'Semua' ? $sumber : $hSrcNorm);
          ?>
            <tr>
              <td>
                <strong><?= bosp_h(bosp_bulan_nama($blnH)); ?> <?= (int)$h['tahun']; ?></strong>
                <div style="margin-top:2px"><span class="bp-pill <?= $hSrcCls; ?>" style="font-size:10px"><?= bosp_h(bosp_sumber_short_label($hSrcNorm)); ?></span></div>
                <div><small><?= bosp_h($h['no_daftar']); ?> · <?= bosp_h(date('d/m/Y', strtotime((string)$h['tanggal_bayar']))); ?></small></div>
              </td>
              <td>
                <strong><?= bosp_h($h['nama_pembina']); ?></strong>
                <div><small><?= bosp_h($h['nama_ekskul']); ?><?= $cntDt > 0 ? " · {$cntDt} tgl hadir" : ''; ?></small></div>
              </td>
              <td><?= bosp_h(bosp_pendukung_fmt_qty($h['jumlah_satuan'])); ?> × <?= bosp_h(bosp_rupiah($h['tarif_satuan'])); ?></td>
              <td class="bp-num"><?= bosp_h(bosp_rupiah($h['jumlah_kotor'])); ?></td>
              <td class="bp-num" style="color:#d97706"><?= bosp_h(bosp_rupiah($h['potongan_pajak'])); ?></td>
              <td class="bp-num"><strong style="color:#059669"><?= bosp_h(bosp_rupiah($h['jumlah_bersih'])); ?></strong></td>
              <td>
                <div style="display:flex;gap:5px;flex-wrap:wrap">
                  <a class="bp-btn print sm lnkCetakRow"
                     data-base="<?= bosp_h($rowPrintUrl); ?>"
                     href="<?= bosp_h($rowPrintUrl); ?>"
                     title="Cetak Daftar Nominatif TTD Zig-Zag nomor ini">🖨️ TTD</a>
                  <form method="post" onsubmit="return confirm('Hapus baris pembayaran honor ini saja?');">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="pendukung_honor_delete_bayar">
                    <input type="hidden" name="active_tab" value="honor">
                    <input type="hidden" name="id_honor" value="<?= (int)$h['id_honor']; ?>">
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

<!-- PANEL 3: MASTER PEMBINA EKSKUL -->
<div class="bp-grid2" id="secFormPembina">
  <section class="bp-card">
    <h2><?= $editPembina ? '✏️ Edit Pembina Ekskul' : '➕ Tambah Master Pembina Ekskul'; ?></h2>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="pendukung_honor_save_pembina">
      <input type="hidden" name="active_tab" value="honor">
      <input type="hidden" name="id_pembina" value="<?= (int)($editPembina['id_pembina'] ?? 0); ?>">

      <div class="bp-row2">
        <div class="bp-field">
          <label>Asal Pembina</label>
          <?php $asalCur = (string)($editPembina['asal_pembina'] ?? 'Guru/PTK'); ?>
          <select class="bp-fc" name="asal_pembina" id="selAsalPembina">
            <option value="Guru/PTK" <?= $asalCur === 'Guru/PTK' ? 'selected' : ''; ?>>Guru / PTK Sekolah</option>
            <option value="Luar Sekolah" <?= $asalCur === 'Luar Sekolah' ? 'selected' : ''; ?>>Pembina dari Luar Sekolah</option>
          </select>
        </div>
        <div class="bp-field" id="wrapPickGuruHonor">
          <label>Pilih dari Data Guru/PTK</label>
          <select class="bp-fc" name="id_guru" id="selPickGuruHonor">
            <option value="0">— Pilih Guru (atau ketik nama di bawah) —</option>
            <?php foreach ($guruList as $gr): ?>
              <option value="<?= (int)$gr['id_guru']; ?>" data-nama="<?= bosp_h($gr['nama']); ?>" <?= (int)($editPembina['id_guru'] ?? 0) === (int)$gr['id_guru'] ? 'selected' : ''; ?>>
                <?= bosp_h($gr['nama']); ?><?= !empty($gr['jabatan']) ? (' (' . bosp_h($gr['jabatan']) . ')') : ''; ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="bp-row2">
        <div class="bp-field">
          <label>Pilih dari Ekstrakurikuler SICIBU</label>
          <select class="bp-fc" name="id_ekskul" id="selPickEkskulHonor">
            <option value="0">— Pilih Ekskul (mis. Pramuka, Silat) —</option>
            <?php foreach ($ekskulList as $ek): ?>
              <option value="<?= (int)$ek['id_ekskul']; ?>" data-nama="<?= bosp_h($ek['nama_ekskul']); ?>" data-guru="<?= (int)($ek['id_guru_pembina'] ?? 0); ?>" <?= (int)($editPembina['id_ekskul'] ?? 0) === (int)$ek['id_ekskul'] ? 'selected' : ''; ?>>
                <?= bosp_h($ek['nama_ekskul']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="bp-field">
          <label>Nama Ekstrakurikuler *</label>
          <input class="bp-fc" name="nama_ekskul" id="inpHonorNmEkskul" value="<?= bosp_h($editPembina['nama_ekskul'] ?? ''); ?>" required placeholder="Mis: Pramuka / Pencak Silat / Drumband">
        </div>
      </div>

      <div class="bp-row2">
        <div class="bp-field">
          <label>Nama Lengkap Pembina *</label>
          <input class="bp-fc" name="nama_pembina" id="inpHonorNmPembina" value="<?= bosp_h($editPembina['nama_pembina'] ?? ''); ?>" required placeholder="Nama pembina (termasuk gelar jika ada)">
        </div>
        <div class="bp-field">
          <label>Ambil Rekening dari List Akun Bank</label>
          <select class="bp-fc" name="id_rekanan" id="selPickBankHonor">
            <option value="0">— Opsional / Isi manual di bawah —</option>
            <?php foreach ($rekananPtkOrJasa as $rk): ?>
              <option value="<?= (int)$rk['id_rekanan']; ?>"
                data-nama="<?= bosp_h($rk['nama_penerima']); ?>"
                data-bank="<?= bosp_h($rk['nama_bank']); ?>"
                data-rek="<?= bosp_h($rk['no_rekening']); ?>"
                data-npwp="<?= bosp_h($rk['npwp']); ?>"
                <?= (int)($editPembina['id_rekanan'] ?? 0) === (int)$rk['id_rekanan'] ? 'selected' : ''; ?>>
                <?= bosp_h($rk['nama_penerima']); ?> (<?= bosp_h($rk['nama_bank'] ?: 'Bank'); ?> · <?= bosp_h($rk['no_rekening']); ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="bp-row3">
        <div class="bp-field"><label>Nama Bank</label><input class="bp-fc" name="nama_bank" id="inpHonorBank" value="<?= bosp_h($editPembina['nama_bank'] ?? ($cfg['nama_bank'] ?? 'Bank BJB')); ?>" placeholder="Mis: Bank BJB"></div>
        <div class="bp-field"><label>No. Rekening</label><input class="bp-fc" name="no_rekening" id="inpHonorNorek" value="<?= bosp_h($editPembina['no_rekening'] ?? ''); ?>" placeholder="Nomor rekening transfer"></div>
        <div class="bp-field"><label>NPWP (Opsional)</label><input class="bp-fc" name="npwp" id="inpHonorNpwp" value="<?= bosp_h($editPembina['npwp'] ?? ''); ?>" placeholder="NPWP jika ada"></div>
      </div>

      <div class="bp-row3">
        <div class="bp-field">
          <label>Satuan Bayar</label>
          <?php $satCur = (string)($editPembina['satuan_tarif'] ?? 'Pertemuan'); ?>
          <select class="bp-fc" name="satuan_tarif">
            <option value="Pertemuan" <?= $satCur === 'Pertemuan' ? 'selected' : ''; ?>>Per Pertemuan</option>
            <option value="Bulan" <?= $satCur === 'Bulan' ? 'selected' : ''; ?>>Per Bulan</option>
          </select>
        </div>
        <div class="bp-field">
          <label>Tarif Default (Rp)</label>
          <input class="bp-fc" type="number" min="0" name="tarif_default" value="<?= (int)($editPembina['tarif_default'] ?? 50000); ?>" placeholder="Mis: 50000">
        </div>
        <div class="bp-field">
          <label>Aturan Pajak Default</label>
          <select class="bp-fc" name="pph_preset">
            <?php foreach ($honorTaxPresets as $pk => $pv): ?>
              <option value="<?= bosp_h($pk); ?>" <?= ($editPembina['pph_preset'] ?? 'bebas') === $pk ? 'selected' : ''; ?>><?= bosp_h($pv['label']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
        <label style="display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600;cursor:pointer">
          <input type="checkbox" name="aktif" value="1" <?= !isset($editPembina['aktif']) || (int)$editPembina['aktif'] === 1 ? 'checked' : ''; ?>> Pembina Aktif
        </label>
        <div style="display:flex;gap:8px">
          <button type="submit" class="bp-btn save">💾 <?= $editPembina ? 'Simpan Perubahan' : 'Tambah Pembina'; ?></button>
          <?php if ($editPembina): ?>
            <a class="bp-btn muted" href="?tab=honor&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">Batal Edit</a>
          <?php endif; ?>
        </div>
      </div>
    </form>
  </section>

  <section class="bp-card">
    <h2>📋 Daftar Master Pembina Ekskul (<?= count($pembinaList); ?>)</h2>
    <?php if (!$pembinaList): ?>
      <div style="padding:20px;text-align:center;color:var(--play-muted,#64748b)">Belum ada pembina terdaftar.</div>
    <?php else: ?>
      <div class="bp-tbl-wrap" style="max-height:520px;overflow-y:auto">
        <table class="bp-tbl">
          <thead>
            <tr>
              <th>Nama &amp; Ekskul</th>
              <th>Rekening &amp; Pajak</th>
              <th class="bp-num">Tarif</th>
              <th style="width:90px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pembinaList as $pm):
                $pLabel = $honorTaxPresets[$pm['pph_preset'] ?? 'bebas']['pph_jenis'] ?? '';
                $pRate = (float)($honorTaxPresets[$pm['pph_preset'] ?? 'bebas']['pph_rate'] ?? 0);
            ?>
              <tr>
                <td>
                  <strong><?= bosp_h($pm['nama_pembina']); ?></strong>
                  <span class="bp-pill <?= (int)$pm['aktif'] === 1 ? 'ok' : 'warn'; ?>"><?= (int)$pm['aktif'] === 1 ? 'Aktif' : 'Nonaktif'; ?></span>
                  <div><small><?= bosp_h($pm['nama_ekskul']); ?> · <?= bosp_h($pm['asal_pembina']); ?></small></div>
                </td>
                <td>
                  <div><?= bosp_h($pm['nama_bank'] ?: '-'); ?> · <small style="font-family:monospace"><?= bosp_h($pm['no_rekening'] ?: '-'); ?></small></div>
                  <small style="color:var(--play-muted,#64748b)"><?= $pRate > 0 ? ($pLabel . ' (' . ($pRate * 100) . '%)') : 'Tanpa Potongan PPh'; ?></small>
                </td>
                <td class="bp-num">
                  <strong><?= bosp_h(bosp_rupiah($pm['tarif_default'])); ?></strong>
                  <div><small>/ <?= bosp_h($pm['satuan_tarif']); ?></small></div>
                </td>
                <td>
                  <div style="display:flex;gap:4px">
                    <a class="bp-btn muted sm" href="?tab=honor&amp;edit_pembina=<?= (int)$pm['id_pembina']; ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>#secFormPembina">✏️</a>
                    <form method="post" onsubmit="return confirm('Hapus pembina ini dari master? Riwayat pembayaran honor sebelumnya tetap aman.');">
                      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                      <input type="hidden" name="aksi" value="pendukung_honor_delete_pembina">
                      <input type="hidden" name="active_tab" value="honor">
                      <input type="hidden" name="id_pembina" value="<?= (int)$pm['id_pembina']; ?>">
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

<script>
(function () {
    function fmtRp(n) {
        var v = Math.round(Number(n) || 0);
        return 'Rp ' + Math.abs(v).toLocaleString('id-ID');
    }

    /* Sinkronkan checkbox TTD Digital pada link cetak */
    var chkTtd = document.getElementById('chkShowTtdDigital');
    function syncPrintLinks() {
        var withTtd = chkTtd && chkTtd.checked ? '1' : '0';
        document.querySelectorAll('#lnkCetakNominatifAll, .lnkCetakRow').forEach(function (a) {
            var base = a.getAttribute('data-base');
            if (!base) return;
            a.href = base + (withTtd === '1' ? '&show_ttd=1' : '');
        });
    }
    chkTtd?.addEventListener('change', syncPrintLinks);

    /* Hitung otomatis kotor - pajak = bersih pada tabel batch */
    function recalcHonorBatch() {
        var sumK = 0, sumP = 0, sumB = 0;
        document.querySelectorAll('#tblHonorBatch tr.honor-batch-row').forEach(function (tr) {
            var chk = tr.querySelector('.hb-chk');
            var qty = parseFloat(tr.querySelector('.hb-qty')?.value || '0') || 0;
            var trf = parseInt(tr.querySelector('.hb-tarif')?.value || '0', 10) || 0;
            var selP = tr.querySelector('.hb-preset');
            var opt = selP?.options[selP.selectedIndex];
            var rate = parseFloat(opt?.getAttribute('data-rate') || '0') || 0;

            var kotor = Math.max(0, Math.round(qty * trf));
            var pajak = Math.max(0, Math.round(kotor * rate));
            var bersih = Math.max(0, kotor - pajak);

            var cK = tr.querySelector('.hb-kotor');
            var cP = tr.querySelector('.hb-pajak');
            var cB = tr.querySelector('.hb-bersih');
            if (cK) cK.textContent = fmtRp(kotor);
            if (cP) cP.textContent = fmtRp(pajak);
            if (cB) cB.textContent = fmtRp(bersih);

            if (chk && chk.checked) {
                sumK += kotor;
                sumP += pajak;
                sumB += bersih;
            }
        });
        var lk = document.getElementById('lblBatchKotor');
        var lp = document.getElementById('lblBatchPajak');
        var lb = document.getElementById('lblBatchBersih');
        if (lk) lk.textContent = fmtRp(sumK);
        if (lp) lp.textContent = fmtRp(sumP);
        if (lb) lb.textContent = fmtRp(sumB);
    }

    document.getElementById('chkHonorAll')?.addEventListener('change', function () {
        var on = this.checked;
        document.querySelectorAll('#tblHonorBatch .hb-chk').forEach(function (c) { c.checked = on; });
        recalcHonorBatch();
    });
    document.querySelectorAll('#tblHonorBatch .hb-chk, #tblHonorBatch .hb-qty, #tblHonorBatch .hb-tarif, #tblHonorBatch .hb-preset').forEach(function (el) {
        el.addEventListener('input', recalcHonorBatch);
        el.addEventListener('change', recalcHonorBatch);
    });
    recalcHonorBatch();

    /* Cek duplikasi pembayaran saat user mengubah bulan di form batch */
    var paidMap = <?= json_encode($paidMonthsByPembina, JSON_UNESCAPED_UNICODE); ?>;
    var selBlnH = document.getElementById('selHonorBulan');
    selBlnH?.addEventListener('change', function () {
        var b = this.value;
        document.querySelectorAll('#tblHonorBatch tr.honor-batch-row').forEach(function (tr) {
            var pid = tr.getAttribute('data-pid');
            var bd = tr.querySelector('.hb-dup-badge');
            if (bd) bd.style.display = paidMap[pid + ':' + b] ? 'block' : 'none';
        });
    });

    /* Tarik dari Jurnal Ekskul (ekskul_kegiatan) via AJAX */
    document.getElementById('btnTarikJurnalEkskul')?.addEventListener('click', function () {
        var btn = this;
        var bln = document.getElementById('selHonorBulan')?.value || '<?= (int)$bulanHonor; ?>';
        var thn = document.getElementById('inpHonorTahun')?.value || '<?= (int)$tahun; ?>';
        var alertEl = document.getElementById('jurnalFetchAlert');
        btn.disabled = true;
        btn.textContent = '⏳ Membaca Jurnal Ekskul...';

        fetch('?ajax=pendukung_jurnal_ekskul&bulan=' + encodeURIComponent(bln) + '&tahun=' + encodeURIComponent(thn))
            .then(function (r) { return r.json(); })
            .then(function (res) {
                var filled = 0;
                if (res && res.ok && res.map) {
                    document.querySelectorAll('#tblHonorBatch tr.honor-batch-row').forEach(function (tr) {
                        var eid = tr.getAttribute('data-eid') || '0';
                        var info = res.map[eid];
                        if (info && info.count > 0) {
                            var inpQ = tr.querySelector('.hb-qty');
                            var inpD = tr.querySelector('.hb-dates');
                            if (inpQ) inpQ.value = info.count;
                            if (inpD) inpD.value = (info.dates || []).join(', ');
                            filled++;
                        }
                    });
                }
                recalcHonorBatch();
                if (alertEl) {
                    alertEl.style.display = 'block';
                    alertEl.className = 'bp-alert ' + (filled > 0 ? 'success' : 'error');
                    alertEl.innerHTML = filled > 0
                        ? ('✓ Berhasil mengisi jadwal pertemuan untuk <strong>' + filled + ' pembina</strong> dari catatan Jurnal Ekskul bulan terpilih.')
                        : 'ℹ️ Belum ada catatan kegiatan pada modul <strong>Jurnal Ekskul</strong> untuk bulan &amp; tahun tersebut. Silakan isi manual jumlah pertemuan dan tanggal hadir.';
                }
            })
            .catch(function () {
                if (alertEl) {
                    alertEl.style.display = 'block';
                    alertEl.className = 'bp-alert error';
                    alertEl.textContent = 'Gagal membaca data Jurnal Ekskul.';
                }
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = '📖 Tarik dari Jurnal Ekskul';
            });
    });

    /* Auto-fill form Master Pembina */
    var selAsal = document.getElementById('selAsalPembina');
    var wrapGuru = document.getElementById('wrapPickGuruHonor');
    function syncAsalPmb() {
        if (!selAsal || !wrapGuru) return;
        wrapGuru.style.opacity = selAsal.value === 'Luar Sekolah' ? '0.45' : '1';
    }
    selAsal?.addEventListener('change', syncAsalPmb);
    syncAsalPmb();

    document.getElementById('selPickGuruHonor')?.addEventListener('change', function () {
        var opt = this.options[this.selectedIndex];
        var nm = opt?.getAttribute('data-nama') || '';
        var inp = document.getElementById('inpHonorNmPembina');
        if (nm && inp) inp.value = nm;
    });
    document.getElementById('selPickEkskulHonor')?.addEventListener('change', function () {
        var opt = this.options[this.selectedIndex];
        var nm = opt?.getAttribute('data-nama') || '';
        var guruId = opt?.getAttribute('data-guru') || '0';
        var inpE = document.getElementById('inpHonorNmEkskul');
        if (nm && inpE) inpE.value = nm;
        var selG = document.getElementById('selPickGuruHonor');
        if (guruId && guruId !== '0' && selG && selG.value === '0') {
            selG.value = guruId;
            selG.dispatchEvent(new Event('change'));
        }
    });
    document.getElementById('selPickBankHonor')?.addEventListener('change', function () {
        var opt = this.options[this.selectedIndex];
        if (!opt || this.value === '0') return;
        var bank = opt.getAttribute('data-bank') || '';
        var rek = opt.getAttribute('data-rek') || '';
        var npwp = opt.getAttribute('data-npwp') || '';
        var nm = opt.getAttribute('data-nama') || '';
        if (bank) document.getElementById('inpHonorBank').value = bank;
        if (rek) document.getElementById('inpHonorNorek').value = rek;
        if (npwp) document.getElementById('inpHonorNpwp').value = npwp;
        var inpN = document.getElementById('inpHonorNmPembina');
        if (nm && inpN && !inpN.value) inpN.value = nm;
    });
})();
</script>
