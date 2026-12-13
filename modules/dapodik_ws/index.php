<?php
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/dapodik_ws.php';

if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    http_response_code(500);
    die('Koneksi database tidak tersedia.');
}

$schoolId = function_exists('current_school_id') ? current_school_id() : 1;
$schoolCtx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN Ciburayut 01'];
$userId = (int)($_SESSION['user_id'] ?? 0);

$menu_aktif = 'dapodik_ws';
$page_title = ($schoolCtx['nama_aplikasi'] ?? 'SICIBU') . ' — Web Service Dapodik';

function dws_h($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['dws_csrf'])) {
    try {
        $_SESSION['dws_csrf'] = bin2hex(random_bytes(24));
    } catch (Throwable $e) {
        $_SESSION['dws_csrf'] = sha1(uniqid('dws', true));
    }
}
$csrfToken = (string)$_SESSION['dws_csrf'];

$cfg = dapodik_ws_get_config($koneksi, $schoolId);
$pesan = '';
$tipe = 'success';
$testDetails = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedCsrf)) {
        $pesan = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
        $tipe = 'error';
    } else {
        $aksi = (string)($_POST['aksi'] ?? '');

        if ($aksi === 'save_config') {
            $ok = dapodik_ws_save_config($koneksi, $schoolId, [
                'nama_koneksi'  => $_POST['nama_koneksi'] ?? 'SICIBU',
                'npsn'          => $_POST['npsn'] ?? '',
                'url_dapodik'   => $_POST['url_dapodik'] ?? 'http://localhost:5774',
                'dapodik_token' => $_POST['dapodik_token'] ?? '',
            ]);
            if ($ok) {
                $pesan = 'Pengaturan Web Service Dapodik berhasil disimpan.';
                $tipe = 'success';
            } else {
                $pesan = 'Gagal menyimpan pengaturan Web Service Dapodik.';
                $tipe = 'error';
            }
            $cfg = dapodik_ws_get_config($koneksi, $schoolId);
        } elseif ($aksi === 'regen_token') {
            dapodik_ws_regenerate_ingest_token($koneksi, $schoolId);
            $cfg = dapodik_ws_get_config($koneksi, $schoolId);
            $pesan = 'Token API Sinkron SICIBU berhasil dibuat ulang. Unduh ulang file Sinkron 1-Klik (.bat) agar token terbaru ikut terbawa.';
            $tipe = 'success';
        } elseif ($aksi === 'test_direct') {
            if (isset($_POST['url_dapodik']) || isset($_POST['dapodik_token']) || isset($_POST['npsn'])) {
                dapodik_ws_save_config($koneksi, $schoolId, [
                    'nama_koneksi'  => $_POST['nama_koneksi'] ?? $cfg['nama_koneksi'],
                    'npsn'          => $_POST['npsn'] ?? $cfg['npsn'],
                    'url_dapodik'   => $_POST['url_dapodik'] ?? $cfg['url_dapodik'],
                    'dapodik_token' => $_POST['dapodik_token'] ?? $cfg['dapodik_token'],
                ]);
                $cfg = dapodik_ws_get_config($koneksi, $schoolId);
            }
            $res = dapodik_ws_fetch_endpoint(
                (string)$cfg['url_dapodik'],
                'getSekolah',
                (string)$cfg['npsn'],
                (string)$cfg['dapodik_token']
            );
            if ($res['ok']) {
                $namaDapo = $res['rows'] ? dapodik_ws_field($res['rows'][0], ['nama', 'nama_sekolah'], $cfg['npsn']) : '-';
                $pesan = 'Tes koneksi Web Service Dapodik berhasil terhubung ke: ' . $namaDapo . '.';
                $tipe = 'success';
            } else {
                $pesan = $res['error'];
                $tipe = 'error';
            }
        } elseif ($aksi === 'sync_direct') {
            $baseUrl = (string)$cfg['url_dapodik'];
            $npsn = (string)$cfg['npsn'];
            $tok = (string)$cfg['dapodik_token'];
            $targetEp = (string)($_POST['target_endpoint'] ?? 'all');

            $bundle = ['endpoint' => $targetEp, 'npsn' => $npsn];
            $errList = [];

            if ($targetEp === 'all' || $targetEp === 'sekolah') {
                $r = dapodik_ws_fetch_endpoint($baseUrl, 'getSekolah', $npsn, $tok);
                if ($r['ok']) $bundle['sekolah'] = $r['rows'];
                else $errList[] = 'getSekolah: ' . $r['error'];
            }
            if ($targetEp === 'all' || $targetEp === 'guru') {
                $r = dapodik_ws_fetch_endpoint($baseUrl, 'getGtk', $npsn, $tok);
                if (!$r['ok']) {
                    $r = dapodik_ws_fetch_endpoint($baseUrl, 'getPTK', $npsn, $tok);
                }
                if ($r['ok']) $bundle['gtk'] = $r['rows'];
                else $errList[] = 'getGtk/getPTK: ' . $r['error'];
            }
            if ($targetEp === 'all' || $targetEp === 'siswa') {
                $rRm = dapodik_ws_fetch_endpoint($baseUrl, 'getRombonganBelajar', $npsn, $tok);
                if ($rRm['ok']) $bundle['rombel'] = $rRm['rows'];
                else $errList[] = 'getRombonganBelajar: ' . $rRm['error'];

                $rSw = dapodik_ws_fetch_endpoint($baseUrl, 'getPesertaDidik', $npsn, $tok);
                if ($rSw['ok']) $bundle['peserta_didik'] = $rSw['rows'];
                else $errList[] = 'getPesertaDidik: ' . $rSw['error'];
            }

            if (empty($bundle['sekolah']) && empty($bundle['gtk']) && empty($bundle['rombel']) && empty($bundle['peserta_didik'])) {
                $msgErr = $errList ? implode(' | ', $errList) : 'Tidak ada data yang berhasil ditarik.';
                dapodik_ws_record_log($koneksi, $schoolId, 'direct', $targetEp, 'error', [], $msgErr, $userId);
                $pesan = $msgErr;
                $tipe = 'error';
            } else {
                $apply = dapodik_ws_apply_bundle($koneksi, $schoolId, $bundle, 'direct', $userId);
                $pesan = 'Sinkron langsung selesai: ' . $apply['summary'];
                if ($errList) {
                    $pesan .= ' (Catatan: ' . implode('; ', $errList) . ')';
                }
                $tipe = 'success';
            }
            $cfg = dapodik_ws_get_config($koneksi, $schoolId);
        } elseif ($aksi === 'import_json') {
            $jenisJson = (string)($_POST['jenis_json'] ?? 'peserta_didik');
            $rawJson = trim((string)($_POST['json_text'] ?? ''));
            if (!empty($_FILES['json_file']['tmp_name']) && is_uploaded_file($_FILES['json_file']['tmp_name'])) {
                if ((int)($_FILES['json_file']['size'] ?? 0) <= 10 * 1024 * 1024) {
                    $fileRaw = @file_get_contents($_FILES['json_file']['tmp_name']);
                    if ($fileRaw !== false) {
                        $rawJson = trim($fileRaw);
                    }
                } else {
                    $pesan = 'Ukuran file JSON maksimal 10 MB.';
                    $tipe = 'error';
                }
            }

            if ($tipe !== 'error') {
                if ($rawJson === '') {
                    $pesan = 'Pilih file .json atau tempel respons JSON dari Web Service Dapodik terlebih dahulu.';
                    $tipe = 'error';
                } else {
                    $decoded = json_decode($rawJson, true);
                    if (!is_array($decoded)) {
                        $pesan = 'Isi JSON tidak valid. Pastikan salinan JSON utuh dari respons WebService Dapodik.';
                        $tipe = 'error';
                    } else {
                        $bundle = ['endpoint' => $jenisJson, 'npsn' => (string)$cfg['npsn']];
                        if ($jenisJson === 'bundle') {
                            $bundle = array_merge($bundle, $decoded);
                        } else {
                            $rows = dapodik_ws_normalize_rows($decoded);
                            if (!$rows) {
                                $pesan = 'Tidak ditemukan baris data (rows) di dalam JSON tersebut.';
                                $tipe = 'error';
                            } else {
                                $bundle[$jenisJson] = $rows;
                            }
                        }

                        if ($tipe !== 'error') {
                            $apply = dapodik_ws_apply_bundle($koneksi, $schoolId, $bundle, 'json_manual', $userId);
                            $pesan = 'Impor JSON Web Service selesai: ' . $apply['summary'];
                            $tipe = 'success';
                            $cfg = dapodik_ws_get_config($koneksi, $schoolId);
                        }
                    }
                }
            }
        }
    }
}

