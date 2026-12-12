<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/guru_access.php";
require_once __DIR__ . "/_bootstrap.php";

$menu_aktif = 'erapor_tp';
$page_title = 'SICIBU — Mapel & Tujuan Pembelajaran (TP)';

$sch_id = function_exists('current_school_id') ? current_school_id() : 1;
$is_admin = in_array(strtolower(trim((string)($_SESSION['role'] ?? ''))), ['admin', 'administrator', 'operator'], true);
$role_type = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('erapor_role_type')) ? erapor_role_type($koneksi) : 'none';
if ($role_type === 'none') {
    http_response_code(403);
    exit('Akses ditolak: akun Guru Anda belum ditugaskan sebagai Wali Kelas atau Guru Mapel. Hubungi Admin/Operator.');
}

/* Scope hak akses tingkat & mapel untuk Guru non-admin */
$allowed_tingkat = [1, 2, 3, 4, 5, 6];
$wali_tingkat = [];
$gm_allowed_pairs = []; // [tingkat => [id_mapel => true]]
if (!$is_admin) {
    $allowed_tkt_set = [];
    if ($role_type === 'wali') {
        $wk_ids = guru_kelas_ids($koneksi);
        if ($wk_ids) {
            $qw = @mysqli_query($koneksi, "SELECT DISTINCT tingkat FROM kelas WHERE id_kelas IN (" . implode(',', array_map('intval', $wk_ids)) . ") AND " . erapor_school_where('', $sch_id));
            if ($qw) while ($rw = mysqli_fetch_assoc($qw)) {
                $tk = (int)$rw['tingkat'];
                if ($tk >= 1 && $tk <= 6) {
                    $wali_tingkat[$tk] = true;
                    $allowed_tkt_set[$tk] = true;
                }
            }
        }
    }
    $gm_rows = erapor_guru_mapel_assignments($koneksi);
    if ($gm_rows) {
        $gm_kids = array_values(array_unique(array_filter(array_map(fn($x) => (int)$x['id_kelas'], $gm_rows))));
        $k_tkt_map = [];
        if ($gm_kids) {
            $qgk = @mysqli_query($koneksi, "SELECT id_kelas, tingkat FROM kelas WHERE id_kelas IN (" . implode(',', $gm_kids) . ") AND " . erapor_school_where('', $sch_id));
            if ($qgk) while ($rk = mysqli_fetch_assoc($qgk)) $k_tkt_map[(int)$rk['id_kelas']] = (int)$rk['tingkat'];
        }
        foreach ($gm_rows as $gmr) {
            $tk = $k_tkt_map[(int)$gmr['id_kelas']] ?? 0;
            $mid_gm = (int)$gmr['id_mapel'];
            if ($tk >= 1 && $tk <= 6 && $mid_gm > 0) {
                $allowed_tkt_set[$tk] = true;
                $gm_allowed_pairs[$tk][$mid_gm] = true;
            }
        }
    }
    $allowed_tingkat = $allowed_tkt_set ? array_keys($allowed_tkt_set) : [];
    sort($allowed_tingkat);
    if (!$allowed_tingkat) {
        http_response_code(403);
        exit('Akses ditolak: belum ada tingkat kelas/mapel aktif yang diampu akun Anda.');
    }
}

$tingkat = (int)($_REQUEST['tingkat'] ?? ($allowed_tingkat[0] ?? 1));
if ($tingkat < 1 || $tingkat > 6 || (!in_array($tingkat, $allowed_tingkat, true))) {
    $tingkat = (int)$allowed_tingkat[0];
}

$semester_default = 'Gasal';
$ta_ctx = ta_aktif($koneksi);
if ($ta_ctx && stripos((string)($ta_ctx['semester'] ?? ''), 'genap') !== false) {
    $semester_default = 'Genap';
}
$semester = trim((string)($_REQUEST['semester'] ?? $semester_default));
if (!in_array($semester, ['Gasal', 'Genap'], true)) $semester = 'Gasal';

$tab = ($is_admin && ($_REQUEST['tab'] ?? 'tp') === 'master') ? 'master' : 'tp';

$pesan = '';
$tipe = '';

function tp_load_mapel(mysqli $koneksi, int $tingkat): array
{
    $sch_id = function_exists('current_school_id') ? current_school_id() : 1;
    $sch_em = erapor_school_where('em', $sch_id);
    $sch_m  = erapor_school_where('m', $sch_id);
    $rows = [];
    try {
        $qm = @mysqli_query(
            $koneksi,
            "SELECT m.id_mapel, m.kode_mapel, m.nama_mapel, m.kelompok,
                    COALESCE(em.urutan, 99) AS urutan,
                    COALESCE(em.aktif, 0) AS em_aktif
             FROM mata_pelajaran m
             LEFT JOIN erapor_mapel em ON em.id_mapel = m.id_mapel AND em.tingkat = $tingkat AND $sch_em
             WHERE m.status = 'Aktif' AND $sch_m
             ORDER BY COALESCE(em.aktif, 0) DESC, COALESCE(em.urutan, 99) ASC, m.nama_mapel ASC"
        );
        if ($qm) while ($r = mysqli_fetch_assoc($qm)) $rows[] = $r;
    } catch (Throwable $e) {
        error_log('[erapor/tp tp_load_mapel] ' . $e->getMessage());
    }
    return $rows;
}

