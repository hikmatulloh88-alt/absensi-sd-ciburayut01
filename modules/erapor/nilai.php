<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/guru_access.php";
require_once __DIR__ . "/_bootstrap.php";

$menu_aktif = 'erapor_nilai';
$page_title = 'Input Nilai Sumatif & Deskripsi e-Rapor - SDN Ciburayut 01';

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
$semester_str = ($periode && stripos((string)$periode['semester'], 'genap') !== false) ? 'Genap' : 'Gasal';

/* Kelas (Admin/Operator: semua; Wali Kelas: kelasnya; Guru Mapel: kelas yang ditugaskan) */
$gm_assignments = erapor_guru_mapel_assignments($koneksi);
$role_type = erapor_role_type($koneksi);
$allowed_kelas_ids = [];
if ($role_type === 'wali') {
    $allowed_kelas_ids = guru_kelas_ids($koneksi);
}
foreach ($gm_assignments as $gm) {
    $allowed_kelas_ids[] = (int)$gm['id_kelas'];
}
$allowed_kelas_ids = array_values(array_unique(array_filter($allowed_kelas_ids)));

$kelas_where = "WHERE status='Aktif'";
if ($role_type !== 'admin') {
    $kelas_where .= $allowed_kelas_ids ? " AND id_kelas IN (" . implode(',', $allowed_kelas_ids) . ")" : " AND 1=0";
}

$kelas_list = [];
$qk = mysqli_query($koneksi, "SELECT id_kelas, nama_kelas, tingkat FROM kelas $kelas_where ORDER BY tingkat ASC, nama_kelas ASC");
if ($qk) while ($r = mysqli_fetch_assoc($qk)) $kelas_list[] = $r;

$id_kelas = (int)($_REQUEST['id_kelas'] ?? 0);
if ($id_kelas <= 0 && $kelas_list) $id_kelas = (int)$kelas_list[0]['id_kelas'];
if ($role_type !== 'admin' && $id_kelas > 0 && !in_array($id_kelas, $allowed_kelas_ids, true)) {
    http_response_code(403);
    exit('Akses ditolak: Anda tidak memiliki akses ke kelas ini.');
}

$kelas_terpilih = null;
foreach ($kelas_list as $k) {
    if ((int)$k['id_kelas'] === $id_kelas) { $kelas_terpilih = $k; break; }
}
$tingkat = (int)($kelas_terpilih['tingkat'] ?? 1);
if ($tingkat < 1 || $tingkat > 6) $tingkat = 1;
$ta_str_snap = (string)($periode['tahun_ajaran'] ?? '');
$sem_num_snap = ($semester_str === 'Genap') ? 2 : 1;

/* Mapel aktif sesuai tingkat (hanya yang aktif di erapor_mapel kelas tersebut) */
$mapel_list = [];
$qm = mysqli_query(
    $koneksi,
    "SELECT m.id_mapel, m.nama_mapel, COALESCE(em.kelompok, m.kelompok, 'Wajib') AS kelompok
     FROM mata_pelajaran m
     INNER JOIN erapor_mapel em ON em.id_mapel = m.id_mapel AND em.tingkat = $tingkat AND em.aktif = 1
     WHERE m.status = 'Aktif'
     ORDER BY em.urutan ASC, m.nama_mapel ASC"
);
if ($qm) while ($r = mysqli_fetch_assoc($qm)) $mapel_list[] = $r;

$id_mapel = (int)($_REQUEST['id_mapel'] ?? 0);
if ($id_mapel <= 0 && $mapel_list) $id_mapel = (int)$mapel_list[0]['id_mapel'];

$mapel_nama = 'Mata Pelajaran';
foreach ($mapel_list as $m) {
    if ((int)$m['id_mapel'] === $id_mapel) { $mapel_nama = (string)$m['nama_mapel']; break; }
}

/* Tujuan Pembelajaran (TP) */
$tp_list = [];
if ($id_mapel > 0) {
    $st_tp = mysqli_prepare($koneksi, "SELECT id_tp, kode_tp, deskripsi_tp FROM erapor_tp WHERE id_mapel = ? AND tingkat = ? AND semester = ? AND aktif = 1 ORDER BY kode_tp ASC, id_tp ASC");
    if ($st_tp) {
        mysqli_stmt_bind_param($st_tp, 'iis', $id_mapel, $tingkat, $semester_str);
        mysqli_stmt_execute($st_tp);
        $rt = mysqli_stmt_get_result($st_tp);
        if ($rt) while ($r = mysqli_fetch_assoc($rt)) $tp_list[] = $r;
        mysqli_stmt_close($st_tp);
    }
}

/* Siswa di kelas */
$siswa_list = [];
if ($id_kelas > 0) {
    $qs = mysqli_query($koneksi, "SELECT id_siswa, nis, nisn, nama_siswa FROM siswa WHERE status_siswa='Aktif' AND id_kelas = $id_kelas ORDER BY nama_siswa ASC");
    if ($qs) while ($r = mysqli_fetch_assoc($qs)) $siswa_list[] = $r;
}

$pesan = '';
$tipe = '';

