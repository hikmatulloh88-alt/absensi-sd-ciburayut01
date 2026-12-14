<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/guru_access.php";
require_once "../../includes/ui_helper.php";


$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_sekolah' => 'SDN CIBURAYUT 01', 'nama_aplikasi' => 'SICIBU', 'tagline_aplikasi' => 'Sistem Informasi Cerdas Administrasi & Buku Induk', 'kecamatan' => 'Cigombong', 'kabupaten_kota' => 'Bogor', 'npsn' => '20201005', 'logo_sekolah' => ''];
$nama_sekolah_kartu = strtoupper(trim((string)($school_ctx['nama_sekolah'] ?? 'SDN CIBURAYUT 01'))) ?: 'SDN CIBURAYUT 01';
$nama_app_kartu = strtoupper(trim((string)($school_ctx['nama_aplikasi'] ?? 'SICIBU'))) ?: 'SICIBU';
$tagline_kartu = trim((string)($school_ctx['tagline_aplikasi'] ?? '')) ?: 'Sistem Informasi Cerdas Administrasi & Buku Induk';
$npsn_kartu = trim((string)($school_ctx['npsn'] ?? '20201005')) ?: '20201005';
$qr_prefix_kartu = trim((string)preg_replace('/[^A-Z0-9]+/', '-', $nama_sekolah_kartu), '-') ?: 'SDN-CIBURAYUT-01';
$kab_kartu = trim((string)($school_ctx['kabupaten_kota'] ?? ''));
$sub_parts = array_filter([
    !empty($school_ctx['kecamatan']) ? (stripos(trim((string)$school_ctx['kecamatan']), 'kec') === 0 ? trim((string)$school_ctx['kecamatan']) : 'Kec. ' . trim((string)$school_ctx['kecamatan'])) : '',
    $kab_kartu !== '' ? ((stripos($kab_kartu, 'kab') === 0 || stripos($kab_kartu, 'kota') === 0) ? $kab_kartu : 'Kab. ' . $kab_kartu) : '',
]);
$alamat_singkat_kartu = $sub_parts ? implode(' • ', $sub_parts) : 'NPSN ' . $npsn_kartu;

/* Utamakan emblem transparan SICIBU (tanpa kotak putih), lalu fallback logo_sicibu.png / logo sekolah */
$logo_sicibu_url = '';
$logo_rel_cfg = ltrim(str_replace('\\', '/', trim((string)($school_ctx['logo_sekolah'] ?? ''))), '/');
if (is_file(__DIR__ . '/../../assets/img/logo_sicibu_icon.png')) {
    $logo_sicibu_url = '../../assets/img/logo_sicibu_icon.png';
} elseif (is_file(__DIR__ . '/../../assets/img/logo_sicibu.png')) {
    $logo_sicibu_url = '../../assets/img/logo_sicibu.png';
} elseif ($logo_rel_cfg !== '' && is_file(__DIR__ . '/../../' . $logo_rel_cfg)) {
    $logo_sicibu_url = '../../' . $logo_rel_cfg;
}

$mode_raw = strtolower(trim((string)($_GET['mode'] ?? 'siswa')));
$mode = in_array($mode_raw, ['guru', 'ptk'], true) ? 'guru' : 'siswa';
$sides_raw = strtolower(trim((string)($_GET['sides'] ?? 'both')));
$sides = ($sides_raw === 'front') ? 'front' : 'both';
$menu_aktif = 'kartu';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — ' . ($mode === 'guru' ? 'Cetak Kartu Absensi Guru & PTK' : 'Cetak Kartu Absensi Siswa');

