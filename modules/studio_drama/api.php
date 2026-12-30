<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
wajib_login();
wajib_role('Admin', 'Operator', 'Guru');

require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function sd_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function sd_school_where(string $alias, int $schoolId): string
{
    $col = $alias !== '' ? ($alias . '.school_id') : 'school_id';
    if ($schoolId <= 1) {
        return "($col = 1 OR $col IS NULL OR $col = 0)";
    }
    return "$col = " . (int)$schoolId;
}

function sd_ensure_table(mysqli $db): void
{
    $sql = "CREATE TABLE IF NOT EXISTS drama_proyek (
        id INT AUTO_INCREMENT PRIMARY KEY,
        school_id INT NOT NULL DEFAULT 1,
        user_id INT NOT NULL DEFAULT 0,
        judul VARCHAR(180) NOT NULL DEFAULT 'Drama Tanpa Judul',
        genre VARCHAR(60) NOT NULL DEFAULT 'Pendidikan',
        total_adegan INT NOT NULL DEFAULT 0,
        estimasi_detik INT NOT NULL DEFAULT 0,
        data_json LONGTEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_school_updated (school_id, updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    @mysqli_query($db, $sql);
}

if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    sd_json(['ok' => false, 'error' => 'Koneksi database tidak tersedia.'], 500);
}

sd_ensure_table($koneksi);

$schoolId = function_exists('current_school_id') ? max(1, (int)current_school_id()) : 1;
$userId   = (int)($_SESSION['user_id'] ?? 0);
$schCond  = sd_school_where('', $schoolId);
$action   = strtolower(trim((string)($_REQUEST['action'] ?? 'list')));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sentCsrf = (string)($_POST['csrf_token'] ?? '');
    $realCsrf = (string)($_SESSION['sd_csrf_token'] ?? '');
    if ($sentCsrf === '' || $realCsrf === '' || !hash_equals($realCsrf, $sentCsrf)) {
        sd_json(['ok' => false, 'error' => 'Sesi keamanan habis, silakan muat ulang halaman.'], 403);
    }
}

if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

if ($action === 'list') {
    $rows = [];
    $q = @mysqli_query(
        $koneksi,
        "SELECT id, judul, genre, total_adegan, estimasi_detik, updated_at
         FROM drama_proyek
         WHERE $schCond
         ORDER BY updated_at DESC, id DESC
         LIMIT 60"
    );
    if ($q) {
        while ($r = mysqli_fetch_assoc($q)) {
            $rows[] = [
                'id'             => (int)$r['id'],
                'judul'          => (string)$r['judul'],
                'genre'          => (string)$r['genre'],
                'total_adegan'   => (int)$r['total_adegan'],
                'estimasi_detik' => (int)$r['estimasi_detik'],
                'updated_at'     => (string)$r['updated_at'],
            ];
        }
    }
    sd_json(['ok' => true, 'projects' => $rows]);
}

if ($action === 'load') {
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if ($id <= 0) {
        sd_json(['ok' => false, 'error' => 'ID proyek tidak valid.'], 400);
    }
    $stmt = @mysqli_prepare(
        $koneksi,
        "SELECT id, judul, genre, data_json, updated_at FROM drama_proyek WHERE id = ? AND $schCond LIMIT 1"
    );
    if (!$stmt) {
        sd_json(['ok' => false, 'error' => 'Gagal memuat proyek.'], 500);
    }
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = $res ? mysqli_fetch_assoc($res) : null;
    mysqli_stmt_close($stmt);

    if (!$row) {
        sd_json(['ok' => false, 'error' => 'Proyek drama tidak ditemukan.'], 404);
    }
    $decoded = json_decode((string)$row['data_json'], true);
    if (!is_array($decoded)) {
        sd_json(['ok' => false, 'error' => 'Data proyek rusak.'], 500);
    }
    sd_json([
        'ok'         => true,
        'id'         => (int)$row['id'],
        'judul'      => (string)$row['judul'],
        'genre'      => (string)$row['genre'],
        'updated_at' => (string)$row['updated_at'],
        'project'    => $decoded,
    ]);
}

