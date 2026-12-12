<?php
require_once "../../config/auth.php";
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once "../../config/database.php";
require_once "../../config/guru_access.php";
require_once "../../includes/ui_helper.php";


$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_sekolah' => 'SDN CIBURAYUT 01', 'nama_aplikasi' => 'SICIBU', 'kecamatan' => 'Cigombong', 'kabupaten_kota' => 'Bogor', 'npsn' => '20201005', 'logo_sekolah' => ''];
$nama_sekolah_kartu = strtoupper(trim((string)($school_ctx['nama_sekolah'] ?? 'SDN CIBURAYUT 01'))) ?: 'SDN CIBURAYUT 01';
$qr_prefix_kartu = trim((string)preg_replace('/[^A-Z0-9]+/', '-', $nama_sekolah_kartu), '-') ?: 'SDN-CIBURAYUT-01';
$sub_parts = array_filter([
    !empty($school_ctx['kecamatan']) ? 'Kec. ' . trim((string)$school_ctx['kecamatan']) : '',
    !empty($school_ctx['kabupaten_kota']) ? 'Kab. ' . trim((string)$school_ctx['kabupaten_kota']) : '',
]);
$alamat_singkat_kartu = $sub_parts ? implode(' • ', $sub_parts) : (!empty($school_ctx['npsn']) ? 'NPSN ' . trim((string)$school_ctx['npsn']) : '');

$logo_kartu_url = '';
$logo_rel_cfg = ltrim(str_replace('\\', '/', trim((string)($school_ctx['logo_sekolah'] ?? ''))), '/');
if ($logo_rel_cfg !== '' && is_file(__DIR__ . '/../../' . $logo_rel_cfg)) {
    $logo_kartu_url = '../../' . $logo_rel_cfg;
} elseif (is_file(__DIR__ . '/../../assets/img/logo_sicibu_icon.png')) {
    $logo_kartu_url = '../../assets/img/logo_sicibu_icon.png';
} elseif (is_file(__DIR__ . '/../../assets/img/logo_sicibu.png')) {
    $logo_kartu_url = '../../assets/img/logo_sicibu.png';
}

$mode_raw = strtolower(trim((string)($_GET['mode'] ?? 'siswa')));
$mode = in_array($mode_raw, ['guru', 'ptk'], true) ? 'guru' : 'siswa';
$menu_aktif = 'kartu';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — ' . ($mode === 'guru' ? 'Cetak Kartu Absensi Guru & PTK' : 'Cetak Kartu Absensi Siswa');

