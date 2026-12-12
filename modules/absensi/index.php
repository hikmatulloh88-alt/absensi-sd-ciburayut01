<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../config/whatsapp.php";
require_once "../../config/guru_access.php";


$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU'];
$menu_aktif = 'absensi_siswa';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Absensi Siswa';

function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}

$cols=[];
try {
    $qcols=@mysqli_query($koneksi,"SHOW COLUMNS FROM absensi_siswa");
    if($qcols){while($c=mysqli_fetch_assoc($qcols))$cols[]=$c['Field'];}
} catch (Throwable $e) {
}
$has=function($f)use(&$cols){return in_array($f,$cols,true);};

$today=date('Y-m-d');
$tanggal=$_REQUEST['tanggal']??$today;
if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$tanggal))$tanggal=$today;

$id_kelas=(int)($_REQUEST['id_kelas']??0);
$id_tahun=(int)($_REQUEST['id_tahun_ajaran']??0);
if($id_tahun<=0){$ta_ctx=ta_aktif($koneksi);$id_tahun=(int)($ta_ctx['id_tahun_ajaran']??0);}

$pesan='';$tipe='';

/* TANDAI ALPA OTOMATIS: siswa aktif yang belum punya absensi pada tanggal terpilih. */
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='tandai_alpa'){
    $tgl=(string)($_POST['tanggal']??$today);
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$tgl))$tgl=$today;
    $th=(int)($_POST['id_tahun_ajaran']??0);
    $ditandai=0;$terkirim=0;$tanpa_nomor=0;$gagal_wa=0;
    try{
        $snap_ta_str = ''; $snap_sem_num = 1;
        if($th>0){
            $qts=@mysqli_prepare($koneksi,"SELECT tahun_ajaran, semester FROM tahun_ajaran WHERE id_tahun_ajaran=? LIMIT 1");
            if($qts){mysqli_stmt_bind_param($qts,'i',$th);mysqli_stmt_execute($qts);$rts=mysqli_stmt_get_result($qts);if($rts&&($rw=mysqli_fetch_assoc($rts))){$snap_ta_str=(string)$rw['tahun_ajaran'];$snap_sem_num=stripos((string)$rw['semester'],'genap')!==false?2:1;}mysqli_stmt_close($qts);}
        }
        $kls_tkt_map=[]; $qkt=@mysqli_query($koneksi,"SELECT id_kelas, tingkat FROM kelas WHERE school_id=$school_id"); if($qkt)while($rk=mysqli_fetch_assoc($qkt))$kls_tkt_map[(int)$rk['id_kelas']]=(int)$rk['tingkat'];
        $kelas_target=(int)($_POST['id_kelas']??0);
        guru_wajib_kelas($koneksi, $kelas_target);
        $where="s.status_siswa='Aktif' AND s.school_id=$school_id";
        if($kelas_target>0)$where.=" AND s.id_kelas=".$kelas_target;
        $students=[];
        $qs=@mysqli_query($koneksi,"SELECT s.id_siswa, s.id_kelas FROM siswa s WHERE $where ORDER BY s.id_siswa");
        if($qs)while($r=mysqli_fetch_assoc($qs))$students[]=$r;
        mysqli_begin_transaction($koneksi);
        foreach($students as $stu){
            $sid=(int)$stu['id_siswa'];
            $kelas=(int)($stu['id_kelas']??0);
            if($kelas<=0)continue;
            $exists=false;
            $sql="SELECT id_absensi FROM absensi_siswa WHERE id_siswa=? AND tanggal=?"; $types='is'; $vals=[$sid,$tgl];
            if($has('school_id')){$sql.=" AND school_id=?";$types.='i';$vals[]=$school_id;}
            if($has('id_tahun_ajaran')){$sql.=" AND id_tahun_ajaran=?";$types.='i';$vals[]=$th;}
            $q=mysqli_prepare($koneksi,$sql);
            if($q){mysqli_stmt_bind_param($q,$types,...$vals);mysqli_stmt_execute($q);$rr=mysqli_stmt_get_result($q);$exists=(bool)($rr&&mysqli_fetch_assoc($rr));mysqli_stmt_close($q);}
            if($exists)continue;
            $fields=['id_siswa','tanggal','status'];$vals2=[$sid,$tgl,'Alpa'];$types2='iss';
            if($has('school_id')){$fields[]='school_id';$vals2[]=$school_id;$types2.='i';}
            if($has('id_kelas')){$fields[]='id_kelas';$vals2[]=$kelas;$types2.='i';}
            if($has('id_tahun_ajaran')){$fields[]='id_tahun_ajaran';$vals2[]=$th;$types2.='i';}
            if($has('tahun_ajaran') && $snap_ta_str!==''){$fields[]='tahun_ajaran';$vals2[]=$snap_ta_str;$types2.='s';}
            if($has('tingkat_kelas') && !empty($kls_tkt_map[$kelas])){$fields[]='tingkat_kelas';$vals2[]=$kls_tkt_map[$kelas];$types2.='i';}
            if($has('semester') && $th>0){$fields[]='semester';$vals2[]=$snap_sem_num;$types2.='i';}
            if($has('keterangan')){$fields[]='keterangan';$vals2[]='Alpa otomatis - belum ada absensi';$types2.='s';}
            $marks=implode(',',array_fill(0,count($fields),'?'));$ins=mysqli_prepare($koneksi,"INSERT INTO absensi_siswa (`".implode('`,`',$fields)."`) VALUES ($marks)");
            if($ins){mysqli_stmt_bind_param($ins,$types2,...$vals2);if(mysqli_stmt_execute($ins)){
                $ditandai++;$wa=wa_kirim_notifikasi_alpa($koneksi,$sid,$tgl);
                if($wa['status']==='Terkirim')$terkirim++;elseif($wa['status']==='Tanpa Nomor')$tanpa_nomor++;elseif($wa['status']==='Gagal')$gagal_wa++;
            } mysqli_stmt_close($ins);}
        }
        mysqli_commit($koneksi);
        $pesan="Alpa otomatis: $ditandai siswa ditandai.";
        if($ditandai>0)$pesan.=" WA terkirim: $terkirim; tanpa nomor: $tanpa_nomor; gagal: $gagal_wa.";
        $tipe=$gagal_wa?'error':'success';
    }catch(Throwable $e){
        @mysqli_rollback($koneksi);
        error_log('[absensi/index tandai_alpa] '.$e->getMessage());
        $pesan='Gagal menandai Alpa otomatis. Silakan coba kembali.';
        $tipe='error';
    }
}

