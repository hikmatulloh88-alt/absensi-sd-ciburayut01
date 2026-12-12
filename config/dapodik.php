<?php
require_once __DIR__ . '/tahun_ajaran.php';
/**
 * Helper Dapodik terpusat.
 * Rombel Dapodik -> kelas master; Data Siswa tetap satu-satunya master siswa.
 */
if (!function_exists('dapodik_norm_text')) {
    function dapodik_norm_text($v){
        $v=mb_strtolower(trim((string)($v??'')),'UTF-8');
        $v=preg_replace('/\s+/u',' ',$v);
        $v=preg_replace('/^kelas\s*/iu','',$v);
        $v=preg_replace('/^k\s*/iu','',$v);
        return preg_replace('/[^a-z0-9]+/u','',$v);
    }
}
if (!function_exists('dapodik_clean')) {
    function dapodik_clean($v){
        $v=trim((string)($v??''));
        return $v==='' ? null : $v;
    }
}
if (!function_exists('dapodik_date')) {
    function dapodik_date($v){
        $v=trim((string)($v??'')); if($v==='') return null;
        if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)) return $v;
        if(is_numeric($v)){$n=(float)$v;if($n>20000&&$n<60000){$d=new DateTime('1899-12-30');$d->modify('+'.(int)$n.' days');return $d->format('Y-m-d');}}
        foreach(['d/m/Y','d-m-Y','Y/m/d','m/d/Y'] as $fmt){$d=DateTime::createFromFormat($fmt,$v);if($d)return $d->format('Y-m-d');}
        return $v;
    }
}
if (!function_exists('dapodik_class_label')) {
    function dapodik_class_label($name){
        $raw=trim((string)($name??'')); if($raw==='') return '';
        $raw=preg_replace('/\s+/u',' ', $raw);
        $raw=preg_replace('/^kelas\s*/iu','',$raw);
        $raw=preg_replace('/^k\s*/iu','',$raw);
        $raw=trim($raw);
        if(preg_match('/^([1-6])\s*([A-Za-z])$/u',$raw,$m)) return 'Kelas '.$m[1].' '.strtoupper($m[2]);
        if(preg_match('/^([1-6])$/u',$raw,$m)) return 'Kelas '.$m[1];
        return 'Kelas '.$raw;
    }
}
if (!function_exists('dapodik_ensure_tahun_aktif')) {
    function dapodik_ensure_tahun_aktif($db){
        try {
            $q=@mysqli_query($db,"SELECT id_tahun_ajaran FROM tahun_ajaran WHERE aktif=1 ORDER BY id_tahun_ajaran DESC LIMIT 1");
            if($q&&($r=mysqli_fetch_assoc($q))) return (int)$r['id_tahun_ajaran'];
            $ctx=ta_aktif($db);
            $ta=$ctx['tahun_ajaran']??'2026/2027'; $sem=$ctx['semester']??'Gasal';
            $st=@mysqli_prepare($db,"SELECT id_tahun_ajaran FROM tahun_ajaran WHERE tahun_ajaran=? AND semester=? LIMIT 1");
            if($st){mysqli_stmt_bind_param($st,'ss',$ta,$sem);mysqli_stmt_execute($st);$rr=mysqli_stmt_get_result($st);if($rr&&($x=mysqli_fetch_assoc($rr))){$id=(int)$x['id_tahun_ajaran'];mysqli_stmt_close($st);@mysqli_query($db,"UPDATE tahun_ajaran SET aktif=0");@mysqli_query($db,"UPDATE tahun_ajaran SET aktif=1 WHERE id_tahun_ajaran=$id");return $id;}mysqli_stmt_close($st);}
            $st=@mysqli_prepare($db,"INSERT INTO tahun_ajaran (tahun_ajaran,semester,aktif) VALUES (?,?,1)");
            if($st){mysqli_stmt_bind_param($st,'ss',$ta,$sem);if(mysqli_stmt_execute($st)){$ins=(int)mysqli_insert_id($db);mysqli_stmt_close($st);return $ins;}mysqli_stmt_close($st);}
        } catch (Throwable $e) {
        }
        return 0;
    }
}
if (!function_exists('dapodik_ensure_columns')) {
    function dapodik_ensure_columns($db){
        $defs=[
          'rombel_dapodik'=>"VARCHAR(100) NULL",'rt'=>"VARCHAR(10) NULL",'rw'=>"VARCHAR(10) NULL",'dusun'=>"VARCHAR(100) NULL",'kelurahan'=>"VARCHAR(150) NULL",'kecamatan'=>"VARCHAR(150) NULL",'kode_pos'=>"VARCHAR(10) NULL",'jenis_tinggal'=>"VARCHAR(100) NULL",'alat_transportasi'=>"VARCHAR(100) NULL",'telepon'=>"VARCHAR(50) NULL",'hp'=>"VARCHAR(50) NULL",'email'=>"VARCHAR(150) NULL",'skhun'=>"VARCHAR(100) NULL",'penerima_kps'=>"VARCHAR(20) NULL",'no_kps'=>"VARCHAR(80) NULL",
          'ayah_tahun_lahir'=>"VARCHAR(10) NULL",'ayah_pendidikan'=>"VARCHAR(100) NULL",'ayah_pekerjaan'=>"VARCHAR(100) NULL",'ayah_penghasilan'=>"VARCHAR(100) NULL",'ayah_nik'=>"VARCHAR(30) NULL",'ibu_tahun_lahir'=>"VARCHAR(10) NULL",'ibu_pendidikan'=>"VARCHAR(100) NULL",'ibu_pekerjaan'=>"VARCHAR(100) NULL",'ibu_penghasilan'=>"VARCHAR(100) NULL",'ibu_nik'=>"VARCHAR(30) NULL",
          'wali_tahun_lahir'=>"VARCHAR(10) NULL",'wali_pendidikan'=>"VARCHAR(100) NULL",'wali_pekerjaan'=>"VARCHAR(100) NULL",'wali_penghasilan'=>"VARCHAR(100) NULL",'wali_nik'=>"VARCHAR(30) NULL",
          'no_peserta_ujian'=>"VARCHAR(100) NULL",'no_ijazah'=>"VARCHAR(100) NULL",'penerima_kip'=>"VARCHAR(20) NULL",'nomor_kip'=>"VARCHAR(50) NULL",'nama_di_kip'=>"VARCHAR(150) NULL",'nomor_kks'=>"VARCHAR(50) NULL",'no_registrasi_akta_lahir'=>"VARCHAR(100) NULL",'bank'=>"VARCHAR(100) NULL",'nomor_rekening_bank'=>"VARCHAR(100) NULL",'rekening_atas_nama'=>"VARCHAR(150) NULL",'layak_pip'=>"VARCHAR(20) NULL",'alasan_layak_pip'=>"VARCHAR(255) NULL",'kebutuhan_khusus'=>"VARCHAR(150) NULL",'sekolah_asal'=>"VARCHAR(150) NULL",'anak_ke'=>"VARCHAR(10) NULL",'lintang'=>"VARCHAR(50) NULL",'bujur'=>"VARCHAR(50) NULL",'no_kk'=>"VARCHAR(30) NULL",'berat_badan'=>"VARCHAR(30) NULL",'tinggi_badan'=>"VARCHAR(30) NULL",'lingkar_kepala'=>"VARCHAR(30) NULL",'jml_saudara_kandung'=>"VARCHAR(30) NULL",'jarak_rumah_km'=>"VARCHAR(30) NULL",
          'nama_panggilan'=>"VARCHAR(80) NULL",'kewarganegaraan'=>"VARCHAR(50) NULL",'jml_saudara_tiri'=>"VARCHAR(20) NULL",'jml_saudara_angkat'=>"VARCHAR(20) NULL",'bahasa_sehari'=>"VARCHAR(100) NULL",'golongan_darah'=>"VARCHAR(10) NULL",'penyakit_pernah_diderita'=>"VARCHAR(255) NULL",'kelainan_jasmani'=>"VARCHAR(255) NULL",'bertempat_tinggal_pada'=>"VARCHAR(100) NULL",'wali_hubungan'=>"VARCHAR(80) NULL",
          'tahun_lulus'=>"VARCHAR(20) NULL",'melanjutkan_ke'=>"VARCHAR(150) NULL",'alamat_sekolah_lanjutan'=>"VARCHAR(255) NULL",'tanggal_keluar'=>"DATE NULL",'no_surat_pindah'=>"VARCHAR(100) NULL",'sekolah_tujuan'=>"VARCHAR(150) NULL",'ke_tingkat'=>"VARCHAR(40) NULL",'alasan_keluar'=>"VARCHAR(255) NULL"
        ];
        try {
            $q=@mysqli_query($db,"SHOW COLUMNS FROM siswa"); if(!$q)return false; $existing=[]; while($r=mysqli_fetch_assoc($q))$existing[$r['Field']]=1;
            foreach($defs as $f=>$def){
                if(!isset($existing[$f])){
                    try { @mysqli_query($db,"ALTER TABLE siswa ADD COLUMN `$f` $def"); } catch (Throwable $eCol) {}
                }
            }
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}

/**
 * Sinkronisasi kelas siswa lama berdasarkan rombel_dapodik.
 * Hanya memproses siswa Aktif agar riwayat kelas alumni/mutasi tidak tertimpa.
 */
if (!function_exists('dapodik_sync_siswa_kelas')) {
    function dapodik_sync_siswa_kelas($db){
        $stats = ['diperiksa'=>0,'disinkronkan'=>0,'kelas_dibuat'=>0,'gagal'=>0];

        if (!($db instanceof mysqli)) return $stats;

        // Pastikan kolom sumber tersedia pada database lama.
        if (!dapodik_ensure_columns($db)) return $stats;

        $_dp_sch_id = function_exists('current_school_id') ? current_school_id() : 1;
        try {
            $cols_s = [];
            $qcs = @mysqli_query($db, "SHOW COLUMNS FROM siswa");
            if ($qcs) while ($rc = mysqli_fetch_assoc($qcs)) $cols_s[$rc['Field']] = true;
            $wh_s = [];
            if (isset($cols_s['school_id'])) $wh_s[] = "school_id = $_dp_sch_id";
            if (isset($cols_s['status_siswa'])) $wh_s[] = "status_siswa = 'Aktif'";
            $wh_s[] = "rombel_dapodik IS NOT NULL AND TRIM(rombel_dapodik) <> ''";
            $q = @mysqli_query($db, "SELECT id_siswa, id_kelas, rombel_dapodik FROM siswa WHERE " . implode(' AND ', $wh_s));
            if (!$q) return $stats;

            while ($s = mysqli_fetch_assoc($q)) {
                $stats['diperiksa']++;
                $idSiswa = (int)$s['id_siswa'];
                $rombel = trim((string)$s['rombel_dapodik']);
                if ($idSiswa <= 0 || $rombel === '') continue;

                $before = (int)($s['id_kelas'] ?? 0);
                $idKelas = dapodik_find_class_id($db, $rombel, true);

                if ($idKelas <= 0) {
                    $stats['gagal']++;
                    continue;
                }

                if ($before !== $idKelas) {
                    $sql_up = isset($cols_s['school_id'])
                        ? "UPDATE siswa SET id_kelas=? WHERE id_siswa=? AND school_id=?"
                        : "UPDATE siswa SET id_kelas=? WHERE id_siswa=?";
                    $st = @mysqli_prepare($db, $sql_up);
                    if ($st) {
                        if (isset($cols_s['school_id'])) {
                            mysqli_stmt_bind_param($st, 'iii', $idKelas, $idSiswa, $_dp_sch_id);
                        } else {
                            mysqli_stmt_bind_param($st, 'ii', $idKelas, $idSiswa);
                        }
                        if (mysqli_stmt_execute($st)) $stats['disinkronkan']++;
                        else $stats['gagal']++;
                        mysqli_stmt_close($st);
                    } else {
                        $stats['gagal']++;
                    }
                }
            }
        } catch (Throwable $e) {
        }

        return $stats;
    }
}

if (!function_exists('dapodik_find_class_id')) {
    function dapodik_find_class_id($db,$name,$auto_create=true){
        $target=dapodik_norm_text($name); if($target==='')return 0;
        $tahun=dapodik_ensure_tahun_aktif($db);
        $best=0;$bestScore=-1;
        $_dp_sch_id = function_exists('current_school_id') ? current_school_id() : 1;
        try {
            $cols_k = [];
            $qck = @mysqli_query($db, "SHOW COLUMNS FROM kelas");
            if ($qck) while ($rk = mysqli_fetch_assoc($qck)) $cols_k[$rk['Field']] = true;
            $has_sch_k = isset($cols_k['school_id']);
            $q=@mysqli_query($db,"SELECT id_kelas,nama_kelas,tingkat,id_tahun_ajaran,status FROM kelas " . ($has_sch_k ? "WHERE school_id = $_dp_sch_id " : "") . "ORDER BY (id_tahun_ajaran=".(int)$tahun.") DESC, status='Aktif' DESC, tingkat,nama_kelas");
            if($q){while($r=mysqli_fetch_assoc($q)){
                $cand=dapodik_norm_text($r['nama_kelas']);$score=-1;
                if($cand===$target)$score=100;
                elseif($cand!==''&&(str_contains($cand,$target)||str_contains($target,$cand)))$score=85;
                if($score>$bestScore){$bestScore=$score;$best=(int)$r['id_kelas'];}
            }}
            if($bestScore>=85)return $best;
            if(!$auto_create)return 0;
            $label=dapodik_class_label($name); if($label==='')return 0;
            $tingkat=0;if(preg_match('/([1-6])/', $target,$m))$tingkat=(int)$m[1]; if($tingkat<1||$tingkat>6)return 0;
            $st=@mysqli_prepare($db,"SELECT id_kelas FROM kelas WHERE " . ($has_sch_k ? "school_id = $_dp_sch_id AND " : "") . "nama_kelas=? AND id_tahun_ajaran=? LIMIT 1");
            if($st){mysqli_stmt_bind_param($st,'si',$label,$tahun);mysqli_stmt_execute($st);$rr=mysqli_stmt_get_result($st);$x=$rr?mysqli_fetch_assoc($rr):null;mysqli_stmt_close($st);if($x)return (int)$x['id_kelas'];}
            $st=$has_sch_k
                ? @mysqli_prepare($db,"INSERT INTO kelas(school_id,nama_kelas,tingkat,id_tahun_ajaran,status) VALUES($_dp_sch_id,?,?,?,'Aktif')")
                : @mysqli_prepare($db,"INSERT INTO kelas(nama_kelas,tingkat,id_tahun_ajaran,status) VALUES(?,?,?,'Aktif')");
            if(!$st)return 0; mysqli_stmt_bind_param($st,'sii',$label,$tingkat,$tahun); $ok=mysqli_stmt_execute($st); $ins=$ok?(int)mysqli_insert_id($db):0; mysqli_stmt_close($st); return $ins;
        } catch (Throwable $e) {
            return 0;
        }
    }
}

function dapodik_col_to_idx(string $ref): int {
    if (!preg_match('/^([A-Z]+)/i', $ref, $m)) return 0;
    $letters = strtoupper($m[1]);
    $idx = 0;
    $len = strlen($letters);
    for ($i = 0; $i < $len; $i++) {
        $idx = $idx * 26 + (ord($letters[$i]) - 64);
    }
    return max(0, $idx - 1);
}

function dapodik_norm_header(string $h): string {
    $h = mb_strtolower(trim($h), 'UTF-8');
    $h = preg_replace('/[^a-z0-9]+/u', '', $h);
    return (string)$h;
}

/**
 * Pemetaan kolom opsional Buku Induk dari file Excel Dapodik / Template Lengkap.
 * Aman dijalankan setelah import siswa utama; hanya mengisi kolom yang tersedia di file Excel.
 */
function dapodik_apply_buku_induk_excel(mysqli $db, string $xlsxPath): int {
    if (!class_exists('ZipArchive') || !is_file($xlsxPath)) return 0;
    if (!dapodik_ensure_columns($db)) return 0;

    $zip = new ZipArchive();
    if ($zip->open($xlsxPath) !== true) return 0;

    $shared = [];
    $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXml !== false) {
        $sx = @simplexml_load_string($sharedXml);
        if ($sx && isset($sx->si)) {
            foreach ($sx->si as $si) {
                if (isset($si->t)) {
                    $shared[] = (string)$si->t;
                } elseif (isset($si->r)) {
                    $buf = '';
                    foreach ($si->r as $r) $buf .= (string)($r->t ?? '');
                    $shared[] = $buf;
                } else {
                    $shared[] = '';
                }
            }
        }
    }

    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    if ($sheetXml === false) return 0;

    $ws = @simplexml_load_string($sheetXml);
    if (!$ws || !isset($ws->sheetData->row)) return 0;

    $rows = [];
    foreach ($ws->sheetData->row as $row) {
        $line = [];
        $fallbackCol = 0;
        foreach ($row->c as $c) {
            $attr = $c->attributes();
            $ref = (string)($attr['r'] ?? '');
            $colIdx = $ref !== '' ? dapodik_col_to_idx($ref) : $fallbackCol;
            $fallbackCol = $colIdx + 1;
            $type = (string)($attr['t'] ?? '');
            $val = '';
            if ($type === 's') {
                $sIdx = (int)($c->v ?? -1);
                $val = $shared[$sIdx] ?? '';
            } elseif ($type === 'inlineStr') {
                if (isset($c->is->t)) $val = (string)$c->is->t;
                elseif (isset($c->is->r)) {
                    foreach ($c->is->r as $rn) $val .= (string)($rn->t ?? '');
                }
            } else {
                $val = (string)($c->v ?? '');
            }
            $line[$colIdx] = trim($val);
        }
        if ($line) {
            ksort($line);
            $maxCol = max(array_keys($line));
            $arr = [];
            for ($i = 0; $i <= $maxCol; $i++) $arr[] = $line[$i] ?? '';
            $rows[] = $arr;
        }
    }
    if (count($rows) < 2) return 0;

    /* Cari baris header yang memuat Nama / NIPD / NISN */
    $headerRowIdx = -1;
    $hmap = [];
    foreach ($rows as $ri => $r) {
        if ($ri > 15) break;
        $tmpMap = [];
        foreach ($r as $ci => $cellVal) {
            $nh = dapodik_norm_header((string)$cellVal);
            if ($nh !== '' && !isset($tmpMap[$nh])) $tmpMap[$nh] = $ci;
        }
        if (isset($tmpMap['nama']) || isset($tmpMap['namalengkap']) || isset($tmpMap['namasiswa']) || isset($tmpMap['nisn']) || isset($tmpMap['nipd'])) {
            $headerRowIdx = $ri;
            $hmap = $tmpMap;
            break;
        }
    }
    if ($headerRowIdx < 0) return 0;

    $findCol = static function(array $aliases) use ($hmap): ?int {
        foreach ($aliases as $al) {
            $k = dapodik_norm_header($al);
            if ($k !== '' && isset($hmap[$k])) return (int)$hmap[$k];
        }
        return null;
    };

    $cNisn = $findCol(['nisn']);
    $cNis  = $findCol(['nipd', 'nis', 'nomorinduk']);
    $cNik  = $findCol(['nik']);
    $cNama = $findCol(['nama', 'namasiswa', 'namalengkap']);

    $siswaColAliases = [
        'nama_panggilan'          => ['namapanggilan', 'panggilan'],
        'kewarganegaraan'         => ['kewarganegaraan', 'warganegara'],
        'jml_saudara_tiri'        => ['jmlsaudaratiri', 'jumlahsaudaratiri', 'saudaratiri'],
        'jml_saudara_angkat'      => ['jmlsaudaraangkat', 'jumlahsaudaraangkat', 'saudaraangkat'],
        'bahasa_sehari'           => ['bahasaseharihari', 'bahasasehari', 'bahasakeluarga', 'bahasa'],
        'golongan_darah'          => ['golongandarah', 'goldarah'],
        'penyakit_pernah_diderita'=> ['penyakityangpernahdiderita', 'penyakitpernahdiderita', 'riwayatpenyakit'],
        'kelainan_jasmani'        => ['kelainanjasmani', 'kelainanfisik'],
        'bertempat_tinggal_pada'  => ['bertempattinggalpada', 'tinggalpada'],
        'wali_hubungan'           => ['hubungankeluargawali', 'hubunganwali', 'hubungankeluarga'],
        'no_registrasi_akta_lahir'=> ['noregistrasiaktalahir', 'noakta', 'nomoraktalahir'],
    ];
    $bookColAliases = [
        'kewarganegaraan'         => ['kewarganegaraan', 'warganegara'],
        'status_anak'             => ['statusanak', 'yatimpiatu'],
        'bahasa_keluarga'         => ['bahasaseharihari', 'bahasasehari', 'bahasakeluarga', 'bahasa'],
        'golongan_darah'          => ['golongandarah', 'goldarah'],
        'penyakit_pernah_diderita'=> ['penyakityangpernahdiderita', 'penyakitpernahdiderita'],
        'kelainan_jasmani'        => ['kelainanjasmani', 'kelainanfisik'],
        'nama_paud'               => ['namapaud', 'asalpaud', 'asaltk', 'namatk', 'asalpaudtk'],
        'alamat_asal'             => ['alamatasal', 'alamatpaud', 'alamattk', 'alamatpendidikansebelumnya'],
        'tanggal_nomor_ijazah'    => ['tanggalnomorijazah', 'nosuratijazah', 'nosuratijazahsebelumnya'],
        'nama_sekolah_asal'       => ['namasekolahasal', 'sekolahasalpindahan'],
        'dari_tingkat'            => ['daritingkat'],
        'diterima_tanggal'        => ['diterimatanggal'],
        'di_tingkat'              => ['ditingkat'],
        'jenis_bea_siswa'         => ['jenisbeasiswa', 'beasiswa', 'penerimabeasiswa'],
        'tahun_tamat'             => ['tahuntamat'],
        'melanjutkan_ke_sekolah'  => ['melanjutkankesekolah', 'melanjutkanke'],
        'catatan_penting'         => ['catatanpenting'],
    ];

    $siswaColIdx = [];
    foreach ($siswaColAliases as $dbCol => $als) {
        $ci = $findCol($als);
        if ($ci !== null) $siswaColIdx[$dbCol] = $ci;
    }
    $bookColIdx = [];
    foreach ($bookColAliases as $dbCol => $als) {
        $ci = $findCol($als);
        if ($ci !== null) $bookColIdx[$dbCol] = $ci;
    }
    if (!$siswaColIdx && !$bookColIdx) return 0;

    $hasBukuInduk = false;
    $qt = @mysqli_query($db, "SHOW TABLES LIKE 'buku_induk'");
    if ($qt && mysqli_num_rows($qt) > 0) $hasBukuInduk = true;
    $biActualCols = [];
    if ($hasBukuInduk) {
        $qb = @mysqli_query($db, "SHOW COLUMNS FROM buku_induk");
        if ($qb) while ($rb = mysqli_fetch_assoc($qb)) $biActualCols[$rb['Field']] = true;
    }

    $_dp_sch_id = function_exists('current_school_id') ? current_school_id() : 1;
    $lookup = [];
    $qs = @mysqli_query($db, "SELECT id_siswa, nisn, nis, nik, nama_siswa FROM siswa WHERE school_id = $_dp_sch_id");
    if ($qs) {
        while ($s = mysqli_fetch_assoc($qs)) {
            $sid = (int)$s['id_siswa'];
            if (!empty($s['nisn'])) $lookup['nisn:' . trim((string)$s['nisn'])] = $sid;
            if (!empty($s['nis']))  $lookup['nis:' . trim((string)$s['nis'])]   = $sid;
            if (!empty($s['nik']))  $lookup['nik:' . trim((string)$s['nik'])]   = $sid;
            $nm = mb_strtolower(trim((string)($s['nama_siswa'] ?? '')), 'UTF-8');
            if ($nm !== '') $lookup['nama:' . $nm] = $sid;
        }
    }

    $updated = 0;
    for ($ri = $headerRowIdx + 1; $ri < count($rows); $ri++) {
        $r = $rows[$ri];
        $sid = 0;
        if ($cNisn !== null && !empty($r[$cNisn])) $sid = $lookup['nisn:' . trim((string)$r[$cNisn])] ?? 0;
        if ($sid <= 0 && $cNis !== null && !empty($r[$cNis])) $sid = $lookup['nis:' . trim((string)$r[$cNis])] ?? 0;
        if ($sid <= 0 && $cNik !== null && !empty($r[$cNik])) $sid = $lookup['nik:' . trim((string)$r[$cNik])] ?? 0;
        if ($sid <= 0 && $cNama !== null && !empty($r[$cNama])) {
            $sid = $lookup['nama:' . mb_strtolower(trim((string)$r[$cNama]), 'UTF-8')] ?? 0;
        }
        if ($sid <= 0) continue;

        $sets = [];
        $types = '';
        $vals = [];
        foreach ($siswaColIdx as $col => $ci) {
            $val = trim((string)($r[$ci] ?? ''));
            if ($val === '' || $val === '-') continue;
            $sets[] = "`$col` = ?";
            $types .= 's';
            $vals[] = mb_substr($val, 0, 250, 'UTF-8');
        }
        if ($sets) {
            $sql = "UPDATE siswa SET " . implode(', ', $sets) . " WHERE id_siswa = ? AND school_id = $_dp_sch_id";
            $st = mysqli_prepare($db, $sql);
            if ($st) {
                $types .= 'i';
                $vals[] = $sid;
                mysqli_stmt_bind_param($st, $types, ...$vals);
                if (@mysqli_stmt_execute($st)) $updated++;
                mysqli_stmt_close($st);
            }
        }

        if ($hasBukuInduk && $bookColIdx) {
            $bData = [];
            foreach ($bookColIdx as $bCol => $ci) {
                if (!isset($biActualCols[$bCol])) continue;
                $val = trim((string)($r[$ci] ?? ''));
                if ($val === '' || $val === '-') continue;
                $bData[$bCol] = mb_substr($val, 0, 250, 'UTF-8');
            }
            if ($bData) {
                $existingBiId = 0;
                $stChkB = mysqli_prepare($db, "SELECT id_buku_induk FROM buku_induk WHERE school_id = $_dp_sch_id AND id_siswa = ? ORDER BY id_buku_induk DESC LIMIT 1");
                if ($stChkB) {
                    mysqli_stmt_bind_param($stChkB, 'i', $sid);
                    mysqli_stmt_execute($stChkB);
                    $resChkB = mysqli_stmt_get_result($stChkB);
                    if ($resChkB && ($rowChkB = mysqli_fetch_assoc($resChkB))) {
                        $existingBiId = (int)$rowChkB['id_buku_induk'];
                    }
                    mysqli_stmt_close($stChkB);
                }
                if ($existingBiId > 0) {
                    $upCols = implode(',', array_map(fn($c) => "`$c` = ?", array_keys($bData)));
                    $sqlB = "UPDATE buku_induk SET $upCols WHERE id_buku_induk = ?";
                    $stB  = mysqli_prepare($db, $sqlB);
                    if ($stB) {
                        $tB = str_repeat('s', count($bData)) . 'i';
                        $vB = array_merge(array_values($bData), [$existingBiId]);
                        mysqli_stmt_bind_param($stB, $tB, ...$vB);
                        @mysqli_stmt_execute($stB);
                        mysqli_stmt_close($stB);
                    }
                } else {
                    $cols = array_merge(['school_id', 'id_siswa'], array_keys($bData));
                    $ph   = implode(',', array_fill(0, count($cols), '?'));
                    $sqlB = "INSERT INTO buku_induk (`" . implode('`,`', $cols) . "`) VALUES ($ph)";
                    $stB  = mysqli_prepare($db, $sqlB);
                    if ($stB) {
                        $tB = 'ii' . str_repeat('s', count($bData));
                        $vB = array_merge([$_dp_sch_id, $sid], array_values($bData));
                        mysqli_stmt_bind_param($stB, $tB, ...$vB);
                        @mysqli_stmt_execute($stB);
                        mysqli_stmt_close($stB);
                    }
                }
            }
        }
    }
    return $updated;
}
?>