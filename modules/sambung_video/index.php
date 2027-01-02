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

function sv_h($val): string
{
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['sv_csrf_token'])) {
    $_SESSION['sv_csrf_token'] = bin2hex(random_bytes(24));
}
$sv_csrf = (string)$_SESSION['sv_csrf_token'];

$sv_has_server_ai = (getenv('GEMINI_API_KEY') ?: '') !== '' || (getenv('OPENAI_API_KEY') ?: '') !== '';
if (!$sv_has_server_ai && is_file(__DIR__ . '/../../config/ai_captions.php')) {
    $sv_cap_cfg = @include __DIR__ . '/../../config/ai_captions.php';
    $sv_has_server_ai = is_array($sv_cap_cfg) && (!empty($sv_cap_cfg['gemini_api_key']) || !empty($sv_cap_cfg['openai_api_key']));
}
if (!$sv_has_server_ai && is_file(__DIR__ . '/../../config/ai_rpp.php')) {
    $sv_rpp_cfg = @include __DIR__ . '/../../config/ai_rpp.php';
    $sv_has_server_ai = is_array($sv_rpp_cfg) && !empty($sv_rpp_cfg['openai_api_key']);
}

$menu_aktif = 'sambung_video';
$page_title = $nama_aplikasi . ' — Sambung Video';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';

$sv_css_ver = is_file(__DIR__ . '/style.css') ? (string)filemtime(__DIR__ . '/style.css') : '1';
$sv_mux_ver = is_file(__DIR__ . '/mp4muxer.js') ? (string)filemtime(__DIR__ . '/mp4muxer.js') : '1';
$sv_cap_ver = is_file(__DIR__ . '/captions.js') ? (string)filemtime(__DIR__ . '/captions.js') : '1';
$sv_js_ver  = is_file(__DIR__ . '/app.js') ? (string)filemtime(__DIR__ . '/app.js') : '1';
?>
<link rel="stylesheet" href="/absensi_sd/modules/sambung_video/style.css?v=<?= sv_h($sv_css_ver); ?>">

