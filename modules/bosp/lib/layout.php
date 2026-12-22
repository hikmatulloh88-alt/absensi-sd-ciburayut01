<?php
declare(strict_types=1);

/**
 * Bootstrap & Layout Bersama Modul BOSP Simpel OPS (SICIBU).
 */

function bosp_boot(bool $loadPdfParser = false): array
{
    require_once __DIR__ . '/../../../config/auth.php';
    wajib_login();
    wajib_role('Admin', 'Operator');
    require_once __DIR__ . '/../../../config/database.php';
    if (is_file(__DIR__ . '/../../../config/tahun_ajaran.php')) {
        require_once __DIR__ . '/../../../config/tahun_ajaran.php';
    }
    if (is_file(__DIR__ . '/../../../includes/ui_helper.php')) {
        require_once __DIR__ . '/../../../includes/ui_helper.php';
    }
    require_once __DIR__ . '/db.php';
    if ($loadPdfParser) {
        require_once __DIR__ . '/pdf_parser.php';
    }

    /** @var mysqli $koneksi */
    bosp_ensure_schema($koneksi);

    $school_id = function_exists('current_school_id') ? (int)current_school_id() : 1;
    $school_ctx = (isset($koneksi) && $koneksi instanceof mysqli && function_exists('app_current_school'))
        ? app_current_school($koneksi)
        : ['id' => $school_id, 'nama_aplikasi' => 'SICIBU', 'nama_sekolah' => 'SDN CIBURAYUT 01'];
    $schWhere = bosp_school_where('', $school_id);
    $kop = bosp_get_kop($koneksi, $school_id, $school_ctx);
    $cfg = bosp_get_setting($koneksi, $school_id, $school_ctx, $kop);

    if ($school_id <= 1 || ($kop['npsn_nomor'] ?? '') === '20201005') {
        bosp_seed_sikasi_accounts($koneksi, $school_id, true);
    }

    $tahun = max(2020, min(2050, (int)($_REQUEST['tahun'] ?? $cfg['tahun_anggaran'] ?: date('Y'))));
    $bulan = max(0, min(12, (int)($_REQUEST['bulan'] ?? 0)));
    $rawSrc = trim((string)($_REQUEST['sumber'] ?? 'Semua'));
    if ($rawSrc === '' || strcasecmp($rawSrc, 'Semua') === 0) {
        $sumber = 'Semua';
    } elseif (strcasecmp($rawSrc, 'Lainnya') === 0) {
        $sumber = 'Lainnya';
    } else {
        $sumber = bosp_normalize_sumber_dana($rawSrc);
    }

    $uid = (int)($_SESSION['user_id'] ?? 0);
    $pesan = '';
    $tipe = 'success';

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array((string)($_POST['aksi'] ?? ''), [
        'simpan_setting_ringkas', 'simpan_bank_ringkas', 'hapus_bank_ringkas', 'seed_sikasi_ringkas',
    ], true)) {
        if (!bosp_verify_csrf()) {
            $pesan = 'Sesi keamanan kedaluwarsa, silakan muat ulang halaman.';
            $tipe = 'error';
        } else {
            $aksiSys = (string)$_POST['aksi'];
            if ($aksiSys === 'simpan_setting_ringkas') {
                $sTa    = max(2020, min(2050, (int)($_POST['tahun_anggaran'] ?? $tahun)));
                $sBank  = mb_substr(trim((string)($_POST['nama_bank'] ?? 'Bank BJB')), 0, 120);
                $sCab   = mb_substr(trim((string)($_POST['cabang_bank'] ?? '')), 0, 120);
                $sRek   = mb_substr(trim((string)($_POST['no_rekening_sekolah'] ?? '')), 0, 60);
                $sNmRk  = mb_substr(trim((string)($_POST['nama_rekening_sekolah'] ?? '')), 0, 150);
                $sNpwp  = mb_substr(trim((string)($_POST['npwp_sekolah'] ?? '')), 0, 40);
                $kNama  = mb_substr(trim((string)($_POST['kepsek_nama'] ?? '')), 0, 150);
                $kNip   = mb_substr(trim((string)($_POST['kepsek_nip'] ?? '')), 0, 60);
                $bNama  = mb_substr(trim((string)($_POST['bendahara_nama'] ?? '')), 0, 150);
                $bNip   = mb_substr(trim((string)($_POST['bendahara_nip'] ?? '')), 0, 60);
                $oNama  = mb_substr(trim((string)($_POST['operator_nama'] ?? '')), 0, 150);
                $st = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO bosp_setting
                     (school_id, tahun_anggaran, nama_bank, cabang_bank, no_rekening_sekolah, nama_rekening_sekolah, npwp_sekolah, kepsek_nama, kepsek_nip, bendahara_nama, bendahara_nip, operator_nama)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       tahun_anggaran=VALUES(tahun_anggaran), nama_bank=VALUES(nama_bank), cabang_bank=VALUES(cabang_bank),
                       no_rekening_sekolah=VALUES(no_rekening_sekolah), nama_rekening_sekolah=VALUES(nama_rekening_sekolah),
                       npwp_sekolah=VALUES(npwp_sekolah), kepsek_nama=VALUES(kepsek_nama), kepsek_nip=VALUES(kepsek_nip),
                       bendahara_nama=VALUES(bendahara_nama), bendahara_nip=VALUES(bendahara_nip), operator_nama=VALUES(operator_nama)"
                );
                if ($st) {
                    mysqli_stmt_bind_param($st, 'iissssssssss', $school_id, $sTa, $sBank, $sCab, $sRek, $sNmRk, $sNpwp, $kNama, $kNip, $bNama, $bNip, $oNama);
                    if (mysqli_stmt_execute($st)) {
                        $cfg = bosp_get_setting($koneksi, $school_id, $school_ctx, $kop);
                        $tahun = $sTa;
                        $pesan = 'Data Pejabat & Rekening Sekolah berhasil disimpan.';
                    } else {
                        $pesan = 'Gagal menyimpan pengaturan sekolah.';
                        $tipe = 'error';
                    }
                    mysqli_stmt_close($st);
                }
            } elseif ($aksiSys === 'simpan_bank_ringkas') {
                $rKat  = in_array(($_POST['kategori'] ?? 'toko'), ['toko', 'ptk', 'jasa', 'lainnya'], true) ? (string)$_POST['kategori'] : 'toko';
                $rNama = mb_substr(trim((string)($_POST['nama_penerima'] ?? '')), 0, 160);
                $rJns  = ($_POST['jenis_transfer'] ?? '') === 'VA' ? 'VA' : 'Rekening Bank';
                $rBank = mb_substr(trim((string)($_POST['nama_bank'] ?? 'Bank BJB')), 0, 100);
                $rRek  = mb_substr(trim((string)($_POST['no_rekening'] ?? '')), 0, 60);
                $rAtas = mb_substr(trim((string)($_POST['atas_nama'] ?? '')), 0, 160);
                if ($rAtas === '' && $rRek !== '' && $rJns === 'Rekening Bank') $rAtas = $rNama;
                $rAlm  = mb_substr(trim((string)($_POST['alamat'] ?? '')), 0, 255);
                if ($rNama === '') {
                    $pesan = 'Nama Toko / Penerima wajib diisi.';
                    $tipe = 'error';
                } else {
                    $st = @mysqli_prepare($koneksi, "INSERT INTO bosp_rekanan (school_id, kategori, nama_penerima, jenis_transfer, nama_bank, no_rekening, atas_nama, alamat) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    if ($st) {
                        mysqli_stmt_bind_param($st, 'isssssss', $school_id, $rKat, $rNama, $rJns, $rBank, $rRek, $rAtas, $rAlm);
                        if (mysqli_stmt_execute($st)) {
                            $pesan = "Akun bank '{$rNama}' berhasil ditambahkan.";
                        }
                        mysqli_stmt_close($st);
                    }
                }
            } elseif ($aksiSys === 'hapus_bank_ringkas') {
                $delId = max(0, (int)($_POST['del_id_rekanan'] ?? 0));
                if ($delId > 0) {
                    @mysqli_query($koneksi, "DELETE FROM bosp_rekanan WHERE id_rekanan = $delId AND $schWhere LIMIT 1");
                    $pesan = 'Akun bank dihapus.';
                }
            } elseif ($aksiSys === 'seed_sikasi_ringkas') {
                $nAdd = bosp_seed_sikasi_accounts($koneksi, $school_id, false);
                $pesan = $nAdd > 0 ? "Berhasil memuat {$nAdd} akun SIKASI." : 'Semua akun SIKASI sudah tersimpan.';
            }
        }
    }

    $rekananList = [];
    try {
        $qr = @mysqli_query($koneksi, "SELECT * FROM bosp_rekanan WHERE $schWhere ORDER BY kategori ASC, nama_penerima ASC, id_rekanan ASC");
        if ($qr) {
            while ($rr = mysqli_fetch_assoc($qr)) $rekananList[] = $rr;
        }
    } catch (Throwable $ignored) {}

    return [
        'koneksi'     => $koneksi,
        'school_id'   => $school_id,
        'schWhere'    => $schWhere,
        'school_ctx'  => $school_ctx,
        'kop'         => $kop,
        'cfg'         => $cfg,
        'tahun'       => $tahun,
        'bulan'       => $bulan,
        'sumber'      => $sumber,
        'uid'         => $uid,
        'pesan'       => $pesan,
        'tipe'        => $tipe,
        'rekananList' => $rekananList,
    ];
}

