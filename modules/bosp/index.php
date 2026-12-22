<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/layout.php';
$ctx = bosp_boot(true);
/** @var mysqli $koneksi */
$koneksi   = $ctx['koneksi'];
$school_id = $ctx['school_id'];
$schWhere  = $ctx['schWhere'];
$tahun     = $ctx['tahun'];
$bulan     = $ctx['bulan'];
$sumber    = $ctx['sumber'];
$uid       = $ctx['uid'];

// AJAX auto-parse 1 PDF (BKU ARKAS atau RAPBS/RKAS)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['ajax'] ?? '') === 'parse_pdf') {
    header('Content-Type: application/json; charset=utf-8');
    if (!bosp_verify_csrf()) {
        echo json_encode(['ok' => false, 'error' => 'Sesi keamanan kedaluwarsa, muat ulang halaman.']);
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
            echo json_encode(['ok' => false, 'error' => 'Koordinat PDF kosong.']);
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
                $qEx = @mysqli_query($koneksi, "SELECT jenis, tanggal, no_bukti, nominal_bruto FROM bosp_transaksi WHERE $schWhere AND tahun = $yrBku");
                if ($qEx) {
                    while ($rx = mysqli_fetch_assoc($qEx)) {
                        $existKeys[strtolower(trim((string)$rx['jenis']) . '|' . trim((string)$rx['tanggal']) . '|' . trim((string)$rx['no_bukti']) . '|' . (int)$rx['nominal_bruto'])] = true;
                        $existKeys[strtolower(trim((string)$rx['jenis']) . '|' . trim((string)$rx['tanggal']) . '|' . (int)$rx['nominal_bruto'])] = true;
                    }
                }
            } catch (Throwable $ignored) {}
            foreach ($res['rows'] as &$bRow) {
                $j = (string)($bRow['jenis_trx'] ?? '');
                $t = (string)($bRow['tanggal'] ?? '');
                $nb = trim((string)($bRow['no_bukti'] ?? ''));
                $nom = (int)($bRow['nominal'] ?? 0);
                $k1 = strtolower($j . '|' . $t . '|' . $nb . '|' . $nom);
                $k2 = strtolower($j . '|' . $t . '|' . $nom);
                $isDup = ($j !== '' && $nom > 0) && (isset($existKeys[$k1]) || ($nb === '' && isset($existKeys[$k2])));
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
    if (!empty($res['ok']) && !empty($res['items'])) {
        $rekLookup = bosp_rkas_known_rekening_map($koneksi, $school_id, (int)($res['meta']['tahun'] ?? $tahun));
        foreach ($res['items'] as &$it) {
            $kr = trim((string)($it['kode_rekening'] ?? ''));
            if (trim((string)($it['nama_rekening'] ?? '')) === '' && $kr !== '' && isset($rekLookup[$kr])) {
                $it['nama_rekening'] = $rekLookup[$kr];
            }
        }
        unset($it);
    }
    $res['doc_type'] = 'rkas';
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// POST actions on Data Awal
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi']) && !in_array((string)$_POST['aksi'], [
    'simpan_setting_ringkas', 'simpan_bank_ringkas', 'hapus_bank_ringkas', 'seed_sikasi_ringkas',
], true)) {
    if (!bosp_verify_csrf()) {
        $ctx['pesan'] = 'Sesi keamanan kedaluwarsa, silakan muat ulang.';
        $ctx['tipe'] = 'error';
    } else {
        $aksi = (string)$_POST['aksi'];
        if ($aksi === 'simpan_bku') {
            $rows = json_decode((string)($_POST['bku_rows_json'] ?? '[]'), true);
            $meta = json_decode((string)($_POST['bku_meta_json'] ?? '{}'), true);
            $srcRaw = trim((string)($_POST['bku_sumber'] ?? 'BOSP Reguler'));
            $srcNorm = strcasecmp($srcRaw, 'Lainnya') === 0 ? 'Lainnya' : bosp_normalize_sumber_dana($srcRaw);
            $skipDup = (string)($_POST['skip_duplicates'] ?? '1') === '1';

            if (!is_array($rows) || !$rows) {
                $ctx['pesan'] = 'Tidak ada transaksi BKU yang siap disimpan.';
                $ctx['tipe'] = 'error';
            } else {
                $exist = [];
                $qEx = @mysqli_query($koneksi, "SELECT jenis, tanggal, no_bukti, nominal_bruto FROM bosp_transaksi WHERE $schWhere");
                if ($qEx) {
                    while ($rx = mysqli_fetch_assoc($qEx)) {
                        $exist[strtolower(trim((string)$rx['jenis']) . '|' . trim((string)$rx['tanggal']) . '|' . trim((string)$rx['no_bukti']) . '|' . (int)$rx['nominal_bruto'])] = true;
                        $exist[strtolower(trim((string)$rx['jenis']) . '|' . trim((string)$rx['tanggal']) . '|' . (int)$rx['nominal_bruto'])] = true;
                    }
                }
                $st = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_transaksi
                     (school_id, tahun, jenis, tahap, tanggal, no_bukti, kode_kegiatan, kode_rekening, jenis_belanja, uraian, penerima_nama, cara_bayar, nominal_bruto, ppn, pph_jenis, pph_nilai, status_pajak, catatan, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))"
                );
                $cntIn = 0;
                $cntSkip = 0;
                $yrTouched = [];
                if ($st) {
                    foreach ($rows as $rw) {
                        if (!is_array($rw)) continue;
                        $jns = (($rw['jenis'] ?? '') === 'terima') ? 'terima' : 'belanja';
                        $tgl = trim((string)($rw['tanggal'] ?? date('Y-m-d')));
                        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = date('Y-m-d');
                        $yrR = (int)date('Y', strtotime($tgl) ?: time());
                        $nb  = mb_substr(trim((string)($rw['no_bukti'] ?? '')), 0, 80);
                        $nom = max(0, (int)($rw['nominal'] ?? 0));
                        $ur  = mb_substr(trim((string)($rw['uraian'] ?? '')), 0, 255);
                        if ($nom <= 0 || $ur === '' || $ur === '-' || $ur === '—' || $ur === '--') continue;

                        $k1 = strtolower($jns . '|' . $tgl . '|' . $nb . '|' . $nom);
                        $k2 = strtolower($jns . '|' . $tgl . '|' . $nom);
                        if ($skipDup && (isset($exist[$k1]) || ($nb === '' && isset($exist[$k2])))) {
                            $cntSkip++;
                            continue;
                        }
                        if ($nb === '') $nb = bosp_next_bukti_no($koneksi, $school_id, $tgl, $jns);
                        $kk = mb_substr(trim((string)($rw['kode_kegiatan'] ?? '')), 0, 120);
                        $kr = mb_substr(trim((string)($rw['kode_rekening'] ?? '')), 0, 120);
                        $cara = mb_substr(trim((string)($rw['cara_bayar'] ?? (!empty($rw['is_siplah']) ? 'SIPLah Transfer' : 'Non-Tunai / Bank'))), 0, 30);
                        $ppn = max(0, (int)($rw['ppn'] ?? 0));
                        $pphJ = mb_substr(trim((string)($rw['pph_jenis'] ?? '')), 0, 30);
                        $pphN = max(0, (int)($rw['pph_nilai'] ?? 0));
                        $stPjk = in_array(($rw['status_pajak'] ?? ''), ['none', 'belum_setor', 'sudah_setor'], true) ? (string)$rw['status_pajak'] : 'none';
                        $jb = $jns === 'terima' ? 'Penerimaan' : 'Barang & Jasa';
                        $penNm = !empty($rw['is_siplah']) ? 'Penyedia SIPLah' : '';
                        $cat = 'Impor PDF BKU ARKAS (' . $srcNorm . ')';
                        mysqli_stmt_bind_param($st, 'iissssssssssiisissi', $school_id, $yrR, $jns, $srcNorm, $tgl, $nb, $kk, $kr, $jb, $ur, $penNm, $cara, $nom, $ppn, $pphJ, $pphN, $stPjk, $cat, $uid);
                        if (mysqli_stmt_execute($st)) {
                            $cntIn++;
                            $yrTouched[$yrR] = true;
                            $exist[$k1] = true;
                        }
                    }
                    mysqli_stmt_close($st);
                }
                if (is_array($meta)) {
                    $kp = trim((string)($meta['kepsek_nama'] ?? ''));
                    $bn = trim((string)($meta['bendahara_nama'] ?? ''));
                    if ($kp !== '' && $ctx['cfg']['kepsek_nama'] === '') {
                        @mysqli_query($koneksi, "UPDATE bosp_setting SET kepsek_nama='" . mysqli_real_escape_string($koneksi, $kp) . "' WHERE $schWhere LIMIT 1");
                    }
                    if ($bn !== '' && $ctx['cfg']['bendahara_nama'] === '') {
                        @mysqli_query($koneksi, "UPDATE bosp_setting SET bendahara_nama='" . mysqli_real_escape_string($koneksi, $bn) . "' WHERE $schWhere LIMIT 1");
                    }
                }
                foreach (array_keys($yrTouched) as $yt) {
                    bosp_recalc_rkas_realisasi($koneksi, $school_id, (int)$yt);
                }
                if (!empty($meta['bulan'])) {
                    $bulan = (int)$meta['bulan'];
                    $ctx['bulan'] = $bulan;
                }
                $sumber = $srcNorm;
                $ctx['sumber'] = $sumber;
                $ctx['pesan'] = "Berhasil menyimpan {$cntIn} transaksi BKU [{$srcNorm}]" . ($cntSkip > 0 ? " ({$cntSkip} duplikat dilewati)" : '') . '.';
                $ctx['tipe'] = ($cntIn > 0 || $cntSkip > 0) ? 'success' : 'error';
            }
        } elseif ($aksi === 'simpan_rapbs') {
            $payload = json_decode((string)($_POST['rkas_payload_json'] ?? '[]'), true);
            $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
            $itemsIn = is_array($payload['items'] ?? null) ? $payload['items'] : [];
            $impTahun = max(2020, min(2050, (int)($meta['tahun'] ?? $tahun)));
            $impBulan = max(0, min(12, (int)($_POST['rkas_bulan'] ?? ($meta['bulan'] ?? 0))));
            $srcPickRaw = trim((string)($_POST['rkas_sumber'] ?? 'AUTO'));
            $forcedSrc = ($srcPickRaw !== '' && strcasecmp($srcPickRaw, 'AUTO') !== 0)
                ? (strcasecmp($srcPickRaw, 'Lainnya') === 0 ? 'Lainnya' : bosp_normalize_sumber_dana($srcPickRaw))
                : '';

            if (!$itemsIn) {
                $ctx['pesan'] = 'Tidak ada item belanja RAPBS untuk disimpan.';
                $ctx['tipe'] = 'error';
            } else {
                // Hapus slot lama sesuai sumber & bulan agar tidak numpuk dobel saat re-upload bulan sama
                $srcSet = [];
                foreach ($itemsIn as $it0) {
                    if (!is_array($it0)) continue;
                    $s0 = $forcedSrc !== '' ? $forcedSrc : bosp_normalize_sumber_dana((string)($it0['sumber_dana'] ?? ($meta['sumber_utama'] ?? 'BOSP Reguler')));
                    $srcSet[$s0] = true;
                }
                foreach (array_keys($srcSet) as $sk) {
                    $cl = bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sk);
                    if ($cl !== '') {
                        @mysqli_query($koneksi, "DELETE FROM bosp_rkas WHERE $schWhere AND tahun = $impTahun AND bulan = $impBulan AND ($cl)");
                    }
                }
                $rekMap = bosp_rkas_known_rekening_map($koneksi, $school_id, $impTahun);
                $st = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_rkas
                     (school_id, tahun, bulan, sumber_dana, no_urut, kode_kegiatan, nama_kegiatan, kode_rekening, nama_rekening, kode_item, uraian, jenis_belanja, anggaran)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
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
                        $nu = max(0, (int)($it['no_urut'] ?? 0));
                        $kk = mb_substr(trim((string)($it['kode_kegiatan'] ?? '')), 0, 40);
                        $nk = mb_substr(trim((string)($it['nama_kegiatan'] ?? '')), 0, 255);
                        $kr = mb_substr(trim((string)($it['kode_rekening'] ?? '')), 0, 40);
                        $nr = mb_substr(trim((string)($it['nama_rekening'] ?? '')) ?: ($rekMap[$kr] ?? ''), 0, 255);
                        $ki = mb_substr(trim((string)($it['kode_item'] ?? '')), 0, 20);
                        $jb = mb_substr(trim((string)($it['jenis_belanja'] ?? 'Belanja Operasi')), 0, 40) ?: 'Belanja Operasi';
                        mysqli_stmt_bind_param($st, 'iiisisssssssi', $school_id, $impTahun, $impBulan, $src, $nu, $kk, $nk, $kr, $nr, $ki, $ur, $jb, $ang);
                        if (mysqli_stmt_execute($st)) {
                            $ins++;
                            $totAng += $ang;
                        }
                    }
                    mysqli_stmt_close($st);
                }
                bosp_recalc_rkas_realisasi($koneksi, $school_id, $impTahun);
                $tahun = $impTahun;
                $bulan = $impBulan;
                $ctx['tahun'] = $tahun;
                $ctx['bulan'] = $bulan;
                if (count($savedSrcs) === 1) {
                    $sumber = array_key_first($savedSrcs);
                    $ctx['sumber'] = $sumber;
                }
                $slotLbl = bosp_rkas_bulan_label($impBulan);
                $ctx['pesan'] = "Berhasil menyimpan {$ins} item RAPBS (" . implode(', ', array_keys($savedSrcs)) . ") slot {$slotLbl} · Total " . bosp_rupiah($totAng) . '.';
            }
        } elseif ($aksi === 'hapus_trx') {
            $delId = max(0, (int)($_POST['id_trx'] ?? 0));
            if ($delId > 0) {
                @mysqli_query($koneksi, "DELETE FROM bosp_transaksi WHERE id_trx = $delId AND $schWhere LIMIT 1");
                bosp_recalc_rkas_realisasi($koneksi, $school_id, $tahun);
                $ctx['pesan'] = 'Transaksi BKU dihapus.';
            }
        } elseif ($aksi === 'hapus_trx_kosong') {
            $bDelT = $bulan > 0 ? (" AND MONTH(tanggal) = " . (int)$bulan) : '';
            @mysqli_query($koneksi, "DELETE FROM bosp_transaksi WHERE $schWhere AND tahun = $tahun $bDelT AND (TRIM(uraian) IN ('', '-', '—', '--'))");
            $affEmpty = max(0, (int)mysqli_affected_rows($koneksi));
            bosp_recalc_rkas_realisasi($koneksi, $school_id, $tahun);
            $ctx['pesan'] = $affEmpty > 0 ? "Berhasil menghapus {$affEmpty} transaksi tanpa uraian." : 'Tidak ada transaksi tanpa uraian.';
        } elseif ($aksi === 'hapus_trx_massal') {
            $ids = bosp_parse_id_csv((string)($_POST['ids_csv'] ?? ''));
            if ($ids) {
                $inSql = implode(',', $ids);
                @mysqli_query($koneksi, "DELETE FROM bosp_transaksi WHERE id_trx IN ($inSql) AND $schWhere");
                $affB = max(0, (int)mysqli_affected_rows($koneksi));
                bosp_recalc_rkas_realisasi($koneksi, $school_id, $tahun);
                $ctx['pesan'] = "Berhasil menghapus {$affB} transaksi BKU terpilih.";
            }
        } elseif ($aksi === 'hapus_trx_slot') {
            $delB = max(0, min(12, (int)($_POST['del_bulan'] ?? 0)));
            $delS = trim((string)($_POST['del_sumber'] ?? ''));
            $bSql = $delB > 0 ? (" AND MONTH(tanggal) = " . $delB) : '';
            $sSql = ($delS !== '' && strcasecmp($delS, 'Semua') !== 0) ? (' AND (' . bosp_sumber_sql_clause($koneksi, 'tahap', $delS) . ')') : '';
            @mysqli_query($koneksi, "DELETE FROM bosp_transaksi WHERE $schWhere AND tahun = $tahun $bSql $sSql");
            $affB2 = max(0, (int)mysqli_affected_rows($koneksi));
            bosp_recalc_rkas_realisasi($koneksi, $school_id, $tahun);
            $ctx['pesan'] = $affB2 > 0 ? "Berhasil membersihkan {$affB2} transaksi BKU." : 'Tidak ada transaksi BKU pada filter ini.';
        } elseif ($aksi === 'hapus_rkas_massal') {
            $ids = bosp_parse_id_csv((string)($_POST['ids_csv'] ?? ''));
            if ($ids) {
                $inSql = implode(',', $ids);
                @mysqli_query($koneksi, "DELETE FROM bosp_rkas WHERE id_rkas IN ($inSql) AND $schWhere");
                $affR = max(0, (int)mysqli_affected_rows($koneksi));
                $ctx['pesan'] = "Berhasil menghapus {$affR} item RAPBS terpilih.";
            }
            $_REQUEST['pane'] = 'rkas';
        } elseif ($aksi === 'hapus_rkas_slot') {
            $delB = max(0, min(12, (int)($_POST['del_bulan'] ?? 0)));
            $delS = trim((string)($_POST['del_sumber'] ?? ''));
            $bDelSql = $delB > 0 ? (" AND bulan = " . $delB) : '';
            $cl = ($delS !== '' && strcasecmp($delS, 'Semua') !== 0)
                ? (' AND (' . bosp_sumber_sql_clause($koneksi, 'sumber_dana', $delS) . ')')
                : '';
            @mysqli_query($koneksi, "DELETE FROM bosp_rkas WHERE $schWhere AND tahun = $tahun $bDelSql $cl");
            $aff = max(0, (int)mysqli_affected_rows($koneksi));
            $ctx['pesan'] = $aff > 0
                ? "Berhasil menghapus {$aff} item RAPBS."
                : 'Tidak ada item RAPBS yang cocok untuk dihapus pada filter ini.';
            $_REQUEST['pane'] = 'rkas';
        } elseif ($aksi === 'hapus_rkas_item') {
            $delRid = max(0, (int)($_POST['id_rkas'] ?? 0));
            if ($delRid > 0) {
                @mysqli_query($koneksi, "DELETE FROM bosp_rkas WHERE id_rkas = $delRid AND $schWhere LIMIT 1");
                $ctx['pesan'] = '1 item RAPBS dihapus.';
            }
            $_REQUEST['pane'] = 'rkas';
        }
    }
}

