<?php
require_once __DIR__ . '/_init.php';
require_once dirname(__DIR__, 2) . '/config/tabungan.php';

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
tabungan_bootstrap($koneksi);

$bulan = trim((string)($_GET['bulan'] ?? ''));
if ($bulan !== '' && !preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $bulan = '';
}
$jenis = strtolower(trim((string)($_GET['jenis'] ?? '')));
if (!in_array($jenis, ['setor', 'tarik'], true)) {
    $jenis = '';
}

$ringkasan = tabungan_ringkasan_siswa($koneksi, $school_id, $id_siswa_login);
$semua_riwayat = tabungan_riwayat_siswa($koneksi, $school_id, $id_siswa_login, ['limit' => 500]);

/* Hitung saldo berjalan kronologis (terlama -> terbaru) lalu terapkan filter. */
$kronologis = array_reverse($semua_riwayat);
$running = 0;
foreach ($kronologis as &$it) {
    $nom = (int)($it['nominal'] ?? 0);
    if (($it['jenis'] ?? 'setor') === 'setor') {
        $running += $nom;
    } else {
        $running -= $nom;
    }
    $it['saldo_setelah'] = $running;
}
unset($it);

$riwayat_tampil = array_values(array_filter(array_reverse($kronologis), static function ($r) use ($bulan, $jenis): bool {
    if ($bulan !== '' && strncmp((string)($r['tanggal'] ?? ''), $bulan, 7) !== 0) {
        return false;
    }
    if ($jenis !== '' && ($r['jenis'] ?? '') !== $jenis) {
        return false;
    }
    return true;
}));

portal_layout_start('Tabungan Saya', 'tabungan');
?>
<style>
.tab-hero{
    background: linear-gradient(135deg, #065f46 0%, #0284c7 100%);
    color: #ffffff;
    border-radius: 18px;
    padding: 22px 24px;
    margin-bottom: 18px;
    box-shadow: 0 12px 28px rgba(4, 120, 87, 0.22);
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
}
.tab-hero-label{font-size:12.5px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;opacity:.88;margin-bottom:6px}
.tab-hero-saldo{font-size:34px;font-weight:800;line-height:1.1;letter-spacing:-.02em}
.tab-hero-meta{font-size:13px;opacity:.9;margin-top:8px}
.tab-hero-badge{background:rgba(255,255,255,0.16);border:1px solid rgba(255,255,255,0.28);padding:10px 14px;border-radius:12px;font-size:13px;font-weight:700}

.tab-stats-3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:20px}
.num{text-align:right !important;font-variant-numeric:tabular-nums;white-space:nowrap}

html[data-theme="cyber"] .tab-hero,html[data-ui-theme="cyber"] .tab-hero,
html[data-theme="neon"] .tab-hero,html[data-ui-theme="neon"] .tab-hero{
    background: linear-gradient(135deg, rgba(6, 95, 70, 0.92), rgba(2, 132, 199, 0.88));
    border: 1px solid rgba(0, 229, 255, 0.35);
    box-shadow: 0 12px 30px rgba(2, 6, 23, 0.55);
}
@media screen and (max-width:768px){
    .tab-hero-saldo{font-size:27px}
    .tab-stats-3{grid-template-columns:1fr}
}
</style>

<h1>💰 Tabungan Saya</h1>
<p class="portal-sub">Pantau nominal saldo tabungan dan catatan setoran maupun penarikan dari sekolah.</p>

<div class="tab-hero">
    <div>
        <div class="tab-hero-label">Saldo Tabungan Saat Ini</div>
        <div class="tab-hero-saldo"><?= ph(tabungan_format_rupiah($ringkasan['saldo'])) ?></div>
        <div class="tab-hero-meta">
            <?= ph($siswa_login['nama_siswa']) ?> &bull; <?= ph($kelas_label) ?>
            <?php if (!empty($ringkasan['last_transaksi'])): ?>
                &bull; Pembaruan terakhir: <?= ph(date('d/m/Y H:i', strtotime((string)$ringkasan['last_transaksi']))) ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="tab-hero-badge">
        💳 Kartu QR Siswa Terhubung
    </div>
