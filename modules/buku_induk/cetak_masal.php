<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator');
require_once "../../config/database.php";
require_once "../../config/tahun_ajaran.php";
require_once "../../includes/ui_helper.php";

$menu_aktif = 'buku_induk_masal';
$page_title = 'Cetak Buku Induk (Format S-4) - SDN Ciburayut 01';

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

/* Info Sekolah & Kepala Sekolah */
$sekolah_nama = 'SD NEGERI CIBURAYUT 01';
$sekolah_alamat = 'Kp. Ciburayut, Kec. Cigombong, Kab. Bogor, Jawa Barat';
$sekolah_npsn = '-';
$qsek = @mysqli_query($koneksi, "SELECT * FROM sekolah LIMIT 1");
if ($qsek && ($rsek = mysqli_fetch_assoc($qsek))) {
    if (!empty($rsek['nama_sekolah'])) $sekolah_nama = strtoupper(trim((string)$rsek['nama_sekolah']));
    $al = trim((string)($rsek['alamat'] ?? $rsek['alamat_sekolah'] ?? ''));
    if ($al !== '') $sekolah_alamat = $al;
    if (!empty($rsek['npsn'])) $sekolah_npsn = trim((string)$rsek['npsn']);
}

$kepsek_nama='Solihat, S.Pd, MM'; $kepsek_nip='196910161992122002';
$qks=mysqli_query($koneksi,"SELECT nama,nip FROM guru WHERE jabatan LIKE '%Kepala Sekolah%' AND status='Aktif' ORDER BY id_guru DESC LIMIT 1");
if($qks && ($rks=mysqli_fetch_assoc($qks))){
    if(!empty($rks['nama'])) $kepsek_nama=$rks['nama'];
    if(!empty($rks['nip'])) $kepsek_nip=$rks['nip'];
}
$kepsek_nama = sicibu_format_nama_gelar($kepsek_nama);

$id_kelas=(int)($_GET['id_kelas']??0);
$id_siswa_cetak=(int)($_GET['id_siswa']??0);
$perorangan = $id_siswa_cetak > 0;
$massal = ($_GET['massal'] ?? '') === '1';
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

