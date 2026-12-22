<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/layout.php';
$ctx = bosp_boot(true);
/** @var mysqli $koneksi */
$koneksi   = $ctx['koneksi'];
$school_id = $ctx['school_id'];
$schWhere  = $ctx['schWhere'];
$kop       = $ctx['kop'];
$cfg       = $ctx['cfg'];
$tahun     = $ctx['tahun'];
$bulan     = $ctx['bulan'];
$sumber    = $ctx['sumber'];
$uid       = $ctx['uid'];

// Load RKAS items (filtered or year) untuk picker & matching invoice
$bCondRkas = $bulan > 0 ? (" AND bulan = " . (int)$bulan) : '';
$sCondRkas = ($sumber !== 'Semua') ? (' AND ' . bosp_sumber_sql_clause($koneksi, 'sumber_dana', $sumber)) : '';
$rkasList = [];
$qr = @mysqli_query($koneksi, "SELECT * FROM bosp_rkas WHERE $schWhere AND tahun = $tahun $bCondRkas $sCondRkas ORDER BY (bulan = 0) ASC, bulan ASC, no_urut ASC, id_rkas ASC");
if ($qr) {
    while ($rw = mysqli_fetch_assoc($qr)) $rkasList[] = $rw;
}
if (!$rkasList && ($bulan > 0 || $sumber !== 'Semua')) {
    $qrAll = @mysqli_query($koneksi, "SELECT * FROM bosp_rkas WHERE $schWhere AND tahun = $tahun ORDER BY (bulan = 0) ASC, bulan ASC, no_urut ASC, id_rkas ASC");
    if ($qrAll) {
        while ($rw = mysqli_fetch_assoc($qrAll)) $rkasList[] = $rw;
    }
}

