<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');

require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/guru_access.php";

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU'];
$menu_aktif = 'laporan';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Cetak Rapor';

if (!function_exists('h')) {
    function h($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('erapor_has_table')) {
    function erapor_has_table(mysqli $db, string $table): bool
    {
        try {
            $esc = mysqli_real_escape_string($db, $table);
            $res = @mysqli_query($db, "SHOW TABLES LIKE '$esc'");
            return $res && mysqli_num_rows($res) > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('erapor_columns')) {
    function erapor_columns(mysqli $db, string $table): array
    {
        $cols = [];
        if (!erapor_has_table($db, $table)) {
            return $cols;
        }
        try {
            $safe = str_replace('`', '', $table);
            $res = @mysqli_query($db, "SHOW COLUMNS FROM `$safe`");
            if ($res) {
                while ($c = mysqli_fetch_assoc($res)) {
                    $cols[] = $c['Field'];
                }
            }
        } catch (Throwable $e) {
        }
        return $cols;
    }
}

if (!function_exists('erapor_fase')) {
    function erapor_fase(string $tingkat, string $nama_kelas): string
    {
        $num = (int)preg_replace('/\D+/', '', $tingkat !== '' ? $tingkat : $nama_kelas);
        if ($num >= 1 && $num <= 2) return 'A';
        if ($num >= 3 && $num <= 4) return 'B';
        if ($num >= 5 && $num <= 6) return 'C';
        return '-';
    }
}

function erapor_capaian(float $nilai, string $mapel): string
{
    if ($nilai >= 90) {
        return "Menunjukkan penguasaan materi yang sangat baik pada mata pelajaran $mapel serta mampu menerapkan konsep secara mandiri dan konsisten.";
    }
    if ($nilai >= 80) {
        return "Menunjukkan penguasaan materi yang baik pada mata pelajaran $mapel dalam memahami dan menyelesaikan tugas pembelajaran.";
    }
    if ($nilai >= 70) {
        return "Menunjukkan penguasaan materi yang cukup baik pada mata pelajaran $mapel, dan perlu penguatan pada beberapa kompetensi inti.";
    }
    if ($nilai > 0) {
        return "Perlu bimbingan dan pendampingan lebih lanjut dalam memahami kompetensi dasar pada mata pelajaran $mapel.";
    }
    return '-';
}

function erapor_tanggal_indo(string $ymd): string
{
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    $ts = strtotime($ymd);
    if (!$ts) return $ymd;
    return date('j', $ts) . ' ' . ($bulan[(int)date('n', $ts)] ?? date('F', $ts)) . ' ' . date('Y', $ts);
}

$id_tahun = (int)($_GET['id_tahun_ajaran'] ?? 0);
if ($id_tahun <= 0) {
    $ta_ctx = ta_aktif($koneksi);
    $id_tahun = (int)($ta_ctx['id_tahun_ajaran'] ?? 0);
}
$id_kelas = (int)($_GET['id_kelas'] ?? 0);
if (guru_access_aktif()) {
    if ($id_kelas <= 0) {
        $ids = guru_kelas_ids($koneksi);
        $id_kelas = (int)($ids[0] ?? 0);
    }
    if ($id_kelas > 0) {
        guru_wajib_kelas($koneksi, $id_kelas);
    }
}
$id_siswa_filter = (int)($_GET['id_siswa'] ?? 0);
$tanggal_cetak = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_cetak)) {
    $tanggal_cetak = date('Y-m-d');
}
$kota_cetak = trim((string)($_GET['kota'] ?? ($school_ctx['kabupaten_kota'] ?? 'Bogor')));
if ($kota_cetak === '') {
    $kota_cetak = trim((string)($school_ctx['kabupaten_kota'] ?? 'Bogor')) ?: 'Bogor';
}

/* Info Sekolah */
$sekolah = [
    'nama_sekolah' => strtoupper(trim((string)($school_ctx['nama_sekolah'] ?? 'SDN CIBURAYUT 01'))) ?: 'SDN CIBURAYUT 01',
    'npsn' => trim((string)($school_ctx['npsn'] ?? '-')) ?: '-',
    'alamat' => (function_exists('school_full_address') ? school_full_address($school_ctx) : '') ?: 'Kp. Ciburayut, Kec. Cigombong, Kab. Bogor',
    'kepala_sekolah' => trim((string)($school_ctx['kepala_sekolah'] ?? '')) ?: '____________________________',
    'nip_kepala' => trim((string)($school_ctx['nip_kepala_sekolah'] ?? '')) ?: '__________________________',
];
if (erapor_has_table($koneksi, 'sekolah')) {
    $qs = @mysqli_query($koneksi, "SELECT * FROM sekolah WHERE school_id = $school_id LIMIT 1");
    if ($qs && ($s = mysqli_fetch_assoc($qs))) {
        $sekolah['nama_sekolah'] = trim((string)($s['nama_sekolah'] ?? '')) ?: $sekolah['nama_sekolah'];
        $sekolah['npsn'] = trim((string)($s['npsn'] ?? '')) ?: $sekolah['npsn'];
        $sekolah['alamat'] = trim((string)($s['alamat'] ?? $s['alamat_sekolah'] ?? '')) ?: $sekolah['alamat'];
        $sekolah['kepala_sekolah'] = trim((string)($s['kepala_sekolah'] ?? $s['nama_kepsek'] ?? '')) ?: $sekolah['kepala_sekolah'];
        $sekolah['nip_kepala'] = trim((string)($s['nip_kepala'] ?? $s['nip_kepsek'] ?? '')) ?: $sekolah['nip_kepala'];
    }
}

/* Tahun ajaran */
$tahun = [];
$q = mysqli_query(
    $koneksi,
    "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif
     FROM tahun_ajaran
     ORDER BY aktif DESC, id_tahun_ajaran DESC"
);
if ($q) {
    while ($r = mysqli_fetch_assoc($q)) $tahun[] = $r;
}
if (!$id_tahun && $tahun) {
    $id_tahun = (int)$tahun[0]['id_tahun_ajaran'];
}

/* Kelas */
$kelas = [];
$q = mysqli_query(
    $koneksi,
    "SELECT * FROM kelas
     WHERE school_id = $school_id" . guru_scope_sql($koneksi, 'kelas', 'id_kelas') . "
     ORDER BY tingkat, nama_kelas"
);
if ($q) {
    while ($r = mysqli_fetch_assoc($q)) $kelas[] = $r;
}

/* Periode */
$periode = null;
foreach ($tahun as $t) {
    if ((int)$t['id_tahun_ajaran'] === $id_tahun) {
        $periode = $t;
        break;
    }
}

/* Daftar siswa dropdown (jika kelas dipilih) */
$siswa_options = [];
if ($id_kelas > 0) {
    $qOpt = mysqli_query(
        $koneksi,
        "SELECT id_siswa, nama_siswa, nisn FROM siswa
         WHERE status_siswa = 'Aktif' AND school_id = $school_id AND id_kelas = " . $id_kelas . "
         ORDER BY nama_siswa ASC"
    );
    if ($qOpt) {
        while ($so = mysqli_fetch_assoc($qOpt)) $siswa_options[] = $so;
    }
}

/* Wali kelas dari tabel kelas / guru jika tersedia */
$wali_nama = '____________________________';
$wali_nip = '__________________________';
if ($id_kelas > 0) {
    foreach ($kelas as $kRow) {
        if ((int)$kRow['id_kelas'] === $id_kelas) {
            if (!empty($kRow['wali_kelas'])) $wali_nama = (string)$kRow['wali_kelas'];
            if (!empty($kRow['id_guru']) && erapor_has_table($koneksi, 'guru')) {
                $qg = @mysqli_query($koneksi, "SELECT * FROM guru WHERE id_guru = " . (int)$kRow['id_guru'] . " AND school_id = $school_id LIMIT 1");
                if ($qg && ($g = mysqli_fetch_assoc($qg))) {
                    $wali_nama = trim((string)($g['nama_guru'] ?? $g['nama'] ?? '')) ?: $wali_nama;
                    $wali_nip = trim((string)($g['nip'] ?? '')) ?: $wali_nip;
                }
            }
            break;
        }
    }
}

/* Deteksi kolom deskripsi / capaian di tabel nilai */
$nilai_cols = erapor_columns($koneksi, 'nilai');
$desc_col = null;
foreach (['capaian_kompetensi', 'deskripsi', 'keterangan', 'catatan'] as $cand) {
    if (in_array($cand, $nilai_cols, true)) {
        $desc_col = $cand;
        break;
    }
}
$nilai_akhir_col = in_array('nilai_rapor', $nilai_cols, true) && !in_array('nilai_akhir', $nilai_cols, true)
    ? 'nilai_rapor'
    : (in_array('nilai_akhir', $nilai_cols, true) ? 'nilai_akhir' : null);

/* Deteksi tabel absensi untuk rekap Sakit / Izin / Tanpa Keterangan */
$absensi_table = null;
foreach (['absensi_siswa', 'absensi'] as $cand) {
    if (erapor_has_table($koneksi, $cand)) {
        $absensi_table = $cand;
        break;
    }
}

/* Siswa + nilai */
$rapor = [];

if ($id_tahun > 0 && $id_kelas > 0) {
    $whereSiswa = "s.status_siswa = 'Aktif' AND s.school_id = $school_id AND s.id_kelas = " . $id_kelas;
    if ($id_siswa_filter > 0) {
        $whereSiswa .= " AND s.id_siswa = " . $id_siswa_filter;
    }

    $qS = mysqli_query(
        $koneksi,
        "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, k.nama_kelas, k.tingkat
         FROM siswa s
         LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
         WHERE $whereSiswa
         ORDER BY s.nama_siswa"
    );

    if ($qS) {
        while ($s = mysqli_fetch_assoc($qS)) {
            $sid = (int)$s['id_siswa'];
            $rapor[$sid] = [
                'id_siswa' => $sid,
                'nis' => $s['nis'],
                'nisn' => $s['nisn'],
                'nama_siswa' => $s['nama_siswa'],
                'nama_kelas' => $s['nama_kelas'],
                'tingkat' => (string)($s['tingkat'] ?? ''),
                'nilai' => [],
                'total' => 0,
                'jumlah' => 0,
                'rata' => 0,
                'absen' => ['sakit' => 0, 'izin' => 0, 'alpa' => 0],
            ];
        }
    }

    if ($rapor) {
        $selectDesc = $desc_col ? ", n.`$desc_col` AS deskripsi_db" : ", '' AS deskripsi_db";
        $selectAkhir = $nilai_akhir_col ? "n.`$nilai_akhir_col` AS nilai_akhir" : "0 AS nilai_akhir";
        $qN = mysqli_query(
            $koneksi,
            "SELECT n.id_siswa, $selectAkhir $selectDesc,
                    mp.nama_mapel, mp.kelompok
             FROM nilai n
             INNER JOIN mata_pelajaran mp ON mp.id_mapel = n.id_mapel
             WHERE n.school_id = $school_id
               AND n.id_tahun_ajaran = " . $id_tahun . "
               AND n.id_kelas = " . $id_kelas . "
             ORDER BY mp.kelompok ASC, mp.nama_mapel ASC"
        );

        if ($qN) {
            while ($n = mysqli_fetch_assoc($qN)) {
                $sid = (int)$n['id_siswa'];
                if (!isset($rapor[$sid])) continue;

                $akhir = (float)($n['nilai_akhir'] ?? 0);
                $ket = trim((string)($n['deskripsi_db'] ?? ''));
                if ($ket === '') {
                    $ket = erapor_capaian($akhir, (string)$n['nama_mapel']);
                }

                $rapor[$sid]['nilai'][] = [
                    'mapel' => (string)$n['nama_mapel'],
                    'kelompok' => (string)($n['kelompok'] ?? ''),
                    'akhir' => $akhir,
                    'capaian' => $ket,
                ];
                $rapor[$sid]['total'] += $akhir;
                $rapor[$sid]['jumlah']++;
            }
        }

        if ($absensi_table !== null) {
            $absCols = erapor_columns($koneksi, $absensi_table);
            $idCol = in_array('id_siswa', $absCols, true) ? 'id_siswa' : (in_array('siswa_id', $absCols, true) ? 'siswa_id' : null);
            $stCol = in_array('status', $absCols, true) ? 'status' : (in_array('keterangan', $absCols, true) ? 'keterangan' : null);
            if ($idCol && $stCol) {
                $idList = implode(',', array_keys($rapor));
                $qa = @mysqli_query(
                    $koneksi,
                    "SELECT `$idCol` AS sid, LOWER(`$stCol`) AS st, COUNT(*) AS jml
                     FROM `$absensi_table`
                     WHERE " . (in_array('school_id', $absCols, true) ? "school_id = $school_id AND " : "") . "`$idCol` IN ($idList)
                     GROUP BY `$idCol`, LOWER(`$stCol`)"
                );
                if ($qa) {
                    while ($ar = mysqli_fetch_assoc($qa)) {
                        $sid = (int)$ar['sid'];
                        if (!isset($rapor[$sid])) continue;
                        $st = trim((string)$ar['st']);
                        $jml = (int)$ar['jml'];
                        if ($st === 'sakit' || $st === 's') $rapor[$sid]['absen']['sakit'] += $jml;
                        elseif ($st === 'izin' || $st === 'i') $rapor[$sid]['absen']['izin'] += $jml;
                        elseif (in_array($st, ['alpa', 'alpha', 'a', 'tanpa keterangan'], true)) $rapor[$sid]['absen']['alpa'] += $jml;
                    }
                }
            }
        }

        foreach ($rapor as &$r) {
            $r['rata'] = $r['jumlah'] ? round($r['total'] / $r['jumlah'], 2) : 0;
        }
        unset($r);
    }
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>
<style>
.erapor-page { max-width: 1180px; margin: 0 auto; }
.erapor-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px; margin-bottom: 20px; }
.erapor-head h1 { margin: 0 0 4px; font-size: 26px; font-weight: 800; color: var(--play-text, #1e293b); }
.erapor-head p { margin: 0; color: var(--play-muted, #475569); font-size: 14px; }
.erapor-panel { padding: 20px; margin-bottom: 20px; }
.erapor-filters { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; align-items: end; }
.erapor-filters label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: var(--play-text, #334155); margin-bottom: 6px; }
.erapor-fc { width: 100%; height: 42px; border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.35)); border-radius: 12px; padding: 0 12px; background: var(--play-input-bg, #ffffff); color: var(--play-text, #1e293b); font-size: 13.5px; }
.erapor-fc option { background: var(--play-glass-strong, #ffffff); color: var(--play-text, #1e293b); }
.erapor-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; height: 42px; border: 0; border-radius: 12px; padding: 0 18px; font-weight: 700; font-size: 13.5px; cursor: pointer; text-decoration: none; color: #fff; background: var(--play-cta, linear-gradient(135deg, #2563eb, #0ea5e9)); box-shadow: 0 10px 24px rgba(37,99,235,0.24); }
.erapor-btn:hover { filter: brightness(1.08); }
.erapor-info { padding: 14px 16px; border-radius: 14px; background: #eff6ff; border: 1px solid #bfdbfe; color: #1e40af; font-size: 13.5px; line-height: 1.5; }
html[data-theme="cyber"] .erapor-info, html[data-ui-theme="cyber"] .erapor-info,
html[data-theme="neon"] .erapor-info, html[data-ui-theme="neon"] .erapor-info {
  background: rgba(14,116,144,0.22);
  border-color: rgba(0,229,255,0.35);
  color: #cffafe;
}

/* Official e-Rapor Kemendikbud A4 Paper Sheet */
.erapor-sheet {
  background: #ffffff;
  color: #000000;
  font-family: 'Times New Roman', Arial, sans-serif;
  max-width: 210mm;
  margin: 0 auto 24px;
  padding: 16mm 16mm 14mm;
  border-radius: 10px;
  box-shadow: 0 22px 55px rgba(2,6,23,0.45);
  font-size: 11pt;
  line-height: 1.38;
}
.erapor-title {
  text-align: center;
  font-size: 13.5pt;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.4px;
  margin: 0 0 14px;
  padding-bottom: 8px;
  border-bottom: 2px solid #000;
}
.erapor-meta {
  display: grid;
  grid-template-columns: 1.15fr 0.85fr;
  gap: 18px;
  margin-bottom: 14px;
  font-size: 10.5pt;
}
.erapor-meta table { width: 100%; border-collapse: collapse; }
.erapor-meta td { padding: 2px 4px 2px 0; vertical-align: top; border: 0; }
.erapor-meta td.lbl { width: 132px; white-space: nowrap; }
.erapor-meta td.sep { width: 12px; text-align: center; }

.erapor-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 10pt; }
.erapor-table th, .erapor-table td { border: 1px solid #000; padding: 6px 8px; vertical-align: middle; }
.erapor-table th { background: #f1f5f9; color: #000; font-weight: 700; text-align: center; }
.erapor-table td.num { text-align: center; font-weight: 700; }
.erapor-table td.no { text-align: center; width: 34px; }
.erapor-table td.cap { text-align: left; font-size: 9.5pt; line-height: 1.35; }

.erapor-subhead { font-size: 10.5pt; font-weight: 700; margin: 10px 0 6px; }
.erapor-two-col { display: grid; grid-template-columns: 1.25fr 0.75fr; gap: 16px; margin-bottom: 12px; align-items: start; }
.erapor-note-box { border: 1px solid #000; min-height: 44px; padding: 7px 10px; font-size: 10pt; margin-bottom: 16px; }

.erapor-sign-top {
  display: flex;
  justify-content: space-between;
  gap: 24px;
  margin-top: 14px;
  font-size: 10.5pt;
}
.erapor-sign-box { width: 220px; text-align: left; }
.erapor-sign-space { height: 54px; }
.erapor-sign-center {
  margin-top: 14px;
  display: flex;
  justify-content: center;
  font-size: 10.5pt;
}
.erapor-sign-center .erapor-sign-box { text-align: left; }

@media (max-width: 960px) {
  .erapor-filters { grid-template-columns: 1fr 1fr; }
  .erapor-meta, .erapor-two-col { grid-template-columns: 1fr; }
}
@media (max-width: 600px) {
  .erapor-filters { grid-template-columns: 1fr; }
  .erapor-sheet { padding: 14px; }
}
@media print {
  @page { size: A4 portrait; margin: 0; }
  html, body { background: #fff !important; color: #000 !important; margin: 0 !important; padding: 0 !important; }
  body::before, .playful-orbs { display: none !important; }
  .sidebar, .no-print, .erapor-head, .erapor-panel, .page-nav-bar, .top-right-tools, .global-ta, .app-notif, .mobile-menu-toggle, .app-toast-wrap { display: none !important; }
  .main-content { margin: 0 !important; padding: 0 !important; }
  .erapor-page { max-width: none !important; margin: 0 !important; }
  .erapor-sheet {
    max-width: none !important;
    margin: 0 !important;
    padding: 12mm 14mm !important;
    border-radius: 0 !important;
    box-shadow: none !important;
    break-after: page;
    page-break-after: always;
  }
  .erapor-sheet:last-child { break-after: auto; page-break-after: auto; }
}
</style>

<main class="main-content">
<div class="erapor-page">

<div class="erapor-head no-print">
    <div>
        <h1>📄 Cetak Nilai / e-Rapor Kemendikbud</h1>
        <p>Format resmi Laporan Hasil Belajar (Kurikulum Merdeka) — siap cetak A4.</p>
    </div>
    <?php if ($rapor): ?>
        <button type="button" class="erapor-btn" onclick="window.print()">🖨️ Cetak e-Rapor (<?= count($rapor); ?> Siswa)</button>
    <?php endif; ?>
</div>

<div class="erapor-panel glass no-print">
<form method="get">
<div class="erapor-filters">
    <div>
        <label>Tahun Ajaran / Semester</label>
        <select class="erapor-fc" name="id_tahun_ajaran">
            <?php foreach ($tahun as $t): ?>
                <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                    <?= h($t['tahun_ajaran']); ?> - <?= h($t['semester']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div>
        <label>Kelas</label>
        <select class="erapor-fc" name="id_kelas" onchange="this.form.submit()">
            <option value="0">-- Pilih Kelas --</option>
            <?php foreach ($kelas as $k): ?>
                <option value="<?= (int)$k['id_kelas']; ?>" <?= $id_kelas === (int)$k['id_kelas'] ? 'selected' : ''; ?>>
                    Kelas <?= h($k['nama_kelas']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div>
        <label>Siswa (Opsional)</label>
        <select class="erapor-fc" name="id_siswa">
            <option value="0">Semua Siswa di Kelas</option>
            <?php foreach ($siswa_options as $so): ?>
                <option value="<?= (int)$so['id_siswa']; ?>" <?= $id_siswa_filter === (int)$so['id_siswa'] ? 'selected' : ''; ?>>
                    <?= h($so['nama_siswa']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div>
        <label>Tanggal Rapor</label>
        <input class="erapor-fc" type="date" name="tanggal" value="<?= h($tanggal_cetak); ?>">
    </div>

    <div>
        <button type="submit" class="erapor-btn" style="width:100%">🔎 Tampilkan Rapor</button>
    </div>
</div>
</form>
</div>

<?php if ($id_kelas <= 0): ?>
    <div class="erapor-panel glass">
        <div class="erapor-info">Pilih <strong>Kelas</strong> terlebih dahulu untuk menampilkan pratinjau cetak format <strong>e-Rapor Kemendikbud</strong>.</div>
    </div>
<?php elseif (!$rapor): ?>
    <div class="erapor-panel glass">
        <div class="erapor-info">Belum ada siswa aktif pada kelas yang dipilih.</div>
    </div>
<?php else: ?>
    <div class="erapor-panel glass no-print">
        <div class="erapor-info">
            Siap mencetak <strong><?= count($rapor); ?> rapor siswa</strong> kelas <strong><?= h($rapor[array_key_first($rapor)]['nama_kelas'] ?? '-'); ?></strong> dalam format resmi <strong>e-Rapor Kurikulum Merdeka (A4)</strong>.
        </div>
    </div>

    <?php
    $semester_str = (string)($periode['semester'] ?? 'Gasal');
    $semester_label = stripos($semester_str, 'genap') !== false ? '2 (Genap)' : '1 (Ganjil)';
    $tgl_indo = erapor_tanggal_indo($tanggal_cetak);
    foreach ($rapor as $r):
        $fase = erapor_fase($r['tingkat'], (string)$r['nama_kelas']);
        $nisn_nis = trim(($r['nisn'] ?: '-') . ' / ' . ($r['nis'] ?: '-'));
    ?>
    <section class="erapor-sheet">
        <h2 class="erapor-title">LAPORAN HASIL BELAJAR (RAPOR)</h2>

        <div class="erapor-meta">
            <table>
                <tr><td class="lbl">Nama Peserta Didik</td><td class="sep">:</td><td><strong><?= h($r['nama_siswa']); ?></strong></td></tr>
                <tr><td class="lbl">NISN / NIS</td><td class="sep">:</td><td><?= h($nisn_nis); ?></td></tr>
                <tr><td class="lbl">Sekolah</td><td class="sep">:</td><td><?= h($sekolah['nama_sekolah']); ?></td></tr>
                <tr><td class="lbl">Alamat</td><td class="sep">:</td><td><?= h($sekolah['alamat']); ?></td></tr>
            </table>
            <table>
                <tr><td class="lbl">Kelas</td><td class="sep">:</td><td><?= h($r['nama_kelas'] ?: '-'); ?></td></tr>
                <tr><td class="lbl">Fase</td><td class="sep">:</td><td><?= h($fase); ?></td></tr>
                <tr><td class="lbl">Semester</td><td class="sep">:</td><td><?= h($semester_label); ?></td></tr>
                <tr><td class="lbl">Tahun Pelajaran</td><td class="sep">:</td><td><?= h($periode['tahun_ajaran'] ?? '-'); ?></td></tr>
            </table>
        </div>

        <table class="erapor-table">
            <thead>
                <tr>
                    <th style="width:36px">No</th>
                    <th style="width:210px">Mata Pelajaran</th>
                    <th style="width:78px">Nilai Akhir</th>
                    <th>Capaian Kompetensi</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($r['nilai']): ?>
                    <?php $no = 1; foreach ($r['nilai'] as $n): ?>
                    <tr>
                        <td class="no"><?= $no++; ?></td>
                        <td><?= h($n['mapel']); ?></td>
                        <td class="num"><?= $n['akhir'] > 0 ? number_format($n['akhir'], 0, ',', '.') : '-'; ?></td>
                        <td class="cap"><?= h($n['capaian']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" style="text-align:center;padding:16px;color:#64748b">Belum ada data nilai pada periode ini.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="erapor-two-col">
            <div>
                <div class="erapor-subhead">Ekstrakurikuler</div>
                <table class="erapor-table">
                    <thead>
                        <tr>
                            <th style="width:34px">No</th>
                            <th>Ekstrakurikuler</th>
                            <th style="width:45%">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td class="no">1</td><td>&nbsp;</td><td></td></tr>
                        <tr><td class="no">2</td><td>&nbsp;</td><td></td></tr>
                        <tr><td class="no">3</td><td>&nbsp;</td><td></td></tr>
                    </tbody>
                </table>
            </div>

            <div>
                <div class="erapor-subhead">Ketidakhadiran</div>
                <table class="erapor-table">
                    <tr><td>Sakit</td><td style="width:85px;text-align:center"><?= (int)$r['absen']['sakit']; ?> hari</td></tr>
                    <tr><td>Izin</td><td style="text-align:center"><?= (int)$r['absen']['izin']; ?> hari</td></tr>
                    <tr><td>Tanpa Keterangan</td><td style="text-align:center"><?= (int)$r['absen']['alpa']; ?> hari</td></tr>
                </table>
            </div>
        </div>

        <div class="erapor-subhead">Catatan Wali Kelas</div>
        <div class="erapor-note-box">
            Terus tingkatkan semangat belajar, kedisiplinan, dan keaktifan dalam setiap kegiatan pembelajaran di sekolah.
        </div>

        <div class="erapor-sign-top">
            <div class="erapor-sign-box">
                Mengetahui,<br>
                Orang Tua/Wali,
                <div class="erapor-sign-space"></div>
                ......................................................
            </div>
            <div class="erapor-sign-box">
                <?= h($kota_cetak); ?>, <?= h($tgl_indo); ?><br>
                Wali Kelas,
                <div class="erapor-sign-space"></div>
                <strong><?= h($wali_nama); ?></strong><br>
                NIP. <?= h($wali_nip); ?>
            </div>
        </div>

        <div class="erapor-sign-center">
            <div class="erapor-sign-box">
                Mengetahui,<br>
                Kepala Sekolah,
                <div class="erapor-sign-space"></div>
                <strong><?= h($sekolah['kepala_sekolah']); ?></strong><br>
                NIP. <?= h($sekolah['nip_kepala']); ?>
            </div>
        </div>
    </section>
    <?php endforeach; ?>
<?php endif; ?>

</div>
</main>
</body>
</html>