/* SIMPAN */
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='simpan'){
    $tgl=(string)($_POST['tanggal']??$today);
    if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$tgl))$tgl=$today;
    $th=(int)($_POST['id_tahun_ajaran']??0);
    $statusRows=[];

    foreach($_POST as $key=>$value){
        if(strpos($key,'status_')===0){
            $sid=(int)substr($key,7);
            if($sid>0)$statusRows[$sid]=trim((string)$value);
        }
    }

    if(!$has('id_siswa')||!$has('tanggal')||!$has('status')){
        $pesan='Kolom wajib pada tabel absensi_siswa belum lengkap.';
        $tipe='error';
    }elseif(!$statusRows){
        $pesan='Tidak ada data siswa yang dikirim.';
        $tipe='error';
    }else{
        $berhasil=0;$gagal=[];
        try{
            $snap_ta_str = ''; $snap_sem_num = 1;
            if($th>0){
                $qts=@mysqli_prepare($koneksi,"SELECT tahun_ajaran, semester FROM tahun_ajaran WHERE id_tahun_ajaran=? LIMIT 1");
                if($qts){mysqli_stmt_bind_param($qts,'i',$th);mysqli_stmt_execute($qts);$rts=mysqli_stmt_get_result($qts);if($rts&&($rw=mysqli_fetch_assoc($rts))){$snap_ta_str=(string)$rw['tahun_ajaran'];$snap_sem_num=stripos((string)$rw['semester'],'genap')!==false?2:1;}mysqli_stmt_close($qts);}
            }
            $kls_tkt_map=[]; $qkt=@mysqli_query($koneksi,"SELECT id_kelas, tingkat FROM kelas WHERE school_id=$school_id"); if($qkt)while($rk=mysqli_fetch_assoc($qkt))$kls_tkt_map[(int)$rk['id_kelas']]=(int)$rk['tingkat'];
            mysqli_begin_transaction($koneksi);
            foreach($statusRows as $sid=>$status){
                if(!in_array($status,['Hadir','Sakit','Izin','Alpa'],true)){
                    $gagal[]="ID $sid: status tidak valid";
                    continue;
                }

                guru_wajib_siswa($koneksi, $sid);
                $keterangan=mb_substr(trim((string)($_POST['keterangan_'.$sid]??'')),0,255);

                $cek_s=mysqli_prepare($koneksi,"SELECT id_kelas FROM siswa WHERE id_siswa=? AND school_id=? LIMIT 1");
                $kelas_siswa=null;
                if($cek_s){
                    mysqli_stmt_bind_param($cek_s,"ii",$sid,$school_id);
                    mysqli_stmt_execute($cek_s);
                    $rs=mysqli_stmt_get_result($cek_s);
                    $row=$rs?mysqli_fetch_assoc($rs):null;
                    $kelas_siswa=isset($row['id_kelas'])?(int)$row['id_kelas']:null;
                    mysqli_stmt_close($cek_s);
                }
                if($row===null){
                    $gagal[]="ID $sid: siswa bukan milik sekolah aktif";
                    continue;
                }

                if($has('id_kelas') && (!$kelas_siswa || $kelas_siswa<=0)){
                    $gagal[]="ID $sid: kelas belum dipilih";
                    continue;
                }

                $old=null;
                $sqlc="SELECT * FROM absensi_siswa WHERE id_siswa=? AND tanggal=?";
                $tc="is";$vc=[$sid,$tgl];
                if($has('school_id')){
                    $sqlc.=" AND school_id=?";
                    $tc.="i";$vc[]=$school_id;
                }
                if($has('id_tahun_ajaran')){
                    $sqlc.=" AND id_tahun_ajaran=?";
                    $tc.="i";$vc[]=$th;
                }
                $sc=mysqli_prepare($koneksi,$sqlc);
                if($sc){
                    mysqli_stmt_bind_param($sc,$tc,...$vc);
                    mysqli_stmt_execute($sc);
                    $rc=mysqli_stmt_get_result($sc);
                    $old=$rc?mysqli_fetch_assoc($rc):null;
                    mysqli_stmt_close($sc);
                }

                if($old){
                    $primary=isset($old['id_absensi_siswa'])?'id_absensi_siswa':(isset($old['id_absensi'])?'id_absensi':(isset($old['id'])?'id':''));
                    if($primary===''){
                        $gagal[]="ID $sid: primary key absensi tidak dikenali";
                        continue;
                    }

                    $set=["`status`=?"];$vals=[$status];$types="s";
                    if($has('id_kelas')){$set[]="`id_kelas`=?";$vals[]=$kelas_siswa;$types.="i";}
                    if($has('tahun_ajaran') && $snap_ta_str!==''){$set[]="`tahun_ajaran`=?";$vals[]=$snap_ta_str;$types.="s";}
                    if($has('tingkat_kelas') && $kelas_siswa && !empty($kls_tkt_map[$kelas_siswa])){$set[]="`tingkat_kelas`=?";$vals[]=$kls_tkt_map[$kelas_siswa];$types.="i";}
                    if($has('semester') && $th>0){$set[]="`semester`=?";$vals[]=$snap_sem_num;$types.="i";}
                    if($has('keterangan')){$set[]="`keterangan`=?";$vals[]=$keterangan===''?null:$keterangan;$types.="s";}
                    $vals[]=(int)$old[$primary];$types.="i";

                    $u=mysqli_prepare($koneksi,"UPDATE absensi_siswa SET ".implode(',',$set)." WHERE `$primary`=?");
                    if($u){
                        mysqli_stmt_bind_param($u,$types,...$vals);
                        if(mysqli_stmt_execute($u)){ $berhasil++; if($status==='Alpa') wa_kirim_notifikasi_alpa($koneksi,$sid,$tgl); }
                        else { error_log('[absensi/index update] '.mysqli_stmt_error($u)); $gagal[]="ID $sid: gagal menyimpan"; }
                        mysqli_stmt_close($u);
                    }else{ error_log('[absensi/index prep update] '.mysqli_error($koneksi)); $gagal[]="ID $sid: gagal menyiapkan query"; }

                }else{
                    $fields=['id_siswa','tanggal','status'];
                    $vals=[$sid,$tgl,$status];
                    $types="iss";
                    if($has('school_id')){$fields[]='school_id';$vals[]=$school_id;$types.="i";}
                    if($has('id_kelas')){$fields[]='id_kelas';$vals[]=$kelas_siswa;$types.="i";}
                    if($has('id_tahun_ajaran')){$fields[]='id_tahun_ajaran';$vals[]=$th;$types.="i";}
                    if($has('tahun_ajaran') && $snap_ta_str!==''){$fields[]='tahun_ajaran';$vals[]=$snap_ta_str;$types.="s";}
                    if($has('tingkat_kelas') && $kelas_siswa && !empty($kls_tkt_map[$kelas_siswa])){$fields[]='tingkat_kelas';$vals[]=$kls_tkt_map[$kelas_siswa];$types.="i";}
                    if($has('semester') && $th>0){$fields[]='semester';$vals[]=$snap_sem_num;$types.="i";}
                    if($has('keterangan')){$fields[]='keterangan';$vals[]=$keterangan===''?null:$keterangan;$types.="s";}

                    $marks=implode(',',array_fill(0,count($fields),'?'));
                    $f='`'.implode('`,`',$fields).'`';
                    $i=mysqli_prepare($koneksi,"INSERT INTO absensi_siswa ($f) VALUES ($marks)");

                    if($i){
                        mysqli_stmt_bind_param($i,$types,...$vals);
                        if(mysqli_stmt_execute($i)){ $berhasil++; if($status==='Alpa') wa_kirim_notifikasi_alpa($koneksi,$sid,$tgl); }
                        else { error_log('[absensi/index insert] '.mysqli_stmt_error($i)); $gagal[]="ID $sid: gagal menyimpan"; }
                        mysqli_stmt_close($i);
                    }else{ error_log('[absensi/index prep insert] '.mysqli_error($koneksi)); $gagal[]="ID $sid: gagal menyiapkan query"; }
                }
            }
            mysqli_commit($koneksi);

            if($berhasil>0){
                $pesan="Absensi berhasil disimpan untuk $berhasil siswa.";
                if($gagal)$pesan.=" Ada ".count($gagal)." data yang belum tersimpan.";
                $tipe=$gagal?'error':'success';
            }else{
                $pesan='Belum ada absensi yang tersimpan. Pastikan setiap siswa sudah memiliki kelas.';
                $tipe='error';
            }
        }catch(Throwable $e){
            @mysqli_rollback($koneksi);
            error_log('[absensi/index simpan tx] '.$e->getMessage());
            $pesan='Terjadi kendala saat menyimpan absensi siswa. Silakan coba kembali.';
            $tipe='error';
        }
    }
}

