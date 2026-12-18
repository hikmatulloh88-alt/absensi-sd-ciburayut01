<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator');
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
$menu_aktif = 'bosp';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Administrasi & SPJ BOSP';

bosp_ensure_schema($koneksi);
$kop = bosp_get_kop($koneksi, $school_id, $school_ctx);
$cfg = bosp_get_setting($koneksi, $school_id, $school_ctx, $kop);

$tab = trim((string)($_GET['tab'] ?? $_POST['active_tab'] ?? 'si'));
if (!in_array($tab, ['si', 'spj', 'bku', 'laporan', 'setting'], true)) {
    $tab = 'si';
}

$tahun = max(2020, min(2050, (int)($_REQUEST['tahun'] ?? ($cfg['tahun_anggaran'] ?: date('Y')))));
$bulan = max(0, min(12, (int)($_REQUEST['bulan'] ?? 0)));
$schWhere = bosp_school_where('', $school_id);
$uidBy = (int)($_SESSION['user_id'] ?? 0);

$pesan = '';
$tipe = '';

/* Redirect flash helper (jika perlu) */
if (isset($_GET['msg']) && $_GET['msg'] !== '') {
    $pesan = trim((string)$_GET['msg']);
    $tipe = ($_GET['tipe'] ?? '') === 'error' ? 'error' : 'success';
}

$parseNominal = function ($raw): int {
    $digits = preg_replace('/[^0-9]/', '', (string)$raw);
    return $digits !== '' ? max(0, (int)$digits) : 0;
};

