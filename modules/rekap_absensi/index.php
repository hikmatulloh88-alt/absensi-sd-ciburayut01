
<?php
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('admin', 'operator');
require_once __DIR__ . '/../../config/database.php';

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01'];
$nama_sekolah_ra = strtoupper(trim((string)($school_ctx['nama_sekolah'] ?? 'SDN CIBURAYUT 01'))) ?: 'SDN CIBURAYUT 01';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Laporan Absensi';
$menu_aktif = 'rekap_absensi';

$kelas_filter = $_GET['kelas'] ?? '';
$tgl_mulai = $_GET['tgl_mulai'] ?? '';
$tgl_selesai = $_GET['tgl_selesai'] ?? '';

$kelas_opts = [];
$qko = @mysqli_query($koneksi, "SELECT nama_kelas FROM kelas WHERE status='Aktif' AND school_id=$school_id ORDER BY tingkat ASC, nama_kelas ASC");
if ($qko) while ($rk = mysqli_fetch_assoc($qko)) $kelas_opts[] = (string)$rk['nama_kelas'];

$where = " AND s.status_siswa = 'Aktif' AND s.school_id = $school_id AND a.school_id = $school_id";
$where_params = [];

if ($kelas_filter) {
    $where .= " AND k.nama_kelas = ?";
    $where_params[] = $kelas_filter;
}
if ($tgl_mulai) {
    $where .= " AND a.tanggal >= ?";
    $where_params[] = $tgl_mulai;
}
if ($tgl_selesai) {
    $where .= " AND a.tanggal <= ?";
    $where_params[] = $tgl_selesai;
}