$tp_guru_boleh_mapel = static function (int $tkt, int $mid) use ($is_admin, $wali_tingkat, $gm_allowed_pairs): bool {
    if ($is_admin) return true;
    if (isset($wali_tingkat[$tkt])) return true;
    return !empty($gm_allowed_pairs[$tkt][$mid]);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = (string)($_POST['aksi'] ?? '');
    $sch_cond = erapor_school_where('', $sch_id);

    if ($aksi === 'simpan_tp') {
        $edit_id = (int)($_POST['id_tp'] ?? 0);
        $p_mapel = (int)($_POST['id_mapel'] ?? 0);
        $p_tingkat = (int)($_POST['tingkat'] ?? 1);
        $p_sem = in_array($_POST['semester'] ?? '', ['Gasal', 'Genap'], true) ? $_POST['semester'] : 'Gasal';
        $kode_tp = mb_substr(trim((string)($_POST['kode_tp'] ?? '')), 0, 30);
        $desk_tp = trim((string)($_POST['deskripsi_tp'] ?? ''));

        if (!$tp_guru_boleh_mapel($p_tingkat, $p_mapel)) {
            $pesan = 'Anda tidak memiliki hak akses untuk mengubah TP pada kelas/mapel ini.';
            $tipe = 'error';
        } elseif ($p_mapel <= 0 || $p_tingkat < 1 || $p_tingkat > 6 || $kode_tp === '' || $desk_tp === '') {
            $pesan = 'Kode TP dan Deskripsi Tujuan Pembelajaran wajib diisi.';
            $tipe = 'error';
        } else {
            try {
                if ($edit_id > 0) {
                    $st = mysqli_prepare($koneksi, "UPDATE erapor_tp SET id_mapel=?, tingkat=?, semester=?, kode_tp=?, deskripsi_tp=? WHERE id_tp=? AND $sch_cond");
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'iisssi', $p_mapel, $p_tingkat, $p_sem, $kode_tp, $desk_tp, $edit_id);
                        mysqli_stmt_execute($st);
                        mysqli_stmt_close($st);
                        $pesan = 'Tujuan Pembelajaran (TP) berhasil diperbarui.';
                        $tipe = 'success';
                    }
                } else {
                    $st = mysqli_prepare($koneksi, "INSERT INTO erapor_tp (school_id, id_mapel, tingkat, semester, kode_tp, deskripsi_tp, aktif) VALUES (?, ?, ?, ?, ?, ?, 1)");
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'iiisss', $sch_id, $p_mapel, $p_tingkat, $p_sem, $kode_tp, $desk_tp);
                        mysqli_stmt_execute($st);
                        mysqli_stmt_close($st);
                        $pesan = 'Tujuan Pembelajaran (TP) baru berhasil ditambahkan.';
                        $tipe = 'success';
                    }
                }
            } catch (Throwable $e) {
                error_log('[erapor/tp simpan_tp] ' . $e->getMessage());
                $pesan = 'Gagal menyimpan Tujuan Pembelajaran. Silakan coba lagi.';
                $tipe = 'error';
            }
            $id_mapel = $p_mapel;
            $tingkat = $p_tingkat;
            $semester = $p_sem;
        }
    } elseif ($aksi === 'hapus_tp') {
        $del_id = (int)($_POST['id_tp'] ?? 0);
        if ($del_id > 0) {
            try {
                $boleh_del = $is_admin;
                if (!$boleh_del) {
                    $qchk = @mysqli_query($koneksi, "SELECT tingkat, id_mapel FROM erapor_tp WHERE id_tp = $del_id AND $sch_cond LIMIT 1");
                    if ($qchk && ($rchk = mysqli_fetch_assoc($qchk))) {
                        $boleh_del = $tp_guru_boleh_mapel((int)$rchk['tingkat'], (int)$rchk['id_mapel']);
                    }
                }
                if (!$boleh_del) {
                    $pesan = 'Akses ditolak untuk menghapus TP ini.';
                    $tipe = 'error';
                } else {
                    $st = mysqli_prepare($koneksi, "DELETE FROM erapor_tp WHERE id_tp = ? AND $sch_cond");
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'i', $del_id);
                        mysqli_stmt_execute($st);
                        mysqli_stmt_close($st);
                        $pesan = 'Tujuan Pembelajaran dihapus.';
                        $tipe = 'success';
                    }
                }
            } catch (Throwable $e) {
                error_log('[erapor/tp hapus_tp] ' . $e->getMessage());
                $pesan = 'Gagal menghapus Tujuan Pembelajaran.';
                $tipe = 'error';
            }
        }
    } elseif ($aksi === 'tarik_bank_tp') {
        $p_mapel = (int)($_POST['id_mapel'] ?? 0);
        $p_tingkat = (int)($_POST['tingkat'] ?? $tingkat);
        $p_sem = in_array($_POST['semester'] ?? '', ['Gasal', 'Genap'], true) ? $_POST['semester'] : $semester;
        if (!$tp_guru_boleh_mapel($p_tingkat, $p_mapel)) {
            $pesan = 'Anda tidak memiliki hak akses untuk mapel/kelas ini.';
            $tipe = 'error';
        } elseif ($p_mapel > 0 && function_exists('bank_tp_for_context')) {
            try {
                $qm_nm = @mysqli_query($koneksi, "SELECT nama_mapel FROM mata_pelajaran WHERE id_mapel = $p_mapel AND $sch_cond LIMIT 1");
                $m_nm_row = $qm_nm ? mysqli_fetch_assoc($qm_nm) : null;
                $m_nm = (string)($m_nm_row['nama_mapel'] ?? '');
                $sem_n = $p_sem === 'Genap' ? 2 : 1;
                $bank_items = bank_tp_for_context($koneksi, $p_tingkat, $sem_n, $m_nm);
                if (!$bank_items) {
                    $pesan = "Bank TP bawaan untuk \"$m_nm\" Kelas $p_tingkat ($p_sem) belum tersedia.";
                    $tipe = 'error';
                } else {
                    $ex_codes = [];
                    $ex_descs = [];
                    $qex = @mysqli_query($koneksi, "SELECT kode_tp, deskripsi_tp FROM erapor_tp WHERE $sch_cond AND id_mapel = $p_mapel AND tingkat = $p_tingkat AND semester = '$p_sem'");
                    if ($qex) while ($rex = mysqli_fetch_assoc($qex)) {
                        $ex_codes[strtolower(trim((string)$rex['kode_tp']))] = true;
                        $ex_descs[strtolower(trim((string)$rex['deskripsi_tp']))] = true;
                    }
                    $st_add = mysqli_prepare($koneksi, "INSERT INTO erapor_tp (school_id, id_mapel, tingkat, semester, kode_tp, deskripsi_tp, aktif) VALUES (?, ?, ?, ?, ?, ?, 1)");
                    $added = 0;
                    $seq = count($ex_codes) + 1;
                    if ($st_add) {
                        foreach ($bank_items as $bi) {
                            $desk = trim((string)($bi['tujuan_pembelajaran'] ?? ''));
                            $kd   = mb_substr(trim((string)($bi['kode_tp'] ?? ('TP-' . $seq))), 0, 30);
                            if ($desk === '' || isset($ex_descs[strtolower($desk)])) continue;
                            while (isset($ex_codes[strtolower($kd)])) {
                                $kd = 'TP-' . ($seq++);
                            }
                            mysqli_stmt_bind_param($st_add, 'iiisss', $sch_id, $p_mapel, $p_tingkat, $p_sem, $kd, $desk);
                            if (mysqli_stmt_execute($st_add)) {
                                $added++;
                                $ex_codes[strtolower($kd)] = true;
                                $ex_descs[strtolower($desk)] = true;
                            }
                        }
                        mysqli_stmt_close($st_add);
                    }
                    $pesan = $added > 0
                        ? "Berhasil menyalin $added butir TP dari Bank CP/TP ke kolom penilaian \"$m_nm\"!"
                        : "Seluruh butir Bank TP untuk \"$m_nm\" sudah ada di daftar TP.";
                    $tipe = 'success';
                }
            } catch (Throwable $e) {
                error_log('[erapor/tp tarik_bank_tp] ' . $e->getMessage());
                $pesan = 'Gagal mengambil TP dari Bank CP/TP.';
                $tipe = 'error';
            }
            $id_mapel = $p_mapel;
            $tingkat = $p_tingkat;
            $semester = $p_sem;
        }
    } elseif ($aksi === 'reset_bank_tp_master') {
        if (!$is_admin) {
            $pesan = 'Hanya Admin/Operator yang dapat memuat ulang Bank CP & TP bawaan.';
            $tipe = 'error';
        } else {
            try {
                if (function_exists('seedDefaultCpTp')) {
                    seedDefaultCpTp($koneksi, true);
                    $pesan = 'Bank CP & TP bawaan (Kurikulum Merdeka SD Kelas 1–6) berhasil dimuat ulang ke database.';
                    $tipe = 'success';
                }
            } catch (Throwable $e) {
                error_log('[erapor/tp reset_bank_tp_master] ' . $e->getMessage());
                $pesan = 'Gagal memuat ulang Bank CP & TP bawaan.';
                $tipe = 'error';
            }
        }
    } elseif ($aksi === 'simpan_mapping_kelas') {
        if (!$is_admin) {
            $pesan = 'Hanya Admin/Operator yang dapat mengubah mapping mata pelajaran kelas.';
            $tipe = 'error';
        } else {
            $aktif_ids = $_POST['mapel_aktif'] ?? [];
            $urutan_map = $_POST['urutan_kelas'] ?? [];
            $all_mapel = tp_load_mapel($koneksi, $tingkat);

            try {
                mysqli_begin_transaction($koneksi);
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO erapor_mapel (school_id, id_mapel, tingkat, urutan, kelompok, aktif)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE school_id = VALUES(school_id), urutan = VALUES(urutan), kelompok = VALUES(kelompok), aktif = VALUES(aktif)"
                );
                $cntOn = 0;
                if ($st) {
                    foreach ($all_mapel as $m) {
                        $mid = (int)$m['id_mapel'];
                        $isOn = isset($aktif_ids[$mid]) ? 1 : 0;
                        $urt = max(1, (int)($urutan_map[$mid] ?? ($m['urutan'] ?: 99)));
                        $kel = in_array($m['kelompok'], ['Wajib', 'Muatan Lokal', 'Pilihan'], true) ? $m['kelompok'] : 'Wajib';
                        mysqli_stmt_bind_param($st, 'iiiisi', $sch_id, $mid, $tingkat, $urt, $kel, $isOn);
                        if (mysqli_stmt_execute($st) && $isOn === 1) $cntOn++;
                    }
                    mysqli_stmt_close($st);
                }
                mysqli_commit($koneksi);
                $pesan = "Mapping mapel Kelas $tingkat disimpan ($cntOn mapel aktif).";
                $tipe = 'success';
            } catch (Throwable $e) {
                @mysqli_rollback($koneksi);
                error_log('[erapor/tp mapping] ' . $e->getMessage());
                $pesan = 'Gagal menyimpan mapping mapel kelas. Silakan coba lagi.';
                $tipe = 'error';
            }
        }
    } elseif ($aksi === 'simpan_master_mapel') {
        $tab = $is_admin ? 'master' : 'tp';
        if (!$is_admin) {
            $pesan = 'Hanya Admin/Operator yang dapat mengelola Master Mata Pelajaran.';
            $tipe = 'error';
        } else {
            $edit_mid = (int)($_POST['edit_id_mapel'] ?? 0);
            $kode_m = mb_substr(strtoupper(trim((string)($_POST['kode_mapel'] ?? ''))), 0, 20);
            $nama_m = mb_substr(trim((string)($_POST['nama_mapel'] ?? '')), 0, 120);
            $kel_m = in_array($_POST['kelompok'] ?? '', ['Wajib', 'Muatan Lokal', 'Pilihan'], true) ? $_POST['kelompok'] : 'Wajib';
            $urt_m = max(1, (int)($_POST['urutan_default'] ?? 10));
            $aktif_tingkat_post = is_array($_POST['aktif_tingkat'] ?? null) ? array_map('intval', $_POST['aktif_tingkat']) : [1, 2, 3, 4, 5, 6];

            if ($nama_m === '') {
                $pesan = 'Nama Mata Pelajaran wajib diisi.';
                $tipe = 'error';
            } else {
                if ($kode_m === '') {
                    $kode_m = 'MP-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $nama_m), 0, 5)) . rand(10, 99);
                }
                try {
                    mysqli_begin_transaction($koneksi);
                    if ($edit_mid > 0) {
                        $st = mysqli_prepare($koneksi, "UPDATE mata_pelajaran SET kode_mapel=?, nama_mapel=?, kelompok=? WHERE id_mapel=? AND $sch_cond");
                        if ($st) {
                            mysqli_stmt_bind_param($st, 'sssi', $kode_m, $nama_m, $kel_m, $edit_mid);
                            mysqli_stmt_execute($st);
                            mysqli_stmt_close($st);
                        }
                        $stu = mysqli_prepare($koneksi, "UPDATE erapor_mapel SET urutan=?, kelompok=? WHERE id_mapel=? AND $sch_cond");
                        if ($stu) {
                            mysqli_stmt_bind_param($stu, 'isi', $urt_m, $kel_m, $edit_mid);
                            mysqli_stmt_execute($stu);
                            mysqli_stmt_close($stu);
                        }
                        mysqli_commit($koneksi);
                        $pesan = "Mata pelajaran \"$nama_m\" berhasil diperbarui.";
                        $tipe = 'success';
                    } else {
                        $st = mysqli_prepare($koneksi, "INSERT INTO mata_pelajaran (school_id, kode_mapel, nama_mapel, kelompok, status) VALUES (?, ?, ?, ?, 'Aktif')");
                        $new_mid = 0;
                        if ($st) {
                            mysqli_stmt_bind_param($st, 'isss', $sch_id, $kode_m, $nama_m, $kel_m);
                            mysqli_stmt_execute($st);
                            $new_mid = (int)mysqli_insert_id($koneksi);
                            mysqli_stmt_close($st);
                        }
                        if ($new_mid > 0) {
                            $ste = mysqli_prepare($koneksi, "INSERT IGNORE INTO erapor_mapel (school_id, id_mapel, tingkat, urutan, kelompok, aktif) VALUES (?, ?, ?, ?, ?, ?)");
                            if ($ste) {
                                for ($t = 1; $t <= 6; $t++) {
                                    $is_t_on = in_array($t, $aktif_tingkat_post, true) ? 1 : 0;
                                    mysqli_stmt_bind_param($ste, 'iiiisi', $sch_id, $new_mid, $t, $urt_m, $kel_m, $is_t_on);
                                    mysqli_stmt_execute($ste);
                                }
                                mysqli_stmt_close($ste);
                            }
                        }
                        mysqli_commit($koneksi);
                        $pesan = "Mata pelajaran \"$nama_m\" berhasil ditambahkan.";
                        $tipe = 'success';
                    }
                } catch (Throwable $e) {
                    @mysqli_rollback($koneksi);
                    error_log('[erapor/tp master_mapel] ' . $e->getMessage());
                    $pesan = 'Gagal menyimpan data mata pelajaran (pastikan kode atau nama mapel belum dipakai).';
                    $tipe = 'error';
                }
            }
        }
    } elseif ($aksi === 'hapus_master_mapel') {
        $tab = $is_admin ? 'master' : 'tp';
        if (!$is_admin) {
            $pesan = 'Hanya Admin/Operator yang dapat menghapus Master Mata Pelajaran.';
            $tipe = 'error';
        } else {
            $del_mid = (int)($_POST['del_id_mapel'] ?? 0);
            if ($del_mid > 0) {
                try {
                    $st1 = mysqli_prepare($koneksi, "DELETE FROM erapor_mapel WHERE id_mapel = ? AND $sch_cond");
                    if ($st1) { mysqli_stmt_bind_param($st1, 'i', $del_mid); mysqli_stmt_execute($st1); mysqli_stmt_close($st1); }
                    $ok_del = false;
                    try {
                        $st2 = mysqli_prepare($koneksi, "DELETE FROM mata_pelajaran WHERE id_mapel = ? AND $sch_cond");
                        if ($st2) { mysqli_stmt_bind_param($st2, 'i', $del_mid); $ok_del = mysqli_stmt_execute($st2); mysqli_stmt_close($st2); }
                    } catch (Throwable $fkEx) {
                        $ok_del = false;
                    }
                    if (!$ok_del) {
                        $st3 = mysqli_prepare($koneksi, "UPDATE mata_pelajaran SET status = 'Tidak Aktif' WHERE id_mapel = ? AND $sch_cond");
                        if ($st3) { mysqli_stmt_bind_param($st3, 'i', $del_mid); mysqli_stmt_execute($st3); mysqli_stmt_close($st3); }
                        $pesan = 'Mapel dinonaktifkan dari sistem & dihapus dari daftar rapor (riwayat nilai lama tetap aman).';
                    } else {
                        $pesan = 'Mata pelajaran duplikat/lama berhasil dihapus permanen.';
                    }
                    $tipe = 'success';
                } catch (Throwable $e) {
                    error_log('[erapor/tp hapus_master] ' . $e->getMessage());
                    $pesan = 'Gagal menghapus mata pelajaran.';
                    $tipe = 'error';
                }
            }
        }
    }
}

