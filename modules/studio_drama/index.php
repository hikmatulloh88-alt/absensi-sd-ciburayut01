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
$page_title = $nama_aplikasi . ' — Prompt Drama AI (8 Detik)';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';

$sd_css_ver = is_file(__DIR__ . '/style.css') ? (string)filemtime(__DIR__ . '/style.css') : '1';
$sd_tpl_ver = is_file(__DIR__ . '/templates.js') ? (string)filemtime(__DIR__ . '/templates.js') : '1';
$sd_app_ver = is_file(__DIR__ . '/app.js') ? (string)filemtime(__DIR__ . '/app.js') : '1';
?>

<link rel="stylesheet" href="/absensi_sd/modules/studio_drama/style.css?v=<?= sd_h($sd_css_ver); ?>">

<main class="main-content" id="sdStudioRoot" data-csrf="<?= sd_h($sd_csrf); ?>" data-school="<?= sd_h($nama_sekolah); ?>">
  <div class="sd-wrap">
    <!-- Hero Ringkas -->
    <section class="sd-hero glass">
      <div class="sd-hero-top">
        <div>
          <span class="sd-kicker">GENERATOR PROMPT DRAMA AI · OMNI FLASH / VEO / NUVGEN</span>
          <h1>🎭 Buat Prompt Drama 8 Detik (Nyambung Terus)</h1>
          <p>Tulis cerita bebas → otomatis dipecah jadi prompt per klip 8 detik lengkap dengan pengunci wajah, baju, latar, kamera &amp; dialog supaya tokoh tidak berubah-ubah saat di-generate di Omni Flash.</p>
        </div>
        <div class="sd-hero-stats">
          <div class="sd-stat">
            <span>Total Klip</span>
            <strong id="sdStatScenes">0</strong>
          </div>
          <div class="sd-stat">
            <span>Estimasi</span>
            <strong id="sdStatDur">00:00</strong>
          </div>
          <div class="sd-stat">
            <span>Selesai</span>
            <strong id="sdStatDone">0/0</strong>
          </div>
        </div>
      </div>

      <!-- Bar Proyek Simpel -->
      <div class="sd-project-bar">
        <label class="sd-proj-select-wrap">
          <span>Proyek Tersimpan:</span>
          <select id="sdProjectSelect" class="sd-select sm">
            <option value="">-- Draf Aktif Saat Ini --</option>
          </select>
        </label>
        <div class="sd-proj-actions">
          <button type="button" class="sd-btn muted sm" id="sdBtnNewProject">✨ Baru</button>
          <button type="button" class="sd-btn primary sm" id="sdBtnSaveProject">💾 Simpan</button>
          <button type="button" class="sd-btn danger sm" id="sdBtnDeleteProject" hidden>🗑️</button>
          <a href="/absensi_sd/modules/sambung_video/index.php" class="sd-btn accent sm" title="Gabung semua klip video hasil generate">🎬 Gabung di Sambung Video ➜</a>
        </div>
        <span class="sd-save-state" id="sdSaveStatus">Tersimpan otomatis di browser</span>
      </div>
    </section>

    <!-- LANGKAH 1: CONTOH CEPAT & KUNCI KARAKTER -->
    <section class="sd-card glass">
      <div class="sd-card-head">
        <div>
          <h2>1️⃣ Pilih Contoh Cepat &amp; Kunci Karakter Tetap</h2>
          <small class="sd-muted">Deskripsi karakter di bawah otomatis diselipkan ke setiap prompt supaya wajah &amp; pakaian tokoh selalu konsisten.</small>
        </div>
      </div>

      <div class="sd-tpl-grid" id="sdTemplateGrid"></div>

      <div class="sd-row4" style="margin-top:12px">
        <label class="sd-field">
          <span>Judul Cerita</span>
          <input type="text" id="sdTitle" class="sd-input sm" maxlength="160" placeholder="Mis. Misteri Kelas Malam">
        </label>
        <label class="sd-field">
          <span>Gaya Visual AI (Tetap Semua Klip)</span>
          <select id="sdStyleLock" class="sd-select sm">
            <option value="horror_indo">👻 Horor Sinematik Gelap Indonesia</option>
            <option value="realistic_film" selected>🎬 Film Layar Lebar Realistis HD</option>
            <option value="pixar_3d">🧸 Animasi 3D (Gaya Pixar/Disney)</option>
            <option value="anime_ghibli">🌸 Anime Sinematik (Gaya Ghibli)</option>
            <option value="nusantara_epic">🏛️ Drama Kolosal Nusantara</option>
          </select>
        </label>
        <label class="sd-field">
          <span>Durasi per Klip</span>
          <select id="sdClipDur" class="sd-select sm">
            <option value="8" selected>8 Detik (Omni Flash / Veo / Nuvgen)</option>
            <option value="5">5 Detik (Kling / Cepat)</option>
            <option value="10">10 Detik (Omni Flash Panjang)</option>
            <option value="15">15 Detik (Maksimal)</option>
          </select>
        </label>
        <label class="sd-field">
          <span>Rasio &amp; Bahasa Prompt</span>
          <div class="sd-inline-row">
            <select id="sdAspect" class="sd-select sm">
              <option value="16:9" selected>16:9</option>
              <option value="9:16">9:16</option>
              <option value="1:1">1:1</option>
            </select>
            <select id="sdPromptLang" class="sd-select sm">
              <option value="en_id" selected>EN + Dialog ID</option>
              <option value="en">Full English</option>
              <option value="id">Full Indonesia</option>
            </select>
          </div>
        </label>
      </div>

      <!-- Kunci Karakter -->
      <div class="sd-subhead">
        <strong>🔒 Daftar Tokoh (Pengunci Wajah &amp; Pakaian)</strong>
        <button type="button" class="sd-btn muted sm" id="sdBtnAddChar">➕ Tambah Tokoh</button>
      </div>
      <div class="sd-char-list" id="sdCharList"></div>
    </section>

    <!-- LANGKAH 2: TULIS CERITA -> PECAH OTOMATIS JADI 8 DETIK -->
    <section class="sd-card glass">
      <div class="sd-card-head">
        <div>
          <h2>2️⃣ Tulis Ide Cerita → Pecah Jadi Klip 8 Detik</h2>
          <small class="sd-muted">Tulis alur cerita bebas per kalimat/paragraf (pakai Bahasa Indonesia santai saja), lalu klik tombol Pecah Cerita.</small>
        </div>
      </div>

      <div class="sd-row2" style="margin-bottom:10px">
        <label class="sd-field">
          <span>Latar Tempat &amp; Suasana Tetap (Supaya Lokasi Tidak Berubah)</span>
          <input type="text" id="sdSettingLock" class="sd-input sm" placeholder="Mis. Lorong sekolah tua saat hujan malam gelap, cahaya senter dan lampu lorong berkedip">
        </label>
        <label class="sd-field">
          <span>Preset Suasana Latar Cepat</span>
          <select id="sdSettingPreset" class="sd-select sm">
            <option value="">-- Pilih preset suasana (opsional) --</option>
            <option value="malam_sekolah">🏫 Koridor Sekolah Gelap &amp; Hujan Malam</option>
            <option value="hutan_malam">🌲 Hutan Desa Berkabut Tengah Malam</option>
            <option value="kelas_siang">☀️ Ruang Kelas SD Cerah Pagi Hari</option>
            <option value="rumah_tua">🕯️ Rumah Kayu Tua Remang Lampu Minyak</option>
            <option value="desa_nusantara">🏡 Pedesaan Nusantara Sore Hari Hangat</option>
          </select>
        </label>
      </div>

      <label class="sd-field">
        <span>Alur Cerita Lengkap</span>
        <textarea id="sdStoryInput" class="sd-textarea" rows="4" placeholder="Contoh:
Raka berjalan pelan di lorong sekolah saat hujan malam membawa senter kecil.
Tiba-tiba pintu kelas 6 terbuka sedikit dan terdengar suara kursi bergeser sendiri.
Raka mengintip ketakutan ke dalam kelas yang gelap bersama temannya Salsa.
Ternyata di dalam hanya ada Pak Penjaga sekolah yang sedang menyalakan lampu sambil tersenyum."></textarea>
      </label>

      <div class="sd-split-bar">
        <label class="sd-inline-row">
          <span class="sd-muted" style="font-weight:700">Pecah Jadi:</span>
          <select id="sdTargetClips" class="sd-select sm" style="width:auto">
            <option value="auto" selected>Otomatis sesuai kalimat cerita</option>
            <option value="3">3 Klip (24 detik)</option>
            <option value="4">4 Klip (32 detik)</option>
            <option value="5">5 Klip (40 detik)</option>
            <option value="6">6 Klip (48 detik)</option>
            <option value="8">8 Klip (64 detik)</option>
            <option value="10">10 Klip (80 detik)</option>
          </select>
        </label>
        <button type="button" class="sd-btn primary" id="sdBtnGenerateClips">✨ Pecah Cerita Jadi Prompt 8 Detik</button>
        <button type="button" class="sd-btn muted" id="sdBtnExtendClip">➕ Sambung Adegan Baru (+8d)</button>
      </div>
    </section>

    <!-- LANGKAH 3: HASIL RANGKAIAN PROMPT SIAP COPY -->
    <section class="sd-card glass">
      <div class="sd-card-head">
        <div>
          <h2>3️⃣ Rangkaian Prompt Siap Copy ke Omni Flash</h2>
          <small class="sd-muted">Copy satu per satu mulai Klip #1 → generate di Omni Flash → centang Selesai supaya urutannya tidak lupa.</small>
        </div>
        <div class="sd-btn-group">
          <button type="button" class="sd-btn primary sm" id="sdBtnCopyAll">📋 Copy Semua Prompt</button>
          <button type="button" class="sd-btn muted sm" id="sdBtnDownloadTxt">⬇️ Unduh .TXT</button>
        </div>
      </div>

      <div class="sd-clip-cards" id="sdClipCards"></div>

      <div class="sd-bottom-cta">
        <div>
          <strong>Sudah selesai generate semua klip videonya?</strong>
          <div class="sd-muted">Klik tombol di samping untuk langsung menyambung semua klip MP4 hasil Omni Flash, tambah transisi &amp; subtitle di Sambung Video.</div>
        </div>
        <a href="/absensi_sd/modules/sambung_video/index.php" class="sd-btn primary">🎬 Gabung Semua Klip di Sambung Video ➜</a>
      </div>
    </section>
  </div>
</main>

<script src="/absensi_sd/modules/studio_drama/templates.js?v=<?= sd_h($sd_tpl_ver); ?>"></script>
<script src="/absensi_sd/modules/studio_drama/app.js?v=<?= sd_h($sd_app_ver); ?>"></script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
