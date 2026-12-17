<?php
require_once __DIR__ . '/_init.php';
require_once dirname(__DIR__, 2) . '/config/tabungan.php';

$bulan = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $bulan)) { $bulan = date('Y-m'); }

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$ringkasan_tabungan = tabungan_ringkasan_siswa($koneksi, $school_id, $id_siswa_login);
$rekap = [];
$st = mysqli_prepare(
    $koneksi,
    "SELECT tanggal, status, keterangan FROM absensi_siswa
     WHERE id_siswa = ? AND school_id = ? AND DATE_FORMAT(tanggal, '%Y-%m') = ?
     ORDER BY tanggal ASC"
);
mysqli_stmt_bind_param($st, 'iis', $id_siswa_login, $school_id, $bulan);
mysqli_stmt_execute($st);
$res = mysqli_stmt_get_result($st);
if ($res) { while ($r = mysqli_fetch_assoc($res)) { $rekap[] = $r; } }

$total = ['Hadir' => 0, 'Sakit' => 0, 'Izin' => 0, 'Alpa' => 0];
foreach ($rekap as $r) {
    if (isset($total[$r['status']])) { $total[$r['status']]++; }
}

portal_layout_start('Rekap Absensi', 'absensi');
?>
<h1>🗓️ Rekap Absensi Saya</h1>
<p class="portal-sub">Riwayat kehadiran pribadi. Pilih bulan untuk melihat periode lain.</p>

<div class="portal-card" style="background:linear-gradient(135deg,#065f46,#0284c7);color:#fff;display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;padding:18px 22px;">
    <div>
        <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;opacity:.88;">💰 Saldo Tabungan Saya</div>
        <div style="font-size:28px;font-weight:800;margin-top:4px;"><?= ph(tabungan_format_rupiah($ringkasan_tabungan['saldo'])) ?></div>
        <div style="font-size:12.5px;opacity:.9;margin-top:4px;">
            Total Setor <?= ph(tabungan_format_rupiah($ringkasan_tabungan['total_setor'])) ?> &bull;
            Total Tarik <?= ph(tabungan_format_rupiah($ringkasan_tabungan['total_tarik'])) ?>
        </div>
    </div>
    <a href="tabungan.php" class="portal-btn" style="background:rgba(255,255,255,0.18);border:1px solid rgba(255,255,255,0.35);margin-top:0;">📒 Lihat Mutasi Tabungan →</a>
</div>

<form method="get" class="portal-filter">
    <label>Bulan</label>
    <input type="month" name="bulan" value="<?=ph($bulan)?>" onchange="this.form.submit()">
</form>

<div class="portal-stats">
    <div class="stat-card stat-hadir"><div class="stat-num"><?=$total['Hadir']?></div><div class="stat-label">Hadir</div></div>
    <div class="stat-card stat-sakit"><div class="stat-num"><?=$total['Sakit']?></div><div class="stat-label">Sakit</div></div>
    <div class="stat-card stat-izin"><div class="stat-num"><?=$total['Izin']?></div><div class="stat-label">Izin</div></div>
    <div class="stat-card stat-alpa"><div class="stat-num"><?=$total['Alpa']?></div><div class="stat-label">Alpa</div></div>
</div>

<div class="portal-card">
    <?php if (!$rekap): ?>
        <p class="portal-empty">Belum ada data absensi pada bulan ini.</p>
    <?php else: ?>
    <div class="portal-table-wrap">
    <table class="portal-table">
        <thead><tr><th>Tanggal</th><th>Status</th><th>Keterangan</th></tr></thead>
        <tbody>
        <?php foreach ($rekap as $r): ?>
            <tr>
                <td><?=date('d-m-Y', strtotime($r['tanggal']))?></td>
                <td><span class="badge badge-<?=strtolower($r['status'])?>"><?=ph($r['status'])?></span></td>
                <td><?=ph($r['keterangan'] ?: '-')?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>
<?php portal_layout_end(); ?>