function h($v){
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/* Tahun ajaran aktif */
$tahun = null;
try {
    $q_tahun = @mysqli_query(
        $koneksi,
        "SELECT tahun_ajaran, semester
         FROM tahun_ajaran
         ORDER BY aktif DESC, id_tahun_ajaran DESC
         LIMIT 1"
    );
    if ($q_tahun) {
        $tahun = mysqli_fetch_assoc($q_tahun);
    }
} catch (Throwable $e) {
}

/* Cek apakah tabel siswa sudah memiliki kolom foto */
$kolom_siswa = [];
try {
    $q_cols = @mysqli_query($koneksi, "SHOW COLUMNS FROM siswa");
    if ($q_cols) {
        while ($c = mysqli_fetch_assoc($q_cols)) {
            $kolom_siswa[] = $c['Field'];
        }
    }
} catch (Throwable $e) {
}
$punya_foto = in_array('foto', $kolom_siswa, true);

/* Filter */
$cari = trim($_GET['cari'] ?? '');
$id_kelas = (int)($_GET['id_kelas'] ?? 0);
if ($mode === 'siswa' && guru_access_aktif()) {
    if ($id_kelas <= 0) { $ids = guru_kelas_ids($koneksi); $id_kelas = (int)($ids[0] ?? 0); }
    guru_wajib_kelas($koneksi, $id_kelas);
}

/* Kelas */
$kelas = [];
if ($mode === 'siswa') {
    try {
        $q_kelas = @mysqli_query(
            $koneksi,
            "SELECT id_kelas, nama_kelas, tingkat
             FROM kelas
             WHERE school_id = $school_id" . guru_scope_sql($koneksi,'kelas','id_kelas') . "
             ORDER BY tingkat ASC, nama_kelas ASC"
        );
        if ($q_kelas) {
            while ($r = mysqli_fetch_assoc($q_kelas)) {
                $kelas[] = $r;
            }
        }
    } catch (Throwable $e) {
    }
}

/* Data kartu sesuai mode (Siswa vs Guru & PTK) */
$daftar = [];
$daftar_guru = [];

if ($mode === 'siswa') {
    $where = ["s.status_siswa = 'Aktif'", "s.school_id = $school_id"];
    if (guru_access_aktif()) $where[] = 's.id_kelas IN ('.implode(',',array_map('intval',guru_kelas_ids($koneksi))).')';

    if ($id_kelas > 0) {
        $where[] = "s.id_kelas = " . $id_kelas;
    }

    $params = [];
    $types = '';
    if ($cari !== '') {
        $where[] = "(s.nama_siswa LIKE ? OR s.nis LIKE ? OR s.nisn LIKE ?)";
        $like = '%' . $cari . '%';
        $params = [$like, $like, $like];
        $types = 'sss';
    }

    $where_sql = implode(' AND ', $where);

    $select = "s.id_siswa, s.nis, s.nisn, s.nama_siswa, s.jenis_kelamin,
               k.nama_kelas, k.tingkat";
    if ($punya_foto) {
        $select .= ", s.foto";
    }

    $sql_kartu = "SELECT $select
         FROM siswa s
         LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
         WHERE $where_sql
         ORDER BY k.tingkat ASC, k.nama_kelas ASC, s.nama_siswa ASC";
    try {
        $q_siswa = false;
        if ($types !== '') {
            $st_k = @mysqli_prepare($koneksi, $sql_kartu);
            if ($st_k) {
                mysqli_stmt_bind_param($st_k, $types, ...$params);
                if (mysqli_stmt_execute($st_k)) $q_siswa = mysqli_stmt_get_result($st_k);
                mysqli_stmt_close($st_k);
            }
        } else {
            $q_siswa = @mysqli_query($koneksi, $sql_kartu);
        }

        if ($q_siswa) {
            while ($r = mysqli_fetch_assoc($q_siswa)) {
                $daftar[] = $r;
            }
        }
    } catch (Throwable $e) {
    }
} else {
    /* Mode Kartu Guru & Tendik (PTK): gabungkan data aktif dari tabel guru dan users */
    $gcols = [];
    try {
        $qgc = @mysqli_query($koneksi, "SHOW COLUMNS FROM guru");
        if ($qgc) while ($c = mysqli_fetch_assoc($qgc)) $gcols[$c['Field']] = true;
    } catch (Throwable $e) {
    }

    $ucols = [];
    try {
        $quc = @mysqli_query($koneksi, "SHOW COLUMNS FROM users");
        if ($quc) while ($c = mysqli_fetch_assoc($quc)) $ucols[$c['Field']] = true;
    } catch (Throwable $e) {
    }

    $g_nama_col = isset($gcols['nama']) ? 'nama' : (isset($gcols['nama_guru']) ? 'nama_guru' : null);
    $u_nama_col = isset($ucols['nama']) ? 'nama' : (isset($ucols['nama_user']) ? 'nama_user' : (isset($ucols['name']) ? 'name' : 'username'));
    $linked_guru_ids = [];
    $seen_usernames = [];

    if ($g_nama_col) {
        try {
            $sel = [
                "g.id_guru",
                "g.`$g_nama_col` AS nama",
                isset($gcols['nip']) ? "g.nip" : "'' AS nip",
                isset($gcols['nuptk']) ? "g.nuptk" : "'' AS nuptk",
                isset($gcols['jabatan']) ? "g.jabatan" : "'' AS jabatan",
                isset($gcols['jenis_ptk']) ? "g.jenis_ptk" : "'' AS jenis_ptk",
                isset($gcols['foto']) ? "g.foto" : "'' AS foto",
            ];
            $has_users_tbl = !empty($ucols) && isset($ucols['id_guru']);
            if ($has_users_tbl) {
                $u_ord = isset($ucols['id_user']) ? 'u.id_user' : '1';
                $u_id_sel = isset($ucols['id_user']) ? 'u.id_user' : '0';
                $u_cond = "u.id_guru = g.id_guru"
                    . (isset($ucols['school_id']) ? " AND u.school_id = $school_id" : "")
                    . (isset($ucols['status']) ? " AND u.status = 'Aktif'" : "");
                $sel[] = "(SELECT $u_id_sel FROM users u WHERE $u_cond ORDER BY $u_ord ASC LIMIT 1) AS id_user";
                $sel[] = isset($ucols['username']) ? "(SELECT u.username FROM users u WHERE $u_cond ORDER BY $u_ord ASC LIMIT 1) AS username" : "'' AS username";
                $sel[] = isset($ucols['role']) ? "(SELECT u.role FROM users u WHERE $u_cond ORDER BY $u_ord ASC LIMIT 1) AS user_role" : "'' AS user_role";
            } else {
                $sel[] = "0 AS id_user";
                $sel[] = "'' AS username";
                $sel[] = "'' AS user_role";
            }
            $gw = [];
            if (isset($gcols['status'])) $gw[] = "g.status = 'Aktif'";
            if (isset($gcols['school_id'])) $gw[] = "g.school_id = $school_id";
            $g_where = $gw ? "WHERE " . implode(' AND ', $gw) : '';
            $sql_g = "SELECT " . implode(', ', $sel) . " FROM guru g $g_where ORDER BY g.`$g_nama_col` ASC";
            $qg = @mysqli_query($koneksi, $sql_g);
            if ($qg) {
                while ($rg = mysqli_fetch_assoc($qg)) {
                    $gid = (int)($rg['id_guru'] ?? 0);
                    $linked_guru_ids[$gid] = true;
                    $unm = trim((string)($rg['username'] ?? ''));
                    if ($unm !== '') $seen_usernames[strtolower($unm)] = true;
                    $rg['id_guru'] = $gid;
                    $rg['id_user'] = (int)($rg['id_user'] ?? 0);
                    $daftar_guru[] = $rg;
                }
            }
        } catch (Throwable $e) {
        }
    }

    if (!empty($ucols)) {
        try {
            $uw = [];
            if (isset($ucols['role'])) $uw[] = "u.role IN ('Admin','Operator','Guru')";
            if (isset($ucols['status'])) $uw[] = "u.status = 'Aktif'";
            if (isset($ucols['school_id'])) $uw[] = "u.school_id = $school_id";
            if (isset($ucols['id_guru']) && $linked_guru_ids) {
                $uw[] = "(u.id_guru IS NULL OR u.id_guru = 0 OR u.id_guru NOT IN (" . implode(',', array_map('intval', array_keys($linked_guru_ids))) . "))";
            }
            $u_where_sql = $uw ? ("WHERE " . implode(' AND ', $uw)) : '';
            $sql_u = "SELECT "
                . (isset($ucols['id_user']) ? "u.id_user" : "0 AS id_user")
                . ", " . (isset($ucols['username']) ? "u.username" : "'' AS username")
                . ", u.`$u_nama_col` AS nama"
                . ", " . (isset($ucols['role']) ? "u.role" : "'Operator' AS role")
                . (isset($ucols['id_guru']) ? ", u.id_guru" : ", 0 AS id_guru")
                . " FROM users u $u_where_sql ORDER BY u.`$u_nama_col` ASC";
            $qu = @mysqli_query($koneksi, $sql_u);
            if ($qu) {
                while ($ru = mysqli_fetch_assoc($qu)) {
                    $unm = trim((string)($ru['username'] ?? ''));
                    if ($unm !== '' && isset($seen_usernames[strtolower($unm)])) continue;
                    $roleStr = trim((string)($ru['role'] ?? 'Operator'));
                    $jabDef = $roleStr === 'Admin' ? 'Administrator / Tendik' : ($roleStr === 'Operator' ? 'Operator Sekolah' : 'Guru');
                    $daftar_guru[] = [
                        'id_guru' => (int)($ru['id_guru'] ?? 0),
                        'id_user' => (int)($ru['id_user'] ?? 0),
                        'nama' => (string)($ru['nama'] ?? ($unm ?: 'PTK')),
                        'nip' => '',
                        'nuptk' => '',
                        'jabatan' => $jabDef,
                        'jenis_ptk' => $roleStr,
                        'foto' => '',
                        'username' => $unm,
                        'user_role' => $roleStr,
                    ];
                }
            }
        } catch (Throwable $e) {
        }
    }

    /* Filter pencarian (Nama Guru, NIP, NUPTK, Jabatan, Username) */
    if ($cari !== '') {
        $qLower = mb_strtolower($cari, 'UTF-8');
        $daftar_guru = array_values(array_filter($daftar_guru, static function (array $item) use ($qLower): bool {
            $haystack = implode(' ', [
                (string)($item['nama'] ?? ''),
                (string)($item['nip'] ?? ''),
                (string)($item['nuptk'] ?? ''),
                (string)($item['jabatan'] ?? ''),
                (string)($item['jenis_ptk'] ?? ''),
                (string)($item['username'] ?? ''),
                (string)($item['user_role'] ?? ''),
            ]);
            return mb_strpos(mb_strtolower($haystack, 'UTF-8'), $qLower) !== false;
        }));
    }

    /* Urutkan: Kepala Sekolah di awal, lalu alfabetis */
    usort($daftar_guru, static function (array $a, array $b): int {
        $ak = stripos((string)($a['jabatan'] ?? ''), 'kepala sekolah') !== false ? 0 : 1;
        $bk = stripos((string)($b['jabatan'] ?? ''), 'kepala sekolah') !== false ? 0 : 1;
        if ($ak !== $bk) return $ak <=> $bk;
        return strcasecmp((string)($a['nama'] ?? ''), (string)($b['nama'] ?? ''));
    });
}

/* Cari file foto dengan beberapa pola nama */
function cari_foto_siswa($siswa) {
    $id = (int)$siswa['id_siswa'];

    $kandidat = [];

    if (!empty($siswa['foto'])) {
        $foto_db = trim((string)$siswa['foto']);

        $kandidat[] = "../../" . ltrim($foto_db, "/\\");
        $kandidat[] = $foto_db;
    }

    $kandidat[] = "../../assets/images/siswa/" . $id . ".jpg";
    $kandidat[] = "../../assets/images/siswa/" . $id . ".jpeg";
    $kandidat[] = "../../assets/images/siswa/" . $id . ".png";
    $kandidat[] = "../../assets/images/siswa/" . $id . ".webp";

    foreach ($kandidat as $path) {
        $full = __DIR__ . DIRECTORY_SEPARATOR . str_replace("/", DIRECTORY_SEPARATOR, $path);

        /* Normalisasi path yang dibuat relatif di atas */
        $real = realpath($full);
        if ($real && is_file($real)) {
            $relative = str_replace(DIRECTORY_SEPARATOR, "/", substr($real, strlen(realpath(__DIR__ . "/../.."))));
            return "../../" . ltrim($relative, "/");
        }
    }

    return "";
}

function cari_foto_ptk(array $g): string {
    $id = (int)($g['id_guru'] ?? 0);
    $kandidat = [];

    if (!empty($g['foto'])) {
        $foto_db = trim((string)$g['foto']);
        $kandidat[] = "../../" . ltrim($foto_db, "/\\");
        $kandidat[] = $foto_db;
    }
    if ($id > 0) {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            $kandidat[] = "../../assets/images/guru/" . $id . "." . $ext;
        }
    }

    $baseRoot = realpath(__DIR__ . "/../..");
    foreach ($kandidat as $path) {
        $full = __DIR__ . DIRECTORY_SEPARATOR . str_replace(["/", "\\"], DIRECTORY_SEPARATOR, $path);
        $real = realpath($full);
        if ($real && is_file($real) && $baseRoot) {
            $relative = str_replace(DIRECTORY_SEPARATOR, "/", substr($real, strlen($baseRoot)));
            return "../../" . ltrim($relative, "/");
        }
    }

    return "";
}

