<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator');
require_once __DIR__ . '/../../config/database.php';

if (is_file(__DIR__ . '/../../includes/ui_helper.php')) {
    require_once __DIR__ . '/../../includes/ui_helper.php';
}

$school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
    ? app_current_school($koneksi)
    : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01'];

$menu_aktif = 'bosp';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — BOSP & SPJ Sekolah';

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>
<main class="main-content">
  <div style="max-width:760px;margin:24px auto;background:var(--play-glass,#fff);border:1px solid var(--play-border,rgba(148,163,184,.3));border-radius:16px;padding:24px;box-shadow:var(--play-shadow,0 8px 24px rgba(15,35,70,.05))">
    <h1 style="margin:0 0 8px;font-size:22px;font-weight:800;color:var(--play-text,#0f172a)">🏦 BOSP &amp; SPJ Sekolah (Reset Bersih)</h1>
    <p style="margin:0;font-size:14px;line-height:1.6;color:var(--play-muted,#475569)">
      Modul BOSP lama dan modul pendukung sudah dibersihkan total. Halaman ini siap dibangun ulang dari nol dengan alur yang simpel untuk OPS.
    </p>
  </div>
</main>
</body>
</html>
