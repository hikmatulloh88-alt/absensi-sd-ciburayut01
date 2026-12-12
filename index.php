<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/auth.php";
wajib_login();

require_once __DIR__ . "/config/database.php";
if (isset($koneksi) && $koneksi instanceof mysqli && !function_exists('app_current_school')) {
    $_sb_idx = __DIR__ . "/config/schema_bootstrap.php";
    if (is_file($_sb_idx)) { require_once $_sb_idx; }
}

$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school')) ? app_current_school($koneksi) : ['id' => 1, 'nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN Ciburayut 01', 'tagline_aplikasi' => 'Sistem Informasi Cerdas Administrasi & Buku Induk'];
$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$menu_aktif = "dashboard";
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . " — " . ($school_ctx['nama_sekolah'] ?? 'SDN Ciburayut 01');

$user_nama = $_SESSION['nama'] ?? $_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'Pengguna';
$user_role = $_SESSION['role'] ?? '';

function dash_safe_count(mysqli $db, string $table, string $where = '', int $schoolId = 1): int
{
    try {
        $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        if ($safeTable === '') return 0;
        $escTable = mysqli_real_escape_string($db, $safeTable);
        $chk = @mysqli_query($db, "SHOW TABLES LIKE '$escTable'");
        if (!$chk || mysqli_num_rows($chk) === 0) {
            return 0;
        }
        $colChk = @mysqli_query($db, "SHOW COLUMNS FROM `$safeTable` LIKE 'school_id'");
        $hasSch = ($colChk && mysqli_num_rows($colChk) > 0);
        $clauses = [];
        if ($hasSch) {
            $clauses[] = "school_id = " . (int)$schoolId;
        }
        if ($where !== '') {
            $clauses[] = "($where)";
        }
        $sql = "SELECT COUNT(*) AS total FROM `$safeTable`" . ($clauses ? " WHERE " . implode(' AND ', $clauses) : '');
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
    $total_siswa = dash_safe_count($koneksi, 'siswa', "status_siswa = 'Aktif'", $school_id);
    if ($total_siswa === 0) {
        $total_siswa = dash_safe_count($koneksi, 'siswa', '', $school_id);
    }
    $total_guru = dash_safe_count($koneksi, 'guru', '', $school_id);

    $today = date('Y-m-d');
    $absensi_table = null;
    try {
        foreach (['absensi_siswa', 'absensi'] as $cand) {
            $chk = @mysqli_query($db = $koneksi, "SHOW TABLES LIKE '$cand'");
            if ($chk && mysqli_num_rows($chk) > 0) {
                $absensi_table = $cand;
                break;
            }
        }
    } catch (Throwable $e) {
        $absensi_table = null;
    }
    if ($absensi_table !== null) {
        $hadir_hari_ini     = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('hadir','h')", $school_id);
        $izin_hari_ini      = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('izin','i')", $school_id);
        $sakit_hari_ini     = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('sakit','s')", $school_id);
        $terlambat_hari_ini = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('terlambat','telat')", $school_id);
        $alpa_hari_ini      = dash_safe_count($koneksi, $absensi_table, "tanggal = '$today' AND LOWER(status) IN ('alpa','alpha','a')", $school_id);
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
            <h1><?= htmlspecialchars((string)($school_ctx['nama_aplikasi'] ?? 'SICIBU'), ENT_QUOTES, 'UTF-8'); ?></h1>
            <p style="margin-bottom:4px;font-weight:700;"><?= htmlspecialchars((string)($school_ctx['tagline_aplikasi'] ?? 'Sistem Informasi Cerdas Administrasi & Buku Induk'), ENT_QUOTES, 'UTF-8'); ?> — <?= htmlspecialchars((string)($school_ctx['nama_sekolah'] ?? 'SDN Ciburayut 01'), ENT_QUOTES, 'UTF-8'); ?></p>
            <p>Selamat datang, <strong><?= htmlspecialchars((string)$user_nama, ENT_QUOTES, 'UTF-8'); ?></strong>. Absensi, e-Rapor Merdeka, Ekstrakurikuler &amp; Buku Induk.</p>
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

    <?php if (in_array(strtolower((string)$user_role), ['admin', 'administrator', 'operator'], true)):
        $mon_rows = [];
        try {
            $ta_id_now = 0;
            $qta = @mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester FROM tahun_ajaran WHERE aktif=1 ORDER BY id_tahun_ajaran DESC LIMIT 1");
            if ($qta && ($rta = mysqli_fetch_assoc($qta))) $ta_id_now = (int)$rta['id_tahun_ajaran'];
            $chk_er = @mysqli_query($koneksi, "SHOW TABLES LIKE 'erapor_nilai'");
            $chk_em = @mysqli_query($koneksi, "SHOW TABLES LIKE 'erapor_mapel'");
            $has_er = ($chk_er && mysqli_num_rows($chk_er) > 0 && $chk_em && mysqli_num_rows($chk_em) > 0);
            if ($has_er && $ta_id_now > 0) {
                $qmk = @mysqli_query($koneksi, "SELECT k.id_kelas, k.nama_kelas, k.tingkat, (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas=k.id_kelas AND s.status_siswa='Aktif' AND s.school_id=$school_id) AS jml_s FROM kelas k WHERE k.status='Aktif' AND k.school_id=$school_id ORDER BY k.tingkat ASC, k.nama_kelas ASC");
                if ($qmk) {
                    while ($kr = mysqli_fetch_assoc($qmk)) {
                        $idk = (int)$kr['id_kelas'];
                        $js = (int)$kr['jml_s'];
                        $tng = (int)$kr['tingkat'];
                        $jm = 0;
                        $qmc = @mysqli_query($koneksi, "SELECT COUNT(*) c FROM mata_pelajaran m LEFT JOIN erapor_mapel em ON em.id_mapel=m.id_mapel AND em.tingkat=$tng AND em.school_id=$school_id WHERE m.status='Aktif' AND m.school_id=$school_id AND COALESCE(em.aktif,1)=1");
                        if ($qmc && ($rmc = mysqli_fetch_assoc($qmc))) $jm = (int)$rmc['c'];
                        $trg = $js * $jm;
                        $trs = 0;
                        $qnc = @mysqli_query($koneksi, "SELECT COUNT(*) c FROM erapor_nilai en INNER JOIN siswa s ON s.id_siswa=en.id_siswa AND s.status_siswa='Aktif' AND s.school_id=$school_id AND s.id_kelas=$idk WHERE en.id_tahun_ajaran=$ta_id_now AND en.school_id=$school_id AND en.nilai_rapor IS NOT NULL");
                        if ($qnc && ($rnc = mysqli_fetch_assoc($qnc))) $trs = (int)$rnc['c'];
                        $pct = $trg > 0 ? min(100, (int)round(($trs / $trg) * 100)) : 0;
                        $mon_rows[] = ['id_kelas' => $idk, 'nama' => $kr['nama_kelas'], 'pct' => $pct, 'trs' => $trs, 'trg' => $trg];
                    }
                }
            }
        } catch (Throwable $e) {
            $mon_rows = [];
        }
        if ($mon_rows):
    ?>
    <h3 class="dash-section-title" style="margin-top:24px;display:flex;justify-content:space-between;align-items:center">
        <span>Monitoring Progres e-Rapor</span>
        <a href="/absensi_sd/modules/erapor/monitoring.php" style="font-size:12px;text-decoration:none;color:var(--play-accent,#2563eb)">Lihat Detail →</a>
    </h3>
    <section class="glass" style="padding:18px;display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:12px">
        <?php foreach ($mon_rows as $mr):
            $cls = ($mr['trg'] > 0 && $mr['trs'] >= $mr['trg']) ? 'terlambat' : ($mr['trs'] > 0 ? 'izin' : 'alpa');
        ?>
        <a href="/absensi_sd/modules/erapor/monitoring.php" style="text-decoration:none;color:inherit;padding:12px 14px;border-radius:16px;border:1px solid var(--play-row-border,rgba(148,163,184,0.22));display:block">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
                <strong>Kelas <?= htmlspecialchars((string)$mr['nama'], ENT_QUOTES, 'UTF-8'); ?></strong>
                <span class="st-badge <?= $cls; ?>"><?= $mr['pct']; ?>%</span>
            </div>
            <small><?= $mr['trs']; ?> / <?= $mr['trg']; ?> nilai terisi</small>
        </a>
        <?php endforeach; ?>
    </section>
    <?php endif; endif; ?>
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