function bosp_fetch_ptk_list(mysqli $db, int $school_id): array
{
    $sch = bosp_school_where('', $school_id);
    $list = [];
    try {
        $q = @mysqli_query($db, "SELECT id_guru, nama, nip, jabatan FROM guru WHERE status='Aktif' AND $sch ORDER BY nama ASC");
        if ($q) {
            while ($r = mysqli_fetch_assoc($q)) $list[] = $r;
        }
    } catch (Throwable $ignored) {}
    return $list;
}

function bosp_parse_id_csv(string $csv): array
{
    $out = [];
    foreach (explode(',', $csv) as $part) {
        $v = max(0, (int)trim($part));
        if ($v > 0) $out[$v] = $v;
    }
    return array_values($out);
}

function bosp_qs(array $ctx, array $overrides = []): string
{
    $params = [
        'tahun'  => $overrides['tahun'] ?? (int)$ctx['tahun'],
        'bulan'  => $overrides['bulan'] ?? (int)$ctx['bulan'],
        'sumber' => $overrides['sumber'] ?? (string)$ctx['sumber'],
    ];
    foreach ($overrides as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }
    return http_build_query($params);
}

function bosp_source_badge_class(string $src): string
{
    $norm = bosp_normalize_sumber_dana($src);
    if ($norm === 'BOSP Kinerja') return 'warn';
    if ($norm === 'BOSP Reguler') return 'info';
    if ($norm === 'SiLPA') return 'muted';
    return 'ok';
}

