<?php
declare(strict_types=1);

/**
 * Handler AJAX & POST CSRF-protected untuk Fitur Pendukung BOSP (Tahap 1: Stok & Honor).
 * Dipanggil dari modules/bosp/index.php sebelum render HTML.
 */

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

$parseDecimalId = static function ($raw): float {
    $s = str_replace(' ', '', trim((string)($raw ?? '0')));
    if ($s === '') {
        return 0.0;
    }
    if (strpos($s, ',') !== false && strpos($s, '.') !== false) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    } elseif (strpos($s, ',') !== false) {
        $s = str_replace(',', '.', $s);
    }
    return max(0.0, round((float)$s, 2));
};

/* ===== AJAX: TARIK TANGGAL KEGIATAN DARI JURNAL EKSKUL ===== */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'pendukung_jurnal_ekskul') {
    header('Content-Type: application/json; charset=utf-8');
    $qBulan = max(1, min(12, (int)($_GET['bulan'] ?? date('n'))));
    $qTahun = max(2020, min(2050, (int)($_GET['tahun'] ?? date('Y'))));
    $ekskulRows = bosp_pendukung_load_ekskul($koneksi, $school_id);
    $map = [];
    foreach ($ekskulRows as $ek) {
        $eid = (int)$ek['id_ekskul'];
        $dates = bosp_pendukung_jurnal_dates($koneksi, $school_id, $eid, $qTahun, $qBulan);
        $onlyDates = array_values(array_map(static function ($d) {
            return (string)$d['tanggal'];
        }, $dates));
        $map[$eid] = [
            'id_ekskul'   => $eid,
            'nama_ekskul' => (string)$ek['nama_ekskul'],
            'count'       => count($onlyDates),
            'dates'       => $onlyDates,
            'items'       => $dates,
        ];
    }
    echo json_encode([
        'ok'    => true,
        'tahun' => $qTahun,
        'bulan' => $qBulan,
        'map'   => $map,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ===== POST HANDLERS KHUSUS PENDUKUNG ===== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksiP = trim((string)($_POST['aksi'] ?? ''));
    if (strpos($aksiP, 'pendukung_') !== 0) {
        return;
    }

    if (!bosp_verify_csrf()) {
        $pesan = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu ulangi.';
        $tipe = 'error';
        return;
    }

    $subTabReq = trim((string)($_POST['sub_tab'] ?? 'bhp'));
    if (!in_array($subTabReq, ['bhp', 'aset'], true)) {
        $subTabReq = 'bhp';
    }

    try {
        /* ---------- 1. SIMPAN / EDIT MASTER BARANG BHP ---------- */
        if ($aksiP === 'pendukung_stok_save_barang') {
            $tab = 'stok';
            $sub = 'bhp';
            $idBarang = max(0, (int)($_POST['id_barang'] ?? 0));
            $kode     = mb_substr(trim((string)($_POST['kode_barang'] ?? '')), 0, 50);
            $nama     = mb_substr(trim((string)($_POST['nama_barang'] ?? '')), 0, 200);
            $kat      = mb_substr(trim((string)($_POST['kategori'] ?? 'ATK')), 0, 80) ?: 'ATK';
            $satuan   = mb_substr(trim((string)($_POST['satuan'] ?? 'pcs')), 0, 40) ?: 'pcs';
            $harga    = $parseNominal($_POST['harga_terakhir'] ?? 0);
            $minStok  = $parseDecimalId($_POST['stok_minimum'] ?? 0);
            $stokAwal = $parseDecimalId($_POST['stok_awal'] ?? 0);
            $catatan  = mb_substr(trim((string)($_POST['catatan'] ?? '')), 0, 255);

            if ($nama === '') {
                $pesan = 'Nama barang wajib diisi.';
                $tipe = 'error';
                return;
            }

            if ($idBarang > 0) {
                $st = mysqli_prepare(
                    $koneksi,
                    "UPDATE bosp_stok_barang
                     SET kode_barang=?, nama_barang=?, kategori=?, satuan=?, harga_terakhir=?, stok_minimum=?, catatan=?
                     WHERE id_barang=? AND $schWhere LIMIT 1"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'ssssidsi', $kode, $nama, $kat, $satuan, $harga, $minStok, $catatan, $idBarang);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    bosp_stok_recalc_barang($koneksi, $school_id, $idBarang);
                    $pesan = "Data barang \"{$nama}\" berhasil diperbarui.";
                    $tipe = 'success';
                }
            } else {
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_stok_barang (school_id, kode_barang, nama_barang, kategori, satuan, harga_terakhir, stok_saat_ini, stok_minimum, catatan)
                     VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'issssids', $school_id, $kode, $nama, $kat, $satuan, $harga, $minStok, $catatan);
                    if (mysqli_stmt_execute($st)) {
                        $newId = (int)mysqli_insert_id($koneksi);
                        mysqli_stmt_close($st);
                        if ($stokAwal > 0 && $newId > 0) {
                            $tglAw = bosp_pendukung_default_tgl($tahun, $bulan);
                            $blnAw = (int)date('n', strtotime($tglAw) ?: time());
                            $yrAw  = (int)date('Y', strtotime($tglAw) ?: time());
                            $srcAw = $sumber !== 'Semua' ? $sumber : 'BOSP Reguler';
                            $totAw = (int)round($stokAwal * $harga);
                            $jnsAw = 'masuk';
                            $phkAw = 'Saldo Awal Stok';
                            $kepAw = 'Pencatatan saldo awal barang';
                            $stm = mysqli_prepare(
                                $koneksi,
                                "INSERT INTO bosp_stok_mutasi (school_id, tahun, bulan, sumber_dana, id_barang, jenis, tanggal, qty, harga_satuan, total_nilai, saldo_sesudah, pihak_nama, keperluan, created_by)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                            );
                            if ($stm) {
                                mysqli_stmt_bind_param($stm, 'iiisissdiidssi', $school_id, $yrAw, $blnAw, $srcAw, $newId, $jnsAw, $tglAw, $stokAwal, $harga, $totAw, $stokAwal, $phkAw, $kepAw, $uidBy);
                                mysqli_stmt_execute($stm);
                                mysqli_stmt_close($stm);
                            }
                            bosp_stok_recalc_barang($koneksi, $school_id, $newId);
                        }
                        $pesan = "Barang \"{$nama}\" berhasil ditambahkan ke daftar stok.";
                        $tipe = 'success';
                    } else {
                        mysqli_stmt_close($st);
                        $pesan = 'Gagal menyimpan barang baru.';
                        $tipe = 'error';
                    }
                }
            }
            return;
        }

        /* ---------- 2. HAPUS BARANG BHP BESERTA RIWAYATNYA ---------- */
        if ($aksiP === 'pendukung_stok_delete_barang') {
            $tab = 'stok';
            $sub = 'bhp';
            $idBarang = max(0, (int)($_POST['id_barang'] ?? 0));
            if ($idBarang > 0) {
                $st1 = mysqli_prepare($koneksi, "DELETE FROM bosp_stok_mutasi WHERE id_barang=? AND $schWhere");
                if ($st1) {
                    mysqli_stmt_bind_param($st1, 'i', $idBarang);
                    mysqli_stmt_execute($st1);
                    mysqli_stmt_close($st1);
                }
                $st2 = mysqli_prepare($koneksi, "DELETE FROM bosp_stok_barang WHERE id_barang=? AND $schWhere LIMIT 1");
                if ($st2) {
                    mysqli_stmt_bind_param($st2, 'i', $idBarang);
                    mysqli_stmt_execute($st2);
                    mysqli_stmt_close($st2);
                }
                $pesan = 'Barang dan riwayat stoknya berhasil dihapus.';
                $tipe = 'success';
            }
            return;
        }

        /* ---------- 3. BARANG MASUK MANUAL ---------- */
        if ($aksiP === 'pendukung_stok_save_masuk') {
            $tab = 'stok';
            $sub = 'bhp';
            $idBrg = (int)($_POST['id_barang'] ?? 0);
            $tgl   = trim((string)($_POST['tanggal'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
                $tgl = bosp_pendukung_default_tgl($tahun, $bulan);
            }
            $qty   = $parseDecimalId($_POST['qty'] ?? 0);
            $hrg   = $parseNominal($_POST['harga_satuan'] ?? 0);
            $pihak = mb_substr(trim((string)($_POST['pihak_nama'] ?? '')), 0, 160);
            $kep   = mb_substr(trim((string)($_POST['keperluan'] ?? '')), 0, 255) ?: 'Pembelian / Barang Masuk Manual';
            $src   = bosp_normalize_sumber_dana((string)($_POST['sumber_dana'] ?? ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler')));

            if ($qty <= 0) {
                $pesan = 'Jumlah barang masuk harus lebih dari 0.';
                $tipe = 'error';
                return;
            }

            if ($idBrg <= 0) {
                $nmBaru = mb_substr(trim((string)($_POST['nama_barang_baru'] ?? '')), 0, 200);
                $katBaru = mb_substr(trim((string)($_POST['kategori_baru'] ?? 'ATK')), 0, 80) ?: 'ATK';
                $satBaru = mb_substr(trim((string)($_POST['satuan_baru'] ?? 'pcs')), 0, 40) ?: 'pcs';
                if ($nmBaru === '') {
                    $pesan = 'Pilih barang yang sudah ada atau tulis nama barang baru.';
                    $tipe = 'error';
                    return;
                }
                $stFind = mysqli_prepare($koneksi, "SELECT id_barang FROM bosp_stok_barang WHERE $schWhere AND LOWER(TRIM(nama_barang)) = LOWER(TRIM(?)) LIMIT 1");
                if ($stFind) {
                    mysqli_stmt_bind_param($stFind, 's', $nmBaru);
                    mysqli_stmt_execute($stFind);
                    $rFind = mysqli_stmt_get_result($stFind);
                    if ($rFind && ($rowF = mysqli_fetch_assoc($rFind))) {
                        $idBrg = (int)$rowF['id_barang'];
                    }
                    mysqli_stmt_close($stFind);
                }
                if ($idBrg <= 0) {
                    $stNew = mysqli_prepare($koneksi, "INSERT INTO bosp_stok_barang (school_id, nama_barang, kategori, satuan, harga_terakhir, stok_saat_ini) VALUES (?, ?, ?, ?, ?, 0)");
                    if ($stNew) {
                        mysqli_stmt_bind_param($stNew, 'isssi', $school_id, $nmBaru, $katBaru, $satBaru, $hrg);
                        if (mysqli_stmt_execute($stNew)) {
                            $idBrg = (int)mysqli_insert_id($koneksi);
                        }
                        mysqli_stmt_close($stNew);
                    }
                }
            }

            if ($idBrg <= 0) {
                $pesan = 'Barang tujuan tidak valid.';
                $tipe = 'error';
                return;
            }

            $yrM = (int)date('Y', strtotime($tgl) ?: time());
            $blnM = (int)date('n', strtotime($tgl) ?: time());
            $totM = (int)round($qty * $hrg);
            $jns = 'masuk';

            $stm = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_stok_mutasi (school_id, tahun, bulan, sumber_dana, id_barang, jenis, tanggal, qty, harga_satuan, total_nilai, saldo_sesudah, pihak_nama, keperluan, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)"
            );
            if ($stm) {
                mysqli_stmt_bind_param($stm, 'iiisissdiissi', $school_id, $yrM, $blnM, $src, $idBrg, $jns, $tgl, $qty, $hrg, $totM, $pihak, $kep, $uidBy);
                mysqli_stmt_execute($stm);
                mysqli_stmt_close($stm);
                $saldoBaru = bosp_stok_recalc_barang($koneksi, $school_id, $idBrg);
                $pesan = 'Barang masuk berhasil dicatat. Saldo terbaru: ' . bosp_pendukung_fmt_qty($saldoBaru) . '.';
                $tipe = 'success';
            }
            return;
        }

        /* ---------- 4. AMBIL RINCIAN ITEM DARI BELANJA SPJ (ANTI DOBEL) ---------- */
        if ($aksiP === 'pendukung_stok_pull_spj') {
            $tab = 'stok';
            $sub = 'bhp';
            $idTrx = max(0, (int)($_POST['id_trx'] ?? 0));
            $itemsPayload = json_decode((string)($_POST['pull_items_json'] ?? '[]'), true);

            if ($idTrx <= 0 || !is_array($itemsPayload) || !$itemsPayload) {
                $pesan = 'Centang minimal 1 rincian barang untuk dimasukkan ke stok.';
                $tipe = 'error';
                return;
            }

            $trxRow = null;
            $stT = mysqli_prepare($koneksi, "SELECT * FROM bosp_transaksi WHERE id_trx=? AND $schWhere AND jenis='belanja' LIMIT 1");
            if ($stT) {
                mysqli_stmt_bind_param($stT, 'i', $idTrx);
                mysqli_stmt_execute($stT);
                $rt = mysqli_stmt_get_result($stT);
                $trxRow = $rt ? mysqli_fetch_assoc($rt) : null;
                mysqli_stmt_close($stT);
            }
            if (!$trxRow) {
                $pesan = 'Transaksi SPJ tidak ditemukan.';
                $tipe = 'error';
                return;
            }

            $tglPull = trim((string)($_POST['tanggal_masuk'] ?? $trxRow['tanggal']));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglPull)) {
                $tglPull = (string)$trxRow['tanggal'];
            }
            $yrP = (int)date('Y', strtotime($tglPull) ?: time());
            $blnP = (int)date('n', strtotime($tglPull) ?: time());
            $srcRawT = (string)($trxRow['tahap'] ?? 'BOSP Reguler');
            $srcP = in_array($srcRawT, ['Tahap 1', 'Tahap 2'], true) ? 'BOSP Reguler' : bosp_normalize_sumber_dana($srcRawT);
            $pihakP = mb_substr(trim((string)($trxRow['penerima_nama'] ?? '')), 0, 160);
            $kepP = mb_substr('Belanja SPJ ' . (string)$trxRow['no_bukti'], 0, 255);

            $inserted = 0;
            $skippedDup = 0;
            $touchedBarang = [];

            $stDup = mysqli_prepare($koneksi, "SELECT id_mutasi FROM bosp_stok_mutasi WHERE $schWhere AND id_trx=? AND trx_item_hash=? LIMIT 1");
            $stFindB = mysqli_prepare($koneksi, "SELECT id_barang FROM bosp_stok_barang WHERE $schWhere AND LOWER(TRIM(nama_barang)) = LOWER(TRIM(?)) LIMIT 1");
            $stInsB = mysqli_prepare($koneksi, "INSERT INTO bosp_stok_barang (school_id, nama_barang, kategori, satuan, harga_terakhir, stok_saat_ini) VALUES (?, ?, ?, ?, ?, 0)");
            $stInsM = mysqli_prepare($koneksi, "INSERT INTO bosp_stok_mutasi (school_id, tahun, bulan, sumber_dana, id_barang, jenis, tanggal, qty, harga_satuan, total_nilai, saldo_sesudah, pihak_nama, keperluan, id_trx, trx_item_hash, created_by) VALUES (?, ?, ?, ?, ?, 'masuk', ?, ?, ?, ?, 0, ?, ?, ?, ?, ?)");

            foreach ($itemsPayload as $rowIdx => $pi) {
                if (!is_array($pi)) {
                    continue;
                }
                $nm = mb_substr(trim((string)($pi['nama'] ?? '')), 0, 200);
                $qty = $parseDecimalId($pi['qty'] ?? 0);
                $sat = mb_substr(trim((string)($pi['satuan'] ?? 'pcs')), 0, 40) ?: 'pcs';
                $kat = mb_substr(trim((string)($pi['kategori'] ?? 'ATK')), 0, 80) ?: 'ATK';
                $hrg = max(0, (int)($pi['harga'] ?? 0));
                $hash = trim((string)($pi['hash'] ?? ''));
                $targetBrg = max(0, (int)($pi['target_id_barang'] ?? 0));

                if ($nm === '' || $qty <= 0) {
                    continue;
                }
                if ($hash === '') {
                    $hash = bosp_stok_item_hash($idTrx, 900 + (int)$rowIdx, $nm, $qty, $hrg);
                }

                // Cegah dobel tarik berdasarkan (school_id, id_trx, trx_item_hash)
                if ($stDup) {
                    mysqli_stmt_bind_param($stDup, 'is', $idTrx, $hash);
                    mysqli_stmt_execute($stDup);
                    $resDup = mysqli_stmt_get_result($stDup);
                    if ($resDup && mysqli_num_rows($resDup) > 0) {
                        $skippedDup++;
                        continue;
                    }
                }

                if ($targetBrg <= 0 && $stFindB) {
                    mysqli_stmt_bind_param($stFindB, 's', $nm);
                    mysqli_stmt_execute($stFindB);
                    $resFB = mysqli_stmt_get_result($stFindB);
                    if ($resFB && ($rfb = mysqli_fetch_assoc($resFB))) {
                        $targetBrg = (int)$rfb['id_barang'];
                    }
                }
                if ($targetBrg <= 0 && $stInsB) {
                    mysqli_stmt_bind_param($stInsB, 'isssi', $school_id, $nm, $kat, $sat, $hrg);
                    if (mysqli_stmt_execute($stInsB)) {
                        $targetBrg = (int)mysqli_insert_id($koneksi);
                    }
                }
                if ($targetBrg <= 0 || !$stInsM) {
                    continue;
                }

                $totP = (int)round($qty * $hrg);
                mysqli_stmt_bind_param($stInsM, 'iiisisdiissisi', $school_id, $yrP, $blnP, $srcP, $targetBrg, $tglPull, $qty, $hrg, $totP, $pihakP, $kepP, $idTrx, $hash, $uidBy);
                if (mysqli_stmt_execute($stInsM)) {
                    $inserted++;
                    $touchedBarang[$targetBrg] = true;
                }
            }

            if ($stDup) mysqli_stmt_close($stDup);
            if ($stFindB) mysqli_stmt_close($stFindB);
            if ($stInsB) mysqli_stmt_close($stInsB);
            if ($stInsM) mysqli_stmt_close($stInsM);

            foreach (array_keys($touchedBarang) as $bidT) {
                bosp_stok_recalc_barang($koneksi, $school_id, (int)$bidT);
            }

            if ($inserted > 0) {
                $pesan = "Berhasil menarik {$inserted} item dari SPJ {$trxRow['no_bukti']} ke Stok BHP." . ($skippedDup > 0 ? " ({$skippedDup} item sudah ada di stok sebelumnya.)" : '');
                $tipe = 'success';
            } else {
                $pesan = $skippedDup > 0 ? 'Semua item yang dipilih sudah pernah dimasukkan ke stok sebelumnya.' : 'Tidak ada item baru yang masuk ke stok.';
                $tipe = $skippedDup > 0 ? 'error' : 'error';
            }
            return;
        }

        /* ---------- 5. PEMAKAIAN / PENGAMBILAN BARANG ---------- */
        if ($aksiP === 'pendukung_stok_save_keluar') {
            $tab = 'stok';
            $sub = 'bhp';
            $idBrg = max(0, (int)($_POST['id_barang'] ?? 0));
            $tgl   = trim((string)($_POST['tanggal'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
                $tgl = bosp_pendukung_default_tgl($tahun, $bulan);
            }
            $qty     = $parseDecimalId($_POST['qty'] ?? 0);
            $pihak   = mb_substr(trim((string)($_POST['pihak_nama'] ?? '')), 0, 160);
            $idGuru  = max(0, (int)($_POST['id_guru'] ?? 0));
            $kep     = mb_substr(trim((string)($_POST['keperluan'] ?? '')), 0, 255) ?: 'Pemakaian operasional sekolah';
            $src     = bosp_normalize_sumber_dana((string)($_POST['sumber_dana'] ?? ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler')));

            if ($idBrg <= 0 || $qty <= 0 || $pihak === '') {
                $pesan = 'Barang, jumlah keluar (> 0), dan nama pengambil wajib diisi.';
                $tipe = 'error';
                return;
            }

            $brgRow = null;
            $stB = mysqli_prepare($koneksi, "SELECT * FROM bosp_stok_barang WHERE id_barang=? AND $schWhere LIMIT 1");
            if ($stB) {
                mysqli_stmt_bind_param($stB, 'i', $idBrg);
                mysqli_stmt_execute($stB);
                $rb = mysqli_stmt_get_result($stB);
                $brgRow = $rb ? mysqli_fetch_assoc($rb) : null;
                mysqli_stmt_close($stB);
            }
            if (!$brgRow) {
                $pesan = 'Barang tidak ditemukan di daftar stok.';
                $tipe = 'error';
                return;
            }

            $sisaReal = bosp_stok_recalc_barang($koneksi, $school_id, $idBrg);
            if ($qty > $sisaReal + 0.0001) {
                $pesan = 'Jumlah keluar (' . bosp_pendukung_fmt_qty($qty) . ') melebihi sisa stok saat ini (' . bosp_pendukung_fmt_qty($sisaReal) . ' ' . $brgRow['satuan'] . ').';
                $tipe = 'error';
                return;
            }

            if ($idGuru <= 0) {
                $stG = mysqli_prepare($koneksi, "SELECT id_guru FROM guru WHERE status='Aktif' AND $schWhere AND LOWER(TRIM(nama)) = LOWER(TRIM(?)) LIMIT 1");
                if ($stG) {
                    mysqli_stmt_bind_param($stG, 's', $pihak);
                    mysqli_stmt_execute($stG);
                    $rg = mysqli_stmt_get_result($stG);
                    if ($rg && ($rowG = mysqli_fetch_assoc($rg))) {
                        $idGuru = (int)$rowG['id_guru'];
                    }
                    mysqli_stmt_close($stG);
                }
            }

            $yrK = (int)date('Y', strtotime($tgl) ?: time());
            $blnK = (int)date('n', strtotime($tgl) ?: time());
            $hrgSat = (int)($brgRow['harga_terakhir'] ?? 0);
            $totK = (int)round($qty * $hrgSat);
            $jnsK = 'keluar';

            $stm = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_stok_mutasi (school_id, tahun, bulan, sumber_dana, id_barang, jenis, tanggal, qty, harga_satuan, total_nilai, saldo_sesudah, id_guru, pihak_nama, keperluan, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NULLIF(?,0), ?, ?, ?)"
            );
            if ($stm) {
                mysqli_stmt_bind_param($stm, 'iiisissdiiissi', $school_id, $yrK, $blnK, $src, $idBrg, $jnsK, $tgl, $qty, $hrgSat, $totK, $idGuru, $pihak, $kep, $uidBy);
                mysqli_stmt_execute($stm);
                mysqli_stmt_close($stm);
                $sisaBaru = bosp_stok_recalc_barang($koneksi, $school_id, $idBrg);
                $pesan = "Pemakaian {$brgRow['nama_barang']} ({$qty} {$brgRow['satuan']}) atas nama {$pihak} tercatat. Sisa stok: " . bosp_pendukung_fmt_qty($sisaBaru) . '.';
                $tipe = 'success';
            }
            return;
        }

        /* ---------- 6. HAPUS SATU RIWAYAT MUTASI & RECALC ---------- */
        if ($aksiP === 'pendukung_stok_delete_mutasi') {
            $tab = 'stok';
            $sub = 'bhp';
            $idMut = max(0, (int)($_POST['id_mutasi'] ?? 0));
            if ($idMut > 0) {
                $idBrgFound = 0;
                $stC = mysqli_prepare($koneksi, "SELECT id_barang FROM bosp_stok_mutasi WHERE id_mutasi=? AND $schWhere LIMIT 1");
                if ($stC) {
                    mysqli_stmt_bind_param($stC, 'i', $idMut);
                    mysqli_stmt_execute($stC);
                    $rc = mysqli_stmt_get_result($stC);
                    if ($rc && ($rowC = mysqli_fetch_assoc($rc))) {
                        $idBrgFound = (int)$rowC['id_barang'];
                    }
                    mysqli_stmt_close($stC);
                }
                if ($idBrgFound > 0) {
                    $stD = mysqli_prepare($koneksi, "DELETE FROM bosp_stok_mutasi WHERE id_mutasi=? AND $schWhere LIMIT 1");
                    if ($stD) {
                        mysqli_stmt_bind_param($stD, 'i', $idMut);
                        mysqli_stmt_execute($stD);
                        mysqli_stmt_close($stD);
                    }
                    bosp_stok_recalc_barang($koneksi, $school_id, $idBrgFound);
                    $pesan = 'Riwayat mutasi dihapus dan saldo stok otomatis dihitung ulang.';
                    $tipe = 'success';
                }
            }
            return;
        }

        /* ---------- 7. SIMPAN BERITA ACARA STOCK OPNAME ---------- */
        if ($aksiP === 'pendukung_stok_save_opname') {
            $tab = 'stok';
            $sub = 'bhp';
            $tglOp = trim((string)($_POST['tanggal'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglOp)) {
                $tglOp = bosp_pendukung_default_tgl($tahun, $bulan);
            }
            $yrO = (int)date('Y', strtotime($tglOp) ?: time());
            $blnO = (int)date('n', strtotime($tglOp) ?: time());
            $noBa = mb_substr(trim((string)($_POST['nomor_ba'] ?? '')), 0, 120);
            if ($noBa === '') {
                $noBa = sprintf('BA-SO/%02d/%d', $blnO, $yrO);
            }
            $petugas = mb_substr(trim((string)($_POST['petugas_nama'] ?? '')), 0, 160);
            $catatan = trim((string)($_POST['catatan'] ?? ''));
            $sesuaikan = !empty($_POST['sesuaikan_saldo']);

            $rawIds = $_POST['op_id_barang'] ?? [];
            $rawFisik = $_POST['op_fisik'] ?? [];
            $rawKet = $_POST['op_ket'] ?? [];
            if (!is_array($rawIds) || !$rawIds) {
                $pesan = 'Daftar barang Stock Opname kosong.';
                $tipe = 'error';
                return;
            }

            $itemsOut = [];
            $adjustList = [];
            foreach ($rawIds as $k => $bidRaw) {
                $bid = max(0, (int)$bidRaw);
                if ($bid <= 0) {
                    continue;
                }
                $qBrg = @mysqli_query($koneksi, "SELECT id_barang, nama_barang, kategori, satuan, harga_terakhir FROM bosp_stok_barang WHERE id_barang=$bid AND $schWhere LIMIT 1");
                $bInfo = $qBrg ? mysqli_fetch_assoc($qBrg) : null;
                if (!$bInfo) {
                    continue;
                }
                $saldoBuku = bosp_stok_recalc_barang($koneksi, $school_id, $bid);
                $fisik = $parseDecimalId($rawFisik[$k] ?? $saldoBuku);
                $selisih = round($fisik - $saldoBuku, 2);
                $ketIt = mb_substr(trim((string)($rawKet[$k] ?? '')), 0, 180);

                $itemsOut[] = [
                    'id_barang'    => $bid,
                    'nama_barang'  => (string)$bInfo['nama_barang'],
                    'kategori'     => (string)$bInfo['kategori'],
                    'satuan'       => (string)$bInfo['satuan'],
                    'harga_satuan' => (int)$bInfo['harga_terakhir'],
                    'saldo_buku'   => $saldoBuku,
                    'fisik'        => $fisik,
                    'selisih'      => $selisih,
                    'keterangan'   => $ketIt,
                ];
                if ($sesuaikan && abs($selisih) >= 0.01) {
                    $adjustList[] = [
                        'id_barang' => $bid,
                        'jenis'     => $selisih > 0 ? 'opname_tambah' : 'opname_kurang',
                        'qty'       => abs($selisih),
                        'harga'     => (int)$bInfo['harga_terakhir'],
                        'ket'       => $ketIt !== '' ? $ketIt : "Penyesuaian Stock Opname ({$noBa})",
                    ];
                }
            }

            if (!$itemsOut) {
                $pesan = 'Tidak ada barang valid pada Stock Opname.';
                $tipe = 'error';
                return;
            }

            $jsonOp = json_encode($itemsOut, JSON_UNESCAPED_UNICODE);
            $stO = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_stok_opname (school_id, tahun, bulan, tanggal, nomor_ba, petugas_nama, catatan, items_json, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stO) {
                mysqli_stmt_bind_param($stO, 'iiisssssi', $school_id, $yrO, $blnO, $tglOp, $noBa, $petugas, $catatan, $jsonOp, $uidBy);
                mysqli_stmt_execute($stO);
                mysqli_stmt_close($stO);
            }

            if ($adjustList) {
                $srcOp = $sumber !== 'Semua' ? $sumber : 'BOSP Reguler';
                $stAdj = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_stok_mutasi (school_id, tahun, bulan, sumber_dana, id_barang, jenis, tanggal, qty, harga_satuan, total_nilai, saldo_sesudah, pihak_nama, keperluan, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)"
                );
                foreach ($adjustList as $adj) {
                    if (!$stAdj) break;
                    $totAdj = (int)round($adj['qty'] * $adj['harga']);
                    $phkAdj = $petugas ?: 'Stock Opname';
                    mysqli_stmt_bind_param($stAdj, 'iiisissdiissi', $school_id, $yrO, $blnO, $srcOp, $adj['id_barang'], $adj['jenis'], $tglOp, $adj['qty'], $adj['harga'], $totAdj, $phkAdj, $adj['ket'], $uidBy);
                    mysqli_stmt_execute($stAdj);
                    bosp_stok_recalc_barang($koneksi, $school_id, (int)$adj['id_barang']);
                }
                if ($stAdj) mysqli_stmt_close($stAdj);
            }

            $pesan = "Berita Acara Stock Opname {$noBa} tersimpan" . ($adjustList ? (' dan ' . count($adjustList) . ' penyesuaian saldo telah diterapkan.') : '.');
            $tipe = 'success';
            return;
        }

        if ($aksiP === 'pendukung_stok_delete_opname') {
            $tab = 'stok';
            $sub = 'bhp';
            $idOp = max(0, (int)($_POST['id_opname'] ?? 0));
            if ($idOp > 0) {
                $st = mysqli_prepare($koneksi, "DELETE FROM bosp_stok_opname WHERE id_opname=? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $idOp);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    $pesan = 'Catatan Berita Acara Stock Opname dihapus (saldo barang tetap tidak berubah).';
                    $tipe = 'success';
                }
            }
            return;
        }

        /* ---------- 8. INVENTARIS ASET / KIB ---------- */
        if ($aksiP === 'pendukung_aset_save') {
            $tab = 'stok';
            $sub = 'aset';
            $idAset = max(0, (int)($_POST['id_aset'] ?? 0));
            $yrA = max(2000, min(2050, (int)($_POST['tahun_perolehan'] ?? $tahun)));
            $srcA = bosp_normalize_sumber_dana((string)($_POST['sumber_dana'] ?? ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler')));
            $kodeA = mb_substr(trim((string)($_POST['kode_barang'] ?? '')), 0, 60);
            $regA  = mb_substr(trim((string)($_POST['register'] ?? '')), 0, 40);
            if ($regA === '') {
                $regA = bosp_aset_next_register($koneksi, $school_id);
            }
            $namaA = mb_substr(trim((string)($_POST['nama_barang'] ?? '')), 0, 200);
            $merkA = mb_substr(trim((string)($_POST['merk_tipe'] ?? '')), 0, 160);
            $tglA  = trim((string)($_POST['tanggal_perolehan'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglA)) {
                $tglA = bosp_pendukung_default_tgl($yrA, $bulan);
            }
            $jmlA  = max(1, (int)($_POST['jumlah'] ?? 1));
            $satA  = mb_substr(trim((string)($_POST['satuan'] ?? 'unit')), 0, 40) ?: 'unit';
            $hrgA  = $parseNominal($_POST['harga_satuan'] ?? 0);
            $totA  = $jmlA * $hrgA;
            $lokA  = mb_substr(trim((string)($_POST['lokasi_ruangan'] ?? '')), 0, 120);
            $konA  = in_array(($_POST['kondisi'] ?? 'Baik'), ['Baik', 'Kurang Baik', 'Rusak Berat'], true) ? (string)$_POST['kondisi'] : 'Baik';
            $idRekA = max(0, (int)($_POST['id_rekanan'] ?? 0));
            $tokoA = mb_substr(trim((string)($_POST['toko_nama'] ?? '')), 0, 160);
            if ($idRekA > 0 && $tokoA === '') {
                $qRk = @mysqli_query($koneksi, "SELECT nama_penerima FROM bosp_rekanan WHERE id_rekanan=$idRekA AND $schWhere LIMIT 1");
                if ($qRk && ($rrk = mysqli_fetch_assoc($qRk))) {
                    $tokoA = (string)$rrk['nama_penerima'];
                }
            }
            $catA = mb_substr(trim((string)($_POST['catatan'] ?? '')), 0, 255);

            if ($namaA === '') {
                $pesan = 'Nama barang aset wajib diisi.';
                $tipe = 'error';
                return;
            }

            $oldFoto = '';
            if ($idAset > 0) {
                $qf = @mysqli_query($koneksi, "SELECT foto_path FROM bosp_aset_inventaris WHERE id_aset=$idAset AND $schWhere LIMIT 1");
                if ($qf && ($rf = mysqli_fetch_assoc($qf))) {
                    $oldFoto = (string)($rf['foto_path'] ?? '');
                }
            }

            $fotoPath = $oldFoto;
            if (!empty($_POST['hapus_foto']) && $oldFoto !== '') {
                bosp_pendukung_remove_file($oldFoto);
                $fotoPath = '';
            }
            if (!empty($_FILES['foto_aset']['name']) && ($_FILES['foto_aset']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $up = bosp_pendukung_save_photo($_FILES['foto_aset'], $school_id, 'aset', 'aset');
                if (!$up['ok']) {
                    $pesan = $up['error'];
                    $tipe = 'error';
                    return;
                }
                if ($oldFoto !== '' && $oldFoto !== $up['rel_path']) {
                    bosp_pendukung_remove_file($oldFoto);
                }
                $fotoPath = $up['rel_path'];
            }

            if ($idAset > 0) {
                $st = mysqli_prepare(
                    $koneksi,
                    "UPDATE bosp_aset_inventaris
                     SET tahun_perolehan=?, sumber_dana=?, kode_barang=?, register=?, nama_barang=?, merk_tipe=?, tanggal_perolehan=?, jumlah=?, satuan=?, harga_satuan=?, total_nilai=?, lokasi_ruangan=?, kondisi=?, id_rekanan=NULLIF(?,0), toko_nama=?, foto_path=?, catatan=?
                     WHERE id_aset=? AND $schWhere LIMIT 1"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'issssssisiississsi', $yrA, $srcA, $kodeA, $regA, $namaA, $merkA, $tglA, $jmlA, $satA, $hrgA, $totA, $lokA, $konA, $idRekA, $tokoA, $fotoPath, $catA, $idAset);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    $pesan = "Data aset \"{$namaA}\" berhasil diperbarui.";
                    $tipe = 'success';
                }
            } else {
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_aset_inventaris (school_id, tahun_perolehan, sumber_dana, kode_barang, register, nama_barang, merk_tipe, tanggal_perolehan, jumlah, satuan, harga_satuan, total_nilai, lokasi_ruangan, kondisi, id_rekanan, toko_nama, foto_path, catatan, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0), ?, ?, ?, ?)"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iissssssisiississsi', $school_id, $yrA, $srcA, $kodeA, $regA, $namaA, $merkA, $tglA, $jmlA, $satA, $hrgA, $totA, $lokA, $konA, $idRekA, $tokoA, $fotoPath, $catA, $uidBy);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    $pesan = "Aset \"{$namaA}\" (Reg. {$regA}) berhasil ditambahkan ke KIB.";
                    $tipe = 'success';
                }
            }
            return;
        }

        if ($aksiP === 'pendukung_aset_pull_spj') {
            $tab = 'stok';
            $sub = 'aset';
            $idTrx = max(0, (int)($_POST['id_trx'] ?? 0));
            $itemsPayload = json_decode((string)($_POST['pull_aset_json'] ?? '[]'), true);
            if ($idTrx <= 0 || !is_array($itemsPayload) || !$itemsPayload) {
                $pesan = 'Pilih minimal 1 item aset untuk ditarik ke KIB.';
                $tipe = 'error';
                return;
            }
            $trxRow = null;
            $stT = mysqli_prepare($koneksi, "SELECT * FROM bosp_transaksi WHERE id_trx=? AND $schWhere AND jenis='belanja' LIMIT 1");
            if ($stT) {
                mysqli_stmt_bind_param($stT, 'i', $idTrx);
                mysqli_stmt_execute($stT);
                $rt = mysqli_stmt_get_result($stT);
                $trxRow = $rt ? mysqli_fetch_assoc($rt) : null;
                mysqli_stmt_close($stT);
            }
            if (!$trxRow) {
                $pesan = 'Transaksi SPJ tidak ditemukan.';
                $tipe = 'error';
                return;
            }

            $tglA = (string)$trxRow['tanggal'];
            $yrA = (int)date('Y', strtotime($tglA) ?: time());
            $srcRawA = (string)($trxRow['tahap'] ?? 'BOSP Reguler');
            $srcA = in_array($srcRawA, ['Tahap 1', 'Tahap 2'], true) ? 'BOSP Reguler' : bosp_normalize_sumber_dana($srcRawA);
            $idRekA = (int)($trxRow['id_rekanan'] ?? 0);
            $tokoA = mb_substr(trim((string)($trxRow['penerima_nama'] ?? '')), 0, 160);
            $kodeRekA = trim(explode('—', (string)($trxRow['kode_rekening'] ?? ''))[0] ?? '');
            $nextRegNum = (int)preg_replace('/\D/', '', bosp_aset_next_register($koneksi, $school_id));

            $inserted = 0;
            $skippedDup = 0;
            $stDup = mysqli_prepare($koneksi, "SELECT id_aset FROM bosp_aset_inventaris WHERE $schWhere AND id_trx=? AND trx_item_hash=? LIMIT 1");
            $stIns = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_aset_inventaris (school_id, tahun_perolehan, sumber_dana, kode_barang, register, nama_barang, merk_tipe, tanggal_perolehan, jumlah, satuan, harga_satuan, total_nilai, lokasi_ruangan, kondisi, id_rekanan, toko_nama, id_trx, trx_item_hash, catatan, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Baik', NULLIF(?,0), ?, ?, ?, ?, ?)"
            );
            foreach ($itemsPayload as $rIdx => $it) {
                if (!is_array($it)) continue;
                $nm = mb_substr(trim((string)($it['nama'] ?? '')), 0, 200);
                $jml = max(1, (int)round((float)($it['qty'] ?? 1)));
                $sat = mb_substr(trim((string)($it['satuan'] ?? 'unit')), 0, 40) ?: 'unit';
                $hrg = max(0, (int)($it['harga'] ?? 0));
                $lok = mb_substr(trim((string)($it['lokasi'] ?? '')), 0, 120);
                $merk = mb_substr(trim((string)($it['merk'] ?? '')), 0, 160);
                $hash = trim((string)($it['hash'] ?? ''));
                if ($nm === '') continue;
                if ($hash === '') {
                    $hash = bosp_stok_item_hash($idTrx, 950 + (int)$rIdx, $nm, (float)$jml, $hrg);
                }
                if ($stDup) {
                    mysqli_stmt_bind_param($stDup, 'is', $idTrx, $hash);
                    mysqli_stmt_execute($stDup);
                    $rd = mysqli_stmt_get_result($stDup);
                    if ($rd && mysqli_num_rows($rd) > 0) {
                        $skippedDup++;
                        continue;
                    }
                }
                $regStr = sprintf('%04d', $nextRegNum++);
                $totA = $jml * $hrg;
                $catA = 'Dari SPJ ' . (string)$trxRow['no_bukti'];
                if ($stIns) {
                    mysqli_stmt_bind_param($stIns, 'iissssssisiisisissi', $school_id, $yrA, $srcA, $kodeRekA, $regStr, $nm, $merk, $tglA, $jml, $sat, $hrg, $totA, $lok, $idRekA, $tokoA, $idTrx, $hash, $catA, $uidBy);
                    if (mysqli_stmt_execute($stIns)) {
                        $inserted++;
                    }
                }
            }
            if ($stDup) mysqli_stmt_close($stDup);
            if ($stIns) mysqli_stmt_close($stIns);

            $pesan = $inserted > 0
                ? "Berhasil memasukkan {$inserted} aset dari SPJ {$trxRow['no_bukti']} ke KIB." . ($skippedDup > 0 ? " ({$skippedDup} sudah masuk KIB sebelumnya.)" : '')
                : 'Item yang dipilih sudah tercatat di KIB sebelumnya.';
            $tipe = $inserted > 0 ? 'success' : 'error';
            return;
        }

        if ($aksiP === 'pendukung_aset_delete') {
            $tab = 'stok';
            $sub = 'aset';
            $idAset = max(0, (int)($_POST['id_aset'] ?? 0));
            if ($idAset > 0) {
                $qf = @mysqli_query($koneksi, "SELECT foto_path FROM bosp_aset_inventaris WHERE id_aset=$idAset AND $schWhere LIMIT 1");
                $fp = ($qf && ($rf = mysqli_fetch_assoc($qf))) ? (string)($rf['foto_path'] ?? '') : '';
                $st = mysqli_prepare($koneksi, "DELETE FROM bosp_aset_inventaris WHERE id_aset=? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $idAset);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                }
                if ($fp !== '') {
                    bosp_pendukung_remove_file($fp);
                }
                $pesan = 'Data aset dihapus dari Buku Inventaris / KIB.';
                $tipe = 'success';
            }
            return;
        }

        /* ---------- 9. MASTER PEMBINA EKSKUL ---------- */
        if ($aksiP === 'pendukung_honor_save_pembina') {
            $tab = 'honor';
            $idPmb = max(0, (int)($_POST['id_pembina'] ?? 0));
            $asal  = ($_POST['asal_pembina'] ?? 'Guru/PTK') === 'Luar Sekolah' ? 'Luar Sekolah' : 'Guru/PTK';
            $idGuru = $asal === 'Guru/PTK' ? max(0, (int)($_POST['id_guru'] ?? 0)) : 0;
            $idEsk  = max(0, (int)($_POST['id_ekskul'] ?? 0));
            $idRek  = max(0, (int)($_POST['id_rekanan'] ?? 0));
            $namaP  = mb_substr(trim((string)($_POST['nama_pembina'] ?? '')), 0, 160);
            $namaE  = mb_substr(trim((string)($_POST['nama_ekskul'] ?? '')), 0, 120);
            $npwp   = mb_substr(trim((string)($_POST['npwp'] ?? '')), 0, 40);
            $bank   = mb_substr(trim((string)($_POST['nama_bank'] ?? '')), 0, 100);
            $norek  = mb_substr(trim((string)($_POST['no_rekening'] ?? '')), 0, 60);
            $satT   = ($_POST['satuan_tarif'] ?? 'Pertemuan') === 'Bulan' ? 'Bulan' : 'Pertemuan';
            $tarif  = $parseNominal($_POST['tarif_default'] ?? 0);
            $preset = trim((string)($_POST['pph_preset'] ?? 'bebas'));
            $validPresets = bosp_pendukung_tax_presets_honor();
            if (!isset($validPresets[$preset])) {
                $preset = 'bebas';
            }
            $aktif  = !empty($_POST['aktif']) ? 1 : 0;

            if ($idGuru > 0 && $namaP === '') {
                $qg = @mysqli_query($koneksi, "SELECT nama FROM guru WHERE id_guru=$idGuru AND $schWhere LIMIT 1");
                if ($qg && ($rg = mysqli_fetch_assoc($qg))) {
                    $namaP = (string)$rg['nama'];
                }
            }
            if ($idEsk > 0 && $namaE === '') {
                $qe = @mysqli_query($koneksi, "SELECT nama_ekskul FROM ekstrakurikuler WHERE id_ekskul=$idEsk LIMIT 1");
                if ($qe && ($re = mysqli_fetch_assoc($qe))) {
                    $namaE = (string)$re['nama_ekskul'];
                }
            }

            if ($namaP === '' || $namaE === '') {
                $pesan = 'Nama pembina dan nama ekstrakurikuler wajib diisi.';
                $tipe = 'error';
                return;
            }

            if ($idPmb > 0) {
                $st = mysqli_prepare(
                    $koneksi,
                    "UPDATE bosp_honor_pembina
                     SET id_guru=NULLIF(?,0), id_ekskul=NULLIF(?,0), id_rekanan=NULLIF(?,0), nama_pembina=?, nama_ekskul=?, asal_pembina=?, npwp=?, nama_bank=?, no_rekening=?, satuan_tarif=?, tarif_default=?, pph_preset=?, aktif=?
                     WHERE id_pembina=? AND $schWhere LIMIT 1"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iiisssssssisii', $idGuru, $idEsk, $idRek, $namaP, $namaE, $asal, $npwp, $bank, $norek, $satT, $tarif, $preset, $aktif, $idPmb);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    $pesan = "Data pembina \"{$namaP}\" ({$namaE}) diperbarui.";
                    $tipe = 'success';
                }
            } else {
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_honor_pembina (school_id, id_guru, id_ekskul, id_rekanan, nama_pembina, nama_ekskul, asal_pembina, npwp, nama_bank, no_rekening, satuan_tarif, tarif_default, pph_preset, aktif)
                     VALUES (?, NULLIF(?,0), NULLIF(?,0), NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iiiisssssssisi', $school_id, $idGuru, $idEsk, $idRek, $namaP, $namaE, $asal, $npwp, $bank, $norek, $satT, $tarif, $preset, $aktif);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    $pesan = "Pembina \"{$namaP}\" ({$namaE}) berhasil ditambahkan.";
                    $tipe = 'success';
                }
            }
            return;
        }

        if ($aksiP === 'pendukung_honor_delete_pembina') {
            $tab = 'honor';
            $idPmb = max(0, (int)($_POST['id_pembina'] ?? 0));
            if ($idPmb > 0) {
                $st = mysqli_prepare($koneksi, "DELETE FROM bosp_honor_pembina WHERE id_pembina=? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $idPmb);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    $pesan = 'Pembina dihapus dari daftar master (riwayat honor lama tetap tersimpan).';
                    $tipe = 'success';
                }
            }
            return;
        }

        /* ---------- 10. PEMBAYARAN HONOR BULANAN (BATCH CHECKLIST) ---------- */
        if ($aksiP === 'pendukung_honor_save_bayar_batch') {
            $tab = 'honor';
            $yrH = max(2020, min(2050, (int)($_POST['tahun_honor'] ?? $tahun)));
            $blnH = max(1, min(12, (int)($_POST['bulan_honor'] ?? ($bulan > 0 ? $bulan : date('n')))));
            $srcH = bosp_normalize_sumber_dana((string)($_POST['sumber_dana'] ?? ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler')));
            $tglH = trim((string)($_POST['tanggal_bayar'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglH)) {
                $tglH = bosp_pendukung_default_tgl($yrH, $blnH);
            }
            $noDaftar = mb_substr(trim((string)($_POST['no_daftar'] ?? '')), 0, 100);
            if ($noDaftar === '') {
                $noDaftar = bosp_honor_next_nomor($koneksi, $school_id, $yrH, $blnH);
            }
            $idTrxRel = max(0, (int)($_POST['id_trx'] ?? 0));
            $catH = mb_substr(trim((string)($_POST['catatan_batch'] ?? '')), 0, 255);

            $checkedIds = $_POST['bayar_check'] ?? [];
            $vols = $_POST['bayar_qty'] ?? [];
            $tarifs = $_POST['bayar_tarif'] ?? [];
            $presets = $_POST['bayar_preset'] ?? [];
            $hadirDates = $_POST['bayar_dates'] ?? [];

            if (!is_array($checkedIds) || !$checkedIds) {
                $pesan = 'Centang minimal 1 pembina untuk menyimpan pembayaran honor.';
                $tipe = 'error';
                return;
            }

            $savedCnt = 0;
            $dupWarnNames = [];
            $stDupChk = mysqli_prepare($koneksi, "SELECT COUNT(*) AS jml FROM bosp_honor_bayar WHERE $schWhere AND id_pembina=? AND tahun=? AND bulan=?");
            $stInsH = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_honor_bayar (school_id, tahun, bulan, sumber_dana, tanggal_bayar, no_daftar, id_pembina, nama_pembina, nama_ekskul, jumlah_satuan, tarif_satuan, jumlah_kotor, pph_jenis, potongan_pajak, jumlah_bersih, hadir_dates_json, id_trx, catatan, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0), ?, ?)"
            );

            foreach ($checkedIds as $pidRaw) {
                $pid = max(0, (int)$pidRaw);
                if ($pid <= 0) continue;
                $qp = @mysqli_query($koneksi, "SELECT * FROM bosp_honor_pembina WHERE id_pembina=$pid AND $schWhere LIMIT 1");
                $pRow = $qp ? mysqli_fetch_assoc($qp) : null;
                if (!$pRow) continue;

                $qtyH = $parseDecimalId($vols[$pid] ?? 0);
                if ($qtyH <= 0) continue;
                $tarifH = isset($tarifs[$pid]) ? $parseNominal($tarifs[$pid]) : (int)$pRow['tarif_default'];
                $presetH = trim((string)($presets[$pid] ?? $pRow['pph_preset'] ?? 'bebas'));

                // Hitung ulang di server (anti-manipulasi)
                $calc = bosp_pendukung_calc_honor($qtyH, $tarifH, $presetH);

                // Parse tanggal hadir (pisah koma / baris baru)
                $rawD = (string)($hadirDates[$pid] ?? '');
                $dateTokens = preg_split('/[\s,;]+/', trim($rawD), -1, PREG_SPLIT_NO_EMPTY);
                $cleanDates = [];
                if (is_array($dateTokens)) {
                    foreach ($dateTokens as $dt) {
                        $dt = trim($dt);
                        if ($dt !== '') {
                            $cleanDates[] = $dt;
                        }
                    }
                }
                $datesJson = json_encode($cleanDates, JSON_UNESCAPED_UNICODE);

                if ($stDupChk) {
                    mysqli_stmt_bind_param($stDupChk, 'iii', $pid, $yrH, $blnH);
                    mysqli_stmt_execute($stDupChk);
                    $rdc = mysqli_stmt_get_result($stDupChk);
                    if ($rdc && ($rwD = mysqli_fetch_assoc($rdc)) && (int)($rwD['jml'] ?? 0) > 0) {
                        $dupWarnNames[] = (string)$pRow['nama_pembina'];
                    }
                }

                if ($stInsH) {
                    $nmP = (string)$pRow['nama_pembina'];
                    $nmE = (string)$pRow['nama_ekskul'];
                    mysqli_stmt_bind_param(
                        $stInsH,
                        'iiisssissdiisiisisi',
                        $school_id, $yrH, $blnH, $srcH, $tglH, $noDaftar,
                        $pid, $nmP, $nmE, $qtyH, $tarifH,
                        $calc['jumlah_kotor'], $calc['pph_jenis'], $calc['potongan_pajak'], $calc['jumlah_bersih'],
                        $datesJson, $idTrxRel, $catH, $uidBy
                    );
                    if (mysqli_stmt_execute($stInsH)) {
                        $savedCnt++;
                    }
                }
            }

            if ($stDupChk) mysqli_stmt_close($stDupChk);
            if ($stInsH) mysqli_stmt_close($stInsH);

            if ($savedCnt > 0) {
                $bulan = $blnH;
                $tahun = $yrH;
                $pesan = "Berhasil menyimpan {$savedCnt} data pembayaran honor (No. {$noDaftar}).";
                if ($dupWarnNames) {
                    $pesan .= ' Catatan: ' . implode(', ', array_unique($dupWarnNames)) . ' sebelumnya sudah memiliki pembayaran di bulan ini.';
                }
                $tipe = 'success';
            } else {
                $pesan = 'Pastikan jumlah pertemuan/bulan lebih dari 0 pada pembina yang dicentang.';
                $tipe = 'error';
            }
            return;
        }

        if ($aksiP === 'pendukung_honor_delete_bayar') {
            $tab = 'honor';
            $idHnr = max(0, (int)($_POST['id_honor'] ?? 0));
            if ($idHnr > 0) {
                $st = mysqli_prepare($koneksi, "DELETE FROM bosp_honor_bayar WHERE id_honor=? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $idHnr);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                    $pesan = 'Baris pembayaran honor berhasil dihapus.';
                    $tipe = 'success';
                }
            }
            return;
        }

        /* ---------- 11. SIMPAN / UPDATE LAMPIRAN (FOTO, STRUK, RAPAT, PEMELIHARAAN, SPPD) ---------- */
        $saveLampiranFilesBatch = static function (string $fieldName, int $idLampiran, string $subDir, string $slotLabel, int $maxTotal = 0, string $prefix = 'lmp', array $captions = []) use ($koneksi, $school_id, $schWhere): array {
            $savedCount = 0;
            $errList = [];
            if (empty($_FILES[$fieldName])) {
                return ['saved' => 0, 'errors' => []];
            }
            $raw = $_FILES[$fieldName];
            $normalized = [];
            if (is_array($raw['name'] ?? null)) {
                $cntF = count($raw['name']);
                for ($i = 0; $i < $cntF; $i++) {
                    if (empty($raw['tmp_name'][$i]) || (int)($raw['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    $normalized[] = [
                        'name'     => $raw['name'][$i] ?? '',
                        'type'     => $raw['type'][$i] ?? '',
                        'tmp_name' => $raw['tmp_name'][$i] ?? '',
                        'error'    => $raw['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                        'size'     => $raw['size'][$i] ?? 0,
                        'cap'      => trim((string)($captions[$i] ?? '')),
                    ];
                }
            } elseif (!empty($raw['tmp_name']) && (int)($raw['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $raw['cap'] = trim((string)($captions[0] ?? ''));
                $normalized[] = $raw;
            }
            if (!$normalized) {
                return ['saved' => 0, 'errors' => []];
            }

            $curTotal = 0;
            $nextUrutan = 1;
            $qc = @mysqli_query($koneksi, "SELECT COUNT(*) AS cnt, COALESCE(MAX(urutan),0) AS mx FROM bosp_lampiran_file WHERE id_lampiran=$idLampiran AND $schWhere");
            if ($qc && ($rc = mysqli_fetch_assoc($qc))) {
                $curTotal = (int)($rc['cnt'] ?? 0);
                $nextUrutan = (int)($rc['mx'] ?? 0) + 1;
            }

            $stInsF = mysqli_prepare(
                $koneksi,
                "INSERT INTO bosp_lampiran_file (school_id, id_lampiran, slot_label, file_path, caption, urutan) VALUES (?, ?, ?, ?, ?, ?)"
            );
            foreach ($normalized as $nf) {
                if ($maxTotal > 0 && $curTotal >= $maxTotal) {
                    $errList[] = "Batas maksimal {$maxTotal} foto tercapai (sebagian file dilewati).";
                    break;
                }
                $up = bosp_pendukung_save_photo($nf, $school_id, $subDir, $prefix);
                if (!$up['ok']) {
                    $errList[] = $up['error'];
                    continue;
                }
                $cap = mb_substr((string)($nf['cap'] ?? ''), 0, 255);
                if ($stInsF) {
                    $fPath = (string)$up['rel_path'];
                    mysqli_stmt_bind_param($stInsF, 'iisssi', $school_id, $idLampiran, $slotLabel, $fPath, $cap, $nextUrutan);
                    if (mysqli_stmt_execute($stInsF)) {
                        $savedCount++;
                        $curTotal++;
                        $nextUrutan++;
                    }
                }
            }
            if ($stInsF) {
                mysqli_stmt_close($stInsF);
            }
            return ['saved' => $savedCount, 'errors' => $errList];
        };

        if ($aksiP === 'pendukung_lampiran_save') {
            $tab = 'lampiran';
            $jenisL = trim((string)($_POST['jenis'] ?? 'foto'));
            if (!in_array($jenisL, ['foto', 'struk', 'rapat', 'pemeliharaan', 'sppd'], true)) {
                $jenisL = 'foto';
            }
            $sub = $jenisL;

            $idLmp = max(0, (int)($_POST['id_lampiran'] ?? 0));
            $tglL = trim((string)($_POST['tanggal'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglL)) {
                $tglL = bosp_pendukung_default_tgl($tahun, $bulan);
            }
            $tglSel = trim((string)($_POST['tanggal_selesai'] ?? ''));
            if ($tglSel !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglSel)) {
                $tglSel = '';
            }
            $yrL = (int)date('Y', strtotime($tglL) ?: time());
            $blnL = (int)date('n', strtotime($tglL) ?: time());
            $srcL = bosp_normalize_sumber_dana((string)($_POST['sumber_dana'] ?? ($sumber !== 'Semua' ? $sumber : 'BOSP Reguler')));
            $nomorL = mb_substr(trim((string)($_POST['nomor_dok'] ?? '')), 0, 120);
            if ($nomorL === '' && in_array($jenisL, ['rapat', 'sppd'], true)) {
                $nomorL = bosp_pendukung_next_lampiran_nomor($koneksi, $school_id, $kop, $yrL, $jenisL);
            }
            $judulL = mb_substr(trim((string)($_POST['judul'] ?? '')), 0, 255);
            $tempatL = mb_substr(trim((string)($_POST['tempat'] ?? '')), 0, 180);
            $waktuL = mb_substr(trim((string)($_POST['waktu'] ?? '')), 0, 60);
            $uraianL = trim((string)($_POST['uraian'] ?? ''));
            $notulenL = trim((string)($_POST['hasil_notulen'] ?? ''));
            $kendaraanL = mb_substr(trim((string)($_POST['kendaraan'] ?? '')), 0, 100);
            $idTrxL = max(0, (int)($_POST['id_trx'] ?? 0));
            $idRekL = max(0, (int)($_POST['id_rekanan'] ?? 0));
            $tokoL = mb_substr(trim((string)($_POST['toko_nama'] ?? '')), 0, 160);
            if ($idRekL > 0 && $tokoL === '') {
                $qrk = @mysqli_query($koneksi, "SELECT nama_penerima FROM bosp_rekanan WHERE id_rekanan=$idRekL AND $schWhere LIMIT 1");
                if ($qrk && ($rrk = mysqli_fetch_assoc($qrk))) {
                    $tokoL = (string)$rrk['nama_penerima'];
                }
            }
            $nominalL = $parseNominal($_POST['nominal'] ?? 0);

            $metaArr = [];
            if ($jenisL === 'rapat') {
                $metaArr['pimpinan_rapat'] = mb_substr(trim((string)($_POST['pimpinan_rapat'] ?? '')), 0, 160);
                $metaArr['notulis'] = mb_substr(trim((string)($_POST['notulis'] ?? '')), 0, 160);
                $metaArr['lampiran_ket'] = mb_substr(trim((string)($_POST['lampiran_ket'] ?? '-')), 0, 100);
            } elseif ($jenisL === 'sppd') {
                $metaArr['no_sppd'] = mb_substr(trim((string)($_POST['no_sppd'] ?? '')), 0, 120);
                $metaArr['berangkat_dari'] = mb_substr(trim((string)($_POST['berangkat_dari'] ?? '')), 0, 160);
                $metaArr['tingkat_biaya'] = mb_substr(trim((string)($_POST['tingkat_biaya'] ?? 'Tingkat C')), 0, 60);
                $metaArr['pejabat_perintah'] = mb_substr(trim((string)($_POST['pejabat_perintah'] ?? '')), 0, 160);
                $metaArr['akun_anggaran'] = mb_substr(trim((string)($_POST['akun_anggaran'] ?? 'Dana BOSP')), 0, 120);
                $metaArr['laporan_tujuan'] = trim((string)($_POST['laporan_tujuan'] ?? ''));
                $metaArr['laporan_hasil'] = trim((string)($_POST['laporan_hasil'] ?? ''));
                $metaArr['laporan_tindak_lanjut'] = trim((string)($_POST['laporan_tindak_lanjut'] ?? ''));
            } elseif ($jenisL === 'struk') {
                $metaArr['layout_cetak'] = in_array(($_POST['layout_cetak'] ?? '2'), ['2', '4'], true) ? (string)$_POST['layout_cetak'] : '2';
            }
            $metaJson = $metaArr ? json_encode($metaArr, JSON_UNESCAPED_UNICODE) : null;

            if ($judulL === '') {
                $pesan = 'Judul / keterangan kegiatan wajib diisi.';
                $tipe = 'error';
                return;
            }

            if ($idLmp > 0) {
                $st = mysqli_prepare(
                    $koneksi,
                    "UPDATE bosp_lampiran_kegiatan
                     SET tahun=?, bulan=?, sumber_dana=?, tanggal=?, tanggal_selesai=NULLIF(?,''), nomor_dok=?, judul=?, tempat=?, waktu=?, uraian=?, hasil_notulen=?, kendaraan=?, id_trx=NULLIF(?,0), id_rekanan=NULLIF(?,0), toko_nama=?, nominal=?, meta_json=?
                     WHERE id_lampiran=? AND $schWhere LIMIT 1"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iissssssssssiisisi', $yrL, $blnL, $srcL, $tglL, $tglSel, $nomorL, $judulL, $tempatL, $waktuL, $uraianL, $notulenL, $kendaraanL, $idTrxL, $idRekL, $tokoL, $nominalL, $metaJson, $idLmp);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                }
            } else {
                $st = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_lampiran_kegiatan
                     (school_id, tahun, bulan, sumber_dana, jenis, tanggal, tanggal_selesai, nomor_dok, judul, tempat, waktu, uraian, hasil_notulen, kendaraan, id_trx, id_rekanan, toko_nama, nominal, meta_json, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, NULLIF(?,''), ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0), NULLIF(?,0), ?, ?, ?, ?)"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iiisssssssssssiisisi', $school_id, $yrL, $blnL, $srcL, $jenisL, $tglL, $tglSel, $nomorL, $judulL, $tempatL, $waktuL, $uraianL, $notulenL, $kendaraanL, $idTrxL, $idRekL, $tokoL, $nominalL, $metaJson, $uidBy);
                    if (mysqli_stmt_execute($st)) {
                        $idLmp = (int)mysqli_insert_id($koneksi);
                    }
                    mysqli_stmt_close($st);
                }
            }

            if ($idLmp <= 0) {
                $pesan = 'Gagal menyimpan data lampiran.';
                $tipe = 'error';
                return;
            }

            /* Update caption file yang sudah ada bila diubah */
            if (!empty($_POST['caption_existing']) && is_array($_POST['caption_existing'])) {
                $stCap = mysqli_prepare($koneksi, "UPDATE bosp_lampiran_file SET caption=? WHERE id_file=? AND id_lampiran=? AND $schWhere LIMIT 1");
                if ($stCap) {
                    foreach ($_POST['caption_existing'] as $fidRaw => $capVal) {
                        $fid = max(0, (int)$fidRaw);
                        if ($fid <= 0) continue;
                        $cClean = mb_substr(trim((string)$capVal), 0, 255);
                        mysqli_stmt_bind_param($stCap, 'sii', $cClean, $fid, $idLmp);
                        @mysqli_stmt_execute($stCap);
                    }
                    mysqli_stmt_close($stCap);
                }
            }

            $upErrors = [];
            $upSaved = 0;
            if ($jenisL === 'foto') {
                $capK = is_array($_POST['caption_kamera'] ?? null) ? $_POST['caption_kamera'] : [trim((string)($_POST['caption_foto_baru'] ?? ''))];
                $capG = is_array($_POST['caption_galeri'] ?? null) ? $_POST['caption_galeri'] : [trim((string)($_POST['caption_foto_baru'] ?? ''))];
                $r1 = $saveLampiranFilesBatch('foto_kamera', $idLmp, 'lampiran/foto', 'foto', 6, 'foto', $capK);
                $r2 = $saveLampiranFilesBatch('foto_galeri', $idLmp, 'lampiran/foto', 'foto', 6, 'foto', $capG);
                $upSaved += $r1['saved'] + $r2['saved'];
                $upErrors = array_merge($upErrors, $r1['errors'], $r2['errors']);
            } elseif ($jenisL === 'struk') {
                $capS = [trim((string)($_POST['caption_struk_baru'] ?? ''))];
                $r1 = $saveLampiranFilesBatch('struk_kamera', $idLmp, 'lampiran/struk', 'struk', 0, 'struk', $capS);
                $r2 = $saveLampiranFilesBatch('struk_galeri', $idLmp, 'lampiran/struk', 'struk', 0, 'struk', $capS);
                $upSaved += $r1['saved'] + $r2['saved'];
                $upErrors = array_merge($upErrors, $r1['errors'], $r2['errors']);
            } elseif ($jenisL === 'pemeliharaan') {
                foreach (['sebelum_0' => 'Foto Sebelum (0%)', 'proses_50' => 'Foto Proses (50%)', 'selesai_100' => 'Foto Selesai (100%)'] as $slotK => $slotLblDef) {
                    $r1 = $saveLampiranFilesBatch($slotK . '_kamera', $idLmp, 'lampiran/pemeliharaan', $slotK, 0, $slotK, [$slotLblDef]);
                    $r2 = $saveLampiranFilesBatch($slotK . '_galeri', $idLmp, 'lampiran/pemeliharaan', $slotK, 0, $slotK, [$slotLblDef]);
                    $upSaved += $r1['saved'] + $r2['saved'];
                    $upErrors = array_merge($upErrors, $r1['errors'], $r2['errors']);
                }
            }

            /* Simpan daftar personel (Peserta Rapat / Tukang / Pelaksana SPPD) */
            if (in_array($jenisL, ['rapat', 'pemeliharaan', 'sppd'], true)) {
                $peranP = $jenisL === 'rapat' ? 'peserta_rapat' : ($jenisL === 'pemeliharaan' ? 'tukang' : 'pelaksana_sppd');
                $oldKtpFiles = [];
                if ($jenisL === 'pemeliharaan') {
                    $qkOld = @mysqli_query($koneksi, "SELECT ktp_file_path FROM bosp_lampiran_personel WHERE id_lampiran=$idLmp AND $schWhere AND peran='tukang' AND ktp_file_path <> ''");
                    if ($qkOld) {
                        while ($rkO = mysqli_fetch_assoc($qkOld)) {
                            $oldKtpFiles[(string)$rkO['ktp_file_path']] = true;
                        }
                    }
                }

                $stDelP = mysqli_prepare($koneksi, "DELETE FROM bosp_lampiran_personel WHERE id_lampiran=? AND $schWhere AND peran=?");
                if ($stDelP) {
                    mysqli_stmt_bind_param($stDelP, 'is', $idLmp, $peranP);
                    mysqli_stmt_execute($stDelP);
                    mysqli_stmt_close($stDelP);
                }

                $stInsP = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_lampiran_personel (school_id, id_lampiran, peran, id_guru, nama, nip_nik, jabatan, jumlah_hari, upah_harian, total_upah, ktp_file_path, urutan)
                     VALUES (?, ?, ?, NULLIF(?,0), ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $keptKtps = [];
                $urutanP = 1;

                if ($jenisL === 'rapat') {
                    $guruChecked = is_array($_POST['rapat_guru_ids'] ?? null) ? $_POST['rapat_guru_ids'] : [];
                    $usedG = [];
                    foreach ($guruChecked as $gidRaw) {
                        $gid = max(0, (int)$gidRaw);
                        if ($gid <= 0 || isset($usedG[$gid])) continue;
                        $usedG[$gid] = true;
                        $qg = @mysqli_query($koneksi, "SELECT id_guru, nama, nip, jabatan FROM guru WHERE id_guru=$gid AND $schWhere LIMIT 1");
                        if ($qg && ($rg = mysqli_fetch_assoc($qg)) && $stInsP) {
                            $nm = (string)$rg['nama'];
                            $nip = (string)($rg['nip'] ?? '');
                            $jab = (string)($rg['jabatan'] ?? 'Guru / Staf');
                            $hari = 1.0; $uh = 0; $tu = 0; $ktp = '';
                            mysqli_stmt_bind_param($stInsP, 'iisisssdiisi', $school_id, $idLmp, $peranP, $gid, $nm, $nip, $jab, $hari, $uh, $tu, $ktp, $urutanP);
                            mysqli_stmt_execute($stInsP);
                            $urutanP++;
                        }
                    }
                    $extNames = is_array($_POST['peserta_nama'] ?? null) ? $_POST['peserta_nama'] : [];
                    $extJabs = is_array($_POST['peserta_jabatan'] ?? null) ? $_POST['peserta_jabatan'] : [];
                    foreach ($extNames as $idxE => $nmRaw) {
                        $nm = mb_substr(trim((string)$nmRaw), 0, 160);
                        if ($nm === '') continue;
                        $jab = mb_substr(trim((string)($extJabs[$idxE] ?? 'Tamu / Komite')), 0, 120) ?: 'Peserta';
                        $gid = 0; $nip = ''; $hari = 1.0; $uh = 0; $tu = 0; $ktp = '';
                        if ($stInsP) {
                            mysqli_stmt_bind_param($stInsP, 'iisisssdiisi', $school_id, $idLmp, $peranP, $gid, $nm, $nip, $jab, $hari, $uh, $tu, $ktp, $urutanP);
                            mysqli_stmt_execute($stInsP);
                            $urutanP++;
                        }
                    }
                } elseif ($jenisL === 'pemeliharaan') {
                    $tNames = is_array($_POST['tukang_nama'] ?? null) ? $_POST['tukang_nama'] : [];
                    $tNiks = is_array($_POST['tukang_nik'] ?? null) ? $_POST['tukang_nik'] : [];
                    $tJabs = is_array($_POST['tukang_jabatan'] ?? null) ? $_POST['tukang_jabatan'] : [];
                    $tHaris = is_array($_POST['tukang_hari'] ?? null) ? $_POST['tukang_hari'] : [];
                    $tUpahs = is_array($_POST['tukang_upah'] ?? null) ? $_POST['tukang_upah'] : [];
                    $tOldKtps = is_array($_POST['tukang_existing_ktp'] ?? null) ? $_POST['tukang_existing_ktp'] : [];
                    $tHapusKtps = is_array($_POST['tukang_hapus_ktp'] ?? null) ? $_POST['tukang_hapus_ktp'] : [];

                    foreach ($tNames as $idxT => $nmRaw) {
                        $nm = mb_substr(trim((string)$nmRaw), 0, 160);
                        if ($nm === '') continue;
                        $nik = mb_substr(trim((string)($tNiks[$idxT] ?? '')), 0, 60);
                        $jab = mb_substr(trim((string)($tJabs[$idxT] ?? 'Tukang')), 0, 120) ?: 'Tukang';
                        $hari = $parseDecimalId($tHaris[$idxT] ?? 1);
                        if ($hari <= 0) $hari = 1.0;
                        $upah = $parseNominal($tUpahs[$idxT] ?? 0);
                        $totUpah = bosp_pendukung_calc_upah($hari, $upah);
                        $ktpPath = empty($tHapusKtps[$idxT]) ? trim((string)($tOldKtps[$idxT] ?? '')) : '';

                        if (!empty($_FILES['tukang_ktp_file']['tmp_name'][$idxT]) && (int)($_FILES['tukang_ktp_file']['error'][$idxT] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                            $fKtp = [
                                'name'     => $_FILES['tukang_ktp_file']['name'][$idxT] ?? '',
                                'type'     => $_FILES['tukang_ktp_file']['type'][$idxT] ?? '',
                                'tmp_name' => $_FILES['tukang_ktp_file']['tmp_name'][$idxT] ?? '',
                                'error'    => $_FILES['tukang_ktp_file']['error'][$idxT] ?? UPLOAD_ERR_NO_FILE,
                                'size'     => $_FILES['tukang_ktp_file']['size'][$idxT] ?? 0,
                            ];
                            $upKtp = bosp_pendukung_save_photo($fKtp, $school_id, 'lampiran/ktp', 'ktp');
                            if ($upKtp['ok']) {
                                $ktpPath = (string)$upKtp['rel_path'];
                            } else {
                                $upErrors[] = "KTP {$nm}: " . $upKtp['error'];
                            }
                        }
                        if ($ktpPath !== '') {
                            $keptKtps[$ktpPath] = true;
                        }
                        $gid = 0;
                        if ($stInsP) {
                            mysqli_stmt_bind_param($stInsP, 'iisisssdiisi', $school_id, $idLmp, $peranP, $gid, $nm, $nik, $jab, $hari, $upah, $totUpah, $ktpPath, $urutanP);
                            mysqli_stmt_execute($stInsP);
                            $urutanP++;
                        }
                    }
                    foreach (array_keys($oldKtpFiles) as $oldP) {
                        if (!isset($keptKtps[$oldP])) {
                            bosp_pendukung_remove_file($oldP);
                        }
                    }
                } elseif ($jenisL === 'sppd') {
                    $sppdGids = is_array($_POST['sppd_guru_ids'] ?? null) ? $_POST['sppd_guru_ids'] : [];
                    $usedSg = [];
                    $lamaHari = (float)bosp_pendukung_calc_lama_sppd($tglL, $tglSel !== '' ? $tglSel : $tglL);
                    foreach ($sppdGids as $gidRaw) {
                        $gid = max(0, (int)$gidRaw);
                        if ($gid <= 0 || isset($usedSg[$gid])) continue;
                        $usedSg[$gid] = true;
                        $qg = @mysqli_query($koneksi, "SELECT id_guru, nama, nip, jabatan FROM guru WHERE id_guru=$gid AND $schWhere LIMIT 1");
                        if ($qg && ($rg = mysqli_fetch_assoc($qg)) && $stInsP) {
                            $nm = (string)$rg['nama'];
                            $nip = (string)($rg['nip'] ?? '');
                            $jab = (string)($rg['jabatan'] ?? 'Guru / Pelaksana');
                            $uh = 0; $tu = 0; $ktp = '';
                            mysqli_stmt_bind_param($stInsP, 'iisisssdiisi', $school_id, $idLmp, $peranP, $gid, $nm, $nip, $jab, $lamaHari, $uh, $tu, $ktp, $urutanP);
                            mysqli_stmt_execute($stInsP);
                            $urutanP++;
                        }
                    }
                    $spNames = is_array($_POST['sppd_nama'] ?? null) ? $_POST['sppd_nama'] : [];
                    $spNips = is_array($_POST['sppd_nip'] ?? null) ? $_POST['sppd_nip'] : [];
                    $spJabs = is_array($_POST['sppd_jabatan'] ?? null) ? $_POST['sppd_jabatan'] : [];
                    foreach ($spNames as $idxS => $nmRaw) {
                        $nm = mb_substr(trim((string)$nmRaw), 0, 160);
                        if ($nm === '') continue;
                        $nip = mb_substr(trim((string)($spNips[$idxS] ?? '')), 0, 60);
                        $jab = mb_substr(trim((string)($spJabs[$idxS] ?? 'Pelaksana')), 0, 120) ?: 'Pelaksana';
                        $gid = 0; $uh = 0; $tu = 0; $ktp = '';
                        if ($stInsP) {
                            mysqli_stmt_bind_param($stInsP, 'iisisssdiisi', $school_id, $idLmp, $peranP, $gid, $nm, $nip, $jab, $lamaHari, $uh, $tu, $ktp, $urutanP);
                            mysqli_stmt_execute($stInsP);
                            $urutanP++;
                        }
                    }
                }
                if ($stInsP) {
                    mysqli_stmt_close($stInsP);
                }
            }

            $bulan = $blnL;
            $tahun = $yrL;
            $pesan = "Lampiran \"{$judulL}\" berhasil disimpan" . ($upSaved > 0 ? " ({$upSaved} file gambar diunggah & dikompres)." : '.');
            if ($upErrors) {
                $pesan .= ' Peringatan: ' . implode('; ', array_unique($upErrors));
            }
            $tipe = 'success';
            return;
        }

        /* ---------- 12. TARIK FOTO DARI JURNAL EKSKUL ---------- */
        if ($aksiP === 'pendukung_lampiran_pull_jurnal_foto') {
            $tab = 'lampiran';
            $sub = 'foto';
            $pickedIds = is_array($_POST['jurnal_foto_ids'] ?? null) ? $_POST['jurnal_foto_ids'] : [];
            $judulJ = mb_substr(trim((string)($_POST['judul_jurnal'] ?? 'Dokumentasi Kegiatan Ekstrakurikuler')), 0, 255);
            $idTrxJ = max(0, (int)($_POST['id_trx_jurnal'] ?? 0));
            $targetIdLmp = max(0, (int)($_POST['target_id_lampiran'] ?? 0));

            if (!$pickedIds) {
                $pesan = 'Centang minimal 1 foto dari Jurnal Ekskul terlebih dahulu.';
                $tipe = 'error';
                return;
            }
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $pickedIds))));
            if (!$cleanIds) {
                $pesan = 'Pilihan foto tidak valid.';
                $tipe = 'error';
                return;
            }

            $idListStr = implode(',', $cleanIds);
            $fotoRows = [];
            $qf = @mysqli_query(
                $koneksi,
                "SELECT f.id_foto, f.nama_file, f.keterangan, k.tanggal, k.judul, e.tempat, e.nama_ekskul
                 FROM ekskul_foto f
                 JOIN ekskul_kegiatan k ON k.id_kegiatan = f.id_kegiatan
                 LEFT JOIN ekstrakurikuler e ON e.id_ekskul = k.id_ekskul
                 WHERE f.id_foto IN ($idListStr)
                 ORDER BY k.tanggal ASC, f.id_foto ASC LIMIT 6"
            );
            if ($qf) {
                while ($rf = mysqli_fetch_assoc($qf)) {
                    $fotoRows[] = $rf;
                }
            }
            if (!$fotoRows) {
                $pesan = 'Foto Jurnal Ekskul tidak ditemukan.';
                $tipe = 'error';
                return;
            }

            $firstF = $fotoRows[0];
            $tglF = (string)($firstF['tanggal'] ?: bosp_pendukung_default_tgl($tahun, $bulan));
            $yrF = (int)date('Y', strtotime($tglF) ?: time());
            $blnF = (int)date('n', strtotime($tglF) ?: time());
            $srcF = $sumber !== 'Semua' ? $sumber : 'BOSP Reguler';

            if ($targetIdLmp <= 0) {
                $tempatF = trim((string)($firstF['tempat'] ?? 'Sekolah'));
                $uraianF = 'Dokumentasi ditarik otomatis dari modul Jurnal Ekskul (' . ($firstF['nama_ekskul'] ?? 'Ekskul') . ').';
                $jnsF = 'foto';
                $stNew = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_lampiran_kegiatan (school_id, tahun, bulan, sumber_dana, jenis, tanggal, judul, tempat, uraian, id_trx, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULLIF(?,0), ?)"
                );
                if ($stNew) {
                    mysqli_stmt_bind_param($stNew, 'iiissssssii', $school_id, $yrF, $blnF, $srcF, $jnsF, $tglF, $judulJ, $tempatF, $uraianF, $idTrxJ, $uidBy);
                    if (mysqli_stmt_execute($stNew)) {
                        $targetIdLmp = (int)mysqli_insert_id($koneksi);
                    }
                    mysqli_stmt_close($stNew);
                }
            }

            if ($targetIdLmp <= 0) {
                $pesan = 'Gagal membuat kegiatan lampiran baru.';
                $tipe = 'error';
                return;
            }

            $cntExisting = 0;
            $nextUr = 1;
            $qx = @mysqli_query($koneksi, "SELECT COUNT(*) AS cnt, COALESCE(MAX(urutan),0) AS mx FROM bosp_lampiran_file WHERE id_lampiran=$targetIdLmp AND $schWhere");
            if ($qx && ($rx = mysqli_fetch_assoc($qx))) {
                $cntExisting = (int)($rx['cnt'] ?? 0);
                $nextUr = (int)($rx['mx'] ?? 0) + 1;
            }

            $copied = 0;
            $stInsF = mysqli_prepare($koneksi, "INSERT INTO bosp_lampiran_file (school_id, id_lampiran, slot_label, file_path, caption, urutan) VALUES (?, ?, 'foto', ?, ?, ?)");
            foreach ($fotoRows as $fr) {
                if ($cntExisting >= 6) break;
                $resCp = bosp_pendukung_copy_local_image((string)$fr['nama_file'], $school_id, 'lampiran/foto', 'jurnal');
                if ($resCp['ok'] && $stInsF) {
                    $capJ = trim((string)($fr['keterangan'] ?: ($fr['judul'] . ' (' . $fr['nama_ekskul'] . ')')));
                    $capJ = mb_substr($capJ, 0, 255);
                    $fPath = (string)$resCp['rel_path'];
                    mysqli_stmt_bind_param($stInsF, 'iissi', $school_id, $targetIdLmp, $fPath, $capJ, $nextUr);
                    if (mysqli_stmt_execute($stInsF)) {
                        $copied++;
                        $cntExisting++;
                        $nextUr++;
                    }
                }
            }
            if ($stInsF) mysqli_stmt_close($stInsF);

            $pesan = "Berhasil menarik {$copied} foto dari Jurnal Ekskul ke Lampiran Foto (siap cetak grid 2×2).";
            $tipe = $copied > 0 ? 'success' : 'error';
            return;
        }

        /* ---------- 13. UBAH URUTAN FOTO (NAIK / TURUN) ---------- */
        if ($aksiP === 'pendukung_lampiran_move_file') {
            $tab = 'lampiran';
            $sub = in_array(($_POST['sub_tab_lampiran'] ?? 'foto'), ['foto', 'struk', 'rapat', 'pemeliharaan', 'sppd'], true) ? (string)$_POST['sub_tab_lampiran'] : 'foto';
            $idFile = max(0, (int)($_POST['id_file'] ?? 0));
            $dir = ($_POST['dir'] ?? 'up') === 'down' ? 'down' : 'up';

            $cur = null;
            $qc = @mysqli_query($koneksi, "SELECT id_file, id_lampiran, slot_label, urutan FROM bosp_lampiran_file WHERE id_file=$idFile AND $schWhere LIMIT 1");
            if ($qc) $cur = mysqli_fetch_assoc($qc);
            if ($cur) {
                $idLmp = (int)$cur['id_lampiran'];
                $slot = mysqli_real_escape_string($koneksi, (string)$cur['slot_label']);
                $uCur = (int)$cur['urutan'];
                $op = $dir === 'up' ? "< $uCur ORDER BY urutan DESC, id_file DESC" : "> $uCur ORDER BY urutan ASC, id_file ASC";
                $qn = @mysqli_query($koneksi, "SELECT id_file, urutan FROM bosp_lampiran_file WHERE id_lampiran=$idLmp AND $schWhere AND slot_label='$slot' AND urutan $op LIMIT 1");
                if ($qn && ($nbr = mysqli_fetch_assoc($qn))) {
                    $nid = (int)$nbr['id_file'];
                    $nu = (int)$nbr['urutan'];
                    @mysqli_query($koneksi, "UPDATE bosp_lampiran_file SET urutan=$nu WHERE id_file=$idFile AND $schWhere LIMIT 1");
                    @mysqli_query($koneksi, "UPDATE bosp_lampiran_file SET urutan=$uCur WHERE id_file=$nid AND $schWhere LIMIT 1");
                    $pesan = 'Urutan foto berhasil diperbarui.';
                    $tipe = 'success';
                }
            }
            return;
        }

        /* ---------- 14. HAPUS 1 FILE FOTO/STRUK/PROGRES ---------- */
        if ($aksiP === 'pendukung_lampiran_delete_file') {
            $tab = 'lampiran';
            $sub = in_array(($_POST['sub_tab_lampiran'] ?? 'foto'), ['foto', 'struk', 'rapat', 'pemeliharaan', 'sppd'], true) ? (string)$_POST['sub_tab_lampiran'] : 'foto';
            $idFile = max(0, (int)($_POST['id_file'] ?? 0));
            if ($idFile > 0) {
                $qf = @mysqli_query($koneksi, "SELECT file_path FROM bosp_lampiran_file WHERE id_file=$idFile AND $schWhere LIMIT 1");
                $fp = ($qf && ($rf = mysqli_fetch_assoc($qf))) ? (string)($rf['file_path'] ?? '') : '';
                $st = mysqli_prepare($koneksi, "DELETE FROM bosp_lampiran_file WHERE id_file=? AND $schWhere LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $idFile);
                    mysqli_stmt_execute($st);
                    mysqli_stmt_close($st);
                }
                if ($fp !== '') {
                    bosp_pendukung_remove_file($fp);
                }
                $pesan = 'File foto berhasil dihapus.';
                $tipe = 'success';
            }
            return;
        }

        /* ---------- 15. HAPUS KESELURUHAN KEGIATAN LAMPIRAN & FILE FISIKNYA ---------- */
        if ($aksiP === 'pendukung_lampiran_delete') {
            $tab = 'lampiran';
            $sub = in_array(($_POST['sub_tab_lampiran'] ?? 'foto'), ['foto', 'struk', 'rapat', 'pemeliharaan', 'sppd'], true) ? (string)$_POST['sub_tab_lampiran'] : 'foto';
            $idLmp = max(0, (int)($_POST['id_lampiran'] ?? 0));
            if ($idLmp > 0) {
                $filesToDel = [];
                $qf = @mysqli_query($koneksi, "SELECT file_path FROM bosp_lampiran_file WHERE id_lampiran=$idLmp AND $schWhere");
                if ($qf) {
                    while ($rf = mysqli_fetch_assoc($qf)) {
                        if (!empty($rf['file_path'])) $filesToDel[] = (string)$rf['file_path'];
                    }
                }
                $qp = @mysqli_query($koneksi, "SELECT ktp_file_path FROM bosp_lampiran_personel WHERE id_lampiran=$idLmp AND $schWhere AND ktp_file_path <> ''");
                if ($qp) {
                    while ($rp = mysqli_fetch_assoc($qp)) {
                        if (!empty($rp['ktp_file_path'])) $filesToDel[] = (string)$rp['ktp_file_path'];
                    }
                }
                $st1 = mysqli_prepare($koneksi, "DELETE FROM bosp_lampiran_file WHERE id_lampiran=? AND $schWhere");
                if ($st1) { mysqli_stmt_bind_param($st1, 'i', $idLmp); mysqli_stmt_execute($st1); mysqli_stmt_close($st1); }
                $st2 = mysqli_prepare($koneksi, "DELETE FROM bosp_lampiran_personel WHERE id_lampiran=? AND $schWhere");
                if ($st2) { mysqli_stmt_bind_param($st2, 'i', $idLmp); mysqli_stmt_execute($st2); mysqli_stmt_close($st2); }
                $st3 = mysqli_prepare($koneksi, "DELETE FROM bosp_lampiran_kegiatan WHERE id_lampiran=? AND $schWhere LIMIT 1");
                if ($st3) { mysqli_stmt_bind_param($st3, 'i', $idLmp); mysqli_stmt_execute($st3); mysqli_stmt_close($st3); }

                foreach ($filesToDel as $fp) {
                    bosp_pendukung_remove_file($fp);
                }
                $pesan = 'Data lampiran beserta file gambar terkait berhasil dihapus.';
                $tipe = 'success';
            }
            return;
        }
    } catch (Throwable $e) {
        error_log('[aksi_pendukung] ' . $e->getMessage());
        $pesan = 'Terjadi kendala saat menyimpan data pendukung. Silakan periksa input Anda.';
        $tipe = 'error';
    }
}
