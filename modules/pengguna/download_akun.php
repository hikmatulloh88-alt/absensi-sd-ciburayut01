<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin');
require_once __DIR__ . '/../../config/database.php';
if (is_file(__DIR__ . '/../../includes/ui_helper.php')) {
    require_once __DIR__ . '/../../includes/ui_helper.php';
}
require_once __DIR__ . '/_helper.php';

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN Ciburayut 01'];
$menu_aktif = 'pengguna';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Download Akun Pengguna';

function h($v)
{
    return pengguna_h($v);
}

$bundle = pengguna_load_accounts($koneksi, $school_id);

if (($_GET['download'] ?? '') === 'csv') {
    $dlType = (string)($_GET['type'] ?? 'guru');
    $dlKelas = max(0, (int)($_GET['id_kelas'] ?? 0));
    pengguna_stream_csv($bundle, $dlType, $dlKelas);
}

$guru_count  = count($bundle['guru']);
$siswa_count = count($bundle['siswa']);
$staff_count = count($bundle['staff']);
$all_count   = count($bundle['all']);
$kelas_list  = $bundle['kelas'];

$ds_guru_json  = json_encode(pengguna_build_export_dataset($bundle, 'guru', 0));
$ds_siswa_json = json_encode(pengguna_build_export_dataset($bundle, 'siswa', 0));
$ds_staff_json = json_encode(pengguna_build_export_dataset($bundle, 'staff', 0));
$ds_all_json   = json_encode(pengguna_build_export_dataset($bundle, 'all', 0));

$siswa_rows_by_kelas = [];
foreach ($kelas_list as $k) {
    $kid = (int)$k['id_kelas'];
    $siswa_rows_by_kelas[(string)$kid] = pengguna_build_export_dataset($bundle, 'siswa', $kid);
}
$ds_siswa_per_kelas_json = json_encode($siswa_rows_by_kelas);

