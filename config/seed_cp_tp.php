<?php
/**
 * Built-in Master Data & Auto-Seeder Capaian Pembelajaran (CP) & Tujuan Pembelajaran (TP)
 * Kurikulum Merdeka Jenjang SD (Kelas 1–6, Semester 1 & 2, TA 2026/2027) untuk SICIBU SDN Ciburayut 01.
 * Mengacu:
 * - Keputusan Kepala BSKAP Nomor 046/H/KR/2025 (Pendidikan Pancasila, B. Indonesia, Matematika, IPAS, PJOK, Seni, B. Inggris, KKA)
 * - Keputusan Kepala BKPDM Nomor 020 Tahun 2026 (Pendidikan Agama Islam dan Budi Pekerti)
 * - Muatan Lokal Bahasa Sunda SD Jawa Barat (pelengkap sekolah)
 */

if (!function_exists('bank_tp_ensure_schema')) {
    function bank_tp_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        $sig = 'tp_v2_' . (int)@filemtime(__FILE__) . '_' . (int)@filesize(__FILE__);
        if (function_exists('app_schema_needs_migration') && !app_schema_needs_migration($conn, 'bank_tp_schema', $sig)) {
            return;
        }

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
            if (function_exists('app_schema_meta_set')) {
                app_schema_meta_set($conn, 'bank_tp_schema', $sig);
            }
        } catch (Throwable $e) {
            error_log('[bank_tp_ensure_schema] ' . $e->getMessage());
        }
    }
}

