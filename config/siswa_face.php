<?php
declare(strict_types=1);

/**
 * Face descriptor key storage.
 * The legacy config/siswa_face.key is migrated in-place to an account-private
 * directory outside DOCUMENT_ROOT so existing encrypted descriptors remain readable.
 */
function siswa_face_init(mysqli $db): bool
{
    $sql = "CREATE TABLE IF NOT EXISTS siswa_wajah (
        id_siswa INT UNSIGNED NOT NULL,
        descriptor_enc MEDIUMTEXT NOT NULL,
        enabled TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id_siswa)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    // QR/manual attendance must keep working if the database user cannot create
    // the optional face-registration table.
    try {
        return (bool) mysqli_query($db, $sql);
    } catch (Throwable $e) {
        error_log('[absensi_wajah_siswa] Tabel wajah siswa tidak dapat disiapkan: ' . $e->getMessage());
        return false;
    }
}

function siswa_face_key(): string
{
    // Each PHP request decrypts many descriptors; cache the validated key for that request.
    static $cachedKey = null;
    if (is_string($cachedKey) && strlen($cachedKey) === 32) {
        return $cachedKey;
    }
    if (!function_exists('sodium_crypto_secretbox') || !defined('SODIUM_CRYPTO_SECRETBOX_NONCEBYTES')) {
        throw new RuntimeException('Ekstensi Sodium PHP belum aktif. Hubungi pengelola hosting.');
    }

    $base = dirname(__DIR__, 3);
    $documentRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($documentRoot === false && PHP_SAPI !== 'cli') {
        throw new RuntimeException('Tidak dapat memastikan DOCUMENT_ROOT untuk penyimpanan kunci wajah.');
    }
    $resolvedBase = realpath($base);
    if ($resolvedBase === false) {
        if (PHP_SAPI !== 'cli') {
            throw new RuntimeException('Direktori privat kunci wajah tidak dapat diverifikasi.');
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
            throw new RuntimeException('Penyimpanan kunci wajah harus berada di luar web root.');
        }
    }

    $dir = $resolvedBase . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'absensi_sd';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Folder privat kunci wajah tidak dapat dibuat.');
    }
    $resolvedDir = realpath($dir);
    if ($resolvedDir === false) {
        throw new RuntimeException('Folder privat kunci wajah tidak dapat diverifikasi.');
    }
    if ($documentRoot !== false) {
        $rootPrefix = rtrim(str_replace(chr(92), '/', $documentRoot), '/') . '/';
        $dirPrefix = rtrim(str_replace(chr(92), '/', $resolvedDir), '/') . '/';
        $insideWebRoot = DIRECTORY_SEPARATOR === chr(92)
            ? stripos($dirPrefix, $rootPrefix) === 0
            : strpos($dirPrefix, $rootPrefix) === 0;
        if ($insideWebRoot) {
            throw new RuntimeException('Folder privat kunci wajah berada di dalam web root.');
        }
    }

    $dir = $resolvedDir;
    @chmod($dir, 0700);
    if (DIRECTORY_SEPARATOR !== chr(92)) {
        $perms = @fileperms($dir);
        if ($perms === false || ($perms & 0077) !== 0) {
            throw new RuntimeException('Folder kunci wajah belum memiliki izin privat.');
        }
    }

    $path = $dir . DIRECTORY_SEPARATOR . 'siswa_face.key';
    $legacyPath = __DIR__ . DIRECTORY_SEPARATOR . 'siswa_face.key';
    $lockPath = $path . '.lock';
    if (is_link($legacyPath)) {
        throw new RuntimeException('File kunci wajah lama berupa symbolic link; migrasi dihentikan demi keamanan.');
    }
    if (is_link($path) || is_link($lockPath)) {
        throw new RuntimeException('File kunci wajah privat tidak boleh berupa symbolic link.');
    }

    $lock = @fopen($lockPath, 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        throw new RuntimeException('Kunci wajah sedang tidak dapat dikunci. Coba lagi.');
    }
    @chmod($lockPath, 0600);

    try {
        $hex = null;
        if (is_file($path)) {
            $hex = trim((string)@file_get_contents($path));
            if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
                throw new RuntimeException('Kunci wajah privat tidak valid; file dipertahankan.');
            }
        } elseif (is_file($legacyPath)) {
            $hex = trim((string)@file_get_contents($legacyPath));
            if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
                throw new RuntimeException('Kunci wajah lama tidak valid; file lama dipertahankan.');
            }
            $handle = @fopen($path, 'x');
            if ($handle) {
                $written = fwrite($handle, strtolower($hex));
                $flushed = fflush($handle);
                fclose($handle);
                if ($written !== strlen(strtolower($hex)) || !$flushed) {
                    @unlink($path);
                    throw new RuntimeException('Migrasi kunci wajah tidak lengkap; kunci lama tetap dipertahankan.');
                }
                @chmod($path, 0600);
            } elseif (!is_file($path)) {
                throw new RuntimeException('Kunci privat tidak dapat dibuat; kunci lama tetap dipertahankan.');
            }
            $hex = trim((string)@file_get_contents($path));
            if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
                throw new RuntimeException('Kunci privat hasil migrasi tidak valid.');
            }
        } else {
            $hex = bin2hex(random_bytes(32));
            $handle = @fopen($path, 'x');
            if ($handle) {
                $written = fwrite($handle, $hex);
                $flushed = fflush($handle);
                fclose($handle);
                if ($written !== strlen($hex) || !$flushed) {
                    @unlink($path);
                    throw new RuntimeException('Pembuatan kunci wajah tidak lengkap.');
                }
                @chmod($path, 0600);
            } elseif (!is_file($path)) {
                throw new RuntimeException('Kunci wajah privat tidak dapat dibuat.');
            }
            $hex = trim((string)@file_get_contents($path));
            if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
                throw new RuntimeException('Kunci wajah privat tidak valid.');
            }
        }

        if (is_file($legacyPath)) {
            $legacyHex = trim((string)@file_get_contents($legacyPath));
            if (!preg_match('/^[a-f0-9]{64}$/i', $legacyHex) || !hash_equals(strtolower($hex), strtolower($legacyHex))) {
                throw new RuntimeException('Kunci lama dan kunci privat berbeda. Kedua file dipertahankan agar data wajah tidak rusak.');
            }
            // Removal is best-effort; config/.htaccess also blocks this legacy filename.
            @unlink($legacyPath);
        }

        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('File kunci wajah privat bukan file reguler yang aman.');
        }
        @chmod($path, 0600);
        if (DIRECTORY_SEPARATOR !== chr(92)) {
            $perms = @fileperms($path);
            if ($perms === false || ($perms & 0077) !== 0) {
                throw new RuntimeException('File kunci wajah belum memiliki izin privat.');
            }
        }
        $key = hex2bin(strtolower($hex));
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('Kunci wajah tidak valid.');
        }
        $cachedKey = $key;
        return $cachedKey;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function siswa_face_validate_descriptor(array $descriptor): array
{
    if (count($descriptor) !== 128) {
        throw new RuntimeException('Descriptor wajah harus berisi 128 nilai.');
    }
    $clean = [];
    foreach ($descriptor as $value) {
        if (!is_numeric($value) || !is_finite((float)$value) || abs((float)$value) > 2.0) {
            throw new RuntimeException('Nilai descriptor wajah tidak valid.');
        }
        $clean[] = (float)$value;
    }
    return $clean;
}

