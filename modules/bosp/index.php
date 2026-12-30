<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator');
require_once __DIR__ . '/../../config/database.php';
if (is_file(__DIR__ . '/../../config/tahun_ajaran.php')) {
    require_once __DIR__ . '/../../config/tahun_ajaran.php';
}
if (is_file(__DIR__ . '/../../includes/ui_helper.php')) {
    require_once __DIR__ . '/../../includes/ui_helper.php';
}
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/pdf_parser.php';

/** @var mysqli $koneksi */
bosp_ensure_schema($koneksi);

$school_id = function_exists('current_school_id') ? (int)current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['id' => $school_id, 'nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01'];
$schWhere = bosp_school_where('', $school_id);
$uid = (int)($_SESSION['user_id'] ?? 0);

// Ambil master guru sekolah & sinkronkan otomatis ke bosp_penerima (sekali jalan tanpa duplikat)
$guruMaster = bosp_fetch_guru_master($koneksi, $school_id);
bosp_sync_penerima($koneksi, $school_id, $guruMaster, $school_id <= 1, true);

// Filter aktif
$tahun = max(2020, min(2050, (int)($_REQUEST['tahun'] ?? date('Y'))));
$bulan = max(0, min(12, (int)($_REQUEST['bulan'] ?? 0)));
$rawSumber = trim((string)($_REQUEST['sumber'] ?? 'Semua'));
if ($rawSumber === '' || strcasecmp($rawSumber, 'Semua') === 0) {
    $sumber = 'Semua';
} elseif (strcasecmp($rawSumber, 'Lainnya') === 0) {
    $sumber = 'Lainnya';
} else {
    $sumber = bosp_normalize_sumber_dana($rawSumber);
}

$allowedTabs = ['rapbs', 'bku', 'penerima', 'pdf'];
$activeTab = strtolower(trim((string)($_REQUEST['tab'] ?? '')));
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = '';
}

// Helper simpan file PDF asli ke modules/bosp/uploads/
$saveUploadedPdfFile = static function (string $fieldName, string $prefix, int $yr): array {
    $info = ['saved_name' => '', 'orig_name' => '', 'size' => 0, 'hash' => ''];
    if (empty($_FILES[$fieldName]['tmp_name']) || !is_uploaded_file($_FILES[$fieldName]['tmp_name'])) {
        return $info;
    }
    $tmp = (string)$_FILES[$fieldName]['tmp_name'];
    $orig = trim((string)($_FILES[$fieldName]['name'] ?? 'dokumen.pdf'));
    $size = max(0, (int)($_FILES[$fieldName]['size'] ?? 0));
    if ($size <= 0 || $size > 25 * 1024 * 1024) {
        return $info;
    }
    $head = (string)@file_get_contents($tmp, false, null, 0, 8);
    if (strpos($head, '%PDF') !== 0) {
        return $info;
    }
    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $hash = (string)(@hash_file('sha256', $tmp) ?: '');
    $safeName = sprintf('%s_%d_%s_%s.pdf', $prefix, $yr, date('YmdHis'), bin2hex(random_bytes(4)));
    if (@move_uploaded_file($tmp, $dir . '/' . $safeName)) {
        $info['saved_name'] = $safeName;
        $info['orig_name'] = mb_substr($orig, 0, 240);
        $info['size'] = $size;
        $info['hash'] = $hash;
    }
    return $info;
};

// Unduh file PDF asli yang tersimpan
if (isset($_GET['unduh_pdf'])) {
    $upId = max(0, (int)$_GET['unduh_pdf']);
    if ($upId > 0) {
        $qUp = @mysqli_query($koneksi, "SELECT nama_file, file_tersimpan FROM bosp_upload_pdf WHERE id_upload = $upId AND $schWhere LIMIT 1");
        if ($qUp && ($rUp = mysqli_fetch_assoc($qUp))) {
            $base = basename((string)($rUp['file_tersimpan'] ?? ''));
            $fullPath = __DIR__ . '/uploads/' . $base;
            if ($base !== '' && is_file($fullPath)) {
                $dlName = preg_replace('/[^a-zA-Z0-9._\- ]/', '_', (string)($rUp['nama_file'] ?: $base)) ?: 'arkas.pdf';
                header('Content-Type: application/pdf');
                header('Content-Length: ' . (string)filesize($fullPath));
                header('Content-Disposition: inline; filename="' . $dlName . '"');
                readfile($fullPath);
                exit;
            }
        }
    }
    http_response_code(404);
    echo 'File PDF tidak ditemukan di server.';
    exit;
}

// AJAX 1: Baca & deteksi PDF ARKAS (RAPBS atau BKU)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['ajax'] ?? '') === 'parse_pdf') {
    header('Content-Type: application/json; charset=utf-8');
    if (!bosp_verify_csrf()) {
        echo json_encode(['ok' => false, 'error' => 'Sesi keamanan kedaluwarsa, silakan muat ulang halaman.']);
        exit;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }

    $mode = trim((string)($_POST['parse_mode'] ?? 'pdf'));
    $pages = null;
    if ($mode === 'pages') {
        $pages = json_decode((string)($_POST['pages_json'] ?? '[]'), true);
        if (!is_array($pages) || !$pages) {
            echo json_encode(['ok' => false, 'error' => 'Teks halaman PDF kosong.']);
            exit;
        }
    } elseif (!empty($_FILES['pdf_file']['tmp_name']) && is_uploaded_file($_FILES['pdf_file']['tmp_name'])) {
        $bytes = @file_get_contents($_FILES['pdf_file']['tmp_name']);
        if (!is_string($bytes) || $bytes === '') {
            echo json_encode(['ok' => false, 'error' => 'File PDF kosong atau gagal dibaca.']);
            exit;
        }
        $parsed = bosp_parse_pdf_to_pages($bytes);
        if (empty($parsed['ok'])) {
            echo json_encode(['ok' => false, 'error' => (string)($parsed['error'] ?? 'Isi teks PDF tidak terbaca.')]);
            exit;
        }
        $pages = $parsed['pages'];
    } else {
        echo json_encode(['ok' => false, 'error' => 'Tidak ada file PDF yang dikirim.']);
        exit;
    }

    $sampleTxt = '';
    foreach (array_slice($pages, 0, 2) as $pg) {
        if (!is_array($pg)) continue;
        foreach ($pg as $rw) {
            foreach (($rw['cells'] ?? []) as $cl) {
                $sampleTxt .= ' ' . trim((string)($cl['t'] ?? ''));
            }
        }
    }
    $flatUp = strtoupper((string)preg_replace('/\s+/', ' ', $sampleTxt));
    $looksBku = (strpos($flatUp, 'BUKU KAS UMUM') !== false || strpos($flatUp, 'B U K U K A S U M U M') !== false)
        || (strpos($flatUp, 'PENERIMAAN') !== false && strpos($flatUp, 'PENGELUARAN') !== false && strpos($flatUp, 'NO. BUKTI') !== false);

    if ($looksBku) {
        $res = bosp_interpret_bku_pages($pages);
        if (!empty($res['ok']) && !empty($res['rows'])) {
            $yrBku = max(2020, (int)($res['meta']['tahun'] ?? $tahun));
            $existKeys = [];
            try {
                $qEx = @mysqli_query($koneksi, "SELECT jenis_mutasi, tanggal, no_bukti, penerimaan, pengeluaran FROM bosp_bku WHERE $schWhere AND tahun = $yrBku");
                if ($qEx) {
                    while ($rx = mysqli_fetch_assoc($qEx)) {
                        $jEx = ($rx['jenis_mutasi'] === 'masuk') ? 'terima' : 'belanja';
                        $nEx = ($rx['jenis_mutasi'] === 'masuk') ? (int)$rx['penerimaan'] : (int)$rx['pengeluaran'];
                        $existKeys[strtolower($jEx . '|' . trim((string)$rx['tanggal']) . '|' . trim((string)$rx['no_bukti']) . '|' . $nEx)] = true;
                    }
                }
            } catch (Throwable $ignored) {}
            foreach ($res['rows'] as &$bRow) {
                $j = (string)($bRow['jenis_trx'] ?? '');
                $t = (string)($bRow['tanggal'] ?? '');
                $nb = trim((string)($bRow['no_bukti'] ?? ''));
                $nom = (int)($bRow['nominal'] ?? 0);
                $k1 = strtolower($j . '|' . $t . '|' . $nb . '|' . $nom);
                $isDup = ($j !== '' && $nom > 0 && isset($existKeys[$k1]));
                $bRow['already_exists'] = $isDup;
                if ($isDup) $bRow['include_default'] = false;
            }
            unset($bRow);
        }
        $res['doc_type'] = 'bku';
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    $res = bosp_interpret_arkas_pages($pages);
    $res['doc_type'] = 'rapbs';
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// AJAX 2: Pilih Rekening Penerima (Guru / Toko) langsung dari baris BKU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['ajax'] ?? '') === 'set_bku_penerima') {
    header('Content-Type: application/json; charset=utf-8');
    if (!bosp_verify_csrf()) {
        echo json_encode(['ok' => false, 'error' => 'Sesi kedaluwarsa.']);
        exit;
    }
    $idBku = max(0, (int)($_POST['id_bku'] ?? 0));
    $idPen = max(0, (int)($_POST['id_penerima'] ?? 0));
    if ($idBku <= 0) {
        echo json_encode(['ok' => false, 'error' => 'ID BKU tidak valid.']);
        exit;
    }
    $penNama = '';
    if ($idPen > 0) {
        $qp = @mysqli_query($koneksi, "SELECT nama_penerima FROM bosp_penerima WHERE id_penerima = $idPen AND $schWhere LIMIT 1");
        if ($qp && ($rp = mysqli_fetch_assoc($qp))) {
            $penNama = (string)$rp['nama_penerima'];
        } else {
            $idPen = 0;
        }
    }
    $stU = @mysqli_prepare($koneksi, "UPDATE bosp_bku SET id_penerima = NULLIF(?, 0), penerima_nama = ? WHERE id_bku = ? AND $schWhere LIMIT 1");
    $ok = false;
    if ($stU) {
        mysqli_stmt_bind_param($stU, 'isi', $idPen, $penNama, $idBku);
        $ok = @mysqli_stmt_execute($stU);
        mysqli_stmt_close($stU);
    }
    echo json_encode(['ok' => $ok, 'id_penerima' => $idPen, 'penerima_nama' => $penNama], JSON_UNESCAPED_UNICODE);
    exit;
}

