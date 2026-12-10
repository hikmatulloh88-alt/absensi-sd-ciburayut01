<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/guru_access.php";
require_once __DIR__ . "/_bootstrap.php";
erapor_wajib_wali_atau_admin($koneksi);

$menu_aktif = 'erapor_catatan';
$page_title = 'Ekskul, Prestasi & Catatan Wali Kelas - SDN Ciburayut 01';

/* Tahun ajaran */
$tahun_list = [];
$qt = mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC");
if ($qt) while ($r = mysqli_fetch_assoc($qt)) $tahun_list[] = $r;

$id_tahun = (int)($_REQUEST['id_tahun_ajaran'] ?? 0);
if ($id_tahun <= 0) {
    $ta_ctx = ta_aktif($koneksi);
    $id_tahun = (int)($ta_ctx['id_tahun_ajaran'] ?? 0);
}
if ($id_tahun <= 0 && $tahun_list) $id_tahun = (int)$tahun_list[0]['id_tahun_ajaran'];

$periode = null;
foreach ($tahun_list as $t) {
    if ((int)$t['id_tahun_ajaran'] === $id_tahun) { $periode = $t; break; }
}

/* Kelas */
$kelas_list = [];
$qk = mysqli_query($koneksi, "SELECT id_kelas, nama_kelas, tingkat FROM kelas WHERE status='Aktif'" . guru_scope_sql($koneksi, 'kelas', 'id_kelas') . " ORDER BY tingkat ASC, nama_kelas ASC");
if ($qk) while ($r = mysqli_fetch_assoc($qk)) $kelas_list[] = $r;

$id_kelas = (int)($_REQUEST['id_kelas'] ?? 0);
if ($id_kelas <= 0 && $kelas_list) $id_kelas = (int)$kelas_list[0]['id_kelas'];
if ($id_kelas > 0) guru_wajib_kelas($koneksi, $id_kelas);

$kelas_terpilih = null;
foreach ($kelas_list as $k) {
    if ((int)$k['id_kelas'] === $id_kelas) { $kelas_terpilih = $k; break; }
}

/* Master Ekstrakurikuler */
$ekskul_master = [];
$qem = @mysqli_query($koneksi, "SELECT id_ekskul, nama_ekskul FROM ekstrakurikuler WHERE status='Aktif' ORDER BY nama_ekskul ASC");
if ($qem) while ($r = mysqli_fetch_assoc($qem)) $ekskul_master[] = $r;

/* Siswa */
$siswa_list = [];
if ($id_kelas > 0) {
    $qs = mysqli_query($koneksi, "SELECT id_siswa, nis, nisn, nama_siswa FROM siswa WHERE status_siswa='Aktif' AND id_kelas = $id_kelas ORDER BY nama_siswa ASC");
    if ($qs) while ($r = mysqli_fetch_assoc($qs)) $siswa_list[] = $r;
}

$pesan = '';
$tipe = '';
$force_sync = isset($_GET['sync_absensi']) && $_GET['sync_absensi'] === '1';

if ($force_sync) {
    $pesan = 'Data ketidakhadiran (Sakit, Izin, Alfa) ditarik ulang dari tabel absensi_siswa. Klik Simpan jika ingin menyimpan hasil sinkron.';
    $tipe = 'success';
}

