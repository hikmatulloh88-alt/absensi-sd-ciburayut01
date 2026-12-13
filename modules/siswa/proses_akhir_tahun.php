<?php
declare(strict_types=1);

require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/dapodik.php";
require_once "../../includes/ui_helper.php";

$pat_sch_id = function_exists('current_school_id') ? current_school_id() : 1;
$pat_sch_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU'];
$menu_aktif = 'proses_akhir_tahun';
$page_title = ($pat_sch_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Proses Akhir Tahun (Kenaikan & Kelulusan)';

function pat_h($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function pat_clean($v, int $max = 200): ?string
{
    $s = trim((string)($v ?? ''));
    if ($s === '') return null;
    return mb_substr($s, 0, $max, 'UTF-8');
}

function pat_upsert_buku_induk(mysqli $db, int $id_siswa, array $fields): void
{
    if ($id_siswa <= 0 || !$fields) return;
    $qt = @mysqli_query($db, "SHOW TABLES LIKE 'buku_induk'");
    if (!$qt || mysqli_num_rows($qt) === 0) return;

    $cols_ok = [];
    $qc = @mysqli_query($db, "SHOW COLUMNS FROM buku_induk");
    if ($qc) while ($rc = mysqli_fetch_assoc($qc)) $cols_ok[$rc['Field']] = true;

    $filtered = [];
    foreach ($fields as $k => $v) {
        if (isset($cols_ok[$k])) $filtered[$k] = $v;
    }
    if (!$filtered) return;

    $_pat_bi_sch = function_exists('current_school_id') ? current_school_id() : 1;
    $existing_id = 0;
    $st_chk = mysqli_prepare($db, "SELECT id_buku_induk FROM buku_induk WHERE school_id = $_pat_bi_sch AND id_siswa = ? ORDER BY id_buku_induk DESC LIMIT 1");
    if ($st_chk) {
        mysqli_stmt_bind_param($st_chk, 'i', $id_siswa);
        mysqli_stmt_execute($st_chk);
        $rs = mysqli_stmt_get_result($st_chk);
        if ($rs && ($rw = mysqli_fetch_assoc($rs))) {
            $existing_id = (int)$rw['id_buku_induk'];
        }
        mysqli_stmt_close($st_chk);
    }

    if ($existing_id > 0) {
        $sets = implode(',', array_map(fn($c) => "`$c` = ?", array_keys($filtered)));
        $sql = "UPDATE buku_induk SET $sets WHERE id_buku_induk = ?";
        $st = mysqli_prepare($db, $sql);
        if ($st) {
            $types = str_repeat('s', count($filtered)) . 'i';
            $vals = array_merge(array_values($filtered), [$existing_id]);
            mysqli_stmt_bind_param($st, $types, ...$vals);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
        }
    } else {
        $cols = array_merge(['school_id', 'id_siswa'], array_keys($filtered));
        $ph = implode(',', array_fill(0, count($cols), '?'));
        $sql = "INSERT INTO buku_induk (`" . implode('`,`', $cols) . "`) VALUES ($ph)";
        $st = mysqli_prepare($db, $sql);
        if ($st) {
            $types = 'ii' . str_repeat('s', count($filtered));
            $vals = array_merge([$_pat_bi_sch, $id_siswa], array_values($filtered));
            mysqli_stmt_bind_param($st, $types, ...$vals);
            mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
        }
    }
}

function pat_merge_naik_json(mysqli $db, int $id_siswa, int $tingkat, string $keputusan): string
{
    $map = [];
    $_pat_n_sch = function_exists('current_school_id') ? current_school_id() : 1;
    $st = mysqli_prepare($db, "SELECT status_naik_per_kelas FROM buku_induk WHERE school_id = $_pat_n_sch AND id_siswa = ? ORDER BY id_buku_induk DESC LIMIT 1");
    if ($st) {
        mysqli_stmt_bind_param($st, 'i', $id_siswa);
        mysqli_stmt_execute($st);
        $rs = mysqli_stmt_get_result($st);
        if ($rs && ($rw = mysqli_fetch_assoc($rs)) && !empty($rw['status_naik_per_kelas'])) {
            $dec = json_decode((string)$rw['status_naik_per_kelas'], true);
            if (is_array($dec)) $map = $dec;
        }
        mysqli_stmt_close($st);
    }
    if ($tingkat >= 1 && $tingkat <= 6) {
        $map[(string)$tingkat] = $keputusan;
    }
    return json_encode($map, JSON_UNESCAPED_UNICODE);
}

$tab = trim((string)($_GET['tab'] ?? ($_POST['tab'] ?? 'kenaikan')));
if (!in_array($tab, ['kenaikan', 'kelulusan', 'mutasi'], true)) {
    $tab = 'kenaikan';
}

$pesan = '';
$tipe = '';

/* ---------- POST HANDLERS ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    /* 1. Tambah Tahun Pelajaran Baru (inline helper) */
    if ($aksi === 'tambah_ta') {
        $ta_baru = trim((string)($_POST['ta_baru'] ?? ''));
        $sem_baru = ($_POST['sem_baru'] ?? 'Gasal') === 'Genap' ? 'Genap' : 'Gasal';
        $set_aktif = isset($_POST['set_aktif']) ? 1 : 0;
        if (!preg_match('/^\d{4}\/\d{4}$/', $ta_baru)) {
            $pesan = 'Format Tahun Ajaran harus YYYY/YYYY (contoh: 2027/2028).';
            $tipe = 'error';
        } else {
            mysqli_begin_transaction($koneksi);
            try {
                if ($set_aktif === 1) {
                    mysqli_query($koneksi, "UPDATE tahun_ajaran SET aktif = 0");
                }
                $st_chk = mysqli_prepare($koneksi, "SELECT id_tahun_ajaran FROM tahun_ajaran WHERE tahun_ajaran = ? AND semester = ? LIMIT 1");
                $ex_id = 0;
                if ($st_chk) {
                    mysqli_stmt_bind_param($st_chk, 'ss', $ta_baru, $sem_baru);
                    mysqli_stmt_execute($st_chk);
                    $rr = mysqli_stmt_get_result($st_chk);
                    if ($rr && ($rw = mysqli_fetch_assoc($rr))) $ex_id = (int)$rw['id_tahun_ajaran'];
                    mysqli_stmt_close($st_chk);
                }
                if ($ex_id > 0) {
                    if ($set_aktif === 1) {
                        $st_up = mysqli_prepare($koneksi, "UPDATE tahun_ajaran SET aktif = 1 WHERE id_tahun_ajaran = ?");
                        mysqli_stmt_bind_param($st_up, 'i', $ex_id);
                        mysqli_stmt_execute($st_up);
                        mysqli_stmt_close($st_up);
                    }
                    $pesan = "Tahun Ajaran $ta_baru ($sem_baru) sudah tersedia dan siap dipilih.";
                } else {
                    $st_in = mysqli_prepare($koneksi, "INSERT INTO tahun_ajaran (tahun_ajaran, semester, aktif) VALUES (?, ?, ?)");
                    mysqli_stmt_bind_param($st_in, 'ssi', $ta_baru, $sem_baru, $set_aktif);
                    mysqli_stmt_execute($st_in);
                    mysqli_stmt_close($st_in);
                    $pesan = "Tahun Ajaran baru $ta_baru ($sem_baru) berhasil dibuat.";
                }
                mysqli_commit($koneksi);
                $tipe = 'success';
            } catch (Throwable $e) {
                @mysqli_rollback($koneksi);
                $pesan = 'Gagal menambahkan Tahun Ajaran baru.';
                $tipe = 'error';
            }
        }
    }

    /* 2. Proses Kenaikan Kelas Massal (Tingkat 1-5) */
    if ($aksi === 'proses_kenaikan') {
        $src_kelas_id = (int)($_POST['src_kelas_id'] ?? 0);
        $src_ta_id    = (int)($_POST['src_ta_id'] ?? 0);
        $dst_ta_id    = (int)($_POST['dst_ta_id'] ?? 0);
        $dst_kelas_id = (int)($_POST['dst_kelas_id'] ?? 0);
        $auto_kelas   = isset($_POST['auto_create_kelas']) && $_POST['auto_create_kelas'] === '1';
        $aktifkan_ta  = isset($_POST['aktifkan_dst_ta']) && $_POST['aktifkan_dst_ta'] === '1';
        $pilih_arr    = $_POST['pilih'] ?? [];
        $kep_arr      = $_POST['keputusan'] ?? [];

        if ($src_kelas_id <= 0) {
            $pesan = 'Pilih Kelas Asal terlebih dahulu.';
            $tipe = 'error';
        } elseif (!is_array($pilih_arr) || count($pilih_arr) === 0) {
            $pesan = 'Centang minimal satu siswa yang akan diproses.';
            $tipe = 'error';
        } else {
            mysqli_begin_transaction($koneksi);
            try {
                /* Info kelas asal */
                $st_sk = mysqli_prepare($koneksi, "SELECT id_kelas, nama_kelas, tingkat FROM kelas WHERE id_kelas = ? AND school_id = $pat_sch_id LIMIT 1");
                mysqli_stmt_bind_param($st_sk, 'i', $src_kelas_id);
                mysqli_stmt_execute($st_sk);
                $src_kls = mysqli_fetch_assoc(mysqli_stmt_get_result($st_sk));
                mysqli_stmt_close($st_sk);
                if (!$src_kls) throw new RuntimeException('Kelas asal tidak ditemukan.');

                $src_tkt = (int)$src_kls['tingkat'];
                if ($src_tkt < 1 || $src_tkt > 5) {
                    throw new RuntimeException('Kenaikan kelas hanya untuk Kelas 1 s.d. Kelas 5. Untuk Kelas 6 gunakan tab Kelulusan.');
                }
                $dst_tkt = $src_tkt + 1;

                if ($dst_ta_id <= 0) {
                    $ta_ctx = ta_aktif($koneksi);
                    $dst_ta_id = (int)($ta_ctx['id_tahun_ajaran'] ?? 0);
                }

                /* Cari atau buat kelas tujuan bila dipilih otomatis */
                if ($dst_kelas_id <= 0 && $auto_kelas) {
                    $dst_nama = preg_replace('/' . $src_tkt . '/', (string)$dst_tkt, (string)$src_kls['nama_kelas'], 1);
                    if (!$dst_nama || $dst_nama === $src_kls['nama_kelas']) {
                        $dst_nama = 'Kelas ' . $dst_tkt;
                    }
                    $dst_nama_clean = trim(preg_replace('/^(?:kelas\s+)+/i', '', $dst_nama));
                    $st_fk = mysqli_prepare($koneksi, "SELECT id_kelas, nama_kelas FROM kelas WHERE school_id = $pat_sch_id AND tingkat = ? AND (id_tahun_ajaran = ? OR id_tahun_ajaran IS NULL) AND LOWER(REPLACE(nama_kelas,'kelas ','')) = LOWER(?) LIMIT 1");
                    if ($st_fk) {
                        mysqli_stmt_bind_param($st_fk, 'iis', $dst_tkt, $dst_ta_id, $dst_nama_clean);
                        mysqli_stmt_execute($st_fk);
                        $rk = mysqli_stmt_get_result($st_fk);
                        if ($rk && ($rw = mysqli_fetch_assoc($rk))) {
                            $dst_kelas_id = (int)$rw['id_kelas'];
                        }
                        mysqli_stmt_close($st_fk);
                    }
                    if ($dst_kelas_id <= 0) {
                        $new_kls_label = sicibu_format_kelas($dst_nama);
                        $st_ik = mysqli_prepare($koneksi, "INSERT INTO kelas (school_id, nama_kelas, tingkat, id_tahun_ajaran, status) VALUES ($pat_sch_id, ?, ?, NULLIF(?,0), 'Aktif')");
                        mysqli_stmt_bind_param($st_ik, 'sii', $new_kls_label, $dst_tkt, $dst_ta_id);
                        mysqli_stmt_execute($st_ik);
                        $dst_kelas_id = (int)mysqli_insert_id($koneksi);
                        mysqli_stmt_close($st_ik);
                    }
                }

                if ($dst_kelas_id <= 0) {
                    throw new RuntimeException('Pilih Kelas Tujuan atau centang opsi Buat/Cari Kelas Tujuan Otomatis.');
                }

                $st_dk = mysqli_prepare($koneksi, "SELECT id_kelas, nama_kelas, tingkat FROM kelas WHERE id_kelas = ? AND school_id = $pat_sch_id LIMIT 1");
                mysqli_stmt_bind_param($st_dk, 'i', $dst_kelas_id);
                mysqli_stmt_execute($st_dk);
                $dst_kls = mysqli_fetch_assoc(mysqli_stmt_get_result($st_dk));
                mysqli_stmt_close($st_dk);
                if (!$dst_kls) throw new RuntimeException('Kelas tujuan tidak ditemukan.');

                if ($aktifkan_ta && $dst_ta_id > 0) {
                    mysqli_query($koneksi, "UPDATE tahun_ajaran SET aktif = 0");
                    $st_ta = mysqli_prepare($koneksi, "UPDATE tahun_ajaran SET aktif = 1 WHERE id_tahun_ajaran = ?");
                    mysqli_stmt_bind_param($st_ta, 'i', $dst_ta_id);
                    mysqli_stmt_execute($st_ta);
                    mysqli_stmt_close($st_ta);
                }

                $st_up_siswa = mysqli_prepare($koneksi, "UPDATE siswa SET id_kelas = ?, rombel_dapodik = ? WHERE id_siswa = ? AND school_id = $pat_sch_id AND status_siswa = 'Aktif'");
                $st_up_cat   = mysqli_prepare($koneksi, "UPDATE erapor_catatan SET keputusan_naik = ? WHERE id_siswa = ? AND school_id = $pat_sch_id AND tingkat_kelas = ? AND semester = 2");

                /* Cari TA Genap untuk tahun ajaran sumber bila ada, agar erapor_catatan Genap selalu terisi meski wali belum membuka halaman catatan */
                $genap_ta_id = 0;
                $genap_ta_str = '';
                if ($src_ta_id > 0) {
                    $q_src_ta = @mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester FROM tahun_ajaran WHERE id_tahun_ajaran = $src_ta_id LIMIT 1");
                    if ($q_src_ta && ($r_src_ta = mysqli_fetch_assoc($q_src_ta))) {
                        $genap_ta_str = trim((string)($r_src_ta['tahun_ajaran'] ?? ''));
                        if (stripos((string)($r_src_ta['semester'] ?? ''), 'genap') !== false) {
                            $genap_ta_id = $src_ta_id;
                        } elseif ($genap_ta_str !== '') {
                            $st_g = mysqli_prepare($koneksi, "SELECT id_tahun_ajaran FROM tahun_ajaran WHERE TRIM(tahun_ajaran)=TRIM(?) AND LOWER(semester) LIKE '%genap%' LIMIT 1");
                            if ($st_g) {
                                mysqli_stmt_bind_param($st_g, 's', $genap_ta_str);
                                mysqli_stmt_execute($st_g);
                                $rg = mysqli_stmt_get_result($st_g);
                                if ($rg && ($rwg = mysqli_fetch_assoc($rg))) $genap_ta_id = (int)$rwg['id_tahun_ajaran'];
                                mysqli_stmt_close($st_g);
                            }
                        }
                    }
                }
                $st_ups_cat = ($genap_ta_id > 0)
                    ? @mysqli_prepare($koneksi, "INSERT INTO erapor_catatan (school_id, id_siswa, id_kelas, id_tahun_ajaran, tahun_ajaran, tingkat_kelas, semester, keputusan_naik) VALUES ($pat_sch_id, ?, ?, ?, ?, ?, 2, ?) ON DUPLICATE KEY UPDATE keputusan_naik = VALUES(keputusan_naik), id_kelas = VALUES(id_kelas), tingkat_kelas = COALESCE(tingkat_kelas, VALUES(tingkat_kelas)), semester = 2")
                    : null;

                $naik_cnt = 0;
                $tinggal_cnt = 0;
                $dst_rombel_name = trim((string)$dst_kls['nama_kelas']);

                foreach ($pilih_arr as $sid_raw) {
                    $sid = (int)$sid_raw;
                    if ($sid <= 0) continue;
                    $kep_raw = strtoupper(trim((string)($kep_arr[$sid] ?? 'NAIK')));
                    $is_tidak_naik = ($kep_raw === 'TIDAK NAIK');
                    $kep = $is_tidak_naik ? 'TIDAK NAIK' : 'NAIK TINGKAT';

                    if (!$is_tidak_naik) {
                        mysqli_stmt_bind_param($st_up_siswa, 'isi', $dst_kelas_id, $dst_rombel_name, $sid);
                        mysqli_stmt_execute($st_up_siswa);
                        $naik_cnt++;
                    } else {
                        $tinggal_cnt++;
                    }

                    /* Rekam keputusan pada erapor_catatan Semester Genap & buku_induk */
                    if ($st_ups_cat) {
                        mysqli_stmt_bind_param($st_ups_cat, 'iiisis', $sid, $src_kelas_id, $genap_ta_id, $genap_ta_str, $src_tkt, $kep);
                        @mysqli_stmt_execute($st_ups_cat);
                    } elseif ($st_up_cat) {
                        mysqli_stmt_bind_param($st_up_cat, 'sii', $kep, $sid, $src_tkt);
                        mysqli_stmt_execute($st_up_cat);
                    }
                    $naik_json = pat_merge_naik_json($koneksi, $sid, $src_tkt, $kep);
                    pat_upsert_buku_induk($koneksi, $sid, [
                        'status_naik_per_kelas' => $naik_json,
                        'status_naik_tingkat'   => $kep,
                    ]);
                }

                mysqli_stmt_close($st_up_siswa);
                if ($st_up_cat) mysqli_stmt_close($st_up_cat);
                if ($st_ups_cat) mysqli_stmt_close($st_ups_cat);

                /* Pastikan kelas asal tetap punya mapping snapshot historis jika src_ta_id dipilih */
                if ($src_ta_id > 0) {
                    $q_st = mysqli_prepare($koneksi, "SELECT tahun_ajaran, semester FROM tahun_ajaran WHERE id_tahun_ajaran = ? LIMIT 1");
                    if ($q_st) {
                        mysqli_stmt_bind_param($q_st, 'i', $src_ta_id);
                        mysqli_stmt_execute($q_st);
                        $r_st = mysqli_fetch_assoc(mysqli_stmt_get_result($q_st));
                        mysqli_stmt_close($q_st);
                        if ($r_st) {
                            $ta_s = (string)$r_st['tahun_ajaran'];
                            $ta_s_esc = mysqli_real_escape_string($koneksi, $ta_s);
                            $sm_n = stripos((string)$r_st['semester'], 'genap') !== false ? 2 : 1;
                            foreach (['erapor_nilai', 'erapor_catatan', 'erapor_ekskul'] as $tbl_bf) {
                                @mysqli_query(
                                    $koneksi,
                                    "UPDATE `$tbl_bf` SET tahun_ajaran = COALESCE(NULLIF(tahun_ajaran,''), '$ta_s_esc'),
                                     tingkat_kelas = COALESCE(tingkat_kelas, $src_tkt), semester = COALESCE(semester, $sm_n)
                                     WHERE school_id = $pat_sch_id AND id_tahun_ajaran = $src_ta_id AND id_kelas = $src_kelas_id"
                                );
                            }
                            @mysqli_query(
                                $koneksi,
                                "UPDATE absensi_siswa SET tingkat_kelas = COALESCE(tingkat_kelas, $src_tkt), semester = COALESCE(semester, $sm_n)
                                 WHERE school_id = $pat_sch_id AND id_tahun_ajaran = $src_ta_id AND id_kelas = $src_kelas_id"
                            );
                        }
                    }
                }

                mysqli_commit($koneksi);
                $pesan = "Proses kenaikan kelas selesai: $naik_cnt siswa NAIK ke " . sicibu_format_kelas($dst_rombel_name) . ($tinggal_cnt > 0 ? ", $tinggal_cnt siswa tercatat TIDAK NAIK." : ".");
                $tipe = 'success';
            } catch (Throwable $e) {
                @mysqli_rollback($koneksi);
                $pesan = $e->getMessage() ?: 'Gagal memproses kenaikan kelas massal.';
                $tipe = 'error';
            }
        }
    }

    /* 3. Proses Kelulusan / Tidak Lulus Khusus Kelas 6 */
    if ($aksi === 'luluskan_kelas6') {
        $tahun_lulus = pat_clean($_POST['tahun_lulus'] ?? date('Y'), 20) ?? date('Y');
        $tgl_keluar_raw = trim((string)($_POST['tanggal_keluar'] ?? date('Y-m-d')));
        $tanggal_keluar = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_keluar_raw) ? $tgl_keluar_raw : date('Y-m-d');
        $pilih_arr  = $_POST['pilih'] ?? [];
        $kep6_arr   = $_POST['keputusan_k6'] ?? [];
        $ijazah_arr = $_POST['no_ijazah'] ?? [];
        $lanjut_arr = $_POST['melanjutkan_ke'] ?? [];
        $alamat_arr = $_POST['alamat_sekolah_lanjutan'] ?? [];

        if (!is_array($pilih_arr) || count($pilih_arr) === 0) {
            $pesan = 'Pilih minimal satu siswa Kelas 6 yang akan diproses.';
            $tipe = 'error';
            $tab = 'kelulusan';
        } else {
            mysqli_begin_transaction($koneksi);
            try {
                /* Verifikasi semua siswa yang dipilih memang berada pada kelas tingkat 6 */
                $st_chk6 = mysqli_prepare($koneksi, "SELECT k.tingkat FROM siswa s INNER JOIN kelas k ON k.id_kelas = s.id_kelas WHERE s.id_siswa = ? AND s.school_id = $pat_sch_id LIMIT 1");
                $st_grad = mysqli_prepare(
                    $koneksi,
                    "UPDATE siswa
                     SET status_siswa = 'Lulus',
                         tahun_lulus = ?,
                         tanggal_keluar = ?,
                         alasan_keluar = 'Tamat Belajar / Lulus',
                         no_ijazah = COALESCE(?, no_ijazah),
                         melanjutkan_ke = COALESCE(?, melanjutkan_ke),
                         alamat_sekolah_lanjutan = COALESCE(?, alamat_sekolah_lanjutan)
                     WHERE id_siswa = ? AND school_id = $pat_sch_id"
                );
                $st_tl6 = mysqli_prepare($koneksi, "UPDATE siswa SET status_siswa = 'Aktif', tahun_lulus = NULL, tanggal_keluar = NULL WHERE id_siswa = ? AND school_id = $pat_sch_id");
                $st_cat6 = mysqli_prepare($koneksi, "UPDATE erapor_catatan SET keputusan_naik = ? WHERE id_siswa = ? AND school_id = $pat_sch_id AND tingkat_kelas = 6 AND semester = 2");

                $cnt_lulus = 0;
                $cnt_tidak = 0;
                foreach ($pilih_arr as $sid_raw) {
                    $sid = (int)$sid_raw;
                    if ($sid <= 0) continue;

                    $tkt_real = 0;
                    if ($st_chk6) {
                        mysqli_stmt_bind_param($st_chk6, 'i', $sid);
                        mysqli_stmt_execute($st_chk6);
                        $r6 = mysqli_stmt_get_result($st_chk6);
                        if ($r6 && ($rw6 = mysqli_fetch_assoc($r6))) $tkt_real = (int)$rw6['tingkat'];
                    }
                    if ($tkt_real !== 6) {
                        throw new RuntimeException('Ditemukan siswa non-Kelas 6. Status Lulus/Tidak Lulus hanya berlaku untuk Kelas 6.');
                    }

                    $kep6 = strtoupper(trim((string)($kep6_arr[$sid] ?? 'LULUS'))) === 'TIDAK LULUS' ? 'TIDAK LULUS' : 'LULUS';
                    if ($kep6 === 'LULUS') {
                        $no_ij  = pat_clean($ijazah_arr[$sid] ?? '', 100);
                        $lanj   = pat_clean($lanjut_arr[$sid] ?? '', 150);
                        $al_lj  = pat_clean($alamat_arr[$sid] ?? '', 255);

                        mysqli_stmt_bind_param($st_grad, 'sssssi', $tahun_lulus, $tanggal_keluar, $no_ij, $lanj, $al_lj, $sid);
                        if (mysqli_stmt_execute($st_grad)) {
                            $cnt_lulus++;
                            if ($st_cat6) {
                                $klbl = 'LULUS';
                                mysqli_stmt_bind_param($st_cat6, 'si', $klbl, $sid);
                                mysqli_stmt_execute($st_cat6);
                            }
                            $naik6 = pat_merge_naik_json($koneksi, $sid, 6, 'LULUS');
                            $bi_sync = [
                                'tahun_tamat' => $tahun_lulus,
                                'tanggal_keluar' => $tanggal_keluar,
                                'alasan_keluar' => 'Tamat Belajar / Lulus',
                                'status_naik_per_kelas' => $naik6,
                                'status_naik_tingkat' => 'LULUS',
                            ];
                            if ($no_ij !== null) $bi_sync['nomor_ijazah'] = $no_ij;
                            if ($lanj !== null) $bi_sync['melanjutkan_ke_sekolah'] = $lanj;
                            if ($al_lj !== null) $bi_sync['melanjutkan_di'] = $al_lj;
                            pat_upsert_buku_induk($koneksi, $sid, $bi_sync);
                        }
                    } else {
                        mysqli_stmt_bind_param($st_tl6, 'i', $sid);
                        if (mysqli_stmt_execute($st_tl6)) {
                            $cnt_tidak++;
                            if ($st_cat6) {
                                $klbl = 'TIDAK LULUS';
                                mysqli_stmt_bind_param($st_cat6, 'si', $klbl, $sid);
                                mysqli_stmt_execute($st_cat6);
                            }
                            $naik6 = pat_merge_naik_json($koneksi, $sid, 6, 'TIDAK LULUS');
                            pat_upsert_buku_induk($koneksi, $sid, [
                                'status_naik_per_kelas' => $naik6,
                                'status_naik_tingkat' => 'TIDAK LULUS',
                            ]);
                        }
                    }
                }
                if ($st_chk6) mysqli_stmt_close($st_chk6);
                mysqli_stmt_close($st_grad);
                mysqli_stmt_close($st_tl6);
                if ($st_cat6) mysqli_stmt_close($st_cat6);
                mysqli_commit($koneksi);
                $pesan = "Proses akhir tahun Kelas 6 selesai: $cnt_lulus siswa LULUS ($tahun_lulus)" . ($cnt_tidak > 0 ? ", $cnt_tidak siswa TIDAK LULUS (mengulang Kelas 6)." : ".");
                $tipe = 'success';
                $tab = 'kelulusan';
            } catch (Throwable $e) {
                @mysqli_rollback($koneksi);
                $pesan = $e->getMessage() ?: 'Gagal memproses kelulusan siswa Kelas 6.';
                $tipe = 'error';
                $tab = 'kelulusan';
            }
        }
    }

    /* 4. Update Batch Data Alumni (Ijazah & SMP Tujuan setelah lulus) */
    if ($aksi === 'simpan_alumni') {
        $al_ids = $_POST['alumni_id'] ?? [];
        $al_th  = $_POST['al_tahun_lulus'] ?? [];
        $al_tg  = $_POST['al_tanggal_keluar'] ?? [];
        $al_ij  = $_POST['al_no_ijazah'] ?? [];
        $al_lj  = $_POST['al_melanjutkan_ke'] ?? [];
        $al_ad  = $_POST['al_alamat_lanjutan'] ?? [];

        if (is_array($al_ids) && count($al_ids) > 0) {
            mysqli_begin_transaction($koneksi);
            try {
                $st_al = mysqli_prepare(
                    $koneksi,
                    "UPDATE siswa
                     SET tahun_lulus = ?, tanggal_keluar = ?, no_ijazah = ?, melanjutkan_ke = ?, alamat_sekolah_lanjutan = ?
                     WHERE id_siswa = ? AND school_id = $pat_sch_id AND status_siswa = 'Lulus'"
                );
                $cnt = 0;
                foreach ($al_ids as $sid_raw) {
                    $sid = (int)$sid_raw;
                    if ($sid <= 0) continue;
                    $th  = pat_clean($al_th[$sid] ?? '', 20);
                    $tgr = trim((string)($al_tg[$sid] ?? ''));
                    $tg  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgr) ? $tgr : null;
                    $ij  = pat_clean($al_ij[$sid] ?? '', 100);
                    $lj  = pat_clean($al_lj[$sid] ?? '', 150);
                    $ad  = pat_clean($al_ad[$sid] ?? '', 255);

                    mysqli_stmt_bind_param($st_al, 'sssssi', $th, $tg, $ij, $lj, $ad, $sid);
                    if (mysqli_stmt_execute($st_al)) {
                        $cnt++;
                        pat_upsert_buku_induk($koneksi, $sid, [
                            'tahun_tamat' => $th,
                            'nomor_ijazah' => $ij,
                            'melanjutkan_ke_sekolah' => $lj,
                            'melanjutkan_di' => $ad,
                            'tanggal_keluar' => $tg,
                        ]);
                    }
                }
                mysqli_stmt_close($st_al);
                mysqli_commit($koneksi);
                $pesan = "Data ijazah dan sekolah lanjutan untuk $cnt alumni berhasil diperbarui.";
                $tipe = 'success';
                $tab = 'kelulusan';
            } catch (Throwable $e) {
                @mysqli_rollback($koneksi);
                $pesan = 'Gagal memperbarui data alumni.';
                $tipe = 'error';
            }
        }
    }

    /* 5. Proses Mutasi / Berhenti / Meninggal (Kelas 1-6) */
    if ($aksi === 'mutasi_siswa') {
        $sid_mut = (int)($_POST['id_siswa_mutasi'] ?? 0);
        $st_keluar = trim((string)($_POST['status_keluar'] ?? 'Mutasi'));
        $tgl_mut_raw = trim((string)($_POST['tanggal_mutasi'] ?? date('Y-m-d')));
        $tgl_mut = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_mut_raw) ? $tgl_mut_raw : date('Y-m-d');
        $tujuan  = pat_clean($_POST['tujuan_mutasi'] ?? '', 150);
        $ke_tkt  = pat_clean($_POST['ke_tingkat_mutasi'] ?? '', 40);
        $no_sp   = pat_clean($_POST['no_surat_pindah'] ?? '', 100);
        $alamat_tj = pat_clean($_POST['alamat_tujuan_mutasi'] ?? '', 255);
        $alasan  = pat_clean($_POST['alasan_mutasi'] ?? '', 255);

        if ($sid_mut <= 0 || !in_array($st_keluar, ['Mutasi', 'Berhenti', 'Meninggal'], true)) {
            $pesan = 'Pilih siswa dan kategori keluar yang valid (Mutasi, Berhenti, atau Meninggal).';
            $tipe = 'error';
            $tab = 'mutasi';
        } elseif ($st_keluar === 'Mutasi' && $tujuan === null) {
            $pesan = 'Sekolah tujuan wajib diisi untuk kategori Mutasi / Pindah Sekolah.';
            $tipe = 'error';
            $tab = 'mutasi';
        } else {
            if ($alasan === null) {
                $alasan = $st_keluar === 'Meninggal' ? 'Meninggal Dunia' : ($st_keluar === 'Berhenti' ? 'Berhenti / Putus Sekolah' : 'Pindah Sekolah');
            }
            mysqli_begin_transaction($koneksi);
            try {
                $st_info = mysqli_prepare($koneksi, "SELECT k.tingkat FROM siswa s LEFT JOIN kelas k ON k.id_kelas = s.id_kelas WHERE s.id_siswa = ? AND s.school_id = $pat_sch_id LIMIT 1");
                mysqli_stmt_bind_param($st_info, 'i', $sid_mut);
                mysqli_stmt_execute($st_info);
                $r_info = mysqli_fetch_assoc(mysqli_stmt_get_result($st_info));
                mysqli_stmt_close($st_info);
                $tkt_mut = (int)($r_info['tingkat'] ?? 0);

                if ($st_keluar === 'Mutasi') {
                    $st_m = mysqli_prepare($koneksi, "UPDATE siswa SET status_siswa = ?, tanggal_keluar = ?, sekolah_tujuan = ?, ke_tingkat = ?, no_surat_pindah = ?, melanjutkan_ke = ?, alamat_sekolah_lanjutan = ?, alasan_keluar = ? WHERE id_siswa = ? AND school_id = $pat_sch_id");
                    mysqli_stmt_bind_param($st_m, 'ssssssssi', $st_keluar, $tgl_mut, $tujuan, $ke_tkt, $no_sp, $tujuan, $alamat_tj, $alasan, $sid_mut);
                } else {
                    $nullVal = null;
                    $st_m = mysqli_prepare($koneksi, "UPDATE siswa SET status_siswa = ?, tanggal_keluar = ?, sekolah_tujuan = ?, ke_tingkat = ?, no_surat_pindah = ?, alasan_keluar = ? WHERE id_siswa = ? AND school_id = $pat_sch_id");
                    mysqli_stmt_bind_param($st_m, 'ssssssi', $st_keluar, $tgl_mut, $nullVal, $nullVal, $nullVal, $alasan, $sid_mut);
                }
                mysqli_stmt_execute($st_m);
                mysqli_stmt_close($st_m);

                $dec_code = $st_keluar === 'Mutasi' ? 'PINDAH' : ($st_keluar === 'Berhenti' ? 'BERHENTI' : 'MENINGGAL');
                $naik_json = pat_merge_naik_json($koneksi, $sid_mut, $tkt_mut, $dec_code);
                $surat_str = $no_sp !== null ? ($no_sp . ' (' . $tgl_mut . ')') : $tgl_mut;

                if ($st_keluar === 'Mutasi') {
                    pat_upsert_buku_induk($koneksi, $sid_mut, [
                        'pindah_dari_tingkat'   => $tkt_mut > 0 ? ('Kelas ' . $tkt_mut) : null,
                        'pindah_ke_sekolah'     => $tujuan,
                        'pindah_ke_tingkat'     => $ke_tkt,
                        'tanggal_pindah'        => $tgl_mut,
                        'pindah_tanggal_surat'  => $surat_str,
                        'tanggal_keluar'        => $tgl_mut,
                        'alasan_keluar'         => $alasan,
                        'status_naik_per_kelas' => $naik_json,
                        'status_naik_tingkat'   => 'PINDAH',
                    ]);
                } else {
                    pat_upsert_buku_induk($koneksi, $sid_mut, [
                        'tanggal_keluar'        => $tgl_mut,
                        'alasan_keluar'         => $alasan,
                        'status_naik_per_kelas' => $naik_json,
                        'status_naik_tingkat'   => $dec_code,
                    ]);
                }
                mysqli_commit($koneksi);
                $pesan = "Status keluar ($st_keluar) berhasil dicatat dan disinkronkan ke Buku Induk.";
                $tipe = 'success';
                $tab = 'mutasi';
            } catch (Throwable $e) {
                @mysqli_rollback($koneksi);
                $pesan = 'Gagal memproses status keluar siswa.';
                $tipe = 'error';
                $tab = 'mutasi';
            }
        }
    }

    /* 6. Pulihkan ke Aktif */
    if ($aksi === 'aktifkan_kembali') {
        $sid_act = (int)($_POST['id_siswa'] ?? 0);
        if ($sid_act > 0) {
            $st_a = mysqli_prepare($koneksi, "UPDATE siswa SET status_siswa = 'Aktif' WHERE id_siswa = ? AND school_id = $pat_sch_id");
            mysqli_stmt_bind_param($st_a, 'i', $sid_act);
            mysqli_stmt_execute($st_a);
            mysqli_stmt_close($st_a);
            $pesan = 'Status siswa dikembalikan menjadi Aktif.';
            $tipe = 'success';
        }
    }
}

