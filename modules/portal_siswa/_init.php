<?php
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Siswa');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/surat_izin.php';
$ui_helper_ps = __DIR__ . '/../../includes/ui_helper.php';
if (is_file($ui_helper_ps)) {
    require_once $ui_helper_ps;
}
surat_izin_bootstrap($koneksi);

function ph($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$id_siswa_login = (int)($_SESSION['id_siswa'] ?? 0);

if ($id_siswa_login <= 0) {
    http_response_code(403);
    die('Akun ini belum terhubung ke data siswa manapun. Hubungi Admin sekolah untuk menghubungkan akun.');
}

$siswa_login = null;
$st = mysqli_prepare(
    $koneksi,
    "SELECT s.*, k.nama_kelas, k.tingkat
     FROM siswa s
     LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
     WHERE s.id_siswa = ?
     LIMIT 1"
);
mysqli_stmt_bind_param($st, 'i', $id_siswa_login);
mysqli_stmt_execute($st);
$res = mysqli_stmt_get_result($st);
$siswa_login = $res ? mysqli_fetch_assoc($res) : null;

if (!$siswa_login) {
    http_response_code(403);
    die('Data siswa untuk akun ini tidak ditemukan. Hubungi Admin sekolah.');
}

function portal_layout_start($title, $menu_aktif) {
    global $siswa_login;
    ?>
<!doctype html>
<html lang="id" data-ui-theme="cyber" data-theme="cyber">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?=htmlspecialchars($title)?> - SICIBU Portal Siswa</title>
<link rel="icon" type="image/png" href="/absensi_sd/assets/img/logo_sicibu_icon.png">
<link rel="manifest" href="/absensi_sd/manifest.json?v=2">
<meta name="theme-color" content="#060D1A">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="SICIBU">
<link rel="apple-touch-icon" sizes="180x180" href="/absensi_sd/assets/img/apple-touch-icon.png?v=2">
<script>
  (function () {
    try {
      var t = localStorage.getItem('absensi_theme') || 'cyber';
      if (!localStorage.getItem('absensi_theme_cyber_init')) {
        t = 'cyber';
        localStorage.setItem('absensi_theme', 'cyber');
        localStorage.setItem('absensi_theme_cyber_init', '1');
      }
      if (['cyber', 'ceria', 'nusantara', 'eco', 'neon'].indexOf(t) === -1) t = 'cyber';
      document.documentElement.setAttribute('data-ui-theme', t);
      document.documentElement.setAttribute('data-theme', t);
    } catch (e) {}
  })();
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css?v=<?= is_file(__DIR__ . '/style.css') ? filemtime(__DIR__ . '/style.css') : '2'; ?>">
</head>
<body>
<div class="portal-shell">

    <button type="button" id="portalMenuToggle" class="portal-menu-toggle" aria-label="Buka menu" aria-expanded="false">☰</button>
    <div id="portalOverlay" class="portal-overlay"></div>
    <div class="portal-top-actions no-print">
        <a href="../../logout.php" class="portal-logout-top" title="Keluar dari Portal Siswa" onclick="return confirm('Keluar dari Portal Siswa?');">
            <span>🚪</span><span>Keluar</span>
        </a>
    </div>

    <aside class="portal-sidebar" id="portalSidebar">
        <div class="portal-brand">
            <?php $_pSch = (isset($GLOBALS['koneksi']) && $GLOBALS['koneksi'] instanceof mysqli && function_exists('app_current_school')) ? app_current_school($GLOBALS['koneksi']) : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN Ciburayut 01']; ?>
            <div class="portal-brand-icon"><img src="/absensi_sd/assets/img/logo_sicibu_icon.png" alt="Logo <?= htmlspecialchars($_pSch['nama_aplikasi'] ?? 'SICIBU') ?>"></div>
            <div>
                <div class="portal-brand-title"><?= htmlspecialchars($_pSch['nama_aplikasi'] ?? 'SICIBU') ?></div>
                <div class="portal-brand-sub">Portal Siswa • <?= htmlspecialchars($_pSch['nama_sekolah'] ?? 'SDN Ciburayut 01') ?></div>
            </div>
        </div>
        <nav class="portal-nav">
            <a href="profil.php" class="<?= $menu_aktif==='profil' ? 'active' : '' ?>">👤 Profil &amp; Biodata</a>
            <a href="kelas.php" class="<?= $menu_aktif==='kelas' ? 'active' : '' ?>">🏫 Data Kelas</a>
            <a href="absensi.php" class="<?= $menu_aktif==='absensi' ? 'active' : '' ?>">🗓️ Kehadiran</a>
            <a href="tabungan.php" class="<?= $menu_aktif==='tabungan' ? 'active' : '' ?>">💰 Tabungan Saya</a>
            <a href="surat_izin.php" class="<?= $menu_aktif==='surat_izin' ? 'active' : '' ?>">📩 Surat Izin/Sakit</a>
        </nav>
        <div class="portal-user">
            <div class="portal-user-name"><?=htmlspecialchars($siswa_login['nama_siswa'])?></div>
            <?php $u_kelas_lbl = function_exists('sicibu_format_kelas') ? sicibu_format_kelas($siswa_login['nama_kelas'] ?? '') : ('Kelas ' . ($siswa_login['nama_kelas'] ?: '-')); ?>
            <div class="portal-user-kelas"><?=htmlspecialchars($u_kelas_lbl)?> &bull; NIS <?=htmlspecialchars($siswa_login['nis'] ?: '-')?></div>
            <button type="button" data-pwa-install hidden style="display:none;width:100%;margin:10px 0 4px;padding:9px 12px;border-radius:11px;border:1px solid rgba(0,229,255,.4);background:rgba(0,229,255,.14);color:#00E5FF;font-weight:800;font-size:12.5px;cursor:pointer;text-align:center">📲 Install Aplikasi</button>
        </div>
    </aside>

    <main class="portal-main">
    <?php
}

function portal_layout_end() {
    ?>
    <footer class="portal-presented-footer no-print">
        <span>Presented by <strong>@ismet Abynadzherha</strong></span>
    </footer>
    </main>
</div>
<script>
(function(){
    var toggle = document.getElementById('portalMenuToggle');
    var sidebar = document.getElementById('portalSidebar');
    var overlay = document.getElementById('portalOverlay');
    if (!toggle || !sidebar) return;
    function setOpen(on) {
        sidebar.classList.toggle('open', on);
        if (overlay) overlay.classList.toggle('open', on);
        toggle.setAttribute('aria-expanded', on ? 'true' : 'false');
    }
    toggle.addEventListener('click', function(){ setOpen(!sidebar.classList.contains('open')); });
    if (overlay) overlay.addEventListener('click', function(){ setOpen(false); });
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape') setOpen(false); });
})();
</script>
<script src="/absensi_sd/assets/js/pwa-install.js?v=1" defer></script>
</body>
</html>
    <?php
}