if ($action === 'save') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sd_json(['ok' => false, 'error' => 'Gunakan POST untuk menyimpan.'], 405);
    }
    $id = (int)($_POST['id'] ?? 0);
    $rawJson = (string)($_POST['data_json'] ?? '');
    if ($rawJson === '' || strlen($rawJson) > 8 * 1024 * 1024) {
        sd_json(['ok' => false, 'error' => 'Ukuran data naskah tidak valid (maks 8 MB).'], 400);
    }
    $parsed = json_decode($rawJson, true);
    if (!is_array($parsed)) {
        sd_json(['ok' => false, 'error' => 'Format JSON proyek tidak valid.'], 400);
    }

    $judul = trim((string)($parsed['title'] ?? $_POST['judul'] ?? 'Drama Sekolah'));
    if ($judul === '') $judul = 'Drama Sekolah';
    if (function_exists('mb_substr')) $judul = mb_substr($judul, 0, 175, 'UTF-8');

    $genre = trim((string)($parsed['genre'] ?? $_POST['genre'] ?? 'Pendidikan'));
    if ($genre === '') $genre = 'Pendidikan';
    if (function_exists('mb_substr')) $genre = mb_substr($genre, 0, 55, 'UTF-8');

    $totalAdegan = 0;
    if (is_array($parsed['chapters'] ?? null)) {
        foreach ($parsed['chapters'] as $chap) {
            if (is_array($chap) && is_array($chap['scenes'] ?? null)) {
                $totalAdegan += count($chap['scenes']);
            }
        }
    } elseif (is_array($parsed['scenes'] ?? null)) {
        $totalAdegan = count($parsed['scenes']);
    }
    $estDetik = max(0, (int)round((float)($_POST['estimasi_detik'] ?? 0)));

    if ($id > 0) {
        $chk = @mysqli_prepare($koneksi, "SELECT id FROM drama_proyek WHERE id = ? AND $schCond LIMIT 1");
        $exists = false;
        if ($chk) {
            mysqli_stmt_bind_param($chk, 'i', $id);
            mysqli_stmt_execute($chk);
            $rChk = mysqli_stmt_get_result($chk);
            $exists = (bool)($rChk && mysqli_fetch_assoc($rChk));
            mysqli_stmt_close($chk);
        }
        if ($exists) {
            $stmt = @mysqli_prepare(
                $koneksi,
                "UPDATE drama_proyek
                 SET judul = ?, genre = ?, total_adegan = ?, estimasi_detik = ?, data_json = ?, user_id = ?
                 WHERE id = ? AND $schCond"
            );
            if (!$stmt) {
                sd_json(['ok' => false, 'error' => 'Gagal memperbarui proyek.'], 500);
            }
            mysqli_stmt_bind_param($stmt, 'ssiisii', $judul, $genre, $totalAdegan, $estDetik, $rawJson, $userId, $id);
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            if (!$ok) {
                sd_json(['ok' => false, 'error' => 'Gagal menyimpan pembaruan ke database.'], 500);
            }
            sd_json(['ok' => true, 'id' => $id, 'judul' => $judul]);
        }
    }

    $stmt = @mysqli_prepare(
        $koneksi,
        "INSERT INTO drama_proyek (school_id, user_id, judul, genre, total_adegan, estimasi_detik, data_json)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        sd_json(['ok' => false, 'error' => 'Gagal membuat proyek baru.'], 500);
    }
    mysqli_stmt_bind_param($stmt, 'iissiis', $schoolId, $userId, $judul, $genre, $totalAdegan, $estDetik, $rawJson);
    $ok = mysqli_stmt_execute($stmt);
    $newId = (int)mysqli_insert_id($koneksi);
    mysqli_stmt_close($stmt);
    if (!$ok || $newId <= 0) {
        sd_json(['ok' => false, 'error' => 'Gagal menyimpan proyek baru.'], 500);
    }
    sd_json(['ok' => true, 'id' => $newId, 'judul' => $judul]);
}

if ($action === 'delete') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sd_json(['ok' => false, 'error' => 'Gunakan POST untuk menghapus.'], 405);
    }
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        sd_json(['ok' => false, 'error' => 'ID proyek tidak valid.'], 400);
    }
    $stmt = @mysqli_prepare($koneksi, "DELETE FROM drama_proyek WHERE id = ? AND $schCond LIMIT 1");
    if (!$stmt) {
        sd_json(['ok' => false, 'error' => 'Gagal menghapus proyek.'], 500);
    }
    mysqli_stmt_bind_param($stmt, 'i', $id);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    sd_json(['ok' => true]);
}

if ($action === 'cast_people') {
    $students = [];
    $teachers = [];
    try {
        $schS = sd_school_where('s', $schoolId);
        $qS = @mysqli_query(
            $koneksi,
            "SELECT s.id_siswa, s.nama_siswa, COALESCE(k.nama_kelas, '') AS nama_kelas
             FROM siswa s
             LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
             WHERE $schS AND COALESCE(s.status_siswa, 'Aktif') = 'Aktif'
             ORDER BY k.tingkat ASC, k.nama_kelas ASC, s.nama_siswa ASC
             LIMIT 300"
        );
        if ($qS) {
            while ($r = mysqli_fetch_assoc($qS)) {
                $students[] = [
                    'nama'  => trim((string)$r['nama_siswa']),
                    'kelas' => trim((string)$r['nama_kelas']),
                ];
            }
        }
    } catch (Throwable $e) {
        $students = [];
    }
    try {
        $schG = sd_school_where('', $schoolId);
        $qG = @mysqli_query(
            $koneksi,
            "SELECT nama FROM guru
             WHERE $schG AND COALESCE(status, 'Aktif') = 'Aktif'
             ORDER BY nama ASC
             LIMIT 120"
        );
        if ($qG) {
            while ($r = mysqli_fetch_assoc($qG)) {
                $nm = trim((string)($r['nama'] ?? ''));
                if ($nm !== '') $teachers[] = $nm;
            }
        }
    } catch (Throwable $e) {
        $teachers = [];
    }
    sd_json(['ok' => true, 'students' => $students, 'teachers' => $teachers]);
}

sd_json(['ok' => false, 'error' => 'Aksi tidak dikenali.'], 400);
