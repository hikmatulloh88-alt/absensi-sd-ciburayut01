<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";

$menu_aktif = 'buku_induk_masal';
$page_title = 'Cetak Buku Induk Masal - SDN Ciburayut 01';

function h($v){ return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function v($row,$keys,$default=''){
    foreach((array)$keys as $k){
        if(isset($row[$k]) && trim((string)$row[$k])!=='') return $row[$k];
    }
    return $default;
}
function tgl_id($d){
    if(!$d || $d==='0000-00-00') return '';
    $t=strtotime((string)$d);
    return $t ? date('d-m-Y',$t) : (string)$d;
}
function first_name($name){
    $name=trim(preg_replace('/\s+/',' ',(string)$name));
    return $name!=='' ? explode(' ',$name)[0] : '';
}
function norm_mapel($s){
    $s=strtolower(trim((string)$s));
    $s=str_replace(['pendidikan agama islam','pendidikan agama','pai'],'agama',$s);
    $s=str_replace(['pendidikan pancasila dan kewarganegaraan','pendidikan pancasila','ppkn'],'ppkn',$s);
    $s=str_replace(['ilmu pengetahuan alam','ipa'],'ipa',$s);
    $s=str_replace(['ilmu pengetahuan sosial','ips'],'ips',$s);
    $s=str_replace(['pendidikan jasmani olahraga dan kesehatan','pendidikan jasmani','pjok','penjaskes'],'penjaskes',$s);
    $s=str_replace(['bahasa sunda','bahasa jawa','bahasa daerah','b. daerah'],'daerah',$s);
    $s=str_replace('bahasa indonesia','bahasaindonesia',$s);
    $s=str_replace('bahasa inggris','bahasainggris',$s);
    $s=str_replace('seni budaya','senibudaya',$s);
    $s=str_replace('matematika','matematika',$s);
    return preg_replace('/[^a-z0-9]+/','',$s);
}

/* Kepala Sekolah: diambil dari data Guru dengan jabatan mengandung "Kepala Sekolah". */
$kepsek_nama='Solihat, S.Pd, MM'; $kepsek_nip='196910161992122002';
$qks=mysqli_query($koneksi,"SELECT nama,nip FROM guru WHERE jabatan LIKE '%Kepala Sekolah%' AND status='Aktif' ORDER BY id_guru DESC LIMIT 1");
if($qks && ($rks=mysqli_fetch_assoc($qks))){
    if(!empty($rks['nama'])) $kepsek_nama=$rks['nama'];
    if(!empty($rks['nip'])) $kepsek_nip=$rks['nip'];
}

$id_kelas=(int)($_GET['id_kelas']??0);
$id_siswa_cetak=(int)($_GET['id_siswa']??0);
$perorangan = $id_siswa_cetak > 0;
$kelas=[];
$qk=mysqli_query($koneksi,"SELECT k.id_kelas,k.nama_kelas,k.tingkat,k.id_wali_kelas,k.id_tahun_ajaran,g.nama AS nama_wali_kelas,ta.tahun_ajaran,ta.semester FROM kelas k LEFT JOIN guru g ON g.id_guru=k.id_wali_kelas LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran=k.id_tahun_ajaran WHERE k.status='Aktif' ORDER BY k.tingkat,k.nama_kelas");
if($qk) while($r=mysqli_fetch_assoc($qk)) $kelas[]=$r;

$kelas_terpilih=null;
if($id_kelas){
    $st=mysqli_prepare($koneksi,"SELECT k.id_kelas,k.nama_kelas,k.tingkat,k.id_wali_kelas,k.id_tahun_ajaran,g.nama AS nama_wali_kelas,ta.tahun_ajaran,ta.semester FROM kelas k LEFT JOIN guru g ON g.id_guru=k.id_wali_kelas LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran=k.id_tahun_ajaran WHERE k.id_kelas=? LIMIT 1");
    if($st){
        mysqli_stmt_bind_param($st,'i',$id_kelas); mysqli_stmt_execute($st);
        $rr=mysqli_stmt_get_result($st); $kelas_terpilih=$rr?mysqli_fetch_assoc($rr):null;
    }
}

$siswa=[];
if($id_kelas){
    $sql="SELECT s.*,k.nama_kelas,k.tingkat,k.id_wali_kelas,g.nama AS nama_wali_kelas,ta.tahun_ajaran AS tahun_ajaran_aktif,ta.semester AS semester_aktif
          FROM siswa s
          LEFT JOIN kelas k ON k.id_kelas=s.id_kelas
          LEFT JOIN guru g ON g.id_guru=k.id_wali_kelas
          LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran=k.id_tahun_ajaran
          WHERE s.status_siswa='Aktif' AND s.id_kelas=? ORDER BY s.nama_siswa";
    if($id_siswa_cetak>0){
        $sql="SELECT s.*,k.nama_kelas,k.tingkat,k.id_wali_kelas,g.nama AS nama_wali_kelas,ta.tahun_ajaran AS tahun_ajaran_aktif,ta.semester AS semester_aktif
              FROM siswa s LEFT JOIN kelas k ON k.id_kelas=s.id_kelas LEFT JOIN guru g ON g.id_guru=k.id_wali_kelas LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran=k.id_tahun_ajaran
              WHERE s.status_siswa='Aktif' AND s.id_kelas=? AND s.id_siswa=? LIMIT 1";
        $st=mysqli_prepare($koneksi,$sql);
        if($st){ mysqli_stmt_bind_param($st,'ii',$id_kelas,$id_siswa_cetak); mysqli_stmt_execute($st); $rs=mysqli_stmt_get_result($st); while($rs && ($r=mysqli_fetch_assoc($rs))) $siswa[]=$r; }
    }else{
        $st=mysqli_prepare($koneksi,$sql);
        if($st){ mysqli_stmt_bind_param($st,'i',$id_kelas); mysqli_stmt_execute($st); $rs=mysqli_stmt_get_result($st); while($rs && ($r=mysqli_fetch_assoc($rs))) $siswa[]=$r; }
    }
}

/* Buku Induk menjadi sumber data khusus buku induk. Data master siswa tetap menjadi fallback untuk field Dapodik. */
$bi=[]; $bi_cols=[];
$qbi=mysqli_query($koneksi,"SHOW COLUMNS FROM buku_induk");
if($qbi) while($r=mysqli_fetch_assoc($qbi)) $bi_cols[$r['Field']]=true;
if($siswa){
    $ids=implode(',',array_map(fn($x)=>(int)$x['id_siswa'],$siswa));
    $qb=mysqli_query($koneksi,"SELECT * FROM buku_induk WHERE id_siswa IN ($ids)");
    if($qb) while($r=mysqli_fetch_assoc($qb)) $bi[(int)$r['id_siswa']]=$r;
}

/* Nilai historis: kelas 1-6 x semester 1-2. */
$nilai=[];
if($siswa){
    $ids=implode(',',array_map(fn($x)=>(int)$x['id_siswa'],$siswa));
    $qv=mysqli_query($koneksi,"SELECT n.id_siswa,n.id_tahun_ajaran,n.id_kelas,n.id_mapel,n.nilai_akhir,n.nilai_rapor,ta.tahun_ajaran,ta.semester,k.tingkat,mp.nama_mapel
        FROM nilai n
        LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran=n.id_tahun_ajaran
        LEFT JOIN kelas k ON k.id_kelas=n.id_kelas
        LEFT JOIN mata_pelajaran mp ON mp.id_mapel=n.id_mapel
        WHERE n.id_siswa IN ($ids)");
    if($qv) while($r=mysqli_fetch_assoc($qv)) $nilai[(int)$r['id_siswa']][]=$r;
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>
<style>
.bi-page{max-width:1500px}.head{display:flex;justify-content:space-between;align-items:center;margin-bottom:20px}.head h1{margin:0 0 5px}.head p{margin:0;color:#64748b}.card{background:#fff;border-radius:18px;padding:20px;margin-bottom:18px;box-shadow:0 8px 25px rgba(15,35,70,.07)}
.filters{display:grid;grid-template-columns:1fr auto;gap:12px;align-items:end}.fc{width:100%;height:42px;border:1px solid #dbe4ef;border-radius:10px;padding:0 10px;background:#fff}.lbl{font-size:13px;font-weight:700;color:#334155;display:block;margin-bottom:7px}.btn{border:0;border-radius:10px;padding:11px 16px;font-weight:700;cursor:pointer}.pri{background:#1265dc;color:#fff}.info{padding:12px 14px;background:#eef6ff;border:1px solid #d6e8fb;border-radius:10px;color:#245c9b;font-size:13px}
.print-only{display:block}
.bi-sheet{position:relative;width:210mm;min-height:297mm;margin:0 auto 20px;background:#fff;padding:11mm 12mm;box-sizing:border-box;font-family:Arial,Helvetica,sans-serif;font-size:10.5pt;line-height:1.45;color:#111;page-break-after:always;break-after:page}
.bi-sheet.p3{width:297mm;min-height:210mm;padding:9mm 11mm;font-size:10pt}
.bi-header{border-bottom:2px solid #111;padding-bottom:8px;margin-bottom:10px}.bi-school{display:flex;align-items:center;justify-content:center;gap:10px;text-align:center}.bi-school .school-name{font-size:16pt;font-weight:800;text-transform:uppercase;letter-spacing:.2px}.bi-school .school-sub{font-size:9.5pt}.bi-title{text-align:center;font-weight:800;font-size:14pt;margin:9px 0 3px;text-transform:uppercase}.bi-sub{text-align:center;margin:0 0 10pt;font-size:9pt}.bi-sub span{margin:0 12pt}
.section-title{background:#e8eef6;border:1px solid #7f8fa3;border-left:4px solid #245ea8;padding:6px 8px;font-weight:800;font-size:10.5pt;margin:11px 0 7px;text-transform:uppercase}.bio-wrap{display:grid;grid-template-columns:minmax(0,1fr) 32mm;gap:7mm;align-items:start}.bio-table,.data-table{width:100%;border-collapse:collapse;table-layout:fixed}.bio-table td{border:1px solid #8e9aaa;padding:5px 7px;vertical-align:middle;line-height:1.3}.bio-table td.field-label{width:38%;font-weight:700;background:#f5f7fa;color:#111;margin:0;white-space:nowrap}.bio-table td.colon{width:4%;text-align:center;font-weight:700;padding-left:2px;padding-right:2px}.photo-cell{display:flex;justify-content:center;align-items:flex-start;padding-top:0}.photobox{width:32mm;height:42mm;border:1.2px solid #222;overflow:hidden;background:#fff}.photobox img{width:100%;height:100%;object-fit:cover}.small-note{font-size:8.5pt;color:#444}
.two-col{display:grid;grid-template-columns:1fr 1fr;gap:5mm}.data-table th,.data-table td{border:1px solid #8b97a5;padding:5px 6px;vertical-align:top}.data-table th{background:#edf1f5;text-align:left;font-weight:800}.data-table td.field-label{width:34%;font-weight:700;background:#fafbfc}.indent{padding-left:14px}.bi-row{display:flex;gap:7mm}.bi-col-main{flex:1}.item{margin:3px 0}.item>.no{display:inline-block;width:18px}.sub{margin:3px 0 3px 24px}.sub .b{display:inline-block;width:13px}
h3.sec{font-size:10.5pt;margin:11pt 0 7pt}.twocol{display:flex;gap:7mm;margin-top:5pt}.twocol .col{flex:1}.twocol b.grp{display:block;margin:7pt 0 4pt}
table.bi-jasmani{border-collapse:collapse;width:100%;margin:6pt 0}table.bi-jasmani th,table.bi-jasmani td{border:1pt solid #111;padding:4pt 5pt;text-align:center;font-size:9pt}table.bi-jasmani td.ket{text-align:left}
table.bi-prestasi{border-collapse:collapse;width:100%;font-size:9pt}table.bi-prestasi th,table.bi-prestasi td{border:1pt solid #111;padding:3.5pt 4pt;text-align:center}table.bi-prestasi td.left{text-align:left}table.bi-prestasi tr.grp td{font-weight:800;background:#eef1f4}
.ttd{margin-top:20pt;text-align:right}.ttd .nm{font-weight:800;text-decoration:underline;margin-top:30pt;display:inline-block}
@media print{
 @page biPortrait{size:A4 portrait;margin:0} @page biLandscape{size:A4 landscape;margin:0}
 html,body{margin:0!important;padding:0!important;background:#fff!important}.sidebar,.head,.filter-card,.no-print{display:none!important}.main-content{margin:0!important;padding:0!important}.bi-page{max-width:none!important}
 .bi-sheet{width:210mm!important;height:297mm!important;min-height:297mm!important;max-height:297mm!important;margin:0!important;padding:7mm 9mm!important;box-sizing:border-box!important;page:biPortrait;page-break-after:always!important;break-after:page!important;overflow:hidden!important}
 .bi-sheet.p3{width:297mm!important;height:210mm!important;min-height:210mm!important;max-height:210mm!important;margin:0!important;padding:6mm 8mm!important;box-sizing:border-box!important;page:biLandscape;page-break-after:always!important;break-after:page!important;overflow:hidden!important}
 .bi-sheet:last-child{page-break-after:auto!important;break-after:auto!important}
}

/* FIX TABLE CELL: jangan biarkan class .lbl mengubah TD menjadi block */
.bio-table td.field-label,
.data-table td.field-label{
    display:table-cell!important;
    margin:0!important;
    box-sizing:border-box!important;
    white-space:normal!important;
    overflow-wrap:anywhere!important;
    word-break:normal!important;
    vertical-align:middle!important;
}
.bio-table{
    width:100%;
    table-layout:fixed!important;
}
.bio-table td.field-label{width:36%!important;}
.bio-table td.colon{width:5%!important;text-align:center!important;}
.bio-table td:nth-child(3){width:59%!important;}

.data-table{
    width:100%;
    table-layout:fixed!important;
}
.data-table td.field-label{width:34%!important;}
.data-table td:nth-child(2){width:5%!important;text-align:center!important;}
.data-table td:nth-child(3){width:61%!important;}

.two-col .data-table td.field-label{width:32%!important;}
.two-col .data-table td:nth-child(2){width:7%!important;}
.two-col .data-table td:nth-child(3){width:61%!important;}

/* Buku Induk: label tabel dipisahkan dari .lbl milik form */
.bio-table td.field-label,.data-table td.field-label{
 display:table-cell!important;
 box-sizing:border-box!important;
 margin:0!important;
 vertical-align:middle!important;
 white-space:normal!important;
 overflow-wrap:anywhere!important;
 word-break:normal!important;
 font-weight:700!important;
}
.bio-table{width:100%!important;border-collapse:collapse!important;table-layout:fixed!important}
.bio-table td.field-label{width:36%!important}
.bio-table td.colon{width:5%!important;text-align:center!important}
.bio-table td:nth-child(3){width:59%!important}
.data-table{width:100%!important;border-collapse:collapse!important;table-layout:fixed!important}
.data-table td.field-label{width:34%!important}
.data-table td:nth-child(2){width:5%!important;text-align:center!important}
.data-table td:nth-child(3){width:61%!important}
.two-col .data-table td.field-label{width:32%!important}
.two-col .data-table td:nth-child(2){width:7%!important;text-align:center!important}
.two-col .data-table td:nth-child(3){width:61%!important}

.school-data-table{width:100%!important;table-layout:fixed!important}
.school-data-table td{box-sizing:border-box!important;white-space:normal!important;overflow-wrap:anywhere!important;word-break:normal!important}
.school-data-table td.field-label{width:auto!important}
.data-table td:nth-child(3){overflow-wrap:anywhere!important;word-break:normal!important;white-space:normal!important}

/* FINAL ESTETIK - Buku Induk */
.bi-sheet{background:#fff}
.bi-header{padding-bottom:7px!important;margin-bottom:8px!important;border-bottom:2px solid #222!important}
.bi-school .school-name{font-size:15pt!important;letter-spacing:.3px}
.bi-school .school-sub{font-size:8.5pt!important}
.bi-title{font-size:13pt!important;margin:6px 0 2px!important;letter-spacing:.4px}
.bi-sub{font-size:8.5pt!important;margin-bottom:7px!important}
.section-title{background:#eef2f6!important;border:1px solid #7f8b99!important;border-left:4px solid #1f4f85!important;padding:5px 8px!important;margin:8px 0 6px!important;font-size:10pt!important}
.bio-table,.data-table{table-layout:fixed!important;width:100%!important}
.bio-table td,.data-table td,.data-table th{box-sizing:border-box!important;overflow-wrap:anywhere!important}
.bio-table td.field-label{width:34%!important;white-space:normal!important}
.bio-table td.colon{width:5%!important}
.bio-table td:nth-child(3){width:61%!important}
.two-col{gap:5mm!important}
.two-col .data-table{width:100%!important}
.two-col .data-table td.field-label{width:31%!important}
.two-col .data-table td:nth-child(2){width:7%!important}
.two-col .data-table td:nth-child(3){width:62%!important;word-break:break-all!important}
.school-data-table{width:100%!important;table-layout:fixed!important}
.school-data-table td:nth-child(1){width:20%!important}
.school-data-table td:nth-child(2){width:4%!important;text-align:center!important}
.school-data-table td:nth-child(3){width:30%!important}
.school-data-table td:nth-child(4){width:14%!important}
.school-data-table td:nth-child(5){width:4%!important;text-align:center!important}
.school-data-table td:nth-child(6){width:28%!important;word-break:break-word!important;overflow-wrap:anywhere!important}
.school-data-table td{white-space:normal!important;vertical-align:middle!important}
.data-table td.field-label{white-space:normal!important}
.photobox{border:1px solid #222!important}
table.bi-prestasi{font-size:8.8pt!important}
table.bi-prestasi th,table.bi-prestasi td{padding:3px 4px!important}
table.bi-prestasi td.left{font-weight:500}

/* Kolom Buku Induk: label : isi selalu konsisten */
.data-table:not(.school-data-table) col:nth-child(1){width:34%!important}
.data-table:not(.school-data-table) col:nth-child(2){width:5%!important}
.data-table:not(.school-data-table) col:nth-child(3){width:61%!important}
.data-table:not(.school-data-table) td:nth-child(2){text-align:center!important;padding-left:2px!important;padding-right:2px!important}

@media print{
 .bi-sheet.p1,.bi-sheet.p2{font-size:9.2pt!important;line-height:1.2!important}
 .bi-sheet.p1 .section-title,.bi-sheet.p2 .section-title{margin-top:5px!important;margin-bottom:4px!important;padding:4px 6px!important}
 .bi-sheet.p1 .bio-table td,.bi-sheet.p1 .data-table td{padding:3px 5px!important;line-height:1.15!important}
 .bi-sheet.p1 .two-col{gap:4mm!important}
 .bi-sheet.p2 .item,.bi-sheet.p2 .sub{margin-top:2px!important;margin-bottom:2px!important;line-height:1.15!important}
 .bi-sheet.p2 table.bi-jasmani{margin:3pt 0!important}
 .bi-sheet.p3 table.bi-prestasi{font-size:8.2pt!important}
 .bi-sheet.p3 table.bi-prestasi th,.bi-sheet.p3 table.bi-prestasi td{padding:2.5pt 3pt!important;line-height:1.1!important}
}
/* HALAMAN 3: landscape penuh, tanpa ruang kosong kanan */
@media print{
 .bi-sheet.p3{
   width:297mm!important;
   height:210mm!important;
   min-height:210mm!important;
   max-height:210mm!important;
   padding:6mm 7mm!important;
   box-sizing:border-box!important;
   overflow:hidden!important;
 }
 .bi-sheet.p3 .bi-prestasi{
   width:100%!important;
   max-width:none!important;
   table-layout:fixed!important;
   margin:0!important;
 }
 .bi-sheet.p3 table.bi-prestasi{
   width:100%!important;
 }
 .bi-sheet.p3 table.bi-prestasi th,
 .bi-sheet.p3 table.bi-prestasi td{
   padding:2.8pt 3.5pt!important;
   font-size:8.3pt!important;
   line-height:1.1!important;
 }
 .bi-sheet.p3 .ttd{
   margin-top:7pt!important;
 }
 .bi-sheet.p3 + .bi-sheet{
   page-break-before:always!important;
 }
 .bi-sheet.p3:last-child{
   page-break-after:auto!important;
 }
}
</style>
<main class="main-content"><div class="bi-page">
<?php if(!$perorangan): ?>
<div class="head no-print"><div><h1>Cetak Buku Induk Masal</h1><p>Template cetak mengikuti format Buku Induk SDN Ciburayut 01 terbaru (3 halaman per siswa).</p></div></div>
<?php endif; ?>
<div class="card filter-card no-print" style="<?=$perorangan?'display:none':''?>"><form method="get" id="formPilihKelas"><div class="filters"><div><label class="field-label">Pilih Kelas</label><select class="fc" name="id_kelas" onchange="document.getElementById('formPilihKelas').submit()"><option value="0">Pilih Kelas</option><?php foreach($kelas as $k): $jml=0; $qj=mysqli_query($koneksi,"SELECT COUNT(*) jml FROM siswa WHERE id_kelas=".(int)$k['id_kelas']." AND status_siswa='Aktif'"); if($qj&&($rj=mysqli_fetch_assoc($qj)))$jml=(int)$rj['jml']; ?><option value="<?=h($k['id_kelas'])?>" <?=$id_kelas===(int)$k['id_kelas']?'selected':''?>><?=h($k['nama_kelas'])?><?php if(!empty($k['nama_wali_kelas']))echo' — '.h($k['nama_wali_kelas']);?> (<?=$jml?> siswa)</option><?php endforeach;?></select></div><button class="btn pri" type="submit">🔎 Tampilkan</button></div></form></div>
<?php if(!$kelas): ?><div class="card"><div class="info">Belum ada kelas aktif pada database.</div></div>
<?php elseif(!$id_kelas): ?><div class="card"><div class="info">Pilih kelas. Setiap siswa akan dicetak tepat 3 halaman sesuai template baru.</div></div>
<?php elseif(!$siswa): ?><div class="card"><div class="info">Kelas <?=h($kelas_terpilih['nama_kelas']??'')?> belum memiliki siswa aktif.</div></div>
<?php else: ?>
<?php if($perorangan): ?><div class="card no-print" style="padding:14px"><div class="info"><strong>📖 Buku Induk Perorangan</strong> — <?=h($siswa[0]['nama_siswa']??'')?> <button type="button" class="btn pri" style="float:right" onclick="window.print()">🖨️ Cetak Buku Induk</button></div></div><?php else: ?>
<div class="card no-print"><div class="info"><strong><?=count($siswa)?> siswa</strong> — <?=h($kelas_terpilih['nama_kelas']??'')?><?php if(!empty($kelas_terpilih['nama_wali_kelas']))echo' — Wali Kelas: '.h($kelas_terpilih['nama_wali_kelas']);?><br><button type="button" class="btn pri" style="margin-top:10px" onclick="window.print()">🖨️ Cetak Semua Buku Induk</button></div></div>
<?php endif; ?>
<?php if(!$perorangan): ?><div class="card no-print" style="padding:14px">
  <div style="font-weight:800;color:#17233c;margin-bottom:10px">👨‍🎓 Pilih Siswa untuk Cetak Perorangan</div>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:8px">
  <?php foreach($siswa as $sx): ?>
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border:1px solid #e1e8f0;border-radius:10px;background:#f8fafc">
      <div style="min-width:0"><b style="display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?=h($sx['nama_siswa'])?></b><small style="color:#64748b"><?=h($sx['nis']?:'-')?> · <?=h($sx['nisn']?:'-')?> · Kelas <?=h($sx['nama_kelas']?:'-')?></small></div>
      <a class="btn pri" style="padding:7px 10px;white-space:nowrap;text-decoration:none" target="_blank" href="cetak_masal.php?id_kelas=<?= (int)$id_kelas ?>&id_siswa=<?= (int)$sx['id_siswa']?>">🖨️ Cetak</a>
    </div>
  <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>
<div class="print-only">
<?php foreach($siswa as $s):
    $book=$bi[(int)$s['id_siswa']]??[];
    $d=array_merge($s,$book);
    $get=function($keys,$default='')use($d){return v($d,$keys,$default);};

    $photo='';
    $photoDb=$get(['foto'],'');
    if($photoDb){
        $candidate=__DIR__.'/../../'.ltrim(str_replace('\\','/',$photoDb),'/');
        if(is_file($candidate)) $photo='../../'.ltrim(str_replace('\\','/',$photoDb),'/');
    }
    if(!$photo){
        foreach(['jpg','jpeg','png','webp'] as $e){
            $candidate=__DIR__.'/../../assets/images/siswa/'.(int)$s['id_siswa'].'.'.$e;
            if(is_file($candidate)){ $photo='../../assets/images/siswa/'.(int)$s['id_siswa'].'.'.$e; break; }
        }
    }

    /* Nilai historis */
    $all=$nilai[(int)$s['id_siswa']]??[];
    $map=[]; $years=[];
    foreach($all as $n){
        $lvl=(int)($n['tingkat']??0);
        $sem=strtolower((string)($n['semester']??''));
        $semno=str_contains($sem,'genap')?'2':'1';
        $mk=norm_mapel($n['nama_mapel']??'');
        $score=$n['nilai_rapor']??$n['nilai_akhir']??'';
        if($lvl>=1&&$lvl<=6&&$mk){$map[$lvl][$semno][$mk]=$score; if(!empty($n['tahun_ajaran']))$years[$lvl]=$n['tahun_ajaran'];}
    }
    $activeYear=$get(['tahun_ajaran_aktif'],'');
    if(!$activeYear && !empty($kelas_terpilih['tahun_ajaran']))$activeYear=$kelas_terpilih['tahun_ajaran'];
    if(!$activeYear){ $ta_ctx=ta_aktif($koneksi); $activeYear=$ta_ctx['tahun_ajaran']??''; }

    $jk=$get(['jenis_kelamin'])==='P'?'Perempuan':($get(['jenis_kelamin'])==='L'?'Laki-laki':'');
    ?>
    <!-- HALAMAN 1 -->
    <div class="bi-sheet p1">
        <div class="bi-header">
            <div class="bi-school">
                <div>
                    <div class="school-name">SD NEGERI CIBURAYUT 01</div>
                    <div class="school-sub">Kecamatan Cigombong • Kabupaten Bogor • Provinsi Jawa Barat</div>
                </div>
            </div>
            <p class="bi-title">BUKU INDUK PESERTA DIDIK</p>
            <p class="bi-sub"><span>Nomor Induk: <b><?=h($get(['nis']))?></b></span><span>NISN: <b><?=h($get(['nisn']))?></b></span></p>
        </div>

        <div class="section-title">A. KETERANGAN PESERTA DIDIK</div>
        <div class="bio-wrap">
            <table class="bio-table">
                <tr><td class="field-label">Nama Lengkap</td><td class="colon">:</td><td><?=h($get(['nama_siswa']))?></td></tr>
                <tr><td class="field-label">Nama Panggilan</td><td class="colon">:</td><td><?=h(first_name($get(['nama_siswa'])))?></td></tr>
                <tr><td class="field-label">NIPD / NIS</td><td class="colon">:</td><td><?=h($get(['nis']))?></td></tr>
                <tr><td class="field-label">NISN</td><td class="colon">:</td><td><?=h($get(['nisn']))?></td></tr>
                <tr><td class="field-label">NIK</td><td class="colon">:</td><td><?=h($get(['nik']))?></td></tr>
                <tr><td class="field-label">Nomor KK</td><td class="colon">:</td><td><?=h($get(['no_kk']))?></td></tr>
                <tr><td class="field-label">Nomor Akta Kelahiran</td><td class="colon">:</td><td><?=h($get(['no_registrasi_akta_lahir','no_akta']))?></td></tr>
                <tr><td class="field-label">Jenis Kelamin</td><td class="colon">:</td><td><?=h($jk)?></td></tr>
                <tr><td class="field-label">Tempat, Tanggal Lahir</td><td class="colon">:</td><td><?=h($get(['tempat_lahir']))?>, <?=h(tgl_id($get(['tanggal_lahir'])))?></td></tr>
                <tr><td class="field-label">Agama</td><td class="colon">:</td><td><?=h($get(['agama']))?></td></tr>
                <tr><td class="field-label">Kewarganegaraan</td><td class="colon">:</td><td><?=h($get(['kewarganegaraan']))?></td></tr>
                <tr><td class="field-label">Anak Ke</td><td class="colon">:</td><td><?=h($get(['anak_ke']))?></td></tr>
                <tr><td class="field-label">Jumlah Saudara Kandung</td><td class="colon">:</td><td><?=h($get(['jml_saudara_kandung']))?></td></tr>
                <tr><td class="field-label">Bahasa Sehari-hari</td><td class="colon">:</td><td><?=h($get(['bahasa_keluarga']))?></td></tr>
                <tr><td class="field-label">Alamat Tempat Tinggal</td><td class="colon">:</td><td><?=h($get(['alamat']))?></td></tr>
                <tr><td class="field-label">No. HP / WhatsApp</td><td class="colon">:</td><td><?=h($get(['no_wa_aktif','hp','telepon']))?></td></tr>
                <tr><td class="field-label">Jenis Tinggal</td><td class="colon">:</td><td><?=h($get(['jenis_tinggal']))?></td></tr>
                <tr><td class="field-label">Jarak ke Sekolah</td><td class="colon">:</td><td><?=h($get(['jarak_rumah_ke_sekolah','jarak_rumah_km']))?> km</td></tr>
            </table>
            <div class="photo-cell"><div class="photobox"><?php if($photo) echo '<img src="'.h($photo).'" onerror="this.style.display=\'none\'">'; ?></div></div>
        </div>

        <div class="section-title">B. KETERANGAN ORANG TUA / WALI</div>
        <div class="two-col">
            <table class="data-table">
                <colgroup><col style="width:34%"><col style="width:5%"><col style="width:61%"></colgroup>
                <tr><th colspan="3">IDENTITAS AYAH</th></tr>
                <tr><td class="field-label">Nama Ayah</td><td>:</td><td><?=h($get(['nama_ayah']))?></td></tr>
                <tr><td class="field-label">NIK Ayah</td><td>:</td><td><?=h($get(['ayah_nik']))?></td></tr>
                <tr><td class="field-label">Pendidikan</td><td>:</td><td><?=h($get(['ayah_pendidikan']))?></td></tr>
                <tr><td class="field-label">Pekerjaan</td><td>:</td><td><?=h($get(['ayah_pekerjaan']))?></td></tr>
            </table>
            <table class="data-table">
                <colgroup><col style="width:34%"><col style="width:5%"><col style="width:61%"></colgroup>
                <tr><th colspan="3">IDENTITAS IBU</th></tr>
                <tr><td class="field-label">Nama Ibu</td><td>:</td><td><?=h($get(['nama_ibu']))?></td></tr>
                <tr><td class="field-label">NIK Ibu</td><td>:</td><td><?=h($get(['ibu_nik']))?></td></tr>
                <tr><td class="field-label">Pendidikan</td><td>:</td><td><?=h($get(['ibu_pendidikan']))?></td></tr>
                <tr><td class="field-label">Pekerjaan</td><td>:</td><td><?=h($get(['ibu_pekerjaan']))?></td></tr>
            </table>
        </div>
        <table class="data-table" style="margin-top:6mm">
            <colgroup><col style="width:34%"><col style="width:5%"><col style="width:61%"></colgroup>
                <tr><th colspan="3">IDENTITAS WALI</th></tr>
            <tr><td class="field-label">Nama Wali</td><td>:</td><td><?=h($get(['nama_wali']))?></td></tr>
            <tr><td class="field-label">NIK Wali</td><td>:</td><td><?=h($get(['wali_nik']))?></td></tr>
            <tr><td class="field-label">Pendidikan Wali</td><td>:</td><td><?=h($get(['wali_pendidikan']))?></td></tr>
            <tr><td class="field-label">Pekerjaan Wali</td><td>:</td><td><?=h($get(['wali_pekerjaan']))?></td></tr>
        </table>

        <div class="section-title">C. KETERANGAN SEKOLAH</div>
        <table class="data-table school-data-table">
            <colgroup>
                <col style="width:20%">
                <col style="width:4%">
                <col style="width:30%">
                <col style="width:14%">
                <col style="width:4%">
                <col style="width:28%">
            </colgroup>
            <tr>
                <td class="field-label">Rombel Saat Ini</td><td>:</td>
                <td><?=h($get(['nama_kelas'],$kelas_terpilih['nama_kelas']??''))?></td>
                <td class="field-label">Wali Kelas</td><td>:</td>
                <td><?=h($get(['nama_wali_kelas'],$kelas_terpilih['nama_wali_kelas']??''))?></td>
            </tr>
            <tr>
                <td class="field-label">Tahun Ajaran</td><td>:</td>
                <td colspan="4"><?=h($activeYear)?></td>
            </tr>
        </table>
    </div>

    <!-- HALAMAN 2 -->
    <div class="bi-sheet p2">
        <div class="section-title" style="margin-top:0">D. PERKEMBANGAN SISWA</div>
        <div class="bi-row">
            <div class="bi-col-main">
                <div class="item"><span class="no">1.</span> Pendidikan Sebelumnya</div>
                <div class="sub"><span class="b">o</span> Masuk menjadi Siswa baru Tingkat I</div>
                <div class="sub" style="margin-left:52pt">▪ Asal Siswa : <?=h($get(['asal_siswa','asal_sekolah','sekolah_asal']))?></div>
                <div class="sub" style="margin-left:52pt">▪ Nama PAUD : <?=h($get(['nama_paud']))?></div>
                <div class="sub" style="margin-left:52pt">▪ Alamat : <?=h($get(['alamat_asal','alamat_paud']))?></div>
                <div class="sub" style="margin-left:52pt">▪ Tanggal dan Nomor Ijazah : <?=h($get(['tanggal_nomor_ijazah','nomor_ijazah','no_ijazah']))?></div>
                <div class="sub"><span class="b">o</span> Pindahan dari sekolah lain</div>
                <div class="sub" style="margin-left:52pt">▪ Nama sekolah asal : <?=h($get(['nama_sekolah_asal','asal_sekolah','sekolah_asal']))?></div>
                <div class="sub" style="margin-left:52pt">▪ Dari tingkat : <?=h($get(['dari_tingkat']))?></div>
                <div class="sub" style="margin-left:52pt">▪ Diterima tanggal : <?=h(tgl_id($get(['diterima_tanggal'])))?></div>
                <div class="sub" style="margin-left:52pt">▪ Di tingkat : <?=h($get(['di_tingkat']))?></div>
                <div class="item"><span class="no">2.</span> Prestasi Belajar : (di halaman berikut)</div>
                <div class="item"><span class="no">3.</span> Keadaan Jasmani</div>
                <?php
                $yrs=[]; for($lvl=1;$lvl<=6;$lvl++){ $yrs[$lvl]=!empty($years[$lvl])?substr((string)$years[$lvl],0,4):'20..'; }
                if(empty($years[1])) $yrs[1]=substr((string)$activeYear,0,4);
                ?>
                <table class="bi-jasmani">
                    <tr><th rowspan="2">No</th><th rowspan="2">Keterangan</th><th colspan="6">Tahun</th></tr>
                    <tr><?php for($i=1;$i<=6;$i++) echo '<th>'.h($yrs[$i]).'</th>'; ?></tr>
                    <?php
                    $rows=[
                        ['Berat badan','berat_badan',' kg'],
                        ['Tinggi badan','tinggi_badan',' cm'],
                        ['Lingkar Kepala','lingkar_kepala',' cm'],
                        ['Penyakit','penyakit',''],
                        ['Kelainan jasmani','kelainan_jasmani',''],
                    ];
                    foreach($rows as $ri=>$row): [$label,$field,$suf]=$row; ?>
                    <tr><td><?=$ri+1?></td><td class="ket"><?=h($label)?></td>
                    <?php for($i=1;$i<=6;$i++):
                        $val=$i===1 ? $get([$field.'_1',$field]) : $get([$field.'_'.$i]);
                        $val=trim((string)$val);
                        echo '<td>'.($val!==''?h($val).($field!=='penyakit'&&$field!=='kelainan_jasmani'?h($suf):''):'-').'</td>';
                    endfor; ?>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <div class="photobox"><?php if($photo) echo '<img src="'.h($photo).'" onerror="this.style.display=\'none\'">'; ?></div>
        </div>

        <div class="section-title">E. BEA SISWA</div>
        <div class="item">• Jenis Bea Siswa : <?=h($get(['jenis_bea_siswa','beasiswa'],'-'))?></div>

        <div class="section-title">F. MENINGGALKAN SEKOLAH</div>
        <div class="item"><span class="no">1.</span> Tamat Belajar</div>
        <div class="sub"><span class="b">o</span> Tahun tamat : <?=h($get(['tahun_tamat'],'-'))?></div>
        <div class="sub"><span class="b">o</span> No. Ijazah : <?=h($get(['nomor_ijazah','no_ijazah'],'-'))?></div>
        <div class="sub"><span class="b">o</span> Melanjutkan ke sekolah : <?=h($get(['melanjutkan_ke_sekolah'],'-'))?><?php $mdi=$get(['melanjutkan_di']); if($mdi) echo ' di '.h($mdi); ?></div>
        <div class="item"><span class="no">2.</span> Pindah Sekolah</div>
        <div class="sub"><span class="b">o</span> Dari tingkat : <?=h($get(['pindah_dari_tingkat'],'-'))?></div>
        <div class="sub"><span class="b">o</span> Ke sekolah : <?=h($get(['pindah_ke_sekolah'],'-'))?></div>
        <div class="sub"><span class="b">o</span> Ke tingkat : <?=h($get(['pindah_ke_tingkat'],'-'))?></div>
        <div class="sub"><span class="b">o</span> Tanggal : <?=h(tgl_id($get(['tanggal_pindah'])) ?: '-')?></div>
        <div class="item"><span class="no">3.</span> Keluar Sekolah</div>
        <div class="sub"><span class="b">o</span> Tanggal : <?=h(tgl_id($get(['tanggal_keluar'])) ?: '-')?></div>
        <div class="sub"><span class="b">o</span> Alasan : <?=h($get(['alasan_keluar'],'-'))?></div>
        <div class="item" style="margin-top:10pt">• Catatan yang penting : <?=h($get(['catatan_penting','catatan_wali_kelas','catatan_wali','catatan'],'-'))?></div>
    </div>

    <!-- HALAMAN 3 -->
    <?php
    $subjectRows=[
        ['ppkn','PPKN'],['agama','Pendidikan Agama'],['bahasaindonesia','Bahasa Indonesia'],
        ['matematika','Matematika'],['ipa','Ilmu Pengetahuan Alam'],['ips','Ilmu Pengetahuan Sosial'],
        ['senibudaya','Seni Budaya'],['penjaskes','Penjaskes'],['bahasainggris','Bahasa Inggris'],['daerah','B. Daerah'],
    ];
    $abs=[];
    $sid=(int)$s['id_siswa'];
    $qa=mysqli_query($koneksi,"SELECT a.id_tahun_ajaran,ta.semester,a.status,COUNT(*) jml FROM absensi_siswa a LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran=a.id_tahun_ajaran WHERE a.id_siswa=$sid GROUP BY a.id_tahun_ajaran,ta.semester,a.status");
    if($qa) while($ar=mysqli_fetch_assoc($qa)) $abs[(int)$ar['id_tahun_ajaran']][strtolower((string)$ar['semester'])][strtolower((string)$ar['status'])]=(int)$ar['jml'];
    $taToCol=[];
    foreach($all as $n){$ta=(int)($n['id_tahun_ajaran']??0);$lvl=(int)($n['tingkat']??0);$sem=strtolower((string)($n['semester']??''));$sn=str_contains($sem,'genap')?2:1;if($lvl>=1&&$lvl<=6&&$ta)$taToCol[$lvl][$sn]=$ta;}
    function abshit($taToCol,$abs,$lvl,$sn){
        $ta=$taToCol[$lvl][$sn]??0; if(!$ta) return [0,0,0];
        $key=$sn===2?'genap':'gasal';
        return [$abs[$ta][$key]['sakit']??0,$abs[$ta][$key]['izin']??0,$abs[$ta][$key]['alpa']??0];
    }
    ?>
    <div class="bi-sheet p3">
        <p class="bi-title">PRESTASI BELAJAR</p>
        <table class="bi-prestasi">
            <tr><td class="left"><b>TAHUN AJARAN</b></td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><?=h($years[$lvl] ?? ($lvl===1?$activeYear:'..../....'))?></td><?php endfor; ?></tr>
            <tr><td class="left"><b>MATA PELAJARAN</b></td><td colspan="12">Nilai</td></tr>
            <tr><td></td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><b>Kelas <?=$lvl?></b></td><?php endfor; ?></tr>
            <tr><td></td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td>S.1</td><td>S.2</td><?php endfor; ?></tr>
            <?php foreach($subjectRows as $ri=>$row): [$key,$label]=$row; ?>
            <tr><td class="left"><?=$ri+1?>. <?=h($label)?></td>
            <?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem):
                $val=$map[$lvl][$sem][$key]??'';
                echo '<td>'.($val!==''?h($val):'').'</td>';
            endforeach; endfor; ?>
            </tr>
            <?php endforeach; ?>
            <tr><td class="left">11.</td><?php for($c=0;$c<12;$c++) echo '<td></td>'; ?></tr>
            <tr><td class="left">12.</td><?php for($c=0;$c<12;$c++) echo '<td></td>'; ?></tr>
            <tr class="grp"><td class="left">JUMLAH NILAI</td>
            <?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem):
                $vals=[]; foreach($subjectRows as $row){$z=$map[$lvl][$sem][$row[0]]??''; if($z!==''&&is_numeric($z))$vals[]=(float)$z;}
                echo '<td>'.($vals?number_format(array_sum($vals),2,',','.'):'').'</td>';
            endforeach; endfor; ?>
            </tr>
            <tr class="grp"><td class="left">Nilai rata-rata</td>
            <?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem):
                $vals=[]; foreach($subjectRows as $row){$z=$map[$lvl][$sem][$row[0]]??''; if($z!==''&&is_numeric($z))$vals[]=(float)$z;}
                echo '<td>'.($vals?number_format(array_sum($vals)/count($vals),2,',','.'):'').'</td>';
            endforeach; endfor; ?>
            </tr>
            <tr class="grp"><td class="left">RANGKING KELAS</td><?php for($lvl=1;$lvl<=6;$lvl++): $rk=$lvl===1||true?$get(['ranking_kelas','rangking_kelas']):''; ?><td colspan="2"><?=h($rk)?></td><?php endfor; ?></tr>
            <tr class="grp"><td class="left">LAIN-LAIN :</td><?php for($c=0;$c<12;$c++) echo '<td></td>'; ?></tr>
            <tr><td class="left">1. Kelakuan</td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><?=h($get(['kelakuan']))?></td><?php endfor; ?></tr>
            <tr><td class="left">2. Kerajinan</td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><?=h($get(['kerajinan']))?></td><?php endfor; ?></tr>
            <tr><td class="left">3. Kebersihan</td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><?=h($get(['kebersihan']))?></td><?php endfor; ?></tr>
            <tr class="grp"><td class="left">TIDAK HADIR :</td><?php for($c=0;$c<12;$c++) echo '<td></td>'; ?></tr>
            <tr><td class="left">- Sakit</td><?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem){ [$sk,,]=abshit($taToCol,$abs,$lvl,$sem); echo '<td>'.($sk?:'').'</td>'; } endfor; ?></tr>
            <tr><td class="left">- Izin</td><?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem){ [,$iz,]=abshit($taToCol,$abs,$lvl,$sem); echo '<td>'.($iz?:'').'</td>'; } endfor; ?></tr>
            <tr><td class="left">- Hal lain</td><?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem){ [,,$al]=abshit($taToCol,$abs,$lvl,$sem); echo '<td>'.($al?:'').'</td>'; } endfor; ?></tr>
            <tr class="grp"><td class="left">NAIK / TIDAK NAIK TINGKAT</td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><?=h($get(['status_naik_tingkat']))?></td><?php endfor; ?></tr>
        </table>
        <div class="ttd">
            Cigombong, <?=date('d-m-Y')?><br>
            Kepala Sekolah<br>
            <span class="nm"><?=h($kepsek_nama)?></span><br>
            NIP. <?=h($kepsek_nip)?>
        </div>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div></main>
</body></html>