/* Simpan Ekskul, Prestasi, Absensi Manual, & Catatan Wali Kelas */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan_catatan') {
    if ($id_tahun <= 0 || $id_kelas <= 0) {
        $pesan = 'Pilih Tahun Ajaran dan Kelas terlebih dahulu.';
        $tipe = 'error';
    } else {
        $cat_arr   = $_POST['catatan_wali'] ?? [];
        $p1_arr    = $_POST['prestasi_1'] ?? [];
        $p1k_arr   = $_POST['prestasi_1_ket'] ?? [];
        $p2_arr    = $_POST['prestasi_2'] ?? [];
        $p2k_arr   = $_POST['prestasi_2_ket'] ?? [];
        $kep_arr   = $_POST['keputusan_naik'] ?? [];
        $sakit_arr = $_POST['sakit'] ?? [];
        $izin_arr  = $_POST['izin'] ?? [];
        $alpa_arr  = $_POST['alpa'] ?? [];
        $eks_data  = $_POST['ekskul'] ?? [];

        $st_cat = mysqli_prepare(
            $koneksi,
            "INSERT INTO erapor_catatan (id_siswa, id_kelas, id_tahun_ajaran, catatan_wali, prestasi_1, prestasi_1_ket, prestasi_2, prestasi_2_ket, keputusan_naik, sakit, izin, alpa)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               id_kelas = VALUES(id_kelas),
               catatan_wali = VALUES(catatan_wali),
               prestasi_1 = VALUES(prestasi_1),
               prestasi_1_ket = VALUES(prestasi_1_ket),
               prestasi_2 = VALUES(prestasi_2),
               prestasi_2_ket = VALUES(prestasi_2_ket),
               keputusan_naik = VALUES(keputusan_naik),
               sakit = VALUES(sakit),
               izin = VALUES(izin),
               alpa = VALUES(alpa)"
        );

        $st_del_eks = mysqli_prepare($koneksi, "DELETE FROM erapor_ekskul WHERE id_siswa = ? AND id_tahun_ajaran = ?");
        $st_ins_eks = mysqli_prepare($koneksi, "INSERT INTO erapor_ekskul (id_siswa, id_tahun_ajaran, id_ekskul, nama_ekskul, predikat, keterangan) VALUES (?, ?, ?, ?, ?, ?)");

        $saved = 0;
        foreach ($siswa_list as $sw) {
            $sid = (int)$sw['id_siswa'];
            $cw  = trim((string)($cat_arr[$sid] ?? ''));
            $p1  = trim((string)($p1_arr[$sid] ?? ''));
            $p1k = trim((string)($p1k_arr[$sid] ?? ''));
            $p2  = trim((string)($p2_arr[$sid] ?? ''));
            $p2k = trim((string)($p2k_arr[$sid] ?? ''));
            $kep = trim((string)($kep_arr[$sid] ?? ''));
            $sk  = max(0, (int)($sakit_arr[$sid] ?? 0));
            $iz  = max(0, (int)($izin_arr[$sid] ?? 0));
            $al  = max(0, (int)($alpa_arr[$sid] ?? 0));

            if ($st_cat) {
                mysqli_stmt_bind_param($st_cat, 'iiissssssiii', $sid, $id_kelas, $id_tahun, $cw, $p1, $p1k, $p2, $p2k, $kep, $sk, $iz, $al);
                if (mysqli_stmt_execute($st_cat)) $saved++;
            }

            if ($st_del_eks && $st_ins_eks) {
                mysqli_stmt_bind_param($st_del_eks, 'ii', $sid, $id_tahun);
                mysqli_stmt_execute($st_del_eks);
                $rows_eks = $eks_data[$sid] ?? [];
                foreach ($rows_eks as $ek) {
                    $nama_e = trim((string)($ek['nama'] ?? ''));
                    if ($nama_e === '') continue;
                    $pred_e = trim((string)($ek['predikat'] ?? 'Baik')) ?: 'Baik';
                    $ket_e  = trim((string)($ek['ket'] ?? ''));
                    $id_ref = null;
                    foreach ($ekskul_master as $em) {
                        if (strcasecmp($em['nama_ekskul'], $nama_e) === 0) { $id_ref = (int)$em['id_ekskul']; break; }
                    }
                    mysqli_stmt_bind_param($st_ins_eks, 'iiisss', $sid, $id_tahun, $id_ref, $nama_e, $pred_e, $ket_e);
                    mysqli_stmt_execute($st_ins_eks);
                }
            }
        }
        if ($st_cat) mysqli_stmt_close($st_cat);
        if ($st_del_eks) mysqli_stmt_close($st_del_eks);
        if ($st_ins_eks) mysqli_stmt_close($st_ins_eks);

        $pesan = "Berhasil menyimpan Absensi (Sakit/Izin/Alfa), Ekskul, Prestasi, dan Catatan Wali Kelas untuk $saved siswa.";
        $tipe = 'success';
    }
}

/* Rekap Absensi dari absensi_siswa + data tersimpan di erapor_catatan */
$absen_map = [];
$catatan_map = [];
$ekskul_map = [];