// Proses POST Form
$pesan = '';
$tipe = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi'])) {
    if (!bosp_verify_csrf()) {
        $pesan = 'Sesi keamanan kedaluwarsa, silakan muat ulang halaman.';
        $tipe = 'error';
    } else {
        $aksi = (string)$_POST['aksi'];

        if ($aksi === 'simpan_pdf_rapbs') {
            $payload = json_decode((string)($_POST['rapbs_payload_json'] ?? '{}'), true);
            $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
            $itemsIn = is_array($payload['items'] ?? null) ? $payload['items'] : [];
            $impTahun = max(2020, min(2050, (int)($_POST['rapbs_tahun'] ?? ($meta['tahun'] ?? $tahun))));
            $impBulan = max(0, min(12, (int)($_POST['rapbs_bulan'] ?? ($meta['bulan'] ?? 0))));
            $srcPick = trim((string)($_POST['rapbs_sumber'] ?? 'AUTO'));
            $forcedSrc = ($srcPick !== '' && strcasecmp($srcPick, 'AUTO') !== 0)
                ? (strcasecmp($srcPick, 'Lainnya') === 0 ? 'Lainnya' : bosp_normalize_sumber_dana($srcPick))
                : '';
            $replaceSlot = (string)($_POST['replace_slot'] ?? '1') === '1';
            $clientFileName = mb_substr(trim((string)($_POST['client_file_name'] ?? 'RAPBS_ARKAS.pdf')), 0, 240) ?: 'RAPBS_ARKAS.pdf';

            if (!$itemsIn) {
                $pesan = 'Tidak ada baris item RAPBS yang dapat disimpan.';
                $tipe = 'error';
            } else {
                $fileSaved = $saveUploadedPdfFile('saved_pdf_file', 'rapbs', $impTahun);
                $finalFileName = $fileSaved['orig_name'] !== '' ? $fileSaved['orig_name'] : $clientFileName;

                if ($replaceSlot) {
                    $srcSet = [];
                    foreach ($itemsIn as $it0) {
                        if (!is_array($it0)) continue;
                        $s0 = $forcedSrc !== '' ? $forcedSrc : bosp_normalize_sumber_dana((string)($it0['sumber_dana'] ?? ($meta['sumber_utama'] ?? 'BOSP Reguler')));
                        $srcSet[$s0] = true;
                    }
                    foreach (array_keys($srcSet) as $sk) {
                        $cl = bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sk);
                        @mysqli_query($koneksi, "DELETE FROM bosp_rapbs WHERE $schWhere AND tahun = $impTahun AND bulan = $impBulan AND ($cl)");
                    }
                }

                // Catat log upload PDF terlebih dahulu untuk mendapatkan id_upload
                $mainSrcLog = $forcedSrc !== '' ? $forcedSrc : bosp_normalize_sumber_dana((string)($meta['sumber_utama'] ?? 'BOSP Reguler'));
                $idUpload = 0;
                $jnsDoc = 'RAPBS';
                $ketUp = 'Upload PDF RAPBS (' . bosp_rkas_bulan_label($impBulan) . ')';
                $zero = 0;
                $stUp = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_upload_pdf
                     (school_id, jenis_dokumen, sumber_dana, tahun, bulan, nama_file, file_tersimpan, ukuran_file, file_hash, jumlah_baris, total_nominal, keterangan, uploaded_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))"
                );
                if ($stUp) {
                    mysqli_stmt_bind_param(
                        $stUp, 'issiissisiisi',
                        $school_id, $jnsDoc, $mainSrcLog, $impTahun, $impBulan,
                        $finalFileName, $fileSaved['saved_name'], $fileSaved['size'], $fileSaved['hash'],
                        $zero, $zero, $ketUp, $uid
                    );
                    if (@mysqli_stmt_execute($stUp)) {
                        $idUpload = (int)mysqli_insert_id($koneksi);
                    }
                    mysqli_stmt_close($stUp);
                }

                $st = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_rapbs
                     (school_id, id_upload, tahun, bulan, sumber_dana, no_urut, kode_kegiatan, nama_kegiatan, kode_rekening, nama_rekening, kode_item, uraian, volume, satuan, harga_satuan, jenis_belanja, anggaran)
                     VALUES (?, NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $ins = 0;
                $totAng = 0;
                $savedSrcs = [];
                if ($st) {
                    foreach ($itemsIn as $it) {
                        if (!is_array($it)) continue;
                        $ur = mb_substr(trim((string)($it['uraian'] ?? '')), 0, 255);
                        $ang = max(0, (int)($it['anggaran'] ?? 0));
                        if ($ur === '' || $ang <= 0) continue;
                        $src = $forcedSrc !== '' ? $forcedSrc : bosp_normalize_sumber_dana((string)($it['sumber_dana'] ?? ($meta['sumber_utama'] ?? 'BOSP Reguler')));
                        $src = mb_substr($src, 0, 60) ?: 'BOSP Reguler';
                        $savedSrcs[$src] = true;
                        $nu  = max(0, (int)($it['no_urut'] ?? 0));
                        $kk  = mb_substr(trim((string)($it['kode_kegiatan'] ?? '')), 0, 50);
                        $nk  = mb_substr(trim((string)($it['nama_kegiatan'] ?? '')), 0, 255);
                        $kr  = mb_substr(trim((string)($it['kode_rekening'] ?? '')), 0, 50);
                        $nr  = mb_substr(trim((string)($it['nama_rekening'] ?? '')), 0, 255);
                        $ki  = mb_substr(trim((string)($it['kode_item'] ?? '')), 0, 20);
                        $vol = max(0.01, (float)($it['volume'] ?? 1));
                        $sat = mb_substr(trim((string)($it['satuan'] ?? '')), 0, 40);
                        $hrg = max(0, (int)($it['harga_satuan'] ?? $ang));
                        $jb  = mb_substr(trim((string)($it['jenis_belanja'] ?? 'Belanja Operasi')), 0, 40) ?: 'Belanja Operasi';
                        mysqli_stmt_bind_param(
                            $st, 'iiiisissssssdsisi',
                            $school_id, $idUpload, $impTahun, $impBulan, $src, $nu,
                            $kk, $nk, $kr, $nr, $ki, $ur, $vol, $sat, $hrg, $jb, $ang
                        );
                        if (@mysqli_stmt_execute($st)) {
                            $ins++;
                            $totAng += $ang;
                        }
                    }
                    mysqli_stmt_close($st);
                }

                if ($idUpload > 0) {
                    $srcSummary = $savedSrcs ? implode(', ', array_keys($savedSrcs)) : $mainSrcLog;
                    $escSum = mysqli_real_escape_string($koneksi, mb_substr($srcSummary, 0, 60));
                    @mysqli_query($koneksi, "UPDATE bosp_upload_pdf SET sumber_dana='$escSum', jumlah_baris=$ins, total_nominal=$totAng WHERE id_upload=$idUpload LIMIT 1");
                }

                $tahun = $impTahun;
                $bulan = $impBulan;
                if (count($savedSrcs) === 1) {
                    $sumber = (string)array_key_first($savedSrcs);
                }
                $activeTab = 'rapbs';
                $pesan = "Berhasil menyimpan {$ins} item RAPBS (" . implode(', ', array_keys($savedSrcs)) . ") · Total " . bosp_rupiah($totAng) . '.';
            }

        } elseif ($aksi === 'simpan_pdf_bku') {
            $rowsIn = json_decode((string)($_POST['bku_rows_json'] ?? '[]'), true);
            $meta = json_decode((string)($_POST['bku_meta_json'] ?? '{}'), true);
            $srcRaw = trim((string)($_POST['bku_sumber'] ?? 'BOSP Reguler'));
            $srcNorm = strcasecmp($srcRaw, 'Lainnya') === 0 ? 'Lainnya' : bosp_normalize_sumber_dana($srcRaw);
            $skipDup = (string)($_POST['skip_duplicates'] ?? '1') === '1';
            $clientFileName = mb_substr(trim((string)($_POST['client_file_name'] ?? 'BKU_ARKAS.pdf')), 0, 240) ?: 'BKU_ARKAS.pdf';

            if (!is_array($rowsIn) || !$rowsIn) {
                $pesan = 'Tidak ada baris transaksi BKU untuk disimpan.';
                $tipe = 'error';
            } else {
                $impTahun = max(2020, min(2050, (int)($meta['tahun'] ?? $tahun)));
                $impBulan = max(0, min(12, (int)($meta['bulan'] ?? $bulan)));
                $fileSaved = $saveUploadedPdfFile('saved_pdf_file', 'bku', $impTahun);
                $finalFileName = $fileSaved['orig_name'] !== '' ? $fileSaved['orig_name'] : $clientFileName;

                $exist = [];
                $qEx = @mysqli_query($koneksi, "SELECT jenis_mutasi, tanggal, no_bukti, penerimaan, pengeluaran FROM bosp_bku WHERE $schWhere");
                if ($qEx) {
                    while ($rx = mysqli_fetch_assoc($qEx)) {
                        $jEx = ($rx['jenis_mutasi'] === 'masuk') ? 'terima' : 'belanja';
                        $nEx = ($rx['jenis_mutasi'] === 'masuk') ? (int)$rx['penerimaan'] : (int)$rx['pengeluaran'];
                        $exist[strtolower($jEx . '|' . trim((string)$rx['tanggal']) . '|' . trim((string)$rx['no_bukti']) . '|' . $nEx)] = true;
                    }
                }

                $idUpload = 0;
                $jnsDoc = 'BKU';
                $ketUp = 'Upload PDF BKU ARKAS' . ($impBulan > 0 ? (' Bulan ' . bosp_bulan_nama($impBulan)) : '');
                $zero = 0;
                $stUp = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_upload_pdf
                     (school_id, jenis_dokumen, sumber_dana, tahun, bulan, nama_file, file_tersimpan, ukuran_file, file_hash, jumlah_baris, total_nominal, keterangan, uploaded_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))"
                );
                if ($stUp) {
                    mysqli_stmt_bind_param(
                        $stUp, 'issiissisiisi',
                        $school_id, $jnsDoc, $srcNorm, $impTahun, $impBulan,
                        $finalFileName, $fileSaved['saved_name'], $fileSaved['size'], $fileSaved['hash'],
                        $zero, $zero, $ketUp, $uid
                    );
                    if (@mysqli_stmt_execute($stUp)) {
                        $idUpload = (int)mysqli_insert_id($koneksi);
                    }
                    mysqli_stmt_close($stUp);
                }

                $st = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_bku
                     (school_id, id_upload, tahun, bulan, tanggal, sumber_dana, no_bukti, kode_kegiatan, kode_rekening, jenis_mutasi, uraian, penerimaan, pengeluaran, saldo_pdf, cara_bayar, ppn, pph_jenis, pph_nilai, catatan)
                     VALUES (?, NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $cntIn = 0;
                $cntSkip = 0;
                $totOut = 0;
                $totIn = 0;
                if ($st) {
                    foreach ($rowsIn as $rw) {
                        if (!is_array($rw)) continue;
                        $isMasuk = (($rw['jenis'] ?? '') === 'terima');
                        $jMutasi = $isMasuk ? 'masuk' : 'keluar';
                        $tgl = trim((string)($rw['tanggal'] ?? date('Y-m-d')));
                        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = date('Y-m-d');
                        $tsTgl = strtotime($tgl) ?: time();
                        $yrR = (int)date('Y', $tsTgl);
                        $blR = (int)date('n', $tsTgl);
                        $nb  = mb_substr(trim((string)($rw['no_bukti'] ?? '')), 0, 80);
                        $nom = max(0, (int)($rw['nominal'] ?? 0));
                        $ur  = mb_substr(trim((string)($rw['uraian'] ?? '')), 0, 255);
                        if ($nom <= 0 || $ur === '' || $ur === '-' || $ur === '—') continue;

                        $dupKey = strtolower(($isMasuk ? 'terima' : 'belanja') . '|' . $tgl . '|' . $nb . '|' . $nom);
                        if ($skipDup && isset($exist[$dupKey])) {
                            $cntSkip++;
                            continue;
                        }
                        $nomMasuk = $isMasuk ? $nom : 0;
                        $nomKeluar = $isMasuk ? 0 : $nom;
                        $saldoPdf = max(0, (int)($rw['saldo'] ?? 0));
                        $kk = mb_substr(trim((string)($rw['kode_kegiatan'] ?? '')), 0, 60);
                        $kr = mb_substr(trim((string)($rw['kode_rekening'] ?? '')), 0, 60);
                        $cara = !empty($rw['is_siplah']) ? 'SIPLah' : 'Non-Tunai';
                        $ppn = max(0, (int)($rw['ppn'] ?? 0));
                        $pphJ = mb_substr(trim((string)($rw['pph_jenis'] ?? '')), 0, 30);
                        $pphN = max(0, (int)($rw['pph_nilai'] ?? 0));
                        $cat = 'Impor PDF BKU (' . $srcNorm . ')';

                        mysqli_stmt_bind_param(
                            $st, 'iiiisssssssiiisisis',
                            $school_id, $idUpload, $yrR, $blR, $tgl, $srcNorm,
                            $nb, $kk, $kr, $jMutasi, $ur, $nomMasuk, $nomKeluar, $saldoPdf,
                            $cara, $ppn, $pphJ, $pphN, $cat
                        );
                        if (@mysqli_stmt_execute($st)) {
                            $cntIn++;
                            $totIn += $nomMasuk;
                            $totOut += $nomKeluar;
                            $exist[$dupKey] = true;
                        }
                    }
                    mysqli_stmt_close($st);
                }

                if ($idUpload > 0) {
                    $totLog = $totOut > 0 ? $totOut : $totIn;
                    @mysqli_query($koneksi, "UPDATE bosp_upload_pdf SET jumlah_baris=$cntIn, total_nominal=$totLog WHERE id_upload=$idUpload LIMIT 1");
                }

                if ($impBulan > 0) $bulan = $impBulan;
                $sumber = $srcNorm;
                $activeTab = 'bku';
                $pesan = "Berhasil menyimpan {$cntIn} transaksi BKU [{$srcNorm}]" . ($cntSkip > 0 ? " ({$cntSkip} duplikat dilewati)" : '') . '.';
            }

        } elseif ($aksi === 'tambah_rapbs_manual') {
            $mBulan = max(0, min(12, (int)($_POST['m_bulan'] ?? $bulan)));
            $mSrcRaw = trim((string)($_POST['m_sumber'] ?? ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler')));
            $mSrc = strcasecmp($mSrcRaw, 'Lainnya') === 0 ? 'Lainnya' : bosp_normalize_sumber_dana($mSrcRaw);
            $mKdRek = mb_substr(trim((string)($_POST['m_kode_rekening'] ?? '')), 0, 50);
            $mUraian = mb_substr(trim((string)($_POST['m_uraian'] ?? '')), 0, 255);
            $mVol = max(0.01, (float)($_POST['m_volume'] ?? 1));
            $mSat = mb_substr(trim((string)($_POST['m_satuan'] ?? 'paket')), 0, 40);
            $mAng = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['m_anggaran'] ?? '0')));
            $mHrg = $mVol > 0 ? (int)round($mAng / $mVol) : $mAng;
            $activeTab = 'rapbs';
            if ($mUraian === '' || $mAng <= 0) {
                $pesan = 'Uraian dan jumlah anggaran RAPBS wajib diisi.';
                $tipe = 'error';
            } else {
                $st = @mysqli_prepare($koneksi, "INSERT INTO bosp_rapbs (school_id, tahun, bulan, sumber_dana, kode_rekening, uraian, volume, satuan, harga_satuan, anggaran) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iiisssdsii', $school_id, $tahun, $mBulan, $mSrc, $mKdRek, $mUraian, $mVol, $mSat, $mHrg, $mAng);
                    if (@mysqli_stmt_execute($st)) {
                        $pesan = "Item RAPBS '{$mUraian}' berhasil ditambahkan.";
                    }
                    mysqli_stmt_close($st);
                }
            }

        } elseif ($aksi === 'hapus_rapbs') {
            $delId = max(0, (int)($_POST['id_rapbs'] ?? 0));
            if ($delId > 0) {
                @mysqli_query($koneksi, "DELETE FROM bosp_rapbs WHERE id_rapbs = $delId AND $schWhere LIMIT 1");
                $pesan = 'Item RAPBS dihapus.';
            }
            $activeTab = 'rapbs';

        } elseif ($aksi === 'hapus_rapbs_massal') {
            $ids = bosp_parse_id_csv((string)($_POST['ids_csv'] ?? ''));
            if ($ids) {
                $inSql = implode(',', $ids);
                @mysqli_query($koneksi, "DELETE FROM bosp_rapbs WHERE id_rapbs IN ($inSql) AND $schWhere");
                $aff = max(0, (int)mysqli_affected_rows($koneksi));
                $pesan = "Berhasil menghapus {$aff} item RAPBS terpilih.";
            }
            $activeTab = 'rapbs';

        } elseif ($aksi === 'tambah_bku_manual') {
            $bTgl = trim((string)($_POST['b_tanggal'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bTgl)) $bTgl = date('Y-m-d');
            $tsB = strtotime($bTgl) ?: time();
            $bYr = (int)date('Y', $tsB);
            $bBl = (int)date('n', $tsB);
            $bSrcRaw = trim((string)($_POST['b_sumber'] ?? ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler')));
            $bSrc = strcasecmp($bSrcRaw, 'Lainnya') === 0 ? 'Lainnya' : bosp_normalize_sumber_dana($bSrcRaw);
            $bJenis = ($_POST['b_jenis'] ?? 'keluar') === 'masuk' ? 'masuk' : 'keluar';
            $bBukti = mb_substr(trim((string)($_POST['b_no_bukti'] ?? '')), 0, 80);
            $bUraian = mb_substr(trim((string)($_POST['b_uraian'] ?? '')), 0, 255);
            $bNom = max(0, (int)preg_replace('/[^0-9]/', '', (string)($_POST['b_nominal'] ?? '0')));
            $bIdPen = max(0, (int)($_POST['b_id_penerima'] ?? 0));
            $bPenNama = '';
            if ($bIdPen > 0) {
                $qp = @mysqli_query($koneksi, "SELECT nama_penerima FROM bosp_penerima WHERE id_penerima = $bIdPen AND $schWhere LIMIT 1");
                if ($qp && ($rp = mysqli_fetch_assoc($qp))) $bPenNama = (string)$rp['nama_penerima'];
                else $bIdPen = 0;
            }
            $activeTab = 'bku';
            if ($bUraian === '' || $bNom <= 0) {
                $pesan = 'Uraian dan nominal BKU wajib diisi.';
                $tipe = 'error';
            } else {
                $inNom = $bJenis === 'masuk' ? $bNom : 0;
                $outNom = $bJenis === 'keluar' ? $bNom : 0;
                $st = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_bku (school_id, id_penerima, tahun, bulan, tanggal, sumber_dana, no_bukti, jenis_mutasi, uraian, penerimaan, pengeluaran, penerima_nama)
                     VALUES (?, NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iiiisssssiis', $school_id, $bIdPen, $bYr, $bBl, $bTgl, $bSrc, $bBukti, $bJenis, $bUraian, $inNom, $outNom, $bPenNama);
                    if (@mysqli_stmt_execute($st)) {
                        $pesan = "Transaksi BKU '{$bUraian}' berhasil ditambahkan.";
                    }
                    mysqli_stmt_close($st);
                }
            }

        } elseif ($aksi === 'hapus_bku') {
            $delId = max(0, (int)($_POST['id_bku'] ?? 0));
            if ($delId > 0) {
                @mysqli_query($koneksi, "DELETE FROM bosp_bku WHERE id_bku = $delId AND $schWhere LIMIT 1");
                $pesan = 'Transaksi BKU dihapus.';
            }
            $activeTab = 'bku';

        } elseif ($aksi === 'hapus_bku_massal') {
            $ids = bosp_parse_id_csv((string)($_POST['ids_csv'] ?? ''));
            if ($ids) {
                $inSql = implode(',', $ids);
                @mysqli_query($koneksi, "DELETE FROM bosp_bku WHERE id_bku IN ($inSql) AND $schWhere");
                $aff = max(0, (int)mysqli_affected_rows($koneksi));
                $pesan = "Berhasil menghapus {$aff} transaksi BKU terpilih.";
            }
            $activeTab = 'bku';

        } elseif ($aksi === 'simpan_penerima') {
            $idPen  = max(0, (int)($_POST['id_penerima'] ?? 0));
            $idGuru = max(0, (int)($_POST['id_guru'] ?? 0));
            $kat    = in_array(($_POST['kategori'] ?? 'guru'), ['guru', 'toko', 'jasa', 'lainnya'], true) ? (string)$_POST['kategori'] : 'guru';
            $nama   = mb_substr(trim((string)($_POST['nama_penerima'] ?? '')), 0, 160);
            $nip    = mb_substr(trim((string)($_POST['nip'] ?? '')), 0, 50);
            $jab    = mb_substr(trim((string)($_POST['jabatan'] ?? '')), 0, 100);
            $jnsRek = ($_POST['jenis_rekening'] ?? '') === 'VA SIPLah' ? 'VA SIPLah' : 'Rekening Bank';
            $bank   = mb_substr(trim((string)($_POST['nama_bank'] ?? 'Bank BJB')), 0, 100) ?: 'Bank BJB';
            $noRek  = mb_substr(trim((string)($_POST['no_rekening'] ?? '')), 0, 60);
            $atas   = mb_substr(trim((string)($_POST['atas_nama'] ?? '')), 0, 160);
            if ($atas === '' && $nama !== '') $atas = $nama;
            $hp     = mb_substr(trim((string)($_POST['no_hp'] ?? '')), 0, 40);
            $alm    = mb_substr(trim((string)($_POST['alamat'] ?? '')), 0, 255);
            $activeTab = 'penerima';

            if ($nama === '') {
                $pesan = 'Nama Guru / Toko Penerima wajib diisi.';
                $tipe = 'error';
            } elseif ($idPen > 0) {
                $st = @mysqli_prepare(
                    $koneksi,
                    "UPDATE bosp_penerima
                     SET id_guru=NULLIF(?,0), kategori=?, nama_penerima=?, nip=?, jabatan=?, jenis_rekening=?, nama_bank=?, no_rekening=?, atas_nama=?, no_hp=?, alamat=?
                     WHERE id_penerima=? AND $schWhere LIMIT 1"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'issssssssssi', $idGuru, $kat, $nama, $nip, $jab, $jnsRek, $bank, $noRek, $atas, $hp, $alm, $idPen);
                    if (@mysqli_stmt_execute($st)) {
                        @mysqli_query($koneksi, "UPDATE bosp_bku SET penerima_nama='" . mysqli_real_escape_string($koneksi, $nama) . "' WHERE id_penerima=$idPen AND $schWhere");
                        $pesan = "Data rekening '{$nama}' berhasil diperbarui.";
                    }
                    mysqli_stmt_close($st);
                }
            } else {
                $st = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_penerima
                     (school_id, id_guru, kategori, nama_penerima, nip, jabatan, jenis_rekening, nama_bank, no_rekening, atas_nama, no_hp, alamat)
                     VALUES (?, NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iissssssssss', $school_id, $idGuru, $kat, $nama, $nip, $jab, $jnsRek, $bank, $noRek, $atas, $hp, $alm);
                    if (@mysqli_stmt_execute($st)) {
                        $pesan = "Rekening penerima '{$nama}' berhasil disimpan.";
                    }
                    mysqli_stmt_close($st);
                }
            }

        } elseif ($aksi === 'hapus_penerima') {
            $delId = max(0, (int)($_POST['id_penerima'] ?? 0));
            if ($delId > 0) {
                @mysqli_query($koneksi, "UPDATE bosp_bku SET id_penerima = NULL WHERE id_penerima = $delId AND $schWhere");
                @mysqli_query($koneksi, "DELETE FROM bosp_penerima WHERE id_penerima = $delId AND $schWhere LIMIT 1");
                $pesan = 'Rekening penerima dihapus.';
            }
            $activeTab = 'penerima';

        } elseif ($aksi === 'sinkron_guru_penerima') {
            $nSync = bosp_sync_penerima($koneksi, $school_id, $guruMaster, $school_id <= 1, false);
            $pesan = $nSync > 0
                ? "Berhasil menyinkronkan {$nSync} data rekening Guru & Toko."
                : 'Semua data Guru aktif & preset rekening sudah lengkap tersinkron.';
            $activeTab = 'penerima';

        } elseif ($aksi === 'hapus_upload_pdf') {
            $delUp = max(0, (int)($_POST['id_upload'] ?? 0));
            if ($delUp > 0) {
                $qF = @mysqli_query($koneksi, "SELECT nama_file, file_tersimpan FROM bosp_upload_pdf WHERE id_upload = $delUp AND $schWhere LIMIT 1");
                if ($qF && ($rF = mysqli_fetch_assoc($qF))) {
                    $baseF = basename((string)($rF['file_tersimpan'] ?? ''));
                    if ($baseF !== '' && is_file(__DIR__ . '/uploads/' . $baseF)) {
                        @unlink(__DIR__ . '/uploads/' . $baseF);
                    }
                    @mysqli_query($koneksi, "DELETE FROM bosp_rapbs WHERE id_upload = $delUp AND $schWhere");
                    @mysqli_query($koneksi, "DELETE FROM bosp_bku WHERE id_upload = $delUp AND $schWhere");
                    @mysqli_query($koneksi, "DELETE FROM bosp_upload_pdf WHERE id_upload = $delUp AND $schWhere LIMIT 1");
                    $pesan = "File '{$rF['nama_file']}' beserta data hasil impornya berhasil dihapus.";
                }
            }
            $activeTab = 'pdf';
        }
    }
}

// === QUERY RINGKASAN PER SUMBER DANA (BOSP Reguler, BOSKIN, SiLPA, BOSDA/Lainnya) ===
$srcBuckets = [
    'BOSP Reguler' => ['label' => '📘 BOSP Reguler',       'rapbs' => 0, 'rapbs_cnt' => 0, 'masuk' => 0, 'keluar' => 0, 'bku_cnt' => 0],
    'BOSP Kinerja' => ['label' => '🏆 BOSKIN (Kinerja)',   'rapbs' => 0, 'rapbs_cnt' => 0, 'masuk' => 0, 'keluar' => 0, 'bku_cnt' => 0],
    'SiLPA'        => ['label' => '📦 SiLPA',              'rapbs' => 0, 'rapbs_cnt' => 0, 'masuk' => 0, 'keluar' => 0, 'bku_cnt' => 0],
    'BOSP Daerah'  => ['label' => '📌 BOSDA & Sumber Lain', 'rapbs' => 0, 'rapbs_cnt' => 0, 'masuk' => 0, 'keluar' => 0, 'bku_cnt' => 0],
];
$bucketFor = static function (string $s): string {
    $n = bosp_normalize_sumber_dana($s);
    if ($n === 'BOSP Reguler') return 'BOSP Reguler';
    if ($n === 'BOSP Kinerja') return 'BOSP Kinerja';
    if ($n === 'SiLPA') return 'SiLPA';
    return 'BOSP Daerah';
};

$bCondRapbs = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
$qSumR = @mysqli_query($koneksi, "SELECT sumber_dana, COUNT(*) AS cnt, COALESCE(SUM(anggaran),0) AS tot FROM bosp_rapbs WHERE $schWhere AND tahun = $tahun $bCondRapbs GROUP BY sumber_dana");
if ($qSumR) {
    while ($rw = mysqli_fetch_assoc($qSumR)) {
        $bk = $bucketFor((string)$rw['sumber_dana']);
        $srcBuckets[$bk]['rapbs'] += (int)$rw['tot'];
        $srcBuckets[$bk]['rapbs_cnt'] += (int)$rw['cnt'];
    }
}

$bCondBku = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
$qSumB = @mysqli_query($koneksi, "SELECT sumber_dana, COUNT(*) AS cnt, COALESCE(SUM(penerimaan),0) AS t_in, COALESCE(SUM(pengeluaran),0) AS t_out FROM bosp_bku WHERE $schWhere AND tahun = $tahun $bCondBku GROUP BY sumber_dana");
if ($qSumB) {
    while ($rw = mysqli_fetch_assoc($qSumB)) {
        $bk = $bucketFor((string)$rw['sumber_dana']);
        $srcBuckets[$bk]['masuk'] += (int)$rw['t_in'];
        $srcBuckets[$bk]['keluar'] += (int)$rw['t_out'];
        $srcBuckets[$bk]['bku_cnt'] += (int)$rw['cnt'];
    }
}

// === QUERY DATA 4 TAB ===
$sCondRapbs = ($sumber !== 'Semua') ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber)) : '';
$rapbsRows = [];
$qr = @mysqli_query($koneksi, "SELECT * FROM bosp_rapbs WHERE $schWhere AND tahun = $tahun $bCondRapbs $sCondRapbs ORDER BY (bulan = 0) ASC, bulan ASC, no_urut ASC, id_rapbs ASC LIMIT 500");
if ($qr) {
    while ($r = mysqli_fetch_assoc($qr)) $rapbsRows[] = $r;
}

