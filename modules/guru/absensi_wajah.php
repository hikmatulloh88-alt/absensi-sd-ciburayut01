<?php
declare(strict_types=1);

require_once '../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');
require_once '../../config/database.php';
require_once '../../config/tahun_ajaran.php';
require_once '../../config/notifikasi.php';

date_default_timezone_set('Asia/Jakarta');

$school_id = function_exists('current_school_id') ? current_school_id() : 1;
$school_ctx = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU'];
$menu_aktif = 'absensi_wajah_guru';
$page_title = ($school_ctx['nama_aplikasi'] ?? 'SICIBU') . ' — Absensi Wajah Guru & Karyawan';

const FACE_THRESHOLD = 0.52;
const FACE_DESCRIPTOR_SIZE = 128;

function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function face_json(bool $ok, string $message, array $extra = []): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(array_merge(['ok' => $ok, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

function face_has_column(mysqli $db, string $table, string $column): bool {
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) return $cache[$key];
    $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $columnEsc = mysqli_real_escape_string($db, preg_replace('/[^a-zA-Z0-9_]/', '', $column));
    $q = mysqli_query($db, "SHOW COLUMNS FROM `{$table}` LIKE '{$columnEsc}'");
    return $cache[$key] = (bool)($q && mysqli_num_rows($q) > 0);
}

function face_ensure_table(mysqli $db): void {
    $sql = "CREATE TABLE IF NOT EXISTS guru_wajah (
        id_guru INT UNSIGNED NOT NULL,
        descriptor_enc MEDIUMTEXT NOT NULL,
        sample_count TINYINT UNSIGNED NOT NULL DEFAULT 1,
        enabled TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id_guru),
        CONSTRAINT fk_guru_wajah_guru FOREIGN KEY (id_guru) REFERENCES guru(id_guru) ON DELETE CASCADE ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    mysqli_query($db, $sql);
}

function face_key_path(): string {
    // Simpan kunci di luar public_html/htdocs agar tidak dapat diunduh melalui web.
    $base = dirname(__DIR__, 4);
    $documentRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($documentRoot === false && PHP_SAPI !== 'cli') {
        throw new RuntimeException('Tidak dapat memastikan DOCUMENT_ROOT untuk lokasi kunci wajah.');
    }
    $resolvedBase = realpath($base);
    if ($resolvedBase === false) {
        if (PHP_SAPI !== 'cli') {
            throw new RuntimeException('Tidak dapat memverifikasi jalur penyimpanan kunci wajah.');
        }
        $resolvedBase = $base;
    }

    if ($documentRoot !== false) {
        $rootPrefix = rtrim(str_replace(chr(92), '/', $documentRoot), '/') . '/';
        $basePrefix = rtrim(str_replace(chr(92), '/', $resolvedBase), '/') . '/';
        $insideWebRoot = DIRECTORY_SEPARATOR === chr(92)
            ? stripos($basePrefix, $rootPrefix) === 0
            : strpos($basePrefix, $rootPrefix) === 0;
        if ($insideWebRoot) {
            throw new RuntimeException('Lokasi penyimpanan kunci tidak aman: berada di dalam web root.');
        }
    }

    // Gunakan jalur kanonis yang sama dengan jalur yang telah diperiksa di atas.
    return $resolvedBase . DIRECTORY_SEPARATOR . 'private'
        . DIRECTORY_SEPARATOR . 'absensi_sd' . DIRECTORY_SEPARATOR . 'face.key';
}
function face_legacy_key_path(): string {
    // Lokasi lama pada rilis terdahulu; hanya dipakai untuk migrasi satu kali.
    return __DIR__ . '/../../config/face.key';
}

function face_key(): string {
    $path = face_key_path();
    $dir = dirname($path);

    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Folder penyimpanan kunci di luar web root tidak dapat dibuat.');
    }

    // Periksa direktori hasil resolusi aktual, bukan hanya jalur teksnya, agar symlink tidak menaruh kunci di web root.
    $resolvedDir = realpath($dir);
    if ($resolvedDir === false) {
        throw new RuntimeException('Tidak dapat memverifikasi direktori penyimpanan kunci wajah.');
    }
    $documentRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($documentRoot === false && PHP_SAPI !== 'cli') {
        throw new RuntimeException('Tidak dapat memastikan DOCUMENT_ROOT untuk lokasi kunci wajah.');
    }
    if ($documentRoot !== false) {
        $rootPrefix = rtrim(str_replace(chr(92), '/', $documentRoot), '/') . '/';
        $dirPrefix = rtrim(str_replace(chr(92), '/', $resolvedDir), '/') . '/';
        $directoryInsideWebRoot = DIRECTORY_SEPARATOR === chr(92)
            ? stripos($dirPrefix, $rootPrefix) === 0
            : strpos($dirPrefix, $rootPrefix) === 0;
        if ($directoryInsideWebRoot) {
            throw new RuntimeException('Direktori kunci wajah berada di dalam web root. Periksa konfigurasi hosting.');
        }
    }

    // Gunakan jalur kanonis hasil pemeriksaan untuk seluruh operasi file berikutnya.
    $dir = $resolvedDir;
    $path = $dir . DIRECTORY_SEPARATOR . 'face.key';
    @chmod($dir, 0700);
    if (DIRECTORY_SEPARATOR !== chr(92)) {
        $dirPerms = @fileperms($dir);
        if ($dirPerms === false || ($dirPerms & 0077) !== 0) {
            throw new RuntimeException('Folder penyimpanan kunci belum memiliki izin privat. Periksa izin folder private/absensi_sd.');
        }
    }

    // Tolak symlink pada file pengunci; jangan sampai fopen() mengunci file lain di luar folder privat.
    $lockPath = $path . '.lock';
    if (is_link($lockPath)) {
        throw new RuntimeException('File pengunci kunci wajah tidak boleh berupa symbolic link.');
    }
    $lockHandle = @fopen($lockPath, 'c');
    if (!$lockHandle || !flock($lockHandle, LOCK_EX)) {
        if (is_resource($lockHandle)) fclose($lockHandle);
        throw new RuntimeException('Kunci keamanan wajah sedang tidak dapat dikunci. Coba lagi.');
    }
    if (is_link($lockPath)) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
        throw new RuntimeException('File pengunci kunci wajah tidak boleh berupa symbolic link.');
    }
    @chmod($lockPath, 0600);

    try {
        $legacyPath = face_legacy_key_path();

        // Legacy key pun tidak boleh diarahkan ke file lain melalui symlink.
        if (is_link($legacyPath)) {
            throw new RuntimeException('File kunci wajah lama tidak boleh berupa symbolic link.');
        }
        if (is_link($path)) {
            throw new RuntimeException('File kunci wajah tidak boleh berupa symbolic link.');
        }

        if (!is_file($path)) {
            if (is_file($legacyPath)) {
                // Pertahankan kunci lama supaya descriptor wajah yang tersimpan tetap bisa dibuka.
                $hex = trim((string)@file_get_contents($legacyPath));
                if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
                    throw new RuntimeException('Kunci wajah lama tidak valid. File lama dipertahankan untuk pemeriksaan.');
                }
            } else {
                $hex = bin2hex(random_bytes(32));
            }

            // Mode x hanya membuat file baru; tidak menimpa kunci yang sudah ada.
            $handle = @fopen($path, 'x');
            if (!$handle) {
                if (!is_file($path)) {
                    throw new RuntimeException('Kunci keamanan wajah tidak dapat dibuat di lokasi aman.');
                }
            } else {
                $written = fwrite($handle, $hex);
                $flushed = fflush($handle);
                fclose($handle);
                if ($written !== strlen($hex) || !$flushed) {
                    @unlink($path);
                    throw new RuntimeException('Penulisan kunci keamanan wajah tidak lengkap.');
                }
                @chmod($path, 0600);
            }
        }

        // Pastikan file yang akan dibaca/dipakai tetap merupakan file biasa, bukan symlink.
        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('File kunci wajah bukan file reguler yang aman.');
        }
        @chmod($path, 0600);
        if (DIRECTORY_SEPARATOR !== chr(92)) {
            $keyPerms = @fileperms($path);
            if ($keyPerms === false || ($keyPerms & 0077) !== 0) {
                throw new RuntimeException('File kunci wajah belum memiliki izin privat. Periksa izin file face.key.');
            }
        }

        $hex = trim((string)@file_get_contents($path));
        if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
            throw new RuntimeException('Kunci keamanan wajah tidak valid.');
        }

        // Bersihkan salinan lama yang tertinggal hanya bila nilainya identik. Jangan pernah menghapus kunci berbeda.
        if (is_file($legacyPath)) {
            $legacyHex = trim((string)@file_get_contents($legacyPath));
            if (!preg_match('/^[a-f0-9]{64}$/i', $legacyHex) || !hash_equals(strtolower($hex), strtolower($legacyHex))) {
                throw new RuntimeException('Kunci lama dan kunci aman berbeda. Kedua file dipertahankan untuk mencegah kehilangan akses data wajah.');
            }
            if (!@unlink($legacyPath)) {
                throw new RuntimeException('Kunci aman sudah tersedia, tetapi file config/face.key lama gagal dihapus.');
            }
        }

        return hex2bin($hex);
    } finally {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
}
function face_encrypt(array $descriptor): string {
    $plain = json_encode(array_values($descriptor), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    $key = face_key();

    if (function_exists('sodium_crypto_secretbox')) {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = sodium_crypto_secretbox($plain, $nonce, $key);
        return 'sodium:' . base64_encode($nonce . $cipher);
    }

    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if ($cipher === false) throw new RuntimeException('Enkripsi descriptor wajah gagal.');
    return 'gcm:' . base64_encode($iv . $tag . $cipher);
}

function face_decrypt(string $packed): array {
    [$mode, $payload] = array_pad(explode(':', $packed, 2), 2, '');
    $raw = base64_decode($payload, true);
    if ($raw === false) throw new RuntimeException('Data wajah terenkripsi rusak.');
    $key = face_key();

    if ($mode === 'sodium') {
        $nonceLen = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if (strlen($raw) <= $nonceLen) throw new RuntimeException('Data wajah tidak valid.');
        $nonce = substr($raw, 0, $nonceLen);
        $cipher = substr($raw, $nonceLen);
        $plain = sodium_crypto_secretbox_open($cipher, $nonce, $key);
        if ($plain === false) throw new RuntimeException('Descriptor wajah tidak dapat dibuka.');
    } elseif ($mode === 'gcm') {
        if (strlen($raw) < 28) throw new RuntimeException('Data wajah tidak valid.');
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '');
        if ($plain === false) throw new RuntimeException('Descriptor wajah tidak dapat dibuka.');
    } else {
        throw new RuntimeException('Format descriptor wajah tidak dikenali.');
    }

    $decoded = json_decode($plain, true);
    if (!is_array($decoded) || count($decoded) !== FACE_DESCRIPTOR_SIZE) {
        throw new RuntimeException('Ukuran descriptor wajah tidak sesuai.');
    }
    $out = [];
    foreach ($decoded as $v) {
        if (!is_numeric($v) || !is_finite((float)$v)) throw new RuntimeException('Descriptor wajah mengandung nilai tidak valid.');
        $out[] = (float)$v;
    }
    return $out;
}

