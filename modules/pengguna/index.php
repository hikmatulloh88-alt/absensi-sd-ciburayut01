<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin');
require_once __DIR__ . '/../../config/database.php';
if (is_file(__DIR__ . '/../../includes/ui_helper.php')) {
    require_once __DIR__ . '/../../includes/ui_helper.php';
}
require_once __DIR__ . '/_helper.php';

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU'];
$menu_aktif = 'pengguna';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Pengguna Aplikasi';

function h($v)
{
    return pengguna_h($v);
}

$pesan = '';
$error = '';
$edit = null;
$active_tab = in_array(($_REQUEST['tab'] ?? ''), ['guru', 'siswa', 'staff'], true)
    ? (string)$_REQUEST['tab']
    : 'guru';
$filter_kelas = max(0, (int)($_GET['id_kelas'] ?? 0));

pengguna_ensure_users_schema($koneksi);
$sch_u_cond = pengguna_school_where('', $school_id);

/* Tambah / Edit / Hapus Akun */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'simpan') {
        $id = (int)($_POST['id_user'] ?? 0);
        $username = trim((string)($_POST['username'] ?? ''));
        $nama = trim((string)($_POST['nama'] ?? ''));
        $role = trim((string)($_POST['role'] ?? 'Guru'));
        $status = trim((string)($_POST['status'] ?? 'Aktif'));
        $password = (string)($_POST['password'] ?? '');
        $id_guru = (int)($_POST['id_guru'] ?? 0);
        $id_siswa = (int)($_POST['id_siswa'] ?? 0);

        if ($role === 'Siswa') $active_tab = 'siswa';
        elseif ($role === 'Guru') $active_tab = 'guru';
        else $active_tab = 'staff';

        if ($username === '' || $nama === '') {
            $error = 'Username dan nama pengguna wajib diisi.';
        } elseif (!in_array($role, ['Admin', 'Operator', 'Guru', 'Siswa'], true)) {
            $error = 'Role tidak valid.';
        } elseif (!in_array($status, ['Aktif', 'Tidak Aktif'], true)) {
            $error = 'Status tidak valid.';
        } elseif ($id === 0 && strlen($password) < 6) {
            $error = 'Password akun baru minimal 6 karakter.';
        } else {
            try {
                $cek = mysqli_prepare($koneksi, "SELECT id_user FROM users WHERE username = ? AND id_user <> ? LIMIT 1");
                if ($cek) {
                    mysqli_stmt_bind_param($cek, 'si', $username, $id);
                    mysqli_stmt_execute($cek);
                    $rr = mysqli_stmt_get_result($cek);
                    if ($rr && mysqli_num_rows($rr) > 0) {
                        $error = 'Username sudah digunakan.';
                    }
                    mysqli_stmt_close($cek);
                }

                if ($role === 'Guru') $id_siswa = 0;
                elseif ($role === 'Siswa') $id_guru = 0;
                else {
                    $id_guru = 0;
                    $id_siswa = 0;
                }

                if (!$error && $id > 0) {
                    $sets = "username=?, nama=?, role=?, status=?, id_guru=?, id_siswa=?";
                    $types = 'ssssii';
                    $vals = [$username, $nama, $role, $status, $id_guru, $id_siswa];
                    if ($password !== '') {
                        if (strlen($password) < 6) {
                            $error = 'Password minimal 6 karakter.';
                        } else {
                            $sets .= ", password=?";
                            $types .= 's';
                            $vals[] = password_hash($password, PASSWORD_DEFAULT);
                        }
                    }
                    if (!$error) {
                        $sql = "UPDATE users SET $sets WHERE id_user=? AND $sch_u_cond LIMIT 1";
                        $types .= 'i';
                        $vals[] = $id;
                        $st = mysqli_prepare($koneksi, $sql);
                        if ($st) {
                            mysqli_stmt_bind_param($st, $types, ...$vals);
                            if (mysqli_stmt_execute($st)) {
                                $pesan = 'Pengguna berhasil diperbarui.';
                            } else {
                                $error = 'Gagal memperbarui pengguna.';
                            }
                            mysqli_stmt_close($st);
                        }
                    }
                } elseif (!$error) {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $st = mysqli_prepare(
                        $koneksi,
                        "INSERT INTO users (school_id, username, password, nama, role, status, id_guru, id_siswa) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'isssssii', $school_id, $username, $hash, $nama, $role, $status, $id_guru, $id_siswa);
                        if (mysqli_stmt_execute($st)) {
                            $pesan = 'Pengguna berhasil ditambahkan.';
                        } else {
                            $error = 'Gagal menambah pengguna.';
                        }
                        mysqli_stmt_close($st);
                    }
                }
            } catch (Throwable $e) {
                error_log('[pengguna/index simpan] ' . $e->getMessage());
                $error = 'Terjadi kesalahan saat menyimpan data pengguna.';
            }
        }
    }

    if ($aksi === 'hapus') {
        $id = (int)($_POST['id_user'] ?? 0);
        if ($id === (int)($_SESSION['user_id'] ?? 0)) {
            $error = 'Akun yang sedang dipakai tidak boleh dihapus.';
        } else {
            try {
                $st = mysqli_prepare($koneksi, "DELETE FROM users WHERE id_user=? AND $sch_u_cond LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $id);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = 'Pengguna berhasil dihapus.';
                    } else {
                        $error = 'Gagal menghapus pengguna.';
                    }
                    mysqli_stmt_close($st);
                }
            } catch (Throwable $e) {
                error_log('[pengguna/index hapus] ' . $e->getMessage());
                $error = 'Gagal menghapus pengguna dari database.';
            }
        }
    }
}