/* ---------- LOAD REFERENSI ---------- */
$tahun_list = [];
$qt = mysqli_query($koneksi, "SELECT id_tahun_ajaran, tahun_ajaran, semester, aktif FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC");
if ($qt) while ($r = mysqli_fetch_assoc($qt)) $tahun_list[] = $r;

$ta_aktif_row = ta_aktif($koneksi);
$active_ta_id = (int)($ta_aktif_row['id_tahun_ajaran'] ?? 0);

$kelas_all = [];
$qk = mysqli_query(
    $koneksi,
    "SELECT k.id_kelas, k.nama_kelas, k.tingkat, k.id_tahun_ajaran, ta.tahun_ajaran, ta.semester,
            (SELECT COUNT(*) FROM siswa s WHERE s.id_kelas = k.id_kelas AND s.status_siswa = 'Aktif' AND s.school_id = $pat_sch_id) AS jml_aktif
     FROM kelas k
     LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran = k.id_tahun_ajaran
     WHERE k.status = 'Aktif' AND k.school_id = $pat_sch_id
     ORDER BY k.tingkat ASC, k.nama_kelas ASC"
);
if ($qk) while ($r = mysqli_fetch_assoc($qk)) $kelas_all[] = $r;

$kelas_1_5 = array_values(array_filter($kelas_all, fn($k) => (int)$k['tingkat'] >= 1 && (int)$k['tingkat'] <= 5));
$kelas_6   = array_values(array_filter($kelas_all, fn($k) => (int)$k['tingkat'] === 6));

