<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/guru_access.php";
require_once "../../includes/ui_helper.php";
require_once __DIR__ . "/_bootstrap.php";
if (isset($koneksi) && $koneksi instanceof mysqli && function_exists('erapor_wajib_wali_atau_admin')) erapor_wajib_wali_atau_admin($koneksi);

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school')) ? app_current_school($koneksi) : [];
$nama_sekolah_lg = trim((string)($school_ctx['nama_sekolah'] ?? 'SDN Ciburayut 01'));
$menu_aktif = 'erapor_leger';
$page_title = 'Leger Nilai Kelas (e-Rapor) - ' . $nama_sekolah_lg;

/* Tahun ajaran */
$tahun_list = [];
try {
    $qt = @mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC");
    if ($qt) while ($r = mysqli_fetch_assoc($qt)) $tahun_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/leger tahun_ajaran] ' . $e->getMessage());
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
$setting = erapor_get_setting($koneksi, $id_tahun);

/* Kelas */
$kelas_list = [];
try {
    $qk = @mysqli_query(
        $koneksi,
        "SELECT k.id_kelas, k.nama_kelas, k.tingkat, g.nama AS nama_wali, g.nip AS nip_wali
         FROM kelas k
         LEFT JOIN guru g ON g.id_guru = k.id_wali_kelas
         WHERE k.status='Aktif' AND (k.school_id = $school_id OR k.school_id IS NULL OR k.school_id = 0)" . guru_scope_sql($koneksi, 'k', 'id_kelas') . "
         ORDER BY k.tingkat ASC, k.nama_kelas ASC"
    );
    if ($qk) while ($r = mysqli_fetch_assoc($qk)) $kelas_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/leger kelas] ' . $e->getMessage());
}

$id_kelas = (int)($_GET['id_kelas'] ?? 0);
if ($id_kelas <= 0 && $kelas_list) $id_kelas = (int)$kelas_list[0]['id_kelas'];
if ($id_kelas > 0) guru_wajib_kelas($koneksi, $id_kelas);

$kelas_terpilih = null;
foreach ($kelas_list as $k) {
    if ((int)$k['id_kelas'] === $id_kelas) { $kelas_terpilih = $k; break; }
}
$tingkat = (int)($kelas_terpilih['tingkat'] ?? 1);
if ($tingkat < 1 || $tingkat > 6) $tingkat = 1;

$_lg_sch_id = function_exists('current_school_id') ? current_school_id() : 1;
/* Mapel aktif (hanya yang aktif di erapor_mapel kelas tersebut) */
$mapel_list = [];
try {
    $qm = @mysqli_query(
        $koneksi,
        "SELECT m.id_mapel, m.kode_mapel, m.nama_mapel
         FROM mata_pelajaran m
         INNER JOIN erapor_mapel em ON em.id_mapel = m.id_mapel AND em.tingkat = $tingkat AND em.aktif = 1 AND (em.school_id = $_lg_sch_id OR em.school_id IS NULL OR em.school_id = 0)
         WHERE m.status = 'Aktif' AND (m.school_id = $_lg_sch_id OR m.school_id IS NULL OR m.school_id = 0)
         ORDER BY em.urutan ASC, m.nama_mapel ASC"
    );
    if ($qm) while ($r = mysqli_fetch_assoc($qm)) $mapel_list[] = $r;
} catch (Throwable $e) {
    error_log('[erapor/leger mapel] ' . $e->getMessage());
}

/* Siswa */
$siswa_list = [];
if ($id_kelas > 0) {
    try {
        $qs = @mysqli_query($koneksi, "SELECT id_siswa, nis, nisn, nama_siswa FROM siswa WHERE status_siswa='Aktif' AND (school_id = $_lg_sch_id OR school_id IS NULL OR school_id = 0) AND id_kelas = $id_kelas ORDER BY nama_siswa ASC");
        if ($qs) while ($r = mysqli_fetch_assoc($qs)) $siswa_list[] = $r;
    } catch (Throwable $e) {
        error_log('[erapor/leger siswa] ' . $e->getMessage());
    }
}

/* Muat Nilai + Absensi */
$er_nilai = [];
$lg_nilai = [];
$abs_map = [];
$cat_abs_map = [];