// AJAX parse 1 atau beberapa PDF Invoice SIPLah untuk langsung mengisi SI & menggabung ATK
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['ajax'] ?? '') === 'parse_invoice') {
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
    if ($mode === 'pages') {
        $pages = json_decode((string)($_POST['pages_json'] ?? '[]'), true);
    } elseif (!empty($_FILES['invoice_file']['tmp_name']) && is_uploaded_file($_FILES['invoice_file']['tmp_name'])) {
        $bytes = @file_get_contents($_FILES['invoice_file']['tmp_name']);
        if (is_string($bytes) && $bytes !== '') {
            $parsed = bosp_parse_pdf_to_pages($bytes);
            if (!empty($parsed['ok'])) $pages = $parsed['pages'];
        }
    }
    if (!is_array($pages) || !$pages) {
        echo json_encode(['ok' => false, 'error' => 'PDF Invoice tidak dapat dibaca.']);
        exit;
    }
    $res = bosp_interpret_siplah_invoice_pages($pages, $rkasList, $ctx['rekananList']);
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// POST Simpan / Hapus SI
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['aksi'] ?? ''), ['simpan_si', 'hapus_si'], true)) {
    if (!bosp_verify_csrf()) {
        $ctx['pesan'] = 'Sesi kedaluwarsa, silakan muat ulang.';
        $ctx['tipe'] = 'error';
    } elseif ((string)$_POST['aksi'] === 'hapus_si') {
        $delId = max(0, (int)($_POST['del_id_si'] ?? 0));
        if ($delId > 0) {
            @mysqli_query($koneksi, "DELETE FROM bosp_si WHERE id_si = $delId AND $schWhere LIMIT 1");
            $ctx['pesan'] = 'Arsip SI dihapus.';
        }
    } else {
        $idSi  = max(0, (int)($_POST['id_si'] ?? 0));
        $tgl   = trim((string)($_POST['tanggal_surat'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) $tgl = date('Y-m-d');
        $yrSi  = (int)date('Y', strtotime($tgl) ?: time());
        $noSi  = mb_substr(trim((string)($_POST['nomor_surat'] ?? '')), 0, 120);
        if ($noSi === '') $noSi = bosp_next_si_nomor($koneksi, $school_id, $kop, $tgl);
        $bank  = mb_substr(trim((string)($_POST['bank_tujuan'] ?? ($cfg['nama_bank'] . ' ' . $cfg['cabang_bank']))), 0, 160);
        $sumb  = mb_substr(trim((string)($_POST['sumber_dana'] ?? '')), 0, 160);
        if ($sumb === '') $sumb = 'Dana ' . ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler') . ' TA ' . $yrSi;
        $tuj   = mb_substr(trim((string)($_POST['tujuan_penggunaan'] ?? 'Operasional / Pembelian Barang & Jasa Sekolah')), 0, 255);
        $lamp  = mb_substr(trim((string)($_POST['lampiran'] ?? '1 lampiran')), 0, 120);
        $per   = mb_substr(trim((string)($_POST['perihal'] ?? 'Standing Instruction')), 0, 255);
        $cat   = trim((string)($_POST['catatan'] ?? ''));

        $rawItems = json_decode((string)($_POST['si_items_json'] ?? '[]'), true);
        $cleanItems = [];
        $totSi = 0;

        // Auto-save VA / Rekening baru dari Invoice jika belum ada di bosp_rekanan
        $existRekNums = [];
        foreach ($ctx['rekananList'] as $rk) {
            $d = preg_replace('/[^0-9]/', '', (string)$rk['no_rekening']);
            if ($d !== '') $existRekNums[$d] = true;
        }
        if (is_array($rawItems)) {
            foreach ($rawItems as $it) {
                if (!is_array($it)) continue;
                $nm = trim((string)($it['nama'] ?? ''));
                $bk = trim((string)($it['bank'] ?? ($cfg['nama_bank'] ?: 'Bank BJB')));
                $rkNo = trim((string)($it['rekening'] ?? ''));
                $jns = stripos((string)($it['jenis_transfer'] ?? ''), 'VA') !== false || strpos(preg_replace('/[^0-9]/', '', $rkNo), '1845') === 0 ? 'VA' : 'Rekening Bank';
                $atas = trim((string)($it['atas_nama'] ?? ''));
                $ur = trim((string)($it['uraian'] ?? ''));
                $nom = max(0, (int)($it['nominal'] ?? 0));
                if ($nm === '' || $nom <= 0) continue;

                $dKey = preg_replace('/[^0-9]/', '', $rkNo);
                if ($dKey !== '' && empty($existRekNums[$dKey])) {
                    $existRekNums[$dKey] = true;
                    $kat = ($jns === 'VA' || stripos($nm, 'toko') !== false || stripos($nm, 'cv') !== false || stripos($nm, 'siplah') !== false) ? 'toko' : 'ptk';
                    $stBk = @mysqli_prepare($koneksi, "INSERT INTO bosp_rekanan (school_id, kategori, nama_penerima, jenis_transfer, nama_bank, no_rekening, atas_nama) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    if ($stBk) {
                        mysqli_stmt_bind_param($stBk, 'issssss', $school_id, $kat, $nm, $jns, $bk, $rkNo, $atas);
                        @mysqli_stmt_execute($stBk);
                        mysqli_stmt_close($stBk);
                    }
                }

                $rowOut = [
                    'nama'           => $nm,
                    'bank'           => $bk,
                    'rekening'       => $rkNo,
                    'jenis_transfer' => $jns,
                    'atas_nama'      => $atas,
                    'uraian'         => $ur,
                    'nominal'        => $nom,
                ];
                if (!empty($it['rkas_links']) && is_array($it['rkas_links'])) {
                    $cleanLinks = [];
                    foreach ($it['rkas_links'] as $lk) {
                        if (!is_array($lk)) continue;
                        $ridL = max(0, (int)($lk['id_rkas'] ?? 0));
                        $nomL = max(0, (int)($lk['nominal'] ?? 0));
                        if ($ridL > 0 && $nomL > 0) $cleanLinks[] = ['id_rkas' => $ridL, 'nominal' => $nomL];
                    }
                    if ($cleanLinks) $rowOut['rkas_links'] = $cleanLinks;
                }
                $cleanItems[] = $rowOut;
                $totSi += $nom;
            }
        }

        if (!$cleanItems) {
            $ctx['pesan'] = 'Tambahkan minimal 1 baris penerima transfer dan nominal pada SI.';
            $ctx['tipe'] = 'error';
        } else {
            $jsonItems = json_encode($cleanItems, JSON_UNESCAPED_UNICODE);
            $savedId = 0;
            if ($idSi > 0) {
                $st = @mysqli_prepare($koneksi, "UPDATE bosp_si SET tahun=?, nomor_surat=?, tanggal_surat=?, lampiran=?, perihal=?, bank_tujuan=?, sumber_dana=?, tujuan_penggunaan=?, total_nominal=?, catatan=?, items_json=? WHERE id_si=? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'isssssssissi', $yrSi, $noSi, $tgl, $lamp, $per, $bank, $sumb, $tuj, $totSi, $cat, $jsonItems, $idSi);
                    if (mysqli_stmt_execute($st)) $savedId = $idSi;
                    mysqli_stmt_close($st);
                }
            } else {
                $st = @mysqli_prepare($koneksi, "INSERT INTO bosp_si (school_id, tahun, nomor_surat, tanggal_surat, lampiran, perihal, bank_tujuan, sumber_dana, tujuan_penggunaan, total_nominal, catatan, items_json, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0))");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iisssssssissi', $school_id, $yrSi, $noSi, $tgl, $lamp, $per, $bank, $sumb, $tuj, $totSi, $cat, $jsonItems, $uid);
                    if (mysqli_stmt_execute($st)) $savedId = (int)mysqli_insert_id($koneksi);
                    mysqli_stmt_close($st);
                }
            }
            if ($savedId > 0) {
                if ((string)($_POST['save_and_print'] ?? '0') === '1') {
                    header('Location: cetak.php?doc=si&id=' . $savedId . '&' . bosp_qs($ctx));
                    exit;
                }
                $_GET['edit_si'] = $savedId;
                $ctx['pesan'] = "SI {$noSi} berhasil disimpan (" . bosp_rupiah($totSi) . ').';
            } else {
                $ctx['pesan'] = 'Gagal menyimpan Standing Instruction.';
                $ctx['tipe'] = 'error';
            }
        }
    }
}

// State SI (Baru / Edit / Tarik dari BKU atau RAPBS)
$editSiId = max(0, (int)($_GET['edit_si'] ?? 0));
$defTgl = date('Y-m-d');
$defSrc = $sumber !== 'Semua' ? $sumber : 'BOSP Reguler';
$siState = [
    'id_si'             => 0,
    'nomor_surat'       => bosp_next_si_nomor($koneksi, $school_id, $kop, $defTgl),
    'tanggal_surat'     => $defTgl,
    'bank_tujuan'       => trim($cfg['nama_bank'] . ' ' . $cfg['cabang_bank']),
    'sumber_dana'       => 'Dana ' . $defSrc . ' TA ' . $tahun,
    'tujuan_penggunaan' => 'Operasional / Pembelian Barang & Jasa Sekolah',
    'lampiran'          => '1 lampiran',
    'perihal'           => 'Standing Instruction',
    'catatan'           => '',
];
$initRows = [];

$cartLoadedMsg = '';
if ($editSiId > 0) {
    $qE = @mysqli_query($koneksi, "SELECT * FROM bosp_si WHERE id_si = $editSiId AND $schWhere LIMIT 1");
    if ($qE && ($rE = mysqli_fetch_assoc($qE))) {
        $siState = [
            'id_si'             => (int)$rE['id_si'],
            'nomor_surat'       => (string)$rE['nomor_surat'],
            'tanggal_surat'     => (string)$rE['tanggal_surat'],
            'bank_tujuan'       => (string)$rE['bank_tujuan'],
            'sumber_dana'       => (string)$rE['sumber_dana'],
            'tujuan_penggunaan' => (string)$rE['tujuan_penggunaan'],
            'lampiran'          => (string)$rE['lampiran'],
            'perihal'           => (string)$rE['perihal'],
            'catatan'           => (string)$rE['catatan'],
        ];
        $dec = json_decode((string)($rE['items_json'] ?? '[]'), true);
        if (is_array($dec)) $initRows = $dec;
    }
} elseif (!empty($_GET['cart_trx'])) {
    $cartIds = bosp_parse_id_csv((string)$_GET['cart_trx']);
    if ($cartIds) {
        $rekById = [];
        $rekByName = [];
        foreach ($ctx['rekananList'] as $rk) {
            $rekById[(int)$rk['id_rekanan']] = $rk;
            $rekByName[strtolower(trim((string)$rk['nama_penerima']))] = $rk;
        }
        $inSql = implode(',', $cartIds);
        $qt = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE id_trx IN ($inSql) AND $schWhere ORDER BY tanggal ASC, id_trx ASC");
        $rawCartRows = [];
        $srcsCart = [];
        while ($qt && ($rt = mysqli_fetch_assoc($qt))) {
            $net = max(0, (int)$rt['nominal_bruto'] - (int)$rt['ppn'] - (int)$rt['pph_nilai']);
            if ($net <= 0) continue;
            $srcsCart[bosp_normalize_sumber_dana((string)$rt['tahap'])] = true;
            $ridBk = (int)($rt['id_rekanan'] ?? 0);
            $pNm = trim((string)($rt['penerima_nama'] ?? ''));
            $bkMatch = ($ridBk > 0 && isset($rekById[$ridBk]))
                ? $rekById[$ridBk]
                : ($pNm !== '' && isset($rekByName[strtolower($pNm)]) ? $rekByName[strtolower($pNm)] : null);
            $linksDec = !empty($rt['rkas_links_json']) ? json_decode((string)$rt['rkas_links_json'], true) : [];
            $rawCartRows[] = [
                'nama'           => $bkMatch['nama_penerima'] ?? ($pNm !== '' ? $pNm : 'Penyedia / Penerima'),
                'bank'           => $bkMatch['nama_bank'] ?? ($cfg['nama_bank'] ?: 'Bank BJB'),
                'rekening'       => $bkMatch['no_rekening'] ?? '',
                'jenis_transfer' => $bkMatch['jenis_transfer'] ?? 'Rekening Bank',
                'atas_nama'      => $bkMatch['atas_nama'] ?? '',
                'uraian'         => (string)$rt['uraian'],
                'nominal'        => $net,
                'rkas_links'     => is_array($linksDec) ? $linksDec : [],
            ];
        }
        if ($srcsCart) {
            $srcFirst = array_key_first($srcsCart);
            $siState['sumber_dana'] = 'Dana ' . $srcFirst . ' TA ' . $tahun;
        }
        $mergeSame = (string)($_GET['merge_same'] ?? '1') === '1';
        if ($mergeSame && count($rawCartRows) > 1) {
            $buckets = [];
            foreach ($rawCartRows as $idxC => $rc) {
                $rekDigits = preg_replace('/[^0-9]/', '', (string)$rc['rekening']);
                $mKey = $rekDigits !== '' ? ('R:' . $rekDigits) : ('N:' . strtolower(trim((string)$rc['nama'])) . '_' . $idxC);
                if (!isset($buckets[$mKey])) {
                    $buckets[$mKey] = $rc;
                    $buckets[$mKey]['_uraList'] = [$rc['uraian']];
                } else {
                    $buckets[$mKey]['nominal'] += $rc['nominal'];
                    if ($rc['uraian'] !== '' && !in_array($rc['uraian'], $buckets[$mKey]['_uraList'], true)) {
                        $buckets[$mKey]['_uraList'][] = $rc['uraian'];
                    }
                    foreach ($rc['rkas_links'] as $lk) $buckets[$mKey]['rkas_links'][] = $lk;
                }
            }
            foreach ($buckets as $bk) {
                $bk['uraian'] = implode(' + ', $bk['_uraList']);
                unset($bk['_uraList']);
                $initRows[] = $bk;
            }
        } else {
            $initRows = $rawCartRows;
        }
        if ($initRows) {
            $cartLoadedMsg = count($rawCartRows) . ' belanja dari Keranjang SPJ berhasil dimuat ke daftar SI' . ($mergeSame && count($initRows) < count($rawCartRows) ? (' & digabung menjadi ' . count($initRows) . ' baris transfer') : '') . '.';
        }
    }
} elseif (!empty($_GET['from_trx'])) {
    $tid = max(0, (int)$_GET['from_trx']);
    $qt = @mysqli_query($koneksi, "SELECT * FROM bosp_transaksi WHERE id_trx = $tid AND $schWhere LIMIT 1");
    if ($qt && ($rt = mysqli_fetch_assoc($qt))) {
        $net = max(0, (int)$rt['nominal_bruto'] - (int)$rt['ppn'] - (int)$rt['pph_nilai']);
        $siState['sumber_dana'] = 'Dana ' . bosp_normalize_sumber_dana((string)$rt['tahap']) . ' TA ' . (int)$rt['tahun'];
        $initRows[] = [
            'nama'     => $rt['penerima_nama'] ?: 'Penyedia / Penerima',
            'bank'     => $cfg['nama_bank'] ?: 'Bank BJB',
            'rekening' => '',
            'uraian'   => $rt['uraian'],
            'nominal'  => $net,
        ];
    }
} elseif (!empty($_GET['from_rkas'])) {
    $rid = max(0, (int)$_GET['from_rkas']);
    foreach ($rkasList as $rk) {
        if ((int)$rk['id_rkas'] === $rid) {
            $siState['sumber_dana'] = 'Dana ' . bosp_normalize_sumber_dana((string)$rk['sumber_dana']) . ' TA ' . $tahun;
            $initRows[] = [
                'nama'       => '',
                'bank'       => $cfg['nama_bank'] ?: 'Bank BJB',
                'rekening'   => '',
                'uraian'     => $rk['uraian'],
                'nominal'    => (int)$rk['anggaran'],
                'rkas_links' => [['id_rkas' => $rid, 'nominal' => (int)$rk['anggaran']]],
            ];
            break;
        }
    }
}
if (!$initRows) {
    $initRows[] = ['nama' => '', 'bank' => $cfg['nama_bank'] ?: 'Bank BJB', 'rekening' => '', 'jenis_transfer' => 'Rekening Bank', 'atas_nama' => '', 'uraian' => '', 'nominal' => 0];
}

// Daftar Arsip SI
$siCond = ($sumber !== 'Semua') ? (' AND ' . bosp_si_sumber_sql_clause($koneksi, 'sumber_dana', $sumber)) : '';
$bCondSi = $bulan > 0 ? (" AND MONTH(tanggal_surat) = " . (int)$bulan) : '';
$siArchive = [];
$qs = @mysqli_query($koneksi, "SELECT * FROM bosp_si WHERE $schWhere AND (tahun = $tahun OR YEAR(tanggal_surat) = $tahun) $bCondSi $siCond ORDER BY tanggal_surat DESC, id_si DESC LIMIT 80");
if ($qs) {
    while ($rw = mysqli_fetch_assoc($qs)) $siArchive[] = $rw;
}
$siUsage = bosp_rkas_si_usage_map($koneksi, $school_id, $tahun, (int)$siState['id_si']);

$siTabDefault = (($_GET['tab'] ?? '') === 'arsip' && $siState['id_si'] <= 0 && empty($_GET['cart_trx']) && empty($_GET['from_trx']) && empty($_GET['from_rkas']))
    ? 'arsip' : 'form';
$rekananAutoList = [];
foreach ($ctx['rekananList'] as $rkA) {
    $rekananAutoList[] = [
        'nama'           => (string)$rkA['nama_penerima'],
        'bank'           => (string)($rkA['nama_bank'] ?: ($cfg['nama_bank'] ?: 'Bank BJB')),
        'rekening'       => (string)$rkA['no_rekening'],
        'jenis_transfer' => (string)($rkA['jenis_transfer'] ?: 'Rekening Bank'),
        'atas_nama'      => (string)($rkA['atas_nama'] ?: ''),
    ];
}

bosp_render_top(
    $ctx,
    'si',
    '💸 Buat Standing Instruction (SI)',
    'Isi cepat dari PDF Invoice SIPLah, daftar rekening toko/guru, atau RAPBS — langsung cetak surat SI Bank.'
);
$qsStr = bosp_qs($ctx);
?>

<datalist id="dlSiRekanan">
  <?php foreach ($ctx['rekananList'] as $rkDl): ?>
    <option value="<?= bosp_h($rkDl['nama_penerima']); ?>"><?= bosp_h(($rkDl['nama_bank'] ?: 'Bank') . ' · ' . ($rkDl['no_rekening'] ?: '-')); ?></option>
  <?php endforeach; ?>
</datalist>

<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px">
  <div class="bs-subtabs" role="tablist">
    <button type="button" class="bs-subtab <?= $siTabDefault === 'form' ? 'active' : ''; ?> si-pane-btn" data-pane="form">
      <?= $siState['id_si'] > 0 ? '✏️ Edit Surat SI' : '✨ Buat Surat SI Baru'; ?>
    </button>
    <button type="button" class="bs-subtab <?= $siTabDefault === 'arsip' ? 'active' : ''; ?> si-pane-btn" data-pane="arsip">
      🗂️ Arsip SI Tersimpan (<?= count($siArchive); ?>)
    </button>
  </div>
  <?php if ($siState['id_si'] > 0): ?>
    <a class="bs-btn muted sm" href="si.php?<?= bosp_h($qsStr); ?>">➕ Buat Surat Baru</a>
  <?php endif; ?>
</div>

<section class="bs-card" id="siPaneForm" style="<?= $siTabDefault === 'form' ? '' : 'display:none;'; ?>">
  <?php if ($cartLoadedMsg !== ''): ?>
    <div class="bs-alert success" style="margin-bottom:12px">🛒 <?= bosp_h($cartLoadedMsg); ?></div>
  <?php endif; ?>

  <!-- Baris Aksi Cepat 1-Klik -->
  <div class="bs-drop" style="margin-bottom:14px;padding:12px 14px">
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <label class="bs-file-pick sm" style="background:#7c3aed;min-height:34px">
        <span>📄 Upload Invoice SIPLah (PDF)</span>
        <input type="file" id="siInvFiles" accept=".pdf,application/pdf" multiple>
      </label>
      <button type="button" class="bs-btn save sm" style="min-height:34px" id="btnPickBankSi">🏦 Pilih Toko / Guru (<?= count($ctx['rekananList']); ?>)</button>
      <button type="button" class="bs-btn sm" style="min-height:34px" id="btnPickRkasSi">📋 Ambil dari RAPBS (<?= count($rkasList); ?>)</button>
      <button type="button" class="bs-btn warn sm" style="min-height:34px" id="btnMergeSameVa" title="Gabungkan baris yang No. Rekening / VA sama">🔗 Gabung VA Sama</button>
    </div>
    <label style="font-size:12px;display:inline-flex;align-items:center;gap:5px;cursor:pointer;color:var(--play-muted,#64748b)">
      <input type="checkbox" id="chkMergeAtkInv" checked> Otomatis gabung item Invoice per Toko/VA
    </label>
  </div>
  <div id="siInvStatus" style="display:none;font-size:12px;margin-bottom:12px"></div>

  <form method="post" action="?<?= bosp_h($qsStr); ?>" id="formSi">
    <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
    <input type="hidden" name="aksi" value="simpan_si">
    <input type="hidden" name="id_si" value="<?= (int)$siState['id_si']; ?>">
    <input type="hidden" name="si_items_json" id="siItemsJson" value="">
    <input type="hidden" name="save_and_print" id="inpSavePrint" value="0">

    <div class="bs-grid2">
      <div class="bs-field"><label>Tanggal Surat SI *</label><input class="bs-fc" type="date" name="tanggal_surat" value="<?= bosp_h($siState['tanggal_surat']); ?>" required></div>
      <div class="bs-field"><label>Sumber Dana</label><input class="bs-fc" name="sumber_dana" value="<?= bosp_h($siState['sumber_dana']); ?>"></div>
    </div>

    <details class="bs-adv">
      <summary>⚙️ Nomor Surat &amp; Tujuan Bank (Sudah terisi otomatis — klik jika ingin ubah)</summary>
      <div class="bs-grid3">
        <div class="bs-field" style="margin:0"><label>Nomor Surat</label><input class="bs-fc" name="nomor_surat" value="<?= bosp_h($siState['nomor_surat']); ?>"></div>
        <div class="bs-field" style="margin:0"><label>Kepada Pimpinan Bank</label><input class="bs-fc" name="bank_tujuan" value="<?= bosp_h($siState['bank_tujuan']); ?>"></div>
        <div class="bs-field" style="margin:0"><label>Keperluan Transfer</label><input class="bs-fc" name="tujuan_penggunaan" value="<?= bosp_h($siState['tujuan_penggunaan']); ?>"></div>
      </div>
    </details>

    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px;margin:12px 0 8px">
      <strong style="font-size:13.5px">📑 Daftar Penerima Transfer (Ketik nama untuk isi rekening otomatis)</strong>
      <button type="button" class="bs-btn muted sm" id="btnAddSiRow">+ Tambah Penerima</button>
    </div>

    <div id="siRowsWrap" style="display:grid;gap:8px;margin-bottom:10px"></div>

    <div class="bs-summary" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">
      <div style="font-size:14px">Total Transfer SI: <strong id="siTotalLbl" style="font-size:16px">Rp 0</strong></div>
      <div><small id="siTerbilangLbl">Nol Rupiah</small></div>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
      <button type="submit" class="bs-btn print" id="btnSiPrint">⚡ Simpan &amp; Cetak Surat SI</button>
      <button type="submit" class="bs-btn save" id="btnSiSave">💾 Simpan ke Arsip</button>
    </div>
  </form>
</section>

<section class="bs-card" id="siPaneArsip" style="<?= $siTabDefault === 'arsip' ? '' : 'display:none;'; ?>">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px">
    <h2 style="margin:0">🗂️ Arsip SI Tersimpan (<?= count($siArchive); ?>)</h2>
    <input type="search" id="siArsipSearch" class="bs-fc" style="width:230px;min-height:34px;font-size:12.5px" placeholder="🔍 Cari nomor / sumber...">
  </div>
  <div class="bs-tbl-wrap">
    <table class="bs-tbl" id="tblSiArsip">
      <thead>
        <tr>
          <th>Tanggal &amp; Nomor Surat</th>
          <th>Sumber &amp; Penerima</th>
          <th class="bs-num">Total Transfer</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($siArchive as $sr):
            $its = json_decode((string)($sr['items_json'] ?? '[]'), true);
            $cnt = is_array($its) ? count($its) : 0;
            $namesPreview = [];
            if (is_array($its)) {
                foreach (array_slice($its, 0, 3) as $itP) {
                    if (!empty($itP['nama'])) $namesPreview[] = $itP['nama'];
                }
            }
            $haySi = strtolower($sr['nomor_surat'] . ' ' . $sr['tanggal_surat'] . ' ' . $sr['sumber_dana'] . ' ' . implode(' ', $namesPreview));
        ?>
          <tr data-search="<?= bosp_h($haySi); ?>">
            <td style="white-space:nowrap"><strong><?= bosp_h($sr['nomor_surat']); ?></strong><br><small><?= bosp_h($sr['tanggal_surat']); ?></small></td>
            <td>
              <span class="bs-pill <?= bosp_source_badge_class((string)$sr['sumber_dana']); ?>"><?= bosp_h($sr['sumber_dana']); ?></span>
              <div><small><?= $cnt; ?> penerima<?= $namesPreview ? (' · ' . bosp_h(implode(', ', $namesPreview)) . ($cnt > 3 ? ', ...' : '')) : ''; ?></small></div>
            </td>
            <td class="bs-num"><strong><?= bosp_h(bosp_rupiah($sr['total_nominal'])); ?></strong></td>
            <td style="white-space:nowrap">
              <div style="display:inline-flex;gap:5px;align-items:center">
                <a class="bs-btn print sm" href="cetak.php?doc=si&amp;id=<?= (int)$sr['id_si']; ?>&amp;<?= bosp_h($qsStr); ?>">🖨️ Cetak</a>
                <a class="bs-btn muted sm" href="si.php?<?= bosp_h($qsStr); ?>&amp;edit_si=<?= (int)$sr['id_si']; ?>">✏️ Edit</a>
                <form method="post" action="?<?= bosp_h($qsStr); ?>&amp;tab=arsip" style="margin:0" onsubmit="return confirm('Hapus SI ini?')">
                  <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                  <input type="hidden" name="aksi" value="hapus_si">
                  <input type="hidden" name="del_id_si" value="<?= (int)$sr['id_si']; ?>">
                  <button type="submit" class="bs-btn danger sm">✕</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$siArchive): ?>
          <tr><td colspan="4" style="text-align:center;padding:24px;opacity:.75">Belum ada SI untuk filter tahun/sumber dana ini.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Modal Pilih Akun Bank -->