</div>

<div class="tab-stats-3">
    <div class="stat-card stat-hadir">
        <div class="stat-num" style="font-size:21px;"><?= ph(tabungan_format_rupiah($ringkasan['total_setor'])) ?></div>
        <div class="stat-label">Total Setoran</div>
    </div>
    <div class="stat-card stat-sakit">
        <div class="stat-num" style="font-size:21px;"><?= ph(tabungan_format_rupiah($ringkasan['total_tarik'])) ?></div>
        <div class="stat-label">Total Penarikan</div>
    </div>
    <div class="stat-card stat-izin">
        <div class="stat-num" style="font-size:21px;"><?= (int)$ringkasan['jumlah_transaksi'] ?></div>
        <div class="stat-label">Jumlah Transaksi</div>
    </div>
</div>

<form method="get" class="portal-filter">
    <label for="bulanFilter">Bulan:</label>
    <input id="bulanFilter" type="month" name="bulan" value="<?= ph($bulan) ?>">
    <label for="jenisFilter">Jenis:</label>
    <select id="jenisFilter" name="jenis" style="height:40px;border:1px solid #dbe4ef;border-radius:10px;padding:0 12px;">
        <option value="">Semua</option>
        <option value="setor" <?= $jenis === 'setor' ? 'selected' : '' ?>>Setor</option>
        <option value="tarik" <?= $jenis === 'tarik' ? 'selected' : '' ?>>Tarik</option>
    </select>
    <button type="submit" class="portal-btn" style="margin-top:0;height:40px;">Tampilkan</button>
    <?php if ($bulan !== '' || $jenis !== ''): ?>
        <a href="tabungan.php" class="portal-btn" style="margin-top:0;height:40px;background:#64748b;">Reset</a>
    <?php endif; ?>
</form>

<div class="portal-card">
    <h2>📒 Riwayat Transaksi Tabungan (<?= count($riwayat_tampil) ?>)</h2>
    <?php if (empty($riwayat_tampil)): ?>
        <p class="portal-empty">Belum ada transaksi tabungan tercatat<?= $bulan !== '' ? ' pada bulan ' . ph($bulan) : '' ?>.</p>
    <?php else: ?>
        <div class="portal-table-wrap">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Jam</th>
                        <th>Jenis</th>
                        <th class="num">Nominal</th>
                        <th class="num">Saldo Setelah</th>
                        <th>Metode</th>
                        <th>Keterangan</th>
                        <th>Petugas</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($riwayat_tampil as $row): ?>
                        <?php $is_setor = ($row['jenis'] ?? 'setor') === 'setor'; ?>
                        <tr>
                            <td><?= ph(date('d/m/Y', strtotime((string)$row['tanggal']))) ?></td>
                            <td><?= ph(substr((string)($row['waktu'] ?? ''), 0, 5)) ?></td>
                            <td>
                                <span class="badge <?= $is_setor ? 'badge-hadir' : 'badge-sakit' ?>">
                                    <?= $is_setor ? '➕ Setor' : '➖ Tarik' ?>
                                </span>
                            </td>
                            <td class="num">
                                <strong><?= $is_setor ? '+' : '-' ?><?= ph(tabungan_format_rupiah((int)$row['nominal'])) ?></strong>
                            </td>
                            <td class="num">
                                <strong><?= ph(tabungan_format_rupiah((int)$row['saldo_setelah'])) ?></strong>
                            </td>
                            <td><?= ($row['metode'] ?? '') === 'scan_qr' ? '📷 Scan QR' : '✏️ Manual' ?></td>
                            <td><?= ph(($row['keterangan'] ?? '') !== '' ? $row['keterangan'] : '-') ?></td>
                            <td><?= ph(($row['petugas_nama'] ?? '') !== '' ? $row['petugas_nama'] : '-') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php portal_layout_end(); ?>
