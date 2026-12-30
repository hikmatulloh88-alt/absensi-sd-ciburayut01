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
    <!-- Header Simpel -->
    <section class="nv-card glass">
      <div class="nv-top">
        <div>
          <span class="nv-kicker">PEMBUAT PROMPT BEBAS · NUVGEN &amp; GOOGLE FLOW</span>
          <h1>✨ Buat Prompt Karakter, Gambar &amp; Video (15d / 8d)</h1>
          <p>Untuk drama genre apa saja (action, horor, romantis, komedi, keluarga, fantasi). Tempel hasil diskusi AI Anda atau tulis santai — otomatis jadi <strong>Prompt Karakter</strong>, <strong>Prompt Gambar</strong>, dan <strong>Prompt Video</strong>.</p>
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
          <a href="/absensi_sd/modules/sambung_video/index.php" class="nv-btn accent sm">🎬 Sambung Video ➜</a>
        </div>
      </div>
    </section>

    <!-- SOLUSI CERDAS ANTI RIBET: TEMPEL HASIL DISKUSI AI -->
    <section class="nv-card glass nv-smart-box">
      <div class="nv-head">
        <div>
          <h2>⚡ Tempel Hasil Diskusi Cerita dari AI (Otomatis Isi Semua, Anti Capek Ngetik)</h2>
          <small class="nv-muted">Sudah diskusi cerita sama Gemini/ChatGPT/Meta AI? Tempel teks ceritanya di sini → otomatis terdeteksi tokohnya, gayanya, lokasinya, dan langsung jadi seluruh prompt gambar + video.</small>
        </div>
        <div class="nv-top-btns">
          <button type="button" class="nv-btn muted sm" id="sdBtnCopyAskAi" title="Copy contoh pertanyaan singkat untuk meminta chat AI merapikan cerita Anda">📋 Copy Pertanyaan Bantu ke AI</button>
          <button type="button" class="nv-btn muted sm" id="sdBtnPasteClip">📋 Tempel</button>
        </div>
      </div>
      <textarea id="sdSmartPasteInput" class="nv-textarea" rows="3" placeholder="Tempel cerita bebas dari hasil chat AI di sini (genre apa saja: romantis, horor, action, keluarga, fantasi, komedi)... Contoh:
Tokoh:
- Raka (pria muda jaket kulit hitam)
- Nina (wanita muda mantel krem)
Adegan:
1. Raka menunggu di stasiun kereta yang sepi saat hujan malam.
2. Nina berlari menghampiri sambil membawa payung dan berkata: &quot;Maaf aku terlambat!&quot;"></textarea>
      <div class="nv-smart-foot">
        <button type="button" class="nv-btn primary" id="sdBtnSmartParse">⚡ Otomatis Buat Prompt Karakter, Gambar &amp; Video</button>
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

    <!-- 2 & 3. PEMBUAT GAMBAR ADEGAN & GENERATE VIDEO -->
    <section class="nv-card glass nv-main-box">
      <div class="nv-head">
        <div>
          <h2 id="sdComposerHeading">🎬 Susun / Edit Adegan</h2>
          <small class="nv-muted">Klik tokoh, sesuaikan aksi bila perlu → langsung dapat prompt <strong>Gambar Adegan</strong> dan <strong>Generate Video</strong>.</small>
        </div>
        <label class="nv-check">
          <input type="checkbox" id="sdChkUseImgRef" checked>
          <span>Pakai gambar adegan sebagai referensi saat generate video</span>
        </label>
      </div>

      <div class="nv-pills-row" id="sdCharChips"></div>

      <div class="nv-row3" style="margin-top:8px">
        <label class="nv-field">
          <span>Lokasi / Suasana (Banyak Pilihan Bebas)</span>
          <select id="sdSettingPreset" class="nv-select sm"></select>
        </label>
        <label class="nv-field">
          <span>Gerakan Kamera</span>
          <select id="sdCamera" class="nv-select sm"></select>
        </label>
        <label class="nv-field">
          <span>Ekspresi Tokoh</span>
          <select id="sdMood" class="nv-select sm"></select>
        </label>
      </div>

      <label class="nv-field" style="margin-top:8px">
        <span>Detail Lokasi (tetap konsisten antar adegan, boleh ubah bebas)</span>
        <input type="text" id="sdSettingText" class="nv-input sm" placeholder="Mis. jalanan kota hujan malam, kafe hangat, kantor modern, rumah tua...">
      </label>

      <div class="nv-row2" style="margin-top:8px">
        <label class="nv-field">
          <span>Kejadian / Aksi Adegan (Bahasa Indonesia santai)</span>
          <textarea id="sdAction" class="nv-textarea" rows="3" placeholder="Mis. Dimas berjalan pelan di trotoar hujan malam sambil melihat ponsel..."></textarea>
        </label>
        <div class="nv-field">
          <div class="nv-dlg-head">
            <span>💬 Dialog / Suara Tokoh (untuk Video &amp; TTS Nuvgen)</span>
            <div class="nv-top-btns">
              <select id="sdSpeaker" class="nv-select sm" title="Siapa yang berbicara"></select>
              <button type="button" class="nv-btn muted sm" id="sdBtnSuggestDlg" title="Isikan saran kalimat dialog sesuai aksi adegan">✨ Saran</button>
              <button type="button" class="nv-btn muted sm" id="sdBtnSpeakDraft" title="Dengar suara ucapan gratis di browser">🔊</button>
              <button type="button" class="nv-btn muted sm" id="sdBtnCopyDlg" title="Salin teks ucapan saja untuk ditempel ke Text to Speech Nuvgen">📋 Copy Teks</button>
            </div>
          </div>
          <textarea id="sdDialogue" class="nv-textarea" rows="3" placeholder="Mis. &quot;Siapa di sana?!&quot; (atau klik ✨ Saran)"></textarea>
        </div>
      </div>

      <!-- 2 HASIL PROMPT BERDAMPINGAN -->
      <div class="nv-row2 nv-results">
        <div class="nv-out-card">
          <div class="nv-out-head">
            <strong>2️⃣ Prompt Buat Gambar Adegan</strong>
            <button type="button" class="nv-btn primary sm" id="sdBtnCopyImg">📋 Copy Gambar</button>
          </div>
          <textarea id="sdOutImage" class="nv-prompt-box" rows="5" readonly></textarea>
        </div>

        <div class="nv-out-card">
          <div class="nv-out-head">
            <strong>3️⃣ Prompt Generate Video (<span id="sdDurLabel">15</span> dtk)</strong>
            <button type="button" class="nv-btn primary sm" id="sdBtnCopyVid">📋 Copy Video</button>
          </div>
          <textarea id="sdOutVideo" class="nv-prompt-box" rows="5" readonly></textarea>
        </div>
      </div>

      <div class="nv-actions-foot">
        <button type="button" class="nv-btn muted sm" id="sdBtnSaveScene">💾 Simpan Adegan ke Daftar</button>
        <button type="button" class="nv-btn primary" id="sdBtnNextScene">➕ Simpan &amp; Lanjut Adegan Berikutnya</button>
      </div>
    </section>

    <!-- DAFTAR URUTAN ADEGAN TERSIMPAN -->
    <section class="nv-card glass">
      <div class="nv-head">
        <div>
          <h2>🎞️ Urutan Adegan (<span id="sdSceneCount">0 Adegan</span>)</h2>
          <small class="nv-muted">Tinggal klik <strong>Copy Gambar</strong> lalu <strong>Copy Video</strong> berurutan dari Adegan #1 ke Nuvgen / Google Flow.</small>
        </div>
        <div class="nv-top-btns">
          <button type="button" class="nv-btn accent sm" id="sdBtnAutoFillDialogs" title="Isi otomatis draf ucapan di adegan yang dialognya masih kosong">✨ Isi Draf Dialog Kosong</button>
          <button type="button" class="nv-btn muted sm" id="sdBtnDownloadDlgTxt" title="Unduh semua teks dialog untuk Text-to-Speech">💬 Dialog (.TXT)</button>
          <button type="button" class="nv-btn muted sm" id="sdBtnDownloadSrt" title="Unduh subtitle ber-timestamp untuk Sambung Video">⬇️ .SRT</button>
          <button type="button" class="nv-btn muted sm" id="sdBtnCopyAllTxt">⬇️ Semua Prompt (.TXT)</button>
        </div>
      </div>
      <div class="nv-scene-list" id="sdSceneList"></div>
    </section>
  </div>
</main>

<script src="/absensi_sd/modules/studio_drama/templates.js?v=<?= sd_h($sd_tpl_ver); ?>"></script>
<script src="/absensi_sd/modules/studio_drama/app.js?v=<?= sd_h($sd_app_ver); ?>"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