<div class="bs-modal-bg" id="siBankModal">
  <div class="bs-modal" style="max-width:680px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
      <strong>🏦 Pilih Akun Penerima (Toko / PTK / VA)</strong>
      <button type="button" class="bs-btn muted sm" onclick="document.getElementById('siBankModal').classList.remove('open')">✕</button>
    </div>
    <input type="search" id="siBankSearch" class="bs-fc" style="margin-bottom:8px" placeholder="🔍 Cari nama toko / guru / nomor rekening...">
    <div style="max-height:360px;overflow:auto;border:1px solid var(--play-row-border,#e2e8f0);border-radius:10px">
      <table class="bs-tbl" id="siBankTbl">
        <tbody>
          <?php foreach ($ctx['rekananList'] as $rk):
              $jsonRk = json_encode([
                  'nama'           => $rk['nama_penerima'],
                  'bank'           => $rk['nama_bank'] ?: ($cfg['nama_bank'] ?: 'Bank BJB'),
                  'rekening'       => $rk['no_rekening'],
                  'jenis_transfer' => $rk['jenis_transfer'] ?: 'Rekening Bank',
                  'atas_nama'      => $rk['atas_nama'] ?: '',
              ], JSON_UNESCAPED_UNICODE);
          ?>
            <tr data-search="<?= bosp_h(strtolower($rk['nama_penerima'] . ' ' . $rk['no_rekening'] . ' ' . $rk['atas_nama'])); ?>">
              <td>
                <strong><?= bosp_h($rk['nama_penerima']); ?></strong>
                <span class="bs-pill <?= $rk['kategori'] === 'ptk' ? 'info' : 'ok'; ?>" style="margin-left:4px"><?= bosp_h(strtoupper((string)$rk['kategori'])); ?></span>
                <br><small><?= bosp_h(($rk['nama_bank'] ?: 'Bank') . ' · ' . $rk['jenis_transfer'] . ': ' . ($rk['no_rekening'] ?: '-')); ?></small>
              </td>
              <td style="text-align:right;width:120px">
                <button type="button" class="bs-btn save sm btn-choose-bank" data-acc="<?= bosp_h($jsonRk); ?>">➕ Pilih</button>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Pilih Banyak Item RAPBS (Bisa Digabung jadi 1 SI ATK!) -->
