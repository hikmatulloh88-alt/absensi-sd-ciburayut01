<?php
declare(strict_types=1);

/**
 * Handler Bundel 1-PDF (Draft, Auto-save, Sisipan PDF/Gambar/Teks, Edit Cepat XSS-safe,
 * Hari Libur, Radar Anti-Salah, dan Penyajian File Sisipan Terautentikasi).
 * Dapat di-include dari modules/bosp/index.php maupun dipanggil langsung untuk ?serve_file=1.
 */

$isDirectEntry = realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__);
if ($isDirectEntry) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    require_once __DIR__ . '/../../../config/auth.php';
    wajib_login();
    wajib_role('Admin', 'Operator');
    require_once __DIR__ . '/../../../config/database.php';
    require_once __DIR__ . '/../_helper.php';
    require_once __DIR__ . '/_pendukung_helper.php';
    bosp_ensure_schema($koneksi);
    bosp_pendukung_ensure_schema($koneksi);
}

if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    return;
}

if (!isset($school_id)) {
    $school_id = function_exists('current_school_id') ? (int)current_school_id() : 1;
}
if (!isset($schWhere)) {
    $schWhere = bosp_school_where('', $school_id);
}
if (!isset($uidBy)) {
    $uidBy = (int)($_SESSION['user_id'] ?? 0);
}

/* ===== ENDPOINT TERAUTENTIKASI PENYAJIAN FILE SISIPAN (PDF / GAMBAR) ===== */
if (isset($_GET['serve_file']) && (int)$_GET['serve_file'] === 1) {
    $idItem = max(0, (int)($_GET['id_item'] ?? 0));
    $pathIdx = isset($_GET['idx']) ? (int)$_GET['idx'] : -1;
    if ($idItem <= 0) {
        http_response_code(400);
        exit('Item tidak valid.');
    }

    $rowF = null;
    $stF = mysqli_prepare($koneksi, "SELECT tipe_item, file_path, file_paths_json FROM bosp_spj_bundle_items WHERE id_item=? AND $schWhere LIMIT 1");
    if ($stF) {
        mysqli_stmt_bind_param($stF, 'i', $idItem);
        mysqli_stmt_execute($stF);
        $rf = mysqli_stmt_get_result($stF);
        $rowF = $rf ? mysqli_fetch_assoc($rf) : null;
        mysqli_stmt_close($stF);
    }
    if (!$rowF) {
        http_response_code(404);
        exit('File sisipan tidak ditemukan.');
    }

    $relPath = '';
    if ($pathIdx >= 0 && !empty($rowF['file_paths_json'])) {
        $dec = json_decode((string)$rowF['file_paths_json'], true);
        if (is_array($dec) && isset($dec[$pathIdx]['path'])) {
            $relPath = (string)$dec[$pathIdx]['path'];
        }
    } else {
        $relPath = (string)($rowF['file_path'] ?? '');
    }

    $relClean = ltrim(str_replace('\\', '/', trim($relPath)), '/');
    $expectedPrefix = 'modules/bosp/uploads/' . max(1, $school_id) . '/';
    if ($relClean === '' || strpos($relClean, $expectedPrefix) !== 0) {
        http_response_code(403);
        exit('Akses file ditolak.');
    }

    $baseUploads = realpath(dirname(__DIR__) . '/uploads/' . max(1, $school_id));
    $absFile = realpath(dirname(__DIR__, 3) . '/' . $relClean);
    if (!$baseUploads || !$absFile || strpos($absFile, $baseUploads) !== 0 || !is_file($absFile)) {
        http_response_code(404);
        exit('Berkas fisik tidak ditemukan.');
    }

    $ext = strtolower(pathinfo($absFile, PATHINFO_EXTENSION));
    $ctypeMap = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
    ];
    if (!isset($ctypeMap[$ext])) {
        http_response_code(403);
        exit('Tipe berkas tidak diizinkan.');
    }

    header('Content-Type: ' . $ctypeMap[$ext]);
    header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: inline; filename="' . basename($absFile) . '"');
    header('Content-Length: ' . (string)filesize($absFile));
    header('Cache-Control: private, max-age=300');
    readfile($absFile);
    exit;
}

