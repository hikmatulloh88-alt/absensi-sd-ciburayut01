<?php
require_once __DIR__ . '/_init.php';
require_once dirname(__DIR__, 2) . '/config/tabungan.php';

function ps_clean_str($v, int $max = 250): ?string
{
    $s = trim((string)($v ?? ''));
    if ($s === '') return null;
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s);
    if ($s === null || $s === '') return null;
    return mb_substr($s, 0, $max, 'UTF-8');
}

/* Cek struktur kolom aktual pada tabel siswa (aman untuk DB lama & PHP 8+). */
$siswa_cols = [];
try {
    $qc = @mysqli_query($koneksi, "SHOW COLUMNS FROM siswa");
    if ($qc) {
        while ($rc = mysqli_fetch_assoc($qc)) {
            $siswa_cols[$rc['Field']] = true;
        }
    }
    if (!isset($siswa_cols['no_wa_aktif'])) {
        if (@mysqli_query($koneksi, "ALTER TABLE siswa ADD COLUMN no_wa_aktif VARCHAR(25) NULL AFTER hp")) {
            $siswa_cols['no_wa_aktif'] = true;
        }
    }
} catch (Throwable $e) {
    error_log('[portal_siswa/profil cols] ' . $e->getMessage());
}

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$ringkasan_tabungan = tabungan_ringkasan_siswa($koneksi, $school_id, $id_siswa_login);
$alert = '';
$alert_type = 'success';

if (isset($_GET['saved']) && $_GET['saved'] === '1') {
    $alert = 'Biodata dan kontak berhasil diperbarui. Perubahan langsung tersinkron ke data sekolah.';
    $alert_type = 'success';
}

/* Daftar kolom yang DIIZINKAN untuk diedit siswa.
 * NIS, NISN, NIK, dan nama_ibu sengaja TIDAK dimasukkan ke allowlist ini (terkunci permanen untuk siswa). */