require_once "../../includes/header.php";
require_once "../../includes/sidebar.php";
?>

<style>
.kartu-page{max-width:1460px}
.page-head{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:16px;flex-wrap:wrap}
.page-head h1{margin:0 0 6px}.page-head p{margin:0}
.toolbar-tabs{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px;flex-wrap:wrap}
.mode-tabs,.sides-tabs{display:inline-flex;gap:6px;padding:5px;border-radius:999px;background:rgba(15,23,42,0.08);border:1px solid rgba(148,163,184,0.28);flex-wrap:wrap}
.mode-tab,.side-btn{display:inline-flex;align-items:center;gap:7px;padding:9px 16px;border-radius:999px;font-weight:700;font-size:13px;text-decoration:none;border:0;background:transparent;cursor:pointer;color:var(--play-text,#1e293b);transition:all .2s ease}
.mode-tab:hover,.side-btn:hover{background:rgba(37,99,235,0.10)}
.mode-tab.active{background:linear-gradient(135deg,#0f172a,#0284c7);color:#ffffff !important;box-shadow:0 8px 20px rgba(2,132,199,0.25)}
.side-btn.active{background:linear-gradient(135deg,#0284c7,#7c3aed);color:#ffffff !important;box-shadow:0 8px 18px rgba(124,58,237,0.24)}
html[data-theme="cyber"] .mode-tabs,html[data-ui-theme="cyber"] .mode-tabs,
html[data-theme="neon"] .mode-tabs,html[data-ui-theme="neon"] .mode-tabs,
html[data-theme="cyber"] .sides-tabs,html[data-ui-theme="cyber"] .sides-tabs,
html[data-theme="neon"] .sides-tabs,html[data-ui-theme="neon"] .sides-tabs{background:rgba(15,28,48,0.84);border-color:rgba(0,229,255,0.28)}
html[data-theme="cyber"] .mode-tab,html[data-ui-theme="cyber"] .mode-tab,
html[data-theme="neon"] .mode-tab,html[data-ui-theme="neon"] .mode-tab,
html[data-theme="cyber"] .side-btn,html[data-ui-theme="cyber"] .side-btn,
html[data-theme="neon"] .side-btn,html[data-ui-theme="neon"] .side-btn{color:#cbd5e1}

.card{background:var(--play-glass,#fff);border-radius:18px;box-shadow:var(--play-shadow,0 8px 25px rgba(15,35,70,.07));padding:20px;margin-bottom:20px}
.filters{display:grid;grid-template-columns:2fr 1fr auto;gap:14px;align-items:end}
.filters.filters-guru{grid-template-columns:1fr auto}
label{display:block;font-size:13px;font-weight:600;color:var(--play-text,#334155);margin-bottom:7px}
.fc{width:100%;height:42px;border:1px solid var(--play-row-border,#dbe4ef);border-radius:10px;padding:0 11px;background:var(--play-input-bg,#fff);color:var(--play-text,#1e293b);outline:none;box-sizing:border-box}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:0;border-radius:10px;padding:11px 16px;font-weight:700;text-decoration:none;cursor:pointer}
.pri{background:var(--play-cta,linear-gradient(135deg,#0f172a,#0284c7));color:#fff;box-shadow:0 8px 18px rgba(2,132,199,.22)}
.sec{background:rgba(148,163,184,0.16);color:var(--play-text,#334155);border:1px solid var(--play-row-border,#dbe4ef)}
.count{font-size:14px;color:var(--play-muted,#475569);margin-bottom:12px}
.note{padding:12px 14px;background:#eef6ff;border:1px solid #d8e8fb;color:#1e40af;border-radius:12px;font-size:13px;margin-bottom:15px}
.empty{text-align:center;color:var(--play-muted,#64748b);padding:55px 15px}

/* Grid Pasangan Kartu 2 Sisi (Depan & Belakang) + Mode Hanya Sisi Depan */
.print-area{display:grid;gap:22px}
.print-area.sides-both{grid-template-columns:repeat(auto-fit,minmax(min(100%,492px),1fr));justify-items:center}
.print-area.sides-front{grid-template-columns:repeat(auto-fill,minmax(236px,1fr));justify-items:center}
.print-area.sides-front .id-face-back{display:none !important}
.print-area.sides-front .card-pair{padding:10px;width:auto}

.card-pair{position:relative;display:flex;flex-direction:column;align-items:center;gap:10px;padding:14px 14px 16px;border-radius:22px;background:rgba(15,23,42,0.035);border:1px solid rgba(148,163,184,0.22);break-inside:avoid;page-break-inside:avoid;max-width:100%}
html[data-theme="cyber"] .card-pair,html[data-ui-theme="cyber"] .card-pair,
html[data-theme="neon"] .card-pair,html[data-ui-theme="neon"] .card-pair{background:rgba(15,28,48,0.58);border-color:rgba(0,229,255,0.22)}
.pair-bar{width:100%;display:flex;align-items:center;justify-content:space-between;gap:10px;font-size:11.5px;font-weight:700;color:#475569}
html[data-theme="cyber"] .pair-bar,html[data-ui-theme="cyber"] .pair-bar,
html[data-theme="neon"] .pair-bar,html[data-ui-theme="neon"] .pair-bar{color:#cbd5e1}
.pair-faces{display:flex;flex-direction:row;align-items:stretch;justify-content:center;gap:14px;flex-wrap:nowrap}
.one-print{border:1px solid rgba(2,132,199,0.28);background:linear-gradient(135deg,#0f172a,#0284c7);color:#ffffff;border-radius:999px;padding:5px 12px;cursor:pointer;font-size:11px;font-weight:700;display:inline-flex;align-items:center;gap:5px;white-space:nowrap}
.one-print:hover{filter:brightness(1.08)}

/* Dimensi ID Card Portrait Standar 5.4 cm x 8.56 cm (Rasio 54 : 85.6) */
.id-face,
html[data-theme] .main-content .id-face,
html[data-ui-theme] .main-content .id-face{
  position:relative;
  width:228px;
  height:361px;
  aspect-ratio:54 / 85.6;
  border-radius:16px !important;
  overflow:hidden !important;
  box-shadow:0 16px 36px rgba(15,23,42,0.18),0 4px 12px rgba(2,132,199,0.12) !important;
  flex-shrink:0;
  font-family:'Plus Jakarta Sans','Segoe UI',Arial,sans-serif;
  text-align:left;
  break-inside:avoid;
  page-break-inside:avoid;
  -webkit-print-color-adjust:exact;
  print-color-adjust:exact;
}

/* ==================== SISI DEPAN: CLEAN PHOTO BLEND + MESH GRADIENT BAWAH ==================== */
.id-face-front,
html[data-theme] .main-content .id-face-front,
html[data-ui-theme] .main-content .id-face-front{
  background:linear-gradient(172deg,#ffffff 0%,#f8fafc 46%,#e0f2fe 82%,#dbeafe 100%) !important;
  color:#0f172a !important;
  border:1px solid rgba(148,163,184,0.34) !important;
}
.id-face-front.theme-siswa,
html[data-theme] .main-content .id-face-front.theme-siswa,
html[data-ui-theme] .main-content .id-face-front.theme-siswa{
  background:linear-gradient(172deg,#ffffff 0%,#f8fafc 46%,#ecfeff 82%,#d1fae5 100%) !important;
}
.cf-top-sheen{
  position:absolute;inset:0 0 auto 0;height:46%;pointer-events:none;z-index:1;
  background:radial-gradient(circle at 92% 8%,rgba(0,180,216,0.14) 0%,transparent 52%),
             radial-gradient(circle at 8% 30%,rgba(124,58,237,0.06) 0%,transparent 48%);
}
.theme-siswa .cf-top-sheen{
  background:radial-gradient(circle at 92% 8%,rgba(16,185,129,0.14) 0%,transparent 52%),
             radial-gradient(circle at 8% 30%,rgba(2,132,199,0.07) 0%,transparent 48%);
}

/* Header Pojok Kiri Atas (Logo tanpa kotak putih + 2 baris teks) */
.cf-head{position:relative;z-index:4;display:flex;align-items:center;gap:8px;padding:12px 13px 0}
.cf-logo{width:30px;height:30px;object-fit:contain;display:block;flex-shrink:0;background:transparent !important;border:0 !important;padding:0 !important;border-radius:0 !important;filter:drop-shadow(0 2px 5px rgba(15,23,42,0.18))}
.cf-title-col{min-width:0;line-height:1.05}
.cf-title-top,
html[data-theme] .main-content .id-face-front .cf-title-top{font-size:8.2px;font-weight:800;letter-spacing:0.8px;text-transform:uppercase;color:#0f172a !important}
.cf-title-sub,
html[data-theme] .main-content .id-face-front .cf-title-sub{font-size:11.8px;font-weight:900;letter-spacing:0.45px;text-transform:uppercase;color:#0284c7 !important;margin-top:1px}
.theme-siswa .cf-title-sub,
html[data-theme] .main-content .id-face-front.theme-siswa .cf-title-sub{color:#0d9488 !important}

/* Area Foto Tengah (Tanpa bingkai kotak kaku, blend halus ke bawah) */
.cf-photo-stage{
  position:absolute;
  top:42px;
  left:10%;
  right:10%;
  bottom:28%;
  z-index:2;
  display:flex;
  align-items:flex-end;
  justify-content:center;
  pointer-events:none;
}
.cf-photo-aura{
  position:absolute;
  inset:6% 8% 12% 8%;
  border-radius:50%;
  background:radial-gradient(circle at 50% 45%,rgba(2,132,199,0.14) 0%,rgba(124,58,237,0.06) 55%,transparent 75%);
  z-index:0;
}
.theme-siswa .cf-photo-aura{
  background:radial-gradient(circle at 50% 45%,rgba(16,185,129,0.15) 0%,rgba(2,132,199,0.07) 55%,transparent 75%);
}
.cf-photo-frame{
  position:relative;
  z-index:1;
  width:84%;
  height:96%;
  border-radius:999px 999px 0 0 / 62% 62% 0 0;
  overflow:hidden;
  display:flex;
  align-items:flex-end;
  justify-content:center;
  -webkit-mask-image:linear-gradient(to bottom,#000 0%,#000 56%,rgba(0,0,0,0.82) 72%,rgba(0,0,0,0.16) 90%,transparent 100%);
  mask-image:linear-gradient(to bottom,#000 0%,#000 56%,rgba(0,0,0,0.82) 72%,rgba(0,0,0,0.16) 90%,transparent 100%);
}
.cf-photo-frame img{
  width:100%;
  height:100%;
  object-fit:cover;
  object-position:center top;
  display:block;
}
.cf-photo-frame.cf-photo-frame-avatar{
  -webkit-mask-image:none;
  mask-image:none;
  overflow:visible;
  align-items:center;
  padding-bottom:18px;
}
.cf-avatar-fallback{
  width:96px;
  height:96px;
  margin-bottom:24px;
  border-radius:50%;
  display:flex;
  align-items:center;
  justify-content:center;
  box-shadow:0 12px 26px rgba(2,132,199,0.22);
}
.cf-avatar-fallback svg{
  width:100%;
  height:100%;
  display:block;
}

/* Overlay Gelombang Mesh Gradient Bawah + Identitas + QR Code */
.cf-overlay{
  position:absolute;
  left:0;
  right:0;
  bottom:0;
  height:43%;
  z-index:3;
  display:flex;
  align-items:flex-end;
}
.cf-mesh-svg{
  position:absolute;
  inset:0;
  width:100%;
  height:100%;
  display:block;
  pointer-events:none;
  z-index:1;
}
.cf-overlay-inner{
  position:relative;
  z-index:2;
  width:100%;
  padding:32px 11px 11px;
  display:flex;
  align-items:flex-end;
  justify-content:space-between;
  gap:8px;
  box-sizing:border-box;
}
.cf-info{flex:1;min-width:0;display:flex;flex-direction:column;justify-content:flex-end;text-align:left}
.cf-name,
html[data-theme] .main-content .id-face-front .cf-name{
  font-size:10.4px;
  font-weight:800;
  line-height:1.18;
  color:#ffffff !important;
  text-shadow:0 1px 4px rgba(15,23,42,0.55);
  margin:0 0 3px;
  display:-webkit-box;
  -webkit-line-clamp:2;
  -webkit-box-orient:vertical;
  overflow:hidden;
  word-break:break-word;
}
.cf-id-line,
html[data-theme] .main-content .id-face-front .cf-id-line{
  font-size:7.6px;
  font-weight:700;
  font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
  color:#e0f2fe !important;
  line-height:1.25;
  white-space:nowrap;
  overflow:hidden;
  text-overflow:ellipsis;
}
.cf-id-sub,
html[data-theme] .main-content .id-face-front .cf-id-sub{
  font-size:7.1px;
  font-weight:600;
  font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
  color:#bae6fd !important;
  line-height:1.22;
  white-space:nowrap;
  overflow:hidden;
  text-overflow:ellipsis;
}
.cf-role-pill,
html[data-theme] .main-content .id-face-front .cf-role-pill{
  display:inline-block;
  align-self:flex-start;
  margin-top:5px;
  padding:2.5px 7px;
  border-radius:999px;
  font-size:7.4px;
  font-weight:800;
  letter-spacing:0.35px;
  text-transform:uppercase;
  color:#ffffff !important;
  background:rgba(255,255,255,0.17) !important;
  border:1px solid rgba(255,255,255,0.34) !important;
  max-width:100%;
  white-space:nowrap;
  overflow:hidden;
  text-overflow:ellipsis;
}
.cf-qr-col{flex-shrink:0;display:flex;flex-direction:column;align-items:center}
.cf-qr-box{
  position:relative;
  width:64px;
  height:64px;
  padding:4px;
  background:rgba(255,255,255,0.97) !important;
  border-radius:9px;
  box-shadow:0 5px 14px rgba(15,23,42,0.38);
  box-sizing:border-box;
  border:1px solid rgba(255,255,255,0.9);
}
.cf-qr-box img{width:100%;height:100%;display:block}
.cf-qr-badge,
html[data-theme] .main-content .id-face-front .cf-qr-badge{
  position:absolute;
  top:50%;
  left:50%;
  transform:translate(-50%,-50%);
  background:#ffffff !important;
  color:#0f172a !important;
  border:1px solid #0284c7;
  border-radius:3px;
  font-size:5.2px;
  font-weight:900;
  letter-spacing:0.35px;
  line-height:1;
  padding:1.5px 3px;
  white-space:nowrap;
  pointer-events:none;
  box-shadow:0 1px 2px rgba(15,23,42,0.22);
}

/* ==================== SISI BELAKANG: FULL MESH GRADIENT + LOGO SICIBU TENGAH ==================== */
.id-face-back,
html[data-theme] .main-content .id-face-back,
html[data-ui-theme] .main-content .id-face-back{
  display:flex;
  flex-direction:column;
  justify-content:space-between;
  color:#ffffff !important;
  border:1px solid rgba(0,229,255,0.28) !important;
  background:
    radial-gradient(circle at 12% 90%,rgba(245,158,11,0.36) 0%,rgba(236,72,153,0.24) 26%,transparent 56%),
    radial-gradient(circle at 88% 14%,rgba(0,229,255,0.34) 0%,transparent 48%),
    radial-gradient(circle at 76% 74%,rgba(124,58,237,0.38) 0%,transparent 52%),
    linear-gradient(155deg,#060D1A 0%,#0F172A 36%,#1E3A8A 70%,#0284C7 100%) !important;
}
.id-face-back.theme-siswa,
html[data-theme] .main-content .id-face-back.theme-siswa,
html[data-ui-theme] .main-content .id-face-back.theme-siswa{
  background:
    radial-gradient(circle at 12% 90%,rgba(245,158,11,0.30) 0%,rgba(16,185,129,0.24) 28%,transparent 58%),
    radial-gradient(circle at 88% 14%,rgba(0,229,255,0.34) 0%,transparent 48%),
    radial-gradient(circle at 78% 72%,rgba(13,148,136,0.38) 0%,transparent 54%),
    linear-gradient(155deg,#060D1A 0%,#0F172A 36%,#0F4C81 68%,#0D9488 100%) !important;
}
.cb-orb{position:absolute;border-radius:50%;pointer-events:none;z-index:1}
.cb-orb-1{width:170px;height:170px;left:-62px;bottom:-58px;background:rgba(255,255,255,0.07);border:1px solid rgba(255,255,255,0.14)}
.cb-orb-2{width:118px;height:118px;left:18px;bottom:-42px;background:rgba(0,180,216,0.14);border:1px solid rgba(255,255,255,0.12)}
.cb-orb-3{width:136px;height:136px;right:-48px;top:-42px;background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.12)}
.cb-top{position:relative;z-index:2;display:flex;justify-content:space-between;align-items:flex-start;padding:12px 13px 0;gap:8px}
.cb-pill,
html[data-theme] .main-content .id-face-back .cb-pill{
  font-size:7px;font-weight:800;letter-spacing:0.7px;text-transform:uppercase;
  color:#e0f2fe !important;background:rgba(255,255,255,0.12);border:1px solid rgba(255,255,255,0.22);
  padding:2.5px 7px;border-radius:999px;white-space:nowrap;
}
.cb-serial{text-align:right;line-height:1.25}
.cb-serial-lbl,
html[data-theme] .main-content .id-face-back .cb-serial-lbl{font-size:7.2px;font-weight:700;color:#bae6fd !important;letter-spacing:0.35px}
.cb-serial-val,
html[data-theme] .main-content .id-face-back .cb-serial-val{font-size:8px;font-weight:800;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;color:#ffffff !important}

.cb-center{position:relative;z-index:2;flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:6px 16px}
.cb-logo{width:72px;height:72px;object-fit:contain;display:block;margin-bottom:9px;background:transparent !important;border:0 !important;filter:drop-shadow(0 6px 18px rgba(0,229,255,0.36))}
.cb-brand,
html[data-theme] .main-content .id-face-back .cb-brand{
  font-family:'Orbitron','Plus Jakarta Sans',sans-serif;
  font-size:17px;font-weight:800;letter-spacing:2.2px;color:#ffffff !important;margin:0 0 4px;line-height:1.05;
  text-shadow:0 2px 10px rgba(0,229,255,0.32);
}
.cb-tagline,
html[data-theme] .main-content .id-face-back .cb-tagline{
  font-size:8.2px;font-weight:600;line-height:1.35;color:#e0f2fe !important;max-width:94%;margin:0 auto 9px;
}
.cb-divider{width:62px;height:2px;border-radius:99px;background:linear-gradient(90deg,transparent,#00e5ff,#f59e0b,transparent);margin:0 auto 8px}
.cb-school,
html[data-theme] .main-content .id-face-back .cb-school{
  font-size:10px;font-weight:800;letter-spacing:0.65px;text-transform:uppercase;color:#ffffff !important;line-height:1.25;
}

.cb-foot{
  position:relative;z-index:2;padding:8px 12px 11px;text-align:center;
  border-top:1px solid rgba(255,255,255,0.16);
  background:rgba(6,13,26,0.28);
}
.cb-foot-main,
html[data-theme] .main-content .id-face-back .cb-foot-main{font-size:7.6px;font-weight:800;letter-spacing:0.5px;text-transform:uppercase;color:#ffffff !important}
.cb-foot-sub,
html[data-theme] .main-content .id-face-back .cb-foot-sub{font-size:7.2px;font-weight:600;color:#bae6fd !important;margin-top:2px}

@media(max-width:1000px){.filters{grid-template-columns:1fr 1fr}.filters.filters-guru{grid-template-columns:1fr}}
@media(max-width:600px){
  .filters,.filters.filters-guru{grid-template-columns:1fr}
  .page-head{align-items:flex-start;flex-direction:column}
  .pair-faces{flex-direction:column;align-items:center}
  .print-area.sides-both{grid-template-columns:1fr}
}

@media print{
 @page{size:A4 portrait;margin:7mm}
 *{ -webkit-print-color-adjust:exact !important; print-color-adjust:exact !important; }
 html,body,
 html[data-theme="cyber"],html[data-ui-theme="cyber"],
 html[data-theme="cyber"] body,html[data-ui-theme="cyber"] body,
 html[data-theme="neon"],html[data-ui-theme="neon"],
 html[data-theme="neon"] body,html[data-ui-theme="neon"] body{background:#ffffff!important;color:#000000!important;margin:0!important;padding:0!important}
 .sidebar,.page-head,.toolbar-tabs,.mode-tabs,.sides-tabs,.filter-card,.no-print,.count,.note,.playful-orbs,.page-nav-bar,.top-right-tools,.global-ta,.app-notif,.mobile-menu-toggle,.app-toast-wrap,.pair-bar,.one-print{display:none!important}
 .main-content{margin:0!important;padding:0!important;background:#ffffff!important}
 .kartu-page{max-width:none!important}
 .card,
 html[data-theme] .main-content .card,
 html[data-ui-theme] .main-content .card{margin:0!important;padding:0!important;box-shadow:none!important;border:0!important;border-radius:0!important;background:transparent!important}

 .print-area.sides-both{display:grid!important;grid-template-columns:1fr!important;justify-items:center!important;gap:5.5mm!important}
 .print-area.sides-front{display:grid!important;grid-template-columns:repeat(3,54mm)!important;justify-content:center!important;gap:4.5mm!important}
 .print-area.sides-front .id-face-back{display:none!important}
 .card-pair.print-hidden{display:none!important}

 .card-pair,
 html[data-theme] .main-content .card-pair,
 html[data-ui-theme] .main-content .card-pair{
   margin:0!important;padding:0!important;border:0!important;border-radius:0!important;background:transparent!important;box-shadow:none!important;
   break-inside:avoid!important;page-break-inside:avoid!important;
 }
 .pair-faces{display:flex!important;flex-direction:row!important;gap:4mm!important;align-items:stretch!important;justify-content:center!important;flex-wrap:nowrap!important}

 .id-face,
 html[data-theme] .main-content .id-face,
 html[data-ui-theme] .main-content .id-face{
   width:54mm!important;
   height:85.6mm!important;
   aspect-ratio:auto!important;
   border-radius:3.2mm!important;
   box-shadow:none!important;
   font-family:'Plus Jakarta Sans','Segoe UI',Arial,sans-serif!important;
   break-inside:avoid!important;page-break-inside:avoid!important;
   -webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;
 }
 .id-face-front,
 html[data-theme] .main-content .id-face-front,
 html[data-ui-theme] .main-content .id-face-front{
   border:0.25mm solid #cbd5e1!important;
   background:linear-gradient(172deg,#ffffff 0%,#f8fafc 46%,#e0f2fe 82%,#dbeafe 100%)!important;
 }
 .id-face-front.theme-siswa,
 html[data-theme] .main-content .id-face-front.theme-siswa,
 html[data-ui-theme] .main-content .id-face-front.theme-siswa{
   background:linear-gradient(172deg,#ffffff 0%,#f8fafc 46%,#ecfeff 82%,#d1fae5 100%)!important;
 }
 .cf-head{padding:2.8mm 3mm 0!important;gap:1.9mm!important}
 .cf-logo{width:7.2mm!important;height:7.2mm!important}
 html[data-theme] .main-content .id-face-front .cf-title-top,
 html[data-ui-theme] .main-content .id-face-front .cf-title-top,
 .id-face-front .cf-title-top{font-size:5.8pt!important;color:#0f172a!important}
 html[data-theme] .main-content .id-face-front .cf-title-sub,
 html[data-ui-theme] .main-content .id-face-front .cf-title-sub,
 .id-face-front .cf-title-sub{font-size:8.4pt!important;color:#0284c7!important}
 html[data-theme] .main-content .id-face-front.theme-siswa .cf-title-sub,
 html[data-ui-theme] .main-content .id-face-front.theme-siswa .cf-title-sub,
 .id-face-front.theme-siswa .cf-title-sub{color:#0d9488!important}
 .cf-photo-stage{top:10.5mm!important;bottom:24mm!important}
 .cf-avatar-fallback{width:23mm!important;height:23mm!important;margin-bottom:6mm!important;box-shadow:none!important}
 .cf-overlay-inner{padding:7mm 2.5mm 2.6mm!important;gap:1.8mm!important}
 html[data-theme] .main-content .id-face-front .cf-name,
 html[data-ui-theme] .main-content .id-face-front .cf-name,
 .id-face-front .cf-name{font-size:7.2pt!important;line-height:1.15!important;color:#ffffff!important;margin-bottom:0.8mm!important}
 html[data-theme] .main-content .id-face-front .cf-id-line,
 html[data-ui-theme] .main-content .id-face-front .cf-id-line,
 .id-face-front .cf-id-line{font-size:5.1pt!important;color:#e0f2fe!important}
 html[data-theme] .main-content .id-face-front .cf-id-sub,
 html[data-ui-theme] .main-content .id-face-front .cf-id-sub,
 .id-face-front .cf-id-sub{font-size:4.8pt!important;color:#bae6fd!important}
 html[data-theme] .main-content .id-face-front .cf-role-pill,
 html[data-ui-theme] .main-content .id-face-front .cf-role-pill,
 .id-face-front .cf-role-pill{font-size:5.1pt!important;padding:0.55mm 1.7mm!important;margin-top:1mm!important;color:#ffffff!important;background:rgba(255,255,255,0.18)!important;border:0.25mm solid rgba(255,255,255,0.36)!important}
 .cf-qr-box{width:15.5mm!important;height:15.5mm!important;padding:0.9mm!important;border-radius:2mm!important;background:#ffffff!important}
 html[data-theme] .main-content .id-face-front .cf-qr-badge,
 html[data-ui-theme] .main-content .id-face-front .cf-qr-badge,
 .id-face-front .cf-qr-badge{font-size:3.2pt!important;padding:0.2mm 0.65mm!important;color:#0f172a!important;background:#ffffff!important;border:0.25mm solid #0284c7!important}

 .id-face-back,
 html[data-theme] .main-content .id-face-back,
 html[data-ui-theme] .main-content .id-face-back{
   border:0.25mm solid #1e3a8a!important;
   background:
     radial-gradient(circle at 12% 90%,rgba(245,158,11,0.36) 0%,rgba(236,72,153,0.24) 26%,transparent 56%),
     radial-gradient(circle at 88% 14%,rgba(0,229,255,0.34) 0%,transparent 48%),
     radial-gradient(circle at 76% 74%,rgba(124,58,237,0.38) 0%,transparent 52%),
     linear-gradient(155deg,#060D1A 0%,#0F172A 36%,#1E3A8A 70%,#0284C7 100%)!important;
 }
 .id-face-back.theme-siswa,
 html[data-theme] .main-content .id-face-back.theme-siswa,
 html[data-ui-theme] .main-content .id-face-back.theme-siswa{
   background:
     radial-gradient(circle at 12% 90%,rgba(245,158,11,0.30) 0%,rgba(16,185,129,0.24) 28%,transparent 58%),
     radial-gradient(circle at 88% 14%,rgba(0,229,255,0.34) 0%,transparent 48%),
     radial-gradient(circle at 78% 72%,rgba(13,148,136,0.38) 0%,transparent 54%),
     linear-gradient(155deg,#060D1A 0%,#0F172A 36%,#0F4C81 68%,#0D9488 100%)!important;
 }
 .cb-top{padding:2.8mm 3mm 0!important}
 html[data-theme] .main-content .id-face-back .cb-pill,
 html[data-ui-theme] .main-content .id-face-back .cb-pill,
 .id-face-back .cb-pill{font-size:4.9pt!important;padding:0.55mm 1.6mm!important;color:#e0f2fe!important}
 html[data-theme] .main-content .id-face-back .cb-serial-lbl,
 html[data-ui-theme] .main-content .id-face-back .cb-serial-lbl,
 .id-face-back .cb-serial-lbl{font-size:5pt!important;color:#bae6fd!important}
 html[data-theme] .main-content .id-face-back .cb-serial-val,
 html[data-ui-theme] .main-content .id-face-back .cb-serial-val,
 .id-face-back .cb-serial-val{font-size:5.6pt!important;color:#ffffff!important}
 .cb-logo{width:17mm!important;height:17mm!important;margin-bottom:2.2mm!important}
 html[data-theme] .main-content .id-face-back .cb-brand,
 html[data-ui-theme] .main-content .id-face-back .cb-brand,
 .id-face-back .cb-brand{font-family:'Orbitron','Plus Jakarta Sans',sans-serif!important;font-size:12pt!important;color:#ffffff!important;margin-bottom:1mm!important}
 html[data-theme] .main-content .id-face-back .cb-tagline,
 html[data-ui-theme] .main-content .id-face-back .cb-tagline,
 .id-face-back .cb-tagline{font-size:5.7pt!important;color:#e0f2fe!important;margin-bottom:2mm!important}
 .cb-divider{width:14mm!important;height:0.45mm!important;margin-bottom:1.9mm!important}
 html[data-theme] .main-content .id-face-back .cb-school,
 html[data-ui-theme] .main-content .id-face-back .cb-school,
 .id-face-back .cb-school{font-size:7pt!important;color:#ffffff!important}
 .cb-foot{padding:1.8mm 2.8mm 2.5mm!important}
 html[data-theme] .main-content .id-face-back .cb-foot-main,
 html[data-ui-theme] .main-content .id-face-back .cb-foot-main,
 .id-face-back .cb-foot-main{font-size:5.3pt!important;color:#ffffff!important}
 html[data-theme] .main-content .id-face-back .cb-foot-sub,
 html[data-ui-theme] .main-content .id-face-back .cb-foot-sub,
 .id-face-back .cb-foot-sub{font-size:5pt!important;color:#bae6fd!important}
}
</style>

<?php
/* Normalisasi daftar kartu Siswa maupun Guru/PTK agar menggunakan 1 template modern 2-sisi */
$kartu_items = [];
if ($mode === 'siswa') {
    foreach ($daftar as $idx => $s) {
        $ids = (int)$s['id_siswa'];
        $nama_raw = trim((string)($s['nama_siswa'] ?? 'Siswa'));
        $nama_disp = function_exists('sicibu_format_nama_gelar') ? sicibu_format_nama_gelar($nama_raw) : $nama_raw;
        if ($nama_disp === '') $nama_disp = 'Siswa';
        $nisn = trim((string)($s['nisn'] ?? ''));
        $nis = trim((string)($s['nis'] ?? ''));
        $kls_raw = trim((string)($s['nama_kelas'] ?? ''));
        $kls_disp = $kls_raw !== '' ? (function_exists('sicibu_format_kelas') ? sicibu_format_kelas($kls_raw) : $kls_raw) : 'Peserta Didik';

        $words = preg_split('/\s+/', $nama_disp);
        $inisial = '';
        foreach (array_slice($words ?: [], 0, 2) as $w) {
            if ($w !== '') $inisial .= strtoupper(mb_substr($w, 0, 1, 'UTF-8'));
        }
        if ($inisial === '') $inisial = 'SD';

        $qr_data = $qr_prefix_kartu . '|ID:' . $ids .
                   '|NISN:' . ($nisn !== '' ? $nisn : '-') .
                   '|NAMA:' . $nama_raw .
                   '|KELAS:' . ($kls_raw !== '' ? $kls_raw : '-');

        $kartu_items[] = [
            'uid' => 's' . $ids . '_' . $idx,
            'entity' => 'siswa',
            'theme_cls' => 'theme-siswa',
            'header_top' => 'KARTU ABSENSI',
            'header_sub' => 'DIGITAL SISWA',
            'foto' => cari_foto_siswa($s),
            'inisial' => $inisial,
            'nama' => $nama_disp,
            'id_primary' => 'NISN. ' . ($nisn !== '' ? $nisn : '-'),
            'id_secondary' => $nis !== '' ? 'NIS. ' . $nis : '',
            'badge_label' => $kls_disp,
            'serial_no' => 'SIS-' . str_pad((string)$ids, 4, '0', STR_PAD_LEFT),
            'back_pill' => 'SISWA DIGITAL',
            'footer_type' => 'KARTU IDENTITAS DIGITAL SISWA',
            'qr_url' => 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&margin=1&ecc=H&color=0F172A&bgcolor=FFFFFF&data=' . rawurlencode($qr_data),
        ];
    }
} else {
    foreach ($daftar_guru as $idx => $g) {
        $idg = (int)($g['id_guru'] ?? 0);
        $idu = (int)($g['id_user'] ?? 0);
        $nama_raw = trim((string)($g['nama'] ?? 'PTK'));
        $nama_ptk = function_exists('sicibu_format_nama_gelar') ? sicibu_format_nama_gelar($nama_raw) : $nama_raw;
        if ($nama_ptk === '') $nama_ptk = 'PTK';

        $nip = trim((string)($g['nip'] ?? ''));
        $nuptk = trim((string)($g['nuptk'] ?? ''));
        $username = trim((string)($g['username'] ?? ''));
        $jabatan_tampil = trim((string)($g['jabatan'] ?? ''));
        if ($jabatan_tampil === '') $jabatan_tampil = trim((string)($g['jenis_ptk'] ?? ''));
        if ($jabatan_tampil === '') $jabatan_tampil = trim((string)($g['user_role'] ?? 'Guru / PTK'));

        $words = preg_split('/\s+/', trim((string)preg_replace('/,.*/', '', $nama_ptk)));
        $inisial = '';
        foreach (array_slice($words ?: [], 0, 2) as $w) {
            if ($w !== '') $inisial .= strtoupper(mb_substr($w, 0, 1, 'UTF-8'));
        }
        if ($inisial === '') $inisial = 'PTK';

        if ($idg > 0) {
            $qr_data = $qr_prefix_kartu . '|GURU:' . $idg .
                       '|NIP:' . ($nip !== '' ? $nip : '-') .
                       '|NUPTK:' . ($nuptk !== '' ? $nuptk : '-') .
                       '|NAMA:' . $nama_ptk .
                       '|JABATAN:' . $jabatan_tampil;
        } else {
            $qr_data = $qr_prefix_kartu . '|USER:' . $idu .
                       '|USERNM:' . ($username !== '' ? $username : '-') .
                       '|NAMA:' . $nama_ptk .
                       '|JABATAN:' . $jabatan_tampil;
        }

        if ($nip !== '') {
            $id_primary = 'NIP. ' . $nip;
            $id_secondary = $nuptk !== '' ? 'NUPTK. ' . $nuptk : ($username !== '' ? 'Akun: ' . $username : '');
        } elseif ($nuptk !== '') {
            $id_primary = 'NUPTK. ' . $nuptk;
            $id_secondary = $username !== '' ? 'Akun: ' . $username : '';
        } elseif ($username !== '') {
            $id_primary = 'Akun: ' . $username;
            $id_secondary = '';
        } else {
            $id_primary = 'PTK AKTIF';
            $id_secondary = '';
        }

        $serial = $idg > 0
            ? 'PTK-' . str_pad((string)$idg, 4, '0', STR_PAD_LEFT)
            : 'USR-' . str_pad((string)$idu, 4, '0', STR_PAD_LEFT);

        $kartu_items[] = [
            'uid' => 'g' . ($idg > 0 ? $idg : 'u' . $idu) . '_' . $idx,
            'entity' => 'guru',
            'theme_cls' => 'theme-ptk',
            'header_top' => 'KARTU ABSENSI',
            'header_sub' => 'DIGITAL PTK',
            'foto' => cari_foto_ptk($g),
            'inisial' => $inisial,
            'nama' => $nama_ptk,
            'id_primary' => $id_primary,
            'id_secondary' => $id_secondary,
            'badge_label' => $jabatan_tampil,
            'serial_no' => $serial,
            'back_pill' => 'PTK DIGITAL',
            'footer_type' => 'KARTU IDENTITAS DIGITAL PTK',
            'qr_url' => 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&margin=1&ecc=H&color=0F172A&bgcolor=FFFFFF&data=' . rawurlencode($qr_data),
        ];
    }
}
?>

<main class="main-content">
<div class="kartu-page">

<div class="page-head">
<div>
<h1><?= $mode === 'guru' ? 'Cetak Kartu Absensi Digital PTK' : 'Cetak Kartu Absensi Digital Siswa' ?></h1>
<p><?= $mode === 'guru'
    ? 'ID Card 2 sisi (Depan &amp; Belakang) resmi ' . h($nama_sekolah_kartu) . ' dengan QR Code absensi Guru &amp; Tendik.'
    : 'ID Card 2 sisi (Depan &amp; Belakang) resmi ' . h($nama_sekolah_kartu) . ' dengan QR Code absensi Siswa.' ?></p>
</div>
<div style="display:flex;gap:8px;flex-wrap:wrap" class="no-print">
<a href="scan_qr.php?mode=<?=h($mode)?>" class="btn sec">📷 <?= $mode === 'guru' ? 'Buka Scanner QR Guru' : 'Buka Scanner QR' ?></a>
<button type="button" class="btn pri" onclick="window.print()">🖨️ <?= $mode === 'guru' ? 'Cetak Semua Kartu Guru' : 'Cetak Semua Kartu Siswa' ?></button>
</div>
</div>

<div class="toolbar-tabs no-print">
<div class="mode-tabs" role="tablist" aria-label="Pilih Jenis Kartu Absensi">
<a class="mode-tab <?= $mode === 'siswa' ? 'active' : '' ?>" href="cetak_kartu.php?mode=siswa&amp;sides=<?=h($sides)?>">🎓 Kartu Siswa</a>
<a class="mode-tab <?= $mode === 'guru' ? 'active' : '' ?>" href="cetak_kartu.php?mode=guru&amp;sides=<?=h($sides)?>">👨‍🏫 Kartu Guru &amp; PTK</a>
</div>

<div class="sides-tabs" role="group" aria-label="Pilih Tampilan Sisi Kartu">
<button type="button" class="side-btn <?= $sides === 'both' ? 'active' : '' ?>" data-sides-opt="both" onclick="setCardSides('both')">🪪 Tampilkan Depan &amp; Belakang</button>
<button type="button" class="side-btn <?= $sides === 'front' ? 'active' : '' ?>" data-sides-opt="front" onclick="setCardSides('front')">📄 Hanya Sisi Depan</button>
</div>
</div>

<div class="card filter-card no-print">
<form method="get">
<input type="hidden" name="mode" value="<?=h($mode)?>">
<input type="hidden" name="sides" id="inputSides" value="<?=h($sides)?>">
<div class="filters <?= $mode === 'guru' ? 'filters-guru' : '' ?>">
<div>
<label><?= $mode === 'guru' ? 'Cari Guru &amp; Tendik (PTK)' : 'Cari Siswa' ?></label>
<input class="fc" type="text" name="cari" value="<?=h($cari)?>" placeholder="<?= $mode === 'guru' ? 'Cari Nama Guru, NIP, atau NUPTK' : 'Nama, NIS, atau NISN...' ?>">
</div>
<?php if ($mode === 'siswa'): ?>
<div>
<label>Kelas</label>
<select class="fc" name="id_kelas">
<option value="0">Semua Kelas</option>
<?php foreach($kelas as $k): ?>
<option value="<?=$k['id_kelas']?>" <?=$id_kelas===(int)$k['id_kelas']?'selected':''?>><?=h(function_exists('sicibu_format_kelas') ? sicibu_format_kelas((string)$k['nama_kelas']) : $k['nama_kelas'])?></option>
<?php endforeach;?>
</select>
</div>
<?php endif; ?>
<div style="display:flex;gap:8px">
<button class="btn pri">🔎 Tampilkan</button>
<a class="btn sec" href="cetak_kartu.php?mode=<?=h($mode)?>&amp;sides=<?=h($sides)?>">Reset</a>
</div>
</div>
</form>
</div>

<div class="note no-print">
🪪 Ukuran kartu presisi ID Card standar (<strong>5,4 × 8,56 cm</strong>). QR Code memakai koreksi kesalahan tinggi (<strong>ECC-H</strong>) dengan badge <strong><?=h($nama_app_kartu)?></strong> agar tetap 100% terbaca kamera scanner absensi.
</div>

<div class="count no-print">
<?= $mode === 'guru' ? '👨‍🏫' : '🎫' ?> <strong><?=count($kartu_items)?></strong> kartu <?= $mode === 'guru' ? 'Guru &amp; PTK' : 'Siswa' ?> siap dicetak
</div>

<div class="card">
<?php if ($kartu_items): ?>
<div id="printArea" class="print-area <?= $sides === 'front' ? 'sides-front' : 'sides-both' ?>">
<?php foreach ($kartu_items as $item): ?>
<?php
$uid = $item['uid'];
$isSiswa = ($item['entity'] === 'siswa');
$gradStart = '#0F172A';
$gradMid   = '#0284C7';
$gradEnd   = $isSiswa ? '#0D9488' : '#7C3AED';
$waveHi    = $isSiswa ? 'rgba(16,185,129,0.34)' : 'rgba(0,180,216,0.36)';
$orbFill   = $isSiswa ? 'rgba(16,185,129,0.22)' : 'rgba(124,58,237,0.22)';
?>
<div class="card-pair">
    <div class="pair-bar no-print">
        <span><?=h($item['nama'])?></span>
        <button type="button" class="one-print" onclick="printOne(this)">🖨️ Cetak Kartu</button>
    </div>

    <div class="pair-faces">
        <!-- ==================== SISI DEPAN ==================== -->
        <div class="id-face id-face-front <?=h($item['theme_cls'])?>">
            <div class="cf-top-sheen"></div>

            <div class="cf-head">
                <?php if ($logo_sicibu_url !== ''): ?>
                    <img class="cf-logo" src="<?=h($logo_sicibu_url)?>" alt="Logo <?=h($nama_app_kartu)?>">
                <?php else: ?>
                    <span style="font-size:20px;line-height:1">🎓</span>
                <?php endif; ?>
                <div class="cf-title-col">
                    <div class="cf-title-top"><?=h($item['header_top'])?></div>
                    <div class="cf-title-sub <?=h($item['entity'])?>"><?=h($item['header_sub'])?></div>
                </div>
            </div>

            <div class="cf-photo-stage">
                <div class="cf-photo-aura"></div>
                <div class="cf-photo-frame <?= $item['foto'] === '' ? 'cf-photo-frame-avatar' : '' ?>">
                    <?php if ($item['foto'] !== ''): ?>
                        <img src="<?=h($item['foto'])?>" alt="Foto <?=h($item['nama'])?>">
                    <?php else: ?>
                        <div class="cf-avatar-fallback" aria-label="<?=h($item['nama'])?>">
                            <svg viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="<?=h($item['inisial'])?>">
                                <defs>
                                    <linearGradient id="av_<?=h($uid)?>" x1="0%" y1="0%" x2="100%" y2="100%">
                                        <stop offset="0%" stop-color="#0F172A"/>
                                        <stop offset="100%" stop-color="<?= $isSiswa ? '#0D9488' : '#0284C7' ?>"/>
                                    </linearGradient>
                                </defs>
                                <circle cx="50" cy="50" r="48" fill="url(#av_<?=h($uid)?>)" stroke="#FFFFFF" stroke-width="2.5"/>
                                <text x="50" y="59" text-anchor="middle" fill="#FFFFFF" font-family="Plus Jakarta Sans, Arial, sans-serif" font-size="33" font-weight="800" letter-spacing="1"><?=h($item['inisial'])?></text>
                            </svg>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="cf-overlay">
                <svg class="cf-mesh-svg" viewBox="0 0 300 170" preserveAspectRatio="none" aria-hidden="true">
                    <defs>
                        <linearGradient id="fg_<?=h($uid)?>" x1="0%" y1="15%" x2="100%" y2="95%">
                            <stop offset="0%" stop-color="<?=h($gradStart)?>"/>
                            <stop offset="56%" stop-color="<?=h($gradMid)?>"/>
                            <stop offset="100%" stop-color="<?=h($gradEnd)?>"/>
                        </linearGradient>
                    </defs>
                    <path d="M0,26 Q78,4 166,24 T300,12 L300,170 L0,170 Z" fill="<?=h($waveHi)?>"/>
                    <path d="M0,18 Q92,42 192,16 T300,24 L300,170 L0,170 Z" fill="url(#fg_<?=h($uid)?>)"/>
                    <circle cx="-10" cy="98" r="56" fill="rgba(255,255,255,0.08)"/>
                    <circle cx="28" cy="144" r="68" fill="rgba(0,180,216,0.20)"/>
                    <circle cx="88" cy="158" r="46" fill="<?=h($orbFill)?>"/>
                </svg>

                <div class="cf-overlay-inner">
                    <div class="cf-info">
                        <div class="cf-name" title="<?=h($item['nama'])?>"><?=h($item['nama'])?></div>
                        <div class="cf-id-line"><?=h($item['id_primary'])?></div>
                        <?php if ($item['id_secondary'] !== ''): ?>
                            <div class="cf-id-sub"><?=h($item['id_secondary'])?></div>
                        <?php endif; ?>
                        <div class="cf-role-pill" title="<?=h($item['badge_label'])?>"><?=h($item['badge_label'])?></div>
                    </div>

                    <div class="cf-qr-col">
                        <div class="cf-qr-box">
                            <img src="<?=h($item['qr_url'])?>" alt="QR <?=h($item['nama'])?>">
                            <span class="cf-qr-badge"><?=h($nama_app_kartu)?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ==================== SISI BELAKANG ==================== -->
        <div class="id-face id-face-back <?=h($item['theme_cls'])?>">
            <div class="cb-orb cb-orb-1"></div>
            <div class="cb-orb cb-orb-2"></div>
            <div class="cb-orb cb-orb-3"></div>

            <div class="cb-top">
                <span class="cb-pill"><?=h($item['back_pill'])?></span>
                <div class="cb-serial">
                    <div class="cb-serial-lbl">NPSN: <?=h($npsn_kartu)?></div>
                    <div class="cb-serial-val"><?=h($item['serial_no'])?></div>
                </div>
            </div>

            <div class="cb-center">
                <?php if ($logo_sicibu_url !== ''): ?>
                    <img class="cb-logo" src="<?=h($logo_sicibu_url)?>" alt="Logo <?=h($nama_app_kartu)?>">
                <?php else: ?>
                    <div style="font-size:42px;margin-bottom:8px">🎓</div>
                <?php endif; ?>
                <div class="cb-brand"><?=h($nama_app_kartu)?></div>
                <div class="cb-tagline"><?=h($tagline_kartu)?></div>
                <div class="cb-divider"></div>
                <div class="cb-school"><?=h($nama_sekolah_kartu)?></div>
            </div>

            <div class="cb-foot">
                <div class="cb-foot-main"><?=h($item['footer_type'])?></div>
                <div class="cb-foot-sub"><?=h($alamat_singkat_kartu)?></div>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php else: ?>
<div class="empty"><?= $mode === 'guru'
    ? 'Tidak ada guru atau tenaga kependidikan aktif yang sesuai dengan pencarian.'
    : 'Tidak ada siswa aktif yang sesuai dengan filter.' ?></div>
<?php endif; ?>
</div>

</div>
</main>

<script>
function setCardSides(sides){
    const val = (sides === 'front') ? 'front' : 'both';
    const area = document.getElementById('printArea');
    if (area) {
        area.classList.toggle('sides-front', val === 'front');
        area.classList.toggle('sides-both', val !== 'front');
    }
    const hid = document.getElementById('inputSides');
    if (hid) hid.value = val;

    document.querySelectorAll('[data-sides-opt]').forEach(function(btn){
        btn.classList.toggle('active', btn.getAttribute('data-sides-opt') === val);
    });
    document.querySelectorAll('.mode-tab').forEach(function(a){
        try {
            const u = new URL(a.href, window.location.origin);
            u.searchParams.set('sides', val);
            a.href = u.pathname + u.search;
        } catch(e) {}
    });
    try {
        const cur = new URL(window.location.href);
        cur.searchParams.set('sides', val);
        window.history.replaceState({}, '', cur.pathname + cur.search);
    } catch(e) {}
}

function restorePrintPairs(){
    document.querySelectorAll('.card-pair.print-hidden').forEach(function(el){
        el.classList.remove('print-hidden');
    });
}

function printOne(button){
    const pairs = document.querySelectorAll('.card-pair');
    const target = button.closest('.card-pair');
    pairs.forEach(function(pair){
        if (pair !== target) pair.classList.add('print-hidden');
    });
    window.addEventListener('afterprint', restorePrintPairs, { once: true });
    window.print();
    setTimeout(restorePrintPairs, 300);
}
</script>

</body>
</html>
