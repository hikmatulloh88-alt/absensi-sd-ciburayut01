<?php
/**
 * Helper Tampilan Global SICIBU (SDN Ciburayut 01)
 * Normalisasi format nama/gelar dan penulisan nama kelas secara konsisten.
 */

if (!function_exists('sicibu_format_nama_gelar')) {
    function sicibu_format_nama_gelar(?string $nama): string
    {
        $s = trim((string)($nama ?? ''));
        if ($s === '') return '';
        $s = preg_replace('/\s+/', ' ', $s);
        $s = preg_replace('/\s*,\s*/', ', ', $s);
        $s = preg_replace('/\s*;\s*/', '; ', $s);
        return trim($s);
    }
}

if (!function_exists('sicibu_format_kelas')) {
    function sicibu_format_kelas(?string $kelas): string
    {
        $s = trim((string)($kelas ?? ''));
        if ($s === '') return '-';
        $s = preg_replace('/\s+/', ' ', $s);
        /* Hapus prefix "kelas" yang berulang (mis. "Kelas kelas 1 a") */
        $s = preg_replace('/^(?:kelas\s+)+/i', '', $s);
        $s = trim($s);
        if ($s === '') return '-';

        /* Kapitalisasi token huruf tunggal/suffix kelas (mis. "1 a" -> "1 A", "1a" -> "1A") */
        $parts = explode(' ', $s);
        foreach ($parts as &$p) {
            if (preg_match('/^[0-9]+[a-zA-Z]+$/', $p)) {
                $p = strtoupper($p);
            } elseif (preg_match('/^[a-zA-Z]{1,3}$/', $p)) {
                $p = strtoupper($p);
            } else {
                $p = ucfirst($p);
            }
        }
        unset($p);

        return 'Kelas ' . implode(' ', $parts);
    }
}
