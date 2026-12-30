(function (global) {
    'use strict';

    function uid(prefix) {
        return (prefix || 'id') + '_' + Math.random().toString(36).slice(2, 8) + Date.now().toString(36).slice(-3);
    }

    const CHAR_PRESETS = [
        {
            id: 'sd_boy',
            label: '👦 Anak SD Laki-laki',
            en: '11-year-old Indonesian elementary school boy, short neat black hair, warm tan skin, crisp white uniform shirt with red tie, red shorts, dark blue backpack',
            id: 'anak laki-laki SD Indonesia usia 11 tahun, rambut hitam pendek rapi, kulit sawo matang, seragam putih merah lengkap dengan dasi merah, tas punggung biru gelap'
        },
        {
            id: 'sd_girl',
            label: '👧 Anak SD Perempuan',
            en: '11-year-old Indonesian elementary school girl, neat white hijab, warm kind face, crisp white-and-red school uniform, black school shoes',
            id: 'anak perempuan SD Indonesia usia 11 tahun berjilbab putih rapi, wajah ramah, seragam putih merah lengkap, sepatu hitam'
        },
        {
            id: 'youth_dark',
            label: '🧑 Pemuda Jaket Gelap',
            en: '20-year-old Indonesian young man, slightly messy black hair, dark navy hooded jacket over grey t-shirt, dark cargo pants',
            id: 'pemuda Indonesia usia 20 tahun, rambut hitam agak acak, jaket hoodie biru tua di atas kaos abu-abu, celana panjang gelap'
        },
        {
            id: 'girl_casual',
            label: '👩 Gadis Jaket / Kaos',
            en: '19-year-old Indonesian young woman, shoulder-length black hair tied back, olive utility jacket over white t-shirt, dark jeans',
            id: 'gadis Indonesia usia 19 tahun, rambut hitam sebahu diikat ke belakang, jaket hijau zaitun di atas kaos putih, celana jeans gelap'
        },
        {
            id: 'guard_man',
            label: '👴 Bapak Penjaga / Dewasa',
            en: '55-year-old Indonesian man, weathered kind face, thin greying mustache, dark security shirt and cap, holding a metal flashlight',
            id: 'bapak Indonesia usia 55 tahun berkumis tipis beruban, kemeja satpam gelap dan topi, memegang senter metal'
        },
        {
            id: 'teacher_woman',
            label: '👩‍🏫 Ibu Guru Batik',
            en: '35-year-old kind Indonesian female teacher, neat pastel hijab, traditional brown-gold batik blazer over dark skirt',
            id: 'ibu guru Indonesia usia 35 tahun ramah, jilbab pastel rapi, blazer batik cokelat keemasan'
        },
        {
            id: 'shadow_figure',
            label: '👤 Sosok Misterius',
            en: 'tall eerie silhouette in a worn dark raincoat, face obscured by deep shadow and mist',
            id: 'sosok tinggi misterius berjas hujan gelap usang, wajah tertutup bayangan gelap dan kabut'
        },
        {
            id: 'custom',
            label: '✏️ Tulis Ciri Sendiri',
            en: '',
            id: ''
        }
    ];

    const STYLES = {
        realistic_film: {
            label: '🎬 Film Nyata HD (Realistis)',
            en: 'photorealistic Indonesian cinema film still, 35mm film lens, natural skin pores and realistic fabric texture, authentic color grading, sharp focus',
            id: 'gaya film layar lebar Indonesia fotorealistis HD, lensa 35mm, tekstur kulit dan kain alami, pencahayaan nyata',
            audioEn: 'realistic ambient atmosphere, clear natural footsteps and room resonance',
            audioId: 'suara lingkungan alami, langkah kaki nyata, suasana ruang realistis'
        },
        horror_indo: {
            label: '👻 Horor Sinematik Gelap',
            en: 'dark atmospheric Indonesian horror movie look, 35mm film grain, moody teal-and-amber low-key lighting, volumetric mist, deep shadows, photorealistic',
            id: 'gaya film horor Indonesia gelap beratmosfer, pencahayaan remang teal dan lampu kuning redup, kabut tipis, fotorealistis',
            audioEn: 'eerie night silence, faint wind, creaking wood, slow cautious footsteps, subtle tense ambience',
            audioId: 'suasana malam mencekam, angin pelan, suara kayu berderit, langkah kaki pelan'
        },
        pixar_3d: {
            label: '🧸 Animasi 3D (Pixar/Disney)',
            en: 'high-end 3D Pixar-Disney animated film style, rich expressive face, soft cinematic lighting, clean stylized textures',
            id: 'animasi 3D gaya Pixar/Disney berkualitas tinggi, ekspresi wajah hidup, pencahayaan hangat lembut',
            audioEn: 'clean expressive film foley and warm gentle ambience',
            audioId: 'efek suara animasi jernih dan suasana hangat'
        },
        anime_ghibli: {
            label: '🌸 Anime Sinematik',
            en: 'detailed hand-painted anime film aesthetic inspired by Studio Ghibli, atmospheric lighting, clean expressive animation',
            id: 'gaya anime sinematik lukisan tangan detail dengan pencahayaan lembut yang indah',
            audioEn: 'soft breeze, gentle rustling leaves, serene film ambience',
            audioId: 'suara angin sepoi dan gemerisik daun ala anime'
        },
        nusantara_epic: {
            label: '🏛️ Kolosal Nusantara',
            en: 'epic Indonesian Nusantara historical cinema look, warm golden sunlight piercing tropical mist, rich traditional textiles, photorealistic',
            id: 'film kolosal Nusantara dengan cahaya senja keemasan menembus kabut tropis dan detail kain tradisional',
            audioEn: 'tropical breeze, subtle wooden bamboo and distant ambient atmosphere',
            audioId: 'suasana alam pedesaan Nusantara dengan angin tropis lembut'
        }
    };

    const CAMERAS = [
        { id: 'dolly_in', label: 'Dolly In (Maju Perlahan)', en: 'slow smooth dolly-in camera movement' },
        { id: 'tracking', label: 'Tracking (Mengikuti Jalan)', en: 'steady cinematic tracking camera following the subject' },
        { id: 'closeup', label: 'Close-Up Wajah & Ekspresi', en: 'dramatic close-up framing on the face and eyes' },
        { id: 'wide', label: 'Wide Shot (Perlihatkan Lokasi)', en: 'cinematic wide shot establishing character and full environment' },
        { id: 'ots', label: 'Dari Belakang Bahu / Mengintip', en: 'over-the-shoulder perspective looking forward tensely' },
        { id: 'orbit', label: 'Orbit Melingkar Halus', en: 'slow sweeping semi-orbit camera glide' },
        { id: 'handheld', label: 'Handheld Realistis (Tegang/Lari)', en: 'subtle realistic handheld camera motion following natural movement' }
    ];

    const MOODS = [
        { id: 'natural', label: 'Normal / Alami', en: 'with calm natural posture and realistic expression' },
        { id: 'scared', label: 'Ketakutan / Tegang', en: 'looking visibly tense, wide-eyed, and cautious' },
        { id: 'shocked', label: 'Kaget / Terkejut', en: 'freezing suddenly with startled eyes and tense reaction' },
        { id: 'happy', label: 'Senang / Lega', en: 'smiling warmly with genuine relief and bright eyes' },
        { id: 'sad', label: 'Sedih / Haru', en: 'with emotional teary eyes and heavy posture' },
        { id: 'serious', label: 'Serius / Fokus', en: 'with focused, determined eyes and steady stance' }
    ];

    const SETTINGS = [
        { id: 'malam_sekolah', label: '🏫 Koridor Sekolah Hujan Malam', en: 'dimly lit old Indonesian school hallway at rainy dark night, wet floor reflecting flickering corridor lights' },
        { id: 'hutan_malam', label: '🌲 Hutan Desa Berkabut Malam', en: 'dark misty Indonesian village forest path at midnight, tall trees swaying in drifting fog' },
        { id: 'kelas_siang', label: '☀️ Ruang Kelas Pagi Cerah', en: 'tidy Indonesian elementary school classroom in warm morning sunlight coming through windows' },
        { id: 'rumah_tua', label: '🕯️ Rumah Kayu Tua Remang', en: 'old vintage Indonesian wooden house interior lit dimly by a warm lamp casting long shadows' },
        { id: 'desa_senja', label: '🏡 Jalan Desa Senja Hangat', en: 'quiet Indonesian village pathway bathed in warm golden late-afternoon light' }
    ];

    const PHRASES = [
        [/\bberjalan pelan menyusuri\b|\bberjalan pelan di\b/gi, 'walks slowly and cautiously through'],
        [/\bberjalan cepat\b/gi, 'walks briskly'],
        [/\bberjalan\b/gi, 'walks steadily'],
        [/\bberlari panik\b|\bberlari ketakutan\b/gi, 'runs hurriedly in panic'],
        [/\bberlari\b/gi, 'runs forward'],
        [/\bmendadak berhenti\b|\bberhenti mendadak\b|\bberhenti\b/gi, 'stops abruptly in place'],
        [/\bmenoleh cepat ke belakang\b|\bmenoleh ke belakang\b/gi, 'turns head sharply over the shoulder'],
        [/\bmenoleh pelan\b|\bmenoleh\b/gi, 'slowly turns head'],
        [/\bmengintip lewat celah pintu\b|\bmengintip\b/gi, 'peeks cautiously through the slightly open doorway'],
        [/\bpintu kayu kelas terbuka sendiri\b|\bpintu terbuka sendiri\b|\bpintu terbuka\b/gi, 'the wooden door slowly creaks open by itself'],
        [/\bmenyorotkan senter ke depan\b|\bmenyorotkan senter\b|\bmembawa senter\b/gi, 'shining a narrow handheld flashlight beam forward'],
        [/\blampu kelas tiba-tiba menyala\b|\blampu menyala\b/gi, 'the overhead room light suddenly flickers on'],
        [/\bmelihat ke arah\b|\bmelihat\b/gi, 'looks attentively toward'],
        [/\bmengambil\b|\bmemungut\b/gi, 'picks up carefully'],
        [/\btersenyum ramah\b|\btersenyum\b/gi, 'smiles warmly'],
        [/\bmenahan napas\b/gi, 'holds breath tensely'],
        [/\bhujan malam\b|\bhujan deras\b/gi, 'rainy dark night'],
        [/\blorong sekolah\b|\bkoridor sekolah\b/gi, 'the school hallway'],
        [/\bdi depan pintu\b/gi, 'in front of the door'],
        [/\blalu\b|\bkemudian\b/gi, 'and then'],
        [/\bsambil\b/gi, 'while'],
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

    // 1. PROMPT KARAKTER (untuk menu Karakter Sheet / Gambar Nuvgen)
    function buildCharacterPrompt(charObj, styleKey, lang) {
        const st = STYLES[styleKey] || STYLES.realistic_film;
        const name = (charObj && charObj.name) || 'Karakter';
        const app = (charObj && charObj.appearance) || name;

        if (lang === 'id') {
            return 'Lembar referensi karakter (Character Sheet) menampilkan ' + name + ' (' + app + ') secara konsisten dari tampak depan jelas, tampak tiga perempat, dan tampak berdiri seluruh badan dengan pakaian yang persis sama. Latar belakang studio netral bersih, pencahayaan merata jelas, ' + st.id + '. Tanpa tulisan atau teks di gambar.';
        }
        return 'Consistent character reference sheet of "' + name + '": ' + app + '. Showing clear front-facing portrait, three-quarter view, and full-body standing pose wearing the exact same outfit and accessories, clean neutral studio background, even crisp lighting, identical facial features across all angles, ' + st.en + '. No text, no labels, no watermarks.';
    }

    // 2. PROMPT GAMBAR ADEGAN (untuk Keyframe / Frame Awal di Nuvgen)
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
                + (who || 'tokoh utama') + ' berada dalam momen awal ' + (cfg.action || 'adegan ini')
                + (setting ? ', berlatar ' + setting : '') + '. '
                + (sceneNum > 1 ? 'Pertahankan wajah, rambut, pakaian, dan suasana warna agar persis menyambung dengan adegan #' + (sceneNum - 1) + '. ' : '')
                + st.id + ', komposisi realistis sinematik tajam. Tanpa teks atau watermark.';
        }

        const charDesc = chars.map((c) => c.name + ' (' + (c.appearance || c.name) + ')').join(' and ');
        return 'Keyframe still photograph for Scene ' + sceneNum + ', ' + cam.en.replace('movement', 'framing').replace('motion', 'framing')
            + ' showing ' + (charDesc || 'the main character') + ' ' + mood.en + ', at the exact moment they ' + actionEn + '. '
            + (setting ? 'Environment: ' + setting + '. ' : '')
            + (sceneNum > 1 ? 'Maintain exact facial identity, hairstyle, outfit details, and lighting continuity matching the character reference and Scene ' + (sceneNum - 1) + '. ' : '')
            + st.en + ', ultra-realistic anatomy and natural lighting. No subtitles, no text, no watermarks.';
    }

    // 3. PROMPT GENERATE VIDEO (untuk tab Video 15d / 8d di Nuvgen / G Flow)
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

        if (lang === 'id') {
            const who = chars.map((c) => c.name).join(' dan ');
            return (useImgRef ? 'Mengikuti persis gambar adegan dan referensi karakter yang diunggah, ' : '')
                + (cam.label.split('(')[0].trim().toLowerCase()) + ' selama ' + dur + ' detik penuh secara halus dan realistis: '
                + (who ? who + ' ' : '') + (actionRaw || 'bergerak alami sesuai suasana adegan') + '. '
                + (sceneNum > 1 ? 'Jaga kesinambungan gerakan, ekspresi, wajah, baju, dan pencahayaan dari Adegan #' + (sceneNum - 1) + '. ' : '')
                + (!useImgRef && setting ? 'Latar: ' + setting + '. ' : '')
                + (dialogue ? 'Dialog suara bahasa Indonesia yang jernih: "' + dialogue + '". ' : '')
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
            ? 'Direct visual continuity from Scene ' + (sceneNum - 1) + ', keeping identical character faces, clothing folds, lighting, and location atmosphere with natural physics (subtle breathing, fabric sway, authentic eye contact).'
            : 'Natural human motion, realistic eye movement, authentic cloth physics, and steady lighting consistency.';

        const audio = dialogue
            ? 'Audio: clear spoken Indonesian dialogue saying "' + dialogue + '", blended with ' + st.audioEn + '.'
            : 'Audio: ' + st.audioEn + '.';

        return intro + ' ' + mood.en + ', ' + (charNames ? charNames + ' ' : '') + actionEn + ', ' + pacing + '. '
            + (!useImgRef && setting ? 'Set ' + setting + '. ' : '')
            + continuity + ' '
            + st.en + '. '
            + audio + ' Consistent identity throughout all ' + dur + ' seconds, no morphing, no distortion, no subtitles or watermarks.';
    }

    const DEFAULT_DATA = {
        style: 'horror_indo',
        duration: 15,
        lang: 'en',
        setting: SETTINGS[0].en,
        characters: [
            { id: 'c1', name: 'Raka', preset: 'sd_boy', appearance: CHAR_PRESETS[0].en },
            { id: 'c2', name: 'Salsa', preset: 'sd_girl', appearance: CHAR_PRESETS[1].en }
        ],
        scenes: [
            {
                id: 'sc1',
                camera: 'tracking',
                mood: 'scared',
                charIds: ['c1'],
                action: 'berjalan pelan menyusuri lorong sekolah yang gelap saat hujan malam sambil menyorotkan senter ke depan',
                dialogue: '',
                done: false
            },
            {
                id: 'sc2',
                camera: 'ots',
                mood: 'shocked',
                charIds: ['c1', 'c2'],
                action: 'mendadak berhenti di depan pintu kelas yang terbuka sendiri pelan-pelan lalu menoleh dengan kaget',
                dialogue: 'Sal, kamu dengar suara dari dalam kelas?',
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
        buildSceneVideoPrompt
    };
})(window);
