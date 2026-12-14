<?php
/**
 * Helper bersama modul Pengguna Aplikasi (Pemisahan Guru/Siswa/Admin & Export Download Akun).
 */

if (!function_exists('pengguna_h')) {
    function pengguna_h($v): string
    {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('pengguna_school_where')) {
    function pengguna_school_where(string $alias, int $school_id): string
    {
        $col = $alias !== '' ? ($alias . '.school_id') : 'school_id';
        if ($school_id <= 1) {
            return "($col = 1 OR $col IS NULL OR $col = 0)";
        }
        return "$col = " . (int)$school_id;
    }
}

if (!function_exists('pengguna_ensure_users_schema')) {
    function pengguna_ensure_users_schema(mysqli $koneksi): void
    {
        try {
            $cols = [];
            $qcols = @mysqli_query($koneksi, "SHOW COLUMNS FROM users");
            if ($qcols) {
                while ($c = mysqli_fetch_assoc($qcols)) {
                    $cols[$c['Field']] = true;
                }
            }
            if (!isset($cols['id_siswa'])) {
                @mysqli_query($koneksi, "ALTER TABLE users ADD COLUMN id_siswa INT UNSIGNED NULL AFTER id_guru");
            }
            if (isset($cols['role'])) {
                $qr = @mysqli_query($koneksi, "SHOW COLUMNS FROM users LIKE 'role'");
                $rc = $qr ? mysqli_fetch_assoc($qr) : null;
                if ($rc && stripos((string)($rc['Type'] ?? ''), "'Siswa'") === false) {
                    @mysqli_query($koneksi, "ALTER TABLE users MODIFY COLUMN role ENUM('Admin','Operator','Guru','Siswa') NOT NULL DEFAULT 'Guru'");
                }
            }
        } catch (Throwable $e) {
            error_log('[pengguna ensure_users_schema] ' . $e->getMessage());
        }
    }
}

if (!function_exists('pengguna_format_kelas_label')) {
    function pengguna_format_kelas_label(?string $namaKelas): string
    {
        $raw = trim((string)($namaKelas ?? ''));
        if ($raw === '') return '-';
        if (function_exists('sicibu_format_kelas')) {
            return sicibu_format_kelas($raw);
        }
        return $raw;
    }
}

if (!function_exists('pengguna_default_password_note')) {
    function pengguna_default_password_note(string $role): string
    {
        if ($role === 'Guru') return 'guru123456 (jika belum diubah)';
        if ($role === 'Siswa') return 'siswa123456 (jika belum diubah)';
        return 'Password khusus Admin/Operator';
    }
}

if (!function_exists('pengguna_load_accounts')) {
    function pengguna_load_accounts(mysqli $koneksi, int $school_id): array
    {
        $sch_u = pengguna_school_where('u', $school_id);
        $sch_k = pengguna_school_where('', $school_id);

        $all = [];
        $guru = [];
        $siswa = [];
        $staff = [];
        $kelas = [];
        $kelas_counts = [];

        try {
            $qk = @mysqli_query($koneksi, "SELECT id_kelas, nama_kelas, tingkat FROM kelas WHERE status='Aktif' AND $sch_k ORDER BY tingkat ASC, nama_kelas ASC");
            if ($qk) {
                while ($rk = mysqli_fetch_assoc($qk)) {
                    $idk = (int)$rk['id_kelas'];
                    $rk['id_kelas'] = $idk;
                    $rk['tingkat'] = (int)$rk['tingkat'];
                    $rk['label'] = pengguna_format_kelas_label((string)($rk['nama_kelas'] ?? ''));
                    $kelas[$idk] = $rk;
                    $kelas_counts[$idk] = 0;
                }
            }
        } catch (Throwable $e) {
            error_log('[pengguna load_accounts kelas] ' . $e->getMessage());
        }

        try {
            $sql = "SELECT u.*,
                           g.nama AS nama_guru, g.nip AS guru_nip, g.jabatan AS guru_jabatan,
                           s.nama_siswa, s.nis AS siswa_nis, s.nisn AS siswa_nisn, s.id_kelas AS siswa_id_kelas,
                           k.nama_kelas AS siswa_kelas, k.tingkat AS siswa_tingkat
                    FROM users u
                    LEFT JOIN guru g ON g.id_guru = u.id_guru
                    LEFT JOIN siswa s ON s.id_siswa = u.id_siswa
                    LEFT JOIN kelas k ON k.id_kelas = s.id_kelas
                    WHERE $sch_u
                    ORDER BY FIELD(u.role, 'Admin', 'Operator', 'Guru', 'Siswa'), k.tingkat ASC, k.nama_kelas ASC, u.nama ASC";
            $qu = @mysqli_query($koneksi, $sql);
            if ($qu) {
                while ($r = mysqli_fetch_assoc($qu)) {
                    $role = (string)($r['role'] ?? 'Guru');
                    $idk_s = (int)($r['siswa_id_kelas'] ?? 0);
                    $r['siswa_id_kelas'] = $idk_s;
                    $r['kelas_label'] = pengguna_format_kelas_label((string)($r['siswa_kelas'] ?? ''));
                    $r['password_hint'] = pengguna_default_password_note($role);

                    if ($role === 'Guru') {
                        $r['role_group'] = 'guru';
                        $guru[] = $r;
                    } elseif ($role === 'Siswa') {
                        $r['role_group'] = 'siswa';
                        $siswa[] = $r;
                        if ($idk_s > 0) {
                            $kelas_counts[$idk_s] = ($kelas_counts[$idk_s] ?? 0) + 1;
                        }
                    } else {
                        $r['role_group'] = 'staff';
                        $staff[] = $r;
                    }
                    $all[] = $r;
                }
            }
        } catch (Throwable $e) {
            error_log('[pengguna load_accounts users] ' . $e->getMessage());
        }

        foreach ($kelas as $idk => &$kItem) {
            $kItem['akun_count'] = (int)($kelas_counts[$idk] ?? 0);
        }
        unset($kItem);

        return [
            'all'   => $all,
            'guru'  => $guru,
            'siswa' => $siswa,
            'staff' => $staff,
            'kelas' => array_values($kelas),
        ];
    }
}

if (!function_exists('pengguna_build_export_dataset')) {
    function pengguna_build_export_dataset(array $bundle, string $type, int $id_kelas = 0): array
    {
        $type = in_array($type, ['guru', 'siswa', 'staff', 'all'], true) ? $type : 'guru';
        $headers = [];
        $rows = [];
        $slugKelas = '';
        $title = 'Daftar Akun Pengguna';

        if ($type === 'guru') {
            $title = 'Daftar Akun Guru SICIBU';
            $headers = ['No', 'Username', 'Nama Guru', 'NIP', 'Jabatan', 'Role', 'Status', 'Password Default'];
            foreach ($bundle['guru'] as $i => $u) {
                $rows[] = [
                    $i + 1,
                    (string)($u['username'] ?? ''),
                    (string)($u['nama_guru'] ?: ($u['nama'] ?? '')),
                    (string)(($u['guru_nip'] ?? '') !== '' ? $u['guru_nip'] : '-'),
                    (string)(($u['guru_jabatan'] ?? '') !== '' ? $u['guru_jabatan'] : '-'),
                    (string)($u['role'] ?? 'Guru'),
                    (string)($u['status'] ?? 'Aktif'),
                    (string)($u['password_hint'] ?? 'guru123456 (jika belum diubah)'),
                ];
            }
            $filename = 'Akun_Guru_SICIBU_' . date('Ymd');
        } elseif ($type === 'siswa') {
            $title = 'Daftar Akun Siswa SICIBU';
            if ($id_kelas > 0) {
                foreach ($bundle['kelas'] as $k) {
                    if ((int)$k['id_kelas'] === $id_kelas) {
                        $title .= ' - ' . $k['label'];
                        $slugKelas = '_' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $k['label']);
                        break;
                    }
                }
            }
            $headers = ['No', 'Username', 'Nama Siswa', 'Kelas', 'NIS', 'NISN', 'Status', 'Password Default'];
            $no = 0;
            foreach ($bundle['siswa'] as $u) {
                if ($id_kelas > 0 && (int)($u['siswa_id_kelas'] ?? 0) !== $id_kelas) {
                    continue;
                }
                $no++;
                $rows[] = [
                    $no,
                    (string)($u['username'] ?? ''),
                    (string)($u['nama_siswa'] ?: ($u['nama'] ?? '')),
                    (string)($u['kelas_label'] ?? '-'),
                    (string)(($u['siswa_nis'] ?? '') !== '' ? $u['siswa_nis'] : '-'),
                    (string)(($u['siswa_nisn'] ?? '') !== '' ? $u['siswa_nisn'] : '-'),
                    (string)($u['status'] ?? 'Aktif'),
                    (string)($u['password_hint'] ?? 'siswa123456 (jika belum diubah)'),
                ];
            }
            $filename = 'Akun_Siswa_SICIBU' . $slugKelas . '_' . date('Ymd');
        } elseif ($type === 'staff') {
            $title = 'Daftar Akun Admin & Operator SICIBU';
            $headers = ['No', 'Username', 'Nama Pengguna', 'Role', 'Status', 'Keterangan Password'];
            foreach ($bundle['staff'] as $i => $u) {
                $rows[] = [
                    $i + 1,
                    (string)($u['username'] ?? ''),
                    (string)($u['nama'] ?? ''),
                    (string)($u['role'] ?? ''),
                    (string)($u['status'] ?? 'Aktif'),
                    (string)($u['password_hint'] ?? 'Password khusus Admin/Operator'),
                ];
            }
            $filename = 'Akun_Admin_Operator_SICIBU_' . date('Ymd');
        } else {
            $title = 'Daftar Semua Akun SICIBU';
            $headers = ['No', 'Role', 'Username', 'Nama Pengguna', 'Kelas / NIP', 'NIS / Jabatan', 'Status', 'Keterangan Password'];
            foreach ($bundle['all'] as $i => $u) {
                $r = (string)($u['role'] ?? '');
                $colA = $r === 'Siswa'
                    ? (string)($u['kelas_label'] ?? '-')
                    : ($r === 'Guru' ? ((string)(($u['guru_nip'] ?? '') !== '' ? $u['guru_nip'] : '-')) : '-');
                $colB = $r === 'Siswa'
                    ? ((string)(($u['siswa_nis'] ?? '') !== '' ? $u['siswa_nis'] : '-'))
                    : ($r === 'Guru' ? ((string)(($u['guru_jabatan'] ?? '') !== '' ? $u['guru_jabatan'] : '-')) : '-');
                $rows[] = [
                    $i + 1,
                    $r,
                    (string)($u['username'] ?? ''),
                    (string)($u['nama'] ?? ''),
                    $colA,
                    $colB,
                    (string)($u['status'] ?? 'Aktif'),
                    (string)($u['password_hint'] ?? ''),
                ];
            }
            $filename = 'Semua_Akun_SICIBU_' . date('Ymd');
        }

        return [
            'type'     => $type,
            'title'    => $title,
            'filename' => $filename,
            'headers'  => $headers,
            'rows'     => $rows,
        ];
    }
}

if (!function_exists('pengguna_csv_safe_cell')) {
    function pengguna_csv_safe_cell($val): string
    {
        $s = (string)($val ?? '');
        if ($s !== '' && $s !== '-' && preg_match('/^[=+\-@\t\r]/', $s)) {
            return "'" . $s;
        }
        return $s;
    }
}

if (!function_exists('pengguna_stream_csv')) {
    function pengguna_stream_csv(array $bundle, string $type, int $id_kelas = 0): void
    {
        $ds = pengguna_build_export_dataset($bundle, $type, $id_kelas);
        $fname = $ds['filename'] . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $fname . '"');
        header('X-Content-Type-Options: nosniff');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $ds['headers']);
        foreach ($ds['rows'] as $row) {
            fputcsv($out, array_map('pengguna_csv_safe_cell', $row));
        }
        fclose($out);
        exit;
    }
}
