
<?php
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('admin', 'operator');
require_once __DIR__ . '/../../config/database.php';

$page_title = 'Laporan Absensi - Absensi SDN Ciburayut 01';
$menu_aktif = 'rekap_absensi';

$kelas_filter = $_GET['kelas'] ?? '';
$tgl_mulai = $_GET['tgl_mulai'] ?? '';
$tgl_selesai = $_GET['tgl_selesai'] ?? '';

$where = "";
$where_params = [];

if ($kelas_filter) {
    $where .= " AND s.nama_kelas = ?";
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
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?=htmlspecialchars($page_title)?> - SDN CIBURAYUT 01</title>
    <link rel="stylesheet" href="/absensi_sd/style.css">
    <style>
        .portal-table th, .portal-table td {padding: 8px 12px; text-align: left; border-bottom: 1px solid #e2e8f0;}
        .portal-table th {background: #f8f9fc; font-weight: 600; color: #1e293b;}
        .stat-card {background: #fff; padding: 16px; border-radius: 10px; min-width: 80px; text-align: center; box-shadow: 0 1px 3px rgba(0,0,0,0.05);}
        .stat-card .stat-num {font-size: 24px; font-weight: 700; color: #1e293b; display: block; margin-bottom: 4px;}
        .stat-card .stat-label {font-size: 12px; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px;}
        .badge {padding: 3px 8px; border-radius: 12px; font-size: 11px; font-weight: 600; text-transform: uppercase;}
        .badge-hadir {background: #d1fae5; color: #059669;}
        .badge-sakit {background: #fecaca; color: #dc2626;}
        .badge-izin {background: #fef3c7; color: #d97706;}
        .badge-alpa {background: #fee2e2; color: #b91c1c;}
        .filter-chip {display: inline-block; padding: 6px 12px; background: #e2e8f0; border-radius: 20px; font-size: 12px; color: #475569; margin: 4px;}
        .filter-chip.selected {background: #3b82f6; color: white;}
        .no-data {padding: 40px 20px; text-align: center; color: #64748b;}
    </style>
</head>
<body>
<div class="admin-container">
    <?php require_once __DIR__ . '/../../includes/header.php'; ?>
    <?php require_once __DIR__ . '/../../includes/sidebar.php'; ?>
    <main class="main-content">
        <div class="page-head">
            <div>
                <h1>📊 Laporan Absensi</h1>
                <p>Absensi Siswa per Kelas & Periode</p>
            </div>
        </div>
        <div class="welcome-card glass">
            <h2>Filter Laporan</h2>
            <form method="get" class="filter-form" style="max-width: 600px;">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div><label>Kelas</label> <select name="kelas" class="form-select" onchange="this.form.submit()"><option value="">-- Pilih Kelas --</option></select></div>
                    <div><label>Periode</label> <input type="date" name="tgl_mulai" class="form-input"> <span style="margin-left: 8px;">s.d.</span> <input type="date" name="tgl_selesai" class="form-input"></div>
                </div>
                <div style="margin-top: 12px; display: flex; gap: 8px;"><button type="submit" class="btn btn-primary">Tampilkan</button> <a href="?" class="btn btn-secondary">Reset</a></div>
            </form>
        </div>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 12px; margin: 24px 0;">
            <div class="stat-card"><div class="stat-num"><?=$stats['Hadir']?></div><div class="stat-label">Hadir</div></div>
            <div class="stat-card"><div class="stat-num"><?=$stats['Sakit']?></div><div class="stat-label">Sakit</div></div>
            <div class="stat-card"><div class="stat-num"><?=$stats['Izin']?></div><div class="stat-label">Izin</div></div>
            <div class="stat-card"><div class="stat-num"><?=$stats['Alpa']?></div><div class="stat-label">Alpa</div></div>
        </div>

        <!-- Export Button -->
        <?php if ($rekap): ?>
            <div style="margin: 24px 0;">
                <a href="?export=csv&<?=http_build_query(array_filter([['kelas'] => $kelas_filter, ['tgl_mulai'] => $tgl_mulai, ['tgl_selesai'] => $tgl_selesai]))?>" class="btn btn-secondary" style="background: #10b981; padding: 8px 16px; font-size: 13px;">
                    📥 Export CSV
                </a>
            </div>
        <?php endif; ?>
        <?php if ($rekap): ?>
            <div class="portal-card">
                <div class="portal-card-header">
                    <h3>📋 Detail Absensi <?=count($rekap)?> Entri</h3>
                </div>
                <div class="portal-table-wrap">
                    <table class="portal-table">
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
            <div class="no-data"><h3>📭 Tidak ada data absensi</h3><p>Ubah filter kelas atau periode untuk melihat data.</p></div>
        <?php endif; ?>
    </main>
</div>

</body>
</html>