/* ===== POST HANDLERS ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = trim((string)($_POST['aksi'] ?? ''));
    if (!bosp_verify_csrf()) {
        $pesan = 'Sesi formulir tidak valid / kedaluwarsa. Muat ulang halaman lalu coba lagi.';
        $tipe = 'error';
    } elseif ($aksi === 'simpan_setting') {
        $tab = 'setting';
        $sTa   = max(2020, min(2050, (int)($_POST['tahun_anggaran'] ?? date('Y'))));
        $sBank = mb_substr(trim((string)($_POST['nama_bank'] ?? 'Bank BJB')), 0, 120);
        $sCab  = mb_substr(trim((string)($_POST['cabang_bank'] ?? '')), 0, 120);
        $sRek  = mb_substr(trim((string)($_POST['no_rekening_sekolah'] ?? '')), 0, 60);
        $sNmRk = mb_substr(trim((string)($_POST['nama_rekening_sekolah'] ?? '')), 0, 150);
        $sNpwp = mb_substr(trim((string)($_POST['npwp_sekolah'] ?? '')), 0, 40);
        $sPagu = $parseNominal($_POST['pagu_tahunan'] ?? 0);
        $kNama = mb_substr(trim((string)($_POST['kepsek_nama'] ?? '')), 0, 150);
        $kNip  = mb_substr(trim((string)($_POST['kepsek_nip'] ?? '')), 0, 60);
        $kNik  = mb_substr(trim((string)($_POST['kepsek_nik'] ?? '')), 0, 40);
        $kHp   = mb_substr(trim((string)($_POST['kepsek_hp'] ?? '')), 0, 30);
        $bNama = mb_substr(trim((string)($_POST['bendahara_nama'] ?? '')), 0, 150);
        $bNip  = mb_substr(trim((string)($_POST['bendahara_nip'] ?? '')), 0, 60);
        $bNik  = mb_substr(trim((string)($_POST['bendahara_nik'] ?? '')), 0, 40);
        $bHp   = mb_substr(trim((string)($_POST['bendahara_hp'] ?? '')), 0, 30);
        $oNama = mb_substr(trim((string)($_POST['operator_nama'] ?? '')), 0, 150);
        $oNip  = mb_substr(trim((string)($_POST['operator_nip'] ?? '')), 0, 60);

        try {
            $st = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_setting
                 (school_id, tahun_anggaran, nama_bank, cabang_bank, no_rekening_sekolah, nama_rekening_sekolah, npwp_sekolah, pagu_tahunan, kepsek_nama, kepsek_nip, kepsek_nik, kepsek_hp, bendahara_nama, bendahara_nip, bendahara_nik, bendahara_hp, operator_nama, operator_nip)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   tahun_anggaran=VALUES(tahun_anggaran), nama_bank=VALUES(nama_bank), cabang_bank=VALUES(cabang_bank),
                   no_rekening_sekolah=VALUES(no_rekening_sekolah), nama_rekening_sekolah=VALUES(nama_rekening_sekolah),
                   npwp_sekolah=VALUES(npwp_sekolah), pagu_tahunan=VALUES(pagu_tahunan),
                   kepsek_nama=VALUES(kepsek_nama), kepsek_nip=VALUES(kepsek_nip), kepsek_nik=VALUES(kepsek_nik), kepsek_hp=VALUES(kepsek_hp),
                   bendahara_nama=VALUES(bendahara_nama), bendahara_nip=VALUES(bendahara_nip), bendahara_nik=VALUES(bendahara_nik), bendahara_hp=VALUES(bendahara_hp),
                   operator_nama=VALUES(operator_nama), operator_nip=VALUES(operator_nip)"
            );
            if ($st) {
                mysqli_stmt_bind_param(
                    $st,
                    'iisssssissssssssss',
                    $school_id, $sTa, $sBank, $sCab, $sRek, $sNmRk, $sNpwp, $sPagu,
                    $kNama, $kNip, $kNik, $kHp, $bNama, $bNip, $bNik, $bHp, $oNama, $oNip
                );
                if (mysqli_stmt_execute($st)) {
                    $cfg = bosp_get_setting($koneksi, $school_id, $school_ctx, $kop);
                    $tahun = $sTa;
                    $pesan = 'Pengaturan Rekening Sekolah & Pejabat BOSP berhasil disimpan.';
                    $tipe = 'success';
                } else {
                    $pesan = 'Gagal menyimpan pengaturan BOSP.';
                    $tipe = 'error';
                }
                mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
            error_log('[bosp/index simpan_setting] ' . $e->getMessage());
            $pesan = 'Terjadi kesalahan saat menyimpan pengaturan BOSP.';
            $tipe = 'error';
        }
    } elseif ($aksi === 'tambah_rekanan') {
        $tab = 'setting';
        $rKat  = in_array(($_POST['kategori'] ?? 'toko'), ['toko', 'ptk', 'jasa', 'lainnya'], true) ? (string)$_POST['kategori'] : 'toko';
        $rNama = mb_substr(trim((string)($_POST['nama_penerima'] ?? '')), 0, 160);
        $rBank = mb_substr(trim((string)($_POST['nama_bank'] ?? '')), 0, 100);
        $rRek  = mb_substr(trim((string)($_POST['no_rekening'] ?? '')), 0, 60);
        $rNpwp = mb_substr(trim((string)($_POST['npwp'] ?? '')), 0, 40);
        $rAlm  = mb_substr(trim((string)($_POST['alamat'] ?? '')), 0, 255);
        $rHp   = mb_substr(trim((string)($_POST['no_hp'] ?? '')), 0, 30);

        if ($rNama === '') {
            $pesan = 'Nama penerima / toko / PTK wajib diisi.';
            $tipe = 'error';
        } else {
            try {
                $st = mysqli_prepare($koneksi, "INSERT INTO bosp_rekanan (school_id, kategori, nama_penerima, nama_bank, no_rekening, npwp, alamat, no_hp) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'isssssss', $school_id, $rKat, $rNama, $rBank, $rRek, $rNpwp, $rAlm, $rHp);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = "Data rekening penerima '{$rNama}' berhasil disimpan.";
                        $tipe = 'success';
                    }
                    mysqli_stmt_close($st);
                }
            } catch (Throwable $e) {
                error_log('[bosp/index tambah_rekanan] ' . $e->getMessage());
                $pesan = 'Gagal menambah data rekanan.';
                $tipe = 'error';
            }
        }
    } elseif ($aksi === 'hapus_rekanan') {
        $tab = 'setting';
        $delRek = max(0, (int)($_POST['del_id_rekanan'] ?? 0));
        if ($delRek > 0) {
            try {
                $st = mysqli_prepare($koneksi, "DELETE FROM bosp_rekanan WHERE id_rekanan = ? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $delRek);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = 'Rekanan / penerima berhasil dihapus.';
                        $tipe = 'success';
                    }
                    mysqli_stmt_close($st);
                }
            } catch (Throwable $ignored) {}
        }
    } elseif ($aksi === 'simpan_si') {
        $tab = 'si';
        $idSi = max(0, (int)($_POST['id_si'] ?? 0));
        $tglSi = trim((string)($_POST['tanggal_surat'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglSi)) $tglSi = date('Y-m-d');
        $yrSi = (int)date('Y', strtotime($tglSi) ?: time());
        $noSi = mb_substr(trim((string)($_POST['nomor_surat'] ?? '')), 0, 120);
        if ($noSi === '') $noSi = bosp_next_si_nomor($koneksi, $school_id, $kop, $tglSi);
        $lampSi = mb_substr(trim((string)($_POST['lampiran'] ?? '1 (Satu) Berkas Rincian Rekening')), 0, 120);
        $perSi  = mb_substr(trim((string)($_POST['perihal'] ?? 'Permohonan Pemindahbukuan / Transfer Dana BOSP')), 0, 255);
        $bankSi = mb_substr(trim((string)($_POST['bank_tujuan'] ?? ($cfg['nama_bank'] . ' ' . $cfg['cabang_bank']))), 0, 160);
        $sumbSi = mb_substr(trim((string)($_POST['sumber_dana'] ?? ('Dana BOSP Reguler Tahun Anggaran ' . $yrSi))), 0, 160);
        $tujSi  = mb_substr(trim((string)($_POST['tujuan_penggunaan'] ?? '')), 0, 255);
        $catSi  = trim((string)($_POST['catatan'] ?? ''));

        $rawItems = json_decode((string)($_POST['si_items_json'] ?? '[]'), true);
        $cleanItems = [];
        $totSi = 0;
        if (is_array($rawItems)) {
            foreach ($rawItems as $it) {
                if (!is_array($it)) continue;
                $nm = trim((string)($it['nama'] ?? ''));
                $bk = trim((string)($it['bank'] ?? ''));
                $rk = trim((string)($it['rekening'] ?? ''));
                $ur = trim((string)($it['uraian'] ?? ''));
                $nmVal = max(0, (int)($it['nominal'] ?? 0));
                if ($nm === '' && $rk === '' && $nmVal <= 0) continue;
                $cleanItems[] = ['nama' => $nm ?: '-', 'bank' => $bk ?: '-', 'rekening' => $rk ?: '-', 'uraian' => $ur ?: '-', 'nominal' => $nmVal];
                $totSi += $nmVal;
            }
        }

        if (!$cleanItems) {
            $pesan = 'Tambahkan minimal 1 baris penerima rekening transfer pada Standing Instruction.';
            $tipe = 'error';
        } else {
            $jsonItems = json_encode($cleanItems, JSON_UNESCAPED_UNICODE);
            try {
                if ($idSi > 0) {
                    $st = mysqli_prepare($koneksi, "UPDATE bosp_si SET tahun=?, nomor_surat=?, tanggal_surat=?, lampiran=?, perihal=?, bank_tujuan=?, sumber_dana=?, tujuan_penggunaan=?, total_nominal=?, catatan=?, items_json=? WHERE id_si=? AND $schWhere LIMIT 1");
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'isssssssissi', $yrSi, $noSi, $tglSi, $lampSi, $perSi, $bankSi, $sumbSi, $tujSi, $totSi, $catSi, $jsonItems, $idSi);
                        if (mysqli_stmt_execute($st)) {
                            $pesan = "Standing Instruction {$noSi} berhasil diperbarui (" . bosp_rupiah($totSi) . ").";
                            $tipe = 'success';
                        }
                        mysqli_stmt_close($st);
                    }
                } else {
                    $st = mysqli_prepare($koneksi, "INSERT INTO bosp_si (school_id, tahun, nomor_surat, tanggal_surat, lampiran, perihal, bank_tujuan, sumber_dana, tujuan_penggunaan, total_nominal, catatan, items_json, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))");
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'iisssssssissi', $school_id, $yrSi, $noSi, $tglSi, $lampSi, $perSi, $bankSi, $sumbSi, $tujSi, $totSi, $catSi, $jsonItems, $uidBy);
                        if (mysqli_stmt_execute($st)) {
                            $_GET['edit_si'] = (int)mysqli_insert_id($koneksi);
                            $pesan = "Standing Instruction {$noSi} tersimpan (" . count($cleanItems) . " penerima · Total " . bosp_rupiah($totSi) . ").";
                            $tipe = 'success';
                        }
                        mysqli_stmt_close($st);
                    }
                }
            } catch (Throwable $e) {
                error_log('[bosp/index simpan_si] ' . $e->getMessage());
                $pesan = 'Gagal menyimpan Standing Instruction.';
                $tipe = 'error';
            }
        }
    } elseif ($aksi === 'hapus_si') {
        $tab = 'si';
        $delSi = max(0, (int)($_POST['del_id_si'] ?? 0));
        if ($delSi > 0) {
            try {
                $st = mysqli_prepare($koneksi, "DELETE FROM bosp_si WHERE id_si = ? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $delSi);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = 'Arsip Standing Instruction berhasil dihapus.';
                        $tipe = 'success';
                    }
                    mysqli_stmt_close($st);
                }
            } catch (Throwable $ignored) {}
        }
    } elseif ($aksi === 'simpan_transaksi') {
        $jenisTrx = ($_POST['jenis'] ?? 'belanja') === 'terima' ? 'terima' : 'belanja';
        $tab = $jenisTrx === 'terima' ? 'bku' : 'spj';
        $idTrx = max(0, (int)($_POST['id_trx'] ?? 0));
        $tglTrx = trim((string)($_POST['tanggal'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglTrx)) $tglTrx = date('Y-m-d');
        $yrTrx = (int)date('Y', strtotime($tglTrx) ?: time());
        $thpTrx = mb_substr(trim((string)($_POST['tahap'] ?? 'Tahap 1')), 0, 40);
        $noBukti = mb_substr(trim((string)($_POST['no_bukti'] ?? '')), 0, 80);
        if ($noBukti === '') $noBukti = bosp_next_bukti_no($koneksi, $school_id, $tglTrx, $jenisTrx);
        $kdKeg = mb_substr(trim((string)($_POST['kode_kegiatan'] ?? '')), 0, 120);
        $kdRek = mb_substr(trim((string)($_POST['kode_rekening'] ?? '')), 0, 120);
        $jnsBel = mb_substr(trim((string)($_POST['jenis_belanja'] ?? 'Barang & Jasa')), 0, 60);
        $uraian = mb_substr(trim((string)($_POST['uraian'] ?? '')), 0, 255);
        $idRek  = max(0, (int)($_POST['id_rekanan'] ?? 0));
        $penNm  = mb_substr(trim((string)($_POST['penerima_nama'] ?? '')), 0, 160);
        $penAlm = mb_substr(trim((string)($_POST['penerima_alamat'] ?? '')), 0, 255);
        $penNpwp = mb_substr(trim((string)($_POST['penerima_npwp'] ?? '')), 0, 40);
        $cara   = mb_substr(trim((string)($_POST['cara_bayar'] ?? 'Non-Tunai / Bank')), 0, 30);
        $bruto  = $parseNominal($_POST['nominal_bruto'] ?? 0);
        $ppnVal = $jenisTrx === 'belanja' ? $parseNominal($_POST['ppn'] ?? 0) : 0;
        $pphJns = $jenisTrx === 'belanja' ? mb_substr(trim((string)($_POST['pph_jenis'] ?? '')), 0, 30) : '';
        $pphVal = $jenisTrx === 'belanja' ? $parseNominal($_POST['pph_nilai'] ?? 0) : 0;
        $stPjk  = ($ppnVal + $pphVal > 0)
            ? (in_array(($_POST['status_pajak'] ?? 'belum_setor'), ['belum_setor', 'sudah_setor'], true) ? (string)$_POST['status_pajak'] : 'belum_setor')
            : 'none';
        $ntpn   = mb_substr(trim((string)($_POST['ntpn'] ?? '')), 0, 60);
        $tglSet = trim((string)($_POST['tgl_setor_pajak'] ?? ''));
        $tglSetSql = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglSet) ? $tglSet : null;
        $catTrx = trim((string)($_POST['catatan'] ?? ''));

        $rawTrxItems = json_decode((string)($_POST['trx_items_json'] ?? '[]'), true);
        $cleanTrxItems = [];
        $sumItemBruto = 0;
        if (is_array($rawTrxItems)) {
            foreach ($rawTrxItems as $ti) {
                if (!is_array($ti)) continue;
                $nm = trim((string)($ti['nama'] ?? ''));
                $qty = max(0.01, (float)($ti['qty'] ?? 1));
                $sat = trim((string)($ti['satuan'] ?? 'pcs')) ?: 'pcs';
                $hrg = max(0, (int)($ti['harga'] ?? 0));
                if ($nm === '' && $hrg <= 0) continue;
                $cleanTrxItems[] = ['nama' => $nm ?: $uraian, 'qty' => $qty, 'satuan' => $sat, 'harga' => $hrg];
                $sumItemBruto += (int)round($qty * $hrg);
            }
        }
        if ($bruto <= 0 && $sumItemBruto > 0) {
            $bruto = $sumItemBruto;
        }
        $jsonTrxItems = json_encode($cleanTrxItems, JSON_UNESCAPED_UNICODE);

        if ($uraian === '' || $bruto <= 0) {
            $pesan = 'Uraian transaksi dan Nominal Bruto (> 0) wajib diisi.';
            $tipe = 'error';
        } else {
            try {
                if ($idTrx > 0) {
                    $st = mysqli_prepare(
                        $koneksi,
                        "UPDATE bosp_transaksi
                         SET tahun=?, jenis=?, tahap=?, tanggal=?, no_bukti=?, kode_kegiatan=?, kode_rekening=?, jenis_belanja=?, uraian=?, id_rekanan=NULLIF(?,0), penerima_nama=?, penerima_alamat=?, penerima_npwp=?, cara_bayar=?, nominal_bruto=?, ppn=?, pph_jenis=?, pph_nilai=?, status_pajak=?, ntpn=?, tgl_setor_pajak=?, items_json=?, catatan=?
                         WHERE id_trx=? AND $schWhere LIMIT 1"
                    );
                    if ($st) {
                        mysqli_stmt_bind_param(
                            $st,
                            'issssssssissssiisisssssi',
                            $yrTrx, $jenisTrx, $thpTrx, $tglTrx, $noBukti, $kdKeg, $kdRek, $jnsBel, $uraian,
                            $idRek, $penNm, $penAlm, $penNpwp, $cara, $bruto, $ppnVal, $pphJns, $pphVal,
                            $stPjk, $ntpn, $tglSetSql, $jsonTrxItems, $catTrx, $idTrx
                        );
                        if (mysqli_stmt_execute($st)) {
                            $pesan = "Transaksi {$noBukti} berhasil diperbarui.";
                            $tipe = 'success';
                        }
                        mysqli_stmt_close($st);
                    }
                } else {
                    $st = mysqli_prepare(
                        $koneksi,
                        "INSERT INTO bosp_transaksi
                         (school_id, tahun, jenis, tahap, tanggal, no_bukti, kode_kegiatan, kode_rekening, jenis_belanja, uraian, id_rekanan, penerima_nama, penerima_alamat, penerima_npwp, cara_bayar, nominal_bruto, ppn, pph_jenis, pph_nilai, status_pajak, ntpn, tgl_setor_pajak, items_json, catatan, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))"
                    );
                    if ($st) {
                        mysqli_stmt_bind_param(
                            $st,
                            'iissssssssissssiisisssssi',
                            $school_id, $yrTrx, $jenisTrx, $thpTrx, $tglTrx, $noBukti, $kdKeg, $kdRek, $jnsBel, $uraian,
                            $idRek, $penNm, $penAlm, $penNpwp, $cara, $bruto, $ppnVal, $pphJns, $pphVal,
                            $stPjk, $ntpn, $tglSetSql, $jsonTrxItems, $catTrx, $uidBy
                        );
                        if (mysqli_stmt_execute($st)) {
                            $pesan = ($jenisTrx === 'terima' ? 'Penerimaan BOSP' : 'Transaksi SPJ') . " {$noBukti} (" . bosp_rupiah($bruto) . ") berhasil disimpan ke BKU.";
                            $tipe = 'success';
                        }
                        mysqli_stmt_close($st);
                    }
                }
            } catch (Throwable $e) {
                error_log('[bosp/index simpan_trx] ' . $e->getMessage());
                $pesan = 'Gagal menyimpan transaksi BOSP.';
                $tipe = 'error';
            }
        }
    } elseif ($aksi === 'hapus_transaksi') {
        $tab = trim((string)($_POST['active_tab'] ?? 'spj'));
        $delTrx = max(0, (int)($_POST['del_id_trx'] ?? 0));
        if ($delTrx > 0) {
            try {
                $st = mysqli_prepare($koneksi, "DELETE FROM bosp_transaksi WHERE id_trx = ? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $delTrx);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = 'Transaksi BOSP berhasil dihapus dari BKU.';
                        $tipe = 'success';
                    }
                    mysqli_stmt_close($st);
                }
            } catch (Throwable $ignored) {}
        }
    } elseif ($aksi === 'import_arkas') {
        $tab = 'bku';
        $rows = json_decode((string)($_POST['arkas_rows_json'] ?? '[]'), true);
        if (!is_array($rows) || !$rows) {
            $pesan = 'Tidak ada baris BKU valid yang dikirim dari file Excel.';
            $tipe = 'error';
        } else {
            $imported = 0;
            try {
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_transaksi
                     (school_id, tahun, jenis, tahap, tanggal, no_bukti, kode_kegiatan, kode_rekening, jenis_belanja, uraian, cara_bayar, nominal_bruto, status_pajak, created_by)
                     VALUES (?, ?, ?, 'Impor ARKAS', ?, ?, ?, ?, 'Barang & Jasa', ?, 'Non-Tunai / Bank', ?, 'none', NULLIF(?,0))"
                );
                if ($st) {
                    foreach ($rows as $row) {
                        if (!is_array($row)) continue;
                        $jns = ($row['jenis'] ?? 'belanja') === 'terima' ? 'terima' : 'belanja';
                        $tgl = trim((string)($row['tanggal'] ?? date('Y-m-d')));
                        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = date('Y-m-d');
                        $yr  = (int)date('Y', strtotime($tgl) ?: time());
                        $nb  = mb_substr(trim((string)($row['no_bukti'] ?? bosp_next_bukti_no($koneksi, $school_id, $tgl, $jns))), 0, 80);
                        $keg = mb_substr(trim((string)($row['kode_kegiatan'] ?? '')), 0, 120);
                        $rek = mb_substr(trim((string)($row['kode_rekening'] ?? '')), 0, 120);
                        $ur  = mb_substr(trim((string)($row['uraian'] ?? 'Transaksi ARKAS')), 0, 255);
                        $nom = max(0, (int)($row['nominal'] ?? 0));
                        if ($ur === '' || $nom <= 0) continue;
                        mysqli_stmt_bind_param($st, 'iissssssii', $school_id, $yr, $jns, $tgl, $nb, $keg, $rek, $ur, $nom, $uidBy);
                        if (mysqli_stmt_execute($st)) $imported++;
                    }
                    mysqli_stmt_close($st);
                }
                $pesan = "Berhasil mengimpor {$imported} baris transaksi BKU ARKAS ke database BOSP.";
                $tipe = $imported > 0 ? 'success' : 'error';
            } catch (Throwable $e) {
                error_log('[bosp/index import_arkas] ' . $e->getMessage());
                $pesan = 'Gagal mengimpor baris Excel BKU.';
                $tipe = 'error';
            }
        }
    }
}

/* ===== MUAT DATA PENDUKUNG ===== */
$guruList = [];
try {
    $qg = @mysqli_query($koneksi, "SELECT id_guru, nama, nip, jabatan FROM guru WHERE status='Aktif' AND $schWhere ORDER BY nama ASC");
    if ($qg) while ($r = mysqli_fetch_assoc($qg)) $guruList[] = $r;
} catch (Throwable $ignored) {}

$rekananList = [];
try {
    $qr = @mysqli_query($koneksi, "SELECT * FROM bosp_rekanan WHERE $schWhere ORDER BY kategori ASC, nama_penerima ASC");
    if ($qr) while ($r = mysqli_fetch_assoc($qr)) $rekananList[] = $r;
} catch (Throwable $ignored) {}

$siList = [];
$editSi = null;
$editSiId = max(0, (int)($_GET['edit_si'] ?? 0));
try {
    $qsi = @mysqli_query($koneksi, "SELECT * FROM bosp_si WHERE $schWhere ORDER BY tanggal_surat DESC, id_si DESC LIMIT 120");
    if ($qsi) {
        while ($r = mysqli_fetch_assoc($qsi)) {
            if ($editSiId > 0 && (int)$r['id_si'] === $editSiId) $editSi = $r;
            $siList[] = $r;
        }
    }
} catch (Throwable $ignored) {}

