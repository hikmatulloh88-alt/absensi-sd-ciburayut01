<style>
  :root{
    --ds-bg:#0b1020;
    --ds-surface:rgba(255,255,255,0.09);
    --ds-border:rgba(255,255,255,0.18);
    --ds-text:#ffffff;
    --ds-text-dim:rgba(255,255,255,0.62);
    --ds-accent-1:#22d3ee;
    --ds-accent-2:#818cf8;
    --ds-radius:30px;
  }
</style>
<?php
// Sidebar utama aplikasi Absensi SD
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$auth_file = __DIR__ . '/../config/auth.php';
?>
<style>
  .sidebar{
    position:fixed;
    top:0;
    left:0;
    bottom:0;
    width:min(280px,88vw);
    background:var(--ds-surface);
    border-right:1px solid var(--ds-border);
    backdrop-filter:blur(24px) saturate(180%);
    -webkit-backdrop-filter:blur(24px) saturate(180%);
    z-index:1050;
    transition:transform 0.3s ease;
    box-shadow:0 4px 20px rgba(2,6,23,0.5);
  }
  @media screen and (max-width: 768px){
    .sidebar{
      transform:translateX(-105%);
    }
  }
  body.sidebar-open .sidebar{
    transform:translateX(0);
  }
  .sidebar-header{
    padding:20px;
    border-bottom:1px solid var(--ds-border);
    background:rgba(11,16,32,0.8);
  }
  .sidebar-header .logo{
    display:flex;
    align-items:center;
    gap:12px;
    color:var(--ds-text);
    text-decoration:none;
  }
  .sidebar-header .logo .icon{
    width:36px;
    height:36px;
    border-radius:var(--ds-radius);
    background:linear-gradient(135deg,var(--ds-accent-1),var(--ds-accent-2));
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:18px;
  }
  .sidebar-header .text h2{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:18px;
    font-weight:700;
    margin:0;
    color:var(--ds-text);
  }
  .sidebar-header .text p{
    margin:4px 0 0;
    font-size:12px;
    color:var(--ds-text-dim);
  }
  .sidebar-menu{
    padding:0 20px;
  }
  .menu-title{
    padding:12px 20px;
    font-size:11px;
    text-transform:uppercase;
    letter-spacing:1px;
    color:var(--ds-text-dim);
    background:rgba(255,255,255,0.03);
    margin-bottom:4px;
  }
  .menu-item{
    display:block;
    padding:12px 20px;
    color:var(--ds-text);
    text-decoration:none;
    font-size:14px;
    margin:2px 0;
    border-radius:var(--ds-radius);
    transition:var(--ds-t);
    font-family:'Plus Jakarta Sans',sans-serif;
  }
  .menu-item:hover,.menu-item.active{
    background:rgba(255,255,255,0.08);
    color:var(--ds-accent-1);
  }
  .menu-item .menu-icon{
    margin-right:12px;
    font-size:16px;
  }
  .menu-item span{
    white-space:nowrap;
  }
  .logout{
    color:#ef4444;
    margin-top:auto;
    padding-bottom:20px;
  }
</style>
<?php
if (file_exists($auth_file)) {
    require_once $auth_file;
}

$path_aktif = $_SERVER['REQUEST_URI'] ?? '';
$halaman_aktif = basename($_SERVER['PHP_SELF']);

$user_nama = $_SESSION['nama'] ?? $_SESSION['nama_user'] ?? $_SESSION['username'] ?? 'Pengguna';
$user_role = strtolower(trim((string)($_SESSION['role'] ?? '')));

$sidebar_school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['id' => 1, 'nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01', 'logo_sekolah' => ''];
$sidebar_school_id = (int)($sidebar_school_ctx['id'] ?? 1);
$profil = null;
if (isset($koneksi) && $koneksi instanceof mysqli) {
    try {
        $qt_sb = @mysqli_query($koneksi, "SHOW TABLES LIKE 'sekolah'");
        if ($qt_sb && mysqli_num_rows($qt_sb) > 0) {
            $q_profil = @mysqli_query($koneksi, "SELECT * FROM sekolah WHERE school_id = $sidebar_school_id LIMIT 1");
            if ($q_profil) {
                $profil = mysqli_fetch_assoc($q_profil);
            }
        }
    } catch (Throwable $e) {
        error_log('[sidebar sekolah] ' . $e->getMessage());
    }
}
$nama_aplikasi_sb = trim((string)($sidebar_school_ctx['nama_aplikasi'] ?? 'SICIBU')) ?: 'SICIBU';
$nama_sekolah = trim((string)($sidebar_school_ctx['nama_sekolah'] ?? ($profil['nama_sekolah'] ?? 'SDN CIBURAYUT 01'))) ?: 'SDN CIBURAYUT 01';
$logo_sekolah = trim((string)($sidebar_school_ctx['logo_sekolah'] ?? ($profil['logo'] ?? '')));
$logo_sekolah_url = $logo_sekolah !== '' ? '/absensi_sd/' . ltrim($logo_sekolah, '/') : '';

