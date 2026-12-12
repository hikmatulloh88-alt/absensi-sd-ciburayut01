<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once __DIR__ . "/_bootstrap.php";
$ui_helper_path = __DIR__ . "/../../includes/ui_helper.php";
if (is_file($ui_helper_path)) {
    require_once $ui_helper_path;
}

$sch_id = function_exists('current_school_id') ? current_school_id() : 1;
$sch_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school')) ? app_current_school($koneksi) : ['nama_sekolah' => 'SDN CIBURAYUT 01'];
$menu_aktif = 'erapor_setting';
$page_title = 'Pengaturan e-Rapor Kurikulum Merdeka - ' . ($sch_ctx['nama_sekolah'] ?? 'SDN Ciburayut 01');

$tahun_list = [];
try {
    $qt = @mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC");
    if ($qt) while ($r = mysqli_fetch_assoc($qt)) $tahun_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/setting ta] ' . $e->getMessage());
}

$id_tahun = (int)($_REQUEST['id_tahun_ajaran'] ?? 0);
if ($id_tahun <= 0) {
    $ta_ctx = ta_aktif($koneksi);
    $id_tahun = (int)($ta_ctx['id_tahun_ajaran'] ?? 0);
}
if ($id_tahun <= 0 && $tahun_list) {
    $id_tahun = (int)$tahun_list[0]['id_tahun_ajaran'];
}

$pesan = '';
$tipe = '';
$is_admin = in_array(strtolower((string)($_SESSION['role'] ?? '')), ['admin', 'operator'], true);