/* TAHUN AJARAN */
$tahun=[];
if($has('id_tahun_ajaran')){
    try {
        $q=@mysqli_query($koneksi,"SELECT id_tahun_ajaran,tahun_ajaran,semester,aktif FROM tahun_ajaran ORDER BY aktif DESC,id_tahun_ajaran DESC");
        if($q)while($r=mysqli_fetch_assoc($q))$tahun[]=$r;
    } catch (Throwable $e) {
    }
    if(!$id_tahun && $tahun)$id_tahun=(int)$tahun[0]['id_tahun_ajaran'];
}

/* KELAS */
$kelas=[];
try {
    $q=@mysqli_query($koneksi,"SELECT id_kelas,nama_kelas,tingkat FROM kelas WHERE school_id=$school_id".guru_scope_sql($koneksi,'kelas','id_kelas')." ORDER BY tingkat,nama_kelas");
    if($q)while($r=mysqli_fetch_assoc($q))$kelas[]=$r;
} catch (Throwable $e) {
}

/* SISWA */
$where="s.status_siswa='Aktif' AND s.school_id=$school_id";
$where .= guru_scope_sql($koneksi,'s','id_kelas');
if($id_kelas>0){ guru_wajib_kelas($koneksi,$id_kelas); $where.=" AND s.id_kelas=".$id_kelas; }