function bosp_render_top(array $ctx, string $activePage, string $heading, string $subtitle): void
{
    global $koneksi, $school_ctx, $school_id_ctx, $ta_rows, $ta_current, $theme_name, $custom_theme_web, $notif_rows, $notif_unread;
    $koneksi = $ctx['koneksi'];
    $school_ctx = $ctx['school_ctx'];
    $menu_aktif = 'bosp';
    $page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — ' . $heading;

    include __DIR__ . '/../../../includes/header.php';
    include __DIR__ . '/../../../includes/sidebar.php';

    $mainNav = [
        ['slug' => 'index', 'href' => 'index.php', 'label' => '1. 📂 Data Awal', 'title' => 'Upload BKU / RAPBS & Daftar Belanja'],
        ['slug' => 'si', 'href' => 'si.php', 'label' => '2. 💸 Buat SI', 'title' => 'Buat & Cetak Standing Instruction Bank'],
        ['slug' => 'spj', 'href' => 'spj.php', 'label' => '3. 🧾 Cetak SPJ', 'title' => 'Daftar Belanja & Cetak Paket SPJ'],
    ];
    $moreNav = [
        'stockopname' => ['href' => 'stockopname.php', 'label' => '📦 Stock Opname + TTD'],
        'honor'       => ['href' => 'honor.php', 'label' => '🎓 Honor Ekskul + TTD'],
    ];
    $isMoreActive = isset($moreNav[$activePage]);
    $moreTriggerLabel = $isMoreActive ? $moreNav[$activePage]['label'] : '📁 Lainnya';
    $srcOpts = [
        'Semua'        => 'Semua Sumber',
        'BOSP Reguler' => 'BOSP Reguler',
        'BOSP Kinerja' => 'BOSKIN (Kinerja)',
        'SiLPA'        => 'SiLPA',
        'Lainnya'      => 'Lainnya',
    ];
?>
<style>
.bs-wrap{max-width:1320px;margin:0 auto}
.bs-bar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px}
.bs-nav{display:inline-flex;flex-wrap:wrap;align-items:center;gap:5px;padding:5px;border-radius:14px;background:var(--play-glass,#fff);border:1px solid var(--play-border,rgba(148,163,184,.28));box-shadow:0 4px 14px rgba(15,23,42,.06)}
.bs-nav a,.bs-nav-more>summary{display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:10px;text-decoration:none;font-size:13px;font-weight:700;color:var(--play-muted,#475569);white-space:nowrap;transition:all .15s;border:0;background:transparent;cursor:pointer;user-select:none}
.bs-nav a:hover,.bs-nav-more>summary:hover{background:var(--play-accent-soft,rgba(37,99,235,.1));color:var(--play-text,#0f172a)}
.bs-nav a.active,.bs-nav-more.active>summary{background:var(--play-cta,linear-gradient(135deg,#2563eb,#0ea5e9));color:#fff!important;box-shadow:0 4px 12px rgba(37,99,235,.24)}
.bs-nav-more .bs-more-menu{left:0;right:auto;min-width:235px}
.bs-nav-more .bs-more-menu a,.bs-nav-more .bs-more-menu button{display:flex;align-items:center;gap:8px;width:100%;padding:9px 12px;border-radius:9px;font-size:13px;font-weight:700;text-decoration:none;border:0;background:transparent;color:var(--play-text,#0f172a);cursor:pointer;text-align:left}
.bs-nav-more .bs-more-menu a:hover,.bs-nav-more .bs-more-menu button:hover{background:var(--play-accent-soft,rgba(37,99,235,.1))}
.bs-nav-more .bs-more-menu a.active{background:rgba(37,99,235,.15);color:#2563eb}
.bs-more-sep{height:1px;background:var(--play-row-border,rgba(148,163,184,.25));margin:3px 0}

.bs-top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px}
.bs-top h1{margin:0 0 3px;font-size:21px;font-weight:800;color:var(--play-text,#0f172a)}
.bs-top p{margin:0;font-size:13px;color:var(--play-muted,#475569)}
.bs-filter{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.bs-filter .bs-fc{min-height:36px;padding:5px 10px;font-size:12.5px;font-weight:700;border-radius:10px}

.bs-subtabs{display:inline-flex;flex-wrap:wrap;gap:5px;padding:4px;border-radius:12px;background:rgba(148,163,184,.12);border:1px solid var(--play-row-border,rgba(148,163,184,.25))}
.bs-subtab{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:9px;border:0;background:transparent;color:var(--play-muted,#475569);font-family:inherit;font-size:13px;font-weight:700;cursor:pointer;text-decoration:none;transition:all .15s}
.bs-subtab:hover{color:var(--play-text,#0f172a);background:rgba(255,255,255,.45)}
.bs-subtab.active{background:#2563eb;color:#fff!important;box-shadow:0 3px 10px rgba(37,99,235,.22)}

.bs-adv{border:1px dashed var(--play-row-border,rgba(148,163,184,.35));border-radius:12px;padding:9px 13px;margin:10px 0;background:rgba(148,163,184,.05)}
.bs-adv>summary{cursor:pointer;font-size:12.5px;font-weight:700;color:var(--play-muted,#475569);user-select:none}
.bs-adv[open]>summary{margin-bottom:10px;color:var(--play-text,#0f172a)}

.bs-bulk-bar{display:none;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;padding:10px 14px;margin-bottom:10px;border-radius:12px;background:rgba(37,99,235,.12);border:1.5px solid rgba(56,189,248,.45)}
.bs-bulk-bar.show{display:flex}

.bs-card{background:var(--play-glass,#fff);border:1px solid var(--play-border,rgba(148,163,184,.3));border-radius:16px;padding:18px;margin-bottom:14px;box-shadow:var(--play-shadow,0 6px 20px rgba(15,35,70,.05))}
.bs-card h2{margin:0 0 10px;font-size:16px;font-weight:800;color:var(--play-text,#0f172a)}
.bs-grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.bs-grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}
.bs-grid4{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-bottom:12px}
.bs-stat{background:var(--play-glass,#fff);border:1.5px solid var(--play-border,rgba(148,163,184,.28));border-radius:14px;padding:11px 14px;transition:border-color .15s,transform .15s}
a.bs-stat:hover{border-color:#38bdf8;transform:translateY(-2px)}
.bs-stat.is-zero{opacity:.68}
.bs-stat.is-zero:hover{opacity:1}
.bs-stat small{display:block;font-size:11px;font-weight:800;text-transform:uppercase;color:var(--play-muted,#64748b);letter-spacing:.35px}
.bs-stat strong{display:block;font-size:17.5px;font-weight:800;margin-top:3px;color:var(--play-text,#0f172a)}
.bs-stat span{display:block;font-size:11.5px;color:var(--play-muted,#64748b);margin-top:2px;line-height:1.4}
.bs-field{margin-bottom:10px}
.bs-field label{display:block;font-size:12px;font-weight:700;margin-bottom:4px;color:var(--play-text,#334155)}
.bs-fc{width:100%;box-sizing:border-box;min-height:38px;padding:7px 10px;border-radius:10px;border:1px solid var(--play-row-border,#cbd5e1);background:var(--play-input-bg,#fff);color:var(--play-text,#0f172a);font-size:13px}
.bs-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:38px;padding:0 14px;border-radius:10px;border:1px solid transparent;font-size:13px;font-weight:700;cursor:pointer;text-decoration:none;background:#2563eb;color:#fff;white-space:nowrap}
.bs-btn:hover{filter:brightness(1.06)}
.bs-btn.save{background:#059669;color:#fff}
.bs-btn.print{background:#7c3aed;color:#fff}
.bs-btn.warn{background:#d97706;color:#fff}
.bs-btn.danger{background:#dc2626;color:#fff}
.bs-btn.muted{background:rgba(148,163,184,.16);color:var(--play-text,#334155);border-color:rgba(148,163,184,.35)}
.bs-btn.sm{min-height:30px;padding:0 10px;font-size:12px;border-radius:8px}
.bs-file-pick{position:relative;display:inline-flex;align-items:center;gap:8px;min-height:38px;padding:0 14px;border-radius:10px;background:#2563eb;color:#fff;font-size:13px;font-weight:700;cursor:pointer}
.bs-file-pick:hover{filter:brightness(1.06)}
.bs-file-pick input[type="file"]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}
.bs-more{position:relative;display:inline-block}
.bs-more summary{list-style:none;cursor:pointer}
.bs-more summary::-webkit-details-marker{display:none}
.bs-more-menu{position:absolute;right:0;top:calc(100% + 6px);z-index:50;min-width:220px;padding:7px;border-radius:13px;background:#ffffff;border:1px solid rgba(148,163,184,.35);box-shadow:0 14px 32px rgba(15,23,42,.22);display:flex;flex-direction:column;gap:5px}
.bs-more-menu .bs-btn{width:100%;justify-content:flex-start}
.bs-tbl-wrap{overflow-x:auto;border:1px solid var(--play-row-border,#e2e8f0);border-radius:12px}
.bs-tbl{width:100%;border-collapse:collapse;font-size:12.5px}
.bs-tbl th{background:rgba(148,163,184,.12);padding:9px 10px;text-align:left;font-weight:800;border-bottom:1px solid var(--play-row-border,#e2e8f0);white-space:nowrap}
.bs-tbl td{padding:8px 10px;border-bottom:1px solid var(--play-row-border,#f1f5f9);vertical-align:middle}
.bs-tbl tr:last-child td{border-bottom:none}
.bs-num{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}
.bs-pill{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:700}
.bs-pill.ok{background:rgba(16,185,129,.16);color:#047857}
.bs-pill.info{background:rgba(37,99,235,.15);color:#1d4ed8}
.bs-pill.warn{background:rgba(245,158,11,.18);color:#b45309}
.bs-pill.muted{background:rgba(100,116,139,.16);color:#475569}
.bs-alert{padding:11px 14px;border-radius:12px;margin-bottom:14px;font-size:13px;font-weight:600;border:1px solid transparent}
.bs-alert.success{background:rgba(16,185,129,.15);color:#065f46;border-color:rgba(16,185,129,.35)}
.bs-alert.error{background:rgba(239,68,68,.15);color:#991b1b;border-color:rgba(239,68,68,.35)}
.bs-drop{border:2px dashed rgba(56,189,248,.5);border-radius:14px;padding:14px 16px;background:rgba(37,99,235,.05);display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px}
.bs-summary{background:rgba(37,99,235,.08);border:1px solid rgba(37,99,235,.25);border-radius:12px;padding:11px 14px;margin:10px 0;font-size:13px}
.bs-rkas-locked{background:rgba(250,204,21,.18)!important}
.bs-modal-bg{position:fixed;inset:0;background:rgba(2,6,23,.68);backdrop-filter:blur(4px);z-index:9999;display:none;align-items:center;justify-content:center;padding:16px}
.bs-modal-bg.open{display:flex}
.bs-modal{background:#ffffff;color:var(--play-text,#0f172a);border-radius:16px;max-width:860px;width:100%;max-height:90vh;overflow:auto;padding:20px;box-shadow:0 24px 60px rgba(0,0,0,.4);border:1px solid var(--play-border,rgba(148,163,184,.3))}

/* Dark Theme (Cyber & Neon) High-Contrast Polish */
html[data-ui-theme="cyber"] .bs-nav,html[data-theme="cyber"] .bs-nav,
html[data-ui-theme="neon"] .bs-nav,html[data-theme="neon"] .bs-nav{background:rgba(15,28,48,.86);border-color:rgba(0,229,255,.26)}
html[data-ui-theme="cyber"] .bs-nav a,html[data-theme="cyber"] .bs-nav a,
html[data-ui-theme="neon"] .bs-nav a,html[data-theme="neon"] .bs-nav a,
html[data-ui-theme="cyber"] .bs-nav-more>summary,html[data-theme="cyber"] .bs-nav-more>summary,
html[data-ui-theme="neon"] .bs-nav-more>summary,html[data-theme="neon"] .bs-nav-more>summary{color:#cbd5e1}
html[data-ui-theme="cyber"] .bs-nav a:hover,html[data-theme="cyber"] .bs-nav a:hover,
html[data-ui-theme="neon"] .bs-nav a:hover,html[data-theme="neon"] .bs-nav a:hover,
html[data-ui-theme="cyber"] .bs-nav-more>summary:hover,html[data-theme="cyber"] .bs-nav-more>summary:hover,
html[data-ui-theme="neon"] .bs-nav-more>summary:hover,html[data-theme="neon"] .bs-nav-more>summary:hover{background:rgba(0,229,255,.12);color:#fff}
html[data-ui-theme="cyber"] .bs-more-menu,html[data-theme="cyber"] .bs-more-menu,
html[data-ui-theme="neon"] .bs-more-menu,html[data-theme="neon"] .bs-more-menu,
html[data-ui-theme="cyber"] .bs-modal,html[data-theme="cyber"] .bs-modal,
html[data-ui-theme="neon"] .bs-modal,html[data-theme="neon"] .bs-modal{background:#0d1b30;border-color:rgba(0,229,255,.32);color:#f1f5f9}
html[data-ui-theme="cyber"] .bs-nav-more .bs-more-menu a,html[data-theme="cyber"] .bs-nav-more .bs-more-menu a,
html[data-ui-theme="neon"] .bs-nav-more .bs-more-menu a,html[data-theme="neon"] .bs-nav-more .bs-more-menu a,
html[data-ui-theme="cyber"] .bs-nav-more .bs-more-menu button,html[data-theme="cyber"] .bs-nav-more .bs-more-menu button,
html[data-ui-theme="neon"] .bs-nav-more .bs-more-menu button,html[data-theme="neon"] .bs-nav-more .bs-more-menu button{color:#e2e8f0}
html[data-ui-theme="cyber"] .bs-nav-more .bs-more-menu a.active,html[data-theme="cyber"] .bs-nav-more .bs-more-menu a.active,
html[data-ui-theme="neon"] .bs-nav-more .bs-more-menu a.active,html[data-theme="neon"] .bs-nav-more .bs-more-menu a.active{background:rgba(0,229,255,.18);color:#38bdf8}
html[data-ui-theme="cyber"] .bs-subtabs,html[data-theme="cyber"] .bs-subtabs,
html[data-ui-theme="neon"] .bs-subtabs,html[data-theme="neon"] .bs-subtabs{background:rgba(15,28,48,.75);border-color:rgba(0,229,255,.22)}
html[data-ui-theme="cyber"] .bs-subtab,html[data-theme="cyber"] .bs-subtab,
html[data-ui-theme="neon"] .bs-subtab,html[data-theme="neon"] .bs-subtab{color:#cbd5e1}
html[data-ui-theme="cyber"] .bs-subtab:hover,html[data-theme="cyber"] .bs-subtab:hover,
html[data-ui-theme="neon"] .bs-subtab:hover,html[data-theme="neon"] .bs-subtab:hover{background:rgba(0,229,255,.12);color:#fff}
html[data-ui-theme="cyber"] .bs-pill.ok,html[data-theme="cyber"] .bs-pill.ok,
html[data-ui-theme="neon"] .bs-pill.ok,html[data-theme="neon"] .bs-pill.ok{background:rgba(16,185,129,.22);color:#6ee7b7}
html[data-ui-theme="cyber"] .bs-pill.info,html[data-theme="cyber"] .bs-pill.info,
html[data-ui-theme="neon"] .bs-pill.info,html[data-theme="neon"] .bs-pill.info{background:rgba(56,189,248,.2);color:#7dd3fc}
html[data-ui-theme="cyber"] .bs-pill.warn,html[data-theme="cyber"] .bs-pill.warn,
html[data-ui-theme="neon"] .bs-pill.warn,html[data-theme="neon"] .bs-pill.warn{background:rgba(245,158,11,.22);color:#fcd34d}
html[data-ui-theme="cyber"] .bs-pill.muted,html[data-theme="cyber"] .bs-pill.muted,
html[data-ui-theme="neon"] .bs-pill.muted,html[data-theme="neon"] .bs-pill.muted{background:rgba(148,163,184,.22);color:#cbd5e1}
html[data-ui-theme="cyber"] .bs-alert.success,html[data-theme="cyber"] .bs-alert.success,
html[data-ui-theme="neon"] .bs-alert.success,html[data-theme="neon"] .bs-alert.success{background:rgba(16,185,129,.18);color:#a7f3d0;border-color:rgba(16,185,129,.4)}
html[data-ui-theme="cyber"] .bs-alert.error,html[data-theme="cyber"] .bs-alert.error,
html[data-ui-theme="neon"] .bs-alert.error,html[data-theme="neon"] .bs-alert.error{background:rgba(244,63,94,.2);color:#fecdd3;border-color:rgba(244,63,94,.45)}
@media (max-width:900px){.bs-grid2,.bs-grid3{grid-template-columns:1fr}}
</style>

<main class="main-content">
<div class="bs-wrap">
  <div class="bs-bar">
    <nav class="bs-nav" aria-label="Menu Utama BOSP">
      <?php foreach ($mainNav as $nv): ?>
        <a href="<?= bosp_h($nv['href'] . '?' . bosp_qs($ctx)); ?>" class="<?= $activePage === $nv['slug'] ? 'active' : ''; ?>" title="<?= bosp_h($nv['title']); ?>"<?= $activePage === $nv['slug'] ? ' aria-current="page"' : ''; ?>>
          <?= $nv['label']; ?>
        </a>
      <?php endforeach; ?>
      <details class="bs-more bs-nav-more <?= $isMoreActive ? 'active' : ''; ?>" id="bospNavMore">
        <summary><?= $moreTriggerLabel; ?> ▾</summary>
        <div class="bs-more-menu">
          <?php foreach ($moreNav as $mSlug => $mItem): ?>
            <a href="<?= bosp_h($mItem['href'] . '?' . bosp_qs($ctx)); ?>" class="<?= $activePage === $mSlug ? 'active' : ''; ?>">
              <?= $mItem['label']; ?>
            </a>
          <?php endforeach; ?>
          <div class="bs-more-sep"></div>
          <button type="button" id="btnOpenMasterModal">⚙️ Pejabat &amp; Rekening Bank (<?= count($ctx['rekananList']); ?>)</button>
        </div>
      </details>
    </nav>

    <form method="get" class="bs-filter">
      <select class="bs-fc" name="tahun" onchange="this.form.submit()" aria-label="Tahun Anggaran" title="Tahun Anggaran BOSP" style="width:98px">
        <?php for ($y = (int)date('Y') + 1; $y >= 2023; $y--): ?>
          <option value="<?= $y; ?>" <?= (int)$ctx['tahun'] === $y ? 'selected' : ''; ?>>TA <?= $y; ?></option>
        <?php endfor; ?>
      </select>
      <select class="bs-fc" name="bulan" onchange="this.form.submit()" aria-label="Filter Bulan" style="width:132px">
        <option value="0" <?= (int)$ctx['bulan'] === 0 ? 'selected' : ''; ?>>Semua Bulan</option>
        <?php for ($m = 1; $m <= 12; $m++): ?>
          <option value="<?= $m; ?>" <?= (int)$ctx['bulan'] === $m ? 'selected' : ''; ?>><?= bosp_h(bosp_bulan_nama($m)); ?></option>
        <?php endfor; ?>
      </select>
      <select class="bs-fc" name="sumber" onchange="this.form.submit()" aria-label="Sumber Dana" style="width:148px">
        <?php foreach ($srcOpts as $sKey => $sLabel): ?>
          <option value="<?= bosp_h($sKey); ?>" <?= $ctx['sumber'] === $sKey ? 'selected' : ''; ?>><?= bosp_h($sLabel); ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <div class="bs-top" id="bospPageHeader">
    <div>
      <h1><?= bosp_h($heading); ?></h1>
      <p><?= bosp_h($subtitle); ?></p>
    </div>
  </div>

  <?php if ($ctx['pesan'] !== ''): ?>
    <div class="bs-alert <?= $ctx['tipe'] === 'error' ? 'error' : 'success'; ?>"><?= bosp_h($ctx['pesan']); ?></div>
  <?php endif; ?>
<?php
}

function bosp_render_bottom(array $ctx): void
{
    $cfg = $ctx['cfg'];
    $qs = bosp_qs($ctx);
    $rekananList = $ctx['rekananList'];
?>
</div><!-- /.bs-wrap -->
</main>

<!-- Modal Ringkas Pejabat Sekolah & List Akun Bank -->
<div class="bs-modal-bg" id="masterModalBg">
  <div class="bs-modal">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;gap:10px">
      <strong style="font-size:16px">⚙️ Pengaturan Pejabat Sekolah &amp; Daftar Rekening Bank</strong>
      <button type="button" class="bs-btn muted sm" id="btnCloseMasterModal">✕ Tutup</button>
    </div>

    <div class="bs-grid2">
      <form method="post" action="?<?= bosp_h($qs); ?>" style="border:1px solid var(--play-row-border,#e2e8f0);border-radius:12px;padding:12px">
        <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
        <input type="hidden" name="aksi" value="simpan_setting_ringkas">
        <strong style="font-size:13.5px;display:block;margin-bottom:8px">🏫 Pejabat &amp; Rekening Sekolah</strong>
        <div class="bs-grid2">
          <div class="bs-field"><label>Tahun Anggaran</label><input class="bs-fc" type="number" name="tahun_anggaran" value="<?= (int)$ctx['tahun']; ?>"></div>
          <div class="bs-field"><label>Nama Bank Sekolah</label><input class="bs-fc" name="nama_bank" value="<?= bosp_h($cfg['nama_bank']); ?>"></div>
        </div>
        <div class="bs-grid2">
          <div class="bs-field"><label>Cabang Bank</label><input class="bs-fc" name="cabang_bank" value="<?= bosp_h($cfg['cabang_bank']); ?>"></div>
          <div class="bs-field"><label>No. Rekening Sekolah</label><input class="bs-fc" name="no_rekening_sekolah" value="<?= bosp_h($cfg['no_rekening_sekolah']); ?>"></div>
        </div>
        <div class="bs-grid2">
          <div class="bs-field"><label>Nama Rekening Sekolah</label><input class="bs-fc" name="nama_rekening_sekolah" value="<?= bosp_h($cfg['nama_rekening_sekolah']); ?>"></div>
          <div class="bs-field"><label>NPWP Sekolah</label><input class="bs-fc" name="npwp_sekolah" value="<?= bosp_h($cfg['npwp_sekolah']); ?>"></div>
        </div>
        <div class="bs-grid2">
          <div class="bs-field"><label>Nama Kepala Sekolah</label><input class="bs-fc" name="kepsek_nama" value="<?= bosp_h($cfg['kepsek_nama']); ?>"></div>
          <div class="bs-field"><label>NIP Kepala Sekolah</label><input class="bs-fc" name="kepsek_nip" value="<?= bosp_h($cfg['kepsek_nip']); ?>"></div>
        </div>
        <div class="bs-grid2">
          <div class="bs-field"><label>Nama Bendahara</label><input class="bs-fc" name="bendahara_nama" value="<?= bosp_h($cfg['bendahara_nama']); ?>"></div>
          <div class="bs-field"><label>NIP Bendahara</label><input class="bs-fc" name="bendahara_nip" value="<?= bosp_h($cfg['bendahara_nip']); ?>"></div>
        </div>
        <div class="bs-field"><label>Nama Operator</label><input class="bs-fc" name="operator_nama" value="<?= bosp_h($cfg['operator_nama']); ?>"></div>
        <button type="submit" class="bs-btn save" style="width:100%">💾 Simpan Pejabat &amp; Rekening</button>
      </form>

      <div style="border:1px solid var(--play-row-border,#e2e8f0);border-radius:12px;padding:12px">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;margin-bottom:8px">
          <strong style="font-size:13.5px">🏦 Tambah / Kelola Bank (<?= count($rekananList); ?>)</strong>
          <form method="post" action="?<?= bosp_h($qs); ?>" style="margin:0">
            <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
            <input type="hidden" name="aksi" value="seed_sikasi_ringkas">
            <button type="submit" class="bs-btn muted sm" title="Muat 42 preset SIKASI yang belum ada">📥 Preset SIKASI</button>
          </form>
        </div>
        <form method="post" action="?<?= bosp_h($qs); ?>" style="margin-bottom:10px">
          <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
          <input type="hidden" name="aksi" value="simpan_bank_ringkas">
          <div class="bs-grid2">
            <div class="bs-field"><label>Nama Toko / Penerima *</label><input class="bs-fc" name="nama_penerima" required placeholder="Mis: Toko ATK / Nama Guru"></div>
            <div class="bs-field"><label>Kategori</label>
              <select class="bs-fc" name="kategori">
                <option value="toko">Toko / Penyedia</option>
                <option value="ptk">Guru / Pembina PTK</option>
                <option value="jasa">Jasa / Lainnya</option>
              </select>
            </div>
          </div>
          <div class="bs-grid3">
            <div class="bs-field"><label>Bank</label><input class="bs-fc" name="nama_bank" value="Bank BJB"></div>
            <div class="bs-field"><label>Jenis</label>
              <select class="bs-fc" name="jenis_transfer"><option value="Rekening Bank">Rekening</option><option value="VA">VA SIPLah</option></select>
            </div>
            <div class="bs-field"><label>No. Rekening / VA</label><input class="bs-fc" name="no_rekening" placeholder="0123..."></div>
          </div>
          <div class="bs-grid2">
            <div class="bs-field"><label>a.n. Rekening</label><input class="bs-fc" name="atas_nama" placeholder="Opsional"></div>
            <div class="bs-field"><label>Alamat</label><input class="bs-fc" name="alamat" placeholder="Opsional"></div>
          </div>
          <button type="submit" class="bs-btn" style="width:100%">➕ Tambah ke Daftar Bank</button>
        </form>

        <input type="search" id="masterBankFilter" class="bs-fc" style="min-height:32px;font-size:12px;margin-bottom:6px" placeholder="🔍 Cari nama / rekening di daftar...">
        <div style="max-height:220px;overflow:auto;border:1px solid var(--play-row-border,#e2e8f0);border-radius:10px">
          <table class="bs-tbl" style="font-size:11.5px" id="masterBankTable">
            <tbody>
              <?php foreach ($rekananList as $rk): ?>
                <tr data-bk-search="<?= bosp_h(strtolower($rk['nama_penerima'] . ' ' . $rk['no_rekening'] . ' ' . $rk['atas_nama'])); ?>">
                  <td><strong><?= bosp_h($rk['nama_penerima']); ?></strong><br><small><?= bosp_h($rk['nama_bank'] . ' · ' . $rk['no_rekening']); ?></small></td>
                  <td style="width:42px;text-align:right">
                    <form method="post" action="?<?= bosp_h($qs); ?>" style="margin:0" onsubmit="return confirm('Hapus akun ini?')">
                      <input type="hidden" name="csrf_token" value="<?= bosp_h(bosp_csrf_token()); ?>">
                      <input type="hidden" name="aksi" value="hapus_bank_ringkas">
                      <input type="hidden" name="del_id_rekanan" value="<?= (int)$rk['id_rekanan']; ?>">
                      <button type="submit" class="bs-btn danger sm">✕</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
window.BOSP_CSRF = <?= json_encode(bosp_csrf_token(), JSON_UNESCAPED_UNICODE); ?>;
window.bospEsc = function (s) {
    return String(s || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
};
window.bospFmtRp = function (n) {
    var v = parseInt(n || 0, 10) || 0;
    return (v < 0 ? '-Rp ' : 'Rp ') + Math.abs(v).toLocaleString('id-ID');
};
window.bospBulanNama = function (b) {
    var m = ['Tahunan', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return m[parseInt(b || 0, 10)] || 'Tahunan';
};
window.bospEnsurePdfJs = function () {
    if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
    if (window._bospPdfJsWait) return window._bospPdfJsWait;
    window._bospPdfJsWait = new Promise(function (resolve, reject) {
        var sc = document.createElement('script');
        sc.src = '/absensi_sd/assets/js/pdf.min.js';
        sc.onload = function () {
            if (window.pdfjsLib) resolve(window.pdfjsLib);
            else reject(new Error('Library PDF.js gagal dimuat.'));
        };
        sc.onerror = function () { reject(new Error('Gagal memuat /assets/js/pdf.min.js.')); };
        document.head.appendChild(sc);
    });
    return window._bospPdfJsWait;
};
window.bospExtractPdfPages = async function (file, targetWidth) {
    await window.bospEnsurePdfJs();
    var tgtW = typeof targetWidth === 'number' ? targetWidth : 0;
    pdfjsLib.GlobalWorkerOptions.workerSrc = '/absensi_sd/assets/js/pdf.worker.min.js';
    var ab = await file.arrayBuffer();
    var pdf = await pdfjsLib.getDocument({ data: new Uint8Array(ab) }).promise;
    var pages = [];
    for (var p = 1; p <= pdf.numPages; p++) {
        var page = await pdf.getPage(p);
        var vp = page.getViewport({ scale: 1.0 });
        var xScale = (tgtW > 0 && vp.width >= 700 && Math.abs(vp.width - tgtW) >= 40) ? (tgtW / vp.width) : 1.0;
        var tc = await page.getTextContent();
        var items = [];
        (tc.items || []).forEach(function (it) {
            var s = String(it.str || '').replace(/\s+/g, ' ').trim();
            if (!s) return;
            var tr = pdfjsLib.Util.transform(vp.transform, it.transform);
            items.push({
                x: Math.round(tr[4] * xScale * 10) / 10,
                y: Math.round((vp.height - tr[5]) * 10) / 10,
                t: s
            });
        });
        items.sort(function (a, b) {
            if (Math.abs(b.y - a.y) > 2.2) return b.y - a.y;
            return a.x - b.x;
        });
        var rows = [];
        items.forEach(function (it) {
            var placed = false;
            for (var i = 0; i < rows.length; i++) {
                if (Math.abs(rows[i].y - it.y) <= 2.4) {
                    rows[i].cells.push(it);
                    placed = true;
                    break;
                }
            }
            if (!placed) rows.push({ y: it.y, cells: [it] });
        });
        pages.push(rows);
    }
    return pages;
};
window.bospBindBulkTable = function (cfg) {
    var chkAll = document.getElementById(cfg.checkAllId);
    var btn = document.getElementById(cfg.btnDelId);
    var form = document.getElementById(cfg.formId);
    var idsInp = document.getElementById(cfg.idsInpId);
    if (!btn || !form || !idsInp) return null;
    var armed = false, timer = null;

    function resetArm() {
        armed = false;
        if (timer) { clearTimeout(timer); timer = null; }
        btn.style.background = '#dc2626';
    }
    function sync() {
        resetArm();
        var allRows = Array.prototype.slice.call(document.querySelectorAll(cfg.rowSel));
        var checked = allRows.filter(function (c) { return c.checked; });
        var ids = checked.map(function (c) { return c.value; });
        idsInp.value = ids.join(',');
        btn.disabled = ids.length === 0;
        btn.style.display = ids.length === 0 ? 'none' : '';
        btn.textContent = (cfg.label || '🗑️ Hapus Terpilih') + ' (' + ids.length + ')';
        if (chkAll) {
            var vis = allRows.filter(function (c) {
                var tr = c.closest('tr');
                return !tr || tr.style.display !== 'none';
            });
            chkAll.checked = vis.length > 0 && vis.every(function (c) { return c.checked; });
        }
        if (typeof cfg.onChange === 'function') cfg.onChange(checked);
    }
    chkAll?.addEventListener('change', function () {
        var on = chkAll.checked;
        document.querySelectorAll(cfg.rowSel).forEach(function (c) {
            var tr = c.closest('tr');
            if (!tr || tr.style.display !== 'none') c.checked = on;
        });
        sync();
    });
    document.querySelectorAll(cfg.rowSel).forEach(function (c) {
        c.addEventListener('change', sync);
    });
    btn.addEventListener('click', function () {
        var cnt = (idsInp.value ? idsInp.value.split(',').length : 0);
        if (!cnt) return;
        if (!armed) {
            armed = true;
            btn.textContent = '⚠️ Klik Sekali Lagi: Hapus ' + cnt + ' Item!';
            btn.style.background = '#991b1b';
            timer = setTimeout(function () { sync(); }, 5000);
            return;
        }
        if (timer) clearTimeout(timer);
        btn.disabled = true;
        btn.textContent = '⏳ Menghapus...';
        form.submit();
    });
    sync();
    return { sync: sync };
};
(function () {
    var mBg = document.getElementById('masterModalBg');
    document.getElementById('btnOpenMasterModal')?.addEventListener('click', function () {
        document.getElementById('bospNavMore')?.removeAttribute('open');
        mBg?.classList.add('open');
    });
    document.getElementById('btnCloseMasterModal')?.addEventListener('click', function () { mBg?.classList.remove('open'); });
    mBg?.addEventListener('click', function (e) { if (e.target === mBg) mBg.classList.remove('open'); });
    document.getElementById('masterBankFilter')?.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('#masterBankTable tr[data-bk-search]').forEach(function (tr) {
            tr.style.display = (!q || (tr.getAttribute('data-bk-search') || '').indexOf(q) !== -1) ? '' : 'none';
        });
    });
    document.addEventListener('click', function (e) {
        document.querySelectorAll('details.bs-more[open]').forEach(function (det) {
            if (!det.contains(e.target)) det.removeAttribute('open');
        });
    });
})();
</script>
</body>
</html>
<?php
}
