(function (global) {
    'use strict';

    function uid(prefix) {
        return (prefix || 'id') + '_' + Math.random().toString(36).slice(2, 8) + Date.now().toString(36).slice(-3);
    }

    const CHAR_PRESETS = [
        {
            id: 'cdrama_ceo',
            label: '👔 Pria Eksekutif / CEO Drama China',
            en: '28-year-old handsome East Asian / Indonesian man with sharp sculpted features, flawless clean skin, sleek dark hair styled neatly, wearing a tailored charcoal luxury suit over crisp silk shirt, understated silver wristwatch',
            indo: 'pria tampan usia 28 tahun wajah tegas karismatik, kulit bersih terawat, rambut hitam tertata rapi, memakai jas mewah abu-abu tua potongan pas di atas kemeja sutra rapi dan jam tangan elegan'
        },
        {
            id: 'cdrama_lady',
            label: '💎 Wanita Elegan Drama China',
            en: '24-year-old graceful Asian / Indonesian young woman, luminous fair clean skin, expressive bright eyes, long silky dark hair with soft waves, wearing an elegant ivory tailored blazer dress and delicate pearl earrings',
            indo: 'wanita anggun usia 24 tahun wajah cerah berseri, mata ekspresif penuh emosi, rambut panjang hitam bergelombang lembut, memakai gaun blazer gading elegan dan anting mutiara tipis'
        },
        {
            id: 'cdrama_royal',
            label: '🏮 Bangsawan / Pendekar Kolosal China',
            en: 'noble Asian martial hero / imperial figure in pristine layered embroidered silk hanfu robes with jade waist pendant, sleek tied-up long hair with delicate crown pin, clean radiant studio lighting',
            indo: 'tokoh bangsawan atau pendekar kolosal China berjubah sutra hanfu berlapis bordir emas halus dengan liontin giok di pinggang, rambut panjang disanggul rapi berhias tusuk konde perak'
        },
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
        cdrama_modern: {
            label: '✨ Drama China Modern (Mewah / Jernih)',
            en: 'high-budget modern Chinese C-Drama television cinema, shot on ARRI Alexa 35 with 85mm prime lens f/1.4 creamy bokeh, soft flattering beauty key light and warm rim light, clean porcelain skin glow, tailored luxury wardrobe, emotional micro-expressions, ultra-crisp 4K digital picture without grain or artifacts',
            id: 'gaya sinema Drama China modern mewah kualitas layar kaca HD, kamera ARRI lensa 85mm bokeh lembut, pencahayaan wajah halus dengan cahaya tepi hangat, tekstur kulit mulus bersih, busana elegan rapi, ekspresi mikro penuh perasaan, gambar sangat jernih tanpa bintik atau noise',
            audioEn: 'quiet upscale interior room tone, soft crisp ambient atmosphere, zero loud music',
            audioId: 'suasana ruangan bersih tenang dan jernih tanpa musik keras'
        },
        cdrama_wuxia: {
            label: '🏮 Drama China Kolosal / Kerajaan / Wuxia',
            en: 'grand high-budget Chinese Xianxia Wuxia C-Drama cinema, intricate flowing silk hanfu fabrics, ethereal golden sunbeams drifting through palace courtyard mist, gentle wind in silky hair, 85mm portrait bokeh, radiant clean studio-grade lighting, razor-sharp 4K without grain',
            id: 'gaya Drama China kolosal Wuxia kerajaan megah, kain sutra hanfu detail halus berkibar lembut, berkas sinar matahari keemasan menembus kabut tipis istana, bokeh 85mm tajam, pencahayaan bersih bercahaya tanpa noise',
            audioEn: 'gentle palace courtyard breeze, faint silk rustle, calm atmospheric tone',
            audioId: 'hembusan angin lembut halaman istana dan gemerisik kain sutra halus'
        },
        realistic_film: {
            label: '🎬 Film Layar Lebar Realistis HD',
            en: 'high-budget cinema still, ARRI Alexa 35 with 50mm anamorphic prime lens, soft sculpted natural key light, rich clean colors, sharp natural skin detail, shallow depth of field, crystal-clear digital image without film grain or noise',
            id: 'gaya film layar lebar HD jernih, kamera ARRI lensa 50mm bokeh alami, pencahayaan natural lembut, detail wajah tajam alami, gambar sangat bersih tanpa bintik noise',
            audioEn: 'clean realistic room tone and subtle natural footsteps, zero overpowering music',
            audioId: 'suara ruangan realistis yang jernih dan langkah kaki alami tanpa musik keras'
        },
        horror_indo: {
            label: '👻 Horor / Thriller Gelap HD',
            en: 'clean modern atmospheric horror cinema, moonlight and moody teal-and-amber low-key lighting, volumetric mist, sharp facial detail in shadows, no messy noise or grain',
            id: 'gaya film horor misteri modern bersih, cahaya bulan remang biru-kuning dramatis, kabut tipis bervolume, detail wajah tetap jelas di bayangan tanpa noise',
            audioEn: 'quiet tense night air, faint creaking wood, subtle suspense room tone',
            audioId: 'suasana malam hening mencekam dan derit kayu halus yang jernih'
        },
        action_thriller: {
            label: '💥 Laga / Action / Misteri HD',
            en: 'modern big-budget action thriller cinema, sharp crisp subject separation, dramatic contrast key lighting, smooth kinetic camera, spotless 4K look without grain',
            id: 'film laga thriller modern bertegangan tinggi, pemisahan subjek tajam, pencahayaan kontras dramatis, gerakan kamera mantap dan gambar bersih tajam',
            audioEn: 'crisp footsteps, rushing wind, and tight realistic foley',
            audioId: 'langkah kaki tegas, deru angin, dan efek aksi yang jernih'
        },
        romance_drama: {
            label: '💔 Drama Keluarga / Romantis Haru',
            en: 'intimate glossy romance drama cinema, warm golden hour glow or soft window light, glistening emotional eyes, gentle natural skin tones, 85mm shallow bokeh, crystal-clear 4K without grain',
            id: 'film drama romantis keluarga berkelas, cahaya senja keemasan hangat atau cahaya jendela lembut, mata berkaca penuh emosi, bokeh 85mm mulus bersih tanpa noise',
            audioEn: 'quiet heartfelt atmosphere with soft gentle breeze',
            audioId: 'suasana tenang menyentuh hati yang sangat jernih'
        },
        scifi_cyber: {
            label: '🚀 Sci-Fi / Cyberpunk / Masa Depan',
            en: 'futuristic big-budget sci-fi cinema, clean neon reflections on wet streets, sleek holographic glass accents, crisp sharp studio lighting',
            id: 'film fiksi ilmiah futuristik berkelas dengan pantulan neon bersih di jalanan basah dan detail canggih tajam',
            audioEn: 'subtle futuristic hum and clean rain ambience',
            audioId: 'dengungan futuristik halus dan rintik hujan bersih'
        },
        fantasy_epic: {
            label: '⚔️ Fantasi / Kolosal Nusantara',
            en: 'grand epic fantasy Nusantara cinema, golden sunbeams through misty ancient stone temples, intricate royal fabrics, crisp sharp 4K clarity',
            id: 'film kolosal fantasi Nusantara megah, sinar matahari keemasan menembus kabut candi atau hutan kuno, busana adat detail tajam',
            audioEn: 'sweeping mountain wind and clean ancient courtyard echo',
            audioId: 'angin pegunungan dan gema halaman kerajaan yang jernih'
        },
        pixar_3d: {
            label: '🧸 Animasi 3D (Pixar/Disney)',
            en: 'high-end 3D Pixar-Disney animated cinema style, expressive luminous eyes, soft warm studio illumination, clean tactile textures',
            id: 'animasi 3D gaya Pixar/Disney kualitas bioskop, ekspresi mata hidup bersinar, pencahayaan hangat halus bersih',
            audioEn: 'clean lively foley and warm gentle ambience',
            audioId: 'efek suara animasi jernih dan suasana hangat'
        },
        anime_ghibli: {
            label: '🌸 Anime Sinematik',
            en: 'crisp modern anime cinema inspired by Makoto Shinkai, luminous skies, clean linework, expressive gleaming eyes, smooth lighting',
            id: 'gaya film anime sinematik modern jernih dengan langit bercahaya dan animasi ekspresif halus',
            audioEn: 'gentle breeze and crisp nostalgic ambience',
            audioId: 'angin sepoi dan suasana anime yang jernih'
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
        [/\bmengusap air mata\b|\bmenyeka air mata\b/gi, 'gently wipes away a falling tear'],
        [/\bmenatap dingin\b|\bmenatap sinis\b/gi, 'gives a cold piercing stare'],
        [/\bmenatap penuh kasih\b|\bmenatap lembut\b/gi, 'gazes warmly with tender affection'],
        [/\bmenunduk sedih\b|\bmenundukkan kepala\b/gi, 'lowers head quietly in sorrow'],
        [/\bberbalik badan\b|\bberbalik pergi\b/gi, 'slowly turns around'],
        [/\bmelangkah mundur\b|\bmundur selangkah\b/gi, 'takes a slow step back'],
        [/\bmenggenggam tangan\b|\bmemegang tangan\b/gi, 'holds hands tightly'],
        [/\btersenyum tipis\b|\btersenyum sinis\b/gi, 'gives a subtle composed half-smile'],
        [/\bterdiam kaku\b|\bterpaku diam\b/gi, 'freezes silently in shock'],
        [/\bmendekat pelan\b/gi, 'steps closer slowly'],
        [/\bmemiringkan kepala\b/gi, 'tilts head gently']
    ];

    function translateAction(txt) {
        let out = String(txt || '').trim();
        if (!out) return '';
        PHRASES.forEach(([re, rep]) => {
            out = out.replace(re, rep);
        });
        return out.replace(/\s+/g, ' ').trim();
    }

    function countDialogWords(str) {
        const s = String(str || '').replace(/^[A-Za-zÀ-ÿ0-9_\s]{1,24}:\s*/gm, ' ').replace(/["“”'().,!?;:\-–—]+/g, ' ').trim();
        return s ? s.split(/\s+/).filter(Boolean).length : 0;
    }

    function analyzeDialogTiming(dialogue, durationSec) {
        const dur = Math.max(4, Number(durationSec) || 15);
        const words = countDialogWords(dialogue);
        const maxWords = dur >= 14 ? 28 : (dur >= 9 ? 17 : (dur >= 7 ? 13 : 8));
        const estSec = words > 0 ? Math.round((words / 2.25 + 0.8) * 10) / 10 : 0;
        return {
            words,
            maxWords,
            estSec,
            overBudget: words > maxWords
        };
    }

    function formatDialogueForPrompt(dialogueText, lang) {
        const raw = String(dialogueText || '').trim();
        if (!raw) return '';
        const lines = raw.split(/\n+/).map((l) => l.trim()).filter(Boolean);
        const formatted = lines.map((ln) => {
            const m = ln.match(/^([A-Za-zÀ-ÿ][A-Za-zÀ-ÿ0-9\s]{1,22}):\s*(.+)$/);
            if (m) {
                const spk = m[1].trim();
                const quote = m[2].trim().replace(/^["“]+|["”]+$/g, '').trim();
                if (!quote) return '';
                return lang === 'id'
                    ? spk + ' mengucapkan jelas dalam bahasa Indonesia dengan gerak bibir pas: "' + quote + '"'
                    : spk + ' speaks clearly in natural Indonesian with synced lip movement: "' + quote + '"';
            }
            const cleanQ = ln.replace(/^["“]+|["”]+$/g, '').trim();
            return lang === 'id'
                ? 'ucapan jelas dalam bahasa Indonesia: "' + cleanQ + '"'
                : 'spoken clearly in natural Indonesian with synced lip movement: "' + cleanQ + '"';
        }).filter(Boolean);

        return formatted.join(lang === 'id' ? ', lalu langsung disambung ' : ', followed immediately by ');
    }

    function buildCharacterPrompt(charObj, styleKey, lang) {
        const st = STYLES[styleKey] || STYLES.cdrama_modern;
        const name = (charObj && charObj.name) || 'Karakter';
        const app = (charObj && charObj.appearance) || name;

        if (lang === 'id') {
            return 'Lembar referensi karakter tajam: ' + name + ' (' + app + '), tampak depan, sudut tiga perempat, dan seluruh badan dengan pakaian serta gaya rambut persis sama. Latar studio netral terang merata, ' + st.id + '. Tanpa tulisan atau teks.';
        }
        return 'Consistent character reference sheet of "' + name + '": ' + app + '. Front portrait, three-quarter angle, and full standing body wearing the exact same outfit and accessories on a clean neutral studio backdrop, even crisp lighting, identical facial features across angles, ' + st.en + '. No text, no labels, no watermarks.';
    }

    function buildSceneImagePrompt(cfg) {
        const st = STYLES[cfg.style] || STYLES.cdrama_modern;
        const cam = CAMERAS.find((c) => c.id === cfg.camera) || CAMERAS[0];
        const mood = MOODS.find((m) => m.id === cfg.mood) || MOODS[0];
        const chars = cfg.activeChars || [];
        const setting = String(cfg.setting || '').trim();
        const actionEn = translateAction(cfg.action) || 'standing naturally in position';
        const lang = cfg.lang || 'en';
        const sceneNum = Number(cfg.sceneNum) || 1;
        const relay = cfg.relayMode !== false;

        if (lang === 'id') {
            const who = chars.map((c) => c.name + (c.appearance ? ' (' + c.appearance + ')' : '')).join(' dan ');
            return (cam.label.split('(')[0].trim()) + ' foto keyframe sinematik Adegan #' + sceneNum + ': '
                + (who || 'tokoh utama') + ' saat momen awal ' + (cfg.action || 'adegan')
                + (setting ? ', di latar ' + setting : '') + '. '
                + (sceneNum > 1 && relay ? 'Kunci posisi kiri-kanan layar, pencahayaan, wajah, rambut, dan baju persis menyambung dari akhir Adegan #' + (sceneNum - 1) + '. ' : '')
                + st.id + '. Tanpa teks atau watermark.';
        }

        const charDesc = chars.map((c) => c.name + ' (' + (c.appearance || c.name) + ')').join(' and ');
        return 'Cinematic still keyframe for Scene ' + sceneNum + ', ' + cam.en.replace('movement', 'framing').replace('motion', 'framing')
            + ', showing ' + (charDesc || 'the main character') + ' ' + mood.en + ', opening pose as ' + actionEn + '. '
            + (setting ? 'Location: ' + setting + '. ' : '')
            + (sceneNum > 1 && relay ? 'Strict visual continuity matching Scene ' + (sceneNum - 1) + ': identical character faces, outfits, screen positions, lighting tone, and room backdrop. ' : '')
            + st.en + '. No subtitles, no text, no watermarks.';
    }

    function buildSceneVideoPrompt(cfg) {
        const st = STYLES[cfg.style] || STYLES.cdrama_modern;
        const cam = CAMERAS.find((c) => c.id === cfg.camera) || CAMERAS[0];
        const mood = MOODS.find((m) => m.id === cfg.mood) || MOODS[0];
        const dur = Number(cfg.duration) || 15;
        const chars = cfg.activeChars || [];
        const setting = String(cfg.setting || '').trim();
        const actionRaw = String(cfg.action || '').trim();
        const actionEn = translateAction(actionRaw) || 'moves naturally with subtle realistic emotion';
        const dialogue = String(cfg.dialogue || '').trim();
        const lang = cfg.lang || 'en';
        const sceneNum = Number(cfg.sceneNum) || 1;
        const useImgRef = cfg.useImgRef !== false;
        const relay = cfg.relayMode !== false;
        const spokenBlock = formatDialogueForPrompt(dialogue, lang);
        const finishAt = Math.max(3, dur - 1);

        if (lang === 'id') {
            const who = chars.map((c) => c.name).join(' dan ');
            const relayId = (sceneNum > 1 && relay)
                ? 'Melanjutkan mulus persis dari pose frame terakhir, sudut kamera, letak tokoh, pencahayaan, dan pakaian Adegan #' + (sceneNum - 1) + ', '
                : (useImgRef ? 'Mengikuti persis gambar referensi yang diunggah, ' : '');
            const dlgId = spokenBlock
                ? 'Percakapan tepat waktu (mulai detik ke-0.5 hingga selesai tuntas sebelum detik ke-' + finishAt + ' tanpa terpotong): ' + spokenBlock + '. '
                : '';
            return relayId
                + (cam.label.split('(')[0].trim().toLowerCase()) + ' selama ' + dur + ' detik penuh dengan tempo halus: '
                + (who ? who + ' ' : '') + (actionRaw || 'bergerak alami dengan ekspresi nyata') + '. '
                + dlgId
                + (!useImgRef && setting ? 'Latar tetap: ' + setting + '. ' : '')
                + (relay ? 'Tahan pose & tatapan stabil pada 1 detik terakhir agar sambungan ke klip berikutnya halus tanpa patah. ' : '')
                + 'Audio: ' + st.audioId + '. ' + st.id + ', wajah & gerakan alami tanpa morphing atau teks layar.';
        }

        const charNames = chars.map((c) => c.name).join(' and ');
        const charFull = chars.map((c) => c.name + ' (' + (c.appearance || c.name) + ')').join(' and ');

        const intro = (sceneNum > 1 && relay)
            ? 'Continuing seamlessly from the exact final frame, pose, wardrobe, lighting, and camera axis of Scene ' + (sceneNum - 1) + ', ' + cam.en
            : (useImgRef
                ? 'Animating smoothly from the uploaded reference image, ' + cam.en
                : cam.en + ' featuring ' + (charFull || 'the main character'));

        const dlgEn = spokenBlock
            ? 'Dialogue timing (complete every word smoothly between 0.5s and ' + finishAt + 's without mid-sentence cut-off): ' + spokenBlock + '. '
            : '';

        const holdEnd = relay
            ? 'During the final 1 second, settle into a steady natural pose and eye-line for a clean cut into the next clip. '
            : '';

        return intro + ' ' + mood.en + ', ' + (charNames ? charNames + ' ' : '') + actionEn + ' over a smooth ' + dur + '-second cinematic shot. '
            + dlgEn
            + (!useImgRef && setting ? 'Location: ' + setting + '. ' : '')
            + holdEnd
            + st.en + '. '
            + 'Audio: ' + (spokenBlock ? 'clean prioritized spoken voices with ' : '') + st.audioEn + '. '
            + 'Consistent face and outfit for all ' + dur + ' seconds, natural motion, zero morphing, no subtitles.';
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
        if (/hanfu|dinasti|selir|kaisar|wuxia|xianxia|pendekar china|istana kekaisaran/.test(s)) return 'cdrama_wuxia';
        if (/drama china|c-drama|cdrama|ceo|presdir|konglomerat|penthouse|perusahaan|rebutan warisan|menantu|balas dendam/.test(s)) return 'cdrama_modern';
        if (/horor|hantu|setan|kuntilanak|pocong|mistis|kuburan|mencekam|bayangan gelap|kesurupan|teror/.test(s)) return 'horror_indo';
        if (/kejar|tembak|pistol|polisi|detektif|penjahat|laga|tarung|ledakan|penculik|agen/.test(s)) return 'action_thriller';
        if (/cyberpunk|robot|pesawat luar angkasa|futuristik|hologram|alien|laser|kota neon/.test(s)) return 'scifi_cyber';
        if (/kerajaan|pendekar|pedang|naga|sihir|istana|panglima|kolosal|kutukan/.test(s)) return 'fantasy_epic';
        if (/menangis|rindu|cinta|kasih sayang|keluarga|ibu|ayah|haru|peluk|perpisahan/.test(s)) return 'romance_drama';
        if (/3d|kartun|pixar|hewan bicara|kelinci|rubah|kancil|buaya/.test(s)) return 'pixar_3d';
        if (/anime|ghibli|sakura/.test(s)) return 'anime_ghibli';
        return 'cdrama_modern';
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
        if (/ceo|presdir|bos muda|eksekutif|miliarder|tuan muda/.test(full)) return CHAR_PRESETS[0];
        if (/nyonya|nonya|putri konglomerat|wanita elegan|sekretaris/.test(full)) return CHAR_PRESETS[1];
        if (/hanfu|kaisar|selir|pangeran|ksatria china|putri kerajaan/.test(full)) return CHAR_PRESETS[2];
        if (/kucing|kitten|anjing|kelinci|burung|hewan|musang|rubah/.test(full)) return CHAR_PRESETS.find((x) => x.id === 'pet_companion') || CHAR_PRESETS[0];
        if (/detektif|polisi|agen|penyelidik|preman/.test(full)) return CHAR_PRESETS.find((x) => x.id === 'detective_hero') || CHAR_PRESETS[0];
        if (/pak |bapak|ayah|papa|kakek|om |ustaz|penjaga/.test(full)) return CHAR_PRESETS.find((x) => x.id === 'father_elder') || CHAR_PRESETS[0];
        if (/bu |ibu |mama|nenek|tante|bibi/.test(full)) return CHAR_PRESETS.find((x) => x.id === 'mother_warm') || CHAR_PRESETS[1];
        if (/hijab|jilbab|kerudung/.test(full)) return CHAR_PRESETS.find((x) => x.id === 'woman_hijab') || CHAR_PRESETS[1];
        if (/pendekar|ksatria|raja|prabu/.test(full)) return CHAR_PRESETS.find((x) => x.id === 'warrior_silat') || CHAR_PRESETS[0];
        if (/hantu|sosok|bayangan|pocong|makhluk|misterius/.test(full)) return CHAR_PRESETS.find((x) => x.id === 'shadow_horror') || CHAR_PRESETS[0];
        if (/anak laki|bocah laki|adik laki/.test(full)) return CHAR_PRESETS.find((x) => x.id === 'kid_boy') || CHAR_PRESETS[0];
        if (/anak perempuan|bocah perempuan|adik perempuan/.test(full)) return CHAR_PRESETS.find((x) => x.id === 'kid_girl') || CHAR_PRESETS[1];
        if (/wanita|gadis|cewek|perempuan|putri|nina|salsa|lina|nadia|rina|maya|dewi|sari|ayu|tari|dina|citra|intan|fitri|ratna|rani/.test(full)) {
            return CHAR_PRESETS.find((x) => x.id === 'woman_casual') || CHAR_PRESETS[1];
        }
        return CHAR_PRESETS.find((x) => x.id === 'man_jacket') || CHAR_PRESETS[0];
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
        if (/menangis|tersenyum|kaget|takut|menoleh|tatap|menatap|bisik|"|“/.test(s)) return 'closeup';
        if (/berlari|berjalan|mengejar|menyusuri|melangkah/.test(s)) return 'tracking';
        if (idx === 0) return 'wide';
        return 'dolly_in';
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

    function splitDialogueInTwo(dialogue) {
        const raw = String(dialogue || '').trim();
        if (!raw) return [raw, ''];
        const lines = raw.split(/\n+/).map((l) => l.trim()).filter(Boolean);
        if (lines.length >= 2) {
            const half = Math.ceil(lines.length / 2);
            return [lines.slice(0, half).join('\n'), lines.slice(half).join('\n')];
        }
        const sents = splitSentencesRespectingQuotes(raw);
        if (sents.length >= 2) {
            const halfS = Math.ceil(sents.length / 2);
            return [sents.slice(0, halfS).join(' '), sents.slice(halfS).join(' ')];
        }
        const words = raw.split(/\s+/);
        if (words.length <= 4) return [raw, ''];
        const mid = Math.ceil(words.length / 2);
        return [words.slice(0, mid).join(' '), words.slice(mid).join(' ')];
    }

    function buildSimpleAiAskPrompt(durationSec, styleKey) {
        const dur = Number(durationSec) || 15;
        const maxWords = dur >= 14 ? 26 : (dur >= 9 ? 16 : 12);
        const st = STYLES[styleKey] || STYLES.cdrama_modern;
        return [
            'Dari cerita yang baru kita bahas, tolong tuliskan naskah siap produksi video (' + st.label.replace(/^[^\w]+/, '').trim() + ') memakai teks biasa seperti di bawah (tanpa JSON/tabel):',
            '',
            'ATURAN PENTING AGAR TIDAK TERPOTONG & NYAMBUNG:',
            '1. Tiap adegan = 1 klip ' + dur + ' detik. Jaga dialog per adegan MAKSIMAL ' + maxWords + ' kata saja agar ucapan selesai tuntas dan tidak terpotong di tengah kalimat.',
            '2. Sambungan antar klip WAJIB nyambung: tulis pose/letak akhir adegan N dan mulai adegan N+1 dari pose tersebut.',
            '3. Gunakan detail visual & ekspresi emosional kelas drama sinema (pencahayaan rapi, tatapan, gerakan halus).',
            '',
            'Tokoh:',
            '- [Nama Tokoh 1] ([usia, ciri wajah, gaya rambut, pakaian lengkap persis])',
            '- [Nama Tokoh 2] ([usia, ciri wajah, gaya rambut, pakaian lengkap persis])',
            '',
            'Adegan:',
            '1. [Letak tokoh kiri/kanan, pencahayaan, gerakan visual kontinu di awal].',
            'Nama: "[Dialog singkat maks ' + maxWords + ' kata]"',
            '2. [Melanjutkan persis posisi akhir adegan 1, reaksi/gerakan lanjutan...]',
            'Nama: "[Balasan singkat maks ' + maxWords + ' kata]"'
        ].join('\n');
    }

    const DEFAULT_DATA = {
        style: 'cdrama_modern',
        duration: 15,
        lang: 'en',
        setting: SETTINGS[0].en,
        characters: [
            { id: 'c1', name: 'Dimas', preset: 'cdrama_ceo', appearance: CHAR_PRESETS[0].en },
            { id: 'c2', name: 'Nadia', preset: 'cdrama_lady', appearance: CHAR_PRESETS[1].en }
        ],
        scenes: [
            {
                id: 'sc1',
                camera: 'dolly_in',
                mood: 'serious',
                charIds: ['c1'],
                action: 'berdiri di samping jendela kaca besar ruang kantor mewah menatap hujan malam lalu berbalik menoleh saat mendengar pintu terbuka',
                dialogue: 'Dimas: "Kenapa kamu baru datang sekarang?"',
                done: false
            },
            {
                id: 'sc2',
                camera: 'closeup',
                mood: 'sad',
                charIds: ['c1', 'c2'],
                action: 'menghampiri perlahan dari sisi kanan sambil memegang map dokumen dengan mata berkaca-kaca',
                dialogue: 'Nadia: "Maaf, semua bukti sudah aku bawa. Lihat sendiri isinya."',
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
        analyzeDialogTiming,
        splitDialogueInTwo,
        buildCharacterPrompt,
        buildSceneImagePrompt,
        buildSceneVideoPrompt,
        smartParseAiStory,
        parseBulkDialogsIntoScenes,
        buildSimpleAiAskPrompt
    };
})(window);
