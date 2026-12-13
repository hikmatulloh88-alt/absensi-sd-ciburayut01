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
$openBridgeModal = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedCsrf)) {
        $pesan = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
        $tipe = 'error';
    } else {
        $aksi = (string)($_POST['aksi'] ?? '');

        /* Simpan perubahan form terlebih dahulu untuk simpan / tes / ambil data */
        if (in_array($aksi, ['save_config', 'test_direct', 'sync_direct'], true)) {
            dapodik_ws_save_config($koneksi, $schoolId, [
                'nama_koneksi'  => $_POST['nama_koneksi'] ?? $cfg['nama_koneksi'],
                'npsn'          => $_POST['npsn'] ?? $cfg['npsn'],
                'url_dapodik'   => $_POST['url_dapodik'] ?? $cfg['url_dapodik'],
                'dapodik_token' => $_POST['dapodik_token'] ?? $cfg['dapodik_token'],
            ]);
            $cfg = dapodik_ws_get_config($koneksi, $schoolId);
        }

        $needsLocalBridge = !dapodik_ws_server_is_local() && dapodik_ws_is_local_host_url((string)$cfg['url_dapodik']);

        if ($aksi === 'save_config') {
            $pesan = 'Pengaturan Web Service Dapodik berhasil disimpan.';
            $tipe = 'success';
        } elseif ($aksi === 'test_direct') {
            if ($needsLocalBridge) {
                $openBridgeModal = true;
            } else {
                $res = dapodik_ws_fetch_endpoint(
                    (string)$cfg['url_dapodik'],
                    'getSekolah',
                    (string)$cfg['npsn'],
                    (string)$cfg['dapodik_token']
                );
                if ($res['ok']) {
                    $namaDapo = $res['rows'] ? dapodik_ws_field($res['rows'][0], ['nama', 'nama_sekolah'], $cfg['npsn']) : '-';
                    $pesan = 'Koneksi Web Service Dapodik berhasil terhubung ke ' . $namaDapo . '.';
                    $tipe = 'success';
                } else {
                    $pesan = $res['error'];
                    $tipe = 'error';
                }
            }
        } elseif ($aksi === 'sync_direct') {
            if ($needsLocalBridge) {
                $openBridgeModal = true;
            } else {
                $baseUrl = (string)$cfg['url_dapodik'];
                $npsn = (string)$cfg['npsn'];
                $tok = (string)$cfg['dapodik_token'];
                $bundle = ['endpoint' => 'all', 'npsn' => $npsn];
                $errList = [];

                $rSek = dapodik_ws_fetch_endpoint($baseUrl, 'getSekolah', $npsn, $tok);
                if ($rSek['ok']) $bundle['sekolah'] = $rSek['rows'];
                else $errList[] = $rSek['error'];

                $rGtk = dapodik_ws_fetch_endpoint($baseUrl, 'getGtk', $npsn, $tok);
                if (!$rGtk['ok']) $rGtk = dapodik_ws_fetch_endpoint($baseUrl, 'getPTK', $npsn, $tok);
                if ($rGtk['ok']) $bundle['gtk'] = $rGtk['rows'];
                else $errList[] = $rGtk['error'];

                $rRm = dapodik_ws_fetch_endpoint($baseUrl, 'getRombonganBelajar', $npsn, $tok);
                if ($rRm['ok']) $bundle['rombel'] = $rRm['rows'];
                else $errList[] = $rRm['error'];

                $rSw = dapodik_ws_fetch_endpoint($baseUrl, 'getPesertaDidik', $npsn, $tok);
                if ($rSw['ok']) $bundle['peserta_didik'] = $rSw['rows'];
                else $errList[] = $rSw['error'];

                if (empty($bundle['sekolah']) && empty($bundle['gtk']) && empty($bundle['rombel']) && empty($bundle['peserta_didik'])) {
                    $msgErr = $errList ? $errList[0] : 'Gagal mengambil data dari Dapodik.';
                    dapodik_ws_record_log($koneksi, $schoolId, 'direct', 'all', 'error', [], $msgErr, $userId);
                    $pesan = $msgErr;
                    $tipe = 'error';
                } else {
                    $apply = dapodik_ws_apply_bundle($koneksi, $schoolId, $bundle, 'direct', $userId);
                    $pesan = 'Ambil data Dapodik selesai: ' . $apply['summary'];
                    $tipe = 'success';
                }
                $cfg = dapodik_ws_get_config($koneksi, $schoolId);
            }
        }
    }
}