include __DIR__ . '/../../includes/header.php';
include __DIR__ . '/../../includes/sidebar.php';
?>
<style>
.dl-wrap { max-width: 1180px; margin: 0 auto; }
.dl-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap; margin-bottom: 18px; }
.dl-head h1 { margin: 0; font-size: 26px; font-weight: 800; color: var(--play-text, #17233c); }
.dl-sub { margin: 6px 0 0; font-size: 13.5px; color: var(--play-muted, #475569); line-height: 1.5; }
.dl-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin-bottom: 18px; }
.dl-card { background: var(--play-glass, #fff); border: 1px solid var(--play-border, rgba(148,163,184,0.28)); border-radius: 18px; padding: 20px; box-shadow: var(--play-shadow, 0 8px 25px rgba(15,35,70,.07)); display: flex; flex-direction: column; justify-content: space-between; gap: 14px; min-width: 0; }
.dl-card h2 { margin: 0 0 6px; font-size: 18px; font-weight: 800; color: var(--play-text, #17233c); }
.dl-count { display: inline-flex; align-items: center; gap: 6px; padding: 4px 11px; border-radius: 999px; font-size: 12px; font-weight: 800; background: var(--play-accent-soft, #dbeafe); color: var(--play-accent, #2563eb); margin-bottom: 10px; }
.dl-desc { margin: 0; font-size: 13px; color: var(--play-muted, #475569); line-height: 1.5; }
.dl-select { width: 100%; height: 40px; border: 1px solid var(--play-row-border, #dbe4ef); border-radius: 10px; padding: 0 11px; background: var(--play-input-bg, #fff); color: var(--play-text, #1e293b); font-size: 13px; margin-top: 10px; box-sizing: border-box; }
.dl-actions { display: flex; flex-direction: column; gap: 8px; }
.dl-row-btn { display: flex; gap: 8px; flex-wrap: wrap; }
.dl-btn { flex: 1 1 auto; border: 0; border-radius: 999px; height: 40px; padding: 0 14px; font-weight: 700; font-size: 13px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; gap: 6px; white-space: nowrap; }
.dl-btn.xlsx { background: linear-gradient(135deg, #10b981, #059669); color: #fff; }
.dl-btn.csv { background: linear-gradient(135deg, #0ea5e9, #0284c7); color: #fff; }
.dl-btn.muted { background: rgba(148,163,184,0.18); color: var(--play-text, #334155); border: 1px solid var(--play-row-border, #dbe4ef); }
.dl-note { background: var(--play-accent-soft, #eef6ff); border: 1px solid var(--play-border, #d8e8fb); color: var(--play-text, #1e293b); border-radius: 14px; padding: 13px 16px; font-size: 13px; line-height: 1.55; margin-bottom: 18px; }
.dl-preview-card { background: var(--play-glass, #fff); border: 1px solid var(--play-border, rgba(148,163,184,0.28)); border-radius: 18px; padding: 20px; box-shadow: var(--play-shadow, 0 8px 25px rgba(15,35,70,.07)); }
.dl-table-wrap { overflow-x: auto; border: 1px solid var(--play-row-border, #e1e7ef); border-radius: 12px; margin-top: 12px; }
.dl-table { width: 100%; border-collapse: collapse; font-size: 12.5px; }
.dl-table th, .dl-table td { border-bottom: 1px solid var(--play-row-border, #e1e7ef); border-right: 1px solid var(--play-row-border, rgba(148,163,184,0.16)); padding: 8px 10px; text-align: left; color: var(--play-text, #1e293b); }
.dl-table th { background: var(--play-th-bg, #f7f9fc); color: var(--play-text, #475569); text-transform: uppercase; font-size: 11px; white-space: nowrap; }
@media (max-width: 960px) { .dl-grid { grid-template-columns: 1fr; } }
@media print {
  @page { size: A4 portrait; margin: 12mm; }
  html, body { background: #fff !important; color: #000 !important; margin: 0 !important; padding: 0 !important; }
  .sidebar, .mobile-menu-toggle, .sidebar-overlay, .playful-orbs, .page-nav-bar, .top-right-tools, .app-toast-wrap, .no-print { display: none !important; }
  .main-content { margin: 0 !important; padding: 0 !important; background: #fff !important; }
  .dl-wrap { max-width: none !important; }
  .dl-preview-card { box-shadow: none !important; border: 0 !important; padding: 0 !important; background: #fff !important; }
  .dl-table-wrap { overflow: visible !important; border: 0 !important; }
  .dl-table th, .dl-table td { border: 1px solid #000 !important; color: #000 !important; background: #fff !important; padding: 5px 7px !important; font-size: 9pt !important; }
  .dl-table th { background: #f1f5f9 !important; }
}
</style>

<main class="main-content">
<div class="dl-wrap">
    <div class="dl-head no-print">
        <div>
            <h1>📥 Menu Download Akun</h1>
            <p class="dl-sub">Unduh daftar akun <strong>Guru</strong> dan <strong>Siswa</strong> secara terpisah dalam format Excel (<code>.xlsx</code>), CSV, atau Cetak.</p>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="dl-btn muted" href="index.php?tab=guru">👥 Kelola Pengguna</a>
            <button type="button" class="dl-btn xlsx" id="btnDlAllXlsx">📦 Download Semua Gabungan (<?= $all_count ?>)</button>
        </div>
    </div>

    <div class="dl-note no-print">
        ℹ️ <strong>Catatan Password:</strong> Demi keamanan, password di database disimpan terenkripsi. File unduhan mencantumkan <strong>Username</strong> masing-masing beserta keterangan <strong>Password Default</strong> (<code>guru123456</code> untuk Guru, <code>siswa123456</code> untuk Siswa) bagi akun yang belum mengganti password.
    </div>

    <div class="dl-grid no-print">
        <!-- Card Guru -->
        <div class="dl-card">
            <div>
                <span class="dl-count">🧑‍🏫 <?= $guru_count ?> Akun Guru</span>
                <h2>Akun Guru</h2>
                <p class="dl-desc">Berisi Username (<code>@cbr.id</code>), Nama Guru, NIP, Jabatan, Status, dan Password Default.</p>
            </div>
            <div class="dl-actions">
                <div class="dl-row-btn">
                    <button type="button" class="dl-btn xlsx" id="btnDlGuruXlsx">📥 Excel (.xlsx)</button>
                    <a class="dl-btn csv" href="?download=csv&amp;type=guru">📄 CSV</a>
                </div>
                <div class="dl-row-btn">
                    <button type="button" class="dl-btn muted" data-preview-type="guru">👁️ Pratinjau / Cetak</button>
                    <a class="dl-btn muted" href="index.php?tab=guru">✏️ Kelola</a>
                </div>
            </div>
        </div>

        <!-- Card Siswa -->
        <div class="dl-card">
            <div>
                <span class="dl-count">🎓 <?= $siswa_count ?> Akun Siswa</span>
                <h2>Akun Siswa</h2>
                <p class="dl-desc">Berisi Username (<code>@cbr.siswa.id</code>), Nama Siswa, Kelas, NIS, NISN, Status, dan Password Default.</p>
                <select id="dlSiswaKelasSelect" class="dl-select" aria-label="Pilih Kelas Siswa untuk Diunduh">
                    <option value="0">Semua Kelas (<?= $siswa_count ?> siswa)</option>
                    <?php foreach ($kelas_list as $k): ?>
                        <option value="<?= (int)$k['id_kelas'] ?>">
                            <?= h($k['label']) ?> (<?= (int)$k['akun_count'] ?> siswa)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="dl-actions">
                <div class="dl-row-btn">
                    <button type="button" class="dl-btn xlsx" id="btnDlSiswaXlsx">📥 Excel (.xlsx)</button>
                    <a class="dl-btn csv" id="btnDlSiswaCsv" href="?download=csv&amp;type=siswa">📄 CSV</a>
                </div>
                <div class="dl-row-btn">
                    <button type="button" class="dl-btn muted" data-preview-type="siswa">👁️ Pratinjau / Cetak</button>
                    <a class="dl-btn muted" href="index.php?tab=siswa">✏️ Kelola</a>
                </div>
            </div>
        </div>

        <!-- Card Staff -->
        <div class="dl-card">
            <div>
                <span class="dl-count">🛡️ <?= $staff_count ?> Admin &amp; Operator</span>
                <h2>Admin &amp; Operator</h2>
                <p class="dl-desc">Berisi daftar Username, Nama Pengguna, Role (Admin / Operator), dan Status aktif.</p>
            </div>
            <div class="dl-actions">
                <div class="dl-row-btn">
                    <button type="button" class="dl-btn xlsx" id="btnDlStaffXlsx">📥 Excel (.xlsx)</button>
                    <a class="dl-btn csv" href="?download=csv&amp;type=staff">📄 CSV</a>
                </div>
                <div class="dl-row-btn">
                    <button type="button" class="dl-btn muted" data-preview-type="staff">👁️ Pratinjau / Cetak</button>
                    <a class="dl-btn muted" href="index.php?tab=staff">✏️ Kelola</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Pratinjau & Cetak In-Page -->
    <div class="dl-preview-card" id="dlPreviewCard">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
            <div>
                <h2 style="margin:0;font-size:18px;font-weight:800" id="dlPreviewTitle">Daftar Akun Guru SICIBU</h2>
                <div style="font-size:12.5px;color:var(--play-muted,#475569);margin-top:2px" id="dlPreviewSub">Menampilkan <?= $guru_count ?> baris data siap unduh / cetak.</div>
            </div>
            <button type="button" class="dl-btn muted no-print" style="flex:0 0 auto" onclick="window.print()">🖨️ Cetak Daftar Ini</button>
        </div>
        <div class="dl-table-wrap">
            <table class="dl-table" id="dlPreviewTable">
                <thead></thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
</main>

<script src="/absensi_sd/assets/js/xlsx.full.min.js"></script>
<script>
(function () {
    const DS_GURU  = <?= $ds_guru_json ?: 'null' ?>;
    const DS_SISWA = <?= $ds_siswa_json ?: 'null' ?>;
    const DS_STAFF = <?= $ds_staff_json ?: 'null' ?>;
    const DS_ALL   = <?= $ds_all_json ?: 'null' ?>;
    const DS_SISWA_KELAS = <?= $ds_siswa_per_kelas_json ?: '{}' ?>;

    const kelasSel = document.getElementById('dlSiswaKelasSelect');
    const siswaCsv = document.getElementById('btnDlSiswaCsv');
    const prevTitle = document.getElementById('dlPreviewTitle');
    const prevSub   = document.getElementById('dlPreviewSub');
    const prevTbl   = document.getElementById('dlPreviewTable');

    function getSiswaDataset() {
        const kid = kelasSel ? String(kelasSel.value || '0') : '0';
        if (kid !== '0' && DS_SISWA_KELAS[kid]) return DS_SISWA_KELAS[kid];
        return DS_SISWA;
    }

    function syncSiswaCsv() {
        if (!siswaCsv) return;
        const kid = kelasSel ? parseInt(kelasSel.value || '0', 10) : 0;
        siswaCsv.setAttribute('href', '?download=csv&type=siswa' + (kid > 0 ? '&id_kelas=' + kid : ''));
    }

    function downloadXlsx(ds) {
        if (!ds || !ds.rows || !ds.rows.length) {
            if (window.showAppToast) window.showAppToast('Belum ada data akun pada kategori ini.', 'error');
            return;
        }
        if (typeof XLSX === 'undefined') {
            alert('Library Excel belum termuat. Gunakan tombol CSV.');
            return;
        }
        const aoa = [ds.headers].concat(ds.rows.map(function (r) {
            return r.map(function (c, i) { return i === 0 ? Number(c) : String(c ?? ''); });
        }));
        const ws = XLSX.utils.aoa_to_sheet(aoa);
        ws['!cols'] = ds.headers.map(function (hTitle, cIdx) {
            let maxLen = String(hTitle || '').length;
            ds.rows.forEach(function (r) {
                const len = String(r[cIdx] ?? '').length;
                if (len > maxLen) maxLen = len;
            });
            return { wch: Math.min(42, Math.max(8, maxLen + 3)) };
        });
        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, 'Daftar Akun');
        XLSX.writeFile(wb, ds.filename + '.xlsx');
        if (window.showAppToast) window.showAppToast('File ' + ds.filename + '.xlsx berhasil diunduh.', 'success');
    }

    function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function renderPreview(ds) {
        if (!ds || !prevTbl) return;
        if (prevTitle) prevTitle.textContent = ds.title || 'Daftar Akun';
        if (prevSub) prevSub.textContent = 'Menampilkan ' + (ds.rows ? ds.rows.length : 0) + ' baris data siap unduh / cetak.';
        const thead = prevTbl.querySelector('thead');
        const tbody = prevTbl.querySelector('tbody');
        if (thead) {
            thead.innerHTML = '<tr>' + ds.headers.map(function (col) { return '<th>' + esc(col) + '</th>'; }).join('') + '</tr>';
        }
        if (tbody) {
            if (!ds.rows || !ds.rows.length) {
                tbody.innerHTML = '<tr><td colspan="' + ds.headers.length + '" style="text-align:center;padding:24px;opacity:0.75">Tidak ada data akun pada pilihan ini.</td></tr>';
            } else {
                tbody.innerHTML = ds.rows.map(function (r) {
                    return '<tr>' + r.map(function (c, idx) {
                        return '<td>' + (idx === 1 ? '<strong>' + esc(c) + '</strong>' : esc(c)) + '</td>';
                    }).join('') + '</tr>';
                }).join('');
            }
        }
    }

    if (kelasSel) {
        kelasSel.addEventListener('change', function () {
            syncSiswaCsv();
            if (prevTitle && prevTitle.textContent.indexOf('Siswa') !== -1) {
                renderPreview(getSiswaDataset());
            }
        });
    }

    document.getElementById('btnDlGuruXlsx')?.addEventListener('click', function () { downloadXlsx(DS_GURU); });
    document.getElementById('btnDlSiswaXlsx')?.addEventListener('click', function () { downloadXlsx(getSiswaDataset()); });
    document.getElementById('btnDlStaffXlsx')?.addEventListener('click', function () { downloadXlsx(DS_STAFF); });
    document.getElementById('btnDlAllXlsx')?.addEventListener('click', function () { downloadXlsx(DS_ALL); });

    document.querySelectorAll('[data-preview-type]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const t = btn.getAttribute('data-preview-type');
            const ds = t === 'siswa' ? getSiswaDataset() : (t === 'staff' ? DS_STAFF : DS_GURU);
            renderPreview(ds);
            document.getElementById('dlPreviewCard')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    syncSiswaCsv();
    renderPreview(DS_GURU);
})();
</script>
</body>
</html>
