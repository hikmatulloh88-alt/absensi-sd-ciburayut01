<?php
session_start();
require_once __DIR__ . "/config/auth.php";
wajib_login();
require_once __DIR__ . "/config/database.php";

$page_title = "Dashboard - Absensi SDN Ciburayut 01";
$menu_aktif = "dashboard";
$user_nama = $_SESSION['nama'] ?? $_SESSION['username'] ?? 'Pengguna';
$user_role = $_SESSION['role'] ?? '';
$dashboard_counts = ['siswa'=>null,'guru'=>null,'kelas'=>null,'absensi'=>null];

// Baca ringkasan saja. Tidak mengubah data atau struktur database.
if (isset($koneksi) && $koneksi instanceof mysqli) {
    $existing_tables = [];
    $table_result = mysqli_query($koneksi, "SHOW TABLES");
    if ($table_result) {
        while ($table_row = mysqli_fetch_row($table_result)) {
            $existing_tables[strtolower((string)$table_row[0])] = (string)$table_row[0];
        }
    }
    $table_candidates = [
        'siswa' => ['siswa','data_siswa','peserta_didik'],
        'guru' => ['guru','data_guru','tenaga_pendidik'],
        'kelas' => ['kelas','rombel','rombongan_belajar'],
        'absensi' => ['absensi','absensi_siswa','riwayat_absensi'],
    ];
    foreach ($table_candidates as $key => $candidates) {
        foreach ($candidates as $candidate) {
            if (isset($existing_tables[$candidate])) {
                $quote = chr(96);
                $safe_table = str_replace($quote, $quote.$quote, $existing_tables[$candidate]);
                $count_result = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM ".$quote.$safe_table.$quote);
                if ($count_result) {
                    $count_row = mysqli_fetch_assoc($count_result);
                    $dashboard_counts[$key] = (int)($count_row['total'] ?? 0);
                }
                break;
            }
        }
    }
}
function dashboard_number($value): string {
    return $value === null ? '—' : number_format((int)$value, 0, ',', '.');
}
require_once __DIR__ . "/includes/header.php";
require_once __DIR__ . "/includes/sidebar.php";
?>
<main class="main-content dashboard-modern">
  <section class="dash-hero">
    <div class="dash-hero-copy">
      <span class="dash-eyebrow"><span class="dash-live-dot"></span> SISTEM ADMINISTRASI SEKOLAH</span>
      <h1>Selamat datang, <?= htmlspecialchars($user_nama, ENT_QUOTES, 'UTF-8'); ?> 👋</h1>
      <p>Semua aktivitas kehadiran dan administrasi sekolah, dalam satu tempat.</p>
      <div class="dash-hero-meta"><span>📅 <?= htmlspecialchars(date('l, d F Y'), ENT_QUOTES, 'UTF-8'); ?></span><span class="dash-role"><?= htmlspecialchars((string)$user_role, ENT_QUOTES, 'UTF-8'); ?></span></div>
    </div>
    <div class="dash-hero-art" aria-hidden="true"><div class="dash-art-orbit orbit-one"></div><div class="dash-art-orbit orbit-two"></div><div class="dash-art-card"><span class="dash-art-icon">✓</span><span class="dash-art-label">SCHOOL<br>ATTENDANCE</span></div><span class="dash-art-spark spark-one">✦</span><span class="dash-art-spark spark-two">✧</span></div>
  </section>
  <section class="dash-section">
    <div class="dash-section-head"><div><h2>Ringkasan data</h2><p>Jumlah data yang terbaca dari database lokal.</p></div><span class="dash-section-tag">DASHBOARD</span></div>
    <div class="dash-stats">
      <article class="dash-stat dash-stat-blue"><div class="dash-stat-top"><span>Data Siswa</span><span class="dash-stat-icon">🎒</span></div><strong><?= dashboard_number($dashboard_counts['siswa']); ?></strong><small>Peserta didik terdaftar</small><div class="dash-stat-line"></div></article>
      <article class="dash-stat dash-stat-purple"><div class="dash-stat-top"><span>Data Guru</span><span class="dash-stat-icon">👩‍🏫</span></div><strong><?= dashboard_number($dashboard_counts['guru']); ?></strong><small>Tenaga pendidik terdaftar</small><div class="dash-stat-line"></div></article>
      <article class="dash-stat dash-stat-teal"><div class="dash-stat-top"><span>Kelas / Rombel</span><span class="dash-stat-icon">🏫</span></div><strong><?= dashboard_number($dashboard_counts['kelas']); ?></strong><small>Kelompok belajar</small><div class="dash-stat-line"></div></article>
      <article class="dash-stat dash-stat-orange"><div class="dash-stat-top"><span>Catatan Absensi</span><span class="dash-stat-icon">🗓️</span></div><strong><?= dashboard_number($dashboard_counts['absensi']); ?></strong><small>Total catatan pada tabel absensi</small><div class="dash-stat-line"></div></article>
    </div>
  </section>
  <section class="dash-section">
    <div class="dash-section-head"><div><h2>Akses cepat</h2><p>Buka modul utama tanpa mencari lewat menu panjang.</p></div></div>
    <div class="dash-quick-grid">
      <a class="dash-quick-card" href="/absensi_sd/modules/absensi/index.php"><span class="dash-quick-icon quick-blue">◉</span><span class="dash-quick-copy"><strong>Absensi</strong><small>Kelola pencatatan kehadiran</small></span><span class="dash-quick-arrow">↗</span></a>
      <a class="dash-quick-card" href="/absensi_sd/modules/siswa/"><span class="dash-quick-icon quick-violet">♙</span><span class="dash-quick-copy"><strong>Data Siswa</strong><small>Data peserta didik dan rombel</small></span><span class="dash-quick-arrow">↗</span></a>
      <a class="dash-quick-card" href="/absensi_sd/modules/guru/"><span class="dash-quick-icon quick-teal">♧</span><span class="dash-quick-copy"><strong>Data Guru</strong><small>Profil tenaga pendidik</small></span><span class="dash-quick-arrow">↗</span></a>
      <a class="dash-quick-card" href="/absensi_sd/modules/rekap/index.php"><span class="dash-quick-icon quick-orange">▤</span><span class="dash-quick-copy"><strong>Rekap Kehadiran</strong><small>Telusuri rekap dan riwayat</small></span><span class="dash-quick-arrow">↗</span></a>
      <a class="dash-quick-card" href="/absensi_sd/modules/absensi/scan_qr.php"><span class="dash-quick-icon quick-green">▦</span><span class="dash-quick-copy"><strong>Scan QR</strong><small>Masuk ke pemindaian QR</small></span><span class="dash-quick-arrow">↗</span></a>
      <a class="dash-quick-card" href="/absensi_sd/modules/laporan/pusat_cetak.php"><span class="dash-quick-icon quick-slate">▧</span><span class="dash-quick-copy"><strong>Pusat Cetak</strong><small>Laporan dan dokumen sekolah</small></span><span class="dash-quick-arrow">↗</span></a>
    </div>
  </section>
  <section class="dash-note"><span class="dash-note-icon">🛡️</span><div><strong>Mode pengembangan aman</strong><p>Dashboard hanya membaca jumlah data dari tabel yang ditemukan. Tidak membuat, mengubah, atau menghapus data sekolah.</p></div><span class="dash-note-badge">READ ONLY</span></section>
</main>
</body>
</html>