/* 1-KLIK BACKUP DATABASE SEKOLAH (.SQL) */
if ($is_admin && isset($_GET['backup']) && $_GET['backup'] === 'sql') {
    $sch_slug = preg_replace('/[^a-z0-9]+/i', '_', strtolower((string)($sch_ctx['nama_sekolah'] ?? 'sicibu')));
    $fname = 'backup_' . trim($sch_slug, '_') . '_' . date('Ymd_His') . '.sql';
    header('Content-Type: application/sql; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    echo "-- Backup Database Sekolah " . ($sch_ctx['nama_sekolah'] ?? 'SICIBU') . "\n";
    echo "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
    echo "SET FOREIGN_KEY_CHECKS=0;\n\n";

    try {
        $tables = [];
        $qtbl = @mysqli_query($koneksi, "SHOW TABLES");
        if ($qtbl) while ($row = mysqli_fetch_row($qtbl)) $tables[] = $row[0];

        foreach ($tables as $tbl) {
            $qcr = @mysqli_query($koneksi, "SHOW CREATE TABLE `$tbl`");
            if ($qcr && ($rcr = mysqli_fetch_row($qcr))) {
                echo "DROP TABLE IF EXISTS `$tbl`;\n";
                echo $rcr[1] . ";\n\n";
            }
            $qdata = @mysqli_query($koneksi, "SELECT * FROM `$tbl`");
            if ($qdata && mysqli_num_rows($qdata) > 0) {
                while ($drow = mysqli_fetch_assoc($qdata)) {
                    $cols = array_map(fn($c) => "`$c`", array_keys($drow));
                    $vals = array_map(function ($v) use ($koneksi) {
                        if ($v === null) return 'NULL';
                        return "'" . mysqli_real_escape_string($koneksi, (string)$v) . "'";
                    }, array_values($drow));
                    echo "INSERT INTO `$tbl` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n";
                }
                echo "\n";
            }
        }
    } catch (Throwable $e) {
        echo "-- Error backup: " . str_replace(["\r", "\n"], ' ', $e->getMessage()) . "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS=1;\n";
    exit;
}

/* PENUGASAN GURU MAPEL (RBAC) */
if ($is_admin && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah_gm') {
    $gm_guru = (int)($_POST['gm_id_guru'] ?? 0);
    $gm_mapel = (int)($_POST['gm_id_mapel'] ?? 0);
    $gm_kelas = (int)($_POST['gm_id_kelas'] ?? 0);
    if ($gm_guru > 0 && $gm_mapel > 0 && $gm_kelas > 0) {
        try {
            $st = @mysqli_prepare($koneksi, "INSERT IGNORE INTO erapor_guru_mapel (school_id, id_guru, id_mapel, id_kelas) VALUES (?, ?, ?, ?)");
            if ($st) {
                mysqli_stmt_bind_param($st, 'iiii', $sch_id, $gm_guru, $gm_mapel, $gm_kelas);
                if (mysqli_stmt_execute($st)) {
                    $pesan = 'Penugasan Guru Mapel berhasil ditambahkan.';
                    $tipe = 'success';
                }
                mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
            error_log('[erapor/setting tambah_gm] ' . $e->getMessage());
            $pesan = 'Gagal menambahkan penugasan Guru Mapel.';
            $tipe = 'error';
        }
    }
}
if ($is_admin && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'hapus_gm') {
    $del_gm = (int)($_POST['id_gm'] ?? 0);
    if ($del_gm > 0) {
        try {
            $sch_cond = erapor_school_where('', $sch_id);
            $st = @mysqli_prepare($koneksi, "DELETE FROM erapor_guru_mapel WHERE id_gm = ? AND $sch_cond");
            if ($st) {
                mysqli_stmt_bind_param($st, 'i', $del_gm);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);
                $pesan = 'Penugasan Guru Mapel dihapus.';
                $tipe = 'success';
            }
        } catch (Throwable $e) {
            error_log('[erapor/setting hapus_gm] ' . $e->getMessage());
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan') {
    if (!$is_admin) {
        $pesan = 'Hanya Admin atau Operator yang dapat mengubah pengaturan rapor.';
        $tipe = 'error';
    } else {
        $post_ta = (int)($_POST['id_tahun_ajaran'] ?? 0);
        $tempat = trim((string)($_POST['tempat_cetak'] ?? 'Cigombong')) ?: 'Cigombong';
        $tgl = trim((string)($_POST['tanggal_rapor'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = date('Y-m-d');
        $kepsek = trim((string)($_POST['kepala_sekolah'] ?? ''));
        $nip = trim((string)($_POST['nip_kepala'] ?? ''));
        $b_slm = max(0, min(100, (int)($_POST['bobot_slm'] ?? 50)));
        $b_sas = max(0, min(100, (int)($_POST['bobot_sas'] ?? 50)));

        if ($post_ta <= 0 || $kepsek === '') {
            $pesan = 'Tahun ajaran dan nama Kepala Sekolah wajib diisi.';
            $tipe = 'error';
        } elseif ($b_slm + $b_sas !== 100) {
            $pesan = 'Total Bobot SLM (%) + Bobot SAS (%) harus sama dengan 100%.';
            $tipe = 'error';
        } else {
            try {
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO erapor_setting (school_id, id_tahun_ajaran, tempat_cetak, tanggal_rapor, kepala_sekolah, nip_kepala, bobot_slm, bobot_sas)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       tempat_cetak = VALUES(tempat_cetak),
                       tanggal_rapor = VALUES(tanggal_rapor),
                       kepala_sekolah = VALUES(kepala_sekolah),
                       nip_kepala = VALUES(nip_kepala),
                       bobot_slm = VALUES(bobot_slm),
                       bobot_sas = VALUES(bobot_sas)"
                );
                if ($st) {
                    $tempat = mb_substr($tempat, 0, 100);
                    $kepsek = mb_substr($kepsek, 0, 150);
                    $nip = mb_substr($nip, 0, 50);
                    mysqli_stmt_bind_param($st, 'iissssii', $sch_id, $post_ta, $tempat, $tgl, $kepsek, $nip, $b_slm, $b_sas);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    /* Sinkronkan Kepala Sekolah & NIP ke tabel SaaS `schools` */
                    $st_s = @mysqli_prepare($koneksi, "UPDATE schools SET kepala_sekolah = ?, nip_kepala_sekolah = ?, kecamatan = COALESCE(NULLIF(?, ''), kecamatan) WHERE id = ?");
                    if ($st_s) {
                        mysqli_stmt_bind_param($st_s, 'sssi', $kepsek, $nip, $tempat, $sch_id);
                        @mysqli_stmt_execute($st_s);
                        mysqli_stmt_close($st_s);
                    }
                    $id_tahun = $post_ta;
                    $pesan = 'Pengaturan e-Rapor, bobot penilaian, & profil tanda tangan sekolah berhasil disimpan.';
                    $tipe = 'success';
                }
            } catch (Throwable $e) {
                error_log('[erapor/setting simpan] ' . $e->getMessage());
                $pesan = 'Gagal menyimpan pengaturan rapor. Periksa kembali isian Anda.';
                $tipe = 'error';
            }
        }
    }
}

$setting = erapor_get_setting($koneksi, $id_tahun);

/* UPLOAD / GANTI LOGO RAPOR & RESET LOGO */
if ($is_admin && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'upload_logo') {
    $post_ta = (int)($_POST['id_tahun_ajaran'] ?? $id_tahun);
    if ($post_ta > 0) $id_tahun = $post_ta;

    if (empty($_FILES['logo_rapor']['name']) || ($_FILES['logo_rapor']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $pesan = 'Pilih file gambar logo terlebih dahulu (PNG/JPG/SVG).';
        $tipe = 'error';
    } else {
        $fsize = (int)($_FILES['logo_rapor']['size'] ?? 0);
        $tmpFile = (string)($_FILES['logo_rapor']['tmp_name'] ?? '');
        $ext = strtolower(pathinfo((string)$_FILES['logo_rapor']['name'], PATHINFO_EXTENSION));
        $mime = ($tmpFile !== '' && class_exists('finfo')) ? (new finfo(FILEINFO_MIME_TYPE))->file($tmpFile) : '';
        $validMime = in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml', 'text/plain', ''], true);
        if ($ext === 'svg' && $tmpFile !== '') {
            $svgRaw = (string)@file_get_contents($tmpFile);
            if ($svgRaw === '' || stripos($svgRaw, '<svg') === false || preg_match('/<\s*script|on[a-z]+\s*=|javascript:|<\s*foreignObject/i', $svgRaw)) {
                $validMime = false;
            }
        } elseif (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && $tmpFile !== '') {
            if (@getimagesize($tmpFile) === false) $validMime = false;
        }
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true)) {
            $pesan = 'Format logo harus PNG, JPG, JPEG, WEBP, atau SVG.';
            $tipe = 'error';
        } elseif (!$validMime) {
            $pesan = 'File logo tidak valid atau mengandung konten yang tidak diizinkan.';
            $tipe = 'error';
        } elseif ($fsize <= 0 || $fsize > 2 * 1024 * 1024) {
            $pesan = 'Ukuran file logo maksimal 2 MB.';
            $tipe = 'error';
        } else {
            $dirRel = 'assets/img/erapor';
            $dirAbs = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'erapor';
            if (!is_dir($dirAbs)) @mkdir($dirAbs, 0775, true);
            $fname = 'logo_rapor_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            $destAbs = $dirAbs . DIRECTORY_SEPARATOR . $fname;
            $destRel = $dirRel . '/' . $fname;

            $saved_ok = function_exists('app_compress_save_image')
                ? app_compress_save_image($tmpFile, $destAbs, 500, 75)
                : @move_uploaded_file($tmpFile, $destAbs);
            if ($saved_ok) {
                $tempatDef = trim((string)($setting['tempat_cetak'] ?? ($sch_ctx['kecamatan'] ?? 'Cigombong'))) ?: 'Cigombong';
                $tglDef = trim((string)($setting['tanggal_rapor'] ?? date('Y-m-d'))) ?: date('Y-m-d');
                $kepsekDef = trim((string)($setting['kepala_sekolah'] ?? ($sch_ctx['kepala_sekolah'] ?? ''))) ?: 'Kepala Sekolah';
                $nipDef = trim((string)($setting['nip_kepala'] ?? ($sch_ctx['nip_kepala_sekolah'] ?? '')));
                try {
                    $st = mysqli_prepare(
                        $koneksi,
                        "INSERT INTO erapor_setting (school_id, id_tahun_ajaran, tempat_cetak, tanggal_rapor, kepala_sekolah, nip_kepala, logo_rapor)
                         VALUES (?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE logo_rapor = VALUES(logo_rapor)"
                    );
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'iisssss', $sch_id, $id_tahun, $tempatDef, $tglDef, $kepsekDef, $nipDef, $destRel);
                        mysqli_stmt_execute($st);
                        mysqli_stmt_close($st);
                        $st_sl = @mysqli_prepare($koneksi, "UPDATE schools SET logo_sekolah = ? WHERE id = ?");
                        if ($st_sl) {
                            mysqli_stmt_bind_param($st_sl, 'si', $destRel, $sch_id);
                            @mysqli_stmt_execute($st_sl);
                            mysqli_stmt_close($st_sl);
                        }
                        $pesan = 'Logo Rapor berhasil diunggah (terkompresi otomatis) dan langsung aktif di Cover & Identitas Rapor.';
                        $tipe = 'success';
                    }
                } catch (Throwable $e) {
                    error_log('[erapor/setting upload_logo] ' . $e->getMessage());
                    $pesan = 'Gagal menyimpan path logo ke database. Silakan coba lagi.';
                    $tipe = 'error';
                }
            } else {
                $pesan = 'Gagal mengunggah file logo ke folder assets/img/erapor/.';
                $tipe = 'error';
            }
        }
    }
    $setting = erapor_get_setting($koneksi, $id_tahun);
}

if ($is_admin && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'reset_logo') {
    try { @mysqli_query($koneksi, "UPDATE erapor_setting SET logo_rapor = NULL WHERE school_id = $sch_id"); } catch (Throwable $e) {}
    $setting = erapor_get_setting($koneksi, $id_tahun);
    $pesan = 'Logo Rapor dikembalikan ke Logo Default sekolah.';
    $tipe = 'success';
}

/* Cek logo sekolah default sebagai fallback preview */
$logo_default_url = '';
try {
    $chk_skl = @mysqli_query($koneksi, "SHOW TABLES LIKE 'sekolah'");
    if ($chk_skl && mysqli_num_rows($chk_skl) > 0) {
        $qs_info = @mysqli_query($koneksi, "SELECT * FROM sekolah LIMIT 1");
        if ($qs_info && ($rs = mysqli_fetch_assoc($qs_info))) {
            foreach (['logo', 'logo_sekolah', 'path_logo'] as $lc) {
                if (!empty($rs[$lc])) { $logo_default_url = '/absensi_sd/' . ltrim((string)$rs[$lc], '/'); break; }
            }
        }
    }
} catch (Throwable $e) {}
$logo_rapor_rel = trim((string)($setting['logo_rapor'] ?? ''));
$logo_rapor_url = ($logo_rapor_rel !== '' && is_file(dirname(__DIR__, 2) . '/' . ltrim($logo_rapor_rel, '/')))
    ? '/absensi_sd/' . ltrim($logo_rapor_rel, '/')
    : $logo_default_url;

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.er-wrap { max-width: 1020px; margin: 0 auto; }
.er-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 18px; }
.er-head h1 { margin: 0 0 4px; font-size: 25px; font-weight: 800; }
.er-head p { margin: 0; font-size: 14px; }
.er-card { padding: 24px; margin-bottom: 18px; }
.er-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.er-field label { display: block; font-size: 12.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 7px; }
.er-fc { width: 100%; height: 44px; padding: 0 14px; font-size: 14px; box-sizing: border-box; }
.er-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; height: 44px; padding: 0 22px; border: 0; border-radius: 999px; font-weight: 700; font-size: 14px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; box-shadow: 0 10px 24px rgba(37,99,235,0.22); }
.er-btn-sec { background: rgba(148,163,184,0.20); color: inherit; box-shadow: none; }
.er-alert { padding: 14px 18px; border-radius: 16px; margin-bottom: 16px; font-weight: 600; font-size: 13.5px; }
.er-alert.alert-success { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
.er-alert.alert-error { background: #ffe4e6; color: #be123c; border: 1px solid #fda4af; }
.er-btn-del { border:0; border-radius:999px; padding:5px 12px; background:#ffe4e6; color:#be123c; font-weight:700; cursor:pointer; font-size:12px; }
html[data-theme="cyber"] .er-btn-del, html[data-ui-theme="cyber"] .er-btn-del,
html[data-theme="neon"] .er-btn-del, html[data-ui-theme="neon"] .er-btn-del { background:rgba(244,63,94,0.22); color:#fda4af; border:1px solid rgba(251,113,133,0.40); }
.er-gm-grid { display: grid; grid-template-columns: 1fr 1fr 0.8fr auto; gap: 10px; align-items: end; margin-bottom: 16px; }
@media screen and (max-width: 768px) { .er-grid, .er-gm-grid { grid-template-columns: 1fr; } }
</style>

<main class="main-content">
<div class="er-wrap">
    <div class="er-head">
        <div>
            <h1>⚙️ Pengaturan e-Rapor Kurikulum Merdeka</h1>
            <p>Atur periode semester, tanggal rapor, tempat cetak, dan data Kepala Sekolah.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <?php if ($is_admin): ?>
                <a class="er-btn" style="background:linear-gradient(135deg,#10b981,#059669)" href="?id_tahun_ajaran=<?= $id_tahun; ?>&amp;backup=sql">🗄️ Backup Database (.sql)</a>
            <?php endif; ?>
            <a class="er-btn" href="tp.php">🎯 Lanjut ke Mapel &amp; TP →</a>
        </div>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="er-alert <?= $tipe === 'error' ? 'alert-error' : 'alert-success'; ?>"><?= erapor_h($pesan); ?></div>
    <?php endif; ?>

    <section class="er-card glass">
        <form method="get" style="margin-bottom:20px;display:flex;gap:12px;align-items:end;flex-wrap:wrap">
            <div class="er-field" style="flex:1;min-width:240px">
                <label>Pilih Tahun Pelajaran &amp; Semester</label>
                <select class="er-fc fc" name="id_tahun_ajaran" onchange="this.form.submit()">
                    <?php foreach ($tahun_list as $t): ?>
                        <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                            <?= erapor_h($t['tahun_ajaran']); ?> — <?= erapor_h($t['semester']); ?><?= (int)$t['aktif'] === 1 ? ' (Aktif)' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <form method="post">
            <input type="hidden" name="aksi" value="simpan">
            <input type="hidden" name="id_tahun_ajaran" value="<?= (int)$id_tahun; ?>">

            <div class="er-grid">
                <div class="er-field">
                    <label>Tempat Cetak Rapor</label>
                    <input class="er-fc fc" type="text" name="tempat_cetak" value="<?= erapor_h($setting['tempat_cetak']); ?>" placeholder="Contoh: Cigombong" required <?= $is_admin ? '' : 'readonly'; ?>>
                </div>

                <div class="er-field">
                    <label>Tanggal Cetak / Pembagian Rapor</label>
                    <input class="er-fc fc" type="date" name="tanggal_rapor" value="<?= erapor_h($setting['tanggal_rapor']); ?>" required <?= $is_admin ? '' : 'readonly'; ?>>
                </div>

                <div class="er-field">
                    <label>Nama Kepala Sekolah</label>
                    <input class="er-fc fc" type="text" name="kepala_sekolah" value="<?= erapor_h($setting['kepala_sekolah']); ?>" required <?= $is_admin ? '' : 'readonly'; ?>>
                </div>

                <div class="er-field">
                    <label>NIP Kepala Sekolah</label>
                    <input class="er-fc fc" type="text" name="nip_kepala" value="<?= erapor_h($setting['nip_kepala']); ?>" <?= $is_admin ? '' : 'readonly'; ?>>
                </div>

                <div class="er-field">
                    <label>Bobot Sumatif Lingkup Materi — SLM (%)</label>
                    <input class="er-fc fc" type="number" min="0" max="100" id="inpBobotSlm" name="bobot_slm" value="<?= (int)($setting['bobot_slm'] ?? 50); ?>" <?= $is_admin ? '' : 'readonly'; ?>>
                </div>

                <div class="er-field">
                    <label>Bobot Sumatif Akhir Semester — SAS (%)</label>
                    <input class="er-fc fc" type="number" min="0" max="100" id="inpBobotSas" name="bobot_sas" value="<?= (int)($setting['bobot_sas'] ?? 50); ?>" <?= $is_admin ? '' : 'readonly'; ?>>
                </div>
            </div>

            <?php if ($is_admin): ?>
                <div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                    <span style="font-size:12px;font-weight:700;opacity:0.8">Preset Bobot Cepat:</span>
                    <button type="button" class="er-btn er-btn-sec" style="height:32px;padding:0 12px;font-size:12px" onclick="setBobotPreset(50,50)">50% : 50% (Seimbang)</button>
                    <button type="button" class="er-btn er-btn-sec" style="height:32px;padding:0 12px;font-size:12px" onclick="setBobotPreset(60,40)">60% SLM : 40% SAS</button>
                    <button type="button" class="er-btn er-btn-sec" style="height:32px;padding:0 12px;font-size:12px" onclick="setBobotPreset(70,30)">70% SLM : 30% SAS</button>
                    <button type="button" class="er-btn er-btn-sec" style="height:32px;padding:0 12px;font-size:12px" onclick="setBobotPreset(100,0)">100% SLM (Tanpa SAS)</button>
                </div>
            <?php endif; ?>

            <?php if ($is_admin): ?>
                <div style="margin-top:20px;display:flex;gap:10px;flex-wrap:wrap">
                    <button type="submit" class="er-btn">💾 Simpan Pengaturan Rapor</button>
                </div>
            <?php else: ?>
                <p style="margin-top:16px;font-size:13px">Mode lihat saja (hanya Admin/Operator yang dapat mengubah pengaturan).</p>
            <?php endif; ?>
        </form>
    </section>

    <section class="er-card glass">
        <h3 style="margin:0 0 6px;font-size:18px;font-weight:800">🖼️ Logo Cover &amp; Identitas Rapor</h3>
        <p style="margin:0 0 16px;font-size:13.5px">Unggah Logo Tut Wuri Handayani atau Logo Kabupaten/Sekolah (PNG/JPG/SVG, maks. 2 MB) yang tampil pada halaman cetak Cover Rapor.</p>

        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:center">
            <div style="width:110px;height:110px;border-radius:18px;border:1.5px dashed rgba(148,163,184,0.45);display:flex;align-items:center;justify-content:center;padding:10px;background:rgba(255,255,255,0.45);flex-shrink:0">
                <?php if ($logo_rapor_url !== ''): ?>
                    <img src="<?= erapor_h($logo_rapor_url); ?>?v=<?= time(); ?>" alt="Preview Logo Rapor" style="max-width:100%;max-height:100%;object-fit:contain">
                <?php else: ?>
                    <span style="font-size:44px">🎓</span>
                <?php endif; ?>
            </div>

            <div style="flex:1;min-width:260px">
                <div style="font-size:12.5px;font-weight:700;margin-bottom:8px">
                    Status Logo Aktif: <?= $logo_rapor_rel !== '' ? 'Logo Kustom e-Rapor' : ($logo_default_url !== '' ? 'Logo Default Sekolah' : 'Ikon Bawaan'); ?>
                </div>
                <?php if ($is_admin): ?>
                    <form method="post" enctype="multipart/form-data" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
                        <input type="hidden" name="aksi" value="upload_logo">
                        <input type="hidden" name="id_tahun_ajaran" value="<?= (int)$id_tahun; ?>">
                        <input class="er-fc fc" type="file" name="logo_rapor" accept=".png,.jpg,.jpeg,.webp,.svg" style="height:auto;padding:8px 12px;max-width:320px" required>
                        <button type="submit" class="er-btn">📤 Ganti Logo</button>
                    </form>
                    <?php if ($logo_rapor_rel !== ''): ?>
                        <form method="post" style="margin-top:10px" onsubmit="return confirm('Kembalikan logo rapor ke logo default?');">
                            <input type="hidden" name="aksi" value="reset_logo">
                            <input type="hidden" name="id_tahun_ajaran" value="<?= (int)$id_tahun; ?>">
                            <button type="submit" class="er-btn er-btn-sec">↺ Reset ke Logo Default</button>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <?php if ($is_admin):
        $guru_opts = [];
        $mapel_opts = [];
        $kelas_opts = [];
        $gm_list = [];
        try {
            $qg = @mysqli_query($koneksi, "SELECT id_guru, nama FROM guru WHERE status='Aktif' AND " . erapor_school_where('', $sch_id) . " ORDER BY nama ASC");
            if ($qg) while ($r = mysqli_fetch_assoc($qg)) $guru_opts[] = $r;
            $qm = @mysqli_query(
                $koneksi,
                "SELECT m.id_mapel, m.nama_mapel
                 FROM mata_pelajaran m
                 INNER JOIN erapor_mapel em ON em.id_mapel = m.id_mapel AND em.aktif = 1 AND " . erapor_school_where('em', $sch_id) . "
                 WHERE m.status='Aktif' AND " . erapor_school_where('m', $sch_id) . "
                 GROUP BY m.id_mapel, m.nama_mapel
                 ORDER BY MIN(em.urutan) ASC, m.nama_mapel ASC"
            );
            if ($qm) while ($r = mysqli_fetch_assoc($qm)) $mapel_opts[] = $r;
            if (empty($mapel_opts)) {
                $qm_fb = @mysqli_query($koneksi, "SELECT id_mapel, nama_mapel FROM mata_pelajaran WHERE status='Aktif' AND " . erapor_school_where('', $sch_id) . " ORDER BY nama_mapel ASC");
                if ($qm_fb) while ($r = mysqli_fetch_assoc($qm_fb)) $mapel_opts[] = $r;
            }
            $qk = @mysqli_query($koneksi, "SELECT id_kelas, nama_kelas FROM kelas WHERE status='Aktif' AND " . erapor_school_where('', $sch_id) . " ORDER BY tingkat ASC, nama_kelas ASC");
            if ($qk) while ($r = mysqli_fetch_assoc($qk)) $kelas_opts[] = $r;
            $qgm = @mysqli_query($koneksi, "SELECT gm.id_gm, g.nama AS nama_guru, m.nama_mapel, k.nama_kelas FROM erapor_guru_mapel gm INNER JOIN guru g ON g.id_guru=gm.id_guru INNER JOIN mata_pelajaran m ON m.id_mapel=gm.id_mapel INNER JOIN kelas k ON k.id_kelas=gm.id_kelas WHERE " . erapor_school_where('gm', $sch_id) . " ORDER BY k.tingkat, k.nama_kelas, m.nama_mapel");
            if ($qgm) while ($r = mysqli_fetch_assoc($qgm)) $gm_list[] = $r;
        } catch (Throwable $e) {
            error_log('[erapor/setting opts] ' . $e->getMessage());
        }
    ?>
    <section class="er-card glass">
        <h2 style="margin:0 0 6px;font-size:18px">🔐 Penugasan Guru Mapel (Opsional — Hak Akses Input Nilai)</h2>
        <p style="margin:0 0 14px;font-size:13px;line-height:1.55"><strong>Kapan perlu diisi?</strong> Biarkan kosong jika seluruh nilai e-Rapor diinput oleh <strong>Wali Kelas</strong> atau <strong>Admin/Operator</strong> (sudah otomatis punya akses penuh). Isi bagian ini <em>hanya jika</em> ada <strong>Guru Mapel khusus</strong> (mis. Guru PJOK, PAI, atau B. Inggris yang bukan Wali Kelas) agar saat login hanya bisa mengisi TP &amp; Nilai mapelnya pada kelas yang ditugaskan tanpa akses ke mapel lain, catatan wali, atau cetak rapor.</p>
        <form method="post" class="er-gm-grid">
            <input type="hidden" name="aksi" value="tambah_gm">
            <input type="hidden" name="id_tahun_ajaran" value="<?= (int)$id_tahun; ?>">
            <div class="er-field"><label>Guru</label><select class="er-fc fc" name="gm_id_guru" required><?php foreach($guru_opts as $g): $g_label = function_exists('sicibu_format_nama_gelar') ? sicibu_format_nama_gelar($g['nama']) : $g['nama']; ?><option value="<?=(int)$g['id_guru']?>"><?=erapor_h($g_label)?></option><?php endforeach; ?></select></div>
            <div class="er-field"><label>Mata Pelajaran</label><select class="er-fc fc" name="gm_id_mapel" required><?php foreach($mapel_opts as $m): ?><option value="<?=(int)$m['id_mapel']?>"><?=erapor_h($m['nama_mapel'])?></option><?php endforeach; ?></select></div>
            <div class="er-field"><label>Kelas</label><select class="er-fc fc" name="gm_id_kelas" required><?php foreach($kelas_opts as $k): $k_label = function_exists('sicibu_format_kelas') ? sicibu_format_kelas($k['nama_kelas']) : ('Kelas ' . $k['nama_kelas']); ?><option value="<?=(int)$k['id_kelas']?>"><?=erapor_h($k_label)?></option><?php endforeach; ?></select></div>
            <button type="submit" class="er-btn">➕ Tugaskan</button>
        </form>
        <div style="overflow-x:auto">
            <table class="dt" style="width:100%;border-collapse:collapse">
                <thead><tr><th>Guru</th><th>Mata Pelajaran</th><th>Kelas</th><th style="width:90px">Aksi</th></tr></thead>
                <tbody>
                    <?php if ($gm_list): foreach ($gm_list as $gm):
                        $gm_guru_lbl = function_exists('sicibu_format_nama_gelar') ? sicibu_format_nama_gelar($gm['nama_guru']) : $gm['nama_guru'];
                        $gm_kls_lbl  = function_exists('sicibu_format_kelas') ? sicibu_format_kelas($gm['nama_kelas']) : ('Kelas ' . $gm['nama_kelas']);
                    ?>
                        <tr>
                            <td><strong><?= erapor_h($gm_guru_lbl); ?></strong></td>
                            <td><?= erapor_h($gm['nama_mapel']); ?></td>
                            <td><?= erapor_h($gm_kls_lbl); ?></td>
                            <td>
                                <form method="post" style="display:inline">
                                    <input type="hidden" name="aksi" value="hapus_gm">
                                    <input type="hidden" name="id_gm" value="<?= (int)$gm['id_gm']; ?>">
                                    <button type="submit" class="er-btn-del">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="4" style="text-align:center;padding:18px">Belum ada penugasan Guru Mapel khusus. Saat ini akses input TP &amp; Nilai sudah aktif otomatis untuk <strong>Wali Kelas</strong> (di kelas ampuannya) dan <strong>Admin/Operator</strong>.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>
</div>
</main>
<script>
function setBobotPreset(slm, sas) {
    var a = document.getElementById('inpBobotSlm');
    var b = document.getElementById('inpBobotSas');
    if (a) a.value = slm;
    if (b) b.value = sas;
}
(function () {
    var a = document.getElementById('inpBobotSlm');
    var b = document.getElementById('inpBobotSas');
    if (!a || !b || a.readOnly) return;
    a.addEventListener('input', function () {
        var v = Math.max(0, Math.min(100, parseInt(a.value, 10) || 0));
        b.value = 100 - v;
    });
    b.addEventListener('input', function () {
        var v = Math.max(0, Math.min(100, parseInt(b.value, 10) || 0));
        a.value = 100 - v;
    });
})();
</script>
</body>
</html>