$trxList = [];
$editTrx = null;
$editTrxId = max(0, (int)($_GET['edit_trx'] ?? 0));
$fromTrxId = max(0, (int)($_GET['from_trx'] ?? 0));
$prefillSiFromTrx = null;
try {
    $bFilter = $bulan > 0 ? " AND MONTH(tanggal) = $bulan" : "";
    $qt = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE $schWhere AND tahun = $tahun $bFilter ORDER BY tanggal ASC, id_trx ASC");
    if ($qt) {
        while ($r = mysqli_fetch_assoc($qt)) {
            if ($editTrxId > 0 && (int)$r['id_trx'] === $editTrxId) $editTrx = $r;
            if ($fromTrxId > 0 && (int)$r['id_trx'] === $fromTrxId) $prefillSiFromTrx = $r;
            $trxList[] = $r;
        }
    }
} catch (Throwable $ignored) {}

$summary = bosp_bku_summary($koneksi, $school_id, $tahun, $bulan > 0 ? $bulan : 12);
$belanjaRows = array_values(array_filter($trxList, function ($r) {
    return ($r['jenis'] ?? '') === 'belanja';
}));
$recentBelanja = array_reverse($belanjaRows);

$nextSiNo = bosp_next_si_nomor($koneksi, $school_id, $kop, date('Y-m-d'));
$nextBuktiBelanja = bosp_next_bukti_no($koneksi, $school_id, date('Y-m-d'), 'belanja');
$nextBuktiTerima  = bosp_next_bukti_no($koneksi, $school_id, date('Y-m-d'), 'terima');
$taxPresets = bosp_tax_presets();
$kegPresets = bosp_kode_kegiatan_presets();
$rekPresets = bosp_kode_rekening_presets();

/* Siapkan state form Standing Instruction */
$siState = [
    'id_si'             => $editSi ? (int)$editSi['id_si'] : 0,
    'nomor_surat'       => $editSi ? (string)$editSi['nomor_surat'] : $nextSiNo,
    'tanggal_surat'     => $editSi ? (string)$editSi['tanggal_surat'] : date('Y-m-d'),
    'lampiran'          => $editSi ? (string)$editSi['lampiran'] : '1 (Satu) Berkas Rincian Rekening',
    'perihal'           => $editSi ? (string)$editSi['perihal'] : 'Permohonan Pemindahbukuan / Transfer Dana BOSP',
    'bank_tujuan'       => $editSi ? (string)$editSi['bank_tujuan'] : trim($cfg['nama_bank'] . ' ' . $cfg['cabang_bank']),
    'sumber_dana'       => $editSi ? (string)$editSi['sumber_dana'] : ('Dana BOSP Reguler Tahun Anggaran ' . $tahun),
    'tujuan_penggunaan' => $editSi ? (string)$editSi['tujuan_penggunaan'] : 'Pembayaran Belanja Operasional Barang/Jasa & Honorarium PTK',
    'catatan'           => $editSi ? (string)($editSi['catatan'] ?? '') : '',
    'items'             => [],
];
if ($editSi && !empty($editSi['items_json'])) {
    $decSi = json_decode((string)$editSi['items_json'], true);
    if (is_array($decSi)) $siState['items'] = $decSi;
} elseif ($prefillSiFromTrx) {
    $nettoPrefill = max(0, (int)$prefillSiFromTrx['nominal_bruto'] - (int)$prefillSiFromTrx['ppn'] - (int)$prefillSiFromTrx['pph_nilai']);
    $bankPrefill = '';
    $rekPrefill = '';
    foreach ($rekananList as $rk) {
        if ((int)$rk['id_rekanan'] === (int)($prefillSiFromTrx['id_rekanan'] ?? 0) || strcasecmp((string)$rk['nama_penerima'], (string)$prefillSiFromTrx['penerima_nama']) === 0) {
            $bankPrefill = (string)$rk['nama_bank'];
            $rekPrefill  = (string)$rk['no_rekening'];
            break;
        }
    }
    $siState['tujuan_penggunaan'] = (string)$prefillSiFromTrx['uraian'];
    $siState['items'][] = [
        'nama'     => (string)($prefillSiFromTrx['penerima_nama'] ?: 'Penerima'),
        'bank'     => $bankPrefill ?: $cfg['nama_bank'],
        'rekening' => $rekPrefill,
        'uraian'   => (string)$prefillSiFromTrx['uraian'] . ' (' . (string)$prefillSiFromTrx['no_bukti'] . ')',
        'nominal'  => $nettoPrefill,
    ];
}
if (!$siState['items']) {
    $siState['items'][] = ['nama' => '', 'bank' => $cfg['nama_bank'], 'rekening' => '', 'uraian' => '', 'nominal' => 0];
}