function face_validate_descriptor($value): array {
    if (is_string($value)) {
        $value = json_decode($value, true);
    }
    if (!is_array($value) || count($value) !== FACE_DESCRIPTOR_SIZE) {
        throw new InvalidArgumentException('Descriptor wajah harus berisi 128 angka.');
    }
    $out = [];
    foreach ($value as $v) {
        if (!is_numeric($v) || !is_finite((float)$v)) {
            throw new InvalidArgumentException('Descriptor wajah mengandung nilai tidak valid.');
        }
        $out[] = (float)$v;
    }
    return $out;
}

function face_distance(array $a, array $b): float {
    $sum = 0.0;
    for ($i = 0; $i < FACE_DESCRIPTOR_SIZE; $i++) {
        $d = $a[$i] - $b[$i];
        $sum += $d * $d;
    }
    return sqrt($sum);
}

function face_user_role(): string {
    return strtolower(trim((string)($_SESSION['role'] ?? '')));
}

function face_is_adminish(): bool {
    return in_array(face_user_role(), ['admin', 'operator'], true);
}

function face_guru_login_id(): int {
    return (int)($_SESSION['id_guru'] ?? 0);
}

function face_target_allowed(int $idGuru): bool {
    if ($idGuru <= 0) return false;
    if (face_is_adminish()) return true;
    return $idGuru === face_guru_login_id();
}

function face_active_year(mysqli $db): int {
    if (!face_has_column($db, 'absensi_guru', 'id_tahun_ajaran')) return 0;
    $q = mysqli_query($db, "SELECT id_tahun_ajaran FROM tahun_ajaran WHERE aktif=1 ORDER BY id_tahun_ajaran DESC LIMIT 1");
    $r = $q ? mysqli_fetch_assoc($q) : null;
    return (int)($r['id_tahun_ajaran'] ?? 0);
}

function face_find_best_match(mysqli $db, array $descriptor, ?int $onlyGuru = null): ?array {
    $sql = "SELECT gw.id_guru, gw.descriptor_enc, g.nama
            FROM guru_wajah gw
            INNER JOIN guru g ON g.id_guru=gw.id_guru
            WHERE gw.enabled=1 AND g.status='Aktif' AND g.school_id=" . (int)(function_exists('current_school_id') ? current_school_id() : 1);
    $types = '';
    $vals = [];
    if ($onlyGuru !== null) {
        $sql .= ' AND gw.id_guru=?';
        $types = 'i';
        $vals[] = $onlyGuru;
    }

    $st = mysqli_prepare($db, $sql);
    if (!$st) return null;
    if ($types !== '') mysqli_stmt_bind_param($st, $types, ...$vals);
    mysqli_stmt_execute($st);
    $rs = mysqli_stmt_get_result($st);

    $best = null;
    $decryptFailureLogged = false;
    if ($rs) {
        while ($r = mysqli_fetch_assoc($rs)) {
            try {
                $known = face_decrypt((string)$r['descriptor_enc']);
            } catch (Throwable $e) {
                // Diagnostik hanya di server; jangan bocorkan path/kunci ke pengguna.
                if (!$decryptFailureLogged) {
                    error_log('[absensi_wajah] Descriptor wajah tidak dapat didekripsi: ' . $e->getMessage());
                    $decryptFailureLogged = true;
                }
                continue;
            }
            $distance = face_distance($descriptor, $known);
            if ($best === null || $distance < $best['distance']) {
                $best = [
                    'id_guru' => (int)$r['id_guru'],
                    'nama' => (string)$r['nama'],
                    'distance' => $distance,
                ];
            }
        }
    }
    mysqli_stmt_close($st);
    return $best;
}