$logs = dapodik_ws_recent_logs($koneksi, $schoolId, 12);
$isServerLocal = dapodik_ws_server_is_local();
$isTunnelMode = $isServerLocal || !dapodik_ws_is_local_host_url((string)$cfg['url_dapodik']);

$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$ingestEndpointUrl = ($isHttps ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost')
    . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/absensi_sd/modules/dapodik_ws')), '/')
    . '/ingest.php';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<style>
.dws-wrap { max-width: 1240px; margin: 0 auto; }
.dws-hero {
  padding: 22px 24px;
  margin-bottom: 18px;
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  align-items: center;
  gap: 14px;
}
.dws-hero h1 { margin: 0 0 6px; font-size: 25px; font-weight: 800; color: var(--play-text); }
.dws-hero p { margin: 0; font-size: 13.5px; color: var(--play-muted); max-width: 720px; line-height: 1.5; }
.dws-legal {
  padding: 13px 16px;
  border-radius: 16px;
  margin-bottom: 18px;
  border: 1px solid rgba(16, 185, 129, 0.36);
  background: rgba(16, 185, 129, 0.12);
  color: var(--play-text);
  font-size: 13px;
  line-height: 1.55;
}
.dws-grid { display: grid; grid-template-columns: 1.15fr 0.85fr; gap: 18px; align-items: start; margin-bottom: 18px; }
.dws-card { padding: 20px 22px; margin-bottom: 18px; min-width: 0; }
.dws-card h2 { margin: 0 0 6px; font-size: 17.5px; font-weight: 800; color: var(--play-text); }
.dws-sub { margin: 0 0 16px; font-size: 13px; color: var(--play-muted); line-height: 1.5; }
.dws-fields { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.dws-field { min-width: 0; }
.dws-field.full { grid-column: 1 / -1; }
.dws-field label { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.35px; color: var(--play-muted); margin-bottom: 6px; }
.dws-fc, .dws-ta {
  width: 100%; box-sizing: border-box; border-radius: 12px; padding: 0 12px; height: 41px;
  border: 1.5px solid var(--play-border); background: var(--play-input-bg, rgba(255,255,255,0.85));
  color: var(--play-text); font-family: inherit; font-size: 13.5px;
}
.dws-ta { height: auto; min-height: 110px; padding: 10px 12px; resize: vertical; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 12px; }
.dws-input-row { display: flex; gap: 8px; align-items: center; }
.dws-input-row .dws-fc { flex: 1; min-width: 0; }
.dws-actions { display: flex; flex-wrap: wrap; gap: 9px; margin-top: 16px; }
.dws-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 7px;
  min-height: 40px; padding: 0 16px; border-radius: 999px; border: 1.5px solid var(--play-border);
  background: rgba(255,255,255,0.8); color: var(--play-text); font-family: inherit;
  font-size: 13px; font-weight: 700; cursor: pointer; text-decoration: none; box-sizing: border-box;
}
.dws-btn.pri { background: var(--play-cta); color: #fff !important; border-color: transparent; box-shadow: 0 8px 20px rgba(37,99,235,0.25); }
.dws-btn.emerald { background: linear-gradient(135deg, #10b981, #059669); color: #fff !important; border-color: transparent; }
.dws-btn.amber { background: linear-gradient(135deg, #f59e0b, #d97706); color: #fff !important; border-color: transparent; }
.dws-btn.sm { min-height: 36px; padding: 0 12px; font-size: 12px; }
.dws-alert { padding: 13px 16px; border-radius: 14px; margin-bottom: 16px; font-size: 13.5px; font-weight: 600; line-height: 1.5; }
.dws-alert.success { background: rgba(16,185,129,0.16); border: 1px solid rgba(16,185,129,0.38); color: #065f46; }
.dws-alert.error { background: rgba(244,63,94,0.16); border: 1px solid rgba(244,63,94,0.38); color: #be123c; }
.dws-steps { margin: 0; padding-left: 18px; font-size: 13px; line-height: 1.7; color: var(--play-text); }
.dws-steps li { margin-bottom: 6px; }
.dws-box-code {
  margin-top: 12px; padding: 12px 14px; border-radius: 14px;
  border: 1px dashed var(--play-border); background: var(--play-input-bg, rgba(248,250,252,0.7));
  font-size: 12.5px; line-height: 1.55; word-break: break-all;
}
.dws-sync-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; margin-top: 14px; }
.dws-table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; border-radius: 14px; border: 1px solid var(--play-border); }
.dws-table { width: 100%; min-width: 700px; border-collapse: collapse; font-size: 13px; }
.dws-table th { text-align: left; padding: 11px 12px; font-size: 11.5px; font-weight: 800; text-transform: uppercase; color: var(--play-muted); background: var(--play-th-bg, rgba(148,163,184,0.14)); border-bottom: 1px solid var(--play-border); }
.dws-table td { padding: 10px 12px; border-bottom: 1px solid var(--play-border); color: var(--play-text); vertical-align: middle; }
.dws-badge { display: inline-flex; padding: 3px 9px; border-radius: 999px; font-size: 11.5px; font-weight: 800; }
.dws-badge.ok { background: rgba(16,185,129,0.18); color: #047857; }
.dws-badge.err { background: rgba(244,63,94,0.18); color: #be123c; }
html[data-theme="cyber"] .dws-fc, html[data-ui-theme="cyber"] .dws-fc,
html[data-theme="cyber"] .dws-ta, html[data-ui-theme="cyber"] .dws-ta,
html[data-theme="neon"] .dws-fc, html[data-ui-theme="neon"] .dws-fc,
html[data-theme="neon"] .dws-ta, html[data-ui-theme="neon"] .dws-ta { background: #0F1E36; color: #F8FAFC; border-color: rgba(0,229,255,0.34); }
html[data-theme="cyber"] .dws-btn:not(.pri):not(.emerald):not(.amber),
html[data-ui-theme="cyber"] .dws-btn:not(.pri):not(.emerald):not(.amber),
html[data-theme="neon"] .dws-btn:not(.pri):not(.emerald):not(.amber),
html[data-ui-theme="neon"] .dws-btn:not(.pri):not(.emerald):not(.amber) { background: #0F1E36; color: #F8FAFC; border-color: rgba(0,229,255,0.35); }
html[data-theme="cyber"] .dws-alert.success, html[data-ui-theme="cyber"] .dws-alert.success,
html[data-theme="neon"] .dws-alert.success, html[data-ui-theme="neon"] .dws-alert.success,
html[data-theme="cyber"] .dws-badge.ok, html[data-theme="neon"] .dws-badge.ok { color: #6ee7b7; }
html[data-theme="cyber"] .dws-alert.error, html[data-ui-theme="cyber"] .dws-alert.error,
html[data-theme="neon"] .dws-alert.error, html[data-ui-theme="neon"] .dws-alert.error,
html[data-theme="cyber"] .dws-badge.err, html[data-theme="neon"] .dws-badge.err { color: #fda4af; }
@media (max-width: 960px) { .dws-grid { grid-template-columns: 1fr; } }
@media (max-width: 640px) { .dws-fields, .dws-sync-grid { grid-template-columns: 1fr; } .dws-btn { width: 100%; } .dws-input-row .dws-btn { width: auto; } }
</style>

<main class="main-content">
<div class="dws-wrap">

  <section class="dws-hero glass-card">
    <div>
      <h1>🔗 Web Service Dapodik</h1>
      <p>Tarik data resmi profil sekolah, Guru/PTK, Rombongan Belajar, dan Peserta Didik dari <strong>Web Service Lokal Dapodik</strong> milik sekolah sendiri — sama seperti mekanisme e-Rapor SD.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="dws-btn" href="../siswa/index.php">👨‍🎓 Data Siswa</a>
      <a class="dws-btn" href="../guru/index.php">👨‍🏫 Data Guru</a>
      <a class="dws-btn" href="../buku_induk/index.php">📖 Buku Induk</a>
    </div>
  </section>

  <div class="dws-legal">
    🛡️ <strong>Aman &amp; Legal (Read-Only):</strong> Menu ini hanya membaca data pokok melalui fitur resmi <em>Pengaturan → Web Service</em> di aplikasi Dapodik sekolah Anda menggunakan Token milik operator sekolah (tanpa mengubah atau menulis ulang ke server Dapodik pusat). Data tersimpan terenkripsi HTTPS ke server sekolah sendiri.
  </div>

  <?php if ($pesan !== ''): ?>
    <div class="dws-alert <?= $tipe === 'error' ? 'error' : 'success'; ?>"><?= dws_h($pesan); ?></div>
  <?php endif; ?>

  <div class="dws-grid">
    <!-- KARTU PENGATURAN WEB SERVICE -->
    <section class="dws-card glass-card">
      <h2>⚙️ Pengaturan Koneksi Web Service</h2>
      <p class="dws-sub">Masukkan NPSN, alamat Web Service Dapodik, dan Token yang digenerate oleh Operator di aplikasi Dapodik.</p>

      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= dws_h($csrfToken); ?>">
        <input type="hidden" name="aksi" id="dwsCfgAksi" value="save_config">
        <div class="dws-fields">
          <div class="dws-field">
            <label for="dwsNama">Nama Aplikasi di Dapodik</label>
            <input id="dwsNama" class="dws-fc fc" type="text" name="nama_koneksi" value="<?= dws_h($cfg['nama_koneksi']); ?>" placeholder="SICIBU" required>
          </div>
          <div class="dws-field">
            <label for="dwsNpsn">NPSN Sekolah *</label>
            <input id="dwsNpsn" class="dws-fc fc" type="text" name="npsn" value="<?= dws_h($cfg['npsn']); ?>" placeholder="20201005" required>
          </div>
          <div class="dws-field full">
            <label for="dwsUrl">URL / Port Server Dapodik</label>
            <input id="dwsUrl" class="dws-fc fc" type="text" name="url_dapodik" value="<?= dws_h($cfg['url_dapodik']); ?>" placeholder="http://localhost:5774">
            <small style="display:block;margin-top:5px;color:var(--play-muted);font-size:12px;">Default lokal Dapodik: <code>http://localhost:5774</code> (atau isi URL Tunnel HTTPS jika server Dapodik dipublikasikan aman).</small>
          </div>
          <div class="dws-field full">
            <label for="dwsToken">Key / Token Web Service Dapodik</label>
            <div class="dws-input-row">
              <input id="dwsToken" class="dws-fc fc" type="password" name="dapodik_token" value="<?= dws_h($cfg['dapodik_token']); ?>" placeholder="Tempel Token dari Pengaturan Web Service Dapodik">
              <button type="button" class="dws-btn sm" onclick="const i=document.getElementById('dwsToken');i.type=i.type==='password'?'text':'password'">👁️</button>
            </div>
          </div>
        </div>
        <div class="dws-actions">
          <button type="submit" class="dws-btn pri" onclick="document.getElementById('dwsCfgAksi').value='save_config'">💾 Simpan Pengaturan</button>
          <?php if ($isTunnelMode): ?>
            <button type="submit" class="dws-btn" onclick="document.getElementById('dwsCfgAksi').value='test_direct'">🔌 Tes Koneksi Langsung</button>
          <?php endif; ?>
        </div>
      </form>

      <?php if (!$isTunnelMode): ?>
        <div class="dws-box-code" style="margin-top:14px;border-color:rgba(14,165,233,0.45);">
          💡 <strong>Langkah Berikutnya untuk <code><?= dws_h($cfg['url_dapodik']); ?></code>:</strong><br>
          Karena Dapodik berjalan di laptop lokal Anda dan SICIBU berada di hosting internet, klik tombol hijau <strong>⬇️ Unduh Sinkron 1-Klik (.bat)</strong> di panel sebelah kanan lalu klik 2x file tersebut di laptop yang sedang membuka Aplikasi Dapodik.
        </div>
      <?php endif; ?>

      <details style="margin-top:16px;padding-top:14px;border-top:1px solid var(--play-border);" <?= $isTunnelMode ? 'open' : ''; ?>>
        <summary style="cursor:pointer;font-size:13px;font-weight:800;color:var(--play-muted);">
          🌐 Mode Lanjutan: Tes &amp; Tarik Langsung dari Web <?= $isServerLocal ? '(Server Lokal Aktif)' : '(Khusus URL Tunnel HTTPS / Publik)'; ?>
        </summary>
        <div style="margin-top:10px;">
          <?php if (!$isTunnelMode): ?>
            <form method="post" style="margin-bottom:10px;">
              <input type="hidden" name="csrf_token" value="<?= dws_h($csrfToken); ?>">
              <input type="hidden" name="aksi" value="test_direct">
              <button type="submit" class="dws-btn sm">🔌 Tes Koneksi Langsung (Butuh URL Tunnel HTTPS)</button>
            </form>
          <?php endif; ?>
          <form method="post" class="dws-sync-grid" style="margin-top:8px;">
            <input type="hidden" name="csrf_token" value="<?= dws_h($csrfToken); ?>">
            <input type="hidden" name="aksi" value="sync_direct">
            <input type="hidden" name="target_endpoint" id="dwsTargetEp" value="all">
            <button type="submit" class="dws-btn emerald" style="grid-column:1 / -1" onclick="document.getElementById('dwsTargetEp').value='all'">🚀 Tarik Semua Data Dapodik Sekaligus</button>
            <button type="submit" class="dws-btn sm" onclick="document.getElementById('dwsTargetEp').value='sekolah'">🏫 Profil Sekolah (getSekolah)</button>
            <button type="submit" class="dws-btn sm" onclick="document.getElementById('dwsTargetEp').value='guru'">👨‍🏫 Guru &amp; PTK (getGtk/PTK)</button>
            <button type="submit" class="dws-btn sm" style="grid-column:1 / -1" onclick="document.getElementById('dwsTargetEp').value='siswa'">👨‍🎓 Rombel &amp; Peserta Didik (getRombonganBelajar + getPesertaDidik)</button>
          </form>
        </div>
      </details>
    </section>

    <!-- KARTU SINKRON 1-KLIK LAPTOP OPERATOR -->
    <section class="dws-card glass-card">
      <h2>💻 Sinkron 1-Klik dari Laptop Dapodik</h2>
      <p class="dws-sub">Karena SICIBU berada di hosting internet sementara Dapodik berjalan di laptop sekolah (<code>localhost:5774</code>), gunakan alat 1-Klik resmi Windows ini di laptop Operator.</p>

      <ol class="dws-steps">
        <li>Buka aplikasi <strong>Dapodik</strong> di laptop Operator → menu <strong>Pengaturan → Web Service</strong> → klik <strong>Tambah</strong>, isi Nama Aplikasi <code>SICIBU</code> &amp; IP <code>localhost</code>, lalu salin <strong>Token</strong>.</li>
        <li>Tempel <strong>Token Web Service</strong> &amp; <strong>NPSN</strong> di formulir sebelah kiri, lalu klik <strong>💾 Simpan Pengaturan</strong>.</li>
        <li>Klik tombol di bawah untuk mengunduh skrip sinkronisasi 1-klik, lalu <strong>klik 2x</strong> file <code>.bat</code> tersebut di laptop Operator.</li>
      </ol>

      <div class="dws-actions" style="margin-top:14px;">
        <a href="download_connector.php" class="dws-btn emerald" data-no-lock <?= trim((string)$cfg['dapodik_token']) === '' ? 'onclick="return confirm(\'Token Web Service Dapodik belum diisi. Tetap unduh file?\');"' : ''; ?>>
          ⬇️ Unduh Sinkron 1-Klik (.bat)
        </a>
      </div>

      <div class="dws-box-code">
        <div style="font-weight:800;margin-bottom:5px;">🔐 Endpoint &amp; Token API Sinkron SICIBU</div>
        <div><strong>Endpoint:</strong> <code><?= dws_h($ingestEndpointUrl); ?></code></div>
        <div style="margin-top:6px;">
          <strong>Status Sinkron Terakhir:</strong>
          <?php if (!empty($cfg['last_sync_at'])): ?>
            <span class="dws-badge <?= ($cfg['last_sync_status'] ?? '') === 'success' ? 'ok' : 'err'; ?>"><?= dws_h($cfg['last_sync_status']); ?></span>
            <span><?= dws_h($cfg['last_sync_at']); ?> — <?= dws_h($cfg['last_sync_summary']); ?></span>
          <?php else: ?>
            <span>Belum pernah sinkronisasi via Web Service.</span>
          <?php endif; ?>
        </div>
        <div class="dws-input-row" style="margin-top:10px;">
          <input id="sicibuTokBox" class="dws-fc fc" type="text" readonly value="<?= dws_h($cfg['sicibu_ingest_token']); ?>" aria-label="Token API Sinkron SICIBU">
          <button type="button" class="dws-btn sm" onclick="navigator.clipboard?.writeText(document.getElementById('sicibuTokBox').value); if(window.showAppToast) showAppToast('Token API SICIBU disalin.');">📋 Salin</button>
        </div>
        <form method="post" style="margin-top:10px;" onsubmit="return confirm('Buat ulang Token API Sinkron? File .bat yang lama harus diunduh ulang setelah ini.');">
          <input type="hidden" name="csrf_token" value="<?= dws_h($csrfToken); ?>">
          <input type="hidden" name="aksi" value="regen_token">
          <button type="submit" class="dws-btn amber sm">🔑 Buat Ulang Token API SICIBU</button>
        </form>
      </div>
    </section>
  </div>

  <!-- IMPOR JSON MANUAL (OPSIONAL) -->
  <section class="dws-card glass-card">
    <h2>📄 Impor JSON Output Web Service Dapodik (Alternatif Manual)</h2>
    <p class="dws-sub">Jika Operator menyimpan respons JSON dari Postman/browser (misalnya hasil <code>getPesertaDidik</code>, <code>getRombonganBelajar</code>, atau <code>getGtk</code>), unggah file <code>.json</code> atau tempel di sini.</p>
    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= dws_h($csrfToken); ?>">
      <input type="hidden" name="aksi" value="import_json">
      <div class="dws-fields">
        <div class="dws-field">
          <label for="dwsJenisJson">Jenis Endpoint JSON</label>
          <select id="dwsJenisJson" name="jenis_json" class="dws-fc fc">
            <option value="peserta_didik">Peserta Didik (getPesertaDidik)</option>
            <option value="rombel">Rombongan Belajar (getRombonganBelajar)</option>
            <option value="gtk">Guru &amp; PTK (getGtk / getPTK)</option>
            <option value="sekolah">Profil Sekolah (getSekolah)</option>
            <option value="bundle">Bundle Gabungan (sekolah + gtk + rombel + peserta_didik)</option>
          </select>
        </div>
        <div class="dws-field">
          <label for="dwsJsonFile">Upload File .JSON (Opsional)</label>
          <input id="dwsJsonFile" type="file" name="json_file" accept=".json,application/json" class="dws-fc fc" style="padding-top:8px;">
        </div>
        <div class="dws-field full">
          <label for="dwsJsonText">Atau Tempel Teks JSON di Sini</label>
          <textarea id="dwsJsonText" name="json_text" class="dws-ta" placeholder='{"rows": [{"nama": "...", "nisn": "...", ...}]}'></textarea>
        </div>
      </div>
      <div class="dws-actions">
        <button type="submit" class="dws-btn pri">📥 Proses &amp; Sinkronkan JSON</button>
      </div>
    </form>
  </section>

  <!-- LOG SINKRONISASI -->
  <section class="dws-card glass-card">
    <h2>📋 Riwayat Sinkronisasi Web Service</h2>
    <div class="dws-table-wrap">
      <table class="dws-table">
        <thead>
          <tr>
            <th>Waktu</th>
            <th>Mode</th>
            <th>Status</th>
            <th>Sekolah</th>
            <th>Guru</th>
            <th>Rombel</th>
            <th>Siswa</th>
            <th>Ringkasan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$logs): ?>
            <tr><td colspan="8" style="text-align:center;padding:24px;color:var(--play-muted);">Belum ada riwayat sinkronisasi Web Service Dapodik.</td></tr>
          <?php else: foreach ($logs as $lg): ?>
            <tr>
              <td><?= dws_h($lg['created_at']); ?></td>
              <td><code><?= dws_h($lg['mode']); ?></code></td>
              <td><span class="dws-badge <?= $lg['status'] === 'success' ? 'ok' : 'err'; ?>"><?= dws_h(strtoupper((string)$lg['status'])); ?></span></td>
              <td><?= (int)$lg['jml_sekolah']; ?></td>
              <td><?= (int)$lg['jml_guru']; ?></td>
              <td><?= (int)$lg['jml_rombel']; ?></td>
              <td><?= (int)$lg['jml_siswa']; ?></td>
              <td><?= dws_h($lg['pesan']); ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </section>

</div>
</main>
</body>
</html>