$stmt = mysqli_prepare($koneksi,
    "SELECT a.id_absensi, a.tanggal, a.status, a.keterangan,
           s.nama_siswa, s.nis, k.nama_kelas,
           g_wali.nama AS nama_wali_kelas, g_wali.nip AS nip_wali_kelas
     FROM absensi_siswa a
     JOIN siswa s ON a.id_siswa = s.id_siswa
     JOIN kelas k ON s.id_kelas = k.id_kelas
     LEFT JOIN guru g_wali ON k.id_wali_kelas = g_wali.id_guru
     WHERE 1=1 " . $where . "
     ORDER BY a.tanggal DESC, s.nama_siswa ASC");
if (count($where_params) > 0) {
    $param_types = str_repeat('s', count($where_params));
    mysqli_stmt_bind_param($stmt, $param_types, ...$where_params);
}
mysqli_stmt_execute($stmt);
$rekap_res = mysqli_stmt_get_result($stmt);
$rekap = $rekap_res ? mysqli_fetch_all($rekap_res, MYSQLI_ASSOC) : [];

$stats = ['Hadir' => 0, 'Sakit' => 0, 'Izin' => 0, 'Alpa' => 0];
foreach ($rekap as $r) {
    if (isset($stats[$r['status']])) { $stats[$r['status']]++; }
}

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_absensi_' . date('Y-m-d') . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Tanggal', 'Nama Siswa', 'NIS', 'Kelas', 'Nama Wali Kelas', 'NIP Wali', 'Status', 'Keterangan']);
    foreach ($rekap as $r) {
        fputcsv($output, [
            date('d-m-Y', strtotime($r['tanggal'])),
            (string)$r['nama_siswa'],
            (string)($r['nis'] ?: '-'),
            (string)$r['nama_kelas'],
            (string)($r['nama_wali_kelas'] ?: '-'),
            (string)($r['nip_wali_kelas'] ?: '-'),
            ucfirst($r['status']),
            (string)($r['keterangan'] ?: '-')
        ]);
    }
    fclose($output);
    exit;
}
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>
<style>
.portal-table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.portal-table { width: 100%; border-collapse: collapse; min-width: 680px; }
.portal-table th, .portal-table td { padding: 10px 12px; text-align: left; }
.ra-filter-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.ra-stat-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin: 20px 0; }
.stat-card { padding: 16px; border-radius: 16px; text-align: center; }
.stat-card .stat-num { font-size: 24px; font-weight: 800; display: block; margin-bottom: 4px; }
.stat-card .stat-label { font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; }
.badge { padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
.badge-hadir { background: #d1fae5; color: #047857; }
.badge-sakit { background: #ffedd5; color: #c2410c; }
.badge-izin { background: #fef3c7; color: #b45309; }
.badge-alpa { background: #fee2e2; color: #b91c1c; }
html[data-theme="cyber"] .badge-hadir, html[data-ui-theme="cyber"] .badge-hadir, html[data-theme="neon"] .badge-hadir, html[data-ui-theme="neon"] .badge-hadir { background: rgba(16, 185, 129, 0.22) !important; color: #6ee7b7 !important; }
html[data-theme="cyber"] .badge-sakit, html[data-ui-theme="cyber"] .badge-sakit, html[data-theme="neon"] .badge-sakit, html[data-ui-theme="neon"] .badge-sakit { background: rgba(249, 115, 22, 0.22) !important; color: #fdba74 !important; }
html[data-theme="cyber"] .badge-izin, html[data-ui-theme="cyber"] .badge-izin, html[data-theme="neon"] .badge-izin, html[data-ui-theme="neon"] .badge-izin { background: rgba(255, 179, 0, 0.20) !important; color: #fde68a !important; }
html[data-theme="cyber"] .badge-alpa, html[data-ui-theme="cyber"] .badge-alpa, html[data-theme="neon"] .badge-alpa, html[data-ui-theme="neon"] .badge-alpa { background: rgba(244, 63, 94, 0.22) !important; color: #fda4af !important; }
.no-data { padding: 40px 20px; text-align: center; color: var(--play-muted, #475569); }
.ra-print-head { display: none; }
@media print {
    @page { size: A4 landscape; margin: 10mm; }
    html, body { background: #fff !important; color: #000 !important; margin: 0 !important; padding: 0 !important; }
    .sidebar, .mobile-menu-toggle, .sidebar-overlay, .playful-orbs, .page-nav-bar, .top-right-tools, .app-toast-wrap, .no-print, .page-head { display: none !important; }
    .main-content { margin: 0 !important; padding: 0 !important; background: #fff !important; }
    .ra-print-head { display: block !important; text-align: center; margin: 0 0 10px; padding-bottom: 7px; border-bottom: 2px solid #000; }
    .ra-print-head h2 { margin: 0; font-size: 14pt; color: #000 !important; }
    .ra-print-head p { margin: 3px 0 0; font-size: 9.5pt; color: #000 !important; }
    .ra-stat-grid { margin: 8px 0 12px !important; gap: 8px !important; }
    .stat-card, .glass-card { background: #fff !important; color: #000 !important; border: 1px solid #000 !important; box-shadow: none !important; border-radius: 4px !important; }
    .glass-card.ra-table-card { border: 0 !important; padding: 0 !important; }
    .portal-table-wrap { overflow: visible !important; }
    .portal-table { min-width: 0 !important; width: 100% !important; border-collapse: collapse !important; font-size: 8.5pt !important; }
    .portal-table thead { display: table-header-group !important; }
    .portal-table tr { break-inside: avoid !important; page-break-inside: avoid !important; }
    .portal-table th, .portal-table td { border: 1px solid #000 !important; padding: 4px 6px !important; color: #000 !important; background: #fff !important; }
    .portal-table th { background: #f1f5f9 !important; font-weight: 700 !important; }
    .badge { background: transparent !important; border: 0 !important; padding: 0 !important; color: #000 !important; }
}
@media screen and (max-width: 768px) {
    .ra-filter-grid { grid-template-columns: 1fr; }
    .ra-stat-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media screen and (max-width: 480px) {
    .ra-stat-grid { grid-template-columns: 1fr; }
}
</style>
<main class="main-content">
        <div class="page-head">
            <div>
                <h1>📊 Laporan Absensi</h1>
                <p>Absensi Siswa per Kelas &amp; Periode</p>
            </div>
        </div>
        <div class="ra-print-head">
            <h2>LAPORAN ABSENSI SISWA</h2>
            <p><?=htmlspecialchars($nama_sekolah_ra)?><?= $kelas_filter !== '' ? ' — ' . htmlspecialchars(function_exists('sicibu_format_kelas') ? sicibu_format_kelas($kelas_filter) : $kelas_filter) : '' ?><?= ($tgl_mulai || $tgl_selesai) ? ' · Periode ' . htmlspecialchars($tgl_mulai ?: '...') . ' s.d. ' . htmlspecialchars($tgl_selesai ?: '...') : '' ?></p>
        </div>
        <div class="glass-card no-print" style="padding:20px;margin-bottom:18px;">
            <h2 style="margin-top:0">Filter Laporan</h2>
            <form method="get" class="filter-form">
                <div class="ra-filter-grid">
                    <div><label>Kelas</label> <select name="kelas" class="fc form-select" onchange="this.form.submit()"><option value="">-- Semua Kelas Aktif --</option><?php foreach ($kelas_opts as $ko): ?><option value="<?=htmlspecialchars($ko)?>" <?=$kelas_filter===$ko?'selected':''?>><?=htmlspecialchars($ko)?></option><?php endforeach; ?></select></div>
                    <div><label>Periode</label> <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><input type="date" name="tgl_mulai" value="<?=htmlspecialchars($tgl_mulai)?>" class="fc form-input"> <span>s.d.</span> <input type="date" name="tgl_selesai" value="<?=htmlspecialchars($tgl_selesai)?>" class="fc form-input"></div></div>
                </div>
                <div style="margin-top: 12px; display: flex; gap: 8px; flex-wrap:wrap;"><button type="submit" class="btn btn-primary">🔎 Tampilkan</button> <a href="?" class="btn btn-secondary">↺ Reset</a></div>
            </form>
        </div>
        <div class="ra-stat-grid">
            <div class="stat-card glass-card"><div class="stat-num"><?=$stats['Hadir']?></div><div class="stat-label">Hadir</div></div>
            <div class="stat-card glass-card"><div class="stat-num"><?=$stats['Sakit']?></div><div class="stat-label">Sakit</div></div>
            <div class="stat-card glass-card"><div class="stat-num"><?=$stats['Izin']?></div><div class="stat-label">Izin</div></div>
            <div class="stat-card glass-card"><div class="stat-num"><?=$stats['Alpa']?></div><div class="stat-label">Alpa</div></div>
        </div>

        <!-- Export & Print Buttons -->
        <?php if ($rekap): ?>
            <div class="no-print" style="margin: 20px 0; display:flex; gap:10px; flex-wrap:wrap;">
                <a href="?export=csv&<?=http_build_query(array_filter(['kelas' => $kelas_filter, 'tgl_mulai' => $tgl_mulai, 'tgl_selesai' => $tgl_selesai]))?>" class="btn btn-primary" style="background: linear-gradient(135deg,#10b981,#059669); padding: 10px 18px; font-size: 13px;">
                    📥 Export CSV
                </a>
                <button type="button" onclick="window.print()" class="btn btn-primary" style="padding: 10px 18px; font-size: 13px;">
                    🖨️ Cetak Laporan
                </button>
            </div>
        <?php endif; ?>
        <?php if ($rekap): ?>
            <div class="glass-card ra-table-card" style="padding:20px;">
                <div class="no-print" style="margin-bottom:12px;">
                    <h3 style="margin:0">📋 Detail Absensi <?=count($rekap)?> Entri</h3>
                </div>
                <div class="portal-table-wrap">
                    <table class="portal-table data-table">
                        <thead><tr><th>Tanggal</th><th>Siswa</th><th>Kelas</th><th>Nama Wali</th><th>NIP TTD</th><th>Status</th><th>Keterangan</th></tr></thead>
                        <tbody>
                        <?php foreach ($rekap as $r): ?>
                            <tr><td><?=date('d-m-Y', strtotime($r['tanggal']))?></td>
                                <td><?=htmlspecialchars($r['nama_siswa'])?></td>
                                <td><?=htmlspecialchars($r['nama_kelas'])?></td>
                                <td><?=htmlspecialchars($r['nama_wali_kelas'] ?: '-')?></td>
                                <td><?=htmlspecialchars($r['nip_wali_kelas'] ?: '-')?></td>
                                <td><span class="badge badge-<?=strtolower($r['status'])?>"><?=ucfirst($r['status'])?></span></td>
                                <td><?=htmlspecialchars($r['keterangan'] ?: '-')?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else: ?>
            <div class="glass-card no-data"><h3>📭 Tidak ada data absensi</h3><p>Ubah filter kelas atau periode untuk melihat data.</p></div>
        <?php endif; ?>
    </main>
</body>
</html>