if ($siswa_list && $id_tahun > 0) {
    $ids = implode(',', array_map(fn($x) => (int)$x['id_siswa'], $siswa_list));

    $qa = @mysqli_query(
        $koneksi,
        "SELECT id_siswa, LOWER(status) AS st, COUNT(*) AS jml
         FROM absensi_siswa
         WHERE id_tahun_ajaran = $id_tahun AND id_siswa IN ($ids)
         GROUP BY id_siswa, LOWER(status)"
    );
    if ($qa) {
        while ($r = mysqli_fetch_assoc($qa)) {
            $sid = (int)$r['id_siswa'];
            $st  = trim((string)$r['st']);
            $jml = (int)$r['jml'];
            if (!isset($absen_map[$sid])) $absen_map[$sid] = ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
            if ($st === 'sakit') $absen_map[$sid]['sakit'] += $jml;
            elseif ($st === 'izin') $absen_map[$sid]['izin'] += $jml;
            elseif ($st === 'alpa' || $st === 'alpha') $absen_map[$sid]['alpa'] += $jml;
        }
    }

    $qc = @mysqli_query($koneksi, "SELECT * FROM erapor_catatan WHERE id_tahun_ajaran = $id_tahun AND id_siswa IN ($ids)");
    if ($qc) while ($r = mysqli_fetch_assoc($qc)) $catatan_map[(int)$r['id_siswa']] = $r;

    $qe = @mysqli_query($koneksi, "SELECT * FROM erapor_ekskul WHERE id_tahun_ajaran = $id_tahun AND id_siswa IN ($ids) ORDER BY id_erapor_ekskul ASC");
    if ($qe) while ($r = mysqli_fetch_assoc($qe)) $ekskul_map[(int)$r['id_siswa']][] = $r;
}

