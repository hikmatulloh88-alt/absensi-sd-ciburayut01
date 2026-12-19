<?php
declare(strict_types=1);

/**
 * Tampilan Tab ?tab=lampiran — 5 Sub-tab Bukti Fisik & Lampiran SPJ:
 * 1. Foto Kegiatan (Grid 2x2) + Tarik Foto Jurnal Ekskul
 * 2. Tempelan Nota / Struk Non-SIPLah (2 atau 4 per halaman)
 * 3. Paket Rapat / Konsumsi (Undangan + Daftar Hadir + Notulen)
 * 4. Pemeliharaan Ringan 0%-50%-100% + Upah & KTP Tukang
 * 5. Surat Tugas, Lembar SPPD & Laporan Hasil Kegiatan
 */

bosp_pendukung_ensure_schema($koneksi);

$allowedSubsL = ['foto', 'struk', 'rapat', 'pemeliharaan', 'sppd'];
$subL = in_array(($_REQUEST['sub'] ?? $_POST['jenis'] ?? $_POST['sub_tab_lampiran'] ?? 'foto'), $allowedSubsL, true)
    ? (string)($_REQUEST['sub'] ?? $_POST['jenis'] ?? $_POST['sub_tab_lampiran'] ?? 'foto')
    : 'foto';

$defaultTglPeriode = bosp_pendukung_default_tgl($tahun, $bulan);
$tglCepatLbl = $bulan > 0 ? ('Pakai Tgl ' . bosp_bulan_nama($bulan)) : 'Pakai Tgl Hari Ini';
$srcDefault = $sumber !== 'Semua' ? $sumber : 'BOSP Reguler';

$helpBySub = [
    'foto' => [
        'Isi judul &amp; tanggal kegiatan, lalu tautkan ke belanja SPJ bila ada (atau klik <strong>+ Lengkapi Foto</strong> dari tabel Status Bukti di atas).',
        'Unggah hingga <strong>6 foto per kegiatan</strong> menggunakan tombol <strong>Foto Langsung</strong> atau <strong>Pilih Galeri</strong> — ukuran otomatis dikompres.',
        'Atau klik <strong>Tarik Foto dari Jurnal Ekskul</strong> untuk langsung menyalin foto ekskul bulan ini, lalu cetak tata letak <strong>Grid 2×2</strong>.',
    ],
    'struk' => [
        'Khusus struk thermal / nota kecil yang mudah pudar (token listrik, fotokopi, warung). Foto otomatis dikompres agar jelas tercetak.',
        'Pilih nama <strong>Toko</strong> dari List Akun Bank atau ketik bebas, lalu isi tanggal &amp; nominal sesuai BKU.',
        'Cetak per nota atau cetak <strong>Semua Struk Periode Ini</strong> dalam format <strong>2 atau 4 struk per halaman</strong> F4/A4.',
    ],
    'rapat' => [
        'Isi <strong>1 formulir paket rapat</strong> (nomor undangan otomatis terisi) lengkap dengan agenda dan poin ringkas notulen.',
        'Centang peserta dari <strong>Data Guru/PTK</strong> dan tambah peserta luar (mis. Komite Sekolah) jika ada.',
        'Klik <strong>Cetak 1 Paket (3-in-1)</strong> untuk langsung menghasilkan Undangan, Daftar Hadir (TTD zig-zag), dan Notulen Rapat.',
    ],
    'pemeliharaan' => [
        'Unggah foto kondisi <strong>Sebelum (0%)</strong>, saat <strong>Proses (50%)</strong>, dan setelah <strong>Selesai (100%)</strong> menggunakan kamera HP atau galeri.',
        'Isi daftar pekerja/tukang beserta hari kerja, upah harian, dan <strong>foto/scan KTP tukang</strong> untuk keperluan SPJ.',
        'Klik <strong>Cetak 1 Paket Lengkap</strong> untuk menghasilkan Foto Progres, Tanda Terima Upah (TTD zig-zag), dan Lampiran KTP ber-watermark.',
    ],
    'sppd' => [
        'Isi maksud perjalanan, tempat tujuan, serta tanggal berangkat &amp; kembali (lama hari dihitung otomatis).',
        'Pilih pelaksana dari daftar <strong>Guru/PTK</strong> dan tulis ringkasan hasil kegiatan di bagian bawah formulir.',
        'Klik <strong>Cetak 1 Paket (3-in-1)</strong> untuk mencetak Surat Tugas, Lembar SPPD, dan Laporan Singkat Hasil Kegiatan.',
    ],
];

$statusLampiran = bosp_pendukung_status_summary($koneksi, $school_id, $tahun, $bulan, $sumber, 'lampiran');
bosp_pendukung_render_guide_strip('lampiran', $statusLampiran, $helpBySub[$subL] ?? $helpBySub['foto']);

/* Status bukti per transaksi belanja periode aktif */
$proofInfo = bosp_pendukung_belanja_proof_status($koneksi, $school_id, $tahun, $bulan, $sumber);
$proofRows = $proofInfo['rows'];

/* Data master pendukung */
$tokoList = array_values(array_filter($rekananList, static function ($rk) {
    return ($rk['kategori'] ?? '') === 'toko';
}));
if (!$tokoList) {
    $tokoList = $rekananList;
}

/* Cek edit / prefill dari belanja SPJ */
$editLmpId = max(0, (int)($_GET['edit_lmp'] ?? 0));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['aksi'] ?? ''), ['pendukung_lampiran_move_file', 'pendukung_lampiran_delete_file'], true)) {
    $editLmpId = max(0, (int)($_POST['stay_id_lampiran'] ?? 0));
}
if ($editLmpId > 0 && ($_POST['aksi'] ?? '') === 'pendukung_lampiran_delete' && (int)($_POST['id_lampiran'] ?? 0) === $editLmpId) {
    $editLmpId = 0;
}

$editRow = null;
if ($editLmpId > 0) {
    $qe = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_kegiatan WHERE id_lampiran=$editLmpId AND $schWhere LIMIT 1");
    if ($qe) {
        $editRow = mysqli_fetch_assoc($qe) ?: null;
        if ($editRow) {
            $subL = (string)$editRow['jenis'];
        }
    }
}

$fromTrxId = max(0, (int)($_GET['from_trx'] ?? 0));
$prefillTrx = null;
if ($fromTrxId > 0 && !$editRow) {
    $qp = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE id_trx=$fromTrxId AND $schWhere AND jenis='belanja' LIMIT 1");
    if ($qp) {
        $prefillTrx = mysqli_fetch_assoc($qp) ?: null;
    }
}

/* Muat daftar lampiran untuk sub-tab aktif (scoped TA & optional Bulan & Sumber) */
$lmpList = [];
$lmpIds = [];
try {
    $bLmpCond = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
    $sCondL = bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber);
    $sLmpCond = $sCondL !== '' ? (" AND " . $sCondL) : '';
    $jEsc = mysqli_real_escape_string($koneksi, $subL);
    $ql = @mysqli_query(
        $koneksi,
        "SELECT l.*, t.no_bukti AS trx_no_bukti, t.uraian AS trx_uraian
         FROM bosp_lampiran_kegiatan l
         LEFT JOIN bosp_transaksi t ON t.id_trx = l.id_trx
         WHERE " . bosp_school_where('l', $school_id) . " AND l.tahun = " . (int)$tahun . " AND l.jenis = '$jEsc' $bLmpCond $sLmpCond
         ORDER BY l.tanggal DESC, l.id_lampiran DESC"
    );
    if ($ql) {
        while ($r = mysqli_fetch_assoc($ql)) {
            $lid = (int)$r['id_lampiran'];
            $lmpIds[] = $lid;
            $lmpList[$lid] = $r;
            $lmpList[$lid]['files'] = [];
            $lmpList[$lid]['personel'] = [];
        }
    }
} catch (Throwable $ignored) {}

if ($editRow && !isset($lmpList[(int)$editRow['id_lampiran']])) {
    $eidL = (int)$editRow['id_lampiran'];
    $lmpIds[] = $eidL;
}

