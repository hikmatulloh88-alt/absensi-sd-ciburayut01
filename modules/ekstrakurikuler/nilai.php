<?php
require_once __DIR__ . '/_init.php';
require_once __DIR__ . '/../erapor/_bootstrap.php';

$halaman_title = 'Input Nilai Ekstrakurikuler';

/* Tahun ajaran */
$tahun_list = [];
try {
    $qt = @mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC");
    if ($qt) while ($r = mysqli_fetch_assoc($qt)) $tahun_list[] = $r;
} catch (Throwable $e) {
}

$id_tahun = (int)($_REQUEST['id_tahun_ajaran'] ?? $ta_id);
if ($id_tahun <= 0 && $tahun_list) $id_tahun = (int)$tahun_list[0]['id_tahun_ajaran'];
$ta_str_snap = '';
$sem_num_snap = 1;
foreach ($tahun_list as $t) {
    if ((int)$t['id_tahun_ajaran'] === $id_tahun) {
        $ta_str_snap = (string)($t['tahun_ajaran'] ?? '');
        $sem_num_snap = stripos((string)($t['semester'] ?? ''), 'genap') !== false ? 2 : 1;
        break;
    }
}

/* Kelas */
$kelas_list = [];
$school_id = current_school_id();
$sch_cond_ek = erapor_school_where('', $school_id);
$pmeta_ek = erapor_periode_meta($koneksi, $id_tahun);
$ta_ids_ek = implode(',', array_map('intval', $pmeta_ek['matching_ids'] ?: [$id_tahun]));
try {
    $qk = @mysqli_query($koneksi, "SELECT id_kelas, nama_kelas, tingkat FROM kelas WHERE status='Aktif' AND $sch_cond_ek ORDER BY tingkat ASC, nama_kelas ASC");
    if ($qk) while ($r = mysqli_fetch_assoc($qk)) $kelas_list[] = $r;
} catch (Throwable $e) {
}

$id_kelas = (int)($_REQUEST['id_kelas'] ?? 0);
$eid = (int)($_REQUEST['id_ekskul'] ?? $eskul_id);
if ($eid <= 0 && $eskul) $eid = (int)$eskul[0]['id_ekskul'];

$eskul_nama = '';
foreach ($eskul as $e) {
    if ((int)$e['id_ekskul'] === $eid) {
        $eskul_nama = function_exists('erapor_normalize_eskul_name')
            ? erapor_normalize_eskul_name((string)$e['nama_ekskul'])
            : (string)$e['nama_ekskul'];
        break;
    }
}
$is_pramuka = stripos($eskul_nama, 'pramuka') !== false;
$pram_setting = ($id_tahun > 0 && function_exists('erapor_get_setting')) ? erapor_get_setting($koneksi, $id_tahun) : [];
$pram_ref_date = trim((string)($pram_setting['tanggal_rapor'] ?? '')) ?: date('Y-m-d');

function esk_default_deskripsi($predikat, $nama_eskul, $tgl_lahir = null, int $tingkat_kelas = 0, ?string $ref_date = null) {
    if (function_exists('erapor_eskul_default_desc')) {
        return erapor_eskul_default_desc((string)$predikat, (string)$nama_eskul, $tgl_lahir !== null ? (string)$tgl_lahir : null, $tingkat_kelas, $ref_date);
    }
    $nama = trim((string)$nama_eskul);
    if ($predikat === 'Sangat Baik') {
        return "Sangat aktif, disiplin, dan menunjukkan penguasaan keterampilan yang sangat baik dalam kegiatan ekstrakurikuler {$nama}.";
    }
    if ($predikat === 'Cukup') {
        return "Cukup aktif mengikuti kegiatan ekstrakurikuler {$nama}, perlu meningkatkan kehadiran dan kedisiplinan latihan.";
    }
    return "Aktif mengikuti latihan dan menunjukkan penguasaan keterampilan yang baik dalam kegiatan ekstrakurikuler {$nama}.";
}