$mapel_list = tp_load_mapel($koneksi, $tingkat);
$mapel_aktif_kelas = array_values(array_filter($mapel_list, fn($m) => (int)$m['em_aktif'] === 1));
$mapel_dropdown = $mapel_aktif_kelas ?: $mapel_list;
if (!$is_admin) {
    $mapel_dropdown = array_values(array_filter($mapel_dropdown, fn($m) => $tp_guru_boleh_mapel($tingkat, (int)$m['id_mapel'])));
}

$id_mapel = (int)($_REQUEST['id_mapel'] ?? ($id_mapel ?? 0));
$valid_ids = array_map(fn($x) => (int)$x['id_mapel'], $mapel_dropdown);
if (($id_mapel <= 0 || !in_array($id_mapel, $valid_ids, true)) && $mapel_dropdown) {
    $id_mapel = (int)$mapel_dropdown[0]['id_mapel'];
}

/* Data edit TP jika ?edit=... */
$edit_row = null;
$edit_id_get = (int)($_GET['edit'] ?? 0);
if ($edit_id_get > 0) {
    try {
        $sch_cond_tp = erapor_school_where('', $sch_id);
        $st = @mysqli_prepare($koneksi, "SELECT * FROM erapor_tp WHERE id_tp = ? AND $sch_cond_tp LIMIT 1");
        if ($st) {
            mysqli_stmt_bind_param($st, 'i', $edit_id_get);
            mysqli_stmt_execute($st);
            $res = mysqli_stmt_get_result($st);
            $cand = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($st);
            if ($cand && $tp_guru_boleh_mapel((int)$cand['tingkat'], (int)$cand['id_mapel'])) {
                $edit_row = $cand;
                $id_mapel = (int)$edit_row['id_mapel'];
                $tingkat = (int)$edit_row['tingkat'];
                $semester = (string)$edit_row['semester'];
            }
        }
    } catch (Throwable $e) {}
}

