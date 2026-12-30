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

    function buildBlankFilmTemplate(project) {
        const p = project || {};
        const dur = Number(p.clipDuration) || 8;
        return {
            _panduan_untuk_AI: 'Isi seluruh field template film ini untuk rangkaian klip video pendek berdurasi ' + dur + ' detik per klip. Tulis "appearance" tokoh dan "settingLock" dalam Bahasa Inggris visual yang konsisten, lalu "action" dan "dialogue" sesuai alur cerita. Kembalikan HANYA JSON murni.',
            title: p.title || 'Judul Film Pendek Anda',
            styleLock: p.styleLock || 'realistic_film',
            clipDuration: dur,
            aspect: p.aspect || '16:9',
            promptLang: p.promptLang || 'en_id',
            settingLock: p.settingLock || 'Consistent location, lighting, weather, and mood description in English',
            story: 'Ringkasan alur cerita lengkap...',
            characters: [
                {
                    id: 'c1',
                    name: 'Nama Tokoh 1',
                    appearance: 'Detailed English visual appearance: age, ethnicity, hair, exact outfit colors & accessories (DO NOT change across clips)'
                }
            ],
            scenes: [
                {
                    action: 'Visual action happening during clip 1 (0s-' + dur + 's) with clear subject movement',
                    dialogue: 'Kalimat dialog Bahasa Indonesia (kosongkan jika tanpa ucapan)',
                    camera: 'establish',
                    charNames: ['Nama Tokoh 1']
                },
                {
                    action: 'Direct continuation from clip 1 for clip 2 (' + dur + 's-' + (dur * 2) + 's)',
                    dialogue: '',
                    camera: 'medium',
                    charNames: ['Nama Tokoh 1']
                }
            ]
        };
    }

    function buildAiMasterPrompt(opts) {
        const o = opts || {};
        const idea = String(o.idea || '').trim() || 'Cerita drama sekolah pendek yang seru dan menyentuh hati';
        const clipCount = Number(o.clipCount) > 0 ? Number(o.clipCount) : 5;
        const dur = Number(o.clipDuration) || 8;
        const ratio = o.aspect || '16:9';
        const styleKey = STYLE_LOCKS[o.styleLock] ? o.styleLock : 'realistic_film';
        const styleLabel = STYLE_LOCKS[styleKey].en;

        return [
            'Kamu adalah Sutradara & Penulis Skenario AI Video (Omni Flash / Veo / Nuvgen).',
            'Tolong buatkan proyek film pendek lengkap berdurasi ' + clipCount + ' klip × ' + dur + ' detik (rasio ' + ratio + ') tentang ide berikut:',
            '"' + idea + '"',
            '',
            'ATURAN PENTING AGAR VIDEO NYAMBUNG DI OMNI FLASH:',
            '1. Buat deskripsi visual karakter ("appearance") dalam Bahasa Inggris yang SANGAT SPESIFIK (usia, wajah, rambut, warna & model pakaian persis) supaya wajah & baju tokoh konsisten di semua klip.',
            '2. Buat "settingLock" dalam Bahasa Inggris untuk mengunci lokasi, cuaca, waktu, dan pencahayaan tetap sama.',
            '3. Pecah cerita menjadi tepat ' + clipCount + ' adegan/klip yang saling melanjutkan secara halus (masing-masing aksi pas untuk ' + dur + ' detik).',
            '4. Nilai "camera" wajib pilih dari: "establish", "follow", "medium", "closeup", "ots", "zoom_in", "wide_end".',
            '5. Nilai "styleLock" gunakan "' + styleKey + '" (' + styleLabel + ').',
            '6. Jika ada ucapan tokoh di adegan itu, isi "dialogue" dalam Bahasa Indonesia singkat yang cukup diucapkan dalam ' + dur + ' detik; jika adegan hening, isi "".',
            '',
            'WAJIB BALAS HANYA DENGAN 1 BLOK JSON VALID (di dalam ```json ... ```) TANPA TEKS PENJELASAN LAIN, mengikuti format persis ini:',
            '```json',
            JSON.stringify({
                title: 'Judul Film',
                styleLock: styleKey,
                clipDuration: dur,
                aspect: ratio,
                promptLang: o.promptLang || 'en_id',
                settingLock: 'Consistent English description of location, lighting, time of day, atmosphere',
                story: 'Ringkasan cerita utuh dari awal hingga akhir dalam Bahasa Indonesia',
                characters: [
                    { id: 'c1', name: 'NamaTokoh1', appearance: 'Exact English visual appearance (age, hair, clothes, props)' }
                ],
                scenes: [
                    {
                        action: 'Clear visual action for clip 1 (0-' + dur + 's) matching the story',
                        dialogue: 'Dialog Bahasa Indonesia singkat atau string kosong',
                        camera: 'establish',
                        charNames: ['NamaTokoh1']
                    }
                ]
            }, null, 2),
            '```'
        ].join('\n');
    }

    function mapFuzzyStyle(val) {
        const s = String(val || '').toLowerCase();
        if (STYLE_LOCKS[s]) return s;
        if (/horor|horror|seram|dark|ghost|misteri/.test(s)) return 'horror_indo';
        if (/pixar|3d|disney|cartoon/.test(s)) return 'pixar_3d';
        if (/anime|ghibli|2d/.test(s)) return 'anime_ghibli';
        if (/nusantara|kolosal|rakyat|epic/.test(s)) return 'nusantara_epic';
        return 'realistic_film';
    }

    function mapFuzzyCamera(val) {
        const s = String(val || '').toLowerCase();
        if (CAMERA_OPTIONS.some((c) => c.id === s)) return s;
        if (/establish|wide\s*open|intro/.test(s)) return 'establish';
        if (/follow|track|walk/.test(s)) return 'follow';
        if (/close|face|reaksi/.test(s)) return 'closeup';
        if (/ots|shoulder|pov|peek|intip/.test(s)) return 'ots';
        if (/zoom|push/.test(s)) return 'zoom_in';
        if (/pull|end|outro/.test(s)) return 'wide_end';
        return 'medium';
    }

    function parseAiProjectPayload(rawText) {
        const str = String(rawText || '').trim();
        if (!str) throw new Error('Tempelkan teks JSON balasan dari Gemini / AI terlebih dahulu.');

        let candidate = str;
        const fence = str.match(/```(?:json)?\s*([\s\S]*?)```/i);
        if (fence && fence[1]) {
            candidate = fence[1].trim();
        } else {
            const firstBrace = str.indexOf('{');
            const lastBrace = str.lastIndexOf('}');
            if (firstBrace !== -1 && lastBrace > firstBrace) {
                candidate = str.slice(firstBrace, lastBrace + 1);
            }
        }

        let data;
        try {
            data = JSON.parse(candidate);
        } catch (err1) {
            const cleanedTrailing = candidate.replace(/,\s*([}\]])/g, '$1');
            try {
                data = JSON.parse(cleanedTrailing);
            } catch (err2) {
                throw new Error('Format JSON dari AI belum terbaca. Pastikan menyalin mulai dari { sampai } secara utuh.');
            }
        }

        if (!data || typeof data !== 'object' || Array.isArray(data)) {
            throw new Error('Isi JSON harus berupa objek proyek film ({ ... }).');
        }

        const rawChars = Array.isArray(data.characters) ? data.characters : [];
        const chars = rawChars.map((c, idx) => {
            if (typeof c === 'string') {
                return { id: uid('ch'), name: c.trim() || ('Tokoh ' + (idx + 1)), preset: 'custom', appearance: c.trim() };
            }
            return {
                id: String((c && c.id) || uid('ch')),
                name: String((c && (c.name || c.nama)) || ('Tokoh ' + (idx + 1))),
                preset: 'custom',
                appearance: String((c && (c.appearance || c.visual || c.description || c.ciri)) || '')
            };
        });
        if (!chars.length) {
            chars.push({ id: uid('ch'), name: 'Tokoh 1', preset: 'sd_boy', appearance: CHAR_PRESETS[0].en });
        }

        const nameToId = {};
        const idSet = new Set();
        chars.forEach((c) => {
            idSet.add(c.id);
            nameToId[c.name.trim().toLowerCase()] = c.id;
        });

        const rawScenes = Array.isArray(data.scenes) ? data.scenes : (Array.isArray(data.clips) ? data.clips : []);
        const scenes = rawScenes.map((sc) => {
            const obj = sc && typeof sc === 'object' ? sc : { action: String(sc || '') };
            const action = String(obj.action || obj.visual_action || obj.description || obj.deskripsi || obj.title || '').trim();
            const dialogue = String(obj.dialogue || obj.dialog || '').trim();
            const refs = Array.isArray(obj.charIds) ? obj.charIds
                : (Array.isArray(obj.charNames) ? obj.charNames
                    : (Array.isArray(obj.characters) ? obj.characters : []));

            const resolvedIds = [];
            refs.forEach((ref) => {
                const key = String(ref || '').trim();
                if (!key) return;
                if (idSet.has(key) && !resolvedIds.includes(key)) {
                    resolvedIds.push(key);
                } else if (nameToId[key.toLowerCase()] && !resolvedIds.includes(nameToId[key.toLowerCase()])) {
                    resolvedIds.push(nameToId[key.toLowerCase()]);
                }
            });

            return {
                id: String(obj.id || uid('clip')),
                action,
                dialogue,
                camera: mapFuzzyCamera(obj.camera || obj.shot),
                charIds: resolvedIds.length ? resolvedIds : detectCharactersInText(action + ' ' + dialogue, chars),
                done: Boolean(obj.done)
            };
        }).filter((sc) => sc.action || sc.dialogue);

        const storyFallback = scenes.map((s) => s.action + (s.dialogue ? ' "' + s.dialogue + '"' : '')).join('\n');

        return {
            title: String(data.title || data.judul || 'Proyek Film AI'),
            styleLock: mapFuzzyStyle(data.styleLock || data.style || data.genre),
            clipDuration: Number(data.clipDuration) || 8,
            aspect: ['16:9', '9:16', '1:1'].includes(data.aspect) ? data.aspect : '16:9',
            promptLang: ['en_id', 'en', 'id'].includes(data.promptLang) ? data.promptLang : 'en_id',
            settingLock: String(data.settingLock || data.setting || data.latar || ''),
            story: String(data.story || data.synopsis || storyFallback),
            characters: chars,
            scenes
        };
    }

    global.SDPromptEngine = {
        uid,
        CHAR_PRESETS,
        STYLE_LOCKS,
        SETTING_PRESETS,
        CAMERA_OPTIONS,
        TEMPLATES,
        buildClipsFromStory,
        buildClipPrompt,
        buildBlankFilmTemplate,
        buildAiMasterPrompt,
        parseAiProjectPayload
    };
})(window);
