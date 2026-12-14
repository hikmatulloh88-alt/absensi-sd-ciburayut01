<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/tahun_ajaran.php';
if (is_file(__DIR__ . '/../../includes/ui_helper.php')) {
    require_once __DIR__ . '/../../includes/ui_helper.php';
}
require_once __DIR__ . '/_helper.php';

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01'];
$user_role = strtolower(trim((string)($_SESSION['role'] ?? 'guru')));
$uid_by    = (int)($_SESSION['user_id'] ?? 0);
$menu_aktif = 'piagam';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Piagam Penghargaan';

surat_ensure_schema($koneksi);
$kop     = surat_get_kop($koneksi, $school_id, $school_ctx);
$themes  = surat_piagam_themes();
$presets = surat_piagam_presets();
$fonts   = surat_piagam_fonts();
$styles  = surat_piagam_styles();
$kode_options = surat_kode_options();

function piagam_resolve_siswa_foto(int $id_siswa, string $fotoDb = ''): string
{
    $fotoDb = trim($fotoDb);
    $root = dirname(__DIR__, 2);
    if ($fotoDb !== '') {
        $rel = ltrim(str_replace('\\', '/', $fotoDb), '/');
        if (strpos($rel, '..') === false && is_file($root . '/' . $rel)) {
            return '/absensi_sd/' . $rel;
        }
    }
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        $rel = 'assets/images/siswa/' . $id_siswa . '.' . $ext;
        if (is_file($root . '/' . $rel)) {
            return '/absensi_sd/' . $rel;
        }
    }
    return '';
}

function piagam_sanitize_foto_input(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') return '';
    if (preg_match('#^/absensi_sd/[a-zA-Z0-9_./-]+$#', $raw) && strpos($raw, '..') === false) {
        return $raw;
    }
    if (strlen($raw) <= 380000 && preg_match('#^data:image/(jpeg|jpg|png|webp);base64,[A-Za-z0-9+/=]+$#i', $raw)) {
        return $raw;
    }
    return '';
}

$ta_ctx = ta_aktif($koneksi);
$ta_id_aktif      = (int)($ta_ctx['id_tahun_ajaran'] ?? 0);
$tahun_ajaran_str = trim((string)($ta_ctx['tahun_ajaran'] ?? (date('Y') . '/' . (date('Y') + 1))));
$semester_raw     = trim((string)($ta_ctx['semester'] ?? 'Gasal'));
$semester_str     = stripos($semester_raw, 'genap') !== false ? 'Genap' : 'Gasal';

/* AJAX Endpoint: Nomor Piagam Berikutnya sesuai Rumus KODE SURAT / NO SURAT / NPSN-TAHUN BERLAKU */
if (($_GET['ajax'] ?? '') === 'next_nomor') {
    header('Content-Type: application/json; charset=UTF-8');
    $reqTgl = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $reqTgl)) {
        $reqTgl = date('Y-m-d');
    }
    $reqKode = trim((string)($_GET['kode'] ?? ''));
    $nxt = surat_next_number($koneksi, $school_id, $kop, $reqTgl, 'piagam', 0, $reqKode);
    echo json_encode([
        'ok'    => true,
        'nomor' => $nxt,
        'kode'  => ($reqKode !== '' ? $reqKode : surat_kode_by_jenis('piagam', $kop)),
        'npsn'  => (string)($kop['npsn_nomor'] ?? ''),
        'year'  => (int)date('Y', strtotime($reqTgl) ?: time()),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* AJAX Endpoint: Muat Top Peringkat Kelas dari e-Rapor Leger */
if (($_GET['ajax'] ?? '') === 'top_peringkat') {
    header('Content-Type: application/json; charset=UTF-8');
    $req_kelas = max(0, (int)($_GET['id_kelas'] ?? 0));
    $req_limit = max(1, min(10, (int)($_GET['limit'] ?? 3)));
    if ($req_kelas <= 0) {
        echo json_encode(['ok' => false, 'msg' => 'Pilih kelas terlebih dahulu.']);
        exit;
    }
    try {
        require_once __DIR__ . '/../erapor/_bootstrap.php';
        $id_ta_use = $ta_id_aktif;
        if ($id_ta_use <= 0) {
            $qt = @mysqli_query($koneksi, "SELECT id_tahun_ajaran FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC LIMIT 1");
            if ($qt && ($rt = mysqli_fetch_assoc($qt))) $id_ta_use = (int)$rt['id_tahun_ajaran'];
        }
        $sch_k = erapor_school_where('k', $school_id);
        $qk = @mysqli_query(
            $koneksi,
            "SELECT k.id_kelas, k.nama_kelas, k.tingkat, g.nama AS wali_nama, g.nip AS wali_nip
             FROM kelas k
             LEFT JOIN guru g ON g.id_guru = k.id_wali_kelas
             WHERE k.id_kelas = $req_kelas AND $sch_k LIMIT 1"
        );
        $kInfo = $qk ? mysqli_fetch_assoc($qk) : null;
        if (!$kInfo) {
            echo json_encode(['ok' => false, 'msg' => 'Data kelas tidak ditemukan.']);
            exit;
        }
        $tingkat = max(1, min(6, (int)($kInfo['tingkat'] ?? 1)));
        $kLabel  = function_exists('sicibu_format_kelas') ? sicibu_format_kelas((string)$kInfo['nama_kelas']) : (string)$kInfo['nama_kelas'];
        $sch_em  = erapor_school_where('em', $school_id);
        $sch_m   = erapor_school_where('m', $school_id);
        $mapel_list = [];
        $qm = @mysqli_query(
            $koneksi,
            "SELECT m.id_mapel, m.kode_mapel, m.nama_mapel
             FROM mata_pelajaran m
             INNER JOIN erapor_mapel em ON em.id_mapel = m.id_mapel AND em.tingkat = $tingkat AND em.aktif = 1 AND $sch_em
             WHERE m.status = 'Aktif' AND $sch_m
             ORDER BY em.urutan ASC, m.nama_mapel ASC"
        );
        if ($qm) while ($rm = mysqli_fetch_assoc($qm)) $mapel_list[] = $rm;

        $sw_rows = erapor_siswa_by_kelas_periode($koneksi, $school_id, $req_kelas, $id_ta_use);
        if (!$sw_rows) {
            echo json_encode(['ok' => false, 'msg' => "Belum ada siswa aktif di $kLabel."]);
            exit;
        }
        $sids = array_map(fn($x) => (int)$x['id_siswa'], $sw_rows);
        $loaded = erapor_load_nilai_index($koneksi, $school_id, $id_ta_use, $sids, $mapel_list);
        $er_nilai = $loaded['erapor'] ?? [];
        $lg_nilai = $loaded['legacy'] ?? [];

        $ranked = [];
        foreach ($sw_rows as $sw) {
            $sid = (int)$sw['id_siswa'];
            $vals = [];
            foreach ($mapel_list as $m) {
                $mid = (int)$m['id_mapel'];
                $er_row = $er_nilai[$sid][$mid] ?? null;
                $lg_row = $lg_nilai[$sid][$mid] ?? null;
                $raw = null;
                if (is_array($er_row) && $er_row['nilai_rapor'] !== null && $er_row['nilai_rapor'] !== '') {
                    $raw = $er_row['nilai_rapor'];
                } elseif (is_array($lg_row)) {
                    $rlg = $lg_row['nilai_rapor'] ?? $lg_row['nilai_akhir'] ?? null;
                    if ($rlg !== null && $rlg !== '' && is_numeric($rlg) && (float)$rlg > 0) $raw = $rlg;
                }
                if ($raw !== null && is_numeric($raw)) $vals[] = (int)round((float)$raw);
            }
            if ($vals) {
                $jml = array_sum($vals);
                $avg = round($jml / count($vals), 2);
                $ranked[] = [
                    'id_siswa' => $sid,
                    'nama'     => (string)($sw['nama_siswa'] ?? ''),
                    'nis'      => trim((string)($sw['nis'] ?? '')) ?: '-',
                    'nisn'     => trim((string)($sw['nisn'] ?? '')) ?: '-',
                    'kelas'    => $kLabel,
                    'foto'     => piagam_resolve_siswa_foto($sid, (string)($sw['foto'] ?? '')),
                    'jumlah'   => $jml,
                    'rata'     => $avg,
                ];
            }
        }
        if (!$ranked) {
            echo json_encode(['ok' => false, 'msg' => "Belum ada nilai e-Rapor yang tersimpan untuk $kLabel pada periode ini."]);
            exit;
        }
        usort($ranked, static function ($a, $b) {
            if ($b['rata'] !== $a['rata']) return $b['rata'] <=> $a['rata'];
            if ($b['jumlah'] !== $a['jumlah']) return $b['jumlah'] <=> $a['jumlah'];
            return strcmp($a['nama'], $b['nama']);
        });
        $top = array_slice($ranked, 0, $req_limit);
        foreach ($top as $idx => &$item) {
            $item['rank'] = $idx + 1;
        }
        unset($item);
        echo json_encode([
            'ok'        => true,
            'kelas'     => $kLabel,
            'wali_nama' => trim((string)($kInfo['wali_nama'] ?? '')),
            'wali_nip'  => trim((string)($kInfo['wali_nip'] ?? '')),
            'rows'      => $top,
        ], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        error_log('[piagam ajax top_peringkat] ' . $e->getMessage());
        echo json_encode(['ok' => false, 'msg' => 'Gagal membaca peringkat nilai kelas.']);
    }
    exit;
}

$pesan = '';
$tipe  = '';
$loaded_surat_id = max(0, (int)($_REQUEST['id_surat'] ?? ($_GET['id'] ?? 0)));

function piagam_build_payload(array $src, int $seqOffset = 0): array
{
    $tgl = trim((string)($src['tanggal_surat'] ?? date('Y-m-d')));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = date('Y-m-d');
    $orient = in_array(($src['pg_kertas'] ?? 'A4_L'), ['A4_L', 'F4_L', 'A4_P', 'F4_P'], true)
        ? (string)$src['pg_kertas'] : 'A4_L';
    $ttdMode = trim((string)($src['pg_ttd_mode'] ?? 'duo'));
    if (!in_array($ttdMode, ['duo', 'pembina', 'kepsek'], true)) $ttdMode = 'duo';
    $gaya = trim((string)($src['pg_gaya'] ?? 'klasik'));
    if (!in_array($gaya, ['klasik', 'modern_geometris', 'modern_spotlight', 'modern_digital'], true)) $gaya = 'klasik';
    $fotoShape = ($src['pg_foto_shape'] ?? 'circle') === 'rect' ? 'rect' : 'circle';
    return [
        'jenis_surat'      => 'piagam',
        'nomor_surat'      => trim((string)($src['nomor_surat'] ?? '')),
        'tanggal_surat'    => $tgl,
        'pg_kategori'      => ($src['pg_kategori'] ?? 'peringkat') === 'ekskul' ? 'ekskul' : 'peringkat',
        'pg_gaya'          => $gaya,
        'pg_tema'          => trim((string)($src['pg_tema'] ?? 'emas_klasik')),
        'pg_font'          => trim((string)($src['pg_font'] ?? 'serif_klasik')),
        'pg_size_nama'     => trim((string)($src['pg_size_nama'] ?? '24')),
        'pg_size_body'     => trim((string)($src['pg_size_body'] ?? '11.5')),
        'pg_kertas'        => $orient,
        'pg_judul'         => trim((string)($src['pg_judul'] ?? 'PIAGAM PENGHARGAAN')),
        'pg_subjudul'      => trim((string)($src['pg_subjudul'] ?? 'PENGHARGAAN PRESTASI PESERTA DIDIK')),
        'pg_pembuka'       => trim((string)($src['pg_pembuka'] ?? '')),
        'id_siswa'         => max(0, (int)($src['id_siswa'] ?? 0)),
        'id_kelas'         => max(0, (int)($src['id_kelas'] ?? 0)),
        'pg_nama'          => trim((string)($src['pg_nama'] ?? '')),
        'pg_identitas'     => trim((string)($src['pg_identitas'] ?? '')),
        'pg_bidang'        => trim((string)($src['pg_bidang'] ?? '')),
        'pg_predikat'      => trim((string)($src['pg_predikat'] ?? '')),
        'pg_badge'         => trim((string)($src['pg_badge'] ?? '')),
        'pg_uraian'        => trim((string)($src['pg_uraian'] ?? '')),
        'pg_emblem'        => trim((string)($src['pg_emblem'] ?? '🏆')),
        'pg_foto'          => piagam_sanitize_foto_input((string)($src['pg_foto'] ?? '')),
        'pg_show_foto'     => !empty($src['pg_show_foto']) ? '1' : '0',
        'pg_foto_shape'    => $fotoShape,
        'pg_show_kop'      => !empty($src['pg_show_kop']) ? '1' : '0',
        'pg_show_nomor'    => !empty($src['pg_show_nomor']) ? '1' : '0',
        'pg_show_wm'       => !empty($src['pg_show_wm']) ? '1' : '0',
        'pg_show_medal'    => !empty($src['pg_show_medal']) ? '1' : '0',
        'pg_ttd_mode'      => $ttdMode,
        'pg_ttd2_label'    => trim((string)($src['pg_ttd2_label'] ?? 'Wali Kelas / Pembina')),
        'pg_ttd2_nama'     => trim((string)($src['pg_ttd2_nama'] ?? '')),
        'pg_ttd2_nip'      => trim((string)($src['pg_ttd2_nip'] ?? '')),
        '_seq_offset'      => $seqOffset,
    ];
}

/* POST Handlers */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = (string)($_POST['aksi'] ?? '');

    if ($aksi === 'simpan_piagam') {
        $p = piagam_build_payload($_POST);
        $nomor = $p['nomor_surat'];
        if ($nomor === '') {
            $nomor = surat_next_number($koneksi, $school_id, $kop, $p['tanggal_surat'], 'piagam');
            $p['nomor_surat'] = $nomor;
        }
        unset($p['_seq_offset']);
        $perihal = mb_substr(trim(($p['pg_badge'] ?: $p['pg_predikat'] ?: 'Piagam Penghargaan')), 0, 255);
        $kepada  = mb_substr(trim($p['pg_nama'] ?: 'Peserta Didik'), 0, 255);
        $json    = json_encode($p, JSON_UNESCAPED_UNICODE);

        try {
            if ($loaded_surat_id > 0) {
                $sch_ar = surat_school_where('', $school_id);
                $st = mysqli_prepare(
                    $koneksi,
                    "UPDATE surat_arsip
                     SET nomor_surat=?, perihal=?, tanggal_surat=?, kepada=?, id_siswa=NULLIF(?,0), id_kelas=NULLIF(?,0), data_json=?
                     WHERE id_surat=? AND jenis_surat='piagam' AND $sch_ar LIMIT 1"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'ssssiisi', $nomor, $perihal, $p['tanggal_surat'], $kepada, $p['id_siswa'], $p['id_kelas'], $json, $loaded_surat_id);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = "Piagam nomor {$nomor} untuk {$kepada} berhasil diperbarui.";
                        $tipe = 'success';
                    } else {
                        $pesan = 'Gagal memperbarui arsip piagam.';
                        $tipe = 'error';
                    }
                    mysqli_stmt_close($st);
                }
            } else {
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO surat_arsip (school_id, jenis_surat, nomor_surat, perihal, tanggal_surat, kepada, id_siswa, id_kelas, data_json, created_by)
                     VALUES (?, 'piagam', ?, ?, ?, ?, NULLIF(?,0), NULLIF(?,0), ?, NULLIF(?,0))"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'issssiisi', $school_id, $nomor, $perihal, $p['tanggal_surat'], $kepada, $p['id_siswa'], $p['id_kelas'], $json, $uid_by);
                    if (mysqli_stmt_execute($st)) {
                        $loaded_surat_id = (int)mysqli_insert_id($koneksi);
                        $pesan = "Piagam nomor {$nomor} untuk {$kepada} berhasil disimpan ke Arsip.";
                        $tipe = 'success';
                    } else {
                        $pesan = 'Gagal menyimpan piagam ke database.';
                        $tipe = 'error';
                    }
                    mysqli_stmt_close($st);
                }
            }
        } catch (Throwable $e) {
            error_log('[piagam simpan] ' . $e->getMessage());
            $pesan = 'Terjadi kesalahan saat menyimpan piagam.';
            $tipe = 'error';
        }
    } elseif ($aksi === 'simpan_piagam_batch') {
        $rawBatch = json_decode((string)($_POST['batch_json'] ?? '[]'), true);
        if (!is_array($rawBatch) || empty($rawBatch)) {
            $pesan = 'Antrean piagam masih kosong.';
            $tipe = 'error';
        } else {
            $savedCnt = 0;
            $usedBatchNos = [];
            try {
                foreach ($rawBatch as $idx => $item) {
                    if (!is_array($item)) continue;
                    $p = piagam_build_payload($item, $idx);
                    unset($p['_seq_offset']);
                    $nomor = $p['nomor_surat'];
                    if ($nomor === '' || isset($usedBatchNos[$nomor])) {
                        $extraBump = 0;
                        do {
                            $nomor = surat_next_number($koneksi, $school_id, $kop, $p['tanggal_surat'], 'piagam', $extraBump);
                            $extraBump++;
                        } while (isset($usedBatchNos[$nomor]) && $extraBump < 50);
                        $p['nomor_surat'] = $nomor;
                    }
                    $usedBatchNos[$nomor] = true;
                    $perihal = mb_substr(trim(($p['pg_badge'] ?: $p['pg_predikat'] ?: 'Piagam Penghargaan')), 0, 255);
                    $kepada  = mb_substr(trim($p['pg_nama'] ?: 'Peserta Didik'), 0, 255);
                    $json    = json_encode($p, JSON_UNESCAPED_UNICODE);
                    $st = mysqli_prepare(
                        $koneksi,
                        "INSERT INTO surat_arsip (school_id, jenis_surat, nomor_surat, perihal, tanggal_surat, kepada, id_siswa, id_kelas, data_json, created_by)
                         VALUES (?, 'piagam', ?, ?, ?, ?, NULLIF(?,0), NULLIF(?,0), ?, NULLIF(?,0))"
                    );
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'issssiisi', $school_id, $nomor, $perihal, $p['tanggal_surat'], $kepada, $p['id_siswa'], $p['id_kelas'], $json, $uid_by);
                        if (mysqli_stmt_execute($st)) {
                            $savedCnt++;
                            $loaded_surat_id = (int)mysqli_insert_id($koneksi);
                        }
                        mysqli_stmt_close($st);
                    }
                }
                if ($savedCnt > 0) {
                    $pesan = "Berhasil menyimpan {$savedCnt} Piagam Penghargaan kolektif ke Arsip.";
                    $tipe = 'success';
                } else {
                    $pesan = 'Tidak ada piagam yang tersimpan.';
                    $tipe = 'error';
                }
            } catch (Throwable $e) {
                error_log('[piagam batch] ' . $e->getMessage());
                $pesan = 'Terjadi kendala saat menyimpan piagam kolektif.';
                $tipe = 'error';
            }
        }
    } elseif ($aksi === 'hapus_piagam') {
        $del_id = max(0, (int)($_POST['del_id_surat'] ?? 0));
        if ($del_id > 0) {
            try {
                $sch_ar = surat_school_where('', $school_id);
                $ownerClause = ($user_role === 'admin' || $user_role === 'operator')
                    ? ''
                    : (" AND created_by = " . $uid_by);
                $st = mysqli_prepare($koneksi, "DELETE FROM surat_arsip WHERE id_surat=? AND jenis_surat='piagam' AND $sch_ar $ownerClause LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $del_id);
                    if (mysqli_stmt_execute($st) && mysqli_stmt_affected_rows($st) > 0) {
                        $pesan = 'Arsip piagam berhasil dihapus.';
                        $tipe = 'success';
                        if ($loaded_surat_id === $del_id) $loaded_surat_id = 0;
                    } else {
                        $pesan = 'Gagal menghapus arsip piagam (atau bukan milik akun Anda).';
                        $tipe = 'error';
                    }
                    mysqli_stmt_close($st);
                }
            } catch (Throwable $e) {
                error_log('[piagam hapus] ' . $e->getMessage());
                $pesan = 'Terjadi kesalahan saat menghapus arsip piagam.';
                $tipe = 'error';
            }
        }
    }
}

