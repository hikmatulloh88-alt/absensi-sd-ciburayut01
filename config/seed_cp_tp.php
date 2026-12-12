<?php
/**
 * Built-in Master Data & Auto-Seeder Capaian Pembelajaran (CP) & Tujuan Pembelajaran (TP)
 * Kurikulum Merdeka Jenjang SD (Kelas 1-6, Semester 1 & 2) untuk SICIBU SDN Ciburayut 01.
 * Operator tidak perlu upload file Excel: data langsung ditanam via INSERT IGNORE / UPSERT aman.
 */

if (!function_exists('bank_tp_ensure_schema')) {
    function bank_tp_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            $sql = "CREATE TABLE IF NOT EXISTS bank_tp (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                school_id INT UNSIGNED NULL DEFAULT NULL,
                kode_tp VARCHAR(50) NOT NULL UNIQUE,
                fase ENUM('Fase A','Fase B','Fase C') NOT NULL,
                tingkat_kelas TINYINT UNSIGNED NOT NULL,
                semester TINYINT UNSIGNED NOT NULL,
                nama_mapel VARCHAR(120) NOT NULL,
                elemen VARCHAR(120) NOT NULL DEFAULT '',
                capaian_pembelajaran TEXT NOT NULL,
                tujuan_pembelajaran TEXT NOT NULL,
                acuan_regulasi VARCHAR(120) NOT NULL DEFAULT '',
                is_custom TINYINT(1) NOT NULL DEFAULT 0,
                status ENUM('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_bank_tp_filter (tingkat_kelas, semester, nama_mapel, status),
                KEY idx_bank_tp_school (school_id, tingkat_kelas, semester)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            @mysqli_query($conn, $sql);

            $cols = [];
            $qc = @mysqli_query($conn, "SHOW COLUMNS FROM bank_tp");
            if ($qc) {
                while ($r = mysqli_fetch_assoc($qc)) {
                    $cols[$r['Field']] = true;
                }
            }
            if ($cols) {
                if (!isset($cols['school_id'])) {
                    $afterId = isset($cols['id']) ? ' AFTER id' : '';
                    @mysqli_query($conn, "ALTER TABLE bank_tp ADD COLUMN school_id INT UNSIGNED NULL DEFAULT NULL$afterId");
                }
                if (!isset($cols['acuan_regulasi'])) {
                    $afterTp = isset($cols['tujuan_pembelajaran']) ? ' AFTER tujuan_pembelajaran' : '';
                    @mysqli_query($conn, "ALTER TABLE bank_tp ADD COLUMN acuan_regulasi VARCHAR(120) NOT NULL DEFAULT ''$afterTp");
                }
                if (!isset($cols['is_custom'])) {
                    @mysqli_query($conn, "ALTER TABLE bank_tp ADD COLUMN is_custom TINYINT(1) NOT NULL DEFAULT 0");
                }
                if (!isset($cols['status'])) {
                    @mysqli_query($conn, "ALTER TABLE bank_tp ADD COLUMN status ENUM('Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif'");
                }
                $qIdx = @mysqli_query($conn, "SHOW INDEX FROM bank_tp WHERE Key_name = 'idx_bank_tp_school'");
                if (!$qIdx || mysqli_num_rows($qIdx) === 0) {
                    @mysqli_query($conn, "ALTER TABLE bank_tp ADD KEY idx_bank_tp_school (school_id, tingkat_kelas, semester)");
                }
            }
        } catch (Throwable $e) {
            error_log('[bank_tp_ensure_schema] ' . $e->getMessage());
        }
    }
}