$sCondBku = ($sumber !== 'Semua') ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber)) : '';
$bkuRows = [];
$qb = @mysqli_query($koneksi, "SELECT * FROM bosp_bku WHERE $schWhere AND tahun = $tahun $bCondBku $sCondBku ORDER BY tanggal DESC, id_bku DESC LIMIT 500");
if ($qb) {
    while ($r = mysqli_fetch_assoc($qb)) $bkuRows[] = $r;
}

$penerimaRows = [];
$penerimaGuru = [];
$penerimaToko = [];
$qp = @mysqli_query($koneksi, "SELECT * FROM bosp_penerima WHERE $schWhere AND aktif = 1 ORDER BY (kategori = 'guru') DESC, nama_penerima ASC, id_penerima ASC");
if ($qp) {
    while ($r = mysqli_fetch_assoc($qp)) {
        $penerimaRows[] = $r;
        if ($r['kategori'] === 'guru') $penerimaGuru[] = $r;
        else $penerimaToko[] = $r;
    }
}

$pdfRows = [];
$qu = @mysqli_query($koneksi, "SELECT * FROM bosp_upload_pdf WHERE $schWhere AND tahun = $tahun ORDER BY id_upload DESC LIMIT 100");
if ($qu) {
    while ($r = mysqli_fetch_assoc($qu)) $pdfRows[] = $r;
}