/* Daftar siswa aktif (filter per kelas jika dipilih) */
$where_s = "s.status_siswa = 'Aktif' AND " . erapor_school_where('s', $school_id);
if ($id_kelas > 0) $where_s .= " AND s.id_kelas = $id_kelas";
$siswa_list = [];
try {
    $qs = @mysqli_query(
        $koneksi,
        "SELECT s.id_siswa, s.nis, s.nama_siswa, s.tanggal_lahir, s.id_kelas, k.nama_kelas, k.tingkat AS tingkat_kelas
         FROM siswa s
         LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
         WHERE $where_s
         ORDER BY k.tingkat ASC, k.nama_kelas ASC, s.nama_siswa ASC"
    );
    if ($qs) while ($r = mysqli_fetch_assoc($qs)) $siswa_list[] = $r;
} catch (Throwable $e) {
}

$msg = '';
$err = '';

/* SIMPAN NILAI ESKUL */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan_nilai_eskul') {
    if ($eid <= 0 || $id_tahun <= 0 || $eskul_nama === '') {
        $err = 'Pilih Ekstrakurikuler dan Tahun Ajaran terlebih dahulu.';
    } else {
        $ikut_arr = $_POST['ikut'] ?? [];
        $pred_arr = $_POST['predikat'] ?? [];
        $ket_arr  = $_POST['keterangan'] ?? [];

        $st_del = null;
        $st_ins = null;
        $st_ang = null;
        $st_ang_del = null;
        try {
            mysqli_begin_transaction($koneksi);
            $st_del = mysqli_prepare($koneksi, "DELETE FROM erapor_ekskul WHERE $sch_cond_ek AND id_siswa = ? AND id_tahun_ajaran IN ($ta_ids_ek) AND (id_ekskul = ? OR LOWER(TRIM(nama_ekskul)) = LOWER(TRIM(?)))");
            $st_ins = mysqli_prepare($koneksi, "INSERT INTO erapor_ekskul (school_id, id_siswa, id_tahun_ajaran, id_kelas, tahun_ajaran, tingkat_kelas, semester, id_ekskul, nama_ekskul, predikat, keterangan) VALUES ($school_id, ?, ?, NULLIF(?,0), ?, NULLIF(?,0), ?, ?, ?, ?, ?)");
            $st_ang = mysqli_prepare($koneksi, "INSERT IGNORE INTO ekskul_anggota (school_id, id_ekskul, id_siswa, id_tahun_ajaran, status) VALUES ($school_id, ?, ?, ?, 'Aktif')");
            $st_ang_del = mysqli_prepare($koneksi, "DELETE FROM ekskul_anggota WHERE $sch_cond_ek AND id_ekskul = ? AND id_siswa = ? AND id_tahun_ajaran IN ($ta_ids_ek)");

            $saved = 0;
            $eskNamaBound = mb_substr($eskul_nama, 0, 100);
            foreach ($siswa_list as $sw) {
                $sid = (int)$sw['id_siswa'];
                $s_kls = (int)($sw['id_kelas'] ?? 0);
                $s_tkt = (int)($sw['tingkat_kelas'] ?? 0);
                $is_checked = $is_pramuka || isset($ikut_arr[$sid]);

                if ($st_del) {
                    mysqli_stmt_bind_param($st_del, 'iis', $sid, $eid, $eskNamaBound);
                    mysqli_stmt_execute($st_del);
                }

                if ($is_checked && $st_ins) {
                    $pred = trim((string)($pred_arr[$sid] ?? 'Baik'));
                    if (!in_array($pred, ['Sangat Baik', 'Baik', 'Cukup'], true)) $pred = 'Baik';
                    $ket = trim((string)($ket_arr[$sid] ?? ''));
                    if ($is_pramuka && function_exists('erapor_resolve_eskul_desc')) {
                        $ket = erapor_resolve_eskul_desc($ket, $pred, $eskNamaBound, $sw['tanggal_lahir'] ?? null, $s_tkt, $pram_ref_date);
                    } elseif ($ket === '') {
                        $ket = esk_default_deskripsi($pred, $eskNamaBound, $sw['tanggal_lahir'] ?? null, $s_tkt, $pram_ref_date);
                    }
                    mysqli_stmt_bind_param($st_ins, 'iiisiiisss', $sid, $id_tahun, $s_kls, $ta_str_snap, $s_tkt, $sem_num_snap, $eid, $eskNamaBound, $pred, $ket);
                    if (mysqli_stmt_execute($st_ins)) $saved++;

                    /* Sinkronkan ke tabel ekskul_anggota agar daftar kehadiran & anggota tetap sinkron */
                    if ($st_ang) {
                        mysqli_stmt_bind_param($st_ang, 'iii', $eid, $sid, $id_tahun);
                        mysqli_stmt_execute($st_ang);
                    }
                } elseif (!$is_pramuka && $st_ang_del) {
                    /* Jika di-uncheck, keluarkan juga dari ekskul_anggota periode ini agar tidak muncul ulang saat Sync Eskul */
                    mysqli_stmt_bind_param($st_ang_del, 'ii', $eid, $sid);
                    mysqli_stmt_execute($st_ang_del);
                }
            }
            mysqli_commit($koneksi);
            if ($st_del) mysqli_stmt_close($st_del);
            if ($st_ins) mysqli_stmt_close($st_ins);
            if ($st_ang) mysqli_stmt_close($st_ang);
            if ($st_ang_del) mysqli_stmt_close($st_ang_del);

            $msg = "Berhasil menyimpan nilai eskul $eskNamaBound untuk $saved siswa.";
        } catch (Throwable $e) {
            @mysqli_rollback($koneksi);
            if ($st_del) @mysqli_stmt_close($st_del);
            if ($st_ins) @mysqli_stmt_close($st_ins);
            if ($st_ang) @mysqli_stmt_close($st_ang);
            if ($st_ang_del) @mysqli_stmt_close($st_ang_del);
            error_log('[ekstrakurikuler/nilai simpan] ' . $e->getMessage());
            $err = 'Gagal menyimpan nilai ekstrakurikuler. Silakan coba lagi.';
        }
    }
}

