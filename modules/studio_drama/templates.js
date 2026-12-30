(function (global) {
    'use strict';

    function uid(prefix) {
        return (prefix || 'id') + '_' + Math.random().toString(36).slice(2, 8) + Date.now().toString(36).slice(-3);
    }

    const CHAR_PRESETS = [
        {
            id: 'sd_boy',
            label: '👦 Anak SD Laki-laki (Seragam)',
            en: '11-year-old Indonesian elementary school boy, short neat black hair, wearing crisp white shirt with red tie and red shorts, small dark blue backpack',
            id: 'anak laki-laki SD Indonesia usia 11 tahun, rambut hitam pendek rapi, seragam putih merah lengkap, ransel biru gelap'
        },
        {
            id: 'sd_girl',
            label: '👧 Anak SD Perempuan (Seragam)',
            en: '11-year-old Indonesian elementary school girl wearing white hijab, neat white-and-red school uniform, black shoes',
            id: 'anak perempuan SD Indonesia usia 11 tahun berjilbab putih, seragam putih merah rapi, sepatu hitam'
        },
        {
            id: 'youth_dark',
            label: '🧑 Pemuda Indonesia (Jaket Gelap)',
            en: '20-year-old Indonesian young man, messy dark hair, wearing faded dark navy hooded jacket over grey t-shirt, dark cargo pants',
            id: 'pemuda Indonesia usia 20 tahun, rambut hitam agak acak, jaket hoodie biru tua pudar, kaos abu-abu, celana gelap'
        },
        {
            id: 'girl_casual',
            label: '👩 Gadis Muda (Jaket/Kaos)',
            en: '19-year-old Indonesian young woman, shoulder-length black hair tied back, wearing olive jacket over white shirt, jeans',
            id: 'gadis Indonesia usia 19 tahun, rambut hitam sebahu diikat, jaket hijau zaitun, kaos putih, celana jeans'
        },
        {
            id: 'guard_man',
            label: '👴 Bapak Penjaga / Orang Tua',
            en: '55-year-old Indonesian man with thin greying mustache, wearing dark security/safari shirt and cap, holding a classic metal flashlight',
            id: 'bapak Indonesia usia 55 tahun berkumis tipis beruban, kemeja dinas gelap, topi, memegang senter metal klasik'
        },
        {
            id: 'teacher_woman',
            label: '👩‍🏫 Ibu Guru Batik / Rapi',
            en: '35-year-old kind Indonesian female teacher wearing neat pastel headscarf and traditional batik blazer over skirt',
            id: 'ibu guru Indonesia usia 35 tahun ramah berjilbab pastel dan blazer batik rapi'
        },
        {
            id: 'shadow_figure',
            label: '👤 Sosok Misterius Berjubah/Gelap',
            en: 'tall eerie shadowy silhouette in a tattered dark raincoat, face obscured by darkness and drifting mist',
            id: 'sosok tinggi misterius berjas hujan gelap lusuh, wajah tertutup bayangan gelap dan kabut'
        },
        {
            id: 'custom',
            label: '✏️ Tulis Ciri Sendiri',
            en: '',
            id: ''
        }
    ];

    const STYLE_LOCKS = {
        horror_indo: {
            en: 'Dark atmospheric Indonesian horror cinema, 35mm film grain, moody teal-and-amber low-key lighting, deep shadows, volumetric fog, photorealistic, consistent color grading',
            id: 'Gaya film horor sinematik Indonesia gelap beratmosfer, pencahayaan kontras redup teal dan kuning lampu tua, kabut tipis, fotorealistis, warna konsisten',
            sfxEn: 'eerie night ambience, distant wind, subtle tense low rumble, natural footsteps',
            sfxId: 'suasana malam sunyi, angin pelan, degup ketegangan halus, langkah kaki nyata'
        },
        realistic_film: {
            en: 'Photorealistic Indonesian drama film, 35mm lens, natural skin texture, smooth motion, realistic cinematic lighting, consistent color palette',
            id: 'Gaya film drama Indonesia realistis layar lebar, tekstur kulit alami, pencahayaan sinematik natural, gerakan halus konsisten',
            sfxEn: 'natural room/outdoor ambience, clear footsteps, gentle realistic atmosphere',
            sfxId: 'suara lingkungan alami, langkah kaki jelas, suasana drama realistis'
        },
        pixar_3d: {
            en: 'High-quality 3D Pixar-Disney inspired animated film, expressive faces, soft warm lighting, rich detailed textures, vibrant cohesive color palette',
            id: 'Animasi 3D kualitas tinggi bergaya Pixar/Disney, ekspresi wajah hidup, pencahayaan hangat lembut, warna cerah konsisten',
            sfxEn: 'clean expressive animated foley sounds, gentle uplifting background ambience',
            sfxId: 'efek suara animasi ekspresif jernih, suasana hangat ramah anak'
        },
        anime_ghibli: {
            en: 'Hand-painted anime film aesthetic inspired by Studio Ghibli, soft sunlit highlights, detailed painted backgrounds, expressive cel animation',
            id: 'Gaya film anime sinematik ala Studio Ghibli, latar lukis detail lembut, ekspresi karakter hidup, warna harmonis',
            sfxEn: 'gentle wind chimes, rustling leaves, serene atmospheric ambience',
            sfxId: 'gemerisik daun, angin lembut, suasana tenang ala film anime'
        },
        nusantara_epic: {
            en: 'Cinematic Indonesian Nusantara historical folklore film, golden warm sunlight piercing tropical mist, rich traditional textures, dramatic movie composition',
            id: 'Film kolosal cerita rakyat Nusantara Indonesia, cahaya emas hangat menembus kabut tropis, tekstur tradisional detail',
            sfxEn: 'tropical forest ambience, faint wooden bamboo/gamelan resonance, dramatic air',
            sfxId: 'suasana alam desa Nusantara, alunan bambu/gamelan halus, nuansa epik'
        }
    };

    const SETTING_PRESETS = {
        malam_sekolah: 'Old Indonesian school hallway at rainy dark night, wet tiled floor reflecting flickering fluorescent corridor lights and raindrops outside',
        hutan_malam: 'Dark misty Indonesian village forest path at midnight, tall tropical trees swaying in fog, narrow beam of flashlight cutting through darkness',
        kelas_siang: 'Bright clean Indonesian elementary school classroom in morning sunlight, wooden desks in neat rows, chalkboard and wall posters',
        rumah_tua: 'Dimly lit vintage Indonesian wooden house interior at night, warm oil lamp/dim bulb casting long shadows on carved wooden walls',
        desa_nusantara: 'Traditional Indonesian village pathway at golden late afternoon sunset, bamboo fences, lush green hills in soft warm mist'
    };

    const CAMERA_OPTIONS = [
        { id: 'establish', label: 'Wide Establishing (Perkenalan Lokasi)', en: 'Slow cinematic wide establishing shot showing the full setting and character entering' },
        { id: 'follow', label: 'Tracking Mengikuti (Jalan dari Belakang/Samping)', en: 'Smooth handheld medium tracking shot following the character steadily as they move forward' },
        { id: 'medium', label: 'Medium Shot (Setengah Badan + Ekspresi)', en: 'Steady medium shot framing waist-up, clearly capturing body language and facial expression' },
        { id: 'closeup', label: 'Close-Up Wajah (Reaksi / Tegang)', en: 'Intimate dramatic close-up on the face capturing subtle eye movement, breath, and emotion' },
        { id: 'ots', label: 'Over-the-Shoulder / POV Mengintip', en: 'Over-the-shoulder perspective looking past the character toward the focal point ahead' },
        { id: 'zoom_in', label: 'Push-In Lambat (Fokus Objek / Pintu)', en: 'Slow dramatic camera push-in narrowing focus onto the subject and building tension' },
        { id: 'wide_end', label: 'Wide Pull-Back (Penutup Adegan)', en: 'Gentle slow camera pull-back revealing both characters in harmony as the scene concludes' }
    ];

    const TEMPLATES = [
        {
            id: 'horor_sekolah',
            label: '🏫 Horor Misteri Sekolah (4×8d)',
            desc: '4 klip × 8 detik: koridor malam hujan, pintu kelas bergerak, kejutan.',
            data: {
                title: 'Misteri Kelas Tengah Malam',
                styleLock: 'horror_indo',
                clipDuration: 8,
                aspect: '16:9',
                promptLang: 'en_id',
                settingLock: SETTING_PRESETS.malam_sekolah,
                characters: [
                    { id: 'c1', name: 'Raka', preset: 'sd_boy', appearance: CHAR_PRESETS[0].en },
                    { id: 'c2', name: 'Salsa', preset: 'sd_girl', appearance: CHAR_PRESETS[1].en },
                    { id: 'c3', name: 'Pak Penjaga', preset: 'guard_man', appearance: CHAR_PRESETS[4].en }
                ],
                story: 'Raka berjalan pelan di lorong sekolah yang gelap saat hujan malam sambil menyorotkan senter kecil.\nTiba-tiba Raka dan Salsa melihat pintu kelas enam sedikit terbuka dan terdengar suara kursi bergeser dari dalam.\nRaka memberanikan diri mengintip ke celah pintu kelas yang gelap sambil menahan napas ketakutan.\nLampu kelas mendadak menyala dan ternyata Pak Penjaga sekolah sedang merapikan bangku sambil tersenyum ramah.'
            }
        },
        {
            id: 'horor_hutan',
            label: '🕯️ Teror Hutan / Desa Malam (4×8d)',
            desc: 'Cocok gaya klip gelap misteri hutan/rumah tua.',
            data: {
                title: 'Suara di Jalan Hutan Malam',
                styleLock: 'horror_indo',
                clipDuration: 8,
                aspect: '16:9',
                promptLang: 'en_id',
                settingLock: SETTING_PRESETS.hutan_malam,
                characters: [
                    { id: 'c1', name: 'Dimas', preset: 'youth_dark', appearance: CHAR_PRESETS[2].en },
                    { id: 'c2', name: 'Sosok Kabut', preset: 'shadow_figure', appearance: CHAR_PRESETS[6].en }
                ],
                story: 'Dimas berjalan sendirian menyusuri jalan setapak hutan berkabut tengah malam hanya diterangi senter ponsel.\nDimas tiba-tiba berhenti dan menoleh cepat ke belakang karena mendengar ranting terinjak di antara pepohonan gelap.\nDari balik kabut tebal muncul sosok tinggi berjas hujan gelap berdiri diam menatap ke arah cahaya senter.\nDimas berbalik berlari cepat menembus kabut sementara cahaya senter berguncang hebat.'
            }
        },
        {
            id: 'jujur_sd',
            label: '⚖️ Kejujuran di Sekolah (4×8d)',
            desc: 'Drama positif anak SD menemukan dompet dan mengembalikannya.',
            data: {
                title: 'Jujur Itu Hebat',
                styleLock: 'realistic_film',
                clipDuration: 8,
                aspect: '16:9',
                promptLang: 'en_id',
                settingLock: SETTING_PRESETS.kelas_siang,
                characters: [
                    { id: 'c1', name: 'Raka', preset: 'sd_boy', appearance: CHAR_PRESETS[0].en },
                    { id: 'c2', name: 'Bu Guru', preset: 'teacher_woman', appearance: CHAR_PRESETS[5].en }
                ],
                story: 'Raka melihat sebuah dompet terjatuh di lantai dekat meja kelas yang kosong pada jam istirahat.\nRaka memungut dompet itu dengan wajah kaget namun langsung berniat mengembalikannya.\nRaka mengetuk ruang guru lalu menyerahkan dompet tersebut kepada Bu Guru dengan sopan.\nBu Guru tersenyum bangga dan menepuk pundak Raka sambil memuji sikap jujurnya.'
            }
        },
        {
            id: 'fabel_3d',
            label: '🦁 Fabel Animasi 3D (3×8d)',
            desc: 'Gaya animasi 3D ceria cerita anak sekolah.',
            data: {
                title: 'Petualangan Kebun Sekolah',
                styleLock: 'pixar_3d',
                clipDuration: 8,
                aspect: '16:9',
                promptLang: 'en_id',
                settingLock: SETTING_PRESETS.desa_nusantara,
                characters: [
                    { id: 'c1', name: 'Raka', preset: 'sd_boy', appearance: CHAR_PRESETS[0].en },
                    { id: 'c2', name: 'Salsa', preset: 'sd_girl', appearance: CHAR_PRESETS[1].en }
                ],
                story: 'Raka dan Salsa berlari gembira menyiram tanaman sayuran di kebun hijau sekolah pada pagi cerah.\nTiba-tiba seekor kupu-kupu besar berwarna biru hinggap di bunga matahari membuat mereka tertawa takjub.\nRaka dan Salsa mengangkat jempol ke arah kamera dengan penuh semangat menjaga alam.'
            }
        },
        {
            id: 'kosong',
            label: '✨ Mulai Kosong / Cerita Sendiri',
            desc: 'Tulis tokoh dan alur cerita Anda sendiri secara bebas.',
            data: {
                title: 'Drama AI Baru',
                styleLock: 'realistic_film',
                clipDuration: 8,
                aspect: '16:9',
                promptLang: 'en_id',
                settingLock: '',
                characters: [
                    { id: 'c1', name: 'Tokoh 1', preset: 'sd_boy', appearance: CHAR_PRESETS[0].en }
                ],
                story: ''
            }
        }
    ];

    const ID_TO_EN_HINTS = [
        [/\bberjalan pelan\b/gi, 'walking slowly and cautiously'],
        [/\bberlari cepat\b/gi, 'running fast'],
        [/\bmenoleh cepat\b/gi, 'quickly turning head back'],
        [/\bmengintip\b/gi, 'peeking nervously'],
        [/\bmenahan napas\b/gi, 'holding breath tensely'],
        [/\bketakutan\b/gi, 'looking terrified'],
        [/\btersenyum ramah\b/gi, 'smiling warmly'],
        [/\bsenter kecil\b|\bsenter\b/gi, 'small glowing flashlight'],
        [/\bpintu kelas\b/gi, 'wooden classroom door'],
        [/\bhujan malam\b/gi, 'rainy dark night'],
        [/\blorong sekolah\b/gi, 'school hallway corridor'],
        [/\blampu .* menyala\b/gi, 'overhead room lights suddenly turning on'],
        [/\bkabut tebal\b|\bkabut\b/gi, 'thick drifting fog']
    ];

    function translateActionSnippet(text) {
        let out = String(text || '').trim();
        ID_TO_EN_HINTS.forEach(([re, rep]) => {
            out = out.replace(re, rep);
        });
        return out;
    }

    function splitIntoBalancedSegments(rawStory, targetCount) {
        const clean = String(rawStory || '').replace(/\r\n?/g, '\n').trim();
        if (!clean) return [];

        let rawUnits = clean
            .split(/\n+|(?<=[.!?])\s+/)
            .map((s) => s.trim())
            .filter(Boolean);

        if (!rawUnits.length) return [];

        const want = Number(targetCount);
        if (!want || want <= 0 || want === rawUnits.length) {
            return rawUnits;
        }

        if (rawUnits.length > want) {
            const grouped = [];
            for (let i = 0; i < want; i++) {
                const sIdx = Math.floor((i * rawUnits.length) / want);
                const eIdx = Math.floor(((i + 1) * rawUnits.length) / want);
                grouped.push(rawUnits.slice(sIdx, Math.max(sIdx + 1, eIdx)).join(' '));
            }
            return grouped;
        }

        // Split longest units cleanly at commas or mid-point until reaching target count
        const expanded = rawUnits.slice();
        while (expanded.length < want) {
            let longestIdx = 0;
            for (let i = 1; i < expanded.length; i++) {
                if (expanded[i].length > expanded[longestIdx].length) longestIdx = i;
            }
            const target = expanded[longestIdx];
            const commaParts = target.split(/,\s+|\s+(?:lalu|kemudian|dan tiba-tiba|tiba-tiba)\s+/i).filter(Boolean);
            if (commaParts.length >= 2) {
                const mid = Math.ceil(commaParts.length / 2);
                expanded.splice(longestIdx, 1, commaParts.slice(0, mid).join(', '), commaParts.slice(mid).join(', '));
            } else {
                const words = target.split(/\s+/);
                if (words.length < 4) break;
                const midW = Math.ceil(words.length / 2);
                expanded.splice(longestIdx, 1, words.slice(0, midW).join(' '), words.slice(midW).join(' '));
            }
        }
        return expanded;
    }

    function pickCameraForIndex(idx, total, actionTxt) {
        const lower = String(actionTxt || '').toLowerCase();
        if (/mengintip|celah|di balik|belakang/i.test(lower)) return 'ots';
        if (/wajah|kaget|takut|menoleh|tersenyum|napas/i.test(lower)) return 'closeup';
        if (/berlari|berjalan|menyusuri/i.test(lower)) return 'follow';
        if (idx === 0) return 'establish';
        if (idx === total - 1 && total >= 3) return 'wide_end';
        return idx % 2 === 1 ? 'medium' : 'zoom_in';
    }

    function detectCharactersInText(text, characters) {
        const lower = String(text || '').toLowerCase();
        const hits = [];
        (characters || []).forEach((ch) => {
            const name = String(ch.name || '').trim().toLowerCase();
            if (name && lower.indexOf(name) !== -1) {
                hits.push(ch.id);
            }
        });
        if (!hits.length && characters && characters.length) {
            hits.push(characters[0].id);
        }
        return hits;
    }

    function extractDialogueHint(text) {
        const m = String(text || '').match(/"([^"]{2,140})"|“([^”]{2,140})”/);
        return m ? (m[1] || m[2] || '').trim() : '';
    }

    function buildClipsFromStory(storyText, targetClips, characters) {
        const units = splitIntoBalancedSegments(storyText, targetClips === 'auto' ? 0 : Number(targetClips));
        return units.map((unit, idx) => ({
            id: uid('clip'),
            action: unit.replace(/"([^"]{2,140})"|“([^”]{2,140})”/g, '').replace(/\s+/g, ' ').trim() || unit,
            dialogue: extractDialogueHint(unit),
            camera: pickCameraForIndex(idx, units.length, unit),
            charIds: detectCharactersInText(unit, characters),
            done: false
        }));
    }

    function buildClipPrompt(project, clip, clipIdx, totalClips) {
        const lang = project.promptLang || 'en_id';
        const style = STYLE_LOCKS[project.styleLock] || STYLE_LOCKS.realistic_film;
        const camObj = CAMERA_OPTIONS.find((c) => c.id === clip.camera) || CAMERA_OPTIONS[0];
        const dur = Number(project.clipDuration) || 8;
        const ratio = project.aspect || '16:9';

        const charMap = {};
        (project.characters || []).forEach((c) => { charMap[c.id] = c; });
        const activeChars = (clip.charIds || []).map((id) => charMap[id]).filter(Boolean);

        const charDescEn = activeChars.map((c) => (c.name + ' (' + (c.appearance || c.name) + ')')).join('; ');
        const charDescId = activeChars.map((c) => (c.name + ' (' + (c.appearance || c.name) + ')')).join('; ');

        const actionClean = String(clip.action || '').trim();
        const dialogueClean = String(clip.dialogue || '').trim();
        const settingClean = String(project.settingLock || '').trim();

        if (lang === 'id') {
            const parts = [
                '[' + ratio + ' | Klip ' + (clipIdx + 1) + '/' + totalClips + ' | Durasi ' + dur + ' detik]',
                'GAYA VISUAL TETAP: ' + style.id + '.',
                clipIdx > 0 ? 'KESINAMBUNGAN: Lanjutkan langsung gerakan & posisi akhir dari Klip #' + clipIdx + ', pertahankan wajah, pakaian, dan pencahayaan yang persis sama.' : '',
                charDescId ? 'KARAKTER TETAP (JANGAN UBAH WAJAH/BAJU): ' + charDescId + '.' : '',
                settingClean ? 'LATAR & PENCAHAYAAN TETAP: ' + settingClean + '.' : '',
                'KAMERA: ' + camObj.label + '.',
                actionClean ? 'AKSI ADEGAN (' + dur + ' DETIK): ' + actionClean + '.' : '',
                dialogueClean ? 'DIALOG SUARA BAHASA INDONESIA: "' + dialogueClean + '".' : '',
                'AUDIO SUASANA: ' + style.sfxId + '. Tanpa teks layar atau watermark.'
            ].filter(Boolean);
            return parts.join('\n');
        }

        const enAction = lang === 'en' ? translateActionSnippet(actionClean) : actionClean;
        const parts = [
            style.en + '. Aspect ratio ' + ratio + ', ' + dur + '-second continuous single-shot clip (Scene ' + (clipIdx + 1) + ' of ' + totalClips + ').',
            clipIdx > 0 ? 'CONTINUITY: Direct seamless continuation from the exact end state of Clip #' + clipIdx + ', preserving identical character faces, outfits, lighting, and location.' : '',
            charDescEn ? 'LOCKED CHARACTER(S): ' + charDescEn + '.' : '',
            settingClean ? 'CONSISTENT ENVIRONMENT & LIGHTING: ' + settingClean + '.' : '',
            'CAMERA: ' + camObj.en + '.',
            enAction ? 'ACTION BEAT (0s-' + dur + 's): ' + enAction + '.' : '',
            dialogueClean ? (lang === 'en' ? 'SPOKEN DIALOGUE: "' + dialogueClean + '".' : 'SPOKEN INDONESIAN DIALOGUE (clear voice): "' + dialogueClean + '".') : '',
            'AUDIO & QUALITY: ' + style.sfxEn + ', smooth natural motion, no morphing, no text overlays, no watermarks.'
        ].filter(Boolean);

        return parts.join('\n');
    }

    global.SDPromptEngine = {
        uid,
        CHAR_PRESETS,
        STYLE_LOCKS,
        SETTING_PRESETS,
        CAMERA_OPTIONS,
        TEMPLATES,
        buildClipsFromStory,
        buildClipPrompt
    };
})(window);