// Ringkasan terpisah per sumber dana (BOSP Reguler, BOSP Kinerja / BOSKIN, SiLPA, Lainnya)
$srcBuckets = [
    'BOSP Reguler' => ['label' => '📘 BOSP Reguler', 'rkas' => 0, 'rkas_cnt' => 0, 'terima' => 0, 'belanja' => 0, 'trx_cnt' => 0],
    'BOSP Kinerja' => ['label' => '🏆 BOSKIN (Kinerja)', 'rkas' => 0, 'rkas_cnt' => 0, 'terima' => 0, 'belanja' => 0, 'trx_cnt' => 0],
    'SiLPA'        => ['label' => '📦 SiLPA', 'rkas' => 0, 'rkas_cnt' => 0, 'terima' => 0, 'belanja' => 0, 'trx_cnt' => 0],
    'Lainnya'      => ['label' => '📌 Lainnya (BOSDA/Dll)', 'rkas' => 0, 'rkas_cnt' => 0, 'terima' => 0, 'belanja' => 0, 'trx_cnt' => 0],
];
$bucketKeyFor = function (string $s): string {
    $n = bosp_normalize_sumber_dana($s);
    if ($n === 'BOSP Reguler' || strcasecmp($s, 'Tahap 1') === 0 || strcasecmp($s, 'Tahap 2') === 0 || trim($s) === '') return 'BOSP Reguler';
    if ($n === 'BOSP Kinerja') return 'BOSP Kinerja';
    if ($n === 'SiLPA') return 'SiLPA';
    return 'Lainnya';
};

