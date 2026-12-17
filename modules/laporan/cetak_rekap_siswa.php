<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/tahun_ajaran.php';
require_once __DIR__ . '/../../includes/ui_helper.php';
require_once __DIR__ . '/../surat/_helper.php';

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_sekolah' => 'SDN CIBURAYUT 01', 'nama_aplikasi' => 'SICIBU'];
surat_ensure_schema($koneksi);
$kop = surat_get_kop($koneksi, $school_id, $school_ctx);

$menu_aktif = 'rekap_siswa_cetak';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Cetak Rekap Peserta Didik (Kelas 1–6)';

$h = static fn($v): string => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$schWhere = static function (string $alias) use ($school_id): string {
    $col = $alias !== '' ? ($alias . '.school_id') : 'school_id';
    return $school_id <= 1 ? "($col = 1 OR $col IS NULL OR $col = 0)" : "$col = " . (int)$school_id;
};

/* Tahun ajaran untuk keterangan periode pada dokumen */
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
$sem_label = trim((string)($periode['semester'] ?? ''));

$mode = ($_GET['mode'] ?? 'tingkat') === 'rombel' ? 'rombel' : 'tingkat';
$kertas = ($_GET['kertas'] ?? 'A4') === 'F4' ? 'F4' : 'A4';
$tgl_cetak = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_cetak)) {
    $tgl_cetak = date('Y-m-d');
}
$tgl_cetak_indo = surat_tgl_indo($tgl_cetak);

/* Query agregat jumlah siswa aktif (Laki-laki, Perempuan, Total) kelas 1 s.d. 6 */
$rombel_rows = [];
$tingkat_agg = [];
for ($tk = 1; $tk <= 6; $tk++) {
    $tingkat_agg[$tk] = [
        'tingkat' => $tk,
        'label'   => 'Kelas ' . $tk,
        'l'       => 0,
        'p'       => 0,
        'total'   => 0,
    ];
}

try {
    $sch_k = $schWhere('k');
    $sch_s = $schWhere('s');
    $sql = "SELECT k.id_kelas, k.nama_kelas, k.tingkat,
                   SUM(CASE WHEN s.id_siswa IS NOT NULL AND UPPER(TRIM(COALESCE(s.jenis_kelamin,''))) IN ('L','LAKI-LAKI') THEN 1 ELSE 0 END) AS jml_l,
                   SUM(CASE WHEN s.id_siswa IS NOT NULL AND UPPER(TRIM(COALESCE(s.jenis_kelamin,''))) IN ('P','PEREMPUAN') THEN 1 ELSE 0 END) AS jml_p,
                   COUNT(s.id_siswa) AS jml_total
            FROM kelas k
            LEFT JOIN siswa s
              ON s.id_kelas = k.id_kelas
             AND s.status_siswa = 'Aktif'
             AND $sch_s
            WHERE k.status = 'Aktif'
              AND $sch_k
              AND k.tingkat BETWEEN 1 AND 6
            GROUP BY k.id_kelas, k.nama_kelas, k.tingkat
            ORDER BY k.tingkat ASC, k.nama_kelas ASC";
    $qr = @mysqli_query($koneksi, $sql);
    if ($qr) {
        while ($r = mysqli_fetch_assoc($qr)) {
            $tk = (int)$r['tingkat'];
            $l = (int)$r['jml_l'];
            $p = (int)$r['jml_p'];
            $tot = (int)$r['jml_total'];
            $rombel_rows[] = [
                'tingkat' => $tk,
                'label'   => function_exists('sicibu_format_kelas') ? sicibu_format_kelas((string)$r['nama_kelas']) : (string)$r['nama_kelas'],
                'l'       => $l,
                'p'       => $p,
                'total'   => $tot,
            ];
            if (isset($tingkat_agg[$tk])) {
                $tingkat_agg[$tk]['l'] += $l;
                $tingkat_agg[$tk]['p'] += $p;
                $tingkat_agg[$tk]['total'] += $tot;
            }
        }
    }
} catch (Throwable $e) {
    error_log('[laporan/cetak_rekap_siswa query] ' . $e->getMessage());
}