<div class="bs-modal-bg" id="siRkasModal">
  <div class="bs-modal" style="max-width:780px">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px">
      <strong>📋 Centang Item Belanja dari RAPBS (<?= count($rkasList); ?> Item)</strong>
      <button type="button" class="bs-btn muted sm" onclick="document.getElementById('siRkasModal').classList.remove('open')">✕</button>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:8px">
      <input type="search" id="siRkasSearch" class="bs-fc" style="flex:1;min-width:200px" placeholder="🔍 Filter item (mis: ATK, kertas, spidol, honor)...">
      <label style="font-size:12.5px;font-weight:700;display:inline-flex;align-items:center;gap:5px">
        <input type="checkbox" id="chkMergeRkasPick" checked> Gabung item terpilih jadi 1 baris SI
      </label>
    </div>
    <div style="max-height:360px;overflow:auto;border:1px solid var(--play-row-border,#e2e8f0);border-radius:10px;margin-bottom:10px">
      <table class="bs-tbl" id="siRkasTbl">
        <thead><tr><th style="width:30px">✓</th><th>Uraian &amp; Sumber</th><th class="bs-num">Sisa Pagu</th></tr></thead>
        <tbody>
          <?php foreach ($rkasList as $rk):
              $rid = (int)$rk['id_rkas'];
              $ang = (int)$rk['anggaran'];
              $rel = (int)$rk['realisasi'];
              $siU = (int)($siUsage[$rid] ?? 0);
              $sisa = max(0, $ang - $rel - $siU);
              $isLocked = ($siU > 0 && $rel < $ang);
          ?>
            <tr class="<?= $isLocked ? 'bs-rkas-locked' : ''; ?>" data-search="<?= bosp_h(strtolower($rk['uraian'] . ' ' . $rk['nama_rekening'] . ' ' . $rk['sumber_dana'])); ?>">
              <td><input type="checkbox" class="chk-si-rkas" value="<?= $rid; ?>" data-uraian="<?= bosp_h($rk['uraian']); ?>" data-sisa="<?= $sisa > 0 ? $sisa : $ang; ?>" data-src="<?= bosp_h($rk['sumber_dana']); ?>"></td>
              <td>
                <strong><?= bosp_h($rk['uraian']); ?></strong>
                <?php if ($isLocked): ?> <span class="bs-pill warn">Sudah di SI (<?= bosp_h(bosp_rupiah($siU)); ?>)</span><?php endif; ?>
                <div><small><?= bosp_h(bosp_rkas_bulan_label((int)$rk['bulan'], true) . ' · ' . bosp_sumber_short_label((string)$rk['sumber_dana'])); ?></small></div>
              </td>
              <td class="bs-num"><strong><?= bosp_h(bosp_rupiah($sisa)); ?></strong><br><small>Pagu <?= bosp_h(bosp_rupiah($ang)); ?></small></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center">
      <small id="siRkasPickSum" style="font-weight:700;color:#2563eb">0 item dipilih</small>
      <button type="button" class="bs-btn save" id="btnApplySiRkas">✓ Masukkan ke SI</button>
    </div>
  </div>
