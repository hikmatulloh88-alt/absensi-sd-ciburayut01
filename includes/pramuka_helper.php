<?php
/**
 * Helper golongan Pramuka SD (Pra Siaga, Siaga, Penggalang) & deskripsi ekstrakurikuler.
 * Dipakai bersama oleh modul e-Rapor, Ekstrakurikuler, Buku Induk, dan Dashboard utama.
 */

if (!function_exists('erapor_normalize_eskul_name')) {
    /** Rapikan kapitalisasi nama ekstrakurikuler (khususnya memastikan "pramuka" -> "Pramuka"). */
    function erapor_normalize_eskul_name(string $nama): string
    {
        $clean = trim((string)preg_replace('/\s+/', ' ', $nama));
        if ($clean === '') return '';
        $low = mb_strtolower($clean, 'UTF-8');
        $canon = [
            'pramuka'   => 'Pramuka',
            'silat'     => 'Silat',
            'drumband'  => 'Drumband',
            'kaligrafi' => 'Kaligrafi',
            'paskibra'  => 'Paskibra',
            'pmr'       => 'PMR',
            'futsal'    => 'Futsal',
            'marawis'   => 'Marawis',
            'hadroh'    => 'Hadroh',
            'tari'      => 'Tari',
            'btq'       => 'BTQ',
            'bta'       => 'BTA',
        ];
        if (isset($canon[$low])) {
            return $canon[$low];
        }
        if ($clean === $low) {
            return mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
        }
        return (string)preg_replace('/\bpramuka\b/iu', 'Pramuka', $clean);
    }
}

if (!function_exists('erapor_pramuka_templates')) {
    /** Template deskripsi Pramuka per golongan umur (Pra Siaga, Siaga, Penggalang). */
    function erapor_pramuka_templates(): array
    {
        return [
            'Pra Siaga' => [
                'Sangat Baik' => 'Ananda mengikuti kegiatan Pramuka Pra Siaga dengan sangat baik. Sangat antusias dan mandiri dalam mengikuti pengenalan kepramukaan, baris-berbaris sederhana, bernyanyi, serta permainan edukatif bersama teman dengan tertib.',
                'Baik'        => 'Ananda mengikuti kegiatan Pramuka Pra Siaga dengan baik. Mampu mengikuti pengenalan dasar kepramukaan, pembiasaan hidup rapi, serta mengikuti arahan pembina dengan tertib dalam kegiatan bermain sambil belajar.',
                'Cukup'       => 'Ananda cukup aktif mengikuti kegiatan Pramuka Pra Siaga, masih perlu bimbingan untuk meningkatkan keberanian, fokus, dan ketertiban saat mengikuti arahan pembina dan kegiatan kelompok.',
            ],
            'Siaga' => [
                'Sangat Baik' => 'Ananda mengikuti kegiatan Pramuka Siaga dengan sangat baik. Mampu memahami dan mengamalkan nilai-nilai Dwisatya dan Dwidarma dalam keseharian, serta sangat aktif, disiplin, dan cekatan dalam kegiatan baris-berbaris maupun kerja sama barung.',
                'Baik'        => 'Ananda mengikuti kegiatan Pramuka Siaga dengan baik. Sudah mampu memahami dasar-dasar Dwisatya dan Dwidarma, serta mampu mengikuti instruksi pembina dengan tertib dalam kegiatan baris-berbaris maupun permainan kelompok.',
                'Cukup'       => 'Ananda cukup aktif mengikuti kegiatan Pramuka Siaga dan mulai mengenal dasar-dasar Dwisatya dan Dwidarma, namun perlu meningkatkan kehadiran, ketertiban, serta kerja sama dalam kegiatan baris-berbaris dan permainan kelompok.',
            ],
            'Penggalang' => [
                'Sangat Baik' => 'Ananda mengikuti kegiatan Pramuka Penggalang dengan sangat baik. Mampu menghayati dan mengamalkan nilai Trisatya dan Dasadarma, terampil dalam baris-berbaris, tali-temali, serta menunjukkan jiwa kepemimpinan dan kerja sama regu yang sangat baik.',
                'Baik'        => 'Ananda mengikuti kegiatan Pramuka Penggalang dengan baik. Sudah mampu memahami dasar-dasar Trisatya dan Dasadarma, serta aktif dan tertib dalam latihan baris-berbaris, keterampilan kepramukaan, dan kerja sama regu.',
                'Cukup'       => 'Ananda cukup aktif mengikuti kegiatan Pramuka Penggalang dan mulai memahami dasar-dasar Trisatya dan Dasadarma, namun perlu meningkatkan kedisiplinan latihan, kemandirian, serta kekompakan dalam kegiatan regu.',
            ],
        ];
    }
}

