<?php
require_once "../../config/auth.php"; wajib_login(); wajib_role('Admin','Operator');
require_once "../../config/database.php"; require_once "../../config/face_recognition.php";
face_init($koneksi); $page_title='Scan Wajah Guru & Siswa - SDN Ciburayut 01'; $menu_aktif='absensi_wajah';
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
if($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['aksi']??'')==='simpan_face'){
 header('Content-Type: application/json; charset=utf-8');
 $type=$_POST['entity_type']??'';$id=(int)($_POST['entity_id']??0);$descriptor=trim((string)($_POST['descriptor']??''));
 if(!in_array($type,['guru','siswa'],true)||$id<=0||$descriptor===''){echo json_encode(['ok'=>false,'message'=>'Data profil wajah belum lengkap.']);exit;}
 $d=json_decode($descriptor,true);if(!is_array($d)||count($d)<64){echo json_encode(['ok'=>false,'message'=>'Descriptor wajah tidak valid.']);exit;}
 $table=$type==='guru'?'guru':'siswa';$pk=$type==='guru'?'id_guru':'id_siswa';$name=$type==='guru'?'nama':'nama_siswa';
 $st=mysqli_prepare($koneksi,"SELECT $pk,$name FROM $table WHERE $pk=? LIMIT 1");if(!$st){echo json_encode(['ok'=>false,'message'=>'Database tidak siap.']);exit;}
 mysqli_stmt_bind_param($st,'i',$id);mysqli_stmt_execute($st);$rs=mysqli_stmt_get_result($st);$person=$rs?mysqli_fetch_assoc($rs):null;mysqli_stmt_close($st);
 if(!$person){echo json_encode(['ok'=>false,'message'=>'Data tidak ditemukan.']);exit;}
 $up=mysqli_prepare($koneksi,"INSERT INTO face_profiles(entity_type,entity_id,descriptor,samples,aktif) VALUES(?,?,?,1,1) ON DUPLICATE KEY UPDATE descriptor=VALUES(descriptor),samples=samples+1,aktif=1");
 if(!$up){echo json_encode(['ok'=>false,'message'=>'Gagal menyiapkan penyimpanan wajah.']);exit;}
 mysqli_stmt_bind_param($up,'sis',$type,$id,$descriptor);$ok=mysqli_stmt_execute($up);mysqli_stmt_close($up);
 echo json_encode(['ok'=>$ok,'message'=>$ok?'Profil wajah berhasil disimpan.':'Profil wajah gagal disimpan.','nama'=>$person[$name]??''],JSON_UNESCAPED_UNICODE);exit;
}
$guru=[];$q=mysqli_query($koneksi,"SELECT id_guru,nama,nip,status FROM guru ORDER BY nama");if($q)while($r=mysqli_fetch_assoc($q))$guru[]=$r;
$siswa=[];$q=mysqli_query($koneksi,"SELECT id_siswa,nama_siswa,nisn,id_kelas,status_siswa FROM siswa WHERE status_siswa='Aktif' ORDER BY nama_siswa");if($q)while($r=mysqli_fetch_assoc($q))$siswa[]=$r;
require_once "../../includes/header.php";require_once "../../includes/sidebar.php";
?>
<style>
.fw{max-width:1100px}.card{background:#fff;border-radius:18px;padding:22px;margin-bottom:20px;box-shadow:0 8px 25px rgba(15,35,70,.07)}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}.fc,.btn{height:42px;border-radius:10px}.fc{width:100%;border:1px solid #dbe4ef;padding:0 12px}.btn{border:0;padding:0 18px;font-weight:700;cursor:pointer}.pri{background:#1677e8;color:#fff}.sec{background:#eef3f9;color:#334155}
#video{width:100%;max-width:560px;border-radius:16px;background:#0f172a;transform:scaleX(-1)}.cam{text-align:center}.status{padding:14px;border-radius:12px;background:#f8fafc;color:#475569;margin-top:12px}.ok{background:#ecfdf3;color:#166534}.err{background:#fff1f2;color:#be123c}
@media(max-width:750px){.grid{grid-template-columns:1fr}}
</style>
<main class="main-content"><div class="fw">
<div style="margin-bottom:22px"><h1>📷 Scan Wajah Guru & Siswa</h1><p>Fondasi pengenalan wajah disiapkan tanpa mengubah QR siswa yang sudah berjalan.</p></div>
<div class="card"><h3>1. Pilih yang akan didaftarkan</h3><div class="grid">
<div><label>Jenis</label><select id="type" class="fc"><option value="guru">👨‍🏫 Guru</option><option value="siswa">👦 Siswa</option></select></div>
<div><label>Nama</label><select id="person" class="fc"></select></div></div></div>
<div class="card cam"><h3>2. Ambil data wajah</h3><video id="video" autoplay muted playsinline></video>
<div style="margin-top:14px"><button class="btn pri" id="btnStart">▶️ Aktifkan Kamera</button> <button class="btn sec" id="btnCapture" disabled>📸 Simpan Wajah</button></div>
<div id="status" class="status">Memuat model wajah...</div></div>
<div class="card"><h3>3. Kesiapan</h3><p>Profil disimpan sebagai <b>descriptor numerik wajah</b>, bukan foto mentah. QR siswa tetap dipertahankan.</p><p style="color:#64748b;font-size:13px">Tahap berikutnya dapat memakai profil ini untuk scan → kenali → catat absensi Guru/Siswa.</p></div>
</div></main>
<script src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
<script>
const people={guru:<?php echo json_encode($guru,JSON_UNESCAPED_UNICODE);?>,siswa:<?php echo json_encode($siswa,JSON_UNESCAPED_UNICODE);?>};
const typeEl=document.getElementById('type'),personEl=document.getElementById('person'),video=document.getElementById('video'),statusEl=document.getElementById('status'),startBtn=document.getElementById('btnStart'),capBtn=document.getElementById('btnCapture');
const MODEL_URL='https://justadudewhohacks.github.io/face-api.js/models';
function status(t,c=''){statusEl.className='status '+c;statusEl.textContent=t}
function fill(){const a=people[typeEl.value]||[];personEl.innerHTML=a.map(p=>typeEl.value==='guru'?'<option value="'+p.id_guru+'">'+p.nama+'</option>':'<option value="'+p.id_siswa+'">'+p.nama_siswa+'</option>').join('')}
typeEl.onchange=fill;fill();
(async()=>{try{await Promise.all([faceapi.nets.tinyFaceDetector.loadFromUri(MODEL_URL),faceapi.nets.faceLandmark68Net.loadFromUri(MODEL_URL),faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL)]);status('Model siap. Aktifkan kamera.','ok')}catch(e){status('Model wajah gagal dimuat. Pastikan internet tersedia.','err')}})();
startBtn.onclick=async()=>{try{video.srcObject=await navigator.mediaDevices.getUserMedia({video:{facingMode:'user'},audio:false});capBtn.disabled=false;status('Kamera aktif. Posisikan satu wajah di tengah.','ok')}catch(e){status('Kamera tidak dapat dibuka. Izinkan akses kamera.','err')}};
capBtn.onclick=async()=>{capBtn.disabled=true;try{const d=await faceapi.detectSingleFace(video,new faceapi.TinyFaceDetectorOptions()).withFaceLandmarks().withFaceDescriptor();if(!d){status('Wajah belum terdeteksi.','err');return}const body=new URLSearchParams({aksi:'simpan_face',entity_type:typeEl.value,entity_id:personEl.value,descriptor:JSON.stringify(Array.from(d.descriptor))});const r=await fetch('',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body});const j=await r.json();status(j.message||'Selesai',j.ok?'ok':'err')}catch(e){status('Gagal memproses wajah: '+e.message,'err')}finally{capBtn.disabled=false}};
</script></body></html>