/* Helper lokal: buat bundel default jika belum ada id_bundle */
$ensureBundleRow = static function (int $idBundle, int $yr, int $bln, string $src, string $kertas = 'F4', string $judul = '') use ($koneksi, $school_id, $schWhere, $uidBy): int {
    if ($idBundle > 0) {
        $q = @mysqli_query($koneksi, "SELECT id_bundle FROM bosp_spj_bundles WHERE id_bundle=$idBundle AND $schWhere LIMIT 1");
        if ($q && mysqli_num_rows($q) > 0) {
            return $idBundle;
        }
    }
    $perLbl = ($bln > 0 ? (bosp_bulan_nama($bln) . ' ') : '') . 'TA ' . $yr;
    $jdl = trim($judul) !== '' ? mb_substr(trim($judul), 0, 255) : ("Bundel SPJ BOSP {$perLbl}" . ($src !== 'Semua' ? " ({$src})" : ''));
    $kr = $kertas === 'A4' ? 'A4' : 'F4';
    $nowSql = date('Y-m-d H:i:s');
    $st = mysqli_prepare(
        $koneksi,
        "INSERT INTO bosp_spj_bundles (school_id, tahun, bulan, sumber_dana, judul, kertas, auto_saved_at, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    if ($st) {
        mysqli_stmt_bind_param($st, 'iiissssi', $school_id, $yr, $bln, $src, $jdl, $kr, $nowSql, $uidBy);
        if (mysqli_stmt_execute($st)) {
            $newId = (int)mysqli_insert_id($koneksi);
            mysqli_stmt_close($st);
            return $newId;
        }
        mysqli_stmt_close($st);
    }
    return 0;
};

/* Helper lokal: baca daftar item bundel */
$loadBundleItemsArr = static function (int $idBundle) use ($koneksi, $schWhere): array {
    $out = [];
    $q = @mysqli_query($koneksi, "SELECT * FROM bosp_spj_bundle_items WHERE id_bundle=$idBundle AND $schWhere ORDER BY urutan ASC, id_item ASC");
    if ($q) {
        while ($r = mysqli_fetch_assoc($q)) {
            $r['id_item'] = (int)$r['id_item'];
            $r['id_bundle'] = (int)$r['id_bundle'];
            $r['urutan'] = (int)$r['urutan'];
            $r['ref_id'] = (int)($r['ref_id'] ?? 0);
            $r['aktif'] = (int)$r['aktif'];
            $r['images_per_page'] = (int)($r['images_per_page'] ?? 1);
            $r['page_count_est'] = max(1, (int)($r['page_count_est'] ?? 1));
            $r['has_override'] = !empty($r['override_json']);
            $out[] = $r;
        }
    }
    return $out;
};

