(function (global) {
    'use strict';

    function uid(prefix) {
        return (prefix || 'id') + '_' + Math.random().toString(36).slice(2, 8) + Date.now().toString(36).slice(-3);
    }

    const BACKDROP_THEMES = {
        malam_kabut: {
            top: '#040814',
            mid: '#0c1c36',
            bottom: '#02040a',
            glow: 'rgba(56, 189, 248, 0.22)',
            accent: '#38bdf8'
        },
        kelas_pagi: {
            top: '#0f2d4a',
            mid: '#1b4965',
            bottom: '#102a43',
            glow: 'rgba(250, 204, 21, 0.24)',
            accent: '#facc15'
        },
        senja_haru: {
            top: '#241338',
            mid: '#6b2d4d',
            bottom: '#160b24',
            glow: 'rgba(251, 146, 60, 0.30)',
            accent: '#fb923c'
        },
        hutan_rimba: {
            top: '#072219',
            mid: '#0e3b2c',
            bottom: '#04140e',
            glow: 'rgba(52, 211, 153, 0.25)',
            accent: '#34d399'
        },
        panggung_teater: {
            top: '#2b0912',
            mid: '#521121',
            bottom: '#120408',
            glow: 'rgba(248, 113, 113, 0.26)',
            accent: '#f87171'
        },
        nusantara_klasik: {
            top: '#2b1b0e',
            mid: '#593617',
            bottom: '#1a0f07',
            glow: 'rgba(245, 158, 11, 0.28)',
            accent: '#f59e0b'
        }
    };

    const TEMPLATES = [
        {
            id: 'horor_sekolah',
            icon: '🏫',
            name: 'Misteri Kelas Malam',
            desc: '4 adegan misteri/horor ringan sekolah, cocok juga digabung video AI gelap.',
            build: (schoolName) => {
                const nar = { id: uid('ch'), name: 'Narator', role: 'Narator', color: '#38bdf8', pitch: 0.95, rate: 0.95 };
                const c1 = { id: uid('ch'), name: 'Raka', role: 'Protagonis', color: '#facc15', pitch: 1.0, rate: 1.0 };
                const c2 = { id: uid('ch'), name: 'Salsa', role: 'Sahabat', color: '#f472b6', pitch: 1.25, rate: 1.02 };
                const c3 = { id: uid('ch'), name: 'Pak Penjaga', role: 'Penjaga Sekolah', color: '#34d399', pitch: 0.78, rate: 0.9 };
                return {
                    title: 'Misteri Kelas Tengah Malam',
                    genre: 'Misteri / Horor Sekolah',
                    author: schoolName || 'SDN Ciburayut 01',
                    synopsis: 'Raka dan Salsa terpaksa kembali ke sekolah saat hujan malam untuk mengambil buku tugas yang tertinggal, namun terdengar suara misterius dari ruang kelas 6.',
                    characters: [nar, c1, c2, c3],
                    scenes: [
                        {
                            id: uid('sc'),
                            title: 'Gerbang Sekolah yang Sunyi',
                            setting: 'Halaman Sekolah • Malam Hujan',
                            bgType: 'backdrop',
                            backdropPreset: 'malam_kabut',
                            motion: 'zoom_in',
                            audioMood: 'hujan',
                            transition: 'fade_black',
                            note: 'Hujan turun rintik. Raka dan Salsa berdiri di depan gerbang dengan senter kecil.',
                            minDuration: 6,
                            fit: 'cover',
                            trimStart: 0,
                            volume: 85,
                            lines: [
                                { id: uid('ln'), charId: nar.id, mood: 'Berbisik', duration: 4.5, text: 'Malam itu hujan turun perlahan di halaman sekolah yang sudah gelap gulita.' },
                                { id: uid('ln'), charId: c1.id, mood: 'Takut/Kaget', duration: 4.0, text: 'Sal, yakin buku gambarmu ketinggalan di laci kelas enam?' },
                                { id: uid('ln'), charId: c2.id, mood: 'Berbisik', duration: 4.0, text: 'Iya Raka! Besok pagi harus dikumpulkan pertama. Ayo cepat ambil sebelum makin malam!' }
                            ]
                        },
                        {
                            id: uid('sc'),
                            title: 'Suara Langkah di Lorong',
                            setting: 'Lorong Ruang Kelas • Gelap',
                            bgType: 'backdrop',
                            backdropPreset: 'malam_kabut',
                            motion: 'pan_right',
                            audioMood: 'horor',
                            transition: 'crossfade',
                            note: 'Lampu lorong berkedip pelan. Terdengar suara kursi bergeser dari dalam kelas.',
                            minDuration: 6,
                            fit: 'cover',
                            trimStart: 0,
                            volume: 85,
                            lines: [
                                { id: uid('ln'), charId: c2.id, mood: 'Takut/Kaget', duration: 3.8, text: 'Sstt... Raka, berhenti! Kamu dengar suara kursi digeser barusan?' },
                                { id: uid('ln'), charId: c1.id, mood: 'Berbisik', duration: 4.2, text: 'Iya... padahal semua kelas sudah dikunci. Jangan-jangan ada seseorang di dalam!' },
                                { id: uid('ln'), charId: nar.id, mood: 'Normal', duration: 4.2, text: 'Sinar senter mereka gemetar mengarah ke pintu kelas yang sedikit terbuka.' }
                            ]
                        },
                        {
                            id: uid('sc'),
                            title: 'Kejutan Tak Terduga',
                            setting: 'Dalam Ruang Kelas 6 • Remang',
                            bgType: 'backdrop',
                            backdropPreset: 'panggung_teater',
                            motion: 'zoom_in',
                            audioMood: 'tegang',
                            transition: 'fade_black',
                            note: 'Pintu dibuka perlahan. Seseorang berbalik membawa senter besar.',
                            minDuration: 6,
                            fit: 'cover',
                            trimStart: 0,
                            volume: 85,
                            lines: [
                                { id: uid('ln'), charId: c3.id, mood: 'Marah/Tegas', duration: 3.6, text: 'Siapa di sana?! Kenapa anak-anak malam-malam masuk sekolah?!' },
                                { id: uid('ln'), charId: c1.id, mood: 'Takut/Kaget', duration: 3.8, text: 'Eh, Pak Penjaga! Kami kira hantu! Maaf Pak, Salsa cuma mau ambil buku yang tertinggal.' },
                                { id: uid('ln'), charId: c3.id, mood: 'Senang', duration: 4.5, text: 'Haha, Bapak baru saja merapikan kursi yang miring. Lain kali periksa tas sebelum pulang ya!' }
                            ]
                        },
                        {
                            id: uid('sc'),
                            title: 'Pesan Pulang dengan Tenang',
                            setting: 'Teras Sekolah • Hujan Reda',
                            bgType: 'backdrop',
                            backdropPreset: 'senja_haru',
                            motion: 'zoom_out',
                            audioMood: 'ceria',
                            transition: 'crossfade',
                            note: 'Ketiganya tersenyum lega. Pak Penjaga mengantar sampai depan gerbang.',
                            minDuration: 5,
                            fit: 'cover',
                            trimStart: 0,
                            volume: 85,
                            lines: [
                                { id: uid('ln'), charId: c2.id, mood: 'Senang', duration: 3.8, text: 'Terima kasih banyak Pak! Untung ada Bapak yang selalu menjaga sekolah.' },
                                { id: uid('ln'), charId: nar.id, mood: 'Normal', duration: 4.5, text: 'Ketakutan sering muncul karena kita belum tahu kebenarannya. Selalu teliti sebelum pulang!' }
                            ]
                        }
                    ]
                };
            }
        },
        {
            id: 'jujur_hebat',
            icon: '⚖️',
            name: 'Jujur Itu Hebat',
            desc: 'Drama karakter Profil Pelajar Pancasila tentang kejujuran di sekolah.',
            build: (schoolName) => {
                const nar = { id: uid('ch'), name: 'Narator', role: 'Narator', color: '#38bdf8', pitch: 1.0, rate: 0.96 };
                const c1 = { id: uid('ch'), name: 'Bima', role: 'Protagonis', color: '#facc15', pitch: 1.02, rate: 1.0 };
                const c2 = { id: uid('ch'), name: 'Dina', role: 'Sahabat', color: '#f472b6', pitch: 1.24, rate: 1.02 };
                const c3 = { id: uid('ch'), name: 'Bu Guru', role: 'Wali Kelas', color: '#34d399', pitch: 1.15, rate: 0.94 };
                return {
                    title: 'Jujur Itu Hebat',
                    genre: 'Pendidikan & Karakter',
                    author: schoolName || 'SDN Ciburayut 01',
                    synopsis: 'Bima menemukan dompet uang jajan milik teman sekelas di halaman saat istirahat dan memilih bersikap jujur meski sempat tergoda.',
                    characters: [nar, c1, c2, c3],
                    scenes: [
                        {
                            id: uid('sc'),
                            title: 'Menemukan Dompet di Halaman',
                            setting: 'Taman Sekolah • Jam Istirahat',
                            bgType: 'backdrop',
                            backdropPreset: 'kelas_pagi',
                            motion: 'zoom_in',
                            audioMood: 'ceria',
                            transition: 'fade_black',
                            note: 'Bel istirahat berbunyi. Bima berjalan menuju kantin dan melihat dompet terjatuh.',
                            minDuration: 6,
                            fit: 'cover',
                            trimStart: 0,
                            volume: 85,
                            lines: [
                                { id: uid('ln'), charId: nar.id, mood: 'Normal', duration: 4.0, text: 'Siang itu halaman sekolah ramai. Tanpa sengaja, Bima melihat sebuah dompet terjatuh di dekat bangku.' },
                                { id: uid('ln'), charId: c1.id, mood: 'Takut/Kaget', duration: 3.8, text: 'Wah, dompet siapa ini? Ada uang sakunya cukup banyak!' },
                                { id: uid('ln'), charId: c2.id, mood: 'Normal', duration: 3.8, text: 'Bima! Ayo kita laporkan ke Bu Guru, pasti pemiliknya sedang kebingungan mencari.' }
                            ]
                        },
                        {
                            id: uid('sc'),
                            title: 'Di Ruang Guru',
                            setting: 'Ruang Guru • Siang Hari',
                            bgType: 'backdrop',
                            backdropPreset: 'senja_haru',
                            motion: 'pan_left',
                            audioMood: 'haru',
                            transition: 'crossfade',
                            note: 'Bima dan Dina menyerahkan dompet dengan sopan kepada Bu Guru.',
                            minDuration: 6,
                            fit: 'cover',
                            trimStart: 0,
                            volume: 85,
                            lines: [
                                { id: uid('ln'), charId: c1.id, mood: 'Normal', duration: 4.0, text: 'Permisi Bu Guru, saya menemukan dompet ini terjatuh di dekat taman sekolah.' },
                                { id: uid('ln'), charId: c3.id, mood: 'Senang', duration: 4.6, text: 'Terima kasih Bima dan Dina. Kejujuran kalian sangat membanggakan sekolah kita!' },
                                { id: uid('ln'), charId: nar.id, mood: 'Normal', duration: 4.2, text: 'Satu tindakan jujur hari ini menumbuhkan kepercayaan seumur hidup.' }
                            ]
                        }
                    ]
                };
            }
        },
        {
            id: 'fabel_kancil',
            icon: '🦁',
            name: 'Kancil & Buaya Sungai',
            desc: 'Dongeng fabel lucu penuh kecerdikan untuk kelas rendah maupun pentas seni.',
            build: (schoolName) => {
                const nar = { id: uid('ch'), name: 'Narator', role: 'Pendongeng', color: '#38bdf8', pitch: 1.05, rate: 0.95 };
                const kancil = { id: uid('ch'), name: 'Kancil', role: 'Protagonis', color: '#facc15', pitch: 1.25, rate: 1.05 };
                const buaya = { id: uid('ch'), name: 'Buaya', role: 'Antagonis', color: '#34d399', pitch: 0.72, rate: 0.88 };
                return {
                    title: 'Kancil dan Raja Buaya Sungai',
                    genre: 'Dongeng / Fabel',
                    author: schoolName || 'SDN Ciburayut 01',
                    synopsis: 'Kisah kecerdikan Kancil menghitung barisan buaya agar dapat menyeberangi sungai yang luas dengan selamat.',
                    characters: [nar, kancil, buaya],
                    scenes: [
                        {
                            id: uid('sc'),
                            title: 'Tepi Sungai yang Lebar',
                            setting: 'Hutan & Tepi Sungai • Pagi Cerah',
                            bgType: 'backdrop',
                            backdropPreset: 'hutan_rimba',
                            motion: 'pan_right',
                            audioMood: 'ceria',
                            transition: 'fade_black',
                            note: 'Kancil berdiri memandangi kebun buah di seberang sungai berarus deras.',
                            minDuration: 6,
                            fit: 'cover',
                            trimStart: 0,
                            volume: 85,
                            lines: [
                                { id: uid('ln'), charId: nar.id, mood: 'Normal', duration: 4.2, text: 'Di tepi hutan yang rimbun, si Kancil ingin menyeberangi sungai menuju kebun buah segar.' },
                                { id: uid('ln'), charId: buaya.id, mood: 'Marah/Tegas', duration: 3.8, text: 'Hoooaamm! Hei Kancil, mau ke mana kamu? Sungai ini wilayah kami!' },
                                { id: uid('ln'), charId: kancil.id, mood: 'Senang', duration: 4.4, text: 'Tenang Tuan Buaya! Raja Hutan memerintahkan aku menghitung jumlah kalian untuk pembagian hadiah!' }
                            ]
                        },
                        {
                            id: uid('sc'),
                            title: 'Jembatan Buaya',
                            setting: 'Atas Sungai • Siang',
                            bgType: 'backdrop',
                            backdropPreset: 'hutan_rimba',
                            motion: 'zoom_in',
                            audioMood: 'tegang',
                            transition: 'crossfade',
                            note: 'Buaya berbaris rapi dari tepi ke tepi. Kancil melompat sambil menghitung.',
                            minDuration: 6,
                            fit: 'cover',
                            trimStart: 0,
                            volume: 85,
                            lines: [
                                { id: uid('ln'), charId: kancil.id, mood: 'Senang', duration: 4.4, text: 'Satu... dua... tiga... empat! Hore, aku berhasil menyeberang dengan selamat!' },
                                { id: uid('ln'), charId: nar.id, mood: 'Normal', duration: 4.5, text: 'Kecerdikan dan ketenangan mampu mengalahkan masalah yang tampak besar sekalipun.' }
                            ]
                        }
                    ]
                };
            }
        },
        {
            id: 'nusantara_ciburayut',
            icon: '🌋',
            name: 'Kisah Nusantara & Gotong Royong',
            desc: 'Drama bernuansa kearifan lokal Nusantara untuk projek P5 dan hari besar.',
            build: (schoolName) => {
                const nar = { id: uid('ch'), name: 'Ki Dalang', role: 'Narator', color: '#f59e0b', pitch: 0.85, rate: 0.9 };
                const galuh = { id: uid('ch'), name: 'Galuh', role: 'Protagonis', color: '#f472b6', pitch: 1.2, rate: 1.0 };
                const bagas = { id: uid('ch'), name: 'Bagas', role: 'Pemuda Desa', color: '#38bdf8', pitch: 0.95, rate: 0.98 };
                return {
                    title: 'Semangat Gotong Royong Desa',
                    genre: 'Cerita Rakyat / Nusantara',
                    author: schoolName || 'SDN Ciburayut 01',
                    synopsis: 'Ketika jembatan bambu desa rusak diterjang hujan deras, pemuda dan anak-anak bersatu memperbaikinya sebelum pagi tiba.',
                    characters: [nar, galuh, bagas],
                    scenes: [
                        {
                            id: uid('sc'),
                            title: 'Musyawarah di Balai Desa',
                            setting: 'Pendopo Desa • Senja',
                            bgType: 'backdrop',
                            backdropPreset: 'nusantara_klasik',
                            motion: 'zoom_in',
                            audioMood: 'haru',
                            transition: 'fade_black',
                            note: 'Warga dan anak-anak berkumpul membawa bambu dan tali ijuk.',
                            minDuration: 6,
                            fit: 'cover',
                            trimStart: 0,
                            volume: 85,
                            lines: [
                                { id: uid('ln'), charId: nar.id, mood: 'Normal', duration: 4.5, text: 'Syahdan, jembatan penghubung anak-anak menuju sekolah roboh diterjang arus sungai malam tadi.' },
                                { id: uid('ln'), charId: galuh.id, mood: 'Sedih', duration: 4.0, text: 'Besok anak-anak harus melewati jalur ini untuk pergi belajar, Kang Bagas.' },
                                { id: uid('ln'), charId: bagas.id, mood: 'Marah/Tegas', duration: 4.2, text: 'Jangan khawatir! Jika semua tangan bersatu, berat akan terasa ringan!' }
                            ]
                        }
                    ]
                };
            }
        },
        {
            id: 'hijau_sekolah',
            icon: '🌱',
            name: 'Pahlawan Kebersihan Sekolah',
            desc: 'Drama edukasi peduli lingkungan & pilah sampah untuk kampanye sekolah sehat.',
            build: (schoolName) => {
                const nar = { id: uid('ch'), name: 'Narator', role: 'Narator', color: '#34d399', pitch: 1.0, rate: 0.98 };
                const nina = { id: uid('ch'), name: 'Nina', role: 'Ketua Piket', color: '#facc15', pitch: 1.2, rate: 1.0 };
                const doni = { id: uid('ch'), name: 'Doni', role: 'Teman Sekelas', color: '#38bdf8', pitch: 0.95, rate: 1.0 };
                return {
                    title: 'Pahlawan Kebersihan Sekolah',
                    genre: 'Pendidikan & Karakter',
                    author: schoolName || 'SDN Ciburayut 01',
                    synopsis: 'Nina mengajak Doni dan teman sekelasnya memilah sampah organik dan plastik hingga kelas mereka meraih predikat kelas terbersih.',
                    characters: [nar, nina, doni],
                    scenes: [
                        {
                            id: uid('sc'),
                            title: 'Sampah Berserakan di Pojok Kelas',
                            setting: 'Dalam Kelas • Pagi Sebelum Masuk',
                            bgType: 'backdrop',
                            backdropPreset: 'kelas_pagi',
                            motion: 'zoom_in',
                            audioMood: 'ceria',
                            transition: 'fade_black',
                            note: 'Doni membuang bungkus jajanan sembarangan, lalu Nina menegur dengan ramah.',
                            minDuration: 6,
                            fit: 'cover',
                            trimStart: 0,
                            volume: 85,
                            lines: [
                                { id: uid('ln'), charId: doni.id, mood: 'Normal', duration: 3.4, text: 'Nanti saja dibersihkan pas jam piket pulang, Nin.' },
                                { id: uid('ln'), charId: nina.id, mood: 'Senang', duration: 4.4, text: 'Yuk pilah sekarang sebentar saja! Sampah plastik masuk tempat biru, daun kering masuk tempat hijau.' },
                                { id: uid('ln'), charId: nar.id, mood: 'Normal', duration: 4.2, text: 'Kelas yang bersih membuat pikiran jernih dan belajar terasa menyenangkan.' }
                            ]
                        }
                    ]
                };
            }
        },
        {
            id: 'kosong',
            icon: '✨',
            name: 'Mulai Cerita Baru (Kosong)',
            desc: 'Buat judul, tokoh, dan adegan sendiri dari awal secara bebas.',
            build: (schoolName) => {
                const nar = { id: uid('ch'), name: 'Narator', role: 'Narator', color: '#38bdf8', pitch: 1.0, rate: 0.96 };
                const t1 = { id: uid('ch'), name: 'Tokoh Utama', role: 'Protagonis', color: '#facc15', pitch: 1.05, rate: 1.0 };
                return {
                    title: 'Drama Baru Saya',
                    genre: 'Pendidikan & Karakter',
                    author: schoolName || 'SDN Ciburayut 01',
                    synopsis: '',
                    characters: [nar, t1],
                    scenes: [
                        {
                            id: uid('sc'),
                            title: 'Adegan Pembuka',
                            setting: 'Halaman Sekolah • Pagi Hari',
                            bgType: 'backdrop',
                            backdropPreset: 'kelas_pagi',
                            motion: 'zoom_in',
                            audioMood: 'ceria',
                            transition: 'fade_black',
                            note: 'Suasana pagi yang cerah.',
                            minDuration: 6,
                            fit: 'cover',
                            trimStart: 0,
                            volume: 85,
                            lines: [
                                { id: uid('ln'), charId: nar.id, mood: 'Normal', duration: 4.0, text: 'Tulis narasi pembuka drama Anda di sini...' },
                                { id: uid('ln'), charId: t1.id, mood: 'Normal', duration: 4.0, text: 'Tulis dialog pertama tokoh di sini...' }
                            ]
                        }
                    ]
                };
            }
        }
    ];

    function esc(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function drawBackdrop(ctx, w, h, presetKey, tInScene, motion) {
        const theme = BACKDROP_THEMES[presetKey] || BACKDROP_THEMES.malam_kabut;
        const t = Number(tInScene) || 0;

        ctx.save();
        // Subtle Ken Burns transform on backdrop layer
        let scale = 1.0;
        let dx = 0;
        if (motion === 'zoom_in') scale = 1 + Math.min(0.12, t * 0.012);
        else if (motion === 'zoom_out') scale = 1.12 - Math.min(0.12, t * 0.012);
        else if (motion === 'pan_left') { scale = 1.1; dx = -Math.min(w * 0.04, t * 6); }
        else if (motion === 'pan_right') { scale = 1.1; dx = Math.min(w * 0.04, t * 6); }

        ctx.translate(w / 2 + dx, h / 2);
        ctx.scale(scale, scale);
        ctx.translate(-w / 2, -h / 2);

        const grad = ctx.createLinearGradient(0, 0, 0, h);
        grad.addColorStop(0, theme.top);
        grad.addColorStop(0.55, theme.mid);
        grad.addColorStop(1, theme.bottom);
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, w, h);

        // Ambient stage glow orb
        const gx = w * (0.5 + 0.08 * Math.sin(t * 0.4));
        const gy = h * 0.36;
        const rad = ctx.createRadialGradient(gx, gy, w * 0.03, gx, gy, w * 0.55);
        rad.addColorStop(0, theme.glow);
        rad.addColorStop(1, 'rgba(0, 0, 0, 0)');
        ctx.fillStyle = rad;
        ctx.fillRect(0, 0, w, h);

        // Drifting particles / fireflies / mist specks
        ctx.fillStyle = 'rgba(255, 255, 255, 0.14)';
        for (let i = 0; i < 16; i++) {
            const px = ((i * 197 + t * (8 + (i % 4) * 4)) % (w + 60)) - 30;
            const py = ((i * 113 + Math.sin(t * 0.7 + i) * 28) % h);
            const r = 1.8 + (i % 3) * 1.4;
            ctx.beginPath();
            ctx.arc(px, py < 0 ? py + h : py, r, 0, Math.PI * 2);
            ctx.fill();
        }
        ctx.restore();
    }

    function buildPrintableHtml(project) {
        const chars = project.characters || [];
        const charMap = {};
        chars.forEach((c) => { charMap[c.id] = c; });

        let html = '<h3>' + esc(project.title || 'Naskah Drama') + '</h3>';
        html += '<div class="sd-script-meta">Genre: ' + esc(project.genre || '-') + ' · Penulis/Kelas: ' + esc(project.author || '-') + '</div>';
        if (project.synopsis) {
            html += '<p><strong>Sinopsis:</strong> ' + esc(project.synopsis) + '</p>';
        }
        if (chars.length) {
            html += '<p><strong>Daftar Tokoh:</strong></p><ul>';
            chars.forEach((c) => {
                html += '<li><strong>' + esc(c.name) + '</strong> (' + esc(c.role || 'Pemeran') + ')</li>';
            });
            html += '</ul>';
        }

        (project.scenes || []).forEach((sc, idx) => {
            html += '<div class="sd-script-block">';
            html += '<h4>ADEGAN ' + (idx + 1) + ': ' + esc(sc.title || 'Tanpa Judul') + '</h4>';
            if (sc.setting) {
                html += '<div style="font-size:12.5px;color:#475569;"><em>Latar: ' + esc(sc.setting) + '</em></div>';
            }
            if (sc.note) {
                html += '<div style="font-size:12.5px;color:#334155;margin:4px 0;">[' + esc(sc.note) + ']</div>';
            }
            (sc.lines || []).forEach((ln) => {
                const ch = charMap[ln.charId] || { name: 'Tokoh' };
                const moodTag = (ln.mood && ln.mood !== 'Normal') ? ' <em>(' + esc(ln.mood) + ')</em>' : '';
                html += '<div class="sd-script-cue"><strong>' + esc(ch.name) + '</strong>' + moodTag + ': "' + esc(ln.text) + '"</div>';
            });
            html += '</div>';
        });

        return html;
    }

    function buildPlainScriptTxt(project) {
        const chars = project.characters || [];
        const charMap = {};
        chars.forEach((c) => { charMap[c.id] = c; });

        const out = [
            '========================================',
            String(project.title || 'NASKAH DRAMA').toUpperCase(),
            'Genre  : ' + (project.genre || '-'),
            'Karya  : ' + (project.author || '-'),
            '========================================',
            ''
        ];
        if (project.synopsis) {
            out.push('SINOPSIS:', project.synopsis, '');
        }
        out.push('DAFTAR TOKOH:');
        chars.forEach((c, i) => out.push((i + 1) + '. ' + c.name + ' (' + (c.role || 'Pemeran') + ')'));
        out.push('');

        (project.scenes || []).forEach((sc, idx) => {
            out.push('--- ADEGAN ' + (idx + 1) + ': ' + (sc.title || '') + ' ---');
            if (sc.setting) out.push('Latar: ' + sc.setting);
            if (sc.note) out.push('[' + sc.note + ']');
            (sc.lines || []).forEach((ln) => {
                const ch = charMap[ln.charId] || { name: 'Tokoh' };
                const mood = (ln.mood && ln.mood !== 'Normal') ? ' (' + ln.mood + ')' : '';
                out.push(ch.name + mood + ': ' + ln.text);
            });
            out.push('');
        });
        return out.join('\n');
    }

    function formatSrtTime(sec) {
        const totalMs = Math.max(0, Math.round((Number(sec) || 0) * 1000));
        const h = Math.floor(totalMs / 3600000);
        const m = Math.floor((totalMs % 3600000) / 60000);
        const s = Math.floor((totalMs % 60000) / 1000);
        const ms = totalMs % 1000;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0') + ',' + String(ms).padStart(3, '0');
    }

    function buildSrtFromCues(cues, charMap) {
        return (cues || []).map((cue, idx) => {
            const ch = (charMap && charMap[cue.charId]) || { name: 'Tokoh' };
            return (idx + 1) + '\n'
                + formatSrtTime(cue.start) + ' --> ' + formatSrtTime(cue.end) + '\n'
                + ch.name + ': ' + cue.text;
        }).join('\n\n') + '\n';
    }

    global.SDTemplates = {
        uid,
        TEMPLATES,
        BACKDROP_THEMES,
        drawBackdrop,
        buildPrintableHtml,
        buildPlainScriptTxt,
        buildSrtFromCues
    };
})(window);