$bCondRkas = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
$qBkR = @mysqli_query($koneksi, "SELECT sumber_dana, COUNT(*) AS cnt, COALESCE(SUM(anggaran),0) AS tot FROM bosp_rkas WHERE $schWhere AND tahun = $tahun $bCondRkas GROUP BY sumber_dana");
if ($qBkR) {
    while ($rw = mysqli_fetch_assoc($qBkR)) {
        $bk = $bucketKeyFor((string)$rw['sumber_dana']);
        $srcBuckets[$bk]['rkas'] += (int)$rw['tot'];
        $srcBuckets[$bk]['rkas_cnt'] += (int)$rw['cnt'];
    }
}
$bCondTrx = $bulan > 0 ? (" AND MONTH(tanggal) = " . (int)$bulan) : '';
$qBkT = @mysqli_query($koneksi, "SELECT tahap, jenis, COUNT(*) AS cnt, COALESCE(SUM(nominal_bruto),0) AS tot FROM bosp_transaksi WHERE $schWhere AND tahun = $tahun $bCondTrx GROUP BY tahap, jenis");
if ($qBkT) {
    while ($rw = mysqli_fetch_assoc($qBkT)) {
        $bk = $bucketKeyFor((string)$rw['tahap']);
        if ($rw['jenis'] === 'terima') $srcBuckets[$bk]['terima'] += (int)$rw['tot'];
        else $srcBuckets[$bk]['belanja'] += (int)$rw['tot'];
        $srcBuckets[$bk]['trx_cnt'] += (int)$rw['cnt'];
    }
}

