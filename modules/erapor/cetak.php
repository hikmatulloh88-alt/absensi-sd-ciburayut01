<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/guru_access.php";
require_once __DIR__ . "/_bootstrap.php";
erapor_wajib_wali_atau_admin($koneksi);

$menu_aktif = 'erapor_cetak';
$page_title = 'Cetak Rapor e-Rapor Kurikulum Merdeka - SDN Ciburayut 01';

function cetak_tgl_indo(string $ymd): string
{
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $ts = strtotime($ymd);
    if (!$ts) return $ymd;
    return date('j', $ts) . ' ' . ($bulan[(int)date('n', $ts)] ?? date('F', $ts)) . ' ' . date('Y', $ts);
}

/* Info Sekolah */
$sekolah = [
    'nama_sekolah' => 'SDN CIBURAYUT 01',
    'npsn' => '20201005',
    'alamat' => 'Kp. Ciburayut RT 06 RW 03, Kec. Cigombong, Kab. Bogor',
    'logo' => '',
];
$qs_info = @mysqli_query($koneksi, "SELECT * FROM sekolah LIMIT 1");
if ($qs_info && ($rs = mysqli_fetch_assoc($qs_info))) {
    if (!empty($rs['nama_sekolah'])) $sekolah['nama_sekolah'] = strtoupper(trim((string)$rs['nama_sekolah']));
    if (!empty($rs['npsn'])) $sekolah['npsn'] = trim((string)$rs['npsn']);
    $al = trim((string)($rs['alamat'] ?? $rs['alamat_sekolah'] ?? ''));
    if ($al !== '') $sekolah['alamat'] = $al;
    foreach (['logo', 'logo_sekolah', 'path_logo'] as $lc) {
        if (!empty($rs[$lc])) { $sekolah['logo'] = '/absensi_sd/' . ltrim((string)$rs[$lc], '/'); break; }
    }
}

/* Tahun ajaran */
$tahun_list = [];
$qt = mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC");
if ($qt) while ($r = mysqli_fetch_assoc($qt)) $tahun_list[] = $r;

$id_tahun = (int)($_GET['id_tahun_ajaran'] ?? 0);
if ($id_tahun <= 0) {
    $ta_ctx = ta_aktif($koneksi);
    $id_tahun = (int)($ta_ctx['id_tahun_ajaran'] ?? 0);
}
if ($id_tahun <= 0 && $tahun_list) $id_tahun = (int)$tahun_list[0]['id_tahun_ajaran'];

$periode = null;
foreach ($tahun_list as $t) {
    if ((int)$t['id_tahun_ajaran'] === $id_tahun) { $periode = $t; break; }
}
$setting = erapor_get_setting($koneksi, $id_tahun);
$logo_rapor_rel = trim((string)($setting['logo_rapor'] ?? ''));
if ($logo_rapor_rel !== '' && is_file(dirname(__DIR__, 2) . '/' . ltrim($logo_rapor_rel, '/'))) {
    $sekolah['logo'] = '/absensi_sd/' . ltrim($logo_rapor_rel, '/');
}

/* Kelas */
$kelas_list = [];
$qk = mysqli_query(
    $koneksi,
    "SELECT k.id_kelas, k.nama_kelas, k.tingkat, g.nama AS nama_wali, g.nip AS nip_wali
     FROM kelas k
     LEFT JOIN guru g ON g.id_guru = k.id_wali_kelas
     WHERE k.status='Aktif'" . guru_scope_sql($koneksi, 'k', 'id_kelas') . "
     ORDER BY k.tingkat ASC, k.nama_kelas ASC"
);
if ($qk) while ($r = mysqli_fetch_assoc($qk)) $kelas_list[] = $r;

$id_kelas = (int)($_GET['id_kelas'] ?? 0);
if ($id_kelas <= 0 && $kelas_list) $id_kelas = (int)$kelas_list[0]['id_kelas'];
if ($id_kelas > 0) guru_wajib_kelas($koneksi, $id_kelas);

$kelas_terpilih = null;
foreach ($kelas_list as $k) {
    if ((int)$k['id_kelas'] === $id_kelas) { $kelas_terpilih = $k; break; }
}
$tingkat = (int)($kelas_terpilih['tingkat'] ?? 1);
if ($tingkat < 1 || $tingkat > 6) $tingkat = 1;
$fase_label = str_replace('Fase ', '', erapor_fase($tingkat));

/* Siswa di kelas */
$siswa_opts = [];
if ($id_kelas > 0) {
    $qso = mysqli_query($koneksi, "SELECT id_siswa, nama_siswa, nis, nisn FROM siswa WHERE status_siswa='Aktif' AND id_kelas = $id_kelas ORDER BY nama_siswa ASC");
    if ($qso) while ($r = mysqli_fetch_assoc($qso)) $siswa_opts[] = $r;
}

$id_siswa_filter = (int)($_GET['id_siswa'] ?? 0);
$kertas = in_array($_GET['kertas'] ?? 'A4', ['A4', 'F4'], true) ? $_GET['kertas'] : 'A4';
$mode = ($_GET['mode'] ?? 'isi') === 'cover' ? 'cover' : 'isi';

/* Daftar siswa untuk dicetak */
$siswa_list = [];
if ($id_kelas > 0) {
    $whereS = "status_siswa='Aktif' AND id_kelas = $id_kelas";
    if ($id_siswa_filter > 0) $whereS .= " AND id_siswa = $id_siswa_filter";
    $qs = mysqli_query($koneksi, "SELECT * FROM siswa WHERE $whereS ORDER BY nama_siswa ASC");
    if ($qs) while ($r = mysqli_fetch_assoc($qs)) $siswa_list[] = $r;
}