$siswa=[];
try {
    $q=@mysqli_query($koneksi,"SELECT s.id_siswa,s.nis,s.nisn,s.nama_siswa,s.id_kelas,k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id_kelas=s.id_kelas WHERE $where ORDER BY k.tingkat,k.nama_kelas,s.nama_siswa");
    if($q)while($r=mysqli_fetch_assoc($q))$siswa[]=$r;
} catch (Throwable $e) {
}

/* ABSENSI HARI INI */
$absensi=[];
if($has('id_siswa')&&$has('tanggal')&&$has('status')){
    $sql="SELECT id_siswa,status".($has('keterangan')?",keterangan":"")." FROM absensi_siswa WHERE tanggal=?";
    $vals=[$tanggal];$types="s";
    if($has('school_id')){$sql.=" AND school_id=?";$vals[]=$school_id;$types.="i";}
    if($has('id_tahun_ajaran')&&$id_tahun>0){$sql.=" AND id_tahun_ajaran=?";$vals[]=$id_tahun;$types.="i";}
    try {
        $a=@mysqli_prepare($koneksi,$sql);
        if($a){
            mysqli_stmt_bind_param($a,$types,...$vals);mysqli_stmt_execute($a);
            $r=mysqli_stmt_get_result($a);
            if($r)while($x=mysqli_fetch_assoc($r))$absensi[(int)$x['id_siswa']]=$x;
            mysqli_stmt_close($a);
        }
    } catch (Throwable $e) {
    }
}