if ($siswa_list && $id_tahun > 0) {
    $ids_arr = array_map(fn($x) => (int)$x['id_siswa'], $siswa_list);
    $ids = implode(',', $ids_arr);
    $pmeta_lg = erapor_periode_meta($koneksi, $id_tahun);
    $ta_ids_lg = implode(',', array_map('intval', $pmeta_lg['matching_ids'] ?: [$id_tahun]));

    $loaded_nilai = erapor_load_nilai_index($koneksi, $_lg_sch_id, $id_tahun, $ids_arr, $mapel_list);
    $er_nilai = $loaded_nilai['erapor'] ?? [];
    $lg_nilai = $loaded_nilai['legacy'] ?? [];

    try {
        $qc = @mysqli_query($koneksi, "SELECT id_siswa, sakit, izin, alpa FROM erapor_catatan WHERE (school_id = $_lg_sch_id OR school_id IS NULL OR school_id = 0) AND id_tahun_ajaran IN ($ta_ids_lg) AND id_siswa IN ($ids) ORDER BY (school_id = $_lg_sch_id) DESC, (id_tahun_ajaran = $id_tahun) DESC");
        if ($qc) while ($r = mysqli_fetch_assoc($qc)) {
            if (!isset($cat_abs_map[(int)$r['id_siswa']])) $cat_abs_map[(int)$r['id_siswa']] = $r;
        }
    } catch (Throwable $e) {}

    try {
        $qa = @mysqli_query($koneksi, "SELECT id_siswa, LOWER(status) AS st, COUNT(*) AS jml FROM absensi_siswa WHERE (school_id = $_lg_sch_id OR school_id IS NULL OR school_id = 0) AND id_tahun_ajaran IN ($ta_ids_lg) AND id_siswa IN ($ids) GROUP BY id_siswa, LOWER(status)");
        if ($qa) {
            while ($r = mysqli_fetch_assoc($qa)) {
                $sid = (int)$r['id_siswa'];
                $st  = trim((string)$r['st']);
                $jml = (int)$r['jml'];
                if (!isset($abs_map[$sid])) $abs_map[$sid] = ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
                if ($st === 'sakit') $abs_map[$sid]['sakit'] += $jml;
                elseif ($st === 'izin') $abs_map[$sid]['izin'] += $jml;
                elseif ($st === 'alpa' || $st === 'alpha') $abs_map[$sid]['alpa'] += $jml;
            }
        }
    } catch (Throwable $e) {}
}

/* Susun baris leger */
$leger_rows = [];
foreach ($siswa_list as $sw) {
    $sid = (int)$sw['id_siswa'];
    $scores = [];
    $vals = [];
    foreach ($mapel_list as $m) {
        $mid = (int)$m['id_mapel'];
        $er_row = $er_nilai[$sid][$mid] ?? null;
        $lg_row = $lg_nilai[$sid][$mid] ?? null;
        $raw = null;
        if (is_array($er_row) && $er_row['nilai_rapor'] !== null && $er_row['nilai_rapor'] !== '') {
            $raw = $er_row['nilai_rapor'];
        } elseif (is_array($lg_row)) {
            $raw_lg = $lg_row['nilai_rapor'] ?? $lg_row['nilai_akhir'] ?? null;
            if ($raw_lg !== null && $raw_lg !== '' && is_numeric($raw_lg) && (float)$raw_lg > 0) {
                $raw = $raw_lg;
            }
        }
        if ($raw !== null && is_numeric($raw)) {
            $num = (int)round((float)$raw);
            $scores[$mid] = $num;
            $vals[] = $num;
        } else {
            $scores[$mid] = null;
        }
    }
    $jumlah = $vals ? array_sum($vals) : 0;
    $rata = $vals ? round($jumlah / count($vals), 2) : 0;
    $ca = $cat_abs_map[$sid] ?? [];
    if (isset($ca['sakit']) && $ca['sakit'] !== null) {
        $ab = ['sakit' => (int)$ca['sakit'], 'izin' => (int)($ca['izin'] ?? 0), 'alpa' => (int)($ca['alpa'] ?? 0)];
    } else {
        $ab = $abs_map[$sid] ?? ['sakit' => 0, 'izin' => 0, 'alpa' => 0];
    }
    $leger_rows[] = [
        'siswa' => $sw,
        'scores' => $scores,
        'jumlah' => $jumlah,
        'rata' => $rata,
        'ab' => $ab,
    ];
}