$src_kelas_id = (int)($_GET['src_kelas_id'] ?? ($_POST['src_kelas_id'] ?? 0));
if ($src_kelas_id <= 0 && $kelas_1_5) {
    foreach ($kelas_1_5 as $k) {
        if ((int)$k['jml_aktif'] > 0) { $src_kelas_id = (int)$k['id_kelas']; break; }
    }
    if ($src_kelas_id <= 0) $src_kelas_id = (int)$kelas_1_5[0]['id_kelas'];
}
$src_kelas_row = null;
foreach ($kelas_all as $k) {
    if ((int)$k['id_kelas'] === $src_kelas_id) { $src_kelas_row = $k; break; }
}
$src_tingkat = (int)($src_kelas_row['tingkat'] ?? 1);

$siswa_kenaikan = [];
if ($src_kelas_id > 0) {
    $qsk = mysqli_query($koneksi, "SELECT id_siswa, nis, nisn, nama_siswa, jenis_kelamin FROM siswa WHERE status_siswa = 'Aktif' AND school_id = $pat_sch_id AND id_kelas = $src_kelas_id ORDER BY nama_siswa ASC");
    if ($qsk) while ($r = mysqli_fetch_assoc($qsk)) $siswa_kenaikan[] = $r;
}

/* Kelas 6 aktif untuk kelulusan */
$k6_filter = (int)($_GET['k6_kelas_id'] ?? 0);
$siswa_k6 = [];
$where_k6 = "s.status_siswa = 'Aktif' AND s.school_id = $pat_sch_id AND k.tingkat = 6";
if ($k6_filter > 0) $where_k6 .= " AND s.id_kelas = $k6_filter";
$qk6 = mysqli_query(
    $koneksi,
    "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.no_ijazah, s.melanjutkan_ke, s.alamat_sekolah_lanjutan, k.nama_kelas
     FROM siswa s
     INNER JOIN kelas k ON k.id_kelas = s.id_kelas
     WHERE $where_k6
     ORDER BY k.nama_kelas ASC, s.nama_siswa ASC"
);
if ($qk6) while ($r = mysqli_fetch_assoc($qk6)) $siswa_k6[] = $r;