/* Mapel aktif sesuai tingkat (hanya yang aktif di erapor_mapel kelas tersebut) */
$mapel_list = [];
$qm = mysqli_query(
    $koneksi,
    "SELECT m.id_mapel, m.nama_mapel, COALESCE(em.kelompok, m.kelompok, 'Wajib') AS kelompok
     FROM mata_pelajaran m
     INNER JOIN erapor_mapel em ON em.id_mapel = m.id_mapel AND em.tingkat = $tingkat AND em.aktif = 1
     WHERE m.status = 'Aktif'
     ORDER BY em.urutan ASC, m.nama_mapel ASC"
);
if ($qm) while ($r = mysqli_fetch_assoc($qm)) $mapel_list[] = $r;

/* Muat Nilai e-Rapor, Nilai Legacy (fallback), Ekskul, Catatan, & Absensi */
$erapor_nilai_map = [];
$legacy_nilai_map = [];
$ekskul_map = [];
$catatan_map = [];
$absen_map = [];

if ($siswa_list && $id_tahun > 0) {
    $ids = implode(',', array_map(fn($x) => (int)$x['id_siswa'], $siswa_list));

    $qn = @mysqli_query($koneksi, "SELECT * FROM erapor_nilai WHERE id_tahun_ajaran = $id_tahun AND id_siswa IN ($ids)");
    if ($qn) while ($r = mysqli_fetch_assoc($qn)) $erapor_nilai_map[(int)$r['id_siswa']][(int)$r['id_mapel']] = $r;

    $ql = @mysqli_query($koneksi, "SELECT id_siswa, id_mapel, nilai_rapor, nilai_akhir, keterangan FROM nilai WHERE id_tahun_ajaran = $id_tahun AND id_siswa IN ($ids)");
    if ($ql) while ($r = mysqli_fetch_assoc($ql)) $legacy_nilai_map[(int)$r['id_siswa']][(int)$r['id_mapel']] = $r;

    $qe = @mysqli_query($koneksi, "SELECT * FROM erapor_ekskul WHERE id_tahun_ajaran = $id_tahun AND id_siswa IN ($ids) ORDER BY id_erapor_ekskul ASC");
    if ($qe) while ($r = mysqli_fetch_assoc($qe)) $ekskul_map[(int)$r['id_siswa']][] = $r;

    $qc = @mysqli_query($koneksi, "SELECT * FROM erapor_catatan WHERE id_tahun_ajaran = $id_tahun AND id_siswa IN ($ids)");
    if ($qc) while ($r = mysqli_fetch_assoc($qc)) $catatan_map[(int)$r['id_siswa']] = $r;

    $qa = @mysqli_query($koneksi, "SELECT id_siswa, LOWER(status) AS st, COUNT(*) AS jml FROM absensi_siswa WHERE id_tahun_ajaran = $id_tahun AND id_siswa IN ($ids) GROUP BY id_siswa, LOWER(status)");
    if ($qa) {
        while ($r = mysqli_fetch_assoc($qa)) {
            $sid = (int)$r['id_siswa'];
            $st  = trim((string)$r['st']);
            $jml = (int)$r['jml'];
            if (!isset($absen_map[$sid])) $absen_map[$sid] = ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
            if ($st === 'sakit') $absen_map[$sid]['sakit'] += $jml;
            elseif ($st === 'izin') $absen_map[$sid]['izin'] += $jml;
            elseif ($st === 'alpa' || $st === 'alpha') $absen_map[$sid]['alpa'] += $jml;
        }
    }
}