<main class="main-content" id="svStudioRoot" data-csrf="<?= sv_h($sv_csrf); ?>" data-has-ai="<?= $sv_has_server_ai ? '1' : '0'; ?>">
  <div class="sv-wrap">
    <!-- Header Studio Ringkas -->
    <section class="sv-hero glass">
      <div class="sv-hero-main">
        <div class="sv-hero-title">
          <span class="sv-kicker">MEDIA &amp; STUDIO VIDEO · SICIBU</span>
          <h1>🎬 Studio Sambung Video</h1>
        </div>
        <div class="sv-hero-badges">
          <div class="sv-stat-pill">
            <span class="sv-stat-lbl">Total Klip</span>
            <strong id="svStatClips">0 Klip</strong>
          </div>
          <div class="sv-stat-pill">
            <span class="sv-stat-lbl">Durasi</span>
            <strong id="svStatDur">00:00</strong>
          </div>
          <button type="button" class="sv-btn muted sm" id="svBtnGuide" aria-expanded="false" aria-controls="svGuideBox">
            ❓ Cara Pakai
          </button>
        </div>
      </div>
      <div class="sv-guide-box" id="svGuideBox" hidden>
        <ol>
          <li>Pilih tab <strong>🎞️ Klip</strong> di kanan, tambah banyak video sekaligus atau seret file ke kotak daftar klip. Gunakan menu <strong>Urutkan</strong> (waktu, angka, nama, durasi, atau ukuran).</li>
          <li>Seret layar pratinjau untuk geser posisi atau gulir roda mouse untuk zoom. Buka tab <strong>📐 Posisi</strong> untuk zoom, putar, balik, volume &amp; potong durasi.</li>
          <li>Buka tab <strong>💬 Subtitle</strong> untuk captions otomatis dan tab <strong>✨ Transisi</strong> untuk perpindahan klip, lalu tekan <strong>🎬 Gabungkan &amp; Render Video</strong> di bawah pratinjau.</li>
        </ol>
      </div>
    </section>

    <div class="sv-grid">
      <!-- ==================== KOLOM KIRI (STICKY): PRATINJAU & SIMPAN ==================== -->
      <div class="sv-col-left">
        <section class="sv-card glass sv-preview-card">
          <div class="sv-card-head">
            <h2>📺 Layar Pratinjau</h2>
            <div class="sv-inline-controls">
              <label class="sv-mini-field">
                <span>Rasio</span>
                <select id="svAspectRatio" class="sv-select sm">
                  <option value="16:9">16:9 Landscape</option>
                  <option value="9:16">9:16 Portrait</option>
                  <option value="1:1">1:1 Persegi</option>
                  <option value="4:5">4:5 Feed</option>
                </select>
              </label>
              <label class="sv-mini-field">
                <span>Resolusi</span>
                <select id="svResolution" class="sv-select sm">
                  <option value="720" selected>720p HD</option>
                  <option value="1080">1080p FHD</option>
                  <option value="480">480p Ringan</option>
                </select>
              </label>
            </div>
          </div>

          <div class="sv-stage-shell" id="svStageShell">
            <canvas id="svCanvas" width="1280" height="720" aria-label="Pratinjau Kanvas Sambung Video"></canvas>
            <div class="sv-stage-empty" id="svStageEmpty">
              <div class="sv-stage-empty-icon">🎞️</div>
              <strong>Belum ada video dipilih</strong>
              <span>Tambahkan video di panel kanan untuk mulai menyusun.</span>
            </div>
            <div class="sv-stage-hud" id="svStageHud" hidden>
              <span class="sv-hud-chip" id="svHudClip">Klip #1</span>
              <span class="sv-hud-chip subtle" id="svHudPos">X: 0% · Y: 0% · 100%</span>
            </div>
          </div>
          <div class="sv-canvas-hint">💡 Seret layar untuk menggeser video · Putar roda mouse untuk zoom.</div>

          <!-- Pemutar Timeline Gabungan -->
          <div class="sv-player-bar">
            <div class="sv-player-btns">
              <button type="button" class="sv-btn primary sm" id="svBtnPlayPause" disabled>▶ Putar</button>
              <button type="button" class="sv-btn muted sm" id="svBtnRestart" disabled title="Kembali ke awal">⏮</button>
              <button type="button" class="sv-btn muted sm" id="svBtnMutePreview" title="Bisu / nyalakan suara pratinjau">🔊</button>
            </div>
            <input type="range" id="svScrubber" class="sv-range sv-scrub" min="0" max="1000" value="0" disabled aria-label="Timeline video">
            <span class="sv-timecode" id="svTimeLabel">00:00 / 00:00</span>
          </div>
        </section>

        <!-- Ekspor, Simpan & Bagikan (Selalu siap di bawah Pratinjau) -->
        <section class="sv-card glass sv-export-card">
          <div class="sv-card-head">
            <h2>🚀 Simpan &amp; Ekspor Video</h2>
          </div>
          <div class="sv-row2" style="margin-bottom:8px">
            <label class="sv-field">
              <span>Nama File Hasil</span>
              <input type="text" id="svOutName" class="sv-input sm" value="Video_Gabungan_SICIBU" maxlength="80" placeholder="Nama file video">
            </label>
            <label class="sv-field">
              <span>Format Ekspor</span>
              <select id="svOutFormat" class="sv-select sm">
                <option value="mp4" selected>🎬 MP4 (H.264 + AAC · Semua HP/WA)</option>
                <option value="webm">🌐 WebM (VP9 / VP8 + Opus)</option>
                <option value="auto">⚡ Otomatis Terbaik (Utamakan MP4)</option>
              </select>
            </label>
          </div>
          <div class="sv-row2" style="margin-bottom:8px">
            <label class="sv-field">
              <span>Kualitas Video</span>
              <select id="svOutQuality" class="sv-select sm">
                <option value="ultra">💎 Ultra Jernih (1080p Full HD · 12 Mbps)</option>
                <option value="high" selected>✨ Tinggi HD (720p Tajam · 6 Mbps)</option>
                <option value="medium">⚖️ Standar (720p · 3.5 Mbps)</option>
                <option value="low">📱 Ringan WA (480p · 1.8 Mbps)</option>
              </select>
            </label>
            <label class="sv-field">
              <span>Kehalusan Frame (FPS)</span>
              <select id="svOutFps" class="sv-select sm">
                <option value="30" selected>🎞️ 30 FPS (Stabil &amp; Standar Film)</option>
                <option value="24">🎬 24 FPS (Sinematik Ringan)</option>
                <option value="60">⚡ 60 FPS (Ekstra Mulus)</option>
              </select>
            </label>
          </div>
          <div class="sv-codec-note" id="svCodecInfo">Memeriksa dukungan rekaman browser...</div>

          <div class="sv-export-actions">
            <button type="button" class="sv-btn cta-big" id="svBtnExport" disabled>🎬 Gabungkan &amp; Render Video</button>
            <button type="button" class="sv-btn danger" id="svBtnCancelExport" hidden>⛔ Batalkan Render</button>
          </div>

          <!-- Progress Render -->
          <div class="sv-progress-wrap" id="svProgressWrap" hidden>
            <div class="sv-progress-top">
              <strong id="svProgressLabel">Menyiapkan render...</strong>
              <span id="svProgressPct">0%</span>
            </div>
            <div class="sv-progress-track">
              <div class="sv-progress-fill" id="svProgressFill" style="width:0%"></div>
            </div>
            <small class="sv-progress-sub" id="svProgressSub">Biarkan tab ini tetap terbuka sampai proses selesai.</small>
          </div>

          <!-- Hasil Video Jadi -->
          <div class="sv-result-wrap" id="svResultWrap" hidden>
            <div class="sv-result-head">
              <strong>✅ Video Berhasil Digabungkan!</strong>
              <span id="svResultMeta" class="sv-result-meta"></span>
            </div>
            <video id="svResultVideo" class="sv-result-video" controls playsinline></video>
            <div class="sv-result-btns">
              <a id="svBtnDownload" class="sv-btn primary" download="Video_Gabungan_SICIBU.mp4" href="#">⬇️ Simpan Video</a>
              <button type="button" class="sv-btn muted" id="svBtnShare">📤 Bagikan</button>
            </div>
          </div>
        </section>
      </div>

      <!-- ==================== KOLOM KANAN: PANEL TOOLS BERTAB RAPI ==================== -->
      <div class="sv-col-right">
        <section class="sv-card glass sv-dock-card">
          <div class="sv-dock-tabs" role="tablist" aria-label="Panel alat edit video">
            <button type="button" class="sv-dock-tab active" data-sv-tab="clips" role="tab" aria-selected="true">
              🎞️ Klip <span class="sv-tab-badge" id="svTabBadgeClips">0</span>
            </button>
            <button type="button" class="sv-dock-tab" data-sv-tab="position" role="tab" aria-selected="false">
              📐 Posisi
            </button>
            <button type="button" class="sv-dock-tab" data-sv-tab="captions" role="tab" aria-selected="false">
              💬 Subtitle <span class="sv-tab-badge" id="svTabBadgeCaps">0</span>
            </button>
            <button type="button" class="sv-dock-tab" data-sv-tab="effects" role="tab" aria-selected="false">
              ✨ Transisi
            </button>
          </div>

          <!-- TAB 1: DAFTAR KLIP VIDEO -->
          <div class="sv-dock-panel" data-sv-panel="clips">
            <div class="sv-card-head">
              <div>
                <h2>🎞️ Daftar Klip Video</h2>
                <small class="sv-sub-note">Tanpa batas jumlah · Ketik nomor urutan lalu Enter, atau seret</small>
              </div>
              <button type="button" class="sv-btn danger sm" id="svBtnClearAll" disabled>🗑️ Kosongkan</button>
            </div>

            <div class="sv-dropzone" id="svDropzone" tabindex="0" role="button" aria-label="Area unggah atau seret video">
              <input type="file" id="svInputFiles" accept="video/*" multiple hidden>
              <input type="file" id="svInputCam" accept="video/*" capture="camcorder" hidden>
              <div class="sv-drop-icon">📥</div>
              <strong>Seret file video ke sini atau klik tombol di bawah</strong>
              <div class="sv-drop-actions">
                <button type="button" class="sv-btn primary" id="svBtnPickFiles">➕ Tambah Video (Banyak Sekaligus)</button>
                <button type="button" class="sv-btn muted" id="svBtnPickCam">📹 Rekam Kamera</button>
              </div>
              <small>Mendukung MP4, WebM, MOV, MKV, M4V yang dapat diputar browser.</small>
            </div>

            <div class="sv-sort-bar">
              <span class="sv-sort-lbl">Urutkan:</span>
              <select id="svSortMode" class="sv-select sm" disabled aria-label="Pilih cara urutkan klip" title="Pilih cara mengurutkan daftar klip">
                <option value="time_asc">🕒 Waktu (Lama → Baru)</option>
                <option value="time_desc">🕒 Waktu (Baru → Lama)</option>
                <option value="number_asc">🔢 Angka File (1, 2, 10...)</option>
                <option value="name_asc" selected>🔤 Nama &amp; Angka (A → Z)</option>
                <option value="name_desc">🔤 Nama (Z → A)</option>
                <option value="dur_asc">⏱️ Durasi (Pendek → Panjang)</option>
                <option value="dur_desc">⏱️ Durasi (Panjang → Pendek)</option>
                <option value="size_asc">📦 Ukuran (Kecil → Besar)</option>
                <option value="size_desc">📦 Ukuran (Besar → Kecil)</option>
              </select>
              <button type="button" class="sv-btn muted sm" id="svBtnSortApply" disabled title="Terapkan urutan terpilih ke daftar klip">⇅ Urutkan</button>
              <button type="button" class="sv-btn muted sm" id="svBtnReverseOrder" disabled title="Balikkan urutan daftar klip saat ini">🔁 Balik</button>
            </div>

            <div class="sv-clip-list" id="svClipList" aria-live="polite">
              <div class="sv-empty-list">Belum ada klip. Tambahkan minimal 1 video untuk mengedit atau 2+ video untuk menyambung.</div>
            </div>
          </div>

          <!-- TAB 2: EDIT POSISI & POTONG KLIP -->
          <div class="sv-dock-panel" data-sv-panel="position" hidden id="svTransformCard">
            <div class="sv-card-head">
              <div>
                <h2>📐 Edit Posisi &amp; Potong Video</h2>
                <small class="sv-sub-note" id="svActiveClipTitle">Pilih salah satu klip untuk mengatur posisi, zoom, putar, balik &amp; potong durasi.</small>
              </div>
              <div class="sv-btn-group">
                <button type="button" class="sv-btn muted sm" id="svBtnApplyAllPos" disabled title="Samakan posisi, zoom, putar &amp; isi frame ke semua klip">📋 Terapkan Semua</button>
                <button type="button" class="sv-btn muted sm" id="svBtnResetPos" disabled>↺ Reset</button>
              </div>
            </div>

            <div class="sv-pos-toolbar">
              <span class="sv-lbl-inline">Mode Layar:</span>
              <div class="sv-chip-row">
                <button type="button" class="sv-chip-btn active" data-fit="contain" disabled>Pas (Contain)</button>
                <button type="button" class="sv-chip-btn" data-fit="cover" disabled>Penuh (Cover)</button>
                <button type="button" class="sv-chip-btn" data-fit="stretch" disabled>Isi Penuh</button>
              </div>
              <label class="sv-check-inline">
                <input type="checkbox" id="svChkBlurBg" disabled>
                <span>Latar Blur Lembut</span>
              </label>
            </div>

            <div class="sv-controls-grid">
              <div class="sv-ctrl-box">
                <div class="sv-ctrl-top">
                  <label for="svRangeX">Geser Horizontal (X)</label>
                  <span class="sv-val" id="svValX">0%</span>
                </div>
                <input type="range" id="svRangeX" class="sv-range" min="-100" max="100" step="1" value="0" disabled>
              </div>

              <div class="sv-ctrl-box">
                <div class="sv-ctrl-top">
                  <label for="svRangeY">Geser Vertikal (Y)</label>
                  <span class="sv-val" id="svValY">0%</span>
                </div>
                <input type="range" id="svRangeY" class="sv-range" min="-100" max="100" step="1" value="0" disabled>
              </div>

              <div class="sv-ctrl-box">
                <div class="sv-ctrl-top">
                  <label for="svRangeZoom">Zoom / Skala</label>
                  <span class="sv-val" id="svValZoom">100%</span>
                </div>
                <input type="range" id="svRangeZoom" class="sv-range" min="30" max="300" step="2" value="100" disabled>
              </div>

              <div class="sv-ctrl-box">
                <div class="sv-ctrl-top">
                  <label for="svRangeVol">Volume Klip</label>
                  <span class="sv-val" id="svValVol">100%</span>
                </div>
                <input type="range" id="svRangeVol" class="sv-range" min="0" max="150" step="5" value="100" disabled>
              </div>
            </div>

            <div class="sv-action-strip">
              <button type="button" class="sv-btn muted sm" id="svBtnRotate90" disabled>↻ Putar 90° (<span id="svValRotate">0°</span>)</button>
              <button type="button" class="sv-btn muted sm" id="svBtnFlipH" disabled>↔ Balik Horizontal</button>
              <button type="button" class="sv-btn muted sm" id="svBtnFlipV" disabled>↕ Balik Vertikal</button>
              <label class="sv-color-pick" title="Warna latar belakang kanvas">
                <span>Latar:</span>
                <input type="color" id="svBgColor" value="#050811">
              </label>
            </div>

            <div class="sv-trim-row">
              <div class="sv-trim-field">
                <label for="svTrimStart">Potong Awal (detik)</label>
                <input type="number" id="svTrimStart" class="sv-input sm" min="0" step="0.1" value="0" disabled>
              </div>
              <div class="sv-trim-field">
                <label for="svTrimEnd">Potong Akhir (detik)</label>
                <input type="number" id="svTrimEnd" class="sv-input sm" min="0.1" step="0.1" value="0" disabled>
              </div>
              <div class="sv-trim-field sv-trim-info">
                <span>Durasi Pakai</span>
                <strong id="svClipEffDur">0.0 dtk</strong>
              </div>
            </div>
          </div>

          <!-- TAB 3: CAPTIONS / SUBTITLE OTOMATIS -->
          <div class="sv-dock-panel" data-sv-panel="captions" hidden id="svCaptionsCard">
            <div class="sv-card-head">
              <div>
                <h2>💬 Captions / Subtitle Otomatis</h2>
                <small class="sv-sub-note">Deteksi ucapan otomatis, rekam dikte mic, transkrip AI, atau impor SRT.</small>
              </div>
              <label class="sv-check-inline">
                <input type="checkbox" id="svChkCaptions" checked>
                <span>Tampilkan</span>
              </label>
            </div>

            <div class="sv-row2" style="margin-bottom:10px">
              <label class="sv-field">
                <span>Bahasa Pengucapan</span>
                <select id="svCapLang" class="sv-select sm">
                  <option value="id-ID" selected>Indonesia (id-ID)</option>
                  <option value="en-US">English (en-US)</option>
                  <option value="jv-ID">Jawa / Indonesia</option>
                  <option value="su-ID">Sunda / Indonesia</option>
                </select>
              </label>
              <label class="sv-field">
                <span>Maks Kata per Baris</span>
                <select id="svCapMaxWords" class="sv-select sm">
                  <option value="4">4 Kata (Gaya Reels/TikTok)</option>
                  <option value="6" selected>6 Kata (Seimbang)</option>
                  <option value="8">8 Kata (Standar)</option>
                  <option value="12">12 Kata (Panjang)</option>
                </select>
              </label>
            </div>

            <div class="sv-cap-tabs" role="tablist" aria-label="Metode buat captions otomatis">
              <button type="button" class="sv-cap-tab active" data-cap-mode="auto_audio">🔊 Deteksi Suara</button>
              <button type="button" class="sv-cap-tab" data-cap-mode="speech">🎙️ Auto-Dengar (Mic)</button>
              <button type="button" class="sv-cap-tab" data-cap-mode="ai">🤖 Transkrip AI</button>
            </div>

            <!-- Mode 1 -->
            <div class="sv-cap-panel" data-cap-panel="auto_audio">
              <textarea id="svCapScript" class="sv-textarea" rows="3" placeholder="Kosongkan untuk otomatis mengenali ucapan video jadi teks (gratis tanpa API Key), atau tempel naskah/narasi di sini agar otomatis disinkronkan ke suara video."></textarea>
              <label class="sv-check-inline" style="margin:8px 0">
                <input type="checkbox" id="svChkCapOfflineStt" checked>
                <span>Kenali ucapan otomatis jadi teks (AI gratis di browser, tanpa API Key) jika naskah kosong</span>
              </label>
              <div class="sv-cap-actions">
                <button type="button" class="sv-btn primary sm" id="svBtnCapDetectAudio" disabled>✨ Deteksi Suara &amp; Buat Captions</button>
              </div>
            </div>

            <!-- Mode 2 -->
            <div class="sv-cap-panel" data-cap-panel="speech" hidden>
              <p class="sv-cap-hint">Putar video atau bicara lewat mikrofon — teks ucapan akan otomatis muncul dan tersimpan dengan timestamp sesuai posisi timeline.</p>
              <label class="sv-check-inline" style="margin-bottom:8px">
                <input type="checkbox" id="svChkCapPlayWhileRec" checked>
                <span>Putar timeline video otomatis saat merekam suara</span>
              </label>
              <div class="sv-cap-actions">
                <button type="button" class="sv-btn primary sm" id="svBtnCapSpeechToggle">🎙️ Mulai Auto-Dengar (Mic)</button>
              </div>
            </div>

            <!-- Mode 3 -->
            <div class="sv-cap-panel" data-cap-panel="ai" hidden>
              <p class="sv-cap-hint">
                Mengekstrak audio langsung dari file video Anda lalu menyusun subtitle ber-timestamp otomatis tanpa mikrofon.
                <?php if ($sv_has_server_ai): ?>
                  <strong>(✓ Kunci AI Server aktif)</strong>
                <?php endif; ?>
              </p>
              <div class="sv-row2" style="margin-bottom:8px">
                <label class="sv-field">
                  <span>Penyedia AI</span>
                  <select id="svCapAiProvider" class="sv-select sm">
                    <option value="auto" selected>Otomatis (Gemini / Whisper)</option>
                    <option value="gemini">Google Gemini</option>
                    <option value="openai">OpenAI Whisper</option>
                  </select>
                </label>
                <label class="sv-field">
                  <span>API Key <?= $sv_has_server_ai ? '(Opsional, pakai server jika kosong)' : '(Gemini / OpenAI)'; ?></span>
                  <input type="password" id="svCapAiKey" class="sv-input sm" autocomplete="off" placeholder="<?= $sv_has_server_ai ? 'Kosongkan untuk pakai server' : 'AIza... atau sk-...'; ?>">
                </label>
              </div>
              <label class="sv-check-inline" style="margin-bottom:8px">
                <input type="checkbox" id="svChkCapRememberKey">
                <span>Ingat API Key di browser perangkat ini saja</span>
              </label>
              <div class="sv-cap-actions">
                <button type="button" class="sv-btn primary sm" id="svBtnCapAiTranscribe" disabled>🤖 Transkrip Audio Video Sekarang</button>
              </div>
            </div>

            <div class="sv-cap-status" id="svCapStatus" hidden></div>

            <details class="sv-cap-style-details">
              <summary>🎨 Gaya, Posisi &amp; Warna Subtitle</summary>
              <div class="sv-cap-style-box">
                <div class="sv-row2">
                  <label class="sv-field">
                    <span>Gaya Subtitle</span>
                    <select id="svCapStyle" class="sv-select sm">
                      <option value="karaoke_yellow" selected>Sorot Kata (Viral Reels/TikTok)</option>
                      <option value="box_dark">Kotak Gelap Klasik</option>
                      <option value="pill_accent">Pil Warna Aksen</option>
                      <option value="clean_outline">Teks Outline Bersih</option>
                    </select>
                  </label>
                  <label class="sv-field">
                    <span>Posisi &amp; Ukuran</span>
                    <div class="sv-inline-controls" style="gap:6px">
                      <select id="svCapPos" class="sv-select sm" style="flex:1">
                        <option value="bottom" selected>Bawah</option>
                        <option value="middle">Tengah</option>
                        <option value="top">Atas</option>
                      </select>
                      <select id="svCapSize" class="sv-select sm" style="flex:1">
                        <option value="small">Kecil</option>
                        <option value="medium" selected>Sedang</option>
                        <option value="large">Besar</option>
                        <option value="xlarge">Jumbo</option>
                      </select>
                    </div>
                  </label>
                </div>
                <div class="sv-cap-style-row">
                  <label class="sv-check-inline">
                    <input type="checkbox" id="svChkCapWordHighlight" checked>
                    <span>Sorot kata aktif mengikuti ucapan</span>
                  </label>
                  <label class="sv-color-pick" title="Warna sorot / aksen caption">
                    <span>Sorot:</span>
                    <input type="color" id="svCapHighlightColor" value="#facc15">
                  </label>
                </div>
              </div>
            </details>

            <div class="sv-cap-toolbar">
              <button type="button" class="sv-btn muted sm" id="svBtnCapAddManual">➕ Tambah</button>
              <button type="button" class="sv-btn muted sm" id="svBtnCapShiftMinus" title="Majukan semua caption 0.5 detik">⏪ -0.5d</button>
              <button type="button" class="sv-btn muted sm" id="svBtnCapShiftPlus" title="Mundurkan semua caption 0.5 detik">⏩ +0.5d</button>
              <button type="button" class="sv-btn muted sm" id="svBtnCapImportSrt">📂 Impor SRT</button>
              <button type="button" class="sv-btn muted sm" id="svBtnCapExportSrt" disabled>⬇️ .SRT</button>
              <button type="button" class="sv-btn danger sm" id="svBtnCapClear" disabled title="Hapus semua baris caption">🗑️</button>
              <input type="file" id="svInputSrt" accept=".srt,.vtt,text/plain" hidden>
            </div>

            <div class="sv-cap-list" id="svCapList">
              <div class="sv-empty-list">Belum ada caption. Pilih salah satu metode di atas atau klik <strong>➕ Tambah</strong>.</div>
            </div>
          </div>

          <!-- TAB 4: TRANSISI & LABEL POJOK -->
          <div class="sv-dock-panel" data-sv-panel="effects" hidden>
            <div class="sv-card-head">
              <div>
                <h2>✨ Transisi &amp; Teks Pojok</h2>
                <small class="sv-sub-note">Atur perpindahan antar klip dan label teks pojok video.</small>
              </div>
            </div>

            <div class="sv-effects-stack">
              <label class="sv-field">
                <span>Jenis Transisi Antar Klip</span>
                <select id="svTransType" class="sv-select">
                  <option value="crossfade" selected>Crossfade (Halus + Audio Crossfade)</option>
                  <option value="fade_black">Fade Hitam (Gelap Halus)</option>
                  <option value="slide_left">Slide Halus (Geser Kiri)</option>
                  <option value="zoom">Zoom Halus</option>
                  <option value="cut">Langsung (Cut Tanpa Transisi)</option>
                </select>
              </label>

              <div class="sv-ctrl-box">
                <div class="sv-ctrl-top">
                  <label for="svTransDur">Durasi Transisi</label>
                  <span class="sv-val" id="svValTransDur">0.6 dtk</span>
                </div>
                <input type="range" id="svTransDur" class="sv-range" min="0.2" max="2.0" step="0.1" value="0.6">
              </div>

              <label class="sv-check-inline">
                <input type="checkbox" id="svChkAudioCrossfade" checked>
                <span>Audio Crossfade Halus saat transisi</span>
              </label>

              <div class="sv-wm-box">
                <label class="sv-check-inline">
                  <input type="checkbox" id="svChkWatermark">
                  <span>Tampilkan Label Teks Pojok</span>
                </label>
                <input type="text" id="svWatermarkText" class="sv-input sm" value="<?= sv_h($nama_sekolah); ?>" maxlength="60" placeholder="Mis: SDN Ciburayut 01">
              </div>
            </div>
          </div>
        </section>
      </div>
    </div>
  </div>
</main>

<script src="/absensi_sd/modules/sambung_video/mp4muxer.js?v=<?= sv_h($sv_mux_ver); ?>"></script>
<script src="/absensi_sd/modules/sambung_video/captions.js?v=<?= sv_h($sv_cap_ver); ?>"></script>
<script src="/absensi_sd/modules/sambung_video/app.js?v=<?= sv_h($sv_js_ver); ?>"></script>
</body>
</html>