</div>

<script>
(function () {
    var wrap = document.getElementById('siRowsWrap');
    var initRows = <?= json_encode($initRows, JSON_UNESCAPED_UNICODE); ?>;
    var defaultBank = <?= json_encode($cfg['nama_bank'] ?: 'Bank BJB', JSON_UNESCAPED_UNICODE); ?>;
    var rekananAuto = <?= json_encode($rekananAutoList, JSON_UNESCAPED_UNICODE); ?>;
    var rekananMap = {};
    rekananAuto.forEach(function (rk) {
        if (rk && rk.nama) rekananMap[rk.nama.trim().toLowerCase()] = rk;
    });

    // Sub-tab Form vs Arsip
    var paneF = document.getElementById('siPaneForm');
    var paneA = document.getElementById('siPaneArsip');
    document.querySelectorAll('.si-pane-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var p = this.getAttribute('data-pane');
            document.querySelectorAll('.si-pane-btn').forEach(function (b) { b.classList.toggle('active', b === btn); });
            if (paneF) paneF.style.display = p === 'form' ? '' : 'none';
            if (paneA) paneA.style.display = p === 'arsip' ? '' : 'none';
        });
    });
    document.getElementById('siArsipSearch')?.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('#tblSiArsip tbody tr[data-search]').forEach(function (tr) {
            tr.style.display = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
        });
    });

    function rowData(el) {
        var rLinks = [];
        try { rLinks = JSON.parse(el.querySelector('.r-links').value || '[]') || []; } catch (_e) {}
        return {
            nama: el.querySelector('.r-nama').value.trim(),
            bank: el.querySelector('.r-bank').value.trim() || defaultBank,
            rekening: el.querySelector('.r-rek').value.trim(),
            jenis_transfer: el.querySelector('.r-jns').value,
            atas_nama: el.querySelector('.r-atas').value.trim(),
            uraian: el.querySelector('.r-ur').value.trim(),
            nominal: parseInt(el.querySelector('.r-nom').value, 10) || 0,
            rkas_links: rLinks
        };
    }

    function recalc() {
        var tot = 0;
        wrap.querySelectorAll('.si-row').forEach(function (el) {
            tot += parseInt(el.querySelector('.r-nom').value, 10) || 0;
        });
        document.getElementById('siTotalLbl').textContent = window.bospFmtRp(tot);
        document.getElementById('siTerbilangLbl').textContent = tot > 0 ? (window.bospFmtRp(tot) + ' (otomatis terbilang saat dicetak)') : 'Nol Rupiah';
    }

    function addRow(d) {
        d = d || {};
        var div = document.createElement('div');
        div.className = 'si-row';
        div.style.cssText = 'border:1px solid var(--play-row-border,#cbd5e1);border-radius:12px;padding:10px;background:rgba(148,163,184,.04)';
        var jns = (d.jenis_transfer === 'VA' || String(d.rekening || '').indexOf('1845') === 0) ? 'VA' : 'Rekening Bank';
        div.innerHTML =
            '<input type="hidden" class="r-links" value="' + window.bospEsc(JSON.stringify(d.rkas_links || [])) + '">'
            + '<div style="display:grid;grid-template-columns:1.3fr 0.85fr 1.05fr 0.75fr auto;gap:6px;margin-bottom:6px">'
            + '  <input class="bs-fc r-nama" list="dlSiRekanan" style="min-height:36px;font-size:13px" placeholder="Nama Penerima / Toko *" value="' + window.bospEsc(d.nama || '') + '">'
            + '  <input class="bs-fc r-bank" style="min-height:36px;font-size:13px" placeholder="Bank" value="' + window.bospEsc(d.bank || defaultBank) + '">'
            + '  <input class="bs-fc r-rek" style="min-height:36px;font-size:13px;font-family:monospace" placeholder="No. Rekening / VA" value="' + window.bospEsc(d.rekening || '') + '">'
            + '  <select class="bs-fc r-jns" style="min-height:36px;font-size:12.5px"><option value="Rekening Bank"' + (jns !== 'VA' ? ' selected' : '') + '>Rekening</option><option value="VA"' + (jns === 'VA' ? ' selected' : '') + '>VA SIPLah</option></select>'
            + '  <button type="button" class="bs-btn danger sm r-del" title="Hapus baris">✕</button>'
            + '</div>'
            + '<div style="display:grid;grid-template-columns:1.6fr 0.8fr 0.8fr;gap:6px">'
            + '  <input class="bs-fc r-ur" style="min-height:36px;font-size:13px" placeholder="Uraian Pembayaran (mis: Pembelian ATK)" value="' + window.bospEsc(d.uraian || '') + '">'
            + '  <input class="bs-fc r-atas" style="min-height:36px;font-size:13px" placeholder="a.n. Rekening" value="' + window.bospEsc(d.atas_nama || '') + '">'
            + '  <input class="bs-fc r-nom" type="number" min="0" style="min-height:36px;font-size:13px;font-weight:700" placeholder="Nominal (Rp)" value="' + (parseInt(d.nominal || 0, 10) || '') + '">'
            + '</div>';
        div.querySelector('.r-nama').addEventListener('change', function () {
            var hit = rekananMap[this.value.trim().toLowerCase()];
            if (hit) {
                div.querySelector('.r-bank').value = hit.bank || defaultBank;
                if (hit.rekening) div.querySelector('.r-rek').value = hit.rekening;
                div.querySelector('.r-jns').value = hit.jenis_transfer === 'VA' ? 'VA' : 'Rekening Bank';
                if (hit.atas_nama) div.querySelector('.r-atas').value = hit.atas_nama;
            }
        });
        div.querySelector('.r-nom').addEventListener('input', recalc);
        div.querySelector('.r-del').addEventListener('click', function () {
            if (wrap.querySelectorAll('.si-row').length > 1) div.remove();
            else {
                div.querySelectorAll('input:not([type=hidden])').forEach(function (i) { i.value = ''; });
                div.querySelector('.r-links').value = '[]';
            }
            recalc();
        });
        wrap.appendChild(div);
        recalc();
    }

    initRows.forEach(addRow);
    document.getElementById('btnAddSiRow')?.addEventListener('click', function () { addRow({}); });

    // Gabung baris dengan rekening/VA yang sama
    function mergeSameAccountRows() {
        var rows = Array.prototype.slice.call(wrap.querySelectorAll('.si-row')).map(rowData).filter(function (r) {
            return r.nama !== '' || r.uraian !== '' || r.nominal > 0;
        });
        if (!rows.length) return;
        var map = {};
        var order = [];
        rows.forEach(function (r, idx) {
            var key = r.rekening.replace(/\s+/g, '') || ('NM:' + r.nama.toLowerCase()) || ('IDX:' + idx);
            if (!map[key]) {
                map[key] = Object.assign({}, r, { uraianParts: r.uraian ? [r.uraian] : [], rkas_links: (r.rkas_links || []).slice() });
                order.push(key);
            } else {
                map[key].nominal += r.nominal;
                if (r.uraian && map[key].uraianParts.indexOf(r.uraian) === -1) map[key].uraianParts.push(r.uraian);
                (r.rkas_links || []).forEach(function (lk) { map[key].rkas_links.push(lk); });
            }
        });
        wrap.innerHTML = '';
        order.forEach(function (k) {
            var g = map[k];
            g.uraian = g.uraianParts.join(' + ');
            addRow(g);
        });
    }
    document.getElementById('btnMergeSameVa')?.addEventListener('click', mergeSameAccountRows);

    // Pick Bank
    var bankModal = document.getElementById('siBankModal');
    document.getElementById('btnPickBankSi')?.addEventListener('click', function () { bankModal.classList.add('open'); });
    document.getElementById('siBankSearch')?.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('#siBankTbl tr[data-search]').forEach(function (tr) {
            tr.style.display = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
        });
    });
    document.querySelectorAll('.btn-choose-bank').forEach(function (btn) {
        btn.addEventListener('click', function () {
            try {
                var acc = JSON.parse(this.getAttribute('data-acc'));
                // Jika baris pertama kosong, isi baris kosong tsb; kalau tidak, tambah baris baru
                var emptyRow = Array.prototype.find.call(wrap.querySelectorAll('.si-row'), function (r) {
                    return !r.querySelector('.r-nama').value.trim();
                });
                if (emptyRow) {
                    emptyRow.querySelector('.r-nama').value = acc.nama || '';
                    emptyRow.querySelector('.r-bank').value = acc.bank || defaultBank;
                    emptyRow.querySelector('.r-rek').value = acc.rekening || '';
                    emptyRow.querySelector('.r-jns').value = acc.jenis_transfer || 'Rekening Bank';
                    emptyRow.querySelector('.r-atas').value = acc.atas_nama || '';
                } else {
                    addRow(acc);
                }
                bankModal.classList.remove('open');
            } catch (_e) {}
        });
    });

    // Pick RAPBS (bisa gabung ATK jadi 1 baris)
    var rkasModal = document.getElementById('siRkasModal');
    document.getElementById('btnPickRkasSi')?.addEventListener('click', function () { rkasModal.classList.add('open'); });
    document.getElementById('siRkasSearch')?.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('#siRkasTbl tbody tr[data-search]').forEach(function (tr) {
            tr.style.display = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
        });
    });
    function updateRkasSum() {
        var c = 0, s = 0;
        document.querySelectorAll('.chk-si-rkas:checked').forEach(function (cb) {
            c++;
            s += parseInt(cb.getAttribute('data-sisa') || '0', 10) || 0;
        });
        document.getElementById('siRkasPickSum').textContent = c + ' item dipilih (' + window.bospFmtRp(s) + ')';
    }
    document.querySelectorAll('.chk-si-rkas').forEach(function (cb) { cb.addEventListener('change', updateRkasSum); });
    document.getElementById('btnApplySiRkas')?.addEventListener('click', function () {
        var sel = [];
        document.querySelectorAll('.chk-si-rkas:checked').forEach(function (cb) {
            sel.push({
                id_rkas: parseInt(cb.value, 10) || 0,
                uraian: cb.getAttribute('data-uraian') || '',
                nominal: parseInt(cb.getAttribute('data-sisa') || '0', 10) || 0
            });
            cb.checked = false;
        });
        updateRkasSum();
        if (!sel.length) return;
        // Hapus 1 baris kosong bawaan bila masih benar-benar kosong
        var allR = wrap.querySelectorAll('.si-row');
        if (allR.length === 1 && !allR[0].querySelector('.r-ur').value.trim() && !(parseInt(allR[0].querySelector('.r-nom').value, 10) > 0)) {
            var existingNm = allR[0].querySelector('.r-nama').value.trim();
            var existingBk = allR[0].querySelector('.r-bank').value.trim();
            var existingRk = allR[0].querySelector('.r-rek').value.trim();
            var existingAt = allR[0].querySelector('.r-atas').value.trim();
            var existingJn = allR[0].querySelector('.r-jns').value;
            if (document.getElementById('chkMergeRkasPick')?.checked) {
                var totN = sel.reduce(function (a, b) { return a + b.nominal; }, 0);
                allR[0].querySelector('.r-ur').value = sel.map(function (x) { return x.uraian; }).join(', ');
                allR[0].querySelector('.r-nom').value = totN;
                allR[0].querySelector('.r-links').value = JSON.stringify(sel.map(function (x) { return { id_rkas: x.id_rkas, nominal: x.nominal }; }));
                recalc();
                rkasModal.classList.remove('open');
                return;
            }
            if (!existingNm && !existingRk) allR[0].remove();
        }
        if (document.getElementById('chkMergeRkasPick')?.checked) {
            var totN2 = sel.reduce(function (a, b) { return a + b.nominal; }, 0);
            addRow({
                uraian: sel.map(function (x) { return x.uraian; }).join(', '),
                nominal: totN2,
                rkas_links: sel.map(function (x) { return { id_rkas: x.id_rkas, nominal: x.nominal }; })
            });
        } else {
            sel.forEach(function (x) {
                addRow({ uraian: x.uraian, nominal: x.nominal, rkas_links: [{ id_rkas: x.id_rkas, nominal: x.nominal }] });
            });
        }
        rkasModal.classList.remove('open');
    });

    // Baca 1 / Multi PDF Invoice SIPLah & Gabung Pembelian ATK
    async function extractInv(f) {
        try {
            var pages = await window.bospExtractPdfPages(f, 0);
            var hasTxt = pages.some(function (pg) { return Array.isArray(pg) && pg.length > 0; });
            if (hasTxt) {
                var fd = new FormData();
                fd.append('csrf_token', window.BOSP_CSRF);
                fd.append('parse_mode', 'pages');
                fd.append('pages_json', JSON.stringify(pages));
                var r = await fetch('?ajax=parse_invoice&tahun=<?= (int)$tahun; ?>', { method: 'POST', body: fd });
                var j = await r.json();
                if (j && j.ok) return j;
            }
        } catch (_e) {}
        var fd2 = new FormData();
        fd2.append('csrf_token', window.BOSP_CSRF);
        fd2.append('parse_mode', 'pdf');
        fd2.append('invoice_file', f);
        var r2 = await fetch('?ajax=parse_invoice&tahun=<?= (int)$tahun; ?>', { method: 'POST', body: fd2 });
        return await r2.json();
    }

    async function handleInvFiles() {
        var inp = document.getElementById('siInvFiles');
        var st = document.getElementById('siInvStatus');
        var files = Array.prototype.slice.call((inp && inp.files) || []);
        if (!files.length) { alert('Pilih file PDF Invoice SIPLah terlebih dahulu.'); return; }
        st.style.display = 'block';
        st.className = 'bs-pill info';
        st.textContent = '⏳ Membaca ' + files.length + ' file PDF Invoice...';

        var mergeAtk = !!document.getElementById('chkMergeAtkInv')?.checked;
        var addedCount = 0;
        // Bersihkan baris kosong awal kalau belum diisi
        var firstRows = wrap.querySelectorAll('.si-row');
        if (firstRows.length === 1 && !firstRows[0].querySelector('.r-nama').value.trim() && !(parseInt(firstRows[0].querySelector('.r-nom').value, 10) > 0)) {
            firstRows[0].remove();
        }

        for (var i = 0; i < files.length; i++) {
            try {
                var json = await extractInv(files[i]);
                if (!json || !json.ok || !Array.isArray(json.items) || !json.items.length) continue;
                var m = json.meta || {};
                if (mergeAtk) {
                    var sum = json.items.reduce(function (a, b) { return a + (parseInt(b.subtotal || 0, 10) || 0); }, 0);
                    var links = json.items.filter(function (x) { return parseInt(x.id_rkas || 0, 10) > 0; }).map(function (x) {
                        return { id_rkas: parseInt(x.id_rkas, 10), nominal: parseInt(x.subtotal || 0, 10) || 0 };
                    });
                    var itemNames = json.items.slice(0, 4).map(function (x) { return x.nama; }).join(', ') + (json.items.length > 4 ? ', dll' : '');
                    addRow({
                        nama: m.penyedia_nama || 'Penyedia SIPLah',
                        bank: m.bank_nama || defaultBank,
                        rekening: m.va_nomor || '',
                        jenis_transfer: m.va_nomor ? 'VA' : 'Rekening Bank',
                        atas_nama: m.atas_nama || m.penyedia_nama || '',
                        uraian: 'Pembelian ' + itemNames + (m.no_invoice ? (' (Inv ' + m.no_invoice + ')') : ''),
                        nominal: sum,
                        rkas_links: links
                    });
                } else {
                    json.items.forEach(function (it) {
                        addRow({
                            nama: m.penyedia_nama || 'Penyedia SIPLah',
                            bank: m.bank_nama || defaultBank,
                            rekening: m.va_nomor || '',
                            jenis_transfer: m.va_nomor ? 'VA' : 'Rekening Bank',
                            atas_nama: m.atas_nama || m.penyedia_nama || '',
                            uraian: it.nama || '',
                            nominal: parseInt(it.subtotal || 0, 10) || 0,
                            rkas_links: parseInt(it.id_rkas || 0, 10) > 0 ? [{ id_rkas: parseInt(it.id_rkas, 10), nominal: parseInt(it.subtotal || 0, 10) || 0 }] : []
                        });
                    });
                }
                addedCount++;
            } catch (_e) {}
        }
        if (mergeAtk && files.length > 1) mergeSameAccountRows();
        if (!wrap.querySelectorAll('.si-row').length) addRow({});
        st.className = 'bs-pill ' + (addedCount > 0 ? 'ok' : 'warn');
        st.textContent = addedCount > 0 ? ('✓ ' + addedCount + ' Invoice berhasil dimuat ke SI.') : '⚠️ Tidak ada item valid yang terbaca dari Invoice tersebut.';
    }
    document.getElementById('siInvFiles')?.addEventListener('change', function () { if (this.files && this.files.length) handleInvFiles(); });
    document.getElementById('btnParseSiInv')?.addEventListener('click', handleInvFiles);

    var inpSP = document.getElementById('inpSavePrint');
    document.getElementById('btnSiPrint')?.addEventListener('click', function () { inpSP.value = '1'; });
    document.getElementById('btnSiSave')?.addEventListener('click', function () { inpSP.value = '0'; });
    document.getElementById('formSi')?.addEventListener('submit', function (e) {
        if (e.submitter) inpSP.value = e.submitter.id === 'btnSiPrint' ? '1' : '0';
        var arr = Array.prototype.slice.call(wrap.querySelectorAll('.si-row')).map(rowData).filter(function (r) {
            return r.nama !== '' && r.nominal > 0;
        });
        document.getElementById('siItemsJson').value = JSON.stringify(arr);
        <?php if ($cartLoadedMsg !== ''): ?>
        if (arr.length > 0) {
            try { sessionStorage.removeItem('sicibu_spj_cart_<?= (int)$school_id; ?>_<?= (int)$tahun; ?>'); } catch (_e) {}
        }
        <?php endif; ?>
    });
})();
</script>

<?php bosp_render_bottom($ctx); ?>
