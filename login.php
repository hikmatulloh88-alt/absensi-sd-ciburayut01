<?php
require_once __DIR__ . '/config/session_helper.php';
app_session_boot();
require_once __DIR__ . '/config/database.php';
if (isset($koneksi) && $koneksi instanceof mysqli && !function_exists('app_current_school')) {
    $_sb_login = __DIR__ . '/config/schema_bootstrap.php';
    if (is_file($_sb_login)) { require_once $_sb_login; }
}

if (!empty($_SESSION['login_user']) && !empty($_SESSION['user_id'])) {
    if (strtolower((string)($_SESSION['role'] ?? '')) === 'siswa') {
        header('Location: modules/portal_siswa/');
    } else {
        header('Location: index.php');
    }
    exit;
}

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function find_col($columns, $names){
    foreach($names as $n) if(isset($columns[$n])) return $n;
    return null;
}

$columns = [];
try {
    $res = @mysqli_query($koneksi, "SHOW COLUMNS FROM users");
    if ($res) while ($c = mysqli_fetch_assoc($res)) $columns[$c['Field']] = $c;
} catch (Throwable $e) {
}

$user_col   = find_col($columns, ['username','user','email']);
$pass_col   = find_col($columns, ['password','pass']);
$status_col = find_col($columns, ['status','aktif','is_active']);
$role_col   = find_col($columns, ['role','level']);
$name_col   = find_col($columns, ['nama','nama_user','name']);
$guru_col   = find_col($columns, ['id_guru']);
$siswa_col  = find_col($columns, ['id_siswa']);
$school_col = find_col($columns, ['school_id']);
$id_col     = find_col($columns, ['id_user','id']);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (!$user_col || !$pass_col || !$id_col) {
        $error = 'Struktur tabel users belum sesuai untuk login.';
    } elseif ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        try {
            $stmt = mysqli_prepare($koneksi, "SELECT * FROM users WHERE `$user_col` = ? LIMIT 1");
            if (!$stmt) {
                $error = 'Login gagal: tidak dapat menyiapkan query akun.';
            } else {
                mysqli_stmt_bind_param($stmt, 's', $username);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                $user = $result ? mysqli_fetch_assoc($result) : null;
                mysqli_stmt_close($stmt);

                if (!$user) {
                    $error = 'Username atau password salah.';
                } else {
                    $status_ok = true;
                    if ($status_col) {
                        $status = strtolower(trim((string)($user[$status_col] ?? '')));
                        $status_ok = in_array($status, ['', 'aktif', 'active', '1', 'ya'], true);
                    }

                    if (!$status_ok) {
                        $error = 'Akun sedang tidak aktif.';
                    } else {
                        $password_db = (string)($user[$pass_col] ?? '');
                        $password_ok = password_verify($password, $password_db);

                        // Kompatibel dengan akun lama plain-text; setelah login langsung di-hash.
                        if (!$password_ok && $password_db !== '' && hash_equals($password_db, $password)) {
                            $password_ok = true;
                            $new_hash = password_hash($password, PASSWORD_DEFAULT);
                            try {
                                $up = mysqli_prepare($koneksi, "UPDATE users SET `$pass_col` = ? WHERE `$id_col` = ? LIMIT 1");
                                if ($up) {
                                    $uid = (int)($user[$id_col] ?? 0);
                                    mysqli_stmt_bind_param($up, 'si', $new_hash, $uid);
                                    mysqli_stmt_execute($up);
                                    mysqli_stmt_close($up);
                                }
                            } catch (Throwable $eUp) {
                                error_log('[login password rehash] ' . $eUp->getMessage());
                            }
                        }

                        if (!$password_ok) {
                            $error = 'Username atau password salah.';
                        } else {
                            $role_value = strtolower(trim((string)($user[$role_col] ?? '')));
                            $role_map = [
                                'admin' => 'Admin',
                                'administrator' => 'Admin',
                                'operator' => 'Operator',
                                'guru' => 'Guru',
                                'siswa' => 'Siswa',
                                'student' => 'Siswa',
                                'murid' => 'Siswa',
                            ];

                            if (!isset($role_map[$role_value])) {
                                $error = 'Role akun tidak dikenali. Hubungi Admin untuk memperbaiki role akun.';
                            } else {
                                $user_school_id = $school_col ? max(1, (int)($user[$school_col] ?? 1)) : 1;
                                $school_active_ok = true;
                                try {
                                    $chk_sch = @mysqli_query($koneksi, "SHOW TABLES LIKE 'schools'");
                                    if ($chk_sch && mysqli_num_rows($chk_sch) > 0) {
                                        $q_sch = @mysqli_prepare($koneksi, "SELECT status_aktif, masa_berlaku FROM schools WHERE id = ? LIMIT 1");
                                        if ($q_sch) {
                                            mysqli_stmt_bind_param($q_sch, 'i', $user_school_id);
                                            mysqli_stmt_execute($q_sch);
                                            $rs_sch = mysqli_stmt_get_result($q_sch);
                                            if ($rs_sch && ($r_sch = mysqli_fetch_assoc($rs_sch))) {
                                                if ((int)($r_sch['status_aktif'] ?? 1) === 0) {
                                                    $school_active_ok = false;
                                                    $error = 'Layanan sekolah ini sedang dinonaktifkan. Hubungi administrator.';
                                                } elseif (!empty($r_sch['masa_berlaku']) && $r_sch['masa_berlaku'] < date('Y-m-d')) {
                                                    $school_active_ok = false;
                                                    $error = 'Masa berlaku langganan sekolah telah berakhir. Hubungi administrator.';
                                                }
                                            }
                                            mysqli_stmt_close($q_sch);
                                        }
                                    }
                                } catch (Throwable $e) {
                                }

                                if ($school_active_ok) {
                                    session_regenerate_id(true);
                                    $_SESSION['login_user'] = true;
                                    $_SESSION['user_id'] = (int)($user[$id_col] ?? 0);
                                    $_SESSION['school_id'] = $user_school_id;
                                    $_SESSION['username'] = $user[$user_col] ?? $username;
                                    $_SESSION['nama_user'] = $name_col ? ($user[$name_col] ?? $username) : $username;
                                    $_SESSION['role'] = $role_map[$role_value];
                                    $_SESSION['id_guru'] = $guru_col ? ($user[$guru_col] ?? null) : null;
                                    $_SESSION['id_siswa'] = $siswa_col ? ($user[$siswa_col] ?? null) : null;

                                    if ($_SESSION['role'] === 'Siswa') {
                                        header('Location: modules/portal_siswa/');
                                    } else {
                                        header('Location: index.php');
                                    }
                                    exit;
                                }
                            }
                        }
                    }
                }
            }
        } catch (Throwable $eLogin) {
            error_log('[login POST] ' . $eLogin->getMessage());
            $error = 'Terjadi kendala koneksi saat memverifikasi akun. Silakan coba lagi.';
        }
    }
}

