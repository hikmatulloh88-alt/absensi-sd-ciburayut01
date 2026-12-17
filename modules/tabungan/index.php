<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/tabungan.php";
require_once "../../config/guru_access.php";
if (is_file(__DIR__ . '/../../includes/ui_helper.php')) {
    require_once __DIR__ . '/../../includes/ui_helper.php';
}

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school')
    ? app_current_school($koneksi)
    : ['nama_sekolah' => 'SDN Ciburayut 01', 'nama_aplikasi' => 'SICIBU'];
$nama_sekolah = trim((string)($school_ctx['nama_sekolah'] ?? 'SDN Ciburayut 01')) ?: 'SDN Ciburayut 01';
$qr_prefix = trim((string)preg_replace('/[^A-Z0-9]+/', '-', strtoupper($nama_sekolah)), '-') ?: 'SDN-CIBURAYUT-01';

tabungan_bootstrap($koneksi);
$csrf_token = tabungan_csrf_token();
$user = user_login();
$user_role = strtolower(trim((string)($user['role'] ?? '')));
$user_id = (int)($user['id'] ?? 0);
$user_nama = trim((string)($user['nama'] ?? $user['username'] ?? 'Petugas')) ?: 'Petugas';

function tab_h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function tab_json_exit(bool $ok, string $message, array $extra = []): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['ok' => $ok, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

function tab_format_riwayat_items(array $rows): array {
    $out = [];
    foreach ($rows as $r) {
        $out[] = [
            'id_transaksi' => (int)($r['id_transaksi'] ?? 0),
            'id_siswa' => (int)($r['id_siswa'] ?? 0),
            'nama_siswa' => (string)($r['nama_siswa'] ?? ''),
            'nama_kelas' => (string)($r['nama_kelas'] ?? '-'),
            'jenis' => (string)($r['jenis'] ?? 'setor'),
            'nominal' => (int)($r['nominal'] ?? 0),
            'nominal_fmt' => tabungan_format_rupiah((int)($r['nominal'] ?? 0)),
            'keterangan' => (string)($r['keterangan'] ?? ''),
            'metode' => (string)($r['metode'] ?? 'scan_qr'),
            'tanggal' => (string)($r['tanggal'] ?? ''),
            'waktu' => substr((string)($r['waktu'] ?? ''), 0, 5),
            'petugas_id' => (int)($r['petugas_id'] ?? 0),
            'petugas_nama' => (string)($r['petugas_nama'] ?? ''),
        ];
    }
    return $out;
}

function tab_build_siswa_payload(mysqli $db, int $school_id, array $siswa): array {
    $sid = (int)$siswa['id_siswa'];
    $ringkasan = tabungan_ringkasan_siswa($db, $school_id, $sid);
    $riwayat = tabungan_riwayat_siswa($db, $school_id, $sid, ['limit' => 5]);
    $foto_raw = trim((string)($siswa['foto_siswa'] ?? ''));
    $foto_url = $foto_raw !== '' ? '/' . ltrim('absensi_sd/' . ltrim($foto_raw, '/'), '/') : '';
    return [
        'id_siswa' => $sid,
        'nama_siswa' => (string)($siswa['nama_siswa'] ?? ''),
        'nis' => (string)($siswa['nis'] ?? ''),
        'nisn' => (string)($siswa['nisn'] ?? ''),
        'nama_kelas' => (string)($siswa['nama_kelas'] ?? 'Belum ada kelas'),
        'foto_url' => $foto_url,
        'saldo' => (int)$ringkasan['saldo'],
        'saldo_fmt' => tabungan_format_rupiah((int)$ringkasan['saldo']),
        'total_setor' => (int)$ringkasan['total_setor'],
        'total_setor_fmt' => tabungan_format_rupiah((int)$ringkasan['total_setor']),
        'total_tarik' => (int)$ringkasan['total_tarik'],
        'total_tarik_fmt' => tabungan_format_rupiah((int)$ringkasan['total_tarik']),
        'jumlah_transaksi' => (int)$ringkasan['jumlah_transaksi'],
        'riwayat' => tab_format_riwayat_items($riwayat),
    ];
}

function tab_stats_payload(mysqli $db, int $school_id): array {
    $st = tabungan_rekap_harian_stats($db, $school_id, date('Y-m-d'));
    return [
        'tanggal' => $st['tanggal'],
        'setor_hari_ini' => $st['setor_hari_ini'],
        'setor_hari_ini_fmt' => tabungan_format_rupiah($st['setor_hari_ini']),
        'tarik_hari_ini' => $st['tarik_hari_ini'],
        'tarik_hari_ini_fmt' => tabungan_format_rupiah($st['tarik_hari_ini']),
        'transaksi_hari_ini' => $st['transaksi_hari_ini'],
        'total_saldo_sekolah' => $st['total_saldo_sekolah'],
        'total_saldo_sekolah_fmt' => tabungan_format_rupiah($st['total_saldo_sekolah']),
        'jumlah_penabung' => $st['jumlah_penabung'],
    ];
}

/* Handle AJAX POST requests */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi'])) {
    $aksi = (string)($_POST['aksi'] ?? '');
    $posted_nonce = (string)($_POST['tabungan_nonce'] ?? '');
    if (!tabungan_verify_csrf($posted_nonce)) {
        tab_json_exit(false, 'Sesi keamanan kedaluwarsa. Muat ulang halaman lalu coba lagi.');
    }

    if ($aksi === 'scan_lookup') {
        $kode = trim((string)($_POST['kode'] ?? ''));
        $id_siswa_req = (int)($_POST['id_siswa'] ?? 0);
        if ($id_siswa_req > 0) {
            $siswa = tabungan_get_siswa_by_id($koneksi, $school_id, $id_siswa_req);
            if (!$siswa) {
                tab_json_exit(false, 'Siswa tidak ditemukan.');
            }
            if (strcasecmp((string)($siswa['status_siswa'] ?? ''), 'Aktif') !== 0) {
                tab_json_exit(false, 'Siswa tidak berstatus Aktif.');
            }
        } else {
            $res = tabungan_resolve_siswa_qr($koneksi, $school_id, $kode, $nama_sekolah);
            if (empty($res['ok']) || empty($res['siswa'])) {
                tab_json_exit(false, (string)($res['message'] ?? 'QR tidak dikenali.'));
            }
            $siswa = $res['siswa'];
        }
        tab_json_exit(true, 'Data siswa ditemukan.', [
            'siswa' => tab_build_siswa_payload($koneksi, $school_id, $siswa),
        ]);
    }

    if ($aksi === 'scan_catat' || $aksi === 'manual_catat') {
        $id_siswa_req = (int)($_POST['id_siswa'] ?? 0);
        $kode = trim((string)($_POST['kode'] ?? ''));
        $metode = ($aksi === 'manual_catat') ? 'manual' : 'scan_qr';
        $siswa = null;

        if ($id_siswa_req > 0) {
            $siswa = tabungan_get_siswa_by_id($koneksi, $school_id, $id_siswa_req);
            if (!$siswa) {
                tab_json_exit(false, 'Siswa tidak ditemukan.');
            }
        } elseif ($kode !== '') {
            $res = tabungan_resolve_siswa_qr($koneksi, $school_id, $kode, $nama_sekolah);
            if (empty($res['ok']) || empty($res['siswa'])) {
                tab_json_exit(false, (string)($res['message'] ?? 'QR siswa tidak dikenali.'));
            }
            $siswa = $res['siswa'];
        } else {
            tab_json_exit(false, 'Scan QR kartu siswa atau pilih nama siswa terlebih dahulu.');
        }

        $jenis = strtolower(trim((string)($_POST['jenis'] ?? 'setor')));
        $nominal_raw = $_POST['nominal'] ?? '';
        $keterangan = trim((string)($_POST['keterangan'] ?? ''));
        $tanggal_input = trim((string)($_POST['tanggal'] ?? date('Y-m-d')));
        $tanggal = (in_array($user_role, ['admin', 'operator'], true) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_input))
            ? $tanggal_input
            : date('Y-m-d');

        $catat = tabungan_catat_transaksi($koneksi, $school_id, [
            'id_siswa' => (int)$siswa['id_siswa'],
            'jenis' => $jenis,
            'nominal' => $nominal_raw,
            'keterangan' => $keterangan,
            'metode' => $metode,
            'tanggal' => $tanggal,
            'petugas_id' => $user_id,
            'petugas_nama' => $user_nama,
        ]);

        if (empty($catat['ok'])) {
            tab_json_exit(false, (string)($catat['message'] ?? 'Gagal mencatat transaksi.'), [
                'siswa' => tab_build_siswa_payload($koneksi, $school_id, $siswa),
            ]);
        }

        $harian = tabungan_riwayat_harian($koneksi, $school_id, date('Y-m-d'), 0, 15);
        tab_json_exit(true, (string)$catat['message'], [
            'transaksi' => $catat['data'],
            'siswa' => tab_build_siswa_payload($koneksi, $school_id, $siswa),
            'stats' => tab_stats_payload($koneksi, $school_id),
            'harian' => tab_format_riwayat_items($harian),
        ]);
    }

    if ($aksi === 'hapus_transaksi') {
        $id_tx = (int)($_POST['id_transaksi'] ?? 0);
        $del = tabungan_hapus_transaksi($koneksi, $school_id, $id_tx, [
            'id' => $user_id,
            'role' => $user_role,
        ]);
        if (empty($del['ok'])) {
            tab_json_exit(false, (string)($del['message'] ?? 'Gagal menghapus transaksi.'));
        }
        $harian = tabungan_riwayat_harian($koneksi, $school_id, date('Y-m-d'), 0, 15);
        tab_json_exit(true, (string)$del['message'], [
            'stats' => tab_stats_payload($koneksi, $school_id),
            'harian' => tab_format_riwayat_items($harian),
        ]);
    }

    tab_json_exit(false, 'Aksi tidak dikenali.');
}