$sem_str = (string)($periode['semester'] ?? 'Gasal');
$sem_label = stripos($sem_str, 'genap') !== false ? '2 (Genap)' : '1 (Ganjil)';
$tgl_rapor_indo = cetak_tgl_indo((string)$setting['tanggal_rapor']);
$wali_nama = trim((string)($kelas_terpilih['nama_wali'] ?? '')) ?: '____________________________';
$wali_nip = trim((string)($kelas_terpilih['nip_wali'] ?? '')) ?: '__________________________';

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.cr-wrap { max-width: 1180px; margin: 0 auto; }
.cr-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.cr-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
.cr-head p { margin: 0; font-size: 13.5px; }
.cr-panel { padding: 20px; margin-bottom: 16px; }
.cr-filters { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; align-items: end; }
.cr-field label { display: block; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 5px; }
.cr-fc { width: 100%; height: 42px; padding: 0 12px; font-size: 13px; box-sizing: border-box; }
.cr-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 42px; padding: 0 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13.5px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; }
.cr-btn-print { background: linear-gradient(135deg, #10b981, #059669); }

/* Paper Sheet (A4 / F4) */
.er-sheet {
  background: #ffffff;
  color: #000000;
  font-family: 'Times New Roman', Times, serif;
  width: 210mm;
  min-height: <?= $kertas === 'F4' ? '330mm' : '297mm'; ?>;
  margin: 0 auto 22px;
  padding: 15mm 16mm;
  box-sizing: border-box;
  border-radius: 8px;
  box-shadow: 0 18px 46px rgba(15, 23, 42, 0.14);
  font-size: 10.5pt;
  line-height: 1.38;
  page-break-after: always;
  break-after: page;
}
.er-sheet:last-child { page-break-after: auto; break-after: auto; }

/* Cover Page */
.er-cover {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: space-between;
  text-align: center;
  border: none;
  padding: 20mm 15mm;
  height: <?= $kertas === 'F4' ? '305mm' : '275mm'; ?>;
  box-sizing: border-box;
  margin-bottom: 0;
}
.er-cover-logo { width: 92px; height: 92px; object-fit: contain; margin-bottom: 12px; }
.er-cover h2 { margin: 0; font-size: 15.5pt; font-weight: 700; text-transform: uppercase; line-height: 1.4; }
.er-cover-box { border: 1px solid #000; border-radius: 4px; padding: 9px 20px; min-width: 290px; max-width: 420px; margin: 8px auto; font-size: 12pt; font-weight: 700; text-align: center; }
.er-cover-label { font-size: 10.5pt; margin-top: 14px; }
.er-cover-foot { font-size: 11.5pt; font-weight: 700; text-transform: uppercase; line-height: 1.5; }

.er-h-title { text-align: center; font-size: 13pt; font-weight: 700; text-transform: uppercase; margin: 0 0 12px; padding-bottom: 6px; border-bottom: 2px solid #000; }
.er-id-tbl { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 10.5pt; }
.er-id-tbl td { padding: 3.5px 4px; vertical-align: top; }
.er-id-tbl td.no { width: 26px; }
.er-id-tbl td.lbl { width: 195px; }
.er-id-tbl td.sep { width: 14px; text-align: center; }

.er-meta { display: grid; grid-template-columns: 1.15fr 0.85fr; gap: 16px; margin-bottom: 12px; font-size: 10pt; }
.er-meta table { width: 100%; border-collapse: collapse; }
.er-meta td { padding: 2px 3px 2px 0; vertical-align: top; }
.er-meta td.lbl { width: 125px; white-space: nowrap; }
.er-meta td.sep { width: 10px; text-align: center; }

.er-tbl { width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 10pt; }
.er-tbl th, .er-tbl td { border: 1px solid #000; padding: 5.5px 7px; vertical-align: middle; }
.er-tbl th { background: #f1f5f9; font-weight: 700; text-align: center; }
.er-tbl td.no { width: 32px; text-align: center; }
.er-tbl td.num { width: 72px; text-align: center; font-weight: 700; }
.er-tbl td.cap { font-size: 9.5pt; line-height: 1.35; text-align: left; }

.er-subhead { font-size: 10.5pt; font-weight: 700; margin: 10px 0 5px; }
.er-box-note { border: 1px solid #000; min-height: 44px; padding: 7px 10px; font-size: 10pt; margin-bottom: 12px; }
.er-absen-tbl { width: 52%; border-collapse: collapse; margin-bottom: 12px; font-size: 10pt; }
.er-absen-tbl td, .er-absen-tbl th { border: 1px solid #000; padding: 4.5px 8px; }
.er-absen-tbl th { background: #f1f5f9; text-align: left; }

.er-sign-top { display: flex; justify-content: space-between; gap: 24px; margin-top: 16px; font-size: 10.5pt; }
.er-sign-box { width: 225px; text-align: left; }
.er-sign-space { height: 54px; }
.er-sign-center { display: flex; justify-content: center; margin-top: 14px; font-size: 10.5pt; }

@media screen and (max-width: 960px) {
  .cr-filters { grid-template-columns: 1fr 1fr; }
  .er-meta { grid-template-columns: 1fr; }
  .er-sheet { width: 100%; padding: 14px; min-height: auto; }
}
@media screen and (max-width: 560px) { .cr-filters { grid-template-columns: 1fr; } }

@media print {
  @page { size: <?= $kertas === 'F4' ? '215mm 330mm' : 'A4 portrait'; ?>; margin: 0; }
  html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; color: #000 !important; }
  .playful-orbs, .sidebar, .no-print, .cr-head, .cr-panel, .page-nav-bar, .top-right-tools, .mobile-menu-toggle, .app-toast-wrap { display: none !important; }
  .main-content { margin: 0 !important; padding: 0 !important; }
  .cr-wrap { max-width: none !important; margin: 0 !important; }
  .er-sheet {
    width: 100% !important;
    min-height: 0 !important;
    margin: 0 !important;
    padding: 14mm 16mm !important;
    border-radius: 0 !important;
    box-shadow: none !important;
    page-break-after: always !important;
    break-after: page !important;
  }
  .er-sheet.er-sheet-cover { padding: 10mm 14mm !important; }
  .er-sheet:last-child { page-break-after: auto !important; break-after: auto !important; }
  .er-sheet .er-meta { display: grid !important; grid-template-columns: 1.15fr 0.85fr !important; }
  .er-cover { height: <?= $kertas === 'F4' ? '305mm' : '275mm'; ?> !important; padding: 20mm 15mm !important; margin-bottom: 0 !important; border: none !important; }
}
</style>

<main class="main-content">
<div class="cr-wrap">
    <div class="cr-head no-print">
        <div>
            <h1>🖨️ Cetak e-Rapor Kurikulum Merdeka</h1>
            <p>
                <?= $mode === 'cover'
                    ? 'Mode Cover &amp; Identitas Siswa (Khusus Kelas 1 / Siswa Baru) · Logo dapat diganti di Pengaturan Rapor.'
                    : 'Mode Isi Rapor Semester (Kelas 1 s.d. Kelas 6) · Nilai, Capaian Kompetensi, Ekskul, Absensi &amp; Tanda Tangan 3 Pihak.'; ?>
            </p>
        </div>
        <?php if ($siswa_list): ?>
            <button type="button" class="cr-btn cr-btn-print" onclick="window.print()">
                <?php if ($id_siswa_filter > 0): ?>
                    <?= $mode === 'cover' ? '🖨️ Cetak Cover &amp; Identitas (1 Siswa)' : '🖨️ Cetak Isi Rapor (1 Siswa)'; ?>
                <?php else: ?>
                    <?= $mode === 'cover'
                        ? '🖨️ Cetak Semua Cover (1 Kelas — ' . count($siswa_list) . ' Siswa)'
                        : '🖨️ Cetak Semua Isi Rapor (1 Kelas — ' . count($siswa_list) . ' Siswa)'; ?>
                <?php endif; ?>
            </button>
        <?php endif; ?>
    </div>

    <div class="no-print" style="display:flex;flex-wrap:wrap;gap:10px;margin-bottom:14px">
        <?php
            $qBase = [
                'id_tahun_ajaran' => $id_tahun,
                'id_kelas' => $id_kelas,
                'id_siswa' => $id_siswa_filter,
                'kertas' => $kertas,
            ];
            $urlIsi = '?' . http_build_query($qBase + ['mode' => 'isi']);
            $urlCover = '?' . http_build_query($qBase + ['mode' => 'cover']);
        ?>
        <a href="<?= erapor_h($urlIsi); ?>"
           class="cr-btn"
           style="<?= $mode === 'isi' ? '' : 'background:rgba(148,163,184,0.22);color:inherit;box-shadow:none'; ?>">
            📄 Cetak Isi Rapor (Semester)
        </a>
        <a href="<?= erapor_h($urlCover); ?>"
           class="cr-btn"
           style="<?= $mode === 'cover' ? '' : 'background:rgba(148,163,184,0.22);color:inherit;box-shadow:none'; ?>">
            📘 Cetak Cover &amp; Identitas (Kelas 1 / Siswa Baru)
        </a>
    </div>

    <section class="cr-panel glass no-print">
        <form method="get">
            <input type="hidden" name="mode" value="<?= erapor_h($mode); ?>">
            <div class="cr-filters">
                <div class="cr-field">
                    <label>Tahun Ajaran / Semester</label>
                    <select class="cr-fc fc" name="id_tahun_ajaran">
                        <?php foreach ($tahun_list as $t): ?>
                            <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                                <?= erapor_h($t['tahun_ajaran']); ?> — <?= erapor_h($t['semester']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="cr-field">
                    <label>Kelas</label>
                    <select class="cr-fc fc" name="id_kelas" onchange="this.form.submit()">
                        <?php foreach ($kelas_list as $k):
                            $kLabel = (stripos($k['nama_kelas'], 'kelas') === 0 ? '' : 'Kelas ') . $k['nama_kelas'];
                        ?>
                            <option value="<?= (int)$k['id_kelas']; ?>" <?= $id_kelas === (int)$k['id_kelas'] ? 'selected' : ''; ?>>
                                <?= erapor_h($kLabel); ?> (<?= erapor_fase((int)$k['tingkat']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="cr-field">
                    <label>Pilih Siswa</label>
                    <select class="cr-fc fc" name="id_siswa">
                        <option value="0">Semua Siswa (<?= count($siswa_opts); ?>)</option>
                        <?php foreach ($siswa_opts as $so): ?>
                            <option value="<?= (int)$so['id_siswa']; ?>" <?= $id_siswa_filter === (int)$so['id_siswa'] ? 'selected' : ''; ?>>
                                <?= erapor_h($so['nama_siswa']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="cr-field">
                    <label>Ukuran Kertas</label>
                    <select class="cr-fc fc" name="kertas">
                        <option value="A4" <?= $kertas === 'A4' ? 'selected' : ''; ?>>A4 (210 x 297 mm)</option>
                        <option value="F4" <?= $kertas === 'F4' ? 'selected' : ''; ?>>F4 / Folio (215 x 330 mm)</option>
                    </select>
                </div>

                <button type="submit" class="cr-btn">🔎 Tampilkan Rapor</button>
            </div>
        </form>
    </section>

    <?php if ($siswa_opts): ?>
    <section class="cr-panel glass no-print" style="padding:14px 18px">
        <details <?= $id_siswa_filter === 0 ? '' : ''; ?>>
            <summary style="cursor:pointer;font-weight:800;font-size:13.5px;display:flex;align-items:center;justify-content:space-between;list-style:none">
                <span>👤 Cetak Cepat Per Siswa (1 Siswa = 2 Lembar) — <?= count($siswa_opts); ?> Siswa di Kelas Ini</span>
                <span style="font-size:12px;opacity:0.75">Klik untuk buka daftar siswa ▾</span>
            </summary>
            <div style="margin-top:12px;max-height:260px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:8px">
                <?php foreach ($siswa_opts as $idx => $so):
                    $soId = (int)$so['id_siswa'];
                    $soBase = ['id_tahun_ajaran' => $id_tahun, 'id_kelas' => $id_kelas, 'id_siswa' => $soId, 'kertas' => $kertas, 'auto_print' => '1'];
                ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 11px;border-radius:12px;border:1px solid var(--play-row-border,rgba(148,163,184,0.25))">
                        <div style="min-width:0">
                            <div style="font-weight:700;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= $idx + 1; ?>. <?= erapor_h($so['nama_siswa']); ?></div>
                            <small style="font-size:11px">NIS: <?= erapor_h($so['nis'] ?: '-'); ?></small>
                        </div>
                        <div style="display:flex;gap:5px;flex-shrink:0">
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'cover'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:rgba(14,165,233,0.18);color:var(--play-accent,#0284c7)">📘 Cetak Cover</a>
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'isi'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:linear-gradient(135deg,#10b981,#059669)">📄 Cetak Isi Rapor</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
    </section>
    <?php endif; ?>

    <?php if (!$siswa_list): ?>
        <section class="cr-panel glass"><p style="margin:0;text-align:center;padding:24px">Belum ada siswa aktif pada kelas yang dipilih.</p></section>
    <?php else: ?>
        <?php foreach ($siswa_list as $sw):
            $sid = (int)$sw['id_siswa'];
            $eks = $ekskul_map[$sid] ?? [];
            $cat = $catatan_map[$sid] ?? [];
            if (isset($cat['sakit']) && $cat['sakit'] !== null) {
                $ab = ['sakit' => (int)$cat['sakit'], 'izin' => (int)($cat['izin'] ?? 0), 'alpa' => (int)($cat['alpa'] ?? 0)];
            } else {
                $ab = $absen_map[$sid] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
            }
            $jk = ($sw['jenis_kelamin'] ?? '') === 'P' ? 'Perempuan' : (($sw['jenis_kelamin'] ?? '') === 'L' ? 'Laki-laki' : '-');
            $ttl_tgl = (!empty($sw['tanggal_lahir']) && $sw['tanggal_lahir'] !== '0000-00-00') ? cetak_tgl_indo((string)$sw['tanggal_lahir']) : '-';
            $ttl = trim((string)($sw['tempat_lahir'] ?? '-')) . ', ' . $ttl_tgl;
        ?>

        <?php if ($mode === 'cover'): ?>
        <!-- HALAMAN 1A: COVER RAPOR -->
        <section class="er-sheet er-sheet-cover">
            <div class="er-cover">
                <div>
                    <?php if ($sekolah['logo']): ?>
                        <img src="<?= erapor_h($sekolah['logo']); ?>" alt="Logo" class="er-cover-logo" onerror="this.style.display='none'">
                    <?php else: ?>
                        <div style="font-size:52px;margin-bottom:8px">🎓</div>
                    <?php endif; ?>
                    <h2>RAPOR<br>PESERTA DIDIK<br>SEKOLAH DASAR<br>(SD)</h2>
                </div>

                <div style="width:100%">
                    <div class="er-cover-label">Nama Peserta Didik:</div>
                    <div class="er-cover-box"><?= erapor_h($sw['nama_siswa']); ?></div>

                    <div class="er-cover-label">NISN / NIS:</div>
                    <div class="er-cover-box"><?= erapor_h(($sw['nisn'] ?: '-') . ' / ' . ($sw['nis'] ?: '-')); ?></div>
                </div>

                <div class="er-cover-foot">
                    KEMENTERIAN PENDIDIKAN, KEBUDAYAAN, RISET, DAN TEKNOLOGI<br>
                    REPUBLIK INDONESIA<br><br>
                    <?= erapor_h($sekolah['nama_sekolah']); ?><br>
                    <span style="font-size:10pt;font-weight:400;text-transform:none">NPSN: <?= erapor_h($sekolah['npsn']); ?> · <?= erapor_h($sekolah['alamat']); ?></span>
                </div>
            </div>
        </section>

    <?php if ($siswa_opts): ?>
    <section class="cr-panel glass no-print" style="padding:14px 18px">
        <details <?= $id_siswa_filter === 0 ? '' : ''; ?>>
            <summary style="cursor:pointer;font-weight:800;font-size:13.5px;display:flex;align-items:center;justify-content:space-between;list-style:none">
                <span>👤 Cetak Cepat Per Siswa (1 Siswa = 2 Lembar) — <?= count($siswa_opts); ?> Siswa di Kelas Ini</span>
                <span style="font-size:12px;opacity:0.75">Klik untuk buka daftar siswa ▾</span>
            </summary>
            <div style="margin-top:12px;max-height:260px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:8px">
                <?php foreach ($siswa_opts as $idx => $so):
                    $soId = (int)$so['id_siswa'];
                    $soBase = ['id_tahun_ajaran' => $id_tahun, 'id_kelas' => $id_kelas, 'id_siswa' => $soId, 'kertas' => $kertas, 'auto_print' => '1'];
                ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 11px;border-radius:12px;border:1px solid var(--play-row-border,rgba(148,163,184,0.25))">
                        <div style="min-width:0">
                            <div style="font-weight:700;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= $idx + 1; ?>. <?= erapor_h($so['nama_siswa']); ?></div>
                            <small style="font-size:11px">NIS: <?= erapor_h($so['nis'] ?: '-'); ?></small>
                        </div>
                        <div style="display:flex;gap:5px;flex-shrink:0">
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'cover'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:rgba(14,165,233,0.18);color:var(--play-accent,#0284c7)">📘 Cetak Cover</a>
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'isi'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:linear-gradient(135deg,#10b981,#059669)">📄 Cetak Isi Rapor</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
    </section>
    <?php endif; ?>

        <!-- HALAMAN 1B: IDENTITAS PESERTA DIDIK -->
        <section class="er-sheet">
            <h2 class="er-h-title">IDENTITAS PESERTA DIDIK</h2>
            <table class="er-id-tbl">
                <tr><td class="no">1.</td><td class="lbl">Nama Peserta Didik (Lengkap)</td><td class="sep">:</td><td><strong><?= erapor_h($sw['nama_siswa']); ?></strong></td></tr>
                <tr><td class="no">2.</td><td class="lbl">NISN / NIS</td><td class="sep">:</td><td><?= erapor_h(($sw['nisn'] ?: '-') . ' / ' . ($sw['nis'] ?: '-')); ?></td></tr>
                <tr><td class="no">3.</td><td class="lbl">Tempat, Tanggal Lahir</td><td class="sep">:</td><td><?= erapor_h($ttl); ?></td></tr>
                <tr><td class="no">4.</td><td class="lbl">Jenis Kelamin</td><td class="sep">:</td><td><?= erapor_h($jk); ?></td></tr>
                <tr><td class="no">5.</td><td class="lbl">Agama</td><td class="sep">:</td><td><?= erapor_h($sw['agama'] ?? '-'); ?></td></tr>
                <tr><td class="no">6.</td><td class="lbl">Pendidikan Sebelumnya</td><td class="sep">:</td><td><?= erapor_h($sw['sekolah_asal'] ?? '-'); ?></td></tr>
                <tr><td class="no">7.</td><td class="lbl">Alamat Peserta Didik</td><td class="sep">:</td><td><?= erapor_h($sw['alamat'] ?? '-'); ?></td></tr>
                <tr><td class="no">8.</td><td class="lbl">Nama Orang Tua</td><td class="sep"></td><td></td></tr>
                <tr><td class="no"></td><td class="lbl" style="padding-left:14px">a. Ayah</td><td class="sep">:</td><td><?= erapor_h($sw['nama_ayah'] ?? '-'); ?></td></tr>
                <tr><td class="no"></td><td class="lbl" style="padding-left:14px">b. Ibu</td><td class="sep">:</td><td><?= erapor_h($sw['nama_ibu'] ?? '-'); ?></td></tr>
                <tr><td class="no">9.</td><td class="lbl">Pekerjaan Orang Tua</td><td class="sep"></td><td></td></tr>
                <tr><td class="no"></td><td class="lbl" style="padding-left:14px">a. Ayah</td><td class="sep">:</td><td><?= erapor_h($sw['ayah_pekerjaan'] ?? '-'); ?></td></tr>
                <tr><td class="no"></td><td class="lbl" style="padding-left:14px">b. Ibu</td><td class="sep">:</td><td><?= erapor_h($sw['ibu_pekerjaan'] ?? '-'); ?></td></tr>
                <tr><td class="no">10.</td><td class="lbl">Nama Wali Peserta Didik</td><td class="sep">:</td><td><?= erapor_h($sw['nama_wali'] ?? '-'); ?></td></tr>
                <tr><td class="no">11.</td><td class="lbl">Pekerjaan Wali</td><td class="sep">:</td><td><?= erapor_h($sw['wali_pekerjaan'] ?? '-'); ?></td></tr>
                <tr><td class="no">12.</td><td class="lbl">No. Telepon / HP</td><td class="sep">:</td><td><?= erapor_h($sw['no_wa_aktif'] ?? $sw['hp'] ?? $sw['telepon'] ?? '-'); ?></td></tr>
            </table>

            <div class="er-sign-top" style="margin-top:28px">
                <div style="width:30mm;height:40mm;border:1px solid #000;display:flex;align-items:center;justify-content:center;font-size:9pt">Pas Foto<br>3 x 4</div>
                <div class="er-sign-box">
                    <?= erapor_h($setting['tempat_cetak']); ?>, <?= erapor_h($tgl_rapor_indo); ?><br>
                    Kepala <?= erapor_h($sekolah['nama_sekolah']); ?>,
                    <div class="er-sign-space"></div>
                    <strong><u><?= erapor_h($setting['kepala_sekolah']); ?></u></strong><br>
                    NIP. <?= erapor_h($setting['nip_kepala']); ?>
                </div>
            </div>
        </section>

    <?php if ($siswa_opts): ?>
    <section class="cr-panel glass no-print" style="padding:14px 18px">
        <details <?= $id_siswa_filter === 0 ? '' : ''; ?>>
            <summary style="cursor:pointer;font-weight:800;font-size:13.5px;display:flex;align-items:center;justify-content:space-between;list-style:none">
                <span>👤 Cetak Cepat Per Siswa (1 Siswa = 2 Lembar) — <?= count($siswa_opts); ?> Siswa di Kelas Ini</span>
                <span style="font-size:12px;opacity:0.75">Klik untuk buka daftar siswa ▾</span>
            </summary>
            <div style="margin-top:12px;max-height:260px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:8px">
                <?php foreach ($siswa_opts as $idx => $so):
                    $soId = (int)$so['id_siswa'];
                    $soBase = ['id_tahun_ajaran' => $id_tahun, 'id_kelas' => $id_kelas, 'id_siswa' => $soId, 'kertas' => $kertas, 'auto_print' => '1'];
                ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 11px;border-radius:12px;border:1px solid var(--play-row-border,rgba(148,163,184,0.25))">
                        <div style="min-width:0">
                            <div style="font-weight:700;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= $idx + 1; ?>. <?= erapor_h($so['nama_siswa']); ?></div>
                            <small style="font-size:11px">NIS: <?= erapor_h($so['nis'] ?: '-'); ?></small>
                        </div>
                        <div style="display:flex;gap:5px;flex-shrink:0">
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'cover'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:rgba(14,165,233,0.18);color:var(--play-accent,#0284c7)">📘 Cetak Cover</a>
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'isi'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:linear-gradient(135deg,#10b981,#059669)">📄 Cetak Isi Rapor</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
    </section>
    <?php endif; ?>
        <?php endif; ?>

        <?php if ($mode === 'isi'): ?>
        <!-- HALAMAN 2: RAPOR NILAI & CAPAIAN KOMPETENSI -->
        <section class="er-sheet">
            <h2 class="er-h-title">LAPORAN HASIL BELAJAR (RAPOR)</h2>

            <div class="er-meta">
                <table>
                    <tr><td class="lbl">Nama Peserta Didik</td><td class="sep">:</td><td><strong><?= erapor_h($sw['nama_siswa']); ?></strong></td></tr>
                    <tr><td class="lbl">NISN / NIS</td><td class="sep">:</td><td><?= erapor_h(($sw['nisn'] ?: '-') . ' / ' . ($sw['nis'] ?: '-')); ?></td></tr>
                    <tr><td class="lbl">Sekolah</td><td class="sep">:</td><td><?= erapor_h($sekolah['nama_sekolah']); ?></td></tr>
                    <tr><td class="lbl">Alamat</td><td class="sep">:</td><td><?= erapor_h($sekolah['alamat']); ?></td></tr>
                </table>
                <table>
                    <tr><td class="lbl">Kelas</td><td class="sep">:</td><td><?= erapor_h($kelas_terpilih['nama_kelas'] ?? '-'); ?></td></tr>
                    <tr><td class="lbl">Fase</td><td class="sep">:</td><td><?= erapor_h($fase_label); ?></td></tr>
                    <tr><td class="lbl">Semester</td><td class="sep">:</td><td><?= erapor_h($sem_label); ?></td></tr>
                    <tr><td class="lbl">Tahun Pelajaran</td><td class="sep">:</td><td><?= erapor_h($periode['tahun_ajaran'] ?? '-'); ?></td></tr>
                </table>
            </div>

            <table class="er-tbl">
                <thead>
                    <tr>
                        <th style="width:34px">No</th>
                        <th style="width:195px">Mata Pelajaran</th>
                        <th style="width:74px">Nilai Akhir</th>
                        <th>Capaian Kompetensi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; foreach ($mapel_list as $m):
                        $mid = (int)$m['id_mapel'];
                        $en = $erapor_nilai_map[$sid][$mid] ?? null;
                        $lg = $legacy_nilai_map[$sid][$mid] ?? null;

                        $nilai_val = null;
                        if ($en && $en['nilai_rapor'] !== null) $nilai_val = (float)$en['nilai_rapor'];
                        elseif ($lg) $nilai_val = (float)($lg['nilai_rapor'] ?? $lg['nilai_akhir'] ?? 0);

                        $desc = trim((string)($en['deskripsi_final'] ?? ''));
                        if ($desc === '' && $en) {
                            $desc = trim((string)($en['deskripsi_tertinggi'] ?? '') . ' ' . (string)($en['deskripsi_terendah'] ?? ''));
                        }
                        if ($desc === '' && $lg && !empty($lg['keterangan'])) {
                            $desc = trim((string)$lg['keterangan']);
                        }
                        if ($desc === '') $desc = '-';
                    ?>
                    <tr>
                        <td class="no"><?= $no++; ?></td>
                        <td><?= erapor_h($m['nama_mapel']); ?></td>
                        <td class="num"><?= $nilai_val !== null && $nilai_val > 0 ? (int)round($nilai_val) : '-'; ?></td>
                        <td class="cap"><?= erapor_h($desc); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

    <?php if ($siswa_opts): ?>
    <section class="cr-panel glass no-print" style="padding:14px 18px">
        <details <?= $id_siswa_filter === 0 ? '' : ''; ?>>
            <summary style="cursor:pointer;font-weight:800;font-size:13.5px;display:flex;align-items:center;justify-content:space-between;list-style:none">
                <span>👤 Cetak Cepat Per Siswa (1 Siswa = 2 Lembar) — <?= count($siswa_opts); ?> Siswa di Kelas Ini</span>
                <span style="font-size:12px;opacity:0.75">Klik untuk buka daftar siswa ▾</span>
            </summary>
            <div style="margin-top:12px;max-height:260px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:8px">
                <?php foreach ($siswa_opts as $idx => $so):
                    $soId = (int)$so['id_siswa'];
                    $soBase = ['id_tahun_ajaran' => $id_tahun, 'id_kelas' => $id_kelas, 'id_siswa' => $soId, 'kertas' => $kertas, 'auto_print' => '1'];
                ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 11px;border-radius:12px;border:1px solid var(--play-row-border,rgba(148,163,184,0.25))">
                        <div style="min-width:0">
                            <div style="font-weight:700;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= $idx + 1; ?>. <?= erapor_h($so['nama_siswa']); ?></div>
                            <small style="font-size:11px">NIS: <?= erapor_h($so['nis'] ?: '-'); ?></small>
                        </div>
                        <div style="display:flex;gap:5px;flex-shrink:0">
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'cover'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:rgba(14,165,233,0.18);color:var(--play-accent,#0284c7)">📘 Cetak Cover</a>
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'isi'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:linear-gradient(135deg,#10b981,#059669)">📄 Cetak Isi Rapor</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
    </section>
    <?php endif; ?>

        <!-- HALAMAN 3: EKSKUL, PRESTASI, ABSENSI, CATATAN, & TANDA TANGAN 3 PIHAK -->
        <section class="er-sheet">
            <div class="er-meta" style="border-bottom:1.5px solid #000;padding-bottom:6px;margin-bottom:10px">
                <table>
                    <tr><td class="lbl">Nama Peserta Didik</td><td class="sep">:</td><td><strong><?= erapor_h($sw['nama_siswa']); ?></strong></td></tr>
                    <tr><td class="lbl">NISN / NIS</td><td class="sep">:</td><td><?= erapor_h(($sw['nisn'] ?: '-') . ' / ' . ($sw['nis'] ?: '-')); ?></td></tr>
                </table>
                <table>
                    <tr><td class="lbl">Kelas / Fase</td><td class="sep">:</td><td><?= erapor_h(($kelas_terpilih['nama_kelas'] ?? '-') . ' / Fase ' . $fase_label); ?></td></tr>
                    <tr><td class="lbl">Semester / TP</td><td class="sep">:</td><td><?= erapor_h($sem_label . ' · ' . ($periode['tahun_ajaran'] ?? '-')); ?></td></tr>
                </table>
            </div>

            <div class="er-subhead">A. Ekstrakurikuler</div>
            <table class="er-tbl">
                <thead>
                    <tr>
                        <th style="width:34px">No</th>
                        <th style="width:200px">Kegiatan Ekstrakurikuler</th>
                        <th style="width:105px">Predikat</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $eks_print = [];
                    $has_pramuka = false;
                    foreach ($eks as $ek) {
                        if (stripos((string)$ek['nama_ekskul'], 'pramuka') !== false) {
                            $has_pramuka = true;
                            array_unshift($eks_print, $ek);
                        } else {
                            $eks_print[] = $ek;
                        }
                    }
                    if (!$has_pramuka) {
                        array_unshift($eks_print, [
                            'nama_ekskul' => 'Pramuka',
                            'predikat' => 'Baik',
                            'keterangan' => 'Mengikuti kegiatan kepramukaan wajib dengan baik.',
                        ]);
                    }
                    foreach ($eks_print as $ei => $ek): ?>
                        <tr>
                            <td class="no"><?= $ei + 1; ?></td>
                            <td><?= erapor_h($ek['nama_ekskul']); ?></td>
                            <td style="text-align:center"><?= erapor_h($ek['predikat']); ?></td>
                            <td><?= erapor_h($ek['keterangan'] ?: '-'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="er-subhead">B. Prestasi</div>
            <table class="er-tbl">
                <thead>
                    <tr>
                        <th style="width:34px">No</th>
                        <th style="width:230px">Jenis Prestasi</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td class="no">1</td><td><?= erapor_h(($cat['prestasi_1'] ?? '') !== '' ? $cat['prestasi_1'] : '-'); ?></td><td><?= erapor_h(($cat['prestasi_1_ket'] ?? '') !== '' ? $cat['prestasi_1_ket'] : '-'); ?></td></tr>
                    <tr><td class="no">2</td><td><?= erapor_h(($cat['prestasi_2'] ?? '') !== '' ? $cat['prestasi_2'] : '-'); ?></td><td><?= erapor_h(($cat['prestasi_2_ket'] ?? '') !== '' ? $cat['prestasi_2_ket'] : '-'); ?></td></tr>
                </tbody>
            </table>

            <div class="er-subhead">C. Ketidakhadiran</div>
            <table class="er-absen-tbl">
                <tr><td>Sakit</td><td style="width:95px;text-align:center"><?= (int)$ab['sakit']; ?> hari</td></tr>
                <tr><td>Izin</td><td style="text-align:center"><?= (int)$ab['izin']; ?> hari</td></tr>
                <tr><td>Tanpa Keterangan</td><td style="text-align:center"><?= (int)$ab['alpa']; ?> hari</td></tr>
            </table>

            <div class="er-subhead">D. Catatan Wali Kelas</div>
            <div class="er-box-note">
                <?= erapor_h(($cat['catatan_wali'] ?? '') !== '' ? $cat['catatan_wali'] : 'Terus tingkatkan semangat belajar, kedisiplinan, dan keaktifan di sekolah.'); ?>
            </div>

            <?php if (!empty($cat['keputusan_naik'])): ?>
                <div class="er-box-note" style="min-height:auto;font-weight:700">
                    Keputusan: <?= erapor_h($cat['keputusan_naik']); ?>
                </div>
            <?php endif; ?>

            <div class="er-subhead">E. Tanggapan Orang Tua / Wali</div>
            <div class="er-box-note"></div>

            <div class="er-sign-top">
                <div class="er-sign-box">
                    Mengetahui,<br>
                    Orang Tua/Wali,
                    <div class="er-sign-space"></div>
                    ......................................................
                </div>
                <div class="er-sign-box">
                    <?= erapor_h($setting['tempat_cetak']); ?>, <?= erapor_h($tgl_rapor_indo); ?><br>
                    Wali Kelas,
                    <div class="er-sign-space"></div>
                    <strong><u><?= erapor_h($wali_nama); ?></u></strong><br>
                    NIP. <?= erapor_h($wali_nip); ?>
                </div>
            </div>

            <div class="er-sign-center">
                <div class="er-sign-box">
                    Mengetahui,<br>
                    Kepala <?= erapor_h($sekolah['nama_sekolah']); ?>,
                    <div class="er-sign-space"></div>
                    <strong><u><?= erapor_h($setting['kepala_sekolah']); ?></u></strong><br>
                    NIP. <?= erapor_h($setting['nip_kepala']); ?>
                </div>
            </div>
        </section>

    <?php if ($siswa_opts): ?>
    <section class="cr-panel glass no-print" style="padding:14px 18px">
        <details <?= $id_siswa_filter === 0 ? '' : ''; ?>>
            <summary style="cursor:pointer;font-weight:800;font-size:13.5px;display:flex;align-items:center;justify-content:space-between;list-style:none">
                <span>👤 Cetak Cepat Per Siswa (1 Siswa = 2 Lembar) — <?= count($siswa_opts); ?> Siswa di Kelas Ini</span>
                <span style="font-size:12px;opacity:0.75">Klik untuk buka daftar siswa ▾</span>
            </summary>
            <div style="margin-top:12px;max-height:260px;overflow-y:auto;display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:8px">
                <?php foreach ($siswa_opts as $idx => $so):
                    $soId = (int)$so['id_siswa'];
                    $soBase = ['id_tahun_ajaran' => $id_tahun, 'id_kelas' => $id_kelas, 'id_siswa' => $soId, 'kertas' => $kertas, 'auto_print' => '1'];
                ?>
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 11px;border-radius:12px;border:1px solid var(--play-row-border,rgba(148,163,184,0.25))">
                        <div style="min-width:0">
                            <div style="font-weight:700;font-size:13px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= $idx + 1; ?>. <?= erapor_h($so['nama_siswa']); ?></div>
                            <small style="font-size:11px">NIS: <?= erapor_h($so['nis'] ?: '-'); ?></small>
                        </div>
                        <div style="display:flex;gap:5px;flex-shrink:0">
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'cover'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:rgba(14,165,233,0.18);color:var(--play-accent,#0284c7)">📘 Cetak Cover</a>
                            <a href="?<?= erapor_h(http_build_query($soBase + ['mode' => 'isi'])); ?>" class="cr-btn" style="height:30px;padding:0 10px;font-size:11.5px;background:linear-gradient(135deg,#10b981,#059669)">📄 Cetak Isi Rapor</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </details>
    </section>
    <?php endif; ?>
        <?php endif; ?>

        <?php endforeach; ?>
    <?php endif; ?>
</div>
</main>
<?php if (($_GET['auto_print'] ?? '') === '1' && $id_siswa_filter > 0 && $siswa_list): ?>
<script>
window.addEventListener('load', function () {
    setTimeout(function () { window.print(); }, 300);
});
</script>
<?php endif; ?>
</body>
</html>
