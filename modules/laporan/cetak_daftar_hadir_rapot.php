<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/tahun_ajaran.php';
require_once __DIR__ . '/../../config/guru_access.php';
require_once __DIR__ . '/../../includes/ui_helper.php';
require_once __DIR__ . '/../surat/_helper.php';

$school_id = function_exists('current_school_id') ? (int)current_school_id() : 1;
$school_ctx = function_exists('app_current_school')
    ? app_current_school($koneksi)
    : ['nama_sekolah' => 'SDN CIBURAYUT 01', 'nama_aplikasi' => 'SICIBU'];
surat_ensure_schema($koneksi);
$kop = surat_get_kop($koneksi, $school_id, $school_ctx);

$menu_aktif = 'daftar_hadir_rapot';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Daftar Hadir Pengambilan Rapor Per Kelas';

$h = static fn($v): string => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$schWhere = static function (string $alias) use ($school_id): string {
    $col = $alias !== '' ? ($alias . '.school_id') : 'school_id';
    return $school_id <= 1 ? "($col = 1 OR $col IS NULL OR $col = 0)" : "$col = " . (int)$school_id;
};

/* Tahun pelajaran */
$tahun_list = function_exists('ta_daftar') ? ta_daftar($koneksi) : [];
$id_tahun = (int)($_GET['id_tahun_ajaran'] ?? 0);
if ($id_tahun <= 0) {
    $ta_now = function_exists('ta_aktif') ? ta_aktif($koneksi) : null;
    $id_tahun = (int)($ta_now['id_tahun_ajaran'] ?? 0);
}
if ($id_tahun <= 0 && $tahun_list) {
    $id_tahun = (int)$tahun_list[0]['id_tahun_ajaran'];
}
$periode = null;
foreach ($tahun_list as $t) {
    if ((int)$t['id_tahun_ajaran'] === $id_tahun) {
        $periode = $t;
        break;
    }
}
$ta_label = trim((string)($periode['tahun_ajaran'] ?? date('Y') . '/' . ((int)date('Y') + 1)));
$sem_label = trim((string)($periode['semester'] ?? 'Ganjil'));

/* Filter kegiatan, kelas, orang tua, tanggal, kertas, margin */
$kegiatan_presets = [
    'auto'   => 'Otomatis sesuai Semester Aktif (' . ($sem_label ?: 'Ganjil') . ')',
    'ganjil' => 'Pembagian Rapor Semester Ganjil (Gasal)',
    'genap'  => 'Pembagian Rapor Semester Genap / Kenaikan Kelas',
    'pts'    => 'Pembagian Rapor Tengah Semester (STS / PTS)',
    'custom' => 'Tulis Judul Kegiatan Sendiri...',
];
$kegiatan_mode = trim((string)($_GET['kegiatan'] ?? 'auto'));
if (!isset($kegiatan_presets[$kegiatan_mode])) {
    $kegiatan_mode = 'auto';
}
$custom_judul = trim((string)($_GET['judul_kegiatan'] ?? ''));

$subJudulKegiatan = '';
if ($kegiatan_mode === 'ganjil') {
    $subJudulKegiatan = 'SEMESTER GANJIL · TAHUN PELAJARAN ' . $ta_label;
} elseif ($kegiatan_mode === 'genap') {
    $subJudulKegiatan = 'SEMESTER GENAP (KENAIKAN KELAS) · TAHUN PELAJARAN ' . $ta_label;
} elseif ($kegiatan_mode === 'pts') {
    $subJudulKegiatan = 'TENGAH SEMESTER (' . strtoupper($sem_label ?: 'GANJIL') . ') · TAHUN PELAJARAN ' . $ta_label;
} elseif ($kegiatan_mode === 'custom' && $custom_judul !== '') {
    $subJudulKegiatan = strtoupper($custom_judul) . ' · TAHUN PELAJARAN ' . $ta_label;
} else {
    $subJudulKegiatan = 'SEMESTER ' . strtoupper($sem_label ?: 'GANJIL') . ' · TAHUN PELAJARAN ' . $ta_label;
}

$ortu_mode = ($_GET['ortu'] ?? 'auto') === 'kosong' ? 'kosong' : 'auto';
$kertas = ($_GET['kertas'] ?? 'F4') === 'A4' ? 'A4' : 'F4';
$margin_mode = ($_GET['margin'] ?? 'normal') === 'rapat' ? 'rapat' : 'normal';
$tgl_cetak = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_cetak)) {
    $tgl_cetak = date('Y-m-d');
}
$tgl_indo = surat_tgl_indo($tgl_cetak);
$hari_indo = surat_hari_indo($tgl_cetak);