if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    try {
        $st = mysqli_prepare($koneksi, "SELECT * FROM users WHERE id_user=? AND $sch_u_cond LIMIT 1");
        if ($st) {
            mysqli_stmt_bind_param($st, 'i', $id);
            mysqli_stmt_execute($st);
            $res = mysqli_stmt_get_result($st);
            $edit = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($st);
        }
        if ($edit) {
            if (($edit['role'] ?? '') === 'Siswa') $active_tab = 'siswa';
            elseif (($edit['role'] ?? '') === 'Guru') $active_tab = 'guru';
            else $active_tab = 'staff';
        }
    } catch (Throwable $e) {
        error_log('[pengguna/index edit] ' . $e->getMessage());
    }
}

$bundle = pengguna_load_accounts($koneksi, $school_id);

/* Streaming download CSV langsung dari PHP bila diminta */
if (($_GET['download'] ?? '') === 'csv') {
    $dlType = (string)($_GET['type'] ?? 'guru');
    $dlKelas = max(0, (int)($_GET['id_kelas'] ?? 0));
    pengguna_stream_csv($bundle, $dlType, $dlKelas);
}

$guru = [];
try {
    $q = @mysqli_query($koneksi, "SELECT id_guru, nip, nama FROM guru WHERE status='Aktif' AND $sch_u_cond ORDER BY nama");
    if ($q) while ($r = mysqli_fetch_assoc($q)) $guru[] = $r;
} catch (Throwable $e) {}

$siswa = [];
try {
    $sch_s_cond = pengguna_school_where('s', $school_id);
    $q = @mysqli_query(
        $koneksi,
        "SELECT s.id_siswa, s.nis, s.nama_siswa, k.nama_kelas
         FROM siswa s
         LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
         WHERE s.status_siswa='Aktif' AND $sch_s_cond
         ORDER BY k.tingkat ASC, k.nama_kelas ASC, s.nama_siswa ASC"
    );
    if ($q) while ($r = mysqli_fetch_assoc($q)) $siswa[] = $r;
} catch (Throwable $e) {}

$guru_users  = $bundle['guru'];
$siswa_users = $bundle['siswa'];
$staff_users = $bundle['staff'];
$kelas_list  = $bundle['kelas'];

$total       = count($bundle['all']);
$guru_count  = count($guru_users);
$siswa_count = count($siswa_users);
$staff_count = count($staff_users);

$form_default_role = $edit['role'] ?? ($active_tab === 'siswa' ? 'Siswa' : ($active_tab === 'staff' ? 'Operator' : 'Guru'));