if (!function_exists('bank_tp_default_dataset')) {
    /**
     * Mengembalikan ratusan butir CP & TP Kurikulum Merdeka SD bawaan
     * (Fase A Kelas 1-2, Fase B Kelas 3-4, Fase C Kelas 5-6, Semester 1 & 2).
     */
    function bank_tp_default_dataset(): array
    {
        $spec = [
            1 => [
                1 => [
                    'Pendidikan Agama dan Budi Pekerti' => [
                        ['Al-Quran Hadis', 'Peserta didik mengenal huruf hijaiyah dan harakatnya serta melafalkan surah-surah pendek Al-Quran dengan tartil.', 'mengenal huruf hijaiyah bersambung dan harakat dasar dengan benar'],
                        ['Akidah', 'Peserta didik memahami rukun iman serta mengenal sifat-sifat Allah Swt. melalui Asmaul Husna secara sederhana.', 'mengenal enam rukun iman dan meneladani Asmaul Husna Ar-Rahman dan Ar-Rahim'],
                        ['Akhlak', 'Peserta didik membiasakan perilaku terpuji seperti membaca basmalah, bersyukur, dan menghormati orang tua.', 'membiasakan sikap santun, berdoa sebelum belajar, dan menghormati orang tua serta guru'],
                    ],
                    'Pendidikan Pancasila' => [
                        ['Pancasila', 'Peserta didik mengenal bendera negara, lagu kebangsaan, serta simbol dan sila-sila Pancasila dalam lambang Garuda Pancasila.', 'mengenal simbol dan bunyi sila-sila Pancasila pada lambang Garuda Pancasila'],
                        ['UUD NRI Tahun 1945', 'Peserta didik mengenal aturan yang berlaku di lingkungan keluarga dan sekolah melalui pembiasaan.', 'mengidentifikasi dan mematuhi aturan sederhana di lingkungan rumah dan sekolah'],
                        ['Bhinneka Tunggal Ika', 'Peserta didik mengenal identitas diri, teman, dan keragaman di lingkungan keluarga serta sekolah.', 'mengenal identitas diri sendiri serta menghargai perbedaan fisik dan kegemaran teman'],
                    ],
                    'Bahasa Indonesia' => [
                        ['Menyimak', 'Peserta didik mampu menyimak instruksi lisan, cerita anak, dan bunyi bahasa untuk memahami informasi sederhana.', 'menyimak dan memahami informasi dari teks atau cerita pendek yang dibacakan'],
                        ['Membaca dan Memirsa', 'Peserta didik mampu mengenali huruf, membaca suku kata, dan memahami kata-kata yang sering ditemui sehari-hari.', 'mengenali huruf vokal-konsonan serta membaca suku kata dan kata sederhana dengan lancar'],
                        ['Menulis', 'Peserta didik mampu memegang alat tulis dengan benar dan menulis huruf serta kata sederhana tentang diri sendiri.', 'menulis huruf tegak, suku kata, dan kata sederhana tentang lingkungan sekitar dengan rapi'],
                    ],
                    'Matematika' => [
                        ['Bilangan', 'Peserta didik menunjukkan pemahaman dan memiliki intuisi bilangan cacah sampai 100 serta operasi penjumlahan dan pengurangan sederhana.', 'membilang, membaca, dan menulis lambang bilangan cacah sampai 20 dengan tepat'],
                        ['Bilangan', 'Peserta didik mampu membandingkan, mengurutkan, dan menyelesaikan operasi hitung bilangan cacah di lingkungan sekitar.', 'melakukan penjumlahan dan pengurangan bilangan cacah sampai 20 menggunakan benda konkret'],
                        ['Geometri', 'Peserta didik mengenal berbagai bangun datar (segitiga, segiempat, lingkaran) dan bangun ruang sederhana.', 'mengenal dan mengelompokkan bentuk bangun datar dasar di lingkungan kelas dan rumah'],
                    ],
                    'Pendidikan Jasmani, Olahraga, dan Kesehatan' => [
                        ['Keterampilan Gerak', 'Peserta didik mempraktikkan pola gerak dasar lokomotor, non-lokomotor, dan manipulatif sesuai potensi diri.', 'mempraktikkan gerak dasar lokomotor seperti berjalan, berlari, dan melompat secara seimbang'],
                        ['Keterampilan Gerak', 'Peserta didik menunjukkan kontrol tubuh saat melakukan gerak di tempat dan permainan sederhana.', 'mempraktikkan gerak non-lokomotor menekuk, memutar, dan mengayun lengan dengan benar'],
                        ['Kesehatan', 'Peserta didik memahami bagian tubuh, cara menjaga kebersihan diri, dan sikap tubuh yang benar.', 'mengenal bagian tubuh dan membiasakan perilaku hidup bersih serta mencuci tangan dengan benar'],
                    ],
                    'Seni Budaya' => [
                        ['Mengalami (Seni Rupa)', 'Peserta didik mengamati unsur rupa berupa garis, bentuk, dan warna di lingkungan sekitar.', 'mengidentifikasi bentuk garis, bidang, dan warna dasar melalui pengamatan lingkungan sekitar'],
                        ['Menciptakan (Seni Rupa)', 'Peserta didik mengeksplorasi alat dan bahan untuk membuat karya gambar ekspresif sederhana.', 'menggambar bentuk objek sederhana dengan perpaduan garis dan warna secara kreatif'],
                        ['Mengalami (Seni Musik)', 'Peserta didik mengenal ragam bunyi alam, bunyi buatan, serta menyanyikan lagu anak sederhana.', 'menirukan pola irama sederhana dan menyanyikan lagu anak daerah atau nasional dengan percaya diri'],
                    ],
                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik memahami kosakata dan ungkapan sederhana Bahasa Sunda dalam sapaan sehari-hari.', 'memahami kosakata sapaan sopan (tatakrama) dalam Bahasa Sunda di rumah dan sekolah'],
                        ['Nyarita', 'Peserta didik melafalkan nama diri, anggota tubuh, dan kalimat sapaan sederhana dalam Bahasa Sunda.', 'menyebutkan nama anggota tubuh dan memperkenalkan diri dalam Bahasa Sunda sederhana'],
                        ['Maca jeung Nulis', 'Peserta didik mengenali serta menulis kata-kata benda sederhana di lingkungan kelas dalam Bahasa Sunda.', 'membaca dan menyalin kosakata benda di sekolah dalam Bahasa Sunda dengan ejaan benar'],
                    ],
                ],
                2 => [
                    'Pendidikan Agama dan Budi Pekerti' => [
                        ['Al-Quran Hadis', 'Peserta didik melafalkan surah pendek pilihan seperti Al-Fatihah dan Al-Ikhlas beserta pesan pokoknya.', 'melafalkan surah pendek pilihan dengan makhraj yang baik dan memahami pesan utamanya'],
                        ['Fikih', 'Peserta didik mengenal tata cara bersuci dan rukun Islam terutama syahadat dan shalat fardhu.', 'menyebutkan lima rukun Islam dan mempraktikkan gerakan wudhu serta bersuci secara tertib'],
                        ['Sejarah Peradaban Islam', 'Peserta didik mengenal kisah keteladanan Nabi Muhammad saw. dan para nabi terdahulu.', 'menceritakan kembali sikap jujur dan kasih sayang Nabi Muhammad saw. dalam kehidupan sehari-hari'],
                    ],
                    'Pendidikan Pancasila' => [
                        ['Pancasila', 'Peserta didik menerapkan nilai sila-sila Pancasila dalam interaksi ramah dan kerja sama di sekolah.', 'menerapkan perilaku tolong-menolong dan bekerja sama sebagai pengamalan sila Pancasila'],
                        ['Bhinneka Tunggal Ika', 'Peserta didik menghargai keberagaman kebiasaan dan peran anggota keluarga serta teman kelas.', 'menunjukkan sikap rukun dan saling menghargai keberagaman kebiasaan teman di kelas'],
                        ['NKRI', 'Peserta didik mengenal karakteristik lingkungan tempat tinggal dan sekolah sebagai bagian dari NKRI.', 'mengenal lingkungan sekitar rumah dan sekolah serta menjaga kebersihan fasilitas bersama'],
                    ],
                    'Bahasa Indonesia' => [
                        ['Membaca dan Memirsa', 'Peserta didik membaca kalimat sederhana dengan intonasi wajar serta memahami isi bacaan pendek.', 'membaca nyaring kalimat sederhana dengan lafal dan intonasi yang jelas'],
                        ['Berbicara', 'Peserta didik mengungkapkan gagasan, pengalaman, atau tanggapan sederhana secara santun.', 'menceritakan pengalaman pribadi dan menjawab pertanyaan bacaan dengan kalimat santun'],
                        ['Menulis', 'Peserta didik menulis kalimat sederhana menggunakan huruf kapital di awal kalimat dan tanda titik.', 'menulis kalimat sederhana tentang kegiatan sehari-hari dengan memperhatikan huruf kapital dan tanda baca'],
                    ],
                    'Matematika' => [
                        ['Bilangan', 'Peserta didik memperluas pemahaman bilangan cacah sampai 100 dan nilai tempat puluhan serta satuan.', 'mengenal bilangan cacah sampai 100 dan menentukan nilai tempat puluhan serta satuan'],
                        ['Pengukuran', 'Peserta didik membandingkan panjang, berat, dan durasi waktu secara tidak baku maupun sederhana.', 'membandingkan dan mengukur panjang serta berat benda menggunakan satuan tidak baku'],
                        ['Analisis Data', 'Peserta didik mengurutkan, menyortir, dan menyajikan data benda menggunakan turus atau piktogram sederhana.', 'mengelompokkan data benda di kelas dan menyajikannya dalam tabel daftar sederhana'],
                    ],
                    'Pendidikan Jasmani, Olahraga, dan Kesehatan' => [
                        ['Keterampilan Gerak', 'Peserta didik mempraktikkan pola gerak manipulatif melempar, menangkap, dan menendang bola ringan.', 'mempraktikkan gerak melempar dan menangkap bola besar secara berpasangan dengan koordinasi baik'],
                        ['Aktivitas Kebugaran', 'Peserta didik berpartisipasi dalam aktivitas gerak berirama dan permainan tradisional yang menyehatkan.', 'melakukan gerak berirama sederhana mengikuti ketukan musik dengan penuh semangat'],
                        ['Kesehatan', 'Peserta didik mengenal makanan bergizi seimbang dan pentingnya istirahat bagi pertumbuhan.', 'mengenal makanan sehat bergizi serta menjaga kebersihan gigi dan pakaian setiap hari'],
                    ],
                    'Seni Budaya' => [
                        ['Menciptakan (Seni Rupa)', 'Peserta didik mengeksplorasi teknik potong, lipat, dan tempel (kolase) menggunakan bahan alam/buatan.', 'membuat karya kolase atau bentuk tiga dimensi sederhana dari bahan kertas dan alam sekitar'],
                        ['Menciptakan (Seni Tari)', 'Peserta didik menggerakkan anggota tubuh secara ekspresif menirukan gerak alam dan hewan.', 'menirukan gerak alam dan makhluk hidup menjadi rangkaian gerak tari sederhana sesuai irama'],
                        ['Merefleksikan', 'Peserta didik mengapresiasi hasil karya seni sendiri dan teman secara lisan dengan santun.', 'menceritakan hasil karya seni buatan sendiri dan memberikan apresiasi terhadap karya teman'],
                    ],
                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik memahami isi kakawihan barudak serta dongeng pendek berbahasa Sunda.', 'menyimak dan menirukan kakawihan barudak serta memahami pesan cerita rakyat Sunda sederhana'],
                        ['Nyarita', 'Peserta didik menggunakan kecap pangantet dan kalimat permohonan izin sopan dalam Bahasa Sunda.', 'mengungkapkan kalimat permohonan izin dan ucapan terima kasih (hatur nuhun) dengan sopan'],
                        ['Maca jeung Nulis', 'Peserta didik membaca dan menulis kalimat pendek tentang anggota keluarga dalam Bahasa Sunda.', 'membaca kalimat pendek serta menulis nama-nama anggota keluarga dalam Bahasa Sunda'],
                    ],
                ],
            ],
            2 => [
                1 => [
                    /* Mapel umum Kelas 2 ditanam lewat bank_tp_grade2_2026_rows() sesuai BSKAP 046/2025 & BKPDM 020/2026 */





                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik memahami isi teks paguneman (percakapan) dan pupujian sederhana dalam Bahasa Sunda.', 'menyimak teks paguneman sederhana serta mengenal nilai kesantunan berbahasa Sunda'],
                        ['Nyarita', 'Peserta didik melakukan percakapan pendek bertema lingkungan sekolah dengan ragam basa loma dan hormat.', 'mempraktikkan percakapan pendek bertema kegiatan di sekolah menggunakan undak-usuk basa sederhana'],
                        ['Maca jeung Nulis', 'Peserta didik membaca lancar teks pendek Bahasa Sunda dan menulis kalimat berita sederhana.', 'membaca wacana pendek berbahasa Sunda dan menyalin kalimat dengan tanda baca tepat'],
                    ],
                ],
                2 => [
                    /* Mapel umum Kelas 2 Smt 2 ditanam lewat bank_tp_grade2_2026_rows() */





                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik menyimak cerita pendek bertema alam sekitar dan kegiatan di rumah dalam Bahasa Sunda.', 'memahami isi bacaan sederhana bertema menjaga kebersihan lingkungan dalam Bahasa Sunda'],
                        ['Nyarita', 'Peserta didik menyebutkan nama-nama binatang, tumbuhan, serta aktivitas harian dalam Bahasa Sunda.', 'menyebutkan nama hewan, tumbuhan, dan pekerjaan rumah tangga dalam Bahasa Sunda dengan lancar'],
                        ['Maca jeung Nulis', 'Peserta didik menyusun kalimat tanya dan kalimat sederhana Bahasa Sunda tentang keluarga.', 'menulis kalimat sederhana tentang kegiatan sehari-hari dalam Bahasa Sunda dengan rapi'],
                    ],
                ],
            ],
            3 => [
                1 => [
                    'Pendidikan Agama dan Budi Pekerti' => [
                        ['Al-Quran Hadis', 'Peserta didik membaca dan menghafal surah Al-Alaq ayat 1-5 serta memahami kewajiban menuntut ilmu.', 'membaca surah Al-Alaq ayat 1-5 dengan tartil dan menjelaskan pentingnya semangat belajar'],
                        ['Akidah', 'Peserta didik memahami sifat wajib Allah Swt. dan beriman kepada kitab-kitab Allah secara sederhana.', 'menjelaskan pengertian sifat wajib Allah dan mengenal empat kitab suci Allah Swt.'],
                        ['Akhlak', 'Peserta didik menunjukkan sikap berbakti kepada orang tua dan menghormati guru dalam perbuatan nyata.', 'membiasakan perilaku berbakti kepada orang tua dan bersikap hormat kepada guru'],
                    ],
                    'Pendidikan Pancasila' => [
                        ['Pancasila', 'Peserta didik memahami makna tiap sila Pancasila serta tokoh perumus dasar negara Indonesia.', 'menjelaskan makna sila pertama hingga kelima Pancasila dan meneladani semangat persatuan perumus bangsa'],
                        ['UUD NRI Tahun 1945', 'Peserta didik mengidentifikasi hak dan kewajiban sebagai anggota keluarga dan warga sekolah.', 'membedakan hak dan kewajiban siswa di sekolah serta melaksanakannya secara seimbang'],
                        ['Bhinneka Tunggal Ika', 'Peserta didik memahami kekayaan budaya daerah Indonesia serta menghargai teman yang berbeda latar belakang.', 'mengidentifikasi keragaman budaya daerah di Indonesia dan bersikap menghormati sesama teman'],
                    ],
                    'Bahasa Indonesia' => [
                        ['Menyimak', 'Peserta didik memahami ide pokok dari teks aural atau paparan lisan yang lebih panjang dan informatif.', 'menemukan ide pokok dan informasi kunci dari teks berita atau cerita yang disimak'],
                        ['Membaca dan Memirsa', 'Peserta didik memahami makna kata dalam kamus sederhana, majas personifikasi dasar, dan pesan bacaan.', 'memahami gagasan utama paragraf dan mengartikan kosakata baru dari bacaan informatif'],
                        ['Menulis', 'Peserta didik menulis kalimat transitif-intransitif serta paragraf deskriptif menggunakan kaidah EYD.', 'menulis kalimat aktif berpola SPOK dan paragraf pendek menggunakan huruf kapital serta tanda baca tepat'],
                    ],
                    'Matematika' => [
                        ['Bilangan', 'Peserta didik memahami bilangan cacah hingga 10.000 termasuk nilai tempat ribuan dan operasi penjumlahan/pengurangan.', 'membaca, menulis, membandingkan, dan mengurutkan bilangan cacah sampai 1.000–10.000'],
                        ['Bilangan', 'Peserta didik melakukan operasi perkalian dan pembagian bilangan cacah serta memahami sifat-sifatnya.', 'menyelesaikan operasi perkalian dua angka dan pembagian bilangan cacah dalam soal cerita'],
                        ['Aljabar', 'Peserta didik menentukan nilai yang belum diketahui pada kalimat matematika penjumlahan dan pengurangan sederhana.', 'menentukan bilangan yang hilang pada kalimat matematika operasi penjumlahan dan pengurangan'],
                    ],
                    'Ilmu Pengetahuan Alam dan Sosial (IPAS)' => [
                        ['Pemahaman IPAS', 'Peserta didik menganalisis hubungan antara bentuk dan fungsi bagian tubuh hewan serta siklus hidup makhluk hidup.', 'mengidentifikasi penggolongan hewan dan membandingkan siklus hidup hewan metamorfosis sempurna dan tidak sempurna'],
                        ['Pemahaman IPAS', 'Peserta didik memahami wujud benda, perubahan wujud, serta sumber energi yang ada di lingkungan sekitar.', 'mengidentifikasi macam-macam wujud benda dan sumber energi di kehidupan sehari-hari'],
                        ['Keterampilan Proses', 'Peserta didik melakukan pengamatan sederhana, mencatat hasil pengamatan, dan menyimpulkannya bersama kelompok.', 'melakukan percobaan pengamatan sederhana dan melaporkan hasil pengamatan secara lisan maupun tertulis'],
                    ],
                    'Bahasa Inggris' => [
                        ['Menyimak - Berbicara', 'Peserta didik memahami kosakata makanan, minuman, angka 1–50, dan ungkapan kesukaan dalam Bahasa Inggris.', 'menyebutkan kosakata makanan-minuman dan mengungkapkan suka/tidak suka menggunakan kalimat I like / I do not like'],
                        ['Membaca - Memirsa', 'Peserta didik membaca teks visual pendek bergambar tentang aktivitas di rumah dan sekolah.', 'memahami kata dan kalimat pendek berbahasa Inggris tentang kegiatan sehari-hari di sekolah'],
                        ['Menulis - Mempresentasikan', 'Peserta didik menyalin dan menyusun kalimat sederhana tentang hobi serta makanan kesukaan.', 'menulis kalimat sederhana tentang kesukaan diri dan teman dengan ejaan Bahasa Inggris yang benar'],
                    ],
                    'Pendidikan Jasmani, Olahraga, dan Kesehatan' => [
                        ['Keterampilan Gerak', 'Peserta didik menunjukkan kemampuan dalam memvariasikan kombinasi pola gerak dasar dalam permainan bola kecil.', 'mempraktikkan variasi kombinasi gerak dasar jalan, lari, dan lempar-tangkap dalam permainan bola kecil'],
                        ['Aktivitas Senam', 'Peserta didik mempraktikkan rangkaian gerak kelincahan dan keseimbangan dasar secara terpadu.', 'mempraktikkan variasi gerak keseimbangan dan lompat dengan pendaratan yang aman'],
                        ['Kesehatan', 'Peserta didik memahami pentingnya waktu istirahat, tidur cukup, dan penggunaan waktu luang secara sehat.', 'menjelaskan manfaat istirahat dan aktivitas fisik rutin untuk menjaga kebugaran tubuh'],
                    ],
                    'Seni Budaya' => [
                        ['Mengalami (Seni Rupa)', 'Peserta didik mengamati prinsip ritme, simetri, dan harmoni warna pada motif dekoratif Nusantara.', 'mengidentifikasi pola garis dan bentuk dekoratif serta memadukan warna hangat dan dingin'],
                        ['Menciptakan (Seni Rupa)', 'Peserta didik merancang gambar dekoratif dan karya seni rupa terapan sederhana dengan rapi.', 'membuat karya gambar dekoratif bermotif tumbuhan atau geometris secara rapi dan kreatif'],
                        ['Menciptakan (Seni Musik)', 'Peserta didik mengenali alat musik ritmis dan melodis serta memainkan pola irama sederhana.', 'memainkan pola irama lagu daerah menggunakan alat musik ritmis sederhana dengan tempo stabil'],
                    ],
                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik memahami guguritan atau sajak barudak bertema kasih sayang alam dalam Bahasa Sunda.', 'memahami pesan moral pada pupuh atawa sajak sederhana berbahasa Sunda tentang alam sekitar'],
                        ['Nyarita', 'Peserta didik menceritakan peristiwa alam dan kebiasaan baik di masyarakat menggunakan Bahasa Sunda santun.', 'menceritakan pengalaman kegiatan kerja bakti atau lingkungan sekolah dengan basa Sunda yang sopan'],
                        ['Maca jeung Nulis', 'Peserta didik membaca wacana deskriptif dan menulis kalimat berimbuhan sederhana dalam Bahasa Sunda.', 'membaca lancar wacana pendek berbahasa Sunda serta melengkapi kalimat dengan kecap rundayan dasar'],
                    ],
                ],
                2 => [
                    'Pendidikan Agama dan Budi Pekerti' => [
                        ['Fikih', 'Peserta didik memahami ketentuan dan tata cara puasa wajib serta shalat sunah rawatib secara sederhana.', 'menjelaskan syarat, rukun, dan hikmah ibadah puasa dalam kehidupan sehari-hari'],
                        ['Al-Quran Hadis', 'Peserta didik memahami pesan hadis tentang shalat berjamaah dan persaudaraan sesama manusia.', 'membaca hadis pendek tentang shalat berjamaah dan membiasakan sikap peduli terhadap sesama'],
                        ['Sejarah Peradaban Islam', 'Peserta didik mengenal kisah masa remaja dan sifat amanah Nabi Muhammad saw. sebelum diangkat menjadi rasul.', 'menceritakan keteladanan sifat amanah Nabi Muhammad saw. dan mempraktikkannya dalam tugas sekolah'],
                    ],
                    'Pendidikan Pancasila' => [
                        ['UUD NRI Tahun 1945', 'Peserta didik menerapkan norma kesopanan dan aturan musyawarah untuk mencapai kesepakatan bersama.', 'menerapkan sikap bermusyawarah saat memilih kegiatan kelas dan menghormati hasil keputusan bersama'],
                        ['Bhinneka Tunggal Ika', 'Peserta didik memahami arti semboyan Bhinneka Tunggal Ika dalam kehidupan bermasyarakat.', 'menjelaskan makna semboyan Bhinneka Tunggal Ika dan menjaga kerukunan antarwarga sekolah'],
                        ['NKRI', 'Peserta didik menunjukkan sikap bangga terhadap produk lokal dan menjaga persatuan di lingkungan sekitar.', 'menghargai produk budaya daerah setempat dan bekerja sama tanpa membedakan teman'],
                    ],
                    'Bahasa Indonesia' => [
                        ['Membaca dan Memirsa', 'Peserta didik menganalisis permasalahan tokoh dan solusi dalam cerita rakyat maupun informasi infografis.', 'mengidentifikasi masalah tokoh dan informasi penting pada teks cerita bergambar maupun poster'],
                        ['Berbicara', 'Peserta didik berdiskusi kelompok secara santun dan mempresentasikan hasil kerja dengan suara lantang.', 'menyampaikan pendapat dan mempresentasikan hasil pengamatan singkat di depan kelas dengan percaya diri'],
                        ['Menulis', 'Peserta didik menulis teks prosedur sederhana serta laporan pengamatan singkat secara berurutan.', 'menulis teks petunjuk atau laporan hasil pengamatan singkat dengan kalimat efektif'],
                    ],
                    'Matematika' => [
                        ['Pengukuran', 'Peserta didik mengukur panjang dengan satuan baku (mm, cm, m), berat (g, kg), dan volume sederhana.', 'mengubah dan menyelesaikan soal pengukuran panjang dan berat dalam satuan baku sehari-hari'],
                        ['Geometri', 'Peserta didik menentukan sudut lancip, siku-siku, dan tumpul serta ciri bangun datar persegi dan segitiga.', 'mengidentifikasi jenis sudut siku-siku, lancip, dan tumpul serta sifat bangun datar sederhana'],
                        ['Analisis Data', 'Peserta didik menyajikan dan menafsirkan data hasil pengukuran menggunakan piktogram atau diagram batang sederhana.', 'membaca dan menyusun data sederhana ke dalam bentuk tabel frekuensi dan diagram gambar'],
                    ],
                    'Ilmu Pengetahuan Alam dan Sosial (IPAS)' => [
                        ['Pemahaman IPAS', 'Peserta didik memahami konsep energi gerak, cahaya, bunyi, serta pemanfaatannya dalam aktivitas manusia.', 'mengidentifikasi berbagai bentuk energi serta perubahan energi pada peralatan sehari-hari'],
                        ['Pemahaman IPAS', 'Peserta didik mengenal bentang alam sekitar (dataran tinggi, dataran rendah, sungai) serta tradisi masyarakat setempat.', 'mengenal ragam kenampakan alam daerah tempat tinggal serta mata pencaharian penduduknya'],
                        ['Keterampilan Proses', 'Peserta didik menyusun pertanyaan penyelidikan sederhana tentang hubungan lingkungan alam dengan kehidupan manusia.', 'menyimpulkan manfaat melestarikan sumber daya alam dan lingkungan sekitar sekolah'],
                    ],
                    'Bahasa Inggris' => [
                        ['Menyimak - Berbicara', 'Peserta didik memahami kosakata nama-nama hari, bulan, waktu jam, dan benda di dalam ruang kelas.', 'menyebutkan nama-nama hari, aktivitas harian, serta letak benda di ruang kelas dalam Bahasa Inggris'],
                        ['Membaca - Memirsa', 'Peserta didik memahami instruksi kalimat pendek serta dialog sederhana tentang jadwal kegiatan.', 'memahami teks percakapan pendek tentang waktu dan aktivitas belajar sehari-hari'],
                        ['Menulis - Mempresentasikan', 'Peserta didik melengkapi jadwal kegiatan harian atau kartu identitas teman dalam Bahasa Inggris.', 'menulis jadwal kegiatan sederhana menggunakan kosakata hari dan waktu dalam Bahasa Inggris'],
                    ],
                    'Pendidikan Jasmani, Olahraga, dan Kesehatan' => [
                        ['Keterampilan Gerak', 'Peserta didik mempraktikkan variasi gerak dasar aktivitas atletik ringan dan permainan tradisional daerah.', 'mempraktikkan gerak lari cepat jarak pendek, lompat jauh tanpa awalan, dan permainan tradisional dengan sportif'],
                        ['Aktivitas Ritmik', 'Peserta didik merangkai gerakan senam irama dengan kesesuaian antara gerak langkah kaki dan ayunan lengan.', 'menampilkan rangkaian senam irama sederhana sesuai ketukan secara kompak dan gembira'],
                        ['Kesehatan', 'Peserta didik memahami cara memilih makanan higienis dan pertolongan pertama ringan saat cedera gores.', 'mengenal ciri makanan sehat higienis serta cara penanganan awal luka gores ringan'],
                    ],
                    'Seni Budaya' => [
                        ['Menciptakan (Seni Rupa)', 'Peserta didik memanfaatkan barang bekas atau bahan alam sekitar menjadi karya seni kerajinan fungsional.', 'merancang dan membuat karya kerajinan tangan sederhana dari bahan daur ulang atau alam sekitar'],
                        ['Menciptakan (Seni Tari)', 'Peserta didik mengenali unsur tenaga, ruang, dan waktu dalam membawakan tari kreasi bertema aktivitas.', 'memperagakan gerak tari bertema permainan rakyat atau aktivitas alam secara ekspresif'],
                        ['Berdampak', 'Peserta didik menumbuhkan kepedulian estetika lingkungan kelas melalui pemajangan karya seni.', 'menata dan merawat pameran karya seni kelas serta menghargai hasil kreativitas teman'],
                    ],
                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik memahami isi dongeng sasatoan atau carita pondok tentang budi pekerti dalam Bahasa Sunda.', 'menyimak dan menjelaskan amanat dongeng atau carita pondok Sunda dengan bahasa sendiri'],
                        ['Nyarita', 'Peserta didik menceritakan kegiatan liburan atau tradisi lokal masyarakat dengan ragam Bahasa Sunda santun.', 'bercerita tentang kegiatan akhir pekan atau adat Sunda sekitar dengan pilihan kata yang tepat'],
                        ['Maca jeung Nulis', 'Peserta didik menulis ringkasan cerita pendek dan mengenal istilah warna serta rasa dalam Bahasa Sunda.', 'menulis ringkasan dongeng pendek dan menjawab pertanyaan bacaan dalam Bahasa Sunda dengan benar'],
                    ],
                ],
            ],
            4 => [
                1 => [
                    'Pendidikan Agama dan Budi Pekerti' => [
                        ['Al-Quran Hadis', 'Peserta didik membaca, menulis, dan memahami pesan pokok surah Al-Hujurat ayat 13 serta hadis tentang keragaman.', 'membaca dan memahami isi kandungan surah Al-Hujurat ayat 13 tentang sikap saling menghargai keragaman'],
                        ['Akidah', 'Peserta didik memahami Asmaul Husna Al-Malik, Al-Aziz, Al-Quddus, As-Salam, dan Al-Mumin.', 'menjelaskan arti Asmaul Husna Al-Malik dan As-Salam serta menerapkannya dalam menjaga ketertiban kelas'],
                        ['Akhlak', 'Peserta didik mengembangkan sikap toleransi dan saling menghormati antarumat beragama dan antarsesama teman.', 'menunjukkan perilaku toleransi dan saling menghormati di tengah keberagaman masyarakat'],
                    ],
                    'Pendidikan Pancasila' => [
                        ['Pancasila', 'Peserta didik mengidentifikasi sikap dan perilaku yang sesuai dengan nilai-nilai Pancasila dalam kehidupan bernegara.', 'menguraikan makna dan contoh penerapan sila-sila Pancasila di lingkungan keluarga, sekolah, dan masyarakat'],
                        ['UUD NRI Tahun 1945', 'Peserta didik membedakan norma agama, kesusilaan, kesopanan, dan hukum yang berlaku di masyarakat.', 'mengidentifikasi macam-macam norma serta mematuhi aturan di sekolah dan lingkungan masyarakat'],
                        ['Bhinneka Tunggal Ika', 'Peserta didik menganalisis identitas keragaman budaya, bahasa, dan rumah adat di berbagai provinsi Indonesia.', 'mengidentifikasi keanekaragaman suku bangsa dan budaya di Indonesia dengan sikap saling menghargai'],
                    ],
                    'Bahasa Indonesia' => [
                        ['Menyimak', 'Peserta didik memahami gagasan pokok, gagasan pendukung, dan kesimpulan teks informasi atau wawancara.', 'menyimak teks informatif atau laporan serta membedakan gagasan pokok dan gagasan pendukung'],
                        ['Membaca dan Memirsa', 'Peserta didik menganalisis informasi pada teks narasi, teks informatif, denah lokasi, dan kosakata homonim.', 'memahami isi teks narasi, mengidentifikasi makna kata bermakna ganda, serta membaca denah sederhana'],
                        ['Menulis', 'Peserta didik menulis laporan hasil wawancara atau pengalaman perjalanan dengan paragraf deduktif/induktif terstruktur.', 'menyusun teks laporan wawancara dan paragraf deskriptif menggunakan kalimat efektif sesuai PUEBI'],
                    ],
                    'Matematika' => [
                        ['Bilangan', 'Peserta didik memahami bilangan cacah sampai 10.000, faktor, kelipatan bilangan, dan pecahan senilai.', 'menentukan nilai tempat bilangan cacah hingga 10.000 serta menyelesaikan operasi perkalian dan pembagian'],
                        ['Bilangan', 'Peserta didik membandingkan, mengurutkan, serta mengubah pecahan biasa, campuran, desimal, dan persen sederhana.', 'menentukan pecahan senilai dan membandingkan pecahan dengan berpenyebut sama maupun berbeda'],
                        ['Aljabar', 'Peserta didik mengidentifikasi pola gambar atau pola bilangan membesar/mengecil secara sistematis.', 'menentukan dan melanjutkan pola barisan bilangan serta pola gambar geometri secara tepat'],
                    ],
                    'Ilmu Pengetahuan Alam dan Sosial (IPAS)' => [
                        ['Pemahaman IPAS', 'Peserta didik menganalisis bagian tubuh tumbuhan beserta proses fotosintesis serta daur hidup makhluk hidup.', 'menjelaskan fungsi bagian tumbuhan dan proses fotosintesis dalam menjaga kelangsungan hidup'],
                        ['Pemahaman IPAS', 'Peserta didik memahami konsep gaya (otot, gravitasi, magnet, gesek) serta pengaruh gaya terhadap gerak dan bentuk benda.', 'mengidentifikasi berbagai jenis gaya dan menyelidiki pengaruhnya terhadap benda dalam percobaan sederhana'],
                        ['Keterampilan Proses', 'Peserta didik merancang pengamatan gaya atau tumbuhan serta menyajikan hasilnya dalam bentuk tabel/laporan.', 'melakukan percobaan gaya magnet atau fotosintesis dan mempresentasikan simpulan secara sistematis'],
                    ],
                    'Bahasa Inggris' => [
                        ['Menyimak - Berbicara', 'Peserta didik menggunakan ungkapan present continuous sederhana, angka ratusan, serta nama ruangan di rumah.', 'mengungkapkan kegiatan yang sedang berlangsung menggunakan pola kalimat Present Continuous dengan tepat'],
                        ['Membaca - Memirsa', 'Peserta didik memahami teks deskripsi singkat mengenai kondisi rumah dan aktivitas keluarga.', 'membaca dan menjawab pertanyaan teks pendek tentang ruangan dan kegiatan di rumah'],
                        ['Menulis - Mempresentasikan', 'Peserta didik menulis paragraf pendek tentang aktivitas sehari-hari bersama anggota keluarga di rumah.', 'menyusun kalimat deskripsi aktivitas keluarga menggunakan kosakata Bahasa Inggris dengan tepat'],
                    ],
                    'Pendidikan Jasmani, Olahraga, dan Kesehatan' => [
                        ['Keterampilan Gerak', 'Peserta didik mempraktikkan variasi gerak dasar spesifik dalam permainan invasi, net, dan lapangan sederhana.', 'mempraktikkan teknik passing, dribel, dan kontrol bola dalam permainan bola besar secara kooperatif'],
                        ['Aktivitas Bela Diri / Kebugaran', 'Peserta didik mempraktikkan sikap kuda-kuda dan gerak bela diri dasar serta latihan daya tahan tubuh.', 'mempraktikkan gerak dasar pencak silat atau latihan kebugaran jasmani untuk melatih kelincahan dan daya tahan'],
                        ['Kesehatan', 'Peserta didik memahami bahaya merokok, minuman keras, dan pentingnya menjaga kesehatan reproduksi secara awal.', 'memahami manfaat menjaga kebersihan pribadi serta mengenali bahaya rokok bagi kesehatan'],
                    ],
                    'Seni Budaya' => [
                        ['Mengalami (Seni Rupa)', 'Peserta didik mengapresiasi perspektif sederhana, tekstur nyata/semu, dan teknik arsir dalam menggambar.', 'menerapkan teknik arsir dan komposisi perspektif sederhana dalam menggambar pemandangan atau benda'],
                        ['Menciptakan (Seni Musik)', 'Peserta didik memahami notasi angka, interval nada sederhana, dan menyanyikan lagu daerah dengan artikulasi jelas.', 'menyanyikan lagu daerah atau lagu wajib nasional dengan intonasi dan tempo yang tepat'],
                        ['Merefleksikan', 'Peserta didik mengevaluasi komposisi dan kerapihan karya seni yang dibuat berdasarkan unsur seni rupa.', 'memberikan tanggapan kritis yang membangun terhadap komposisi karya seni kelompok'],
                    ],
                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik menyimak teks carita rakyat Sunda dan memahami unsur intrinsik tokoh serta latarnya.', 'mengidentifikasi tokoh, watak, dan amanat dari carita rakyat atau dongeng Sunda yang disimak'],
                        ['Nyarita', 'Peserta didik menyampaikan dialog paguneman dengan memperhatikan intonasi dan ragam basa hormat ke sesepuh.', 'mempraktikkan paguneman sopan dengan guru atau orang tua menggunakan ragam basa Sunda hormat'],
                        ['Maca jeung Nulis', 'Peserta didik membaca dan menulis sajak Sunda bertema cinta tanah air dan indahnya alam Pasundan.', 'membaca sajak Sunda dengan ekspresi tepat dan menulis puisi pendek berbahasa Sunda'],
                    ],
                ],
                2 => [
                    'Pendidikan Agama dan Budi Pekerti' => [
                        ['Akidah & Akhlak', 'Peserta didik memahami hikmah beriman kepada rasul-rasul Allah dan pentingnya sikap amanah serta salam.', 'menjelaskan sifat wajib bagi rasul Allah dan membiasakan perilaku jujur, tabligh, serta amanah'],
                        ['Fikih', 'Peserta didik memahami ketentuan shalat Jumat, shalat duha, dan shalat tahajud sebagai ibadah sunah.', 'menjelaskan ketentuan dan keutamaan shalat Jumat serta shalat sunah dalam kehidupan Muslim'],
                        ['Sejarah Peradaban Islam', 'Peserta didik mengenal kisah perjuangan Nabi Muhammad saw. saat hijrah ke Madinah dan persaudaraan Muhajirin-Ansar.', 'menceritakan kembali peristiwa hijrah Nabi Muhammad saw. ke Madinah dan meneladani semangat persaudaraan'],
                    ],
                    'Pendidikan Pancasila' => [
                        ['UUD NRI Tahun 1945', 'Peserta didik memahami tata cara pelaksanaan musyawarah serta pelaksanaan kewajiban warga negara di lingkungan desa.', 'menunjukkan contoh pelaksanaan kewajiban warga di sekolah dan lingkungan desa/kelurahan'],
                        ['NKRI', 'Peserta didik mengenal struktur pemerintahan desa/kelurahan, kecamatan, dan wilayah kabupaten/kota tempat tinggal.', 'mengidentifikasi perangkat pemerintahan desa/kelurahan dan kecamatan serta tugas pelayanannya'],
                        ['Pancasila', 'Peserta didik membangun persatuan dalam kerja kelompok dan menumbuhkan sikap cinta tanah air.', 'menerapkan sikap rela berkorban dan gotong royong dalam kegiatan bakti sosial sekolah'],
                    ],
                    'Bahasa Indonesia' => [
                        ['Membaca dan Memirsa', 'Peserta didik membandingkan fakta dan opini pada teks berita, artikel anak, serta petunjuk arah mata angin.', 'membedakan kalimat fakta dan kalimat opini dalam bacaan informatif tentang lingkungan dan budaya'],
                        ['Berbicara', 'Peserta didik mempresentasikan hasil karya tulis atau menceritakan isi bacaan fiksi dengan bahasa santun dan terstruktur.', 'menyampaikan ringkasan cerita dan tanggapan diskusi kelompok dengan runtut serta santun'],
                        ['Menulis', 'Peserta didik menulis teks narasi imajinatif atau puisi bertema lingkungan menggunakan pilihan kata yang kaya.', 'menulis cerita pendek atau puisi bertema peduli lingkungan dengan ejaan dan diksi yang variatif'],
                    ],
                    'Matematika' => [
                        ['Pengukuran', 'Peserta didik menentukan keliling dan luas bangun persegi serta persegi panjang menggunakan satuan baku dan tidak baku.', 'menghitung luas dan keliling persegi serta persegi panjang menggunakan satuan baku sentimeter persegi'],
                        ['Geometri', 'Peserta didik mengidentifikasi ciri-ciri bangun datar segi banyak beraturan dan tidak beraturan serta simetri lipat.', 'membedakan segi banyak beraturan dan tidak beraturan serta menggambar bentuk bangun datar simetris'],
                        ['Analisis Data', 'Peserta didik mengumpulkan, membaca, dan membuat piktogram serta diagram batang dari data kelas.', 'menyajikan data hasil survei kelas dalam diagram batang dan menafsirkan informasi tertingginya'],
                    ],
                    'Ilmu Pengetahuan Alam dan Sosial (IPAS)' => [
                        ['Pemahaman IPAS', 'Peserta didik mengenal sejarah kerajaan bercorak Hindu-Buddha dan Islam di Nusantara beserta peninggalannya.', 'mengidentifikasi peninggalan sejarah kerajaan di Indonesia serta pengaruhnya bagi budaya masa kini'],
                        ['Pemahaman IPAS', 'Peserta didik memahami jenis kebutuhan manusia, kegiatan ekonomi produksi-distribusi-konsumsi, serta kearifan lokal.', 'membedakan kebutuhan primer, sekunder, dan tersier serta menjelaskan kegiatan jual beli di sekitar'],
                        ['Keterampilan Proses', 'Peserta didik memetakan potensi ekonomi dan kearifan lokal daerah tempat tinggal dalam bentuk poster/bagan.', 'menyajikan hubungan antara bentang alam daerah dengan pekerjaan masyarakat dalam proyek sederhana'],
                    ],
                    'Bahasa Inggris' => [
                        ['Menyimak - Berbicara', 'Peserta didik menyebutkan waktu (pukul tepat dan setengah), alat transportasi, dan rutinitas harian.', 'menanyakan dan menyebutkan waktu (telling time) serta jenis transportasi ke sekolah dalam Bahasa Inggris'],
                        ['Membaca - Memirsa', 'Peserta didik memahami kalimat sederhana menggunakan kata keterangan frekuensi (always, usually, sometimes).', 'memahami teks sederhana tentang rutinitas harian dengan keterangan waktu dan frekuensi'],
                        ['Menulis - Mempresentasikan', 'Peserta didik menulis jadwal kegiatan harian lengkap dengan jam dan alat transportasi yang digunakan.', 'menulis paragraf pendek mengenai rutinitas sekolah setiap hari dalam Bahasa Inggris'],
                    ],
                    'Pendidikan Jasmani, Olahraga, dan Kesehatan' => [
                        ['Keterampilan Gerak', 'Peserta didik mengombinasikan pola gerak spesifik dalam permainan bulu tangkis/tenis meja atau kasti sederhana.', 'mempraktikkan gerak dasar memukul bola kecil dan memposisikan tubuh dengan tepat dalam permainan lapangan'],
                        ['Aktivitas Senam & Ritmik', 'Peserta didik melakukan kombinasi gerakan senam lantai berguling depan ringan dan langkah berirama.', 'melakukan gerak roll depan dengan bimbingan aman serta gerak berirama dengan kompak'],
                        ['Kesehatan', 'Peserta didik memahami cara mencegah penyakit menular ringan dan membiasakan pola hidup sehat.', 'menjelaskan pentingnya imunisasi, kebersihan jajanan, serta pencegahan penyakit musiman di sekolah'],
                    ],
                    'Seni Budaya' => [
                        ['Menciptakan (Seni Rupa)', 'Peserta didik membuat karya seni kriya atau diorama sederhana bertema kearifan lokal maupun lingkungan.', 'membuat produk kriya atau konstruksi sederhana dari bahan ramah lingkungan dengan finising rapi'],
                        ['Menciptakan (Seni Teater)', 'Peserta didik menyusun dialog sederhana dan memerankan drama bertema kehidupan sehari-hari atau legenda lokal.', 'menampilkan pementasan drama pendek kelompok dengan pelafalan, gerak panggung, dan ekspresi baik'],
                        ['Merefleksikan', 'Peserta didik mempresentasikan ide konsep karya serta manfaat estetika karya bagi masyarakat sekitar.', 'menjelaskan makna karya seni buatan kelompok dan menanggapi karya teman secara positif'],
                    ],
                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik memahami isi teks informasi mengenai kesenian tradisional Sunda dan tokoh pahlawan daerah.', 'memahami teks bahasan tentang ragam kesenian tradisional Jawa Barat dan Bogor dengan tepat'],
                        ['Nyarita', 'Peserta didik melantunkan kawih atau menjelaskan cara pembuatan makanan khas daerah dalam Bahasa Sunda.', 'mendeskripsikan makanan tradisional atau permainan khas Sunda secara lisan menggunakan bahasa sopan'],
                        ['Maca jeung Nulis', 'Peserta didik menulis karangan pendek mengenai pengalaman wisata lokal atau kerja sama di lingkungan rumah.', 'menulis karangan narasi pendek dalam Bahasa Sunda dengan penggunaan tanda baca yang sesuai'],
                    ],
                ],
            ],
            5 => [
                1 => [
                    'Pendidikan Agama dan Budi Pekerti' => [
                        ['Al-Quran Hadis', 'Peserta didik membaca, menulis, menghafal, dan memahami pesan pokok surah Al-Maun beserta hadis menyayangi anak yatim.', 'membaca dan menjelaskan pesan surah Al-Maun tentang kepedulian sosial terhadap anak yatim dan fakir miskin'],
                        ['Akidah', 'Peserta didik memahami Asmaul Husna Al-Qawiyyu, Al-Qayyum, Al-Muhyi, Al-Mumit, dan Al-Baits.', 'menghayati makna Asmaul Husna Al-Qawiyyu dan Al-Qayyum melalui perilaku mandiri dan pantang menyerah'],
                        ['Akhlak', 'Peserta didik membiasakan sikap saling menghormati, amanah, dan hidup bersahaja sebagai cerminan akhlak mulia.', 'menunjukkan perilaku rendah hati, amanah, dan peduli antarsesama warga sekolah'],
                    ],
                    'Pendidikan Pancasila' => [
                        ['Pancasila', 'Peserta didik memahami kronologi perumusan Pancasila dan meneladani sikap patriotik para pendiri bangsa.', 'menguraikan nilai kebersamaan dalam proses perumusan Pancasila dan mempraktikkan gotong royong di sekolah'],
                        ['UUD NRI Tahun 1945', 'Peserta didik menganalisis bentuk penerapan hak, kewajiban, dan tanggung jawab warga negara dalam kehidupan bersama.', 'menunjukkan kesadaran melaksanakan norma dan aturan dengan penuh tanggung jawab tanpa paksaan'],
                        ['Bhinneka Tunggal Ika', 'Peserta didik mengidentifikasi upaya menjaga keharmonisan di tengah keragaman budaya, suku, dan agama di Indonesia.', 'memecahkan masalah sederhana di lingkungan kelompok dengan menjunjung nilai persatuan'],
                    ],
                    'Bahasa Indonesia' => [
                        ['Menyimak', 'Peserta didik menganalisis informasi tersurat dan tersirat dari paparan lisan, teks berita, maupun audio.', 'menyimak informasi lisan dan menyimpulkan gagasan utama serta pesan tersembunyi secara kritis'],
                        ['Membaca dan Memirsa', 'Peserta didik memahami unsur intrinsik cerita fiksi, kata sifat/imbuhan, majas metafora, dan teks eksplanasi.', 'mengidentifikasi unsur intrinsik cerita serta membedakan makna denotasi dan konotasi dalam bacaan'],
                        ['Menulis', 'Peserta didik menulis surat pribadi, surat resmi sederhana, serta teks eksplanasi dengan struktur runtut.', 'menyusun paragraf eksplanasi dan cerita kreatif menggunakan ejaan, imbuhan meN-, dan tanda baca baku'],
                    ],
                    'Matematika' => [
                        ['Bilangan', 'Peserta didik memahami bilangan cacah hingga 100.000, KPK, FPB, serta operasi hitung pecahan dan desimal.', 'membaca, menulis, dan membandingkan bilangan cacah sampai 100.000 serta menentukan KPK dan FPB'],
                        ['Bilangan', 'Peserta didik menyelesaikan operasi penjumlahan, pengurangan, perkalian, dan pembagian pecahan dalam masalah kontekstual.', 'menyelesaikan operasi hitung penjumlahan dan pengurangan pecahan berpenyebut berbeda dengan tepat'],
                        ['Pengukuran', 'Peserta didik menghitung keliling bangun datar gabungan serta memahami konsep sudut pada segitiga dan jam.', 'menghitung keliling berbagai bentuk bangun datar gabungan menggunakan rumus secara akurat'],
                    ],
                    'Ilmu Pengetahuan Alam dan Sosial (IPAS)' => [
                        ['Pemahaman IPAS', 'Peserta didik menyelidiki sifat cahaya, sifat bunyi, sistem pernapasan, pencernaan, dan keseimbangan ekosistem.', 'menjelaskan sifat-sifat cahaya dan bunyi serta keterkaitan alat indra penglihatan dan pendengaran'],
                        ['Pemahaman IPAS', 'Peserta didik menganalisis hubungan rantai makanan, jaring-jaring makanan, dan peran manusia menjaga ekosistem.', 'menyusun rantai makanan pada suatu ekosistem serta menganalisis dampak kerusakan lingkungan'],
                        ['Keterampilan Proses', 'Peserta didik merencanakan eksperimen sederhana tentang listrik/magnet/ekosistem dan menafsirkan data percobaan.', 'melakukan penyelidikan sifat magnet atau kelistrikan sederhana dan mempresentasikan laporannya'],
                    ],
                    'Bahasa Inggris' => [
                        ['Menyimak - Berbicara', 'Peserta didik menggunakan kosakata rasa makanan, gangguan kesehatan ringan, pakaian, dan ciri fisik seseorang.', 'menyebutkan kosakata rasa makanan serta keluhan kesehatan ringan dalam dialog Bahasa Inggris sederhana'],
                        ['Membaca - Memirsa', 'Peserta didik memahami teks fungsional pendek seperti menu restoran, jadwal dokter, atau brosur kegiatan sekolah.', 'membaca dan memahami informasi kunci pada daftar menu dan teks deskripsi singkat berbahasa Inggris'],
                        ['Menulis - Mempresentasikan', 'Peserta didik menyusun kalimat perbandingan (comparative adjective) dan teks deskriptif orang/benda.', 'menulis kalimat perbandingan fisik maupun sifat objek menggunakan degree of comparison sederhana'],
                    ],
                    'Pendidikan Jasmani, Olahraga, dan Kesehatan' => [
                        ['Keterampilan Gerak', 'Peserta didik menerapkan variasi dan kombinasi gerak dasar spesifik permainan bola basket, voli mini, atau sepak bola.', 'mempraktikkan kombinasi teknik passing, servis, dan gerak koordinasi tim dalam permainan bola besar'],
                        ['Aktivitas Atletik', 'Peserta didik mempraktikkan variasi nomor lari sambung, lompat jauh, dan lempar roket/turbo dengan teknik dasar benar.', 'melakukan teknik awalan lari dan lompat jauh secara terkoordinasi serta menjunjung sportivitas'],
                        ['Kesehatan', 'Peserta didik memahami bahaya merokok, minuman keras, dan penyalahgunaan zat adiktif bagi organ tubuh.', 'menjelaskan dampak negatif asap rokok dan zat berbahaya terhadap kesehatan paru-paru dan jantung'],
                    ],
                    'Seni Budaya' => [
                        ['Mengalami (Seni Rupa)', 'Peserta didik memahami prinsip keseimbangan, proporsi, serta unsur ragam hias Nusantara dari berbagai daerah.', 'menganalisis unsur komposisi simetris dan asimetris pada gambar ilustrasi dan ragam hias daerah'],
                        ['Menciptakan (Seni Rupa)', 'Peserta didik berkarya menggambar ekspresif bertema budaya daerah atau membuat karya seni makrame/anyaman.', 'membuat karya gambar ragam hias Nusantara atau anyaman dasar dengan teknik yang rapi dan proporsional'],
                        ['Menciptakan (Seni Musik)', 'Peserta didik memahami tangga nada diatonis mayor dan minor serta mempraktikkannya dalam lagu wajib.', 'membedakan lagu bertangga nada mayor dan minor serta menyanyikannya dengan ekspresi musikal yang tepat'],
                    ],
                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik menyimak teks pupuh Maskumambang/Mijil serta biantara sederhana tentang kebersihan dan budi pekerti.', 'memahami struktur guru wilangan jeung guru lagu pada pupuh Sunda sederhana secara tepat'],
                        ['Nyarita', 'Peserta didik menyajikan guguritan atau menyampaikan pendapat dalam musyawarah kelas dengan Bahasa Sunda sopan.', 'menyampaikan pendapat dan nembangkeun pupuh Sunda sederhana dengan lafal yang jelas'],
                        ['Maca jeung Nulis', 'Peserta didik membaca teks aksara/carita Sunda bertema kesehatan dan menulis karangan deskripsi tentang sekolah.', 'membaca bacaan bertema budaya hidup sehat serta menyusun karangan pendek berbahasa Sunda dengan benar'],
                    ],
                ],
                2 => [
                    'Pendidikan Agama dan Budi Pekerti' => [
                        ['Al-Quran Hadis', 'Peserta didik membaca, menghafal, dan memahami makna surah Ali Imran ayat 64 serta Al-Baqarah ayat 256 tentang persatuan.', 'membaca ayat Al-Quran tentang hidup rukun dalam perbedaan dan mengamalkannya di kehidupan sekolah'],
                        ['Fikih', 'Peserta didik memahami hukum dan tata cara ibadah kurban, zakat fitrah, infak, dan sedekah.', 'menjelaskan ketentuan zakat fitrah dan mempraktikkan sikap gemar berinfak serta berbagi kepada sesama'],
                        ['Sejarah Peradaban Islam', 'Peserta didik mengambil keteladanan peristiwa Fathu Makkah dan Khulafaurrasyidin Abu Bakar serta Umar bin Khattab.', 'menceritakan keteladanan kepemimpinan yang adil dan tegas dari kisah sahabat Khulafaurrasyidin'],
                    ],
                    'Pendidikan Pancasila' => [
                        ['Bhinneka Tunggal Ika', 'Peserta didik menelaah potensi konflik akibat keberagaman dan mempraktikkan solusi penyelesaian secara damai.', 'menghargai tradisi masyarakat setempat dan menyelesaikan perbedaan pendapat melalui diskusi damai'],
                        ['NKRI', 'Peserta didik mengenal wilayah geografis Indonesia sebagai negara kepulauan serta sikap mempertahankan keutuhan NKRI.', 'mengidentifikasi keragaman potensi provinsi Indonesia dan mewujudkan cinta tanah air lewat prestasi belajar'],
                        ['UUD NRI Tahun 1945', 'Peserta didik berpartisipasi aktif merancang aturan kerja sama kelompok untuk kegiatan proyek bersama.', 'berkomitmen menaati kesepakatan kelas dan menjaga ketertiban sekolah secara konsisten'],
                    ],
                    'Bahasa Indonesia' => [
                        ['Membaca dan Memirsa', 'Peserta didik mengevaluasi isi teks sejarah, teks pidato persuasi, serta infografis informasi publik.', 'menemukan pokok informasi dari teks eksplanasi sejarah dan memahami isi pengumuman atau brosur'],
                        ['Berbicara', 'Peserta didik menyampaikan tanggapan, ringkasan buku fiksi/nonfiksi, dan pidato pendek secara runtut dan percaya diri.', 'menyampaikan tanggapan logis serta berpidato singkat tentang ajakan kebaikan dengan intonasi tepat'],
                        ['Menulis', 'Peserta didik menulis teks eksposisi sederhana, pantun nasihat, serta teks laporan pengamatan lingkungan.', 'menulis teks pidato persuasif pendek dan laporan pengamatan terstruktur sesuai kaidah bahasa baku'],
                    ],
                    'Matematika' => [
                        ['Pengukuran & Geometri', 'Peserta didik menentukan luas bangun datar segitiga, jajar genjang, belah ketupat, dan trapesium serta ciri bangun ruang prisma/kubus.', 'menghitung luas bangun datar segitiga dan segiempat serta mengidentifikasi sifat bangun ruang kubus dan balok'],
                        ['Geometri', 'Peserta didik mengukur besar sudut dengan busur derajat serta menentukan sudut pada bangun datar.', 'mengukur dan menggambar besar sudut menggunakan busur derajat dengan ketelitian tinggi'],
                        ['Analisis Data', 'Peserta didik mengumpulkan data primer, menyajikannya dalam tabel frekuensi, diagram garis, dan diagram batang ganda.', 'membaca serta menyajikan data perkembangan nilai/jumlah benda dalam tabel dan diagram garis sederhana'],
                    ],
                    'Ilmu Pengetahuan Alam dan Sosial (IPAS)' => [
                        ['Pemahaman IPAS', 'Peserta didik memahami pernapasan, pencernaan manusia, dan upaya menjaga kesehatan organ tubuh dari penyakit.', 'mengidentifikasi organ pernapasan dan pencernaan manusia beserta cara menjaga kesehatannya'],
                        ['Pemahaman IPAS', 'Peserta didik menganalisis perjuangan bangsa Indonesia menghadapi penjajahan serta kondisi geografis wilayah NKRI.', 'menjelaskan faktor penyebab penjajahan dan meneladani semangat perjuangan pahlawan nasional Indonesia'],
                        ['Keterampilan Proses', 'Peserta didik mengidentifikasi masalah sampah dan perubahan alam di lingkungan sekitar serta merancang solusi ramah lingkungan.', 'mengamati permasalahan lingkungan sekitar dan menyajikan gagasan pelestarian alam dalam bentuk proyek'],
                    ],
                    'Bahasa Inggris' => [
                        ['Menyimak - Berbicara', 'Peserta didik mengenal bagian-bagian tubuh secara rinci, hewan purba/langka, dan kegiatan masa lampau (past simple dasar).', 'menceritakan kejadian atau aktivitas sederhana yang sudah dilakukan kemarin dalam Bahasa Inggris'],
                        ['Membaca - Memirsa', 'Peserta didik membaca narasi sederhana bertema liburan maupun kisah pendek berbentuk past tense dasar.', 'memahami isi cerita singkat tentang kegiatan liburan dan menemukan kosakata kata kerja bentuk lampau'],
                        ['Menulis - Mempresentasikan', 'Peserta didik menyusun karangan pendek bertema pengalaman pribadi di sekolah/rumah menggunakan kosakata tepat.', 'menulis kalimat dan paragraf singkat pengalaman akhir pekan menggunakan struktur Bahasa Inggris yang baik'],
                    ],
                    'Pendidikan Jasmani, Olahraga, dan Kesehatan' => [
                        ['Keterampilan Gerak', 'Peserta didik menunjukkan koordinasi gerak senam irama beregu dan teknik renang dasar / keselamatan air.', 'mempraktikkan variasi gerak langkah berirama secara serasi dengan musik pengiring dalam kelompok'],
                        ['Keterampilan Gerak', 'Peserta didik mempraktikkan variasi gerak dasar kasti, rounders, atau bola bakar dengan strategi tim.', 'menerapkan strategi dasar berlari, melempar, dan menangkap bola saat bermain permainan lapangan'],
                        ['Kesehatan', 'Peserta didik memahami pertolongan pertama cedera terkilir/memar serta pola makan sehat untuk remaja awal.', 'menjelaskan penanganan awal cedera olahraga ringan dan memilih pola konsumsi makanan bergizi seimbang'],
                    ],
                    'Seni Budaya' => [
                        ['Menciptakan (Seni Rupa)', 'Peserta didik mengolah limbah anorganik/organik menjadi produk karya kerajinan fungsional bernilai estetis.', 'merancang dan membuat produk daur ulang kreatif yang rapi serta bermanfaat dalam kehidupan sehari-hari'],
                        ['Menciptakan (Seni Tari)', 'Peserta didik menampilkan pola lantai tari kreasi daerah dengan memperhatikan keserasian gerak dan iringan.', 'menampilkan tari kreasi daerah dengan pola lantai bervariasi dan kekompakan ekspresi kelompok'],
                        ['Berdampak', 'Peserta didik menyumbangkan ide kreatif dalam merancang pameran seni dan pertunjukan kelas akhir tahun.', 'berkolaborasi dengan penuh tanggung jawab dalam menyiapkan karya seni untuk pameran kelas'],
                    ],
                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik memahami warta berita daerah serta teks tentang peristiwa bersejarah di tatar Sunda.', 'menyimak isi warta berita dan kisah kepahlawanan tokoh daerah Sunda dengan cermat'],
                        ['Nyarita', 'Peserta didik berwawancara singkat dan menyampaikan laporan hasil wawancara menggunakan Bahasa Sunda santun.', 'melakukan wawancara sederhana dengan warga sekolah menggunakan ragam basa Sunda yang sopan'],
                        ['Maca jeung Nulis', 'Peserta didik mengenal dasar aksara Sunda atau menulis surat/laporan kegiatan singkat berbahasa Sunda.', 'membaca wacana deskriptif budaya Sunda dan menulis ringkasan dengan ejaan yang tepat'],
                    ],
                ],
            ],
            6 => [
                1 => [
                    'Pendidikan Agama dan Budi Pekerti' => [
                        ['Al-Quran Hadis', 'Peserta didik membaca, menulis, menghafal, dan memahami surah Ad-Dhuha serta hadis keutamaan memberi.', 'membaca surah Ad-Dhuha dengan tartil dan menjelaskan makna mensyukuri nikmat Allah Swt.'],
                        ['Akidah', 'Peserta didik memahami Asmaul Husna Al-Ghaffar, Al-Afuw, Al-Wahid, dan As-Samad serta iman kepada Qada dan Qadar.', 'menjelaskan makna sifat Allah Al-Ghaffar dan Al-Afuw serta membiasakan sikap pemaaf dan tawakal'],
                        ['Akhlak', 'Peserta didik membiasakan sikap jujur, ikhlas memaafkan, peduli lingkungan, dan menjaga persaudaraan.', 'menerapkan sikap tulus memaafkan kesalahan teman dan peduli menjaga kelestarian lingkungan sekitar'],
                    ],
                    'Pendidikan Pancasila' => [
                        ['Pancasila', 'Peserta didik menghubungkan nilai antar-sila Pancasila sebagai satu kesatuan utuh dalam pengambilan keputusan hidup.', 'menganalisis keterkaitan nilai sila-sila Pancasila dan menerapkannya dalam memecahkan masalah di sekolah'],
                        ['UUD NRI Tahun 1945', 'Peserta didik mengidentifikasi pelaksanaan hak, kewajiban, serta aturan musyawarah mufakat dalam masyarakat.', 'menjelaskan pentingnya kesadaran membayar iuran bersama, menaati aturan, dan menghargai hasil musyawarah'],
                        ['Bhinneka Tunggal Ika', 'Peserta didik menunjukkan sikap menghormati keragaman budaya sebagai kekuatan bangsa di era global.', 'berperan aktif menjaga kerukunan di tengah keragaman budaya serta menghargai kearifan lokal Indonesia'],
                    ],
                    'Bahasa Indonesia' => [
                        ['Menyimak', 'Peserta didik menganalisis informasi utama, sudut pandang penulis, dan fakta pendukung dari teks pidato atau berita.', 'menyimak teks pidato atau laporan berita serta mengevaluasi gagasan pokok dan fakta pendukungnya'],
                        ['Membaca dan Memirsa', 'Peserta didik membandingkan ciri teks fiksi dan nonfiksi, memahami grafik informasi, serta memaknai peribahasa.', 'memahami isi teks biografi, informasi pada grafik, dan makna ungkapan maupun peribahasa dalam bacaan'],
                        ['Menulis', 'Peserta didik menulis teks laporan hasil pengamatan, formulir pendaftaran, dan esai argumentasi sederhana.', 'mengisi formulir resmi dengan benar serta menulis teks laporan hasil pengamatan secara runtut dan baku'],
                    ],
                    'Matematika' => [
                        ['Bilangan', 'Peserta didik mengoperasikan pecahan, desimal, persen, serta menyelesaikan masalah rasio dan perbandingan senilai.', 'menyelesaikan operasi hitung perkalian dan pembagian pecahan serta mengubahnya ke bentuk desimal'],
                        ['Bilangan & Rasio', 'Peserta didik memahami konsep rasio, proporsi, dan perbandingan dua besaran dalam konteks kehidupan sehari-hari.', 'memecahkan masalah perbandingan sederhana dan rasio dua besaran dalam soal cerita dengan tepat'],
                        ['Geometri', 'Peserta didik menghitung luas dan keliling lingkaran atau bagian lingkaran serta menganalisis sifat-sifatnya.', 'menentukan keliling dan luas lingkaran maupun bangun datar gabungan secara akurat'],
                    ],
                    'Ilmu Pengetahuan Alam dan Sosial (IPAS)' => [
                        ['Pemahaman IPAS', 'Peserta didik menganalisis rangka, otot, sistem saraf manusia, energi listrik terbarukan, dan tata surya.', 'menjelaskan fungsi rangka, sendi, dan otot manusia serta cara menjaga kesehatan sistem gerak'],
                        ['Pemahaman IPAS', 'Peserta didik memahami rangkaian listrik seri-paralel serta sumber energi alternatif ramah lingkungan.', 'merangkai percobaan listrik seri dan paralel sederhana serta menjelaskan cara menghemat energi listrik'],
                        ['Keterampilan Proses', 'Peserta didik merumuskan hipotesis ilmiah sederhana dan menyajikan hasil investigasi sains/sosial secara sistematis.', 'menyusun laporan investigasi ilmiah tentang energi alternatif dengan data yang terstruktur'],
                    ],
                    'Bahasa Inggris' => [
                        ['Menyimak - Berbicara', 'Peserta didik menceritakan peristiwa masa lampau serta rencana masa depan menggunakan be going to / will.', 'menceritakan pengalaman masa lalu dan rencana cita-cita masa depan menggunakan Bahasa Inggris sederhana'],
                        ['Membaca - Memirsa', 'Peserta didik memahami isi teks naratif maupun artikel sederhana bertema profesi, teknologi, dan lingkungan.', 'membaca dan menyimpulkan informasi utama dari teks bacaan berbahasa Inggris bertema teknologi dan profesi'],
                        ['Menulis - Mempresentasikan', 'Peserta didik menulis surat singkat, diary, atau deskripsi cita-cita diri menggunakan struktur kalimat yang tepat.', 'menulis paragraf deskriptif mengenai cita-cita dan rencana masa depan dalam Bahasa Inggris'],
                    ],
                    'Pendidikan Jasmani, Olahraga, dan Kesehatan' => [
                        ['Keterampilan Gerak', 'Peserta didik menerapkan kombinasi strategi permainan bola besar (passing, shooting, pertahanan tim) secara sportif.', 'menampilkan kombinasi teknik menyerang dan bertahan dalam permainan beregu dengan menjunjung fair play'],
                        ['Aktivitas Senam & Kebugaran', 'Peserta didik merancang latihan kebugaran jasmani mandiri (daya tahan, kekuatan, kelincahan) sesuai usia.', 'mempraktikkan program latihan kebugaran jasmani sederhana untuk menjaga kesehatan dan stamina tubuh'],
                        ['Kesehatan', 'Peserta didik memahami perubahan fisik masa pubertas dan cara menjaga kebersihan serta kesehatan reproduksi.', 'menjelaskan cara menjaga kebersihan diri dan kesehatan fisik maupun emosional pada masa pubertas'],
                    ],
                    'Seni Budaya' => [
                        ['Mengalami (Seni Rupa)', 'Peserta didik menganalisis prinsip kesatuan, kontras, dan pesan visual pada poster maupun karya seni kontemporer.', 'merancang komposisi poster edukasi dengan perpaduan tipografi, gambar, dan warna yang harmonis'],
                        ['Menciptakan (Seni Rupa)', 'Peserta didik memproduksi karya seni grafis, patung plastisin/tanah liat, atau poster bertema ajakan positif.', 'membuat karya seni poster layanan masyarakat atau patung konstruksi tiga dimensi secara kreatif'],
                        ['Menciptakan (Seni Musik)', 'Peserta didik memadukan vokal bernyanyi dua suara atau ansambel musik sederhana dengan harmonis.', 'memainkan alat musik melodis sederhana atau bernyanyi unisono dan canon dengan tempo yang tepat'],
                    ],
                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik menyimak teks biantara (pidato) dan carita pondok bertema kepemimpinan serta gotong royong.', 'memahami struktur bagian bubuka, eusi, dan panutup pada teks biantara berbahasa Sunda'],
                        ['Nyarita', 'Peserta didik menyampaikan pidato singkat atau diskusi pemecahan masalah dengan Bahasa Sunda yang baik dan santun.', 'menyampaikan pidato (biantara) singkat bertema perpisahan atau cinta lingkungan dengan bahasa santun'],
                        ['Maca jeung Nulis', 'Peserta didik membaca wacana nonfiksi dan menulis naskah biantara atau karangan argumentasi sederhana.', 'menulis kerangka dan naskah biantara singkat dalam Bahasa Sunda sesuai kaidah tata bahasa'],
                    ],
                ],
                2 => [
                    'Pendidikan Agama dan Budi Pekerti' => [
                        ['Al-Quran Hadis & Akhlak', 'Peserta didik memahami kandungan surah Al-Ala serta pentingnya menjaga lingkungan dan amanah kepemimpinan.', 'membaca surah Al-Ala beserta pesan menjaga kebersihan jiwa dan tanggung jawab lingkungan'],
                        ['Fikih', 'Peserta didik membedakan makanan dan minuman halal-haram serta tata cara muamalah jujur dalam jual beli.', 'membedakan makanan dan minuman yang halal serta mempraktikkan sikap jujur dalam bermuamalah'],
                        ['Sejarah Peradaban Islam', 'Peserta didik meneladani sikap bijaksana sahabat Ali bin Abi Thalib r.a. dan tokoh penyebar Islam yang damai.', 'menceritakan keteladanan kecerdasan dan keberanian sahabat Ali bin Abi Thalib r.a. dalam membela kebenaran'],
                    ],
                    'Pendidikan Pancasila' => [
                        ['Pancasila & NKRI', 'Peserta didik mempraktikkan proyek gotong royong dan kepemimpinan pelajar berdasarkan nilai Pancasila.', 'menunjukkan inisiatif kerja bakti dan kepemimpinan positif sebagai teladan siswa kelas akhir'],
                        ['UUD NRI Tahun 1945', 'Peserta didik memahami hak dan kewajiban sebagai warga global yang peduli perdamaian dan kelestarian bumi.', 'menunjukkan kesadaran menegakkan keadilan, kejujuran, serta tanggung jawab di lingkungan sekolah'],
                        ['Bhinneka Tunggal Ika', 'Peserta didik melestarikan kekayaan budaya nasional di tengah arus globalisasi teknologi informasi.', 'menampilkan apresiasi terhadap budaya bangsa dan bersikap bijak dalam menggunakan teknologi digital'],
                    ],
                    'Bahasa Indonesia' => [
                        ['Membaca dan Memirsa', 'Peserta didik menganalisis informasi pada teks eksplanasi ilmiah, pidato perpisahan, dan karya sastra anak.', 'menyimpulkan isi bacaan ilmiah populer dan menilai pesan moral pada karya sastra anak'],
                        ['Berbicara', 'Peserta didik membacakan naskah pidato resmi atau mempresentasikan proyek akhir dengan artikulasi dan gestur mantap.', 'membawakan pidato perpisahan atau presentasi laporan ilmiah dengan percaya diri dan bahasa baku'],
                        ['Menulis', 'Peserta didik menyunting kesalahan ejaan dan tanda baca serta menulis teks pidato dan resensi buku singkat.', 'menulis teks pidato dan resensi buku bacaan dengan menerapkan EYD secara cermat'],
                    ],
                    'Matematika' => [
                        ['Geometri', 'Peserta didik mengidentifikasi sifat bangun ruang kubus, balok, prisma, tabung, limas, kerucut, dan bola beserta jaring-jaringnya.', 'membuat jaring-jaring bangun ruang kubus dan balok serta menghitung volume bangun ruang sederhana'],
                        ['Geometri & Lokasi', 'Peserta didik menentukan posisi titik pada bidang koordinat sederhana dan memahami skala peta/denah.', 'menentukan letak titik pada sistem koordinat Kartesius sederhana dan menghitung jarak skala'],
                        ['Analisis Data', 'Peserta didik menghitung nilai rata-rata (mean), modus, dan median dari kumpulan data hasil pengukuran.', 'menentukan rata-rata (mean), median, dan modus serta membaca diagram lingkaran data kelas'],
                    ],
                    'Ilmu Pengetahuan Alam dan Sosial (IPAS)' => [
                        ['Pemahaman IPAS', 'Peserta didik memahami sistem tata surya, rotasi-revolusi bumi dan bulan, serta dampaknya bagi kehidupan.', 'menjelaskan sistem tata surya, akibat rotasi bumi, revolusi bumi, serta terjadinya gerhana'],
                        ['Pemahaman IPAS', 'Peserta didik menganalisis peran Indonesia di kancah global (ASEAN/ekonomi kreatif) serta isu perubahan iklim.', 'menjelaskan bentuk kerja sama Indonesia dengan negara sahabat dan dampak globalisasi secara kritis'],
                        ['Keterampilan Proses', 'Peserta didik merancang proyek karya ilmiah atau aksi peduli lingkungan sekolah sebelum kelulusan.', 'menyusun dan mempresentasikan laporan proyek akhir IPAS secara terstruktur dan komunikatif'],
                    ],
                    'Bahasa Inggris' => [
                        ['Menyimak - Berbicara', 'Peserta didik berinteraksi dalam dialog perpisahan, meminta tolong dengan sopan, dan membahas topik global.', 'berkomunikasi dalam dialog sederhana mengenai persiapan kelulusan dan hobi menggunakan Bahasa Inggris'],
                        ['Membaca - Memirsa', 'Peserta didik memahami teks pengumuman sekolah, brosur digital, dan cerita pendek bertema persahabatan.', 'memahami pesan utama dari pengumuman tertulis dan teks cerita pendek berbahasa Inggris'],
                        ['Menulis - Mempresentasikan', 'Peserta didik menyusun kartu ucapan, biodata lengkap, dan esai pendek tentang kenangan masa sekolah dasar.', 'menulis teks deskripsi kenangan di sekolah dasar dan rencana masuk SMP dalam Bahasa Inggris'],
                    ],
                    'Pendidikan Jasmani, Olahraga, dan Kesehatan' => [
                        ['Keterampilan Gerak', 'Peserta didik mengevaluasi keterampilan gerak permainan net/invasi serta sikap kepemimpinan kapten regu.', 'menunjukkan keterampilan permainan tim yang efektif serta mempraktikkan kepemimpinan dan kerja sama sportif'],
                        ['Aktivitas Ritmik & Senam', 'Peserta didik merangkai gerakan senam kebugaran beregu dengan kreativitas formasi dan transisi gerak.', 'menampilkan rangkaian gerak senam kebugaran kelompok secara harmonis dan penuh percaya diri'],
                        ['Kesehatan', 'Peserta didik merancang gaya hidup aktif bebas gadget berlebih serta menjaga kesehatan fisik dan mental.', 'menerapkan pola hidup sehat aktif, menjaga kebugaran, dan menjauhi kebiasaan berisiko'],
                    ],
                    'Seni Budaya' => [
                        ['Menciptakan (Seni Rupa)', 'Peserta didik menghasilkan karya kolaboratif pameran akhir jenjang (lukisan, kriya batik ikat celup, atau komik edukasi).', 'membuat karya seni rupa batik ikat celup atau komik edukasi bertema persahabatan secara kreatif'],
                        ['Menciptakan (Seni Tari & Musik)', 'Peserta didik berkolaborasi mementaskan pergelaran seni musik dan tari daerah pada acara sekolah.', 'menampilkan pergelaran lagu dan tari kreasi daerah dengan ekspresi, tempo, dan kekompakan tinggi'],
                        ['Merefleksikan', 'Peserta didik menyusun portofolio refleksi proses berkarya seni selama menempuh pendidikan di Sekolah Dasar.', 'mengevaluasi perkembangan karya seni diri dan mengapresiasi kreativitas teman seangkatan'],
                    ],
                    'Muatan Lokal Bahasa Sunda' => [
                        ['Ngaregepkeun', 'Peserta didik menyimak teks wacana bertema globalisasi dan cara melestarikan budaya lokal Jawa Barat.', 'menyimak teks artikel berbahasa Sunda tentang menjaga budaya daerah di era perkembangan teknologi'],
                        ['Nyarita', 'Peserta didik memandu acara sederhana (panata acara) atau mempresentasikan hasil karya budaya Sunda.', 'mempraktikkan peran pembawa acara sederhana atau berdiskusi tentang kesenian Sunda dengan santun'],
                        ['Maca jeung Nulis', 'Peserta didik menulis karangan reflektif mengenai pengalaman belajar di SD dalam Bahasa Sunda yang baik.', 'menulis karangan pengalaman pribadi selama di sekolah dasar menggunakan Bahasa Sunda baku dan sopan'],
                    ],
                ],
            ],
        ];

        $mapelSlug = [
            'Pendidikan Agama dan Budi Pekerti' => 'PAI',
            'Pendidikan Pancasila' => 'PP',
            'Bahasa Indonesia' => 'BIN',
            'Matematika' => 'MTK',
            'Ilmu Pengetahuan Alam dan Sosial (IPAS)' => 'IPAS',
            'Bahasa Inggris' => 'BIG',
            'Pendidikan Jasmani, Olahraga, dan Kesehatan' => 'PJOK',
            'Seni Budaya' => 'SBDP',
            'Muatan Lokal Bahasa Sunda' => 'BSUN',
        ];

        $rows = [];
        foreach ($spec as $baseKelas => $semesters) {
            $fase = ($baseKelas <= 2) ? 'Fase A' : (($baseKelas <= 4) ? 'Fase B' : 'Fase C');
            $kelas = (int)$baseKelas;
            $fCode = str_replace('Fase ', 'F', $fase);
            foreach ($semesters as $sem => $mapelItems) {
                foreach ($mapelItems as $mapelName => $entries) {
                    $abbr = $mapelSlug[$mapelName] ?? 'GEN';
                    $acuan = $abbr === 'PAI'
                        ? 'BKPDM No. 020 Tahun 2026'
                        : ($abbr === 'BSUN' ? 'Mulok Kurikulum Merdeka' : 'BSKAP No. 046/H/KR/2025');
                    foreach ($entries as $idx => $e) {
                        $num = str_pad((string)($idx + 1), 2, '0', STR_PAD_LEFT);
                        $kode = "{$fCode}-K{$kelas}-S{$sem}-{$abbr}-{$num}";
                        $rows[] = [
                            'kode_tp' => $kode,
                            'fase' => $fase,
                            'tingkat_kelas' => $kelas,
                            'semester' => $sem,
                            'nama_mapel' => $mapelName,
                            'elemen' => $e[0],
                            'capaian_pembelajaran' => $e[1],
                            'tujuan_pembelajaran' => $e[2],
                            'acuan_regulasi' => $acuan,
                        ];
                    }
                }
            }
        }

        foreach (bank_tp_grade2_2026_rows() as $r2) {
            $rows[] = $r2;
        }
        return $rows;
    }
}

