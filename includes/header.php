<style>
  :root{
    --ds-bg:#0b1020;
    --ds-surface:rgba(255,255,255,0.09);
    --ds-border:rgba(255,255,255,0.18);
    --ds-text:#ffffff;
    --ds-text-dim:rgba(255,255,255,0.62);
    --ds-accent-1:#22d3ee;
    --ds-accent-2:#818cf8;
    --ds-accent-3:#f472b6;
    --ds-accent-glow:rgba(34,211,238,0.30);
    --ds-radius:30px;
    --ds-t:250ms cubic-bezier(0.4,0,0.2,1);
  }
<style>
/* --- GLASS GLOBAL VARIABEL (sesuai login.php) --- */
:root{
  --ds-bg:#0b1020;
  --ds-surface:rgba(255,255,255,0.09);
  .app-header{
    position:fixed;
    top:0;
    left:0;
    right:0;
    z-index:100;
    background:var(--ds-bg);
    border-bottom:1px solid var(--ds-border);
    backdrop-filter:blur(24px) saturate(180%);
    -webkit-backdrop-filter:blur(24px) saturate(180%);
    box-shadow:0 4px 20px rgba(2,6,23,0.5),0 0 0 1px rgba(255,255,255,0.08) inset;
  }
  .app-header .container{
    max-width:1200px;
    margin:0 auto;
  .app-header .logo{
    display:flex;
    align-items:center;
    gap:12px;
    text-decoration:none;
    color:var(--ds-text);
  }
  .app-header .logo .icon{
    width:40px;
    height:40px;
    border-radius:var(--ds-radius);
    background:linear-gradient(135deg,var(--ds-accent-1),var(--ds-accent-2),var(--ds-accent-3));
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:20px;
  }
  .app-header .logo .text{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:20px;
    font-weight:800;
    letter-spacing:-0.5px;
    color:var(--ds-text);
  }
  .app-header .logo .text span{
    font-size:12px;
    font-weight:400;
    color:var(--ds-text-dim);
    display:block;
  }
  .app-header .user-panel{
    display:flex;
    align-items:center;
    gap:16px;
  }
  .app-header .user-img{
    width:36px;
    height:36px;
    border-radius:50%;
    background:linear-gradient(135deg,var(--ds-accent-1),var(--ds-accent-2));
    display:flex;
    align-items:center;
    justify-content:center;
    font-weight:700;
    color:var(--ds-bg);
    font-size:16px;
  }
  .app-header .user-info .name{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:13px;
    font-weight:600;
    color:var(--ds-text);
  }
  .app-header .user-info .role{
    font-size:11px;
    text-transform:uppercase;
    letter-spacing:0.5px;
    color:var(--ds-text-dim);
  }
  .app-header .btn-logout{
    margin-left:auto;
    padding:8px 16px;
    background:rgba(255,255,255,0.05);
    border:1px solid var(--ds-border);
    border-radius:var(--ds-radius);
    color:var(--ds-text);
    font-size:12px;
    font-weight:600;
    text-transform:uppercase;
    letter-spacing:0.5px;
    transition:var(--ds-t);
  }
  .app-header .btn-logout:hover{
    background:rgba(255,255,255,0.10);
    border-color:var(--ds-border-hover);
  }
  .app-header .notif-bell{
    position:relative;
    width:36px;
    height:36px;
    border-radius:50%;
    background:rgba(255,255,255,0.05);
    display:flex;
    align-items:center;
    justify-content:center;
    cursor:pointer;
    transition:var(--ds-t);
  }
  .app-header .notif-bell:hover{
    background:rgba(255,255,255,0.08);
  }
  .app-header .notif-bell .notif-count{
    position:absolute;
    top:2px;
    right:2px;
    width:12px;
    height:12px;
    background:#f472b6;
    border-radius:50%;
    font-size:10px;
    font-weight:800;
    color:#fff;
    display:flex;
    align-items-center;
    justify-content:center;
  }
    padding:12px 24px;
    display:flex;
    align-items:center;
    justify-content:space-between;
  }
  --ds-border:rgba(255,255,255,0.18);
  --ds-text:#ffffff;
  --ds-text-dim:rgba(255,255,255,0.62);
  --ds-accent-1:#22d3ee;
  --ds-accent-2:#818cf8;
  --ds-accent-3:#f472b6;
  --ds-accent-glow:rgba(34,211,238,0.30);
  --ds-radius:30px;
  --ds-t:250ms cubic-bezier(0.4,0,0.2,1);
}
</style>
<?php
$page_title = $page_title ?? 'Aplikasi Absensi SDN Ciburayut 01';
if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    $db_cfg = __DIR__ . '/../config/database.php';
    if (is_file($db_cfg)) require_once $db_cfg;
}
$ta_cfg = __DIR__ . '/../config/tahun_ajaran.php';
if (is_file($ta_cfg)) require_once $ta_cfg;
<style>
  /* --- HEADER GLASS --- */
  .app-header{
    position:fixed;
    top:0;
    left:0;
    right:0;
    z-index:100;
    background:var(--ds-bg);
    border-bottom:1px solid var(--ds-border);
    backdrop-filter:blur(24px) saturate(180%);
    -webkit-backdrop-filter:blur(24px) saturate(180%);
    box-shadow:0 4px 20px rgba(2,6,23,0.5),0 0 0 1px rgba(255,255,255,0.08) inset;
  }
  .app-header .container{
    max-width:1200px;
    margin:0 auto;
    padding:12px 24px;
    display:flex;
    align-items:center;
    justify-content:space-between;
  }
  .app-header .logo{
    display:flex;
    align-items:center;
    gap:12px;
    text-decoration:none;
    color:var(--ds-text);
  }
  .app-header .logo .icon{
    width:40px;
    height:40px;
    border-radius:var(--ds-radius);
    background:linear-gradient(135deg,var(--ds-accent-1),var(--ds-accent-2),var(--ds-accent-3));
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:20px;
  }
  .app-header .logo .text{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:20px;
    font-weight:800;
    letter-spacing:-0.5px;
  }
  .app-header .logo .text span{
    font-size:12px;
    font-weight:400;
    color:var(--ds-text-dim);
    display:block;
  }
  .app-header .user-panel{
    display:flex;
    align-items:center;
    gap:16px;
  }
  .app-header .user-img{
    width:36px;
    height:36px;
    border-radius:50%;
    background:linear-gradient(135deg,var(--ds-accent-1),var(--ds-accent-2));
    display:flex;
    align-items:center;
    justify-content:center;
    font-weight:700;
    color:var(--ds-bg);
    font-size:16px;
  }
  .app-header .user-info .name{
    font-family:'Plus Jakarta Sans',sans-serif;
    font-size:13px;
    font-weight:600;
    color:var(--ds-text);
  }
  .app-header .user-info .role{
    font-size:11px;
    text-transform:uppercase;
    letter-spacing:0.5px;
    color:var(--ds-text-dim);
  }
  /* --- TOMBOL KELUAR DAN NOTIF --- */
  .app-header .btn-logout{
    margin-left:auto;
    padding:8px 16px;
    background:rgba(255,255,255,0.05);
    border:1px solid var(--ds-border);
    border-radius:var(--ds-radius);
    color:var(--ds-text);
    font-size:12px;
    font-weight:600;
    text-transform:uppercase;
    letter-spacing:0.5px;
    transition:var(--ds-t);
  }
  .app-header .btn-logout:hover{
    background:rgba(255,255,255,0.10);
    border-color:var(--ds-border-hover);
  }
  /* --- NOTIF BELL --- */
  .app-header .notif-bell{
    position:relative;
    width:36px;
    height:36px;
    border-radius:50%;
    background:rgba(255,255,255,0.05);
    display:flex;
    align-items:center;
    justify-content:center;
    cursor:pointer;
    transition:var(--ds-t);
  }
  .app-header .notif-bell:hover{
    background:rgba(255,255,255,0.08);
  }
  .app-header .notif-bell .notif-count{
    position:absolute;
    top:2px;
    right:2px;
    width:12px;
    height:12px;
    background:#f472b6;
    border-radius:50%;
    font-size:10px;
    font-weight:800;
    color:#fff;
    display:flex;
    align-items:center;
    justify-content:center;
  }
