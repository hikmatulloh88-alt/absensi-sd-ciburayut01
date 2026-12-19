<?php
declare(strict_types=1);

/**
 * Tampilan Tab ?tab=bundel — Bundel 1-PDF (Mode Cepat & Mode Atur Manual 2 Panel,
 * Selipkan Teks/PDF/Gambar, Edit Cepat XSS-Safe, Auto-Save, Radar Anti-Salah,
 * serta Engine Penyusun 1-PDF Lokal pdf-lib + html2canvas + fallback pdf.min.js).
 */

bosp_pendukung_ensure_schema($koneksi);

$appRoot = dirname(__DIR__, 3);
$hasPdfLib = is_file($appRoot . '/assets/js/pdf-lib.min.js') && filesize($appRoot . '/assets/js/pdf-lib.min.js') > 1000;
$hasHtml2Canvas = is_file($appRoot . '/assets/js/html2canvas.min.js') && filesize($appRoot . '/assets/js/html2canvas.min.js') > 1000;
$pdfEngineReady = $hasPdfLib && $hasHtml2Canvas;

$limitInfo = bosp_pendukung_upload_limit_info();
$liburRows = bosp_pendukung_load_hari_libur($koneksi, $school_id, $tahun);
$radarWarnings = bosp_pendukung_radar_warnings($koneksi, $school_id, $tahun, $bulan, $sumber);
$candidates = bosp_pendukung_bundle_candidates($koneksi, $school_id, $tahun, $bulan, $sumber);

$statusBundel = bosp_pendukung_status_summary($koneksi, $school_id, $tahun, $bulan, $sumber, 'bundel');
bosp_pendukung_render_guide_strip('bundel', $statusBundel, [
    'Periksa kotak kuning <strong>Peringatan Sebelum Cetak (Radar Anti-Salah)</strong> — klik tombol aksinya bila ada bukti atau tanggal yang perlu diperbaiki.',
    'Gunakan <strong>Mode Cepat</strong> untuk langsung centang dokumen &amp; unduh 1 PDF, atau pilih <strong>Mode Atur Manual</strong> untuk menyusun urutan, menyelipkan PDF/scan nota, dan Edit Cepat.',
    'Klik <strong>Susun &amp; Unduh 1 PDF</strong> untuk menggabungkan seluruh berkas menjadi 1 file PDF lengkap dengan nomor <em>Halaman X dari Y</em>.',
]);

/* Muat daftar draft bundel milik sekolah pada TA aktif */
$bundleList = [];
$reqBundleId = max(0, (int)($_GET['id_bundle'] ?? 0));
$activeBundle = null;
try {
    $qb = @mysqli_query($koneksi, "SELECT * FROM bosp_spj_bundles WHERE $schWhere AND tahun = " . (int)$tahun . " ORDER BY updated_at DESC, id_bundle DESC");
    if ($qb) {
        while ($rb = mysqli_fetch_assoc($qb)) {
            $bundleList[] = $rb;
            if ($reqBundleId > 0 && (int)$rb['id_bundle'] === $reqBundleId) {
                $activeBundle = $rb;
            }
        }
    }
} catch (Throwable $ignored) {}

