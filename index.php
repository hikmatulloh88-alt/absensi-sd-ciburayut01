<?php
session_start();

require_once __DIR__ . "/config/auth.php";
wajib_login();

require_once __DIR__ . "/config/database.php";

$page_title = "Sistem Absensi Digital - SDN Ciburayut 01";
$menu_aktif = "dashboard";

$user_nama = $_SESSION['nama'] ?? $_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'Pengguna';
$user_role = $_SESSION['role'] ?? '';

function dash_safe_count(mysqli $db, string $table, string $where = ''): int
{
    $escTable = mysqli_real_escape_string($db, $table);
    $chk = @mysqli_query($db, "SHOW TABLES LIKE '$escTable'");
    if (!$chk || mysqli_num_rows($chk) === 0) {
        return 0;
    }
    $sql = "SELECT COUNT(*) AS total FROM `$table`" . ($where !== '' ? " WHERE $where" : '');
    try {
        $res = @mysqli_query($db, $sql);
        if ($res && ($row = mysqli_fetch_assoc($res))) {
            return (int)($row['total'] ?? 0);
        }
    } catch (Throwable $e) {
        return 0;
    }
    return 0;
}

$total_siswa = 0;
$total_guru = 0;
$hadir_hari_ini = 0;
$izin_hari_ini = 0;
$sakit_hari_ini = 0;
$terlambat_hari_ini = 0;
$alpa_hari_ini = 0;
$belum_absen = 0;

if (isset($koneksi) && $koneksi instanceof mysqli) {
    $total_siswa = dash_safe_count($koneksi, 'siswa', "status_siswa = 'Aktif'");
    if ($total_siswa === 0) {
        $total_siswa = dash_safe_count($koneksi, 'siswa');
    }
    $total_guru = dash_safe_count($koneksi, 'guru');

    $today = date('Y-m-d');
    $absensi_table = null;
    foreach (['absensi_siswa', 'absensi'] as $cand) {
        $chk = @mysqli_query($koneksi, "SHOW TABLES LIKE '$cand'");
        if ($chk && mysqli_num_rows($chk) > 0) {
            $absensi_table = $cand;
            break;
        }
    }
    if ($absensi_table !== null) {
        $hadir_hari_ini     = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('hadir','h')");
        $izin_hari_ini      = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('izin','i')");
        $sakit_hari_ini     = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('sakit','s')");
        $terlambat_hari_ini = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('terlambat','telat')");
        $alpa_hari_ini      = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('alpa','alpha','a')");
        $sudah_absen = $hadir_hari_ini + $izin_hari_ini + $sakit_hari_ini + $terlambat_hari_ini + $alpa_hari_ini;
        $belum_absen = max(0, $total_siswa - $sudah_absen);
    } else {
        $belum_absen = $total_siswa;
    }
}

require_once __DIR__ . "/includes/header.php";
require_once __DIR__ . "/includes/sidebar.php";
?>

<main class="main-content">
    <section class="dash-hero">
        <div>
            <span class="dash-hero-badge">● <?= htmlspecialchars(strtoupper((string)$user_role ?: 'PENGGUNA'), ENT_QUOTES, 'UTF-8'); ?> · <?= number_format($total_siswa, 0, ',', '.'); ?> Siswa &amp; <?= number_format($total_guru, 0, ',', '.'); ?> Guru</span>
            <h1>Sistem Absensi Digital - SDN Ciburayut 01</h1>
            <p>Selamat datang, <strong><?= htmlspecialchars((string)$user_nama, ENT_QUOTES, 'UTF-8'); ?></strong>. Pantau kehadiran harian siswa dan guru secara cepat dan akurat.</p>
        </div>
        <div class="dash-clock-box">
            <div class="dash-clock-time" id="dashClock">--:--:--</div>
            <div class="dash-clock-date" id="dashDate">Memuat tanggal...</div>
        </div>
    </section>

    <h3 class="dash-section-title">Ringkasan Kehadiran Hari Ini</h3>
    <section class="dash-stats-grid" aria-label="Statistik Kehadiran Hari Ini">
        <article class="dash-stat-card glass st-hadir">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Total Hadir</span>
                <div class="dash-stat-icon hadir">✅</div>
            </div>
            <div class="dash-stat-value"><?= number_format($hadir_hari_ini, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Siswa hadir hari ini</div>
        </article>

        <article class="dash-stat-card glass st-izin">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Izin</span>
                <div class="dash-stat-icon izin">📝</div>
            </div>
            <div class="dash-stat-value"><?= number_format($izin_hari_ini, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Siswa berizin hari ini</div>
        </article>

        <article class="dash-stat-card glass st-sakit">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Sakit</span>
                <div class="dash-stat-icon sakit">🤒</div>
            </div>
            <div class="dash-stat-value"><?= number_format($sakit_hari_ini, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Siswa sakit hari ini</div>
        </article>

        <article class="dash-stat-card glass st-telat">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Terlambat</span>
                <div class="dash-stat-icon telat">⏱️</div>
            </div>
            <div class="dash-stat-value"><?= number_format($terlambat_hari_ini, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Datang terlambat</div>
        </article>

        <article class="dash-stat-card glass st-belum">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Belum Absen</span>
                <div class="dash-stat-icon belum">⏳</div>
            </div>
            <div class="dash-stat-value"><?= number_format($belum_absen, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Alpa: <?= number_format($alpa_hari_ini, 0, ',', '.'); ?> · Belum tercatat</div>
        </article>
    </section>

    <h3 class="dash-section-title">Aksi Utama Absensi &amp; Administrasi</h3>
    <section class="dash-actions-grid" aria-label="Menu Cepat">
        <a href="/absensi_sd/modules/absensi/index.php" class="dash-action-card primary-cta">
            <div class="dash-action-icon">📋</div>
            <div class="dash-action-meta">
                <h3>Input Absensi Siswa</h3>
                <p>Check-In / catat kehadiran kelas</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/absensi/scan_qr.php" class="dash-action-card glass">
            <div class="dash-action-icon">📷</div>
            <div class="dash-action-meta">
                <h3>Scan Kartu QR</h3>
                <p>Absensi cepat lewat kamera HP</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/absensi/absensi_wajah_siswa.php" class="dash-action-card glass">
            <div class="dash-action-icon">🤳</div>
            <div class="dash-action-meta">
                <h3>Absensi Wajah</h3>
                <p>Presensi kamera deteksi wajah</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/guru/absensi.php" class="dash-action-card glass">
            <div class="dash-action-icon">🧑‍🏫</div>
            <div class="dash-action-meta">
                <h3>Absensi Guru &amp; Staf</h3>
                <p>Check-In / Check-Out GTK</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/rekap/index.php" class="dash-action-card glass">
            <div class="dash-action-icon">📊</div>
            <div class="dash-action-meta">
                <h3>Rekap &amp; Export CSV</h3>
                <p>Filter tanggal, cari nama, ekspor</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/laporan/pusat_cetak.php" class="dash-action-card glass">
            <div class="dash-action-icon">🖨️</div>
            <div class="dash-action-meta">
                <h3>Pusat Cetak &amp; e-Rapor</h3>
                <p>e-Rapor, Buku Induk S-4, Kartu</p>
            </div>
        </a>
    </section>
</main>

<script>
(function () {
    const timeEl = document.getElementById('dashClock');
    const dateEl = document.getElementById('dashDate');
    if (!timeEl || !dateEl) return;
    function updateClock() {
        const now = new Date();
        timeEl.textContent = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        dateEl.textContent = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    }
    updateClock();
    setInterval(updateClock, 1000);
})();
</script>
</body>
</html>
