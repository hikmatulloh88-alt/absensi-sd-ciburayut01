<?php
/**
 * Komponen Modul Surat Aset & Barang Milik Daerah (BMD / Atisisbada) — SICIBU.
 * Berisi skema field default, form editor terstruktur, stylesheet cetak A4/F4,
 * serta renderer pratinjau multi-halaman untuk 4 bundel surat resmi Disdik Kab. Bogor.
 */

if (!function_exists('surat_bmd_default_buku_rows')) {
    function surat_bmd_default_buku_rows(): array
    {
        return [
            ['nama' => '', 'kelas' => '', 'jumlah' => '', 'kondisi' => 'Baik/Rusak Berat'],
            ['nama' => '', 'kelas' => '', 'jumlah' => '', 'kondisi' => 'Baik/Rusak Berat'],
            ['nama' => '', 'kelas' => '', 'jumlah' => '', 'kondisi' => 'Baik/Rusak Berat'],
            ['nama' => '', 'kelas' => '', 'jumlah' => '', 'kondisi' => 'Baik/Rusak Berat'],
            ['nama' => '', 'kelas' => '', 'jumlah' => '', 'kondisi' => 'Baik/Rusak Berat'],
        ];
    }
}

if (!function_exists('surat_bmd_field_defaults')) {
    function surat_bmd_field_defaults(array $kop, array $school_ctx, string $tgl): array
    {
        $namaSekolah = trim((string)($kop['kop_baris_3'] ?? ($school_ctx['nama_sekolah'] ?? 'SDN CIBURAYUT 01'))) ?: 'SDN CIBURAYUT 01';
        $npsn = trim((string)($kop['npsn_nomor'] ?? ($school_ctx['npsn'] ?? '20201005'))) ?: '20201005';
        $alamat = trim((string)($kop['kop_alamat'] ?? ''));
        $kecamatan = trim((string)($school_ctx['kecamatan'] ?? ($kop['tempat_ttd'] ?? 'Cigombong'))) ?: 'Cigombong';
        $tempat = trim((string)($kop['tempat_ttd'] ?? $kecamatan)) ?: 'Cigombong';

        return [
            'bmd_nama_sekolah'      => $namaSekolah,
            'bmd_npsn'              => $npsn,
            'bmd_alamat'            => $alamat,
            'bmd_kecamatan'         => $kecamatan,
            'bmd_tempat_surat'      => $tempat,
            'bmd_sifat'             => 'Penting',
            'bmd_lampiran'          => '1 (satu) berkas',
            'bmd_tujuan_kepada'     => 'Yth. Kepala Dinas Pendidikan Kabupaten Bogor',
            'bmd_di_tempat'         => 'Cibinong',
            'bmd_pangkat_kepsek'    => '',
            'bmd_tampilkan_stempel' => '1',

            // Rumah Dinas
            'bmd_jenis_barang'      => 'Rumah Dinas',
            'bmd_kode_barang'       => '',
            'bmd_no_register'       => '',
            'bmd_tahun_perolehan'   => '',
            'bmd_luas_bangunan'     => '',
            'bmd_nilai_perolehan'   => '',
            'bmd_kondisi_bangunan'  => 'Rusak Berat',
            'bmd_uraian_fisik'      => '',
            'bmd_surat_sebelum_no'  => '',
            'bmd_surat_sebelum_tgl' => '',
            'bmd_no_surat_bpk'      => '37/173/T/ST/DJPKN-V. BDG/PPD. 03/12/2026',
            'bmd_peruntukan_alih'   => '',
            'bmd_tempat_alih'       => 'Bogor',
            'bmd_lokasi_areal'      => '',

            // Foto Dokumentasi (Data URL terkompresi)
            'bmd_foto_1'            => '',
            'bmd_foto_2'            => '',
            'bmd_foto_3'            => '',
            'bmd_foto_4'            => '',

            // Buku BMD Atisisbada (Bundel 6 Dokumen)
            'bmd_tahun_buku'        => 'Sebelum Tahun 2015',
            'bmd_kode_barang_buku'  => '1.3.5',
            'bmd_kelompok_buku'     => 'Buku Pelajaran Siswa',
            'bmd_reg_buku'          => 'Sebagaimana tercantum dalam daftar data Atisisbada terlampir.',
            'bmd_ba_tanggal'        => $tgl,
            'bmd_ba_tempat'         => $namaSekolah,
            'bmd_ketua_nama'        => '',
            'bmd_ketua_nip'         => '',
            'bmd_anggota_1'         => '',
            'bmd_anggota_2'         => '',
            'bmd_anggota_3'         => '',
            'bmd_materai_note'      => '1',
            'bmd_no_sub_1'          => '',
            'bmd_no_sub_2'          => '',
            'bmd_no_sub_3'          => '',
            'bmd_no_sub_4'          => '',
            'bmd_buku_parts'        => '1,2,3,4,5,6',
            'bmd_buku_rows'         => json_encode(surat_bmd_default_buku_rows(), JSON_UNESCAPED_UNICODE),
        ];
    }
}

if (!function_exists('surat_bmd_extract_post')) {
    function surat_bmd_extract_post(array $post, array $defaults): array
    {
        $out = [];
        $checkboxKeys = ['bmd_tampilkan_stempel', 'bmd_materai_note'];
        foreach ($defaults as $k => $defVal) {
            if (in_array($k, $checkboxKeys, true)) {
                $out[$k] = !empty($post[$k]) ? '1' : '0';
            } elseif ($k === 'bmd_buku_parts') {
                $rawParts = $post['bmd_buku_parts_chk'] ?? ($post['bmd_buku_parts'] ?? $defVal);
                if (is_array($rawParts)) {
                    $cleanParts = array_values(array_intersect(['1', '2', '3', '4', '5', '6'], array_map('strval', $rawParts)));
                    $out[$k] = $cleanParts ? implode(',', $cleanParts) : '1';
                } else {
                    $out[$k] = trim((string)$rawParts) ?: '1,2,3,4,5,6';
                }
            } elseif ($k === 'bmd_buku_rows') {
                $rawRows = trim((string)($post['bmd_buku_rows'] ?? $defVal));
                $dec = json_decode($rawRows, true);
                if (is_array($dec)) {
                    $cleanRows = [];
                    foreach (array_slice($dec, 0, 100) as $r) {
                        if (!is_array($r)) continue;
                        $cleanRows[] = [
                            'nama'    => mb_substr(trim((string)($r['nama'] ?? '')), 0, 200),
                            'kelas'   => mb_substr(trim((string)($r['kelas'] ?? '')), 0, 80),
                            'jumlah'  => mb_substr(trim((string)($r['jumlah'] ?? '')), 0, 30),
                            'kondisi' => mb_substr(trim((string)($r['kondisi'] ?? 'Baik/Rusak Berat')), 0, 60),
                        ];
                    }
                    $out[$k] = json_encode($cleanRows ?: surat_bmd_default_buku_rows(), JSON_UNESCAPED_UNICODE);
                } else {
                    $out[$k] = $defVal;
                }
            } elseif (strpos($k, 'bmd_foto_') === 0) {
                $img = trim((string)($post[$k] ?? ''));
                if ($img !== '' && strpos($img, 'data:image/') !== 0) {
                    $img = '';
                }
                $out[$k] = $img;
            } else {
                $out[$k] = trim((string)($post[$k] ?? $defVal));
            }
        }
        return $out;
    }
}

