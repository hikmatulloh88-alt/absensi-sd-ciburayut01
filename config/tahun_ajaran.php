<?php
/** Konteks Tahun Ajaran global aplikasi. */
if (session_status() === PHP_SESSION_NONE) { session_start(); }

if (!function_exists('ta_daftar')) {
    function ta_daftar(mysqli $db): array {
        $rows = [];
        try {
            $q = @mysqli_query($db, "SELECT id_tahun_ajaran,tahun_ajaran,semester,aktif FROM tahun_ajaran ORDER BY tahun_ajaran DESC, FIELD(semester,'Gasal','Genap') DESC, id_tahun_ajaran DESC");
            if ($q) while ($r = mysqli_fetch_assoc($q)) $rows[] = $r;
        } catch (Throwable $e) {
        }
        return $rows;
    }
}

if (!function_exists('ta_aktif')) {
    function ta_aktif(mysqli $db): ?array {
        try {
            $id = (int)($_SESSION['id_tahun_ajaran'] ?? 0);
            if ($id > 0) {
                $st = @mysqli_prepare($db, "SELECT id_tahun_ajaran,tahun_ajaran,semester,aktif FROM tahun_ajaran WHERE id_tahun_ajaran=? LIMIT 1");
                if ($st) {
                    mysqli_stmt_bind_param($st, 'i', $id);
                    mysqli_stmt_execute($st);
                    $res = mysqli_stmt_get_result($st);
                    $r = $res ? mysqli_fetch_assoc($res) : null;
                    mysqli_stmt_close($st);
                    if ($r) return $r;
                }
            }
            $q = @mysqli_query($db, "SELECT id_tahun_ajaran,tahun_ajaran,semester,aktif FROM tahun_ajaran WHERE aktif=1 ORDER BY id_tahun_ajaran DESC LIMIT 1");
            if ($q && ($r = mysqli_fetch_assoc($q))) {
                $_SESSION['id_tahun_ajaran'] = (int)$r['id_tahun_ajaran'];
                return $r;
            }
        } catch (Throwable $e) {
        }
        return null;
    }
}

if (!function_exists('ta_pilih')) {
    function ta_pilih(mysqli $db, int $id): bool {
        if ($id <= 0) return false;
        try {
            $st = @mysqli_prepare($db, "SELECT id_tahun_ajaran FROM tahun_ajaran WHERE id_tahun_ajaran=? LIMIT 1");
            if (!$st) return false;
            mysqli_stmt_bind_param($st, 'i', $id);
            mysqli_stmt_execute($st);
            $res = mysqli_stmt_get_result($st);
            $found = $res && mysqli_fetch_assoc($res);
            mysqli_stmt_close($st);
            if (!$found) return false;

            mysqli_begin_transaction($db);
            if (!mysqli_query($db, "UPDATE tahun_ajaran SET aktif=0")) throw new Exception('reset gagal');
            $up = mysqli_prepare($db, "UPDATE tahun_ajaran SET aktif=1 WHERE id_tahun_ajaran=?");
            if (!$up) throw new Exception('update gagal');
            mysqli_stmt_bind_param($up, 'i', $id);
            if (!mysqli_stmt_execute($up)) {
                mysqli_stmt_close($up);
                throw new Exception('update gagal');
            }
            mysqli_stmt_close($up);
            mysqli_commit($db);
            $_SESSION['id_tahun_ajaran'] = $id;
            return true;
        } catch (Throwable $e) {
            try { mysqli_rollback($db); } catch (Throwable $ignored) {}
            return false;
        }
    }
}

if (!function_exists('ta_label')) {
    function ta_label(mysqli $db): string {
        $r = ta_aktif($db);
        return $r ? ($r['tahun_ajaran'] . ' • ' . $r['semester']) : 'Tahun Ajaran belum diset';
    }
}
