(function (global) {
    'use strict';

    function uid(prefix) {
        return (prefix || 'id') + '_' + Math.random().toString(36).slice(2, 8) + Date.now().toString(36).slice(-3);
    }

    const CHAR_PRESETS = [
        {
            id: 'sd_boy',
            label: '👦 Anak SD Laki-laki',
            en: 'an 11-year-old Indonesian elementary school boy with short neat black hair wearing a crisp white shirt, red tie, red shorts, and a dark blue backpack',
            id: 'anak laki-laki SD Indonesia usia 11 tahun berseragam putih merah rapi dan tas biru gelap'
        },
        {
            id: 'sd_girl',
            label: '👧 Anak SD Perempuan',
            en: 'an 11-year-old Indonesian elementary school girl wearing a neat white hijab, red-and-white school uniform, and black shoes',
            id: 'anak perempuan SD Indonesia usia 11 tahun berjilbab putih dan seragam putih merah rapi'
        },
        {
            id: 'youth_dark',
            label: '🧑 Pemuda Jaket Gelap',
            en: 'a 20-year-old Indonesian young man with slightly messy black hair wearing a faded dark navy hooded jacket over a grey t-shirt and dark pants',
            id: 'pemuda Indonesia usia 20 tahun berambut hitam dengan jaket hoodie biru tua dan celana gelap'
        },
        {
            id: 'girl_casual',
            label: '👩 Gadis Jaket/Kaos',
            en: 'a 19-year-old Indonesian young woman with shoulder-length black hair tied back, wearing an olive jacket over a white shirt and jeans',
            id: 'gadis Indonesia usia 19 tahun berambut hitam diikat dengan jaket hijau zaitun dan jeans'
        },
        {
            id: 'guard_man',
            label: '👴 Bapak Penjaga / Dewasa',
            en: 'a 55-year-old Indonesian man with a thin greying mustache wearing a dark security shirt and cap, holding a classic metal flashlight',
            id: 'bapak Indonesia usia 55 tahun berkumis tipis beruban memakai seragam dinas gelap dan membawa senter'
        },
        {
            id: 'teacher_woman',
            label: '👩‍🏫 Ibu Guru Batik',
            en: 'a kind 35-year-old Indonesian female teacher wearing a neat pastel headscarf and traditional batik blazer',
            id: 'ibu guru Indonesia usia 35 tahun ramah berjilbab pastel dan blazer batik rapi'
        },
        {
            id: 'shadow_figure',
            label: '👤 Sosok Misterius',
            en: 'a tall eerie shadowy figure wearing a tattered dark raincoat with face hidden in deep shadow and drifting mist',
            id: 'sosok tinggi misterius berjas hujan gelap lusuh dengan wajah tersembunyi di balik bayangan dan kabut'
        },
        {
            id: 'custom',
            label: '✏️ Kustom Sendiri',
            en: '',
            id: ''
        }
    ];

    const STYLES = {
        horror_indo: {
            label: '👻 Horor Sinematik Gelap',
            en: 'Dark atmospheric Indonesian horror cinema, 35mm film lens, moody teal-and-amber low-key lighting, volumetric mist, deep dramatic shadows, photorealistic',
            id: 'gaya film horor sinematik Indonesia gelap beratmosfer, pencahayaan kontras redup, kabut tipis dramatis, fotorealistis',
            audioEn: 'eerie night silence, faint distant wind, slow footsteps, subtle low suspense rumble',
            audioId: 'suasana malam hening mencekam, angin pelan, suara langkah kaki nyata'
        },
        realistic_film: {
            label: '🎬 Film Nyata HD (Realistis)',
            en: 'Photorealistic Indonesian cinema film look, 35mm lens shallow depth of field, natural skin textures, authentic cinematic color grading',
            id: 'gaya film layar lebar Indonesia realistis HD, kedalaman fokus sinematik, warna alami film',
            audioEn: 'natural ambient atmosphere, crisp realistic foley and footsteps',
            audioId: 'suara lingkungan alami yang jernih dan realistis'
        },
        pixar_3d: {
            label: '🧸 Animasi 3D (Gaya Pixar)',
            en: 'High-quality 3D Pixar-Disney animated film style, warm expressive lighting, charming detailed textures, vibrant cohesive color palette',
            id: 'animasi 3D berkualitas tinggi bergaya Pixar, ekspresi hidup, warna cerah hangat',
            audioEn: 'clean playful ambient sounds, gentle expressive background score',
            audioId: 'efek suara animasi jernih dan hangat'
        },
        anime_ghibli: {
            label: '🌸 Anime Sinematik',
            en: 'Hand-painted anime film aesthetic inspired by Studio Ghibli, detailed painted background, soft glowing highlights, fluid cel motion',
            id: 'gaya film anime sinematik lukisan tangan detail lembut dengan cahaya hangat',
            audioEn: 'soft rustling leaves, gentle breeze ambience',
            audioId: 'suara angin sepoi dan gemerisik daun ala anime'
        },
        nusantara_epic: {
            label: '🏛️ Kolosal Nusantara',
            en: 'Epic Indonesian Nusantara historical film, golden afternoon sunlight piercing tropical mist, rich traditional textures, grand cinema framing',
            id: 'film kolosal Nusantara dengan cahaya senja keemasan menembus kabut tropis',
            audioEn: 'tropical wind, subtle wooden bamboo and distant traditional percussion ambience',
            audioId: 'suasana alam pedesaan Nusantara dengan angin tropis lembut'
        }
    };

    const CAMERAS = [
        { id: 'dolly_in', label: 'Dolly In (Maju Perlahan)', en: 'Slow cinematic dolly-in shot' },
        { id: 'tracking', label: 'Tracking (Mengikuti Jalan)', en: 'Smooth medium tracking shot following alongside' },
        { id: 'closeup', label: 'Close-Up Wajah & Ekspresi', en: 'Intimate dramatic close-up capturing subtle facial emotion and eye movement' },
        { id: 'wide', label: 'Wide Shot (Perlihatkan Lokasi)', en: 'Wide establishing cinematic shot showing the full surrounding scene' },
        { id: 'ots', label: 'Dari Belakang Bahu / Mengintip', en: 'Over-the-shoulder perspective looking forward tensely' },
        { id: 'orbit', label: 'Orbit Melingkar Halus', en: 'Slow sweeping semi-orbit camera movement around the subject' },
        { id: 'handheld', label: 'Handheld Tegang / Guncang', en: 'Urgent realistic handheld camera motion following the action' }
    ];

    const MOODS = [
        { id: 'natural', label: 'Normal / Alami', en: 'with natural realistic demeanor' },
        { id: 'scared', label: 'Ketakutan / Cemas', en: 'looking visibly tense, wide-eyed, and frightened' },
        { id: 'shocked', label: 'Kaget / Terkejut', en: 'freezing suddenly with a shocked, startled expression' },
        { id: 'happy', label: 'Senang / Lega', en: 'smiling warmly with genuine relief and joy' },
        { id: 'sad', label: 'Sedih / Terharu', en: 'with glistening eyes and a heavy, emotional expression' },
        { id: 'serious', label: 'Serius / Berani', en: 'with focused, determined eyes and steady posture' }
    ];

    const SETTINGS = [
        { id: 'malam_sekolah', label: '🏫 Koridor Sekolah Hujan Malam', en: 'inside a dimly lit old Indonesian school hallway at rainy dark night, wet floor reflecting flickering corridor lights' },
        { id: 'hutan_malam', label: '🌲 Jalan Hutan Berkabut Malam', en: 'along a dark misty village forest trail at midnight with tall trees swaying in drifting fog' },
        { id: 'kelas_siang', label: '☀️ Ruang Kelas Pagi Cerah', en: 'inside a tidy bright Indonesian elementary school classroom bathed in warm morning window sunlight' },
        { id: 'rumah_tua', label: '🕯️ Rumah Kayu Tua Remang', en: 'inside an old vintage Indonesian wooden house lit dimly by a warm flickering bulb casting long shadows' },
        { id: 'desa_senja', label: '🏡 Jalan Desa Senja Hangat', en: 'along a peaceful Indonesian village path bathed in golden late-afternoon sunlight' }
    ];

    const STARTERS = [
        {
            id: 'horor_sekolah',
            label: '🏫 Horor Misteri Sekolah',
            style: 'horror_indo',
            setting: SETTINGS[0].en,
            chars: [
                { id: 'c1', name: 'Raka', preset: 'sd_boy', appearance: CHAR_PRESETS[0].en },
                { id: 'c2', name: 'Salsa', preset: 'sd_girl', appearance: CHAR_PRESETS[1].en },
                { id: 'c3', name: 'Pak Penjaga', preset: 'guard_man', appearance: CHAR_PRESETS[4].en }
            ],
            clips: [
                {
                    id: 's1', mode: 'text', camera: 'tracking', mood: 'scared', charIds: ['c1'],
                    action: 'berjalan pelan menyusuri koridor sekolah yang gelap saat hujan malam sambil menyorotkan senter ke depan',
                    dialogue: '', done: false
                },
                {
                    id: 's2', mode: 'frames', camera: 'ots', mood: 'shocked', charIds: ['c1', 'c2'],
                    action: 'mendadak berhenti melihat pintu kayu kelas terbuka sendiri pelan-pelan dan terdengar kursi bergeser dari dalam',
                    dialogue: 'Sal, dengar suara itu nggak?', done: false
                },
                {
                    id: 's3', mode: 'frames', camera: 'dolly_in', mood: 'scared', charIds: ['c1'],
                    action: 'mengintip lewat celah pintu kelas yang gelap sambil menahan napas, sorot senter bergetar',
                    dialogue: '', done: false
                },
                {
                    id: 's4', mode: 'frames', camera: 'closeup', mood: 'happy', charIds: ['c3', 'c1'],
                    action: 'lampu kelas tiba-tiba menyala dan tampak Pak Penjaga tersenyum ramah sambil merapikan bangku',
                    dialogue: 'Eh anak-anak, Bapak cuma lagi merapikan kursi!', done: false
                }
            ]
        },
        {
            id: 'hutan_malam',
            label: '🕯️ Hutan Berkabut Malam',
            style: 'horror_indo',
            setting: SETTINGS[1].en,
            chars: [
                { id: 'c1', name: 'Dimas', preset: 'youth_dark', appearance: CHAR_PRESETS[2].en },
                { id: 'c2', name: 'Sosok Kabut', preset: 'shadow_figure', appearance: CHAR_PRESETS[6].en }
            ],
            clips: [
                {
                    id: 's1', mode: 'text', camera: 'tracking', mood: 'scared', charIds: ['c1'],
                    action: 'berjalan cepat menyusuri jalan setapak hutan berkabut malam hari hanya diterangi cahaya senter',
                    dialogue: '', done: false
                },
                {
                    id: 's2', mode: 'frames', camera: 'closeup', mood: 'shocked', charIds: ['c1'],
                    action: 'berhenti mendadak dan menoleh cepat ke belakang mendengar suara ranting terinjak di kegelapan',
                    dialogue: 'Siapa di sana?!', done: false
                },
                {
                    id: 's3', mode: 'frames', camera: 'dolly_in', mood: 'scared', charIds: ['c2'],
                    action: 'dari balik kabut tebal muncul sosok misterius berjas hujan gelap berdiri diam menatap ke arah cahaya senter',
                    dialogue: '', done: false
                }
            ]
        },
        {
            id: 'edukasi_sd',
            label: '⚖️ Persahabatan Sekolah',
            style: 'realistic_film',
            setting: SETTINGS[2].en,
            chars: [
                { id: 'c1', name: 'Raka', preset: 'sd_boy', appearance: CHAR_PRESETS[0].en },
                { id: 'c2', name: 'Bu Guru', preset: 'teacher_woman', appearance: CHAR_PRESETS[5].en }
            ],
            clips: [
                {
                    id: 's1', mode: 'text', camera: 'dolly_in', mood: 'shocked', charIds: ['c1'],
                    action: 'melihat sebuah dompet terjatuh di lantai ruang kelas yang sepi lalu memungutnya dengan hati-hati',
                    dialogue: 'Wah, dompet siapa ini yang jatuh?', done: false
                },
                {
                    id: 's2', mode: 'frames', camera: 'wide', mood: 'happy', charIds: ['c1', 'c2'],
                    action: 'menyerahkan dompet tersebut kepada Bu Guru di meja guru sambil tersenyum jujur',
                    dialogue: 'Bu Guru, saya menemukan dompet ini di lantai kelas.', done: false
                }
            ]
        },
        {
            id: 'kosong',
            label: '✨ Kosong (Mulai Dari Awal)',
            style: 'realistic_film',
            setting: SETTINGS[0].en,
            chars: [
                { id: 'c1', name: 'Raka', preset: 'sd_boy', appearance: CHAR_PRESETS[0].en }
            ],
            clips: []
        }
    ];

    // Kamus frasa sinematik Indonesia -> Inggris agar user cukup ketik santai saja
    const PHRASES = [
        [/\bberjalan pelan menyusuri\b/gi, 'walks slowly and cautiously along'],
        [/\bberjalan cepat menyusuri\b/gi, 'walks briskly along'],
        [/\bberjalan pelan\b/gi, 'walks slowly'],
        [/\bberjalan cepat\b/gi, 'walks quickly'],
        [/\bberlari panik\b|\bberlari ketakutan\b/gi, 'runs in sheer panic'],
        [/\bberlari cepat\b|\bberlari\b/gi, 'runs swiftly'],
        [/\bmendadak berhenti\b|\bberhenti mendadak\b/gi, 'stops abruptly in tracks'],
        [/\bmenoleh cepat ke belakang\b/gi, 'turns head sharply over the shoulder'],
        [/\bmenoleh pelan\b/gi, 'slowly turns head'],
        [/\bmelihat keluar\b|\bmelihat ke arah\b/gi, 'looks toward'],
        [/\bmelihat sebuah\b|\bmelihat\b/gi, 'spots'],
        [/\bmengintip lewat celah pintu\b|\bmengintip\b/gi, 'peeks cautiously through the slightly ajar doorway'],
        [/\bmenahan napas\b/gi, 'holds breath tensely'],
        [/\bpintu kayu kelas terbuka sendiri pelan-pelan\b/gi, 'a wooden classroom door slowly creaks open by itself'],
        [/\bpintu terbuka sendiri\b|\bpintu terbuka\b/gi, 'the door slowly creaks open'],
        [/\bterdengar kursi bergeser dari dalam\b/gi, 'as the sound of a chair scraping echoes from inside'],
        [/\bsuara ranting terinjak di kegelapan\b/gi, 'to the sound of a twig snapping in the darkness'],
        [/\bsorot senter bergetar\b/gi, 'with the flashlight beam trembling slightly'],
        [/\bmenyorotkan senter ke depan\b|\bmenyorotkan senter\b/gi, 'shining a narrow flashlight beam forward'],
        [/\bhanya diterangi cahaya senter\b/gi, 'lit only by a handheld flashlight beam'],
        [/\blampu kelas tiba-tiba menyala\b|\blampu menyala\b/gi, 'the overhead lights suddenly flicker on brightly'],
        [/\bdari balik kabut tebal muncul\b/gi, 'emerging slowly out of the thick drifting fog is'],
        [/\bberdiri diam menatap ke arah\b/gi, 'standing motionless, staring straight toward'],
        [/\bmemungutnya dengan hati-hati\b|\bmemungutnya\b/gi, 'gently picks it up'],
        [/\bmenyerahkan dompet tersebut kepada\b|\bmenyerahkan\b/gi, 'hands the wallet politely to'],
        [/\bsambil merapikan bangku\b/gi, 'while tidying up the classroom desks'],
        [/\btersenyum ramah\b|\btersenyum jujur\b|\btersenyum\b/gi, 'smiling warmly'],
        [/\bkoridor sekolah yang gelap\b|\blorong sekolah yang gelap\b/gi, 'the dark school corridor'],
        [/\bjalan setapak hutan berkabut malam hari\b/gi, 'the misty forest trail at night'],
        [/\bdi lantai ruang kelas yang sepi\b/gi, 'on the empty classroom floor'],
        [/\bsaat hujan malam\b|\bhujan malam\b/gi, 'during a rainy dark night'],
        [/\bdi kegelapan\b/gi, 'in the deep darkness'],
        [/\bdan\b/gi, 'and'],
        [/\bsambil\b/gi, 'while']
    ];

    function polishActionEn(rawAction) {
        let s = String(rawAction || '').trim();
        if (!s) return '';
        PHRASES.forEach(([re, rep]) => {
            s = s.replace(re, rep);
        });
        return s.replace(/\s+/g, ' ').trim();
    }

    function buildFlowPrompt(cfg) {
        const mode = cfg.mode || 'text'; // 'text' | 'frames' | 'ingredients'
        const lang = cfg.lang || 'en';   // 'en' | 'id'
        const style = STYLES[cfg.style] || STYLES.realistic_film;
        const cam = CAMERAS.find((c) => c.id === cfg.camera) || CAMERAS[0];
        const mood = MOODS.find((m) => m.id === cfg.mood) || MOODS[0];
        const dur = Number(cfg.duration) || 8;
        const chars = cfg.activeChars || [];
        const setting = String(cfg.setting || '').trim();
        const rawAction = String(cfg.action || '').trim();
        const dialogue = String(cfg.dialogue || '').trim();
        const clipNum = Number(cfg.clipNum) || 1;

        if (lang === 'id') {
            const camId = cam.label.split('(')[0].trim();
            const whoId = chars.map((c) => c.name + (c.appearanceId ? ' (' + c.appearanceId + ')' : '')).join(' dan ');
            let lead = camId + ' berdurasi ' + dur + ' detik';
            if (mode === 'frames') {
                lead = 'Melanjutkan mulus dari frame akhir klip sebelumnya, ' + camId.toLowerCase();
            } else if (mode === 'ingredients') {
                lead = 'Menggunakan referensi karakter dari Gambar 1' + (chars.length > 1 ? ' dan Gambar 2' : '') + ', ' + camId.toLowerCase();
            }
            const bodyParts = [
                lead + (whoId ? ' menampilkan ' + whoId : '') + (rawAction ? ' yang ' + rawAction : '') + '.',
                mode !== 'frames' && setting ? 'Berlatar ' + setting + '.' : '',
                'Visual ' + style.id + '.',
                dialogue ? 'Dialog ucapan bahasa Indonesia yang jelas: "' + dialogue + '".' : '',
                'Audio: ' + style.audioId + '. Tanpa teks atau watermark di layar.'
            ].filter(Boolean);
            return bodyParts.join(' ');
        }

        const polishedAct = polishActionEn(rawAction) || 'reacting naturally to the surrounding moment';
        let subjectClause = '';
        if (mode === 'ingredients' && chars.length) {
            const refs = chars.map((c, i) => 'the character "' + c.name + '" from Reference Image ' + (i + 1)).join(' and ');
            subjectClause = 'of ' + refs + ' ' + mood.en + ', ' + polishedAct;
        } else if (mode === 'frames') {
            const names = chars.map((c) => c.name).join(' and ');
            subjectClause = 'continuing directly and seamlessly from the exact composition and character appearance of the starting frame'
                + (clipNum > 1 ? ' (Scene ' + clipNum + ')' : '') + ': '
                + (names ? names + ' ' : '') + mood.en + ', ' + polishedAct;
        } else {
            const desc = chars.map((c) => c.name + ' (' + (c.appearance || c.name) + ')').join(' and ');
            subjectClause = 'featuring ' + (desc || 'the main character') + ' ' + mood.en + ', ' + polishedAct;
        }

        const sentence1 = cam.en + ' ' + subjectClause + ', paced smoothly for an ' + dur + '-second clip.';
        const sentence2 = (mode === 'frames')
            ? 'Preserve exact faces, outfits, lighting, and location continuity without sudden morphing.'
            : (setting ? 'Set ' + setting + '.' : '');
        const sentence3 = style.en + '.';
        const audioPart = dialogue
            ? 'Audio: clear spoken Indonesian dialogue saying "' + dialogue + '", accompanied by ' + style.audioEn + '.'
            : 'Audio: ' + style.audioEn + '.';
        const cleanTail = 'No subtitles, no on-screen text, no watermarks.';

        return [sentence1, sentence2, sentence3, audioPart, cleanTail].filter(Boolean).join(' ');
    }

    function detectCharsInLine(text, characters) {
        const lower = String(text || '').toLowerCase();
        const found = [];
        (characters || []).forEach((ch) => {
            const nm = String(ch.name || '').trim().toLowerCase();
            if (nm && lower.indexOf(nm) !== -1) {
                found.push(ch.id);
            }
        });
        if (!found.length && characters && characters.length) {
            found.push(characters[0].id);
        }
        return found;
    }

    function pickCameraAuto(idx, text, isChapterStart) {
        const t = String(text || '').toLowerCase();
        if (/mengintip|celah|belakang|pintu/.test(t)) return 'ots';
        if (/wajah|kaget|takut|menoleh|tersenyum|napas|menangis|teriak|"|“/.test(t)) return 'closeup';
        if (/berlari|berjalan|menyusuri|pergi|kabur/.test(t)) return 'tracking';
        if (isChapterStart && idx === 0) return 'wide';
        return idx % 2 === 0 ? 'dolly_in' : 'orbit';
    }

    function cleanBeatLine(line) {
        let s = String(line || '').trim();
        // Bersihkan format bullet, nomor urut, markdown bold, atau label Adegan/Klip/Timestamp
        s = s.replace(/^\*{1,2}|\*{1,2}$/g, '').trim();
        s = s.replace(/^(?:\[\d{1,2}:\d{2}[^\]]*\]\s*)/i, '');
        s = s.replace(/^(?:adegan|klip|scene|shot)\s*#?\d+\s*[:.\-\]]\s*/i, '');
        s = s.replace(/^(?:\d{1,4}[.)]\s+|[-•*]\s+)/, '');
        return s.replace(/\s+/g, ' ').trim();
    }

    function parseFreeStoryToClips(rawStory, characters, opts) {
        const text = String(rawStory || '').replace(/\r\n?/g, '\n').trim();
        if (!text) return [];
        const options = opts || {};
        const splitMode = options.splitMode || 'auto'; // 'auto' | 'line'
        const isFirstChapter = options.isFirstChapter !== false;

        let units = [];
        const rawLines = text.split('\n').map((l) => l.trim()).filter(Boolean);

        if (splitMode === 'line' || rawLines.length >= 2) {
            rawLines.forEach((ln) => {
                const cleaned = cleanBeatLine(ln);
                if (!cleaned) return;
                // Kalau 1 paragraf terlalu panjang (>210 karakter) tanpa penomoran baris, pecah per kalimat
                if (splitMode === 'auto' && cleaned.length > 210) {
                    const sub = cleaned.split(/(?<=[.!?])\s+(?=[A-Z0-9"“])/).map((x) => x.trim()).filter(Boolean);
                    sub.forEach((s) => units.push(s));
                } else {
                    units.push(cleaned);
                }
            });
        } else {
            units = cleanBeatLine(text)
                .split(/(?<=[.!?])\s+/)
                .map((x) => x.trim())
                .filter(Boolean);
        }

        return units.filter(Boolean).map((unit, idx) => {
            const dlgMatch = unit.match(/"([^"]{2,150})"|“([^”]{2,150})”/);
            const dialogue = dlgMatch ? (dlgMatch[1] || dlgMatch[2] || '').trim() : '';
            let action = unit
                .replace(/\s*(?:berkata|ujar|ucap|bisik|tanya|jawab|teriak)?\s*[:,]?\s*(?:"[^"]{2,150}"|“[^”]{2,150}”)\s*/gi, ' ')
                .replace(/\s+/g, ' ')
                .trim();
            if (!action) action = dialogue ? ('mengucapkan dialog dengan penuh ekspresi') : unit;

            return {
                id: uid('clip'),
                mode: (idx === 0 && isFirstChapter) ? 'text' : 'frames',
                camera: pickCameraAuto(idx, unit, isFirstChapter),
                mood: /takut|panik|merinding|seram|gemetar/i.test(unit)
                    ? 'scared'
                    : (/kaget|terkejut|tiba-tiba|mendadak/i.test(unit)
                        ? 'shocked'
                        : (/senang|tersenyum|tertawa|lega/i.test(unit)
                            ? 'happy'
                            : (/sedih|menangis|haru/i.test(unit) ? 'sad' : 'natural'))),
                charIds: detectCharsInLine(unit, characters),
                action,
                dialogue,
                done: false
            };
        });
    }

    function buildPlainChatAiGuide(projectTitle, characters, targetMinutes) {
        const mins = Math.max(1, Number(targetMinutes) || 5);
        const clipTotal = Math.round((mins * 60) / 8);
        const names = (characters || []).map((c) => c.name).filter(Boolean).join(', ') || 'Tokoh Utama';
        return [
            'Dari hasil diskusi cerita kita berjudul "' + (projectTitle || 'Film Drama') + '" dengan tokoh: ' + names + ',',
            'tolong tuliskan alur adegannya secara berurutan untuk dibuat menjadi klip video 8 detik.',
            'Target bagian ini: sekitar ' + clipTotal + ' adegan (±' + mins + ' menit).',
            '',
            'Format balasannya CUKUP pakai daftar bernomor teks biasa (jangan pakai kode/JSON):',
            '- 1 nomor = 1 kejadian visual 8 detik yang jelas, nyambung dari nomor sebelumnya.',
            '- Sebutkan nama tokoh dan latar di awal kalimat jika berpindah tempat.',
            '- Jika ada ucapan tokoh, tulis langsung pakai tanda kutip "..." di akhir kalimat.',
            'Contoh:',
            '1. Raka berjalan pelan di koridor sekolah yang gelap saat hujan malam sambil membawa senter.',
            '2. Raka dan Salsa berhenti mendadak saat pintu kelas terbuka sendiri. Raka berbisik: "Sal, kamu dengar itu?"'
        ].join('\n');
    }

    global.GFlowBuilder = {
        uid,
        CHAR_PRESETS,
        STYLES,
        CAMERAS,
        MOODS,
        SETTINGS,
        STARTERS,
        buildFlowPrompt,
        parseFreeStoryToClips,
        buildPlainChatAiGuide
    };
})(window);