/* ===== AJAX JSON ENDPOINTS KHUSUS BUNDEL ===== */
$ajaxB = trim((string)($_GET['ajax'] ?? ''));
if (strpos($ajaxB, 'bundel_') === 0) {
    header('Content-Type: application/json; charset=utf-8');

    if ($ajaxB === 'bundel_radar') {
        $qT = max(2020, min(2050, (int)($_GET['tahun'] ?? date('Y'))));
        $qB = max(0, min(12, (int)($_GET['bulan'] ?? 0)));
        $qS = trim((string)($_GET['sumber'] ?? 'Semua'));
        $qS = ($qS === '' || strcasecmp($qS, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($qS);
        echo json_encode([
            'ok'       => true,
            'warnings' => bosp_pendukung_radar_warnings($koneksi, $school_id, $qT, $qB, $qS),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !bosp_verify_csrf()) {
        echo json_encode(['ok' => false, 'error' => 'Sesi kedaluwarsa, muat ulang halaman lalu coba lagi.']);
        exit;
    }

    try {
        if ($ajaxB === 'bundel_autosave') {
            $idBnd = max(0, (int)($_POST['id_bundle'] ?? 0));
            $yrB = max(2020, min(2050, (int)($_POST['tahun'] ?? date('Y'))));
            $blnB = max(0, min(12, (int)($_POST['bulan'] ?? 0)));
            $srcB = trim((string)($_POST['sumber_dana'] ?? 'Semua'));
            $srcB = ($srcB === '' || strcasecmp($srcB, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($srcB);
            $jdlB = mb_substr(trim((string)($_POST['judul'] ?? '')), 0, 255) ?: 'Bundel SPJ BOSP';
            $krtB = ($_POST['kertas'] ?? 'F4') === 'A4' ? 'A4' : 'F4';
            $kulB = ($_POST['kualitas'] ?? 'standar') === 'tajam' ? 'tajam' : 'standar';
            $pgNum = !empty($_POST['page_numbers']) ? 1 : 0;
            $skCov = !empty($_POST['skip_cover_number']) ? 1 : 0;

            $idBnd = $ensureBundleRow($idBnd, $yrB, $blnB, $srcB, $krtB, $jdlB);
            if ($idBnd <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Gagal membuat draft bundel.']);
                exit;
            }
            $nowSql = date('Y-m-d H:i:s');
            $stU = mysqli_prepare(
                $koneksi,
                "UPDATE bosp_spj_bundles
                 SET judul=?, kertas=?, kualitas=?, page_numbers=?, skip_cover_number=?, auto_saved_at=?
                 WHERE id_bundle=? AND $schWhere LIMIT 1"
            );
            if ($stU) {
                mysqli_stmt_bind_param($stU, 'sssiisi', $jdlB, $krtB, $kulB, $pgNum, $skCov, $nowSql, $idBnd);
                mysqli_stmt_execute($stU);
                mysqli_stmt_close($stU);
            }

            $itemsPayload = json_decode((string)($_POST['items_json'] ?? '[]'), true);
            if (is_array($itemsPayload) && $itemsPayload) {
                $stItemU = mysqli_prepare(
                    $koneksi,
                    "UPDATE bosp_spj_bundle_items SET urutan=?, aktif=?, judul=? WHERE id_item=? AND id_bundle=? AND $schWhere LIMIT 1"
                );
                if ($stItemU) {
                    foreach ($itemsPayload as $pos => $it) {
                        if (!is_array($it)) continue;
                        $iid = max(0, (int)($it['id_item'] ?? 0));
                        if ($iid <= 0) continue;
                        $ur = (int)$pos + 1;
                        $ak = !empty($it['aktif']) ? 1 : 0;
                        $ij = mb_substr(trim((string)($it['judul'] ?? '')), 0, 255) ?: 'Halaman Bundel';
                        mysqli_stmt_bind_param($stItemU, 'iisii', $ur, $ak, $ij, $iid, $idBnd);
                        @mysqli_stmt_execute($stItemU);
                    }
                    mysqli_stmt_close($stItemU);
                }
            }

            echo json_encode([
                'ok'           => true,
                'id_bundle'    => $idBnd,
                'saved_at_hm'  => date('H:i'),
                'items'        => $loadBundleItemsArr($idBnd),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($ajaxB === 'bundel_pull_period') {
            $idBnd = max(0, (int)($_POST['id_bundle'] ?? 0));
            $yrB = max(2020, min(2050, (int)($_POST['tahun'] ?? date('Y'))));
            $blnB = max(0, min(12, (int)($_POST['bulan'] ?? 0)));
            $srcB = trim((string)($_POST['sumber_dana'] ?? 'Semua'));
            $srcB = ($srcB === '' || strcasecmp($srcB, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($srcB);
            $krtB = ($_POST['kertas'] ?? 'F4') === 'A4' ? 'A4' : 'F4';

            $idBnd = $ensureBundleRow($idBnd, $yrB, $blnB, $srcB, $krtB);
            if ($idBnd <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Gagal menyiapkan draft bundel.']);
                exit;
            }

            $existingItems = $loadBundleItemsArr($idBnd);
            $existingKeys = [];
            $maxUr = 0;
            foreach ($existingItems as $ei) {
                $existingKeys[$ei['tipe_item'] . '|' . (int)$ei['ref_id'] . '|' . (string)$ei['ref_meta']] = true;
                if ($ei['urutan'] > $maxUr) $maxUr = $ei['urutan'];
            }

            $cands = bosp_pendukung_bundle_candidates($koneksi, $school_id, $yrB, $blnB, $srcB);
            $added = 0;
            $stIns = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_spj_bundle_items (school_id, id_bundle, urutan, tipe_item, ref_id, ref_meta, judul, aktif, images_per_page, page_count_est)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1, 1, 1)"
            );
            foreach ($cands as $c) {
                $k = $c['tipe_item'] . '|' . (int)$c['ref_id'] . '|' . (string)$c['ref_meta'];
                if (isset($existingKeys[$k])) continue;
                $maxUr++;
                if ($stIns) {
                    $tp = (string)$c['tipe_item'];
                    $rf = (int)$c['ref_id'];
                    $rm = (string)$c['ref_meta'];
                    $jd = mb_substr((string)$c['judul'], 0, 255);
                    mysqli_stmt_bind_param($stIns, 'iiisiss', $school_id, $idBnd, $maxUr, $tp, $rf, $rm, $jd);
                    if (mysqli_stmt_execute($stIns)) {
                        $added++;
                    }
                }
            }
            if ($stIns) mysqli_stmt_close($stIns);

            $nowSql = date('Y-m-d H:i:s');
            @mysqli_query($koneksi, "UPDATE bosp_spj_bundles SET auto_saved_at='$nowSql' WHERE id_bundle=$idBnd AND $schWhere LIMIT 1");

            echo json_encode([
                'ok'          => true,
                'id_bundle'   => $idBnd,
                'added'       => $added,
                'saved_at_hm' => date('H:i'),
                'items'       => $loadBundleItemsArr($idBnd),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($ajaxB === 'bundel_add_custom_text') {
            $idBnd = max(0, (int)($_POST['id_bundle'] ?? 0));
            $yrB = max(2020, min(2050, (int)($_POST['tahun'] ?? date('Y'))));
            $blnB = max(0, min(12, (int)($_POST['bulan'] ?? 0)));
            $srcB = trim((string)($_POST['sumber_dana'] ?? 'Semua'));
            $srcB = ($srcB === '' || strcasecmp($srcB, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($srcB);

            $idBnd = $ensureBundleRow($idBnd, $yrB, $blnB, $srcB);
            $judulHlm = mb_substr(trim((string)($_POST['judul_halaman'] ?? 'Halaman Tambahan')), 0, 255) ?: 'Halaman Tambahan';
            $htmlClean = bosp_pendukung_sanitize_html((string)($_POST['html_content'] ?? ''));
            $pakaiKop = !empty($_POST['pakai_kop']) ? 1 : 0;
            $pakaiTtd = !empty($_POST['pakai_ttd']) ? 1 : 0;

            if (trim(strip_tags($htmlClean)) === '') {
                echo json_encode(['ok' => false, 'error' => 'Isi teks halaman tidak boleh kosong.']);
                exit;
            }

            $qMx = @mysqli_query($koneksi, "SELECT COALESCE(MAX(urutan),0) AS mx FROM bosp_spj_bundle_items WHERE id_bundle=$idBnd AND $schWhere");
            $nextUr = ($qMx && ($rx = mysqli_fetch_assoc($qMx))) ? ((int)$rx['mx'] + 1) : 1;

            $ovJson = json_encode([
                'judul_halaman' => $judulHlm,
                'html'          => $htmlClean,
                'pakai_kop'     => $pakaiKop,
                'pakai_ttd'     => $pakaiTtd,
                'edited_at'     => date('Y-m-d H:i:s'),
            ], JSON_UNESCAPED_UNICODE);

            $st = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_spj_bundle_items (school_id, id_bundle, urutan, tipe_item, ref_id, ref_meta, judul, aktif, override_json, page_count_est)
                 VALUES (?, ?, ?, 'teks_kustom', 0, '', ?, 1, ?, 1)"
            );
            if ($st) {
                $lblItem = '📝 ' . $judulHlm;
                mysqli_stmt_bind_param($st, 'iiiss', $school_id, $idBnd, $nextUr, $lblItem, $ovJson);
                mysqli_stmt_execute($st);
                $newItemId = (int)mysqli_insert_id($koneksi);
                mysqli_stmt_close($st);
                echo json_encode([
                    'ok'          => true,
                    'id_bundle'   => $idBnd,
                    'new_item_id' => $newItemId,
                    'saved_at_hm' => date('H:i'),
                    'items'       => $loadBundleItemsArr($idBnd),
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
            echo json_encode(['ok' => false, 'error' => 'Gagal menambah halaman teks bebas.']);
            exit;
        }

        if ($ajaxB === 'bundel_upload_pdf') {
            $idBnd = max(0, (int)($_POST['id_bundle'] ?? 0));
            $yrB = max(2020, min(2050, (int)($_POST['tahun'] ?? date('Y'))));
            $blnB = max(0, min(12, (int)($_POST['bulan'] ?? 0)));
            $srcB = trim((string)($_POST['sumber_dana'] ?? 'Semua'));
            $srcB = ($srcB === '' || strcasecmp($srcB, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($srcB);

            if (empty($_FILES['pdf_file'])) {
                echo json_encode(['ok' => false, 'error' => 'Pilih berkas PDF terlebih dahulu.']);
                exit;
            }
            $upPdf = bosp_pendukung_save_bundle_pdf($_FILES['pdf_file'], $school_id, 'pdf');
            if (!$upPdf['ok']) {
                echo json_encode(['ok' => false, 'error' => $upPdf['error']]);
                exit;
            }

            $idBnd = $ensureBundleRow($idBnd, $yrB, $blnB, $srcB);
            $judulPdf = mb_substr(trim((string)($_POST['judul_pdf'] ?? '')), 0, 220);
            if ($judulPdf === '') {
                $judulPdf = pathinfo((string)($_FILES['pdf_file']['name'] ?? 'Dokumen_Sisipan.pdf'), PATHINFO_FILENAME);
            }
            $pgEst = max(1, (int)($_POST['page_count_est'] ?? 1));

            $qMx = @mysqli_query($koneksi, "SELECT COALESCE(MAX(urutan),0) AS mx FROM bosp_spj_bundle_items WHERE id_bundle=$idBnd AND $schWhere");
            $nextUr = ($qMx && ($rx = mysqli_fetch_assoc($qMx))) ? ((int)$rx['mx'] + 1) : 1;

            $st = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_spj_bundle_items (school_id, id_bundle, urutan, tipe_item, ref_id, ref_meta, judul, aktif, file_path, page_count_est)
                 VALUES (?, ?, ?, 'file_pdf', 0, '', ?, 1, ?, ?)"
            );
            if ($st) {
                $lblPdf = '📎 PDF: ' . $judulPdf;
                $fp = (string)$upPdf['rel_path'];
                mysqli_stmt_bind_param($st, 'iiissi', $school_id, $idBnd, $nextUr, $lblPdf, $fp, $pgEst);
                mysqli_stmt_execute($st);
                $newItemId = (int)mysqli_insert_id($koneksi);
                mysqli_stmt_close($st);
                echo json_encode([
                    'ok'          => true,
                    'id_bundle'   => $idBnd,
                    'new_item_id' => $newItemId,
                    'saved_at_hm' => date('H:i'),
                    'items'       => $loadBundleItemsArr($idBnd),
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
            echo json_encode(['ok' => false, 'error' => 'Gagal menyimpan item PDF sisipan.']);
            exit;
        }

        if ($ajaxB === 'bundel_upload_images') {
            $idBnd = max(0, (int)($_POST['id_bundle'] ?? 0));
            $yrB = max(2020, min(2050, (int)($_POST['tahun'] ?? date('Y'))));
            $blnB = max(0, min(12, (int)($_POST['bulan'] ?? 0)));
            $srcB = trim((string)($_POST['sumber_dana'] ?? 'Semua'));
            $srcB = ($srcB === '' || strcasecmp($srcB, 'Semua') === 0) ? 'Semua' : bosp_normalize_sumber_dana($srcB);

            $perPage = in_array((int)($_POST['images_per_page'] ?? 2), [1, 2, 4], true) ? (int)$_POST['images_per_page'] : 2;
            $judulImg = mb_substr(trim((string)($_POST['judul_gambar'] ?? 'Lampiran Gambar / Scan Nota')), 0, 220) ?: 'Lampiran Gambar / Scan';
            $capDefault = mb_substr(trim((string)($_POST['caption_gambar'] ?? '')), 0, 255);

            if (empty($_FILES['img_files']['name'])) {
                echo json_encode(['ok' => false, 'error' => 'Pilih minimal 1 gambar JPG/PNG/WEBP.']);
                exit;
            }
            $raw = $_FILES['img_files'];
            $savedFiles = [];
            $errors = [];
            $cntF = is_array($raw['name']) ? count($raw['name']) : 1;
            for ($i = 0; $i < $cntF; $i++) {
                $one = is_array($raw['name']) ? [
                    'name'     => $raw['name'][$i] ?? '',
                    'type'     => $raw['type'][$i] ?? '',
                    'tmp_name' => $raw['tmp_name'][$i] ?? '',
                    'error'    => $raw['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                    'size'     => $raw['size'][$i] ?? 0,
                ] : $raw;
                if (empty($one['tmp_name']) || (int)$one['error'] === UPLOAD_ERR_NO_FILE) continue;
                $up = bosp_pendukung_save_photo($one, $school_id, 'bundel/gambar', 'scan');
                if ($up['ok']) {
                    $savedFiles[] = [
                        'path'    => (string)$up['rel_path'],
                        'caption' => $capDefault !== '' ? $capDefault : pathinfo((string)$one['name'], PATHINFO_FILENAME),
                    ];
                } else {
                    $errors[] = $up['error'];
                }
            }
            if (!$savedFiles) {
                echo json_encode(['ok' => false, 'error' => $errors ? implode('; ', $errors) : 'Tidak ada gambar yang valid.']);
                exit;
            }

            $idBnd = $ensureBundleRow($idBnd, $yrB, $blnB, $srcB);
            $qMx = @mysqli_query($koneksi, "SELECT COALESCE(MAX(urutan),0) AS mx FROM bosp_spj_bundle_items WHERE id_bundle=$idBnd AND $schWhere");
            $nextUr = ($qMx && ($rx = mysqli_fetch_assoc($qMx))) ? ((int)$rx['mx'] + 1) : 1;

            $firstPath = (string)$savedFiles[0]['path'];
            $pathsJson = json_encode($savedFiles, JSON_UNESCAPED_UNICODE);
            $pgEst = max(1, (int)ceil(count($savedFiles) / $perPage));
            $lblImg = '🖼️ Scan/Gambar: ' . $judulImg . ' (' . count($savedFiles) . ' foto · ' . $perPage . '/hal)';

            $st = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_spj_bundle_items (school_id, id_bundle, urutan, tipe_item, ref_id, ref_meta, judul, aktif, file_path, file_paths_json, images_per_page, page_count_est)
                 VALUES (?, ?, ?, 'file_gambar', 0, '', ?, 1, ?, ?, ?, ?)"
            );
            if ($st) {
                mysqli_stmt_bind_param($st, 'iiisssii', $school_id, $idBnd, $nextUr, $lblImg, $firstPath, $pathsJson, $perPage, $pgEst);
                mysqli_stmt_execute($st);
                $newItemId = (int)mysqli_insert_id($koneksi);
                mysqli_stmt_close($st);
                echo json_encode([
                    'ok'          => true,
                    'id_bundle'   => $idBnd,
                    'new_item_id' => $newItemId,
                    'saved_at_hm' => date('H:i'),
                    'items'       => $loadBundleItemsArr($idBnd),
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }
            echo json_encode(['ok' => false, 'error' => 'Gagal menyimpan item gambar sisipan.']);
            exit;
        }

        if ($ajaxB === 'bundel_save_override') {
            $idItem = max(0, (int)($_POST['id_item'] ?? 0));
            $rawHtml = (string)($_POST['html'] ?? '');
            $cleanHtml = bosp_pendukung_sanitize_html($rawHtml);
            if ($idItem <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Item halaman tidak valid.']);
                exit;
            }

            $qCur = @mysqli_query($koneksi, "SELECT id_bundle, tipe_item, override_json FROM bosp_spj_bundle_items WHERE id_item=$idItem AND $schWhere LIMIT 1");
            $cur = $qCur ? mysqli_fetch_assoc($qCur) : null;
            if (!$cur) {
                echo json_encode(['ok' => false, 'error' => 'Halaman tidak ditemukan di bundel ini.']);
                exit;
            }

            $ovPrev = !empty($cur['override_json']) ? (json_decode((string)$cur['override_json'], true) ?: []) : [];
            $ovNew = array_merge($ovPrev, [
                'html'      => $cleanHtml,
                'edited_at' => date('Y-m-d H:i:s'),
            ]);
            if (isset($_POST['judul_halaman'])) {
                $ovNew['judul_halaman'] = mb_substr(trim((string)$_POST['judul_halaman']), 0, 255);
            }
            if (isset($_POST['pakai_kop'])) {
                $ovNew['pakai_kop'] = !empty($_POST['pakai_kop']) ? 1 : 0;
            }
            if (isset($_POST['pakai_ttd'])) {
                $ovNew['pakai_ttd'] = !empty($_POST['pakai_ttd']) ? 1 : 0;
            }
            $ovJson = json_encode($ovNew, JSON_UNESCAPED_UNICODE);

            $st = mysqli_prepare($koneksi, "UPDATE bosp_spj_bundle_items SET override_json=? WHERE id_item=? AND $schWhere LIMIT 1");
            if ($st) {
                mysqli_stmt_bind_param($st, 'si', $ovJson, $idItem);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);
            }
            $idBnd = (int)$cur['id_bundle'];
            $nowSql = date('Y-m-d H:i:s');
            @mysqli_query($koneksi, "UPDATE bosp_spj_bundles SET auto_saved_at='$nowSql' WHERE id_bundle=$idBnd AND $schWhere LIMIT 1");

            echo json_encode([
                'ok'           => true,
                'sanitized'    => $cleanHtml,
                'saved_at_hm'  => date('H:i'),
                'items'        => $loadBundleItemsArr($idBnd),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($ajaxB === 'bundel_reset_override') {
            $idItem = max(0, (int)($_POST['id_item'] ?? 0));
            $qCur = @mysqli_query($koneksi, "SELECT id_bundle, tipe_item FROM bosp_spj_bundle_items WHERE id_item=$idItem AND $schWhere LIMIT 1");
            $cur = $qCur ? mysqli_fetch_assoc($qCur) : null;
            if (!$cur) {
                echo json_encode(['ok' => false, 'error' => 'Halaman tidak ditemukan.']);
                exit;
            }
            if ($cur['tipe_item'] === 'teks_kustom') {
                echo json_encode(['ok' => false, 'error' => 'Halaman teks bebas tidak punya teks asli bawaan.']);
                exit;
            }
            @mysqli_query($koneksi, "UPDATE bosp_spj_bundle_items SET override_json=NULL WHERE id_item=$idItem AND $schWhere LIMIT 1");
            $idBnd = (int)$cur['id_bundle'];
            $nowSql = date('Y-m-d H:i:s');
            @mysqli_query($koneksi, "UPDATE bosp_spj_bundles SET auto_saved_at='$nowSql' WHERE id_bundle=$idBnd AND $schWhere LIMIT 1");

            echo json_encode([
                'ok'          => true,
                'saved_at_hm' => date('H:i'),
                'items'       => $loadBundleItemsArr($idBnd),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($ajaxB === 'bundel_delete_item') {
            $idItem = max(0, (int)($_POST['id_item'] ?? 0));
            $qCur = @mysqli_query($koneksi, "SELECT id_bundle, tipe_item, file_path, file_paths_json FROM bosp_spj_bundle_items WHERE id_item=$idItem AND $schWhere LIMIT 1");
            $cur = $qCur ? mysqli_fetch_assoc($qCur) : null;
            if (!$cur) {
                echo json_encode(['ok' => false, 'error' => 'Item tidak ditemukan.']);
                exit;
            }
            $stD = mysqli_prepare($koneksi, "DELETE FROM bosp_spj_bundle_items WHERE id_item=? AND $schWhere LIMIT 1");
            if ($stD) {
                mysqli_stmt_bind_param($stD, 'i', $idItem);
                mysqli_stmt_execute($stD);
                mysqli_stmt_close($stD);
            }
            // Hanya hapus file fisik yang memang diupload khusus ke folder bundel (jangan pernah hapus data/file modul lain)
            if (in_array((string)$cur['tipe_item'], ['file_pdf', 'file_gambar'], true)) {
                if (!empty($cur['file_path']) && strpos((string)$cur['file_path'], '/bundel/') !== false) {
                    bosp_pendukung_remove_file((string)$cur['file_path']);
                }
                if (!empty($cur['file_paths_json'])) {
                    $dec = json_decode((string)$cur['file_paths_json'], true);
                    if (is_array($dec)) {
                        foreach ($dec as $fpRow) {
                            $p = (string)($fpRow['path'] ?? '');
                            if ($p !== '' && strpos($p, '/bundel/') !== false) {
                                bosp_pendukung_remove_file($p);
                            }
                        }
                    }
                }
            }
            $idBnd = (int)$cur['id_bundle'];
            echo json_encode([
                'ok'          => true,
                'saved_at_hm' => date('H:i'),
                'items'       => $loadBundleItemsArr($idBnd),
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    } catch (Throwable $e) {
        error_log('[aksi_bundel ajax] ' . $e->getMessage());
        echo json_encode(['ok' => false, 'error' => 'Terjadi kendala saat memproses bundel.']);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Perintah bundel tidak dikenal.']);
    exit;
}

/* ===== POST NON-AJAX KHUSUS BUNDEL & HARI LIBUR ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksiB = trim((string)($_POST['aksi'] ?? ''));
    if (strpos($aksiB, 'bundel_') !== 0) {
        return;
    }
    if (!bosp_verify_csrf()) {
        $pesan = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
        $tipe = 'error';
        return;
    }
    $tab = 'bundel';

    try {
        if ($aksiB === 'bundel_create_draft') {
            $judulNew = mb_substr(trim((string)($_POST['judul'] ?? '')), 0, 255);
            $kertasNew = ($_POST['kertas'] ?? 'F4') === 'A4' ? 'A4' : 'F4';
            $newId = $ensureBundleRow(0, $tahun, $bulan, $sumber, $kertasNew, $judulNew);
            if ($newId > 0) {
                $cands = bosp_pendukung_bundle_candidates($koneksi, $school_id, $tahun, $bulan, $sumber);
                $stIns = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_spj_bundle_items (school_id, id_bundle, urutan, tipe_item, ref_id, ref_meta, judul, aktif, page_count_est)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 1, 1)"
                );
                $ur = 1;
                foreach ($cands as $c) {
                    if ($stIns) {
                        $tp = (string)$c['tipe_item'];
                        $rf = (int)$c['ref_id'];
                        $rm = (string)$c['ref_meta'];
                        $jd = mb_substr((string)$c['judul'], 0, 255);
                        mysqli_stmt_bind_param($stIns, 'iiisiss', $school_id, $newId, $ur, $tp, $rf, $rm, $jd);
                        @mysqli_stmt_execute($stIns);
                        $ur++;
                    }
                }
                if ($stIns) mysqli_stmt_close($stIns);
                $_GET['id_bundle'] = (string)$newId;
                $pesan = 'Draft bundel baru berhasil dibuat dan diisi dokumen periode aktif.';
                $tipe = 'success';
            }
            return;
        }

        if ($aksiB === 'bundel_delete_draft') {
            $idBnd = max(0, (int)($_POST['id_bundle'] ?? 0));
            if ($idBnd > 0) {
                $qItems = @mysqli_query($koneksi, "SELECT tipe_item, file_path, file_paths_json FROM bosp_spj_bundle_items WHERE id_bundle=$idBnd AND $schWhere");
                $filesDel = [];
                if ($qItems) {
                    while ($ri = mysqli_fetch_assoc($qItems)) {
                        if (in_array((string)$ri['tipe_item'], ['file_pdf', 'file_gambar'], true)) {
                            if (!empty($ri['file_path']) && strpos((string)$ri['file_path'], '/bundel/') !== false) {
                                $filesDel[] = (string)$ri['file_path'];
                            }
                            if (!empty($ri['file_paths_json'])) {
                                $dec = json_decode((string)$ri['file_paths_json'], true);
                                if (is_array($dec)) {
                                    foreach ($dec as $fpRow) {
                                        $p = (string)($fpRow['path'] ?? '');
                                        if ($p !== '' && strpos($p, '/bundel/') !== false) $filesDel[] = $p;
                                    }
                                }
                            }
                        }
                    }
                }
                @mysqli_query($koneksi, "DELETE FROM bosp_spj_bundle_items WHERE id_bundle=$idBnd AND $schWhere");
                $stDb = mysqli_prepare($koneksi, "DELETE FROM bosp_spj_bundles WHERE id_bundle=? AND $schWhere LIMIT 1");
                if ($stDb) {
                    mysqli_stmt_bind_param($stDb, 'i', $idBnd);
                    mysqli_stmt_execute($stDb);
                    mysqli_stmt_close($stDb);
                }
                foreach ($filesDel as $f) bosp_pendukung_remove_file($f);
                $_GET['id_bundle'] = '0';
                $pesan = 'Draft bundel berhasil dihapus (data asli di modul keuangan & bukti tidak terpengaruh).';
                $tipe = 'success';
            }
            return;
        }

        if ($aksiB === 'bundel_libur_save') {
            $tglL = trim((string)($_POST['tanggal_libur'] ?? ''));
            $ketL = mb_substr(trim((string)($_POST['keterangan_libur'] ?? '')), 0, 180);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglL) || $ketL === '') {
                $pesan = 'Tanggal merah dan keterangannya wajib diisi.';
                $tipe = 'error';
                return;
            }
            $yrL = (int)date('Y', strtotime($tglL) ?: time());
            $st = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_hari_libur (school_id, tahun, tanggal, keterangan)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE keterangan = VALUES(keterangan)"
            );
            if ($st) {
                mysqli_stmt_bind_param($st, 'iiss', $school_id, $yrL, $tglL, $ketL);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);
                $pesan = "Hari libur " . bosp_tgl_indo($tglL) . " ({$ketL}) berhasil disimpan.";
                $tipe = 'success';
            }
            return;
        }

        if ($aksiB === 'bundel_libur_delete') {
            $idLib = max(0, (int)($_POST['id_libur'] ?? 0));
            if ($idLib > 0) {
                $st = mysqli_prepare($koneksi, "DELETE FROM bosp_hari_libur WHERE id_libur=? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $idLib);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    $pesan = 'Tanggal merah dihapus dari daftar hari libur sekolah.';
                    $tipe = 'success';
                }
            }
            return;
        }
    } catch (Throwable $e) {
        error_log('[aksi_bundel post] ' . $e->getMessage());
        $pesan = 'Gagal memproses data bundel.';
        $tipe = 'error';
    }
}
