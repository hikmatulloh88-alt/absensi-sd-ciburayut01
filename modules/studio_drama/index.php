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
          <p>Tulis adegan santai atau masukkan cerita panjang hasil diskusi dengan AI — otomatis jadi rangkaian prompt sinematik siap copy ke <strong>Google Flow</strong> &amp; <strong>Nuvgen</strong>, mendukung film panjang per Bab hingga 1–2 jam.</p>
        </div>
        <div class="gf-top-actions">
          <select id="sdProjectSelect" class="gf-select sm" title="Proyek tersimpan">
            <option value="">-- Draf Aktif --</option>
          </select>
          <button type="button" class="gf-btn muted sm" id="sdBtnNewFilm">✨ Film Baru</button>
          <button type="button" class="gf-btn primary sm" id="sdBtnSaveProject">💾 Simpan</button>
          <button type="button" class="gf-btn danger sm" id="sdBtnDeleteProject" hidden>🗑️</button>
          <a href="/absensi_sd/modules/sambung_video/index.php" class="gf-btn accent sm">🎬 Gabung Video ➜</a>
        </div>
      </div>

      <!-- Contoh Cepat 1-Klik -->
      <div class="gf-starter-row">
        <span class="gf-muted">Contoh bawaan:</span>
        <div class="gf-starter-pills" id="sdStarterPills"></div>
      </div>
    </section>

    <!-- Bar Pengaturan Tokoh, Gaya & Masukkan Cerita Panjang -->
    <section class="gf-card glass">
      <div class="gf-card-head">
        <div>
          <h2>🎭 Tokoh, Latar &amp; Cerita Sendiri <small class="gf-muted" id="sdSetupSummary"></small></h2>
        </div>
        <div class="gf-btn-group">
          <button type="button" class="gf-btn primary sm" id="sdBtnToggleStoryImport" aria-expanded="false">📥 Masukkan Cerita Baru (Dari Chat AI)</button>
          <button type="button" class="gf-btn muted sm" id="sdBtnToggleSetup" aria-expanded="false">⚙️ Atur Tokoh &amp; Lokasi</button>
        </div>
      </div>

      <!-- Panel Masukkan Cerita Baru (Teks Biasa dari Diskusi AI, TANPA JSON) -->
      <div id="sdBulkStoryBody" class="gf-drawer" hidden>
        <div class="gf-bulk-head">
          <div>
            <strong>📥 Tempel Cerita Baru / Hasil Diskusi dari Gemini atau ChatGPT (Teks Biasa, Bukan JSON)</strong>
            <div class="gf-muted">Setiap baris, nomor urut (1, 2, 3...), atau kalimat otomatis dipecah menjadi klip 8 detik yang karakternya tetap nyambung.</div>
          </div>
          <div class="gf-btn-group">
            <select id="sdGuideMinutes" class="gf-select sm" title="Perkiraan durasi bagian/bab yang mau diminta ke AI">
              <option value="3">±3 menit (~22 klip)</option>
              <option value="5" selected>±5 menit (~38 klip)</option>
              <option value="10">±10 menit (~75 klip)</option>
              <option value="15">±15 menit (~112 klip)</option>
            </select>
            <button type="button" class="gf-btn muted sm" id="sdBtnCopyAiGuide" title="Copy perintah teks biasa untuk ditempel ke chat AI saat diskusi cerita">📋 Copy Petunjuk untuk Chat AI</button>
          </div>
        </div>

        <textarea id="sdBulkStoryInput" class="gf-textarea" rows="5" placeholder="Tempel hasil cerita atau daftar adegan dari diskusi AI di sini... Contoh:
1. Raka berdiri di depan gerbang sekolah tua saat hujan deras malam hari membawa senter.
2. Tiba-tiba Raka mendengar suara langkah kaki dari dalam kelas 6. Raka berbisik: &quot;Siapa di dalam?&quot;
3. Raka memberanikan diri membuka pintu kayu yang berderit pelan."></textarea>

        <div class="gf-btn-group" style="margin-top:8px">
          <button type="button" class="gf-btn primary sm" id="sdBtnApplyStoryCurrent">⚡ Masukkan ke Bab Aktif (<span id="sdActiveChapNameInline">Bab 1</span>)</button>
          <button type="button" class="gf-btn accent sm" id="sdBtnApplyStoryNewChap">📖 Buat Sebagai Bab Baru</button>
          <button type="button" class="gf-btn muted sm" id="sdBtnClearBulkStory">Bersihkan</button>
        </div>
      </div>

      <!-- Panel Pengaturan Tokoh & Latar -->
      <div id="sdSetupBody" class="gf-drawer" hidden>
        <div class="gf-row3">
          <label class="gf-field">
            <span>Judul Film</span>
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
          <strong>Daftar Tokoh (supaya wajah &amp; baju tidak berubah dari menit awal hingga akhir film)</strong>
          <button type="button" class="gf-btn muted sm" id="sdBtnAddChar">➕ Tambah Tokoh</button>
        </div>
        <div class="gf-char-list" id="sdCharList"></div>
      </div>
    </section>

    <!-- KOTAK UTAMA MIRIP GOOGLE FLOW & NUVGEN -->
    <section class="gf-composer glass">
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

      <label class="gf-field" style="margin-top:10px">
        <span>Tulis Adegan Ini (Bahasa Indonesia Santai)</span>
        <textarea id="sdActionInput" class="gf-textarea" rows="3" placeholder="Contoh: Raka berjalan pelan di koridor sekolah saat hujan malam sambil menyorotkan senter kecil..."></textarea>
      </label>

      <label class="gf-field" style="margin-top:8px">
        <span>Dialog / Ucapan Tokoh di Adegan Ini (Opsional)</span>
        <input type="text" id="sdDialogueInput" class="gf-input sm" placeholder="Mis. &quot;Siapa di sana?!&quot; (kosongkan jika tanpa ucapan)">
      </label>

      <div class="gf-live-result">
        <div class="gf-live-head">
          <strong>✨ Hasil Prompt Bagus (Siap Tempel ke Nuvgen / Google Flow)</strong>
          <div class="gf-btn-group">
            <button type="button" class="gf-btn muted sm" id="sdBtnAddToFlow">➕ Simpan ke Bab Aktif</button>
            <button type="button" class="gf-btn primary" id="sdBtnCopyLive">📋 Copy Prompt</button>
          </div>
        </div>
        <textarea id="sdLivePromptOut" class="gf-prompt-out" rows="4" readonly></textarea>
      </div>
    </section>

    <!-- TIMELINE ADEGAN PER BAB (MENDUKUNG FILM 1-2 JAM) -->
    <section class="gf-card glass">
      <div class="gf-card-head">
        <div>
          <h2>🎞️ Urutan Adegan Film (<span id="sdTotalFilmLabel">Total Film: 0 Klip · 00:00</span>)</h2>
          <small class="gf-muted">Film panjang 1–2 jam otomatis rapi jika dibagi per <strong>Bab / Episode</strong> (semua Bab memakai tokoh &amp; gaya yang sama).</small>
        </div>
        <div class="gf-btn-group">
          <button type="button" class="gf-btn primary sm" id="sdBtnContinueScene">➕ Lanjut Adegan (+8d)</button>
          <button type="button" class="gf-btn muted sm" id="sdBtnCopyAll">📋 Copy Bab Ini</button>
          <button type="button" class="gf-btn muted sm" id="sdBtnDownloadTxt">⬇️ .TXT</button>
          <button type="button" class="gf-btn muted sm" id="sdBtnExportBackup" title="Simpan cadangan file proyek film">📤 Cadangkan</button>
          <button type="button" class="gf-btn muted sm" id="sdBtnImportBackup" title="Buka file cadangan proyek film">📂 Buka File</button>
          <input type="file" id="sdInputBackup" accept=".json,.drama,application/json" hidden>
        </div>
      </div>

      <!-- Bar Bab / Chapter -->
      <div class="gf-chapter-bar">
        <div class="gf-chapter-tabs" id="sdChapterTabs"></div>
        <div class="gf-btn-group">
          <button type="button" class="gf-btn accent sm" id="sdBtnAddChapter">➕ Bab Baru</button>
          <button type="button" class="gf-btn muted sm" id="sdBtnRenameChapter" title="Ubah nama bab">✏️ Nama Bab</button>
          <button type="button" class="gf-btn danger sm" id="sdBtnDeleteChapter" title="Hapus bab aktif">✕ Hapus Bab</button>
        </div>
      </div>

      <!-- Filter Status Generate -->
      <div class="gf-filter-bar">
        <div class="gf-btn-group" id="sdFilterGroup">
          <button type="button" class="gf-pill active" data-filter="all">Semua (<span id="sdCntAll">0</span>)</button>
          <button type="button" class="gf-pill" data-filter="pending">⏳ Belum Generate (<span id="sdCntPending">0</span>)</button>
          <button type="button" class="gf-pill" data-filter="done">✅ Sudah Generate (<span id="sdCntDone">0</span>)</button>
        </div>
        <span class="gf-muted" id="sdChapMetaLabel">Bab ini: 0 klip (00:00)</span>
      </div>

      <div class="gf-flow-list" id="sdFlowList"></div>

      <div class="gf-btn-group" id="sdLoadMoreWrap" style="margin-top:10px;justify-content:center" hidden>
        <button type="button" class="gf-btn muted sm" id="sdBtnShowMoreClips">Tampilkan Klip Lainnya</button>
      </div>

      <div class="gf-long-tip">
        💡 <strong>Tips Bikin Film Panjang 1–2 Jam (450–900 klip 8 detik):</strong> Susun promptnya rapi per <strong>Bab (5–15 menit per Bab)</strong> lalu tandai <em>Sudah Generate</em> agar progres terjaga. Saat merakit video di <strong>Sambung Video</strong>, gabung dan unduh video <strong>per Bab terlebih dulu</strong> (jangan 2 jam sekaligus dalam satu klik di browser agar RAM tetap ringan), lalu gabungkan file-file Bab yang sudah jadi.
      </div>
    </section>
  </div>
</main>

<script src="/absensi_sd/modules/studio_drama/templates.js?v=<?= sd_h($sd_tpl_ver); ?>"></script>
<script src="/absensi_sd/modules/studio_drama/app.js?v=<?= sd_h($sd_app_ver); ?>"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