$editable_cols = [
    'nama_siswa'               => 150,
    'nama_panggilan'           => 80,
    'jenis_kelamin'            => 10,
    'tempat_lahir'             => 100,
    'tanggal_lahir'            => 20,
    'no_registrasi_akta_lahir' => 100,
    'agama'                    => 40,
    'kewarganegaraan'          => 50,
    'anak_ke'                  => 10,
    'jml_saudara_kandung'      => 20,
    'jml_saudara_tiri'         => 20,
    'jml_saudara_angkat'       => 20,
    'bahasa_sehari'            => 100,
    'berat_badan'              => 30,
    'tinggi_badan'             => 30,
    'golongan_darah'           => 10,
    'penyakit_pernah_diderita' => 255,
    'kelainan_jasmani'         => 255,
    'alamat'                   => 255,
    'dusun'                    => 100,
    'rt'                       => 10,
    'rw'                       => 10,
    'kelurahan'                => 150,
    'kecamatan'                => 150,
    'kode_pos'                 => 10,
    'no_wa_aktif'              => 25,
    'hp'                       => 50,
    'telepon'                  => 50,
    'email'                    => 150,
    'bertempat_tinggal_pada'   => 100,
    'jenis_tinggal'            => 100,
    'alat_transportasi'        => 100,
    'jarak_rumah_km'           => 30,
    'nama_ayah'                => 150,
    'ayah_tahun_lahir'         => 10,
    'ayah_pendidikan'          => 100,
    'ayah_pekerjaan'           => 100,
    'ayah_penghasilan'         => 100,
    'ibu_tahun_lahir'          => 10,
    'ibu_pendidikan'           => 100,
    'ibu_pekerjaan'            => 100,
    'ibu_penghasilan'          => 100,
    'nama_wali'                => 150,
    'wali_hubungan'            => 80,
    'wali_pendidikan'          => 100,
    'wali_pekerjaan'           => 100,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['aksi'] ?? '', ['simpan_biodata', 'simpan_profil'], true)) {
    try {
        /* Validasi khusus kolom wajib & format */
        $nama_baru = trim((string)($_POST['nama_siswa'] ?? ($siswa_login['nama_siswa'] ?? '')));
        if ($nama_baru === '') {
            throw new RuntimeException('Nama lengkap siswa tidak boleh kosong.');
        }

        $wa_raw   = trim((string)($_POST['no_wa_aktif'] ?? ''));
        $wa_clean = preg_replace('/[^0-9+]/', '', $wa_raw);
        if ($wa_clean !== '' && !preg_match('/^(?:\+62|62|0)[0-9]{8,15}$/', $wa_clean)) {
            throw new RuntimeException('Nomor WhatsApp aktif belum valid. Gunakan contoh 081234567890 atau +6281234567890.');
        }

        $email_raw = trim((string)($_POST['email'] ?? ''));
        if ($email_raw !== '' && !filter_var($email_raw, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Format alamat email tidak valid.');
        }

        $tgl_raw = trim((string)($_POST['tanggal_lahir'] ?? ''));
        if ($tgl_raw !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_raw)) {
            throw new RuntimeException('Format tanggal lahir harus YYYY-MM-DD.');
        }

        $sets  = [];
        $types = '';
        $vals  = [];

        foreach ($editable_cols as $col => $maxLen) {
            if (!isset($siswa_cols[$col])) continue;
            if (!array_key_exists($col, $_POST)) continue;

            $raw = $_POST[$col];
            if ($col === 'jenis_kelamin') {
                $jk = strtoupper(trim((string)$raw));
                $clean = in_array($jk, ['L', 'P'], true) ? $jk : 'L';
            } elseif ($col === 'no_wa_aktif') {
                $clean = ($wa_clean === '') ? null : mb_substr($wa_clean, 0, $maxLen, 'UTF-8');
            } elseif ($col === 'tanggal_lahir') {
                $clean = ($tgl_raw === '') ? null : $tgl_raw;
            } else {
                $clean = ps_clean_str($raw, $maxLen);
            }

            $sets[] = "`$col` = ?";
            $types .= 's';
            $vals[] = $clean;
        }

        /* Sinkronkan kolom legacy no_akta jika tersedia */
        if (isset($siswa_cols['no_akta']) && array_key_exists('no_registrasi_akta_lahir', $_POST)) {
            $sets[] = "`no_akta` = ?";
            $types .= 's';
            $vals[] = ps_clean_str($_POST['no_registrasi_akta_lahir'], 100);
        }

        if ($sets) {
            mysqli_begin_transaction($koneksi);

            $sql = "UPDATE siswa SET " . implode(', ', $sets) . " WHERE id_siswa = ? AND school_id = ?";
            $st_up = mysqli_prepare($koneksi, $sql);
            if (!$st_up) {
                throw new RuntimeException('Gagal menyiapkan penyimpanan data siswa.');
            }
            $types .= 'ii';
            $vals[] = $id_siswa_login;
            $vals[] = $school_id;
            mysqli_stmt_bind_param($st_up, $types, ...$vals);
            if (!mysqli_stmt_execute($st_up)) {
                mysqli_stmt_close($st_up);
                throw new RuntimeException('Biodata gagal disimpan. Silakan coba lagi.');
            }
            mysqli_stmt_close($st_up);

            /* Sinkronkan users.nama jika akun siswa terhubung di tabel users */
            $nama_clean = ps_clean_str($nama_baru, 150);
            if ($nama_clean !== null) {
                $st_u = @mysqli_prepare($koneksi, "UPDATE users SET nama = ? WHERE id_siswa = ? AND school_id = ?");
                if ($st_u) {
                    mysqli_stmt_bind_param($st_u, 'sii', $nama_clean, $id_siswa_login, $school_id);
                    @mysqli_stmt_execute($st_u);
                    @mysqli_stmt_close($st_u);
                }
                if (isset($_SESSION['nama'])) {
                    $_SESSION['nama'] = $nama_clean;
                }
            }

            /* Sinkronkan field bersama pada record buku_induk bila record sudah ada */
            try {
                $book_cols = [];
                $qt_bi = @mysqli_query($koneksi, "SHOW TABLES LIKE 'buku_induk'");
                if ($qt_bi && mysqli_num_rows($qt_bi) > 0) {
                    $qb = @mysqli_query($koneksi, "SHOW COLUMNS FROM buku_induk");
                    if ($qb) {
                        while ($rb = mysqli_fetch_assoc($qb)) {
                            $book_cols[$rb['Field']] = true;
                        }
                    }
                }
                if ($book_cols) {
                    $bi_sql = isset($book_cols['school_id'])
                        ? "SELECT id_buku_induk FROM buku_induk WHERE school_id = ? AND id_siswa = ? ORDER BY id_buku_induk DESC LIMIT 1"
                        : "SELECT id_buku_induk FROM buku_induk WHERE id_siswa = ? ORDER BY id_buku_induk DESC LIMIT 1";
                    $st_bi_chk = @mysqli_prepare($koneksi, $bi_sql);
                    $bi_id = 0;
                    if ($st_bi_chk) {
                        if (isset($book_cols['school_id'])) {
                            mysqli_stmt_bind_param($st_bi_chk, 'ii', $school_id, $id_siswa_login);
                        } else {
                            mysqli_stmt_bind_param($st_bi_chk, 'i', $id_siswa_login);
                        }
                        mysqli_stmt_execute($st_bi_chk);
                        $rb_id = mysqli_stmt_get_result($st_bi_chk);
                        if ($rb_id && ($rw_id = mysqli_fetch_assoc($rb_id))) {
                            $bi_id = (int)$rw_id['id_buku_induk'];
                        }
                        mysqli_stmt_close($st_bi_chk);
                    }
                    if ($bi_id > 0) {
                        $sync_map = [
                            'kewarganegaraan'          => ['post' => 'kewarganegaraan', 'max' => 50],
                            'jml_saudara_tiri'         => ['post' => 'jml_saudara_tiri', 'max' => 20],
                            'jml_saudara_angkat'       => ['post' => 'jml_saudara_angkat', 'max' => 20],
                            'bahasa_keluarga'          => ['post' => 'bahasa_sehari', 'max' => 100],
                            'golongan_darah'           => ['post' => 'golongan_darah', 'max' => 10],
                            'penyakit_pernah_diderita' => ['post' => 'penyakit_pernah_diderita', 'max' => 255],
                            'kelainan_jasmani'         => ['post' => 'kelainan_jasmani', 'max' => 255],
                            'berat_badan'              => ['post' => 'berat_badan', 'max' => 30],
                            'tinggi_badan'             => ['post' => 'tinggi_badan', 'max' => 30],
                            'jarak_rumah_ke_sekolah'   => ['post' => 'jarak_rumah_km', 'max' => 50],
                            'wali_hubungan'            => ['post' => 'wali_hubungan', 'max' => 80],
                        ];
                        $b_sets = [];
                        $b_types = '';
                        $b_vals = [];
                        foreach ($sync_map as $b_col => $cfg) {
                            if (isset($book_cols[$b_col]) && array_key_exists($cfg['post'], $_POST)) {
                                $b_sets[] = "`$b_col` = ?";
                                $b_types .= 's';
                                $b_vals[] = ps_clean_str($_POST[$cfg['post']], $cfg['max']);
                            }
                        }
                        if ($b_sets) {
                            $st_bu = @mysqli_prepare($koneksi, "UPDATE buku_induk SET " . implode(', ', $b_sets) . " WHERE id_buku_induk = ?");
                            if ($st_bu) {
                                $b_types .= 'i';
                                $b_vals[] = $bi_id;
                                mysqli_stmt_bind_param($st_bu, $b_types, ...$b_vals);
                                @mysqli_stmt_execute($st_bu);
                                @mysqli_stmt_close($st_bu);
                            }
                        }
                    }
                }
            } catch (Throwable $eb) {
                error_log('[portal_siswa/profil sync_bi] ' . $eb->getMessage());
            }

            mysqli_commit($koneksi);
            header('Location: profil.php?saved=1');
            exit;
        }
    } catch (Throwable $e) {
        @mysqli_rollback($koneksi);
        error_log('[portal_siswa/profil save] ' . $e->getMessage());
        $alert = $e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kendala saat menyimpan biodata. Silakan coba lagi.';
        $alert_type = 'danger';
    }
}