if (!$activeBundle && $bundleList) {
    foreach ($bundleList as $bl) {
        $blSrc = trim((string)($bl['sumber_dana'] ?? 'Semua'));
        $blSrcNorm = ($blSrc === '' || strcasecmp($blSrc, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($blSrc);
        if ((int)$bl['bulan'] === $bulan && strcasecmp($blSrcNorm, $sumber) === 0) {
            $activeBundle = $bl;
            break;
        }
    }
    if (!$activeBundle) {
        foreach ($bundleList as $bl) {
            $blSrc = trim((string)($bl['sumber_dana'] ?? 'Semua'));
            $blSrcNorm = ($blSrc === '' || strcasecmp($blSrc, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($blSrc);
            if (strcasecmp($blSrcNorm, $sumber) === 0) {
                $activeBundle = $bl;
                break;
            }
        }
    }
    if (!$activeBundle && $sumber === 'Semua') {
        $activeBundle = $bundleList[0];
    }
}

/* Jika belum ada draft sama sekali di TA aktif, buat 1 draft awal berisi komponen periode saat ini */
if (!$activeBundle) {
    $perLblDef = ($bulan > 0 ? (bosp_bulan_nama($bulan) . ' ') : '') . 'TA ' . $tahun;
    $jdlDef = "Bundel SPJ BOSP {$perLblDef}" . ($sumber !== 'Semua' ? " ({$sumber})" : '');
    $nowSql = date('Y-m-d H:i:s');
    $stNewB = mysqli_prepare($koneksi, "INSERT INTO bosp_spj_bundles (school_id, tahun, bulan, sumber_dana, judul, kertas, kualitas, page_numbers, skip_cover_number, auto_saved_at, created_by) VALUES (?, ?, ?, ?, ?, 'F4', 'standar', 1, 1, ?, ?)");
    if ($stNewB) {
        mysqli_stmt_bind_param($stNewB, 'iiisssi', $school_id, $tahun, $bulan, $sumber, $jdlDef, $nowSql, $uidBy);
        if (mysqli_stmt_execute($stNewB)) {
            $newBid = (int)mysqli_insert_id($koneksi);
            mysqli_stmt_close($stNewB);
            $stInsI = mysqli_prepare($koneksi, "INSERT INTO bosp_spj_bundle_items (school_id, id_bundle, urutan, tipe_item, ref_id, ref_meta, judul, aktif, page_count_est) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 1)");
            $u = 1;
            foreach ($candidates as $c) {
                if ($stInsI) {
                    $tp = (string)$c['tipe_item'];
                    $rf = (int)$c['ref_id'];
                    $rm = (string)$c['ref_meta'];
                    $jd = mb_substr((string)$c['judul'], 0, 255);
                    mysqli_stmt_bind_param($stInsI, 'iiisiss', $school_id, $newBid, $u, $tp, $rf, $rm, $jd);
                    @mysqli_stmt_execute($stInsI);
                    $u++;
                }
            }
            if ($stInsI) mysqli_stmt_close($stInsI);
            $qbRe = @mysqli_query($koneksi, "SELECT * FROM bosp_spj_bundles WHERE id_bundle=$newBid AND $schWhere LIMIT 1");
            if ($qbRe) {
                $activeBundle = mysqli_fetch_assoc($qbRe) ?: null;
                if ($activeBundle) $bundleList[] = $activeBundle;
            }
        } else {
            mysqli_stmt_close($stNewB);
        }
    }
}

$activeBundleId = (int)($activeBundle['id_bundle'] ?? 0);
$activeItems = [];
if ($activeBundleId > 0) {
    $qi = @mysqli_query($koneksi, "SELECT * FROM bosp_spj_bundle_items WHERE id_bundle=$activeBundleId AND $schWhere ORDER BY urutan ASC, id_item ASC");
    if ($qi) {
        while ($ri = mysqli_fetch_assoc($qi)) {
            $activeItems[] = [
                'id_item'         => (int)$ri['id_item'],
                'id_bundle'       => (int)$ri['id_bundle'],
                'urutan'          => (int)$ri['urutan'],
                'tipe_item'       => (string)$ri['tipe_item'],
                'ref_id'          => (int)($ri['ref_id'] ?? 0),
                'ref_meta'        => (string)($ri['ref_meta'] ?? ''),
                'judul'           => (string)$ri['judul'],
                'aktif'           => (int)$ri['aktif'],
                'has_override'    => !empty($ri['override_json']),
                'file_path'       => (string)($ri['file_path'] ?? ''),
                'images_per_page' => (int)($ri['images_per_page'] ?? 1),
                'page_count_est'  => max(1, (int)($ri['page_count_est'] ?? 1)),
            ];
        }
    }
}

$bJudul = (string)($activeBundle['judul'] ?? ("Bundel SPJ TA {$tahun}"));
$bKertas = (string)($activeBundle['kertas'] ?? 'F4');
$bKualitas = (string)($activeBundle['kualitas'] ?? 'standar');
$bPgNum = isset($activeBundle['page_numbers']) ? (int)$activeBundle['page_numbers'] : 1;
$bSkipCov = isset($activeBundle['skip_cover_number']) ? (int)$activeBundle['skip_cover_number'] : 1;
$bAutoSaved = !empty($activeBundle['auto_saved_at']) ? date('H:i', strtotime((string)$activeBundle['auto_saved_at'])) : date('H:i');

$modeUi = in_array(($_GET['mode'] ?? 'cepat'), ['cepat', 'manual'], true) ? (string)($_GET['mode'] ?? 'cepat') : 'cepat';
?>

<style>
.bd-two-col{display:grid;grid-template-columns:430px 1fr;gap:16px;align-items:start}
.bd-item-row{display:flex;align-items:center;gap:7px;padding:8px 10px;border:1.5px solid var(--play-row-border,#cbd5e1);border-radius:12px;background:var(--play-input-bg,#fff);cursor:pointer;transition:all .14s ease}
.bd-item-row.selected{border-color:#2563eb;box-shadow:0 0 0 2px rgba(37,99,235,.22)}
.bd-item-row.dragging{opacity:.45;border-style:dashed}
.bd-drag-handle{cursor:grab;font-size:15px;opacity:.55;padding:0 3px;user-select:none}
.bd-preview-stage{width:100%;height:720px;border:1px solid var(--play-row-border,#cbd5e1);border-radius:12px;overflow:hidden;background:#cbd5e1;position:relative}
.bd-preview-stage iframe{width:100%;height:100%;border:0;background:#e2e8f0}
.bd-edit-bar{display:none;flex-wrap:wrap;align-items:center;gap:6px;padding:8px 10px;border-radius:10px;background:#fef3c7;border:1px solid #f59e0b;color:#78350f;margin-bottom:8px;font-size:12px}
.bd-radar-box{border:1.5px solid rgba(245,158,11,.45);background:rgba(245,158,11,.08);border-radius:14px;padding:12px 16px;margin-bottom:14px}
.bd-radar-box.clean{border-color:rgba(16,185,129,.4);background:rgba(16,185,129,.07)}
.bd-rte-toolbar{display:flex;flex-wrap:wrap;gap:5px;margin-bottom:6px;padding:6px;border-radius:9px;background:rgba(148,163,184,.14)}
.bd-rte-area{min-height:175px;max-height:290px;overflow-y:auto;padding:10px 12px;border:1.5px solid var(--play-row-border,#cbd5e1);border-radius:10px;background:#fff;color:#0f172a;font-family:'Times New Roman',Times,serif;font-size:11pt;line-height:1.4}
@media (max-width:1120px){.bd-two-col{grid-template-columns:1fr}.bd-preview-stage{height:540px}}
</style>

<?php if (!$pdfEngineReady): ?>
<div class="bp-alert error" style="background:rgba(245,158,11,.15);color:#92400e;border:1px solid rgba(245,158,11,.4)">
  ⚠️ <strong>File penyusun PDF lokal belum terpasang di server</strong>
  (<?= !$hasPdfLib ? '<code>assets/js/pdf-lib.min.js</code> ' : ''; ?><?= !$hasHtml2Canvas ? '<code>assets/js/html2canvas.min.js</code>' : ''; ?> belum ada).
  Anda tetap dapat menyusun urutan halaman, memeriksa Radar Anti-Salah, Edit Cepat, serta mempratinjau lembar di bawah. Taruh file resmi ke folder <code>assets/js/</code> agar tombol <strong>Susun &amp; Unduh 1 PDF</strong> langsung aktif offline/online.
</div>
<?php endif; ?>

<!-- RADAR ANTI-SALAH (1 BANNER RINGKAS) -->
<section class="bd-radar-box <?= !$radarWarnings ? 'clean' : ''; ?>" id="secRadarAntiSalah" style="padding:9px 14px;border-radius:11px;margin-bottom:12px">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px">
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:13px">
      <?php if ($radarWarnings): ?>
        <strong>⚠️ Ada <?= count($radarWarnings); ?> hal perlu dicek</strong>
        <button type="button" class="bp-btn muted sm" style="padding:4px 10px" onclick="var b=document.getElementById('radarWarnBody');if(b)b.style.display=b.style.display==='none'?'block':'none';">Klik Lihat ▾</button>
      <?php else: ?>
        <strong>✅ Semua bukti &amp; tanggal aman — siap cetak</strong>
      <?php endif; ?>
    </div>
    <div style="display:flex;gap:6px;flex-wrap:wrap">
      <button type="button" class="bp-btn muted sm" style="padding:4px 10px" onclick="document.getElementById('modalHariLibur').classList.add('open')">📅 Hari Libur (<?= count($liburRows); ?>)</button>
    </div>
  </div>

  <?php if ($radarWarnings): ?>
    <div id="radarWarnBody" style="display:none;margin-top:8px">
      <div style="display:flex;flex-direction:column;gap:7px;max-height:240px;overflow-y:auto">
        <?php foreach ($radarWarnings as $w): ?>
          <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;padding:8px 11px;border-radius:10px;background:var(--play-input-bg,#fff);border:1px solid rgba(245,158,11,.35);font-size:12.5px">
            <div>
              <strong><?= bosp_h($w['judul']); ?></strong>
              <div style="font-size:11.5px;color:var(--play-muted,#64748b)"><?= bosp_h($w['detail']); ?></div>
            </div>
            <a class="bp-btn sm" href="<?= bosp_h($w['url']); ?>"><?= bosp_h($w['aksi']); ?></a>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</section>

<!-- BAR AKSI UTAMA BUNDEL 1-PDF (RINGKAS DI MODE CEPAT) -->
<section class="bp-card" style="padding:14px 16px">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px">
    <div>
      <strong style="font-size:15px" id="lblDraftSummary"><?= bosp_h($bJudul); ?></strong>
      <div style="font-size:12px;color:var(--play-muted,#64748b);margin-top:2px">
        Periode: <strong><?= bosp_h(bosp_nama_bulan($bulan)); ?> TA <?= $tahun; ?></strong>
        · <?= bosp_h(strcasecmp($sumber, 'Semua') === 0 ? 'Semua Sumber Dana' : $sumber); ?>
      </div>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
      <select class="bp-fc" id="selBundleKertas" title="Ukuran Kertas" style="width:auto;min-width:145px;font-weight:600">
        <option value="F4" <?= $bKertas === 'F4' ? 'selected' : ''; ?>>Kertas F4 (215×330mm)</option>
        <option value="A4" <?= $bKertas === 'A4' ? 'selected' : ''; ?>>Kertas A4 (210×297mm)</option>
      </select>
      <button type="button" class="bp-btn save" id="btnSusunUnduhPdf" style="padding:10px 18px;font-size:13.5px;font-weight:800<?= !$pdfEngineReady ? ';opacity:.6;cursor:not-allowed' : ''; ?>" <?= !$pdfEngineReady ? 'disabled' : ''; ?>>
        📚 Susun &amp; Unduh 1 PDF
      </button>
      <button type="button" class="bp-btn muted" id="btnModeManual" style="display:<?= $modeUi === 'cepat' ? 'inline-flex' : 'none'; ?>" onclick="window.bpSetBundelMode('manual')">
        🛠️ Atur Manual / Edit Halaman
      </button>
      <button type="button" class="bp-btn muted" id="btnModeCepat" style="display:<?= $modeUi === 'manual' ? 'inline-flex' : 'none'; ?>" onclick="window.bpSetBundelMode('cepat')">
        ⚡ Kembali ke Mode Cepat
      </button>
    </div>
  </div>
</section>

<!-- PENGATURAN LANJUTAN & SWITCH DRAFT (TERSEMBUNYI SAAT MODE CEPAT) -->
<section class="bp-card" id="secAturManualWrap" style="padding:14px 16px;display:<?= $modeUi === 'manual' ? 'block' : 'none'; ?>">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px">
    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
      <strong style="font-size:13.5px">📁 Draft Bundel:</strong>
      <select class="bp-fc" id="selSwitchDraft" style="width:270px;font-weight:700" onchange="if(this.value)window.location.href='?tab=bundel&tahun=<?= $tahun; ?>&bulan=<?= $bulan; ?><?= $sumberQs; ?>&mode=manual&id_bundle='+this.value;">
        <?php foreach ($bundleList as $bl):
            $blSrcLbl = trim((string)($bl['sumber_dana'] ?? 'Semua'));
            $blSrcTag = strcasecmp($blSrcLbl, 'Semua') === 0 ? 'Semua' : bosp_sumber_short_label($blSrcLbl);
        ?>
          <option value="<?= (int)$bl['id_bundle']; ?>" <?= (int)$bl['id_bundle'] === $activeBundleId ? 'selected' : ''; ?>>
            [<?= bosp_h($blSrcTag); ?>] <?= bosp_h($bl['judul']); ?> (<?= bosp_h($bl['kertas']); ?>)
          </option>
        <?php endforeach; ?>
      </select>
      <button type="button" class="bp-btn muted sm" onclick="document.getElementById('modalNewDraft').classList.add('open')">➕ Buat Draft Baru</button>
      <?php if (count($bundleList) > 1): ?>
        <form method="post" style="display:inline" onsubmit="return confirm('Hapus draft bundel ini? Data asli SPJ, Honor, Stok, dan Lampiran tidak ikut terhapus.');">
          <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
          <input type="hidden" name="aksi" value="bundel_delete_draft">
          <input type="hidden" name="active_tab" value="bundel">
          <input type="hidden" name="id_bundle" value="<?= $activeBundleId; ?>">
          <button type="submit" class="bp-btn danger" title="Hapus draft ini">🗑️</button>
        </form>
      <?php endif; ?>
    </div>

    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
      <span class="bp-pill ok" id="lblAutoSaveStatus">✓ Tersimpan otomatis pukul <?= bosp_h($bAutoSaved); ?></span>
      <button type="button" class="bp-btn muted sm" id="btnManualSaveDraft">💾 Simpan Draft</button>
    </div>
  </div>

  <div class="bp-row3" style="margin-bottom:0">
    <div class="bp-field" style="margin-bottom:0">
      <label>Judul Bundel SPJ</label>
      <input class="bp-fc" id="inpBundleJudul" value="<?= bosp_h($bJudul); ?>" placeholder="Mis: Bundel SPJ BOSP Reguler Nov 2026">
    </div>
    <div class="bp-field" style="margin-bottom:0">
      <label>Kualitas Hasil PDF</label>
      <select class="bp-fc" id="selBundleKualitas">
        <option value="standar" <?= $bKualitas === 'standar' ? 'selected' : ''; ?>>Standar — Cepat &amp; Ringan (Disarankan)</option>
        <option value="tajam" <?= $bKualitas === 'tajam' ? 'selected' : ''; ?>>Tajam — Resolusi Lebih Besar</option>
      </select>
    </div>
    <div style="display:flex;flex-direction:column;justify-content:center;gap:5px;padding-top:10px">
      <label style="display:flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;cursor:pointer">
        <input type="checkbox" id="chkPageNumbers" <?= $bPgNum ? 'checked' : ''; ?>>
        Pasang nomor halaman otomatis (<em>Halaman X dari Y</em>)
      </label>
      <label style="display:flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;cursor:pointer">
        <input type="checkbox" id="chkSkipCoverNum" <?= $bSkipCov ? 'checked' : ''; ?>>
        Jangan tampilkan nomor di halaman Cover (hal. 1)
      </label>
    </div>
  </div>
</section>

<!-- ==================== MODE 1: MODE CEPAT ==================== -->
<section class="bp-card" id="secModeCepat" style="display:<?= $modeUi === 'cepat' ? 'block' : 'none'; ?>">
  <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px">
    <div>
      <h2 style="margin:0 0 2px">✅ Pilih Dokumen untuk Digabung</h2>
      <p style="font-size:12.5px;color:var(--play-muted,#475569);margin:0">
        Centang dokumen yang dibutuhkan, lalu klik <strong>Susun &amp; Unduh 1 PDF</strong> di atas.
      </p>
    </div>
    <div style="display:flex;gap:6px">
      <button type="button" class="bp-btn muted sm" onclick="document.querySelectorAll('#gridModeCepat .mc-chk').forEach(function(c){c.checked=true;window.bpSyncCepatFromUi();})">✅ Centang Semua</button>
      <button type="button" class="bp-btn save" id="btnComposeFromCepat" <?= !$pdfEngineReady ? 'disabled style="opacity:.6;cursor:not-allowed"' : ''; ?>>📚 Susun &amp; Unduh 1 PDF</button>
    </div>
  </div>

  <div id="gridModeCepat" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:10px"></div>
</section>

<!-- ==================== MODE 2: MODE ATUR MANUAL (2 PANEL LAYAR) ==================== -->
<section id="secModeManual" style="display:<?= $modeUi === 'manual' ? 'block' : 'none'; ?>">
  <div class="bd-two-col">
    <!-- PANEL KIRI: DAFTAR & URUTAN HALAMAN -->
    <div class="bp-card" style="padding:14px">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:10px">
        <strong style="font-size:14px">📑 Urutan Halaman Bundel</strong>
        <button type="button" class="bp-btn muted sm" id="btnPullPeriodItems">🔄 Ambil Semua Periode Ini</button>
      </div>

      <div style="display:grid;grid-template-columns:1fr;gap:6px;margin-bottom:10px">
        <button type="button" class="bp-btn sm" style="background:linear-gradient(135deg,#0284c7,#2563eb)" onclick="document.getElementById('modalSelipkan').classList.add('open')">
          ➕ Selipkan Halaman / PDF Lain / Scan Nota
        </button>
      </div>

      <div id="bundelItemsList" style="display:flex;flex-direction:column;gap:7px;max-height:590px;overflow-y:auto"></div>
    </div>

    <!-- PANEL KANAN: PRATINJAU & EDIT CEPAT -->
    <div class="bp-card" style="padding:14px">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px">
        <div>
          <strong id="lblPreviewTitle" style="font-size:14px">Pratinjau Halaman</strong>
          <div id="lblPreviewSub" style="font-size:11.5px;color:var(--play-muted,#64748b)">Klik salah satu halaman di daftar kiri untuk melihat pratinjaunya.</div>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap">
          <button type="button" class="bp-btn sm" id="btnStartEditCepat" style="display:none;background:linear-gradient(135deg,#d97706,#f59e0b)">✏️ Edit Cepat Halaman Ini</button>
          <button type="button" class="bp-btn muted sm" id="btnResetOverride" style="display:none">↩️ Kembalikan ke Teks Asli</button>
          <a class="bp-btn print sm" id="lnkOpenRawPreview" href="#" style="display:none">🖨️ Buka Layar Cetak</a>
        </div>
      </div>

      <!-- Toolbar Edit Cepat -->
      <div class="bd-edit-bar" id="barEditCepat">
        <strong>Mode Edit Cepat:</strong>
        <button type="button" class="bp-btn muted sm" onclick="window.bpExecPreviewCmd('bold')"><b>B</b></button>
        <button type="button" class="bp-btn muted sm" onclick="window.bpExecPreviewCmd('italic')"><i>I</i></button>
        <button type="button" class="bp-btn muted sm" onclick="window.bpExecPreviewCmd('underline')"><u>U</u></button>
        <button type="button" class="bp-btn muted sm" onclick="window.bpExecPreviewCmd('insertUnorderedList')">• List</button>
        <button type="button" class="bp-btn save sm" id="btnSaveEditCepat">💾 Simpan Editan</button>
        <button type="button" class="bp-btn muted sm" id="btnCancelEditCepat">✖️ Batal</button>
        <small style="width:100%;font-size:11px">Perubahan hanya berlaku pada bundel ini (aman, tidak mengubah data BOSP asli).</small>
      </div>

      <div class="bd-preview-stage">
        <iframe id="bundelPreviewFrame" title="Pratinjau Halaman Bundel"></iframe>
      </div>
    </div>
  </div>
</section>

<!-- MODAL: SELIPKAN HALAMAN / PDF LUAR / GAMBAR SCAN -->
<div class="bp-modal-bg" id="modalSelipkan" role="dialog" aria-modal="true" aria-labelledby="ttlSelipkan">
  <div class="bp-modal" style="max-width:760px">
    <div class="bp-modal-hd">
      <strong id="ttlSelipkan">➕ Selipkan Halaman / PDF Lain / Gambar ke Bundel</strong>
      <button type="button" class="bp-btn muted sm" onclick="document.getElementById('modalSelipkan').classList.remove('open')">✕ Tutup</button>
    </div>
    <div class="bp-modal-bd">
      <div style="display:flex;gap:7px;flex-wrap:wrap;margin-bottom:14px">
        <button type="button" class="bp-tab active selip-tab" data-target="paneSelipTeks">📝 Halaman Teks Bebas</button>
        <button type="button" class="bp-tab selip-tab" data-target="paneSelipPdf">📎 Upload PDF Luar</button>
        <button type="button" class="bp-tab selip-tab" data-target="paneSelipImg">🖼️ Upload Gambar / Scan Nota</button>
      </div>

      <!-- 1. Teks Bebas -->
      <div id="paneSelipTeks" class="selip-pane">
        <div class="bp-field">
          <label>Judul Halaman *</label>
          <input class="bp-fc" id="inpCustomJudul" placeholder="Mis: Surat Keterangan Keterlambatan / Catatan Pengawas">
        </div>
        <div class="bp-field">
          <label>Isi Teks Halaman</label>
          <div class="bd-rte-toolbar">
            <button type="button" class="bp-btn muted sm" onclick="document.execCommand('bold',false,null)"><b>Bold</b></button>
            <button type="button" class="bp-btn muted sm" onclick="document.execCommand('italic',false,null)"><i>Italic</i></button>
            <button type="button" class="bp-btn muted sm" onclick="document.execCommand('underline',false,null)"><u>Underline</u></button>
            <button type="button" class="bp-btn muted sm" onclick="document.execCommand('insertUnorderedList',false,null)">• Daftar Poin</button>
            <button type="button" class="bp-btn muted sm" onclick="window.bpInsertSimpleTable()">⊞ Tambah Tabel 2×3</button>
          </div>
          <div class="bd-rte-area" id="rteCustomBody" contenteditable="true">
            <p>Dengan ini menerangkan bahwa ...</p>
          </div>
        </div>
        <div style="display:flex;gap:14px;flex-wrap:wrap;margin-bottom:12px">
          <label style="display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600;cursor:pointer">
            <input type="checkbox" id="chkCustomKop" checked> Sertakan Kop Sekolah Otomatis
          </label>
          <label style="display:flex;align-items:center;gap:6px;font-size:13px;font-weight:600;cursor:pointer">
            <input type="checkbox" id="chkCustomTtd" checked> Sertakan Tanda Tangan Kepsek &amp; Bendahara
          </label>
        </div>
        <button type="button" class="bp-btn save" id="btnAddCustomText">➕ Tambahkan Halaman Teks ke Bundel</button>
      </div>

      <!-- 2. Upload PDF Luar -->
      <div id="paneSelipPdf" class="selip-pane" style="display:none">
        <div class="bp-field">
          <label>Nama / Judul Dokumen PDF (Opsional)</label>
          <input class="bp-fc" id="inpPdfJudul" placeholder="Mis: Rekening Koran BJB / BKU ARKAS / NTPN Pajak / SK Ekskul">
        </div>
        <div class="bp-field">
          <label>Pilih File PDF (.pdf · Maks. ukuran unggah: <?= bosp_h($limitInfo['max_mb_label']); ?>)</label>
          <input class="bp-fc" type="file" id="inpPdfFile" accept="application/pdf,.pdf">
          <small id="lblPdfPageInfo" style="color:#2563eb;font-weight:600"></small>
        </div>
        <button type="button" class="bp-btn save" id="btnUploadPdfItem">📎 Unggah &amp; Selipkan PDF ke Bundel</button>
      </div>

      <!-- 3. Upload Scan / Gambar -->
      <div id="paneSelipImg" class="selip-pane" style="display:none">
        <div class="bp-row2">
          <div class="bp-field">
            <label>Judul Lampiran Gambar</label>
            <input class="bp-fc" id="inpImgJudul" value="Lampiran Scan Nota / Dokumen" placeholder="Mis: Scan Bukti Transfer Bank BJB">
          </div>
          <div class="bp-field">
            <label>Jumlah Gambar per Halaman</label>
            <select class="bp-fc" id="selImgPerPage">
              <option value="1">1 Gambar / Halaman (Besar &amp; Jelas)</option>
              <option value="2" selected>2 Gambar / Halaman (Seimbang)</option>
              <option value="4">4 Gambar / Halaman (Grid 2×2 Hemat)</option>
            </select>
          </div>
        </div>
        <div class="bp-field">
          <label>Keterangan Singkat di Bawah Gambar (Opsional)</label>
          <input class="bp-fc" id="inpImgCaption" placeholder="Mis: Bukti transfer / scan nota">
        </div>
        <div class="bp-field">
          <label>Pilih Gambar / Foto (Bisa pilih banyak sekaligus · Kompres otomatis maks. 1100px)</label>
          <input class="bp-fc" type="file" id="inpImgFiles" accept="image/jpeg,image/png,image/webp,image/*" multiple>
        </div>
        <button type="button" class="bp-btn save" id="btnUploadImgItem">🖼️ Unggah &amp; Selipkan Gambar ke Bundel</button>
      </div>
    </div>
  </div>
</div>

<!-- MODAL: BUAT DRAFT BARU -->
<div class="bp-modal-bg" id="modalNewDraft" role="dialog" aria-modal="true" aria-labelledby="ttlNewDraft">
  <div class="bp-modal" style="max-width:480px">
    <div class="bp-modal-hd">
      <strong id="ttlNewDraft">➕ Buat Draft Bundel SPJ Baru</strong>
      <button type="button" class="bp-btn muted sm" onclick="document.getElementById('modalNewDraft').classList.remove('open')">✕ Tutup</button>
    </div>
    <div class="bp-modal-bd">
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="bundel_create_draft">
        <input type="hidden" name="active_tab" value="bundel">
        <div class="bp-field">
          <label>Nama Draft Bundel *</label>
          <input class="bp-fc" name="judul" required placeholder="Mis: SPJ BOSP Kinerja November 2026">
        </div>
        <div class="bp-field">
          <label>Ukuran Kertas</label>
          <select class="bp-fc" name="kertas">
            <option value="F4">F4 / Folio (215×330mm)</option>
            <option value="A4">A4 (210×297mm)</option>
          </select>
        </div>
        <button type="submit" class="bp-btn save">💾 Buat Draft &amp; Isi Dokumen Periode</button>
      </form>
    </div>
  </div>
</div>

<!-- MODAL: ATUR HARI LIBUR NASIONAL -->
<div class="bp-modal-bg" id="modalHariLibur" role="dialog" aria-modal="true" aria-labelledby="ttlHariLibur">
  <div class="bp-modal" style="max-width:680px">
    <div class="bp-modal-hd">
      <div>
        <strong id="ttlHariLibur">📅 Daftar Hari Libur Nasional &amp; Tanggal Merah (TA <?= $tahun; ?>)</strong>
        <div style="font-size:12px;color:var(--play-muted,#64748b)">Tanggal merah tetap (1 Jan, 1 Mei, 1 Jun, 17 Agu, 25 Des) otomatis terisi. Tambahkan hari libur keagamaan / cuti bersama sesuai SKB 3 Menteri tahun berjalan.</div>
      </div>
      <button type="button" class="bp-btn muted sm" onclick="document.getElementById('modalHariLibur').classList.remove('open')">✕ Tutup</button>
    </div>
    <div class="bp-modal-bd">
      <form method="post" style="margin-bottom:14px">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="bundel_libur_save">
        <input type="hidden" name="active_tab" value="bundel">
        <div class="bp-row3" style="align-items:end">
          <div class="bp-field" style="margin-bottom:0"><label>Tanggal</label><input class="bp-fc" type="date" name="tanggal_libur" required></div>
          <div class="bp-field" style="margin-bottom:0"><label>Nama Hari Libur</label><input class="bp-fc" name="keterangan_libur" required placeholder="Mis: Idul Fitri / Nyepi"></div>
          <button type="submit" class="bp-btn save">+ Tambah Libur</button>
        </div>
      </form>

      <div class="bp-tbl-wrap" style="max-height:300px;overflow-y:auto">
        <table class="bp-tbl" style="font-size:12.5px">
          <thead><tr><th>Tanggal</th><th>Keterangan Hari Libur</th><th style="width:65px">Hapus</th></tr></thead>
          <tbody>
            <?php foreach ($liburRows as $lr): ?>
              <tr>
                <td style="white-space:nowrap"><?= bosp_h(bosp_tgl_indo((string)$lr['tanggal'])); ?></td>
                <td><?= bosp_h($lr['keterangan']); ?></td>
                <td>
                  <form method="post" onsubmit="return confirm('Hapus tanggal libur ini?');">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="bundel_libur_delete">
                    <input type="hidden" name="active_tab" value="bundel">
                    <input type="hidden" name="id_libur" value="<?= (int)$lr['id_libur']; ?>">
                    <button type="submit" class="bp-btn danger">🗑️</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- MODAL PROGRES PENYUSUNAN 1-PDF -->
<div class="bp-modal-bg" id="modalComposeProgress" role="dialog" aria-modal="true" aria-labelledby="ttlCompose">
  <div class="bp-modal" style="max-width:520px">
    <div class="bp-modal-hd">
      <strong id="ttlCompose">📚 Menyusun Bundel 1-PDF...</strong>
    </div>
    <div class="bp-modal-bd">
      <div id="lblComposeStatus" style="font-size:13.5px;font-weight:700;margin-bottom:8px">Menyiapkan dokumen...</div>
      <div style="height:12px;border-radius:999px;background:rgba(148,163,184,.25);overflow:hidden;margin-bottom:10px">
        <div id="barComposeProg" style="height:100%;width:0%;background:linear-gradient(90deg,#10b981,#2563eb);transition:width .2s ease"></div>
      </div>
      <div id="lblComposeDetail" style="font-size:12px;color:var(--play-muted,#64748b);margin-bottom:12px">Mohon tunggu, semua halaman sedang dirangkai rapi.</div>
      <div id="boxComposeFinish" style="display:none;margin-bottom:10px"></div>
      <div style="display:flex;justify-content:flex-end;gap:8px">
        <button type="button" class="bp-btn danger" id="btnCancelCompose">✖️ Batalkan</button>
        <button type="button" class="bp-btn save sm" id="btnCloseCompose" style="display:none" onclick="document.getElementById('modalComposeProgress').classList.remove('open')">✓ Selesai / Tutup</button>
      </div>
    </div>
  </div>
</div>

<?php if ($hasPdfLib): ?><script src="/absensi_sd/assets/js/pdf-lib.min.js"></script><?php endif; ?>
<?php if ($hasHtml2Canvas): ?><script src="/absensi_sd/assets/js/html2canvas.min.js"></script><?php endif; ?>

<script>
(function () {
    var CSRF_TOKEN = <?= json_encode(bosp_csrf_token()); ?>;
    var ID_BUNDLE = <?= (int)$activeBundleId; ?>;
    var TAHUN = <?= (int)$tahun; ?>;
    var BULAN = <?= (int)$bulan; ?>;
    var SUMBER = <?= json_encode($sumber); ?>;
    var ENGINE_READY = <?= $pdfEngineReady ? 'true' : 'false'; ?>;
    var items = <?= json_encode($activeItems, JSON_UNESCAPED_UNICODE); ?>;
    var selectedItemId = items.length ? items[0].id_item : 0;
    var autoSaveTimer = null;
    var composeCancelled = false;

    if (typeof pdfjsLib !== 'undefined' && pdfjsLib.GlobalWorkerOptions) {
        pdfjsLib.GlobalWorkerOptions.workerSrc = '/absensi_sd/assets/js/pdf.worker.min.js';
    }

    function escH(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
        });
    }

    function postAjax(endpoint, formData) {
        return fetch('?ajax=' + encodeURIComponent(endpoint), {
            method: 'POST',
            body: formData
        }).then(function (r) { return r.json(); });
    }

    function setAutoSaveLabel(txt, ok) {
        var el = document.getElementById('lblAutoSaveStatus');
        if (!el) return;
        el.textContent = txt;
        el.className = 'bp-pill ' + (ok === false ? 'warn' : 'ok');
    }

    function getSourceUrlForItem(it, forCompose) {
        var krt = document.getElementById('selBundleKertas')?.value || 'F4';
        var srcEnc = encodeURIComponent(SUMBER);
        if (!it) return '';
        if (it.has_override && it.tipe_item !== 'teks_kustom') {
            return '/absensi_sd/modules/bosp/pendukung/bundel_preview.php?id_item=' + it.id_item + '&kertas=' + krt;
        }
        switch (it.tipe_item) {
            case 'cover':
            case 'daftar_isi':
                return '/absensi_sd/modules/bosp/pendukung/bundel_preview.php?doc=' + encodeURIComponent(it.tipe_item) + '&id_bundle=' + ID_BUNDLE + '&kertas=' + krt + '&tahun=' + TAHUN + '&bulan=' + BULAN + '&sumber=' + srcEnc;
            case 'teks_kustom':
            case 'file_gambar':
                return '/absensi_sd/modules/bosp/pendukung/bundel_preview.php?id_item=' + it.id_item + '&kertas=' + krt;
            case 'file_pdf':
                return '/absensi_sd/modules/bosp/pendukung/aksi_bundel.php?serve_file=1&id_item=' + it.id_item;
            case 'laporan_bku':
                return '/absensi_sd/modules/bosp/cetak.php?doc=bundel_laporan&kertas=' + krt + '&tahun=' + TAHUN + '&bulan=' + BULAN + '&sumber=' + srcEnc;
            case 'bku_only':
                return '/absensi_sd/modules/bosp/cetak.php?doc=bku&kertas=' + krt + '&tahun=' + TAHUN + '&bulan=' + BULAN + '&sumber=' + srcEnc;
            case 'kas_k7c':
                return '/absensi_sd/modules/bosp/cetak.php?doc=kas&kertas=' + krt + '&tahun=' + TAHUN + '&bulan=' + BULAN + '&sumber=' + srcEnc;
            case 'sptjm':
                return '/absensi_sd/modules/bosp/cetak.php?doc=sptjm&kertas=' + krt + '&tahun=' + TAHUN + '&bulan=' + BULAN + '&sumber=' + srcEnc;
            case 'si':
                return '/absensi_sd/modules/bosp/cetak.php?doc=si&id=' + (it.ref_id || 0) + '&kertas=' + krt + '&tahun=' + TAHUN + '&sumber=' + srcEnc;
            case 'paket_spj':
                return '/absensi_sd/modules/bosp/cetak.php?doc=paket_spj&ids=' + encodeURIComponent(it.ref_meta || '') + '&kertas=' + krt + '&tahun=' + TAHUN + '&sumber=' + srcEnc;
            case 'kartu_stok':
                return '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=kartu_stok&kertas=' + krt + '&tahun=' + TAHUN + '&bulan=' + BULAN + '&sumber=' + srcEnc;
            case 'buku_pemakaian':
                return '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=buku_pemakaian&kertas=' + krt + '&tahun=' + TAHUN + '&bulan=' + BULAN + '&sumber=' + srcEnc;
            case 'ba_opname':
                return '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=ba_opname&id_opname=' + (it.ref_id || 0) + '&kertas=' + krt + '&tahun=' + TAHUN + '&bulan=' + BULAN + '&sumber=' + srcEnc;
            case 'kib_aset':
                return '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=kib_aset&kertas=' + krt + '&orient=landscape&tahun=' + TAHUN + '&sumber=' + srcEnc;
            case 'honor_nominatif':
                return '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=honor_nominatif&kertas=' + krt + '&tahun=' + TAHUN + '&bulan=' + BULAN + '&sumber=' + srcEnc;
            case 'honor_hadir':
                return '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=honor_hadir&kertas=' + krt + '&tahun=' + TAHUN + '&bulan=' + BULAN + '&sumber=' + srcEnc;
            case 'lampiran_foto':
                return '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=lampiran_foto&id_lampiran=' + (it.ref_id || 0) + '&kertas=' + krt + '&tahun=' + TAHUN + '&sumber=' + srcEnc;
            case 'lampiran_struk':
                return '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=lampiran_struk&kertas=' + krt + '&tahun=' + TAHUN + '&bulan=' + BULAN + '&sumber=' + srcEnc + '&layout=2';
            case 'rapat_paket':
                return '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=rapat_paket&id_lampiran=' + (it.ref_id || 0) + '&kertas=' + krt + '&tahun=' + TAHUN + '&sumber=' + srcEnc;
            case 'pemeliharaan_paket':
                return '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=pemeliharaan_paket&id_lampiran=' + (it.ref_id || 0) + '&kertas=' + krt + '&tahun=' + TAHUN + '&sumber=' + srcEnc;
            case 'sppd_paket':
                return '/absensi_sd/modules/bosp/pendukung/cetak_pendukung.php?doc=sppd_paket&id_lampiran=' + (it.ref_id || 0) + '&kertas=' + krt + '&tahun=' + TAHUN + '&sumber=' + srcEnc;
        }
        return '';
    }

    function iconForType(tp) {
        var map = {
            cover:'📕', daftar_isi:'📑', laporan_bku:'📒', bku_only:'📒', kas_k7c:'🏛️', sptjm:'📜',
            si:'💸', paket_spj:'🧾', kartu_stok:'📦', buku_pemakaian:'📋', ba_opname:'📊', kib_aset:'🏛️',
            honor_nominatif:'🎓', honor_hadir:'✍️', lampiran_foto:'📷', lampiran_struk:'🧾',
            rapat_paket:'🤝', pemeliharaan_paket:'🔨', sppd_paket:'🚗', teks_kustom:'📝', file_pdf:'📎', file_gambar:'🖼️'
        };
        return map[tp] || '📄';
    }

    /* Switch Mode Cepat vs Manual */
    window.bpSetBundelMode = function (mode) {
        var isManual = mode === 'manual';
        var wrap = document.getElementById('secAturManualWrap');
        if (wrap) wrap.style.display = isManual ? 'block' : 'none';
        var elCepat = document.getElementById('secModeCepat');
        if (elCepat) elCepat.style.display = isManual ? 'none' : 'block';
        var elManual = document.getElementById('secModeManual');
        if (elManual) elManual.style.display = isManual ? 'block' : 'none';
        var bCepat = document.getElementById('btnModeCepat');
        if (bCepat) bCepat.style.display = isManual ? 'inline-flex' : 'none';
        var bManual = document.getElementById('btnModeManual');
        if (bManual) bManual.style.display = isManual ? 'none' : 'inline-flex';
        if (isManual && selectedItemId) {
            loadItemPreview(selectedItemId);
        }
    };

    /* Auto-Save Debounce (~2s) */
    function saveBundleNow() {
        var fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        fd.append('id_bundle', String(ID_BUNDLE));
        fd.append('tahun', String(TAHUN));
        fd.append('bulan', String(BULAN));
        fd.append('sumber_dana', SUMBER);
        fd.append('judul', document.getElementById('inpBundleJudul')?.value || 'Bundel SPJ BOSP');
        fd.append('kertas', document.getElementById('selBundleKertas')?.value || 'F4');
        fd.append('kualitas', document.getElementById('selBundleKualitas')?.value || 'standar');
        if (document.getElementById('chkPageNumbers')?.checked) fd.append('page_numbers', '1');
        if (document.getElementById('chkSkipCoverNum')?.checked) fd.append('skip_cover_number', '1');
        fd.append('items_json', JSON.stringify(items));

        setAutoSaveLabel('⏳ Menyimpan...', false);
        return postAjax('bundel_autosave', fd).then(function (res) {
            if (res && res.ok) {
                ID_BUNDLE = res.id_bundle || ID_BUNDLE;
                if (Array.isArray(res.items)) items = res.items;
                setAutoSaveLabel('✓ Tersimpan otomatis pukul ' + (res.saved_at_hm || ''), true);
            } else {
                setAutoSaveLabel('⚠️ Gagal simpan otomatis', false);
            }
            return res;
        }).catch(function () {
            setAutoSaveLabel('⚠️ Gangguan jaringan saat menyimpan', false);
        });
    }

    function scheduleAutoSave() {
        setAutoSaveLabel('● Belum tersimpan...', false);
        if (autoSaveTimer) clearTimeout(autoSaveTimer);
        autoSaveTimer = setTimeout(saveBundleNow, 1800);
    }

    document.getElementById('btnManualSaveDraft')?.addEventListener('click', saveBundleNow);
    ['inpBundleJudul', 'selBundleKertas', 'selBundleKualitas', 'chkPageNumbers', 'chkSkipCoverNum'].forEach(function (id) {
        var el = document.getElementById(id);
        if (!el) return;
        el.addEventListener(id === 'inpBundleJudul' ? 'input' : 'change', function () {
            if (id === 'inpBundleJudul') {
                var sumEl = document.getElementById('lblDraftSummary');
                if (sumEl) sumEl.textContent = el.value.trim() || 'Bundel SPJ BOSP';
            }
            scheduleAutoSave();
            if (id === 'selBundleKertas' && selectedItemId) loadItemPreview(selectedItemId);
        });
    });

    /* Render Panel Mode Cepat & Panel Urutan Manual */
    function renderAllLists() {
        // 1. Mode Cepat Grid
        var grid = document.getElementById('gridModeCepat');
        if (grid) {
            if (!items.length) {
                grid.innerHTML = '<div style="padding:20px;grid-column:1/-1;text-align:center;color:#64748b">Belum ada item di bundel ini. Klik <strong>Mode Atur Manual → Ambil Semua Periode Ini</strong> atau buat draft baru.</div>';
            } else {
                grid.innerHTML = items.map(function (it, idx) {
                    return '<label style="display:flex;align-items:flex-start;gap:10px;padding:11px 13px;border:1.5px solid ' + (it.aktif ? '#2563eb' : 'var(--play-row-border,#cbd5e1)') + ';border-radius:13px;background:var(--play-input-bg,#fff);cursor:pointer;text-transform:none;font-weight:600;margin:0">'
                        + '<input type="checkbox" class="mc-chk" data-id="' + it.id_item + '" ' + (it.aktif ? 'checked' : '') + ' style="margin-top:3px">'
                        + '<div style="flex:1;min-width:0">'
                        + '  <div style="font-size:13px">' + iconForType(it.tipe_item) + ' ' + escH(it.judul) + '</div>'
                        + '  <small style="color:var(--play-muted,#64748b);font-weight:500">Urutan #' + (idx + 1) + (it.has_override ? ' · Sudah diedit' : '') + '</small>'
                        + '</div>'
                        + '</label>';
                }).join('');
                grid.querySelectorAll('.mc-chk').forEach(function (chk) {
                    chk.addEventListener('change', window.bpSyncCepatFromUi);
                });
            }
        }

        // 2. Panel Kiri Mode Manual
        var listEl = document.getElementById('bundelItemsList');
        if (listEl) {
            if (!items.length) {
                listEl.innerHTML = '<div style="padding:20px;text-align:center;color:#64748b">Daftar kosong. Klik <strong>Ambil Semua Periode Ini</strong> atau <strong>+ Selipkan Halaman</strong>.</div>';
            } else {
                listEl.innerHTML = items.map(function (it, idx) {
                    var isSel = it.id_item === selectedItemId;
                    return '<div class="bd-item-row' + (isSel ? ' selected' : '') + '" draggable="true" data-id="' + it.id_item + '" data-idx="' + idx + '">'
                        + '<span class="bd-drag-handle" title="Seret untuk urutkan">☰</span>'
                        + '<input type="checkbox" class="mn-chk" ' + (it.aktif ? 'checked' : '') + ' title="Sertakan dalam 1-PDF">'
                        + '<div class="mn-title-box" style="flex:1;min-width:0">'
                        + '  <div style="font-size:12.5px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' + iconForType(it.tipe_item) + ' ' + escH(it.judul) + '</div>'
                        + '  <div style="display:flex;gap:5px;align-items:center;margin-top:2px">'
                        + '    <small style="font-size:10.5px;color:#64748b">Hal. bag #' + (idx + 1) + '</small>'
                        + (it.has_override ? '<span class="bp-pill warn" style="font-size:9.5px;padding:1px 6px">Diedit</span>' : '')
                        + '  </div>'
                        + '</div>'
                        + '<button type="button" class="bp-btn muted sm btn-up" ' + (idx === 0 ? 'disabled' : '') + ' title="Geser naik">▲</button>'
                        + '<button type="button" class="bp-btn muted sm btn-dn" ' + (idx === items.length - 1 ? 'disabled' : '') + ' title="Geser turun">▼</button>'
                        + '<button type="button" class="bp-btn danger btn-del" title="Hapus dari bundel">🗑️</button>'
                        + '</div>';
                }).join('');

                var dragIdx = -1;
                listEl.querySelectorAll('.bd-item-row').forEach(function (rowEl) {
                    var idx = parseInt(rowEl.getAttribute('data-idx') || '0', 10);
                    var idItem = parseInt(rowEl.getAttribute('data-id') || '0', 10);

                    rowEl.querySelector('.mn-title-box')?.addEventListener('click', function () {
                        loadItemPreview(idItem);
                    });
                    rowEl.querySelector('.mn-chk')?.addEventListener('change', function (e) {
                        e.stopPropagation();
                        items[idx].aktif = this.checked ? 1 : 0;
                        renderAllLists();
                        scheduleAutoSave();
                    });
                    rowEl.querySelector('.btn-up')?.addEventListener('click', function (e) {
                        e.stopPropagation();
                        if (idx > 0) {
                            var tmp = items[idx - 1];
                            items[idx - 1] = items[idx];
                            items[idx] = tmp;
                            renderAllLists();
                            scheduleAutoSave();
                        }
                    });
                    rowEl.querySelector('.btn-dn')?.addEventListener('click', function (e) {
                        e.stopPropagation();
                        if (idx < items.length - 1) {
                            var tmp = items[idx + 1];
                            items[idx + 1] = items[idx];
                            items[idx] = tmp;
                            renderAllLists();
                            scheduleAutoSave();
                        }
                    });
                    rowEl.querySelector('.btn-del')?.addEventListener('click', function (e) {
                        e.stopPropagation();
                        if (!confirm('Hapus "' + items[idx].judul + '" dari bundel ini saja?\n\nData asli di menu Stok, Honor, Lampiran, maupun SPJ tidak ikut terhapus.')) return;
                        var fd = new FormData();
                        fd.append('csrf_token', CSRF_TOKEN);
                        fd.append('id_item', String(idItem));
                        postAjax('bundel_delete_item', fd).then(function (res) {
                            if (res && res.ok) {
                                items = res.items || [];
                                if (selectedItemId === idItem) {
                                    selectedItemId = items.length ? items[0].id_item : 0;
                                }
                                renderAllLists();
                                if (selectedItemId) loadItemPreview(selectedItemId);
                                setAutoSaveLabel('✓ Tersimpan otomatis pukul ' + (res.saved_at_hm || ''), true);
                            }
                        });
                    });

                    /* Drag & Drop */
                    rowEl.addEventListener('dragstart', function (e) {
                        dragIdx = idx;
                        this.classList.add('dragging');
                        e.dataTransfer.effectAllowed = 'move';
                    });
                    rowEl.addEventListener('dragend', function () {
                        this.classList.remove('dragging');
                    });
                    rowEl.addEventListener('dragover', function (e) {
                        e.preventDefault();
                    });
                    rowEl.addEventListener('drop', function (e) {
                        e.preventDefault();
                        var dropIdx = parseInt(this.getAttribute('data-idx') || '-1', 10);
                        if (dragIdx >= 0 && dropIdx >= 0 && dragIdx !== dropIdx) {
                            var moved = items.splice(dragIdx, 1)[0];
                            items.splice(dropIdx, 0, moved);
                            renderAllLists();
                            scheduleAutoSave();
                        }
                        dragIdx = -1;
                    });
                });
            }
        }
    }

    window.bpSyncCepatFromUi = function () {
        document.querySelectorAll('#gridModeCepat .mc-chk').forEach(function (chk) {
            var id = parseInt(chk.getAttribute('data-id') || '0', 10);
            var it = items.find(function (x) { return x.id_item === id; });
            if (it) it.aktif = chk.checked ? 1 : 0;
        });
        renderAllLists();
        scheduleAutoSave();
    };

    /* Preview & Edit Cepat */
    function loadItemPreview(idItem) {
        selectedItemId = idItem;
        renderAllLists();
        var it = items.find(function (x) { return x.id_item === idItem; });
        if (!it) return;

        document.getElementById('lblPreviewTitle').textContent = iconForType(it.tipe_item) + ' ' + it.judul;
        document.getElementById('lblPreviewSub').textContent = it.has_override
            ? 'Memakai teks hasil Edit Cepat pada bundel ini (data asli tetap utuh).'
            : 'Menampilkan dokumen asli secara langsung.';

        var isPdf = it.tipe_item === 'file_pdf';
        var btnEdit = document.getElementById('btnStartEditCepat');
        var btnReset = document.getElementById('btnResetOverride');
        var lnkRaw = document.getElementById('lnkOpenRawPreview');
        document.getElementById('barEditCepat').style.display = 'none';

        if (btnEdit) btnEdit.style.display = isPdf ? 'none' : 'inline-flex';
        if (btnReset) btnReset.style.display = (it.has_override && it.tipe_item !== 'teks_kustom') ? 'inline-flex' : 'none';

        var url = getSourceUrlForItem(it, false);
        if (lnkRaw) {
            lnkRaw.style.display = url ? 'inline-flex' : 'none';
            lnkRaw.href = url || '#';
        }
        var frame = document.getElementById('bundelPreviewFrame');
        if (frame && url) {
            frame.src = url + (url.indexOf('?') !== -1 ? '&' : '?') + '_t=' + Date.now();
        }
    }

    document.getElementById('btnStartEditCepat')?.addEventListener('click', function () {
        var frame = document.getElementById('bundelPreviewFrame');
        if (!frame || !frame.contentDocument) return;
        var sheets = frame.contentDocument.querySelectorAll('.bosp-sheet');
        if (!sheets.length) {
            alert('Halaman masih dimuat atau tidak mendukung edit langsung.');
            return;
        }
        sheets.forEach(function (sh) {
            sh.contentEditable = 'true';
            sh.style.outline = '2px dashed #f59e0b';
        });
        document.getElementById('barEditCepat').style.display = 'flex';
        sheets[0].focus();
    });

    window.bpExecPreviewCmd = function (cmd) {
        var frame = document.getElementById('bundelPreviewFrame');
        if (frame && frame.contentDocument) {
            frame.contentDocument.execCommand(cmd, false, null);
        }
    };

    document.getElementById('btnCancelEditCepat')?.addEventListener('click', function () {
        document.getElementById('barEditCepat').style.display = 'none';
        if (selectedItemId) loadItemPreview(selectedItemId);
    });

    document.getElementById('btnSaveEditCepat')?.addEventListener('click', function () {
        var frame = document.getElementById('bundelPreviewFrame');
        if (!frame || !frame.contentDocument || !selectedItemId) return;
        var host = frame.contentDocument.querySelector('.sheets-host');
        frame.contentDocument.querySelectorAll('.bosp-sheet').forEach(function (sh) {
            sh.removeAttribute('contenteditable');
            sh.style.outline = '';
        });
        var rawHtml = host ? host.innerHTML : frame.contentDocument.body.innerHTML;
        var fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        fd.append('id_item', String(selectedItemId));
        fd.append('html', rawHtml);

        postAjax('bundel_save_override', fd).then(function (res) {
            if (res && res.ok) {
                items = res.items || items;
                document.getElementById('barEditCepat').style.display = 'none';
                setAutoSaveLabel('✓ Edit Cepat tersimpan pukul ' + (res.saved_at_hm || ''), true);
                loadItemPreview(selectedItemId);
            } else {
                alert((res && res.error) || 'Gagal menyimpan editan.');
            }
        });
    });

    document.getElementById('btnResetOverride')?.addEventListener('click', function () {
        if (!selectedItemId || !confirm('Kembalikan halaman ini ke isi asli dari modul BOSP? Perubahan Edit Cepat pada halaman ini akan dihapus.')) return;
        var fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        fd.append('id_item', String(selectedItemId));
        postAjax('bundel_reset_override', fd).then(function (res) {
            if (res && res.ok) {
                items = res.items || items;
                setAutoSaveLabel('✓ Dikembalikan ke teks asli (' + (res.saved_at_hm || '') + ')', true);
                loadItemPreview(selectedItemId);
            }
        });
    });

    /* Ambil Semua Dokumen Periode Ini */
    document.getElementById('btnPullPeriodItems')?.addEventListener('click', function () {
        var btn = this;
        btn.disabled = true;
        var fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        fd.append('id_bundle', String(ID_BUNDLE));
        fd.append('tahun', String(TAHUN));
        fd.append('bulan', String(BULAN));
        fd.append('sumber_dana', SUMBER);
        fd.append('kertas', document.getElementById('selBundleKertas')?.value || 'F4');
        postAjax('bundel_pull_period', fd).then(function (res) {
            if (res && res.ok) {
                ID_BUNDLE = res.id_bundle || ID_BUNDLE;
                items = res.items || items;
                renderAllLists();
                if (!selectedItemId && items.length) loadItemPreview(items[0].id_item);
                alert(res.added > 0 ? ('Berhasil menambahkan ' + res.added + ' dokumen baru dari periode ini.') : 'Semua dokumen periode ini sudah masuk di daftar bundel.');
            }
        }).finally(function () { btn.disabled = false; });
    });

    /* Modal Selipkan Tab Switcher & Handlers */
    document.querySelectorAll('.selip-tab').forEach(function (t) {
        t.addEventListener('click', function () {
            document.querySelectorAll('.selip-tab').forEach(function (x) { x.classList.remove('active'); });
            document.querySelectorAll('.selip-pane').forEach(function (p) { p.style.display = 'none'; });
            this.classList.add('active');
            var tgt = document.getElementById(this.getAttribute('data-target'));
            if (tgt) tgt.style.display = 'block';
        });
    });

    window.bpInsertSimpleTable = function () {
        var html = '<table style="width:100%;border-collapse:collapse;margin:8px 0"><thead><tr><th>No</th><th>Uraian</th><th>Keterangan</th></tr></thead><tbody><tr><td>1</td><td>...</td><td>...</td></tr></tbody></table><p></p>';
        document.getElementById('rteCustomBody').focus();
        document.execCommand('insertHTML', false, html);
    };

    document.getElementById('btnAddCustomText')?.addEventListener('click', function () {
        var fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        fd.append('id_bundle', String(ID_BUNDLE));
        fd.append('tahun', String(TAHUN));
        fd.append('bulan', String(BULAN));
        fd.append('sumber_dana', SUMBER);
        fd.append('judul_halaman', document.getElementById('inpCustomJudul')?.value || 'Halaman Tambahan');
        fd.append('html_content', document.getElementById('rteCustomBody')?.innerHTML || '');
        if (document.getElementById('chkCustomKop')?.checked) fd.append('pakai_kop', '1');
        if (document.getElementById('chkCustomTtd')?.checked) fd.append('pakai_ttd', '1');

        postAjax('bundel_add_custom_text', fd).then(function (res) {
            if (res && res.ok) {
                items = res.items || items;
                document.getElementById('modalSelipkan').classList.remove('open');
                renderAllLists();
                if (res.new_item_id) loadItemPreview(res.new_item_id);
                setAutoSaveLabel('✓ Tersimpan otomatis pukul ' + (res.saved_at_hm || ''), true);
            } else {
                alert((res && res.error) || 'Gagal menambah halaman teks.');
            }
        });
    });

    /* Deteksi jumlah halaman PDF menggunakan PDF.js sebelum upload */
    var detectedPdfPages = 1;
    document.getElementById('inpPdfFile')?.addEventListener('change', function () {
        var f = this.files && this.files[0];
        var lbl = document.getElementById('lblPdfPageInfo');
        detectedPdfPages = 1;
        if (!f || typeof pdfjsLib === 'undefined') {
            if (lbl) lbl.textContent = '';
            return;
        }
        var fr = new FileReader();
        fr.onload = function () {
            pdfjsLib.getDocument({ data: new Uint8Array(fr.result) }).promise.then(function (pdf) {
                detectedPdfPages = pdf.numPages || 1;
                if (lbl) lbl.textContent = '✓ Terdeteksi ' + detectedPdfPages + ' halaman PDF.';
            }).catch(function () {
                if (lbl) lbl.textContent = 'ℹ️ PDF dipilih (jumlah halaman akan dibaca saat penyusunan).';
            });
        };
        fr.readAsArrayBuffer(f);
    });

    document.getElementById('btnUploadPdfItem')?.addEventListener('click', function () {
        var fInp = document.getElementById('inpPdfFile');
        if (!fInp || !fInp.files || !fInp.files[0]) {
            alert('Pilih berkas PDF terlebih dahulu.');
            return;
        }
        var btn = this;
        btn.disabled = true;
        var fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        fd.append('id_bundle', String(ID_BUNDLE));
        fd.append('tahun', String(TAHUN));
        fd.append('bulan', String(BULAN));
        fd.append('sumber_dana', SUMBER);
        fd.append('judul_pdf', document.getElementById('inpPdfJudul')?.value || '');
        fd.append('page_count_est', String(detectedPdfPages));
        fd.append('pdf_file', fInp.files[0]);

        postAjax('bundel_upload_pdf', fd).then(function (res) {
            if (res && res.ok) {
                items = res.items || items;
                document.getElementById('modalSelipkan').classList.remove('open');
                fInp.value = '';
                renderAllLists();
                if (res.new_item_id) loadItemPreview(res.new_item_id);
                setAutoSaveLabel('✓ Tersimpan otomatis pukul ' + (res.saved_at_hm || ''), true);
            } else {
                alert((res && res.error) || 'Gagal mengunggah PDF.');
            }
        }).finally(function () { btn.disabled = false; });
    });

    document.getElementById('btnUploadImgItem')?.addEventListener('click', function () {
        var iInp = document.getElementById('inpImgFiles');
        if (!iInp || !iInp.files || !iInp.files.length) {
            alert('Pilih minimal 1 file gambar JPG/PNG/WEBP.');
            return;
        }
        var btn = this;
        btn.disabled = true;
        var fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        fd.append('id_bundle', String(ID_BUNDLE));
        fd.append('tahun', String(TAHUN));
        fd.append('bulan', String(BULAN));
        fd.append('sumber_dana', SUMBER);
        fd.append('judul_gambar', document.getElementById('inpImgJudul')?.value || 'Lampiran Gambar');
        fd.append('caption_gambar', document.getElementById('inpImgCaption')?.value || '');
        fd.append('images_per_page', document.getElementById('selImgPerPage')?.value || '2');
        for (var k = 0; k < iInp.files.length; k++) {
            fd.append('img_files[]', iInp.files[k]);
        }

        postAjax('bundel_upload_images', fd).then(function (res) {
            if (res && res.ok) {
                items = res.items || items;
                document.getElementById('modalSelipkan').classList.remove('open');
                iInp.value = '';
                renderAllLists();
                if (res.new_item_id) loadItemPreview(res.new_item_id);
                setAutoSaveLabel('✓ Tersimpan otomatis pukul ' + (res.saved_at_hm || ''), true);
            } else {
                alert((res && res.error) || 'Gagal mengunggah gambar.');
            }
        }).finally(function () { btn.disabled = false; });
    });

    /* ================= ENGINE PENYUSUN 1-PDF (ANTI-BLANK & ANTI-HANG) ================= */
    function loadUrlIntoOffscreenFrame(iframe, url) {
        return new Promise(function (resolve, reject) {
            var done = false;
            var timer = setTimeout(function () {
                if (!done) { done = true; reject(new Error('Timeout memuat pratinjau halaman.')); }
            }, 15000);
            iframe.onload = function () {
                if (done) return;
                var doc = iframe.contentDocument;
                var win = iframe.contentWindow;
                var waitImgs = Array.from((doc && doc.images) || []).map(function (img) {
                    if (img.complete) return Promise.resolve();
                    return new Promise(function (resImg) {
                        var t = setTimeout(resImg, 5000);
                        img.addEventListener('load', function () { clearTimeout(t); resImg(); }, { once: true });
                        img.addEventListener('error', function () { clearTimeout(t); resImg(); }, { once: true });
                    });
                });
                var waitFonts = (doc && doc.fonts && doc.fonts.ready) ? doc.fonts.ready.catch(function () {}) : Promise.resolve();
                Promise.all([waitFonts, Promise.all(waitImgs)]).then(function () {
                    setTimeout(function () {
                        if (!done) {
                            done = true;
                            clearTimeout(timer);
                            resolve({ doc: doc, win: win });
                        }
                    }, 120);
                });
            };
            iframe.src = url + (url.indexOf('?') !== -1 ? '&' : '?') + '_cmp=' + Date.now();
        });
    }

    function addPageNumberOverlay(page, text, font) {
        var sz = page.getSize();
        var rot = ((page.getRotation().angle || 0) % 360 + 360) % 360;
        var fontSize = 8.5;
        var txtW = font.widthOfTextAtSize(text, fontSize);
        var boxW = txtW + 12;
        var boxH = 14;
        var margin = 16;

        if (rot === 0) {
            page.drawRectangle({ x: sz.width - margin - boxW, y: margin - 3, width: boxW, height: boxH, color: PDFLib.rgb(1, 1, 1), opacity: 0.88 });
            page.drawText(text, { x: sz.width - margin - boxW + 6, y: margin + 1, size: fontSize, font: font, color: PDFLib.rgb(0.12, 0.16, 0.23) });
        } else if (rot === 90) {
            page.drawRectangle({ x: sz.width - margin - 3, y: margin, width: boxH, height: boxW, color: PDFLib.rgb(1, 1, 1), opacity: 0.88 });
            page.drawText(text, { x: sz.width - margin + 7, y: margin + 6, size: fontSize, font: font, rotate: PDFLib.degrees(90), color: PDFLib.rgb(0.12, 0.16, 0.23) });
        } else if (rot === 180) {
            page.drawRectangle({ x: margin, y: sz.height - margin - boxH + 3, width: boxW, height: boxH, color: PDFLib.rgb(1, 1, 1), opacity: 0.88 });
            page.drawText(text, { x: margin + boxW - 6, y: sz.height - margin - 3, size: fontSize, font: font, rotate: PDFLib.degrees(180), color: PDFLib.rgb(0.12, 0.16, 0.23) });
        } else if (rot === 270) {
            page.drawRectangle({ x: margin - 10, y: sz.height - margin - boxW, width: boxH, height: boxW, color: PDFLib.rgb(1, 1, 1), opacity: 0.88 });
            page.drawText(text, { x: margin - 3, y: sz.height - margin - 6, size: fontSize, font: font, rotate: PDFLib.degrees(270), color: PDFLib.rgb(0.12, 0.16, 0.23) });
        }
    }

    async function runCompose1Pdf() {
        if (!ENGINE_READY || typeof PDFLib === 'undefined' || typeof html2canvas === 'undefined') {
            alert('Library penyusun PDF (assets/js/pdf-lib.min.js dan html2canvas.min.js) belum terpasang di server.');
            return;
        }
        var activeList = items.filter(function (x) { return Number(x.aktif) === 1; });
        if (!activeList.length) {
            alert('Centang minimal 1 dokumen/halaman untuk disusun ke PDF.');
            return;
        }

        await saveBundleNow();
        composeCancelled = false;

        var modal = document.getElementById('modalComposeProgress');
        var lblSt = document.getElementById('lblComposeStatus');
        var lblDt = document.getElementById('lblComposeDetail');
        var bar = document.getElementById('barComposeProg');
        var boxFin = document.getElementById('boxComposeFinish');
        var btnCan = document.getElementById('btnCancelCompose');
        var btnCls = document.getElementById('btnCloseCompose');

        boxFin.style.display = 'none';
        boxFin.innerHTML = '';
        btnCan.style.display = 'inline-flex';
        btnCls.style.display = 'none';
        bar.style.width = '2%';
        lblSt.textContent = 'Memulai penyusunan 1-PDF...';
        lblDt.textContent = 'Total ' + activeList.length + ' bagian dipilih.';
        modal.classList.add('open');

        var kertas = document.getElementById('selBundleKertas')?.value || 'F4';
        var kualitas = document.getElementById('selBundleKualitas')?.value || 'standar';
        var htmlScale = kualitas === 'tajam' ? 2 : 1.5;
        var jpgQ = kualitas === 'tajam' ? 0.88 : 0.82;
        var wantPgNum = Boolean(document.getElementById('chkPageNumbers')?.checked);
        var skipCover = Boolean(document.getElementById('chkSkipCoverNum')?.checked);

        var PT_F4 = [609.45, 935.43];
        var PT_A4 = [595.28, 841.89];
        var baseDim = kertas === 'F4' ? PT_F4 : PT_A4;

        var offIframe = document.createElement('iframe');
        offIframe.style.cssText = 'position:fixed;left:-9999px;top:0;width:1300px;height:1850px;border:0;background:#fff;visibility:visible;';
        document.body.appendChild(offIframe);

        var warningsLog = [];
        try {
            var mergedPdf = await PDFLib.PDFDocument.create();

            for (var i = 0; i < activeList.length; i++) {
                if (composeCancelled) break;
                var it = activeList[i];
                var pct = Math.max(5, Math.round((i / activeList.length) * 85));
                bar.style.width = pct + '%';
                lblSt.textContent = 'Menyusun bagian ' + (i + 1) + ' dari ' + activeList.length + '...';
                lblDt.textContent = it.judul;

                var srcUrl = getSourceUrlForItem(it, true);
                if (!srcUrl) continue;

                if (it.tipe_item === 'file_pdf') {
                    try {
                        var resp = await fetch(srcUrl);
                        if (!resp.ok) throw new Error('HTTP ' + resp.status);
                        var bytes = await resp.arrayBuffer();
                        try {
                            var extDoc = await PDFLib.PDFDocument.load(bytes);
                            var copied = await mergedPdf.copyPages(extDoc, extDoc.getPageIndices());
                            copied.forEach(function (cp) { mergedPdf.addPage(cp); });
                        } catch (loadErr) {
                            // Fallback ke pdf.min.js bila PDF terkompresi XRef khusus
                            if (typeof pdfjsLib === 'undefined') throw loadErr;
                            var pdfJsDoc = await pdfjsLib.getDocument({ data: new Uint8Array(bytes) }).promise;
                            for (var pIdx = 1; pIdx <= pdfJsDoc.numPages; pIdx++) {
                                if (composeCancelled) break;
                                var pg = await pdfJsDoc.getPage(pIdx);
                                var vp = pg.getViewport({ scale: htmlScale });
                                var cnv = document.createElement('canvas');
                                cnv.width = Math.round(vp.width);
                                cnv.height = Math.round(vp.height);
                                await pg.render({ canvasContext: cnv.getContext('2d'), viewport: vp }).promise;
                                var dataUrlPdf = cnv.toDataURL('image/jpeg', jpgQ);
                                var jpgEmb = await mergedPdf.embedJpg(dataUrlPdf);
                                var isLandPdf = vp.width > vp.height * 1.05;
                                var pSize = isLandPdf ? [baseDim[1], baseDim[0]] : [baseDim[0], baseDim[1]];
                                var fitRatio = Math.min(pSize[0] / vp.width, pSize[1] / vp.height);
                                var dW = vp.width * fitRatio;
                                var dH = vp.height * fitRatio;
                                var newPg = mergedPdf.addPage(pSize);
                                newPg.drawImage(jpgEmb, { x: (pSize[0] - dW) / 2, y: pSize[1] - dH, width: dW, height: dH });
                                cnv.width = 0; cnv.height = 0;
                            }
                        }
                    } catch (pdfErr) {
                        warningsLog.push('PDF "' + it.judul + '" dilewati karena terenkripsi atau rusak (' + pdfErr.message + ').');
                    }
                    continue;
                }

                // Dokumen HTML (.bosp-sheet)
                try {
                    var loaded = await loadUrlIntoOffscreenFrame(offIframe, srcUrl);
                    var doc = loaded.doc;
                    var sheets = Array.from(doc.querySelectorAll('.bosp-sheet'));
                    if (!sheets.length && doc.body) sheets = [doc.body];

                    for (var sIdx = 0; sIdx < sheets.length; sIdx++) {
                        if (composeCancelled) break;
                        var shEl = sheets[sIdx];
                        var rect = shEl.getBoundingClientRect();
                        var isLand = rect.width > rect.height * 1.05;
                        var targetDim = isLand ? [baseDim[1], baseDim[0]] : [baseDim[0], baseDim[1]];

                        lblDt.textContent = it.judul + (sheets.length > 1 ? (' (Lembar ' + (sIdx + 1) + '/' + sheets.length + ')') : '');
                        var cnv = await html2canvas(shEl, {
                            scale: htmlScale,
                            useCORS: true,
                            allowTaint: false,
                            backgroundColor: '#ffffff',
                            logging: false
                        });
                        var imgData = cnv.toDataURL('image/jpeg', jpgQ);
                        var jpg = await mergedPdf.embedJpg(imgData);
                        var ratio = Math.min(targetDim[0] / cnv.width, targetDim[1] / cnv.height);
                        var drawW = cnv.width * ratio;
                        var drawH = cnv.height * ratio;
                        var outPage = mergedPdf.addPage(targetDim);
                        outPage.drawImage(jpg, { x: (targetDim[0] - drawW) / 2, y: targetDim[1] - drawH, width: drawW, height: drawH });
                        cnv.width = 0;
                        cnv.height = 0;
                        await new Promise(function (r) { setTimeout(r, 12); });
                    }
                } catch (htmlErr) {
                    warningsLog.push('Bagian "' + it.judul + '" gagal dirender (' + htmlErr.message + ').');
                }
            }

            if (composeCancelled) {
                lblSt.textContent = 'Penyusunan PDF dibatalkan.';
                lblDt.textContent = '';
                btnCan.style.display = 'none';
                btnCls.style.display = 'inline-flex';
                return;
            }

            var pages = mergedPdf.getPages();
            var totalPages = pages.length;
            if (totalPages === 0) {
                throw new Error('Tidak ada halaman valid yang berhasil disusun.');
            }

            if (wantPgNum) {
                bar.style.width = '92%';
                lblSt.textContent = 'Memasang nomor halaman (Halaman 1 dari ' + totalPages + ')...';
                var helvFont = await mergedPdf.embedFont(PDFLib.StandardFonts.Helvetica);
                for (var pi = 0; pi < totalPages; pi++) {
                    if (skipCover && pi === 0) continue;
                    addPageNumberOverlay(pages[pi], 'Halaman ' + (pi + 1) + ' dari ' + totalPages, helvFont);
                }
            }

            bar.style.width = '97%';
            lblSt.textContent = 'Menyimpan file 1-PDF utuh...';
            var finalBytes = await mergedPdf.save();
            var blob = new Blob([finalBytes], { type: 'application/pdf' });
            var blobUrl = URL.createObjectURL(blob);
            var safeTitle = (document.getElementById('inpBundleJudul')?.value || 'Bundel-SPJ-BOSP')
                .replace(/[^A-Za-z0-9_\- ]+/g, '').trim().replace(/\s+/g, '_') || 'Bundel_SPJ_BOSP';

            var a = document.createElement('a');
            a.href = blobUrl;
            a.download = safeTitle + '_' + kertas + '.pdf';
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(function () { URL.revokeObjectURL(blobUrl); }, 5000);

            bar.style.width = '100%';
            lblSt.textContent = '✓ Selesai! File 1-PDF Berhasil Diunduh';
            var sizeMb = (finalBytes.byteLength / (1024 * 1024)).toFixed(2);
            lblDt.textContent = 'Total ' + totalPages + ' halaman (' + kertas + ') · Ukuran file ' + sizeMb + ' MB.';
            if (warningsLog.length) {
                boxFin.style.display = 'block';
                boxFin.className = 'bp-alert error';
                boxFin.innerHTML = '<strong>Catatan:</strong><ul style="margin:4px 0 0 18px">' + warningsLog.map(function (w) { return '<li>' + escH(w) + '</li>'; }).join('') + '</ul>';
            }
            btnCan.style.display = 'none';
            btnCls.style.display = 'inline-flex';
        } catch (err) {
            lblSt.textContent = '⚠️ Penyusunan PDF Terhenti';
            lblDt.textContent = err && err.message ? err.message : 'Terjadi kendala pada browser saat menyusun PDF.';
            btnCan.style.display = 'none';
            btnCls.style.display = 'inline-flex';
        } finally {
            if (offIframe && offIframe.parentNode) offIframe.parentNode.removeChild(offIframe);
        }
    }

    document.getElementById('btnCancelCompose')?.addEventListener('click', function () {
        composeCancelled = true;
    });
    document.getElementById('btnSusunUnduhPdf')?.addEventListener('click', runCompose1Pdf);
    document.getElementById('btnComposeFromCepat')?.addEventListener('click', runCompose1Pdf);

    /* Init UI */
    renderAllLists();
    if (selectedItemId && document.getElementById('secModeManual').style.display !== 'none') {
        loadItemPreview(selectedItemId);
    }
})();
</script>