// Daftar transaksi BKU & RAPBS terfilter
$sCondTrx = ($sumber !== 'Semua') ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'tahap', $sumber)) : '';
$trxRows = [];
$qt = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE $schWhere AND tahun = $tahun $bCondTrx $sCondTrx ORDER BY tanggal DESC, id_trx DESC LIMIT 200");
if ($qt) {
    while ($r = mysqli_fetch_assoc($qt)) $trxRows[] = $r;
}

$sCondRkas = ($sumber !== 'Semua') ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber)) : '';
$rkasRows = [];
$qr = @mysqli_query($koneksi, "SELECT * FROM bosp_rkas WHERE $schWhere AND tahun = $tahun $bCondRkas $sCondRkas ORDER BY (bulan = 0) ASC, bulan ASC, no_urut ASC, id_rkas ASC LIMIT 400");
if ($qr) {
    while ($r = mysqli_fetch_assoc($qr)) $rkasRows[] = $r;
}
$siUsage = bosp_rkas_si_usage_map($koneksi, $school_id, $tahun, 0);
$reqPane = trim((string)($_REQUEST['pane'] ?? ''));
if ($reqPane === 'rkas' || $reqPane === 'bku') {
    $activePane = $reqPane;
} else {
    $activePane = (!$trxRows && $rkasRows) ? 'rkas' : 'bku';
}

bosp_render_top(
    $ctx,
    'index',
    '📂 Data Awal BOSP & BOSKIN',
    'Upload PDF BKU ARKAS atau PDF RAPBS — otomatis terpisah antara BOSP Reguler, BOSKIN, dan sumber lainnya.'
);
$qs = bosp_qs($ctx);
$hasAnyAwalData = !empty($trxRows) || !empty($rkasRows);
?>

<section class="bs-grid4">
  <?php foreach ($srcBuckets as $sbKey => $sb):
      $isZero = ($sb['belanja'] <= 0 && $sb['rkas'] <= 0 && $sb['terima'] <= 0);
      $isAct = ($sumber === $sbKey);
      $nextSrc = $isAct ? 'Semua' : $sbKey;
  ?>
    <a href="?<?= bosp_h(bosp_qs($ctx, ['sumber' => $nextSrc])); ?>" class="bs-stat <?= ($isZero && !$isAct) ? 'is-zero' : ''; ?>" title="<?= $isAct ? 'Klik untuk tampilkan semua sumber' : 'Klik untuk filter sumber ini'; ?>" style="text-decoration:none;<?= $isAct ? 'border-color:#38bdf8;background:rgba(37,99,235,.10);' : ''; ?>">
      <small><?= $sb['label']; ?><?= $isAct ? ' ✓' : ''; ?></small>
      <strong><?= bosp_h(bosp_rupiah($sb['belanja'] > 0 ? $sb['belanja'] : $sb['rkas'])); ?></strong>
      <span>
        RAPBS: <?= bosp_h(bosp_rupiah($sb['rkas'])); ?> (<?= $sb['rkas_cnt']; ?> item) · Masuk: <?= bosp_h(bosp_rupiah($sb['terima'])); ?>
      </span>
    </a>
  <?php endforeach; ?>
</section>

<section class="bs-card" id="uploadCardAwal" style="<?= $hasAnyAwalData ? 'display:none;' : ''; ?>">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px">
    <h2 style="margin:0">⬆️ Upload PDF BKU ARKAS atau RAPBS</h2>
    <?php if ($hasAnyAwalData): ?>
      <button type="button" class="bs-btn muted sm" id="btnCloseUploadAwal">✕ Sembunyikan</button>
    <?php endif; ?>
  </div>
  <div class="bs-drop">
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
      <label class="bs-file-pick">
        <span>📄 Pilih File PDF ARKAS</span>
        <input type="file" id="inpAwalPdf" accept=".pdf,application/pdf">
      </label>
      <span id="awalFileName" style="font-size:12.5px;color:var(--play-muted,#64748b)">Pilih 1 PDF BKU atau RAPBS — otomatis dibaca &amp; dipisah sumber dananya</span>
    </div>
  </div>
  <div id="awalStatus" class="bs-alert" style="display:none;margin-top:10px;margin-bottom:0"></div>
  <div id="awalPreviewBox" style="display:none;margin-top:14px;border-top:1px dashed var(--play-row-border,#cbd5e1);padding-top:14px"></div>
</section>