$unassigned_cnt = 0;
try {
    $sch_s0 = $schWhere('s');
    $sch_k0 = $schWhere('k');
    $qu = @mysqli_query(
        $koneksi,
        "SELECT COUNT(*) AS jml
         FROM siswa s
         LEFT JOIN kelas k ON k.id_kelas = s.id_kelas AND k.status = 'Aktif' AND $sch_k0 AND k.tingkat BETWEEN 1 AND 6
         WHERE s.status_siswa = 'Aktif' AND $sch_s0 AND k.id_kelas IS NULL"
    );
    if ($qu && ($ru = mysqli_fetch_assoc($qu))) {
        $unassigned_cnt = (int)$ru['jml'];
    }
} catch (Throwable $ignored) {}

$display_rows = ($mode === 'rombel' && $rombel_rows) ? $rombel_rows : array_values($tingkat_agg);
$sum_l = 0;
$sum_p = 0;
$sum_all = 0;
foreach ($display_rows as $dr) {
    $sum_l += (int)$dr['l'];
    $sum_p += (int)$dr['p'];
    $sum_all += (int)$dr['total'];
}

$logo_kiri_url  = (!empty($kop['logo_kiri']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kiri'], '/'))) ? ('/absensi_sd/' . ltrim($kop['logo_kiri'], '/')) : '';
$logo_kanan_url = (!empty($kop['logo_kanan']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kanan'], '/'))) ? ('/absensi_sd/' . ltrim($kop['logo_kanan'], '/')) : '';
$kepsek_nama = function_exists('sicibu_format_nama_gelar')
    ? sicibu_format_nama_gelar((string)($kop['kepala_sekolah'] ?? ''))
    : trim((string)($kop['kepala_sekolah'] ?? ''));

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<style>
.rk-wrap { max-width: 1120px; margin: 0 auto; }
.rk-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.rk-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
.rk-head p { margin: 0; font-size: 13.5px; opacity: 0.85; }
.rk-panel { padding: 18px 20px; margin-bottom: 16px; }
.rk-filters { display: grid; grid-template-columns: 1.1fr 1.1fr 0.9fr 0.8fr auto; gap: 10px; align-items: end; }
.rk-field label { display: block; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 5px; }
.rk-fc { width: 100%; height: 42px; padding: 0 12px; font-size: 13px; box-sizing: border-box; }
.rk-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 42px; padding: 0 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13.5px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; white-space: nowrap; }
.rk-btn-print { background: linear-gradient(135deg, #10b981, #059669); }
.rk-btn-muted { background: rgba(148,163,184,0.22); color: inherit; }
.rk-alert { padding: 11px 15px; border-radius: 14px; margin-bottom: 14px; font-size: 13px; border-left: 4px solid #f59e0b; }

.rk-paper-outer { overflow-x: auto; padding: 6px 0 24px; }
.rk-paper {
  background: #ffffff !important;
  color: #000000 !important;
  font-family: 'Times New Roman', Times, serif !important;
  width: <?= $kertas === 'F4' ? '215mm' : '210mm'; ?>;
  min-height: <?= $kertas === 'F4' ? '330mm' : '297mm'; ?>;
  margin: 0 auto;
  padding: 15mm 18mm;
  box-sizing: border-box;
  border-radius: 6px;
  box-shadow: 0 18px 46px rgba(15, 23, 42, 0.16);
  font-size: 11pt;
  line-height: 1.45;
}

.rk-kop { display: grid; grid-template-columns: 22mm 1fr 22mm; align-items: center; gap: 8px; padding-bottom: 8px; border-bottom: 3px solid #000; position: relative; margin-bottom: 18px; }
.rk-kop::after { content: ""; position: absolute; left: 0; right: 0; bottom: -5px; border-bottom: 1px solid #000; }
.rk-kop-logo { width: 20mm; height: 20mm; display: flex; align-items: center; justify-content: center; }
.rk-kop-logo img { max-width: 20mm; max-height: 20mm; object-fit: contain; }
.rk-kop-text { text-align: center; color: #000; }
.rk-kop-1 { font-size: 12pt; font-weight: 700; letter-spacing: 0.3px; }
.rk-kop-2 { font-size: 12.5pt; font-weight: 700; letter-spacing: 0.3px; }
.rk-kop-3 { font-size: 15pt; font-weight: 800; letter-spacing: 0.5px; margin: 1px 0; }
.rk-kop-4 { font-size: 9.5pt; line-height: 1.3; }
.rk-kop-5 { font-size: 9pt; font-style: italic; }

.rk-title-blk { text-align: center; margin: 16px 0 18px; color: #000; }
.rk-title-blk h2 { margin: 0; font-size: 13pt; font-weight: 700; text-decoration: underline; text-underline-offset: 3px; text-transform: uppercase; letter-spacing: 0.4px; }
.rk-title-blk p { margin: 4px 0 0; font-size: 11pt; font-weight: 700; }

.rk-tbl { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 11pt; color: #000; }
.rk-tbl th, .rk-tbl td { border: 1px solid #000; padding: 7px 10px; color: #000; }
.rk-tbl thead th { background: #eef1f5; font-weight: 700; text-align: center; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.rk-tbl td.no { width: 42px; text-align: center; }
.rk-tbl td.num { width: 115px; text-align: center; }
.rk-tbl td.tot-col { font-weight: 700; }
.rk-tbl tfoot td { background: #f8fafc; font-weight: 700; -webkit-print-color-adjust: exact; print-color-adjust: exact; }

.rk-sign-wrap { margin-top: 28px; display: flex; justify-content: flex-end; break-inside: avoid; page-break-inside: avoid; }
.rk-sign-box { width: 74mm; text-align: left; font-size: 11pt; color: #000; line-height: 1.4; }
.rk-sign-space { height: 22mm; }

@media screen and (max-width: 960px) {
  .rk-filters { grid-template-columns: 1fr 1fr; }
  .rk-paper { width: 100%; min-height: auto; padding: 16px; }
}
@media screen and (max-width: 560px) {
  .rk-filters { grid-template-columns: 1fr; }
}

@media print {
  @page { size: <?= $kertas === 'F4' ? '215mm 330mm' : 'A4 portrait'; ?>; margin: 0; }
  html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; color: #000 !important; }
  .playful-orbs, .sidebar, .sidebar-overlay, .mobile-menu-toggle, .page-nav-bar, .top-right-tools, .app-toast-wrap, .no-print { display: none !important; }
  .main-content { margin: 0 !important; padding: 0 !important; background: #fff !important; }
  .rk-wrap { max-width: none !important; margin: 0 !important; padding: 0 !important; }
  .rk-paper-outer { padding: 0 !important; overflow: visible !important; }
  .rk-paper {
    width: 100% !important;
    min-height: 0 !important;
    margin: 0 !important;
    padding: 15mm 18mm !important;
    border-radius: 0 !important;
    box-shadow: none !important;
  }
}
</style>

<main class="main-content">
<div class="rk-wrap">
    <div class="rk-head no-print">
        <div>
            <h1>📊 Cetak Rekap Data Peserta Didik (Kelas 1–6)</h1>
            <p>Ringkasan jumlah siswa aktif per kelas (Laki-laki, Perempuan, dan Total) dilengkapi KOP Sekolah &amp; tanda tangan Kepala Sekolah.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="rk-btn rk-btn-print" onclick="window.print()">🖨️ Cetak Sekarang</button>
            <a href="pusat_cetak.php" class="rk-btn rk-btn-muted">← Pusat Cetak</a>
        </div>
    </div>

    <section class="rk-panel glass no-print">
        <form method="get">
            <div class="rk-filters">
                <div class="rk-field">
                    <label>Tampilan Kelas</label>
                    <select class="rk-fc fc" name="mode" onchange="this.form.submit()">
                        <option value="tingkat" <?= $mode === 'tingkat' ? 'selected' : ''; ?>>Per Tingkat (Kelas 1 s.d. 6)</option>
                        <option value="rombel" <?= $mode === 'rombel' ? 'selected' : ''; ?>>Per Rombel / Kelas Paralel</option>
                    </select>
                </div>

                <div class="rk-field">
                    <label>Tahun Pelajaran (Label)</label>
                    <select class="rk-fc fc" name="id_tahun_ajaran" onchange="this.form.submit()">
                        <?php foreach ($tahun_list as $t): ?>
                            <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                                <?= $h($t['tahun_ajaran']); ?><?= !empty($t['semester']) ? ' — ' . $h($t['semester']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if (!$tahun_list): ?>
                            <option value="0"><?= $h($ta_label); ?></option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="rk-field">
                    <label>Tanggal Pengesahan</label>
                    <input type="date" class="rk-fc fc" name="tanggal" value="<?= $h($tgl_cetak); ?>">
                </div>

                <div class="rk-field">
                    <label>Ukuran Kertas</label>
                    <select class="rk-fc fc" name="kertas" onchange="this.form.submit()">
                        <option value="A4" <?= $kertas === 'A4' ? 'selected' : ''; ?>>A4 (210 x 297 mm)</option>
                        <option value="F4" <?= $kertas === 'F4' ? 'selected' : ''; ?>>F4 (215 x 330 mm)</option>
                    </select>
                </div>

                <button type="submit" class="rk-btn">🔄 Terapkan</button>
            </div>
        </form>
    </section>

    <?php if ($unassigned_cnt > 0): ?>
        <section class="rk-alert glass no-print">
            ℹ️ Terdapat <strong><?= $unassigned_cnt; ?></strong> siswa aktif yang belum ditempatkan di kelas aktif tingkat 1–6 (tidak masuk ke rekap kelas 1–6 di bawah). Periksa di menu <a href="../siswa/" style="font-weight:800">Data Siswa →</a>.
        </section>
    <?php endif; ?>

    <div class="rk-paper-outer">
        <article class="rk-paper">
            <!-- KOP SEKOLAH -->
            <header class="rk-kop">
                <div class="rk-kop-logo">
                    <?php if ($logo_kiri_url): ?>
                        <img src="<?= $h($logo_kiri_url); ?>" alt="Logo Kiri">
                    <?php endif; ?>
                </div>
                <div class="rk-kop-text">
                    <?php if (!empty($kop['kop_baris_1'])): ?><div class="rk-kop-1"><?= $h($kop['kop_baris_1']); ?></div><?php endif; ?>
                    <?php if (!empty($kop['kop_baris_2'])): ?><div class="rk-kop-2"><?= $h($kop['kop_baris_2']); ?></div><?php endif; ?>
                    <div class="rk-kop-3"><?= $h($kop['kop_baris_3']); ?></div>
                    <?php if (!empty($kop['kop_alamat'])): ?><div class="rk-kop-4"><?= $h($kop['kop_alamat']); ?></div><?php endif; ?>
                    <?php if (!empty($kop['kop_kontak'])): ?><div class="rk-kop-5"><?= $h($kop['kop_kontak']); ?></div><?php endif; ?>
                </div>
                <div class="rk-kop-logo">
                    <?php if ($logo_kanan_url): ?>
                        <img src="<?= $h($logo_kanan_url); ?>" alt="Logo Kanan">
                    <?php endif; ?>
                </div>
            </header>

            <!-- JUDUL -->
            <div class="rk-title-blk">
                <h2>REKAPITULASI DATA PESERTA DIDIK</h2>
                <p>TAHUN PELAJARAN <?= $h($ta_label); ?><?= $sem_label !== '' ? ' · SEMESTER ' . $h(strtoupper($sem_label)) : ''; ?></p>
            </div>

            <!-- TABEL JUMLAH SISWA -->
            <table class="rk-tbl">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Kelas</th>
                        <th>Laki-laki (L)</th>
                        <th>Perempuan (P)</th>
                        <th>Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($display_rows as $idx => $row): ?>
                        <tr>
                            <td class="no"><?= $idx + 1; ?></td>
                            <td><?= $h($row['label']); ?></td>
                            <td class="num"><?= (int)$row['l']; ?></td>
                            <td class="num"><?= (int)$row['p']; ?></td>
                            <td class="num tot-col"><?= (int)$row['total']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="2" style="text-align:center">JUMLAH TOTAL</td>
                        <td class="num"><?= $sum_l; ?></td>
                        <td class="num"><?= $sum_p; ?></td>
                        <td class="num"><?= $sum_all; ?></td>
                    </tr>
                </tfoot>
            </table>

            <!-- TANDA TANGAN KEPALA SEKOLAH -->
            <div class="rk-sign-wrap">
                <div class="rk-sign-box">
                    <div><?= $h($kop['tempat_ttd'] ?: 'Cigombong'); ?>, <?= $h($tgl_cetak_indo); ?></div>
                    <div>Kepala <?= $h($kop['kop_baris_3']); ?>,</div>
                    <div class="rk-sign-space"></div>
                    <div><strong><u><?= $h($kepsek_nama ?: '________________________'); ?></u></strong></div>
                    <div>NIP. <?= $h($kop['nip_kepala'] ?: '-'); ?></div>
                </div>
            </div>
        </article>
    </div>
</div>
</main>
</body>
</html>
