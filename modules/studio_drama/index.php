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
$page_title = $nama_aplikasi . ' — Studio Drama';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';

$sd_css_ver = is_file(__DIR__ . '/style.css') ? (string)filemtime(__DIR__ . '/style.css') : '1';
$sd_tpl_ver = is_file(__DIR__ . '/templates.js') ? (string)filemtime(__DIR__ . '/templates.js') : '1';
$sd_snd_ver = is_file(__DIR__ . '/soundscape.js') ? (string)filemtime(__DIR__ . '/soundscape.js') : '1';
$sd_app_ver = is_file(__DIR__ . '/app.js') ? (string)filemtime(__DIR__ . '/app.js') : '1';
?>

<link rel="stylesheet" href="/absensi_sd/modules/studio_drama/style.css?v=<?= sd_h($sd_css_ver); ?>">

<main class="main-content" id="sdStudioRoot" data-csrf="<?= sd_h($sd_csrf); ?>" data-school="<?= sd_h($nama_sekolah); ?>">
  <div class="sd-wrap">
    <!-- Hero & Project Bar -->
    <section class="sd-hero glass no-print">
      <div class="sd-hero-top">
        <div>
          <span class="sd-kicker">MEDIA, SASTRA &amp; PEMENTASAN SEKOLAH</span>
          <h1>🎭 Studio Drama Lengkap</h1>
          <p>Buat drama dari nol atau 1-klik template: susun tokoh, tulis naskah dialog, rekam suara dubbing + backsound otomatis, latihan prompter, cetak naskah PDF, hingga render menjadi video utuh siap tonton.</p>
        </div>
        <div class="sd-hero-stats">
          <div class="sd-stat">
            <span>Adegan</span>
            <strong id="sdStatScenes">0</strong>
          </div>
          <div class="sd-stat">
            <span>Dialog</span>
            <strong id="sdStatLines">0</strong>
          </div>
          <div class="sd-stat">
            <span>Durasi</span>
            <strong id="sdStatDur">00:00</strong>
          </div>
          <button type="button" class="sd-btn muted sm" id="sdBtnGuide" aria-expanded="false">❓ Cara Mudah</button>
        </div>
      </div>

      <div class="sd-guide-box" id="sdGuideBox" hidden>
        <ol>
          <li><strong>Langkah 1 (Konsep &amp; Tokoh):</strong> Pilih template cerita cepat (Horor Sekolah, Pendidikan Karakter, Dongeng, dll.) atau mulai baru, lalu lengkapi nama tokoh pemeran.</li>
          <li><strong>Langkah 2 (Adegan &amp; Naskah):</strong> Atur urutan adegan, unggah video klip / foto latar (atau pakai latar animasi otomatis), tulis dialog tiap tokoh, lalu pilih efek suara/backsound dan rekam suara dubbing (opsional).</li>
          <li><strong>Langkah 3 (Latihan &amp; Cetak):</strong> Gunakan <em>Prompter Latihan</em> untuk membaca naskah bersama siswa, atau cetak naskah drama siap pentas ke PDF.</li>
          <li><strong>Langkah 4 (Putar &amp; Render Video):</strong> Tonton hasil drama utuh lengkap dengan intro film, subtitle warna tokoh, musik suasana, dan kredit akhir, lalu klik <strong>Render Video Drama</strong> untuk menyimpan hasilnya.</li>
        </ol>
      </div>

      <!-- Manajemen Proyek Tersimpan -->
      <div class="sd-project-bar">
        <label class="sd-proj-select-wrap">
          <span>Proyek Tersimpan:</span>
          <select id="sdProjectSelect" class="sd-select sm">
            <option value="">-- Draf Aktif Saat Ini --</option>
          </select>
        </label>
        <div class="sd-proj-actions">
          <button type="button" class="sd-btn muted sm" id="sdBtnNewProject">✨ Proyek Baru</button>
          <button type="button" class="sd-btn primary sm" id="sdBtnSaveProject">💾 Simpan Proyek</button>
          <button type="button" class="sd-btn danger sm" id="sdBtnDeleteProject" hidden>🗑️ Hapus</button>
          <button type="button" class="sd-btn muted sm" id="sdBtnExportJson" title="Cadangkan proyek drama ke file .json">📤 Cadangkan</button>
          <button type="button" class="sd-btn muted sm" id="sdBtnImportJson" title="Buka file proyek drama .json">📥 Impor</button>
          <input type="file" id="sdInputJson" accept=".json,application/json" hidden>
        </div>
        <span class="sd-save-state" id="sdSaveStatus">Draf otomatis tersimpan di browser</span>
      </div>
    </section>

    <!-- 4 Tab Utama Alur Kerja -->
    <nav class="sd-main-tabs glass no-print" role="tablist" aria-label="Langkah Pembuatan Drama">
      <button type="button" class="sd-tab active" data-sd-tab="concept">1. 📝 Konsep &amp; Tokoh</button>
      <button type="button" class="sd-tab" data-sd-tab="scenes">2. 🎬 Adegan &amp; Naskah</button>
      <button type="button" class="sd-tab" data-sd-tab="rehearsal">3. 📖 Latihan &amp; Cetak Naskah</button>
      <button type="button" class="sd-tab" data-sd-tab="studio">4. 🎥 Putar &amp; Render Video</button>
    </nav>

    <!-- ==================== TAB 1: KONSEP & TOKOH ==================== -->
    <section class="sd-panel no-print" data-sd-panel="concept">
      <div class="sd-card glass">
        <div class="sd-card-head">
          <div>
            <h2>⚡ Mulai Cepat dengan Template Siap Pakai</h2>
            <small class="sd-muted">Klik salah satu template untuk mengisi judul, tokoh, adegan, dialog, dan backsound otomatis — lalu tinggal Anda ubah sesuai selera.</small>
          </div>
        </div>
        <div class="sd-tpl-grid" id="sdTemplateGrid"></div>
      </div>

      <div class="sd-grid2">
        <div class="sd-card glass">
          <div class="sd-card-head">
            <h2>📌 Identitas Cerita / Drama</h2>
          </div>
          <div class="sd-form-stack">
            <label class="sd-field">
              <span>Judul Drama</span>
              <input type="text" id="sdTitle" class="sd-input" maxlength="160" placeholder="Mis. Misteri Kelas Tengah Malam">
            </label>
            <div class="sd-row2">
              <label class="sd-field">
                <span>Genre / Nuansa Utama</span>
                <select id="sdGenre" class="sd-select">
                  <option value="Pendidikan &amp; Karakter">Pendidikan &amp; Karakter</option>
                  <option value="Misteri / Horor Sekolah">Misteri / Horor Sekolah</option>
                  <option value="Dongeng / Fabel">Dongeng / Fabel</option>
                  <option value="Cerita Rakyat / Nusantara">Cerita Rakyat / Nusantara</option>
                  <option value="Komedi Sekolah">Komedi Sekolah</option>
                  <option value="Sosial &amp; Haru">Sosial &amp; Haru</option>
                </select>
              </label>
              <label class="sd-field">
                <span>Penulis / Sutradara / Kelas</span>
                <input type="text" id="sdAuthor" class="sd-input" maxlength="120" placeholder="Mis. Kelas 5 • SDN Ciburayut 01">
              </label>
            </div>
            <label class="sd-field">
              <span>Sinopsis / Pesan Moral</span>
              <textarea id="sdSynopsis" class="sd-textarea" rows="3" placeholder="Ringkasan cerita singkat atau pesan moral drama..."></textarea>
            </label>
          </div>
        </div>

        <div class="sd-card glass">
          <div class="sd-card-head">
            <div>
              <h2>🧑‍🤝‍🧑 Daftar Tokoh &amp; Suara</h2>
              <small class="sd-muted">Setiap tokoh punya warna subtitle &amp; nada suara latihan sendiri.</small>
            </div>
            <div class="sd-btn-group">
              <button type="button" class="sd-btn muted sm" id="sdBtnPickPeople">👨‍🎓 Ambil Siswa/Guru</button>
              <button type="button" class="sd-btn primary sm" id="sdBtnAddChar">➕ Tokoh Baru</button>
            </div>
          </div>
          <div class="sd-char-list" id="sdCharList"></div>
        </div>
      </div>

      <div class="sd-step-footer">
        <button type="button" class="sd-btn primary" data-sd-next="scenes">Lanjut ke Langkah 2: Susun Adegan &amp; Dialog ➜</button>
      </div>
    </section>

    <!-- ==================== TAB 2: ADEGAN & NASKAH ==================== -->
    <section class="sd-panel no-print" data-sd-panel="scenes" hidden>
      <div class="sd-scenes-layout">
        <!-- Sidebar Daftar Adegan -->
        <aside class="sd-card glass sd-scene-sidebar">
          <div class="sd-card-head">
            <h2>🎞️ Urutan Adegan</h2>
            <button type="button" class="sd-btn primary sm" id="sdBtnAddScene">➕ Adegan</button>
          </div>
          <div class="sd-scene-list" id="sdSceneList"></div>
        </aside>

        <!-- Editor Adegan Aktif -->
        <div class="sd-scene-editor-col">
          <div class="sd-card glass" id="sdSceneEditorCard">
            <div class="sd-card-head">
              <div>
                <h2 id="sdActiveSceneHeading">Adegan #1</h2>
                <small class="sd-muted">Isi latar tempat, media video/foto/animasi, musik suasana, dan dialog.</small>
              </div>
              <div class="sd-btn-group">
                <button type="button" class="sd-btn muted sm" id="sdBtnPrevSceneAudio">🔊 Tes Suara</button>
                <button type="button" class="sd-btn muted sm" id="sdBtnDupScene">📋 Duplikat</button>
                <button type="button" class="sd-btn danger sm" id="sdBtnDelScene">✕ Hapus</button>
              </div>
            </div>

            <div class="sd-row2">
              <label class="sd-field">
                <span>Judul Adegan</span>
                <input type="text" id="sdSceneTitle" class="sd-input" placeholder="Mis. Pintu Kelas Terkunci Sendiri">
              </label>
              <label class="sd-field">
                <span>Latar Tempat &amp; Waktu</span>
                <input type="text" id="sdSceneSetting" class="sd-input" placeholder="Mis. Lorong Kelas 6 • Sore Hujan">
              </label>
            </div>

            <div class="sd-row3" style="margin-top:10px">
              <label class="sd-field">
                <span>Sumber Visual / Background</span>
                <select id="sdSceneBgType" class="sd-select sm">
                  <option value="backdrop">🎨 Latar Sinematik Otomatis (Tanpa Upload)</option>
                  <option value="video">🎬 File Video Klip (MP4 / WebM / MOV)</option>
                  <option value="image">🖼️ Foto / Gambar + Gerak Kamera</option>
                </select>
              </label>
              <label class="sd-field">
                <span>Musik / Suara Suasana (Gratis)</span>
                <select id="sdSceneAudioMood" class="sd-select sm">
                  <option value="none">🔇 Tanpa Musik Suasana</option>
                  <option value="ceria">☀️ Ceria Sekolah</option>
                  <option value="haru">🎻 Haru &amp; Menyentuh</option>
                  <option value="tegang">🥁 Ketegangan / Misteri</option>
                  <option value="horor">👻 Malam Horor &amp; Angin</option>
                  <option value="hujan">🌧️ Hujan Rintik</option>
                </select>
              </label>
              <label class="sd-field">
                <span>Transisi Masuk Adegan</span>
                <select id="sdSceneTransition" class="sd-select sm">
                  <option value="fade_black">Fade Hitam (Bioskop)</option>
                  <option value="crossfade">Crossfade Halus</option>
                  <option value="slide_left">Slide Halus</option>
                  <option value="cut">Cut Langsung</option>
                </select>
              </label>
            </div>

            <!-- Kontrol Sub-mode Visual -->
            <div class="sd-visual-box" id="sdVisualBackdropBox">
              <div class="sd-row2">
                <label class="sd-field">
                  <span>Tema Latar Panggung Otomatis</span>
                  <select id="sdSceneBackdropPreset" class="sd-select sm">
                    <option value="malam_kabut">🌙 Malam Gelap &amp; Kabut</option>
                    <option value="kelas_pagi">🏫 Ruang Kelas Hangat</option>
                    <option value="senja_haru">🌇 Senja Jingga Emas</option>
                    <option value="hutan_rimba">🌲 Hutan Hijau / Dongeng</option>
                    <option value="panggung_teater">🎭 Panggung Teater Tirai Merah</option>
                    <option value="nusantara_klasik">🏛️ Nuansa Klasik Nusantara</option>
                  </select>
                </label>
                <label class="sd-field">
                  <span>Efek Gerakan Latar</span>
                  <select id="sdSceneMotion" class="sd-select sm">
                    <option value="zoom_in">Zoom Masuk Perlahan (Sinematik)</option>
                    <option value="zoom_out">Zoom Keluar Perlahan</option>
                    <option value="pan_left">Geser Kamera Kiri</option>
                    <option value="pan_right">Geser Kamera Kanan</option>
                    <option value="static">Diam Tenang</option>
                  </select>
                </label>
              </div>
            </div>

            <div class="sd-visual-box" id="sdVisualUploadBox" hidden>
              <div class="sd-media-upload-row">
                <button type="button" class="sd-btn primary sm" id="sdBtnPickSceneMedia">📁 Pilih File Video / Foto Adegan</button>
                <input type="file" id="sdInputSceneMedia" accept="video/*,image/*" hidden>
                <span class="sd-media-name" id="sdSceneMediaLabel">Belum ada file dipilih (memakai latar cadangan sementara).</span>
                <button type="button" class="sd-btn muted sm" id="sdBtnClearSceneMedia" hidden>✕ Lepas Media</button>
              </div>
              <div class="sd-row3" id="sdVideoTuneRow" hidden style="margin-top:8px">
                <label class="sd-field">
                  <span>Volume Suara Asli Video (<em id="sdSceneVolVal">80%</em>)</span>
                  <input type="range" id="sdSceneVol" min="0" max="150" value="80">
                </label>
                <label class="sd-field">
                  <span>Mulai Potong Video (dtk)</span>
                  <input type="number" id="sdSceneTrimStart" class="sd-input sm" min="0" step="0.2" value="0">
                </label>
                <label class="sd-field">
                  <span>Paskan ke Layar</span>
                  <select id="sdSceneFit" class="sd-select sm">
                    <option value="cover">Penuh Layar (Rapi Bioskop)</option>
                    <option value="contain">Utuh Tanpa Terpotong</option>
                  </select>
                </label>
              </div>
            </div>

            <div class="sd-row2" style="margin-top:10px">
              <label class="sd-field">
                <span>Catatan Arah / Aksi Adegan (tampil di naskah &amp; intro adegan)</span>
                <input type="text" id="sdSceneNote" class="sd-input sm" placeholder="Mis. Lampu kelas berkedip pelan, Raka masuk sambil menoleh ke belakang...">
              </label>
              <label class="sd-field">
                <span>Durasi Minimal Adegan (<em id="sdSceneAutoDurInfo">otomatis ikuti dialog</em>)</span>
                <div class="sd-inline-row">
                  <input type="number" id="sdSceneMinDur" class="sd-input sm" min="2" max="300" step="0.5" value="6">
                  <span class="sd-unit">detik</span>
                </div>
              </label>
            </div>
          </div>

          <!-- Editor Baris Dialog Adegan -->
          <div class="sd-card glass">
            <div class="sd-card-head">
              <div>
                <h2>💬 Dialog &amp; Suara Adegan Ini</h2>
                <small class="sd-muted">Tulis ucapan tiap tokoh. Bisa langsung rekam suara lewat mikrofon atau tes dengar pakai suara otomatis browser.</small>
              </div>
              <div class="sd-btn-group">
                <button type="button" class="sd-btn muted sm" id="sdBtnAddNarration">📢 + Narator</button>
                <button type="button" class="sd-btn primary sm" id="sdBtnAddLine">➕ Tambah Dialog</button>
              </div>
            </div>
            <div class="sd-line-list" id="sdLineList"></div>
          </div>
        </div>
      </div>

      <div class="sd-step-footer">
        <button type="button" class="sd-btn muted" data-sd-next="concept">⬅ Kembali ke Tokoh</button>
        <button type="button" class="sd-btn primary" data-sd-next="rehearsal">Lanjut ke Langkah 3: Latihan &amp; Cetak ➜</button>
      </div>
    </section>

    <!-- ==================== TAB 3: LATIHAN & CETAK NASKAH ==================== -->
    <section class="sd-panel" data-sd-panel="rehearsal" hidden>
      <div class="sd-card glass no-print">
        <div class="sd-card-head">
          <div>
            <h2>🎤 Mode Latihan &amp; Prompter Interaktif</h2>
            <small class="sd-muted">Cocok untuk siswa latihan membaca peran di kelas atau saat akan mengisi suara rekaman.</small>
          </div>
          <div class="sd-btn-group">
            <button type="button" class="sd-btn primary sm" id="sdBtnPrompterStart">▶ Mulai Latihan Otomatis</button>
            <button type="button" class="sd-btn muted sm" id="sdBtnPrompterStop" disabled>⏹️ Berhenti</button>
          </div>
        </div>

        <div class="sd-row3" style="margin-bottom:12px">
          <label class="sd-field">
            <span>Sorot Peran Saya</span>
            <select id="sdPrompterRole" class="sd-select sm">
              <option value="all">Semua Tokoh (Sutradara / Baca Bareng)</option>
            </select>
          </label>
          <label class="sd-field">
            <span>Baca Suara Lawan Main Otomatis (TTS Gratis)</span>
            <select id="sdPrompterTts" class="sd-select sm">
              <option value="others">Ya, bacakan tokoh lain (kecuali peran saya)</option>
              <option value="all">Ya, bacakan semua dialog otomatis</option>
              <option value="off">Diam (gulir teks prompter saja)</option>
            </select>
          </label>
          <label class="sd-field">
            <span>Ukuran Teks Prompter</span>
            <select id="sdPrompterSize" class="sd-select sm">
              <option value="md">Sedang (Standar)</option>
              <option value="lg" selected>Besar (Jelas di Layar)</option>
              <option value="xl">Jumbo (Papan Kelas)</option>
            </select>
          </label>
        </div>

        <div class="sd-prompter-stage" id="sdPrompterBox">
          <div class="sd-prompter-empty">Klik <strong>▶ Mulai Latihan Otomatis</strong> untuk menjalankan dialog bergantian dari adegan ke adegan.</div>
        </div>
      </div>

      <!-- Pratinjau Cetak Naskah Drama -->
      <div class="sd-card glass sd-print-wrap">
        <div class="sd-card-head no-print">
          <div>
            <h2>📄 Naskah Drama Lengkap Siap Cetak</h2>
            <small class="sd-muted">Format baku naskah panggung (Daftar Tokoh, Latar, Arahan Akting, dan Dialog).</small>
          </div>
          <div class="sd-btn-group">
            <button type="button" class="sd-btn muted sm" id="sdBtnDownloadTxt">⬇️ Unduh .TXT</button>
            <button type="button" class="sd-btn primary sm" id="sdBtnPrintScript">🖨️ Cetak / Simpan PDF</button>
          </div>
        </div>
        <article class="sd-printable-script" id="sdPrintableScript"></article>
      </div>

      <div class="sd-step-footer no-print">
        <button type="button" class="sd-btn muted" data-sd-next="scenes">⬅ Kembali ke Adegan</button>
        <button type="button" class="sd-btn primary" data-sd-next="studio">Lanjut ke Langkah 4: Putar &amp; Render Video ➜</button>
      </div>
    </section>

    <!-- ==================== TAB 4: PUTAR & RENDER VIDEO DRAMA ==================== -->
    <section class="sd-panel no-print" data-sd-panel="studio" hidden>
      <div class="sd-studio-grid">
        <div class="sd-card glass">
          <div class="sd-card-head">
            <h2>📺 Layar Bioskop Drama</h2>
            <div class="sd-btn-group">
              <label class="sd-mini">
                <span>Rasio</span>
                <select id="sdAspect" class="sd-select sm">
                  <option value="16:9" selected>16:9 Landscape</option>
                  <option value="9:16">9:16 Portrait / HP</option>
                  <option value="1:1">1:1 Persegi</option>
                </select>
              </label>
              <label class="sd-mini">
                <span>Kualitas</span>
                <select id="sdRes" class="sd-select sm">
                  <option value="720" selected>720p HD</option>
                  <option value="1080">1080p Full HD</option>
                  <option value="480">480p Ringan</option>
                </select>
              </label>
            </div>
          </div>

          <div class="sd-stage-shell" id="sdStageShell">
            <canvas id="sdCanvas" width="1280" height="720" aria-label="Pratinjau Video Drama"></canvas>
          </div>

          <div class="sd-player-bar">
            <button type="button" class="sd-btn primary sm" id="sdBtnPlay">▶ Putar Drama</button>
            <button type="button" class="sd-btn muted sm" id="sdBtnRestart">⏮ Awal</button>
            <button type="button" class="sd-btn muted sm" id="sdBtnMute">🔊</button>
            <input type="range" id="sdScrubber" class="sd-scrub" min="0" max="1000" value="0">
            <span class="sd-timecode" id="sdTimecode">00:00 / 00:00</span>
          </div>
        </div>

        <div class="sd-card glass">
          <div class="sd-card-head">
            <h2>🎞️ Kemasan Film &amp; Ekspor Video</h2>
          </div>
          <div class="sd-form-stack">
            <label class="sd-check">
              <input type="checkbox" id="sdChkIntro" checked>
              <span>Tampilkan Kartu Judul Pembuka Drama (3.5 detik)</span>
            </label>
            <label class="sd-check">
              <input type="checkbox" id="sdChkSceneCards" checked>
              <span>Tampilkan Judul Adegan &amp; Latar di Awal Setiap Adegan</span>
            </label>
            <label class="sd-check">
              <input type="checkbox" id="sdChkSubtitles" checked>
              <span>Tampilkan Subtitle Dialog Berwarna sesuai Tokoh</span>
            </label>
            <label class="sd-check">
              <input type="checkbox" id="sdChkCredits" checked>
              <span>Tampilkan Kredit Pemeran Berjalan di Akhir Film (5 detik)</span>
            </label>

            <div class="sd-row2">
              <label class="sd-field">
                <span>Volume Backsound Suasana (<em id="sdBgmVolVal">45%</em>)</span>
                <input type="range" id="sdBgmVol" min="0" max="100" value="45">
              </label>
              <label class="sd-field">
                <span>Nama File Video</span>
                <input type="text" id="sdOutFileName" class="sd-input sm" value="Drama_SICIBU">
              </label>
            </div>

            <div class="sd-render-note" id="sdRenderCodecNote">
              Rekam langsung ke video (`.webm`/`.mp4`) termasuk gambar, subtitle warna tokoh, suara klip, rekaman suara dubbing, dan musik suasana — seluruhnya gratis di perangkat Anda.
            </div>

            <div class="sd-btn-group">
              <button type="button" class="sd-btn primary lg" id="sdBtnRenderVideo">🎬 Render &amp; Simpan Video Drama</button>
              <button type="button" class="sd-btn danger sm" id="sdBtnCancelRender" hidden>✖ Batalkan</button>
              <button type="button" class="sd-btn muted sm" id="sdBtnDownloadSrt">⬇️ Unduh Subtitle .SRT</button>
            </div>

            <div class="sd-progress-box" id="sdProgressBox" hidden>
              <div class="sd-progress-top">
                <strong id="sdProgressLabel">Menyiapkan adegan...</strong>
                <span id="sdProgressPct">0%</span>
              </div>
              <div class="sd-progress-bar">
                <div class="sd-progress-fill" id="sdProgressFill"></div>
              </div>
              <small id="sdProgressSub">Mohon tetap berada di tab ini hingga selesai.</small>
            </div>

            <div class="sd-result-box" id="sdResultBox" hidden>
              <div class="sd-result-head">✅ Video Drama Selesai Dirender!</div>
              <video id="sdResultVideo" controls playsinline></video>
              <div class="sd-btn-group" style="margin-top:10px">
                <a id="sdBtnDownloadVideo" class="sd-btn primary sm" download="Drama_SICIBU.webm">⬇️ Simpan Video</a>
                <button type="button" class="sd-btn muted sm" id="sdBtnShareVideo">📲 Bagikan</button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="sd-step-footer">
        <button type="button" class="sd-btn muted" data-sd-next="rehearsal">⬅ Kembali ke Latihan &amp; Cetak</button>
      </div>
    </section>
  </div>
</main>

<!-- Modal Pilih Pemeran dari Data Siswa & Guru SICIBU -->
<div class="sd-modal-backdrop no-print" id="sdCastModal" hidden>
  <div class="sd-modal glass" role="dialog" aria-modal="true" aria-labelledby="sdCastModalTitle">
    <div class="sd-modal-head">
      <h3 id="sdCastModalTitle">👨‍🎓 Ambil Nama Pemeran dari Data Sekolah</h3>
      <button type="button" class="sd-btn muted sm" id="sdBtnCloseCastModal">✕ Tutup</button>
    </div>
    <input type="search" id="sdCastSearch" class="sd-input sm" placeholder="Cari nama siswa, kelas, atau guru...">
    <div class="sd-cast-list" id="sdCastPickerList">Memuat daftar siswa dan guru...</div>
  </div>
</div>

<script src="/absensi_sd/modules/studio_drama/templates.js?v=<?= sd_h($sd_tpl_ver); ?>"></script>
<script src="/absensi_sd/modules/studio_drama/soundscape.js?v=<?= sd_h($sd_snd_ver); ?>"></script>
<script src="/absensi_sd/modules/studio_drama/app.js?v=<?= sd_h($sd_app_ver); ?>"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