if (!function_exists('erapor_pramuka_tingkat')) {
    /**
     * Deteksi golongan Pramuka SD berdasarkan umur (tanggal_lahir vs tanggal acuan):
     * - Pra Siaga  : umur < 7 tahun
     * - Siaga      : umur 7 s.d. 10 tahun
     * - Penggalang : umur >= 11 tahun
     * Fallback bila tanggal_lahir kosong/tidak valid: kelas 5-6 -> Penggalang, lainnya Siaga.
     */
    function erapor_pramuka_tingkat(?string $tglLahir, int $tingkatKelas = 0, ?string $refDate = null): array
    {
        $raw = trim((string)($tglLahir ?? ''));
        $refRaw = trim((string)($refDate ?? ''));
        $umur = null;
        if ($raw !== '' && $raw !== '0000-00-00') {
            try {
                $dob = new DateTimeImmutable($raw);
                $ref = ($refRaw !== '' && $refRaw !== '0000-00-00') ? new DateTimeImmutable($refRaw) : new DateTimeImmutable('today');
                if ($dob <= $ref) {
                    $age = (int)$dob->diff($ref)->y;
                    if ($age >= 0 && $age <= 30) {
                        $umur = $age;
                    }
                }
            } catch (Throwable $ignored) {}
        }

        if ($umur !== null) {
            if ($umur < 7) {
                return ['tingkat' => 'Pra Siaga', 'umur' => $umur, 'sumber' => 'umur'];
            }
            if ($umur <= 10) {
                return ['tingkat' => 'Siaga', 'umur' => $umur, 'sumber' => 'umur'];
            }
            return ['tingkat' => 'Penggalang', 'umur' => $umur, 'sumber' => 'umur'];
        }

        return [
            'tingkat' => ($tingkatKelas >= 5) ? 'Penggalang' : 'Siaga',
            'umur'    => null,
            'sumber'  => 'kelas',
        ];
    }
}

if (!function_exists('erapor_is_generic_eskul_desc')) {
    /** Deteksi apakah deskripsi ekskul masih memakai kalimat bawaan lama yang generik (belum disesuaikan per tingkatan). */
    function erapor_is_generic_eskul_desc(string $desc, string $namaEskul = 'Pramuka'): bool
    {
        $norm = mb_strtolower(trim((string)preg_replace('/\s+/', ' ', $desc)), 'UTF-8');
        if ($norm === '') return true;
        $names = ['ekstrakurikuler'];
        $nm = mb_strtolower(trim($namaEskul), 'UTF-8');
        if ($nm !== '') $names[] = $nm;
        if (!in_array('pramuka', $names, true)) $names[] = 'pramuka';

        $patterns = [
            'aktif mengikuti latihan dan menunjukkan penguasaan keterampilan yang baik dalam kegiatan ekstrakurikuler.',
        ];
        foreach ($names as $n) {
            if ($n === 'ekstrakurikuler') continue;
            $patterns[] = "sangat aktif, disiplin, dan menunjukkan penguasaan keterampilan yang sangat baik dalam kegiatan ekstrakurikuler {$n}.";
            $patterns[] = "cukup aktif mengikuti kegiatan ekstrakurikuler {$n}, perlu meningkatkan kehadiran dan kedisiplinan latihan.";
            $patterns[] = "aktif mengikuti latihan dan menunjukkan penguasaan keterampilan yang baik dalam kegiatan ekstrakurikuler {$n}.";
        }
        $patterns[] = 'sangat aktif, disiplin, dan menunjukkan penguasaan keterampilan yang sangat baik dalam kegiatan ekstrakurikuler.';
        $patterns[] = 'cukup aktif mengikuti kegiatan ekstrakurikuler, perlu meningkatkan kehadiran dan kedisiplinan latihan.';

        return in_array($norm, $patterns, true);
    }
}

