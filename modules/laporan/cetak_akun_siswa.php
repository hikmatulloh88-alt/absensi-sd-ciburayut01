<?php
require_once '../../config/auth.php';
wajib_login();
wajib_role('Admin','Operator');
require_once '../../config/database.php';
$school_id=function_exists('current_school_id')?current_school_id():1;
$school_ctx=function_exists('app_current_school')?app_current_school($koneksi):['nama_aplikasi'=>'SICIBU','nama_sekolah'=>'SDN CIBURAYUT 01'];
$nama_sekolah_ak=strtoupper(trim((string)($school_ctx['nama_sekolah']??'SDN CIBURAYUT 01')))?:'SDN CIBURAYUT 01';
$page_title=($school_ctx['nama_aplikasi']??'SICIBU').' — Cetak Akun Siswa';
$kelas_id=(int)($_GET['kelas']??0);
$kelas=[];
$q=mysqli_query($koneksi,"SELECT id_kelas,nama_kelas FROM kelas WHERE status='Aktif' AND school_id=$school_id ORDER BY tingkat,nama_kelas");
if($q) while($r=mysqli_fetch_assoc($q)) $kelas[]=$r;
$where="u.role='Siswa' AND u.status='Aktif' AND u.school_id=$school_id";
if($kelas_id>0) $where.=' AND s.id_kelas='.$kelas_id;
$sql="SELECT u.username,u.nama,u.password,s.nis,s.nisn,k.nama_kelas FROM users u LEFT JOIN siswa s ON s.id_siswa=u.id_siswa LEFT JOIN kelas k ON k.id_kelas=s.id_kelas WHERE $where ORDER BY k.tingkat,k.nama_kelas,u.nama";
$data=[];$q=mysqli_query($koneksi,$sql);if($q) while($r=mysqli_fetch_assoc($q)) $data[]=$r;
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
require_once '../../includes/header.php'; require_once '../../includes/sidebar.php';
?>
<style>
.ak-wrap{max-width:1250px;margin:auto;padding-bottom:35px}.ak-head{display:flex;justify-content:space-between;gap:15px;align-items:center;margin-bottom:18px}.ak-head h1{margin:0 0 5px;color:var(--play-text,#17233c)}.ak-head p{margin:0;color:var(--play-muted,#475569)}.ak-tools{background:var(--play-glass,#fff);border:1px solid var(--play-border,#e5edf6);border-radius:14px;padding:14px;margin-bottom:14px;display:flex;gap:10px;align-items:end;flex-wrap:wrap}.ak-tools label{display:block;font-size:12px;font-weight:700;margin-bottom:6px;color:var(--play-text,#334155)}.ak-tools select{height:40px;min-width:180px;border:1px solid var(--play-row-border,#dbe4ef);border-radius:9px;padding:0 10px;background:var(--play-input-bg,#fff);color:var(--play-text,#1e293b)}.btn{display:inline-flex;align-items:center;justify-content:center;border:0;border-radius:9px;padding:10px 14px;text-decoration:none;font-weight:700;cursor:pointer}.primary{background:var(--play-cta,#1671e8);color:#fff}.gray{background:rgba(148,163,184,0.16);color:var(--play-text,#334155);border:1px solid var(--play-row-border,#dbe4ef)}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.akun{background:var(--play-glass,#fff);border:1px solid var(--play-border,#e5edf6);border-radius:14px;padding:15px;box-shadow:var(--play-shadow,0 5px 18px rgba(15,35,70,.05));break-inside:avoid;page-break-inside:avoid}.akun h3{margin:0 0 9px;color:var(--play-text,#17233c);font-size:15px;line-height:1.25}.akun table{width:100%;border-collapse:collapse;font-size:12px}.akun td{padding:4px 0;border-bottom:1px solid var(--play-row-border,#f0f3f7);vertical-align:top;color:var(--play-text,#1e293b)}.akun tr:last-child td{border-bottom:0}.akun td:first-child{width:105px;color:var(--play-muted,#475569)}.pw{font-family:monospace;font-weight:800}.count{color:var(--play-muted,#475569);margin:7px 0 13px;font-size:13px}.print-title{display:none}
@media(max-width:750px){.grid{grid-template-columns:1fr}.ak-head{align-items:flex-start;flex-direction:column}}
@media print{
 @page{size:A4 portrait;margin:9mm 10mm}
 html,body{background:#fff!important;color:#000!important;margin:0!important;padding:0!important}
 body>header,body>nav,header,.navbar,.topbar,.sidebar,.app-sidebar,aside,body nav,.playful-orbs,.page-nav-bar,.top-right-tools,.app-toast-wrap,.mobile-menu-toggle,.ak-head,.count{display:none!important}
 .no-print{display:none!important}
 .main-content{margin:0!important;padding:0!important;width:100%!important;max-width:none!important;background:#fff!important}
 .ak-wrap{max-width:none!important;margin:0!important;padding:0!important}
 .print-title{display:block!important;text-align:center;margin:0 0 4.5mm;padding-bottom:2.5mm;border-bottom:1.5px solid #000}
 .print-title h2{margin:0;font-size:12pt;color:#000!important}.print-title p{margin:2px 0 0;font-size:8.5pt;color:#000!important}
 .grid{display:flex!important;flex-wrap:wrap!important;gap:4mm!important;align-items:stretch!important}
 .akun{width:calc(50% - 2.2mm)!important;min-height:46mm!important;height:auto!important;box-sizing:border-box!important;padding:3.5mm 4mm!important;border:1px solid #475569!important;border-radius:2mm!important;box-shadow:none!important;background:#fff!important;color:#000!important;break-inside:avoid!important;page-break-inside:avoid!important}
 .akun h3{font-size:10pt!important;margin:0 0 2mm!important;color:#000!important}
 .akun table{font-size:8.5pt!important;width:100%!important;border-collapse:collapse!important}
 .akun td{padding:1mm 0!important;border-bottom:1px solid #cbd5e1!important;background:#fff!important;color:#000!important}
 .akun tr:last-child td{border-bottom:0!important}
 .akun td:first-child{width:26mm!important;font-weight:600!important}
}
</style>
<main class="main-content"><div class="ak-wrap">
<div class="print-title"><h2>DAFTAR KARTU AKUN SISWA</h2><p><?=h($nama_sekolah_ak)?></p></div>
<div class="ak-head no-print"><div><h1>👨‍🎓 Cetak Akun Siswa</h1><p>Username menggunakan NIS dan password awal menggunakan NISN.</p></div><button class="btn primary no-print" onclick="window.print()">🖨️ Cetak Semua</button></div>
<form class="ak-tools no-print" method="get"><div><label>Kelas</label><select name="kelas"><option value="0">Semua Kelas</option><?php foreach($kelas as $k): ?><option value="<?=h($k['id_kelas'])?>" <?=$kelas_id==(int)$k['id_kelas']?'selected':''?>><?=h($k['nama_kelas'])?></option><?php endforeach;?></select></div><button class="btn primary">Tampilkan</button><a class="btn gray" href="cetak_akun_siswa.php">Reset</a></form>
<div class="count no-print"><?=count($data)?> akun siswa ditemukan.</div>
<div class="grid"><?php foreach($data as $r): ?><div class="akun"><h3>👨‍🎓 <?=h($r['nama'] ?: 'Siswa')?></h3><table><tr><td>Kelas</td><td><?=h($r['nama_kelas'] ?: '-')?></td></tr><tr><td>NIS</td><td><?=h($r['nis'] ?: '-')?></td></tr><tr><td>NISN</td><td><?=h($r['nisn'] ?: '-')?></td></tr><tr><td>Username</td><td><strong><?=h($r['username'])?></strong></td></tr><tr><td>Password awal</td><td class="pw"><?=h($r['nisn'] ?: 'Tidak tersedia')?></td></tr></table></div><?php endforeach;?></div>
<?php if(!$data): ?><div class="akun">Belum ada akun siswa aktif.</div><?php endif; ?></div></main></body></html>