if (!function_exists('surat_bmd_render_styles')) {
    function surat_bmd_render_styles(): void
    {
        ?>
<style id="suratBmdStyle">
.sr-bmd-subbox { border: 1px solid var(--play-row-border, rgba(148,163,184,0.32)); border-radius: 12px; padding: 10px 12px; margin-bottom: 10px; background: rgba(148,163,184,0.06); }
.sr-bmd-parts-grid { display: grid; grid-template-columns: 1fr; gap: 5px; }
.sr-bmd-chk { display: flex; align-items: center; gap: 7px; font-size: 12.5px; font-weight: 600; color: var(--play-text, #1e293b); cursor: pointer; text-transform: none !important; letter-spacing: 0 !important; margin: 0 !important; }
.sr-bmd-photo-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
.sr-bmd-photo-card { border: 1px dashed var(--play-row-border, #cbd5e1); border-radius: 10px; padding: 8px; background: var(--play-input-bg, #fff); }
.sr-bmd-photo-card .lbl { font-size: 11px; font-weight: 800; color: var(--play-text, #1e293b); margin-bottom: 4px; display: block; }
.sr-bmd-photo-thumb { width: 100%; height: 74px; object-fit: cover; border-radius: 7px; margin-top: 5px; border: 1px solid #cbd5e1; display: none; }
.sr-bmd-photo-thumb.has-img { display: block; }
.sr-bmd-book-tbl { width: 100%; border-collapse: collapse; font-size: 12px; margin-bottom: 6px; }
.sr-bmd-book-tbl th, .sr-bmd-book-tbl td { padding: 3px; border-bottom: 1px solid var(--play-row-border, #e2e8f0); vertical-align: middle; }
.sr-bmd-book-tbl th { text-align: left; font-size: 10.5px; text-transform: uppercase; color: var(--play-muted, #475569); }
.sr-bmd-book-tbl input, .sr-bmd-book-tbl select { width: 100%; min-height: 30px; padding: 4px 6px; border: 1px solid var(--play-row-border, #cbd5e1); border-radius: 7px; font-size: 12px; background: var(--play-input-bg, #fff); color: var(--play-text, #1e293b); box-sizing: border-box; }

/* Preview & Print Layout Dokumen Resmi BMD */
#prevBmdExtraContainer { display: none; flex-direction: column; gap: 18px; margin-top: 18px; }
.sr-bmd-doc { color: #000; font-family: 'Times New Roman', Times, serif; font-size: 11pt; line-height: 1.42; }
.sr-bmd-date-top { text-align: right; margin: 4px 0 8px; font-size: 11pt; color: #000; }
.sr-bmd-dinas-row { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; margin: 6px 0 14px; }
.sr-bmd-dinas-meta { border-collapse: collapse; font-size: 11pt; width: 57%; }
.sr-bmd-dinas-meta td { padding: 1.5px 4px 1.5px 0; vertical-align: top; color: #000; }
.sr-bmd-dinas-meta td.k { width: 21mm; white-space: nowrap; }
.sr-bmd-dinas-meta td.s { width: 4mm; text-align: center; }
.sr-bmd-dinas-to { width: 41%; font-size: 11pt; color: #000; line-height: 1.38; }
.sr-bmd-title { text-align: center; margin: 10px 0 12px; color: #000; }
.sr-bmd-title h3 { margin: 0; font-size: 12pt; font-weight: 700; text-transform: uppercase; line-height: 1.3; }
.sr-bmd-title.underlined h3 { text-decoration: underline; text-underline-offset: 3px; }
.sr-bmd-title .nom { font-size: 11pt; margin-top: 3px; }
.sr-bmd-p { margin: 0 0 9px; text-align: justify; color: #000; }
.sr-bmd-kv { border-collapse: collapse; margin: 4px 0 10px 8mm; width: calc(100% - 8mm); font-size: 11pt; }
.sr-bmd-kv.flush { margin-left: 0; width: 100%; }
.sr-bmd-kv td { padding: 1.8px 3px; vertical-align: top; color: #000; }
.sr-bmd-kv td.no { width: 6mm; }
.sr-bmd-kv td.lbl { width: 54mm; }
.sr-bmd-kv td.lbl.sm { width: 42mm; }
.sr-bmd-kv td.sep { width: 4mm; text-align: center; }
.sr-bmd-ol { margin: 2px 0 10px 6mm; padding-left: 5mm; color: #000; }
.sr-bmd-ol li { margin-bottom: 4px; text-align: justify; padding-left: 2px; }
.sr-bmd-sec-h { font-weight: 700; font-size: 11pt; margin: 10px 0 4px; color: #000; }
.sr-bmd-dots-box { margin: 4px 0 12px; line-height: 1.75; color: #000; }
.sr-bmd-sign { margin-top: 16px; width: 72mm; margin-left: auto; font-size: 11pt; color: #000; text-align: left; break-inside: avoid; page-break-inside: avoid; line-height: 1.38; }
.sr-bmd-sign .gap { height: 18mm; }
.sr-bmd-sign .stamp-note { font-size: 10pt; margin: 4px 0; }
.sr-bmd-dual-sign { margin-top: 14px; break-inside: avoid; page-break-inside: avoid; color: #000; }
.sr-bmd-dual-tbl { width: 100%; border-collapse: collapse; font-size: 11pt; color: #000; }
.sr-bmd-dual-tbl td { width: 50%; text-align: center; vertical-align: top; padding: 2px 6px; color: #000; }
.sr-bmd-dual-tbl .gap { height: 17mm; }
.sr-bmd-anggota { margin-top: 10px; font-size: 10.5pt; color: #000; }
.sr-bmd-anggota ol { margin: 3px 0 0 5mm; padding-left: 4mm; }
.sr-bmd-anggota li { margin-bottom: 2px; }

.sr-bmd-photo-frame-tbl { width: 100%; border-collapse: collapse; margin: 0 0 16px; break-inside: avoid; page-break-inside: avoid; }
.sr-bmd-photo-frame-tbl th, .sr-bmd-photo-frame-tbl td { border: 1px solid #000; color: #000; }
.sr-bmd-photo-frame-tbl th { padding: 5px 8px; font-size: 11pt; font-weight: 700; text-align: center; text-transform: uppercase; background: #fff; }
.sr-bmd-photo-frame-tbl td { height: 102mm; text-align: center; vertical-align: middle; padding: 6px; }
.sr-bmd-photo-frame-tbl td img { max-width: 100%; max-height: 98mm; object-fit: contain; display: block; margin: 0 auto; }

.sr-bmd-lamp-photo-list { margin: 4px 0 12px; }
.sr-bmd-lamp-photo-item { margin-bottom: 8px; font-size: 11pt; color: #000; break-inside: avoid; page-break-inside: avoid; }
.sr-bmd-lamp-photo-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 8px; }
.sr-bmd-lamp-photo-slot { border: 1px solid #000; padding: 5px; text-align: center; break-inside: avoid; page-break-inside: avoid; }
.sr-bmd-lamp-photo-slot .cap { font-size: 10pt; font-weight: 700; margin-bottom: 4px; text-align: left; }
.sr-bmd-lamp-photo-slot img { width: 100%; height: 48mm; object-fit: contain; display: block; }

.sr-bmd-rincian-tbl { width: 100%; border-collapse: collapse; font-size: 10.5pt; color: #000; margin: 8px 0 10px; }
.sr-bmd-rincian-tbl th, .sr-bmd-rincian-tbl td { border: 1px solid #000; padding: 5px 6px; vertical-align: middle; color: #000; }
.sr-bmd-rincian-tbl th { text-align: center; font-weight: 700; }
.sr-bmd-rincian-tbl td.c { text-align: center; }

@media (max-width: 560px) { .sr-bmd-photo-grid { grid-template-columns: 1fr; } }
@media print {
  #prevBmdExtraContainer { display: block !important; margin-top: 0 !important; }
  .sr-paper.sr-bmd-extra { padding: 13mm 17mm !important; page-break-after: always !important; break-after: page !important; }
  .sr-paper.sr-bmd-extra:last-child { page-break-after: auto !important; break-after: auto !important; }
}
</style>
        <?php
    }
}

if (!function_exists('surat_bmd_render_editor_fields')) {
    function surat_bmd_render_editor_fields(array $formState, array $guru_list): void
    {
        $bukuRows = json_decode((string)($formState['bmd_buku_rows'] ?? '[]'), true);
        if (!is_array($bukuRows) || !$bukuRows) {
            $bukuRows = surat_bmd_default_buku_rows();
        }
        $activeParts = array_filter(array_map('trim', explode(',', (string)($formState['bmd_buku_parts'] ?? '1,2,3,4,5,6'))));
        $partLabels = [
            '1' => '1. Surat Pengantar Klarifikasi Pencatatan BMD',
            '2' => '2. Surat Pernyataan Kesalahan Input Data (Materai)',
            '3' => '3. Surat Keterangan Penelusuran Dokumen Pengadaan',
            '4' => '4. Surat Keterangan Pencatatan Secara Gelondongan',
            '5' => '5. Berita Acara Pemeriksaan & Penelitian Fisik',
            '6' => '6. Daftar Rincian Hasil Pemeriksaan Fisik Buku',
        ];
        ?>
<div id="blkBmdFields" style="display:none">
    <div class="sr-sec-title">🏛️ Identitas Sekolah &amp; Penandatangan BMD</div>
    <div class="sr-row2">
        <div class="sr-field"><label>Nama Sekolah</label><input class="sr-fc" name="bmd_nama_sekolah" id="inpBmdNamaSekolah" value="<?= surat_h($formState['bmd_nama_sekolah']); ?>"></div>
        <div class="sr-field"><label>NPSN</label><input class="sr-fc" name="bmd_npsn" id="inpBmdNpsn" value="<?= surat_h($formState['bmd_npsn']); ?>"></div>
    </div>
    <div class="sr-row2">
        <div class="sr-field"><label>Kecamatan</label><input class="sr-fc" name="bmd_kecamatan" id="inpBmdKecamatan" value="<?= surat_h($formState['bmd_kecamatan']); ?>"></div>
        <div class="sr-field"><label>Tempat Tanggal Surat</label><input class="sr-fc" name="bmd_tempat_surat" id="inpBmdTempatSurat" value="<?= surat_h($formState['bmd_tempat_surat']); ?>"></div>
    </div>
    <div class="sr-field"><label>Alamat Sekolah</label><input class="sr-fc" name="bmd_alamat" id="inpBmdAlamat" value="<?= surat_h($formState['bmd_alamat']); ?>"></div>

    <div data-bmd-for="bmd_hapus_rumdin,bmd_hilang_rumdin,bmd_klarifikasi_buku">
        <div class="sr-row2">
            <div class="sr-field"><label>Sifat Surat</label><input class="sr-fc" name="bmd_sifat" id="inpBmdSifat" value="<?= surat_h($formState['bmd_sifat']); ?>"></div>
            <div class="sr-field"><label>Lampiran</label><input class="sr-fc" name="bmd_lampiran" id="inpBmdLampiran" value="<?= surat_h($formState['bmd_lampiran']); ?>"></div>
        </div>
        <div class="sr-row2">
            <div class="sr-field"><label>Kepada Yth.</label><input class="sr-fc" name="bmd_tujuan_kepada" id="inpBmdTujuanKepada" value="<?= surat_h($formState['bmd_tujuan_kepada']); ?>"></div>
            <div class="sr-field"><label>Di (Kota Tujuan)</label><input class="sr-fc" name="bmd_di_tempat" id="inpBmdDiTempat" value="<?= surat_h($formState['bmd_di_tempat']); ?>"></div>
        </div>
    </div>

    <div class="sr-field" style="margin-bottom:8px">
        <label class="sr-bmd-chk">
            <input type="checkbox" name="bmd_tampilkan_stempel" id="chkBmdStempel" value="1" <?= ($formState['bmd_tampilkan_stempel'] ?? '1') === '1' ? 'checked' : ''; ?>>
            Tampilkan keterangan "(tanda tangan dan stempel)" seperti format Disdik
        </label>
    </div>

    <!-- BLOK KHUSUS RUMAH DINAS (3 TEMPLATE) -->
    <div data-bmd-for="bmd_hapus_rumdin,bmd_alih_rumdin,bmd_hilang_rumdin">
        <div class="sr-sec-title">🏠 Data Objek Rumah Dinas</div>
        <div data-bmd-for="bmd_hapus_rumdin,bmd_hilang_rumdin">
            <div class="sr-row2">
                <div class="sr-field"><label>Jenis Barang</label><input class="sr-fc" name="bmd_jenis_barang" id="inpBmdJenisBarang" value="<?= surat_h($formState['bmd_jenis_barang']); ?>"></div>
                <div class="sr-field"><label>Kode Barang / NUP</label><input class="sr-fc" name="bmd_kode_barang" id="inpBmdKodeBarang" value="<?= surat_h($formState['bmd_kode_barang']); ?>" placeholder="Kosongkan untuk titik-titik"></div>
            </div>
            <div class="sr-row2">
                <div class="sr-field"><label>Nomor Register</label><input class="sr-fc" name="bmd_no_register" id="inpBmdNoRegister" value="<?= surat_h($formState['bmd_no_register']); ?>" placeholder="Kosongkan untuk titik-titik"></div>
                <div class="sr-field"><label>Tahun Perolehan / Pembangunan</label><input class="sr-fc" name="bmd_tahun_perolehan" id="inpBmdTahunPerolehan" value="<?= surat_h($formState['bmd_tahun_perolehan']); ?>" placeholder="Mis: 1985"></div>
            </div>
        </div>

        <div data-bmd-for="bmd_hapus_rumdin">
            <div class="sr-row2">
                <div class="sr-field"><label>Luas Bangunan (m²)</label><input class="sr-fc" name="bmd_luas_bangunan" id="inpBmdLuas" value="<?= surat_h($formState['bmd_luas_bangunan']); ?>" placeholder="Mis: 72"></div>
                <div class="sr-field"><label>Nilai Perolehan (Rp)</label><input class="sr-fc" name="bmd_nilai_perolehan" id="inpBmdNilai" value="<?= surat_h($formState['bmd_nilai_perolehan']); ?>" placeholder="Mis: 120.000.000"></div>
            </div>
            <div class="sr-field">
                <label>Kondisi Bangunan</label>
                <input class="sr-fc" name="bmd_kondisi_bangunan" id="inpBmdKondisi" list="bmdKondisiOpts" value="<?= surat_h($formState['bmd_kondisi_bangunan']); ?>">
                <datalist id="bmdKondisiOpts">
                    <option value="Rusak Berat">
                    <option value="Rusak Sedang">
                    <option value="Rusak Ringan">
                    <option value="Tidak Layak Huni">
                </datalist>
            </div>
            <div class="sr-row2">
                <div class="sr-field"><label>No. Surat Usulan Sebelumnya</label><input class="sr-fc" name="bmd_surat_sebelum_no" id="inpBmdSuratSebelumNo" value="<?= surat_h($formState['bmd_surat_sebelum_no']); ?>" placeholder="Kosongkan untuk titik-titik"></div>
                <div class="sr-field"><label>Tanggal Surat Sebelumnya</label><input class="sr-fc" name="bmd_surat_sebelum_tgl" id="inpBmdSuratSebelumTgl" value="<?= surat_h($formState['bmd_surat_sebelum_tgl']); ?>" placeholder="Mis: 12 Maret 2025"></div>
            </div>
            <div class="sr-field">
                <label>Uraian Kondisi Fisik (Lampiran B — kosongkan jika tulis tangan)</label>
                <textarea class="sr-ta" name="bmd_uraian_fisik" id="inpBmdUraianFisik" style="min-height:64px" placeholder="Kosongkan untuk garis titik-titik siap tulis tangan, atau isi uraian kerusakan..."><?= surat_h($formState['bmd_uraian_fisik']); ?></textarea>
            </div>
        </div>

        <div data-bmd-for="bmd_alih_rumdin">
            <div class="sr-row2">
                <div class="sr-field"><label>Pangkat / Golongan Kepala Sekolah</label><input class="sr-fc" name="bmd_pangkat_kepsek" id="inpBmdPangkatKepsek" value="<?= surat_h($formState['bmd_pangkat_kepsek']); ?>" placeholder="Mis: Pembina Tk. I / IV.b"></div>
                <div class="sr-field"><label>Tempat TTD Surat</label><input class="sr-fc" name="bmd_tempat_alih" id="inpBmdTempatAlih" value="<?= surat_h($formState['bmd_tempat_alih']); ?>"></div>
            </div>
            <div class="sr-field"><label>Nomor Surat BPK RI Rujukan</label><input class="sr-fc" name="bmd_no_surat_bpk" id="inpBmdNoBpk" value="<?= surat_h($formState['bmd_no_surat_bpk']); ?>"></div>
            <div class="sr-field"><label>Peruntukan Alih Fungsi (Poin 4)</label><input class="sr-fc" name="bmd_peruntukan_alih" id="inpBmdPeruntukanAlih" value="<?= surat_h($formState['bmd_peruntukan_alih']); ?>" placeholder="Mis: Ruang Perpustakaan / Ruang UKS / Gudang Sekolah"></div>
        </div>

        <div data-bmd-for="bmd_hilang_rumdin">
            <div class="sr-field"><label>Lokasi / Areal Bangunan Sebelumnya</label><input class="sr-fc" name="bmd_lokasi_areal" id="inpBmdLokasiAreal" value="<?= surat_h($formState['bmd_lokasi_areal']); ?>" placeholder="Mis: Halaman samping kanan / area belakang sekolah"></div>
        </div>
    </div>

    <!-- FOTO DOKUMENTASI (SHARED 4 SLOT UNTUK PENGHAPUSAN & ALIH FUNGSI) -->
    <div data-bmd-for="bmd_hapus_rumdin,bmd_alih_rumdin">
        <div class="sr-sec-title">📷 Dokumentasi Foto Bangunan (Opsional — Otomatis Terkompresi)</div>
        <div class="sr-bmd-photo-grid">
            <?php for ($fi = 1; $fi <= 4; $fi++):
                $fKey = 'bmd_foto_' . $fi;
                $fVal = (string)($formState[$fKey] ?? '');
            ?>
            <div class="sr-bmd-photo-card">
                <span class="lbl" id="lblBmdFoto<?= $fi; ?>">Foto <?= $fi; ?></span>
                <input type="hidden" name="<?= $fKey; ?>" id="inpBmdFoto<?= $fi; ?>" value="<?= surat_h($fVal); ?>">
                <input type="file" class="sr-fc bmd-foto-file" data-slot="<?= $fi; ?>" accept="image/*" style="min-height:30px;padding:4px 6px;font-size:11px">
                <img id="thumbBmdFoto<?= $fi; ?>" class="sr-bmd-photo-thumb <?= $fVal !== '' ? 'has-img' : ''; ?>" src="<?= $fVal !== '' ? surat_h($fVal) : ''; ?>" alt="Preview Foto <?= $fi; ?>">
                <button type="button" class="sr-btn danger bmd-foto-clear" data-slot="<?= $fi; ?>" style="margin-top:5px;width:100%;height:26px;font-size:11px;display:<?= $fVal !== '' ? 'inline-flex' : 'none'; ?>">🗑️ Hapus Foto</button>
            </div>
            <?php endfor; ?>
        </div>
    </div>

    <!-- NOMOR SURAT KETERANGAN UNTUK HILANG RUMDIN -->
    <div data-bmd-for="bmd_hilang_rumdin">
        <div class="sr-sec-title">📄 Lampiran Surat Keterangan (Halaman 2)</div>
        <div class="sr-field">
            <label>Nomor Surat Keterangan (kosongkan untuk titik-titik)</label>
            <div style="display:flex;gap:5px">
                <input class="sr-fc" name="bmd_no_sub_1" id="inpBmdNoSub1Hilang" value="<?= surat_h($formState['bmd_no_sub_1']); ?>" placeholder="Kosongkan untuk titik-titik atau klik Auto">
                <button type="button" class="sr-btn muted" id="btnBmdAutoNoHilang" style="height:38px;padding:0 10px;font-size:12px" title="Isi nomor urut berikutnya">+1</button>
            </div>
        </div>
    </div>

    <!-- BLOK KHUSUS KLARIFIKASI BUKU ATISISBADA (6 DOKUMEN) -->
    <div data-bmd-for="bmd_klarifikasi_buku">
        <div class="sr-sec-title">📚 Data BMD Buku Atisisbada</div>
        <div class="sr-row2">
            <div class="sr-field"><label>Tahun Perolehan (Atisisbada)</label><input class="sr-fc" name="bmd_tahun_buku" id="inpBmdTahunBuku" value="<?= surat_h($formState['bmd_tahun_buku']); ?>"></div>
            <div class="sr-field"><label>Kode Barang</label><input class="sr-fc" name="bmd_kode_barang_buku" id="inpBmdKodeBarangBuku" value="<?= surat_h($formState['bmd_kode_barang_buku']); ?>"></div>
        </div>
        <div class="sr-row2">
            <div class="sr-field"><label>Kelompok Barang</label><input class="sr-fc" name="bmd_kelompok_buku" id="inpBmdKelompokBuku" value="<?= surat_h($formState['bmd_kelompok_buku']); ?>"></div>
            <div class="sr-field"><label>No. Register / Pencatatan</label><input class="sr-fc" name="bmd_reg_buku" id="inpBmdRegBuku" value="<?= surat_h($formState['bmd_reg_buku']); ?>"></div>
        </div>

        <div class="sr-sec-title" style="display:flex;justify-content:space-between;align-items:center">
            <span>🔢 Nomor Surat Lampiran (Kosong = Titik-titik)</span>
            <button type="button" class="sr-btn muted" id="btnBmdAutoNoBuku" style="height:28px;padding:0 10px;font-size:11px">Isi Urut Otomatis</button>
        </div>
        <div class="sr-row2">
            <div class="sr-field"><label>2. No. Surat Pernyataan</label><input class="sr-fc" name="bmd_no_sub_1" id="inpBmdNoSub1" value="<?= surat_h($formState['bmd_no_sub_1']); ?>" placeholder="................"></div>
            <div class="sr-field"><label>3. No. SK Penelusuran</label><input class="sr-fc" name="bmd_no_sub_2" id="inpBmdNoSub2" value="<?= surat_h($formState['bmd_no_sub_2']); ?>" placeholder="................"></div>
        </div>
        <div class="sr-row2">
            <div class="sr-field"><label>4. No. SK Gelondongan</label><input class="sr-fc" name="bmd_no_sub_3" id="inpBmdNoSub3" value="<?= surat_h($formState['bmd_no_sub_3']); ?>" placeholder="................"></div>
            <div class="sr-field"><label>5. No. Berita Acara</label><input class="sr-fc" name="bmd_no_sub_4" id="inpBmdNoSub4" value="<?= surat_h($formState['bmd_no_sub_4']); ?>" placeholder="................"></div>
        </div>
        <div class="sr-field" style="margin-bottom:8px">
            <label class="sr-bmd-chk">
                <input type="checkbox" name="bmd_materai_note" id="chkBmdMaterai" value="1" <?= ($formState['bmd_materai_note'] ?? '1') === '1' ? 'checked' : ''; ?>>
                Sertakan label "Materai Rp10.000" pada Surat Pernyataan Kesalahan Input
            </label>
        </div>

        <div class="sr-sec-title">👥 Berita Acara &amp; Tim Pemeriksaan Fisik</div>
        <div class="sr-row2">
            <div class="sr-field"><label>Tanggal Berita Acara</label><input class="sr-fc" type="date" name="bmd_ba_tanggal" id="inpBmdBaTanggal" value="<?= surat_h($formState['bmd_ba_tanggal']); ?>"></div>
            <div class="sr-field"><label>Tempat Pemeriksaan</label><input class="sr-fc" name="bmd_ba_tempat" id="inpBmdBaTempat" value="<?= surat_h($formState['bmd_ba_tempat']); ?>"></div>
        </div>
        <?php if ($guru_list): ?>
        <div class="sr-field">
            <label>Pilih Cepat Ketua Tim dari Data Guru</label>
            <select class="sr-fc" id="selBmdKetuaGuru">
                <option value="">-- Pilih Guru untuk Ketua Tim (Opsional) --</option>
                <?php foreach ($guru_list as $g): ?>
                    <option value="<?= surat_h($g['nama']); ?>" data-nip="<?= surat_h($g['nip']); ?>"><?= surat_h($g['nama']); ?><?= $g['nip'] !== '-' ? ' — ' . surat_h($g['nip']) : ''; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="sr-row2">
            <div class="sr-field"><label>Nama Ketua Tim Pemeriksaan</label><input class="sr-fc" name="bmd_ketua_nama" id="inpBmdKetuaNama" value="<?= surat_h($formState['bmd_ketua_nama']); ?>" placeholder="Kosongkan untuk titik-titik"></div>
            <div class="sr-field"><label>NIP Ketua Tim</label><input class="sr-fc" name="bmd_ketua_nip" id="inpBmdKetuaNip" value="<?= surat_h($formState['bmd_ketua_nip']); ?>" placeholder="Kosongkan untuk titik-titik"></div>
        </div>
        <div class="sr-row2">
            <div class="sr-field"><label>Anggota 1</label><input class="sr-fc" name="bmd_anggota_1" id="inpBmdAnggota1" value="<?= surat_h($formState['bmd_anggota_1']); ?>" placeholder="................"></div>
            <div class="sr-field"><label>Anggota 2</label><input class="sr-fc" name="bmd_anggota_2" id="inpBmdAnggota2" value="<?= surat_h($formState['bmd_anggota_2']); ?>" placeholder="................"></div>
        </div>
        <div class="sr-row2">
            <div class="sr-field"><label>Anggota 3</label><input class="sr-fc" name="bmd_anggota_3" id="inpBmdAnggota3" value="<?= surat_h($formState['bmd_anggota_3']); ?>" placeholder="................"></div>
            <?php if ($guru_list): ?>
            <div class="sr-field">
                <label>+ Sisipkan Guru ke Anggota</label>
                <select class="sr-fc" id="selBmdAnggotaGuru">
                    <option value="">-- Pilih Guru --</option>
                    <?php foreach ($guru_list as $g): ?>
                        <option value="<?= surat_h($g['nama']); ?>"><?= surat_h($g['nama']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php else: ?>
            <div></div>
            <?php endif; ?>
        </div>

        <div class="sr-sec-title" style="display:flex;justify-content:space-between;align-items:center">
            <span>📋 Daftar Rincian Pemeriksaan Fisik Buku</span>
            <button type="button" class="sr-btn muted" id="btnBmdAddBookRow" style="height:28px;padding:0 10px;font-size:11px">+ Tambah Baris</button>
        </div>
        <input type="hidden" name="bmd_buku_rows" id="inpBmdBukuRows" value="<?= surat_h($formState['bmd_buku_rows']); ?>">
        <div class="sr-bmd-subbox" style="padding:6px 8px;overflow-x:auto">
            <table class="sr-bmd-book-tbl" id="tblBmdBukuEditor">
                <thead>
                    <tr>
                        <th style="width:24px">#</th>
                        <th>Nama / Jenis Buku</th>
                        <th style="width:74px">Kelas</th>
                        <th style="width:62px">Jml</th>
                        <th style="width:112px">Kondisi</th>
                        <th style="width:26px"></th>
                    </tr>
                </thead>
                <tbody id="tbodyBmdBukuEditor"></tbody>
            </table>
        </div>

        <div class="sr-sec-title">🖨️ Bagian Bundel yang Ditampilkan &amp; Dicetak</div>
        <input type="hidden" name="bmd_buku_parts" id="inpBmdBukuParts" value="<?= surat_h($formState['bmd_buku_parts']); ?>">
        <div class="sr-bmd-subbox">
            <div class="sr-bmd-parts-grid">
                <?php foreach ($partLabels as $pNum => $pLbl): ?>
                <label class="sr-bmd-chk">
                    <input type="checkbox" class="bmd-part-chk" name="bmd_buku_parts_chk[]" value="<?= surat_h($pNum); ?>" <?= in_array($pNum, $activeParts, true) ? 'checked' : ''; ?>>
                    <span><?= surat_h($pLbl); ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
        <?php
    }
}

if (!function_exists('surat_bmd_render_js')) {
    function surat_bmd_render_js(): void
    {
        ?>
<script>
(function () {
    const DOTS_SM  = '................................';
    const DOTS_MD  = '........................................';
    const DOTS_LG  = '........................................................';

    function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function fmtTglIndo(iso) {
        if (!iso) return '';
        const p = String(iso).split('-');
        if (p.length !== 3) return iso;
        const b = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        return parseInt(p[2], 10) + ' ' + (b[parseInt(p[1], 10)] || p[1]) + ' ' + p[0];
    }

    function fmtHariIndo(iso) {
        if (!iso) return '........';
        const d = new Date(iso + 'T00:00:00');
        if (isNaN(d.getTime())) return '........';
        return ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][d.getDay()] || '........';
    }

    function valOrDots(v, dots) {
        const t = String(v ?? '').trim();
        return t !== '' ? esc(t) : (dots || DOTS_SM);
    }

    function getVal(id, fallback) {
        const el = document.getElementById(id);
        return el ? String(el.value ?? '').trim() : (fallback || '');
    }

    function getChecked(id) {
        const el = document.getElementById(id);
        return !!(el && el.checked);
    }

    function getKopMeta() {
        return window.__SURAT_KOP_META || {
            nama_sekolah: 'SDN CIBURAYUT 01',
            kecamatan: 'Cigombong',
            kabupaten: 'Bogor',
            tempat_ttd: 'Cigombong',
            kepala_sekolah: '',
            nip_kepala: '',
            npsn: '20201005'
        };
    }

    function getKopHeaderHtml() {
        const hdr = document.querySelector('#suratPaper > header.sr-kop');
        return hdr ? hdr.outerHTML : '';
    }

    function getPaperClass() {
        const sel = document.getElementById('selKertas');
        return 'sr-paper sr-bmd-extra' + (sel && sel.value === 'F4' ? ' f4' : '');
    }

    function buildSignBoxHtml(opts) {
        const o = opts || {};
        const showDate = o.showDate !== false;
        const tempat = o.tempat || getVal('inpBmdTempatSurat') || getKopMeta().tempat_ttd || 'Cigombong';
        const tglIso = getVal('inpTanggalSurat');
        const tglTxt = tglIso ? fmtTglIndo(tglIso) : '.................. 2026';
        const meta = getKopMeta();
        const kepsek = (meta.kepala_sekolah || '').trim();
        const nip = (meta.nip_kepala || '').trim();
        const showStempel = getChecked('chkBmdStempel');

        let h = '<div class="sr-bmd-sign">';
        if (showDate) {
            h += '<div>' + esc(tempat) + ', ' + esc(tglTxt) + '</div>';
        }
        if (o.preTitle) {
            h += '<div>' + esc(o.preTitle) + '</div>';
        }
        h += '<div>Kepala Sekolah' + (o.noComma ? '' : ',') + '</div>';
        if (o.materai) {
            h += '<div class="stamp-note" style="margin-top:8px">Materai Rp10.000</div>';
        }
        if (showStempel) {
            h += '<div class="stamp-note" style="margin-top:' + (o.materai ? '6px' : '12px') + '">(tanda tangan dan stempel)</div>';
            h += '<div style="height:10mm"></div>';
        } else {
            h += '<div class="gap"></div>';
        }
        const namaDisp = kepsek ? (o.parenName ? '(' + esc(kepsek) + ')' : '<strong><u>' + esc(kepsek) + '</u></strong>') : (o.parenName ? '(' + DOTS_SM + ')' : DOTS_MD);
        h += '<div>' + namaDisp + '</div>';
        h += '<div>NIP. ' + (nip ? esc(nip) : DOTS_SM) + '</div>';
        h += '</div>';
        return h;
    }

    function buildDinasHeaderHtml(perihalTxt) {
        const nomor = getVal('inpNomorSurat') || DOTS_SM;
        const sifat = getVal('inpBmdSifat') || 'Penting';
        const lamp  = getVal('inpBmdLampiran') || '1 (satu) berkas';
        const kpd   = getVal('inpBmdTujuanKepada') || 'Yth. Kepala Dinas Pendidikan Kabupaten Bogor';
        const diTmp = getVal('inpBmdDiTempat') || 'Cibinong';
        const tempat = getVal('inpBmdTempatSurat') || getKopMeta().tempat_ttd || 'Cigombong';
        const tglIso = getVal('inpTanggalSurat');
        const tglTxt = tglIso ? fmtTglIndo(tglIso) : '.................. 2026';

        return '<div class="sr-bmd-date-top">' + esc(tempat) + ', ' + esc(tglTxt) + '</div>'
            + '<div class="sr-bmd-dinas-row">'
            + '<table class="sr-bmd-dinas-meta">'
            + '<tr><td class="k">Nomor</td><td class="s">:</td><td>' + esc(nomor) + '</td></tr>'
            + '<tr><td class="k">Sifat</td><td class="s">:</td><td>' + esc(sifat) + '</td></tr>'
            + '<tr><td class="k">Lampiran</td><td class="s">:</td><td>' + esc(lamp) + '</td></tr>'
            + '<tr><td class="k">Perihal</td><td class="s">:</td><td><strong>' + esc(perihalTxt) + '</strong></td></tr>'
            + '</table>'
            + '<div class="sr-bmd-dinas-to">'
            + 'Kepada:<br>'
            + esc(kpd) + '<br>'
            + 'di ' + esc(diTmp)
            + '</div>'
            + '</div>';
    }

    function buildKvTableHtml(rows, flush, narrowLabel) {
        let h = '<table class="sr-bmd-kv' + (flush ? ' flush' : '') + '">';
        rows.forEach(function (r, idx) {
            const noCol = r.no !== undefined ? '<td class="no">' + esc(r.no) + '</td>' : '';
            h += '<tr>' + noCol
                + '<td class="lbl' + (narrowLabel ? ' sm' : '') + '">' + esc(r.label) + '</td>'
                + '<td class="sep">:</td>'
                + '<td>' + r.valueHtml + '</td>'
                + '</tr>';
        });
        h += '</table>';
        return h;
    }

    function buildKepsekIdentityRows(includeAlamat, includeUnitKerja, includePangkat) {
        const meta = getKopMeta();
        const namaSek = getVal('inpBmdNamaSekolah') || meta.nama_sekolah;
        const rows = [
            { label: 'Nama', valueHtml: (meta.kepala_sekolah ? '<strong>' + esc(meta.kepala_sekolah) + '</strong>' : DOTS_MD) },
            { label: 'NIP', valueHtml: (meta.nip_kepala ? esc(meta.nip_kepala) : DOTS_MD) },
        ];
        if (includePangkat) {
            rows.push({ label: 'Pangkat/Golongan', valueHtml: valOrDots(getVal('inpBmdPangkatKepsek'), DOTS_MD) });
        }
        rows.push({ label: 'Jabatan', valueHtml: 'Kepala ' + esc(namaSek) });
        if (includeUnitKerja) {
            rows.push({ label: 'Unit Kerja', valueHtml: esc(namaSek) });
        }
        if (includeAlamat) {
            rows.push({ label: 'Alamat' + (includePangkat ? ' Sekolah' : ''), valueHtml: valOrDots(getVal('inpBmdAlamat') || meta.alamat, DOTS_MD) });
        }
        return rows;
    }

    function buildDualTimSignHtml() {
        const meta = getKopMeta();
        const kepsek = (meta.kepala_sekolah || '').trim();
        const nipKep = (meta.nip_kepala || '').trim();
        const ketua = getVal('inpBmdKetuaNama');
        const ketuaNip = getVal('inpBmdKetuaNip');
        const ang = [getVal('inpBmdAnggota1'), getVal('inpBmdAnggota2'), getVal('inpBmdAnggota3')];

        return '<div class="sr-bmd-dual-sign">'
            + '<table class="sr-bmd-dual-tbl">'
            + '<tr><td><strong>Kepala Sekolah</strong></td><td><strong>Ketua Tim Pemeriksaan</strong></td></tr>'
            + '<tr><td class="gap"></td><td class="gap"></td></tr>'
            + '<tr>'
            + '<td>(' + (kepsek ? esc(kepsek) : '....................') + ')<br>NIP. ' + (nipKep ? esc(nipKep) : '....................') + '</td>'
            + '<td>(' + (ketua ? esc(ketua) : '....................') + ')<br>NIP. ' + (ketuaNip ? esc(ketuaNip) : '....................') + '</td>'
            + '</tr>'
            + '</table>'
            + '<div class="sr-bmd-anggota">Anggota:<ol>'
            + '<li>' + valOrDots(ang[0], DOTS_SM) + '</li>'
            + '<li>' + valOrDots(ang[1], DOTS_SM) + '</li>'
            + '<li>' + valOrDots(ang[2], DOTS_SM) + '</li>'
            + '</ol></div>'
            + '</div>';
    }

    function getBukuRows() {
        try {
            const arr = JSON.parse(getVal('inpBmdBukuRows') || '[]');
            return Array.isArray(arr) ? arr : [];
        } catch (e) {
            return [];
        }
    }

    function getActiveBukuParts() {
        const raw = getVal('inpBmdBukuParts') || '1,2,3,4,5,6';
        return raw.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    }

    function getFoto(slot) {
        return getVal('inpBmdFoto' + slot);
    }

    function renderHapusRumdin() {
        const meta = getKopMeta();
        const namaSek = getVal('inpBmdNamaSekolah') || meta.nama_sekolah;
        const npsn = getVal('inpBmdNpsn') || meta.npsn;
        const alamat = valOrDots(getVal('inpBmdAlamat'), DOTS_SM);
        const jenisBrg = getVal('inpBmdJenisBarang') || 'Rumah Dinas';
        const kodeBrg = valOrDots(getVal('inpBmdKodeBarang'), DOTS_SM);
        const noReg = valOrDots(getVal('inpBmdNoRegister'), DOTS_SM);
        const thn = valOrDots(getVal('inpBmdTahunPerolehan'), DOTS_SM);
        const luasRaw = getVal('inpBmdLuas');
        const luasTxt = luasRaw ? (esc(luasRaw) + ' m²') : '................ m²';
        const nilaiRaw = getVal('inpBmdNilai');
        const nilaiTxt = nilaiRaw ? ('Rp ' + esc(nilaiRaw)) : 'Rp ........................';
        const kondisi = valOrDots(getVal('inpBmdKondisi'), DOTS_SM);
        const sblmNo = valOrDots(getVal('inpBmdSuratSebelumNo'), '................');
        const sblmTgl = valOrDots(getVal('inpBmdSuratSebelumTgl'), '................');
        const uraian = getVal('inpBmdUraianFisik');

        const identRows = [
            { no: '1.', label: 'Nama Sekolah', valueHtml: esc(namaSek) },
            { no: '2.', label: 'NPSN', valueHtml: esc(npsn) },
            { no: '3.', label: 'Alamat', valueHtml: alamat },
            { no: '4.', label: 'Jenis Barang', valueHtml: esc(jenisBrg) },
            { no: '5.', label: 'Kode Barang', valueHtml: kodeBrg },
            { no: '6.', label: 'Nomor Register', valueHtml: noReg },
            { no: '7.', label: 'Tahun Perolehan', valueHtml: thn },
            { no: '8.', label: 'Luas Bangunan', valueHtml: luasTxt },
            { no: '9.', label: 'Nilai Perolehan', valueHtml: nilaiTxt },
            { no: '10.', label: 'Kondisi Bangunan', valueHtml: kondisi },
        ];

        const page1Html = '<div class="sr-bmd-doc">'
            + buildDinasHeaderHtml('Usulan Penghapusan Barang Milik Daerah Berupa Rumah Dinas')
            + '<p class="sr-bmd-p">Dengan hormat,</p>'
            + '<p class="sr-bmd-p">Sehubungan dengan pengelolaan Barang Milik Daerah (BMD) pada satuan pendidikan, bersama ini kami mengajukan tindak lanjut usulan penghapusan BMD berupa bangunan rumah dinas yang berada di lingkungan sekolah kami.</p>'
            + '<p class="sr-bmd-p">Adapun identitas objek dimaksud adalah sebagai berikut:</p>'
            + buildKvTableHtml(identRows, false, false)
            + '<p class="sr-bmd-p">Adapun pertimbangan pengajuan usulan penghapusan adalah bahwa bangunan rumah dinas tersebut saat ini berada dalam kondisi ' + kondisi + ' sehingga sudah tidak dapat dimanfaatkan secara optimal sesuai peruntukannya.</p>'
            + '<p class="sr-bmd-p">Sebelumnya, pihak sekolah telah menyampaikan usulan penghapusan terhadap bangunan dimaksud melalui surat Nomor ' + sblmNo + ' tanggal ' + sblmTgl + '.</p>'
            + '<p class="sr-bmd-p">Sehubungan dengan hal tersebut, kami memohon kepada Kepala Dinas Pendidikan Kabupaten Bogor agar dapat menindaklanjuti usulan penghapusan tersebut melalui penelitian dan verifikasi kondisi fisik serta administrasi aset, untuk selanjutnya diproses sesuai ketentuan pengelolaan Barang Milik Daerah.</p>'
            + '<p class="sr-bmd-p">Sebagai bahan pendukung, bersama ini kami lampirkan:</p>'
            + '<ol class="sr-bmd-ol"><li>Kartu Inventaris Barang (KIB) bangunan;</li><li>Dokumentasi foto kondisi bangunan terkini;</li><li>Salinan surat usulan penghapusan sebelumnya;</li><li>Dokumen pendukung lainnya.</li></ol>'
            + '<p class="sr-bmd-p">Demikian surat usulan ini kami sampaikan. Atas perhatian dan tindak lanjut Bapak, kami mengucapkan terima kasih.</p>'
            + buildSignBoxHtml({ showDate: false })
            + '</div>';

        const lampIdentRows = [
            { no: '1.', label: 'Nama Barang', valueHtml: esc(jenisBrg) },
            { no: '2.', label: 'Kode Barang', valueHtml: kodeBrg },
            { no: '3.', label: 'Nomor Register', valueHtml: noReg },
            { no: '4.', label: 'Tahun Perolehan', valueHtml: thn },
            { no: '5.', label: 'Luas Bangunan', valueHtml: luasTxt },
            { no: '6.', label: 'Nilai Perolehan', valueHtml: nilaiTxt },
            { no: '7.', label: 'Kondisi Bangunan', valueHtml: kondisi },
        ];

        const captions = [
            'Foto 1 : Tampak depan bangunan.',
            'Foto 2 : Kondisi bagian dalam bangunan.',
            'Foto 3 : Kondisi kerusakan bangunan.',
            'Foto 4 : Kondisi keseluruhan bangunan.'
        ];
        const fotos = [getFoto(1), getFoto(2), getFoto(3), getFoto(4)];
        const hasAnyFoto = fotos.some(Boolean);

        let fotoSectionHtml = '';
        if (hasAnyFoto) {
            fotoSectionHtml = '<div class="sr-bmd-lamp-photo-grid">';
            fotos.forEach(function (src, i) {
                fotoSectionHtml += '<div class="sr-bmd-lamp-photo-slot">'
                    + '<div class="cap">' + esc(captions[i]) + '</div>'
                    + (src ? '<img src="' + esc(src) + '" alt="Foto ' + (i + 1) + '">' : '<div style="height:48mm;display:flex;align-items:center;justify-content:center;color:#64748b;font-size:9.5pt">(Belum ada foto)</div>')
                    + '</div>';
            });
            fotoSectionHtml += '</div>';
        } else {
            fotoSectionHtml = '<div class="sr-bmd-lamp-photo-list">'
                + captions.map(function (c) { return '<div class="sr-bmd-lamp-photo-item">' + esc(c) + '</div>'; }).join('')
                + '</div>';
        }

        const uraianHtml = uraian
            ? '<p class="sr-bmd-p" style="white-space:pre-line;margin-top:4px">' + esc(uraian) + '</p>'
            : '<div class="sr-bmd-dots-box">'
                + '........................................................................................................................................<br>'
                + '........................................................................................................................................<br>'
                + '........................................................................................................................................<br>'
                + '........................................................................................................................................'
                + '</div>';

        const page2Html = '<div class="sr-bmd-doc">'
            + '<div class="sr-bmd-title" style="margin-top:0"><h3>LAMPIRAN IDENTIFIKASI DAN DOKUMENTASI RUMAH DINAS</h3></div>'
            + buildKvTableHtml([
                { label: 'Nama Sekolah', valueHtml: esc(namaSek) },
                { label: 'Alamat', valueHtml: alamat },
            ], true, true)
            + '<div class="sr-bmd-sec-h">A. IDENTITAS ASET</div>'
            + buildKvTableHtml(lampIdentRows, false, true)
            + '<div class="sr-bmd-sec-h">B. KONDISI FISIK</div>'
            + '<div style="margin-bottom:2px">Uraian kondisi bangunan:</div>'
            + uraianHtml
            + '<div class="sr-bmd-sec-h">C. DOKUMENTASI FOTO</div>'
            + fotoSectionHtml
            + buildSignBoxHtml({ showDate: true })
            + '</div>';

        return { page1Html: page1Html, extraPages: [page2Html], hidePage1: false };
    }

    function renderAlihRumdin() {
        const meta = getKopMeta();
        const namaSek = getVal('inpBmdNamaSekolah') || meta.nama_sekolah;
        const nomor = getVal('inpNomorSurat') || DOTS_SM;
        const noBpk = getVal('inpBmdNoBpk') || '37/173/T/ST/DJPKN-V. BDG/PPD. 03/12/2026';
        const peruntukan = valOrDots(getVal('inpBmdPeruntukanAlih'), '........................................................................');
        const tempatAlih = getVal('inpBmdTempatAlih') || 'Bogor';

        const page1Html = '<div class="sr-bmd-doc">'
            + '<div class="sr-bmd-title"><h3>SURAT PERNYATAAN PERMOHONAN ALIH FUNGSI RUMAH DINAS</h3>'
            + '<div class="nom">Nomor: ' + esc(nomor) + '</div></div>'
            + '<p class="sr-bmd-p">Yang bertanda tangan di bawah ini:</p>'
            + buildKvTableHtml(buildKepsekIdentityRows(true, false, true), true, true)
            + '<p class="sr-bmd-p" style="margin-top:8px">Dengan ini menyatakan bahwa:</p>'
            + '<ol class="sr-bmd-ol">'
            + '<li>Rumah dinas yang berlokasi di lingkungan ' + esc(namaSek) + ' merupakan Barang Milik Daerah Pemerintah Kabupaten Bogor yang selama ini digunakan sebagai rumah dinas.</li>'
            + '<li>Sehubungan dengan tindak lanjut hasil pemeriksaan Badan Pemeriksa Keuangan Republik Indonesia sebagaimana tercantum dalam Surat BPK RI Nomor: ' + esc(noBpk) + ', rumah dinas tersebut direncanakan untuk dikosongkan oleh penghuni.</li>'
            + '<li>Berdasarkan kebutuhan penyelenggaraan pendidikan di sekolah, kami bermaksud mengajukan permohonan alih fungsi atas rumah dinas dimaksud setelah dilakukan pengosongan.</li>'
            + '<li>Alih fungsi yang dimohonkan adalah untuk digunakan sebagai fasilitas penunjang kegiatan belajar mengajar dan/atau kebutuhan operasional sekolah, yaitu: ' + peruntukan + '.</li>'
            + '<li>Pengajuan alih fungsi ini dimaksudkan untuk mengoptimalkan pemanfaatan Barang Milik Daerah agar dapat menunjang peningkatan pelayanan pendidikan di lingkungan sekolah.</li>'
            + '<li>Kami bersedia mengikuti proses penelitian, kajian, verifikasi, serta ketentuan administrasi dan persetujuan dari pejabat yang berwenang sesuai dengan peraturan perundang-undangan mengenai pengelolaan Barang Milik Daerah.</li>'
            + '</ol>'
            + '<p class="sr-bmd-p">Demikian surat pernyataan permohonan alih fungsi ini dibuat dengan sebenar-benarnya untuk menjadi bahan pertimbangan dan tindak lanjut sebagaimana mestinya.</p>'
            + buildSignBoxHtml({ showDate: true, tempat: tempatAlih })
            + '</div>';

        function buildTapakBox(title, slot) {
            const src = getFoto(slot);
            return '<table class="sr-bmd-photo-frame-tbl">'
                + '<thead><tr><th>' + esc(title) + '</th></tr></thead>'
                + '<tbody><tr><td>' + (src ? '<img src="' + esc(src) + '" alt="' + esc(title) + '">' : '') + '</td></tr></tbody>'
                + '</table>';
        }

        const page2Html = '<div class="sr-bmd-doc">'
            + '<div class="sr-bmd-title" style="margin-top:0"><h3>FOTO/GAMBAR RUMAH DINAS</h3></div>'
            + buildTapakBox('TAPAK DEPAN', 1)
            + buildTapakBox('TAPAK BELAKANG', 2)
            + '</div>';

        const page3Html = '<div class="sr-bmd-doc">'
            + buildTapakBox('TAPAK SAMPING KANAN', 3)
            + buildTapakBox('TAPAK SAMPING KIRI', 4)
            + '</div>';

        return { page1Html: page1Html, extraPages: [page2Html, page3Html], hidePage1: false };
    }

    function renderHilangRumdin() {
        const meta = getKopMeta();
        const namaSek = getVal('inpBmdNamaSekolah') || meta.nama_sekolah;
        const npsn = getVal('inpBmdNpsn') || meta.npsn;
        const alamat = valOrDots(getVal('inpBmdAlamat'), DOTS_SM);
        const jenisBrg = getVal('inpBmdJenisBarang') || 'Rumah Dinas';
        const lokasi = valOrDots(getVal('inpBmdLokasiAreal'), DOTS_SM);
        const thnRaw = getVal('inpBmdTahunPerolehan');
        const thnTxt = thnRaw ? esc(thnRaw) : (DOTS_SM + ' (apabila diketahui)');
        const kdRegRaw = [getVal('inpBmdKodeBarang'), getVal('inpBmdNoRegister')].filter(Boolean).join(' / ');
        const kdRegTxt = kdRegRaw ? esc(kdRegRaw) : (DOTS_SM + ' (apabila tersedia)');
        const noSket = getVal('inpBmdNoSub1Hilang') || DOTS_SM;

        const identRows = [
            { no: '1.', label: 'Nama Sekolah', valueHtml: esc(namaSek) },
            { no: '2.', label: 'NPSN', valueHtml: esc(npsn) },
            { no: '3.', label: 'Alamat', valueHtml: alamat },
            { no: '4.', label: 'Jenis Barang', valueHtml: esc(jenisBrg) },
            { no: '5.', label: 'Lokasi/Areal Bangunan', valueHtml: lokasi },
            { no: '6.', label: 'Tahun Pembangunan/Perolehan', valueHtml: thnTxt },
            { no: '7.', label: 'Kode Barang/Nomor Register', valueHtml: kdRegTxt },
        ];

        const page1Html = '<div class="sr-bmd-doc">'
            + buildDinasHeaderHtml('Usulan Penertiban Administrasi BMD Berupa Rumah Dinas yang Tidak Diketahui Keberadaan Fisiknya')
            + '<p class="sr-bmd-p">Dengan hormat,</p>'
            + '<p class="sr-bmd-p">Dalam rangka tertib administrasi pengelolaan Barang Milik Daerah (BMD) pada satuan pendidikan, bersama ini kami menyampaikan usulan penertiban administrasi terkait bangunan rumah dinas yang sebelumnya diketahui pernah berada di lingkungan sekolah kami.</p>'
            + '<p class="sr-bmd-p">Adapun identitas objek dimaksud:</p>'
            + buildKvTableHtml(identRows, false, false)
            + '<p class="sr-bmd-p">Berdasarkan informasi dan penelusuran awal pihak sekolah, bangunan rumah dinas tersebut sebelumnya diketahui pernah ada, namun saat ini keberadaan fisiknya sudah tidak diketahui dan tidak ditemukan dalam kondisi bangunan sebagaimana mestinya.</p>'
            + '<p class="sr-bmd-p">Selain itu, berdasarkan pemeriksaan administrasi awal, bangunan tersebut sudah tidak tercatat dalam Kartu Inventaris Barang (KIB) sekolah. Pihak sekolah juga belum memiliki dokumen yang dapat memastikan waktu, proses, maupun penyebab tidak diketahuinya keberadaan fisik bangunan tersebut.</p>'
            + '<p class="sr-bmd-p">Sehubungan dengan hal tersebut, kami memohon kepada Kepala Dinas Pendidikan Kabupaten Bogor agar dapat:</p>'
            + '<ol class="sr-bmd-ol">'
            + '<li>Melakukan penelusuran terhadap riwayat keberadaan bangunan rumah dinas dimaksud.</li>'
            + '<li>Melakukan verifikasi terhadap lokasi atau areal yang sebelumnya diketahui sebagai tempat berdirinya bangunan.</li>'
            + '<li>Melakukan penelusuran administrasi terhadap riwayat pencatatan aset pada dokumen inventaris maupun sistem informasi pengelolaan BMD.</li>'
            + '<li>Memberikan arahan dan tindak lanjut terhadap status administrasi aset dimaksud.</li>'
            + '<li>Apabila masih terdapat pencatatan aset pada administrasi pemerintah daerah, agar diproses lebih lanjut sesuai ketentuan pengelolaan Barang Milik Daerah.</li>'
            + '</ol>'
            + '<p class="sr-bmd-p">Sebagai bahan pendukung, bersama ini kami lampirkan:</p>'
            + '<ol class="sr-bmd-ol"><li>Surat keterangan Kepala Sekolah mengenai keberadaan fisik bangunan;</li><li>Dokumen pendukung atau informasi riwayat aset apabila tersedia;</li><li>Dokumentasi lokasi apabila tersedia.</li></ol>'
            + '<p class="sr-bmd-p">Demikian surat usulan ini kami sampaikan. Atas perhatian dan tindak lanjut Bapak, kami mengucapkan terima kasih.</p>'
            + buildSignBoxHtml({ showDate: false })
            + '</div>';

        const page2Html = getKopHeaderHtml()
            + '<div class="sr-bmd-doc">'
            + '<div class="sr-bmd-title underlined"><h3>SURAT KETERANGAN</h3>'
            + '<div class="nom">Nomor : ' + esc(noSket) + '</div></div>'
            + '<p class="sr-bmd-p">Yang bertanda tangan di bawah ini:</p>'
            + buildKvTableHtml(buildKepsekIdentityRows(false, true, false), true, true)
            + '<p class="sr-bmd-p" style="margin-top:8px">Dengan ini menerangkan bahwa:</p>'
            + '<ol class="sr-bmd-ol">'
            + '<li>Sebelumnya diketahui terdapat bangunan rumah dinas yang berada di lingkungan/area ' + lokasi + '.</li>'
            + '<li>Berdasarkan informasi dan penelusuran yang diketahui pihak sekolah, keberadaan fisik bangunan rumah dinas tersebut saat ini sudah tidak diketahui.</li>'
            + '<li>Pihak sekolah tidak memiliki informasi dan dokumen yang dapat memastikan waktu maupun penyebab tidak diketahuinya keberadaan fisik bangunan tersebut.</li>'
            + '<li>Berdasarkan pemeriksaan administrasi awal, bangunan rumah dinas dimaksud sudah tidak tercatat dalam Kartu Inventaris Barang (KIB) sekolah.</li>'
            + '<li>Pihak sekolah belum dapat memastikan status terakhir bangunan tersebut, baik dari sisi keberadaan fisik maupun riwayat administrasi asetnya.</li>'
            + '</ol>'
            + '<p class="sr-bmd-p">Surat keterangan ini dibuat berdasarkan informasi dan penelusuran yang diketahui oleh pihak sekolah untuk digunakan sebagai dokumen pendukung usulan penertiban administrasi Barang Milik Daerah kepada Dinas Pendidikan Kabupaten Bogor.</p>'
            + '<p class="sr-bmd-p">Demikian surat keterangan ini dibuat dengan sebenarnya agar dapat digunakan sebagaimana mestinya.</p>'
            + buildSignBoxHtml({ showDate: true })
            + '</div>';

        return { page1Html: page1Html, extraPages: [page2Html], hidePage1: false };
    }

    function renderKlarifikasiBuku() {
        const meta = getKopMeta();
        const namaSek = getVal('inpBmdNamaSekolah') || meta.nama_sekolah;
        const kec = getVal('inpBmdKecamatan') || meta.kecamatan || 'Cigombong';
        const thnBukuRaw = getVal('inpBmdTahunBuku');
        const thnBukuHtml = thnBukuRaw ? ('<strong>' + esc(thnBukuRaw) + '</strong>') : '<strong>(Sesuaikan Dengan Pencatatan Atisisbada)</strong>';
        const kdBuku = getVal('inpBmdKodeBarangBuku') || '1.3.5';
        const klpBuku = getVal('inpBmdKelompokBuku') || 'Buku Pelajaran Siswa';
        const regBuku = getVal('inpBmdRegBuku') || 'Sebagaimana tercantum dalam daftar data Atisisbada terlampir.';

        const noSub1 = getVal('inpBmdNoSub1') || DOTS_SM;
        const noSub2 = getVal('inpBmdNoSub2') || DOTS_SM;
        const noSub3 = getVal('inpBmdNoSub3') || DOTS_SM;
        const noSub4 = getVal('inpBmdNoSub4') || DOTS_SM;

        const parts = getActiveBukuParts();
        const hasPart = function (p) { return parts.indexOf(String(p)) !== -1; };

        // 1. Surat Pengantar
        const doc1 = '<div class="sr-bmd-doc">'
            + buildDinasHeaderHtml('Klarifikasi Pencatatan Barang Milik Daerah Berupa Buku')
            + '<p class="sr-bmd-p">Dengan hormat,</p>'
            + '<p class="sr-bmd-p">Sehubungan dengan pelaksanaan penertiban administrasi Barang Milik Daerah berupa buku pelajaran siswa yang tercatat pada aplikasi Atisisbada, bersama ini kami sampaikan bahwa berdasarkan hasil pemeriksaan awal terhadap data inventaris dan kondisi fisik barang di sekolah, ditemukan adanya pencatatan buku secara gelondongan.</p>'
            + '<p class="sr-bmd-p">Barang dimaksud merupakan buku pelajaran dengan tahun perolehan ' + thnBukuHtml + ' yang secara fisik masih tersedia di sekolah. Namun demikian, dokumen sumber pengadaan berupa SPJ dan dokumen pendukung lainnya belum ditemukan setelah dilakukan penelusuran terhadap arsip administrasi sekolah.</p>'
            + '<p class="sr-bmd-p">Berkenaan dengan hal tersebut, kami mengajukan permohonan klarifikasi dan arahan tindak lanjut terhadap pencatatan Barang Milik Daerah dimaksud, agar proses penertiban administrasi dan pengelolaan barang dapat dilaksanakan sesuai ketentuan yang berlaku.</p>'
            + '<p class="sr-bmd-p">Sebagai bahan pertimbangan, bersama ini kami lampirkan:</p>'
            + '<ol class="sr-bmd-ol">'
            + '<li>Surat Keterangan Penelusuran Dokumen;</li>'
            + '<li>Berita Acara Pemeriksaan Fisik Buku;</li>'
            + '<li>Surat Keterangan Pencatatan Buku Secara Gelondongan;</li>'
            + '<li>Daftar Rincian Buku Hasil Pemeriksaan Fisik;</li>'
            + '<li>Cetakan data Atisisbada;</li>'
            + '<li>Dokumentasi foto.</li>'
            + '</ol>'
            + '<p class="sr-bmd-p">Demikian disampaikan, atas perhatian dan arahannya kami ucapkan terima kasih.</p>'
            + buildSignBoxHtml({ showDate: false, parenName: true })
            + '</div>';

        const extraPages = [];

        // 2. Surat Pernyataan Kesalahan Input
        if (hasPart(2)) {
            extraPages.push(getKopHeaderHtml() + '<div class="sr-bmd-doc">'
                + '<div class="sr-bmd-title"><h3>SURAT PERNYATAAN KETERANGAN KESALAHAN INPUT DATA BARANG MILIK DAERAH BERUPA BUKU</h3>'
                + '<div class="nom">Nomor: ' + esc(noSub1) + '</div></div>'
                + '<p class="sr-bmd-p">Yang bertanda tangan di bawah ini:</p>'
                + buildKvTableHtml(buildKepsekIdentityRows(true, false, false), true, true)
                + '<p class="sr-bmd-p" style="margin-top:8px">Dengan ini menyatakan bahwa berdasarkan hasil pemeriksaan data inventaris Barang Milik Daerah pada aplikasi Atisisbada dan pemeriksaan fisik di sekolah, terdapat pencatatan Barang Milik Daerah berupa buku pelajaran siswa dengan kondisi sebagai berikut:</p>'
                + '<ol class="sr-bmd-ol">'
                + '<li>Barang berupa buku pelajaran siswa merupakan barang dengan tahun perolehan ' + thnBukuHtml + '.</li>'
                + '<li>Dalam aplikasi Atisisbada, barang tersebut tercatat secara gelondongan atau gabungan dalam satu pencatatan dan belum menggambarkan rincian jenis, judul, serta jumlah buku secara individual.</li>'
                + '<li>Berdasarkan hasil pemeriksaan fisik, buku-buku tersebut masih tersedia di lingkungan sekolah dan telah dilakukan pendataan ulang untuk mengetahui jenis, jumlah, serta kondisi fisik yang sebenarnya.</li>'
                + '<li>Berdasarkan hasil penelusuran arsip administrasi sekolah, dokumen sumber pengadaan berupa SPJ dan dokumen pendukung lainnya belum ditemukan.</li>'
                + '<li>Kondisi pencatatan tersebut memerlukan klarifikasi dan penertiban administrasi agar data inventaris Barang Milik Daerah dapat disesuaikan dengan hasil pemeriksaan fisik dan ketentuan penatausahaan yang berlaku.</li>'
                + '</ol>'
                + '<p class="sr-bmd-p">Sehubungan dengan hal tersebut, kami menyatakan bahwa keterangan ini dibuat berdasarkan hasil pemeriksaan fisik dan penelusuran administrasi yang tersedia, serta memohon agar dilakukan penelitian dan arahan lebih lanjut terhadap pencatatan Barang Milik Daerah dimaksud.</p>'
                + '<p class="sr-bmd-p">Demikian surat pernyataan ini dibuat dengan sebenarnya dan penuh tanggung jawab untuk digunakan sebagai dokumen pendukung proses klarifikasi dan penertiban administrasi Barang Milik Daerah pada Dinas Pendidikan Kabupaten Bogor.</p>'
                + buildSignBoxHtml({ showDate: true, preTitle: 'Yang Membuat Pernyataan,', noComma: true, materai: getChecked('chkBmdMaterai') })
                + '</div>');
        }

        // 3. Surat Keterangan Penelusuran Dokumen
        if (hasPart(3)) {
            extraPages.push(getKopHeaderHtml() + '<div class="sr-bmd-doc">'
                + '<div class="sr-bmd-title"><h3>SURAT KETERANGAN PENELUSURAN DOKUMEN PENGADAAN BARANG</h3>'
                + '<div class="nom">Nomor: ' + esc(noSub2) + '</div></div>'
                + '<p class="sr-bmd-p">Yang bertanda tangan di bawah ini:</p>'
                + buildKvTableHtml(buildKepsekIdentityRows(false, false, false), true, true)
                + '<p class="sr-bmd-p" style="margin-top:8px">Dengan ini menerangkan bahwa:</p>'
                + '<ol class="sr-bmd-ol">'
                + '<li>Terdapat Barang Milik Daerah berupa buku pelajaran siswa yang tercatat dalam aplikasi Atisisbada dengan tahun perolehan ' + thnBukuHtml + '.</li>'
                + '<li>Berdasarkan penelusuran administrasi sekolah, dokumen sumber pengadaan berupa SPJ beserta dokumen pendukung lainnya belum ditemukan.</li>'
                + '<li>Penelusuran telah dilakukan terhadap arsip administrasi sekolah yang tersedia, termasuk dokumen inventaris dan dokumen pertanggungjawaban pengadaan yang masih tersimpan.</li>'
                + '<li>Secara fisik, buku-buku dimaksud masih tersedia di lingkungan sekolah dan telah dilakukan pemeriksaan serta pendataan ulang.</li>'
                + '<li>Surat keterangan ini dibuat untuk menjelaskan kondisi ketersediaan dokumen administrasi berdasarkan hasil penelusuran yang telah dilakukan, bukan sebagai pengganti SPJ atau bukti pertanggungjawaban pengadaan.</li>'
                + '</ol>'
                + '<p class="sr-bmd-p">Demikian surat keterangan ini dibuat dengan sebenarnya untuk digunakan sebagai dokumen pendukung klarifikasi dan penertiban administrasi Barang Milik Daerah.</p>'
                + buildSignBoxHtml({ showDate: true, parenName: true })
                + '</div>');
        }

        // 4. Surat Keterangan Pencatatan Gelondongan
        if (hasPart(4)) {
            extraPages.push(getKopHeaderHtml() + '<div class="sr-bmd-doc">'
                + '<div class="sr-bmd-title"><h3>SURAT KETERANGAN PENCATATAN BARANG MILIK DAERAH BERUPA BUKU SECARA GELONDONGAN</h3>'
                + '<div class="nom">Nomor: ' + esc(noSub3) + '</div></div>'
                + '<p class="sr-bmd-p">Yang bertanda tangan di bawah ini:</p>'
                + buildKvTableHtml(buildKepsekIdentityRows(false, false, false), true, true)
                + '<p class="sr-bmd-p" style="margin-top:8px">Dengan ini menerangkan bahwa berdasarkan hasil pemeriksaan data inventaris Barang Milik Daerah pada aplikasi Atisisbada, diketahui bahwa barang berupa buku pelajaran siswa tercatat secara gelondongan atau gabungan dalam satu pencatatan.</p>'
                + '<p class="sr-bmd-p">Adapun kondisi pencatatan tersebut adalah sebagai berikut:</p>'
                + '<ol class="sr-bmd-ol">'
                + '<li>Barang tercatat pada kelompok Aset Lainnya dengan kode barang ' + esc(kdBuku) + '.</li>'
                + '<li>Pencatatan barang berupa buku dilakukan secara gabungan dan belum menggambarkan rincian masing-masing judul atau jenis buku secara individual.</li>'
                + '<li>Berdasarkan pemeriksaan fisik, buku-buku tersebut masih tersedia di lingkungan sekolah.</li>'
                + '<li>Untuk memperoleh data aktual, telah dilakukan pendataan ulang berdasarkan jenis buku, jumlah eksemplar, dan kondisi fisik barang.</li>'
                + '<li>Hasil pendataan ulang dituangkan dalam daftar rincian buku sebagai lampiran surat keterangan ini.</li>'
                + '</ol>'
                + '<p class="sr-bmd-p">Surat keterangan ini dibuat untuk memberikan penjelasan mengenai kondisi pencatatan barang berdasarkan data yang tersedia pada aplikasi Atisisbada dan hasil pemeriksaan fisik di sekolah.</p>'
                + '<p class="sr-bmd-p">Demikian surat keterangan ini dibuat dengan sebenarnya untuk digunakan sebagai bahan klarifikasi dan penertiban administrasi Barang Milik Daerah.</p>'
                + buildSignBoxHtml({ showDate: true, parenName: true })
                + '</div>');
        }

        // 5. Berita Acara Pemeriksaan dan Penelitian Fisik
        if (hasPart(5)) {
            const baIso = getVal('inpBmdBaTanggal');
            let baHari = '........', baTglNum = '........', baBulan = '........', baTahun = '........';
            if (baIso && /^\d{4}-\d{2}-\d{2}$/.test(baIso)) {
                const p = baIso.split('-');
                const bulanMap = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                baHari = fmtHariIndo(baIso);
                baTglNum = String(parseInt(p[2], 10));
                baBulan = bulanMap[parseInt(p[1], 10)] || p[1];
                baTahun = p[0];
            }
            const baTempat = valOrDots(getVal('inpBmdBaTempat') || namaSek, DOTS_SM);
            const tempat = getVal('inpBmdTempatSurat') || meta.tempat_ttd || 'Cigombong';
            const tglIso = getVal('inpTanggalSurat');
            const tglTxt = tglIso ? fmtTglIndo(tglIso) : '.................. 2026';

            const baIdentRows = [
                { no: '1.', label: 'Nama Sekolah', valueHtml: esc(namaSek) },
                { no: '2.', label: 'Kecamatan', valueHtml: esc(kec) },
                { no: '3.', label: 'Kode Barang', valueHtml: esc(kdBuku) + ' (sesuai data Atisisbada)' },
                { no: '4.', label: 'Kelompok Barang', valueHtml: esc(klpBuku) },
                { no: '5.', label: 'Tahun Perolehan', valueHtml: thnBukuHtml },
                { no: '6.', label: 'Nomor Register/Kode Pencatatan', valueHtml: esc(regBuku) },
            ];

            extraPages.push(getKopHeaderHtml() + '<div class="sr-bmd-doc">'
                + '<div class="sr-bmd-title"><h3>BERITA ACARA PEMERIKSAAN DAN PENELITIAN FISIK BARANG MILIK DAERAH BERUPA BUKU</h3>'
                + '<div class="nom">Nomor: ' + esc(noSub4) + '</div></div>'
                + '<p class="sr-bmd-p">Pada hari ini ' + esc(baHari) + ' tanggal ' + esc(baTglNum) + ' bulan ' + esc(baBulan) + ' tahun ' + esc(baTahun) + ', bertempat di ' + baTempat + ', kami yang bertanda tangan di bawah ini telah melakukan pemeriksaan dan penelitian fisik terhadap Barang Milik Daerah berupa buku pelajaran siswa yang tercatat pada aplikasi Atisisbada.</p>'
                + '<p class="sr-bmd-p">Pemeriksaan dilaksanakan dengan mencocokkan data inventaris dengan keberadaan fisik buku di sekolah, dengan hasil sebagai berikut:</p>'
                + '<div class="sr-bmd-sec-h">I. IDENTITAS DATA BARANG MILIK DAERAH</div>'
                + buildKvTableHtml(baIdentRows, false, false)
                + '<div class="sr-bmd-sec-h">II. HASIL PEMERIKSAAN DAN PENELITIAN FISIK</div>'
                + '<p class="sr-bmd-p" style="margin-bottom:4px">Berdasarkan pemeriksaan fisik yang telah dilaksanakan, diperoleh hasil sebagai berikut:</p>'
                + '<ol class="sr-bmd-ol">'
                + '<li>Buku pelajaran siswa yang tercatat pada aplikasi Atisisbada masih terdapat secara fisik di lingkungan sekolah.</li>'
                + '<li>Data pencatatan pada aplikasi Atisisbada masih tercatat secara gelondongan/kelompok dan belum merinci judul atau jenis buku secara satuan.</li>'
                + '<li>Berdasarkan hasil pemeriksaan fisik, telah dilakukan pendataan terhadap judul/jenis buku, jenjang/kelas, jumlah eksemplar, serta kondisi fisik buku sebagaimana tercantum dalam lampiran berita acara ini.</li>'
                + '<li>Dokumen pendukung pengadaan berupa SPJ atau dokumen sumber perolehan buku belum ditemukan setelah dilakukan penelusuran oleh pihak sekolah, khususnya terhadap perolehan buku tahun ' + thnBukuHtml + '.</li>'
                + '<li>Hasil pemeriksaan fisik ini merupakan gambaran kondisi barang yang ditemukan pada saat pemeriksaan dan tidak dimaksudkan sebagai dasar perubahan nilai atau penghapusan pencatatan BMD secara sepihak.</li>'
                + '</ol>'
                + '<div class="sr-bmd-sec-h">III. KESIMPULAN</div>'
                + '<p class="sr-bmd-p" style="margin-bottom:4px">Berdasarkan hasil pemeriksaan dan penelitian fisik tersebut, dapat disimpulkan bahwa:</p>'
                + '<ol class="sr-bmd-ol">'
                + '<li>Terdapat buku pelajaran siswa yang masih dikuasai dan ditemukan secara fisik di lingkungan sekolah.</li>'
                + '<li>Pencatatan buku pada aplikasi Atisisbada masih berbentuk gelondongan sehingga belum sepenuhnya menggambarkan rincian fisik buku berdasarkan judul atau jenisnya.</li>'
                + '<li>Dokumen SPJ atau dokumen sumber pengadaan belum ditemukan oleh pihak sekolah.</li>'
                + '<li>Diperlukan penelitian dan arahan lebih lanjut dari Dinas Pendidikan dan perangkat daerah yang berwenang dalam pengelolaan BMD terkait penertiban administrasi dan kesesuaian data pencatatan barang tersebut.</li>'
                + '</ol>'
                + '<p class="sr-bmd-p">Demikian Berita Acara ini dibuat dengan sebenarnya berdasarkan hasil pemeriksaan fisik dan penelusuran dokumen yang telah dilakukan, untuk dipergunakan sebagaimana mestinya.</p>'
                + '<div class="sr-bmd-date-top" style="margin-top:10px">' + esc(tempat) + ', ' + esc(tglTxt) + '</div>'
                + buildDualTimSignHtml()
                + '</div>');
        }

        // 6. Daftar Rincian Hasil Pemeriksaan Fisik Buku
        if (hasPart(6)) {
            const rows = getBukuRows();
            let totalJml = 0;
            let hasNumeric = false;
            let rowsHtml = '';
            rows.forEach(function (r, idx) {
                const jStr = String(r.jumlah ?? '').trim();
                const jNum = Number(jStr);
                if (jStr !== '' && !isNaN(jNum)) {
                    totalJml += jNum;
                    hasNumeric = true;
                }
                rowsHtml += '<tr>'
                    + '<td class="c">' + (idx + 1) + '</td>'
                    + '<td>' + esc(r.nama || '') + '</td>'
                    + '<td class="c">' + esc(r.kelas || '') + '</td>'
                    + '<td class="c">' + esc(jStr) + '</td>'
                    + '<td class="c">' + esc(r.kondisi || 'Baik/Rusak Berat') + '</td>'
                    + '</tr>';
            });
            rowsHtml += '<tr><td></td><td><strong>Jumlah</strong></td><td></td><td class="c"><strong>' + (hasNumeric ? esc(totalJml) : '') + '</strong></td><td></td></tr>';

            extraPages.push('<div class="sr-bmd-doc">'
                + '<div class="sr-bmd-title" style="margin-top:0"><h3>DAFTAR RINCIAN HASIL PEMERIKSAAN FISIK BUKU PELAJARAN SISWA</h3></div>'
                + buildKvTableHtml([
                    { label: 'Nama Sekolah', valueHtml: esc(namaSek) },
                    { label: 'Kecamatan', valueHtml: esc(kec) },
                    { label: 'Tahun Perolehan', valueHtml: esc(thnBukuRaw || 'Sebelum Tahun 2015') },
                    { label: 'Kode Barang', valueHtml: esc(kdBuku) },
                ], true, true)
                + '<table class="sr-bmd-rincian-tbl">'
                + '<thead><tr><th style="width:10mm">No.</th><th>Nama/Jenis Buku</th><th style="width:28mm">Jenjang/Kelas</th><th style="width:22mm">Jumlah</th><th style="width:36mm">Kondisi</th></tr></thead>'
                + '<tbody>' + rowsHtml + '</tbody>'
                + '</table>'
                + '<div style="margin-top:8px;font-size:10.5pt">Keterangan:</div>'
                + '<ol class="sr-bmd-ol" style="font-size:10.5pt">'
                + '<li>Buku kondisi baik merupakan buku yang masih tersedia dan layak untuk proses pengembalian.</li>'
                + '<li>Buku kondisi rusak berat merupakan buku yang tidak layak digunakan berdasarkan hasil pemeriksaan fisik.</li>'
                + '<li>Daftar ini disusun berdasarkan kondisi fisik barang yang ditemukan pada saat pemeriksaan.</li>'
                + '</ol>'
                + buildDualTimSignHtml()
                + '</div>');
        }

        return { page1Html: doc1, extraPages: extraPages, hidePage1: !hasPart(1) };
    }

    function syncDinasMetadataFields(jenis) {
        if (jenis === 'bmd_alih_rumdin') return;
        const elKep = document.getElementById('inpKepada');
        const elLamp = document.getElementById('inpLampiran');
        const elDi = document.getElementById('inpDiTempat');
        const bmdKpd = getVal('inpBmdTujuanKepada');
        const bmdLamp = getVal('inpBmdLampiran');
        const bmdDi = getVal('inpBmdDiTempat');
        if (elKep && bmdKpd) elKep.value = bmdKpd;
        if (elLamp && bmdLamp) elLamp.value = bmdLamp;
        if (elDi && bmdDi) elDi.value = bmdDi;
    }

    window.syncBmdEditorVisibility = function (jenis) {
        const blocks = document.querySelectorAll('#blkBmdFields [data-bmd-for]');
        blocks.forEach(function (el) {
            const list = (el.getAttribute('data-bmd-for') || '').split(',').map(function (s) { return s.trim(); });
            el.style.display = (list.indexOf(jenis) !== -1) ? 'block' : 'none';
        });

        const lbls = (jenis === 'bmd_alih_rumdin')
            ? ['Foto 1: TAPAK DEPAN', 'Foto 2: TAPAK BELAKANG', 'Foto 3: TAPAK SAMPING KANAN', 'Foto 4: TAPAK SAMPING KIRI']
            : ['Foto 1: Tampak Depan', 'Foto 2: Bagian Dalam', 'Foto 3: Kondisi Kerusakan', 'Foto 4: Keseluruhan'];
        for (let i = 1; i <= 4; i++) {
            const lEl = document.getElementById('lblBmdFoto' + i);
            if (lEl) lEl.textContent = lbls[i - 1];
        }

        const fldJudul = document.getElementById('fldJudulSuratWrap');
        if (fldJudul) {
            fldJudul.style.display = (jenis.indexOf('bmd_') === 0 && jenis !== 'bmd_alih_rumdin') ? 'none' : 'block';
        }
    };

    window.renderBmdPreview = function (jenis, cfg) {
        const paperEl = document.getElementById('suratPaper');
        const bmdFrontWrap = document.getElementById('prevBmdFrontWrap');
        const extraHost = document.getElementById('prevBmdExtraContainer');
        if (!paperEl || !bmdFrontWrap || !extraHost) return;

        syncDinasMetadataFields(jenis);

        let res;
        if (jenis === 'bmd_hapus_rumdin') {
            res = renderHapusRumdin();
        } else if (jenis === 'bmd_alih_rumdin') {
            res = renderAlihRumdin();
        } else if (jenis === 'bmd_hilang_rumdin') {
            res = renderHilangRumdin();
        } else {
            res = renderKlarifikasiBuku();
        }

        paperEl.style.display = res.hidePage1 ? 'none' : 'block';
        bmdFrontWrap.style.display = res.hidePage1 ? 'none' : 'block';
        bmdFrontWrap.innerHTML = res.hidePage1 ? '' : res.page1Html;

        const cls = getPaperClass();
        if (res.extraPages && res.extraPages.length > 0) {
            if (!res.hidePage1) {
                paperEl.classList.add('sr-has-back');
            } else {
                paperEl.classList.remove('sr-has-back');
            }
            extraHost.style.display = 'flex';
            extraHost.innerHTML = res.extraPages.map(function (html) {
                return '<article class="' + cls + '">' + html + '</article>';
            }).join('');
        } else {
            paperEl.classList.remove('sr-has-back');
            extraHost.style.display = 'none';
            extraHost.innerHTML = '';
        }
    };

    function renderBookRowsEditor() {
        const tbody = document.getElementById('tbodyBmdBukuEditor');
        const hiddenInp = document.getElementById('inpBmdBukuRows');
        if (!tbody || !hiddenInp) return;
        const rows = getBukuRows();
        tbody.innerHTML = '';
        rows.forEach(function (r, idx) {
            const tr = document.createElement('tr');
            tr.innerHTML = '<td>' + (idx + 1) + '</td>'
                + '<td><input type="text" data-col="nama" value="' + esc(r.nama || '') + '" placeholder="Judul / Jenis buku..."></td>'
                + '<td><input type="text" data-col="kelas" value="' + esc(r.kelas || '') + '" placeholder="Kls 1-6"></td>'
                + '<td><input type="text" data-col="jumlah" value="' + esc(r.jumlah || '') + '" placeholder="0"></td>'
                + '<td><select data-col="kondisi">'
                + '<option value="Baik/Rusak Berat"' + ((r.kondisi || 'Baik/Rusak Berat') === 'Baik/Rusak Berat' ? ' selected' : '') + '>Baik/Rusak Berat</option>'
                + '<option value="Baik"' + (r.kondisi === 'Baik' ? ' selected' : '') + '>Baik</option>'
                + '<option value="Rusak Berat"' + (r.kondisi === 'Rusak Berat' ? ' selected' : '') + '>Rusak Berat</option>'
                + '<option value="Rusak Sedang"' + (r.kondisi === 'Rusak Sedang' ? ' selected' : '') + '>Rusak Sedang</option>'
                + '<option value="Rusak Ringan"' + (r.kondisi === 'Rusak Ringan' ? ' selected' : '') + '>Rusak Ringan</option>'
                + '</select></td>'
                + '<td><button type="button" class="sr-btn danger bmd-del-row" title="Hapus baris" style="height:26px;padding:0 7px">✕</button></td>';

            tr.querySelectorAll('input, select').forEach(function (inp) {
                inp.addEventListener('input', syncBookRowsFromDom);
                inp.addEventListener('change', syncBookRowsFromDom);
            });
            tr.querySelector('.bmd-del-row').addEventListener('click', function () {
                const cur = getBukuRows();
                if (cur.length <= 1) {
                    cur[0] = { nama: '', kelas: '', jumlah: '', kondisi: 'Baik/Rusak Berat' };
                } else {
                    cur.splice(idx, 1);
                }
                hiddenInp.value = JSON.stringify(cur);
                renderBookRowsEditor();
                if (window.__triggerSuratPreview) window.__triggerSuratPreview();
            });
            tbody.appendChild(tr);
        });
    }

    function syncBookRowsFromDom() {
        const tbody = document.getElementById('tbodyBmdBukuEditor');
        const hiddenInp = document.getElementById('inpBmdBukuRows');
        if (!tbody || !hiddenInp) return;
        const rows = [];
        tbody.querySelectorAll('tr').forEach(function (tr) {
            rows.push({
                nama: tr.querySelector('[data-col="nama"]').value,
                kelas: tr.querySelector('[data-col="kelas"]').value,
                jumlah: tr.querySelector('[data-col="jumlah"]').value,
                kondisi: tr.querySelector('[data-col="kondisi"]').value,
            });
        });
        hiddenInp.value = JSON.stringify(rows);
        if (window.__triggerSuratPreview) window.__triggerSuratPreview();
    }

    function compressImageToDataUrl(file, maxW, quality, cb) {
        const reader = new FileReader();
        reader.onload = function (ev) {
            const img = new Image();
            img.onload = function () {
                let w = img.width, h = img.height;
                if (w > maxW) {
                    h = Math.round(h * (maxW / w));
                    w = maxW;
                }
                const canvas = document.createElement('canvas');
                canvas.width = w;
                canvas.height = h;
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, w, h);
                ctx.drawImage(img, 0, 0, w, h);
                cb(canvas.toDataURL('image/jpeg', quality));
            };
            img.src = ev.target.result;
        };
        reader.readAsDataURL(file);
    }

    function nextSequentialNomor(baseNomor, offset) {
        const s = String(baseNomor || '').trim();
        const m = s.match(/^([^/]+\/)(\d+)(\/.*)$/);
        if (m) {
            const n = parseInt(m[2], 10) + offset;
            const padded = String(n).padStart(m[2].length, '0');
            return m[1] + padded + m[3];
        }
        return s;
    }

    function initBmdControls() {
        renderBookRowsEditor();

        const btnAddRow = document.getElementById('btnBmdAddBookRow');
        if (btnAddRow) {
            btnAddRow.addEventListener('click', function () {
                const cur = getBukuRows();
                cur.push({ nama: '', kelas: '', jumlah: '', kondisi: 'Baik/Rusak Berat' });
                document.getElementById('inpBmdBukuRows').value = JSON.stringify(cur);
                renderBookRowsEditor();
                if (window.__triggerSuratPreview) window.__triggerSuratPreview();
            });
        }

        const partChks = document.querySelectorAll('.bmd-part-chk');
        const hiddenParts = document.getElementById('inpBmdBukuParts');
        partChks.forEach(function (chk) {
            chk.addEventListener('change', function () {
                const sel = [];
                partChks.forEach(function (c) { if (c.checked) sel.push(c.value); });
                if (hiddenParts) hiddenParts.value = sel.length ? sel.join(',') : '1';
                if (window.__triggerSuratPreview) window.__triggerSuratPreview();
            });
        });

        document.querySelectorAll('.bmd-foto-file').forEach(function (inp) {
            inp.addEventListener('change', function () {
                const slot = inp.getAttribute('data-slot');
                const file = inp.files && inp.files[0];
                if (!file) return;
                compressImageToDataUrl(file, 900, 0.72, function (dataUrl) {
                    const hid = document.getElementById('inpBmdFoto' + slot);
                    const thumb = document.getElementById('thumbBmdFoto' + slot);
                    const clr = document.querySelector('.bmd-foto-clear[data-slot="' + slot + '"]');
                    if (hid) hid.value = dataUrl;
                    if (thumb) { thumb.src = dataUrl; thumb.classList.add('has-img'); }
                    if (clr) clr.style.display = 'inline-flex';
                    if (window.__triggerSuratPreview) window.__triggerSuratPreview();
                });
            });
        });

        document.querySelectorAll('.bmd-foto-clear').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const slot = btn.getAttribute('data-slot');
                const hid = document.getElementById('inpBmdFoto' + slot);
                const thumb = document.getElementById('thumbBmdFoto' + slot);
                const fileInp = document.querySelector('.bmd-foto-file[data-slot="' + slot + '"]');
                if (hid) hid.value = '';
                if (thumb) { thumb.src = ''; thumb.classList.remove('has-img'); }
                if (fileInp) fileInp.value = '';
                btn.style.display = 'none';
                if (window.__triggerSuratPreview) window.__triggerSuratPreview();
            });
        });

        const selKetua = document.getElementById('selBmdKetuaGuru');
        if (selKetua) {
            selKetua.addEventListener('change', function () {
                const opt = selKetua.options[selKetua.selectedIndex];
                if (!opt || !opt.value) return;
                const nm = document.getElementById('inpBmdKetuaNama');
                const np = document.getElementById('inpBmdKetuaNip');
                if (nm) nm.value = opt.value;
                if (np) np.value = opt.getAttribute('data-nip') || '';
                if (window.__triggerSuratPreview) window.__triggerSuratPreview();
            });
        }

        const selAng = document.getElementById('selBmdAnggotaGuru');
        if (selAng) {
            selAng.addEventListener('change', function () {
                const val = selAng.value;
                if (!val) return;
                const ids = ['inpBmdAnggota1', 'inpBmdAnggota2', 'inpBmdAnggota3'];
                let placed = false;
                for (let i = 0; i < ids.length; i++) {
                    const el = document.getElementById(ids[i]);
                    if (el && !el.value.trim()) {
                        el.value = val;
                        placed = true;
                        break;
                    }
                }
                if (!placed) {
                    const last = document.getElementById(ids[2]);
                    if (last) last.value = val;
                }
                selAng.value = '';
                if (window.__triggerSuratPreview) window.__triggerSuratPreview();
            });
        }

        const btnAutoBuku = document.getElementById('btnBmdAutoNoBuku');
        if (btnAutoBuku) {
            btnAutoBuku.addEventListener('click', function () {
                const base = getVal('inpNomorSurat');
                if (!base) return;
                ['inpBmdNoSub1', 'inpBmdNoSub2', 'inpBmdNoSub3', 'inpBmdNoSub4'].forEach(function (id, idx) {
                    const el = document.getElementById(id);
                    if (el) el.value = nextSequentialNomor(base, idx + 1);
                });
                if (window.__triggerSuratPreview) window.__triggerSuratPreview();
            });
        }

        const btnAutoHilang = document.getElementById('btnBmdAutoNoHilang');
        if (btnAutoHilang) {
            btnAutoHilang.addEventListener('click', function () {
                const base = getVal('inpNomorSurat');
                const el = document.getElementById('inpBmdNoSub1Hilang');
                if (base && el) {
                    el.value = nextSequentialNomor(base, 1);
                    if (window.__triggerSuratPreview) window.__triggerSuratPreview();
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initBmdControls);
    } else {
        initBmdControls();
    }
})();
</script>
        <?php
    }
}
