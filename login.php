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
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — SICIBU | SDN Ciburayut 01</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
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
  *{box-sizing:border-box;margin:0;padding:0}
  html,body{
    min-height:100vh;
    font-family:'Plus Jakarta Sans',system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
    background:var(--ds-bg);color:var(--ds-text);overflow-x:hidden;
  }
  body{
    display:flex;align-items:center;justify-content:center;padding:24px;
  }
body::before{
  content:"";
  position:fixed;inset:0;z-index:0;pointer-events:none;
  background:
    radial-gradient(circle at 10% 15%, rgba(34,211,238,0.22) 0%, transparent 40%),
    radial-gradient(circle at 85% 80%, rgba(129,140,248,0.18) 0%, transparent 40%),
    radial-gradient(circle at 50% 5%, rgba(244,114,182,0.16) 0%, transparent 35%),
    radial-gradient(circle at 90% 20%, rgba(255,255,255,0.06) 0%, transparent 30%);
  background-attachment:fixed;
  animation:blobMove 24s ease-in-out infinite alternate;
}
body::after{
  content:"";
  position:fixed;top:30%;left:40%;width:700px;height:700px;
  transform:translate(-50%,-50%);
  background:radial-gradient(circle, rgba(34,211,238,0.30) 0%, transparent 55%);
  z-index:0;pointer-events:none;filter:blur(90px);
  animation:pulseGlow 22s ease-in-out infinite alternate;
}
@keyframes blobMove{
  0%{transform:translate(0,0) scale(1);}
  100%{transform:translate(60px,-40px) scale(1.12);}
}
@keyframes pulseGlow{
  0%{opacity:0.45;transform:translate(-50%,-50%) scale(1);}
  100%{opacity:0.85;transform:translate(-50%,-50%) scale(1.18);}
}
@supports not ((backdrop-filter: blur(20px)) or (-webkit-backdrop-filter: blur(20px))) {
  .login-shell,.brand,.panel{background:rgba(15,20,38,0.82) !important;}
}
.login-shell{
  position:relative;z-index:1;
  width:min(1000px,92vw);
  height:min(720px,90vh);
  display:grid;grid-template-columns:1.3fr 1fr;
  border:1px solid var(--ds-border);
  border-radius:var(--ds-radius);
  overflow:hidden;
  background:var(--ds-surface);
  backdrop-filter:blur(24px) saturate(200%);
  -webkit-backdrop-filter:blur(24px) saturate(200%);
  box-shadow:
    0 40px 100px rgba(2,6,23,0.6),
    0 0 0 1px rgba(255,255,255,0.12) inset,
    0 0 80px var(--ds-accent-glow);
}
.brand{
  padding:60px 52px;display:flex;flex-direction:column;justify-content:center;align-items:flex-start;
  color:var(--ds-text);
  background:linear-gradient(150deg, rgba(255,255,255,0.10), rgba(255,255,255,0.05));
  border-right:1px solid var(--ds-border);
  position:relative;overflow:hidden;
}
.brand::after{
  content:"";
  position:absolute;right:-100px;top:-100px;width:460px;height:460px;
  background:radial-gradient(circle, rgba(34,211,238,0.35), transparent 60%);
  pointer-events:none;z-index:0;
}
.brand > *{position:relative;z-index:1;}
.brand-badge{
  width:100px;height:100px;border-radius:34px;
  background:linear-gradient(135deg,var(--ds-accent-1),var(--ds-accent-2),var(--ds-accent-3));
  display:flex;align-items:center;justify-content:center;overflow:hidden;
  margin-bottom:28px;border:1px solid rgba(255,255,255,0.5);
  box-shadow:0 24px 56px var(--ds-accent-glow);
  animation:floatBadge 7s ease-in-out infinite;
}
@keyframes floatBadge{
  0%,100%{transform:translateY(0) rotate(0deg);}
  50%{transform:translateY(-16px) rotate(3deg);}
}
.brand-badge img{width:100%;height:100%;object-fit:contain}
.brand-badge span{font-size:44px}
.brand h1{
  margin:0 0 16px;
  font-size:40px;line-height:1.08;letter-spacing:-0.7px;
  font-weight:800;color:var(--ds-text);
}
.brand p{
  margin:0;color:var(--ds-text-dim);
  line-height:1.75;font-size:16px;max-width:300px;
}
.panel{
  padding:56px 52px;background:var(--ds-surface);
  backdrop-filter:blur(20px) saturate(170%);
  border-left:1px solid var(--ds-border);
  display:flex;flex-direction:column;justify-content:center;
}
.panel h2{
  margin:0 0 12px;font-size:32px;line-height:1.12;
  color:var(--ds-text);font-weight:800;letter-spacing:-0.6px;
}
.panel .sub{
  margin:0 0 36px;color:var(--ds-text-dim);
  font-size:15.5px;line-height:1.75;
}
.field{margin-bottom:24px}
.field label{
  display:block;margin-bottom:11px;font-size:12px;font-weight:800;
  letter-spacing:0.6px;color:var(--ds-text-muted);text-transform:uppercase;
}
.field input{
  width:100%;height:58px;padding:0 22px;
  border:1px solid var(--ds-border);border-radius:22px;
  outline:none;font-size:16px;color:var(--ds-text);
  background:rgba(255,255,255,0.06);transition:var(--ds-t);
  box-shadow:0 0 0 1px rgba(255,255,255,0.06) inset;
}
.field input:focus{
  border-color:var(--ds-accent-1);
  box-shadow:0 0 0 7px rgba(34,211,238,0.20),0 0 0 1px rgba(255,255,255,0.12) inset;
  background:rgba(255,255,255,0.10);
}
.password-wrap{position:relative;width:100%}
.password-wrap input{padding-right:60px}
.toggle-password{
  position:absolute;right:18px;top:50%;transform:translateY(-50%);
  border:0;background:transparent;cursor:pointer;padding:6px;
  font-size:20px;line-height:1;color:var(--ds-text-muted);transition:color 0.25s;
}
.toggle-password:hover{color:var(--ds-accent-1)}
.toggle-password:focus{outline:2px solid var(--ds-accent-1);outline-offset:2px;border-radius:8px}
.btn{
  width:100%;height:60px;border:0;padding:0 24px;border-radius:22px;
  background:linear-gradient(135deg,var(--ds-accent-1),var(--ds-accent-2),var(--ds-accent-3));
  color:#fff;font-size:16.5px;font-weight:800;letter-spacing:0.4px;
  cursor:pointer;transition:var(--ds-t);
  box-shadow:0 24px 48px var(--ds-accent-glow);position:relative;overflow:hidden;
}
.btn::before{
  content:"";position:absolute;inset:0;
  background:linear-gradient(90deg,transparent,rgba(255,255,255,0.45),transparent);
  transform:translateX(-100%);transition:0.9s;
}
.btn:hover::before{transform:translateX(100%)}
.btn:hover{
  filter:brightness(1.1);
  box-shadow:0 32px 64px var(--ds-accent-glow);
  transform:translateY(-2px);
}
.btn:active{transform:translateY(0);box-shadow:0 14px 28px var(--ds-accent-glow)}
.error{
  background:rgba(244,114,182,0.10);
  border:1px solid rgba(244,114,182,0.35);
  color:#fda4af;padding:14px 18px;border-radius:18px;margin-bottom:30px;
  font-size:13.5px;line-height:1.6;
  box-shadow:0 8px 20px rgba(244,114,182,0.12);
  animation:slideIn 0.5s ease;
}
@keyframes slideIn{
  from{opacity:0;transform:translateY(-10px);}
  to{opacity:1;transform:translateY(0);}
}
.hint{
  margin-top:36px;text-align:center;color:var(--ds-text-muted);
  font-size:13.5px;letter-spacing:0.5px;
}
@media screen and (max-width:768px){
  body{padding:16px}
  .login-shell{
    width:min(540px,100%);height:auto;min-height:auto;
    display:flex;flex-direction:column;border-radius:30px;
  }
  .brand{
    padding:40px 32px 34px;align-items:center;text-align:center;
    border-right:0;border-bottom:1px solid var(--ds-border);
    border-radius:36px 36px 0 0;
  }
  .brand::after{display:none}
  .brand p{max-width:none}
  .panel{
    padding:40px 32px;border-left:0;
    border-radius:0 0 36px 36px;
  }
}
@media(max-width:390px){
  body{padding:14px}
  .login-shell{width:100%;border-radius:30px}
  .brand{padding:34px 24px 28px;border-radius:30px 30px 0 0}
  .panel{padding:34px 24px;border-radius:0 0 30px 30px}
  .brand h1{font-size:30px}
  .panel h2{font-size:26px}
}
@media(prefers-reduced-motion:reduce){
  .brand-badge{animation:none}
  body::after{animation:none}
  body::before{animation:none}
}
</style>
</head>
<body>
<div class="login-shell">
<section class="brand">
<div class="brand-badge"><?php if($logo): ?><img src="<?=h($logo)?>" alt="Logo Sekolah"><?php else: ?><span>🏫</span><?php endif; ?></div>
<h1>SICIBU</h1><p>SDN Ciburayut 01 • Sistem Informasi &amp; Administrasi Sekolah</p>
</section>
<section class="panel">
<h2>Masuk ke Aplikasi</h2><p class="sub">Silakan login dengan akun yang telah terdaftar.</p>
<?php if($error): ?><div class="error"><?=h($error)?></div><?php endif; ?>
<form method="post" autocomplete="on">
<div class="field"><label>Email / Username</label><input type="text" name="username" required autofocus autocomplete="username" value="<?=h($_POST['username'] ?? '')?>"></div>
<div class="field"><label>Password</label><div class="password-wrap"><input type="password" id="password" name="password" required autocomplete="current-password"><button type="button" class="toggle-password" id="togglePassword" aria-label="Tampilkan password" title="Tampilkan password">👁</button></div></div>
<button class="btn" type="submit">Masuk</button>
</form>
<div class="hint">SICIBU • SDN Ciburayut 01</div>
</section>
</div>
<script>document.addEventListener('DOMContentLoaded',function(){const p=document.getElementById('password'),t=document.getElementById('togglePassword');if(!p||!t)return;t.addEventListener('click',function(){const v=p.type==='text';p.type=v?'password':'text';t.textContent=v?'👁':'🙈';t.setAttribute('aria-label',v?'Tampilkan password':'Sembunyikan password');t.setAttribute('title',v?'Tampilkan password':'Sembunyikan password')})});</script></body>
</html>