/* Muat Kelas (+ Wali), Siswa, Ekstrakurikuler (+ Pembina & Anggota) */
$sch_s = surat_school_where('s', $school_id);
$sch_k = surat_school_where('k', $school_id);
$sch_plain = surat_school_where('', $school_id);

$kelas_list = [];
try {
    $qk = @mysqli_query(
        $koneksi,
        "SELECT k.id_kelas, k.nama_kelas, k.tingkat, g.nama AS wali_nama, g.nip AS wali_nip
         FROM kelas k
         LEFT JOIN guru g ON g.id_guru = k.id_wali_kelas
         WHERE k.status='Aktif' AND $sch_k
         ORDER BY k.tingkat ASC, k.nama_kelas ASC"
    );
    if ($qk) {
        while ($r = mysqli_fetch_assoc($qk)) {
            $r['label'] = function_exists('sicibu_format_kelas') ? sicibu_format_kelas((string)$r['nama_kelas']) : (string)$r['nama_kelas'];
            $kelas_list[] = $r;
        }
    }
} catch (Throwable $e) {}

$siswa_list = [];
try {
    $scols = [];
    $qsc = @mysqli_query($koneksi, "SHOW COLUMNS FROM siswa");
    if ($qsc) while ($c = mysqli_fetch_assoc($qsc)) $scols[$c['Field']] = true;
    $want = ['id_siswa', 'nis', 'nisn', 'nama_siswa', 'id_kelas', 'status_siswa', 'foto'];
    $selParts = [];
    foreach ($want as $wc) {
        if (isset($scols[$wc])) $selParts[] = "s.`$wc`";
    }
    if ($selParts) {
        $qs = @mysqli_query(
            $koneksi,
            "SELECT " . implode(', ', $selParts) . ", k.nama_kelas
             FROM siswa s
             LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
             WHERE $sch_s AND s.status_siswa='Aktif'
             ORDER BY k.tingkat ASC, k.nama_kelas ASC, s.nama_siswa ASC"
        );
        if ($qs) {
            while ($r = mysqli_fetch_assoc($qs)) {
                $kLbl = !empty($r['nama_kelas'])
                    ? (function_exists('sicibu_format_kelas') ? sicibu_format_kelas((string)$r['nama_kelas']) : (string)$r['nama_kelas'])
                    : '-';
                $sidR = (int)$r['id_siswa'];
                $siswa_list[] = [
                    'id'     => $sidR,
                    'id_kls' => (int)($r['id_kelas'] ?? 0),
                    'nama'   => (string)($r['nama_siswa'] ?? ''),
                    'nis'    => trim((string)($r['nis'] ?? '')) ?: '-',
                    'nisn'   => trim((string)($r['nisn'] ?? '')) ?: '-',
                    'kelas'  => $kLbl,
                    'foto'   => piagam_resolve_siswa_foto($sidR, (string)($r['foto'] ?? '')),
                ];
            }
        }
    }
} catch (Throwable $e) {}

$guru_list = [];
$hasGuruNuptk = false;
try {
    $gcols = [];
    $qgc = @mysqli_query($koneksi, "SHOW COLUMNS FROM guru");
    if ($qgc) while ($c = mysqli_fetch_assoc($qgc)) $gcols[$c['Field']] = true;
    $hasGuruNuptk = isset($gcols['nuptk']);
    $selG = "id_guru, nip, " . ($hasGuruNuptk ? "nuptk, " : "") . "nama, jabatan, jenis_ptk";
    $qg = @mysqli_query($koneksi, "SELECT $selG FROM guru WHERE status='Aktif' AND $sch_plain ORDER BY nama ASC");
    if ($qg) {
        while ($r = mysqli_fetch_assoc($qg)) {
            $nipRaw   = trim((string)($r['nip'] ?? ''));
            $nuptkRaw = trim((string)($r['nuptk'] ?? ''));
            $jabRaw   = trim((string)($r['jabatan'] ?? $r['jenis_ptk'] ?? 'Guru')) ?: 'Guru';
            $guru_list[] = [
                'id'      => (int)$r['id_guru'],
                'nama'    => trim((string)($r['nama'] ?? '')),
                'nip'     => $nipRaw !== '' ? $nipRaw : $nuptkRaw,
                'jabatan' => $jabRaw,
            ];
        }
    }
} catch (Throwable $e) {}

$ekskul_list = [];
try {
    $qet = @mysqli_query($koneksi, "SHOW TABLES LIKE 'ekstrakurikuler'");
    if ($qet && mysqli_num_rows($qet) > 0) {
        $nipExpr = $hasGuruNuptk ? "COALESCE(NULLIF(g.nip,''), g.nuptk, '')" : "COALESCE(g.nip, '')";
        $qe = @mysqli_query(
            $koneksi,
            "SELECT e.id_ekskul, e.nama_ekskul, e.id_guru_pembina, g.nama AS pembina_nama, $nipExpr AS pembina_nip
             FROM ekstrakurikuler e
             LEFT JOIN guru g ON g.id_guru = e.id_guru_pembina
             WHERE e.status='Aktif' AND " . surat_school_where('e', $school_id) . "
             ORDER BY FIELD(LOWER(TRIM(e.nama_ekskul)),'pramuka','drumband','kaligrafi','silat')=0,
                      FIELD(LOWER(TRIM(e.nama_ekskul)),'pramuka','drumband','kaligrafi','silat'),
                      e.nama_ekskul ASC"
        );
        if ($qe) {
            while ($r = mysqli_fetch_assoc($qe)) {
                $ekskul_list[] = [
                    'id'           => (int)$r['id_ekskul'],
                    'nama'         => trim((string)$r['nama_ekskul']),
                    'pembina_id'   => (int)($r['id_guru_pembina'] ?? 0),
                    'pembina_nama' => trim((string)($r['pembina_nama'] ?? '')),
                    'pembina_nip'  => trim((string)($r['pembina_nip'] ?? '')),
                ];
            }
        }
    }
} catch (Throwable $e) {}

/* Muat Arsip Piagam */
$arsip_list = [];
$loaded_row = null;
try {
    $qa = @mysqli_query(
        $koneksi,
        "SELECT id_surat, nomor_surat, perihal, tanggal_surat, kepada, data_json, created_by
         FROM surat_arsip
         WHERE jenis_surat='piagam' AND $sch_plain
         ORDER BY id_surat DESC LIMIT 100"
    );
    if ($qa) {
        while ($r = mysqli_fetch_assoc($qa)) {
            if ($loaded_surat_id > 0 && (int)$r['id_surat'] === $loaded_surat_id) {
                $loaded_row = $r;
            }
            $arsip_list[] = $r;
        }
    }
} catch (Throwable $e) {}

$initData = null;
if ($loaded_row && !empty($loaded_row['data_json'])) {
    $dec = json_decode((string)$loaded_row['data_json'], true);
    if (is_array($dec)) $initData = $dec;
}

$defTgl    = $initData['tanggal_surat'] ?? date('Y-m-d');
$nextNomor = surat_next_number($koneksi, $school_id, $kop, $defTgl, 'piagam');
$firstSiswa = $siswa_list[0] ?? ['id' => 0, 'id_kls' => 0, 'nama' => 'Nama Peserta Didik', 'nis' => '-', 'nisn' => '-', 'kelas' => 'Kelas I', 'foto' => ''];
$firstKelas = $kelas_list[0] ?? ['id_kelas' => 0, 'label' => 'Kelas I', 'wali_nama' => '', 'wali_nip' => ''];
$namaSekolahKop = $kop['kop_baris_3'] ?: 'SDN CIBURAYUT 01';

$initMode = ($initData['pg_kategori'] ?? ($_GET['mode'] ?? 'peringkat')) === 'ekskul' ? 'ekskul' : 'peringkat';
$defaultUraian = str_replace(
    ['{KELAS}', '{SEMESTER}', '{TAHUN_AJARAN}'],
    [$firstSiswa['kelas'], $semester_str, $tahun_ajaran_str],
    $presets['peringkat'][0]['uraian']
);

$formState = [
    'id_surat'      => $loaded_row ? (int)$loaded_row['id_surat'] : 0,
    'nomor_surat'   => $initData['nomor_surat'] ?? $nextNomor,
    'tanggal_surat' => $defTgl,
    'pg_kategori'   => $initMode,
    'pg_gaya'       => $initData['pg_gaya'] ?? 'klasik',
    'pg_tema'       => $initData['pg_tema'] ?? ($initMode === 'ekskul' ? 'zamrud_islami' : 'emas_klasik'),
    'pg_font'       => $initData['pg_font'] ?? 'serif_klasik',
    'pg_size_nama'  => $initData['pg_size_nama'] ?? '24',
    'pg_size_body'  => $initData['pg_size_body'] ?? '11.5',
    'pg_kertas'     => $initData['pg_kertas'] ?? 'A4_L',
    'pg_judul'      => $initData['pg_judul'] ?? 'PIAGAM PENGHARGAAN',
    'pg_subjudul'   => $initData['pg_subjudul'] ?? 'PENGHARGAAN PRESTASI PESERTA DIDIK',
    'pg_pembuka'    => $initData['pg_pembuka'] ?? ("Kepala {$namaSekolahKop} dengan bangga memberikan penghargaan setinggi-tingginya kepada:"),
    'id_kelas'      => (int)($initData['id_kelas'] ?? ($firstKelas['id_kelas'] ?? 0)),
    'id_siswa'      => (int)($initData['id_siswa'] ?? ($firstSiswa['id'] ?? 0)),
    'pg_nama'       => $initData['pg_nama'] ?? $firstSiswa['nama'],
    'pg_identitas'  => $initData['pg_identitas'] ?? ($firstSiswa['kelas'] . ($firstSiswa['nis'] !== '-' ? ('  ·  NIS: ' . $firstSiswa['nis']) : '')),
    'pg_bidang'     => $initData['pg_bidang'] ?? 'Ekstrakurikuler Pramuka',
    'pg_predikat'   => $initData['pg_predikat'] ?? ($initMode === 'ekskul' ? 'Peserta Terbaik' : 'Peringkat I'),
    'pg_badge'      => $initData['pg_badge'] ?? ($initMode === 'ekskul' ? 'PESERTA TERBAIK EKSTRAKURIKULER PRAMUKA' : 'PERINGKAT I (PERTAMA)'),
    'pg_uraian'     => $initData['pg_uraian'] ?? $defaultUraian,
    'pg_emblem'     => $initData['pg_emblem'] ?? ($initMode === 'ekskul' ? '⚜️' : '🏆'),
    'pg_foto'       => $initData['pg_foto'] ?? ($firstSiswa['foto'] ?? ''),
    'pg_show_foto'  => $initData['pg_show_foto'] ?? (!empty($firstSiswa['foto']) ? '1' : '0'),
    'pg_foto_shape' => $initData['pg_foto_shape'] ?? 'circle',
    'pg_show_kop'   => $initData['pg_show_kop'] ?? '1',
    'pg_show_nomor' => $initData['pg_show_nomor'] ?? '1',
    'pg_show_wm'    => $initData['pg_show_wm'] ?? '1',
    'pg_show_medal' => $initData['pg_show_medal'] ?? '1',
    'pg_ttd_mode'   => $initData['pg_ttd_mode'] ?? ($initMode === 'ekskul' ? 'pembina' : 'duo'),
    'pg_ttd2_label' => $initData['pg_ttd2_label'] ?? ($initMode === 'ekskul' ? 'Pembina Ekstrakurikuler' : 'Wali Kelas'),
    'pg_ttd2_nama'  => $initData['pg_ttd2_nama'] ?? ($initMode === 'ekskul' ? trim((string)($ekskul_list[0]['pembina_nama'] ?? '')) : trim((string)($firstKelas['wali_nama'] ?? ''))),
    'pg_ttd2_nip'   => $initData['pg_ttd2_nip'] ?? ($initMode === 'ekskul' ? trim((string)($ekskul_list[0]['pembina_nip'] ?? '')) : trim((string)($firstKelas['wali_nip'] ?? ''))),
];