/* Ambil ulang data terbaru. */
$st2 = mysqli_prepare($koneksi, "SELECT s.*, k.nama_kelas, k.tingkat FROM siswa s LEFT JOIN kelas k ON k.id_kelas=s.id_kelas WHERE s.id_siswa=? AND s.school_id=? LIMIT 1");
if ($st2) {
    mysqli_stmt_bind_param($st2, 'ii', $id_siswa_login, $school_id);
    mysqli_stmt_execute($st2);
    $r2 = mysqli_stmt_get_result($st2);
    if ($r2 && ($row2 = mysqli_fetch_assoc($r2))) {
        $siswa_login = $row2;
    }
    mysqli_stmt_close($st2);
}

$val = function (string $key, string $default = '') use ($siswa_login): string {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && array_key_exists($key, $_POST)) {
        return trim((string)$_POST[$key]);
    }
    $v = trim((string)($siswa_login[$key] ?? ''));
    return $v !== '' ? $v : $default;
};
$valAny = function (array $keys, string $default = '') use ($val): string {
    foreach ($keys as $k) {
        $v = $val($k);
        if ($v !== '') return $v;
    }
    return $default;
};

$kelas_label = function_exists('sicibu_format_kelas')
    ? sicibu_format_kelas($siswa_login['nama_kelas'] ?? '')
    : ('Kelas ' . ($siswa_login['nama_kelas'] ?: '-'));

