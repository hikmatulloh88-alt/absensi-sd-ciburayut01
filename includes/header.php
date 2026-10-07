<?php
$page_title = $page_title ?? 'Aplikasi Absensi SDN Ciburayut 01';
if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    $db_cfg = __DIR__ . '/../config/database.php';
    if (is_file($db_cfg)) require_once $db_cfg;
}
$ta_cfg = __DIR__ . '/../config/tahun_ajaran.php';
if (is_file($ta_cfg)) require_once $ta_cfg;
$ta_rows = (isset($koneksi) && $koneksi instanceof mysqli) ? ta_daftar($koneksi) : [];
$ta_current = (isset($koneksi) && $koneksi instanceof mysqli) ? ta_aktif($koneksi) : null;
$theme_name = 'navy';
$custom_theme_web = '';
if (isset($koneksi) && $koneksi instanceof mysqli) {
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
