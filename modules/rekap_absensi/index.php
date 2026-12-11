
<?php
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('admin', 'operator');
require_once __DIR__ . '/../../config/database.php';

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU'];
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
$rekap = mysqli_stmt_get_result($stmt);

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
            htmlspecialchars($r['nama_siswa']),
            htmlspecialchars($r['nis'] ?: '-'),
            htmlspecialchars($r['nama_kelas']),
            htmlspecialchars($r['nama_wali_kelas'] ?: '-'),
            htmlspecialchars($r['nip_wali_kelas'] ?: '-'),
            ucfirst($r['status']),
            htmlspecialchars($r['keterangan'] ?: '-')
        ]);
    }
    fclose($output);
    exit;
}
?>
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
.badge-hadir { background: #d1fae5; color: #059669; }
.badge-sakit { background: #fecaca; color: #dc2626; }
.badge-izin { background: #fef3c7; color: #d97706; }
.badge-alpa { background: #fee2e2; color: #b91c1c; }
.no-data { padding: 40px 20px; text-align: center; }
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
        <div class="glass-card" style="padding:20px;margin-bottom:18px;">
            <h2 style="margin-top:0">Filter Laporan</h2>
            <form method="get" class="filter-form">
                <div class="ra-filter-grid">
                    <div><label>Kelas</label> <select name="kelas" class="fc form-select" onchange="this.form.submit()"><option value="">-- Semua Kelas Aktif --</option><?php foreach ($kelas_opts as $ko): ?><option value="<?=htmlspecialchars($ko)?>" <?=$kelas_filter===$ko?'selected':''?>><?=htmlspecialchars($ko)?></option><?php endforeach; ?></select></div>
                    <div><label>Periode</label> <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><input type="date" name="tgl_mulai" class="fc form-input"> <span>s.d.</span> <input type="date" name="tgl_selesai" class="fc form-input"></div></div>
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

        <!-- Export Button -->
        <?php if ($rekap): ?>
            <div style="margin: 20px 0;">
                <a href="?export=csv&<?=http_build_query(array_filter(['kelas' => $kelas_filter, 'tgl_mulai' => $tgl_mulai, 'tgl_selesai' => $tgl_selesai]))?>" class="btn btn-primary" style="background: linear-gradient(135deg,#10b981,#059669); padding: 10px 18px; font-size: 13px;">
                    📥 Export CSV
                </a>
            </div>
        <?php endif; ?>
        <?php if ($rekap): ?>
            <div class="glass-card" style="padding:20px;">
                <div style="margin-bottom:12px;">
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