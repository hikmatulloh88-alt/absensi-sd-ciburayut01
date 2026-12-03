<?php
session_start();
require_once __DIR__ . '/config/database.php';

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
$res = mysqli_query($koneksi, "SHOW COLUMNS FROM users");
if ($res) while ($c = mysqli_fetch_assoc($res)) $columns[$c['Field']] = $c;

$user_col   = find_col($columns, ['username','user','email']);
$pass_col   = find_col($columns, ['password','pass']);
$status_col = find_col($columns, ['status','aktif','is_active']);
$role_col   = find_col($columns, ['role','level']);
$name_col   = find_col($columns, ['nama','nama_user','name']);
$guru_col   = find_col($columns, ['id_guru']);
$siswa_col  = find_col($columns, ['id_siswa']);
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
        $stmt = mysqli_prepare($koneksi, "SELECT * FROM users WHERE `$user_col` = ? LIMIT 1");
        if (!$stmt) {
            $error = 'Login gagal: '.mysqli_error($koneksi);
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
                        $up = mysqli_prepare($koneksi, "UPDATE users SET `$pass_col` = ? WHERE `$id_col` = ? LIMIT 1");
                        if ($up) {
                            $uid = (int)($user[$id_col] ?? 0);
                            mysqli_stmt_bind_param($up, 'si', $new_hash, $uid);
                            mysqli_stmt_execute($up);
                            mysqli_stmt_close($up);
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
                            session_regenerate_id(true);
                            $_SESSION['login_user'] = true;
                            $_SESSION['user_id'] = (int)($user[$id_col] ?? 0);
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
}

$nama_sekolah = 'SDN CIBURAYUT 01';
$logo = '';
$rp = mysqli_query($koneksi, "SELECT * FROM sekolah LIMIT 1");
if ($rp && ($s = mysqli_fetch_assoc($rp))) {
    $nama_sekolah = $s['nama_sekolah'] ?? $nama_sekolah;
    foreach (['logo','logo_sekolah','path_logo'] as $lc) {
        if (isset($s[$lc]) && trim((string)$s[$lc]) !== '') { $logo = trim($s[$lc]); break; }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login — <?=h($nama_sekolah)?></title>
<style>
/* GLOSSY CSS VARS */
:root{
  --gloss-bg:#0b1120;
  --gloss-panel:rgba(255,255,255,0.78);
  --gloss-border:rgba(255,255,255,0.45);
  --gloss-text:#0f1c2e;
  --gloss-muted:#475569;
  --gloss-accent:#22d3ee;
  --gloss-accent2:#818cf8;
  --gloss-glow:rgba(34,211,238,0.45);
  --gloss-radius:28px;
  --gloss-t:all .45s cubic-bezier(.4,0,.2,1);
}
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
*{box-sizing:border-box;margin:0;padding:0}
html,body{
  height:100%;min-height:100vh;
  font-family:'Inter',system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
  background:var(--gloss-bg);color:var(--gloss-text);overflow-x:hidden;
}
body::before{
  content:"";position:fixed;inset:0;z-index:0;pointer-events:none;
  background:
    radial-gradient(circle at 20% 25%, rgba(34,211,238,0.18) 0%, transparent 45%),
    radial-gradient(circle at 80% 75%, rgba(129,140,248,0.16) 0%, transparent 45%),
    radial-gradient(circle at 50% 0%, rgba(255,255,255,0.06) 0%, transparent 35%);
  background-attachment:fixed;
}
body::after{
  content:"";position:fixed;top:50%;left:50%;width:700px;height:700px;
  transform:translate(-50%,-50%);
  background:radial-gradient(circle, rgba(34,211,238,0.25) 0%, transparent 55%);
  z-index:0;pointer-events:none;filter:blur(60px);
  animation:pulseGlow 6s ease-in-out infinite alternate;
}
@keyframes pulseGlow{
  0%{opacity:.6;transform:translate(-50%,-50%) scale(1);}
  100%{opacity:1;transform:translate(-50%,-50%) scale(1.15);}
}
.login-shell{
  position:relative;z-index:1;width:min(960px,94vw);
  height:min(640px,92vh);display:grid;grid-template-columns:1.15fr 1fr;
  border:1px solid var(--gloss-border);border-radius:var(--gloss-radius);overflow:hidden;
  background:var(--gloss-panel);
  backdrop-filter:blur(28px) saturate(160%);
  -webkit-backdrop-filter:blur(28px) saturate(160%);
  box-shadow:
    0 32px 90px rgba(2,6,23,0.55),
    0 0 0 1px rgba(255,255,255,0.55) inset,
    0 0 60px var(--gloss-glow);
}
.brand{
  padding:48px 44px;display:flex;flex-direction:column;justify-content:center;align-items:flex-start;
  color:var(--gloss-text);
  background:linear-gradient(145deg, rgba(255,255,255,0.92), rgba(241,245,249,0.88));
  border-right:1px solid var(--gloss-border);position:relative;overflow:hidden;
}
.brand::after{
  content:"";position:absolute;right:-60px;top:-60px;width:320px;height:320px;
  background:radial-gradient(circle, rgba(34,211,238,0.25), transparent 60%);
  pointer-events:none;z-index:0;
}
.brand > *{position:relative;z-index:1;}
.brand-badge{
  width:84px;height:84px;border-radius:26px;
  background:linear-gradient(135deg,var(--gloss-accent),var(--gloss-accent2));
  display:flex;align-items:center;justify-content:center;overflow:hidden;
  margin-bottom:22px;border:1px solid rgba(255,255,255,0.7);
  box-shadow:0 16px 40px var(--gloss-glow);animation:floatBadge 5s ease-in-out infinite;
}
@keyframes floatBadge{
  0%,100%{transform:translateY(0);}50%{transform:translateY(-10px);}
}
.brand-badge img{width:100%;height:100%;object-fit:contain}
.brand-badge span{font-size:34px}
.brand h1{margin:0 0 10px;font-size:32px;line-height:1.12;letter-spacing:-0.5px;font-weight:800;color:var(--gloss-text)}
.brand p{margin:0;color:var(--gloss-muted);line-height:1.65;font-size:14.5px;max-width:260px}
.panel{
  padding:52px 48px;background:rgba(255,255,255,0.62);
  backdrop-filter:blur(20px);border-left:1px solid var(--gloss-border);
  display:flex;flex-direction:column;justify-content:center;
}
.panel h2{margin:0 0 8px;font-size:28px;line-height:1.2;color:var(--gloss-text);font-weight:800;letter-spacing:-0.4px}
.panel .sub{margin:0 0 30px;color:var(--gloss-muted);font-size:14px;line-height:1.6}
.field{margin-bottom:18px}
.field label{
  display:block;margin-bottom:8px;font-size:12px;font-weight:700;
  letter-spacing:0.4px;color:var(--gloss-muted);text-transform:uppercase;
}
.field input{
  width:100%;height:52px;padding:0 18px;
  border:1px solid rgba(203,213,225,0.7);border-radius:16px;
  outline:none;font-size:15px;color:var(--gloss-text);
  background:rgba(255,255,255,0.85);transition:var(--gloss-t);
  box-shadow:0 4px 16px rgba(0,0,0,0.04) inset;
}
.field input:focus{
  border-color:var(--gloss-accent);
  box-shadow:0 0 0 5px rgba(34,211,238,0.12),0 4px 16px rgba(0,0,0,0.04) inset;
  background:#fff;
}
.password-wrap{position:relative;width:100%}
.password-wrap input{padding-right:52px}
.toggle-password{
  position:absolute;right:14px;top:50%;transform:translateY(-50%);
  border:0;background:transparent;cursor:pointer;padding:6px;
  font-size:18px;line-height:1;color:var(--gloss-muted);transition:color .2s;
}
.toggle-password:hover{color:var(--gloss-accent)}
.toggle-password:focus{outline:2px solid var(--gloss-accent);outline-offset:2px;border-radius:6px}
.btn{
  width:100%;height:54px;border:0;padding:0 20px;border-radius:16px;
  background:linear-gradient(135deg,var(--gloss-accent),var(--gloss-accent2));
  color:#fff;font-size:15px;font-weight:800;letter-spacing:0.2px;
  cursor:pointer;transition:var(--gloss-t);
  box-shadow:0 18px 36px var(--gloss-glow);position:relative;overflow:hidden;
}
.btn::before{
  content:"";position:absolute;inset:0;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,0.35),transparent);
  transform:translateX(-100%);transition:.7s;
}
.btn:hover::before{transform:translateX(100%)}
.btn:hover{filter:brightness(1.05);box-shadow:0 24px 48px var(--gloss-glow)}
.btn:active{transform:translateY(1px);box-shadow:0 12px 24px var(--gloss-glow)}
.error{
  background:rgba(254,226,226,0.7);border:1px solid rgba(248,113,113,0.45);
  color:#991b1b;padding:12px 16px;border-radius:14px;margin-bottom:24px;
  font-size:13px;line-height:1.5;box-shadow:0 6px 16px rgba(248,113,113,0.12);
  animation:slideIn .4s ease;
}
@keyframes slideIn{
  from{opacity:0;transform:translateY(-8px);}
  to{opacity:1;transform:translateY(0);}
}
.hint{margin-top:30px;text-align:center;color:var(--gloss-muted);font-size:12.5px;letter-spacing:0.3px}
@media(max-width:760px){
  body{padding:16px}
  .login-shell{
    width:min(480px,100%);height:auto;min-height:62vh;
    display:flex;flex-direction:column;border-radius:32px;
  }
  .brand{
    padding:32px 28px 28px;align-items:center;text-align:center;
    border-right:0;border-bottom:1px solid var(--gloss-border);
    border-radius:32px 32px 0 0;
  }
  .brand::after{display:none}
  .brand p{max-width:none}
  .panel{
    padding:32px 28px;border-left:0;
    border-radius:0 0 32px 32px;
  }
}
@media(max-width:390px){
  body{padding:12px}
  .login-shell{width:100%;border-radius:28px}
  .brand{padding:28px 22px 24px;border-radius:28px 28px 0 0}
  .panel{padding:28px 22px;border-radius:0 0 28px 28px}
  .brand h1{font-size:26px}
  .panel h2{font-size:24px}
}
@media(prefers-reduced-motion:reduce){
  .brand-badge{animation:none}
  body::after{animation:none}
}
</style>
</head>
<body>
<div class="login-shell">
<section class="brand">
<div class="brand-badge"><?php if($logo): ?><img src="<?=h($logo)?>" alt="Logo Sekolah"><?php else: ?><span>🏫</span><?php endif; ?></div>
<h1><?=h($nama_sekolah)?></h1><p>Sistem Administrasi & Absensi Sekolah</p>
</section>
<section class="panel">
<h2>Masuk ke Aplikasi</h2><p class="sub">Silakan login dengan akun yang telah terdaftar.</p>
<?php if($error): ?><div class="error"><?=h($error)?></div><?php endif; ?>
<form method="post" autocomplete="on">
<div class="field"><label>Email / Username</label><input type="text" name="username" required autofocus autocomplete="username" value="<?=h($_POST['username'] ?? '')?>"></div>
<div class="field"><label>Password</label><div class="password-wrap"><input type="password" id="password" name="password" required autocomplete="current-password"><button type="button" class="toggle-password" id="togglePassword" aria-label="Tampilkan password" title="Tampilkan password">👁</button></div></div>
<button class="btn" type="submit">Masuk</button>
</form>
<div class="hint"><?=h($nama_sekolah)?> • Sistem Administrasi Sekolah</div>
</section>
</div>
<script>document.addEventListener('DOMContentLoaded',function(){const p=document.getElementById('password'),t=document.getElementById('togglePassword');if(!p||!t)return;t.addEventListener('click',function(){const v=p.type==='text';p.type=v?'password':'text';t.textContent=v?'👁':'🙈';t.setAttribute('aria-label',v?'Tampilkan password':'Sembunyikan password');t.setAttribute('title',v?'Tampilkan password':'Sembunyikan password')})});</script></body>
</html>