/* Data edit Master Mapel jika ?edit_mapel=... */
$edit_mapel_row = null;
$edit_mid_get = (int)($_GET['edit_mapel'] ?? 0);
if ($is_admin && $edit_mid_get > 0) {
    $tab = 'master';
    foreach ($mapel_list as $ml) {
        if ((int)$ml['id_mapel'] === $edit_mid_get) {
            $edit_mapel_row = $ml;
            break;
        }
    }
}

/* Daftar TP sesuai filter */
$tp_list = [];
if ($id_mapel > 0) {
    try {
        $sch_cond_tp = erapor_school_where('', $sch_id);
        $st = @mysqli_prepare(
            $koneksi,
            "SELECT * FROM erapor_tp WHERE $sch_cond_tp AND id_mapel = ? AND tingkat = ? AND semester = ? ORDER BY kode_tp ASC, id_tp ASC"
        );
        if ($st) {
            mysqli_stmt_bind_param($st, 'iis', $id_mapel, $tingkat, $semester);
            mysqli_stmt_execute($st);
            $res = mysqli_stmt_get_result($st);
            if ($res) while ($r = mysqli_fetch_assoc($res)) $tp_list[] = $r;
            mysqli_stmt_close($st);
        }
    } catch (Throwable $e) {}
}

$next_kode = 'TP-' . (count($tp_list) + 1);
$fase_label = erapor_fase($tingkat);
$mapel_nama_tp = 'Mata Pelajaran';
foreach ($mapel_list as $ml_item) {
    if ((int)$ml_item['id_mapel'] === (int)$id_mapel) {
        $mapel_nama_tp = (string)$ml_item['nama_mapel'];
        break;
    }
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.tp-wrap { max-width: 1260px; margin: 0 auto; }
.tp-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 16px; }
.tp-head h1 { margin: 0 0 4px; font-size: 25px; font-weight: 800; }
.tp-head p { margin: 0; font-size: 14px; }
.tp-tabs { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 16px; }
.tp-tab {
  display: inline-flex; align-items: center; gap: 7px; padding: 10px 18px; border-radius: 999px;
  font-size: 13.5px; font-weight: 700; text-decoration: none;
  background: rgba(148, 163, 184, 0.2); color: var(--play-text, #1e293b);
}
.tp-tab.active { background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); color: #fff !important; box-shadow: 0 8px 20px rgba(37,99,235,0.22); }
.tp-card { padding: 22px; margin-bottom: 18px; }
.tp-filter-grid { display: grid; grid-template-columns: 1.4fr 1fr 0.8fr auto; gap: 12px; align-items: end; }
.tp-two { display: grid; grid-template-columns: 1.25fr 0.95fr; gap: 18px; align-items: start; }
.tp-field label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px; }
.tp-fc { width: 100%; height: 42px; padding: 0 12px; font-size: 13.5px; box-sizing: border-box; }
.tp-ta { width: 100%; min-height: 92px; padding: 11px 13px; border-radius: 14px; font-family: inherit; font-size: 13.5px; box-sizing: border-box; resize: vertical; background: var(--play-input-bg, rgba(255,255,255,0.86)); border: 1.5px solid var(--play-row-border, rgba(148,163,184,0.3)); color: var(--play-text, #1e293b); }
.tp-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 42px; padding: 0 18px; border: 0; border-radius: 999px; font-weight: 700; font-size: 13.5px; color: #fff; background: var(--play-cta, linear-gradient(135deg,#2563eb,#0ea5e9)); cursor: pointer; text-decoration: none; }
.tp-btn-sm { height: 32px; padding: 0 12px; font-size: 12px; border-radius: 999px; border: 0; cursor: pointer; font-weight: 700; text-decoration: none; display: inline-flex; align-items: center; }
.tp-btn-edit { background: #e0f2fe; color: #0369a1; }
.tp-btn-del { background: #ffe4e6; color: #be123c; }
html[data-theme="cyber"] .tp-btn-edit, html[data-ui-theme="cyber"] .tp-btn-edit,
html[data-theme="neon"] .tp-btn-edit, html[data-ui-theme="neon"] .tp-btn-edit { background: rgba(14, 165, 233, 0.22); color: #7dd3fc; border: 1px solid rgba(56, 189, 248, 0.35); }
html[data-theme="cyber"] .tp-btn-del, html[data-ui-theme="cyber"] .tp-btn-del,
html[data-theme="neon"] .tp-btn-del, html[data-ui-theme="neon"] .tp-btn-del { background: rgba(244, 63, 94, 0.22); color: #fda4af; border: 1px solid rgba(251, 113, 133, 0.38); }
.tp-badge-fase { display: inline-flex; padding: 4px 11px; border-radius: 999px; font-size: 12px; font-weight: 700; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #2563eb); }
.tp-alert { padding: 13px 16px; border-radius: 16px; margin-bottom: 16px; font-weight: 600; font-size: 13.5px; }
.tp-alert.alert-success { background: #dcfce7; color: #166534; }
.tp-alert.alert-error { background: #ffe4e6; color: #be123c; }
.tp-table { width: 100%; border-collapse: collapse; }
.tp-table th, .tp-table td { padding: 10px 12px; text-align: left; font-size: 13.5px; }
.tp-map-row { display: grid; grid-template-columns: 28px 1fr 68px; gap: 10px; align-items: center; padding: 9px 11px; border-radius: 14px; border: 1px solid var(--play-row-border, rgba(148,163,184,0.22)); margin-bottom: 8px; }
.tp-map-row.off { opacity: 0.58; }
.tp-urt { width: 100%; height: 34px; text-align: center; padding: 0 6px; border-radius: 10px !important; font-weight: 700; font-size: 13px; box-sizing: border-box; }
.tp-master-grid { display: grid; grid-template-columns: 110px 1.4fr 1fr 90px auto; gap: 10px; align-items: end; }
.tp-kode-grid { display: grid; grid-template-columns: 140px 1fr; gap: 12px; margin-bottom: 12px; }
@media screen and (max-width: 980px) { .tp-filter-grid, .tp-two, .tp-master-grid { grid-template-columns: 1fr; } }
@media screen and (max-width: 768px) { .tp-kode-grid { grid-template-columns: 1fr; } }
</style>

<main class="main-content">
<div class="tp-wrap">
    <div class="tp-head">
        <div>
            <h1>🎯 Mapel &amp; Tujuan Pembelajaran (TP) <span class="tp-badge-fase"><?= erapor_h($fase_label); ?> · Kelas <?= $tingkat; ?></span></h1>
            <p>Atur daftar &amp; urutan Mata Pelajaran per kelas, hapus mapel duplikat, dan kelola Tujuan Pembelajaran (TP).</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="tp-btn" style="background:linear-gradient(135deg,#10b981,#059669)" href="nilai.php?id_kelas=<?= (int)($_GET['id_kelas'] ?? 0); ?>&amp;id_mapel=<?= $id_mapel; ?>">📝 Input Nilai &amp; Pilih Bank TP</a>
            <a class="tp-btn" href="setting.php">⚙️ Pengaturan Rapor</a>
        </div>
    </div>

    <?php
    $btp_cnt = 0;
    if (function_exists('bank_tp_for_context')) {
        $sem_n_tp = ($semester === 'Genap') ? 2 : 1;
        $btp_cnt = count(bank_tp_for_context($koneksi, $tingkat, $sem_n_tp, $mapel_nama_tp));
    }
    ?>
    <section class="tp-card glass" style="padding:14px 18px;display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px">
        <div style="font-size:13px;line-height:1.45">
            <strong>📚 Bank CP &amp; TP Bawaan Siap Pakai (<?= $btp_cnt; ?> TP untuk Kelas <?= $tingkat; ?> <?= erapor_h($semester); ?> · <?= erapor_h($mapel_nama_tp); ?>):</strong>
            Mengacu Kepka BSKAP No. 046/H/KR/2025 &amp; Kepka BKPDM No. 020 Tahun 2026. Guru tinggal mencentang langsung di menu <a href="nilai.php?id_mapel=<?= $id_mapel; ?>" style="color:var(--play-accent,#00E5FF);font-weight:800">Input Nilai &amp; Deskripsi</a><?= ($tingkat === 2 && function_exists('bank_tp_canonical_mapel') && bank_tp_canonical_mapel($mapel_nama_tp) === 'Seni Budaya') ? ' (tersedia filter 4 cabang: Seni Rupa, Seni Musik, Seni Tari, Seni Teater).' : '.'; ?>
        </div>
            <?php if ($is_admin): ?>
                <form method="post" onsubmit="return confirm('Muat ulang seluruh data Bank CP & TP bawaan Kurikulum Merdeka?')">
                    <input type="hidden" name="aksi" value="reset_bank_tp_master">
                    <input type="hidden" name="tingkat" value="<?= $tingkat; ?>">
                    <input type="hidden" name="semester" value="<?= erapor_h($semester); ?>">
                    <button type="submit" class="tp-btn" style="height:36px;font-size:12.5px;background:linear-gradient(135deg,#f59e0b,#d97706)">🔄 Reset/Muat Ulang Bank TP Bawaan</button>
                </form>
            <?php endif; ?>
        </section>

    <div class="tp-tabs">
        <a class="tp-tab <?= $tab === 'tp' ? 'active' : ''; ?>" href="tp.php?tab=tp&amp;tingkat=<?= $tingkat; ?>&amp;semester=<?= urlencode($semester); ?>">
            🎯 Tujuan Pembelajaran &amp; Mapel Kelas <?= $tingkat; ?>
        </a>
        <?php if ($is_admin): ?>
            <a class="tp-tab <?= $tab === 'master' ? 'active' : ''; ?>" href="tp.php?tab=master&amp;tingkat=<?= $tingkat; ?>&amp;semester=<?= urlencode($semester); ?>">
                🗂️ Kelola Daftar &amp; Urutan Master Mapel (<?= count($mapel_list); ?>)
            </a>
        <?php endif; ?>
    </div>

    <?php if ($pesan !== ''): ?>
        <div class="tp-alert <?= $tipe === 'error' ? 'alert-error' : 'alert-success'; ?>"><?= erapor_h($pesan); ?></div>
    <?php endif; ?>

    <?php if ($tab === 'master' && $is_admin): ?>
        <section class="tp-card glass">
            <h2 style="margin:0 0 12px;font-size:17px"><?= $edit_mapel_row ? '✏️ Edit Mata Pelajaran' : '➕ Tambah Mata Pelajaran Baru'; ?></h2>
            <form method="post">
                <input type="hidden" name="aksi" value="simpan_master_mapel">
                <input type="hidden" name="tab" value="master">
                <input type="hidden" name="tingkat" value="<?= $tingkat; ?>">
                <input type="hidden" name="semester" value="<?= erapor_h($semester); ?>">
                <input type="hidden" name="edit_id_mapel" value="<?= (int)($edit_mapel_row['id_mapel'] ?? 0); ?>">
                <div class="tp-master-grid">
                    <div class="tp-field">
                        <label>Kode</label>
                        <input class="tp-fc fc" type="text" name="kode_mapel" value="<?= erapor_h($edit_mapel_row['kode_mapel'] ?? ''); ?>" placeholder="KM-...">
                    </div>
                    <div class="tp-field">
                        <label>Nama Mata Pelajaran</label>
                        <input class="tp-fc fc" type="text" name="nama_mapel" value="<?= erapor_h($edit_mapel_row['nama_mapel'] ?? ''); ?>" placeholder="Contoh: Pendidikan Pancasila" required>
                    </div>
                    <div class="tp-field">
                        <label>Kelompok</label>
                        <select class="tp-fc fc" name="kelompok">
                            <?php foreach (['Wajib', 'Muatan Lokal', 'Pilihan'] as $kl): ?>
                                <option value="<?= $kl; ?>" <?= ($edit_mapel_row['kelompok'] ?? 'Wajib') === $kl ? 'selected' : ''; ?>><?= $kl; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="tp-field">
                        <label>Urutan</label>
                        <input class="tp-fc fc" type="number" min="1" max="99" name="urutan_default" value="<?= (int)($edit_mapel_row['urutan'] ?? (count($mapel_list) + 1)); ?>">
                    </div>
                    <div style="display:flex;gap:8px">
                        <button type="submit" class="tp-btn">💾 <?= $edit_mapel_row ? 'Simpan' : 'Tambah'; ?></button>
                        <?php if ($edit_mapel_row): ?>
                            <a class="tp-btn" style="background:rgba(148,163,184,0.25);color:inherit" href="tp.php?tab=master&amp;tingkat=<?= $tingkat; ?>">Batal</a>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!$edit_mapel_row): ?>
                <div style="margin-top:12px;display:flex;flex-wrap:wrap;gap:10px;align-items:center;font-size:13px">
                    <strong>Aktif otomatis pada tingkat kelas:</strong>
                    <?php for ($tk_opt = 1; $tk_opt <= 6; $tk_opt++): ?>
                        <label style="display:inline-flex;align-items:center;gap:5px;cursor:pointer;padding:4px 10px;border-radius:999px;background:rgba(148,163,184,0.16)">
                            <input type="checkbox" name="aktif_tingkat[]" value="<?= $tk_opt; ?>" checked>
                            <span>Kelas <?= $tk_opt; ?></span>
                        </label>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>
            </form>
        </section>

        <section class="tp-card glass">
            <h2 style="margin:0 0 6px;font-size:17px">📋 Daftar Master Mata Pelajaran (<?= count($mapel_list); ?>)</h2>
            <p style="margin:0 0 14px;font-size:13px">Hapus mapel duplikat/lama yang tidak terpakai (mis. <em>B. Daerah, IPA, IPS, PPKN, Penjaskes</em>) agar daftar mapel bersih.</p>
            <div style="overflow-x:auto">
                <table class="tp-table dt">
                    <thead>
                        <tr>
                            <th style="width:70px">Urutan</th>
                            <th style="width:110px">Kode</th>
                            <th>Nama Mata Pelajaran</th>
                            <th style="width:140px">Kelompok</th>
                            <th style="width:155px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mapel_list as $m): ?>
                            <tr>
                                <td><strong><?= (int)$m['urutan']; ?></strong></td>
                                <td><?= erapor_h($m['kode_mapel'] ?: '-'); ?></td>
                                <td><strong><?= erapor_h($m['nama_mapel']); ?></strong></td>
                                <td><?= erapor_h($m['kelompok'] ?: 'Wajib'); ?></td>
                                <td>
                                    <div style="display:flex;gap:6px">
                                        <a class="tp-btn-sm tp-btn-edit" href="tp.php?tab=master&amp;edit_mapel=<?= (int)$m['id_mapel']; ?>&amp;tingkat=<?= $tingkat; ?>">Edit</a>
                                        <form method="post" onsubmit="return confirm('Hapus atau nonaktifkan mata pelajaran ini?');" style="display:inline">
                                            <input type="hidden" name="aksi" value="hapus_master_mapel">
                                            <input type="hidden" name="del_id_mapel" value="<?= (int)$m['id_mapel']; ?>">
                                            <input type="hidden" name="tingkat" value="<?= $tingkat; ?>">
                                            <button type="submit" class="tp-btn-sm tp-btn-del">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

    <?php else: ?>
    <!-- Filter -->
    <section class="tp-card glass">
        <form method="get">
            <input type="hidden" name="tab" value="tp">
            <div class="tp-filter-grid">
                <div class="tp-field">
                    <label>Mata Pelajaran (Aktif Kelas <?= $tingkat; ?>)</label>
                    <select class="tp-fc fc" name="id_mapel" onchange="this.form.submit()">
                        <?php foreach ($mapel_dropdown as $m): ?>
                            <option value="<?= (int)$m['id_mapel']; ?>" <?= $id_mapel === (int)$m['id_mapel'] ? 'selected' : ''; ?>>
                                <?= erapor_h($m['nama_mapel']); ?> (<?= erapor_h($m['kelompok'] ?: 'Wajib'); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="tp-field">
                    <label>Kelas / Fase</label>
                    <select class="tp-fc fc" name="tingkat" onchange="this.form.submit()">
                        <?php foreach ($allowed_tingkat as $i): ?>
                            <option value="<?= $i; ?>" <?= $tingkat === $i ? 'selected' : ''; ?>>
                                Kelas <?= $i; ?> (<?= erapor_fase($i); ?>)
                            </option>
                        <?php endforeach; ?>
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

                    <div class="tp-kode-grid">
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
                <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:12px">
                    <h2 style="margin:0;font-size:17px">📋 Daftar TP Aktif (<?= count($tp_list); ?>)</h2>
                    <?php if ($btp_cnt > 0 && $id_mapel > 0): ?>
                        <form method="post" style="display:inline">
                            <input type="hidden" name="aksi" value="tarik_bank_tp">
                            <input type="hidden" name="id_mapel" value="<?= (int)$id_mapel; ?>">
                            <input type="hidden" name="tingkat" value="<?= (int)$tingkat; ?>">
                            <input type="hidden" name="semester" value="<?= erapor_h($semester); ?>">
                            <button type="submit" class="tp-btn" style="height:36px;font-size:12.5px;background:linear-gradient(135deg,#0ea5e9,#2563eb)">📥 Tarik <?= $btp_cnt; ?> TP dari Bank Bawaan ke Tabel Nilai</button>
                        </form>
                    <?php endif; ?>
                </div>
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
                                            <a class="tp-btn-sm tp-btn-edit" href="tp.php?edit=<?= (int)$tp['id_tp']; ?>">Edit</a>
                                            <form method="post" onsubmit="return confirm('Hapus TP ini?')" style="display:inline">
                                                <input type="hidden" name="aksi" value="hapus_tp">
                                                <input type="hidden" name="id_tp" value="<?= (int)$tp['id_tp']; ?>">
                                                <input type="hidden" name="id_mapel" value="<?= (int)$id_mapel; ?>">
                                                <input type="hidden" name="tingkat" value="<?= (int)$tingkat; ?>">
                                                <input type="hidden" name="semester" value="<?= erapor_h($semester); ?>">
                                                <button type="submit" class="tp-btn-sm tp-btn-del">Hapus</button>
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

        <!-- Kolom Kanan: Mapping & Urutan Mapel per Kelas -->
        <section class="tp-card glass">
            <h2 style="margin:0 0 6px;font-size:17px">📚 Mapel Aktif untuk Kelas <?= $tingkat; ?> (<?= count($mapel_aktif_kelas); ?> Aktif)</h2>
            <p style="margin:0 0 14px;font-size:12.5px">
                <?= $is_admin ? "Centang mapel yang diajarkan di Kelas $tingkat (" . erapor_h($fase_label) . ") dan atur nomor urut tampil di rapor/leger." : "Daftar mapel yang aktif pada Kelas $tingkat (" . erapor_h($fase_label) . "). Pengubahan mapel kelas dilakukan oleh Admin/Operator."; ?>
            </p>
            <form method="post">
                <input type="hidden" name="aksi" value="simpan_mapping_kelas">
                <input type="hidden" name="id_mapel" value="<?= (int)$id_mapel; ?>">
                <input type="hidden" name="tingkat" value="<?= (int)$tingkat; ?>">
                <input type="hidden" name="semester" value="<?= erapor_h($semester); ?>">

                <div style="display:grid;grid-template-columns:28px 1fr 68px;gap:10px;padding:0 11px 6px;font-size:11px;font-weight:800;text-transform:uppercase;opacity:0.75">
                    <span>Aktif</span>
                    <span>Mata Pelajaran</span>
                    <span style="text-align:center">Urutan</span>
                </div>

                <?php foreach ($mapel_list as $m):
                    $mid = (int)$m['id_mapel'];
                    $isOn = (int)$m['em_aktif'] === 1;
                ?>
                    <label class="tp-map-row <?= $isOn ? '' : 'off'; ?>" style="cursor:<?= $is_admin ? 'pointer' : 'default'; ?>">
                        <input type="checkbox" name="mapel_aktif[<?= $mid; ?>]" value="1" <?= $isOn ? 'checked' : ''; ?>
                               <?= $is_admin ? 'onchange="this.closest(\'.tp-map-row\').classList.toggle(\'off\', !this.checked)"' : 'disabled'; ?>
                               style="width:18px;height:18px;cursor:<?= $is_admin ? 'pointer' : 'not-allowed'; ?>">
                        <div style="min-width:0">
                            <div style="font-weight:700;font-size:13px"><?= erapor_h($m['nama_mapel']); ?></div>
                            <small><?= erapor_h($m['kelompok'] ?: 'Wajib'); ?> · <?= erapor_h($m['kode_mapel'] ?: '-'); ?></small>
                        </div>
                        <input class="fc tp-urt" type="number" min="1" max="99" name="urutan_kelas[<?= $mid; ?>]" value="<?= (int)$m['urutan']; ?>" <?= $is_admin ? '' : 'readonly'; ?>>
                    </label>
                <?php endforeach; ?>

                <?php if ($is_admin): ?>
                <div style="margin-top:14px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                    <a href="tp.php?tab=master&amp;tingkat=<?= $tingkat; ?>" style="font-size:12.5px;font-weight:700">🗂️ Hapus Mapel Duplikat →</a>
                    <button type="submit" class="tp-btn" style="background:linear-gradient(135deg,#10b981,#059669)">💾 Simpan Mapping Kelas <?= $tingkat; ?></button>
                </div>
                <?php endif; ?>
            </form>
        </section>
    </div>
    <?php endif; ?>
</div>
</main>
</body>
</html>
