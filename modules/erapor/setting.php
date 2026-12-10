<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once __DIR__ . "/_bootstrap.php";

$menu_aktif = 'erapor_setting';
$page_title = 'Pengaturan e-Rapor Kurikulum Merdeka - SDN Ciburayut 01';

$tahun_list = [];
$qt = mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC");
if ($qt) while ($r = mysqli_fetch_assoc($qt)) $tahun_list[] = $r;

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

        if ($post_ta <= 0 || $kepsek === '') {
            $pesan = 'Tahun ajaran dan nama Kepala Sekolah wajib diisi.';
            $tipe = 'error';
        } else {
            $st = mysqli_prepare(
                $koneksi,
                "INSERT INTO erapor_setting (id_tahun_ajaran, tempat_cetak, tanggal_rapor, kepala_sekolah, nip_kepala)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   tempat_cetak = VALUES(tempat_cetak),
                   tanggal_rapor = VALUES(tanggal_rapor),
                   kepala_sekolah = VALUES(kepala_sekolah),
                   nip_kepala = VALUES(nip_kepala)"
            );
            if ($st) {
                mysqli_stmt_bind_param($st, 'issss', $post_ta, $tempat, $tgl, $kepsek, $nip);
                if (mysqli_stmt_execute($st)) {
                    $id_tahun = $post_ta;
                    $pesan = 'Pengaturan e-Rapor berhasil disimpan.';
                    $tipe = 'success';
                } else {
                    $pesan = 'Gagal menyimpan pengaturan: ' . mysqli_error($koneksi);
                    $tipe = 'error';
                }
                mysqli_stmt_close($st);
            }
        }
    }
}

$setting = erapor_get_setting($koneksi, $id_tahun);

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
@media (max-width: 720px) { .er-grid { grid-template-columns: 1fr; } }
</style>

<main class="main-content">
<div class="er-wrap">
    <div class="er-head">
        <div>
            <h1>⚙️ Pengaturan e-Rapor Kurikulum Merdeka</h1>
            <p>Atur periode semester, tanggal rapor, tempat cetak, dan data Kepala Sekolah.</p>
        </div>
        <a class="er-btn" href="tp.php">🎯 Lanjut ke Mapel &amp; TP →</a>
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
            </div>

            <?php if ($is_admin): ?>
                <div style="margin-top:20px;display:flex;gap:10px;flex-wrap:wrap">
                    <button type="submit" class="er-btn">💾 Simpan Pengaturan Rapor</button>
                </div>
            <?php else: ?>
                <p style="margin-top:16px;font-size:13px">Mode lihat saja (hanya Admin/Operator yang dapat mengubah pengaturan).</p>
            <?php endif; ?>
        </form>
    </section>
</div>
</main>
</body>
</html>