<section class="bs-card">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px">
    <div class="bs-subtabs" role="tablist">
      <button type="button" class="bs-subtab <?= $activePane === 'bku' ? 'active' : ''; ?> awal-tab-btn" data-pane="bku">📒 Transaksi BKU (<?= count($trxRows); ?>)</button>
      <button type="button" class="bs-subtab <?= $activePane === 'rkas' ? 'active' : ''; ?> awal-tab-btn" data-pane="rkas">📋 Item RAPBS (<?= count($rkasRows); ?>)</button>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <input type="search" id="awalSearch" class="bs-fc" style="width:220px;min-height:34px;font-size:12.5px" placeholder="🔍 Cari uraian / bukti...">
      <?php if ($hasAnyAwalData): ?>
        <label class="bs-btn sm" for="inpAwalPdf" id="btnQuickUploadAwal" style="cursor:pointer" title="Upload PDF BKU atau RAPBS baru">⬆️ Upload PDF</label>
      <?php endif; ?>
      <?php
        $emptyTrxCount = 0;
        foreach ($trxRows as $trTmp) {
            $utTmp = trim((string)($trTmp['uraian'] ?? ''));
            if ($utTmp === '' || $utTmp === '-' || $utTmp === '—' || $utTmp === '--') $emptyTrxCount++;
        }
      ?>
      <?php if ($trxRows || $rkasRows): ?>
        <details class="bs-more">
          <summary class="bs-btn muted sm" title="Menu pembersihan data">🧹 Bersihkan ▾</summary>
          <div class="bs-more-menu">
            <?php if ($emptyTrxCount > 0): ?>
              <form method="post" action="?<?= bosp_h($qs); ?>" style="margin:0" data-no-lock="1">
                <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                <input type="hidden" name="aksi" value="hapus_trx_kosong">
                <button type="submit" class="bs-btn warn sm">🧹 Hapus <?= $emptyTrxCount; ?> BKU Tanpa Uraian</button>
              </form>
            <?php endif; ?>
            <?php if ($trxRows): ?>
              <form method="post" action="?<?= bosp_h($qs); ?>" style="margin:0" id="formClearBkuSlot" data-no-lock="1">
                <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                <input type="hidden" name="aksi" value="hapus_trx_slot">
                <input type="hidden" name="del_bulan" value="<?= (int)$bulan; ?>">
                <input type="hidden" name="del_sumber" value="<?= bosp_h($sumber); ?>">
                <button type="button" class="bs-btn danger sm" id="btnClearBkuSlot" data-cnt="<?= count($trxRows); ?>" style="background:#dc2626;color:#fff">🗑️ Kosongkan BKU (<?= count($trxRows); ?>)</button>
              </form>
            <?php endif; ?>
            <?php if ($rkasRows):
                $clearLbl = $bulan > 0
                    ? ('🗑️ Kosongkan RAPBS ' . bosp_bulan_nama($bulan) . ' (' . count($rkasRows) . ')')
                    : ('🗑️ Kosongkan Semua RAPBS (' . count($rkasRows) . ')');
            ?>
              <form method="post" action="?<?= bosp_h($qs); ?>" style="margin:0" id="formClearRkasSlot" data-no-lock="1">
                <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                <input type="hidden" name="aksi" value="hapus_rkas_slot">
                <input type="hidden" name="pane" value="rkas">
                <input type="hidden" name="del_bulan" value="<?= (int)$bulan; ?>">
                <input type="hidden" name="del_sumber" value="<?= bosp_h($sumber); ?>">
                <button type="button" class="bs-btn danger sm" id="btnClearRkasSlot" data-cnt="<?= count($rkasRows); ?>" style="background:#dc2626;color:#fff"><?= bosp_h($clearLbl); ?></button>
              </form>
            <?php endif; ?>
          </div>
        </details>
      <?php endif; ?>
    </div>
  </div>

  <div id="paneAwalBku" style="<?= $activePane === 'bku' ? '' : 'display:none;'; ?>">
    <?php if ($trxRows): ?>
    <div class="bs-bulk-bar" id="bkuBulkBar">
      <div style="font-size:13px">
        <strong id="bkuBulkInfoLbl">0 baris dipilih</strong>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <a href="#" class="bs-btn print sm" id="btnBulkMakeSi" style="display:none">💸 Buat SI Gabungan</a>
        <form method="post" action="?<?= bosp_h($qs); ?>" style="margin:0" id="formBulkDelBku" data-no-lock="1">
          <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
          <input type="hidden" name="aksi" value="hapus_trx_massal">
          <input type="hidden" name="ids_csv" id="bkuBulkIdsCsv" value="">
          <button type="button" class="bs-btn danger sm" id="btnBulkDelBku" disabled style="display:none;background:#dc2626;color:#fff">🗑️ Hapus Terpilih (0)</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
    <div class="bs-tbl-wrap">
      <table class="bs-tbl" id="tblAwalBku">
        <thead>
          <tr>
            <th style="width:32px;text-align:center"><input type="checkbox" id="chkBkuAll" title="Pilih semua BKU yang tampil"></th>
            <th>Tanggal &amp; Bukti</th>
            <th>Sumber</th>
            <th>Uraian Belanja / Penerimaan</th>
            <th class="bs-num">Nominal</th>
            <th>Aksi Cepat</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($trxRows as $tr):
              $isIn = $tr['jenis'] === 'terima';
              $isSip = !$isIn && bosp_is_siplah_trx($tr);
              $hay = strtolower($tr['no_bukti'] . ' ' . $tr['uraian'] . ' ' . $tr['tahap'] . ' ' . $tr['penerima_nama']);
          ?>
            <tr data-search="<?= bosp_h($hay); ?>">
              <td style="text-align:center"><input type="checkbox" class="chk-bku-row" value="<?= (int)$tr['id_trx']; ?>" data-belanja="<?= $isIn ? '0' : '1'; ?>" data-nom="<?= $isIn ? 0 : (int)$tr['nominal_bruto']; ?>"></td>
              <td style="white-space:nowrap"><strong><?= bosp_h($tr['no_bukti']); ?></strong><br><small><?= bosp_h($tr['tanggal']); ?></small></td>
              <td style="white-space:nowrap">
                <span class="bs-pill <?= bosp_source_badge_class((string)$tr['tahap']); ?>"><?= bosp_h(bosp_sumber_short_label((string)$tr['tahap'])); ?></span>
                <?php if ($isIn): ?>
                  <div><span class="bs-pill ok" style="margin-top:3px">Masuk</span></div>
                <?php elseif ($isSip): ?>
                  <div><span class="bs-pill info" style="margin-top:3px">🛒 SIPLah</span></div>
                <?php endif; ?>
              </td>
              <td>
                <strong><?= bosp_h($tr['uraian']); ?></strong>
                <?php if (!empty($tr['penerima_nama'])): ?><div><small>🏪 <?= bosp_h($tr['penerima_nama']); ?></small></div><?php endif; ?>
              </td>
              <td class="bs-num"><strong><?= bosp_h(bosp_rupiah($tr['nominal_bruto'])); ?></strong></td>
              <td style="white-space:nowrap">
                <div style="display:inline-flex;gap:4px;align-items:center">
                  <?php if (!$isIn): ?>
                    <a class="bs-btn print sm" href="si.php?<?= bosp_h($qs); ?>&amp;from_trx=<?= (int)$tr['id_trx']; ?>" title="Buat Surat SI dari transaksi ini">💸 SI</a>
                    <a class="bs-btn save sm" href="cetak.php?doc=paket_spj&amp;id=<?= (int)$tr['id_trx']; ?>&amp;<?= bosp_h($qs); ?>" title="Cetak Paket SPJ">🖨️ SPJ</a>
                    <a class="bs-btn muted sm" href="spj.php?<?= bosp_h($qs); ?>&amp;edit_trx=<?= (int)$tr['id_trx']; ?>" title="Edit / Lengkapi Toko &amp; Rincian SPJ">✏️</a>
                  <?php endif; ?>
                  <form method="post" action="?<?= bosp_h($qs); ?>" style="margin:0" onsubmit="return confirm('Hapus baris BKU ini?')">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="hapus_trx">
                    <input type="hidden" name="id_trx" value="<?= (int)$tr['id_trx']; ?>">
                    <button type="submit" class="bs-btn danger sm" title="Hapus baris">✕</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$trxRows): ?>
            <tr><td colspan="6" style="text-align:center;padding:24px;opacity:.75">Belum ada transaksi BKU tersimpan untuk filter ini. Upload PDF BKU ARKAS di kotak atas.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div id="paneAwalRkas" style="<?= $activePane === 'rkas' ? '' : 'display:none;'; ?>">
    <?php if ($rkasRows): ?>
    <div style="display:flex;justify-content:flex-start;align-items:center;margin-bottom:8px;gap:8px;flex-wrap:wrap">
      <form method="post" action="?<?= bosp_h($qs); ?>" style="margin:0" id="formBulkDelRkas" data-no-lock="1">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="hapus_rkas_massal">
        <input type="hidden" name="pane" value="rkas">
        <input type="hidden" name="ids_csv" id="rkasBulkIdsCsv" value="">
        <button type="button" class="bs-btn danger sm" id="btnBulkDelRkas" disabled style="display:none;background:#dc2626;color:#fff">🗑️ Hapus Terpilih (0)</button>
      </form>
    </div>
    <?php endif; ?>
    <div class="bs-tbl-wrap">
      <table class="bs-tbl" id="tblAwalRkas">
        <thead>
          <tr>
            <th style="width:32px;text-align:center"><input type="checkbox" id="chkRkasAll" title="Pilih semua RAPBS yang tampil"></th>
            <th>Bulan &amp; Sumber</th>
            <th>Uraian Belanja RAPBS</th>
            <th class="bs-num">Anggaran &amp; Sisa</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rkasRows as $rk):
              $rid = (int)$rk['id_rkas'];
              $ang = (int)$rk['anggaran'];
              $rel = (int)$rk['realisasi'];
              $siU = (int)($siUsage[$rid] ?? 0);
              $sisa = max(0, $ang - $rel - $siU);
              $locked = ($siU > 0 && $rel < $ang);
              $hay = strtolower($rk['uraian'] . ' ' . $rk['nama_kegiatan'] . ' ' . $rk['kode_rekening'] . ' ' . $rk['sumber_dana']);
          ?>
            <tr data-search="<?= bosp_h($hay); ?>" class="<?= $locked ? 'bs-rkas-locked' : ''; ?>">
              <td style="text-align:center"><input type="checkbox" class="chk-rkas-row" value="<?= $rid; ?>"></td>
              <td style="white-space:nowrap">
                <span class="bs-pill <?= (int)$rk['bulan'] > 0 ? 'info' : 'muted'; ?>"><?= bosp_h(bosp_rkas_bulan_label((int)$rk['bulan'], true)); ?></span>
                <div><span class="bs-pill <?= bosp_source_badge_class((string)$rk['sumber_dana']); ?>" style="margin-top:3px"><?= bosp_h(bosp_sumber_short_label((string)$rk['sumber_dana'])); ?></span></div>
              </td>
              <td>
                <strong><?= bosp_h($rk['uraian']); ?></strong>
                <div><small><?= bosp_h($rk['kode_rekening'] . ($rk['nama_rekening'] ? (' · ' . $rk['nama_rekening']) : '')); ?></small></div>
              </td>
              <td class="bs-num">
                <strong><?= bosp_h(bosp_rupiah($ang)); ?></strong>
                <div><small style="color:<?= $sisa > 0 ? '#2563eb' : '#059669'; ?>">Sisa: <?= bosp_h(bosp_rupiah($sisa)); ?></small></div>
              </td>
              <td style="white-space:nowrap">
                <div style="display:flex;gap:5px;flex-wrap:wrap">
                  <a class="bs-btn print sm" href="si.php?<?= bosp_h($qs); ?>&amp;from_rkas=<?= $rid; ?>">💸 Bikin SI</a>
                  <a class="bs-btn muted sm" href="stockopname.php?<?= bosp_h($qs); ?>">📦 Opname</a>
                  <form method="post" action="?<?= bosp_h($qs); ?>" style="margin:0" data-no-lock="1">
                    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                    <input type="hidden" name="aksi" value="hapus_rkas_item">
                    <input type="hidden" name="pane" value="rkas">
                    <input type="hidden" name="id_rkas" value="<?= $rid; ?>">
                    <button type="submit" class="bs-btn danger sm" title="Hapus item ini">✕</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rkasRows): ?>
            <tr><td colspan="5" style="text-align:center;padding:24px;opacity:.75">Belum ada data RAPBS untuk filter ini. Upload PDF RAPBS di kotak atas.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<script>