$login_school = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school')) ? app_current_school($koneksi) : [];
$nama_aplikasi    = trim((string)($login_school['nama_aplikasi'] ?? 'SICIBU')) ?: 'SICIBU';
$tagline_aplikasi = trim((string)($login_school['tagline_aplikasi'] ?? 'Sistem Informasi Cerdas Administrasi & Buku Induk')) ?: 'Sistem Informasi Cerdas Administrasi & Buku Induk';
$nama_sekolah     = trim((string)($login_school['nama_sekolah'] ?? 'SDN CIBURAYUT 01')) ?: 'SDN CIBURAYUT 01';
$kecamatan_sch    = trim((string)($login_school['kecamatan'] ?? 'Cigombong'));
$kabupaten_sch    = trim((string)($login_school['kabupaten_kota'] ?? 'Bogor'));
$lokasi_footer    = trim($kecamatan_sch . ($kecamatan_sch !== '' && $kabupaten_sch !== '' ? ', ' : '') . $kabupaten_sch);
$logo             = trim((string)($login_school['logo_sekolah'] ?? ''));
if ($logo === '') {
    try {
        $qt_l = @mysqli_query($koneksi, "SHOW TABLES LIKE 'sekolah'");
        if ($qt_l && mysqli_num_rows($qt_l) > 0) {
            $rp = @mysqli_query($koneksi, "SELECT * FROM sekolah LIMIT 1");
            if ($rp && ($s = mysqli_fetch_assoc($rp))) {
                if (!empty($s['nama_sekolah']) && $nama_sekolah === 'SDN CIBURAYUT 01') $nama_sekolah = $s['nama_sekolah'];
                foreach (['logo','logo_sekolah','path_logo'] as $lc) {
                    if (isset($s[$lc]) && trim((string)$s[$lc]) !== '') { $logo = trim($s[$lc]); break; }
                }
            }
        }
    } catch (Throwable $e) {
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — <?= h($nama_aplikasi) ?> | <?= h($nama_sekolah) ?></title>
<link rel="icon" type="image/png" href="assets/img/logo_sicibu_icon.png">
<link rel="manifest" href="/absensi_sd/manifest.json?v=2">
<meta name="theme-color" content="#060D1A">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="SICIBU">
<link rel="apple-touch-icon" sizes="180x180" href="/absensi_sd/assets/img/apple-touch-icon.png?v=2">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Orbitron:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  :root{
    --ds-bg:#060D1A;
    --ds-bg-2:#0B172A;
    --ds-surface:rgba(15,28,48,0.78);
    --ds-input:#0F1E36;
    --ds-border:rgba(0,229,255,0.25);
    --ds-border-hover:rgba(0,229,255,0.48);
    --ds-text:#F8FAFC;
    --ds-text-dim:#CBD5E1;
    --ds-text-muted:#CBD5E1;
    --ds-accent-1:#00E5FF;
    --ds-accent-2:#2979FF;
    --ds-accent-3:#FFB300;
    --ds-accent-glow:rgba(0,229,255,0.28);
    --ds-radius:22px;
    --ds-t:250ms cubic-bezier(0.4,0,0.2,1);
  }
  *{box-sizing:border-box;margin:0;padding:0}
  html,body{
    min-height:100vh;
    font-family:'Plus Jakarta Sans',system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
    background:linear-gradient(145deg,var(--ds-bg) 0%,#091324 48%,var(--ds-bg-2) 100%);
    color:var(--ds-text);overflow-x:hidden;
  }
  body{
    display:flex;align-items:center;justify-content:center;padding:24px;
    position:relative;
  }
body::before{
  content:"";
  position:fixed;inset:0;z-index:0;pointer-events:none;
  opacity:0.045;
  background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='96' height='84' viewBox='0 0 96 84'%3E%3Cg fill='none' stroke='%2300E5FF' stroke-width='1'%3E%3Cpolygon points='24,2 48,16 48,44 24,58 0,44 0,16'/%3E%3Cpolygon points='72,2 96,16 96,44 72,58 48,44 48,16'/%3E%3Cpolygon points='48,44 72,58 72,84 48,98 24,84 24,58'/%3E%3Ccircle cx='24' cy='30' r='2' fill='%2300E5FF'/%3E%3Ccircle cx='72' cy='30' r='2' fill='%232979FF'/%3E%3Cpath d='M0 42H96M24 0V84' stroke-opacity='0.35'/%3E%3C/g%3E%3C/svg%3E");
  background-size:96px 84px;
}
body::after{
  content:"";
  position:fixed;top:28%;left:50%;width:720px;height:720px;
  transform:translate(-50%,-50%);
  background:radial-gradient(circle, rgba(0,229,255,0.22) 0%, rgba(41,121,255,0.14) 38%, transparent 64%);
  z-index:0;pointer-events:none;filter:blur(85px);
  animation:pulseGlow 18s ease-in-out infinite alternate;
}
@keyframes pulseGlow{
  0%{opacity:0.55;transform:translate(-50%,-50%) scale(1);}
  100%{opacity:0.9;transform:translate(-50%,-50%) scale(1.12);}
}
@supports not ((backdrop-filter: blur(14px)) or (-webkit-backdrop-filter: blur(14px))) {
  .login-shell,.brand,.panel{background:rgba(15,28,48,0.94) !important;}
}
html,body{min-height:100%}
body{
  display:flex !important;
  align-items:center !important;
  justify-content:center !important;
  padding:24px 16px !important;
  overflow-x:hidden;
  overflow-y:auto;
}
.login-shell{
  position:relative;z-index:1;
  width:min(450px,100%);
  display:flex;flex-direction:column;
  border:1px solid var(--ds-border);
  border-top:2px solid var(--ds-accent-1);
  border-radius:var(--ds-radius);
  overflow:hidden;
  background:var(--ds-surface);
  backdrop-filter:blur(14px) saturate(160%);
  -webkit-backdrop-filter:blur(14px) saturate(160%);
  box-shadow:
    0 32px 80px rgba(2,6,23,0.72),
    0 0 28px rgba(0,229,255,0.14),
    inset 0 1px 0 rgba(0,229,255,0.22);
}
.brand{
  padding:32px 32px 22px;
  display:flex;flex-direction:column;align-items:center;text-align:center;
  color:var(--ds-text);
  background:linear-gradient(180deg, rgba(0,229,255,0.08) 0%, rgba(15,28,48,0.12) 100%);
  border-bottom:1px solid var(--ds-border);
  position:relative;overflow:hidden;
}
.brand::after{
  content:"";
  position:absolute;left:50%;top:-70px;transform:translateX(-50%);
  width:320px;height:220px;
  background:radial-gradient(circle, rgba(34,211,238,0.28), transparent 68%);
  pointer-events:none;z-index:0;
}
.brand > *{position:relative;z-index:1;}
.brand-badge{
  padding:0;
  border-radius:0;
  background:transparent;
  display:inline-flex;align-items:center;justify-content:center;
  margin-bottom:14px;
  border:0;
  box-shadow:none;
  animation:floatBadge 7s ease-in-out infinite;
}
@keyframes floatBadge{
  0%,100%{transform:translateY(0);}
  50%{transform:translateY(-6px);}
}
.brand-badge img{
  max-height:112px;
  width:auto;
  height:auto;
  max-width:210px;
  display:block;
  object-fit:contain;
  filter:drop-shadow(0 12px 28px rgba(34,211,238,0.35));
}
.brand-badge span{font-size:44px}
.brand h1{
  margin:0 0 4px;
  font-family:'Orbitron','Plus Jakarta Sans',sans-serif;
  font-size:31px;line-height:1.12;letter-spacing:1.4px;
  font-weight:800;color:#F8FAFC;
  text-shadow:0 0 18px rgba(0,229,255,0.35);
}
.brand .brand-sub{
  margin:0 0 6px;
  color:#00E5FF;
  font-size:14.5px;font-weight:700;letter-spacing:0.3px;
}
.brand .brand-loc{
  margin:0;
  color:#CBD5E1;
  font-size:12px;font-weight:700;letter-spacing:1.4px;text-transform:uppercase;
}
.panel{
  padding:28px 32px 30px;
  background:transparent;
  display:flex;flex-direction:column;justify-content:center;
}
.field{margin-bottom:18px}
.field label{
  display:block;margin-bottom:8px;font-size:12px;font-weight:700;
  letter-spacing:0.4px;color:var(--ds-text-muted);text-transform:uppercase;
}
.field input{
  width:100%;height:50px;padding:0 18px;
  border:1px solid var(--ds-border);border-radius:14px;
  outline:none;font-size:15px;color:#FFFFFF;
  background:var(--ds-input);transition:var(--ds-t);
  box-shadow:inset 0 1px 0 rgba(255,255,255,0.04);
}
.field input::placeholder{color:rgba(203,213,225,0.62)}
.field input:focus{
  border-color:var(--ds-accent-1);
  box-shadow:0 0 0 4px rgba(0,229,255,0.22);
  background:#132645;
}
.password-wrap{position:relative;width:100%}
.password-wrap input{padding-right:54px}
.toggle-password{
  position:absolute;right:14px;top:50%;transform:translateY(-50%);
  border:0;background:transparent;cursor:pointer;padding:6px;
  font-size:19px;line-height:1;color:#CBD5E1;transition:color 0.25s;
}
.toggle-password:hover{color:var(--ds-accent-1)}
.toggle-password:focus{outline:2px solid var(--ds-accent-1);outline-offset:2px;border-radius:8px}
.btn{
  width:100%;height:52px;border:1px solid rgba(0,229,255,0.45);padding:0 24px;margin-top:4px;border-radius:14px;
  background:linear-gradient(135deg,#2979FF 0%,#00B8D4 100%);
  color:#FFFFFF;font-size:15.5px;font-weight:800;letter-spacing:1px;
  cursor:pointer;transition:var(--ds-t);
  box-shadow:0 14px 34px rgba(0,229,255,0.24);position:relative;overflow:hidden;
}
.btn::before{
  content:"";position:absolute;inset:0;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,0.42),transparent);
  transform:translateX(-100%);transition:0.9s;
}
.btn:hover::before{transform:translateX(100%)}
.btn:hover{
  filter:brightness(1.08);
  box-shadow:0 24px 48px var(--ds-accent-glow);
  transform:translateY(-2px);
}
.btn:active{transform:translateY(0);box-shadow:0 12px 24px var(--ds-accent-glow)}
.btn-pwa-install{
  width:100%;height:46px;margin-top:10px;padding:0 18px;border-radius:14px;cursor:pointer;
  border:1px solid rgba(0,229,255,0.42);background:rgba(0,229,255,0.12);
  color:#00E5FF;font:inherit;font-size:13.5px;font-weight:800;letter-spacing:0.3px;
  transition:var(--ds-t);display:inline-flex;align-items:center;justify-content:center;gap:8px;
}
.btn-pwa-install:hover{background:rgba(0,229,255,0.22);color:#FFFFFF;transform:translateY(-1px)}
.error{
  background:rgba(244,114,182,0.12);
  border:1px solid rgba(244,114,182,0.38);
  color:#fda4af;padding:12px 16px;border-radius:14px;margin-bottom:20px;
  font-size:13.5px;line-height:1.55;
  box-shadow:0 8px 20px rgba(244,114,182,0.12);
  animation:slideIn 0.4s ease;
}
@keyframes slideIn{
  from{opacity:0;transform:translateY(-8px);}
  to{opacity:1;transform:translateY(0);}
}
.hint{
  margin-top:22px;padding-top:16px;
  border-top:1px solid rgba(255,255,255,0.10);
  text-align:center;color:var(--ds-text-muted);
  font-size:12.5px;letter-spacing:0.2px;
}
.presented-by{
  margin-top:6px;
  font-size:12px;
  color:var(--ds-text-dim);
  letter-spacing:0.3px;
}
.presented-by strong{
  color:#00E5FF;
  font-weight:700;
}
@media screen and (max-width:520px){
  body{padding:16px 12px !important}
  .login-shell{border-radius:26px}
  .brand{padding:24px 20px 18px}
  .brand-badge{padding:0;border-radius:0;margin-bottom:12px}
  .brand-badge img{max-height:92px}
  .brand h1{font-size:28px}
  .panel{padding:22px 20px 24px}
}
@media(prefers-reduced-motion:reduce){
  .brand-badge{animation:none}
  body::after{animation:none}
  body::before{animation:none}
}
</style>
</head>
<body>
<?php
if (file_exists(__DIR__ . '/assets/img/logo_sicibu_icon.png')) {
    $logo_login_src = 'assets/img/logo_sicibu_icon.png';
} elseif (file_exists(__DIR__ . '/assets/img/logo_sicibu.png')) {
    $logo_login_src = 'assets/img/logo_sicibu.png';
} else {
    $logo_login_src = $logo;
}
?>
<div class="login-shell">
<section class="brand">
<div class="brand-badge"><?php if($logo_login_src): ?><img src="<?=h($logo_login_src)?>" alt="Logo <?= h($nama_aplikasi) ?>"><?php else: ?><span>🏫</span><?php endif; ?></div>
<h1><?= h($nama_aplikasi) ?></h1>
<p class="brand-sub"><?= h($tagline_aplikasi) ?></p>
<p class="brand-loc"><?= h(strtoupper($nama_sekolah)) ?></p>
</section>
<section class="panel">
<?php if($error): ?><div class="error"><?=h($error)?></div><?php endif; ?>
<form method="post" autocomplete="on">
<div class="field"><label for="username">Nama Pengguna / NIP / NIPD</label><input type="text" id="username" name="username" placeholder="Masukkan Username / NIP / NIPD" required autofocus autocomplete="username" value="<?=h($_POST['username'] ?? '')?>"></div>
<div class="field"><label for="password">Kata Sandi</label><div class="password-wrap"><input type="password" id="password" name="password" placeholder="Masukkan Kata Sandi" required autocomplete="current-password"><button type="button" class="toggle-password" id="togglePassword" aria-label="Tampilkan password" title="Tampilkan password">👁</button></div></div>
<button class="btn" type="submit">MASUK</button>
<button class="btn-pwa-install" type="button" data-pwa-install hidden style="display:none">📲 Install Aplikasi ke HP / PC</button>
</form>
<div class="hint">
  &copy; <?= date('Y') ?> <?= h($nama_sekolah) ?><?= $lokasi_footer !== '' ? ' | ' . h($lokasi_footer) : '' ?>
  <div class="presented-by">Presented by <strong>@ismet Abynadzherha</strong></div>
</div>
</section>
</div>
<script>document.addEventListener('DOMContentLoaded',function(){const p=document.getElementById('password'),t=document.getElementById('togglePassword');if(!p||!t)return;t.addEventListener('click',function(){const v=p.type==='text';p.type=v?'password':'text';t.textContent=v?'👁':'🙈';t.setAttribute('aria-label',v?'Tampilkan password':'Sembunyikan password');t.setAttribute('title',v?'Tampilkan password':'Sembunyikan password')})});</script>
<script src="/absensi_sd/assets/js/pwa-install.js?v=1" defer></script>
</body>
</html>
