(function (global) {
    'use strict';

    function uid(prefix) {
        return (prefix || 'id') + '_' + Math.random().toString(36).slice(2, 8) + Date.now().toString(36).slice(-3);
    }

    const CHAR_PRESETS = [
        {
            id: 'man_jacket',
            label: '🧑 Pria Muda (Jaket / Kasual)',
            en: '25-year-old Indonesian young man, sharp jawline, neat slightly messy black hair, wearing dark navy bomber jacket over charcoal t-shirt and dark jeans',
            indo: 'pria muda Indonesia usia 25 tahun, rambut hitam rapi agak bertekstur, mengenakan jaket bomber biru tua gelap di atas kaos abu-abu dan celana jeans gelap'
        },
        {
            id: 'woman_casual',
            label: '👩 Wanita Muda (Anggun / Kasual)',
            en: '24-year-old Indonesian young woman, expressive dark eyes, shoulder-length black hair, wearing warm beige trench coat over white blouse and dark trousers',
            indo: 'wanita muda Indonesia usia 24 tahun, mata ekspresif, rambut hitam sebahu, mengenakan mantel/kardigan krem hangat di atas blus putih'
        },
        {
            id: 'woman_hijab',
            label: '🧕 Wanita Berhijab (Modern)',
            en: '26-year-old Indonesian woman, warm gentle expression, neat dusty-olive hijab, tailored cream outer blazer over long dark dress',
            indo: 'wanita Indonesia usia 26 tahun berhijab hijau zaitun lembut rapi, blazer krem modern dengan gaun gelap'
        },
        {
            id: 'detective_hero',
            label: '🕵️ Detektif / Agen / Petualang',
            en: '32-year-old Indonesian man, intense focused eyes, short stubble, wearing weathered dark leather jacket and dark collar shirt',
            indo: 'pria Indonesia usia 32 tahun tatapan tajam serius, mengenakan jaket kulit gelap tua dan kemeja gelap'
        },
        {
            id: 'father_elder',
            label: '👴 Bapak / Orang Tua Berwibawa',
            en: '55-year-old Indonesian man, silver-streaked black hair, kind weathered face, wearing traditional woven shirt or dark flannel jacket',
            indo: 'bapak Indonesia usia 55 tahun beruban tipis, wajah tegas namun hangat, kemeja lengan panjang gelap'
        },
        {
            id: 'mother_warm',
            label: '👵 Ibu / Nenek Hangat',
            en: '50-year-old Indonesian motherly woman, gentle wrinkles, warm smile, wearing modest patterned batik blouse and neat shawl',
            indo: 'ibu Indonesia usia 50 tahun wajah keibuan lembut penuh ketulusan, kebaya/blus batik rapi dan selendang'
        },
        {
            id: 'kid_boy',
            label: '👦 Anak Laki-laki (Bebas)',
            en: '10-year-old Indonesian boy, bright curious eyes, short black hair, wearing mustard hoodie and dark denim shorts',
            indo: 'anak laki-laki Indonesia usia 10 tahun penuh rasa ingin tahu, hoodie kuning mustard dan celana jeans pendek'
        },
        {
            id: 'kid_girl',
            label: '👧 Anak Perempuan (Bebas)',
            en: '9-year-old Indonesian girl, cheerful innocent eyes, twin braided black hair, wearing sky-blue cardigan over floral dress',
            indo: 'anak perempuan Indonesia usia 9 tahun ceria, rambut dikepang dua, kardigan biru muda di atas gaun bunga'
        },
        {
            id: 'warrior_silat',
            label: '🥷 Pendekar / Ksatria Nusantara',
            en: '28-year-old Nusantara martial artist, athletic build, long tied black hair, wearing dark traditional pangsi tunic with crimson sash',
            indo: 'pendekar Nusantara usia 28 tahun tegap, rambut panjang diikat, busana pangsi hitam tradisional dengan ikat pinggang merah'
        },
        {
            id: 'shadow_horror',
            label: '👤 Sosok Misterius / Horor',
            en: 'tall eerie pale silhouette wearing tattered dark tattered cloak/raincoat, face half-hidden in deep shadows and drifting fog',
            indo: 'sosok tinggi misterius berjubah gelap lusuh, wajah setengah tertutup bayangan pekat dan kabut'
        },
        {
            id: 'pet_companion',
            label: '🐾 Hewan / Sahabat Lucu',
            en: 'adorable expressive small orange tabby kitten with fluffy fur and big bright eyes, natural photorealistic anatomy',
            indo: 'anak kucing oren mungil berbulu halus dengan mata bulat cerah, tampilan fotorealistis alami'
        },
        {
            id: 'custom',
            label: '✏️ Tulis Ciri Sendiri',
            en: '',
            indo: ''
        }
    ];

    const STYLES = {
        realistic_film: {
            label: '🎬 Film Layar Lebar Realistis',
            en: 'photorealistic cinema film still, 35mm anamorphic lens, natural skin texture, authentic film color grading, shallow depth of field',
            id: 'gaya film layar lebar fotorealistis HD, lensa 35mm, tekstur kulit alami, warna sinematik nyata',
            audioEn: 'natural realistic ambient atmosphere, footsteps, subtle wind or room tone',
            audioId: 'suara lingkungan realistis yang jernih, langkah kaki dan suasana ruang nyata'
        },
        horror_indo: {
            label: '👻 Horor / Thriller Gelap',
            en: 'dark atmospheric horror cinema, 35mm film grain, moody teal-and-amber low-key lighting, volumetric mist, deep dramatic shadows, photorealistic',
            id: 'gaya film horor misteri gelap beratmosfer, pencahayaan kontras remang teal dan kuning redup, kabut tipis, fotorealistis',
            audioEn: 'eerie night silence, faint howling wind, creaking wood, subtle low suspense drone',
            audioId: 'suasana malam hening mencekam, angin pelan, suara kayu berderit dan ketegangan halus'
        },
        action_thriller: {
            label: '💥 Laga / Action / Misteri',
            en: 'high-tension modern action thriller film, dynamic contrast lighting, crisp sharp motion, gritty realistic cinematic textures, IMAX look',
            id: 'film laga thriller modern bertegangan tinggi, pencahayaan kontras tajam, tekstur realistis sinematik',
            audioEn: 'tense ambient pulse, heavy footsteps, rushing wind and dramatic realistic foley',
            audioId: 'detak ketegangan, suara langkah cepat, deru angin dan efek aksi realistis'
        },
        romance_drama: {
            label: '💔 Drama Keluarga / Romantis Haru',
            en: 'emotional intimate indie cinema, warm golden hour glow or soft rainy window light, tender natural expressions, rich filmic grain',
            id: 'film drama emosional penuh kehangatan, cahaya senja keemasan atau rintik hujan di jendela, ekspresi alami menyentuh',
            audioEn: 'gentle rain or soft evening breeze, quiet heartfelt atmosphere',
            audioId: 'suara hujan lembut atau angin sore yang tenang dan menyentuh'
        },
        scifi_cyber: {
            label: '🚀 Sci-Fi / Cyberpunk / Masa Depan',
            en: 'futuristic sci-fi neon cinema, wet asphalt reflecting cyan and magenta neon lights, high-tech holographic accents, ultra-detailed photorealistic',
            id: 'film fiksi ilmiah futuristik dengan pantulan lampu neon biru dan merah muda, detail teknologi canggih fotorealistis',
            audioEn: 'subtle futuristic hum, rain on neon pavement, ambient synth pulse',
            audioId: 'dengungan teknologi futuristik halus dan rintik hujan di jalanan kota neon'
        },
        fantasy_epic: {
            label: '⚔️ Fantasi / Kolosal Nusantara',
            en: 'grand epic fantasy historical film, golden sunbeams piercing misty ancient architecture or jungle, intricate authentic costumes, sweeping scale',
            id: 'film kolosal fantasi epik, berkas cahaya matahari menembus kabut kerajaan atau hutan kuno, kostum detail megah',
            audioEn: 'sweeping wind, ancient forest echoes, subtle deep drum resonance',
            audioId: 'hembusan angin kencang, gema hutan kuno dan tabuhan lembut suasana epik'
        },
        pixar_3d: {
            label: '🧸 Animasi 3D (Pixar/Disney)',
            en: 'high-end 3D Pixar-Disney animated movie style, rich expressive faces, soft warm lighting, stylized cinematic textures',
            id: 'animasi 3D gaya Pixar/Disney kualitas tinggi, ekspresi hidup, pencahayaan hangat lembut',
            audioEn: 'clean playful film foley and warm gentle ambience',
            audioId: 'efek suara animasi jernih dan suasana hangat'
        },
        anime_ghibli: {
            label: '🌸 Anime Sinematik',
            en: 'hand-painted anime film aesthetic inspired by Studio Ghibli / Makoto Shinkai, vibrant skies, luminous lighting, fluid expressive animation',
            id: 'gaya film anime sinematik detail dengan langit indah dan pencahayaan bercahaya lembut',
            audioEn: 'gentle breeze, rustling leaves, nostalgic quiet ambience',
            audioId: 'angin sepoi dan gemerisik daun bernuansa nostalgia anime'
        }
    };

    const CAMERAS = [
        { id: 'dolly_in', label: 'Dolly In (Maju Perlahan)', en: 'slow smooth dolly-in camera movement' },
        { id: 'tracking', label: 'Tracking (Mengikuti Gerak)', en: 'steady cinematic tracking camera following the subject' },
        { id: 'closeup', label: 'Close-Up Wajah & Emosi', en: 'intimate dramatic close-up framing on the face and eyes' },
        { id: 'wide', label: 'Wide Shot (Perlihatkan Lokasi)', en: 'cinematic wide shot establishing character and full environment' },
        { id: 'ots', label: 'Over-the-Shoulder (Dari Belakang Bahu)', en: 'over-the-shoulder perspective looking forward tensely' },
        { id: 'orbit', label: 'Orbit Melingkar Halus', en: 'slow sweeping semi-orbit camera glide' },
        { id: 'handheld', label: 'Handheld Realistis (Tegang/Lari)', en: 'subtle realistic handheld camera motion following intense action' }
    ];

    const MOODS = [
        { id: 'natural', label: 'Normal / Alami', en: 'with calm natural posture and realistic expression' },
        { id: 'scared', label: 'Ketakutan / Cemas', en: 'looking visibly tense, wide-eyed, and uneasy' },
        { id: 'shocked', label: 'Kaget / Terkejut', en: 'freezing suddenly with startled eyes and tense reaction' },
        { id: 'happy', label: 'Senang / Hangat', en: 'smiling warmly with genuine joy and relief' },
        { id: 'sad', label: 'Sedih / Menangis', en: 'with emotional glistening teary eyes and heavy heart' },
        { id: 'serious', label: 'Serius / Marah / Tegas', en: 'with fierce focused eyes, clenched jaw, and determined stance' }
    ];

    const SETTINGS = [
        { id: 'jalan_malam', label: '🌧️ Jalanan Kota Hujan Malam', en: 'wet dark city asphalt street at rainy night reflecting warm streetlamps and passing vehicle lights' },
        { id: 'kafe_hangat', label: '☕ Kafe / Restoran Hangat', en: 'cozy urban coffee shop interior with warm pendant lights, wooden tables, and soft rain on the glass window' },
        { id: 'rumah_keluarga', label: '🏠 Ruang Tamu Rumah (Hangat/Dramatis)', en: 'authentic Indonesian family living room interior with soft warm evening lamp light and realistic home details' },
        { id: 'rumah_tua', label: '🕯️ Rumah Kosong Tua & Remang', en: 'abandoned dusty old wooden house interior lit dimly by pale moonlight and deep ominous shadows' },
        { id: 'hutan_malam', label: '🌲 Hutan Gelap Berkabut', en: 'dark misty forest trail at midnight with tall swaying trees and dense drifting fog' },
        { id: 'kantor_modern', label: '🏢 Kantor / Gedung Modern', en: 'sleek modern glass-walled office overlooking a city skyline under moody dusk light' },
        { id: 'stasiun_terminal', label: '🚉 Stasiun / Halte Sepi Malam', en: 'quiet dimly lit train station platform on a misty rainy evening with echoing footsteps' },
        { id: 'desa_kerajaan', label: '🏞️ Desa Tradisional / Alam Terbuka', en: 'scenic lush Indonesian valley village and misty stone pathway bathed in golden afternoon sunbeams' },
        { id: 'pantai_senja', label: '🌊 Pantai & Tebing Senja', en: 'windswept coastal beach at dramatic twilight sunset with crashing ocean waves' },
        { id: 'sekolah_malam', label: '🏫 Koridor Sekolah / Kampus', en: 'quiet school/campus hallway with rows of wooden doors and long atmospheric shadows' }
    ];

    const PHRASES = [
        [/\bberjalan pelan menyusuri\b|\bberjalan pelan di\b/gi, 'walks slowly and cautiously along'],
        [/\bberjalan cepat\b/gi, 'walks briskly'],
        [/\bberjalan mendekat\b/gi, 'walks closer'],
        [/\bberjalan menjauh\b/gi, 'walks away'],
        [/\bberjalan\b/gi, 'walks steadily'],
        [/\bberlari panik\b|\bberlari ketakutan\b/gi, 'runs hurriedly in sheer panic'],
        [/\bberlari mengejar\b/gi, 'runs fast chasing forward'],
        [/\bberlari cepat\b|\bberlari\b/gi, 'runs swiftly'],
        [/\bberdiri diam\b|\bberdiri terpaku\b/gi, 'stands completely still'],
        [/\bberdiri menunggu\b/gi, 'stands waiting'],
        [/\bduduk termenung\b|\bduduk sendirian\b/gi, 'sits alone lost in deep thought'],
        [/\bmendadak berhenti\b|\bberhenti mendadak\b|\bberhenti\b/gi, 'stops abruptly in tracks'],
        [/\bmenoleh cepat ke belakang\b|\bmenoleh ke belakang\b/gi, 'turns head sharply over the shoulder'],
        [/\bmenoleh waspada\b/gi, 'glances around vigilantly'],
        [/\bmenoleh pelan\b|\bmenoleh\b/gi, 'slowly turns head'],
        [/\bmengintip lewat celah pintu\b|\bmengintip\b/gi, 'peeks cautiously through the doorway'],
        [/\bmembuka pintu perlahan\b|\bmembuka pintu\b/gi, 'slowly pushes open the door'],
        [/\bpintu terbuka sendiri\b|\bpintu terbuka\b/gi, 'the door creaks open by itself'],
        [/\bmenatap tajam\b/gi, 'stares intensely'],
        [/\bmenatap\b|\bmelihat ke arah\b|\bmelihat\b/gi, 'looks toward'],
        [/\bmenangis pelan\b|\bmenangis\b/gi, 'weeps quietly with trembling shoulders'],
        [/\btersenyum sedih\b/gi, 'offers a bittersweet faint smile'],
        [/\btersenyum hangat\b|\btersenyum ramah\b|\btersenyum\b/gi, 'smiles warmly'],
        [/\bmemegang ponsel\b|\bmelihat ponsel\b/gi, 'looks down at a glowing smartphone screen'],
        [/\bmenyorotkan senter\b|\bmembawa senter\b/gi, 'shining a narrow handheld flashlight beam'],
        [/\bmembawa payung\b/gi, 'holding an umbrella in the rain'],
        [/\bmemeluk\b/gi, 'embraces tightly'],
        [/\bmenggelengkan kepala\b/gi, 'shakes head in disbelief'],
        [/\bmengangguk\b/gi, 'nods quietly'],
        [/\bmenarik napas dalam\b|\bmenahan napas\b/gi, 'draws a deep tense breath'],
        [/\bhujan deras\b|\bhujan malam\b|\bdi tengah hujan\b/gi, 'under heavy pouring night rain'],
        [/\bkuburan desa tua\b|\bkuburan tua\b|\bkuburan\b/gi, 'an old misty village cemetery'],
        [/\brumpun bambu tinggi\b|\brumpun bambu\b/gi, 'tall bamboo grove'],
        [/\bbatu nisan berlumut\b|\bbatu nisan\b/gi, 'moss-covered stone tombstones'],
        [/\bpos ronda kayu\b|\bpos ronda\b/gi, 'wooden village night-watch post'],
        [/\blentera minyak kecil\b|\blentera minyak\b/gi, 'small oil lantern'],
        [/\bbernyala kuning hangat\b/gi, 'glowing warm amber'],
        [/\bcahaya bulan biru kehijauan dingin\b/gi, 'cold eerie bluish-green moonlight'],
        [/\bmasuk dari sisi kiri frame\b/gi, 'enters smoothly from the left side of the frame'],
        [/\bmasuk dari sisi kanan frame\b/gi, 'enters smoothly from the right side of the frame'],
        [/\bdi kejauhan\b/gi, 'in the shadowy distance'],
        [/\bkabut tebal\b|\bmalam hari berkabut\b|\bberkabut\b/gi, 'through thick drifting night fog'],
        [/\btiba-tiba\b|\bmendadak\b/gi, 'suddenly'],
        [/\blalu\b|\bkemudian\b/gi, 'and then'],
        [/\bsambil\b/gi, 'while'],
        [/\bdengan\b/gi, 'with'],
        [/\bdan\b/gi, 'and']
    ];

    function translateAction(txt) {
        let out = String(txt || '').trim();
        if (!out) return '';
        PHRASES.forEach(([re, rep]) => {
            out = out.replace(re, rep);
        });
        return out.replace(/\s+/g, ' ').trim();
    }

    function buildCharacterPrompt(charObj, styleKey, lang) {
        const st = STYLES[styleKey] || STYLES.realistic_film;
        const name = (charObj && charObj.name) || 'Karakter';
        const app = (charObj && charObj.appearance) || name;

        if (lang === 'id') {
            return 'Lembar referensi karakter (Character Sheet) menampilkan ' + name + ' (' + app + ') secara konsisten dari tampak depan jelas, tampak tiga perempat, dan seluruh badan berdiri dengan pakaian yang persis sama. Latar studio netral bersih, pencahayaan merata, ' + st.id + '. Tanpa tulisan atau teks apa pun.';
        }
        return 'Consistent character reference sheet of "' + name + '": ' + app + '. Showing front-facing portrait, three-quarter angle, and full-body standing pose wearing the exact same outfit and accessories, clean neutral studio background, even crisp lighting, identical facial features across all angles, ' + st.en + '. No text, no labels, no watermarks.';
    }

    function buildSceneImagePrompt(cfg) {
        const st = STYLES[cfg.style] || STYLES.realistic_film;
        const cam = CAMERAS.find((c) => c.id === cfg.camera) || CAMERAS[0];
        const mood = MOODS.find((m) => m.id === cfg.mood) || MOODS[0];
        const chars = cfg.activeChars || [];
        const setting = String(cfg.setting || '').trim();
        const actionEn = translateAction(cfg.action) || 'standing naturally in position';
        const lang = cfg.lang || 'en';
        const sceneNum = Number(cfg.sceneNum) || 1;

        if (lang === 'id') {
            const who = chars.map((c) => c.name + (c.appearance ? ' (' + c.appearance + ')' : '')).join(' dan ');
            return (cam.label.split('(')[0].trim()) + ' foto keyframe adegan film: '
                + (who || 'tokoh utama') + ' saat momen awal ' + (cfg.action || 'adegan')
                + (setting ? ', berlatar ' + setting : '') + '. '
                + (sceneNum > 1 ? 'Pertahankan wajah, rambut, pakaian, dan pencahayaan persis menyambung dengan adegan #' + (sceneNum - 1) + '. ' : '')
                + st.id + ', komposisi realistis tajam. Tanpa teks atau watermark.';
        }

        const charDesc = chars.map((c) => c.name + ' (' + (c.appearance || c.name) + ')').join(' and ');
        return 'Keyframe still photograph for Scene ' + sceneNum + ', ' + cam.en.replace('movement', 'framing').replace('motion', 'framing')
            + ' showing ' + (charDesc || 'the main character') + ' ' + mood.en + ', at the exact opening moment as they ' + actionEn + '. '
            + (setting ? 'Environment: ' + setting + '. ' : '')
            + (sceneNum > 1 ? 'Maintain exact facial identity, hairstyle, outfit details, and lighting continuity matching the character sheet and Scene ' + (sceneNum - 1) + '. ' : '')
            + st.en + ', ultra-realistic anatomy and natural lighting. No subtitles, no text, no watermarks.';
    }

    function buildSceneVideoPrompt(cfg) {
        const st = STYLES[cfg.style] || STYLES.realistic_film;
        const cam = CAMERAS.find((c) => c.id === cfg.camera) || CAMERAS[0];
        const mood = MOODS.find((m) => m.id === cfg.mood) || MOODS[0];
        const dur = Number(cfg.duration) || 15;
        const chars = cfg.activeChars || [];
        const setting = String(cfg.setting || '').trim();
        const actionRaw = String(cfg.action || '').trim();
        const actionEn = translateAction(actionRaw) || 'moves naturally with realistic subtle gestures';
        const dialogue = String(cfg.dialogue || '').trim();
        const lang = cfg.lang || 'en';
        const sceneNum = Number(cfg.sceneNum) || 1;
        const useImgRef = Boolean(cfg.useImgRef);
        const multiDlgId = dialogue ? dialogue.replace(/\s*\n+\s*/g, ' | ') : '';
        const multiDlgEn = dialogue ? dialogue.replace(/\s*\n+\s*/g, ' / ') : '';

        if (lang === 'id') {
            const who = chars.map((c) => c.name).join(' dan ');
            return (useImgRef ? 'Mengikuti persis gambar adegan dan referensi karakter yang diunggah, ' : '')
                + (cam.label.split('(')[0].trim().toLowerCase()) + ' selama ' + dur + ' detik penuh secara halus dan realistis: '
                + (who ? who + ' ' : '') + (actionRaw || 'bergerak alami sesuai suasana adegan') + '. '
                + (sceneNum > 1 ? 'Jaga kesinambungan gerakan, ekspresi, wajah, baju, dan pencahayaan dari Adegan #' + (sceneNum - 1) + '. ' : '')
                + (!useImgRef && setting ? 'Latar: ' + setting + '. ' : '')
                + (multiDlgId ? 'Dialog ucapan bahasa Indonesia: ' + multiDlgId + '. ' : '')
                + 'Audio: ' + st.audioId + '. Gerakan fisik manusia natural, tanpa morphing, tanpa teks layar.';
        }

        const charNames = chars.map((c) => c.name).join(' and ');
        const charFull = chars.map((c) => c.name + ' (' + (c.appearance || c.name) + ')').join(' and ');

        const intro = useImgRef
            ? 'Animating seamlessly from the uploaded scene image and locked character reference, ' + cam.en
            : cam.en + ' featuring ' + (charFull || 'the main character');

        const pacing = dur >= 12
            ? 'paced steadily and realistically across a continuous ' + dur + '-second cinematic shot without rushing or freezing'
            : 'paced smoothly across a continuous ' + dur + '-second shot';

        const continuity = sceneNum > 1
            ? 'Direct visual continuity from Scene ' + (sceneNum - 1) + ', keeping identical character faces, clothing folds, lighting, and environment with natural physics (subtle breathing, fabric sway, realistic eye movement).'
            : 'Natural human motion, realistic eye movement, authentic cloth physics, and steady lighting consistency.';

        const audio = multiDlgEn
            ? 'Audio: clear spoken Indonesian dialogue in sequence — ' + multiDlgEn + ', blended with ' + st.audioEn + '.'
            : 'Audio: ' + st.audioEn + '.';

        return intro + ' ' + mood.en + ', ' + (charNames ? charNames + ' ' : '') + actionEn + ', ' + pacing + '. '
            + (!useImgRef && setting ? 'Set ' + setting + '. ' : '')
            + continuity + ' '
            + st.en + '. '
            + audio + ' Consistent identity throughout all ' + dur + ' seconds, no morphing, no distortion, no subtitles or watermarks.';
    }

    /* ==================== SMART PARSER HASIL DISKUSI AI ==================== */
    const STOP_NAMES = new Set([
        'di', 'ke', 'dari', 'pada', 'saat', 'ketika', 'tiba', 'namun', 'tetapi', 'tapi', 'lalu', 'kemudian',
        'karena', 'sebab', 'setelah', 'sebelum', 'jika', 'kalau', 'bila', 'sementara', 'suatu', 'sebuah',
        'seorang', 'ada', 'ini', 'itu', 'mereka', 'dia', 'ia', 'kami', 'kita', 'saya', 'aku', 'kamu', 'anda',
        'adegan', 'bab', 'klip', 'scene', 'clip', 'bagian', 'episode', 'judul', 'latar', 'setting', 'lokasi',
        'tokoh', 'karakter', 'sinopsis', 'cerita', 'akhirnya', 'ternyata', 'mendadak', 'tanpa', 'hanya',
        'sambil', 'dengan', 'untuk', 'dalam', 'atas', 'bawah', 'luar', 'antara', 'seperti', 'bagai', 'hari',
        'malam', 'pagi', 'siang', 'sore', 'senja', 'hujan', 'angin', 'pintu', 'jalan', 'rumah', 'kota',
        'kafe', 'kantor', 'hutan', 'stasiun', 'pantai', 'desa', 'kelas', 'sekolah', 'kamar', 'mobil', 'kereta',
        'kamera', 'suara', 'musik', 'audio', 'dialog', 'narasi', 'narator', 'intro', 'outro', 'catatan'
    ]);

    function inferStyleFromText(txt) {
        const s = String(txt || '').toLowerCase();
        if (/horor|hantu|setan|kuntilanak|pocong|mistis|kuburan|mencekam|bayangan gelap|kesurupan|teror/.test(s)) return 'horror_indo';
        if (/kejar|tembak|pistol|polisi|detektif|penjahat|laga|tarung|ledakan|penculik|agen/.test(s)) return 'action_thriller';
        if (/cyberpunk|robot|pesawat luar angkasa|futuristik|hologram|alien|laser|kota neon/.test(s)) return 'scifi_cyber';
        if (/kerajaan|pendekar|pedang|naga|sihir|istana|panglima|kolosal|kutukan/.test(s)) return 'fantasy_epic';
        if (/menangis|rindu|cinta|kasih sayang|keluarga|ibu|ayah|haru|peluk|perpisahan/.test(s)) return 'romance_drama';
        if (/3d|kartun|pixar|hewan bicara|kelinci|rubah|kancil|buaya/.test(s)) return 'pixar_3d';
        if (/anime|ghibli|sakura/.test(s)) return 'anime_ghibli';
        return 'realistic_film';
    }

    function inferSettingFromText(txt) {
        const s = String(txt || '').toLowerCase();
        if (/stasiun|peron|kereta|terminal|halte/.test(s)) return SETTINGS[6].en;
        if (/kafe|kopi|kedai|restoran|meja kayu/.test(s)) return SETTINGS[1].en;
        if (/kantor|rapat|gedung tinggi|meja kerja/.test(s)) return SETTINGS[5].en;
        if (/rumah kosong|rumah tua|terbengkalai|usang/.test(s)) return SETTINGS[3].en;
        if (/ruang tamu|rumah|dapur|kamar tidur|keluarga/.test(s)) return SETTINGS[2].en;
        if (/hutan|pohon|semak|gunung/.test(s)) return SETTINGS[4].en;
        if (/pantai|laut|ombak|tebing/.test(s)) return SETTINGS[8].en;
        if (/kerajaan|desa|pendopo|sawah|pasar tradisional/.test(s)) return SETTINGS[7].en;
        if (/sekolah|kelas|kampus|kantin/.test(s)) return SETTINGS[9].en;
        if (/jalan|trotoar|lampu jalan|malam|kota/.test(s)) return SETTINGS[0].en;
        return SETTINGS[0].en;
    }

    function guessPresetForChar(name, contextHint) {
        const full = (String(name || '') + ' ' + String(contextHint || '')).toLowerCase();
        if (/kucing|kitten|anjing|kelinci|burung|hewan|musang|rubah/.test(full)) return CHAR_PRESETS[10];
        if (/detektif|polisi|agen|penyelidik|preman|bos/.test(full)) return CHAR_PRESETS[3];
        if (/pak |bapak|ayah|papa|kakek|om |ustaz|penjaga/.test(full)) return CHAR_PRESETS[4];
        if (/bu |ibu |mama|nenek|tante|bibi/.test(full)) return CHAR_PRESETS[5];
        if (/hijab|jilbab|kerudung/.test(full)) return CHAR_PRESETS[2];
        if (/pendekar|ksatria|raja|pangeran|prabu/.test(full)) return CHAR_PRESETS[8];
        if (/hantu|sosok|bayangan|pocong|makhluk|misterius/.test(full)) return CHAR_PRESETS[9];
        if (/anak laki|bocah laki|adik laki/.test(full)) return CHAR_PRESETS[6];
        if (/anak perempuan|bocah perempuan|adik perempuan/.test(full)) return CHAR_PRESETS[7];
        if (/wanita|gadis|cewek|perempuan|putri|nina|salsa|lina|nadia|rina|maya|dewi|sari|ayu|tari|dina|putri|citra|intan|fitri|ratna|rani/.test(full)) {
            return CHAR_PRESETS[1];
        }
        return CHAR_PRESETS[0];
    }

    function splitSentencesRespectingQuotes(str) {
        const out = [];
        let buf = '';
        let inQuote = false;
        let quoteChar = '';
        const s = String(str || '');
        for (let i = 0; i < s.length; i++) {
            const ch = s[i];
            buf += ch;
            if ((ch === '"' || ch === '“' || ch === '”')) {
                if (!inQuote) {
                    inQuote = true;
                    quoteChar = ch === '“' ? '”' : '"';
                } else if (ch === quoteChar || ch === '"') {
                    inQuote = false;
                    quoteChar = '';
                }
            }
            if (!inQuote && (ch === '.' || ch === '!' || ch === '?')) {
                let k = i + 1;
                if (k < s.length && (s[k] === '"' || s[k] === '”')) {
                    buf += s[k];
                    i = k;
                    k++;
                }
                const rest = s.slice(k);
                const mSp = rest.match(/^(\s+)([A-Z0-9"“])/);
                if (mSp) {
                    out.push(buf.trim());
                    buf = '';
                    i += mSp[1].length;
                }
            }
        }
        if (buf.trim()) out.push(buf.trim());
        return out.filter(Boolean);
    }

    function cleanSceneLine(line) {
        let s = String(line || '').trim();
        s = s.replace(/^\*{1,2}|\*{1,2}$/g, '').trim();
        s = s.replace(/^(?:\[\d{1,2}:\d{2}[^\]]*\]\s*)/i, '');
        s = s.replace(/^(?:adegan|klip|scene|shot)\s*#?\d+\s*[:.\-\]]\s*/i, '');
        s = s.replace(/^(?:\d{1,4}[.)]\s+|[-•*]\s+)/, '');
        return s.replace(/\s+/g, ' ').trim();
    }

    function pickAutoCamera(idx, txt) {
        const s = String(txt || '').toLowerCase();
        if (/mengintip|celah|belakang|pintu/.test(s)) return 'ots';
        if (/menangis|tersenyum|kaget|takut|menoleh|tatap|"|“/.test(s)) return 'closeup';
        if (/berlari|berjalan|mengejar|menyusuri/.test(s)) return 'tracking';
        if (idx === 0) return 'wide';
        return idx % 2 === 0 ? 'dolly_in' : 'orbit';
    }

    function pickAutoMood(txt) {
        const s = String(txt || '').toLowerCase();
        if (/takut|panik|merinding|seram|gemetar|cemas/.test(s)) return 'scared';
        if (/kaget|terkejut|tiba-tiba|mendadak/.test(s)) return 'shocked';
        if (/senang|tersenyum|tertawa|lega|bahagia/.test(s)) return 'happy';
        if (/sedih|menangis|haru|pilu|kecewa/.test(s)) return 'sad';
        if (/marah|bentak|tegas|serius|waspada|berani/.test(s)) return 'serious';
        return 'natural';
    }

    function smartParseAiStory(rawText, lang) {
        const text = String(rawText || '').replace(/\r\n?/g, '\n').trim();
        if (!text) return null;

        const rawLines = text.split('\n').map((l) => l.trim()).filter(Boolean);
        const charMapByKey = new Map();
        const storyLines = [];

        const registerChar = (rawName, explicitDesc, contextTxt) => {
            const name = String(rawName || '').replace(/^[-•*\d.)\s]+|[:()]/g, '').trim();
            if (!name || name.length < 2 || name.length > 32) return null;
            const key = name.toLowerCase();
            if (STOP_NAMES.has(key)) return null;

            const cleanDesc = explicitDesc ? String(explicitDesc).replace(/\s+/g, ' ').trim() : '';
            const existing = charMapByKey.get(key);
            if (existing) {
                if (cleanDesc && !existing.hasExplicit) {
                    existing.appearance = cleanDesc;
                    existing.preset = 'custom';
                    existing.hasExplicit = true;
                }
                return existing;
            }
            const preset = guessPresetForChar(name, cleanDesc + ' ' + (contextTxt || ''));
            const entry = {
                id: uid('ch'),
                name,
                preset: cleanDesc ? 'custom' : preset.id,
                appearance: cleanDesc || (lang === 'id' ? preset.indo : preset.en),
                hasExplicit: Boolean(cleanDesc)
            };
            charMapByKey.set(key, entry);
            return entry;
        };

        let inCharSection = false;
        rawLines.forEach((line) => {
            const plainHead = line.replace(/^[-•*\d.)#\s*]+/, '').replace(/\*/g, '').trim();
            if (!plainHead || /^[:\-–]+$/.test(plainHead)) return;
            if (/^(?:judul|title)\s*[:\-]/i.test(plainHead)) return;
            if (/^(?:tokoh|karakter|pemeran)(?:\s+utama)?\s*[:\-]?$/i.test(plainHead)) {
                inCharSection = true;
                return;
            }
            if (/^(?:latar|setting|lokasi)\s*[:\-]?$/i.test(plainHead)) {
                inCharSection = false;
                return;
            }
            if (/^(?:adegan|cerita|alur|naskah|sinopsis|scene|dialog|daftar adegan)\s*(?:#?\d*)?\s*[:\-]?$/i.test(plainHead)) {
                inCharSection = false;
                return;
            }

            if (inCharSection) {
                const mDesc = line.match(/^[-•*\d.)\s]*([A-Za-zÀ-ÿ][A-Za-zÀ-ÿ\s]{1,26}?)\s*(?:\(([^)]+)\)|[:\-–]\s*(.+))$/);
                if (mDesc) {
                    registerChar(mDesc[1], (mDesc[2] || mDesc[3] || '').trim(), line);
                    return;
                }
            }

            // Cek deskripsi tokoh di dalam kurung: "Dimas (pria jaket hitam)"
            const inlineParen = /([A-Z][a-zA-ZÀ-ÿ]{1,20}(?:\s+[A-Z][a-zA-ZÀ-ÿ]{1,18})?)\s*\(([^)]{4,90})\)/g;
            let pm;
            while ((pm = inlineParen.exec(line)) !== null) {
                registerChar(pm[1], pm[2], line);
            }

            // Cek label dialog "Nama:"
            const spk = line.match(/^(?:[-•*\d.)\s]*)([A-Z][a-zA-ZÀ-ÿ]{1,20}(?:\s+[A-Z][a-zA-ZÀ-ÿ]{1,15})?)\s*:\s*(.+)$/);
            if (spk && !STOP_NAMES.has(spk[1].toLowerCase())) {
                registerChar(spk[1], '', line);
            }

            const cleaned = cleanSceneLine(line).replace(/\([^)]{4,90}\)/g, '').replace(/\s+/g, ' ').trim();
            const isExplicitDlgLine = /^(?:dialog(?:\s*\([^)]+\))?|narasi|voiceover|vo|suara|ucapan)\s*[:\-]/i.test(plainHead)
                || (/^[A-Z][a-zA-ZÀ-ÿ\s]{1,20}\s*:\s*/.test(plainHead) && !/^(?:latar|tempat|waktu|kamera|lokasi)\s*:/i.test(plainHead));

            if (isExplicitDlgLine && storyLines.length > 0) {
                const prevIdx = storyLines.length - 1;
                const prevItem = storyLines[prevIdx];
                if (typeof prevItem === 'string') {
                    storyLines[prevIdx] = { action: prevItem, dlgLines: [line] };
                } else if (prevItem) {
                    prevItem.dlgLines = prevItem.dlgLines || [];
                    prevItem.dlgLines.push(line);
                }
                return;
            }

            let cleanedScene = cleaned.replace(/^(?:adegan|klip|scene)\s*[:\-]+\s*/i, '').trim();
            if (!cleanedScene || cleanedScene.length < 4 || /^(?:adegan|tokoh|latar|dialog)\s*[:\-]?$/i.test(cleanedScene)) return;
            if (cleanedScene.length > 220) {
                splitSentencesRespectingQuotes(cleanedScene).forEach((s) => storyLines.push(s));
            } else {
                storyLines.push(cleanedScene);
            }
        });

        // Cari nama kapital yang sering muncul di naskah jika daftar tokoh masih minim
        if (charMapByKey.size === 0) {
            const counts = new Map();
            const capRe = /\b([A-Z][a-z]{2,18})\b/g;
            storyLines.forEach((item) => {
                const ln = typeof item === 'string' ? item : item.action;
                let m;
                while ((m = capRe.exec(ln)) !== null) {
                    const w = m[1];
                    if (STOP_NAMES.has(w.toLowerCase())) continue;
                    counts.set(w, (counts.get(w) || 0) + 1);
                }
            });
            Array.from(counts.entries())
                .sort((a, b) => b[1] - a[1])
                .slice(0, 4)
                .forEach(([w]) => registerChar(w, '', text));
        }

        const characters = Array.from(charMapByKey.values()).slice(0, 8).map(({ id, name, preset, appearance }) => ({
            id, name, preset, appearance
        }));
        if (!characters.length) {
            const p0 = CHAR_PRESETS[0];
            characters.push({ id: uid('ch'), name: 'Tokoh Utama', preset: p0.id, appearance: lang === 'id' ? p0.indo : p0.en });
        }

        const formatDlgLine = (rawStr) => {
            return String(rawStr || '')
                .trim()
                .replace(/^[-•*\d.)#\s*]+/, '')
                .replace(/^(?:dialog(?:\s*\(([^)]+)\))?|ucapan|suara)\s*[:\-]\s*/i, (_, p) => (p ? p.trim() + ': ' : ''))
                .trim();
        };

        const scenes = storyLines.map((item, idx) => {
            const unit = typeof item === 'string' ? item : item.action;
            const attachedLines = (typeof item === 'object' && Array.isArray(item.dlgLines))
                ? item.dlgLines.map(formatDlgLine).filter(Boolean)
                : [];

            const inlineSectionM = unit.match(/\s*(?:\||—|\bDialog\s*:)\s*(.+)$/i);
            let actionSource = inlineSectionM ? unit.slice(0, inlineSectionM.index).trim() : unit;
            let dialogue = attachedLines.join('\n');

            if (!dialogue && inlineSectionM) {
                dialogue = formatDlgLine(inlineSectionM[1]);
            }
            if (!dialogue) {
                const dlgMatch = unit.match(/"([^"]{2,300})"|“([^”]{2,300})”/);
                if (dlgMatch) {
                    const spoken = (dlgMatch[1] || dlgMatch[2] || '').trim();
                    const spkHitInline = characters.find((c) => unit.toLowerCase().indexOf(c.name.toLowerCase()) !== -1);
                    dialogue = spkHitInline ? (spkHitInline.name + ': "' + spoken + '"') : spoken;
                    actionSource = actionSource
                        .replace(/\s*(?:lalu\s+|kemudian\s+)?(?:sambil\s+)?(?:berkata|ujar|mengucapkan|ucap|bisik|membisikkan|tanya|bertanya|jawab|menjawab|teriak|berteriak|gumam|menggumam)(?:\s+[a-z]{3,16})*\s*[:,]?\s*(?:"[^"]{2,300}"|“[^”]{2,300}”)\s*/gi, ' ')
                        .replace(/\s*(?:"[^"]{2,300}"|“[^”]{2,300}”)\s*/g, ' ')
                        .trim();
                }
            }

            let action = actionSource.replace(/^[A-Za-zÀ-ÿ\s]{1,22}:\s*$/, '').replace(/\s+/g, ' ').trim();
            if (!action) action = dialogue ? 'percakapan antar tokoh dengan ekspresi realistis' : unit;

            const lowerAll = (unit + ' ' + dialogue).toLowerCase();
            const hits = [];
            characters.forEach((c) => {
                if (lowerAll.indexOf(c.name.toLowerCase()) !== -1) hits.push(c.id);
            });

            return {
                id: uid('sc'),
                camera: pickAutoCamera(idx, unit),
                mood: pickAutoMood(unit),
                charIds: hits.length ? hits : [characters[0].id],
                action,
                dialogue,
                done: false
            };
        });

        return {
            style: inferStyleFromText(text),
            setting: inferSettingFromText(text),
            characters,
            scenes
        };
    }

    function parseBulkDialogsIntoScenes(rawDialogs, scenes) {
        const text = String(rawDialogs || '').replace(/\r\n?/g, '\n').trim();
        if (!text || !scenes || !scenes.length) return 0;
        const lines = text.split('\n').map((l) => l.trim()).filter(Boolean);
        let updated = 0;
        let currentIdx = -1;
        let hasAnyNumbering = false;

        lines.forEach((l) => {
            if (/^(?:[-•*\s]*)?(?:adegan|klip|scene)?\s*#?(\d{1,3})\s*[:.)\-]/i.test(l)) {
                hasAnyNumbering = true;
            }
        });

        const cleanLine = (str) => str
            .replace(/^(?:dialog(?:\s*\(([^)]+)\))?)\s*[:\-]\s*/i, (_, p) => (p ? p.trim() + ': ' : ''))
            .trim();

        if (!hasAnyNumbering) {
            const blocks = text.split(/\n{2,}/).map((b) => b.trim()).filter(Boolean);
            const items = blocks.length > 1 ? blocks : lines;
            items.forEach((blk, idx) => {
                if (idx >= scenes.length) return;
                const val = blk.split('\n').map(cleanLine).filter(Boolean).join('\n');
                scenes[idx].dialogue = /^\((?:hening|tanpa dialog|diam|musik)\)$/i.test(val) ? '' : val;
                updated++;
            });
            return updated;
        }

        const buckets = new Map();
        lines.forEach((rawLine) => {
            const plain = rawLine.replace(/^[-•*\s]+|\*{1,2}/g, '').trim();
            if (!plain || /^(?:daftar\s+)?dialog\s*[:\-]?$/i.test(plain)) return;
            const numM = plain.match(/^(?:adegan|klip|scene)?\s*#?(\d{1,3})\s*[:.)\-]\s*(.*)$/i);
            if (numM) {
                const n = parseInt(numM[1], 10);
                currentIdx = (n >= 1 && n <= scenes.length) ? (n - 1) : -1;
                const rest = cleanLine(numM[2] || '');
                if (currentIdx !== -1) {
                    if (!buckets.has(currentIdx)) buckets.set(currentIdx, []);
                    if (rest && !/^\((?:hening|tanpa dialog|diam|musik)\)$/i.test(rest)) {
                        buckets.get(currentIdx).push(rest);
                    }
                }
            } else if (currentIdx !== -1) {
                const cont = cleanLine(plain);
                if (cont && !/^\((?:hening|tanpa dialog|diam|musik)\)$/i.test(cont)) {
                    buckets.get(currentIdx).push(cont);
                }
            }
        });

        buckets.forEach((arr, idx) => {
            scenes[idx].dialogue = arr.join('\n');
            updated++;
        });
        return updated;
    }

    function buildSimpleAiAskPrompt(durationSec) {
        const dur = Number(durationSec) || 15;
        return [
            'Dari cerita yang baru kita bahas, tolong tuliskan versi siap produksinya memakai teks biasa seperti ini (tanpa JSON/kode):',
            '',
            'Tokoh:',
            '- [Nama Tokoh 1] ([ciri wajah, usia, pakaian persis])',
            '- [Nama Tokoh 2] ([ciri wajah, usia, pakaian persis])',
            '',
            'Adegan (masing-masing berdurasi sekitar ' + dur + ' detik):',
            '1. [Nama Tokoh] melakukan aksi visual apa dan di mana. Jika ada ucapan tulis "..."',
            '2. [Lanjutan adegan berikutnya secara runtut dan nyambung...]'
        ].join('\n');
    }

    const DEFAULT_DATA = {
        style: 'realistic_film',
        duration: 15,
        lang: 'en',
        setting: SETTINGS[0].en,
        characters: [
            { id: 'c1', name: 'Dimas', preset: 'man_jacket', appearance: CHAR_PRESETS[0].en },
            { id: 'c2', name: 'Nadia', preset: 'woman_casual', appearance: CHAR_PRESETS[1].en }
        ],
        scenes: [
            {
                id: 'sc1',
                camera: 'tracking',
                mood: 'serious',
                charIds: ['c1'],
                action: 'berjalan pelan menyusuri trotoar jalanan kota saat hujan malam sambil melihat ponsel',
                dialogue: '',
                done: false
            },
            {
                id: 'sc2',
                camera: 'closeup',
                mood: 'shocked',
                charIds: ['c1', 'c2'],
                action: 'berhenti mendadak lalu menoleh kaget melihat Nadia berlari menghampiri membawa payung',
                dialogue: 'Dimas! Kita harus pergi sekarang sebelum terlambat!',
                done: false
            }
        ]
    };

    global.NuvgenPromptKit = {
        uid,
        CHAR_PRESETS,
        STYLES,
        CAMERAS,
        MOODS,
        SETTINGS,
        DEFAULT_DATA,
        buildCharacterPrompt,
        buildSceneImagePrompt,
        buildSceneVideoPrompt,
        smartParseAiStory,
        parseBulkDialogsIntoScenes,
        buildSimpleAiAskPrompt
    };
})(window);
