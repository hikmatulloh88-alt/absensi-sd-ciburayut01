<?php
session_start();

require_once __DIR__ . "/config/auth.php";
wajib_login();

require_once __DIR__ . "/config/database.php";

$page_title = "Dashboard - Absensi SDN Ciburayut 01";
$menu_aktif = "dashboard";

$user_nama = $_SESSION['nama'] ?? $_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'Pengguna';
$user_role = $_SESSION['role'] ?? '';

/**
 * Hitung jumlah baris secara aman tanpa memicu fatal error jika tabel/kolom berbeda.
 */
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

if (isset($koneksi) && $koneksi instanceof mysqli) {
    $total_siswa = dash_safe_count($koneksi, 'siswa', "status = 'aktif'");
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
        $hadir_hari_ini = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('hadir','h','terlambat')");
        $izin_hari_ini  = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('izin','sakit','i','s')");
    }
}

require_once __DIR__ . "/includes/header.php";
require_once __DIR__ . "/includes/sidebar.php";
?>

<main class="main-content">
    <div class="page-head">
        <div>
            <h1>Dashboard</h1>
            <p>Ringkasan aktivitas &amp; sistem administrasi SDN Ciburayut 01.</p>
        </div>
    </div>

    <section class="dash-hero glass">
        <div>
            <span class="dash-hero-badge">● Sistem Aktif · <?= htmlspecialchars(strtoupper((string)$user_role ?: 'PENGGUNA'), ENT_QUOTES, 'UTF-8'); ?></span>
            <h2>Selamat Datang, <?= htmlspecialchars((string)$user_nama, ENT_QUOTES, 'UTF-8'); ?> 👋</h2>
            <p>Kelola data siswa, guru, presensi harian, dan laporan sekolah dalam satu tampilan modern.</p>
        </div>
        <div class="dash-clock-box">
            <div class="dash-clock-time" id="dashClock">--:--:--</div>
            <div class="dash-clock-date" id="dashDate">Memuat tanggal...</div>
        </div>
    </section>

    <section class="dash-stats-grid" aria-label="Statistik Sekolah">
        <article class="dash-stat-card glass">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Total Siswa</span>
                <div class="dash-stat-icon cyan">🎓</div>
            </div>
            <div class="dash-stat-value"><?= number_format($total_siswa, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Peserta didik terdaftar</div>
        </article>

        <article class="dash-stat-card glass">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Total Guru</span>
                <div class="dash-stat-icon indigo">🧑‍🏫</div>
            </div>
            <div class="dash-stat-value"><?= number_format($total_guru, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Tenaga pendidik &amp; GTK</div>
        </article>

        <article class="dash-stat-card glass">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Hadir Hari Ini</span>
                <div class="dash-stat-icon emerald">✅</div>
            </div>
            <div class="dash-stat-value"><?= number_format($hadir_hari_ini, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Presensi tercatat hari ini</div>
        </article>

        <article class="dash-stat-card glass">
            <div class="dash-stat-top">
                <span class="dash-stat-label">Izin / Sakit</span>
                <div class="dash-stat-icon pink">📝</div>
            </div>
            <div class="dash-stat-value"><?= number_format($izin_hari_ini, 0, ',', '.'); ?></div>
            <div class="dash-stat-sub">Ketidakhadiran berizin hari ini</div>
        </article>
    </section>

    <h3 class="dash-section-title">Akses Cepat</h3>
    <section class="dash-actions-grid" aria-label="Menu Cepat">
        <a href="/absensi_sd/modules/absensi/index.php" class="dash-action-card glass">
            <div class="dash-action-icon">📋</div>
            <div class="dash-action-meta">
                <h3>Absensi Harian</h3>
                <p>Input &amp; pantau kehadiran siswa</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/absensi/scan_qr.php" class="dash-action-card glass">
            <div class="dash-action-icon">📷</div>
            <div class="dash-action-meta">
                <h3>Scan Kartu QR</h3>
                <p>Presensi cepat menggunakan kamera</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/rekap/index.php" class="dash-action-card glass">
            <div class="dash-action-icon">📊</div>
            <div class="dash-action-meta">
                <h3>Rekap Absensi</h3>
                <p>Statistik kehadiran bulanan</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/siswa/index.php" class="dash-action-card glass">
            <div class="dash-action-icon">👨‍🎓</div>
            <div class="dash-action-meta">
                <h3>Data Siswa</h3>
                <p>Kelola profil &amp; kelas peserta didik</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/laporan/pusat_cetak.php" class="dash-action-card glass">
            <div class="dash-action-icon">🖨️</div>
            <div class="dash-action-meta">
                <h3>Pusat Cetak</h3>
                <p>Cetak absen kelas &amp; laporan</p>
            </div>
        </a>

        <a href="/absensi_sd/modules/surat_izin/index.php" class="dash-action-card glass">
            <div class="dash-action-icon">✉️</div>
            <div class="dash-action-meta">
                <h3>Surat Izin</h3>
                <p>Kelola pengajuan izin &amp; sakit</p>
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