if (!function_exists('bank_tp_cp_lookup')) {
    /**
     * Ringkasan Capaian Pembelajaran (CP) resmi per Fase (A/B/C) & Elemen CP.
     */
    function bank_tp_cp_lookup(string $fase, string $elemen): string
    {
        static $map = null;
        if ($map === null) {
            $map = [
                'Fase A' => [
                    "Al-Qur'an Hadis" => "Peserta didik mengenal huruf hijaiah bersambung dan harakatnya, membaca dan menghafal surah pendek pilihan, serta memahami pesan hadis tentang kebersihan.",
                    'Akidah' => 'Peserta didik mengenal enam rukun iman, beberapa asmaulhusna, serta meyakini keberadaan Allah Swt. dan malaikat melalui perilaku terpuji.',
                    'Akhlak' => 'Peserta didik membiasakan kalimat pujian kepada Allah Swt., jujur, disiplin, menjaga kebersihan, serta hormat kepada orang tua dan guru.',
                    'Fikih' => 'Peserta didik mengenal dua kalimat syahadat, lima rukun Islam, urutan bersuci, tata cara salat fardu dasar, serta zikir dan doa sesudah salat.',
                    'Sejarah Peradaban Islam' => 'Peserta didik mengenal dan menceritakan kembali keteladanan serta sikap terpuji para nabi dan rasul.',
                    'Pancasila' => 'Peserta didik mengenal bendera negara, lagu kebangsaan, simbol serta sila-sila Pancasila dan menerapkan nilainya di lingkungan keluarga.',
                    'UUD NRI Tahun 1945' => 'Peserta didik mengenal aturan di lingkungan keluarga serta mempraktikkan perilaku menaati kesepakatan bersama secara bertanggung jawab.',
                    'Bhinneka Tunggal Ika' => 'Peserta didik mengenal identitas diri dan teman, memahami arti sederhana Bhinneka Tunggal Ika, serta menghargai perbedaan.',
                    'NKRI' => 'Peserta didik mengenali ciri lingkungan rumah dan sekolah sebagai bagian wilayah Indonesia dan bekerja sama menjaganya.',
                    'Menyimak' => 'Peserta didik menyimak percakapan serta cerita pendek dan memahami informasi, pesan, maupun urutan peristiwa secara lisan.',
                    'Membaca dan Memirsa' => 'Peserta didik mengenali bunyi huruf, membaca kata dan teks pendek dengan lancar, serta memahami informasi dari bacaan atau gambar.',
                    'Berbicara dan Mempresentasikan' => 'Peserta didik memperkenalkan diri, mengajukan dan menjawab pertanyaan secara santun, serta menceritakan kembali pengalaman dan isi bacaan.',
                    'Menulis' => 'Peserta didik menulis huruf, kata, kalimat, dan teks pendek berkaitan dengan penggunaan huruf kapital dan tanda baca yang tepat.',
                    'Bilangan' => 'Peserta didik memahami bilangan cacah sampai 100, nilai tempat, penyusunan bilangan, penjumlahan dan pengurangan sampai 20, serta pecahan setengah dan seperempat.',
                    'Aljabar' => 'Peserta didik mengenali, menemukan, dan melanjutkan pola gambar/warna/bunyi serta memahami makna simbol sama dengan.',
                    'Geometri' => 'Peserta didik mengenali ciri segitiga, segiempat, lingkaran, bangun ruang sederhana, serta posisi benda di sekitar.',
                    'Pengukuran' => 'Peserta didik membandingkan dan mengukur panjang, berat, dan durasi kegiatan menggunakan satuan tidak baku.',
                    'Analisis Data dan Peluang' => 'Peserta didik mengelompokkan data benda dan menyajikan atau membaca banyaknya melalui turus maupun piktogram paling banyak empat kategori.',
                    'Terampil Bergerak' => 'Peserta didik mempraktikkan gerak berpindah tempat, gerak di tempat, keseimbangan, manipulasi bola/alat, gerak berirama, dan senam lantai dasar secara aman.',
                    'Belajar melalui Gerak' => 'Peserta didik mengikuti aturan permainan sederhana, menunjukkan sikap sportif, dan menghargai teman saat bermain.',
                    'Bergaya Hidup Aktif' => 'Peserta didik berpartisipasi aktif dalam aktivitas fisik yang menyenangkan dan memahami manfaatnya bagi kebugaran tubuh.',
                    'Memilih Hidup yang Menyehatkan' => 'Peserta didik mengenali makanan bergizi seimbang, kebersihan diri, situasi berbahaya, dan cara menjaga keselamatan saat bermain dan berolahraga.',
                    'Seni Rupa · Mengalami' => 'Peserta didik mengenali unsur titik, garis, warna, dan bentuk pada benda serta karya seni rupa di lingkungan sekitar.',
                    'Seni Rupa · Berpikir dan Bekerja Artistik' => 'Peserta didik mencoba alat dan bahan menggambar, mewarnai, serta menentukan media sesuai rencana karya sederhana secara aman.',
                    'Seni Rupa · Menciptakan' => 'Peserta didik menciptakan karya seni rupa dua dimensi maupun tiga dimensi sederhana bertema diri, keluarga, atau lingkungan.',
                    'Seni Rupa · Merefleksikan' => 'Peserta didik menyebutkan bagian karya yang disukai dan menceritakan pilihan warna maupun bentuk pada karya sendiri.',
                    'Seni Rupa · Berdampak' => 'Peserta didik menunjukkan rasa senang, percaya diri, dan saling menghargai karya seni sendiri maupun teman.',
                    'Seni Musik · Mengalami' => 'Peserta didik mengenali perbedaan bunyi tinggi-rendah, pola irama, serta jenis alat musik sederhana di sekitar.',
                    'Seni Musik · Berpikir dan Bekerja Artistik' => 'Peserta didik menirukan nada atau pola irama lagu anak dan mempraktikkan cara memainkan serta merawat alat musik sederhana.',
                    'Seni Musik · Menciptakan' => 'Peserta didik menyusun pola ketukan dan menampilkan iringan ritmis sederhana untuk lagu anak atau lagu daerah.',
                    'Seni Musik · Merefleksikan' => 'Peserta didik menceritakan pengalaman bermusik dan memberi tanggapan sederhana terhadap penampilan musik sendiri.',
                    'Seni Musik · Berdampak' => 'Peserta didik menunjukkan rasa senang, percaya diri, dan sikap menghargai teman saat bermusik bersama.',
                    'Seni Tari · Mengalami' => 'Peserta didik mengenali gerak anggota tubuh, arah gerak, ruang, tempo cepat-lambat, dan gerak tari dari lingkungan sekitar.',
                    'Seni Tari · Berpikir dan Bekerja Artistik' => 'Peserta didik menirukan serta mempraktikkan variasi gerak tangan, kaki, kepala, koordinasi, dan keseimbangan sesuai irama.',
                    'Seni Tari · Menciptakan' => 'Peserta didik merangkai dan menampilkan tari sederhana dengan pola pengulangan secara mandiri, berpasangan, atau berkelompok.',
                    'Seni Tari · Merefleksikan' => 'Peserta didik menceritakan pengalaman setelah tampil serta menjelaskan bagian gerak yang mudah dan sulit dilakukan.',
                    'Seni Tari · Berdampak' => 'Peserta didik menunjukkan keberanian, rasa senang, dan penghargaan terhadap penampilan tari teman.',
                    'Seni Teater · Mengalami' => 'Peserta didik mengenali ekspresi wajah, gerak tubuh, karakter tokoh, dan urutan cerita awal, tengah, serta akhir.',
                    'Seni Teater · Berpikir dan Bekerja Artistik' => 'Peserta didik menirukan suara, intonasi, gerak tokoh, serta memanfaatkan benda sekitar sebagai properti bermain peran.',
                    'Seni Teater · Menciptakan' => 'Peserta didik menyusun dialog singkat dan memerankan adegan teater sederhana bersama teman atau kelompok kecil.',
                    'Seni Teater · Merefleksikan' => 'Peserta didik menceritakan pengalaman bermain peran dan menyebutkan bagian penampilan yang sudah baik maupun perlu dilatih.',
                    'Seni Teater · Berdampak' => 'Peserta didik menunjukkan rasa percaya diri dan sikap saling mendukung teman dalam permainan teater.',
                    'Ngaregepkeun' => 'Peserta didik memahami kosakata sapaan, kakawihan barudak, paguneman, dan cerita pendek dalam Bahasa Sunda.',
                    'Nyarita' => 'Peserta didik melafalkan perkenalan, kalimat sopan, dan percakapan pendek bertema keluarga serta sekolah dalam Bahasa Sunda.',
                    'Maca jeung Nulis' => 'Peserta didik membaca dan menulis kosakata serta kalimat berita sederhana dalam Bahasa Sunda dengan rapi.',
                ],
                'Fase B' => [
                    "Al-Qur'an Hadis" => 'Peserta didik membaca dan menulis huruf hijaiah bersambung, menghafal dan menjelaskan isi surah pendek pilihan, serta memahami pesan hadis tentang salat dan hubungan baik.',
                    'Akidah' => 'Peserta didik memahami sifat-sifat Allah Swt., asmaulhusna, serta beriman kepada kitab-kitab dan rasul-rasul Allah Swt. melalui contoh konkret.',
                    'Akhlak' => 'Peserta didik membiasakan sikap berbaik sangka kepada Allah Swt. dan berakhlak santun serta berbakti kepada orang tua, keluarga, dan guru.',
                    'Fikih' => 'Peserta didik memahami ketentuan serta mempraktikkan azan, ikamah, salat Jumat, salat sunah pilihan, dan memahami tanda balig beserta tanggung jawab ibadahnya.',
                    'Sejarah Peradaban Islam' => 'Peserta didik menceritakan kisah kehidupan dan perjuangan Nabi Muhammad saw. pada masa sebelum kenabian dan periode Makkah.',
                    'Pancasila' => 'Peserta didik mengidentifikasi makna dan penerapan sila Pancasila, meneladani perumus Pancasila, serta menggunakan bahasa Indonesia sebagai bahasa persatuan.',
                    'UUD NRI Tahun 1945' => 'Peserta didik memahami dan melaksanakan aturan sekolah, manfaat menaatinya, serta membedakan hak dan kewajiban di rumah dan sekolah.',
                    'Bhinneka Tunggal Ika' => 'Peserta didik mengidentifikasi, membandingkan, dan menghargai keragaman budaya, suku, bahasa, agama, dan kebiasaan sekitar.',
                    'NKRI' => 'Peserta didik mengenali wilayah RT, RW, desa/kelurahan, kecamatan sebagai kesatuan Indonesia dan mempraktikkan gotong royong menjaga persatuan.',
                    'Menyimak' => 'Peserta didik menentukan dan menyimpulkan ide pokok, tokoh, peristiwa, informasi rinci, serta pesan cerita yang didengarkan.',
                    'Membaca dan Memirsa' => 'Peserta didik membaca kata baru, memahami ide pokok, gagasan utama/pendukung, serta menafsirkan pesan teks sastra dan nonsastra.',
                    'Berbicara dan Mempresentasikan' => 'Peserta didik menyampaikan pendapat, berdiskusi, dan mempresentasikan atau menceritakan kembali isi bacaan secara runtut, santun, dan ekspresif.',
                    'Menulis' => 'Peserta didik menulis paragraf dan teks deskripsi, narasi, informasi, atau prosedur sederhana dengan ejaan, struktur, dan kosakata yang tepat.',
                    'Bilangan' => 'Peserta didik memahami bilangan cacah sampai 10.000, operasi hitung termasuk perkalian-pembagian, faktor-kelipatan, pecahan senilai, desimal, dan persen.',
                    'Aljabar' => 'Peserta didik menentukan bilangan yang belum diketahui serta mengembangkan pola bilangan membesar dan mengecil.',
                    'Pengukuran' => 'Peserta didik mengukur dan mengonversi satuan panjang dan berat (cm, m, g, kg) serta mengestimasi luas maupun volume sederhana.',
                    'Geometri' => 'Peserta didik mengidentifikasi ciri bangun datar (segitiga, segiempat, segi banyak) serta menyusun dan mengurainya.',
                    'Analisis Data dan Peluang' => 'Peserta didik menyajikan, membaca, dan menginterpretasikan data dalam bentuk tabel, piktogram, diagram gambar, dan diagram batang.',
                    'Pemahaman IPAS + Proses' => 'Peserta didik menyelidiki pancaindra, siklus hidup, wujud zat, energi, gaya, pelestarian alam, bentang alam, peta daerah, sejarah lokal, dan peran ekonomi masyarakat secara ilmiah.',
                    'Terampil Bergerak' => 'Peserta didik mempraktikkan variasi dan kombinasi gerak lokomotor, nonlokomotor, manipulatif, gerak berirama, senam lantai, dan bela diri dasar dalam permainan.',
                    'Belajar melalui Gerak' => 'Peserta didik menerapkan strategi gerak, aturan permainan, sportivitas, dan kerja sama dalam permainan target maupun beregu.',
                    'Bergaya Hidup Aktif' => 'Peserta didik berpartisipasi aktif dalam aktivitas jasmani rutin dan menjelaskan manfaat serta faktor yang memotivasi bergerak.',
                    'Memilih Hidup yang Menyehatkan' => 'Peserta didik mengidentifikasi pola makan bergizi seimbang, risiko kurang gerak, serta mempraktikkan langkah dasar pertolongan pertama pada cedera ringan.',
                    'Seni Rupa · Mengalami' => 'Peserta didik mengidentifikasi unsur rupa, tekstur, prinsip pengulangan, keseimbangan, hubungan warna, dan desain pada karya seni rupa.',
                    'Seni Rupa · Berpikir dan Bekerja Artistik' => 'Peserta didik mengeksplorasi bahan, alat, dan teknik menggambar/kolase serta merencanakan pembuatan karya dua atau tiga dimensi.',
                    'Seni Rupa · Menciptakan' => 'Peserta didik menghasilkan karya seni rupa dua dan tiga dimensi yang terencana dengan susunan bentuk, warna, serta gagasan pribadi.',
                    'Seni Rupa · Merefleksikan' => 'Peserta didik menjelaskan kelebihan karya sendiri serta memberikan tanggapan santun dan masukan perbaikan karya teman.',
                    'Seni Rupa · Berdampak' => 'Peserta didik menyampaikan pesan, perasaan, atau harapan yang ingin ditunjukkan melalui karya seni rupanya.',
                    'Seni Musik · Mengalami' => 'Peserta didik mengidentifikasi pola irama, nada, melodi, dan karakter sumber bunyi alat musik daerah maupun lagu anak.',
                    'Seni Musik · Berpikir dan Bekerja Artistik' => 'Peserta didik menirukan pola irama, memainkan ritmis/melodis dengan teknik tepat, dan merawat alat musik.',
                    'Seni Musik · Menciptakan' => 'Peserta didik membuat variasi bunyi dan menampilkan kreasi pola irama atau musik sederhana secara berkelompok.',
                    'Seni Musik · Merefleksikan' => 'Peserta didik menilai kesesuaian tempo serta irama dan memberi umpan balik menggunakan istilah dasar musik.',
                    'Seni Musik · Berdampak' => 'Peserta didik menunjukkan minat, kerja sama, dan apresiasi terhadap karya maupun penampilan musik teman.',
                    'Seni Tari · Mengalami' => 'Peserta didik mengidentifikasi unsur gerak, tenaga, ruang, waktu, properti, pola lantai, dan makna gerak tari daerah.',
                    'Seni Tari · Berpikir dan Bekerja Artistik' => 'Peserta didik menirukan dan mempraktikkan rangkaian gerak tari dengan perubahan tempo, arah, pola lantai, dan properti secara aman.',
                    'Seni Tari · Menciptakan' => 'Peserta didik mengembangkan variasi gerak tari bertema dan menampilkan tarian sederhana bersama kelompok.',
                    'Seni Tari · Merefleksikan' => 'Peserta didik menjelaskan pengalaman latihan tari dan memberi tanggapan santun terhadap penampilan diri maupun teman.',
                    'Seni Tari · Berdampak' => 'Peserta didik menunjukkan rasa ingin tahu, percaya diri, dan penghargaan terhadap keragaman budaya tari daerah.',
                    'Seni Teater · Mengalami' => 'Peserta didik mengenali teknik dasar akting, peran, karakter, konflik, alur cerita, serta penggunaan ruang dan properti pertunjukan.',
                    'Seni Teater · Berpikir dan Bekerja Artistik' => 'Peserta didik mempraktikkan ekspresi, vokal, dan gerak sesuai karakter serta menyiapkan properti peran yang aman.',
                    'Seni Teater · Menciptakan' => 'Peserta didik menyusun dialog dan adegan singkat serta memainkan lakon pendek secara berkelompok.',
                    'Seni Teater · Merefleksikan' => 'Peserta didik menceritakan pengalaman bermain peran dan menilai kesesuaian ekspresi dengan karakter tokoh.',
                    'Seni Teater · Berdampak' => 'Peserta didik menunjukkan keberanian, kerja sama, dan penghargaan terhadap kontribusi teman dalam pementasan teater.',
                    'Menyimak-Berbicara' => 'Peserta didik merespons sapaan, perkenalan, percakapan kegiatan harian, waktu, lokasi, dan kesukaan menggunakan ungkapan Bahasa Inggris sederhana.',
                    'Membaca-Memirsa' => 'Peserta didik memahami kosakata dasar dan informasi pada gambar, poster, serta teks pendek Bahasa Inggris tentang diri, rumah, dan sekolah.',
                    'Menulis-Mempresentasikan' => 'Peserta didik menulis kata, frasa, kalimat, dan teks sangat sederhana berbahasa Inggris untuk mendeskripsikan diri, keluarga, benda, dan rutinitas.',
                    'Ngaregepkeun' => 'Peserta didik menyimak guguritan, dongeng, dan carita rakyat Sunda serta memahami tokoh, watak, dan amanatnya.',
                    'Nyarita' => 'Peserta didik menceritakan peristiwa alam, tradisi lokal, serta mempraktikkan dialog paguneman dengan undak-usuk basa yang santun.',
                    'Maca jeung Nulis' => 'Peserta didik membaca wacana deskriptif atau sajak Sunda serta menulis ringkasan maupun puisi pendek berbahasa Sunda.',
                ],
                'Fase C' => [
                    "Al-Qur'an Hadis" => 'Peserta didik membaca, menulis penggalan ayat/hadis dan huruf hijaiah bersambung, serta menjelaskan pesan surah pendek dan hadis pilihan.',
                    'Akidah' => 'Peserta didik memahami iman kepada hari akhir, qada dan qadar, serta menjelaskan makna asmaulhusna dan menerapkannya.',
                    'Akhlak' => 'Peserta didik membiasakan doa, tawakal, akhlak baik kepada sesama termasuk pemeluk agama lain, serta kepedulian pada makhluk hidup.',
                    'Fikih' => 'Peserta didik memahami dan membedakan ketentuan puasa wajib/sunah, zakat, infak, sedekah, wakaf, serta makanan/minuman halal dan haram.',
                    'Sejarah Peradaban Islam' => 'Peserta didik menceritakan peristiwa penting Nabi Muhammad saw. pada periode Madinah serta keteladanan khulafaurasyidin.',
                    'Pancasila' => 'Peserta didik menjelaskan sejarah kelahiran, makna sebagai dasar negara/pandangan hidup, keterkaitan antarsila Pancasila, serta meneladaninya dalam masyarakat.',
                    'UUD NRI Tahun 1945' => 'Peserta didik mengidentifikasi norma, hak, kewajiban, isi pokok Pembukaan UUD 1945, dan mempraktikkan musyawarah mufakat.',
                    'Bhinneka Tunggal Ika' => 'Peserta didik menghormati, menjaga, melestarikan tradisi dan keberagaman budaya, serta menyusun gagasan pelestarian budaya.',
                    'NKRI' => 'Peserta didik menghubungkan wilayah kabupaten/kota dan provinsi dengan kesatuan NKRI serta merancang dan mempraktikkan gotong royong.',
                    'Menyimak' => 'Peserta didik menganalisis informasi utama, alasan, hubungan antargagasan, simpulan, dan pesan tersirat/tersurat dari teks yang didengar.',
                    'Membaca dan Memirsa' => 'Peserta didik menelaah, menyimpulkan, dan membandingkan informasi, nilai, serta urutan isi dari berbagai teks sastra, nonsastra, visual, dan audiovisual.',
                    'Berbicara dan Mempresentasikan' => 'Peserta didik mempresentasikan gagasan, karya sastra, dan hasil diskusi atau tanggapan berdasarkan bukti dan fakta dengan bahasa kreatif dan santun.',
                    'Menulis' => 'Peserta didik menulis teks laporan pengamatan, eksplanasi, narasi/puisi, petunjuk, dan argumentasi sederhana sesuai struktur, diksi, dan ejaan.',
                    'Bilangan' => 'Peserta didik memahami bilangan cacah sampai 1.000.000, operasi hitung, KPK dan FPB, serta operasi hitung pecahan, desimal, dan uang.',
                    'Aljabar' => 'Peserta didik menentukan nilai yang belum diketahui, mengembangkan pola perkalian/pembagian, serta menyelesaikan masalah rasio dan proporsi.',
                    'Pengukuran' => 'Peserta didik menentukan keliling dan luas bangun datar, mengukur besar sudut, dan menyelesaikan masalah pengukuran.',
                    'Geometri' => 'Peserta didik mengenali sifat dan mengonstruksi bangun ruang (kubus, balok, dll.), tampak pandang, serta posisi pada peta berpetak.',
                    'Analisis Data dan Peluang' => 'Peserta didik menyajikan, menganalisis data dalam tabel frekuensi atau diagram batang, serta membandingkan kemungkinan dalam percobaan acak.',
                    'Pemahaman IPAS + Proses' => 'Peserta didik menganalisis organ tubuh, ekosistem, bunyi dan cahaya, energi alternatif, tata surya, peta geografis Indonesia, perjuangan pahlawan, kegiatan ekonomi, dan menyusun laporan penyelidikan ilmiah.',
                    'Terampil Bergerak' => 'Peserta didik mempraktikkan dan menerapkan variasi keterampilan gerak, strategi, serta rangkaian senam dan gerak berirama dalam situasi permainan yang berubah.',
                    'Belajar melalui Gerak' => 'Peserta didik menjelaskan efektivitas strategi, memodifikasi permainan agar inklusif dan adil, serta menjalankan kepemimpinan dan sportivitas tim.',
                    'Bergaya Hidup Aktif' => 'Peserta didik memahami anjuran aktivitas jasmani rutin dan cara mengurangi kebiasaan duduk terlalu lama bagi kesehatan.',
                    'Memilih Hidup yang Menyehatkan' => 'Peserta didik menghubungkan gizi makanan dengan risiko kesehatan serta mempraktikkan prinsip pertolongan pertama pada cedera.',
                    'Seni Rupa · Mengalami' => 'Peserta didik menjelaskan, menganalisis, dan mengapresiasi unsur rupa serta prinsip desain pada karya dua maupun tiga dimensi di lingkungan lokal.',
                    'Seni Rupa · Berpikir dan Bekerja Artistik' => 'Peserta didik merancang karya mempertimbangkan fungsi, estetika, bahan, alat, dan keselamatan serta mengembangkan teknik yang dikuasai.',
                    'Seni Rupa · Menciptakan' => 'Peserta didik menciptakan karya dua dan tiga dimensi dari bahan lokal atau daur ulang yang mengekspresikan gagasan pribadi dan isu lingkungan.',
                    'Seni Rupa · Merefleksikan' => 'Peserta didik mengevaluasi proses dan hasil berkarya seni rupa berdasarkan gagasan, teknik, kerapian, dan rencana perbaikan.',
                    'Seni Rupa · Berdampak' => 'Peserta didik menghasilkan dan mempresentasikan karya seni rupa yang menyampaikan pesan positif bagi lingkungan dan sesama.',
                    'Seni Musik · Mengalami' => 'Peserta didik mengidentifikasi dan membandingkan penerapan unsur nada, irama, melodi, serta karakter alat musik daerah dan musik lainnya.',
                    'Seni Musik · Berpikir dan Bekerja Artistik' => 'Peserta didik melatih dan mempraktikkan teknik bermain alat musik ritmis/melodis dengan tempo, dinamika, dan kekompakan dalam ansambel.',
                    'Seni Musik · Menciptakan' => 'Peserta didik mengembangkan iringan, menyusun pola irama dan melodi pendek, serta menyajikan kreasi musik kelompok secara kreatif.',
                    'Seni Musik · Merefleksikan' => 'Peserta didik mengevaluasi proses latihan, kekompakan, dan ketepatan irama dalam penampilan musik kelompok.',
                    'Seni Musik · Berdampak' => 'Peserta didik menunjukkan apresiasi, tanggung jawab, serta menjelaskan manfaat bermusik untuk ekspresi diri dan kerja sama.',
                    'Seni Tari · Mengalami' => 'Peserta didik mengamati dan membandingkan ciri ragam gerak, fungsi musik, pola lantai, dan properti dalam pertunjukan tari tradisi.',
                    'Seni Tari · Berpikir dan Bekerja Artistik' => 'Peserta didik mengolah unsur ruang, waktu, tenaga, pola lantai, formasi, dan iringan dalam latihan tari kelompok.',
                    'Seni Tari · Menciptakan' => 'Peserta didik merancang dan menampilkan karya tari kreasi daerah dengan tema, urutan gerak, dan ekspresi yang jelas.',
                    'Seni Tari · Merefleksikan' => 'Peserta didik mengevaluasi proses penciptaan, ketepatan gerak, dan kekompakan penampilan tari menggunakan kriteria sederhana.',
                    'Seni Tari · Berdampak' => 'Peserta didik menunjukkan kepedulian pelestarian tari tradisi dan menyampaikan nilai positif tari bagi identitas budaya serta kerja sama.',
                    'Seni Teater · Mengalami' => 'Peserta didik mengidentifikasi dan membandingkan unsur tokoh, konflik, alur, latar, serta bentuk pertunjukan teater tradisional maupun modern.',
                    'Seni Teater · Berpikir dan Bekerja Artistik' => 'Peserta didik melatih olah suara, artikulasi, ekspresi, gerak tokoh, serta merancang dan mengelola properti dan ruang pertunjukan.',
                    'Seni Teater · Menciptakan' => 'Peserta didik menyusun atau mengembangkan naskah drama/dialog pendek dan mementaskan lakon bersama kelompok.',
                    'Seni Teater · Merefleksikan' => 'Peserta didik mengevaluasi kejelasan dialog, kerja sama, serta kekuatan dan kelemahan pementasan berdasarkan kriteria sederhana.',
                    'Seni Teater · Berdampak' => 'Peserta didik menunjukkan sikap percaya diri, tanggung jawab, dan menjelaskan pesan positif melalui pertunjukan teater.',
                    'Menyimak-Berbicara' => 'Peserta didik memahami dan merespons dialog, teks lisan, serta menyampaikan informasi jadwal, aktivitas harian, dan pendapat sederhana dalam Bahasa Inggris.',
                    'Membaca-Memirsa' => 'Peserta didik mengidentifikasi gagasan utama, rincian, urutan peristiwa, serta membandingkan informasi dari dua teks atau tayangan Bahasa Inggris.',
                    'Menulis-Mempresentasikan' => 'Peserta didik menulis deskripsi, pesan, petunjuk, dan paragraf pendek tentang pengalaman atau kegiatan serta mempresentasikannya dengan visual.',
                    'Berpikir Komputasional' => 'Peserta didik menguraikan masalah sehari-hari, menyusun, menguji, serta memperbaiki urutan instruksi logis dengan kata atau simbol.',
                    'Literasi Digital' => 'Peserta didik memahami manfaat dan dampak teknologi digital, menjaga data pribadi serta privasi secara aman, dan membuat konten digital beretika.',
                    'Literasi dan Etika KA' => 'Peserta didik membedakan mesin cerdas dan noncerdas, memahami perbedaan pengenalan informasi manusia dan komputer, serta bersikap empati dan bertanggung jawab.',
                    'Pemanfaatan dan Pengembangan KA' => 'Peserta didik mengelompokkan benda/pola klasifikasi dan menyimulasikan bagaimana hasil prediksi sistem kecerdasan artifisial berubah sesuai masukan.',
                    'Ngaregepkeun' => 'Peserta didik menyimak warta berita, biantara, dan artikel berbahasa Sunda tentang tokoh, sejarah, serta pelestarian budaya lokal.',
                    'Nyarita' => 'Peserta didik melakukan wawancara, menyampaikan biantara (pidato), dan memandu acara menggunakan ragam basa Sunda yang santun.',
                    'Maca jeung Nulis' => 'Peserta didik membaca wacana budaya Sunda dan menulis ringkasan, naskah biantara, atau karangan reflektif berbahasa Sunda baku.',
                ],
            ];
        }

        return $map[$fase][$elemen] ?? '';
    }
}

