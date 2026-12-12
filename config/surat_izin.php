<?php
/* Helper bersama untuk fitur Surat Izin/Sakit Siswa.
   Dipakai oleh Portal Siswa (pengajuan) dan halaman Admin/Guru (persetujuan). */

if (!function_exists('surat_izin_bootstrap')) {
    function surat_izin_bootstrap($koneksi) {
        try {
            @mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS surat_izin (
                id_surat INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT NOT NULL DEFAULT 1,
                id_siswa INT UNSIGNED NOT NULL,
                tanggal_izin DATE NOT NULL,
                jenis ENUM('Sakit','Izin') NOT NULL DEFAULT 'Sakit',
                keterangan VARCHAR(255) NULL,
                file_surat VARCHAR(255) NULL,
                status ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu',
                catatan_admin VARCHAR(255) NULL,
                diproses_oleh VARCHAR(150) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_surat_siswa (id_siswa),
                KEY idx_surat_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (Throwable $e) {
            try {
                @mysqli_query($koneksi, "CREATE TABLE IF NOT EXISTS surat_izin (
                    id_surat INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    id_siswa INT NOT NULL,
                    tanggal_izin DATE NOT NULL,
                    jenis ENUM('Sakit','Izin') NOT NULL DEFAULT 'Sakit',
                    keterangan VARCHAR(255) NULL,
                    file_surat VARCHAR(255) NULL,
                    status ENUM('Menunggu','Disetujui','Ditolak') NOT NULL DEFAULT 'Menunggu',
                    catatan_admin VARCHAR(255) NULL,
                    diproses_oleh VARCHAR(150) NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    KEY idx_surat_siswa (id_siswa),
                    KEY idx_surat_status (status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            } catch (Throwable $ignored) {
            }
        }
    }
}

/**
 * Terapkan surat izin/sakit yang disetujui ke tabel absensi_siswa pada tanggal terkait.
 * Memakai kelas siswa saat ini & tahun ajaran aktif. Aman dipanggil berkali-kali
 * (memakai ON DUPLICATE KEY UPDATE sesuai unique key id_siswa+tanggal+id_tahun_ajaran).
 */
if (!function_exists('surat_izin_terapkan_ke_absensi')) {
    function surat_izin_terapkan_ke_absensi($koneksi, $id_siswa, $tanggal, $jenis, $keterangan) {
        try {
            $has_sch_s = false;
            $qs = @mysqli_query($koneksi, "SHOW COLUMNS FROM siswa LIKE 'school_id'");
            if ($qs && mysqli_num_rows($qs) > 0) $has_sch_s = true;

            $sql_s = $has_sch_s
                ? "SELECT id_kelas, COALESCE(school_id, 1) AS school_id FROM siswa WHERE id_siswa = ? LIMIT 1"
                : "SELECT id_kelas, 1 AS school_id FROM siswa WHERE id_siswa = ? LIMIT 1";
            $q = @mysqli_prepare($koneksi, $sql_s);
            if (!$q) { return false; }
            mysqli_stmt_bind_param($q, 'i', $id_siswa);
            mysqli_stmt_execute($q);
            $res = mysqli_stmt_get_result($q);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($q);

            $id_kelas = $row ? (int)$row['id_kelas'] : 0;
            $sid_sch = $row ? max(1, (int)$row['school_id']) : 1;
            if ($id_kelas <= 0) { return false; }

            $qt = @mysqli_query($koneksi, "SELECT id_tahun_ajaran FROM tahun_ajaran ORDER BY aktif DESC, id_tahun_ajaran DESC LIMIT 1");
            $ta = $qt ? mysqli_fetch_assoc($qt) : null;
            $id_tahun_ajaran = $ta ? (int)$ta['id_tahun_ajaran'] : 0;
            if ($id_tahun_ajaran <= 0) { return false; }

            $has_sch_a = false;
            $qa = @mysqli_query($koneksi, "SHOW COLUMNS FROM absensi_siswa LIKE 'school_id'");
            if ($qa && mysqli_num_rows($qa) > 0) $has_sch_a = true;

            if ($has_sch_a) {
                $stmt = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO absensi_siswa (school_id, id_siswa, id_kelas, id_tahun_ajaran, tanggal, status, keterangan)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE status = VALUES(status), keterangan = VALUES(keterangan)"
                );
                if (!$stmt) { return false; }
                mysqli_stmt_bind_param($stmt, 'iiiisss', $sid_sch, $id_siswa, $id_kelas, $id_tahun_ajaran, $tanggal, $jenis, $keterangan);
            } else {
                $stmt = @mysqli_prepare(
                    $koneksi,
                    "INSERT INTO absensi_siswa (id_siswa, id_kelas, id_tahun_ajaran, tanggal, status, keterangan)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE status = VALUES(status), keterangan = VALUES(keterangan)"
                );
                if (!$stmt) { return false; }
                mysqli_stmt_bind_param($stmt, 'iiisss', $id_siswa, $id_kelas, $id_tahun_ajaran, $tanggal, $jenis, $keterangan);
            }
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            return $ok;
        } catch (Throwable $e) {
            return false;
        }
    }
}