/* Filter tab & daftar kelas/siswa */
$tab_aktif = strtolower(trim((string)($_GET['tab'] ?? 'kasir')));
if (!in_array($tab_aktif, ['kasir', 'rekap', 'riwayat'], true)) {
    $tab_aktif = 'kasir';
}

$daftar_kelas = [];
try {
    $qk = mysqli_query($koneksi, "SELECT id_kelas, nama_kelas, tingkat FROM kelas WHERE school_id = $school_id ORDER BY COALESCE(tingkat, 99) ASC, nama_kelas ASC");
    if ($qk) {
        while ($rk = mysqli_fetch_assoc($qk)) {
            $daftar_kelas[] = $rk;
        }
    }
} catch (Throwable $e) {
    $daftar_kelas = [];
}

$guru_kelas_default = 0;
if (function_exists('guru_access_aktif') && guru_access_aktif() && function_exists('guru_kelas_ids')) {
    $gk = guru_kelas_ids($koneksi);
    if (!empty($gk)) {
        $guru_kelas_default = (int)$gk[0];
    }
}

$filter_kelas = isset($_GET['id_kelas']) ? (int)$_GET['id_kelas'] : $guru_kelas_default;
$filter_cari = trim((string)($_GET['cari'] ?? ''));
$filter_tanggal = trim((string)($_GET['tanggal'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter_tanggal)) {
    $filter_tanggal = date('Y-m-d');
}

$daftar_siswa = [];
try {
    $qs = mysqli_query($koneksi, "SELECT s.id_siswa, s.nis, s.nisn, s.nama_siswa, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id_kelas = s.id_kelas WHERE s.status_siswa = 'Aktif' AND s.school_id = $school_id ORDER BY k.tingkat ASC, k.nama_kelas ASC, s.nama_siswa ASC");
    if ($qs) {
        while ($rs = mysqli_fetch_assoc($qs)) {
            $daftar_siswa[] = $rs;
        }
    }
} catch (Throwable $e) {
    $daftar_siswa = [];
}

$preselect_id = (int)($_GET['pilih_siswa'] ?? 0);
$preselect_siswa = $preselect_id > 0 ? tabungan_get_siswa_by_id($koneksi, $school_id, $preselect_id) : null;
$preselect_payload = $preselect_siswa ? tab_build_siswa_payload($koneksi, $school_id, $preselect_siswa) : null;

$stats_awal = tab_stats_payload($koneksi, $school_id);
$riwayat_hari_ini = tabungan_riwayat_harian($koneksi, $school_id, date('Y-m-d'), 0, 15);
$rekap_saldo = ($tab_aktif === 'rekap') ? tabungan_daftar_saldo_siswa($koneksi, $school_id, $filter_kelas, $filter_cari) : [];
$riwayat_filter = ($tab_aktif === 'riwayat') ? tabungan_riwayat_harian($koneksi, $school_id, $filter_tanggal, $filter_kelas, 200) : [];

$menu_aktif = 'tabungan';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Tabungan Siswa';
require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>
<style>
.tab-wrap{max-width:1180px}
.tab-head{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;flex-wrap:wrap;margin-bottom:16px}
.tab-head h1{margin:0 0 6px}
.tab-head p{margin:0;color:#64748b}
.tab-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}

.kpi-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:18px}
.kpi-card{background:#fff;border-radius:16px;padding:16px 18px;box-shadow:0 8px 24px rgba(15,35,70,.06);border:1px solid #e7edf5}
.kpi-label{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#64748b;margin-bottom:6px}
.kpi-val{font-size:22px;font-weight:800;color:#0f172a;line-height:1.2}
.kpi-sub{font-size:12px;color:#64748b;margin-top:4px}
.kpi-card.kpi-saldo .kpi-val{color:#047857}
.kpi-card.kpi-setor .kpi-val{color:#1d4ed8}
.kpi-card.kpi-tarik .kpi-val{color:#b45309}

.tab-nav{display:inline-flex;gap:8px;padding:6px;border-radius:14px;background:rgba(15,23,42,.06);border:1px solid #e2e8f0;margin-bottom:18px;flex-wrap:wrap}
.tab-link{display:inline-flex;align-items:center;gap:7px;padding:9px 15px;border-radius:10px;font-weight:700;font-size:13px;color:#475569;text-decoration:none;transition:all .18s ease}
.tab-link:hover{background:rgba(255,255,255,.78);color:#0f172a}
.tab-link.active{background:linear-gradient(135deg,#047857,#0ea5e9);color:#fff;box-shadow:0 6px 14px rgba(4,120,87,.24)}

.tab-card{background:#fff;border-radius:18px;box-shadow:0 8px 25px rgba(15,35,70,.07);padding:22px;margin-bottom:18px}
.kasir-grid{display:grid;grid-template-columns:minmax(320px,1.05fr) minmax(320px,1fr);gap:22px;align-items:start}

.field-group{margin-bottom:14px}
.field-label{display:block;font-size:13px;font-weight:700;margin-bottom:6px;color:#334155}
.input-ctrl,.select-ctrl{width:100%;height:42px;border:1px solid #dbe4ef;border-radius:10px;padding:0 12px;font:inherit;background:#fff;color:#0f172a}
.input-ctrl:focus,.select-ctrl:focus{outline:none;border-color:#0ea5e9;box-shadow:0 0 0 3px rgba(14,165,233,.15)}

.jenis-switch{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.jenis-btn{border:2px solid #dbe4ef;border-radius:12px;padding:11px 12px;font-weight:800;font-size:14px;cursor:pointer;background:#f8fafc;color:#334155;display:flex;align-items:center;justify-content:center;gap:7px;transition:all .16s ease}
.jenis-btn.active-setor{background:#ecfdf5;border-color:#10b981;color:#047857;box-shadow:0 4px 12px rgba(16,185,129,.18)}
.jenis-btn.active-tarik{background:#fff7ed;border-color:#f59e0b;color:#b45309;box-shadow:0 4px 12px rgba(245,158,11,.18)}

.nominal-box{position:relative;display:flex;align-items:center}
.nominal-prefix{position:absolute;left:13px;font-weight:800;color:#64748b;pointer-events:none}
.nominal-box input{padding-left:42px;font-size:18px;font-weight:800;height:48px}
.chip-grid{display:flex;flex-wrap:wrap;gap:7px;margin-top:8px}
.chip-nom{border:1px solid #cbd5e1;background:#f8fafc;color:#1e293b;border-radius:999px;padding:6px 12px;font-size:12.5px;font-weight:700;cursor:pointer;transition:all .15s}
.chip-nom:hover{border-color:#0ea5e9;background:#eff6ff;color:#0369a1}
.chip-nom.clear{border-color:#fecdd3;background:#fff1f2;color:#be123c}

.auto-toggle{display:flex;align-items:flex-start;gap:10px;padding:12px 14px;border-radius:12px;background:#eff6ff;border:1px solid #bfdbfe;margin-bottom:14px;cursor:pointer}
.auto-toggle input{margin-top:3px;width:17px;height:17px;accent-color:#0284c7}
.auto-toggle strong{display:block;font-size:13.5px;color:#0c4a6e}
.auto-toggle small{display:block;font-size:12px;color:#1e40af;margin-top:2px;line-height:1.4}

.reader-box{border:1px solid #e5ebf3;border-radius:16px;padding:14px;background:#f8fafc;margin-bottom:14px}
.reader-head{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px;flex-wrap:wrap}
.reader-title{font-weight:800;font-size:14px}
.cam-controls{display:flex;gap:6px;align-items:center}

.manual-inline{display:flex;gap:8px;margin-top:10px}
.manual-inline input{flex:1}

.btn-tab{border:0;border-radius:10px;padding:11px 16px;font-weight:700;cursor:pointer;background:linear-gradient(135deg,#047857,#0ea5e9);color:#fff;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;gap:7px;font-size:14px}
.btn-tab:disabled{opacity:.6;cursor:not-allowed}
.btn-tab-outline{background:#eef3f9;color:#1e293b;border:1px solid #dbe4ef}
.btn-tab-sm{padding:7px 11px;font-size:12px;border-radius:8px}
.btn-danger-soft{background:#fff1f2;color:#be123c;border:1px solid #fecdd3;border-radius:8px;padding:5px 10px;font-size:12px;font-weight:700;cursor:pointer}
.btn-danger-soft:hover{background:#ffe4e6}

.status-banner{border-radius:14px;padding:16px 18px;background:#f8fafc;border:1px solid #e2e8f0;margin-bottom:14px;min-height:84px}
.status-banner.ok{background:#ecfdf5;border-color:#86efac;color:#065f46}
.status-banner.err{background:#fff1f2;border-color:#fecdd3;color:#9f1239}
.status-banner strong{display:block;font-size:16px;margin-bottom:4px}
.status-banner span{display:block;font-size:13.5px}

.siswa-active-card{border-radius:16px;padding:18px;background:linear-gradient(135deg,#f0fdf4,#eff6ff);border:1px solid #bae6fd;margin-bottom:16px}
.siswa-active-top{display:flex;align-items:center;gap:14px}
.siswa-avatar{width:54px;height:54px;border-radius:14px;background:#0284c7;color:#fff;display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:800;overflow:hidden;flex-shrink:0}
.siswa-avatar img{width:100%;height:100%;object-fit:cover;display:block}
.siswa-nama{font-size:17px;font-weight:800;color:#0f172a}
.siswa-meta{font-size:12.5px;color:#475569;margin-top:2px}
.saldo-spotlight{margin-top:14px;padding:14px 16px;border-radius:12px;background:#fff;border:1px solid #d1fae5;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.saldo-spotlight-label{font-size:12px;font-weight:700;text-transform:uppercase;color:#047857}
.saldo-spotlight-val{font-size:26px;font-weight:800;color:#047857}
.saldo-mini-stats{display:flex;gap:14px;margin-top:10px;font-size:12px;color:#475569;flex-wrap:wrap}

.ledger-list{display:flex;flex-direction:column;gap:8px;max-height:300px;overflow-y:auto}
.ledger-item{padding:10px 12px;border-radius:11px;background:#f8fafc;border:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;gap:10px}
.ledger-main b{display:block;font-size:13.5px}
.ledger-main small{display:block;font-size:11.5px;color:#64748b;margin-top:2px}
.ledger-right{text-align:right;display:flex;align-items:center;gap:8px;flex-shrink:0}
.badge-tx{display:inline-block;padding:4px 9px;border-radius:999px;font-size:11.5px;font-weight:800}
.badge-setor{background:#dcfce7;color:#15803d}
.badge-tarik{background:#ffedd5;color:#c2410c}

.filter-bar{display:flex;gap:10px;flex-wrap:wrap;align-items:end;margin-bottom:16px}
.filter-bar .f-item{display:flex;flex-direction:column;gap:5px;min-width:160px}
.filter-bar label{font-size:12px;font-weight:700;color:#475569}

.table-wrap{width:100%;overflow-x:auto}
.tab-table{width:100%;border-collapse:collapse;font-size:13.5px}
.tab-table th,.tab-table td{border:1px solid #e2e8f0;padding:10px 12px;text-align:left;vertical-align:middle}
.tab-table th{background:#f8fafc;font-size:11.5px;text-transform:uppercase;color:#475569;font-weight:800}
.num{text-align:right !important;font-variant-numeric:tabular-nums;white-space:nowrap}

/* Dukungan tema gelap (Cyber / Neon) */
html[data-theme="cyber"] .kpi-card,html[data-ui-theme="cyber"] .kpi-card,
html[data-theme="neon"] .kpi-card,html[data-ui-theme="neon"] .kpi-card,
html[data-theme="cyber"] .tab-card,html[data-ui-theme="cyber"] .tab-card,
html[data-theme="neon"] .tab-card,html[data-ui-theme="neon"] .tab-card{background:rgba(15,28,48,.86);border:1px solid rgba(0,229,255,.26);color:#f8fafc}
html[data-theme="cyber"] .tab-head p,html[data-ui-theme="cyber"] .tab-head p,
html[data-theme="neon"] .tab-head p,html[data-ui-theme="neon"] .tab-head p,
html[data-theme="cyber"] .kpi-label,html[data-ui-theme="cyber"] .kpi-label,
html[data-theme="neon"] .kpi-label,html[data-ui-theme="neon"] .kpi-label,
html[data-theme="cyber"] .kpi-sub,html[data-ui-theme="cyber"] .kpi-sub,
html[data-theme="neon"] .kpi-sub,html[data-ui-theme="neon"] .kpi-sub,
html[data-theme="cyber"] .field-label,html[data-ui-theme="cyber"] .field-label,
html[data-theme="neon"] .field-label,html[data-ui-theme="neon"] .field-label,
html[data-theme="cyber"] .ledger-main small,html[data-ui-theme="cyber"] .ledger-main small,
html[data-theme="neon"] .ledger-main small,html[data-ui-theme="neon"] .ledger-main small,
html[data-theme="cyber"] .filter-bar label,html[data-ui-theme="cyber"] .filter-bar label,
html[data-theme="neon"] .filter-bar label,html[data-ui-theme="neon"] .filter-bar label{color:#cbd5e1}
html[data-theme="cyber"] .kpi-val,html[data-ui-theme="cyber"] .kpi-val,
html[data-theme="neon"] .kpi-val,html[data-ui-theme="neon"] .kpi-val{color:#f8fafc}
html[data-theme="cyber"] .kpi-card.kpi-saldo .kpi-val,html[data-ui-theme="cyber"] .kpi-card.kpi-saldo .kpi-val,
html[data-theme="neon"] .kpi-card.kpi-saldo .kpi-val,html[data-ui-theme="neon"] .kpi-card.kpi-saldo .kpi-val{color:#6ee7b7}
html[data-theme="cyber"] .kpi-card.kpi-setor .kpi-val,html[data-ui-theme="cyber"] .kpi-card.kpi-setor .kpi-val,
html[data-theme="neon"] .kpi-card.kpi-setor .kpi-val,html[data-ui-theme="neon"] .kpi-card.kpi-setor .kpi-val{color:#7dd3fc}
html[data-theme="cyber"] .kpi-card.kpi-tarik .kpi-val,html[data-ui-theme="cyber"] .kpi-card.kpi-tarik .kpi-val,
html[data-theme="neon"] .kpi-card.kpi-tarik .kpi-val,html[data-ui-theme="neon"] .kpi-card.kpi-tarik .kpi-val{color:#fde68a}
html[data-theme="cyber"] .tab-nav,html[data-ui-theme="cyber"] .tab-nav,
html[data-theme="neon"] .tab-nav,html[data-ui-theme="neon"] .tab-nav{background:rgba(15,28,48,.82);border-color:rgba(0,229,255,.25)}
html[data-theme="cyber"] .tab-link,html[data-ui-theme="cyber"] .tab-link,
html[data-theme="neon"] .tab-link,html[data-ui-theme="neon"] .tab-link{color:#cbd5e1}
html[data-theme="cyber"] .reader-box,html[data-ui-theme="cyber"] .reader-box,
html[data-theme="neon"] .reader-box,html[data-ui-theme="neon"] .reader-box,
html[data-theme="cyber"] .ledger-item,html[data-ui-theme="cyber"] .ledger-item,
html[data-theme="neon"] .ledger-item,html[data-ui-theme="neon"] .ledger-item{background:#0f1e36;border-color:rgba(0,229,255,.22);color:#f8fafc}
html[data-theme="cyber"] .status-banner:not(.ok):not(.err),html[data-ui-theme="cyber"] .status-banner:not(.ok):not(.err),
html[data-theme="neon"] .status-banner:not(.ok):not(.err),html[data-ui-theme="neon"] .status-banner:not(.ok):not(.err){background:#0f1e36;border-color:rgba(0,229,255,.22);color:#e2e8f0}
html[data-theme="cyber"] .siswa-active-card,html[data-ui-theme="cyber"] .siswa-active-card,
html[data-theme="neon"] .siswa-active-card,html[data-ui-theme="neon"] .siswa-active-card{background:rgba(14,116,144,.22);border-color:rgba(0,229,255,.35)}
html[data-theme="cyber"] .siswa-nama,html[data-ui-theme="cyber"] .siswa-nama,
html[data-theme="neon"] .siswa-nama,html[data-ui-theme="neon"] .siswa-nama{color:#f8fafc}
html[data-theme="cyber"] .siswa-meta,html[data-ui-theme="cyber"] .siswa-meta,
html[data-theme="neon"] .siswa-meta,html[data-ui-theme="neon"] .siswa-meta,
html[data-theme="cyber"] .saldo-mini-stats,html[data-ui-theme="cyber"] .saldo-mini-stats,
html[data-theme="neon"] .saldo-mini-stats,html[data-ui-theme="neon"] .saldo-mini-stats{color:#cbd5e1}
html[data-theme="cyber"] .saldo-spotlight,html[data-ui-theme="cyber"] .saldo-spotlight,
html[data-theme="neon"] .saldo-spotlight,html[data-ui-theme="neon"] .saldo-spotlight{background:#091529;border-color:rgba(52,211,153,.35)}
html[data-theme="cyber"] .saldo-spotlight-label,html[data-ui-theme="cyber"] .saldo-spotlight-label,
html[data-theme="neon"] .saldo-spotlight-label,html[data-ui-theme="neon"] .saldo-spotlight-label,
html[data-theme="cyber"] .saldo-spotlight-val,html[data-ui-theme="cyber"] .saldo-spotlight-val,
html[data-theme="neon"] .saldo-spotlight-val,html[data-ui-theme="neon"] .saldo-spotlight-val{color:#6ee7b7}
html[data-theme="cyber"] .input-ctrl,html[data-ui-theme="cyber"] .input-ctrl,
html[data-theme="neon"] .input-ctrl,html[data-ui-theme="neon"] .input-ctrl,
html[data-theme="cyber"] .select-ctrl,html[data-ui-theme="cyber"] .select-ctrl,
html[data-theme="neon"] .select-ctrl,html[data-ui-theme="neon"] .select-ctrl{background:#081224;color:#f8fafc;border-color:rgba(0,229,255,.32)}
html[data-theme="cyber"] .chip-nom:not(.clear),html[data-ui-theme="cyber"] .chip-nom:not(.clear),
html[data-theme="neon"] .chip-nom:not(.clear),html[data-ui-theme="neon"] .chip-nom:not(.clear){background:#0f1e36;color:#e0f2fe;border-color:rgba(0,229,255,.32)}
html[data-theme="cyber"] .jenis-btn,html[data-ui-theme="cyber"] .jenis-btn,
html[data-theme="neon"] .jenis-btn,html[data-ui-theme="neon"] .jenis-btn{background:#0f1e36;color:#cbd5e1;border-color:rgba(148,163,184,.3)}
html[data-theme="cyber"] .auto-toggle,html[data-ui-theme="cyber"] .auto-toggle,
html[data-theme="neon"] .auto-toggle,html[data-ui-theme="neon"] .auto-toggle{background:rgba(14,116,144,.22);border-color:rgba(0,229,255,.32)}
html[data-theme="cyber"] .auto-toggle strong,html[data-ui-theme="cyber"] .auto-toggle strong,
html[data-theme="neon"] .auto-toggle strong,html[data-ui-theme="neon"] .auto-toggle strong{color:#e0f2fe}
html[data-theme="cyber"] .auto-toggle small,html[data-ui-theme="cyber"] .auto-toggle small,
html[data-theme="neon"] .auto-toggle small,html[data-ui-theme="neon"] .auto-toggle small{color:#bae6fd}
html[data-theme="cyber"] .tab-table th,html[data-ui-theme="cyber"] .tab-table th,
html[data-theme="neon"] .tab-table th,html[data-ui-theme="neon"] .tab-table th{background:#132645;color:#e0f7ff;border-color:rgba(0,229,255,.28)}
html[data-theme="cyber"] .tab-table td,html[data-ui-theme="cyber"] .tab-table td,
html[data-theme="neon"] .tab-table td,html[data-ui-theme="neon"] .tab-table td{background:#0f1e36;color:#fff;border-color:rgba(148,163,184,.2)}

@media(max-width:960px){.kpi-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.kasir-grid{grid-template-columns:1fr}}
@media(max-width:520px){.kpi-grid{grid-template-columns:1fr}.manual-inline{flex-direction:column}}
@media print{
  .sidebar,.mobile-menu-toggle,.tab-nav,.tab-actions,.no-print{display:none!important}
  .main-content{margin:0!important;padding:0!important}
  .tab-card,.kpi-card{box-shadow:none!important;border:1px solid #cbd5e1!important;background:#fff!important;color:#000!important}
  .kpi-val,.tab-table th,.tab-table td{color:#000!important;background:#fff!important}
}
</style>

<main class="main-content"><div class="tab-wrap">
    <div class="tab-head">
        <div>
            <h1>💰 Tabungan Siswa (Scan QR Code)</h1>
            <p>Input setoran &amp; penarikan tabungan siswa <?= tab_h($nama_sekolah) ?> melalui Scan QR Kartu Siswa atau pilih manual.</p>
        </div>
        <div class="tab-actions no-print">
            <a class="btn-tab btn-tab-outline" href="/absensi_sd/modules/absensi/cetak_kartu.php?mode=siswa">🪪 Cetak Kartu QR Siswa</a>
            <?php if ($tab_aktif === 'rekap' || $tab_aktif === 'riwayat'): ?>
                <button type="button" class="btn-tab" onclick="window.print()">🖨️ Cetak Halaman</button>
            <?php endif; ?>
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi-card kpi-saldo">
            <div class="kpi-label">Total Saldo Tabungan</div>
            <div class="kpi-val" id="kpiTotalSaldo"><?= tab_h($stats_awal['total_saldo_sekolah_fmt']) ?></div>
            <div class="kpi-sub"><span id="kpiPenabung"><?= (int)$stats_awal['jumlah_penabung'] ?></span> siswa aktif menabung</div>
        </div>
        <div class="kpi-card kpi-setor">
            <div class="kpi-label">Setoran Hari Ini</div>
            <div class="kpi-val" id="kpiSetorHariIni"><?= tab_h($stats_awal['setor_hari_ini_fmt']) ?></div>
            <div class="kpi-sub"><?= date('d/m/Y') ?></div>
        </div>
        <div class="kpi-card kpi-tarik">
            <div class="kpi-label">Penarikan Hari Ini</div>
            <div class="kpi-val" id="kpiTarikHariIni"><?= tab_h($stats_awal['tarik_hari_ini_fmt']) ?></div>
            <div class="kpi-sub"><?= date('d/m/Y') ?></div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label">Transaksi Hari Ini</div>
            <div class="kpi-val" id="kpiTxHariIni"><?= (int)$stats_awal['transaksi_hari_ini'] ?></div>
            <div class="kpi-sub">Petugas: <?= tab_h($user_nama) ?></div>
        </div>
    </div>

    <div class="tab-nav no-print" role="tablist">
        <a class="tab-link <?= $tab_aktif === 'kasir' ? 'active' : '' ?>" href="?tab=kasir">📷 Kasir Scan QR</a>
        <a class="tab-link <?= $tab_aktif === 'rekap' ? 'active' : '' ?>" href="?tab=rekap">📒 Rekap Saldo Siswa</a>
        <a class="tab-link <?= $tab_aktif === 'riwayat' ? 'active' : '' ?>" href="?tab=riwayat">🧾 Riwayat Transaksi</a>
    </div>

    <?php if ($tab_aktif === 'kasir'): ?>
    <div class="tab-card">
        <div class="kasir-grid">
            <!-- KOLOM KIRI: PENGATURAN NOMINAL + KAMERA QR + MANUAL -->
            <div>
                <div class="field-group">
                    <label class="field-label">1. Jenis Transaksi</label>
                    <div class="jenis-switch">
                        <button type="button" id="btnJenisSetor" class="jenis-btn active-setor" data-jenis="setor">➕ Setor / Nabung</button>
                        <button type="button" id="btnJenisTarik" class="jenis-btn" data-jenis="tarik">➖ Tarik Saldo</button>
                    </div>
                </div>

                <div class="field-group">
                    <label class="field-label" for="nominalInput">2. Nominal Transaksi</label>
                    <div class="nominal-box">
                        <span class="nominal-prefix">Rp</span>
                        <input type="text" inputmode="numeric" id="nominalInput" class="input-ctrl" placeholder="0" autocomplete="off">
                    </div>
                    <div class="chip-grid">
                        <button type="button" class="chip-nom" data-nom="2000">Rp 2.000</button>
                        <button type="button" class="chip-nom" data-nom="5000">Rp 5.000</button>
                        <button type="button" class="chip-nom" data-nom="10000">Rp 10.000</button>
                        <button type="button" class="chip-nom" data-nom="20000">Rp 20.000</button>
                        <button type="button" class="chip-nom" data-nom="50000">Rp 50.000</button>
                        <button type="button" class="chip-nom" data-nom="100000">Rp 100.000</button>
                        <button type="button" class="chip-nom clear" data-nom="0">Kosongkan</button>
                    </div>
                </div>

                <div class="field-group">
                    <label class="field-label" for="keteranganInput">3. Keterangan (Opsional)</label>
                    <input type="text" id="keteranganInput" class="input-ctrl" maxlength="200" placeholder="Contoh: Tabungan harian / uang jajan">
                </div>

                <?php if (in_array($user_role, ['admin', 'operator'], true)): ?>
                <div class="field-group">
                    <label class="field-label" for="tanggalInput">Tanggal Transaksi</label>
                    <input type="date" id="tanggalInput" class="input-ctrl" value="<?= date('Y-m-d') ?>">
                </div>
                <?php endif; ?>

                <label class="auto-toggle" for="autoSaveScan">
                    <input type="checkbox" id="autoSaveScan" checked>
                    <div>
                        <strong>⚡ Langsung Simpan Otomatis saat Scan QR</strong>
                        <small>Jika nominal sudah diisi, scan QR langsung mencatat transaksi. Jika nominal masih kosong, scan hanya menampilkan data &amp; saldo siswa.</small>
                    </div>
                </label>

                <div class="reader-box">
                    <div class="reader-head">
                        <span class="reader-title">📷 Kamera Scanner QR Siswa</span>
                        <div class="cam-controls">
                            <button type="button" id="btnSwitchCam" class="btn-tab btn-tab-outline btn-tab-sm">🔄 Ganti Kamera</button>
                        </div>
                    </div>
                    <div id="reader"></div>
                </div>

                <div class="field-group">
                    <label class="field-label" for="kodeManual">Scan USB / Input Kode QR / NISN / NIS</label>
                    <div class="manual-inline">
                        <input id="kodeManual" type="text" class="input-ctrl" placeholder="Tempel QR (<?= tab_h($qr_prefix) ?>|ID:...) atau ketik NISN">
                        <button type="button" id="btnCekKode" class="btn-tab btn-tab-outline">🔍 Cek / Proses</button>
                    </div>
                </div>

                <div class="field-group" style="border-top:1px solid rgba(148,163,184,.22);padding-top:14px;">
                    <label class="field-label" for="pilihSiswaManual">Atau Pilih Siswa Tanpa Kartu (Input Manual)</label>
                    <input type="text" id="cariDropdown" class="input-ctrl" placeholder="Ketik nama / kelas untuk memfilter daftar siswa..." style="margin-bottom:8px;height:38px;">
                    <select id="pilihSiswaManual" class="select-ctrl">
                        <option value="">-- Pilih Siswa --</option>
                        <?php foreach ($daftar_siswa as $sw): ?>
                            <option value="<?= (int)$sw['id_siswa'] ?>">
                                <?= tab_h($sw['nama_siswa']) ?> — <?= tab_h($sw['nama_kelas'] ?: 'Tanpa Kelas') ?> (<?= tab_h($sw['nisn'] ?: $sw['nis'] ?: 'ID ' . $sw['id_siswa']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" id="btnSimpanSiswaAktif" class="btn-tab" style="width:100%;margin-top:10px;">💾 Simpan Transaksi Siswa Terpilih</button>
                </div>
            </div>

            <!-- KOLOM KANAN: STATUS SCAN + KARTU SALDO SISWA AKTIF + TRANSAKSI HARI INI -->
            <div>
                <div id="statusBanner" class="status-banner">
                    <strong>Siap mencatat tabungan siswa.</strong>
                    <span>Arahkan kamera ke QR Kartu Siswa, isi nominal, atau pilih siswa secara manual.</span>
                </div>

                <div id="siswaActiveWrap" style="<?= $preselect_payload ? '' : 'display:none;' ?>">
                    <div class="siswa-active-card">
                        <div class="siswa-active-top">
                            <div class="siswa-avatar" id="swAvatar">🎓</div>
                            <div style="min-width:0;flex:1;">
                                <div class="siswa-nama" id="swNama">-</div>
                                <div class="siswa-meta" id="swMeta">-</div>
                            </div>
                        </div>
                        <div class="saldo-spotlight">
                            <div>
                                <div class="saldo-spotlight-label">Saldo Tabungan Saat Ini</div>
                                <div class="saldo-spotlight-val" id="swSaldo">Rp 0</div>
                            </div>
                            <button type="button" id="btnSimpanCepatKanan" class="btn-tab">💾 Simpan Transaksi</button>
                        </div>
                        <div class="saldo-mini-stats">
                            <span>Total Setor: <strong id="swTotalSetor">Rp 0</strong></span>
                            <span>Total Tarik: <strong id="swTotalTarik">Rp 0</strong></span>
                            <span>Transaksi: <strong id="swJumlahTx">0</strong>x</span>
                        </div>
                    </div>

                    <div style="margin-bottom:18px;">
                        <h3 style="margin:0 0 8px;font-size:15px;">Mutasi Terakhir Siswa Ini</h3>
                        <div id="swRiwayatList" class="ledger-list"></div>
                    </div>
                </div>

                <div>
                    <h3 style="margin:0 0 8px;font-size:15px;">Transaksi Tabungan Hari Ini</h3>
                    <div id="harianList" class="ledger-list">
                        <?php if (empty($riwayat_hari_ini)): ?>
                            <div style="color:#94a3b8;font-size:13px;">Belum ada transaksi tabungan hari ini.</div>
                        <?php else: ?>
                            <?php foreach ($riwayat_hari_ini as $rh): ?>
                                <?php $is_setor = ($rh['jenis'] ?? 'setor') === 'setor'; ?>
                                <div class="ledger-item">
                                    <div class="ledger-main">
                                        <b><?= tab_h($rh['nama_siswa']) ?> <small style="display:inline;font-weight:600;color:#64748b;">(<?= tab_h($rh['nama_kelas'] ?: '-') ?>)</small></b>
                                        <small><?= tab_h(substr((string)$rh['waktu'], 0, 5)) ?> • <?= ($rh['metode'] ?? '') === 'scan_qr' ? '📷 Scan QR' : '✏️ Manual' ?><?= $rh['keterangan'] !== '' ? ' • ' . tab_h($rh['keterangan']) : '' ?></small>
                                    </div>
                                    <div class="ledger-right">
                                        <span class="badge-tx <?= $is_setor ? 'badge-setor' : 'badge-tarik' ?>">
                                            <?= $is_setor ? '+' : '-' ?><?= tab_h(tabungan_format_rupiah((int)$rh['nominal'])) ?>
                                        </span>
                                        <?php if ($user_role !== 'guru' || ((int)($rh['petugas_id'] ?? 0) === $user_id && ($rh['tanggal'] ?? '') === date('Y-m-d'))): ?>
                                            <button type="button" class="btn-danger-soft btn-hapus-tx" data-id="<?= (int)$rh['id_transaksi'] ?>" title="Batalkan transaksi">Hapus</button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php elseif ($tab_aktif === 'rekap'): ?>
    <div class="tab-card">
        <form method="get" class="filter-bar no-print">
            <input type="hidden" name="tab" value="rekap">
            <div class="f-item">
                <label for="fKelas">Filter Kelas</label>
                <select id="fKelas" name="id_kelas" class="select-ctrl">
                    <option value="0">Semua Kelas</option>
                    <?php foreach ($daftar_kelas as $kl): ?>
                        <option value="<?= (int)$kl['id_kelas'] ?>" <?= $filter_kelas === (int)$kl['id_kelas'] ? 'selected' : '' ?>>
                            <?= tab_h($kl['nama_kelas']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="f-item" style="min-width:230px;">
                <label for="fCari">Cari Siswa (Nama / NIS / NISN)</label>
                <input id="fCari" type="text" name="cari" class="input-ctrl" value="<?= tab_h($filter_cari) ?>" placeholder="Ketik nama siswa...">
            </div>
            <button type="submit" class="btn-tab">🔍 Tampilkan</button>
            <a href="?tab=rekap&id_kelas=0" class="btn-tab btn-tab-outline">Reset</a>
        </form>

        <h2 style="margin:0 0 12px;font-size:18px;">Rekap Saldo Tabungan Siswa — <?= tab_h($nama_sekolah) ?></h2>
        <div class="table-wrap">
            <table class="tab-table">
                <thead>
                    <tr>
                        <th style="width:45px;">No</th>
                        <th>Nama Siswa</th>
                        <th>NIS / NISN</th>
                        <th>Kelas</th>
                        <th class="num">Total Setor</th>
                        <th class="num">Total Tarik</th>
                        <th class="num">Saldo Aktif</th>
                        <th class="no-print" style="width:120px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $sum_setor = 0; $sum_tarik = 0; $sum_saldo = 0;
                    if (empty($rekap_saldo)): ?>
                        <tr><td colspan="8" style="text-align:center;color:#64748b;">Tidak ada data siswa yang sesuai filter.</td></tr>
                    <?php else:
                        foreach ($rekap_saldo as $idx => $r):
                            $sum_setor += (int)$r['total_setor'];
                            $sum_tarik += (int)$r['total_tarik'];
                            $sum_saldo += (int)$r['saldo'];
                    ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td><strong><?= tab_h($r['nama_siswa']) ?></strong></td>
                            <td><?= tab_h(($r['nis'] ?: '-') . ' / ' . ($r['nisn'] ?: '-')) ?></td>
                            <td><?= tab_h($r['nama_kelas'] ?: '-') ?></td>
                            <td class="num"><?= tab_h(tabungan_format_rupiah((int)$r['total_setor'])) ?></td>
                            <td class="num"><?= tab_h(tabungan_format_rupiah((int)$r['total_tarik'])) ?></td>
                            <td class="num"><strong><?= tab_h(tabungan_format_rupiah((int)$r['saldo'])) ?></strong></td>
                            <td class="no-print">
                                <a class="btn-tab btn-tab-sm" href="?tab=kasir&pilih_siswa=<?= (int)$r['id_siswa'] ?>">💰 Transaksi</a>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
                <?php if (!empty($rekap_saldo)): ?>
                <tfoot>
                    <tr>
                        <th colspan="4" style="text-align:right;">JUMLAH TOTAL (<?= count($rekap_saldo) ?> Siswa)</th>
                        <th class="num"><?= tab_h(tabungan_format_rupiah($sum_setor)) ?></th>
                        <th class="num"><?= tab_h(tabungan_format_rupiah($sum_tarik)) ?></th>
                        <th class="num"><?= tab_h(tabungan_format_rupiah($sum_saldo)) ?></th>
                        <th class="no-print"></th>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <?php else: ?>
    <div class="tab-card">
        <form method="get" class="filter-bar no-print">
            <input type="hidden" name="tab" value="riwayat">
            <div class="f-item">
                <label for="rTanggal">Tanggal</label>
                <input id="rTanggal" type="date" name="tanggal" class="input-ctrl" value="<?= tab_h($filter_tanggal) ?>">
            </div>
            <div class="f-item">
                <label for="rKelas">Kelas</label>
                <select id="rKelas" name="id_kelas" class="select-ctrl">
                    <option value="0">Semua Kelas</option>
                    <?php foreach ($daftar_kelas as $kl): ?>
                        <option value="<?= (int)$kl['id_kelas'] ?>" <?= $filter_kelas === (int)$kl['id_kelas'] ? 'selected' : '' ?>>
                            <?= tab_h($kl['nama_kelas']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn-tab">🔍 Filter Riwayat</button>
        </form>

        <h2 style="margin:0 0 12px;font-size:18px;">Riwayat Transaksi Tanggal <?= tab_h(date('d/m/Y', strtotime($filter_tanggal))) ?></h2>
        <div class="table-wrap">
            <table class="tab-table">
                <thead>
                    <tr>
                        <th>Jam</th>
                        <th>Nama Siswa</th>
                        <th>Kelas</th>
                        <th>Jenis</th>
                        <th class="num">Nominal</th>
                        <th>Metode</th>
                        <th>Keterangan</th>
                        <th>Petugas</th>
                        <th class="no-print">Aksi</th>
                    </tr>
                </thead>
                <tbody id="riwayatTableBody">
                    <?php if (empty($riwayat_filter)): ?>
                        <tr><td colspan="9" style="text-align:center;color:#64748b;">Belum ada transaksi tabungan pada filter ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($riwayat_filter as $rf): ?>
                            <?php $is_setor = ($rf['jenis'] ?? 'setor') === 'setor'; ?>
                            <tr data-tx-row="<?= (int)$rf['id_transaksi'] ?>">
                                <td><?= tab_h(substr((string)$rf['waktu'], 0, 5)) ?></td>
                                <td><strong><?= tab_h($rf['nama_siswa']) ?></strong></td>
                                <td><?= tab_h($rf['nama_kelas'] ?: '-') ?></td>
                                <td>
                                    <span class="badge-tx <?= $is_setor ? 'badge-setor' : 'badge-tarik' ?>">
                                        <?= $is_setor ? 'Setor' : 'Tarik' ?>
                                    </span>
                                </td>
                                <td class="num"><strong><?= tab_h(tabungan_format_rupiah((int)$rf['nominal'])) ?></strong></td>
                                <td><?= ($rf['metode'] ?? '') === 'scan_qr' ? '📷 Scan QR' : '✏️ Manual' ?></td>
                                <td><?= tab_h($rf['keterangan'] ?: '-') ?></td>
                                <td><?= tab_h($rf['petugas_nama'] ?: '-') ?></td>
                                <td class="no-print">
                                    <?php if ($user_role !== 'guru' || ((int)($rf['petugas_id'] ?? 0) === $user_id && ($rf['tanggal'] ?? '') === date('Y-m-d'))): ?>
                                        <button type="button" class="btn-danger-soft btn-hapus-tx" data-id="<?= (int)$rf['id_transaksi'] ?>">Hapus</button>
                                    <?php else: ?>
                                        <span style="color:#94a3b8;font-size:12px;">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div></main>

<script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tabNonce = <?= json_encode($csrf_token) ?>;
    const preselectSiswa = <?= json_encode($preselect_payload) ?>;
    const currentUserId = <?= (int)$user_id ?>;
    const currentUserRole = <?= json_encode($user_role) ?>;
    const todayStr = <?= json_encode(date('Y-m-d')) ?>;

    function esc(s) {
        return String(s ?? '').replace(/[&<>'"]/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#039;', '"': '&quot;' }[c];
        });
    }

    function playChime(ok) {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            const ctx = new Ctx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = ok ? 'sine' : 'sawtooth';
            osc.frequency.setValueAtTime(ok ? 880 : 240, ctx.currentTime);
            if (ok) osc.frequency.exponentialRampToValueAtTime(1180, ctx.currentTime + 0.09);
            gain.gain.setValueAtTime(0.08, ctx.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.16);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + 0.17);
        } catch (e) {}
    }

    function parseNominalValue() {
        const inp = document.getElementById('nominalInput');
        if (!inp) return 0;
        const digits = String(inp.value || '').replace(/[^0-9]/g, '');
        return digits ? parseInt(digits, 10) : 0;
    }

    function formatNominalField(angka) {
        const inp = document.getElementById('nominalInput');
        if (!inp) return;
        inp.value = angka > 0 ? Number(angka).toLocaleString('id-ID') : '';
    }

    function updateKpi(stats) {
        if (!stats) return;
        const elSaldo = document.getElementById('kpiTotalSaldo');
        const elPenabung = document.getElementById('kpiPenabung');
        const elSetor = document.getElementById('kpiSetorHariIni');
        const elTarik = document.getElementById('kpiTarikHariIni');
        const elTx = document.getElementById('kpiTxHariIni');
        if (elSaldo) elSaldo.textContent = stats.total_saldo_sekolah_fmt || 'Rp 0';
        if (elPenabung) elPenabung.textContent = String(stats.jumlah_penabung ?? 0);
        if (elSetor) elSetor.textContent = stats.setor_hari_ini_fmt || 'Rp 0';
        if (elTarik) elTarik.textContent = stats.tarik_hari_ini_fmt || 'Rp 0';
        if (elTx) elTx.textContent = String(stats.transaksi_hari_ini ?? 0);
    }

    async function postTabungan(params) {
        const body = new URLSearchParams();
        body.set('tabungan_nonce', tabNonce);
        Object.keys(params).forEach(function (k) {
            if (params[k] !== undefined && params[k] !== null) {
                body.set(k, String(params[k]));
            }
        });
        const resp = await fetch(window.location.pathname, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString()
        });
        return resp.json();
    }

    /* Handler tombol Hapus transaksi di mana saja (Kasir Hari Ini / Riwayat) */
    document.addEventListener('click', async function (e) {
        const btn = e.target.closest('.btn-hapus-tx');
        if (!btn) return;
        const idTx = parseInt(btn.getAttribute('data-id') || '0', 10);
        if (!idTx) return;
        if (!window.confirm('Yakin membatalkan / menghapus transaksi tabungan ini?')) return;
        btn.disabled = true;
        try {
            const res = await postTabungan({ aksi: 'hapus_transaksi', id_transaksi: idTx });
            if (!res.ok) {
                alert(res.message || 'Gagal menghapus transaksi.');
                btn.disabled = false;
                return;
            }
            if (res.stats) updateKpi(res.stats);
            if (res.harian && typeof renderHarianList === 'function') renderHarianList(res.harian);
            const row = btn.closest('tr[data-tx-row]');
            if (row) row.remove();
            if (activeSiswa && typeof lookupSiswaById === 'function') {
                await lookupSiswaById(activeSiswa.id_siswa, true);
            }
            if (typeof setBanner === 'function') {
                setBanner(true, 'Transaksi Dibatalkan', res.message || 'Saldo siswa telah diperbarui.');
            }
        } catch (err) {
            alert('Terjadi kesalahan jaringan saat menghapus transaksi.');
            btn.disabled = false;
        }
    });

    /* State khusus tab Kasir Scan QR */
    const readerEl = document.getElementById('reader');
    if (!readerEl) return;

    let jenisAktif = 'setor';
    let activeSiswa = null;
    let activeMetode = 'manual';
    let sedangProses = false;
    let lastQrCode = '';
    let lastQrTime = 0;
    let scanner = null;
    let cameras = [];
    let camIdx = 0;

    const btnSetor = document.getElementById('btnJenisSetor');
    const btnTarik = document.getElementById('btnJenisTarik');
    const nominalInput = document.getElementById('nominalInput');
    const keteranganInput = document.getElementById('keteranganInput');
    const tanggalInput = document.getElementById('tanggalInput');
    const autoSaveCheck = document.getElementById('autoSaveScan');
    const kodeManual = document.getElementById('kodeManual');
    const btnCekKode = document.getElementById('btnCekKode');
    const cariDropdown = document.getElementById('cariDropdown');
    const pilihSiswaManual = document.getElementById('pilihSiswaManual');
    const btnSimpanSiswaAktif = document.getElementById('btnSimpanSiswaAktif');
    const btnSimpanCepatKanan = document.getElementById('btnSimpanCepatKanan');
    const btnSwitchCam = document.getElementById('btnSwitchCam');
    const statusBanner = document.getElementById('statusBanner');
    const siswaActiveWrap = document.getElementById('siswaActiveWrap');
    const harianList = document.getElementById('harianList');

    function setBanner(ok, title, desc) {
        statusBanner.className = 'status-banner ' + (ok === null ? '' : (ok ? 'ok' : 'err'));
        statusBanner.innerHTML = '<strong>' + esc(title) + '</strong><span>' + esc(desc) + '</span>';
    }

    function setJenis(j) {
        jenisAktif = (j === 'tarik') ? 'tarik' : 'setor';
        btnSetor.className = 'jenis-btn' + (jenisAktif === 'setor' ? ' active-setor' : '');
        btnTarik.className = 'jenis-btn' + (jenisAktif === 'tarik' ? ' active-tarik' : '');
    }

    btnSetor.addEventListener('click', function () { setJenis('setor'); });
    btnTarik.addEventListener('click', function () { setJenis('tarik'); });

    nominalInput.addEventListener('input', function () {
        const val = parseNominalValue();
        formatNominalField(val);
    });
    nominalInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && activeSiswa && !sedangProses) {
            e.preventDefault();
            const aksi = activeMetode === 'scan_qr' ? 'scan_catat' : 'manual_catat';
            simpanTransaksiSiswa(activeSiswa.id_siswa, aksi, '');
        }
    });

    document.querySelectorAll('.chip-nom').forEach(function (chip) {
        chip.addEventListener('click', function () {
            const nom = parseInt(chip.getAttribute('data-nom') || '0', 10);
            formatNominalField(nom);
            if (nom > 0) nominalInput.focus();
        });
    });

    function renderActiveSiswa(sw) {
        activeSiswa = sw;
        if (!sw) {
            siswaActiveWrap.style.display = 'none';
            return;
        }
        siswaActiveWrap.style.display = 'block';
        const avatar = document.getElementById('swAvatar');
        if (sw.foto_url) {
            avatar.innerHTML = '<img src="' + esc(sw.foto_url) + '" alt="Foto">';
        } else {
            avatar.textContent = (sw.nama_siswa || 'S').charAt(0).toUpperCase();
        }
        document.getElementById('swNama').textContent = sw.nama_siswa || '-';
        document.getElementById('swMeta').textContent = (sw.nama_kelas || '-') + ' • NIS/NISN: ' + (sw.nis || '-') + ' / ' + (sw.nisn || '-');
        document.getElementById('swSaldo').textContent = sw.saldo_fmt || 'Rp 0';
        document.getElementById('swTotalSetor').textContent = sw.total_setor_fmt || 'Rp 0';
        document.getElementById('swTotalTarik').textContent = sw.total_tarik_fmt || 'Rp 0';
        document.getElementById('swJumlahTx').textContent = String(sw.jumlah_transaksi ?? 0);

        if (pilihSiswaManual) {
            pilihSiswaManual.value = String(sw.id_siswa);
        }

        const list = document.getElementById('swRiwayatList');
        const rows = Array.isArray(sw.riwayat) ? sw.riwayat : [];
        if (!rows.length) {
            list.innerHTML = '<div style="color:#94a3b8;font-size:13px;">Belum ada riwayat transaksi untuk siswa ini.</div>';
            return;
        }
        list.innerHTML = rows.map(function (it) {
            const isSetor = it.jenis === 'setor';
            return '<div class="ledger-item">'
                + '<div class="ledger-main"><b>' + (isSetor ? '➕ Setoran' : '➖ Penarikan') + ' (' + esc(it.tanggal) + ' ' + esc(it.waktu) + ')</b>'
                + '<small>' + (it.metode === 'scan_qr' ? '📷 Scan QR' : '✏️ Manual') + (it.keterangan ? ' • ' + esc(it.keterangan) : '') + ' • ' + esc(it.petugas_nama) + '</small></div>'
                + '<div class="ledger-right"><span class="badge-tx ' + (isSetor ? 'badge-setor' : 'badge-tarik') + '">' + (isSetor ? '+' : '-') + esc(it.nominal_fmt) + '</span></div>'
                + '</div>';
        }).join('');
    }

    window.renderHarianList = function (rows) {
        if (!harianList) return;
        if (!Array.isArray(rows) || !rows.length) {
            harianList.innerHTML = '<div style="color:#94a3b8;font-size:13px;">Belum ada transaksi tabungan hari ini.</div>';
            return;
        }
        harianList.innerHTML = rows.map(function (rh) {
            const isSetor = rh.jenis === 'setor';
            const bolehHapus = currentUserRole !== 'guru' || (parseInt(rh.petugas_id || 0, 10) === currentUserId && rh.tanggal === todayStr);
            const btnDel = bolehHapus
                ? '<button type="button" class="btn-danger-soft btn-hapus-tx" data-id="' + Number(rh.id_transaksi) + '">Hapus</button>'
                : '';
            return '<div class="ledger-item">'
                + '<div class="ledger-main"><b>' + esc(rh.nama_siswa) + ' <small style="display:inline;font-weight:600;color:#64748b;">(' + esc(rh.nama_kelas || '-') + ')</small></b>'
                + '<small>' + esc(rh.waktu) + ' • ' + (rh.metode === 'scan_qr' ? '📷 Scan QR' : '✏️ Manual') + (rh.keterangan ? ' • ' + esc(rh.keterangan) : '') + '</small></div>'
                + '<div class="ledger-right"><span class="badge-tx ' + (isSetor ? 'badge-setor' : 'badge-tarik') + '">' + (isSetor ? '+' : '-') + esc(rh.nominal_fmt) + '</span>' + btnDel + '</div>'
                + '</div>';
        }).join('');
    };

    window.lookupSiswaById = async function (idSiswa, silent) {
        if (!idSiswa) return;
        try {
            const res = await postTabungan({ aksi: 'scan_lookup', id_siswa: idSiswa });
            if (res.ok && res.siswa) {
                renderActiveSiswa(res.siswa);
                if (!silent) {
                    setBanner(true, 'Siswa dipilih: ' + res.siswa.nama_siswa, 'Saldo saat ini ' + res.siswa.saldo_fmt + '. Isi nominal lalu klik Simpan Transaksi.');
                }
            } else if (!silent) {
                setBanner(false, 'Siswa tidak ditemukan', res.message || 'Gagal memuat data siswa.');
            }
        } catch (e) {
            if (!silent) setBanner(false, 'Kesalahan jaringan', 'Tidak dapat memuat saldo siswa.');
        }
    };

    async function simpanTransaksiSiswa(idSiswa, metodeAksi, kodeQr) {
        const nom = parseNominalValue();
        if (nom <= 0) {
            playChime(false);
            setBanner(false, 'Nominal masih kosong', 'Pilih atau ketik nominal Rupiah terlebih dahulu.');
            nominalInput.focus();
            return;
        }
        sedangProses = true;
        btnSimpanSiswaAktif.disabled = true;
        btnSimpanCepatKanan.disabled = true;
        try {
            const payload = {
                aksi: metodeAksi,
                id_siswa: idSiswa || 0,
                kode: kodeQr || '',
                jenis: jenisAktif,
                nominal: nom,
                keterangan: keteranganInput ? keteranganInput.value.trim() : '',
                tanggal: tanggalInput ? tanggalInput.value : todayStr
            };
            const res = await postTabungan(payload);
            if (res.siswa) renderActiveSiswa(res.siswa);
            if (res.stats) updateKpi(res.stats);
            if (res.harian) renderHarianList(res.harian);

            if (res.ok && res.transaksi) {
                playChime(true);
                const t = res.transaksi;
                const badge = t.jenis === 'setor' ? '✅ Setoran Tersimpan' : '✅ Penarikan Tersimpan';
                setBanner(true, badge + ': ' + t.nama_siswa + ' (' + t.nominal_fmt + ')', 'Saldo baru: ' + t.saldo_fmt + ' (sebelumnya ' + Number(t.saldo_sebelum).toLocaleString('id-ID') + ')');
                if (kodeManual) kodeManual.value = '';
            } else {
                playChime(false);
                setBanner(false, 'Transaksi Gagal', res.message || 'Gagal menyimpan transaksi.');
            }
        } catch (e) {
            playChime(false);
            setBanner(false, 'Kesalahan koneksi', 'Server tidak merespons.');
        } finally {
            setTimeout(function () {
                sedangProses = false;
                btnSimpanSiswaAktif.disabled = false;
                btnSimpanCepatKanan.disabled = false;
            }, 650);
        }
    }

    async function handleQrInput(kode) {
        kode = String(kode || '').trim();
        if (!kode || sedangProses) return;

        const nowMs = Date.now();
        if (kode === lastQrCode && (nowMs - lastQrTime) < 2800) {
            return;
        }
        lastQrCode = kode;
        lastQrTime = nowMs;

        const nom = parseNominalValue();
        const autoSave = autoSaveCheck && autoSaveCheck.checked && nom > 0;

        if (autoSave) {
            setBanner(null, 'Memproses Scan QR...', 'Mencatat transaksi tabungan...');
            await simpanTransaksiSiswa(0, 'scan_catat', kode);
            return;
        }

        sedangProses = true;
        setBanner(null, 'Membaca QR Siswa...', 'Mengambil data saldo siswa...');
        try {
            const res = await postTabungan({ aksi: 'scan_lookup', kode: kode });
            if (res.ok && res.siswa) {
                playChime(true);
                activeMetode = 'scan_qr';
                renderActiveSiswa(res.siswa);
                setBanner(true, 'QR Dikenali: ' + res.siswa.nama_siswa, 'Saldo saat ini ' + res.siswa.saldo_fmt + '. Isi nominal lalu klik Simpan Transaksi.');
                if (kodeManual) kodeManual.value = '';
                nominalInput.focus();
            } else {
                playChime(false);
                setBanner(false, 'QR Tidak Dikenali', res.message || 'Pastikan QR berasal dari Kartu Siswa.');
            }
        } catch (e) {
            playChime(false);
            setBanner(false, 'Kesalahan koneksi', 'Gagal memeriksa QR.');
        } finally {
            setTimeout(function () { sedangProses = false; }, 650);
        }
    }

    btnCekKode.addEventListener('click', function () {
        lastQrCode = '';
        handleQrInput(kodeManual.value);
    });
    kodeManual.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            lastQrCode = '';
            handleQrInput(kodeManual.value);
        }
    });

    if (cariDropdown && pilihSiswaManual) {
        const allOptions = Array.from(pilihSiswaManual.options).slice(1).map(function (opt) {
            return { value: opt.value, text: opt.textContent };
        });
        cariDropdown.addEventListener('input', function () {
            const q = cariDropdown.value.trim().toLowerCase();
            const currentVal = pilihSiswaManual.value;
            pilihSiswaManual.innerHTML = '<option value="">-- Pilih Siswa --</option>';
            allOptions.forEach(function (item) {
                if (!q || item.text.toLowerCase().indexOf(q) !== -1) {
                    const opt = document.createElement('option');
                    opt.value = item.value;
                    opt.textContent = item.text;
                    if (item.value === currentVal) opt.selected = true;
                    pilihSiswaManual.appendChild(opt);
                }
            });
        });
        pilihSiswaManual.addEventListener('change', function () {
            const sid = parseInt(pilihSiswaManual.value || '0', 10);
            if (sid > 0) {
                activeMetode = 'manual';
                lookupSiswaById(sid, false);
            }
        });
    }

    btnSimpanSiswaAktif.addEventListener('click', function () {
        const sid = parseInt((pilihSiswaManual && pilihSiswaManual.value) || (activeSiswa && activeSiswa.id_siswa) || '0', 10);
        if (!sid) {
            setBanner(false, 'Siswa belum dipilih', 'Scan QR kartu siswa atau pilih nama siswa pada daftar.');
            return;
        }
        simpanTransaksiSiswa(sid, 'manual_catat', '');
    });

    btnSimpanCepatKanan.addEventListener('click', function () {
        const sid = activeSiswa ? parseInt(activeSiswa.id_siswa || '0', 10) : 0;
        if (!sid) {
            setBanner(false, 'Belum ada siswa aktif', 'Scan QR atau pilih siswa terlebih dahulu.');
            return;
        }
        simpanTransaksiSiswa(sid, activeMetode === 'scan_qr' ? 'scan_catat' : 'manual_catat', '');
    });

    if (preselectSiswa) {
        renderActiveSiswa(preselectSiswa);
        setBanner(true, 'Siswa siap ditransaksikan: ' + preselectSiswa.nama_siswa, 'Saldo saat ini ' + preselectSiswa.saldo_fmt + '. Pilih nominal lalu simpan.');
    }

    async function startScanner(cameraConfig) {
        if (typeof Html5Qrcode === 'undefined') {
            setBanner(false, 'Scanner QR belum siap', 'Library kamera belum termuat. Anda masih bisa memakai input kode / manual.');
            return;
        }
        try {
            if (!scanner) scanner = new Html5Qrcode('reader');
            if (scanner.isScanning) await scanner.stop();
            await scanner.start(
                cameraConfig,
                { fps: 10, qrbox: { width: 240, height: 240 } },
                function (decodedText) { handleQrInput(decodedText); },
                function () {}
            );
        } catch (err) {
            setBanner(false, 'Kamera tidak aktif', 'Izinkan akses kamera pada browser atau gunakan input manual / USB scanner.');
        }
    }

    if (typeof Html5Qrcode !== 'undefined') {
        Html5Qrcode.getCameras().then(function (list) {
            cameras = Array.isArray(list) ? list : [];
            if (cameras.length > 0) {
                const backIdx = cameras.findIndex(function (c) { return /back|rear|environment/i.test(c.label || ''); });
                camIdx = backIdx >= 0 ? backIdx : 0;
                startScanner(cameras[camIdx].id);
            } else {
                startScanner({ facingMode: 'environment' });
            }
        }).catch(function () {
            startScanner({ facingMode: 'environment' });
        });
    }

    if (btnSwitchCam) {
        btnSwitchCam.addEventListener('click', function () {
            if (cameras.length > 1) {
                camIdx = (camIdx + 1) % cameras.length;
                startScanner(cameras[camIdx].id);
            } else {
                startScanner({ facingMode: 'environment' });
            }
        });
    }
});
</script>
</body>
</html>