$filesByLampiran = [];
$personelByLampiran = [];
if ($lmpIds) {
    $idIn = implode(',', array_unique($lmpIds));
    try {
        $qf = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_file WHERE $schWhere AND id_lampiran IN ($idIn) ORDER BY urutan ASC, id_file ASC");
        if ($qf) {
            while ($rf = mysqli_fetch_assoc($qf)) {
                $filesByLampiran[(int)$rf['id_lampiran']][] = $rf;
            }
        }
        $qpr = @mysqli_query($koneksi, "SELECT * FROM bosp_lampiran_personel WHERE $schWhere AND id_lampiran IN ($idIn) ORDER BY urutan ASC, id_personel ASC");
        if ($qpr) {
            while ($rpr = mysqli_fetch_assoc($qpr)) {
                $personelByLampiran[(int)$rpr['id_lampiran']][] = $rpr;
            }
        }
    } catch (Throwable $ignored) {}
}
foreach ($lmpList as $lid => &$lrRef) {
    $lrRef['files'] = $filesByLampiran[$lid] ?? [];
    $lrRef['personel'] = $personelByLampiran[$lid] ?? [];
}
unset($lrRef);

$editFiles = $editRow ? ($filesByLampiran[(int)$editRow['id_lampiran']] ?? []) : [];
$editPersonel = $editRow ? ($personelByLampiran[(int)$editRow['id_lampiran']] ?? []) : [];
$editMeta = $editRow && !empty($editRow['meta_json']) ? (json_decode((string)$editRow['meta_json'], true) ?: []) : [];

/* Nilai awal form (Edit > Prefill SPJ > Default periode aktif) */
$vId = (int)($editRow['id_lampiran'] ?? 0);
$vTgl = (string)($editRow['tanggal'] ?? ($prefillTrx['tanggal'] ?? $defaultTglPeriode));
$vTglSelesai = (string)($editRow['tanggal_selesai'] ?? $vTgl);
$vSumber = (string)($editRow['sumber_dana'] ?? (!empty($prefillTrx['tahap']) ? bosp_normalize_sumber_dana((string)$prefillTrx['tahap']) : $srcDefault));
$vNomor = (string)($editRow['nomor_dok'] ?? (in_array($subL, ['rapat', 'sppd'], true) ? bosp_pendukung_next_lampiran_nomor($koneksi, $school_id, $kop, $tahun, $subL) : ''));
$vJudul = (string)($editRow['judul'] ?? ($prefillTrx['uraian'] ?? ''));
$vTempatDef = $subL === 'rapat'
    ? ('Ruang Guru ' . ($kop['kop_baris_3'] ?? 'SDN Ciburayut 01'))
    : ($subL === 'sppd' ? '' : ($kop['kop_baris_3'] ?? 'SDN Ciburayut 01'));
$vTempat = (string)($editRow['tempat'] ?? $vTempatDef);
$vWaktu = (string)($editRow['waktu'] ?? '08.00 WIB - Selesai');
$vUraian = (string)($editRow['uraian'] ?? '');
$vNotulen = (string)($editRow['hasil_notulen'] ?? '');
$vKendaraan = (string)($editRow['kendaraan'] ?? 'Kendaraan Umum / Pribadi');
$vIdTrx = (int)($editRow['id_trx'] ?? ($prefillTrx['id_trx'] ?? 0));
$vIdRek = (int)($editRow['id_rekanan'] ?? ($prefillTrx['id_rekanan'] ?? 0));
$vToko = (string)($editRow['toko_nama'] ?? ($prefillTrx['penerima_nama'] ?? ''));
$vNominal = (int)($editRow['nominal'] ?? ($prefillTrx['nominal_bruto'] ?? 0));

/* Jurnal Ekskul Fotos untuk sub=foto */
$ekskulFotos = $subL === 'foto' ? bosp_pendukung_load_ekskul_fotos($koneksi, $school_id, $tahun, $bulan) : [];

$printBaseL = '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?tahun=' . (int)$tahun . '&bulan=' . (int)$bulan . ($sumber !== 'Semua' ? '&sumber=' . urlencode($sumber) : '');

/* Helper komponen 2 tombol upload ramah HP (Kamera Langsung + Galeri) */
$renderDualUpload = static function (string $nameKamera, string $nameGaleri, string $hint, bool $multiple = true): void {
    $multAttr = $multiple ? 'multiple' : '';
    ?>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:4px">
      <label class="bp-upbtn" style="display:flex;align-items:center;justify-content:center;gap:6px;min-height:48px;padding:8px 10px;border:1.8px dashed rgba(37,99,235,.48);border-radius:12px;background:rgba(37,99,235,.06);cursor:pointer;font-size:12.5px;font-weight:700;color:#1d4ed8;text-align:center;text-transform:none;margin:0">
        <span>📷 Foto Langsung</span>
        <input type="file" name="<?= bosp_h($nameKamera); ?>" accept="image/*" capture="environment" <?= $multAttr; ?> style="display:none" onchange="window.bpShowPickCount(this);">
      </label>
      <label class="bp-upbtn" style="display:flex;align-items:center;justify-content:center;gap:6px;min-height:48px;padding:8px 10px;border:1.8px dashed rgba(16,185,129,.48);border-radius:12px;background:rgba(16,185,129,.06);cursor:pointer;font-size:12.5px;font-weight:700;color:#047857;text-align:center;text-transform:none;margin:0">
        <span>🖼️ Pilih dari Galeri</span>
        <input type="file" name="<?= bosp_h($nameGaleri); ?>" accept="image/jpeg,image/png,image/webp,image/*" <?= $multAttr; ?> style="display:none" onchange="window.bpShowPickCount(this);">
      </label>
    </div>
    <?php if ($hint !== ''): ?>
      <div style="font-size:11.5px;color:var(--play-muted,#64748b);margin-top:4px"><?= bosp_h($hint); ?></div>
    <?php endif;
};
?>

<!-- KARTU RINGKAS STATUS BUKTI BELANJA (DILIPAT DEFAULT) -->
<?php if ($proofRows): ?>
<section class="bp-card" style="padding:8px 14px;margin-bottom:10px">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;font-size:12.5px">
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
      <strong>🔎 Bukti SPJ (<?= $bulan > 0 ? bosp_h(bosp_bulan_nama($bulan)) : 'TA ' . $tahun; ?>):</strong>
      <span class="bp-pill ok"><?= (int)$proofInfo['proved_count']; ?> Lengkap</span>
      <?php if ($proofInfo['unproved_count'] > 0): ?>
        <span class="bp-pill warn">⚠️ <?= (int)$proofInfo['unproved_count']; ?> Belum Ada Lampiran</span>
      <?php endif; ?>
    </div>
    <button type="button" class="bp-btn muted sm" style="height:28px" onclick="var el=document.getElementById('boxStatusBuktiSpj');if(el)el.style.display=el.style.display==='none'?'block':'none';">
      ▾ Klik Lihat
    </button>
  </div>
  <div id="boxStatusBuktiSpj" style="display:none;margin-top:10px">
    <div class="bp-tbl-wrap" style="max-height:230px;overflow-y:auto">
      <table class="bp-tbl" style="font-size:12px">
        <thead>
          <tr>
            <th>No. Bukti &amp; Tanggal</th>
            <th>Uraian Belanja &amp; Toko</th>
            <th class="bp-num">Nominal</th>
            <th>Status Bukti</th>
            <th style="width:170px">Aksi Cepat</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($proofRows as $pr):
              $sug = (string)$pr['suggest_sub'];
              $actLbl = $sug === 'struk' ? '+ Tempel Struk' : ($sug === 'rapat' ? '+ Paket Rapat' : ($sug === 'pemeliharaan' ? '+ Foto 0-50-100%' : ($sug === 'sppd' ? '+ Surat Tugas/SPPD' : '+ Lengkapi Foto')));
          ?>
            <tr>
              <td style="white-space:nowrap">
                <strong><?= bosp_h($pr['no_bukti']); ?></strong>
                <div><small><?= bosp_h(date('d/m/Y', strtotime((string)$pr['tanggal']))); ?></small></div>
              </td>
              <td>
                <strong><?= bosp_h(mb_substr((string)$pr['uraian'], 0, 75)); ?></strong>
                <div><small><?= bosp_h($pr['penerima_nama'] ?: '-'); ?> · <?= bosp_h($pr['tahap']); ?></small></div>
              </td>
              <td class="bp-num"><?= bosp_h(bosp_rupiah($pr['nominal_bruto'])); ?></td>
              <td>
                <?php if ($pr['has_proof']): ?>
                  <span class="bp-pill ok">✓ Ada Bukti (<?= implode(', ', $pr['lampiran_types']); ?>)</span>
                <?php else: ?>
                  <span class="bp-pill warn">⚠️ Belum Ada Lampiran</span>
                <?php endif; ?>
              </td>
              <td>
                <a class="bp-btn <?= $pr['has_proof'] ? 'muted' : ''; ?> sm"
                   href="?tab=lampiran&amp;sub=<?= bosp_h($sug); ?>&amp;from_trx=<?= (int)$pr['id_trx']; ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>#secFormLampiran">
                  <?= bosp_h($actLbl); ?>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- Switch jenis lampiran ditangani tab atas; tautan ringkas tersedia di sini bila perlu -->
