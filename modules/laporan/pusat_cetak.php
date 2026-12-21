<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/auth.php';
wajib_login();

require_once __DIR__ . '/../../config/database.php';
$school_ctx_pc = function_exists('app_current_school') ? app_current_school($koneksi) : ['nama_aplikasi' => 'SICIBU'];
$page_title = ($school_ctx_pc['nama_aplikasi'] ?? 'SICIBU') . ' — Laporan & Cetak';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
?>

<style>
.lc-wrap{max-width:1250px;margin:0 auto;padding:28px 24px 40px}
.lc-head{margin-bottom:24px}
.lc-head h1{margin:0 0 7px;font-size:30px;color:var(--play-text,#17233c)}
.lc-head p{margin:0;color:var(--play-muted,#475569)}
.lc-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}
.lc-card{background:var(--play-glass,#fff);border:1.5px solid var(--play-border,#e3eaf3);border-radius:16px;padding:21px;box-shadow:var(--play-shadow,0 7px 22px rgba(15,35,70,.06));display:flex;gap:16px;align-items:flex-start}
.lc-icon{width:52px;height:52px;flex:0 0 52px;border-radius:14px;background:var(--play-accent-soft,#eef5ff);display:flex;align-items:center;justify-content:center;font-size:27px}
.lc-card h2{margin:0 0 6px;font-size:18px;color:var(--play-text,#17233c)}
.lc-card p{margin:0 0 15px;color:var(--play-muted,#475569);line-height:1.5;font-size:14px}
.lc-btn{display:inline-flex;align-items:center;gap:7px;background:var(--play-cta,#176fe5);color:#fff;text-decoration:none;border-radius:9px;padding:10px 14px;font-weight:700;font-size:13px}
.lc-btn:hover{filter:brightness(1.06)}
.lc-empty{padding:30px;background:var(--play-glass,#fff);border:1.5px solid var(--play-border,#e3eaf3);border-radius:16px;color:var(--play-muted,#475569)}
@media(max-width:800px){.lc-grid{grid-template-columns:1fr}.lc-wrap{padding:20px 14px 30px}.lc-head h1{font-size:25px}}
@media print{.sidebar,.mobile-menu-toggle,.sidebar-overlay,.global-ta,.no-print{display:none!important}.main-content{margin:0!important;padding:0!important}.lc-wrap{max-width:none;padding:0}.lc-btn{display:none}.lc-card{box-shadow:none;break-inside:avoid}}
</style>

<main class="main-content">
<div class="lc-wrap">
    <div class="lc-head">
        <h1>🖨️ Laporan &amp; Cetak</h1>
        <p>Semua menu laporan dan kebutuhan cetak dikumpulkan di sini.</p>
    </div>

    <div class="lc-grid">
        <section class="lc-card">
            <div class="lc-icon">📊</div><div>
                <h2>Cetak Data &amp; Rekap Peserta Didik (Kelas 1–6)</h2>
                <p>Cetak daftar siswa (Nama, NIS, NISN, Tempat &amp; Tanggal Lahir, Alamat) dan rekap jumlah L/P per kelas 1–6 dengan KOP Sekolah &amp; TTD Kepala Sekolah.</p>
                <a class="lc-btn" href="cetak_rekap_siswa.php">Buka &amp; Cetak</a>
            </div>
        </section>

        <section class="lc-card">
            <div class="lc-icon">🎫</div><div>
                <h2>Kartu Absensi Siswa</h2>
                <p>Cetak kartu absensi siswa untuk kebutuhan administrasi.</p>
                <a class="lc-btn" href="../absensi/cetak_kartu.php">Buka &amp; Cetak</a>
            </div>
        </section>

        <section class="lc-card">
            <div class="lc-icon">📊</div><div>
                <h2>Daftar Absensi Kelas</h2>
                <p>Lihat dan cetak daftar kehadiran siswa berdasarkan kelas.</p>
                <a class="lc-btn" href="cetak_absen_kelas.php">Buka &amp; Cetak</a>
            </div>
        </section>

        <section class="lc-card glass-card">
            <div class="lc-icon">📝</div><div>
                <h2>Leger Nilai e-Rapor Merdeka</h2>
                <p>Rekap nilai seluruh mata pelajaran, jumlah, rata-rata, dan ketidakhadiran per kelas.</p>
                <a class="lc-btn" href="../erapor/leger.php">Buka Leger</a>
            </div>
        </section>

        <section class="lc-card glass-card">
            <div class="lc-icon">🖨️</div><div>
                <h2>Cetak e-Rapor Merdeka</h2>
                <p>Cetak rapor Kurikulum Merdeka per siswa atau satu kelas sekaligus.</p>
                <a class="lc-btn" href="../erapor/cetak.php">Buka &amp; Cetak</a>
            </div>
        </section>

        <section class="lc-card glass-card">
            <div class="lc-icon">📋</div><div>
                <h2>Daftar Hadir Pengambilan Rapor Per Kelas</h2>
                <p>Cetak daftar hadir &amp; tanda tangan orang tua/wali pengambilan rapor per kelas (otomatis terpisah 1 kelas per halaman dengan nama wali kelas &amp; KOP sekolah).</p>
                <a class="lc-btn" style="background:linear-gradient(135deg,#059669,#10b981)" href="cetak_daftar_hadir_rapot.php">Buka &amp; Cetak</a>
            </div>
        </section>

        <section class="lc-card">
            <div class="lc-icon">📖</div><div>
                <h2>Cetak Buku Induk</h2>
                <p>Cetak buku induk siswa (3 Halaman standar atau Lampiran Data Nilai S.1 &amp; S.2 Lintas Kurikulum per kelas).</p>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <a class="lc-btn" href="../buku_induk/cetak_masal.php">Buka 3 Halaman</a>
                    <a class="lc-btn" style="background:linear-gradient(135deg,#059669,#10b981)" href="../buku_induk/cetak_masal.php?format=nilai_detail">Data Nilai S.1 &amp; S.2</a>
                </div>
            </div>
        </section>

        <section class="lc-card">
            <div class="lc-icon">👨‍🏫</div><div>
                <h2>Kartu Guru / Pegawai</h2>
                <p>Cetak kartu identitas guru dan pegawai sekolah.</p>
                <a class="lc-btn" href="../absensi/cetak_kartu.php?mode=guru">Buka &amp; Cetak</a>
            </div>
        </section>

        <section class="lc-card">
            <div class="lc-icon">🔐</div><div>
                <h2>Cetak Akun Guru</h2>
                <p>Cetak daftar akun guru untuk dibagikan kepada pengguna.</p>
                <a class="lc-btn" href="cetak_akun_guru.php">Buka &amp; Cetak</a>
            </div>
        </section>

        <section class="lc-card">
            <div class="lc-icon">🎓</div><div>
                <h2>Cetak Akun Siswa</h2>
                <p>Cetak username dan informasi akun siswa berdasarkan kelas.</p>
                <a class="lc-btn" href="cetak_akun_siswa.php">Buka &amp; Cetak</a>
            </div>
        </section>

        <section class="lc-card">
            <div class="lc-icon">🏅</div><div>
                <h2>Laporan Ekstrakurikuler</h2>
                <p>Cetak laporan kegiatan dan administrasi ekstrakurikuler.</p>
                <a class="lc-btn" href="../ekstrakurikuler/laporan.php">Buka &amp; Cetak</a>
            </div>
        </section>

        <?php if (function_exists('izin_menu') ? (izin_menu('piagam') || izin_menu('buat_surat') || izin_menu('ekstrakurikuler') || izin_menu('laporan')) : in_array(strtolower((string)($_SESSION['role'] ?? '')), ['admin', 'operator', 'guru'], true)): ?>
        <section class="lc-card glass-card">
            <div class="lc-icon">🏆</div><div>
                <h2>Piagam Penghargaan Siswa</h2>
                <p>Cetak sertifikat Peringkat Kelas (auto e-Rapor) atau Prestasi Ekstrakurikuler (Pramuka, Drumband, Kaligrafi, Silat, Lomba) satuan maupun kolektif.</p>
                <a class="lc-btn" href="../surat/piagam.php">Buka &amp; Cetak</a>
            </div>
        </section>
        <?php endif; ?>

        <?php if (function_exists('izin_menu') ? izin_menu('buat_surat') : in_array(strtolower((string)($_SESSION['role'] ?? '')), ['admin', 'operator'], true)): ?>
        <section class="lc-card glass-card">
            <div class="lc-icon">✉️</div><div>
                <h2>Buat Surat Resmi Sekolah</h2>
                <p>Buat &amp; cetak surat keterangan siswa, undangan, panggilan orang tua, surat tugas, hingga SPPD dengan KOP resmi.</p>
                <a class="lc-btn" href="../surat/">Buka Pembuat Surat</a>
            </div>
        </section>
        <?php endif; ?>
    </div>
</div>
</main>

</body>
</html>