$bi=[]; $bi_cols=[];
$qbi=mysqli_query($koneksi,"SHOW COLUMNS FROM buku_induk");
if($qbi) while($r=mysqli_fetch_assoc($qbi)) $bi_cols[$r['Field']]=true;
if($siswa){
    $ids=implode(',',array_map(fn($x)=>(int)$x['id_siswa'],$siswa));
    $qb=mysqli_query($koneksi,"SELECT * FROM buku_induk WHERE id_siswa IN ($ids)");
    if($qb) while($r=mysqli_fetch_assoc($qb)) $bi[(int)$r['id_siswa']]=$r;
}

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
/* ---------- Screen UI (Modern Glassmorphism) ---------- */
.bi-page { max-width: 1220px; margin: 0 auto; }
.bi-ui-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 20px; }
.bi-ui-head h1 { margin: 0 0 4px; font-size: 26px; font-weight: 800; color: #f8fafc; }
.bi-ui-head p { margin: 0; color: rgba(226,232,240,0.72); font-size: 14px; }
.bi-glass-panel { padding: 20px; margin-bottom: 18px; }
.bi-filters { display: grid; grid-template-columns: 1fr auto; gap: 14px; align-items: end; }
.bi-lbl { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: rgba(226,232,240,0.82); margin-bottom: 7px; }
.bi-fc { width: 100%; height: 42px; border: 1px solid rgba(255,255,255,0.18); border-radius: 12px; padding: 0 12px; background: rgba(15,23,42,0.65); color: #f8fafc; font-size: 13.5px; }
.bi-fc option { background: #0f172a; color: #f8fafc; }
.bi-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 42px; border: 0; border-radius: 12px; padding: 0 18px; font-weight: 700; font-size: 13.5px; cursor: pointer; text-decoration: none; color: #fff; background: linear-gradient(135deg, #06b6d4, #6366f1); box-shadow: 0 10px 24px rgba(6,182,212,0.28); }
.bi-btn:hover { filter: brightness(1.08); }
.bi-info { padding: 14px 16px; background: rgba(34,211,238,0.12); border: 1px solid rgba(34,211,238,0.32); border-radius: 14px; color: #cffafe; font-size: 13.5px; line-height: 1.5; }
.bi-student-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 10px; }
.bi-student-item { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 11px 14px; border: 1px solid rgba(255,255,255,0.12); border-radius: 14px; background: rgba(255,255,255,0.04); }
.bi-student-item b { display: block; color: #f8fafc; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-size: 13.5px; }
.bi-student-item small { color: rgba(203,213,225,0.70); font-size: 12px; }

/* ---------- Official Format S-4 Paper Layout ---------- */
.s4-sheet {
  position: relative;
  width: 210mm;
  min-height: 297mm;
  margin: 0 auto 24px;
  background: #ffffff;
  padding: 12mm 14mm;
  box-sizing: border-box;
  font-family: 'Times New Roman', Times, serif;
  font-size: 10pt;
  line-height: 1.32;
  color: #000000;
  border-radius: 8px;
  box-shadow: 0 24px 60px rgba(2,6,23,0.50);
  page-break-after: always;
  break-after: page;
}
.s4-sheet.p3 {
  width: 297mm;
  min-height: 210mm;
  padding: 10mm 12mm;
  font-size: 9.2pt;
}
.s4-top-tag {
  position: absolute;
  top: 10mm;
  right: 14mm;
  border: 1.5px solid #000;
  padding: 2px 9px;
  font-weight: 700;
  font-size: 9.5pt;
  letter-spacing: 0.4px;
}
.s4-kop {
  text-align: center;
  border-bottom: 3px double #000;
  padding-bottom: 7px;
  margin-bottom: 10px;
}
.s4-kop .instansi { font-size: 10.5pt; font-weight: 700; text-transform: uppercase; }
.s4-kop .sekolah { font-size: 14pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; margin: 1px 0; }
.s4-kop .alamat { font-size: 9pt; }
.s4-doc-title {
  text-align: center;
  font-size: 12.5pt;
  font-weight: 700;
  text-transform: uppercase;
  text-decoration: underline;
  margin: 8px 0 3px;
}
.s4-doc-sub {
  text-align: center;
  font-size: 9.5pt;
  margin: 0 0 10px;
}
.s4-doc-sub span { margin: 0 12px; }

.s4-sec {
  font-weight: 700;
  font-size: 10pt;
  text-transform: uppercase;
  background: #f1f5f9;
  border: 1px solid #000;
  padding: 4px 8px;
  margin: 9px 0 5px;
}
.s4-bio-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 31mm;
  gap: 6mm;
  align-items: start;
}
.s4-photo {
  width: 30mm;
  height: 40mm;
  border: 1px solid #000;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 8.5pt;
  color: #555;
  overflow: hidden;
  background: #fff;
}
.s4-photo img { width: 100%; height: 100%; object-fit: cover; }

.s4-tbl {
  width: 100%;
  border-collapse: collapse;
  table-layout: fixed;
  margin-bottom: 4px;
}
.s4-tbl td, .s4-tbl th {
  border: 1px solid #000;
  padding: 3.5px 6px;
  vertical-align: top;
  word-wrap: break-word;
  overflow-wrap: anywhere;
}
.s4-tbl th {
  background: #f1f5f9;
  font-weight: 700;
  text-align: center;
}
.s4-tbl td.no { width: 32px; text-align: center; padding-left: 2px; padding-right: 2px; white-space: nowrap; }
.s4-tbl td.lbl { width: 37%; font-weight: 600; }
.s4-tbl td.sep { width: 14px; text-align: center; padding-left: 2px; padding-right: 2px; }

.s4-two-col {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 5mm;
}
.s4-two-col .s4-tbl td.lbl { width: 36%; }

.s4-list { margin: 4px 0 6px; padding-left: 18px; }
.s4-list li { margin-bottom: 2px; }
.s4-sublist { margin: 2px 0 5px 14px; }
.s4-subrow { display: flex; gap: 6px; margin-bottom: 2px; }
.s4-subrow .k { width: 175px; flex-shrink: 0; }

.s4-jasmani th, .s4-jasmani td { text-align: center; padding: 3px 4px; font-size: 9pt; }
.s4-jasmani td.left { text-align: left; }

.s4-prestasi th, .s4-prestasi td { border: 1px solid #000; padding: 2.8px 4px; text-align: center; font-size: 8.6pt; }
.s4-prestasi td.left { text-align: left; }
.s4-prestasi tr.grp td { background: #f1f5f9; font-weight: 700; }

.s4-sign {
  margin-top: 12px;
  display: flex;
  justify-content: flex-end;
  font-size: 9.8pt;
}
.s4-sign-box { width: 230px; text-align: left; }
.s4-sign-space { height: 46px; }

@media screen and (max-width: 900px) {
  .bi-filters, .s4-two-col, .s4-bio-grid { grid-template-columns: 1fr; }
}
@media print {
  @page { size: A4 portrait; margin: 0; }
  html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; color: #000 !important; }
  body::before { display: none !important; }
  .sidebar, .no-print, .bi-ui-head, .bi-glass-panel, .page-nav-bar, .global-ta, .app-notif, .mobile-menu-toggle { display: none !important; }
  .main-content { margin: 0 !important; padding: 0 !important; }
  .bi-page { max-width: none !important; }
  .s4-sheet {
    width: 100% !important;
    max-width: 210mm !important;
    min-height: 0 !important;
    height: auto !important;
    margin: 0 auto !important;
    padding: 8mm 10mm !important;
    box-sizing: border-box !important;
    font-size: 9.2pt !important;
    line-height: 1.24 !important;
    border-radius: 0 !important;
    box-shadow: none !important;
    page-break-after: always !important;
    break-after: page !important;
    overflow: visible !important;
  }
  .s4-sheet .s4-bio-grid { display: grid !important; grid-template-columns: minmax(0, 1fr) 31mm !important; gap: 5mm !important; }
  .s4-sheet .s4-two-col { display: grid !important; grid-template-columns: 1fr 1fr !important; gap: 4mm !important; }
  .s4-sheet .s4-tbl td, .s4-sheet .s4-tbl th { padding: 2.5px 5px !important; }
  .s4-sheet .s4-tbl td.no { padding: 2.5px 2px !important; }
  .s4-sheet .s4-sec { margin: 6px 0 4px !important; padding: 3px 7px !important; font-size: 9.5pt !important; }
  .s4-sheet .s4-kop { padding-bottom: 5px !important; margin-bottom: 6px !important; }
  .s4-sheet .s4-doc-title { margin: 5px 0 2px !important; }
  .s4-sheet .s4-doc-sub { margin-bottom: 6px !important; }
  .s4-sheet.p3 {
    width: 100% !important;
    max-width: 210mm !important;
    min-height: 0 !important;
    height: auto !important;
    padding: 8mm 10mm !important;
    box-sizing: border-box !important;
    font-size: 7.5pt !important;
  }
  .s4-sheet.p3 .s4-top-tag {
    position: static;
    display: inline-block;
    float: right;
    margin-bottom: 4px;
    font-size: 8pt;
  }
  .s4-sheet.p3 .s4-doc-title {
    font-size: 10.5pt !important;
    clear: both;
  }
  .s4-sheet.p3 .s4-prestasi {
    width: 100% !important;
    table-layout: fixed !important;
  }
  .s4-sheet.p3 .s4-prestasi td.left {
    width: 135px !important;
  }
  .s4-sheet.p3 .s4-prestasi th,
  .s4-sheet.p3 .s4-prestasi td {
    font-size: 7.2pt !important;
    padding: 2px 2px !important;
  }
  .s4-sheet:last-child { page-break-after: auto !important; break-after: auto !important; }
}
</style>

<main class="main-content"><div class="bi-page">
<?php if(!$perorangan): ?>
<div class="bi-ui-head no-print">
  <div>
    <h1>📖 Cetak Buku Induk Siswa (Format S-4)</h1>
    <p>Dokumen resmi Buku Induk Peserta Didik (3 halaman A4 per siswa sesuai standar Format S-4).</p>
  </div>
  <?php if($siswa): ?>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <?php if(!$perorangan && !$massal && count($siswa) > 1): ?>
        <a class="bi-btn" style="background:linear-gradient(135deg,#6366f1,#8b5cf6)" href="cetak_masal.php?id_kelas=<?= (int)$id_kelas; ?>&amp;massal=1&amp;auto_print=1">🖨️ Cetak Semua (1 Kelas — <?= count($siswa); ?> Siswa)</a>
      <?php endif; ?>
      <button type="button" class="bi-btn" onclick="cetakS4('all')">🖨️ Cetak <?= (!$perorangan && !$massal && count($siswa) > 1) ? '1 Siswa Pratinjau' : 'Semua (3 Hal.)'; ?></button>
      <button type="button" class="bi-btn" style="background:rgba(255,255,255,0.10);border:1px solid rgba(255,255,255,0.22);box-shadow:none" onclick="cetakS4('portrait')">📄 Hal. 1–2 (Portrait)</button>
      <button type="button" class="bi-btn" style="background:linear-gradient(135deg,#8b5cf6,#ec4899)" onclick="cetakS4('landscape')">📐 Hal. 3 Nilai (Landscape Penuh)</button>
    </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="bi-glass-panel glass no-print" style="<?=$perorangan?'display:none':''?>">
  <form method="get" id="formPilihKelas">
    <div class="bi-filters">
      <div>
        <label class="bi-lbl">Pilih Kelas</label>
        <select class="bi-fc" name="id_kelas" onchange="document.getElementById('formPilihKelas').submit()">
          <option value="0">-- Pilih Kelas --</option>
          <?php foreach($kelas as $k): $jml=0; $qj=mysqli_query($koneksi,"SELECT COUNT(*) jml FROM siswa WHERE id_kelas=".(int)$k['id_kelas']." AND status_siswa='Aktif'"); if($qj&&($rj=mysqli_fetch_assoc($qj)))$jml=(int)$rj['jml']; ?>
          <option value="<?=h($k['id_kelas'])?>" <?=$id_kelas===(int)$k['id_kelas']?'selected':''?>><?=h(sicibu_format_kelas((string)$k['nama_kelas']))?><?php if(!empty($k['nama_wali_kelas']))echo' — '.h(sicibu_format_nama_gelar((string)$k['nama_wali_kelas']));?> (<?=$jml?> siswa)</option>
          <?php endforeach;?>
        </select>
      </div>
      <button class="bi-btn" type="submit">🔎 Tampilkan</button>
    </div>
  </form>
</div>

<?php if(!$kelas): ?>
  <div class="bi-glass-panel glass"><div class="bi-info">Belum ada kelas aktif pada database.</div></div>
<?php elseif(!$id_kelas): ?>
  <div class="bi-glass-panel glass"><div class="bi-info">Pilih <strong>Kelas</strong> terlebih dahulu. Setiap siswa akan dicetak tepat 3 halaman resmi sesuai <strong>Format S-4 Buku Induk Siswa</strong>.</div></div>
<?php elseif(!$siswa): ?>
  <div class="bi-glass-panel glass"><div class="bi-info">Kelas <?=h($kelas_terpilih['nama_kelas']??'')?> belum memiliki siswa aktif.</div></div>
<?php else: ?>
  <?php if($perorangan): ?>
    <div class="bi-glass-panel glass no-print" style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px">
      <div class="bi-info" style="flex:1"><strong>📖 Buku Induk Format S-4 (Perorangan)</strong> — <?=h($siswa[0]['nama_siswa']??'')?></div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="button" class="bi-btn" onclick="cetakS4('all')">🖨️ Cetak Semua (3 Hal.)</button>
        <button type="button" class="bi-btn" style="background:rgba(255,255,255,0.10);border:1px solid rgba(255,255,255,0.22);box-shadow:none" onclick="cetakS4('portrait')">📄 Hal. 1–2</button>
        <button type="button" class="bi-btn" style="background:linear-gradient(135deg,#8b5cf6,#ec4899)" onclick="cetakS4('landscape')">📐 Hal. 3 (Landscape)</button>
      </div>
    </div>
  <?php else: ?>
    <div class="bi-glass-panel glass no-print">
      <div class="bi-info" style="margin-bottom:14px">
        <strong><?=count($siswa)?> siswa aktif</strong> — <?=h(sicibu_format_kelas((string)($kelas_terpilih['nama_kelas']??'')))?><?php if(!empty($kelas_terpilih['nama_wali_kelas']))echo' — Wali Kelas: '.h(sicibu_format_nama_gelar((string)$kelas_terpilih['nama_wali_kelas']));?>.
        <?php if(!$perorangan && !$massal && count($siswa) > 1): ?>
          <div style="margin-top:4px;font-size:12.5px">👁️ Pratinjau di bawah menampilkan <strong>1 siswa pertama (<?= h($siswa[0]['nama_siswa']); ?>)</strong> agar halaman ringan. Klik <strong>Cetak Semua (1 Kelas)</strong> atau tombol cetak perorangan di bawah.</div>
        <?php endif; ?>
      </div>
      <div class="bi-lbl" style="margin-bottom:8px">👨‍🎓 Cetak Perorangan</div>
      <div class="bi-student-grid">
      <?php foreach($siswa as $sx): ?>
        <div class="bi-student-item">
          <div style="min-width:0">
            <b><?=h($sx['nama_siswa'])?></b>
            <small>NIS: <?=h($sx['nis']?:'-')?> · NISN: <?=h($sx['nisn']?:'-')?></small>
          </div>
          <a class="bi-btn" style="height:34px;padding:0 12px;font-size:12px" target="_blank" href="cetak_masal.php?id_kelas=<?= (int)$id_kelas ?>&id_siswa=<?= (int)$sx['id_siswa']?>">🖨️ Cetak</a>
        </div>
      <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

<div class="print-only">
<?php
$render_siswa_s4 = (!$perorangan && !$massal && count($siswa) > 1) ? [$siswa[0]] : $siswa;
foreach($render_siswa_s4 as $s):
    $book=$bi[(int)$s['id_siswa']]??[];
    $d=array_merge($s,$book);
    $get=function($keys,$default='-')use($d){return v($d,$keys,$default);};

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

    $jk=$get(['jenis_kelamin'],'')==='P'?'Perempuan':($get(['jenis_kelamin'],'')==='L'?'Laki-laki':'-');
    ?>

    <!-- HALAMAN 1: FORMAT S-4 (I s.d. V) -->
    <div class="s4-sheet p1">
        <div class="s4-top-tag">FORMAT S-4</div>
        <div class="s4-kop">
            <div class="instansi">PEMERINTAH KABUPATEN BOGOR • DINAS PENDIDIKAN</div>
            <div class="sekolah"><?=h($sekolah_nama)?></div>
            <div class="alamat"><?=h($sekolah_alamat)?> · NPSN: <?=h($sekolah_npsn)?></div>
        </div>
        <div class="s4-doc-title">BUKU INDUK PESERTA DIDIK</div>
        <div class="s4-doc-sub">
            <span>Nomor Induk / NIS: <b><?=h($get(['nis']))?></b></span>
            <span>NISN: <b><?=h($get(['nisn']))?></b></span>
            <span>Rombel: <b><?=h($get(['nama_kelas'],$kelas_terpilih['nama_kelas']??'-'))?></b></span>
        </div>

        <div class="s4-sec">I. KETERANGAN TENTANG DIRI PESERTA DIDIK</div>
        <div class="s4-bio-grid">
            <table class="s4-tbl">
                <tr><td class="no">1</td><td class="lbl">Nama Lengkap</td><td class="sep">:</td><td><b><?=h($get(['nama_siswa']))?></b></td></tr>
                <tr><td class="no">2</td><td class="lbl">Nama Panggilan</td><td class="sep">:</td><td><?=h(first_name($get(['nama_siswa'],'')) ?: '-')?></td></tr>
                <tr><td class="no">3</td><td class="lbl">Jenis Kelamin</td><td class="sep">:</td><td><?=h($jk)?></td></tr>
                <tr><td class="no">4</td><td class="lbl">Tempat &amp; Tanggal Lahir</td><td class="sep">:</td><td><?=h($get(['tempat_lahir']))?>, <?=h(tgl_id($get(['tanggal_lahir'],'')) ?: '-')?></td></tr>
                <tr><td class="no">5</td><td class="lbl">NIK / No. Akta Kelahiran</td><td class="sep">:</td><td><?=h($get(['nik']))?> / <?=h($get(['no_registrasi_akta_lahir','no_akta']))?></td></tr>
                <tr><td class="no">6</td><td class="lbl">Agama</td><td class="sep">:</td><td><?=h($get(['agama']))?></td></tr>
                <tr><td class="no">7</td><td class="lbl">Kewarganegaraan</td><td class="sep">:</td><td><?=h($get(['kewarganegaraan'],'Indonesia'))?></td></tr>
                <tr><td class="no">8</td><td class="lbl">Anak ke / Jml Saudara Kandung</td><td class="sep">:</td><td><?=h($get(['anak_ke']))?> / <?=h($get(['jml_saudara_kandung']))?></td></tr>
                <tr><td class="no">9</td><td class="lbl">Status Anak (Yatim/Piatu)</td><td class="sep">:</td><td><?=h($get(['status_anak']))?></td></tr>
                <tr><td class="no">10</td><td class="lbl">Bahasa Sehari-hari di Rumah</td><td class="sep">:</td><td><?=h($get(['bahasa_keluarga'],'Indonesia / Daerah'))?></td></tr>
            </table>
            <div class="s4-photo">
                <?php if($photo): ?><img src="<?=h($photo)?>" onerror="this.parentNode.innerHTML='Foto 3x4'"><?php else: ?>Foto 3x4<?php endif; ?>
            </div>
        </div>

        <div class="s4-sec">II. KETERANGAN TEMPAT TINGGAL</div>
        <table class="s4-tbl">
            <tr><td class="no">11</td><td class="lbl">Alamat Lengkap</td><td class="sep">:</td><td><?=h($get(['alamat']))?></td></tr>
            <tr><td class="no">12</td><td class="lbl">Nomor Telepon / HP / WA</td><td class="sep">:</td><td><?=h($get(['no_wa_aktif','hp','telepon']))?></td></tr>
            <tr><td class="no">13</td><td class="lbl">Bertempat Tinggal Pada</td><td class="sep">:</td><td><?=h($get(['jenis_tinggal'],'Orang Tua'))?></td></tr>
            <tr><td class="no">14</td><td class="lbl">Jarak Tempat Tinggal ke Sekolah</td><td class="sep">:</td><td><?=h($get(['jarak_rumah_ke_sekolah','jarak_rumah_km']))?> km</td></tr>
        </table>

        <div class="s4-sec">III. KETERANGAN KESEHATAN</div>
        <table class="s4-tbl">
            <tr><td class="no">15</td><td class="lbl">Golongan Darah</td><td class="sep">:</td><td><?=h($get(['golongan_darah']))?></td></tr>
            <tr><td class="no">16</td><td class="lbl">Penyakit yang Pernah Diderita</td><td class="sep">:</td><td><?=h($get(['penyakit_pernah_diderita','penyakit_1']))?></td></tr>
            <tr><td class="no">17</td><td class="lbl">Kelainan Jasmani / Fisik</td><td class="sep">:</td><td><?=h($get(['kelainan_jasmani','kelainan_jasmani_1']))?></td></tr>
        </table>

        <div class="s4-sec">IV. KETERANGAN TENTANG ORANG TUA KANDUNG / WALI</div>
        <div class="s4-two-col">
            <table class="s4-tbl">
                <tr><th colspan="3">AYAH KANDUNG</th></tr>
                <tr><td class="lbl">Nama Lengkap</td><td class="sep">:</td><td><?=h($get(['nama_ayah']))?></td></tr>
                <tr><td class="lbl">NIK</td><td class="sep">:</td><td><?=h($get(['ayah_nik']))?></td></tr>
                <tr><td class="lbl">Pendidikan</td><td class="sep">:</td><td><?=h($get(['ayah_pendidikan']))?></td></tr>
                <tr><td class="lbl">Pekerjaan</td><td class="sep">:</td><td><?=h($get(['ayah_pekerjaan']))?></td></tr>
            </table>
            <table class="s4-tbl">
                <tr><th colspan="3">IBU KANDUNG</th></tr>
                <tr><td class="lbl">Nama Lengkap</td><td class="sep">:</td><td><?=h($get(['nama_ibu']))?></td></tr>
                <tr><td class="lbl">NIK</td><td class="sep">:</td><td><?=h($get(['ibu_nik']))?></td></tr>
                <tr><td class="lbl">Pendidikan</td><td class="sep">:</td><td><?=h($get(['ibu_pendidikan']))?></td></tr>
                <tr><td class="lbl">Pekerjaan</td><td class="sep">:</td><td><?=h($get(['ibu_pekerjaan']))?></td></tr>
            </table>
        </div>
        <table class="s4-tbl" style="margin-top:4px">
            <tr><th colspan="3">WALI PESERTA DIDIK (Bila Tidak Tinggal Bersama Orang Tua)</th></tr>
            <tr><td class="lbl" style="width:28%">Nama Lengkap Wali</td><td class="sep">:</td><td><?=h($get(['nama_wali']))?> (NIK: <?=h($get(['wali_nik']))?>)</td></tr>
            <tr><td class="lbl">Pendidikan / Pekerjaan</td><td class="sep">:</td><td><?=h($get(['wali_pendidikan']))?> / <?=h($get(['wali_pekerjaan']))?></td></tr>
        </table>
    </div>

    <!-- HALAMAN 2: FORMAT S-4 (V, VI, VII) -->
    <div class="s4-sheet p2">
        <div class="s4-top-tag">FORMAT S-4 (Hal. 2)</div>
        <div class="s4-sec" style="margin-top:0">V. KETERANGAN PENDIDIKAN SEBELUMNYA</div>
        <div class="s4-sublist">
            <div><b>1. Masuk Menjadi Siswa Baru Tingkat I</b></div>
            <div class="s4-subrow"><span class="k">a. Asal Siswa / PAUD / TK</span><span>: <?=h($get(['nama_paud','asal_siswa','asal_sekolah','sekolah_asal']))?></span></div>
            <div class="s4-subrow"><span class="k">b. Alamat Asal</span><span>: <?=h($get(['alamat_asal','alamat_paud']))?></span></div>
            <div class="s4-subrow"><span class="k">c. Tanggal &amp; No. STTB / Ijazah</span><span>: <?=h($get(['tanggal_nomor_ijazah','nomor_ijazah','no_ijazah']))?></span></div>
            <div style="margin-top:4px"><b>2. Pindahan dari Sekolah Lain</b></div>
            <div class="s4-subrow"><span class="k">a. Nama Sekolah Asal</span><span>: <?=h($get(['nama_sekolah_asal','asal_sekolah','sekolah_asal']))?></span></div>
            <div class="s4-subrow"><span class="k">b. Dari Tingkat / Diterima Tgl</span><span>: <?=h($get(['dari_tingkat']))?> / <?=h(tgl_id($get(['diterima_tanggal'],'')) ?: '-')?> (Di Tingkat: <?=h($get(['di_tingkat']))?>)</span></div>
        </div>

        <div class="s4-sec">VI. KETERANGAN PERKEMBANGAN PESERTA DIDIK</div>
        <div style="font-weight:700;margin:4px 0">1. Keadaan Jasmani (Tinggi, Berat Badan &amp; Kesehatan Berkala)</div>
        <?php
        $yrs=[]; for($lvl=1;$lvl<=6;$lvl++){ $yrs[$lvl]=!empty($years[$lvl])?substr((string)$years[$lvl],0,4):'20..'; }
        if(empty($years[1])) $yrs[1]=substr((string)$activeYear,0,4);
        ?>
        <table class="s4-tbl s4-jasmani">
            <tr><th rowspan="2" style="width:28px">No</th><th rowspan="2" style="width:155px">Aspek Kesehatan</th><th colspan="6">Kelas / Tahun</th></tr>
            <tr><?php for($i=1;$i<=6;$i++) echo '<th>Kls '.$i.' ('.h($yrs[$i]).')</th>'; ?></tr>
            <?php
            $rows=[
                ['Berat Badan','berat_badan',' kg'],
                ['Tinggi Badan','tinggi_badan',' cm'],
                ['Lingkar Kepala','lingkar_kepala',' cm'],
                ['Penyakit','penyakit',''],
                ['Kelainan Jasmani','kelainan_jasmani',''],
            ];
            foreach($rows as $ri=>$row): [$label,$field,$suf]=$row; ?>
            <tr><td><?=$ri+1?></td><td class="left"><?=h($label)?></td>
            <?php for($i=1;$i<=6;$i++):
                $val=$i===1 ? $get([$field.'_1',$field],'') : $get([$field.'_'.$i],'');
                $val=trim((string)$val);
                echo '<td>'.($val!==''?h($val).($field!=='penyakit'&&$field!=='kelainan_jasmani'?h($suf):''):'-').'</td>';
            endfor; ?>
            </tr>
            <?php endforeach; ?>
        </table>

        <table class="s4-tbl" style="margin-top:6px">
            <tr><td class="no">2</td><td class="lbl">Prestasi Belajar</td><td class="sep">:</td><td>Tercatat pada Halaman 3 (Daftar Nilai Kelas I s.d. VI)</td></tr>
            <tr><td class="no">3</td><td class="lbl">Jenis Bea Siswa yang Diterima</td><td class="sep">:</td><td><?=h($get(['jenis_bea_siswa','beasiswa']))?></td></tr>
            <tr><td class="no">4</td><td class="lbl">Catatan Khusus / Prestasi</td><td class="sep">:</td><td><?=h($get(['prestasi','catatan_penting','catatan_wali_kelas','catatan_wali','catatan']))?></td></tr>
        </table>

        <div class="s4-sec">VII. MENINGGALKAN SEKOLAH (TAMAT BELAJAR / MUTASI KELUAR)</div>
        <table class="s4-tbl">
            <tr><th colspan="4" style="text-align:left">1. Tamat Belajar / Lulus</th></tr>
            <tr><td class="no">a</td><td class="lbl">Tahun Tamat</td><td class="sep">:</td><td><?=h($get(['tahun_tamat']))?></td></tr>
            <tr><td class="no">b</td><td class="lbl">Nomor Seri Ijazah / STTB</td><td class="sep">:</td><td><?=h($get(['nomor_ijazah','no_ijazah']))?></td></tr>
            <tr><td class="no">c</td><td class="lbl">Melanjutkan ke Sekolah</td><td class="sep">:</td><td><?=h($get(['melanjutkan_ke_sekolah']))?><?php $mdi=$get(['melanjutkan_di'],''); if($mdi) echo ' ('.h($mdi).')'; ?></td></tr>
            <tr><th colspan="4" style="text-align:left">2. Pindah / Keluar Sekolah</th></tr>
            <tr><td class="no">a</td><td class="lbl">Pindah dari / ke Tingkat</td><td class="sep">:</td><td>Dari kelas <?=h($get(['pindah_dari_tingkat']))?> ke kelas <?=h($get(['pindah_ke_tingkat']))?></td></tr>
            <tr><td class="no">b</td><td class="lbl">Sekolah Tujuan</td><td class="sep">:</td><td><?=h($get(['pindah_ke_sekolah']))?></td></tr>
            <tr><td class="no">c</td><td class="lbl">Tanggal Pindah / Keluar</td><td class="sep">:</td><td><?=h(tgl_id($get(['tanggal_pindah'],'')) ?: tgl_id($get(['tanggal_keluar'],'')) ?: '-')?></td></tr>
            <tr><td class="no">d</td><td class="lbl">Alasan Pindah / Keluar</td><td class="sep">:</td><td><?=h($get(['alasan_keluar']))?></td></tr>
        </table>
    </div>

    <!-- HALAMAN 3: FORMAT S-4 PRESTASI BELAJAR (LANDSCAPE) -->
    <?php
    $subjectRows=[
        ['ppkn','Pendidikan Pancasila / PPKn'],['agama','Pendidikan Agama & Budi Pekerti'],['bahasaindonesia','Bahasa Indonesia'],
        ['matematika','Matematika'],['ipa','IPAS / IPA'],['ips','Ilmu Pengetahuan Sosial'],
        ['senibudaya','Seni Budaya'],['penjaskes','PJOK'],['bahasainggris','Bahasa Inggris'],['daerah','Bahasa Daerah'],
    ];
    $abs=[];
    $sid=(int)$s['id_siswa'];
    $qa=@mysqli_query($koneksi,"SELECT a.id_tahun_ajaran,ta.semester,a.status,COUNT(*) jml FROM absensi_siswa a LEFT JOIN tahun_ajaran ta ON ta.id_tahun_ajaran=a.id_tahun_ajaran WHERE a.id_siswa=$sid GROUP BY a.id_tahun_ajaran,ta.semester,a.status");
    if($qa) while($ar=mysqli_fetch_assoc($qa)) $abs[(int)$ar['id_tahun_ajaran']][strtolower((string)$ar['semester'])][strtolower((string)$ar['status'])]=(int)$ar['jml'];
    $taToCol=[];
    foreach($all as $n){$ta=(int)($n['id_tahun_ajaran']??0);$lvl=(int)($n['tingkat']??0);$sem=strtolower((string)($n['semester']??''));$sn=str_contains($sem,'genap')?2:1;if($lvl>=1&&$lvl<=6&&$ta)$taToCol[$lvl][$sn]=$ta;}
    if (!function_exists('abshit')) {
        function abshit($taToCol,$abs,$lvl,$sn){
            $ta=$taToCol[$lvl][$sn]??0; if(!$ta) return [0,0,0];
            $key=$sn===2?'genap':'gasal';
            return [$abs[$ta][$key]['sakit']??0,$abs[$ta][$key]['izin']??0,$abs[$ta][$key]['alpa']??0];
        }
    }
    ?>
    <div class="s4-sheet p3">
        <div class="s4-top-tag">FORMAT S-4 (Hal. 3)</div>
        <div class="s4-doc-title" style="margin-top:0">DAFTAR PRESTASI BELAJAR PESERTA DIDIK (<?=h($get(['nama_siswa']))?> · NIS: <?=h($get(['nis']))?>)</div>
        <table class="s4-tbl s4-prestasi" style="margin-top:6px">
            <tr><td class="left" style="width:210px"><b>TAHUN PELAJARAN</b></td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><?=h($years[$lvl] ?? ($lvl===1?$activeYear:'..../....'))?></td><?php endfor; ?></tr>
            <tr><td class="left"><b>MATA PELAJARAN</b></td><td colspan="12"><b>NILAI PEROLEHAN TIAP SEMESTER</b></td></tr>
            <tr><td></td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><b>Kelas <?=$lvl?></b></td><?php endfor; ?></tr>
            <tr><td></td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td><b>S.1</b></td><td><b>S.2</b></td><?php endfor; ?></tr>
            <?php foreach($subjectRows as $ri=>$row): [$key,$label]=$row; ?>
            <tr><td class="left"><?=$ri+1?>. <?=h($label)?></td>
            <?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem):
                $val=$map[$lvl][$sem][$key]??'';
                echo '<td>'.($val!==''?h($val):'').'</td>';
            endforeach; endfor; ?>
            </tr>
            <?php endforeach; ?>
            <tr class="grp"><td class="left">JUMLAH NILAI</td>
            <?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem):
                $vals=[]; foreach($subjectRows as $row){$z=$map[$lvl][$sem][$row[0]]??''; if($z!==''&&is_numeric($z))$vals[]=(float)$z;}
                echo '<td>'.($vals?number_format(array_sum($vals),1,',','.'):'').'</td>';
            endforeach; endfor; ?>
            </tr>
            <tr class="grp"><td class="left">RATA-RATA NILAI</td>
            <?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem):
                $vals=[]; foreach($subjectRows as $row){$z=$map[$lvl][$sem][$row[0]]??''; if($z!==''&&is_numeric($z))$vals[]=(float)$z;}
                echo '<td>'.($vals?number_format(array_sum($vals)/count($vals),1,',','.'):'').'</td>';
            endforeach; endfor; ?>
            </tr>
            <tr class="grp"><td class="left">KEPRIBADIAN / SIKAP</td><?php for($c=0;$c<12;$c++) echo '<td></td>'; ?></tr>
            <tr><td class="left">1. Kelakuan</td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><?=h($get(['kelakuan'],''))?></td><?php endfor; ?></tr>
            <tr><td class="left">2. Kerajinan</td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><?=h($get(['kerajinan'],''))?></td><?php endfor; ?></tr>
            <tr><td class="left">3. Kebersihan</td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><?=h($get(['kebersihan'],''))?></td><?php endfor; ?></tr>
            <tr class="grp"><td class="left">KETIDAKHADIRAN</td><?php for($c=0;$c<12;$c++) echo '<td></td>'; ?></tr>
            <tr><td class="left">- Sakit</td><?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem){ [$sk,,]=abshit($taToCol,$abs,$lvl,$sem); echo '<td>'.($sk?:'').'</td>'; } endfor; ?></tr>
            <tr><td class="left">- Izin</td><?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem){ [,$iz,]=abshit($taToCol,$abs,$lvl,$sem); echo '<td>'.($iz?:'').'</td>'; } endfor; ?></tr>
            <tr><td class="left">- Tanpa Keterangan</td><?php for($lvl=1;$lvl<=6;$lvl++): foreach([1,2] as $sem){ [,,$al]=abshit($taToCol,$abs,$lvl,$sem); echo '<td>'.($al?:'').'</td>'; } endfor; ?></tr>
            <tr class="grp"><td class="left">KEPUTUSAN NAIK / TAMAT</td><?php for($lvl=1;$lvl<=6;$lvl++): ?><td colspan="2"><?=h($get(['status_naik_tingkat'],''))?></td><?php endfor; ?></tr>
        </table>
        <div class="s4-sign">
            <div class="s4-sign-box">
                Cigombong, <?=date('d-m-Y')?><br>
                Kepala <?=h($sekolah_nama)?>,
                <div class="s4-sign-space"></div>
                <b><u><?=h($kepsek_nama)?></u></b><br>
                NIP. <?=h($kepsek_nip)?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div></main>
