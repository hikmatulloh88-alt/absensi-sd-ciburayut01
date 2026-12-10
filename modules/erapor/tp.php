<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once __DIR__ . "/_bootstrap.php";

$menu_aktif = 'erapor_tp';
$page_title = 'Mapel & Tujuan Pembelajaran (TP) - SDN Ciburayut 01';

$tingkat = (int)($_REQUEST['tingkat'] ?? 1);
if ($tingkat < 1 || $tingkat > 6) $tingkat = 1;

$semester_default = 'Gasal';
$ta_ctx = ta_aktif($koneksi);
if ($ta_ctx && stripos((string)($ta_ctx['semester'] ?? ''), 'genap') !== false) {
    $semester_default = 'Genap';
}
$semester = trim((string)($_REQUEST['semester'] ?? $semester_default));
if (!in_array($semester, ['Gasal', 'Genap'], true)) $semester = 'Gasal';

/* Daftar mapel aktif */
$mapel_list = [];
$qm = mysqli_query(
    $koneksi,
    "SELECT m.id_mapel, m.kode_mapel, m.nama_mapel, m.kelompok,
            COALESCE(em.urutan, 99) AS urutan,
            COALESCE(em.aktif, 1) AS em_aktif
     FROM mata_pelajaran m
     LEFT JOIN erapor_mapel em ON em.id_mapel = m.id_mapel AND em.tingkat = $tingkat
     WHERE m.status = 'Aktif'
     ORDER BY COALESCE(em.urutan, 99) ASC, m.nama_mapel ASC"
);
if ($qm) while ($r = mysqli_fetch_assoc($qm)) $mapel_list[] = $r;

$id_mapel = (int)($_REQUEST['id_mapel'] ?? 0);
if ($id_mapel <= 0 && $mapel_list) {
    $id_mapel = (int)$mapel_list[0]['id_mapel'];
}

$pesan = '';
$tipe = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'simpan_tp') {
        $edit_id = (int)($_POST['id_tp'] ?? 0);
        $p_mapel = (int)($_POST['id_mapel'] ?? 0);
        $p_tingkat = (int)($_POST['tingkat'] ?? 1);
        $p_sem = in_array($_POST['semester'] ?? '', ['Gasal', 'Genap'], true) ? $_POST['semester'] : 'Gasal';
        $kode_tp = trim((string)($_POST['kode_tp'] ?? ''));
        $desk_tp = trim((string)($_POST['deskripsi_tp'] ?? ''));

        if ($p_mapel <= 0 || $p_tingkat < 1 || $p_tingkat > 6 || $kode_tp === '' || $desk_tp === '') {
            $pesan = 'Kode TP dan Deskripsi Tujuan Pembelajaran wajib diisi.';
            $tipe = 'error';
        } else {
            if ($edit_id > 0) {
                $st = mysqli_prepare($koneksi, "UPDATE erapor_tp SET id_mapel=?, tingkat=?, semester=?, kode_tp=?, deskripsi_tp=? WHERE id_tp=?");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iisssi', $p_mapel, $p_tingkat, $p_sem, $kode_tp, $desk_tp, $edit_id);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = 'Tujuan Pembelajaran (TP) berhasil diperbarui.';
                        $tipe = 'success';
                    } else {
                        $pesan = 'Gagal memperbarui TP: ' . mysqli_error($koneksi);
                        $tipe = 'error';
                    }
                    mysqli_stmt_close($st);
                }
            } else {
                $st = mysqli_prepare($koneksi, "INSERT INTO erapor_tp (id_mapel, tingkat, semester, kode_tp, deskripsi_tp, aktif) VALUES (?, ?, ?, ?, ?, 1)");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iisss', $p_mapel, $p_tingkat, $p_sem, $kode_tp, $desk_tp);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = 'Tujuan Pembelajaran (TP) baru berhasil ditambahkan.';
                        $tipe = 'success';
                    } else {
                        $pesan = 'Gagal menyimpan TP: ' . mysqli_error($koneksi);
                        $tipe = 'error';
                    }
                    mysqli_stmt_close($st);
                }
            }
            $id_mapel = $p_mapel;
            $tingkat = $p_tingkat;
            $semester = $p_sem;
        }
    } elseif ($aksi === 'hapus_tp') {
        $del_id = (int)($_POST['id_tp'] ?? 0);
        if ($del_id > 0) {
            $st = mysqli_prepare($koneksi, "DELETE FROM erapor_tp WHERE id_tp = ?");
            if ($st) {
                mysqli_stmt_bind_param($st, 'i', $del_id);
                if (mysqli_stmt_execute($st)) {
                    $pesan = 'Tujuan Pembelajaran dihapus.';
                    $tipe = 'success';
                }
                mysqli_stmt_close($st);
            }
        }
    } elseif ($aksi === 'toggle_mapel') {
        $tm_id = (int)($_POST['toggle_id_mapel'] ?? 0);
        $tm_aktif = (int)($_POST['new_aktif'] ?? 1);
        if ($tm_id > 0) {
            $st = mysqli_prepare(
                $koneksi,
                "INSERT INTO erapor_mapel (id_mapel, tingkat, urutan, kelompok, aktif)
                 SELECT id_mapel, ?, 10, COALESCE(NULLIF(kelompok,''),'Wajib'), ?
                 FROM mata_pelajaran WHERE id_mapel = ?
                 ON DUPLICATE KEY UPDATE aktif = VALUES(aktif)"
            );
            if ($st) {
                mysqli_stmt_bind_param($st, 'iii', $tingkat, $tm_aktif, $tm_id);
                if (mysqli_stmt_execute($st)) {
                    $pesan = 'Status mapel untuk Kelas ' . $tingkat . ' diperbarui.';
                    $tipe = 'success';
                }
                mysqli_stmt_close($st);
            }
            /* Reload mapel list */
            $mapel_list = [];
            $qm = mysqli_query(
                $koneksi,
                "SELECT m.id_mapel, m.kode_mapel, m.nama_mapel, m.kelompok,
                        COALESCE(em.urutan, 99) AS urutan,
                        COALESCE(em.aktif, 1) AS em_aktif
                 FROM mata_pelajaran m
                 LEFT JOIN erapor_mapel em ON em.id_mapel = m.id_mapel AND em.tingkat = $tingkat
                 WHERE m.status = 'Aktif'
                 ORDER BY COALESCE(em.urutan, 99) ASC, m.nama_mapel ASC"
            );
            if ($qm) while ($r = mysqli_fetch_assoc($qm)) $mapel_list[] = $r;
        }
    }
}

