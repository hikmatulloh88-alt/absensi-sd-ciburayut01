<?php
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/guru_access.php';
if (is_file(__DIR__ . '/../../includes/ui_helper.php')) {
    require_once __DIR__ . '/../../includes/ui_helper.php';
}

function e($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$db = $koneksi ?? $conn ?? null;
if (!$db) die('Koneksi database tidak tersedia.');
$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($db) : ['nama_sekolah' => 'SDN CIBURAYUT 01'];
$nama_sekolah_cak = strtoupper(trim((string)($school_ctx['nama_sekolah'] ?? 'SDN CIBURAYUT 01'))) ?: 'SDN CIBURAYUT 01';

function q($sql){
    global $db;
    try {
        return @mysqli_query($db, $sql);
    } catch (Throwable $e) {
        return false;
    }
}
function first_col($cols, $names){
    foreach($names as $n) if(isset($cols[$n])) return $n;
    return null;
}
function table_columns($table){
    $cols=[];
    $r=q("SHOW COLUMNS FROM `".str_replace('`','',$table)."`");
    if($r) while($x=mysqli_fetch_assoc($r)) $cols[$x['Field']]=true;
    return $cols;
}

/* Deteksi tabel siswa/kelas/absensi tanpa mengikat ke satu nama tabel. */
$tables=[];
$r=q("SHOW TABLES");
if($r) while($x=mysqli_fetch_row($r)) $tables[]=$x[0];

$student_table=null; $class_table=null; $att_table=null;
foreach($tables as $t){
    $low=strtolower($t);
    if(!$student_table && preg_match('/^(siswa|students|data_siswa|student)$/',$low)) $student_table=$t;
    if(!$class_table && preg_match('/^(kelas|classes|data_kelas|rombel)$/',$low)) $class_table=$t;
    if($low==='absensi_siswa') $att_table=$t;
}
if(!$att_table){
    foreach($tables as $t){
        $low=strtolower($t);
        if(strpos($low,'guru')===false && strpos($low,'ekskul')===false && preg_match('/(absen|attendance|kehadiran)/',$low)){ $att_table=$t; break; }
    }
}

$student_rows=[];
$class_rows=[];
$att_cols=$att_table ? table_columns($att_table) : [];

if($student_table){
    $c=table_columns($student_table);
    $id=first_col($c,['id_siswa','id_student','id']);
    $name=first_col($c,['nama_siswa','nama','name','nama_lengkap']);
    $nisn=first_col($c,['nisn','nis']);
    $gender=first_col($c,['jk','jenis_kelamin','gender','lp']);
    $class=first_col($c,['id_kelas','kelas_id','rombel_id','kelas','rombel']);
    if($name){
        $select=[];
        if($id) $select[]="`$id` AS sid";
        if($name) $select[]="`$name` AS nama";
        if($nisn) $select[]="`$nisn` AS nisn";
        if($gender) $select[]="`$gender` AS jk";
        if($class) $select[]="`$class` AS kelas_ref";
        $status_col=first_col($c,['status_siswa']);
        $w = [];
        if($status_col) $w[]="`$status_col` = 'Aktif'";
        if(isset($c['school_id'])) {
            $w[] = ($school_id <= 1) ? "(`school_id` = 1 OR `school_id` IS NULL OR `school_id` = 0)" : "`school_id` = ".(int)$school_id;
        }
        $sql="SELECT ".implode(',',$select)." FROM `$student_table`".($w ? " WHERE ".implode(' AND ', $w) : "");
        $sql .= $class ? " ORDER BY `$class` ASC, `$name` ASC" : " ORDER BY `$name` ASC";
        if($rr=q($sql)) while($row=mysqli_fetch_assoc($rr)) $student_rows[]=$row;
    }
}

/* Wali Kelas murni tetap fokus pada kelas perwaliannya; Guru Ekskul / Pembina & Guru non-wali diberi akses semua kelas aktif */
$guru_allowed_ids = null;
if (guru_access_aktif()) {
    $wali_ids = guru_kelas_ids($db);
    $id_guru_login = guru_id_login();
    $is_pembina_ekskul = false;
    if ($id_guru_login > 0) {
        try {
            $chk_ek = q("SHOW TABLES LIKE 'ekstrakurikuler'");
            if ($chk_ek && mysqli_num_rows($chk_ek) > 0) {
                $st_pk = @mysqli_prepare($db, "SELECT 1 FROM ekstrakurikuler WHERE id_guru_pembina = ? AND status = 'Aktif' LIMIT 1");
                if ($st_pk) {
                    mysqli_stmt_bind_param($st_pk, 'i', $id_guru_login);
                    mysqli_stmt_execute($st_pk);
                    $rs_pk = mysqli_stmt_get_result($st_pk);
                    if ($rs_pk && mysqli_num_rows($rs_pk) > 0) {
                        $is_pembina_ekskul = true;
                    }
                    mysqli_stmt_close($st_pk);
                }
            }
        } catch (Throwable $ignored) {}
    }
    if ($wali_ids && !$is_pembina_ekskul) {
        $guru_allowed_ids = $wali_ids;
    }
}

$class_has_school = false;
if($class_table){
    $c=table_columns($class_table);
    $class_has_school = isset($c['school_id']);
    $id=first_col($c,['id_kelas','id_class','id']);
    $name=first_col($c,['nama_kelas','kelas','nama','name','rombel']);
    if($name){
        $select=[];
        if($id) $select[]="`$id` AS cid";
        $select[]="`$name` AS nama_kelas";
        $class_sql="SELECT ".implode(',',$select)." FROM `$class_table`";
        $cw = [];
        if(isset($c['status'])) $cw[]="`status` = 'Aktif'";
        if($class_has_school) {
            $cw[] = ($school_id <= 1) ? "(`school_id` = 1 OR `school_id` IS NULL OR `school_id` = 0)" : "`school_id` = ".(int)$school_id;
        }
        if ($guru_allowed_ids !== null && $id) {
            $cw[] = "`$id` IN (".implode(',',array_map('intval',$guru_allowed_ids)).")";
        }
        if ($cw) $class_sql .= " WHERE ".implode(' AND ', $cw);
        $class_sql .= isset($c['tingkat']) ? " ORDER BY `tingkat` ASC, `$name` ASC" : " ORDER BY `$name` ASC";
        if($rr=q($class_sql)) while($row=mysqli_fetch_assoc($rr)) $class_rows[]=$row;
    }
}

$selected_class=trim($_GET['kelas'] ?? '');
if ($guru_allowed_ids !== null) {
    if ($selected_class !== '' && !in_array((int)$selected_class, $guru_allowed_ids, true)) {
        http_response_code(403);
        exit('Akses ditolak: akun Guru hanya dapat mengakses kelas yang menjadi tanggung jawabnya.');
    }
    if ($selected_class === '') {
        $selected_class = (string)$guru_allowed_ids[0];
    }
}
$month=(int)($_GET['bulan'] ?? date('n'));
$year=(int)($_GET['tahun'] ?? date('Y'));
if($month<1 || $month>12) $month=date('n');
if($year<2020 || $year>2100) $year=date('Y');

$days=cal_days_in_month(CAL_GREGORIAN,$month,$year);
$month_names=[1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];

/* Filter siswa berdasarkan kelas bila data kelas tersedia. */
$visible=$student_rows;
if($selected_class!==''){
    $visible=array_values(array_filter($student_rows,function($s)use($selected_class,$class_rows){
        if((string)($s['kelas_ref']??'')===$selected_class) return true;
        foreach($class_rows as $c) if((string)($c['cid']??'')===$selected_class && strcasecmp(trim((string)($c['nama_kelas']??'')),trim((string)($s['kelas_ref']??'')))===0) return true;
        return strcasecmp(trim((string)($s['kelas_ref']??'')),trim($selected_class))===0;
    }));
}

$visible_ids = [];
foreach($visible as $sv){ if(isset($sv['sid'])) $visible_ids[(string)$sv['sid']] = true; }

$selected_class_label = 'Semua Kelas';
$wali_kelas = '—';
$nip = '—';
if($selected_class !== '' && $class_table){
    foreach($class_rows as $cr){
        if((string)($cr['cid']??'') === $selected_class || strcasecmp(trim((string)($cr['nama_kelas']??'')), $selected_class) === 0){
            $selected_class_label = trim((string)($cr['nama_kelas'] ?? $selected_class));
            break;
        }
    }
    $qw_sql = "SELECT g.nama AS wali_nama, g.nip AS wali_nip FROM `$class_table` c LEFT JOIN guru g ON g.id_guru = c.id_wali_kelas WHERE ";
    $qw_sql .= ctype_digit($selected_class) ? "c.id_kelas = " . (int)$selected_class : "c.nama_kelas = '" . mysqli_real_escape_string($db, $selected_class) . "'";
    if ($class_has_school) {
        $qw_sql .= ($school_id <= 1) ? " AND (c.school_id = 1 OR c.school_id IS NULL OR c.school_id = 0)" : " AND c.school_id = " . (int)$school_id;
    }
    if ($qw = q($qw_sql . " LIMIT 1")) {
        if ($wr = mysqli_fetch_assoc($qw)) {
            if (!empty($wr['wali_nama'])) $wali_kelas = trim((string)$wr['wali_nama']);
            if (!empty($wr['wali_nip'])) $nip = trim((string)$wr['wali_nip']);
        }
    }
}

/* Data absensi diambil jika tabel dan kolom umum tersedia. */
$attendance=[];
if($att_table){
    $date_col=first_col($att_cols,['tanggal','date','tgl']);
    $student_col=first_col($att_cols,['id_siswa','student_id','siswa_id']);
    $status_col=first_col($att_cols,['status','kehadiran','keterangan','absen']);
    if($date_col && $student_col && $status_col){
        $start=sprintf('%04d-%02d-01',$year,$month);
        $end=sprintf('%04d-%02d-%02d',$year,$month,$days);
        $sch_att = isset($att_cols['school_id'])
            ? (($school_id <= 1) ? " AND (`school_id` = 1 OR `school_id` IS NULL OR `school_id` = 0)" : " AND `school_id` = ".(int)$school_id)
            : "";
        $sql="SELECT `$student_col` sid, `$date_col` tanggal, `$status_col` status FROM `$att_table` WHERE `$date_col` BETWEEN '$start' AND '$end'".$sch_att;
        if($rr=q($sql)) while($a=mysqli_fetch_assoc($rr)){
            $sidKey = (string)$a['sid'];
            if(!isset($visible_ids[$sidKey])) continue;
            $d=date('j',strtotime($a['tanggal']));
            $attendance[$sidKey][$d]=$a['status'];
        }
    }
}
$tot_h = 0; $tot_s = 0; $tot_i = 0; $tot_a = 0;
if (isset($attendance) && is_array($attendance)) {
    foreach ($attendance as $s => $dates) {
        foreach ($dates as $d => $status) {
            $stLow = strtolower(trim((string)$status));
            if ($stLow === 'hadir' || $stLow === 'h') $tot_h++;
            elseif ($stLow === 'sakit' || $stLow === 's') $tot_s++;
            elseif ($stLow === 'izin' || $stLow === 'i') $tot_i++;
            elseif ($stLow === 'alpa' || $stLow === 'alpha' || $stLow === 'a') $tot_a++;
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Cetak Absensi Siswa per Kelas</title>
<link rel="icon" type="image/png" href="/absensi_sd/assets/img/logo_sicibu_icon.png">
<link rel="stylesheet" href="/absensi_sd/assets/css/cetak.css">
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7fb;color:#12213b;font:14px Arial,sans-serif}
.wrap{max-width:1400px;margin:24px auto;padding:0 18px}.head{display:flex;justify-content:space-between;gap:15px;align-items:center;margin-bottom:18px}
h1{margin:0;font-size:25px}.sub{color:#60738c;margin-top:6px}.card{background:#fff;border:1px solid #dce5ef;border-radius:14px;padding:18px;box-shadow:0 8px 25px rgba(20,45,75,.06)}
.filters{display:flex;flex-wrap:wrap;gap:10px;align-items:end}.field{display:flex;flex-direction:column;gap:5px}.field label{font-weight:700;font-size:12px}
select,input{height:40px;border:1px solid #cbd8e6;border-radius:8px;padding:0 10px;background:#fff}
.btn{height:40px;border:0;border-radius:8px;padding:0 15px;background:#146fe8;color:#fff;font-weight:700;cursor:pointer}.btn.secondary{background:#e9eff6;color:#16304d}
.table-wrap{overflow:auto;margin-top:18px}.print-title{display:none}
table{border-collapse:collapse;width:100%;min-width:900px;background:#fff}th,td{border:1px solid #8fa1b5;padding:5px 4px;text-align:center;font-size:11px}th{background:#e9f1f8;font-weight:700}td.name{text-align:left;min-width:190px;padding-left:6px}td.status{font-weight:700;width:18px}.note{margin-top:12px;color:#60738c;font-size:12px}
.print-footer{margin-top:12px;padding-top:8px;border-top:1px solid #94a3b8;font-size:9pt;line-height:1.45;display:flex;justify-content:space-between;flex-wrap:wrap;gap:12px;break-inside:avoid}
@media print{
 @page{size:A4 landscape;margin:9mm 10mm}
 html,body{background:#fff!important;color:#000!important;margin:0!important;padding:0!important}
 .wrap{max-width:none!important;margin:0!important;padding:0!important}.no-print,.head,.filters,.btn,.submit-btn,.kembali,.note{display:none!important}
 .card{border:0!important;box-shadow:none!important;background:#fff!important;padding:0!important;margin:0!important}
 .table-wrap{overflow:visible!important;margin-top:6px!important}
 .print-title{display:block!important;text-align:center;margin:0 0 8px!important;padding-bottom:6px;border-bottom:2px solid #000}
 .print-title h2{margin:0;font-size:14pt!important}.print-title p{margin:2px 0;font-size:9.5pt!important}
 table{min-width:0!important;width:100%!important;border-collapse:collapse!important}
 thead{display:table-header-group!important}
 tr{break-inside:avoid!important;page-break-inside:avoid!important}
 th,td{border:1px solid #000!important;font-size:7.5pt!important;padding:2.5px 2px!important;color:#000!important;background:#fff!important}
 th{background:#f1f5f9!important;font-weight:700!important}
 td.name{text-align:left!important;min-width:0!important;padding:2.5px 4px!important;white-space:nowrap}
}


</style>
</head>
<body>
<div class="wrap">
<div class="head no-print">
 <div><h1>🖨️ Cetak Absensi Siswa per Kelas</h1><div class="sub">Cetak daftar hadir bulanan berdasarkan kelas/rombel.</div></div>
 <button class="btn" type="button" id="btnPrintAbsen">🖨️ Cetak Sekarang</button>
</div>
<div class="card no-print">
<form method="get" class="filters" id="filterAbsenForm">
 <input type="hidden" name="autoprint" id="autoprintFlag" value="0">
 <div class="field"><label>Kelas / Rombel</label>
 <select name="kelas" id="selKelas" onchange="this.form.submit()"><option value="">Semua Kelas</option>
 <?php foreach($class_rows as $c):
  $cidVal = (string)($c['cid'] ?? $c['nama_kelas']);
  $cLabel = function_exists('sicibu_format_kelas') ? sicibu_format_kelas((string)$c['nama_kelas']) : (string)$c['nama_kelas'];
 ?><option value="<?=e($cidVal)?>" <?=((string)$selected_class===$cidVal?'selected':'')?>><?=e($cLabel)?></option><?php endforeach; ?>
 </select></div>
 <div class="field"><label>Bulan</label><select name="bulan" id="selBulan" onchange="this.form.submit()"><?php foreach($month_names as $n=>$v): ?><option value="<?=$n?>" <?=$month===$n?'selected':''?>><?=e($v)?></option><?php endforeach; ?></select></div>
 <div class="field"><label>Tahun</label><input type="number" name="tahun" id="inpTahun" value="<?=$year?>" min="2020" max="2100"></div>
 <button class="btn" type="submit">Tampilkan</button>
 <a class="btn secondary" href="pusat_cetak.php" style="text-decoration:none;display:inline-flex;align-items:center">Kembali</a>
</form>
</div>

<div class="card" style="margin-top:18px">
<div class="no-print" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;font-size:13px;color:#334155">
  <div>Menampilkan: <strong><?=e($selected_class !== '' && function_exists('sicibu_format_kelas') ? sicibu_format_kelas($selected_class_label) : $selected_class_label)?></strong> · <?=count($visible)?> siswa</div>
  <div>Periode: <strong><?=e($month_names[$month])?> <?=$year?></strong></div>
</div>
<div class="print-title">
 <h2>DAFTAR HADIR SISWA</h2>
 <p><?=e($nama_sekolah_cak)?></p>
 <p><?=e($month_names[$month])?> <?=$year?> — <?=e($selected_class !== '' && function_exists('sicibu_format_kelas') ? sicibu_format_kelas($selected_class_label) : $selected_class_label)?></p>
</div>
<div class="table-wrap">
<table>
<thead><tr><th rowspan="2" style="width:24px">NO</th><th rowspan="2" style="width:74px">NISN / NIS</th><th rowspan="2">NAMA SISWA</th><th rowspan="2" style="width:24px">L/P</th><th colspan="<?=$days?>"><?=e($month_names[$month])?> <?=$year?></th></tr>
<tr><?php for($d=1;$d<=$days;$d++): ?><th style="width:18px"><?=$d?></th><?php endfor; ?></tr></thead>
<tbody>
<?php $no=1; foreach($visible as $s): $sid=(string)($s['sid']??''); ?>
<tr><td><?=$no++?></td><td><?=e($s['nisn']??'')?></td><td class="name"><?=e($s['nama']??'')?></td><td><?=e($s['jk']??'')?></td>
<?php for($d=1;$d<=$days;$d++): $rawSt=strtolower(trim((string)($attendance[$sid][$d]??''))); $v=($rawSt==='hadir'||$rawSt==='h')?'H':(($rawSt==='sakit'||$rawSt==='s')?'S':(($rawSt==='izin'||$rawSt==='i')?'I':(($rawSt==='alpa'||$rawSt==='alpha'||$rawSt==='a')?'A':($attendance[$sid][$d]??'')))); ?><td class="status"><?=e($v)?></td><?php endfor; ?>
</tr>
<?php endforeach; ?>
<?php if(!$visible): ?><tr><td colspan="<?=$days+4?>">Belum ada data siswa untuk pilihan kelas tersebut.</td></tr><?php endif; ?>
</tbody>
</table>
</div>
<div class="print-footer">
  <div><strong>Keterangan</strong>: H = Hadir (<?= $tot_h ?>) &nbsp;|&nbsp; S = Sakit (<?= $tot_s ?>) &nbsp;|&nbsp; I = Izin (<?= $tot_i ?>) &nbsp;|&nbsp; A = Alpa (<?= $tot_a ?>)</div>
  <div><strong>Guru Wali</strong>: <?= e($wali_kelas) ?> &nbsp;|&nbsp; <strong>NIP</strong>: <?= e($nip) ?></div>
</div>
<div class="note">Status absensi mengikuti data yang tersimpan pada sistem (H = Hadir, S = Sakit, I = Izin, A = Alpa).</div>
</div>
</div>
<script>
(function () {
    var form = document.getElementById('filterAbsenForm');
    var btnPrint = document.getElementById('btnPrintAbsen');
    var selK = document.getElementById('selKelas');
    var selB = document.getElementById('selBulan');
    var inpT = document.getElementById('inpTahun');
    var autoInp = document.getElementById('autoprintFlag');
    var loadedK = <?= json_encode((string)$selected_class) ?>;
    var loadedB = <?= json_encode((string)$month) ?>;
    var loadedT = <?= json_encode((string)$year) ?>;

    if (btnPrint && form) {
        btnPrint.addEventListener('click', function () {
            var curK = selK ? selK.value : loadedK;
            var curB = selB ? selB.value : loadedB;
            var curT = inpT ? inpT.value : loadedT;
            if (curK !== loadedK || curB !== loadedB || curT !== loadedT) {
                if (autoInp) autoInp.value = '1';
                form.submit();
            } else {
                window.print();
            }
        });
    }
    <?php if (($_GET['autoprint'] ?? '') === '1'): ?>
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 180);
    });
    <?php endif; ?>
})();
</script>
</body>
</html>