if ($activeTab === '') {
    if ($rapbsRows) $activeTab = 'rapbs';
    elseif ($bkuRows) $activeTab = 'bku';
    else $activeTab = 'rapbs';
}

$qsBase = http_build_query(['tahun' => $tahun, 'bulan' => $bulan, 'sumber' => $sumber]);
$menu_aktif = 'bosp';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Database BOSP';

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>
<style>
.bdb-wrap{max-width:1320px;margin:0 auto}
.bdb-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px}
.bdb-head h1{margin:0 0 3px;font-size:22px;font-weight:800;color:var(--play-text,#0f172a)}
.bdb-head p{margin:0;font-size:13px;color:var(--play-muted,#475569)}
.bdb-filters{display:flex;flex-wrap:wrap;gap:6px;align-items:center}

.bdb-grid4{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px;margin-bottom:14px}
.bdb-stat{display:block;text-decoration:none;background:var(--play-glass,#fff);border:1.5px solid var(--play-border,rgba(148,163,184,.28));border-radius:14px;padding:12px 14px;transition:border-color .15s,transform .15s}
.bdb-stat:hover{border-color:#38bdf8;transform:translateY(-2px)}
.bdb-stat.active{border-color:#38bdf8;background:rgba(37,99,235,.12)}
.bdb-stat.zero{opacity:.68}
.bdb-stat small{display:block;font-size:11px;font-weight:800;text-transform:uppercase;color:var(--play-muted,#64748b);letter-spacing:.3px}
.bdb-stat strong{display:block;font-size:17px;font-weight:800;margin-top:3px;color:var(--play-text,#0f172a)}
.bdb-stat span{display:block;font-size:11.5px;color:var(--play-muted,#64748b);margin-top:3px}

.bdb-card{background:var(--play-glass,#fff);border:1px solid var(--play-border,rgba(148,163,184,.3));border-radius:16px;padding:16px 18px;margin-bottom:14px;box-shadow:var(--play-shadow,0 6px 20px rgba(15,35,70,.05))}
.bdb-upload-bar{border:2px dashed rgba(56,189,248,.48);border-radius:14px;padding:12px 16px;background:rgba(37,99,235,.05);display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px}

.bdb-tabs{display:inline-flex;flex-wrap:wrap;gap:5px;padding:5px;border-radius:13px;background:rgba(148,163,184,.12);border:1px solid var(--play-row-border,rgba(148,163,184,.25))}
.bdb-tab{display:inline-flex;align-items:center;gap:6px;padding:8px 15px;border-radius:10px;border:0;background:transparent;color:var(--play-muted,#475569);font-family:inherit;font-size:13px;font-weight:700;cursor:pointer;transition:all .15s}
.bdb-tab:hover{color:var(--play-text,#0f172a);background:rgba(255,255,255,.35)}
.bdb-tab.active{background:#2563eb;color:#fff!important;box-shadow:0 4px 12px rgba(37,99,235,.25)}

.bdb-fc{width:100%;box-sizing:border-box;min-height:36px;padding:6px 10px;border-radius:10px;border:1px solid var(--play-row-border,#cbd5e1);background:var(--play-input-bg,#fff);color:var(--play-text,#0f172a);font-size:13px}
.bdb-fc.sm{min-height:31px;padding:4px 8px;font-size:12px;border-radius:8px}
.bdb-field label{display:block;font-size:12px;font-weight:700;margin-bottom:4px;color:var(--play-text,#334155)}
.bdb-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:36px;padding:0 14px;border-radius:10px;border:1px solid transparent;font-size:13px;font-weight:700;cursor:pointer;text-decoration:none;background:#2563eb;color:#fff;white-space:nowrap}
.bdb-btn:hover{filter:brightness(1.06)}
.bdb-btn.save{background:#059669;color:#fff}
.bdb-btn.warn{background:#d97706;color:#fff}
.bdb-btn.danger{background:#dc2626;color:#fff}
.bdb-btn.muted{background:rgba(148,163,184,.16);color:var(--play-text,#334155);border-color:rgba(148,163,184,.35)}
.bdb-btn.sm{min-height:30px;padding:0 10px;font-size:12px;border-radius:8px}

.bdb-file-btn{position:relative;display:inline-flex;align-items:center;gap:8px;min-height:38px;padding:0 16px;border-radius:10px;background:#2563eb;color:#fff;font-size:13px;font-weight:700;cursor:pointer}
.bdb-file-btn input[type="file"]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}

.bdb-tbl-wrap{overflow-x:auto;border:1px solid var(--play-row-border,#e2e8f0);border-radius:12px}
.bdb-tbl{width:100%;border-collapse:collapse;font-size:12.5px}
.bdb-tbl th{background:rgba(148,163,184,.12);padding:9px 10px;text-align:left;font-weight:800;border-bottom:1px solid var(--play-row-border,#e2e8f0);white-space:nowrap}
.bdb-tbl td{padding:8px 10px;border-bottom:1px solid var(--play-row-border,#f1f5f9);vertical-align:middle}
.bdb-tbl tr:last-child td{border-bottom:none}
.bdb-num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}

.bdb-pill{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700}
.bdb-pill.ok{background:rgba(16,185,129,.16);color:#047857}
.bdb-pill.info{background:rgba(37,99,235,.15);color:#1d4ed8}
.bdb-pill.warn{background:rgba(245,158,11,.18);color:#b45309}
.bdb-pill.muted{background:rgba(100,116,139,.16);color:#475569}

.bdb-alert{padding:11px 14px;border-radius:12px;margin-bottom:14px;font-size:13px;font-weight:600;border:1px solid transparent}
.bdb-alert.success{background:rgba(16,185,129,.15);color:#065f46;border-color:rgba(16,185,129,.35)}
.bdb-alert.error{background:rgba(239,68,68,.15);color:#991b1b;border-color:rgba(239,68,68,.35)}

.bdb-box{border:1px solid var(--play-row-border,rgba(148,163,184,.32));border-radius:13px;padding:13px 15px;margin-bottom:12px;background:rgba(148,163,184,.05)}
.bdb-grid-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:10px}

/* Kontras penuh untuk tema gelap Cyber & Neon (termasuk daftar pilihan <select>) */
html[data-ui-theme="cyber"] select.bdb-fc option,html[data-theme="cyber"] select.bdb-fc option,
html[data-ui-theme="cyber"] select.bdb-fc optgroup,html[data-theme="cyber"] select.bdb-fc optgroup,
html[data-ui-theme="neon"] select.bdb-fc option,html[data-theme="neon"] select.bdb-fc option,
html[data-ui-theme="neon"] select.bdb-fc optgroup,html[data-theme="neon"] select.bdb-fc optgroup{background-color:#0f1e36;color:#f8fafc}
html[data-ui-theme="cyber"] .bdb-tabs,html[data-theme="cyber"] .bdb-tabs,
html[data-ui-theme="neon"] .bdb-tabs,html[data-theme="neon"] .bdb-tabs{background:rgba(15,28,48,.8);border-color:rgba(0,229,255,.24)}
html[data-ui-theme="cyber"] .bdb-tab,html[data-theme="cyber"] .bdb-tab,
html[data-ui-theme="neon"] .bdb-tab,html[data-theme="neon"] .bdb-tab{color:#cbd5e1}
html[data-ui-theme="cyber"] .bdb-tab:hover,html[data-theme="cyber"] .bdb-tab:hover,
html[data-ui-theme="neon"] .bdb-tab:hover,html[data-theme="neon"] .bdb-tab:hover{background:rgba(0,229,255,.12);color:#fff}
html[data-ui-theme="cyber"] .bdb-pill.ok,html[data-theme="cyber"] .bdb-pill.ok,
html[data-ui-theme="neon"] .bdb-pill.ok,html[data-theme="neon"] .bdb-pill.ok{background:rgba(16,185,129,.22);color:#6ee7b7}
html[data-ui-theme="cyber"] .bdb-pill.info,html[data-theme="cyber"] .bdb-pill.info,
html[data-ui-theme="neon"] .bdb-pill.info,html[data-theme="neon"] .bdb-pill.info{background:rgba(56,189,248,.2);color:#7dd3fc}
html[data-ui-theme="cyber"] .bdb-pill.warn,html[data-theme="cyber"] .bdb-pill.warn,
html[data-ui-theme="neon"] .bdb-pill.warn,html[data-theme="neon"] .bdb-pill.warn{background:rgba(245,158,11,.22);color:#fcd34d}
html[data-ui-theme="cyber"] .bdb-pill.muted,html[data-theme="cyber"] .bdb-pill.muted,
html[data-ui-theme="neon"] .bdb-pill.muted,html[data-theme="neon"] .bdb-pill.muted{background:rgba(148,163,184,.22);color:#cbd5e1}
html[data-ui-theme="cyber"] .bdb-alert.success,html[data-theme="cyber"] .bdb-alert.success,
html[data-ui-theme="neon"] .bdb-alert.success,html[data-theme="neon"] .bdb-alert.success{background:rgba(16,185,129,.18);color:#a7f3d0;border-color:rgba(16,185,129,.4)}
html[data-ui-theme="cyber"] .bdb-alert.error,html[data-theme="cyber"] .bdb-alert.error,
html[data-ui-theme="neon"] .bdb-alert.error,html[data-theme="neon"] .bdb-alert.error{background:rgba(244,63,94,.2);color:#fecdd3;border-color:rgba(244,63,94,.45)}
</style>

<main class="main-content">
<div class="bdb-wrap">

  <!-- HEADER & FILTER RINGKAS -->
  <div class="bdb-head">
    <div>
      <h1>🗄️ Database BOSP</h1>
      <p>Upload PDF ARKAS — kelola data <strong>RAPBS</strong> (BOSP, BOSKIN, dll), <strong>BKU</strong>, dan <strong>Rekening Penerima</strong> (Guru &amp; Toko).</p>
    </div>
    <form method="get" class="bdb-filters">
      <input type="hidden" name="tab" id="fltActiveTab" value="<?= bosp_h($activeTab); ?>">
      <select class="bdb-fc" name="tahun" onchange="this.form.submit()" style="width:98px;font-weight:700" aria-label="Tahun">
        <?php for ($y = (int)date('Y') + 1; $y >= 2023; $y--): ?>
          <option value="<?= $y; ?>" <?= $tahun === $y ? 'selected' : ''; ?>>TA <?= $y; ?></option>
        <?php endfor; ?>
      </select>
      <select class="bdb-fc" name="bulan" onchange="this.form.submit()" style="width:132px;font-weight:700" aria-label="Bulan">
        <option value="0" <?= $bulan === 0 ? 'selected' : ''; ?>>Semua Bulan</option>
        <?php for ($m = 1; $m <= 12; $m++): ?>
          <option value="<?= $m; ?>" <?= $bulan === $m ? 'selected' : ''; ?>><?= bosp_h(bosp_bulan_nama($m)); ?></option>
        <?php endfor; ?>
      </select>
      <select class="bdb-fc" name="sumber" onchange="this.form.submit()" style="width:162px;font-weight:700" aria-label="Sumber Dana">
        <option value="Semua" <?= $sumber === 'Semua' ? 'selected' : ''; ?>>Semua Sumber Dana</option>
        <?php foreach (bosp_sumber_options() as $sKey => $sLbl): ?>
          <option value="<?= bosp_h($sKey); ?>" <?= $sumber === $sKey ? 'selected' : ''; ?>><?= bosp_h($sLbl); ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <?php if ($pesan !== ''): ?>
    <div class="bdb-alert <?= $tipe === 'error' ? 'error' : 'success'; ?>"><?= bosp_h($pesan); ?></div>
  <?php endif; ?>

  <!-- KARTU RINGKASAN PER SUMBER DANA (KLIK UNTUK FILTER) -->
  <section class="bdb-grid4">
    <?php foreach ($srcBuckets as $sbKey => $sb):
        $isAct = ($sumber === $sbKey);
        $isZero = ($sb['rapbs'] <= 0 && $sb['keluar'] <= 0 && $sb['masuk'] <= 0);
        $hrefCard = '?' . http_build_query(['tahun' => $tahun, 'bulan' => $bulan, 'sumber' => $isAct ? 'Semua' : $sbKey, 'tab' => $activeTab]);
    ?>
      <a href="<?= bosp_h($hrefCard); ?>" class="bdb-stat <?= $isAct ? 'active' : ''; ?> <?= ($isZero && !$isAct) ? 'zero' : ''; ?>">
        <small><?= $sb['label']; ?><?= $isAct ? ' ✓' : ''; ?></small>
        <strong><?= bosp_h(bosp_rupiah($sb['rapbs'] > 0 ? $sb['rapbs'] : $sb['keluar'])); ?></strong>
        <span>RAPBS: <?= bosp_h(bosp_rupiah($sb['rapbs'])); ?> (<?= $sb['rapbs_cnt']; ?>) · BKU Keluar: <?= bosp_h(bosp_rupiah($sb['keluar'])); ?></span>
      </a>
    <?php endforeach; ?>
  </section>

  <!-- KOTAK UPLOAD PDF ARKAS (RAPBS / BKU OTOMATIS TERDETEKSI) -->
  <section class="bdb-card">
    <div class="bdb-upload-bar">
      <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px">
        <label class="bdb-file-btn">
          <span>⬆️ Upload PDF RAPBS / BKU ARKAS</span>
          <input type="file" id="inpPdfArkas" accept=".pdf,application/pdf">
        </label>
        <div>
          <strong style="font-size:13.5px;display:block">Pilih 1 file PDF hasil ekspor ARKAS</strong>
          <span id="lblPdfHint" style="font-size:12px;color:var(--play-muted,#64748b)">Otomatis mendeteksi RAPBS atau BKU dan memisahkan sumber dana (BOSP Reguler, BOSKIN, SiLPA, BOSDA, dll).</span>
        </div>
      </div>
    </div>
    <div id="pdfParseStatus" class="bdb-alert" style="display:none;margin-top:10px;margin-bottom:0"></div>
    <div id="pdfPreviewWrap" style="display:none;margin-top:12px;padding-top:12px;border-top:1px dashed var(--play-row-border,#cbd5e1)"></div>
  </section>

  <!-- KARTU UTAMA: 3 TAB DATABASE INTI + RIWAYAT PDF -->
  <section class="bdb-card">
    <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px">
      <div class="bdb-tabs" role="tablist">
        <button type="button" class="bdb-tab <?= $activeTab === 'rapbs' ? 'active' : ''; ?>" data-tab="rapbs">📋 RAPBS (<?= count($rapbsRows); ?>)</button>
        <button type="button" class="bdb-tab <?= $activeTab === 'bku' ? 'active' : ''; ?>" data-tab="bku">📒 BKU (<?= count($bkuRows); ?>)</button>
        <button type="button" class="bdb-tab <?= $activeTab === 'penerima' ? 'active' : ''; ?>" data-tab="penerima">🏦 Rekening Penerima (<?= count($penerimaRows); ?>)</button>
        <button type="button" class="bdb-tab <?= $activeTab === 'pdf' ? 'active' : ''; ?>" data-tab="pdf">📂 File PDF (<?= count($pdfRows); ?>)</button>
      </div>
    </div>

    <!-- ==================== TAB 1: RAPBS ==================== -->
    <div class="bdb-pane" id="pane-rapbs" style="<?= $activeTab === 'rapbs' ? '' : 'display:none;'; ?>">
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px">
        <input type="search" id="searchRapbs" class="bdb-fc" style="max-width:280px" placeholder="🔍 Cari uraian / kode rekening RAPBS...">
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <button type="button" class="bdb-btn muted sm" onclick="var b=document.getElementById('boxAddRapbs');b.style.display=b.style.display==='none'?'block':'none'">➕ Tambah RAPBS Manual</button>
          <form method="post" action="?<?= bosp_h($qsBase); ?>&amp;tab=rapbs" id="formBulkRapbs" style="margin:0">
            <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
            <input type="hidden" name="aksi" value="hapus_rapbs_massal">
            <input type="hidden" name="ids_csv" id="idsBulkRapbs" value="">
            <button type="submit" class="bdb-btn danger sm" id="btnBulkRapbs" style="display:none" onclick="return confirm('Hapus item RAPBS yang dicentang?')">🗑️ Hapus Terpilih (0)</button>
          </form>
        </div>
      </div>

      <form method="post" action="?<?= bosp_h($qsBase); ?>&amp;tab=rapbs" id="boxAddRapbs" class="bdb-box" style="display:none">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="tambah_rapbs_manual">
        <div class="bdb-grid-form" style="margin-bottom:10px">
          <div class="bdb-field">
            <label>Sumber Dana</label>
            <select class="bdb-fc" name="m_sumber">
              <?php foreach (bosp_sumber_options() as $sK => $sL): ?>
                <option value="<?= bosp_h($sK); ?>" <?= ($sumber !== 'Semua' && $sumber === $sK) ? 'selected' : ''; ?>><?= bosp_h($sL); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="bdb-field">
            <label>Bulan Anggaran</label>
            <select class="bdb-fc" name="m_bulan">
              <option value="0">Tahunan (1 Tahun)</option>
              <?php for ($m = 1; $m <= 12; $m++): ?>
                <option value="<?= $m; ?>" <?= $bulan === $m ? 'selected' : ''; ?>><?= bosp_h(bosp_bulan_nama($m)); ?></option>
              <?php endfor; ?>
            </select>
          </div>
          <div class="bdb-field"><label>Kode Rekening (Opsional)</label><input class="bdb-fc" name="m_kode_rekening" placeholder="5.1.02..."></div>
          <div class="bdb-field"><label>Uraian Belanja RAPBS *</label><input class="bdb-fc" name="m_uraian" required placeholder="Contoh: Kertas HVS A4"></div>
          <div class="bdb-field"><label>Volume &amp; Satuan</label>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px">
              <input class="bdb-fc" type="number" step="0.01" min="0.01" name="m_volume" value="1">
              <input class="bdb-fc" name="m_satuan" value="paket" placeholder="rim/pcs">
            </div>
          </div>
          <div class="bdb-field"><label>Jumlah Anggaran (Rp) *</label><input class="bdb-fc" type="number" min="1" name="m_anggaran" required placeholder="0"></div>
        </div>
        <button type="submit" class="bdb-btn save sm">💾 Simpan Item RAPBS</button>
      </form>

      <div class="bdb-tbl-wrap">
        <table class="bdb-tbl" id="tblRapbs">
          <thead>
            <tr>
              <th style="width:32px;text-align:center"><input type="checkbox" id="chkAllRapbs"></th>
              <th>Periode &amp; Sumber</th>
              <th>Uraian Anggaran RAPBS</th>
              <th>Vol / Harga</th>
              <th class="bdb-num">Anggaran (Rp)</th>
              <th style="width:45px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php $sumRapbsTbl = 0; foreach ($rapbsRows as $rp):
                $sumRapbsTbl += (int)$rp['anggaran'];
                $hayR = strtolower($rp['uraian'] . ' ' . $rp['kode_rekening'] . ' ' . $rp['nama_rekening'] . ' ' . $rp['nama_kegiatan'] . ' ' . $rp['sumber_dana']);
            ?>
              <tr data-search="<?= bosp_h($hayR); ?>">
                <td style="text-align:center"><input type="checkbox" class="chk-rapbs" value="<?= (int)$rp['id_rapbs']; ?>"></td>
                <td style="white-space:nowrap">
                  <span class="bdb-pill <?= bosp_sumber_badge_class((string)$rp['sumber_dana']); ?>"><?= bosp_h(bosp_sumber_short_label((string)$rp['sumber_dana'])); ?></span>
                  <div><small><?= bosp_h(bosp_rkas_bulan_label((int)$rp['bulan'])); ?></small></div>
                </td>
                <td>
                  <strong><?= bosp_h($rp['uraian']); ?></strong>
                  <?php if ($rp['kode_rekening'] !== '' || $rp['nama_kegiatan'] !== ''): ?>
                    <div><small style="opacity:.8"><?= bosp_h(trim($rp['kode_rekening'] . ($rp['nama_rekening'] ? ' · ' . $rp['nama_rekening'] : '') . ($rp['nama_kegiatan'] ? ' — ' . $rp['nama_kegiatan'] : ''))); ?></small></div>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap">
                  <?php if ((float)$rp['volume'] > 0 && ($rp['satuan'] !== '' || (float)$rp['volume'] != 1.0)): ?>
                    <?= bosp_h(rtrim(rtrim(number_format((float)$rp['volume'], 2, ',', '.'), '0'), ',') . ' ' . $rp['satuan']); ?>
                    <?php if ((int)$rp['harga_satuan'] > 0): ?><br><small>@ <?= bosp_h(bosp_rupiah($rp['harga_satuan'])); ?></small><?php endif; ?>
                  <?php else: ?>
                    <small style="opacity:.65">—</small>
                  <?php endif; ?>
                </td>
                <td class="bdb-num"><strong><?= bosp_h(bosp_rupiah($rp['anggaran'])); ?></strong></td>
                <td>
                  <form method="post" action="?<?= bosp_h($qsBase); ?>&amp;tab=rapbs" style="margin:0" onsubmit="return confirm('Hapus item RAPBS ini?')">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="hapus_rapbs">
                    <input type="hidden" name="id_rapbs" value="<?= (int)$rp['id_rapbs']; ?>">
                    <button type="submit" class="bdb-btn danger sm">✕</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$rapbsRows): ?>
              <tr><td colspan="6" style="text-align:center;padding:26px;opacity:.75">Belum ada data RAPBS pada filter ini. Upload PDF RAPBS ARKAS di kotak atas atau klik <strong>+ Tambah RAPBS Manual</strong>.</td></tr>
            <?php endif; ?>
          </tbody>
          <?php if ($rapbsRows): ?>
          <tfoot>
            <tr>
              <th colspan="4" style="text-align:right">Total RAPBS Ditampilkan:</th>
              <th class="bdb-num"><?= bosp_h(bosp_rupiah($sumRapbsTbl)); ?></th>
              <th></th>
            </tr>
          </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </div>

    <!-- ==================== TAB 2: BKU ==================== -->
    <div class="bdb-pane" id="pane-bku" style="<?= $activeTab === 'bku' ? '' : 'display:none;'; ?>">
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px">
        <input type="search" id="searchBku" class="bdb-fc" style="max-width:280px" placeholder="🔍 Cari uraian / bukti / nama penerima...">
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <button type="button" class="bdb-btn muted sm" onclick="var b=document.getElementById('boxAddBku');b.style.display=b.style.display==='none'?'block':'none'">➕ Tambah BKU Manual</button>
          <form method="post" action="?<?= bosp_h($qsBase); ?>&amp;tab=bku" id="formBulkBku" style="margin:0">
            <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
            <input type="hidden" name="aksi" value="hapus_bku_massal">
            <input type="hidden" name="ids_csv" id="idsBulkBku" value="">
            <button type="submit" class="bdb-btn danger sm" id="btnBulkBku" style="display:none" onclick="return confirm('Hapus transaksi BKU yang dicentang?')">🗑️ Hapus Terpilih (0)</button>
          </form>
        </div>
      </div>

      <form method="post" action="?<?= bosp_h($qsBase); ?>&amp;tab=bku" id="boxAddBku" class="bdb-box" style="display:none">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="tambah_bku_manual">
        <div class="bdb-grid-form" style="margin-bottom:10px">
          <div class="bdb-field"><label>Tanggal *</label><input class="bdb-fc" type="date" name="b_tanggal" value="<?= date('Y-m-d'); ?>" required></div>
          <div class="bdb-field">
            <label>Sumber Dana</label>
            <select class="bdb-fc" name="b_sumber">
              <?php foreach (bosp_sumber_options() as $sK => $sL): ?>
                <option value="<?= bosp_h($sK); ?>" <?= ($sumber !== 'Semua' && $sumber === $sK) ? 'selected' : ''; ?>><?= bosp_h($sL); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="bdb-field">
            <label>Jenis Transaksi</label>
            <select class="bdb-fc" name="b_jenis">
              <option value="keluar">Pengeluaran / Belanja</option>
              <option value="masuk">Penerimaan / Dana Masuk</option>
            </select>
          </div>
          <div class="bdb-field"><label>No. Bukti</label><input class="bdb-fc" name="b_no_bukti" placeholder="Mis: BNU01"></div>
          <div class="bdb-field"><label>Uraian Transaksi *</label><input class="bdb-fc" name="b_uraian" required placeholder="Contoh: Honor Ekskul / Belanja ATK"></div>
          <div class="bdb-field"><label>Nominal (Rp) *</label><input class="bdb-fc" type="number" min="1" name="b_nominal" required placeholder="0"></div>
          <div class="bdb-field">
            <label>Rekening Penerima (Guru / Toko)</label>
            <select class="bdb-fc" name="b_id_penerima">
              <option value="0">-- Pilih Nama Guru / Toko --</option>
              <?php if ($penerimaGuru): ?>
                <optgroup label="👩‍🏫 Guru / PTK Sekolah (<?= count($penerimaGuru); ?>)">
                  <?php foreach ($penerimaGuru as $pg): ?>
                    <option value="<?= (int)$pg['id_penerima']; ?>"><?= bosp_h($pg['nama_penerima'] . ($pg['no_rekening'] !== '' ? ' · ' . $pg['no_rekening'] : '')); ?></option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endif; ?>
              <?php if ($penerimaToko): ?>
                <optgroup label="🏪 Toko / VA SIPLah / Jasa (<?= count($penerimaToko); ?>)">
                  <?php foreach ($penerimaToko as $pt): ?>
                    <option value="<?= (int)$pt['id_penerima']; ?>"><?= bosp_h($pt['nama_penerima'] . ($pt['no_rekening'] !== '' ? ' · ' . $pt['no_rekening'] : '')); ?></option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endif; ?>
            </select>
          </div>
        </div>
        <button type="submit" class="bdb-btn save sm">💾 Simpan Transaksi BKU</button>
      </form>

      <div class="bdb-tbl-wrap">
        <table class="bdb-tbl" id="tblBku">
          <thead>
            <tr>
              <th style="width:32px;text-align:center"><input type="checkbox" id="chkAllBku"></th>
              <th>Tanggal &amp; Bukti</th>
              <th>Sumber</th>
              <th>Uraian BKU</th>
              <th class="bdb-num">Penerimaan</th>
              <th class="bdb-num">Pengeluaran</th>
              <th style="min-width:230px">Rekening Penerima (Guru / Toko)</th>
              <th style="width:45px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php $totBkuIn = 0; $totBkuOut = 0; foreach ($bkuRows as $bk):
                $isMasuk = ($bk['jenis_mutasi'] === 'masuk');
                $totBkuIn += (int)$bk['penerimaan'];
                $totBkuOut += (int)$bk['pengeluaran'];
                $curPenId = (int)($bk['id_penerima'] ?? 0);
                $hayB = strtolower($bk['no_bukti'] . ' ' . $bk['tanggal'] . ' ' . $bk['uraian'] . ' ' . $bk['sumber_dana'] . ' ' . $bk['penerima_nama']);
            ?>
              <tr data-search="<?= bosp_h($hayB); ?>">
                <td style="text-align:center"><input type="checkbox" class="chk-bku" value="<?= (int)$bk['id_bku']; ?>"></td>
                <td style="white-space:nowrap"><strong><?= bosp_h($bk['no_bukti'] ?: '—'); ?></strong><br><small><?= bosp_h($bk['tanggal']); ?></small></td>
                <td style="white-space:nowrap">
                  <span class="bdb-pill <?= bosp_sumber_badge_class((string)$bk['sumber_dana']); ?>"><?= bosp_h(bosp_sumber_short_label((string)$bk['sumber_dana'])); ?></span>
                </td>
                <td>
                  <strong><?= bosp_h($bk['uraian']); ?></strong>
                  <?php if ($bk['kode_rekening'] !== ''): ?><div><small style="opacity:.75"><?= bosp_h($bk['kode_rekening']); ?></small></div><?php endif; ?>
                </td>
                <td class="bdb-num"><?= (int)$bk['penerimaan'] > 0 ? ('<span style="color:#10b981;font-weight:700">' . bosp_h(bosp_rupiah($bk['penerimaan'])) . '</span>') : '<small style="opacity:.5">—</small>'; ?></td>
                <td class="bdb-num"><?= (int)$bk['pengeluaran'] > 0 ? ('<strong>' . bosp_h(bosp_rupiah($bk['pengeluaran'])) . '</strong>') : '<small style="opacity:.5">—</small>'; ?></td>
                <td>
                  <?php if ($isMasuk): ?>
                    <span class="bdb-pill ok">Dana Masuk</span>
                  <?php else: ?>
                    <select class="bdb-fc sm bku-penerima-sel" data-id-bku="<?= (int)$bk['id_bku']; ?>" aria-label="Pilih Guru atau Toko Penerima">
                      <option value="0">-- 👩‍🏫 Pilih Guru / 🏪 Toko --</option>
                      <?php if ($penerimaGuru): ?>
                        <optgroup label="👩‍🏫 Guru / PTK Sekolah">
                          <?php foreach ($penerimaGuru as $pg): ?>
                            <option value="<?= (int)$pg['id_penerima']; ?>" <?= $curPenId === (int)$pg['id_penerima'] ? 'selected' : ''; ?>>
                              <?= bosp_h($pg['nama_penerima'] . ($pg['no_rekening'] !== '' ? ' (' . $pg['no_rekening'] . ')' : '')); ?>
                            </option>
                          <?php endforeach; ?>
                        </optgroup>
                      <?php endif; ?>
                      <?php if ($penerimaToko): ?>
                        <optgroup label="🏪 Toko / VA SIPLah / Jasa">
                          <?php foreach ($penerimaToko as $pt): ?>
                            <option value="<?= (int)$pt['id_penerima']; ?>" <?= $curPenId === (int)$pt['id_penerima'] ? 'selected' : ''; ?>>
                              <?= bosp_h($pt['nama_penerima'] . ($pt['no_rekening'] !== '' ? ' (' . $pt['no_rekening'] . ')' : '')); ?>
                            </option>
                          <?php endforeach; ?>
                        </optgroup>
                      <?php endif; ?>
                    </select>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="post" action="?<?= bosp_h($qsBase); ?>&amp;tab=bku" style="margin:0" onsubmit="return confirm('Hapus baris BKU ini?')">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="hapus_bku">
                    <input type="hidden" name="id_bku" value="<?= (int)$bk['id_bku']; ?>">
                    <button type="submit" class="bdb-btn danger sm">✕</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$bkuRows): ?>
              <tr><td colspan="8" style="text-align:center;padding:26px;opacity:.75">Belum ada transaksi BKU pada filter ini. Upload PDF BKU ARKAS di kotak atas atau klik <strong>+ Tambah BKU Manual</strong>.</td></tr>
            <?php endif; ?>
          </tbody>
          <?php if ($bkuRows): ?>
          <tfoot>
            <tr>
              <th colspan="4" style="text-align:right">Total BKU Ditampilkan:</th>
              <th class="bdb-num"><?= bosp_h(bosp_rupiah($totBkuIn)); ?></th>
              <th class="bdb-num"><?= bosp_h(bosp_rupiah($totBkuOut)); ?></th>
              <th colspan="2"></th>
            </tr>
          </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </div>

    <!-- ==================== TAB 3: REKENING PENERIMA ==================== -->
    <div class="bdb-pane" id="pane-penerima" style="<?= $activeTab === 'penerima' ? '' : 'display:none;'; ?>">
      <!-- Form Tambah / Edit Rekening Penerima dengan Dropdown Langsung Nama Guru Sekolah -->
      <form method="post" action="?<?= bosp_h($qsBase); ?>&amp;tab=penerima" class="bdb-box" id="formPenerima">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="simpan_penerima">
        <input type="hidden" name="id_penerima" id="penId" value="0">
        <input type="hidden" name="id_guru" id="penIdGuru" value="0">

        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px">
          <strong id="penFormTitle" style="font-size:14px">➕ Tambah / Lengkapi Rekening Penerima (Guru Sekolah atau Toko / VA)</strong>
          <button type="button" class="bdb-btn muted sm" id="btnResetPenForm" style="display:none">✕ Batal Edit</button>
        </div>

        <div class="bdb-grid-form" style="margin-bottom:10px">
          <div class="bdb-field">
            <label>👩‍🏫 Ambil Cepat dari Data Guru Sekolah (<?= count($guruMaster); ?> Guru)</label>
            <select class="bdb-fc" id="selGuruMasterPick">
              <option value="">-- Pilih Nama Guru Sekolah (Isi Otomatis) --</option>
              <?php foreach ($guruMaster as $gm): ?>
                <option value="<?= (int)$gm['id_guru']; ?>"
                        data-nama="<?= bosp_h($gm['nama']); ?>"
                        data-nip="<?= bosp_h($gm['nip']); ?>"
                        data-jab="<?= bosp_h($gm['jabatan']); ?>"
                        data-hp="<?= bosp_h($gm['no_hp']); ?>"
                        data-alamat="<?= bosp_h($gm['alamat']); ?>">
                  <?= bosp_h($gm['nama'] . ($gm['jabatan'] ? ' — ' . $gm['jabatan'] : '')); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="bdb-field">
            <label>Kategori Penerima</label>
            <select class="bdb-fc" name="kategori" id="penKategori">
              <option value="guru">👩‍🏫 Guru / PTK Sekolah</option>
              <option value="toko">🏪 Toko / Penyedia / SIPLah</option>
              <option value="jasa">🛠️ Jasa / Narasumber / Lainnya</option>
            </select>
          </div>
          <div class="bdb-field"><label>Nama Guru / Toko Penerima *</label><input class="bdb-fc" name="nama_penerima" id="penNama" required placeholder="Nama lengkap guru atau toko"></div>
          <div class="bdb-field">
            <label>Jenis Rekening</label>
            <select class="bdb-fc" name="jenis_rekening" id="penJenisRek">
              <option value="Rekening Bank">Rekening Bank</option>
              <option value="VA SIPLah">Virtual Account (VA SIPLah)</option>
            </select>
          </div>
        </div>

        <div class="bdb-grid-form" style="margin-bottom:10px">
          <div class="bdb-field"><label>Nama Bank</label><input class="bdb-fc" name="nama_bank" id="penBank" value="Bank BJB"></div>
          <div class="bdb-field"><label>Nomor Rekening / Nomor VA</label><input class="bdb-fc" name="no_rekening" id="penNoRek" placeholder="Contoh: 0149890165100"></div>
          <div class="bdb-field"><label>Atas Nama Rekening</label><input class="bdb-fc" name="atas_nama" id="penAtasNama" placeholder="Otomatis sama dengan nama penerima"></div>
          <div class="bdb-field"><label>NIP / Jabatan (Khusus Guru)</label>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px">
              <input class="bdb-fc" name="nip" id="penNip" placeholder="NIP">
              <input class="bdb-fc" name="jabatan" id="penJab" placeholder="Jabatan">
            </div>
          </div>
          <div class="bdb-field"><label>No. HP (Opsional)</label><input class="bdb-fc" name="no_hp" id="penHp" placeholder="08..."></div>
          <div class="bdb-field"><label>Alamat (Opsional)</label><input class="bdb-fc" name="alamat" id="penAlamat" placeholder="Alamat..."></div>
        </div>

        <button type="submit" class="bdb-btn save" id="btnSubmitPen">💾 Simpan Rekening Penerima</button>
      </form>

      <!-- Baris Filter Kategori & Pencarian Rekening -->
      <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px">
        <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
          <button type="button" class="bdb-btn sm pen-kat-btn" data-kat="all">Semua (<?= count($penerimaRows); ?>)</button>
          <button type="button" class="bdb-btn muted sm pen-kat-btn" data-kat="guru">👩‍🏫 Guru / PTK (<?= count($penerimaGuru); ?>)</button>
          <button type="button" class="bdb-btn muted sm pen-kat-btn" data-kat="non-guru">🏪 Toko / VA / Jasa (<?= count($penerimaToko); ?>)</button>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
          <input type="search" id="searchPenerima" class="bdb-fc" style="width:240px" placeholder="🔍 Cari nama guru / toko / no rek...">
          <form method="post" action="?<?= bosp_h($qsBase); ?>&amp;tab=penerima" style="margin:0">
            <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
            <input type="hidden" name="aksi" value="sinkron_guru_penerima">
            <button type="submit" class="bdb-btn muted sm" title="Tarik ulang guru baru dari menu Master Data Guru">🔄 Sinkron Data Guru</button>
          </form>
        </div>
      </div>

      <div class="bdb-tbl-wrap">
        <table class="bdb-tbl" id="tblPenerima">
          <thead>
            <tr>
              <th>Kategori</th>
              <th>Nama Guru / Toko Penerima</th>
              <th>Bank &amp; Jenis</th>
              <th>No. Rekening / VA</th>
              <th>Atas Nama</th>
              <th style="width:110px">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($penerimaRows as $pr):
                $isGuru = ($pr['kategori'] === 'guru');
                $hayP = strtolower($pr['nama_penerima'] . ' ' . $pr['no_rekening'] . ' ' . $pr['atas_nama'] . ' ' . $pr['nip'] . ' ' . $pr['jabatan']);
                $editPayload = json_encode([
                    'id_penerima'    => (int)$pr['id_penerima'],
                    'id_guru'        => (int)($pr['id_guru'] ?? 0),
                    'kategori'       => (string)$pr['kategori'],
                    'nama_penerima'  => (string)$pr['nama_penerima'],
                    'nip'            => (string)$pr['nip'],
                    'jabatan'        => (string)$pr['jabatan'],
                    'jenis_rekening' => (string)$pr['jenis_rekening'],
                    'nama_bank'      => (string)$pr['nama_bank'],
                    'no_rekening'    => (string)$pr['no_rekening'],
                    'atas_nama'      => (string)$pr['atas_nama'],
                    'no_hp'          => (string)$pr['no_hp'],
                    'alamat'         => (string)$pr['alamat'],
                ], JSON_UNESCAPED_UNICODE);
            ?>
              <tr data-kat="<?= $isGuru ? 'guru' : 'non-guru'; ?>" data-search="<?= bosp_h($hayP); ?>">
                <td style="white-space:nowrap">
                  <span class="bdb-pill <?= $isGuru ? 'info' : 'ok'; ?>"><?= $isGuru ? '👩‍🏫 Guru / PTK' : ($pr['kategori'] === 'toko' ? '🏪 Toko / VA' : '🛠️ Jasa'); ?></span>
                </td>
                <td>
                  <strong><?= bosp_h($pr['nama_penerima']); ?></strong>
                  <?php if ($isGuru && ($pr['jabatan'] !== '' || $pr['nip'] !== '')): ?>
                    <div><small style="opacity:.8"><?= bosp_h(trim($pr['jabatan'] . ($pr['nip'] !== '' ? ' · NIP ' . $pr['nip'] : ''))); ?></small></div>
                  <?php elseif (!$isGuru && $pr['alamat'] !== ''): ?>
                    <div><small style="opacity:.75"><?= bosp_h(mb_strimwidth($pr['alamat'], 0, 65, '…')); ?></small></div>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap">
                  <strong><?= bosp_h($pr['nama_bank'] ?: 'Bank BJB'); ?></strong><br>
                  <small><?= bosp_h($pr['jenis_rekening']); ?></small>
                </td>
                <td style="font-family:monospace;font-size:13px;font-weight:700">
                  <?= $pr['no_rekening'] !== '' ? bosp_h($pr['no_rekening']) : '<span class="bdb-pill warn">Belum diisi</span>'; ?>
                </td>
                <td><?= bosp_h($pr['atas_nama'] ?: $pr['nama_penerima']); ?></td>
                <td style="white-space:nowrap">
                  <div style="display:inline-flex;gap:5px">
                    <button type="button" class="bdb-btn muted sm btn-edit-pen" data-pen="<?= bosp_h($editPayload); ?>">✏️ Edit</button>
                    <form method="post" action="?<?= bosp_h($qsBase); ?>&amp;tab=penerima" style="margin:0" onsubmit="return confirm('Hapus rekening penerima ini?')">
                      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                      <input type="hidden" name="aksi" value="hapus_penerima">
                      <input type="hidden" name="id_penerima" value="<?= (int)$pr['id_penerima']; ?>">
                      <button type="submit" class="bdb-btn danger sm">✕</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ==================== TAB 4: RIWAYAT FILE PDF ==================== -->
    <div class="bdb-pane" id="pane-pdf" style="<?= $activeTab === 'pdf' ? '' : 'display:none;'; ?>">
      <div class="bdb-tbl-wrap">
        <table class="bdb-tbl">
          <thead>
            <tr>
              <th>Waktu Upload</th>
              <th>Jenis</th>
              <th>Sumber Dana &amp; Periode</th>
              <th>Nama File PDF</th>
              <th class="bdb-num">Baris &amp; Total</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pdfRows as $pf): ?>
              <tr>
                <td style="white-space:nowrap"><small><?= bosp_h($pf['created_at']); ?></small></td>
                <td><span class="bdb-pill <?= $pf['jenis_dokumen'] === 'RAPBS' ? 'info' : 'ok'; ?>"><?= bosp_h($pf['jenis_dokumen']); ?></span></td>
                <td style="white-space:nowrap">
                  <strong><?= bosp_h(bosp_sumber_short_label((string)$pf['sumber_dana'])); ?></strong><br>
                  <small>TA <?= (int)$pf['tahun']; ?> · <?= bosp_h(bosp_rkas_bulan_label((int)$pf['bulan'])); ?></small>
                </td>
                <td><strong><?= bosp_h($pf['nama_file']); ?></strong></td>
                <td class="bdb-num">
                  <strong><?= bosp_h(bosp_rupiah($pf['total_nominal'])); ?></strong><br>
                  <small><?= (int)$pf['jumlah_baris']; ?> baris</small>
                </td>
                <td style="white-space:nowrap">
                  <div style="display:inline-flex;gap:6px">
                    <?php if ($pf['file_tersimpan'] !== ''): ?>
                      <a class="bdb-btn muted sm" href="?unduh_pdf=<?= (int)$pf['id_upload']; ?>" target="_blank" rel="noopener">📄 Buka PDF</a>
                    <?php endif; ?>
                    <form method="post" action="?<?= bosp_h($qsBase); ?>&amp;tab=pdf" style="margin:0" onsubmit="return confirm('Hapus file PDF ini beserta seluruh baris RAPBS/BKU hasil upload file ini?')">
                      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                      <input type="hidden" name="aksi" value="hapus_upload_pdf">
                      <input type="hidden" name="id_upload" value="<?= (int)$pf['id_upload']; ?>">
                      <button type="submit" class="bdb-btn danger sm">🗑️ Hapus Data</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$pdfRows): ?>
              <tr><td colspan="6" style="text-align:center;padding:26px;opacity:.75">Belum ada riwayat upload file PDF pada TA <?= $tahun; ?>.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  </section>
</div>
</main>

<script>
(function () {
    var CSRF = <?= json_encode(bosp_csrf_token(), JSON_UNESCAPED_UNICODE); ?>;
    var QS_BASE = <?= json_encode($qsBase, JSON_UNESCAPED_UNICODE); ?>;
    var DEFAULT_SUMBER = <?= json_encode($sumber !== 'Semua' ? $sumber : 'BOSP Reguler', JSON_UNESCAPED_UNICODE); ?>;
    var esc = function (s) {
        return String(s || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    };
    var fmtRp = function (n) {
        var v = parseInt(n || 0, 10) || 0;
        return (v < 0 ? '-Rp ' : 'Rp ') + Math.abs(v).toLocaleString('id-ID');
    };
    var bulanNama = function (b) {
        var m = ['Tahunan (1 Tahun)', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        return m[parseInt(b || 0, 10)] || 'Tahunan (1 Tahun)';
    };

    // 1. Navigasi Tab Tanpa Reload
    document.querySelectorAll('.bdb-tab').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var t = this.getAttribute('data-tab');
            document.querySelectorAll('.bdb-tab').forEach(function (b) { b.classList.toggle('active', b === btn); });
            document.querySelectorAll('.bdb-pane').forEach(function (p) { p.style.display = (p.id === 'pane-' + t) ? '' : 'none'; });
            var fltTab = document.getElementById('fltActiveTab');
            if (fltTab) fltTab.value = t;
        });
    });

    // 2. Pencarian Cepat & Bulk Checkbox untuk RAPBS & BKU
    function bindSearch(inpId, tblSel) {
        document.getElementById(inpId)?.addEventListener('input', function () {
            var q = this.value.trim().toLowerCase();
            document.querySelectorAll(tblSel + ' tbody tr[data-search]').forEach(function (tr) {
                tr.style.display = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }
    bindSearch('searchRapbs', '#tblRapbs');
    bindSearch('searchBku', '#tblBku');

    function bindBulkCheck(allId, rowCls, btnId, csvId) {
        var chkAll = document.getElementById(allId);
        var btn = document.getElementById(btnId);
        var csv = document.getElementById(csvId);
        if (!btn || !csv) return;
        function sync() {
            var boxes = Array.prototype.slice.call(document.querySelectorAll(rowCls));
            var sel = boxes.filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
            csv.value = sel.join(',');
            btn.style.display = sel.length > 0 ? '' : 'none';
            btn.textContent = '🗑️ Hapus Terpilih (' + sel.length + ')';
        }
        chkAll?.addEventListener('change', function () {
            var on = chkAll.checked;
            document.querySelectorAll(rowCls).forEach(function (c) {
                var tr = c.closest('tr');
                if (!tr || tr.style.display !== 'none') c.checked = on;
            });
            sync();
        });
        document.querySelectorAll(rowCls).forEach(function (c) { c.addEventListener('change', sync); });
    }
    bindBulkCheck('chkAllRapbs', '.chk-rapbs', 'btnBulkRapbs', 'idsBulkRapbs');
    bindBulkCheck('chkAllBku', '.chk-bku', 'btnBulkBku', 'idsBulkBku');

    // 3. Simpan Otomatis Pilihan Rekening Penerima (Guru / Toko) di Tabel BKU
    document.querySelectorAll('.bku-penerima-sel').forEach(function (sel) {
        sel.addEventListener('change', function () {
            var el = this;
            var fd = new FormData();
            fd.append('csrf_token', CSRF);
            fd.append('id_bku', el.getAttribute('data-id-bku') || '0');
            fd.append('id_penerima', el.value || '0');
            el.style.borderColor = '#38bdf8';
            fetch('?ajax=set_bku_penerima', { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    el.style.borderColor = (j && j.ok) ? '#10b981' : '#ef4444';
                    setTimeout(function () { el.style.borderColor = ''; }, 1400);
                })
                .catch(function () { el.style.borderColor = '#ef4444'; });
        });
    });

    // 4. Form Rekening Penerima: Pilih Guru Otomatis + Filter Kategori + Edit
    var selGuru = document.getElementById('selGuruMasterPick');
    selGuru?.addEventListener('change', function () {
        var opt = this.options[this.selectedIndex];
        if (!opt || !this.value) return;
        document.getElementById('penIdGuru').value = this.value;
        document.getElementById('penKategori').value = 'guru';
        document.getElementById('penJenisRek').value = 'Rekening Bank';
        var nm = opt.getAttribute('data-nama') || '';
        document.getElementById('penNama').value = nm;
        document.getElementById('penAtasNama').value = nm;
        document.getElementById('penNip').value = opt.getAttribute('data-nip') || '';
        document.getElementById('penJab').value = opt.getAttribute('data-jab') || '';
        document.getElementById('penHp').value = opt.getAttribute('data-hp') || '';
        document.getElementById('penAlamat').value = opt.getAttribute('data-alamat') || '';
        document.getElementById('penNoRek').focus();
    });

    var btnResetPen = document.getElementById('btnResetPenForm');
    function resetPenForm() {
        document.getElementById('penId').value = '0';
        document.getElementById('penIdGuru').value = '0';
        if (selGuru) selGuru.value = '';
        document.getElementById('penKategori').value = 'guru';
        document.getElementById('penNama').value = '';
        document.getElementById('penJenisRek').value = 'Rekening Bank';
        document.getElementById('penBank').value = 'Bank BJB';
        document.getElementById('penNoRek').value = '';
        document.getElementById('penAtasNama').value = '';
        document.getElementById('penNip').value = '';
        document.getElementById('penJab').value = '';
        document.getElementById('penHp').value = '';
        document.getElementById('penAlamat').value = '';
        document.getElementById('penFormTitle').textContent = '➕ Tambah / Lengkapi Rekening Penerima (Guru Sekolah atau Toko / VA)';
        document.getElementById('btnSubmitPen').textContent = '💾 Simpan Rekening Penerima';
        if (btnResetPen) btnResetPen.style.display = 'none';
    }
    btnResetPen?.addEventListener('click', resetPenForm);

    document.querySelectorAll('.btn-edit-pen').forEach(function (btn) {
        btn.addEventListener('click', function () {
            try {
                var d = JSON.parse(this.getAttribute('data-pen') || '{}');
                document.getElementById('penId').value = d.id_penerima || 0;
                document.getElementById('penIdGuru').value = d.id_guru || 0;
                if (selGuru) selGuru.value = d.id_guru > 0 ? String(d.id_guru) : '';
                document.getElementById('penKategori').value = d.kategori || 'guru';
                document.getElementById('penNama').value = d.nama_penerima || '';
                document.getElementById('penJenisRek').value = d.jenis_rekening || 'Rekening Bank';
                document.getElementById('penBank').value = d.nama_bank || 'Bank BJB';
                document.getElementById('penNoRek').value = d.no_rekening || '';
                document.getElementById('penAtasNama').value = d.atas_nama || '';
                document.getElementById('penNip').value = d.nip || '';
                document.getElementById('penJab').value = d.jabatan || '';
                document.getElementById('penHp').value = d.no_hp || '';
                document.getElementById('penAlamat').value = d.alamat || '';
                document.getElementById('penFormTitle').textContent = '✏️ Edit Rekening: ' + (d.nama_penerima || '');
                document.getElementById('btnSubmitPen').textContent = '💾 Simpan Perubahan Rekening';
                if (btnResetPen) btnResetPen.style.display = '';
                document.getElementById('formPenerima')?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                document.getElementById('penNoRek').focus();
            } catch (_e) {}
        });
    });

    var activePenKat = 'all';
    function filterPenerimaTable() {
        var q = (document.getElementById('searchPenerima')?.value || '').trim().toLowerCase();
        document.querySelectorAll('#tblPenerima tbody tr[data-kat]').forEach(function (tr) {
            var kMatch = (activePenKat === 'all' || tr.getAttribute('data-kat') === activePenKat);
            var qMatch = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1);
            tr.style.display = (kMatch && qMatch) ? '' : 'none';
        });
    }
    document.getElementById('searchPenerima')?.addEventListener('input', filterPenerimaTable);
    document.querySelectorAll('.pen-kat-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            activePenKat = this.getAttribute('data-kat') || 'all';
            document.querySelectorAll('.pen-kat-btn').forEach(function (b) {
                b.classList.toggle('muted', b !== btn);
            });
            filterPenerimaTable();
        });
    });

    // 5. Pembaca PDF ARKAS (PDF.js di Browser + Fallback PHP) & Simpan Beserta File PDF Asli
    function ensurePdfJs() {
        if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
        return new Promise(function (resolve, reject) {
            var sc = document.createElement('script');
            sc.src = '/absensi_sd/assets/js/pdf.min.js';
            sc.onload = function () { window.pdfjsLib ? resolve(window.pdfjsLib) : reject(new Error('PDF.js gagal dimuat')); };
            sc.onerror = function () { reject(new Error('Gagal memuat pdf.min.js')); };
            document.head.appendChild(sc);
        });
    }

    async function extractPdfPages(file) {
        await ensurePdfJs();
        pdfjsLib.GlobalWorkerOptions.workerSrc = '/absensi_sd/assets/js/pdf.worker.min.js';
        var ab = await file.arrayBuffer();
        var pdf = await pdfjsLib.getDocument({ data: new Uint8Array(ab) }).promise;
        var pages = [];
        for (var p = 1; p <= pdf.numPages; p++) {
            var page = await pdf.getPage(p);
            var vp = page.getViewport({ scale: 1.0 });
            var tc = await page.getTextContent();
            var items = [];
            (tc.items || []).forEach(function (it) {
                var s = String(it.str || '').replace(/\s+/g, ' ').trim();
                if (!s) return;
                var tr = pdfjsLib.Util.transform(vp.transform, it.transform);
                items.push({ x: Math.round(tr[4] * 10) / 10, y: Math.round((vp.height - tr[5]) * 10) / 10, t: s });
            });
            items.sort(function (a, b) { return Math.abs(b.y - a.y) > 2.2 ? (b.y - a.y) : (a.x - b.x); });
            var rows = [];
            items.forEach(function (it) {
                for (var i = 0; i < rows.length; i++) {
                    if (Math.abs(rows[i].y - it.y) <= 2.4) { rows[i].cells.push(it); return; }
                }
                rows.push({ y: it.y, cells: [it] });
            });
            pages.push(rows);
        }
        return pages;
    }

    function sumberOptionsHtml(detected, allowAuto) {
        var norm = String(detected || '').toLowerCase();
        var cur = DEFAULT_SUMBER;
        if (norm.indexOf('kinerja') !== -1 || norm.indexOf('boskin') !== -1) cur = 'BOSP Kinerja';
        else if (norm.indexOf('silpa') !== -1) cur = 'SiLPA';
        else if (norm.indexOf('daerah') !== -1 || norm.indexOf('bosda') !== -1) cur = 'BOSP Daerah';
        else if (norm.indexOf('reguler') !== -1) cur = 'BOSP Reguler';

        var opts = allowAuto ? '<option value="AUTO">Otomatis Sesuai Kolom PDF (' + esc(detected || cur) + ')</option>' : '';
        var list = [
            ['BOSP Reguler', 'BOSP Reguler'],
            ['BOSP Kinerja', 'BOSKIN (BOSP Kinerja)'],
            ['SiLPA', 'SiLPA'],
            ['BOSP Daerah', 'BOSDA (Daerah)'],
            ['Lainnya', 'Sumber Lainnya']
        ];
        list.forEach(function (pair) {
            var sel = (!allowAuto && cur === pair[0]) ? ' selected' : '';
            opts += '<option value="' + esc(pair[0]) + '"' + sel + '>' + esc(pair[1]) + '</option>';
        });
        return opts;
    }

    var lastPickedFile = null;
    function attachPickedPdfToForm(formEl) {
        if (!lastPickedFile || !formEl) return;
        try {
            var dt = new DataTransfer();
            dt.items.add(lastPickedFile);
            var fInp = formEl.querySelector('input[name="saved_pdf_file"]');
            if (fInp) fInp.files = dt.files;
        } catch (_e) {}
    }

    var stBox = document.getElementById('pdfParseStatus');
    var pvBox = document.getElementById('pdfPreviewWrap');

    function showStatus(msg, isErr) {
        stBox.style.display = 'block';
        stBox.className = 'bdb-alert ' + (isErr ? 'error' : 'success');
        stBox.innerHTML = msg;
    }

    document.getElementById('inpPdfArkas')?.addEventListener('change', async function () {
        var f = this.files && this.files[0];
        if (!f) return;
        lastPickedFile = f;
        document.getElementById('lblPdfHint').textContent = 'File dipilih: ' + f.name;
        pvBox.style.display = 'none';
        showStatus('⏳ Membaca isi PDF <strong>' + esc(f.name) + '</strong>...', false);

        var json = null;
        try {
            var pages = await extractPdfPages(f);
            if (pages && pages.some(function (p) { return p.length > 0; })) {
                var fd = new FormData();
                fd.append('csrf_token', CSRF);
                fd.append('parse_mode', 'pages');
                fd.append('pages_json', JSON.stringify(pages));
                var r = await fetch('?ajax=parse_pdf&' + QS_BASE, { method: 'POST', body: fd });
                json = await r.json();
            }
        } catch (_e) {}

        if (!json || !json.ok) {
            try {
                var fd2 = new FormData();
                fd2.append('csrf_token', CSRF);
                fd2.append('parse_mode', 'pdf');
                fd2.append('pdf_file', f);
                var r2 = await fetch('?ajax=parse_pdf&' + QS_BASE, { method: 'POST', body: fd2 });
                json = await r2.json();
            } catch (err) {
                showStatus('❌ Gagal membaca PDF: ' + esc(err.message || ''), true);
                return;
            }
        }

        if (!json || !json.ok) {
            showStatus('❌ ' + esc((json && json.error) || 'Isi PDF tidak dikenali sebagai RAPBS atau BKU ARKAS.'), true);
            return;
        }

        stBox.style.display = 'none';
        pvBox.style.display = 'block';

        if (json.doc_type === 'bku') {
            var rows = (json.rows || []).filter(function (rw) {
                return (rw.jenis_trx === 'terima' || rw.jenis_trx === 'belanja') && (parseInt(rw.nominal || 0, 10) > 0);
            });
            var cleanRows = rows.map(function (rw) {
                return {
                    jenis: rw.jenis_trx,
                    tanggal: rw.tanggal,
                    no_bukti: rw.no_bukti || '',
                    kode_kegiatan: rw.kode_kegiatan || '',
                    kode_rekening: rw.kode_rekening || '',
                    uraian: rw.uraian || '',
                    nominal: parseInt(rw.nominal || 0, 10) || 0,
                    saldo: parseInt(rw.saldo || 0, 10) || 0,
                    is_siplah: !!rw.is_siplah,
                    ppn: parseInt(rw.ppn || 0, 10) || 0,
                    pph_jenis: rw.pph_jenis || '',
                    pph_nilai: parseInt(rw.pph_nilai || 0, 10) || 0
                };
            });
            var metaB = json.meta || {};
            var previewRowsB = cleanRows.slice(0, 8).map(function (rw) {
                return '<tr><td>' + esc(rw.tanggal) + '</td><td>' + esc(rw.no_bukti || '—') + '</td><td>' + esc(rw.uraian) + '</td><td class="bdb-num">' + (rw.jenis === 'terima' ? fmtRp(rw.nominal) : '—') + '</td><td class="bdb-num"><strong>' + (rw.jenis === 'belanja' ? fmtRp(rw.nominal) : '—') + '</strong></td></tr>';
            }).join('');

            pvBox.innerHTML =
                '<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px">'
                + '  <span class="bdb-pill ok">📒 Terdeteksi: PDF BKU ARKAS</span>'
                + '  <span class="bdb-pill info">' + cleanRows.length + ' transaksi · Pengeluaran ' + fmtRp(metaB.total_parsed_pengeluaran || 0) + '</span>'
                + '</div>'
                + '<form method="post" action="?' + esc(QS_BASE) + '&tab=bku" enctype="multipart/form-data" id="formConfirmPdf">'
                + '  <input type="hidden" name="csrf_token" value="' + esc(CSRF) + '">'
                + '  <input type="hidden" name="aksi" value="simpan_pdf_bku">'
                + '  <input type="hidden" name="client_file_name" value="' + esc(f.name) + '">'
                + '  <input type="hidden" name="bku_meta_json" value="' + esc(JSON.stringify(metaB)) + '">'
                + '  <input type="hidden" name="bku_rows_json" value="' + esc(JSON.stringify(cleanRows)) + '">'
                + '  <input type="file" name="saved_pdf_file" style="display:none">'
                + '  <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-bottom:10px">'
                + '    <div class="bdb-field" style="min-width:220px"><label>Simpan ke Sumber Dana</label><select class="bdb-fc" name="bku_sumber">' + sumberOptionsHtml(metaB.sumber_dana, false) + '</select></div>'
                + '    <label style="font-size:12.5px;display:inline-flex;align-items:center;gap:6px;padding-bottom:8px"><input type="checkbox" name="skip_duplicates" value="1" checked> Lewati transaksi yang sudah ada</label>'
                + '    <button type="submit" class="bdb-btn save">💾 Simpan ke Database BKU</button>'
                + '  </div>'
                + '</form>'
                + '<div class="bdb-tbl-wrap"><table class="bdb-tbl"><thead><tr><th>Tanggal</th><th>Bukti</th><th>Contoh Uraian Terbaca</th><th class="bdb-num">Masuk</th><th class="bdb-num">Keluar</th></tr></thead><tbody>' + previewRowsB + '</tbody></table></div>';
            attachPickedPdfToForm(document.getElementById('formConfirmPdf'));
            return;
        }

        // Preview RAPBS
        var itemsR = json.items || [];
        var metaR = json.meta || {};
        var detBulan = parseInt(metaR.bulan || 0, 10) || 0;
        var detTahun = parseInt(metaR.tahun || <?= (int)$tahun; ?>, 10) || <?= (int)$tahun; ?>;
        var blOpts = '';
        for (var m = 0; m <= 12; m++) {
            blOpts += '<option value="' + m + '"' + (detBulan === m ? ' selected' : '') + '>' + esc(bulanNama(m)) + '</option>';
        }
        var previewRowsR = itemsR.slice(0, 8).map(function (it, i) {
            return '<tr><td>' + (i + 1) + '</td><td><strong>' + esc(it.uraian || '') + '</strong><br><small>' + esc((it.kode_rekening || '') + ' ' + (it.nama_rekening || '')) + '</small></td><td class="bdb-num"><strong>' + fmtRp(it.anggaran || 0) + '</strong></td></tr>';
        }).join('');

        pvBox.innerHTML =
            '<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:10px">'
            + '  <span class="bdb-pill info">📋 Terdeteksi: PDF RAPBS / RKAS</span>'
            + '  <span class="bdb-pill ok">' + itemsR.length + ' item · Total ' + fmtRp(metaR.total_belanja || 0) + '</span>'
            + '</div>'
            + '<form method="post" action="?' + esc(QS_BASE) + '&tab=rapbs" enctype="multipart/form-data" id="formConfirmPdf">'
            + '  <input type="hidden" name="csrf_token" value="' + esc(CSRF) + '">'
            + '  <input type="hidden" name="aksi" value="simpan_pdf_rapbs">'
            + '  <input type="hidden" name="client_file_name" value="' + esc(f.name) + '">'
            + '  <input type="hidden" name="rapbs_tahun" value="' + detTahun + '">'
            + '  <input type="hidden" name="rapbs_payload_json" value="' + esc(JSON.stringify(json)) + '">'
            + '  <input type="file" name="saved_pdf_file" style="display:none">'
            + '  <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-bottom:10px">'
            + '    <div class="bdb-field" style="min-width:230px"><label>Sumber Dana RAPBS</label><select class="bdb-fc" name="rapbs_sumber">' + sumberOptionsHtml(metaR.sumber_utama, true) + '</select></div>'
            + '    <div class="bdb-field" style="min-width:170px"><label>Periode RAPBS</label><select class="bdb-fc" name="rapbs_bulan">' + blOpts + '</select></div>'
            + '    <label style="font-size:12.5px;display:inline-flex;align-items:center;gap:6px;padding-bottom:8px"><input type="checkbox" name="replace_slot" value="1" checked> Timpa periode &amp; sumber yang sama</label>'
            + '    <button type="submit" class="bdb-btn save">💾 Simpan ke Database RAPBS</button>'
            + '  </div>'
            + '</form>'
            + '<div class="bdb-tbl-wrap"><table class="bdb-tbl"><thead><tr><th style="width:40px">#</th><th>Contoh Item RAPBS Terbaca</th><th class="bdb-num">Anggaran</th></tr></thead><tbody>' + previewRowsR + '</tbody></table></div>';
        attachPickedPdfToForm(document.getElementById('formConfirmPdf'));
    });
})();
</script>
</body>
</html>