$marginCss = $margin_mode === 'rapat' ? '8mm 10mm 8mm 10mm' : '12mm 14mm 12mm 14mm';
$paperWidth = $kertas === 'F4' ? '215mm' : '210mm';
$paperMinHeight = $kertas === 'F4' ? '330mm' : '297mm';
$pageSizeCss = $kertas === 'F4' ? '215mm 330mm' : 'A4 portrait';

/* Daftar kelas aktif + wali kelas */
$kelas_list = [];
$kelas_by_id = [];
$guruScope = guru_scope_sql($koneksi, 'k', 'id_kelas');
try {
    $sch_k = $schWhere('k');
    $qk = @mysqli_query(
        $koneksi,
        "SELECT k.id_kelas, k.nama_kelas, k.tingkat, g.nama AS nama_wali, g.nip AS nip_wali
         FROM kelas k
         LEFT JOIN guru g ON g.id_guru = k.id_wali_kelas
         WHERE k.status = 'Aktif' AND $sch_k $guruScope
         ORDER BY k.tingkat ASC, k.nama_kelas ASC"
    );
    if ($qk) {
        while ($rk = mysqli_fetch_assoc($qk)) {
            $kid = (int)$rk['id_kelas'];
            $rk['label'] = function_exists('sicibu_format_kelas') ? sicibu_format_kelas((string)$rk['nama_kelas']) : (string)$rk['nama_kelas'];
            $kelas_list[] = $rk;
            $kelas_by_id[$kid] = $rk;
        }
    }
} catch (Throwable $e) {
    error_log('[cetak_daftar_hadir_rapot kelas] ' . $e->getMessage());
}

$filter_id_kelas = max(0, (int)($_GET['id_kelas'] ?? 0));
if ($filter_id_kelas > 0 && !isset($kelas_by_id[$filter_id_kelas])) {
    $filter_id_kelas = 0;
}

/* Deteksi kolom orang tua yang tersedia secara aman */
$siswa_cols = [];
try {
    $qc = @mysqli_query($koneksi, "SHOW COLUMNS FROM siswa");
    if ($qc) while ($c = mysqli_fetch_assoc($qc)) $siswa_cols[$c['Field']] = true;
} catch (Throwable $ignored) {}

$selFields = ['s.id_siswa', 's.nama_siswa', 's.id_kelas'];
foreach (['nis', 'nisn', 'jenis_kelamin', 'nama_ayah', 'nama_ibu', 'nama_wali'] as $optCol) {
    if (isset($siswa_cols[$optCol])) $selFields[] = 's.' . $optCol;
}

$groups = [];
foreach ($kelas_list as $kl) {
    $kid = (int)$kl['id_kelas'];
    if ($filter_id_kelas > 0 && $kid !== $filter_id_kelas) continue;
    $groups[$kid] = [
        'kelas' => $kl,
        'l'     => 0,
        'p'     => 0,
        'siswa' => [],
    ];
}

if ($groups) {
    try {
        $sch_s = $schWhere('s');
        $inIds = implode(',', array_keys($groups));
        $qs = @mysqli_query(
            $koneksi,
            "SELECT " . implode(', ', $selFields) . "
             FROM siswa s
             WHERE s.status_siswa = 'Aktif' AND $sch_s AND s.id_kelas IN ($inIds)
             ORDER BY s.nama_siswa ASC"
        );
        if ($qs) {
            while ($r = mysqli_fetch_assoc($qs)) {
                $kid = (int)$r['id_kelas'];
                if (!isset($groups[$kid])) continue;
                $jkRaw = strtoupper(trim((string)($r['jenis_kelamin'] ?? '')));
                $isL = in_array($jkRaw, ['L', 'LAKI-LAKI'], true);
                $isP = in_array($jkRaw, ['P', 'PEREMPUAN'], true);
                if ($isL) $groups[$kid]['l']++;
                if ($isP) $groups[$kid]['p']++;
                $r['jk_short'] = $isL ? 'L' : ($isP ? 'P' : '-');

                $ortuTxt = '';
                if ($ortu_mode === 'auto') {
                    foreach (['nama_wali', 'nama_ayah', 'nama_ibu'] as $oFld) {
                        $v = trim((string)($r[$oFld] ?? ''));
                        if ($v !== '' && $v !== '-') {
                            $ortuTxt = $v;
                            break;
                        }
                    }
                }
                $r['ortu_display'] = $ortuTxt;
                $groups[$kid]['siswa'][] = $r;
            }
        }
    } catch (Throwable $e) {
        error_log('[cetak_daftar_hadir_rapot siswa] ' . $e->getMessage());
    }
}