/* Nilai final per siswa: pakai erapor_catatan jika sudah pernah disimpan (kecuali klik Refresh/Sinkron Ulang) */
$final_absen = [];
foreach ($siswa_list as $sw) {
    $sid = (int)$sw['id_siswa'];
    $ab_auto = $absen_map[$sid] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
    $cat = $catatan_map[$sid] ?? [];
    if (!$force_sync && isset($cat['sakit']) && $cat['sakit'] !== null) {
        $final_absen[$sid] = [
            'sakit' => (int)$cat['sakit'],
            'izin'  => (int)($cat['izin'] ?? 0),
            'alpa'  => (int)($cat['alpa'] ?? 0),
        ];
    } else {
        $final_absen[$sid] = $ab_auto;
    }
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.ec-wrap { max-width: 1460px; margin: 0 auto; }
.ec-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.ec-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
.ec-head p { margin: 0; font-size: 13.5px; }
.ec-card { padding: 20px; margin-bottom: 16px; }
.ec-filters { display: grid; grid-template-columns: 1fr 1fr auto; gap: 12px; align-items: end; }
.ec-field label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px; }
.ec-fc { width: 100%; height: 42px; padding: 0 12px; font-size: 13.5px; box-sizing: border-box; }
.ec-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 42px; padding: 0 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13.5px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; }
.ec-btn-sync { background: linear-gradient(135deg, #f59e0b, #ea580c); }
.ec-btn-save { background: linear-gradient(135deg, #10b981, #059669); height: 46px; padding: 0 26px; font-size: 14.5px; }
.ec-alert { padding: 13px 16px; border-radius: 16px; margin-bottom: 14px; font-weight: 600; font-size: 13.5px; }
.ec-alert.alert-success { background: #dcfce7; color: #166534; }
.ec-alert.alert-error { background: #ffe4e6; color: #be123c; }
.ec-num-inp { width: 84px; height: 36px; text-align: center; font-weight: 700; font-size: 13.5px; border-radius: 10px !important; padding: 0 6px; }
.ec-student-card { padding: 18px; margin-bottom: 14px; border-radius: 20px; }
.ec-student-top { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; padding-bottom: 12px; margin-bottom: 14px; border-bottom: 1px solid var(--play-row-border, rgba(148,163,184,0.22)); }
.ec-grid-3 { display: grid; grid-template-columns: 1.15fr 1fr 1fr; gap: 14px; }
.ec-inp { width: 100%; height: 38px; padding: 0 10px; border-radius: 11px !important; font-size: 13px; box-sizing: border-box; margin-bottom: 6px; }
.ec-ta { width: 100%; min-height: 76px; padding: 8px 11px; border-radius: 12px; font-family: inherit; font-size: 13px; background: var(--play-input-bg, #fff); border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.3)); color: var(--play-text, #1e293b); box-sizing: border-box; }
@media (max-width: 1020px) { .ec-filters, .ec-grid-3 { grid-template-columns: 1fr; } }
</style>

<main class="main-content">
<div class="ec-wrap">
    <div class="ec-head">
        <div>
            <h1>🏅 Ekskul, Prestasi, Catatan Wali &amp; Absensi Rapor</h1>
            <p>Isi manual Sakit/Izin/Alfa, tarik dari <code>absensi_siswa</code>, atau gunakan Template &amp; Import Excel (<code>.xlsx</code>).</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <?php if ($siswa_list): ?>
                <button type="button" class="ec-btn" id="btnDlCatatanXlsx" style="background:linear-gradient(135deg,#0ea5e9,#0284c7)">📥 Download Template Excel (.xlsx)</button>
            <?php endif; ?>
            <a class="ec-btn ec-btn-sync" href="catatan.php?id_tahun_ajaran=<?= $id_tahun; ?>&amp;id_kelas=<?= $id_kelas; ?>&amp;sync_absensi=1">🔄 Refresh / Sinkron Ulang Absensi</a>
            <a class="ec-btn" href="nilai.php?id_tahun_ajaran=<?= $id_tahun; ?>&amp;id_kelas=<?= $id_kelas; ?>">← Input Nilai</a>
        </div>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="ec-alert <?= $tipe === 'error' ? 'alert-error' : 'alert-success'; ?>"><?= erapor_h($pesan); ?></div>
    <?php endif; ?>

    <!-- Filter -->
    <section class="ec-card glass">
        <form method="get">
            <div class="ec-filters">
                <div class="ec-field">
                    <label>Tahun Ajaran &amp; Semester</label>
                    <select class="ec-fc fc" name="id_tahun_ajaran" onchange="this.form.submit()">
                        <?php foreach ($tahun_list as $t): ?>
                            <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                                <?= erapor_h($t['tahun_ajaran']); ?> — <?= erapor_h($t['semester']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="ec-field">
                    <label>Kelas</label>
                    <select class="ec-fc fc" name="id_kelas" onchange="this.form.submit()">
                        <?php foreach ($kelas_list as $k):
                            $kLabel = (stripos($k['nama_kelas'], 'kelas') === 0 ? '' : 'Kelas ') . $k['nama_kelas'];
                        ?>
                            <option value="<?= (int)$k['id_kelas']; ?>" <?= $id_kelas === (int)$k['id_kelas'] ? 'selected' : ''; ?>>
                                <?= erapor_h($kLabel); ?> (<?= erapor_fase((int)$k['tingkat']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="ec-btn">🔎 Muat Data Siswa</button>
            </div>
        </form>
    </section>

    <?php if ($siswa_list): ?>
    <!-- Import Excel Bar -->
    <section class="ec-card glass" style="padding:14px 18px">
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px">
            <div style="font-size:13px;font-weight:700">📤 Import Cepat dari File Excel (<code>.xlsx</code> / <code>.xls</code>) — isi Sakit, Izin, Alfa, Ekskul, Prestasi &amp; Catatan sekaligus.</div>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <input type="file" id="catatanExcelFile" accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" style="font-size:13px">
                <button type="button" class="ec-btn" id="btnImportCatatanXlsx" style="height:38px">📤 Import Excel (.xlsx)</button>
            </div>
        </div>
    </section>

    <form method="post" id="catatanForm">
        <input type="hidden" name="aksi" value="simpan_catatan">
        <input type="hidden" name="id_tahun_ajaran" value="<?= $id_tahun; ?>">
        <input type="hidden" name="id_kelas" value="<?= $id_kelas; ?>">

        <!-- Ringkasan Ketidakhadiran Editable -->
        <section class="ec-card glass">
            <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px">
                <h2 style="margin:0;font-size:17px">📊 Ringkasan Ketidakhadiran Rapor (Bisa Diedit Manual)</h2>
                <small>Angka di bawah tersimpan ke rapor semester aktif saat klik Simpan.</small>
            </div>
            <div style="overflow-x:auto">
                <table class="dt" id="absenInputTable" style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr>
                            <th style="width:45px">No</th>
                            <th>Nama Siswa</th>
                            <th style="text-align:center">Sakit (Hari)</th>
                            <th style="text-align:center">Izin (Hari)</th>
                            <th style="text-align:center">Tanpa Keterangan / Alfa (Hari)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($siswa_list as $i => $sw):
                            $sid = (int)$sw['id_siswa'];
                            $ab = $final_absen[$sid];
                        ?>
                        <tr data-sid="<?= $sid; ?>" data-nis="<?= erapor_h($sw['nis'] ?: '-'); ?>" data-nama="<?= erapor_h($sw['nama_siswa']); ?>">
                            <td><?= $i + 1; ?></td>
                            <td><strong><?= erapor_h($sw['nama_siswa']); ?></strong> <small>(NIS: <?= erapor_h($sw['nis'] ?: '-'); ?>)</small></td>
                            <td style="text-align:center">
                                <input type="number" min="0" class="ec-num-inp abs-inp" data-kind="sakit" data-sid="<?= $sid; ?>" name="sakit[<?= $sid; ?>]" value="<?= (int)$ab['sakit']; ?>">
                            </td>
                            <td style="text-align:center">
                                <input type="number" min="0" class="ec-num-inp abs-inp" data-kind="izin" data-sid="<?= $sid; ?>" name="izin[<?= $sid; ?>]" value="<?= (int)$ab['izin']; ?>">
                            </td>
                            <td style="text-align:center">
                                <input type="number" min="0" class="ec-num-inp abs-inp" data-kind="alpa" data-sid="<?= $sid; ?>" name="alpa[<?= $sid; ?>]" value="<?= (int)$ab['alpa']; ?>">
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- Kartu Ekskul, Prestasi & Catatan Wali Kelas -->
        <?php foreach ($siswa_list as $i => $sw):
            $sid = (int)$sw['id_siswa'];
            $ab = $final_absen[$sid];
            $cat = $catatan_map[$sid] ?? [];
            $eks = $ekskul_map[$sid] ?? [];
            $ek1 = $eks[0] ?? ['nama_ekskul' => '', 'predikat' => 'Baik', 'keterangan' => ''];
            $ek2 = $eks[1] ?? ['nama_ekskul' => '', 'predikat' => 'Baik', 'keterangan' => ''];
        ?>
        <section class="ec-student-card glass" data-card-sid="<?= $sid; ?>">
            <div class="ec-student-top">
                <div>
                    <strong style="font-size:16px"><?= ($i + 1) . '. ' . erapor_h($sw['nama_siswa']); ?></strong>
                    <div style="font-size:12.5px">NIS: <?= erapor_h($sw['nis'] ?: '-'); ?> · NISN: <?= erapor_h($sw['nisn'] ?: '-'); ?></div>
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    <span class="st-badge sakit" id="badge-sakit-<?= $sid; ?>">Sakit: <?= (int)$ab['sakit']; ?></span>
                    <span class="st-badge izin" id="badge-izin-<?= $sid; ?>">Izin: <?= (int)$ab['izin']; ?></span>
                    <span class="st-badge alpa" id="badge-alpa-<?= $sid; ?>">Alfa: <?= (int)$ab['alpa']; ?></span>
                </div>
            </div>

            <div class="ec-grid-3">
                <div>
                    <label style="font-size:12px;font-weight:700;display:block;margin-bottom:6px">🏅 Ekstrakurikuler (1 &amp; 2)</label>
                    <div style="display:grid;grid-template-columns:1.2fr 0.8fr;gap:6px">
                        <input list="ekskulOpts" class="ec-inp fc" type="text" name="ekskul[<?= $sid; ?>][0][nama]" value="<?= erapor_h($ek1['nama_ekskul']); ?>" placeholder="Ekskul 1 (mis. Pramuka)">
                        <select class="ec-inp fc" name="ekskul[<?= $sid; ?>][0][predikat]">
                            <?php foreach (['Sangat Baik', 'Baik', 'Cukup'] as $pr): ?>
                                <option value="<?= $pr; ?>" <?= ($ek1['predikat'] ?? 'Baik') === $pr ? 'selected' : ''; ?>><?= $pr; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <input class="ec-inp fc" type="text" name="ekskul[<?= $sid; ?>][0][ket]" value="<?= erapor_h($ek1['keterangan']); ?>" placeholder="Keterangan Ekskul 1...">

                    <div style="display:grid;grid-template-columns:1.2fr 0.8fr;gap:6px;margin-top:4px">
                        <input list="ekskulOpts" class="ec-inp fc" type="text" name="ekskul[<?= $sid; ?>][1][nama]" value="<?= erapor_h($ek2['nama_ekskul']); ?>" placeholder="Ekskul 2 (opsional)">
                        <select class="ec-inp fc" name="ekskul[<?= $sid; ?>][1][predikat]">
                            <?php foreach (['Sangat Baik', 'Baik', 'Cukup'] as $pr): ?>
                                <option value="<?= $pr; ?>" <?= ($ek2['predikat'] ?? 'Baik') === $pr ? 'selected' : ''; ?>><?= $pr; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <input class="ec-inp fc" type="text" name="ekskul[<?= $sid; ?>][1][ket]" value="<?= erapor_h($ek2['keterangan']); ?>" placeholder="Keterangan Ekskul 2...">
                </div>

                <div>
                    <label style="font-size:12px;font-weight:700;display:block;margin-bottom:6px">🏆 Prestasi</label>
                    <input class="ec-inp fc" type="text" name="prestasi_1[<?= $sid; ?>]" value="<?= erapor_h($cat['prestasi_1'] ?? ''); ?>" placeholder="Jenis Prestasi 1 (opsional)">
                    <input class="ec-inp fc" type="text" name="prestasi_1_ket[<?= $sid; ?>]" value="<?= erapor_h($cat['prestasi_1_ket'] ?? ''); ?>" placeholder="Keterangan / Juara 1...">
                    <input class="ec-inp fc" type="text" name="prestasi_2[<?= $sid; ?>]" value="<?= erapor_h($cat['prestasi_2'] ?? ''); ?>" placeholder="Jenis Prestasi 2 (opsional)">
                    <input class="ec-inp fc" type="text" name="prestasi_2_ket[<?= $sid; ?>]" value="<?= erapor_h($cat['prestasi_2_ket'] ?? ''); ?>" placeholder="Keterangan / Juara 2...">
                </div>

                <div>
                    <label style="font-size:12px;font-weight:700;display:block;margin-bottom:6px">📝 Catatan Wali Kelas &amp; Keputusan</label>
                    <textarea class="ec-ta" name="catatan_wali[<?= $sid; ?>]" placeholder="Contoh: Terus tingkatkan semangat belajar dan kedisiplinan di sekolah."><?= erapor_h($cat['catatan_wali'] ?? ''); ?></textarea>
                    <input class="ec-inp fc" style="margin-top:6px" type="text" name="keputusan_naik[<?= $sid; ?>]" value="<?= erapor_h($cat['keputusan_naik'] ?? ''); ?>" placeholder="Keputusan (mis. Naik ke Kelas IV / Lulus)">
                </div>
            </div>
        </section>
        <?php endforeach; ?>

        <datalist id="ekskulOpts">
            <?php foreach ($ekskul_master as $em): ?>
                <option value="<?= erapor_h($em['nama_ekskul']); ?>">
            <?php endforeach; ?>
        </datalist>

        <div style="display:flex;justify-content:flex-end;margin:18px 0 28px">
            <button type="submit" class="ec-btn ec-btn-save">💾 Simpan Semua Absensi, Ekskul, Prestasi &amp; Catatan</button>
        </div>
    </form>
    <?php endif; ?>
</div>
</main>

<script src="/absensi_sd/assets/js/xlsx.full.min.js"></script>
<script>
(function () {
    /* Sinkronkan badge di kartu siswa saat angka Sakit/Izin/Alfa diubah */
    document.querySelectorAll('.abs-inp').forEach(function (inp) {
        inp.addEventListener('input', function () {
            const sid = inp.getAttribute('data-sid');
            const kind = inp.getAttribute('data-kind');
            const badge = document.getElementById('badge-' + kind + '-' + sid);
            if (badge) {
                const label = kind === 'sakit' ? 'Sakit' : (kind === 'izin' ? 'Izin' : 'Alfa');
                badge.textContent = label + ': ' + (parseInt(inp.value, 10) || 0);
            }
        });
    });

    const klsName = <?= json_encode((string)($kelas_terpilih['nama_kelas'] ?? 'Kelas')); ?>;
    const semName = <?= json_encode((string)($periode['semester'] ?? 'Semester')); ?>;

    function getVal(name) {
        const el = document.querySelector('[name="' + name + '"]');
        return el ? el.value : '';
    }
    function setVal(name, val) {
        const el = document.querySelector('[name="' + name + '"]');
        if (!el) return;
        el.value = val;
        if (el.classList.contains('abs-inp')) el.dispatchEvent(new Event('input'));
    }

    const dlBtn = document.getElementById('btnDlCatatanXlsx');
    if (dlBtn) {
        dlBtn.addEventListener('click', function () {
            if (typeof XLSX === 'undefined') { alert('Library SheetJS belum termuat.'); return; }
            const hdr = [
                'No', 'NIS', 'Nama Siswa', 'Sakit', 'Izin', 'Alfa',
                'Ekskul 1', 'Predikat/Keterangan Ekskul 1',
                'Ekskul 2', 'Predikat/Keterangan Ekskul 2',
                'Prestasi', 'Catatan Wali Kelas'
            ];
            const aoa = [hdr];
            document.querySelectorAll('#absenInputTable tbody tr').forEach(function (tr, i) {
                const sid  = tr.getAttribute('data-sid');
                const nis  = tr.getAttribute('data-nis');
                const nama = tr.getAttribute('data-nama');

                const ek1Nama = getVal('ekskul[' + sid + '][0][nama]');
                const ek1Pred = getVal('ekskul[' + sid + '][0][predikat]');
                const ek1Ket  = getVal('ekskul[' + sid + '][0][ket]');
                const ek1Gab  = ek1Nama ? (ek1Pred + (ek1Ket ? ' - ' + ek1Ket : '')) : '';

                const ek2Nama = getVal('ekskul[' + sid + '][1][nama]');
                const ek2Pred = getVal('ekskul[' + sid + '][1][predikat]');
                const ek2Ket  = getVal('ekskul[' + sid + '][1][ket]');
                const ek2Gab  = ek2Nama ? (ek2Pred + (ek2Ket ? ' - ' + ek2Ket : '')) : '';

                const p1 = getVal('prestasi_1[' + sid + ']');
                const p1k = getVal('prestasi_1_ket[' + sid + ']');
                const pres = p1 ? (p1 + (p1k ? ' (' + p1k + ')' : '')) : '';

                aoa.push([
                    i + 1,
                    nis,
                    nama,
                    parseInt(getVal('sakit[' + sid + ']'), 10) || 0,
                    parseInt(getVal('izin[' + sid + ']'), 10) || 0,
                    parseInt(getVal('alpa[' + sid + ']'), 10) || 0,
                    ek1Nama,
                    ek1Gab,
                    ek2Nama,
                    ek2Gab,
                    pres,
                    getVal('catatan_wali[' + sid + ']')
                ]);
            });

            const ws = XLSX.utils.aoa_to_sheet(aoa);
            ws['!cols'] = [
                { wch: 5 }, { wch: 14 }, { wch: 28 }, { wch: 8 }, { wch: 8 }, { wch: 8 },
                { wch: 18 }, { wch: 30 }, { wch: 18 }, { wch: 30 }, { wch: 26 }, { wch: 42 }
            ];
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Absensi & Catatan');
            const safeKls = klsName.replace(/[^A-Za-z0-9_-]+/g, '_');
            const safeSem = semName.replace(/[^A-Za-z0-9_-]+/g, '_');
            XLSX.writeFile(wb, 'Template_Absensi_Catatan_' + safeKls + '_' + safeSem + '.xlsx');
            if (window.showAppToast) window.showAppToast('Template Excel Absensi & Catatan berhasil diunduh.', 'success');
        });
    }

    const impBtn = document.getElementById('btnImportCatatanXlsx');
    const impFile = document.getElementById('catatanExcelFile');
    if (impBtn && impFile) {
        impBtn.addEventListener('click', function () {
            if (!impFile.files || !impFile.files[0]) {
                if (window.showAppToast) window.showAppToast('Pilih file Excel (.xlsx / .xls) terlebih dahulu.', 'error');
                return;
            }
            if (typeof XLSX === 'undefined') { alert('Library SheetJS belum termuat.'); return; }
            const reader = new FileReader();
            reader.onload = function (ev) {
                try {
                    const wb = XLSX.read(new Uint8Array(ev.target.result), { type: 'array' });
                    const rows = XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]], { defval: '' });
                    if (!rows.length) {
                        if (window.showAppToast) window.showAppToast('File Excel kosong.', 'error');
                        return;
                    }

                    const byNis = {}, byNama = {};
                    document.querySelectorAll('#absenInputTable tbody tr').forEach(function (tr) {
                        const sid = tr.getAttribute('data-sid');
                        const ns = (tr.getAttribute('data-nis') || '').trim().toLowerCase();
                        const nm = (tr.getAttribute('data-nama') || '').trim().toLowerCase();
                        if (ns && ns !== '-') byNis[ns] = sid;
                        if (nm) byNama[nm] = sid;
                    });

                    function parsePredKet(raw) {
                        const s = String(raw || '').trim();
                        if (!s) return { pred: 'Baik', ket: '' };
                        const parts = s.split(/\s*-\s*/);
                        const first = parts[0].trim();
                        if (['Sangat Baik', 'Baik', 'Cukup'].indexOf(first) !== -1) {
                            return { pred: first, ket: parts.slice(1).join(' - ').trim() };
                        }
                        return { pred: 'Baik', ket: s };
                    }

                    let matched = 0;
                    rows.forEach(function (obj) {
                        const norm = {};
                        Object.keys(obj).forEach(function (k) { norm[String(k).trim().toLowerCase()] = obj[k]; });
                        const nisV = String(norm['nis'] ?? '').trim().toLowerCase();
                        const nmV  = String(norm['nama siswa'] ?? norm['nama'] ?? '').trim().toLowerCase();
                        const sid = (nisV && byNis[nisV]) ? byNis[nisV] : (nmV && byNama[nmV] ? byNama[nmV] : null);
                        if (!sid) return;

                        if (norm['sakit'] !== undefined && norm['sakit'] !== '') setVal('sakit[' + sid + ']', Math.max(0, parseInt(norm['sakit'], 10) || 0));
                        if (norm['izin'] !== undefined && norm['izin'] !== '')   setVal('izin[' + sid + ']', Math.max(0, parseInt(norm['izin'], 10) || 0));
                        if (norm['alfa'] !== undefined && norm['alfa'] !== '')   setVal('alpa[' + sid + ']', Math.max(0, parseInt(norm['alfa'], 10) || 0));
                        else if (norm['alpa'] !== undefined && norm['alpa'] !== '') setVal('alpa[' + sid + ']', Math.max(0, parseInt(norm['alpa'], 10) || 0));

                        if (norm['ekskul 1'] !== undefined) {
                            setVal('ekskul[' + sid + '][0][nama]', String(norm['ekskul 1']).trim());
                            const pk1 = parsePredKet(norm['predikat/keterangan ekskul 1'] ?? norm['keterangan ekskul 1'] ?? '');
                            setVal('ekskul[' + sid + '][0][predikat]', pk1.pred);
                            setVal('ekskul[' + sid + '][0][ket]', pk1.ket);
                        }
                        if (norm['ekskul 2'] !== undefined) {
                            setVal('ekskul[' + sid + '][1][nama]', String(norm['ekskul 2']).trim());
                            const pk2 = parsePredKet(norm['predikat/keterangan ekskul 2'] ?? norm['keterangan ekskul 2'] ?? '');
                            setVal('ekskul[' + sid + '][1][predikat]', pk2.pred);
                            setVal('ekskul[' + sid + '][1][ket]', pk2.ket);
                        }
                        if (norm['prestasi'] !== undefined) {
                            const pv = String(norm['prestasi']).trim();
                            const m = pv.match(/^(.+?)\s*\((.+)\)$/);
                            if (m) { setVal('prestasi_1[' + sid + ']', m[1].trim()); setVal('prestasi_1_ket[' + sid + ']', m[2].trim()); }
                            else { setVal('prestasi_1[' + sid + ']', pv); }
                        }
                        if (norm['catatan wali kelas'] !== undefined) {
                            setVal('catatan_wali[' + sid + ']', String(norm['catatan wali kelas']).trim());
                        }
                        matched++;
                    });

                    if (window.showAppToast) {
                        window.showAppToast(matched + ' siswa dimuat dari Excel! Klik tombol Simpan di bawah untuk menyimpan ke database.', 'success');
                    }
                } catch (err) {
                    if (window.showAppToast) window.showAppToast('Gagal membaca file Excel: ' + err.message, 'error');
                }
            };
            reader.readAsArrayBuffer(impFile.files[0]);
        });
    }
})();
</script>
</body>
</html>