function h($v){
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/* Tahun ajaran aktif */
$tahun = null;
$q_tahun = mysqli_query(
    $koneksi,
    "SELECT tahun_ajaran, semester
     FROM tahun_ajaran
     ORDER BY aktif DESC, id_tahun_ajaran DESC
     LIMIT 1"
);
if ($q_tahun) {
    $tahun = mysqli_fetch_assoc($q_tahun);
}

/* Cek apakah tabel siswa sudah memiliki kolom foto */
$kolom_siswa = [];
$q_cols = mysqli_query($koneksi, "SHOW COLUMNS FROM siswa");
if ($q_cols) {
    while ($c = mysqli_fetch_assoc($q_cols)) {
        $kolom_siswa[] = $c['Field'];
    }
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
    $q_kelas = mysqli_query(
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
    if ($types !== '') {
        $st_k = mysqli_prepare($koneksi, $sql_kartu);
        $q_siswa = false;
        if ($st_k) {
            mysqli_stmt_bind_param($st_k, $types, ...$params);
            if (mysqli_stmt_execute($st_k)) $q_siswa = mysqli_stmt_get_result($st_k);
        }
    } else {
        $q_siswa = mysqli_query($koneksi, $sql_kartu);
    }

    if ($q_siswa) {
        while ($r = mysqli_fetch_assoc($q_siswa)) {
            $daftar[] = $r;
        }
    }
} else {
    /* Mode Kartu Guru & Tendik (PTK): gabungkan data aktif dari tabel guru dan users */
    $gcols = [];
    $qgc = mysqli_query($koneksi, "SHOW COLUMNS FROM guru");
    if ($qgc) while ($c = mysqli_fetch_assoc($qgc)) $gcols[$c['Field']] = true;

    $ucols = [];
    $quc = mysqli_query($koneksi, "SHOW COLUMNS FROM users");
    if ($quc) while ($c = mysqli_fetch_assoc($quc)) $ucols[$c['Field']] = true;

    $g_nama_col = isset($gcols['nama']) ? 'nama' : (isset($gcols['nama_guru']) ? 'nama_guru' : null);
    $linked_guru_ids = [];
    $seen_usernames = [];

    if ($g_nama_col) {
        $sel = [
            "g.id_guru",
            "g.`$g_nama_col` AS nama",
            isset($gcols['nip']) ? "g.nip" : "'' AS nip",
            isset($gcols['nuptk']) ? "g.nuptk" : "'' AS nuptk",
            isset($gcols['jabatan']) ? "g.jabatan" : "'' AS jabatan",
            isset($gcols['jenis_ptk']) ? "g.jenis_ptk" : "'' AS jenis_ptk",
            isset($gcols['foto']) ? "g.foto" : "'' AS foto",
        ];
        $has_users_tbl = !empty($ucols);
        if ($has_users_tbl) {
            $sel[] = "(SELECT u.id_user FROM users u WHERE u.id_guru = g.id_guru" . (isset($ucols['school_id']) ? " AND u.school_id = $school_id" : "") . (isset($ucols['status']) ? " AND u.status = 'Aktif'" : "") . " ORDER BY u.id_user ASC LIMIT 1) AS id_user";
            $sel[] = "(SELECT u.username FROM users u WHERE u.id_guru = g.id_guru" . (isset($ucols['school_id']) ? " AND u.school_id = $school_id" : "") . (isset($ucols['status']) ? " AND u.status = 'Aktif'" : "") . " ORDER BY u.id_user ASC LIMIT 1) AS username";
            $sel[] = "(SELECT u.role FROM users u WHERE u.id_guru = g.id_guru" . (isset($ucols['school_id']) ? " AND u.school_id = $school_id" : "") . (isset($ucols['status']) ? " AND u.status = 'Aktif'" : "") . " ORDER BY u.id_user ASC LIMIT 1) AS user_role";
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
        $qg = mysqli_query($koneksi, $sql_g);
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
    }

    if (!empty($ucols)) {
        $uw = ["u.role IN ('Admin','Operator','Guru')"];
        if (isset($ucols['status'])) $uw[] = "u.status = 'Aktif'";
        if (isset($ucols['school_id'])) $uw[] = "u.school_id = $school_id";
        if (isset($ucols['id_guru']) && $linked_guru_ids) {
            $uw[] = "(u.id_guru IS NULL OR u.id_guru = 0 OR u.id_guru NOT IN (" . implode(',', array_map('intval', array_keys($linked_guru_ids))) . "))";
        }
        $sql_u = "SELECT u.id_user, u.username, u.nama, u.role" . (isset($ucols['id_guru']) ? ", u.id_guru" : ", 0 AS id_guru") . " FROM users u WHERE " . implode(' AND ', $uw) . " ORDER BY u.nama ASC";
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
.kartu-page{max-width:1450px}
.page-head{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:18px;flex-wrap:wrap}
.page-head h1{margin:0 0 6px}.page-head p{margin:0}
.mode-tabs{display:inline-flex;gap:8px;padding:6px;border-radius:999px;background:rgba(15,23,42,0.08);border:1px solid rgba(148,163,184,0.28);margin-bottom:18px;flex-wrap:wrap}
.mode-tab{display:inline-flex;align-items:center;gap:8px;padding:10px 18px;border-radius:999px;font-weight:700;font-size:13.5px;text-decoration:none;color:var(--play-text,#1e293b);transition:all .2s ease}
.mode-tab:hover{background:rgba(37,99,235,0.10)}
.mode-tab.active{background:var(--play-cta,linear-gradient(135deg,#2563eb,#0ea5e9));color:#ffffff !important;box-shadow:0 8px 20px rgba(37,99,235,0.24)}
html[data-theme="cyber"] .mode-tabs,html[data-ui-theme="cyber"] .mode-tabs,
html[data-theme="neon"] .mode-tabs,html[data-ui-theme="neon"] .mode-tabs{background:rgba(15,28,48,0.82);border-color:rgba(0,229,255,0.28)}
html[data-theme="cyber"] .mode-tab,html[data-ui-theme="cyber"] .mode-tab,
html[data-theme="neon"] .mode-tab,html[data-ui-theme="neon"] .mode-tab{color:#cbd5e1}
.card{background:#fff;border-radius:18px;box-shadow:0 8px 25px rgba(15,35,70,.07);padding:20px;margin-bottom:20px}
.filters{display:grid;grid-template-columns:2fr 1fr auto;gap:14px;align-items:end}
.filters.filters-guru{grid-template-columns:1fr auto}
label{display:block;font-size:13px;font-weight:600;color:#334155;margin-bottom:7px}
.fc{width:100%;height:42px;border:1px solid #dbe4ef;border-radius:10px;padding:0 11px;background:#fff;outline:none;box-sizing:border-box}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:0;border-radius:10px;padding:11px 16px;font-weight:600;text-decoration:none;cursor:pointer}
.pri{background:linear-gradient(135deg,#2388f5,#1265dc);color:#fff;box-shadow:0 8px 18px rgba(18,101,220,.18)}
.sec{background:#eef3f9;color:#334155}
.count{font-size:14px;color:#64748b;margin-bottom:12px}
.note{padding:12px 14px;background:#eef6ff;border:1px solid #d8e8fb;color:#245c9b;border-radius:10px;font-size:13px;margin-bottom:15px}
.print-area{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.id-card{position:relative;width:100%;aspect-ratio:551 / 870;overflow:hidden;background:#fff url('../../assets/images/template_kartu_absensi.png') center/cover no-repeat;border-radius:14px;box-shadow:0 6px 18px rgba(15,35,70,.10);break-inside:avoid;page-break-inside:avoid}
.photo-wrap{position:absolute;left:29.2%;top:24.6%;width:41.6%;aspect-ratio:1;border-radius:50%;background:#fff;border:4px solid rgba(255,255,255,.95);overflow:hidden;box-shadow:0 3px 14px rgba(0,0,0,.18);display:flex;align-items:center;justify-content:center}
.photo-wrap img{width:100%;height:100%;object-fit:contain;display:block;background:#fff}
.photo-empty{width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:#aab4bf;font-size:38px;font-weight:700}
.student-name{position:absolute;left:6%;right:6%;top:53.0%;text-align:center;font-size:clamp(9px,1.3vw,20px);line-height:1.05;font-weight:800;color:#111827;text-transform:uppercase;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.student-meta{position:absolute;left:9%;right:9%;top:57.2%;text-align:center;font-size:clamp(7px,.9vw,12px);line-height:1.35;font-weight:700;color:#374151}
.qr-box{position:absolute;width:31%;aspect-ratio:1;left:34.5%;bottom:6.4%;background:#fff;border-radius:6px;padding:2%;box-shadow:0 2px 8px rgba(0,0,0,.12)}
.qr-box img{width:100%;height:100%;display:block}
.qr-label{position:absolute;left:25%;right:25%;bottom:2.9%;text-align:center;font-size:clamp(5px,.55vw,8px);font-weight:700;color:#374151}
.one-print{position:absolute;top:10px;right:10px;z-index:5;border:1px solid rgba(255,255,255,.5);background:rgba(15,23,42,.55);color:#fff;border-radius:8px;padding:5px 9px;cursor:pointer;font-size:11px;font-weight:700}
.empty{text-align:center;color:#94a3b8;padding:55px 15px}

/* Template Portrait Khusus Kartu Absensi Guru & PTK (Navy + Gold + Cyan) */
.print-area.mode-guru{grid-template-columns:repeat(3,minmax(0,320px));justify-content:center;gap:20px}
.id-card.id-card-guru,
html[data-theme] .main-content .id-card.id-card-guru,
html[data-ui-theme] .main-content .id-card.id-card-guru{
  aspect-ratio:54 / 85;
  background:#ffffff !important;
  background-image:radial-gradient(circle at 92% 76%, rgba(14,165,233,0.08) 0%, transparent 45%), radial-gradient(circle at 10% 35%, rgba(245,158,11,0.07) 0%, transparent 40%) !important;
  color:#0f172a !important;
  border:1.5px solid #cbd5e1 !important;
  border-radius:14px !important;
  display:flex;
  flex-direction:column;
  justify-content:space-between;
  box-shadow:0 12px 28px rgba(15,23,42,0.14);
}
.gc-head,
html[data-theme] .main-content .id-card-guru .gc-head,
html[data-ui-theme] .main-content .id-card-guru .gc-head{
  position:relative;
  background:linear-gradient(135deg,#091936 0%,#16356b 60%,#0284c7 100%) !important;
  color:#ffffff !important;
  padding:11px 12px 9px;
  border-bottom:3px solid #f59e0b !important;
  display:flex;
  align-items:center;
  gap:9px;
  text-align:left;
}
.gc-head-logo{width:34px;height:34px;border-radius:9px;background:rgba(255,255,255,0.96);padding:2px;display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 2px 6px rgba(0,0,0,0.22);overflow:hidden}
.gc-head-logo img{width:100%;height:100%;object-fit:contain;display:block}
.gc-head-txt{min-width:0;flex:1;padding-right:34px}
.gc-type-pill{display:inline-block;font-size:8.5px;font-weight:800;letter-spacing:0.6px;text-transform:uppercase;color:#0f172a !important;background:linear-gradient(135deg,#fde68a,#f59e0b) !important;padding:2px 7px;border-radius:999px;margin-bottom:3px}
.gc-school-name{font-size:10.5px;font-weight:800;line-height:1.15;color:#ffffff !important;text-transform:uppercase;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gc-school-sub{font-size:8px;font-weight:600;color:#bae6fd !important;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:1px}
.gc-body{padding:11px 13px 6px;display:flex;flex-direction:column;align-items:center;text-align:center;flex:1;justify-content:center}
.gc-photo{width:82px;height:82px;border-radius:50%;border:3px solid #f59e0b;box-shadow:0 0 0 2px rgba(2,132,199,0.26),0 5px 14px rgba(15,23,42,0.16);background:linear-gradient(135deg,#e0f2fe,#dbeafe);overflow:hidden;display:flex;align-items:center;justify-content:center;margin-bottom:8px}
.gc-photo img{width:100%;height:100%;object-fit:cover;object-position:center top;display:block}
.gc-photo-fallback{width:100%;height:100%;display:flex;align-items:center;justify-content:center;flex-direction:column;background:linear-gradient(135deg,#1e3a8a,#0284c7);color:#ffffff !important;font-weight:800;font-size:24px;letter-spacing:0.5px}
.gc-name,
html[data-theme] .main-content .id-card-guru .gc-name{
  font-size:13.5px;
  font-weight:800;
  line-height:1.2;
  color:#0f172a !important;
  margin:0 0 5px;
  display:-webkit-box;
  -webkit-line-clamp:2;
  -webkit-box-orient:vertical;
  overflow:hidden;
  word-break:break-word;
}
.gc-role{
  display:inline-block;
  font-size:9.5px;
  font-weight:800;
  text-transform:uppercase;
  letter-spacing:0.35px;
  color:#1e3a8a !important;
  background:#fef3c7 !important;
  border:1px solid #f59e0b !important;
  padding:2.5px 9px;
  border-radius:999px;
  margin-bottom:8px;
  max-width:100%;
  white-space:nowrap;
  overflow:hidden;
  text-overflow:ellipsis;
}
.gc-ids{width:100%;background:#f8fafc !important;border:1px solid #e2e8f0 !important;border-radius:9px;padding:6px 8px;text-align:left;font-size:9.2px;line-height:1.42;color:#334155 !important;box-sizing:border-box}
.gc-id-row{display:flex;justify-content:space-between;gap:6px;white-space:nowrap;overflow:hidden}
.gc-id-row b{color:#64748b !important;font-weight:700;flex-shrink:0}
.gc-id-row span{color:#0f172a !important;font-weight:700;font-family:monospace;overflow:hidden;text-overflow:ellipsis}
.gc-foot{padding:4px 12px 10px;display:flex;flex-direction:column;align-items:center}
.gc-qr{width:76px;height:76px;padding:4px;background:#ffffff !important;border:1.5px solid #cbd5e1;border-radius:8px;box-shadow:0 2px 8px rgba(15,23,42,0.08);display:flex;align-items:center;justify-content:center}
.gc-qr img{width:100%;height:100%;display:block}
.gc-qr-label{margin-top:4px;font-size:7.6px;font-weight:800;letter-spacing:0.4px;color:#0f172a !important;text-transform:uppercase}
.gc-foot-bar{width:100%;background:linear-gradient(90deg,#091936 0%,#16356b 70%,#b45309 100%) !important;color:#f8fafc !important;font-size:7.5px;font-weight:700;letter-spacing:0.7px;text-align:center;padding:4px 6px;text-transform:uppercase}

@media(max-width:1000px){.filters{grid-template-columns:1fr 1fr}.filters.filters-guru{grid-template-columns:1fr}.print-area,.print-area.mode-guru{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:600px){.filters,.filters.filters-guru,.print-area{grid-template-columns:1fr}.print-area.mode-guru{grid-template-columns:minmax(0,320px)}.page-head{align-items:flex-start;flex-direction:column}}
@media print{
 @page{size:A4 portrait;margin:6mm}
 html,body,
 html[data-theme="cyber"],html[data-ui-theme="cyber"],
 html[data-theme="cyber"] body,html[data-ui-theme="cyber"] body,
 html[data-theme="neon"],html[data-ui-theme="neon"],
 html[data-theme="neon"] body,html[data-ui-theme="neon"] body{background:#ffffff!important;color:#000000!important;margin:0!important;padding:0!important}
 .sidebar,.page-head,.mode-tabs,.filter-card,.no-print,.count,.note,.playful-orbs,.page-nav-bar,.top-right-tools,.global-ta,.app-notif,.mobile-menu-toggle,.app-toast-wrap{display:none!important}
 .main-content{margin:0!important;padding:0!important;background:#ffffff!important}
 .kartu-page{max-width:none!important}
 .card,
 html[data-theme] .main-content .card,
 html[data-ui-theme] .main-content .card{margin:0!important;padding:0!important;box-shadow:none!important;border:0!important;border-radius:0!important;background:transparent!important}
 .print-area{display:grid!important;grid-template-columns:repeat(3,1fr)!important;gap:4mm!important}
 .id-card{width:100%!important;aspect-ratio:551/870!important;border-radius:0!important;box-shadow:none!important;break-inside:avoid!important;page-break-inside:avoid!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
 .one-print{display:none!important}

 /* Presisi ukuran standar ID Card Portrait 54mm x 85mm (9 kartu per lembar A4) untuk Kartu Guru & PTK */
 .print-area.mode-guru{grid-template-columns:repeat(3,54mm)!important;justify-content:center!important;gap:4.5mm!important}
 html[data-theme] .main-content .id-card.id-card-guru,
 html[data-ui-theme] .main-content .id-card.id-card-guru,
 .id-card.id-card-guru{width:54mm!important;height:85mm!important;aspect-ratio:auto!important;border:0.35mm solid #94a3b8!important;border-radius:2.5mm!important;background:#ffffff!important;color:#0f172a!important;box-shadow:none!important;break-inside:avoid!important;page-break-inside:avoid!important}
 html[data-theme] .main-content .id-card-guru .gc-head,
 html[data-ui-theme] .main-content .id-card-guru .gc-head,
 .id-card-guru .gc-head{padding:2.3mm 2.6mm 2mm!important;gap:2mm!important;background:linear-gradient(135deg,#091936 0%,#16356b 60%,#0284c7 100%)!important;border-bottom:0.7mm solid #f59e0b!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
 html[data-theme] .main-content .id-card-guru .gc-head-logo,
 .id-card-guru .gc-head-logo{width:7.2mm!important;height:7.2mm!important;border-radius:1.8mm!important;background:#ffffff!important}
 .id-card-guru .gc-head-txt{padding-right:0!important}
 html[data-theme] .main-content .id-card-guru .gc-type-pill,
 .id-card-guru .gc-type-pill{font-size:5.2pt!important;padding:0.4mm 1.5mm!important;background:#f59e0b!important;color:#0f172a!important;margin-bottom:0.5mm!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
 html[data-theme] .main-content .id-card-guru .gc-school-name,
 .id-card-guru .gc-school-name{font-size:6.5pt!important;color:#ffffff!important}
 html[data-theme] .main-content .id-card-guru .gc-school-sub,
 .id-card-guru .gc-school-sub{font-size:5pt!important;color:#e0f2fe!important}
 .id-card-guru .gc-body{padding:2.2mm 2.8mm 1.2mm!important}
 .id-card-guru .gc-photo{width:19.5mm!important;height:19.5mm!important;border:0.65mm solid #f59e0b!important;margin-bottom:1.6mm!important}
 html[data-theme] .main-content .id-card-guru .gc-photo-fallback,
 .id-card-guru .gc-photo-fallback{background:#1e3a8a!important;color:#ffffff!important;font-size:11pt!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
 html[data-theme] .main-content .id-card-guru .gc-name,
 .id-card-guru .gc-name{font-size:8.2pt!important;line-height:1.16!important;color:#0f172a!important;margin-bottom:1.1mm!important}
 html[data-theme] .main-content .id-card-guru .gc-role,
 .id-card-guru .gc-role{font-size:5.8pt!important;padding:0.45mm 2.2mm!important;background:#fef3c7!important;color:#1e3a8a!important;border:0.25mm solid #f59e0b!important;margin-bottom:1.6mm!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
 html[data-theme] .main-content .id-card-guru .gc-ids,
 .id-card-guru .gc-ids{padding:1.2mm 1.8mm!important;border-radius:1.6mm!important;font-size:5.8pt!important;line-height:1.32!important;background:#f8fafc!important;border:0.25mm solid #cbd5e1!important}
 html[data-theme] .main-content .id-card-guru .gc-id-row b,
 .id-card-guru .gc-id-row b{color:#475569!important}
 html[data-theme] .main-content .id-card-guru .gc-id-row span,
 .id-card-guru .gc-id-row span{color:#0f172a!important}
 .id-card-guru .gc-foot{padding:0.8mm 2.8mm 1.8mm!important}
 .id-card-guru .gc-qr{width:20mm!important;height:20mm!important;padding:0.8mm!important;border:0.3mm solid #94a3b8!important;border-radius:1.4mm!important;background:#ffffff!important}
 html[data-theme] .main-content .id-card-guru .gc-qr-label,
 .id-card-guru .gc-qr-label{font-size:4.8pt!important;margin-top:0.8mm!important;color:#0f172a!important}
 html[data-theme] .main-content .id-card-guru .gc-foot-bar,
 .id-card-guru .gc-foot-bar{font-size:4.8pt!important;padding:0.8mm 1.5mm!important;background:#091936!important;color:#ffffff!important;-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important}
}
</style>

<main class="main-content">
<div class="kartu-page">

<div class="page-head">
<div>
<h1><?= $mode === 'guru' ? 'Cetak Kartu Absensi Guru &amp; PTK' : 'Cetak Kartu Absensi Siswa' ?></h1>
<p><?= $mode === 'guru'
    ? 'ID Card QR Code resmi ' . h($nama_sekolah_kartu) . ' untuk absensi Guru &amp; Tenaga Kependidikan.'
    : 'Template portrait ' . h($nama_sekolah_kartu) . ' dengan foto siswa dan QR Code.' ?></p>
</div>
<div style="display:flex;gap:8px;flex-wrap:wrap" class="no-print">
<a href="scan_qr.php?mode=<?=h($mode)?>" class="btn sec">📷 <?= $mode === 'guru' ? 'Buka Scanner QR Guru' : 'Buka Scanner QR' ?></a>
<button type="button" class="btn pri" onclick="window.print()">🖨️ <?= $mode === 'guru' ? 'Cetak Semua Kartu Guru' : 'Cetak Semua Kartu Siswa' ?></button>
</div>
</div>

<div class="mode-tabs no-print" role="tablist" aria-label="Pilih Jenis Kartu Absensi">
<a class="mode-tab <?= $mode === 'siswa' ? 'active' : '' ?>" href="cetak_kartu.php?mode=siswa">🎓 Kartu Siswa</a>
<a class="mode-tab <?= $mode === 'guru' ? 'active' : '' ?>" href="cetak_kartu.php?mode=guru">👨‍🏫 Kartu Guru &amp; PTK</a>
</div>

<div class="card filter-card no-print">
<form method="get">
<input type="hidden" name="mode" value="<?=h($mode)?>">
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
<option value="<?=$k['id_kelas']?>" <?=$id_kelas===(int)$k['id_kelas']?'selected':''?>>Kelas <?=h($k['nama_kelas'])?></option>
<?php endforeach;?>
</select>
</div>
<?php endif; ?>
<div style="display:flex;gap:8px">
<button class="btn pri">🔎 Tampilkan</button>
<a class="btn sec" href="cetak_kartu.php?mode=<?=h($mode)?>">Reset</a>
</div>
</div>
</form>
</div>

<?php if ($mode === 'siswa'): ?>
<div class="note no-print">
📸 Foto siswa akan diambil dari kolom <strong>foto</strong> pada tabel siswa. Bila kolom tersebut belum ada, sistem juga mencari file foto berdasarkan ID siswa di
<strong>assets/images/siswa/</strong> dengan format JPG, JPEG, PNG, atau WEBP.
</div>

<div class="count no-print">
🎫 <strong><?=count($daftar)?></strong> kartu siswa tersedia
</div>

<div class="card">
<?php if($daftar): ?>

<div class="print-area">

<?php foreach($daftar as $s): ?>
<?php
$foto = cari_foto_siswa($s);

$qr_data = $qr_prefix_kartu . '|ID:' . (int)$s['id_siswa'] .
           '|NISN:' . ($s['nisn'] ?: '-') .
           '|NAMA:' . $s['nama_siswa'] .
           '|KELAS:' . ($s['nama_kelas'] ?: '-');

$qr_url = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&margin=0&data=' . rawurlencode($qr_data);
?>

<div class="id-card">

<div class="one-print no-print" onclick="printOne(this)">🖨️ Cetak</div>

<div class="photo-wrap">
<?php if($foto): ?>
<img src="<?=h($foto)?>" alt="Foto <?=h($s['nama_siswa'])?>">
<?php else: ?>
<div class="photo-empty">👤</div>
<?php endif; ?>
</div>

<div class="student-name" title="<?=h($s['nama_siswa'])?>"><?=h($s['nama_siswa'])?></div>

<div class="student-meta">
NISN: <?=h($s['nisn'] ?: '-')?>
</div>

<div class="qr-box">
<img src="<?=h($qr_url)?>" alt="QR Code <?=h($s['nama_siswa'])?>">
</div>

<div class="qr-label">SCAN UNTUK IDENTITAS SISWA</div>

</div>

<?php endforeach; ?>

</div>

<?php else: ?>
<div class="empty">Tidak ada siswa aktif yang sesuai dengan filter.</div>
<?php endif; ?>
</div>

<?php else: ?>
<div class="note no-print">
🪪 Kartu Guru &amp; PTK berukuran presisi ID Card standar (<strong>5,4 × 8,5 cm</strong> / 9 kartu per lembar A4) dan QR Code terhubung langsung ke scanner absensi guru SICIBU. Foto diambil dari Data Guru (<code>assets/images/guru/</code>).
</div>

<div class="count no-print">
👨‍🏫 <strong><?=count($daftar_guru)?></strong> kartu Guru &amp; PTK siap dicetak
</div>

<div class="card">
<?php if($daftar_guru): ?>

<div class="print-area mode-guru">

<?php foreach($daftar_guru as $g): ?>
<?php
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
$foto_ptk = cari_foto_ptk($g);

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
$qr_url = 'https://api.qrserver.com/v1/create-qr-code/?size=300x300&margin=0&data=' . rawurlencode($qr_data);
?>

<div class="id-card id-card-guru">

<div class="one-print no-print" onclick="printOne(this)">🖨️ Cetak</div>

<div class="gc-head">
    <div class="gc-head-logo">
        <?php if ($logo_kartu_url !== ''): ?>
            <img src="<?=h($logo_kartu_url)?>" alt="Logo">
        <?php else: ?>
            <span style="font-size:15px">🎓</span>
        <?php endif; ?>
    </div>
    <div class="gc-head-txt">
        <div class="gc-type-pill">KARTU ABSENSI GURU</div>
        <div class="gc-school-name" title="<?=h($nama_sekolah_kartu)?>"><?=h($nama_sekolah_kartu)?></div>
        <?php if ($alamat_singkat_kartu !== ''): ?>
            <div class="gc-school-sub"><?=h($alamat_singkat_kartu)?></div>
        <?php endif; ?>
    </div>
</div>

<div class="gc-body">
    <div class="gc-photo">
        <?php if ($foto_ptk !== ''): ?>
            <img src="<?=h($foto_ptk)?>" alt="Foto <?=h($nama_ptk)?>">
        <?php else: ?>
            <div class="gc-photo-fallback" aria-label="<?=h($nama_ptk)?>"><?=h($inisial)?></div>
        <?php endif; ?>
    </div>

    <div class="gc-name" title="<?=h($nama_ptk)?>"><?=h($nama_ptk)?></div>
    <div class="gc-role" title="<?=h($jabatan_tampil)?>"><?=h($jabatan_tampil)?></div>

    <div class="gc-ids">
        <div class="gc-id-row"><b>NIP</b><span><?=h($nip !== '' ? $nip : '-')?></span></div>
        <div class="gc-id-row"><b>NUPTK</b><span><?=h($nuptk !== '' ? $nuptk : '-')?></span></div>
        <div class="gc-id-row"><b>Akun</b><span><?=h($username !== '' ? $username : '-')?></span></div>
    </div>
</div>

<div class="gc-foot">
    <div class="gc-qr">
        <img src="<?=h($qr_url)?>" alt="QR <?=h($nama_ptk)?>">
    </div>
    <div class="gc-qr-label">SCAN UNTUK ABSENSI GURU &amp; PTK</div>
</div>

<div class="gc-foot-bar"><?=h($school_ctx['nama_aplikasi'] ?? 'SICIBU')?> • ID CARD PTK</div>

</div>

<?php endforeach; ?>

</div>

<?php else: ?>
<div class="empty">Tidak ada guru atau tenaga kependidikan aktif yang sesuai dengan pencarian.</div>
<?php endif; ?>
</div>
<?php endif; ?>

</div>
</main>

<script>
function printOne(button){
    const cards=document.querySelectorAll('.id-card');
    const target=button.closest('.id-card');
    cards.forEach(function(card){
        if(card!==target) card.style.display='none';
    });
    window.print();
    cards.forEach(function(card){
        card.style.display='';
    });
}
</script>

</body>
</html>