$logs = dapodik_ws_recent_logs($koneksi, $schoolId, 6);
$isBridgeRequired = !dapodik_ws_server_is_local() && dapodik_ws_is_local_host_url((string)$cfg['url_dapodik']);

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<style>
.dws-wrap { max-width: 980px; margin: 0 auto; }
.dws-head {
  display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center;
  gap: 12px; margin-bottom: 16px;
}
.dws-head h1 { margin: 0 0 4px; font-size: 25px; font-weight: 800; color: var(--play-text); }
.dws-head p { margin: 0; font-size: 13.5px; color: var(--play-muted); }
.dws-status-pill {
  display: inline-flex; align-items: center; gap: 7px; padding: 7px 14px; border-radius: 999px;
  font-size: 12.5px; font-weight: 700; border: 1px solid var(--play-border);
  background: var(--play-glass); color: var(--play-text);
}
.dws-status-pill.ok { background: rgba(16,185,129,0.16); border-color: rgba(16,185,129,0.38); color: #047857; }
.dws-status-pill.err { background: rgba(244,63,94,0.16); border-color: rgba(244,63,94,0.38); color: #be123c; }
.dws-card { padding: 22px 24px; margin-bottom: 18px; min-width: 0; }
.dws-card h2 { margin: 0 0 6px; font-size: 17px; font-weight: 800; color: var(--play-text); }
.dws-sub { margin: 0 0 18px; font-size: 13px; color: var(--play-muted); }
.dws-form-row {
  display: grid; grid-template-columns: 160px 1fr; gap: 12px 16px; align-items: center;
}
.dws-lbl { font-size: 13px; font-weight: 700; color: var(--play-text); }
.dws-fc {
  width: 100%; height: 42px; padding: 0 13px; box-sizing: border-box; border-radius: 12px;
  border: 1.5px solid var(--play-border); background: var(--play-input-bg, rgba(255,255,255,0.88));
  color: var(--play-text); font-family: inherit; font-size: 13.5px;
}
.dws-token-row { display: flex; gap: 8px; align-items: center; }
.dws-token-row .dws-fc { flex: 1; min-width: 0; }
.dws-actions {
  display: flex; flex-wrap: wrap; gap: 10px; margin-top: 20px; padding-top: 16px;
  border-top: 1px solid var(--play-border);
}
.dws-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 7px;
  min-height: 42px; padding: 0 18px; border-radius: 999px; border: 1.5px solid var(--play-border);
  background: rgba(255,255,255,0.85); color: var(--play-text); font-family: inherit;
  font-size: 13.5px; font-weight: 700; cursor: pointer; text-decoration: none; box-sizing: border-box;
}
.dws-btn:hover { filter: brightness(1.04); transform: translateY(-1px); }
.dws-btn.pri { background: var(--play-cta); color: #fff !important; border-color: transparent; box-shadow: 0 8px 20px rgba(37,99,235,0.22); }
.dws-btn.emerald { background: linear-gradient(135deg, #10b981, #059669); color: #fff !important; border-color: transparent; box-shadow: 0 8px 20px rgba(16,185,129,0.22); }
.dws-btn.sm { min-height: 42px; padding: 0 14px; font-size: 13px; }
.dws-alert { padding: 13px 16px; border-radius: 14px; margin-bottom: 16px; font-size: 13.5px; font-weight: 600; line-height: 1.5; }
.dws-alert.success { background: rgba(16,185,129,0.16); border: 1px solid rgba(16,185,129,0.38); color: #065f46; }
.dws-alert.error { background: rgba(244,63,94,0.16); border: 1px solid rgba(244,63,94,0.38); color: #be123c; }
.dws-note {
  margin-top: 14px; padding: 12px 14px; border-radius: 12px; font-size: 12.5px; line-height: 1.55;
  background: var(--play-accent-soft, #eff6ff); color: var(--play-text);
  border: 1px solid var(--play-border);
}
.dws-table-wrap { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; border-radius: 14px; border: 1px solid var(--play-border); }
.dws-table { width: 100%; min-width: 580px; border-collapse: collapse; font-size: 13px; }
.dws-table th { text-align: left; padding: 10px 12px; font-size: 11.5px; font-weight: 800; text-transform: uppercase; color: var(--play-muted); background: var(--play-th-bg, rgba(148,163,184,0.14)); border-bottom: 1px solid var(--play-border); }
.dws-table td { padding: 10px 12px; border-bottom: 1px solid var(--play-border); color: var(--play-text); }
.dws-modal { display: none; position: fixed; inset: 0; z-index: 1400; background: rgba(6,13,26,0.72); backdrop-filter: blur(6px); align-items: center; justify-content: center; padding: 14px; }
.dws-modal.open { display: flex; }
.dws-modal-card { width: min(500px, 100%); padding: 22px; border-radius: 20px; background: var(--play-glass-strong, #fff); border: 1.5px solid var(--play-border); box-shadow: 0 24px 60px rgba(2,6,23,0.45); color: var(--play-text); }
.dws-modal-card h3 { margin: 0 0 8px; font-size: 18px; font-weight: 800; }
.dws-modal-card ol { margin: 12px 0 18px; padding-left: 20px; font-size: 13.5px; line-height: 1.7; }
html[data-theme="cyber"] .dws-fc, html[data-ui-theme="cyber"] .dws-fc,
html[data-theme="neon"] .dws-fc, html[data-ui-theme="neon"] .dws-fc { background: #0F1E36; color: #F8FAFC; border-color: rgba(0,229,255,0.34); }
html[data-theme="cyber"] .dws-btn:not(.pri):not(.emerald), html[data-ui-theme="cyber"] .dws-btn:not(.pri):not(.emerald),
html[data-theme="neon"] .dws-btn:not(.pri):not(.emerald), html[data-ui-theme="neon"] .dws-btn:not(.pri):not(.emerald) { background: #0F1E36; color: #F8FAFC; border-color: rgba(0,229,255,0.34); }
html[data-theme="cyber"] .dws-status-pill.ok, html[data-theme="neon"] .dws-status-pill.ok,
html[data-theme="cyber"] .dws-alert.success, html[data-theme="neon"] .dws-alert.success { color: #6ee7b7; }
html[data-theme="cyber"] .dws-status-pill.err, html[data-theme="neon"] .dws-status-pill.err,
html[data-theme="cyber"] .dws-alert.error, html[data-theme="neon"] .dws-alert.error { color: #fda4af; }
html[data-theme="cyber"] .dws-modal-card, html[data-ui-theme="cyber"] .dws-modal-card,
html[data-theme="neon"] .dws-modal-card, html[data-ui-theme="neon"] .dws-modal-card { background: rgba(15,28,48,0.97); border-color: rgba(0,229,255,0.42); color: #F8FAFC; }
@media (max-width: 680px) {
  .dws-form-row { grid-template-columns: 1fr; gap: 6px; }
  .dws-lbl { margin-top: 6px; }
  .dws-actions .dws-btn { width: 100%; }
}
</style>

<main class="main-content">
<div class="dws-wrap">

  <div class="dws-head">
    <div>
      <h1>🔗 Web Service Dapodik</h1>
      <p>Pengaturan sambungan Dapodik sekolah untuk menarik data Sekolah, Guru, Kelas, dan Siswa secara otomatis.</p>
    </div>
    <?php if (!empty($cfg['last_sync_at'])): ?>
      <span class="dws-status-pill <?= ($cfg['last_sync_status'] ?? '') === 'success' ? 'ok' : 'err'; ?>">
        <?= ($cfg['last_sync_status'] ?? '') === 'success' ? '✅ Terakhir Sinkron: ' : '⚠️ Gagal: '; ?>
        <?= dws_h(date('d M Y H:i', strtotime((string)$cfg['last_sync_at']))); ?>
      </span>
    <?php else: ?>
      <span class="dws-status-pill">ℹ️ Belum pernah ambil data Dapodik</span>
    <?php endif; ?>
  </div>

  <?php if ($pesan !== ''): ?>
    <div class="dws-alert <?= $tipe === 'error' ? 'error' : 'success'; ?>"><?= dws_h($pesan); ?></div>
  <?php endif; ?>

  <!-- FORM SETTING ALA E-RAPOR KEMENDIKBUD -->
  <section class="dws-card glass-card">
    <h2>⚙️ Pengaturan Sambungan Dapodik</h2>
    <p class="dws-sub">Salin <strong>Token / Key</strong> dari aplikasi Dapodik menu <strong>Pengaturan → Web Service</strong>, lalu tempel di bawah ini.</p>

    <form method="post" id="dwsMainForm">
      <input type="hidden" name="csrf_token" value="<?= dws_h($csrfToken); ?>">
      <input type="hidden" name="aksi" id="dwsAksi" value="save_config">

      <div class="dws-form-row">
        <label class="dws-lbl" for="dwsNama">Nama Aplikasi</label>
        <input id="dwsNama" class="dws-fc fc" type="text" name="nama_koneksi" value="<?= dws_h($cfg['nama_koneksi']); ?>" placeholder="SICIBU" required>

        <label class="dws-lbl" for="dwsNpsn">NPSN</label>
        <input id="dwsNpsn" class="dws-fc fc" type="text" name="npsn" value="<?= dws_h($cfg['npsn']); ?>" placeholder="20201005" required>

        <label class="dws-lbl" for="dwsUrl">IP / URL Dapodik</label>
        <input id="dwsUrl" class="dws-fc fc" type="text" name="url_dapodik" value="<?= dws_h($cfg['url_dapodik']); ?>" placeholder="http://localhost:5774" required>

        <label class="dws-lbl" for="dwsToken">Key / Token Dapodik</label>
        <div class="dws-token-row">
          <input id="dwsToken" class="dws-fc fc" type="password" name="dapodik_token" value="<?= dws_h($cfg['dapodik_token']); ?>" placeholder="Tempel Key / Token dari Dapodik">
          <button type="button" class="dws-btn sm" onclick="const i=document.getElementById('dwsToken');i.type=i.type==='password'?'text':'password'" title="Lihat / Sembunyikan Token">👁️</button>
        </div>
      </div>

      <div class="dws-actions">
        <button type="submit" class="dws-btn pri" onclick="document.getElementById('dwsAksi').value='save_config'">💾 Simpan</button>
        <button type="submit" class="dws-btn" onclick="document.getElementById('dwsAksi').value='test_direct'">🔌 Tes Koneksi</button>
        <button type="submit" class="dws-btn emerald" onclick="document.getElementById('dwsAksi').value='sync_direct'">🔄 Ambil Data Dapodik</button>
      </div>
    </form>

    <?php if ($isBridgeRequired): ?>
      <div class="dws-note">
        💡 Karena Dapodik ada di laptop ini (<code><?= dws_h($cfg['url_dapodik']); ?></code>) sedangkan web SICIBU dibuka lewat internet, saat Anda klik <strong>Tes Koneksi</strong> atau <strong>Ambil Data Dapodik</strong>, cukup jalankan file sinkron sekali klik di laptop yang sedang membuka Dapodik.
      </div>
    <?php endif; ?>
  </section>

  <!-- RIWAYAT SINKRONISASI RINGKAS -->
  <section class="dws-card glass-card">
    <h2>📋 Riwayat Ambil Data Dapodik</h2>
    <div class="dws-table-wrap">
      <table class="dws-table">
        <thead>
          <tr>
            <th>Waktu</th>
            <th>Status</th>
            <th>Sekolah</th>
            <th>Guru</th>
            <th>Kelas</th>
            <th>Siswa</th>
            <th>Keterangan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$logs): ?>
            <tr><td colspan="7" style="text-align:center;padding:20px;color:var(--play-muted);">Belum ada riwayat pengambilan data.</td></tr>
          <?php else: foreach ($logs as $lg): ?>
            <tr>
              <td><?= dws_h(date('d/m/Y H:i', strtotime((string)$lg['created_at']))); ?></td>
              <td><?= $lg['status'] === 'success' ? '✅ Berhasil' : '⚠️ Gagal'; ?></td>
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

<!-- POPUP PANDUAN RINGKAS SINKRON LAPTOP DAPODIK -->
<div class="dws-modal <?= $openBridgeModal ? 'open' : ''; ?>" id="dwsBridgeModal" role="dialog" aria-modal="true" aria-labelledby="dwsModalTitle">
  <div class="dws-modal-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
      <h3 id="dwsModalTitle">💻 Jalankan Sinkron di Laptop Dapodik</h3>
      <button type="button" class="dws-btn sm" style="min-height:34px;padding:0 11px;" onclick="document.getElementById('dwsBridgeModal').classList.remove('open')">✕</button>
    </div>
    <p style="margin:6px 0 0;font-size:13px;color:var(--play-muted);line-height:1.5;">
      Data <strong>NPSN &amp; Token</strong> sudah tersimpan. Karena Aplikasi Dapodik berjalan di laptop ini (<code><?= dws_h($cfg['url_dapodik']); ?></code>), lakukan 2 langkah simpel ini:
    </p>
    <ol>
      <li>Klik tombol hijau di bawah untuk mengunduh file <strong>Sinkron Dapodik SICIBU</strong> (cukup unduh 1x saja).</li>
      <li>Buka / klik 2x file tersebut selagi <strong>Aplikasi Dapodik</strong> terbuka, lalu refresh halaman ini.</li>
    </ol>
    <div style="display:flex;flex-wrap:wrap;gap:10px;">
      <a href="download_connector.php" class="dws-btn emerald" style="flex:1 1 auto" data-no-lock>⬇️ Download &amp; Jalankan Sinkron</a>
      <button type="button" class="dws-btn" onclick="window.location.href='index.php'">🔄 Muat Ulang</button>
    </div>
  </div>
</div>

</body>
</html>
