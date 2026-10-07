<?php
require_once '../../config/auth.php'; wajib_login(); wajib_role('Admin','Operator','Guru');
require_once '../../config/database.php'; require_once '../../config/siswa_face.php'; require_once '../../config/guru_access.php';
siswa_face_init($koneksi);
function sfh($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$students=[];
$sql="SELECT s.id_siswa,s.nama_siswa,s.nisn,k.nama_kelas,IF(w.id_siswa IS NULL,0,1) wajah
FROM siswa s LEFT JOIN kelas k ON k.id_kelas=s.id_kelas LEFT JOIN siswa_wajah w ON w.id_siswa=s.id_siswa
WHERE s.status_siswa='Aktif'".guru_scope_sql($koneksi,'s','id_kelas')." ORDER BY k.tingkat,k.nama_kelas,s.nama_siswa";
$q=mysqli_query($koneksi,$sql);if($q)while($r=mysqli_fetch_assoc($q))$students[]=$r;
if($_SERVER['REQUEST_METHOD']==='POST'){
 header('Content-Type: application/json; charset=utf-8');
 try{
  $a=$_POST['aksi']??'';$sid=(int)($_POST['id_siswa']??0);
  if($a==='save'){
   if(!in_array(strtolower((string)($_SESSION['role']??'')),['admin','operator'],true))throw new Exception('Pendaftaran wajah hanya untuk Admin/Operator.');
   $d=json_decode((string)($_POST['descriptor']??''),true);
   if(!is_array($d)||count($d)!==128)throw new Exception('Descriptor wajah tidak valid.');
   $st=mysqli_prepare($koneksi,"SELECT id_siswa,nama_siswa FROM siswa WHERE id_siswa=? AND status_siswa='Aktif'");
   mysqli_stmt_bind_param($st,'i',$sid);mysqli_stmt_execute($st);$s=mysqli_fetch_assoc(mysqli_stmt_get_result($st));if(!$s)throw new Exception('Siswa tidak ditemukan.');
   $enc=siswa_face_encrypt($d);
   $u=mysqli_prepare($koneksi,"INSERT INTO siswa_wajah(id_siswa,descriptor_enc,enabled) VALUES(?,?,1) ON DUPLICATE KEY UPDATE descriptor_enc=VALUES(descriptor_enc),enabled=1");
   mysqli_stmt_bind_param($u,'is',$sid,$enc);$ok=mysqli_stmt_execute($u);
   echo json_encode(['ok'=>$ok,'message'=>$ok?'Wajah '.$s['nama_siswa'].' berhasil didaftarkan.':'Gagal menyimpan wajah.']);exit;
  }
  if($a==='delete'){
   if(!in_array(strtolower((string)($_SESSION['role']??'')),['admin','operator'],true))throw new Exception('Akses ditolak.');
   $st=mysqli_prepare($koneksi,"DELETE FROM siswa_wajah WHERE id_siswa=?");mysqli_stmt_bind_param($st,'i',$sid);$ok=mysqli_stmt_execute($st);
   echo json_encode(['ok'=>$ok,'message'=>$ok?'Pendaftaran wajah dihapus.':'Gagal menghapus.']);exit;
  }
  echo json_encode(['ok'=>false,'message'=>'Aksi tidak dikenali.']);exit;
 }catch(Throwable $e){echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);exit;}
}
require_once '../../includes/header.php';require_once '../../includes/sidebar.php';
?>
<style>
.sf{max-width:1100px}.card{background:#fff;border-radius:18px;padding:20px;margin-bottom:18px;box-shadow:0 8px 25px rgba(15,35,70,.07)}.grid{display:grid;grid-template-columns:1.2fr .8fr;gap:18px}.cam{background:#07111f;border-radius:16px;overflow:hidden}.cam video{width:100%;display:block;transform:scaleX(-1)}.btn{border:0;border-radius:10px;padding:11px 15px;font-weight:800;cursor:pointer;margin:5px}.pri{background:#1677e8;color:#fff}.sec{background:#eef3f9;color:#334155}.sel{width:100%;height:44px;border:1px solid #dbe4ef;border-radius:10px;padding:0 12px}.msg{padding:13px;border-radius:12px;background:#f8fafc;margin-top:12px}.ok{background:#ecfdf3;color:#166534}.err{background:#fff1f2;color:#991b1b}@media(max-width:800px){.grid{grid-template-columns:1fr}}
</style>
<main class="main-content"><div class="sf"><h1>📸 Scan Wajah Siswa</h1><p>Fitur wajah siswa disiapkan sebagai alternatif QR. QR siswa tetap dipertahankan.</p>
<div class="grid"><div class="card"><h3>Kamera</h3><div class="cam"><video id="video" autoplay muted playsinline></video></div><button class="btn pri" id="start">▶️ Aktifkan Kamera</button><button class="btn sec" id="scan">🔎 Cek Wajah</button><div id="msg" class="msg">Memuat model wajah...</div></div>
<div class="card"><h3>Pendaftaran Wajah Siswa</h3><select id="sid" class="sel"><option value="">Pilih siswa...</option><?php foreach($students as $s):?><option value="<?=$s['id_siswa']?>"><?=sfh($s['nama_siswa'])?> — Kelas <?=sfh($s['nama_kelas']??'-')?><?=$s['wajah']?' ✓':''?></option><?php endforeach;?></select><p style="font-size:13px;color:#64748b">Hanya Admin/Operator yang dapat mendaftarkan wajah.</p><button class="btn pri" id="save">📸 Simpan Wajah</button></div></div>
<div class="card"><b>Keamanan:</b> yang disimpan adalah descriptor numerik wajah terenkripsi, bukan foto mentah.</div></div></main>
<script src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
<script>
const v=document.getElementById('video'),m=document.getElementById('msg'),MODEL='https://justadudewhohacks.github.io/face-api.js/models';let ready=false;
function msg(t,c){m.className='msg '+(c||'');m.textContent=t}
(async()=>{try{await Promise.all([faceapi.nets.tinyFaceDetector.loadFromUri(MODEL),faceapi.nets.faceLandmark68Net.loadFromUri(MODEL),faceapi.nets.faceRecognitionNet.loadFromUri(MODEL)]);ready=true;msg('Model siap. Aktifkan kamera.','ok')}catch(e){msg('Model gagal dimuat. Pastikan internet tersedia.','err')}})();
document.getElementById('start').onclick=async()=>{try{v.srcObject=await navigator.mediaDevices.getUserMedia({video:true,audio:false});msg('Kamera aktif. Posisikan satu wajah di tengah.','ok')}catch(e){msg('Akses kamera ditolak.','err')}};
async function getDesc(){if(!ready)throw Error('Model belum siap');const x=await faceapi.detectSingleFace(v,new faceapi.TinyFaceDetectorOptions()).withFaceLandmarks().withFaceDescriptor();if(!x)throw Error('Wajah belum terdeteksi.');return Array.from(x.descriptor)}
document.getElementById('save').onclick=async()=>{try{const sid=document.getElementById('sid').value;if(!sid)throw Error('Pilih siswa.');const d=await getDesc();const b=new URLSearchParams({aksi:'save',id_siswa:sid,descriptor:JSON.stringify(d)});const j=await(await fetch('scan_qr.php',{method:'POST',body:b})).json();msg(j.message+(j.notifikasi?' • WA: '+j.notifikasi:''),j.ok?'ok':'err')}catch(e){msg(e.message,'err')}};
document.getElementById('scan').onclick=async()=>{try{const d=await getDesc();const b=new URLSearchParams({aksi:'scan_wajah_siswa',descriptor:JSON.stringify(d)});const j=await(await fetch('scan_qr.php',{method:'POST',body:b})).json();msg(j.ok?'✅ '+j.message+' — '+(j.siswa||'')+' • Kelas '+(j.kelas||'-')+' • '+(j.jam||'')+(j.notifikasi?' • WA: '+j.notifikasi:''):'❌ '+j.message,j.ok?'ok':'err')}catch(e){msg(e.message,'err')}};
</script></body></html>