portal_layout_start('Profil & Biodata Saya', 'profil');
?>
<style>
.profil-hero{display:flex;align-items:center;gap:18px;margin-bottom:20px}
.profil-avatar{width:82px;height:82px;border-radius:22px;background:linear-gradient(135deg,#2563eb,#0f1c3f);display:flex;align-items:center;justify-content:center;color:#fff;font-size:34px;font-weight:800;overflow:hidden;flex:none}
.profil-avatar img{width:100%;height:100%;object-fit:cover}
.profil-name{font-size:22px;font-weight:800;color:#0f1c3f;margin:0 0 4px}
.profil-meta{font-size:13px;color:#64748b}

.lock-card{background:#f8fafc;border:1.5px solid #cbd5e1;border-radius:16px;padding:18px 20px;margin-bottom:20px}
.lock-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px}
.lock-head h2{margin:0;font-size:16px;color:#0f1c3f;display:flex;align-items:center;gap:8px}
.lock-pill{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700;background:#fef3c7;color:#92400e;border:1px solid #fde68a}
.lock-note{font-size:12.5px;color:#475569;margin:0 0 14px;line-height:1.55}
.lock-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
.lock-item{background:#ffffff;border:1px dashed #cbd5e1;border-radius:12px;padding:11px 14px}
.lock-item-label{font-size:11px;text-transform:uppercase;letter-spacing:.04em;color:#64748b;font-weight:700;margin-bottom:4px;display:flex;align-items:center;justify-content:space-between;gap:6px}
.lock-item-val{font-size:14px;font-weight:700;color:#1e293b;word-break:break-word}

.bio-sec-title{margin:22px 0 12px;padding-bottom:8px;border-bottom:1px solid #e2e8f0;font-size:15px;font-weight:800;color:#0f1c3f;display:flex;align-items:center;gap:8px}
.bio-sec-title:first-of-type{margin-top:4px}
.bio-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:14px}
.bio-grid-3{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
.bio-span-2{grid-column:span 2}
.bio-full{grid-column:1 / -1}
.portal-field input[disabled],.portal-field input[readonly]{background:#f1f5f9;color:#475569;border-style:dashed;cursor:not-allowed;opacity:.92}
.label-lock{display:inline-flex;align-items:center;gap:4px;font-size:11px;font-weight:700;color:#b45309;background:#fef3c7;padding:2px 7px;border-radius:999px;margin-left:6px}

.wa-box{margin-top:16px;border:1px solid #bfe6cb;background:#f4fff7;border-radius:14px;padding:16px 18px}
.wa-title{font-size:15px;font-weight:800;color:#17663b;margin-bottom:4px}
.wa-desc{font-size:12.5px;color:#557064;line-height:1.5;margin:0 0 12px}
.wa-input{width:100%;height:44px;border:1px solid #cfe2d5;border-radius:10px;padding:0 13px;font:inherit;background:#fff}
.wa-input:focus{outline:none;border-color:#22a55a;box-shadow:0 0 0 3px rgba(34,165,90,.12)}
.wa-note{font-size:12px;color:#64748b;margin-top:6px}

.bio-actions{margin-top:22px;padding-top:16px;border-top:1px solid #e2e8f0;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px}
.bio-actions-note{font-size:12.5px;color:#64748b}

/* Kontras Tema Gelap (Cyber-Robotics & Neon) */
html[data-theme="cyber"] .lock-card,html[data-ui-theme="cyber"] .lock-card,
html[data-theme="neon"] .lock-card,html[data-ui-theme="neon"] .lock-card{
    background:rgba(15,28,48,0.85);
    border-color:rgba(245,158,11,0.35);
}
html[data-theme="cyber"] .lock-head h2,html[data-ui-theme="cyber"] .lock-head h2,
html[data-theme="neon"] .lock-head h2,html[data-ui-theme="neon"] .lock-head h2,
html[data-theme="cyber"] .bio-sec-title,html[data-ui-theme="cyber"] .bio-sec-title,
html[data-theme="neon"] .bio-sec-title,html[data-ui-theme="neon"] .bio-sec-title,
html[data-theme="cyber"] .lock-item-val,html[data-ui-theme="cyber"] .lock-item-val,
html[data-theme="neon"] .lock-item-val,html[data-ui-theme="neon"] .lock-item-val{
    color:#F8FAFC;
}
html[data-theme="cyber"] .lock-note,html[data-ui-theme="cyber"] .lock-note,
html[data-theme="neon"] .lock-note,html[data-ui-theme="neon"] .lock-note,
html[data-theme="cyber"] .lock-item-label,html[data-ui-theme="cyber"] .lock-item-label,
html[data-theme="neon"] .lock-item-label,html[data-ui-theme="neon"] .lock-item-label,
html[data-theme="cyber"] .bio-actions-note,html[data-ui-theme="cyber"] .bio-actions-note,
html[data-theme="neon"] .bio-actions-note,html[data-ui-theme="neon"] .bio-actions-note{
    color:#CBD5E1;
}
html[data-theme="cyber"] .lock-item,html[data-ui-theme="cyber"] .lock-item,
html[data-theme="neon"] .lock-item,html[data-ui-theme="neon"] .lock-item{
    background:#0B172A;
    border-color:rgba(148,163,184,0.35);
}
html[data-theme="cyber"] .lock-pill,html[data-ui-theme="cyber"] .lock-pill,
html[data-theme="neon"] .lock-pill,html[data-ui-theme="neon"] .lock-pill,
html[data-theme="cyber"] .label-lock,html[data-ui-theme="cyber"] .label-lock,
html[data-theme="neon"] .label-lock,html[data-ui-theme="neon"] .label-lock{
    background:rgba(245,158,11,0.20);
    color:#FDE68A;
    border:1px solid rgba(245,158,11,0.40);
}
html[data-theme="cyber"] .bio-sec-title,html[data-ui-theme="cyber"] .bio-sec-title,
html[data-theme="neon"] .bio-sec-title,html[data-ui-theme="neon"] .bio-sec-title,
html[data-theme="cyber"] .bio-actions,html[data-ui-theme="cyber"] .bio-actions,
html[data-theme="neon"] .bio-actions,html[data-ui-theme="neon"] .bio-actions{
    border-color:rgba(0,229,255,0.22);
}
html[data-theme="cyber"] .portal-field input[disabled],html[data-ui-theme="cyber"] .portal-field input[disabled],
html[data-theme="neon"] .portal-field input[disabled],html[data-ui-theme="neon"] .portal-field input[disabled],
html[data-theme="cyber"] .portal-field input[readonly],html[data-ui-theme="cyber"] .portal-field input[readonly],
html[data-theme="neon"] .portal-field input[readonly],html[data-ui-theme="neon"] .portal-field input[readonly]{
    background:#091324;
    color:#94A3B8;
    border-color:rgba(148,163,184,0.32);
}
html[data-theme="cyber"] input[type="date"],html[data-ui-theme="cyber"] input[type="date"],
html[data-theme="neon"] input[type="date"],html[data-ui-theme="neon"] input[type="date"]{
    color-scheme:dark;
}

@media(max-width:768px){
    .lock-grid,.bio-grid,.bio-grid-3{grid-template-columns:1fr}
    .bio-span-2{grid-column:span 1}
    .profil-hero{align-items:flex-start}
    .profil-avatar{width:68px;height:68px;font-size:28px}
    .profil-name{font-size:19px}
}
</style>

<div class="profil-hero">
    <div class="profil-avatar">
        <?php
        $foto = trim((string)($siswa_login['foto_siswa'] ?? ''));
        if ($foto !== ''):
            $foto_url = '/' . ltrim('absensi_sd/' . $foto, '/');
        ?>
            <img src="<?=ph($foto_url)?>" alt="Foto siswa">
        <?php else: ?>
            👨‍🎓
        <?php endif; ?>
    </div>
    <div style="flex:1;min-width:200px;">
        <h1 class="profil-name">Profil &amp; Biodata Siswa</h1>
        <div class="profil-meta"><?=ph($siswa_login['nama_siswa'])?> &bull; <?=ph($kelas_label)?></div>
    </div>
    <a href="tabungan.php" style="text-decoration:none;background:linear-gradient(135deg,#065f46,#0284c7);color:#fff;padding:12px 16px;border-radius:14px;display:inline-flex;flex-direction:column;gap:2px;box-shadow:0 8px 20px rgba(4,120,87,.2);">
        <span style="font-size:11px;font-weight:700;text-transform:uppercase;opacity:.88;">💰 Saldo Tabungan</span>
        <span style="font-size:20px;font-weight:800;"><?=ph(tabungan_format_rupiah($ringkasan_tabungan['saldo']))?></span>
        <span style="font-size:11.5px;opacity:.9;">Lihat mutasi &rarr;</span>
    </a>
</div>

<?php if ($alert): ?>
<div class="portal-alert portal-alert-<?=ph($alert_type)?>"><?=ph($alert)?></div>
<?php endif; ?>

<!-- KARTU IDENTITAS TERKUNCI -->
<div class="lock-card">
    <div class="lock-head">
        <h2>🔒 Identitas Utama (Terkunci oleh Sekolah)</h2>
        <span class="lock-pill">Tidak dapat diubah siswa</span>
    </div>
    <p class="lock-note">
        Data <strong>NIS</strong>, <strong>NISN</strong>, <strong>NIK</strong>, dan <strong>Nama Ibu Kandung</strong> dikunci agar tetap sinkron dengan data resmi Dapodik &amp; Buku Induk. Jika ada kekeliruan pada kolom yang terkunci, silakan lapor ke Wali Kelas atau Operator Sekolah.
    </p>
    <div class="lock-grid">
        <div class="lock-item">
            <div class="lock-item-label"><span>NIS / NIPD</span><span>🔒</span></div>
            <div class="lock-item-val"><?=ph(($siswa_login['nis'] ?? '') !== '' ? $siswa_login['nis'] : '-')?></div>
        </div>
        <div class="lock-item">
            <div class="lock-item-label"><span>NISN</span><span>🔒</span></div>
            <div class="lock-item-val"><?=ph(($siswa_login['nisn'] ?? '') !== '' ? $siswa_login['nisn'] : '-')?></div>
        </div>
        <div class="lock-item">
            <div class="lock-item-label"><span>NIK Siswa</span><span>🔒</span></div>
            <div class="lock-item-val"><?=ph(($siswa_login['nik'] ?? '') !== '' ? $siswa_login['nik'] : '-')?></div>
        </div>
        <div class="lock-item">
            <div class="lock-item-label"><span>Nama Ibu Kandung</span><span>🔒</span></div>
            <div class="lock-item-val"><?=ph(($siswa_login['nama_ibu'] ?? '') !== '' ? $siswa_login['nama_ibu'] : '-')?></div>
        </div>
        <div class="lock-item">
            <div class="lock-item-label"><span>Kelas / Rombel</span><span>🔒</span></div>
            <div class="lock-item-val"><?=ph($kelas_label)?></div>
        </div>
        <div class="lock-item">
            <div class="lock-item-label"><span>Status Siswa</span><span>🔒</span></div>
            <div class="lock-item-val"><?=ph(($siswa_login['status_siswa'] ?? '') !== '' ? $siswa_login['status_siswa'] : 'Aktif')?></div>
        </div>
    </div>
</div>

<!-- FORM EDIT BIODATA SISWA -->
<div class="portal-card">
    <h2>✏️ Perbarui Biodata &amp; Kontak</h2>
    <form method="post" id="formBiodataSiswa" autocomplete="off">
        <input type="hidden" name="aksi" value="simpan_biodata">

        <div class="bio-sec-title">A. Keterangan Pribadi Siswa</div>
        <div class="bio-grid">
            <div class="portal-field bio-full">
                <label for="f_nama_siswa">Nama Lengkap Siswa *</label>
                <input id="f_nama_siswa" type="text" name="nama_siswa" required maxlength="150" value="<?=ph($val('nama_siswa'))?>">
            </div>
            <div class="portal-field">
                <label for="f_nama_panggilan">Nama Panggilan</label>
                <input id="f_nama_panggilan" type="text" name="nama_panggilan" maxlength="80" placeholder="Contoh: Alfan" value="<?=ph($val('nama_panggilan'))?>">
            </div>
            <div class="portal-field">
                <label for="f_jk">Jenis Kelamin</label>
                <select id="f_jk" name="jenis_kelamin">
                    <option value="L" <?=$val('jenis_kelamin', 'L') === 'L' ? 'selected' : ''?>>Laki-laki</option>
                    <option value="P" <?=$val('jenis_kelamin', 'L') === 'P' ? 'selected' : ''?>>Perempuan</option>
                </select>
            </div>
            <div class="portal-field">
                <label for="f_tempat_lahir">Tempat Lahir</label>
                <input id="f_tempat_lahir" type="text" name="tempat_lahir" maxlength="100" value="<?=ph($val('tempat_lahir'))?>">
            </div>
            <div class="portal-field">
                <label for="f_tanggal_lahir">Tanggal Lahir</label>
                <input id="f_tanggal_lahir" type="date" name="tanggal_lahir" value="<?=ph($val('tanggal_lahir'))?>">
            </div>
            <div class="portal-field">
                <label for="f_no_akta">No. Registrasi Akta Lahir</label>
                <input id="f_no_akta" type="text" name="no_registrasi_akta_lahir" maxlength="100" value="<?=ph($valAny(['no_registrasi_akta_lahir', 'no_akta']))?>">
            </div>
            <div class="portal-field">
                <label for="f_agama">Agama</label>
                <input id="f_agama" type="text" name="agama" list="agamaOpts" maxlength="40" value="<?=ph($val('agama', 'Islam'))?>">
                <datalist id="agamaOpts">
                    <option value="Islam"></option>
                    <option value="Kristen"></option>
                    <option value="Katolik"></option>
                    <option value="Hindu"></option>
                    <option value="Buddha"></option>
                    <option value="Konghucu"></option>
                </datalist>
            </div>
            <div class="portal-field">
                <label for="f_kewarganegaraan">Kewarganegaraan</label>
                <input id="f_kewarganegaraan" type="text" name="kewarganegaraan" maxlength="50" value="<?=ph($val('kewarganegaraan', 'Indonesia'))?>">
            </div>
            <div class="portal-field">
                <label for="f_bahasa">Bahasa Sehari-hari di Rumah</label>
                <input id="f_bahasa" type="text" name="bahasa_sehari" maxlength="100" placeholder="Indonesia / Sunda" value="<?=ph($val('bahasa_sehari', 'Indonesia / Sunda'))?>">
            </div>
        </div>

        <div class="bio-grid-3" style="margin-top:14px">
            <div class="portal-field">
                <label for="f_anak_ke">Anak ke-</label>
                <input id="f_anak_ke" type="text" name="anak_ke" maxlength="10" inputmode="numeric" value="<?=ph($val('anak_ke'))?>">
            </div>
            <div class="portal-field">
                <label for="f_sdr_kandung">Jml. Saudara Kandung</label>
                <input id="f_sdr_kandung" type="text" name="jml_saudara_kandung" maxlength="20" inputmode="numeric" value="<?=ph($val('jml_saudara_kandung'))?>">
            </div>
            <div class="portal-field">
                <label for="f_sdr_tiri">Jml. Saudara Tiri</label>
                <input id="f_sdr_tiri" type="text" name="jml_saudara_tiri" maxlength="20" inputmode="numeric" value="<?=ph($val('jml_saudara_tiri'))?>">
            </div>
            <div class="portal-field">
                <label for="f_sdr_angkat">Jml. Saudara Angkat</label>
                <input id="f_sdr_angkat" type="text" name="jml_saudara_angkat" maxlength="20" inputmode="numeric" value="<?=ph($val('jml_saudara_angkat'))?>">
            </div>
        </div>

        <div class="bio-sec-title">B. Alamat, Tempat Tinggal &amp; Kontak</div>
        <div class="bio-grid">
            <div class="portal-field bio-full">
                <label for="f_alamat">Alamat Lengkap (Kampung / Jalan)</label>
                <input id="f_alamat" type="text" name="alamat" maxlength="255" value="<?=ph($val('alamat'))?>">
            </div>
            <div class="portal-field">
                <label for="f_dusun">Dusun / Kampung</label>
                <input id="f_dusun" type="text" name="dusun" maxlength="100" value="<?=ph($val('dusun'))?>">
            </div>
            <div class="bio-grid" style="gap:10px">
                <div class="portal-field">
                    <label for="f_rt">RT</label>
                    <input id="f_rt" type="text" name="rt" maxlength="10" value="<?=ph($val('rt'))?>">
                </div>
                <div class="portal-field">
                    <label for="f_rw">RW</label>
                    <input id="f_rw" type="text" name="rw" maxlength="10" value="<?=ph($val('rw'))?>">
                </div>
            </div>
            <div class="portal-field">
                <label for="f_kelurahan">Desa / Kelurahan</label>
                <input id="f_kelurahan" type="text" name="kelurahan" maxlength="150" value="<?=ph($val('kelurahan'))?>">
            </div>
            <div class="portal-field">
                <label for="f_kecamatan">Kecamatan</label>
                <input id="f_kecamatan" type="text" name="kecamatan" maxlength="150" value="<?=ph($val('kecamatan'))?>">
            </div>
            <div class="portal-field">
                <label for="f_kode_pos">Kode Pos</label>
                <input id="f_kode_pos" type="text" name="kode_pos" maxlength="10" inputmode="numeric" value="<?=ph($val('kode_pos'))?>">
            </div>
            <div class="portal-field">
                <label for="f_tinggal_pada">Bertempat Tinggal Pada</label>
                <input id="f_tinggal_pada" type="text" name="bertempat_tinggal_pada" list="tinggalOpts" maxlength="100" value="<?=ph($valAny(['bertempat_tinggal_pada', 'jenis_tinggal'], 'Orang Tua'))?>">
                <datalist id="tinggalOpts">
                    <option value="Orang Tua"></option>
                    <option value="Wali"></option>
                    <option value="Asrama / Pesantren"></option>
                </datalist>
            </div>
            <div class="portal-field">
                <label for="f_transportasi">Alat Transportasi ke Sekolah</label>
                <input id="f_transportasi" type="text" name="alat_transportasi" maxlength="100" placeholder="Jalan kaki / Sepeda / Antar jemput" value="<?=ph($val('alat_transportasi'))?>">
            </div>
            <div class="portal-field">
                <label for="f_jarak">Jarak ke Sekolah (km)</label>
                <input id="f_jarak" type="text" name="jarak_rumah_km" maxlength="30" placeholder="Contoh: 1" value="<?=ph($val('jarak_rumah_km'))?>">
            </div>
            <div class="portal-field">
                <label for="f_hp">No. HP Orang Tua</label>
                <input id="f_hp" type="tel" name="hp" maxlength="50" inputmode="tel" value="<?=ph($val('hp'))?>">
            </div>
            <div class="portal-field">
                <label for="f_telepon">No. Telepon Rumah</label>
                <input id="f_telepon" type="tel" name="telepon" maxlength="50" inputmode="tel" value="<?=ph($val('telepon'))?>">
            </div>
            <div class="portal-field bio-full">
                <label for="f_email">Email Siswa / Orang Tua</label>
                <input id="f_email" type="email" name="email" maxlength="150" placeholder="contoh@email.com" value="<?=ph($val('email'))?>">
            </div>
        </div>

        <div class="wa-box">
            <div class="wa-title">📱 Nomor WhatsApp Aktif (Notifikasi Sekolah)</div>
            <p class="wa-desc">Masukkan satu nomor WhatsApp orang tua/wali yang aktif. Nomor ini menjadi <b>kontak utama</b> untuk informasi sekolah dan notifikasi kehadiran.</p>
            <input class="wa-input" type="tel" name="no_wa_aktif" value="<?=ph($val('no_wa_aktif'))?>" placeholder="Contoh: 081234567890" inputmode="tel" maxlength="18">
            <div class="wa-note">Format yang diterima: 08xxxxxxxxxx atau +628xxxxxxxxxx.</div>
        </div>

        <div class="bio-sec-title">C. Kesehatan &amp; Data Jasmani</div>
        <div class="bio-grid-3">
            <div class="portal-field">
                <label for="f_gol_darah">Golongan Darah</label>
                <input id="f_gol_darah" type="text" name="golongan_darah" maxlength="10" placeholder="A / B / AB / O / -" value="<?=ph($val('golongan_darah'))?>">
            </div>
            <div class="portal-field">
                <label for="f_bb">Berat Badan (kg)</label>
                <input id="f_bb" type="text" name="berat_badan" maxlength="30" value="<?=ph($val('berat_badan'))?>">
            </div>
            <div class="portal-field">
                <label for="f_tb">Tinggi Badan (cm)</label>
                <input id="f_tb" type="text" name="tinggi_badan" maxlength="30" value="<?=ph($val('tinggi_badan'))?>">
            </div>
            <div class="portal-field">
                <label for="f_penyakit">Penyakit yang Pernah Diderita</label>
                <input id="f_penyakit" type="text" name="penyakit_pernah_diderita" maxlength="255" placeholder="Kosongkan atau isi -" value="<?=ph($val('penyakit_pernah_diderita'))?>">
            </div>
            <div class="portal-field bio-span-2">
                <label for="f_kelainan">Kelainan Jasmani</label>
                <input id="f_kelainan" type="text" name="kelainan_jasmani" maxlength="255" placeholder="Kosongkan atau isi -" value="<?=ph($val('kelainan_jasmani'))?>">
            </div>
        </div>

        <div class="bio-sec-title">D. Keterangan Orang Tua &amp; Wali</div>
        <div class="bio-grid">
            <div class="portal-field">
                <label for="f_nama_ayah">Nama Ayah Kandung</label>
                <input id="f_nama_ayah" type="text" name="nama_ayah" maxlength="150" value="<?=ph($val('nama_ayah'))?>">
            </div>
            <div class="portal-field">
                <label for="f_ayah_thn">Tahun Lahir Ayah</label>
                <input id="f_ayah_thn" type="text" name="ayah_tahun_lahir" maxlength="10" inputmode="numeric" placeholder="Mis. 1985" value="<?=ph($val('ayah_tahun_lahir'))?>">
            </div>
            <div class="portal-field">
                <label for="f_ayah_pend">Pendidikan Tertinggi Ayah</label>
                <input id="f_ayah_pend" type="text" name="ayah_pendidikan" maxlength="100" value="<?=ph($val('ayah_pendidikan'))?>">
            </div>
            <div class="portal-field">
                <label for="f_ayah_pek">Pekerjaan Ayah</label>
                <input id="f_ayah_pek" type="text" name="ayah_pekerjaan" maxlength="100" value="<?=ph($val('ayah_pekerjaan'))?>">
            </div>
            <div class="portal-field bio-full">
                <label for="f_ayah_peng">Penghasilan Ayah</label>
                <input id="f_ayah_peng" type="text" name="ayah_penghasilan" maxlength="100" value="<?=ph($val('ayah_penghasilan'))?>">
            </div>

            <div class="portal-field">
                <label for="f_nama_ibu_locked">Nama Ibu Kandung <span class="label-lock">🔒 Dikunci</span></label>
                <input id="f_nama_ibu_locked" type="text" value="<?=ph(($siswa_login['nama_ibu'] ?? '') !== '' ? $siswa_login['nama_ibu'] : '-')?>" disabled readonly aria-readonly="true" title="Nama Ibu Kandung dikunci oleh sekolah">
            </div>
            <div class="portal-field">
                <label for="f_ibu_thn">Tahun Lahir Ibu</label>
                <input id="f_ibu_thn" type="text" name="ibu_tahun_lahir" maxlength="10" inputmode="numeric" placeholder="Mis. 1988" value="<?=ph($val('ibu_tahun_lahir'))?>">
            </div>
            <div class="portal-field">
                <label for="f_ibu_pend">Pendidikan Tertinggi Ibu</label>
                <input id="f_ibu_pend" type="text" name="ibu_pendidikan" maxlength="100" value="<?=ph($val('ibu_pendidikan'))?>">
            </div>
            <div class="portal-field">
                <label for="f_ibu_pek">Pekerjaan Ibu</label>
                <input id="f_ibu_pek" type="text" name="ibu_pekerjaan" maxlength="100" value="<?=ph($val('ibu_pekerjaan'))?>">
            </div>
            <div class="portal-field bio-full">
                <label for="f_ibu_peng">Penghasilan Ibu</label>
                <input id="f_ibu_peng" type="text" name="ibu_penghasilan" maxlength="100" value="<?=ph($val('ibu_penghasilan'))?>">
            </div>

            <div class="portal-field">
                <label for="f_nama_wali">Nama Wali Siswa (Bila Ada)</label>
                <input id="f_nama_wali" type="text" name="nama_wali" maxlength="150" placeholder="Kosongkan jika tinggal bersama orang tua" value="<?=ph($val('nama_wali'))?>">
            </div>
            <div class="portal-field">
                <label for="f_wali_hub">Hubungan Keluarga dengan Siswa</label>
                <input id="f_wali_hub" type="text" name="wali_hubungan" maxlength="80" placeholder="Mis. Paman / Nenek / Kakak" value="<?=ph($val('wali_hubungan'))?>">
            </div>
            <div class="portal-field">
                <label for="f_wali_pend">Pendidikan Tertinggi Wali</label>
                <input id="f_wali_pend" type="text" name="wali_pendidikan" maxlength="100" value="<?=ph($val('wali_pendidikan'))?>">
            </div>
            <div class="portal-field">
                <label for="f_wali_pek">Pekerjaan Wali</label>
                <input id="f_wali_pek" type="text" name="wali_pekerjaan" maxlength="100" value="<?=ph($val('wali_pekerjaan'))?>">
            </div>
        </div>

        <div class="bio-actions">
            <div class="bio-actions-note">Kolom bertanda <strong>🔒</strong> (NIS, NISN, NIK, dan Nama Ibu Kandung) tidak dapat diubah dari akun siswa.</div>
            <button class="portal-btn" type="submit" id="btnSimpanBiodata">💾 Simpan Biodata Saya</button>
        </div>
    </form>
</div>

<script>
(function(){
    var f = document.getElementById('formBiodataSiswa');
    var b = document.getElementById('btnSimpanBiodata');
    if (!f || !b) return;
    f.addEventListener('submit', function(){
        if (b.dataset.submitting === '1') return false;
        b.dataset.submitting = '1';
        b.disabled = true;
        b.textContent = '⏳ Menyimpan...';
    });
})();
</script>

<?php portal_layout_end(); ?>
