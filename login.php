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
  --glass-bg:#0a0f1c;
  --glass-panel:rgba(255,255,255,0.55);
  --glass-border:rgba(255,255,255,0.35);
  --glass-text:#0b1120;
  --glass-muted:#475569;
  --glass-accent:#22d3ee;
  --glass-accent2:#818cf8;
  --glass-glow:rgba(34,211,238,0.5);
  --glass-radius:34px;
  --glass-t:all 0.5s cubic-bezier(0.4,0,0.2,1);
}
@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
*{box-sizing:border-box;margin:0;padding:0}
html,body{
  height:100%;min-height:100vh;
  font-family:'Plus Jakarta Sans',system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
  background:var(--glass-bg);color:var(--glass-text);overflow-x:hidden;
}
body::before{
  content:"";
  position:fixed;inset:0;z-index:0;pointer-events:none;
  background:
    radial-gradient(circle at 15% 20%, rgba(34,211,238,0.25) 0%, transparent 40%),
    radial-gradient(circle at 85% 80%, rgba(129,140,248,0.22) 0%, transparent 40%),
    radial-gradient(circle at 50% 0%, rgba(255,255,255,0.08) 0%, transparent 30%);
  background-attachment:fixed;
}
body::after{
  content:"";
  position:fixed;top:40%;left:50%;width:800px;height:800px;
  transform:translate(-50%,-50%);
  background:radial-gradient(circle, rgba(34,211,238,0.35) 0%, transparent 55%);
  z-index:0;pointer-events:none;filter:blur(80px);
  animation:pulseGlow 8s ease-in-out infinite alternate;
}
@keyframes pulseGlow{
  0%{opacity:0.5;transform:translate(-50%,-50%) scale(1);}
  100%{opacity:0.9;transform:translate(-50%,-50%) scale(1.2);}
}
.login-shell{
  position:relative;z-index:1;
  width:min(1000px,92vw);
  height:min(700px,88vh);
  display:grid;grid-template-columns:1.25fr 1fr;
  border:1px solid var(--glass-border);
  border-radius:var(--glass-radius);
  overflow:hidden;
  background:var(--glass-panel);
  backdrop-filter:blur(44px) saturate(200%);
  -webkit-backdrop-filter:blur(44px) saturate(200%);
  box-shadow:
    0 40px 100px rgba(2,6,23,0.6),
    0 0 0 1px rgba(255,255,255,0.5) inset,
    0 0 70px var(--glass-glow);
}
.brand{
  padding:56px 48px;display:flex;flex-direction:column;justify-content:center;align-items:flex-start;
  color:var(--glass-text);
  background:linear-gradient(150deg, rgba(255,255,255,0.95), rgba(248,250,252,0.9));
  border-right:1px solid var(--glass-border);
  position:relative;overflow:hidden;
}
.brand::after{
  content:"";
  position:absolute;right:-80px;top:-80px;width:400px;height:400px;
  background:radial-gradient(circle, rgba(34,211,238,0.3), transparent 60%);
  pointer-events:none;z-index:0;
}
.brand > *{position:relative;z-index:1;}
.brand-badge{
  width:96px;height:96px;border-radius:30px;
  background:linear-gradient(135deg,var(--glass-accent),var(--glass-accent2));
  display:flex;align-items:center;justify-content:center;overflow:hidden;
  margin-bottom:26px;border:1px solid rgba(255,255,255,0.8);
  box-shadow:0 20px 50px var(--glass-glow);
  animation:floatBadge 6s ease-in-out infinite;
}
@keyframes floatBadge{
  0%,100%{transform:translateY(0) rotate(0deg);}
  50%{transform:translateY(-14px) rotate(2deg);}
}
.brand-badge img{width:100%;height:100%;object-fit:contain}
.brand-badge span{font-size:40px}
.brand h1{
  margin:0 0 14px;
  font-size:36px;line-height:1.1;letter-spacing:-0.6px;
  font-weight:800;color:var(--glass-text);
}
.brand p{
  margin:0;color:var(--glass-muted);
  line-height:1.7;font-size:15.5px;max-width:270px;
}
.panel{
  padding:56px 52px;background:rgba(255,255,255,0.5);
  backdrop-filter:blur(30px);
  border-left:1px solid var(--glass-border);
  display:flex;flex-direction:column;justify-content:center;
}
.panel h2{
  margin:0 0 10px;font-size:30px;line-height:1.15;
  color:var(--glass-text);font-weight:800;letter-spacing:-0.5px;
}
.panel .sub{
  margin:0 0 34px;color:var(--glass-muted);
  font-size:15px;line-height:1.7;
}
.field{margin-bottom:22px}
.field label{
  display:block;margin-bottom:10px;font-size:12px;font-weight:800;
  letter-spacing:0.5px;color:var(--glass-muted);text-transform:uppercase;
}
.field input{
  width:100%;height:56px;padding:0 20px;
  border:1px solid rgba(255,255,255,0.6);border-radius:20px;
  outline:none;font-size:15.5px;color:var(--glass-text);
  background:rgba(255,255,255,0.75);transition:var(--glass-t);
  box-shadow:0 8px 24px rgba(0,0,0,0.06) inset;
}
.field input:focus{
  border-color:var(--glass-accent);
  box-shadow:0 0 0 6px rgba(34,211,238,0.18),0 8px 24px rgba(0,0,0,0.06) inset;
  background:#fff;
}
.password-wrap{position:relative;width:100%}
.password-wrap input{padding-right:56px}
.toggle-password{
  position:absolute;right:16px;top:50%;transform:translateY(-50%);
  border:0;background:transparent;cursor:pointer;padding:6px;
  font-size:19px;line-height:1;color:var(--glass-muted);transition:color .25s;
}
.toggle-password:hover{color:var(--glass-accent)}
.toggle-password:focus{outline:2px solid var(--glass-accent);outline-offset:2px;border-radius:7px}
.btn{
  width:100%;height:58px;border:0;padding:0 22px;border-radius:20px;
  background:linear-gradient(135deg,var(--glass-accent),var(--glass-accent2));
  color:#fff;font-size:16px;font-weight:800;letter-spacing:0.3px;
  cursor:pointer;transition:var(--glass-t);
  box-shadow:0 22px 44px var(--glass-glow);position:relative;overflow:hidden;
}
.btn::before{
  content:"";position:absolute;inset:0;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,0.4),transparent);
  transform:translateX(-100%);transition:0.8s;
}
.btn:hover::before{transform:translateX(100%)}
.btn:hover{
  filter:brightness(1.08);
  box-shadow:0 30px 60px var(--glass-glow);
}
.btn:active{transform:translateY(2px);box-shadow:0 14px 28px var(--glass-glow)}
.error{
  background:rgba(254,226,226,0.65);
  border:1px solid rgba(248,113,113,0.5);
  color:#991b1b;padding:14px 18px;border-radius:18px;margin-bottom:28px;
  font-size:13.5px;line-height:1.6;
  box-shadow:0 8px 20px rgba(248,113,113,0.15);
  animation:slideIn 0.5s ease;
}
@keyframes slideIn{
  from{opacity:0;transform:translateY(-10px);}
  to{opacity:1;transform:translateY(0);}
}
.hint{
  margin-top:34px;text-align:center;color:var(--glass-muted);
  font-size:13px;letter-spacing:0.4px;
}
@media(max-width:760px){
  body{padding:18px}
  .login-shell{
    width:min(520px,100%);height:auto;min-height:72vh;
    display:flex;flex-direction:column;border-radius:40px;
  }
  .brand{
    padding:36px 30px 30px;align-items:center;text-align:center;
    border-right:0;border-bottom:1px solid var(--glass-border);
    border-radius:40px 40px 0 0;
  }
  .brand::after{display:none}
  .brand p{max-width:none}
  .panel{
    padding:36px 30px;border-left:0;
    border-radius:0 0 40px 40px;
  }
}
@media(max-width:390px){
  body{padding:14px}
  .login-shell{width:100%;border-radius:34px}
  .brand{padding:32px 24px 26px;border-radius:34px 34px 0 0}
  .panel{padding:32px 24px;border-radius:0 0 34px 34px}
  .brand h1{font-size:28px}
  .panel h2{font-size:26px}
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