$export_guru_json  = json_encode(pengguna_build_export_dataset($bundle, 'guru', 0));
$export_siswa_json = json_encode(pengguna_build_export_dataset($bundle, 'siswa', 0));
$export_staff_json = json_encode(pengguna_build_export_dataset($bundle, 'staff', 0));

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>
<style>
.pengguna-wrap { max-width: 1420px; margin: 0 auto; }
.pengguna-wrap .head { display: flex; justify-content: space-between; gap: 15px; align-items: flex-start; flex-wrap: wrap; margin-bottom: 16px; }
.pengguna-wrap .head h1 { margin: 0; color: var(--play-text, #17233c); font-size: 26px; font-weight: 800; }
.pengguna-wrap .sub { color: var(--play-muted, #475569); margin: 5px 0 0; font-size: 13.5px; }
.pengguna-wrap .quick { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; }
.pengguna-wrap .stats { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
.pengguna-wrap .stat { padding: 7px 13px; border-radius: 999px; background: var(--play-accent-soft, #eef4ff); color: var(--play-accent, #245c9b); font-size: 12.5px; font-weight: 700; border: 1px solid var(--play-border, rgba(37,99,235,0.2)); cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
.pengguna-wrap .grid { display: grid; grid-template-columns: 340px minmax(0, 1fr); gap: 18px; align-items: start; }
.pengguna-wrap .card { min-width: 0; background: var(--play-glass, #fff); border: 1px solid var(--play-border, rgba(148,163,184,0.25)); border-radius: 18px; padding: 20px; box-shadow: var(--play-shadow, 0 8px 25px rgba(15,35,70,.07)); }
.pengguna-wrap .card h2 { margin: 0 0 14px; color: var(--play-text, #17233c); font-size: 18px; font-weight: 800; }
.pengguna-wrap .field { margin-bottom: 12px; }
.pengguna-wrap .field label { display: block; font-size: 12.5px; font-weight: 700; color: var(--play-text, #334155); margin-bottom: 5px; }
.pengguna-wrap .field input, .pengguna-wrap .field select { width: 100%; height: 40px; box-sizing: border-box; border: 1px solid var(--play-row-border, #dbe4ef); border-radius: 10px; padding: 0 11px; background: var(--play-input-bg, #fff); color: var(--play-text, #1e293b); font-size: 13.5px; }
.pengguna-wrap .row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.pengguna-wrap .btn { border: 0; border-radius: 999px; padding: 9px 15px; font-weight: 700; font-size: 13px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 6px; white-space: nowrap; }
.pengguna-wrap .primary { background: var(--play-cta, #1265dc); color: #fff; }
.pengguna-wrap .btn-dl { background: linear-gradient(135deg, #10b981, #059669); color: #fff; }
.pengguna-wrap .btn-csv { background: linear-gradient(135deg, #0ea5e9, #0284c7); color: #fff; }
.pengguna-wrap .muted { background: rgba(148,163,184,0.18); color: var(--play-text, #334155); border: 1px solid var(--play-row-border, #dbe4ef); }
.pengguna-wrap .danger { background: rgba(239,68,68,0.14); color: #dc2626; border: 1px solid rgba(239,68,68,0.3); }
.pengguna-wrap .quick .btn { background: var(--play-accent-soft, #eef4ff); color: var(--play-accent, #1265dc); border: 1px solid var(--play-border, rgba(37,99,235,0.22)); }
.pengguna-wrap .quick .btn.btn-dl { background: linear-gradient(135deg, #10b981, #059669); color: #fff; border-color: transparent; }
.pengguna-wrap .alert { padding: 12px 14px; border-radius: 12px; margin-bottom: 14px; font-weight: 600; font-size: 13.5px; }
.pengguna-wrap .ok { background: #ecfdf5; color: #166534; }
.pengguna-wrap .err { background: #fff1f2; color: #be123c; }
.pengguna-wrap .help { font-size: 12px; color: var(--play-muted, #475569); line-height: 1.5; margin-top: 8px; }

/* Role Tabs + Toolbar + Download Bar */
.role-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px; border-bottom: 1px solid var(--play-row-border, rgba(148,163,184,0.25)); padding-bottom: 12px; }
.role-tab { border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.32)); background: var(--play-input-bg, rgba(255,255,255,0.65)); color: var(--play-text, #1e293b); border-radius: 999px; padding: 8px 15px; font-size: 13px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 7px; transition: all 0.16s ease; }
.role-tab .cnt { font-size: 11.5px; padding: 2px 8px; border-radius: 999px; background: rgba(148,163,184,0.22); }
.role-tab.active { background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); color: #fff !important; border-color: transparent; box-shadow: 0 6px 16px rgba(2,132,199,0.25); }
.role-tab.active .cnt { background: rgba(255,255,255,0.24); color: #fff; }

.list-toolbar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; margin-bottom: 12px; }
.list-filters { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; flex: 1 1 260px; }
.list-filters input, .list-filters select { height: 38px; border: 1px solid var(--play-row-border, #dbe4ef); border-radius: 999px; padding: 0 13px; background: var(--play-input-bg, #fff); color: var(--play-text, #1e293b); font-size: 13px; box-sizing: border-box; }
.list-filters input { flex: 1 1 210px; min-width: 170px; }
.list-exports { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.list-exports .btn { height: 36px; padding: 0 13px; font-size: 12.5px; }

.tab-panel { display: none; }
.tab-panel.active { display: block; }
.table-wrap { width: 100%; overflow-x: auto; border-radius: 12px; border: 1px solid var(--play-row-border, #e1e7ef); }
.table { width: 100%; border-collapse: collapse; font-size: 13px; }
.table th, .table td { border-bottom: 1px solid var(--play-row-border, #e1e7ef); border-right: 1px solid var(--play-row-border, rgba(148,163,184,0.16)); padding: 8px 10px; text-align: left; color: var(--play-text, #1e293b); vertical-align: middle; }
.table th { background: var(--play-th-bg, #f7f9fc); color: var(--play-text, #475569); font-size: 11px; font-weight: 800; text-transform: uppercase; white-space: nowrap; }
.table td.wrap-cell { white-space: normal; min-width: 150px; }
.table td.nowrap-cell { white-space: nowrap; }
.actions { display: flex; gap: 5px; flex-wrap: nowrap; }
.actions .btn { padding: 5px 10px; font-size: 12px; }
.badge-pill { display: inline-block; padding: 3px 9px; border-radius: 999px; font-size: 11px; font-weight: 800; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #1d4ed8); white-space: nowrap; }
.badge-pill.ok-st { background: rgba(16,185,129,0.16); color: #047857; }
.badge-pill.off-st { background: rgba(244,63,94,0.16); color: #be123c; }

.dl-quick-strip { margin-bottom: 16px; padding: 14px 18px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
.dl-quick-btns { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }

html[data-theme="cyber"] .pengguna-wrap .danger, html[data-ui-theme="cyber"] .pengguna-wrap .danger,
html[data-theme="neon"] .pengguna-wrap .danger, html[data-ui-theme="neon"] .pengguna-wrap .danger { background: rgba(239,68,68,0.22); color: #fecaca; border-color: rgba(248,113,113,0.45); }
html[data-theme="cyber"] .badge-pill.ok-st, html[data-ui-theme="cyber"] .badge-pill.ok-st,
html[data-theme="neon"] .badge-pill.ok-st, html[data-ui-theme="neon"] .badge-pill.ok-st { color: #6ee7b7; }
html[data-theme="cyber"] .badge-pill.off-st, html[data-ui-theme="cyber"] .badge-pill.off-st,
html[data-theme="neon"] .badge-pill.off-st, html[data-ui-theme="neon"] .badge-pill.off-st { color: #fda4af; }

.print-only-hdr { display: none; }

@media (max-width: 1120px) {
  .pengguna-wrap .grid { grid-template-columns: 1fr; }
}
@media (max-width: 560px) {
  .pengguna-wrap .row2 { grid-template-columns: 1fr; }
}
@media print {
  @page { size: A4 portrait; margin: 12mm; }
  html, body { background: #fff !important; color: #000 !important; margin: 0 !important; padding: 0 !important; }
  .sidebar, .mobile-menu-toggle, .sidebar-overlay, .playful-orbs, .page-nav-bar, .top-right-tools, .app-toast-wrap, .no-print { display: none !important; }
  .main-content { margin: 0 !important; padding: 0 !important; background: #fff !important; }
  .pengguna-wrap { max-width: none !important; }
  .pengguna-wrap .grid { display: block !important; }
  .pengguna-wrap .form-card-col { display: none !important; }
  .pengguna-wrap .card { box-shadow: none !important; border: 0 !important; padding: 0 !important; background: #fff !important; }
  .print-only-hdr { display: block !important; margin-bottom: 10px; font-size: 14pt; font-weight: 800; color: #000; border-bottom: 2px solid #000; padding-bottom: 6px; }
  .table-wrap { overflow: visible !important; border: 0 !important; }
  .table th, .table td { border: 1px solid #000 !important; padding: 5px 7px !important; font-size: 9pt !important; color: #000 !important; background: #fff !important; }
  .table th { background: #f1f5f9 !important; }
  .badge-pill { background: transparent !important; color: #000 !important; padding: 0 !important; }
}
</style>

<main class="main-content">
<div class="pengguna-wrap">
    <div class="head no-print">
        <div>
            <h1>👥 Pengguna Aplikasi</h1>
            <p class="sub">Akun Guru, Siswa, dan Admin/Operator kini dipisahkan agar rapi serta mudah diunduh per kelompok atau per kelas.</p>
        </div>
        <a class="btn muted" href="ganti_password.php">🔐 Ganti Password Saya</a>
    </div>

    <?php if ($pesan): ?><div class="alert ok no-print">✅ <?= h($pesan) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert err no-print">⚠️ <?= h($error) ?></div><?php endif; ?>

    <div class="quick no-print">
        <a class="btn" href="generate_guru.php">🧑‍🏫 Generate Akun Guru</a>
        <a class="btn" href="generate_siswa.php">🎓 Generate Akun Siswa</a>
        <a class="btn btn-dl" href="download_akun.php">📥 Menu Download Akun</a>
        <a class="btn" href="migrasi_format_akun.php">⚙️ Format Akun</a>
    </div>

    <div class="stats no-print">
        <span class="stat" data-jump-tab="guru">🧑‍🏫 Akun Guru: <?= $guru_count ?></span>
        <span class="stat" data-jump-tab="siswa">🎓 Akun Siswa: <?= $siswa_count ?></span>
        <span class="stat" data-jump-tab="staff">🛡️ Admin &amp; Operator: <?= $staff_count ?></span>
        <span class="stat" style="cursor:default">Total Semua: <?= $total ?></span>
    </div>

    <!-- Strip Download Cepat Guru & Siswa -->
    <div class="card dl-quick-strip no-print" id="downloadAkun">
        <div>
            <strong style="font-size:14px">📥 Download Daftar Akun Cepat (Excel / CSV)</strong>
            <div class="help" style="margin-top:2px">Password tersimpan terenkripsi di server; file unduhan menyertakan Username &amp; Password Default (<code>guru123456</code> / <code>siswa123456</code>).</div>
        </div>
        <div class="dl-quick-btns">
            <button type="button" class="btn btn-dl" id="btnQuickXlsxGuru">📥 Akun Guru (.xlsx)</button>
            <button type="button" class="btn btn-dl" id="btnQuickXlsxSiswa">📥 Semua Siswa (.xlsx)</button>
            <a class="btn muted" href="download_akun.php">📂 Pilih Per Kelas / CSV</a>
        </div>
    </div>

    <div class="grid">
        <div class="card form-card-col no-print">
            <h2><?= $edit ? '✏️ Edit Pengguna' : '➕ Tambah Pengguna' ?></h2>
            <form method="post" id="userCrudForm">
                <input type="hidden" name="aksi" value="simpan">
                <input type="hidden" name="id_user" value="<?= $edit ? (int)$edit['id_user'] : 0 ?>">
                <input type="hidden" name="tab" id="formActiveTab" value="<?= h($active_tab) ?>">

                <div class="field">
                    <label>Username</label>
                    <input name="username" id="inpUsername" required value="<?= h($edit['username'] ?? '') ?>">
                </div>
                <div class="field">
                    <label>Nama Pengguna</label>
                    <input name="nama" id="inpNama" required value="<?= h($edit['nama'] ?? '') ?>">
                </div>
                <div class="row2">
                    <div class="field">
                        <label>Role</label>
                        <select name="role" id="role">
                            <option value="Admin" <?= $form_default_role === 'Admin' ? 'selected' : '' ?>>Admin</option>
                            <option value="Operator" <?= $form_default_role === 'Operator' ? 'selected' : '' ?>>Operator</option>
                            <option value="Guru" <?= $form_default_role === 'Guru' ? 'selected' : '' ?>>Guru</option>
                            <option value="Siswa" <?= $form_default_role === 'Siswa' ? 'selected' : '' ?>>Siswa</option>
                        </select>
                    </div>
                    <div class="field">
                        <label>Status</label>
                        <select name="status">
                            <option value="Aktif" <?= ($edit['status'] ?? 'Aktif') === 'Aktif' ? 'selected' : '' ?>>Aktif</option>
                            <option value="Tidak Aktif" <?= ($edit['status'] ?? 'Aktif') === 'Tidak Aktif' ? 'selected' : '' ?>>Tidak Aktif</option>
                        </select>
                    </div>
                </div>
                <div class="field" id="guruBox">
                    <label>Hubungkan ke Guru/Karyawan</label>
                    <select name="id_guru">
                        <option value="0">-- Tidak dihubungkan --</option>
                        <?php foreach ($guru as $g): ?>
                            <option value="<?= (int)$g['id_guru'] ?>" <?= ((int)($edit['id_guru'] ?? 0) === (int)$g['id_guru']) ? 'selected' : '' ?>>
                                <?= h($g['nama']) ?><?= !empty($g['nip']) ? ' — ' . h($g['nip']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field" id="siswaBox">
                    <label>Hubungkan ke Siswa</label>
                    <select name="id_siswa">
                        <option value="0">-- Tidak dihubungkan --</option>
                        <?php foreach ($siswa as $s): ?>
                            <option value="<?= (int)$s['id_siswa'] ?>" <?= ((int)($edit['id_siswa'] ?? 0) === (int)$s['id_siswa']) ? 'selected' : '' ?>>
                                <?= h($s['nama_siswa']) ?><?= !empty($s['nama_kelas']) ? ' (' . h(pengguna_format_kelas_label($s['nama_kelas'])) . ')' : '' ?><?= !empty($s['nis']) ? ' — NIS ' . h($s['nis']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label>Password <?= $edit ? '(kosongkan jika tidak diubah)' : '' ?></label>
                    <input type="password" name="password" <?= $edit ? '' : 'required' ?> minlength="6">
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <button class="btn primary" type="submit">💾 Simpan Pengguna</button>
                    <?php if ($edit): ?><a class="btn muted" href="index.php?tab=<?= h($active_tab) ?>">Batal</a><?php endif; ?>
                </div>
            </form>
            <div class="help">Akun siswa wajib terhubung ke data siswa agar Portal Siswa bisa membaca kelas dan absensinya.</div>
        </div>

        <div class="card">
            <div class="print-only-hdr" id="printTitleHdr">Daftar Akun Pengguna — <?= h($school_ctx['nama_sekolah'] ?? 'SDN Ciburayut 01') ?></div>

            <div class="role-tabs no-print" id="roleTabsBar">
                <button type="button" class="role-tab <?= $active_tab === 'guru' ? 'active' : '' ?>" data-tab="guru">
                    <span>🧑‍🏫 Akun Guru</span><span class="cnt"><?= $guru_count ?></span>
                </button>
                <button type="button" class="role-tab <?= $active_tab === 'siswa' ? 'active' : '' ?>" data-tab="siswa">
                    <span>🎓 Akun Siswa</span><span class="cnt"><?= $siswa_count ?></span>
                </button>
                <button type="button" class="role-tab <?= $active_tab === 'staff' ? 'active' : '' ?>" data-tab="staff">
                    <span>🛡️ Admin &amp; Operator</span><span class="cnt"><?= $staff_count ?></span>
                </button>
            </div>

            <div class="list-toolbar no-print">
                <div class="list-filters">
                    <input type="search" id="userSearchInput" placeholder="🔍 Cari nama, username, NIP, atau NIS...">
                    <select id="siswaKelasFilter" style="<?= $active_tab === 'siswa' ? '' : 'display:none' ?>">
                        <option value="0">Semua Kelas (<?= $siswa_count ?>)</option>
                        <?php foreach ($kelas_list as $k): ?>
                            <option value="<?= (int)$k['id_kelas'] ?>" <?= $filter_kelas === (int)$k['id_kelas'] ? 'selected' : '' ?>>
                                <?= h($k['label']) ?> (<?= (int)$k['akun_count'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="list-exports">
                    <button type="button" class="btn btn-dl" id="btnExportTabXlsx">📥 Excel (.xlsx)</button>
                    <a class="btn btn-csv" id="btnExportTabCsv" href="?download=csv&amp;type=<?= h($active_tab) ?><?= $active_tab === 'siswa' && $filter_kelas > 0 ? '&amp;id_kelas=' . $filter_kelas : '' ?>">📄 CSV</a>
                    <button type="button" class="btn muted" onclick="window.print()">🖨️ Cetak</button>
                </div>
            </div>

            <!-- TAB GURU -->
            <div class="tab-panel <?= $active_tab === 'guru' ? 'active' : '' ?>" id="panel-guru">
                <div class="table-wrap">
                    <table class="table" data-table-tab="guru">
                        <thead>
                            <tr>
                                <th style="width:42px">#</th>
                                <th>Username</th>
                                <th>Nama Guru</th>
                                <th>NIP / Jabatan</th>
                                <th>Status</th>
                                <th class="no-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($guru_users as $i => $u):
                                $dispNama = $u['nama_guru'] ?: $u['nama'];
                                $nipTxt = ($u['guru_nip'] ?? '') !== '' ? $u['guru_nip'] : '-';
                                $jabTxt = ($u['guru_jabatan'] ?? '') !== '' ? $u['guru_jabatan'] : '-';
                                $searchStr = strtolower(trim($u['username'] . ' ' . $dispNama . ' ' . $u['nama'] . ' ' . $nipTxt . ' ' . $jabTxt));
                            ?>
                            <tr data-search="<?= h($searchStr) ?>" data-row-export="<?= h(json_encode([
                                'username' => (string)$u['username'],
                                'nama' => (string)$dispNama,
                                'nip' => (string)$nipTxt,
                                'jabatan' => (string)$jabTxt,
                                'role' => (string)$u['role'],
                                'status' => (string)$u['status'],
                                'pw' => (string)$u['password_hint'],
                            ])) ?>">
                                <td class="row-no"><?= $i + 1 ?></td>
                                <td class="nowrap-cell"><strong><?= h($u['username']) ?></strong></td>
                                <td class="wrap-cell"><?= h($dispNama) ?></td>
                                <td class="wrap-cell">
                                    <div><?= h($nipTxt) ?></div>
                                    <small style="opacity:0.78"><?= h($jabTxt) ?></small>
                                </td>
                                <td class="nowrap-cell"><span class="badge-pill <?= $u['status'] === 'Aktif' ? 'ok-st' : 'off-st' ?>"><?= h($u['status']) ?></span></td>
                                <td class="nowrap-cell no-print">
                                    <div class="actions">
                                        <a class="btn muted" href="?tab=guru&amp;edit=<?= (int)$u['id_user'] ?>">Edit</a>
                                        <?php if ((int)$u['id_user'] !== (int)$_SESSION['user_id']): ?>
                                            <form method="post" onsubmit="return confirm('Hapus akun guru ini?')">
                                                <input type="hidden" name="aksi" value="hapus">
                                                <input type="hidden" name="tab" value="guru">
                                                <input type="hidden" name="id_user" value="<?= (int)$u['id_user'] ?>">
                                                <button class="btn danger" type="submit">Hapus</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (!$guru_users): ?>
                                <tr class="empty-row"><td colspan="6" style="text-align:center;padding:28px;opacity:0.75">Belum ada akun Guru. Klik "Generate Akun Guru" di atas.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB SISWA -->
            <div class="tab-panel <?= $active_tab === 'siswa' ? 'active' : '' ?>" id="panel-siswa">
                <div class="table-wrap">
                    <table class="table" data-table-tab="siswa">
                        <thead>
                            <tr>
                                <th style="width:42px">#</th>
                                <th>Username</th>
                                <th>Nama Siswa</th>
                                <th>Kelas</th>
                                <th>NIS / NISN</th>
                                <th>Status</th>
                                <th class="no-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($siswa_users as $i => $u):
                                $dispNama = $u['nama_siswa'] ?: $u['nama'];
                                $nisTxt = ($u['siswa_nis'] ?? '') !== '' ? $u['siswa_nis'] : '-';
                                $nisnTxt = ($u['siswa_nisn'] ?? '') !== '' ? $u['siswa_nisn'] : '-';
                                $klsId = (int)($u['siswa_id_kelas'] ?? 0);
                                $klsLbl = $u['kelas_label'] ?? '-';
                                $searchStr = strtolower(trim($u['username'] . ' ' . $dispNama . ' ' . $u['nama'] . ' ' . $klsLbl . ' ' . $nisTxt . ' ' . $nisnTxt));
                            ?>
                            <tr data-kelas="<?= $klsId ?>" data-search="<?= h($searchStr) ?>" data-row-export="<?= h(json_encode([
                                'username' => (string)$u['username'],
                                'nama' => (string)$dispNama,
                                'kelas' => (string)$klsLbl,
                                'nis' => (string)$nisTxt,
                                'nisn' => (string)$nisnTxt,
                                'status' => (string)$u['status'],
                                'pw' => (string)$u['password_hint'],
                            ])) ?>">
                                <td class="row-no"><?= $i + 1 ?></td>
                                <td class="nowrap-cell"><strong><?= h($u['username']) ?></strong></td>
                                <td class="wrap-cell"><?= h($dispNama) ?></td>
                                <td class="nowrap-cell"><span class="badge-pill"><?= h($klsLbl) ?></span></td>
                                <td class="nowrap-cell">
                                    <div>NIS: <?= h($nisTxt) ?></div>
                                    <small style="opacity:0.78">NISN: <?= h($nisnTxt) ?></small>
                                </td>
                                <td class="nowrap-cell"><span class="badge-pill <?= $u['status'] === 'Aktif' ? 'ok-st' : 'off-st' ?>"><?= h($u['status']) ?></span></td>
                                <td class="nowrap-cell no-print">
                                    <div class="actions">
                                        <a class="btn muted" href="?tab=siswa&amp;edit=<?= (int)$u['id_user'] ?>">Edit</a>
                                        <?php if ((int)$u['id_user'] !== (int)$_SESSION['user_id']): ?>
                                            <form method="post" onsubmit="return confirm('Hapus akun siswa ini?')">
                                                <input type="hidden" name="aksi" value="hapus">
                                                <input type="hidden" name="tab" value="siswa">
                                                <input type="hidden" name="id_user" value="<?= (int)$u['id_user'] ?>">
                                                <button class="btn danger" type="submit">Hapus</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (!$siswa_users): ?>
                                <tr class="empty-row"><td colspan="7" style="text-align:center;padding:28px;opacity:0.75">Belum ada akun Siswa. Klik "Generate Akun Siswa" di atas.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- TAB ADMIN & OPERATOR -->
            <div class="tab-panel <?= $active_tab === 'staff' ? 'active' : '' ?>" id="panel-staff">
                <div class="table-wrap">
                    <table class="table" data-table-tab="staff">
                        <thead>
                            <tr>
                                <th style="width:42px">#</th>
                                <th>Username</th>
                                <th>Nama Pengguna</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th class="no-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($staff_users as $i => $u):
                                $searchStr = strtolower(trim($u['username'] . ' ' . $u['nama'] . ' ' . $u['role']));
                            ?>
                            <tr data-search="<?= h($searchStr) ?>" data-row-export="<?= h(json_encode([
                                'username' => (string)$u['username'],
                                'nama' => (string)$u['nama'],
                                'role' => (string)$u['role'],
                                'status' => (string)$u['status'],
                                'pw' => (string)$u['password_hint'],
                            ])) ?>">
                                <td class="row-no"><?= $i + 1 ?></td>
                                <td class="nowrap-cell"><strong><?= h($u['username']) ?></strong></td>
                                <td class="wrap-cell"><?= h($u['nama']) ?></td>
                                <td class="nowrap-cell"><span class="badge-pill"><?= h($u['role']) ?></span></td>
                                <td class="nowrap-cell"><span class="badge-pill <?= $u['status'] === 'Aktif' ? 'ok-st' : 'off-st' ?>"><?= h($u['status']) ?></span></td>
                                <td class="nowrap-cell no-print">
                                    <div class="actions">
                                        <a class="btn muted" href="?tab=staff&amp;edit=<?= (int)$u['id_user'] ?>">Edit</a>
                                        <?php if ((int)$u['id_user'] !== (int)$_SESSION['user_id']): ?>
                                            <form method="post" onsubmit="return confirm('Hapus pengguna ini?')">
                                                <input type="hidden" name="aksi" value="hapus">
                                                <input type="hidden" name="tab" value="staff">
                                                <input type="hidden" name="id_user" value="<?= (int)$u['id_user'] ?>">
                                                <button class="btn danger" type="submit">Hapus</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (!$staff_users): ?>
                                <tr class="empty-row"><td colspan="6" style="text-align:center;padding:28px;opacity:0.75">Belum ada akun Admin/Operator.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
</main>

<script src="/absensi_sd/assets/js/xlsx.full.min.js"></script>
<script>
(function () {
    const roleEl = document.getElementById('role');
    const gb = document.getElementById('guruBox');
    const sb = document.getElementById('siswaBox');
    function syncRoleBox() {
        if (!roleEl) return;
        const r = roleEl.value;
        if (gb) gb.style.display = (r === 'Guru') ? 'block' : 'none';
        if (sb) sb.style.display = (r === 'Siswa') ? 'block' : 'none';
    }
    if (roleEl) {
        syncRoleBox();
        roleEl.addEventListener('change', syncRoleBox);
    }

    const PRESET_GURU  = <?= $export_guru_json ?: 'null' ?>;
    const PRESET_SISWA = <?= $export_siswa_json ?: 'null' ?>;
    const PRESET_STAFF = <?= $export_staff_json ?: 'null' ?>;

    let activeTab = <?= json_encode($active_tab) ?>;
    const searchInp = document.getElementById('userSearchInput');
    const kelasSel  = document.getElementById('siswaKelasFilter');
    const csvLink   = document.getElementById('btnExportTabCsv');
    const printHdr  = document.getElementById('printTitleHdr');
    const formTab   = document.getElementById('formActiveTab');

    function updateCsvAndPrintLinks() {
        const kVal = kelasSel ? parseInt(kelasSel.value || '0', 10) : 0;
        if (csvLink) {
            let href = '?download=csv&type=' + encodeURIComponent(activeTab);
            if (activeTab === 'siswa' && kVal > 0) href += '&id_kelas=' + kVal;
            csvLink.setAttribute('href', href);
        }
        if (printHdr) {
            let title = activeTab === 'guru'
                ? 'Daftar Akun Guru'
                : (activeTab === 'siswa' ? 'Daftar Akun Siswa' : 'Daftar Akun Admin & Operator');
            if (activeTab === 'siswa' && kVal > 0 && kelasSel) {
                const opt = kelasSel.options[kelasSel.selectedIndex];
                if (opt) title += ' — ' + opt.textContent.replace(/\s*\(\d+\)\s*$/, '');
            }
            printHdr.textContent = title + ' — <?= h($school_ctx['nama_sekolah'] ?? 'SDN Ciburayut 01') ?>';
        }
    }

    function applyTableFilters() {
        const q = (searchInp ? searchInp.value : '').trim().toLowerCase();
        const kVal = kelasSel ? (kelasSel.value || '0') : '0';
        const panel = document.getElementById('panel-' + activeTab);
        if (!panel) return;
        let visNo = 0;
        panel.querySelectorAll('tbody tr:not(.empty-row)').forEach(function (tr) {
            const hay = tr.getAttribute('data-search') || '';
            const rowKelas = tr.getAttribute('data-kelas') || '0';
            const okQ = (!q || hay.indexOf(q) !== -1);
            const okK = (activeTab !== 'siswa' || kVal === '0' || rowKelas === kVal);
            const show = okQ && okK;
            tr.style.display = show ? '' : 'none';
            if (show) {
                visNo++;
                const noCell = tr.querySelector('.row-no');
                if (noCell) noCell.textContent = String(visNo);
            }
        });
        updateCsvAndPrintLinks();
    }

    function switchTab(tab) {
        if (['guru', 'siswa', 'staff'].indexOf(tab) === -1) return;
        activeTab = tab;
        document.querySelectorAll('#roleTabsBar .role-tab').forEach(function (b) {
            b.classList.toggle('active', b.getAttribute('data-tab') === tab);
        });
        document.querySelectorAll('.tab-panel').forEach(function (p) {
            p.classList.toggle('active', p.id === 'panel-' + tab);
        });
        if (kelasSel) {
            kelasSel.style.display = (tab === 'siswa') ? '' : 'none';
        }
        if (formTab) formTab.value = tab;
        applyTableFilters();
    }

    document.querySelectorAll('#roleTabsBar .role-tab').forEach(function (btn) {
        btn.addEventListener('click', function () {
            switchTab(btn.getAttribute('data-tab'));
        });
    });
    document.querySelectorAll('.stats .stat[data-jump-tab]').forEach(function (st) {
        st.addEventListener('click', function () {
            switchTab(st.getAttribute('data-jump-tab'));
        });
    });
    if (searchInp) searchInp.addEventListener('input', applyTableFilters);
    if (kelasSel) kelasSel.addEventListener('change', applyTableFilters);

    function downloadXlsxDataset(headers, rows, fileBase, sheetName) {
        if (typeof XLSX === 'undefined') {
            alert('Library Excel belum termuat. Silakan pakai tombol CSV atau muat ulang halaman.');
            return;
        }
        if (!rows.length) {
            if (window.showAppToast) window.showAppToast('Tidak ada data akun pada filter ini untuk diunduh.', 'error');
            return;
        }
        const aoa = [headers].concat(rows.map(function (r) {
            return r.map(function (cell, idx) {
                return idx === 0 ? Number(cell) : String(cell ?? '');
            });
        }));
        const ws = XLSX.utils.aoa_to_sheet(aoa);
        const cols = headers.map(function (hTitle, cIdx) {
            let maxLen = String(hTitle || '').length;
            rows.forEach(function (r) {
                const len = String(r[cIdx] ?? '').length;
                if (len > maxLen) maxLen = len;
            });
            return { wch: Math.min(42, Math.max(8, maxLen + 3)) };
        });
        ws['!cols'] = cols;
        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, sheetName || 'Daftar Akun');
        XLSX.writeFile(wb, fileBase + '.xlsx');
        if (window.showAppToast) window.showAppToast('File Excel ' + fileBase + '.xlsx berhasil diunduh.', 'success');
    }

    document.getElementById('btnQuickXlsxGuru')?.addEventListener('click', function () {
        if (!PRESET_GURU) return;
        downloadXlsxDataset(PRESET_GURU.headers, PRESET_GURU.rows, PRESET_GURU.filename, 'Akun Guru');
    });
    document.getElementById('btnQuickXlsxSiswa')?.addEventListener('click', function () {
        if (!PRESET_SISWA) return;
        downloadXlsxDataset(PRESET_SISWA.headers, PRESET_SISWA.rows, PRESET_SISWA.filename, 'Akun Siswa');
    });

    document.getElementById('btnExportTabXlsx')?.addEventListener('click', function () {
        const panel = document.getElementById('panel-' + activeTab);
        if (!panel) return;
        const visibleRows = [];
        let no = 0;
        panel.querySelectorAll('tbody tr:not(.empty-row)').forEach(function (tr) {
            if (tr.style.display === 'none') return;
            let raw;
            try { raw = JSON.parse(tr.getAttribute('data-row-export') || '{}'); } catch (e) { raw = {}; }
            no++;
            if (activeTab === 'guru') {
                visibleRows.push([no, raw.username || '', raw.nama || '', raw.nip || '-', raw.jabatan || '-', raw.role || 'Guru', raw.status || 'Aktif', raw.pw || '']);
            } else if (activeTab === 'siswa') {
                visibleRows.push([no, raw.username || '', raw.nama || '', raw.kelas || '-', raw.nis || '-', raw.nisn || '-', raw.status || 'Aktif', raw.pw || '']);
            } else {
                visibleRows.push([no, raw.username || '', raw.nama || '', raw.role || '', raw.status || 'Aktif', raw.pw || '']);
            }
        });
        const ds = activeTab === 'guru' ? PRESET_GURU : (activeTab === 'siswa' ? PRESET_SISWA : PRESET_STAFF);
        let fileBase = ds ? ds.filename : ('Akun_' + activeTab);
        if (activeTab === 'siswa' && kelasSel && parseInt(kelasSel.value || '0', 10) > 0) {
            const kTxt = kelasSel.options[kelasSel.selectedIndex].textContent.replace(/\s*\(\d+\)\s*$/, '').trim().replace(/[^A-Za-z0-9_-]+/g, '_');
            fileBase = 'Akun_Siswa_' + kTxt + '_<?= date('Ymd') ?>';
        }
        downloadXlsxDataset(ds ? ds.headers : [], visibleRows, fileBase, activeTab === 'guru' ? 'Akun Guru' : (activeTab === 'siswa' ? 'Akun Siswa' : 'Admin Operator'));
    });

    applyTableFilters();
})();
</script>
</body>
</html>