/* Muat nilai eskul tersimpan + anggota terdaftar di ekskul_anggota */
$saved_esk = [];
$anggota_set = [];
if ($eid > 0 && $id_tahun > 0 && $siswa_list) {
    $ids = implode(',', array_map(fn($x) => (int)$x['id_siswa'], $siswa_list));
    try {
        $st_qe = @mysqli_prepare(
            $koneksi,
            "SELECT id_siswa, predikat, keterangan
             FROM erapor_ekskul
             WHERE $sch_cond_ek
               AND id_tahun_ajaran IN ($ta_ids_ek)
               AND id_siswa IN ($ids)
               AND (id_ekskul = ? OR LOWER(TRIM(nama_ekskul)) = LOWER(TRIM(?)))
             ORDER BY (school_id = $school_id) DESC, (id_tahun_ajaran = ?) DESC, id_erapor_ekskul DESC"
        );
        if ($st_qe) {
            mysqli_stmt_bind_param($st_qe, 'isi', $eid, $eskul_nama, $id_tahun);
            mysqli_stmt_execute($st_qe);
            $qe = mysqli_stmt_get_result($st_qe);
            if ($qe) while ($r = mysqli_fetch_assoc($qe)) {
                if (!isset($saved_esk[(int)$r['id_siswa']])) $saved_esk[(int)$r['id_siswa']] = $r;
            }
            mysqli_stmt_close($st_qe);
        }

        $qa = @mysqli_query(
            $koneksi,
            "SELECT id_siswa FROM ekskul_anggota WHERE $sch_cond_ek AND id_ekskul = $eid AND id_tahun_ajaran IN ($ta_ids_ek) AND status = 'Aktif' AND id_siswa IN ($ids)"
        );
        if ($qa) while ($r = mysqli_fetch_assoc($qa)) $anggota_set[(int)$r['id_siswa']] = true;
    } catch (Throwable $e) {
    }
}

esk_layout_start($halaman_title);
?>