if (!function_exists('erapor_is_verbatim_pramuka_template')) {
    /** Cek apakah teks persis salah satu template bawaan Pra Siaga / Siaga / Penggalang (belum diedit manual). */
    function erapor_is_verbatim_pramuka_template(string $desc): bool
    {
        $norm = mb_strtolower(trim((string)preg_replace('/\s+/', ' ', $desc)), 'UTF-8');
        if ($norm === '') return false;
        foreach (erapor_pramuka_templates() as $preds) {
            foreach ($preds as $txt) {
                $tNorm = mb_strtolower(trim((string)preg_replace('/\s+/', ' ', $txt)), 'UTF-8');
                if ($norm === $tNorm) return true;
            }
        }
        return false;
    }
}

if (!function_exists('erapor_resolve_eskul_desc')) {
    /**
     * Kembalikan deskripsi eskul yang tepat:
     * - Untuk Pramuka, teks kosong / kalimat generik lama / template otomatis lama
     *   disesuaikan otomatis ke golongan umur (Pra Siaga / Siaga / Penggalang) & predikatnya.
     * - Deskripsi yang sudah diedit manual oleh guru tetap dipertahankan.
     */
    function erapor_resolve_eskul_desc(?string $storedKet, string $predikat, string $namaEskul, ?string $tglLahir = null, int $tingkatKelas = 0, ?string $refDate = null): string
    {
        $raw = trim((string)($storedKet ?? ''));
        $nm  = erapor_normalize_eskul_name($namaEskul) ?: 'ekstrakurikuler';
        if (stripos($nm, 'pramuka') !== false) {
            if ($raw === '' || erapor_is_generic_eskul_desc($raw, $nm) || erapor_is_verbatim_pramuka_template($raw)) {
                return erapor_eskul_default_desc($predikat, $nm, $tglLahir, $tingkatKelas, $refDate);
            }
            return $raw;
        }
        return $raw !== '' ? $raw : erapor_eskul_default_desc($predikat, $nm, $tglLahir, $tingkatKelas, $refDate);
    }
}

if (!function_exists('erapor_eskul_default_desc')) {
    function erapor_eskul_default_desc(string $predikat, string $namaEskul, ?string $tglLahir = null, int $tingkatKelas = 0, ?string $refDate = null): string
    {
        $nm = erapor_normalize_eskul_name($namaEskul) ?: 'ekstrakurikuler';
        $pred = in_array($predikat, ['Sangat Baik', 'Baik', 'Cukup'], true) ? $predikat : 'Baik';
        if (stripos($nm, 'pramuka') !== false) {
            $info = erapor_pramuka_tingkat($tglLahir, $tingkatKelas, $refDate);
            $tpls = erapor_pramuka_templates();
            $t = $info['tingkat'];
            if (isset($tpls[$t][$pred])) {
                return $tpls[$t][$pred];
            }
        }
        if ($pred === 'Sangat Baik') {
            return "Sangat aktif, disiplin, dan menunjukkan penguasaan keterampilan yang sangat baik dalam kegiatan ekstrakurikuler {$nm}.";
        }
        if ($pred === 'Cukup') {
            return "Cukup aktif mengikuti kegiatan ekstrakurikuler {$nm}, perlu meningkatkan kehadiran dan kedisiplinan latihan.";
        }
        return "Aktif mengikuti latihan dan menunjukkan penguasaan keterampilan yang baik dalam kegiatan ekstrakurikuler {$nm}.";
    }
}
