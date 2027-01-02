<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');

require_once __DIR__ . '/../../config/database.php';
if (isset($koneksi) && $koneksi instanceof mysqli && !function_exists('app_current_school')) {
    $sb_file = __DIR__ . '/../../config/schema_bootstrap.php';
    if (is_file($sb_file)) {
        require_once $sb_file;
    }
}
$ta_file = __DIR__ . '/../../config/tahun_ajaran.php';
if (is_file($ta_file)) {
    require_once $ta_file;
}

$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['id' => 1, 'nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN Ciburayut 01'];
$nama_aplikasi = trim((string)($school_ctx['nama_aplikasi'] ?? 'SICIBU')) ?: 'SICIBU';

function sd_h($val): string
{
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['sd_csrf_token'])) {
    $_SESSION['sd_csrf_token'] = bin2hex(random_bytes(24));
}
$sd_csrf = (string)$_SESSION['sd_csrf_token'];

$menu_aktif = 'studio_drama';
$page_title = $nama_aplikasi . ' — Prompt Nuvgen & G Flow';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';

$sd_css_ver = is_file(__DIR__ . '/style.css') ? (string)filemtime(__DIR__ . '/style.css') : '1';
$sd_tpl_ver = is_file(__DIR__ . '/templates.js') ? (string)filemtime(__DIR__ . '/templates.js') : '1';
$sd_app_ver = is_file(__DIR__ . '/app.js') ? (string)filemtime(__DIR__ . '/app.js') : '1';
?>

<link rel="stylesheet" href="/absensi_sd/modules/studio_drama/style.css?v=<?= sd_h($sd_css_ver); ?>">

<main class="main-content" id="sdStudioRoot" data-csrf="<?= sd_h($sd_csrf); ?>">
  <div class="nv-wrap">
    <!-- TEMPEL CERITA & DIALOG DARI CHAT AI -->
    <section class="nv-card glass nv-smart-box">
      <div class="nv-head">
        <div>
          <h2>⚡ Tempel Cerita &amp; Dialog dari Chat AI</h2>
          <small class="nv-muted">Copas cerita atau daftar dialog hasil diskusi AI Anda — langsung digabung otomatis ke prompt video, dan bisa dicopas dialognya saja.</small>
        </div>
        <div class="nv-top-btns">
          <select id="sdDuration" class="nv-select sm" title="Durasi Video Nuvgen / Flow">
            <option value="15" selected>⏱️ 15 detik (Nuvgen)</option>
            <option value="8">⏱️ 8 detik (Veo / Flow)</option>
            <option value="10">⏱️ 10 detik</option>
            <option value="5">⏱️ 5 detik</option>
          </select>
          <select id="sdStyle" class="nv-select sm" title="Gaya Visual"></select>
          <select id="sdLang" class="nv-select sm" title="Bahasa Prompt">
            <option value="en" selected>🌐 Inggris (Terbaik)</option>
            <option value="id">🇮🇩 Indonesia</option>
          </select>
          <button type="button" class="nv-btn muted sm" id="sdBtnReset" title="Kosongkan untuk cerita baru">✨ Cerita Baru</button>
          <button type="button" class="nv-btn muted sm" id="sdBtnCopyAskAi" title="Copy contoh pertanyaan singkat untuk meminta chat AI merapikan cerita">📋 Copy Pertanyaan Bantu ke AI</button>
        </div>
      </div>

      <div class="nv-row2">
        <div class="nv-field">
          <div class="nv-dlg-head">
            <span>1. Tempel Cerita / Daftar Adegan</span>
            <button type="button" class="nv-btn muted sm" id="sdBtnPasteClip">📋 Tempel</button>
          </div>
          <textarea id="sdSmartPasteInput" class="nv-textarea" rows="4" placeholder="Tempel naskah/adegan dari AI di sini (boleh sudah ada dialognya atau aksi saja)..."></textarea>
          <button type="button" class="nv-btn primary sm" id="sdBtnSmartParse" style="margin-top:4px">⚡ Buat Prompt Karakter, Gambar &amp; Video</button>
        </div>

        <div class="nv-field">
          <div class="nv-dlg-head">
            <span>2. Tempel Daftar Dialog Saja (Bisa Multi-Tokoh per Adegan!)</span>
            <button type="button" class="nv-btn muted sm" id="sdBtnPasteDlgClip">📋 Tempel</button>
          </div>
          <textarea id="sdBulkDlgInput" class="nv-textarea" rows="4" placeholder="Copas bebas percakapan per adegan (bisa 2+ orang ngobrol di 1 adegan):
1. Ujang: &quot;Dingin sekali malam ini...&quot;
Salsa: &quot;Iya, jangan jauh-jauh dari sini!&quot;
2. Ujang: &quot;Ssst, dengar suara itu?!&quot;"></textarea>
          <button type="button" class="nv-btn accent sm" id="sdBtnApplyBulkDlg" style="margin-top:4px">💬 Gabungkan Dialog ke Urutan Adegan</button>
        </div>
      </div>
    </section>

    <!-- 1. PROMPT KARAKTER (KARAKTER SHEET) -->
    <section class="nv-card glass">
      <div class="nv-head">
        <div>
          <h2>1️⃣ Prompt Karakter (Kunci Wajah &amp; Baju)</h2>
          <small class="nv-muted">Copy ke menu <strong>Karakter Sheet / Gambar</strong> di Nuvgen agar wajah &amp; pakaian tokoh tidak berubah di semua adegan.</small>
        </div>
        <button type="button" class="nv-btn primary sm" id="sdBtnAddChar">➕ Tambah Tokoh</button>
      </div>
      <div class="nv-char-list" id="sdCharList"></div>
    </section>

    <!-- DAFTAR URUTAN ADEGAN TERSIMPAN -->
    <section class="nv-card glass">
      <div class="nv-head">
        <div>
          <h2>🎞️ Urutan Adegan (<span id="sdSceneCount">0 Adegan</span>)</h2>
          <small class="nv-muted">Klik <strong>Copy Gambar</strong> lalu <strong>Copy Video</strong> berurutan. Agar Klip #1 → #2 nyambung mulus, aktifkan <strong>Sambung Estafet</strong> dan pakai frame akhir Klip #1 sebagai <em>Frame Awal</em> Klip #2 di Nuvgen.</small>
        </div>
        <div class="nv-top-btns">
          <label class="nv-check" title="Kunci pose akhir klip N & lanjutkan persis di klip N+1 agar video berurutan nyambung">
            <input type="checkbox" id="sdChkRelayMode" checked>
            <span>🔗 Mode Sambung Estafet</span>
          </label>
          <button type="button" class="nv-btn muted sm" id="sdBtnAddScene">➕ Tambah Adegan</button>
          <button type="button" class="nv-btn muted sm" id="sdBtnCopyAllTxt">⬇️ Unduh Semua Prompt (.TXT)</button>
        </div>
      </div>
      <div class="nv-scene-list" id="sdSceneList"></div>
    </section>
  </div>
</main>

<script src="/absensi_sd/modules/studio_drama/templates.js?v=<?= sd_h($sd_tpl_ver); ?>"></script>
<script src="/absensi_sd/modules/studio_drama/app.js?v=<?= sd_h($sd_app_ver); ?>"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