if (!function_exists('bank_tp_official_2026_rows')) {
    /**
     * 512 butir TP resmi Kelas 1–6 (Semester 1 & 2 • Tahun Pelajaran 2026/2027)
     * mengacu Kepka BSKAP No. 046/H/KR/2025 dan Kepka BKPDM No. 020 Tahun 2026.
     */
    function bank_tp_official_2026_rows(): array
    {
        $defs = [
            // =========================================================================
            // KELAS 1 • FASE A (72 butir)
            // =========================================================================
            [1, '1-PAI-01', 1, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Membaca dan membedakan huruf hijaiah serta harakat fathah, kasrah, dan damah dengan tepat', 'BKPDM No. 020 Tahun 2026'],
            [1, '1-PAI-02', 1, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Melafalkan dan menghafal Surah al-Fatihah dengan bimbingan secara benar', 'BKPDM No. 020 Tahun 2026'],
            [1, '1-PAI-03', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menyebutkan enam rukun iman dan menunjukkan keyakinan kepada Allah Swt. melalui contoh ciptaan-Nya', 'BKPDM No. 020 Tahun 2026'],
            [1, '1-PAI-04', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akhlak', 'Membiasakan ucapan pujian kepada Allah Swt. serta perilaku bersih dan santun dalam keseharian', 'BKPDM No. 020 Tahun 2026'],
            [1, '1-PAI-05', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Melafalkan dua kalimat syahadat dan menyebutkan lima rukun Islam secara berurutan', 'BKPDM No. 020 Tahun 2026'],
            [1, '1-PAI-06', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Mempraktikkan tata cara bersuci sederhana dan gerakan pokok salat fardu dengan bimbingan', 'BKPDM No. 020 Tahun 2026'],
            [1, '1-PAI-07', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Sejarah Peradaban Islam', 'Menceritakan kembali keteladanan nabi pilihan secara sederhana', 'BKPDM No. 020 Tahun 2026'],
            [1, '1-PAI-08', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akhlak', 'Menunjukkan perilaku menjaga kebersihan diri dan menghormati orang tua serta guru', 'BKPDM No. 020 Tahun 2026'],

            [1, '1-PP-01', 1, 'Pendidikan Pancasila', 'Pancasila', 'Mengenali bendera Merah Putih, lagu Indonesia Raya, dan lambang negara Garuda Pancasila', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PP-02', 1, 'Pendidikan Pancasila', 'Pancasila', 'Menyebutkan simbol dan bunyi sila-sila Pancasila dengan bantuan gambar', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PP-03', 1, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Mengidentifikasi aturan sederhana di rumah dan alasan mematuhinya', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PP-04', 1, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Menyebutkan identitas diri, hobi, dan bahasa yang digunakan di lingkungan keluarga', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PP-05', 2, 'Pendidikan Pancasila', 'Pancasila', 'Menunjukkan contoh perilaku sesuai nilai Pancasila dalam keluarga', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PP-06', 2, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Menceritakan pengalaman menaati aturan dan akibat jika aturan dilanggar', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PP-07', 2, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Menghargai perbedaan hobi, bahasa, dan kebiasaan teman', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PP-08', 2, 'Pendidikan Pancasila', 'NKRI', 'Mengenali lingkungan rumah dan sekolah serta bekerja sama menjaga kebersihannya', 'BSKAP No. 046/H/KR/2025'],

            [1, '1-BIN-01', 1, 'Bahasa Indonesia', 'Menyimak', 'Menyimak percakapan sederhana dan menyebutkan informasi tentang diri serta keluarga', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-BIN-02', 1, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Mengenali bunyi huruf dan membaca suku kata serta kata sederhana secara bertahap', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-BIN-03', 1, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Memperkenalkan diri dan menjawab pertanyaan sederhana dengan santun', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-BIN-04', 1, 'Bahasa Indonesia', 'Menulis', 'Menulis huruf, suku kata, dan kata dengan bentuk serta arah penulisan yang benar', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-BIN-05', 2, 'Bahasa Indonesia', 'Menyimak', 'Menyampaikan pesan utama dari cerita pendek yang dibacakan guru', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-BIN-06', 2, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Membaca kalimat sederhana dan menjelaskan isi bacaan atau gambar', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-BIN-07', 2, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Menceritakan pengalaman sehari-hari dengan kalimat sederhana dan runtut', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-BIN-08', 2, 'Bahasa Indonesia', 'Menulis', 'Menulis beberapa kalimat sederhana tentang keluarga atau lingkungan sekitar', 'BSKAP No. 046/H/KR/2025'],

            [1, '1-MTK-01', 1, 'Matematika', 'Bilangan', 'Membaca, menulis, dan membandingkan bilangan cacah sampai 20 dengan benda konkret', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-MTK-02', 1, 'Matematika', 'Bilangan', 'Menyusun dan mengurai bilangan sampai 20 menjadi beberapa bagian', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-MTK-03', 1, 'Matematika', 'Aljabar', 'Mengenali dan melanjutkan pola gambar, warna, atau bunyi sederhana', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-MTK-04', 1, 'Matematika', 'Geometri', 'Mengenali segitiga, segiempat, lingkaran, dan posisi benda di sekitar', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-MTK-05', 2, 'Matematika', 'Bilangan', 'Menyelesaikan penjumlahan dan pengurangan sampai 20 menggunakan benda atau gambar', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-MTK-06', 2, 'Matematika', 'Aljabar', 'Menentukan kesamaan dua kelompok benda menggunakan simbol sama dengan', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-MTK-07', 2, 'Matematika', 'Pengukuran', 'Membandingkan panjang, berat, dan durasi kegiatan secara langsung', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-MTK-08', 2, 'Matematika', 'Analisis Data dan Peluang', 'Mengelompokkan benda dan menyajikan banyaknya melalui turus atau piktogram sederhana', 'BSKAP No. 046/H/KR/2025'],

            [1, '1-PJOK-01', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan gerak berjalan, berlari, melompat, dan meloncat secara aman', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PJOK-02', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan gerak membungkuk, memutar, dan menyeimbangkan tubuh', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PJOK-03', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Mengikuti aturan permainan sederhana dan bersikap sportif', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PJOK-04', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Bergaya Hidup Aktif', 'Berpartisipasi dalam aktivitas gerak yang menyenangkan dan menyebutkan manfaatnya', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PJOK-05', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan gerak melempar, menangkap, dan menendang benda dengan koordinasi dasar', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PJOK-06', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mengikuti gerak berirama dan latihan kebugaran sederhana', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PJOK-07', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Mengenali kebiasaan menjaga kebersihan diri dan makan bergizi seimbang', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-PJOK-08', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Mengenali situasi berbahaya dan meminta bantuan orang dewasa tepercaya', 'BSKAP No. 046/H/KR/2025'],

            [1, '1-SR-01', 1, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Mengenali titik, garis, bentuk, dan warna pada benda di sekitar', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SR-02', 1, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Mencoba alat gambar dan bahan karya seni secara aman', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SR-03', 1, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Membuat gambar sederhana berdasarkan pengalaman diri', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SR-04', 1, 'Seni Budaya', 'Seni Rupa · Merefleksikan', 'Menyebutkan bagian karya sendiri yang paling disukai', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SR-05', 2, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Mengidentifikasi bentuk dan warna pada gambar atau karya teman', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SR-06', 2, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Menggunakan kertas, pensil, dan pewarna sesuai fungsinya', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SR-07', 2, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Membuat karya tempel atau kolase sederhana dari bahan sekitar', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SR-08', 2, 'Seni Budaya', 'Seni Rupa · Berdampak', 'Menunjukkan perasaan senang dan percaya diri setelah berkarya', 'BSKAP No. 046/H/KR/2025'],

            [1, '1-SM-01', 1, 'Seni Budaya', 'Seni Musik · Mengalami', 'Membedakan bunyi tinggi dan rendah serta cepat dan lambat secara sederhana', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SM-02', 1, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Menirukan pola irama dengan tepuk tangan atau gerak tubuh', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SM-03', 1, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Membuat pola ketukan sederhana menggunakan anggota tubuh', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SM-04', 1, 'Seni Budaya', 'Seni Musik · Merefleksikan', 'Menceritakan pengalaman menyenangkan ketika bernyanyi atau bermusik', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SM-05', 2, 'Seni Budaya', 'Seni Musik · Mengalami', 'Mengenali bunyi alat musik sederhana yang ada di sekitar', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SM-06', 2, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Menirukan nada atau irama lagu anak dengan bimbingan', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SM-07', 2, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Menampilkan pola irama pendek menggunakan alat ritmis sederhana', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-SM-08', 2, 'Seni Budaya', 'Seni Musik · Berdampak', 'Menunjukkan rasa senang dan menghargai teman saat bermusik', 'BSKAP No. 046/H/KR/2025'],

            [1, '1-ST-01', 1, 'Seni Budaya', 'Seni Tari · Mengalami', 'Mengenali gerak anggota tubuh dan arah gerak melalui permainan tari', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-ST-02', 1, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Menirukan gerak sederhana sesuai irama dengan aman', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-ST-03', 1, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Merangkai dua atau tiga gerak menjadi tarian pendek', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-ST-04', 1, 'Seni Budaya', 'Seni Tari · Merefleksikan', 'Menceritakan perasaan setelah menampilkan gerak tari', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-ST-05', 2, 'Seni Budaya', 'Seni Tari · Mengalami', 'Mengenali perbedaan gerak cepat dan lambat dalam tari', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-ST-06', 2, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Menyesuaikan gerak dengan ruang dan ketukan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-ST-07', 2, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Menampilkan tari sederhana berdasarkan pengalaman sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-ST-08', 2, 'Seni Budaya', 'Seni Tari · Berdampak', 'Menunjukkan keberanian dan rasa senang saat bergerak bersama', 'BSKAP No. 046/H/KR/2025'],

            [1, '1-STE-01', 1, 'Seni Budaya', 'Seni Teater · Mengalami', 'Mengenali ekspresi wajah dan gerak tubuh untuk menunjukkan perasaan', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-STE-02', 1, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Menirukan suara, gerak, dan ekspresi tokoh sederhana', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-STE-03', 1, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Memainkan peran singkat dari cerita yang dikenal', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-STE-04', 1, 'Seni Budaya', 'Seni Teater · Merefleksikan', 'Menceritakan pengalaman saat bermain peran', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-STE-05', 2, 'Seni Budaya', 'Seni Teater · Mengalami', 'Mengidentifikasi tokoh dan peristiwa dalam cerita bergambar', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-STE-06', 2, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Menggunakan suara dan gerak yang sesuai dengan tokoh', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-STE-07', 2, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Memerankan adegan sederhana bersama teman', 'BSKAP No. 046/H/KR/2025'],
            [1, '1-STE-08', 2, 'Seni Budaya', 'Seni Teater · Berdampak', 'Menunjukkan rasa percaya diri dan menghargai teman dalam permainan peran', 'BSKAP No. 046/H/KR/2025'],

            // =========================================================================
            // KELAS 2 • FASE A (72 butir)
            // =========================================================================
            [2, '2-PAI-01', 1, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Membaca huruf hijaiah bersambung dan menghafal surah pendek pilihan secara lancar', 'BKPDM No. 020 Tahun 2026'],
            [2, '2-PAI-02', 1, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Menyampaikan isi sederhana hadis tentang kebersihan dan menerapkannya di sekolah', 'BKPDM No. 020 Tahun 2026'],
            [2, '2-PAI-03', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menjelaskan makna beberapa asmaulhusna dan menyebutkan malaikat beserta tugasnya', 'BKPDM No. 020 Tahun 2026'],
            [2, '2-PAI-04', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akhlak', 'Membiasakan sikap jujur, disiplin, dan memuji Allah Swt. dalam kegiatan sehari-hari', 'BKPDM No. 020 Tahun 2026'],
            [2, '2-PAI-05', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Mempraktikkan urutan bersuci dan tata cara salat fardu sesuai tuntunan dasar', 'BKPDM No. 020 Tahun 2026'],
            [2, '2-PAI-06', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Melafalkan zikir dan doa sesudah salat serta menjelaskan kegunaannya', 'BKPDM No. 020 Tahun 2026'],
            [2, '2-PAI-07', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Sejarah Peradaban Islam', 'Menceritakan sikap terpuji beberapa nabi dan rasul yang dapat diteladani', 'BKPDM No. 020 Tahun 2026'],
            [2, '2-PAI-08', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menjelaskan iman kepada Allah Swt. dan malaikat melalui contoh perilaku baik', 'BKPDM No. 020 Tahun 2026'],

            [2, '2-PP-01', 1, 'Pendidikan Pancasila', 'Pancasila', 'Menjelaskan hubungan simbol dengan sila-sila Pancasila melalui contoh sederhana', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PP-02', 1, 'Pendidikan Pancasila', 'Pancasila', 'Memberi contoh penerapan nilai Pancasila dalam kegiatan keluarga', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PP-03', 1, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Menceritakan aturan di rumah dan manfaatnya bagi seluruh anggota keluarga', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PP-04', 1, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Menjelaskan arti sederhana semboyan Bhinneka Tunggal Ika', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PP-05', 2, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Mempraktikkan perilaku menaati kesepakatan keluarga dengan penuh tanggung jawab', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PP-06', 2, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Menghargai identitas teman yang berbeda bahasa, agama, atau kebiasaan', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PP-07', 2, 'Pendidikan Pancasila', 'NKRI', 'Mengidentifikasi ciri lingkungan tempat tinggal dan sekolah sebagai bagian Indonesia', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PP-08', 2, 'Pendidikan Pancasila', 'NKRI', 'Mempraktikkan kerja sama menjaga lingkungan dalam kelompok yang beragam', 'BSKAP No. 046/H/KR/2025'],

            [2, '2-BIN-01', 1, 'Bahasa Indonesia', 'Menyimak', 'Menyebutkan informasi penting dari percakapan dan cerita yang didengar', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-BIN-02', 1, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Membaca teks pendek tentang keluarga dan kesehatan dengan lancar', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-BIN-03', 1, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Mengajukan dan menjawab pertanyaan secara santun sesuai isi pembicaraan', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-BIN-04', 1, 'Bahasa Indonesia', 'Menulis', 'Menulis kalimat sederhana dengan penggunaan huruf kapital dan tanda titik yang tepat', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-BIN-05', 2, 'Bahasa Indonesia', 'Menyimak', 'Menjelaskan pesan dan urutan peristiwa dari cerita yang didengarkan', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-BIN-06', 2, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Mengidentifikasi informasi penting dalam teks atau tayangan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-BIN-07', 2, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Menceritakan kembali isi bacaan menggunakan kata-kata sendiri', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-BIN-08', 2, 'Bahasa Indonesia', 'Menulis', 'Menulis teks pendek tentang pengalaman dan lingkungan dengan kalimat yang saling berkaitan', 'BSKAP No. 046/H/KR/2025'],

            [2, '2-MTK-01', 1, 'Matematika', 'Bilangan', 'Membaca, menulis, dan menentukan nilai tempat bilangan cacah sampai 100', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-MTK-02', 1, 'Matematika', 'Bilangan', 'Membandingkan, mengurutkan, serta menyusun dan mengurai bilangan sampai 100', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-MTK-03', 1, 'Matematika', 'Aljabar', 'Menemukan pola gambar dan melanjutkannya sesuai aturan yang diamati', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-MTK-04', 1, 'Matematika', 'Geometri', 'Mengidentifikasi ciri bangun datar dan bangun ruang dalam kehidupan sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-MTK-05', 2, 'Matematika', 'Bilangan', 'Menyelesaikan penjumlahan dan pengurangan sampai 20 dalam masalah kontekstual', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-MTK-06', 2, 'Matematika', 'Bilangan', 'Menunjukkan pecahan setengah dan seperempat melalui pembagian benda sama besar', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-MTK-07', 2, 'Matematika', 'Pengukuran', 'Mengukur panjang dan berat benda menggunakan satuan tidak baku', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-MTK-08', 2, 'Matematika', 'Analisis Data dan Peluang', 'Membuat serta membaca piktogram atau turus paling banyak empat kategori', 'BSKAP No. 046/H/KR/2025'],

            [2, '2-PJOK-01', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mengombinasikan gerak berpindah tempat dan gerak di tempat dalam permainan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PJOK-02', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan gerak menggunakan bola atau alat sederhana secara terarah', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PJOK-03', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Mematuhi aturan permainan dan menunjukkan sikap menghargai teman', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PJOK-04', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Bergaya Hidup Aktif', 'Menjelaskan manfaat aktivitas fisik bagi tubuh melalui pengalaman bergerak', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PJOK-05', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan rangkaian gerak senam lantai dasar dengan aman', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PJOK-06', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mengikuti pola gerak berirama sesuai ketukan atau musik', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PJOK-07', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Mengidentifikasi contoh makanan bergizi dan kebiasaan hidup sehat', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-PJOK-08', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Menjelaskan cara menjaga keselamatan saat bermain dan berolahraga', 'BSKAP No. 046/H/KR/2025'],

            [2, '2-SR-01', 1, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Mengidentifikasi unsur garis, warna, dan bentuk pada karya seni di sekitar', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SR-02', 1, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Mencoba beberapa teknik menggambar dan mewarnai', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SR-03', 1, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Membuat karya dua dimensi bertema rumah, keluarga, atau lingkungan', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SR-04', 1, 'Seni Budaya', 'Seni Rupa · Merefleksikan', 'Menceritakan pilihan warna dan bentuk pada karya sendiri', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SR-05', 2, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Mengamati bentuk benda sebagai inspirasi membuat karya seni', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SR-06', 2, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Memilih alat dan bahan sesuai rencana karya sederhana', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SR-07', 2, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Membuat karya tiga dimensi sederhana menggunakan bahan yang tersedia', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SR-08', 2, 'Seni Budaya', 'Seni Rupa · Berdampak', 'Menghargai karya sendiri dan teman melalui tanggapan positif', 'BSKAP No. 046/H/KR/2025'],

            [2, '2-SM-01', 1, 'Seni Budaya', 'Seni Musik · Mengalami', 'Mengenali pola irama dan perbedaan tinggi rendah nada pada lagu sederhana', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SM-02', 1, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Menirukan irama lagu menggunakan alat musik ritmis', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SM-03', 1, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Menyusun pola ketukan sederhana dengan variasi cepat dan lambat', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SM-04', 1, 'Seni Budaya', 'Seni Musik · Merefleksikan', 'Memberi tanggapan sederhana terhadap penampilan musik sendiri', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SM-05', 2, 'Seni Budaya', 'Seni Musik · Mengalami', 'Mengidentifikasi jenis alat musik dan sumber bunyinya', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SM-06', 2, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Mempraktikkan cara memainkan dan merawat alat musik sederhana', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SM-07', 2, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Menampilkan iringan ritmis untuk lagu anak atau lagu daerah', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-SM-08', 2, 'Seni Budaya', 'Seni Musik · Berdampak', 'Menunjukkan sikap percaya diri dan gembira saat tampil bersama', 'BSKAP No. 046/H/KR/2025'],

            [2, '2-ST-01', 1, 'Seni Budaya', 'Seni Tari · Mengalami', 'Mengamati gerak tari sederhana dari lingkungan atau budaya setempat', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-ST-02', 1, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Mempraktikkan variasi gerak tangan, kaki, dan kepala sesuai irama', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-ST-03', 1, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Menyusun rangkaian gerak pendek dengan pola pengulangan', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-ST-04', 1, 'Seni Budaya', 'Seni Tari · Merefleksikan', 'Menjelaskan gerak yang mudah dan sulit dilakukan', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-ST-05', 2, 'Seni Budaya', 'Seni Tari · Mengalami', 'Mengidentifikasi penggunaan ruang dan tempo dalam tarian', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-ST-06', 2, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Mempraktikkan gerak tari dengan koordinasi dan keseimbangan', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-ST-07', 2, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Menampilkan tari sederhana secara berpasangan atau kelompok', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-ST-08', 2, 'Seni Budaya', 'Seni Tari · Berdampak', 'Menghargai penampilan tari teman dan berpartisipasi aktif', 'BSKAP No. 046/H/KR/2025'],

            [2, '2-STE-01', 1, 'Seni Budaya', 'Seni Teater · Mengalami', 'Mengidentifikasi karakter tokoh melalui ekspresi dan gerak', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-STE-02', 1, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Mempraktikkan intonasi dan gerak saat memerankan tokoh', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-STE-03', 1, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Membuat dialog singkat berdasarkan pengalaman sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-STE-04', 1, 'Seni Budaya', 'Seni Teater · Merefleksikan', 'Menyebutkan bagian penampilan yang sudah baik dan perlu dilatih', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-STE-05', 2, 'Seni Budaya', 'Seni Teater · Mengalami', 'Mengenali urutan awal, tengah, dan akhir cerita sederhana', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-STE-06', 2, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Menggunakan benda sekitar sebagai properti bermain peran', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-STE-07', 2, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Menampilkan adegan pendek bersama kelompok kecil', 'BSKAP No. 046/H/KR/2025'],
            [2, '2-STE-08', 2, 'Seni Budaya', 'Seni Teater · Berdampak', 'Menunjukkan sikap saling mendukung saat bermain teater', 'BSKAP No. 046/H/KR/2025'],

            // =========================================================================
            // KELAS 3 • FASE B (88 butir)
            // =========================================================================
            [3, '3-PAI-01', 1, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Membaca dan menulis huruf hijaiah bersambung serta menghafal surah pendek pilihan', 'BKPDM No. 020 Tahun 2026'],
            [3, '3-PAI-02', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menjelaskan sifat-sifat Allah Swt. dan meneladani makna beberapa asmaulhusna', 'BKPDM No. 020 Tahun 2026'],
            [3, '3-PAI-03', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akhlak', 'Menerapkan sikap berbaik sangka kepada Allah Swt. dan berbakti kepada orang tua', 'BKPDM No. 020 Tahun 2026'],
            [3, '3-PAI-04', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Mempraktikkan azan dan ikamah sesuai urutan dan lafal yang benar', 'BKPDM No. 020 Tahun 2026'],
            [3, '3-PAI-05', 2, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Menjelaskan pesan surah pendek dan hadis tentang kewajiban salat', 'BKPDM No. 020 Tahun 2026'],
            [3, '3-PAI-06', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menjelaskan iman kepada kitab-kitab Allah Swt. beserta contoh pengamalannya', 'BKPDM No. 020 Tahun 2026'],
            [3, '3-PAI-07', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Mempraktikkan tata cara salat Jumat secara sederhana melalui simulasi', 'BKPDM No. 020 Tahun 2026'],
            [3, '3-PAI-08', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Sejarah Peradaban Islam', 'Menceritakan kehidupan Nabi Muhammad saw. sebelum menjadi rasul dan mengambil keteladanannya', 'BKPDM No. 020 Tahun 2026'],

            [3, '3-PP-01', 1, 'Pendidikan Pancasila', 'Pancasila', 'Mengidentifikasi makna setiap sila Pancasila melalui contoh kehidupan sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PP-02', 1, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Menjelaskan aturan sekolah dan melaksanakannya secara konsisten', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PP-03', 1, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Mengidentifikasi keragaman budaya, bahasa, dan kebiasaan keluarga serta teman', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PP-04', 1, 'Pendidikan Pancasila', 'NKRI', 'Mengenali RT, RW, desa atau kelurahan sebagai bagian dari wilayah Indonesia', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PP-05', 2, 'Pendidikan Pancasila', 'Pancasila', 'Menceritakan karakter terpuji tokoh perumus Pancasila dan meneladaninya', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PP-06', 2, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Membedakan hak dan kewajiban sebagai anggota keluarga serta warga sekolah', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PP-07', 2, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Menunjukkan sikap menghargai perbedaan suku, bahasa, dan agama di sekitar', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PP-08', 2, 'Pendidikan Pancasila', 'NKRI', 'Mempraktikkan kerja sama dalam kegiatan kelas yang melibatkan teman beragam latar belakang', 'BSKAP No. 046/H/KR/2025'],

            [3, '3-BIN-01', 1, 'Bahasa Indonesia', 'Menyimak', 'Menentukan ide pokok informasi dari teks yang dibacakan atau didengarkan', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIN-02', 1, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Membaca kata baru dan menemukan informasi penting dalam teks sederhana', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIN-03', 1, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Menyampaikan pendapat dengan volume suara dan sikap yang sesuai', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIN-04', 1, 'Bahasa Indonesia', 'Menulis', 'Menulis paragraf sederhana dengan kalimat beragam dan ejaan yang tepat', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIN-05', 2, 'Bahasa Indonesia', 'Menyimak', 'Menjelaskan tokoh, peristiwa, dan pesan dalam cerita yang didengarkan', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIN-06', 2, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Menemukan ide pokok dan ide pendukung dalam teks bacaan', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIN-07', 2, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Menceritakan kembali teks yang dibaca secara runtut dan santun', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIN-08', 2, 'Bahasa Indonesia', 'Menulis', 'Menulis teks deskripsi atau narasi sederhana dengan kosakata yang sesuai', 'BSKAP No. 046/H/KR/2025'],

            [3, '3-MTK-01', 1, 'Matematika', 'Bilangan', 'Membaca, menulis, dan menentukan nilai tempat bilangan cacah sampai 1.000', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-MTK-02', 1, 'Matematika', 'Bilangan', 'Menyelesaikan penjumlahan dan pengurangan bilangan cacah sampai 1.000', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-MTK-03', 1, 'Matematika', 'Aljabar', 'Menentukan bilangan yang belum diketahui dalam kalimat penjumlahan atau pengurangan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-MTK-04', 1, 'Matematika', 'Pengukuran', 'Mengukur panjang dan berat dengan satuan baku sentimeter, meter, gram, dan kilogram', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-MTK-05', 2, 'Matematika', 'Bilangan', 'Menyelesaikan perkalian dan pembagian bilangan cacah sampai 100 dengan model konkret', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-MTK-06', 2, 'Matematika', 'Bilangan', 'Membandingkan pecahan berpembilang satu menggunakan gambar atau benda konkret', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-MTK-07', 2, 'Matematika', 'Geometri', 'Mengidentifikasi ciri segitiga, segiempat, dan segi banyak', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-MTK-08', 2, 'Matematika', 'Analisis Data dan Peluang', 'Menyajikan serta membaca data sederhana melalui tabel dan diagram gambar', 'BSKAP No. 046/H/KR/2025'],

            [3, '3-IPAS-01', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Mengidentifikasi bentuk dan fungsi pancaindra melalui pengamatan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-IPAS-02', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Mengamati tahapan siklus hidup hewan atau tumbuhan dan mencatat hasilnya', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-IPAS-03', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Mengelompokkan wujud benda serta menjelaskan perubahan wujud yang diamati', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-IPAS-04', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Mengidentifikasi sumber dan bentuk energi dalam kegiatan sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-IPAS-05', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menguji pengaruh gaya terhadap gerak atau bentuk benda melalui percobaan', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-IPAS-06', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menjelaskan peran dan tanggung jawab anggota keluarga serta warga sekolah', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-IPAS-07', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Mengidentifikasi bentang alam sekitar dan kaitannya dengan pekerjaan masyarakat', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-IPAS-08', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menyampaikan hasil pengamatan secara lisan atau tulisan disertai data sederhana', 'BSKAP No. 046/H/KR/2025'],

            [3, '3-PJOK-01', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan kombinasi gerak dasar dalam permainan bola sederhana', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PJOK-02', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mengembangkan keterampilan gerak lokomotor, nonlokomotor, dan manipulatif', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PJOK-03', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Menerapkan strategi gerak sederhana untuk mencapai tujuan permainan', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PJOK-04', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Bergaya Hidup Aktif', 'Berpartisipasi dalam aktivitas jasmani dan menjelaskan hal yang membuatnya menyenangkan', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PJOK-05', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan gerak berirama dan senam lantai sesuai kemampuan', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PJOK-06', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Menunjukkan sportivitas dan kerja sama dalam aktivitas kelompok', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PJOK-07', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Mengidentifikasi pola makan bergizi seimbang untuk mendukung aktivitas', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-PJOK-08', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Menjelaskan langkah dasar pertolongan pertama pada cedera ringan', 'BSKAP No. 046/H/KR/2025'],

            [3, '3-SR-01', 1, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Mengidentifikasi unsur garis, warna, tekstur, dan bentuk pada karya rupa', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SR-02', 1, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Mengeksplorasi alat dan teknik menggambar serta kolase', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SR-03', 1, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Membuat karya berdasarkan hasil pengamatan lingkungan sekitar', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SR-04', 1, 'Seni Budaya', 'Seni Rupa · Merefleksikan', 'Menjelaskan kelebihan dan bagian yang dapat diperbaiki dari karya sendiri', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SR-05', 2, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Mengenali prinsip pengulangan dan keseimbangan dalam susunan bentuk', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SR-06', 2, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Menentukan bahan yang tepat untuk karya dua atau tiga dimensi', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SR-07', 2, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Menghasilkan karya seni rupa dengan susunan bentuk dan warna terencana', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SR-08', 2, 'Seni Budaya', 'Seni Rupa · Berdampak', 'Menyampaikan pesan atau perasaan yang ingin ditunjukkan melalui karya', 'BSKAP No. 046/H/KR/2025'],

            [3, '3-SM-01', 1, 'Seni Budaya', 'Seni Musik · Mengalami', 'Mengidentifikasi pola irama dan nada pada lagu anak atau daerah', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SM-02', 1, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Menirukan pola irama menggunakan alat musik ritmis dan melodis', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SM-03', 1, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Membuat variasi bunyi sederhana menggunakan benda sekitar', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SM-04', 1, 'Seni Budaya', 'Seni Musik · Merefleksikan', 'Menilai kesesuaian tempo dan irama pada penampilan musik sendiri', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SM-05', 2, 'Seni Budaya', 'Seni Musik · Mengalami', 'Membedakan karakter bunyi beberapa alat musik', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SM-06', 2, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Mempraktikkan cara memainkan dan merawat alat musik', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SM-07', 2, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Menampilkan pola irama sederhana secara berkelompok', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-SM-08', 2, 'Seni Budaya', 'Seni Musik · Berdampak', 'Menunjukkan minat dan kerja sama dalam kegiatan bermusik', 'BSKAP No. 046/H/KR/2025'],

            [3, '3-ST-01', 1, 'Seni Budaya', 'Seni Tari · Mengalami', 'Mengidentifikasi unsur gerak, ruang, dan waktu pada tari sederhana', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-ST-02', 1, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Menirukan rangkaian gerak tari daerah dengan bimbingan', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-ST-03', 1, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Mengembangkan variasi gerak berdasarkan kegiatan sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-ST-04', 1, 'Seni Budaya', 'Seni Tari · Merefleksikan', 'Menjelaskan pengalaman dan kesulitan saat berlatih tari', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-ST-05', 2, 'Seni Budaya', 'Seni Tari · Mengalami', 'Mengamati makna gerak pada tari tradisi sederhana', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-ST-06', 2, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Menyesuaikan gerak dengan tempo dan pola lantai dasar', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-ST-07', 2, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Menampilkan rangkaian gerak tari sederhana bersama kelompok', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-ST-08', 2, 'Seni Budaya', 'Seni Tari · Berdampak', 'Menunjukkan rasa ingin tahu dan menghargai keragaman tari daerah', 'BSKAP No. 046/H/KR/2025'],

            [3, '3-STE-01', 1, 'Seni Budaya', 'Seni Teater · Mengalami', 'Mengenali teknik dasar akting melalui kegiatan meniru tokoh', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-STE-02', 1, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Menggunakan ekspresi, suara, dan gerak sesuai karakter', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-STE-03', 1, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Menyusun adegan singkat berdasarkan cerita yang dibaca', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-STE-04', 1, 'Seni Budaya', 'Seni Teater · Merefleksikan', 'Menjelaskan pengalaman dan perasaan saat bermain peran', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-STE-05', 2, 'Seni Budaya', 'Seni Teater · Mengalami', 'Mengamati tokoh dan konflik sederhana dalam cerita', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-STE-06', 2, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Memilih properti sederhana yang sesuai dengan peran', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-STE-07', 2, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Memainkan lakon pendek secara berkelompok', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-STE-08', 2, 'Seni Budaya', 'Seni Teater · Berdampak', 'Menunjukkan keberanian dan kerja sama dalam penampilan teater', 'BSKAP No. 046/H/KR/2025'],

            [3, '3-BIG-01', 1, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Merespons sapaan, perkenalan, dan instruksi kelas sederhana secara lisan', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIG-02', 1, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Menyebutkan nama, umur, dan benda kelas menggunakan ungkapan pendek', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIG-03', 1, 'Bahasa Inggris', 'Membaca-Memirsa', 'Memahami kosakata dasar pada gambar dan teks pendek tentang diri', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIG-04', 1, 'Bahasa Inggris', 'Menulis-Mempresentasikan', 'Menulis kata dan frasa sederhana untuk memperkenalkan diri', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIG-05', 2, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Menanyakan dan menjawab informasi sederhana tentang warna, angka, dan benda', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIG-06', 2, 'Bahasa Inggris', 'Membaca-Memirsa', 'Memahami teks pendek bergambar tentang keluarga atau sekolah', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIG-07', 2, 'Bahasa Inggris', 'Menulis-Mempresentasikan', 'Membuat kalimat sangat sederhana tentang benda atau anggota keluarga', 'BSKAP No. 046/H/KR/2025'],
            [3, '3-BIG-08', 2, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Merespons percakapan sederhana tentang kegiatan sehari-hari dengan bantuan visual', 'BSKAP No. 046/H/KR/2025'],

            // =========================================================================
            // KELAS 4 • FASE B (88 butir)
            // =========================================================================
            [4, '4-PAI-01', 1, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Membaca dan menulis huruf hijaiah bersambung serta menjelaskan isi surah pendek pilihan', 'BKPDM No. 020 Tahun 2026'],
            [4, '4-PAI-02', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menjelaskan iman kepada rasul-rasul Allah Swt. dan meneladani sifat wajib rasul', 'BKPDM No. 020 Tahun 2026'],
            [4, '4-PAI-03', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akhlak', 'Menerapkan akhlak santun terhadap orang tua, keluarga, dan guru dalam keseharian', 'BKPDM No. 020 Tahun 2026'],
            [4, '4-PAI-04', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Mempraktikkan tata cara salat sunah pilihan dan menjelaskan manfaatnya', 'BKPDM No. 020 Tahun 2026'],
            [4, '4-PAI-05', 2, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Menghafal hadis tentang menjaga hubungan baik dengan sesama dan menerapkan pesannya', 'BKPDM No. 020 Tahun 2026'],
            [4, '4-PAI-06', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menjelaskan makna asmaulhusna dan sifat-sifat Allah Swt. melalui contoh konkret', 'BKPDM No. 020 Tahun 2026'],
            [4, '4-PAI-07', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Menjelaskan tanda balig serta tanggung jawab ibadah yang menyertainya', 'BKPDM No. 020 Tahun 2026'],
            [4, '4-PAI-08', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Sejarah Peradaban Islam', 'Menceritakan perjuangan Nabi Muhammad saw. pada periode Makkah beserta nilai keteladanannya', 'BKPDM No. 020 Tahun 2026'],

            [4, '4-PP-01', 1, 'Pendidikan Pancasila', 'Pancasila', 'Menjelaskan penerapan nilai sila-sila Pancasila dalam lingkungan sekolah dan masyarakat', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PP-02', 1, 'Pendidikan Pancasila', 'Pancasila', 'Meneladani sikap para perumus Pancasila dan menggunakan bahasa Indonesia sebagai bahasa persatuan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PP-03', 1, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Mengidentifikasi hak dan kewajiban di rumah serta sekolah dan menerapkannya', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PP-04', 1, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Membandingkan keberagaman suku, budaya, bahasa, dan agama di lingkungan sekitar', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PP-05', 2, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Menjelaskan manfaat aturan sekolah dan tanggung jawab mematuhinya', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PP-06', 2, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Menunjukkan sikap menghormati identitas budaya keluarga dan teman', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PP-07', 2, 'Pendidikan Pancasila', 'NKRI', 'Menunjukkan letak kecamatan dan wilayah tempat tinggal dalam kesatuan Indonesia', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PP-08', 2, 'Pendidikan Pancasila', 'NKRI', 'Mempraktikkan gotong royong untuk menjaga persatuan dalam keberagaman', 'BSKAP No. 046/H/KR/2025'],

            [4, '4-BIN-01', 1, 'Bahasa Indonesia', 'Menyimak', 'Mengidentifikasi ide pokok dan informasi rinci dari teks lisan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIN-02', 1, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Menjelaskan gagasan utama dan gagasan pendukung dari teks cetak atau digital', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIN-03', 1, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Menyampaikan pendapat dan menanggapi diskusi sesuai tata cara', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIN-04', 1, 'Bahasa Indonesia', 'Menulis', 'Menulis teks deskripsi dan narasi menggunakan kalimat bervariasi', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIN-05', 2, 'Bahasa Indonesia', 'Menyimak', 'Menyimpulkan isi dan pesan cerita yang didengarkan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIN-06', 2, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Menafsirkan informasi dan pesan dalam teks sastra maupun nonsastra', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIN-07', 2, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Mempresentasikan hasil membaca dengan intonasi, gestur, dan pilihan kata yang tepat', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIN-08', 2, 'Bahasa Indonesia', 'Menulis', 'Menulis teks informasi atau prosedur sederhana dengan struktur dan ejaan yang sesuai', 'BSKAP No. 046/H/KR/2025'],

            [4, '4-MTK-01', 1, 'Matematika', 'Bilangan', 'Membaca, menulis, membandingkan, dan mengurutkan bilangan cacah sampai 10.000', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-MTK-02', 1, 'Matematika', 'Bilangan', 'Menyelesaikan operasi hitung bilangan cacah sesuai batasan Fase B dalam masalah sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-MTK-03', 1, 'Matematika', 'Bilangan', 'Menentukan faktor, kelipatan, dan pecahan senilai melalui berbagai representasi', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-MTK-04', 1, 'Matematika', 'Aljabar', 'Mengembangkan pola bilangan membesar dan mengecil melalui penjumlahan atau pengurangan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-MTK-05', 2, 'Matematika', 'Bilangan', 'Membandingkan pecahan serta mengubah pecahan sederhana ke desimal dan persen', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-MTK-06', 2, 'Matematika', 'Pengukuran', 'Mengonversi satuan panjang dan berat serta mengestimasi luas atau volume sederhana', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-MTK-07', 2, 'Matematika', 'Geometri', 'Menyusun dan mengurai bangun datar serta menjelaskan ciri-cirinya', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-MTK-08', 2, 'Matematika', 'Analisis Data dan Peluang', 'Menginterpretasikan informasi pada tabel, piktogram, dan diagram batang', 'BSKAP No. 046/H/KR/2025'],

            [4, '4-IPAS-01', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menjelaskan perubahan bentuk energi melalui percobaan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-IPAS-02', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menyimpulkan perubahan wujud zat berdasarkan hasil pengamatan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-IPAS-03', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menganalisis upaya pelestarian makhluk hidup dan sumber daya alam', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-IPAS-04', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Mengidentifikasi letak kabupaten/kota dan provinsi melalui peta', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-IPAS-05', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menghubungkan bentang alam dengan mata pencaharian dan budaya masyarakat', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-IPAS-06', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menceritakan sejarah masyarakat setempat berdasarkan sumber sederhana', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-IPAS-07', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menjelaskan nilai uang, fungsi uang, dan cara mengelola uang secara bijak', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-IPAS-08', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Merencanakan penyelidikan sederhana dan mengomunikasikan hasilnya dengan tabel atau diagram', 'BSKAP No. 046/H/KR/2025'],

            [4, '4-PJOK-01', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan variasi gerak dasar dalam permainan invasi, net, dan lapangan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PJOK-02', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Memperagakan gerak berirama, senam lantai, dan dasar bela diri secara aman', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PJOK-03', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Menyesuaikan strategi gerak dalam permainan target sederhana', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PJOK-04', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Menerapkan aturan dan sikap sportif dalam permainan beregu', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PJOK-05', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Bergaya Hidup Aktif', 'Menjelaskan manfaat aktivitas jasmani rutin dan faktor yang memotivasi bergerak', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PJOK-06', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Mengidentifikasi risiko kesehatan dari kebiasaan kurang bergerak', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PJOK-07', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Memilih makanan bergizi seimbang sesuai kebutuhan aktivitas sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-PJOK-08', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Mempraktikkan penanganan cedera ringan sesuai arahan guru', 'BSKAP No. 046/H/KR/2025'],

            [4, '4-SR-01', 1, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Mengidentifikasi unsur rupa dan prinsip desain pada benda serta karya seni', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SR-02', 1, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Menguji berbagai bahan dan teknik untuk menghasilkan tekstur berbeda', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SR-03', 1, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Membuat karya dua dimensi berdasarkan pengalaman atau pengamatan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SR-04', 1, 'Seni Budaya', 'Seni Rupa · Merefleksikan', 'Memberi tanggapan santun terhadap karya diri dan teman', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SR-05', 2, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Menjelaskan hubungan warna, bentuk, dan komposisi dalam karya rupa', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SR-06', 2, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Merencanakan proses pembuatan karya sesuai alat dan bahan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SR-07', 2, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Membuat karya tiga dimensi sederhana yang menampilkan gagasan pribadi', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SR-08', 2, 'Seni Budaya', 'Seni Rupa · Berdampak', 'Menjelaskan harapan atau perasaan yang disampaikan melalui karya', 'BSKAP No. 046/H/KR/2025'],

            [4, '4-SM-01', 1, 'Seni Budaya', 'Seni Musik · Mengalami', 'Mengidentifikasi nada, pola irama, dan melodi dalam lagu sederhana', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SM-02', 1, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Memainkan pola irama atau melodi sederhana dengan alat yang tersedia', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SM-03', 1, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Menyusun variasi bunyi untuk mengiringi lagu pilihan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SM-04', 1, 'Seni Budaya', 'Seni Musik · Merefleksikan', 'Memberikan umpan balik penampilan musik menggunakan istilah dasar musik', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SM-05', 2, 'Seni Budaya', 'Seni Musik · Mengalami', 'Mengenali karakter alat musik daerah dan cara menghasilkan bunyinya', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SM-06', 2, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Mempraktikkan teknik dasar memainkan alat musik dengan tepat', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SM-07', 2, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Menampilkan kreasi musik sederhana bersama kelompok', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-SM-08', 2, 'Seni Budaya', 'Seni Musik · Berdampak', 'Menunjukkan sikap menghargai karya musik dan penampilan teman', 'BSKAP No. 046/H/KR/2025'],

            [4, '4-ST-01', 1, 'Seni Budaya', 'Seni Tari · Mengalami', 'Mengidentifikasi unsur tenaga, ruang, dan waktu dalam tari daerah', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-ST-02', 1, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Mempraktikkan gerak tari dengan perubahan tempo dan arah', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-ST-03', 1, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Menyusun rangkaian gerak tari berdasarkan tema sederhana', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-ST-04', 1, 'Seni Budaya', 'Seni Tari · Merefleksikan', 'Memberikan tanggapan santun terhadap penampilan tari sendiri dan teman', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-ST-05', 2, 'Seni Budaya', 'Seni Tari · Mengalami', 'Mengamati properti dan pola lantai dalam pertunjukan tari', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-ST-06', 2, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Menggunakan properti sederhana sesuai fungsi dan keselamatan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-ST-07', 2, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Menampilkan tari kelompok dengan gerak yang kompak', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-ST-08', 2, 'Seni Budaya', 'Seni Tari · Berdampak', 'Menunjukkan sikap percaya diri dan menghargai budaya melalui tari', 'BSKAP No. 046/H/KR/2025'],

            [4, '4-STE-01', 1, 'Seni Budaya', 'Seni Teater · Mengalami', 'Mengidentifikasi peran, karakter, dan alur dalam cerita sederhana', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-STE-02', 1, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Mempraktikkan ekspresi, vokal, dan gerak untuk membangun tokoh', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-STE-03', 1, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Menyusun dialog serta adegan pendek dari cerita yang dikenal', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-STE-04', 1, 'Seni Budaya', 'Seni Teater · Merefleksikan', 'Menilai kesesuaian ekspresi dengan karakter yang dimainkan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-STE-05', 2, 'Seni Budaya', 'Seni Teater · Mengalami', 'Mengamati penggunaan properti dan ruang dalam pertunjukan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-STE-06', 2, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Menyiapkan properti yang aman dan sesuai peran', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-STE-07', 2, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Menampilkan lakon sederhana dengan pembagian peran', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-STE-08', 2, 'Seni Budaya', 'Seni Teater · Berdampak', 'Menghargai pendapat dan kontribusi teman selama latihan teater', 'BSKAP No. 046/H/KR/2025'],

            [4, '4-BIG-01', 1, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Memahami dan merespons percakapan pendek tentang kegiatan sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIG-02', 1, 'Bahasa Inggris', 'Membaca-Memirsa', 'Menemukan informasi sederhana dalam teks bergambar tentang rumah dan sekolah', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIG-03', 1, 'Bahasa Inggris', 'Menulis-Mempresentasikan', 'Menulis kalimat pendek untuk mendeskripsikan benda atau orang', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIG-04', 1, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Menggunakan ungkapan sederhana untuk menyatakan kesukaan dan ketidaksukaan', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIG-05', 2, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Menanyakan dan menjawab waktu atau aktivitas harian secara sederhana', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIG-06', 2, 'Bahasa Inggris', 'Membaca-Memirsa', 'Memahami pesan dari teks pendek atau poster sederhana', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIG-07', 2, 'Bahasa Inggris', 'Menulis-Mempresentasikan', 'Membuat teks pendek tentang rutinitas sehari-hari dengan contoh', 'BSKAP No. 046/H/KR/2025'],
            [4, '4-BIG-08', 2, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Menyampaikan informasi sederhana tentang lokasi atau arah dengan bantuan gambar', 'BSKAP No. 046/H/KR/2025'],

            // =========================================================================
            // KELAS 5 • FASE C (96 butir)
            // =========================================================================
            [5, '5-PAI-01', 1, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Membaca dan menulis huruf hijaiah bersambung serta menjelaskan pesan surah pendek pilihan', 'BKPDM No. 020 Tahun 2026'],
            [5, '5-PAI-02', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menjelaskan iman kepada hari akhir dan menunjukkan perilaku bertanggung jawab', 'BKPDM No. 020 Tahun 2026'],
            [5, '5-PAI-03', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akhlak', 'Membiasakan berdoa dan bertawakal kepada Allah Swt. dalam berbagai kegiatan', 'BKPDM No. 020 Tahun 2026'],
            [5, '5-PAI-04', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Menjelaskan dan mempraktikkan ketentuan puasa wajib serta puasa sunah sesuai kemampuan', 'BKPDM No. 020 Tahun 2026'],
            [5, '5-PAI-05', 2, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Menjelaskan pesan hadis tentang berbuat baik kepada orang tua, guru, dan teman', 'BKPDM No. 020 Tahun 2026'],
            [5, '5-PAI-06', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menjelaskan makna beberapa asmaulhusna dan penerapannya dalam kehidupan', 'BKPDM No. 020 Tahun 2026'],
            [5, '5-PAI-07', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Membedakan makanan dan minuman halal serta haram berdasarkan contoh sehari-hari', 'BKPDM No. 020 Tahun 2026'],
            [5, '5-PAI-08', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Sejarah Peradaban Islam', 'Menceritakan peristiwa penting kehidupan Nabi Muhammad saw. pada periode Madinah', 'BKPDM No. 020 Tahun 2026'],

            [5, '5-PP-01', 1, 'Pendidikan Pancasila', 'Pancasila', 'Menjelaskan urutan peristiwa penting sejarah kelahiran Pancasila', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PP-02', 1, 'Pendidikan Pancasila', 'Pancasila', 'Menghubungkan nilai antarsila Pancasila sebagai satu kesatuan yang utuh', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PP-03', 1, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Mengidentifikasi norma, hak, dan kewajiban dalam kehidupan sebagai warga negara', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PP-04', 1, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Menyajikan contoh perilaku menjaga keberagaman budaya di lingkungan sekitar', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PP-05', 2, 'Pendidikan Pancasila', 'Pancasila', 'Meneladani sikap para perumus Pancasila melalui kegiatan nyata di masyarakat', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PP-06', 2, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Mengenali isi pokok Pembukaan UUD Negara Republik Indonesia Tahun 1945', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PP-07', 2, 'Pendidikan Pancasila', 'NKRI', 'Menjelaskan kabupaten/kota dan provinsi tempat tinggal sebagai bagian dari NKRI', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PP-08', 2, 'Pendidikan Pancasila', 'NKRI', 'Menunjukkan perilaku gotong royong untuk memperkuat persatuan di sekolah', 'BSKAP No. 046/H/KR/2025'],

            [5, '5-BIN-01', 1, 'Bahasa Indonesia', 'Menyimak', 'Menganalisis informasi penting dan hubungan antargagasan dalam teks yang didengar', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIN-02', 1, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Menganalisis isi, nilai, dan informasi dari teks sastra serta nonsastra', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIN-03', 1, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Mempresentasikan gagasan dari bacaan secara efektif dan santun', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIN-04', 1, 'Bahasa Indonesia', 'Menulis', 'Menulis teks laporan hasil pengamatan dengan kalimat kompleks yang jelas', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIN-05', 2, 'Bahasa Indonesia', 'Menyimak', 'Menjelaskan pesan tersurat dan tersirat dari teks sastra yang didengarkan', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIN-06', 2, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Membandingkan informasi dari dua bacaan atau tayangan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIN-07', 2, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Menyampaikan perasaan dan pendapat berdasarkan fakta dengan bahasa kreatif', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIN-08', 2, 'Bahasa Indonesia', 'Menulis', 'Menulis teks narasi atau puisi sederhana menggunakan kosakata denotatif dan konotatif', 'BSKAP No. 046/H/KR/2025'],

            [5, '5-MTK-01', 1, 'Matematika', 'Bilangan', 'Membaca, menulis, dan membandingkan bilangan cacah sampai 1.000.000', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-MTK-02', 1, 'Matematika', 'Bilangan', 'Menyelesaikan operasi hitung bilangan cacah sampai 100.000 dalam soal kontekstual', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-MTK-03', 1, 'Matematika', 'Bilangan', 'Menentukan KPK dan FPB serta menggunakannya dalam pemecahan masalah', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-MTK-04', 1, 'Matematika', 'Bilangan', 'Membandingkan dan mengurutkan pecahan biasa, campuran, dan desimal sederhana', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-MTK-05', 2, 'Matematika', 'Bilangan', 'Menyelesaikan penjumlahan serta pengurangan pecahan dengan penyebut berbeda', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-MTK-06', 2, 'Matematika', 'Pengukuran', 'Menentukan keliling dan luas segitiga, segiempat, dan segi banyak sederhana', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-MTK-07', 2, 'Matematika', 'Geometri', 'Mengenali sifat kubus, balok, dan tampak depan, samping, serta atas bangun ruang', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-MTK-08', 2, 'Matematika', 'Analisis Data dan Peluang', 'Menyajikan dan menganalisis data dalam tabel frekuensi atau diagram batang', 'BSKAP No. 046/H/KR/2025'],

            [5, '5-IPAS-01', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menjelaskan sistem organ tubuh manusia dan cara menjaga kesehatannya', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-IPAS-02', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menganalisis hubungan komponen biotik dan abiotik dalam ekosistem', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-IPAS-03', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menjelaskan sifat bunyi dan cahaya melalui percobaan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-IPAS-04', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Mengidentifikasi sumber energi dan merancang tindakan penghematan energi', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-IPAS-05', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menjelaskan letak geografis Indonesia dengan membaca peta konvensional atau digital', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-IPAS-06', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Mengidentifikasi perjuangan pahlawan di lingkungan sekitar', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-IPAS-07', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Mengkaji keragaman budaya dan kearifan lokal serta cara melestarikannya', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-IPAS-08', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menyajikan hasil penyelidikan sederhana menggunakan data, gambar, dan simpulan', 'BSKAP No. 046/H/KR/2025'],

            [5, '5-PJOK-01', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan keterampilan gerak dalam berbagai jenis permainan dan olahraga', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PJOK-02', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Menyesuaikan strategi gerak saat menghadapi situasi permainan yang berbeda', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PJOK-03', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Menjelaskan efektivitas strategi sederhana dalam kerja tim', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PJOK-04', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Bergaya Hidup Aktif', 'Menjelaskan pengaruh aktivitas jasmani teratur terhadap kesehatan', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PJOK-05', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Mempraktikkan rangkaian senam dan gerak berirama secara terkoordinasi', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PJOK-06', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Mengusulkan modifikasi aturan permainan agar semua teman dapat berpartisipasi', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PJOK-07', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Menghubungkan kebiasaan hidup dengan risiko kesehatan serta pencegahannya', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-PJOK-08', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Menjelaskan informasi gizi sederhana pada kemasan makanan', 'BSKAP No. 046/H/KR/2025'],

            [5, '5-SR-01', 1, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Menjelaskan unsur rupa dan prinsip desain pada karya seni di lingkungan', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SR-02', 1, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Memilih alat, bahan, serta teknik yang sesuai dengan gagasan karya', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SR-03', 1, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Membuat karya dua dimensi yang menunjukkan hasil pengamatan lingkungan', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SR-04', 1, 'Seni Budaya', 'Seni Rupa · Merefleksikan', 'Mengevaluasi hasil karya berdasarkan gagasan, teknik, dan kerapian', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SR-05', 2, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Mengamati karya seni daerah dan menjelaskan ciri visualnya', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SR-06', 2, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Mengembangkan rancangan karya dengan pertimbangan fungsi dan estetika', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SR-07', 2, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Membuat karya tiga dimensi dari bahan lokal atau daur ulang', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SR-08', 2, 'Seni Budaya', 'Seni Rupa · Berdampak', 'Menghasilkan karya yang menyampaikan pesan positif bagi lingkungan', 'BSKAP No. 046/H/KR/2025'],

            [5, '5-SM-01', 1, 'Seni Budaya', 'Seni Musik · Mengalami', 'Mengidentifikasi unsur nada, irama, dan melodi pada karya musik', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SM-02', 1, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Memainkan pola ritmis atau melodis dengan teknik yang sesuai', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SM-03', 1, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Mengembangkan iringan sederhana untuk lagu daerah atau lagu anak', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SM-04', 1, 'Seni Budaya', 'Seni Musik · Merefleksikan', 'Menilai kekompakan dan ketepatan irama dalam penampilan kelompok', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SM-05', 2, 'Seni Budaya', 'Seni Musik · Mengalami', 'Menjelaskan karakter alat musik ritmis dan melodis', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SM-06', 2, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Melatih bagian musik secara mandiri maupun berkelompok', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SM-07', 2, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Menyajikan karya musik sederhana dengan variasi tempo atau dinamika', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-SM-08', 2, 'Seni Budaya', 'Seni Musik · Berdampak', 'Menunjukkan apresiasi dan tanggung jawab dalam kegiatan bermusik', 'BSKAP No. 046/H/KR/2025'],

            [5, '5-ST-01', 1, 'Seni Budaya', 'Seni Tari · Mengalami', 'Mengamati ragam gerak tari tradisi dan unsur pendukungnya', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-ST-02', 1, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Menjelaskan hubungan gerak, ruang, waktu, dan tenaga dalam tari', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-ST-03', 1, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Merancang rangkaian gerak berdasarkan inspirasi tari daerah', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-ST-04', 1, 'Seni Budaya', 'Seni Tari · Merefleksikan', 'Mengevaluasi ketepatan gerak dan kekompakan latihan tari', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-ST-05', 2, 'Seni Budaya', 'Seni Tari · Mengalami', 'Mengidentifikasi fungsi musik dan properti dalam pertunjukan tari', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-ST-06', 2, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Mengembangkan variasi pola lantai dan perpindahan posisi', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-ST-07', 2, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Menampilkan karya tari kelompok dengan tema yang disepakati', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-ST-08', 2, 'Seni Budaya', 'Seni Tari · Berdampak', 'Menunjukkan kepedulian terhadap pelestarian tari tradisi', 'BSKAP No. 046/H/KR/2025'],

            [5, '5-STE-01', 1, 'Seni Budaya', 'Seni Teater · Mengalami', 'Mengidentifikasi unsur tokoh, konflik, alur, dan latar dalam lakon', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-STE-02', 1, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Melatih ekspresi, artikulasi, dan gerak sesuai karakter tokoh', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-STE-03', 1, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Menyusun naskah dialog pendek bertema kehidupan sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-STE-04', 1, 'Seni Budaya', 'Seni Teater · Merefleksikan', 'Mengevaluasi penampilan berdasarkan kejelasan dialog dan kerja sama', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-STE-05', 2, 'Seni Budaya', 'Seni Teater · Mengalami', 'Mengamati bentuk pertunjukan teater tradisional atau modern sederhana', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-STE-06', 2, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Merancang penggunaan properti dan tata ruang sederhana', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-STE-07', 2, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Memainkan lakon pendek dengan pembagian peran yang jelas', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-STE-08', 2, 'Seni Budaya', 'Seni Teater · Berdampak', 'Menunjukkan sikap percaya diri dan tanggung jawab dalam pementasan', 'BSKAP No. 046/H/KR/2025'],

            [5, '5-BIG-01', 1, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Memahami informasi utama dari dialog pendek tentang kegiatan dan lingkungan', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIG-02', 1, 'Bahasa Inggris', 'Membaca-Memirsa', 'Mengidentifikasi gagasan utama dan rincian dalam teks pendek sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIG-03', 1, 'Bahasa Inggris', 'Menulis-Mempresentasikan', 'Menulis deskripsi singkat tentang orang, tempat, atau benda', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIG-04', 1, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Menyampaikan informasi sederhana tentang jadwal dan kebiasaan harian', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIG-05', 2, 'Bahasa Inggris', 'Membaca-Memirsa', 'Memahami urutan peristiwa dalam teks pendek bergambar', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIG-06', 2, 'Bahasa Inggris', 'Menulis-Mempresentasikan', 'Membuat teks pendek tentang pengalaman atau kegiatan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIG-07', 2, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Merespons pertanyaan tentang teks lisan menggunakan kalimat pendek', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-BIG-08', 2, 'Bahasa Inggris', 'Menulis-Mempresentasikan', 'Mempresentasikan deskripsi sederhana dengan dukungan gambar', 'BSKAP No. 046/H/KR/2025'],

            [5, '5-KKA-01', 1, 'Koding dan Kecerdasan Artifisial', 'Berpikir Komputasional', 'Menguraikan masalah sehari-hari menjadi langkah-langkah penyelesaian yang teratur', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-KKA-02', 1, 'Koding dan Kecerdasan Artifisial', 'Berpikir Komputasional', 'Menyusun instruksi logis menggunakan kata atau simbol untuk kegiatan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-KKA-03', 1, 'Koding dan Kecerdasan Artifisial', 'Literasi Digital', 'Menjelaskan manfaat dan dampak teknologi digital dalam kehidupan sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-KKA-04', 1, 'Koding dan Kecerdasan Artifisial', 'Literasi Digital', 'Mengidentifikasi data pribadi dan mempraktikkan cara menjaganya saat menggunakan internet', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-KKA-05', 2, 'Koding dan Kecerdasan Artifisial', 'Literasi dan Etika KA', 'Membedakan mesin cerdas dan mesin noncerdas melalui contoh sekitar', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-KKA-06', 2, 'Koding dan Kecerdasan Artifisial', 'Literasi dan Etika KA', 'Menjelaskan manfaat dan risiko sederhana penggunaan kecerdasan artifisial', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-KKA-07', 2, 'Koding dan Kecerdasan Artifisial', 'Pemanfaatan dan Pengembangan KA', 'Mengelompokkan benda berdasarkan ciri dan mengenali pola klasifikasi', 'BSKAP No. 046/H/KR/2025'],
            [5, '5-KKA-08', 2, 'Koding dan Kecerdasan Artifisial', 'Literasi Digital', 'Membuat konten digital sederhana berupa teks atau gambar secara bertanggung jawab', 'BSKAP No. 046/H/KR/2025'],

            // =========================================================================
            // KELAS 6 • FASE C (96 butir)
            // =========================================================================
            [6, '6-PAI-01', 1, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Menjelaskan isi surah pendek dan hadis tentang berbuat baik kepada sesama', 'BKPDM No. 020 Tahun 2026'],
            [6, '6-PAI-02', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akidah', 'Menjelaskan iman kepada qada dan qadar serta menunjukkan sikap ikhtiar dan tawakal', 'BKPDM No. 020 Tahun 2026'],
            [6, '6-PAI-03', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akhlak', 'Menerapkan akhlak baik kepada teman, tetangga, dan pemeluk agama lain', 'BKPDM No. 020 Tahun 2026'],
            [6, '6-PAI-04', 1, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Menjelaskan ketentuan zakat, infak, dan sedekah serta menyajikan contoh penerapannya', 'BKPDM No. 020 Tahun 2026'],
            [6, '6-PAI-05', 2, 'Pendidikan Agama Islam dan Budi Pekerti', "Al-Qur'an Hadis", 'Membaca dan menulis penggalan ayat atau hadis pilihan dengan benar sesuai kemampuan', 'BKPDM No. 020 Tahun 2026'],
            [6, '6-PAI-06', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Akhlak', 'Menunjukkan kepedulian terhadap hewan dan tumbuhan sebagai wujud akhlak terpuji', 'BKPDM No. 020 Tahun 2026'],
            [6, '6-PAI-07', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Fikih', 'Menjelaskan pengertian wakaf dan membedakannya dari zakat, infak, dan sedekah', 'BKPDM No. 020 Tahun 2026'],
            [6, '6-PAI-08', 2, 'Pendidikan Agama Islam dan Budi Pekerti', 'Sejarah Peradaban Islam', 'Menceritakan keteladanan khulafaurasyidin dan menghubungkannya dengan kehidupan sehari-hari', 'BKPDM No. 020 Tahun 2026'],

            [6, '6-PP-01', 1, 'Pendidikan Pancasila', 'Pancasila', 'Menguraikan makna Pancasila sebagai dasar negara dan pandangan hidup bangsa', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PP-02', 1, 'Pendidikan Pancasila', 'Pancasila', 'Menjelaskan keterkaitan kelima sila dan penerapannya dalam pengambilan keputusan', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PP-03', 1, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Mempraktikkan musyawarah untuk menyusun kesepakatan kelas yang adil', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PP-04', 1, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Mengidentifikasi cara menghormati dan melestarikan keberagaman budaya daerah', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PP-05', 2, 'Pendidikan Pancasila', 'UUD NRI Tahun 1945', 'Menerapkan norma, hak, dan kewajiban sebagai anggota masyarakat secara bertanggung jawab', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PP-06', 2, 'Pendidikan Pancasila', 'Bhinneka Tunggal Ika', 'Menyajikan gagasan sederhana untuk menjaga tradisi dan budaya dalam keberagaman', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PP-07', 2, 'Pendidikan Pancasila', 'NKRI', 'Menghubungkan wilayah kabupaten/kota dan provinsi dengan kesatuan wilayah NKRI', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PP-08', 2, 'Pendidikan Pancasila', 'NKRI', 'Merancang kegiatan gotong royong sebagai wujud menjaga persatuan dan bela negara', 'BSKAP No. 046/H/KR/2025'],

            [6, '6-BIN-01', 1, 'Bahasa Indonesia', 'Menyimak', 'Menganalisis informasi, alasan, dan simpulan dari paparan lisan', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIN-02', 1, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Menelaah informasi serta nilai dalam teks visual dan audiovisual', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIN-03', 1, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Menyampaikan gagasan dan tanggapan berdasarkan bukti secara runtut serta santun', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIN-04', 1, 'Bahasa Indonesia', 'Menulis', 'Menulis teks eksplanasi atau laporan berdasarkan hasil pengamatan dan sumber tepercaya', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIN-05', 2, 'Bahasa Indonesia', 'Menyimak', 'Menganalisis isi cerita dan menghubungkan pesan dengan pengalaman sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIN-06', 2, 'Bahasa Indonesia', 'Membaca dan Memirsa', 'Menyimpulkan serta membandingkan informasi dari berbagai teks sederhana', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIN-07', 2, 'Bahasa Indonesia', 'Berbicara dan Mempresentasikan', 'Mempresentasikan karya sastra atau hasil diskusi dengan bahasa yang menarik', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIN-08', 2, 'Bahasa Indonesia', 'Menulis', 'Menulis teks argumentasi sederhana dan karya kreatif menggunakan ejaan serta kosakata yang tepat', 'BSKAP No. 046/H/KR/2025'],

            [6, '6-MTK-01', 1, 'Matematika', 'Bilangan', 'Menyelesaikan masalah operasi hitung bilangan cacah dan penggunaan uang', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-MTK-02', 1, 'Matematika', 'Bilangan', 'Menyelesaikan perkalian serta pembagian pecahan dengan bilangan asli', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-MTK-03', 1, 'Matematika', 'Aljabar', 'Menentukan nilai yang belum diketahui dan mengembangkan pola perkalian atau pembagian', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-MTK-04', 1, 'Matematika', 'Pengukuran', 'Menghitung keliling dan luas gabungan bangun datar serta durasi waktu', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-MTK-05', 2, 'Matematika', 'Aljabar', 'Menyelesaikan masalah rasio satuan dan proporsi dalam kehidupan sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-MTK-06', 2, 'Matematika', 'Pengukuran', 'Mengukur besar sudut dan menyelesaikan masalah sudut sederhana', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-MTK-07', 2, 'Matematika', 'Geometri', 'Mengonstruksi bangun ruang dan menentukan posisi pada peta berpetak', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-MTK-08', 2, 'Matematika', 'Analisis Data dan Peluang', 'Menganalisis data serta membandingkan kemungkinan kejadian dalam percobaan acak', 'BSKAP No. 046/H/KR/2025'],

            [6, '6-IPAS-01', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menganalisis interaksi antarmakhluk hidup dan dampak perubahan lingkungan pada ekosistem', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-IPAS-02', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menjelaskan tata surya serta hubungan rotasi dan revolusi bumi dengan gejala alam', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-IPAS-03', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menjelaskan pemanfaatan energi alternatif sebagai upaya menjaga lingkungan', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-IPAS-04', 1, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menjelaskan cara menjaga kesehatan organ tubuh berdasarkan pengetahuan ilmiah', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-IPAS-05', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menganalisis karakteristik geografis Indonesia dan pengaruhnya terhadap kehidupan masyarakat', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-IPAS-06', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menelaah keteladanan pahlawan serta nilai persatuan dalam sejarah setempat', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-IPAS-07', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menjelaskan kegiatan ekonomi masyarakat dan contoh penerapannya di lingkungan sekitar', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-IPAS-08', 2, 'Ilmu Pengetahuan Alam dan Sosial (IPAS)', 'Pemahaman IPAS + Proses', 'Menyusun laporan penyelidikan dengan pertanyaan, prediksi, data, simpulan, dan refleksi', 'BSKAP No. 046/H/KR/2025'],

            [6, '6-PJOK-01', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Menerapkan variasi keterampilan gerak dalam permainan dengan situasi yang berubah', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PJOK-02', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Menguji strategi gerak dan menjelaskan pilihan strategi yang efektif', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PJOK-03', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Menjalankan peran dalam tim dengan sportivitas dan kepemimpinan', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PJOK-04', 1, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Bergaya Hidup Aktif', 'Mengidentifikasi anjuran aktivitas jasmani dan cara mengurangi kebiasaan duduk terlalu lama', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PJOK-05', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Terampil Bergerak', 'Menampilkan rangkaian gerak kebugaran, senam, atau aktivitas ritmis dengan aman', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PJOK-06', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Belajar melalui Gerak', 'Merancang modifikasi permainan yang inklusif dan adil', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PJOK-07', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Menghubungkan kandungan gizi makanan dengan kebutuhan aktivitas jasmani', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-PJOK-08', 2, 'Pendidikan Jasmani, Olahraga, dan Kesehatan', 'Memilih Hidup yang Menyehatkan', 'Mempraktikkan prinsip pertolongan pertama pada cedera sesuai tingkat kemampuan', 'BSKAP No. 046/H/KR/2025'],

            [6, '6-SR-01', 1, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Menganalisis unsur rupa dan prinsip desain pada karya dua dan tiga dimensi', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SR-02', 1, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Merancang karya dengan mempertimbangkan alat, bahan, fungsi, dan keselamatan', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SR-03', 1, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Menghasilkan karya rupa yang mengekspresikan pengalaman dan gagasan pribadi', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SR-04', 1, 'Seni Budaya', 'Seni Rupa · Merefleksikan', 'Menilai proses dan hasil berkarya serta menyusun rencana perbaikan', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SR-05', 2, 'Seni Budaya', 'Seni Rupa · Mengalami', 'Mengapresiasi karya seni lokal berdasarkan unsur dan pesan visualnya', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SR-06', 2, 'Seni Budaya', 'Seni Rupa · Berpikir dan Bekerja Artistik', 'Mengembangkan teknik yang telah dikuasai untuk menyelesaikan karya', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SR-07', 2, 'Seni Budaya', 'Seni Rupa · Menciptakan', 'Membuat karya seni yang merespons isu sederhana di lingkungan sekitar', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SR-08', 2, 'Seni Budaya', 'Seni Rupa · Berdampak', 'Mempresentasikan pesan karya dan manfaatnya bagi orang lain', 'BSKAP No. 046/H/KR/2025'],

            [6, '6-SM-01', 1, 'Seni Budaya', 'Seni Musik · Mengalami', 'Menganalisis penerapan unsur nada, irama, dan melodi pada karya musik sederhana', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SM-02', 1, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Mempraktikkan teknik bermain alat musik untuk mendukung ansambel sederhana', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SM-03', 1, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Menyusun pola irama dan melodi pendek secara kreatif', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SM-04', 1, 'Seni Budaya', 'Seni Musik · Merefleksikan', 'Mengevaluasi proses latihan serta hasil penampilan musik', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SM-05', 2, 'Seni Budaya', 'Seni Musik · Mengalami', 'Membandingkan karakter karya musik daerah dan karya musik lain yang dikenal', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SM-06', 2, 'Seni Budaya', 'Seni Musik · Berpikir dan Bekerja Artistik', 'Menyesuaikan tempo, dinamika, dan kekompakan saat bermain musik', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SM-07', 2, 'Seni Budaya', 'Seni Musik · Menciptakan', 'Menampilkan kreasi musik kelompok berdasarkan gagasan bersama', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-SM-08', 2, 'Seni Budaya', 'Seni Musik · Berdampak', 'Menjelaskan manfaat bermusik bagi ekspresi diri dan kerja sama', 'BSKAP No. 046/H/KR/2025'],

            [6, '6-ST-01', 1, 'Seni Budaya', 'Seni Tari · Mengalami', 'Menjelaskan ciri gerak dan unsur pendukung berbagai tari tradisi', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-ST-02', 1, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Mengolah unsur ruang, waktu, dan tenaga untuk memperkuat ekspresi tari', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-ST-03', 1, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Menyusun rancangan karya tari sederhana berdasarkan budaya setempat', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-ST-04', 1, 'Seni Budaya', 'Seni Tari · Merefleksikan', 'Menilai proses penciptaan dan penampilan tari menggunakan kriteria sederhana', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-ST-05', 2, 'Seni Budaya', 'Seni Tari · Mengalami', 'Membandingkan penggunaan pola lantai dan properti pada tari yang diamati', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-ST-06', 2, 'Seni Budaya', 'Seni Tari · Berpikir dan Bekerja Artistik', 'Menyesuaikan gerak, iringan, dan formasi dalam latihan kelompok', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-ST-07', 2, 'Seni Budaya', 'Seni Tari · Menciptakan', 'Menampilkan tari kreasi dengan tema, urutan gerak, dan ekspresi yang jelas', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-ST-08', 2, 'Seni Budaya', 'Seni Tari · Berdampak', 'Menyampaikan nilai positif tari bagi identitas budaya dan kerja sama', 'BSKAP No. 046/H/KR/2025'],

            [6, '6-STE-01', 1, 'Seni Budaya', 'Seni Teater · Mengalami', 'Menjelaskan hubungan tokoh, konflik, alur, dan pesan dalam cerita drama', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-STE-02', 1, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Mengembangkan karakter melalui olah suara, gerak, dan ekspresi', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-STE-03', 1, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Menulis serta mengembangkan naskah drama singkat bertema lingkungan atau persahabatan', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-STE-04', 1, 'Seni Budaya', 'Seni Teater · Merefleksikan', 'Menilai kekuatan dan kelemahan pementasan berdasarkan kriteria sederhana', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-STE-05', 2, 'Seni Budaya', 'Seni Teater · Mengalami', 'Membandingkan cara penyajian beberapa pertunjukan teater yang diamati', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-STE-06', 2, 'Seni Budaya', 'Seni Teater · Berpikir dan Bekerja Artistik', 'Mengelola latihan, properti, dan ruang pertunjukan secara bertanggung jawab', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-STE-07', 2, 'Seni Budaya', 'Seni Teater · Menciptakan', 'Menampilkan pementasan drama sederhana dengan kerja sama kelompok', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-STE-08', 2, 'Seni Budaya', 'Seni Teater · Berdampak', 'Menjelaskan pesan positif yang disampaikan melalui pertunjukan teater', 'BSKAP No. 046/H/KR/2025'],

            [6, '6-BIG-01', 1, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Menangkap alur informasi dari dialog sederhana tentang kehidupan sehari-hari', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIG-02', 1, 'Bahasa Inggris', 'Membaca-Memirsa', 'Menemukan gagasan utama dan informasi rinci dalam teks pendek', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIG-03', 1, 'Bahasa Inggris', 'Menulis-Mempresentasikan', 'Menulis paragraf pendek tentang kegiatan, tempat, atau pengalaman', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIG-04', 1, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Menceritakan aktivitas sehari-hari menggunakan kalimat sederhana yang runtut', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIG-05', 2, 'Bahasa Inggris', 'Membaca-Memirsa', 'Membandingkan informasi dari dua teks pendek atau tayangan sederhana', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIG-06', 2, 'Bahasa Inggris', 'Menulis-Mempresentasikan', 'Menulis pesan atau petunjuk singkat sesuai konteks', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIG-07', 2, 'Bahasa Inggris', 'Menyimak-Berbicara', 'Menyampaikan pendapat sederhana tentang topik yang dikenal', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-BIG-08', 2, 'Bahasa Inggris', 'Menulis-Mempresentasikan', 'Mempresentasikan informasi singkat dengan teks dan gambar pendukung', 'BSKAP No. 046/H/KR/2025'],

            [6, '6-KKA-01', 1, 'Koding dan Kecerdasan Artifisial', 'Berpikir Komputasional', 'Menyusun dan menguji urutan instruksi untuk menyelesaikan masalah sederhana', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-KKA-02', 1, 'Koding dan Kecerdasan Artifisial', 'Berpikir Komputasional', 'Memperbaiki langkah instruksi yang kurang logis atau tidak menghasilkan tujuan', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-KKA-03', 1, 'Koding dan Kecerdasan Artifisial', 'Literasi Digital', 'Menggunakan internet secara aman serta menghargai privasi dan hak orang lain', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-KKA-04', 1, 'Koding dan Kecerdasan Artifisial', 'Literasi Digital', 'Membuat dan membagikan konten digital sederhana dengan memperhatikan etika', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-KKA-05', 2, 'Koding dan Kecerdasan Artifisial', 'Literasi dan Etika KA', 'Menjelaskan perbedaan cara manusia dan komputer mengenali informasi', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-KKA-06', 2, 'Koding dan Kecerdasan Artifisial', 'Literasi dan Etika KA', 'Menunjukkan sikap empati dan tanggung jawab saat memanfaatkan teknologi KA', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-KKA-07', 2, 'Koding dan Kecerdasan Artifisial', 'Pemanfaatan dan Pengembangan KA', 'Menyimulasikan cara sistem KA mengenali pola dari contoh data atau benda konkret', 'BSKAP No. 046/H/KR/2025'],
            [6, '6-KKA-08', 2, 'Koding dan Kecerdasan Artifisial', 'Pemanfaatan dan Pengembangan KA', 'Menjelaskan bahwa hasil prediksi sistem KA dapat berubah sesuai masukan yang diberikan', 'BSKAP No. 046/H/KR/2025'],
        ];

        $out = [];
        foreach ($defs as $d) {
            $kelas = (int)$d[0];
            $fase = ($kelas <= 2) ? 'Fase A' : (($kelas <= 4) ? 'Fase B' : 'Fase C');
            $out[] = [
                'kode_tp' => $d[1],
                'fase' => $fase,
                'tingkat_kelas' => $kelas,
                'semester' => (int)$d[2],
                'nama_mapel' => $d[3],
                'elemen' => $d[4],
                'capaian_pembelajaran' => bank_tp_cp_lookup($fase, $d[4]),
                'tujuan_pembelajaran' => $d[5],
                'acuan_regulasi' => $d[6],
            ];
        }
        return $out;
    }
}

if (!function_exists('bank_tp_mulok_sunda_rows')) {
    /**
     * 36 butir pelengkap Muatan Lokal Bahasa Sunda SD (Kelas 1–6, Semester 1 & 2) untuk wilayah Jawa Barat.
     */
    function bank_tp_mulok_sunda_rows(): array
    {
        $spec = [
            1 => [
                1 => [
                    ['Ngaregepkeun', 'Memahami kosakata sapaan sopan (tatakrama) dalam Bahasa Sunda di rumah dan sekolah'],
                    ['Nyarita', 'Menyebutkan nama anggota tubuh dan memperkenalkan diri dalam Bahasa Sunda sederhana'],
                    ['Maca jeung Nulis', 'Membaca dan menyalin kosakata benda di sekolah dalam Bahasa Sunda dengan ejaan benar'],
                ],
                2 => [
                    ['Ngaregepkeun', 'Menyimak dan menirukan kakawihan barudak serta memahami pesan cerita rakyat Sunda sederhana'],
                    ['Nyarita', 'Mengungkapkan kalimat permohonan izin dan ucapan terima kasih (hatur nuhun) dengan sopan'],
                    ['Maca jeung Nulis', 'Membaca kalimat pendek serta menulis nama-nama anggota keluarga dalam Bahasa Sunda'],
                ],
            ],
            2 => [
                1 => [
                    ['Ngaregepkeun', 'Menyimak teks paguneman sederhana serta mengenal nilai kesantunan berbahasa Sunda'],
                    ['Nyarita', 'Mempraktikkan percakapan pendek bertema kegiatan di sekolah menggunakan undak-usuk basa sederhana'],
                    ['Maca jeung Nulis', 'Membaca wacana pendek berbahasa Sunda dan menyalin kalimat dengan tanda baca tepat'],
                ],
                2 => [
                    ['Ngaregepkeun', 'Memahami isi bacaan sederhana bertema menjaga kebersihan lingkungan dalam Bahasa Sunda'],
                    ['Nyarita', 'Menyebutkan nama hewan, tumbuhan, dan pekerjaan rumah tangga dalam Bahasa Sunda dengan lancar'],
                    ['Maca jeung Nulis', 'Menulis kalimat sederhana tentang kegiatan sehari-hari dalam Bahasa Sunda dengan rapi'],
                ],
            ],
            3 => [
                1 => [
                    ['Ngaregepkeun', 'Memahami pesan moral pada pupuh atawa sajak sederhana berbahasa Sunda tentang alam sekitar'],
                    ['Nyarita', 'Menceritakan pengalaman kegiatan kerja bakti atau lingkungan sekolah dengan basa Sunda yang sopan'],
                    ['Maca jeung Nulis', 'Membaca lancar wacana pendek berbahasa Sunda serta melengkapi kalimat dengan kecap rundayan dasar'],
                ],
                2 => [
                    ['Ngaregepkeun', 'Menyimak dan menjelaskan amanat dongeng atau carita pondok Sunda dengan bahasa sendiri'],
                    ['Nyarita', 'Bercerita tentang kegiatan akhir pekan atau adat Sunda sekitar dengan pilihan kata yang tepat'],
                    ['Maca jeung Nulis', 'Menulis ringkasan dongeng pendek dan menjawab pertanyaan bacaan dalam Bahasa Sunda dengan benar'],
                ],
            ],
            4 => [
                1 => [
                    ['Ngaregepkeun', 'Mengidentifikasi tokoh, watak, dan amanat dari carita rakyat atau dongeng Sunda yang disimak'],
                    ['Nyarita', 'Mempraktikkan paguneman sopan dengan guru atau orang tua menggunakan ragam basa Sunda hormat'],
                    ['Maca jeung Nulis', 'Membaca sajak Sunda dengan ekspresi tepat dan menulis puisi pendek berbahasa Sunda'],
                ],
                2 => [
                    ['Ngaregepkeun', 'Menyimak bacaan tentang seni budaya serta permainan tradisional daerah Sunda'],
                    ['Nyarita', 'Menceritakan cara bermain kaulinan barudak daerah Sunda secara runtut dan jelas'],
                    ['Maca jeung Nulis', 'Menulis karangan pendek bertema melestarikan budaya daerah Sunda dengan ejaan rapi'],
                ],
            ],
            5 => [
                1 => [
                    ['Ngaregepkeun', 'Memahami isi dan amanat kawih maupun carita pondok bertema lingkungan alam Sunda'],
                    ['Nyarita', 'Mempresentasikan ringkasan kegiatan masyarakat menggunakan undak-usuk basa Sunda yang tepat'],
                    ['Maca jeung Nulis', 'Membaca dan menulis karangan deskripsi tentang kearifan lokal tatar Sunda'],
                ],
                2 => [
                    ['Ngaregepkeun', 'Menyimak isi warta berita dan kisah kepahlawanan tokoh daerah Sunda dengan cermat'],
                    ['Nyarita', 'Melakukan wawancara sederhana dengan warga sekolah menggunakan ragam basa Sunda yang sopan'],
                    ['Maca jeung Nulis', 'Membaca wacana deskriptif budaya Sunda dan menulis ringkasan dengan ejaan yang tepat'],
                ],
            ],
            6 => [
                1 => [
                    ['Ngaregepkeun', 'Memahami struktur bagian bubuka, eusi, dan panutup pada teks biantara berbahasa Sunda'],
                    ['Nyarita', 'Menyampaikan pidato (biantara) singkat bertema perpisahan atau cinta lingkungan dengan bahasa santun'],
                    ['Maca jeung Nulis', 'Menulis kerangka dan naskah biantara singkat dalam Bahasa Sunda sesuai kaidah tata bahasa'],
                ],
                2 => [
                    ['Ngaregepkeun', 'Menyimak teks artikel berbahasa Sunda tentang menjaga budaya daerah di era perkembangan teknologi'],
                    ['Nyarita', 'Mempraktikkan peran pembawa acara sederhana atau berdiskusi tentang kesenian Sunda dengan santun'],
                    ['Maca jeung Nulis', 'Menulis karangan pengalaman pribadi selama di sekolah dasar menggunakan Bahasa Sunda baku dan sopan'],
                ],
            ],
        ];

        $rows = [];
        foreach ($spec as $kelas => $sems) {
            $fase = ($kelas <= 2) ? 'Fase A' : (($kelas <= 4) ? 'Fase B' : 'Fase C');
            $fCode = str_replace('Fase ', 'F', $fase);
            foreach ($sems as $sem => $entries) {
                foreach ($entries as $idx => $e) {
                    $num = str_pad((string)($idx + 1), 2, '0', STR_PAD_LEFT);
                    $rows[] = [
                        'kode_tp' => "{$fCode}-K{$kelas}-S{$sem}-BSUN-{$num}",
                        'fase' => $fase,
                        'tingkat_kelas' => (int)$kelas,
                        'semester' => (int)$sem,
                        'nama_mapel' => 'Muatan Lokal Bahasa Sunda',
                        'elemen' => $e[0],
                        'capaian_pembelajaran' => bank_tp_cp_lookup($fase, $e[0]),
                        'tujuan_pembelajaran' => $e[1],
                        'acuan_regulasi' => 'Mulok Kurikulum Merdeka',
                    ];
                }
            }
        }
        return $rows;
    }
}

if (!function_exists('bank_tp_default_dataset')) {
    /**
     * Mengembalikan seluruh 548 butir CP & TP Kurikulum Merdeka SD bawaan
     * (512 butir Kelas 1–6 sesuai BSKAP 046/2025 & BKPDM 020/2026 + 36 butir Mulok Bahasa Sunda).
     */
    function bank_tp_default_dataset(): array
    {
        return array_merge(
            bank_tp_official_2026_rows(),
            bank_tp_mulok_sunda_rows()
        );
    }
}

if (!function_exists('seedDefaultCpTp')) {
    /**
     * Auto-seeder idempoten untuk menanam CP & TP Kurikulum Merdeka SD Kelas 1–6 ke tabel bank_tp.
     *
     * @param mysqli $conn       Koneksi MySQL aktif
     * @param bool   $forceReset True untuk memulihkan/memperbarui data bawaan tanpa menghapus TP kustom
     */
    function seedDefaultCpTp(mysqli $conn, bool $forceReset = false): int
    {
        $seedSig = 'seed_v2_' . (int)@filemtime(__FILE__) . '_' . (int)@filesize(__FILE__);
        if (!$forceReset && function_exists('app_schema_needs_migration') && !app_schema_needs_migration($conn, 'seed_cp_tp', $seedSig)) {
            return 0;
        }

        bank_tp_ensure_schema($conn);
        $dataset = bank_tp_default_dataset();
        $totalBuiltIn = count($dataset);

        if (!$forceReset) {
            try {
                $qc = @mysqli_query(
                    $conn,
                    "SELECT
                        COUNT(*) AS total_cnt,
                        SUM(CASE WHEN kode_tp IN (
                            '1-PAI-01','1-STE-08','2-PAI-01','2-STE-08',
                            '3-PAI-01','3-BIG-08','4-PAI-01','4-BIG-08',
                            '5-PAI-01','5-KKA-08','6-PAI-01','6-KKA-08'
                        ) AND acuan_regulasi <> '' THEN 1 ELSE 0 END) AS all_new_cnt,
                        SUM(CASE WHEN (kode_tp LIKE 'FA-%' OR kode_tp LIKE 'FB-%' OR kode_tp LIKE 'FC-%') AND kode_tp NOT LIKE '%-BSUN-%' THEN 1 ELSE 0 END) AS old_generic_cnt,
                        SUM(CASE WHEN acuan_regulasi = '' OR acuan_regulasi IS NULL THEN 1 ELSE 0 END) AS missing_acuan
                     FROM bank_tp WHERE is_custom = 0"
                );
                if ($qc && ($rc = mysqli_fetch_assoc($qc))) {
                    $totalCnt = (int)($rc['total_cnt'] ?? 0);
                    $allNewCnt = (int)($rc['all_new_cnt'] ?? 0);
                    $oldGenericCnt = (int)($rc['old_generic_cnt'] ?? 0);
                    $missingAcuan = (int)($rc['missing_acuan'] ?? 0);
                    if ($totalCnt >= $totalBuiltIn && $allNewCnt === 12 && $oldGenericCnt === 0 && $missingAcuan === 0) {
                        if (function_exists('app_schema_meta_set')) {
                            app_schema_meta_set($conn, 'seed_cp_tp', $seedSig);
                        }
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
            /* Hapus butir bawaan versi lama (FA/FB/FC non-BSUN) saat migrasi ke kode resmi 1/2/3/4/5/6-*-01..08 */
            @mysqli_query($conn, "DELETE FROM bank_tp WHERE is_custom = 0 AND (kode_tp LIKE 'FA-%' OR kode_tp LIKE 'FB-%' OR kode_tp LIKE 'FC-%') AND kode_tp NOT LIKE '%-BSUN-%'");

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
            if (function_exists('app_schema_meta_set')) {
                app_schema_meta_set($conn, 'seed_cp_tp', $seedSig);
            }
        } catch (Throwable $e) {
            @mysqli_rollback($conn);
            error_log('[seedDefaultCpTp] ' . $e->getMessage());
        }

        return $affected;
    }
}

if (!function_exists('bank_tp_canonical_mapel')) {
    /**
     * Memetakan nama mapel SICIBU (termasuk nama lama seperti PPKN/Penjaskes/B. Daerah/KKA)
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
        if (strpos($low, 'koding') !== false || strpos($low, 'kecerdasan') !== false || strpos($low, 'artifisial') !== false || $low === 'kka' || strpos($low, 'informatika') !== false) {
            return 'Koding dan Kecerdasan Artifisial';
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