if (!function_exists('bank_tp_grade2_2026_rows')) {
    /**
     * 72 butir TP Kelas 2 (Fase A, Semester 1 & 2, TA 2026/2027)
     * Mengacu Kepka BSKAP No. 046/H/KR/2025 dan Kepka BKPDM No. 020 Tahun 2026.
     */
    function bank_tp_grade2_2026_rows(): array
    {
        $cpMap = [
            "Al-Qur'an Hadis" => "Peserta didik mampu membaca huruf hijaiah bersambung, menghafal surah pendek pilihan Al-Qur'an, serta memahami pesan hadis tentang kebersihan.",
            'Akidah' => 'Peserta didik mengenal asmaulhusna pilihan serta meyakini keberadaan Allah Swt. dan malaikat beserta tugasnya melalui perilaku terpuji.',
            'Akhlak' => 'Peserta didik membiasakan perilaku jujur, disiplin, bertutur kata santun, dan memuji Allah Swt. dalam kegiatan sehari-hari.',
            'Fikih' => 'Peserta didik memahami tata cara bersuci, pelaksanaan salat fardu dasar, serta melafalkan zikir dan doa sesudah salat.',
            'Sejarah Peradaban Islam' => 'Peserta didik menceritakan keteladanan dan sikap terpuji para nabi dan rasul yang dapat diterapkan dalam keseharian.',
            'Pancasila' => 'Peserta didik mengenal bendera, lagu kebangsaan, hubungan simbol dengan sila Pancasila, dan penerapan nilainya dalam keluarga.',
            'UUD NRI Tahun 1945' => 'Peserta didik mengenal aturan di lingkungan keluarga serta mempraktikkan perilaku menaati kesepakatan bersama dengan tanggung jawab.',
            'Bhinneka Tunggal Ika' => 'Peserta didik memahami arti sederhana semboyan Bhinneka Tunggal Ika dan menghargai keragaman identitas teman.',
            'NKRI' => 'Peserta didik mengidentifikasi ciri lingkungan tempat tinggal dan sekolah sebagai bagian NKRI serta bekerja sama menjaga lingkungan.',
            'Menyimak' => 'Peserta didik memahami informasi pokok, pesan, dan urutan peristiwa dari percakapan maupun cerita yang didengarkan.',
            'Membaca dan Memirsa' => 'Peserta didik membaca teks pendek dengan lancar dan mengidentifikasi informasi penting dari bacaan atau tayangan sederhana.',
            'Berbicara dan Mempresentasikan' => 'Peserta didik mengajukan serta menjawab pertanyaan secara santun dan menceritakan kembali isi bacaan menggunakan kata-kata sendiri.',
            'Menulis' => 'Peserta didik menulis kalimat dan teks pendek yang berkaitan menggunakan huruf kapital dan tanda baca yang tepat.',
            'Bilangan' => 'Peserta didik memahami bilangan cacah sampai 100, penjumlahan dan pengurangan sampai 20, serta konsep pecahan setengah dan seperempat.',
            'Aljabar' => 'Peserta didik menemukan pola gambar maupun pola sederhana dan melanjutkannya sesuai aturan yang diamati.',
            'Geometri' => 'Peserta didik mengidentifikasi ciri berbagai bangun datar dan bangun ruang di lingkungan sehari-hari.',
            'Pengukuran' => 'Peserta didik membandingkan dan mengukur panjang serta berat benda menggunakan satuan tidak baku.',
            'Analisis Data dan Peluang' => 'Peserta didik menyajikan dan membaca data sederhana menggunakan piktogram atau turus paling banyak empat kategori.',
            'Terampil Bergerak' => 'Peserta didik mempraktikkan variasi gerak berpindah tempat, di tempat, manipulasi alat, senam lantai dasar, dan gerak berirama.',
            'Belajar melalui Gerak' => 'Peserta didik memahami aturan permainan sederhana dan menunjukkan sikap menghargai teman saat bermain bersama.',
            'Bergaya Hidup Aktif' => 'Peserta didik memahami manfaat aktivitas fisik bagi kebugaran tubuh melalui pengalaman bergerak.',
            'Memilih Hidup yang Menyehatkan' => 'Peserta didik mengidentifikasi makanan bergizi, kebiasaan hidup sehat, dan cara menjaga keselamatan saat berolahraga.',
            'Seni Rupa' => 'Peserta didik mengenali unsur garis, warna, dan bentuk serta berkarya rupa dua dimensi dan tiga dimensi dengan saling menghargai.',
            'Seni Musik' => 'Peserta didik mengenali pola irama, tinggi rendah nada, alat musik sederhana, serta menampilkan iringan ritmis bersama penuh percaya diri.',
            'Seni Tari' => 'Peserta didik mengamati dan mempraktikkan variasi gerak tari dengan ruang, tempo, koordinasi, serta menampilkan tari kelompok secara aktif.',
            'Seni Teater' => 'Peserta didik mengenali karakter tokoh, alur cerita, penggunaan properti sekitar, dan menampilkan adegan bermain peran bersama kelompok.',
        ];

        $defs = [
            // 1. Pendidikan Agama Islam dan Budi Pekerti (8 butir - BKPDM No. 020 Tahun 2026)
            ['2-PAI-01', 1, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Membaca huruf hijaiah bersambung dan menghafal surah pendek pilihan secara lancar', 'BKPDM No. 020 Tahun 2026'],
            ['2-PAI-02', 1, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Menyampaikan isi sederhana hadis tentang kebersihan dan menerapkannya di sekolah', 'BKPDM No. 020 Tahun 2026'],
            ['2-PAI-03', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menjelaskan makna beberapa asmaulhusna dan menyebutkan malaikat beserta tugasnya', 'BKPDM No. 020 Tahun 2026'],
            ['2-PAI-04', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akhlak', 'Membiasakan sikap jujur, disiplin, dan memuji Allah Swt. dalam kegiatan sehari-hari', 'BKPDM No. 020 Tahun 2026'],
            ['2-PAI-05', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Mempraktikkan urutan bersuci dan tata cara salat fardu sesuai tuntunan dasar', 'BKPDM No. 020 Tahun 2026'],
            ['2-PAI-06', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Melafalkan zikir dan doa sesudah salat serta menjelaskan kegunaannya', 'BKPDM No. 020 Tahun 2026'],
            ['2-PAI-07', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Sejarah Peradaban Islam', 'Menceritakan sikap terpuji beberapa nabi dan rasul yang dapat diteladani', 'BKPDM No. 020 Tahun 2026'],
            ['2-PAI-08', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menjelaskan iman kepada Allah Swt. dan malaikat melalui contoh perilaku baik', 'BKPDM No. 020 Tahun 2026'],

            // 2. Pendidikan Pancasila (8 butir - BSKAP No. 046/H/KR/2025)
            ['2-PP-01', 1, 'Pendidikan Pancasila', 'Pancasila', 'Menjelaskan hubungan simbol dengan sila-sila Pancasila melalui contoh sederhana', 'BSKAP No. 046/H/KR/2025'],
            ['2-PP-02', 1, 'Pendidikan Pancasila', 'Pancasila', 'Memberi contoh penerapan nilai Pancasila dalam kegiatan keluarga', 'BSKAP No. 046/H/KR/2025'],
            ['2-PP-03', 1, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Menceritakan aturan di rumah dan manfaatnya bagi seluruh anggota keluarga', 'BSKAP No. 046/H/KR/2025'],
            ['2-PP-04', 1, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Menjelaskan arti sederhana semboyan Bhinneka Tunggal Ika', 'BSKAP No. 046/H/KR/2025'],
            ['2-PP-05', 2, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Mempraktikkan perilaku menaati kesepakatan keluarga dengan penuh tanggung jawab', 'BSKAP No. 046/H/KR/2025'],
            ['2-PP-06', 2, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Menghargai identitas teman yang berbeda bahasa, agama, atau kebiasaan', 'BSKAP No. 046/H/KR/2025'],
            ['2-PP-07', 2, 'Pendidikan Pancasila', 'NKRI', 'Mengidentifikasi ciri lingkungan tempat tinggal dan sekolah sebagai bagian Indonesia', 'BSKAP No. 046/H/KR/2025'],
            ['2-PP-08', 2, 'Pendidikan Pancasila', 'NKRI', 'Mempraktikkan kerja sama menjaga lingkungan dalam kelompok yang beragam', 'BSKAP No. 046/H/KR/2025'],

            // 3. Bahasa Indonesia (8 butir - BSKAP No. 046/H/KR/2025)
            ['2-BIN-01', 1, 'Bahasa Indonesia', 'Menyimak', 'Menyebutkan informasi penting dari percakapan dan cerita yang didengar', 'BSKAP No. 046/H/KR/2025'],
            ['2-BIN-02', 1, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Membaca teks pendek tentang keluarga dan kesehatan dengan lancar', 'BSKAP No. 046/H/KR/2025'],
            ['2-BIN-03', 1, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Mengajukan dan menjawab pertanyaan secara santun sesuai isi pembicaraan', 'BSKAP No. 046/H/KR/2025'],
            ['2-BIN-04', 1, 'Bahasa Indonesia', 'Menulis', 'Menulis kalimat sederhana dengan penggunaan huruf kapital dan tanda titik yang tepat', 'BSKAP No. 046/H/KR/2025'],
            ['2-BIN-05', 2, 'Bahasa Indonesia', 'Menyimak', 'Menjelaskan pesan dan urutan peristiwa dari cerita yang didengarkan', 'BSKAP No. 046/H/KR/2025'],
            ['2-BIN-06', 2, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Mengidentifikasi informasi penting dalam teks atau tayangan sederhana', 'BSKAP No. 046/H/KR/2025'],
            ['2-BIN-07', 2, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Menceritakan kembali isi bacaan menggunakan kata-kata sendiri', 'BSKAP No. 046/H/KR/2025'],
            ['2-BIN-08', 2, 'Bahasa Indonesia', 'Menulis', 'Menulis teks pendek tentang pengalaman dan lingkungan dengan kalimat yang saling berkaitan', 'BSKAP No. 046/H/KR/2025'],

            // 4. Matematika (8 butir - BSKAP No. 046/H/KR/2025)
            ['2-MTK-01', 1, 'Matematika', 'Bilangan', 'Membaca, menulis, dan menentukan nilai tempat bilangan cacah sampai 100', 'BSKAP No. 046/H/KR/2025'],
            ['2-MTK-02', 1, 'Matematika', 'Bilangan', 'Membandingkan, mengurutkan, serta menyusun dan mengurai bilangan sampai 100', 'BSKAP No. 046/H/KR/2025'],
            ['2-MTK-03', 1, 'Matematika', 'Aljabar', 'Menemukan pola gambar dan melanjutkannya sesuai aturan yang diamati', 'BSKAP No. 046/H/KR/2025'],
            ['2-MTK-04', 1, 'Matematika', 'Geometri', 'Mengidentifikasi ciri bangun datar dan bangun ruang dalam kehidupan sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            ['2-MTK-05', 2, 'Matematika', 'Bilangan', 'Menyelesaikan penjumlahan dan pengurangan sampai 20 dalam masalah kontekstual', 'BSKAP No. 046/H/KR/2025'],
            ['2-MTK-06', 2, 'Matematika', 'Bilangan', 'Menunjukkan pecahan setengah dan seperempat melalui pembagian benda sama besar', 'BSKAP No. 046/H/KR/2025'],
            ['2-MTK-07', 2, 'Matematika', 'Pengukuran', 'Mengukur panjang dan berat benda menggunakan satuan tidak baku', 'BSKAP No. 046/H/KR/2025'],
            ['2-MTK-08', 2, 'Matematika', 'Analisis Data dan Peluang', 'Membuat serta membaca piktogram atau turus paling banyak empat kategori', 'BSKAP No. 046/H/KR/2025'],

            // 5. PJOK (8 butir - BSKAP No. 046/H/KR/2025)
            ['2-PJOK-01', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mengombinasikan gerak berpindah tempat dan gerak di tempat dalam permainan sederhana', 'BSKAP No. 046/H/KR/2025'],
            ['2-PJOK-02', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan gerak menggunakan bola atau alat sederhana secara terarah', 'BSKAP No. 046/H/KR/2025'],
            ['2-PJOK-03', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Mematuhi aturan permainan dan menunjukkan sikap menghargai teman', 'BSKAP No. 046/H/KR/2025'],
            ['2-PJOK-04', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Bergaya Hidup Aktif', 'Menjelaskan manfaat aktivitas fisik bagi tubuh melalui pengalaman bergerak', 'BSKAP No. 046/H/KR/2025'],
            ['2-PJOK-05', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan rangkaian gerak senam lantai dasar dengan aman', 'BSKAP No. 046/H/KR/2025'],
            ['2-PJOK-06', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mengikuti pola gerak berirama sesuai ketukan atau musik', 'BSKAP No. 046/H/KR/2025'],
            ['2-PJOK-07', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Mengidentifikasi contoh makanan bergizi dan kebiasaan hidup sehat', 'BSKAP No. 046/H/KR/2025'],
            ['2-PJOK-08', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Menjelaskan cara menjaga keselamatan saat bermain dan berolahraga', 'BSKAP No. 046/H/KR/2025'],

            // 6a. Seni Budaya - Pilihan Seni Rupa (8 butir - BSKAP No. 046/H/KR/2025)
            ['2-SR-01', 1, 'Seni Budaya', 'Seni Rupa', 'Mengidentifikasi unsur garis, warna, dan bentuk pada karya seni di sekitar', 'BSKAP No. 046/H/KR/2025'],
            ['2-SR-02', 1, 'Seni Budaya', 'Seni Rupa', 'Mencoba beberapa teknik menggambar dan mewarnai', 'BSKAP No. 046/H/KR/2025'],
            ['2-SR-03', 1, 'Seni Budaya', 'Seni Rupa', 'Membuat karya dua dimensi bertema rumah, keluarga, atau lingkungan', 'BSKAP No. 046/H/KR/2025'],
            ['2-SR-04', 1, 'Seni Budaya', 'Seni Rupa', 'Menceritakan pilihan warna dan bentuk pada karya sendiri', 'BSKAP No. 046/H/KR/2025'],
            ['2-SR-05', 2, 'Seni Budaya', 'Seni Rupa', 'Mengamati bentuk benda sebagai inspirasi membuat karya seni', 'BSKAP No. 046/H/KR/2025'],
            ['2-SR-06', 2, 'Seni Budaya', 'Seni Rupa', 'Memilih alat dan bahan sesuai rencana karya sederhana', 'BSKAP No. 046/H/KR/2025'],
            ['2-SR-07', 2, 'Seni Budaya', 'Seni Rupa', 'Membuat karya tiga dimensi sederhana menggunakan bahan yang tersedia', 'BSKAP No. 046/H/KR/2025'],
            ['2-SR-08', 2, 'Seni Budaya', 'Seni Rupa', 'Menghargai karya sendiri dan teman melalui tanggapan positif', 'BSKAP No. 046/H/KR/2025'],

            // 6b. Seni Budaya - Pilihan Seni Musik (8 butir - BSKAP No. 046/H/KR/2025)
            ['2-SM-01', 1, 'Seni Budaya', 'Seni Musik', 'Mengenali pola irama dan perbedaan tinggi rendah nada pada lagu sederhana', 'BSKAP No. 046/H/KR/2025'],
            ['2-SM-02', 1, 'Seni Budaya', 'Seni Musik', 'Menirukan irama lagu menggunakan alat musik ritmis', 'BSKAP No. 046/H/KR/2025'],
            ['2-SM-03', 1, 'Seni Budaya', 'Seni Musik', 'Menyusun pola ketukan sederhana dengan variasi cepat dan lambat', 'BSKAP No. 046/H/KR/2025'],
            ['2-SM-04', 1, 'Seni Budaya', 'Seni Musik', 'Memberi tanggapan sederhana terhadap penampilan musik sendiri', 'BSKAP No. 046/H/KR/2025'],
            ['2-SM-05', 2, 'Seni Budaya', 'Seni Musik', 'Mengidentifikasi jenis alat musik dan sumber bunyinya', 'BSKAP No. 046/H/KR/2025'],
            ['2-SM-06', 2, 'Seni Budaya', 'Seni Musik', 'Mempraktikkan cara memainkan dan merawat alat musik sederhana', 'BSKAP No. 046/H/KR/2025'],
            ['2-SM-07', 2, 'Seni Budaya', 'Seni Musik', 'Menampilkan iringan ritmis untuk lagu anak atau lagu daerah', 'BSKAP No. 046/H/KR/2025'],
            ['2-SM-08', 2, 'Seni Budaya', 'Seni Musik', 'Menunjukkan sikap percaya diri dan gembira saat tampil bersama', 'BSKAP No. 046/H/KR/2025'],

            // 6c. Seni Budaya - Pilihan Seni Tari (8 butir - BSKAP No. 046/H/KR/2025)
            ['2-ST-01', 1, 'Seni Budaya', 'Seni Tari', 'Mengamati gerak tari sederhana dari lingkungan atau budaya setempat', 'BSKAP No. 046/H/KR/2025'],
            ['2-ST-02', 1, 'Seni Budaya', 'Seni Tari', 'Mempraktikkan variasi gerak tangan, kaki, dan kepala sesuai irama', 'BSKAP No. 046/H/KR/2025'],
            ['2-ST-03', 1, 'Seni Budaya', 'Seni Tari', 'Menyusun rangkaian gerak pendek dengan pola pengulangan', 'BSKAP No. 046/H/KR/2025'],
            ['2-ST-04', 1, 'Seni Budaya', 'Seni Tari', 'Menjelaskan gerak yang mudah dan sulit dilakukan', 'BSKAP No. 046/H/KR/2025'],
            ['2-ST-05', 2, 'Seni Budaya', 'Seni Tari', 'Mengidentifikasi penggunaan ruang dan tempo dalam tarian', 'BSKAP No. 046/H/KR/2025'],
            ['2-ST-06', 2, 'Seni Budaya', 'Seni Tari', 'Mempraktikkan gerak tari dengan koordinasi dan keseimbangan', 'BSKAP No. 046/H/KR/2025'],
            ['2-ST-07', 2, 'Seni Budaya', 'Seni Tari', 'Menampilkan tari sederhana secara berpasangan atau kelompok', 'BSKAP No. 046/H/KR/2025'],
            ['2-ST-08', 2, 'Seni Budaya', 'Seni Tari', 'Menghargai penampilan tari teman dan berpartisipasi aktif', 'BSKAP No. 046/H/KR/2025'],

            // 6d. Seni Budaya - Pilihan Seni Teater (8 butir - BSKAP No. 046/H/KR/2025)
            ['2-STE-01', 1, 'Seni Budaya', 'Seni Teater', 'Mengidentifikasi karakter tokoh melalui ekspresi dan gerak', 'BSKAP No. 046/H/KR/2025'],
            ['2-STE-02', 1, 'Seni Budaya', 'Seni Teater', 'Mempraktikkan intonasi dan gerak saat memerankan tokoh', 'BSKAP No. 046/H/KR/2025'],
            ['2-STE-03', 1, 'Seni Budaya', 'Seni Teater', 'Membuat dialog singkat berdasarkan pengalaman sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            ['2-STE-04', 1, 'Seni Budaya', 'Seni Teater', 'Menyebutkan bagian penampilan yang sudah baik dan perlu dilatih', 'BSKAP No. 046/H/KR/2025'],
            ['2-STE-05', 2, 'Seni Budaya', 'Seni Teater', 'Mengenali urutan awal, tengah, dan akhir cerita sederhana', 'BSKAP No. 046/H/KR/2025'],
            ['2-STE-06', 2, 'Seni Budaya', 'Seni Teater', 'Menggunakan benda sekitar sebagai properti bermain peran', 'BSKAP No. 046/H/KR/2025'],
            ['2-STE-07', 2, 'Seni Budaya', 'Seni Teater', 'Menampilkan adegan pendek bersama kelompok kecil', 'BSKAP No. 046/H/KR/2025'],
            ['2-STE-08', 2, 'Seni Budaya', 'Seni Teater', 'Menunjukkan sikap saling mendukung saat bermain teater', 'BSKAP No. 046/H/KR/2025'],
        ];

        $out = [];
        foreach ($defs as $d) {
            $out[] = [
                'kode_tp' => $d[0],
                'fase' => 'Fase A',
                'tingkat_kelas' => 2,
                'semester' => (int)$d[1],
                'nama_mapel' => $d[2],
                'elemen' => $d[3],
                'capaian_pembelajaran' => $cpMap[$d[3]] ?? '',
                'tujuan_pembelajaran' => $d[4],
                'acuan_regulasi' => $d[5],
            ];
        }
        return $out;
    }
}

if (!function_exists('seedDefaultCpTp')) {
    /**
     * Auto-seeder idempoten untuk menanam CP & TP Kurikulum Merdeka SD ke tabel bank_tp.
     *
     * @param mysqli $conn       Koneksi MySQL aktif
     * @param bool   $forceReset True untuk memulihkan/memperbarui data bawaan tanpa menghapus TP kustom
     */
    function seedDefaultCpTp(mysqli $conn, bool $forceReset = false): int
    {
        bank_tp_ensure_schema($conn);
        $dataset = bank_tp_default_dataset();
        $totalBuiltIn = count($dataset);

        if (!$forceReset) {
            try {
                $qc = @mysqli_query(
                    $conn,
                    "SELECT
                        COUNT(*) AS total_cnt,
                        SUM(CASE WHEN kode_tp IN ('2-PAI-01','2-PP-01','2-BIN-01','2-MTK-01','2-PJOK-01','2-SR-01','2-SM-01','2-ST-01','2-STE-08') AND acuan_regulasi <> '' THEN 1 ELSE 0 END) AS k2_new_cnt,
                        SUM(CASE WHEN tingkat_kelas = 2 AND kode_tp LIKE 'FA-K2-%' AND kode_tp NOT LIKE '%-BSUN-%' THEN 1 ELSE 0 END) AS k2_old_cnt,
                        SUM(CASE WHEN acuan_regulasi = '' OR acuan_regulasi IS NULL THEN 1 ELSE 0 END) AS missing_acuan
                     FROM bank_tp WHERE is_custom = 0"
                );
                if ($qc && ($rc = mysqli_fetch_assoc($qc))) {
                    $totalCnt = (int)($rc['total_cnt'] ?? 0);
                    $k2NewCnt = (int)($rc['k2_new_cnt'] ?? 0);
                    $k2OldCnt = (int)($rc['k2_old_cnt'] ?? 0);
                    $missingAcuan = (int)($rc['missing_acuan'] ?? 0);
                    if ($totalCnt >= $totalBuiltIn && $k2NewCnt === 9 && $k2OldCnt === 0 && $missingAcuan === 0) {
                        return 0;
                    }
                }
            } catch (Throwable $e) {
                error_log('[seedDefaultCpTp precheck] ' . $e->getMessage());
                return 0;
            }
        }

        $sql = "INSERT INTO bank_tp
                (school_id, kode_tp, fase, tingkat_kelas, semester, nama_mapel, elemen, capaian_pembelajaran, tujuan_pembelajaran, acuan_regulasi, is_custom, status)
               VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'Aktif')
               ON DUPLICATE KEY UPDATE
                school_id = NULL,
                fase = VALUES(fase),
                tingkat_kelas = VALUES(tingkat_kelas),
                semester = VALUES(semester),
                nama_mapel = VALUES(nama_mapel),
                elemen = VALUES(elemen),
                capaian_pembelajaran = VALUES(capaian_pembelajaran),
                tujuan_pembelajaran = VALUES(tujuan_pembelajaran),
                acuan_regulasi = VALUES(acuan_regulasi),
                is_custom = 0,
                status = 'Aktif'";

        $affected = 0;
        try {
            @mysqli_begin_transaction($conn);
            /* Hapus butir bawaan Kelas 2 lama (non-BSUN) bila migrasi ke kode resmi 2-*-01..08 */
            @mysqli_query($conn, "DELETE FROM bank_tp WHERE is_custom = 0 AND tingkat_kelas = 2 AND kode_tp LIKE 'FA-K2-%' AND kode_tp NOT LIKE '%-BSUN-%'");

            $stmt = @mysqli_prepare($conn, $sql);
            if ($stmt) {
                foreach ($dataset as $row) {
                    $acuan = (string)($row['acuan_regulasi'] ?? '');
                    mysqli_stmt_bind_param(
                        $stmt,
                        'ssiisssss',
                        $row['kode_tp'],
                        $row['fase'],
                        $row['tingkat_kelas'],
                        $row['semester'],
                        $row['nama_mapel'],
                        $row['elemen'],
                        $row['capaian_pembelajaran'],
                        $row['tujuan_pembelajaran'],
                        $acuan
                    );
                    if (@mysqli_stmt_execute($stmt)) {
                        $affected += max(0, (int)mysqli_stmt_affected_rows($stmt));
                    }
                }
                mysqli_stmt_close($stmt);
            }
            @mysqli_commit($conn);
        } catch (Throwable $e) {
            @mysqli_rollback($conn);
            error_log('[seedDefaultCpTp] ' . $e->getMessage());
        }

        return $affected;
    }
}

if (!function_exists('bank_tp_canonical_mapel')) {
    /**
     * Memetakan nama mapel SICIBU (termasuk nama lama seperti PPKN/Penjaskes/B. Daerah)
     * agar sinkron fleksibel dengan nama mapel di tabel bank_tp.
     */
    function bank_tp_canonical_mapel(string $namaMapel): string
    {
        $low = strtolower(trim($namaMapel));
        if ($low === '') {
            return '';
        }
        if (strpos($low, 'agama') !== false || $low === 'pai' || strpos($low, 'budi pekerti') !== false) {
            return 'Pendidikan Agama dan Budi Pekerti';
        }
        if (strpos($low, 'pancasila') !== false || strpos($low, 'ppkn') !== false || strpos($low, 'pkn') !== false) {
            return 'Pendidikan Pancasila';
        }
        if (strpos($low, 'indonesia') !== false || strpos($low, 'b. indo') !== false) {
            return 'Bahasa Indonesia';
        }
        if (strpos($low, 'matematika') !== false || $low === 'mtk') {
            return 'Matematika';
        }
        if (strpos($low, 'ipas') !== false || $low === 'ipa' || $low === 'ips' || strpos($low, 'ilmu pengetahuan') !== false) {
            return 'Ilmu Pengetahuan Alam dan Sosial (IPAS)';
        }
        if (strpos($low, 'inggris') !== false || strpos($low, 'b. ing') !== false) {
            return 'Bahasa Inggris';
        }
        if (strpos($low, 'pjok') !== false || strpos($low, 'penjas') !== false || strpos($low, 'jasmani') !== false || strpos($low, 'olahraga') !== false) {
            return 'Pendidikan Jasmani, Olahraga, dan Kesehatan';
        }
        if (strpos($low, 'seni') !== false || strpos($low, 'sbdp') !== false || strpos($low, 'budaya') !== false) {
            return 'Seni Budaya';
        }
        if (strpos($low, 'sunda') !== false || strpos($low, 'daerah') !== false || strpos($low, 'muatan lokal') !== false || strpos($low, 'mulok') !== false) {
            return 'Muatan Lokal Bahasa Sunda';
        }
        return trim($namaMapel);
    }
}

if (!function_exists('bank_tp_for_context')) {
    /**
     * Mengambil daftar CP & TP aktif dari bank_tp sesuai kelas, semester, dan mapel (pencocokan fleksibel LIKE + kanonik).
     */
    function bank_tp_for_context(mysqli $conn, int $tingkat, int $semester, string $namaMapel, ?int $schoolId = null, string $elemenFilter = ''): array
    {
        bank_tp_ensure_schema($conn);
        if ($tingkat < 1 || $tingkat > 6 || !in_array($semester, [1, 2], true) || trim($namaMapel) === '') {
            return [];
        }
        $sid = $schoolId !== null ? $schoolId : (function_exists('current_school_id') ? current_school_id() : 1);

        $canonical = bank_tp_canonical_mapel($namaMapel);
        $rawClean  = trim($namaMapel);
        $likeCanon = '%' . $canonical . '%';
        $likeRaw   = '%' . $rawClean . '%';
        $likeExtra = ($canonical === 'Pendidikan Agama dan Budi Pekerti') ? 'Pendidikan Agama%' : $likeCanon;

        $lowRaw = strtolower($rawClean);
        if ($elemenFilter === '' && $canonical === 'Seni Budaya') {
            foreach (['Seni Rupa', 'Seni Musik', 'Seni Tari', 'Seni Teater'] as $br) {
                if (strpos($lowRaw, strtolower($br)) !== false) {
                    $elemenFilter = $br;
                    break;
                }
            }
        }

        $rows = [];
        $sql = "SELECT id, school_id, kode_tp, fase, tingkat_kelas, semester, nama_mapel, elemen, capaian_pembelajaran, tujuan_pembelajaran, acuan_regulasi, is_custom
                FROM bank_tp
                WHERE status = 'Aktif'
                  AND (school_id IS NULL OR school_id = ?)
                  AND tingkat_kelas = ?
                  AND semester = ?
                  AND (nama_mapel = ? OR nama_mapel = ? OR nama_mapel LIKE ? OR nama_mapel LIKE ? OR nama_mapel LIKE ?)";
        $types = 'iiisssss';
        $params = [$sid, $tingkat, $semester, $canonical, $rawClean, $likeCanon, $likeRaw, $likeExtra];

        if ($elemenFilter !== '') {
            $sql .= " AND elemen LIKE ?";
            $types .= 's';
            $params[] = '%' . $elemenFilter . '%';
        }
        $sql .= " ORDER BY is_custom ASC, id ASC, kode_tp ASC";

        try {
            $stmt = @mysqli_prepare($conn, $sql);
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, $types, ...$params);
                mysqli_stmt_execute($stmt);
                $res = mysqli_stmt_get_result($stmt);
                if ($res) {
                    while ($r = mysqli_fetch_assoc($res)) {
                        $rows[] = $r;
                    }
                }
                mysqli_stmt_close($stmt);
            }
        } catch (Throwable $e) {
            error_log('[bank_tp_for_context] ' . $e->getMessage());
        }
        return $rows;
    }
}
