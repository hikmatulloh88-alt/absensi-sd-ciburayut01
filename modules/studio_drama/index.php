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
$nama_sekolah  = trim((string)($school_ctx['nama_sekolah'] ?? 'SDN Ciburayut 01')) ?: 'SDN Ciburayut 01';

function sd_h($val): string
{
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['sd_csrf_token'])) {
    $_SESSION['sd_csrf_token'] = bin2hex(random_bytes(24));
}
$sd_csrf = (string)$_SESSION['sd_csrf_token'];

$menu_aktif = 'studio_drama';
$page_title = $nama_aplikasi . ' — Prompt Flow & Nuvgen';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';

$sd_css_ver = is_file(__DIR__ . '/style.css') ? (string)filemtime(__DIR__ . '/style.css') : '1';
$sd_tpl_ver = is_file(__DIR__ . '/templates.js') ? (string)filemtime(__DIR__ . '/templates.js') : '1';
$sd_app_ver = is_file(__DIR__ . '/app.js') ? (string)filemtime(__DIR__ . '/app.js') : '1';
?>

<link rel="stylesheet" href="/absensi_sd/modules/studio_drama/style.css?v=<?= sd_h($sd_css_ver); ?>">

<main class="main-content" id="sdStudioRoot" data-csrf="<?= sd_h($sd_csrf); ?>" data-school="<?= sd_h($nama_sekolah); ?>">
  <div class="gf-wrap">
    <!-- Header Ringkas -->
    <section class="gf-top glass">
      <div class="gf-top-main">
        <div>
          <span class="gf-kicker">GAYA GOOGLE FLOW &amp; NUVGEN VEO 3.1</span>
          <h1>✨ Buat Prompt Video Bagus (8 Detik / Klip)</h1>
          <p>Cukup ketik adegan pakai bahasa Indonesia santai — langsung jadi prompt sinematik siap tempel ke <strong>Google Flow</strong> atau <strong>Nuvgen</strong>, bisa sambung terus antar adegan.</p>
        </div>
        <div class="gf-top-actions">
          <select id="sdProjectSelect" class="gf-select sm" title="Proyek tersimpan">
            <option value="">-- Draf Aktif --</option>
          </select>
          <button type="button" class="gf-btn muted sm" id="sdBtnSaveProject">💾 Simpan</button>
          <button type="button" class="gf-btn danger sm" id="sdBtnDeleteProject" hidden>🗑️</button>
          <a href="/absensi_sd/modules/sambung_video/index.php" class="gf-btn accent sm">🎬 Gabung Video ➜</a>
        </div>
      </div>

      <!-- Contoh Cepat 1-Klik -->
      <div class="gf-starter-row">
        <span class="gf-muted">Contoh cepat:</span>
        <div class="gf-starter-pills" id="sdStarterPills"></div>
      </div>
    </section>

    <!-- Pengaturan Karakter & Latar (Terlipat Rapi, Opsional Ubah) -->
    <section class="gf-card glass">
      <div class="gf-card-head">
        <div>
          <h2>🎭 Tokoh &amp; Gaya Film <small class="gf-muted" id="sdSetupSummary"></small></h2>
        </div>
        <button type="button" class="gf-btn muted sm" id="sdBtnToggleSetup" aria-expanded="false">⚙️ Atur Tokoh &amp; Lokasi</button>
      </div>

      <div id="sdSetupBody" hidden>
        <div class="gf-row3">
          <label class="gf-field">
            <span>Judul Cerita</span>
            <input type="text" id="sdTitle" class="gf-input sm" placeholder="Mis. Misteri Kelas Malam">
          </label>
          <label class="gf-field">
            <span>Gaya Visual Film</span>
            <select id="sdStyle" class="gf-select sm"></select>
          </label>
          <label class="gf-field">
            <span>Pilih Latar Lokasi Cepat</span>
            <select id="sdSettingPreset" class="gf-select sm">
              <option value="">-- Pilih preset lokasi --</option>
            </select>
          </label>
        </div>

        <label class="gf-field" style="margin-top:8px">
          <span>Deskripsi Latar (otomatis terisi saat pilih preset, boleh diubah bebas)</span>
          <input type="text" id="sdSettingText" class="gf-input sm" placeholder="Mis. Lorong sekolah gelap saat hujan malam...">
        </label>

        <div class="gf-char-head">
          <strong>Daftar Tokoh (supaya wajah &amp; baju tidak berubah tiap klip)</strong>
          <button type="button" class="gf-btn muted sm" id="sdBtnAddChar">➕ Tambah Tokoh</button>
        </div>
        <div class="gf-char-list" id="sdCharList"></div>
      </div>
    </section>

    <!-- KOTAK UTAMA MIRIP GOOGLE FLOW & NUVGEN -->
    <section class="gf-composer glass">
      <!-- Baris Mode Persis Nuvgen & G Flow -->
      <div class="gf-composer-bar">
        <div class="gf-mode-tabs" role="tablist" aria-label="Mode Pembuatan Video">
          <button type="button" class="gf-mode-btn active" data-gf-mode="text">📝 Teks saja</button>
          <button type="button" class="gf-mode-btn" data-gf-mode="frames">🎞️ Frame awal &amp; akhir</button>
          <button type="button" class="gf-mode-btn" data-gf-mode="ingredients">🖼️ Referensi gambar</button>
        </div>

        <div class="gf-chip-bar">
          <select id="sdClipDuration" class="gf-select sm" title="Durasi klip">
            <option value="8" selected>⏱️ 8 detik</option>
            <option value="5">⏱️ 5 detik</option>
            <option value="10">⏱️ 10 detik</option>
          </select>
          <select id="sdPromptLang" class="gf-select sm" title="Bahasa hasil prompt">
            <option value="en" selected>🌐 Prompt Inggris (Terbaik Veo/Flow)</option>
            <option value="id">🇮🇩 Prompt Indonesia</option>
          </select>
        </div>
      </div>

      <div class="gf-mode-hint" id="sdModeHint">
        💡 Mode <strong>Teks saja</strong>: cocok untuk klip pertama atau ganti tempat baru.
      </div>

      <!-- Pilih Tokoh, Kamera & Ekspresi -->
      <div class="gf-pills-row">
        <div class="gf-char-chips" id="sdActiveCharChips"></div>
      </div>

      <div class="gf-row2">
        <label class="gf-field">
          <span>Gerakan Kamera</span>
          <select id="sdCamSelect" class="gf-select sm"></select>
        </label>
        <label class="gf-field">
          <span>Ekspresi / Suasana Adegan</span>
          <select id="sdMoodSelect" class="gf-select sm"></select>
        </label>
      </div>

      <!-- Input Bahasa Santai -->
      <label class="gf-field" style="margin-top:10px">
        <span>Tulis Adegan yang Kamu Bayangkan (Pakai Bahasa Indonesia Santai Saja)</span>
        <textarea id="sdActionInput" class="gf-textarea" rows="3" placeholder="Contoh: Raka berjalan pelan di koridor sekolah saat hujan malam sambil menyorotkan senter kecil..."></textarea>
      </label>

      <label class="gf-field" style="margin-top:8px">
        <span>Dialog / Ucapan Tokoh di Adegan Ini (Opsional)</span>
        <input type="text" id="sdDialogueInput" class="gf-input sm" placeholder="Mis. &quot;Siapa di sana?!&quot; (kosongkan jika tanpa ucapan)">
      </label>

      <!-- HASIL PROMPT BAGUS LANGSUNG MUNCUL REAL-TIME -->
      <div class="gf-live-result">
        <div class="gf-live-head">
          <strong>✨ Hasil Prompt Bagus (Siap Tempel ke Nuvgen / Google Flow)</strong>
          <div class="gf-btn-group">
            <button type="button" class="gf-btn muted sm" id="sdBtnAddToFlow">➕ Simpan ke Urutan Adegan</button>
            <button type="button" class="gf-btn primary" id="sdBtnCopyLive">📋 Copy Prompt</button>
          </div>
        </div>
        <textarea id="sdLivePromptOut" class="gf-prompt-out" rows="4" readonly></textarea>
      </div>
    </section>

    <!-- TIMELINE ADEGAN (SCENEBUILDER G FLOW) -->
    <section class="gf-card glass">
      <div class="gf-card-head">
        <div>
          <h2>🎞️ Urutan Adegan Bersambung (<span id="sdSceneCountLabel">0 Klip</span> · <span id="sdTotalDurLabel">00:00</span>)</h2>
          <small class="gf-muted">Klik <strong>➕ Lanjut Adegan Berikutnya</strong> untuk bikin sambungan klip 8 detik selanjutnya dengan karakter &amp; gaya tetap.</small>
        </div>
        <div class="gf-btn-group">
          <button type="button" class="gf-btn primary sm" id="sdBtnContinueScene">➕ Lanjut Adegan (+8d)</button>
          <button type="button" class="gf-btn muted sm" id="sdBtnCopyAll">📋 Copy Semua</button>
          <button type="button" class="gf-btn muted sm" id="sdBtnDownloadTxt">⬇️ .TXT</button>
        </div>
      </div>

      <div class="gf-flow-list" id="sdFlowList"></div>
    </section>
  </div>
</main>

<script src="/absensi_sd/modules/studio_drama/templates.js?v=<?= sd_h($sd_tpl_ver); ?>"></script>
<script src="/absensi_sd/modules/studio_drama/app.js?v=<?= sd_h($sd_app_ver); ?>"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