/* Daftar Alumni Lulus */
$al_tahun_opts = [];
$qat = @mysqli_query($koneksi, "SELECT DISTINCT tahun_lulus FROM siswa WHERE status_siswa = 'Lulus' AND school_id = $pat_sch_id AND tahun_lulus IS NOT NULL AND TRIM(tahun_lulus) <> '' ORDER BY tahun_lulus DESC");
if ($qat) while ($rt = mysqli_fetch_assoc($qat)) $al_tahun_opts[] = trim((string)$rt['tahun_lulus']);
$al_tahun_filter = trim((string)($_GET['al_tahun'] ?? ''));

$where_al = "s.status_siswa = 'Lulus' AND s.school_id = $pat_sch_id";
if ($al_tahun_filter !== '') {
    $where_al .= " AND s.tahun_lulus = '" . mysqli_real_escape_string($koneksi, $al_tahun_filter) . "'";
}
$alumni_list = [];
$qal = mysqli_query(
    $koneksi,
    "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.tahun_lulus, s.tanggal_keluar, s.no_ijazah, s.melanjutkan_ke, s.alamat_sekolah_lanjutan, k.nama_kelas
     FROM siswa s
     LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
     WHERE $where_al
     ORDER BY s.tahun_lulus DESC, s.nama_siswa ASC
     LIMIT 300"
);
if ($qal) while ($r = mysqli_fetch_assoc($qal)) $alumni_list[] = $r;