$logo_kiri_url  = (!empty($kop['logo_kiri']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kiri'], '/'))) ? ('/absensi_sd/' . ltrim($kop['logo_kiri'], '/')) : '';
$logo_kanan_url = (!empty($kop['logo_kanan']) && is_file(__DIR__ . '/../../' . ltrim($kop['logo_kanan'], '/'))) ? ('/absensi_sd/' . ltrim($kop['logo_kanan'], '/')) : '';

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Alex+Brush&family=Cinzel:wght@600;700;800&family=Great+Vibes&family=Lora:ital,wght@0,500;0,700;1,500&family=Playfair+Display:ital,wght@0,600;0,700;0,800;1,600&display=swap">
<style id="piagamBaseStyle">
.pg-wrap { max-width: 1560px; margin: 0 auto; }
.pg-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 12px; margin-bottom: 16px; }
.pg-head h1 { margin: 0 0 4px; font-size: 25px; font-weight: 800; color: var(--play-text, #17233c); }
.pg-head p { margin: 0; font-size: 13.5px; color: var(--play-muted, #475569); }
.pg-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 39px; padding: 0 15px; border: 0; border-radius: 999px; font-weight: 700; font-size: 12.5px; cursor: pointer; text-decoration: none; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); white-space: nowrap; }
.pg-btn.save { background: linear-gradient(135deg, #10b981, #059669); }
.pg-btn.print { background: linear-gradient(135deg, #6366f1, #8b5cf6); }
.pg-btn.gold { background: linear-gradient(135deg, #d97706, #b45309); }
.pg-btn.muted { background: rgba(148,163,184,0.20); color: var(--play-text, #334155); border: 1px solid var(--play-row-border, #cbd5e1); }
.pg-btn.danger { background: rgba(239,68,68,0.16); color: #dc2626; border: 1px solid rgba(239,68,68,0.34); height: 32px; padding: 0 11px; font-size: 12px; }
.pg-alert { padding: 12px 15px; border-radius: 14px; margin-bottom: 14px; font-weight: 600; font-size: 13.5px; }
.pg-alert.success { background: #dcfce7; color: #166534; }
.pg-alert.error { background: #ffe4e6; color: #be123c; }

.pg-grid { display: grid; grid-template-columns: 440px minmax(0, 1fr); gap: 18px; align-items: start; margin-bottom: 20px; }
.pg-card { min-width: 0; background: var(--play-glass, #fff); border: 1px solid var(--play-border, rgba(148,163,184,0.28)); border-radius: 18px; padding: 20px; box-shadow: var(--play-shadow, 0 8px 25px rgba(15,35,70,.07)); }
.pg-card h2 { margin: 0 0 12px; font-size: 17px; font-weight: 800; color: var(--play-text, #17233c); }
.pg-field { margin-bottom: 10px; }
.pg-field label { display: block; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.35px; color: var(--play-muted, #475569); margin-bottom: 4px; }
.pg-fc { width: 100%; min-height: 37px; padding: 6px 10px; border: 1px solid var(--play-row-border, #cbd5e1); border-radius: 10px; background: var(--play-input-bg, #fff); color: var(--play-text, #1e293b); font-size: 13px; box-sizing: border-box; font-family: inherit; }
.pg-ta { width: 100%; min-height: 70px; padding: 7px 10px; border: 1px solid var(--play-row-border, #cbd5e1); border-radius: 10px; background: var(--play-input-bg, #fff); color: var(--play-text, #1e293b); font-size: 13px; line-height: 1.45; box-sizing: border-box; font-family: inherit; resize: vertical; }
.pg-row2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.pg-sec-title { font-size: 11.5px; font-weight: 800; color: var(--play-accent, #2563eb); text-transform: uppercase; letter-spacing: 0.4px; margin: 12px 0 8px; padding-top: 9px; border-top: 1px dashed var(--play-row-border, rgba(148,163,184,0.35)); }

.pg-kat-tabs { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 12px; }
.pg-kat-btn { border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.35)); background: var(--play-glass, rgba(255,255,255,0.06)); color: var(--play-text, #1e293b); border-radius: 12px; padding: 10px 10px; font-size: 12.5px; font-weight: 800; cursor: pointer; text-align: center; transition: all 0.15s; }
.pg-kat-btn.active { background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); color: #fff !important; border-color: transparent; box-shadow: 0 6px 16px rgba(2,132,199,0.28); }

.pg-pills { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
.pg-pill { border: 1px solid var(--play-row-border, rgba(148,163,184,0.35)); background: rgba(148,163,184,0.10); color: var(--play-text, #334155); border-radius: 999px; padding: 5px 11px; font-size: 11.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 4px; }
.pg-pill:hover, .pg-pill.active { background: var(--play-accent, #2563eb); color: #fff !important; border-color: transparent; }

.pg-chk-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px 10px; margin-top: 6px; }
.pg-chk { display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; color: var(--play-text, #334155); cursor: pointer; text-transform: none !important; margin: 0 !important; }

.pg-queue-box { margin-top: 12px; padding: 10px 12px; border-radius: 12px; border: 1px dashed rgba(217,119,6,0.55); background: rgba(245,158,11,0.08); }
.pg-queue-item { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 6px 8px; border-radius: 8px; background: rgba(255,255,255,0.08); border: 1px solid var(--play-row-border, rgba(148,163,184,0.25)); margin-top: 6px; font-size: 12px; }
.pg-queue-item small { opacity: 0.8; display: block; font-size: 11px; }

/* Pratinjau Lembar Sertifikat */
.pg-stage { overflow-x: auto; padding: 10px; border-radius: 16px; background: rgba(15, 23, 42, 0.14); display: flex; flex-direction: column; gap: 18px; align-items: center; }
.pg-sheet {
  position: relative;
  box-sizing: border-box;
  width: 296mm;
  height: 209mm;
  padding: 8mm;
  background: var(--pg-bg, #fffdf7) !important;
  color: var(--pg-ink, #0f172a) !important;
  font-family: var(--pg-font-body, Georgia, 'Times New Roman', serif) !important;
  box-shadow: 0 18px 46px rgba(2, 6, 23, 0.28);
  overflow: hidden;
  -webkit-print-color-adjust: exact !important;
  print-color-adjust: exact !important;
  flex: 0 0 auto;
}
.pg-sheet.sz-F4_L { width: 329mm; height: 214mm; }
.pg-sheet.sz-A4_P { width: 209mm; height: 296mm; padding: 10mm; }
.pg-sheet.sz-F4_P { width: 214mm; height: 329mm; padding: 10mm; }

.pg-frame-outer {
  position: relative;
  width: 100%;
  height: 100%;
  box-sizing: border-box;
  border: 3.5px solid var(--pg-primary, #1e3a8a);
  padding: 4.5px;
  display: flex;
}
.pg-frame-mid {
  position: relative;
  width: 100%;
  height: 100%;
  box-sizing: border-box;
  border: 2px solid var(--pg-accent, #c59b27);
  padding: 4px;
  display: flex;
}
.pg-frame-inner {
  position: relative;
  width: 100%;
  height: 100%;
  box-sizing: border-box;
  border: 1px dashed var(--pg-primary, #1e3a8a);
  padding: 10mm 14mm 8mm;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  align-items: center;
  text-align: center;
  background: radial-gradient(circle at center, rgba(255,255,255,0.92) 45%, var(--pg-soft, #fef3c7) 180%);
  overflow: hidden;
}
.sz-A4_P .pg-frame-inner, .sz-F4_P .pg-frame-inner { padding: 13mm 12mm 11mm; }

.pg-corner { position: absolute; width: 46px; height: 46px; pointer-events: none; z-index: 2; color: var(--pg-accent, #c59b27); }
.pg-corner.tl { top: 4px; left: 4px; }
.pg-corner.tr { top: 4px; right: 4px; transform: scaleX(-1); }
.pg-corner.bl { bottom: 4px; left: 4px; transform: scaleY(-1); }
.pg-corner.br { bottom: 4px; right: 4px; transform: scale(-1, -1); }

.pg-wm { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; pointer-events: none; z-index: 0; }
.pg-wm img { width: 88mm; height: 88mm; object-fit: contain; opacity: 0.065; }

.pg-layer { position: relative; z-index: 2; width: 100%; }
.pg-kop-bar { display: flex; align-items: center; justify-content: center; gap: 14px; border-bottom: 1.5px solid var(--pg-accent, #c59b27); padding-bottom: 6px; margin-bottom: 6px; width: 100%; }
.pg-kop-logo { width: 15mm; height: 15mm; flex: 0 0 15mm; display: flex; align-items: center; justify-content: center; }
.pg-kop-logo img { max-width: 15mm; max-height: 15mm; object-fit: contain; }
.pg-kop-meta { text-align: center; line-height: 1.22; color: var(--pg-ink, #0f172a); }
.pg-kop-meta .l1 { font-size: 9.5pt; font-weight: 700; letter-spacing: 0.7px; }
.pg-kop-meta .l2 { font-size: 13pt; font-weight: 800; letter-spacing: 0.6px; color: var(--pg-primary, #1e3a8a); }
.pg-kop-meta .l3 { font-size: 8.5pt; opacity: 0.85; }

.pg-title-wrap { margin: 2px 0 4px; }
.pg-title-sub { font-size: 9.5pt; font-weight: 700; letter-spacing: 2px; text-transform: uppercase; color: var(--pg-primary, #1e3a8a); margin-bottom: 2px; }
.pg-title-main { font-family: var(--pg-font-title, Georgia, 'Times New Roman', serif); font-size: 27pt; font-weight: 800; letter-spacing: 2.5px; color: var(--pg-primary, #1e3a8a); text-transform: uppercase; line-height: 1.08; margin: 0; text-shadow: 0 1px 0 rgba(212,175,55,0.35); }
.pg-nom { font-size: 10pt; margin-top: 3px; font-weight: 600; color: var(--pg-ink, #0f172a); }

.pg-body-wrap { width: 90%; margin: 2px auto; }
.pg-pembuka { font-size: 11pt; margin: 4px 0 6px; line-height: 1.35; }
.pg-penerima { font-family: var(--pg-font-name, Georgia, 'Times New Roman', serif); font-size: var(--pg-name-size, 24pt); font-style: var(--pg-name-style, normal); font-weight: var(--pg-name-weight, 800); color: var(--pg-ink, #0f172a); padding: 2px 18px 4px; border-bottom: 2px solid var(--pg-accent, #c59b27); display: inline-block; min-width: 58%; letter-spacing: 0.5px; line-height: 1.15; }
.pg-identitas { font-size: 10.5pt; margin-top: 5px; font-weight: 600; color: var(--pg-ink, #0f172a); opacity: 0.9; }

.pg-badge-ribbon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin: 10px auto 8px;
  padding: 6px 24px;
  border-radius: 999px;
  background: linear-gradient(135deg, var(--pg-primary, #1e3a8a), var(--pg-accent, #c59b27));
  color: #ffffff !important;
  font-size: 12.5pt;
  font-weight: 800;
  letter-spacing: 0.8px;
  text-transform: uppercase;
  box-shadow: 0 3px 10px rgba(15, 23, 42, 0.16);
}
.pg-uraian { font-size: var(--pg-body-size, 11.5pt); line-height: 1.48; max-width: 92%; margin: 0 auto; white-space: pre-line; color: var(--pg-ink, #0f172a); }

/* Foto Siswa & Gaya Modern Piagam */
.pg-foto-frame {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  border: 3px solid var(--pg-accent, #c59b27);
  box-shadow: 0 0 0 3px #ffffff, 0 0 0 5px var(--pg-primary, #1e3a8a), 0 8px 18px rgba(15, 23, 42, 0.20);
  background: var(--pg-soft, #fef3c7);
  color: var(--pg-primary, #1e3a8a);
  font-weight: 800;
  flex: 0 0 auto;
}
.pg-foto-frame.circle { width: 32mm; height: 32mm; border-radius: 50%; }
.pg-foto-frame.rect { width: 28mm; height: 36mm; border-radius: 10px; }
.pg-foto-frame img { width: 100%; height: 100%; object-fit: cover; display: block; }
.pg-foto-initials { font-size: 20pt; letter-spacing: 1px; line-height: 1; display: inline-flex; align-items: center; justify-content: center; }
.pg-klasik-hero { display: flex; align-items: center; justify-content: center; gap: 18px; text-align: center; }
.pg-klasik-hero.has-foto { text-align: left; }
.pg-klasik-hero.has-foto .pg-penerima { min-width: 0; padding-left: 0; }
.sz-A4_P .pg-klasik-hero.has-foto, .sz-F4_P .pg-klasik-hero.has-foto { flex-direction: column; text-align: center; gap: 8px; }

/* Versi Modern 1: Modern Geometris */
.pg-sheet.style-modern_geometris { padding: 0; background: #ffffff !important; }
.pg-mod-geo-canvas { position: relative; width: 100%; height: 100%; box-sizing: border-box; padding: 9mm; background: linear-gradient(155deg, #ffffff 62%, var(--pg-soft, #fef3c7) 140%); overflow: hidden; }
.pg-mod-geo-svg { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; z-index: 1; }
.pg-mod-geo-inner { position: relative; z-index: 2; width: 100%; height: 100%; box-sizing: border-box; border: 1.5px solid var(--pg-accent, #c59b27); border-radius: 12px; padding: 9mm 15mm 8mm; display: flex; flex-direction: column; justify-content: space-between; align-items: center; text-align: center; background: rgba(255,255,255,0.86); }
.pg-mod-hero { display: flex; align-items: center; justify-content: center; gap: 20px; width: 92%; margin: 2px auto; }
.pg-mod-hero.has-foto { text-align: left; justify-content: space-between; }
.pg-mod-hero.has-foto .pg-penerima { min-width: 0; padding-left: 0; }
.pg-mod-hero.has-foto .pg-uraian { margin: 0; max-width: 100%; }
.sz-A4_P .pg-mod-hero.has-foto, .sz-F4_P .pg-mod-hero.has-foto { flex-direction: column; text-align: center; gap: 10px; }
.sz-A4_P .pg-mod-hero.has-foto .pg-uraian, .sz-F4_P .pg-mod-hero.has-foto .pg-uraian { margin: 0 auto; }

/* Versi Modern 2: Modern Pita Samping (Spotlight Sidebar) */
.pg-sheet.style-modern_spotlight { padding: 0; background: #ffffff !important; }
.pg-mod-side-wrap { position: relative; width: 100%; height: 100%; display: grid; grid-template-columns: 52mm 1fr; overflow: hidden; }
.pg-mod-side-rail { position: relative; padding: 12mm 6mm; display: flex; flex-direction: column; align-items: center; justify-content: space-between; color: #ffffff; z-index: 2; }
.pg-mod-side-rail-bg { position: absolute; inset: 0; width: 100%; height: 100%; z-index: 0; }
.pg-mod-side-rail > *:not(svg) { position: relative; z-index: 2; }
.pg-mod-side-year { font-size: 10pt; font-weight: 800; letter-spacing: 2px; padding: 5px 12px; border: 1.5px solid rgba(255,255,255,0.65); border-radius: 999px; color: #ffffff; }
.pg-mod-side-main { position: relative; z-index: 2; padding: 10mm 14mm 8mm; display: flex; flex-direction: column; justify-content: space-between; text-align: left; background: #ffffff; overflow: hidden; }
.pg-mod-side-main .pg-kop-bar { justify-content: flex-start; text-align: left; }
.pg-mod-side-main .pg-kop-meta { text-align: left; }
.pg-mod-side-main .pg-title-main { letter-spacing: 1.5px; }
.pg-mod-side-main .pg-penerima { padding-left: 0; min-width: 72%; }
.pg-mod-side-main .pg-uraian { margin: 0; max-width: 96%; text-align: left; }
.pg-mod-side-main .pg-footer-grid { padding: 0; }
.sz-A4_P .pg-mod-side-wrap, .sz-F4_P .pg-mod-side-wrap { grid-template-columns: 1fr; grid-template-rows: 46mm 1fr; }
.sz-A4_P .pg-mod-side-rail, .sz-F4_P .pg-mod-side-rail { flex-direction: row; padding: 6mm 10mm; }
.sz-A4_P .pg-mod-side-main, .sz-F4_P .pg-mod-side-main { text-align: center; padding: 8mm 12mm; }
.sz-A4_P .pg-mod-side-main .pg-kop-bar, .sz-F4_P .pg-mod-side-main .pg-kop-bar { justify-content: center; }
.sz-A4_P .pg-mod-side-main .pg-kop-meta, .sz-F4_P .pg-mod-side-main .pg-kop-meta, .sz-A4_P .pg-mod-side-main .pg-uraian, .sz-F4_P .pg-mod-side-main .pg-uraian { text-align: center; margin: 0 auto; }

/* Versi Modern 3: Biru Modern Digital (Ala Kartu Siswa SICIBU) */
.pg-sheet.style-modern_digital { padding: 0; background: #ffffff !important; }
.pg-mod-dig-canvas { position: relative; width: 100%; height: 100%; box-sizing: border-box; background: linear-gradient(172deg, #ffffff 0%, #f8fafc 46%, #e0f2fe 84%, #dbeafe 100%); display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; }
.pg-mod-dig-svgbg { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; z-index: 1; }
.pg-mod-dig-header { position: relative; z-index: 2; padding: 5.5mm 14mm 7mm; display: flex; align-items: center; justify-content: center; overflow: hidden; }
.pg-mod-dig-header > *:not(svg) { position: relative; z-index: 2; }
.pg-mod-dig-header .pg-kop-bar { border-bottom: none; padding-bottom: 0; margin-bottom: 0; }
.pg-mod-dig-header .pg-kop-logo { background: rgba(255,255,255,0.96); border-radius: 50%; padding: 2px; box-shadow: 0 0 0 2px rgba(0,229,255,0.58), 0 4px 12px rgba(0,0,0,0.3); }
.pg-mod-dig-header .pg-kop-meta { color: #e0f2fe; }
.pg-mod-dig-header .pg-kop-meta .l1 { color: #7dd3fc; font-weight: 700; letter-spacing: 1px; }
.pg-mod-dig-header .pg-kop-meta .l2 { color: #ffffff; text-shadow: 0 2px 10px rgba(0,229,255,0.28); font-size: 13.2pt; }
.pg-mod-dig-header .pg-kop-meta .l3 { color: rgba(224,242,254,0.88); }
.pg-mod-dig-compact-top { display: flex; align-items: center; justify-content: space-between; width: 100%; color: #ffffff; padding: 1mm 0; }
.pg-mod-dig-body { position: relative; z-index: 2; flex: 1; padding: 3mm 14mm 4mm; display: flex; flex-direction: column; justify-content: space-between; align-items: center; text-align: center; min-height: 0; }
.pg-mod-dig-body .pg-title-sub { color: var(--pg-primary, #0284c7); letter-spacing: 2.2px; }
.pg-mod-dig-body .pg-title-main { letter-spacing: 1.8px; color: #0f172a; text-shadow: none; }
.pg-mod-dig-body .pg-nom { display: inline-block; padding: 2px 14px; border-radius: 999px; background: rgba(224,242,254,0.88); border: 1px solid rgba(2,132,199,0.28); color: #0369a1; font-size: 9pt; margin-top: 4px; }
.pg-mod-dig-hero { display: flex; align-items: center; justify-content: center; gap: 20px; width: 94%; margin: 2px auto; padding: 8px 16px; border-radius: 16px; background: rgba(255,255,255,0.84); border: 1px solid rgba(56,189,248,0.42); box-shadow: 0 10px 26px rgba(2,132,199,0.10), inset 0 1px 0 rgba(255,255,255,0.92); }
.pg-mod-dig-hero.has-foto { text-align: left; justify-content: flex-start; }
.pg-mod-dig-hero.has-foto .pg-penerima { min-width: 0; padding-left: 0; border-bottom-color: #00b4d8; }
.pg-mod-dig-hero.has-foto .pg-uraian { margin: 0; max-width: 100%; }
.pg-mod-dig-foto-col { display: flex; flex-direction: column; align-items: center; gap: 6px; flex: 0 0 auto; }
.pg-mod-dig-foto-pill { font-size: 7.4pt; font-weight: 800; letter-spacing: 0.9px; text-transform: uppercase; padding: 2.5px 10px; border-radius: 999px; background: linear-gradient(135deg, #0f172a, #0284c7); color: #e0f2fe; border: 1px solid rgba(0,229,255,0.55); white-space: nowrap; }
.pg-mod-dig-body .pg-badge-ribbon { background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 45%, var(--pg-primary, #0284c7) 100%); box-shadow: 0 4px 14px rgba(2,132,199,0.26), inset 0 1px 0 rgba(0,229,255,0.55); border: 1px solid rgba(0,229,255,0.4); }
.pg-mod-dig-footwave { position: relative; z-index: 2; height: 7.5mm; display: flex; align-items: center; justify-content: space-between; padding: 0 14mm; color: #e0f2fe; font-size: 7.5pt; font-weight: 700; letter-spacing: 1px; overflow: hidden; }
.pg-mod-dig-footwave > *:not(svg) { position: relative; z-index: 2; }
.sz-A4_P .pg-mod-dig-header, .sz-F4_P .pg-mod-dig-header { padding: 6.5mm 10mm 7.5mm; }
.sz-A4_P .pg-mod-dig-body, .sz-F4_P .pg-mod-dig-body { padding: 4mm 11mm 5mm; }
.sz-A4_P .pg-mod-dig-hero.has-foto, .sz-F4_P .pg-mod-dig-hero.has-foto { flex-direction: column; text-align: center; gap: 10px; }
.sz-A4_P .pg-mod-dig-hero.has-foto .pg-uraian, .sz-F4_P .pg-mod-dig-hero.has-foto .pg-uraian { margin: 0 auto; }

.pg-photo-ctl { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border-radius: 12px; border: 1px dashed var(--play-row-border, rgba(148,163,184,0.4)); background: rgba(148,163,184,0.06); margin-bottom: 10px; }
.pg-photo-thumb { width: 46px; height: 46px; border-radius: 50%; object-fit: cover; border: 2px solid #c59b27; background: rgba(148,163,184,0.2); flex: 0 0 46px; display: flex; align-items: center; justify-content: center; overflow: hidden; font-weight: 800; font-size: 14px; }
.pg-photo-thumb img { width: 100%; height: 100%; object-fit: cover; }
.pg-gaya-bar { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px; margin-bottom: 10px; }
.pg-gaya-btn { border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.35)); background: var(--play-glass, rgba(255,255,255,0.06)); color: var(--play-text, #1e293b); border-radius: 10px; padding: 8px 6px; font-size: 11.5px; font-weight: 700; cursor: pointer; text-align: center; line-height: 1.25; }
.pg-gaya-btn.active { background: linear-gradient(135deg, #d97706, #b45309); color: #fff !important; border-color: transparent; box-shadow: 0 5px 14px rgba(180,83,9,0.28); }
.pg-gaya-btn[data-gaya="modern_digital"].active { background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 45%, #0284c7 100%); box-shadow: 0 5px 16px rgba(2,132,199,0.36); border: 1px solid rgba(0,229,255,0.45); }

.pg-footer-grid { width: 100%; display: grid; grid-template-columns: 1fr 120px 1fr; align-items: end; gap: 10px; margin-top: 6px; padding: 0 4mm; box-sizing: border-box; }
.pg-footer-grid.single { grid-template-columns: 1fr 140px 1fr; }
.pg-sign-col { text-align: center; font-size: 10.2pt; line-height: 1.3; color: var(--pg-ink, #0f172a); }
.pg-sign-gap { height: 15mm; }
.pg-sign-name { font-weight: 800; text-decoration: underline; text-underline-offset: 2px; }
.pg-seal-col { display: flex; flex-direction: column; align-items: center; justify-content: center; }

.pg-table-wrap { overflow-x: auto; border-radius: 12px; border: 1px solid var(--play-row-border, #e2e8f0); }
.pg-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.pg-table th, .pg-table td { border-bottom: 1px solid var(--play-row-border, #e2e8f0); padding: 9px 10px; text-align: left; color: var(--play-text, #1e293b); }
.pg-table th { background: var(--play-th-bg, #f8fafc); font-size: 11px; text-transform: uppercase; font-weight: 800; }

html[data-theme="cyber"] .pg-btn.danger, html[data-ui-theme="cyber"] .pg-btn.danger,
html[data-theme="neon"] .pg-btn.danger, html[data-ui-theme="neon"] .pg-btn.danger { background: rgba(239,68,68,0.22); color: #fecaca; border-color: rgba(248,113,113,0.45); }

@media (max-width: 1220px) { .pg-grid { grid-template-columns: 1fr; } }
@media (max-width: 560px) { .pg-row2, .pg-kat-tabs, .pg-chk-grid { grid-template-columns: 1fr; } }
@media print {
  html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; }
  .sidebar, .mobile-menu-toggle, .sidebar-overlay, .playful-orbs, .page-nav-bar, .top-right-tools, .app-toast-wrap, .no-print { display: none !important; }
  .main-content { margin: 0 !important; padding: 0 !important; background: #fff !important; }
  .pg-wrap { max-width: none !important; margin: 0 !important; padding: 0 !important; }
  .pg-grid { display: block !important; margin: 0 !important; }
  .pg-card.preview-host { border: 0 !important; box-shadow: none !important; background: transparent !important; padding: 0 !important; margin: 0 !important; }
  .pg-stage { padding: 0 !important; background: transparent !important; gap: 0 !important; display: block !important; overflow: visible !important; }
  .pg-sheet { margin: 0 !important; box-shadow: none !important; page-break-after: always !important; break-after: page !important; }
  .pg-sheet:last-child { page-break-after: auto !important; break-after: auto !important; }
}
</style>
<style id="piagamDynamicPageSize"></style>

<main class="main-content">
<div class="pg-wrap">
    <div class="pg-head no-print">
        <div>
            <h1>🏆 Piagam Penghargaan Siswa</h1>
            <p>Cetak sertifikat / piagam resmi untuk Peringkat Kelas maupun Ekstrakurikuler (Pramuka, Drumband, Kaligrafi, Silat, Lomba, dll.) — satuan atau cetak banyak sekaligus.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <?php if ($user_role === 'admin' || $user_role === 'operator'): ?>
                <a class="pg-btn muted" href="index.php">✉️ Buat Surat Resmi</a>
            <?php endif; ?>
            <a class="pg-btn muted" href="piagam.php">📄 Piagam Baru</a>
            <button type="button" class="pg-btn print" id="btnPrintPiagam">🖨️ Cetak <span id="lblPrintCount">Piagam</span></button>
        </div>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="pg-alert <?= $tipe === 'error' ? 'error' : 'success'; ?> no-print"><?= surat_h($pesan); ?></div>
    <?php endif; ?>

    <div class="pg-grid">
        <!-- PANEL KONTROL KIRI -->
        <section class="pg-card no-print">
            <h2>🎨 Desain &amp; Data Piagam <?= $formState['id_surat'] > 0 ? '(Edit Arsip #' . $formState['id_surat'] . ')' : ''; ?></h2>
            <form method="post" id="piagamForm">
                <input type="hidden" name="aksi" value="simpan_piagam">
                <input type="hidden" name="id_surat" value="<?= (int)$formState['id_surat']; ?>">
                <input type="hidden" name="pg_kategori" id="inpPgKategori" value="<?= surat_h($formState['pg_kategori']); ?>">
                <input type="hidden" name="pg_gaya" id="inpPgGaya" value="<?= surat_h($formState['pg_gaya']); ?>">
                <input type="hidden" name="pg_foto" id="inpPgFotoVal" value="<?= surat_h($formState['pg_foto']); ?>">
                <input type="hidden" name="pg_predikat" id="inpPgPredikat" value="<?= surat_h($formState['pg_predikat']); ?>">
                <input type="hidden" name="pg_emblem" id="inpPgEmblem" value="<?= surat_h($formState['pg_emblem']); ?>">

                <div class="pg-kat-tabs">
                    <button type="button" class="pg-kat-btn <?= $formState['pg_kategori'] === 'peringkat' ? 'active' : ''; ?>" data-kat="peringkat">🎓 Peringkat Kelas</button>
                    <button type="button" class="pg-kat-btn <?= $formState['pg_kategori'] === 'ekskul' ? 'active' : ''; ?>" data-kat="ekskul">🏅 Ekskul &amp; Lomba</button>
                </div>

                <label style="display:block;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:0.35px;color:var(--play-muted,#475569);margin-bottom:4px">Gaya Desain Piagam</label>
                <div class="pg-gaya-bar" id="pgGayaBar">
                    <?php foreach ($styles as $gk => $gm): ?>
                        <button type="button" class="pg-gaya-btn <?= $formState['pg_gaya'] === $gk ? 'active' : ''; ?>" data-gaya="<?= surat_h($gk); ?>" title="<?= surat_h($gm['desc']); ?>"><?= $gm['label']; ?></button>
                    <?php endforeach; ?>
                </div>

                <!-- Pilihan Tema & Ukuran -->
                <div class="pg-row2">
                    <div class="pg-field">
                        <label>Tema Bingkai</label>
                        <select class="pg-fc" name="pg_tema" id="selPgTema">
                            <?php foreach ($themes as $tk => $tm): ?>
                                <option value="<?= surat_h($tk); ?>" <?= $formState['pg_tema'] === $tk ? 'selected' : ''; ?>><?= surat_h($tm['label']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="pg-field">
                        <label>Kertas &amp; Orientasi</label>
                        <select class="pg-fc" name="pg_kertas" id="selPgKertas">
                            <option value="A4_L" <?= $formState['pg_kertas'] === 'A4_L' ? 'selected' : ''; ?>>A4 Landscape (Mendatar)</option>
                            <option value="F4_L" <?= $formState['pg_kertas'] === 'F4_L' ? 'selected' : ''; ?>>F4 Landscape (Mendatar)</option>
                            <option value="A4_P" <?= $formState['pg_kertas'] === 'A4_P' ? 'selected' : ''; ?>>A4 Portrait (Tegak)</option>
                            <option value="F4_P" <?= $formState['pg_kertas'] === 'F4_P' ? 'selected' : ''; ?>>F4 Portrait (Tegak)</option>
                        </select>
                    </div>
                </div>

                <div class="pg-row2">
                    <div class="pg-field">
                        <label>Gaya Font Piagam</label>
                        <select class="pg-fc" name="pg_font" id="selPgFont">
                            <?php foreach ($fonts as $fk => $fm): ?>
                                <option value="<?= surat_h($fk); ?>" <?= $formState['pg_font'] === $fk ? 'selected' : ''; ?>><?= surat_h($fm['label']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="pg-field">
                        <label>Ukuran Nama &amp; Uraian</label>
                        <div style="display:flex;gap:5px">
                            <select class="pg-fc" name="pg_size_nama" id="selPgSizeNama" title="Ukuran huruf Nama Siswa">
                                <?php foreach (['20' => 'Nama 20pt', '24' => 'Nama 24pt', '28' => 'Nama 28pt', '32' => 'Nama 32pt'] as $snk => $snv): ?>
                                    <option value="<?= $snk; ?>" <?= $formState['pg_size_nama'] === $snk ? 'selected' : ''; ?>><?= $snv; ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select class="pg-fc" name="pg_size_body" id="selPgSizeBody" title="Ukuran huruf Uraian">
                                <?php foreach (['10' => 'Isi 10pt', '11.5' => 'Isi 11.5pt', '13' => 'Isi 13pt'] as $sbk => $sbv): ?>
                                    <option value="<?= $sbk; ?>" <?= $formState['pg_size_body'] === $sbk ? 'selected' : ''; ?>><?= $sbv; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="pg-row2">
                    <div class="pg-field">
                        <label>Kode Surat (Perbup Bogor 29/2023) &amp; Nomor Piagam</label>
                        <?php $curPgKode = explode('/', (string)$formState['nomor_surat'])[0] ?? '400.3.5.4'; ?>
                        <select class="pg-fc" id="selPgKodeCepat" style="margin-bottom:5px;font-size:11.5px" title="Pilih cepat sub-kode SD 400.3.5">
                            <?php foreach ($kode_options as $grp): ?>
                                <optgroup label="<?= surat_h($grp['label']); ?>">
                                    <?php foreach ($grp['items'] as $kCode => $kDesc): ?>
                                        <option value="<?= surat_h($kCode); ?>" <?= $curPgKode === $kCode ? 'selected' : ''; ?>><?= surat_h($kDesc); ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        </select>
                        <div style="display:flex;gap:5px">
                            <input class="pg-fc" name="nomor_surat" id="inpPgNomor" value="<?= surat_h($formState['nomor_surat']); ?>">
                            <button type="button" class="pg-btn muted" id="btnPgResetNomor" style="height:37px;padding:0 10px" title="Gunakan nomor urut otomatis berikutnya">🔄</button>
                        </div>
                    </div>
                    <div class="pg-field">
                        <label>Tanggal Piagam</label>
                        <input class="pg-fc" type="date" name="tanggal_surat" id="inpPgTanggal" value="<?= surat_h($formState['tanggal_surat']); ?>">
                    </div>
                </div>

                <!-- Pilih Kelas & Siswa -->
                <div class="pg-sec-title">👤 Data Penerima Piagam</div>
                <div class="pg-row2">
                    <div class="pg-field">
                        <label>Filter Kelas</label>
                        <select class="pg-fc" name="id_kelas" id="selPgKelas">
                            <option value="0">Semua Kelas (<?= count($siswa_list); ?> siswa)</option>
                            <?php foreach ($kelas_list as $k): ?>
                                <option value="<?= (int)$k['id_kelas']; ?>"
                                        data-wali="<?= surat_h($k['wali_nama'] ?? ''); ?>"
                                        data-wali-nip="<?= surat_h($k['wali_nip'] ?? ''); ?>"
                                        <?= $formState['id_kelas'] === (int)$k['id_kelas'] ? 'selected' : ''; ?>>
                                    <?= surat_h($k['label']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="pg-field">
                        <label>Pilih Siswa</label>
                        <select class="pg-fc" name="id_siswa" id="selPgSiswa">
                            <option value="0">-- Pilih Siswa --</option>
                            <?php foreach ($siswa_list as $sw): ?>
                                <option value="<?= (int)$sw['id']; ?>" data-kelas-id="<?= (int)$sw['id_kls']; ?>" <?= $formState['id_siswa'] === (int)$sw['id'] ? 'selected' : ''; ?>>
                                    <?= surat_h($sw['nama']); ?> (<?= surat_h($sw['kelas']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="pg-row2">
                    <div class="pg-field"><label>Nama di Piagam</label><input class="pg-fc" name="pg_nama" id="inpPgNama" value="<?= surat_h($formState['pg_nama']); ?>"></div>
                    <div class="pg-field"><label>Keterangan / Kelas / NIS</label><input class="pg-fc" name="pg_identitas" id="inpPgIdentitas" value="<?= surat_h($formState['pg_identitas']); ?>"></div>
                </div>

                <!-- Foto Siswa untuk Piagam Modern / Klasik -->
                <div class="pg-photo-ctl">
                    <div class="pg-photo-thumb" id="pgFotoThumb">
                        <?php if ($formState['pg_foto'] !== ''): ?>
                            <img src="<?= surat_h($formState['pg_foto']); ?>" alt="Foto">
                        <?php else: ?>
                            <span>📷</span>
                        <?php endif; ?>
                    </div>
                    <div style="flex:1;min-width:0">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap;margin-bottom:4px">
                            <label class="pg-chk"><input type="checkbox" name="pg_show_foto" id="chkPgFoto" value="1" <?= $formState['pg_show_foto'] === '1' ? 'checked' : ''; ?>> Tampilkan Foto Siswa</label>
                            <select class="pg-fc" name="pg_foto_shape" id="selPgFotoShape" style="min-height:28px;height:28px;width:118px;padding:2px 6px;font-size:11.5px">
                                <option value="circle" <?= $formState['pg_foto_shape'] === 'circle' ? 'selected' : ''; ?>>Bingkai Bulat</option>
                                <option value="rect" <?= $formState['pg_foto_shape'] === 'rect' ? 'selected' : ''; ?>>Kotak 3×4</option>
                            </select>
                        </div>
                        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                            <label class="pg-pill" style="margin:0;cursor:pointer">
                                📁 Upload / Ganti Foto
                                <input type="file" id="inpPgFotoFile" accept="image/jpeg,image/png,image/webp" style="display:none">
                            </label>
                            <button type="button" class="pg-pill" id="btnClearPgFoto">✕ Hapus Foto</button>
                            <small id="lblPgFotoStatus" style="font-size:11px;opacity:0.78"><?= $formState['pg_foto'] !== '' ? 'Foto aktif' : 'Ambil otomatis / inisial nama'; ?></small>
                        </div>
                    </div>
                </div>

                <!-- Blok Kategori Peringkat -->
                <div id="blkKatPeringkat">
                    <div class="pg-sec-title" style="display:flex;justify-content:space-between;align-items:center">
                        <span>🏆 Pilihan Peringkat &amp; Leger</span>
                        <button type="button" class="pg-pill active" id="btnMuatTop3" title="Ambil otomatis Peringkat 1, 2, 3 kelas terpilih dari nilai e-Rapor">⚡ Muat Juara 1–3 Rapor</button>
                    </div>
                    <div class="pg-pills" id="pillsPeringkat">
                        <?php foreach ($presets['peringkat'] as $pr): ?>
                            <button type="button" class="pg-pill" data-rank-key="<?= surat_h($pr['key']); ?>"><?= surat_h($pr['key']); ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Blok Kategori Ekskul -->
                <div id="blkKatEkskul" style="display:none">
                    <div class="pg-sec-title">🥋 Pilih Bidang Ekskul / Lomba</div>
                    <div class="pg-pills" id="pillsEkskulBidang">
                        <?php foreach ($ekskul_list as $ek):
                            $ekLow = strtolower($ek['nama']);
                            $ekIcon = '🏅';
                            if (strpos($ekLow, 'pramuka') !== false) $ekIcon = '⚜️';
                            elseif (strpos($ekLow, 'drumband') !== false) $ekIcon = '🥁';
                            elseif (strpos($ekLow, 'kaligrafi') !== false) $ekIcon = '✒️';
                            elseif (strpos($ekLow, 'silat') !== false) $ekIcon = '🥋';
                        ?>
                            <button type="button" class="pg-pill"
                                    data-ek-nama="<?= surat_h($ek['nama']); ?>"
                                    data-pembina-id="<?= (int)$ek['pembina_id']; ?>"
                                    data-pembina="<?= surat_h($ek['pembina_nama']); ?>"
                                    data-pembina-nip="<?= surat_h($ek['pembina_nip']); ?>"
                                    data-emblem="<?= $ekIcon; ?>">
                                <?= $ekIcon; ?> <?= surat_h($ek['nama']); ?>
                            </button>
                        <?php endforeach; ?>
                        <?php foreach ($presets['ekskul_bidang'] as $eb):
                            $already = false;
                            foreach ($ekskul_list as $ek) {
                                if (stripos($ek['nama'], $eb['key']) !== false) { $already = true; break; }
                            }
                            if ($already) continue;
                        ?>
                            <button type="button" class="pg-pill"
                                    data-ek-nama="<?= surat_h($eb['key']); ?>"
                                    data-theme="<?= surat_h($eb['theme']); ?>"
                                    data-emblem="<?= surat_h($eb['emblem']); ?>">
                                <?= $eb['emblem']; ?> <?= surat_h($eb['key']); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <div class="pg-field">
                        <label>Nama Bidang / Ekskul / Lomba (Bisa Ketik Bebas)</label>
                        <input class="pg-fc" name="pg_bidang" id="inpPgBidang" value="<?= surat_h($formState['pg_bidang']); ?>" placeholder="Contoh: Ekstrakurikuler Pramuka / Lomba Kaligrafi">
                    </div>
                    <label style="display:block;font-size:11px;font-weight:800;color:var(--play-muted,#475569);margin-bottom:4px">PILIH CAPAIAN / PREDIKAT</label>
                    <div class="pg-pills" id="pillsEkskulCapaian">
                        <?php foreach ($presets['ekskul_capaian'] as $ec): ?>
                            <button type="button" class="pg-pill" data-cap-key="<?= surat_h($ec['key']); ?>"><?= surat_h($ec['key']); ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Redaksi Isi Piagam -->
                <div class="pg-sec-title">✍️ Teks &amp; Pita Penghargaan</div>
                <div class="pg-row2">
                    <div class="pg-field"><label>Judul Utama</label><input class="pg-fc" name="pg_judul" id="inpPgJudul" value="<?= surat_h($formState['pg_judul']); ?>"></div>
                    <div class="pg-field"><label>Subjudul Atas</label><input class="pg-fc" name="pg_subjudul" id="inpPgSubjudul" value="<?= surat_h($formState['pg_subjudul']); ?>"></div>
                </div>
                <div class="pg-field">
                    <label>Teks Pita Penghargaan (Ribbon Tengah)</label>
                    <input class="pg-fc" name="pg_badge" id="inpPgBadge" value="<?= surat_h($formState['pg_badge']); ?>">
                </div>
                <div class="pg-field">
                    <label>Kalimat Pengantar</label>
                    <input class="pg-fc" name="pg_pembuka" id="inpPgPembuka" value="<?= surat_h($formState['pg_pembuka']); ?>">
                </div>
                <div class="pg-field">
                    <label>Uraian Penghargaan</label>
                    <textarea class="pg-ta" name="pg_uraian" id="inpPgUraian"><?= surat_h($formState['pg_uraian']); ?></textarea>
                </div>

                <!-- Penandatangan & Opsi Tampil -->
                <div class="pg-sec-title">🔏 Penandatangan &amp; Ornamen</div>
                <div class="pg-row2">
                    <div class="pg-field">
                        <label>Mode Tanda Tangan</label>
                        <select class="pg-fc" name="pg_ttd_mode" id="selPgTtdMode">
                            <option value="pembina" <?= $formState['pg_ttd_mode'] === 'pembina' ? 'selected' : ''; ?>>Guru / Pembina Ekskul Saja</option>
                            <option value="duo" <?= $formState['pg_ttd_mode'] === 'duo' ? 'selected' : ''; ?>>2 Penandatangan (Guru Ekskul/Wali + Kepsek)</option>
                            <option value="kepsek" <?= $formState['pg_ttd_mode'] === 'kepsek' ? 'selected' : ''; ?>>Kepala Sekolah Saja</option>
                        </select>
                    </div>
                    <div class="pg-field" id="blkPgTtd2Label">
                        <label id="lblPgTtd2Jab">Jabatan Guru Ekskul / Wali</label>
                        <input class="pg-fc" name="pg_ttd2_label" id="inpPgTtd2Label" value="<?= surat_h($formState['pg_ttd2_label']); ?>">
                    </div>
                </div>
                <div class="pg-field" id="blkPgPickGuruTtd2">
                    <label>Ambil dari Data Guru / Pembina Ekskul (Opsional)</label>
                    <select class="pg-fc" id="selPgGuruTtd2">
                        <option value="0">-- Pilih Guru / Pembina (atau ketik manual di bawah) --</option>
                        <?php foreach ($guru_list as $g): ?>
                            <option value="<?= (int)$g['id']; ?>">
                                <?= surat_h($g['nama']); ?> (<?= surat_h($g['jabatan']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="pg-row2" id="blkPgTtd2Bio">
                    <div class="pg-field"><label id="lblPgTtd2Nama">Nama Guru Ekskul / Wali</label><input class="pg-fc" name="pg_ttd2_nama" id="inpPgTtd2Nama" value="<?= surat_h($formState['pg_ttd2_nama']); ?>" placeholder="Nama Guru / Pelatih Ekskul"></div>
                    <div class="pg-field"><label>NIP / NUPTK (Opsional)</label><input class="pg-fc" name="pg_ttd2_nip" id="inpPgTtd2Nip" value="<?= surat_h($formState['pg_ttd2_nip']); ?>" placeholder="Kosongkan jika non-NIP"></div>
                </div>

                <div class="pg-chk-grid">
                    <label class="pg-chk"><input type="checkbox" name="pg_show_kop" id="chkPgKop" value="1" <?= $formState['pg_show_kop'] === '1' ? 'checked' : ''; ?>> Tampilkan KOP Sekolah</label>
                    <label class="pg-chk"><input type="checkbox" name="pg_show_nomor" id="chkPgNomor" value="1" <?= $formState['pg_show_nomor'] === '1' ? 'checked' : ''; ?>> Tampilkan Nomor Piagam</label>
                    <label class="pg-chk"><input type="checkbox" name="pg_show_wm" id="chkPgWm" value="1" <?= $formState['pg_show_wm'] === '1' ? 'checked' : ''; ?>> Watermark Logo Sekolah</label>
                    <label class="pg-chk"><input type="checkbox" name="pg_show_medal" id="chkPgMedal" value="1" <?= $formState['pg_show_medal'] === '1' ? 'checked' : ''; ?>> Stempel Medali Emas SVG</label>
                </div>

                <!-- Tombol Aksi + Antrean Cetak Kolektif -->
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">
                    <button type="submit" class="pg-btn save" style="flex:1 1 150px">💾 Simpan Satuan</button>
                    <button type="button" class="pg-btn gold" id="btnAddToBatch" style="flex:1 1 170px">+ Tambah ke Antrean Cetak</button>
                </div>

                <div class="pg-queue-box" id="pgQueueBox" style="display:none">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                        <strong style="font-size:12.5px">📚 Antrean Cetak Banyak (<span id="pgQueueCount">0</span>)</strong>
                        <div style="display:flex;gap:6px">
                            <button type="button" class="pg-pill" id="btnClearBatch">🧹 Kosongkan</button>
                            <button type="button" class="pg-pill active" id="btnSaveBatch">💾 Simpan Semua ke Arsip</button>
                        </div>
                    </div>
                    <div id="pgQueueList"></div>
                </div>
            </form>

            <form method="post" id="pgBatchSaveForm" style="display:none">
                <input type="hidden" name="aksi" value="simpan_piagam_batch">
                <input type="hidden" name="batch_json" id="inpBatchJson" value="">
            </form>
        </section>

        <!-- PANEL PRATINJAU KANAN -->
        <section class="pg-card preview-host">
            <div class="no-print" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px">
                <h2 style="margin:0">🖼️ Pratinjau Piagam (<span id="lblPrevMeta">A4 Landscape</span>)</h2>
                <button type="button" class="pg-btn print" id="btnPrintPiagamSide">🖨️ Cetak / Simpan PDF</button>
            </div>
            <div class="pg-stage" id="pgStage"></div>
        </section>
    </div>

    <!-- ARSIP PIAGAM TERSIMPAN -->
    <section class="pg-card no-print">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
            <h2 style="margin:0">🗂️ Arsip Piagam Penghargaan (<?= count($arsip_list); ?>)</h2>
            <input type="search" id="pgArsipSearch" class="pg-fc" placeholder="🔍 Cari nama siswa, prestasi, atau ekskul..." style="width:290px;max-width:100%">
        </div>
        <div class="pg-table-wrap">
            <table class="pg-table" id="pgArsipTable">
                <thead>
                    <tr>
                        <th style="width:40px">#</th>
                        <th>Tanggal</th>
                        <th>Nomor Piagam</th>
                        <th>Nama Penerima</th>
                        <th>Prestasi / Penghargaan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($arsip_list as $idx => $ar):
                        $hay = strtolower($ar['nomor_surat'] . ' ' . $ar['kepada'] . ' ' . $ar['perihal']);
                        $canDel = ($user_role === 'admin' || $user_role === 'operator' || (int)$ar['created_by'] === $uid_by);
                    ?>
                    <tr data-pg-search="<?= surat_h($hay); ?>">
                        <td><?= $idx + 1; ?></td>
                        <td style="white-space:nowrap"><?= surat_h(surat_tgl_indo($ar['tanggal_surat'])); ?></td>
                        <td style="white-space:nowrap"><strong><?= surat_h($ar['nomor_surat']); ?></strong></td>
                        <td><strong><?= surat_h($ar['kepada']); ?></strong></td>
                        <td><?= surat_h($ar['perihal']); ?></td>
                        <td style="white-space:nowrap">
                            <div style="display:flex;gap:5px">
                                <a class="pg-btn muted" style="height:32px;padding:0 11px;font-size:12px" href="?id=<?= (int)$ar['id_surat']; ?>">✏️ Buka</a>
                                <a class="pg-btn print" style="height:32px;padding:0 11px;font-size:12px" href="?id=<?= (int)$ar['id_surat']; ?>&amp;autoprint=1">🖨️ Cetak</a>
                                <?php if ($canDel): ?>
                                    <form method="post" style="display:inline" onsubmit="return confirm('Hapus arsip piagam ini?')">
                                        <input type="hidden" name="aksi" value="hapus_piagam">
                                        <input type="hidden" name="del_id_surat" value="<?= (int)$ar['id_surat']; ?>">
                                        <button type="submit" class="pg-btn danger">🗑️ Hapus</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (!$arsip_list): ?>
                        <tr><td colspan="6" style="text-align:center;padding:24px;opacity:0.75">Belum ada piagam tersimpan di arsip.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
</main>

<script>
(function () {
    const THEMES  = <?= json_encode($themes, JSON_UNESCAPED_UNICODE); ?>;
    const PRESETS = <?= json_encode($presets, JSON_UNESCAPED_UNICODE); ?>;
    const FONTS   = <?= json_encode($fonts, JSON_UNESCAPED_UNICODE); ?>;
    const SISWA_DATA = <?= json_encode($siswa_list, JSON_UNESCAPED_UNICODE); ?>;
    const GURU_DATA  = <?= json_encode($guru_list, JSON_UNESCAPED_UNICODE); ?>;
    const LOGIN_GURU_ID = <?= (int)($_SESSION['id_guru'] ?? 0); ?>;
    const KOP_META = <?= json_encode([
        'baris1'         => trim((string)$kop['kop_baris_1']) . (!empty($kop['kop_baris_2']) ? (' · ' . trim((string)$kop['kop_baris_2'])) : ''),
        'nama_sekolah'   => (string)$kop['kop_baris_3'],
        'alamat'         => (string)$kop['kop_alamat'],
        'tempat_ttd'     => (string)($kop['tempat_ttd'] ?: 'Cigombong'),
        'kepala_sekolah' => (string)($kop['kepala_sekolah'] ?: ''),
        'nip_kepala'     => (string)($kop['nip_kepala'] ?: ''),
        'logo_kiri'      => $logo_kiri_url,
        'logo_kanan'     => $logo_kanan_url,
        'tahun_ajaran'   => $tahun_ajaran_str,
        'semester'       => $semester_str,
        'next_nomor'     => $nextNomor,
        'kode_piagam'    => surat_kode_by_jenis('piagam', $kop),
        'npsn'           => (string)($kop['npsn_nomor'] ?? '20201005'),
    ], JSON_UNESCAPED_UNICODE); ?>;
    const PG_LOADED = <?= $loaded_row ? 'true' : 'false'; ?>;
    let pgUserEditedNomor = PG_LOADED;

    const siswaById = {};
    SISWA_DATA.forEach(function (s) { siswaById[String(s.id)] = s; });
    const guruById = {};
    GURU_DATA.forEach(function (g) { guruById[String(g.id)] = g; });

    const elKat       = document.getElementById('inpPgKategori');
    const elGaya      = document.getElementById('inpPgGaya');
    const elFotoVal   = document.getElementById('inpPgFotoVal');
    const elPred      = document.getElementById('inpPgPredikat');
    const elEmblem    = document.getElementById('inpPgEmblem');
    const selTema     = document.getElementById('selPgTema');
    const selFont     = document.getElementById('selPgFont');
    const selSizeNama = document.getElementById('selPgSizeNama');
    const selSizeBody = document.getElementById('selPgSizeBody');
    const selKertas   = document.getElementById('selPgKertas');
    const inpNomor      = document.getElementById('inpPgNomor');
    const selPgKode     = document.getElementById('selPgKodeCepat');
    const inpTanggal    = document.getElementById('inpPgTanggal');
    const selKelas    = document.getElementById('selPgKelas');
    const selSiswa    = document.getElementById('selPgSiswa');
    const inpNama     = document.getElementById('inpPgNama');
    const inpIdt      = document.getElementById('inpPgIdentitas');
    const inpBidang   = document.getElementById('inpPgBidang');
    const inpJudul    = document.getElementById('inpPgJudul');
    const inpSubjudul = document.getElementById('inpPgSubjudul');
    const inpBadge    = document.getElementById('inpPgBadge');
    const inpPembuka  = document.getElementById('inpPgPembuka');
    const inpUraian   = document.getElementById('inpPgUraian');
    const selTtdMode  = document.getElementById('selPgTtdMode');
    const selGuruTtd2 = document.getElementById('selPgGuruTtd2');
    const inpTtd2Lbl  = document.getElementById('inpPgTtd2Label');
    const inpTtd2Nm   = document.getElementById('inpPgTtd2Nama');
    const inpTtd2Nip  = document.getElementById('inpPgTtd2Nip');
    const chkFoto     = document.getElementById('chkPgFoto');
    const selFotoShape= document.getElementById('selPgFotoShape');
    const chkKop      = document.getElementById('chkPgKop');
    const chkNomor    = document.getElementById('chkPgNomor');
    const chkWm       = document.getElementById('chkPgWm');
    const chkMedal    = document.getElementById('chkPgMedal');
    const dynCss      = document.getElementById('piagamDynamicPageSize');
    const stageEl     = document.getElementById('pgStage');

    const batchQueue = [];
    let currentSiswaKelasLabel = 'Kelas I';

    function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function fmtTglIndo(iso) {
        if (!iso) return '-';
        const p = String(iso).split('-');
        if (p.length !== 3) return iso;
        const b = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        return parseInt(p[2], 10) + ' ' + (b[parseInt(p[1], 10)] || p[1]) + ' ' + p[0];
    }

    function expandPiagamTokens(tpl, overrideKelas, overrideBidang) {
        const kls = overrideKelas || currentSiswaKelasLabel || 'Kelas';
        const bdg = overrideBidang || (inpBidang ? inpBidang.value.trim() : '') || 'Ekstrakurikuler';
        return String(tpl || '')
            .replace(/\{KELAS\}/g, kls)
            .replace(/\{BIDANG\}/g, bdg)
            .replace(/\{SEMESTER\}/g, KOP_META.semester)
            .replace(/\{TAHUN_AJARAN\}/g, KOP_META.tahun_ajaran);
    }

    function readCurrentItem() {
        return {
            nomor_surat:   inpNomor ? inpNomor.value : '',
            tanggal_surat: inpTanggal ? inpTanggal.value : '',
            pg_kategori:   elKat ? elKat.value : 'peringkat',
            pg_gaya:       elGaya ? elGaya.value : 'klasik',
            pg_tema:       selTema ? selTema.value : 'emas_klasik',
            pg_font:       selFont ? selFont.value : 'serif_klasik',
            pg_size_nama:  selSizeNama ? selSizeNama.value : '24',
            pg_size_body:  selSizeBody ? selSizeBody.value : '11.5',
            pg_kertas:     selKertas ? selKertas.value : 'A4_L',
            pg_judul:      inpJudul ? inpJudul.value : 'PIAGAM PENGHARGAAN',
            pg_subjudul:   inpSubjudul ? inpSubjudul.value : '',
            pg_pembuka:    inpPembuka ? inpPembuka.value : '',
            id_kelas:      selKelas ? parseInt(selKelas.value || '0', 10) : 0,
            id_siswa:      selSiswa ? parseInt(selSiswa.value || '0', 10) : 0,
            pg_nama:       inpNama ? inpNama.value : '',
            pg_identitas:  inpIdt ? inpIdt.value : '',
            pg_bidang:     inpBidang ? inpBidang.value : '',
            pg_predikat:   elPred ? elPred.value : '',
            pg_badge:      inpBadge ? inpBadge.value : '',
            pg_uraian:     inpUraian ? inpUraian.value : '',
            pg_emblem:     elEmblem ? elEmblem.value : '🏆',
            pg_foto:       elFotoVal ? elFotoVal.value : '',
            pg_show_foto:  (chkFoto && chkFoto.checked) ? 1 : 0,
            pg_foto_shape: selFotoShape ? selFotoShape.value : 'circle',
            pg_show_kop:   (chkKop && chkKop.checked) ? 1 : 0,
            pg_show_nomor: (chkNomor && chkNomor.checked) ? 1 : 0,
            pg_show_wm:    (chkWm && chkWm.checked) ? 1 : 0,
            pg_show_medal: (chkMedal && chkMedal.checked) ? 1 : 0,
            pg_ttd_mode:   selTtdMode ? selTtdMode.value : 'duo',
            pg_ttd2_label: inpTtd2Lbl ? inpTtd2Lbl.value : 'Wali Kelas',
            pg_ttd2_nama:  inpTtd2Nm ? inpTtd2Nm.value : '',
            pg_ttd2_nip:   inpTtd2Nip ? inpTtd2Nip.value : '',
        };
    }

    function cornerSvg() {
        return '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.2">'
            + '<path d="M4 58V14C4 8.5 8.5 4 14 4H58"/>'
            + '<path d="M12 46V16C12 13.8 13.8 12 16 12H46" opacity="0.75"/>'
            + '<circle cx="14" cy="14" r="4" fill="currentColor"/>'
            + '<path d="M26 4C26 11 19 16 14 14M4 26C11 26 16 19 14 14" opacity="0.8"/>'
            + '</svg>';
    }

    function medalSvg(theme) {
        return '<svg width="84" height="84" viewBox="0 0 100 100" fill="none">'
            + '<path d="M36 62L28 94L43 84L50 96L50 64" fill="' + theme.primary + '"/>'
            + '<path d="M64 62L72 94L57 84L50 96L50 64" fill="' + theme.accent + '"/>'
            + '<circle cx="50" cy="40" r="28" fill="' + theme.accent + '" stroke="' + theme.primary + '" stroke-width="3"/>'
            + '<circle cx="50" cy="40" r="21" fill="' + theme.soft + '" stroke="' + theme.accent + '" stroke-width="1.8" stroke-dasharray="3 2"/>'
            + '<path d="M50 24L54.6 33.4L65 34.9L57.5 42.2L59.3 52.5L50 47.6L40.7 52.5L42.5 42.2L35 34.9L45.4 33.4Z" fill="' + theme.primary + '"/>'
            + '</svg>';
    }

    function buildCertificateHtml(item) {
        const tm = THEMES[item.pg_tema] || THEMES.emas_klasik;
        const fm = FONTS[item.pg_font] || FONTS.serif_klasik;
        const baseNamePt = parseFloat(item.pg_size_nama || '24') || 24;
        const scaledNamePt = (baseNamePt * (fm.name_scale || 1)).toFixed(1);
        const bodyPt = parseFloat(item.pg_size_body || '11.5') || 11.5;
        const nameWeight = (fm.name_scale && fm.name_scale > 1.1) ? '500' : '800';
        const styleVars = '--pg-primary:' + tm.primary
            + ';--pg-accent:' + tm.accent
            + ';--pg-soft:' + tm.soft
            + ';--pg-bg:' + tm.bg
            + ';--pg-ink:' + tm.ink
            + ';--pg-font-title:' + fm.title
            + ';--pg-font-name:' + fm.name
            + ';--pg-font-body:' + fm.body
            + ';--pg-name-size:' + scaledNamePt + 'pt'
            + ';--pg-name-style:' + (fm.name_italic ? 'italic' : 'normal')
            + ';--pg-name-weight:' + nameWeight
            + ';--pg-body-size:' + bodyPt + 'pt;';

        const showKop = !!item.pg_show_kop;
        const showNom = !!item.pg_show_nomor && !!item.nomor_surat;
        const showWm  = !!item.pg_show_wm && !!KOP_META.logo_kiri;
        const showMdl = !!item.pg_show_medal;
        const ttdMode = item.pg_ttd_mode || 'duo';
        const isDuo   = ttdMode === 'duo';

        let kopHtml = '';
        if (showKop) {
            kopHtml = '<div class="pg-layer pg-kop-bar">'
                + '<div class="pg-kop-logo">' + (KOP_META.logo_kiri ? '<img src="' + esc(KOP_META.logo_kiri) + '" alt="Logo">' : '') + '</div>'
                + '<div class="pg-kop-meta">'
                + '<div class="l1">' + esc(KOP_META.baris1) + '</div>'
                + '<div class="l2">' + esc(KOP_META.nama_sekolah) + '</div>'
                + (KOP_META.alamat ? '<div class="l3">' + esc(KOP_META.alamat) + '</div>' : '')
                + '</div>'
                + '<div class="pg-kop-logo">' + (KOP_META.logo_kanan ? '<img src="' + esc(KOP_META.logo_kanan) + '" alt="Logo Kanan">' : '') + '</div>'
                + '</div>';
        }

        const tglTxt = KOP_META.tempat_ttd + ', ' + fmtTglIndo(item.tanggal_surat);
        const guruBlockHtml = function (withDateTop) {
            return '<div class="pg-sign-col">'
                + '<div>' + (withDateTop ? esc(tglTxt) : 'Mengetahui,') + '</div>'
                + '<div>' + esc(item.pg_ttd2_label || 'Pembina Ekstrakurikuler') + '</div>'
                + '<div class="pg-sign-gap"></div>'
                + '<div class="pg-sign-name">' + esc(item.pg_ttd2_nama || '________________________') + '</div>'
                + '<div>' + (item.pg_ttd2_nip ? 'NIP. ' + esc(item.pg_ttd2_nip) : '&nbsp;') + '</div>'
                + '</div>';
        };
        const kepsekBlockHtml = '<div class="pg-sign-col">'
            + '<div>' + esc(tglTxt) + '</div>'
            + '<div>Kepala ' + esc(KOP_META.nama_sekolah) + '</div>'
            + '<div class="pg-sign-gap"></div>'
            + '<div class="pg-sign-name">' + esc(KOP_META.kepala_sekolah || '________________________') + '</div>'
            + '<div>NIP. ' + esc(KOP_META.nip_kepala || '-') + '</div>'
            + '</div>';

        let ttdLeftHtml = '<div class="pg-sign-col"></div>';
        let ttdRightHtml = kepsekBlockHtml;
        if (ttdMode === 'pembina') {
            ttdRightHtml = guruBlockHtml(true);
        } else if (ttdMode === 'duo') {
            ttdLeftHtml = guruBlockHtml(false);
            ttdRightHtml = kepsekBlockHtml;
        }

        const badgeText = item.pg_badge ? ((item.pg_emblem ? item.pg_emblem + ' ' : '') + item.pg_badge) : '';
        const gaya = item.pg_gaya || 'klasik';
        const showFoto = !!item.pg_show_foto;
        const fotoShape = item.pg_foto_shape === 'rect' ? 'rect' : 'circle';

        function buildFotoFrameHtml(extraStyle) {
            if (!showFoto) return '';
            const nmParts = String(item.pg_nama || 'S').trim().split(/\s+/);
            const initials = ((nmParts[0] ? nmParts[0][0] : 'S') + (nmParts[1] ? nmParts[1][0] : '')).toUpperCase();
            let inner = '<span class="pg-foto-initials">' + esc(initials) + '</span>';
            if (item.pg_foto) {
                inner = '<img src="' + esc(item.pg_foto) + '" alt="Foto ' + esc(item.pg_nama) + '" onerror="this.style.display=\'none\';if(this.nextElementSibling)this.nextElementSibling.style.display=\'inline-flex\';">'
                    + '<span class="pg-foto-initials" style="display:none">' + esc(initials) + '</span>';
            }
            return '<div class="pg-foto-frame ' + fotoShape + '"' + (extraStyle ? ' style="' + extraStyle + '"' : '') + '>' + inner + '</div>';
        }

        const footerHtml = '<div class="pg-layer pg-footer-grid' + (isDuo ? '' : ' single') + '">'
            + ttdLeftHtml
            + '<div class="pg-seal-col">' + (showMdl ? medalSvg(tm) : '') + '</div>'
            + ttdRightHtml
            + '</div>';

        const titleHtml = '<div class="pg-layer pg-title-wrap">'
            + (item.pg_subjudul ? '<div class="pg-title-sub">' + esc(item.pg_subjudul) + '</div>' : '')
            + '<h3 class="pg-title-main">' + esc(item.pg_judul || 'PIAGAM PENGHARGAAN') + '</h3>'
            + (showNom ? '<div class="pg-nom">Nomor : ' + esc(item.nomor_surat) + '</div>' : '')
            + '</div>';

        if (gaya === 'modern_geometris') {
            const geoSvg = '<svg class="pg-mod-geo-svg" viewBox="0 0 1000 700" preserveAspectRatio="none">'
                + '<polygon points="0,0 245,0 0,210" fill="' + tm.primary + '"/>'
                + '<polygon points="0,0 165,0 0,145" fill="' + tm.accent + '" opacity="0.92"/>'
                + '<polygon points="245,0 280,0 0,240 0,210" fill="' + tm.accent + '" opacity="0.45"/>'
                + '<polygon points="1000,700 755,700 1000,490" fill="' + tm.primary + '"/>'
                + '<polygon points="1000,700 835,700 1000,555" fill="' + tm.accent + '" opacity="0.92"/>'
                + '<polygon points="755,700 720,700 1000,460 1000,490" fill="' + tm.accent + '" opacity="0.45"/>'
                + '</svg>';
            const fotoEl = buildFotoFrameHtml('');
            return '<article class="pg-sheet style-modern_geometris sz-' + esc(item.pg_kertas) + '" style="' + styleVars + '">'
                + '<div class="pg-mod-geo-canvas">'
                + geoSvg
                + '<div class="pg-mod-geo-inner">'
                + (showWm ? '<div class="pg-wm"><img src="' + esc(KOP_META.logo_kiri) + '" alt="WM"></div>' : '')
                + (kopHtml || '<div class="pg-layer"></div>')
                + titleHtml
                + '<div class="pg-layer pg-mod-hero' + (showFoto ? ' has-foto' : '') + '">'
                + (showFoto ? '<div style="display:flex;align-items:center;justify-content:center">' + fotoEl + '</div>' : '')
                + '<div style="flex:1;min-width:0">'
                + '<div class="pg-pembuka">' + esc(item.pg_pembuka) + '</div>'
                + '<div class="pg-penerima">' + esc(item.pg_nama || 'Nama Peserta Didik') + '</div>'
                + (item.pg_identitas ? '<div class="pg-identitas">' + esc(item.pg_identitas) + '</div>' : '')
                + (badgeText ? '<div><div class="pg-badge-ribbon">' + esc(badgeText) + '</div></div>' : '')
                + '<div class="pg-uraian">' + esc(item.pg_uraian) + '</div>'
                + '</div>'
                + '</div>'
                + footerHtml
                + '</div></div></article>';
        }

        if (gaya === 'modern_spotlight') {
            const uidGrad = 'pgGrad_' + Math.random().toString(36).slice(2, 8);
            const railBg = '<svg class="pg-mod-side-rail-bg" viewBox="0 0 200 700" preserveAspectRatio="none">'
                + '<defs><linearGradient id="' + uidGrad + '" x1="0" y1="0" x2="0" y2="1">'
                + '<stop offset="0%" stop-color="' + tm.primary + '"/>'
                + '<stop offset="100%" stop-color="' + tm.accent + '"/>'
                + '</linearGradient></defs>'
                + '<rect x="0" y="0" width="200" height="700" fill="url(#' + uidGrad + ')"/>'
                + '<circle cx="100" cy="140" r="140" fill="#ffffff" opacity="0.06"/>'
                + '<circle cx="120" cy="590" r="110" fill="#ffffff" opacity="0.06"/>'
                + '</svg>';
            const fotoRail = showFoto
                ? buildFotoFrameHtml('box-shadow:0 0 0 4px #ffffff, 0 10px 24px rgba(0,0,0,0.28);margin:6px 0;')
                : '<div style="font-size:38pt;line-height:1">' + esc(item.pg_emblem || '🏆') + '</div>';
            const sideLogo = KOP_META.logo_kiri
                ? '<div style="width:20mm;height:20mm;border-radius:50%;background:rgba(255,255,255,0.95);padding:3px;display:flex;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(0,0,0,0.2)"><img src="' + esc(KOP_META.logo_kiri) + '" style="max-width:17mm;max-height:17mm;object-fit:contain" alt="Logo"></div>'
                : '<div></div>';
            return '<article class="pg-sheet style-modern_spotlight sz-' + esc(item.pg_kertas) + '" style="' + styleVars + '">'
                + '<div class="pg-mod-side-wrap">'
                + '<aside class="pg-mod-side-rail">'
                + railBg
                + sideLogo
                + '<div style="display:flex;flex-direction:column;align-items:center;gap:8px;text-align:center">'
                + fotoRail
                + '<div style="font-size:8.5pt;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;opacity:0.92;color:#ffffff">PIAGAM PRESTASI</div>'
                + '</div>'
                + '<div class="pg-mod-side-year">' + esc(KOP_META.tahun_ajaran || '') + '</div>'
                + '</aside>'
                + '<div class="pg-mod-side-main">'
                + (showWm ? '<div class="pg-wm"><img src="' + esc(KOP_META.logo_kiri) + '" alt="WM"></div>' : '')
                + (kopHtml || '<div class="pg-layer"></div>')
                + titleHtml
                + '<div class="pg-layer">'
                + '<div class="pg-pembuka">' + esc(item.pg_pembuka) + '</div>'
                + '<div class="pg-penerima">' + esc(item.pg_nama || 'Nama Peserta Didik') + '</div>'
                + (item.pg_identitas ? '<div class="pg-identitas">' + esc(item.pg_identitas) + '</div>' : '')
                + (badgeText ? '<div><div class="pg-badge-ribbon">' + esc(badgeText) + '</div></div>' : '')
                + '<div class="pg-uraian">' + esc(item.pg_uraian) + '</div>'
                + '</div>'
                + footerHtml
                + '</div></div></article>';
        }

        if (gaya === 'modern_digital') {
            const uidDig = 'pgDig_' + Math.random().toString(36).slice(2, 8);
            const digHeaderSvg = '<svg viewBox="0 0 1000 120" preserveAspectRatio="none" style="position:absolute;inset:0;width:100%;height:100%;z-index:0;pointer-events:none;">'
                + '<defs><linearGradient id="' + uidDig + '_hd" x1="0" y1="0" x2="1" y2="1">'
                + '<stop offset="0%" stop-color="#060D1A"/>'
                + '<stop offset="38%" stop-color="#0F172A"/>'
                + '<stop offset="72%" stop-color="#1E3A8A"/>'
                + '<stop offset="100%" stop-color="' + tm.primary + '"/>'
                + '</linearGradient></defs>'
                + '<path d="M0 0 H1000 V92 Q740 120 500 104 Q240 88 0 108 Z" fill="url(#' + uidDig + '_hd)"/>'
                + '<path d="M0 108 Q240 88 500 104 Q740 120 1000 92" fill="none" stroke="#00e5ff" stroke-width="3.2" stroke-opacity="0.88"/>'
                + '<circle cx="90" cy="24" r="78" fill="#00e5ff" opacity="0.13"/>'
                + '<circle cx="890" cy="22" r="95" fill="#00e5ff" opacity="0.18"/>'
                + '<circle cx="720" cy="70" r="65" fill="#7c3aed" opacity="0.22"/>'
                + '<path d="M18 32 H96 L112 48 H155" fill="none" stroke="#00e5ff" stroke-width="1.2" stroke-opacity="0.38"/>'
                + '<circle cx="155" cy="48" r="2.6" fill="#00e5ff" opacity="0.55"/>'
                + '<path d="M982 34 H898 L880 52 H840" fill="none" stroke="#00e5ff" stroke-width="1.2" stroke-opacity="0.38"/>'
                + '<circle cx="840" cy="52" r="2.6" fill="#00e5ff" opacity="0.55"/>'
                + '</svg>';
            const digBodySvg = '<svg class="pg-mod-dig-svgbg" viewBox="0 0 1000 700" preserveAspectRatio="none">'
                + '<circle cx="930" cy="180" r="170" fill="#00b4d8" opacity="0.09"/>'
                + '<circle cx="70" cy="540" r="190" fill="#38bdf8" opacity="0.11"/>'
                + '<circle cx="830" cy="580" r="130" fill="#7c3aed" opacity="0.06"/>'
                + '<path d="M30 165 H78 L96 183 H130" fill="none" stroke="' + tm.primary + '" stroke-width="1.2" stroke-opacity="0.22"/>'
                + '<circle cx="130" cy="183" r="3" fill="' + tm.primary + '" opacity="0.28"/>'
                + '<path d="M970 595 H918 L900 577 H862" fill="none" stroke="#00b4d8" stroke-width="1.2" stroke-opacity="0.24"/>'
                + '<circle cx="862" cy="577" r="3" fill="#00b4d8" opacity="0.32"/>'
                + '<rect x="14" y="14" width="972" height="672" rx="16" fill="none" stroke="#38bdf8" stroke-width="1.5" stroke-opacity="0.35"/>'
                + '</svg>';
            const digFootSvg = '<svg viewBox="0 0 1000 32" preserveAspectRatio="none" style="position:absolute;inset:0;width:100%;height:100%;z-index:0;pointer-events:none;">'
                + '<defs><linearGradient id="' + uidDig + '_ft" x1="0" y1="0" x2="1" y2="0">'
                + '<stop offset="0%" stop-color="#060D1A"/>'
                + '<stop offset="50%" stop-color="#1E3A8A"/>'
                + '<stop offset="100%" stop-color="' + tm.primary + '"/>'
                + '</linearGradient></defs>'
                + '<rect x="0" y="0" width="1000" height="32" fill="url(#' + uidDig + '_ft)"/>'
                + '<line x1="0" y1="1.5" x2="1000" y2="1.5" stroke="#00e5ff" stroke-width="2" stroke-opacity="0.82"/>'
                + '</svg>';
            const digHeaderContent = kopHtml || ('<div class="pg-mod-dig-compact-top">'
                + '<span style="font-weight:800;letter-spacing:1.5px;font-size:10.5pt;font-family:\'Orbitron\',\'Plus Jakarta Sans\',sans-serif;">' + esc(KOP_META.nama_sekolah) + '</span>'
                + '<span style="font-size:8.5pt;font-weight:700;padding:3px 12px;border-radius:999px;background:rgba(255,255,255,0.14);border:1px solid rgba(0,229,255,0.45);color:#e0f2fe;">SICIBU DIGITAL AWARD</span>'
                + '</div>');
            const fotoDigEl = showFoto
                ? ('<div class="pg-mod-dig-foto-col">'
                    + buildFotoFrameHtml('border:3px solid #ffffff;box-shadow:0 0 0 3px #00e5ff, 0 10px 24px rgba(2,132,199,0.28);')
                    + '<div class="pg-mod-dig-foto-pill">' + esc((item.pg_emblem || '🏆') + ' ' + (item.pg_kategori === 'ekskul' ? 'EKSKUL' : 'BERPRESTASI')) + '</div>'
                    + '</div>')
                : '';
            return '<article class="pg-sheet style-modern_digital sz-' + esc(item.pg_kertas) + '" style="' + styleVars + '">'
                + '<div class="pg-mod-dig-canvas">'
                + digBodySvg
                + (showWm ? '<div class="pg-wm"><img src="' + esc(KOP_META.logo_kiri) + '" alt="WM"></div>' : '')
                + '<header class="pg-mod-dig-header">' + digHeaderSvg + digHeaderContent + '</header>'
                + '<div class="pg-mod-dig-body">'
                + titleHtml
                + '<div class="pg-layer pg-mod-dig-hero' + (showFoto ? ' has-foto' : '') + '">'
                + fotoDigEl
                + '<div style="flex:1;min-width:0">'
                + '<div class="pg-pembuka">' + esc(item.pg_pembuka) + '</div>'
                + '<div class="pg-penerima">' + esc(item.pg_nama || 'Nama Peserta Didik') + '</div>'
                + (item.pg_identitas ? '<div class="pg-identitas">' + esc(item.pg_identitas) + '</div>' : '')
                + (badgeText ? '<div><div class="pg-badge-ribbon">' + esc(badgeText) + '</div></div>' : '')
                + '<div class="pg-uraian">' + esc(item.pg_uraian) + '</div>'
                + '</div>'
                + '</div>'
                + footerHtml
                + '</div>'
                + '<footer class="pg-mod-dig-footwave">'
                + digFootSvg
                + '<span style="color:#7dd3fc;">SICIBU · ' + esc(KOP_META.nama_sekolah) + '</span>'
                + '<span>' + esc(KOP_META.tahun_ajaran ? 'TAHUN AJARAN ' + KOP_META.tahun_ajaran : 'PIAGAM DIGITAL RESMI') + '</span>'
                + '</footer>'
                + '</div></article>';
        }

        const klasikHeroHtml = showFoto
            ? ('<div class="pg-layer pg-klasik-hero has-foto">'
                + buildFotoFrameHtml('')
                + '<div style="flex:1;min-width:0">'
                + '<div class="pg-pembuka">' + esc(item.pg_pembuka) + '</div>'
                + '<div class="pg-penerima">' + esc(item.pg_nama || 'Nama Peserta Didik') + '</div>'
                + (item.pg_identitas ? '<div class="pg-identitas">' + esc(item.pg_identitas) + '</div>' : '')
                + '</div></div>'
                + '<div class="pg-layer pg-body-wrap">'
                + (badgeText ? '<div><div class="pg-badge-ribbon">' + esc(badgeText) + '</div></div>' : '')
                + '<div class="pg-uraian">' + esc(item.pg_uraian) + '</div>'
                + '</div>')
            : ('<div class="pg-layer pg-body-wrap">'
                + '<div class="pg-pembuka">' + esc(item.pg_pembuka) + '</div>'
                + '<div class="pg-penerima">' + esc(item.pg_nama || 'Nama Peserta Didik') + '</div>'
                + (item.pg_identitas ? '<div class="pg-identitas">' + esc(item.pg_identitas) + '</div>' : '')
                + (badgeText ? '<div><div class="pg-badge-ribbon">' + esc(badgeText) + '</div></div>' : '')
                + '<div class="pg-uraian">' + esc(item.pg_uraian) + '</div>'
                + '</div>');

        return '<article class="pg-sheet sz-' + esc(item.pg_kertas) + '" style="' + styleVars + '">'
            + '<div class="pg-frame-outer"><div class="pg-frame-mid"><div class="pg-frame-inner">'
            + '<div class="pg-corner tl">' + cornerSvg() + '</div>'
            + '<div class="pg-corner tr">' + cornerSvg() + '</div>'
            + '<div class="pg-corner bl">' + cornerSvg() + '</div>'
            + '<div class="pg-corner br">' + cornerSvg() + '</div>'
            + (showWm ? '<div class="pg-wm"><img src="' + esc(KOP_META.logo_kiri) + '" alt="WM"></div>' : '')
            + (kopHtml || '<div class="pg-layer"></div>')
            + titleHtml
            + klasikHeroHtml
            + footerHtml
            + '</div></div></div></article>';
    }

    function syncPaperCss(sz) {
        const map = {
            A4_L: { css: 'A4 landscape', lbl: 'A4 Landscape' },
            F4_L: { css: '330mm 215mm', lbl: 'F4 Landscape' },
            A4_P: { css: 'A4 portrait', lbl: 'A4 Portrait' },
            F4_P: { css: '215mm 330mm', lbl: 'F4 Portrait' },
        };
        const cfg = map[sz] || map.A4_L;
        if (dynCss) dynCss.textContent = '@media print { @page { size: ' + cfg.css + '; margin: 0; } }';
        const lblPrev = document.getElementById('lblPrevMeta');
        if (lblPrev) lblPrev.textContent = cfg.lbl + (batchQueue.length > 0 ? (' · ' + batchQueue.length + ' Piagam') : '');
        const lblBtn = document.getElementById('lblPrintCount');
        if (lblBtn) lblBtn.textContent = batchQueue.length > 0 ? ('Semua (' + batchQueue.length + ' Piagam)') : 'Piagam';
    }

    function renderStage() {
        const cur = readCurrentItem();
        syncPaperCss(batchQueue.length > 0 ? batchQueue[0].pg_kertas : cur.pg_kertas);
        if (batchQueue.length > 0) {
            let html = '';
            batchQueue.forEach(function (it) { html += buildCertificateHtml(it); });
            stageEl.innerHTML = html;
        } else {
            stageEl.innerHTML = buildCertificateHtml(cur);
        }
    }

    function renderQueuePanel() {
        const box = document.getElementById('pgQueueBox');
        const list = document.getElementById('pgQueueList');
        const cnt = document.getElementById('pgQueueCount');
        if (cnt) cnt.textContent = String(batchQueue.length);
        if (!box || !list) return;
        if (batchQueue.length === 0) {
            box.style.display = 'none';
            list.innerHTML = '';
            return;
        }
        box.style.display = 'block';
        let html = '';
        batchQueue.forEach(function (it, idx) {
            html += '<div class="pg-queue-item">'
                + '<div><strong>' + (idx + 1) + '. ' + esc(it.pg_nama) + '</strong>'
                + '<small>' + esc(it.pg_badge || it.pg_predikat) + ' · ' + esc(it.nomor_surat) + '</small></div>'
                + '<button type="button" class="pg-pill" data-del-idx="' + idx + '">✕</button>'
                + '</div>';
        });
        list.innerHTML = html;
        list.querySelectorAll('[data-del-idx]').forEach(function (b) {
            b.addEventListener('click', function () {
                const i = parseInt(b.getAttribute('data-del-idx'), 10);
                batchQueue.splice(i, 1);
                renderQueuePanel();
                renderStage();
            });
        });
    }

    function nextSeqNomor(baseNomor, offset) {
        const m = String(baseNomor || '').match(/^([^/]+\/)(\d+)(\/.*)$/);
        if (!m || !offset) return baseNomor;
        const pad = m[2].length;
        const nextNum = (parseInt(m[2], 10) || 1) + offset;
        return m[1] + String(nextNum).padStart(pad, '0') + m[3];
    }

    function autoFillGuruPembina(keyword, dbPembinaId, dbNama, dbNip) {
        if (dbNama) {
            if (inpTtd2Nm) inpTtd2Nm.value = dbNama;
            if (inpTtd2Nip) inpTtd2Nip.value = dbNip || '';
            if (selGuruTtd2 && dbPembinaId) selGuruTtd2.value = String(dbPembinaId);
            return;
        }
        const kw = String(keyword || '').toLowerCase();
        let found = null;
        if (kw) {
            found = GURU_DATA.find(function (g) {
                return (g.jabatan || '').toLowerCase().indexOf(kw) !== -1;
            }) || null;
        }
        if (!found) {
            found = GURU_DATA.find(function (g) {
                const j = (g.jabatan || '').toLowerCase();
                return j.indexOf('ekskul') !== -1 || j.indexOf('pembina') !== -1 || j.indexOf('pelatih') !== -1;
            }) || null;
        }
        if (!found && LOGIN_GURU_ID && guruById[String(LOGIN_GURU_ID)]) {
            found = guruById[String(LOGIN_GURU_ID)];
        }
        if (found) {
            if (selGuruTtd2) selGuruTtd2.value = String(found.id);
            if (inpTtd2Nm) inpTtd2Nm.value = found.nama || '';
            if (inpTtd2Nip) inpTtd2Nip.value = found.nip || '';
        }
    }

    function setKategori(kat, isInit) {
        if (elKat) elKat.value = kat;
        document.querySelectorAll('.pg-kat-btn').forEach(function (b) {
            b.classList.toggle('active', b.getAttribute('data-kat') === kat);
        });
        document.getElementById('blkKatPeringkat').style.display = (kat === 'peringkat') ? 'block' : 'none';
        document.getElementById('blkKatEkskul').style.display    = (kat === 'ekskul') ? 'block' : 'none';
        if (isInit) {
            syncTtdModeUI();
            renderStage();
            return;
        }
        if (kat === 'peringkat') {
            if (selTtdMode) selTtdMode.value = 'duo';
            if (inpTtd2Lbl) inpTtd2Lbl.value = 'Wali ' + (currentSiswaKelasLabel || 'Kelas');
            if (selKelas && selKelas.selectedIndex >= 0) {
                const opt = selKelas.options[selKelas.selectedIndex];
                if (opt && opt.value !== '0') {
                    if (inpTtd2Nm) inpTtd2Nm.value = opt.getAttribute('data-wali') || '';
                    if (inpTtd2Nip) inpTtd2Nip.value = opt.getAttribute('data-wali-nip') || '';
                }
            }
            if (elEmblem) elEmblem.value = '🏆';
        } else {
            if (selTtdMode) selTtdMode.value = 'pembina';
            const bdg = inpBidang ? inpBidang.value.trim() : 'Ekstrakurikuler';
            if (inpTtd2Lbl) inpTtd2Lbl.value = 'Pembina ' + bdg;
            if (selTema && selTema.value === 'emas_klasik') selTema.value = 'zamrud_islami';
            if (elEmblem) elEmblem.value = '⚜️';
            const activePill = document.querySelector('#pillsEkskulBidang .pg-pill.active') || document.querySelector('#pillsEkskulBidang .pg-pill');
            if (activePill) {
                autoFillGuruPembina(
                    activePill.getAttribute('data-ek-nama') || bdg,
                    activePill.getAttribute('data-pembina-id'),
                    activePill.getAttribute('data-pembina'),
                    activePill.getAttribute('data-pembina-nip')
                );
            } else {
                autoFillGuruPembina(bdg, null, '', '');
            }
        }
        syncTtdModeUI();
        renderStage();
    }

    function syncTtdModeUI() {
        const mode = selTtdMode ? selTtdMode.value : 'duo';
        const showGuruFields = (mode === 'duo' || mode === 'pembina');
        const b1 = document.getElementById('blkPgTtd2Label');
        const bPick = document.getElementById('blkPgPickGuruTtd2');
        const b2 = document.getElementById('blkPgTtd2Bio');
        const lblJab = document.getElementById('lblPgTtd2Jab');
        const lblNm  = document.getElementById('lblPgTtd2Nama');
        if (b1) b1.style.display = showGuruFields ? 'block' : 'none';
        if (bPick) bPick.style.display = showGuruFields ? 'block' : 'none';
        if (b2) b2.style.display = showGuruFields ? 'grid' : 'none';
        if (lblJab) lblJab.textContent = mode === 'pembina' ? 'Jabatan Guru Ekskul (Kanan)' : 'Jabatan Penandatangan Kiri';
        if (lblNm) lblNm.textContent = mode === 'pembina' ? 'Nama Guru / Pembina Ekskul' : 'Nama Wali / Guru Ekskul';
    }

    function updateFotoThumbUI(statusMsg) {
        const thumb = document.getElementById('pgFotoThumb');
        const lbl   = document.getElementById('lblPgFotoStatus');
        const url   = elFotoVal ? elFotoVal.value.trim() : '';
        if (thumb) {
            thumb.innerHTML = url ? ('<img src="' + esc(url) + '" alt="Foto">') : '<span>📷</span>';
        }
        if (lbl) {
            lbl.textContent = statusMsg || (url ? 'Foto siap tampil' : 'Ambil otomatis / inisial nama');
        }
    }

    function applySiswaToForm(sid) {
        const s = siswaById[String(sid)];
        if (!s) return;
        currentSiswaKelasLabel = s.kelas || 'Kelas';
        if (inpNama) inpNama.value = s.nama;
        if (inpIdt)  inpIdt.value = s.kelas + (s.nis && s.nis !== '-' ? ('  ·  NIS: ' + s.nis) : '');
        if (elFotoVal) elFotoVal.value = s.foto || '';
        updateFotoThumbUI(s.foto ? 'Dari data foto SICIBU' : 'Belum ada foto (inisial/upload)');
        if (elKat && elKat.value === 'peringkat') {
            if (inpTtd2Lbl) inpTtd2Lbl.value = 'Wali ' + s.kelas;
            if (selKelas) {
                Array.from(selKelas.options).forEach(function (opt) {
                    if (String(opt.value) === String(s.id_kls)) {
                        if (inpTtd2Nm && opt.getAttribute('data-wali')) inpTtd2Nm.value = opt.getAttribute('data-wali');
                        if (inpTtd2Nip) inpTtd2Nip.value = opt.getAttribute('data-wali-nip') || '';
                    }
                });
            }
        }
        renderStage();
    }

    document.querySelectorAll('#pgGayaBar .pg-gaya-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const g = btn.getAttribute('data-gaya') || 'klasik';
            if (elGaya) elGaya.value = g;
            document.querySelectorAll('#pgGayaBar .pg-gaya-btn').forEach(function (b) {
                b.classList.toggle('active', b.getAttribute('data-gaya') === g);
            });
            if (g === 'modern_digital') {
                if (selTema) selTema.value = 'biru_digital';
                if (selFont) selFont.value = 'digital_futuristik';
                if (chkFoto && !chkFoto.checked) chkFoto.checked = true;
            } else if (g !== 'klasik') {
                if (chkFoto && !chkFoto.checked) chkFoto.checked = true;
                if (selFont && (selFont.value === 'serif_klasik' || selFont.value === 'digital_futuristik')) selFont.value = 'modern_tegas';
            }
            if (batchQueue.length === 0) renderStage();
            else {
                batchQueue.forEach(function (it) {
                    it.pg_gaya = g;
                    if (g === 'modern_digital' && selTema) it.pg_tema = selTema.value;
                    if (chkFoto) it.pg_show_foto = chkFoto.checked ? 1 : 0;
                    if (selFont) it.pg_font = selFont.value;
                });
                renderStage();
            }
        });
    });

    document.getElementById('inpPgFotoFile')?.addEventListener('change', function () {
        const f = this.files && this.files[0];
        if (!f) return;
        const r = new FileReader();
        r.onload = function (ev) {
            const img = new Image();
            img.onload = function () {
                const maxSide = 380;
                const scale = Math.min(1, maxSide / Math.max(img.width || 1, img.height || 1));
                const w = Math.max(1, Math.round(img.width * scale));
                const h = Math.max(1, Math.round(img.height * scale));
                const cvs = document.createElement('canvas');
                cvs.width = w; cvs.height = h;
                cvs.getContext('2d').drawImage(img, 0, 0, w, h);
                const dataUrl = cvs.toDataURL('image/jpeg', 0.86);
                if (elFotoVal) elFotoVal.value = dataUrl;
                if (chkFoto) chkFoto.checked = true;
                updateFotoThumbUI('Foto kustom siap');
                if (batchQueue.length === 0) renderStage();
            };
            img.src = ev.target.result;
        };
        r.readAsDataURL(f);
    });

    document.getElementById('btnClearPgFoto')?.addEventListener('click', function () {
        if (elFotoVal) elFotoVal.value = '';
        const fInp = document.getElementById('inpPgFotoFile');
        if (fInp) fInp.value = '';
        updateFotoThumbUI('Foto dihapus (inisial/nonaktif)');
        if (batchQueue.length === 0) renderStage();
    });

    document.querySelectorAll('.pg-kat-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            setKategori(btn.getAttribute('data-kat'));
        });
    });

    /* Preset Peringkat */
    document.querySelectorAll('#pillsPeringkat .pg-pill').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const key = btn.getAttribute('data-rank-key');
            const pr = (PRESETS.peringkat || []).find(function (x) { return x.key === key; });
            if (!pr) return;
            document.querySelectorAll('#pillsPeringkat .pg-pill').forEach(function (x) { x.classList.remove('active'); });
            btn.classList.add('active');
            if (elPred) elPred.value = pr.key;
            if (elEmblem) elEmblem.value = '🏆';
            if (inpBadge) inpBadge.value = pr.badge + (currentSiswaKelasLabel ? (' — ' + currentSiswaKelasLabel.toUpperCase()) : '');
            if (inpUraian) inpUraian.value = expandPiagamTokens(pr.uraian);
            renderStage();
        });
    });

    /* Preset Bidang Ekskul */
    function rebuildEkskulText(capKey) {
        const ck = capKey || (elPred ? elPred.value : '') || 'Peserta Terbaik';
        const cap = (PRESETS.ekskul_capaian || []).find(function (x) { return x.key === ck; }) || PRESETS.ekskul_capaian[0];
        if (!cap) return;
        const bdg = (inpBidang ? inpBidang.value.trim() : '') || 'Ekstrakurikuler';
        if (elPred) elPred.value = cap.key;
        if (inpBadge) inpBadge.value = expandPiagamTokens(cap.badge, null, bdg);
        if (inpUraian) inpUraian.value = expandPiagamTokens(cap.uraian, null, bdg);
        if (inpTtd2Lbl) inpTtd2Lbl.value = 'Pembina ' + bdg;
    }

    document.querySelectorAll('#pillsEkskulBidang .pg-pill').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const rawNama = btn.getAttribute('data-ek-nama') || '';
            const labelBdg = /^ekstrakurikuler|bidang|lomba/i.test(rawNama) ? rawNama : ('Ekstrakurikuler ' + rawNama);
            document.querySelectorAll('#pillsEkskulBidang .pg-pill').forEach(function (x) { x.classList.remove('active'); });
            btn.classList.add('active');
            if (inpBidang) inpBidang.value = labelBdg;

            const low = rawNama.toLowerCase();
            if (selTema) {
                if (low.indexOf('pramuka') !== -1 || low.indexOf('kaligrafi') !== -1 || low.indexOf('tahfidz') !== -1) selTema.value = 'zamrud_islami';
                else if (low.indexOf('drumband') !== -1 || low.indexOf('tari') !== -1) selTema.value = 'ungu_seni';
                else if (low.indexOf('silat') !== -1 || low.indexOf('paskibra') !== -1) selTema.value = 'garuda_merah';
                else if (low.indexOf('olahraga') !== -1) selTema.value = 'biru_akademik';
                else if (btn.getAttribute('data-theme')) selTema.value = btn.getAttribute('data-theme');
            }
            if (elEmblem) {
                if (low.indexOf('pramuka') !== -1) elEmblem.value = '⚜️';
                else if (low.indexOf('drumband') !== -1) elEmblem.value = '🥁';
                else if (low.indexOf('kaligrafi') !== -1) elEmblem.value = '✒️';
                else if (low.indexOf('silat') !== -1) elEmblem.value = '🥋';
                else elEmblem.value = btn.getAttribute('data-emblem') || '🏅';
            }
            autoFillGuruPembina(
                rawNama,
                btn.getAttribute('data-pembina-id'),
                btn.getAttribute('data-pembina'),
                btn.getAttribute('data-pembina-nip')
            );
            rebuildEkskulText();
            renderStage();
        });
    });

    if (selGuruTtd2) {
        selGuruTtd2.addEventListener('change', function () {
            const g = guruById[String(selGuruTtd2.value)];
            if (g) {
                if (inpTtd2Nm) inpTtd2Nm.value = g.nama || '';
                if (inpTtd2Nip) inpTtd2Nip.value = g.nip || '';
                if (batchQueue.length === 0) renderStage();
            }
        });
    }

    document.querySelectorAll('#pillsEkskulCapaian .pg-pill').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#pillsEkskulCapaian .pg-pill').forEach(function (x) { x.classList.remove('active'); });
            btn.classList.add('active');
            rebuildEkskulText(btn.getAttribute('data-cap-key'));
            renderStage();
        });
    });

    if (selKelas && selSiswa) {
        selKelas.addEventListener('change', function () {
            const kId = selKelas.value;
            let firstVis = null;
            Array.from(selSiswa.options).forEach(function (opt) {
                if (opt.value === '0') return;
                const ok = (kId === '0' || opt.getAttribute('data-kelas-id') === kId);
                opt.style.display = ok ? '' : 'none';
                if (ok && !firstVis) firstVis = opt.value;
            });
            if (firstVis) {
                selSiswa.value = firstVis;
                applySiswaToForm(firstVis);
            }
        });
        selSiswa.addEventListener('change', function () {
            applySiswaToForm(selSiswa.value);
        });
    }

    /* Muat Juara 1-3 Otomatis dari Leger e-Rapor */
    document.getElementById('btnMuatTop3')?.addEventListener('click', function () {
        const kId = selKelas ? parseInt(selKelas.value || '0', 10) : 0;
        if (kId <= 0) {
            alert('Pilih salah satu kelas terlebih dahulu pada Filter Kelas.');
            return;
        }
        const btn = this;
        const oldTxt = btn.textContent;
        btn.disabled = true;
        btn.textContent = '⏳ Memuat Leger...';

        fetch('piagam.php?ajax=top_peringkat&limit=3&id_kelas=' + encodeURIComponent(String(kId)))
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.ok || !Array.isArray(res.rows)) {
                    alert((res && res.msg) ? res.msg : 'Belum ada data nilai e-Rapor pada kelas ini.');
                    return;
                }
                const baseCur = readCurrentItem();
                res.rows.forEach(function (row) {
                    const pr = PRESETS.peringkat[row.rank - 1] || PRESETS.peringkat[0];
                    const item = Object.assign({}, baseCur);
                    item.nomor_surat   = nextSeqNomor(baseCur.nomor_surat, batchQueue.length);
                    item.pg_kategori   = 'peringkat';
                    item.id_kelas      = kId;
                    item.id_siswa      = row.id_siswa;
                    item.pg_nama       = row.nama;
                    item.pg_identitas  = row.kelas + (row.nis !== '-' ? ('  ·  NIS: ' + row.nis) : '') + '  ·  Rata-rata: ' + row.rata;
                    item.pg_predikat   = pr.key;
                    item.pg_emblem     = '🏆';
                    item.pg_foto       = row.foto || '';
                    item.pg_badge      = pr.badge + ' — ' + row.kelas.toUpperCase();
                    item.pg_uraian     = expandPiagamTokens(pr.uraian, row.kelas, '');
                    item.pg_ttd2_label = 'Wali ' + row.kelas;
                    if (res.wali_nama) item.pg_ttd2_nama = res.wali_nama;
                    item.pg_ttd2_nip   = res.wali_nip || '';
                    batchQueue.push(item);
                });
                renderQueuePanel();
                renderStage();
            })
            .catch(function () {
                alert('Gagal terhubung ke server untuk memuat peringkat.');
            })
            .finally(function () {
                btn.disabled = false;
                btn.textContent = oldTxt;
            });
    });

    /* Antrean Cetak Banyak */
    document.getElementById('btnAddToBatch')?.addEventListener('click', function () {
        const it = readCurrentItem();
        if (!it.pg_nama.trim()) {
            alert('Isi Nama penerima piagam terlebih dahulu.');
            return;
        }
        it.nomor_surat = nextSeqNomor(it.nomor_surat, batchQueue.length);
        batchQueue.push(it);
        renderQueuePanel();
        renderStage();
    });

    document.getElementById('btnClearBatch')?.addEventListener('click', function () {
        batchQueue.length = 0;
        renderQueuePanel();
        renderStage();
    });

    document.getElementById('btnSaveBatch')?.addEventListener('click', function () {
        if (batchQueue.length === 0) return;
        document.getElementById('inpBatchJson').value = JSON.stringify(batchQueue);
        document.getElementById('pgBatchSaveForm').submit();
    });

    /* Form live listeners */
    let pgCustomKode = '';

    function syncPgKodeFromNomor() {
        if (!selPgKode || !inpNomor) return;
        const pfx = String(inpNomor.value || '').split('/')[0].trim();
        if (!pfx) return;
        const hasOpt = Array.from(selPgKode.options).some(function (o) { return o.value === pfx; });
        if (hasOpt) selPgKode.value = pfx;
    }

    function buildPgFallbackNomor(dStr, kodeOverride) {
        const yrMatch = String(dStr || '').match(/^(\d{4})-/);
        const yr = yrMatch ? yrMatch[1] : String(new Date().getFullYear());
        const kode = kodeOverride || KOP_META.kode_piagam || '400.3.5.4';
        const curM = String(inpNomor ? inpNomor.value : (KOP_META.next_nomor || '')).match(/^[^/]+\/(\d+)/);
        const seq = curM ? curM[1] : '001';
        return kode + '/' + seq + '/' + (KOP_META.npsn || '20201005') + '-' + yr;
    }

    function refreshPgNomorFromServer(force) {
        if (!inpNomor) return;
        const dStr = inpTanggal ? inpTanggal.value : '';
        if (force) pgUserEditedNomor = false;
        const kodeUse = pgCustomKode || '';
        inpNomor.value = buildPgFallbackNomor(dStr, kodeUse);
        syncPgKodeFromNomor();
        if (batchQueue.length === 0) renderStage();

        const url = 'piagam.php?ajax=next_nomor&tanggal=' + encodeURIComponent(dStr)
            + (kodeUse ? ('&kode=' + encodeURIComponent(kodeUse)) : '');
        fetch(url)
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (!res || !res.ok || !res.nomor) return;
                if (force || !pgUserEditedNomor) {
                    inpNomor.value = res.nomor;
                    syncPgKodeFromNomor();
                    if (batchQueue.length === 0) renderStage();
                }
            })
            .catch(function () {});
    }

    if (selPgKode && inpNomor) {
        selPgKode.addEventListener('change', function () {
            const k = selPgKode.value || '400.3.5.4';
            pgCustomKode = k;
            const curVal = String(inpNomor.value || '').trim();
            const restMatch = curVal.match(/^[^/]+(\/.*)$/);
            if (restMatch) {
                inpNomor.value = k + restMatch[1];
            } else {
                inpNomor.value = buildPgFallbackNomor(inpTanggal ? inpTanggal.value : '', k);
            }
            if (batchQueue.length === 0) renderStage();
        });
    }

    if (inpNomor) {
        inpNomor.addEventListener('input', function () {
            pgUserEditedNomor = true;
            syncPgKodeFromNomor();
        });
        syncPgKodeFromNomor();
    }
    if (inpTanggal) {
        inpTanggal.addEventListener('change', function () {
            if (!PG_LOADED && !pgUserEditedNomor) {
                refreshPgNomorFromServer(false);
            }
        });
    }
    document.getElementById('btnPgResetNomor')?.addEventListener('click', function () {
        pgCustomKode = '';
        refreshPgNomorFromServer(true);
    });

    const formEl = document.getElementById('piagamForm');
    if (formEl) {
        formEl.addEventListener('input', function () {
            if (batchQueue.length === 0) renderStage();
        });
        formEl.addEventListener('change', function () {
            syncTtdModeUI();
            if (batchQueue.length === 0) renderStage();
        });
    }

    function doPrint() {
        renderStage();
        window.print();
    }
    document.getElementById('btnPrintPiagam')?.addEventListener('click', doPrint);
    document.getElementById('btnPrintPiagamSide')?.addEventListener('click', doPrint);

    const arSearch = document.getElementById('pgArsipSearch');
    if (arSearch) {
        arSearch.addEventListener('input', function () {
            const q = (arSearch.value || '').trim().toLowerCase();
            document.querySelectorAll('#pgArsipTable tbody tr[data-pg-search]').forEach(function (tr) {
                const h = tr.getAttribute('data-pg-search') || '';
                tr.style.display = (!q || h.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    syncTtdModeUI();
    setKategori(elKat ? elKat.value : 'peringkat', true);
    <?php if (($_GET['autoprint'] ?? '') === '1'): ?>
    window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });
    <?php endif; ?>
})();
</script>
</body>
</html>