$stats=['Hadir'=>0,'Sakit'=>0,'Izin'=>0,'Alpa'=>0];
foreach($absensi as $a){
    $s=strtolower(trim($a['status']??''));
    if($s==='hadir')$stats['Hadir']++;
    elseif($s==='sakit')$stats['Sakit']++;
    elseif($s==='izin')$stats['Izin']++;
    elseif($s==='alpa'||$s==='alpha')$stats['Alpa']++;
}

$manual_default_open = ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['tanggal']) || isset($_GET['id_kelas']) || isset($_GET['id_tahun_ajaran']));
require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.abs-wrap { max-width: 1320px; margin: 0 auto; }
.abs-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 14px; margin-bottom: 18px; }
.abs-head h1 { margin: 0 0 4px; font-size: 26px; font-weight: 800; }
.abs-head p { margin: 0; font-size: 13.5px; }
.abs-toggle-btn {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 11px 22px; border-radius: 999px; border: 1.5px solid var(--play-accent, #2563eb);
  background: var(--play-cta, linear-gradient(135deg, #2563eb, #0ea5e9));
  color: #ffffff !important; font-weight: 700; font-size: 13.5px; cursor: pointer;
  box-shadow: 0 8px 20px rgba(37, 99, 235, 0.25);
  transition: transform 0.2s cubic-bezier(0.34, 1.56, 0.64, 1);
}
.abs-toggle-btn:hover { transform: translateY(-2px); }
.abs-card { padding: 20px 22px; margin-bottom: 18px; }
.abs-scan-box { padding: 22px; margin-bottom: 18px; text-align: center; }
.abs-scan-box.hide { display: none; }
.abs-scan-box h3 { margin: 0 0 12px; font-size: 17px; font-weight: 800; }
#readerBox { max-width: 360px; margin: 0 auto; border-radius: 16px; overflow: hidden; }
.abs-scan-status {
  margin-top: 14px; padding: 11px 16px; border-radius: 14px; font-size: 13.5px; font-weight: 600;
  background: var(--play-accent-soft, #dbeafe); color: var(--play-text, #1e293b);
}
.abs-scan-status.ok { background: rgba(16, 185, 129, 0.18); color: #047857; border: 1px solid rgba(16, 185, 129, 0.35); }
.abs-scan-status.err { background: rgba(244, 63, 94, 0.16); color: #be123c; border: 1px solid rgba(244, 63, 94, 0.35); }
.manual-input { display: none; }
.manual-input.show { display: block; }
.abs-filter-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
.abs-field label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin-bottom: 6px; }
.abs-field .fc { width: 100%; height: 42px; padding: 0 12px; box-sizing: border-box; font-size: 13.5px; }
.abs-filter-actions { margin-top: 16px; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.abs-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 7px;
  height: 42px; padding: 0 18px; border: 0; border-radius: 14px;
  font-size: 13.5px; font-weight: 700; cursor: pointer; text-decoration: none;
  transition: transform 0.2s cubic-bezier(0.34, 1.56, 0.64, 1);
}
.abs-btn:hover { transform: translateY(-2px); }
.abs-btn-pri { background: var(--play-cta, linear-gradient(135deg, #2563eb, #0ea5e9)); color: #fff !important; }
.abs-btn-sec { background: rgba(148, 163, 184, 0.22); color: var(--play-text, #1e293b) !important; border: 1px solid var(--play-row-border, rgba(148, 163, 184, 0.35)); }
.abs-btn-danger { background: rgba(244, 63, 94, 0.16); color: #be123c !important; border: 1px solid rgba(244, 63, 94, 0.35); }
.abs-btn-save { background: linear-gradient(135deg, #10b981, #059669); color: #fff !important; height: 46px; padding: 0 26px; font-size: 14.5px; border-radius: 999px; }
.abs-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 18px; }
.abs-stat { padding: 14px 16px; border-radius: 18px; text-align: center; }
.abs-stat strong { display: block; font-size: 24px; font-weight: 800; line-height: 1.15; }
.abs-stat span { font-size: 12.5px; font-weight: 700; }
.abs-table-wrap { overflow-x: auto; }
.abs-table { width: 100%; border-collapse: collapse; min-width: 780px; }
.abs-table th { text-align: left; padding: 12px 14px; font-size: 12.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; }
.abs-table td { padding: 11px 14px; font-size: 13.5px; vertical-align: middle; }
.abs-st-group { display: inline-flex; flex-wrap: wrap; gap: 5px; }
.abs-st-pill {
  padding: 6px 11px; border-radius: 999px; font-size: 12px; font-weight: 700; cursor: pointer;
  border: 1.5px solid rgba(148, 163, 184, 0.42); background: rgba(255, 255, 255, 0.55); color: #334155;
  transition: transform 0.15s ease, background 0.15s ease, color 0.15s ease;
}
.abs-st-pill:hover { transform: translateY(-1px); }
.abs-st-pill.active[data-st="Hadir"] { background: #10b981; border-color: #059669; color: #fff; }
.abs-st-pill.active[data-st="Sakit"] { background: #f59e0b; border-color: #d97706; color: #fff; }
.abs-st-pill.active[data-st="Izin"]  { background: #0ea5e9; border-color: #0284c7; color: #fff; }
.abs-st-pill.active[data-st="Alpa"]  { background: #ef4444; border-color: #dc2626; color: #fff; }
.abs-kt-inp { width: 100%; height: 36px; padding: 0 11px; border-radius: 10px !important; font-size: 13px; box-sizing: border-box; }
.abs-alert { padding: 13px 16px; border-radius: 16px; margin-bottom: 16px; font-weight: 600; font-size: 13.5px; }
.abs-alert.ok { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
.abs-alert.er { background: #ffe4e6; color: #be123c; border: 1px solid #fecdd3; }
html[data-ui-theme="neon"] .abs-card,
html[data-ui-theme="neon"] .abs-scan-box,
html[data-theme="neon"] .abs-card,
html[data-theme="neon"] .abs-scan-box,
html[data-ui-theme="cyber"] .abs-card,
html[data-ui-theme="cyber"] .abs-scan-box,
html[data-theme="cyber"] .abs-card,
html[data-theme="cyber"] .abs-scan-box { background: rgba(15, 28, 48, 0.80) !important; color: #f8fafc !important; }
html[data-ui-theme="neon"] .abs-st-pill:not(.active),
html[data-theme="neon"] .abs-st-pill:not(.active),
html[data-ui-theme="cyber"] .abs-st-pill:not(.active),
html[data-theme="cyber"] .abs-st-pill:not(.active) { background: #0F1E36; color: #F8FAFC; border-color: rgba(0, 229, 255, 0.30); }
html[data-ui-theme="neon"] .abs-btn-danger,
html[data-theme="neon"] .abs-btn-danger,
html[data-ui-theme="cyber"] .abs-btn-danger,
html[data-theme="cyber"] .abs-btn-danger { background: rgba(244, 63, 94, 0.22); color: #fda4af !important; border-color: rgba(251, 113, 133, 0.42); }
html[data-ui-theme="neon"] .abs-scan-status.ok,
html[data-theme="neon"] .abs-scan-status.ok,
html[data-ui-theme="cyber"] .abs-scan-status.ok,
html[data-theme="cyber"] .abs-scan-status.ok { color: #6ee7b7; }
html[data-ui-theme="neon"] .abs-scan-status.err,
html[data-theme="neon"] .abs-scan-status.err,
html[data-ui-theme="cyber"] .abs-scan-status.err,
html[data-theme="cyber"] .abs-scan-status.err { color: #fda4af; }
@media (max-width: 860px) { .abs-filter-grid { grid-template-columns: 1fr; } .abs-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>

<main class="main-content"><div class="abs-wrap">
<div class="abs-head">
    <div>
        <h1>📋 Absensi Siswa</h1>
        <p>Catat kehadiran siswa via Scan QR atau Input Manual berdasarkan tanggal dan kelas.</p>
    </div>
    <button type="button" class="abs-toggle-btn" id="btnToggleManual">
        <?= $manual_default_open ? '📷 Kembali ke Scan QR' : '✏️ Aktifkan Input Manual'; ?>
    </button>
</div>

<?php if($pesan): ?><div class="abs-alert <?=$tipe==='success'?'ok':'er'?>"><?=h($pesan)?></div><?php endif; ?>

<div class="glass-card abs-scan-box <?= $manual_default_open ? 'hide' : ''; ?>" id="scanBox">
    <h3>📷 Scan Barcode / QR Siswa</h3>
    <div id="readerBox"></div>
    <div id="scanStatus" class="abs-scan-status">Silakan scan kartu siswa...</div>
</div>

<div id="manualWrap" class="manual-input <?= $manual_default_open ? 'show' : ''; ?>">
<div class="glass-card abs-card">
    <form method="get">
        <div class="abs-filter-grid">
            <div class="abs-field">
                <label>Tanggal</label>
                <input class="fc" type="date" name="tanggal" value="<?=h($tanggal)?>">
            </div>
            <div class="abs-field">
                <label>Kelas</label>
                <select class="fc" name="id_kelas">
                    <option value="0">Semua Kelas</option>
                    <?php foreach($kelas as $k):
                        $kLabel = sicibu_format_kelas((string)$k['nama_kelas']);
                    ?>
                        <option value="<?=$k['id_kelas']?>" <?=$id_kelas===(int)$k['id_kelas']?'selected':''?>><?=h($kLabel)?></option>
                    <?php endforeach;?>
                </select>
            </div>
            <?php if($has('id_tahun_ajaran')):?>
            <div class="abs-field">
                <label>Tahun Ajaran / Semester</label>
                <select class="fc" name="id_tahun_ajaran">
                    <?php foreach($tahun as $t): ?>
                        <option value="<?=$t['id_tahun_ajaran']?>" <?=$id_tahun===(int)$t['id_tahun_ajaran']?'selected':''?>><?=h($t['tahun_ajaran'])?> — <?=h($t['semester'])?></option>
                    <?php endforeach;?>
                </select>
            </div>
            <?php endif;?>
        </div>
        <div class="abs-filter-actions">
            <button class="abs-btn abs-btn-pri" type="submit">🔎 Tampilkan</button>
            <a class="abs-btn abs-btn-sec" href="index.php">↺ Reset</a>
            <button type="button" class="abs-btn abs-btn-danger" onclick="document.getElementById('form-alpa-auto').submit();">⚡ Tandai Alpa Otomatis</button>
        </div>
    </form>
    <form id="form-alpa-auto" method="post" style="display:none">
        <input type="hidden" name="aksi" value="tandai_alpa">
        <input type="hidden" name="tanggal" value="<?=h($tanggal)?>">
        <input type="hidden" name="id_kelas" value="<?=$id_kelas?>">
        <input type="hidden" name="id_tahun_ajaran" value="<?=$id_tahun?>">
    </form>
</div>

<div class="abs-stats">
    <div class="glass-card abs-stat"><strong style="color:#10b981"><?=$stats['Hadir']?></strong><span>Hadir</span></div>
    <div class="glass-card abs-stat"><strong style="color:#f59e0b"><?=$stats['Sakit']?></strong><span>Sakit</span></div>
    <div class="glass-card abs-stat"><strong style="color:#0ea5e9"><?=$stats['Izin']?></strong><span>Izin</span></div>
    <div class="glass-card abs-stat"><strong style="color:#ef4444"><?=$stats['Alpa']?></strong><span>Alpa</span></div>
</div>

<div class="glass-card abs-card">
<form method="post">
<input type="hidden" name="aksi" value="simpan">
<input type="hidden" name="tanggal" value="<?=h($tanggal)?>">
<input type="hidden" name="id_tahun_ajaran" value="<?=$id_tahun?>">
<div class="abs-table-wrap"><table class="dt abs-table"><thead><tr><th style="width:45px">No</th><th>NIS / NISN</th><th>Nama Siswa</th><th>Kelas</th><th style="width:270px">Status Kehadiran</th><?php if($has('keterangan')):?><th>Keterangan</th><?php endif;?></tr></thead><tbody>

<?php if($siswa): $no=1; foreach($siswa as $s): $a=$absensi[(int)$s['id_siswa']]??[]; $sn=$a['status']??'Hadir'; if(!in_array($sn,['Hadir','Sakit','Izin','Alpa'],true))$sn='Hadir'; $kn=$a['keterangan']??''; $needsClass=(int)$s['id_kelas']<=0; ?>
<tr>
<td><?=$no++?></td>
<td><?=h($s['nis']?:'-')?><div class="sub">NISN: <?=h($s['nisn']?:'-')?></div></td>
<td><div class="nm"><strong><?=h($s['nama_siswa'])?></strong></div></td>
<td>
<?php if($needsClass): ?>
<select class="fc unassigned" name="kelas_<?=$s['id_siswa']?>" required>
<option value="">Pilih Kelas</option>
<?php foreach($kelas as $k): ?><option value="<?=$k['id_kelas']?>" <?=$id_kelas===(int)$k['id_kelas']?'selected':''?>><?=h($k['nama_kelas'])?></option><?php endforeach;?>
</select>
<div class="sub">Kelas siswa belum ditentukan.</div>
<?php else: ?>
<?=h($s['nama_kelas'])?>
<input type="hidden" name="kelas_<?=$s['id_siswa']?>" value="<?=$s['id_kelas']?>">
<?php endif;?>
</td>
<td>
    <input type="hidden" class="abs-st-inp" name="status_<?=$s['id_siswa']?>" value="<?=h($sn)?>">
    <div class="abs-st-group">
        <?php foreach(['Hadir','Sakit','Izin','Alpa'] as $x): ?>
            <button type="button" class="abs-st-pill <?=$sn===$x?'active':''?>" data-st="<?=$x?>" onclick="setStatusAbsen(this, '<?=$x?>')"><?=$x?></button>
        <?php endforeach; ?>
    </div>
</td>
<?php if($has('keterangan')):?><td><input class="fc abs-kt-inp" type="text" name="keterangan_<?=$s['id_siswa']?>" value="<?=h($kn)?>" placeholder="Keterangan..."></td><?php endif;?>
</tr>
<?php endforeach; else: ?><tr><td colspan="<?=$has('keterangan')?6:5?>" style="text-align:center;padding:40px">Belum ada siswa aktif pada filter ini.</td></tr><?php endif;?>

</tbody></table></div>

<?php if($siswa): ?><div style="margin-top:18px;display:flex;justify-content:flex-end"><button class="abs-btn abs-btn-save" type="submit">💾 Simpan Absensi</button></div><?php endif;?>
</form></div>
</div><!-- /manualWrap -->
</div></main>

<script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
<script>
function setStatusAbsen(btn, st) {
    const td = btn.closest('td');
    if (!td) return;
    const inp = td.querySelector('.abs-st-inp');
    if (inp) inp.value = st;
    td.querySelectorAll('.abs-st-pill').forEach(function (b) {
        b.classList.toggle('active', b.getAttribute('data-st') === st);
    });
}

document.addEventListener('DOMContentLoaded', function(){
    const scanBox = document.getElementById('scanBox');
    const scanStatus = document.getElementById('scanStatus');
    const manualWrap = document.getElementById('manualWrap');
    const btnToggle = document.getElementById('btnToggleManual');
    let manualOn = <?= $manual_default_open ? 'true' : 'false'; ?>;
    let sedangProses = false;

    btnToggle.addEventListener('click', function(){
        manualOn = !manualOn;
        manualWrap.classList.toggle('show', manualOn);
        scanBox.classList.toggle('hide', manualOn);
        btnToggle.textContent = manualOn ? '📷 Kembali ke Scan QR' : '✏️ Aktifkan Input Manual';
    });

    function tampilStatus(pesan, tipe){
        scanStatus.className = 'abs-scan-status' + (tipe ? ' ' + tipe : '');
        scanStatus.innerHTML = pesan;
    }

    async function prosesKode(kode){
        kode = String(kode || '').trim();
        if(!kode || sedangProses) return;
        sedangProses = true;
        tampilStatus('Memproses QR, mohon tunggu...', '');
        try{
            const body = new URLSearchParams();
            body.set('aksi','scan_qr');
            body.set('kode',kode);
            const response = await fetch('scan_qr.php', {
                method:'POST',
                headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},
                body:body.toString()
            });
            const data = await response.json();
            if(data.ok){
                const label = data.duplicate ? 'Sudah tercatat hadir' : 'Kehadiran berhasil dicatat';
                const notif = data.notifikasi ? ' • WA: ' + data.notifikasi : '';
                tampilStatus('✅ ' + label + ' — ' + (data.siswa||'') + ' (Kelas ' + (data.kelas||'-') + ', ' + (data.jam||'') + ')' + notif, 'ok');
            }else{
                tampilStatus('❌ ' + (data.message||'QR tidak dikenali.'), 'err');
            }
        }catch(e){
            tampilStatus('❌ Tidak bisa terhubung ke server.', 'err');
        }finally{
            setTimeout(function(){ sedangProses=false; tampilStatus('Silakan scan kartu siswa...',''); }, 2500);
        }
    }

    if(typeof Html5Qrcode !== 'undefined'){
        const scanner = new Html5Qrcode('readerBox');
        scanner.start(
            { facingMode: 'environment' },
            { fps: 10, qrbox: { width: 230, height: 230 } },
            function(decodedText){ prosesKode(decodedText); },
            function(){ /* belum ada QR di frame */ }
        ).catch(function(){
            tampilStatus('⚠️ Kamera belum aktif. Izinkan akses kamera pada browser, lalu muat ulang halaman. Atau pakai tombol "Aktifkan Input Manual" di atas.', 'err');
        });
    }else{
        tampilStatus('⚠️ Scanner belum termuat. Gunakan "Aktifkan Input Manual".', 'err');
    }
});
</script>
<script>document.getElementById('form-alpa-auto')?.addEventListener('submit',function(e){if(!confirm('Tandai semua siswa aktif yang belum memiliki absensi pada tanggal ini sebagai ALPA dan kirim notifikasi WhatsApp?'))e.preventDefault();});</script>
</body></html>