function face_save_attendance(mysqli $db, int $idGuru): array {
    $today = date('Y-m-d');
    $now = date('H:i:s');

    // Serialisasi proses absensi wajah per guru/tanggal agar request bersamaan tidak membuat baris ganda.
    $lockName = 'face_att_g_' . $idGuru . '_' . $today;
    $lockStmt = mysqli_prepare($db, 'SELECT GET_LOCK(?, 5)');
    if (!$lockStmt) {
        return ['ok' => false, 'message' => 'Gagal mengamankan proses absensi.'];
    }
    mysqli_stmt_bind_param($lockStmt, 's', $lockName);
    $lockExecuted = mysqli_stmt_execute($lockStmt);
    $lockResult = $lockExecuted ? mysqli_stmt_get_result($lockStmt) : false;
    $lockRow = $lockResult ? mysqli_fetch_row($lockResult) : null;
    mysqli_stmt_close($lockStmt);

    if (!$lockRow || (int)($lockRow[0] ?? 0) !== 1) {
        return ['ok' => false, 'message' => 'Proses absensi sedang digunakan. Coba lagi.'];
    }

    try {
        $year = face_active_year($db);
        $hasYear = face_has_column($db, 'absensi_guru', 'id_tahun_ajaran');
        $hasKet = face_has_column($db, 'absensi_guru', 'keterangan');
        $hasJam = face_has_column($db, 'absensi_guru', 'jam_masuk');

        // Database lama di aplikasi ini dapat memakai primary key "id" alih-alih "id_absensi_guru".
        $primary = face_has_column($db, 'absensi_guru', 'id_absensi_guru')
            ? 'id_absensi_guru'
            : (face_has_column($db, 'absensi_guru', 'id') ? 'id' : '');
        if ($primary === '') {
            return ['ok' => false, 'message' => 'Primary key tabel absensi_guru tidak dikenali.'];
        }

        // Cek berdasarkan guru + tanggal saja. Data lama mungkin memiliki id_tahun_ajaran NULL.
        // Satu guru hanya boleh memiliki satu catatan absensi per hari.
        $hasFaceSch = face_has_column($db, 'absensi_guru', 'school_id');
        $_faceSchId = function_exists('current_school_id') ? current_school_id() : 1;
        $sql = "SELECT * FROM absensi_guru WHERE id_guru=? AND tanggal=?" . ($hasFaceSch ? " AND school_id=$_faceSchId" : "") . " ORDER BY " . $primary . " DESC LIMIT 1";
        $st = mysqli_prepare($db, $sql);
        if (!$st) {
            return ['ok' => false, 'message' => 'Gagal memeriksa absensi hari ini.'];
        }
        mysqli_stmt_bind_param($st, 'is', $idGuru, $today);
        mysqli_stmt_execute($st);
        $old = mysqli_fetch_assoc(mysqli_stmt_get_result($st));
        mysqli_stmt_close($st);

        if ($old) {
            $statusOld = (string)($old['status'] ?? '');
            if ($statusOld === 'Hadir') {
                return ['ok' => true, 'duplicate' => true, 'jam' => (string)($old['jam_masuk'] ?? $now), 'status' => 'Hadir'];
            }

            if (!face_is_adminish()) {
                return ['ok' => false, 'message' => 'Hari ini sudah tercatat sebagai ' . $statusOld . ' dan tidak diubah oleh absensi wajah.'];
            }

            $set = ['status=?'];
            $uVals = ['Hadir'];
            $uTypes = 's';
            if ($hasKet) { $set[] = 'keterangan=?'; $uVals[] = 'Absensi Wajah'; $uTypes .= 's'; }
            if ($hasJam) { $set[] = 'jam_masuk=?'; $uVals[] = $now; $uTypes .= 's'; }
            $uVals[] = (int)($old[$primary] ?? 0);
            $uTypes .= 'i';
            $u = mysqli_prepare($db, "UPDATE absensi_guru SET " . implode(',', $set) . " WHERE " . $primary . "=?" . (function_exists('current_school_id') ? " AND school_id=" . current_school_id() : ""));
            if (!$u) {
                return ['ok' => false, 'message' => 'Gagal menyiapkan pembaruan absensi.'];
            }
            mysqli_stmt_bind_param($u, $uTypes, ...$uVals);
            $ok = mysqli_stmt_execute($u);
            mysqli_stmt_close($u);
            return ['ok' => $ok, 'duplicate' => false, 'jam' => $now, 'status' => 'Hadir', 'message' => $ok ? '' : 'Gagal memperbarui absensi.'];
        }

        $fields = ['school_id', 'id_guru', 'tanggal', 'status'];
        $iVals = [function_exists('current_school_id') ? current_school_id() : 1, $idGuru, $today, 'Hadir'];
        $iTypes = 'iiss';
        if ($hasYear && $year > 0) { $fields[] = 'id_tahun_ajaran'; $iVals[] = $year; $iTypes .= 'i'; }
        if ($hasKet) { $fields[] = 'keterangan'; $iVals[] = 'Absensi Wajah'; $iTypes .= 's'; }
        if ($hasJam) { $fields[] = 'jam_masuk'; $iVals[] = $now; $iTypes .= 's'; }
        $marks = implode(',', array_fill(0, count($fields), '?'));
        $quoted = chr(96) . implode(chr(96) . ',' . chr(96), $fields) . chr(96);
        $ins = mysqli_prepare($db, "INSERT INTO absensi_guru ($quoted) VALUES ($marks)");
        if (!$ins) {
            return ['ok' => false, 'message' => 'Gagal menyiapkan penyimpanan absensi.'];
        }
        mysqli_stmt_bind_param($ins, $iTypes, ...$iVals);
        $ok = mysqli_stmt_execute($ins);
        mysqli_stmt_close($ins);
        return ['ok' => $ok, 'duplicate' => false, 'jam' => $now, 'status' => 'Hadir', 'message' => $ok ? '' : 'Gagal menyimpan absensi.'];
    } finally {
        $release = mysqli_prepare($db, 'SELECT RELEASE_LOCK(?)');
        if ($release) {
            mysqli_stmt_bind_param($release, 's', $lockName);
            mysqli_stmt_execute($release);
            mysqli_stmt_close($release);
        }
    }
}
face_ensure_table($koneksi);
app_notifikasi_init($koneksi);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = (string)($_POST['aksi'] ?? '');
    $nonce = (string)($_POST['nonce'] ?? '');
    if ($nonce === '' || empty($_SESSION['face_nonce']) || !hash_equals((string)$_SESSION['face_nonce'], $nonce)) {
        face_json(false, 'Sesi keamanan tidak valid. Muat ulang halaman.');
    }

    try {
        if ($aksi === 'simpan_wajah') {
            $idGuru = (int)($_POST['id_guru'] ?? 0);
            if (!face_target_allowed($idGuru)) face_json(false, 'Anda tidak berhak mendaftarkan wajah guru tersebut.');
            $descriptor = face_validate_descriptor($_POST['descriptor'] ?? null);

            $qg = mysqli_prepare($koneksi, "SELECT id_guru, nama FROM guru WHERE id_guru=? AND status='Aktif' AND school_id=? LIMIT 1");
            if (!$qg) face_json(false, 'Gagal memeriksa data guru.');
            $_fw_sch_id = function_exists('current_school_id') ? current_school_id() : 1;
            mysqli_stmt_bind_param($qg, 'ii', $idGuru, $_fw_sch_id);
            mysqli_stmt_execute($qg);
            $guru = mysqli_fetch_assoc(mysqli_stmt_get_result($qg));
            mysqli_stmt_close($qg);
            if (!$guru) face_json(false, 'Guru aktif tidak ditemukan.');

            $enc = face_encrypt($descriptor);
            $sampleCount = max(1, min(9, (int)($_POST['sample_count'] ?? 1)));
            $st = mysqli_prepare($koneksi, "INSERT INTO guru_wajah (id_guru, descriptor_enc, sample_count, enabled) VALUES (?,?,?,1)
                ON DUPLICATE KEY UPDATE descriptor_enc=VALUES(descriptor_enc), sample_count=VALUES(sample_count), enabled=1");
            if (!$st) face_json(false, 'Gagal menyiapkan penyimpanan wajah.');
            mysqli_stmt_bind_param($st, 'isi', $idGuru, $enc, $sampleCount);
            $ok = mysqli_stmt_execute($st);
            $err = mysqli_stmt_error($st);
            mysqli_stmt_close($st);
            if (!$ok) {
                error_log('[absensi_wajah] Gagal menyimpan descriptor wajah: ' . $err);
                face_json(false, 'Gagal menyimpan wajah. Coba lagi atau hubungi Admin jika masalah berulang.');
            }
            face_json(true, 'Wajah ' . $guru['nama'] . ' berhasil didaftarkan.', ['id_guru' => $idGuru]);
        }

        if ($aksi === 'hapus_wajah') {
            if (!face_is_adminish()) face_json(false, 'Hanya Admin/Operator yang dapat menghapus pendaftaran wajah.');
            $idGuru = (int)($_POST['id_guru'] ?? 0);
            $st = mysqli_prepare($koneksi, 'DELETE FROM guru_wajah WHERE id_guru=?');
            if (!$st) face_json(false, 'Gagal menyiapkan penghapusan wajah.');
            mysqli_stmt_bind_param($st, 'i', $idGuru);
            $ok = mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            face_json($ok, $ok ? 'Pendaftaran wajah dihapus.' : 'Gagal menghapus pendaftaran wajah.');
        }

        if ($aksi === 'absen_wajah') {
            $descriptor = face_validate_descriptor($_POST['descriptor'] ?? null);
            $onlyGuru = face_is_adminish() ? null : face_guru_login_id();
            if ($onlyGuru === 0) face_json(false, 'Akun Guru belum terhubung ke data Guru (id_guru).');

            $match = face_find_best_match($koneksi, $descriptor, $onlyGuru);
            if (!$match) face_json(false, 'Belum ada wajah terdaftar untuk akun ini.');
            if ((float)$match['distance'] > FACE_THRESHOLD) {
                face_json(false, 'Wajah belum cocok. Coba posisikan wajah lebih dekat dan pencahayaan lebih terang.', [
                    'distance' => round((float)$match['distance'], 4)
                ]);
            }

            $saved = face_save_attendance($koneksi, (int)$match['id_guru']);
            if (!($saved['ok'] ?? false)) face_json(false, (string)($saved['message'] ?? 'Absensi gagal.'));
            if (!($saved['duplicate'] ?? false)) {
                try {
                    app_notifikasi_absensi_guru($koneksi, (int)$match['id_guru'], (string)$match['nama'], (string)$saved['jam'], 'Wajah');
                } catch (Throwable $notifyError) {
                    // Catatan hadir sudah tersimpan; kegagalan notifikasi tidak boleh dilaporkan sebagai absensi gagal.
                    error_log('[absensi_wajah] Notifikasi absensi gagal: ' . $notifyError->getMessage());
                }
            }
            face_json(true, $saved['duplicate'] ? 'Absensi hari ini sudah tercatat.' : 'Absensi wajah berhasil dicatat.', [
                'id_guru' => (int)$match['id_guru'],
                'nama' => (string)$match['nama'],
                'jam' => (string)$saved['jam'],
                'duplicate' => (bool)$saved['duplicate'],
                'distance' => round((float)$match['distance'], 4)
            ]);
        }

        face_json(false, 'Aksi tidak dikenali.');
    } catch (InvalidArgumentException $e) {
        face_json(false, $e->getMessage());
    } catch (Throwable $e) {
        error_log('[absensi_wajah] ' . get_class($e) . ': ' . $e->getMessage());
        face_json(false, 'Terjadi kesalahan internal saat memproses absensi wajah. Coba lagi atau hubungi Admin.');
    }
}

