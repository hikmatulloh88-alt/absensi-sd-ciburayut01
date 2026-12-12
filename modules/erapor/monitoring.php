<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once __DIR__ . "/_bootstrap.php";

$menu_aktif = 'erapor_monitoring';
$page_title = 'Monitoring Progres e-Rapor - ' . (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school') ? (app_current_school($koneksi)['nama_sekolah'] ?? 'SDN Ciburayut 01') : 'SDN Ciburayut 01');

$tahun_list = [];
try {
    $qt = @mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC");
    if ($qt) while ($r = mysqli_fetch_assoc($qt)) $tahun_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/monitoring ta] ' . $e->getMessage());
}

$id_tahun = (int)($_GET['id_tahun_ajaran'] ?? 0);
if ($id_tahun <= 0) {
    $ta_ctx = ta_aktif($koneksi);
    $id_tahun = (int)($ta_ctx['id_tahun_ajaran'] ?? 0);
}
if ($id_tahun <= 0 && $tahun_list) $id_tahun = (int)$tahun_list[0]['id_tahun_ajaran'];

$periode = null;
foreach ($tahun_list as $t) {
    if ((int)$t['id_tahun_ajaran'] === $id_tahun) { $periode = $t; break; }
}

/* Hitung progres per kelas aktif (Kelas 1-6) */
$progress_rows = [];
$tot_lengkap = 0;
$tot_sebagian = 0;
$tot_belum = 0;

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$sch_k  = erapor_school_where('k', $school_id);
$sch_s  = erapor_school_where('s', $school_id);
$sch_m  = erapor_school_where('m', $school_id);
$sch_em = erapor_school_where('em', $school_id);
$sch_en = erapor_school_where('en', $school_id);
$sch_ec = erapor_school_where('ec', $school_id);
$sch_ee = erapor_school_where('ee', $school_id);