</style>
$ta_rows = (isset($koneksi) && $koneksi instanceof mysqli) ? ta_daftar($koneksi) : [];
$ta_current = (isset($koneksi) && $koneksi instanceof mysqli) ? ta_aktif($koneksi) : null;
$theme_name = 'navy';
$custom_theme_web = '';
if (isset($koneksi) && $koneksi instanceof mysqli) {
    $notif_cfg = __DIR__ . '/../config/notifikasi.php';
    if (is_file($notif_cfg)) require_once $notif_cfg;
    if (function_exists('app_notifikasi_init')) {
        app_notifikasi_init($koneksi);
        if (isset($_GET['notif_baca']) && ctype_digit((string)$_GET['notif_baca'])) app_notifikasi_baca($koneksi, (int)$_GET['notif_baca']);
        $notif_rows=[]; $notif_unread=0;
        $nq=mysqli_query($koneksi,"SELECT id,judul,pesan,status_baca,created_at FROM app_notifikasi ORDER BY id DESC LIMIT 12");
        if($nq) while($nr=mysqli_fetch_assoc($nq)){ $notif_rows[]=$nr; if(!(int)$nr['status_baca']) $notif_unread++; }
    }
    $theme_cfg = __DIR__ . '/../config/theme.php';
    if (is_file($theme_cfg)) {
        require_once $theme_cfg;
        $theme_name = tema_setting($koneksi);
        if ($theme_name === 'custom') {
            $custom_path = tema_custom_css($koneksi);
            if ($custom_path !== '') $custom_theme_web = '/absensi_sd/' . ltrim($custom_path, '/');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id" data-theme="<?= htmlspecialchars($theme_name, ENT_QUOTES, 'UTF-8'); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title); ?></title>
    <link rel="stylesheet" href="/absensi_sd/assets/css/main.css?v=<?= filemtime(__DIR__ . '/../assets/css/main.css'); ?>">
    <?php if ($custom_theme_web): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($custom_theme_web, ENT_QUOTES, 'UTF-8'); ?>?v=<?= time(); ?>">
    <?php endif; ?>
</head>
<body class="theme-<?= htmlspecialchars($theme_name, ENT_QUOTES, 'UTF-8'); ?>">
<style>
.app-notif{position:fixed;right:18px;top:14px;z-index:10000}.app-notif>button{border:0;background:#fff;border-radius:12px;padding:9px 12px;box-shadow:0 4px 18px rgba(15,35,70,.14);cursor:pointer;font-size:18px}.app-notif .badge{display:inline-flex;min-width:19px;height:19px;align-items:center;justify-content:center;background:#ef4444;color:#fff;border-radius:20px;font-size:11px;font-weight:800;margin-left:4px}.app-notif-panel{display:none;position:absolute;right:0;top:45px;width:330px;max-width:calc(100vw - 30px);background:#fff;border:1px solid #e5ebf3;border-radius:14px;box-shadow:0 15px 35px rgba(15,35,70,.18);padding:10px}.app-notif.open .app-notif-panel{display:block}.app-notif-item{display:block;padding:10px;border-radius:10px;text-decoration:none;color:#1e293b;border-bottom:1px solid #f1f5f9}.app-notif-item.unread{background:#eff6ff}.app-notif-item b{display:block}.app-notif-item small{color:#64748b;display:block;margin-top:3px}.app-notif-empty{padding:15px;color:#64748b;text-align:center}
</style>
<div class="app-notif" id="appNotif">
<button type="button" id="appNotifBtn" aria-label="Notifikasi">🔔<?php if(!empty($notif_unread)): ?><span class="badge"><?= (int)$notif_unread; ?></span><?php endif; ?></button>
<div class="app-notif-panel">
<?php if(!empty($notif_rows)): foreach($notif_rows as $nr): ?>
<a class="app-notif-item <?= !(int)$nr['status_baca']?'unread':''; ?>" href="?notif_baca=<?= (int)$nr['id']; ?>">
<b><?= htmlspecialchars($nr['judul'],ENT_QUOTES,'UTF-8'); ?></b>
<span><?= htmlspecialchars($nr['pesan'],ENT_QUOTES,'UTF-8'); ?></span>
<small><?= htmlspecialchars($nr['created_at'],ENT_QUOTES,'UTF-8'); ?></small>
</a>
<?php endforeach; else: ?><div class="app-notif-empty">Belum ada notifikasi.</div><?php endif; ?>
</div></div>
<script>document.getElementById('appNotifBtn')?.addEventListener('click',()=>document.getElementById('appNotif')?.classList.toggle('open'));</script>
<button type="button" class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Buka menu" aria-controls="appSidebar" aria-expanded="false">☰</button>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<?php if ($ta_rows && $ta_current): ?>
<div class="global-ta">
    <span class="global-ta-label">📅</span>
    <form method="post" action="/absensi_sd/config/set_tahun_ajaran.php" class="global-ta-form">
        <input type="hidden" name="redirect" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/absensi_sd/index.php', ENT_QUOTES, 'UTF-8'); ?>">
        <select name="id_tahun_ajaran" aria-label="Tahun Ajaran aktif" onchange="this.form.submit()">
        <?php foreach ($ta_rows as $ta): ?>
            <option value="<?= (int)$ta['id_tahun_ajaran']; ?>" <?= (int)$ta['id_tahun_ajaran']===(int)$ta_current['id_tahun_ajaran']?'selected':''; ?>><?= htmlspecialchars($ta['tahun_ajaran'].' • '.$ta['semester'], ENT_QUOTES, 'UTF-8'); ?></option>
        <?php endforeach; ?>
        </select>
    </form>
</div>
<?php endif; ?>