/* Export Excel / CSV */
if (($_GET['export'] ?? '') === 'csv') {
    $kls_slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($kelas_terpilih['nama_kelas'] ?? 'kelas'));
    $fname = 'leger_erapor_' . $kls_slug . '_' . date('Ymd') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");

    $hdr = ['No', 'NIS', 'NISN', 'Nama Siswa'];
    foreach ($mapel_list as $m) $hdr[] = $m['nama_mapel'];
    $hdr = array_merge($hdr, ['Jumlah Nilai', 'Rata-Rata', 'Sakit', 'Izin', 'Alfa']);
    fputcsv($out, $hdr);

    foreach ($leger_rows as $i => $lr) {
        $row = [$i + 1, $lr['siswa']['nis'] ?: '-', $lr['siswa']['nisn'] ?: '-', $lr['siswa']['nama_siswa']];
        foreach ($mapel_list as $m) {
            $v = $lr['scores'][(int)$m['id_mapel']];
            $row[] = $v !== null ? $v : '';
        }
        $row[] = $lr['jumlah'];
        $row[] = number_format((float)$lr['rata'], 2, '.', '');
        $row[] = (int)$lr['ab']['sakit'];
        $row[] = (int)$lr['ab']['izin'];
        $row[] = (int)$lr['ab']['alpa'];
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.lg-wrap { max-width: 1480px; margin: 0 auto; }
.lg-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.lg-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
.lg-head p { margin: 0; font-size: 13.5px; }
.lg-panel { padding: 20px; margin-bottom: 16px; }
.lg-filters { display: grid; grid-template-columns: 1fr 1fr auto; gap: 12px; align-items: end; }
.lg-field label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px; }
.lg-fc { width: 100%; height: 42px; padding: 0 12px; font-size: 13.5px; box-sizing: border-box; }
.lg-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 42px; padding: 0 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13.5px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; }
.lg-btn-csv { background: linear-gradient(135deg, #10b981, #059669); }
.lg-btn-print { background: linear-gradient(135deg, #8b5cf6, #ec4899); }
.lg-table-wrap { overflow-x: auto; border-radius: 16px; }
.lg-table { width: 100%; border-collapse: collapse; min-width: 980px; }
.lg-table th, .lg-table td { padding: 9px 7px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.28)); font-size: 12.5px; text-align: center; }
.lg-table th { background: var(--play-th-bg, rgba(219,234,254,0.6)); font-weight: 700; }
.lg-table td.left, .lg-table th.left { text-align: left; }
.lg-print-head { display: none; text-align: center; margin-bottom: 10px; border-bottom: 2px solid #000; padding-bottom: 6px; }
.lg-print-sign { display: none; margin-top: 16px; justify-content: space-between; font-size: 10pt; }
@media screen and (max-width: 760px) { .lg-filters { grid-template-columns: 1fr; } }
@media print {
  @page { size: A4 landscape; margin: 0; }
  html, body { background: #fff !important; color: #000 !important; margin: 0 !important; padding: 0 !important; font-family: 'Times New Roman', Arial, sans-serif !important; }
  .playful-orbs, .sidebar, .no-print, .lg-head, .lg-panel.filter-box, .page-nav-bar, .top-right-tools, .mobile-menu-toggle, .app-toast-wrap { display: none !important; }
  .main-content { margin: 0 !important; padding: 0 !important; background: #fff !important; }
  .lg-wrap { max-width: none !important; margin: 0 !important; }
  .lg-panel { background: #fff !important; border: 0 !important; box-shadow: none !important; padding: 10mm 11mm !important; margin: 0 !important; backdrop-filter: none !important; color: #000 !important; }
  .lg-table-wrap { overflow: visible !important; border-radius: 0 !important; }
  .lg-print-head { display: block !important; color: #000 !important; border-bottom: 2px solid #000 !important; }
  .lg-print-sign { display: flex !important; color: #000 !important; break-inside: avoid !important; page-break-inside: avoid !important; margin-top: 14px !important; }
  .lg-table { min-width: 0 !important; width: 100% !important; border-collapse: collapse !important; }
  .lg-table thead { display: table-header-group !important; }
  .lg-table tr { break-inside: avoid !important; page-break-inside: avoid !important; }
  .lg-table th, .lg-table td { border: 1px solid #000 !important; color: #000 !important; background: #fff !important; font-size: 8.5pt !important; padding: 3.5px 4px !important; }
  .lg-table th { background: #f1f5f9 !important; font-weight: 700 !important; }
  .st-badge { background: transparent !important; border: 0 !important; color: #000 !important; padding: 0 !important; font-weight: 400 !important; }
}
</style>

<main class="main-content">
<div class="lg-wrap">
    <div class="lg-head no-print">
        <div>
            <h1>📑 Leger Nilai Kelas (e-Rapor Kurikulum Merdeka)</h1>
            <p>Rekap nilai rapor seluruh mata pelajaran, jumlah, rata-rata, dan ketidakhadiran dalam satu tabel.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="lg-btn lg-btn-csv" id="btnExportLegerXlsx">📥 Export Leger Excel (.xlsx)</button>
            <button type="button" class="lg-btn lg-btn-print" onclick="window.print()">🖨️ Cetak Leger (Landscape)</button>
        </div>
    </div>

    <section class="lg-panel glass filter-box no-print">
        <form method="get">
            <div class="lg-filters">
                <div class="lg-field">
                    <label>Tahun Ajaran / Semester</label>
                    <select class="lg-fc fc" name="id_tahun_ajaran" onchange="this.form.submit()">
                        <?php foreach ($tahun_list as $t): ?>
                            <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                                <?= erapor_h($t['tahun_ajaran']); ?> — <?= erapor_h($t['semester']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="lg-field">
                    <label>Kelas</label>
                    <select class="lg-fc fc" name="id_kelas" onchange="this.form.submit()">
                        <?php foreach ($kelas_list as $k):
                            $kLabel = sicibu_format_kelas((string)$k['nama_kelas']);
                        ?>
                            <option value="<?= (int)$k['id_kelas']; ?>" <?= $id_kelas === (int)$k['id_kelas'] ? 'selected' : ''; ?>>
                                <?= erapor_h($kLabel); ?> (<?= erapor_fase((int)$k['tingkat']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="lg-btn">🔎 Tampilkan Leger</button>
            </div>
        </form>
    </section>

    <section class="lg-panel glass">
        <div class="lg-print-head">
            <strong style="font-size:13pt">LEGER NILAI RAPOR KURIKULUM MERDEKA — <?= erapor_h(strtoupper($nama_sekolah_lg)); ?></strong><br>
            <span style="font-size:10pt">
                <?= erapor_h(sicibu_format_kelas((string)($kelas_terpilih['nama_kelas'] ?? '-'))); ?> (<?= erapor_h(erapor_fase($tingkat)); ?>) ·
                Tahun Pelajaran: <?= erapor_h(($periode['tahun_ajaran'] ?? '-') . ' / ' . ($periode['semester'] ?? '-')); ?>
            </span>
        </div>

        <div class="lg-table-wrap">
            <table class="lg-table">
                <thead>
                    <tr>
                        <th rowspan="2" style="width:32px">No</th>
                        <th rowspan="2" style="width:92px">NIS</th>
                        <th rowspan="2" class="left" style="min-width:170px">Nama Siswa</th>
                        <th colspan="<?= max(1, count($mapel_list)); ?>">Nilai Mata Pelajaran</th>
                        <th rowspan="2" style="width:62px">Jumlah</th>
                        <th rowspan="2" style="width:62px">Rata-Rata</th>
                        <th colspan="3">Absensi</th>
                    </tr>
                    <tr>
                        <?php if ($mapel_list): foreach ($mapel_list as $m): ?>
                            <th title="<?= erapor_h($m['nama_mapel']); ?>" style="min-width:56px;font-size:11px">
                                <?= erapor_h($m['kode_mapel'] ?: mb_substr($m['nama_mapel'], 0, 6)); ?>
                            </th>
                        <?php endforeach; else: ?>
                            <th>-</th>
                        <?php endif; ?>
                        <th style="width:38px">S</th>
                        <th style="width:38px">I</th>
                        <th style="width:38px">A</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($leger_rows): foreach ($leger_rows as $i => $lr): ?>
                        <tr>
                            <td><?= $i + 1; ?></td>
                            <td><?= erapor_h($lr['siswa']['nis'] ?: '-'); ?></td>
                            <td class="left"><strong><?= erapor_h($lr['siswa']['nama_siswa']); ?></strong></td>
                            <?php if ($mapel_list): foreach ($mapel_list as $m):
                                $v = $lr['scores'][(int)$m['id_mapel']];
                            ?>
                                <td><?= $v !== null ? $v : '-'; ?></td>
                            <?php endforeach; else: ?>
                                <td>-</td>
                            <?php endif; ?>
                            <td><strong><?= (int)$lr['jumlah']; ?></strong></td>
                            <td><strong><?= number_format((float)$lr['rata'], 1); ?></strong></td>
                            <td><span class="st-badge sakit"><?= (int)$lr['ab']['sakit']; ?></span></td>
                            <td><span class="st-badge izin"><?= (int)$lr['ab']['izin']; ?></span></td>
                            <td><span class="st-badge alpa"><?= (int)$lr['ab']['alpa']; ?></span></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="<?= count($mapel_list) + 9; ?>" style="padding:26px">Belum ada siswa aktif pada kelas ini.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="lg-print-sign">
            <div>
                Mengetahui,<br>
                Kepala <?= erapor_h($nama_sekolah_lg); ?>,<br><br><br>
                <strong><u><?= erapor_h(sicibu_format_nama_gelar((string)$setting['kepala_sekolah'])); ?></u></strong><br>
                NIP. <?= erapor_h($setting['nip_kepala']); ?>
            </div>
            <div>
                <?= erapor_h($setting['tempat_cetak']); ?>, <?= erapor_h(date('d-m-Y', strtotime((string)($setting['tanggal_rapor'] ?? '')) ?: time())); ?><br>
                Wali <?= erapor_h(sicibu_format_kelas((string)($kelas_terpilih['nama_kelas'] ?? ''))); ?>,<br><br><br>
                <strong><u><?= erapor_h(sicibu_format_nama_gelar(trim((string)($kelas_terpilih['nama_wali'] ?? ''))) ?: '____________________________'); ?></u></strong><br>
                NIP. <?= erapor_h(trim((string)($kelas_terpilih['nip_wali'] ?? '')) ?: '__________________________'); ?>
            </div>
        </div>
    </section>
</div>
</main>
<script src="/absensi_sd/assets/js/xlsx.full.min.js"></script>
<script>
(function () {
    const btn = document.getElementById('btnExportLegerXlsx');
    if (!btn) return;
    btn.addEventListener('click', function () {
        if (typeof XLSX === 'undefined') {
            alert('Library SheetJS belum termuat.');
            return;
        }
        const mapelNames = <?= json_encode(array_map(fn($m) => (string)$m['nama_mapel'], $mapel_list)); ?>;
        const klsName = <?= json_encode((string)($kelas_terpilih['nama_kelas'] ?? 'Kelas')); ?>;
        const rowsData = <?= json_encode(array_map(function ($lr, $i) use ($mapel_list) {
            $r = [$i + 1, $lr['siswa']['nis'] ?: '-', $lr['siswa']['nisn'] ?: '-', $lr['siswa']['nama_siswa']];
            foreach ($mapel_list as $m) {
                $v = $lr['scores'][(int)$m['id_mapel']];
                $r[] = $v !== null ? $v : '';
            }
            $r[] = (int)$lr['jumlah'];
            $r[] = (float)$lr['rata'];
            $r[] = (int)$lr['ab']['sakit'];
            $r[] = (int)$lr['ab']['izin'];
            $r[] = (int)$lr['ab']['alpa'];
            return $r;
        }, $leger_rows, array_keys($leger_rows))); ?>;

        const hdr = ['No', 'NIS', 'NISN', 'Nama Siswa'].concat(mapelNames).concat(['Jumlah Nilai', 'Rata-Rata', 'Sakit', 'Izin', 'Alfa']);
        const aoa = [hdr].concat(rowsData);
        const ws = XLSX.utils.aoa_to_sheet(aoa);
        const cols = [{ wch: 5 }, { wch: 14 }, { wch: 14 }, { wch: 28 }];
        mapelNames.forEach(function (nm) { cols.push({ wch: Math.max(12, Math.min(22, nm.length + 2)) }); });
        cols.push({ wch: 13 }, { wch: 11 }, { wch: 8 }, { wch: 8 }, { wch: 8 });
        ws['!cols'] = cols;

        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, 'Leger Nilai');
        const safeKls = klsName.replace(/[^A-Za-z0-9_-]+/g, '_');
        XLSX.writeFile(wb, 'Leger_Nilai_' + safeKls + '.xlsx');
        if (window.showAppToast) {
            window.showAppToast('File Leger Excel (.xlsx) berhasil diunduh.', 'success');
        }
    });
})();
</script>
</body>
</html>