try {
$qk = @mysqli_query(
    $koneksi,
    "SELECT k.id_kelas, k.nama_kelas, k.tingkat, g.nama AS nama_wali,
            (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas = k.id_kelas AND s.status_siswa = 'Aktif' AND $sch_s) AS jml_siswa
     FROM kelas k
     LEFT JOIN guru g ON g.id_guru = k.id_wali_kelas
     WHERE k.status = 'Aktif' AND $sch_k
     ORDER BY k.tingkat ASC, k.nama_kelas ASC"
);

if ($qk) {
    $pmeta_mon = ($id_tahun > 0) ? erapor_periode_meta($koneksi, $id_tahun) : ['matching_ids' => []];
    $ta_ids_mon = $id_tahun > 0 ? implode(',', array_map('intval', $pmeta_mon['matching_ids'] ?: [$id_tahun])) : '0';

    while ($k = mysqli_fetch_assoc($qk)) {
        $idk = (int)$k['id_kelas'];
        $tingkat = (int)$k['tingkat'];
        $jml_siswa = (int)$k['jml_siswa'];

        $jml_mapel = 0;
        try {
            $qm = @mysqli_query(
                $koneksi,
                "SELECT COUNT(*) AS jml
                 FROM mata_pelajaran m
                 INNER JOIN erapor_mapel em ON em.id_mapel = m.id_mapel AND em.tingkat = $tingkat AND em.aktif = 1 AND $sch_em
                 WHERE m.status = 'Aktif' AND $sch_m"
            );
            if ($qm && ($rm = mysqli_fetch_assoc($qm))) $jml_mapel = (int)$rm['jml'];
        } catch (Throwable $ignored) {}

        $target = $jml_siswa * $jml_mapel;
        $terisi = 0;
        $terisi_desc = 0;
        $catatan_done = 0;
        $eskul_done = 0;
        if ($id_tahun > 0 && $jml_siswa > 0) {
            try {
                /* Hanya hitung mapel yang benar-benar AKTIF di erapor_mapel kelas tersebut */
                $qn = @mysqli_query(
                    $koneksi,
                    "SELECT COUNT(DISTINCT en.id_siswa, en.id_mapel) AS jml,
                            COUNT(DISTINCT CASE WHEN TRIM(COALESCE(en.deskripsi_final,'')) <> '' THEN CONCAT(en.id_siswa, ':', en.id_mapel) END) AS jml_desc
                     FROM erapor_nilai en
                     INNER JOIN siswa s ON s.id_siswa = en.id_siswa AND s.status_siswa = 'Aktif' AND s.id_kelas = $idk AND $sch_s
                     INNER JOIN erapor_mapel em ON em.id_mapel = en.id_mapel AND em.tingkat = $tingkat AND em.aktif = 1 AND $sch_em
                     INNER JOIN mata_pelajaran m ON m.id_mapel = en.id_mapel AND m.status = 'Aktif' AND $sch_m
                     WHERE en.id_tahun_ajaran IN ($ta_ids_mon) AND $sch_en AND en.nilai_rapor IS NOT NULL"
                );
                if ($qn && ($rn = mysqli_fetch_assoc($qn))) {
                    $terisi = (int)$rn['jml'];
                    $terisi_desc = (int)$rn['jml_desc'];
                }

                $qc = @mysqli_query(
                    $koneksi,
                    "SELECT COUNT(DISTINCT ec.id_siswa) AS jml
                     FROM erapor_catatan ec
                     INNER JOIN siswa s ON s.id_siswa = ec.id_siswa AND s.status_siswa = 'Aktif' AND s.id_kelas = $idk AND $sch_s
                     WHERE ec.id_tahun_ajaran IN ($ta_ids_mon) AND $sch_ec AND TRIM(COALESCE(ec.catatan_wali,'')) <> ''"
                );
                if ($qc && ($rc = mysqli_fetch_assoc($qc))) $catatan_done = (int)$rc['jml'];

                $qe = @mysqli_query(
                    $koneksi,
                    "SELECT COUNT(DISTINCT ee.id_siswa) AS jml
                     FROM erapor_ekskul ee
                     INNER JOIN siswa s ON s.id_siswa = ee.id_siswa AND s.status_siswa = 'Aktif' AND s.id_kelas = $idk AND $sch_s
                     WHERE ee.id_tahun_ajaran IN ($ta_ids_mon) AND $sch_ee AND LOWER(ee.nama_ekskul) LIKE '%pramuka%'"
                );
                if ($qe && ($re = mysqli_fetch_assoc($qe))) $eskul_done = (int)$re['jml'];
            } catch (Throwable $ignored) {}
        }

        $persen = $target > 0 ? min(100, (int)round(($terisi / $target) * 100)) : 0;
        $is_full_all = ($target > 0 && $terisi >= $target && $terisi_desc >= $target && $catatan_done >= $jml_siswa);
        if ($is_full_all) {
            $status_key = 'lengkap';
            $status_label = 'Siap Cetak 100%';
            $tot_lengkap++;
        } elseif ($target > 0 && $terisi >= $target) {
            $status_key = 'sebagian';
            $status_label = 'Nilai Lengkap · Lengkapi Catatan/Desc';
            $tot_sebagian++;
        } elseif ($terisi > 0 || $catatan_done > 0 || $eskul_done > 0) {
            $status_key = 'sebagian';
            $status_label = 'Sebagian Terisi';
            $tot_sebagian++;
        } else {
            $status_key = 'belum';
            $status_label = 'Belum Diisi';
            $tot_belum++;
        }

        $progress_rows[] = [
            'id_kelas' => $idk,
            'nama_kelas' => $k['nama_kelas'],
            'tingkat' => $tingkat,
            'nama_wali' => $k['nama_wali'] ?: 'Belum ditentukan',
            'jml_siswa' => $jml_siswa,
            'jml_mapel' => $jml_mapel,
            'terisi' => $terisi,
            'target' => $target,
            'terisi_desc' => $terisi_desc,
            'catatan_done' => $catatan_done,
            'eskul_done' => $eskul_done,
            'persen' => $persen,
            'status_key' => $status_key,
            'status_label' => $status_label,
        ];
    }
}
} catch (Throwable $e) {
    error_log('[erapor/monitoring] ' . $e->getMessage());
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.mon-wrap { max-width: 1320px; margin: 0 auto; }
.mon-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.mon-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
.mon-head p { margin: 0; font-size: 13.5px; }
.mon-card { padding: 20px; margin-bottom: 16px; }
.mon-summary { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-bottom: 18px; }
.mon-stat { padding: 18px; border-radius: 20px; }
.mon-stat strong { font-size: 28px; font-weight: 800; display: block; }
.mon-bar-bg { width: 100%; height: 10px; border-radius: 999px; background: rgba(148, 163, 184, 0.25); overflow: hidden; margin-top: 6px; }
.mon-bar-fill { height: 100%; border-radius: 999px; transition: width 0.35s ease; }
.mon-bar-fill.lengkap { background: linear-gradient(90deg, #10b981, #059669); }
.mon-bar-fill.sebagian { background: linear-gradient(90deg, #f59e0b, #fbbf24); }
.mon-bar-fill.belum { background: linear-gradient(90deg, #f43f5e, #fb7185); }
.mon-btn-sm { display: inline-flex; align-items: center; gap: 4px; padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 700; text-decoration: none; }
.mon-btn-nilai { background: #e0f2fe; color: #0369a1; }
.mon-btn-leger { background: #ede9fe; color: #6d28d9; }
.mon-btn-cetak { background: #dcfce7; color: #047857; }
html[data-theme="cyber"] .mon-btn-nilai, html[data-ui-theme="cyber"] .mon-btn-nilai,
html[data-theme="neon"] .mon-btn-nilai, html[data-ui-theme="neon"] .mon-btn-nilai { background: rgba(14, 165, 233, 0.22); color: #7dd3fc; border: 1px solid rgba(56, 189, 248, 0.35); }
html[data-theme="cyber"] .mon-btn-leger, html[data-ui-theme="cyber"] .mon-btn-leger,
html[data-theme="neon"] .mon-btn-leger, html[data-ui-theme="neon"] .mon-btn-leger { background: rgba(139, 92, 246, 0.22); color: #ddd6fe; border: 1px solid rgba(167, 139, 250, 0.35); }
html[data-theme="cyber"] .mon-btn-cetak, html[data-ui-theme="cyber"] .mon-btn-cetak,
html[data-theme="neon"] .mon-btn-cetak, html[data-ui-theme="neon"] .mon-btn-cetak { background: rgba(16, 185, 129, 0.22); color: #6ee7b7; border: 1px solid rgba(52, 211, 153, 0.35); }
@media (max-width: 760px) { .mon-summary { grid-template-columns: 1fr; } }
</style>

<main class="main-content">
<div class="mon-wrap">
    <div class="mon-head">
        <div>
            <h1>📊 Monitoring Progres Pengisian e-Rapor</h1>
            <p>Pantau kelengkapan nilai seluruh kelas (Kelas 1 s.d. 6) pada semester aktif.</p>
        </div>
        <form method="get" style="display:flex;gap:8px;align-items:center">
            <select class="fc" name="id_tahun_ajaran" onchange="this.form.submit()" style="height:42px;padding:0 14px">
                <?php foreach ($tahun_list as $t): ?>
                    <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                        <?= erapor_h($t['tahun_ajaran']); ?> — <?= erapor_h($t['semester']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <div class="mon-summary">
        <div class="mon-stat glass" style="border-top:4px solid #10b981">
            <span>Kelas Lengkap (100%)</span>
            <strong><?= $tot_lengkap; ?> Kelas</strong>
        </div>
        <div class="mon-stat glass" style="border-top:4px solid #f59e0b">
            <span>Sebagian Terisi</span>
            <strong><?= $tot_sebagian; ?> Kelas</strong>
        </div>
        <div class="mon-stat glass" style="border-top:4px solid #f43f5e">
            <span>Belum Diisi (0%)</span>
            <strong><?= $tot_belum; ?> Kelas</strong>
        </div>
    </div>

    <section class="mon-card glass">
        <div style="overflow-x:auto">
            <table class="dt" style="width:100%;border-collapse:collapse;min-width:860px">
                <thead>
                    <tr>
                        <th>Kelas</th>
                        <th>Fase</th>
                        <th>Wali Kelas</th>
                        <th style="text-align:center">Siswa</th>
                        <th style="text-align:center">Mapel</th>
                        <th style="min-width:210px">Progres Input Nilai</th>
                        <th style="text-align:center">Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($progress_rows): foreach ($progress_rows as $pr):
                        $badgeCls = $pr['status_key'] === 'lengkap' ? 'terlambat' : ($pr['status_key'] === 'sebagian' ? 'izin' : 'alpa');
                    ?>
                    <tr>
                        <td><strong>Kelas <?= erapor_h($pr['nama_kelas']); ?></strong></td>
                        <td><?= erapor_h(erapor_fase($pr['tingkat'])); ?></td>
                        <td><?= erapor_h($pr['nama_wali']); ?></td>
                        <td style="text-align:center"><?= $pr['jml_siswa']; ?></td>
                        <td style="text-align:center"><?= $pr['jml_mapel']; ?></td>
                        <td>
                            <div style="display:flex;justify-content:space-between;font-size:12px;font-weight:700">
                                <span><?= $pr['terisi']; ?> / <?= $pr['target']; ?> nilai</span>
                                <span><?= $pr['persen']; ?>%</span>
                            </div>
                            <div class="mon-bar-bg">
                                <div class="mon-bar-fill <?= $pr['status_key']; ?>" style="width:<?= $pr['persen']; ?>%"></div>
                            </div>
                            <div style="margin-top:5px;font-size:11px;opacity:0.82">
                                Deskripsi: <?= $pr['terisi_desc']; ?>/<?= $pr['target']; ?> · Catatan Wali: <?= $pr['catatan_done']; ?>/<?= $pr['jml_siswa']; ?> · Eskul: <?= $pr['eskul_done']; ?>/<?= $pr['jml_siswa']; ?>
                            </div>
                        </td>
                        <td style="text-align:center"><span class="st-badge <?= $badgeCls; ?>"><?= $pr['status_label']; ?></span></td>
                        <td>
                            <div style="display:flex;gap:6px;flex-wrap:wrap">
                                <a class="mon-btn-sm mon-btn-nilai" href="nilai.php?id_tahun_ajaran=<?= $id_tahun; ?>&amp;id_kelas=<?= $pr['id_kelas']; ?>">📝 Nilai</a>
                                <a class="mon-btn-sm mon-btn-leger" href="leger.php?id_tahun_ajaran=<?= $id_tahun; ?>&amp;id_kelas=<?= $pr['id_kelas']; ?>">📑 Leger</a>
                                <a class="mon-btn-sm mon-btn-cetak" href="cetak.php?id_tahun_ajaran=<?= $id_tahun; ?>&amp;id_kelas=<?= $pr['id_kelas']; ?>">🖨️ Cetak</a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="8" style="text-align:center;padding:24px">Belum ada kelas aktif.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
</main>
</body>
</html>
