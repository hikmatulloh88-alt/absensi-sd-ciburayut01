<?php
require_once __DIR__ . '/ui_helper.php';
if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    $db_cfg = __DIR__ . '/../config/database.php';
    if (is_file($db_cfg)) require_once $db_cfg;
}
if (isset($koneksi) && $koneksi instanceof mysqli && !function_exists('app_current_school')) {
    $sb_cfg = __DIR__ . '/../config/schema_bootstrap.php';
    if (is_file($sb_cfg)) require_once $sb_cfg;
}
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['id' => 1, 'nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01', 'tagline_aplikasi' => 'Sistem Informasi Cerdas Administrasi & Buku Induk'];
$school_id_ctx = (int)($school_ctx['id'] ?? 1);
$page_title = $page_title ?? ($school_ctx['nama_aplikasi'] . ' — ' . $school_ctx['nama_sekolah']);
$ta_cfg = __DIR__ . '/../config/tahun_ajaran.php';
if (is_file($ta_cfg)) require_once $ta_cfg;
$ta_rows = (isset($koneksi) && $koneksi instanceof mysqli) ? ta_daftar($koneksi) : [];
$ta_current = (isset($koneksi) && $koneksi instanceof mysqli) ? ta_aktif($koneksi) : null;
$theme_name = 'navy';
$custom_theme_web = '';
if (isset($koneksi) && $koneksi instanceof mysqli) {
    $notif_cfg = __DIR__ . '/../config/notifikasi.php';
    if (is_file($notif_cfg)) require_once $notif_cfg;
    if (function_exists('app_notifikasi_init')) {
        try {
            app_notifikasi_init($koneksi);
            if (isset($_GET['notif_baca']) && ctype_digit((string)$_GET['notif_baca'])) app_notifikasi_baca($koneksi, (int)$_GET['notif_baca']);
            $notif_rows=[]; $notif_unread=0;
            $nq=@mysqli_query($koneksi,"SELECT id,judul,pesan,status_baca,created_at FROM app_notifikasi WHERE school_id = $school_id_ctx ORDER BY id DESC LIMIT 12");
            if($nq) while($nr=mysqli_fetch_assoc($nq)){ $notif_rows[]=$nr; if(!(int)$nr['status_baca']) $notif_unread++; }
        } catch (Throwable $e) {
            error_log('[header notifikasi] ' . $e->getMessage());
            $notif_rows = []; $notif_unread = 0;
        }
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
<html lang="id" data-ui-theme="cyber" data-theme="cyber">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title); ?></title>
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
    <link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"></noscript>
    <link rel="stylesheet" href="/absensi_sd/assets/css/main.css?v=<?= is_file(__DIR__ . '/../assets/css/main.css') ? filemtime(__DIR__ . '/../assets/css/main.css') : '1'; ?>">
    <link rel="stylesheet" href="/absensi_sd/assets/css/glass-modern.css?v=<?= is_file(__DIR__ . '/../assets/css/glass-modern.css') ? filemtime(__DIR__ . '/../assets/css/glass-modern.css') : '1'; ?>">
    <?php if ($custom_theme_web): ?>
        <link rel="stylesheet" href="<?= htmlspecialchars($custom_theme_web, ENT_QUOTES, 'UTF-8'); ?>?v=<?= time(); ?>">
    <?php endif; ?>
    <style>
      :root{
        --ds-bg:#0b1020;
        --ds-surface:rgba(255,255,255,0.09);
        --ds-border:rgba(255,255,255,0.18);
        --ds-border-hover:rgba(255,255,255,0.32);
        --ds-text:#ffffff;
        --ds-text-dim:rgba(255,255,255,0.62);
        --ds-accent-1:#22d3ee;
        --ds-accent-2:#818cf8;
        --ds-accent-3:#f472b6;
        --ds-accent-glow:rgba(34,211,238,0.30);
        --ds-radius:30px;
        --ds-t:250ms cubic-bezier(0.4,0,0.2,1);
      }
      .app-header{
        position:fixed;top:0;left:0;right:0;z-index:100;background:var(--ds-bg);
        border-bottom:1px solid var(--ds-border);backdrop-filter:blur(24px) saturate(180%);
        -webkit-backdrop-filter:blur(24px) saturate(180%);
        box-shadow:0 4px 20px rgba(2,6,23,0.5),0 0 0 1px rgba(255,255,255,0.08) inset;
      }
      .app-header .container{max-width:1200px;margin:0 auto;padding:12px 24px;display:flex;align-items:center;justify-content:space-between}
      .app-header .logo{display:flex;align-items:center;gap:12px;text-decoration:none;color:var(--ds-text)}
      .app-header .logo .icon{width:40px;height:40px;border-radius:var(--ds-radius);background:linear-gradient(135deg,var(--ds-accent-1),var(--ds-accent-2),var(--ds-accent-3));display:flex;align-items:center;justify-content:center;font-size:20px}
      .app-header .logo .text{font-family:'Plus Jakarta Sans',sans-serif;font-size:20px;font-weight:800;letter-spacing:-0.5px}
      .app-header .logo .text span{font-size:12px;font-weight:400;color:var(--ds-text-dim);display:block}
      .app-header .user-panel{display:flex;align-items:center;gap:16px}
      .app-header .user-img{width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,var(--ds-accent-1),var(--ds-accent-2));display:flex;align-items:center;justify-content:center;font-weight:700;color:var(--ds-bg);font-size:16px}
      .app-header .user-info .name{font-family:'Plus Jakarta Sans',sans-serif;font-size:13px;font-weight:600;color:var(--ds-text)}
      .app-header .user-info .role{font-size:11px;text-transform:uppercase;letter-spacing:0.5px;color:var(--ds-text-dim)}
      .app-header .btn-logout{margin-left:auto;padding:8px 16px;background:rgba(255,255,255,0.05);border:1px solid var(--ds-border);border-radius:var(--ds-radius);color:var(--ds-text);font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:0.5px;transition:var(--ds-t)}
      .app-header .btn-logout:hover{background:rgba(255,255,255,0.10);border-color:var(--ds-border-hover)}
      .app-header .notif-bell{position:relative;width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,0.05);display:flex;align-items:center;justify-content:center;cursor:pointer;transition:var(--ds-t)}
      .app-header .notif-bell:hover{background:rgba(255,255,255,0.08)}
      .app-header .notif-bell .notif-count{position:absolute;top:2px;right:2px;width:12px;height:12px;background:#f472b6;border-radius:50%;font-size:10px;font-weight:800;color:#fff;display:flex;align-items:center;justify-content:center}
    </style>
</head>
<body class="theme-<?= htmlspecialchars($theme_name, ENT_QUOTES, 'UTF-8'); ?>">
<div class="playful-orbs no-print" aria-hidden="true">
    <div class="playful-orb orb-1"></div>
    <div class="playful-orb orb-2"></div>
    <div class="playful-orb orb-3"></div>
</div>
<style>
.app-notif{position:fixed;right:18px;top:14px;z-index:10000}.app-notif>button{border:1px solid var(--play-border,rgba(255,255,255,0.4));background:var(--play-glass,#fff);color:var(--play-text,#1e293b);backdrop-filter:blur(14px);border-radius:12px;padding:9px 12px;box-shadow:0 4px 18px rgba(15,35,70,.14);cursor:pointer;font-size:18px}.app-notif .badge{display:inline-flex;min-width:19px;height:19px;align-items:center;justify-content:center;background:#ef4444;color:#fff;border-radius:20px;font-size:11px;font-weight:800;margin-left:4px}.app-notif-panel{display:none;position:absolute;right:0;top:45px;width:330px;max-width:calc(100vw - 30px);background:var(--play-glass-strong,#fff);color:var(--play-text,#1e293b);backdrop-filter:blur(18px);border:1px solid var(--play-border,#e5ebf3);border-radius:16px;box-shadow:0 15px 35px rgba(15,35,70,.18);padding:10px}.app-notif.open .app-notif-panel{display:block}.app-notif-item{display:block;padding:10px;border-radius:10px;text-decoration:none;color:var(--play-text,#1e293b);border-bottom:1px solid var(--play-row-border,#f1f5f9)}.app-notif-item.unread{background:var(--play-accent-soft,#eff6ff)}.app-notif-item b{display:block}.app-notif-item small{color:var(--play-muted,#64748b);display:block;margin-top:3px}.app-notif-empty{padding:15px;color:var(--play-muted,#64748b);text-align:center}
@media(max-width:768px){.pwa-install-top{display:none!important}}
</style>
<div class="mobile-top-strip no-print" aria-hidden="true"></div>
<button type="button" class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Buka menu" aria-controls="appSidebar" aria-expanded="false">☰</button>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<?php
$__is_subpage = (strpos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/modules/') !== false) || (basename((string)($_SERVER['PHP_SELF'] ?? 'index.php')) !== 'index.php');
if ($__is_subpage):
    $__home_url = (strtolower((string)($_SESSION['role'] ?? '')) === 'siswa') ? '/absensi_sd/modules/portal_siswa/' : '/absensi_sd/index.php';
?>
<div class="page-nav-bar no-print" role="navigation" aria-label="Navigasi Kembali">
    <button type="button" class="page-nav-btn page-nav-back" id="globalBackBtn" data-fallback="<?= htmlspecialchars($__home_url, ENT_QUOTES, 'UTF-8'); ?>">
        <span>←</span><span class="page-nav-back-label">Kembali</span>
    </button>
    <a class="page-nav-btn page-nav-home" href="<?= htmlspecialchars($__home_url, ENT_QUOTES, 'UTF-8'); ?>">
        <span>🏠</span><span class="page-nav-home-label">Dashboard</span>
    </a>
</div>
<script>
document.getElementById('globalBackBtn')?.addEventListener('click', function () {
    const fallback = this.getAttribute('data-fallback') || '/absensi_sd/index.php';
    if (window.history.length > 1 && document.referrer && document.referrer.indexOf(window.location.origin) === 0 && document.referrer !== window.location.href) {
        window.history.back();
    } else {
        window.location.href = fallback;
    }
});
</script>
<?php endif; ?>
<div class="top-right-tools no-print">
  <button type="button" class="theme-btn pwa-install-top" data-pwa-install hidden style="display:none" title="Install Aplikasi SICIBU ke HP / PC">
    <span>📲</span><span class="theme-btn-label">Install App</span>
  </button>
  <div class="theme-switcher" id="themeSwitcher">
    <button type="button" class="theme-btn" id="themeSwitcherBtn" aria-haspopup="true" aria-expanded="false" title="Ganti Tema Tampilan">
      <span class="theme-dot cyber" id="activeThemeDot"></span>
      <span>🎨</span>
      <span class="theme-btn-label">Tema</span>
    </button>
    <div class="theme-menu" role="menu" aria-label="Pilih Tema">
      <button type="button" class="theme-opt" data-theme-choice="cyber" role="menuitem">
        <span class="theme-opt-left"><span class="theme-dot cyber"></span><span>Cyber-Robotics Digital</span></span>
        <span class="theme-check">✓</span>
      </button>
      <button type="button" class="theme-opt" data-theme-choice="ceria" role="menuitem">
        <span class="theme-opt-left"><span class="theme-dot ceria"></span><span>Ceria SD</span></span>
        <span class="theme-check"></span>
      </button>
      <button type="button" class="theme-opt" data-theme-choice="nusantara" role="menuitem">
        <span class="theme-opt-left"><span class="theme-dot nusantara"></span><span>Merah Putih Nusantara</span></span>
        <span class="theme-check"></span>
      </button>
      <button type="button" class="theme-opt" data-theme-choice="eco" role="menuitem">
        <span class="theme-opt-left"><span class="theme-dot eco"></span><span>Alam Hijau Segar</span></span>
        <span class="theme-check"></span>
      </button>
      <button type="button" class="theme-opt" data-theme-choice="neon" role="menuitem">
        <span class="theme-opt-left"><span class="theme-dot neon"></span><span>Mode Malam Neon</span></span>
        <span class="theme-check"></span>
      </button>
    </div>
  </div>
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
    </div>
  </div>
  <a href="/absensi_sd/logout.php" class="top-logout-btn" title="Keluar dari akun SICIBU" onclick="return confirm('Keluar dari aplikasi SICIBU?');">
    <span class="top-logout-icon">🚪</span><span class="top-logout-label">Keluar</span>
  </a>
</div>
<script>
(function () {
    const notifBtn = document.getElementById('appNotifBtn');
    const notifBox = document.getElementById('appNotif');
    const swBox = document.getElementById('themeSwitcher');
    const swBtn = document.getElementById('themeSwitcherBtn');
    const dot = document.getElementById('activeThemeDot');
    const labels = {
        cyber: 'Cyber-Robotics Digital',
        ceria: 'Ceria SD',
        nusantara: 'Merah Putih Nusantara',
        eco: 'Alam Hijau Segar',
        neon: 'Mode Malam Neon'
    };

    function applyTheme(t, notify) {
        if (!labels[t]) t = 'cyber';
        document.documentElement.setAttribute('data-ui-theme', t);
        document.documentElement.setAttribute('data-theme', t);
        try {
            localStorage.setItem('absensi_theme', t);
            localStorage.setItem('absensi_theme_cyber_init', '1');
        } catch (e) {}
        if (dot) dot.className = 'theme-dot ' + t;
        document.querySelectorAll('.theme-opt').forEach(function (el) {
            const active = el.getAttribute('data-theme-choice') === t;
            el.classList.toggle('active', active);
            const chk = el.querySelector('.theme-check');
            if (chk) chk.textContent = active ? '✓' : '';
        });
        if (notify && window.showAppToast) {
            window.showAppToast('Tema diubah ke ' + labels[t], 'success');
        }
    }

    applyTheme(document.documentElement.getAttribute('data-ui-theme') || 'cyber', false);

    if (notifBtn && notifBox) {
        notifBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (swBox) swBox.classList.remove('open');
            notifBox.classList.toggle('open');
        });
    }
    if (swBtn && swBox) {
        swBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (notifBox) notifBox.classList.remove('open');
            const open = swBox.classList.toggle('open');
            swBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }
    document.querySelectorAll('.theme-opt').forEach(function (btn) {
        btn.addEventListener('click', function () {
            applyTheme(btn.getAttribute('data-theme-choice'), true);
            if (swBox) swBox.classList.remove('open');
            if (swBtn) swBtn.setAttribute('aria-expanded', 'false');
        });
    });
    document.addEventListener('click', function (e) {
        if (swBox && !swBox.contains(e.target)) { swBox.classList.remove('open'); if (swBtn) swBtn.setAttribute('aria-expanded', 'false'); }
        if (notifBox && !notifBox.contains(e.target)) notifBox.classList.remove('open');
    });
})();
</script>
<div class="app-toast-wrap no-print" id="appToastWrap" aria-live="polite"></div>
<script>
window.showAppToast = function (msg, type) {
    const wrap = document.getElementById('appToastWrap');
    if (!wrap || !msg) return;
    const t = document.createElement('div');
    t.className = 'app-toast ' + (type === 'error' ? 'error' : 'success');
    t.innerHTML = '<span>' + (type === 'error' ? '⚠️' : '✅') + '</span><span></span>';
    t.querySelectorAll('span')[1].textContent = msg;
    wrap.appendChild(t);
    setTimeout(function () {
        t.style.opacity = '0';
        t.style.transition = 'opacity 0.25s ease';
        setTimeout(function () { t.remove(); }, 260);
    }, 4200);
};
document.addEventListener('DOMContentLoaded', function () {
    const alertEl = document.querySelector('.alert-success, .alert-error, .alert.success, .alert.error');
    if (alertEl && alertEl.textContent.trim() !== '') {
        const isErr = alertEl.classList.contains('alert-error') || alertEl.classList.contains('error');
        window.showAppToast(alertEl.textContent.trim(), isErr ? 'error' : 'success');
    }

    /* Proteksi anti double-click pada semua form POST & tombol Sinkron */
    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (e.defaultPrevented) return;
        const method = (form.getAttribute('method') || 'get').toLowerCase();
        if (method !== 'post') return;
        if (form.hasAttribute('data-no-lock') || form.getAttribute('target') === '_blank') return;

        /* Abaikan form aksi export/download file agar tombol tetap aktif */
        const aksiEl = form.querySelector('input[name="aksi"], button[type="submit"][name="aksi"]');
        const aksiVal = aksiEl ? (aksiEl.value || '').toLowerCase() : '';
        if (aksiVal.indexOf('export') !== -1 || aksiVal.indexOf('download') !== -1 || aksiVal.indexOf('unduh') !== -1) return;

        if (form.dataset.submitting === '1') {
            e.preventDefault();
            return;
        }
        form.dataset.submitting = '1';
        const btns = form.querySelectorAll('button[type="submit"], button:not([type])');
        btns.forEach(function (b) {
            b.dataset.origHtml = b.innerHTML;
            b.disabled = true;
            b.style.opacity = '0.72';
            if (b === e.submitter || btns.length === 1) {
                b.textContent = '⏳ Memproses...';
            }
        });
        setTimeout(function () {
            form.dataset.submitting = '0';
            btns.forEach(function (b) {
                b.disabled = false;
                b.style.opacity = '';
                if (b.dataset.origHtml) b.innerHTML = b.dataset.origHtml;
            });
        }, 45000);
    });

    /* Keepalive session otomatis setiap 10 menit & saat tab kembali aktif */
    (function setupSessionKeepalive() {
        var lastPing = Date.now();
        var warnedOut = false;
        function pingSession() {
            if (document.hidden) return;
            lastPing = Date.now();
            fetch('/absensi_sd/config/keepalive.php', {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store'
            }).then(function (r) {
                if (r.status === 401 && !warnedOut) {
                    warnedOut = true;
                    if (window.showAppToast) {
                        window.showAppToast('Sesi login telah berakhir. Buka tab baru untuk login kembali tanpa menutup pekerjaan Anda.', 'error');
                    }
                    return null;
                }
                return r.ok ? r.json() : null;
            }).then(function (data) {
                if (data && data.ok) {
                    warnedOut = false;
                    try {
                        document.dispatchEvent(new CustomEvent('app:session-refreshed', { detail: data }));
                    } catch (_e) {}
                }
            }).catch(function () {});
        }
        setInterval(pingSession, 600000);
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && (Date.now() - lastPing) >= 300000) {
                pingSession();
            }
        });
    })();

    document.querySelectorAll('a[href*="sync_absensi="], a[href*="sync_eskul="]').forEach(function (a) {
        a.addEventListener('click', function () {
            if (a.dataset.syncing === '1') return false;
            a.dataset.syncing = '1';
            a.style.pointerEvents = 'none';
            a.style.opacity = '0.7';
            a.textContent = '⏳ Menyinkronkan...';
        });
    });
});
</script>
<script src="/absensi_sd/assets/js/pwa-install.js?v=1" defer></script>