if (!function_exists('menu_diizinkan')) {
    function menu_diizinkan(string $menu): bool
    {
        global $user_role;
        if ($user_role === 'admin') return true;
        return function_exists('izin_menu') ? izin_menu($menu) : false;
    }
}

if (!function_exists('menu_aktif')) {
    function menu_aktif(string $target): bool
    {
        global $path_aktif;
        $target = ltrim($target, '/');
        $target_path = '/absensi_sd/' . $target;
        return strpos($path_aktif, $target_path) === 0;
    }
}

if (!function_exists('submenu_aktif')) {
    function submenu_aktif(array $files): bool
    {
        global $halaman_aktif;
        foreach ($files as $file) {
            if ($halaman_aktif === $file) return true;
        }
        return false;
    }
}
?>

<?php
if (file_exists(__DIR__ . '/../assets/img/logo_sicibu_icon.png')) {
    $sicibu_mini_logo_url = '/absensi_sd/assets/img/logo_sicibu_icon.png';
} elseif (file_exists(__DIR__ . '/../assets/img/logo_sicibu.png')) {
    $sicibu_mini_logo_url = '/absensi_sd/assets/img/logo_sicibu.png';
} else {
    $sicibu_mini_logo_url = $logo_sekolah_url;
}
?>
<aside class="sidebar" id="appSidebar">
    <div class="sidebar-header">
        <div class="sidebar-logo">
            <?php if ($sicibu_mini_logo_url): ?>
                <img src="<?= htmlspecialchars($sicibu_mini_logo_url, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo SICIBU">
            <?php else: ?>
                <span>🎓</span>
            <?php endif; ?>
        </div>
        <div class="sidebar-brand">
            <h2><?= htmlspecialchars($nama_aplikasi_sb, ENT_QUOTES, 'UTF-8'); ?></h2>
            <p><?= htmlspecialchars($nama_sekolah, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
    </div>

    <nav class="sidebar-menu">
        <!-- UTAMA -->
        <a href="/absensi_sd/index.php"
           class="menu-item <?= menu_aktif('index.php') ? 'active' : ''; ?>">
            <span class="menu-icon">🏠</span><span>Dashboard</span>
        </a>

        <!-- MASTER DATA -->
        <?php if (menu_diizinkan('siswa') || menu_diizinkan('guru') || menu_diizinkan('kelas') || menu_diizinkan('dapodik_ws')): ?>
            <div class="menu-title">MASTER DATA</div>

            <?php if (menu_diizinkan('siswa')): ?>
                <a href="/absensi_sd/modules/siswa/"
                   class="menu-item <?= menu_aktif('modules/siswa/') && $halaman_aktif !== 'proses_akhir_tahun.php' ? 'active' : ''; ?>">
                    <span class="menu-icon">👨‍🎓</span><span>Data Siswa</span>
                </a>
            <?php endif; ?>

            <?php if (menu_diizinkan('guru')): ?>
                <a href="/absensi_sd/modules/guru/"
                   class="menu-item <?= menu_aktif('modules/guru/') ? 'active' : ''; ?>">
                    <span class="menu-icon">👨‍🏫</span><span>Data Guru & Karyawan</span>
                </a>
            <?php endif; ?>

            <?php if (menu_diizinkan('kelas')): ?>
                <a href="/absensi_sd/modules/kelas/"
                   class="menu-item <?= menu_aktif('modules/kelas/') ? 'active' : ''; ?>">
                    <span class="menu-icon">🏫</span><span>Data Kelas</span>
                </a>
            <?php endif; ?>

            <?php if (menu_diizinkan('proses_akhir_tahun') || in_array($user_role, ['admin', 'operator'], true)): ?>
                <a href="/absensi_sd/modules/siswa/proses_akhir_tahun.php"
                   class="menu-item <?= menu_aktif('modules/siswa/proses_akhir_tahun.php') ? 'active' : ''; ?>">
                    <span class="menu-icon">🎓</span><span>Proses Akhir Tahun</span>
                </a>
            <?php endif; ?>

            <?php if (menu_diizinkan('dapodik_ws')): ?>
                <a href="/absensi_sd/modules/dapodik_ws/"
                   class="menu-item <?= menu_aktif('modules/dapodik_ws/') ? 'active' : ''; ?>">
                    <span class="menu-icon">🔗</span><span>Web Service Dapodik</span>
                </a>
            <?php endif; ?>
        <?php endif; ?>

        <!-- ABSENSI -->
        <?php if (menu_diizinkan('absensi_siswa') || menu_diizinkan('absensi_guru')): ?>
            <div class="menu-title">ABSENSI</div>

            <?php if (menu_diizinkan('absensi_siswa')): ?>
                <?php $absensi_open = menu_aktif('modules/absensi/') || menu_aktif('modules/rekap/'); ?>
                <div class="menu-group <?= $absensi_open ? 'open' : ''; ?>">
                    <button type="button" class="menu-item menu-group-trigger" aria-expanded="<?= $absensi_open ? 'true' : 'false'; ?>">
                        <span class="menu-icon">🗓️</span><span>Kehadiran Siswa</span><span class="menu-arrow">›</span>
                    </button>
                    <div class="submenu">
                        <a href="/absensi_sd/modules/absensi/index.php" class="submenu-item <?= menu_aktif('modules/absensi/index.php') ? 'active' : ''; ?>">
                            <span>✏️</span><span>Input Kehadiran</span>
                        </a>
                        <a href="/absensi_sd/modules/absensi/scan_qr.php" class="submenu-item <?= menu_aktif('modules/absensi/scan_qr.php') ? 'active' : ''; ?>">
                            <span>📷</span><span>Scan QR</span>
                        </a>
                        <a href="/absensi_sd/modules/absensi/absensi_wajah_siswa.php" class="submenu-item <?= menu_aktif('modules/absensi/absensi_wajah_siswa.php') ? 'active' : ''; ?>">
                            <span>🙂</span><span>Scan Wajah Siswa</span>
                        </a>
                        <?php if (menu_diizinkan('rekap_absensi')): ?>
                            <a href="/absensi_sd/modules/rekap/index.php" class="submenu-item <?= menu_aktif('modules/rekap/') ? 'active' : ''; ?>">
                                <span>📊</span><span>Rekap Kehadiran</span>
                            </a>
                            <a href="/absensi_sd/modules/rekap_absensi/index.php" class="submenu-item <?= menu_aktif('modules/rekap_absensi/') ? 'active' : ''; ?>">
                                <span>📈</span><span>Laporan Absensi Siswa</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (menu_diizinkan('absensi_guru')): ?>
                <a href="/absensi_sd/modules/guru/absensi.php"
                   class="menu-item <?= $halaman_aktif === 'absensi.php' && strpos($path_aktif, '/modules/guru/') !== false ? 'active' : ''; ?>">
                    <span class="menu-icon">👤</span><span>Absensi Guru & Karyawan</span>
                </a>
            <?php endif; ?>
            <?php if (menu_diizinkan('absensi_siswa')): ?>
                <a href="/absensi_sd/modules/guru/absensi_wajah.php"
                   class="menu-item <?= menu_aktif('modules/guru/absensi_wajah.php') ? 'active' : ''; ?>">
                    <span class="menu-icon">📸</span><span>Absensi Wajah Guru</span>
                </a>
            <?php endif; ?>

            <?php if (menu_diizinkan('surat_izin')): ?>
                <a href="/absensi_sd/modules/surat_izin/index.php"
                   class="menu-item <?= strpos($path_aktif, '/modules/surat_izin/') !== false ? 'active' : ''; ?>">
                    <span class="menu-icon">📩</span><span>Surat Izin/Sakit</span>
                </a>
            <?php endif; ?>
        <?php endif; ?>

        <!-- TABUNGAN SISWA -->
        <?php if (menu_diizinkan('tabungan')): ?>
            <div class="menu-title">TABUNGAN SISWA</div>
            <a href="/absensi_sd/modules/tabungan/index.php"
               class="menu-item <?= menu_aktif('modules/tabungan/') && (($_GET['tab'] ?? 'kasir') === 'kasir') ? 'active' : ''; ?>">
                <span class="menu-icon">💰</span><span>Scan QR &amp; Transaksi</span>
            </a>
            <a href="/absensi_sd/modules/tabungan/index.php?tab=rekap"
               class="menu-item <?= menu_aktif('modules/tabungan/') && (($_GET['tab'] ?? '') === 'rekap') ? 'active' : ''; ?>">
                <span class="menu-icon">📒</span><span>Rekap Saldo Siswa</span>
            </a>
        <?php endif; ?>

        <!-- EKSTRAKURIKULER -->
        <?php if (menu_diizinkan('ekstrakurikuler')): ?>
            <div class="menu-title">EKSTRAKURIKULER</div>
            <?php $eskul_open = strpos($path_aktif, '/modules/ekstrakurikuler/') !== false; ?>
            <div class="menu-group <?= $eskul_open ? 'open' : ''; ?>">
                <button type="button" class="menu-item menu-group-trigger" aria-expanded="<?= $eskul_open ? 'true' : 'false'; ?>">
                    <span class="menu-icon">🏅</span><span>Guru Ekstrakurikuler</span><span class="menu-arrow">›</span>
                </button>
                <div class="submenu">
                    <a href="/absensi_sd/modules/ekstrakurikuler/kehadiran.php" class="submenu-item <?= menu_aktif('modules/ekstrakurikuler/kehadiran.php') ? 'active' : ''; ?>">
                        <span>🗓️</span><span>Kehadiran</span>
                    </a>
                    <a href="/absensi_sd/modules/ekstrakurikuler/nilai.php" class="submenu-item <?= menu_aktif('modules/ekstrakurikuler/nilai.php') ? 'active' : ''; ?>">
                        <span>⭐</span><span>Input Nilai Eskul</span>
                    </a>
                    <a href="/absensi_sd/modules/ekstrakurikuler/kegiatan.php" class="submenu-item <?= menu_aktif('modules/ekstrakurikuler/kegiatan.php') ? 'active' : ''; ?>">
                        <span>📝</span><span>Isi Kegiatan Eskul</span>
                    </a>
                    <a href="/absensi_sd/modules/ekstrakurikuler/foto.php" class="submenu-item <?= menu_aktif('modules/ekstrakurikuler/foto.php') ? 'active' : ''; ?>">
                        <span>📷</span><span>Foto Kegiatan</span>
                    </a>
                    <a href="/absensi_sd/modules/ekstrakurikuler/laporan.php" class="submenu-item <?= menu_aktif('modules/ekstrakurikuler/laporan.php') ? 'active' : ''; ?>">
                        <span>🖨️</span><span>Cetak Laporan Kegiatan</span>
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <!-- AKADEMIK -->
        <?php if (menu_diizinkan('buku_induk') || menu_diizinkan('nilai_siswa') || menu_diizinkan('mapel')): ?>
            <div class="menu-title">AKADEMIK</div>

            <?php if (menu_diizinkan('buku_induk')): ?>
                <a href="/absensi_sd/modules/buku_induk/"
                   class="menu-item <?= menu_aktif('modules/buku_induk/') && $halaman_aktif !== 'cetak_masal.php' ? 'active' : ''; ?>">
                    <span class="menu-icon">📖</span><span>Buku Induk</span>
                </a>
            <?php endif; ?>

            <?php if (menu_diizinkan('mapel')): ?>
                <a href="/absensi_sd/modules/mata_pelajaran/index.php"
                   class="menu-item <?= menu_aktif('modules/mata_pelajaran/') ? 'active' : ''; ?>">
                    <span class="menu-icon">📚</span><span>Mata Pelajaran</span>
                </a>
            <?php endif; ?>

            <?php if (menu_diizinkan('nilai_siswa')): ?>
                <?php $erapor_open = strpos($path_aktif, '/modules/erapor/') !== false; ?>
                <div class="menu-group <?= $erapor_open ? 'open' : ''; ?>">
                    <button type="button" class="menu-item menu-group-trigger <?= $erapor_open ? 'active' : ''; ?>" aria-expanded="<?= $erapor_open ? 'true' : 'false'; ?>">
                        <span class="menu-icon">📘</span><span>e-Rapor Merdeka</span><span class="menu-arrow">›</span>
                    </button>
                    <div class="submenu">
                        <?php if ($user_role === 'admin' || $user_role === 'operator'): ?>
                            <a href="/absensi_sd/modules/erapor/setting.php" class="submenu-item <?= $erapor_open && $halaman_aktif === 'setting.php' ? 'active' : ''; ?>">
                                <span>⚙️</span><span>Pengaturan Rapor</span>
                            </a>
                        <?php endif; ?>
                        <a href="/absensi_sd/modules/erapor/tp.php" class="submenu-item <?= $erapor_open && $halaman_aktif === 'tp.php' ? 'active' : ''; ?>">
                            <span>🎯</span><span>Mapel &amp; Tujuan (TP)</span>
                        </a>
                        <a href="/absensi_sd/modules/erapor/nilai.php" class="submenu-item <?= $erapor_open && $halaman_aktif === 'nilai.php' ? 'active' : ''; ?>">
                            <span>📝</span><span>Input Nilai &amp; Deskripsi</span>
                        </a>
                        <a href="/absensi_sd/modules/erapor/catatan.php" class="submenu-item <?= $erapor_open && $halaman_aktif === 'catatan.php' ? 'active' : ''; ?>">
                            <span>📝</span><span>Catatan Wali &amp; Absensi</span>
                        </a>
                        <a href="/absensi_sd/modules/erapor/cetak.php" class="submenu-item <?= $erapor_open && $halaman_aktif === 'cetak.php' ? 'active' : ''; ?>">
                            <span>🖨️</span><span>Cetak Rapor Lengkap</span>
                        </a>
                        <a href="/absensi_sd/modules/erapor/leger.php" class="submenu-item <?= $erapor_open && $halaman_aktif === 'leger.php' ? 'active' : ''; ?>">
                            <span>📑</span><span>Leger Nilai Kelas</span>
                        </a>
                        <?php if ($user_role === 'admin' || $user_role === 'operator'): ?>
                            <a href="/absensi_sd/modules/erapor/monitoring.php" class="submenu-item <?= $erapor_open && $halaman_aktif === 'monitoring.php' ? 'active' : ''; ?>">
                                <span>📊</span><span>Monitoring Progres</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- LAPORAN & CETAK : semua akses cetak dikumpulkan di satu pusat -->
        <?php if (menu_diizinkan('laporan') || menu_diizinkan('buku_induk_masal') || menu_diizinkan('kartu_absensi') || menu_diizinkan('absensi_guru') || menu_diizinkan('ekstrakurikuler') || menu_diizinkan('buat_surat') || menu_diizinkan('piagam')): ?>
            <div class="menu-title">LAPORAN &amp; CETAK</div>
            <?php if (menu_diizinkan('laporan') || menu_diizinkan('buku_induk_masal') || menu_diizinkan('kartu_absensi') || menu_diizinkan('absensi_guru') || menu_diizinkan('ekstrakurikuler')): ?>
                <a href="/absensi_sd/modules/laporan/pusat_cetak.php"
                   class="menu-item <?= menu_aktif('modules/laporan/pusat_cetak.php') ? 'active' : ''; ?>">
                    <span class="menu-icon">🖨️</span><span>Laporan &amp; Cetak</span>
                </a>
            <?php endif; ?>
            <?php if (menu_diizinkan('laporan') || menu_diizinkan('siswa')): ?>
                <a href="/absensi_sd/modules/laporan/cetak_rekap_siswa.php"
                   class="menu-item <?= menu_aktif('modules/laporan/cetak_rekap_siswa.php') ? 'active' : ''; ?>">
                    <span class="menu-icon">📊</span><span>Data &amp; Rekap Siswa (1–6)</span>
                </a>
            <?php endif; ?>
            <?php if (menu_diizinkan('piagam') || menu_diizinkan('buat_surat') || menu_diizinkan('ekstrakurikuler') || menu_diizinkan('laporan')): ?>
                <a href="/absensi_sd/modules/surat/piagam.php"
                   class="menu-item <?= menu_aktif('modules/surat/piagam.php') ? 'active' : ''; ?>">
                    <span class="menu-icon">🏆</span><span>Piagam Penghargaan</span>
                </a>
            <?php endif; ?>
            <?php if (menu_diizinkan('buat_surat')): ?>
                <a href="/absensi_sd/modules/surat/"
                   class="menu-item <?= menu_aktif('modules/surat/') && !menu_aktif('modules/surat/piagam.php') ? 'active' : ''; ?>">
                    <span class="menu-icon">✉️</span><span>Buat Surat Resmi</span>
                </a>
            <?php endif; ?>
        <?php endif; ?>

        <!-- BOSP & SPJ -->
        <?php if (menu_diizinkan('bosp')): ?>
            <div class="menu-title">BOSP &amp; KEUANGAN</div>
            <?php
                $bosp_open = menu_aktif('modules/bosp/');
                $bosp_tab  = $_GET['tab'] ?? 'rkas';
                $bosp_sub  = $_GET['sub'] ?? '';
            ?>
            <div class="menu-group <?= $bosp_open ? 'open' : ''; ?>">
                <button type="button" class="menu-item menu-group-trigger" aria-expanded="<?= $bosp_open ? 'true' : 'false'; ?>">
                    <span class="menu-icon">🏦</span><span>BOSP &amp; SPJ Sekolah</span><span class="menu-arrow">›</span>
                </button>
                <div class="submenu">
                    <div style="font-size:10px;font-weight:800;letter-spacing:.45px;text-transform:uppercase;color:rgba(226,232,240,.58);padding:4px 10px 2px">Keuangan &amp; Transaksi</div>
                    <a href="/absensi_sd/modules/bosp/index.php?tab=rkas" class="submenu-item <?= $bosp_open && $bosp_tab === 'rkas' ? 'active' : ''; ?>">
                        <span>📋</span><span>Upload RKAS &amp; Pagu</span>
                    </a>
                    <a href="/absensi_sd/modules/bosp/index.php?tab=invoice" class="submenu-item <?= $bosp_open && $bosp_tab === 'invoice' ? 'active' : ''; ?>">
                        <span>📄</span><span>Upload Invoice VA SIPLah</span>
                    </a>
                    <a href="/absensi_sd/modules/bosp/index.php?tab=si" class="submenu-item <?= $bosp_open && $bosp_tab === 'si' ? 'active' : ''; ?>">
                        <span>💸</span><span>Standing Instruction (SI)</span>
                    </a>
                    <a href="/absensi_sd/modules/bosp/index.php?tab=spj" class="submenu-item <?= $bosp_open && $bosp_tab === 'spj' ? 'active' : ''; ?>">
                        <span>🧾</span><span>SPJ, Kwitansi A2 &amp; BAST</span>
                    </a>
                    <a href="/absensi_sd/modules/bosp/index.php?tab=bku" class="submenu-item <?= $bosp_open && $bosp_tab === 'bku' ? 'active' : ''; ?>">
                        <span>📒</span><span>BKU, Pajak &amp; ARKAS</span>
                    </a>
                    <a href="/absensi_sd/modules/bosp/index.php?tab=laporan" class="submenu-item <?= $bosp_open && $bosp_tab === 'laporan' ? 'active' : ''; ?>">
                        <span>🏛️</span><span>Tutup Kas &amp; SPTJM</span>
                    </a>
                    <a href="/absensi_sd/modules/bosp/index.php?tab=bundel" class="submenu-item <?= $bosp_open && $bosp_tab === 'bundel' ? 'active' : ''; ?>">
                        <span>📚</span><span>Bundel 1-PDF</span>
                    </a>
                    <a href="/absensi_sd/modules/bosp/index.php?tab=setting" class="submenu-item <?= $bosp_open && $bosp_tab === 'setting' ? 'active' : ''; ?>">
                        <span>⚙️</span><span>Pengaturan Sekolah</span>
                    </a>

                    <details style="margin-top:6px;border-top:1px solid rgba(148,163,184,.18);padding-top:4px" <?= $bosp_open && in_array($bosp_tab, ['honor', 'lampiran', 'stok', 'bank'], true) ? 'open' : ''; ?>>
                        <summary class="submenu-item" style="cursor:pointer;list-style:none;opacity:.88;font-size:11.5px">
                            <span>🧰</span><span>Bukti, Stok &amp; Bank ▾</span>
                        </summary>
                        <div style="padding-left:6px">
                            <a href="/absensi_sd/modules/bosp/index.php?tab=lampiran&amp;sub=foto" class="submenu-item <?= $bosp_open && $bosp_tab === 'lampiran' && in_array($bosp_sub === '' ? 'foto' : $bosp_sub, ['foto', 'struk'], true) ? 'active' : ''; ?>">
                                <span>📸</span><span>Foto &amp; Struk</span>
                            </a>
                            <a href="/absensi_sd/modules/bosp/index.php?tab=honor" class="submenu-item <?= $bosp_open && $bosp_tab === 'honor' ? 'active' : ''; ?>">
                                <span>🎓</span><span>Honor Ekskul</span>
                            </a>
                            <a href="/absensi_sd/modules/bosp/index.php?tab=stok&amp;sub=bhp" class="submenu-item <?= $bosp_open && $bosp_tab === 'stok' && ($bosp_sub === '' || $bosp_sub === 'bhp') ? 'active' : ''; ?>">
                                <span>📦</span><span>Stok BHP</span>
                            </a>
                            <a href="/absensi_sd/modules/bosp/index.php?tab=stok&amp;sub=aset" class="submenu-item <?= $bosp_open && $bosp_tab === 'stok' && $bosp_sub === 'aset' ? 'active' : ''; ?>">
                                <span>🏛️</span><span>Aset KIB</span>
                            </a>
                            <a href="/absensi_sd/modules/bosp/index.php?tab=lampiran&amp;sub=rapat" class="submenu-item <?= $bosp_open && $bosp_tab === 'lampiran' && $bosp_sub === 'rapat' ? 'active' : ''; ?>">
                                <span>🤝</span><span>Paket Rapat</span>
                            </a>
                            <a href="/absensi_sd/modules/bosp/index.php?tab=lampiran&amp;sub=pemeliharaan" class="submenu-item <?= $bosp_open && $bosp_tab === 'lampiran' && $bosp_sub === 'pemeliharaan' ? 'active' : ''; ?>">
                                <span>🔨</span><span>Pemeliharaan</span>
                            </a>
                            <a href="/absensi_sd/modules/bosp/index.php?tab=lampiran&amp;sub=sppd" class="submenu-item <?= $bosp_open && $bosp_tab === 'lampiran' && $bosp_sub === 'sppd' ? 'active' : ''; ?>">
                                <span>🚗</span><span>SPPD</span>
                            </a>
                            <a href="/absensi_sd/modules/bosp/index.php?tab=bank" class="submenu-item <?= $bosp_open && $bosp_tab === 'bank' ? 'active' : ''; ?>">
                                <span>🏦</span><span>List Akun Bank</span>
                            </a>
                        </div>
                    </details>
                </div>
            </div>
        <?php endif; ?>

        <!-- PENGATURAN -->
        <?php if (menu_diizinkan('pengguna') || $user_role === 'admin'): ?>
            <div class="menu-title">PENGATURAN</div>

            <?php if ($user_role === 'admin'): ?>
                <a href="/absensi_sd/modules/pengaturan/"
                   class="menu-item <?= menu_aktif('modules/pengaturan/') ? 'active' : ''; ?>">
                    <span class="menu-icon">⚙️</span><span>Pengaturan</span>
                </a>
                <a href="/absensi_sd/modules/pengaturan/whatsapp.php"
                   class="menu-item <?= menu_aktif('modules/pengaturan/whatsapp.php') ? 'active' : ''; ?>">
                    <span class="menu-icon">📱</span><span>Pengaturan WhatsApp</span>
                </a>
            <?php endif; ?>

            <?php if ($user_role === 'admin' || menu_diizinkan('pengguna')): ?>
                <?php
                $pengguna_open = strpos($path_aktif, '/modules/pengguna/') !== false;
                ?>
                <div class="menu-group <?= $pengguna_open ? 'open' : ''; ?>">
                    <button type="button" class="menu-item menu-group-trigger"
                            aria-expanded="<?= $pengguna_open ? 'true' : 'false'; ?>">
                        <span class="menu-icon">👥</span>
                        <span>Pengguna Aplikasi</span>
                        <span class="menu-arrow">›</span>
                    </button>
                    <div class="submenu">
                        <a href="/absensi_sd/modules/pengguna/index.php"
                           class="submenu-item <?= menu_aktif('modules/pengguna/index.php') ? 'active' : ''; ?>">
                            <span>👥</span><span>Kelola Pengguna</span>
                        </a>
                        <?php if ($user_role === 'admin'): ?>
                            <a href="/absensi_sd/modules/pengguna/generate_guru.php"
                               class="submenu-item <?= menu_aktif('modules/pengguna/generate_guru.php') ? 'active' : ''; ?>">
                                <span>🧑‍🏫</span><span>Generate Akun Guru</span>
                            </a>
                            <a href="/absensi_sd/modules/pengguna/generate_siswa.php"
                               class="submenu-item <?= menu_aktif('modules/pengguna/generate_siswa.php') ? 'active' : ''; ?>">
                                <span>🎓</span><span>Generate Akun Siswa</span>
                            </a>
                            <a href="/absensi_sd/modules/pengguna/download_akun.php"
                               class="submenu-item <?= menu_aktif('modules/pengguna/download_akun.php') ? 'active' : ''; ?>">
                                <span>📥</span><span>Download Akun</span>
                            </a>
                            <a href="/absensi_sd/modules/pengguna/migrasi_format_akun.php"
                               class="submenu-item <?= menu_aktif('modules/pengguna/migrasi_format_akun.php') ? 'active' : ''; ?>">
                                <span>⚙️</span><span>Format Akun</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <button type="button" class="menu-item pwa-install-sidebar" data-pwa-install hidden style="display:none;width:100%;border:1px solid rgba(0,229,255,.35);background:rgba(0,229,255,.12);color:#00E5FF;cursor:pointer;text-align:left;font-weight:800;margin-top:8px">
            <span class="menu-icon">📲</span><span>Install Aplikasi</span>
        </button>
    </nav>
</aside>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Jadikan tiap bagian navigasi sebagai dropdown tanpa mengubah href/permission menu.
    document.querySelectorAll('.sidebar-menu > .menu-title').forEach(function (title) {
        const section = document.createElement('section');
        section.className = 'menu-section';
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'menu-title menu-section-trigger';
        trigger.setAttribute('aria-expanded', 'false');
        const label = title.textContent.trim();
        trigger.innerHTML = '<span>' + label + '</span><span class="menu-section-arrow">⌄</span>';
        const body = document.createElement('div');
        body.className = 'menu-section-body';
        let node = title.nextElementSibling;
        while (node && !node.classList.contains('menu-title') && !node.classList.contains('logout') && !node.classList.contains('pwa-install-sidebar')) {
            const next = node.nextElementSibling;
            body.appendChild(node);
            node = next;
        }
        title.replaceWith(section);
        section.appendChild(trigger);
        section.appendChild(body);
        const active = !!body.querySelector('.active');
        if (active) {
            section.classList.add('open');
            trigger.setAttribute('aria-expanded', 'true');
        }
        trigger.addEventListener('click', function () {
            const open = !section.classList.contains('open');
            section.classList.toggle('open', open);
            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });
});
document.addEventListener('DOMContentLoaded', function () {
    const toggle = document.getElementById('mobileMenuToggle');
    const overlay = document.getElementById('sidebarOverlay');
    const closeMenu = function () {
        document.body.classList.remove('sidebar-open');
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
    };
    if (toggle) toggle.addEventListener('click', function () {
        const open = !document.body.classList.contains('sidebar-open');
        document.body.classList.toggle('sidebar-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    if (overlay) overlay.addEventListener('click', closeMenu);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeMenu(); });
    document.querySelectorAll('.sidebar a').forEach(function (link) {
        link.addEventListener('click', function () { if (window.innerWidth <= 768) closeMenu(); });
    });
    document.querySelectorAll('.menu-group-trigger').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            const group = trigger.closest('.menu-group');
            const open = !group.classList.contains('open');
            group.classList.toggle('open', open);
            trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    });

    if (!document.getElementById('appPresentedFooter')) {
        const mainEl = document.querySelector('main.main-content') || document.querySelector('.main-content');
        if (mainEl) {
            const footer = document.createElement('footer');
            footer.id = 'appPresentedFooter';
            footer.className = 'app-presented-footer no-print';
            footer.innerHTML = '<span>Presented by <strong>@ismet Abynadzherha</strong></span>';
            mainEl.appendChild(footer);
        }
    }
});
</script>