(function () {
    var inp = document.getElementById('inpAwalPdf');
    var st = document.getElementById('awalStatus');
    var box = document.getElementById('awalPreviewBox');

    function setSt(html, isErr) {
        st.style.display = 'block';
        st.className = 'bs-alert ' + (isErr ? 'error' : 'success');
        st.innerHTML = html;
    }

    async function parsePdfSmart(file) {
        try {
            var pages = await window.bospExtractPdfPages(file, 0);
            var hasTxt = pages.some(function (pg) { return Array.isArray(pg) && pg.length > 0; });
            if (hasTxt) {
                var fd = new FormData();
                fd.append('csrf_token', window.BOSP_CSRF);
                fd.append('parse_mode', 'pages');
                fd.append('pages_json', JSON.stringify(pages));
                var r1 = await fetch('?ajax=parse_pdf&tahun=<?= (int)$tahun; ?>', { method: 'POST', body: fd });
                var j1 = await r1.json();
                if (j1 && j1.ok) return j1;
            }
        } catch (_e) {}
        var fd2 = new FormData();
        fd2.append('csrf_token', window.BOSP_CSRF);
        fd2.append('parse_mode', 'pdf');
        fd2.append('pdf_file', file);
        var r2 = await fetch('?ajax=parse_pdf&tahun=<?= (int)$tahun; ?>', { method: 'POST', body: fd2 });
        var j2 = await r2.json();
        if (j2 && j2.ok) return j2;
        throw new Error((j2 && j2.error) || 'Gagal membaca teks PDF. Pastikan PDF asli ekspor ARKAS.');
    }

    function sourceOptionsHtml(selected) {
        var opts = [
            ['BOSP Reguler', '📘 BOSP Reguler'],
            ['BOSP Kinerja', '🏆 BOSKIN (BOSP Kinerja)'],
            ['SiLPA', '📦 SiLPA'],
            ['Lainnya', '📌 Lainnya (BOSDA / Afirmasi / Dll)']
        ];
        var selNorm = String(selected || '').toLowerCase();
        var defVal = 'BOSP Reguler';
        if (selNorm.indexOf('kinerja') !== -1 || selNorm.indexOf('boskin') !== -1) defVal = 'BOSP Kinerja';
        else if (selNorm.indexOf('silpa') !== -1) defVal = 'SiLPA';
        else if (selNorm.indexOf('daerah') !== -1 || selNorm.indexOf('afirmasi') !== -1 || selNorm === 'lainnya') defVal = 'Lainnya';
        return opts.map(function (o) {
            return '<option value="' + window.bospEsc(o[0]) + '"' + (o[0] === defVal ? ' selected' : '') + '>' + o[1] + '</option>';
        }).join('');
    }

    function renderPreview(json, fileName) {
        var meta = json.meta || {};
        box.style.display = 'block';

        if (json.doc_type === 'bku') {
            var rows = Array.isArray(json.rows) ? json.rows : [];
            var cleanRows = [];
            var dupCount = 0;
            var emptySkipped = 0;
            rows.forEach(function (r) {
                var jns = r.jenis_trx || r.jenis || '';
                var nom = parseInt(r.nominal || 0, 10) || 0;
                var uTrim = String(r.uraian || '').trim();
                var hasUraian = uTrim !== '' && uTrim !== '-' && uTrim !== '—' && uTrim !== '--';
                var can = (jns === 'terima' || jns === 'belanja') && nom > 0;
                if (can && !hasUraian) { emptySkipped++; return; }
                if (r.already_exists) { if (can) dupCount++; return; }
                if (can && r.include_default !== false && hasUraian) {
                    cleanRows.push({
                        jenis: jns,
                        tanggal: r.tanggal || '<?= date('Y-m-d'); ?>',
                        no_bukti: r.no_bukti || '',
                        kode_kegiatan: r.kode_kegiatan || '',
                        kode_rekening: r.kode_rekening || '',
                        uraian: uTrim,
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

            function drawBkuPreview() {
                var rowHtml = cleanRows.slice(0, 20).map(function (rw, idx) {
                    var j = rw.jenis === 'terima' ? 'Masuk' : 'Belanja';
                    return '<tr><td><strong>' + window.bospEsc(rw.no_bukti || '-') + '</strong><br><small>' + window.bospEsc(rw.tanggal || '-') + '</small></td>'
                        + '<td><span class="bs-pill ' + (j === 'Masuk' ? 'ok' : 'info') + '">' + j + '</span>' + (rw.is_siplah ? ' <span class="bs-pill info">SIPLah</span>' : '') + '</td>'
                        + '<td>' + window.bospEsc(rw.uraian) + '</td>'
                        + '<td class="bs-num"><strong>' + window.bospFmtRp(rw.nominal) + '</strong></td>'
                        + '<td style="width:42px;text-align:right"><button type="button" class="bs-btn danger sm btn-drop-prev" data-idx="' + idx + '" title="Hapus baris ini sebelum simpan">✕</button></td></tr>';
                }).join('');

                box.innerHTML = '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px">'
                    + '<span class="bs-pill ok">📒 Terdeteksi: PDF BKU ARKAS (' + window.bospEsc(fileName) + ')</span>'
                    + '<span class="bs-pill info">' + cleanRows.length + ' transaksi baru siap disimpan</span>'
                    + (emptySkipped > 0 ? '<span class="bs-pill muted">' + emptySkipped + ' tanpa uraian dilewati</span>' : '')
                    + (dupCount > 0 ? '<span class="bs-pill muted">' + dupCount + ' sudah tersimpan (dilewati)</span>' : '')
                    + '</div>'
                    + '<div class="bs-tbl-wrap" style="margin-bottom:12px"><table class="bs-tbl"><thead><tr><th>Bukti / Tgl</th><th>Jenis</th><th>Uraian</th><th class="bs-num">Nominal</th><th style="width:42px">Hapus</th></tr></thead><tbody>'
                    + (rowHtml || '<tr><td colspan="5" style="text-align:center">Tidak ada transaksi valid baru yang tersisa.</td></tr>')
                    + '</tbody></table></div>'
                    + (cleanRows.length > 20 ? '<p style="font-size:12px;margin:-4px 0 10px;opacity:.75">Menampilkan 20 dari ' + cleanRows.length + ' baris (semua ikut tersimpan).</p>' : '')
                    + '<form method="post" action="?<?= bosp_h($qs); ?>">'
                    + '  <input type="hidden" name="csrf_token" value="' + window.bospEsc(window.BOSP_CSRF) + '">'
                    + '  <input type="hidden" name="aksi" value="simpan_bku">'
                    + '  <input type="hidden" name="skip_duplicates" value="1">'
                    + '  <input type="hidden" name="bku_meta_json" value="' + window.bospEsc(JSON.stringify(meta)) + '">'
                    + '  <input type="hidden" name="bku_rows_json" value="' + window.bospEsc(JSON.stringify(cleanRows)) + '">'
                    + '  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">'
                    + '    <div class="bs-field" style="margin:0;min-width:220px"><label>Simpan ke Sumber Dana</label><select class="bs-fc" name="bku_sumber">' + sourceOptionsHtml(meta.sumber_dana || '<?= bosp_h($sumber); ?>') + '</select></div>'
                    + '    <button type="submit" class="bs-btn save"' + (cleanRows.length === 0 ? ' disabled' : '') + '>💾 Simpan ' + cleanRows.length + ' Transaksi BKU</button>'
                    + '  </div>'
                    + '</form>';

                box.querySelectorAll('.btn-drop-prev').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var ix = parseInt(this.getAttribute('data-idx') || '-1', 10);
                        if (ix >= 0 && ix < cleanRows.length) {
                            cleanRows.splice(ix, 1);
                            drawBkuPreview();
                        }
                    });
                });
            }
            drawBkuPreview();
            return;
        }

        // RAPBS / RKAS
        var items = Array.isArray(json.items) ? json.items : [];
        var detB = parseInt(meta.bulan || 0, 10) || 0;
        var blnOpts = '<option value="0"' + (detB === 0 ? ' selected' : '') + '>Tahunan (1 Tahun)</option>';
        for (var m = 1; m <= 12; m++) {
            blnOpts += '<option value="' + m + '"' + (detB === m ? ' selected' : '') + '>' + window.bospEsc(window.bospBulanNama(m)) + '</option>';
        }
        var rkHtml = items.slice(0, 10).map(function (it, idx) {
            return '<tr><td>' + (idx + 1) + '</td><td><strong>' + window.bospEsc(it.uraian || '-') + '</strong><br><small>' + window.bospEsc((it.kode_rekening || '') + ' ' + (it.nama_rekening || '')) + '</small></td><td class="bs-num"><strong>' + window.bospFmtRp(it.anggaran || 0) + '</strong></td></tr>';
        }).join('');
        var selisih = parseInt(meta.selisih_belanja || 0, 10) || 0;

        box.innerHTML = '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px">'
            + '<span class="bs-pill ok">📋 Terdeteksi: PDF RAPBS (' + window.bospEsc(fileName) + ')</span>'
            + '<span class="bs-pill info">' + items.length + ' item · Total ' + window.bospFmtRp(meta.total_belanja || 0) + '</span>'
            + (selisih === 0 ? '<span class="bs-pill ok">✓ Jumlah cocok dgn PDF</span>' : '<span class="bs-pill warn">⚠️ Selisih PDF: ' + window.bospFmtRp(selisih) + '</span>')
            + '</div>'
            + '<div class="bs-tbl-wrap" style="margin-bottom:12px"><table class="bs-tbl"><thead><tr><th>#</th><th>Uraian Belanja RAPBS</th><th class="bs-num">Anggaran</th></tr></thead><tbody>'
            + rkHtml + '</tbody></table></div>'
            + '<form method="post" action="?<?= bosp_h($qs); ?>">'
            + '  <input type="hidden" name="csrf_token" value="' + window.bospEsc(window.BOSP_CSRF) + '">'
            + '  <input type="hidden" name="aksi" value="simpan_rapbs">'
            + '  <input type="hidden" name="pane" value="rkas">'
            + '  <input type="hidden" name="rkas_payload_json" value="' + window.bospEsc(JSON.stringify(json)) + '">'
            + '  <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:end">'
            + '    <div class="bs-field" style="margin:0;min-width:170px"><label>Slot Bulan</label><select class="bs-fc" name="rkas_bulan">' + blnOpts + '</select></div>'
            + '    <div class="bs-field" style="margin:0;min-width:220px"><label>Pisah Sumber Dana</label><select class="bs-fc" name="rkas_sumber">' + sourceOptionsHtml(meta.sumber_utama || '<?= bosp_h($sumber); ?>') + '</select></div>'
            + '    <button type="submit" class="bs-btn save">💾 Simpan ' + items.length + ' Item RAPBS</button>'
            + '  </div>'
            + '</form>';
    }

    var upCard = document.getElementById('uploadCardAwal');
    document.getElementById('btnCloseUploadAwal')?.addEventListener('click', function () {
        if (upCard) upCard.style.display = 'none';
    });

    async function handleFile() {
        if (!inp || !inp.files || !inp.files[0]) { alert('Pilih file PDF terlebih dahulu.'); return; }
        if (upCard) {
            upCard.style.display = '';
            upCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        var f = inp.files[0];
        var fnLbl = document.getElementById('awalFileName');
        if (fnLbl) fnLbl.textContent = f.name;
        setSt('⏳ Membaca <strong>' + window.bospEsc(f.name) + '</strong>...', false);
        try {
            var json = await parsePdfSmart(f);
            st.style.display = 'none';
            renderPreview(json, f.name);
        } catch (err) {
            setSt('❌ ' + window.bospEsc(err.message || 'Gagal membaca PDF.'), true);
        }
    }
    inp?.addEventListener('change', function () { if (this.files && this.files[0]) handleFile(); });

    // Tab BKU vs RAPBS & Search
    var pBku = document.getElementById('paneAwalBku');
    var pRkas = document.getElementById('paneAwalRkas');
    document.querySelectorAll('.awal-tab-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var t = this.getAttribute('data-pane');
            document.querySelectorAll('.awal-tab-btn').forEach(function (b) {
                b.classList.toggle('active', b === btn);
            });
            if (pBku) pBku.style.display = (t === 'bku') ? '' : 'none';
            if (pRkas) pRkas.style.display = (t === 'rkas') ? '' : 'none';
        });
    });
    // Multi-centang BKU -> Buat SI Gabungan atau Hapus Massal
    var bkuBulkBar = document.getElementById('bkuBulkBar');
    var bkuBulkInfo = document.getElementById('bkuBulkInfoLbl');
    var btnBulkSi = document.getElementById('btnBulkMakeSi');
    var bkuBulk = window.bospBindBulkTable ? window.bospBindBulkTable({
        checkAllId: 'chkBkuAll', rowSel: '.chk-bku-row', btnDelId: 'btnBulkDelBku',
        formId: 'formBulkDelBku', idsInpId: 'bkuBulkIdsCsv', label: '🗑️ Hapus Terpilih',
        onChange: function (checkedList) {
            if (!bkuBulkBar) return;
            if (!checkedList.length) {
                bkuBulkBar.classList.remove('show');
                return;
            }
            var belanjaIds = [];
            var totBelanja = 0;
            checkedList.forEach(function (cb) {
                if (cb.getAttribute('data-belanja') === '1') {
                    belanjaIds.push(cb.value);
                    totBelanja += parseInt(cb.getAttribute('data-nom') || '0', 10) || 0;
                }
            });
            bkuBulkBar.classList.add('show');
            if (bkuBulkInfo) {
                bkuBulkInfo.textContent = '✓ ' + checkedList.length + ' baris dipilih'
                    + (totBelanja > 0 ? (' · Total Belanja: ' + window.bospFmtRp(totBelanja)) : '');
            }
            if (btnBulkSi) {
                if (belanjaIds.length > 0) {
                    btnBulkSi.style.display = '';
                    btnBulkSi.textContent = '💸 Buat SI Gabungan (' + belanjaIds.length + ')';
                    btnBulkSi.href = 'si.php?<?= $qs; ?>&cart_trx=' + encodeURIComponent(belanjaIds.join(',')) + '&merge_same=1';
                } else {
                    btnBulkSi.style.display = 'none';
                }
            }
        }
    }) : null;
    var rkasBulk = window.bospBindBulkTable ? window.bospBindBulkTable({
        checkAllId: 'chkRkasAll', rowSel: '.chk-rkas-row', btnDelId: 'btnBulkDelRkas',
        formId: 'formBulkDelRkas', idsInpId: 'rkasBulkIdsCsv', label: '🗑️ Hapus Terpilih'
    }) : null;

    document.getElementById('awalSearch')?.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('#tblAwalBku tbody tr[data-search], #tblAwalRkas tbody tr[data-search]').forEach(function (tr) {
            tr.style.display = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
        });
        bkuBulk?.sync();
        rkasBulk?.sync();
    });

    function bindTwoClickClear(btnId, formId, word) {
        var btn = document.getElementById(btnId);
        if (!btn) return;
        var armed = false, tmr = null;
        btn.addEventListener('click', function () {
            if (!armed) {
                armed = true;
                var cnt = btn.getAttribute('data-cnt') || 'semua';
                btn.dataset.origTxt = btn.textContent;
                btn.textContent = '⚠️ Klik Sekali Lagi: Hapus ' + cnt + ' ' + word + '!';
                btn.style.background = '#991b1b';
                tmr = setTimeout(function () {
                    armed = false;
                    if (btn.dataset.origTxt) btn.textContent = btn.dataset.origTxt;
                    btn.style.background = '#dc2626';
                }, 5000);
                return;
            }
            if (tmr) clearTimeout(tmr);
            btn.disabled = true;
            btn.textContent = '⏳ Menghapus...';
            document.getElementById(formId)?.submit();
        });
    }
    bindTwoClickClear('btnClearRkasSlot', 'formClearRkasSlot', 'Item RAPBS');
    bindTwoClickClear('btnClearBkuSlot', 'formClearBkuSlot', 'Transaksi BKU');
})();
</script>

<?php bosp_render_bottom($ctx); ?>
