(function () {
    'use strict';

    const TPL = window.SDTemplates;
    const SND = window.SDSoundscape;
    if (!TPL || !SND) return;

    const $ = (id) => document.getElementById(id);
    const rootEl = $('sdStudioRoot');
    const csrfToken = rootEl ? (rootEl.getAttribute('data-csrf') || '') : '';
    const schoolName = rootEl ? (rootEl.getAttribute('data-school') || 'SDN Ciburayut 01') : 'SDN Ciburayut 01';
    const DRAFT_KEY = 'sicibu_studio_drama_draft_v1';

    const el = {
        statScenes: $('sdStatScenes'),
        statLines: $('sdStatLines'),
        statDur: $('sdStatDur'),
        btnGuide: $('sdBtnGuide'),
        guideBox: $('sdGuideBox'),
        projectSelect: $('sdProjectSelect'),
        btnNewProject: $('sdBtnNewProject'),
        btnSaveProject: $('sdBtnSaveProject'),
        btnDeleteProject: $('sdBtnDeleteProject'),
        btnExportJson: $('sdBtnExportJson'),
        btnImportJson: $('sdBtnImportJson'),
        inputJson: $('sdInputJson'),
        saveStatus: $('sdSaveStatus'),
        tplGrid: $('sdTemplateGrid'),
        title: $('sdTitle'),
        genre: $('sdGenre'),
        author: $('sdAuthor'),
        synopsis: $('sdSynopsis'),
        btnPickPeople: $('sdBtnPickPeople'),
        btnAddChar: $('sdBtnAddChar'),
        charList: $('sdCharList'),
        btnAddScene: $('sdBtnAddScene'),
        sceneList: $('sdSceneList'),
        activeSceneHeading: $('sdActiveSceneHeading'),
        btnPrevSceneAudio: $('sdBtnPrevSceneAudio'),
        btnDupScene: $('sdBtnDupScene'),
        btnDelScene: $('sdBtnDelScene'),
        sceneTitle: $('sdSceneTitle'),
        sceneSetting: $('sdSceneSetting'),
        sceneBgType: $('sdSceneBgType'),
        sceneAudioMood: $('sdSceneAudioMood'),
        sceneTransition: $('sdSceneTransition'),
        visualBackdropBox: $('sdVisualBackdropBox'),
        sceneBackdropPreset: $('sdSceneBackdropPreset'),
        sceneMotion: $('sdSceneMotion'),
        visualUploadBox: $('sdVisualUploadBox'),
        btnPickSceneMedia: $('sdBtnPickSceneMedia'),
        inputSceneMedia: $('sdInputSceneMedia'),
        sceneMediaLabel: $('sdSceneMediaLabel'),
        btnClearSceneMedia: $('sdBtnClearSceneMedia'),
        videoTuneRow: $('sdVideoTuneRow'),
        sceneVolVal: $('sdSceneVolVal'),
        sceneVol: $('sdSceneVol'),
        sceneTrimStart: $('sdSceneTrimStart'),
        sceneFit: $('sdSceneFit'),
        sceneNote: $('sdSceneNote'),
        sceneAutoDurInfo: $('sdSceneAutoDurInfo'),
        sceneMinDur: $('sdSceneMinDur'),
        btnAddNarration: $('sdBtnAddNarration'),
        btnAddLine: $('sdBtnAddLine'),
        lineList: $('sdLineList'),
        btnPrompterStart: $('sdBtnPrompterStart'),
        btnPrompterStop: $('sdBtnPrompterStop'),
        prompterRole: $('sdPrompterRole'),
        prompterTts: $('sdPrompterTts'),
        prompterSize: $('sdPrompterSize'),
        prompterBox: $('sdPrompterBox'),
        btnDownloadTxt: $('sdBtnDownloadTxt'),
        btnPrintScript: $('sdBtnPrintScript'),
        printableScript: $('sdPrintableScript'),
        aspect: $('sdAspect'),
        res: $('sdRes'),
        stageShell: $('sdStageShell'),
        canvas: $('sdCanvas'),
        btnPlay: $('sdBtnPlay'),
        btnRestart: $('sdBtnRestart'),
        btnMute: $('sdBtnMute'),
        scrubber: $('sdScrubber'),
        timecode: $('sdTimecode'),
        chkIntro: $('sdChkIntro'),
        chkSceneCards: $('sdChkSceneCards'),
        chkSubtitles: $('sdChkSubtitles'),
        chkCredits: $('sdChkCredits'),
        bgmVolVal: $('sdBgmVolVal'),
        bgmVol: $('sdBgmVol'),
        outFileName: $('sdOutFileName'),
        renderCodecNote: $('sdRenderCodecNote'),
        btnRenderVideo: $('sdBtnRenderVideo'),
        btnCancelRender: $('sdBtnCancelRender'),
        btnDownloadSrt: $('sdBtnDownloadSrt'),
        progressBox: $('sdProgressBox'),
        progressLabel: $('sdProgressLabel'),
        progressPct: $('sdProgressPct'),
        progressFill: $('sdProgressFill'),
        progressSub: $('sdProgressSub'),
        resultBox: $('sdResultBox'),
        resultVideo: $('sdResultVideo'),
        btnDownloadVideo: $('sdBtnDownloadVideo'),
        btnShareVideo: $('sdBtnShareVideo'),
        castModal: $('sdCastModal'),
        btnCloseCastModal: $('sdBtnCloseCastModal'),
        castSearch: $('sdCastSearch'),
        castPickerList: $('sdCastPickerList')
    };

    const ctx = el.canvas ? el.canvas.getContext('2d', { alpha: false }) : null;
    const mediaStore = new Map(); // sceneId -> { kind, url, name, videoEl, imgEl, audioBuffer }
    const dubStore = new Map();   // lineId -> { blob, url, durationSec, audioBuffer }

    const state = {
        dbId: 0,
        activeTab: 'concept',
        selectedSceneId: null,
        project: null,
        timeline: { segments: [], cues: [], totalDuration: 0 },
        studio: {
            aspect: '16:9',
            res: 720,
            intro: true,
            sceneCards: true,
            subtitles: true,
            credits: true,
            bgmVolume: 0.45,
            muted: false,
            playTime: 0,
            isPlaying: false,
            isExporting: false,
            cancelExport: false,
            rafId: null,
            timerId: null,
            recorder: null,
            exportBlob: null,
            exportUrl: '',
            exportFileName: 'Drama_SICIBU.webm',
            exportMime: 'video/webm'
        },
        prompter: {
            running: false,
            timerId: null,
            flatLines: [],
            index: 0
        },
        dubbing: {
            activeLineId: null,
            controller: null
        },
        castCache: null
    };

    /* ==================== UTILITAS & AUDIO ENGINE ==================== */
    function clamp(v, min, max) {
        return Math.min(max, Math.max(min, v));
    }

    function esc(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function formatTime(sec) {
        const s = Math.max(0, Math.floor(Number(sec) || 0));
        const m = Math.floor(s / 60);
        const r = s % 60;
        return String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
    }

    function toast(msg, type) {
        if (typeof window.showAppToast === 'function') {
            window.showAppToast(msg, type || 'info');
            return;
        }
        if (el.saveStatus) el.saveStatus.textContent = msg;
    }

    let videoHostEl = null;
    function ensureVideoHost() {
        if (videoHostEl && videoHostEl.isConnected) return videoHostEl;
        if (!document.body) return null;
        videoHostEl = document.createElement('div');
        videoHostEl.setAttribute('aria-hidden', 'true');
        videoHostEl.style.cssText = 'position:fixed;left:-9999px;top:0;width:4px;height:4px;opacity:0.001;pointer-events:none;overflow:hidden;z-index:-1;';
        document.body.appendChild(videoHostEl);
        return videoHostEl;
    }

    const audio = {
        ctx: null,
        masterBus: null,
        speakerGain: null,
        exportGain: null,
        mediaDest: null,
        moodPlayer: null,
        silentOsc: null,
        activeNodes: [],
        clockBasePlayTime: 0,
        clockBaseCtxTime: null
    };

    function ensureAudioGraph() {
        ensureVideoHost();
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return false;
        if (!audio.ctx) {
            audio.ctx = new AudioCtx();
            audio.masterBus = audio.ctx.createGain();
            audio.speakerGain = audio.ctx.createGain();
            audio.exportGain = audio.ctx.createGain();
            audio.mediaDest = audio.ctx.createMediaStreamDestination();

            audio.speakerGain.gain.value = state.studio.muted ? 0 : 1;
            audio.exportGain.gain.value = 0;

            audio.masterBus.connect(audio.speakerGain);
            audio.speakerGain.connect(audio.ctx.destination);
            audio.masterBus.connect(audio.exportGain);
            audio.exportGain.connect(audio.mediaDest);

            audio.moodPlayer = SND.createMoodPlayer(audio.ctx, audio.masterBus);
            audio.moodPlayer.setVolume(state.studio.bgmVolume);

            try {
                const osc = audio.ctx.createOscillator();
                const tiny = audio.ctx.createGain();
                osc.frequency.value = 20;
                tiny.gain.value = 0.00001;
                osc.connect(tiny);
                tiny.connect(audio.mediaDest);
                osc.start();
                audio.silentOsc = osc;
            } catch (e) {}
        }
        if (audio.ctx.state === 'suspended') {
            audio.ctx.resume().catch(() => {});
        }
        return true;
    }

    async function ensureAudioGraphReady() {
        if (!ensureAudioGraph() || !audio.ctx) return false;
        if (audio.ctx.state === 'suspended') {
            try { await audio.ctx.resume(); } catch (e) {}
        }
        return audio.ctx.state === 'running';
    }

    function updateAudioRouting() {
        if (!audio.ctx || !audio.speakerGain || !audio.exportGain) return;
        const now = audio.ctx.currentTime;
        const spk = state.studio.isExporting ? 0 : (state.studio.muted ? 0 : 1);
        const exp = state.studio.isExporting ? 1 : 0;
        try {
            audio.speakerGain.gain.cancelScheduledValues(now);
            audio.speakerGain.gain.setValueAtTime(spk, now);
            audio.exportGain.gain.cancelScheduledValues(now);
            audio.exportGain.gain.setValueAtTime(exp, now);
        } catch (e) {
            audio.speakerGain.gain.value = spk;
            audio.exportGain.gain.value = exp;
        }
        if (audio.moodPlayer) {
            audio.moodPlayer.setVolume(state.studio.bgmVolume);
        }
    }

    async function decodeBlobAudio(blob) {
        if (!blob || typeof blob.arrayBuffer !== 'function' || blob.size > 160 * 1024 * 1024) return null;
        if (!ensureAudioGraph() || !audio.ctx) return null;
        try {
            const buf = await blob.arrayBuffer();
            return await new Promise((resolve) => {
                let done = false;
                const ok = (ab) => { if (!done) { done = true; resolve(ab || null); } };
                const fail = () => { if (!done) { done = true; resolve(null); } };
                try {
                    const p = audio.ctx.decodeAudioData(buf, ok, fail);
                    if (p && typeof p.then === 'function') p.then(ok, fail);
                } catch (e) {
                    fail();
                }
            });
        } catch (e) {
            return null;
        }
    }

    function stopAllScheduledAudio() {
        audio.clockBaseCtxTime = null;
        if (audio.moodPlayer) audio.moodPlayer.stop();
        const nodes = audio.activeNodes.splice(0, audio.activeNodes.length);
        nodes.forEach((item) => {
            try { item.src.stop(); } catch (e) {}
            try { item.src.disconnect(); item.gain.disconnect(); } catch (e2) {}
        });
    }

    function scheduleAudioBufferWindow(buf, whenSec, offsetSec, durSec, gainVal) {
        if (!audio.ctx || !audio.masterBus || !buf) return;
        const off = Math.max(0, Number(offsetSec) || 0);
        if (off >= buf.duration - 0.02 || durSec <= 0.02) return;
        const playDur = Math.min(durSec, Math.max(0.02, buf.duration - off));
        const src = audio.ctx.createBufferSource();
        src.buffer = buf;
        const gain = audio.ctx.createGain();
        gain.gain.setValueAtTime(clamp(gainVal, 0, 1.5), whenSec);
        src.connect(gain);
        gain.connect(audio.masterBus);
        try {
            src.start(whenSec, off, playDur);
            audio.activeNodes.push({ src, gain });
        } catch (e) {
            try { src.disconnect(); gain.disconnect(); } catch (e2) {}
        }
    }

    function scheduleDramaAudio(t0) {
        stopAllScheduledAudio();
        if (!audio.ctx || !audio.masterBus) return;
        const baseWhen = audio.ctx.currentTime + 0.03;
        audio.clockBasePlayTime = t0;
        audio.clockBaseCtxTime = baseWhen;

        // 1. Suara asli klip video per adegan
        state.timeline.segments.forEach((seg) => {
            if (seg.kind !== 'scene' || seg.end <= t0 + 0.02) return;
            const media = mediaStore.get(seg.scene.id);
            if (!media || media.kind !== 'video' || !media.audioBuffer) return;
            const vol = clamp((seg.scene.volume ?? 85) / 100, 0, 1.5);
            if (vol <= 0.005) return;
            const winStart = Math.max(t0, seg.start);
            const trimStart = Number(seg.scene.trimStart) || 0;
            const offset = trimStart + (winStart - seg.start);
            const dur = seg.end - winStart;
            scheduleAudioBufferWindow(media.audioBuffer, baseWhen + (winStart - t0), offset, dur, vol);
        });

        // 2. Rekaman suara dubbing per baris dialog
        state.timeline.cues.forEach((cue) => {
            if (cue.end <= t0 + 0.02) return;
            const dub = dubStore.get(cue.lineId);
            if (!dub || !dub.audioBuffer) return;
            const winStart = Math.max(t0, cue.start);
            const offset = winStart - cue.start;
            const dur = cue.end - winStart;
            scheduleAudioBufferWindow(dub.audioBuffer, baseWhen + (winStart - t0), offset, dur, 1.15);
        });
    }

    /* ==================== PROYEK & PENYIMPANAN ==================== */
    function normalizeProject(raw) {
        const p = raw && typeof raw === 'object' ? raw : {};
        const chars = Array.isArray(p.characters) && p.characters.length
            ? p.characters.map((c) => ({
                id: c.id || TPL.uid('ch'),
                name: String(c.name || 'Tokoh'),
                role: String(c.role || 'Pemeran'),
                color: c.color || '#38bdf8',
                pitch: clamp(Number(c.pitch) || 1.0, 0.6, 1.6),
                rate: clamp(Number(c.rate) || 0.98, 0.7, 1.4)
            }))
            : [{ id: TPL.uid('ch'), name: 'Narator', role: 'Narator', color: '#38bdf8', pitch: 1, rate: 0.96 }];

        const scenes = Array.isArray(p.scenes) && p.scenes.length
            ? p.scenes.map((sc, i) => ({
                id: sc.id || TPL.uid('sc'),
                title: String(sc.title || ('Adegan ' + (i + 1))),
                setting: String(sc.setting || ''),
                bgType: ['backdrop', 'video', 'image'].includes(sc.bgType) ? sc.bgType : 'backdrop',
                backdropPreset: sc.backdropPreset || 'malam_kabut',
                motion: sc.motion || 'zoom_in',
                audioMood: sc.audioMood || 'none',
                transition: sc.transition || 'fade_black',
                note: String(sc.note || ''),
                minDuration: clamp(Number(sc.minDuration) || 5, 2, 300),
                fit: sc.fit === 'contain' ? 'contain' : 'cover',
                trimStart: Math.max(0, Number(sc.trimStart) || 0),
                volume: clamp(sc.volume === undefined ? 85 : Number(sc.volume), 0, 150),
                mediaName: String(sc.mediaName || ''),
                lines: Array.isArray(sc.lines)
                    ? sc.lines.map((ln) => ({
                        id: ln.id || TPL.uid('ln'),
                        charId: ln.charId || chars[0].id,
                        mood: String(ln.mood || 'Normal'),
                        duration: clamp(Number(ln.duration) || 3.5, 1, 60),
                        text: String(ln.text || '')
                    }))
                    : []
            }))
            : [];

        return {
            title: String(p.title || 'Drama Sekolah'),
            genre: String(p.genre || 'Pendidikan & Karakter'),
            author: String(p.author || schoolName),
            synopsis: String(p.synopsis || ''),
            characters: chars,
            scenes
        };
    }

    function saveDraftLocal() {
        try {
            localStorage.setItem(DRAFT_KEY, JSON.stringify({
                dbId: state.dbId || 0,
                project: state.project
            }));
        } catch (e) {}
    }

    function getSelectedScene() {
        const scenes = (state.project && state.project.scenes) || [];
        return scenes.find((s) => s.id === state.selectedSceneId) || scenes[0] || null;
    }

    function getCharMap() {
        const m = {};
        ((state.project && state.project.characters) || []).forEach((c) => {
            m[c.id] = c;
        });
        return m;
    }

    function calcSceneDuration(sc) {
        let linesDur = 0.6;
        (sc.lines || []).forEach((ln) => {
            const dub = dubStore.get(ln.id);
            const effDur = Math.max(Number(ln.duration) || 3.5, dub ? (dub.durationSec + 0.35) : 0);
            linesDur += effDur + 0.25;
        });
        return Math.max(Number(sc.minDuration) || 4, Math.round(linesDur * 10) / 10);
    }

    function rebuildTimeline() {
        const segs = [];
        const cues = [];
        let cursor = 0;

        if (state.studio.intro) {
            segs.push({ kind: 'intro', start: 0, end: 3.5 });
            cursor = 3.5;
        }

        (state.project.scenes || []).forEach((sc, idx) => {
            const dur = calcSceneDuration(sc);
            const start = cursor;
            const end = start + dur;
            segs.push({ kind: 'scene', index: idx, scene: sc, start, end, dur });

            let lCursor = start + (state.studio.sceneCards ? 1.1 : 0.4);
            (sc.lines || []).forEach((ln) => {
                const dub = dubStore.get(ln.id);
                const lDur = Math.max(Number(ln.duration) || 3.5, dub ? (dub.durationSec + 0.35) : 0);
                if (lCursor < end - 0.2) {
                    const cEnd = Math.min(end - 0.1, lCursor + lDur);
                    cues.push({
                        lineId: ln.id,
                        sceneId: sc.id,
                        charId: ln.charId,
                        mood: ln.mood,
                        text: ln.text,
                        start: Math.round(lCursor * 100) / 100,
                        end: Math.round(cEnd * 100) / 100
                    });
                    lCursor = cEnd + 0.25;
                }
            });

            cursor = end;
        });

        if (state.studio.credits) {
            segs.push({ kind: 'credits', start: cursor, end: cursor + 5.0 });
            cursor += 5.0;
        }

        state.timeline = { segments: segs, cues, totalDuration: cursor };
        state.studio.playTime = clamp(state.studio.playTime, 0, cursor);
        updateStatsUi();
    }

    function updateStatsUi() {
        const scenes = (state.project && state.project.scenes) || [];
        const lineCount = scenes.reduce((acc, s) => acc + (s.lines ? s.lines.length : 0), 0);
        if (el.statScenes) el.statScenes.textContent = String(scenes.length);
        if (el.statLines) el.statLines.textContent = String(lineCount);
        if (el.statDur) el.statDur.textContent = formatTime(state.timeline.totalDuration);
        updatePlayerUi();
    }

    function syncConceptInputs() {
        if (!state.project) return;
        if (el.title) el.title.value = state.project.title || '';
        if (el.genre) {
            const exists = Array.from(el.genre.options).some((o) => o.value === state.project.genre);
            if (exists) el.genre.value = state.project.genre;
        }
        if (el.author) el.author.value = state.project.author || '';
        if (el.synopsis) el.synopsis.value = state.project.synopsis || '';
        if (el.outFileName) {
            const clean = String(state.project.title || 'Drama_SICIBU')
                .replace(/[^a-zA-Z0-9_\-\s]/g, '').trim().replace(/\s+/g, '_') || 'Drama_SICIBU';
            el.outFileName.value = clean;
        }
    }

    function refreshAllViews(keepSceneSelection) {
        if (!keepSceneSelection || !getSelectedScene()) {
            const first = (state.project.scenes || [])[0];
            state.selectedSceneId = first ? first.id : null;
        }
        rebuildTimeline();
        syncConceptInputs();
        renderCharacters();
        renderSceneList();
        renderActiveSceneEditor();
        renderRehearsalViews();
        drawSceneAtTime(state.studio.playTime);
        saveDraftLocal();
        if (el.btnDeleteProject) el.btnDeleteProject.hidden = !(state.dbId > 0);
    }

    /* ==================== RENDER UI TAB 1: TEMPLATE & TOKOH ==================== */
    function renderTemplates() {
        if (!el.tplGrid) return;
        el.tplGrid.innerHTML = TPL.TEMPLATES.map((tpl) => (
            '<button type="button" class="sd-tpl-card" data-tpl="' + esc(tpl.id) + '">'
            + '<span class="sd-tpl-icon">' + tpl.icon + '</span>'
            + '<strong>' + esc(tpl.name) + '</strong>'
            + '<small>' + esc(tpl.desc) + '</small>'
            + '</button>'
        )).join('');

        el.tplGrid.querySelectorAll('.sd-tpl-card').forEach((btn) => {
            btn.addEventListener('click', () => {
                const tplId = btn.getAttribute('data-tpl');
                const found = TPL.TEMPLATES.find((t) => t.id === tplId);
                if (!found) return;
                const hasLines = (state.project.scenes || []).some((s) => (s.lines || []).length > 0);
                if (hasLines && !confirm('Ganti isi cerita saat ini dengan template "' + found.name + '"?')) {
                    return;
                }
                stopStudioPlayback(false);
                stopPrompter();
                state.dbId = 0;
                if (el.projectSelect) el.projectSelect.value = '';
                clearRuntimeMedia();
                state.project = normalizeProject(found.build(schoolName));
                refreshAllViews(false);
                toast('Template "' + found.name + '" dimuat! Silakan edit atau langsung coba putar.', 'success');
            });
        });
    }

    function clearRuntimeMedia() {
        mediaStore.forEach((m) => {
            if (m && m.url) { try { URL.revokeObjectURL(m.url); } catch (e) {} }
            if (m && m.videoEl && m.videoEl.parentNode) m.videoEl.remove();
        });
        mediaStore.clear();
        dubStore.forEach((d) => {
            if (d && d.url) { try { URL.revokeObjectURL(d.url); } catch (e) {} }
        });
        dubStore.clear();
    }

    function renderCharacters() {
        if (!el.charList) return;
        const chars = state.project.characters || [];
        el.charList.innerHTML = chars.map((ch, idx) => (
            '<div class="sd-char-row" data-char-idx="' + idx + '">'
            + '<input type="color" class="sd-char-color" value="' + esc(ch.color || '#38bdf8') + '" title="Warna teks subtitle tokoh">'
            + '<input type="text" class="sd-input sm sd-char-name" value="' + esc(ch.name) + '" placeholder="Nama tokoh">'
            + '<input type="text" class="sd-input sm sd-char-role" value="' + esc(ch.role || '') + '" placeholder="Peran (mis. Siswa)">'
            + '<select class="sd-select sm sd-char-voice" title="Profil nada suara latihan">'
            + '<option value="1.0"' + (Math.abs(ch.pitch - 1.0) < 0.12 ? ' selected' : '') + '>Suara Normal</option>'
            + '<option value="1.25"' + (ch.pitch >= 1.12 ? ' selected' : '') + '>Suara Tinggi/Anak</option>'
            + '<option value="0.78"' + (ch.pitch <= 0.88 ? ' selected' : '') + '>Suara Berat/Dewasa</option>'
            + '</select>'
            + '<button type="button" class="sd-btn danger sm sd-char-del" title="Hapus tokoh"' + (chars.length <= 1 ? ' disabled' : '') + '>✕</button>'
            + '</div>'
        )).join('');

        el.charList.querySelectorAll('.sd-char-row').forEach((row) => {
            const idx = Number(row.getAttribute('data-char-idx'));
            const ch = state.project.characters[idx];
            if (!ch) return;

            row.querySelector('.sd-char-color')?.addEventListener('input', (ev) => {
                ch.color = ev.target.value;
                onProjectEdited(true);
            });
            row.querySelector('.sd-char-name')?.addEventListener('input', (ev) => {
                ch.name = ev.target.value;
                onProjectEdited(true);
            });
            row.querySelector('.sd-char-role')?.addEventListener('input', (ev) => {
                ch.role = ev.target.value;
                saveDraftLocal();
                renderRehearsalViews();
            });
            row.querySelector('.sd-char-voice')?.addEventListener('change', (ev) => {
                ch.pitch = Number(ev.target.value) || 1.0;
                saveDraftLocal();
            });
            row.querySelector('.sd-char-del')?.addEventListener('click', () => {
                if (state.project.characters.length <= 1) return;
                const removedId = ch.id;
                state.project.characters.splice(idx, 1);
                const fallbackId = state.project.characters[0].id;
                state.project.scenes.forEach((sc) => {
                    (sc.lines || []).forEach((ln) => {
                        if (ln.charId === removedId) ln.charId = fallbackId;
                    });
                });
                refreshAllViews(true);
            });
        });
    }

    function addCharacterWithName(name, role) {
        const palette = ['#facc15', '#38bdf8', '#f472b6', '#34d399', '#fb923c', '#a78bfa'];
        const count = state.project.characters.length;
        state.project.characters.push({
            id: TPL.uid('ch'),
            name: name || ('Tokoh ' + (count + 1)),
            role: role || 'Pemeran',
            color: palette[count % palette.length],
            pitch: 1.0,
            rate: 0.98
        });
        refreshAllViews(true);
    }

    /* ==================== RENDER UI TAB 2: ADEGAN & DIALOG ==================== */
    function renderSceneList() {
        if (!el.sceneList) return;
        const scenes = state.project.scenes || [];
        const scActive = getSelectedScene();
        if (!scenes.length) {
            el.sceneList.innerHTML = '<div class="sd-muted">Belum ada adegan. Klik <strong>➕ Adegan</strong>.</div>';
            return;
        }
        el.sceneList.innerHTML = scenes.map((sc, idx) => {
            const activeCls = scActive && sc.id === scActive.id ? ' active' : '';
            const dur = calcSceneDuration(sc);
            const icon = sc.bgType === 'video' ? '🎬' : (sc.bgType === 'image' ? '🖼️' : '🎨');
            return (
                '<div class="sd-scene-item' + activeCls + '" data-sc-id="' + esc(sc.id) + '" data-sc-idx="' + idx + '">'
                + '<div class="sd-scene-item-info">'
                + '<div class="sd-scene-item-title">' + icon + ' ' + esc(sc.title || ('Adegan ' + (idx + 1))) + '</div>'
                + '<div class="sd-scene-item-sub">' + (sc.lines ? sc.lines.length : 0) + ' dialog · ' + dur.toFixed(1) + ' dtk</div>'
                + '</div>'
                + '<input type="number" class="sd-scene-order-inp" min="1" max="' + scenes.length + '" value="' + (idx + 1) + '" title="Ketik nomor urutan adegan lalu Enter">'
                + '</div>'
            );
        }).join('');

        el.sceneList.querySelectorAll('.sd-scene-item').forEach((item) => {
            const scId = item.getAttribute('data-sc-id');
            const idx = Number(item.getAttribute('data-sc-idx'));
            item.addEventListener('click', (ev) => {
                if (ev.target.closest('.sd-scene-order-inp')) return;
                state.selectedSceneId = scId;
                renderSceneList();
                renderActiveSceneEditor();
            });
            const ord = item.querySelector('.sd-scene-order-inp');
            if (ord) {
                ord.addEventListener('click', (e) => e.stopPropagation());
                const commitMove = () => {
                    const parsed = parseInt(ord.value, 10);
                    if (!Number.isFinite(parsed)) { ord.value = String(idx + 1); return; }
                    const target = clamp(parsed - 1, 0, Math.max(0, scenes.length - 1));
                    if (target === idx) { ord.value = String(idx + 1); return; }
                    const [moved] = scenes.splice(idx, 1);
                    scenes.splice(target, 0, moved);
                    refreshAllViews(true);
                };
                ord.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); commitMove(); } });
                ord.addEventListener('change', commitMove);
            }
        });
    }

    function renderActiveSceneEditor() {
        const sc = getSelectedScene();
        if (!sc) return;
        const idx = state.project.scenes.indexOf(sc);
        if (el.activeSceneHeading) el.activeSceneHeading.textContent = 'Adegan #' + (idx + 1);
        if (el.sceneTitle) el.sceneTitle.value = sc.title || '';
        if (el.sceneSetting) el.sceneSetting.value = sc.setting || '';
        if (el.sceneBgType) el.sceneBgType.value = sc.bgType || 'backdrop';
        if (el.sceneAudioMood) el.sceneAudioMood.value = sc.audioMood || 'none';
        if (el.sceneTransition) el.sceneTransition.value = sc.transition || 'fade_black';
        if (el.sceneBackdropPreset) el.sceneBackdropPreset.value = sc.backdropPreset || 'malam_kabut';
        if (el.sceneMotion) el.sceneMotion.value = sc.motion || 'zoom_in';
        if (el.sceneVol) el.sceneVol.value = String(Math.round(sc.volume ?? 85));
        if (el.sceneVolVal) el.sceneVolVal.textContent = Math.round(sc.volume ?? 85) + '%';
        if (el.sceneTrimStart) el.sceneTrimStart.value = String(sc.trimStart || 0);
        if (el.sceneFit) el.sceneFit.value = sc.fit || 'cover';
        if (el.sceneNote) el.sceneNote.value = sc.note || '';
        if (el.sceneMinDur) el.sceneMinDur.value = String(sc.minDuration || 5);
        if (el.sceneAutoDurInfo) el.sceneAutoDurInfo.textContent = 'total saat ini ' + calcSceneDuration(sc).toFixed(1) + ' dtk';
        if (el.btnDelScene) el.btnDelScene.disabled = state.project.scenes.length <= 1;

        const isBackdrop = sc.bgType === 'backdrop';
        if (el.visualBackdropBox) el.visualBackdropBox.hidden = !isBackdrop;
        if (el.visualUploadBox) el.visualUploadBox.hidden = isBackdrop;
        if (el.videoTuneRow) el.videoTuneRow.hidden = sc.bgType !== 'video';

        const media = mediaStore.get(sc.id);
        if (el.sceneMediaLabel) {
            if (media) {
                el.sceneMediaLabel.textContent = '✓ Terpasang: ' + media.name + (media.kind === 'video' && media.duration ? ' (' + media.duration.toFixed(1) + ' dtk)' : '');
            } else if (sc.mediaName) {
                el.sceneMediaLabel.textContent = '⚠️ File "' + sc.mediaName + '" dari proyek tersimpan — pilih ulang file agar muncul di layar.';
            } else {
                el.sceneMediaLabel.textContent = 'Belum ada file dipilih (memakai latar sinematik otomatis).';
            }
        }
        if (el.btnClearSceneMedia) el.btnClearSceneMedia.hidden = !media;

        renderLineEditor(sc);
    }

    function renderLineEditor(sc) {
        if (!el.lineList) return;
        const lines = sc.lines || [];
        const chars = state.project.characters || [];
        const charMap = getCharMap();
        const moods = ['Normal', 'Senang', 'Berbisik', 'Takut/Kaget', 'Marah/Tegas', 'Sedih'];

        if (!lines.length) {
            el.lineList.innerHTML = '<div class="sd-muted">Belum ada dialog di adegan ini. Klik <strong>➕ Tambah Dialog</strong> atau <strong>📢 + Narator</strong>.</div>';
            return;
        }

        el.lineList.innerHTML = lines.map((ln, lIdx) => {
            const ch = charMap[ln.charId] || chars[0] || { id: '', name: 'Tokoh', color: '#38bdf8' };
            const dub = dubStore.get(ln.id);
            const isRecThis = state.dubbing.activeLineId === ln.id;

            const charOpts = chars.map((c) => (
                '<option value="' + esc(c.id) + '"' + (c.id === ch.id ? ' selected' : '') + '>' + esc(c.name) + '</option>'
            )).join('');
            const moodOpts = moods.map((m) => (
                '<option value="' + esc(m) + '"' + (m === (ln.mood || 'Normal') ? ' selected' : '') + '>' + esc(m) + '</option>'
            )).join('');

            return (
                '<div class="sd-line-card" data-line-id="' + esc(ln.id) + '" data-line-idx="' + lIdx + '" style="border-left-color:' + esc(ch.color) + '">'
                + '<div class="sd-line-top">'
                + '<strong style="font-size:12px;min-width:24px;">#' + (lIdx + 1) + '</strong>'
                + '<select class="sd-select sm sd-ln-char">' + charOpts + '</select>'
                + '<select class="sd-select sm sd-ln-mood">' + moodOpts + '</select>'
                + '<input type="number" class="sd-input sm sd-line-dur" min="1" max="60" step="0.5" value="' + Number(ln.duration || 3.5).toFixed(1) + '" title="Durasi tampil (detik)">'
                + '<button type="button" class="sd-btn muted sm sd-ln-tts" title="Dengar suara otomatis browser (gratis)">🗣️ Dengar</button>'
                + '<button type="button" class="sd-btn ' + (isRecThis ? 'danger' : 'muted') + ' sm sd-ln-dub">' + (isRecThis ? '⏹️ Stop Rekam' : (dub ? '🎙️ Rekam Ulang' : '🎙️ Rekam Suara')) + '</button>'
                + (dub ? '<button type="button" class="sd-btn muted sm sd-ln-play-dub" title="Putar suara rekaman">🔊</button><button type="button" class="sd-btn muted sm sd-ln-del-dub" title="Hapus rekaman suara">🗑️</button>' : '')
                + '<button type="button" class="sd-btn danger sm sd-ln-del" title="Hapus baris dialog">✕</button>'
                + '</div>'
                + (dub ? '<span class="sd-line-audio-badge">🎙️ Rekaman suara tersimpan (' + dub.durationSec.toFixed(1) + ' dtk)</span>' : '')
                + '<textarea class="sd-textarea sd-ln-text" rows="2" placeholder="Tulis kalimat dialog atau narasi...">' + esc(ln.text) + '</textarea>'
                + '</div>'
            );
        }).join('');

        el.lineList.querySelectorAll('.sd-line-card').forEach((card) => {
            const lIdx = Number(card.getAttribute('data-line-idx'));
            const ln = sc.lines[lIdx];
            if (!ln) return;

            card.querySelector('.sd-ln-char')?.addEventListener('change', (ev) => {
                ln.charId = ev.target.value;
                const ch = getCharMap()[ln.charId];
                if (ch) card.style.borderLeftColor = ch.color;
                onProjectEdited(true);
            });
            card.querySelector('.sd-ln-mood')?.addEventListener('change', (ev) => {
                ln.mood = ev.target.value;
                onProjectEdited(true);
            });
            card.querySelector('.sd-ln-dur')?.addEventListener('change', (ev) => {
                ln.duration = clamp(Number(ev.target.value) || 3.5, 1, 60);
                onProjectEdited(true);
            });
            card.querySelector('.sd-ln-text')?.addEventListener('input', (ev) => {
                ln.text = ev.target.value;
                onProjectEdited(true);
            });
            card.querySelector('.sd-ln-tts')?.addEventListener('click', () => {
                const ch = getCharMap()[ln.charId] || { pitch: 1, rate: 0.98 };
                SND.speakLine(ln.text, { pitch: ch.pitch, rate: ch.rate });
            });
            card.querySelector('.sd-ln-dub')?.addEventListener('click', () => toggleLineDubbing(sc, ln));
            card.querySelector('.sd-ln-play-dub')?.addEventListener('click', () => {
                const d = dubStore.get(ln.id);
                if (d && d.url) {
                    const a = new Audio(d.url);
                    a.play().catch(() => {});
                }
            });
            card.querySelector('.sd-ln-del-dub')?.addEventListener('click', () => {
                const d = dubStore.get(ln.id);
                if (d && d.url) { try { URL.revokeObjectURL(d.url); } catch (e) {} }
                dubStore.delete(ln.id);
                refreshAllViews(true);
            });
            card.querySelector('.sd-ln-del')?.addEventListener('click', () => {
                sc.lines.splice(lIdx, 1);
                refreshAllViews(true);
            });
        });
    }

    async function toggleLineDubbing(sc, ln) {
        if (state.dubbing.activeLineId) {
            const ctrl = state.dubbing.controller;
            const prevLineId = state.dubbing.activeLineId;
            state.dubbing.activeLineId = null;
            state.dubbing.controller = null;
            try {
                const rec = ctrl ? await ctrl.stop() : null;
                if (rec && rec.blob && rec.blob.size > 200) {
                    const old = dubStore.get(prevLineId);
                    if (old && old.url) { try { URL.revokeObjectURL(old.url); } catch (e) {} }
                    const ab = await decodeBlobAudio(rec.blob);
                    dubStore.set(prevLineId, {
                        blob: rec.blob,
                        url: URL.createObjectURL(rec.blob),
                        durationSec: ab ? Math.max(0.5, Math.round(ab.duration * 10) / 10) : rec.durationSec,
                        audioBuffer: ab
                    });
                    if (prevLineId === ln.id) {
                        ln.duration = Math.max(Number(ln.duration) || 2, (dubStore.get(prevLineId).durationSec || 2) + 0.4);
                    }
                    toast('Suara dubbing berhasil direkam!', 'success');
                }
            } catch (err) {
                toast('Gagal menyelesaikan rekaman suara.', 'error');
            }
            refreshAllViews(true);
            return;
        }

        try {
            const ctrl = await SND.startMicDubRecorder();
            state.dubbing.activeLineId = ln.id;
            state.dubbing.controller = ctrl;
            renderLineEditor(sc);
            toast('Sedang merekam suara dialog... Klik "Stop Rekam" jika selesai.', 'info');
        } catch (err) {
            toast((err && err.message) || 'Izin mikrofon ditolak browser.', 'error');
        }
    }

    function onProjectEdited(keepPreview) {
        rebuildTimeline();
        renderRehearsalViews();
        if (el.sceneAutoDurInfo) {
            const sc = getSelectedScene();
            if (sc) el.sceneAutoDurInfo.textContent = 'total saat ini ' + calcSceneDuration(sc).toFixed(1) + ' dtk';
        }
        if (keepPreview && !state.studio.isPlaying) {
            drawSceneAtTime(state.studio.playTime);
        }
        saveDraftLocal();
    }

    /* ==================== TAB 3: LATIHAN PROMPTER & CETAK ==================== */
    function renderRehearsalViews() {
        if (el.printableScript) {
            el.printableScript.innerHTML = TPL.buildPrintableHtml(state.project);
        }
        if (el.prompterRole) {
            const prevVal = el.prompterRole.value;
            const opts = ['<option value="all">Semua Tokoh (Sutradara / Baca Bareng)</option>'];
            (state.project.characters || []).forEach((c) => {
                opts.push('<option value="' + esc(c.id) + '">Peran Saya: ' + esc(c.name) + '</option>');
            });
            el.prompterRole.innerHTML = opts.join('');
            if (Array.from(el.prompterRole.options).some((o) => o.value === prevVal)) {
                el.prompterRole.value = prevVal;
            }
        }
        renderPrompterList(-1);
    }

    function buildFlatPrompterLines() {
        const list = [];
        const charMap = getCharMap();
        (state.project.scenes || []).forEach((sc, sIdx) => {
            (sc.lines || []).forEach((ln, lIdx) => {
                const ch = charMap[ln.charId] || { id: '', name: 'Tokoh', color: '#38bdf8', pitch: 1, rate: 0.98 };
                list.push({
                    sceneTitle: 'Adegan ' + (sIdx + 1) + ': ' + (sc.title || ''),
                    isFirstInScene: lIdx === 0,
                    line: ln,
                    char: ch
                });
            });
        });
        return list;
    }

    function renderPrompterList(activeIdx) {
        if (!el.prompterBox) return;
        const sizeCls = 'size-' + (el.prompterSize ? el.prompterSize.value : 'lg');
        el.prompterBox.className = 'sd-prompter-stage ' + sizeCls;
        const flat = buildFlatPrompterLines();
        state.prompter.flatLines = flat;

        if (!flat.length) {
            el.prompterBox.innerHTML = '<div class="sd-prompter-empty">Belum ada baris dialog untuk latihan.</div>';
            return;
        }
        const myRole = el.prompterRole ? el.prompterRole.value : 'all';
        el.prompterBox.innerHTML = flat.map((item, idx) => {
            const isMine = myRole !== 'all' && item.char.id === myRole;
            const actCls = idx === activeIdx ? ' active' : '';
            const mineCls = isMine ? ' my-role' : '';
            const hdr = item.isFirstInScene ? '<div class="sd-prompter-scene-hdr">' + esc(item.sceneTitle) + '</div>' : '';
            const moodTag = (item.line.mood && item.line.mood !== 'Normal') ? ' (' + esc(item.line.mood) + ')' : '';
            return hdr
                + '<div class="sd-prompter-line' + actCls + mineCls + '" data-pidx="' + idx + '" style="border-left-color:' + esc(item.char.color) + '">'
                + '<div class="sd-prompter-speaker" style="color:' + esc(item.char.color) + '">'
                + esc(item.char.name) + moodTag + (isMine ? ' ⭐ (GILIRAN ANDA)' : '')
                + '</div>'
                + '<div class="sd-prompter-text">' + esc(item.line.text) + '</div>'
                + '</div>';
        }).join('');

        if (activeIdx >= 0) {
            const activeRow = el.prompterBox.querySelector('[data-pidx="' + activeIdx + '"]');
            if (activeRow) activeRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    function stopPrompter() {
        state.prompter.running = false;
        if (state.prompter.timerId) {
            clearTimeout(state.prompter.timerId);
            state.prompter.timerId = null;
        }
        SND.stopSpeech();
        if (el.btnPrompterStart) el.btnPrompterStart.disabled = false;
        if (el.btnPrompterStop) el.btnPrompterStop.disabled = true;
        renderPrompterList(-1);
    }

    function stepPrompter(idx) {
        if (!state.prompter.running) return;
        const flat = state.prompter.flatLines;
        if (!flat.length || idx >= flat.length) {
            stopPrompter();
            toast('Latihan naskah selesai dari awal sampai akhir!', 'success');
            return;
        }
        state.prompter.index = idx;
        renderPrompterList(idx);

        const item = flat[idx];
        const myRole = el.prompterRole ? el.prompterRole.value : 'all';
        const ttsMode = el.prompterTts ? el.prompterTts.value : 'others';
        const isMine = myRole !== 'all' && item.char.id === myRole;
        const shouldSpeak = ttsMode === 'all' || (ttsMode === 'others' && !isMine);
        const holdMs = Math.max(2000, Math.round((Number(item.line.duration) || 3.5) * 1000));

        const nextStep = () => {
            if (!state.prompter.running) return;
            state.prompter.timerId = setTimeout(() => stepPrompter(idx + 1), 450);
        };

        if (shouldSpeak) {
            SND.speakLine(item.line.text, { pitch: item.char.pitch, rate: item.char.rate }, nextStep);
        } else {
            state.prompter.timerId = setTimeout(nextStep, holdMs);
        }
    }

    /* ==================== TAB 4: STUDIO VIDEO CANVAS & RENDERER ==================== */
    function syncCanvasResolution() {
        if (!el.canvas) return;
        const hBase = Number(state.studio.res) || 720;
        let w = 1280;
        let h = hBase;
        if (state.studio.aspect === '9:16') {
            h = hBase === 1080 ? 1280 : (hBase === 480 ? 854 : 1280);
            w = Math.round((h * 9) / 16);
        } else if (state.studio.aspect === '1:1') {
            w = hBase;
            h = hBase;
        } else {
            w = Math.round((hBase * 16) / 9);
            h = hBase;
        }
        w = Math.round(w / 2) * 2;
        h = Math.round(h / 2) * 2;
        if (el.canvas.width !== w || el.canvas.height !== h) {
            el.canvas.width = w;
            el.canvas.height = h;
        }
        if (el.stageShell) {
            el.stageShell.style.aspectRatio = state.studio.aspect.replace(':', ' / ');
        }
    }

    function wrapCanvasLines(text, maxWidth) {
        const words = String(text || '').trim().split(/\s+/).filter(Boolean);
        const lines = [];
        let cur = '';
        words.forEach((w) => {
            const test = cur ? (cur + ' ' + w) : w;
            if (cur && ctx.measureText(test).width > maxWidth) {
                lines.push(cur);
                cur = w;
            } else {
                cur = test;
            }
        });
        if (cur) lines.push(cur);
        return lines;
    }

    function drawIntroCard(t, dur) {
        const W = el.canvas.width;
        const H = el.canvas.height;
        const alpha = t < 0.6 ? (t / 0.6) : (t > dur - 0.6 ? (dur - t) / 0.6 : 1);

        TPL.drawBackdrop(ctx, W, H, 'panggung_teater', t, 'zoom_in');
        ctx.save();
        ctx.globalAlpha = clamp(alpha, 0, 1);

        ctx.strokeStyle = 'rgba(250, 204, 21, 0.48)';
        ctx.lineWidth = Math.max(2, Math.round(W / 420));
        ctx.strokeRect(W * 0.06, H * 0.08, W * 0.88, H * 0.84);

        const kSize = Math.max(14, Math.round(H * 0.028));
        ctx.font = '800 ' + kSize + 'px "Plus Jakarta Sans", system-ui, sans-serif';
        ctx.fillStyle = '#38bdf8';
        ctx.textAlign = 'center';
        ctx.fillText(String(state.project.genre || 'DRAMA SEKOLAH').toUpperCase(), W / 2, H * 0.31);

        const tSize = Math.max(24, Math.round(H * 0.068));
        ctx.font = '800 ' + tSize + 'px "Plus Jakarta Sans", system-ui, sans-serif';
        ctx.fillStyle = '#ffffff';
        const titleLines = wrapCanvasLines(state.project.title || 'Drama Sekolah', W * 0.78);
        const startY = H * 0.45 - ((titleLines.length - 1) * tSize * 0.6);
        titleLines.forEach((ln, idx) => {
            ctx.fillText(ln, W / 2, startY + idx * tSize * 1.2);
        });

        const aSize = Math.max(15, Math.round(H * 0.032));
        ctx.font = '600 ' + aSize + 'px "Plus Jakarta Sans", system-ui, sans-serif';
        ctx.fillStyle = '#e2e8f0';
        ctx.fillText('Karya: ' + (state.project.author || schoolName), W / 2, H * 0.73);
        ctx.restore();
    }

    function drawCreditsCard(t, dur) {
        const W = el.canvas.width;
        const H = el.canvas.height;
        TPL.drawBackdrop(ctx, W, H, 'malam_kabut', t, 'static');
        ctx.save();
        const prog = clamp(t / Math.max(1, dur), 0, 1);
        const yBase = H * 0.88 - prog * (H * 0.65);

        ctx.textAlign = 'center';
        const hSize = Math.max(20, Math.round(H * 0.05));
        ctx.font = '800 ' + hSize + 'px "Plus Jakarta Sans", system-ui, sans-serif';
        ctx.fillStyle = '#facc15';
        ctx.fillText('PEMERAN & KRU', W / 2, yBase);

        const rSize = Math.max(15, Math.round(H * 0.034));
        ctx.font = '700 ' + rSize + 'px "Plus Jakarta Sans", system-ui, sans-serif';
        const chars = state.project.characters || [];
        chars.forEach((c, idx) => {
            ctx.fillStyle = c.color || '#ffffff';
            ctx.fillText(c.name + '  —  ' + (c.role || 'Pemeran'), W / 2, yBase + (idx + 1.4) * (rSize * 1.55));
        });

        ctx.fillStyle = '#cbd5e1';
        ctx.fillText('Terima kasih telah menyaksikan • ' + (state.project.author || schoolName), W / 2, yBase + (chars.length + 2.6) * (rSize * 1.55));
        ctx.restore();
    }

    function drawMediaCoverContain(elMedia, wSrc, hSrc, fitMode, motion, tInScene) {
        const W = el.canvas.width;
        const H = el.canvas.height;
        const scaleBase = fitMode === 'contain'
            ? Math.min(W / wSrc, H / hSrc)
            : Math.max(W / wSrc, H / hSrc);

        let extraScale = 1;
        let dx = 0;
        if (motion === 'zoom_in') extraScale = 1 + Math.min(0.10, tInScene * 0.01);
        else if (motion === 'zoom_out') extraScale = 1.10 - Math.min(0.10, tInScene * 0.01);
        else if (motion === 'pan_left') { extraScale = 1.08; dx = -Math.min(W * 0.035, tInScene * 5); }
        else if (motion === 'pan_right') { extraScale = 1.08; dx = Math.min(W * 0.035, tInScene * 5); }

        const dw = wSrc * scaleBase * extraScale;
        const dh = hSrc * scaleBase * extraScale;
        ctx.drawImage(elMedia, (W - dw) / 2 + dx, (H - dh) / 2, dw, dh);
    }

    function drawSubtitleOverlay(cue) {
        if (!cue || !state.studio.subtitles || !String(cue.text || '').trim()) return;
        const W = el.canvas.width;
        const H = el.canvas.height;
        const ch = getCharMap()[cue.charId] || { name: 'Tokoh', color: '#38bdf8' };

        const fontSize = Math.max(16, Math.round(H * 0.038));
        const nameSize = Math.max(13, Math.round(fontSize * 0.72));
        ctx.save();
        ctx.font = '700 ' + fontSize + 'px "Plus Jakarta Sans", system-ui, sans-serif';
        const lines = wrapCanvasLines(cue.text, W * 0.80);
        const lineH = Math.round(fontSize * 1.28);
        const padX = Math.round(fontSize * 0.75);
        const padY = Math.round(fontSize * 0.45);
        const maxLineW = Math.max(140, ...lines.map((l) => ctx.measureText(l).width));

        const speakerLabel = ch.name + (cue.mood && cue.mood !== 'Normal' ? ' (' + cue.mood + ')' : '');
        ctx.font = '800 ' + nameSize + 'px "Plus Jakarta Sans", system-ui, sans-serif';
        const speakerW = ctx.measureText(speakerLabel).width;

        const boxW = Math.min(W * 0.90, Math.max(maxLineW, speakerW + 20) + padX * 2);
        const boxH = lines.length * lineH + nameSize * 1.4 + padY * 2;
        const boxX = (W - boxW) / 2;
        const boxY = H * 0.92 - boxH;

        ctx.fillStyle = 'rgba(2, 6, 23, 0.76)';
        ctx.beginPath();
        if (typeof ctx.roundRect === 'function') ctx.roundRect(boxX, boxY, boxW, boxH, 14);
        else ctx.rect(boxX, boxY, boxW, boxH);
        ctx.fill();

        ctx.lineWidth = Math.max(2, Math.round(W / 640));
        ctx.strokeStyle = ch.color || '#38bdf8';
        ctx.stroke();

        ctx.textAlign = 'center';
        ctx.textBaseline = 'top';
        ctx.fillStyle = ch.color || '#38bdf8';
        ctx.font = '800 ' + nameSize + 'px "Plus Jakarta Sans", system-ui, sans-serif';
        ctx.fillText(speakerLabel.toUpperCase(), W / 2, boxY + padY);

        ctx.fillStyle = '#ffffff';
        ctx.font = '700 ' + fontSize + 'px "Plus Jakarta Sans", system-ui, sans-serif';
        lines.forEach((ln, idx) => {
            ctx.fillText(ln, W / 2, boxY + padY + nameSize * 1.42 + idx * lineH);
        });
        ctx.restore();
    }

    function getActiveSegmentAt(t) {
        const segs = state.timeline.segments;
        for (let i = 0; i < segs.length; i++) {
            if (t >= segs[i].start && t <= segs[i].end) return segs[i];
        }
        return segs[segs.length - 1] || null;
    }

    function drawSceneAtTime(t) {
        if (!ctx || !el.canvas) return;
        syncCanvasResolution();
        const W = el.canvas.width;
        const H = el.canvas.height;
        ctx.fillStyle = '#040711';
        ctx.fillRect(0, 0, W, H);

        const seg = getActiveSegmentAt(t);
        if (!seg) return;

        if (seg.kind === 'intro') {
            drawIntroCard(t - seg.start, seg.end - seg.start);
            return;
        }
        if (seg.kind === 'credits') {
            drawCreditsCard(t - seg.start, seg.end - seg.start);
            return;
        }

        const sc = seg.scene;
        const tIn = Math.max(0, t - seg.start);
        const media = mediaStore.get(sc.id);

        if (sc.bgType === 'video' && media && media.videoEl && media.videoEl.readyState >= 2) {
            drawMediaCoverContain(media.videoEl, media.videoEl.videoWidth || W, media.videoEl.videoHeight || H, sc.fit, 'static', tIn);
        } else if (sc.bgType === 'image' && media && media.imgEl && media.imgEl.complete && media.imgEl.naturalWidth > 0) {
            drawMediaCoverContain(media.imgEl, media.imgEl.naturalWidth, media.imgEl.naturalHeight, sc.fit, sc.motion, tIn);
        } else {
            TPL.drawBackdrop(ctx, W, H, sc.backdropPreset, tIn, sc.motion);
        }

        // Fade-black / smooth entry transition vignette on scene edges
        if (sc.transition === 'fade_black' && tIn < 0.55) {
            ctx.fillStyle = 'rgba(0,0,0,' + (1 - tIn / 0.55).toFixed(3) + ')';
            ctx.fillRect(0, 0, W, H);
        }

        // Banner judul adegan di awal adegan
        if (state.studio.sceneCards && tIn < 2.8) {
            const cardAlpha = tIn < 0.4 ? (tIn / 0.4) : (tIn > 2.2 ? (2.8 - tIn) / 0.6 : 1);
            ctx.save();
            ctx.globalAlpha = clamp(cardAlpha, 0, 1);
            const bW = Math.min(W * 0.82, 580);
            const bH = Math.max(54, Math.round(H * 0.11));
            const bX = (W - bW) / 2;
            const bY = H * 0.06;
            ctx.fillStyle = 'rgba(2, 6, 23, 0.72)';
            ctx.beginPath();
            if (typeof ctx.roundRect === 'function') ctx.roundRect(bX, bY, bW, bH, 12);
            else ctx.rect(bX, bY, bW, bH);
            ctx.fill();

            ctx.textAlign = 'center';
            const f1 = Math.max(14, Math.round(H * 0.032));
            const f2 = Math.max(12, Math.round(H * 0.024));
            ctx.fillStyle = '#38bdf8';
            ctx.font = '800 ' + f1 + 'px "Plus Jakarta Sans", system-ui, sans-serif';
            ctx.fillText('ADEGAN ' + (seg.index + 1) + ': ' + (sc.title || ''), W / 2, bY + bH * 0.42);
            if (sc.setting) {
                ctx.fillStyle = '#e2e8f0';
                ctx.font = '600 ' + f2 + 'px "Plus Jakarta Sans", system-ui, sans-serif';
                ctx.fillText(sc.setting, W / 2, bY + bH * 0.76);
            }
            ctx.restore();
        }

        const activeCue = state.timeline.cues.find((c) => t >= c.start && t <= c.end);
        drawSubtitleOverlay(activeCue);
    }

    function pauseAllSceneVideos() {
        mediaStore.forEach((m) => {
            if (m && m.videoEl && !m.videoEl.paused) {
                try { m.videoEl.pause(); } catch (e) {}
            }
        });
    }

    function syncActiveSceneVideoAndMood(t, seg) {
        if (!seg || seg.kind !== 'scene') {
            pauseAllSceneVideos();
            if (audio.moodPlayer) audio.moodPlayer.setMood('none');
            return;
        }
        const sc = seg.scene;
        if (audio.moodPlayer) audio.moodPlayer.setMood(sc.audioMood || 'none');

        mediaStore.forEach((m, sid) => {
            if (!m || m.kind !== 'video' || !m.videoEl) return;
            if (sid !== sc.id) {
                if (!m.videoEl.paused) try { m.videoEl.pause(); } catch (e) {}
                return;
            }
            const trimStart = Number(sc.trimStart) || 0;
            const target = trimStart + ((t - seg.start) % Math.max(1, (m.duration || 10) - trimStart));
            if (!m.videoEl.seeking && Math.abs(m.videoEl.currentTime - target) > 0.55) {
                try { m.videoEl.currentTime = target; } catch (e) {}
            }
            if (m.videoEl.paused) {
                m.videoEl.muted = true; // Audio video ditangani Web Audio buffer agar sinkron ke speaker & ekspor
                m.videoEl.play().catch(() => {});
            }
        });
    }

    function stopStudioLoop() {
        if (state.studio.rafId) {
            cancelAnimationFrame(state.studio.rafId);
            state.studio.rafId = null;
        }
        if (state.studio.timerId) {
            clearTimeout(state.studio.timerId);
            state.studio.timerId = null;
        }
    }

    function stopStudioPlayback(resetToZero) {
        state.studio.isPlaying = false;
        stopStudioLoop();
        pauseAllSceneVideos();
        stopAllScheduledAudio();
        if (resetToZero) {
            state.studio.playTime = 0;
            drawSceneAtTime(0);
        }
        updatePlayerUi();
    }

    function updatePlayerUi() {
        const dur = state.timeline.totalDuration;
        if (el.btnPlay) {
            el.btnPlay.textContent = state.studio.isPlaying ? '❚❚ Jeda' : '▶ Putar Drama';
            el.btnPlay.disabled = dur <= 0 || state.studio.isExporting;
        }
        if (el.btnRestart) el.btnRestart.disabled = dur <= 0 || state.studio.isExporting;
        if (el.scrubber) {
            el.scrubber.disabled = dur <= 0 || state.studio.isExporting;
            el.scrubber.value = dur > 0 ? String(Math.round((state.studio.playTime / dur) * 1000)) : '0';
        }
        if (el.timecode) el.timecode.textContent = formatTime(state.studio.playTime) + ' / ' + formatTime(dur);
    }

    function runStudioTick() {
        if ((!state.studio.isPlaying && !state.studio.isExporting) || state.studio.cancelExport) return;

        if (audio.ctx && audio.ctx.state === 'running' && audio.clockBaseCtxTime !== null) {
            state.studio.playTime = Math.max(
                state.studio.playTime,
                audio.clockBasePlayTime + Math.max(0, audio.ctx.currentTime - audio.clockBaseCtxTime)
            );
        } else {
            state.studio.playTime += 0.033;
        }

        if (state.studio.playTime >= state.timeline.totalDuration) {
            state.studio.playTime = state.timeline.totalDuration;
            drawSceneAtTime(state.studio.playTime);
            updatePlayerUi();
            stopAllScheduledAudio();
            pauseAllSceneVideos();
            if (state.studio.isExporting) {
                finishVideoRender();
            } else {
                stopStudioPlayback(true);
            }
            return;
        }

        const seg = getActiveSegmentAt(state.studio.playTime);
        syncActiveSceneVideoAndMood(state.studio.playTime, seg);
        drawSceneAtTime(state.studio.playTime);
        updatePlayerUi();

        if (state.studio.isExporting) {
            const pct = state.timeline.totalDuration > 0
                ? Math.min(99, Math.round((state.studio.playTime / state.timeline.totalDuration) * 100))
                : 0;
            if (el.progressPct) el.progressPct.textContent = pct + '%';
            if (el.progressFill) el.progressFill.style.width = pct + '%';
            if (el.progressSub) el.progressSub.textContent = 'Waktu: ' + formatTime(state.studio.playTime) + ' / ' + formatTime(state.timeline.totalDuration);
        }

        if (state.studio.isExporting) {
            state.studio.timerId = setTimeout(runStudioTick, 33);
        } else {
            state.studio.rafId = requestAnimationFrame(runStudioTick);
        }
    }

    async function startStudioPlayback() {
        if (state.timeline.totalDuration <= 0 || state.studio.isExporting) return;
        ensureAudioGraph();
        if (state.studio.playTime >= state.timeline.totalDuration - 0.1) {
            state.studio.playTime = 0;
        }
        state.studio.isPlaying = true;
        updatePlayerUi();
        await ensureAudioGraphReady();
        if (!state.studio.isPlaying || state.studio.isExporting) return;
        updateAudioRouting();
        scheduleDramaAudio(state.studio.playTime);
        runStudioTick();
    }

    function pickVideoMime() {
        if (typeof MediaRecorder !== 'function') return null;
        const cands = [
            { mime: 'video/mp4;codecs=avc1.42E01E,mp4a.40.2', ext: 'mp4' },
            { mime: 'video/mp4', ext: 'mp4' },
            { mime: 'video/webm;codecs=vp9,opus', ext: 'webm' },
            { mime: 'video/webm;codecs=vp8,opus', ext: 'webm' },
            { mime: 'video/webm', ext: 'webm' }
        ];
        for (let i = 0; i < cands.length; i++) {
            if (!MediaRecorder.isTypeSupported || MediaRecorder.isTypeSupported(cands[i].mime)) {
                return cands[i];
            }
        }
        return { mime: '', ext: 'webm' };
    }

    function finishVideoRender() {
        if (state.studio.recorder && state.studio.recorder.state !== 'inactive') {
            try { state.studio.recorder.stop(); } catch (e) {}
        }
    }

    async function startVideoRender() {
        if (state.timeline.totalDuration <= 0 || state.studio.isExporting) return;
        if (!el.canvas || typeof el.canvas.captureStream !== 'function' || typeof MediaRecorder !== 'function') {
            toast('Browser ini belum mendukung perekaman video.', 'error');
            return;
        }
        const chosen = pickVideoMime();
        stopStudioPlayback(false);
        ensureAudioGraph();
        syncCanvasResolution();

        state.studio.isExporting = true;
        state.studio.cancelExport = false;
        state.studio.playTime = 0;
        if (el.resultBox) el.resultBox.hidden = true;
        if (el.progressBox) el.progressBox.hidden = false;
        if (el.btnRenderVideo) el.btnRenderVideo.disabled = true;
        if (el.btnCancelRender) el.btnCancelRender.hidden = false;
        if (el.progressLabel) el.progressLabel.textContent = 'Merender drama menjadi file video...';
        if (el.progressFill) el.progressFill.style.width = '0%';
        if (el.progressPct) el.progressPct.textContent = '0%';
        updatePlayerUi();

        await ensureAudioGraphReady();
        if (state.studio.cancelExport) {
            state.studio.isExporting = false;
            updateAudioRouting();
            if (el.progressBox) el.progressBox.hidden = true;
            if (el.btnRenderVideo) el.btnRenderVideo.disabled = false;
            if (el.btnCancelRender) el.btnCancelRender.hidden = true;
            updatePlayerUi();
            return;
        }
        updateAudioRouting();
        drawSceneAtTime(0);

        const cStream = el.canvas.captureStream(30);
        const tracks = [...cStream.getVideoTracks()];
        if (audio.mediaDest && audio.mediaDest.stream) {
            audio.mediaDest.stream.getAudioTracks().forEach((tr) => tracks.push(tr));
        }
        const stream = new MediaStream(tracks);
        const opts = { videoBitsPerSecond: state.studio.res >= 1080 ? 4500000 : 2800000, audioBitsPerSecond: 128000 };
        if (chosen && chosen.mime) opts.mimeType = chosen.mime;

        const chunks = [];
        let rec;
        try {
            rec = new MediaRecorder(stream, opts);
        } catch (e) {
            rec = new MediaRecorder(stream);
        }
        state.studio.recorder = rec;

        rec.ondataavailable = (ev) => {
            if (ev.data && ev.data.size > 0) chunks.push(ev.data);
        };
        rec.onstop = () => {
            stopStudioLoop();
            pauseAllSceneVideos();
            stopAllScheduledAudio();
            state.studio.isExporting = false;
            updateAudioRouting();
            if (el.progressBox) el.progressBox.hidden = true;
            if (el.btnRenderVideo) el.btnRenderVideo.disabled = false;
            if (el.btnCancelRender) el.btnCancelRender.hidden = true;
            updatePlayerUi();

            if (state.studio.cancelExport) {
                state.studio.cancelExport = false;
                toast('Render video drama dibatalkan.', 'info');
                return;
            }

            const mimeOut = rec.mimeType || (chosen && chosen.mime) || 'video/webm';
            const ext = mimeOut.indexOf('mp4') !== -1 ? 'mp4' : 'webm';
            const blob = new Blob(chunks, { type: mimeOut });
            if (state.studio.exportUrl) { try { URL.revokeObjectURL(state.studio.exportUrl); } catch (e) {} }
            state.studio.exportBlob = blob;
            state.studio.exportUrl = URL.createObjectURL(blob);
            state.studio.exportMime = mimeOut;
            const base = (el.outFileName ? el.outFileName.value : 'Drama_SICIBU').trim().replace(/[^a-zA-Z0-9_\-\s]/g, '').replace(/\s+/g, '_') || 'Drama_SICIBU';
            state.studio.exportFileName = base + '.' + ext;

            if (el.resultVideo) el.resultVideo.src = state.studio.exportUrl;
            if (el.btnDownloadVideo) {
                el.btnDownloadVideo.href = state.studio.exportUrl;
                el.btnDownloadVideo.download = state.studio.exportFileName;
            }
            if (el.resultBox) el.resultBox.hidden = false;
            toast('Video drama siap disimpan!', 'success');
        };

        rec.start(400);
        scheduleDramaAudio(0);
        runStudioTick();
    }

    /* ==================== SERVER API DATABASE & PEMERAN SEKOLAH ==================== */
    async function refreshProjectListFromServer() {
        if (!el.projectSelect) return;
        try {
            const resp = await fetch('/absensi_sd/modules/studio_drama/api.php?action=list');
            const json = await resp.json();
            if (!resp.ok || !json || !json.ok) return;
            const list = json.projects || [];
            const opts = ['<option value="">-- Draf Aktif Saat Ini --</option>'];
            list.forEach((p) => {
                opts.push('<option value="' + p.id + '">🎭 ' + esc(p.judul) + ' (' + p.total_adegan + ' adegan)</option>');
            });
            el.projectSelect.innerHTML = opts.join('');
            if (state.dbId > 0) el.projectSelect.value = String(state.dbId);
        } catch (e) {}
    }

    async function saveProjectToServer() {
        if (!state.project) return;
        if (el.btnSaveProject) el.btnSaveProject.disabled = true;
        if (el.saveStatus) el.saveStatus.textContent = 'Menyimpan ke server...';

        try {
            const fd = new FormData();
            fd.append('action', 'save');
            fd.append('csrf_token', csrfToken);
            fd.append('id', String(state.dbId || 0));
            fd.append('estimasi_detik', String(Math.round(state.timeline.totalDuration || 0)));
            fd.append('data_json', JSON.stringify(state.project));

            const resp = await fetch('/absensi_sd/modules/studio_drama/api.php', { method: 'POST', body: fd });
            const json = await resp.json();
            if (!resp.ok || !json || !json.ok) {
                throw new Error((json && json.error) ? json.error : 'Gagal menyimpan proyek.');
            }
            state.dbId = Number(json.id) || state.dbId;
            saveDraftLocal();
            await refreshProjectListFromServer();
            if (el.btnDeleteProject) el.btnDeleteProject.hidden = !(state.dbId > 0);
            if (el.saveStatus) el.saveStatus.textContent = '✓ Tersimpan di server SICIBU';
            toast('Proyek drama berhasil disimpan ke server!', 'success');
        } catch (err) {
            if (el.saveStatus) el.saveStatus.textContent = 'Tersimpan lokal di browser';
            toast((err && err.message) || 'Gagal menyimpan ke server.', 'error');
        } finally {
            if (el.btnSaveProject) el.btnSaveProject.disabled = false;
        }
    }

    async function openCastModal() {
        if (!el.castModal) return;
        el.castModal.hidden = false;
        if (!state.castCache) {
            try {
                const resp = await fetch('/absensi_sd/modules/studio_drama/api.php?action=cast_people');
                const json = await resp.json();
                state.castCache = (json && json.ok) ? json : { students: [], teachers: [] };
            } catch (e) {
                state.castCache = { students: [], teachers: [] };
            }
        }
        renderCastPickerList();
    }

    function renderCastPickerList() {
        if (!el.castPickerList || !state.castCache) return;
        const q = (el.castSearch ? el.castSearch.value : '').trim().toLowerCase();
        const items = [];
        (state.castCache.teachers || []).forEach((name) => {
            if (!q || name.toLowerCase().includes(q) || 'guru'.includes(q)) {
                items.push({ name, sub: 'Guru' });
            }
        });
        (state.castCache.students || []).forEach((st) => {
            const label = st.nama + ' ' + st.kelas;
            if (!q || label.toLowerCase().includes(q)) {
                items.push({ name: st.nama, sub: st.kelas ? ('Siswa ' + st.kelas) : 'Siswa' });
            }
        });

        if (!items.length) {
            el.castPickerList.innerHTML = '<div class="sd-muted">Tidak ditemukan nama siswa/guru yang cocok.</div>';
            return;
        }

        el.castPickerList.innerHTML = items.slice(0, 80).map((it, i) => (
            '<div class="sd-cast-row">'
            + '<div><strong>' + esc(it.name) + '</strong> <small class="sd-muted">(' + esc(it.sub) + ')</small></div>'
            + '<button type="button" class="sd-btn primary sm" data-pick-idx="' + i + '">+ Jadikan Tokoh</button>'
            + '</div>'
        )).join('');

        el.castPickerList.querySelectorAll('[data-pick-idx]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const it = items[Number(btn.getAttribute('data-pick-idx'))];
                if (!it) return;
                addCharacterWithName(it.name, it.sub);
                toast(it.name + ' ditambahkan ke daftar tokoh!', 'success');
            });
        });
    }

    /* ==================== EVENT LISTENERS ==================== */
    function switchTab(tabName) {
        state.activeTab = tabName;
        document.querySelectorAll('.sd-tab').forEach((t) => {
            t.classList.toggle('active', t.getAttribute('data-sd-tab') === tabName);
        });
        document.querySelectorAll('.sd-panel').forEach((p) => {
            p.hidden = p.getAttribute('data-sd-panel') !== tabName;
        });
        if (tabName === 'studio') {
            drawSceneAtTime(state.studio.playTime);
        } else {
            stopStudioPlayback(false);
        }
        if (tabName === 'rehearsal') {
            renderRehearsalViews();
        }
    }

    document.querySelectorAll('.sd-tab').forEach((tab) => {
        tab.addEventListener('click', () => switchTab(tab.getAttribute('data-sd-tab')));
    });
    document.querySelectorAll('[data-sd-next]').forEach((btn) => {
        btn.addEventListener('click', () => switchTab(btn.getAttribute('data-sd-next')));
    });

    el.btnGuide?.addEventListener('click', () => {
        if (!el.guideBox) return;
        const open = el.guideBox.hidden;
        el.guideBox.hidden = !open;
        el.btnGuide.setAttribute('aria-expanded', open ? 'true' : 'false');
    });

    // Identitas drama
    el.title?.addEventListener('input', () => {
        state.project.title = el.title.value;
        onProjectEdited(true);
    });
    el.genre?.addEventListener('change', () => {
        state.project.genre = el.genre.value;
        onProjectEdited(true);
    });
    el.author?.addEventListener('input', () => {
        state.project.author = el.author.value;
        onProjectEdited(true);
    });
    el.synopsis?.addEventListener('input', () => {
        state.project.synopsis = el.synopsis.value;
        onProjectEdited(false);
    });

    el.btnAddChar?.addEventListener('click', () => addCharacterWithName('', 'Pemeran'));
    el.btnPickPeople?.addEventListener('click', openCastModal);
    el.btnCloseCastModal?.addEventListener('click', () => { if (el.castModal) el.castModal.hidden = true; });
    el.castSearch?.addEventListener('input', renderCastPickerList);

    // Adegan CRUD
    el.btnAddScene?.addEventListener('click', () => {
        const chars = state.project.characters || [];
        const newSc = {
            id: TPL.uid('sc'),
            title: 'Adegan ' + (state.project.scenes.length + 1),
            setting: 'Sekolah • Siang Hari',
            bgType: 'backdrop',
            backdropPreset: 'kelas_pagi',
            motion: 'zoom_in',
            audioMood: 'ceria',
            transition: 'fade_black',
            note: '',
            minDuration: 5,
            fit: 'cover',
            trimStart: 0,
            volume: 85,
            lines: [
                { id: TPL.uid('ln'), charId: (chars[0] && chars[0].id) || '', mood: 'Normal', duration: 3.5, text: 'Tulis dialog baru di sini...' }
            ]
        };
        state.project.scenes.push(newSc);
        state.selectedSceneId = newSc.id;
        refreshAllViews(true);
    });

    el.btnDupScene?.addEventListener('click', () => {
        const sc = getSelectedScene();
        if (!sc) return;
        const idx = state.project.scenes.indexOf(sc);
        const clone = JSON.parse(JSON.stringify(sc));
        clone.id = TPL.uid('sc');
        clone.title = (clone.title || 'Adegan') + ' (Salinan)';
        clone.lines = (clone.lines || []).map((ln) => ({ ...ln, id: TPL.uid('ln') }));
        state.project.scenes.splice(idx + 1, 0, clone);
        state.selectedSceneId = clone.id;
        refreshAllViews(true);
    });

    el.btnDelScene?.addEventListener('click', () => {
        if (state.project.scenes.length <= 1) return;
        const sc = getSelectedScene();
        if (!sc) return;
        const idx = state.project.scenes.indexOf(sc);
        const m = mediaStore.get(sc.id);
        if (m && m.url) { try { URL.revokeObjectURL(m.url); } catch (e) {} }
        if (m && m.videoEl) m.videoEl.remove();
        mediaStore.delete(sc.id);
        state.project.scenes.splice(idx, 1);
        const next = state.project.scenes[Math.min(idx, state.project.scenes.length - 1)];
        state.selectedSceneId = next ? next.id : null;
        refreshAllViews(true);
    });

    el.btnPrevSceneAudio?.addEventListener('click', async () => {
        const sc = getSelectedScene();
        if (!sc) return;
        await ensureAudioGraphReady();
        if (!audio.moodPlayer) return;
        if (sc.audioMood === 'none') {
            toast('Pilih salah satu musik suasana terlebih dahulu.', 'info');
            return;
        }
        audio.speakerGain.gain.setValueAtTime(1, audio.ctx.currentTime);
        audio.moodPlayer.setVolume(state.studio.bgmVolume);
        audio.moodPlayer.setMood(sc.audioMood);
        toast('Memutar contoh backsound "' + sc.audioMood + '" selama 4 detik...', 'info');
        setTimeout(() => {
            if (!state.studio.isPlaying && !state.studio.isExporting && audio.moodPlayer) {
                audio.moodPlayer.stop();
            }
        }, 4000);
    });

    // Bind input adegan aktif
    const bindSceneProp = (node, prop, evt, isRefreshSceneList) => {
        node?.addEventListener(evt || 'input', () => {
            const sc = getSelectedScene();
            if (!sc) return;
            sc[prop] = node.type === 'number' || node.type === 'range' ? Number(node.value) : node.value;
            if (isRefreshSceneList) renderSceneList();
            onProjectEdited(true);
        });
    };
    bindSceneProp(el.sceneTitle, 'title', 'input', true);
    bindSceneProp(el.sceneSetting, 'setting', 'input', false);
    bindSceneProp(el.sceneNote, 'note', 'input', false);
    bindSceneProp(el.sceneBackdropPreset, 'backdropPreset', 'change', false);
    bindSceneProp(el.sceneMotion, 'motion', 'change', false);
    bindSceneProp(el.sceneAudioMood, 'audioMood', 'change', false);
    bindSceneProp(el.sceneTransition, 'transition', 'change', false);
    bindSceneProp(el.sceneFit, 'fit', 'change', false);
    bindSceneProp(el.sceneTrimStart, 'trimStart', 'change', false);
    bindSceneProp(el.sceneMinDur, 'minDuration', 'change', true);

    el.sceneVol?.addEventListener('input', () => {
        const sc = getSelectedScene();
        if (!sc) return;
        sc.volume = Number(el.sceneVol.value);
        if (el.sceneVolVal) el.sceneVolVal.textContent = Math.round(sc.volume) + '%';
        onProjectEdited(false);
    });

    el.sceneBgType?.addEventListener('change', () => {
        const sc = getSelectedScene();
        if (!sc) return;
        sc.bgType = el.sceneBgType.value;
        renderSceneList();
        renderActiveSceneEditor();
        onProjectEdited(true);
    });

    el.btnPickSceneMedia?.addEventListener('click', () => el.inputSceneMedia?.click());
    el.inputSceneMedia?.addEventListener('change', async (ev) => {
        const file = ev.target.files && ev.target.files[0];
        ev.target.value = '';
        const sc = getSelectedScene();
        if (!file || !sc) return;

        const isVideo = file.type.startsWith('video/') || /\.(mp4|webm|mov|mkv|m4v)$/i.test(file.name);
        const isImg = file.type.startsWith('image/');
        if (!isVideo && !isImg) {
            toast('Pilih file video atau gambar (MP4, WebM, JPG, PNG).', 'error');
            return;
        }

        const old = mediaStore.get(sc.id);
        if (old && old.url) { try { URL.revokeObjectURL(old.url); } catch (e) {} }
        if (old && old.videoEl) old.videoEl.remove();

        const url = URL.createObjectURL(file);
        sc.mediaName = file.name;

        if (isVideo) {
            sc.bgType = 'video';
            const v = document.createElement('video');
            v.playsInline = true;
            v.setAttribute('playsinline', '');
            v.preload = 'auto';
            v.muted = true;
            v.style.cssText = 'width:4px;height:4px;display:block;';
            v.src = url;
            ensureVideoHost()?.appendChild(v);

            const entry = { kind: 'video', url, name: file.name, duration: 0, videoEl: v, imgEl: null, audioBuffer: null };
            mediaStore.set(sc.id, entry);

            v.addEventListener('loadedmetadata', () => {
                entry.duration = Number.isFinite(v.duration) ? v.duration : 0;
                if (entry.duration > 1) {
                    sc.minDuration = Math.max(Number(sc.minDuration) || 4, Math.min(30, Math.round(entry.duration * 10) / 10));
                }
                refreshAllViews(true);
            }, { once: true });

            decodeBlobAudio(file).then((ab) => { entry.audioBuffer = ab; });
        } else {
            sc.bgType = 'image';
            const img = new Image();
            img.src = url;
            const entry = { kind: 'image', url, name: file.name, duration: 0, videoEl: null, imgEl: img, audioBuffer: null };
            mediaStore.set(sc.id, entry);
            img.onload = () => refreshAllViews(true);
        }
        refreshAllViews(true);
    });

    el.btnClearSceneMedia?.addEventListener('click', () => {
        const sc = getSelectedScene();
        if (!sc) return;
        const m = mediaStore.get(sc.id);
        if (m && m.url) { try { URL.revokeObjectURL(m.url); } catch (e) {} }
        if (m && m.videoEl) m.videoEl.remove();
        mediaStore.delete(sc.id);
        sc.mediaName = '';
        sc.bgType = 'backdrop';
        refreshAllViews(true);
    });

    function addLineToScene(charIdOverride) {
        const sc = getSelectedScene();
        if (!sc) return;
        const chars = state.project.characters || [];
        let targetId = charIdOverride || (chars[1] ? chars[1].id : (chars[0] && chars[0].id));
        if (!targetId && chars[0]) targetId = chars[0].id;
        sc.lines.push({
            id: TPL.uid('ln'),
            charId: targetId,
            mood: 'Normal',
            duration: 3.5,
            text: ''
        });
        refreshAllViews(true);
    }

    el.btnAddLine?.addEventListener('click', () => addLineToScene(null));
    el.btnAddNarration?.addEventListener('click', () => {
        const nar = (state.project.characters || []).find((c) => /narator|dalang|pendongeng/i.test(c.name || c.role)) || state.project.characters[0];
        addLineToScene(nar ? nar.id : null);
    });

    // Tab 3 Prompter & Print
    el.btnPrompterStart?.addEventListener('click', () => {
        state.prompter.flatLines = buildFlatPrompterLines();
        if (!state.prompter.flatLines.length) {
            toast('Tambahkan minimal 1 dialog dahulu.', 'info');
            return;
        }
        state.prompter.running = true;
        if (el.btnPrompterStart) el.btnPrompterStart.disabled = true;
        if (el.btnPrompterStop) el.btnPrompterStop.disabled = false;
        stepPrompter(0);
    });
    el.btnPrompterStop?.addEventListener('click', stopPrompter);
    el.prompterRole?.addEventListener('change', () => renderPrompterList(state.prompter.running ? state.prompter.index : -1));
    el.prompterSize?.addEventListener('change', () => renderPrompterList(state.prompter.running ? state.prompter.index : -1));

    el.btnPrintScript?.addEventListener('click', () => window.print());
    el.btnDownloadTxt?.addEventListener('click', () => {
        const txt = TPL.buildPlainScriptTxt(state.project);
        const blob = new Blob([txt], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = (el.outFileName ? el.outFileName.value : 'Naskah_Drama') + '.txt';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    // Tab 4 Player & Renderer
    el.aspect?.addEventListener('change', () => {
        state.studio.aspect = el.aspect.value;
        drawSceneAtTime(state.studio.playTime);
    });
    el.res?.addEventListener('change', () => {
        state.studio.res = Number(el.res.value) || 720;
        drawSceneAtTime(state.studio.playTime);
    });
    el.chkIntro?.addEventListener('change', () => {
        state.studio.intro = el.chkIntro.checked;
        onProjectEdited(true);
    });
    el.chkSceneCards?.addEventListener('change', () => {
        state.studio.sceneCards = el.chkSceneCards.checked;
        onProjectEdited(true);
    });
    el.chkSubtitles?.addEventListener('change', () => {
        state.studio.subtitles = el.chkSubtitles.checked;
        drawSceneAtTime(state.studio.playTime);
    });
    el.chkCredits?.addEventListener('change', () => {
        state.studio.credits = el.chkCredits.checked;
        onProjectEdited(true);
    });
    el.bgmVol?.addEventListener('input', () => {
        state.studio.bgmVolume = clamp(Number(el.bgmVol.value) / 100, 0, 1);
        if (el.bgmVolVal) el.bgmVolVal.textContent = el.bgmVol.value + '%';
        updateAudioRouting();
    });

    el.btnPlay?.addEventListener('click', () => {
        if (state.studio.isPlaying) stopStudioPlayback(false);
        else startStudioPlayback();
    });
    el.btnRestart?.addEventListener('click', () => stopStudioPlayback(true));
    el.btnMute?.addEventListener('click', () => {
        state.studio.muted = !state.studio.muted;
        if (el.btnMute) el.btnMute.textContent = state.studio.muted ? '🔇' : '🔊';
        updateAudioRouting();
    });
    el.scrubber?.addEventListener('input', () => {
        if (state.studio.isExporting || state.timeline.totalDuration <= 0) return;
        if (state.studio.isPlaying) stopStudioPlayback(false);
        state.studio.playTime = (Number(el.scrubber.value) / 1000) * state.timeline.totalDuration;
        updatePlayerUi();
        drawSceneAtTime(state.studio.playTime);
    });

    el.btnRenderVideo?.addEventListener('click', startVideoRender);
    el.btnCancelRender?.addEventListener('click', () => {
        state.studio.cancelExport = true;
        finishVideoRender();
    });
    el.btnDownloadSrt?.addEventListener('click', () => {
        const srt = TPL.buildSrtFromCues(state.timeline.cues, getCharMap());
        const blob = new Blob([srt], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = (el.outFileName ? el.outFileName.value : 'Drama_SICIBU') + '.srt';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    el.btnShareVideo?.addEventListener('click', async () => {
        if (!state.studio.exportBlob) return;
        const file = new File([state.studio.exportBlob], state.studio.exportFileName, { type: state.studio.exportMime });
        if (navigator.share && typeof navigator.canShare === 'function' && navigator.canShare({ files: [file] })) {
            try { await navigator.share({ title: state.project.title || 'Drama SICIBU', files: [file] }); return; } catch (e) {}
        }
        toast('Gunakan tombol "Simpan Video" lalu kirim lewat WhatsApp / Galeri.', 'info');
    });

    // Project CRUD toolbar
    el.btnNewProject?.addEventListener('click', () => {
        if (!confirm('Buat proyek drama baru dari template kosong?')) return;
        stopStudioPlayback(false);
        stopPrompter();
        state.dbId = 0;
        if (el.projectSelect) el.projectSelect.value = '';
        clearRuntimeMedia();
        state.project = normalizeProject(TPL.TEMPLATES[TPL.TEMPLATES.length - 1].build(schoolName));
        refreshAllViews(false);
        toast('Proyek baru siap dibuat!', 'success');
    });

    el.btnSaveProject?.addEventListener('click', saveProjectToServer);

    el.projectSelect?.addEventListener('change', async () => {
        const id = Number(el.projectSelect.value || 0);
        if (!id) return;
        try {
            const resp = await fetch('/absensi_sd/modules/studio_drama/api.php?action=load&id=' + id);
            const json = await resp.json();
            if (!resp.ok || !json || !json.ok || !json.project) {
                throw new Error((json && json.error) || 'Gagal membuka proyek.');
            }
            stopStudioPlayback(false);
            stopPrompter();
            clearRuntimeMedia();
            state.dbId = id;
            state.project = normalizeProject(json.project);
            refreshAllViews(false);
            if (el.saveStatus) el.saveStatus.textContent = '✓ Proyek dimuat dari server';
            toast('Proyek "' + state.project.title + '" dimuat.', 'success');
        } catch (err) {
            toast((err && err.message) || 'Gagal memuat proyek.', 'error');
        }
    });

    el.btnDeleteProject?.addEventListener('click', async () => {
        if (!state.dbId || !confirm('Hapus proyek drama ini dari database server?')) return;
        try {
            const fd = new FormData();
            fd.append('action', 'delete');
            fd.append('csrf_token', csrfToken);
            fd.append('id', String(state.dbId));
            const resp = await fetch('/absensi_sd/modules/studio_drama/api.php', { method: 'POST', body: fd });
            const json = await resp.json();
            if (!resp.ok || !json || !json.ok) throw new Error('Gagal menghapus');
            state.dbId = 0;
            if (el.projectSelect) el.projectSelect.value = '';
            await refreshProjectListFromServer();
            refreshAllViews(true);
            toast('Proyek dihapus dari server.', 'success');
        } catch (err) {
            toast('Gagal menghapus proyek dari server.', 'error');
        }
    });

    el.btnExportJson?.addEventListener('click', () => {
        const blob = new Blob([JSON.stringify(state.project, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = (el.outFileName ? el.outFileName.value : 'Proyek_Drama') + '.json';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    el.btnImportJson?.addEventListener('click', () => el.inputJson?.click());
    el.inputJson?.addEventListener('change', async (ev) => {
        const f = ev.target.files && ev.target.files[0];
        ev.target.value = '';
        if (!f) return;
        try {
            const raw = JSON.parse(await f.text());
            stopStudioPlayback(false);
            clearRuntimeMedia();
            state.dbId = 0;
            if (el.projectSelect) el.projectSelect.value = '';
            state.project = normalizeProject(raw);
            refreshAllViews(false);
            toast('File proyek drama berhasil diimpor!', 'success');
        } catch (e) {
            toast('File JSON proyek tidak valid.', 'error');
        }
    });

    window.addEventListener('beforeunload', () => {
        stopStudioPlayback(false);
        stopPrompter();
        clearRuntimeMedia();
    });

    // Inisialisasi awal
    renderTemplates();
    let initialLoaded = false;
    try {
        const savedRaw = localStorage.getItem(DRAFT_KEY);
        if (savedRaw) {
            const parsed = JSON.parse(savedRaw);
            if (parsed && parsed.project) {
                state.dbId = Number(parsed.dbId) || 0;
                state.project = normalizeProject(parsed.project);
                initialLoaded = true;
            }
        }
    } catch (e) {}

    if (!initialLoaded) {
        state.project = normalizeProject(TPL.TEMPLATES[0].build(schoolName));
    }

    refreshAllViews(false);
    refreshProjectListFromServer();
})();
