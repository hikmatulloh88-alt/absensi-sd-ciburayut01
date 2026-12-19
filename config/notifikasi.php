<?php
if (session_status() === PHP_SESSION_NONE) session_start();

if (!function_exists('app_notifikasi_init')) {
    function app_notifikasi_init(mysqli $db): void {
        static $done = false;
        if ($done) return;
        $done = true;
        $sig = 'notif_v1';
        if (function_exists('app_schema_needs_migration') && !app_schema_needs_migration($db, 'app_notifikasi_schema', $sig)) {
            return;
        }
        try {
            @mysqli_query($db, "CREATE TABLE IF NOT EXISTS app_notifikasi (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NOT NULL DEFAULT 1,
                id_siswa INT UNSIGNED NULL,
                id_guru INT UNSIGNED NULL,
                jenis VARCHAR(40) NOT NULL DEFAULT 'ABSENSI',
                judul VARCHAR(255) NOT NULL,
                pesan TEXT NOT NULL,
                status_baca TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_notif_baca (status_baca,created_at),
                KEY idx_notif_siswa (id_siswa,created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $colSch = @mysqli_query($db, "SHOW COLUMNS FROM app_notifikasi LIKE 'school_id'");
            if (!$colSch || mysqli_num_rows($colSch) === 0) {
                @mysqli_query($db, "ALTER TABLE app_notifikasi ADD COLUMN school_id INT UNSIGNED NOT NULL DEFAULT 1 AFTER id");
            }
            $colGuru = @mysqli_query($db, "SHOW COLUMNS FROM app_notifikasi LIKE 'id_guru'");
            if (!$colGuru || mysqli_num_rows($colGuru) === 0) {
                @mysqli_query($db, "ALTER TABLE app_notifikasi ADD COLUMN id_guru INT UNSIGNED NULL AFTER id_siswa");
            }
            if (function_exists('app_schema_meta_set')) {
                app_schema_meta_set($db, 'app_notifikasi_schema', $sig);
            }
        } catch (Throwable $e) {
            error_log('[app_notifikasi_init] ' . $e->getMessage());
        }
    }
}

if (!function_exists('app_notifikasi_absensi_guru')) {
    function app_notifikasi_absensi_guru(mysqli $db, int $id_guru, string $nama, string $jam, string $metode = 'Wajah'): void {
        app_notifikasi_init($db);
        try {
            $judul = '🔔 ' . $nama . ' hadir';
            $pesan = 'Guru/Karyawan • ' . $jam . ' • Metode: ' . $metode;
            $sid_sch = function_exists('current_school_id') ? current_school_id() : 1;
            $st = @mysqli_prepare($db, "INSERT INTO app_notifikasi(school_id,id_guru,jenis,judul,pesan) VALUES(?,?,'ABSENSI_GURU',?,?)");
            if ($st) {
                mysqli_stmt_bind_param($st, 'iiss', $sid_sch, $id_guru, $judul, $pesan);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
            error_log('[app_notifikasi_absensi_guru] ' . $e->getMessage());
        }
    }
}

if (!function_exists('app_notifikasi_absensi_siswa')) {
    function app_notifikasi_absensi_siswa(mysqli $db, int $id_siswa, string $nama, string $kelas, string $jam, string $metode, string $wa_status = ''): void {
        app_notifikasi_init($db);
        try {
            $judul = '🔔 ' . $nama . ' hadir';
            $wa = $wa_status !== '' ? ' • WA Orang Tua: ' . $wa_status : '';
            $pesan = 'Kelas ' . $kelas . ' • ' . $jam . $wa . ' • Metode: ' . $metode;
            $sid_sch = function_exists('current_school_id') ? current_school_id() : 1;
            $st = @mysqli_prepare($db, "INSERT INTO app_notifikasi(school_id,id_siswa,jenis,judul,pesan) VALUES(?,?,'ABSENSI',?,?)");
            if ($st) {
                mysqli_stmt_bind_param($st, 'iiss', $sid_sch, $id_siswa, $judul, $pesan);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
            error_log('[app_notifikasi_absensi_siswa] ' . $e->getMessage());
        }
    }
}

if (!function_exists('app_notifikasi_baca')) {
    function app_notifikasi_baca(mysqli $db, int $id): void {
        app_notifikasi_init($db);
        try {
            $sid_sch = function_exists('current_school_id') ? current_school_id() : 1;
            $st = @mysqli_prepare($db, "UPDATE app_notifikasi SET status_baca=1 WHERE id=? AND school_id=?");
            if ($st) {
                mysqli_stmt_bind_param($st, 'ii', $id, $sid_sch);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);
            }
        } catch (Throwable $e) {
            error_log('[app_notifikasi_baca] ' . $e->getMessage());
        }
    }
}