/* DOWNLOAD TEMPLATE CSV NILAI */
if (isset($_GET['download_template']) && $_GET['download_template'] === '1' && $siswa_list) {
    $kls_slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)($kelas_terpilih['nama_kelas'] ?? 'kelas'));
    $mpl_slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', $mapel_nama);
    $fname = 'template_nilai_' . $kls_slug . '_' . $mpl_slug . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    $hdr = ['No', 'NIS', 'Nama Siswa'];
    foreach ($tp_list as $tp) $hdr[] = $tp['kode_tp'];
    $hdr = array_merge($hdr, ['SLM', 'SAS', 'Nilai Rapor', 'Deskripsi']);
    fputcsv($out, $hdr);
    foreach ($siswa_list as $i => $sw) {
        $row = [$i + 1, $sw['nis'] ?: '-', $sw['nama_siswa']];
        foreach ($tp_list as $tp) $row[] = '';
        array_push($row, '', '', '', '');
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

/* IMPORT NILAI DARI CSV */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'import_csv') {
    if ($id_tahun <= 0 || $id_kelas <= 0 || $id_mapel <= 0) {
        $pesan = 'Pilih Tahun Ajaran, Kelas, dan Mata Pelajaran terlebih dahulu.';
        $tipe = 'error';
    } elseif (!isset($_FILES['file_csv']) || $_FILES['file_csv']['error'] !== UPLOAD_ERR_OK) {
        $pesan = 'Pilih file CSV yang valid untuk diimpor.';
        $tipe = 'error';
    } else {
        $fh = fopen($_FILES['file_csv']['tmp_name'], 'rb');
        $first = $fh ? fgets($fh) : false;
        $delim = ($first !== false && substr_count($first, ';') > substr_count($first, ',')) ? ';' : ',';
        if ($fh) rewind($fh);
        $header = $fh ? fgetcsv($fh, 0, $delim, '"', '\\') : false;
        if (!$fh || !is_array($header)) {
            $pesan = 'Header CSV tidak terbaca.';
            $tipe = 'error';
        } else {
            $norm = function ($s) {
                $s = preg_replace('/\x{FEFF}/u', '', (string)$s) ?? (string)$s;
                return strtolower(trim($s));
            };
            $colMap = [];
            foreach ($header as $idx => $hName) $colMap[$norm($hName)] = $idx;

            $byNis = [];
            $byNama = [];
            foreach ($siswa_list as $sw) {
                if (!empty($sw['nis'])) $byNis[strtolower(trim((string)$sw['nis']))] = (int)$sw['id_siswa'];
                $byNama[strtolower(trim((string)$sw['nama_siswa']))] = (int)$sw['id_siswa'];
            }

            $st_tp_up = mysqli_prepare($koneksi, "INSERT INTO erapor_nilai_tp (id_siswa, id_tp, id_tahun_ajaran, nilai_tp) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE nilai_tp = VALUES(nilai_tp)");
            $st_nr_up = mysqli_prepare($koneksi, "INSERT INTO erapor_nilai (id_siswa, id_kelas, id_mapel, id_tahun_ajaran, tahun_ajaran, tingkat_kelas, semester, sumatif_lingkup_materi, sumatif_akhir_semester, nilai_rapor, deskripsi_tertinggi, deskripsi_terendah, deskripsi_final) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id_kelas=VALUES(id_kelas), tahun_ajaran=VALUES(tahun_ajaran), tingkat_kelas=VALUES(tingkat_kelas), semester=VALUES(semester), sumatif_lingkup_materi=VALUES(sumatif_lingkup_materi), sumatif_akhir_semester=VALUES(sumatif_akhir_semester), nilai_rapor=VALUES(nilai_rapor), deskripsi_tertinggi=VALUES(deskripsi_tertinggi), deskripsi_terendah=VALUES(deskripsi_terendah), deskripsi_final=VALUES(deskripsi_final)");
            $st_leg = mysqli_prepare($koneksi, "INSERT INTO nilai (id_siswa, id_kelas, id_mapel, id_tahun_ajaran, nilai_akhir, nilai_rapor, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id_kelas=VALUES(id_kelas), nilai_akhir=VALUES(nilai_akhir), nilai_rapor=VALUES(nilai_rapor)");

            $imported = 0;
            mysqli_begin_transaction($koneksi);
            try {
            while (($row = fgetcsv($fh, 0, $delim, '"', '\\')) !== false) {
                if ($row === [null] || count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) continue;
                $nisVal = isset($colMap['nis']) ? strtolower(trim((string)($row[$colMap['nis']] ?? ''))) : '';
                $namaVal = isset($colMap['nama siswa']) ? strtolower(trim((string)($row[$colMap['nama siswa']] ?? ''))) : (isset($colMap['nama']) ? strtolower(trim((string)($row[$colMap['nama']] ?? ''))) : '');
                $sid = $byNis[$nisVal] ?? ($byNama[$namaVal] ?? 0);
                if ($sid <= 0) continue;

                $tp_vals = [];
                $max_tp = null;
                $min_tp = null;
                foreach ($tp_list as $tp) {
                    $k = strtolower(trim((string)$tp['kode_tp']));
                    if (!isset($colMap[$k])) continue;
                    $raw = str_replace(',', '.', trim((string)($row[$colMap[$k]] ?? '')));
                    $val = ($raw !== '' && is_numeric($raw)) ? max(0.0, min(100.0, (float)$raw)) : null;
                    if ($st_tp_up) {
                        $tpid = (int)$tp['id_tp'];
                        mysqli_stmt_bind_param($st_tp_up, 'iiid', $sid, $tpid, $id_tahun, $val);
                        mysqli_stmt_execute($st_tp_up);
                    }
                    if ($val !== null) {
                        $tp_vals[] = $val;
                        if ($max_tp === null || $val > $max_tp['val']) $max_tp = ['val' => $val, 'text' => (string)$tp['deskripsi_tp']];
                        if ($min_tp === null || $val < $min_tp['val']) $min_tp = ['val' => $val, 'text' => (string)$tp['deskripsi_tp']];
                    }
                }

                $raw_slm = isset($colMap['slm']) ? str_replace(',', '.', trim((string)($row[$colMap['slm']] ?? ''))) : '';
                $slm = $tp_vals ? round(array_sum($tp_vals) / count($tp_vals), 2) : (($raw_slm !== '' && is_numeric($raw_slm)) ? max(0.0, min(100.0, (float)$raw_slm)) : null);
                $raw_sas = isset($colMap['sas']) ? str_replace(',', '.', trim((string)($row[$colMap['sas']] ?? ''))) : '';
                $sas = ($raw_sas !== '' && is_numeric($raw_sas)) ? max(0.0, min(100.0, (float)$raw_sas)) : null;
                $raw_nr = isset($colMap['nilai rapor']) ? str_replace(',', '.', trim((string)($row[$colMap['nilai rapor']] ?? ''))) : '';
                if ($raw_nr !== '' && is_numeric($raw_nr)) $nr = max(0.0, min(100.0, (float)$raw_nr));
                elseif ($slm !== null && $sas !== null) $nr = round(($slm + $sas) / 2, 0);
                elseif ($slm !== null) $nr = round($slm, 0);
                elseif ($sas !== null) $nr = round($sas, 0);
                else $nr = null;

                $d_hi = $max_tp ? ('Menunjukkan penguasaan yang baik dalam ' . lcfirst(trim($max_tp['text'], " .")) . '.') : '';
                $d_lo = ($min_tp && $max_tp && $min_tp['text'] !== $max_tp['text']) ? ('Perlu pendampingan dalam ' . lcfirst(trim($min_tp['text'], " .")) . '.') : '';
                $d_final = isset($colMap['deskripsi']) ? trim((string)($row[$colMap['deskripsi']] ?? '')) : '';
                if ($d_final === '' && $d_hi !== '') $d_final = trim($d_hi . ' ' . $d_lo);

                if ($st_nr_up) {
                    mysqli_stmt_bind_param($st_nr_up, 'iiiisiidddsss', $sid, $id_kelas, $id_mapel, $id_tahun, $ta_str_snap, $tingkat, $sem_num_snap, $slm, $sas, $nr, $d_hi, $d_lo, $d_final);
                    if (mysqli_stmt_execute($st_nr_up)) $imported++;
                }
                if ($st_leg && $nr !== null) {
                    $ket_short = mb_substr($d_final, 0, 250);
                    mysqli_stmt_bind_param($st_leg, 'iiiidds', $sid, $id_kelas, $id_mapel, $id_tahun, $nr, $nr, $ket_short);
                    @mysqli_stmt_execute($st_leg);
                }
            }
            mysqli_commit($koneksi);
            if ($st_tp_up) mysqli_stmt_close($st_tp_up);
            if ($st_nr_up) mysqli_stmt_close($st_nr_up);
            if ($st_leg) mysqli_stmt_close($st_leg);
            fclose($fh);
            $pesan = $imported > 0
                ? "Import CSV selesai: $imported siswa berhasil diperbarui."
                : 'Tidak ada baris siswa yang cocok dari file CSV. Pastikan kolom NIS atau Nama Siswa sesuai.';
            $tipe = $imported > 0 ? 'success' : 'error';
            } catch (Throwable $e) {
                @mysqli_rollback($koneksi);
                if ($st_tp_up) @mysqli_stmt_close($st_tp_up);
                if ($st_nr_up) @mysqli_stmt_close($st_nr_up);
                if ($st_leg) @mysqli_stmt_close($st_leg);
                if ($fh) @fclose($fh);
                error_log('[erapor/nilai import_csv] ' . $e->getMessage());
                $pesan = 'Gagal mengimpor file CSV. Periksa kembali format data dan coba lagi.';
                $tipe = 'error';
            }
        }
    }
}