<?php
$subQuickMap = [
    'foto'         => ['qs' => 'sub=foto',         'label' => 'Foto'],
    'struk'        => ['qs' => 'sub=struk',        'label' => 'Struk'],
    'rapat'        => ['qs' => 'sub=rapat',        'label' => 'Rapat'],
    'pemeliharaan' => ['qs' => 'sub=pemeliharaan', 'label' => 'Pemeliharaan'],
    'sppd'         => ['qs' => 'sub=sppd',         'label' => 'SPPD'],
];
?>
<div style="font-size:11.5px;color:var(--play-muted,#64748b);margin-bottom:8px;display:flex;flex-wrap:wrap;gap:6px;align-items:center">
  <span>Jenis bukti:</span>
  <?php foreach ($subQuickMap as $sk => $sm): ?>
    <a href="?tab=lampiran&amp;<?= $sm['qs']; ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" style="font-weight:<?= $subL === $sk ? '800' : '600'; ?>;color:<?= $subL === $sk ? '#2563eb' : 'inherit'; ?>;text-decoration:none"><?= bosp_h($sm['label']); ?></a><?= $sk !== 'sppd' ? ' · ' : ''; ?>
  <?php endforeach; ?>
</div>

<div class="bp-grid2">
  <!-- PANEL KIRI: FORMULIR INPUT / EDIT -->
  <section class="bp-card" id="secFormLampiran">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px">
      <h2 style="margin:0">
        <?php
          $subTitles = [
              'foto'         => ($editRow ? '✏️ Edit Dokumentasi Foto' : '📷 Tambah Foto Kegiatan'),
              'struk'        => ($editRow ? '✏️ Edit Tempelan Struk / Nota' : '🧾 Tambah Nota / Struk Non-SIPLah'),
              'rapat'        => ($editRow ? '✏️ Edit Paket Rapat' : '🤝 Buat Paket Rapat (3-in-1)'),
              'pemeliharaan' => ($editRow ? '✏️ Edit Pemeliharaan & Upah Tukang' : '🔨 Tambah Pemeliharaan 0%–50%–100%'),
              'sppd'         => ($editRow ? '✏️ Edit Surat Tugas & SPPD' : '🚗 Buat Surat Tugas & SPPD (3-in-1)'),
          ];
          echo $subTitles[$subL] ?? 'Formulir Lampiran';
        ?>
      </h2>
      <?php if ($subL === 'foto'): ?>
        <button type="button" class="bp-btn sm" id="btnOpenJurnalFoto" style="background:linear-gradient(135deg,#0284c7,#2563eb)">
          📖 Tarik Foto dari Jurnal Ekskul (<?= count($ekskulFotos); ?>)
        </button>
      <?php endif; ?>
    </div>

    <?php if ($prefillTrx): ?>
      <div class="bp-alert success" style="padding:8px 12px;font-size:12.5px">
        ✓ Terisi otomatis dari belanja <strong><?= bosp_h($prefillTrx['no_bukti']); ?></strong> (<?= bosp_h(bosp_rupiah($prefillTrx['nominal_bruto'])); ?>). Tinggal unggah foto/lengkapi data lalu klik Simpan.
      </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" id="formLampiranMain">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="pendukung_lampiran_save">
      <input type="hidden" name="active_tab" value="lampiran">
      <input type="hidden" name="jenis" value="<?= bosp_h($subL); ?>">
      <input type="hidden" name="id_lampiran" value="<?= $vId; ?>">

      <!-- FIELD UMUM -->
      <div class="bp-row2">
        <div class="bp-field">
          <label>
            <?= $subL === 'struk' ? 'Keterangan Nota / Pembelian *' : ($subL === 'sppd' ? 'Maksud Perjalanan Dinas *' : ($subL === 'pemeliharaan' ? 'Nama Pekerjaan Pemeliharaan *' : 'Judul / Perihal Kegiatan *')); ?>
          </label>
          <input class="bp-fc" name="judul" value="<?= bosp_h($vJudul); ?>" required
            placeholder="<?= $subL === 'struk' ? 'Mis: Pembelian Token Listrik / Fotokopi Soal' : ($subL === 'pemeliharaan' ? 'Mis: Pengecatan Dinding Kelas 4' : ($subL === 'sppd' ? 'Mis: Rakor Operator BOSP Dinas Pendidikan' : ($subL === 'rapat' ? 'Mis: Rapat Penyusunan RKAS TA 2026' : 'Mis: Pelaksanaan Asesmen Nasional / Latihan Pramuka'))); ?>">
        </div>
        <div class="bp-field">
          <label>Relasi ke Belanja SPJ / BKU (Opsional)</label>
          <select class="bp-fc" name="id_trx" id="selLampiranTrx">
            <option value="0">— Berdiri sendiri / Belum ditautkan —</option>
            <?php foreach ($proofRows as $tx): ?>
              <option value="<?= (int)$tx['id_trx']; ?>" <?= $vIdTrx === (int)$tx['id_trx'] ? 'selected' : ''; ?>>
                <?= bosp_h($tx['no_bukti']); ?> · <?= bosp_h(mb_substr((string)$tx['uraian'], 0, 38)); ?> (<?= bosp_h(bosp_rupiah($tx['nominal_bruto'])); ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="bp-row3">
        <div class="bp-field">
          <label><?= $subL === 'sppd' ? 'Tanggal Berangkat' : ($subL === 'pemeliharaan' ? 'Tanggal Mulai' : 'Tanggal'); ?></label>
          <div style="display:flex;gap:5px">
            <input class="bp-fc" type="date" name="tanggal" id="inpLmpTgl" value="<?= bosp_h($vTgl); ?>" required>
            <button type="button" class="bp-btn muted sm" onclick="document.getElementById('inpLmpTgl').value='<?= bosp_h($defaultTglPeriode); ?>'">📅 <?= bosp_h($bulan > 0 ? bosp_bulan_nama($bulan) : 'Hari Ini'); ?></button>
          </div>
        </div>

        <?php if (in_array($subL, ['pemeliharaan', 'sppd'], true)): ?>
          <div class="bp-field">
            <label><?= $subL === 'sppd' ? 'Tanggal Kembali' : 'Tanggal Selesai'; ?></label>
            <input class="bp-fc" type="date" name="tanggal_selesai" id="inpLmpTglSelesai" value="<?= bosp_h($vTglSelesai); ?>">
            <?php if ($subL === 'sppd'): ?>
              <small id="lblLamaSppd" style="color:#2563eb;font-weight:700">Lama perjalanan: <?= bosp_pendukung_calc_lama_sppd($vTgl, $vTglSelesai); ?> hari</small>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="bp-field">
            <label>Sumber Dana</label>
            <select class="bp-fc" name="sumber_dana">
              <?php foreach (['BOSP Reguler', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA'] as $sd): ?>
                <option value="<?= bosp_h($sd); ?>" <?= $vSumber === $sd ? 'selected' : ''; ?>><?= bosp_h($sd); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>

        <?php if (in_array($subL, ['rapat', 'sppd'], true)): ?>
          <div class="bp-field">
            <label><?= $subL === 'sppd' ? 'Nomor Surat Tugas' : 'Nomor Surat Undangan'; ?></label>
            <input class="bp-fc" name="nomor_dok" value="<?= bosp_h($vNomor); ?>" placeholder="Otomatis jika dikosongkan">
          </div>
        <?php elseif ($subL === 'struk'): ?>
          <div class="bp-field">
            <label>No. Bukti / Nota</label>
            <input class="bp-fc" name="nomor_dok" value="<?= bosp_h($vNomor); ?>" placeholder="Mis: BKU-003 / Nota 01">
          </div>
        <?php elseif ($subL === 'pemeliharaan'): ?>
          <div class="bp-field">
            <label>Sumber Dana</label>
            <select class="bp-fc" name="sumber_dana">
              <?php foreach (['BOSP Reguler', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA'] as $sd): ?>
                <option value="<?= bosp_h($sd); ?>" <?= $vSumber === $sd ? 'selected' : ''; ?>><?= bosp_h($sd); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php else: ?>
          <div class="bp-field">
            <label>Tempat / Lokasi</label>
            <input class="bp-fc" name="tempat" value="<?= bosp_h($vTempat); ?>" placeholder="Mis: Halaman Sekolah / Kelas 5">
          </div>
        <?php endif; ?>
      </div>

      <!-- FIELD KHUSUS PER SUB-TAB -->
      <?php if ($subL === 'foto'): ?>
        <div class="bp-field">
          <label>Uraian / Catatan Kegiatan Singkat (Opsional)</label>
          <textarea class="bp-fc" name="uraian" rows="2" placeholder="Mis: Dokumentasi penyerahan & penggunaan perlengkapan kegiatan..."><?= bosp_h($vUraian); ?></textarea>
        </div>

        <div class="bp-field">
          <label>📸 Upload Foto Kegiatan (Maks. 6 Foto per Kegiatan · Kompres Otomatis)</label>
          <?php $renderDualUpload('foto_kamera[]', 'foto_galeri[]', 'Bisa pilih beberapa foto sekaligus dari galeri atau ambil berurutan lewat kamera HP.', true); ?>
        </div>
        <div class="bp-field">
          <label>Keterangan / Caption untuk Foto Baru (Opsional)</label>
          <input class="bp-fc" name="caption_foto_baru" placeholder="Mis: Suasana pembukaan kegiatan / Pembagian ATK siswa">
        </div>

      <?php elseif ($subL === 'struk'): ?>
        <div class="bp-row3">
          <div class="bp-field">
            <label>Pilih Toko (List Akun Bank)</label>
            <select class="bp-fc" name="id_rekanan" id="selStrukToko">
              <option value="0">— Pilih Toko atau ketik manual —</option>
              <?php foreach ($tokoList as $tk): ?>
                <option value="<?= (int)$tk['id_rekanan']; ?>" data-nama="<?= bosp_h($tk['nama_penerima']); ?>" <?= $vIdRek === (int)$tk['id_rekanan'] ? 'selected' : ''; ?>>
                  <?= bosp_h($tk['nama_penerima']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="bp-field">
            <label>Nama Toko / Warung</label>
            <input class="bp-fc" name="toko_nama" id="inpStrukTokoNm" value="<?= bosp_h($vToko); ?>" placeholder="Mis: Counter Pulsa / Toko Sinar Jaya">
          </div>
          <div class="bp-field">
            <label>Nominal Struk (Rp)</label>
            <input class="bp-fc" type="number" min="0" name="nominal" value="<?= $vNominal; ?>" placeholder="Mis: 150000">
          </div>
        </div>
        <div class="bp-row2">
          <div class="bp-field">
            <label>Pilihan Tata Letak Cetak</label>
            <?php $curLay = (string)($editMeta['layout_cetak'] ?? '2'); ?>
            <select class="bp-fc" name="layout_cetak">
              <option value="2" <?= $curLay === '2' ? 'selected' : ''; ?>>2 Struk per Halaman F4 (Ukuran Jelas)</option>
              <option value="4" <?= $curLay === '4' ? 'selected' : ''; ?>>4 Struk per Halaman F4 (Hemat Kertas)</option>
            </select>
          </div>
          <div class="bp-field">
            <label>Keterangan Struk Baru</label>
            <input class="bp-fc" name="caption_struk_baru" placeholder="Mis: Struk token listrik gedung B bulan November">
          </div>
        </div>
        <div class="bp-field">
          <label>🧾 Upload Foto Nota / Struk (Bisa Lebih dari 1 Foto)</label>
          <?php $renderDualUpload('struk_kamera[]', 'struk_galeri[]', 'Foto di tempat terang agar tulisan thermal/nota kecil terbaca jelas saat dicetak.', true); ?>
        </div>

      <?php elseif ($subL === 'rapat'): ?>
        <div class="bp-row3">
          <div class="bp-field"><label>Waktu</label><input class="bp-fc" name="waktu" value="<?= bosp_h($vWaktu); ?>" placeholder="08.00 WIB - Selesai"></div>
          <div class="bp-field"><label>Tempat Rapat</label><input class="bp-fc" name="tempat" value="<?= bosp_h($vTempat); ?>"></div>
          <div class="bp-field"><label>Pimpinan Rapat</label><input class="bp-fc" name="pimpinan_rapat" value="<?= bosp_h($editMeta['pimpinan_rapat'] ?? ($cfg['kepsek_nama'] ?? 'Kepala Sekolah')); ?>"></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field">
            <label>Agenda / Dasar Undangan Rapat</label>
            <textarea class="bp-fc" name="uraian" rows="3" placeholder="Mis: 1. Pembukaan&#10;2. Evaluasi realisasi BOSP&#10;3. Rencana kegiatan bulan berikutnya"><?= bosp_h($vUraian); ?></textarea>
          </div>
          <div class="bp-field">
            <label>Poin Hasil / Keputusan Notulen Rapat</label>
            <textarea class="bp-fc" name="hasil_notulen" rows="3" placeholder="Tuliskan poin keputusan rapat..."><?= bosp_h($vNotulen); ?></textarea>
          </div>
        </div>
        <div class="bp-field">
          <label>Nama Notulis</label>
          <input class="bp-fc" name="notulis" value="<?= bosp_h($editMeta['notulis'] ?? ($cfg['operator_nama'] ?: $cfg['bendahara_nama'] ?: '')); ?>" placeholder="Nama notulis rapat">
        </div>

        <?php
          $checkedGidsR = [];
          $extPesertaR = [];
          foreach ($editPersonel as $ep) {
              if (!empty($ep['id_guru'])) {
                  $checkedGidsR[(int)$ep['id_guru']] = true;
              } else {
                  $extPesertaR[] = $ep;
              }
          }
          if (!$extPesertaR) {
              $extPesertaR[] = ['nama' => '', 'jabatan' => ''];
          }
        ?>
        <div class="bp-card" style="padding:12px;margin-bottom:12px;border:1px solid var(--play-row-border,#cbd5e1)">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px">
            <strong style="font-size:13px">👥 Peserta Rapat (Guru/PTK &amp; Komite/Luar)</strong>
            <div style="display:flex;gap:5px">
              <button type="button" class="bp-btn muted sm" onclick="document.querySelectorAll('.chk-rapat-guru').forEach(function(c){c.checked=true;})">✅ Pilih Semua Guru</button>
              <button type="button" class="bp-btn muted sm" onclick="document.querySelectorAll('.chk-rapat-guru').forEach(function(c){c.checked=false;})">☐ Kosongkan</button>
            </div>
          </div>
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:6px;max-height:175px;overflow-y:auto;padding:4px 0 10px">
            <?php foreach ($guruList as $gr):
                $gid = (int)$gr['id_guru'];
                $isChkG = $editRow ? isset($checkedGidsR[$gid]) : true;
            ?>
              <label style="display:flex;align-items:center;gap:6px;font-size:12px;font-weight:600;cursor:pointer;text-transform:none;margin:0">
                <input type="checkbox" class="chk-rapat-guru" name="rapat_guru_ids[]" value="<?= $gid; ?>" <?= $isChkG ? 'checked' : ''; ?>>
                <span><?= bosp_h($gr['nama']); ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <div style="border-top:1px dashed var(--play-row-border,#cbd5e1);padding-top:8px">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
              <small style="font-weight:700">Peserta Tambahan dari Luar (Komite / Orang Tua / Tamu)</small>
              <button type="button" class="bp-btn muted sm" onclick="window.bpAddRowRepeat('wrapPesertaLuar')">+ Tambah Baris</button>
            </div>
            <div id="wrapPesertaLuar" style="display:flex;flex-direction:column;gap:6px">
              <?php foreach ($extPesertaR as $xp): ?>
                <div class="bp-row2 repeat-row" style="gap:6px">
                  <input class="bp-fc" name="peserta_nama[]" value="<?= bosp_h($xp['nama']); ?>" placeholder="Nama peserta luar (mis: Ketua Komite)" style="min-height:33px;padding:4px 8px">
                  <div style="display:flex;gap:5px">
                    <input class="bp-fc" name="peserta_jabatan[]" value="<?= bosp_h($xp['jabatan']); ?>" placeholder="Jabatan / Unsur" style="min-height:33px;padding:4px 8px">
                    <button type="button" class="bp-btn danger" onclick="window.bpRemoveRowRepeat(this)" title="Hapus baris">✕</button>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

      <?php elseif ($subL === 'pemeliharaan'): ?>
        <div class="bp-row2">
          <div class="bp-field"><label>Lokasi Ruangan / Bagian Sekolah</label><input class="bp-fc" name="tempat" value="<?= bosp_h($vTempat); ?>" placeholder="Mis: Ruang Kelas 4 & Selasar"></div>
          <div class="bp-field"><label>Nama Toko Bahan Bangunan (Opsional)</label><input class="bp-fc" name="toko_nama" value="<?= bosp_h($vToko); ?>" placeholder="Mis: TB. Maju Jaya"></div>
        </div>
        <div class="bp-field">
          <label>Uraian Pekerjaan Pemeliharaan</label>
          <textarea class="bp-fc" name="uraian" rows="2" placeholder="Mis: Perbaikan dan pengecatan ulang dinding kelas yang terkelupas"><?= bosp_h($vUraian); ?></textarea>
        </div>

        <?php
          $slotMapEdit = ['sebelum_0' => [], 'proses_50' => [], 'selesai_100' => []];
          foreach ($editFiles as $ef) {
              $sl = (string)($ef['slot_label'] ?? 'sebelum_0');
              if (isset($slotMapEdit[$sl])) {
                  $slotMapEdit[$sl][] = $ef;
              }
          }
          $slotMetaUi = [
              'sebelum_0'   => ['title' => '1️⃣ Sebelum (0%)', 'bg' => 'rgba(239,68,68,.05)', 'bd' => 'rgba(239,68,68,.28)'],
              'proses_50'   => ['title' => '2️⃣ Proses (50%)', 'bg' => 'rgba(245,158,11,.06)', 'bd' => 'rgba(245,158,11,.32)'],
              'selesai_100' => ['title' => '3️⃣ Selesai (100%)', 'bg' => 'rgba(16,185,129,.06)', 'bd' => 'rgba(16,185,129,.32)'],
          ];
        ?>
        <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:12px">
          <?php foreach ($slotMetaUi as $sk => $sm): $curList = $slotMapEdit[$sk]; ?>
            <div style="padding:10px;border-radius:12px;background:<?= $sm['bg']; ?>;border:1.5px solid <?= $sm['bd']; ?>">
              <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                <strong style="font-size:12.5px"><?= $sm['title']; ?></strong>
                <span class="bp-pill <?= $curList ? 'ok' : 'warn'; ?>"><?= $curList ? (count($curList) . ' foto') : 'Kosong'; ?></span>
              </div>
              <label style="display:block;padding:6px;border:1.5px dashed rgba(37,99,235,.4);border-radius:9px;text-align:center;font-size:11.5px;font-weight:700;cursor:pointer;margin-bottom:5px;color:#1d4ed8">
                <span>📷 Kamera</span>
                <input type="file" name="<?= bosp_h($sk); ?>_kamera[]" accept="image/*" capture="environment" multiple style="display:none" onchange="window.bpShowPickCount(this);">
              </label>
              <label style="display:block;padding:6px;border:1.5px dashed rgba(16,185,129,.45);border-radius:9px;text-align:center;font-size:11.5px;font-weight:700;cursor:pointer;color:#047857">
                <span>🖼️ Galeri</span>
                <input type="file" name="<?= bosp_h($sk); ?>_galeri[]" accept="image/*" multiple style="display:none" onchange="window.bpShowPickCount(this);">
              </label>
            </div>
          <?php endforeach; ?>
        </div>

        <!-- Daftar Tukang & KTP -->
        <?php
          $tukangRowsEdit = $editPersonel ?: [['nama' => '', 'nip_nik' => '', 'jabatan' => 'Tukang', 'jumlah_hari' => 1, 'upah_harian' => 150000, 'ktp_file_path' => '']];
        ?>
        <div class="bp-card" style="padding:12px;margin-bottom:12px;border:1px solid var(--play-row-border,#cbd5e1)">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap">
            <div>
              <strong style="font-size:13px">👷 Pekerja / Tukang &amp; Upload Scan/Foto KTP</strong>
              <div style="font-size:11.5px;color:var(--play-muted,#64748b)">Total Upah Tukang: <strong id="lblTotUpahTukang" style="color:#059669">Rp 0</strong></div>
            </div>
            <button type="button" class="bp-btn muted sm" onclick="window.bpAddRowRepeat('wrapTukangRows')">+ Tambah Tukang</button>
          </div>
          <div id="wrapTukangRows" style="display:flex;flex-direction:column;gap:8px">
            <?php foreach ($tukangRowsEdit as $tIdx => $tk): ?>
              <div class="repeat-row tukang-row" style="padding:9px;border-radius:10px;background:rgba(148,163,184,.08);border:1px solid var(--play-row-border,#cbd5e1)">
                <div class="bp-row3" style="gap:6px;margin-bottom:6px">
                  <input class="bp-fc" name="tukang_nama[]" value="<?= bosp_h($tk['nama']); ?>" placeholder="Nama tukang (mis: Pak Dedi)" style="min-height:33px;padding:4px 8px">
                  <input class="bp-fc" name="tukang_nik[]" value="<?= bosp_h($tk['nip_nik']); ?>" placeholder="NIK KTP (16 digit)" style="min-height:33px;padding:4px 8px">
                  <input class="bp-fc" name="tukang_jabatan[]" value="<?= bosp_h($tk['jabatan'] ?: 'Tukang'); ?>" placeholder="Tukang / Kenek" style="min-height:33px;padding:4px 8px">
                </div>
                <div class="bp-row3" style="gap:6px;align-items:center">
                  <input class="bp-fc tk-hari" type="number" step="0.5" min="0.5" name="tukang_hari[]" value="<?= bosp_h((string)($tk['jumlah_hari'] ?: 1)); ?>" placeholder="Hari kerja" title="Jumlah hari kerja" style="min-height:33px;padding:4px 8px">
                  <input class="bp-fc tk-upah" type="number" min="0" name="tukang_upah[]" value="<?= (int)($tk['upah_harian'] ?? 0); ?>" placeholder="Upah/hari (Rp)" title="Upah per hari" style="min-height:33px;padding:4px 8px">
                  <div style="display:flex;gap:5px;align-items:center">
                    <input type="hidden" name="tukang_existing_ktp[]" value="<?= bosp_h($tk['ktp_file_path'] ?? ''); ?>">
                    <label style="flex:1;padding:6px 8px;border:1px dashed #2563eb;border-radius:8px;font-size:11px;font-weight:700;cursor:pointer;text-align:center;color:#1d4ed8;margin:0;text-transform:none">
                      <span><?= !empty($tk['ktp_file_path']) ? '🔄 Ganti KTP' : '🪪 Foto KTP'; ?></span>
                      <input type="file" name="tukang_ktp_file[]" accept="image/*" style="display:none" onchange="var s=this.parentElement.querySelector('span');if(this.files[0])s.textContent='✓ '+this.files[0].name;">
                    </label>
                    <button type="button" class="bp-btn danger" onclick="window.bpRemoveRowRepeat(this)" title="Hapus tukang">✕</button>
                  </div>
                </div>
                <?php if (!empty($tk['ktp_file_path'])): ?>
                  <div class="ktp-old-wrap" style="margin-top:5px;font-size:11.5px;display:flex;align-items:center;gap:8px">
                    <a href="/absensi_sd/<?= bosp_h($tk['ktp_file_path']); ?>" data-title="Foto / Scan KTP: <?= bosp_h($tk['nama'] ?? 'Pekerja'); ?>" onclick="return window.bpOpenImgPreview ? window.bpOpenImgPreview(this.href, this.getAttribute('data-title')) : true;">👁️ Lihat KTP tersimpan</a>
                    <label style="display:inline-flex;align-items:center;gap:4px;margin:0;font-weight:600"><input type="checkbox" name="tukang_hapus_ktp[<?= (int)$tIdx; ?>]" value="1"> Hapus KTP ini</label>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

      <?php elseif ($subL === 'sppd'): ?>
        <div class="bp-row3">
          <div class="bp-field">
            <label>Nomor SPPD</label>
            <input class="bp-fc" name="no_sppd" value="<?= bosp_h($editMeta['no_sppd'] ?? str_replace('-ST/', '-SPPD/', $vNomor)); ?>" placeholder="Otomatis mengikuti Surat Tugas">
          </div>
          <div class="bp-field">
            <label>Tempat Berangkat</label>
            <input class="bp-fc" name="berangkat_dari" value="<?= bosp_h($editMeta['berangkat_dari'] ?? ($kop['kop_baris_3'] ?? 'SDN Ciburayut 01')); ?>">
          </div>
          <div class="bp-field">
            <label>Tempat Tujuan *</label>
            <input class="bp-fc" name="tempat" value="<?= bosp_h($vTempat); ?>" required placeholder="Mis: Dinas Pendidikan Kab. Bogor">
          </div>
        </div>
        <div class="bp-row3">
          <div class="bp-field"><label>Kendaraan / Alat Angkut</label><input class="bp-fc" name="kendaraan" value="<?= bosp_h($vKendaraan); ?>" placeholder="Kendaraan Umum / Motor"></div>
          <div class="bp-field"><label>Pejabat Pemberi Perintah</label><input class="bp-fc" name="pejabat_perintah" value="<?= bosp_h($editMeta['pejabat_perintah'] ?? ($cfg['kepsek_nama'] ?? 'Kepala Sekolah')); ?>"></div>
          <div class="bp-field"><label>Sumber Dana</label>
            <select class="bp-fc" name="sumber_dana">
              <?php foreach (['BOSP Reguler', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA'] as $sd): ?>
                <option value="<?= bosp_h($sd); ?>" <?= $vSumber === $sd ? 'selected' : ''; ?>><?= bosp_h($sd); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <?php
          $checkedSppdGids = [];
          $extPelaksana = [];
          foreach ($editPersonel as $ep) {
              if (!empty($ep['id_guru'])) {
                  $checkedSppdGids[(int)$ep['id_guru']] = true;
              } else {
                  $extPelaksana[] = $ep;
              }
          }
          if (!$extPelaksana) {
              $extPelaksana[] = ['nama' => '', 'nip_nik' => '', 'jabatan' => ''];
          }
        ?>
        <div class="bp-card" style="padding:12px;margin-bottom:12px;border:1px solid var(--play-row-border,#cbd5e1)">
          <strong style="font-size:13px;display:block;margin-bottom:6px">🧑‍💼 Pelaksana Surat Tugas / SPPD</strong>
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:6px;max-height:155px;overflow-y:auto;padding-bottom:8px">
            <?php foreach ($guruList as $gr): $gid = (int)$gr['id_guru']; ?>
              <label style="display:flex;align-items:center;gap:6px;font-size:12px;font-weight:600;cursor:pointer;text-transform:none;margin:0">
                <input type="checkbox" name="sppd_guru_ids[]" value="<?= $gid; ?>" <?= isset($checkedSppdGids[$gid]) ? 'checked' : ''; ?>>
                <span><?= bosp_h($gr['nama']); ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <div style="border-top:1px dashed var(--play-row-border,#cbd5e1);padding-top:8px">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:5px">
              <small style="font-weight:700">Pelaksana Manual (jika di luar data Guru)</small>
              <button type="button" class="bp-btn muted sm" onclick="window.bpAddRowRepeat('wrapSppdLuar')">+ Tambah Pelaksana</button>
            </div>
            <div id="wrapSppdLuar" style="display:flex;flex-direction:column;gap:6px">
              <?php foreach ($extPelaksana as $xp): ?>
                <div class="bp-row3 repeat-row" style="gap:6px">
                  <input class="bp-fc" name="sppd_nama[]" value="<?= bosp_h($xp['nama']); ?>" placeholder="Nama lengkap" style="min-height:33px;padding:4px 8px">
                  <input class="bp-fc" name="sppd_nip[]" value="<?= bosp_h($xp['nip_nik']); ?>" placeholder="NIP / NIK" style="min-height:33px;padding:4px 8px">
                  <div style="display:flex;gap:5px">
                    <input class="bp-fc" name="sppd_jabatan[]" value="<?= bosp_h($xp['jabatan']); ?>" placeholder="Jabatan" style="min-height:33px;padding:4px 8px">
                    <button type="button" class="bp-btn danger" onclick="window.bpRemoveRowRepeat(this)">✕</button>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div class="bp-field">
          <label>Ringkasan Hasil Kegiatan (Untuk Lembar Laporan Hasil SPPD)</label>
          <textarea class="bp-fc" name="laporan_hasil" rows="3" placeholder="Tuliskan hasil rapat/koordinasi/kegiatan yang diikuti di tempat tujuan..."><?= bosp_h($editMeta['laporan_hasil'] ?? ''); ?></textarea>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Tujuan Singkat</label><input class="bp-fc" name="laporan_tujuan" value="<?= bosp_h($editMeta['laporan_tujuan'] ?? $vJudul); ?>" placeholder="Sesuai maksud perjalanan dinas"></div>
          <div class="bp-field"><label>Tindak Lanjut</label><input class="bp-fc" name="laporan_tindak_lanjut" value="<?= bosp_h($editMeta['laporan_tindak_lanjut'] ?? 'Melaporkan hasil kegiatan kepada Kepala Sekolah dan menindaklanjuti sesuai arahan.'); ?>"></div>
        </div>
      <?php endif; ?>

      <!-- KELOLA FOTO YANG SUDAH DIUNGGAH (SAAT EDIT) -->
      <?php if ($editFiles): ?>
        <div style="margin:12px 0;padding:12px;border-radius:12px;background:rgba(148,163,184,.08);border:1px solid var(--play-row-border,#cbd5e1)">
          <strong style="font-size:13px;display:block;margin-bottom:8px">🖼️ Foto Tersimpan (<?= count($editFiles); ?>) — Ubah Urutan / Caption / Hapus</strong>
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(175px,1fr));gap:8px">
            <?php foreach ($editFiles as $ef):
                $slotTag = $ef['slot_label'] === 'sebelum_0' ? '0% Sebelum' : ($ef['slot_label'] === 'proses_50' ? '50% Proses' : ($ef['slot_label'] === 'selesai_100' ? '100% Selesai' : ''));
            ?>
              <div style="border:1px solid var(--play-row-border,#cbd5e1);border-radius:10px;padding:7px;background:var(--play-input-bg,#fff)">
                <a href="/absensi_sd/<?= bosp_h($ef['file_path']); ?>" data-title="<?= bosp_h($ef['caption'] ?: 'Foto Tersimpan'); ?>" onclick="return window.bpOpenImgPreview ? window.bpOpenImgPreview(this.href, this.getAttribute('data-title')) : true;">
                  <img src="/absensi_sd/<?= bosp_h($ef['file_path']); ?>" alt="Foto" style="width:100%;height:105px;object-fit:cover;border-radius:7px">
                </a>
                <?php if ($slotTag !== ''): ?><div style="margin-top:4px"><span class="bp-pill info"><?= bosp_h($slotTag); ?></span></div><?php endif; ?>
                <input class="bp-fc" name="caption_existing[<?= (int)$ef['id_file']; ?>]" value="<?= bosp_h($ef['caption']); ?>" placeholder="Keterangan foto..." style="min-height:28px;padding:3px 6px;font-size:11.5px;margin-top:5px">
                <div style="display:flex;justify-content:space-between;gap:4px;margin-top:5px">
                  <button type="button" class="bp-btn muted sm" onclick="window.bpMoveLmpFile(<?= (int)$ef['id_file']; ?>, 'up')" title="Geser naik">▲</button>
                  <button type="button" class="bp-btn muted sm" onclick="window.bpMoveLmpFile(<?= (int)$ef['id_file']; ?>, 'down')" title="Geser turun">▼</button>
                  <button type="button" class="bp-btn danger" onclick="window.bpDelLmpFile(<?= (int)$ef['id_file']; ?>)" title="Hapus foto ini">🗑️</button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:6px">
        <button type="submit" class="bp-btn save">💾 <?= $editRow ? 'Simpan Perubahan' : 'Simpan Lampiran'; ?></button>
        <?php if ($editRow || $prefillTrx): ?>
          <a class="bp-btn muted" href="?tab=lampiran&amp;sub=<?= bosp_h($subL); ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">➕ Buat Data Baru</a>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <!-- PANEL KANAN: DAFTAR DATA & TOMBOL CETAK F4/A4 -->
  <section class="bp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px">
      <h2 style="margin:0">📚 Daftar Tersimpan (<?= count($lmpList); ?>)</h2>
      <?php if ($subL === 'struk' && $lmpList): ?>
        <div style="display:flex;gap:6px;flex-wrap:wrap">
          <a class="bp-btn print sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=lampiran_struk&amp;layout=2&amp;kertas=F4">🖨️ Semua Struk (2/Hal)</a>
          <a class="bp-btn print sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=lampiran_struk&amp;layout=4&amp;kertas=F4">🖨️ Semua Struk (4/Hal)</a>
        </div>
      <?php endif; ?>
    </div>

    <?php if (!$lmpList): ?>
      <div style="padding:28px 18px;border:1.5px dashed var(--play-row-border,#cbd5e1);border-radius:14px;text-align:center;color:var(--play-muted,#64748b)">
        <div style="font-size:14.5px;font-weight:700;margin-bottom:6px">Belum ada data di sub-tab ini</div>
        <div style="font-size:12.5px;margin-bottom:12px">Isi formulir di sebelah kiri<?= $subL === 'foto' ? ' atau tarik langsung foto dari Jurnal Ekskul' : ''; ?>.</div>
        <?php if ($subL === 'foto'): ?>
          <button type="button" class="bp-btn sm" onclick="document.getElementById('btnOpenJurnalFoto')?.click()">📖 Tarik Foto dari Jurnal Ekskul</button>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:12px;max-height:760px;overflow-y:auto">
        <?php foreach ($lmpList as $item):
            $lid = (int)$item['id_lampiran'];
            $fList = $item['files'] ?? [];
            $pList = $item['personel'] ?? [];
        ?>
          <div style="padding:13px;border-radius:14px;border:1px solid var(--play-row-border,#cbd5e1);background:var(--play-input-bg,rgba(255,255,255,.55))">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px;flex-wrap:wrap">
              <div>
                <strong style="font-size:14px"><?= bosp_h($item['judul']); ?></strong>
                <div style="font-size:12px;color:var(--play-muted,#475569);margin-top:2px">
                  📅 <?= bosp_h(bosp_tgl_indo((string)$item['tanggal'])); ?>
                  <?php if ($item['tempat'] !== ''): ?> · 📍 <?= bosp_h($item['tempat']); ?><?php endif; ?>
                  <?php if ((int)$item['nominal'] > 0): ?> · 💰 <strong><?= bosp_h(bosp_rupiah($item['nominal'])); ?></strong><?php endif; ?>
                </div>
                <?php
                  $lmpSrcNorm = bosp_normalize_sumber_dana((string)($item['sumber_dana'] ?? 'BOSP Reguler'));
                  $lmpSrcCls = $lmpSrcNorm === 'BOSP Kinerja' ? 'src-kin' : ($lmpSrcNorm === 'BOSP Reguler' ? 'src-reg' : 'src-oth');
                ?>
                <div style="margin-top:4px;display:flex;gap:5px;flex-wrap:wrap;align-items:center">
                  <span class="bp-pill <?= $lmpSrcCls; ?>" style="font-size:10px"><?= bosp_h(bosp_sumber_short_label($lmpSrcNorm)); ?></span>
                  <?php if (!empty($item['trx_no_bukti'])): ?>
                    <span class="bp-pill ok">Terhubung ke SPJ <?= bosp_h($item['trx_no_bukti']); ?></span>
                  <?php endif; ?>
                </div>
              </div>
              <div style="display:flex;gap:5px;flex-wrap:wrap">
                <a class="bp-btn muted sm" href="?tab=lampiran&amp;sub=<?= bosp_h($subL); ?>&amp;edit_lmp=<?= $lid; ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>#secFormLampiran">✏️ Edit</a>
                <form method="post" style="display:inline" onsubmit="return confirm('Hapus data lampiran ini beserta file fotonya? Data transaksi SPJ asli tidak ikut terhapus.');">
                  <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                  <input type="hidden" name="aksi" value="pendukung_lampiran_delete">
                  <input type="hidden" name="active_tab" value="lampiran">
                  <input type="hidden" name="sub_tab_lampiran" value="<?= bosp_h($subL); ?>">
                  <input type="hidden" name="id_lampiran" value="<?= $lid; ?>">
                  <button type="submit" class="bp-btn danger" title="Hapus lampiran">🗑️</button>
                </form>
              </div>
            </div>

            <?php if ($fList): ?>
              <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px">
                <?php foreach (array_slice($fList, 0, 6) as $fl): ?>
                  <a href="/absensi_sd/<?= bosp_h($fl['file_path']); ?>" data-title="<?= bosp_h($fl['caption'] ?: $item['judul']); ?>" onclick="return window.bpOpenImgPreview ? window.bpOpenImgPreview(this.href, this.getAttribute('data-title')) : true;" title="<?= bosp_h($fl['caption'] ?: 'Lihat foto'); ?>">
                    <img src="/absensi_sd/<?= bosp_h($fl['file_path']); ?>" alt="Thumb" style="width:62px;height:48px;object-fit:cover;border-radius:7px;border:1px solid #cbd5e1">
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>

            <!-- Tombol Cetak sesuai jenis -->
            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:10px;padding-top:8px;border-top:1px dashed var(--play-row-border,#cbd5e1)">
              <?php if ($subL === 'foto'): ?>
                <a class="bp-btn print sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=lampiran_foto&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">🖨️ Cetak Foto Grid 2×2 (F4)</a>
              <?php elseif ($subL === 'struk'): ?>
                <a class="bp-btn print sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=lampiran_struk&amp;id_lampiran=<?= $lid; ?>&amp;layout=2&amp;kertas=F4">🖨️ Cetak Struk (2/Hal)</a>
                <a class="bp-btn print sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=lampiran_struk&amp;id_lampiran=<?= $lid; ?>&amp;layout=4&amp;kertas=F4">🖨️ Cetak Struk (4/Hal)</a>
              <?php elseif ($subL === 'rapat'): ?>
                <span class="bp-pill info"><?= count($pList); ?> Peserta</span>
                <a class="bp-btn print sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=rapat_paket&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">🖨️ Cetak 1 Paket (3-in-1)</a>
                <a class="bp-btn muted sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=rapat_undangan&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">Undangan</a>
                <a class="bp-btn muted sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=rapat_hadir&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">Daftar Hadir</a>
                <a class="bp-btn muted sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=rapat_notulen&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">Notulen</a>
              <?php elseif ($subL === 'pemeliharaan'):
                  $has0 = false; $has50 = false; $has100 = false;
                  foreach ($fList as $fl) {
                      if ($fl['slot_label'] === 'sebelum_0') $has0 = true;
                      if ($fl['slot_label'] === 'proses_50') $has50 = true;
                      if ($fl['slot_label'] === 'selesai_100') $has100 = true;
                  }
              ?>
                <span class="bp-pill <?= ($has0 && $has50 && $has100) ? 'ok' : 'warn'; ?>">
                  0% <?= $has0 ? '✓' : '✗'; ?> · 50% <?= $has50 ? '✓' : '✗'; ?> · 100% <?= $has100 ? '✓' : '✗'; ?> · <?= count($pList); ?> Tukang
                </span>
                <a class="bp-btn print sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=pemeliharaan_paket&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">🖨️ Cetak 1 Paket Lengkap</a>
                <a class="bp-btn muted sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=pemeliharaan_foto&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">Foto 0-50-100%</a>
                <a class="bp-btn muted sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=pemeliharaan_tukang&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">Upah Tukang</a>
                <a class="bp-btn muted sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=pemeliharaan_ktp&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">KTP Tukang</a>
              <?php elseif ($subL === 'sppd'): ?>
                <span class="bp-pill info"><?= count($pList); ?> Pelaksana · <?= bosp_pendukung_calc_lama_sppd((string)$item['tanggal'], (string)($item['tanggal_selesai'] ?: $item['tanggal'])); ?> Hari</span>
                <a class="bp-btn print sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=sppd_paket&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">🖨️ Cetak 1 Paket (3-in-1)</a>
                <a class="bp-btn muted sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=sppd_surat_tugas&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">Surat Tugas</a>
                <a class="bp-btn muted sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=sppd_lembar&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">Lembar SPPD</a>
                <a class="bp-btn muted sm" href="<?= bosp_h($printBaseL); ?>&amp;doc=sppd_laporan&amp;id_lampiran=<?= $lid; ?>&amp;kertas=F4">Laporan Hasil</a>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<!-- FORM BANTU TERPISAH (HINDARI NESTED FORM UNTUK URUTAN / HAPUS FILE) -->
<form method="post" id="frmAuxLampiranFile" style="display:none">
  <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
  <input type="hidden" name="aksi" id="auxLmpAksi" value="">
  <input type="hidden" name="active_tab" value="lampiran">
  <input type="hidden" name="sub_tab_lampiran" value="<?= bosp_h($subL); ?>">
  <input type="hidden" name="stay_id_lampiran" value="<?= $vId; ?>">
  <input type="hidden" name="id_file" id="auxLmpIdFile" value="0">
  <input type="hidden" name="dir" id="auxLmpDir" value="up">
</form>

<!-- MODAL TARIK FOTO DARI JURNAL EKSKUL -->
<?php if ($subL === 'foto'): ?>
<div class="bp-modal-bg" id="modalPullJurnalFoto" role="dialog" aria-modal="true" aria-labelledby="ttlPullJurnalFoto">
  <div class="bp-modal" style="max-width:860px">
    <div class="bp-modal-hd">
      <div>
        <strong id="ttlPullJurnalFoto">📖 Tarik Foto Dokumentasi dari Jurnal Ekskul (TA <?= $tahun; ?><?= $bulan > 0 ? (' · ' . bosp_h(bosp_bulan_nama($bulan))) : ''; ?>)</strong>
        <div style="font-size:12px;color:var(--play-muted,#64748b)">Centang maks. 6 foto untuk disalin ke Lampiran BOSP (independen &amp; siap cetak grid 2×2).</div>
      </div>
      <button type="button" class="bp-btn muted sm" onclick="document.getElementById('modalPullJurnalFoto').classList.remove('open')">✕ Tutup</button>
    </div>
    <div class="bp-modal-bd">
      <?php if (!$ekskulFotos): ?>
        <div style="padding:24px;text-align:center">Belum ada foto di galeri Jurnal Ekskul pada periode ini.</div>
      <?php else: ?>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
          <input type="hidden" name="aksi" value="pendukung_lampiran_pull_jurnal_foto">
          <input type="hidden" name="active_tab" value="lampiran">
          <input type="hidden" name="target_id_lampiran" value="<?= $vId; ?>">

          <div class="bp-row2">
            <div class="bp-field">
              <label>Judul Lampiran Kegiatan</label>
              <input class="bp-fc" name="judul_jurnal" value="Dokumentasi Kegiatan Ekstrakurikuler" required>
            </div>
            <div class="bp-field">
              <label>Relasi Belanja SPJ (Opsional)</label>
              <select class="bp-fc" name="id_trx_jurnal">
                <option value="0">— Tidak ditautkan —</option>
                <?php foreach ($proofRows as $tx): ?>
                  <option value="<?= (int)$tx['id_trx']; ?>"><?= bosp_h($tx['no_bukti']); ?> · <?= bosp_h(mb_substr((string)$tx['uraian'], 0, 42)); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(175px,1fr));gap:10px;margin-bottom:14px">
            <?php foreach ($ekskulFotos as $jf): ?>
              <label style="border:1.5px solid var(--play-row-border,#cbd5e1);border-radius:11px;padding:7px;cursor:pointer;display:flex;flex-direction:column;gap:5px;text-transform:none;font-weight:600;margin:0">
                <div style="display:flex;align-items:center;gap:6px;font-size:11.5px">
                  <input type="checkbox" name="jurnal_foto_ids[]" value="<?= (int)$jf['id_foto']; ?>">
                  <span><?= bosp_h($jf['nama_ekskul'] ?: 'Ekskul'); ?></span>
                </div>
                <img src="/absensi_sd/<?= bosp_h($jf['nama_file']); ?>" alt="Foto Ekskul" style="width:100%;height:110px;object-fit:cover;border-radius:7px">
                <small style="font-weight:500;color:var(--play-muted,#475569)"><?= bosp_h(date('d/m/Y', strtotime((string)$jf['tanggal']))); ?> — <?= bosp_h(mb_substr((string)($jf['keterangan'] ?: $jf['judul']), 0, 50)); ?></small>
              </label>
            <?php endforeach; ?>
          </div>
          <button type="submit" class="bp-btn save">📥 Salin Foto Tercentang ke Lampiran</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
(function () {
    window.bpShowPickCount = function (inp) {
        var box = inp.closest('label');
        var span = box ? box.querySelector('span') : null;
        if (!span) return;
        if (inp.files && inp.files.length > 0) {
            span.textContent = '✓ ' + inp.files.length + ' foto siap diunggah';
        }
    };

    window.bpMoveLmpFile = function (idFile, dir) {
        document.getElementById('auxLmpAksi').value = 'pendukung_lampiran_move_file';
        document.getElementById('auxLmpIdFile').value = idFile;
        document.getElementById('auxLmpDir').value = dir;
        document.getElementById('frmAuxLampiranFile').submit();
    };

    window.bpDelLmpFile = function (idFile) {
        if (!confirm('Hapus foto ini dari lampiran? File juga akan dihapus dari penyimpanan server.')) return;
        document.getElementById('auxLmpAksi').value = 'pendukung_lampiran_delete_file';
        document.getElementById('auxLmpIdFile').value = idFile;
        document.getElementById('frmAuxLampiranFile').submit();
    };

    window.bpAddRowRepeat = function (wrapId) {
        var wrap = document.getElementById(wrapId);
        if (!wrap) return;
        var rows = wrap.querySelectorAll('.repeat-row');
        if (!rows.length) return;
        var clone = rows[rows.length - 1].cloneNode(true);
        clone.querySelectorAll('input').forEach(function (el) {
            if (el.type === 'checkbox') el.checked = false;
            else if (el.type === 'file') el.value = '';
            else if (el.classList.contains('tk-hari')) el.value = '1';
            else el.value = '';
        });
        clone.querySelectorAll('.ktp-old-wrap').forEach(function (d) { d.remove(); });
        clone.querySelectorAll('label span').forEach(function (sp) { sp.textContent = '🪪 Foto KTP'; });
        clone.querySelectorAll('.tk-hari, .tk-upah').forEach(function (el) {
            el.addEventListener('input', recalcTukangTotal);
        });
        wrap.appendChild(clone);
        recalcTukangTotal();
    };

    window.bpRemoveRowRepeat = function (btn) {
        var row = btn.closest('.repeat-row');
        var wrap = row ? row.parentElement : null;
        if (!row || !wrap) return;
        if (wrap.querySelectorAll('.repeat-row').length <= 1) {
            row.querySelectorAll('input').forEach(function (el) {
                if (el.type !== 'checkbox') el.value = '';
            });
        } else {
            row.remove();
        }
        recalcTukangTotal();
    };

    document.getElementById('btnOpenJurnalFoto')?.addEventListener('click', function () {
        document.getElementById('modalPullJurnalFoto')?.classList.add('open');
    });

    document.getElementById('selStrukToko')?.addEventListener('change', function () {
        var opt = this.options[this.selectedIndex];
        var nm = opt?.getAttribute('data-nama') || '';
        var inp = document.getElementById('inpStrukTokoNm');
        if (nm && inp) inp.value = nm;
    });

    /* Hitung total upah tukang realtime */
    function recalcTukangTotal() {
        var lbl = document.getElementById('lblTotUpahTukang');
        if (!lbl) return;
        var sum = 0;
        document.querySelectorAll('.tukang-row').forEach(function (r) {
            var h = parseFloat(r.querySelector('.tk-hari')?.value || '0') || 0;
            var u = parseInt(r.querySelector('.tk-upah')?.value || '0', 10) || 0;
            sum += Math.round(h * u);
        });
        lbl.textContent = 'Rp ' + sum.toLocaleString('id-ID');
    }
    document.querySelectorAll('.tk-hari, .tk-upah').forEach(function (el) {
        el.addEventListener('input', recalcTukangTotal);
    });
    recalcTukangTotal();

    /* Hitung lama SPPD realtime */
    function recalcLamaSppd() {
        var lbl = document.getElementById('lblLamaSppd');
        var t1 = document.getElementById('inpLmpTgl')?.value;
        var t2 = document.getElementById('inpLmpTglSelesai')?.value;
        if (!lbl || !t1 || !t2) return;
        var d1 = new Date(t1 + 'T00:00:00');
        var d2 = new Date(t2 + 'T00:00:00');
        var days = Math.floor((d2 - d1) / 86400000) + 1;
        lbl.textContent = 'Lama perjalanan: ' + (days >= 1 ? days : 1) + ' hari';
    }
    document.getElementById('inpLmpTgl')?.addEventListener('change', recalcLamaSppd);
    document.getElementById('inpLmpTglSelesai')?.addEventListener('change', recalcLamaSppd);
})();
</script>