/* Siswa Aktif untuk Mutasi & Daftar Mutasi */
$siswa_aktif_all = [];
$qsa = mysqli_query($koneksi, "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id_kelas = s.id_kelas WHERE s.status_siswa = 'Aktif' AND s.school_id = $pat_sch_id ORDER BY k.tingkat ASC, k.nama_kelas ASC, s.nama_siswa ASC");
if ($qsa) while ($r = mysqli_fetch_assoc($qsa)) $siswa_aktif_all[] = $r;

$mutasi_list = [];
$qm = mysqli_query($koneksi, "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.status_siswa, s.tanggal_keluar, s.sekolah_tujuan, s.ke_tingkat, s.no_surat_pindah, s.melanjutkan_ke, s.alasan_keluar, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id_kelas = s.id_kelas WHERE s.school_id = $pat_sch_id AND s.status_siswa IN ('Mutasi','Berhenti','Meninggal') ORDER BY s.tanggal_keluar DESC, s.nama_siswa ASC LIMIT 200");
if ($qm) while ($r = mysqli_fetch_assoc($qm)) $mutasi_list[] = $r;

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.pat-wrap { max-width: 1320px; margin: 0 auto; }
.pat-head { padding: 22px 24px; margin-bottom: 18px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px; }
.pat-head h1 { margin: 0 0 4px; font-size: 24px; font-weight: 800; color: var(--play-text); }
.pat-head p { margin: 0; font-size: 13.5px; color: var(--play-muted); }

.pat-tabs { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 18px; }
.pat-tab {
  display: inline-flex; align-items: center; gap: 7px; padding: 10px 18px; border-radius: 999px;
  font-size: 13.5px; font-weight: 700; text-decoration: none;
  border: 1.5px solid var(--play-border); background: var(--play-glass); color: var(--play-text);
}
.pat-tab.active {
  background: var(--play-cta); color: #fff !important; border-color: transparent;
  box-shadow: 0 10px 24px rgba(37,99,235,0.24);
}