<style>
.en-esk-wrap { max-width: 1320px; margin: 0 auto; }
.en-esk-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.en-esk-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
.en-esk-head p { margin: 0; font-size: 13.5px; }
.en-esk-card { padding: 20px; margin-bottom: 16px; }
.en-esk-filters { display: grid; grid-template-columns: 1.2fr 1fr 0.9fr auto; gap: 12px; align-items: end; }
.en-esk-field label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px; }
.en-esk-fc { width: 100%; height: 42px; padding: 0 12px; font-size: 13.5px; box-sizing: border-box; }
.en-esk-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 42px; padding: 0 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13.5px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; }
.en-esk-save { background: linear-gradient(135deg, #10b981, #059669); height: 46px; padding: 0 26px; font-size: 14.5px; }
.en-esk-badge { padding: 11px 14px; border-radius: 14px; font-size: 13px; font-weight: 600; margin-bottom: 14px; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #1d4ed8); }
.en-esk-alert { padding: 13px 16px; border-radius: 16px; margin-bottom: 14px; font-weight: 600; font-size: 13.5px; }
.en-esk-alert.alert-success { background: #dcfce7; color: #166534; }
.en-esk-alert.alert-error { background: #ffe4e6; color: #be123c; }
.en-esk-inp { width: 100%; height: 36px; padding: 0 10px; border-radius: 10px !important; font-size: 13px; box-sizing: border-box; }
.en-pred-group { display: inline-flex; gap: 5px; flex-wrap: nowrap; }
.en-pred-btn { border: 1.5px solid rgba(148, 163, 184, 0.45); background: rgba(255,255,255,0.65); color: #334155; font-size: 11.5px; font-weight: 700; padding: 6px 10px; border-radius: 999px; cursor: pointer; white-space: nowrap; transition: transform 0.15s ease, background 0.15s ease, color 0.15s ease; }
.en-pred-btn:hover { transform: translateY(-1px); }
.en-pred-btn.active[data-pred="Sangat Baik"] { background: #10b981; border-color: #059669; color: #fff; box-shadow: 0 4px 10px rgba(16,185,129,0.28); }
.en-pred-btn.active[data-pred="Baik"] { background: #2563eb; border-color: #1d4ed8; color: #fff; box-shadow: 0 4px 10px rgba(37,99,235,0.28); }
.en-pred-btn.active[data-pred="Cukup"] { background: #f59e0b; border-color: #d97706; color: #fff; box-shadow: 0 4px 10px rgba(245,158,11,0.28); }
.en-bulk-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; padding: 10px 14px; border-radius: 14px; background: rgba(255,255,255,0.45); border: 1px solid rgba(148,163,184,0.28); }
.en-row-dim { opacity: 0.55; }
html[data-theme="dark"] .en-pred-btn,
html[data-theme="neon"] .en-pred-btn:not(.active),
html[data-ui-theme="neon"] .en-pred-btn:not(.active),
html[data-theme="cyber"] .en-pred-btn:not(.active),
html[data-ui-theme="cyber"] .en-pred-btn:not(.active) { background: #0F1E36; color: #F8FAFC; border-color: rgba(0, 229, 255, 0.30); }
html[data-theme="dark"] .en-bulk-bar,
html[data-theme="neon"] .en-bulk-bar,
html[data-ui-theme="neon"] .en-bulk-bar,
html[data-theme="cyber"] .en-bulk-bar,
html[data-ui-theme="cyber"] .en-bulk-bar { background: #0F1E36; border-color: rgba(0, 229, 255, 0.25); }
@media (max-width: 960px) { .en-esk-filters { grid-template-columns: 1fr 1fr; } }
@media (max-width: 560px) { .en-esk-filters { grid-template-columns: 1fr; } }
</style>

<main class="main-content">
<div class="en-esk-wrap">
    <div class="en-esk-head">
        <div>
            <h1>⭐ Input Nilai Ekstrakurikuler</h1>
            <p>Dapat diisi oleh Guru/Pembina Eskul maupun langsung oleh Admin/Operator — otomatis terintegrasi ke Catatan &amp; Cetak e-Rapor.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <?php if (function_exists('erapor_role_type') && in_array(erapor_role_type($koneksi), ['admin', 'wali'], true)): ?>
                <a class="en-esk-btn" style="background:linear-gradient(135deg,#8b5cf6,#6366f1)" href="../erapor/catatan.php?id_tahun_ajaran=<?= $id_tahun; ?><?= $id_kelas > 0 ? '&amp;id_kelas=' . $id_kelas : ''; ?>">📝 Ekskul &amp; Catatan Rapor</a>
            <?php endif; ?>
            <a class="en-esk-btn" href="kehadiran.php?id_ekskul=<?= $eid; ?>">🗓️ Kehadiran Eskul</a>
        </div>
    </div>

    <?php if ($msg): ?><div class="en-esk-alert alert-success"><?= esk_h($msg); ?></div><?php endif; ?>
    <?php if ($err): ?><div class="en-esk-alert alert-error"><?= esk_h($err); ?></div><?php endif; ?>

    <section class="en-esk-card glass">
        <form method="get">
            <div class="en-esk-filters">
                <div class="en-esk-field">
                    <label>Nama Ekstrakurikuler</label>
                    <select class="en-esk-fc fc" name="id_ekskul" onchange="this.form.submit()">
                        <?php foreach ($eskul as $e):
                            $eWajib = stripos($e['nama_ekskul'], 'pramuka') !== false ? ' (Wajib)' : ' (Pilihan)';
                        ?>
                            <option value="<?= (int)$e['id_ekskul']; ?>" <?= $eid === (int)$e['id_ekskul'] ? 'selected' : ''; ?>>
                                <?= esk_h($e['nama_ekskul'] . $eWajib); ?><?= !empty($e['nama_pembina']) ? ' — ' . esk_h($e['nama_pembina']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="en-esk-field">
                    <label>Tahun Ajaran / Semester</label>
                    <select class="en-esk-fc fc" name="id_tahun_ajaran" onchange="this.form.submit()">
                        <?php foreach ($tahun_list as $t): ?>
                            <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                                <?= esk_h($t['tahun_ajaran']); ?> — <?= esk_h($t['semester']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="en-esk-field">
                    <label>Filter Kelas</label>
                    <select class="en-esk-fc fc" name="id_kelas" onchange="this.form.submit()">
                        <option value="0">Semua Kelas</option>
                        <?php foreach ($kelas_list as $k):
                            $kLabel = sicibu_format_kelas((string)$k['nama_kelas']);
                        ?>
                            <option value="<?= (int)$k['id_kelas']; ?>" <?= $id_kelas === (int)$k['id_kelas'] ? 'selected' : ''; ?>>
                                <?= esk_h($kLabel); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="en-esk-btn">🔎 Tampilkan</button>
            </div>
        </form>
    </section>

    <?php if (!$eskul): ?>
        <section class="en-esk-card glass"><p style="margin:0;text-align:center">Belum ada ekstrakurikuler aktif. Buat di menu Kehadiran terlebih dahulu.</p></section>
    <?php elseif (!$siswa_list): ?>
        <section class="en-esk-card glass"><p style="margin:0;text-align:center">Belum ada siswa aktif pada filter kelas ini.</p></section>
    <?php else: ?>
    <section class="en-esk-card glass">
        <?php if ($is_pramuka): ?>
            <div class="en-esk-badge">
                ⛺ <strong>Ekstrakurikuler Wajib (<?= esk_h($eskul_nama); ?>):</strong> Seluruh siswa otomatis menjadi peserta wajib dengan predikat default <em>Baik</em> (dapat diubah per siswa).
            </div>
        <?php else: ?>
            <div class="en-esk-badge" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px">
                <span>🏅 <strong>Ekstrakurikuler Pilihan (<?= esk_h($eskul_nama); ?>):</strong> Centang siswa yang mengikuti eskul ini saja. Siswa yang sudah terdaftar di Kehadiran/Anggota otomatis tercentang.</span>
                <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer;font-weight:700">
                    <input type="checkbox" id="chkAllEskul"> Pilih Semua Siswa
                </label>
            </div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="aksi" value="simpan_nilai_eskul">
            <input type="hidden" name="id_ekskul" value="<?= $eid; ?>">
            <input type="hidden" name="id_tahun_ajaran" value="<?= $id_tahun; ?>">
            <input type="hidden" name="id_kelas" value="<?= $id_kelas; ?>">

            <div class="en-bulk-bar">
                <span style="font-size:12.5px;font-weight:700">⚡ Terapkan Penilaian Massal (isi predikat &amp; deskripsi otomatis untuk siswa <?= $is_pramuka ? 'di kelas ini' : 'yang dicentang'; ?>):</span>
                <div class="en-pred-group">
                    <button type="button" class="en-pred-btn active" data-pred="Sangat Baik" onclick="setBulkPredikat('Sangat Baik')">🌟 Semua Sangat Baik</button>
                    <button type="button" class="en-pred-btn active" data-pred="Baik" onclick="setBulkPredikat('Baik')">👍 Semua Baik</button>
                    <button type="button" class="en-pred-btn active" data-pred="Cukup" onclick="setBulkPredikat('Cukup')">📝 Semua Cukup</button>
                </div>
            </div>

            <div style="overflow-x:auto">
                <table class="dt" style="width:100%;border-collapse:collapse;min-width:880px">
                    <thead>
                        <tr>
                            <th style="width:45px">No</th>
                            <?php if (!$is_pramuka): ?>
                                <th style="width:65px;text-align:center">Ikut</th>
                            <?php endif; ?>
                            <th>Nama Siswa</th>
                            <th style="width:110px">Kelas</th>
                            <th style="width:245px">Pilihan Penilaian</th>
                            <th>Keterangan Capaian (Otomatis / Bisa Diedit)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($siswa_list as $i => $sw):
                            $sid = (int)$sw['id_siswa'];
                            $s_tkt = (int)($sw['tingkat_kelas'] ?? 0);
                            $sv = $saved_esk[$sid] ?? null;
                            $checked = $is_pramuka || $sv !== null || isset($anggota_set[$sid]);
                            $pred = $sv['predikat'] ?? 'Baik';
                            if (!in_array($pred, ['Sangat Baik', 'Baik', 'Cukup'], true)) $pred = 'Baik';
                            $pramInfo = ($is_pramuka && function_exists('erapor_pramuka_tingkat'))
                                ? erapor_pramuka_tingkat($sw['tanggal_lahir'] ?? null, $s_tkt, $pram_ref_date)
                                : null;
                            $pramTingkat = $pramInfo['tingkat'] ?? '';
                            if ($is_pramuka && function_exists('erapor_resolve_eskul_desc')) {
                                $ket = erapor_resolve_eskul_desc($sv['keterangan'] ?? null, $pred, $eskul_nama, $sw['tanggal_lahir'] ?? null, $s_tkt, $pram_ref_date);
                            } else {
                                $ket = $sv['keterangan'] ?? ($checked ? esk_default_deskripsi($pred, $eskul_nama, $sw['tanggal_lahir'] ?? null, $s_tkt, $pram_ref_date) : '');
                            }
                        ?>
                        <tr class="<?= !$checked ? 'en-row-dim' : ''; ?>" data-sid="<?= $sid; ?>"<?= $pramTingkat !== '' ? ' data-pramuka-tingkat="' . esk_h($pramTingkat) . '"' : ''; ?>>
                            <td><?= $i + 1; ?></td>
                            <?php if (!$is_pramuka): ?>
                                <td style="text-align:center">
                                    <input type="checkbox" class="chk-ikut" name="ikut[<?= $sid; ?>]" value="1" <?= $checked ? 'checked' : ''; ?> style="width:18px;height:18px;cursor:pointer">
                                </td>
                            <?php endif; ?>
                            <td>
                                <strong><?= esk_h($sw['nama_siswa']); ?></strong>
                                <div style="font-size:11.5px">
                                    NIS: <?= esk_h($sw['nis'] ?: '-'); ?>
                                    <?php if ($pramInfo): ?>
                                        · <span style="font-weight:700;color:#059669"><?= esk_h($pramInfo['tingkat']); ?><?= $pramInfo['umur'] !== null ? ' (' . (int)$pramInfo['umur'] . ' th)' : ''; ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td><?= esk_h(!empty($sw['nama_kelas']) ? sicibu_format_kelas((string)$sw['nama_kelas']) : '-'); ?></td>
                            <td>
                                <input type="hidden" class="inp-pred" name="predikat[<?= $sid; ?>]" value="<?= esk_h($pred); ?>">
                                <div class="en-pred-group">
                                    <?php foreach (['Sangat Baik', 'Baik', 'Cukup'] as $p): ?>
                                        <button type="button"
                                                class="en-pred-btn <?= $pred === $p ? 'active' : ''; ?>"
                                                data-pred="<?= $p; ?>"
                                                onclick="pilihPredikat(this, <?= $sid; ?>, '<?= $p; ?>')">
                                            <?= $p; ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                            <td>
                                <input class="en-esk-inp fc inp-ket" type="text" name="keterangan[<?= $sid; ?>]" value="<?= esk_h($ket); ?>" placeholder="Pilih predikat untuk mengisi deskripsi otomatis...">
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div style="margin-top:18px;display:flex;justify-content:flex-end">
                <button type="submit" class="en-esk-btn en-esk-save">💾 Simpan Nilai <?= esk_h($eskul_nama); ?></button>
            </div>
        </form>
    </section>
    <?php endif; ?>
</div>
</main>

<script>
const ESKUL_NAMA = <?= json_encode($eskul_nama, JSON_UNESCAPED_UNICODE); ?>;
const IS_PRAMUKA = <?= $is_pramuka ? 'true' : 'false'; ?>;
const PRAMUKA_TEMPLATES = <?= json_encode(function_exists('erapor_pramuka_templates') ? erapor_pramuka_templates() : [], JSON_UNESCAPED_UNICODE); ?>;
const ESKUL_TEMPLATES = {
    'Sangat Baik': 'Sangat aktif, disiplin, dan menunjukkan penguasaan keterampilan yang sangat baik dalam kegiatan ekstrakurikuler ' + ESKUL_NAMA + '.',
    'Baik': 'Aktif mengikuti latihan dan menunjukkan penguasaan keterampilan yang baik dalam kegiatan ekstrakurikuler ' + ESKUL_NAMA + '.',
    'Cukup': 'Cukup aktif mengikuti kegiatan ekstrakurikuler ' + ESKUL_NAMA + ', perlu meningkatkan kehadiran dan kedisiplinan latihan.'
};

function getRowEskulDesc(row, pred) {
    if (IS_PRAMUKA && row) {
        const tkt = row.getAttribute('data-pramuka-tingkat') || '';
        if (tkt && PRAMUKA_TEMPLATES[tkt] && PRAMUKA_TEMPLATES[tkt][pred]) {
            return PRAMUKA_TEMPLATES[tkt][pred];
        }
    }
    return ESKUL_TEMPLATES[pred] || '';
}

function applyRowPredikat(row, pred) {
    if (!row) return;
    const inpPred = row.querySelector('.inp-pred');
    const inpKet  = row.querySelector('.inp-ket');
    if (inpPred) inpPred.value = pred;
    row.querySelectorAll('.en-pred-btn').forEach(function (b) {
        b.classList.toggle('active', b.getAttribute('data-pred') === pred);
    });
    const desc = getRowEskulDesc(row, pred);
    if (inpKet && desc) {
        inpKet.value = desc;
    }
}

function pilihPredikat(btn, sid, pred) {
    const row = btn.closest('tr');
    const chk = row ? row.querySelector('.chk-ikut') : null;
    if (chk && !chk.checked) {
        chk.checked = true;
        row.classList.remove('en-row-dim');
    }
    applyRowPredikat(row, pred);
}

function setBulkPredikat(pred) {
    document.querySelectorAll('tbody tr[data-sid]').forEach(function (row) {
        const chk = row.querySelector('.chk-ikut');
        if (!chk || chk.checked) {
            applyRowPredikat(row, pred);
        }
    });
}

document.querySelectorAll('.chk-ikut').forEach(function (cb) {
    cb.addEventListener('change', function () {
        const row = this.closest('tr');
        if (!row) return;
        row.classList.toggle('en-row-dim', !this.checked);
        if (this.checked) {
            const inpKet  = row.querySelector('.inp-ket');
            const inpPred = row.querySelector('.inp-pred');
            const pred = inpPred ? inpPred.value : 'Baik';
            const desc = getRowEskulDesc(row, pred);
            if (inpKet && inpKet.value.trim() === '' && desc) {
                inpKet.value = desc;
            }
        }
    });
});

document.getElementById('chkAllEskul')?.addEventListener('change', function () {
    const on = this.checked;
    document.querySelectorAll('.chk-ikut').forEach(function (cb) {
        cb.checked = on;
        cb.dispatchEvent(new Event('change'));
    });
});
</script>
<?php esk_layout_end(); ?>
