<?php

function siswa_face_init(mysqli $db): void {
    mysqli_query($db, "CREATE TABLE IF NOT EXISTS siswa_wajah (
      id_siswa INT UNSIGNED NOT NULL,
      descriptor_enc MEDIUMTEXT NOT NULL,
      enabled TINYINT(1) NOT NULL DEFAULT 1,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY(id_siswa)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/**
 * Simpan kunci biometrik siswa di luar document root.
 * Jangan ubah format kunci/descriptor tanpa migrasi, agar data lama tetap terbaca.
 */
function siswa_face_key_path(): string {
    $base = realpath(dirname(__DIR__, 3));
    if ($base === false) {
        throw new RuntimeException('Direktori induk penyimpanan kunci wajah siswa tidak dapat diverifikasi.');
    }

    $documentRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($documentRoot === false && PHP_SAPI !== 'cli') {
        throw new RuntimeException('Tidak dapat memastikan DOCUMENT_ROOT untuk kunci wajah siswa.');
    }

    if ($documentRoot !== false) {
        $rootPrefix = rtrim(str_replace(chr(92), '/', $documentRoot), '/') . '/';
        $basePrefix = rtrim(str_replace(chr(92), '/', $base), '/') . '/';
        $insideWebRoot = DIRECTORY_SEPARATOR === chr(92)
            ? stripos($basePrefix, $rootPrefix) === 0
            : strpos($basePrefix, $rootPrefix) === 0;
        if ($insideWebRoot) {
            throw new RuntimeException('Lokasi kunci wajah siswa tidak aman: berada di dalam web root.');
        }
    }

    return $base . DIRECTORY_SEPARATOR . 'private'
        . DIRECTORY_SEPARATOR . 'absensi_sd' . DIRECTORY_SEPARATOR . 'siswa_face.key';
}

function siswa_face_legacy_key_path(): string {
    // Lokasi rilis lama; pertahankan untuk migrasi satu kali saja.
    return __DIR__ . DIRECTORY_SEPARATOR . 'siswa_face.key';
}

function siswa_face_key(): string {
    if (!function_exists('sodium_crypto_secretbox')) {
        throw new RuntimeException('Ekstensi Sodium PHP diperlukan untuk membuka kunci wajah siswa.');
    }

    $path = siswa_face_key_path();
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Folder privat untuk kunci wajah siswa tidak dapat dibuat.');
    }

    // Pakai jalur kanonis dan pastikan direktori hasil resolusi tetap di luar document root.
    $resolvedDir = realpath($dir);
    if ($resolvedDir === false) {
        throw new RuntimeException('Direktori kunci wajah siswa tidak dapat diverifikasi.');
    }
    $documentRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($documentRoot === false && PHP_SAPI !== 'cli') {
        throw new RuntimeException('Tidak dapat memastikan DOCUMENT_ROOT untuk kunci wajah siswa.');
    }
    if ($documentRoot !== false) {
        $rootPrefix = rtrim(str_replace(chr(92), '/', $documentRoot), '/') . '/';
        $dirPrefix = rtrim(str_replace(chr(92), '/', $resolvedDir), '/') . '/';
        $insideWebRoot = DIRECTORY_SEPARATOR === chr(92)
            ? stripos($dirPrefix, $rootPrefix) === 0
            : strpos($dirPrefix, $rootPrefix) === 0;
        if ($insideWebRoot) {
            throw new RuntimeException('Direktori kunci wajah siswa berada di dalam web root.');
        }
    }

    $dir = $resolvedDir;
    $path = $dir . DIRECTORY_SEPARATOR . 'siswa_face.key';
    @chmod($dir, 0700);
    clearstatcache(true, $dir);
    if (DIRECTORY_SEPARATOR !== chr(92)) {
        $dirPerms = @fileperms($dir);
        if ($dirPerms === false || ($dirPerms & 0077) !== 0) {
            throw new RuntimeException('Izin folder kunci wajah siswa harus privat (0700).');
        }
    }

    $lockPath = $path . '.lock';
    if (is_link($lockPath)) {
        throw new RuntimeException('File pengunci kunci wajah siswa tidak boleh berupa symbolic link.');
    }
    $lockHandle = @fopen($lockPath, 'c');
    if (!$lockHandle || !flock($lockHandle, LOCK_EX)) {
        if (is_resource($lockHandle)) fclose($lockHandle);
        throw new RuntimeException('Kunci wajah siswa sedang tidak dapat diamankan. Coba lagi.');
    }
    if (is_link($lockPath)) {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
        throw new RuntimeException('File pengunci kunci wajah siswa tidak boleh berupa symbolic link.');
    }
    @chmod($lockPath, 0600);

    try {
        $legacyPath = siswa_face_legacy_key_path();
        if (is_link($legacyPath)) {
            throw new RuntimeException('File kunci wajah siswa lama berupa symbolic link dan tidak akan dibaca.');
        }
        if (is_link($path)) {
            throw new RuntimeException('File kunci wajah siswa tidak boleh berupa symbolic link.');
        }

        // Perketat izin salinan lama lebih dulu, termasuk bila migrasi berikutnya gagal.
        if (is_file($legacyPath)) {
            @chmod($legacyPath, 0600);
            clearstatcache(true, $legacyPath);
            if (DIRECTORY_SEPARATOR !== chr(92)) {
                $legacyPerms = @fileperms($legacyPath);
                if ($legacyPerms === false || ($legacyPerms & 0077) !== 0) {
                    throw new RuntimeException('Izin file kunci wajah siswa lama belum privat; file dipertahankan untuk pemeriksaan.');
                }
            }
        }

        if (!is_file($path)) {
            if (is_file($legacyPath)) {
                $hex = trim((string)@file_get_contents($legacyPath));
                if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
                    throw new RuntimeException('Kunci wajah siswa lama tidak valid; file lama dipertahankan.');
                }
            } else {
                $hex = bin2hex(random_bytes(32));
            }

            // Mode x mencegah file kunci yang ada tertimpa.
            $handle = @fopen($path, 'x');
            if (!$handle) {
                if (!is_file($path)) {
                    throw new RuntimeException('Kunci wajah siswa tidak dapat dibuat di lokasi privat.');
                }
            } else {
                $written = fwrite($handle, $hex);
                $flushed = fflush($handle);
                fclose($handle);
                if ($written !== strlen($hex) || !$flushed) {
                    @unlink($path);
                    throw new RuntimeException('Penulisan kunci wajah siswa tidak lengkap.');
                }
                @chmod($path, 0600);
            }
        }

        if (is_link($path) || !is_file($path)) {
            throw new RuntimeException('Kunci wajah siswa bukan file reguler yang aman.');
        }
        @chmod($path, 0600);
        clearstatcache(true, $path);
        if (DIRECTORY_SEPARATOR !== chr(92)) {
            $keyPerms = @fileperms($path);
            if ($keyPerms === false || ($keyPerms & 0077) !== 0) {
                throw new RuntimeException('Izin file kunci wajah siswa harus privat (0600).');
            }
        }

        $hex = trim((string)@file_get_contents($path));
        if (!preg_match('/^[a-f0-9]{64}$/i', $hex)) {
            throw new RuntimeException('Kunci wajah siswa tidak valid.');
        }

        // Hapus kunci lama hanya bila nilai sama; bila berbeda, jangan merusak descriptor lama.
        if (is_file($legacyPath)) {
            $legacyHex = trim((string)@file_get_contents($legacyPath));
            if (!preg_match('/^[a-f0-9]{64}$/i', $legacyHex)
                || !hash_equals(strtolower($hex), strtolower($legacyHex))) {
                throw new RuntimeException('Kunci wajah siswa lama dan baru berbeda. Kedua file dipertahankan untuk pemeriksaan.');
            }
            if (!@unlink($legacyPath)) {
                throw new RuntimeException('Kunci privat siswa sudah tersedia, tetapi file kunci lama gagal dihapus.');
            }
        }

        $key = hex2bin($hex);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Panjang kunci wajah siswa tidak sesuai.');
        }
        return $key;
    } finally {
        flock($lockHandle, LOCK_UN);
        fclose($lockHandle);
    }
}