function siswa_face_encrypt(array $descriptor): string
{
    $clean = siswa_face_validate_descriptor($descriptor);
    $plain = json_encode($clean, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    $key = siswa_face_key();
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
}

function siswa_face_decrypt(string $encoded): array
{
    if (!function_exists('sodium_crypto_secretbox_open') || !defined('SODIUM_CRYPTO_SECRETBOX_NONCEBYTES') || !defined('SODIUM_CRYPTO_SECRETBOX_MACBYTES')) {
        throw new RuntimeException('Ekstensi Sodium PHP belum aktif.');
    }
    $raw = base64_decode($encoded, true);
    $minimumLength = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES;
    if (!is_string($raw) || strlen($raw) < $minimumLength) {
        throw new RuntimeException('Data descriptor wajah tersimpan tidak valid.');
    }
    $nonceLength = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
    $nonce = substr($raw, 0, $nonceLength);
    $plain = sodium_crypto_secretbox_open(substr($raw, $nonceLength), $nonce, siswa_face_key());
    if (!is_string($plain)) {
        throw new RuntimeException('Descriptor wajah tidak dapat dibuka dengan kunci yang tersedia.');
    }
    $decoded = json_decode($plain, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Descriptor wajah tersimpan tidak valid.');
    }
    return siswa_face_validate_descriptor($decoded);
}