/* SIMPAN MASSAL GAYA SPREADSHEET */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'simpan_nilai') {
    if ($id_tahun <= 0 || $id_kelas <= 0 || $id_mapel <= 0) {
        $pesan = 'Pilih Tahun Ajaran, Kelas, dan Mata Pelajaran terlebih dahulu.';
        $tipe = 'error';
    } else {
        $tp_scores = $_POST['tp'] ?? [];
        $slm_arr = $_POST['slm'] ?? [];
        $sas_arr = $_POST['sas'] ?? [];
        $rapor_arr = $_POST['rapor'] ?? [];
        $desc_arr = $_POST['desc'] ?? [];
        $saved = 0;

        $st_tp_up = null;
        $st_nr_up = null;
        $st_legacy = null;
        mysqli_begin_transaction($koneksi);
        try {
            $st_tp_up = mysqli_prepare(
                $koneksi,
                "INSERT INTO erapor_nilai_tp (id_siswa, id_tp, id_tahun_ajaran, nilai_tp)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE nilai_tp = VALUES(nilai_tp)"
            );
            $st_nr_up = mysqli_prepare(
                $koneksi,
                "INSERT INTO erapor_nilai (id_siswa, id_kelas, id_mapel, id_tahun_ajaran, tahun_ajaran, tingkat_kelas, semester, sumatif_lingkup_materi, sumatif_akhir_semester, nilai_rapor, deskripsi_tertinggi, deskripsi_terendah, deskripsi_final)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   id_kelas = VALUES(id_kelas),
                   tahun_ajaran = VALUES(tahun_ajaran),
                   tingkat_kelas = VALUES(tingkat_kelas),
                   semester = VALUES(semester),
                   sumatif_lingkup_materi = VALUES(sumatif_lingkup_materi),
                   sumatif_akhir_semester = VALUES(sumatif_akhir_semester),
                   nilai_rapor = VALUES(nilai_rapor),
                   deskripsi_tertinggi = VALUES(deskripsi_tertinggi),
                   deskripsi_terendah = VALUES(deskripsi_terendah),
                   deskripsi_final = VALUES(deskripsi_final)"
            );
            $st_legacy = mysqli_prepare(
                $koneksi,
                "INSERT INTO nilai (id_siswa, id_kelas, id_mapel, id_tahun_ajaran, nilai_akhir, nilai_rapor, keterangan)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   id_kelas = VALUES(id_kelas),
                   nilai_akhir = VALUES(nilai_akhir),
                   nilai_rapor = VALUES(nilai_rapor)"
            );

            foreach ($siswa_list as $sw) {
                $sid = (int)$sw['id_siswa'];
                $tp_vals = [];
                $max_tp = null;
                $min_tp = null;

                foreach ($tp_list as $tp) {
                    $tpid = (int)$tp['id_tp'];
                    $raw = str_replace(',', '.', trim((string)($tp_scores[$sid][$tpid] ?? '')));
                    $val = ($raw !== '' && is_numeric($raw)) ? max(0.0, min(100.0, (float)$raw)) : null;
                    if ($st_tp_up) {
                        mysqli_stmt_bind_param($st_tp_up, 'iiid', $sid, $tpid, $id_tahun, $val);
                        mysqli_stmt_execute($st_tp_up);
                    }
                    if ($val !== null) {
                        $tp_vals[] = $val;
                        if ($max_tp === null || $val > $max_tp['val']) $max_tp = ['val' => $val, 'text' => (string)$tp['deskripsi_tp']];
                        if ($min_tp === null || $val < $min_tp['val']) $min_tp = ['val' => $val, 'text' => (string)$tp['deskripsi_tp']];
                    }
                }

                $raw_slm = str_replace(',', '.', trim((string)($slm_arr[$sid] ?? '')));
                $slm = $tp_vals ? round(array_sum($tp_vals) / count($tp_vals), 2) : (($raw_slm !== '' && is_numeric($raw_slm)) ? max(0.0, min(100.0, (float)$raw_slm)) : null);

                $raw_sas = str_replace(',', '.', trim((string)($sas_arr[$sid] ?? '')));
                $sas = ($raw_sas !== '' && is_numeric($raw_sas)) ? max(0.0, min(100.0, (float)$raw_sas)) : null;

                $raw_rapor = str_replace(',', '.', trim((string)($rapor_arr[$sid] ?? '')));
                if ($raw_rapor !== '' && is_numeric($raw_rapor)) {
                    $nr = max(0.0, min(100.0, (float)$raw_rapor));
                } elseif ($slm !== null && $sas !== null) {
                    $nr = round(($slm + $sas) / 2, 0);
                } elseif ($slm !== null) {
                    $nr = round($slm, 0);
                } elseif ($sas !== null) {
                    $nr = round($sas, 0);
                } else {
                    $nr = null;
                }

                $d_hi = $max_tp ? ('Menunjukkan penguasaan yang baik dalam ' . lcfirst(trim($max_tp['text'], " .")) . '.') : '';
                $d_lo = ($min_tp && $max_tp && $min_tp['text'] !== $max_tp['text'])
                    ? ('Perlu pendampingan dalam ' . lcfirst(trim($min_tp['text'], " .")) . '.')
                    : '';
                $d_final = trim((string)($desc_arr[$sid] ?? ''));

                if ($st_nr_up) {
                    mysqli_stmt_bind_param($st_nr_up, 'iiiisiidddsss', $sid, $id_kelas, $id_mapel, $id_tahun, $ta_str_snap, $tingkat, $sem_num_snap, $slm, $sas, $nr, $d_hi, $d_lo, $d_final);
                    if (mysqli_stmt_execute($st_nr_up)) $saved++;
                }

                if ($st_legacy && $nr !== null) {
                    $ket_short = mb_substr($d_final, 0, 250);
                    mysqli_stmt_bind_param($st_legacy, 'iiiidds', $sid, $id_kelas, $id_mapel, $id_tahun, $nr, $nr, $ket_short);
                    @mysqli_stmt_execute($st_legacy);
                }
            }
            mysqli_commit($koneksi);

            if ($st_tp_up) mysqli_stmt_close($st_tp_up);
            if ($st_nr_up) mysqli_stmt_close($st_nr_up);
            if ($st_legacy) mysqli_stmt_close($st_legacy);

            $pesan = "Berhasil menyimpan nilai & deskripsi untuk $saved siswa.";
            $tipe = 'success';
        } catch (Throwable $e) {
            @mysqli_rollback($koneksi);
            if ($st_tp_up) @mysqli_stmt_close($st_tp_up);
            if ($st_nr_up) @mysqli_stmt_close($st_nr_up);
            if ($st_legacy) @mysqli_stmt_close($st_legacy);
            error_log('[erapor/nilai simpan_nilai] ' . $e->getMessage());
            $pesan = 'Terjadi kendala saat menyimpan nilai ke database. Data tidak berubah; silakan coba lagi.';
            $tipe = 'error';
        }
    }
}