function siswa_face_validate_descriptor($value): array {
    if (is_string($value)) {
        $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    }
    if (!is_array($value) || count($value) !== 128) {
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

function siswa_face_encrypt(array $descriptor): string {
    $descriptor = siswa_face_validate_descriptor($descriptor);
    $plain = json_encode($descriptor, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    $key = siswa_face_key();
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $cipher = sodium_crypto_secretbox($plain, $nonce, $key);
    if ($cipher === false) {
        throw new RuntimeException('Enkripsi descriptor wajah siswa gagal.');
    }
    return base64_encode($nonce . $cipher);
}

function siswa_face_decrypt(string $packed): array {
    if (!function_exists('sodium_crypto_secretbox')) {
        throw new RuntimeException('Ekstensi Sodium PHP diperlukan untuk membuka descriptor wajah siswa.');
    }
    $raw = base64_decode($packed, true);
    $nonceLen = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
    if ($raw === false || strlen($raw) <= $nonceLen + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
        throw new RuntimeException('Data wajah siswa terenkripsi tidak valid.');
    }

    $nonce = substr($raw, 0, $nonceLen);
    $cipher = substr($raw, $nonceLen);
    $plain = sodium_crypto_secretbox_open($cipher, $nonce, siswa_face_key());
    if ($plain === false) {
        throw new RuntimeException('Descriptor wajah siswa tidak dapat dibuka.');
    }

    $decoded = json_decode($plain, true, 512, JSON_THROW_ON_ERROR);
    return siswa_face_validate_descriptor($decoded);
}
