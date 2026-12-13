<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . "/../../config/auth.php";
wajib_login();

require_once __DIR__ . "/../../config/database.php";

$user_id = (int)$_SESSION['user_id'];
$pesan = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password_lama = $_POST['password_lama'] ?? '';
    $password_baru = $_POST['password_baru'] ?? '';
    $konfirmasi = $_POST['konfirmasi_password'] ?? '';

    if ($password_lama === '' || $password_baru === '' || $konfirmasi === '') {
        $error = "Semua kolom password wajib diisi.";
    } elseif (strlen($password_baru) < 6) {
        $error = "Password baru minimal 6 karakter.";
    } elseif ($password_baru !== $konfirmasi) {
        $error = "Konfirmasi password tidak sama.";
    } else {
        $stmt = mysqli_prepare($koneksi, "SELECT password FROM users WHERE id_user = ? LIMIT 1");

        if (!$stmt) {
            $error = "Gagal menyiapkan pemeriksaan password.";
        } else {
            mysqli_stmt_bind_param($stmt, "i", $user_id);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $user = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);

            if (!$user) {
                $error = "Data pengguna tidak ditemukan.";
            }
            $password_lama_ok = password_verify($password_lama, $user['password']);
            if (!$password_lama_ok && $user['password'] !== '' && hash_equals((string)$user['password'], (string)$password_lama)) {
                $password_lama_ok = true;
            }
            if (!$password_lama_ok) {
                $error = "Password lama salah.";
            } else {
                $hash_baru = password_hash($password_baru, PASSWORD_DEFAULT);

                $update = mysqli_prepare($koneksi, "UPDATE users SET password = ? WHERE id_user = ?");
                if (!$update) {
                    $error = "Gagal menyiapkan perubahan password.";
                } else {
                    mysqli_stmt_bind_param($update, "si", $hash_baru, $user_id);

                    if (mysqli_stmt_execute($update)) {
                        $pesan = "Password berhasil diubah.";
                    } else {
                        $error = "Password gagal diubah.";
                    }

                    mysqli_stmt_close($update);
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id" data-ui-theme="cyber" data-theme="cyber">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php $_gpSch = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN Ciburayut 01']; ?>
    <title>Ganti Password - <?= htmlspecialchars(($_gpSch['nama_aplikasi'] ?? 'SICIBU') . ' | ' . ($_gpSch['nama_sekolah'] ?? 'SDN Ciburayut 01'), ENT_QUOTES, 'UTF-8'); ?></title>
    <link rel="icon" type="image/png" href="/absensi_sd/assets/img/logo_sicibu_icon.png">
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
    <link rel="stylesheet" href="/absensi_sd/assets/css/main.css">
    <link rel="stylesheet" href="/absensi_sd/assets/css/glass-modern.css">
    <style>
        .password-page{
            min-height:100vh;
            box-sizing:border-box;
        }
        .password-box{
            max-width:650px;
            background:var(--play-glass, #fff);
            border:1px solid var(--play-border, #dbe2ea);
            border-radius:var(--play-radius, 18px);
            padding:28px;
            box-shadow:var(--play-shadow, 0 10px 30px rgba(15,35,70,.08));
            color:var(--play-text, #17233c);
        }
        .password-box h1{
            margin:0 0 8px;
            color:var(--play-text, #17233c);
        }
        .password-box .sub{
            color:var(--play-muted, #64748b);
            margin-bottom:24px;
        }
        .alert{
            padding:12px 14px;
            border-radius:10px;
            margin-bottom:18px;
            font-weight:600;
        }
        .alert.success{background:#dcfce7;color:#166534}
        .alert.error{background:#fee2e2;color:#991b1b}
        .form-group{
            margin-bottom:18px;
        }
        .form-group label{
            display:block;
            margin-bottom:7px;
            font-weight:600;
            color:var(--play-text, #334155);
        }
        .form-group input{
            width:100%;
            box-sizing:border-box;
            padding:12px 14px;
            background:var(--play-input-bg, #fff);
            color:var(--play-text, #1e293b);
            border:1px solid var(--play-row-border, #dbe2ea);
            border-radius:10px;
            outline:none;
            font-size:15px;
        }
        .form-group input:focus{
            border-color:var(--play-accent, #2388f5);
            box-shadow:0 0 0 3px rgba(0,229,255,.22);
        }
        .password-actions{
            display:flex;
            gap:10px;
            flex-wrap:wrap;
            margin-top:10px;
        }
        .btn{
            border:0;
            border-radius:10px;
            padding:12px 18px;
            cursor:pointer;
            text-decoration:none;
            font-weight:700;
            display:inline-block;
        }
        .btn-primary{background:var(--play-cta, #2388f5);color:#fff}
        .btn-secondary{background:var(--play-input-bg, #e2e8f0);color:var(--play-text, #334155);border:1px solid var(--play-border, transparent)}
    </style>
</head>
<body>

<button type="button" class="mobile-menu-toggle" id="mobileMenuToggle" aria-label="Buka menu" aria-controls="appSidebar" aria-expanded="false">☰</button>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<?php
// Sidebar yang sudah digunakan aplikasi.
require_once __DIR__ . "/../../includes/sidebar.php";
?>

<div class="top-right-tools no-print">
    <a href="/absensi_sd/logout.php" class="top-logout-btn" title="Keluar dari akun SICIBU" onclick="return confirm('Keluar dari aplikasi SICIBU?');">
        <span class="top-logout-icon">🚪</span><span class="top-logout-label">Keluar</span>
    </a>
</div>

<main class="main-content password-page">
    <div class="password-box glass-card">
        <h1>🔐 Ganti Password</h1>
        <div class="sub">
            Ganti password akun: <strong><?= htmlspecialchars($_SESSION['username'] ?? 'Pengguna'); ?></strong>
        </div>

        <?php if ($pesan): ?>
            <div class="alert success"><?= htmlspecialchars($pesan); ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert error"><?= htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <div class="form-group">
                <label>Password Lama</label>
                <input type="password" name="password_lama" required>
            </div>

            <div class="form-group">
                <label>Password Baru</label>
                <input type="password" name="password_baru" minlength="6" required>
            </div>

            <div class="form-group">
                <label>Konfirmasi Password Baru</label>
                <input type="password" name="konfirmasi_password" minlength="6" required>
            </div>

            <div class="password-actions">
                <button type="submit" class="btn btn-primary">Simpan Password</button>
                <a href="/absensi_sd/index.php" class="btn btn-secondary">Kembali</a>
            </div>
        </form>
    </div>
</main>

</body>
</html>