/* State form SPJ */
$spjItemsInit = [];
if ($editTrx && !empty($editTrx['items_json'])) {
    $decTrx = json_decode((string)$editTrx['items_json'], true);
    if (is_array($decTrx)) $spjItemsInit = $decTrx;
}
if (!$spjItemsInit) {
    $spjItemsInit[] = ['nama' => '', 'qty' => 1, 'satuan' => 'paket', 'harga' => 0];
}

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>
<style>
.bp-wrap{max-width:1460px;margin:0 auto}
.bp-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:14px;margin-bottom:16px}
.bp-head h1{margin:0 0 4px;font-size:25px;font-weight:800;color:var(--play-text,#17233c)}
.bp-head p{margin:0;font-size:13.5px;color:var(--play-muted,#475569)}
.bp-filter-yr{display:flex;gap:8px;align-items:center;flex-wrap:wrap}

.bp-kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin-bottom:16px}
.bp-kpi{background:var(--play-glass,#fff);border:1px solid var(--play-border,rgba(148,163,184,.28));border-radius:16px;padding:14px 16px;box-shadow:var(--play-shadow,0 6px 20px rgba(15,35,70,.05))}
.bp-kpi small{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.35px;color:var(--play-muted,#64748b)}
.bp-kpi strong{display:block;font-size:19px;font-weight:800;margin-top:4px;color:var(--play-text,#0f172a)}
.bp-kpi span{display:block;font-size:11.5px;color:var(--play-muted,#64748b);margin-top:2px}

.bp-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}
.bp-tab{display:inline-flex;align-items:center;gap:7px;padding:10px 16px;border-radius:999px;border:1.5px solid var(--play-row-border,rgba(148,163,184,.35));background:var(--play-glass,#fff);color:var(--play-text,#1e293b);font-size:13px;font-weight:700;text-decoration:none;transition:all .15s ease}
.bp-tab:hover{border-color:var(--play-accent,#2563eb);transform:translateY(-1px)}
.bp-tab.active{background:var(--play-cta,linear-gradient(135deg,#2563eb,#0ea5e9));color:#fff!important;border-color:transparent;box-shadow:0 6px 18px rgba(37,99,235,.26)}

.bp-card{background:var(--play-glass,#fff);border:1px solid var(--play-border,rgba(148,163,184,.28));border-radius:18px;padding:20px;box-shadow:var(--play-shadow,0 8px 25px rgba(15,35,70,.06));margin-bottom:16px}
.bp-card h2{margin:0 0 12px;font-size:17px;font-weight:800;color:var(--play-text,#17233c)}
.bp-grid2{display:grid;grid-template-columns:1.1fr 0.9fr;gap:16px;align-items:start}
.bp-grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.bp-row2{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.bp-row3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}
.bp-field{margin-bottom:11px}
.bp-field label{display:block;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.35px;color:var(--play-muted,#475569);margin-bottom:4px}
.bp-fc{width:100%;min-height:38px;padding:7px 11px;border:1px solid var(--play-row-border,#cbd5e1);border-radius:10px;background:var(--play-input-bg,#fff);color:var(--play-text,#1e293b);font-size:13px;box-sizing:border-box;font-family:inherit}
.bp-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;height:38px;padding:0 15px;border:0;border-radius:999px;font-weight:700;font-size:12.5px;cursor:pointer;text-decoration:none;color:#fff;background:var(--play-cta,linear-gradient(135deg,#2563eb,#0ea5e9));white-space:nowrap}
.bp-btn.save{background:linear-gradient(135deg,#10b981,#059669)}
.bp-btn.print{background:linear-gradient(135deg,#6366f1,#8b5cf6)}
.bp-btn.muted{background:rgba(148,163,184,.18);color:var(--play-text,#334155);border:1px solid var(--play-row-border,#cbd5e1)}
.bp-btn.danger{background:rgba(239,68,68,.15);color:#dc2626;border:1px solid rgba(239,68,68,.35);height:30px;padding:0 10px;font-size:11.5px}
.bp-btn.sm{height:30px;padding:0 10px;font-size:11.5px}

.bp-alert{padding:12px 16px;border-radius:13px;margin-bottom:14px;font-weight:600;font-size:13.5px}
.bp-alert.success{background:#dcfce7;color:#166534}
.bp-alert.error{background:#ffe4e6;color:#be123c}

.bp-tbl-wrap{overflow-x:auto;border-radius:12px;border:1px solid var(--play-row-border,#e2e8f0)}
.bp-tbl{width:100%;border-collapse:collapse;font-size:12.8px}
.bp-tbl th,.bp-tbl td{border-bottom:1px solid var(--play-row-border,#e2e8f0);padding:8px 9px;text-align:left;color:var(--play-text,#1e293b);vertical-align:top}
.bp-tbl th{background:var(--play-th-bg,#f8fafc);font-size:11px;text-transform:uppercase;font-weight:800}
.bp-num{text-align:right!important;white-space:nowrap}

.bp-summary-box{padding:12px 14px;border-radius:12px;background:rgba(37,99,235,.08);border:1px solid rgba(37,99,235,.22);margin:10px 0 12px;font-size:13px}
.bp-pill{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700}
.bp-pill.ok{background:rgba(16,185,129,.16);color:#047857}
.bp-pill.warn{background:rgba(245,158,11,.18);color:#b45309}
.bp-pill.info{background:rgba(59,130,246,.16);color:#1d4ed8}

@media (max-width:1180px){.bp-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.bp-grid2,.bp-grid3{grid-template-columns:1fr}}
@media (max-width:640px){.bp-kpis,.bp-row2,.bp-row3{grid-template-columns:1fr}}
</style>

<main class="main-content">
<div class="bp-wrap">
  <div class="bp-head">
    <div>
      <h1>💰 Administrasi &amp; SPJ BOSP Sekolah</h1>
      <p>Asisten Bendahara &amp; OPS SD: Standing Instruction (SI) Bank, Kwitansi A2, BAST, Kalkulator Pajak, BKU, Import Excel ARKAS, Penutupan Kas (K7C) &amp; SPTJM.</p>
    </div>
    <form method="get" class="bp-filter-yr">
      <input type="hidden" name="tab" value="<?= bosp_h($tab); ?>">
      <select class="bp-fc" name="tahun" onchange="this.form.submit()" style="width:115px">
        <?php for ($y = (int)date('Y') + 1; $y >= 2023; $y--): ?>
          <option value="<?= $y; ?>" <?= $tahun === $y ? 'selected' : ''; ?>>TA <?= $y; ?></option>
        <?php endfor; ?>
      </select>
      <select class="bp-fc" name="bulan" onchange="this.form.submit()" style="width:145px">
        <option value="0" <?= $bulan === 0 ? 'selected' : ''; ?>>Semua Bulan</option>
        <?php for ($m = 1; $m <= 12; $m++): ?>
          <option value="<?= $m; ?>" <?= $bulan === $m ? 'selected' : ''; ?>><?= bosp_h(bosp_bulan_nama($m)); ?></option>
        <?php endfor; ?>
      </select>
      <a class="bp-btn muted" href="/absensi_sd/modules/surat/index.php?jenis=sk_tim_bos">⚖️ Buat SK BOSP</a>
    </form>
  </div>

  <?php if ($pesan !== ''): ?>
    <div class="bp-alert <?= $tipe === 'error' ? 'error' : 'success'; ?>"><?= bosp_h($pesan); ?></div>
  <?php endif; ?>

  <?php if (trim((string)$cfg['no_rekening_sekolah']) === '' || trim((string)$cfg['bendahara_nama']) === ''): ?>
    <div class="bp-alert error" style="background:rgba(245,158,11,.16);color:var(--play-text,#92400e);border:1px solid rgba(245,158,11,.35)">
      ⚠️ Lengkapi <strong>Nomor Rekening Bank Sekolah</strong> &amp; <strong>Nama Bendahara BOSP</strong> pada tab
      <a href="?tab=setting&amp;tahun=<?= $tahun; ?>" style="font-weight:800;text-decoration:underline">⚙️ Pengaturan BOSP</a>
      agar Standing Instruction, Kwitansi A2, dan Berita Acara Kas terisi otomatis.
    </div>
  <?php endif; ?>

  <!-- KPI Ringkasan BOSP -->
  <?php
    $pctSerap = $summary['terima_total'] > 0 ? min(100, round(($summary['belanja_total'] / $summary['terima_total']) * 100, 1)) : 0;
  ?>
  <div class="bp-kpis">
    <div class="bp-kpi">
      <small>Pagu BOSP <?= $tahun; ?></small>
      <strong><?= bosp_h(bosp_rupiah($cfg['pagu_tahunan'])); ?></strong>
      <span><?= bosp_h($cfg['nama_bank'] . ' · ' . ($cfg['no_rekening_sekolah'] ?: 'Rek. belum diisi')); ?></span>
    </div>
    <div class="bp-kpi">
      <small>Dana Diterima</small>
      <strong style="color:#059669"><?= bosp_h(bosp_rupiah($summary['terima_total'])); ?></strong>
      <span><?= (int)$summary['jml_terima']; ?> transaksi penerimaan</span>
    </div>
    <div class="bp-kpi">
      <small>Realisasi Belanja / SPJ</small>
      <strong style="color:#2563eb"><?= bosp_h(bosp_rupiah($summary['belanja_total'])); ?></strong>
      <span><?= $pctSerap; ?>% terserap · <?= (int)$summary['jml_belanja']; ?> SPJ</span>
    </div>
    <div class="bp-kpi">
      <small>Saldo Kas / Bank (BKU)</small>
      <strong><?= bosp_h(bosp_rupiah($summary['saldo_buku'])); ?></strong>
      <span><?= $bulan > 0 ? ('s.d. ' . bosp_h(bosp_bulan_nama($bulan)) . ' ' . $tahun) : ('Akumulasi TA ' . $tahun); ?></span>
    </div>
    <div class="bp-kpi">
      <small>Pajak PPN / PPh</small>
      <strong style="color:<?= $summary['pajak_belum_setor'] > 0 ? '#d97706' : '#059669'; ?>"><?= bosp_h(bosp_rupiah($summary['pajak_total'])); ?></strong>
      <span><?= $summary['pajak_belum_setor'] > 0 ? ('Belum setor: ' . bosp_h(bosp_rupiah($summary['pajak_belum_setor']))) : 'Semua pajak tertib / Rp 0'; ?></span>
    </div>
  </div>

  <!-- Tab Navigasi -->
  <nav class="bp-tabs" aria-label="Menu Modul BOSP">
    <a class="bp-tab <?= $tab === 'si' ? 'active' : ''; ?>" href="?tab=si&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>">💸 Standing Instruction (SI)</a>
    <a class="bp-tab <?= $tab === 'spj' ? 'active' : ''; ?>" href="?tab=spj&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>">🧾 SPJ, Kwitansi A2 &amp; BAST</a>
    <a class="bp-tab <?= $tab === 'bku' ? 'active' : ''; ?>" href="?tab=bku&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>">📒 BKU, Pajak &amp; ARKAS</a>
    <a class="bp-tab <?= $tab === 'laporan' ? 'active' : ''; ?>" href="?tab=laporan&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>">🏛️ Tutup Kas, SPTJM &amp; Cover</a>
    <a class="bp-tab <?= $tab === 'setting' ? 'active' : ''; ?>" href="?tab=setting&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>">⚙️ Rekening, Pejabat &amp; Rekanan</a>
  </nav>

  <!-- ================= TAB 1: STANDING INSTRUCTION (SI) ================= -->
  <?php if ($tab === 'si'): ?>
  <div class="bp-grid2">
    <section class="bp-card">
      <h2>💸 Buat / Edit Standing Instruction (Pemindahbukuan Bank)</h2>
      <form method="post" id="formSi">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="simpan_si">
        <input type="hidden" name="active_tab" value="si">
        <input type="hidden" name="id_si" value="<?= (int)$siState['id_si']; ?>">
        <input type="hidden" name="si_items_json" id="siItemsJson" value="">

        <div class="bp-row2">
          <div class="bp-field"><label>Nomor Surat SI</label><input class="bp-fc" name="nomor_surat" value="<?= bosp_h($siState['nomor_surat']); ?>" required></div>
          <div class="bp-field"><label>Tanggal Surat</label><input class="bp-fc" type="date" name="tanggal_surat" value="<?= bosp_h($siState['tanggal_surat']); ?>" required></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Kepada Pimpinan Bank</label><input class="bp-fc" name="bank_tujuan" value="<?= bosp_h($siState['bank_tujuan']); ?>"></div>
          <div class="bp-field"><label>Sumber Dana</label><input class="bp-fc" name="sumber_dana" value="<?= bosp_h($siState['sumber_dana']); ?>"></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Perihal</label><input class="bp-fc" name="perihal" value="<?= bosp_h($siState['perihal']); ?>"></div>
          <div class="bp-field"><label>Lampiran</label><input class="bp-fc" name="lampiran" value="<?= bosp_h($siState['lampiran']); ?>"></div>
        </div>
        <div class="bp-field"><label>Tujuan Penggunaan Dana</label><input class="bp-fc" name="tujuan_penggunaan" value="<?= bosp_h($siState['tujuan_penggunaan']); ?>"></div>

        <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;justify-content:space-between;margin:12px 0 8px">
          <strong style="font-size:13px">📑 Daftar Rekening Penerima Transfer</strong>
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <?php if ($rekananList): ?>
              <select class="bp-fc" id="selSiAddRekanan" style="width:210px;min-height:32px;padding:4px 8px;font-size:12px">
                <option value="">+ Dari Rekanan/PTK...</option>
                <?php foreach ($rekananList as $rk): ?>
                  <option value="<?= bosp_h(json_encode(['nama' => $rk['nama_penerima'], 'bank' => $rk['nama_bank'], 'rekening' => $rk['no_rekening']], JSON_UNESCAPED_UNICODE)); ?>">
                    <?= bosp_h($rk['nama_penerima']); ?> (<?= bosp_h($rk['nama_bank'] ?: 'Bank'); ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
            <?php if ($recentBelanja): ?>
              <select class="bp-fc" id="selSiAddTrx" style="width:210px;min-height:32px;padding:4px 8px;font-size:12px">
                <option value="">+ Tarik dari SPJ BOSP...</option>
                <?php foreach (array_slice($recentBelanja, 0, 30) as $tb):
                    $netB = max(0, (int)$tb['nominal_bruto'] - (int)$tb['ppn'] - (int)$tb['pph_nilai']);
                    $bkB = ''; $rkB = '';
                    foreach ($rekananList as $rk2) {
                        if ((int)$rk2['id_rekanan'] === (int)($tb['id_rekanan'] ?? 0) || strcasecmp((string)$rk2['nama_penerima'], (string)$tb['penerima_nama']) === 0) {
                            $bkB = (string)$rk2['nama_bank']; $rkB = (string)$rk2['no_rekening']; break;
                        }
                    }
                ?>
                  <option value="<?= bosp_h(json_encode(['nama' => $tb['penerima_nama'] ?: 'Penerima', 'bank' => $bkB ?: $cfg['nama_bank'], 'rekening' => $rkB, 'uraian' => $tb['uraian'] . ' (' . $tb['no_bukti'] . ')', 'nominal' => $netB], JSON_UNESCAPED_UNICODE)); ?>">
                    <?= bosp_h($tb['no_bukti'] . ' · ' . $tb['uraian'] . ' (' . bosp_rupiah($netB) . ')'); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
            <button type="button" class="bp-btn muted sm" id="btnSiAddEmpty">+ Baris</button>
          </div>
        </div>

        <div id="siRowsWrap" style="display:grid;gap:8px;margin-bottom:10px"></div>

        <div class="bp-summary-box">
          <div>Total Transfer: <strong id="siTotalDisplay">Rp 0</strong></div>
          <div style="font-size:12px;margin-top:2px">Terbilang: <em id="siTerbilangDisplay">Nol Rupiah</em></div>
        </div>

        <div class="bp-field"><label>Catatan Tambahan Lampiran (Opsional)</label><input class="bp-fc" name="catatan" value="<?= bosp_h($siState['catatan']); ?>" placeholder="Mis: Lampiran lengkap nota & faktur SIPLah"></div>

        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button type="submit" class="bp-btn save">💾 Simpan Standing Instruction</button>
          <?php if ($siState['id_si'] > 0): ?>
            <a class="bp-btn print" target="_blank" href="cetak.php?doc=si&amp;id=<?= (int)$siState['id_si']; ?>">🖨️ Cetak SI + Lampiran (2 Hal)</a>
          <?php endif; ?>
        </div>
      </form>
    </section>

    <section class="bp-card">
      <h2>🗂️ Arsip Standing Instruction (<?= count($siList); ?>)</h2>
      <div class="bp-tbl-wrap">
        <table class="bp-tbl">
          <thead>
            <tr>
              <th>Tanggal &amp; Nomor</th>
              <th>Bank &amp; Tujuan</th>
              <th class="bp-num">Total</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($siList as $sr):
                $cntRec = 0;
                $decS = !empty($sr['items_json']) ? json_decode((string)$sr['items_json'], true) : [];
                if (is_array($decS)) $cntRec = count($decS);
            ?>
              <tr>
                <td>
                  <strong><?= bosp_h($sr['nomor_surat']); ?></strong>
                  <div><small><?= bosp_h(bosp_tgl_indo($sr['tanggal_surat'])); ?> · <?= $cntRec; ?> penerima</small></div>
                </td>
                <td>
                  <div><?= bosp_h($sr['bank_tujuan']); ?></div>
                  <small><?= bosp_h($sr['tujuan_penggunaan']); ?></small>
                </td>
                <td class="bp-num"><strong><?= bosp_h(bosp_rupiah($sr['total_nominal'])); ?></strong></td>
                <td style="white-space:nowrap">
                  <div style="display:flex;gap:4px;flex-wrap:wrap">
                    <a class="bp-btn print sm" target="_blank" href="cetak.php?doc=si&amp;id=<?= (int)$sr['id_si']; ?>">🖨️ Cetak</a>
                    <a class="bp-btn muted sm" href="?tab=si&amp;edit_si=<?= (int)$sr['id_si']; ?>&amp;tahun=<?= $tahun; ?>">✏️ Edit</a>
                    <form method="post" style="display:inline" onsubmit="return confirm('Hapus Standing Instruction ini?')">
                      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                      <input type="hidden" name="aksi" value="hapus_si">
                      <input type="hidden" name="del_id_si" value="<?= (int)$sr['id_si']; ?>">
                      <button type="submit" class="bp-btn danger">🗑️</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$siList): ?>
              <tr><td colspan="4" style="text-align:center;padding:24px;opacity:.75">Belum ada arsip Standing Instruction. Buat SI pertama Anda di sebelah kiri.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <!-- ================= TAB 2: SPJ, KWITANSI A2, BAST & KALKULATOR PAJAK ================= -->
  <?php elseif ($tab === 'spj'): ?>
  <section class="bp-card">
    <h2>🧾 <?= $editTrx ? ('Edit Transaksi SPJ: ' . bosp_h($editTrx['no_bukti'])) : 'Input Belanja / Pembuat Kwitansi A2, BAST & Hitung Pajak BOSP'; ?></h2>
    <form method="post" id="formSpj">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="simpan_transaksi">
      <input type="hidden" name="jenis" value="belanja">
      <input type="hidden" name="active_tab" value="spj">
      <input type="hidden" name="id_trx" value="<?= $editTrx ? (int)$editTrx['id_trx'] : 0; ?>">
      <input type="hidden" name="trx_items_json" id="trxItemsJson" value="">

      <div class="bp-row3">
        <div class="bp-field"><label>Nomor Bukti BKU / SPJ</label><input class="bp-fc" name="no_bukti" value="<?= bosp_h($editTrx ? $editTrx['no_bukti'] : $nextBuktiBelanja); ?>" required></div>
        <div class="bp-field"><label>Tanggal Transaksi</label><input class="bp-fc" type="date" name="tanggal" value="<?= bosp_h($editTrx ? $editTrx['tanggal'] : date('Y-m-d')); ?>" required></div>
        <div class="bp-field">
          <label>Tahap &amp; Cara Bayar</label>
          <div style="display:flex;gap:6px">
            <select class="bp-fc" name="tahap">
              <?php foreach (['Tahap 1', 'Tahap 2', 'SiLPA'] as $tp): ?>
                <option value="<?= $tp; ?>" <?= ($editTrx['tahap'] ?? 'Tahap 1') === $tp ? 'selected' : ''; ?>><?= $tp; ?></option>
              <?php endforeach; ?>
            </select>
            <select class="bp-fc" name="cara_bayar">
              <?php foreach (['Non-Tunai / Bank', 'Tunai', 'SIPLah Transfer'] as $cb): ?>
                <option value="<?= $cb; ?>" <?= ($editTrx['cara_bayar'] ?? 'Non-Tunai / Bank') === $cb ? 'selected' : ''; ?>><?= $cb; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </div>

      <div class="bp-row2">
        <div class="bp-field">
          <label>Kode Kegiatan / Program SNP (ARKAS)</label>
          <input class="bp-fc" list="dlKodeKegiatan" name="kode_kegiatan" value="<?= bosp_h($editTrx['kode_kegiatan'] ?? ''); ?>" placeholder="Pilih atau ketik kode kegiatan...">
          <datalist id="dlKodeKegiatan">
            <?php foreach ($kegPresets as $kp): ?><option value="<?= bosp_h($kp); ?>"><?php endforeach; ?>
          </datalist>
        </div>
        <div class="bp-field">
          <label>Kode Rekening Belanja (ARKAS)</label>
          <input class="bp-fc" list="dlKodeRekening" name="kode_rekening" value="<?= bosp_h($editTrx['kode_rekening'] ?? ''); ?>" placeholder="Pilih atau ketik kode rekening...">
          <datalist id="dlKodeRekening">
            <?php foreach ($rekPresets as $rp): ?><option value="<?= bosp_h($rp); ?>"><?php endforeach; ?>
          </datalist>
        </div>
      </div>

      <div class="bp-row3">
        <div class="bp-field">
          <label>Ambil Penyedia / PTK Tersimpan</label>
          <select class="bp-fc" id="selSpjRekanan" name="id_rekanan">
            <option value="0">-- Ketik Manual atau Pilih Rekanan --</option>
            <?php foreach ($rekananList as $rk): ?>
              <option value="<?= (int)$rk['id_rekanan']; ?>"
                      data-nama="<?= bosp_h($rk['nama_penerima']); ?>"
                      data-alamat="<?= bosp_h($rk['alamat']); ?>"
                      data-npwp="<?= bosp_h($rk['npwp']); ?>"
                      <?= (int)($editTrx['id_rekanan'] ?? 0) === (int)$rk['id_rekanan'] ? 'selected' : ''; ?>>
                <?= bosp_h($rk['nama_penerima']); ?> (<?= strtoupper($rk['kategori']); ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="bp-field"><label>Nama Toko / Penerima pada Kwitansi</label><input class="bp-fc" id="inpSpjPenerima" name="penerima_nama" value="<?= bosp_h($editTrx['penerima_nama'] ?? ''); ?>" placeholder="Mis: Toko Buku Mandiri / Nama Guru"></div>
        <div class="bp-field"><label>NPWP / Alamat Penyedia</label><input class="bp-fc" id="inpSpjNpwp" name="penerima_npwp" value="<?= bosp_h($editTrx['penerima_npwp'] ?? ''); ?>" placeholder="NPWP (opsional)"></div>
      </div>
      <div class="bp-row2">
        <div class="bp-field"><label>Uraian Transaksi (Untuk BKU &amp; Kwitansi) *</label><input class="bp-fc" name="uraian" id="inpSpjUraian" required value="<?= bosp_h($editTrx['uraian'] ?? ''); ?>" placeholder="Mis: Belanja ATK & Kertas HVS Kegiatan Sekolah"></div>
        <div class="bp-field"><label>Alamat Penerima (untuk BAST / Pesanan)</label><input class="bp-fc" id="inpSpjAlamat" name="penerima_alamat" value="<?= bosp_h($editTrx['penerima_alamat'] ?? ''); ?>"></div>
      </div>

      <!-- Rincian Item Barang/Jasa -->
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin:10px 0 8px;flex-wrap:wrap">
        <strong style="font-size:13px">📦 Rincian Barang / Jasa (Otomatis masuk ke Kwitansi A2, BAST &amp; Surat Pesanan)</strong>
        <button type="button" class="bp-btn muted sm" id="btnSpjAddItem">+ Tambah Item Barang/Jasa</button>
      </div>
      <div id="spjItemsWrap" style="display:grid;gap:7px;margin-bottom:10px"></div>

      <!-- Kalkulator Pajak & Nominal -->
      <div class="bp-row3">
        <div class="bp-field">
          <label>Nominal Bruto Total (Rp) *</label>
          <input class="bp-fc" id="inpSpjBruto" name="nominal_bruto" type="number" min="1" required value="<?= $editTrx ? (int)$editTrx['nominal_bruto'] : ''; ?>" placeholder="Otomatis dari rincian atau isi angka...">
        </div>
        <div class="bp-field">
          <label>Kalkulator Preset Pajak BOSP</label>
          <select class="bp-fc" id="selTaxPreset">
            <?php foreach ($taxPresets as $tk => $tv): ?>
              <option value="<?= bosp_h($tk); ?>" data-ppn="<?= $tv['ppn_rate']; ?>" data-pphj="<?= bosp_h($tv['pph_jenis']); ?>" data-pphr="<?= $tv['pph_rate']; ?>">
                <?= bosp_h($tv['label']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="bp-field">
          <label>Status Pajak &amp; NTPN</label>
          <div style="display:flex;gap:6px">
            <select class="bp-fc" name="status_pajak" id="selStatusPajak">
              <option value="none" <?= ($editTrx['status_pajak'] ?? '') === 'none' ? 'selected' : ''; ?>>Tidak Ada</option>
              <option value="belum_setor" <?= ($editTrx['status_pajak'] ?? '') === 'belum_setor' ? 'selected' : ''; ?>>Belum Disetor</option>
              <option value="sudah_setor" <?= ($editTrx['status_pajak'] ?? '') === 'sudah_setor' ? 'selected' : ''; ?>>Sudah Disetor</option>
            </select>
            <input class="bp-fc" name="ntpn" value="<?= bosp_h($editTrx['ntpn'] ?? ''); ?>" placeholder="NTPN (jika sudah setor)">
          </div>
        </div>
      </div>

      <div class="bp-row3">
        <div class="bp-field"><label>Nilai PPN (Rp)</label><input class="bp-fc" id="inpSpjPpn" name="ppn" type="number" min="0" value="<?= (int)($editTrx['ppn'] ?? 0); ?>"></div>
        <div class="bp-field"><label>Jenis PPh (21 / 22 / 23)</label><input class="bp-fc" id="inpSpjPphJenis" name="pph_jenis" value="<?= bosp_h($editTrx['pph_jenis'] ?? ''); ?>" placeholder="PPh Ps. 22 / 23 / 21"></div>
        <div class="bp-field"><label>Nilai PPh (Rp)</label><input class="bp-fc" id="inpSpjPphNilai" name="pph_nilai" type="number" min="0" value="<?= (int)($editTrx['pph_nilai'] ?? 0); ?>"></div>
      </div>

      <div class="bp-summary-box" style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px">
        <div>Bruto: <strong id="lblSpjBruto">Rp 0</strong> · Pajak: <strong id="lblSpjPajak">Rp 0</strong> · <strong>Netto Dibayar: <span id="lblSpjNetto">Rp 0</span></strong></div>
        <div>Terbilang: <em id="lblSpjTerbilang">Nol Rupiah</em></div>
      </div>

      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="submit" class="bp-btn save">💾 Simpan Transaksi SPJ</button>
        <?php if ($editTrx): ?>
          <a class="bp-btn muted" href="?tab=spj&amp;tahun=<?= $tahun; ?>">Batal Edit</a>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <section class="bp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
      <h2 style="margin:0">📚 Daftar Transaksi SPJ &amp; Cetak Dokumen (<?= count($recentBelanja); ?>)</h2>
      <input type="search" id="spjSearch" class="bp-fc" style="width:260px" placeholder="🔍 Cari uraian, toko, atau no bukti...">
    </div>
    <div class="bp-tbl-wrap">
      <table class="bp-tbl" id="spjTable">
        <thead>
          <tr>
            <th>Tanggal &amp; No. Bukti</th>
            <th>Uraian / Rekening &amp; Penerima</th>
            <th class="bp-num">Bruto</th>
            <th class="bp-num">Pajak</th>
            <th>Cetak Dokumen SPJ &amp; Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentBelanja as $bt):
              $pjk = (int)$bt['ppn'] + (int)$bt['pph_nilai'];
              $hay = strtolower($bt['no_bukti'] . ' ' . $bt['uraian'] . ' ' . $bt['penerima_nama'] . ' ' . $bt['kode_rekening']);
          ?>
            <tr data-search="<?= bosp_h($hay); ?>">
              <td style="white-space:nowrap">
                <strong><?= bosp_h($bt['no_bukti']); ?></strong>
                <div><small><?= bosp_h(bosp_tgl_indo($bt['tanggal'])); ?> · <?= bosp_h($bt['tahap']); ?></small></div>
              </td>
              <td>
                <strong><?= bosp_h($bt['uraian']); ?></strong>
                <div><small><?= bosp_h($bt['penerima_nama'] ?: '-'); ?><?= $bt['kode_rekening'] ? ' · ' . bosp_h($bt['kode_rekening']) : ''; ?></small></div>
              </td>
              <td class="bp-num"><strong><?= bosp_h(bosp_rupiah($bt['nominal_bruto'])); ?></strong></td>
              <td class="bp-num">
                <?php if ($pjk > 0): ?>
                  <div><?= bosp_h(bosp_rupiah($pjk)); ?></div>
                  <span class="bp-pill <?= ($bt['status_pajak'] ?? '') === 'sudah_setor' ? 'ok' : 'warn'; ?>">
                    <?= ($bt['status_pajak'] ?? '') === 'sudah_setor' ? 'Disetor' : 'Belum Setor'; ?>
                  </span>
                <?php else: ?>
                  <small>Rp 0</small>
                <?php endif; ?>
              </td>
              <td>
                <div style="display:flex;gap:4px;flex-wrap:wrap">
                  <a class="bp-btn print sm" target="_blank" href="cetak.php?doc=kwitansi&amp;id=<?= (int)$bt['id_trx']; ?>">🖨️ Kwitansi A2</a>
                  <a class="bp-btn muted sm" target="_blank" href="cetak.php?doc=bast&amp;id=<?= (int)$bt['id_trx']; ?>">📄 BAST</a>
                  <a class="bp-btn muted sm" target="_blank" href="cetak.php?doc=pesanan&amp;id=<?= (int)$bt['id_trx']; ?>">📦 Pesanan</a>
                  <a class="bp-btn sm" href="?tab=si&amp;from_trx=<?= (int)$bt['id_trx']; ?>&amp;tahun=<?= $tahun; ?>">💸 Buat SI</a>
                  <a class="bp-btn muted sm" href="?tab=spj&amp;edit_trx=<?= (int)$bt['id_trx']; ?>&amp;tahun=<?= $tahun; ?>">✏️</a>
                  <form method="post" style="display:inline" onsubmit="return confirm('Hapus transaksi SPJ ini?')">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="hapus_transaksi">
                    <input type="hidden" name="active_tab" value="spj">
                    <input type="hidden" name="del_id_trx" value="<?= (int)$bt['id_trx']; ?>">
                    <button type="submit" class="bp-btn danger">🗑️</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$recentBelanja): ?>
            <tr><td colspan="5" style="text-align:center;padding:24px;opacity:.75">Belum ada transaksi belanja SPJ di tahun <?= $tahun; ?>.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- ================= TAB 3: BKU, PAJAK & IMPORT EXCEL ARKAS ================= -->
  <?php elseif ($tab === 'bku'): ?>
  <div class="bp-grid2">
    <section class="bp-card">
      <h2>➕ Catat Penerimaan Dana BOSP (Masuk Rekening)</h2>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="simpan_transaksi">
        <input type="hidden" name="jenis" value="terima">
        <input type="hidden" name="active_tab" value="bku">
        <div class="bp-row3">
          <div class="bp-field"><label>No. Bukti Kas Masuk</label><input class="bp-fc" name="no_bukti" value="<?= bosp_h($nextBuktiTerima); ?>" required></div>
          <div class="bp-field"><label>Tanggal Terima</label><input class="bp-fc" type="date" name="tanggal" value="<?= date('Y-m-d'); ?>" required></div>
          <div class="bp-field">
            <label>Tahap / Sumber</label>
            <select class="bp-fc" name="tahap">
              <option value="Tahap 1">BOSP Tahap 1</option>
              <option value="Tahap 2">BOSP Tahap 2</option>
              <option value="SiLPA">Saldo SiLPA Tahun Lalu</option>
              <option value="BOSP Kinerja">BOSP Kinerja</option>
            </select>
          </div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Nominal Diterima (Rp) *</label><input class="bp-fc" name="nominal_bruto" type="number" min="1" required placeholder="Contoh: 45000000"></div>
          <div class="bp-field"><label>Uraian Penerimaan *</label><input class="bp-fc" name="uraian" required value="Penerimaan Dana BOSP Reguler" placeholder="Mis: Penyaluran Dana BOSP Tahap 1"></div>
        </div>
        <button type="submit" class="bp-btn save">💾 Simpan Penerimaan ke BKU</button>
      </form>
    </section>

    <section class="bp-card">
      <h2>📤 Import Cepat BKU ARKAS (.xlsx / .xls) &amp; Export</h2>
      <p style="font-size:12.5px;color:var(--play-muted,#475569);margin:0 0 10px">
        Upload file Excel BKU hasil ekspor dari <strong>ARKAS 4</strong> (berisi kolom Tanggal, No Bukti, Uraian/Kegiatan, Penerimaan/Pengeluaran) agar langsung terisi ke BKU, Kwitansi A2 &amp; BAST tanpa mengetik ulang!
      </p>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
        <input type="file" id="arkasExcelFile" accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" style="font-size:12.5px;max-width:250px">
        <button type="button" class="bp-btn" id="btnPreviewArkas">📥 Baca File ARKAS</button>
      </div>
      <div id="arkasPreviewBox" style="display:none;padding:10px 12px;border-radius:10px;background:rgba(16,185,129,.12);margin-bottom:10px;font-size:12.5px">
        <div id="arkasPreviewMsg"></div>
        <form method="post" id="formImportArkas" style="margin-top:8px">
          <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
          <input type="hidden" name="aksi" value="import_arkas">
          <input type="hidden" name="arkas_rows_json" id="arkasRowsJson" value="">
          <button type="submit" class="bp-btn save sm">✓ Konfirmasi Impor ke Database BOSP</button>
        </form>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;border-top:1px dashed var(--play-row-border,#cbd5e1);padding-top:10px">
        <button type="button" class="bp-btn muted" id="btnExportBkuXlsx">📊 Export BKU &amp; Pajak (.xlsx)</button>
        <a class="bp-btn print" target="_blank" href="cetak.php?doc=bku&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>">🖨️ Cetak BKU &amp; Buku Pajak</a>
      </div>
    </section>
  </div>

  <section class="bp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
      <h2 style="margin:0">📒 Buku Kas Umum (BKU) Tahun <?= $tahun; ?><?= $bulan > 0 ? (' · Bulan ' . bosp_h(bosp_bulan_nama($bulan))) : ''; ?></h2>
      <a class="bp-btn print sm" target="_blank" href="cetak.php?doc=bku&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>">🖨️ Cetak Resmi BKU + Pajak</a>
    </div>
    <div class="bp-tbl-wrap">
      <table class="bp-tbl" id="bkuTable">
        <thead>
          <tr>
            <th>Tanggal</th>
            <th>No. Bukti</th>
            <th>Uraian / Kegiatan</th>
            <th class="bp-num">Penerimaan</th>
            <th class="bp-num">Pengeluaran</th>
            <th class="bp-num">Saldo</th>
            <th>Pajak / Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php
            $runSaldo = $bulan > 1 ? (int)(bosp_bku_summary($koneksi, $school_id, $tahun, $bulan - 1)['saldo_buku'] ?? 0) : 0;
            if ($bulan > 1):
          ?>
            <tr>
              <td><?= sprintf('01/%02d/%04d', $bulan, $tahun); ?></td>
              <td>-</td>
              <td><em>Saldo Awal Bulan <?= bosp_h(bosp_bulan_nama($bulan)); ?></em></td>
              <td class="bp-num"><?= bosp_h(bosp_rupiah($runSaldo)); ?></td>
              <td class="bp-num">-</td>
              <td class="bp-num"><strong><?= bosp_h(bosp_rupiah($runSaldo)); ?></strong></td>
              <td>-</td>
            </tr>
          <?php endif; ?>
          <?php foreach ($trxList as $tx):
              $isIn = ($tx['jenis'] ?? '') === 'terima';
              $nom = (int)$tx['nominal_bruto'];
              $runSaldo = $isIn ? ($runSaldo + $nom) : ($runSaldo - $nom);
              $pjk = (int)$tx['ppn'] + (int)$tx['pph_nilai'];
          ?>
            <tr>
              <td style="white-space:nowrap"><?= bosp_h(bosp_tgl_indo($tx['tanggal'])); ?></td>
              <td><strong><?= bosp_h($tx['no_bukti']); ?></strong></td>
              <td>
                <span class="bp-pill <?= $isIn ? 'ok' : 'info'; ?>"><?= $isIn ? 'MASUK' : 'BELANJA'; ?></span>
                <?= bosp_h($tx['uraian']); ?>
                <?php if (!empty($tx['kode_rekening'])): ?><div><small><?= bosp_h($tx['kode_rekening']); ?></small></div><?php endif; ?>
              </td>
              <td class="bp-num" style="color:#059669"><?= $isIn ? bosp_h(bosp_rupiah($nom)) : '-'; ?></td>
              <td class="bp-num" style="color:#dc2626"><?= !$isIn ? bosp_h(bosp_rupiah($nom)) : '-'; ?></td>
              <td class="bp-num"><strong><?= bosp_h(bosp_rupiah($runSaldo)); ?></strong></td>
              <td style="white-space:nowrap">
                <?php if (!$isIn): ?>
                  <a class="bp-btn muted sm" target="_blank" href="cetak.php?doc=kwitansi&amp;id=<?= (int)$tx['id_trx']; ?>">A2</a>
                  <?php if ($pjk > 0): ?><small>Pajak: <?= bosp_h(bosp_rupiah($pjk)); ?></small><?php endif; ?>
                <?php endif; ?>
                <form method="post" style="display:inline" onsubmit="return confirm('Hapus baris BKU ini?')">
                  <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                  <input type="hidden" name="aksi" value="hapus_transaksi">
                  <input type="hidden" name="active_tab" value="bku">
                  <input type="hidden" name="del_id_trx" value="<?= (int)$tx['id_trx']; ?>">
                  <button type="submit" class="bp-btn danger">🗑️</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$trxList): ?>
            <tr><td colspan="7" style="text-align:center;padding:24px;opacity:.75">Belum ada catatan BKU pada periode ini.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- ================= TAB 4: TUTUP KAS (K7C), SPTJM & COVER SPJ ================= -->
  <?php elseif ($tab === 'laporan'):
      $blnKasDef = $bulan > 0 ? $bulan : (int)date('n');
      $sumKasPrev = bosp_bku_summary($koneksi, $school_id, $tahun, $blnKasDef);
  ?>
  <div class="bp-grid3">
    <section class="bp-card">
      <h2>🏛️ Berita Acara Pemeriksaan &amp; Penutupan Kas (K7C)</h2>
      <p style="font-size:12.5px;color:var(--play-muted,#475569)">Otomatis menarik saldo BKU s.d. bulan yang dipilih. Cocokkan dengan Rekening Koran Bank &amp; uang tunai brankas.</p>
      <form method="get" action="cetak.php" target="_blank">
        <input type="hidden" name="doc" value="kas">
        <input type="hidden" name="tahun" value="<?= $tahun; ?>">
        <div class="bp-field">
          <label>Bulan Pemeriksaan Kas</label>
          <select class="bp-fc" name="bulan">
            <?php for ($m = 1; $m <= 12; $m++): ?>
              <option value="<?= $m; ?>" <?= $blnKasDef === $m ? 'selected' : ''; ?>><?= bosp_h(bosp_bulan_nama($m)); ?> <?= $tahun; ?></option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="bp-summary-box">Saldo BKU: <strong id="kasBukuVal" data-val="<?= (int)$sumKasPrev['saldo_buku']; ?>"><?= bosp_h(bosp_rupiah($sumKasPrev['saldo_buku'])); ?></strong></div>
        <div class="bp-row2">
          <div class="bp-field"><label>Saldo Bank (Rp)</label><input class="bp-fc kas-inp" type="number" min="0" name="bank" id="inpKasBank" value="<?= max(0, (int)$sumKasPrev['saldo_buku']); ?>"></div>
          <div class="bp-field"><label>Uang Tunai Brankas (Rp)</label><input class="bp-fc kas-inp" type="number" min="0" name="tunai" id="inpKasTunai" value="0"></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Pajak Belum Setor (Rp)</label><input class="bp-fc" type="number" min="0" name="pajak" value="<?= (int)$sumKasPrev['pajak_belum_setor']; ?>"></div>
          <div class="bp-field"><label>Tanggal Tutup Kas</label><input class="bp-fc" type="date" name="tgl_tutup" value="<?= date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $tahun, $blnKasDef))); ?>"></div>
        </div>
        <div style="font-size:12.5px;margin-bottom:10px">Selisih Pemeriksaan: <strong id="lblKasSelisih">Rp 0 (Nihil)</strong></div>
        <button type="submit" class="bp-btn print" style="width:100%">🖨️ Cetak Berita Acara Pemeriksaan Kas</button>
      </form>
    </section>

    <section class="bp-card">
      <h2>🛡️ SPTJM Realisasi Dana BOSP</h2>
      <p style="font-size:12.5px;color:var(--play-muted,#475569)">Surat Pernyataan Tanggung Jawab Mutlak Kepala Sekolah atas penerimaan &amp; realisasi anggaran BOSP.</p>
      <form method="get" action="cetak.php" target="_blank">
        <input type="hidden" name="doc" value="sptjm">
        <input type="hidden" name="tahun" value="<?= $tahun; ?>">
        <div class="bp-field">
          <label>Periode / Tahap SPTJM</label>
          <select class="bp-fc" name="tahap">
            <option value="Semua">Seluruh Tahun Anggaran <?= $tahun; ?></option>
            <option value="Tahap 1">BOSP Tahap 1</option>
            <option value="Tahap 2">BOSP Tahap 2</option>
          </select>
        </div>
        <div class="bp-field">
          <label>Kertas Cetak</label>
          <select class="bp-fc" name="kertas"><option value="A4">A4</option><option value="F4">F4 / Folio</option></select>
        </div>
        <div class="bp-summary-box">
          Diterima: <strong><?= bosp_h(bosp_rupiah($summary['terima_total'])); ?></strong><br>
          Belanja: <strong><?= bosp_h(bosp_rupiah($summary['belanja_total'])); ?></strong>
        </div>
        <button type="submit" class="bp-btn print" style="width:100%">🖨️ Cetak SPTJM Resmi (Materai 10.000)</button>
      </form>
      <div style="margin-top:10px">
        <a class="bp-btn muted" style="width:100%" href="/absensi_sd/modules/surat/index.php?jenis=pengantar_spj">✉️ Surat Pengantar SPJ ke Dinas</a>
      </div>
    </section>

    <section class="bp-card">
      <h2>🗂️ Cover Ordner / Jilid Berkas SPJ</h2>
      <p style="font-size:12.5px;color:var(--play-muted,#475569)">Cetak sampul ordner SPJ lengkap dengan rekap anggaran &amp; checklist kelengkapan berkas BOSP.</p>
      <form method="get" action="cetak.php" target="_blank">
        <input type="hidden" name="doc" value="cover">
        <input type="hidden" name="tahun" value="<?= $tahun; ?>">
        <div class="bp-field">
          <label>Periode Cover SPJ</label>
          <select class="bp-fc" name="bulan">
            <option value="0">1 Tahun Penuh (TA <?= $tahun; ?>)</option>
            <?php for ($m = 1; $m <= 12; $m++): ?>
              <option value="<?= $m; ?>" <?= $blnKasDef === $m ? 'selected' : ''; ?>>Bulan <?= bosp_h(bosp_bulan_nama($m)); ?> <?= $tahun; ?></option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="bp-field">
          <label>Kertas Cetak</label>
          <select class="bp-fc" name="kertas"><option value="F4">F4 / Folio (Map Ordner)</option><option value="A4">A4</option></select>
        </div>
        <button type="submit" class="bp-btn print" style="width:100%">🖨️ Cetak Cover Berkas SPJ</button>
      </form>
      <div style="margin-top:10px">
        <a class="bp-btn muted" style="width:100%" target="_blank" href="cetak.php?doc=bku&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>">📒 Cetak BKU &amp; Buku Pembantu Pajak</a>
      </div>
    </section>
  </div>

  <!-- ================= TAB 5: PENGATURAN REKENING, PEJABAT & REKANAN ================= -->
  <?php elseif ($tab === 'setting'): ?>
  <div class="bp-grid2">
    <section class="bp-card">
      <h2>⚙️ Pengaturan Rekening Bank Sekolah &amp; Pejabat BOSP</h2>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="simpan_setting">
        <input type="hidden" name="active_tab" value="setting">

        <div class="bp-row3">
          <div class="bp-field"><label>Tahun Anggaran</label><input class="bp-fc" type="number" name="tahun_anggaran" value="<?= (int)$cfg['tahun_anggaran']; ?>"></div>
          <div class="bp-field"><label>Pagu BOSP Tahunan (Rp)</label><input class="bp-fc" type="number" min="0" name="pagu_tahunan" value="<?= (int)$cfg['pagu_tahunan']; ?>"></div>
          <div class="bp-field"><label>NPWP Sekolah</label><input class="bp-fc" name="npwp_sekolah" value="<?= bosp_h($cfg['npwp_sekolah']); ?>" placeholder="00.000.000.0-000.000"></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Nama Bank Penyalur BOSP</label><input class="bp-fc" name="nama_bank" value="<?= bosp_h($cfg['nama_bank']); ?>" placeholder="Mis: Bank BJB / Bank BRI"></div>
          <div class="bp-field"><label>Cabang / KCP Bank</label><input class="bp-fc" name="cabang_bank" value="<?= bosp_h($cfg['cabang_bank']); ?>" placeholder="Mis: KCP Cigombong"></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>No. Rekening Bank Sekolah *</label><input class="bp-fc" name="no_rekening_sekolah" value="<?= bosp_h($cfg['no_rekening_sekolah']); ?>" placeholder="Nomor rekening dana BOSP"></div>
          <div class="bp-field"><label>Nama Pemilik Rekening Sekolah *</label><input class="bp-fc" name="nama_rekening_sekolah" value="<?= bosp_h($cfg['nama_rekening_sekolah']); ?>"></div>
        </div>

        <hr style="border:0;border-top:1px dashed var(--play-row-border,#cbd5e1);margin:14px 0">
        <div class="bp-row2">
          <div class="bp-field"><label>Nama Kepala Sekolah</label><input class="bp-fc" name="kepsek_nama" value="<?= bosp_h($cfg['kepsek_nama']); ?>"></div>
          <div class="bp-field"><label>NIP Kepala Sekolah</label><input class="bp-fc" name="kepsek_nip" value="<?= bosp_h($cfg['kepsek_nip']); ?>"></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>NIK KTP Kepsek (untuk Standing Instruction)</label><input class="bp-fc" name="kepsek_nik" value="<?= bosp_h($cfg['kepsek_nik']); ?>" placeholder="16 digit NIK"></div>
          <div class="bp-field"><label>No. HP Kepsek</label><input class="bp-fc" name="kepsek_hp" value="<?= bosp_h($cfg['kepsek_hp']); ?>"></div>
        </div>

        <div class="bp-field">
          <label>Ambil Cepat Bendahara BOSP dari Daftar Guru/PTK</label>
          <select class="bp-fc" id="selPickBendahara">
            <option value="">-- Pilih Guru/PTK untuk mengisi Nama &amp; NIP Bendahara --</option>
            <?php foreach ($guruList as $g): ?>
              <option value="<?= bosp_h(json_encode(['nama' => $g['nama'], 'nip' => $g['nip']], JSON_UNESCAPED_UNICODE)); ?>"><?= bosp_h($g['nama'] . ($g['nip'] ? ' — ' . $g['nip'] : '')); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Nama Bendahara BOSP *</label><input class="bp-fc" id="inpBendNama" name="bendahara_nama" value="<?= bosp_h($cfg['bendahara_nama']); ?>"></div>
          <div class="bp-field"><label>NIP Bendahara BOSP</label><input class="bp-fc" id="inpBendNip" name="bendahara_nip" value="<?= bosp_h($cfg['bendahara_nip']); ?>"></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>NIK KTP Bendahara (untuk Standing Instruction)</label><input class="bp-fc" name="bendahara_nik" value="<?= bosp_h($cfg['bendahara_nik']); ?>" placeholder="16 digit NIK"></div>
          <div class="bp-field"><label>No. HP Bendahara</label><input class="bp-fc" name="bendahara_hp" value="<?= bosp_h($cfg['bendahara_hp']); ?>"></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Nama Operator ARKAS / Sekolah</label><input class="bp-fc" name="operator_nama" value="<?= bosp_h($cfg['operator_nama']); ?>"></div>
          <div class="bp-field"><label>NIP / NUPTK Operator</label><input class="bp-fc" name="operator_nip" value="<?= bosp_h($cfg['operator_nip']); ?>"></div>
        </div>

        <button type="submit" class="bp-btn save">💾 Simpan Pengaturan BOSP</button>
      </form>
    </section>

    <section class="bp-card">
      <h2>🏪 Buku Alamat Rekanan / Toko SIPLah &amp; PTK Penerima</h2>
      <form method="post" style="margin-bottom:14px">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="tambah_rekanan">
        <input type="hidden" name="active_tab" value="setting">
        <div class="bp-row2">
          <div class="bp-field">
            <label>Kategori Penerima</label>
            <select class="bp-fc" name="kategori">
              <option value="toko">Toko / Penyedia SIPLah</option>
              <option value="ptk">Guru / PTK / Honorer</option>
              <option value="jasa">Jasa / Tukang / Narasumber</option>
              <option value="lainnya">Lainnya</option>
            </select>
          </div>
          <div class="bp-field"><label>Nama Penerima / Toko *</label><input class="bp-fc" name="nama_penerima" required placeholder="Mis: CV Mitra Edukasi / Nama Guru"></div>
        </div>
        <div class="bp-row3">
          <div class="bp-field"><label>Bank Tujuan</label><input class="bp-fc" name="nama_bank" value="<?= bosp_h($cfg['nama_bank']); ?>" placeholder="Bank BJB / BRI"></div>
          <div class="bp-field"><label>No. Rekening / VA</label><input class="bp-fc" name="no_rekening" placeholder="Nomor rekening transfer"></div>
          <div class="bp-field"><label>NPWP (Opsional)</label><input class="bp-fc" name="npwp"></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Alamat</label><input class="bp-fc" name="alamat"></div>
          <div class="bp-field"><label>No. HP / Telp</label><input class="bp-fc" name="no_hp"></div>
        </div>
        <button type="submit" class="bp-btn">+ Simpan Rekanan / Penerima</button>
      </form>

      <div class="bp-tbl-wrap">
        <table class="bp-tbl">
          <thead><tr><th>Nama &amp; Kategori</th><th>Bank &amp; Rekening</th><th>Aksi</th></tr></thead>
          <tbody>
            <?php foreach ($rekananList as $rk): ?>
              <tr>
                <td>
                  <strong><?= bosp_h($rk['nama_penerima']); ?></strong>
                  <span class="bp-pill info"><?= strtoupper($rk['kategori']); ?></span>
                  <?php if (!empty($rk['npwp'])): ?><div><small>NPWP: <?= bosp_h($rk['npwp']); ?></small></div><?php endif; ?>
                </td>
                <td>
                  <div><?= bosp_h($rk['nama_bank'] ?: '-'); ?></div>
                  <small style="font-family:monospace"><?= bosp_h($rk['no_rekening'] ?: '-'); ?></small>
                </td>
                <td>
                  <form method="post" onsubmit="return confirm('Hapus rekanan ini?')">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="hapus_rekanan">
                    <input type="hidden" name="del_id_rekanan" value="<?= (int)$rk['id_rekanan']; ?>">
                    <button type="submit" class="bp-btn danger">🗑️</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$rekananList): ?>
              <tr><td colspan="3" style="text-align:center;padding:18px;opacity:.75">Belum ada rekanan tersimpan.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
  <?php endif; ?>
</div>
</main>

<script src="/absensi_sd/assets/js/xlsx.full.min.js"></script>
<script>
(function () {
    function fmtRp(n) {
        var v = Math.round(Number(n) || 0);
        return (v < 0 ? '-Rp ' : 'Rp ') + Math.abs(v).toLocaleString('id-ID');
    }

    function wordsId(n) {
        var sat = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];
        n = Math.floor(Math.abs(n));
        if (n < 12) return sat[n] || '';
        if (n < 20) return wordsId(n - 10) + ' belas';
        if (n < 100) return (wordsId(Math.floor(n / 10)) + ' puluh ' + wordsId(n % 10)).trim();
        if (n < 200) return ('seratus ' + wordsId(n - 100)).trim();
        if (n < 1000) return (wordsId(Math.floor(n / 100)) + ' ratus ' + wordsId(n % 100)).trim();
        if (n < 2000) return ('seribu ' + wordsId(n - 1000)).trim();
        if (n < 1000000) return (wordsId(Math.floor(n / 1000)) + ' ribu ' + wordsId(n % 1000)).trim();
        if (n < 1000000000) return (wordsId(Math.floor(n / 1000000)) + ' juta ' + wordsId(n % 1000000)).trim();
        return (wordsId(Math.floor(n / 1000000000)) + ' miliar ' + wordsId(n % 1000000000)).trim();
    }

    function terbilang(n) {
        var v = Math.round(Number(n) || 0);
        if (v === 0) return 'Nol Rupiah';
        var raw = wordsId(v).replace(/\s+/g, ' ').trim();
        return raw.replace(/\b\w/g, function (c) { return c.toUpperCase(); }) + ' Rupiah';
    }

    function escAttr(s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    /* === TAB 1: STANDING INSTRUCTION ROWS === */
    var siWrap = document.getElementById('siRowsWrap');
    var siForm = document.getElementById('formSi');
    if (siWrap && siForm) {
        var initSi = <?= json_encode($siState['items'], JSON_UNESCAPED_UNICODE); ?>;
        function recalcSi() {
            var tot = 0;
            siWrap.querySelectorAll('.si-nom').forEach(function (inp) {
                tot += Math.max(0, parseInt(inp.value, 10) || 0);
            });
            var td = document.getElementById('siTotalDisplay');
            var tb = document.getElementById('siTerbilangDisplay');
            if (td) td.textContent = fmtRp(tot);
            if (tb) tb.textContent = terbilang(tot);
        }

        function addSiRow(item) {
            var it = item || { nama: '', bank: '', rekening: '', uraian: '', nominal: 0 };
            var div = document.createElement('div');
            div.className = 'si-row-item';
            div.style.cssText = 'padding:10px;border:1px solid var(--play-row-border,#cbd5e1);border-radius:12px;background:rgba(148,163,184,0.06)';
            div.innerHTML =
                '<div style="display:grid;grid-template-columns:1.2fr 0.9fr 1fr;gap:6px;margin-bottom:6px">'
                + '<input class="bp-fc si-nama" placeholder="Nama Penerima / Toko / PTK" value="' + escAttr(it.nama) + '">'
                + '<input class="bp-fc si-bank" placeholder="Bank Tujuan" value="' + escAttr(it.bank) + '">'
                + '<input class="bp-fc si-rek" placeholder="No. Rekening / VA" value="' + escAttr(it.rekening) + '">'
                + '</div>'
                + '<div style="display:grid;grid-template-columns:1.6fr 0.9fr auto;gap:6px;align-items:center">'
                + '<input class="bp-fc si-uraian" placeholder="Uraian Pembayaran" value="' + escAttr(it.uraian) + '">'
                + '<input class="bp-fc si-nom" type="number" min="0" placeholder="Nominal (Rp)" value="' + escAttr(it.nominal || 0) + '">'
                + '<button type="button" class="bp-btn danger si-del" title="Hapus baris">✕</button>'
                + '</div>';
            div.querySelector('.si-nom').addEventListener('input', recalcSi);
            div.querySelector('.si-del').addEventListener('click', function () {
                if (siWrap.querySelectorAll('.si-row-item').length <= 1) {
                    div.querySelectorAll('input').forEach(function (i) { i.value = i.type === 'number' ? '0' : ''; });
                } else {
                    div.remove();
                }
                recalcSi();
            });
            siWrap.appendChild(div);
            recalcSi();
        }

        (Array.isArray(initSi) && initSi.length ? initSi : [{}]).forEach(addSiRow);

        document.getElementById('btnSiAddEmpty')?.addEventListener('click', function () {
            addSiRow({ nama: '', bank: <?= json_encode((string)$cfg['nama_bank']); ?>, rekening: '', uraian: '', nominal: 0 });
        });
        document.getElementById('selSiAddRekanan')?.addEventListener('change', function () {
            if (!this.value) return;
            try { addSiRow(JSON.parse(this.value)); } catch (_e) {}
            this.value = '';
        });
        document.getElementById('selSiAddTrx')?.addEventListener('change', function () {
            if (!this.value) return;
            try { addSiRow(JSON.parse(this.value)); } catch (_e) {}
            this.value = '';
        });
        siForm.addEventListener('submit', function () {
            var arr = [];
            siWrap.querySelectorAll('.si-row-item').forEach(function (row) {
                arr.push({
                    nama: row.querySelector('.si-nama').value.trim(),
                    bank: row.querySelector('.si-bank').value.trim(),
                    rekening: row.querySelector('.si-rek').value.trim(),
                    uraian: row.querySelector('.si-uraian').value.trim(),
                    nominal: parseInt(row.querySelector('.si-nom').value, 10) || 0
                });
            });
            document.getElementById('siItemsJson').value = JSON.stringify(arr);
        });
    }

    /* === TAB 2: SPJ ITEMS & TAX CALCULATOR === */
    var spjWrap = document.getElementById('spjItemsWrap');
    var spjForm = document.getElementById('formSpj');
    if (spjWrap && spjForm) {
        var initSpj = <?= json_encode($spjItemsInit, JSON_UNESCAPED_UNICODE); ?>;
        var inpBruto = document.getElementById('inpSpjBruto');
        var inpPpn = document.getElementById('inpSpjPpn');
        var inpPphJ = document.getElementById('inpSpjPphJenis');
        var inpPphN = document.getElementById('inpSpjPphNilai');
        var selTax = document.getElementById('selTaxPreset');
        var selStPjk = document.getElementById('selStatusPajak');

        function updateSpjSummary() {
            var b = parseInt(inpBruto.value, 10) || 0;
            var p1 = parseInt(inpPpn.value, 10) || 0;
            var p2 = parseInt(inpPphN.value, 10) || 0;
            var net = Math.max(0, b - p1 - p2);
            document.getElementById('lblSpjBruto').textContent = fmtRp(b);
            document.getElementById('lblSpjPajak').textContent = fmtRp(p1 + p2);
            document.getElementById('lblSpjNetto').textContent = fmtRp(net);
            document.getElementById('lblSpjTerbilang').textContent = terbilang(b);
        }

        function applyTaxPreset() {
            if (!selTax) return;
            var opt = selTax.options[selTax.selectedIndex];
            if (!opt) return;
            var ppnR = parseFloat(opt.getAttribute('data-ppn') || '0');
            var pphR = parseFloat(opt.getAttribute('data-pphr') || '0');
            var pphJ = opt.getAttribute('data-pphj') || '';
            var bruto = parseInt(inpBruto.value, 10) || 0;
            var dpp = ppnR > 0 ? (bruto / (1 + ppnR)) : bruto;
            var calcPpn = Math.round(ppnR > 0 ? (bruto - dpp) : 0);
            var calcPph = Math.round(dpp * pphR);
            inpPpn.value = calcPpn;
            inpPphJ.value = pphJ;
            inpPphN.value = calcPph;
            if (selStPjk) selStPjk.value = (calcPpn + calcPph > 0) ? 'belum_setor' : 'none';
            updateSpjSummary();
        }

        function syncSpjItemsToBruto() {
            var tot = 0;
            spjWrap.querySelectorAll('.spj-item-row').forEach(function (r) {
                var q = parseFloat(r.querySelector('.spj-qty').value) || 0;
                var h = parseInt(r.querySelector('.spj-hrg').value, 10) || 0;
                var s = Math.round(q * h);
                r.querySelector('.spj-sub').textContent = fmtRp(s);
                tot += s;
            });
            if (tot > 0) {
                inpBruto.value = tot;
                if (selTax && selTax.value !== 'bebas') applyTaxPreset();
            }
            updateSpjSummary();
        }

        function addSpjItemRow(it) {
            var d = it || { nama: '', qty: 1, satuan: 'pcs', harga: 0 };
            var row = document.createElement('div');
            row.className = 'spj-item-row';
            row.style.cssText = 'display:grid;grid-template-columns:1.8fr 0.55fr 0.65fr 0.9fr 0.9fr auto;gap:6px;align-items:center';
            row.innerHTML =
                '<input class="bp-fc spj-nm" placeholder="Nama Barang / Uraian Jasa" value="' + escAttr(d.nama) + '">'
                + '<input class="bp-fc spj-qty" type="number" step="0.01" min="0.01" value="' + escAttr(d.qty || 1) + '" placeholder="Vol">'
                + '<input class="bp-fc spj-sat" value="' + escAttr(d.satuan || 'pcs') + '" placeholder="Satuan">'
                + '<input class="bp-fc spj-hrg" type="number" min="0" value="' + escAttr(d.harga || 0) + '" placeholder="Harga">'
                + '<span class="spj-sub" style="font-size:12px;font-weight:700;text-align:right;white-space:nowrap">Rp 0</span>'
                + '<button type="button" class="bp-btn danger spj-del">✕</button>';
            row.querySelector('.spj-qty').addEventListener('input', syncSpjItemsToBruto);
            row.querySelector('.spj-hrg').addEventListener('input', syncSpjItemsToBruto);
            row.querySelector('.spj-del').addEventListener('click', function () {
                if (spjWrap.querySelectorAll('.spj-item-row').length <= 1) {
                    row.querySelector('.spj-nm').value = '';
                    row.querySelector('.spj-qty').value = '1';
                    row.querySelector('.spj-hrg').value = '0';
                } else {
                    row.remove();
                }
                syncSpjItemsToBruto();
            });
            spjWrap.appendChild(row);
        }

        initSpj.forEach(addSpjItemRow);
        syncSpjItemsToBruto();

        document.getElementById('btnSpjAddItem')?.addEventListener('click', function () { addSpjItemRow(); });
        selTax?.addEventListener('change', applyTaxPreset);
        [inpBruto, inpPpn, inpPphN].forEach(function (el) { el?.addEventListener('input', updateSpjSummary); });

        document.getElementById('selSpjRekanan')?.addEventListener('change', function () {
            var opt = this.options[this.selectedIndex];
            if (!opt || this.value === '0') return;
            document.getElementById('inpSpjPenerima').value = opt.getAttribute('data-nama') || '';
            document.getElementById('inpSpjAlamat').value = opt.getAttribute('data-alamat') || '';
            document.getElementById('inpSpjNpwp').value = opt.getAttribute('data-npwp') || '';
        });

        spjForm.addEventListener('submit', function () {
            var arr = [];
            spjWrap.querySelectorAll('.spj-item-row').forEach(function (r) {
                var nm = r.querySelector('.spj-nm').value.trim();
                var hr = parseInt(r.querySelector('.spj-hrg').value, 10) || 0;
                if (!nm && hr <= 0) return;
                arr.push({
                    nama: nm || document.getElementById('inpSpjUraian').value.trim(),
                    qty: parseFloat(r.querySelector('.spj-qty').value) || 1,
                    satuan: r.querySelector('.spj-sat').value.trim() || 'pcs',
                    harga: hr
                });
            });
            document.getElementById('trxItemsJson').value = JSON.stringify(arr);
        });

        document.getElementById('spjSearch')?.addEventListener('input', function () {
            var q = this.value.trim().toLowerCase();
            document.querySelectorAll('#spjTable tbody tr[data-search]').forEach(function (tr) {
                tr.style.display = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    /* === TAB 3: IMPORT ARKAS EXCEL & EXPORT BKU === */
    document.getElementById('btnPreviewArkas')?.addEventListener('click', function () {
        var fInp = document.getElementById('arkasExcelFile');
        if (!fInp || !fInp.files || !fInp.files[0]) { alert('Pilih file Excel (.xlsx/.xls) terlebih dahulu.'); return; }
        if (typeof XLSX === 'undefined') { alert('Library Excel belum termuat.'); return; }
        var reader = new FileReader();
        reader.onload = function (ev) {
            try {
                var wb = XLSX.read(new Uint8Array(ev.target.result), { type: 'array' });
                var ws = wb.Sheets[wb.SheetNames[0]];
                var rawRows = XLSX.utils.sheet_to_json(ws, { defval: '' });
                var parsed = [];
                rawRows.forEach(function (row) {
                    var norm = {};
                    Object.keys(row).forEach(function (k) { norm[String(k).trim().toLowerCase()] = row[k]; });
                    var tgl = norm['tanggal'] || norm['tgl'] || norm['date'] || '';
                    if (typeof tgl === 'number' && XLSX.SSF) {
                        var d = XLSX.SSF.parse_date_code(tgl);
                        if (d) tgl = d.y + '-' + String(d.m).padStart(2, '0') + '-' + String(d.d).padStart(2, '0');
                    }
                    tgl = String(tgl).trim().slice(0, 10);
                    if (!/^\d{4}-\d{2}-\d{2}$/.test(tgl)) {
                        var m = String(norm['tanggal'] || norm['tgl'] || '').match(/(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})/);
                        tgl = m ? (m[3] + '-' + m[2].padStart(2, '0') + '-' + m[1].padStart(2, '0')) : '<?= date('Y-m-d'); ?>';
                    }
                    var ur = String(norm['uraian'] || norm['keterangan'] || norm['nama barang'] || '').trim();
                    if (!ur) return;
                    var nb = String(norm['no bukti'] || norm['no. bukti'] || norm['no_bukti'] || norm['nomor bukti'] || '').trim();
                    var keg = String(norm['kode kegiatan'] || norm['kegiatan'] || '').trim();
                    var rek = String(norm['kode rekening'] || norm['rekening'] || '').trim();
                    var masuk = parseInt(String(norm['penerimaan'] || norm['debit'] || norm['masuk'] || '0').replace(/[^0-9]/g, ''), 10) || 0;
                    var keluar = parseInt(String(norm['pengeluaran'] || norm['kredit'] || norm['keluar'] || norm['nominal'] || '0').replace(/[^0-9]/g, ''), 10) || 0;
                    if (masuk > 0) {
                        parsed.push({ jenis: 'terima', tanggal: tgl, no_bukti: nb, kode_kegiatan: keg, kode_rekening: rek, uraian: ur, nominal: masuk });
                    }
                    if (keluar > 0) {
                        parsed.push({ jenis: 'belanja', tanggal: tgl, no_bukti: nb, kode_kegiatan: keg, kode_rekening: rek, uraian: ur, nominal: keluar });
                    }
                });
                var box = document.getElementById('arkasPreviewBox');
                var msg = document.getElementById('arkasPreviewMsg');
                if (!parsed.length) {
                    alert('Tidak ada kolom Tanggal / Uraian / Penerimaan / Pengeluaran yang terbaca.');
                    return;
                }
                document.getElementById('arkasRowsJson').value = JSON.stringify(parsed);
                msg.innerHTML = 'Ditemukan <strong>' + parsed.length + ' baris transaksi valid</strong> siap diimpor ke Buku Kas Umum (BKU).';
                box.style.display = 'block';
            } catch (e) {
                alert('File Excel gagal dibaca: ' + e.message);
            }
        };
        reader.readAsArrayBuffer(fInp.files[0]);
    });

    document.getElementById('btnExportBkuXlsx')?.addEventListener('click', function () {
        if (typeof XLSX === 'undefined') { alert('Library Excel belum termuat.'); return; }
        var rows = <?= json_encode($trxList, JSON_UNESCAPED_UNICODE); ?>;
        var aoa = [['No', 'Tanggal', 'No. Bukti', 'Jenis', 'Tahap', 'Kode Kegiatan', 'Kode Rekening', 'Uraian', 'Penerima', 'Penerimaan (Rp)', 'Pengeluaran (Rp)', 'PPN (Rp)', 'PPh (Rp)', 'NTPN']];
        rows.forEach(function (r, idx) {
            var isIn = r.jenis === 'terima';
            aoa.push([
                idx + 1, r.tanggal, r.no_bukti, isIn ? 'Penerimaan' : 'Belanja', r.tahap,
                r.kode_kegiatan || '', r.kode_rekening || '', r.uraian || '', r.penerima_nama || '',
                isIn ? (parseInt(r.nominal_bruto, 10) || 0) : 0,
                !isIn ? (parseInt(r.nominal_bruto, 10) || 0) : 0,
                parseInt(r.ppn, 10) || 0, parseInt(r.pph_nilai, 10) || 0, r.ntpn || ''
            ]);
        });
        var ws = XLSX.utils.aoa_to_sheet(aoa);
        var wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, 'BKU_BOSP_<?= $tahun; ?>');
        XLSX.writeFile(wb, 'BKU_SPJ_BOSP_<?= $tahun; ?>.xlsx');
    });

    /* === TAB 4: HITUNG SELISIH PENUTUPAN KAS === */
    document.querySelectorAll('.kas-inp').forEach(function (inp) {
        inp.addEventListener('input', function () {
            var buku = parseInt(document.getElementById('kasBukuVal')?.getAttribute('data-val') || '0', 10) || 0;
            var bank = parseInt(document.getElementById('inpKasBank')?.value || '0', 10) || 0;
            var tunai = parseInt(document.getElementById('inpKasTunai')?.value || '0', 10) || 0;
            var sel = buku - (bank + tunai);
            var lbl = document.getElementById('lblKasSelisih');
            if (lbl) lbl.textContent = sel === 0 ? 'Rp 0 (Nihil — Seimbang)' : fmtRp(sel);
        });
    });

    /* === TAB 5: PICK BENDAHARA DARI GURU === */
    document.getElementById('selPickBendahara')?.addEventListener('change', function () {
        if (!this.value) return;
        try {
            var g = JSON.parse(this.value);
            document.getElementById('inpBendNama').value = g.nama || '';
            document.getElementById('inpBendNip').value = g.nip || '';
        } catch (_e) {}
    });
})();
</script>
</body>
</html>