/* Data edit TP jika ?edit=... */
$edit_row = null;
$edit_id_get = (int)($_GET['edit'] ?? 0);
if ($edit_id_get > 0) {
    $st = mysqli_prepare($koneksi, "SELECT * FROM erapor_tp WHERE id_tp = ? LIMIT 1");
    if ($st) {
        mysqli_stmt_bind_param($st, 'i', $edit_id_get);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $edit_row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);
        if ($edit_row) {
            $id_mapel = (int)$edit_row['id_mapel'];
            $tingkat = (int)$edit_row['tingkat'];
            $semester = (string)$edit_row['semester'];
        }
    }
}

/* Daftar TP sesuai filter */
$tp_list = [];
if ($id_mapel > 0) {
    $st = mysqli_prepare(
        $koneksi,
        "SELECT * FROM erapor_tp WHERE id_mapel = ? AND tingkat = ? AND semester = ? ORDER BY kode_tp ASC, id_tp ASC"
    );
    if ($st) {
        mysqli_stmt_bind_param($st, 'iis', $id_mapel, $tingkat, $semester);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        if ($res) while ($r = mysqli_fetch_assoc($res)) $tp_list[] = $r;
        mysqli_stmt_close($st);
    }
}

$next_kode = 'TP-' . (count($tp_list) + 1);
$fase_label = erapor_fase($tingkat);

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.tp-wrap { max-width: 1220px; margin: 0 auto; }
.tp-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 18px; }
.tp-head h1 { margin: 0 0 4px; font-size: 25px; font-weight: 800; }
.tp-head p { margin: 0; font-size: 14px; }
.tp-card { padding: 22px; margin-bottom: 18px; }
.tp-filter-grid { display: grid; grid-template-columns: 1.4fr 1fr 0.8fr auto; gap: 12px; align-items: end; }
.tp-two { display: grid; grid-template-columns: 1.35fr 0.85fr; gap: 18px; align-items: start; }
.tp-field label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px; }
.tp-fc { width: 100%; height: 42px; padding: 0 12px; font-size: 13.5px; box-sizing: border-box; }
.tp-ta { width: 100%; min-height: 92px; padding: 11px 13px; border-radius: 14px; font-family: inherit; font-size: 13.5px; box-sizing: border-box; resize: vertical; background: var(--play-input-bg, rgba(255,255,255,0.86)); border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.3)); color: var(--play-text, #1e293b); }
.tp-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 42px; padding: 0 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13.5px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; }
.tp-btn-sm { height: 32px; padding: 0 12px; font-size: 12px; border-radius: 999px; border: 0; cursor: pointer; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; }
.tp-badge-fase { display: inline-flex; padding: 4px 11px; border-radius: 999px; font-size: 12px; font-weight: 700; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #2563eb); }
.tp-alert { padding: 13px 16px; border-radius: 16px; margin-bottom: 16px; font-weight: 600; font-size: 13.5px; }
.tp-alert.alert-success { background: #dcfce7; color: #166534; }
.tp-alert.alert-error { background: #ffe4e6; color: #be123c; }
.tp-table { width: 100%; border-collapse: collapse; }
.tp-table th, .tp-table td { padding: 11px 12px; text-align: left; font-size: 13.5px; }
.tp-mapel-pill { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 9px 12px; border-radius: 14px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.22)); margin-bottom: 8px; }
@media (max-width: 980px) { .tp-filter-grid, .tp-two { grid-template-columns: 1fr; } }
</style>

<main class="main-content">
<div class="tp-wrap">
    <div class="tp-head">
        <div>
            <h1>🎯 Tujuan Pembelajaran (TP) &amp; Mapel <span class="tp-badge-fase"><?= erapor_h($fase_label); ?> · Kelas <?= $tingkat; ?></span></h1>
            <p>Kelola daftar Tujuan Pembelajaran per Mata Pelajaran, Kelas/Fase, dan Semester untuk generator deskripsi e-Rapor.</p>
        </div>
        <a class="tp-btn" href="setting.php">⚙️ Pengaturan Rapor</a>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="tp-alert <?= $tipe === 'error' ? 'alert-error' : 'alert-success'; ?>"><?= erapor_h($pesan); ?></div>
    <?php endif; ?>

    <!-- Filter -->
    <section class="tp-card glass">
        <form method="get">
            <div class="tp-filter-grid">
                <div class="tp-field">
                    <label>Mata Pelajaran</label>
                    <select class="tp-fc fc" name="id_mapel" onchange="this.form.submit()">
                        <?php foreach ($mapel_list as $m): ?>
                            <option value="<?= (int)$m['id_mapel']; ?>" <?= $id_mapel === (int)$m['id_mapel'] ? 'selected' : ''; ?>>
                                <?= erapor_h($m['nama_mapel']); ?> (<?= erapor_h($m['kelompok'] ?: 'Wajib'); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="tp-field">
                    <label>Kelas / Fase</label>
                    <select class="tp-fc fc" name="tingkat" onchange="this.form.submit()">
                        <?php for ($i = 1; $i <= 6; $i++): ?>
                            <option value="<?= $i; ?>" <?= $tingkat === $i ? 'selected' : ''; ?>>
                                Kelas <?= $i; ?> (<?= erapor_fase($i); ?>)
                            </option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="tp-field">
                    <label>Semester</label>
                    <select class="tp-fc fc" name="semester" onchange="this.form.submit()">
                        <option value="Gasal" <?= $semester === 'Gasal' ? 'selected' : ''; ?>>1 (Gasal / Ganjil)</option>
                        <option value="Genap" <?= $semester === 'Genap' ? 'selected' : ''; ?>>2 (Genap)</option>
                    </select>
                </div>

                <button type="submit" class="tp-btn">🔎 Tampilkan</button>
            </div>
        </form>
    </section>

    <div class="tp-two">
        <!-- Kolom Kiri: Form & Daftar TP -->
        <div>
            <section class="tp-card glass">
                <h2 style="margin:0 0 12px;font-size:17px"><?= $edit_row ? '✏️ Edit Tujuan Pembelajaran' : '➕ Tambah Tujuan Pembelajaran (TP)'; ?></h2>
                <form method="post">
                    <input type="hidden" name="aksi" value="simpan_tp">
                    <input type="hidden" name="id_tp" value="<?= (int)($edit_row['id_tp'] ?? 0); ?>">
                    <input type="hidden" name="id_mapel" value="<?= (int)$id_mapel; ?>">
                    <input type="hidden" name="tingkat" value="<?= (int)$tingkat; ?>">
                    <input type="hidden" name="semester" value="<?= erapor_h($semester); ?>">

                    <div style="display:grid;grid-template-columns:140px 1fr;gap:12px;margin-bottom:12px">
                        <div class="tp-field">
                            <label>Kode TP</label>
                            <input class="tp-fc fc" type="text" name="kode_tp" value="<?= erapor_h($edit_row['kode_tp'] ?? $next_kode); ?>" placeholder="TP-1" required>
                        </div>
                        <div class="tp-field">
                            <label>Tips Penulisan</label>
                            <div style="font-size:12.5px;padding:9px 12px;border-radius:12px;background:var(--play-accent-soft,#dbeafe);color:var(--play-accent,#2563eb)">
                                Gunakan frasa kompetensi ringkas (diawali kata kerja, mis. <em>"memahami dan menerapkan operasi hitung bilangan cacah"</em>).
                            </div>
                        </div>
                    </div>

                    <div class="tp-field" style="margin-bottom:14px">
                        <label>Deskripsi Tujuan Pembelajaran (TP)</label>
                        <textarea class="tp-ta" name="deskripsi_tp" required placeholder="Contoh: membaca, menulis, dan membandingkan bilangan cacah sampai 1.000 dengan tepat"><?= erapor_h($edit_row['deskripsi_tp'] ?? ''); ?></textarea>
                    </div>

                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <button type="submit" class="tp-btn">💾 <?= $edit_row ? 'Simpan Perubahan' : 'Tambah TP'; ?></button>
                        <?php if ($edit_row): ?>
                            <a class="tp-btn" style="background:rgba(148,163,184,0.25);color:inherit" href="tp.php?id_mapel=<?= $id_mapel; ?>&amp;tingkat=<?= $tingkat; ?>&amp;semester=<?= urlencode($semester); ?>">Batal Edit</a>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <section class="tp-card glass">
                <h2 style="margin:0 0 12px;font-size:17px">📋 Daftar TP Aktif (<?= count($tp_list); ?>)</h2>
                <div style="overflow-x:auto">
                    <table class="tp-table dt">
                        <thead>
                            <tr>
                                <th style="width:90px">Kode</th>
                                <th>Deskripsi Tujuan Pembelajaran</th>
                                <th style="width:140px">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($tp_list): foreach ($tp_list as $tp): ?>
                                <tr>
                                    <td><span class="st-badge hadir"><?= erapor_h($tp['kode_tp']); ?></span></td>
                                    <td><?= erapor_h($tp['deskripsi_tp']); ?></td>
                                    <td>
                                        <div style="display:flex;gap:6px">
                                            <a class="tp-btn-sm" style="background:#e0f2fe;color:#0369a1" href="tp.php?edit=<?= (int)$tp['id_tp']; ?>">Edit</a>
                                            <form method="post" onsubmit="return confirm('Hapus TP ini?')" style="display:inline">
                                                <input type="hidden" name="aksi" value="hapus_tp">
                                                <input type="hidden" name="id_tp" value="<?= (int)$tp['id_tp']; ?>">
                                                <input type="hidden" name="id_mapel" value="<?= (int)$id_mapel; ?>">
                                                <input type="hidden" name="tingkat" value="<?= (int)$tingkat; ?>">
                                                <input type="hidden" name="semester" value="<?= erapor_h($semester); ?>">
                                                <button type="submit" class="tp-btn-sm" style="background:#ffe4e6;color:#be123c">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3" style="text-align:center;padding:28px">Belum ada TP untuk mapel &amp; semester ini. Tambahkan TP pertama di form atas.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <!-- Kolom Kanan: Mapping Mapel Kurikulum Merdeka per Kelas -->
        <section class="tp-card glass">
            <h2 style="margin:0 0 6px;font-size:17px">📚 Mapel Rapor Kelas <?= $tingkat; ?></h2>
            <p style="margin:0 0 14px;font-size:12.5px">Aktifkan atau nonaktifkan mata pelajaran yang tampil di rapor Kelas <?= $tingkat; ?> (<?= erapor_h($fase_label); ?>).</p>
            <?php foreach ($mapel_list as $m): $isOn = (int)$m['em_aktif'] === 1; ?>
                <div class="tp-mapel-pill">
                    <div style="min-width:0">
                        <div style="font-weight:700;font-size:13px"><?= erapor_h($m['nama_mapel']); ?></div>
                        <small><?= erapor_h($m['kelompok'] ?: 'Wajib'); ?> · <?= erapor_h($m['kode_mapel'] ?: '-'); ?></small>
                    </div>
                    <form method="post">
                        <input type="hidden" name="aksi" value="toggle_mapel">
                        <input type="hidden" name="toggle_id_mapel" value="<?= (int)$m['id_mapel']; ?>">
                        <input type="hidden" name="new_aktif" value="<?= $isOn ? 0 : 1; ?>">
                        <input type="hidden" name="id_mapel" value="<?= (int)$id_mapel; ?>">
                        <input type="hidden" name="tingkat" value="<?= (int)$tingkat; ?>">
                        <input type="hidden" name="semester" value="<?= erapor_h($semester); ?>">
                        <button type="submit" class="tp-btn-sm" style="background:<?= $isOn ? '#dcfce7' : '#ffe4e6'; ?>;color:<?= $isOn ? '#166534' : '#be123c'; ?>">
                            <?= $isOn ? '✓ Aktif' : 'Nonaktif'; ?>
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        </section>
    </div>
</div>
</main>
</body>
</html>