/* Load nilai tersimpan */
$saved_tp = [];
$saved_nr = [];
if ($siswa_list && $id_mapel > 0 && $id_tahun > 0) {
    $ids = implode(',', array_map(fn($x) => (int)$x['id_siswa'], $siswa_list));
    $qntp = @mysqli_query($koneksi, "SELECT id_siswa, id_tp, nilai_tp FROM erapor_nilai_tp WHERE id_tahun_ajaran = $id_tahun AND id_siswa IN ($ids)");
    if ($qntp) while ($r = mysqli_fetch_assoc($qntp)) $saved_tp[(int)$r['id_siswa']][(int)$r['id_tp']] = $r['nilai_tp'];

    $qn = @mysqli_query($koneksi, "SELECT * FROM erapor_nilai WHERE id_tahun_ajaran = $id_tahun AND id_mapel = $id_mapel AND id_siswa IN ($ids)");
    if ($qn) while ($r = mysqli_fetch_assoc($qn)) $saved_nr[(int)$r['id_siswa']] = $r;
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.en-wrap { max-width: 1480px; margin: 0 auto; }
.en-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.en-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; }
.en-head p { margin: 0; font-size: 13.5px; }
.en-card { padding: 20px; margin-bottom: 16px; }
.en-filters { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; align-items: end; }
.en-field label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px; }
.en-fc { width: 100%; height: 42px; padding: 0 12px; font-size: 13.5px; box-sizing: border-box; }
.en-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 42px; padding: 0 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13.5px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; }
.en-btn-gen { background: linear-gradient(135deg, #8b5cf6, #ec4899); }
.en-btn-save { background: linear-gradient(135deg, #10b981, #059669); height: 46px; padding: 0 26px; font-size: 14.5px; }
.en-alert { padding: 13px 16px; border-radius: 16px; margin-bottom: 14px; font-weight: 600; font-size: 13.5px; }
.en-alert.alert-success { background: #dcfce7; color: #166534; }
.en-alert.alert-error { background: #ffe4e6; color: #be123c; }
.en-toolbar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 12px; }
.en-hint { font-size: 12.5px; padding: 8px 13px; border-radius: 12px; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #2563eb); font-weight: 600; }
.en-sheet-wrap { overflow-x: auto; border-radius: 16px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.25)); }
.en-table { width: 100%; border-collapse: collapse; min-width: 900px; }
.en-table th, .en-table td { padding: 8px 8px; border-bottom: 1px solid var(--play-row-border, rgba(148,163,184,0.22)); border-right: 1px solid var(--play-row-border, rgba(148,163,184,0.16)); vertical-align: middle; font-size: 13px; }
.en-table th { background: var(--play-th-bg, rgba(219,234,254,0.6)); font-weight: 700; text-align: center; white-space: nowrap; }
.en-table th.left, .en-table td.left { text-align: left; }
.en-table td.sticky-name { min-width: 195px; }
.en-table th.sticky-name { min-width: 195px; }
.en-cell-input { width: 68px; height: 36px; text-align: center; font-weight: 700; font-size: 13.5px; border-radius: 10px !important; padding: 0 4px; }
.en-cell-input:focus { outline: 2px solid var(--play-accent, #2563eb); transform: scale(1.03); }
.en-rapor-badge { display: inline-flex; min-width: 52px; height: 34px; align-items: center; justify-content: center; border-radius: 10px; font-weight: 800; font-size: 14px; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #2563eb); }
.erapor-desc { width: 100%; min-width: 280px; min-height: 54px; padding: 7px 10px; border-radius: 11px; font-family: inherit; font-size: 12.5px; line-height: 1.38; resize: vertical; background: var(--play-input-bg, #fff); border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.3)); color: var(--play-text, #1e293b); box-sizing: border-box; }
@media screen and (max-width: 980px) { .en-filters { grid-template-columns: 1fr 1fr; } }
@media screen and (max-width: 768px) { .en-filters { grid-template-columns: 1fr; } }
</style>

<main class="main-content">
<div class="en-wrap">
    <div class="en-head">
        <div>
            <h1>📝 Input Nilai Sumatif &amp; Deskripsi e-Rapor</h1>
            <p>Mode Spreadsheet cepat · Navigasi panah/Enter seperti Excel · Generator deskripsi capaian otomatis.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="en-btn" style="background:rgba(148,163,184,0.24);color:inherit" href="tp.php?id_mapel=<?= $id_mapel; ?>&amp;tingkat=<?= $tingkat; ?>&amp;semester=<?= urlencode($semester_str); ?>">🎯 Kelola TP</a>
            <?php if ($siswa_list): ?>
                <button type="button" class="en-btn" id="btnDownloadXlsx" style="background:linear-gradient(135deg,#0ea5e9,#0284c7)">📥 Download Template Excel (.xlsx)</button>
            <?php endif; ?>
            <?php if (in_array($role_type, ['admin', 'wali'], true)): ?>
                <a class="en-btn" href="catatan.php?id_kelas=<?= $id_kelas; ?>&amp;id_tahun_ajaran=<?= $id_tahun; ?>">🏅 Ekskul &amp; Catatan →</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($siswa_list): ?>
    <section class="en-card glass" style="padding:14px 18px">
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px">
            <div style="font-size:13px;font-weight:700">📤 Upload / Import Nilai dari File Excel (<code>.xlsx</code> / <code>.xls</code>) — langsung masuk ke tabel untuk pratinjau sebelum disimpan.</div>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <input type="file" id="excelImportFile" accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" style="font-size:13px">
                <button type="button" class="en-btn" id="btnImportXlsx" style="height:38px">📤 Upload Nilai Excel</button>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($pesan !== ''): ?>
        <div class="en-alert <?= $tipe === 'error' ? 'alert-error' : 'alert-success'; ?>"><?= erapor_h($pesan); ?></div>
    <?php endif; ?>

    <!-- Filter -->
    <section class="en-card glass">
        <form method="get">
            <div class="en-filters">
                <div class="en-field">
                    <label>Tahun Ajaran &amp; Semester</label>
                    <select class="en-fc fc" name="id_tahun_ajaran" onchange="this.form.submit()">
                        <?php foreach ($tahun_list as $t): ?>
                            <option value="<?= (int)$t['id_tahun_ajaran']; ?>" <?= $id_tahun === (int)$t['id_tahun_ajaran'] ? 'selected' : ''; ?>>
                                <?= erapor_h($t['tahun_ajaran']); ?> — <?= erapor_h($t['semester']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="en-field">
                    <label>Kelas</label>
                    <select class="en-fc fc" name="id_kelas" onchange="this.form.submit()">
                        <?php foreach ($kelas_list as $k):
                            $kLabel = sicibu_format_kelas((string)$k['nama_kelas']);
                        ?>
                            <option value="<?= (int)$k['id_kelas']; ?>" <?= $id_kelas === (int)$k['id_kelas'] ? 'selected' : ''; ?>>
                                <?= erapor_h($kLabel); ?> (<?= erapor_fase((int)$k['tingkat']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="en-field">
                    <label>Mata Pelajaran</label>
                    <select class="en-fc fc" name="id_mapel" onchange="this.form.submit()">
                        <?php foreach ($mapel_list as $m): ?>
                            <option value="<?= (int)$m['id_mapel']; ?>" <?= $id_mapel === (int)$m['id_mapel'] ? 'selected' : ''; ?>>
                                <?= erapor_h($m['nama_mapel']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="en-btn">🔎 Muat Tabel Nilai</button>
            </div>
        </form>
    </section>

    <?php if (!$siswa_list): ?>
        <section class="en-card glass">
            <p style="margin:0;text-align:center;padding:24px">Belum ada siswa aktif di kelas ini.</p>
        </section>
    <?php elseif ($id_mapel <= 0 || !$mapel_list): ?>
        <section class="en-card glass">
            <p style="margin:0;text-align:center;padding:24px">Belum ada Mata Pelajaran aktif untuk kelas ini. Silakan aktifkan mapel di menu <a href="tp.php?tingkat=<?= $tingkat; ?>">Mapel &amp; TP</a>.</p>
        </section>
    <?php else: ?>
    <section class="en-card glass">
        <div class="en-toolbar">
            <div class="en-hint">
                ⌨️ Tips Excel: Pakai tombol <strong>Panah (← ↑ → ↓)</strong> atau <strong>Enter</strong> untuk pindah antar-sel nilai.
                <?php if (!$tp_list): ?>
                    &nbsp;|&nbsp; ⚠️ Belum ada TP untuk mapel ini — <a href="tp.php?id_mapel=<?= $id_mapel; ?>&amp;tingkat=<?= $tingkat; ?>&amp;semester=<?= urlencode($semester_str); ?>" style="color:inherit;font-weight:800">Tambah TP dulu</a> agar deskripsi otomatis lebih spesifik.
                <?php endif; ?>
            </div>
            <button type="button" class="en-btn en-btn-gen" id="btnGenerateAllDesc">✨ Generate Semua Deskripsi Otomatis</button>
        </div>

        <form method="post" id="eraporNilaiForm">
            <input type="hidden" name="aksi" value="simpan_nilai">
            <input type="hidden" name="id_tahun_ajaran" value="<?= $id_tahun; ?>">
            <input type="hidden" name="id_kelas" value="<?= $id_kelas; ?>">
            <input type="hidden" name="id_mapel" value="<?= $id_mapel; ?>">

            <div class="en-sheet-wrap">
                <table class="en-table" id="eraporSheet" data-mapel="<?= erapor_h($mapel_nama); ?>">
                    <thead>
                        <tr>
                            <th style="width:42px">No</th>
                            <th class="left sticky-name">Nama Siswa</th>
                            <?php foreach ($tp_list as $tp): ?>
                                <th title="<?= erapor_h($tp['deskripsi_tp']); ?>" data-tp-id="<?= (int)$tp['id_tp']; ?>" data-tp-desc="<?= erapor_h($tp['deskripsi_tp']); ?>">
                                    <?= erapor_h($tp['kode_tp']); ?>
                                    <div style="font-size:10px;font-weight:500;max-width:95px;overflow:hidden;text-overflow:ellipsis"><?= erapor_h($tp['deskripsi_tp']); ?></div>
                                </th>
                            <?php endforeach; ?>
                            <th>SLM<div style="font-size:10px;font-weight:500">(Rata TP)</div></th>
                            <th>SAS<div style="font-size:10px;font-weight:500">(Akhir)</div></th>
                            <th>Nilai Rapor</th>
                            <th class="left">Deskripsi Capaian Kompetensi (Bisa Edit Manual)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($siswa_list as $rIdx => $sw):
                            $sid = (int)$sw['id_siswa'];
                            $rowN = $saved_nr[$sid] ?? [];
                            $slmVal = $rowN['sumatif_lingkup_materi'] ?? '';
                            $sasVal = $rowN['sumatif_akhir_semester'] ?? '';
                            $nrVal  = $rowN['nilai_rapor'] ?? '';
                            $descVal = $rowN['deskripsi_final'] ?? '';
                            $colIdx = 0;
                        ?>
                        <tr data-sid="<?= $sid; ?>" data-row="<?= $rIdx; ?>">
                            <td style="text-align:center"><?= $rIdx + 1; ?></td>
                            <td class="left sticky-name">
                                <div style="font-weight:700"><?= erapor_h($sw['nama_siswa']); ?></div>
                                <small>NIS: <?= erapor_h($sw['nis'] ?: '-'); ?></small>
                            </td>
                            <?php foreach ($tp_list as $tp):
                                $tpid = (int)$tp['id_tp'];
                                $vtp = $saved_tp[$sid][$tpid] ?? '';
                                $vtpDisp = ($vtp !== '' && $vtp !== null) ? rtrim(rtrim(number_format((float)$vtp, 2, '.', ''), '0'), '.') : '';
                            ?>
                                <td style="text-align:center">
                                    <input type="number" step="0.01" min="0" max="100"
                                           class="en-cell-input nav-cell tp-input"
                                           name="tp[<?= $sid; ?>][<?= $tpid; ?>]"
                                           value="<?= erapor_h($vtpDisp); ?>"
                                           data-row="<?= $rIdx; ?>" data-col="<?= $colIdx++; ?>"
                                           data-tp-desc="<?= erapor_h($tp['deskripsi_tp']); ?>">
                                </td>
                            <?php endforeach; ?>
                            <td style="text-align:center">
                                <input type="number" step="0.01" min="0" max="100"
                                       class="en-cell-input nav-cell slm-input"
                                       name="slm[<?= $sid; ?>]"
                                       value="<?= $slmVal !== '' && $slmVal !== null ? erapor_h(rtrim(rtrim(number_format((float)$slmVal, 2, '.', ''), '0'), '.')) : ''; ?>"
                                       data-row="<?= $rIdx; ?>" data-col="<?= $colIdx++; ?>"
                                       <?= $tp_list ? 'readonly title="Dihitung otomatis dari rata-rata TP"' : ''; ?>>
                            </td>
                            <td style="text-align:center">
                                <input type="number" step="0.01" min="0" max="100"
                                       class="en-cell-input nav-cell sas-input"
                                       name="sas[<?= $sid; ?>]"
                                       value="<?= $sasVal !== '' && $sasVal !== null ? erapor_h(rtrim(rtrim(number_format((float)$sasVal, 2, '.', ''), '0'), '.')) : ''; ?>"
                                       data-row="<?= $rIdx; ?>" data-col="<?= $colIdx++; ?>">
                            </td>
                            <td style="text-align:center">
                                <input type="number" step="1" min="0" max="100"
                                       class="en-cell-input nav-cell rapor-input"
                                       name="rapor[<?= $sid; ?>]"
                                       value="<?= $nrVal !== '' && $nrVal !== null ? (int)round((float)$nrVal) : ''; ?>"
                                       data-row="<?= $rIdx; ?>" data-col="<?= $colIdx++; ?>"
                                       style="font-weight:800;background:var(--play-accent-soft,#dbeafe)">
                            </td>
                            <td>
                                <textarea class="erapor-desc" name="desc[<?= $sid; ?>]" placeholder="Klik 'Generate Semua Deskripsi Otomatis' atau ketik manual..."><?= erapor_h($descVal); ?></textarea>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div style="margin-top:18px;display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap">
                <button type="submit" class="en-btn en-btn-save">💾 Simpan Semua Nilai &amp; Deskripsi</button>
            </div>
        </form>
    </section>
    <?php endif; ?>
</div>
</main>

<script>
(function () {
    const sheet = document.getElementById('eraporSheet');
    if (!sheet) return;
    const mapelName = sheet.getAttribute('data-mapel') || 'mata pelajaran ini';

    function recalcRow(tr) {
        const tpInputs = tr.querySelectorAll('.tp-input');
        const slmInput = tr.querySelector('.slm-input');
        const sasInput = tr.querySelector('.sas-input');
        const raporInput = tr.querySelector('.rapor-input');

        let slm = null;
        if (tpInputs.length > 0) {
            let sum = 0, cnt = 0;
            tpInputs.forEach(function (inp) {
                const v = parseFloat(inp.value);
                if (!isNaN(v)) { sum += Math.max(0, Math.min(100, v)); cnt++; }
            });
            if (cnt > 0) {
                slm = Math.round((sum / cnt) * 100) / 100;
                if (slmInput) slmInput.value = slm;
            } else if (slmInput) {
                slmInput.value = '';
            }
        } else if (slmInput) {
            const v = parseFloat(slmInput.value);
            if (!isNaN(v)) slm = Math.max(0, Math.min(100, v));
        }

        let sas = null;
        if (sasInput) {
            const v = parseFloat(sasInput.value);
            if (!isNaN(v)) sas = Math.max(0, Math.min(100, v));
        }

        if (raporInput) {
            if (slm !== null && sas !== null) {
                raporInput.value = Math.round((slm + sas) / 2);
            } else if (slm !== null) {
                raporInput.value = Math.round(slm);
            } else if (sas !== null) {
                raporInput.value = Math.round(sas);
            } else {
                raporInput.value = '';
            }
        }
    }

    sheet.addEventListener('input', function (e) {
        if (e.target.classList.contains('tp-input') || e.target.classList.contains('slm-input') || e.target.classList.contains('sas-input')) {
            const tr = e.target.closest('tr');
            if (tr) recalcRow(tr);
        }
    });

    /* Navigasi Excel-style (Arrow keys + Enter) */
    sheet.addEventListener('keydown', function (e) {
        const target = e.target;
        if (!target.classList.contains('nav-cell')) return;
        const r = parseInt(target.getAttribute('data-row'), 10);
        const c = parseInt(target.getAttribute('data-col'), 10);
        let nr = r, nc = c;
        if (e.key === 'ArrowRight') nc = c + 1;
        else if (e.key === 'ArrowLeft') nc = c - 1;
        else if (e.key === 'ArrowDown' || e.key === 'Enter') nr = r + 1;
        else if (e.key === 'ArrowUp') nr = r - 1;
        else return;

        const nextEl = sheet.querySelector('.nav-cell[data-row="' + nr + '"][data-col="' + nc + '"]');
        if (nextEl) {
            e.preventDefault();
            nextEl.focus();
            if (typeof nextEl.select === 'function') nextEl.select();
        }
    });

    function cleanPhrase(txt) {
        txt = (txt || '').trim().replace(/\.+$/, '');
        if (!txt) return '';
        return txt.charAt(0).toLowerCase() + txt.slice(1);
    }

    /* Generator Semua Deskripsi Otomatis */
    const genBtn = document.getElementById('btnGenerateAllDesc');
    if (genBtn) {
        genBtn.addEventListener('click', function () {
            let updated = 0;
            sheet.querySelectorAll('tbody tr').forEach(function (tr) {
                const descEl = tr.querySelector('textarea.erapor-desc');
                if (!descEl) return;
                const tpInputs = tr.querySelectorAll('.tp-input');
                let items = [];
                tpInputs.forEach(function (inp) {
                    const v = parseFloat(inp.value);
                    const d = cleanPhrase(inp.getAttribute('data-tp-desc'));
                    if (!isNaN(v) && d) items.push({ val: v, desc: d });
                });

                if (items.length > 0) {
                    items.sort(function (a, b) { return b.val - a.val; });
                    const hi = items[0];
                    const lo = items[items.length - 1];
                    let text = 'Menunjukkan penguasaan yang baik dalam ' + hi.desc + '.';
                    if (items.length > 1 && lo.desc !== hi.desc && lo.val < hi.val) {
                        text += ' Perlu pendampingan dalam ' + lo.desc + '.';
                    }
                    descEl.value = text;
                    updated++;
                } else {
                    const raporVal = parseFloat((tr.querySelector('.rapor-input') || {}).value);
                    if (!isNaN(raporVal)) {
                        if (raporVal >= 85) {
                            descEl.value = 'Menunjukkan penguasaan yang sangat baik dalam memahami dan menerapkan materi ' + mapelName + '.';
                        } else if (raporVal >= 70) {
                            descEl.value = 'Menunjukkan penguasaan yang baik dalam pembelajaran ' + mapelName + ', perlu penguatan pada beberapa topik.';
                        } else {
                            descEl.value = 'Perlu pendampingan dan bimbingan lebih lanjut dalam memahami kompetensi dasar ' + mapelName + '.';
                        }
                        updated++;
                    }
                }
            });
            if (window.showAppToast) {
                window.showAppToast('Deskripsi otomatis berhasil dibuat untuk ' + updated + ' siswa.', 'success');
            }
        });
    }

    /* ---------- Export Template Excel (.xlsx) & Import Excel (.xlsx/.xls) via SheetJS ---------- */
    const klsName = <?= json_encode((string)($kelas_terpilih['nama_kelas'] ?? 'Kelas')); ?>;
    const mplName = <?= json_encode($mapel_nama); ?>;
    const tpHeaders = <?= json_encode(array_map(fn($x) => (string)$x['kode_tp'], $tp_list)); ?>;

    function colLetter(idx) {
        let s = '';
        idx += 1;
        while (idx > 0) {
            const m = (idx - 1) % 26;
            s = String.fromCharCode(65 + m) + s;
            idx = Math.floor((idx - 1) / 26);
        }
        return s;
    }

    const dlBtn = document.getElementById('btnDownloadXlsx');
    if (dlBtn) {
        dlBtn.addEventListener('click', function () {
            if (typeof XLSX === 'undefined') {
                alert('Library SheetJS belum termuat. Muat ulang halaman.');
                return;
            }
            const headers = ['No', 'NIS', 'Nama Siswa'].concat(tpHeaders).concat(['SLM', 'SAS', 'Nilai Rapor', 'Deskripsi']);
            const tpStartCol = 3;
            const tpEndCol = 3 + tpHeaders.length - 1;
            const slmCol = 3 + tpHeaders.length;
            const sasCol = slmCol + 1;
            const nrCol  = slmCol + 2;

            const aoa = [headers];
            const rows = sheet.querySelectorAll('tbody tr');
            rows.forEach(function (tr, idx) {
                const nameEl = tr.querySelector('td.sticky-name div');
                const nisEl  = tr.querySelector('td.sticky-name small');
                const nama = nameEl ? nameEl.textContent.trim() : '';
                const nis  = nisEl ? nisEl.textContent.replace(/^NIS:\s*/i, '').trim() : '-';
                const row = [idx + 1, nis, nama];

                tr.querySelectorAll('.tp-input').forEach(function (inp) {
                    const v = parseFloat(inp.value);
                    row.push(!isNaN(v) ? v : '');
                });

                const slmInp = tr.querySelector('.slm-input');
                const sasInp = tr.querySelector('.sas-input');
                const descEl = tr.querySelector('textarea.erapor-desc');

                const slmV = slmInp && slmInp.value !== '' ? parseFloat(slmInp.value) : '';
                const sasV = sasInp && sasInp.value !== '' ? parseFloat(sasInp.value) : '';

                row.push(slmV);
                row.push(sasV);
                row.push(''); // Nilai Rapor (diisi formula di bawah)
                row.push(descEl ? descEl.value : '');
                aoa.push(row);
            });

            const ws = XLSX.utils.aoa_to_sheet(aoa);

            // Pasang rumus Excel otomatis per baris
            for (let r = 1; r < aoa.length; r++) {
                const excelRow = r + 1;
                const slmAddr = colLetter(slmCol) + excelRow;
                const sasAddr = colLetter(sasCol) + excelRow;
                const nrAddr  = colLetter(nrCol) + excelRow;

                if (tpHeaders.length > 0) {
                    const tpRange = colLetter(tpStartCol) + excelRow + ':' + colLetter(tpEndCol) + excelRow;
                    ws[slmAddr] = {
                        t: 'n',
                        f: 'IF(COUNT(' + tpRange + ')>0,ROUND(AVERAGE(' + tpRange + '),2),"")'
                    };
                }
                ws[nrAddr] = {
                    t: 'n',
                    f: 'IF(AND(ISNUMBER(' + slmAddr + '),ISNUMBER(' + sasAddr + ')),ROUND(AVERAGE(' + slmAddr + ',' + sasAddr + '),0),IF(ISNUMBER(' + slmAddr + '),ROUND(' + slmAddr + ',0),IF(ISNUMBER(' + sasAddr + '),ROUND(' + sasAddr + ',0),"")))'
                };
            }

            // Lebar kolom otomatis agar rapi di Microsoft Excel
            const cols = [
                { wch: 5 },
                { wch: 15 },
                { wch: 30 }
            ];
            tpHeaders.forEach(function () { cols.push({ wch: 10 }); });
            cols.push({ wch: 10 }, { wch: 10 }, { wch: 13 }, { wch: 48 });
            ws['!cols'] = cols;

            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Nilai e-Rapor');
            const safeKls = klsName.replace(/[^A-Za-z0-9_-]+/g, '_');
            const safeMpl = mplName.replace(/[^A-Za-z0-9_-]+/g, '_');
            XLSX.writeFile(wb, 'Template_Nilai_' + safeKls + '_' + safeMpl + '.xlsx');
            if (window.showAppToast) {
                window.showAppToast('Template Excel (.xlsx) berhasil diunduh.', 'success');
            }
        });
    }

    const impBtn = document.getElementById('btnImportXlsx');
    const impFile = document.getElementById('excelImportFile');
    if (impBtn && impFile) {
        impBtn.addEventListener('click', function () {
            if (!impFile.files || !impFile.files[0]) {
                if (window.showAppToast) window.showAppToast('Pilih file Excel (.xlsx / .xls) terlebih dahulu.', 'error');
                return;
            }
            if (typeof XLSX === 'undefined') {
                if (window.showAppToast) window.showAppToast('Library Excel belum termuat. Muat ulang halaman.', 'error');
                return;
            }
            const origBtnHtml = impBtn.innerHTML;
            impBtn.disabled = true;
            impBtn.textContent = '⏳ Membaca Excel...';
            const resetImpBtn = function () {
                impBtn.disabled = false;
                impBtn.innerHTML = origBtnHtml;
                impFile.value = '';
            };
            const reader = new FileReader();
            reader.onerror = function () {
                resetImpBtn();
                if (window.showAppToast) window.showAppToast('File Excel gagal dibaca oleh browser.', 'error');
            };
            reader.onload = function (ev) {
                try {
                    const data = new Uint8Array(ev.target.result);
                    const wb = XLSX.read(data, { type: 'array' });
                    if (!wb || !wb.SheetNames || !wb.SheetNames.length) {
                        if (window.showAppToast) window.showAppToast('Workbook Excel kosong.', 'error');
                        resetImpBtn();
                        return;
                    }
                    const firstSheet = wb.Sheets[wb.SheetNames[0]];
                    if (!firstSheet) {
                        if (window.showAppToast) window.showAppToast('Sheet pertama Excel tidak terbaca.', 'error');
                        resetImpBtn();
                        return;
                    }
                    const rows = XLSX.utils.sheet_to_json(firstSheet, { defval: '' });
                    if (!rows.length) {
                        if (window.showAppToast) window.showAppToast('File Excel kosong atau format header tidak sesuai.', 'error');
                        resetImpBtn();
                        return;
                    }

                    // Indeks siswa di DOM by NIS & Nama
                    const byNis = {};
                    const byNama = {};
                    sheet.querySelectorAll('tbody tr').forEach(function (tr) {
                        const nameEl = tr.querySelector('td.sticky-name div');
                        const nisEl  = tr.querySelector('td.sticky-name small');
                        const nm = (nameEl ? nameEl.textContent : '').trim().toLowerCase();
                        const ns = (nisEl ? nisEl.textContent.replace(/^NIS:\s*/i, '') : '').trim().toLowerCase();
                        if (ns && ns !== '-') byNis[ns] = tr;
                        if (nm) byNama[nm] = tr;
                    });

                    let matched = 0;
                    let needsAutoDesc = false;
                    rows.forEach(function (obj) {
                        const normObj = {};
                        Object.keys(obj).forEach(function (k) {
                            normObj[String(k).trim().toLowerCase()] = obj[k];
                        });
                        const nisV = String(normObj['nis'] ?? '').trim().toLowerCase();
                        const nmV  = String(normObj['nama siswa'] ?? normObj['nama'] ?? '').trim().toLowerCase();
                        const tr = (nisV && byNis[nisV]) ? byNis[nisV] : (nmV && byNama[nmV] ? byNama[nmV] : null);
                        if (!tr) return;

                        const tpInputs = tr.querySelectorAll('.tp-input');
                        tpInputs.forEach(function (inp, idx) {
                            const code = String(tpHeaders[idx] || '').trim().toLowerCase();
                            if (code && normObj[code] !== undefined && normObj[code] !== '') {
                                const v = parseFloat(String(normObj[code]).replace(',', '.'));
                                if (!isNaN(v)) inp.value = Math.max(0, Math.min(100, v));
                            }
                        });

                        const slmInp = tr.querySelector('.slm-input');
                        if (slmInp && tpInputs.length === 0 && normObj['slm'] !== undefined && normObj['slm'] !== '') {
                            const v = parseFloat(String(normObj['slm']).replace(',', '.'));
                            if (!isNaN(v)) slmInp.value = Math.max(0, Math.min(100, v));
                        }

                        const sasInp = tr.querySelector('.sas-input');
                        if (sasInp && normObj['sas'] !== undefined && normObj['sas'] !== '') {
                            const v = parseFloat(String(normObj['sas']).replace(',', '.'));
                            if (!isNaN(v)) sasInp.value = Math.max(0, Math.min(100, v));
                        }

                        recalcRow(tr);

                        const nrInp = tr.querySelector('.rapor-input');
                        if (nrInp && normObj['nilai rapor'] !== undefined && normObj['nilai rapor'] !== '') {
                            const v = parseFloat(String(normObj['nilai rapor']).replace(',', '.'));
                            if (!isNaN(v)) nrInp.value = Math.round(Math.max(0, Math.min(100, v)));
                        }

                        const descEl = tr.querySelector('textarea.erapor-desc');
                        if (descEl) {
                            const dVal = String(normObj['deskripsi'] ?? '').trim();
                            if (dVal !== '') {
                                descEl.value = dVal;
                            } else {
                                needsAutoDesc = true;
                            }
                        }
                        matched++;
                    });

                    if (needsAutoDesc && genBtn) {
                        // Isi deskripsi otomatis untuk baris yang kolom Deskripsi-nya kosong
                        sheet.querySelectorAll('tbody tr').forEach(function (tr) {
                            const descEl = tr.querySelector('textarea.erapor-desc');
                            if (!descEl || descEl.value.trim() !== '') return;
                            const tpInputs = tr.querySelectorAll('.tp-input');
                            let items = [];
                            tpInputs.forEach(function (inp) {
                                const v = parseFloat(inp.value);
                                const d = cleanPhrase(inp.getAttribute('data-tp-desc'));
                                if (!isNaN(v) && d) items.push({ val: v, desc: d });
                            });
                            if (items.length > 0) {
                                items.sort(function (a, b) { return b.val - a.val; });
                                const hi = items[0], lo = items[items.length - 1];
                                let txt = 'Menunjukkan penguasaan yang baik dalam ' + hi.desc + '.';
                                if (items.length > 1 && lo.desc !== hi.desc && lo.val < hi.val) txt += ' Perlu pendampingan dalam ' + lo.desc + '.';
                                descEl.value = txt;
                            } else {
                                const rv = parseFloat((tr.querySelector('.rapor-input') || {}).value);
                                if (!isNaN(rv)) {
                                    descEl.value = rv >= 85
                                        ? 'Menunjukkan penguasaan yang sangat baik dalam memahami dan menerapkan materi ' + mapelName + '.'
                                        : (rv >= 70
                                            ? 'Menunjukkan penguasaan yang baik dalam pembelajaran ' + mapelName + ', perlu penguatan pada beberapa topik.'
                                            : 'Perlu pendampingan dan bimbingan lebih lanjut dalam memahami kompetensi dasar ' + mapelName + '.');
                                }
                            }
                        });
                    }

                    if (window.showAppToast) {
                        if (matched > 0) {
                            window.showAppToast(matched + ' siswa dimuat dari Excel. Periksa pratinjau lalu klik Simpan!', 'success');
                        } else {
                            window.showAppToast('Tidak ada siswa yang cocok! Gunakan Template Excel kelas ini (pastikan ada kolom NIS / Nama Siswa).', 'error');
                        }
                    }
                    resetImpBtn();
                } catch (err) {
                    resetImpBtn();
                    if (window.showAppToast) window.showAppToast('Format file Excel tidak dikenali atau rusak.', 'error');
                }
            };
            reader.readAsArrayBuffer(impFile.files[0]);
        });
    }
})();
</script>
<script src="/absensi_sd/assets/js/xlsx.full.min.js"></script>
</body>
</html>