<script>
function cetakS4(mode) {
    let styleEl = document.getElementById('s4PrintModeStyle');
    if (styleEl) styleEl.remove();
    styleEl = document.createElement('style');
    styleEl.id = 's4PrintModeStyle';
    if (mode === 'portrait') {
        styleEl.textContent = '@media print { @page { size: A4 portrait; margin: 0; } .s4-sheet.p3 { display: none !important; } }';
    } else if (mode === 'landscape') {
        styleEl.textContent = '@media print { @page { size: A4 landscape; margin: 0; } .s4-sheet.p1, .s4-sheet.p2 { display: none !important; } .s4-sheet.p3 { max-width: 297mm !important; width: 100% !important; padding: 8mm 10mm !important; font-size: 9pt !important; } .s4-sheet.p3 .s4-prestasi td.left { width: 195px !important; } .s4-sheet.p3 .s4-prestasi th, .s4-sheet.p3 .s4-prestasi td { font-size: 8.5pt !important; padding: 3px 4px !important; } }';
    } else {
        styleEl.textContent = '';
    }
    document.head.appendChild(styleEl);
    window.print();
}
<?php if (($_GET['auto_print'] ?? '') === '1' && $siswa): ?>
window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
<?php endif; ?>
window.addEventListener('afterprint', function () {
    const el = document.getElementById('s4PrintModeStyle');
    if (el) el.remove();
});
</script>
</body></html>