.pat-card { padding: 20px 22px; margin-bottom: 18px; }
.pat-card h2 { margin: 0 0 12px; font-size: 17.5px; font-weight: 800; color: var(--play-text); }
.pat-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; align-items: end; }
.pat-field label { display: block; font-size: 12px; font-weight: 700; color: var(--play-muted); margin-bottom: 5px; }
.pat-fc {
  width: 100%; height: 40px; border-radius: 12px; padding: 0 12px;
  border: 1.5px solid var(--play-border); background: rgba(255,255,255,0.75);
  color: var(--play-text); font-size: 13px; box-sizing: border-box;
}
.pat-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 7px;
  min-height: 40px; padding: 0 18px; border-radius: 999px; border: 1.5px solid var(--play-border);
  font-size: 13px; font-weight: 700; cursor: pointer; text-decoration: none;
  background: rgba(255,255,255,0.8); color: var(--play-text);
}
.pat-btn.primary { background: var(--play-cta); color: #fff !important; border-color: transparent; box-shadow: 0 8px 20px rgba(37,99,235,0.24); }
.pat-btn.emerald { background: linear-gradient(135deg, #10b981, #059669); color: #fff !important; border-color: transparent; }
.pat-btn.amber { background: linear-gradient(135deg, #f59e0b, #ea580c); color: #fff !important; border-color: transparent; }
.pat-btn.sm { min-height: 32px; padding: 0 12px; font-size: 12px; }

.pat-alert { padding: 13px 16px; border-radius: 14px; margin-bottom: 16px; font-weight: 600; font-size: 13.5px; }
.pat-alert.success { background: rgba(16,185,129,0.16); border: 1px solid rgba(16,185,129,0.35); color: #065f46; }
.pat-alert.error { background: rgba(244,63,94,0.16); border: 1px solid rgba(244,63,94,0.35); color: #be123c; }
.pat-note { padding: 12px 15px; border-radius: 14px; background: rgba(14,165,233,0.12); border: 1px solid rgba(14,165,233,0.28); color: var(--play-text); font-size: 13px; margin-bottom: 14px; }

.pat-table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; border-radius: 14px; border: 1px solid var(--play-border); }
.pat-table { width: 100%; min-width: 760px; border-collapse: collapse; font-size: 13px; }
.pat-table th { text-align: left; padding: 11px 12px; font-size: 11.5px; font-weight: 800; text-transform: uppercase; color: var(--play-muted); background: rgba(148,163,184,0.12); border-bottom: 1px solid var(--play-border); }
.pat-table td { padding: 9px 12px; color: var(--play-text); border-bottom: 1px solid var(--play-border); vertical-align: middle; }

html[data-theme="neon"] .pat-fc,
html[data-ui-theme="neon"] .pat-fc,
html[data-theme="cyber"] .pat-fc,
html[data-ui-theme="cyber"] .pat-fc { background: #0F1E36 !important; color: #FFFFFF !important; border-color: rgba(0, 229, 255, 0.32) !important; }
html[data-theme="neon"] .pat-btn:not(.primary):not(.emerald):not(.amber),
html[data-ui-theme="neon"] .pat-btn:not(.primary):not(.emerald):not(.amber),
html[data-theme="cyber"] .pat-btn:not(.primary):not(.emerald):not(.amber),
html[data-ui-theme="cyber"] .pat-btn:not(.primary):not(.emerald):not(.amber) { background: #0F1E36 !important; color: #F8FAFC !important; border-color: rgba(0, 229, 255, 0.34) !important; }
html[data-theme="neon"] .pat-alert.success,
html[data-theme="cyber"] .pat-alert.success,
html[data-ui-theme="cyber"] .pat-alert.success { color: #6ee7b7; }
html[data-theme="neon"] .pat-alert.error,
html[data-theme="cyber"] .pat-alert.error,
html[data-ui-theme="cyber"] .pat-alert.error { color: #fda4af; }

.pat-grid.pat-grid-ta { grid-template-columns: 1fr 1fr auto auto; }
.pat-grid.pat-grid-2 { grid-template-columns: 1fr 1fr; margin-bottom: 14px; }
@media (max-width: 900px) {
  .pat-grid, .pat-grid.pat-grid-ta, .pat-grid.pat-grid-2 { grid-template-columns: 1fr !important; }
  .pat-head form, .pat-card form[method="get"] { width: 100%; }
  .pat-card form[method="get"] select.pat-fc { width: 100% !important; min-width: 0 !important; }
}
</style>

<main class="main-content">
<div class="pat-wrap">

  <div class="pat-head glass-card">
    <div>
      <h1>🎓 Proses Akhir Tahun (Kenaikan &amp; Kelulusan)</h1>
      <p>Kelola kenaikan kelas 1–5 ke tahun pelajaran baru, kelulusan massal kelas 6, dan mutasi siswa dengan menjaga riwayat e-Rapor &amp; absensi.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
      <a class="pat-btn" href="index.php">👨‍🎓 Data Siswa</a>
      <a class="pat-btn" href="../buku_induk/index.php">📖 Buku Induk</a>
    </div>
  </div>

  <?php if ($pesan !== ''): ?>
    <div class="pat-alert <?= $tipe === 'success' ? 'success' : 'error' ?>"><?= pat_h($pesan) ?></div>
  <?php endif; ?>

  <div class="pat-tabs">
    <a class="pat-tab <?= $tab === 'kenaikan' ? 'active' : '' ?>" href="?tab=kenaikan">⬆️ Kenaikan Kelas 1–5</a>
    <a class="pat-tab <?= $tab === 'kelulusan' ? 'active' : '' ?>" href="?tab=kelulusan">🎓 Luluskan Kelas 6 &amp; Data Alumni (<?= count($alumni_list) ?>)</a>
    <a class="pat-tab <?= $tab === 'mutasi' ? 'active' : '' ?>" href="?tab=mutasi">🚪 Mutasi / Keluar (<?= count($mutasi_list) ?>)</a>
  </div>

  <?php if ($tab === 'kenaikan'): ?>
    <!-- Tambah Tahun Ajaran Baru -->
    <section class="pat-card glass-card">
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:10px;">
        <h2 style="margin:0;">📅 Tahun Pelajaran Baru (Jika Belum Dibuat)</h2>
      </div>
      <form method="post" class="pat-grid pat-grid-ta">
        <input type="hidden" name="aksi" value="tambah_ta">
        <input type="hidden" name="tab" value="kenaikan">
        <div class="pat-field">
          <label>Tahun Pelajaran (contoh: 2027/2028)</label>
          <input type="text" name="ta_baru" class="pat-fc" placeholder="2027/2028" required>
        </div>
        <div class="pat-field">
          <label>Semester</label>
          <select name="sem_baru" class="pat-fc">
            <option value="Gasal">Gasal (Semester 1)</option>
            <option value="Genap">Genap (Semester 2)</option>
          </select>
        </div>
        <label style="display:flex;align-items:center;gap:6px;font-size:13px;font-weight:700;color:var(--play-text);cursor:pointer;">
          <input type="checkbox" name="set_aktif" value="1"> Jadikan Aktif Sekarang
        </label>
        <button type="submit" class="pat-btn">➕ Buat Tahun Ajaran</button>
      </form>
    </section>

    <!-- Kenaikan Kelas Massal -->
    <section class="pat-card glass-card">
      <h2>⬆️ Proses Kenaikan Tingkat Kelas 1–5 Massal</h2>
      <div class="pat-note">
        🛡️ <strong>Single Source of Truth:</strong> Saat siswa dinaikkan ke tingkat berikutnya, nilai e-Rapor, ekstrakurikuler, dan absensi dari kelas lama tetap tersimpan bersama <code>tahun_ajaran</code> dan <code>tingkat_kelas</code> agar cetakan Buku Induk Halaman 3 selalu lengkap.
      </div>

      <form method="get" class="pat-grid" style="margin-bottom:16px;">
        <input type="hidden" name="tab" value="kenaikan">
        <div class="pat-field">
          <label>Pilih Kelas Asal (Tingkat 1–5)</label>
          <select name="src_kelas_id" class="pat-fc" onchange="this.form.submit()">
            <?php foreach ($kelas_1_5 as $k): ?>
              <option value="<?= (int)$k['id_kelas'] ?>" <?= $src_kelas_id === (int)$k['id_kelas'] ? 'selected' : '' ?>>
                <?= pat_h(sicibu_format_kelas((string)$k['nama_kelas'])) ?> (<?= (int)$k['jml_aktif'] ?> siswa aktif)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <button type="submit" class="pat-btn">🔍 Muat Daftar Siswa</button>
        </div>
      </form>

      <?php if (!$siswa_kenaikan): ?>
        <div style="text-align:center;padding:30px;color:var(--play-muted);">Tidak ada siswa berstatus Aktif pada kelas asal yang dipilih.</div>
      <?php else: ?>
        <form method="post" class="pat-submit-form">
          <input type="hidden" name="aksi" value="proses_kenaikan">
          <input type="hidden" name="tab" value="kenaikan">
          <input type="hidden" name="src_kelas_id" value="<?= $src_kelas_id ?>">

          <div class="pat-grid" style="margin-bottom:16px;">
            <div class="pat-field">
              <label>Tahun Ajaran Asal (Pencatatan Rapor Akhir)</label>
              <select name="src_ta_id" class="pat-fc">
                <?php foreach ($tahun_list as $t): ?>
                  <option value="<?= (int)$t['id_tahun_ajaran'] ?>" <?= $active_ta_id === (int)$t['id_tahun_ajaran'] ? 'selected' : '' ?>>
                    <?= pat_h($t['tahun_ajaran']) ?> — <?= pat_h($t['semester']) ?><?= (int)$t['aktif'] === 1 ? ' (Aktif)' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="pat-field">
              <label>Tahun Pelajaran Baru Tujuan</label>
              <select name="dst_ta_id" class="pat-fc">
                <?php foreach ($tahun_list as $t): ?>
                  <option value="<?= (int)$t['id_tahun_ajaran'] ?>">
                    <?= pat_h($t['tahun_ajaran']) ?> — <?= pat_h($t['semester']) ?><?= (int)$t['aktif'] === 1 ? ' (Aktif)' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="pat-field">
              <label>Kelas Tujuan (Tingkat <?= min(6, $src_tingkat + 1) ?>)</label>
              <select name="dst_kelas_id" class="pat-fc">
                <option value="0">— Otomatis Cari / Buat Kelas <?= min(6, $src_tingkat + 1) ?> —</option>
                <?php foreach ($kelas_all as $k):
                  $is_rec = ((int)$k['tingkat'] === $src_tingkat + 1);
                ?>
                  <option value="<?= (int)$k['id_kelas'] ?>" <?= $is_rec ? 'style="font-weight:700;"' : '' ?>>
                    <?= pat_h(sicibu_format_kelas((string)$k['nama_kelas'])) ?> (Tingkat <?= (int)$k['tingkat'] ?><?= $k['tahun_ajaran'] ? ' · ' . pat_h($k['tahun_ajaran']) : '' ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div style="display:flex;gap:18px;flex-wrap:wrap;margin-bottom:14px;">
            <label style="display:flex;align-items:center;gap:7px;font-size:13px;font-weight:700;cursor:pointer;">
              <input type="checkbox" name="auto_create_kelas" value="1" checked> Otomatis buat/temukan kelas tingkat <?= min(6, $src_tingkat + 1) ?> jika belum dipilih
            </label>
            <label style="display:flex;align-items:center;gap:7px;font-size:13px;font-weight:700;cursor:pointer;">
              <input type="checkbox" name="aktifkan_dst_ta" value="1"> Sekaligus aktifkan Tahun Pelajaran Baru sebagai periode berjalan
            </label>
          </div>

          <div class="pat-table-wrap">
            <table class="pat-table">
              <thead>
                <tr>
                  <th style="width:44px"><input type="checkbox" id="chkAllNaik" checked></th>
                  <th style="width:45px">No</th>
                  <th>NIPD / NISN</th>
                  <th>Nama Siswa</th>
                  <th>JK</th>
                  <th style="width:210px">Keputusan Kenaikan</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($siswa_kenaikan as $idx => $sw): $sid = (int)$sw['id_siswa']; ?>
                  <tr>
                    <td><input type="checkbox" class="chk-naik" name="pilih[]" value="<?= $sid ?>" checked></td>
                    <td><?= $idx + 1 ?></td>
                    <td><strong><?= pat_h($sw['nis'] ?: '-') ?></strong><br><small style="color:var(--play-muted)">NISN: <?= pat_h($sw['nisn'] ?: '-') ?></small></td>
                    <td><strong><?= pat_h($sw['nama_siswa']) ?></strong></td>
                    <td><?= pat_h($sw['jenis_kelamin'] ?: '-') ?></td>
                    <td>
                      <select name="keputusan[<?= $sid ?>]" class="pat-fc" style="height:36px;">
                        <option value="NAIK" selected>✅ Naik ke Kelas <?= min(6, $src_tingkat + 1) ?></option>
                        <option value="TIDAK NAIK">⏸️ Tidak Naik / Tinggal Kelas</option>
                      </select>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;">
            <button type="submit" class="pat-btn emerald" onclick="return confirm('Proses kenaikan kelas untuk siswa terpilih sekarang?')">
              🚀 Proses Kenaikan Kelas Terpilih (<?= count($siswa_kenaikan) ?> Siswa)
            </button>
          </div>
        </form>
      <?php endif; ?>
    </section>

  <?php elseif ($tab === 'kelulusan'): ?>
    <!-- KELULUSAN MASSAL KELAS 6 -->
    <section class="pat-card glass-card">
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px;">
        <h2 style="margin:0;">🎓 Luluskan Siswa Kelas 6 Massal</h2>
        <form method="get" style="display:flex;gap:8px;align-items:center;">
          <input type="hidden" name="tab" value="kelulusan">
          <select name="k6_kelas_id" class="pat-fc" style="width:auto;min-width:190px;" onchange="this.form.submit()">
            <option value="0">Semua Kelas 6 Aktif</option>
            <?php foreach ($kelas_6 as $k6): ?>
              <option value="<?= (int)$k6['id_kelas'] ?>" <?= $k6_filter === (int)$k6['id_kelas'] ? 'selected' : '' ?>>
                <?= pat_h(sicibu_format_kelas((string)$k6['nama_kelas'])) ?> (<?= (int)$k6['jml_aktif'] ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>

      <div class="pat-note">
        Mengubah status siswa menjadi <strong>Lulus</strong>, mengisi <strong>Tahun Lulus</strong> &amp; <strong>Tanggal Keluar</strong>, menyimpan Nomor Ijazah &amp; SMP/MTs tujuan ke <code>siswa</code> &amp; <code>buku_induk</code>, serta mengaktifkan label <strong>LULUS</strong> di Buku Induk Halaman 3.
      </div>

      <?php if (!$siswa_k6): ?>
        <div style="text-align:center;padding:28px;color:var(--play-muted);">Tidak ada siswa berstatus Aktif di Kelas 6. Periksa bagian Daftar Alumni Lulus di bawah untuk melengkapi nomor ijazah / sekolah tujuan.</div>
      <?php else: ?>
        <form method="post" class="pat-submit-form">
          <input type="hidden" name="aksi" value="luluskan_kelas6">
          <input type="hidden" name="tab" value="kelulusan">

          <div class="pat-grid pat-grid-2">
            <div class="pat-field">
              <label>Tahun Lulus *</label>
              <input type="text" name="tahun_lulus" class="pat-fc" value="<?= pat_h(date('Y')) ?>" required placeholder="Contoh: 2026">
            </div>
            <div class="pat-field">
              <label>Tanggal Keluar / Penetapan Lulus *</label>
              <input type="date" name="tanggal_keluar" class="pat-fc" value="<?= pat_h(date('Y-m-d')) ?>" required>
            </div>
          </div>

          <div class="pat-table-wrap">
            <table class="pat-table" style="min-width:920px;">
              <thead>
                <tr>
                  <th style="width:44px"><input type="checkbox" id="chkAllK6" checked></th>
                  <th>Nama Siswa &amp; NIS</th>
                  <th>Kelas</th>
                  <th style="width:205px">Keputusan Kelas 6 *</th>
                  <th>Nomor Seri Ijazah (Opsional)</th>
                  <th>Melanjutkan Ke (SMP/MTs)</th>
                  <th>Alamat Sekolah Lanjutan</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($siswa_k6 as $sw): $sid = (int)$sw['id_siswa']; ?>
                  <tr>
                    <td><input type="checkbox" class="chk-k6" name="pilih[]" value="<?= $sid ?>" checked></td>
                    <td><strong><?= pat_h($sw['nama_siswa']) ?></strong><br><small style="color:var(--play-muted)">NIPD: <?= pat_h($sw['nis'] ?: '-') ?> · NISN: <?= pat_h($sw['nisn'] ?: '-') ?></small></td>
                    <td><?= pat_h(sicibu_format_kelas((string)$sw['nama_kelas'])) ?></td>
                    <td>
                      <select name="keputusan_k6[<?= $sid ?>]" class="pat-fc" style="height:36px;">
                        <option value="LULUS" selected>🎓 Lulus (Tamat Belajar)</option>
                        <option value="TIDAK LULUS">⏸️ Tidak Lulus (Mengulang)</option>
                      </select>
                    </td>
                    <td><input type="text" name="no_ijazah[<?= $sid ?>]" class="pat-fc" style="height:36px;" placeholder="Nomor Ijazah..." value="<?= pat_h($sw['no_ijazah']) ?>"></td>
                    <td><input type="text" name="melanjutkan_ke[<?= $sid ?>]" class="pat-fc" style="height:36px;" placeholder="Contoh: SMPN 1 Cigombong" value="<?= pat_h($sw['melanjutkan_ke']) ?>"></td>
                    <td><input type="text" name="alamat_sekolah_lanjutan[<?= $sid ?>]" class="pat-fc" style="height:36px;" placeholder="Alamat sekolah..." value="<?= pat_h($sw['alamat_sekolah_lanjutan']) ?>"></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <div style="margin-top:16px;">
            <button type="submit" class="pat-btn emerald" onclick="return confirm('Simpan keputusan kelulusan untuk siswa Kelas 6 yang dipilih?')">
              🎓 Proses Kelulusan Kelas 6 Terpilih (<?= count($siswa_k6) ?> Siswa)
            </button>
          </div>
        </form>
      <?php endif; ?>
    </section>

    <!-- EDIT DATA ALUMNI LULUS -->
    <section class="pat-card glass-card">
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px;">
        <h2 style="margin:0;">📜 Lengkapi Nomor Ijazah &amp; SMP Tujuan Alumni</h2>
        <form method="get" style="display:flex;gap:8px;align-items:center;">
          <input type="hidden" name="tab" value="kelulusan">
          <select name="al_tahun" class="pat-fc" style="width:auto;min-width:170px;" onchange="this.form.submit()">
            <option value="">Semua Tahun Lulus</option>
            <?php foreach ($al_tahun_opts as $tOpt): ?>
              <option value="<?= pat_h($tOpt) ?>" <?= $al_tahun_filter === $tOpt ? 'selected' : '' ?>>Lulus <?= pat_h($tOpt) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>

      <?php if (!$alumni_list): ?>
        <div style="text-align:center;padding:24px;color:var(--play-muted);">Belum ada data alumni berstatus Lulus.</div>
      <?php else: ?>
        <form method="post" class="pat-submit-form">
          <input type="hidden" name="aksi" value="simpan_alumni">
          <input type="hidden" name="tab" value="kelulusan">
          <div class="pat-table-wrap">
            <table class="pat-table" style="min-width:980px;">
              <thead>
                <tr>
                  <th>Nama Alumni</th>
                  <th style="width:95px">Thn Lulus</th>
                  <th style="width:140px">Tgl Lulus</th>
                  <th>No. Ijazah</th>
                  <th>Melanjutkan Ke (SMP/MTs)</th>
                  <th>Alamat Sekolah Lanjutan</th>
                  <th style="width:105px">Buku Induk</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($alumni_list as $al): $sid = (int)$al['id_siswa']; ?>
                  <tr>
                    <td>
                      <input type="hidden" name="alumni_id[]" value="<?= $sid ?>">
                      <strong><?= pat_h($al['nama_siswa']) ?></strong><br>
                      <small style="color:var(--play-muted)">NIS: <?= pat_h($al['nis'] ?: '-') ?> · NISN: <?= pat_h($al['nisn'] ?: '-') ?></small>
                    </td>
                    <td><input type="text" name="al_tahun_lulus[<?= $sid ?>]" class="pat-fc" style="height:36px;" value="<?= pat_h($al['tahun_lulus']) ?>"></td>
                    <td><input type="date" name="al_tanggal_keluar[<?= $sid ?>]" class="pat-fc" style="height:36px;" value="<?= pat_h($al['tanggal_keluar']) ?>"></td>
                    <td><input type="text" name="al_no_ijazah[<?= $sid ?>]" class="pat-fc" style="height:36px;" value="<?= pat_h($al['no_ijazah']) ?>"></td>
                    <td><input type="text" name="al_melanjutkan_ke[<?= $sid ?>]" class="pat-fc" style="height:36px;" value="<?= pat_h($al['melanjutkan_ke']) ?>"></td>
                    <td><input type="text" name="al_alamat_lanjutan[<?= $sid ?>]" class="pat-fc" style="height:36px;" value="<?= pat_h($al['alamat_sekolah_lanjutan']) ?>"></td>
                    <td><a class="pat-btn sm" href="../buku_induk/cetak_masal.php?id_siswa=<?= $sid ?>&perorangan=1">🖨️ Cetak</a></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div style="margin-top:16px;">
            <button type="submit" class="pat-btn primary">💾 Simpan Perubahan Data Ijazah &amp; Lanjutan Alumni</button>
          </div>
        </form>
      <?php endif; ?>
    </section>

  <?php else: ?>
    <!-- TAB MUTASI / KELUAR SISWA -->
    <section class="pat-card glass-card">
      <h2>🚪 Catat Siswa Keluar (Mutasi / Berhenti / Meninggal)</h2>
      <div class="pat-note">
        Berlaku untuk seluruh kelas (Kelas 1–6) termasuk di tengah semester. Siswa non-aktif langsung dikeluarkan dari daftar absensi harian &amp; e-Rapor aktif, serta datanya otomatis dipetakan ke Buku Induk Bagian <strong>E.2</strong> (Mutasi) atau <strong>E.3</strong> (Berhenti/Meninggal).
      </div>
      <form method="post" class="pat-submit-form" id="patFormKeluar">
        <input type="hidden" name="aksi" value="mutasi_siswa">
        <input type="hidden" name="tab" value="mutasi">
        <div class="pat-grid">
          <div class="pat-field">
            <label>Pilih Siswa Aktif *</label>
            <select name="id_siswa_mutasi" class="pat-fc" required>
              <option value="">— Pilih Siswa —</option>
              <?php foreach ($siswa_aktif_all as $sa): ?>
                <option value="<?= (int)$sa['id_siswa'] ?>">
                  <?= pat_h($sa['nama_siswa']) ?> (<?= pat_h(sicibu_format_kelas((string)($sa['nama_kelas'] ?? '-'))) ?> · NIS: <?= pat_h($sa['nis'] ?: '-') ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="pat-field">
            <label>Kategori Keluar *</label>
            <select name="status_keluar" id="patStatusKeluar" class="pat-fc" required>
              <option value="Mutasi">🚚 Mutasi (Pindah Sekolah)</option>
              <option value="Berhenti">⏸️ Berhenti (Putus Sekolah)</option>
              <option value="Meninggal">🕊️ Meninggal (Meninggal Dunia)</option>
            </select>
          </div>
          <div class="pat-field">
            <label>Tanggal Keluar / Pindah *</label>
            <input type="date" name="tanggal_mutasi" class="pat-fc" value="<?= pat_h(date('Y-m-d')) ?>" required>
          </div>

          <div class="pat-field pat-mutasi-only">
            <label>Sekolah Tujuan *</label>
            <input type="text" name="tujuan_mutasi" id="patSekolahTujuan" class="pat-fc" placeholder="Nama sekolah tujuan pindah">
          </div>
          <div class="pat-field pat-mutasi-only">
            <label>Ke Tingkat / Kelas Tujuan</label>
            <input type="text" name="ke_tingkat_mutasi" class="pat-fc" placeholder="Contoh: Kelas 4">
          </div>
          <div class="pat-field pat-mutasi-only">
            <label>No. Surat Pindah</label>
            <input type="text" name="no_surat_pindah" class="pat-fc" placeholder="Nomor surat pindah">
          </div>
          <div class="pat-field pat-mutasi-only">
            <label>Alamat Sekolah Tujuan</label>
            <input type="text" name="alamat_tujuan_mutasi" class="pat-fc" placeholder="Alamat sekolah tujuan">
          </div>

          <div class="pat-field">
            <label>Alasan / Keterangan</label>
            <input type="text" name="alasan_mutasi" id="patAlasanKeluar" class="pat-fc" placeholder="Alasan pindah / berhenti / keterangan">
          </div>
          <div>
            <button type="submit" class="pat-btn amber" onclick="return confirm('Simpan perubahan status keluar siswa ini?')">💾 Simpan Status Keluar</button>
          </div>
        </div>
      </form>
    </section>

    <section class="pat-card glass-card">
      <h2>📋 Riwayat Siswa Mutasi / Berhenti / Meninggal</h2>
      <div class="pat-table-wrap">
        <table class="pat-table">
          <thead>
            <tr>
              <th>Nama Siswa &amp; NIS</th>
              <th>Kategori</th>
              <th>Kelas Terakhir</th>
              <th>Tgl Keluar</th>
              <th>Tujuan / No. Surat</th>
              <th>Alasan / Keterangan</th>
              <th style="width:210px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$mutasi_list): ?>
              <tr><td colspan="7" style="text-align:center;padding:24px;color:var(--play-muted);">Belum ada siswa berstatus Mutasi, Berhenti, atau Meninggal.</td></tr>
            <?php else: foreach ($mutasi_list as $mu): $sid = (int)$mu['id_siswa']; ?>
              <tr>
                <td><strong><?= pat_h($mu['nama_siswa']) ?></strong><br><small style="color:var(--play-muted)">NIS: <?= pat_h($mu['nis'] ?: '-') ?></small></td>
                <td><strong><?= pat_h($mu['status_siswa']) ?></strong></td>
                <td><?= pat_h(sicibu_format_kelas((string)($mu['nama_kelas'] ?? '-'))) ?></td>
                <td><?= pat_h($mu['tanggal_keluar'] ?: '-') ?></td>
                <td>
                  <?= pat_h($mu['sekolah_tujuan'] ?: $mu['melanjutkan_ke'] ?: '-') ?>
                  <?php if (!empty($mu['ke_tingkat']) || !empty($mu['no_surat_pindah'])): ?>
                    <br><small style="color:var(--play-muted)"><?= !empty($mu['ke_tingkat']) ? 'Ke ' . pat_h($mu['ke_tingkat']) . ' · ' : '' ?><?= !empty($mu['no_surat_pindah']) ? 'Surat: ' . pat_h($mu['no_surat_pindah']) : '' ?></small>
                  <?php endif; ?>
                </td>
                <td><?= pat_h($mu['alasan_keluar'] ?: '-') ?></td>
                <td>
                  <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <a class="pat-btn sm" href="../buku_induk/cetak_masal.php?id_siswa=<?= $sid ?>&perorangan=1">🖨️ Buku Induk</a>
                    <form method="post" style="display:inline;" onsubmit="return confirm('Aktifkan kembali siswa ini?')">
                      <input type="hidden" name="aksi" value="aktifkan_kembali">
                      <input type="hidden" name="tab" value="mutasi">
                      <input type="hidden" name="id_siswa" value="<?= $sid ?>">
                      <button type="submit" class="pat-btn sm">↩️ Aktifkan</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>

</div>
</main>

<script>
(function(){
  const bindAll = (masterId, itemCls) => {
    const m = document.getElementById(masterId);
    if (!m) return;
    m.addEventListener('change', () => {
      document.querySelectorAll('.' + itemCls).forEach(el => { el.checked = m.checked; });
    });
  };
  bindAll('chkAllNaik', 'chk-naik');
  bindAll('chkAllK6', 'chk-k6');

  const stKel = document.getElementById('patStatusKeluar');
  const sekTj = document.getElementById('patSekolahTujuan');
  const alsKl = document.getElementById('patAlasanKeluar');
  const syncKeluarFields = () => {
    if (!stKel) return;
    const isMut = stKel.value === 'Mutasi';
    document.querySelectorAll('.pat-mutasi-only').forEach(el => {
      el.style.display = isMut ? '' : 'none';
    });
    if (sekTj) sekTj.required = isMut;
    if (alsKl) {
      if (stKel.value === 'Meninggal' && !alsKl.value) alsKl.value = 'Meninggal Dunia';
      else if (stKel.value !== 'Meninggal' && alsKl.value === 'Meninggal Dunia') alsKl.value = '';
    }
  };
  if (stKel) {
    stKel.addEventListener('change', syncKeluarFields);
    syncKeluarFields();
  }

  document.querySelectorAll('.pat-submit-form').forEach(f => {
    f.addEventListener('submit', () => {
      const b = f.querySelector('button[type="submit"]');
      if (b) {
        b.disabled = true;
        b.textContent = '⏳ Memproses...';
      }
    });
  });
})();
</script>
</body></html>