$logo_kiri_url = (!empty($kop['logo_kiri']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kiri'], '/')))
    ? ('/absensi_sd/' . ltrim($kop['logo_kiri'], '/')) : '';
$logo_kanan_url = (!empty($kop['logo_kanan']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kanan'], '/')))
    ? ('/absensi_sd/' . ltrim($kop['logo_kanan'], '/')) : '';
$kepsek_nama = function_exists('sicibu_format_nama_gelar')
    ? sicibu_format_nama_gelar((string)($kop['kepala_sekolah'] ?? ''))
    : trim((string)($kop['kepala_sekolah'] ?? ''));

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<style>
.rdh-wrap { max-width: 1240px; margin: 0 auto; }
.rdh-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.rdh-head h1 { margin: 0 0 4px; font-size: 23px; font-weight: 800; }
.rdh-head p { margin: 0; font-size: 13.5px; opacity: 0.85; }
.rdh-panel { padding: 16px 18px; margin-bottom: 16px; }
.rdh-filters { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px 12px; align-items: end; }
.rdh-field label { display: block; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.35px; margin-bottom: 4px; }
.rdh-fc { width: 100%; height: 39px; padding: 0 10px; font-size: 13px; box-sizing: border-box; }
.rdh-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 39px; padding: 0 16px; border: 0; border-radius: 10px; font-weight: 700; font-size: 13px; color: #fff; background: var(--play-cta, #2563eb); cursor: pointer; text-decoration: none; white-space: nowrap; }
.rdh-btn-print { background: linear-gradient(135deg, #10b981, #059669); }
.rdh-btn-muted { background: rgba(148,163,184,0.22); color: inherit; }

.rdh-paper-outer { overflow-x: auto; padding: 6px 0 24px; }
.rdh-paper {
  background: #ffffff !important;
  color: #000000 !important;
  font-family: 'Times New Roman', Times, serif !important;
  width: <?= $paperWidth; ?>;
  min-height: <?= $paperMinHeight; ?>;
  margin: 0 auto 18px;
  padding: <?= $marginCss; ?>;
  box-sizing: border-box;
  border-radius: 6px;
  box-shadow: 0 14px 36px rgba(15, 23, 42, 0.16);
  font-size: 10.5pt;
  line-height: 1.38;
  page-break-after: always;
}
.rdh-paper:last-child { page-break-after: auto; margin-bottom: 0; }

.rdh-kop { display: grid; grid-template-columns: 19mm 1fr 19mm; align-items: center; gap: 8px; padding-bottom: 7px; border-bottom: 3px double #000; margin-bottom: 12px; }
.rdh-kop-logo { width: 18mm; height: 18mm; display: flex; align-items: center; justify-content: center; }
.rdh-kop-logo img { max-width: 18mm; max-height: 18mm; object-fit: contain; }
.rdh-kop-text { text-align: center; color: #000; }
.rdh-kop-1 { font-size: 11pt; font-weight: 700; }
.rdh-kop-2 { font-size: 11.5pt; font-weight: 700; }
.rdh-kop-3 { font-size: 14pt; font-weight: 800; margin: 1px 0; }
.rdh-kop-4, .rdh-kop-5 { font-size: 9pt; line-height: 1.25; }

.rdh-title { text-align: center; margin: 8px 0 10px; color: #000; }
.rdh-title h2 { margin: 0; font-size: 12.5pt; font-weight: 700; text-decoration: underline; text-underline-offset: 3px; text-transform: uppercase; }
.rdh-title p { margin: 3px 0 0; font-size: 10pt; font-weight: 700; }

.rdh-meta { width: 100%; margin: 0 0 8px; font-size: 10pt; color: #000; border-collapse: collapse; }
.rdh-meta td { padding: 1.5px 4px; vertical-align: top; color: #000 !important; background: transparent !important; border: none !important; }

.rdh-tbl { width: 100%; border-collapse: collapse; font-size: <?= $margin_mode === 'rapat' ? '9.2pt' : '9.8pt'; ?>; color: #000; }
html body .rdh-paper table.rdh-tbl { background: transparent !important; color: #000 !important; }
html body .rdh-paper table.rdh-tbl th { background: #eef1f5 !important; color: #000 !important; border: 1px solid #000 !important; padding: 6px 5px; font-weight: 700; text-align: center; vertical-align: middle; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html body .rdh-paper table.rdh-tbl td { background: #ffffff !important; color: #000 !important; border: 1px solid #000 !important; padding: <?= $margin_mode === 'rapat' ? '4.5px 5px' : '6px 6px'; ?>; vertical-align: middle; }
.rdh-tbl tr { break-inside: avoid; page-break-inside: avoid; }
.rdh-c { text-align: center; }
.rdh-ttd-cell { font-size: 9pt; white-space: nowrap; }

.rdh-rekap-box { margin-top: 8px; font-size: 9.5pt; color: #000; border: 1px solid #000; padding: 5px 8px; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
.rdh-signs { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 16px; color: #000; font-size: 10pt; break-inside: avoid; page-break-inside: avoid; }
.rdh-sign-col { padding-left: 16px; }
.rdh-sign-space { height: 18mm; }

@media screen and (max-width: 960px) { .rdh-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media screen and (max-width: 640px) { .rdh-filters { grid-template-columns: 1fr; } .rdh-paper { width: 100%; min-height: auto; padding: 14px; } }
@media print {
  @page { size: <?= $pageSizeCss; ?>; margin: <?= $marginCss; ?>; }
  html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; color: #000 !important; overflow: visible !important; }
  .playful-orbs, .sidebar, .sidebar-overlay, .mobile-menu-toggle, .page-nav-bar, .top-right-tools, .global-ta, .app-notif, .app-toast-wrap, .no-print { display: none !important; }
  html body .main-content, main.main-content { position: static !important; margin: 0 !important; padding: 0 !important; background: #fff !important; width: auto !important; max-width: none !important; }
  .rdh-wrap, .rdh-paper-outer { max-width: none !important; margin: 0 !important; padding: 0 !important; overflow: visible !important; }
  .rdh-paper { width: 100% !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; border-radius: 0 !important; box-shadow: none !important; }
  .rdh-tbl thead { display: table-header-group; }
}
</style>

<main class="main-content">
<div class="rdh-wrap">
  <div class="rdh-head no-print">
    <div>
      <h1>📋 Daftar Hadir Pengambilan Rapor Per Kelas</h1>
      <p>Cetak daftar hadir &amp; tanda tangan orang tua/wali saat pembagian rapor per kelas (otomatis terpisah 1 kelas per halaman).</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <button type="button" class="rdh-btn rdh-btn-print" onclick="window.print()">🖨️ Cetak Sekarang</button>
      <a href="pusat_cetak.php" class="rdh-btn rdh-btn-muted">← Pusat Cetak</a>
    </div>
  </div>

  <section class="rdh-panel glass no-print">
    <form method="get" id="formFilterRapot">
      <div class="rdh-filters">
        <div class="rdh-field">
          <label>Pilih Kelas</label>
          <select class="rdh-fc fc" name="id_kelas" onchange="this.form.submit()">
            <?php if (count($kelas_list) > 1): ?>
              <option value="0" <?= $filter_id_kelas === 0 ? 'selected' : ''; ?>>Semua Kelas Aktif (<?= count($kelas_list); ?> Kelas · 1 Kelas/Hal)</option>
            <?php endif; ?>
            <?php foreach ($kelas_list as $kl): ?>
              <option value="<?= (int)$kl['id_kelas']; ?>" <?= $filter_id_kelas === (int)$kl['id_kelas'] ? 'selected' : ''; ?>><?= $h($kl['label']); ?><?= !empty($kl['nama_wali']) ? (' — ' . $h($kl['nama_wali'])) : ''; ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="rdh-field">
          <label>Jenis / Semester Pembagian</label>
          <select class="rdh-fc fc" name="kegiatan" id="selKegiatanRapot" onchange="if(this.value!=='custom'){this.form.submit();}else{document.getElementById('customJudulWrap').style.display='block';}">
            <?php foreach ($kegiatan_presets as $kKey => $kLbl): ?>
              <option value="<?= $h($kKey); ?>" <?= $kegiatan_mode === $kKey ? 'selected' : ''; ?>><?= $h($kLbl); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="rdh-field">
          <label>Tahun Pelajaran</label>
          <select class="rdh-fc fc" name="id_tahun_ajaran" onchange="this.form.submit()">
            <?php foreach ($tahun_list as $tl): ?>
              <option value="<?= (int)$tl['id_tahun_ajaran']; ?>" <?= (int)$tl['id_tahun_ajaran'] === $id_tahun ? 'selected' : ''; ?>><?= $h($tl['tahun_ajaran'] . ' (' . $tl['semester'] . ')'); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="rdh-field">
          <label>Tanggal Pembagian Rapor</label>
          <input type="date" class="rdh-fc fc" name="tanggal" value="<?= $h($tgl_cetak); ?>" onchange="this.form.submit()">
        </div>

        <div class="rdh-field">
          <label>Kolom Nama Orang Tua / Wali</label>
          <select class="rdh-fc fc" name="ortu" onchange="this.form.submit()">
            <option value="auto" <?= $ortu_mode === 'auto' ? 'selected' : ''; ?>>Tampilkan Otomatis (Data Ayah / Ibu / Wali)</option>
            <option value="kosong" <?= $ortu_mode === 'kosong' ? 'selected' : ''; ?>>Kosongkan (Tulis Manual Saat Datang)</option>
          </select>
        </div>

        <div class="rdh-field">
          <label>Kertas &amp; Kerapatan</label>
          <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:6px">
            <select class="rdh-fc fc" name="kertas" onchange="this.form.submit()">
              <option value="F4" <?= $kertas === 'F4' ? 'selected' : ''; ?>>F4 (215×330mm)</option>
              <option value="A4" <?= $kertas === 'A4' ? 'selected' : ''; ?>>A4 (210×297mm)</option>
            </select>
            <select class="rdh-fc fc" name="margin" onchange="this.form.submit()">
              <option value="normal" <?= $margin_mode === 'normal' ? 'selected' : ''; ?>>Spasi Lega</option>
              <option value="rapat" <?= $margin_mode === 'rapat' ? 'selected' : ''; ?>>Rapat</option>
            </select>
            <button type="submit" class="rdh-btn">🔄</button>
          </div>
        </div>
      </div>

      <div id="customJudulWrap" style="display:<?= $kegiatan_mode === 'custom' ? 'flex' : 'none'; ?>;gap:8px;margin-top:10px;align-items:end">
        <div class="rdh-field" style="flex:1">
          <label>Judul Kegiatan Kustom</label>
          <input type="text" class="rdh-fc fc" name="judul_kegiatan" value="<?= $h($custom_judul); ?>" placeholder="Mis: Pembagian Rapor Semester Genap &amp; Pengumuman Kelulusan">
        </div>
        <button type="submit" class="rdh-btn">✓ Terapkan Judul</button>
      </div>
    </form>
  </section>

  <?php if (!$groups): ?>
    <section class="rdh-panel glass">
      <p style="margin:0">Belum ada kelas aktif yang ditemukan untuk ditampilkan.</p>
    </section>
  <?php else: ?>
    <div class="rdh-paper-outer">
      <?php foreach ($groups as $grp):
          $kl = $grp['kelas'];
          $siswaRows = $grp['siswa'];
          $waliNama = function_exists('sicibu_format_nama_gelar')
              ? (sicibu_format_nama_gelar((string)($kl['nama_wali'] ?? '')) ?: '________________________')
              : (trim((string)($kl['nama_wali'] ?? '')) ?: '________________________');
          $waliNip = trim((string)($kl['nip_wali'] ?? '')) ?: '-';
      ?>
        <article class="rdh-paper">
          <header class="rdh-kop">
            <div class="rdh-kop-logo">
              <?php if ($logo_kiri_url): ?><img src="<?= $h($logo_kiri_url); ?>" alt="Logo Kiri"><?php endif; ?>
            </div>
            <div class="rdh-kop-text">
              <?php if (!empty($kop['kop_baris_1'])): ?><div class="rdh-kop-1"><?= $h($kop['kop_baris_1']); ?></div><?php endif; ?>
              <?php if (!empty($kop['kop_baris_2'])): ?><div class="rdh-kop-2"><?= $h($kop['kop_baris_2']); ?></div><?php endif; ?>
              <div class="rdh-kop-3"><?= $h($kop['kop_baris_3']); ?></div>
              <?php if (!empty($kop['kop_alamat'])): ?><div class="rdh-kop-4"><?= $h($kop['kop_alamat']); ?></div><?php endif; ?>
              <?php if (!empty($kop['kop_kontak'])): ?><div class="rdh-kop-5"><?= $h($kop['kop_kontak']); ?></div><?php endif; ?>
            </div>
            <div class="rdh-kop-logo">
              <?php if ($logo_kanan_url): ?><img src="<?= $h($logo_kanan_url); ?>" alt="Logo Kanan"><?php endif; ?>
            </div>
          </header>

          <div class="rdh-title">
            <h2>DAFTAR HADIR PENGAMBILAN RAPOR PESERTA DIDIK</h2>
            <p><?= $h($subJudulKegiatan); ?></p>
          </div>

          <table class="rdh-meta">
            <tr>
              <td style="width:95px"><strong>Kelas / Rombel</strong></td>
              <td style="width:12px">:</td>
              <td><strong><?= $h($kl['label']); ?></strong></td>
              <td style="width:105px"><strong>Hari / Tanggal</strong></td>
              <td style="width:12px">:</td>
              <td><?= $h($hari_indo . ', ' . $tgl_indo); ?></td>
            </tr>
            <tr>
              <td><strong>Wali Kelas</strong></td>
              <td>:</td>
              <td><?= $h($waliNama); ?></td>
              <td><strong>Jumlah Siswa</strong></td>
              <td>:</td>
              <td><?= count($siswaRows); ?> siswa (L: <?= (int)$grp['l']; ?> · P: <?= (int)$grp['p']; ?>)</td>
            </tr>
          </table>

          <table class="rdh-tbl">
            <thead>
              <tr>
                <th style="width:28px">No</th>
                <th style="width:86px">NIS / NISN</th>
                <th>Nama Peserta Didik</th>
                <th style="width:28px">L/P</th>
                <th style="width:165px">Nama Orang Tua / Wali</th>
                <th style="width:160px">Tanda Tangan</th>
                <th style="width:65px">Ket.</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$siswaRows): ?>
                <tr><td colspan="7" class="rdh-c" style="padding:18px">Belum ada siswa aktif pada kelas ini.</td></tr>
              <?php else: foreach ($siswaRows as $idx => $sw):
                  $no = $idx + 1;
                  $nisStr = trim((string)($sw['nis'] ?? ''));
                  $nisnStr = trim((string)($sw['nisn'] ?? ''));
                  $idNum = $nisStr !== '' ? $nisStr : ($nisnStr !== '' ? $nisnStr : '-');
              ?>
                <tr>
                  <td class="rdh-c"><?= $no; ?></td>
                  <td class="rdh-c" style="font-size:8.8pt"><?= $h($idNum); ?></td>
                  <td><?= $h($sw['nama_siswa']); ?></td>
                  <td class="rdh-c"><?= $h($sw['jk_short']); ?></td>
                  <td><?= $h($sw['ortu_display']); ?></td>
                  <td class="rdh-ttd-cell" style="text-align:<?= ($no % 2 === 1) ? 'left' : 'center'; ?>"><?= $no; ?>. ...................</td>
                  <td></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>

          <div class="rdh-rekap-box">
            <span>Jumlah Siswa: <strong><?= count($siswaRows); ?></strong></span>
            <span>Hadir Mengambil: _________ orang</span>
            <span>Belum Mengambil: _________ orang</span>
          </div>

          <div class="rdh-signs">
            <div class="rdh-sign-col">
              <div>Mengetahui,</div>
              <div>Kepala <?= $h($kop['kop_baris_3']); ?></div>
              <div class="rdh-sign-space"></div>
              <div><strong><u><?= $h($kepsek_nama ?: '________________________'); ?></u></strong></div>
              <div>NIP. <?= $h($kop['nip_kepala'] ?: '-'); ?></div>
            </div>
            <div class="rdh-sign-col">
              <div><?= $h(($kop['tempat_ttd'] ?: 'Cigombong') . ', ' . $tgl_indo); ?></div>
              <div>Wali <?= $h($kl['label']); ?></div>
              <div class="rdh-sign-space"></div>
              <div><strong><u><?= $h($waliNama); ?></u></strong></div>
              <div>NIP. <?= $h($waliNip); ?></div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
</main>
</body>
</html>