$_SESSION['face_nonce'] = bin2hex(random_bytes(16));
$nonce = (string)$_SESSION['face_nonce'];
$isAdminish = face_is_adminish();
$currentGuruId = face_guru_login_id();

$guruList = [];
$q = mysqli_query($koneksi, "SELECT g.id_guru, g.nama, g.nip, g.jabatan, g.foto,
    CASE WHEN gw.id_guru IS NULL THEN 0 ELSE 1 END AS wajah_terdaftar
    FROM guru g LEFT JOIN guru_wajah gw ON gw.id_guru=g.id_guru AND gw.enabled=1
    WHERE g.status='Aktif' AND g.school_id=" . (int)$school_id . " " . (!$isAdminish ? 'AND g.id_guru=' . $currentGuruId : '') . " ORDER BY g.nama ASC");
if ($q) while ($r = mysqli_fetch_assoc($q)) $guruList[] = $r;

$face_error = '';
if (!$isAdminish && $currentGuruId <= 0) {
    $face_error = 'Akun Guru ini belum memiliki id_guru. Hubungkan akun terlebih dahulu di Pengaturan Pengguna.';
}

require_once '../../includes/header.php';
require_once '../../includes/sidebar.php';
?>
<style>
.fw-wrap{max-width:1200px}.fw-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;margin-bottom:20px}.fw-head h1{margin:0 0 6px;color:var(--play-text,#17233c)}.fw-head p{margin:0;color:var(--play-muted,#475569)}.fw-card{background:var(--play-glass,#fff);border-radius:18px;box-shadow:var(--play-shadow,0 8px 25px rgba(15,35,70,.07));padding:20px;margin-bottom:18px}.fw-grid{display:grid;grid-template-columns:minmax(320px,1fr) minmax(300px,380px);gap:20px;align-items:start}.cam{position:relative;background:#07111f;border-radius:16px;overflow:hidden;min-height:330px;display:flex;align-items:center;justify-content:center}.cam video{width:100%;height:auto;display:block;transform:scaleX(-1);background:#020813}.guide{position:absolute;inset:10% 18%;border:3px solid rgba(255,255,255,.7);border-radius:46% 46% 42% 42%;pointer-events:none;box-shadow:0 0 0 999px rgba(0,0,0,.10)}.cam-status{position:absolute;left:12px;right:12px;bottom:12px;padding:10px 12px;border-radius:11px;background:rgba(0,0,0,.62);color:#fff;font-size:13px;backdrop-filter:blur(5px)}.pill{display:inline-flex;align-items:center;padding:6px 10px;border-radius:999px;font-size:12px;font-weight:800;margin:3px 4px 3px 0;background:rgba(148,163,184,0.2);color:var(--play-text,#475569)}.pill.ok{background:#dcfce7;color:#166534}.pill.warn{background:#fef3c7;color:#92400e}.pill.err{background:#fee2e2;color:#991b1b}.btns{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.btn{border:0;border-radius:10px;padding:11px 15px;font-weight:800;cursor:pointer}.pri{background:var(--play-cta,linear-gradient(135deg,#0ea5e9,#2563eb));color:#fff}.sec{background:rgba(148,163,184,0.18);color:var(--play-text,#334155);border:1px solid var(--play-row-border,#dbe4ef)}.danger{background:#fee2e2;color:#b91c1c}.btn:disabled{opacity:.5;cursor:not-allowed}.select{width:100%;height:44px;border:1px solid var(--play-row-border,#dbe4ef);border-radius:10px;padding:0 12px;background:var(--play-input-bg,#fff);color:var(--play-text,#1e293b)}.info{padding:12px 14px;border-radius:12px;background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;line-height:1.55}.result{min-height:135px;padding:16px;border-radius:14px;background:var(--play-input-bg,#f8fafc);border:1px solid var(--play-row-border,#e5ebf3);color:var(--play-text,#1e293b)}.result.ok{background:#ecfdf5;border-color:#bbf7d0;color:#166534}.result.err{background:#fff1f2;border-color:#fecdd3;color:#9f1239}.result strong{display:block;font-size:18px;margin-bottom:7px}.small{font-size:12px;color:var(--play-muted,#475569);line-height:1.5}.guru-list{display:grid;gap:8px;margin-top:12px}.guru-row{padding:10px 12px;border:1px solid var(--play-row-border,#e5ebf3);border-radius:11px;display:flex;align-items:center;justify-content:space-between;gap:10px;color:var(--play-text,#1e293b)}.guru-row b{display:block}.guru-row span{font-size:12px;color:var(--play-muted,#475569)}.loading{display:inline-flex;align-items:center;gap:8px}.dot{width:9px;height:9px;border-radius:50%;background:#38bdf8;animation:blink 1s infinite alternate}html[data-theme="cyber"] .pill.ok,html[data-ui-theme="cyber"] .pill.ok,html[data-theme="neon"] .pill.ok,html[data-ui-theme="neon"] .pill.ok{background:rgba(16,185,129,0.22);color:#6ee7b7}html[data-theme="cyber"] .pill.warn,html[data-ui-theme="cyber"] .pill.warn,html[data-theme="neon"] .pill.warn,html[data-ui-theme="neon"] .pill.warn{background:rgba(245,158,11,0.22);color:#fde68a}html[data-theme="cyber"] .pill.err,html[data-ui-theme="cyber"] .pill.err,html[data-theme="neon"] .pill.err,html[data-ui-theme="neon"] .pill.err{background:rgba(244,63,94,0.22);color:#fda4af}@keyframes blink{to{opacity:.35}}@media(max-width:850px){.fw-grid{grid-template-columns:1fr}.fw-head{flex-direction:column}.cam{min-height:260px}}
</style>
<style id="face-responsive-layout">

/* Dedicated layout fix: stack face-attendance panels before the fixed sidebar
   leaves too little room, and keep camera/status controls inside the viewport. */
.main-content .sw-wrap,
.main-content .fw-wrap {
    width: 100%;
    max-width: 1200px;
    min-width: 0;
    margin: 0 auto;
}
.main-content .sw-wrap *,
.main-content .fw-wrap * {
    box-sizing: border-box;
}
.main-content .sw-grid,
.main-content .fw-grid {
    width: 100%;
    min-width: 0;
    grid-template-columns: minmax(0, 1fr) minmax(0, 380px);
}
.main-content .sw-grid > *,
.main-content .fw-grid > *,
.main-content .sw-card,
.main-content .fw-card {
    min-width: 0;
    max-width: 100%;
}
.main-content .sw-cam,
.main-content .cam {
    display: block;
    width: 100%;
    min-width: 0;
    min-height: 0;
    max-height: 520px;
    aspect-ratio: 4 / 3;
    isolation: isolate;
}
.main-content .sw-cam video,
.main-content .cam video {
    position: absolute;
    inset: 0;
    display: block;
    width: 100%;
    height: 100%;
    max-width: 100%;
    object-fit: cover;
}
.main-content .sw-guide,
.main-content .guide {
    z-index: 2;
}
.main-content .sw-status,
.main-content .cam-status {
    z-index: 3;
    max-width: calc(100% - 24px);
    overflow-wrap: anywhere;
    line-height: 1.4;
}
.main-content .sw-result,
.main-content .result,
.main-content .sw-info,
.main-content .info,
.main-content .sw-small,
.main-content .small {
    min-width: 0;
    overflow-wrap: anywhere;
    word-break: normal;
}
.main-content .sw-btns,
.main-content .btns {
    display: flex;
    align-items: stretch;
    flex-wrap: wrap;
}
.main-content .sw-btns > .sw-btn,
.main-content .btns > .btn {
    flex: 1 1 150px;
    min-width: 0;
    min-height: 44px;
    touch-action: manipulation;
}
.main-content .sw-select,
.main-content .select,
.main-content .sw-card input,
.main-content .fw-card input,
.main-content .sw-card select,
.main-content .fw-card select {
    width: 100%;
    max-width: 100%;
    min-width: 0;
}
.main-content .sw-row,
.main-content .guru-row {
    min-width: 0;
    flex-wrap: wrap;
}
.main-content .sw-row > div,
.main-content .guru-row > div {
    min-width: 0;
    overflow-wrap: anywhere;
}
@media (max-width: 1024px) {
    .main-content .sw-grid,
    .main-content .fw-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
@media (max-width: 768px) {
    .main-content .sw-wrap,
    .main-content .fw-wrap {
        width: 100%;
        max-width: 100%;
        margin: 0;
    }
    .main-content .sw-card,
    .main-content .fw-card {
        width: 100%;
        padding: clamp(12px, 3.5vw, 18px);
        border-radius: 14px;
    }
    .main-content .sw-head,
    .main-content .fw-head {
        gap: 8px;
        margin-bottom: 14px;
    }
    .main-content .sw-head h1,
    .main-content .fw-head h1 {
        font-size: clamp(21px, 5.7vw, 27px);
        line-height: 1.25;
        overflow-wrap: anywhere;
    }
    .main-content .sw-cam,
    .main-content .cam {
        border-radius: 12px;
        max-height: min(62vh, 480px);
    }
    .main-content .sw-status,
    .main-content .cam-status {
        left: 8px;
        right: 8px;
        bottom: 8px;
        max-width: calc(100% - 16px);
        padding: 9px 10px;
        font-size: 12px;
    }
    .main-content .sw-btns,
    .main-content .btns {
        gap: 8px;
    }
    .main-content .sw-btns > .sw-btn,
    .main-content .btns > .btn {
        flex: 1 1 135px;
        padding: 11px 10px;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    .main-content .sw-list,
    .main-content .guru-list {
        max-height: 55vh;
        overflow-y: auto;
        overscroll-behavior: contain;
    }
    .main-content .sw-row,
    .main-content .guru-row {
        gap: 8px;
    }
}
@media (max-width: 420px) {
    .main-content .sw-card,
    .main-content .fw-card {
        padding: 12px;
        margin-bottom: 12px;
    }
    .main-content .sw-btns > .sw-btn,
    .main-content .btns > .btn {
        flex-basis: 100%;
        width: 100%;
    }
    .main-content .sw-row,
    .main-content .guru-row {
        flex-direction: column;
        align-items: stretch;
    }
    .main-content .sw-row > div:last-child,
    .main-content .guru-row > div:last-child {
        text-align: left !important;
    }
    .main-content .sw-pill,
    .main-content .pill {
        white-space: normal;
    }
}
</style>
<style id="face-responsive-layout">

/* Dedicated layout fix: stack face-attendance panels before the fixed sidebar
   leaves too little room, and keep camera/status controls inside the viewport. */
.main-content .sw-wrap,
.main-content .fw-wrap {
    width: 100%;
    max-width: 1200px;
    min-width: 0;
    margin: 0 auto;
}
.main-content .sw-wrap *,
.main-content .fw-wrap * {
    box-sizing: border-box;
}
.main-content .sw-grid,
.main-content .fw-grid {
    width: 100%;
    min-width: 0;
    grid-template-columns: minmax(0, 1fr) minmax(0, 380px);
}
.main-content .sw-grid > *,
.main-content .fw-grid > *,
.main-content .sw-card,
.main-content .fw-card {
    min-width: 0;
    max-width: 100%;
}
.main-content .sw-cam,
.main-content .cam {
    display: block;
    width: 100%;
    min-width: 0;
    min-height: 0;
    max-height: 520px;
    aspect-ratio: 4 / 3;
    isolation: isolate;
}
.main-content .sw-cam video,
.main-content .cam video {
    position: absolute;
    inset: 0;
    display: block;
    width: 100%;
    height: 100%;
    max-width: 100%;
    object-fit: cover;
}
.main-content .sw-guide,
.main-content .guide {
    z-index: 2;
}
.main-content .sw-status,
.main-content .cam-status {
    z-index: 3;
    max-width: calc(100% - 24px);
    overflow-wrap: anywhere;
    line-height: 1.4;
}
.main-content .sw-result,
.main-content .result,
.main-content .sw-info,
.main-content .info,
.main-content .sw-small,
.main-content .small {
    min-width: 0;
    overflow-wrap: anywhere;
    word-break: normal;
}
.main-content .sw-btns,
.main-content .btns {
    display: flex;
    align-items: stretch;
    flex-wrap: wrap;
}
.main-content .sw-btns > .sw-btn,
.main-content .btns > .btn {
    flex: 1 1 150px;
    min-width: 0;
    min-height: 44px;
    touch-action: manipulation;
}
.main-content .sw-select,
.main-content .select,
.main-content .sw-card input,
.main-content .fw-card input,
.main-content .sw-card select,
.main-content .fw-card select {
    width: 100%;
    max-width: 100%;
    min-width: 0;
}
.main-content .sw-row,
.main-content .guru-row {
    min-width: 0;
    flex-wrap: wrap;
}
.main-content .sw-row > div,
.main-content .guru-row > div {
    min-width: 0;
    overflow-wrap: anywhere;
}
@media (max-width: 1024px) {
    .main-content .sw-grid,
    .main-content .fw-grid {
        grid-template-columns: minmax(0, 1fr);
    }
}
@media (max-width: 768px) {
    .main-content .sw-wrap,
    .main-content .fw-wrap {
        width: 100%;
        max-width: 100%;
        margin: 0;
    }
    .main-content .sw-card,
    .main-content .fw-card {
        width: 100%;
        padding: clamp(12px, 3.5vw, 18px);
        border-radius: 14px;
    }
    .main-content .sw-head,
    .main-content .fw-head {
        gap: 8px;
        margin-bottom: 14px;
    }
    .main-content .sw-head h1,
    .main-content .fw-head h1 {
        font-size: clamp(21px, 5.7vw, 27px);
        line-height: 1.25;
        overflow-wrap: anywhere;
    }
    .main-content .sw-cam,
    .main-content .cam {
        border-radius: 12px;
        max-height: min(62vh, 480px);
    }
    .main-content .sw-status,
    .main-content .cam-status {
        left: 8px;
        right: 8px;
        bottom: 8px;
        max-width: calc(100% - 16px);
        padding: 9px 10px;
        font-size: 12px;
    }
    .main-content .sw-btns,
    .main-content .btns {
        gap: 8px;
    }
    .main-content .sw-btns > .sw-btn,
    .main-content .btns > .btn {
        flex: 1 1 135px;
        padding: 11px 10px;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    .main-content .sw-list,
    .main-content .guru-list {
        max-height: 55vh;
        overflow-y: auto;
        overscroll-behavior: contain;
    }
    .main-content .sw-row,
    .main-content .guru-row {
        gap: 8px;
    }
}
@media (max-width: 420px) {
    .main-content .sw-card,
    .main-content .fw-card {
        padding: 12px;
        margin-bottom: 12px;
    }
    .main-content .sw-btns > .sw-btn,
    .main-content .btns > .btn {
        flex-basis: 100%;
        width: 100%;
    }
    .main-content .sw-row,
    .main-content .guru-row {
        flex-direction: column;
        align-items: stretch;
    }
    .main-content .sw-row > div:last-child,
    .main-content .guru-row > div:last-child {
        text-align: left !important;
    }
    .main-content .sw-pill,
    .main-content .pill {
        white-space: normal;
    }
}
</style>

<main class="main-content"><div class="fw-wrap">
    <div class="fw-head"><div>
        <h1>📸 Absensi Wajah Guru & Karyawan</h1>
        <p>Kenali wajah dari kamera, verifikasi kedipan, lalu catat hadir otomatis.</p>
    </div></div>

    <?php if ($face_error): ?><div class="fw-card alert-error" style="border:1px solid #fecdd3;"><?=h($face_error)?></div><?php endif; ?>

    <div class="fw-grid">
        <div class="fw-card">
            <div class="cam">
                <video id="video" playsinline muted></video>
                <div class="guide"></div>
                <div class="cam-status" id="camStatus"><span class="loading"><span class="dot"></span> Memuat mesin wajah...</span></div>
            </div>
            <div id="badges" style="margin-top:10px;">
                <span class="pill" id="modelBadge">Model: memuat</span>
                <span class="pill warn" id="liveBadge">Liveness: belum</span>
                <span class="pill warn" id="lightBadge">💡 Cahaya: cek</span>
                <span class="pill" id="faceBadge">Wajah: belum</span>
            </div>
            <div class="btns">
                <button class="btn pri" id="btnCamera" type="button" disabled>🎥 Aktifkan Kamera</button>
                <button class="btn sec" id="btnCapture" type="button" disabled>📌 Tangkap Wajah</button>
                <button class="btn pri" id="btnAttend" type="button" disabled>✅ Absen Sekarang</button>
            </div>
            <div class="info" style="margin-top:14px;">
                <b>Liveness dasar:</b> kedip sekali di depan kamera. <b>💡 Pastikan cahaya mengenai wajah dari depan</b>, bukan dari belakang. Sistem akan menilai tingkat terang kamera secara realtime. Pengolahan wajah dilakukan di browser; server hanya menerima descriptor wajah dan menyimpannya dalam bentuk terenkripsi, bukan foto.
            </div>
        </div>

        <div>
            <div class="fw-card">
                <h3 style="margin-top:0;">Pendaftaran Wajah</h3>
                <p class="small">Untuk mendaftarkan atau daftar ulang wajah, klik tombolnya sebelum berkedip. Sistem mengambil 3 sampel setelah liveness lolos.</p>
                <?php if ($isAdminish): ?>
                    <label for="guruTarget" style="display:block;font-size:13px;font-weight:800;margin:14px 0 7px;">Pilih Guru/Karyawan</label>
                    <select class="select" id="guruTarget">
                        <option value="">-- pilih guru --</option>
                        <?php foreach ($guruList as $g): ?>
                            <option value="<?= (int)$g['id_guru'] ?>"><?=h($g['nama'])?> — <?=h($g['nip'] ?: '-')?><?=$g['wajah_terdaftar'] ? ' — ✅ sudah terdaftar' : ''?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input type="hidden" id="guruTarget" value="<?= (int)$currentGuruId ?>">
                    <?php $me = $guruList[0] ?? null; ?>
                    <div class="result" style="margin-top:12px;"><strong><?=h($me['nama'] ?? 'Guru')?></strong><span><?=h($me['nip'] ?? '-')?></span><div class="small" style="margin-top:7px;">Wajah <span data-face-status="<?= (int)$currentGuruId ?>"><?=!empty($me['wajah_terdaftar']) ? '✅ sudah terdaftar' : '⚠️ belum terdaftar'?></span></div></div>
                <?php endif; ?>
                <div class="btns">
                    <button class="btn pri" id="btnEnroll" type="button" disabled>💾 Daftarkan Wajah</button>
                </div>
                <?php if ($isAdminish && $guruList): ?>
                <div class="guru-list">
                    <?php foreach ($guruList as $g): ?>
                        <div class="guru-row" data-guru-row="<?= (int)$g['id_guru'] ?>"><div><b><?=h($g['nama'])?></b><span><?=h($g['jabatan'] ?: 'Karyawan/Guru')?> · <?=h($g['nip'] ?: '-')?></span></div><div style="text-align:right"><span data-face-status="<?= (int)$g['id_guru'] ?>" style="display:block"><?=!empty($g['wajah_terdaftar']) ? '✅ Terdaftar' : 'Belum terdaftar'?></span><?php if (!empty($g['wajah_terdaftar'])): ?><button type="button" class="btn sec btn-reenroll" data-guru="<?= (int)$g['id_guru']?>" style="padding:6px 9px;font-size:11px;margin:5px 0 0">🔄 Daftar Ulang</button><?php endif; ?></div></div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <div class="fw-card">
                <div id="result" class="result"><strong>Siap.</strong><span>Aktifkan kamera, kedip sekali, lalu lakukan absensi atau pendaftaran wajah.</span></div>
                <?php if ($isAdminish): ?><div class="btns"><button class="btn danger" id="btnDeleteFace" type="button" disabled>🗑️ Hapus Wajah Terpilih</button></div><?php endif; ?>
            </div>
        </div>
    </div>
</div></main>

<script src="https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.15/dist/face-api.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function(){
    const NONCE = <?=json_encode($nonce)?>;
    const video = document.getElementById('video');
    const camStatus = document.getElementById('camStatus');
    const modelBadge = document.getElementById('modelBadge');
    const liveBadge = document.getElementById('liveBadge');
    const faceBadge = document.getElementById('faceBadge');
    const lightBadge = document.getElementById('lightBadge');
    const result = document.getElementById('result');
    const btnCamera = document.getElementById('btnCamera');
    const btnCapture = document.getElementById('btnCapture');
    const btnAttend = document.getElementById('btnAttend');
    const btnEnroll = document.getElementById('btnEnroll');
    const btnDeleteFace = document.getElementById('btnDeleteFace');
    const guruTarget = document.getElementById('guruTarget');
    const MODEL_URL = 'https://cdn.jsdelivr.net/npm/@vladmandic/face-api@1.7.15/model';
    const THRESHOLD = 0.52;
    let modelsReady = false;
    let stream = null;
    let liveTimer = null;
    let detectBusy = false;
    let blinkDown = false;
    let livenessPassed = false;
    let faceVisible = false;
    let lightReady = false;
    let brightnessValue = 0;
    let lightTimer = null;
    let autoAttendBusy = false;
let cameraStarting = false;
let autoCooldownUntil = 0;
let enrollmentRequested = false;
let enrollmentInProgress = false;

    function setResult(msg, ok=null){
        result.className = 'result' + (ok===true ? ' ok' : ok===false ? ' err' : '');
        result.innerHTML = msg;
    }
    function setStatus(msg){ camStatus.textContent = msg; }
    function badge(el, text, cls){ el.className='pill'+(cls?' '+cls:''); el.textContent=text; }
    function updateLighting(){
        if(!video.videoWidth || video.readyState < 2) return false;
        const canvas = updateLighting.canvas || (updateLighting.canvas = document.createElement('canvas'));
        const ctx = canvas.getContext('2d', {willReadFrequently:true});
        canvas.width = 64; canvas.height = 48;
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        const data = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
        let total = 0, count = 0;
        for(let i=0;i<data.length;i+=4){
            total += (0.299*data[i]) + (0.587*data[i+1]) + (0.114*data[i+2]);
            count++;
        }
        brightnessValue = count ? Math.round(total/count) : 0;

        if(brightnessValue < 55){
            lightReady = false;
            badge(lightBadge,'💡 Cahaya: terlalu gelap','err');
        }else if(brightnessValue < 80){
            lightReady = false;
            badge(lightBadge,'💡 Cahaya: kurang ('+brightnessValue+')','warn');
        }else if(brightnessValue > 220){
            lightReady = false;
            badge(lightBadge,'💡 Cahaya: terlalu terang','warn');
        }else{
            lightReady = true;
            badge(lightBadge,'💡 Cahaya: cukup ('+brightnessValue+')','ok');
        }
        return lightReady;
    }
    function eyeEAR(pts){
        function d(a,b){return Math.hypot(a.x-b.x,a.y-b.y)}
        if(!pts || pts.length<6) return 1;
        return (d(pts[1],pts[5]) + d(pts[2],pts[4])) / (2*d(pts[0],pts[3]));
    }
    function avgDescriptors(list){
        const out = new Array(128).fill(0);
        list.forEach(d=>d.forEach((v,i)=>out[i]+=Number(v)));
        for(let i=0;i<out.length;i++) out[i]/=list.length;
        let norm=Math.sqrt(out.reduce((s,v)=>s+v*v,0));
        if(norm>0) for(let i=0;i<out.length;i++) out[i]/=norm;
        return out;
    }
    async function detectOne(withDescriptor=false){
        if(!video.videoWidth) return null;
        const options = new faceapi.TinyFaceDetectorOptions({inputSize:320, scoreThreshold:0.35});
        if(withDescriptor){
            const all = await faceapi.detectAllFaces(video, options).withFaceLandmarks(true).withFaceDescriptors();
            if(all.length !== 1) throw new Error(all.length===0 ? 'Wajah belum terlihat.' : 'Terdeteksi lebih dari satu wajah. Pastikan hanya satu orang di kamera.');
            return all[0];
        }
        const all = await faceapi.detectAllFaces(video, options).withFaceLandmarks(true);
        if(all.length !== 1) return null;
        return all[0];
    }
    async function livenessTick(){
        if(!modelsReady || !stream || detectBusy) return;
        updateLighting();
        detectBusy=true;
        try{
            const d=await detectOne(false);
            if(!d){
                faceVisible=false;
                livenessPassed=false;
                blinkDown=false;
                btnCapture.disabled=true;
                btnAttend.disabled=true;
                badge(faceBadge,'Wajah: belum','');
                badge(liveBadge,'Liveness: wajah perlu terlihat','warn');
                setStatus(lightReady ? 'Posisikan satu wajah di dalam garis.' : (brightnessValue < 80 ? '💡 Tambahkan cahaya ke wajah.' : '💡 Kurangi cahaya langsung ke kamera.'));
                return;
            }
            faceVisible=true; badge(faceBadge,'Wajah: terdeteksi','ok');
            if(!lightReady){
                livenessPassed=false;
                blinkDown=false;
                badge(liveBadge,'Liveness: tunggu cahaya','warn');
                setStatus(brightnessValue < 80 ? '💡 Cahaya wajah kurang. Tambahkan lampu dari depan.' : '💡 Cahaya terlalu terang. Hindari lampu langsung ke kamera.');
                btnCapture.disabled=true;
                btnAttend.disabled=true;
                return;
            }
            const lp=d.landmarks.positions;
            const left=lp.slice(36,42), right=lp.slice(42,48);
            const ear=(eyeEAR(left)+eyeEAR(right))/2;
            if(ear < 0.205) blinkDown=true;
            if(blinkDown && ear > 0.245){
                livenessPassed=true;
                badge(liveBadge,'Liveness: ✅ lolos','ok');
                setStatus('✅ Liveness lolos. Siap absen / daftar wajah.');
                btnCapture.disabled=false;
btnAttend.disabled=false;
btnEnroll.disabled=false;

if (enrollmentRequested && !enrollmentInProgress) {
    const targetId = guruTarget ? Number(guruTarget.value || 0) : 0;
    if (targetId > 0) {
        performEnrollment(targetId);
    } else {
        enrollmentRequested = false;
        setResult('<strong>⚠️ Pilih guru</strong><span>Tentukan guru untuk pendaftaran wajah.</span>', false);
    }
} else if (!enrollmentRequested && !autoAttendBusy && !enrollmentInProgress && Date.now() >= autoCooldownUntil) {
    autoAttend();
}
            }else if(!livenessPassed){
                badge(liveBadge,'Liveness: 👁️ kedip sekali','warn');
                setStatus('Arahkan wajah ke kamera lalu kedip sekali.');
            }
        }catch(e){
            livenessPassed=false;
            blinkDown=false;
            btnCapture.disabled=true;
            btnAttend.disabled=true;
            badge(faceBadge,'Wajah: error','err');
            badge(liveBadge,'Liveness: ulangi verifikasi','warn');
            setStatus(e.message||'Deteksi gagal.');
        }finally{detectBusy=false;}
    }
    async function loadModels(){
        try{
            setStatus('Memuat model wajah...');
            await Promise.all([
                faceapi.nets.tinyFaceDetector.loadFromUri(MODEL_URL),
                faceapi.nets.faceLandmark68TinyNet.loadFromUri(MODEL_URL),
                faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL)
            ]);
            modelsReady=true;
            badge(modelBadge,'Model: ✅ siap','ok');
            btnCamera.disabled=false;
            setStatus('Model siap. Aktifkan kamera.');
        }catch(e){
            badge(modelBadge,'Model: ❌ gagal','err');
            setStatus('Model wajah gagal dimuat. Pastikan koneksi internet aktif.');
            setResult('<strong>❌ Model tidak termuat</strong><span>Browser perlu mengakses CDN model wajah. Muat ulang setelah koneksi stabil.</span>', false);
        }
    }
    async function startCamera(){
        if (!modelsReady || cameraStarting) return;
        if (autoAttendBusy || enrollmentInProgress) {
            setResult('<strong>⏳ Proses sedang berjalan</strong><span>Tunggu absensi atau pendaftaran selesai sebelum memulai ulang kamera.</span>', false);
            return;
        }

        cameraStarting = true;
        btnCamera.disabled = true;
        btnEnroll.disabled = true;
        btnCapture.disabled = true;
        btnAttend.disabled = true;
        livenessPassed = false;
        blinkDown = false;
        faceVisible = false;

        if (liveTimer) { clearInterval(liveTimer); liveTimer = null; }
        if (lightTimer) { clearInterval(lightTimer); lightTimer = null; }
        if (stream) stream.getTracks().forEach(track => track.stop());
        stream = null;
        video.pause();
        video.srcObject = null;
        badge(liveBadge, 'Liveness: belum', 'warn');
        badge(faceBadge, 'Wajah: belum', '');
        badge(lightBadge, '💡 Cahaya: cek', 'warn');

        try {
            setStatus('Meminta akses kamera...');
            const nextStream = await navigator.mediaDevices.getUserMedia({
                video: {facingMode:'user', width:{ideal:720}, height:{ideal:720}},
                audio: false
            });
            stream = nextStream;
            video.srcObject = stream;
            await video.play();

            btnEnroll.disabled = false;
            updateLighting();
            lightTimer = setInterval(updateLighting, 500);
            liveTimer = setInterval(livenessTick, 220);
            setStatus('Kamera aktif. Kedip sekali untuk verifikasi liveness.');
        } catch (e) {
            if (stream) stream.getTracks().forEach(track => track.stop());
            stream = null;
            video.srcObject = null;
            setResult('<strong>❌ Kamera tidak dapat digunakan</strong><span>Izinkan kamera di browser/HP dan pastikan halaman dibuka melalui HTTPS.</span>', false);
            setStatus('Akses kamera ditolak atau tidak tersedia.');
        } finally {
            cameraStarting = false;
            btnCamera.disabled = false;
            btnCamera.textContent = stream ? '🔄 Mulai Ulang Kamera' : '🎥 Aktifkan Kamera';
            if (!stream) {
                btnEnroll.disabled = true;
                btnCapture.disabled = true;
                btnAttend.disabled = true;
            }
        }
    }
    async function post(aksi, data={}){
        const body=new URLSearchParams(); body.set('aksi',aksi); body.set('nonce',NONCE);
        Object.entries(data).forEach(([k,v])=>body.set(k, typeof v==='string'?v:JSON.stringify(v)));
        const r=await fetch(window.location.href,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},body:body.toString()});
        return await r.json();
    }
    async function captureDescriptor(){
        if(!lightReady) throw new Error('Pencahayaan belum cukup. Tambahkan cahaya dari depan ke wajah.');
        if(!livenessPassed) throw new Error('Liveness belum lolos. Kedip sekali terlebih dahulu.');
        const d=await detectOne(true);
        return Array.from(d.descriptor).map(Number);
    }
    async function enroll(){
        const id = guruTarget ? Number(guruTarget.value || 0) : 0;
        if (!id) {
            enrollmentRequested = false;
            return setResult('<strong>⚠️ Pilih guru</strong><span>Tentukan guru yang akan didaftarkan wajahnya.</span>', false);
        }
        if (autoAttendBusy || enrollmentInProgress) {
            return setResult('<strong>⏳ Proses sedang berjalan</strong><span>Tunggu proses kamera saat ini selesai sebelum mendaftarkan wajah.</span>', false);
        }

        // Tombol pendaftaran menjadi pilihan mode sebelum kedipan, bukan perlombaan dengan auto-absen.
        enrollmentRequested = true;
        if (!livenessPassed) {
            setResult('<strong>📸 Mode pendaftaran aktif</strong><span>Kedip sekali setelah wajah dan cahaya terdeteksi; sistem lalu mengambil 3 sampel.</span>', true);
            setStatus('Mode pendaftaran aktif. Kedip sekali untuk mengambil 3 sampel wajah.');
            return;
        }
        await performEnrollment(id);
    }

    async function performEnrollment(id){
        if (enrollmentInProgress || autoAttendBusy) return;
        enrollmentInProgress = true;
        enrollmentRequested = true;
        try{
            setResult('<strong>📸 Mengambil 3 sampel...</strong><span>Jaga wajah tetap jelas di kamera.</span>');
            const samples=[];
            for(let i=0;i<3;i++){
                setStatus('Sampel '+(i+1)+' dari 3...');
                samples.push(await captureDescriptor());
                await new Promise(r=>setTimeout(r,850));
            }
            const descriptor=avgDescriptors(samples);
            const data=await post('simpan_wajah',{id_guru:id,descriptor:descriptor,sample_count:3});
            if(data.ok){
                setFaceRegistrationUi(id, true);
                setResult('<strong>✅ Berhasil</strong><span>'+escapeHtml(data.message)+'</span>', true);
                setStatus('Pendaftaran wajah selesai. Kedip lagi untuk absensi otomatis.');
            } else {
                setResult('<strong>❌ Gagal</strong><span>'+escapeHtml(data.message)+'</span>', false);
            }
        }catch(e){
            setResult('<strong>❌ Pendaftaran gagal</strong><span>'+escapeHtml(e.message||'Tidak dapat mengambil sampel wajah.')+'</span>', false);
        }finally{
            enrollmentInProgress = false;
            enrollmentRequested = false;
            livenessPassed = false;
            blinkDown = false;
            badge(liveBadge, 'Liveness: 👁️ kedip sekali', 'warn');
            btnCapture.disabled = true;
            btnAttend.disabled = true;
        }
    }
    async function autoAttend(){
    if (autoAttendBusy) return;

    autoAttendBusy = true;

    try {
        setStatus('🔎 Wajah terverifikasi, mencatat absensi...');
        const descriptor = await captureDescriptor();

        const data = await post('absen_wajah', {
            descriptor: descriptor
        });

        if (data.ok) {
            setResult(
                '<strong>✅ Absensi otomatis berhasil</strong>' +
                '<span>' + escapeHtml(data.nama || 'Guru') + '</span>' +
                '<div class="small" style="margin-top:7px;">Jam: ' +
                escapeHtml(data.jam || '-') + '</div>',
                true
            );

            setStatus('✅ Absensi berhasil dicatat.');
            autoCooldownUntil = Date.now() + 15000;
            livenessPassed = false;
            blinkDown = false;
            badge(liveBadge, 'Liveness: 👁️ kedip sekali', 'warn');
        } else {
            setResult(
                '<strong>❌ Absensi gagal</strong>' +
                '<span>' + escapeHtml(data.message || 'Wajah tidak cocok.') + '</span>' + (data.distance !== undefined ? '<div class="small" style="margin-top:7px;">Jarak kecocokan: ' + escapeHtml(String(data.distance)) + '</div>' : ''),
                false
            );
            // Jangan mengulang POST otomatis memakai liveness lama setelah pengenalan gagal.
            livenessPassed = false;
            blinkDown = false;
            badge(liveBadge, 'Liveness: 👁️ kedip sekali', 'warn');
            autoCooldownUntil = Date.now() + 3000;
        }
    } catch (e) {
        setResult(
            '<strong>❌ Gagal memproses</strong>' +
            '<span>' + escapeHtml(e.message || 'Wajah belum terbaca.') + '</span>',
            false
        );
        // Kesalahan kamera/deteksi juga membutuhkan verifikasi kedip baru.
        livenessPassed = false;
        blinkDown = false;
        badge(liveBadge, 'Liveness: 👁️ kedip sekali', 'warn');
        autoCooldownUntil = Date.now() + 3000;
    } finally {
        autoAttendBusy = false;
        btnCapture.disabled = true;
        btnAttend.disabled = true;
    }
}

async function attend(){
        // Jangan kirim POST manual saat absensi otomatis atau pendaftaran berjalan.
        if (autoAttendBusy || enrollmentInProgress) {
            setResult('<strong>⏳ Proses sedang berjalan</strong><span>Tunggu proses kamera saat ini selesai.</span>', false);
            return;
        }
        if (!livenessPassed) {
            setResult('<strong>👁️ Verifikasi diperlukan</strong><span>Kedip sekali saat satu wajah terlihat dan cahaya cukup.</span>', false);
            return;
        }

        autoAttendBusy = true;
        try{
            setResult('<strong>🔎 Mengenali wajah...</strong><span>Mohon tunggu.</span>');
            const descriptor=await captureDescriptor();
            const data=await post('absen_wajah',{descriptor:descriptor});
            if(data.ok){
                setResult('<strong>✅ '+escapeHtml(data.duplicate?'Sudah tercatat':'Absensi berhasil')+'</strong><span>'+escapeHtml(data.nama||'Guru')+'</span><div class="small" style="margin-top:7px;">Jam: '+escapeHtml(data.jam||'-')+' · Jarak: '+escapeHtml(String(data.distance||''))+'</div>', true);
                setStatus('✅ Absensi selesai.');
            }else setResult('<strong>❌ Tidak cocok</strong><span>'+escapeHtml(data.message)+'</span>', false);
        }catch(e){
            setResult('<strong>❌ Tidak dapat memproses</strong><span>'+escapeHtml(e.message||'Terjadi kesalahan.')+'</span>', false);
        }finally{
            autoAttendBusy = false;
            livenessPassed = false;
            blinkDown = false;
            badge(liveBadge, 'Liveness: 👁️ kedip sekali', 'warn');
            btnCapture.disabled = true;
            btnAttend.disabled = true;
        }
    }
    async function deleteFace(){
        const id=guruTarget ? Number(guruTarget.value||0) : 0;
        if(!id) return setResult('<strong>⚠️ Pilih guru</strong><span>Tentukan pendaftaran wajah yang akan dihapus.</span>', false);
        if(!confirm('Hapus pendaftaran wajah guru ini?')) return;
        try {
            const data=await post('hapus_wajah',{id_guru:id});
            if(data.ok){
                setFaceRegistrationUi(id, false);
            }
            setResult('<strong>'+(data.ok?'✅ Selesai':'❌ Gagal')+'</strong><span>'+escapeHtml(data.message)+'</span>', data.ok);
        } catch(e) {
            setResult('<strong>❌ Gagal menghapus</strong><span>'+escapeHtml(e.message||'Koneksi gagal. Periksa jaringan lalu coba lagi.')+'</span>', false);
        }
    }
    function escapeHtml(s){return String(s??'').replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;'}[c]));}

    btnCamera.addEventListener('click',startCamera);
    btnCapture.addEventListener('click',async()=>{
        if (autoAttendBusy || enrollmentInProgress) {
            setResult('<strong>⏳ Proses sedang berjalan</strong><span>Tunggu proses kamera saat ini selesai.</span>', false);
            return;
        }
        try{
            const d=await captureDescriptor();
            window.__faceDescriptor=d;
            setResult('<strong>✅ Wajah tertangkap</strong><span>Gunakan tombol Absen atau Daftarkan Wajah.</span>',true);
        }catch(e){
            setResult('<strong>❌ Gagal menangkap</strong><span>'+escapeHtml(e.message)+'</span>',false);
        }
    });
    btnAttend.addEventListener('click',attend);
    btnEnroll.addEventListener('click',enroll);
    function handleReenrollClick(btn){
        if (autoAttendBusy || enrollmentInProgress) {
            setResult('<strong>⏳ Proses sedang berjalan</strong><span>Tunggu proses kamera selesai sebelum daftar ulang.</span>', false);
            return;
        }
        if (guruTarget) guruTarget.value = btn.dataset.guru;
        syncDeleteButton();
        enrollmentRequested = true;
        setResult('<strong>🔄 Mode daftar ulang aktif</strong><span>Kedip sekali; sistem akan mengambil 3 sampel wajah untuk guru terpilih.</span>', true);
    }
    function bindReenrollButton(btn){
        btn.addEventListener('click', ()=>handleReenrollClick(btn));
    }
    function setFaceRegistrationUi(id, registered){
        const teacherId = Number(id);
        if (guruTarget && guruTarget.tagName === 'SELECT') {
            const option = Array.from(guruTarget.options).find(item => Number(item.value) === teacherId);
            if (option) {
                option.textContent = option.textContent.replace(/\s+— ✅ sudah terdaftar$/, '');
                if (registered) option.textContent += ' — ✅ sudah terdaftar';
            }
        }

        document.querySelectorAll('[data-face-status]').forEach(status => {
            if (Number(status.dataset.faceStatus) === teacherId) {
                status.textContent = registered ? '✅ Terdaftar' : 'Belum terdaftar';
            }
        });

        const row = document.querySelector('.guru-row[data-guru-row="' + teacherId + '"]');
        if (!row) return;
        let button = row.querySelector('.btn-reenroll');
        if (registered && !button) {
            button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn sec btn-reenroll';
            button.dataset.guru = String(teacherId);
            button.style.cssText = 'padding:6px 9px;font-size:11px;margin:5px 0 0';
            button.textContent = '🔄 Daftar Ulang';
            bindReenrollButton(button);
            row.lastElementChild.appendChild(button);
        } else if (!registered && button) {
            button.remove();
        }
    }
    document.querySelectorAll('.btn-reenroll').forEach(bindReenrollButton);
    function syncDeleteButton(){
        if(btnDeleteFace){
            btnDeleteFace.disabled = !guruTarget || Number(guruTarget.value || 0) <= 0;
        }
    }
    if(guruTarget && guruTarget.tagName === 'SELECT'){
        guruTarget.addEventListener('change', syncDeleteButton);
    }
    if(btnDeleteFace) btnDeleteFace.addEventListener('click',deleteFace);
    syncDeleteButton();
    loadModels();
});
</script>
