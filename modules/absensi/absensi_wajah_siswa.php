<?php
require_once '../../config/auth.php'; wajib_login(); wajib_role('Admin','Operator','Guru');
require_once '../../config/database.php'; require_once '../../config/siswa_face.php'; require_once '../../config/guru_access.php';
siswa_face_init($koneksi);
if (empty($_SESSION['siswa_face_nonce']) || !is_string($_SESSION['siswa_face_nonce'])) {
    $_SESSION['siswa_face_nonce'] = bin2hex(random_bytes(32));
}
$face_nonce = (string) $_SESSION['siswa_face_nonce'];
$face_can_manage = in_array(strtolower((string)($_SESSION['role'] ?? '')), ['admin', 'operator'], true);
function sfh($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$students=[];
$sql="SELECT s.id_siswa,s.nama_siswa,s.nisn,k.nama_kelas,IF(w.id_siswa IS NULL,0,1) wajah
FROM siswa s LEFT JOIN kelas k ON k.id_kelas=s.id_kelas LEFT JOIN siswa_wajah w ON w.id_siswa=s.id_siswa
WHERE s.status_siswa='Aktif' AND s.school_id=$school_id".guru_scope_sql($koneksi,'s','id_kelas')." ORDER BY k.tingkat,k.nama_kelas,s.nama_siswa";
$q=mysqli_query($koneksi,$sql);if($q)while($r=mysqli_fetch_assoc($q))$students[]=$r;
if($_SERVER['REQUEST_METHOD']==='POST'){
 header('Content-Type: application/json; charset=utf-8');
  $expectedNonce = (string)($_SESSION['siswa_face_nonce'] ?? '');
  $postedNonce = (string)($_POST['face_nonce'] ?? '');
  if ($expectedNonce === '' || !hash_equals($expectedNonce, $postedNonce)) {
   echo json_encode(['ok'=>false,'message'=>'Sesi keamanan kedaluwarsa. Muat ulang halaman.']); exit;
  }
 try{
  $a=$_POST['aksi']??'';$sid=(int)($_POST['id_siswa']??0);
  if($a==='save'){
   if(!in_array(strtolower((string)($_SESSION['role']??'')),['admin','operator'],true))throw new Exception('Pendaftaran wajah hanya untuk Admin/Operator.');
   $d=json_decode((string)($_POST['descriptor']??''),true);
   if(!is_array($d)||count($d)!==128)throw new Exception('Descriptor wajah tidak valid.');
    $d=siswa_face_validate_descriptor($d);
   $st=mysqli_prepare($koneksi,"SELECT id_siswa,nama_siswa FROM siswa WHERE id_siswa=? AND status_siswa='Aktif' AND school_id=?");
   mysqli_stmt_bind_param($st,'ii',$sid,$school_id);mysqli_stmt_execute($st);$s=mysqli_fetch_assoc(mysqli_stmt_get_result($st));if(!$s)throw new Exception('Siswa tidak ditemukan.');
   $enc=siswa_face_encrypt($d);
   $u=mysqli_prepare($koneksi,"INSERT INTO siswa_wajah(id_siswa,descriptor_enc,enabled) VALUES(?,?,1) ON DUPLICATE KEY UPDATE descriptor_enc=VALUES(descriptor_enc),enabled=1");
   mysqli_stmt_bind_param($u,'is',$sid,$enc);$ok=mysqli_stmt_execute($u);
   echo json_encode(['ok'=>$ok,'message'=>$ok?'Wajah '.$s['nama_siswa'].' berhasil didaftarkan.':'Gagal menyimpan wajah.']);exit;
  }
  if($a==='delete'){
   if(!in_array(strtolower((string)($_SESSION['role']??'')),['admin','operator'],true))throw new Exception('Akses ditolak.');
   $st_chk_own=mysqli_prepare($koneksi,"SELECT 1 FROM siswa WHERE id_siswa=? AND school_id=? LIMIT 1");
   mysqli_stmt_bind_param($st_chk_own,'ii',$sid,$school_id);mysqli_stmt_execute($st_chk_own);
   if(!mysqli_fetch_assoc(mysqli_stmt_get_result($st_chk_own)))throw new Exception('Siswa tidak ditemukan.');
   $st=mysqli_prepare($koneksi,"DELETE FROM siswa_wajah WHERE id_siswa=?");mysqli_stmt_bind_param($st,'i',$sid);$ok=mysqli_stmt_execute($st);
   echo json_encode(['ok'=>$ok,'message'=>$ok?'Pendaftaran wajah dihapus.':'Gagal menghapus.']);exit;
  }
  echo json_encode(['ok'=>false,'message'=>'Aksi tidak dikenali.']);exit;
 }catch(Throwable $e){echo json_encode(['ok'=>false,'message'=>$e->getMessage()]);exit;}
}
require_once '../../includes/header.php';require_once '../../includes/sidebar.php';
?>
<style>
.sw-wrap{max-width:1200px}.sw-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;margin-bottom:20px}.sw-head h1{margin:0 0 6px;color:var(--play-text,#17233c)}.sw-head p{margin:0;color:var(--play-muted,#475569)}.sw-grid{display:grid;grid-template-columns:minmax(320px,1fr) minmax(300px,380px);gap:20px;align-items:start}.sw-card{background:var(--play-glass,#fff);border-radius:18px;box-shadow:var(--play-shadow,0 8px 25px rgba(15,35,70,.07));padding:20px;margin-bottom:18px}.sw-cam{position:relative;background:#07111f;border-radius:16px;overflow:hidden;min-height:330px;display:flex;align-items:center;justify-content:center}.sw-cam video{width:100%;height:auto;display:block;transform:scaleX(-1);background:#020813}.sw-guide{position:absolute;inset:10% 18%;border:3px solid rgba(255,255,255,.7);border-radius:46% 46% 42% 42%;pointer-events:none;box-shadow:0 0 0 999px rgba(0,0,0,.10)}.sw-status{position:absolute;left:12px;right:12px;bottom:12px;padding:10px 12px;border-radius:11px;background:rgba(0,0,0,.62);color:#fff;font-size:13px;backdrop-filter:blur(5px)}.sw-pill{display:inline-flex;align-items:center;padding:6px 10px;border-radius:999px;font-size:12px;font-weight:800;margin:3px 4px 3px 0;background:rgba(148,163,184,0.2);color:var(--play-text,#475569)}.sw-pill.ok{background:#dcfce7;color:#166534}.sw-pill.warn{background:#fef3c7;color:#92400e}.sw-pill.err{background:#fee2e2;color:#991b1b}.sw-btns{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.sw-btn{border:0;border-radius:10px;padding:11px 15px;font-weight:800;cursor:pointer}.sw-pri{background:var(--play-cta,linear-gradient(135deg,#0ea5e9,#2563eb));color:#fff}.sw-sec{background:rgba(148,163,184,0.18);color:var(--play-text,#334155);border:1px solid var(--play-row-border,#dbe4ef)}.sw-btn:disabled{opacity:.5;cursor:not-allowed}.sw-select{width:100%;height:44px;border:1px solid var(--play-row-border,#dbe4ef);border-radius:10px;padding:0 12px;background:var(--play-input-bg,#fff);color:var(--play-text,#1e293b)}.sw-info{padding:12px 14px;border-radius:12px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;line-height:1.55}.sw-result{min-height:100px;padding:16px;border-radius:14px;background:var(--play-input-bg,#f8fafc);border:1px solid var(--play-row-border,#e5ebf3);color:var(--play-text,#1e293b)}.sw-result.ok{background:#ecfdf5;border-color:#bbf7d0;color:#166534}.sw-result.err{background:#fff1f2;border-color:#fecdd3;color:#9f1239}.sw-result strong{display:block;font-size:18px;margin-bottom:7px}.sw-small{font-size:12px;color:var(--play-muted,#475569);line-height:1.5}.sw-list{display:grid;gap:8px;max-height:760px;overflow:auto;margin-top:12px}.sw-row{padding:10px 12px;border:1px solid var(--play-row-border,#e5ebf3);border-radius:11px;display:flex;align-items:center;justify-content:space-between;gap:10px;color:var(--play-text,#1e293b)}.sw-row b{display:block}.sw-row span{font-size:12px;color:var(--play-muted,#475569)}html[data-theme="cyber"] .sw-info,html[data-ui-theme="cyber"] .sw-info,html[data-theme="neon"] .sw-info,html[data-ui-theme="neon"] .sw-info{background:rgba(14,116,144,0.24);border-color:rgba(0,229,255,0.35);color:#e0f2fe}html[data-theme="cyber"] .sw-pill.ok,html[data-ui-theme="cyber"] .sw-pill.ok,html[data-theme="neon"] .sw-pill.ok,html[data-ui-theme="neon"] .sw-pill.ok{background:rgba(16,185,129,0.22);color:#6ee7b7}html[data-theme="cyber"] .sw-pill.warn,html[data-ui-theme="cyber"] .sw-pill.warn,html[data-theme="neon"] .sw-pill.warn,html[data-ui-theme="neon"] .sw-pill.warn{background:rgba(245,158,11,0.22);color:#fde68a}html[data-theme="cyber"] .sw-pill.err,html[data-ui-theme="cyber"] .sw-pill.err,html[data-theme="neon"] .sw-pill.err,html[data-ui-theme="neon"] .sw-pill.err{background:rgba(244,63,94,0.22);color:#fda4af}html[data-theme="cyber"] .sw-result.ok,html[data-ui-theme="cyber"] .sw-result.ok,html[data-theme="neon"] .sw-result.ok,html[data-ui-theme="neon"] .sw-result.ok{background:rgba(16,185,129,0.18);border-color:rgba(52,211,153,0.40);color:#6ee7b7}html[data-theme="cyber"] .sw-result.err,html[data-ui-theme="cyber"] .sw-result.err,html[data-theme="neon"] .sw-result.err,html[data-ui-theme="neon"] .sw-result.err{background:rgba(244,63,94,0.18);border-color:rgba(251,113,133,0.40);color:#fda4af}@media(max-width:850px){.sw-grid{grid-template-columns:1fr}.sw-head{flex-direction:column}.sw-cam{min-height:260px}}
</style>
<style id="face-responsive-layout">

/* Dedicated layout fix: stack face-attendance panels before the fixed sidebar
   leaves too little room, and keep camera/status controls inside the viewport. */
.main-content .sw-wrap,
.main-content .fw-wrap {
    width: 100%;
    max-width: 1200px;
    min-width: 0;
    margin: 0 auto;
}
.main-content .sw-wrap *,
.main-content .fw-wrap * {
    box-sizing: border-box;
}
.main-content .sw-grid,
.main-content .fw-grid {
    width: 100%;
    min-width: 0;
    grid-template-columns: minmax(0, 1fr) minmax(0, 380px);
}
.main-content .sw-grid > *,
.main-content .fw-grid > *,
.main-content .sw-card,
.main-content .fw-card {
    min-width: 0;
    max-width: 100%;
}
.main-content .sw-cam,
.main-content .cam {
    display: block;
    width: 100%;
    min-width: 0;
    min-height: 0;
    max-height: 520px;
    aspect-ratio: 4 / 3;
    isolation: isolate;
}
.main-content .sw-cam video,
.main-content .cam video {
    position: absolute;
    inset: 0;
    display: block;
    width: 100%;
    height: 100%;
    max-width: 100%;
    object-fit: cover;
}
.main-content .sw-guide,
.main-content .guide {
    z-index: 2;
}
.main-content .sw-status,
.main-content .cam-status {
    z-index: 3;
    max-width: calc(100% - 24px);
    overflow-wrap: anywhere;
    line-height: 1.4;
}
.main-content .sw-result,
.main-content .result,
.main-content .sw-info,
.main-content .info,
.main-content .sw-small,
.main-content .small {
    min-width: 0;
    overflow-wrap: anywhere;
    word-break: normal;
}
.main-content .sw-btns,
.main-content .btns {
    display: flex;
    align-items: stretch;
    flex-wrap: wrap;
}
.main-content .sw-btns > .sw-btn,
.main-content .btns > .btn {
    flex: 1 1 150px;
    min-width: 0;
    min-height: 44px;
    touch-action: manipulation;
}
.main-content .sw-select,
.main-content .select,
.main-content .sw-card input,
.main-content .fw-card input,
.main-content .sw-card select,
.main-content .fw-card select {
    width: 100%;
    max-width: 100%;
    min-width: 0;
}
.main-content .sw-row,
.main-content .guru-row {
    min-width: 0;
    flex-wrap: wrap;
}
.main-content .sw-row > div,
.main-content .guru-row > div {
    min-width: 0;
    overflow-wrap: anywhere;
}
@media (max-width: 1024px) {
    .main-content .sw-grid,
    .main-content .fw-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
@media (max-width: 768px) {
    .main-content .sw-wrap,
    .main-content .fw-wrap {
        width: 100%;
        max-width: 100%;
        margin: 0;
    }
    .main-content .sw-card,
    .main-content .fw-card {
        width: 100%;
        padding: clamp(12px, 3.5vw, 18px);
        border-radius: 14px;
    }
    .main-content .sw-head,
    .main-content .fw-head {
        gap: 8px;
        margin-bottom: 14px;
    }
    .main-content .sw-head h1,
    .main-content .fw-head h1 {
        font-size: clamp(21px, 5.7vw, 27px);
        line-height: 1.25;
        overflow-wrap: anywhere;
    }
    .main-content .sw-cam,
    .main-content .cam {
        border-radius: 12px;
        max-height: min(62vh, 480px);
    }
    .main-content .sw-status,
    .main-content .cam-status {
        left: 8px;
        right: 8px;
        bottom: 8px;
        max-width: calc(100% - 16px);
        padding: 9px 10px;
        font-size: 12px;
    }
    .main-content .sw-btns,
    .main-content .btns {
        gap: 8px;
    }
    .main-content .sw-btns > .sw-btn,
    .main-content .btns > .btn {
        flex: 1 1 135px;
        padding: 11px 10px;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    .main-content .sw-list,
    .main-content .guru-list {
        max-height: 55vh;
        overflow-y: auto;
        overscroll-behavior: contain;
    }
    .main-content .sw-row,
    .main-content .guru-row {
        gap: 8px;
    }
}
@media (max-width: 420px) {
    .main-content .sw-card,
    .main-content .fw-card {
        padding: 12px;
        margin-bottom: 12px;
    }
    .main-content .sw-btns > .sw-btn,
    .main-content .btns > .btn {
        flex-basis: 100%;
        width: 100%;
    }
    .main-content .sw-row,
    .main-content .guru-row {
        flex-direction: column;
        align-items: stretch;
    }
    .main-content .sw-row > div:last-child,
    .main-content .guru-row > div:last-child {
        text-align: left !important;
    }
    .main-content .sw-pill,
    .main-content .pill {
        white-space: normal;
    }
}
</style>
<style id="face-responsive-layout">

/* Dedicated layout fix: stack face-attendance panels before the fixed sidebar
   leaves too little room, and keep camera/status controls inside the viewport. */
.main-content .sw-wrap,
.main-content .fw-wrap {
    width: 100%;
    max-width: 1200px;
    min-width: 0;
    margin: 0 auto;
}
.main-content .sw-wrap *,
.main-content .fw-wrap * {
    box-sizing: border-box;
}
.main-content .sw-grid,
.main-content .fw-grid {
    width: 100%;
    min-width: 0;
    grid-template-columns: minmax(0, 1fr) minmax(0, 380px);
}
.main-content .sw-grid > *,
.main-content .fw-grid > *,
.main-content .sw-card,
.main-content .fw-card {
    min-width: 0;
    max-width: 100%;
}
.main-content .sw-cam,
.main-content .cam {
    display: block;
    width: 100%;
    min-width: 0;
    min-height: 0;
    max-height: 520px;
    aspect-ratio: 4 / 3;
    isolation: isolate;
}
.main-content .sw-cam video,
.main-content .cam video {
    position: absolute;
    inset: 0;
    display: block;
    width: 100%;
    height: 100%;
    max-width: 100%;
    object-fit: cover;
}
.main-content .sw-guide,
.main-content .guide {
    z-index: 2;
}
.main-content .sw-status,
.main-content .cam-status {
    z-index: 3;
    max-width: calc(100% - 24px);
    overflow-wrap: anywhere;
    line-height: 1.4;
}
.main-content .sw-result,
.main-content .result,
.main-content .sw-info,
.main-content .info,
.main-content .sw-small,
.main-content .small {
    min-width: 0;
    overflow-wrap: anywhere;
    word-break: normal;
}
.main-content .sw-btns,
.main-content .btns {
    display: flex;
    align-items: stretch;
    flex-wrap: wrap;
}
.main-content .sw-btns > .sw-btn,
.main-content .btns > .btn {
    flex: 1 1 150px;
    min-width: 0;
    min-height: 44px;
    touch-action: manipulation;
}
.main-content .sw-select,
.main-content .select,
.main-content .sw-card input,
.main-content .fw-card input,
.main-content .sw-card select,
.main-content .fw-card select {
    width: 100%;
    max-width: 100%;
    min-width: 0;
}
.main-content .sw-row,
.main-content .guru-row {
    min-width: 0;
    flex-wrap: wrap;
}
.main-content .sw-row > div,
.main-content .guru-row > div {
    min-width: 0;
    overflow-wrap: anywhere;
}
@media (max-width: 1024px) {
    .main-content .sw-grid,
    .main-content .fw-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
@media (max-width: 768px) {
    .main-content .sw-wrap,
    .main-content .fw-wrap {
        width: 100%;
        max-width: 100%;
        margin: 0;
    }
    .main-content .sw-card,
    .main-content .fw-card {
        width: 100%;
        padding: clamp(12px, 3.5vw, 18px);
        border-radius: 14px;
    }
    .main-content .sw-head,
    .main-content .fw-head {
        gap: 8px;
        margin-bottom: 14px;
    }
    .main-content .sw-head h1,
    .main-content .fw-head h1 {
        font-size: clamp(21px, 5.7vw, 27px);
        line-height: 1.25;
        overflow-wrap: anywhere;
    }
    .main-content .sw-cam,
    .main-content .cam {
        border-radius: 12px;
        max-height: min(62vh, 480px);
    }
    .main-content .sw-status,
    .main-content .cam-status {
        left: 8px;
        right: 8px;
        bottom: 8px;
        max-width: calc(100% - 16px);
        padding: 9px 10px;
        font-size: 12px;
    }
    .main-content .sw-btns,
    .main-content .btns {
        gap: 8px;
    }
    .main-content .sw-btns > .sw-btn,
    .main-content .btns > .btn {
        flex: 1 1 135px;
        padding: 11px 10px;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    .main-content .sw-list,
    .main-content .guru-list {
        max-height: 55vh;
        overflow-y: auto;
        overscroll-behavior: contain;
    }
    .main-content .sw-row,
    .main-content .guru-row {
        gap: 8px;
    }
}
@media (max-width: 420px) {
    .main-content .sw-card,
    .main-content .fw-card {
        padding: 12px;
        margin-bottom: 12px;
    }
    .main-content .sw-btns > .sw-btn,
    .main-content .btns > .btn {
        flex-basis: 100%;
        width: 100%;
    }
    .main-content .sw-row,
    .main-content .guru-row {
        flex-direction: column;
        align-items: stretch;
    }
    .main-content .sw-row > div:last-child,
    .main-content .guru-row > div:last-child {
        text-align: left !important;
    }
    .main-content .sw-pill,
    .main-content .pill {
        white-space: normal;
    }
}
</style>
<main class="main-content"><div class="sw-wrap">
<div class="sw-head"><div><h1>📸 Absensi Wajah Siswa</h1><p>Kenali wajah siswa, verifikasi kedipan, lalu catat hadir otomatis.</p></div></div>
<div class="sw-grid">
<div>
<div class="sw-card">
<div class="sw-cam"><video id="swVideo" playsinline muted></video><div class="sw-guide"></div><div class="sw-status" id="swCamStatus">Memuat mesin wajah...</div></div>
<div id="swBadges" style="margin-top:10px">
<span class="sw-pill" id="swModel">Model: memuat</span>
<span class="sw-pill warn" id="swLive">Liveness: belum</span>
<span class="sw-pill warn" id="swLight">💡 Cahaya: cek</span>
<span class="sw-pill" id="swFace">Wajah: belum</span>
</div>
<div class="sw-btns">
<button class="sw-btn sw-pri" id="swStart" disabled>📷 Aktifkan Kamera</button>
<button class="sw-btn sw-sec" id="swCapture" disabled>📌 Tangkap Wajah</button>
<button class="sw-btn sw-pri" id="swScan" disabled>✅ Absen Sekarang</button>
</div>
<div class="sw-info" style="margin-top:14px">Verifikasi dasar: <b>kedip sekali</b> di depan kamera. Pastikan cahaya mengenai wajah dari depan. Sistem otomatis mencatat kehadiran setelah wajah dikenali. <b>Foto tidak disimpan</b>; descriptor wajah yang diperlukan untuk pencocokan disimpan terenkripsi. Verifikasi kedip bukan anti-pemalsuan sempurna; QR dan input manual tetap tersedia sebagai alternatif.</div>
</div>
<div class="sw-card"><div class="sw-result" id="swResult"><strong>Siap.</strong><span>Aktifkan kamera, kedip sekali, lalu tunggu absensi otomatis.</span></div></div>
</div>
<div>
<div class="sw-card"><h3>Pendaftaran Wajah Siswa</h3><p class="sw-small">Pilih siswa. Sistem mengambil 3 sampel setelah liveness lolos lalu menyimpan rata-ratanya.</p>
<select id="swSid" class="sw-select" <?= $face_can_manage ? '' : 'disabled'; ?>><option value="">-- pilih siswa --</option><?php foreach($students as $s):?><option value="<?=$s['id_siswa']?>"><?=sfh($s['nama_siswa'])?> — Kelas <?=sfh($s['nama_kelas']??'-')?><?=$s['wajah']?' ✓ Terdaftar':''?></option><?php endforeach;?></select>
<div class="sw-btns"><button class="sw-btn sw-pri" id="swSave" disabled>📸 Daftarkan Wajah</button></div>
<?php if (!$face_can_manage): ?><p class="sw-small">Pendaftaran dan daftar ulang wajah hanya dapat dilakukan oleh Admin/Operator.</p><?php endif; ?>
</div>
<div class="sw-card"><h3>Daftar Siswa</h3><div class="sw-list"><?php foreach($students as $s):?><div class="sw-row" data-sid="<?= (int)$s['id_siswa']?>"><div><b><?=sfh($s['nama_siswa'])?></b><span>Kelas <?=sfh($s['nama_kelas']??'-')?> · NISN <?=sfh($s['nisn']??'-')?></span></div><div style="text-align:right"><span class="sw-reg-status" style="display:block"><?=$s['wajah']?'✅ Terdaftar':'Belum terdaftar'?></span><?php if($face_can_manage && $s['wajah']):?><button type="button" class="sw-btn sw-sec sw-rereg" data-sid="<?= (int)$s['id_siswa']?>" style="padding:6px 9px;font-size:11px;margin:5px 0 0">🔄 Daftar Ulang</button><?php endif;?></div></div><?php endforeach;?></div></div>
</div>
</div>
</div></main>
<script src="https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.15/dist/face-api.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded',()=>{
const video=document.getElementById('swVideo'),modelBadge=document.getElementById('swModel'),liveBadge=document.getElementById('swLive'),lightBadge=document.getElementById('swLight'),faceBadge=document.getElementById('swFace'),status=document.getElementById('swCamStatus'),result=document.getElementById('swResult'),btnStart=document.getElementById('swStart'),btnCapture=document.getElementById('swCapture'),btnScan=document.getElementById('swScan'),btnSave=document.getElementById('swSave'),sid=document.getElementById('swSid');
const MODEL='https://justadudewhohacks.github.io/face-api.js/models';
const FACE_NONCE=<?= json_encode($face_nonce, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
let modelsReady=false,stream=null,liveTimer=null,lightTimer=null,detectBusy=false,faceVisible=false,livenessPassed=false,blinkDown=false,lightReady=false,brightnessValue=0,autoBusy=false,enrollmentBusy=false,cooldown=0;
function badge(el,t,c){el.textContent=t;el.className='sw-pill '+(c||'')}
function setStatus(t){status.textContent=t}
function setResult(html,ok=null){result.innerHTML=html;result.className='sw-result '+(ok===true?'ok':ok===false?'err':'')}
function esc(s){return String(s??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[c]))}
function resetLiveness(){
  livenessPassed=false;blinkDown=false;
  btnCapture.disabled=true;btnScan.disabled=true;btnSave.disabled=true;
  badge(liveBadge,'Liveness: 👁️ kedip sekali','warn');
}
function light(){
  if(!video.videoWidth||video.readyState<2)return false;
  const cv=light.cv||(light.cv=document.createElement('canvas'));
  const x=cv.getContext('2d',{willReadFrequently:true});
  cv.width=64;cv.height=48;x.drawImage(video,0,0,64,48);
  const d=x.getImageData(0,0,64,48).data;let t=0,n=0;
  for(let i=0;i<d.length;i+=4){t+=.299*d[i]+.587*d[i+1]+.114*d[i+2];n++}
  brightnessValue=n?Math.round(t/n):0;
  if(brightnessValue<55){lightReady=false;badge(lightBadge,'💡 Cahaya: terlalu gelap','err')}
  else if(brightnessValue<80){lightReady=false;badge(lightBadge,'💡 Cahaya: kurang ('+brightnessValue+')','warn')}
  else if(brightnessValue>220){lightReady=false;badge(lightBadge,'💡 Cahaya: terlalu terang','warn')}
  else{lightReady=true;badge(lightBadge,'💡 Cahaya: cukup ('+brightnessValue+')','ok')}
  return lightReady;
}
function ear(p){
  const d=(a,b)=>Math.hypot(a.x-b.x,a.y-b.y);
  return p&&p.length>=6?(d(p[1],p[5])+d(p[2],p[4]))/(2*d(p[0],p[3])):1;
}
async function detect(withDesc=false){
  if(!video.videoWidth)return null;
  const o=new faceapi.TinyFaceDetectorOptions({inputSize:320,scoreThreshold:.35});
  if(withDesc){
    const a=await faceapi.detectAllFaces(video,o).withFaceLandmarks(true).withFaceDescriptors();
    if(a.length!==1)throw Error(a.length?'Terdeteksi lebih dari satu wajah. Pastikan hanya satu siswa.':'Wajah belum terlihat.');
    return a[0];
  }
  const a=await faceapi.detectAllFaces(video,o).withFaceLandmarks(true);
  return a.length===1?a[0]:null;
}
async function tick(){
  if(!modelsReady||!stream||detectBusy||enrollmentBusy)return;
  light();detectBusy=true;
  try{
    const d=await detect(false);
    if(!d){
      faceVisible=false;resetLiveness();badge(faceBadge,'Wajah: belum','');
      setStatus(lightReady?'Posisikan satu wajah di dalam garis.':'💡 Tambahkan cahaya ke wajah.');
      return;
    }
    faceVisible=true;badge(faceBadge,'Wajah: terdeteksi','ok');
    if(!lightReady){
      resetLiveness();badge(liveBadge,'Liveness: tunggu cahaya','warn');
      setStatus(brightnessValue<80?'💡 Tambahkan cahaya dari depan.':'💡 Kurangi cahaya langsung ke kamera.');
      return;
    }
    const p=d.landmarks.positions;
    const e=(ear(p.slice(36,42))+ear(p.slice(42,48)))/2;
    if(!livenessPassed&&e<.205)blinkDown=true;
    if(!livenessPassed&&blinkDown&&e>.245){
      livenessPassed=true;blinkDown=false;
      badge(liveBadge,'Liveness: ✅ lolos','ok');
      setStatus(sid.value?'✅ Verifikasi lolos. Siap mendaftarkan wajah siswa yang dipilih.':'✅ Verifikasi lolos. Mengenali siswa...');
      btnCapture.disabled=false;btnScan.disabled=Boolean(sid.value);btnSave.disabled=!sid.value;
      // Pilih siswa berarti mode pendaftaran; jangan biarkan absensi otomatis
      // berlomba dengan penyimpanan descriptor pendaftaran.
      if(!sid.value&&!autoBusy&&Date.now()>=cooldown)autoScan();
    }else if(!livenessPassed){
      badge(liveBadge,'Liveness: 👁️ kedip sekali','warn');
      setStatus('Arahkan wajah ke kamera lalu kedip sekali.');
    }
  }catch(e){
    resetLiveness();badge(faceBadge,'Wajah: error','err');setStatus(e.message||'Deteksi gagal.');
  }finally{detectBusy=false}
}
async function getDescriptor(){
  if(!lightReady)throw Error('Pencahayaan belum cukup.');
  if(!livenessPassed)throw Error('Verifikasi kedipan belum lolos. Kedip sekali terlebih dahulu.');
  return Array.from((await detect(true)).descriptor).map(Number);
}
async function postScan(d){
  const b=new URLSearchParams({aksi:'scan_wajah_siswa',descriptor:JSON.stringify(d),face_nonce:FACE_NONCE});
  const r=await fetch('scan_qr.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:b});
  if(!r.ok)throw Error('Server gagal memproses absensi (HTTP '+r.status+').');
  return await r.json();
}
async function autoScan(){
  if(sid.value){setResult('<strong>ℹ️ Mode pendaftaran aktif</strong><span>Untuk mendaftarkan wajah siswa yang dipilih, gunakan tombol Daftarkan Wajah.</span>');return}
  if(autoBusy||!livenessPassed||Date.now()<cooldown)return;
  autoBusy=true;
  try{
    setStatus('🔎 Mengenali wajah siswa...');
    const d=await getDescriptor(),j=await postScan(d);
    if(j.ok){
      setResult('<strong>✅ Absensi otomatis berhasil</strong><span>'+esc(j.siswa||'Siswa')+' · Kelas '+esc(j.kelas||'-')+'</span><div class="sw-small" style="margin-top:7px;">Jam: '+esc(j.jam||'-')+'</div>',true);
      setStatus(j.duplicate?'Kehadiran hari ini sudah tercatat.':'✅ Kehadiran siswa berhasil dicatat.');
      cooldown=Date.now()+15000;
    }else{
      setResult('<strong>❌ Absensi gagal</strong><span>'+esc(j.message||'Wajah tidak dikenali.')+'</span>',false);
      cooldown=Date.now()+3000;
    }
    resetLiveness();
  }catch(e){
    setResult('<strong>❌ Gagal memproses</strong><span>'+esc(e.message||'Wajah belum terbaca.')+'</span>',false);
    cooldown=Date.now()+3000;resetLiveness();
  }finally{autoBusy=false}
}
async function start(){
  if(!modelsReady)return;
  if(autoBusy||enrollmentBusy){setResult('<strong>⏳ Proses sedang berjalan</strong><span>Tunggu sampai proses sebelumnya selesai.</span>',false);return}
  if(stream)stream.getTracks().forEach(t=>t.stop());
  try{
    if(!navigator.mediaDevices||!navigator.mediaDevices.getUserMedia)throw Error('Kamera memerlukan HTTPS dan izin browser yang aktif.');
    stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:'user',width:{ideal:720},height:{ideal:720}},audio:false});
    video.srcObject=stream;await video.play();
    resetLiveness();
    if(liveTimer)clearInterval(liveTimer);if(lightTimer)clearInterval(lightTimer);
    lightTimer=setInterval(light,500);liveTimer=setInterval(tick,220);
    btnStart.textContent='🔄 Kamera Aktif';setStatus('Kamera aktif. Kedip sekali untuk verifikasi.');
  }catch(e){
    stream=null;setResult('<strong>❌ Kamera tidak dapat digunakan</strong><span>'+esc(e.message||'Izinkan kamera di browser/HP.')+'</span>',false);
  }
}
async function capture(){
  if(enrollmentBusy||autoBusy)return;
  try{const d=await getDescriptor();window.__studentDescriptor=d;setResult('<strong>✅ Wajah tertangkap</strong><span>Descriptor sementara siap dipakai.</span>',true)}
  catch(e){setResult('<strong>❌ Gagal menangkap</strong><span>'+esc(e.message)+'</span>',false)}
}
async function save(){
  if(!sid.value)return setResult('<strong>⚠️ Pilih siswa</strong><span>Tentukan siswa yang akan didaftarkan.</span>',false);
  if(!livenessPassed)return setResult('<strong>⚠️ Verifikasi diperlukan</strong><span>Aktifkan kamera, kedip sekali, lalu daftar wajah.</span>',false);
  if(enrollmentBusy||autoBusy)return;
  enrollmentBusy=true;btnCapture.disabled=btnScan.disabled=btnSave.disabled=true;
  try{
    setResult('<strong>📸 Mengambil 3 sampel...</strong><span>Jaga wajah tetap jelas dan menghadap kamera.</span>');
    const a=[];
    for(let i=0;i<3;i++){
      setStatus('Sampel '+(i+1)+' dari 3...');
      a.push(await getDescriptor());
      if(i<2)await new Promise(r=>setTimeout(r,850));
    }
    const avg=new Array(128).fill(0);
    a.forEach(d=>d.forEach((v,i)=>avg[i]+=v));
    for(let i=0;i<128;i++)avg[i]/=a.length;
    const b=new URLSearchParams({aksi:'save',id_siswa:sid.value,descriptor:JSON.stringify(avg),face_nonce:FACE_NONCE});
    const response=await fetch('scan_qr.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:b});
    if(!response.ok)throw Error('Server gagal menyimpan wajah (HTTP '+response.status+').');
    const j=await response.json();
    setResult('<strong>'+(j.ok?'✅ Berhasil':'❌ Gagal')+'</strong><span>'+esc(j.message||'Proses selesai.')+'</span>',j.ok);
    if(j.ok){
      const option=sid.options[sid.selectedIndex];
      if(option&&!option.textContent.includes('✓ Terdaftar'))option.textContent+=' ✓ Terdaftar';
      const row=document.querySelector('.sw-row[data-sid="'+Number(sid.value)+'"]');
      const reg=row?.querySelector('.sw-reg-status');if(reg)reg.textContent='✅ Terdaftar';
      setStatus('Pendaftaran wajah selesai. Pilih mode absensi otomatis dengan mengosongkan pilihan, lalu verifikasi ulang.');
    }
    resetLiveness();
  }catch(e){
    setResult('<strong>❌ Pendaftaran gagal</strong><span>'+esc(e.message||'Gagal mendaftarkan wajah.')+'</span>',false);
    resetLiveness();
  }finally{enrollmentBusy=false}
}
document.querySelectorAll('.sw-rereg').forEach(btn=>btn.addEventListener('click',()=>{
  sid.value=btn.dataset.sid;resetLiveness();
  setResult('<strong>🔄 Siap daftar ulang</strong><span>Kedip sekali, lalu sistem mengambil 3 sampel wajah baru.</span>',true);
}));
btnStart.onclick=start;btnCapture.onclick=capture;btnScan.onclick=autoScan;btnSave.onclick=save;
sid.onchange=()=>{
  resetLiveness();
  setStatus(sid.value?'Mode pendaftaran: verifikasi wajah siswa yang dipilih.':'Mode absensi otomatis: kedip sekali untuk mengenali siswa.');
};
(async()=>{
  try{
    setStatus('Memuat model wajah...');
    await Promise.all([
      faceapi.nets.tinyFaceDetector.loadFromUri(MODEL),
      faceapi.nets.faceLandmark68TinyNet.loadFromUri(MODEL),
      faceapi.nets.faceRecognitionNet.loadFromUri(MODEL)
    ]);
    modelsReady=true;badge(modelBadge,'Model: ✅ siap','ok');btnStart.disabled=false;setStatus('Model siap. Aktifkan kamera.');
  }catch(e){
    badge(modelBadge,'Model: ❌ gagal','err');
    setStatus('Model wajah gagal dimuat. Periksa koneksi internet atau CDN model, lalu muat ulang halaman.');
    setResult('<strong>❌ Model wajah gagal dimuat</strong><span>'+esc(e.message||'Koneksi model tidak tersedia.')+'</span>',false);
  }
})();
});
</script></body></html>