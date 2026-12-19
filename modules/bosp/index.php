<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/tahun_ajaran.php';
if (is_file(__DIR__ . '/../../includes/ui_helper.php')) {
    require_once __DIR__ . '/../../includes/ui_helper.php';
}
require_once __DIR__ . '/_helper.php';
require_once __DIR__ . '/pendukung/_pendukung_helper.php';

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01'];
$menu_aktif = 'bosp';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Administrasi & SPJ BOSP';

bosp_ensure_schema($koneksi);
bosp_pendukung_ensure_schema($koneksi);
$kop = bosp_get_kop($koneksi, $school_id, $school_ctx);
$cfg = bosp_get_setting($koneksi, $school_id, $school_ctx, $kop);

if ($school_id <= 1 || ($kop['npsn_nomor'] ?? '') === '20201005') {
    bosp_seed_sikasi_accounts($koneksi, $school_id, true);
}

$uiModeReq = trim((string)($_GET['ui'] ?? $_POST['ui_mode'] ?? ''));
$uiMode = ($uiModeReq !== '')
    ? ($uiModeReq === 'full' ? 'full' : 'simple')
    : ((($_COOKIE['bosp_ui_mode'] ?? '') === 'full') ? 'full' : 'simple');

$rawTabReq = trim((string)($_GET['tab'] ?? $_POST['active_tab'] ?? ''));
$validTabs = ['ops', 'rkas', 'invoice', 'si', 'bank', 'spj', 'bku', 'laporan', 'setting', 'stok', 'honor', 'lampiran', 'bundel'];
if ($rawTabReq === '') {
    $tab = ($uiMode === 'simple') ? 'ops' : 'rkas';
} elseif (in_array($rawTabReq, $validTabs, true)) {
    $tab = $rawTabReq;
} else {
    $tab = ($uiMode === 'simple') ? 'ops' : 'rkas';
}
if ($uiModeReq === '' && in_array($tab, ['invoice', 'honor', 'lampiran', 'stok', 'laporan', 'bundel', 'setting'], true)) {
    $uiMode = 'full';
}
if ($uiModeReq !== '' && !headers_sent()) {
    @setcookie('bosp_ui_mode', $uiMode, [
        'expires'  => time() + 86400 * 30,
        'path'     => '/',
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
}
$uiQs = '&amp;ui=' . $uiMode;

$tahun = max(2020, min(2050, (int)($_REQUEST['tahun'] ?? ($cfg['tahun_anggaran'] ?: date('Y')))));
$bulan = max(0, min(12, (int)($_REQUEST['bulan'] ?? 0)));
$sumberRaw = trim((string)($_REQUEST['sumber'] ?? 'Semua'));
$sumber = ($sumberRaw === '' || strcasecmp($sumberRaw, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($sumberRaw);
$sumberQs = $sumber !== 'Semua' ? ('&amp;sumber=' . urlencode($sumber)) : '';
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

/* ===== AJAX PREVIEW KERTAS KERJA RKAS PDF ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['ajax']) && $_GET['ajax'] === 'preview_rkas') {
    header('Content-Type: application/json; charset=utf-8');
    if (!bosp_verify_csrf()) {
        echo json_encode(['ok' => false, 'error' => 'Sesi kedaluwarsa, muat ulang halaman.']);
        exit;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
    $mode = trim((string)($_POST['parse_mode'] ?? 'pdf'));
    if ($mode === 'pages') {
        $pages = json_decode((string)($_POST['pages_json'] ?? '[]'), true);
        if (!is_array($pages) || !$pages) {
            echo json_encode(['ok' => false, 'error' => 'Koordinat teks PDF kosong.']);
            exit;
        }
        $nonEmptyRows = 0;
        foreach ($pages as $pg) {
            if (is_array($pg)) $nonEmptyRows += count($pg);
        }
        if ($nonEmptyRows === 0) {
            echo json_encode(['ok' => false, 'error' => 'PDF ini tidak memiliki layer teks (kemungkinan hasil scan/gambar). Gunakan PDF asli hasil ekspor ARKAS atau file Excel (.xlsx).']);
            exit;
        }
        $res = bosp_interpret_arkas_pages($pages);
        if (!empty($res['ok']) && !empty($res['items']) && isset($koneksi) && $koneksi instanceof mysqli) {
            $rekLookup = bosp_rkas_known_rekening_map($koneksi, $school_id, (int)($res['meta']['tahun'] ?? $tahun));
            foreach ($res['items'] as &$itPre) {
                $krPre = trim((string)($itPre['kode_rekening'] ?? ''));
                if (trim((string)($itPre['nama_rekening'] ?? '')) === '' && $krPre !== '' && isset($rekLookup[$krPre])) {
                    $itPre['nama_rekening'] = $rekLookup[$krPre];
                }
            }
            unset($itPre);
        }
        $res['engine'] = 'pdfjs';
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!empty($_FILES['rkas_file']['tmp_name']) && is_uploaded_file($_FILES['rkas_file']['tmp_name'])) {
        $bytes = @file_get_contents($_FILES['rkas_file']['tmp_name']);
        $res = is_string($bytes) ? bosp_parse_arkas_pdf($bytes) : ['ok' => false, 'error' => 'Gagal membaca berkas PDF.'];
        if (!empty($res['ok']) && !empty($res['items']) && isset($koneksi) && $koneksi instanceof mysqli) {
            $rekLookup = bosp_rkas_known_rekening_map($koneksi, $school_id, (int)($res['meta']['tahun'] ?? $tahun));
            foreach ($res['items'] as &$itPre) {
                $krPre = trim((string)($itPre['kode_rekening'] ?? ''));
                if (trim((string)($itPre['nama_rekening'] ?? '')) === '' && $krPre !== '' && isset($rekLookup[$krPre])) {
                    $itPre['nama_rekening'] = $rekLookup[$krPre];
                }
            }
            unset($itPre);
        }
        $res['engine'] = 'php';
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(['ok' => false, 'error' => 'Tidak ada berkas PDF yang diterima.']);
    exit;
}

/* ===== AJAX PREVIEW BKU ARKAS PDF (REKONSILIASI + DETEKSI PAJAK & DUPLIKAT) ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['ajax']) && $_GET['ajax'] === 'preview_bku') {
    header('Content-Type: application/json; charset=utf-8');
    if (!bosp_verify_csrf()) {
        echo json_encode(['ok' => false, 'error' => 'Sesi kedaluwarsa, muat ulang halaman.']);
        exit;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
    $mode = trim((string)($_POST['parse_mode'] ?? 'pdf'));
    if ($mode === 'pages') {
        $pages = json_decode((string)($_POST['pages_json'] ?? '[]'), true);
        if (!is_array($pages) || !$pages) {
            echo json_encode(['ok' => false, 'error' => 'Koordinat teks PDF BKU kosong.']);
            exit;
        }
        $res = bosp_interpret_bku_pages($pages);
        $res['engine'] = 'pdfjs';
    } elseif (!empty($_FILES['bku_file']['tmp_name']) && is_uploaded_file($_FILES['bku_file']['tmp_name'])) {
        $bytes = @file_get_contents($_FILES['bku_file']['tmp_name']);
        $res = is_string($bytes) ? bosp_parse_bku_pdf($bytes) : ['ok' => false, 'error' => 'Gagal membaca berkas PDF BKU.'];
        $res['engine'] = 'php';
    } else {
        echo json_encode(['ok' => false, 'error' => 'Tidak ada berkas PDF BKU yang diterima.']);
        exit;
    }

    if (!empty($res['ok']) && !empty($res['rows']) && isset($koneksi) && $koneksi instanceof mysqli) {
        $yrBku = (int)($res['meta']['tahun'] ?? $tahun);
        if ($yrBku < 2000) $yrBku = $tahun;
        $existByKey = [];
        try {
            $qEx = @mysqli_query($koneksi, "SELECT jenis, tanggal, no_bukti, nominal_bruto FROM bosp_transaksi WHERE $schWhere AND tahun = $yrBku");
            if ($qEx) {
                while ($rx = mysqli_fetch_assoc($qEx)) {
                    $kEx1 = strtolower(trim((string)$rx['jenis']) . '|' . trim((string)$rx['tanggal']) . '|' . trim((string)$rx['no_bukti']) . '|' . (int)$rx['nominal_bruto']);
                    $kEx2 = strtolower(trim((string)$rx['jenis']) . '|' . trim((string)$rx['tanggal']) . '|' . (int)$rx['nominal_bruto']);
                    $existByKey[$kEx1] = true;
                    $existByKey[$kEx2] = true;
                }
            }
        } catch (Throwable $ignored) {}
        foreach ($res['rows'] as &$bRow) {
            $jB = (string)($bRow['jenis_trx'] ?? '');
            $tB = (string)($bRow['tanggal'] ?? '');
            $nbB = trim((string)($bRow['no_bukti'] ?? ''));
            $nomB = (int)($bRow['nominal'] ?? 0);
            $k1 = strtolower($jB . '|' . $tB . '|' . $nbB . '|' . $nomB);
            $k2 = strtolower($jB . '|' . $tB . '|' . $nomB);
            $isDup = ($jB !== '' && $nomB > 0) && (isset($existByKey[$k1]) || ($nbB === '' && isset($existByKey[$k2])));
            $bRow['already_exists'] = $isDup;
            if ($isDup) {
                $bRow['include_default'] = false;
            }
        }
        unset($bRow);
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ===== AJAX SMART PDF AUTO-DETECT (RAPBS / BKU / INVOICE SIPLAH) ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['ajax']) && $_GET['ajax'] === 'preview_smart_pdf') {
    header('Content-Type: application/json; charset=utf-8');
    if (!bosp_verify_csrf()) {
        echo json_encode(['ok' => false, 'error' => 'Sesi kedaluwarsa, muat ulang halaman.']);
        exit;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
    $mode = trim((string)($_POST['parse_mode'] ?? 'pdf'));
    $pages = null;
    $sampleTxt = '';
    if ($mode === 'pages') {
        $pages = json_decode((string)($_POST['pages_json'] ?? '[]'), true);
        if (!is_array($pages) || !$pages) {
            echo json_encode(['ok' => false, 'error' => 'Koordinat teks PDF kosong.']);
            exit;
        }
        foreach (array_slice($pages, 0, 2) as $pg) {
            if (!is_array($pg)) continue;
            foreach ($pg as $rw) {
                foreach (($rw['cells'] ?? []) as $cl) {
                    $sampleTxt .= ' ' . trim((string)($cl['t'] ?? ''));
                }
            }
        }
    } elseif (!empty($_FILES['smart_file']['tmp_name']) && is_uploaded_file($_FILES['smart_file']['tmp_name'])) {
        $bytes = @file_get_contents($_FILES['smart_file']['tmp_name']);
        if (!is_string($bytes) || $bytes === '') {
            echo json_encode(['ok' => false, 'error' => 'Gagal membaca file PDF.']);
            exit;
        }
        $parsedRaw = bosp_parse_pdf_to_pages($bytes);
        if (empty($parsedRaw['ok'])) {
            echo json_encode(['ok' => false, 'error' => (string)($parsedRaw['error'] ?? 'Teks PDF tidak dapat dibaca.')]);
            exit;
        }
        $pages = $parsedRaw['pages'];
        foreach (array_slice($pages, 0, 2) as $pg) {
            if (!is_array($pg)) continue;
            foreach ($pg as $rw) {
                foreach (($rw['cells'] ?? []) as $cl) {
                    $sampleTxt .= ' ' . trim((string)($cl['t'] ?? ''));
                }
            }
        }
    } else {
        echo json_encode(['ok' => false, 'error' => 'Tidak ada file PDF yang diterima.']);
        exit;
    }

    $flatUp = strtoupper((string)preg_replace('/\s+/', ' ', $sampleTxt));
    $looksBku = (strpos($flatUp, 'BUKU KAS UMUM') !== false || strpos($flatUp, 'B U K U K A S U M U M') !== false)
        || (strpos($flatUp, 'PENERIMAAN') !== false && strpos($flatUp, 'PENGELUARAN') !== false && strpos($flatUp, 'NO. BUKTI') !== false);
    $looksInv = !$looksBku && (
        strpos($flatUp, 'PROFORMA INVOICE') !== false
        || (strpos($flatUp, 'INVOICE') !== false && (strpos($flatUp, 'VIRTUAL ACCOUNT') !== false || strpos($flatUp, 'SIPLAH') !== false || strpos($flatUp, 'PEMESAN') !== false))
        || (strpos($flatUp, 'SIPLAH') !== false && strpos($flatUp, 'TOTAL PEMBAYARAN') !== false)
    );

    if ($looksBku) {
        $res = bosp_interpret_bku_pages($pages);
        if (!empty($res['ok']) && !empty($res['rows']) && isset($koneksi) && $koneksi instanceof mysqli) {
            $yrBku = max(2020, (int)($res['meta']['tahun'] ?? $tahun));
            $existByKey = [];
            try {
                $qEx = @mysqli_query($koneksi, "SELECT jenis, tanggal, no_bukti, nominal_bruto FROM bosp_transaksi WHERE $schWhere AND tahun = $yrBku");
                if ($qEx) {
                    while ($rx = mysqli_fetch_assoc($qEx)) {
                        $k1 = strtolower(trim((string)$rx['jenis']) . '|' . trim((string)$rx['tanggal']) . '|' . trim((string)$rx['no_bukti']) . '|' . (int)$rx['nominal_bruto']);
                        $k2 = strtolower(trim((string)$rx['jenis']) . '|' . trim((string)$rx['tanggal']) . '|' . (int)$rx['nominal_bruto']);
                        $existByKey[$k1] = true;
                        $existByKey[$k2] = true;
                    }
                }
            } catch (Throwable $ignored) {}
            foreach ($res['rows'] as &$bRow) {
                $jB = (string)($bRow['jenis_trx'] ?? '');
                $tB = (string)($bRow['tanggal'] ?? '');
                $nbB = trim((string)($bRow['no_bukti'] ?? ''));
                $nomB = (int)($bRow['nominal'] ?? 0);
                $k1 = strtolower($jB . '|' . $tB . '|' . $nbB . '|' . $nomB);
                $k2 = strtolower($jB . '|' . $tB . '|' . $nomB);
                $isDup = ($jB !== '' && $nomB > 0) && (isset($existByKey[$k1]) || ($nbB === '' && isset($existByKey[$k2])));
                $bRow['already_exists'] = $isDup;
                if ($isDup) $bRow['include_default'] = false;
            }
            unset($bRow);
        }
        $res['doc_type'] = 'bku';
        $res['engine'] = $mode === 'pages' ? 'pdfjs' : 'php';
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($looksInv) {
        $rkasAjaxList = [];
        $rekananAjaxList = [];
        try {
            $qRkA = @mysqli_query($koneksi, "SELECT * FROM bosp_rkas WHERE $schWhere AND tahun = $tahun ORDER BY (bulan = 0) ASC, bulan ASC, no_urut ASC, id_rkas ASC");
            if ($qRkA) while ($rowA = mysqli_fetch_assoc($qRkA)) $rkasAjaxList[] = $rowA;
            $qBnA = @mysqli_query($koneksi, "SELECT * FROM bosp_rekanan WHERE $schWhere ORDER BY nama_penerima ASC, id_rekanan ASC");
            if ($qBnA) while ($rowB = mysqli_fetch_assoc($qBnA)) $rekananAjaxList[] = $rowB;
        } catch (Throwable $ignored) {}
        $res = bosp_interpret_siplah_invoice_pages($pages, $rkasAjaxList, $rekananAjaxList);
        $res['doc_type'] = 'invoice';
        $res['engine'] = $mode === 'pages' ? 'pdfjs' : 'php';
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }

    $res = bosp_interpret_arkas_pages($pages);
    if (!empty($res['ok']) && !empty($res['items']) && isset($koneksi) && $koneksi instanceof mysqli) {
        $rekLookup = bosp_rkas_known_rekening_map($koneksi, $school_id, (int)($res['meta']['tahun'] ?? $tahun));
        foreach ($res['items'] as &$itPre) {
            $krPre = trim((string)($itPre['kode_rekening'] ?? ''));
            if (trim((string)($itPre['nama_rekening'] ?? '')) === '' && $krPre !== '' && isset($rekLookup[$krPre])) {
                $itPre['nama_rekening'] = $rekLookup[$krPre];
            }
        }
        unset($itPre);
    }
    $res['doc_type'] = 'rkas';
    $res['engine'] = $mode === 'pages' ? 'pdfjs' : 'php';
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ===== AJAX PREVIEW INVOICE SIPLAH PDF (AUTO PECAH REKENING + 1 VA) ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['ajax']) && $_GET['ajax'] === 'preview_invoice') {
    header('Content-Type: application/json; charset=utf-8');
    if (!bosp_verify_csrf()) {
        echo json_encode(['ok' => false, 'error' => 'Sesi kedaluwarsa, muat ulang halaman.']);
        exit;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_write_close();
    }
    $rkasAjaxList = [];
    $rekananAjaxList = [];
    try {
        $qRkA = @mysqli_query($koneksi, "SELECT * FROM bosp_rkas WHERE $schWhere AND tahun = $tahun ORDER BY (bulan = 0) ASC, bulan ASC, no_urut ASC, id_rkas ASC");
        if ($qRkA) while ($rowA = mysqli_fetch_assoc($qRkA)) $rkasAjaxList[] = $rowA;
        $qBnA = @mysqli_query($koneksi, "SELECT * FROM bosp_rekanan WHERE $schWhere ORDER BY nama_penerima ASC, id_rekanan ASC");
        if ($qBnA) while ($rowB = mysqli_fetch_assoc($qBnA)) $rekananAjaxList[] = $rowB;
    } catch (Throwable $ignored) {}

    $mode = trim((string)($_POST['parse_mode'] ?? 'pdf'));
    if ($mode === 'pages') {
        $pages = json_decode((string)($_POST['pages_json'] ?? '[]'), true);
        if (!is_array($pages) || !$pages) {
            echo json_encode(['ok' => false, 'error' => 'Koordinat teks PDF Invoice kosong.']);
            exit;
        }
        $res = bosp_interpret_siplah_invoice_pages($pages, $rkasAjaxList, $rekananAjaxList);
        $res['engine'] = 'pdfjs';
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!empty($_FILES['invoice_file']['tmp_name']) && is_uploaded_file($_FILES['invoice_file']['tmp_name'])) {
        $bytes = @file_get_contents($_FILES['invoice_file']['tmp_name']);
        $res = is_string($bytes)
            ? bosp_parse_siplah_invoice_pdf($bytes, $rkasAjaxList, $rekananAjaxList)
            : ['ok' => false, 'error' => 'Gagal membaca berkas PDF Invoice.'];
        $res['engine'] = 'php';
        echo json_encode($res, JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(['ok' => false, 'error' => 'Tidak ada berkas PDF Invoice yang diterima.']);
    exit;
}

/* ===== AJAX TAMBAH CEPAT AKUN BANK DARI MODAL SI / SPJ ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['ajax']) && $_GET['ajax'] === 'quick_add_rekanan') {
    header('Content-Type: application/json; charset=utf-8');
    if (!bosp_verify_csrf()) {
        echo json_encode(['ok' => false, 'error' => 'Sesi kedaluwarsa, muat ulang halaman.']);
        exit;
    }
    $rKat  = in_array(($_POST['kategori'] ?? ''), ['toko', 'ptk', 'jasa', 'lainnya'], true) ? (string)$_POST['kategori'] : 'toko';
    $rNama = mb_substr(trim((string)($_POST['nama_penerima'] ?? '')), 0, 160);
    $rRek  = mb_substr(trim((string)($_POST['no_rekening'] ?? '')), 0, 60);
    $rBank = mb_substr(trim((string)($_POST['nama_bank'] ?? ($cfg['nama_bank'] ?: 'Bank BJB'))), 0, 100);
    $rJns  = (stripos((string)($_POST['jenis_transfer'] ?? ''), 'VA') !== false || strpos($rRek, '1845') === 0) ? 'VA' : 'Rekening Bank';
    $rAn   = mb_substr(trim((string)($_POST['atas_nama'] ?? '')), 0, 160);
    if ($rAn === '') $rAn = $rNama;
    $rAlm  = mb_substr(trim((string)($_POST['alamat'] ?? '')), 0, 255);
    $rHp   = mb_substr(trim((string)($_POST['no_hp'] ?? '')), 0, 30);
    $rNpwp = mb_substr(trim((string)($_POST['npwp'] ?? '')), 0, 40);
    if ($rNama === '') {
        echo json_encode(['ok' => false, 'error' => 'Nama penerima / toko / PTK wajib diisi.']);
        exit;
    }
    try {
        $st = mysqli_prepare($koneksi, "INSERT INTO bosp_rekanan (school_id, kategori, nama_penerima, jenis_transfer, nama_bank, no_rekening, atas_nama, npwp, alamat, no_hp) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($st) {
            mysqli_stmt_bind_param($st, 'isssssssss', $school_id, $rKat, $rNama, $rJns, $rBank, $rRek, $rAn, $rNpwp, $rAlm, $rHp);
            if (mysqli_stmt_execute($st)) {
                $newIdRek = (int)mysqli_insert_id($koneksi);
                mysqli_stmt_close($st);
                echo json_encode([
                    'ok'      => true,
                    'account' => [
                        'id_rekanan'     => $newIdRek,
                        'kategori'       => $rKat,
                        'nama_penerima'  => $rNama,
                        'jenis_transfer' => $rJns,
                        'nama_bank'      => $rBank,
                        'no_rekening'    => $rRek,
                        'atas_nama'      => $rAn,
                        'npwp'           => $rNpwp,
                        'alamat'         => $rAlm,
                        'no_hp'          => $rHp,
                    ],
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
            mysqli_stmt_close($st);
        }
    } catch (Throwable $e) {
        error_log('[bosp/index quick_add_rekanan] ' . $e->getMessage());
    }
    echo json_encode(['ok' => false, 'error' => 'Gagal menyimpan akun bank ke database.']);
    exit;
}

require_once __DIR__ . '/pendukung/aksi_pendukung.php';
require_once __DIR__ . '/pendukung/aksi_bundel.php';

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
        $komNama = mb_substr(trim((string)($_POST['komite_nama'] ?? '')), 0, 150);

        try {
            $st = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_setting
                 (school_id, tahun_anggaran, nama_bank, cabang_bank, no_rekening_sekolah, nama_rekening_sekolah, npwp_sekolah, pagu_tahunan, kepsek_nama, kepsek_nip, kepsek_nik, kepsek_hp, bendahara_nama, bendahara_nip, bendahara_nik, bendahara_hp, operator_nama, operator_nip, komite_nama)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   tahun_anggaran=VALUES(tahun_anggaran), nama_bank=VALUES(nama_bank), cabang_bank=VALUES(cabang_bank),
                   no_rekening_sekolah=VALUES(no_rekening_sekolah), nama_rekening_sekolah=VALUES(nama_rekening_sekolah),
                   npwp_sekolah=VALUES(npwp_sekolah), pagu_tahunan=VALUES(pagu_tahunan),
                   kepsek_nama=VALUES(kepsek_nama), kepsek_nip=VALUES(kepsek_nip), kepsek_nik=VALUES(kepsek_nik), kepsek_hp=VALUES(kepsek_hp),
                   bendahara_nama=VALUES(bendahara_nama), bendahara_nip=VALUES(bendahara_nip), bendahara_nik=VALUES(bendahara_nik), bendahara_hp=VALUES(bendahara_hp),
                   operator_nama=VALUES(operator_nama), operator_nip=VALUES(operator_nip), komite_nama=VALUES(komite_nama)"
            );
            if ($st) {
                mysqli_stmt_bind_param(
                    $st,
                    'iisssssisssssssssss',
                    $school_id, $sTa, $sBank, $sCab, $sRek, $sNmRk, $sNpwp, $sPagu,
                    $kNama, $kNip, $kNik, $kHp, $bNama, $bNip, $bNik, $bHp, $oNama, $oNip, $komNama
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
    } elseif ($aksi === 'tambah_rekanan' || $aksi === 'simpan_rekanan') {
        $tab   = trim((string)($_POST['active_tab'] ?? 'bank'));
        if (!in_array($tab, ['bank', 'setting'], true)) $tab = 'bank';
        $idRek = max(0, (int)($_POST['id_rekanan'] ?? 0));
        $rKat  = in_array(($_POST['kategori'] ?? 'toko'), ['toko', 'ptk', 'jasa', 'lainnya'], true) ? (string)$_POST['kategori'] : 'toko';
        $rNama = mb_substr(trim((string)($_POST['nama_penerima'] ?? '')), 0, 160);
        $rJns  = ($_POST['jenis_transfer'] ?? '') === 'VA' ? 'VA' : 'Rekening Bank';
        $rBank = mb_substr(trim((string)($_POST['nama_bank'] ?? '')), 0, 100);
        $rRek  = mb_substr(trim((string)($_POST['no_rekening'] ?? '')), 0, 60);
        $rAn   = mb_substr(trim((string)($_POST['atas_nama'] ?? '')), 0, 160);
        if ($rAn === '' && $rRek !== '' && $rJns === 'Rekening Bank') $rAn = $rNama;
        $rNpwp = mb_substr(trim((string)($_POST['npwp'] ?? '')), 0, 40);
        $rAlm  = mb_substr(trim((string)($_POST['alamat'] ?? '')), 0, 255);
        $rHp   = mb_substr(trim((string)($_POST['no_hp'] ?? '')), 0, 30);

        if ($rNama === '') {
            $pesan = 'Nama Penyedia / Perorangan wajib diisi.';
            $tipe = 'error';
        } else {
            try {
                if ($idRek > 0) {
                    $st = mysqli_prepare($koneksi, "UPDATE bosp_rekanan SET kategori=?, nama_penerima=?, jenis_transfer=?, nama_bank=?, no_rekening=?, atas_nama=?, npwp=?, alamat=?, no_hp=? WHERE id_rekanan=? AND $schWhere LIMIT 1");
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'sssssssssi', $rKat, $rNama, $rJns, $rBank, $rRek, $rAn, $rNpwp, $rAlm, $rHp, $idRek);
                        if (mysqli_stmt_execute($st)) {
                            $pesan = "Akun bank '{$rNama}' berhasil diperbarui.";
                            $tipe = 'success';
                        }
                        mysqli_stmt_close($st);
                    }
                } else {
                    $st = mysqli_prepare($koneksi, "INSERT INTO bosp_rekanan (school_id, kategori, nama_penerima, jenis_transfer, nama_bank, no_rekening, atas_nama, npwp, alamat, no_hp) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'isssssssss', $school_id, $rKat, $rNama, $rJns, $rBank, $rRek, $rAn, $rNpwp, $rAlm, $rHp);
                        if (mysqli_stmt_execute($st)) {
                            $pesan = "Akun bank '{$rNama}' berhasil ditambahkan ke List Akun Bank.";
                            $tipe = 'success';
                        }
                        mysqli_stmt_close($st);
                    }
                }
            } catch (Throwable $e) {
                error_log('[bosp/index simpan_rekanan] ' . $e->getMessage());
                $pesan = 'Gagal menyimpan data akun bank.';
                $tipe = 'error';
            }
        }
    } elseif ($aksi === 'hapus_rekanan') {
        $tab = trim((string)($_POST['active_tab'] ?? 'bank'));
        if (!in_array($tab, ['bank', 'setting'], true)) $tab = 'bank';
        $delRek = max(0, (int)($_POST['del_id_rekanan'] ?? 0));
        if ($delRek > 0) {
            try {
                $st = mysqli_prepare($koneksi, "DELETE FROM bosp_rekanan WHERE id_rekanan = ? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $delRek);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = 'Akun bank berhasil dihapus dari daftar.';
                        $tipe = 'success';
                    }
                    mysqli_stmt_close($st);
                }
            } catch (Throwable $ignored) {}
        }
    } elseif ($aksi === 'seed_sikasi') {
        $tab = 'bank';
        $nAdd = bosp_seed_sikasi_accounts($koneksi, $school_id, false);
        $pesan = $nAdd > 0
            ? "Berhasil memuat {$nAdd} entri List Akun Bank dari data SIKASI SDN Ciburayut 01."
            : 'Semua 42 entri List Akun Bank SIKASI sudah ada di daftar (tidak ada duplikat).';
        $tipe = 'success';
    } elseif ($aksi === 'import_bank_xlsx') {
        $tab = 'bank';
        $rowsB = json_decode((string)($_POST['bank_rows_json'] ?? '[]'), true);
        if (!is_array($rowsB) || !$rowsB) {
            $pesan = 'Tidak ada baris akun bank valid untuk diimpor.';
            $tipe = 'error';
        } else {
            $existingB = [];
            $qb = @mysqli_query($koneksi, "SELECT nama_penerima, no_rekening FROM bosp_rekanan WHERE $schWhere");
            if ($qb) {
                while ($rb = mysqli_fetch_assoc($qb)) {
                    $existingB[strtolower(trim((string)$rb['nama_penerima']) . '|' . trim((string)$rb['no_rekening']))] = true;
                }
            }
            $cntB = 0;
            $stB = mysqli_prepare($koneksi, "INSERT INTO bosp_rekanan (school_id, kategori, nama_penerima, jenis_transfer, nama_bank, no_rekening, atas_nama, npwp, alamat, no_hp) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if ($stB) {
                foreach ($rowsB as $rb) {
                    if (!is_array($rb)) continue;
                    $nm = mb_substr(trim((string)($rb['nama_penerima'] ?? '')), 0, 160);
                    if ($nm === '') continue;
                    $rk = mb_substr(trim((string)($rb['no_rekening'] ?? '')), 0, 60);
                    $keyB = strtolower($nm . '|' . $rk);
                    if (isset($existingB[$keyB])) continue;
                    $jt = stripos((string)($rb['jenis_transfer'] ?? ''), 'VA') !== false ? 'VA' : 'Rekening Bank';
                    $an = mb_substr(trim((string)($rb['atas_nama'] ?? '')), 0, 160);
                    $bk = mb_substr(trim((string)($rb['nama_bank'] ?? '')), 0, 100);
                    $al = mb_substr(trim((string)($rb['alamat'] ?? '')), 0, 255);
                    $hp = mb_substr(trim((string)($rb['no_hp'] ?? '')), 0, 30);
                    $np = mb_substr(trim((string)($rb['npwp'] ?? '')), 0, 40);
                    $lowMix = strtolower($nm . ' ' . $an);
                    $kt = in_array(($rb['kategori'] ?? ''), ['toko', 'ptk', 'jasa', 'lainnya'], true)
                        ? (string)$rb['kategori']
                        : ((strpos($lowMix, 'siplah') !== false || strpos($lowMix, 'toko') !== false || strpos($lowMix, 'cv ') !== false || strpos($lowMix, 'pt ') !== false || $jt === 'VA') ? 'toko' : 'ptk');
                    mysqli_stmt_bind_param($stB, 'isssssssss', $school_id, $kt, $nm, $jt, $bk, $rk, $an, $np, $al, $hp);
                    if (mysqli_stmt_execute($stB)) {
                        $existingB[$keyB] = true;
                        $cntB++;
                    }
                }
                mysqli_stmt_close($stB);
            }
            $pesan = "Berhasil mengimpor {$cntB} akun bank baru ke List Akun Bank.";
            $tipe = $cntB > 0 ? 'success' : 'error';
        }
    } elseif ($aksi === 'simpan_si') {
        $tab = 'si';
        $idSi = max(0, (int)($_POST['id_si'] ?? 0));
        $tglSi = trim((string)($_POST['tanggal_surat'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglSi)) $tglSi = date('Y-m-d');
        $yrSi = (int)date('Y', strtotime($tglSi) ?: time());
        $noSi = mb_substr(trim((string)($_POST['nomor_surat'] ?? '')), 0, 120);
        if ($noSi === '') $noSi = bosp_next_si_nomor($koneksi, $school_id, $kop, $tglSi);
        $lampSi = mb_substr(trim((string)($_POST['lampiran'] ?? '1 lampiran')), 0, 120);
        $perSi  = mb_substr(trim((string)($_POST['perihal'] ?? 'Standing Instruction')), 0, 255);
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
                $jt = trim((string)($it['jenis_transfer'] ?? ''));
                $an = trim((string)($it['atas_nama'] ?? ''));
                $ur = trim((string)($it['uraian'] ?? ''));
                $nmVal = max(0, (int)($it['nominal'] ?? 0));
                if ($nm === '' && $rk === '' && $nmVal <= 0) continue;
                $linksClean = [];
                if (!empty($it['rkas_links']) && is_array($it['rkas_links'])) {
                    foreach ($it['rkas_links'] as $lk) {
                        if (!is_array($lk)) continue;
                        $lRid = max(0, (int)($lk['id_rkas'] ?? 0));
                        $lNom = max(0, (int)($lk['nominal'] ?? 0));
                        if ($lRid > 0 && $lNom > 0) $linksClean[] = ['id_rkas' => $lRid, 'nominal' => $lNom];
                    }
                }
                $rowOut = ['nama' => $nm ?: '-', 'bank' => $bk ?: '-', 'rekening' => $rk ?: '-', 'jenis_transfer' => $jt, 'atas_nama' => $an, 'uraian' => $ur ?: '-', 'nominal' => $nmVal];
                if ($linksClean) $rowOut['rkas_links'] = $linksClean;
                $cleanItems[] = $rowOut;
                $totSi += $nmVal;
            }
        }

        if (!$cleanItems) {
            $pesan = 'Tambahkan minimal 1 baris penerima rekening transfer pada Standing Instruction.';
            $tipe = 'error';
        } else {
            $jsonItems = json_encode($cleanItems, JSON_UNESCAPED_UNICODE);
            try {
                $savedSiId = 0;
                if ($idSi > 0) {
                    $st = mysqli_prepare($koneksi, "UPDATE bosp_si SET tahun=?, nomor_surat=?, tanggal_surat=?, lampiran=?, perihal=?, bank_tujuan=?, sumber_dana=?, tujuan_penggunaan=?, total_nominal=?, catatan=?, items_json=? WHERE id_si=? AND $schWhere LIMIT 1");
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'isssssssissi', $yrSi, $noSi, $tglSi, $lampSi, $perSi, $bankSi, $sumbSi, $tujSi, $totSi, $catSi, $jsonItems, $idSi);
                        if (mysqli_stmt_execute($st)) {
                            $savedSiId = $idSi;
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
                            $savedSiId = (int)mysqli_insert_id($koneksi);
                            $_GET['edit_si'] = $savedSiId;
                            $pesan = "Standing Instruction {$noSi} tersimpan (" . count($cleanItems) . " penerima · Total " . bosp_rupiah($totSi) . ").";
                            $tipe = 'success';
                        }
                        mysqli_stmt_close($st);
                    }
                }
                if ($savedSiId > 0 && !empty($_POST['save_and_print_si']) && (string)$_POST['save_and_print_si'] === '1') {
                    $siRedirectQs = ['doc' => 'si', 'id' => $savedSiId, 'tahun' => $tahun];
                    if ($bulan > 0) $siRedirectQs['bulan'] = $bulan;
                    if ($sumber !== 'Semua') $siRedirectQs['sumber'] = $sumber;
                    header('Location: cetak.php?' . http_build_query($siRedirectQs));
                    exit;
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
        $rawLinks = json_decode((string)($_POST['rkas_links_json'] ?? '[]'), true);
        $cleanLinks = [];
        if ($jenisTrx === 'belanja' && is_array($rawLinks)) {
            $sumAlloc = 0;
            foreach ($rawLinks as $lk) {
                if (is_array($lk)) {
                    $rid = max(0, (int)($lk['id_rkas'] ?? 0));
                    $nom = max(0, (int)($lk['nominal'] ?? 0));
                } else {
                    $rid = max(0, (int)$lk);
                    $nom = 0;
                }
                if ($rid > 0) {
                    $cleanLinks[] = ['id_rkas' => $rid, 'nominal' => $nom];
                    $sumAlloc += $nom;
                }
            }
            if (count($cleanLinks) === 1 && $bruto > 0) {
                $cleanLinks[0]['nominal'] = $bruto;
            } elseif (count($cleanLinks) > 1 && $bruto > 0 && $sumAlloc <= 0) {
                $even = (int)floor($bruto / count($cleanLinks));
                foreach ($cleanLinks as $idxLk => &$lkRef) {
                    $lkRef['nominal'] = ($idxLk === count($cleanLinks) - 1) ? ($bruto - $even * (count($cleanLinks) - 1)) : $even;
                }
                unset($lkRef);
            }
        }
        $rkasLinksJson = $cleanLinks ? json_encode($cleanLinks, JSON_UNESCAPED_UNICODE) : null;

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
                $savedTrxId = 0;
                if ($idTrx > 0) {
                    $st = mysqli_prepare(
                        $koneksi,
                        "UPDATE bosp_transaksi
                         SET tahun=?, jenis=?, tahap=?, tanggal=?, no_bukti=?, kode_kegiatan=?, kode_rekening=?, jenis_belanja=?, uraian=?, id_rekanan=NULLIF(?,0), penerima_nama=?, penerima_alamat=?, penerima_npwp=?, cara_bayar=?, nominal_bruto=?, ppn=?, pph_jenis=?, pph_nilai=?, status_pajak=?, ntpn=?, tgl_setor_pajak=?, items_json=?, rkas_links_json=?, catatan=?
                         WHERE id_trx=? AND $schWhere LIMIT 1"
                    );
                    if ($st) {
                        mysqli_stmt_bind_param(
                            $st,
                            'issssssssissssiisissssssi',
                            $yrTrx, $jenisTrx, $thpTrx, $tglTrx, $noBukti, $kdKeg, $kdRek, $jnsBel, $uraian,
                            $idRek, $penNm, $penAlm, $penNpwp, $cara, $bruto, $ppnVal, $pphJns, $pphVal,
                            $stPjk, $ntpn, $tglSetSql, $jsonTrxItems, $rkasLinksJson, $catTrx, $idTrx
                        );
                        if (mysqli_stmt_execute($st)) {
                            $savedTrxId = $idTrx;
                            bosp_recalc_rkas_realisasi($koneksi, $school_id, $yrTrx);
                            $pesan = "Transaksi {$noBukti} berhasil diperbarui.";
                            $tipe = 'success';
                        }
                        mysqli_stmt_close($st);
                    }
                } else {
                    $st = mysqli_prepare(
                        $koneksi,
                        "INSERT INTO bosp_transaksi
                         (school_id, tahun, jenis, tahap, tanggal, no_bukti, kode_kegiatan, kode_rekening, jenis_belanja, uraian, id_rekanan, penerima_nama, penerima_alamat, penerima_npwp, cara_bayar, nominal_bruto, ppn, pph_jenis, pph_nilai, status_pajak, ntpn, tgl_setor_pajak, items_json, rkas_links_json, catatan, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))"
                    );
                    if ($st) {
                        mysqli_stmt_bind_param(
                            $st,
                            'iissssssssissssiisissssssi',
                            $school_id, $yrTrx, $jenisTrx, $thpTrx, $tglTrx, $noBukti, $kdKeg, $kdRek, $jnsBel, $uraian,
                            $idRek, $penNm, $penAlm, $penNpwp, $cara, $bruto, $ppnVal, $pphJns, $pphVal,
                            $stPjk, $ntpn, $tglSetSql, $jsonTrxItems, $rkasLinksJson, $catTrx, $uidBy
                        );
                        if (mysqli_stmt_execute($st)) {
                            $savedTrxId = (int)mysqli_insert_id($koneksi);
                            bosp_recalc_rkas_realisasi($koneksi, $school_id, $yrTrx);
                            $pesan = ($jenisTrx === 'terima' ? 'Penerimaan BOSP' : 'Transaksi SPJ') . " {$noBukti} (" . bosp_rupiah($bruto) . ") berhasil disimpan ke BKU.";
                            $tipe = 'success';
                        }
                        mysqli_stmt_close($st);
                    }
                }
                if ($savedTrxId > 0 && $jenisTrx === 'belanja' && (string)($_POST['save_and_print_spj'] ?? '0') === '1') {
                    $spjRedirectQs = ['doc' => 'paket_spj', 'id' => $savedTrxId, 'tahun' => $tahun];
                    if ($bulan > 0) $spjRedirectQs['bulan'] = $bulan;
                    if ($sumber !== 'Semua') $spjRedirectQs['sumber'] = $sumber;
                    header('Location: cetak.php?' . http_build_query($spjRedirectQs));
                    exit;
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
                            bosp_recalc_rkas_realisasi($koneksi, $school_id, $tahun);
                            $pesan = 'Transaksi BOSP berhasil dihapus dari BKU.';
                            $tipe = 'success';
                        }
                        mysqli_stmt_close($st);
                    }
                } catch (Throwable $ignored) {}
            }
        } elseif ($aksi === 'hapus_transaksi_bulk') {
            $tab = 'spj';
            $rawIds = explode(',', (string)($_POST['del_ids_csv'] ?? ''));
            $delIds = [];
            foreach ($rawIds as $ri) {
                $v = max(0, (int)trim($ri));
                if ($v > 0) $delIds[$v] = $v;
            }
            if ($delIds) {
                $inSql = implode(',', array_values($delIds));
                @mysqli_query($koneksi, "DELETE FROM bosp_transaksi WHERE id_trx IN ($inSql) AND $schWhere");
                bosp_recalc_rkas_realisasi($koneksi, $school_id, $tahun);
                $pesan = count($delIds) . ' transaksi SPJ berhasil dihapus & sisa RKAS diperbarui.';
                $tipe = 'success';
            }
        } elseif ($aksi === 'tandai_setor_pajak') {
            $tab = 'bku';
            $pTrxId = max(0, (int)($_POST['id_trx_pajak'] ?? 0));
            $pNtpn  = mb_substr(trim((string)($_POST['ntpn'] ?? '')), 0, 60);
            $pTgl   = trim((string)($_POST['tgl_setor_pajak'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $pTgl)) $pTgl = date('Y-m-d');
            if ($pTrxId > 0) {
                $st = mysqli_prepare($koneksi, "UPDATE bosp_transaksi SET status_pajak='sudah_setor', ntpn=?, tgl_setor_pajak=? WHERE id_trx=? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'ssi', $pNtpn, $pTgl, $pTrxId);
                    if (mysqli_stmt_execute($st)) {
                        $pesan = 'Status pajak diperbarui menjadi Sudah Disetor' . ($pNtpn !== '' ? " (NTPN: {$pNtpn})" : '') . '.';
                        $tipe = 'success';
                    }
                    mysqli_stmt_close($st);
                }
            }
    } elseif ($aksi === 'import_rkas') {
        $reqTab = trim((string)($_POST['active_tab'] ?? 'rkas'));
        $tab = in_array($reqTab, ['ops', 'rkas'], true) ? $reqTab : 'rkas';
        $payload = json_decode((string)($_POST['rkas_payload_json'] ?? ''), true);
        if ((!is_array($payload) || empty($payload['items'])) && !empty($_FILES['rkas_pdf_direct']['tmp_name']) && is_uploaded_file($_FILES['rkas_pdf_direct']['tmp_name'])) {
            $rawBytes = @file_get_contents($_FILES['rkas_pdf_direct']['tmp_name']);
            if (is_string($rawBytes)) {
                $payload = bosp_parse_arkas_pdf($rawBytes);
            }
        }
        if (!is_array($payload) || empty($payload['items']) || !is_array($payload['items'])) {
            $errHint = is_array($payload) && !empty($payload['error']) ? (' (' . $payload['error'] . ')') : '';
            $pesan = 'Belum ada baris anggaran RKAS yang terbaca untuk disimpan' . $errHint . '.';
            $tipe = 'error';
        } else {
            $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
            $impTahun = max(2020, min(2050, (int)($meta['tahun'] ?? $tahun)));
            $impBulan = max(0, min(12, (int)($_POST['rkas_bulan'] ?? 0)));
            $impSrcRaw = trim((string)($_POST['rkas_sumber'] ?? 'AUTO'));
            $forcedSrc = ($impSrcRaw !== '' && strcasecmp($impSrcRaw, 'AUTO') !== 0)
                ? bosp_normalize_sumber_dana($impSrcRaw) : '';
            $tahun = $impTahun;
            $replaceOld = (string)($_POST['replace_existing'] ?? '1') === '1';
            $syncSet    = (string)($_POST['sync_setting'] ?? '1') === '1';
            $autoMasuk  = (string)($_POST['auto_penerimaan'] ?? '1') === '1';
            $itemsIn    = $payload['items'];
            $penerimaanIn = is_array($payload['penerimaan'] ?? null) ? $payload['penerimaan'] : [];

            $inserted = 0;
            $totAnggaran = 0;
            $savedSrcs = [];
            try {
                if ($replaceOld) {
                    $srcsImp = [];
                    foreach ($itemsIn as $itTmp) {
                        if (is_array($itTmp)) {
                            $sTmp = $forcedSrc !== ''
                                ? $forcedSrc
                                : bosp_normalize_sumber_dana((string)($itTmp['sumber_dana'] ?? ($meta['sumber_utama'] ?? 'BOSP Reguler')));
                            $srcsImp[$sTmp] = true;
                        }
                    }
                    if ($srcsImp) {
                        $orClauses = [];
                        foreach (array_keys($srcsImp) as $sKey) {
                            $cl = bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sKey);
                            if ($cl !== '') $orClauses[] = '(' . $cl . ')';
                        }
                        if ($orClauses) {
                            @mysqli_query($koneksi, "DELETE FROM bosp_rkas WHERE $schWhere AND tahun = $impTahun AND bulan = $impBulan AND (" . implode(' OR ', $orClauses) . ")");
                        }
                    }
                }
                $rekMapImp = bosp_rkas_known_rekening_map($koneksi, $school_id, $impTahun);
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_rkas
                     (school_id, tahun, bulan, sumber_dana, no_urut, kode_kegiatan, nama_kegiatan, kode_rekening, nama_rekening, kode_item, uraian, jenis_belanja, anggaran)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                if ($st) {
                    foreach ($itemsIn as $it) {
                        if (!is_array($it)) continue;
                        $ur = mb_substr(trim((string)($it['uraian'] ?? '')), 0, 255);
                        $ang = max(0, (int)($it['anggaran'] ?? 0));
                        if ($ur === '' || $ang <= 0) continue;
                        $src = $forcedSrc !== ''
                            ? $forcedSrc
                            : bosp_normalize_sumber_dana((string)($it['sumber_dana'] ?? ($meta['sumber_utama'] ?? 'BOSP Reguler')));
                        $src = mb_substr($src, 0, 60) ?: 'BOSP Reguler';
                        $savedSrcs[$src] = true;
                        $nu  = max(0, (int)($it['no_urut'] ?? 0));
                        $kk  = mb_substr(trim((string)($it['kode_kegiatan'] ?? '')), 0, 40);
                        $nk  = mb_substr(trim((string)($it['nama_kegiatan'] ?? '')), 0, 255);
                        $kr  = mb_substr(trim((string)($it['kode_rekening'] ?? '')), 0, 40);
                        $nrRaw = trim((string)($it['nama_rekening'] ?? ''));
                        if ($nrRaw === '' && $kr !== '' && isset($rekMapImp[$kr])) {
                            $nrRaw = $rekMapImp[$kr];
                        }
                        $nr  = mb_substr($nrRaw, 0, 255);
                        $ki  = mb_substr(trim((string)($it['kode_item'] ?? '')), 0, 20);
                        $jb  = mb_substr(trim((string)($it['jenis_belanja'] ?? 'Belanja Operasi')), 0, 40) ?: 'Belanja Operasi';
                        mysqli_stmt_bind_param($st, 'iiisisssssssi', $school_id, $impTahun, $impBulan, $src, $nu, $kk, $nk, $kr, $nr, $ki, $ur, $jb, $ang);
                        if (mysqli_stmt_execute($st)) {
                            $inserted++;
                            $totAnggaran += $ang;
                        }
                    }
                    mysqli_stmt_close($st);
                }

                // Sinkronkan Tahun Anggaran, Pagu, Kepsek, Bendahara & Komite ke Pengaturan BOSP
                if ($syncSet && $inserted > 0) {
                    $qSumAll = @mysqli_query($koneksi, "SELECT COALESCE(SUM(anggaran),0) AS tot FROM bosp_rkas WHERE $schWhere AND tahun = $impTahun");
                    $sumAllDb = $qSumAll ? (int)(mysqli_fetch_assoc($qSumAll)['tot'] ?? 0) : 0;
                    $basePaguKeep = $impBulan > 0 ? (int)$cfg['pagu_tahunan'] : 0;
                    $newPagu = max($basePaguKeep, $sumAllDb, $totAnggaran, (int)($meta['total_penerimaan'] ?? 0));
                    $newKep  = mb_substr(trim((string)($meta['kepsek_nama'] ?? '')), 0, 150) ?: $cfg['kepsek_nama'];
                    $newKNip = mb_substr(trim((string)($meta['kepsek_nip'] ?? '')), 0, 60) ?: $cfg['kepsek_nip'];
                    $newBen  = mb_substr(trim((string)($meta['bendahara_nama'] ?? '')), 0, 150) ?: $cfg['bendahara_nama'];
                    $newBNip = mb_substr(trim((string)($meta['bendahara_nip'] ?? '')), 0, 60) ?: $cfg['bendahara_nip'];
                    $newKom  = mb_substr(trim((string)($meta['komite_nama'] ?? '')), 0, 150) ?: $cfg['komite_nama'];

                    $stSet = mysqli_prepare(
                        $koneksi,
                        "INSERT INTO bosp_setting
                         (school_id, tahun_anggaran, nama_bank, cabang_bank, no_rekening_sekolah, nama_rekening_sekolah, npwp_sekolah, pagu_tahunan, kepsek_nama, kepsek_nip, kepsek_nik, kepsek_hp, bendahara_nama, bendahara_nip, bendahara_nik, bendahara_hp, operator_nama, operator_nip, komite_nama)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE
                           tahun_anggaran=VALUES(tahun_anggaran), pagu_tahunan=VALUES(pagu_tahunan),
                           kepsek_nama=VALUES(kepsek_nama), kepsek_nip=VALUES(kepsek_nip),
                           bendahara_nama=VALUES(bendahara_nama), bendahara_nip=VALUES(bendahara_nip),
                           komite_nama=VALUES(komite_nama)"
                    );
                    if ($stSet) {
                        mysqli_stmt_bind_param(
                            $stSet,
                            'iisssssisssssssssss',
                            $school_id, $impTahun, $cfg['nama_bank'], $cfg['cabang_bank'], $cfg['no_rekening_sekolah'],
                            $cfg['nama_rekening_sekolah'], $cfg['npwp_sekolah'], $newPagu,
                            $newKep, $newKNip, $cfg['kepsek_nik'], $cfg['kepsek_hp'],
                            $newBen, $newBNip, $cfg['bendahara_nik'], $cfg['bendahara_hp'],
                            $cfg['operator_nama'], $cfg['operator_nip'], $newKom
                        );
                        @mysqli_stmt_execute($stSet);
                        mysqli_stmt_close($stSet);
                        $cfg = bosp_get_setting($koneksi, $school_id, $school_ctx, $kop);
                    }
                }

                // Otomatis catat penerimaan non-nol ke BKU jika belum tercatat
                $addedMasuk = 0;
                if ($autoMasuk && $inserted > 0 && $penerimaanIn) {
                    $stIn = mysqli_prepare(
                        $koneksi,
                        "INSERT INTO bosp_transaksi
                         (school_id, tahun, jenis, tahap, tanggal, no_bukti, uraian, cara_bayar, nominal_bruto, status_pajak, created_by)
                         VALUES (?, ?, 'terima', ?, ?, ?, ?, 'Non-Tunai / Bank', ?, 'none', NULLIF(?,0))"
                    );
                    if ($stIn) {
                        foreach ($penerimaanIn as $pr) {
                            if (!is_array($pr)) continue;
                            $pNom = max(0, (int)($pr['jumlah'] ?? 0));
                            $pSrc = mb_substr(trim((string)($pr['nama'] ?? '')), 0, 40);
                            if ($pNom <= 0 || $pSrc === '') continue;
                            $pSrcEsc = mysqli_real_escape_string($koneksi, $pSrc);
                            $qDup = @mysqli_query($koneksi, "SELECT id_trx FROM bosp_transaksi WHERE $schWhere AND tahun=$impTahun AND jenis='terima' AND tahap='$pSrcEsc' AND nominal_bruto=$pNom LIMIT 1");
                            if ($qDup && mysqli_num_rows($qDup) > 0) continue;
                            $tglIn = $impTahun === (int)date('Y') ? date('Y-m-d') : ($impTahun . '-01-15');
                            $noIn  = bosp_next_bukti_no($koneksi, $school_id, $tglIn, 'terima');
                            $urIn  = 'Penerimaan ' . $pSrc . (!empty($pr['kode']) ? ' (' . $pr['kode'] . ')' : '') . ' sesuai Kertas Kerja RKAS TA ' . $impTahun;
                            mysqli_stmt_bind_param($stIn, 'iissssii', $school_id, $impTahun, $pSrc, $tglIn, $noIn, $urIn, $pNom, $uidBy);
                            if (mysqli_stmt_execute($stIn)) $addedMasuk++;
                        }
                        mysqli_stmt_close($stIn);
                    }
                }

                bosp_recalc_rkas_realisasi($koneksi, $school_id, $impTahun);
                if ($inserted > 0) {
                    $bulan = $impBulan;
                    if (count($savedSrcs) === 1) $sumber = array_key_first($savedSrcs);
                }
                $slotLbl = $impBulan > 0 ? ('Bulan ' . bosp_bulan_nama($impBulan)) : 'Tahunan (1 Tahun)';
                $srcSavedLbl = $savedSrcs ? implode(' & ', array_keys($savedSrcs)) : 'BOSP';
                $extraTxt = $addedMasuk > 0 ? " & {$addedMasuk} penerimaan BKU otomatis tercatat." : '.';
                $pesan = "Berhasil menyimpan {$inserted} item RAPBS [{$srcSavedLbl}] TA {$impTahun} ke Folder {$slotLbl} (Total " . bosp_rupiah($totAnggaran) . ")" . $extraTxt;
                $tipe = $inserted > 0 ? 'success' : 'error';
            } catch (Throwable $e) {
                error_log('[bosp/index import_rkas] ' . $e->getMessage());
                $pesan = 'Gagal mengimpor data Kertas Kerja RKAS.';
                $tipe = 'error';
            }
        }
    } elseif ($aksi === 'checkout_rkas_multi') {
        $srcMode = ($_POST['checkout_source'] ?? 'rkas') === 'invoice' ? 'invoice' : 'rkas';
        $tab     = $srcMode === 'invoice' ? 'invoice' : 'rkas';
        $tglCo   = trim((string)($_POST['tanggal'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglCo)) $tglCo = date('Y-m-d');
        $yrCo    = (int)date('Y', strtotime($tglCo) ?: time());
        $thpCo   = mb_substr(trim((string)($_POST['tahap'] ?? 'BOSP Reguler')), 0, 40);
        $noInv   = mb_substr(trim((string)($_POST['no_invoice'] ?? '')), 0, 120);
        $idRekCo = max(0, (int)($_POST['id_rekanan'] ?? 0));
        $penNm   = mb_substr(trim((string)($_POST['penerima_nama'] ?? '')), 0, 160);
        $penAlm  = mb_substr(trim((string)($_POST['penerima_alamat'] ?? '')), 0, 255);
        $penHp   = mb_substr(trim((string)($_POST['penerima_hp'] ?? '')), 0, 30);
        $penNpwp = mb_substr(trim((string)($_POST['penerima_npwp'] ?? '')), 0, 40);
        $bankNm  = mb_substr(trim((string)($_POST['nama_bank'] ?? ($cfg['nama_bank'] ?: 'Bank BJB'))), 0, 100);
        $noRekCo = mb_substr(trim((string)($_POST['no_rekening'] ?? '')), 0, 60);
        $jnsTf   = stripos((string)($_POST['jenis_transfer'] ?? ''), 'VA') !== false || (stripos($noRekCo, '1845') === 0) ? 'VA' : 'Rekening Bank';
        $atasNm  = mb_substr(trim((string)($_POST['atas_nama'] ?? '')), 0, 160);
        $autoSaveVa = !empty($_POST['auto_save_va']);
        $buatSi     = !empty($_POST['buat_si']);
        $batchRaw   = json_decode((string)($_POST['batch_invoices_json'] ?? '[]'), true);
        $rawSplit   = json_decode((string)($_POST['split_items_json'] ?? '[]'), true);

        // Bangun daftar invoice: dari Multi-Invoice Batch (?tab=invoice) ATAU single checkout (#rkasCheckoutModal)
        $invoiceList = [];
        if (is_array($batchRaw) && $batchRaw) {
            foreach ($batchRaw as $bInv) {
                if (!is_array($bInv) || empty($bInv['items']) || !is_array($bInv['items'])) continue;
                $tglI = trim((string)($bInv['tanggal'] ?? date('Y-m-d')));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglI)) $tglI = date('Y-m-d');
                $noRekI = mb_substr(trim((string)($bInv['no_rekening'] ?? '')), 0, 60);
                $jnsI = (stripos((string)($bInv['jenis_transfer'] ?? ''), 'VA') !== false || stripos($noRekI, '1845') === 0) ? 'VA' : 'Rekening Bank';
                $invoiceList[] = [
                    'tanggal'        => $tglI,
                    'tahap'          => mb_substr(trim((string)($bInv['tahap'] ?? 'BOSP Reguler')), 0, 40),
                    'no_invoice'     => mb_substr(trim((string)($bInv['no_invoice'] ?? '')), 0, 120),
                    'id_rekanan'     => max(0, (int)($bInv['id_rekanan'] ?? 0)),
                    'penerima_nama'  => mb_substr(trim((string)($bInv['penerima_nama'] ?? '')), 0, 160),
                    'penerima_alamat'=> mb_substr(trim((string)($bInv['penerima_alamat'] ?? '')), 0, 255),
                    'penerima_hp'    => mb_substr(trim((string)($bInv['penerima_hp'] ?? '')), 0, 30),
                    'penerima_npwp'  => mb_substr(trim((string)($bInv['penerima_npwp'] ?? '')), 0, 40),
                    'nama_bank'      => mb_substr(trim((string)($bInv['nama_bank'] ?? ($cfg['nama_bank'] ?: 'Bank BJB'))), 0, 100),
                    'no_rekening'    => $noRekI,
                    'jenis_transfer' => $jnsI,
                    'atas_nama'      => mb_substr(trim((string)($bInv['atas_nama'] ?? '')), 0, 160),
                    'ppn_info'       => $parseNominal($bInv['ppn_info'] ?? 0),
                    'pph22_info'     => $parseNominal($bInv['pph22_info'] ?? 0),
                    'ket_si'         => mb_substr(trim((string)($bInv['ket_si'] ?? '')), 0, 500),
                    'items'          => $bInv['items'],
                ];
            }
        } elseif (is_array($rawSplit) && $rawSplit) {
            $noRekSingle = mb_substr(trim((string)($_POST['no_rekening'] ?? '')), 0, 60);
            $jnsSingle = (stripos((string)($_POST['jenis_transfer'] ?? ''), 'VA') !== false || stripos($noRekSingle, '1845') === 0) ? 'VA' : 'Rekening Bank';
            $invoiceList[] = [
                'tanggal'         => $tglCo,
                'tahap'           => $thpCo,
                'no_invoice'      => $noInv,
                'id_rekanan'      => $idRekCo,
                'penerima_nama'   => $penNm,
                'penerima_alamat' => $penAlm,
                'penerima_hp'     => $penHp,
                'penerima_npwp'   => $penNpwp,
                'nama_bank'       => $bankNm,
                'no_rekening'     => $noRekCo,
                'jenis_transfer'  => $jnsSingle,
                'atas_nama'       => $atasNm,
                'ppn_info'        => $ppnInfo,
                'pph22_info'      => $pphInfo,
                'ket_si'          => '',
                'items'           => $rawSplit,
            ];
        }

        // Validasi & rapikan item setiap invoice
        $normalizedInvoices = [];
        foreach ($invoiceList as $invObj) {
            $cleanIts = [];
            foreach ($invObj['items'] as $sp) {
                if (!is_array($sp)) continue;
                $nm = trim((string)($sp['nama'] ?? ''));
                $qty = max(0.01, (float)($sp['qty'] ?? 1));
                $sat = trim((string)($sp['satuan'] ?? 'pcs')) ?: 'pcs';
                $sub = max(0, (int)($sp['subtotal'] ?? 0));
                $hrg = max(0, (int)($sp['harga'] ?? 0));
                if ($sub <= 0 && $hrg > 0) $sub = (int)round($qty * $hrg);
                if ($hrg <= 0 && $sub > 0) $hrg = (int)round($sub / $qty);
                if ($nm === '' || $sub <= 0) continue;
                $cleanIts[] = [
                    'nama'          => $nm,
                    'qty'           => $qty,
                    'satuan'        => $sat,
                    'harga'         => $hrg,
                    'subtotal'      => $sub,
                    'id_rkas'       => max(0, (int)($sp['id_rkas'] ?? 0)),
                    'kode_kegiatan' => trim((string)($sp['kode_kegiatan'] ?? '')),
                    'nama_kegiatan' => trim((string)($sp['nama_kegiatan'] ?? '')),
                    'kode_rekening' => trim((string)($sp['kode_rekening'] ?? '')),
                    'nama_rekening' => trim((string)($sp['nama_rekening'] ?? '')),
                    'sumber_dana'   => trim((string)($sp['sumber_dana'] ?? $invObj['tahap'])) ?: $invObj['tahap'],
                ];
            }
            if ($cleanIts) {
                $invObj['items'] = $cleanIts;
                $normalizedInvoices[] = $invObj;
            }
        }

        if (!$normalizedInvoices) {
            $pesan = 'Tidak ada rincian barang/jasa valid yang dapat diproses.';
            $tipe = 'error';
        } else {
            // Cache rekening existing untuk auto-save VA anti-duplikat
            $vaToRekId = [];
            if ($autoSaveVa) {
                $qFind = @mysqli_query($koneksi, "SELECT id_rekanan, no_rekening FROM bosp_rekanan WHERE $schWhere");
                if ($qFind) {
                    while ($rf = mysqli_fetch_assoc($qFind)) {
                        $dKey = preg_replace('/[^0-9]/', '', (string)$rf['no_rekening']);
                        if ($dKey !== '') $vaToRekId[$dKey] = (int)$rf['id_rekanan'];
                    }
                }
            }
            $stBk = $autoSaveVa ? mysqli_prepare($koneksi, "INSERT INTO bosp_rekanan (school_id, kategori, nama_penerima, jenis_transfer, nama_bank, no_rekening, atas_nama, npwp, alamat, no_hp) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)") : null;

            $baseBukti = trim((string)($_POST['no_bukti_prefix'] ?? ''));
            if ($baseBukti === '') $baseBukti = bosp_next_bukti_no($koneksi, $school_id, $normalizedInvoices[0]['tanggal'], 'belanja');
            $nextBuktiFn = function (int $offset) use ($baseBukti): string {
                if ($offset === 0) return mb_substr($baseBukti, 0, 80);
                if (preg_match('/^(.*?)(\d+)([^\d]*)$/', $baseBukti, $bm)) {
                    $numStr = str_pad((string)((int)$bm[2] + $offset), strlen($bm[2]), '0', STR_PAD_LEFT);
                    return mb_substr($bm[1] . $numStr . $bm[3], 0, 80);
                }
                return mb_substr($baseBukti . '-' . ($offset + 1), 0, 80);
            };

            $createdBukti = [];
            $siBuckets = [];
            $siOrder = [];
            $allSources = [];
            $touchedYears = [];
            $totalCheckout = 0;
            $grpOffset = 0;

            try {
                $stTrx = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_transaksi
                     (school_id, tahun, jenis, tahap, tanggal, no_bukti, kode_kegiatan, kode_rekening, jenis_belanja, uraian, id_rekanan, penerima_nama, penerima_alamat, penerima_npwp, cara_bayar, nominal_bruto, ppn, pph_jenis, pph_nilai, status_pajak, ntpn, tgl_setor_pajak, items_json, rkas_links_json, catatan, created_by)
                     VALUES (?, ?, 'belanja', ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0), ?, ?, ?, ?, ?, 0, '', 0, 'none', '', NULL, ?, ?, ?, NULLIF(?,0))"
                );

                foreach ($normalizedInvoices as $invIdx => $inv) {
                    $idRekInv = (int)$inv['id_rekanan'];
                    $noRekInv = $inv['no_rekening'];
                    $penNmInv = $inv['penerima_nama'];
                    $bankInv  = $inv['nama_bank'];
                    $jnsInv   = $inv['jenis_transfer'];
                    $atasInv  = $inv['atas_nama'];
                    $vaDigits = preg_replace('/[^0-9]/', '', $noRekInv);

                    if ($autoSaveVa && $penNmInv !== '' && $noRekInv !== '') {
                        if ($vaDigits !== '' && isset($vaToRekId[$vaDigits])) {
                            $idRekInv = $vaToRekId[$vaDigits];
                        } elseif ($stBk) {
                            $ktNew = 'toko';
                            mysqli_stmt_bind_param($stBk, 'isssssssss', $school_id, $ktNew, $penNmInv, $jnsInv, $bankInv, $noRekInv, $atasInv, $inv['penerima_npwp'], $inv['penerima_alamat'], $inv['penerima_hp']);
                            if (mysqli_stmt_execute($stBk)) {
                                $idRekInv = (int)mysqli_insert_id($koneksi);
                                if ($vaDigits !== '') $vaToRekId[$vaDigits] = $idRekInv;
                            }
                        }
                    }

                    $tglI = $inv['tanggal'];
                    $yrI  = (int)date('Y', strtotime($tglI) ?: time());
                    $touchedYears[$yrI] = true;
                    $caraI = ($jnsInv === 'VA' || stripos($penNmInv . ' ' . $atasInv, 'siplah') !== false) ? 'SIPLah Transfer' : 'Non-Tunai / Bank';
                    $taxNoteI = ($inv['ppn_info'] > 0 || $inv['pph22_info'] > 0)
                        ? (' · Pajak SIPLah dipungut/disetor marketplace (PPN info ' . bosp_rupiah($inv['ppn_info']) . ($inv['pph22_info'] > 0 ? ', PPh22 info ' . bosp_rupiah($inv['pph22_info']) : '') . ')')
                        : '';

                    // Pecah per Kode Kegiatan + Kode Rekening dalam Invoice ini
                    $groups = [];
                    $catLabelsI = [];
                    $invSum = 0;
                    $itemDetailParts = [];
                    foreach ($inv['items'] as $it) {
                        $gk = ($it['kode_kegiatan'] ?: '-') . '|' . ($it['kode_rekening'] ?: '-') . '|' . $it['sumber_dana'];
                        if (!isset($groups[$gk])) {
                            $groups[$gk] = [
                                'kode_kegiatan' => $it['kode_kegiatan'],
                                'nama_kegiatan' => $it['nama_kegiatan'],
                                'kode_rekening' => $it['kode_rekening'],
                                'nama_rekening' => $it['nama_rekening'],
                                'sumber_dana'   => $it['sumber_dana'],
                                'items'         => [],
                                'rkas_alloc'    => [],
                                'bruto'         => 0,
                            ];
                        }
                        $groups[$gk]['items'][] = [
                            'nama'   => $it['nama'],
                            'qty'    => $it['qty'],
                            'satuan' => $it['satuan'],
                            'harga'  => $it['harga'],
                        ];
                        if ($it['id_rkas'] > 0) {
                            $ridK = $it['id_rkas'];
                            $groups[$gk]['rkas_alloc'][$ridK] = ($groups[$gk]['rkas_alloc'][$ridK] ?? 0) + $it['subtotal'];
                        }
                        $groups[$gk]['bruto'] += $it['subtotal'];
                        $invSum += $it['subtotal'];
                        $totalCheckout += $it['subtotal'];
                        $allSources[$it['sumber_dana']] = true;

                        $shortCat = trim((string)preg_replace('/^Belanja\s+(?:Alat\/Bahan\s+untuk\s+Kegiatan\s+Kantor[-\s]*|Bahan[-\s]*)/i', '', $it['nama_rekening'] ?: ''));
                        $catLabelsI[$shortCat !== '' ? $shortCat : $it['nama']] = true;
                        $qtyStr = ((float)$it['qty'] == (int)$it['qty']) ? (string)(int)$it['qty'] : rtrim(rtrim(number_format((float)$it['qty'], 2, '.', ''), '0'), '.');
                        $itemDetailParts[] = $it['nama'] . ' ' . $qtyStr . ' ' . $it['satuan'];
                    }

                    if ($stTrx) {
                        foreach ($groups as $g) {
                            $nbG   = $nextBuktiFn($grpOffset++);
                            $kegG  = mb_substr($g['kode_kegiatan'] . ($g['nama_kegiatan'] !== '' ? ' — ' . $g['nama_kegiatan'] : ''), 0, 120);
                            $rekG  = mb_substr($g['kode_rekening'] . ($g['nama_rekening'] !== '' ? ' — ' . $g['nama_rekening'] : ''), 0, 120);
                            $jBelG = strpos($g['kode_rekening'], '5.2.') === 0 ? 'Belanja Modal' : 'Belanja Barang & Jasa';
                            $itemNames = array_map(function ($x) { return $x['nama']; }, $g['items']);
                            $shortRekNm = trim((string)preg_replace('/^Belanja\s+(?:Alat\/Bahan\s+untuk\s+Kegiatan\s+Kantor[-\s]*|Bahan[-\s]*)/i', '', $g['nama_rekening']));
                            $urG = ($shortRekNm !== '' ? ($shortRekNm . ': ') : '') . implode(', ', array_slice($itemNames, 0, 4)) . (count($itemNames) > 4 ? ', dll' : '');
                            $urG = mb_substr($urG ?: ($penNmInv ?: 'Belanja BOSP'), 0, 255);
                            $thpG = mb_substr($g['sumber_dana'] ?: $inv['tahap'], 0, 40);
                            $brutoG = (int)$g['bruto'];
                            $itemsJsonG = json_encode($g['items'], JSON_UNESCAPED_UNICODE);
                            $linksArrG = [];
                            foreach ($g['rkas_alloc'] as $ridA => $nomA) {
                                $linksArrG[] = ['id_rkas' => (int)$ridA, 'nominal' => (int)$nomA];
                            }
                            $linksJsonG = $linksArrG ? json_encode($linksArrG, JSON_UNESCAPED_UNICODE) : null;
                            $catG = trim(($noRekInv !== '' ? "{$jnsInv} {$bankInv}: {$noRekInv}" : 'Transfer VA') . ($inv['no_invoice'] !== '' ? " · Invoice: {$inv['no_invoice']}" : '') . $taxNoteI);

                            mysqli_stmt_bind_param(
                                $stTrx,
                                'iisssssssissssisssi',
                                $school_id, $yrI, $thpG, $tglI, $nbG, $kegG, $rekG, $jBelG, $urG,
                                $idRekInv, $penNmInv, $inv['penerima_alamat'], $inv['penerima_npwp'], $caraI, $brutoG,
                                $itemsJsonG, $linksJsonG, $catG, $uidBy
                            );
                            if (mysqli_stmt_execute($stTrx)) {
                                $createdBukti[] = $nbG;
                            }
                        }
                    }

                    // 1 baris Standing Instruction per VA unik (atau per invoice)
                    $ketDefaultSi = $inv['ket_si'] !== '' ? $inv['ket_si'] : implode(', ', $itemDetailParts);
                    $siKey = $vaDigits !== '' ? ('VA:' . $vaDigits) : ('INV:' . $invIdx);
                    if (!isset($siBuckets[$siKey])) {
                        $siBuckets[$siKey] = [
                            'nama'           => $penNmInv ?: 'Penyedia / Toko',
                            'bank'           => $bankInv ?: ($cfg['nama_bank'] ?: 'Bank BJB'),
                            'rekening'       => $noRekInv ?: '-',
                            'jenis_transfer' => $jnsInv,
                            'atas_nama'      => $atasInv,
                            'uraian_list'    => [$ketDefaultSi],
                            'nominal'        => $invSum,
                        ];
                        $siOrder[] = $siKey;
                    } else {
                        $siBuckets[$siKey]['nominal'] += $invSum;
                        if ($ketDefaultSi !== '' && !in_array($ketDefaultSi, $siBuckets[$siKey]['uraian_list'], true)) {
                            $siBuckets[$siKey]['uraian_list'][] = $ketDefaultSi;
                        }
                    }
                }

                if ($stBk) mysqli_stmt_close($stBk);
                if ($stTrx) mysqli_stmt_close($stTrx);

                if (!$createdBukti) {
                    $pesan = 'Gagal menyimpan pemecahan SPJ per kode rekening ke database.';
                    $tipe = 'error';
                } else {
                    foreach (array_keys($touchedYears) as $yrSync) {
                        bosp_recalc_rkas_realisasi($koneksi, $school_id, (int)$yrSync);
                    }
                    $msgParts = [count($normalizedInvoices) . ' Invoice → ' . count($createdBukti) . ' dokumen SPJ/BKU dibuat (' . implode(', ', $createdBukti) . ')'];

                    if ($buatSi) {
                        $tglSiUse = $normalizedInvoices[0]['tanggal'];
                        $yrSiUse  = (int)date('Y', strtotime($tglSiUse) ?: time());
                        $noSiCo   = bosp_next_si_nomor($koneksi, $school_id, $kop, $tglSiUse);
                        $lampCo   = '1 lampiran';
                        $perCo    = 'Standing Instruction';
                        $bankTujuanCo = mb_substr($cfg['nama_bank'] . ($cfg['cabang_bank'] !== '' ? ' ' . $cfg['cabang_bank'] : ''), 0, 160);
                        $sumListSrc = array_keys($allSources);
                        $sumberCo = mb_substr('Dana ' . (count($sumListSrc) === 1 ? $sumListSrc[0] : 'BOSP') . ' Tahun Anggaran ' . $yrSiUse, 0, 160);
                        $tujCo    = 'Operasional / Pengelolaan Sekolah';
                        $invNos = array_values(array_filter(array_map(function ($x) { return $x['no_invoice']; }, $normalizedInvoices)));
                        $catSiCo  = count($siOrder) . ' VA untuk ' . count($createdBukti) . ' SPJ/Rekening (' . implode(', ', $createdBukti) . ')' . ($invNos ? (' · Inv: ' . implode(', ', $invNos)) : '');

                        $siArrCo = [];
                        foreach ($siOrder as $sk) {
                            $bk = $siBuckets[$sk];
                            $siArrCo[] = [
                                'nama'           => $bk['nama'],
                                'bank'           => $bk['bank'],
                                'rekening'       => $bk['rekening'],
                                'jenis_transfer' => $bk['jenis_transfer'],
                                'atas_nama'      => $bk['atas_nama'],
                                'uraian'         => implode(' + ', array_filter($bk['uraian_list'])) ?: 'Pembayaran BOSP',
                                'nominal'        => $bk['nominal'],
                                'from_spj'       => true,
                            ];
                        }
                        $siJsonCo = json_encode($siArrCo, JSON_UNESCAPED_UNICODE);

                        $stSi = mysqli_prepare($koneksi, "INSERT INTO bosp_si (school_id, tahun, nomor_surat, tanggal_surat, lampiran, perihal, bank_tujuan, sumber_dana, tujuan_penggunaan, total_nominal, catatan, items_json, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))");
                        if ($stSi) {
                            mysqli_stmt_bind_param($stSi, 'iisssssssissi', $school_id, $yrSiUse, $noSiCo, $tglSiUse, $lampCo, $perCo, $bankTujuanCo, $sumberCo, $tujCo, $totalCheckout, $catSiCo, $siJsonCo, $uidBy);
                            if (mysqli_stmt_execute($stSi)) {
                                $newSiId = (int)mysqli_insert_id($koneksi);
                                $_GET['edit_si'] = $newSiId;
                                $msgParts[] = '1 Standing Instruction ' . $noSiCo . ' (' . count($siArrCo) . ' baris VA · ' . bosp_rupiah($totalCheckout) . ')';
                                $tab = 'si';
                            }
                            mysqli_stmt_close($stSi);
                        }
                    } else {
                        $tab = 'spj';
                    }

                    $pesan = 'Sukses! ' . implode(' + ', $msgParts) . '. Realisasi & sisa pagu RKAS ikut terupdate.';
                    $tipe = 'success';
                }
            } catch (Throwable $e) {
                error_log('[bosp/index checkout_rkas_multi] ' . $e->getMessage());
                $pesan = 'Gagal memproses transaksi multi-rekening VA.';
                $tipe = 'error';
            }
        }
    } elseif ($aksi === 'tandai_rkas_status') {
        $tab = 'rkas';
        $rid = max(0, (int)($_POST['id_rkas'] ?? 0));
        $stVal = in_array(($_POST['status_spj'] ?? ''), ['belum', 'sebagian', 'selesai'], true) ? (string)$_POST['status_spj'] : 'selesai';
        if ($rid > 0) {
            try {
                if ($stVal === 'selesai') {
                    @mysqli_query($koneksi, "UPDATE bosp_rkas SET status_spj='selesai', realisasi=GREATEST(realisasi, anggaran) WHERE id_rkas=$rid AND $schWhere LIMIT 1");
                } elseif ($stVal === 'belum') {
                    @mysqli_query($koneksi, "UPDATE bosp_rkas SET status_spj='belum', realisasi=0 WHERE id_rkas=$rid AND $schWhere LIMIT 1");
                }
                $pesan = 'Status realisasi item RKAS diperbarui.';
                $tipe = 'success';
            } catch (Throwable $ignored) {}
        }
    } elseif ($aksi === 'hapus_rkas_item') {
        $tab = 'rkas';
        $rid = max(0, (int)($_POST['del_id_rkas'] ?? 0));
        if ($rid > 0) {
            @mysqli_query($koneksi, "DELETE FROM bosp_rkas WHERE id_rkas = $rid AND $schWhere LIMIT 1");
            $pesan = 'Baris item RKAS dihapus.';
            $tipe = 'success';
        }
    } elseif ($aksi === 'hapus_rkas_bulan') {
        $tab = 'rkas';
        $delBln = max(0, min(12, (int)($_POST['del_rkas_bulan'] ?? 0)));
        $delSrc = trim((string)($_POST['del_rkas_sumber'] ?? ''));
        $delSrcCond = ($delSrc !== '' && strcasecmp($delSrc, 'Semua') !== 0)
            ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'sumber_dana', $delSrc)) : '';
        @mysqli_query($koneksi, "DELETE FROM bosp_rkas WHERE $schWhere AND tahun = $tahun AND bulan = $delBln $delSrcCond");
        $lblHps = bosp_rkas_bulan_label($delBln) . ($delSrc !== '' && strcasecmp($delSrc, 'Semua') !== 0 ? (' (' . $delSrc . ')') : '');
        $pesan = "Data RAPBS TA {$tahun} slot {$lblHps} berhasil dihapus.";
        $tipe = 'success';
    } elseif ($aksi === 'hapus_rkas_tahun') {
        $tab = 'rkas';
        $delSrc = trim((string)($_POST['del_rkas_sumber'] ?? ''));
        $delSrcCond = ($delSrc !== '' && strcasecmp($delSrc, 'Semua') !== 0)
            ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'sumber_dana', $delSrc)) : '';
        @mysqli_query($koneksi, "DELETE FROM bosp_rkas WHERE $schWhere AND tahun = $tahun $delSrcCond");
        $pesan = ($delSrc !== '' && strcasecmp($delSrc, 'Semua') !== 0)
            ? "Seluruh daftar item RKAS {$delSrc} TA {$tahun} berhasil dibersihkan."
            : "Seluruh daftar item RKAS TA {$tahun} berhasil dibersihkan.";
        $tipe = 'success';
    } elseif ($aksi === 'import_arkas') {
        $reqTabB = trim((string)($_POST['active_tab'] ?? 'bku'));
        $tab = in_array($reqTabB, ['ops', 'bku'], true) ? $reqTabB : 'bku';
        $rows = json_decode((string)($_POST['arkas_rows_json'] ?? '[]'), true);
        $arkasSrcRaw = trim((string)($_POST['arkas_sumber'] ?? ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler')));
        if ($arkasSrcRaw === '' || strcasecmp($arkasSrcRaw, 'Semua') === 0) $arkasSrcRaw = 'BOSP Reguler';
        $arkasSrc = mb_substr(bosp_normalize_sumber_dana($arkasSrcRaw), 0, 40);
        $skipDuplicates = !isset($_POST['skip_duplicates']) || $_POST['skip_duplicates'] === '1';
        $syncPejabatBku = isset($_POST['sync_pejabat_bku']) && $_POST['sync_pejabat_bku'] === '1';
        $bkuMetaPost = json_decode((string)($_POST['bku_meta_json'] ?? '{}'), true);

        if (!is_array($rows) || !$rows) {
            $pesan = 'Tidak ada baris BKU valid yang dipilih untuk diimpor.';
            $tipe = 'error';
        } else {
            $imported = 0;
            $importedIn = 0;
            $importedOut = 0;
            $skippedDup = 0;
            $touchedYears = [];
            try {
                $existingKeys = [];
                if ($skipDuplicates) {
                    $qExB = @mysqli_query($koneksi, "SELECT jenis, tanggal, no_bukti, nominal_bruto FROM bosp_transaksi WHERE $schWhere");
                    if ($qExB) {
                        while ($rx = mysqli_fetch_assoc($qExB)) {
                            $kA = strtolower(trim((string)$rx['jenis']) . '|' . trim((string)$rx['tanggal']) . '|' . trim((string)$rx['no_bukti']) . '|' . (int)$rx['nominal_bruto']);
                            $kB = strtolower(trim((string)$rx['jenis']) . '|' . trim((string)$rx['tanggal']) . '|' . (int)$rx['nominal_bruto']);
                            $existingKeys[$kA] = true;
                            $existingKeys[$kB] = true;
                        }
                    }
                }
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_transaksi
                     (school_id, tahun, jenis, tahap, tanggal, no_bukti, kode_kegiatan, kode_rekening, jenis_belanja, uraian, cara_bayar, nominal_bruto, ppn, pph_jenis, pph_nilai, status_pajak, catatan, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))"
                );
                if ($st) {
                    foreach ($rows as $row) {
                        if (!is_array($row)) continue;
                        $jns = ($row['jenis'] ?? 'belanja') === 'terima' ? 'terima' : 'belanja';
                        $tgl = trim((string)($row['tanggal'] ?? date('Y-m-d')));
                        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = date('Y-m-d');
                        $yr  = (int)date('Y', strtotime($tgl) ?: time());
                        $nbRaw = trim((string)($row['no_bukti'] ?? ''));
                        $nb  = mb_substr($nbRaw !== '' ? $nbRaw : bosp_next_bukti_no($koneksi, $school_id, $tgl, $jns), 0, 80);
                        $keg = mb_substr(trim((string)($row['kode_kegiatan'] ?? '')), 0, 120);
                        $rek = mb_substr(trim((string)($row['kode_rekening'] ?? '')), 0, 120);
                        $ur  = mb_substr(trim((string)($row['uraian'] ?? 'Transaksi ARKAS')), 0, 255);
                        $nom = max(0, (int)($row['nominal'] ?? 0));
                        if ($ur === '' || $nom <= 0) continue;

                        if ($skipDuplicates) {
                            $kChk1 = strtolower($jns . '|' . $tgl . '|' . $nb . '|' . $nom);
                            $kChk2 = strtolower($jns . '|' . $tgl . '|' . $nom);
                            if (isset($existingKeys[$kChk1]) || ($nbRaw === '' && isset($existingKeys[$kChk2]))) {
                                $skippedDup++;
                                continue;
                            }
                            $existingKeys[$kChk1] = true;
                        }

                        $jBel = ($jns === 'belanja' && strpos($rek, '5.2.') === 0) ? 'Belanja Modal' : 'Barang & Jasa';
                        $isSipRow = !empty($row['is_siplah']) || bosp_is_siplah_trx(['cara_bayar' => (string)($row['cara_bayar'] ?? ''), 'uraian' => $ur]);
                        $caraB = mb_substr(trim((string)($row['cara_bayar'] ?? ($isSipRow ? 'SIPLah Transfer' : 'Non-Tunai / Bank'))), 0, 30);
                        $ppnV  = ($jns === 'belanja') ? max(0, (int)($row['ppn'] ?? 0)) : 0;
                        $pphJ  = ($jns === 'belanja') ? mb_substr(trim((string)($row['pph_jenis'] ?? '')), 0, 30) : '';
                        $pphV  = ($jns === 'belanja') ? max(0, (int)($row['pph_nilai'] ?? 0)) : 0;
                        $stPjk = 'none';
                        if ($ppnV + $pphV > 0) {
                            $candSt = trim((string)($row['status_pajak'] ?? 'belum_setor'));
                            $stPjk = in_array($candSt, ['belum_setor', 'sudah_setor'], true) ? $candSt : 'belum_setor';
                        }
                        $catB = trim((string)($row['catatan'] ?? ''));

                        mysqli_stmt_bind_param(
                            $st,
                            'iisssssssssiisisssi',
                            $school_id, $yr, $jns, $arkasSrc, $tgl, $nb, $keg, $rek, $jBel, $ur, $caraB, $nom,
                            $ppnV, $pphJ, $pphV, $stPjk, $catB, $uidBy
                        );
                        if (mysqli_stmt_execute($st)) {
                            $imported++;
                            $touchedYears[$yr] = true;
                            if ($jns === 'terima') $importedIn++;
                            else $importedOut++;
                        }
                    }
                    mysqli_stmt_close($st);
                }

                if ($syncPejabatBku && is_array($bkuMetaPost)) {
                    $kpNm = mb_substr(trim((string)($bkuMetaPost['kepsek_nama'] ?? '')), 0, 150);
                    $kpNp = mb_substr(trim((string)($bkuMetaPost['kepsek_nip'] ?? '')), 0, 60);
                    $bdNm = mb_substr(trim((string)($bkuMetaPost['bendahara_nama'] ?? '')), 0, 150);
                    $bdNp = mb_substr(trim((string)($bkuMetaPost['bendahara_nip'] ?? '')), 0, 60);
                    if ($kpNm !== '' || $bdNm !== '') {
                        $setUpd = [];
                        if ($kpNm !== '') $setUpd[] = "kepsek_nama='" . mysqli_real_escape_string($koneksi, $kpNm) . "'";
                        if ($kpNp !== '') $setUpd[] = "kepsek_nip='" . mysqli_real_escape_string($koneksi, $kpNp) . "'";
                        if ($bdNm !== '') $setUpd[] = "bendahara_nama='" . mysqli_real_escape_string($koneksi, $bdNm) . "'";
                        if ($bdNp !== '') $setUpd[] = "bendahara_nip='" . mysqli_real_escape_string($koneksi, $bdNp) . "'";
                        if ($setUpd) {
                            @mysqli_query($koneksi, "UPDATE bosp_setting SET " . implode(', ', $setUpd) . " WHERE $schWhere");
                        }
                    }
                }

                foreach (array_keys($touchedYears) as $yrS) {
                    bosp_recalc_rkas_realisasi($koneksi, $school_id, (int)$yrS);
                }

                $parts = ["Berhasil mengimpor {$imported} baris BKU ({$arkasSrc}): {$importedIn} Penerimaan & {$importedOut} Belanja"];
                if ($skippedDup > 0) $parts[] = "{$skippedDup} baris duplikat dilewati";
                if ($importedOut > 0) $parts[] = "baris belanja langsung masuk ke Tab 🧾 SPJ & A2 (klik ✏️ untuk lengkapi toko & cetak A2/BAST)";
                $pesan = implode(' · ', $parts) . '.';
                $tipe = ($imported > 0 || $skippedDup > 0) ? 'success' : 'error';
            } catch (Throwable $e) {
                error_log('[bosp/index import_arkas] ' . $e->getMessage());
                $pesan = 'Gagal mengimpor baris BKU ARKAS.';
                $tipe = 'error';
            }
        }
    }
}

/* ===== MUAT DATA PENDUKUNG ===== */
bosp_csrf_token();
if (empty($_SESSION['id_tahun_ajaran']) && isset($koneksi) && $koneksi instanceof mysqli && function_exists('ta_aktif')) {
    ta_aktif($koneksi);
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

$guruList = [];
try {
    $qg = @mysqli_query($koneksi, "SELECT id_guru, nama, nip, jabatan FROM guru WHERE status='Aktif' AND $schWhere ORDER BY nama ASC");
    if ($qg) while ($r = mysqli_fetch_assoc($qg)) $guruList[] = $r;
} catch (Throwable $ignored) {}

$rekananList = [];
$editBank = null;
$editBankId = max(0, (int)($_GET['edit_bank'] ?? 0));
$fromBankId = max(0, (int)($_GET['from_bank'] ?? 0));
$prefillBankRow = null;
try {
    $qr = @mysqli_query($koneksi, "SELECT * FROM bosp_rekanan WHERE $schWhere ORDER BY nama_penerima ASC, id_rekanan ASC");
    if ($qr) {
        while ($r = mysqli_fetch_assoc($qr)) {
            if ($editBankId > 0 && (int)$r['id_rekanan'] === $editBankId) $editBank = $r;
            if ($fromBankId > 0 && (int)$r['id_rekanan'] === $fromBankId) $prefillBankRow = $r;
            $rekananList[] = $r;
        }
    }
} catch (Throwable $ignored) {}

$siList = [];
$editSi = null;
$cloneSi = null;
$editSiId = max(0, (int)($_GET['edit_si'] ?? 0));
$cloneSiId = max(0, (int)($_GET['clone_si'] ?? 0));
try {
    $siShowAllYr = !empty($_GET['si_all_yr']);
    $siSrcCond = bosp_si_sumber_sql_clause($koneksi, 'sumber_dana', $sumber);
    $siPickIds = [];
    if ($editSiId > 0) $siPickIds[] = "id_si = $editSiId";
    if ($cloneSiId > 0) $siPickIds[] = "id_si = $cloneSiId";
    $siWhere = $siShowAllYr ? "$schWhere" : "$schWhere AND (tahun = $tahun OR YEAR(tanggal_surat) = $tahun OR tahun = 0)";
    if ($siSrcCond !== '') $siWhere .= " AND $siSrcCond";
    if ($siPickIds) $siWhere = "($siWhere) OR ($schWhere AND (" . implode(' OR ', $siPickIds) . "))";
    $qsi = @mysqli_query($koneksi, "SELECT * FROM bosp_si WHERE $siWhere ORDER BY tanggal_surat DESC, id_si DESC LIMIT 120");
    $siTotalYearCount = 0;
    try {
        $qSiAll = @mysqli_query($koneksi, "SELECT COUNT(*) AS c FROM bosp_si WHERE $schWhere");
        if ($qSiAll && ($rSiAll = mysqli_fetch_assoc($qSiAll))) $siTotalYearCount = (int)$rSiAll['c'];
    } catch (Throwable $ignored) {}
    if ($qsi) {
        while ($r = mysqli_fetch_assoc($qsi)) {
            if ($editSiId > 0 && (int)$r['id_si'] === $editSiId) $editSi = $r;
            if ($cloneSiId > 0 && (int)$r['id_si'] === $cloneSiId) $cloneSi = $r;
            $siList[] = $r;
        }
    }
} catch (Throwable $ignored) {}

$trxList = [];
$editTrx = null;
$editTrxId = max(0, (int)($_GET['edit_trx'] ?? 0));
$fromTrxId = max(0, (int)($_GET['from_trx'] ?? 0));
$fromTrxIdsMap = [];
if (!empty($_GET['from_trx_ids'])) {
    foreach (explode(',', (string)$_GET['from_trx_ids']) as $tidStr) {
        $tidV = max(0, (int)trim($tidStr));
        if ($tidV > 0) $fromTrxIdsMap[$tidV] = true;
    }
}
$fromBankIdsMap = [];
if (!empty($_GET['from_bank_ids'])) {
    foreach (explode(',', (string)$_GET['from_bank_ids']) as $bidStr) {
        $bidV = max(0, (int)trim($bidStr));
        if ($bidV > 0) $fromBankIdsMap[$bidV] = true;
    }
}
$prefillSiFromTrx = null;
$prefillSiFromTrxMulti = [];
try {
    $bFilter = $bulan > 0 ? " AND MONTH(tanggal) = $bulan" : "";
    $sCond = bosp_sumber_sql_clause($koneksi, 'tahap', $sumber);
    $sFilter = $sCond !== '' ? (" AND ($sCond OR id_trx = $editTrxId)") : "";
    $qt = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE $schWhere AND tahun = $tahun $bFilter $sFilter ORDER BY tanggal ASC, id_trx ASC");
    if ($qt) {
        while ($r = mysqli_fetch_assoc($qt)) {
            $ridT = (int)$r['id_trx'];
            if ($editTrxId > 0 && $ridT === $editTrxId) $editTrx = $r;
            if ($fromTrxId > 0 && $ridT === $fromTrxId) $prefillSiFromTrx = $r;
            if (isset($fromTrxIdsMap[$ridT])) $prefillSiFromTrxMulti[] = $r;
            $trxList[] = $r;
        }
    }
} catch (Throwable $ignored) {}

$summary = bosp_bku_summary($koneksi, $school_id, $tahun, $bulan > 0 ? $bulan : 12, $sumber);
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

/* Muat data Kertas Kerja RKAS & kelompok paket cepat */
$rkasList = [];
$rkasById = [];
$rkasStats = [
    'count'          => 0,
    'anggaran'       => 0,
    'realisasi'      => 0,
    'sisa'           => 0,
    'selesai'        => 0,
    'sources'        => [],
    'source_details' => [],
    'kegiatans'      => [],
    'paket_groups'   => [],
    'by_bulan'       => [],
];
$rkasKegExtra = [];
$rkasRekExtra = [];
try {
    $qrk = @mysqli_query($koneksi, "SELECT * FROM bosp_rkas WHERE $schWhere AND tahun = $tahun ORDER BY (bulan = 0) ASC, bulan ASC, no_urut ASC, id_rkas ASC");
    if ($qrk) {
        while ($rk = mysqli_fetch_assoc($qrk)) {
            $rid = (int)$rk['id_rkas'];
            $blnRk = max(0, min(12, (int)($rk['bulan'] ?? 0)));
            $rk['bulan'] = $blnRk;
            $src = bosp_normalize_sumber_dana((string)$rk['sumber_dana']);
            $rk['sumber_dana'] = $src;
            $ang = (int)$rk['anggaran'];
            $rel = (int)$rk['realisasi'];
            $sisaRow = max(0, $ang - $rel);
            $rkasList[] = $rk;
            $rkasById[$rid] = $rk;
            $rkasStats['count']++;
            $rkasStats['anggaran'] += $ang;
            $rkasStats['realisasi'] += $rel;
            if (($rk['status_spj'] ?? '') === 'selesai') $rkasStats['selesai']++;
            $rkasStats['sources'][$src] = ($rkasStats['sources'][$src] ?? 0) + $ang;
            if (!isset($rkasStats['source_details'][$src])) {
                $rkasStats['source_details'][$src] = ['count' => 0, 'anggaran' => 0, 'realisasi' => 0, 'sisa' => 0, 'selesai' => 0];
            }
            $rkasStats['source_details'][$src]['count']++;
            $rkasStats['source_details'][$src]['anggaran'] += $ang;
            $rkasStats['source_details'][$src]['realisasi'] += $rel;
            $rkasStats['source_details'][$src]['sisa'] += $sisaRow;
            if (($rk['status_spj'] ?? '') === 'selesai') $rkasStats['source_details'][$src]['selesai']++;

            if (!isset($rkasStats['by_bulan'][$blnRk])) {
                $rkasStats['by_bulan'][$blnRk] = ['count' => 0, 'anggaran' => 0, 'realisasi' => 0, 'sisa' => 0, 'selesai' => 0, 'sources' => []];
            }
            $rkasStats['by_bulan'][$blnRk]['count']++;
            $rkasStats['by_bulan'][$blnRk]['anggaran'] += $ang;
            $rkasStats['by_bulan'][$blnRk]['realisasi'] += $rel;
            $rkasStats['by_bulan'][$blnRk]['sisa'] += $sisaRow;
            if (($rk['status_spj'] ?? '') === 'selesai') $rkasStats['by_bulan'][$blnRk]['selesai']++;
            if (!isset($rkasStats['by_bulan'][$blnRk]['sources'][$src])) {
                $rkasStats['by_bulan'][$blnRk]['sources'][$src] = ['count' => 0, 'anggaran' => 0, 'realisasi' => 0, 'sisa' => 0];
            }
            $rkasStats['by_bulan'][$blnRk]['sources'][$src]['count']++;
            $rkasStats['by_bulan'][$blnRk]['sources'][$src]['anggaran'] += $ang;
            $rkasStats['by_bulan'][$blnRk]['sources'][$src]['realisasi'] += $rel;
            $rkasStats['by_bulan'][$blnRk]['sources'][$src]['sisa'] += $sisaRow;

            $kk = trim((string)$rk['kode_kegiatan']);
            $nk = trim((string)$rk['nama_kegiatan']);
            if ($kk !== '') {
                $rkasStats['kegiatans'][$kk] = $nk;
                $rkasKegExtra[$kk . ($nk !== '' ? ' — ' . $nk : '')] = true;
            }
            $kr = trim((string)$rk['kode_rekening']);
            $nr = trim((string)$rk['nama_rekening']);
            if ($kr !== '') {
                $rkasRekExtra[$kr . ($nr !== '' ? ' — ' . $nr : '')] = true;
            }
            if ($sisaRow > 0 && ($rk['status_spj'] ?? '') !== 'selesai') {
                $pkgKey = $blnRk . '|' . $src . '|' . $kk . '|' . $kr;
                if (!isset($rkasStats['paket_groups'][$pkgKey])) {
                    $rkasStats['paket_groups'][$pkgKey] = [
                        'bulan'         => $blnRk,
                        'kode_kegiatan' => $kk,
                        'nama_kegiatan' => $nk,
                        'kode_rekening' => $kr,
                        'nama_rekening' => $nr,
                        'sumber_dana'   => $src,
                        'ids'           => [],
                        'count'         => 0,
                        'total_sisa'    => 0,
                    ];
                }
                $rkasStats['paket_groups'][$pkgKey]['ids'][] = $rid;
                $rkasStats['paket_groups'][$pkgKey]['count']++;
                $rkasStats['paket_groups'][$pkgKey]['total_sisa'] += $sisaRow;
            }
        }
    }
} catch (Throwable $ignored) {}
$rkasStats['sisa'] = max(0, $rkasStats['anggaran'] - $rkasStats['realisasi']);
$rkasSiUsedAllMap = bosp_rkas_si_usage_map($koneksi, $school_id, $tahun, 0);
$rkasSiUsedModalMap = ($tab === 'si' && $editSi)
    ? bosp_rkas_si_usage_map($koneksi, $school_id, $tahun, (int)$editSi['id_si'])
    : $rkasSiUsedAllMap;
foreach ($rkasList as &$rkSiRef) {
    $ridTmp = (int)$rkSiRef['id_rkas'];
    $siU = (int)($rkasSiUsedAllMap[$ridTmp] ?? 0);
    $rkSiRef['si_used'] = $siU;
    $rkSiRef['si_used_modal'] = (int)($rkasSiUsedModalMap[$ridTmp] ?? 0);
    $rkasById[$ridTmp]['si_used'] = $siU;
}
unset($rkSiRef);
$rkasActive = ($sumber === 'Semua')
    ? [
        'count'     => $rkasStats['count'],
        'anggaran'  => $rkasStats['anggaran'],
        'realisasi' => $rkasStats['realisasi'],
        'sisa'      => $rkasStats['sisa'],
        'selesai'   => $rkasStats['selesai'],
      ]
    : ($rkasStats['source_details'][$sumber] ?? ['count' => 0, 'anggaran' => 0, 'realisasi' => 0, 'sisa' => 0, 'selesai' => 0]);

if ($rkasKegExtra) $kegPresets = array_values(array_unique(array_merge(array_keys($rkasKegExtra), $kegPresets)));
if ($rkasRekExtra) $rekPresets = array_values(array_unique(array_merge(array_keys($rkasRekExtra), $rekPresets)));

/* Prefill dari RKAS (?from_rkas=1,2,3) ke SPJ atau Standing Instruction */
$fromRkasIds = [];
if (!empty($_GET['from_rkas'])) {
    foreach (explode(',', (string)$_GET['from_rkas']) as $rawId) {
        $v = (int)trim($rawId);
        if ($v > 0 && isset($rkasById[$v])) $fromRkasIds[$v] = $rkasById[$v];
    }
}
$prefillRkasList = array_values($fromRkasIds);

$prefillSpjFromRkas = null;
$spjRkasLinksInit = [];
$spjTaxRecommendKey = '';
$spjTaxRecommendMsg = '';
if ($editTrx && !empty($editTrx['rkas_links_json'])) {
    $decLk = json_decode((string)$editTrx['rkas_links_json'], true);
    if (is_array($decLk)) $spjRkasLinksInit = $decLk;
} elseif (!$editTrx && $tab === 'spj' && $prefillRkasList) {
    $firstRk = $prefillRkasList[0];
    $kegTxt = trim($firstRk['kode_kegiatan'] . (!empty($firstRk['nama_kegiatan']) ? ' — ' . $firstRk['nama_kegiatan'] : ''));
    $rekTxt = trim($firstRk['kode_rekening'] . (!empty($firstRk['nama_rekening']) ? ' — ' . $firstRk['nama_rekening'] : ''));
    $totRkasBruto = 0;
    $uraParts = [];
    $itemsRkas = [];
    foreach ($prefillRkasList as $rk) {
        $nom = max(0, (int)$rk['anggaran'] - (int)$rk['realisasi']);
        if ($nom <= 0) $nom = (int)$rk['anggaran'];
        $totRkasBruto += $nom;
        $uraParts[] = $rk['uraian'];
        $itemsRkas[] = [
            'nama'   => ($rk['kode_item'] !== '' ? ($rk['kode_item'] . '. ') : '') . $rk['uraian'],
            'qty'    => 1,
            'satuan' => 'paket',
            'harga'  => $nom,
        ];
        $spjRkasLinksInit[] = ['id_rkas' => (int)$rk['id_rkas'], 'nominal' => $nom];
    }
    $uraJoined = count($uraParts) === 1
        ? $uraParts[0]
        : ((!empty($firstRk['nama_rekening']) ? $firstRk['nama_rekening'] . ' (' : '') . implode(', ', array_slice($uraParts, 0, 3)) . (count($uraParts) > 3 ? ', dll' : '') . (!empty($firstRk['nama_rekening']) ? ')' : ''));
    $prefillSpjFromRkas = [
        'tahap'         => (string)($firstRk['sumber_dana'] ?: 'BOSP Reguler'),
        'kode_kegiatan' => $kegTxt,
        'kode_rekening' => $rekTxt,
        'jenis_belanja' => (string)($firstRk['jenis_belanja'] ?: 'Belanja Operasi'),
        'uraian'        => mb_substr($uraJoined, 0, 250),
        'nominal_bruto' => $totRkasBruto,
        'items'         => $itemsRkas,
    ];
    // Saran preset pajak berdasarkan kode rekening & nominal
    $krLow = strtolower($firstRk['kode_rekening'] . ' ' . $firstRk['nama_rekening'] . ' ' . $uraJoined);
    if (strpos($krLow, '5.1.02.02.01.0003') !== false || strpos($krLow, 'honorarium') !== false || strpos($krLow, 'narasumber') !== false) {
        $spjTaxRecommendKey = 'honor_21_5';
        $spjTaxRecommendMsg = 'Saran pajak Honorarium/Narasumber: PPh Ps. 21 (5% Gol III/NPWP, atau 15% PNS Gol IV).';
    } elseif (strpos($krLow, '5.1.02.04') !== false || strpos($krLow, 'perjalanan dinas') !== false) {
        $spjTaxRecommendKey = 'bebas';
        $spjTaxRecommendMsg = 'Perjalanan Dinas Dalam Daerah (at cost/uang harian) umumnya non-objek PPN/PPh 22.';
    } elseif (strpos($krLow, 'makanan') !== false || strpos($krLow, 'minuman') !== false || strpos($krLow, 'nasi box') !== false || strpos($krLow, 'snack') !== false) {
        $spjTaxRecommendKey = 'jasa_npwp';
        $spjTaxRecommendMsg = 'Belanja Makan/Minum Catering BOSP: cek kewajiban PPh Ps. 23 Jasa Boga/Catering (2% NPWP / 4% Non-NPWP) & Pajak Daerah (PBJT).';
    } elseif ($totRkasBruto > 2000000) {
        $spjTaxRecommendKey = 'barang_pkp_npwp';
        $spjTaxRecommendMsg = 'Belanja barang di atas Rp 2.000.000 (non-SIPLah): disarankan cek PPN 11% + PPh Ps. 22 (1,5% NPWP / 3% Non-NPWP).';
    } else {
        $spjTaxRecommendKey = 'bebas';
        $spjTaxRecommendMsg = 'Nominal <= Rp 2.000.000: umumnya tanpa pungutan PPN/PPh 22 (kecuali jasa/honor tertentu).';
    }
}

/* Siapkan state form Standing Instruction */
$defSumberSi = ($sumber !== 'Semua')
    ? ('Dana ' . $sumber . ' Tahun Anggaran ' . $tahun)
    : (count($rkasStats['sources']) === 1
        ? ('Dana ' . array_key_first($rkasStats['sources']) . ' Tahun Anggaran ' . $tahun)
        : ('Dana BOSP Reguler Tahun Anggaran ' . $tahun));
$siSrc = $editSi ?: $cloneSi;
$siState = [
    'id_si'             => $editSi ? (int)$editSi['id_si'] : 0,
    'nomor_surat'       => $editSi ? (string)$editSi['nomor_surat'] : $nextSiNo,
    'tanggal_surat'     => $editSi ? (string)$editSi['tanggal_surat'] : date('Y-m-d'),
    'lampiran'          => $siSrc ? (string)$siSrc['lampiran'] : '1 lampiran',
    'perihal'           => $siSrc ? (string)$siSrc['perihal'] : 'Standing Instruction',
    'bank_tujuan'       => $siSrc ? (string)$siSrc['bank_tujuan'] : trim($cfg['nama_bank'] . ' ' . $cfg['cabang_bank']),
    'sumber_dana'       => $siSrc ? (string)$siSrc['sumber_dana'] : $defSumberSi,
    'tujuan_penggunaan' => $siSrc ? (string)$siSrc['tujuan_penggunaan'] : 'Operasional / Pengelolaan Sekolah',
    'catatan'           => $editSi ? (string)($editSi['catatan'] ?? '') : '',
    'items'             => [],
];
if ($siSrc && !empty($siSrc['items_json'])) {
    $decSi = json_decode((string)$siSrc['items_json'], true);
    if (is_array($decSi)) $siState['items'] = $decSi;
} elseif ($tab === 'si' && $fromBankIdsMap) {
    foreach ($rekananList as $rkB) {
        if (!isset($fromBankIdsMap[(int)$rkB['id_rekanan']])) continue;
        $siState['items'][] = [
            'nama'           => (string)$rkB['nama_penerima'],
            'bank'           => (string)($rkB['nama_bank'] ?: $cfg['nama_bank']),
            'rekening'       => (string)$rkB['no_rekening'],
            'jenis_transfer' => (string)($rkB['jenis_transfer'] ?? 'Rekening Bank'),
            'atas_nama'      => (string)($rkB['atas_nama'] ?? ''),
            'uraian'         => !empty($rkB['atas_nama']) ? ('Pembayaran ' . $rkB['atas_nama']) : ('Pembayaran ' . $rkB['nama_penerima']),
            'nominal'        => 0,
        ];
    }
} elseif ($tab === 'si' && $prefillSiFromTrxMulti) {
    $bucketsTrx = [];
    $orderTrx = [];
    foreach ($prefillSiFromTrxMulti as $txM) {
        $netM = max(0, (int)$txM['nominal_bruto'] - (int)$txM['ppn'] - (int)$txM['pph_nilai']);
        $bkM = ''; $rkM = ''; $jnsM = ''; $anM = '';
        foreach ($rekananList as $rk) {
            if ((int)$rk['id_rekanan'] === (int)($txM['id_rekanan'] ?? 0) || strcasecmp((string)$rk['nama_penerima'], (string)$txM['penerima_nama']) === 0) {
                $bkM = (string)$rk['nama_bank']; $rkM = (string)$rk['no_rekening']; $jnsM = (string)($rk['jenis_transfer'] ?? ''); $anM = (string)($rk['atas_nama'] ?? '');
                break;
            }
        }
        $vaK = preg_replace('/[^0-9]/', '', $rkM);
        $bKey = $vaK !== '' ? ('VA:' . $vaK) : ('NM:' . strtolower((string)$txM['penerima_nama']) . ':' . $txM['id_trx']);
        $urPart = (string)$txM['uraian'] . ' (' . (string)$txM['no_bukti'] . ')';
        if (!isset($bucketsTrx[$bKey])) {
            $bucketsTrx[$bKey] = [
                'nama' => (string)($txM['penerima_nama'] ?: 'Penerima'),
                'bank' => $bkM ?: $cfg['nama_bank'],
                'rekening' => $rkM,
                'jenis_transfer' => $jnsM,
                'atas_nama' => $anM,
                'ur_parts' => [$urPart],
                'nominal' => $netM,
            ];
            $orderTrx[] = $bKey;
        } else {
            $bucketsTrx[$bKey]['nominal'] += $netM;
            $bucketsTrx[$bKey]['ur_parts'][] = $urPart;
        }
    }
    foreach ($orderTrx as $ok) {
        $bk = $bucketsTrx[$ok];
        $siState['items'][] = [
            'nama' => $bk['nama'], 'bank' => $bk['bank'], 'rekening' => $bk['rekening'],
            'jenis_transfer' => $bk['jenis_transfer'], 'atas_nama' => $bk['atas_nama'],
            'uraian' => implode(' + ', $bk['ur_parts']), 'nominal' => $bk['nominal'],
        ];
    }
} elseif ($tab === 'si' && $prefillBankRow) {
    $siState['tujuan_penggunaan'] = 'Pembayaran / Pemindahbukuan kepada ' . (string)$prefillBankRow['nama_penerima'];
    $siState['items'][] = [
        'nama'           => (string)$prefillBankRow['nama_penerima'],
        'bank'           => (string)($prefillBankRow['nama_bank'] ?: $cfg['nama_bank']),
        'rekening'       => (string)$prefillBankRow['no_rekening'],
        'jenis_transfer' => (string)($prefillBankRow['jenis_transfer'] ?? ''),
        'atas_nama'      => (string)($prefillBankRow['atas_nama'] ?? ''),
        'uraian'         => !empty($prefillBankRow['atas_nama']) ? ('Pembayaran ' . $prefillBankRow['atas_nama']) : '',
        'nominal'        => 0,
    ];
} elseif ($tab === 'si' && $prefillRkasList) {
    $rk0 = $prefillRkasList[0];
    $siState['sumber_dana'] = 'Dana ' . ($rk0['sumber_dana'] ?: 'BOSP') . ' Tahun Anggaran ' . $tahun;
    $siState['tujuan_penggunaan'] = !empty($rk0['nama_kegiatan']) ? ($rk0['kode_kegiatan'] . ' — ' . $rk0['nama_kegiatan']) : $rk0['uraian'];
    foreach ($prefillRkasList as $rk) {
        $ridPre = (int)$rk['id_rkas'];
        $siUsedPre = (int)($rkasSiUsedAllMap[$ridPre] ?? 0);
        $nom = max(0, (int)$rk['anggaran'] - (int)$rk['realisasi'] - $siUsedPre);
        $siState['items'][] = [
            'nama'           => '',
            'bank'           => $cfg['nama_bank'],
            'rekening'       => '',
            'jenis_transfer' => '',
            'atas_nama'      => '',
            'uraian'         => $rk['uraian'] . ' (' . $rk['kode_rekening'] . ')',
            'nominal'        => $nom,
            'rkas_links'     => [['id_rkas' => $ridPre, 'nominal' => $nom]],
        ];
    }
} elseif ($prefillSiFromTrx) {
    $nettoPrefill = max(0, (int)$prefillSiFromTrx['nominal_bruto'] - (int)$prefillSiFromTrx['ppn'] - (int)$prefillSiFromTrx['pph_nilai']);
    $bankPrefill = '';
    $rekPrefill = '';
    $jnsPrefill = '';
    $anPrefill = '';
    foreach ($rekananList as $rk) {
        if ((int)$rk['id_rekanan'] === (int)($prefillSiFromTrx['id_rekanan'] ?? 0) || strcasecmp((string)$rk['nama_penerima'], (string)$prefillSiFromTrx['penerima_nama']) === 0) {
            $bankPrefill = (string)$rk['nama_bank'];
            $rekPrefill  = (string)$rk['no_rekening'];
            $jnsPrefill  = (string)($rk['jenis_transfer'] ?? '');
            $anPrefill   = (string)($rk['atas_nama'] ?? '');
            break;
        }
    }
    $siState['tujuan_penggunaan'] = (string)$prefillSiFromTrx['uraian'];
    $siState['items'][] = [
        'nama'           => (string)($prefillSiFromTrx['penerima_nama'] ?: 'Penerima'),
        'bank'           => $bankPrefill ?: $cfg['nama_bank'],
        'rekening'       => $rekPrefill,
        'jenis_transfer' => $jnsPrefill,
        'atas_nama'      => $anPrefill,
        'uraian'         => (string)$prefillSiFromTrx['uraian'] . ' (' . (string)$prefillSiFromTrx['no_bukti'] . ')',
        'nominal'        => $nettoPrefill,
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
} elseif ($prefillSpjFromRkas && !empty($prefillSpjFromRkas['items'])) {
    $spjItemsInit = $prefillSpjFromRkas['items'];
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

.bp-kpis{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin-bottom:12px}
.bp-kpi{background:var(--play-glass,#fff);border:1px solid var(--play-border,rgba(148,163,184,.28));border-radius:16px;padding:14px 16px;box-shadow:var(--play-shadow,0 6px 20px rgba(15,35,70,.05))}
.bp-kpi small{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.35px;color:var(--play-muted,#64748b)}
.bp-kpi strong{display:block;font-size:19px;font-weight:800;margin-top:4px;color:var(--play-text,#0f172a)}
.bp-kpi span{display:block;font-size:11.5px;color:var(--play-muted,#64748b);margin-top:2px}
.bp-src-strip{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;margin-bottom:14px}
.bp-src-card{display:flex;flex-direction:column;gap:6px;padding:11px 14px;border-radius:14px;border:1.5px solid var(--play-border,rgba(148,163,184,.32));background:var(--play-glass,#fff);text-decoration:none;color:var(--play-text,#0f172a);transition:all .15s ease}
.bp-src-card:hover{border-color:#3b82f6;transform:translateY(-1px)}
.bp-src-card.active{border-color:#2563eb;box-shadow:0 0 0 2px rgba(37,99,235,.22)}
.bp-src-card.kin{border-left:4px solid #f59e0b}.bp-src-card.reg{border-left:4px solid #2563eb}.bp-src-card.oth{border-left:4px solid #10b981}
.bp-src-nums{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;font-size:11px}
.bp-src-nums div span{display:block;font-size:9.5px;color:var(--play-muted,#64748b);text-transform:uppercase;font-weight:700}
.bp-src-nums div strong{font-size:12px;font-weight:800}

.bp-tabs{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:14px}
.bp-tab-group{display:flex;flex-wrap:wrap;align-items:center;gap:7px;flex:1}
.bp-tab-lbl{font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.45px;color:var(--play-muted,#64748b);padding-right:4px}
.bp-more-dd{position:relative;display:inline-block}
.bp-more-dd > summary{list-style:none;cursor:pointer}
.bp-more-dd > summary::-webkit-details-marker{display:none}
.bp-more-menu{position:absolute;top:calc(100% + 6px);left:0;min-width:195px;z-index:60;background:var(--play-glass,#fff);border:1px solid var(--play-border,#cbd5e1);border-radius:14px;padding:6px;box-shadow:0 16px 36px rgba(15,23,42,.22);display:flex;flex-direction:column;gap:4px}
.bp-more-item{display:flex;align-items:center;gap:7px;padding:8px 11px;border-radius:10px;text-decoration:none;font-size:12.5px;font-weight:700;color:var(--play-text,#1e293b)}
.bp-more-item:hover,.bp-more-item.active{background:rgba(37,99,235,.14);color:#2563eb}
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
.bp-pill.va{background:rgba(245,158,11,.2);color:#b45309}
.bp-pill.rek{background:rgba(16,185,129,.2);color:#047857}
.bp-pill.lock-warn{background:rgba(250,204,21,.28);color:#92400e;border:1px solid rgba(217,119,6,.55)}
.bp-rkas-row-locked{background:rgba(250,204,21,.20)!important;box-shadow:inset 4px 0 0 #eab308}
.bp-rkas-row-partial{background:rgba(250,204,21,.10)!important;box-shadow:inset 4px 0 0 #f59e0b}
.bp-rek-chip{display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:7px;background:#1e293b;color:#f8fafc;font-family:monospace;font-size:12px;font-weight:700;letter-spacing:.3px}
.bp-modal-bg{position:fixed;inset:0;background:rgba(15,23,42,.62);backdrop-filter:blur(4px);z-index:9999;display:none;align-items:center;justify-content:center;padding:16px}
.bp-modal-bg.open{display:flex}
.bp-modal{width:100%;max-width:860px;max-height:88vh;display:flex;flex-direction:column;background:var(--play-glass,#fff);color:var(--play-text,#0f172a);border:1px solid var(--play-border,rgba(148,163,184,.35));border-radius:18px;box-shadow:0 24px 60px rgba(0,0,0,.35);overflow:hidden}
.bp-modal-hd{padding:14px 18px;border-bottom:1px solid var(--play-row-border,#cbd5e1);display:flex;justify-content:space-between;align-items:center;gap:10px}
.bp-modal-bd{padding:14px 18px;overflow-y:auto;flex:1}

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
.bp-pill.src-kin{background:rgba(245,158,11,.2);color:#92400e}
.bp-pill.src-reg{background:rgba(37,99,235,.15);color:#1e40af}
.bp-pill.src-oth{background:rgba(16,185,129,.16);color:#065f46}

.bp-dropzone{border:2px dashed rgba(37,99,235,.42);border-radius:16px;padding:20px;background:rgba(37,99,235,.04);display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:14px;margin-bottom:14px}
.bp-pkg-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:14px}
.bp-pkg-card{padding:12px 14px;border-radius:14px;border:1px solid var(--play-row-border,#cbd5e1);background:var(--play-input-bg,rgba(255,255,255,.7));display:flex;flex-direction:column;justify-content:space-between;gap:8px}
.bp-mfold-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(175px,1fr));gap:9px}
.bp-mfold-card{padding:10px 11px;border-radius:13px;border:1.5px solid var(--play-row-border,#cbd5e1);background:var(--play-input-bg,rgba(255,255,255,.6));display:flex;flex-direction:column;justify-content:space-between;gap:6px;transition:all .15s ease}
.bp-mfold-card.has-data{border-color:rgba(16,185,129,.45);background:rgba(16,185,129,.06)}
.bp-mfold-card.active{border-color:var(--play-accent,#2563eb);box-shadow:0 0 0 2px rgba(37,99,235,.2)}
.bp-prog{height:6px;border-radius:999px;background:rgba(148,163,184,.25);overflow:hidden;margin-top:4px;min-width:78px}
.bp-prog > i{display:block;height:100%;background:linear-gradient(90deg,#10b981,#2563eb)}
.bp-rkas-bar{position:sticky;bottom:12px;z-index:20;display:none;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:12px 16px;border-radius:14px;background:#0f172a;color:#f8fafc;border:1.5px solid #3b82f6;box-shadow:0 12px 28px rgba(15,23,42,.35);margin-top:12px}
.bp-rkas-bar strong,.bp-rkas-bar span{color:#f8fafc}
.bp-flow{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;margin-bottom:14px}
.bp-flow-step{display:flex;align-items:center;gap:8px;padding:9px 11px;border-radius:13px;border:1px solid var(--play-row-border,rgba(148,163,184,.3));background:var(--play-glass,#fff);text-decoration:none;color:var(--play-text,#1e293b);font-size:12px;transition:all .15s ease}
.bp-flow-step:hover{border-color:#3b82f6;transform:translateY(-1px)}
.bp-flow-step.cur{border-color:#2563eb;box-shadow:0 4px 14px rgba(37,99,235,.16)}
.bp-flow-step small{display:block;font-size:10.5px;color:var(--play-muted,#64748b)}
.bp-slim-bar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;padding:10px 15px;border-radius:14px;background:var(--play-glass,#fff);border:1px solid var(--play-border,rgba(148,163,184,.28));margin-bottom:12px;font-size:13px}
.bp-slim-metrics{display:flex;flex-wrap:wrap;gap:14px;align-items:center}
.ops-hero{display:grid;grid-template-columns:1.35fr 0.82fr 0.83fr;gap:14px;margin-bottom:16px}
.ops-card-act{background:var(--play-glass,#fff);border:1.5px solid var(--play-border,rgba(148,163,184,.32));border-radius:18px;padding:18px;display:flex;flex-direction:column;justify-content:space-between;gap:12px;box-shadow:var(--play-shadow,0 8px 24px rgba(15,35,70,.05))}
.ops-card-act h3{margin:0 0 4px;font-size:16px;font-weight:800;color:var(--play-text,#0f172a)}
.ops-card-act p{margin:0;font-size:12.5px;color:var(--play-muted,#475569);line-height:1.5}
.ops-drop{border:2px dashed rgba(37,99,235,.45);border-radius:14px;padding:14px;background:rgba(37,99,235,.04);display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px}
.bp-adv-box{border:1px dashed var(--play-row-border,#cbd5e1);border-radius:12px;padding:10px 14px;background:rgba(148,163,184,.06);margin:10px 0 12px}
.bp-adv-box > summary{cursor:pointer;font-size:12.5px;font-weight:700;color:var(--play-muted,#475569);list-style:none;display:flex;align-items:center;gap:6px}
.bp-adv-box > summary::-webkit-details-marker{display:none}
.bp-adv-box[open] > summary{margin-bottom:10px;padding-bottom:8px;border-bottom:1px dashed var(--play-row-border,#cbd5e1)}

@media (max-width:1180px){.bp-kpis,.bp-pkg-grid,.bp-flow,.ops-hero{grid-template-columns:repeat(2,minmax(0,1fr))}.bp-grid2,.bp-grid3{grid-template-columns:1fr}}
@media (max-width:640px){.bp-kpis,.bp-pkg-grid,.bp-row2,.bp-row3,.bp-flow,.bp-src-nums,.ops-hero{grid-template-columns:repeat(2,minmax(0,1fr))}.bp-pkg-grid,.bp-row2,.bp-row3,.bp-flow,.ops-hero{grid-template-columns:1fr}}
</style>

<main class="main-content">
<div class="bp-wrap">
  <div class="bp-head">
    <div>
      <?php if ($uiMode === 'simple'): ?>
        <h1>💰 BOSP Simpel — Bikin SI &amp; SPJ</h1>
        <p>Upload PDF ARKAS (RAPBS / BKU / Invoice SIPLah), pilih penerima &amp; belanja, langsung cetak SI atau SPJ.</p>
      <?php else: ?>
        <h1>💰 Administrasi &amp; SPJ BOSP Sekolah</h1>
        <p>Upload PDF Kertas Kerja RKAS ARKAS langsung jadi daftar belanja, Standing Instruction (SI), Kwitansi A2, BAST, Pajak, BKU, Penutupan Kas (K7C) &amp; SPTJM.</p>
      <?php endif; ?>
    </div>
    <form method="get" class="bp-filter-yr">
      <input type="hidden" name="tab" value="<?= bosp_h($tab); ?>">
      <input type="hidden" name="ui" value="<?= bosp_h($uiMode); ?>">
      <?php $subUrl = trim((string)($_POST['jenis'] ?? $_POST['sub_tab'] ?? $_POST['sub_tab_lampiran'] ?? $_GET['sub'] ?? '')); if (($tab === 'stok' && in_array($subUrl, ['bhp', 'aset'], true)) || ($tab === 'lampiran' && in_array($subUrl, ['foto', 'struk', 'rapat', 'pemeliharaan', 'sppd'], true))): ?><input type="hidden" name="sub" value="<?= bosp_h($subUrl); ?>"><?php endif; ?>
      <select class="bp-fc" name="tahun" onchange="this.form.submit()" style="width:108px">
        <?php for ($y = (int)date('Y') + 1; $y >= 2023; $y--): ?>
          <option value="<?= $y; ?>" <?= $tahun === $y ? 'selected' : ''; ?>>TA <?= $y; ?></option>
        <?php endfor; ?>
      </select>
      <select class="bp-fc" name="bulan" onchange="this.form.submit()" style="width:136px">
        <option value="0" <?= $bulan === 0 ? 'selected' : ''; ?>>Semua Bulan</option>
        <?php for ($m = 1; $m <= 12; $m++): ?>
          <option value="<?= $m; ?>" <?= $bulan === $m ? 'selected' : ''; ?>><?= bosp_h(bosp_bulan_nama($m)); ?></option>
        <?php endfor; ?>
      </select>
      <select class="bp-fc" name="sumber" onchange="this.form.submit()" style="width:175px;font-weight:700" title="Pisahkan tampilan BOSP Reguler dan BOS Kinerja">
        <option value="Semua" <?= $sumber === 'Semua' ? 'selected' : ''; ?>>🌐 Semua Dana</option>
        <?php foreach (bosp_ordered_sumber_dana($rkasStats, ['BOSP Reguler', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA']) as $topSrc):
            $topIcon = ($topSrc === 'BOSP Kinerja') ? '🏆 ' : (($topSrc === 'BOSP Reguler') ? '📘 ' : '💼 ');
        ?>
          <option value="<?= bosp_h($topSrc); ?>" <?= $sumber === $topSrc ? 'selected' : ''; ?>><?= bosp_h($topIcon . ($topSrc === 'BOSP Kinerja' ? 'BOS Kinerja (BOSKIN)' : $topSrc)); ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($uiMode === 'simple'): ?>
        <a class="bp-btn print" href="?tab=<?= bosp_h($tab === 'ops' ? 'rkas' : $tab); ?>&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" title="Buka semua menu lengkap BOSP (BKU, Stok, Honor, Laporan, Bundel PDF)">🧩 Mode Lengkap</a>
      <?php else: ?>
        <a class="bp-btn save" href="?tab=ops&amp;ui=simple&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" title="Kembali ke tampilan ringkas khusus bikin SI &amp; SPJ untuk OPS">✨ Mode Simpel OPS</a>
        <a class="bp-btn muted" href="/absensi_sd/modules/surat/index.php?jenis=sk_tim_bos">⚖️ Buat SK BOSP</a>
        <button type="button" class="bp-btn" id="btnOpenGeminiContext" style="background:linear-gradient(135deg,#7c3aed,#2563eb)" title="Klik 1x untuk langsung salin fitur &amp; data live BOSP agar siap Ctrl+V di Gemini AI">✨ Konteks Gemini AI</button>
      <?php endif; ?>
    </form>
  </div>

  <?php if ($pesan !== ''): ?>
    <div class="bp-alert <?= $tipe === 'error' ? 'error' : 'success'; ?>"><?= bosp_h($pesan); ?></div>
  <?php endif; ?>

  <?php if ($uiMode !== 'simple' && !in_array($tab, ['ops', 'rkas'], true) && $rkasActive['count'] === 0): ?>
    <div class="bp-alert" style="background:rgba(37,99,235,.1);color:var(--play-text,#1e3a8a);border:1px solid rgba(37,99,235,.28)">
      💡 Belum ada Kertas Kerja RKAS <?= $sumber !== 'Semua' ? ('untuk <strong>' . bosp_h($sumber) . '</strong>') : 'dari ARKAS'; ?> di TA <?= $tahun; ?>.
      <a href="?tab=rkas&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" style="font-weight:800;text-decoration:underline">Upload di tab 📋 Data Inti RAPBS</a>
      agar seluruh item belanja, pagu, kepala sekolah &amp; bendahara terisi otomatis!
    </div>
  <?php endif; ?>

  <?php if (trim((string)$cfg['no_rekening_sekolah']) === '' || trim((string)$cfg['bendahara_nama']) === ''): ?>
    <div class="bp-alert error" style="background:rgba(245,158,11,.16);color:var(--play-text,#92400e);border:1px solid rgba(245,158,11,.35)">
      ⚠️ Lengkapi <strong>Nomor Rekening Bank Sekolah</strong> &amp; <strong>Nama Bendahara BOSP</strong> pada menu
      <a href="?tab=setting&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" style="font-weight:800;text-decoration:underline">⚙️ Pengaturan BOSP</a>
      agar Standing Instruction, Kwitansi A2, dan Berita Acara Kas terisi otomatis.
    </div>
  <?php endif; ?>

  <!-- KPI Ringkasan BOSP -->
  <?php
    $summaryAllSrc = $sumber !== 'Semua' ? bosp_bku_summary($koneksi, $school_id, $tahun, $bulan > 0 ? $bulan : 12, 'Semua') : $summary;
    $pctSerap = $summary['terima_total'] > 0 ? min(100, round(($summary['belanja_total'] / $summary['terima_total']) * 100, 1)) : 0;
    $kpiPaguVal = $sumber !== 'Semua'
        ? (int)($rkasStats['sources'][$sumber] ?? 0)
        : (int)($rkasStats['anggaran'] ?: $cfg['pagu_tahunan']);
    $srcPartsPagu = [];
    foreach ($rkasStats['sources'] as $sk => $sv) {
        $srcPartsPagu[] = bosp_sumber_short_label($sk) . ': ' . bosp_rupiah($sv);
    }
    $bySumTerima = [];
    $bySumBelanja = [];
    foreach (($summary['by_sumber'] ?? []) as $fk => $fv) {
        if ((int)$fv['terima'] > 0) $bySumTerima[] = bosp_sumber_short_label($fk) . ': ' . bosp_rupiah($fv['terima']);
        if ((int)$fv['belanja'] > 0) $bySumBelanja[] = bosp_sumber_short_label($fk) . ': ' . bosp_rupiah($fv['belanja']);
    }
    $activeSrcNames = [];
    foreach (bosp_ordered_sumber_dana($rkasStats, ['BOSP Reguler', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA']) as $candSrc) {
        $hasRkS = !empty($rkasStats['source_details'][$candSrc]['count']);
        $hasBkS = !empty($summaryAllSrc['by_sumber'][$candSrc]['terima']) || !empty($summaryAllSrc['by_sumber'][$candSrc]['belanja']);
        if ($hasRkS || $hasBkS || $sumber === $candSrc || in_array($candSrc, ['BOSP Reguler', 'BOSP Kinerja'], true)) {
            $activeSrcNames[] = $candSrc;
        }
    }
    foreach (array_keys($summaryAllSrc['by_sumber'] ?? []) as $bkuFamKey) {
        if (!in_array($bkuFamKey, $activeSrcNames, true)) $activeSrcNames[] = $bkuFamKey;
    }
    $subQsKeep = (($tab === 'stok' || $tab === 'lampiran') && !empty($_GET['sub'])) ? ('&amp;sub=' . urlencode((string)$_GET['sub'])) : '';
  ?>
  <?php if ($uiMode === 'simple'): ?>
    <div class="bp-slim-bar">
      <div class="bp-slim-metrics">
        <span>📋 <strong>RAPBS:</strong> <?= (int)$rkasActive['count']; ?> item (<?= bosp_h(bosp_rupiah($kpiPaguVal)); ?>)</span>
        <span>💵 <strong>Diterima:</strong> <strong style="color:#059669"><?= bosp_h(bosp_rupiah($summary['terima_total'])); ?></strong></span>
        <span>🧾 <strong>Belanja/SPJ:</strong> <strong style="color:#2563eb"><?= bosp_h(bosp_rupiah($summary['belanja_total'])); ?></strong> (<?= (int)$summary['jml_belanja']; ?> SPJ)</span>
        <span>🏦 <strong>Saldo Kas:</strong> <strong><?= bosp_h(bosp_rupiah($summary['saldo_buku'])); ?></strong></span>
      </div>
      <div style="font-size:12px;color:var(--play-muted,#64748b)">
        💸 <strong><?= count($siList); ?></strong> SI tersimpan · 🏦 <strong><?= count($rekananList); ?></strong> Toko/PTK
      </div>
    </div>
  <?php else: ?>
  <div class="bp-kpis">
    <div class="bp-kpi">
      <small>Pagu <?= $sumber === 'Semua' ? 'BOSP + BOSKIN' : bosp_h(bosp_sumber_short_label($sumber)); ?> <?= $tahun; ?></small>
      <strong><?= bosp_h(bosp_rupiah($kpiPaguVal)); ?></strong>
      <span><?= $sumber === 'Semua' && $srcPartsPagu ? bosp_h(implode(' · ', $srcPartsPagu)) : ($rkasActive['count'] > 0 ? ($rkasActive['count'] . ' item RKAS · ' . bosp_h($sumber !== 'Semua' ? bosp_sumber_short_label($sumber) : implode('+', array_keys($rkasStats['sources'])))) : bosp_h($cfg['nama_bank'] . ' · ' . ($cfg['no_rekening_sekolah'] ?: 'Rek. belum diisi'))); ?></span>
    </div>
    <div class="bp-kpi">
      <small>Dana Diterima<?= $sumber !== 'Semua' ? (' (' . bosp_h(bosp_sumber_short_label($sumber)) . ')') : ''; ?></small>
      <strong style="color:#059669"><?= bosp_h(bosp_rupiah($summary['terima_total'])); ?></strong>
      <span><?= ($sumber === 'Semua' && count($bySumTerima) > 1) ? bosp_h(implode(' · ', $bySumTerima)) : ((int)$summary['jml_terima'] . ' transaksi penerimaan'); ?></span>
    </div>
    <div class="bp-kpi">
      <small>Realisasi Belanja / SPJ<?= $sumber !== 'Semua' ? (' (' . bosp_h(bosp_sumber_short_label($sumber)) . ')') : ''; ?></small>
      <strong style="color:#2563eb"><?= bosp_h(bosp_rupiah($summary['belanja_total'])); ?></strong>
      <span><?= ($sumber === 'Semua' && count($bySumBelanja) > 1) ? bosp_h(implode(' · ', $bySumBelanja)) : ($pctSerap . '% terserap · ' . (int)$summary['jml_belanja'] . ' SPJ'); ?></span>
    </div>
    <div class="bp-kpi">
      <small>Saldo Kas / Bank (BKU)</small>
      <strong><?= bosp_h(bosp_rupiah($summary['saldo_buku'])); ?></strong>
      <span><?= $bulan > 0 ? ('s.d. ' . bosp_h(bosp_bulan_nama($bulan)) . ' ' . $tahun) : ('Akumulasi TA ' . $tahun); ?><?= $sumber !== 'Semua' ? (' · ' . bosp_h(bosp_sumber_short_label($sumber))) : ''; ?></span>
    </div>
    <div class="bp-kpi">
      <small>Pajak PPN / PPh</small>
      <strong style="color:<?= $summary['pajak_belum_setor'] > 0 ? '#d97706' : '#059669'; ?>"><?= bosp_h(bosp_rupiah($summary['pajak_total'])); ?></strong>
      <span><?= $summary['pajak_belum_setor'] > 0 ? ('Belum setor: ' . bosp_h(bosp_rupiah($summary['pajak_belum_setor']))) : 'Semua pajak tertib / Rp 0'; ?></span>
    </div>
  </div>

  <!-- Panel Pemisahan Anggaran per Sumber Dana (BOSP Reguler vs BOS Kinerja vs Lainnya) -->
  <?php if ($activeSrcNames): ?>
  <div class="bp-src-strip" aria-label="Pemisahan Anggaran per Sumber Dana">
    <?php foreach ($activeSrcNames as $srcName):
        $detR = $rkasStats['source_details'][$srcName] ?? ['count' => 0, 'anggaran' => 0, 'realisasi' => 0, 'sisa' => 0];
        $detB = $summaryAllSrc['by_sumber'][$srcName] ?? ['terima' => 0, 'belanja' => 0, 'saldo' => 0];
        $isActSrc = ($sumber === $srcName);
        $srcCls = $srcName === 'BOSP Kinerja' ? 'kin' : ($srcName === 'BOSP Reguler' ? 'reg' : 'oth');
        $srcBadge = $srcName === 'BOSP Kinerja' ? '🏆 BOS Kinerja (BOSKIN)' : ($srcName === 'BOSP Reguler' ? '📘 BOSP Reguler' : '💼 ' . $srcName);
        $sisaSrcPagu = max(0, (int)$detR['anggaran'] - max((int)$detR['realisasi'], (int)$detB['belanja']));
        $targetHref = '?tab=' . urlencode($tab) . $subQsKeep . '&tahun=' . $tahun . '&bulan=' . $bulan . '&sumber=' . urlencode($isActSrc ? 'Semua' : $srcName);
    ?>
      <a class="bp-src-card <?= $srcCls; ?> <?= $isActSrc ? 'active' : ''; ?>" href="<?= bosp_h($targetHref); ?>" title="<?= $isActSrc ? 'Klik untuk kembali tampilkan Semua Sumber Dana' : ('Klik untuk fokus pisahkan tampilan khusus ' . bosp_h($srcName)); ?>">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px">
          <strong style="font-size:12.5px"><?= bosp_h($srcBadge); ?></strong>
          <span class="bp-pill <?= $isActSrc ? 'ok' : 'info'; ?>" style="font-size:10px">
            <?= $isActSrc ? '✓ Sedang Dipisah' : ((int)$detR['count'] . ' item RKAS'); ?>
          </span>
        </div>
        <div class="bp-src-nums">
          <div><span>Pagu</span><strong><?= bosp_h(bosp_rupiah($detR['anggaran'])); ?></strong></div>
          <div><span>Masuk</span><strong style="color:#059669"><?= bosp_h(bosp_rupiah($detB['terima'])); ?></strong></div>
          <div><span>Belanja</span><strong style="color:#2563eb"><?= bosp_h(bosp_rupiah($detB['belanja'])); ?></strong></div>
          <div><span><?= $detR['anggaran'] > 0 ? 'Sisa Pagu' : 'Saldo Kas'; ?></span><strong><?= bosp_h(bosp_rupiah($detR['anggaran'] > 0 ? $sisaSrcPagu : $detB['saldo'])); ?></strong></div>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if (in_array($tab, ['rkas', 'invoice', 'si', 'spj', 'bku'], true)): ?>
  <!-- Alur Cepat Operator 5 Langkah (Khusus Grup Keuangan) -->
  <div class="bp-flow" aria-label="Alur Kerja Operator BOSP">
    <a class="bp-flow-step <?= $tab === 'rkas' ? 'cur' : ''; ?>" href="?tab=rkas&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">
      <span style="font-size:18px"><?= $rkasActive['count'] > 0 ? '✅' : '1️⃣'; ?></span>
      <div><strong>1. Data Inti RAPBS</strong><small><?= $rkasActive['count'] > 0 ? ($rkasActive['count'] . ' item siap') : ($sumber !== 'Semua' ? bosp_h($sumber) : 'BOSP &amp; BOS Kinerja'); ?></small></div>
    </a>
    <a class="bp-flow-step <?= $tab === 'bank' ? 'cur' : ''; ?>" href="?tab=bank&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">
      <span style="font-size:18px"><?= count($rekananList) > 0 ? '✅' : '2️⃣'; ?></span>
      <div><strong>2. Akun Bank</strong><small><?= count($rekananList); ?> VA &amp; Rek. Toko/PTK</small></div>
    </a>
    <a class="bp-flow-step <?= $tab === 'invoice' ? 'cur' : ''; ?>" href="?tab=invoice&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">
      <span style="font-size:18px">📄</span>
      <div><strong>3. Upload Invoice</strong><small>Banyak VA → Pecah SPJ + 1 SI</small></div>
    </a>
    <a class="bp-flow-step <?= in_array($tab, ['si', 'spj'], true) ? 'cur' : ''; ?>" href="?tab=si&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">
      <span style="font-size:18px">💸</span>
      <div><strong>4. SI &amp; Paket SPJ</strong><small><?= count($siList); ?> SI · <?= (int)$summary['jml_belanja']; ?> SPJ</small></div>
    </a>
    <a class="bp-flow-step <?= $tab === 'bku' ? 'cur' : ''; ?>" href="?tab=bku&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">
      <span style="font-size:18px"><?= $summary['pajak_belum_setor'] > 0 ? '⚠️' : '📒'; ?></span>
      <div><strong>5. BKU &amp; Pajak</strong><small><?= $summary['pajak_belum_setor'] > 0 ? 'Ada pajak belum setor' : 'Siap lapor &amp; bundel'; ?></small></div>
    </a>
  </div>
  <?php endif; ?>
  <?php endif; // !$simple ?>

  <?php
    $curSubNav = trim((string)($_POST['jenis'] ?? $_POST['sub_tab'] ?? $_POST['sub_tab_lampiran'] ?? $_GET['sub'] ?? ''));
    $stokSubNav = $tab === 'stok' ? ($curSubNav === 'aset' ? 'aset' : 'bhp') : '';
    $lmpSubNav  = $tab === 'lampiran' ? (in_array($curSubNav, ['foto', 'struk', 'rapat', 'pemeliharaan', 'sppd'], true) ? $curSubNav : 'foto') : '';
  ?>
  <!-- Tab Navigasi Modul BOSP -->
  <?php if ($uiMode === 'simple'): ?>
  <nav class="bp-tabs" aria-label="Menu Simpel OPS BOSP">
    <div class="bp-tab-group">
      <a class="bp-tab <?= $tab === 'ops' ? 'active' : ''; ?>" href="?tab=ops&amp;ui=simple&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🏠 Beranda &amp; Upload PDF</a>
      <a class="bp-tab <?= $tab === 'si' ? 'active' : ''; ?>" href="?tab=si&amp;ui=simple&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">💸 Bikin SI<?= count($siList) > 0 ? ' (' . count($siList) . ')' : ''; ?></a>
      <a class="bp-tab <?= $tab === 'spj' ? 'active' : ''; ?>" href="?tab=spj&amp;ui=simple&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🧾 Bikin SPJ<?= count($recentBelanja) > 0 ? ' (' . count($recentBelanja) . ')' : ''; ?></a>
      <a class="bp-tab <?= $tab === 'bank' ? 'active' : ''; ?>" href="?tab=bank&amp;ui=simple&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🏦 Toko &amp; PTK (<?= count($rekananList); ?>)</a>
      <details class="bp-more-dd">
        <summary class="bp-tab <?= in_array($tab, ['rkas', 'bku'], true) ? 'active' : ''; ?>">☰ Menu Lainnya ▾</summary>
        <div class="bp-more-menu">
          <a class="bp-more-item <?= $tab === 'rkas' ? 'active' : ''; ?>" href="?tab=rkas&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📋 Tabel RKAS Lengkap</a>
          <a class="bp-more-item <?= $tab === 'bku' ? 'active' : ''; ?>" href="?tab=bku&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📒 BKU &amp; Pajak</a>
          <a class="bp-more-item" href="?tab=invoice&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📄 Batch Invoice SIPLah</a>
          <a class="bp-more-item" href="?tab=honor&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🎓 Honor</a>
          <a class="bp-more-item" href="?tab=lampiran&amp;sub=foto&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📸 Bukti &amp; Foto</a>
          <a class="bp-more-item" href="?tab=stok&amp;sub=bhp&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📦 Stok &amp; Aset</a>
          <a class="bp-more-item" href="?tab=laporan&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🏛️ Laporan Resmi</a>
          <a class="bp-more-item" href="?tab=bundel&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📚 Bundel PDF</a>
          <a class="bp-more-item" href="?tab=setting&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">⚙️ Pengaturan BOSP</a>
        </div>
      </details>
    </div>
  </nav>
  <?php else: ?>
  <nav class="bp-tabs" aria-label="Menu Modul BOSP">
    <div class="bp-tab-group">
      <a class="bp-tab <?= $tab === 'ops' ? 'active' : ''; ?>" href="?tab=ops&amp;ui=simple&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">✨ Beranda OPS</a>
      <a class="bp-tab <?= $tab === 'rkas' ? 'active' : ''; ?>" href="?tab=rkas&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📋 RKAS<?= $rkasActive['count'] > 0 ? ' (' . $rkasActive['count'] . ')' : ''; ?></a>
      <a class="bp-tab <?= $tab === 'invoice' ? 'active' : ''; ?>" href="?tab=invoice&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📄 Invoice VA</a>
      <a class="bp-tab <?= $tab === 'si' ? 'active' : ''; ?>" href="?tab=si&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">💸 SI<?= count($siList) > 0 ? ' (' . count($siList) . ')' : ''; ?></a>
      <a class="bp-tab <?= $tab === 'spj' ? 'active' : ''; ?>" href="?tab=spj&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🧾 SPJ &amp; A2</a>
      <a class="bp-tab <?= $tab === 'bku' ? 'active' : ''; ?>" href="?tab=bku&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📒 BKU &amp; Pajak</a>
      <a class="bp-tab <?= $tab === 'honor' ? 'active' : ''; ?>" href="?tab=honor&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🎓 Honor</a>
      <a class="bp-tab <?= $tab === 'lampiran' ? 'active' : ''; ?>" href="?tab=lampiran&amp;sub=foto&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📸 Bukti &amp; Foto</a>
      <a class="bp-tab <?= $tab === 'stok' ? 'active' : ''; ?>" href="?tab=stok&amp;sub=bhp&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📦 Stok &amp; Aset</a>
      <a class="bp-tab <?= $tab === 'laporan' ? 'active' : ''; ?>" href="?tab=laporan&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🏛️ Laporan</a>
      <a class="bp-tab <?= $tab === 'bundel' ? 'active' : ''; ?>" href="?tab=bundel&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📚 Bundel PDF</a>
      <a class="bp-tab <?= $tab === 'bank' ? 'active' : ''; ?>" href="?tab=bank&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🏦 Akun Bank</a>
      <a class="bp-tab <?= $tab === 'setting' ? 'active' : ''; ?>" href="?tab=setting&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">⚙️ Setting</a>
    </div>
    <?php if ($tab === 'lampiran'): ?>
      <div class="bp-tab-group" style="width:100%;padding-top:4px;border-top:1px dashed var(--play-row-border,#cbd5e1)">
        <span class="bp-tab-lbl">📸 Sub-Menu Lampiran:</span>
        <a class="bp-tab sm <?= $lmpSubNav === 'foto' ? 'active' : ''; ?>" style="padding:6px 12px;font-size:12px" href="?tab=lampiran&amp;sub=foto&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📷 Foto Kegiatan</a>
        <a class="bp-tab sm <?= $lmpSubNav === 'struk' ? 'active' : ''; ?>" style="padding:6px 12px;font-size:12px" href="?tab=lampiran&amp;sub=struk&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🧾 Nota &amp; Struk</a>
        <a class="bp-tab sm <?= $lmpSubNav === 'rapat' ? 'active' : ''; ?>" style="padding:6px 12px;font-size:12px" href="?tab=lampiran&amp;sub=rapat&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🤝 Rapat Dinas</a>
        <a class="bp-tab sm <?= $lmpSubNav === 'pemeliharaan' ? 'active' : ''; ?>" style="padding:6px 12px;font-size:12px" href="?tab=lampiran&amp;sub=pemeliharaan&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🔨 Pemeliharaan</a>
        <a class="bp-tab sm <?= $lmpSubNav === 'sppd' ? 'active' : ''; ?>" style="padding:6px 12px;font-size:12px" href="?tab=lampiran&amp;sub=sppd&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🚗 SPPD</a>
      </div>
    <?php elseif ($tab === 'stok'): ?>
      <div class="bp-tab-group" style="width:100%;padding-top:4px;border-top:1px dashed var(--play-row-border,#cbd5e1)">
        <span class="bp-tab-lbl">📦 Sub-Menu Persediaan &amp; Aset:</span>
        <a class="bp-tab sm <?= $stokSubNav === 'bhp' ? 'active' : ''; ?>" style="padding:6px 12px;font-size:12px" href="?tab=stok&amp;sub=bhp&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📦 Stok Barang (BHP)</a>
        <a class="bp-tab sm <?= $stokSubNav === 'aset' ? 'active' : ''; ?>" style="padding:6px 12px;font-size:12px" href="?tab=stok&amp;sub=aset&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🏛️ Inventaris Aset / KIB</a>
      </div>
    <?php endif; ?>
  </nav>
  <?php endif; ?>

  <!-- ================= TAB OPS: BERANDA SIMPEL OPS (1 KOTAK UPLOAD PINTAR + CHECKLIST SI & SPJ) ================= -->
  <?php if ($tab === 'ops'): ?>
  <div class="ops-hero">
    <section class="ops-card-act" style="border-color:rgba(37,99,235,.4)">
      <div>
        <h3>📄 1. Upload PDF ARKAS (Otomatis Kenali Jenisnya)</h3>
        <p>Masukkan <strong>1 file PDF apa saja</strong> — <strong>RAPBS</strong>, <strong>BKU</strong>, atau <strong>Invoice SIPLah</strong>. Sistem otomatis membaca dan langsung menyiapkan datanya untuk SI &amp; SPJ.</p>
      </div>
      <div class="ops-drop">
        <input type="file" id="opsSmartPdfInp" accept=".pdf,application/pdf" style="font-size:12.5px;max-width:255px">
        <button type="button" class="bp-btn sm" id="btnOpsReadSmartPdf">📥 Baca PDF</button>
      </div>
      <div id="opsSmartStatus" style="display:none;font-size:12.5px;margin:0"></div>
    </section>

    <section class="ops-card-act">
      <div>
        <h3>💸 2. Bikin SI (Transfer Bank)</h3>
        <p>Pilih akun Bank penerima (Toko / PTK / VA) lalu centang uraian dari RAPBS — langsung jadi surat <strong>Standing Instruction</strong> siap cetak.</p>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <a class="bp-btn print" href="?tab=si&amp;ui=simple&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" style="flex:1;justify-content:center">💸 Bikin SI Baru →</a>
        <?php if (!empty($siList[0]['id_si'])): ?>
          <a class="bp-btn muted sm" href="cetak.php?doc=si&amp;id=<?= (int)$siList[0]['id_si']; ?>" title="Cetak SI terakhir">🖨️ SI Terakhir</a>
        <?php endif; ?>
      </div>
    </section>

    <section class="ops-card-act">
      <div>
        <h3>🧾 3. Bikin SPJ (SP / BAST / A2)</h3>
        <p>Ambil dari transaksi <strong>BKU</strong> atau <strong>RAPBS</strong>, pilih Toko &amp; cara bayar. Belanja <strong>SIPLah</strong> otomatis cetak tanpa Kwitansi A2.</p>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <a class="bp-btn save" href="?tab=spj&amp;ui=simple&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" style="flex:1;justify-content:center">🧾 Bikin SPJ Baru →</a>
      </div>
    </section>
  </div>

  <!-- Hasil Pratinjau 1-Kotak Upload PDF Pintar -->
  <section class="bp-card" id="opsSmartResultCard" style="display:none;border:1.5px solid rgba(16,185,129,.45);background:rgba(16,185,129,.05)">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px">
      <strong style="font-size:15px" id="opsSmartTitle">Hasil Pembacaan PDF</strong>
      <button type="button" class="bp-btn muted sm" id="btnOpsCloseSmart">✕ Tutup</button>
    </div>
    <div id="opsSmartBody"></div>
  </section>

  <!-- Checklist Kerja Harian OPS -->
  <section class="bp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px">
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <h2 style="margin:0">✅ Daftar Kerja OPS — Tinggal Klik Jadi SI / SPJ</h2>
        <button type="button" class="bp-btn <?= $recentBelanja ? '' : 'muted'; ?> sm ops-list-switch" data-target="bku_spj">🧾 Realisasi BKU / SPJ (<?= count($recentBelanja); ?>)</button>
        <button type="button" class="bp-btn <?= !$recentBelanja ? '' : 'muted'; ?> sm ops-list-switch" data-target="rkas_plan">📋 Rencana RAPBS (<?= count($rkasList); ?>)</button>
      </div>
      <input type="search" id="opsChecklistSearch" class="bp-fc" style="width:240px;min-height:34px;font-size:12.5px" placeholder="🔍 Cari nama barang / toko...">
    </div>

    <div id="opsPaneBkuSpj" style="<?= $recentBelanja ? '' : 'display:none;'; ?>">
      <div class="bp-tbl-wrap">
        <table class="bp-tbl" id="opsBkuSpjTable">
          <thead>
            <tr>
              <th>Tanggal &amp; Bukti</th>
              <th>Belanja &amp; Penyedia</th>
              <th class="bp-num">Nominal</th>
              <th>Status</th>
              <th>Langkah Selanjutnya</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentBelanja as $btO):
                $isSipO = bosp_is_siplah_trx($btO);
                $penO = trim((string)($btO['penerima_nama'] ?? ''));
                $needsComp = ($penO === '' || empty($btO['items_json']));
                $hayO = strtolower($btO['no_bukti'] . ' ' . $btO['uraian'] . ' ' . $penO . ($isSipO ? ' siplah' : ''));
            ?>
              <tr data-ops-search="<?= bosp_h($hayO); ?>">
                <td style="white-space:nowrap">
                  <strong><?= bosp_h($btO['no_bukti']); ?></strong>
                  <div><small><?= bosp_h(bosp_tgl_indo($btO['tanggal'])); ?></small></div>
                </td>
                <td>
                  <strong><?= bosp_h($btO['uraian']); ?></strong>
                  <div><small><?= $penO !== '' ? ('🏪 ' . bosp_h($penO)) : '<span style="color:#d97706">Toko/Penerima belum dipilih</span>'; ?></small></div>
                </td>
                <td class="bp-num"><strong><?= bosp_h(bosp_rupiah($btO['nominal_bruto'])); ?></strong></td>
                <td>
                  <?php if ($needsComp): ?>
                    <span class="bp-pill warn">⚠️ Lengkapi Toko / Barang</span>
                  <?php else: ?>
                    <span class="bp-pill ok">✓ Siap Cetak SPJ</span>
                  <?php endif; ?>
                  <?php if ($isSipO): ?>
                    <div style="margin-top:3px"><span class="bp-pill info" style="font-size:10px">🛒 SIPLah · Tanpa A2</span></div>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap">
                  <div style="display:flex;gap:5px;flex-wrap:wrap">
                    <?php if ($needsComp): ?>
                      <a class="bp-btn sm" href="?tab=spj&amp;ui=simple&amp;edit_trx=<?= (int)$btO['id_trx']; ?>&amp;tahun=<?= $tahun; ?>">✏️ Lengkapi SPJ →</a>
                    <?php else: ?>
                      <a class="bp-btn save sm" href="cetak.php?doc=paket_spj&amp;id=<?= (int)$btO['id_trx']; ?>"><?= $isSipO ? '📦 Cetak SP+BAST' : '📦 Cetak Paket SPJ'; ?></a>
                      <a class="bp-btn muted sm" href="?tab=spj&amp;ui=simple&amp;edit_trx=<?= (int)$btO['id_trx']; ?>&amp;tahun=<?= $tahun; ?>">✏️</a>
                    <?php endif; ?>
                    <a class="bp-btn print sm" href="?tab=si&amp;ui=simple&amp;from_trx=<?= (int)$btO['id_trx']; ?>&amp;tahun=<?= $tahun; ?>">💸 Bikin SI</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$recentBelanja): ?>
              <tr><td colspan="5" style="text-align:center;padding:24px;opacity:.75">Belum ada transaksi belanja / BKU di TA <?= $tahun; ?>. Upload <strong>PDF BKU</strong> di kotak atas atau buat SPJ baru.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div id="opsPaneRkasPlan" style="<?= !$recentBelanja ? '' : 'display:none;'; ?>">
      <div class="bp-tbl-wrap">
        <table class="bp-tbl" id="opsRkasPlanTable">
          <thead>
            <tr>
              <th>Uraian Item RAPBS</th>
              <th>Bulan / Sumber</th>
              <th class="bp-num">Anggaran &amp; Sisa</th>
              <th>Status</th>
              <th>Aksi 1-Klik</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rkasList as $rkO):
                $ridO = (int)$rkO['id_rkas'];
                $angO = (int)$rkO['anggaran'];
                $relO = (int)$rkO['realisasi'];
                $siUsedO = (int)($rkasSiUsed[$ridO] ?? 0);
                $sisaO = max(0, $angO - $relO - $siUsedO);
                $bO = (int)($rkO['bulan'] ?? 0);
                $hayR = strtolower($rkO['uraian'] . ' ' . $rkO['nama_kegiatan'] . ' ' . $rkO['sumber_dana']);
            ?>
              <tr data-ops-search="<?= bosp_h($hayR); ?>" class="<?= ($sisaO <= 0 && $siUsedO > 0 && $relO < $angO) ? 'bp-rkas-row-locked' : ''; ?>">
                <td>
                  <strong><?= bosp_h($rkO['uraian']); ?></strong>
                  <div><small><?= bosp_h($rkO['nama_kegiatan'] ?: $rkO['nama_rekening']); ?></small></div>
                </td>
                <td style="white-space:nowrap">
                  <span class="bp-pill <?= $bO > 0 ? 'info' : 'muted'; ?>" style="font-size:10.5px"><?= bosp_h(bosp_rkas_bulan_label($bO, true)); ?></span>
                  <div><small><?= bosp_h(bosp_sumber_short_label((string)$rkO['sumber_dana'])); ?></small></div>
                </td>
                <td class="bp-num">
                  <strong><?= bosp_h(bosp_rupiah($angO)); ?></strong>
                  <div><small style="color:<?= $sisaO > 0 ? '#2563eb' : '#059669'; ?>">Sisa <?= bosp_h(bosp_rupiah($sisaO)); ?></small></div>
                </td>
                <td>
                  <?php if ($relO >= $angO): ?>
                    <span class="bp-pill ok">🟢 SPJ Selesai</span>
                  <?php elseif ($siUsedO > 0): ?>
                    <span class="bp-pill lock-warn">🟡 Baru Ada SI</span>
                  <?php else: ?>
                    <span class="bp-pill muted">⚪ Belum</span>
                  <?php endif; ?>
                </td>
                <td style="white-space:nowrap">
                  <div style="display:flex;gap:5px;flex-wrap:wrap">
                    <a class="bp-btn print sm" href="?tab=si&amp;ui=simple&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>&amp;from_rkas=<?= $ridO; ?>">💸 SI</a>
                    <a class="bp-btn save sm" href="?tab=spj&amp;ui=simple&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>&amp;from_rkas=<?= $ridO; ?>">🧾 SPJ</a>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$rkasList): ?>
              <tr><td colspan="5" style="text-align:center;padding:24px;opacity:.75">Belum ada data RAPBS. Upload <strong>PDF RAPBS</strong> lewat kotak di atas agar daftar ini otomatis terisi.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- ================= TAB 0: UPLOAD KERTAS KERJA RKAS & REALISASI ================= -->
  <?php elseif ($tab === 'rkas'): ?>
  <section class="bp-card">
    <?php if ($rkasActive['count'] > 0): ?>
      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:6px">
        <div>
          <h2 style="margin:0 0 4px">📋 Data Inti / Acuan RAPBS <?= $sumber !== 'Semua' ? (bosp_h($sumber) . ' ') : '1 Tahun '; ?>(TA <?= $tahun; ?>)</h2>
          <p style="font-size:12.5px;color:var(--play-muted,#475569);margin:0">
            Tersimpan <strong><?= (int)$rkasActive['count']; ?> item</strong>
            (<?= bosp_h($sumber !== 'Semua' ? $sumber : (implode(', ', array_keys($rkasStats['sources'])) ?: 'BOSP')); ?>) ·
            Pagu <strong><?= bosp_h(bosp_rupiah($rkasActive['anggaran'])); ?></strong> ·
            Sisa Pagu <strong style="color:#2563eb"><?= bosp_h(bosp_rupiah($rkasActive['sisa'])); ?></strong>.
            Tinggal pilih langsung di menu <strong>SI</strong>, <strong>SPJ</strong>, <strong>Upload Invoice</strong>, <strong>BKU</strong> &amp; <strong>Laporan</strong> tanpa upload atau cari ulang.
          </p>
        </div>
        <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
          <a class="bp-btn save sm" href="?tab=spj&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🧾 Buat SPJ</a>
          <a class="bp-btn muted sm" href="?tab=si&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">💸 Buat SI</a>
          <button type="button" class="bp-btn sm" id="btnToggleRkasUpload">📤 Upload / Tambah RAPBS (BOSP / BOSKIN)</button>
        </div>
      </div>
    <?php else: ?>
      <h2>📋 Upload Data Inti RAPBS <?= $sumber !== 'Semua' ? (bosp_h($sumber) . ' ') : '(BOSP Reguler &amp; BOS Kinerja) '; ?>dari ARKAS</h2>
      <p style="font-size:13px;color:var(--play-muted,#475569);margin:0 0 12px">
        Anda bisa menyimpan <strong>BOSP Reguler</strong> dan <strong>BOS Kinerja</strong> secara terpisah (tahunan maupun per bulan Januari–Desember).
        Pilih jenis dana dan slot bulan di bawah — semuanya tersimpan rapi tanpa saling menimpa!
      </p>
    <?php endif; ?>

    <div id="rkasUploadWrap"<?= $rkasActive['count'] > 0 ? ' style="display:none;margin-top:12px;padding-top:12px;border-top:1px dashed var(--play-row-border,#cbd5e1)"' : ''; ?>>
    <form method="post" enctype="multipart/form-data" id="formRkasUpload">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="import_rkas">
      <input type="hidden" name="active_tab" value="rkas">
      <input type="hidden" name="rkas_payload_json" id="rkasPayloadJson" value="">

      <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;padding:10px 14px;border-radius:12px;background:rgba(37,99,235,.07);border:1px solid rgba(37,99,235,.28);margin-bottom:10px">
        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
          <div style="display:flex;gap:6px;align-items:center">
            <strong style="font-size:12.5px">💼 Jenis Dana:</strong>
            <select class="bp-fc" name="rkas_sumber" id="selImpRkasSumber" style="width:210px;min-height:34px;font-weight:700">
              <option value="AUTO" <?= $sumber === 'Semua' ? 'selected' : ''; ?>>✨ Otomatis Deteksi PDF</option>
              <option value="BOSP Reguler" <?= $sumber === 'BOSP Reguler' ? 'selected' : ''; ?>>📘 BOSP Reguler</option>
              <option value="BOSP Kinerja" <?= $sumber === 'BOSP Kinerja' ? 'selected' : ''; ?>>🏆 BOS Kinerja (BOSKIN)</option>
              <option value="BOSP Daerah" <?= $sumber === 'BOSP Daerah' ? 'selected' : ''; ?>>🏛️ BOSP Daerah</option>
              <option value="BOSP Afirmasi" <?= $sumber === 'BOSP Afirmasi' ? 'selected' : ''; ?>>🎯 BOSP Afirmasi</option>
              <option value="SiLPA" <?= $sumber === 'SiLPA' ? 'selected' : ''; ?>>💼 SiLPA</option>
            </select>
          </div>
          <div style="display:flex;gap:6px;align-items:center">
            <strong style="font-size:12.5px">📁 Folder Bulan:</strong>
            <select class="bp-fc" name="rkas_bulan" id="selImpRkasBulan" style="width:210px;min-height:34px;font-weight:700">
              <option value="0" <?= $bulan === 0 ? 'selected' : ''; ?>>📅 Tahunan (1 Tahun Penuh)</option>
              <?php for ($mb = 1; $mb <= 12; $mb++): ?>
                <option value="<?= $mb; ?>" <?= $bulan === $mb ? 'selected' : ''; ?>>🗓️ Bulan <?= bosp_h(bosp_bulan_nama($mb)); ?></option>
              <?php endfor; ?>
            </select>
          </div>
        </div>
        <div id="rkasDetBulanBadge" style="font-size:12px;color:var(--play-muted,#475569)">BOSP Reguler &amp; BOS Kinerja disimpan terpisah per bulan tanpa saling menimpa.</div>
      </div>

      <div class="bp-dropzone" id="rkasDropzone">
        <div>
          <strong style="font-size:14px;display:block;margin-bottom:3px">📄 Pilih / Seret PDF Kertas Kerja RKAS atau Excel ARKAS (.pdf / .xlsx)</strong>
          <small style="color:var(--play-muted,#475569)">File dibaca langsung &amp; ditampilkan pratinjaunya sebelum disimpan ke database BOSP.</small>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <input type="file" name="rkas_pdf_direct" id="rkasFileInp" accept=".pdf,.xlsx,.xls,application/pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" style="max-width:280px;font-size:12.5px">
          <button type="button" class="bp-btn" id="btnParseRkas">📥 Baca &amp; Ekstrak RKAS</button>
          <button type="submit" class="bp-btn muted sm" id="btnDirectUploadRkas" title="Kirim langsung file PDF ke server jika pratinjau tidak dipakai">⚡ Upload Langsung PDF</button>
        </div>
      </div>

      <div id="rkasParseStatus" style="display:none;margin-bottom:12px"></div>

      <div id="rkasPreviewCard" style="display:none;padding:16px;border:1.5px solid rgba(16,185,129,.4);border-radius:16px;background:rgba(16,185,129,.06)">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:10px;margin-bottom:10px">
          <div>
            <strong style="font-size:15px" id="rkasPrevTitle">Hasil Ekstraksi RKAS</strong>
            <div style="font-size:12.5px;color:var(--play-muted,#475569);margin-top:3px" id="rkasPrevSub"></div>
          </div>
          <div id="rkasPrevBadge"></div>
        </div>

        <div id="rkasPrevPejabat" style="font-size:12.5px;padding:9px 12px;border-radius:10px;background:rgba(59,130,246,.08);margin-bottom:10px"></div>
        <div id="rkasPrevReconWarn" style="display:none;font-size:12.5px;padding:10px 12px;border-radius:10px;background:rgba(245,158,11,.14);border:1px solid rgba(217,119,6,.45);color:#92400e;margin-bottom:10px"></div>

        <div style="display:flex;gap:16px;flex-wrap:wrap;font-size:12.5px;margin-bottom:12px">
          <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer">
            <input type="checkbox" name="replace_existing" value="1" checked>
            <span>Ganti RKAS lama pada <strong>bulan &amp; sumber dana yang sama</strong> (bulan lain tetap aman tersimpan)</span>
          </label>
          <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer">
            <input type="checkbox" name="sync_setting" value="1" checked>
            <span>Sinkronkan Pagu, Tahun, Kepsek, Bendahara &amp; Komite ke Pengaturan</span>
          </label>
          <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer">
            <input type="checkbox" name="auto_penerimaan" value="1" checked>
            <span>Otomatis catat Penerimaan BOSP non-nol ke BKU</span>
          </label>
        </div>

        <div class="bp-tbl-wrap" style="max-height:310px;overflow-y:auto;margin-bottom:12px">
          <table class="bp-tbl" style="font-size:12px">
            <thead>
              <tr>
                <th style="width:28px"><input type="checkbox" id="chkPrevAll" checked></th>
                <th>No</th>
                <th>Kegiatan &amp; Sumber</th>
                <th>Kode Rekening</th>
                <th>Uraian Item Belanja</th>
                <th class="bp-num">Anggaran</th>
              </tr>
            </thead>
            <tbody id="rkasPrevTbody"></tbody>
          </table>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <button type="submit" class="bp-btn save" id="btnConfirmImportRkas">✓ Simpan Semua Rincian RKAS ke Database BOSP</button>
          <button type="button" class="bp-btn muted sm" id="btnCancelRkasPreview">Tutup Pratinjau</button>
        </div>
      </div>
    </form>
    </div>
  </section>

  <!-- LEMARI PENYIMPANAN RAPBS PER BULAN (BOSP REGULER & BOS KINERJA) -->
  <section class="bp-card">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap;margin-bottom:10px">
      <div>
        <h2 style="margin:0 0 2px">🗂️ Tempat Simpan RAPBS Per Sumber &amp; Per Bulan (TA <?= $tahun; ?>)</h2>
        <small style="color:var(--play-muted,#475569)">
          📘 <strong>BOSP Reguler: <?= bosp_h(bosp_rupiah($rkasStats['sources']['BOSP Reguler'] ?? 0)); ?></strong> &nbsp;·&nbsp;
          🏆 <strong>BOS Kinerja: <?= bosp_h(bosp_rupiah($rkasStats['sources']['BOSP Kinerja'] ?? 0)); ?></strong>
          <?php foreach ($rkasStats['sources'] as $exS => $exV): if (in_array($exS, ['BOSP Reguler', 'BOSP Kinerja'], true)) continue; ?>
            &nbsp;·&nbsp; 💼 <strong><?= bosp_h($exS); ?>: <?= bosp_h(bosp_rupiah($exV)); ?></strong>
          <?php endforeach; ?>
        </small>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
        <button type="button" class="bp-btn muted sm btn-quick-upload-src" data-sumber="BOSP Reguler">📘 + Upload BOSP Reguler</button>
        <button type="button" class="bp-btn muted sm btn-quick-upload-src" data-sumber="BOSP Kinerja">🏆 + Upload BOS Kinerja</button>
      </div>
    </div>
    <div class="bp-mfold-grid" id="rkasMonthLocker">
      <?php
          $slotIndices = array_merge([0], range(1, 12));
          foreach ($slotIndices as $msIdx):
              $mStatRaw = $rkasStats['by_bulan'][$msIdx] ?? null;
              if ($sumber !== 'Semua') {
                  $mStatSrc = ($mStatRaw && !empty($mStatRaw['sources'][$sumber])) ? $mStatRaw['sources'][$sumber] : null;
                  $mCnt = $mStatSrc ? (int)$mStatSrc['count'] : 0;
                  $mAng = $mStatSrc ? (int)$mStatSrc['anggaran'] : 0;
                  $mSisa = $mStatSrc ? (int)$mStatSrc['sisa'] : 0;
                  $mSourcesShow = [];
              } else {
                  $mCnt = $mStatRaw ? (int)$mStatRaw['count'] : 0;
                  $mAng = $mStatRaw ? (int)$mStatRaw['anggaran'] : 0;
                  $mSisa = $mStatRaw ? (int)$mStatRaw['sisa'] : 0;
                  $mSourcesShow = $mStatRaw['sources'] ?? [];
              }
              $hasData = $mCnt > 0;
              $isFocusM = ($bulan === $msIdx && $hasData) || ($msIdx > 0 && $bulan === $msIdx);
              $mLblShort = $msIdx === 0 ? 'Tahunan (1 Thn)' : bosp_bulan_nama($msIdx);
      ?>
        <div class="bp-mfold-card <?= $hasData ? 'has-data' : ''; ?> <?= $isFocusM ? 'active' : ''; ?>" data-mcard="<?= $msIdx; ?>">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:4px">
            <strong style="font-size:12.5px"><?= $msIdx === 0 ? '📅 ' : '🗓️ '; ?><?= bosp_h($mLblShort); ?></strong>
            <?php if ($hasData): ?>
              <span class="bp-pill ok" style="font-size:10px"><?= $mCnt; ?> item</span>
            <?php else: ?>
              <span class="bp-pill" style="font-size:10px;background:rgba(148,163,184,.18);color:var(--play-muted,#64748b)">Kosong</span>
            <?php endif; ?>
          </div>
          <?php if ($hasData): ?>
            <div style="font-size:12px">
              <strong style="color:#059669"><?= bosp_h(bosp_rupiah($mAng)); ?></strong>
              <div style="font-size:10.5px;color:var(--play-muted,#64748b)">Sisa: <?= bosp_h(bosp_rupiah($mSisa)); ?><?= $sumber !== 'Semua' ? (' · ' . bosp_h(bosp_sumber_short_label($sumber))) : ''; ?></div>
              <?php if (!empty($mSourcesShow)): ?>
                <div style="display:flex;gap:3px;flex-wrap:wrap;margin-top:3px">
                  <?php foreach ($mSourcesShow as $msKey => $msInfo): ?>
                    <span class="bp-pill <?= $msKey === 'BOSP Kinerja' ? 'src-kin' : ($msKey === 'BOSP Reguler' ? 'src-reg' : 'src-oth'); ?>" style="font-size:9.5px;padding:1px 6px"><?= bosp_h(bosp_sumber_short_label($msKey)); ?>: <?= (int)$msInfo['count']; ?> (<?= bosp_h(bosp_rupiah($msInfo['anggaran'])); ?>)</span>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>
            <div style="display:flex;gap:4px;align-items:center;flex-wrap:wrap">
              <button type="button" class="bp-btn save sm btn-mfold-pick" data-bulan="<?= $msIdx; ?>" style="flex:1;height:26px;font-size:11px">📂 Buka</button>
              <button type="button" class="bp-btn muted sm btn-mfold-upload" data-bulan="<?= $msIdx; ?>" title="Upload / Ganti PDF RAPBS <?= bosp_h($mLblShort); ?>" style="height:26px;padding:0 8px;font-size:11px">📤</button>
              <form method="post" style="display:inline" onsubmit="return confirm('Hapus data RAPBS <?= $sumber !== 'Semua' ? bosp_h($sumber) . ' ' : ''; ?>TA <?= $tahun; ?> folder <?= bosp_h($mLblShort); ?>?')">
                <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                <input type="hidden" name="aksi" value="hapus_rkas_bulan">
                <input type="hidden" name="del_rkas_bulan" value="<?= $msIdx; ?>">
                <input type="hidden" name="del_rkas_sumber" value="<?= bosp_h($sumber); ?>">
                <button type="submit" class="bp-btn danger sm" title="Hapus RAPBS <?= bosp_h($mLblShort); ?>" style="height:26px;padding:0 7px;font-size:11px">🗑️</button>
              </form>
            </div>
          <?php else: ?>
            <div style="font-size:11px;color:var(--play-muted,#64748b)">Belum ada RAPBS<?= $sumber !== 'Semua' ? (' ' . bosp_h(bosp_sumber_short_label($sumber))) : ''; ?></div>
            <button type="button" class="bp-btn muted sm btn-mfold-upload" data-bulan="<?= $msIdx; ?>" style="height:26px;font-size:11px;width:100%">+ Upload <?= bosp_h($msIdx === 0 ? 'Tahunan' : bosp_bulan_nama($msIdx)); ?></button>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <?php
    $rkasPaketDisplay = ($sumber === 'Semua')
        ? $rkasStats['paket_groups']
        : array_values(array_filter($rkasStats['paket_groups'], static function ($pg) use ($sumber) {
            return strcasecmp((string)($pg['sumber_dana'] ?? ''), $sumber) === 0;
        }));
  ?>
  <?php if ($rkasPaketDisplay): ?>
  <section class="bp-card">
    <h2>⚡ Paket Cepat SPJ &amp; SI (Dikelompokkan Otomatis dari RKAS <?= $sumber !== 'Semua' ? (bosp_h($sumber) . ' ') : ''; ?><?= $tahun; ?>)</h2>
    <p style="font-size:12.5px;color:var(--play-muted,#475569);margin:0 0 10px">
      Klik salah satu paket rekening di bawah untuk langsung menggabungkan seluruh item belum SPJ dalam sub-kegiatan &amp; sumber dana yang sama menjadi <strong>1 Kwitansi A2 + BAST</strong> atau <strong>Standing Instruction</strong>!
    </p>
    <div class="bp-pkg-grid">
      <?php foreach (array_slice($rkasPaketDisplay, 0, 12) as $pkg):
          $idsCsv = implode(',', $pkg['ids']);
          $pkgSrcUrl = '&amp;sumber=' . urlencode((string)$pkg['sumber_dana']);
      ?>
        <div class="bp-pkg-card">
          <div>
            <div style="display:flex;justify-content:space-between;gap:6px;align-items:center;margin-bottom:4px">
              <div style="display:flex;gap:4px;align-items:center;flex-wrap:wrap">
                <span class="bp-pill <?= (int)($pkg['bulan'] ?? 0) > 0 ? 'ok' : 'info'; ?>">📅 <?= bosp_h(bosp_rkas_bulan_label((int)($pkg['bulan'] ?? 0), true)); ?></span>
                <span class="bp-pill info"><?= bosp_h($pkg['kode_kegiatan']); ?></span>
              </div>
              <small style="font-weight:700;color:var(--play-muted,#64748b)"><?= bosp_h($pkg['sumber_dana']); ?></small>
            </div>
            <strong style="font-size:13px;display:block;line-height:1.3"><?= bosp_h($pkg['nama_rekening'] ?: $pkg['kode_rekening']); ?></strong>
            <small style="color:var(--play-muted,#64748b)"><?= bosp_h($pkg['kode_rekening']); ?> · <?= (int)$pkg['count']; ?> item belum SPJ</small>
          </div>
          <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;padding-top:6px;border-top:1px dashed var(--play-row-border,#cbd5e1)">
            <strong style="font-size:13.5px;color:#2563eb"><?= bosp_h(bosp_rupiah($pkg['total_sisa'])); ?></strong>
            <div style="display:flex;gap:4px">
              <a class="bp-btn save sm" href="?tab=spj&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $pkgSrcUrl; ?>&amp;from_rkas=<?= urlencode($idsCsv); ?>">🧾 Buat SPJ</a>
              <a class="bp-btn muted sm" href="?tab=si&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $pkgSrcUrl; ?>&amp;from_rkas=<?= urlencode($idsCsv); ?>">💸 SI</a>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="bp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
      <div>
        <h2 style="margin:0">📊 Daftar Item Belanja RKAS <?= $sumber !== 'Semua' ? (bosp_h($sumber) . ' ') : ''; ?>Tahun <?= $tahun; ?> (<span id="rkasHdrCount"><?= (int)$rkasActive['count']; ?></span> Item)</h2>
        <?php if ($rkasStats['count'] > 0): ?>
          <small style="color:var(--play-muted,#475569)">
            Total Pagu: <strong id="rkasHdrPagu"><?= bosp_h(bosp_rupiah($rkasActive['anggaran'])); ?></strong> ·
            Terealisasi SPJ: <strong id="rkasHdrRel" style="color:#059669"><?= bosp_h(bosp_rupiah($rkasActive['realisasi'])); ?></strong> ·
            Sisa Pagu: <strong id="rkasHdrSisa" style="color:#2563eb"><?= bosp_h(bosp_rupiah($rkasActive['sisa'])); ?></strong>
          </small>
        <?php endif; ?>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
        <?php if ($rkasList): ?>
          <select id="rkasFiltBulan" class="bp-fc" style="width:155px;min-height:34px;font-size:12px">
            <option value="">Semua Bulan RAPBS</option>
            <?php foreach (array_merge([0], range(1, 12)) as $fbOpt):
                if (!isset($rkasStats['by_bulan'][$fbOpt])) continue;
            ?>
              <option value="<?= $fbOpt; ?>" <?= ($bulan === $fbOpt && isset($rkasStats['by_bulan'][$fbOpt]) && ($bulan > 0 || count($rkasStats['by_bulan']) === 1)) ? 'selected' : ''; ?>>
                <?= bosp_h(($fbOpt === 0 ? '📅 Tahunan' : '🗓️ ' . bosp_bulan_nama($fbOpt)) . ' (' . (int)$rkasStats['by_bulan'][$fbOpt]['count'] . ')'); ?>
              </option>
            <?php endforeach; ?>
          </select>
          <select id="rkasFiltSumber" class="bp-fc" style="width:150px;min-height:34px;font-size:12px">
            <option value="">Semua Sumber</option>
            <?php foreach (array_keys($rkasStats['sources']) as $sOpt): ?>
              <option value="<?= bosp_h($sOpt); ?>" <?= ($sumber !== 'Semua' && $sumber === $sOpt) ? 'selected' : ''; ?>><?= bosp_h($sOpt); ?></option>
            <?php endforeach; ?>
          </select>
          <select id="rkasFiltKeg" class="bp-fc" style="width:200px;min-height:34px;font-size:12px">
            <option value="">Semua Kegiatan</option>
            <?php foreach ($rkasStats['kegiatans'] as $kk => $nk): ?>
              <option value="<?= bosp_h($kk); ?>"><?= bosp_h($kk . ($nk ? ' — ' . mb_substr($nk, 0, 32) : '')); ?></option>
            <?php endforeach; ?>
          </select>
          <select id="rkasFiltStat" class="bp-fc" style="width:130px;min-height:34px;font-size:12px">
            <option value="">Semua Status</option>
            <option value="belum">Belum SPJ</option>
            <option value="sebagian">Sebagian</option>
            <option value="selesai">Selesai</option>
          </select>
          <input type="search" id="rkasSearch" class="bp-fc" style="width:190px;min-height:34px;font-size:12px" placeholder="🔍 Cari item RKAS...">
          <button type="button" class="bp-btn muted sm" id="btnRkasPickUnfinished">☑️ Pilih Belum SPJ</button>
          <form method="post" style="display:inline" onsubmit="return confirm('Hapus daftar RKAS <?= $sumber !== 'Semua' ? bosp_h($sumber) . ' ' : 'seluruh '; ?>TA <?= $tahun; ?>? (Transaksi SPJ/BKU tidak ikut terhapus)')">
            <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
            <input type="hidden" name="aksi" value="hapus_rkas_tahun">
            <input type="hidden" name="del_rkas_sumber" value="<?= bosp_h($sumber); ?>">
            <button type="submit" class="bp-btn danger">🗑️ Reset RKAS <?= $sumber !== 'Semua' ? bosp_h(bosp_sumber_short_label($sumber)) . ' ' : ''; ?><?= $tahun; ?></button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <div class="bp-tbl-wrap">
      <table class="bp-tbl" id="rkasTable">
        <thead>
          <tr>
            <th style="width:28px"><input type="checkbox" id="chkRkasAll"></th>
            <th style="width:52px">No</th>
            <th>Kegiatan &amp; Kode Rekening</th>
            <th>Uraian Belanja (RKAS)</th>
            <th class="bp-num">Anggaran</th>
            <th class="bp-num">Realisasi / Sisa</th>
            <th>Aksi SPJ &amp; SI</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rkasList as $rk):
              $rid = (int)$rk['id_rkas'];
              $ang = (int)$rk['anggaran'];
              $rel = (int)$rk['realisasi'];
              $siUsedRow = (int)($rk['si_used'] ?? 0);
              $sisa = max(0, $ang - $rel);
              $sisaBebas = max(0, $ang - $rel - $siUsedRow);
              $pct = $ang > 0 ? min(100, round((($rel + $siUsedRow) / $ang) * 100)) : 0;
              $stRk = (string)($rk['status_spj'] ?? 'belum');
              $blnRk = (int)($rk['bulan'] ?? 0);
              $blnRkShort = bosp_rkas_bulan_label($blnRk, true);
              $hay = strtolower($rk['kode_kegiatan'] . ' ' . $rk['nama_kegiatan'] . ' ' . $rk['kode_rekening'] . ' ' . $rk['nama_rekening'] . ' ' . $rk['uraian'] . ' ' . $rk['sumber_dana'] . ' ' . bosp_rkas_bulan_label($blnRk));
              $rkLockCls = ($ang > 0 && $sisaBebas <= 0) ? 'bp-rkas-row-locked' : ($siUsedRow > 0 ? 'bp-rkas-row-partial' : '');
          ?>
            <tr class="<?= $rkLockCls; ?>"
                data-sumber="<?= bosp_h($rk['sumber_dana']); ?>"
                data-bulan="<?= $blnRk; ?>"
                data-keg="<?= bosp_h($rk['kode_kegiatan']); ?>"
                data-stat="<?= bosp_h($stRk); ?>"
                data-ang="<?= $ang; ?>"
                data-rel="<?= $rel; ?>"
                data-sisa="<?= $sisa; ?>"
                data-search="<?= bosp_h($hay); ?>">
              <td>
                <input type="checkbox" class="chk-rkas-row" value="<?= $rid; ?>" data-nom="<?= $sisaBebas > 0 ? $sisaBebas : ($sisa > 0 ? $sisa : $ang); ?>" data-stat="<?= bosp_h($stRk); ?>">
              </td>
              <td>
                <strong>#<?= (int)$rk['no_urut']; ?></strong>
                <div style="margin-top:2px"><span class="bp-pill <?= $blnRk > 0 ? 'ok' : 'info'; ?>" style="font-size:10px">📅 <?= bosp_h($blnRkShort); ?></span></div>
                <?php $srcBadgeCls = $rk['sumber_dana'] === 'BOSP Kinerja' ? 'src-kin' : ($rk['sumber_dana'] === 'BOSP Reguler' ? 'src-reg' : 'src-oth'); ?>
                <div style="margin-top:2px"><span class="bp-pill <?= $srcBadgeCls; ?>" style="font-size:10px"><?= bosp_h($rk['sumber_dana'] === 'BOSP Kinerja' ? 'BOS Kinerja' : $rk['sumber_dana']); ?></span></div>
              </td>
              <td>
                <div><strong><?= bosp_h($rk['kode_kegiatan']); ?></strong> <small><?= bosp_h($rk['nama_kegiatan']); ?></small></div>
                <div><small style="font-family:monospace"><?= bosp_h($rk['kode_rekening']); ?></small> <small><?= bosp_h($rk['nama_rekening']); ?></small></div>
              </td>
              <td>
                <strong><?= $rk['kode_item'] !== '' ? bosp_h($rk['kode_item'] . '. ') : ''; ?><?= bosp_h($rk['uraian']); ?></strong>
                <?php if ($siUsedRow > 0): ?>
                  <div style="margin-top:3px"><span class="bp-pill lock-warn" style="font-size:10px">🔒 Dipakai di SI: <?= bosp_h(bosp_rupiah($siUsedRow)); ?></span></div>
                <?php endif; ?>
                <div><small><?= bosp_h($rk['jenis_belanja']); ?></small></div>
              </td>
              <td class="bp-num"><strong><?= bosp_h(bosp_rupiah($ang)); ?></strong></td>
              <td class="bp-num">
                <div><?= bosp_h(bosp_rupiah($rel)); ?> <small style="color:<?= $sisaBebas > 0 ? '#2563eb' : '#059669'; ?>">(Sisa <?= bosp_h(bosp_rupiah($sisaBebas)); ?>)</small></div>
                <?php if ($siUsedRow > 0 && $rel > 0): ?><div><small style="color:#b45309">+ SI <?= bosp_h(bosp_rupiah($siUsedRow)); ?></small></div><?php endif; ?>
                <div class="bp-prog"><i style="width:<?= $pct; ?>%"></i></div>
              </td>
              <td style="white-space:nowrap">
                <div style="display:flex;gap:4px;flex-wrap:wrap;align-items:center">
                  <a class="bp-btn save sm" href="?tab=spj&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>&amp;sumber=<?= urlencode((string)$rk['sumber_dana']); ?>&amp;from_rkas=<?= $rid; ?>">🧾 SPJ</a>
                  <a class="bp-btn muted sm" href="?tab=si&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?>&amp;sumber=<?= urlencode((string)$rk['sumber_dana']); ?>&amp;from_rkas=<?= $rid; ?>">💸 SI</a>
                  <form method="post" style="display:inline">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="tandai_rkas_status">
                    <input type="hidden" name="id_rkas" value="<?= $rid; ?>">
                    <input type="hidden" name="status_spj" value="<?= $stRk === 'selesai' ? 'belum' : 'selesai'; ?>">
                    <button type="submit" class="bp-btn sm <?= $stRk === 'selesai' ? 'print' : 'muted'; ?>" title="Ubah status selesai/belum">
                      <?= $stRk === 'selesai' ? '✓ Selesai' : '○ Tandai'; ?>
                    </button>
                  </form>
                  <form method="post" style="display:inline" onsubmit="return confirm('Hapus baris RKAS ini?')">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="hapus_rkas_item">
                    <input type="hidden" name="del_id_rkas" value="<?= $rid; ?>">
                    <button type="submit" class="bp-btn danger">🗑️</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rkasList): ?>
            <tr><td colspan="7" style="text-align:center;padding:28px;opacity:.8">Belum ada data Kertas Kerja RKAS untuk TA <?= $tahun; ?>. Upload file PDF RKAS dari ARKAS di kotak atas.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <div class="bp-rkas-bar" id="rkasBulkBar">
      <div style="font-size:13px;font-weight:700;color:var(--play-text,#f8fafc)">
        <span id="rkasSelCount">0</span> item dipilih · Estimasi Total: <strong id="rkasSelSum">Rp 0</strong>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="button" class="bp-btn" id="btnRkasCheckoutMulti" style="background:linear-gradient(135deg,#f59e0b,#d97706)">🛒 Checkout VA Lintas Rekening (Pecah SPJ + 1 SI)</button>
        <a class="bp-btn save" id="btnRkasToSpj" href="?tab=spj&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🧾 Gabung Jadi 1 SPJ</a>
        <a class="bp-btn print" id="btnRkasToSi" href="?tab=si&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">💸 Kirim ke SI</a>
        <button type="button" class="bp-btn muted sm" id="btnRkasClearSel">Batal Pilih</button>
      </div>
    </div>
  </section>

  <!-- ================= TAB 0B: UPLOAD INVOICE SIPLAH (BANYAK INVOICE SEKALIGUS -> PECAH SPJ + 1 SI) ================= -->
  <?php elseif ($tab === 'invoice'): ?>
  <section class="bp-card">
    <h2>📄 Upload Invoice / Proforma Invoice SIPLah (Bisa 1 atau Banyak Invoice Barengan)</h2>
    <p style="font-size:13px;color:var(--play-muted,#475569);margin:0 0 12px">
      Pilih <strong>1 atau beberapa PDF Invoice / Proforma Invoice SIPLah sekaligus</strong> (misalnya 4 invoice berbeda VA dalam satu pencairan).
      Setiap invoice otomatis dipecah menjadi SPJ per <strong>Kode Rekening RKAS</strong>, lalu seluruh VA-nya digabung menjadi <strong>1 Standing Instruction (SI) + Lampiran I</strong> sekaligus!
    </p>

    <div class="bp-dropzone" id="invDropzone">
      <div>
        <strong style="font-size:14px;display:block;margin-bottom:3px">🧾 Pilih / Seret 1 atau Banyak PDF Invoice SIPLah Sekaligus (.pdf)</strong>
        <small style="color:var(--play-muted,#475569)">Bisa Ctrl+Klik pilih banyak file PDF sekaligus, atau upload bertahap untuk ditambahkan ke daftar batch di bawah.</small>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <input type="file" id="invFileInp" accept=".pdf,application/pdf" multiple style="max-width:290px;font-size:12.5px">
        <button type="button" class="bp-btn" id="btnParseInvoice">📥 Baca &amp; Tambahkan ke Batch</button>
      </div>
    </div>

    <div id="invParseStatus" style="display:none;margin-bottom:12px"></div>

    <form method="post" id="formInvCheckout">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="checkout_rkas_multi">
      <input type="hidden" name="active_tab" value="invoice">
      <input type="hidden" name="checkout_source" value="invoice">
      <input type="hidden" name="batch_invoices_json" id="invBatchJson" value="">

      <div id="invPreviewCard" style="display:none;padding:16px;border:1.5px solid rgba(16,185,129,.4);border-radius:16px;background:rgba(16,185,129,.04)">
        <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px">
          <div>
            <strong style="font-size:15px" id="invPrevTitle">Daftar Invoice SIPLah Siap Proses</strong>
            <div style="font-size:12.5px;color:var(--play-muted,#475569);margin-top:2px" id="invPrevSub"></div>
          </div>
          <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
            <div id="invPrevBadge"></div>
            <button type="button" class="bp-btn danger sm" id="btnClearInvBatch">🗑️ Kosongkan Batch</button>
          </div>
        </div>

        <div id="invBatchContainer" style="display:grid;gap:14px;margin-bottom:14px"></div>

        <div id="invGroupPreview" class="bp-summary-box"></div>

        <div style="display:flex;gap:16px;flex-wrap:wrap;font-size:12.5px;margin-bottom:12px">
          <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer">
            <input type="checkbox" name="buat_si" value="1" checked>
            <span>Sekaligus buat <strong>1 Standing Instruction (SI)</strong> berisi semua baris VA di atas</span>
          </label>
          <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer">
            <input type="checkbox" name="auto_save_va" value="1" checked>
            <span>Simpan otomatis No. VA penyedia ke <strong>List Akun Bank</strong> bila belum terdaftar</span>
          </label>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button type="submit" class="bp-btn save" id="btnSubmitInvCheckout">✅ Simpan Semua SPJ Pecah Rekening + 1 Standing Instruction</button>
        </div>
      </div>
    </form>
  </section>

  <!-- ================= TAB 1: STANDING INSTRUCTION (SI) ================= -->
  <?php elseif ($tab === 'si'): ?>
  <div class="bp-grid2">
    <section class="bp-card">
      <h2>💸 Buat / Edit Standing Instruction (Pemindahbukuan Bank)</h2>
      <form method="post" id="formSi">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="simpan_si">
        <input type="hidden" name="active_tab" value="si">
        <input type="hidden" name="ui_mode" value="<?= bosp_h($uiMode); ?>">
        <input type="hidden" name="id_si" value="<?= (int)$siState['id_si']; ?>">
        <input type="hidden" name="si_items_json" id="siItemsJson" value="">
        <input type="hidden" name="save_and_print_si" id="inpSaveAndPrintSi" value="0">

        <datalist id="dlSiSumberDana">
          <?php foreach (bosp_ordered_sumber_dana($rkasStats, ['BOSP Kinerja', 'BOSP Reguler', 'SiLPA']) as $sSd): ?>
            <option value="<?= bosp_h('Dana ' . $sSd . ' Tahun Anggaran ' . $tahun); ?>">
          <?php endforeach; ?>
        </datalist>
        <datalist id="dlSiTujuan">
          <option value="Operasional / Pengelolaan Sekolah">
          <?php foreach ($rkasStats['kegiatans'] as $kk => $nk): if (!$nk) continue; ?>
            <option value="<?= bosp_h($nk); ?>">
          <?php endforeach; ?>
        </datalist>
        <?php
            $bankNameCounts = [];
            foreach ($rekananList as $rkRow) {
                $bnkKey = strtolower(trim((string)($rkRow['nama_penerima'] ?? '')));
                if ($bnkKey !== '') $bankNameCounts[$bnkKey] = ($bankNameCounts[$bnkKey] ?? 0) + 1;
            }
        ?>
        <datalist id="dlBankPenerimaList">
          <?php foreach ($rekananList as $rkRow):
              $bnNama = trim((string)($rkRow['nama_penerima'] ?? ''));
              $bnRek  = trim((string)($rkRow['no_rekening'] ?? ''));
              $bnBank = trim((string)($rkRow['nama_bank'] ?? ''));
              $bnJns  = trim((string)($rkRow['jenis_transfer'] ?? ''));
              $bnAtas = trim((string)($rkRow['atas_nama'] ?? ''));
              if ($bnNama === '') continue;
              $isDup = (($bankNameCounts[strtolower($bnNama)] ?? 0) > 1) && $bnRek !== '';
              $optVal = $isDup ? ($bnNama . ' [' . $bnRek . ']') : $bnNama;
              $optSub = trim($bnBank . ($bnJns ? ' · ' . $bnJns : '') . ($bnRek ? ' · ' . $bnRek : '') . ($bnAtas ? ' · a.n. ' . $bnAtas : ''));
          ?>
            <option value="<?= bosp_h($optVal); ?>" label="<?= bosp_h($optSub); ?>"><?= bosp_h($optSub); ?></option>
          <?php endforeach; ?>
        </datalist>

        <?php if ($uiMode === 'simple'): ?>
          <div style="background:rgba(14,165,233,.06);border:1px solid rgba(14,165,233,.22);border-radius:12px;padding:12px;margin-bottom:12px">
            <strong style="font-size:13px;display:block;margin-bottom:8px">1️⃣ Tanggal &amp; Sumber Dana</strong>
            <div class="bp-row3">
              <div class="bp-field"><label>Tanggal Surat</label><input class="bp-fc" type="date" name="tanggal_surat" value="<?= bosp_h($siState['tanggal_surat']); ?>" required></div>
              <div class="bp-field"><label>Sumber Dana</label><input class="bp-fc" id="inpSiSumberDana" list="dlSiSumberDana" name="sumber_dana" value="<?= bosp_h($siState['sumber_dana']); ?>"></div>
              <div class="bp-field"><label>Untuk Keperluan</label><input class="bp-fc" id="inpSiTujuan" list="dlSiTujuan" name="tujuan_penggunaan" value="<?= bosp_h($siState['tujuan_penggunaan']); ?>"></div>
            </div>
          </div>

          <div style="margin-bottom:10px">
            <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;justify-content:space-between;margin:6px 0 8px">
              <strong style="font-size:13px">2️⃣ Transfer ke Siapa? (Pilih Toko / Guru &amp; Nominal)</strong>
              <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
                <button type="button" class="bp-btn save sm" id="btnSiAddMultiBank">🏦 Pilih Toko / Guru (<?= count($rekananList); ?>)</button>
                <button type="button" class="bp-btn sm" id="btnSiAddFromRkas">📋 Ambil Uraian RAPBS<?= $rkasList ? ' (' . count($rkasList) . ')' : ''; ?></button>
                <button type="button" class="bp-btn muted sm" id="btnSiAddEmpty">+ Baris Manual</button>
              </div>
            </div>
            <div id="siRowsWrap" style="display:grid;gap:8px;margin-bottom:10px"></div>
            <div class="bp-summary-box">
              <div>Total Transfer SI Ini: <strong id="siTotalDisplay">Rp 0</strong></div>
              <div style="font-size:12px;margin-top:2px">Terbilang: <em id="siTerbilangDisplay">Nol Rupiah</em></div>
              <div id="siRkasLiveInfo" style="font-size:11.5px;margin-top:5px;padding-top:5px;border-top:1px dashed rgba(37,99,235,.25);display:none"></div>
            </div>
          </div>

          <details class="bp-adv-box">
            <summary>⚙️ Pengaturan Lanjutan Surat SI (Nomor Surat, Bank Tujuan, Perihal, Tarik Paket/SPJ, Catatan)</summary>
            <div class="bp-row2">
              <div class="bp-field"><label>Nomor Surat SI (otomatis jika kosong)</label><input class="bp-fc" name="nomor_surat" value="<?= bosp_h($siState['nomor_surat']); ?>"></div>
              <div class="bp-field"><label>Kepada Pimpinan Bank</label><input class="bp-fc" name="bank_tujuan" value="<?= bosp_h($siState['bank_tujuan']); ?>"></div>
            </div>
            <div class="bp-row2">
              <div class="bp-field"><label>Perihal</label><input class="bp-fc" name="perihal" value="<?= bosp_h($siState['perihal']); ?>"></div>
              <div class="bp-field"><label>Lampiran</label><input class="bp-fc" name="lampiran" value="<?= bosp_h($siState['lampiran']); ?>"></div>
            </div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
              <?php if ($rkasList): ?>
                <select class="bp-fc" id="selSiQuickPaket" style="width:220px;min-height:32px;padding:4px 8px;font-size:12px">
                  <option value="">📌 Paket Cepat RAPBS...</option>
                  <?= bosp_render_rkas_select_options($rkasStats, $rkasList, 'si_all', $bulan, $sumber); ?>
                </select>
              <?php endif; ?>
              <?php if ($rekananList): ?>
                <select class="bp-fc" id="selSiAddRekanan" style="width:205px;min-height:32px;padding:4px 8px;font-size:12px">
                  <option value="">+ Cepat 1 Akun Bank...</option>
                  <?php foreach ($rekananList as $rk):
                      $anTxt = !empty($rk['atas_nama']) ? (' · ' . $rk['atas_nama']) : '';
                      $rekTxt = !empty($rk['no_rekening']) ? $rk['no_rekening'] : 'Tanpa No.Rek';
                  ?>
                    <option value="<?= bosp_h(json_encode([
                        'nama' => $rk['nama_penerima'],
                        'bank' => $rk['nama_bank'] ?: $cfg['nama_bank'],
                        'rekening' => $rk['no_rekening'],
                        'jenis_transfer' => $rk['jenis_transfer'] ?? 'Rekening Bank',
                        'atas_nama' => $rk['atas_nama'] ?? '',
                    ], JSON_UNESCAPED_UNICODE)); ?>">
                      <?= bosp_h($rk['nama_penerima'] . ' (' . ($rk['jenis_transfer'] ?? 'Rek') . ': ' . $rekTxt . $anTxt . ')'); ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              <?php endif; ?>
              <?php if ($recentBelanja): ?>
                <select class="bp-fc" id="selSiAddTrx" style="width:195px;min-height:32px;padding:4px 8px;font-size:12px">
                  <option value="">+ Tarik dari SPJ BOSP...</option>
                  <?php foreach (array_slice($recentBelanja, 0, 30) as $tb):
                      $netB = max(0, (int)$tb['nominal_bruto'] - (int)$tb['ppn'] - (int)$tb['pph_nilai']);
                      $bkB = ''; $rkB = ''; $jnsB = ''; $anB = '';
                      $tidR = (int)($tb['id_rekanan'] ?? 0);
                      foreach ($rekananList as $rk2) {
                          if ($tidR > 0 && (int)$rk2['id_rekanan'] === $tidR) {
                              $bkB = (string)$rk2['nama_bank']; $rkB = (string)$rk2['no_rekening']; $jnsB = (string)($rk2['jenis_transfer'] ?? ''); $anB = (string)($rk2['atas_nama'] ?? ''); break;
                          }
                      }
                      if ($rkB === '') {
                          foreach ($rekananList as $rk2) {
                              if (strcasecmp((string)$rk2['nama_penerima'], (string)$tb['penerima_nama']) === 0) {
                                  $bkB = (string)$rk2['nama_bank']; $rkB = (string)$rk2['no_rekening']; $jnsB = (string)($rk2['jenis_transfer'] ?? ''); $anB = (string)($rk2['atas_nama'] ?? ''); break;
                              }
                          }
                      }
                  ?>
                    <option value="<?= bosp_h(json_encode(['nama' => $tb['penerima_nama'] ?: 'Penerima', 'bank' => $bkB ?: $cfg['nama_bank'], 'rekening' => $rkB, 'jenis_transfer' => $jnsB, 'atas_nama' => $anB, 'uraian' => $tb['uraian'] . ' (' . $tb['no_bukti'] . ')', 'nominal' => $netB], JSON_UNESCAPED_UNICODE)); ?>">
                      <?= bosp_h($tb['no_bukti'] . ' · ' . $tb['uraian'] . ' (' . bosp_rupiah($netB) . ')'); ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              <?php endif; ?>
              <button type="button" class="bp-btn muted sm" id="btnSiMergeSameRek">🔗 Gabung VA Sama</button>
              <a class="bp-btn muted sm" href="?tab=bank&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🏦 Kelola Bank</a>
              <a class="bp-btn muted sm" href="?tab=invoice&amp;ui=full&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📄 Upload Invoice</a>
            </div>
            <div class="bp-field" style="margin-bottom:0"><label>Catatan Tambahan Lampiran (Opsional)</label><input class="bp-fc" name="catatan" value="<?= bosp_h($siState['catatan']); ?>" placeholder="Mis: Lampiran lengkap nota & faktur SIPLah"></div>
          </details>

          <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <button type="submit" class="bp-btn print" id="btnSiSavePrint" style="font-weight:800">⚡ Simpan &amp; Langsung Jadi SI (Siap Cetak)</button>
            <button type="submit" class="bp-btn save" id="btnSiSaveDraft">💾 Simpan ke Arsip</button>
            <?php if ($siState['id_si'] > 0): ?>
              <a class="bp-btn muted" href="cetak.php?doc=si&amp;id=<?= (int)$siState['id_si']; ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🖨️ Cetak SI Tersimpan</a>
              <a class="bp-btn muted" href="?tab=si&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">➕ Buat SI Baru</a>
            <?php endif; ?>
          </div>
        <?php else: ?>
        <div class="bp-row2">
          <div class="bp-field"><label>Nomor Surat SI</label><input class="bp-fc" name="nomor_surat" value="<?= bosp_h($siState['nomor_surat']); ?>" required></div>
          <div class="bp-field"><label>Tanggal Surat</label><input class="bp-fc" type="date" name="tanggal_surat" value="<?= bosp_h($siState['tanggal_surat']); ?>" required></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Kepada Pimpinan Bank</label><input class="bp-fc" name="bank_tujuan" value="<?= bosp_h($siState['bank_tujuan']); ?>"></div>
          <div class="bp-field"><label>Sumber Dana</label><input class="bp-fc" id="inpSiSumberDana" list="dlSiSumberDana" name="sumber_dana" value="<?= bosp_h($siState['sumber_dana']); ?>"></div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Perihal</label><input class="bp-fc" name="perihal" value="<?= bosp_h($siState['perihal']); ?>"></div>
          <div class="bp-field"><label>Lampiran</label><input class="bp-fc" name="lampiran" value="<?= bosp_h($siState['lampiran']); ?>"></div>
        </div>
        <div class="bp-field"><label>Tujuan Penggunaan Dana</label><input class="bp-fc" id="inpSiTujuan" list="dlSiTujuan" name="tujuan_penggunaan" value="<?= bosp_h($siState['tujuan_penggunaan']); ?>"></div>

        <div style="display:flex;flex-wrap:wrap;gap:6px;align-items:center;justify-content:space-between;margin:12px 0 8px">
          <strong style="font-size:13px">📑 Daftar Rekening Penerima Transfer</strong>
          <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
            <button type="button" class="bp-btn save sm" id="btnSiAddMultiBank" title="Centang beberapa akun penerima sekaligus dari List Akun Bank atau tambah akun baru">🏦 Pilih / Tambah Akun Bank (<?= count($rekananList); ?>)</button>
            <button type="button" class="bp-btn sm" id="btnSiAddFromRkas" title="Centang beberapa uraian belanja dari RKAS sekaligus">📋 Pilih Beberapa Uraian RKAS<?= $rkasList ? ' (' . count($rkasList) . ')' : ' / PDF'; ?></button>
            <?php if ($rkasList): ?>
              <select class="bp-fc" id="selSiQuickPaket" style="width:230px;min-height:32px;padding:4px 8px;font-size:12px;border-color:rgba(37,99,235,.45)">
                <option value="">📌 Paket Cepat RAPBS...</option>
                <?= bosp_render_rkas_select_options($rkasStats, $rkasList, 'si_all', $bulan, $sumber); ?>
              </select>
            <?php endif; ?>
            <?php if ($rekananList): ?>
              <select class="bp-fc" id="selSiAddRekanan" style="width:205px;min-height:32px;padding:4px 8px;font-size:12px">
                <option value="">+ Cepat 1 Akun Bank...</option>
                <?php foreach ($rekananList as $rk):
                    $anTxt = !empty($rk['atas_nama']) ? (' · ' . $rk['atas_nama']) : '';
                    $rekTxt = !empty($rk['no_rekening']) ? $rk['no_rekening'] : 'Tanpa No.Rek';
                ?>
                  <option value="<?= bosp_h(json_encode([
                      'nama' => $rk['nama_penerima'],
                      'bank' => $rk['nama_bank'] ?: $cfg['nama_bank'],
                      'rekening' => $rk['no_rekening'],
                      'jenis_transfer' => $rk['jenis_transfer'] ?? 'Rekening Bank',
                      'atas_nama' => $rk['atas_nama'] ?? '',
                  ], JSON_UNESCAPED_UNICODE)); ?>">
                    <?= bosp_h($rk['nama_penerima'] . ' (' . ($rk['jenis_transfer'] ?? 'Rek') . ': ' . $rekTxt . $anTxt . ')'); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
            <?php if ($recentBelanja): ?>
              <select class="bp-fc" id="selSiAddTrx" style="width:195px;min-height:32px;padding:4px 8px;font-size:12px">
                <option value="">+ Tarik dari SPJ BOSP...</option>
                <?php foreach (array_slice($recentBelanja, 0, 30) as $tb):
                    $netB = max(0, (int)$tb['nominal_bruto'] - (int)$tb['ppn'] - (int)$tb['pph_nilai']);
                    $bkB = ''; $rkB = ''; $jnsB = ''; $anB = '';
                    $tidR = (int)($tb['id_rekanan'] ?? 0);
                    foreach ($rekananList as $rk2) {
                        if ($tidR > 0 && (int)$rk2['id_rekanan'] === $tidR) {
                            $bkB = (string)$rk2['nama_bank']; $rkB = (string)$rk2['no_rekening']; $jnsB = (string)($rk2['jenis_transfer'] ?? ''); $anB = (string)($rk2['atas_nama'] ?? ''); break;
                        }
                    }
                    if ($rkB === '') {
                        foreach ($rekananList as $rk2) {
                            if (strcasecmp((string)$rk2['nama_penerima'], (string)$tb['penerima_nama']) === 0) {
                                $bkB = (string)$rk2['nama_bank']; $rkB = (string)$rk2['no_rekening']; $jnsB = (string)($rk2['jenis_transfer'] ?? ''); $anB = (string)($rk2['atas_nama'] ?? ''); break;
                            }
                        }
                    }
                ?>
                  <option value="<?= bosp_h(json_encode(['nama' => $tb['penerima_nama'] ?: 'Penerima', 'bank' => $bkB ?: $cfg['nama_bank'], 'rekening' => $rkB, 'jenis_transfer' => $jnsB, 'atas_nama' => $anB, 'uraian' => $tb['uraian'] . ' (' . $tb['no_bukti'] . ')', 'nominal' => $netB], JSON_UNESCAPED_UNICODE)); ?>">
                    <?= bosp_h($tb['no_bukti'] . ' · ' . $tb['uraian'] . ' (' . bosp_rupiah($netB) . ')'); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            <?php endif; ?>
            <a class="bp-btn muted sm" href="?tab=bank&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🏦 Kelola Bank</a>
            <a class="bp-btn muted sm" href="?tab=invoice&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" title="Upload PDF Invoice SIPLah untuk isi VA & pecah SPJ otomatis">📄 Upload Invoice</a>
            <button type="button" class="bp-btn muted sm" id="btnSiMergeSameRek" title="Gabungkan baris transfer dengan No. Rekening / VA yang sama menjadi 1 baris">🔗 Gabung VA Sama</button>
            <button type="button" class="bp-btn muted sm" id="btnSiAddEmpty">+ Baris</button>
          </div>
        </div>

        <div id="siRowsWrap" style="display:grid;gap:8px;margin-bottom:10px"></div>

        <div class="bp-summary-box">
          <div>Total Transfer SI Ini: <strong id="siTotalDisplay">Rp 0</strong></div>
          <div style="font-size:12px;margin-top:2px">Terbilang: <em id="siTerbilangDisplay">Nol Rupiah</em></div>
          <div id="siRkasLiveInfo" style="font-size:11.5px;margin-top:5px;padding-top:5px;border-top:1px dashed rgba(37,99,235,.25);display:none"></div>
        </div>

        <div class="bp-field"><label>Catatan Tambahan Lampiran (Opsional)</label><input class="bp-fc" name="catatan" value="<?= bosp_h($siState['catatan']); ?>" placeholder="Mis: Lampiran lengkap nota & faktur SIPLah"></div>

        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button type="submit" class="bp-btn print" id="btnSiSavePrint" style="font-weight:800">⚡ Simpan &amp; Langsung Jadi SI (Siap Cetak)</button>
          <button type="submit" class="bp-btn save" id="btnSiSaveDraft">💾 Simpan ke Arsip</button>
          <?php if ($siState['id_si'] > 0): ?>
            <a class="bp-btn muted" href="cetak.php?doc=si&amp;id=<?= (int)$siState['id_si']; ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🖨️ Cetak SI Tersimpan</a>
            <a class="bp-btn muted" href="?tab=si&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">➕ Buat SI Baru</a>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </form>
    </section>

    <section class="bp-card">
      <h2>🗂️ Arsip Standing Instruction <?= $sumber !== 'Semua' ? ('(' . bosp_h(bosp_sumber_short_label($sumber)) . ') ') : ''; ?>(<?= count($siList); ?>)</h2>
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
                $siSrcNorm = bosp_normalize_sumber_dana((string)($sr['sumber_dana'] ?? 'BOSP Reguler'));
                $siSrcPill = $siSrcNorm === 'BOSP Kinerja' ? 'src-kin' : ($siSrcNorm === 'BOSP Reguler' ? 'src-reg' : 'src-oth');
            ?>
              <tr>
                <td>
                  <strong><?= bosp_h($sr['nomor_surat']); ?></strong>
                  <div style="margin-top:2px"><span class="bp-pill <?= $siSrcPill; ?>" style="font-size:10px"><?= bosp_h(bosp_sumber_short_label($siSrcNorm)); ?></span></div>
                  <div><small><?= bosp_h(bosp_tgl_indo($sr['tanggal_surat'])); ?> · <?= $cntRec; ?> penerima</small></div>
                </td>
                <td>
                  <div><?= bosp_h($sr['bank_tujuan']); ?></div>
                  <small><?= bosp_h($sr['tujuan_penggunaan']); ?></small>
                </td>
                <td class="bp-num"><strong><?= bosp_h(bosp_rupiah($sr['total_nominal'])); ?></strong></td>
                <td style="white-space:nowrap">
                  <div style="display:flex;gap:4px;flex-wrap:wrap">
                    <a class="bp-btn print sm" href="cetak.php?doc=si&amp;id=<?= (int)$sr['id_si']; ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🖨️ Cetak</a>
                    <a class="bp-btn muted sm" href="?tab=si&amp;edit_si=<?= (int)$sr['id_si']; ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">✏️ Edit</a>
                    <a class="bp-btn muted sm" href="?tab=si&amp;clone_si=<?= (int)$sr['id_si']; ?>&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" title="Duplikat daftar penerima ke SI baru">📋 Duplikat</a>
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
              <tr><td colspan="4" style="text-align:center;padding:24px;opacity:.85">
                Belum ada arsip Standing Instruction<?= $sumber !== 'Semua' ? (' pada filter <strong>' . bosp_h($sumber) . '</strong>') : ''; ?> TA <?= $tahun; ?>.
                <?php if (!empty($siTotalYearCount)): ?>
                  <div style="margin-top:8px;display:flex;gap:6px;justify-content:center;flex-wrap:wrap">
                    <a class="bp-btn muted sm" href="?tab=si&amp;tahun=<?= $tahun; ?>&amp;sumber=Semua&amp;si_all_yr=1">🌐 Tampilkan Semua Arsip SI (<?= (int)$siTotalYearCount; ?>)</a>
                  </div>
                <?php endif; ?>
              </td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <!-- ================= TAB BARU: LIST AKUN BANK (SIKASI HELPER) ================= -->
  <?php elseif ($tab === 'bank'):
      $cntVa = 0; $cntRek = 0;
      foreach ($rekananList as $rkCnt) {
          if (($rkCnt['jenis_transfer'] ?? '') === 'VA') $cntVa++;
          else $cntRek++;
      }
  ?>
  <section class="bp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
      <div>
        <h2 style="margin:0">🏦 List Akun Bank Penerima &amp; Penyedia SIPLah (<?= count($rekananList); ?> Entri)</h2>
        <small style="color:var(--play-muted,#475569)">
          Referensi nomor Rekening Bank &amp; Virtual Account (VA) untuk pengisian otomatis <strong>Standing Instruction (SI)</strong> &amp; <strong>Kwitansi A2 / SPJ / BAST</strong>
          — <strong><?= $cntRek; ?></strong> Rekening Bank · <strong><?= $cntVa; ?></strong> VA.
        </small>
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
        <button type="button" class="bp-btn" id="btnToggleBankForm"><?= $editBank ? '✏️ Sedang Edit Akun' : '+ Tambah Baru'; ?></button>
        <form method="post" style="display:inline">
          <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
          <input type="hidden" name="aksi" value="seed_sikasi">
          <button type="submit" class="bp-btn muted sm" title="Muat 42 data List Akun Bank SIKASI SDN Ciburayut 01 tanpa duplikat">📥 Muat Data SIKASI (42)</button>
        </form>
        <button type="button" class="bp-btn muted sm" id="btnExportBankXlsx">📊 Export Excel</button>
      </div>
    </div>

    <div id="bankFormWrap" style="display:<?= $editBank ? 'block' : 'none'; ?>;padding:14px 16px;border-radius:14px;border:1.5px solid rgba(37,99,235,.32);background:rgba(37,99,235,.04);margin-bottom:14px">
      <h3 style="margin:0 0 10px;font-size:15px"><?= $editBank ? ('✏️ Edit Akun Bank: ' . bosp_h($editBank['nama_penerima'])) : '➕ Tambah Akun Bank Baru'; ?></h3>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="simpan_rekanan">
        <input type="hidden" name="active_tab" value="bank">
        <input type="hidden" name="id_rekanan" value="<?= $editBank ? (int)$editBank['id_rekanan'] : 0; ?>">
        <div class="bp-row3">
          <div class="bp-field">
            <label>Kategori Penerima</label>
            <select class="bp-fc" name="kategori">
              <?php foreach (['toko' => 'Toko / Penyedia SIPLah', 'ptk' => 'Guru / PTK / Kepsek', 'jasa' => 'Narasumber / Jasa / Lain', 'lainnya' => 'Lainnya'] as $kv => $kl): ?>
                <option value="<?= $kv; ?>" <?= ($editBank['kategori'] ?? 'toko') === $kv ? 'selected' : ''; ?>><?= $kl; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="bp-field"><label>Nama Penyedia / Perorangan *</label><input class="bp-fc" name="nama_penerima" required value="<?= bosp_h($editBank['nama_penerima'] ?? ''); ?>" placeholder="Mis: TOKO KRESNA BHAKTI / Nama Guru"></div>
          <div class="bp-field">
            <label>Jenis Transfer</label>
            <select class="bp-fc" name="jenis_transfer">
              <option value="Rekening Bank" <?= ($editBank['jenis_transfer'] ?? 'Rekening Bank') === 'Rekening Bank' ? 'selected' : ''; ?>>Rekening Bank</option>
              <option value="VA" <?= ($editBank['jenis_transfer'] ?? '') === 'VA' ? 'selected' : ''; ?>>VA (Virtual Account SIPLah)</option>
            </select>
          </div>
        </div>
        <div class="bp-row3">
          <div class="bp-field"><label>No. Rekening / VA</label><input class="bp-fc" name="no_rekening" value="<?= bosp_h($editBank['no_rekening'] ?? ''); ?>" placeholder="Contoh: 1845000013650382"></div>
          <div class="bp-field">
            <label>Nama Bank</label>
            <input class="bp-fc" list="dlNamaBankList" name="nama_bank" value="<?= bosp_h($editBank['nama_bank'] ?? $cfg['nama_bank']); ?>" placeholder="Bank BJB / BRI">
            <datalist id="dlNamaBankList">
              <option value="Bank BJB"><option value="Bank BRI"><option value="Bank BNI"><option value="Bank Mandiri"><option value="Bank BSI">
            </datalist>
          </div>
          <div class="bp-field"><label>Atas Nama (di Rekening / Channel SIPLah)</label><input class="bp-fc" name="atas_nama" value="<?= bosp_h($editBank['atas_nama'] ?? ''); ?>" placeholder="Mis: SIPLah Toko Ladang / siplah telkom"></div>
        </div>
        <div class="bp-row3">
          <div class="bp-field"><label>Alamat</label><input class="bp-fc" name="alamat" value="<?= bosp_h($editBank['alamat'] ?? ''); ?>"></div>
          <div class="bp-field"><label>No. HP / Telp</label><input class="bp-fc" name="no_hp" value="<?= bosp_h($editBank['no_hp'] ?? ''); ?>"></div>
          <div class="bp-field"><label>NPWP (Opsional)</label><input class="bp-fc" name="npwp" value="<?= bosp_h($editBank['npwp'] ?? ''); ?>"></div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <button type="submit" class="bp-btn save">💾 Simpan Akun Bank</button>
          <?php if ($editBank): ?>
            <a class="bp-btn muted" href="?tab=bank&amp;tahun=<?= $tahun; ?>">Batal Edit</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;margin-bottom:12px">
      <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
        <select id="bankFiltJenis" class="bp-fc" style="width:155px;min-height:34px;font-size:12px">
          <option value="">Semua Jenis</option>
          <option value="Rekening Bank">Rekening Bank</option>
          <option value="VA">VA (Virtual Account)</option>
        </select>
        <select id="bankFiltKat" class="bp-fc" style="width:150px;min-height:34px;font-size:12px">
          <option value="">Semua Kategori</option>
          <option value="toko">Toko / SIPLah</option>
          <option value="ptk">Guru / PTK</option>
          <option value="jasa">Jasa / Lainnya</option>
        </select>
        <input type="search" id="bankSearch" class="bp-fc" style="width:240px;min-height:34px;font-size:12.5px" placeholder="🔍 Cari nama, alamat, no.rek, atas nama...">
      </div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
        <input type="file" id="bankImportXlsxFile" accept=".xlsx,.xls,.csv" style="max-width:205px;font-size:11.5px">
        <button type="button" class="bp-btn muted sm" id="btnPreviewBankXlsx">📤 Impor Excel SIKASI</button>
      </div>
    </div>

    <div id="bankImportPreviewBox" style="display:none;padding:10px 12px;border-radius:10px;background:rgba(16,185,129,.12);margin-bottom:12px;font-size:12.5px">
      <div id="bankImportMsg"></div>
      <form method="post" style="margin-top:8px">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="import_bank_xlsx">
        <input type="hidden" name="bank_rows_json" id="bankRowsJson" value="">
        <button type="submit" class="bp-btn save sm">✓ Konfirmasi Impor ke List Akun Bank</button>
      </form>
    </div>

    <div class="bp-tbl-wrap">
      <table class="bp-tbl" id="bankTable">
        <thead>
          <tr>
            <th style="width:28px"><input type="checkbox" id="chkBankAll" title="Pilih semua yang tampil"></th>
            <th>Nama Penyedia / Perorangan</th>
            <th>Alamat &amp; Kontak</th>
            <th>Jenis Transfer</th>
            <th>No. Rekening / VA</th>
            <th>Nama Bank</th>
            <th>Atas Nama</th>
            <th>Aksi &amp; Pakai Cepat</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rekananList as $rk):
              $isVa = ($rk['jenis_transfer'] ?? '') === 'VA';
              $hayB = strtolower($rk['nama_penerima'] . ' ' . $rk['alamat'] . ' ' . $rk['no_hp'] . ' ' . $rk['no_rekening'] . ' ' . $rk['nama_bank'] . ' ' . ($rk['atas_nama'] ?? '') . ' ' . ($rk['jenis_transfer'] ?? ''));
          ?>
            <tr data-jenis="<?= bosp_h($rk['jenis_transfer'] ?? 'Rekening Bank'); ?>"
                data-kat="<?= bosp_h($rk['kategori']); ?>"
                data-search="<?= bosp_h($hayB); ?>">
              <td><input type="checkbox" class="chk-bank-row" value="<?= (int)$rk['id_rekanan']; ?>"></td>
              <td>
                <strong><?= bosp_h($rk['nama_penerima']); ?></strong>
                <div><span class="bp-pill info" style="font-size:10px"><?= strtoupper($rk['kategori']); ?></span></div>
              </td>
              <td>
                <div style="font-size:12px"><?= $rk['alamat'] ? ('📍 ' . bosp_h($rk['alamat'])) : '-'; ?></div>
                <?php if (!empty($rk['no_hp'])): ?>
                  <small style="color:#059669">📞 <?= bosp_h($rk['no_hp']); ?></small>
                <?php endif; ?>
              </td>
              <td>
                <span class="bp-pill <?= $isVa ? 'va' : 'rek'; ?>"><?= $isVa ? 'VA' : 'Rekening Bank'; ?></span>
              </td>
              <td>
                <?php if (!empty($rk['no_rekening'])): ?>
                  <span class="bp-rek-chip"><?= bosp_h($rk['no_rekening']); ?></span>
                <?php else: ?>
                  <small style="opacity:.6">Belum diisi</small>
                <?php endif; ?>
              </td>
              <td><?= bosp_h($rk['nama_bank'] ?: '-'); ?></td>
              <td><?= bosp_h(($rk['atas_nama'] ?? '') ?: '-'); ?></td>
              <td style="white-space:nowrap">
                <div style="display:flex;gap:4px;flex-wrap:wrap">
                  <a class="bp-btn sm" href="?tab=si&amp;tahun=<?= $tahun; ?>&amp;from_bank=<?= (int)$rk['id_rekanan']; ?>" title="Buat Standing Instruction untuk akun ini">💸 SI</a>
                  <a class="bp-btn save sm" href="?tab=spj&amp;tahun=<?= $tahun; ?>&amp;from_bank=<?= (int)$rk['id_rekanan']; ?>" title="Buat SPJ / Kwitansi A2 untuk akun ini">🧾 SPJ</a>
                  <a class="bp-btn muted sm" href="?tab=bank&amp;edit_bank=<?= (int)$rk['id_rekanan']; ?>&amp;tahun=<?= $tahun; ?>">✏️</a>
                  <form method="post" style="display:inline" onsubmit="return confirm('Hapus akun bank ini?')">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="hapus_rekanan">
                    <input type="hidden" name="active_tab" value="bank">
                    <input type="hidden" name="del_id_rekanan" value="<?= (int)$rk['id_rekanan']; ?>">
                    <button type="submit" class="bp-btn danger">🗑️</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rekananList): ?>
            <tr><td colspan="8" style="text-align:center;padding:24px;opacity:.75">Belum ada akun bank. Klik "+ Tambah Baru" atau "📥 Muat Data SIKASI (42)".</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="bp-rkas-bar" id="bankBulkBar">
      <div style="font-size:13px;font-weight:700"><span id="bankSelCount">0</span> akun bank dipilih</div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="bp-btn print" id="btnBankToSi" href="?tab=si&amp;tahun=<?= $tahun; ?>">💸 Buat Standing Instruction untuk Akun Terpilih</a>
        <button type="button" class="bp-btn muted sm" id="btnBankClearSel" style="color:#f8fafc;border-color:rgba(248,250,252,.35)">Batal Pilih</button>
      </div>
    </div>
  </section>

  <!-- ================= TAB 2: SPJ, KWITANSI A2, BAST & KALKULATOR PAJAK ================= -->
  <?php elseif ($tab === 'spj'):
      $spjDef = $editTrx ?: ($prefillSpjFromRkas ?: []);
      if (!$editTrx && $prefillBankRow) {
          $spjDef['id_rekanan']      = (int)$prefillBankRow['id_rekanan'];
          $spjDef['penerima_nama']   = (string)$prefillBankRow['nama_penerima'];
          $spjDef['penerima_alamat'] = (string)$prefillBankRow['alamat'];
          $spjDef['penerima_npwp']   = (string)$prefillBankRow['npwp'];
      }
      $rkasSourcesOrdered = array_keys($rkasStats['sources'] ?? []);
      $spjTahapVal = (string)($spjDef['tahap'] ?? '');
      if (!$editTrx && !$prefillSpjFromRkas) {
          if ($sumber !== 'Semua') {
              $spjTahapVal = $sumber;
          } elseif ($rkasSourcesOrdered && ($spjTahapVal === '' || !isset($rkasStats['sources'][$spjTahapVal]))) {
              $spjTahapVal = $rkasSourcesOrdered[0];
          }
      }
      if ($spjTahapVal === '') $spjTahapVal = 'BOSP Reguler';
      $spjTahapOpts = bosp_ordered_sumber_dana($rkasStats, ['BOSP Reguler', 'Tahap 1', 'Tahap 2', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA']);
      if ($spjTahapVal !== '' && !in_array($spjTahapVal, $spjTahapOpts, true)) {
          array_unshift($spjTahapOpts, $spjTahapVal);
      }
  ?>
  <section class="bp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px">
      <h2 style="margin:0">🧾 <?= $editTrx ? ('Edit Transaksi SPJ: ' . bosp_h($editTrx['no_bukti'])) : ($prefillSpjFromRkas ? 'Buat SPJ, Kwitansi A2 & BAST dari Item RKAS Terpilih' : 'Input Belanja / Pembuat Kwitansi A2, BAST & Hitung Pajak BOSP'); ?></h2>
      <a class="bp-btn muted sm" href="?tab=bku&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" title="Upload PDF / Excel BKU ARKAS agar transaksi otomatis masuk">📥 Import dari PDF BKU ARKAS</a>
    </div>
    <?php if ($editTrx && (trim((string)($editTrx['penerima_nama'] ?? '')) === '' || empty($editTrx['items_json']))): ?>
      <div class="bp-summary-box" style="margin-top:0;margin-bottom:12px;border-color:rgba(37,99,235,.4);background:rgba(37,99,235,.07)">
        📋 <strong>Melengkapi Data SPJ (<?= bosp_h($editTrx['no_bukti']); ?> · <?= bosp_h(bosp_rupiah($editTrx['nominal_bruto'])); ?>):</strong>
        Tinggal pilih <strong>Toko / Penyedia / PTK</strong> dari List Akun Bank di bawah (dan klik item RAPBS di atas bila ingin menarik rincian volume/barang), lalu klik <strong>Simpan</strong> untuk mencetak SP, BAST &amp; A2.
      </div>
    <?php endif; ?>
    <?php if ($spjTaxRecommendMsg !== ''): ?>
      <div class="bp-summary-box" style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-top:0">
        <div>💡 <strong>Asisten Pajak RKAS:</strong> <?= bosp_h($spjTaxRecommendMsg); ?></div>
        <?php if ($spjTaxRecommendKey !== ''): ?>
          <button type="button" class="bp-btn sm" id="btnApplyTaxRec" data-preset="<?= bosp_h($spjTaxRecommendKey); ?>">✨ Terapkan Preset Pajak Disarankan</button>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <form method="post" id="formSpj">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="simpan_transaksi">
      <input type="hidden" name="jenis" value="belanja">
      <input type="hidden" name="jenis_belanja" value="<?= bosp_h($spjDef['jenis_belanja'] ?? 'Barang & Jasa'); ?>">
      <input type="hidden" name="active_tab" value="spj">
      <input type="hidden" name="ui_mode" value="<?= bosp_h($uiMode); ?>">
      <input type="hidden" name="id_trx" value="<?= $editTrx ? (int)$editTrx['id_trx'] : 0; ?>">
      <input type="hidden" name="trx_items_json" id="trxItemsJson" value="">
      <input type="hidden" name="rkas_links_json" id="spjRkasLinksJson" value="<?= bosp_h($spjRkasLinksInit ? json_encode($spjRkasLinksInit, JSON_UNESCAPED_UNICODE) : ''); ?>">
      <input type="hidden" name="save_and_print_spj" id="inpSaveAndPrintSpj" value="0">

      <datalist id="dlKodeKegiatan">
        <?php foreach ($kegPresets as $kp): ?><option value="<?= bosp_h($kp); ?>"><?php endforeach; ?>
      </datalist>
      <datalist id="dlKodeRekening">
        <?php foreach ($rekPresets as $rp): ?><option value="<?= bosp_h($rp); ?>"><?php endforeach; ?>
      </datalist>

      <?php if ($uiMode === 'simple'): ?>
        <div style="background:rgba(37,99,235,.06);border:1.5px solid rgba(37,99,235,.22);border-radius:12px;padding:12px;margin-bottom:12px">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px">
            <strong style="font-size:13px">1️⃣ Belanja Apa? (Pilih dari RAPBS atau Ketik Sendiri)</strong>
            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
              <button type="button" class="bp-btn sm" id="btnSpjOpenRkasModal">📋 Pilih Banyak Item RKAS</button>
              <?php if (!$rkasList): ?>
                <a class="bp-btn muted sm" href="?tab=ops&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">⬆️ Upload PDF RAPBS / BKU</a>
              <?php endif; ?>
            </div>
          </div>
          <?php if ($rkasList): ?>
            <div class="bp-field">
              <label for="selSpjQuickItem">Pilih 1 Item Belanja dari RAPBS <?= $tahun; ?> (<?= count($rkasList); ?> item)</label>
              <select class="bp-fc" id="selSpjQuickItem">
                <option value="">-- Pilih Item Belanja dari RAPBS... --</option>
                <?= bosp_render_rkas_select_options($rkasStats, $rkasList, 'items', $bulan, $sumber); ?>
              </select>
            </div>
            <div id="spjQuickPickNote" style="font-size:11.5px;color:var(--play-muted,#475569);margin:-4px 0 10px">
              Tinggal pilih item di atas → uraian, kode rekening, nominal &amp; pajak otomatis terisi.
            </div>
          <?php endif; ?>
          <div class="bp-row2">
            <div class="bp-field"><label>Uraian Belanja (Untuk BKU &amp; Kwitansi) *</label><input class="bp-fc" name="uraian" id="inpSpjUraian" required value="<?= bosp_h($spjDef['uraian'] ?? ''); ?>" placeholder="Mis: Belanja ATK & Kertas HVS"></div>
            <div class="bp-field"><label>Total Harga Bruto (Rp) *</label><input class="bp-fc" id="inpSpjBruto" name="nominal_bruto" type="number" min="1" required value="<?= !empty($spjDef['nominal_bruto']) ? (int)$spjDef['nominal_bruto'] : ''; ?>" placeholder="Otomatis dari rincian atau ketik nominal..."></div>
          </div>
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin:4px 0 6px;flex-wrap:wrap">
            <strong style="font-size:12.5px">📦 Rincian Barang / Jasa (Opsional, untuk Nota &amp; BAST)</strong>
            <button type="button" class="bp-btn muted sm" id="btnSpjAddItem">+ Tambah Barang/Jasa</button>
          </div>
          <div id="spjItemsWrap" style="display:grid;gap:7px"></div>
        </div>

        <div style="background:rgba(16,185,129,.05);border:1px solid rgba(16,185,129,.22);border-radius:12px;padding:12px;margin-bottom:12px">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px">
            <strong style="font-size:13px">2️⃣ Beli di Toko Mana &amp; Kapan?</strong>
            <button type="button" class="bp-btn muted sm" id="btnSpjOpenBankModal">🔍 Cari Toko / PTK</button>
          </div>
          <div class="bp-row2">
            <div class="bp-field">
              <label>Pilih Toko / Penerima dari Daftar Bank</label>
              <select class="bp-fc" id="selSpjRekanan" name="id_rekanan">
                <option value="0">-- Ketik Manual atau Pilih Toko / PTK --</option>
                <?php foreach ($rekananList as $rk):
                    $rkDetail = ($rk['jenis_transfer'] ?? 'Rek') . ($rk['no_rekening'] ? ' ' . $rk['no_rekening'] : '') . (!empty($rk['atas_nama']) ? ' · ' . $rk['atas_nama'] : '');
                ?>
                  <option value="<?= (int)$rk['id_rekanan']; ?>"
                          data-nama="<?= bosp_h($rk['nama_penerima']); ?>"
                          data-alamat="<?= bosp_h($rk['alamat']); ?>"
                          data-npwp="<?= bosp_h($rk['npwp']); ?>"
                          data-bank="<?= bosp_h($rk['nama_bank']); ?>"
                          data-rekening="<?= bosp_h($rk['no_rekening']); ?>"
                          data-jenis="<?= bosp_h($rk['jenis_transfer'] ?? 'Rekening Bank'); ?>"
                          data-atas="<?= bosp_h($rk['atas_nama'] ?? ''); ?>"
                          <?= (int)($spjDef['id_rekanan'] ?? 0) === (int)$rk['id_rekanan'] ? 'selected' : ''; ?>>
                    <?= bosp_h($rk['nama_penerima']); ?> (<?= bosp_h($rkDetail); ?>)
                  </option>
                <?php endforeach; ?>
              </select>
              <div id="spjBankHint" style="font-size:11px;color:var(--play-accent,#2563eb);margin-top:3px"></div>
            </div>
            <div class="bp-field"><label>Nama Toko / Penerima pada SPJ</label><input class="bp-fc" id="inpSpjPenerima" name="penerima_nama" value="<?= bosp_h($spjDef['penerima_nama'] ?? ''); ?>" placeholder="Mis: SIPLah / Toko Buku / Nama Guru"></div>
          </div>
          <div class="bp-row2">
            <div class="bp-field" style="margin-bottom:0"><label>Tanggal Belanja *</label><input class="bp-fc" type="date" name="tanggal" value="<?= bosp_h($editTrx ? $editTrx['tanggal'] : date('Y-m-d')); ?>" required></div>
            <div class="bp-field" style="margin-bottom:0">
              <label>Cara Bayar</label>
              <select class="bp-fc" name="cara_bayar" id="selSpjCaraBayar">
                <?php foreach (['Non-Tunai / Bank', 'Tunai', 'SIPLah Transfer'] as $cb): ?>
                  <option value="<?= $cb; ?>" <?= ($editTrx['cara_bayar'] ?? 'Non-Tunai / Bank') === $cb ? 'selected' : ''; ?>><?= $cb; ?></option>
                <?php endforeach; ?>
              </select>
              <small id="spjCaraNote" style="display:<?= ($editTrx && bosp_is_siplah_trx($editTrx)) ? 'block' : 'none'; ?>;font-size:11px;color:#0284c7;margin-top:3px">ℹ️ SIPLah tidak memakai Kwitansi A2 (cetak otomatis hanya Surat Pesanan + BAST).</small>
            </div>
          </div>
        </div>

        <details class="bp-adv-box">
          <summary>⚙️ Detail Lanjutan SPJ (Paket RAPBS, No. Bukti, Sumber Dana, Kode ARKAS, NPWP/Alamat, Pajak Manual &amp; NTPN)</summary>
          <?php if ($rkasList): ?>
            <div class="bp-field">
              <label for="selSpjQuickPaket">Pilih Paket per Kode Rekening (<?= count($rkasStats['paket_groups']); ?> paket belum SPJ)</label>
              <select class="bp-fc" id="selSpjQuickPaket">
                <option value="">-- Pilih Paket Kegiatan &amp; Kode Rekening... --</option>
                <?= bosp_render_rkas_select_options($rkasStats, $rkasList, 'paket', $bulan, $sumber); ?>
              </select>
            </div>
          <?php endif; ?>
          <div class="bp-row2">
            <div class="bp-field"><label>Nomor Bukti BKU / SPJ (otomatis jika kosong)</label><input class="bp-fc" name="no_bukti" value="<?= bosp_h($editTrx ? $editTrx['no_bukti'] : $nextBuktiBelanja); ?>"></div>
            <div class="bp-field">
              <label>Sumber Dana / Tahap</label>
              <select class="bp-fc" name="tahap" id="selSpjTahap">
                <?php foreach ($spjTahapOpts as $tp): ?>
                  <option value="<?= bosp_h($tp); ?>" <?= $spjTahapVal === $tp ? 'selected' : ''; ?>><?= bosp_h($tp); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="bp-row2">
            <div class="bp-field"><label>Kode Kegiatan / Program SNP (ARKAS)</label><input class="bp-fc" id="inpSpjKeg" list="dlKodeKegiatan" name="kode_kegiatan" value="<?= bosp_h($spjDef['kode_kegiatan'] ?? ''); ?>" placeholder="Otomatis dari RAPBS atau ketik..."></div>
            <div class="bp-field"><label>Kode Rekening Belanja (ARKAS)</label><input class="bp-fc" id="inpSpjRek" list="dlKodeRekening" name="kode_rekening" value="<?= bosp_h($spjDef['kode_rekening'] ?? ''); ?>" placeholder="Otomatis dari RAPBS atau ketik..."></div>
          </div>
          <div class="bp-row2">
            <div class="bp-field"><label>NPWP Penyedia (Opsional)</label><input class="bp-fc" id="inpSpjNpwp" name="penerima_npwp" value="<?= bosp_h($spjDef['penerima_npwp'] ?? ''); ?>"></div>
            <div class="bp-field"><label>Alamat Penyedia (untuk BAST / Pesanan)</label><input class="bp-fc" id="inpSpjAlamat" name="penerima_alamat" value="<?= bosp_h($spjDef['penerima_alamat'] ?? ''); ?>"></div>
          </div>
          <div class="bp-row2">
            <div class="bp-field">
              <label>Status Pajak</label>
              <select class="bp-fc" name="status_pajak" id="selStatusPajak">
                <option value="none" <?= ($editTrx['status_pajak'] ?? '') === 'none' ? 'selected' : ''; ?>>Tidak Ada</option>
                <option value="belum_setor" <?= ($editTrx['status_pajak'] ?? '') === 'belum_setor' ? 'selected' : ''; ?>>Belum Disetor</option>
                <option value="sudah_setor" <?= ($editTrx['status_pajak'] ?? '') === 'sudah_setor' ? 'selected' : ''; ?>>Sudah Disetor</option>
              </select>
            </div>
            <div class="bp-field"><label>NTPN (jika sudah setor)</label><input class="bp-fc" name="ntpn" value="<?= bosp_h($editTrx['ntpn'] ?? ''); ?>"></div>
          </div>
          <div class="bp-row3">
            <div class="bp-field" style="margin-bottom:0"><label>Nilai PPN (Rp)</label><input class="bp-fc" id="inpSpjPpn" name="ppn" type="number" min="0" value="<?= (int)($editTrx['ppn'] ?? 0); ?>"></div>
            <div class="bp-field" style="margin-bottom:0"><label>Jenis PPh (21 / 22 / 23)</label><input class="bp-fc" id="inpSpjPphJenis" name="pph_jenis" value="<?= bosp_h($editTrx['pph_jenis'] ?? ''); ?>"></div>
            <div class="bp-field" style="margin-bottom:0"><label>Nilai PPh (Rp)</label><input class="bp-fc" id="inpSpjPphNilai" name="pph_nilai" type="number" min="0" value="<?= (int)($editTrx['pph_nilai'] ?? 0); ?>"></div>
          </div>
        </details>

        <div style="margin-bottom:10px">
          <strong style="font-size:13px;display:block;margin-bottom:8px">3️⃣ Cek Pajak &amp; Simpan</strong>
          <div class="bp-field">
            <label>Hitung Pajak Otomatis (Sesuai Aturan BOSP)</label>
            <select class="bp-fc" id="selTaxPreset">
              <?php foreach ($taxPresets as $tk => $tv): ?>
                <option value="<?= bosp_h($tk); ?>" data-ppn="<?= $tv['ppn_rate']; ?>" data-pphj="<?= bosp_h($tv['pph_jenis']); ?>" data-pphr="<?= $tv['pph_rate']; ?>">
                  <?= bosp_h($tv['label']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="bp-summary-box" style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-top:6px">
            <div>Bruto: <strong id="lblSpjBruto">Rp 0</strong> · Pajak: <strong id="lblSpjPajak">Rp 0</strong> · <strong>Netto Dibayar: <span id="lblSpjNetto">Rp 0</span></strong></div>
            <div>Terbilang: <em id="lblSpjTerbilang">Nol Rupiah</em></div>
          </div>
        </div>

        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          <button type="submit" class="bp-btn print" id="btnSpjSavePrint" style="font-weight:800">⚡ Simpan &amp; Langsung Cetak Paket SPJ</button>
          <button type="submit" class="bp-btn save" id="btnSpjSaveDraft">💾 Simpan Saja</button>
          <?php if ($editTrx): ?>
            <a class="bp-btn muted" href="?tab=spj&amp;tahun=<?= $tahun; ?>">Batal Edit</a>
          <?php endif; ?>
        </div>
      <?php else: ?>
      <?php if ($rkasList): ?>
        <div style="background:rgba(37,99,235,.06);border:1.5px solid rgba(37,99,235,.28);border-radius:12px;padding:12px;margin-bottom:14px">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:8px">
            <strong style="font-size:13px">📌 Ambil Cepat dari Data Inti RAPBS <?= $tahun; ?> (<?= count($rkasList); ?> Item Tersimpan)</strong>
            <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
              <span class="bp-pill info"><?= bosp_h(implode(', ', $rkasSourcesOrdered) ?: 'RKAS'); ?></span>
              <a class="bp-btn muted sm" href="?tab=rkas&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" style="height:24px;font-size:11px">Lihat Semua RKAS →</a>
            </div>
          </div>
          <div class="bp-row2">
            <div class="bp-field" style="margin-bottom:0">
              <label for="selSpjQuickPaket">Pilih Paket per Kode Rekening (<?= count($rkasStats['paket_groups']); ?> paket belum SPJ)</label>
              <select class="bp-fc" id="selSpjQuickPaket">
                <option value="">-- Pilih Paket Kegiatan &amp; Kode Rekening... --</option>
                <?= bosp_render_rkas_select_options($rkasStats, $rkasList, 'paket', $bulan, $sumber); ?>
              </select>
            </div>
            <div class="bp-field" style="margin-bottom:0">
              <label for="selSpjQuickItem">Atau Pilih 1 Item Belanja Spesifik (<?= count($rkasList); ?> item)</label>
              <select class="bp-fc" id="selSpjQuickItem">
                <option value="">-- Pilih Item Belanja dari RAPBS... --</option>
                <?= bosp_render_rkas_select_options($rkasStats, $rkasList, 'items', $bulan, $sumber); ?>
              </select>
            </div>
          </div>
          <div id="spjQuickPickNote" style="font-size:11.5px;color:var(--play-muted,#475569);margin-top:6px">
            Tinggal pilih Paket atau Item di atas → Sumber Dana, Kode Kegiatan, Kode Rekening, Uraian Pembayaran, Rincian Barang, Nominal Bruto &amp; saran pajak terisi otomatis.
          </div>
        </div>
      <?php else: ?>
        <div class="bp-summary-box" style="margin-top:0;margin-bottom:12px">
          💡 Belum ada <strong>Data Inti RAPBS <?= $tahun; ?></strong> tersimpan. <a href="?tab=rkas&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>" style="font-weight:800;text-decoration:underline">Upload PDF RKAS 1x saja di Tab Data Inti RAPBS →</a> supaya semua kolom belanja tinggal pilih!
        </div>
      <?php endif; ?>

      <div class="bp-row3">
        <div class="bp-field"><label>Nomor Bukti BKU / SPJ</label><input class="bp-fc" name="no_bukti" value="<?= bosp_h($editTrx ? $editTrx['no_bukti'] : $nextBuktiBelanja); ?>" required></div>
        <div class="bp-field"><label>Tanggal Transaksi</label><input class="bp-fc" type="date" name="tanggal" value="<?= bosp_h($editTrx ? $editTrx['tanggal'] : date('Y-m-d')); ?>" required></div>
        <div class="bp-field">
          <label>Sumber Dana / Tahap &amp; Cara Bayar</label>
          <div style="display:flex;gap:6px">
            <select class="bp-fc" name="tahap" id="selSpjTahap">
              <?php foreach ($spjTahapOpts as $tp): ?>
                <option value="<?= bosp_h($tp); ?>" <?= $spjTahapVal === $tp ? 'selected' : ''; ?>><?= bosp_h($tp); ?></option>
              <?php endforeach; ?>
            </select>
            <select class="bp-fc" name="cara_bayar" id="selSpjCaraBayar">
              <?php foreach (['Non-Tunai / Bank', 'Tunai', 'SIPLah Transfer'] as $cb): ?>
                <option value="<?= $cb; ?>" <?= ($editTrx['cara_bayar'] ?? 'Non-Tunai / Bank') === $cb ? 'selected' : ''; ?>><?= $cb; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <small id="spjCaraNote" style="display:<?= ($editTrx && bosp_is_siplah_trx($editTrx)) ? 'block' : 'none'; ?>;font-size:11px;color:#0284c7;margin-top:3px">ℹ️ Pembelian SIPLah tidak memakai Kwitansi A2 (paket cetak hanya Surat Pesanan + BAST).</small>
        </div>
      </div>

      <div class="bp-row2">
        <div class="bp-field">
          <label>Kode Kegiatan / Program SNP (ARKAS)</label>
          <input class="bp-fc" id="inpSpjKeg" list="dlKodeKegiatan" name="kode_kegiatan" value="<?= bosp_h($spjDef['kode_kegiatan'] ?? ''); ?>" placeholder="Pilih atau ketik kode kegiatan...">
        </div>
        <div class="bp-field">
          <label>Kode Rekening Belanja (ARKAS)</label>
          <input class="bp-fc" id="inpSpjRek" list="dlKodeRekening" name="kode_rekening" value="<?= bosp_h($spjDef['kode_rekening'] ?? ''); ?>" placeholder="Pilih atau ketik kode rekening...">
        </div>
      </div>

      <div class="bp-row3">
        <div class="bp-field">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:6px">
            <label style="margin:0">Ambil dari List Akun Bank</label>
            <button type="button" class="bp-btn muted sm" id="btnSpjOpenBankModal" style="height:22px;padding:0 8px;font-size:10.5px">🔍 Cari Akun</button>
          </div>
          <select class="bp-fc" id="selSpjRekanan" name="id_rekanan" style="margin-top:4px">
            <option value="0">-- Ketik Manual atau Pilih List Akun Bank --</option>
            <?php foreach ($rekananList as $rk):
                $rkDetail = ($rk['jenis_transfer'] ?? 'Rek') . ($rk['no_rekening'] ? ' ' . $rk['no_rekening'] : '') . (!empty($rk['atas_nama']) ? ' · ' . $rk['atas_nama'] : '');
            ?>
              <option value="<?= (int)$rk['id_rekanan']; ?>"
                      data-nama="<?= bosp_h($rk['nama_penerima']); ?>"
                      data-alamat="<?= bosp_h($rk['alamat']); ?>"
                      data-npwp="<?= bosp_h($rk['npwp']); ?>"
                      data-bank="<?= bosp_h($rk['nama_bank']); ?>"
                      data-rekening="<?= bosp_h($rk['no_rekening']); ?>"
                      data-jenis="<?= bosp_h($rk['jenis_transfer'] ?? 'Rekening Bank'); ?>"
                      data-atas="<?= bosp_h($rk['atas_nama'] ?? ''); ?>"
                      <?= (int)($spjDef['id_rekanan'] ?? 0) === (int)$rk['id_rekanan'] ? 'selected' : ''; ?>>
                <?= bosp_h($rk['nama_penerima']); ?> (<?= bosp_h($rkDetail); ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <div id="spjBankHint" style="font-size:11px;color:var(--play-accent,#2563eb);margin-top:3px"></div>
        </div>
        <div class="bp-field"><label>Nama Toko / Penerima pada Kwitansi</label><input class="bp-fc" id="inpSpjPenerima" name="penerima_nama" value="<?= bosp_h($spjDef['penerima_nama'] ?? ''); ?>" placeholder="Mis: Toko Buku Mandiri / Nama Guru"></div>
        <div class="bp-field"><label>NPWP Penyedia</label><input class="bp-fc" id="inpSpjNpwp" name="penerima_npwp" value="<?= bosp_h($spjDef['penerima_npwp'] ?? ''); ?>" placeholder="NPWP (opsional)"></div>
      </div>
      <div class="bp-row2">
        <div class="bp-field">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:6px">
            <label style="margin:0">Uraian Transaksi (Untuk BKU &amp; Kwitansi) *</label>
            <button type="button" class="bp-btn muted sm" id="btnSpjOpenRkasModal" style="height:22px;padding:0 8px;font-size:10.5px">📋 Isi dari RKAS</button>
          </div>
          <input class="bp-fc" name="uraian" id="inpSpjUraian" required value="<?= bosp_h($spjDef['uraian'] ?? ''); ?>" placeholder="Mis: Belanja ATK & Kertas HVS Kegiatan Sekolah" style="margin-top:4px">
        </div>
        <div class="bp-field"><label>Alamat Penerima (untuk BAST / Pesanan)</label><input class="bp-fc" id="inpSpjAlamat" name="penerima_alamat" value="<?= bosp_h($spjDef['penerima_alamat'] ?? ''); ?>"></div>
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
          <input class="bp-fc" id="inpSpjBruto" name="nominal_bruto" type="number" min="1" required value="<?= !empty($spjDef['nominal_bruto']) ? (int)$spjDef['nominal_bruto'] : ''; ?>" placeholder="Otomatis dari rincian atau isi angka...">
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
        <button type="submit" class="bp-btn print" id="btnSpjSavePrint" style="font-weight:800">⚡ Simpan &amp; Langsung Cetak Paket SPJ</button>
        <button type="submit" class="bp-btn save" id="btnSpjSaveDraft">💾 Simpan Transaksi SPJ</button>
        <?php if ($editTrx): ?>
          <a class="bp-btn muted" href="?tab=spj&amp;tahun=<?= $tahun; ?>">Batal Edit</a>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </form>
  </section>

  <section class="bp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
      <h2 style="margin:0">📚 Daftar Transaksi SPJ &amp; Cetak Dokumen (<?= count($recentBelanja); ?>)</h2>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <select id="spjFiltPajak" class="bp-fc" style="width:185px;min-height:34px;font-size:12px">
          <option value="">Semua Status Pajak</option>
          <option value="belum_setor">⚠️ Pajak Belum Setor</option>
          <option value="sudah_setor">✓ Sudah Setor NTPN</option>
          <option value="none">Tanpa Pungutan Pajak</option>
        </select>
        <input type="search" id="spjSearch" class="bp-fc" style="width:240px;min-height:34px;font-size:12.5px" placeholder="🔍 Cari uraian, toko, atau no bukti...">
      </div>
    </div>
    <div class="bp-tbl-wrap">
      <table class="bp-tbl" id="spjTable">
        <thead>
          <tr>
            <th style="width:28px"><input type="checkbox" id="chkSpjAll" title="Pilih semua SPJ yang tampil"></th>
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
              $stPjkRow = $pjk > 0 ? (string)($bt['status_pajak'] ?? 'belum_setor') : 'none';
              $isSiplahTrx = bosp_is_siplah_trx($bt);
              $hay = strtolower($bt['no_bukti'] . ' ' . $bt['uraian'] . ' ' . $bt['penerima_nama'] . ' ' . $bt['kode_rekening'] . ($isSiplahTrx ? ' siplah' : ''));
          ?>
            <tr data-search="<?= bosp_h($hay); ?>" data-pajak="<?= bosp_h($stPjkRow); ?>">
              <td><input type="checkbox" class="chk-spj-row" value="<?= (int)$bt['id_trx']; ?>" data-nom="<?= (int)$bt['nominal_bruto']; ?>"></td>
              <td style="white-space:nowrap">
                <strong><?= bosp_h($bt['no_bukti']); ?></strong>
                <div><small><?= bosp_h(bosp_tgl_indo($bt['tanggal'])); ?> · <?= bosp_h($bt['tahap']); ?></small></div>
              </td>
              <td>
                <strong><?= bosp_h($bt['uraian']); ?></strong>
                <?php if ($isSiplahTrx): ?>
                  <span class="bp-pill info" style="font-size:10px;margin-left:4px">🛒 SIPLah · Tanpa A2</span>
                <?php endif; ?>
                <div><small><?= bosp_h($bt['penerima_nama'] ?: '-'); ?><?= $bt['kode_rekening'] ? ' · ' . bosp_h($bt['kode_rekening']) : ''; ?></small></div>
              </td>
              <td class="bp-num"><strong><?= bosp_h(bosp_rupiah($bt['nominal_bruto'])); ?></strong></td>
              <td class="bp-num">
                <?php if ($pjk > 0): ?>
                  <div><?= bosp_h(bosp_rupiah($pjk)); ?></div>
                  <span class="bp-pill <?= $stPjkRow === 'sudah_setor' ? 'ok' : 'warn'; ?>">
                    <?= $stPjkRow === 'sudah_setor' ? ('Disetor' . (!empty($bt['ntpn']) ? ': ' . bosp_h($bt['ntpn']) : '')) : 'Belum Setor'; ?>
                  </span>
                <?php else: ?>
                  <small>Rp 0</small>
                <?php endif; ?>
              </td>
              <td>
                <div style="display:flex;gap:4px;flex-wrap:wrap">
                  <a class="bp-btn save sm" href="cetak.php?doc=paket_spj&amp;id=<?= (int)$bt['id_trx']; ?>" title="<?= $isSiplahTrx ? 'Cetak Pesanan + BAST (SIPLah tanpa Kwitansi A2)' : 'Cetak Pesanan + BAST + Kwitansi A2 sekaligus'; ?>"><?= $isSiplahTrx ? '📦 SP+BAST' : '📦 1 Paket'; ?></a>
                  <?php if (!$isSiplahTrx): ?>
                    <a class="bp-btn print sm" href="cetak.php?doc=kwitansi&amp;id=<?= (int)$bt['id_trx']; ?>">🖨️ A2</a>
                  <?php endif; ?>
                  <a class="bp-btn muted sm" href="cetak.php?doc=bast&amp;id=<?= (int)$bt['id_trx']; ?>">📄 BAST</a>
                  <a class="bp-btn muted sm" href="cetak.php?doc=pesanan&amp;id=<?= (int)$bt['id_trx']; ?>">📋 SP</a>
                  <a class="bp-btn sm" href="?tab=si&amp;from_trx=<?= (int)$bt['id_trx']; ?>&amp;tahun=<?= $tahun; ?>">💸 SI</a>
                  <a class="bp-btn muted sm" href="?tab=spj&amp;edit_trx=<?= (int)$bt['id_trx']; ?>&amp;tahun=<?= $tahun; ?>" title="Edit / Lengkapi Toko &amp; Rincian SPJ">✏️</a>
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
            <tr><td colspan="6" style="text-align:center;padding:24px;opacity:.75">Belum ada transaksi belanja SPJ di tahun <?= $tahun; ?>.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="bp-rkas-bar" id="spjBulkBar">
      <div style="font-size:13px;font-weight:700"><span id="spjSelCount">0</span> SPJ dipilih · Total Bruto: <strong id="spjSelSum">Rp 0</strong></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="bp-btn save" id="btnSpjBulkCetak" href="cetak.php?doc=paket_spj">📦 Cetak Paket SPJ Terpilih</a>
        <a class="bp-btn print" id="btnSpjBulkSi" href="?tab=si&amp;tahun=<?= $tahun; ?>">💸 Gabung Jadi 1 Standing Instruction (SI)</a>
        <form method="post" id="formSpjBulkDelete" style="display:inline" onsubmit="return confirm('Hapus seluruh transaksi SPJ yang dicentang? Sisa pagu RKAS ikut disesuaikan.')">
          <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
          <input type="hidden" name="aksi" value="hapus_transaksi_bulk">
          <input type="hidden" name="del_ids_csv" id="spjBulkDelCsv" value="">
          <button type="submit" class="bp-btn danger" style="height:38px;padding:0 14px;font-size:12.5px">🗑️ Hapus Terpilih</button>
        </form>
        <button type="button" class="bp-btn muted sm" id="btnSpjClearSel" style="color:#f8fafc;border-color:rgba(248,250,252,.35)">Batal Pilih</button>
      </div>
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
              <?php foreach (bosp_ordered_sumber_dana($rkasStats, ['Tahap 1', 'Tahap 2', 'SiLPA', 'BOSP Kinerja', 'BOSP Reguler']) as $bSrc):
                  $bLbl = ($bSrc === 'Tahap 1') ? 'BOSP Tahap 1' : (($bSrc === 'Tahap 2') ? 'BOSP Tahap 2' : (($bSrc === 'SiLPA') ? 'Saldo SiLPA Tahun Lalu' : $bSrc));
                  if (isset($rkasStats['sources'][$bSrc])) $bLbl .= ' ★ (Data Inti RAPBS)';
                  $isSelB = ($sumber !== 'Semua' && $sumber === $bSrc);
              ?>
                <option value="<?= bosp_h($bSrc); ?>" <?= $isSelB ? 'selected' : ''; ?>><?= bosp_h($bLbl); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="bp-row2">
          <div class="bp-field"><label>Nominal Diterima (Rp) *</label><input class="bp-fc" id="inpBkuMasukNom" name="nominal_bruto" type="number" min="1" required placeholder="Contoh: 45000000"></div>
          <div class="bp-field"><label>Uraian Penerimaan *</label><input class="bp-fc" id="inpBkuMasukUr" name="uraian" required value="<?= bosp_h($sumber === 'BOSP Kinerja' ? 'Penerimaan Dana BOS Kinerja TA ' . $tahun : 'Penerimaan Dana BOSP Reguler'); ?>" placeholder="Mis: Penyaluran Dana BOSP Tahap 1"></div>
        </div>
        <?php
            $paguRegBku = (int)($rkasStats['sources']['BOSP Reguler'] ?? 0);
            $paguKinBku = (int)($rkasStats['sources']['BOSP Kinerja'] ?? 0);
            $paguFallbackBku = (int)($cfg['pagu_tahunan'] ?: $rkasStats['anggaran']);
            if ($paguRegBku <= 0 && $paguKinBku <= 0 && $paguFallbackBku > 0) $paguRegBku = $paguFallbackBku;
        ?>
        <?php if ($paguRegBku > 0 || $paguKinBku > 0): ?>
          <div style="display:flex;gap:6px;flex-wrap:wrap;margin:-2px 0 10px">
            <?php if ($paguRegBku > 0): ?>
              <button type="button" class="bp-btn muted sm bku-preset-in" data-tahap="Tahap 1" data-nom="<?= (int)round($paguRegBku * 0.5); ?>" data-ur="Penyaluran Dana BOSP Reguler Tahap 1 TA <?= $tahun; ?>">📘 Reguler Tahap 1 (50%: <?= bosp_h(bosp_rupiah((int)round($paguRegBku * 0.5))); ?>)</button>
              <button type="button" class="bp-btn muted sm bku-preset-in" data-tahap="Tahap 2" data-nom="<?= (int)($paguRegBku - round($paguRegBku * 0.5)); ?>" data-ur="Penyaluran Dana BOSP Reguler Tahap 2 TA <?= $tahun; ?>">📘 Reguler Tahap 2 (50%: <?= bosp_h(bosp_rupiah((int)($paguRegBku - round($paguRegBku * 0.5)))); ?>)</button>
            <?php endif; ?>
            <?php if ($paguKinBku > 0): ?>
              <button type="button" class="bp-btn muted sm bku-preset-in" data-tahap="BOSP Kinerja" data-nom="<?= $paguKinBku; ?>" data-ur="Penerimaan Dana BOS Kinerja TA <?= $tahun; ?>">🏆 BOS Kinerja (100%: <?= bosp_h(bosp_rupiah($paguKinBku)); ?>)</button>
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <button type="submit" class="bp-btn save">💾 Simpan Penerimaan ke BKU</button>
      </form>
    </section>

    <section class="bp-card">
      <h2>📄 Upload PDF Buku Kas Umum (BKU ARKAS)</h2>
      <p style="font-size:12.5px;color:var(--play-muted,#475569);margin:0 0 10px">
        Langsung pilih file <strong>PDF BKU</strong> hasil ekspor dari <strong>ARKAS</strong> — penerimaan, belanja SPJ (Tanggal, No. Bukti, Kode Kegiatan/Rekening, Uraian), dan pajak langsung terbaca otomatis untuk BKU, <strong>BAST &amp; A2</strong> (transaksi <strong>SIPLah</strong> otomatis tanpa Kwitansi A2).
      </p>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
        <input type="file" id="arkasExcelFile" accept=".pdf,application/pdf" style="font-size:12.5px;max-width:270px">
        <button type="button" class="bp-btn" id="btnPreviewArkas">📥 Baca PDF BKU</button>
      </div>
      <div id="arkasParseStatus" style="display:none;margin-bottom:10px;font-size:12.5px"></div>
      <div id="arkasPreviewBox" style="display:none;padding:12px;border-radius:12px;background:rgba(16,185,129,.08);border:1.5px solid rgba(16,185,129,.35);margin-bottom:10px;font-size:12.5px">
        <div id="arkasPreviewMsg"></div>
        <div id="arkasReconWarn" style="display:none;margin-top:8px;padding:8px 10px;border-radius:8px;background:rgba(245,158,11,.14);border:1px solid rgba(217,119,6,.4);color:#92400e"></div>
        <div id="arkasPreviewTblWrap" class="bp-tbl-wrap" style="margin-top:10px;max-height:320px;overflow:auto;display:none">
          <table class="bp-tbl" style="font-size:12px">
            <thead>
              <tr>
                <th style="width:28px"><input type="checkbox" id="chkBkuPrevAll" checked title="Pilih semua transaksi valid"></th>
                <th>Tanggal &amp; Bukti</th>
                <th>Jenis</th>
                <th>Uraian &amp; Kode Rekening</th>
                <th class="bp-num">Nominal (Rp)</th>
              </tr>
            </thead>
            <tbody id="arkasPreviewTbody"></tbody>
          </table>
        </div>
        <form method="post" id="formImportArkas" style="margin-top:10px;display:flex;flex-direction:column;gap:8px">
          <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
          <input type="hidden" name="aksi" value="import_arkas">
          <input type="hidden" name="arkas_rows_json" id="arkasRowsJson" value="">
          <input type="hidden" name="bku_meta_json" id="bkuMetaJson" value="">
          <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;font-size:12px">
            <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer">
              <input type="checkbox" name="skip_duplicates" value="1" checked>
              <span>Lewati baris duplikat yang sudah ada di BKU/SPJ</span>
            </label>
            <label id="lblSyncPejabatBku" style="display:none;align-items:center;gap:6px;cursor:pointer">
              <input type="checkbox" name="sync_pejabat_bku" id="chkSyncPejabatBku" value="1" checked>
              <span id="txtSyncPejabatBku">Sinkronkan Kepsek &amp; Bendahara dari BKU ke Pengaturan</span>
            </label>
          </div>
          <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <select class="bp-fc" name="arkas_sumber" id="selArkasSumber" style="width:205px;min-height:34px;font-size:12px;font-weight:700">
              <?php foreach (bosp_ordered_sumber_dana($rkasStats, ['BOSP Reguler', 'BOSP Kinerja', 'BOSP Daerah', 'BOSP Afirmasi', 'SiLPA']) as $aSrc): ?>
                <option value="<?= bosp_h($aSrc); ?>" <?= ($sumber !== 'Semua' ? $sumber === $aSrc : $aSrc === 'BOSP Reguler') ? 'selected' : ''; ?>><?= bosp_h($aSrc === 'BOSP Kinerja' ? 'BOS Kinerja (BOSKIN)' : $aSrc); ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="bp-btn save sm" id="btnConfirmImportArkas">✓ Konfirmasi Impor ke BKU &amp; SPJ</button>
          </div>
        </form>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;border-top:1px dashed var(--play-row-border,#cbd5e1);padding-top:10px">
        <button type="button" class="bp-btn muted" id="btnExportBkuXlsx">📊 Export BKU &amp; Pajak (.xlsx)</button>
        <a class="bp-btn print" href="cetak.php?doc=bku&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🖨️ Cetak BKU &amp; Buku Pajak</a>
      </div>
    </section>
  </div>

  <section class="bp-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
      <h2 style="margin:0">📒 Buku Kas Umum (BKU) <?= $sumber !== 'Semua' ? (bosp_h($sumber) . ' ') : ''; ?>Tahun <?= $tahun; ?><?= $bulan > 0 ? (' · Bulan ' . bosp_h(bosp_bulan_nama($bulan))) : ''; ?></h2>
      <a class="bp-btn print sm" href="cetak.php?doc=bku&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">🖨️ Cetak Resmi BKU + Pajak</a>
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
            $runSaldo = $bulan > 1 ? (int)(bosp_bku_summary($koneksi, $school_id, $tahun, $bulan - 1, $sumber)['saldo_buku'] ?? 0) : 0;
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
                <?php
                  $txThp = trim((string)($tx['tahap'] ?? 'BOSP Reguler'));
                  $txFam = in_array($txThp, ['Tahap 1', 'Tahap 2'], true) ? 'BOSP Reguler' : bosp_normalize_sumber_dana($txThp);
                  $txPillCls = $txFam === 'BOSP Kinerja' ? 'src-kin' : ($txFam === 'BOSP Reguler' ? 'src-reg' : 'src-oth');
                ?>
                <span class="bp-pill <?= $isIn ? 'ok' : 'info'; ?>"><?= $isIn ? 'MASUK' : 'BELANJA'; ?></span>
                <span class="bp-pill <?= $txPillCls; ?>" style="font-size:10px"><?= bosp_h(bosp_sumber_short_label($txFam)); ?></span>
                <?= bosp_h($tx['uraian']); ?>
                <?php if (!empty($tx['kode_rekening'])): ?><div><small><?= bosp_h($tx['kode_rekening']); ?></small></div><?php endif; ?>
              </td>
              <td class="bp-num" style="color:#059669"><?= $isIn ? bosp_h(bosp_rupiah($nom)) : '-'; ?></td>
              <td class="bp-num" style="color:#dc2626"><?= !$isIn ? bosp_h(bosp_rupiah($nom)) : '-'; ?></td>
              <td class="bp-num"><strong><?= bosp_h(bosp_rupiah($runSaldo)); ?></strong></td>
              <td style="white-space:nowrap">
                <?php if (!$isIn):
                    $isSiplahTx = bosp_is_siplah_trx($tx);
                ?>
                  <?php if (!$isSiplahTx): ?>
                    <a class="bp-btn muted sm" href="cetak.php?doc=kwitansi&amp;id=<?= (int)$tx['id_trx']; ?>" title="Cetak Kwitansi A2">A2</a>
                  <?php else: ?>
                    <a class="bp-btn muted sm" href="cetak.php?doc=bast&amp;id=<?= (int)$tx['id_trx']; ?>" title="Belanja SIPLah tanpa Kwitansi A2 — buka BAST">BAST</a>
                  <?php endif; ?>
                  <a class="bp-btn muted sm" href="?tab=spj&amp;edit_trx=<?= (int)$tx['id_trx']; ?>&amp;tahun=<?= $tahun; ?>" title="Lengkapi Toko/Rekanan &amp; Rincian SPJ">✏️ SPJ</a>
                  <?php if ($pjk > 0): ?>
                    <?php if (($tx['status_pajak'] ?? '') === 'sudah_setor'): ?>
                      <span class="bp-pill ok">✓ NTPN <?= bosp_h($tx['ntpn'] ?: 'Lunas'); ?></span>
                    <?php else: ?>
                      <button type="button" class="bp-btn sm btn-setor-pajak"
                              style="background:linear-gradient(135deg,#f59e0b,#d97706)"
                              data-id="<?= (int)$tx['id_trx']; ?>"
                              data-bukti="<?= bosp_h($tx['no_bukti']); ?>"
                              data-pjk="<?= bosp_h(bosp_rupiah($pjk)); ?>"
                              data-ntpn="<?= bosp_h($tx['ntpn'] ?? ''); ?>">🏛️ Setor NTPN (<?= bosp_h(bosp_rupiah($pjk)); ?>)</button>
                    <?php endif; ?>
                  <?php endif; ?>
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

  <?php
    $rekVerify = [];
    $splitBySrcRek = ($sumber === 'Semua' && count($rkasStats['sources'] ?? []) > 1);
    foreach ($rkasList as $rkV) {
        $kdV = trim((string)($rkV['kode_rekening'] ?? ''));
        if ($kdV === '') continue;
        $srcV = bosp_normalize_sumber_dana((string)($rkV['sumber_dana'] ?? 'BOSP Reguler'));
        if ($sumber !== 'Semua' && $srcV !== $sumber) continue;
        $vKey = $splitBySrcRek ? ($kdV . '|' . $srcV) : $kdV;
        if (!isset($rekVerify[$vKey])) {
            $rekVerify[$vKey] = ['kode' => $kdV, 'nama' => trim((string)$rkV['nama_rekening']), 'sumber' => $srcV, 'pagu' => 0, 'spj' => 0];
        }
        $rekVerify[$vKey]['pagu'] += (int)$rkV['anggaran'];
    }
    foreach ($belanjaRows as $bxV) {
        $rawRekB = trim((string)($bxV['kode_rekening'] ?? ''));
        $kdOnly = trim(explode('—', $rawRekB)[0] ?? $rawRekB);
        if ($kdOnly === '') $kdOnly = 'Tanpa Kode Rekening';
        $thpB = trim((string)($bxV['tahap'] ?? 'BOSP Reguler'));
        $srcB = in_array($thpB, ['Tahap 1', 'Tahap 2'], true) ? 'BOSP Reguler' : bosp_normalize_sumber_dana($thpB);
        $vKey = $splitBySrcRek ? ($kdOnly . '|' . $srcB) : $kdOnly;
        if (!isset($rekVerify[$vKey])) {
            $partsR = explode('—', $rawRekB);
            $rekVerify[$vKey] = ['kode' => $kdOnly, 'nama' => trim($partsR[1] ?? ''), 'sumber' => $srcB, 'pagu' => 0, 'spj' => 0];
        }
        $rekVerify[$vKey]['spj'] += (int)$bxV['nominal_bruto'];
    }
    ksort($rekVerify);
  ?>
  <?php if ($rekVerify): ?>
  <section class="bp-card">
    <h2>📊 Rekap Realisasi Belanja per Kode Rekening (Kontrol Sinkronisasi ARKAS <?= $tahun; ?><?= $sumber !== 'Semua' ? (' · ' . bosp_h($sumber)) : ''; ?>)</h2>
    <div class="bp-tbl-wrap">
      <table class="bp-tbl" style="font-size:12.5px">
        <thead>
          <tr>
            <th>Kode Rekening &amp; Uraian</th>
            <th class="bp-num">Pagu RKAS</th>
            <th class="bp-num">Realisasi BKU / SPJ</th>
            <th class="bp-num">Sisa Pagu</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rekVerify as $rv):
              $sisaV = $rv['pagu'] - $rv['spj'];
          ?>
            <tr>
              <td>
                <strong style="font-family:monospace"><?= bosp_h($rv['kode']); ?></strong>
                <?php if ($splitBySrcRek || $sumber !== 'Semua'): ?>
                  <span class="bp-pill info" style="font-size:10px"><?= bosp_h(bosp_sumber_short_label((string)($rv['sumber'] ?? ''))); ?></span>
                <?php endif; ?>
                <?= $rv['nama'] !== '' ? ('— ' . bosp_h($rv['nama'])) : ''; ?>
              </td>
              <td class="bp-num"><?= bosp_h(bosp_rupiah($rv['pagu'])); ?></td>
              <td class="bp-num"><strong><?= bosp_h(bosp_rupiah($rv['spj'])); ?></strong></td>
              <td class="bp-num" style="color:<?= $sisaV < 0 ? '#dc2626' : ($sisaV === 0 ? '#059669' : '#2563eb'); ?>"><strong><?= bosp_h(bosp_rupiah($sisaV)); ?></strong></td>
              <td>
                <?php if ($rv['spj'] === 0): ?>
                  <span class="bp-pill">Belum Belanja</span>
                <?php elseif ($rv['pagu'] > 0 && $sisaV < 0): ?>
                  <span class="bp-pill warn">⚠️ Melebihi Pagu RKAS</span>
                <?php elseif ($sisaV === 0): ?>
                  <span class="bp-pill ok">✓ Habis / Lunas 100%</span>
                <?php else: ?>
                  <span class="bp-pill info">Berjalan</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endif; ?>

  <!-- ================= TAB 4: TUTUP KAS (K7C), SPTJM & COVER SPJ ================= -->
  <?php elseif ($tab === 'laporan'):
      $blnKasDef = $bulan > 0 ? $bulan : (int)date('n');
      $sumKasPrev = bosp_bku_summary($koneksi, $school_id, $tahun, $blnKasDef, $sumber);
  ?>
  <section class="bp-card" style="background:linear-gradient(135deg,rgba(37,99,235,.09),rgba(16,185,129,.08));border-color:rgba(37,99,235,.3)">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap">
      <div>
        <h2 style="margin:0 0 4px">📁 Cetak Bundel Laporan SPJ <?= $sumber !== 'Semua' ? (bosp_h($sumber) . ' ') : ''; ?>(1 Klik)</h2>
        <div style="font-size:12.5px;color:var(--play-muted,#475569)">
          Menggabungkan <strong>Cover SPJ → BKU → Buku Pembantu Pajak → Berita Acara Pemeriksaan Kas (K7C) → SPTJM</strong> dalam 1 dokumen siap print/PDF.
        </div>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="bp-btn print" href="cetak.php?doc=bundel_laporan&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $blnKasDef; ?>&amp;kertas=A4<?= $sumberQs; ?><?= $sumber !== 'Semua' ? ('&amp;tahap=' . urlencode($sumber)) : ''; ?>">🖨️ Cetak Bundel Bulan <?= bosp_h(bosp_bulan_nama($blnKasDef)); ?> (A4)</a>
        <a class="bp-btn save" href="cetak.php?doc=bundel_laporan&amp;tahun=<?= $tahun; ?>&amp;bulan=0&amp;kertas=A4<?= $sumberQs; ?><?= $sumber !== 'Semua' ? ('&amp;tahap=' . urlencode($sumber)) : ''; ?>">📚 Cetak Bundel 1 Tahun (<?= $tahun; ?>)</a>
      </div>
    </div>
  </section>
  <div class="bp-grid3">
    <section class="bp-card">
      <h2>🏛️ Berita Acara Pemeriksaan &amp; Penutupan Kas (K7C)</h2>
      <p style="font-size:12.5px;color:var(--play-muted,#475569)">Otomatis menarik saldo BKU s.d. bulan yang dipilih. Cocokkan dengan Rekening Koran Bank &amp; uang tunai brankas.</p>
      <form method="get" action="cetak.php">
        <input type="hidden" name="doc" value="kas">
        <input type="hidden" name="tahun" value="<?= $tahun; ?>">
        <input type="hidden" name="sumber" value="<?= bosp_h($sumber); ?>">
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
      <form method="get" action="cetak.php">
        <input type="hidden" name="doc" value="sptjm">
        <input type="hidden" name="tahun" value="<?= $tahun; ?>">
        <div class="bp-field">
          <label>Periode / Sumber SPTJM</label>
          <select class="bp-fc" name="tahap">
            <option value="Semua">Seluruh Tahun Anggaran <?= $tahun; ?></option>
            <?php foreach (bosp_ordered_sumber_dana($rkasStats, ['BOSP Kinerja', 'BOSP Reguler', 'Tahap 1', 'Tahap 2', 'BOSP Daerah', 'SiLPA']) as $lSrc):
                $lLbl = ($lSrc === 'Tahap 1') ? 'BOSP Tahap 1' : (($lSrc === 'Tahap 2') ? 'BOSP Tahap 2' : $lSrc);
                if (isset($rkasStats['sources'][$lSrc])) $lLbl .= ' ★ (Data Inti RAPBS)';
                $selLapT = ($sumber !== 'Semua' && $sumber === $lSrc);
            ?>
              <option value="<?= bosp_h($lSrc); ?>" <?= $selLapT ? 'selected' : ''; ?>><?= bosp_h($lLbl); ?></option>
            <?php endforeach; ?>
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
      <form method="get" action="cetak.php">
        <input type="hidden" name="doc" value="cover">
        <input type="hidden" name="tahun" value="<?= $tahun; ?>">
        <input type="hidden" name="sumber" value="<?= bosp_h($sumber); ?>">
        <input type="hidden" name="tahap" value="<?= bosp_h($sumber); ?>">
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
        <a class="bp-btn muted" style="width:100%" href="cetak.php?doc=bku&amp;tahun=<?= $tahun; ?>&amp;bulan=<?= $bulan; ?><?= $sumberQs; ?>">📒 Cetak BKU &amp; Buku Pembantu Pajak</a>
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
        <div class="bp-field"><label>Nama Ketua Komite Sekolah</label><input class="bp-fc" name="komite_nama" value="<?= bosp_h($cfg['komite_nama']); ?>" placeholder="Otomatis terisi saat upload Kertas Kerja RKAS"></div>

        <button type="submit" class="bp-btn save">💾 Simpan Pengaturan BOSP</button>
      </form>
    </section>

    <section class="bp-card">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px">
        <h2 style="margin:0">🏦 Ringkasan List Akun Bank (<?= count($rekananList); ?>)</h2>
        <a class="bp-btn sm" href="?tab=bank&amp;tahun=<?= $tahun; ?>">Buka Tab List Akun Bank →</a>
      </div>
      <form method="post" style="margin-bottom:14px">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="tambah_rekanan">
        <input type="hidden" name="active_tab" value="setting">
        <div class="bp-row3">
          <div class="bp-field">
            <label>Kategori</label>
            <select class="bp-fc" name="kategori">
              <option value="toko">Toko / Penyedia SIPLah</option>
              <option value="ptk">Guru / PTK</option>
              <option value="jasa">Jasa / Narasumber</option>
              <option value="lainnya">Lainnya</option>
            </select>
          </div>
          <div class="bp-field"><label>Nama Penerima / Toko *</label><input class="bp-fc" name="nama_penerima" required placeholder="Mis: TOKO KRESNA BHAKTI / Nama Guru"></div>
          <div class="bp-field">
            <label>Jenis Transfer</label>
            <select class="bp-fc" name="jenis_transfer">
              <option value="Rekening Bank">Rekening Bank</option>
              <option value="VA">VA (Virtual Account)</option>
            </select>
          </div>
        </div>
        <div class="bp-row3">
          <div class="bp-field"><label>Bank Tujuan</label><input class="bp-fc" name="nama_bank" value="<?= bosp_h($cfg['nama_bank']); ?>" placeholder="Bank BJB / BRI"></div>
          <div class="bp-field"><label>No. Rekening / VA</label><input class="bp-fc" name="no_rekening" placeholder="Nomor rekening transfer"></div>
          <div class="bp-field"><label>Atas Nama</label><input class="bp-fc" name="atas_nama" placeholder="SIPLah Toko Ladang / Nama"></div>
        </div>
        <div class="bp-row3">
          <div class="bp-field"><label>Alamat</label><input class="bp-fc" name="alamat"></div>
          <div class="bp-field"><label>No. HP / Telp</label><input class="bp-fc" name="no_hp"></div>
          <div class="bp-field"><label>NPWP (Opsional)</label><input class="bp-fc" name="npwp"></div>
        </div>
        <button type="submit" class="bp-btn">+ Simpan ke List Akun Bank</button>
      </form>

      <div class="bp-tbl-wrap" style="max-height:360px;overflow-y:auto">
        <table class="bp-tbl">
          <thead><tr><th>Nama &amp; Jenis</th><th>Bank &amp; Rekening</th><th>Aksi</th></tr></thead>
          <tbody>
            <?php foreach ($rekananList as $rk):
                $isVa = ($rk['jenis_transfer'] ?? '') === 'VA';
            ?>
              <tr>
                <td>
                  <strong><?= bosp_h($rk['nama_penerima']); ?></strong>
                  <span class="bp-pill <?= $isVa ? 'va' : 'rek'; ?>"><?= $isVa ? 'VA' : 'Rek. Bank'; ?></span>
                  <?php if (!empty($rk['atas_nama'])): ?><div><small>a.n. <?= bosp_h($rk['atas_nama']); ?></small></div><?php endif; ?>
                </td>
                <td>
                  <div><?= bosp_h($rk['nama_bank'] ?: '-'); ?></div>
                  <small style="font-family:monospace"><?= bosp_h($rk['no_rekening'] ?: '-'); ?></small>
                </td>
                <td>
                  <a class="bp-btn muted sm" href="?tab=bank&amp;edit_bank=<?= (int)$rk['id_rekanan']; ?>&amp;tahun=<?= $tahun; ?>">✏️</a>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$rekananList): ?>
              <tr><td colspan="3" style="text-align:center;padding:18px;opacity:.75">Belum ada akun bank tersimpan.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
  <?php elseif ($tab === 'stok'): ?>
    <?php require __DIR__ . '/pendukung/tab_stok.php'; ?>
  <?php elseif ($tab === 'honor'): ?>
    <?php require __DIR__ . '/pendukung/tab_honor.php'; ?>
  <?php elseif ($tab === 'lampiran'): ?>
    <?php require __DIR__ . '/pendukung/tab_lampiran.php'; ?>
  <?php elseif ($tab === 'bundel'): ?>
    <?php require __DIR__ . '/pendukung/tab_bundel.php'; ?>
  <?php endif; ?>
</div>
</main>

<!-- Modal 1-Klik Konteks & Data Live BOSP untuk Gemini AI -->
<?php
    $geminiCtxBase = bosp_build_gemini_context([
        'tahun'       => $tahun,
        'bulan'       => $bulan,
        'sumber'      => $sumber,
        'tab'         => $tab,
        'kop'         => $kop,
        'cfg'         => $cfg,
        'rkasStats'   => $rkasStats,
        'rkasList'    => $rkasList,
        'summary'     => $summary,
        'trxList'     => $trxList,
        'siList'      => $siList,
        'rekananList' => $rekananList,
    ]);
?>
<div class="bp-modal-bg" id="geminiContextModal" role="dialog" aria-modal="true" aria-labelledby="geminiCtxTitle">
  <div class="bp-modal" style="max-width:780px">
    <div class="bp-modal-hd">
      <div>
        <strong id="geminiCtxTitle" style="font-size:15.5px">✨ Konteks Lengkap BOSP &amp; Keuangan untuk Gemini AI</strong>
        <div style="font-size:12px;color:var(--play-muted,#64748b)">Otomatis membawa panduan fitur SICIBU + data pagu, RAPBS per bulan, BOSP Reguler/BOS Kinerja, SPJ &amp; BKU terkini.</div>
      </div>
      <button type="button" class="bp-btn muted sm" id="btnCloseGeminiModal">✕ Tutup</button>
    </div>
    <div class="bp-modal-bd">
      <div class="bp-alert success" id="geminiCopyNotice" style="margin-bottom:10px">
        ✓ <strong>Tersalin ke Clipboard!</strong> Buka chat Gemini AI (<code>gemini.google.com</code>) lalu cukup tekan <strong>Ctrl+V</strong>.
      </div>
      <div class="bp-field" style="margin-bottom:10px">
        <label for="inpGeminiAsk">Tambahkan Pertanyaan Kamu (Opsional — langsung ditempel di bawah teks)</label>
        <input class="bp-fc" id="inpGeminiAsk" placeholder="Contoh: Cek sisa pagu BOS Kinerja bulan ini dan buatkan rincian SPJ ATK-nya...">
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
        <button type="button" class="bp-btn save" id="btnCopyGeminiCtx">📋 Salin Ulang Konteks (Siap Ctrl+V)</button>
        <button type="button" class="bp-btn muted" id="btnDownloadGeminiCtx">⬇️ Download File (.md) untuk Upload ke Gem</button>
      </div>
      <div class="bp-field" style="margin-bottom:0">
        <label for="txtGeminiContext">Pratinjau Teks yang Disalin ke Gemini AI</label>
        <textarea class="bp-fc" id="txtGeminiContext" rows="13" style="font-family:ui-monospace,Consolas,monospace;font-size:11.5px;line-height:1.45;resize:vertical"><?= bosp_h($geminiCtxBase); ?></textarea>
      </div>
    </div>
  </div>
</div>

<!-- Modal Setor Pajak & Input NTPN dari Tab BKU -->
<div class="bp-modal-bg" id="pajakSetorModal" role="dialog" aria-modal="true" aria-labelledby="pajakSetorTitle">
  <div class="bp-modal" style="max-width:460px">
    <div class="bp-modal-hd">
      <strong id="pajakSetorTitle" style="font-size:15px">🏛️ Catat Setoran Pajak BOSP (NTPN)</strong>
      <button type="button" class="bp-btn muted sm" id="btnClosePajakModal">✕</button>
    </div>
    <form method="post" class="bp-modal-bd">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="tandai_setor_pajak">
      <input type="hidden" name="id_trx_pajak" id="pjkModalTrxId" value="0">
      <div class="bp-summary-box" id="pjkModalInfo"></div>
      <div class="bp-field">
        <label>Nomor Transaksi Penerimaan Negara (NTPN)</label>
        <input class="bp-fc" name="ntpn" id="pjkModalNtpn" required placeholder="Mis: 1234567890ABCDEF">
      </div>
      <div class="bp-field">
        <label>Tanggal Setor Pajak</label>
        <input class="bp-fc" type="date" name="tgl_setor_pajak" value="<?= date('Y-m-d'); ?>" required>
      </div>
      <div style="display:flex;gap:8px;justify-content:flex-end">
        <button type="button" class="bp-btn muted sm" id="btnCancelPajakModal">Batal</button>
        <button type="submit" class="bp-btn save">✓ Tandai Sudah Disetor</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Pilih Cepat Akun Bank (Single & Multi-Pilih + Tambah Cepat Akun Baru) -->
<div class="bp-modal-bg" id="bankPickerModal" role="dialog" aria-modal="true" aria-labelledby="bankPickerTitle">
  <div class="bp-modal">
    <div class="bp-modal-hd">
      <div>
        <strong id="bankPickerTitle" style="font-size:15.5px">🏦 Pilih Akun Bank (List Akun Bank SIKASI)</strong>
        <div id="bankPickerSub" style="font-size:12px;color:var(--play-muted,#64748b)">Klik baris akun bank untuk langsung memilih, atau tambah akun baru langsung di sini.</div>
      </div>
      <div style="display:flex;gap:6px;align-items:center">
        <button type="button" class="bp-btn save sm" id="btnToggleQuickAddBank">➕ Akun Baru</button>
        <button type="button" class="bp-btn muted sm" id="btnCloseBankModal">✕ Tutup</button>
      </div>
    </div>
    <div class="bp-modal-bd">
      <div id="quickAddBankBox" style="display:none;padding:12px;border-radius:12px;border:1.5px solid rgba(16,185,129,.4);background:rgba(16,185,129,.06);margin-bottom:10px">
        <strong style="font-size:12.5px;display:block;margin-bottom:8px">➕ Tambah Akun Baru ke List Akun Bank</strong>
        <div id="quickAddBankMsg" style="display:none;margin-bottom:8px;font-size:12px"></div>
        <div class="bp-row3" style="margin-bottom:6px">
          <div class="bp-field" style="margin-bottom:0"><label>Nama Toko / PTK *</label><input class="bp-fc" id="qaBankNama" placeholder="Nama Toko / Guru / Penyedia"></div>
          <div class="bp-field" style="margin-bottom:0"><label>No. Rekening / VA</label><input class="bp-fc" id="qaBankRek" placeholder="No. VA atau Rekening"></div>
          <div class="bp-field" style="margin-bottom:0"><label>Bank Tujuan</label><input class="bp-fc" id="qaBankName" value="<?= bosp_h($cfg['nama_bank'] ?: 'Bank BJB'); ?>"></div>
        </div>
        <div class="bp-row3" style="margin-bottom:8px">
          <div class="bp-field" style="margin-bottom:0">
            <label>Jenis Transfer</label>
            <select class="bp-fc" id="qaBankJenis">
              <option value="Rekening Bank">Rekening Bank</option>
              <option value="VA">VA (SIPLah)</option>
            </select>
          </div>
          <div class="bp-field" style="margin-bottom:0"><label>Atas Nama</label><input class="bp-fc" id="qaBankAtas" placeholder="Kosong = sama dgn Nama"></div>
          <div class="bp-field" style="margin-bottom:0">
            <label>Kategori</label>
            <select class="bp-fc" id="qaBankKat">
              <option value="toko">Toko / SIPLah</option>
              <option value="ptk">Guru / PTK</option>
              <option value="jasa">Tukang / Jasa</option>
              <option value="lainnya">Lainnya</option>
            </select>
          </div>
        </div>
        <div style="display:flex;gap:8px;align-items:center">
          <button type="button" class="bp-btn save sm" id="btnSaveQuickAddBank">💾 Simpan &amp; Pilih Akun Ini</button>
          <button type="button" class="bp-btn muted sm" id="btnCancelQuickAddBank">Batal</button>
        </div>
      </div>

      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
        <input type="search" id="modalBankSearch" class="bp-fc" style="flex:1;min-width:220px" placeholder="🔍 Ketik nama penyedia / guru / no. rekening / siplah...">
        <select id="modalBankFilterJenis" class="bp-fc" style="width:160px">
          <option value="">Semua Jenis</option>
          <option value="Rekening Bank">Rekening Bank</option>
          <option value="VA">VA (SIPLah)</option>
        </select>
      </div>
      <div class="bp-tbl-wrap">
        <table class="bp-tbl" style="font-size:12.5px">
          <thead>
            <tr>
              <th id="thBankChkAll" style="width:28px;display:none"><input type="checkbox" id="chkModalBankAll" title="Pilih semua hasil tampil"></th>
              <th>Penyedia / Perorangan</th>
              <th>Jenis</th>
              <th>No. Rekening / VA</th>
              <th>Bank &amp; Atas Nama</th>
              <th id="thBankPickCol">Pilih</th>
            </tr>
          </thead>
          <tbody id="modalBankTbody"></tbody>
        </table>
      </div>
    </div>
    <div id="modalBankFooter" style="display:none;padding:12px 18px;border-top:1px solid var(--play-row-border,#cbd5e1);justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;background:rgba(16,185,129,.08)">
      <div style="font-size:13px;font-weight:700">
        <span id="modalBankSelCnt">0</span> akun dipilih
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="button" class="bp-btn muted sm" id="btnModalBankClear">Bersihkan Pilihan</button>
        <button type="button" class="bp-btn save sm" id="btnModalBankAddMulti">✅ Tambahkan Akun Terpilih ke SI</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal Pilih Cepat Uraian & Nominal dari Kertas Kerja RKAS ARKAS -->
<div class="bp-modal-bg" id="rkasPickerModal" role="dialog" aria-modal="true" aria-labelledby="rkasPickerTitle">
  <div class="bp-modal" style="max-width:960px">
    <div class="bp-modal-hd">
      <div>
        <strong id="rkasPickerTitle" style="font-size:15.5px">📋 Pilih Uraian / Keterangan Pembayaran dari Kertas Kerja RKAS ARKAS</strong>
        <div style="font-size:12px;color:var(--play-muted,#64748b)">Klik satu item untuk mengisi langsung, atau centang beberapa item lalu tambah sekaligus per baris / gabung!</div>
      </div>
      <button type="button" class="bp-btn muted sm" id="btnCloseRkasModal">✕ Tutup</button>
    </div>
    <div class="bp-modal-bd">
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
        <input type="search" id="modalRkasSearch" class="bp-fc" style="flex:1;min-width:190px" placeholder="🔍 Cari uraian item, kode rekening, atau kegiatan RKAS...">
        <select id="modalRkasFilterSumber" class="bp-fc" style="width:155px">
          <option value="">Semua Sumber</option>
        </select>
        <select id="modalRkasFilterBulan" class="bp-fc" style="width:145px">
          <option value="">Semua Bulan RAPBS</option>
        </select>
        <select id="modalRkasFilterKeg" class="bp-fc" style="width:185px">
          <option value="">Semua Kegiatan RKAS</option>
        </select>
        <input type="file" id="modalRkasPdfInp" accept=".pdf,.xlsx,.xls,application/pdf" style="display:none">
        <button type="button" class="bp-btn muted sm" id="btnModalRkasLoadPdf" title="Baca item langsung dari file PDF Kertas Kerja RKAS ARKAS">📄 Muat File PDF RKAS</button>
      </div>
      <div id="modalRkasStatus" style="display:none;margin-bottom:8px"></div>
      <div class="bp-tbl-wrap">
        <table class="bp-tbl" style="font-size:12.5px">
          <thead>
            <tr>
              <th style="width:28px"><input type="checkbox" id="chkModalRkasAll"></th>
              <th>Kegiatan &amp; Sumber</th>
              <th>Kode Rekening</th>
              <th>Uraian / Keterangan Pembayaran</th>
              <th class="bp-num">Anggaran / Sisa</th>
              <th>Pilih</th>
            </tr>
          </thead>
          <tbody id="modalRkasTbody"></tbody>
        </table>
      </div>
    </div>
    <div id="modalRkasFooter" style="display:none;padding:12px 18px;border-top:1px solid var(--play-row-border,#cbd5e1);justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;background:rgba(37,99,235,.06)">
      <div style="font-size:13px;font-weight:700">
        <span id="modalRkasSelCnt">0</span> item dicentang · Total: <strong id="modalRkasSelSum">Rp 0</strong>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="button" class="bp-btn save sm" id="btnModalRkasCombine">✓ Gabungkan Item Terpilih ke Baris Ini</button>
        <button type="button" class="bp-btn sm" id="btnModalRkasAddEach" style="display:none">➕ Tambah Sebagai Baris Terpisah</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal Checkout VA Lintas Rekening (dari centang Tab RKAS) -->
<div class="bp-modal-bg" id="rkasCheckoutModal" role="dialog" aria-modal="true" aria-labelledby="rkasCheckoutTitle">
  <div class="bp-modal" style="max-width:920px">
    <div class="bp-modal-hd">
      <div>
        <strong id="rkasCheckoutTitle" style="font-size:15.5px">🛒 Checkout 1 VA Lintas Rekening (Pecah SPJ + 1 SI)</strong>
        <div style="font-size:12px;color:var(--play-muted,#64748b)">Item lintas rekening belanja digabung transfer dalam 1 VA / 1 Toko, tetapi dicatat sebagai SPJ terpisah per Kode Rekening ARKAS.</div>
      </div>
      <button type="button" class="bp-btn muted sm" id="btnCloseCheckoutModal">✕ Tutup</button>
    </div>
    <form method="post" id="formRkasCheckout" class="bp-modal-bd">
      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
      <input type="hidden" name="aksi" value="checkout_rkas_multi">
      <input type="hidden" name="active_tab" value="rkas">
      <input type="hidden" name="checkout_source" value="rkas">
      <input type="hidden" name="id_rekanan" id="coIdRekanan" value="0">
      <input type="hidden" name="penerima_alamat" id="coPenAlamat" value="">
      <input type="hidden" name="penerima_hp" id="coPenHp" value="">
      <input type="hidden" name="penerima_npwp" id="coPenNpwp" value="">
      <input type="hidden" name="split_items_json" id="coSplitItemsJson" value="">

      <div class="bp-row3" style="margin-bottom:8px">
        <div class="bp-field">
          <label style="display:flex;justify-content:space-between;align-items:center">
            <span>Penyedia / Toko (1 VA)</span>
            <button type="button" class="bp-btn muted sm" id="btnCoPickBank" style="height:22px;font-size:10.5px;padding:0 8px">🏦 Pilih Akun Bank</button>
          </label>
          <input class="bp-fc" name="penerima_nama" id="coPenNama" required placeholder="Nama toko / penyedia">
        </div>
        <div class="bp-field">
          <label>No. Rekening / VA</label>
          <input class="bp-fc" name="no_rekening" id="coNoRek" placeholder="Nomor VA SIPLah / Rekening" style="font-family:monospace;font-weight:700">
        </div>
        <div class="bp-field">
          <label>Tanggal &amp; No. Invoice (Opsional)</label>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px">
            <input class="bp-fc" type="date" name="tanggal" value="<?= date('Y-m-d'); ?>" required>
            <input class="bp-fc" name="no_invoice" placeholder="No. PO / Invoice">
          </div>
        </div>
      </div>
      <div class="bp-row3" style="margin-bottom:8px">
        <div class="bp-field"><label>Bank Tujuan</label><input class="bp-fc" name="nama_bank" id="coBankNama" value="Bank BJB"></div>
        <div class="bp-field">
          <label>Jenis Transfer</label>
          <select class="bp-fc" name="jenis_transfer" id="coJenisTf">
            <option value="VA">VA (SIPLah)</option>
            <option value="Rekening Bank">Rekening Bank</option>
          </select>
        </div>
        <div class="bp-field"><label>Atas Nama VA</label><input class="bp-fc" name="atas_nama" id="coAtasNama" value="SIPLah Toko Ladang"></div>
      </div>

      <div class="bp-tbl-wrap" style="max-height:240px;overflow-y:auto;margin-bottom:10px">
        <table class="bp-tbl" style="font-size:12px">
          <thead>
            <tr>
              <th>Kegiatan &amp; Kode Rekening</th>
              <th>Uraian Item RKAS</th>
              <th class="bp-num" style="width:150px">Nominal Bayar (Rp)</th>
            </tr>
          </thead>
          <tbody id="coItemsTbody"></tbody>
        </table>
      </div>

      <div id="coGroupSummary" class="bp-summary-box"></div>

      <div style="display:flex;gap:14px;flex-wrap:wrap;font-size:12.5px;margin-bottom:12px">
        <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer">
          <input type="checkbox" name="buat_si" value="1" checked>
          <span>Sekaligus buat <strong>1 Standing Instruction (SI)</strong> VA gabungan</span>
        </label>
        <label style="display:inline-flex;align-items:center;gap:6px;cursor:pointer">
          <input type="checkbox" name="auto_save_va" value="1" checked>
          <span>Simpan VA baru ke List Akun Bank bila belum ada</span>
        </label>
      </div>

      <div style="display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap">
        <button type="button" class="bp-btn muted sm" id="btnCancelCoModal">Batal</button>
        <button type="submit" class="bp-btn save">✅ Simpan SPJ Pecah per Rekening + 1 SI</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Preview Gambar / Dokumen Satu-Tab (Pengganti target="_blank" untuk foto/KTP/aset) -->
<div class="bp-modal-bg" id="bpImgPreviewModal" role="dialog" aria-modal="true" aria-labelledby="bpImgPreviewTitle">
  <div class="bp-modal" style="max-width:920px">
    <div class="bp-modal-hd">
      <strong id="bpImgPreviewTitle" style="font-size:15px">🖼️ Pratinjau Gambar</strong>
      <div style="display:flex;gap:6px;align-items:center">
        <a class="bp-btn muted sm" id="bpImgDownloadLnk" href="#" download>⬇️ Unduh</a>
        <button type="button" class="bp-btn muted sm" id="btnCloseImgPreview">✕ Tutup</button>
      </div>
    </div>
    <div class="bp-modal-bd" style="text-align:center;background:#0f172a;padding:12px">
      <img id="bpImgPreviewEl" src="" alt="Pratinjau" style="max-width:100%;max-height:74vh;border-radius:8px;object-fit:contain">
    </div>
  </div>
</div>

<script>
(function () {
    var _lazyScripts = {};
    function loadScriptOnce(src) {
        if (_lazyScripts[src]) return _lazyScripts[src];
        _lazyScripts[src] = new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = src;
            s.async = true;
            s.onload = function () { resolve(); };
            s.onerror = function () { delete _lazyScripts[src]; reject(new Error('Gagal memuat aset ' + src)); };
            document.head.appendChild(s);
        });
        return _lazyScripts[src];
    }
    async function ensureXlsxLoaded() {
        if (typeof XLSX !== 'undefined') return;
        await loadScriptOnce('/absensi_sd/assets/js/xlsx.full.min.js');
        if (typeof XLSX === 'undefined') throw new Error('Library Excel belum termuat.');
    }
    async function ensurePdfJsLoaded() {
        if (typeof pdfjsLib !== 'undefined') return;
        await loadScriptOnce('/absensi_sd/assets/js/pdf.min.js');
        if (typeof pdfjsLib === 'undefined') throw new Error('Komponen PDF.js belum termuat.');
    }
    var imgPrevModal = document.getElementById('bpImgPreviewModal');
    var imgPrevEl = document.getElementById('bpImgPreviewEl');
    var imgPrevTitle = document.getElementById('bpImgPreviewTitle');
    var imgPrevDl = document.getElementById('bpImgDownloadLnk');
    window.bpOpenImgPreview = function (url, title) {
        if (!imgPrevModal || !imgPrevEl || !url) return false;
        imgPrevEl.src = url;
        if (imgPrevTitle) imgPrevTitle.textContent = title || '🖼️ Pratinjau Gambar';
        if (imgPrevDl) imgPrevDl.href = url;
        imgPrevModal.classList.add('open');
        return false;
    };
    document.getElementById('btnCloseImgPreview')?.addEventListener('click', function () {
        imgPrevModal?.classList.remove('open');
    });
    imgPrevModal?.addEventListener('click', function (e) {
        if (e.target === imgPrevModal) imgPrevModal.classList.remove('open');
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && imgPrevModal?.classList.contains('open')) {
            imgPrevModal.classList.remove('open');
        }
    });
    var CSRF_TOKEN = <?= json_encode(bosp_csrf_token()); ?>;
    document.addEventListener('app:session-refreshed', function (ev) {
        var tk = ev && ev.detail && ev.detail.bosp_csrf ? String(ev.detail.bosp_csrf) : '';
        if (tk) CSRF_TOKEN = tk;
    });
    var TAX_REC_KEY = <?= json_encode($spjTaxRecommendKey); ?>;
    var TAX_APPLY_BTN = document.getElementById('btnApplyTaxRec');
    if (TAX_APPLY_BTN) {
        TAX_APPLY_BTN.addEventListener('click', function () {
            var k = this.getAttribute('data-preset') || TAX_REC_KEY;
            var sel = document.getElementById('selTaxPreset');
            if (sel && k) {
                sel.value = k;
                sel.dispatchEvent(new Event('change'));
            }
        });
    }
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

    function rkasBulanLabel(b, shortForm) {
        var n = parseInt(b || 0, 10) || 0;
        var names = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        if (n < 1 || n > 12) return shortForm ? 'Thn' : 'Tahunan (1 Thn)';
        return shortForm ? names[n].slice(0, 3) : names[n];
    }

    function detectBulanFromFilename(fname) {
        var s = String(fname || '').toLowerCase();
        var map = {
            januari: 1, jan: 1, februari: 2, febr: 2, feb: 2, maret: 3, mar: 3,
            april: 4, apr: 4, mei: 5, juni: 6, jun: 6, juli: 7, jul: 7,
            agustus: 8, agust: 8, ags: 8, agt: 8, september: 9, sept: 9, sep: 9,
            oktober: 10, okt: 10, november: 11, nov: 11, desember: 12, des: 12
        };
        var m = s.match(/(?:^|[^a-z])(januari|februari|maret|april|mei|juni|juli|agustus|september|oktober|november|desember|jan|febr|feb|mar|apr|jun|jul|agust|ags|agt|sept|sep|okt|nov|des)(?:[^a-z]|$)/i);
        return (m && map[m[1].toLowerCase()]) ? map[m[1].toLowerCase()] : 0;
    }

    function detectSumberFromFilename(fname) {
        var s = String(fname || '').toLowerCase();
        if (/(boskin|kinerja)/.test(s)) return 'BOSP Kinerja';
        if (/(reguler|bosreg)/.test(s)) return 'BOSP Reguler';
        if (/(daerah|bosda)/.test(s)) return 'BOSP Daerah';
        if (/afirmasi/.test(s)) return 'BOSP Afirmasi';
        if (/silpa/.test(s)) return 'SiLPA';
        return '';
    }

    var selImpRkasSumber = document.getElementById('selImpRkasSumber');
    var selImpRkasBulan = document.getElementById('selImpRkasBulan');
    function updateImpBulanBadge(autoTxt) {
        var bdg = document.getElementById('rkasDetBulanBadge');
        if (!bdg || !selImpRkasBulan) return;
        var srcVal = selImpRkasSumber ? selImpRkasSumber.value : 'AUTO';
        var srcTxt = srcVal === 'AUTO' ? 'Otomatis PDF' : srcVal;
        var lbl = rkasBulanLabel(selImpRkasBulan.value, false);
        bdg.innerHTML = '💼 <strong>' + escAttr(srcTxt) + '</strong> · 📁 <strong>' + escAttr(lbl) + '</strong>' + (autoTxt ? (' · <span style="color:#059669">' + escAttr(autoTxt) + '</span>') : '');
    }
    if (selImpRkasSumber) {
        selImpRkasSumber.addEventListener('change', function () {
            this.dataset.userPicked = '1';
            updateImpBulanBadge('');
        });
    }
    if (selImpRkasBulan) {
        selImpRkasBulan.addEventListener('change', function () {
            this.dataset.userPicked = '1';
            updateImpBulanBadge('');
        });
        updateImpBulanBadge('');
    }

    /* === TAB 0: UPLOAD KERTAS KERJA RKAS (PDF / XLSX) & GENERATOR SPJ/SI === */
    var rkasFileInp = document.getElementById('rkasFileInp');
    var rkasPreviewCard = document.getElementById('rkasPreviewCard');
    var rkasParseStatus = document.getElementById('rkasParseStatus');
    var rkasPayloadData = null;

    function showRkasStatus(html, isErr) {
        if (!rkasParseStatus) return;
        rkasParseStatus.className = 'bp-alert ' + (isErr ? 'error' : 'success');
        rkasParseStatus.innerHTML = html;
        rkasParseStatus.style.display = 'block';
    }

    function syncRkasPayloadFromCheckboxes() {
        if (!rkasPayloadData || !Array.isArray(rkasPayloadData.items)) return;
        var kept = [];
        document.querySelectorAll('.chk-prev-item').forEach(function (chk) {
            if (chk.checked) {
                var idx = parseInt(chk.getAttribute('data-idx'), 10);
                if (!isNaN(idx) && rkasPayloadData.items[idx]) kept.push(rkasPayloadData.items[idx]);
            }
        });
        var copy = Object.assign({}, rkasPayloadData, { items: kept });
        var hid = document.getElementById('rkasPayloadJson');
        if (hid) hid.value = JSON.stringify(copy);
        var btnConf = document.getElementById('btnConfirmImportRkas');
        if (btnConf) {
            var sum = kept.reduce(function (acc, it) { return acc + (parseInt(it.anggaran, 10) || 0); }, 0);
            btnConf.textContent = '✓ Simpan ' + kept.length + ' Item (' + fmtRp(sum) + ') ke Database BOSP';
            btnConf.disabled = kept.length === 0;
        }
    }

    function renderRkasPreview(data) {
        rkasPayloadData = data;
        var meta = data.meta || {};
        var items = Array.isArray(data.items) ? data.items : [];
        var penerimaan = Array.isArray(data.penerimaan) ? data.penerimaan : [];
        var sumExtract = items.reduce(function (acc, it) { return acc + (parseInt(it.anggaran, 10) || 0); }, 0);
        var detFromPdf = parseInt(meta.bulan_terdeteksi || 0, 10) || 0;
        var pdfBelanjaTotal = parseInt(meta.total_pdf_belanja || 0, 10) || 0;
        var pdfTotal = pdfBelanjaTotal > 0 ? pdfBelanjaTotal : (detFromPdf === 0 ? (parseInt(meta.total_penerimaan || 0, 10) || 0) : 0);
        var diffBelanja = pdfTotal > 0 ? (pdfTotal - sumExtract) : 0;
        var isMatch = pdfTotal > 0 && diffBelanja === 0;

        document.getElementById('rkasPrevTitle').textContent = '📋 ' + (meta.nama_sekolah || 'Sekolah') + ' · Kertas Kerja RKAS TA ' + (meta.tahun || '<?= $tahun; ?>');
        var detFromName = detFromPdf > 0 ? detFromPdf : detectBulanFromFilename(rkasFileInp?.files?.[0]?.name || '');
        if (detFromName > 0 && selImpRkasBulan && selImpRkasBulan.dataset.userPicked !== '1' && selImpRkasBulan.value === '0') {
            selImpRkasBulan.value = String(detFromName);
        }
        var monthMismatch = (detFromName > 0 && selImpRkasBulan && parseInt(selImpRkasBulan.value || '0', 10) > 0 && String(detFromName) !== selImpRkasBulan.value);
        var detSrcName = detectSumberFromFilename(rkasFileInp?.files?.[0]?.name || '');
        var detSrcPdf = String(meta.sumber_utama || '').trim();
        if (selImpRkasSumber && selImpRkasSumber.dataset.userPicked !== '1' && selImpRkasSumber.value === 'AUTO' && detSrcName) {
            selImpRkasSumber.value = detSrcName;
        }
        var noteDetParts = [];
        if (detSrcName) noteDetParts.push('Dana file: ' + detSrcName);
        if (detFromPdf > 0) noteDetParts.push('PDF Bulan ' + rkasBulanLabel(detFromPdf, false));
        else if (detFromName > 0) noteDetParts.push('File Bulan ' + rkasBulanLabel(detFromName, false));
        updateImpBulanBadge(noteDetParts.join(' · '));
        var slotPrevLbl = selImpRkasBulan ? rkasBulanLabel(selImpRkasBulan.value, false) : 'Tahunan (1 Thn)';
        var srcPrevLbl = (selImpRkasSumber && selImpRkasSumber.value !== 'AUTO') ? selImpRkasSumber.value : (detSrcPdf || 'BOSP');
        var posIn = penerimaan.filter(function (p) { return (parseInt(p.jumlah, 10) || 0) > 0; })
            .map(function (p) { return p.nama + ': ' + fmtRp(p.jumlah); }).join(' · ');
        document.getElementById('rkasPrevSub').innerHTML =
            'Folder Simpan: <strong>📅 ' + escAttr(slotPrevLbl) + '</strong>'
            + (monthMismatch
                ? (' <span class="bp-pill warn" style="font-size:10.5px">⚠️ File terdeteksi ' + escAttr(rkasBulanLabel(detFromName, false)) + '</span>'
                   + ' <button type="button" class="bp-btn sm" id="btnSwitchDetBulan" style="height:22px;padding:0 8px;font-size:10.5px">Pindah ke ' + escAttr(rkasBulanLabel(detFromName, false)) + '</button>')
                : '')
            + ' · Sumber: <strong>💼 ' + escAttr(srcPrevLbl) + '</strong> · NPSN: <strong>' + escAttr(meta.npsn || '-') + '</strong>'
            + (posIn ? (' · Penerimaan: <strong>' + escAttr(posIn) + '</strong>') : '');
        var btnSwBln = document.getElementById('btnSwitchDetBulan');
        if (btnSwBln && selImpRkasBulan && detFromName > 0) {
            btnSwBln.addEventListener('click', function () {
                selImpRkasBulan.value = String(detFromName);
                selImpRkasBulan.dataset.userPicked = '1';
                renderRkasPreview(data);
            });
        }

        document.getElementById('rkasPrevBadge').innerHTML =
            '<span class="bp-pill ' + (isMatch || pdfTotal === 0 ? 'ok' : 'warn') + '">'
            + items.length + ' item · ' + fmtRp(sumExtract)
            + (pdfTotal > 0 ? (isMatch ? ' ✓ Cocok 100% dgn PDF' : ' (⚠️ Selisih ' + fmtRp(Math.abs(diffBelanja)) + ' · PDF: ' + fmtRp(pdfTotal) + ')') : '')
            + '</span>';

        var warnEl = document.getElementById('rkasPrevReconWarn');
        if (warnEl) {
            if (pdfTotal > 0 && diffBelanja !== 0) {
                warnEl.style.display = 'block';
                warnEl.innerHTML = '⚠️ <strong>Peringatan Rekonsiliasi PDF:</strong> Total item terekstrak (' + fmtRp(sumExtract)
                    + ') berselisih <strong>' + fmtRp(Math.abs(diffBelanja)) + '</strong> dari Total Belanja di PDF (' + fmtRp(pdfTotal)
                    + '). Periksa kembali baris yang terlewati atau unggah ulang file PDF/Excel ARKAS asli.';
            } else {
                warnEl.style.display = 'none';
                warnEl.innerHTML = '';
            }
        }

        document.getElementById('rkasPrevPejabat').innerHTML =
            '👤 <strong>Kepsek:</strong> ' + escAttr(meta.kepsek_nama || '-') + (meta.kepsek_nip ? ' (NIP ' + escAttr(meta.kepsek_nip) + ')' : '')
            + ' &nbsp;|&nbsp; 💼 <strong>Bendahara:</strong> ' + escAttr(meta.bendahara_nama || '-') + (meta.bendahara_nip ? ' (NIP ' + escAttr(meta.bendahara_nip) + ')' : '')
            + (meta.komite_nama ? (' &nbsp;|&nbsp; 🤝 <strong>Komite:</strong> ' + escAttr(meta.komite_nama)) : '');

        var tb = document.getElementById('rkasPrevTbody');
        tb.innerHTML = '';
        items.forEach(function (it, idx) {
            var tr = document.createElement('tr');
            tr.innerHTML =
                '<td><input type="checkbox" class="chk-prev-item" data-idx="' + idx + '" checked></td>'
                + '<td>#' + escAttr(it.no_urut || (idx + 1)) + '</td>'
                + '<td><strong>' + escAttr(it.kode_kegiatan) + '</strong> <span class="bp-pill info" style="font-size:10px">' + escAttr(it.sumber_dana || '') + '</span><div><small>' + escAttr(it.nama_kegiatan || '') + '</small></div></td>'
                + '<td><small style="font-family:monospace">' + escAttr(it.kode_rekening || '-') + '</small><div><small>' + escAttr(it.nama_rekening || '') + '</small></div></td>'
                + '<td><strong>' + (it.kode_item ? escAttr(it.kode_item + '. ') : '') + escAttr(it.uraian) + '</strong><div><small>' + escAttr(it.jenis_belanja || '') + '</small></div></td>'
                + '<td class="bp-num"><strong>' + fmtRp(it.anggaran) + '</strong></td>';
            tr.querySelector('.chk-prev-item').addEventListener('change', syncRkasPayloadFromCheckboxes);
            tb.appendChild(tr);
        });

        var chkAll = document.getElementById('chkPrevAll');
        if (chkAll) {
            chkAll.checked = true;
            chkAll.onchange = function () {
                document.querySelectorAll('.chk-prev-item').forEach(function (c) { c.checked = chkAll.checked; });
                syncRkasPayloadFromCheckboxes();
            };
        }

        syncRkasPayloadFromCheckboxes();
        rkasPreviewCard.style.display = 'block';
        if (rkasParseStatus) rkasParseStatus.style.display = 'none';
    }

    async function extractPagesViaPdfJs(file, targetWidth) {
        await ensurePdfJsLoaded();
        var tgtW = typeof targetWidth === 'number' ? targetWidth : 935.25;
        pdfjsLib.GlobalWorkerOptions.workerSrc = '/absensi_sd/assets/js/pdf.worker.min.js';
        var ab = await file.arrayBuffer();
        var pdf = await pdfjsLib.getDocument({ data: new Uint8Array(ab) }).promise;
        var pages = [];
        for (var p = 1; p <= pdf.numPages; p++) {
            var page = await pdf.getPage(p);
            var vp = page.getViewport({ scale: 1.0 });
            var xScale = (tgtW > 0 && vp.width > 0 && vp.width >= 700 && Math.abs(vp.width - tgtW) >= 40) ? (tgtW / vp.width) : 1.0;
            var tc = await page.getTextContent();
            var items = [];
            (tc.items || []).forEach(function (it) {
                var s = String(it.str || '').replace(/\s+/g, ' ').trim();
                if (!s) return;
                var tr = pdfjsLib.Util.transform(vp.transform, it.transform);
                var x = Math.round(tr[4] * xScale * 10) / 10;
                var yBottomUp = Math.round((vp.height - tr[5]) * 10) / 10;
                items.push({ x: x, y: yBottomUp, t: s });
            });
            items.sort(function (a, b) {
                if (Math.abs(b.y - a.y) > 2.2) return b.y - a.y;
                return a.x - b.x;
            });
            var rows = [];
            items.forEach(function (it) {
                var placed = false;
                for (var i = 0; i < rows.length; i++) {
                    if (Math.abs(rows[i].y - it.y) <= 2.4) {
                        rows[i].cells.push(it);
                        placed = true;
                        break;
                    }
                }
                if (!placed) rows.push({ y: it.y, cells: [it] });
            });
            pages.push(rows);
        }
        return pages;
    }

    async function extractRkasFromFile(f) {
        var ext = (f.name.split('.').pop() || '').toLowerCase();
        if (ext === 'pdf' || f.type === 'application/pdf') {
            var json = null;
            try {
                await ensurePdfJsLoaded();
                var pages = await extractPagesViaPdfJs(f, 935.25);
                var hasText = pages.some(function (pg) { return Array.isArray(pg) && pg.length > 0; });
                if (hasText) {
                    var fd2 = new FormData();
                    fd2.append('csrf_token', CSRF_TOKEN);
                    fd2.append('parse_mode', 'pages');
                    fd2.append('pages_json', JSON.stringify(pages));
                    var resp2 = await fetch('?ajax=preview_rkas', { method: 'POST', body: fd2 });
                    json = await resp2.json();
                    if (json && json.ok) return json;
                }
            } catch (pdfJsErr) {
                console.warn('PDF.js fallback ke PHP parser:', pdfJsErr);
            }
            var fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('parse_mode', 'pdf');
            fd.append('rkas_file', f);
            var resp = await fetch('?ajax=preview_rkas', { method: 'POST', body: fd });
            var phpJson = await resp.json();
            if (phpJson && phpJson.ok) return phpJson;
            return json || phpJson;
        }
        if (ext === 'xlsx' || ext === 'xls') {
            await ensureXlsxLoaded();
            var ab = await f.arrayBuffer();
            var wb = XLSX.read(new Uint8Array(ab), { type: 'array' });
            var ws = wb.Sheets[wb.SheetNames[0]];
            var rawRows = XLSX.utils.sheet_to_json(ws, { defval: '' });
            var xItems = [];
            rawRows.forEach(function (row, idx) {
                var norm = {};
                Object.keys(row).forEach(function (k) { norm[String(k).trim().toLowerCase()] = row[k]; });
                var ur = String(norm['uraian'] || norm['uraian kegiatan'] || norm['nama barang'] || '').trim();
                var nom = parseInt(String(norm['jumlah'] || norm['anggaran'] || norm['total'] || norm['nominal'] || '0').replace(/[^0-9]/g, ''), 10) || 0;
                var rek = String(norm['kode rekening'] || norm['rekening'] || '').trim();
                var keg = String(norm['kode kegiatan'] || norm['kegiatan'] || '').trim().replace(/\.$/, '');
                if (!ur || nom <= 0 || !rek) return;
                if (!/^\d{3}\./.test(ur) && /^belanja\b/i.test(ur)) return;
                var mKd = ur.match(/^(\d{3})\.\s*(.+)$/);
                xItems.push({
                    no_urut: parseInt(norm['no'] || norm['no. urut'] || (idx + 1), 10) || (idx + 1),
                    sumber_dana: String(norm['sumber dana'] || 'BOSP Reguler').trim(),
                    kode_kegiatan: keg,
                    nama_kegiatan: '',
                    kode_rekening: rek,
                    nama_rekening: '',
                    kode_item: mKd ? mKd[1] : '',
                    uraian: mKd ? mKd[2] : ur,
                    jenis_belanja: rek.indexOf('5.2.') === 0 ? 'Belanja Modal' : 'Belanja Operasi',
                    anggaran: nom
                });
            });
            return xItems.length ? {
                ok: true,
                meta: { tahun: <?= (int)$tahun; ?>, nama_sekolah: <?= json_encode((string)$kop['kop_baris_3']); ?>, sumber_utama: xItems[0].sumber_dana },
                penerimaan: [],
                items: xItems
            } : { ok: false, error: 'Tidak ditemukan baris Kode Rekening + Uraian + Jumlah di file Excel RKAS tersebut.' };
        }
        return { ok: false, error: 'Format file harus .pdf (Kertas Kerja RKAS ARKAS) atau .xlsx/.xls.' };
    }

    async function handleParseRkasFile() {
        if (!rkasFileInp || !rkasFileInp.files || !rkasFileInp.files[0]) {
            alert('Pilih file PDF Kertas Kerja RKAS atau Excel terlebih dahulu.');
            return;
        }
        var f = rkasFileInp.files[0];
        showRkasStatus('⏳ Sedang membaca & mengekstrak struktur tabel RKAS dari <strong>' + escAttr(f.name) + '</strong>...', false);
        try {
            var json = await extractRkasFromFile(f);
            if (!json || !json.ok) {
                showRkasStatus('⚠️ ' + escAttr((json && json.error) || 'Rincian RKAS tidak terbaca dari PDF ini. Pastikan file merupakan PDF Kertas Kerja RKAS asli dari ARKAS.'), true);
                return;
            }
            renderRkasPreview(json);
        } catch (err) {
            showRkasStatus('⚠️ Gagal membaca file RKAS: ' + escAttr(err.message || err), true);
        }
    }

    document.getElementById('btnParseRkas')?.addEventListener('click', handleParseRkasFile);
    rkasFileInp?.addEventListener('change', function () {
        if (this.files && this.files[0]) handleParseRkasFile();
    });
    document.getElementById('btnCancelRkasPreview')?.addEventListener('click', function () {
        if (rkasPreviewCard) rkasPreviewCard.style.display = 'none';
        var hid = document.getElementById('rkasPayloadJson');
        if (hid) hid.value = '';
    });

    var rkasDrop = document.getElementById('rkasDropzone');
    if (rkasDrop && rkasFileInp) {
        rkasDrop.addEventListener('dragover', function (e) { e.preventDefault(); rkasDrop.style.borderColor = '#10b981'; });
        rkasDrop.addEventListener('dragleave', function () { rkasDrop.style.borderColor = ''; });
        rkasDrop.addEventListener('drop', function (e) {
            e.preventDefault();
            rkasDrop.style.borderColor = '';
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) {
                rkasFileInp.files = e.dataTransfer.files;
                handleParseRkasFile();
            }
        });
    }

    /* Filter & Multi-select Toolbar Tabel RKAS */
    function updateRkasBulkBar() {
        var ids = [];
        var sum = 0;
        document.querySelectorAll('.chk-rkas-row:checked').forEach(function (c) {
            ids.push(c.value);
            sum += parseInt(c.getAttribute('data-nom') || '0', 10) || 0;
        });
        var bar = document.getElementById('rkasBulkBar');
        if (!bar) return;
        if (ids.length > 0) {
            bar.style.display = 'flex';
            document.getElementById('rkasSelCount').textContent = ids.length;
            document.getElementById('rkasSelSum').textContent = fmtRp(sum);
            var q = encodeURIComponent(ids.join(','));
            var qsKeep = <?= json_encode($sumberQs); ?>;
            document.getElementById('btnRkasToSpj').href = '?tab=spj&tahun=<?= $tahun; ?>&bulan=<?= $bulan; ?>' + qsKeep + '&from_rkas=' + q;
            document.getElementById('btnRkasToSi').href = '?tab=si&tahun=<?= $tahun; ?>&bulan=<?= $bulan; ?>' + qsKeep + '&from_rkas=' + q;
        } else {
            bar.style.display = 'none';
        }
    }

    function applyRkasTableFilter() {
        var fb = (document.getElementById('rkasFiltBulan')?.value || '').trim();
        var fs = (document.getElementById('rkasFiltSumber')?.value || '').trim();
        var fk = (document.getElementById('rkasFiltKeg')?.value || '').trim();
        var ft = (document.getElementById('rkasFiltStat')?.value || '').trim();
        var fq = (document.getElementById('rkasSearch')?.value || '').trim().toLowerCase();
        var visCnt = 0, visAng = 0, visRel = 0, visSisa = 0;
        document.querySelectorAll('#rkasTable tbody tr[data-sumber]').forEach(function (tr) {
            var ok = (fb === '' || tr.getAttribute('data-bulan') === fb)
                && (!fs || tr.getAttribute('data-sumber') === fs)
                && (!fk || tr.getAttribute('data-keg') === fk)
                && (!ft || tr.getAttribute('data-stat') === ft)
                && (!fq || (tr.getAttribute('data-search') || '').indexOf(fq) !== -1);
            tr.style.display = ok ? '' : 'none';
            if (ok) {
                visCnt++;
                visAng += parseInt(tr.getAttribute('data-ang') || '0', 10) || 0;
                visRel += parseInt(tr.getAttribute('data-rel') || '0', 10) || 0;
                visSisa += parseInt(tr.getAttribute('data-sisa') || '0', 10) || 0;
            }
        });
        var elCnt = document.getElementById('rkasHdrCount');
        var elPag = document.getElementById('rkasHdrPagu');
        var elRel = document.getElementById('rkasHdrRel');
        var elSis = document.getElementById('rkasHdrSisa');
        if (elCnt) elCnt.textContent = visCnt;
        if (elPag) elPag.textContent = fmtRp(visAng);
        if (elRel) elRel.textContent = fmtRp(visRel);
        if (elSis) elSis.textContent = fmtRp(visSisa);
        document.querySelectorAll('#rkasMonthLocker .bp-mfold-card').forEach(function (card) {
            card.classList.toggle('active', fb !== '' && card.getAttribute('data-mcard') === fb);
        });
    }

    ['rkasFiltBulan', 'rkasFiltSumber', 'rkasFiltKeg', 'rkasFiltStat'].forEach(function (id) {
        document.getElementById(id)?.addEventListener('change', applyRkasTableFilter);
    });
    document.getElementById('rkasSearch')?.addEventListener('input', applyRkasTableFilter);
    if (document.getElementById('rkasFiltBulan')?.value || document.getElementById('rkasFiltSumber')?.value) applyRkasTableFilter();

    document.querySelectorAll('.btn-quick-upload-src').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var s = this.getAttribute('data-sumber') || 'AUTO';
            var wrap = document.getElementById('rkasUploadWrap');
            if (wrap) wrap.style.display = 'block';
            if (selImpRkasSumber) {
                selImpRkasSumber.value = s;
                selImpRkasSumber.dataset.userPicked = '1';
                updateImpBulanBadge('Siap upload ' + s);
            }
            document.getElementById('rkasDropzone')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });

    document.querySelectorAll('.btn-mfold-pick').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var b = this.getAttribute('data-bulan') || '';
            var selF = document.getElementById('rkasFiltBulan');
            if (selF) {
                selF.value = (selF.value === b) ? '' : b;
                applyRkasTableFilter();
            }
            document.getElementById('rkasTable')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    document.querySelectorAll('.btn-mfold-upload').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var b = this.getAttribute('data-bulan') || '0';
            var wrap = document.getElementById('rkasUploadWrap');
            if (wrap) wrap.style.display = 'block';
            if (selImpRkasBulan) {
                selImpRkasBulan.value = b;
                selImpRkasBulan.dataset.userPicked = '1';
                updateImpBulanBadge('Siap upload ke slot ini');
            }
            document.getElementById('rkasDropzone')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });

    document.querySelectorAll('.chk-rkas-row').forEach(function (c) {
        c.addEventListener('change', updateRkasBulkBar);
    });
    document.getElementById('chkRkasAll')?.addEventListener('change', function () {
        var v = this.checked;
        document.querySelectorAll('#rkasTable tbody tr[data-sumber]').forEach(function (tr) {
            if (tr.style.display !== 'none') {
                var c = tr.querySelector('.chk-rkas-row');
                if (c) c.checked = v;
            }
        });
        updateRkasBulkBar();
    });
    document.getElementById('btnRkasPickUnfinished')?.addEventListener('click', function () {
        document.querySelectorAll('#rkasTable tbody tr[data-sumber]').forEach(function (tr) {
            var c = tr.querySelector('.chk-rkas-row');
            if (c) c.checked = (tr.style.display !== 'none' && c.getAttribute('data-stat') !== 'selesai');
        });
        updateRkasBulkBar();
    });
    document.getElementById('btnRkasClearSel')?.addEventListener('click', function () {
        document.querySelectorAll('.chk-rkas-row, #chkRkasAll').forEach(function (c) { c.checked = false; });
        updateRkasBulkBar();
    });

    /* === CHECKOUT VA LINTAS REKENING (MODAL TAB RKAS) & UPLOAD INVOICE SIPLAH === */
    var REK_PRESETS = <?= json_encode($rekPresets, JSON_UNESCAPED_UNICODE); ?>;
    function shortenRekName(s) {
        return String(s || '').replace(/^Belanja\s+(?:Alat\/Bahan\s+untuk\s+Kegiatan\s+Kantor[-\s]*|Bahan[-\s]*)/i, '').trim();
    }
    function formatCombinedRkasUraian(picked) {
        if (!picked || !picked.length) return '';
        if (picked.length === 1) {
            return picked[0].uraian + (picked[0].kode_rekening ? (' (' + picked[0].kode_rekening + ')') : '');
        }
        var cats = [];
        var kegs = [];
        picked.forEach(function (it) {
            var c = shortenRekName(it.nama_rekening || '') || it.kode_rekening || it.uraian;
            if (c && cats.indexOf(c) === -1) cats.push(c);
            var k = String(it.kode_kegiatan || '').trim();
            if (k && kegs.indexOf(k) === -1) kegs.push(k);
        });
        var label = cats.length <= 4 ? cats.join(', ') : (cats.slice(0, 4).join(', ') + ', dll');
        return 'Belanja ' + label + ' (' + picked.length + ' item' + (kegs.length === 1 ? (' · Keg. ' + kegs[0]) : '') + ')';
    }

    var coModalBg = document.getElementById('rkasCheckoutModal');
    var coItemsBody = document.getElementById('coItemsTbody');
    var coForm = document.getElementById('formRkasCheckout');
    var coCurrentRows = [];

    function updateCoGroupSummary() {
        var box = document.getElementById('coGroupSummary');
        if (!box || !coItemsBody) return;
        var grpMap = {};
        var total = 0;
        coItemsBody.querySelectorAll('tr').forEach(function (tr, i) {
            var rowObj = coCurrentRows[i];
            if (!rowObj) return;
            var inp = tr.querySelector('.co-nom-inp');
            var nom = Math.max(0, parseInt(inp ? inp.value : 0, 10) || 0);
            total += nom;
            var gk = (rowObj.kode_kegiatan || '-') + '|' + (rowObj.kode_rekening || '-');
            if (!grpMap[gk]) grpMap[gk] = { kr: rowObj.kode_rekening || '-', nr: shortenRekName(rowObj.nama_rekening || '') || rowObj.uraian, cnt: 0, sum: 0 };
            grpMap[gk].cnt++;
            grpMap[gk].sum += nom;
        });
        var gKeys = Object.keys(grpMap);
        box.innerHTML =
            '<strong>Akan dibuat ' + gKeys.length + ' SPJ / BKU terpisah</strong> (per Kode Rekening) + <strong>1 SI VA Total ' + fmtRp(total) + '</strong>'
            + '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px">'
            + gKeys.map(function (k) {
                var g = grpMap[k];
                return '<span class="bp-pill info">' + escAttr(g.kr + ' · ' + g.nr + ' (' + g.cnt + ' item: ' + fmtRp(g.sum) + ')') + '</span>';
            }).join('')
            + '</div>';
    }

    document.getElementById('btnRkasCheckoutMulti')?.addEventListener('click', function () {
        if (!coModalBg || !coItemsBody) return;
        var selIds = {};
        document.querySelectorAll('.chk-rkas-row:checked').forEach(function (c) { selIds[String(c.value)] = true; });
        coCurrentRows = (typeof RKAS_ITEMS !== 'undefined' ? RKAS_ITEMS : []).filter(function (it) { return !!selIds[String(it.id_rkas)]; });
        if (!coCurrentRows.length) { alert('Pilih minimal 1 item RKAS terlebih dahulu.'); return; }
        coItemsBody.innerHTML = '';
        coCurrentRows.forEach(function (it, idx) {
            var nomDef = Math.max(0, (parseInt(it.anggaran || 0, 10) || 0) - (parseInt(it.realisasi || 0, 10) || 0)) || (parseInt(it.anggaran || 0, 10) || 0);
            var tr = document.createElement('tr');
            tr.innerHTML =
                '<td><strong>' + escAttr(it.kode_kegiatan || '-') + '</strong><div><small style="font-family:monospace">' + escAttr(it.kode_rekening || '-') + '</small></div></td>'
                + '<td><strong>' + escAttr(it.uraian) + '</strong><div><small>' + escAttr(it.nama_rekening || '') + ' · ' + escAttr(it.sumber_dana || 'BOSP') + '</small></div></td>'
                + '<td class="bp-num"><input type="number" class="bp-fc co-nom-inp" data-idx="' + idx + '" min="0" value="' + nomDef + '" style="text-align:right;min-height:32px;padding:4px 8px"></td>';
            tr.querySelector('.co-nom-inp').addEventListener('input', updateCoGroupSummary);
            coItemsBody.appendChild(tr);
        });
        updateCoGroupSummary();
        coModalBg.classList.add('open');
    });
    document.getElementById('btnCloseCheckoutModal')?.addEventListener('click', function () { coModalBg?.classList.remove('open'); });
    document.getElementById('btnCancelCoModal')?.addEventListener('click', function () { coModalBg?.classList.remove('open'); });
    coModalBg?.addEventListener('click', function (e) { if (e.target === coModalBg) coModalBg.classList.remove('open'); });
    document.getElementById('btnCoPickBank')?.addEventListener('click', function () {
        openBankPicker(function (acc) {
            document.getElementById('coIdRekanan').value = acc.id_rekanan || 0;
            document.getElementById('coPenNama').value = acc.nama_penerima || '';
            document.getElementById('coNoRek').value = acc.no_rekening || '';
            document.getElementById('coBankNama').value = acc.nama_bank || 'Bank BJB';
            document.getElementById('coJenisTf').value = acc.jenis_transfer || 'VA';
            document.getElementById('coAtasNama').value = acc.atas_nama || '';
            document.getElementById('coPenAlamat').value = acc.alamat || '';
            document.getElementById('coPenHp').value = acc.no_hp || '';
            document.getElementById('coPenNpwp').value = acc.npwp || '';
        });
    });
    coForm?.addEventListener('submit', function (e) {
        var out = [];
        coItemsBody?.querySelectorAll('tr').forEach(function (tr, i) {
            var it = coCurrentRows[i];
            var nom = Math.max(0, parseInt(tr.querySelector('.co-nom-inp')?.value || '0', 10) || 0);
            if (!it || nom <= 0) return;
            out.push({
                nama: it.uraian,
                qty: 1,
                satuan: 'paket',
                harga: nom,
                subtotal: nom,
                id_rkas: parseInt(it.id_rkas || 0, 10) || 0,
                kode_kegiatan: it.kode_kegiatan || '',
                nama_kegiatan: it.nama_kegiatan || '',
                kode_rekening: it.kode_rekening || '',
                nama_rekening: it.nama_rekening || '',
                sumber_dana: it.sumber_dana || 'BOSP Reguler'
            });
        });
        if (!out.length) {
            e.preventDefault();
            alert('Pastikan minimal 1 item memiliki nominal > 0.');
            return;
        }
        document.getElementById('coSplitItemsJson').value = JSON.stringify(out);
    });

    /* TAB UPLOAD INVOICE SIPLAH (MULTI-INVOICE BATCH -> PECAH SPJ + 1 SI) */
    var invFileInp = document.getElementById('invFileInp');
    var invPreviewCard = document.getElementById('invPreviewCard');
    var invParseStatus = document.getElementById('invParseStatus');
    var invBatchContainer = document.getElementById('invBatchContainer');
    var invBatch = [];

    function showInvStatus(html, isErr) {
        if (!invParseStatus) return;
        invParseStatus.className = 'bp-alert ' + (isErr ? 'error' : 'success');
        invParseStatus.innerHTML = html;
        invParseStatus.style.display = 'block';
    }

    function buildInvRkasOptionsHtml(selectedRkasId, matchedKodeRek) {
        var opts = '<option value="">-- Pilih Item RKAS atau Kode Rekening --</option>';
        var rList = (typeof RKAS_ITEMS !== 'undefined' && Array.isArray(RKAS_ITEMS)) ? RKAS_ITEMS : [];
        var pickedVal = '';
        if (rList.length) {
            var groups = {};
            var order = [];
            rList.forEach(function (rk, idx) {
                var bLbl = rkasBulanLabel(rk.bulan || 0, false);
                var kk = (rk.kode_kegiatan || '').trim() || 'Umum';
                var nk = (rk.nama_kegiatan || '').trim();
                var gLbl = '[' + bLbl + '] ' + kk + (nk ? (' — ' + nk.slice(0, 44)) : '');
                if (!groups[gLbl]) {
                    groups[gLbl] = [];
                    order.push(gLbl);
                }
                groups[gLbl].push({ rk: rk, idx: idx });
            });
            order.forEach(function (gLbl) {
                opts += '<optgroup label="' + escAttr('📅 ' + gLbl) + '">';
                groups[gLbl].forEach(function (entry) {
                    var rk = entry.rk;
                    var val = 'rk:' + entry.idx;
                    if (!pickedVal && ((selectedRkasId > 0 && parseInt(rk.id_rkas || 0, 10) === selectedRkasId) || (matchedKodeRek && rk.kode_rekening === matchedKodeRek && !selectedRkasId))) {
                        pickedVal = val;
                    }
                    var ang = parseInt(rk.anggaran || 0, 10) || 0;
                    var sisa = Math.max(0, ang - (parseInt(rk.realisasi || 0, 10) || 0));
                    var nomTxt = (sisa > 0 && sisa < ang) ? ('Sisa ' + fmtRp(sisa) + ' / ' + fmtRp(ang)) : fmtRp(ang);
                    var bShort = rkasBulanLabel(rk.bulan || 0, true);
                    var label = '[' + bShort + '] ' + (rk.kode_rekening || '') + ' — ' + rk.uraian + ' (' + nomTxt + ')';
                    opts += '<option value="' + escAttr(val) + '"' + (val === pickedVal ? ' selected' : '') + '>' + escAttr(label) + '</option>';
                });
                opts += '</optgroup>';
            });
        }
        if (REK_PRESETS && REK_PRESETS.length) {
            opts += '<optgroup label="Preset Kode Rekening Belanja">';
            REK_PRESETS.forEach(function (line, rIdx) {
                var parts = String(line).split('—');
                var kr = (parts[0] || '').trim();
                var val = 'pr:' + rIdx;
                if (!pickedVal && matchedKodeRek && kr === matchedKodeRek) pickedVal = val;
                opts += '<option value="' + escAttr(val) + '"' + (val === pickedVal ? ' selected' : '') + '>' + escAttr(line) + '</option>';
            });
            opts += '</optgroup>';
        }
        return opts;
    }

    function resolveSelectionMeta(selVal, fallbackItem, defaultTahap) {
        var rList = (typeof RKAS_ITEMS !== 'undefined' && Array.isArray(RKAS_ITEMS)) ? RKAS_ITEMS : [];
        if (selVal && selVal.indexOf('rk:') === 0) {
            var rk = rList[parseInt(selVal.slice(3), 10)];
            if (rk) {
                return {
                    id_rkas: parseInt(rk.id_rkas || 0, 10) || 0,
                    kode_kegiatan: rk.kode_kegiatan || '',
                    nama_kegiatan: rk.nama_kegiatan || '',
                    kode_rekening: rk.kode_rekening || '',
                    nama_rekening: rk.nama_rekening || '',
                    sumber_dana: rk.sumber_dana || defaultTahap || 'BOSP Reguler'
                };
            }
        } else if (selVal && selVal.indexOf('pr:') === 0) {
            var line = REK_PRESETS[parseInt(selVal.slice(3), 10)] || '';
            var parts = String(line).split('—');
            return {
                id_rkas: 0,
                kode_kegiatan: fallbackItem.kode_kegiatan || '',
                nama_kegiatan: fallbackItem.nama_kegiatan || '',
                kode_rekening: (parts[0] || '').trim(),
                nama_rekening: parts.slice(1).join('—').trim(),
                sumber_dana: defaultTahap || 'BOSP Reguler'
            };
        }
        return {
            id_rkas: parseInt(fallbackItem.id_rkas || 0, 10) || 0,
            kode_kegiatan: fallbackItem.kode_kegiatan || '',
            nama_kegiatan: fallbackItem.nama_kegiatan || '',
            kode_rekening: fallbackItem.kode_rekening || '',
            nama_rekening: fallbackItem.nama_rekening || '',
            sumber_dana: fallbackItem.sumber_dana || defaultTahap || 'BOSP Reguler'
        };
    }

    function defaultKetSiFromItems(items) {
        return (items || []).map(function (it) {
            var q = parseFloat(it.qty || 1);
            var qStr = Number.isInteger(q) ? String(q) : q.toFixed(2).replace(/\.?0+$/, '');
            return (it.nama || '') + ' ' + qStr + ' ' + (it.satuan || 'pcs');
        }).join(', ');
    }

    function updateInvGroupPreview() {
        var box = document.getElementById('invGroupPreview');
        if (!box || !invBatchContainer) return;
        var spjCount = 0;
        var grandTotal = 0;
        var vaLines = [];
        var unmapped = 0;

        invBatchContainer.querySelectorAll('.inv-card-blk').forEach(function (card) {
            var bIdx = parseInt(card.getAttribute('data-bidx'), 10);
            var invObj = invBatch[bIdx];
            if (!invObj) return;
            var grpMap = {};
            var invSum = 0;
            card.querySelectorAll('tr[data-item-idx]').forEach(function (tr) {
                var iIdx = parseInt(tr.getAttribute('data-item-idx'), 10);
                var it = invObj.items[iIdx];
                if (!it) return;
                var sel = tr.querySelector('.inv-rkas-sel');
                var meta = resolveSelectionMeta(sel ? sel.value : '', it, card.querySelector('.inv-tahap')?.value || 'BOSP Reguler');
                var sub = parseInt(it.subtotal || 0, 10) || 0;
                invSum += sub;
                if (!meta.kode_rekening) unmapped++;
                var gk = (meta.kode_kegiatan || '-') + '|' + (meta.kode_rekening || 'UMUM');
                grpMap[gk] = true;
            });
            var cardSpj = Object.keys(grpMap).length;
            spjCount += cardSpj;
            grandTotal += invSum;
            var vaNo = card.querySelector('.inv-rek')?.value.trim() || '-';
            var pen = card.querySelector('.inv-nama')?.value.trim() || 'Penyedia';
            var subEl = card.querySelector('.inv-card-sum');
            if (subEl) subEl.textContent = fmtRp(invSum) + ' (' + cardSpj + ' SPJ)';
            vaLines.push({ va: vaNo, pen: pen, sum: invSum, spj: cardSpj });
        });

        document.getElementById('invPrevTitle').textContent = 'Daftar ' + vaLines.length + ' Invoice SIPLah Siap Proses';
        document.getElementById('invPrevBadge').innerHTML = '<span class="bp-pill ok">' + vaLines.length + ' Invoice · ' + spjCount + ' SPJ Rekening · Total ' + fmtRp(grandTotal) + '</span>';

        box.innerHTML =
            '<div>Ringkasan Batch: Dari <strong>' + vaLines.length + ' Invoice</strong> akan dibuat <strong>' + spjCount + ' dokumen SPJ / Kwitansi A2 terpisah</strong> (per Invoice &amp; Kode Rekening) + <strong>1 Standing Instruction</strong> berisi <strong>' + vaLines.length + ' baris VA</strong> senilai total <strong>' + fmtRp(grandTotal) + '</strong>'
            + (unmapped > 0 ? ' · <span style="color:#d97706">⚠️ ' + unmapped + ' barang belum dipasangkan ke RKAS</span>' : '')
            + '</div>'
            + '<div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px">'
            + vaLines.map(function (v, idx) {
                return '<span class="bp-pill info">#' + (idx + 1) + ' VA ' + escAttr(v.va) + ' · ' + escAttr(v.pen) + ' (' + fmtRp(v.sum) + ' → ' + v.spj + ' SPJ)</span>';
            }).join('')
            + '</div>';
    }

    function renderInvoiceBatch() {
        if (!invBatchContainer || !invPreviewCard) return;
        if (!invBatch.length) {
            invPreviewCard.style.display = 'none';
            invBatchContainer.innerHTML = '';
            return;
        }
        invBatchContainer.innerHTML = '';
        invBatch.forEach(function (invObj, bIdx) {
            var meta = invObj.meta || {};
            var items = invObj.items || [];
            var firstSrc = (items.find(function (x) { return !!x.sumber_dana; }) || {}).sumber_dana || 'BOSP Reguler';
            var gt = parseInt(meta.grand_total || 0, 10) || items.reduce(function (a, b) { return a + (parseInt(b.subtotal || 0, 10) || 0); }, 0);
            var ketDefault = meta.ket_si || defaultKetSiFromItems(items);

            var card = document.createElement('div');
            card.className = 'inv-card-blk';
            card.setAttribute('data-bidx', String(bIdx));
            card.style.cssText = 'padding:14px;border:1px solid var(--play-row-border,#cbd5e1);border-radius:14px;background:var(--play-input-bg,rgba(255,255,255,.72))';
            card.innerHTML =
                '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px">'
                + '  <div><strong>🧾 Invoice #' + (bIdx + 1) + ' · ' + escAttr(invObj.fileName || meta.nomor_invoice || 'SIPLah PDF') + '</strong>'
                + '  <span class="bp-pill ' + (meta.id_rekanan > 0 ? 'ok' : 'warn') + '" style="margin-left:6px;font-size:10.5px">' + (meta.id_rekanan > 0 ? '✓ VA Terdaftar' : 'VA Baru') + '</span>'
                + '  <span class="inv-card-sum" style="margin-left:8px;font-weight:800;color:#2563eb">' + fmtRp(gt) + '</span></div>'
                + '  <div style="display:flex;gap:6px"><button type="button" class="bp-btn muted sm inv-pick-bank">🏦 List Akun Bank</button><button type="button" class="bp-btn danger sm inv-del-card">✕ Hapus Invoice</button></div>'
                + '</div>'
                + '<div class="bp-row3" style="margin-bottom:6px">'
                + '  <div class="bp-field"><label>Penyedia / Toko</label><input class="bp-fc inv-nama" value="' + escAttr(meta.penyedia_nama || '') + '"></div>'
                + '  <div class="bp-field"><label>No. Invoice</label><input class="bp-fc inv-no" value="' + escAttr(meta.nomor_invoice || '') + '"></div>'
                + '  <div class="bp-field"><label>Tanggal</label><input class="bp-fc inv-tgl" type="date" value="' + escAttr(meta.tanggal || '<?= date('Y-m-d'); ?>') + '"></div>'
                + '</div>'
                + '<div class="bp-row3" style="margin-bottom:6px">'
                + '  <div class="bp-field"><label>No. Rekening / VA</label><input class="bp-fc inv-rek" style="font-family:monospace;font-weight:700" value="' + escAttr(meta.va_nomor || '') + '"></div>'
                + '  <div class="bp-field"><label>Bank &amp; Jenis</label><div style="display:grid;grid-template-columns:1.1fr 0.9fr;gap:6px"><input class="bp-fc inv-bank" value="' + escAttr(meta.bank_nama || 'Bank BJB') + '"><select class="bp-fc inv-jns"><option value="VA"' + (meta.jenis_transfer === 'VA' ? ' selected' : '') + '>VA</option><option value="Rekening Bank"' + (meta.jenis_transfer !== 'VA' ? ' selected' : '') + '>Rekening Bank</option></select></div></div>'
                + '  <div class="bp-field"><label>Nama di Lampiran SI (a.n.) &amp; Sumber</label><div style="display:grid;grid-template-columns:1fr 1fr;gap:6px"><input class="bp-fc inv-atas" value="' + escAttr(meta.atas_nama || '') + '" placeholder="a.n. Rekening"><input class="bp-fc inv-tahap" value="' + escAttr(meta.tahap || firstSrc) + '" placeholder="Sumber dana"></div></div>'
                + '</div>'
                + '<div class="bp-field" style="margin-bottom:8px"><label>Keterangan Gabungan di Tabel Lampiran SI (Kolom Ket.)</label><input class="bp-fc inv-ketsi" value="' + escAttr(ketDefault) + '"></div>'
                + '<div class="bp-tbl-wrap"><table class="bp-tbl" style="font-size:12px"><thead><tr><th style="width:32px">No</th><th>Barang / Jasa Invoice</th><th style="width:105px">Qty &amp; Harga</th><th class="bp-num" style="width:100px">Subtotal</th><th style="min-width:260px">Pasangkan ke Item RKAS / Kode Rekening</th><th style="width:38px">✕</th></tr></thead><tbody class="inv-items-tb"></tbody></table></div>';

            var tb = card.querySelector('.inv-items-tb');
            var rList = (typeof RKAS_ITEMS !== 'undefined' && Array.isArray(RKAS_ITEMS)) ? RKAS_ITEMS : [];
            items.forEach(function (it, iIdx) {
                var matched = parseInt(it.match_score || 0, 10) > 0;
                var exactRkIdx = rList.findIndex(function (rk) {
                    return (it.id_rkas && parseInt(rk.id_rkas || 0, 10) === parseInt(it.id_rkas, 10))
                        || (it.kode_rekening && rk.kode_rekening === it.kode_rekening && rk.uraian === it.uraian_rkas);
                });
                var tr = document.createElement('tr');
                tr.setAttribute('data-item-idx', String(iIdx));
                tr.innerHTML =
                    '<td>#' + escAttr(it.no || (iIdx + 1)) + '</td>'
                    + '<td><strong>' + escAttr(it.nama) + '</strong>' + (matched ? ' <div><span class="bp-pill ok" style="font-size:10px">✓ [' + escAttr(it.bulan_rkas_label || rkasBulanLabel(0, true)) + '] ' + escAttr(it.uraian_rkas || it.nama_rekening) + '</span></div>' : ' <div><span class="bp-pill warn" style="font-size:10px">Pilih Kode Rekening</span></div>') + '</td>'
                    + '<td>' + escAttr(it.qty) + ' × ' + fmtRp(it.harga) + '</td>'
                    + '<td class="bp-num"><strong>' + fmtRp(it.subtotal) + '</strong></td>'
                    + '<td><select class="bp-fc inv-rkas-sel" style="min-height:30px;font-size:11.5px">' + buildInvRkasOptionsHtml(it.id_rkas || 0, it.kode_rekening || '') + '</select></td>'
                    + '<td><button type="button" class="bp-btn danger sm inv-del-item">✕</button></td>';
                var sel = tr.querySelector('.inv-rkas-sel');
                if (exactRkIdx >= 0) sel.value = 'rk:' + exactRkIdx;
                sel.addEventListener('change', updateInvGroupPreview);
                tr.querySelector('.inv-del-item').addEventListener('click', function () {
                    tr.remove();
                    updateInvGroupPreview();
                });
                tb.appendChild(tr);
            });

            card.querySelector('.inv-del-card').addEventListener('click', function () {
                invBatch.splice(bIdx, 1);
                renderInvoiceBatch();
            });
            card.querySelector('.inv-pick-bank').addEventListener('click', function () {
                openBankPicker(function (acc) {
                    meta.id_rekanan = acc.id_rekanan || 0;
                    meta.penyedia_alamat = acc.alamat || '';
                    meta.penyedia_hp = acc.no_hp || '';
                    meta.penyedia_npwp = acc.npwp || '';
                    card.querySelector('.inv-nama').value = acc.nama_penerima || '';
                    card.querySelector('.inv-rek').value = acc.no_rekening || '';
                    card.querySelector('.inv-bank').value = acc.nama_bank || 'Bank BJB';
                    card.querySelector('.inv-jns').value = acc.jenis_transfer || 'VA';
                    card.querySelector('.inv-atas').value = acc.atas_nama || '';
                    updateInvGroupPreview();
                });
            });
            ['.inv-rek', '.inv-nama'].forEach(function (cls) {
                card.querySelector(cls)?.addEventListener('input', updateInvGroupPreview);
            });

            invBatchContainer.appendChild(card);
        });
        updateInvGroupPreview();
        invPreviewCard.style.display = 'block';
    }

    async function extractInvoiceFromFile(f) {
        var fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        fd.append('parse_mode', 'pdf');
        fd.append('invoice_file', f);
        var resp = await fetch('?ajax=preview_invoice&tahun=<?= $tahun; ?>', { method: 'POST', body: fd });
        var json = await resp.json();
        if (!json || !json.ok) {
            var pages = await extractPagesViaPdfJs(f, 0);
            var fd2 = new FormData();
            fd2.append('csrf_token', CSRF_TOKEN);
            fd2.append('parse_mode', 'pages');
            fd2.append('pages_json', JSON.stringify(pages));
            var resp2 = await fetch('?ajax=preview_invoice&tahun=<?= $tahun; ?>', { method: 'POST', body: fd2 });
            json = await resp2.json();
        }
        return json;
    }

    async function handleParseInvoiceFiles(fileList) {
        var files = Array.prototype.slice.call(fileList || (invFileInp ? invFileInp.files : []) || []);
        if (!files.length) {
            alert('Pilih minimal 1 file PDF Invoice SIPLah terlebih dahulu.');
            return;
        }
        showInvStatus('⏳ Membaca ' + files.length + ' file PDF Invoice SIPLah &amp; mencocokkan item ke RKAS...', false);
        var added = 0;
        var errs = [];
        for (var i = 0; i < files.length; i++) {
            var f = files[i];
            try {
                var json = await extractInvoiceFromFile(f);
                if (!json || !json.ok) {
                    errs.push(f.name + ': ' + ((json && json.error) || 'Tabel barang tidak terbaca'));
                    continue;
                }
                var m = json.meta || {};
                var dup = invBatch.some(function (b) {
                    return (m.nomor_invoice && b.meta && b.meta.nomor_invoice === m.nomor_invoice) || (m.va_nomor && b.meta && b.meta.va_nomor === m.va_nomor && b.fileName === f.name);
                });
                if (!dup) {
                    invBatch.push({ fileName: f.name, engine: json.engine || 'php', meta: m, items: json.items || [] });
                    added++;
                }
            } catch (err) {
                errs.push(f.name + ': ' + (err.message || err));
            }
        }
        renderInvoiceBatch();
        if (errs.length) {
            showInvStatus('✓ Ditambahkan ' + added + ' invoice. Kendala pada: ' + escAttr(errs.join(' | ')), true);
        } else if (invParseStatus) {
            invParseStatus.style.display = 'none';
        }
        if (invFileInp) invFileInp.value = '';
    }
    document.getElementById('btnParseInvoice')?.addEventListener('click', function () { handleParseInvoiceFiles(); });
    invFileInp?.addEventListener('change', function () { if (this.files && this.files.length) handleParseInvoiceFiles(this.files); });
    document.getElementById('btnClearInvBatch')?.addEventListener('click', function () {
        invBatch = [];
        renderInvoiceBatch();
    });
    document.getElementById('formInvCheckout')?.addEventListener('submit', function (e) {
        var batchOut = [];
        invBatchContainer?.querySelectorAll('.inv-card-blk').forEach(function (card) {
            var bIdx = parseInt(card.getAttribute('data-bidx'), 10);
            var invObj = invBatch[bIdx];
            if (!invObj) return;
            var meta = invObj.meta || {};
            var tahapVal = card.querySelector('.inv-tahap')?.value.trim() || 'BOSP Reguler';
            var itemsOut = [];
            card.querySelectorAll('tr[data-item-idx]').forEach(function (tr) {
                var iIdx = parseInt(tr.getAttribute('data-item-idx'), 10);
                var it = invObj.items[iIdx];
                if (!it) return;
                var sel = tr.querySelector('.inv-rkas-sel');
                var rkMeta = resolveSelectionMeta(sel ? sel.value : '', it, tahapVal);
                itemsOut.push({
                    nama: it.nama,
                    qty: it.qty || 1,
                    satuan: it.satuan || 'pcs',
                    harga: it.harga || 0,
                    subtotal: it.subtotal || 0,
                    id_rkas: rkMeta.id_rkas || 0,
                    kode_kegiatan: rkMeta.kode_kegiatan || '',
                    nama_kegiatan: rkMeta.nama_kegiatan || '',
                    kode_rekening: rkMeta.kode_rekening || '',
                    nama_rekening: rkMeta.nama_rekening || '',
                    sumber_dana: rkMeta.sumber_dana || tahapVal
                });
            });
            if (!itemsOut.length) return;
            batchOut.push({
                id_rekanan: parseInt(meta.id_rekanan || 0, 10) || 0,
                penerima_nama: card.querySelector('.inv-nama')?.value.trim() || '',
                penerima_alamat: meta.penyedia_alamat || '',
                penerima_hp: meta.penyedia_hp || '',
                penerima_npwp: meta.penyedia_npwp || '',
                no_invoice: card.querySelector('.inv-no')?.value.trim() || '',
                tanggal: card.querySelector('.inv-tgl')?.value.trim() || '<?= date('Y-m-d'); ?>',
                no_rekening: card.querySelector('.inv-rek')?.value.trim() || '',
                nama_bank: card.querySelector('.inv-bank')?.value.trim() || 'Bank BJB',
                jenis_transfer: card.querySelector('.inv-jns')?.value.trim() || 'VA',
                atas_nama: card.querySelector('.inv-atas')?.value.trim() || '',
                tahap: tahapVal,
                ppn_info: parseInt(meta.ppn_info || 0, 10) || 0,
                pph22_info: parseInt(meta.pph22_info || 0, 10) || 0,
                ket_si: card.querySelector('.inv-ketsi')?.value.trim() || '',
                items: itemsOut
            });
        });
        if (!batchOut.length) {
            e.preventDefault();
            alert('Upload minimal 1 file PDF Invoice SIPLah ke daftar batch terlebih dahulu.');
            return;
        }
        document.getElementById('invBatchJson').value = JSON.stringify(batchOut);
    });
    var invDrop = document.getElementById('invDropzone');
    if (invDrop && invFileInp) {
        invDrop.addEventListener('dragover', function (e) { e.preventDefault(); invDrop.style.borderColor = '#10b981'; });
        invDrop.addEventListener('dragleave', function () { invDrop.style.borderColor = ''; });
        invDrop.addEventListener('drop', function (e) {
            e.preventDefault();
            invDrop.style.borderColor = '';
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                handleParseInvoiceFiles(e.dataTransfer.files);
            }
        });
    }

    /* === MODAL & PICKER LIST AKUN BANK (SINGLE & MULTI-PILIH + TAMBAH CEPAT) === */
    var BANK_ACCOUNTS = <?= json_encode($rekananList, JSON_UNESCAPED_UNICODE); ?>;
    var bankModalBg = document.getElementById('bankPickerModal');
    var bankModalBody = document.getElementById('modalBankTbody');
    var bankModalSearch = document.getElementById('modalBankSearch');
    var bankModalFilter = document.getElementById('modalBankFilterJenis');
    var bankModalFooter = document.getElementById('modalBankFooter');
    var thBankChkAll = document.getElementById('thBankChkAll');
    var thBankPickCol = document.getElementById('thBankPickCol');
    var bankModalSub = document.getElementById('bankPickerSub');
    var bankModalCallback = null;
    var bankModalMulti = false;
    var bankSelectedMap = {};

    function updateBankModalFooter() {
        if (!bankModalFooter) return;
        var keys = Object.keys(bankSelectedMap).filter(function (k) { return !!bankSelectedMap[k]; });
        if (bankModalMulti && keys.length > 0) {
            bankModalFooter.style.display = 'flex';
            var elCnt = document.getElementById('modalBankSelCnt');
            if (elCnt) elCnt.textContent = keys.length;
        } else if (bankModalMulti) {
            bankModalFooter.style.display = 'flex';
            var elCnt2 = document.getElementById('modalBankSelCnt');
            if (elCnt2) elCnt2.textContent = '0';
        } else {
            bankModalFooter.style.display = 'none';
        }
        var btnMulti = document.getElementById('btnModalBankAddMulti');
        if (btnMulti) {
            btnMulti.disabled = keys.length === 0;
            btnMulti.textContent = keys.length > 0
                ? ('✅ Tambahkan ' + keys.length + ' Akun ke SI')
                : '✅ Centang Akun di Atas';
        }
    }

    function renderBankModalRows() {
        if (!bankModalBody) return;
        var q = (bankModalSearch?.value || '').trim().toLowerCase();
        var fj = (bankModalFilter?.value || '').trim();
        bankModalBody.innerHTML = '';
        if (thBankChkAll) thBankChkAll.style.display = bankModalMulti ? '' : 'none';
        if (thBankPickCol) thBankPickCol.style.display = bankModalMulti ? 'none' : '';
        var chkAll = document.getElementById('chkModalBankAll');
        if (chkAll) chkAll.checked = false;
        var shown = 0;
        BANK_ACCOUNTS.forEach(function (acc, idx) {
            var jns = acc.jenis_transfer || 'Rekening Bank';
            if (fj && jns !== fj) return;
            var hay = [acc.nama_penerima, acc.alamat, acc.no_hp, acc.no_rekening, acc.nama_bank, acc.atas_nama, jns].join(' ').toLowerCase();
            if (q && hay.indexOf(q) === -1) return;
            shown++;
            var isVa = jns === 'VA';
            var accKey = String(acc.id_rekanan || ('idx_' + idx));
            var tr = document.createElement('tr');
            tr.style.cursor = 'pointer';
            var rowHtml = '';
            if (bankModalMulti) {
                rowHtml += '<td><input type="checkbox" class="chk-mbank" data-key="' + escAttr(accKey) + '" data-idx="' + idx + '"' + (bankSelectedMap[accKey] ? ' checked' : '') + '></td>';
            }
            rowHtml += '<td><strong>' + escAttr(acc.nama_penerima) + '</strong><div><small style="opacity:.75">' + escAttr(acc.alamat || '') + (acc.no_hp ? ' · ' + escAttr(acc.no_hp) : '') + '</small></div></td>'
                + '<td><span class="bp-pill ' + (isVa ? 'va' : 'rek') + '">' + escAttr(jns) + '</span></td>'
                + '<td>' + (acc.no_rekening ? '<span class="bp-rek-chip">' + escAttr(acc.no_rekening) + '</span>' : '<small style="opacity:.6">Kosong</small>') + '</td>'
                + '<td><div>' + escAttr(acc.nama_bank || '-') + '</div><small>' + escAttr(acc.atas_nama || '-') + '</small></td>';
            if (!bankModalMulti) {
                rowHtml += '<td><button type="button" class="bp-btn save sm btn-pick-acc">Pilih ✓</button></td>';
            }
            tr.innerHTML = rowHtml;
            if (bankModalMulti) {
                var cbEl = tr.querySelector('.chk-mbank');
                cbEl?.addEventListener('click', function (ev) { ev.stopPropagation(); });
                cbEl?.addEventListener('change', function () {
                    if (this.checked) bankSelectedMap[accKey] = acc;
                    else delete bankSelectedMap[accKey];
                    updateBankModalFooter();
                });
                tr.addEventListener('click', function () {
                    if (!cbEl) return;
                    cbEl.checked = !cbEl.checked;
                    if (cbEl.checked) bankSelectedMap[accKey] = acc;
                    else delete bankSelectedMap[accKey];
                    updateBankModalFooter();
                });
            } else {
                tr.addEventListener('click', function () {
                    if (typeof bankModalCallback === 'function') bankModalCallback(acc);
                    bankModalBg.classList.remove('open');
                });
            }
            bankModalBody.appendChild(tr);
        });
        if (!shown) {
            bankModalBody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:20px;opacity:.7">Tidak ada akun bank yang cocok dengan pencarian. Klik <strong>➕ Akun Baru</strong> di kanan atas untuk menambah.</td></tr>';
        }
        updateBankModalFooter();
    }

    function openBankPicker(cb, opts) {
        bankModalCallback = cb;
        bankModalMulti = !!(opts && opts.multi);
        bankSelectedMap = {};
        if (bankModalSub) {
            bankModalSub.textContent = bankModalMulti
                ? 'Centang beberapa toko / guru / penyedia sekaligus lalu klik Tambahkan ke SI, atau klik ➕ Akun Baru.'
                : 'Klik baris akun bank untuk otomatis mengisi kolom Nama, Bank, No. Rekening / VA & Atas Nama.';
        }
        if (!bankModalBg) return;
        renderBankModalRows();
        bankModalBg.classList.add('open');
        setTimeout(function () { bankModalSearch?.focus(); }, 60);
    }

    document.getElementById('btnCloseBankModal')?.addEventListener('click', function () { bankModalBg?.classList.remove('open'); });
    bankModalBg?.addEventListener('click', function (e) { if (e.target === bankModalBg) bankModalBg.classList.remove('open'); });
    bankModalSearch?.addEventListener('input', renderBankModalRows);
    bankModalFilter?.addEventListener('change', renderBankModalRows);
    document.getElementById('chkModalBankAll')?.addEventListener('change', function () {
        var v = this.checked;
        bankModalBody?.querySelectorAll('.chk-mbank').forEach(function (c) {
            c.checked = v;
            var idx = parseInt(c.getAttribute('data-idx'), 10);
            var key = c.getAttribute('data-key') || '';
            if (!isNaN(idx) && BANK_ACCOUNTS[idx] && key) {
                if (v) bankSelectedMap[key] = BANK_ACCOUNTS[idx];
                else delete bankSelectedMap[key];
            }
        });
        updateBankModalFooter();
    });
    document.getElementById('btnModalBankClear')?.addEventListener('click', function () {
        bankSelectedMap = {};
        renderBankModalRows();
    });
    document.getElementById('btnModalBankAddMulti')?.addEventListener('click', function () {
        var picked = Object.keys(bankSelectedMap).map(function (k) { return bankSelectedMap[k]; }).filter(Boolean);
        if (!picked.length) return;
        if (typeof bankModalCallback === 'function') bankModalCallback(picked);
        bankModalBg?.classList.remove('open');
    });

    var qaBox = document.getElementById('quickAddBankBox');
    var qaMsg = document.getElementById('quickAddBankMsg');
    document.getElementById('btnToggleQuickAddBank')?.addEventListener('click', function () {
        if (!qaBox) return;
        var open = qaBox.style.display === 'none' || qaBox.style.display === '';
        qaBox.style.display = open ? 'block' : 'none';
        if (open) setTimeout(function () { document.getElementById('qaBankNama')?.focus(); }, 40);
    });
    document.getElementById('btnCancelQuickAddBank')?.addEventListener('click', function () {
        if (qaBox) qaBox.style.display = 'none';
    });
    document.getElementById('qaBankRek')?.addEventListener('input', function () {
        var selJ = document.getElementById('qaBankJenis');
        if (selJ && this.value.trim().indexOf('1845') === 0) selJ.value = 'VA';
    });
    document.getElementById('btnSaveQuickAddBank')?.addEventListener('click', async function () {
        var nm = (document.getElementById('qaBankNama')?.value || '').trim();
        var rk = (document.getElementById('qaBankRek')?.value || '').trim();
        var bk = (document.getElementById('qaBankName')?.value || '').trim();
        var jns = (document.getElementById('qaBankJenis')?.value || 'Rekening Bank').trim();
        var ats = (document.getElementById('qaBankAtas')?.value || '').trim();
        var kat = (document.getElementById('qaBankKat')?.value || 'toko').trim();
        if (!nm) {
            if (qaMsg) { qaMsg.style.display = 'block'; qaMsg.innerHTML = '<span style="color:#dc2626;font-weight:700">⚠️ Nama Penerima / Toko wajib diisi.</span>'; }
            return;
        }
        var btn = this;
        btn.disabled = true;
        try {
            var fd = new FormData();
            fd.append('csrf_token', CSRF_TOKEN);
            fd.append('nama_penerima', nm);
            fd.append('no_rekening', rk);
            fd.append('nama_bank', bk);
            fd.append('jenis_transfer', jns);
            fd.append('atas_nama', ats);
            fd.append('kategori', kat);
            var res = await fetch('index.php?ajax=quick_add_rekanan', { method: 'POST', body: fd, credentials: 'same-origin' });
            var data = await res.json();
            if (!data || !data.ok || !data.account) {
                if (qaMsg) { qaMsg.style.display = 'block'; qaMsg.innerHTML = '<span style="color:#dc2626;font-weight:700">⚠️ ' + escAttr((data && data.error) || 'Gagal menyimpan.') + '</span>'; }
                return;
            }
            BANK_ACCOUNTS.unshift(data.account);
            ['qaBankNama', 'qaBankRek', 'qaBankAtas'].forEach(function (id) { var el = document.getElementById(id); if (el) el.value = ''; });
            if (qaMsg) { qaMsg.style.display = 'block'; qaMsg.innerHTML = '<span style="color:#047857;font-weight:700">✓ Akun "' + escAttr(data.account.nama_penerima) + '" tersimpan ke List Akun Bank!</span>'; }
            if (bankModalMulti) {
                bankSelectedMap[String(data.account.id_rekanan)] = data.account;
                renderBankModalRows();
            } else {
                if (qaBox) qaBox.style.display = 'none';
                if (typeof bankModalCallback === 'function') bankModalCallback(data.account);
                bankModalBg?.classList.remove('open');
            }
        } catch (err) {
            if (qaMsg) { qaMsg.style.display = 'block'; qaMsg.innerHTML = '<span style="color:#dc2626;font-weight:700">⚠️ Koneksi gagal: ' + escAttr(err.message || err) + '</span>'; }
        } finally {
            btn.disabled = false;
        }
    });

    /* === MODAL PILIH URAIAN & NOMINAL DARI RKAS / PDF ARKAS === */
    var RKAS_ITEMS = <?= json_encode($rkasList, JSON_UNESCAPED_UNICODE); ?>;
    var RKAS_SI_USED = <?= json_encode($rkasSiUsedModalMap, JSON_FORCE_OBJECT); ?>;
    var RKAS_BASE_MAP = {};
    RKAS_ITEMS.forEach(function (it) {
        if (it && parseInt(it.id_rkas || 0, 10) > 0) RKAS_BASE_MAP[String(it.id_rkas)] = it;
    });
    var TOP_SUMBER_FILTER = <?= json_encode($sumber !== 'Semua' ? $sumber : ''); ?>;
    var rkasModalBg = document.getElementById('rkasPickerModal');
    var rkasModalBody = document.getElementById('modalRkasTbody');
    var rkasModalSearch = document.getElementById('modalRkasSearch');
    var rkasModalFilterSumber = document.getElementById('modalRkasFilterSumber');
    var rkasModalFilterBulan = document.getElementById('modalRkasFilterBulan');
    var rkasModalFilterKeg = document.getElementById('modalRkasFilterKeg');
    var rkasModalStatus = document.getElementById('modalRkasStatus');
    var rkasModalFooter = document.getElementById('modalRkasFooter');
    var rkasModalMode = 'fill_row'; // 'fill_row' | 'add_rows' | 'spj'
    var rkasModalCallback = null;
    var rkasModalExcludeRow = null;

    function getSiDraftRkasUsageMap(excludeRow) {
        var map = {};
        var wrap = document.getElementById('siRowsWrap');
        if (!wrap) return map;
        wrap.querySelectorAll('.si-row-item').forEach(function (row) {
            if (excludeRow && row === excludeRow) return;
            var raw = row.querySelector('.si-rkas-links')?.value || '[]';
            try {
                var arr = JSON.parse(raw);
                if (!Array.isArray(arr)) return;
                arr.forEach(function (lk) {
                    var rid = parseInt(lk.id_rkas || 0, 10) || 0;
                    var nom = Math.max(0, parseInt(lk.nominal || 0, 10) || 0);
                    if (rid > 0 && nom > 0) map[String(rid)] = (map[String(rid)] || 0) + nom;
                });
            } catch (_e) {}
        });
        return map;
    }

    function getLiveRkasUsage(it, excludeRow, extraUsedMap, spjOnly) {
        var rid = String((it && it.id_rkas) || 0);
        var ang = parseInt((it && it.anggaran) || 0, 10) || 0;
        var relSpj = parseInt((it && it.realisasi) || 0, 10) || 0;
        var siSaved = (rid !== '0' && RKAS_SI_USED) ? (parseInt(RKAS_SI_USED[rid] || 0, 10) || 0) : 0;
        var draftMap = getSiDraftRkasUsageMap(excludeRow || null);
        var siDraft = rid !== '0' ? (parseInt(draftMap[rid] || 0, 10) || 0) : 0;
        var extraU = (extraUsedMap && rid !== '0') ? (parseInt(extraUsedMap[rid] || 0, 10) || 0) : 0;
        var totalUsed = spjOnly ? relSpj : (relSpj + siSaved + siDraft + extraU);
        var sisaLive = Math.max(0, ang - totalUsed);
        var isFull = ang > 0 && sisaLive <= 0;
        var isPartial = !isFull && totalUsed > 0;
        return {
            ang: ang,
            relSpj: relSpj,
            siSaved: siSaved,
            siDraft: siDraft + extraU,
            totalUsed: totalUsed,
            sisaLive: sisaLive,
            isFull: isFull,
            isPartial: isPartial
        };
    }

    function rkasNominalSisa(it, excludeRow, extraUsedMap, spjOnly) {
        var u = getLiveRkasUsage(it, excludeRow, extraUsedMap, spjOnly);
        return u.ang > 0 ? u.sisaLive : 0;
    }

    function refreshModalRkasKegOptions() {
        if (rkasModalFilterSumber) {
            var prevS = rkasModalFilterSumber.value || TOP_SUMBER_FILTER || '';
            var sMap = {};
            RKAS_ITEMS.forEach(function (it) {
                var sd = String(it.sumber_dana || '').trim();
                if (sd) sMap[sd] = true;
            });
            rkasModalFilterSumber.innerHTML = '<option value="">Semua Sumber Dana</option>';
            Object.keys(sMap).sort().forEach(function (sd) {
                var optS = document.createElement('option');
                optS.value = sd;
                optS.textContent = sd;
                rkasModalFilterSumber.appendChild(optS);
            });
            if (prevS && sMap[prevS]) rkasModalFilterSumber.value = prevS;
        }
        if (rkasModalFilterBulan) {
            var prevB = rkasModalFilterBulan.value;
            var bMap = {};
            RKAS_ITEMS.forEach(function (it) {
                var b = parseInt(it.bulan || 0, 10) || 0;
                bMap[b] = true;
            });
            rkasModalFilterBulan.innerHTML = '<option value="">Semua Bulan RAPBS</option>';
            Object.keys(bMap).map(Number).sort(function (a, b) {
                return (a === 0 ? 99 : a) - (b === 0 ? 99 : b);
            }).forEach(function (b) {
                var optB = document.createElement('option');
                optB.value = String(b);
                optB.textContent = (b === 0 ? '📅 ' : '🗓️ ') + rkasBulanLabel(b, false);
                rkasModalFilterBulan.appendChild(optB);
            });
            if (prevB !== '' && bMap[parseInt(prevB, 10)]) rkasModalFilterBulan.value = prevB;
        }
        if (!rkasModalFilterKeg) return;
        var prev = rkasModalFilterKeg.value;
        var map = {};
        RKAS_ITEMS.forEach(function (it) {
            var kk = String(it.kode_kegiatan || '').trim();
            if (kk && !map[kk]) map[kk] = String(it.nama_kegiatan || '');
        });
        rkasModalFilterKeg.innerHTML = '<option value="">Semua Kegiatan RKAS</option>';
        Object.keys(map).sort().forEach(function (kk) {
            var opt = document.createElement('option');
            opt.value = kk;
            opt.textContent = kk + (map[kk] ? (' — ' + map[kk].slice(0, 36)) : '');
            rkasModalFilterKeg.appendChild(opt);
        });
        if (prev && map[prev]) rkasModalFilterKeg.value = prev;
    }

    function updateModalRkasFooter() {
        if (!rkasModalFooter) return;
        var ticked = [];
        var sum = 0;
        var isSpjMode = (rkasModalMode === 'spj');
        rkasModalBody?.querySelectorAll('.chk-mrkas:checked').forEach(function (c) {
            var idx = parseInt(c.getAttribute('data-idx'), 10);
            if (!isNaN(idx) && RKAS_ITEMS[idx]) {
                ticked.push(RKAS_ITEMS[idx]);
                sum += rkasNominalSisa(RKAS_ITEMS[idx], rkasModalExcludeRow, null, isSpjMode);
            }
        });
        if (ticked.length > 0) {
            rkasModalFooter.style.display = 'flex';
            document.getElementById('modalRkasSelCnt').textContent = ticked.length;
            document.getElementById('modalRkasSelSum').textContent = fmtRp(sum);
            var btnComb = document.getElementById('btnModalRkasCombine');
            var btnEach = document.getElementById('btnModalRkasAddEach');
            if (btnComb) btnComb.textContent = rkasModalMode === 'add_rows'
                ? ('➕ Gabung Jadi 1 Baris (' + fmtRp(sum) + ')')
                : ('✓ Gabungkan ke Baris Ini (' + ticked.length + ' Item · ' + fmtRp(sum) + ')');
            if (btnEach) {
                btnEach.style.display = rkasModalMode === 'add_rows' ? 'inline-flex' : 'none';
                btnEach.textContent = '📋 Tambah / Isi ' + ticked.length + ' Baris Terpisah';
            }
        } else {
            rkasModalFooter.style.display = 'none';
        }
    }

    function renderRkasModalRows() {
        if (!rkasModalBody) return;
        var q = (rkasModalSearch?.value || '').trim().toLowerCase();
        var fs = (rkasModalFilterSumber?.value || '').trim();
        var fb = (rkasModalFilterBulan?.value || '').trim();
        var fk = (rkasModalFilterKeg?.value || '').trim();
        rkasModalBody.innerHTML = '';
        var chkAll = document.getElementById('chkModalRkasAll');
        if (chkAll) chkAll.checked = false;
        var shown = 0;
        RKAS_ITEMS.forEach(function (it, idx) {
            var itBln = parseInt(it.bulan || 0, 10) || 0;
            if (fs && String(it.sumber_dana || '') !== fs) return;
            if (fb !== '' && String(itBln) !== fb) return;
            if (fk && String(it.kode_kegiatan || '') !== fk) return;
            var hay = [rkasBulanLabel(itBln, false), it.kode_kegiatan, it.nama_kegiatan, it.kode_rekening, it.nama_rekening, it.kode_item, it.uraian, it.sumber_dana].join(' ').toLowerCase();
            if (q && hay.indexOf(q) === -1) return;
            shown++;
            var isSpjMode = (rkasModalMode === 'spj');
            var u = getLiveRkasUsage(it, rkasModalExcludeRow, null, isSpjMode);
            var nomUse = u.sisaLive;
            var ang = u.ang;
            var tr = document.createElement('tr');
            if (u.isFull) tr.className = 'bp-rkas-row-locked';
            else if (u.isPartial) tr.className = 'bp-rkas-row-partial';

            var lockBadge = '';
            if (u.isFull) {
                lockBadge = '<div style="margin-top:3px"><span class="bp-pill lock-warn" style="font-size:10px">🔒 ' + (isSpjMode ? 'Sudah SPJ Penuh' : 'Sudah Dipakai Penuh') + ' · Sisa Rp 0</span></div>';
            } else if (u.isPartial) {
                lockBadge = '<div style="margin-top:3px"><span class="bp-pill warn" style="font-size:10px">🟡 Terpakai ' + fmtRp(u.totalUsed) + (isSpjMode ? ' (SPJ)' : (' (SPJ ' + fmtRp(u.relSpj) + (u.siSaved + u.siDraft > 0 ? (' + SI ' + fmtRp(u.siSaved + u.siDraft)) : '') + ')')) + '</span></div>';
            } else if (isSpjMode && u.siSaved > 0) {
                lockBadge = '<div style="margin-top:3px"><span class="bp-pill info" style="font-size:10px">💸 Ada di SI: ' + fmtRp(u.siSaved) + ' (siap dibuatkan SPJ)</span></div>';
            }

            var nomHtml = '<strong style="color:' + (u.isFull ? '#b45309' : (u.isPartial ? '#d97706' : '#059669')) + '">' + fmtRp(nomUse) + '</strong>'
                + (u.totalUsed > 0 ? '<div><small style="text-decoration:line-through;opacity:.7">Pagu ' + fmtRp(ang) + '</small></div>' : '');

            var actionHtml = u.isFull
                ? '<div style="display:flex;gap:4px;align-items:center">'
                    + '<button type="button" class="bp-btn muted sm btn-rkas-locked" disabled style="background:rgba(245,158,11,.28);color:#92400e;border-color:rgba(217,119,6,.55);cursor:not-allowed">🔒 Terkunci</button>'
                    + '<button type="button" class="bp-btn muted sm btn-rkas-unlock" title="Buka kunci sementara bila memang ingin dipakai ulang" style="padding:0 7px">🔓</button>'
                  + '</div>'
                : '<button type="button" class="bp-btn save sm btn-pick-rkas-one">Pilih ✓</button>';

            tr.innerHTML =
                '<td><input type="checkbox" class="chk-mrkas" data-idx="' + idx + '"' + (u.isFull ? ' disabled title="Terkunci: sudah terpakai habis"' : '') + '></td>'
                + '<td><div><span class="bp-pill ' + (itBln > 0 ? 'ok' : 'info') + '" style="font-size:10px">📅 ' + escAttr(rkasBulanLabel(itBln, true)) + '</span> <span class="bp-pill info" style="font-size:10px">' + escAttr(it.sumber_dana || 'BOSP') + '</span></div><strong>' + escAttr(it.kode_kegiatan || '-') + '</strong><div><small>' + escAttr(it.nama_kegiatan || '') + '</small></div></td>'
                + '<td><small style="font-family:monospace">' + escAttr(it.kode_rekening || '-') + '</small><div><small>' + escAttr(it.nama_rekening || '') + '</small></div></td>'
                + '<td><strong>' + (it.kode_item ? escAttr(it.kode_item + '. ') : '') + escAttr(it.uraian) + '</strong>' + lockBadge + '</td>'
                + '<td class="bp-num">' + nomHtml + '</td>'
                + '<td>' + actionHtml + '</td>';

            var cbEl = tr.querySelector('.chk-mrkas');
            cbEl?.addEventListener('change', updateModalRkasFooter);
            tr.querySelector('.btn-pick-rkas-one')?.addEventListener('click', function () {
                if (typeof rkasModalCallback === 'function') rkasModalCallback([it], 'combine');
                rkasModalBg?.classList.remove('open');
            });
            tr.querySelector('.btn-rkas-unlock')?.addEventListener('click', function () {
                if (!confirm('Uraian "' + it.uraian + '" sudah terpakai habis (Sisa Rp 0).\nTetap buka kunci untuk dipilih ulang?')) return;
                if (cbEl) cbEl.disabled = false;
                var tdAct = this.closest('td');
                if (tdAct) {
                    tdAct.innerHTML = '<button type="button" class="bp-btn save sm btn-pick-rkas-one">Pilih ✓</button>';
                    tdAct.querySelector('.btn-pick-rkas-one')?.addEventListener('click', function () {
                        if (typeof rkasModalCallback === 'function') rkasModalCallback([it], 'combine');
                        rkasModalBg?.classList.remove('open');
                    });
                }
            });
            rkasModalBody.appendChild(tr);
        });
        if (!shown) {
            rkasModalBody.innerHTML = '<tr><td colspan="6" style="text-align:center;padding:22px;opacity:.78">'
                + (RKAS_ITEMS.length === 0
                    ? 'Belum ada data RKAS tersimpan di TA <?= $tahun; ?>. Klik tombol <strong>📄 Muat File PDF RKAS</strong> di atas atau upload di tab 📋 Upload RKAS & Pagu.'
                    : 'Tidak ada item RKAS yang cocok dengan filter pencarian.')
                + '</td></tr>';
        }
        updateModalRkasFooter();
    }

    function openRkasPicker(mode, cb, opts) {
        rkasModalMode = mode || 'fill_row';
        rkasModalCallback = cb;
        rkasModalExcludeRow = (opts && opts.excludeRow) ? opts.excludeRow : null;
        if (!rkasModalBg) return;
        refreshModalRkasKegOptions();
        renderRkasModalRows();
        rkasModalBg.classList.add('open');
        setTimeout(function () { rkasModalSearch?.focus(); }, 60);
    }

    function getCheckedModalRkas() {
        var arr = [];
        rkasModalBody?.querySelectorAll('.chk-mrkas:checked').forEach(function (c) {
            var idx = parseInt(c.getAttribute('data-idx'), 10);
            if (!isNaN(idx) && RKAS_ITEMS[idx]) arr.push(RKAS_ITEMS[idx]);
        });
        return arr;
    }

    document.getElementById('btnCloseRkasModal')?.addEventListener('click', function () { rkasModalBg?.classList.remove('open'); });
    rkasModalBg?.addEventListener('click', function (e) { if (e.target === rkasModalBg) rkasModalBg.classList.remove('open'); });
    rkasModalSearch?.addEventListener('input', renderRkasModalRows);
    rkasModalFilterSumber?.addEventListener('change', renderRkasModalRows);
    rkasModalFilterBulan?.addEventListener('change', renderRkasModalRows);
    rkasModalFilterKeg?.addEventListener('change', renderRkasModalRows);
    document.getElementById('chkModalRkasAll')?.addEventListener('change', function () {
        var v = this.checked;
        rkasModalBody?.querySelectorAll('.chk-mrkas:not(:disabled)').forEach(function (c) { c.checked = v; });
        updateModalRkasFooter();
    });
    document.getElementById('btnModalRkasCombine')?.addEventListener('click', function () {
        var arr = getCheckedModalRkas();
        if (!arr.length) return;
        if (typeof rkasModalCallback === 'function') rkasModalCallback(arr, 'combine');
        rkasModalBg?.classList.remove('open');
    });
    document.getElementById('btnModalRkasAddEach')?.addEventListener('click', function () {
        var arr = getCheckedModalRkas();
        if (!arr.length) return;
        if (typeof rkasModalCallback === 'function') rkasModalCallback(arr, 'each');
        rkasModalBg?.classList.remove('open');
    });
    document.getElementById('btnModalRkasLoadPdf')?.addEventListener('click', function () {
        document.getElementById('modalRkasPdfInp')?.click();
    });
    document.getElementById('modalRkasPdfInp')?.addEventListener('change', async function () {
        if (!this.files || !this.files[0]) return;
        var f = this.files[0];
        if (rkasModalStatus) {
            rkasModalStatus.className = 'bp-alert success';
            rkasModalStatus.innerHTML = '⏳ Membaca item RKAS langsung dari <strong>' + escAttr(f.name) + '</strong>...';
            rkasModalStatus.style.display = 'block';
        }
        try {
            var json = await extractRkasFromFile(f);
            if (!json || !json.ok || !Array.isArray(json.items)) {
                if (rkasModalStatus) {
                    rkasModalStatus.className = 'bp-alert error';
                    rkasModalStatus.textContent = '⚠️ ' + ((json && json.error) || 'Item RKAS tidak terbaca dari PDF ini.');
                }
                return;
            }
            RKAS_ITEMS = json.items.map(function (it, idx) {
                return Object.assign({ id_rkas: 0, realisasi: 0, status_spj: 'belum' }, it, { _tmpIdx: idx });
            });
            refreshModalRkasKegOptions();
            renderRkasModalRows();
            if (rkasModalStatus) {
                rkasModalStatus.className = 'bp-alert success';
                rkasModalStatus.innerHTML = '✓ Berhasil memuat <strong>' + RKAS_ITEMS.length + ' item RKAS</strong> dari file PDF! Silakan pilih/centang untuk mengisi Uraian Pembayaran. <a href="?tab=rkas&amp;tahun=<?= $tahun; ?>" style="font-weight:800;text-decoration:underline;margin-left:6px">Simpan permanen di Tab RKAS →</a>';
            }
        } catch (e) {
            if (rkasModalStatus) {
                rkasModalStatus.className = 'bp-alert error';
                rkasModalStatus.textContent = '⚠️ Gagal membaca PDF: ' + (e.message || e);
            }
        }
    });

    /* === TAB BANK CRUD, SEARCH, IMPORT EXCEL & EXPORT === */
    document.getElementById('btnToggleBankForm')?.addEventListener('click', function () {
        var w = document.getElementById('bankFormWrap');
        if (w) w.style.display = (w.style.display === 'none' || w.style.display === '') ? 'block' : 'none';
    });

    function applyBankTableFilter() {
        var fj = (document.getElementById('bankFiltJenis')?.value || '').trim();
        var fk = (document.getElementById('bankFiltKat')?.value || '').trim();
        var fq = (document.getElementById('bankSearch')?.value || '').trim().toLowerCase();
        document.querySelectorAll('#bankTable tbody tr[data-jenis]').forEach(function (tr) {
            var ok = (!fj || tr.getAttribute('data-jenis') === fj)
                && (!fk || (fk === 'jasa' ? (tr.getAttribute('data-kat') === 'jasa' || tr.getAttribute('data-kat') === 'lainnya') : tr.getAttribute('data-kat') === fk))
                && (!fq || (tr.getAttribute('data-search') || '').indexOf(fq) !== -1);
            tr.style.display = ok ? '' : 'none';
        });
    }
    ['bankFiltJenis', 'bankFiltKat'].forEach(function (id) { document.getElementById(id)?.addEventListener('change', applyBankTableFilter); });
    document.getElementById('bankSearch')?.addEventListener('input', applyBankTableFilter);

    function updateBankBulkBar() {
        var ids = [];
        document.querySelectorAll('.chk-bank-row:checked').forEach(function (c) { ids.push(c.value); });
        var bar = document.getElementById('bankBulkBar');
        if (!bar) return;
        if (ids.length > 0) {
            bar.style.display = 'flex';
            document.getElementById('bankSelCount').textContent = ids.length;
            document.getElementById('btnBankToSi').href = '?tab=si&tahun=<?= $tahun; ?>&from_bank_ids=' + encodeURIComponent(ids.join(','));
        } else {
            bar.style.display = 'none';
        }
    }
    document.querySelectorAll('.chk-bank-row').forEach(function (c) { c.addEventListener('change', updateBankBulkBar); });
    document.getElementById('chkBankAll')?.addEventListener('change', function () {
        var v = this.checked;
        document.querySelectorAll('#bankTable tbody tr[data-jenis]').forEach(function (tr) {
            if (tr.style.display !== 'none') {
                var c = tr.querySelector('.chk-bank-row');
                if (c) c.checked = v;
            }
        });
        updateBankBulkBar();
    });
    document.getElementById('btnBankClearSel')?.addEventListener('click', function () {
        document.querySelectorAll('.chk-bank-row, #chkBankAll').forEach(function (c) { c.checked = false; });
        updateBankBulkBar();
    });

    document.getElementById('btnPreviewBankXlsx')?.addEventListener('click', async function () {
        var fInp = document.getElementById('bankImportXlsxFile');
        if (!fInp || !fInp.files || !fInp.files[0]) { alert('Pilih file Excel/CSV List Akun Bank SIKASI terlebih dahulu.'); return; }
        try {
            await ensureXlsxLoaded();
        } catch (errXl) {
            alert(errXl.message || 'Library Excel belum termuat.');
            return;
        }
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
                    var nm = String(norm['nama penyedia/perorangan'] || norm['nama penyedia'] || norm['nama penerima'] || norm['nama'] || '').trim();
                    if (!nm) return;
                    parsed.push({
                        nama_penerima: nm,
                        alamat: String(norm['alamat'] || '').trim(),
                        no_hp: String(norm['no hp'] || norm['no. hp'] || norm['telepon'] || norm['hp'] || '').trim(),
                        jenis_transfer: String(norm['jenis transfer'] || norm['jenis'] || 'Rekening Bank').trim(),
                        no_rekening: String(norm['no. rekening'] || norm['no rekening'] || norm['rekening'] || norm['va'] || '').trim(),
                        nama_bank: String(norm['nama bank'] || norm['bank'] || 'Bank BJB').trim(),
                        atas_nama: String(norm['atas nama'] || norm['pemilik rekening'] || '').trim(),
                        npwp: String(norm['npwp'] || '').trim(),
                        kategori: String(norm['kategori'] || '').trim().toLowerCase()
                    });
                });
                if (!parsed.length) {
                    alert('Tidak terbaca kolom Nama Penyedia/Perorangan pada file Excel/CSV tersebut.');
                    return;
                }
                document.getElementById('bankRowsJson').value = JSON.stringify(parsed);
                document.getElementById('bankImportMsg').innerHTML = 'Ditemukan <strong>' + parsed.length + ' akun bank</strong> siap diimpor ke List Akun Bank (baris duplikat dilewati otomatis).';
                document.getElementById('bankImportPreviewBox').style.display = 'block';
            } catch (e) {
                alert('Gagal membaca file Excel: ' + e.message);
            }
        };
        reader.readAsArrayBuffer(fInp.files[0]);
    });

    document.getElementById('btnExportBankXlsx')?.addEventListener('click', async function () {
        try {
            await ensureXlsxLoaded();
        } catch (errXl) {
            alert(errXl.message || 'Library Excel belum termuat.');
            return;
        }
        var aoa = [['No', 'Kategori', 'Nama Penyedia/Perorangan', 'Jenis Transfer', 'No. Rekening', 'Nama Bank', 'Atas Nama', 'Alamat', 'No. HP', 'NPWP']];
        BANK_ACCOUNTS.forEach(function (r, idx) {
            aoa.push([
                idx + 1, (r.kategori || '').toUpperCase(), r.nama_penerima || '', r.jenis_transfer || 'Rekening Bank',
                r.no_rekening || '', r.nama_bank || '', r.atas_nama || '', r.alamat || '', r.no_hp || '', r.npwp || ''
            ]);
        });
        var ws = XLSX.utils.aoa_to_sheet(aoa);
        var wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, 'List_Akun_Bank');
        XLSX.writeFile(wb, 'List_Akun_Bank_BOSP_<?= $tahun; ?>.xlsx');
    });

    /* === TAB 1: STANDING INSTRUCTION ROWS === */
    var siWrap = document.getElementById('siRowsWrap');
    document.getElementById('btnToggleRkasUpload')?.addEventListener('click', function () {
        var wrap = document.getElementById('rkasUploadWrap');
        if (!wrap) return;
        var hidden = wrap.style.display === 'none' || wrap.style.display === '';
        wrap.style.display = hidden ? 'block' : 'none';
        if (hidden) wrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });

    function findRkasByIdsCsv(csv) {
        var want = {};
        String(csv || '').split(',').forEach(function (s) {
            var id = parseInt(s.trim(), 10);
            if (id > 0) want[id] = true;
        });
        return (typeof RKAS_ITEMS !== 'undefined' && Array.isArray(RKAS_ITEMS))
            ? RKAS_ITEMS.filter(function (rk) { return !!want[parseInt(rk.id_rkas || 0, 10)]; })
            : [];
    }

    var siForm = document.getElementById('formSi');
    if (siWrap && siForm) {
        var initSi = <?= json_encode($siState['items'], JSON_UNESCAPED_UNICODE); ?>;
        function syncRowRkasLinksToNominal(row) {
            var hid = row.querySelector('.si-rkas-links');
            if (!hid) return;
            var curNom = Math.max(0, parseInt(row.querySelector('.si-nom')?.value || '0', 10) || 0);
            try {
                var arr = JSON.parse(hid.value || '[]');
                if (!Array.isArray(arr) || !arr.length) return;
                if (arr.length === 1) {
                    arr[0].nominal = curNom;
                } else {
                    var origSum = arr.reduce(function (a, b) { return a + (parseInt(b.nominal || 0, 10) || 0); }, 0);
                    if (origSum > 0 && curNom !== origSum) {
                        var rem = curNom;
                        arr.forEach(function (lk, idxLk) {
                            if (idxLk === arr.length - 1) {
                                lk.nominal = Math.max(0, rem);
                            } else {
                                var part = Math.max(0, Math.round((lk.nominal / origSum) * curNom));
                                lk.nominal = part;
                                rem -= part;
                            }
                        });
                    }
                }
                hid.value = JSON.stringify(arr);
            } catch (_e) {}
        }

        function refreshSiRowRkasBadges() {
            var draftAll = getSiDraftRkasUsageMap(null);
            var linkedNomTotal = 0;
            var linkedItemsCount = 0;
            var overItems = [];
            siWrap.querySelectorAll('.si-row-item').forEach(function (row) {
                var span = row.querySelector('.si-meta-rkas');
                var raw = row.querySelector('.si-rkas-links')?.value || '[]';
                var links = [];
                try { links = JSON.parse(raw) || []; } catch (_e) {}
                if (!Array.isArray(links) || !links.length) {
                    if (span) span.innerHTML = '';
                    return;
                }
                var minSisa = null;
                var overDiff = 0;
                links.forEach(function (lk) {
                    var rid = String(lk.id_rkas || 0);
                    var nomLk = parseInt(lk.nominal || 0, 10) || 0;
                    linkedNomTotal += nomLk;
                    linkedItemsCount++;
                    var base = RKAS_BASE_MAP[rid];
                    if (base) {
                        var ang = parseInt(base.anggaran || 0, 10) || 0;
                        var rel = parseInt(base.realisasi || 0, 10) || 0;
                        var siSaved = parseInt((RKAS_SI_USED && RKAS_SI_USED[rid]) || 0, 10) || 0;
                        var siDraftTot = parseInt(draftAll[rid] || 0, 10) || 0;
                        var sisaAfter = ang - rel - siSaved - siDraftTot;
                        if (minSisa === null || sisaAfter < minSisa) minSisa = sisaAfter;
                        if (sisaAfter < 0) {
                            overDiff = Math.max(overDiff, Math.abs(sisaAfter));
                            overItems.push(base.uraian || ('RKAS #' + rid));
                        }
                    }
                });
                if (span) {
                    if (overDiff > 0) {
                        span.innerHTML = '<span class="bp-pill lock-warn" style="font-size:10px">⚠️ Melebihi sisa RKAS ' + fmtRp(overDiff) + '</span>';
                    } else if (minSisa !== null) {
                        span.innerHTML = minSisa === 0
                            ? '<span class="bp-pill ok" style="font-size:10px">🔒 Pas Terpakai Penuh (Sisa Rp 0)</span>'
                            : '<span class="bp-pill warn" style="font-size:10px">🟡 Sisa Item RKAS Ini: ' + fmtRp(minSisa) + '</span>';
                    } else {
                        span.innerHTML = '';
                    }
                }
            });
            var infoEl = document.getElementById('siRkasLiveInfo');
            if (infoEl) {
                if (linkedItemsCount > 0) {
                    infoEl.style.display = 'block';
                    var htmlInf = '📊 <strong>Integrasi RKAS:</strong> ' + linkedItemsCount + ' alokasi RKAS terhubung (<strong>' + fmtRp(linkedNomTotal) + '</strong>)';
                    if (overItems.length) {
                        htmlInf += ' · <span style="color:#b45309;font-weight:800">⚠️ ' + overItems.length + ' item melebihi sisa pagu!</span>';
                    } else {
                        htmlInf += ' · <span style="color:#059669;font-weight:700">✓ Aman, sisa RKAS otomatis terhitung real-time</span>';
                    }
                    infoEl.innerHTML = htmlInf;
                } else {
                    infoEl.style.display = 'none';
                }
            }
        }

        function recalcSi() {
            var tot = 0;
            siWrap.querySelectorAll('.si-nom').forEach(function (inp) {
                tot += Math.max(0, parseInt(inp.value, 10) || 0);
            });
            var td = document.getElementById('siTotalDisplay');
            var tb = document.getElementById('siTerbilangDisplay');
            if (td) td.textContent = fmtRp(tot);
            if (tb) tb.textContent = terbilang(tot);
            refreshSiRowRkasBadges();
        }

        function updateSiRowMetaPill(div) {
            var jns = div.querySelector('.si-jenis')?.value || '';
            var atas = div.querySelector('.si-atas')?.value || '';
            var lbl = div.querySelector('.si-meta-lbl');
            if (!lbl) return;
            lbl.textContent = (jns || atas) ? ((jns ? '[' + jns + '] ' : '') + (atas ? 'a.n. ' + atas : '')) : '';
        }

        function tryFillSiBankFromDatalist(div, rawVal) {
            var txt = String(rawVal || '').trim();
            if (!txt || typeof BANK_ACCOUNTS === 'undefined' || !Array.isArray(BANK_ACCOUNTS)) return;
            var acc = null;
            var m = txt.match(/^(.+?)\s*\[([^\]]+)\]$/);
            if (m) {
                var wantNama = m[1].trim().toLowerCase();
                var wantRek = m[2].trim();
                acc = BANK_ACCOUNTS.find(function (a) {
                    return String(a.nama_penerima || '').trim().toLowerCase() === wantNama && String(a.no_rekening || '').trim() === wantRek;
                }) || null;
            } else {
                var low = txt.toLowerCase();
                var hits = BANK_ACCOUNTS.filter(function (a) {
                    return String(a.nama_penerima || '').trim().toLowerCase() === low;
                });
                if (hits.length === 1) acc = hits[0];
            }
            if (!acc) return;
            div.querySelector('.si-nama').value = acc.nama_penerima || txt;
            div.querySelector('.si-bank').value = acc.nama_bank || <?= json_encode((string)$cfg['nama_bank']); ?>;
            div.querySelector('.si-rek').value = acc.no_rekening || '';
            div.querySelector('.si-jenis').value = acc.jenis_transfer || '';
            div.querySelector('.si-atas').value = acc.atas_nama || '';
            updateSiRowMetaPill(div);
        }

        function addSiRow(item) {
            var it = item || { nama: '', bank: '', rekening: '', jenis_transfer: '', atas_nama: '', uraian: '', nominal: 0, rkas_links: [] };
            var div = document.createElement('div');
            div.className = 'si-row-item';
            div.style.cssText = 'padding:10px;border:1px solid var(--play-row-border,#cbd5e1);border-radius:12px;background:rgba(148,163,184,0.06)';
            var initLinksJson = JSON.stringify(Array.isArray(it.rkas_links) ? it.rkas_links : []);
            div.innerHTML =
                '<div style="display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:6px">'
                + '<div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap"><span class="si-meta-lbl" style="font-size:11px;font-weight:700;color:var(--play-accent,#2563eb)"></span><span class="si-meta-rkas"></span></div>'
                + '<div style="display:flex;gap:6px;flex-wrap:wrap">'
                + '<button type="button" class="bp-btn muted sm si-pick-bank" style="height:25px;font-size:11px">🏦 Isi dari List Akun Bank</button>'
                + '<button type="button" class="bp-btn muted sm si-pick-rkas" style="height:25px;font-size:11px">📋 Isi Uraian dari RKAS</button>'
                + '</div>'
                + '</div>'
                + '<input type="hidden" class="si-jenis" value="' + escAttr(it.jenis_transfer || '') + '">'
                + '<input type="hidden" class="si-atas" value="' + escAttr(it.atas_nama || '') + '">'
                + '<input type="hidden" class="si-rkas-links" value="' + escAttr(initLinksJson) + '">'
                + '<div style="display:grid;grid-template-columns:1.2fr 0.9fr 1fr;gap:6px;margin-bottom:6px">'
                + '<input class="bp-fc si-nama" list="dlBankPenerimaList" placeholder="Nama Penerima (ketik atau pilih dari List Akun Bank)" value="' + escAttr(it.nama) + '">'
                + '<input class="bp-fc si-bank" placeholder="Bank Tujuan" value="' + escAttr(it.bank) + '">'
                + '<input class="bp-fc si-rek" placeholder="No. Rekening / VA" value="' + escAttr(it.rekening) + '">'
                + '</div>'
                + '<div style="display:grid;grid-template-columns:1.6fr 0.9fr auto;gap:6px;align-items:center">'
                + '<input class="bp-fc si-uraian" placeholder="Uraian / Keterangan Pembayaran (klik 📋 Isi Uraian dari RKAS atau ketik manual)" value="' + escAttr(it.uraian) + '">'
                + '<input class="bp-fc si-nom" type="number" min="0" placeholder="Nominal (Rp)" value="' + escAttr(it.nominal || 0) + '">'
                + '<button type="button" class="bp-btn danger si-del" title="Hapus baris">✕</button>'
                + '</div>';
            updateSiRowMetaPill(div);
            div.querySelector('.si-nama').addEventListener('change', function () {
                tryFillSiBankFromDatalist(div, this.value);
            });
            div.querySelector('.si-nama').addEventListener('input', function () {
                if (this.value.indexOf('[') !== -1) tryFillSiBankFromDatalist(div, this.value);
            });
            div.querySelector('.si-pick-bank').addEventListener('click', function () {
                openBankPicker(function (acc) {
                    div.querySelector('.si-nama').value = acc.nama_penerima || '';
                    div.querySelector('.si-bank').value = acc.nama_bank || <?= json_encode((string)$cfg['nama_bank']); ?>;
                    div.querySelector('.si-rek').value = acc.no_rekening || '';
                    div.querySelector('.si-jenis').value = acc.jenis_transfer || '';
                    div.querySelector('.si-atas').value = acc.atas_nama || '';
                    updateSiRowMetaPill(div);
                });
            });
            div.querySelector('.si-pick-rkas').addEventListener('click', function () {
                openRkasPicker('fill_row', function (picked) {
                    if (!picked || !picked.length) return;
                    var batchExtra = {};
                    var linksArr = [];
                    var sum = 0;
                    picked.forEach(function (it) {
                        var rid = parseInt(it.id_rkas || 0, 10) || 0;
                        var n = rkasNominalSisa(it, div, batchExtra);
                        sum += n;
                        if (rid > 0) {
                            linksArr.push({ id_rkas: rid, nominal: n });
                            batchExtra[String(rid)] = (batchExtra[String(rid)] || 0) + n;
                        }
                    });
                    div.querySelector('.si-uraian').value = formatCombinedRkasUraian(picked);
                    div.querySelector('.si-nom').value = sum;
                    div.querySelector('.si-rkas-links').value = JSON.stringify(linksArr);
                    recalcSi();
                }, { excludeRow: div });
            });
            div.querySelector('.si-uraian').addEventListener('input', function () {
                if (!this.value.trim()) {
                    var hidLk = div.querySelector('.si-rkas-links');
                    if (hidLk) hidLk.value = '[]';
                    refreshSiRowRkasBadges();
                }
            });
            div.querySelector('.si-nom').addEventListener('input', function () {
                syncRowRkasLinksToNominal(div);
                recalcSi();
            });
            div.querySelector('.si-del').addEventListener('click', function () {
                if (siWrap.querySelectorAll('.si-row-item').length <= 1) {
                    div.querySelectorAll('input').forEach(function (i) {
                        if (i.classList.contains('si-rkas-links')) i.value = '[]';
                        else i.value = i.type === 'number' ? '0' : '';
                    });
                    updateSiRowMetaPill(div);
                } else {
                    div.remove();
                }
                recalcSi();
            });
            siWrap.appendChild(div);
            recalcSi();
        }

        (Array.isArray(initSi) && initSi.length ? initSi : [{}]).forEach(addSiRow);

        document.getElementById('btnSiMergeSameRek')?.addEventListener('click', function () {
            var buckets = {};
            var order = [];
            var rawRows = [];
            siWrap.querySelectorAll('.si-row-item').forEach(function (row) {
                var rLinks = [];
                try { rLinks = JSON.parse(row.querySelector('.si-rkas-links')?.value || '[]') || []; } catch (_e) {}
                rawRows.push({
                    nama: row.querySelector('.si-nama').value.trim(),
                    bank: row.querySelector('.si-bank').value.trim(),
                    rekening: row.querySelector('.si-rek').value.trim(),
                    jenis_transfer: row.querySelector('.si-jenis')?.value.trim() || '',
                    atas_nama: row.querySelector('.si-atas')?.value.trim() || '',
                    uraian: row.querySelector('.si-uraian').value.trim(),
                    nominal: Math.max(0, parseInt(row.querySelector('.si-nom').value, 10) || 0),
                    rkas_links: Array.isArray(rLinks) ? rLinks : []
                });
            });
            if (rawRows.length < 2) { alert('Minimal perlu 2 baris transfer untuk digabungkan.'); return; }
            rawRows.forEach(function (r, i) {
                var keyDigits = r.rekening.replace(/[^0-9]/g, '');
                var key = keyDigits ? ('VA:' + keyDigits) : ('NM:' + r.nama.toLowerCase() + ':' + i);
                if (!buckets[key]) {
                    buckets[key] = Object.assign({}, r, { _uraianList: r.uraian ? [r.uraian] : [], _rkasLinks: (r.rkas_links || []).slice() });
                    order.push(key);
                } else {
                    buckets[key].nominal += r.nominal;
                    if (r.uraian && buckets[key]._uraianList.indexOf(r.uraian) === -1) buckets[key]._uraianList.push(r.uraian);
                    if (!buckets[key].atas_nama && r.atas_nama) buckets[key].atas_nama = r.atas_nama;
                    if (!buckets[key].jenis_transfer && r.jenis_transfer) buckets[key].jenis_transfer = r.jenis_transfer;
                    if (Array.isArray(r.rkas_links)) {
                        r.rkas_links.forEach(function (lk) { buckets[key]._rkasLinks.push(lk); });
                    }
                }
            });
            if (order.length === rawRows.length) {
                alert('Tidak ada baris dengan No. Rekening / VA yang sama untuk digabungkan.');
                return;
            }
            siWrap.innerHTML = '';
            order.forEach(function (k) {
                var b = buckets[k];
                addSiRow({
                    nama: b.nama,
                    bank: b.bank,
                    rekening: b.rekening,
                    jenis_transfer: b.jenis_transfer,
                    atas_nama: b.atas_nama,
                    uraian: b._uraianList.join(' + '),
                    nominal: b.nominal,
                    rkas_links: b._rkasLinks
                });
            });
        });

        document.getElementById('btnSiAddEmpty')?.addEventListener('click', function () {
            addSiRow({ nama: '', bank: <?= json_encode((string)$cfg['nama_bank']); ?>, rekening: '', jenis_transfer: '', atas_nama: '', uraian: '', nominal: 0 });
        });
        function applyAccountsToSiRows(list) {
            if (!Array.isArray(list) || !list.length) return;
            var allRows = Array.prototype.slice.call(siWrap.querySelectorAll('.si-row-item'));
            var emptyAccRows = allRows.filter(function (r) {
                return !(r.querySelector('.si-nama')?.value || '').trim() && !(r.querySelector('.si-rek')?.value || '').trim();
            });
            list.forEach(function (acc) {
                var nm = acc.nama_penerima || acc.nama || '';
                var bk = acc.nama_bank || acc.bank || <?= json_encode((string)$cfg['nama_bank']); ?>;
                var rk = acc.no_rekening || acc.rekening || '';
                var jt = acc.jenis_transfer || '';
                var an = acc.atas_nama || '';
                var targetRow = emptyAccRows.shift();
                if (targetRow) {
                    targetRow.querySelector('.si-nama').value = nm;
                    targetRow.querySelector('.si-bank').value = bk;
                    targetRow.querySelector('.si-rek').value = rk;
                    targetRow.querySelector('.si-jenis').value = jt;
                    targetRow.querySelector('.si-atas').value = an;
                    updateSiRowMetaPill(targetRow);
                } else {
                    addSiRow({ nama: nm, bank: bk, rekening: rk, jenis_transfer: jt, atas_nama: an, uraian: '', nominal: 0 });
                }
            });
            recalcSi();
        }
        document.getElementById('btnSiAddMultiBank')?.addEventListener('click', function () {
            openBankPicker(function (pickedAccs) {
                var list = Array.isArray(pickedAccs) ? pickedAccs : (pickedAccs ? [pickedAccs] : []);
                applyAccountsToSiRows(list);
            }, { multi: true });
        });
        document.getElementById('btnSiAddFromRkas')?.addEventListener('click', function () {
            openRkasPicker('add_rows', function (picked, action) {
                if (!picked || !picked.length) return;
                var allRows = Array.prototype.slice.call(siWrap.querySelectorAll('.si-row-item'));
                var emptyUrRows = allRows.filter(function (r) {
                    return !(r.querySelector('.si-uraian')?.value || '').trim() && !(parseInt(r.querySelector('.si-nom')?.value || '0', 10) > 0);
                });
                var batchExtra = {};
                if (action === 'each') {
                    picked.forEach(function (it) {
                        var urTxt = it.uraian + (it.kode_rekening ? (' (' + it.kode_rekening + ')') : '');
                        var rid = parseInt(it.id_rkas || 0, 10) || 0;
                        var nomVal = rkasNominalSisa(it, null, batchExtra);
                        var rowLinks = rid > 0 ? [{ id_rkas: rid, nominal: nomVal }] : [];
                        if (rid > 0) batchExtra[String(rid)] = (batchExtra[String(rid)] || 0) + nomVal;
                        var targetRow = emptyUrRows.shift();
                        if (targetRow) {
                            targetRow.querySelector('.si-uraian').value = urTxt;
                            targetRow.querySelector('.si-nom').value = nomVal;
                            targetRow.querySelector('.si-rkas-links').value = JSON.stringify(rowLinks);
                            if (!targetRow.querySelector('.si-bank').value.trim()) {
                                targetRow.querySelector('.si-bank').value = <?= json_encode((string)$cfg['nama_bank']); ?>;
                            }
                        } else {
                            addSiRow({
                                nama: '',
                                bank: <?= json_encode((string)$cfg['nama_bank']); ?>,
                                rekening: '',
                                jenis_transfer: '',
                                atas_nama: '',
                                uraian: urTxt,
                                nominal: nomVal,
                                rkas_links: rowLinks
                            });
                        }
                    });
                } else {
                    var sum = 0;
                    var linksArr = [];
                    picked.forEach(function (it) {
                        var rid = parseInt(it.id_rkas || 0, 10) || 0;
                        var nv = rkasNominalSisa(it, null, batchExtra);
                        sum += nv;
                        if (rid > 0) {
                            linksArr.push({ id_rkas: rid, nominal: nv });
                            batchExtra[String(rid)] = (batchExtra[String(rid)] || 0) + nv;
                        }
                    });
                    var combTxt = formatCombinedRkasUraian(picked);
                    var targetRow = emptyUrRows.shift();
                    if (targetRow) {
                        targetRow.querySelector('.si-uraian').value = combTxt;
                        targetRow.querySelector('.si-nom').value = sum;
                        targetRow.querySelector('.si-rkas-links').value = JSON.stringify(linksArr);
                        if (!targetRow.querySelector('.si-bank').value.trim()) {
                            targetRow.querySelector('.si-bank').value = <?= json_encode((string)$cfg['nama_bank']); ?>;
                        }
                    } else {
                        addSiRow({
                            nama: '',
                            bank: <?= json_encode((string)$cfg['nama_bank']); ?>,
                            rekening: '',
                            jenis_transfer: '',
                            atas_nama: '',
                            uraian: combTxt,
                            nominal: sum,
                            rkas_links: linksArr
                        });
                    }
                }
                var inpSd = document.getElementById('inpSiSumberDana');
                if (inpSd && picked[0] && picked[0].sumber_dana && (!inpSd.value.trim() || allRows.length <= 1)) {
                    inpSd.value = 'Dana ' + picked[0].sumber_dana + ' Tahun Anggaran <?= $tahun; ?>';
                }
                var inpTj = document.getElementById('inpSiTujuan');
                if (inpTj && picked[0] && picked[0].nama_kegiatan && (!inpTj.value.trim() || inpTj.value.trim() === 'Operasional / Pengelolaan Sekolah')) {
                    inpTj.value = picked[0].nama_kegiatan;
                }
                recalcSi();
            });
        });
        document.getElementById('selSiAddRekanan')?.addEventListener('change', function () {
            if (!this.value) return;
            try { applyAccountsToSiRows([JSON.parse(this.value)]); } catch (_e) {}
            this.value = '';
        });
        document.getElementById('selSiAddTrx')?.addEventListener('change', function () {
            if (!this.value) return;
            try { addSiRow(JSON.parse(this.value)); } catch (_e) {}
            this.value = '';
        });
        document.getElementById('selSiQuickPaket')?.addEventListener('change', function () {
            var val = this.value || '';
            if (!val) return;
            var csv = val.replace(/^(pkg|item):/, '');
            var picked = findRkasByIdsCsv(csv);
            if (!picked.length) {
                this.value = '';
                return;
            }
            var batchExtra = {};
            var linksArr = [];
            var sum = 0;
            picked.forEach(function (it) {
                var rid = parseInt(it.id_rkas || 0, 10) || 0;
                var nv = rkasNominalSisa(it, null, batchExtra);
                sum += nv;
                if (rid > 0) {
                    linksArr.push({ id_rkas: rid, nominal: nv });
                    batchExtra[String(rid)] = (batchExtra[String(rid)] || 0) + nv;
                }
            });
            var urText = formatCombinedRkasUraian(picked);
            var rows = Array.prototype.slice.call(siWrap.querySelectorAll('.si-row-item'));
            var emptyRow = rows.find(function (r) {
                return !(r.querySelector('.si-uraian')?.value || '').trim() && !(parseInt(r.querySelector('.si-nom')?.value || '0', 10) > 0);
            });
            if (emptyRow) {
                emptyRow.querySelector('.si-uraian').value = urText;
                emptyRow.querySelector('.si-nom').value = sum;
                emptyRow.querySelector('.si-rkas-links').value = JSON.stringify(linksArr);
                if (!emptyRow.querySelector('.si-bank').value.trim()) {
                    emptyRow.querySelector('.si-bank').value = <?= json_encode((string)$cfg['nama_bank']); ?>;
                }
                recalcSi();
            } else {
                addSiRow({
                    nama: '',
                    bank: <?= json_encode((string)$cfg['nama_bank']); ?>,
                    rekening: '',
                    jenis_transfer: '',
                    atas_nama: '',
                    uraian: urText,
                    nominal: sum,
                    rkas_links: linksArr
                });
            }
            var inpSd = document.getElementById('inpSiSumberDana');
            if (inpSd && picked[0].sumber_dana && (!inpSd.value.trim() || rows.length <= 1)) {
                inpSd.value = 'Dana ' + picked[0].sumber_dana + ' Tahun Anggaran <?= $tahun; ?>';
            }
            var inpTj = document.getElementById('inpSiTujuan');
            if (inpTj && picked[0].nama_kegiatan && !inpTj.value.trim()) {
                inpTj.value = picked[0].nama_kegiatan;
            }
            this.value = '';
        });
        var inpSavePrint = document.getElementById('inpSaveAndPrintSi');
        document.getElementById('btnSiSavePrint')?.addEventListener('click', function () {
            if (inpSavePrint) inpSavePrint.value = '1';
        });
        document.getElementById('btnSiSaveDraft')?.addEventListener('click', function () {
            if (inpSavePrint) inpSavePrint.value = '0';
        });
        siForm.addEventListener('submit', function (e) {
            if (inpSavePrint && e.submitter) {
                inpSavePrint.value = e.submitter.id === 'btnSiSavePrint' ? '1' : '0';
            }
            var arr = [];
            siWrap.querySelectorAll('.si-row-item').forEach(function (row) {
                var rLinks = [];
                try { rLinks = JSON.parse(row.querySelector('.si-rkas-links')?.value || '[]') || []; } catch (_e) {}
                var objRow = {
                    nama: row.querySelector('.si-nama').value.trim(),
                    bank: row.querySelector('.si-bank').value.trim(),
                    rekening: row.querySelector('.si-rek').value.trim(),
                    jenis_transfer: row.querySelector('.si-jenis')?.value.trim() || '',
                    atas_nama: row.querySelector('.si-atas')?.value.trim() || '',
                    uraian: row.querySelector('.si-uraian').value.trim(),
                    nominal: parseInt(row.querySelector('.si-nom').value, 10) || 0
                };
                if (Array.isArray(rLinks) && rLinks.length) objRow.rkas_links = rLinks;
                arr.push(objRow);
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
        var selSpjCara = document.getElementById('selSpjCaraBayar');
        var spjCaraNote = document.getElementById('spjCaraNote');
        if (selSpjCara && spjCaraNote) {
            var refreshCaraNote = function () {
                spjCaraNote.style.display = /siplah|\bva\b/i.test(String(selSpjCara.value || '')) ? 'block' : 'none';
            };
            selSpjCara.addEventListener('change', refreshCaraNote);
            refreshCaraNote();
        }
        selTax?.addEventListener('change', applyTaxPreset);
        [inpBruto, inpPpn, inpPphN].forEach(function (el) { el?.addEventListener('input', updateSpjSummary); });

        function refreshSpjBankHint() {
            var sel = document.getElementById('selSpjRekanan');
            var hint = document.getElementById('spjBankHint');
            if (!sel || !hint) return;
            var opt = sel.options[sel.selectedIndex];
            if (!opt || sel.value === '0') {
                hint.textContent = '';
                return;
            }
            var bk = opt.getAttribute('data-bank') || '';
            var rk = opt.getAttribute('data-rekening') || '';
            var jn = opt.getAttribute('data-jenis') || '';
            var at = opt.getAttribute('data-atas') || '';
            hint.textContent = rk ? ('🏦 ' + (bk || 'Bank') + ' (' + jn + ') ' + rk + (at ? (' · a.n. ' + at) : '')) : 'Catatan: akun ini belum memiliki No. Rekening / VA.';
        }

        document.getElementById('selSpjRekanan')?.addEventListener('change', function () {
            var opt = this.options[this.selectedIndex];
            refreshSpjBankHint();
            if (!opt || this.value === '0') return;
            document.getElementById('inpSpjPenerima').value = opt.getAttribute('data-nama') || '';
            document.getElementById('inpSpjAlamat').value = opt.getAttribute('data-alamat') || '';
            document.getElementById('inpSpjNpwp').value = opt.getAttribute('data-npwp') || '';
        });
        refreshSpjBankHint();

        document.getElementById('btnSpjOpenBankModal')?.addEventListener('click', function () {
            openBankPicker(function (acc) {
                var sel = document.getElementById('selSpjRekanan');
                if (sel && acc.id_rekanan) {
                    sel.value = String(acc.id_rekanan);
                }
                document.getElementById('inpSpjPenerima').value = acc.nama_penerima || '';
                document.getElementById('inpSpjAlamat').value = acc.alamat || '';
                document.getElementById('inpSpjNpwp').value = acc.npwp || '';
                refreshSpjBankHint();
            });
        });

        function suggestSpjTaxFromRkas(first, totalBruto) {
            var rekText = ((first.kode_rekening || '') + ' ' + (first.nama_rekening || '') + ' ' + (first.uraian || '')).toLowerCase();
            if (/honor|narasumber|pelatih|juri|upah|5\.1\.02\.02\.01/.test(rekText)) {
                return { key: 'honor_21_5', msg: 'Saran pajak Honorarium/Narasumber: PPh Ps. 21 (5%).' };
            }
            if (/perjalanan\s+dinas|uang\s+harian|transport/.test(rekText)) {
                return { key: 'bebas', msg: 'Perjalanan Dinas Dalam Daerah: non-objek PPN/PPh 22.' };
            }
            if (/makan|minum|catering|katering|snack|nasi/.test(rekText)) {
                return { key: 'jasa_npwp', msg: 'Belanja Makan/Minum: cek PPh Ps. 23 Jasa Boga/Catering (2% NPWP) & PBJT.' };
            }
            if (/jasa\b|sewa\b|service|perbaikan|pemeliharaan/.test(rekText) && !/belanja\s+alat\/bahan/.test(rekText)) {
                return { key: 'jasa_npwp', msg: 'Belanja Jasa/Sewa: disarankan PPh Ps. 23 (2% NPWP).' };
            }
            if (totalBruto > 2000000) {
                return { key: 'barang_pkp_npwp', msg: 'Nominal > Rp 2.000.000: cek PPN 11% + PPh Ps. 22 (atau PMK-58 bila lewat SIPLah).' };
            }
            return { key: 'bebas', msg: 'Nominal <= Rp 2.000.000: umumnya bebas pungutan PPN/PPh 22.' };
        }

        function applyRkasSelectionToSpj(picked) {
            if (!picked || !picked.length) return;
            var first = picked[0];
            var inpKeg = document.getElementById('inpSpjKeg');
            var inpRek = document.getElementById('inpSpjRek');
            var selThp = document.getElementById('selSpjTahap');
            if (inpKeg && first.kode_kegiatan) inpKeg.value = first.kode_kegiatan + (first.nama_kegiatan ? (' — ' + first.nama_kegiatan) : '');
            if (inpRek && first.kode_rekening) inpRek.value = first.kode_rekening + (first.nama_rekening ? (' — ' + first.nama_rekening) : '');
            if (selThp && first.sumber_dana) {
                var foundOpt = Array.prototype.find.call(selThp.options, function (o) { return o.value === first.sumber_dana; });
                if (!foundOpt) {
                    var no = document.createElement('option');
                    no.value = first.sumber_dana;
                    no.textContent = first.sumber_dana;
                    selThp.insertBefore(no, selThp.firstChild);
                }
                selThp.value = first.sumber_dana;
            }
            var urText = picked.length === 1
                ? picked[0].uraian
                : ((first.nama_rekening ? first.nama_rekening + ' (' : '') + picked.slice(0, 3).map(function (p) { return p.uraian; }).join(', ') + (picked.length > 3 ? ', dll' : '') + (first.nama_rekening ? ')' : ''));
            document.getElementById('inpSpjUraian').value = urText;
            spjWrap.innerHTML = '';
            var links = [];
            var totalNom = 0;
            picked.forEach(function (it) {
                var nom = rkasNominalSisa(it, null, null, true);
                totalNom += nom;
                addSpjItemRow({
                    nama: (it.kode_item ? (it.kode_item + '. ') : '') + it.uraian,
                    qty: 1,
                    satuan: 'paket',
                    harga: nom
                });
                if (it.id_rkas) links.push({ id_rkas: parseInt(it.id_rkas, 10), nominal: nom });
            });
            var hidLk = document.getElementById('spjRkasLinksJson');
            if (hidLk) hidLk.value = links.length ? JSON.stringify(links) : '';
            syncSpjItemsToBruto();

            var rec = suggestSpjTaxFromRkas(first, totalNom);
            if (selTax && rec.key && !(parseInt(inpPpn.value || '0', 10) > 0) && !(parseInt(inpPphN.value || '0', 10) > 0)) {
                var hasPreset = Array.prototype.some.call(selTax.options, function (o) { return o.value === rec.key; });
                if (hasPreset) {
                    selTax.value = rec.key;
                    applyTaxPreset();
                }
            }
            var note = document.getElementById('spjQuickPickNote');
            if (note) {
                var rBln = parseInt(first.bulan || 0, 10) || 0;
                var bName = rkasBulanLabel(rBln, false);
                var rSrc = String(first.sumber_dana || 'BOSP');
                note.innerHTML = '<strong style="color:#059669">✓ Dimuat ' + picked.length + ' item RAPBS (' + fmtRp(totalNom) + ')</strong>'
                    + ' · <span class="bp-pill info" style="font-size:10.5px">💼 ' + escAttr(rSrc) + '</span>'
                    + ' <span class="bp-pill ' + (rBln > 0 ? 'ok' : 'info') + '" style="font-size:10.5px">📅 ' + escAttr(bName) + '</span> '
                    + (rBln >= 1 && rBln <= 12 ? '<button type="button" class="bp-btn muted sm" id="btnSpjSyncDateBulan" style="height:22px;font-size:10.5px;margin:0 4px">📅 Pakai Tgl ' + escAttr(bName) + '</button>' : '')
                    + '— ' + escAttr(rec.msg);
                document.getElementById('btnSpjSyncDateBulan')?.addEventListener('click', function () {
                    var tglInp = spjForm.querySelector('input[name="tanggal"]');
                    if (!tglInp) return;
                    var curParts = String(tglInp.value || '').split('-');
                    var day = parseInt(curParts[2] || '15', 10) || 15;
                    day = Math.max(1, Math.min(28, day));
                    var mm = (rBln < 10 ? '0' : '') + rBln;
                    var dd = (day < 10 ? '0' : '') + day;
                    tglInp.value = '<?= (int)$tahun; ?>-' + mm + '-' + dd;
                });
            }
        }

        document.getElementById('selSpjQuickPaket')?.addEventListener('change', function () {
            var picked = findRkasByIdsCsv(this.value);
            if (picked.length) applyRkasSelectionToSpj(picked);
            this.value = '';
        });

        document.getElementById('selSpjQuickItem')?.addEventListener('change', function () {
            var picked = findRkasByIdsCsv(this.value);
            if (picked.length) applyRkasSelectionToSpj(picked);
            this.value = '';
        });

        document.getElementById('btnSpjOpenRkasModal')?.addEventListener('click', function () {
            openRkasPicker('spj', function (picked) {
                applyRkasSelectionToSpj(picked);
            });
        });

        var inpSpjSavePrint = document.getElementById('inpSaveAndPrintSpj');
        document.getElementById('btnSpjSavePrint')?.addEventListener('click', function () {
            if (inpSpjSavePrint) inpSpjSavePrint.value = '1';
        });
        document.getElementById('btnSpjSaveDraft')?.addEventListener('click', function () {
            if (inpSpjSavePrint) inpSpjSavePrint.value = '0';
        });

        spjForm.addEventListener('submit', function (e) {
            if (inpSpjSavePrint && e.submitter) {
                inpSpjSavePrint.value = e.submitter.id === 'btnSpjSavePrint' ? '1' : '0';
            }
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

        function filterSpjTable() {
            var q = (document.getElementById('spjSearch')?.value || '').trim().toLowerCase();
            var fp = (document.getElementById('spjFiltPajak')?.value || '').trim();
            document.querySelectorAll('#spjTable tbody tr[data-search]').forEach(function (tr) {
                var ok = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1)
                    && (!fp || tr.getAttribute('data-pajak') === fp);
                tr.style.display = ok ? '' : 'none';
            });
        }
        document.getElementById('spjSearch')?.addEventListener('input', filterSpjTable);
        document.getElementById('spjFiltPajak')?.addEventListener('change', filterSpjTable);

        function updateSpjBulkBar() {
            var ids = [];
            var sum = 0;
            document.querySelectorAll('.chk-spj-row:checked').forEach(function (c) {
                ids.push(c.value);
                sum += parseInt(c.getAttribute('data-nom') || '0', 10) || 0;
            });
            var bar = document.getElementById('spjBulkBar');
            if (!bar) return;
            if (ids.length > 0) {
                bar.style.display = 'flex';
                document.getElementById('spjSelCount').textContent = ids.length;
                document.getElementById('spjSelSum').textContent = fmtRp(sum);
                var csv = ids.join(',');
                document.getElementById('btnSpjBulkCetak').href = 'cetak.php?doc=paket_spj&ids=' + encodeURIComponent(csv);
                document.getElementById('btnSpjBulkSi').href = '?tab=si&tahun=<?= $tahun; ?>&from_trx_ids=' + encodeURIComponent(csv);
                var delCsv = document.getElementById('spjBulkDelCsv');
                if (delCsv) delCsv.value = csv;
            } else {
                bar.style.display = 'none';
            }
        }
        document.querySelectorAll('.chk-spj-row').forEach(function (c) { c.addEventListener('change', updateSpjBulkBar); });
        document.getElementById('chkSpjAll')?.addEventListener('change', function () {
            var v = this.checked;
            document.querySelectorAll('#spjTable tbody tr[data-search]').forEach(function (tr) {
                if (tr.style.display !== 'none') {
                    var c = tr.querySelector('.chk-spj-row');
                    if (c) c.checked = v;
                }
            });
            updateSpjBulkBar();
        });
        document.getElementById('btnSpjClearSel')?.addEventListener('click', function () {
            document.querySelectorAll('.chk-spj-row, #chkSpjAll').forEach(function (c) { c.checked = false; });
            updateSpjBulkBar();
        });
    }

    /* Quick preset penerimaan BKU & Modal Setor Pajak NTPN */
    document.querySelectorAll('.bku-preset-in').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var th = this.getAttribute('data-tahap') || 'Tahap 1';
            var nom = this.getAttribute('data-nom') || '0';
            var ur = this.getAttribute('data-ur') || '';
            var frmIn = document.getElementById('inpBkuMasukNom')?.closest('form');
            if (frmIn) {
                var sEl = frmIn.querySelector('select[name="tahap"]');
                if (sEl) sEl.value = th;
            }
            var nEl = document.getElementById('inpBkuMasukNom');
            var uEl = document.getElementById('inpBkuMasukUr');
            if (nEl) nEl.value = nom;
            if (uEl && ur) uEl.value = ur;
        });
    });

    var pajakModalBg = document.getElementById('pajakSetorModal');
    document.querySelectorAll('.btn-setor-pajak').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('pjkModalTrxId').value = this.getAttribute('data-id') || '0';
            document.getElementById('pjkModalNtpn').value = this.getAttribute('data-ntpn') || '';
            document.getElementById('pjkModalInfo').innerHTML =
                'Bukti: <strong>' + escAttr(this.getAttribute('data-bukti') || '') + '</strong> · Nominal Pajak: <strong>' + escAttr(this.getAttribute('data-pjk') || '') + '</strong>';
            pajakModalBg?.classList.add('open');
            setTimeout(function () { document.getElementById('pjkModalNtpn')?.focus(); }, 60);
        });
    });
    document.getElementById('btnClosePajakModal')?.addEventListener('click', function () { pajakModalBg?.classList.remove('open'); });
    document.getElementById('btnCancelPajakModal')?.addEventListener('click', function () { pajakModalBg?.classList.remove('open'); });
    pajakModalBg?.addEventListener('click', function (e) { if (e.target === pajakModalBg) pajakModalBg.classList.remove('open'); });

    /* === TAB 3: IMPORT BKU ARKAS (PDF + EXCEL) & EXPORT BKU === */
    var bkuPreviewCandidates = [];

    function syncArkasRowsFromCheckboxes() {
        var tb = document.getElementById('arkasPreviewTbody');
        var hid = document.getElementById('arkasRowsJson');
        var btn = document.getElementById('btnConfirmImportArkas');
        if (!tb || !hid) return;
        var chosen = [];
        var cntIn = 0, cntOut = 0, sumIn = 0, sumOut = 0;
        tb.querySelectorAll('.chk-bku-row').forEach(function (chk) {
            if (!chk.checked) return;
            var idx = parseInt(chk.getAttribute('data-idx') || '-1', 10);
            var row = bkuPreviewCandidates[idx];
            if (!row || !row.jenis || (parseInt(row.nominal, 10) || 0) <= 0) return;
            chosen.push(row);
            if (row.jenis === 'terima') {
                cntIn++;
                sumIn += (parseInt(row.nominal, 10) || 0);
            } else {
                cntOut++;
                sumOut += (parseInt(row.nominal, 10) || 0);
            }
        });
        hid.value = JSON.stringify(chosen);
        if (btn) {
            btn.disabled = chosen.length === 0;
            btn.textContent = chosen.length > 0
                ? ('✓ Konfirmasi Impor ' + chosen.length + ' Baris (Masuk ' + cntIn + ' · Belanja ' + cntOut + ')')
                : 'Pilih minimal 1 baris transaksi';
        }
    }

    function renderArkasBkuPreview(res) {
        var box = document.getElementById('arkasPreviewBox');
        var msg = document.getElementById('arkasPreviewMsg');
        var warnEl = document.getElementById('arkasReconWarn');
        var tblWrap = document.getElementById('arkasPreviewTblWrap');
        var tb = document.getElementById('arkasPreviewTbody');
        var meta = (res && res.meta) ? res.meta : {};
        var rows = Array.isArray(res && res.rows) ? res.rows : [];
        if (!box || !msg || !tb) return;

        bkuPreviewCandidates = [];
        tb.innerHTML = '';

        var metaHid = document.getElementById('bkuMetaJson');
        if (metaHid) metaHid.value = JSON.stringify(meta);

        var selSrc = document.getElementById('selArkasSumber');
        if (selSrc && meta.sumber_dana) {
            var optMatch = Array.prototype.find.call(selSrc.options, function (o) { return o.value === meta.sumber_dana; });
            if (optMatch) selSrc.value = meta.sumber_dana;
        }

        var lblPej = document.getElementById('lblSyncPejabatBku');
        var txtPej = document.getElementById('txtSyncPejabatBku');
        if (lblPej && txtPej) {
            if (meta.bendahara_nama || meta.kepsek_nama) {
                lblPej.style.display = 'inline-flex';
                txtPej.textContent = 'Sinkronkan Pejabat BKU (Kepsek: ' + (meta.kepsek_nama || '-') + ' · Bendahara: ' + (meta.bendahara_nama || '-') + ')';
            } else {
                lblPej.style.display = 'none';
            }
        }

        var blnNm = meta.bulan ? rkasBulanLabel(meta.bulan, false) : '';
        var pdfIn = parseInt(meta.total_pdf_penerimaan || 0, 10) || 0;
        var pdfOut = parseInt(meta.total_pdf_pengeluaran || 0, 10) || 0;
        var parsIn = parseInt(meta.total_parsed_penerimaan || 0, 10) || 0;
        var parsOut = parseInt(meta.total_parsed_pengeluaran || 0, 10) || 0;
        var selIn = pdfIn > 0 ? (pdfIn - parsIn) : 0;
        var selOut = pdfOut > 0 ? (pdfOut - parsOut) : 0;
        var isMatchAll = (pdfIn > 0 || pdfOut > 0) ? (selIn === 0 && selOut === 0) : true;

        var catBadgeMap = {
            terima: '<span class="bp-pill ok">MASUK BKU</span>',
            belanja: '<span class="bp-pill info">BELANJA → SPJ</span>',
            pajak_pungut: '<span class="bp-pill warn">Pungut Pajak</span>',
            pajak_setor: '<span class="bp-pill warn">Setor Pajak</span>',
            saldo_awal: '<span class="bp-pill muted">Saldo Awal</span>',
            mutasi_kas: '<span class="bp-pill muted">Mutasi Kas</span>',
            bunga_bank: '<span class="bp-pill muted">Bunga Bank</span>',
            bunga_pajak: '<span class="bp-pill muted">Pajak Bunga</span>',
            zero: '<span class="bp-pill muted">Nol (Diabaikan)</span>',
        };

        var cntImportable = 0;
        rows.forEach(function (r, idx) {
            var kat = r.kategori || (r.jenis === 'terima' ? 'terima' : (r.jenis === 'belanja' ? 'belanja' : 'zero'));
            var jns = r.jenis_trx || r.jenis || '';
            var nom = parseInt(r.nominal || 0, 10) || 0;
            var canImport = (jns === 'terima' || jns === 'belanja') && nom > 0;
            var isDup = !!r.already_exists;
            var checked = (typeof r.include_default === 'boolean') ? (r.include_default && !isDup) : (canImport && !isDup);

            bkuPreviewCandidates[idx] = {
                jenis: jns,
                tanggal: r.tanggal || '<?= date('Y-m-d'); ?>',
                no_bukti: r.no_bukti || '',
                kode_kegiatan: r.kode_kegiatan || '',
                kode_rekening: r.kode_rekening || '',
                uraian: r.uraian || '',
                nominal: nom,
                is_siplah: !!r.is_siplah,
                cara_bayar: r.is_siplah ? 'SIPLah Transfer' : (r.cara_bayar || 'Non-Tunai / Bank'),
                ppn: parseInt(r.ppn || 0, 10) || 0,
                pph_jenis: r.pph_jenis || '',
                pph_nilai: parseInt(r.pph_nilai || 0, 10) || 0,
                status_pajak: r.status_pajak || 'none',
            };
            if (checked) cntImportable++;

            var taxInf = ((parseInt(r.ppn || 0, 10) + parseInt(r.pph_nilai || 0, 10)) > 0)
                ? ('<div><small style="color:#d97706">🏛️ Pajak terdeteksi: PPN ' + fmtRp(r.ppn || 0) + (r.pph_nilai ? (' · ' + escAttr(r.pph_jenis || 'PPh') + ' ' + fmtRp(r.pph_nilai)) : '') + ' (' + escAttr(r.status_pajak || '') + ')</small></div>')
                : '';

            var tr = document.createElement('tr');
            if (!canImport || isDup) tr.style.opacity = '0.68';
            tr.innerHTML =
                '<td>' + (canImport ? ('<input type="checkbox" class="chk-bku-row" data-idx="' + idx + '" ' + (checked ? 'checked' : '') + '>') : '-') + '</td>'
                + '<td style="white-space:nowrap"><strong>' + escAttr(r.no_bukti || '-') + '</strong><div><small>' + escAttr(r.tanggal || '-') + '</small></div></td>'
                + '<td>' + (catBadgeMap[kat] || '<span class="bp-pill">' + escAttr(kat) + '</span>')
                + (r.is_siplah ? ' <span class="bp-pill info" style="font-size:10px">🛒 SIPLah · Tanpa A2</span>' : '')
                + (isDup ? ' <span class="bp-pill ok" style="font-size:10px">✓ Sudah Ada</span>' : '') + '</td>'
                + '<td><strong>' + escAttr(r.uraian || '-') + '</strong>'
                + ((r.kode_kegiatan || r.kode_rekening) ? ('<div><small style="font-family:monospace">' + escAttr(r.kode_kegiatan || '-') + (r.kode_rekening ? (' · ' + r.kode_rekening) : '') + '</small></div>') : '')
                + taxInf + '</td>'
                + '<td class="bp-num"><strong>' + fmtRp(nom > 0 ? nom : ((r.penerimaan || 0) + (r.pengeluaran || 0))) + '</strong></td>';
            var cbEl = tr.querySelector('.chk-bku-row');
            if (cbEl) cbEl.addEventListener('change', syncArkasRowsFromCheckboxes);
            tb.appendChild(tr);
        });

        var headerInfo = '<strong>📋 BKU ' + escAttr(blnNm ? ('Bulan ' + blnNm + ' ') : '') + 'TA ' + escAttr(meta.tahun || '<?= $tahun; ?>') + '</strong>'
            + (meta.sumber_raw ? (' · <span>' + escAttr(meta.sumber_raw) + '</span>') : '')
            + ' · Terbaca <strong>' + rows.length + ' baris</strong> (siap impor: <strong>' + cntImportable + '</strong>)';
        if (pdfIn > 0 || pdfOut > 0) {
            headerInfo += ' <span class="bp-pill ' + (isMatchAll ? 'ok' : 'warn') + '">'
                + (isMatchAll ? ('✓ Cocok 100% dgn PDF (Masuk ' + fmtRp(pdfIn) + ' · Keluar ' + fmtRp(pdfOut) + ')') : ('⚠️ Selisih dgn PDF (Masuk: ' + fmtRp(selIn) + ' · Keluar: ' + fmtRp(selOut) + ')'))
                + '</span>';
        }
        msg.innerHTML = headerInfo;

        if (warnEl) {
            if (!isMatchAll && (pdfIn > 0 || pdfOut > 0)) {
                warnEl.style.display = 'block';
                warnEl.innerHTML = '⚠️ <strong>Peringatan Rekonsiliasi BKU:</strong> Total yang terekstrak berbeda dari ringkasan PDF (PDF: Masuk ' + fmtRp(pdfIn) + ', Keluar ' + fmtRp(pdfOut) + ' | Ekstrak: Masuk ' + fmtRp(parsIn) + ', Keluar ' + fmtRp(parsOut) + '). Periksa kembali pratinjau baris sebelum menyimpan.';
            } else {
                warnEl.style.display = 'none';
            }
        }

        if (tblWrap) tblWrap.style.display = rows.length ? 'block' : 'none';
        var chkAllB = document.getElementById('chkBkuPrevAll');
        if (chkAllB) {
            chkAllB.checked = cntImportable > 0;
            chkAllB.onchange = function () {
                tb.querySelectorAll('.chk-bku-row').forEach(function (c) { c.checked = chkAllB.checked; });
                syncArkasRowsFromCheckboxes();
            };
        }
        syncArkasRowsFromCheckboxes();
        box.style.display = 'block';
    }

    async function extractBkuFromPdfFile(f) {
        var json = null;
        try {
            await ensurePdfJsLoaded();
            var pages = await extractPagesViaPdfJs(f, 0);
            var hasText = pages.some(function (pg) { return Array.isArray(pg) && pg.length > 0; });
            if (hasText) {
                var fd2 = new FormData();
                fd2.append('csrf_token', CSRF_TOKEN);
                fd2.append('parse_mode', 'pages');
                fd2.append('pages_json', JSON.stringify(pages));
                var resp2 = await fetch('?ajax=preview_bku&tahun=<?= (int)$tahun; ?>', { method: 'POST', body: fd2 });
                json = await resp2.json();
                if (json && json.ok) return json;
            }
        } catch (_eJs) {}
        var fd = new FormData();
        fd.append('csrf_token', CSRF_TOKEN);
        fd.append('parse_mode', 'pdf');
        fd.append('bku_file', f);
        var resp = await fetch('?ajax=preview_bku&tahun=<?= (int)$tahun; ?>', { method: 'POST', body: fd });
        var phpJson = await resp.json();
        if (phpJson && phpJson.ok) return phpJson;
        throw new Error((phpJson && phpJson.error) || (json && json.error) || 'Gagal membaca file PDF BKU ARKAS.');
    }

    async function handleBkuPdfSelected() {
        var fInp = document.getElementById('arkasExcelFile');
        var stEl = document.getElementById('arkasParseStatus');
        var showBkuStatus = function (html, isErr) {
            if (!stEl) return;
            stEl.style.display = 'block';
            stEl.className = 'bp-alert ' + (isErr ? 'error' : 'success');
            stEl.innerHTML = html;
        };
        if (!fInp || !fInp.files || !fInp.files[0]) {
            alert('Pilih file PDF BKU hasil ekspor ARKAS (.pdf) terlebih dahulu.');
            return;
        }
        var f = fInp.files[0];
        var ext = (f.name.split('.').pop() || '').toLowerCase();
        if (ext !== 'pdf' && f.type !== 'application/pdf') {
            showBkuStatus('❌ Format file harus <strong>.pdf</strong> (PDF Buku Kas Umum hasil ekspor ARKAS).', true);
            return;
        }
        showBkuStatus('⏳ Membaca koordinat PDF BKU ARKAS &amp; mengecek saldo/duplikat...', false);
        try {
            var resPdf = await extractBkuFromPdfFile(f);
            if (stEl) stEl.style.display = 'none';
            renderArkasBkuPreview(resPdf);
        } catch (errPdf) {
            showBkuStatus('❌ ' + escAttr(errPdf.message || 'Gagal membaca PDF BKU ARKAS.'), true);
        }
    }
    document.getElementById('arkasExcelFile')?.addEventListener('change', function () {
        if (this.files && this.files[0]) handleBkuPdfSelected();
    });
    document.getElementById('btnPreviewArkas')?.addEventListener('click', handleBkuPdfSelected);

    document.getElementById('btnExportBkuXlsx')?.addEventListener('click', async function () {
        try {
            await ensureXlsxLoaded();
        } catch (errXl) {
            alert(errXl.message || 'Library Excel belum termuat.');
            return;
        }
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
    function recalcKasSelisih() {
        var buku = parseInt(document.getElementById('kasBukuVal')?.getAttribute('data-val') || '0', 10) || 0;
        var bank = parseInt(document.getElementById('inpKasBank')?.value || '0', 10) || 0;
        var tunai = parseInt(document.getElementById('inpKasTunai')?.value || '0', 10) || 0;
        var sel = buku - (bank + tunai);
        var lbl = document.getElementById('lblKasSelisih');
        if (lbl) {
            lbl.textContent = sel === 0 ? 'Rp 0 (Nihil — Seimbang)' : fmtRp(sel);
            lbl.style.color = sel === 0 ? '#059669' : '#dc2626';
        }
    }
    document.querySelectorAll('.kas-inp').forEach(function (inp) {
        inp.addEventListener('input', recalcKasSelisih);
    });
    recalcKasSelisih();

    /* === TAB 5: PICK BENDAHARA DARI GURU === */
    document.getElementById('selPickBendahara')?.addEventListener('change', function () {
        if (!this.value) return;
        try {
            var g = JSON.parse(this.value);
            document.getElementById('inpBendNama').value = g.nama || '';
            document.getElementById('inpBendNip').value = g.nip || '';
        } catch (_e) {}
    });

    /* === 1-KLIK KONTEKS & DATA LIVE UNTUK GEMINI AI === */
    var gemModalBg = document.getElementById('geminiContextModal');
    var gemTxt = document.getElementById('txtGeminiContext');
    var gemAsk = document.getElementById('inpGeminiAsk');
    var gemNotice = document.getElementById('geminiCopyNotice');
    var GEMINI_BASE_PREFIX = <?= json_encode((string)preg_replace('/\[Tulis pertanyaan[^\n]*$/', '', $geminiCtxBase), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;

    function composeGeminiText() {
        var q = (gemAsk?.value || '').trim();
        return GEMINI_BASE_PREFIX + (q !== '' ? q : '[Tulis pertanyaan atau pekerjaan BOSP/SPJ yang ingin dibantu di sini]');
    }

    async function copyGeminiToClipboard(showMsg) {
        if (!gemTxt) return false;
        var val = gemTxt.value;
        var ok = false;
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(val);
                ok = true;
            }
        } catch (_e) {}
        if (!ok) {
            try {
                gemTxt.focus();
                gemTxt.select();
                gemTxt.setSelectionRange(0, val.length);
                ok = document.execCommand('copy');
            } catch (_e2) {}
        }
        if (gemNotice && showMsg) {
            gemNotice.className = 'bp-alert ' + (ok ? 'success' : 'error');
            gemNotice.innerHTML = ok
                ? '✓ <strong>Tersalin ke Clipboard!</strong> Buka chat Gemini AI (<code>gemini.google.com</code>) lalu tekan <strong>Ctrl+V</strong>.'
                : 'ℹ️ Klik di dalam kotak teks di bawah → tekan <strong>Ctrl+A</strong> lalu <strong>Ctrl+C</strong>, kemudian paste di Gemini AI.';
        }
        return ok;
    }

    document.getElementById('btnOpenGeminiContext')?.addEventListener('click', function () {
        if (!gemModalBg) return;
        if (gemTxt) gemTxt.value = composeGeminiText();
        gemModalBg.classList.add('open');
        copyGeminiToClipboard(true);
    });
    gemAsk?.addEventListener('input', function () {
        if (gemTxt) gemTxt.value = composeGeminiText();
    });
    document.getElementById('btnCopyGeminiCtx')?.addEventListener('click', function () {
        copyGeminiToClipboard(true);
    });
    document.getElementById('btnDownloadGeminiCtx')?.addEventListener('click', function () {
        var txt = gemTxt ? gemTxt.value : composeGeminiText();
        var blob = new Blob([txt], { type: 'text/markdown;charset=utf-8' });
        var url = URL.createObjectURL(blob);
        var a = document.createElement('a');
        a.href = url;
        a.download = 'konteks-bosp-sicibu-TA<?= (int)$tahun; ?>.md';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 1500);
    });
    document.getElementById('btnCloseGeminiModal')?.addEventListener('click', function () {
        gemModalBg?.classList.remove('open');
    });
    gemModalBg?.addEventListener('click', function (e) {
        if (e.target === gemModalBg) gemModalBg.classList.remove('open');
    });
    /* === MODE SIMPEL OPS: DAFTAR KERJA & 1-KOTAK SMART PDF === */
    var opsPaneBku = document.getElementById('opsPaneBkuSpj');
    var opsPaneRkas = document.getElementById('opsPaneRkasPlan');
    var opsSearchInp = document.getElementById('opsChecklistSearch');
    function filterOpsChecklist() {
        var q = (opsSearchInp?.value || '').trim().toLowerCase();
        [opsPaneBku, opsPaneRkas].forEach(function (pane) {
            if (!pane) return;
            pane.querySelectorAll('tbody tr[data-ops-search]').forEach(function (tr) {
                var hay = tr.getAttribute('data-ops-search') || '';
                tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }
    document.querySelectorAll('.ops-list-switch').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = this.getAttribute('data-target');
            document.querySelectorAll('.ops-list-switch').forEach(function (b) {
                if (b === btn) b.classList.remove('muted');
                else b.classList.add('muted');
            });
            if (opsPaneBku) opsPaneBku.style.display = (target === 'bku_spj') ? '' : 'none';
            if (opsPaneRkas) opsPaneRkas.style.display = (target === 'rkas_plan') ? '' : 'none';
            filterOpsChecklist();
        });
    });
    opsSearchInp?.addEventListener('input', filterOpsChecklist);

    var opsSmartInp = document.getElementById('opsSmartPdfInp');
    var opsSmartStatus = document.getElementById('opsSmartStatus');
    var opsSmartCard = document.getElementById('opsSmartResultCard');
    var opsSmartTitle = document.getElementById('opsSmartTitle');
    var opsSmartBody = document.getElementById('opsSmartBody');
    document.getElementById('btnOpsCloseSmart')?.addEventListener('click', function () {
        if (opsSmartCard) opsSmartCard.style.display = 'none';
    });

    function showOpsSmartStatus(html, isErr) {
        if (!opsSmartStatus) return;
        opsSmartStatus.style.display = 'block';
        opsSmartStatus.className = 'bp-alert ' + (isErr ? 'error' : 'success');
        opsSmartStatus.innerHTML = html;
    }

    async function extractSmartPdf(file) {
        var jsErr = '';
        try {
            await ensurePdfJsLoaded();
            var pages = await extractPagesViaPdfJs(file, 0);
            var hasText = pages.some(function (pg) { return Array.isArray(pg) && pg.length > 0; });
            if (hasText) {
                var fdJs = new FormData();
                fdJs.append('csrf_token', CSRF_TOKEN);
                fdJs.append('parse_mode', 'pages');
                fdJs.append('pages_json', JSON.stringify(pages));
                var rJs = await fetch('?ajax=preview_smart_pdf&tahun=<?= (int)$tahun; ?>', { method: 'POST', body: fdJs });
                var jJs = await rJs.json();
                if (jJs && jJs.ok) return jJs;
                jsErr = (jJs && jJs.error) || '';
            }
        } catch (eJs) {
            jsErr = (eJs && eJs.message) || '';
        }
        var fdPhp = new FormData();
        fdPhp.append('csrf_token', CSRF_TOKEN);
        fdPhp.append('parse_mode', 'pdf');
        fdPhp.append('smart_file', file);
        var rPhp = await fetch('?ajax=preview_smart_pdf&tahun=<?= (int)$tahun; ?>', { method: 'POST', body: fdPhp });
        var jPhp = await rPhp.json();
        if (jPhp && jPhp.ok) return jPhp;
        throw new Error((jPhp && jPhp.error) || jsErr || 'Isi PDF tidak dapat dikenali. Pastikan PDF asli ekspor ARKAS / SIPLah (bukan hasil scan foto).');
    }

    function renderOpsSmartResult(json, fileName) {
        if (!opsSmartCard || !opsSmartTitle || !opsSmartBody) return;
        var docType = json.doc_type || 'rkas';
        var meta = json.meta || {};
        opsSmartBody.innerHTML = '';

        if (docType === 'bku') {
            var rows = Array.isArray(json.rows) ? json.rows : [];
            var blnBku = meta.bulan ? rkasBulanLabel(meta.bulan, false) : '';
            var srcBku = meta.sumber_dana || '<?= bosp_h($sumber !== 'Semua' ? $sumber : 'BOSP Reguler'); ?>';
            var importRows = [];
            var dupCnt = 0;
            rows.forEach(function (r) {
                var jns = r.jenis_trx || r.jenis || '';
                var nom = parseInt(r.nominal || 0, 10) || 0;
                var canImp = (jns === 'terima' || jns === 'belanja') && nom > 0;
                if (r.already_exists) {
                    if (canImp) dupCnt++;
                    return;
                }
                if (canImp && r.include_default !== false) {
                    importRows.push({
                        jenis: jns,
                        tanggal: r.tanggal || '<?= date('Y-m-d'); ?>',
                        no_bukti: r.no_bukti || '',
                        kode_kegiatan: r.kode_kegiatan || '',
                        kode_rekening: r.kode_rekening || '',
                        uraian: r.uraian || '',
                        nominal: nom,
                        is_siplah: !!r.is_siplah,
                        cara_bayar: r.is_siplah ? 'SIPLah Transfer' : (r.cara_bayar || 'Non-Tunai / Bank'),
                        ppn: parseInt(r.ppn || 0, 10) || 0,
                        pph_jenis: r.pph_jenis || '',
                        pph_nilai: parseInt(r.pph_nilai || 0, 10) || 0,
                        status_pajak: r.status_pajak || 'none'
                    });
                }
            });
            var cntOut = importRows.filter(function (x) { return x.jenis === 'belanja'; }).length;
            var cntIn = importRows.filter(function (x) { return x.jenis === 'terima'; }).length;
            var pdfIn = parseInt(meta.total_pdf_penerimaan || 0, 10) || 0;
            var pdfOut = parseInt(meta.total_pdf_pengeluaran || 0, 10) || 0;

            opsSmartTitle.innerHTML = '📒 Terdeteksi: PDF BKU ' + escAttr(blnBku ? ('Bulan ' + blnBku + ' ') : '') + 'TA ' + escAttr(meta.tahun || '<?= (int)$tahun; ?>');
            var infoHtml = '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px">'
                + '<span class="bp-pill ok">📄 ' + escAttr(fileName) + '</span>'
                + '<span class="bp-pill info">' + rows.length + ' baris terbaca</span>'
                + '<span class="bp-pill ' + (importRows.length ? 'ok' : 'warn') + '">' + importRows.length + ' transaksi baru (' + cntIn + ' masuk, ' + cntOut + ' belanja SPJ)</span>'
                + (dupCnt > 0 ? '<span class="bp-pill muted">' + dupCnt + ' sudah ada di sistem (otomatis dilewati)</span>' : '')
                + (pdfIn > 0 ? '<span class="bp-pill muted">Penerimaan: ' + fmtRp(pdfIn) + '</span>' : '')
                + (pdfOut > 0 ? '<span class="bp-pill muted">Pengeluaran: ' + fmtRp(pdfOut) + '</span>' : '')
                + '</div>';

            var previewRowsHtml = '';
            (importRows.length ? importRows : rows).slice(0, 8).forEach(function (rw) {
                var nmVal = parseInt(rw.nominal || rw.penerimaan || rw.pengeluaran || 0, 10) || 0;
                var jTxt = (rw.jenis === 'terima' || rw.jenis_trx === 'terima') ? 'Penerimaan' : 'Belanja SPJ';
                previewRowsHtml += '<tr><td style="white-space:nowrap"><strong>' + escAttr(rw.no_bukti || '-') + '</strong><br><small>' + escAttr(rw.tanggal || '-') + '</small></td>'
                    + '<td><span class="bp-pill ' + (jTxt === 'Penerimaan' ? 'ok' : 'info') + '" style="font-size:10.5px">' + jTxt + '</span>'
                    + (rw.is_siplah ? ' <span class="bp-pill info" style="font-size:10px">SIPLah</span>' : '')
                    + (rw.already_exists ? ' <span class="bp-pill muted" style="font-size:10px">Sudah Ada</span>' : '') + '</td>'
                    + '<td>' + escAttr(rw.uraian || '-') + '</td>'
                    + '<td class="bp-num"><strong>' + fmtRp(nmVal) + '</strong></td></tr>';
            });
            if (!previewRowsHtml) previewRowsHtml = '<tr><td colspan="4" style="text-align:center;opacity:.75">Semua transaksi BKU dari file ini sudah tersimpan sebelumnya.</td></tr>';

            opsSmartBody.innerHTML = infoHtml
                + '<div class="bp-tbl-wrap" style="margin-bottom:12px"><table class="bp-tbl" style="font-size:12px"><thead><tr><th>Bukti / Tgl</th><th>Jenis</th><th>Uraian</th><th class="bp-num">Nominal</th></tr></thead><tbody>'
                + previewRowsHtml + '</tbody></table></div>'
                + '<form method="post" id="opsSmartBkuForm">'
                + '  <input type="hidden" name="csrf_token" value="' + escAttr(CSRF_TOKEN) + '">'
                + '  <input type="hidden" name="aksi" value="import_arkas">'
                + '  <input type="hidden" name="active_tab" value="ops">'
                + '  <input type="hidden" name="ui_mode" value="simple">'
                + '  <input type="hidden" name="skip_duplicates" value="1">'
                + '  <input type="hidden" name="sync_pejabat_bku" value="1">'
                + '  <input type="hidden" name="bku_meta_json" value="' + escAttr(JSON.stringify(meta)) + '">'
                + '  <input type="hidden" name="arkas_rows_json" value="' + escAttr(JSON.stringify(importRows)) + '">'
                + '  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">'
                + '    <div class="bp-field" style="margin:0;min-width:190px"><label>Sumber Dana BKU</label><input class="bp-fc" name="arkas_sumber" value="' + escAttr(srcBku) + '" style="min-height:36px"></div>'
                + (importRows.length > 0
                    ? '<button type="submit" class="bp-btn save">💾 Simpan ' + importRows.length + ' Transaksi BKU Baru ke Aplikasi</button>'
                    : '<a class="bp-btn muted" href="?tab=bku&amp;ui=full&amp;tahun=<?= (int)$tahun; ?>">Buka Rincian Tab BKU</a>')
                + '  </div>'
                + '</form>';
        } else if (docType === 'invoice') {
            var invItems = Array.isArray(json.items) ? json.items : [];
            var matchedCnt = invItems.filter(function (it) { return parseInt(it.match_score || 0, 10) > 0; }).length;
            var totalInv = invItems.reduce(function (acc, it) { return acc + (parseInt(it.subtotal || 0, 10) || 0); }, 0);
            var srcInv = meta.tahap || '<?= bosp_h($sumber !== 'Semua' ? $sumber : 'BOSP Reguler'); ?>';

            opsSmartTitle.innerHTML = '🛒 Terdeteksi: Invoice SIPLah · ' + escAttr(meta.penyedia_nama || 'Penyedia');
            var invRowsHtml = '';
            invItems.slice(0, 8).forEach(function (it, idx) {
                var isMatch = parseInt(it.match_score || 0, 10) > 0;
                invRowsHtml += '<tr><td>' + (idx + 1) + '</td><td><strong>' + escAttr(it.nama || '-') + '</strong><div><small>'
                    + (isMatch ? ('✓ Cocok RKAS: ' + escAttr(it.uraian_rkas || it.nama_rekening || it.kode_rekening)) : 'Belum cocok otomatis dgn item RAPBS')
                    + '</small></div></td><td>' + escAttr(it.qty || 1) + ' ' + escAttr(it.satuan || 'pcs') + '</td><td class="bp-num"><strong>' + fmtRp(it.subtotal || 0) + '</strong></td></tr>';
            });

            var invPayload = [{
                tanggal: meta.tanggal || '<?= date('Y-m-d'); ?>',
                tahap: srcInv,
                no_invoice: meta.no_invoice || '',
                id_rekanan: parseInt(meta.id_rekanan || 0, 10) || 0,
                penerima_nama: meta.penyedia_nama || 'Penyedia SIPLah',
                penerima_alamat: meta.penyedia_alamat || '',
                penerima_hp: meta.penyedia_hp || '',
                penerima_npwp: meta.penyedia_npwp || '',
                nama_bank: meta.bank_nama || 'Bank BJB',
                no_rekening: meta.va_nomor || '',
                jenis_transfer: meta.jenis_transfer || (String(meta.va_nomor || '').indexOf('1845') === 0 ? 'VA' : 'Rekening Bank'),
                atas_nama: meta.atas_nama || meta.penyedia_nama || '',
                ppn_info: parseInt(meta.ppn_info || meta.ppn || 0, 10) || 0,
                pph22_info: parseInt(meta.pph22_info || meta.pph22 || 0, 10) || 0,
                ket_si: '',
                items: invItems.map(function (it) {
                    return {
                        nama: it.nama || '',
                        qty: parseFloat(it.qty || 1) || 1,
                        satuan: it.satuan || 'pcs',
                        harga: parseInt(it.harga || 0, 10) || 0,
                        subtotal: parseInt(it.subtotal || 0, 10) || 0,
                        id_rkas: parseInt(it.id_rkas || 0, 10) || 0,
                        kode_kegiatan: it.kode_kegiatan || '',
                        nama_kegiatan: it.nama_kegiatan || '',
                        kode_rekening: it.kode_rekening || '',
                        nama_rekening: it.nama_rekening || '',
                        sumber_dana: it.sumber_dana || srcInv
                    };
                })
            }];

            opsSmartBody.innerHTML = '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">'
                + '<span class="bp-pill info">No. Inv: ' + escAttr(meta.no_invoice || '-') + '</span>'
                + (meta.va_nomor ? '<span class="bp-pill ok">VA: ' + escAttr(meta.va_nomor) + '</span>' : '')
                + '<span class="bp-pill ok">' + invItems.length + ' barang (' + matchedCnt + ' cocok RKAS) · Total ' + fmtRp(totalInv) + '</span>'
                + '</div>'
                + '<div class="bp-tbl-wrap" style="margin-bottom:12px"><table class="bp-tbl" style="font-size:12px"><thead><tr><th>#</th><th>Barang &amp; Kecocokan RAPBS</th><th>Qty</th><th class="bp-num">Subtotal</th></tr></thead><tbody>'
                + invRowsHtml + '</tbody></table></div>'
                + '<form method="post" id="opsSmartInvForm">'
                + '  <input type="hidden" name="csrf_token" value="' + escAttr(CSRF_TOKEN) + '">'
                + '  <input type="hidden" name="aksi" value="checkout_rkas_multi">'
                + '  <input type="hidden" name="checkout_source" value="invoice">'
                + '  <input type="hidden" name="ui_mode" value="simple">'
                + '  <input type="hidden" name="auto_save_va" value="1">'
                + '  <input type="hidden" name="buat_si" value="1">'
                + '  <input type="hidden" name="batch_invoices_json" value="' + escAttr(JSON.stringify(invPayload)) + '">'
                + '  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">'
                + '    <button type="submit" class="bp-btn print" style="font-weight:800">⚡ Langsung Buat SPJ &amp; SI Otomatis (' + fmtRp(totalInv) + ')</button>'
                + '    <a class="bp-btn muted sm" href="?tab=invoice&amp;ui=full&amp;tahun=<?= (int)$tahun; ?>">Atur Manual per Item →</a>'
                + '  </div>'
                + '</form>';
        } else {
            var rkasItems = Array.isArray(json.items) ? json.items : [];
            var detBulan = parseInt(meta.bulan || 0, 10) || 0;
            var detSumber = meta.sumber_utama || '<?= bosp_h($sumber !== 'Semua' ? $sumber : 'BOSP Reguler'); ?>';
            var totBelanja = parseInt(meta.total_belanja || 0, 10) || 0;
            var selisihRk = parseInt(meta.selisih_belanja || 0, 10) || 0;
            var blnOpts = '<option value="0"' + (detBulan === 0 ? ' selected' : '') + '>Tahunan (1 Tahun Penuh)</option>';
            for (var m = 1; m <= 12; m++) {
                blnOpts += '<option value="' + m + '"' + (detBulan === m ? ' selected' : '') + '>' + escAttr(rkasBulanLabel(m, false)) + '</option>';
            }

            opsSmartTitle.innerHTML = '📊 Terdeteksi: PDF RAPBS / RKAS ' + escAttr(detBulan > 0 ? ('Bulan ' + rkasBulanLabel(detBulan, false) + ' ') : '') + 'TA ' + escAttr(meta.tahun || '<?= (int)$tahun; ?>');
            var rkPreviewHtml = '';
            rkasItems.slice(0, 6).forEach(function (it, idx) {
                rkPreviewHtml += '<tr><td>' + (idx + 1) + '</td><td><strong>' + escAttr(it.uraian || '-') + '</strong><div><small>' + escAttr(it.kode_rekening || '') + (it.nama_rekening ? (' · ' + escAttr(it.nama_rekening)) : '') + '</small></div></td><td class="bp-num"><strong>' + fmtRp(it.anggaran || 0) + '</strong></td></tr>';
            });

            opsSmartBody.innerHTML = '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">'
                + '<span class="bp-pill ok">✓ ' + rkasItems.length + ' item belanja terbaca</span>'
                + '<span class="bp-pill info">Total RAPBS: ' + fmtRp(totBelanja) + '</span>'
                + (selisihRk === 0 ? '<span class="bp-pill ok">✓ Jumlah cocok 100% dgn PDF</span>' : '<span class="bp-pill warn">⚠️ Selisih dgn PDF: ' + fmtRp(selisihRk) + '</span>')
                + '</div>'
                + '<div class="bp-tbl-wrap" style="margin-bottom:12px"><table class="bp-tbl" style="font-size:12px"><thead><tr><th>#</th><th>Uraian &amp; Rekening</th><th class="bp-num">Anggaran</th></tr></thead><tbody>'
                + rkPreviewHtml + '</tbody></table></div>'
                + '<form method="post" id="opsSmartRkasForm">'
                + '  <input type="hidden" name="csrf_token" value="' + escAttr(CSRF_TOKEN) + '">'
                + '  <input type="hidden" name="aksi" value="import_rkas">'
                + '  <input type="hidden" name="active_tab" value="ops">'
                + '  <input type="hidden" name="ui_mode" value="simple">'
                + '  <input type="hidden" name="replace_existing" value="1">'
                + '  <input type="hidden" name="sync_setting" value="1">'
                + '  <input type="hidden" name="auto_penerimaan" value="1">'
                + '  <input type="hidden" name="rkas_payload_json" value="' + escAttr(JSON.stringify(json)) + '">'
                + '  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">'
                + '    <div class="bp-field" style="margin:0;min-width:170px"><label>Simpan ke Bulan</label><select class="bp-fc" name="rkas_bulan" style="min-height:36px">' + blnOpts + '</select></div>'
                + '    <div class="bp-field" style="margin:0;min-width:170px"><label>Sumber Dana</label><input class="bp-fc" name="rkas_sumber" value="' + escAttr(detSumber) + '" style="min-height:36px"></div>'
                + '    <button type="submit" class="bp-btn save">💾 Simpan ' + rkasItems.length + ' Item RAPBS ke Data Inti</button>'
                + '  </div>'
                + '</form>';
        }
        opsSmartCard.style.display = 'block';
    }

    async function handleOpsSmartPdf() {
        if (!opsSmartInp || !opsSmartInp.files || !opsSmartInp.files[0]) {
            alert('Pilih file PDF terlebih dahulu (RAPBS, BKU, atau Invoice SIPLah).');
            return;
        }
        var f = opsSmartInp.files[0];
        var ext = (f.name.split('.').pop() || '').toLowerCase();
        if (ext !== 'pdf' && f.type !== 'application/pdf') {
            showOpsSmartStatus('❌ File harus berformat <strong>.pdf</strong>.', true);
            return;
        }
        showOpsSmartStatus('⏳ Sedang membaca isi <strong>' + escAttr(f.name) + '</strong> &amp; mengenali jenis PDF otomatis...', false);
        try {
            var resSmart = await extractSmartPdf(f);
            if (opsSmartStatus) opsSmartStatus.style.display = 'none';
            renderOpsSmartResult(resSmart, f.name);
        } catch (errSmart) {
            showOpsSmartStatus('❌ ' + escAttr(errSmart.message || 'Gagal membaca PDF.'), true);
        }
    }
    opsSmartInp?.addEventListener('change', function () {
        if (this.files && this.files[0]) handleOpsSmartPdf();
    });
    document.getElementById('btnOpsReadSmartPdf')?.addEventListener('click', handleOpsSmartPdf);
})();
</script>
</body>
</html>
