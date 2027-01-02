(function () {
    'use strict';

    /* ==================== STATE & REFERENSI DOM ==================== */
    const QUALITY_PRESETS = {
        ultra: { id: 'ultra', res: 1080, videoBps: 12000000, audioBps: 192000, label: '1080p Full HD · 12 Mbps' },
        high: { id: 'high', res: 720, videoBps: 6000000, audioBps: 160000, label: '720p HD Tajam · 6 Mbps' },
        medium: { id: 'medium', res: 720, videoBps: 3500000, audioBps: 128000, label: '720p Standar · 3.5 Mbps' },
        low: { id: 'low', res: 480, videoBps: 1800000, audioBps: 128000, label: '480p Ringan WA · 1.8 Mbps' }
    };

    const state = {
        clips: [],
        selectedId: null,
        aspect: '16:9',
        resolution: 720,
        outQuality: 'high',
        outFps: 30,
        bgColor: '#050811',
        transType: 'crossfade',
        transDur: 0.6,
        audioCrossfade: true,
        watermarkEnabled: false,
        watermarkText: 'SDN Ciburayut 01',
        mutedPreview: false,
        isPlaying: false,
        isExporting: false,
        cancelExport: false,
        isDraggingCanvas: false,
        playTime: 0,
        totalDuration: 0,
        segments: [],
        lastRenderTick: 0,
        renderTimer: null,
        rafId: null,
        recorder: null,
        exportBlob: null,
        exportUrl: '',
        exportFileName: 'Video_Gabungan_SICIBU.webm',
        exportMime: 'video/webm',
        captionsEnabled: true,
        captionLang: 'id-ID',
        captionStyle: 'karaoke_yellow',
        captionPos: 'bottom',
        captionSize: 'medium',
        captionHighlightColor: '#facc15',
        captionWordHighlight: true,
        captionMaxWords: 6,
        captions: [],
        liveInterimCaption: null,
        isListeningSpeech: false,
        isDetectingSpeech: false,
        isTranscribingAi: false
    };

    const $ = (id) => document.getElementById(id);
    const canvas = $('svCanvas');
    const ctx = canvas ? canvas.getContext('2d', { alpha: false }) : null;
    const scratchBlurCanvas = document.createElement('canvas');
    const scratchBlurCtx = scratchBlurCanvas.getContext('2d');

    const el = {
        statClips: $('svStatClips'),
        statDur: $('svStatDur'),
        tabBadgeClips: $('svTabBadgeClips'),
        tabBadgeCaps: $('svTabBadgeCaps'),
        btnGuide: $('svBtnGuide'),
        guideBox: $('svGuideBox'),
        aspectRatio: $('svAspectRatio'),
        resolution: $('svResolution'),
        stageShell: $('svStageShell'),
        stageEmpty: $('svStageEmpty'),
        stageHud: $('svStageHud'),
        hudClip: $('svHudClip'),
        hudPos: $('svHudPos'),
        btnPlayPause: $('svBtnPlayPause'),
        btnRestart: $('svBtnRestart'),
        btnMutePreview: $('svBtnMutePreview'),
        scrubber: $('svScrubber'),
        timeLabel: $('svTimeLabel'),
        activeClipTitle: $('svActiveClipTitle'),
        btnApplyAllPos: $('svBtnApplyAllPos'),
        btnResetPos: $('svBtnResetPos'),
        chkBlurBg: $('svChkBlurBg'),
        rangeX: $('svRangeX'),
        rangeY: $('svRangeY'),
        rangeZoom: $('svRangeZoom'),
        rangeVol: $('svRangeVol'),
        valX: $('svValX'),
        valY: $('svValY'),
        valZoom: $('svValZoom'),
        valVol: $('svValVol'),
        valRotate: $('svValRotate'),
        btnRotate90: $('svBtnRotate90'),
        btnFlipH: $('svBtnFlipH'),
        btnFlipV: $('svBtnFlipV'),
        bgColor: $('svBgColor'),
        trimStart: $('svTrimStart'),
        trimEnd: $('svTrimEnd'),
        clipEffDur: $('svClipEffDur'),
        sortMode: $('svSortMode'),
        btnSortApply: $('svBtnSortApply'),
        btnReverseOrder: $('svBtnReverseOrder'),
        btnClearAll: $('svBtnClearAll'),
        dropzone: $('svDropzone'),
        inputFiles: $('svInputFiles'),
        inputCam: $('svInputCam'),
        btnPickFiles: $('svBtnPickFiles'),
        btnPickCam: $('svBtnPickCam'),
        clipList: $('svClipList'),
        transType: $('svTransType'),
        transDur: $('svTransDur'),
        valTransDur: $('svValTransDur'),
        chkAudioCrossfade: $('svChkAudioCrossfade'),
        chkWatermark: $('svChkWatermark'),
        watermarkText: $('svWatermarkText'),
        outName: $('svOutName'),
        outFormat: $('svOutFormat'),
        outQuality: $('svOutQuality'),
        outFps: $('svOutFps'),
        codecInfo: $('svCodecInfo'),
        btnExport: $('svBtnExport'),
        btnCancelExport: $('svBtnCancelExport'),
        progressWrap: $('svProgressWrap'),
        progressLabel: $('svProgressLabel'),
        progressPct: $('svProgressPct'),
        progressFill: $('svProgressFill'),
        progressSub: $('svProgressSub'),
        resultWrap: $('svResultWrap'),
        resultMeta: $('svResultMeta'),
        resultVideo: $('svResultVideo'),
        btnDownload: $('svBtnDownload'),
        btnShare: $('svBtnShare'),
        studioRoot: $('svStudioRoot'),
        chkCaptions: $('svChkCaptions'),
        capLang: $('svCapLang'),
        capMaxWords: $('svCapMaxWords'),
        capScript: $('svCapScript'),
        chkCapOfflineStt: $('svChkCapOfflineStt'),
        btnCapDetectAudio: $('svBtnCapDetectAudio'),
        chkCapPlayWhileRec: $('svChkCapPlayWhileRec'),
        btnCapSpeechToggle: $('svBtnCapSpeechToggle'),
        capAiProvider: $('svCapAiProvider'),
        capAiKey: $('svCapAiKey'),
        chkCapRememberKey: $('svChkCapRememberKey'),
        btnCapAiTranscribe: $('svBtnCapAiTranscribe'),
        capStatus: $('svCapStatus'),
        capStyle: $('svCapStyle'),
        capPos: $('svCapPos'),
        capSize: $('svCapSize'),
        chkCapWordHighlight: $('svChkCapWordHighlight'),
        capHighlightColor: $('svCapHighlightColor'),
        btnCapAddManual: $('svBtnCapAddManual'),
        btnCapShiftMinus: $('svBtnCapShiftMinus'),
        btnCapShiftPlus: $('svBtnCapShiftPlus'),
        btnCapImportSrt: $('svBtnCapImportSrt'),
        btnCapExportSrt: $('svBtnCapExportSrt'),
        btnCapClear: $('svBtnCapClear'),
        inputSrt: $('svInputSrt'),
        capList: $('svCapList')
    };

    const fitButtons = Array.from(document.querySelectorAll('.sv-chip-btn[data-fit]'));

    /* ==================== UTILITAS ==================== */
    function toast(msg, type) {
        if (typeof window.showAppToast === 'function') {
            window.showAppToast(msg, type || 'success');
        }
    }

    function clamp(val, min, max) {
        return Math.min(max, Math.max(min, val));
    }

    function formatTime(sec) {
        const s = Math.max(0, Math.floor(sec || 0));
        const m = Math.floor(s / 60);
        const r = s % 60;
        const h = Math.floor(m / 60);
        if (h > 0) {
            return String(h).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0') + ':' + String(r).padStart(2, '0');
        }
        return String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
    }

    function formatBytes(bytes) {
        if (!bytes || bytes <= 0) return '0 B';
        const mb = bytes / (1024 * 1024);
        if (mb >= 1) return mb.toFixed(1) + ' MB';
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, (ch) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        }[ch]));
    }

    function makeId() {
        return 'clip_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8);
    }

    function getSelectedClip() {
        return state.clips.find((c) => c.id === state.selectedId) || state.clips[0] || null;
    }

    function getTargetCanvasSize() {
        const base = Number(state.resolution) || 720;
        switch (state.aspect) {
            case '9:16':
                return { w: base, h: Math.round((base * 16) / 9) };
            case '1:1':
                return { w: base, h: base };
            case '4:5':
                return { w: base, h: Math.round((base * 5) / 4) };
            case '16:9':
            default:
                return { w: Math.round((base * 16) / 9), h: base };
        }
    }

    function syncCanvasDimensions() {
        if (!canvas) return;
        const dim = getTargetCanvasSize();
        // MediaRecorder membutuhkan dimensi genap pada beberapa encoder H.264/VP8
        const w = dim.w % 2 === 0 ? dim.w : dim.w + 1;
        const h = dim.h % 2 === 0 ? dim.h : dim.h + 1;
        if (canvas.width !== w || canvas.height !== h) {
            canvas.width = w;
            canvas.height = h;
        }
    }

    /* ==================== 2-DECK VIDEO POOL & WEB AUDIO ==================== */
    const MAX_DECODE_AUDIO_BYTES = 260 * 1024 * 1024;
    const clipAudioCache = new WeakMap();
    let deckHostEl = null;

    function createDeck() {
        const v = document.createElement('video');
        v.playsInline = true;
        v.setAttribute('playsinline', '');
        v.setAttribute('webkit-playsinline', '');
        v.preload = 'auto';
        v.muted = false;
        v.volume = 1;
        v.style.cssText = 'width:4px;height:4px;display:block;';
        return {
            video: v,
            clipId: null,
            loadingPromise: null,
            sourceNode: null,
            gainNode: null
        };
    }

    const decks = [createDeck(), createDeck()];

    function ensureDeckHost() {
        if (deckHostEl && deckHostEl.isConnected) return deckHostEl;
        if (!document.body) return null;
        deckHostEl = document.createElement('div');
        deckHostEl.setAttribute('aria-hidden', 'true');
        deckHostEl.style.cssText = 'position:fixed;right:2px;bottom:2px;width:4px;height:4px;opacity:0.01;pointer-events:none;overflow:hidden;z-index:9999;';
        document.body.appendChild(deckHostEl);
        decks.forEach((d) => {
            if (d.video && d.video.parentNode !== deckHostEl) {
                deckHostEl.appendChild(d.video);
            }
        });
        return deckHostEl;
    }

    ensureDeckHost();

    const audio = {
        ctx: null,
        masterBus: null,
        speakerGain: null,
        exportGain: null,
        mediaDest: null,
        silentOsc: null,
        activeBufferNodes: [],
        scheduledSegIndices: new Set(),
        clockBasePlayTime: 0,
        clockBaseCtxTime: null
    };

    function ensureAudioGraph() {
        ensureDeckHost();
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return false;

        if (!audio.ctx) {
            audio.ctx = new AudioCtx();
            audio.masterBus = audio.ctx.createGain();
            audio.speakerGain = audio.ctx.createGain();
            audio.exportGain = audio.ctx.createGain();
            audio.mediaDest = audio.ctx.createMediaStreamDestination();

            audio.speakerGain.gain.value = state.mutedPreview ? 0 : 1;
            audio.exportGain.gain.value = 0;

            audio.masterBus.connect(audio.speakerGain);
            audio.speakerGain.connect(audio.ctx.destination);

            audio.masterBus.connect(audio.exportGain);
            audio.exportGain.connect(audio.mediaDest);

            // Carrier sangat kecil ke tujuan ekspor agar trek audio tetap aktif walau ada klip tanpa suara
            try {
                const osc = audio.ctx.createOscillator();
                const tiny = audio.ctx.createGain();
                osc.frequency.value = 20;
                tiny.gain.value = 0.00001;
                osc.connect(tiny);
                tiny.connect(audio.mediaDest);
                osc.start();
                audio.silentOsc = osc;
            } catch (e) {
                // Abaikan jika browser membatasi oscillator
            }

            decks.forEach((d) => {
                try {
                    d.sourceNode = audio.ctx.createMediaElementSource(d.video);
                    d.gainNode = audio.ctx.createGain();
                    d.gainNode.gain.value = 0;
                    d.sourceNode.connect(d.gainNode);
                    d.gainNode.connect(audio.masterBus);
                } catch (e) {
                    d.sourceNode = null;
                    d.gainNode = null;
                }
            });
        }

        if (audio.ctx.state === 'suspended') {
            audio.ctx.resume().catch(() => {});
        }
        return true;
    }

    async function ensureAudioGraphReady() {
        if (!ensureAudioGraph() || !audio.ctx) return false;
        if (audio.ctx.state === 'suspended') {
            try {
                await audio.ctx.resume();
            } catch (e) {}
        }
        return audio.ctx.state === 'running';
    }

    function updateAudioOutputMode() {
        if (!audio.ctx || !audio.speakerGain || !audio.exportGain) return;
        const now = audio.ctx.currentTime;
        const spkTarget = state.isExporting ? 0 : (state.mutedPreview ? 0 : 1);
        const expTarget = state.isExporting ? 1 : 0;
        try {
            audio.speakerGain.gain.cancelScheduledValues(now);
            audio.speakerGain.gain.setValueAtTime(spkTarget, now);
            audio.exportGain.gain.cancelScheduledValues(now);
            audio.exportGain.gain.setValueAtTime(expTarget, now);
        } catch (e) {
            audio.speakerGain.gain.value = spkTarget;
            audio.exportGain.gain.value = expTarget;
        }
    }

    function setDeckGain(deck, val) {
        const g = clamp(val, 0, 1.5);
        if (deck.gainNode && audio.ctx) {
            const now = audio.ctx.currentTime;
            try {
                deck.gainNode.gain.setTargetAtTime(g, now, 0.015);
            } catch (e) {
                deck.gainNode.gain.value = g;
            }
        } else {
            deck.video.muted = g <= 0.001;
            deck.video.volume = clamp(g, 0, 1);
        }
    }

    function decodeAudioDataCompat(ctx, arrayBuffer) {
        return new Promise((resolve, reject) => {
            let settled = false;
            const onOk = (decoded) => {
                if (settled) return;
                settled = true;
                resolve(decoded);
            };
            const onErr = (err) => {
                if (settled) return;
                settled = true;
                reject(err || new Error('decodeAudioData gagal'));
            };
            try {
                const res = ctx.decodeAudioData(arrayBuffer, onOk, onErr);
                if (res && typeof res.then === 'function') {
                    res.then(onOk, onErr);
                }
            } catch (err) {
                onErr(err);
            }
        });
    }

    function getClipAudioEntry(clip) {
        if (!clip || !clip.file) return null;
        return clipAudioCache.get(clip.file) || null;
    }

    function hasDecodedClipAudio(clip) {
        const entry = getClipAudioEntry(clip);
        return Boolean(entry && entry.status === 'ready' && entry.buffer);
    }

    function decodeClipAudio(clip) {
        if (!clip || !clip.file || typeof clip.file.arrayBuffer !== 'function') {
            return Promise.resolve({ status: 'error', buffer: null });
        }
        const existing = clipAudioCache.get(clip.file);
        if (existing) {
            return existing.promise ? existing.promise : Promise.resolve(existing);
        }
        if (clip.file.size > MAX_DECODE_AUDIO_BYTES) {
            const largeEntry = { status: 'too_large', buffer: null };
            clipAudioCache.set(clip.file, largeEntry);
            return Promise.resolve(largeEntry);
        }
        if (!ensureAudioGraph() || !audio.ctx) {
            return Promise.resolve({ status: 'error', buffer: null });
        }

        const pending = { status: 'pending', buffer: null, promise: null };
        pending.promise = clip.file.arrayBuffer()
            .then((buf) => decodeAudioDataCompat(audio.ctx, buf))
            .then((audioBuffer) => {
                if (!audioBuffer || audioBuffer.duration <= 0 || audioBuffer.numberOfChannels <= 0) {
                    const emptyEntry = { status: 'empty', buffer: null };
                    clipAudioCache.set(clip.file, emptyEntry);
                    return emptyEntry;
                }
                const readyEntry = { status: 'ready', buffer: audioBuffer };
                clipAudioCache.set(clip.file, readyEntry);
                return readyEntry;
            })
            .catch(() => {
                const errEntry = { status: 'error', buffer: null };
                clipAudioCache.set(clip.file, errEntry);
                return errEntry;
            });

        clipAudioCache.set(clip.file, pending);
        return pending.promise;
    }

    async function prepareAllClipAudioBuffers() {
        const seen = new Set();
        const jobs = [];
        for (let i = 0; i < state.segments.length; i++) {
            const clip = state.segments[i].clip;
            if (!clip || !clip.file || seen.has(clip.file)) continue;
            seen.add(clip.file);
            jobs.push(decodeClipAudio(clip));
        }
        if (jobs.length) {
            await Promise.allSettled(jobs);
        }
    }

    function stopScheduledBufferAudio() {
        audio.clockBaseCtxTime = null;
        if (audio.scheduledSegIndices) {
            audio.scheduledSegIndices.clear();
        }
        if (!audio.activeBufferNodes.length) return;
        const nodes = audio.activeBufferNodes.splice(0, audio.activeBufferNodes.length);
        nodes.forEach((item) => {
            try {
                item.source.stop();
            } catch (e) {}
            try {
                item.source.disconnect();
                item.gainNode.disconnect();
            } catch (e) {}
        });
    }

    function scheduleTimelineBufferAudio(startTimelineSec) {
        stopScheduledBufferAudio();
        if (!audio.ctx || !audio.masterBus || !state.segments.length) return;

        const t0 = clamp(startTimelineSec || 0, 0, state.totalDuration);
        const baseWhen = audio.ctx.currentTime + 0.02;
        audio.clockBasePlayTime = t0;
        audio.clockBaseCtxTime = baseWhen;

        for (let i = 0; i < state.segments.length; i++) {
            const seg = state.segments[i];
            if (seg.end <= t0 + 0.01) continue;

            const entry = getClipAudioEntry(seg.clip);
            if (!entry || entry.status !== 'ready' || !entry.buffer) continue;

            const audioBuffer = entry.buffer;
            const playWindowStart = Math.max(t0, seg.start);
            const clipOffset = (seg.clip.trimStart || 0) + (playWindowStart - seg.start);
            const playDur = seg.end - playWindowStart;
            if (clipOffset >= audioBuffer.duration - 0.01 || playDur <= 0.01) continue;

            const safePlayDur = Math.min(playDur, Math.max(0.01, audioBuffer.duration - clipOffset));
            const whenStart = baseWhen + (playWindowStart - t0);

            const targetGain = clamp((seg.clip.volume ?? 100) / 100, 0, 1.5);
            const fadeInDur = state.transType !== 'cut' ? (seg.transIn || 0) : 0;
            const nextSeg = state.segments[i + 1] || null;
            const fadeOutDur = (nextSeg && state.transType !== 'cut') ? (nextSeg.transIn || 0) : 0;
            const fadeInEnd = seg.start + fadeInDur;
            const fadeOutStart = nextSeg ? nextSeg.start : seg.end;

            const gainAtTime = (tlT) => {
                if (targetGain <= 0) return 0;
                let factor = 1;
                if (fadeInDur > 0 && tlT >= seg.start && tlT < fadeInEnd) {
                    const pIn = clamp((tlT - seg.start) / fadeInDur, 0, 1);
                    factor *= state.audioCrossfade ? pIn : (pIn >= 0.5 ? 1 : 0);
                }
                if (fadeOutDur > 0 && tlT >= fadeOutStart && tlT <= seg.end) {
                    const pOut = clamp((tlT - fadeOutStart) / fadeOutDur, 0, 1);
                    factor *= state.audioCrossfade ? (1 - pOut) : (pOut < 0.5 ? 1 : 0);
                }
                return targetGain * factor;
            };

            const source = audio.ctx.createBufferSource();
            source.buffer = audioBuffer;
            const gainNode = audio.ctx.createGain();
            const g = gainNode.gain;

            g.setValueAtTime(gainAtTime(playWindowStart), whenStart);

            if (fadeInDur > 0 && playWindowStart < fadeInEnd) {
                if (state.audioCrossfade) {
                    g.linearRampToValueAtTime(targetGain, baseWhen + (fadeInEnd - t0));
                } else {
                    const midIn = seg.start + fadeInDur * 0.5;
                    if (playWindowStart < midIn) {
                        g.setValueAtTime(targetGain, baseWhen + (midIn - t0));
                    }
                }
            }

            if (fadeOutDur > 0 && playWindowStart < seg.end) {
                if (state.audioCrossfade) {
                    const outAnchorT = Math.max(playWindowStart, fadeOutStart);
                    g.setValueAtTime(gainAtTime(outAnchorT), baseWhen + (outAnchorT - t0));
                    g.linearRampToValueAtTime(0, baseWhen + (seg.end - t0));
                } else {
                    const midOut = fadeOutStart + fadeOutDur * 0.5;
                    if (playWindowStart < midOut) {
                        g.setValueAtTime(0, baseWhen + (midOut - t0));
                    }
                }
            }

            source.connect(gainNode);
            gainNode.connect(audio.masterBus);
            try {
                source.start(whenStart, clipOffset, safePlayDur);
                audio.activeBufferNodes.push({ source, gainNode, segIndex: i });
                audio.scheduledSegIndices.add(i);
            } catch (e) {
                try {
                    source.disconnect();
                    gainNode.disconnect();
                } catch (e2) {}
            }
        }
    }

    function waitVideoEvent(video, eventName, timeoutMs) {
        return new Promise((resolve) => {
            let settled = false;
            const done = () => {
                if (settled) return;
                settled = true;
                video.removeEventListener(eventName, onOk);
                video.removeEventListener('error', onErr);
                clearTimeout(timer);
                resolve(true);
            };
            const onOk = () => done();
            const onErr = () => done();
            video.addEventListener(eventName, onOk, { once: true });
            video.addEventListener('error', onErr, { once: true });
            const timer = setTimeout(done, timeoutMs || 2500);
        });
    }

    function loadClipOnDeck(deck, clip, seekLocalSec) {
        if (!clip) return Promise.resolve(false);
        const targetTime = clamp(seekLocalSec || clip.trimStart || 0, 0, Math.max(0, clip.duration - 0.02));

        if (deck.clipId === clip.id && deck.video.src === clip.url && deck.video.readyState >= 2) {
            if (Math.abs(deck.video.currentTime - targetTime) > 0.06) {
                try {
                    deck.video.currentTime = targetTime;
                } catch (e) {
                    return Promise.resolve(true);
                }
                return waitVideoEvent(deck.video, 'seeked', 1200).then(() => true);
            }
            return Promise.resolve(true);
        }

        if (deck.loadingPromise && deck.clipId === clip.id) {
            return deck.loadingPromise;
        }

        deck.clipId = clip.id;
        deck.video.pause();
        deck.video.src = clip.url;
        deck.video.load();

        deck.loadingPromise = waitVideoEvent(deck.video, 'loadeddata', 5000).then(() => {
            if (deck.clipId !== clip.id) return false;
            if (Math.abs(deck.video.currentTime - targetTime) > 0.05) {
                try {
                    deck.video.currentTime = targetTime;
                    return waitVideoEvent(deck.video, 'seeked', 1500).then(() => true);
                } catch (e) {
                    return true;
                }
            }
            return true;
        }).finally(() => {
            if (deck.clipId === clip.id) {
                deck.loadingPromise = null;
            }
        });

        return deck.loadingPromise;
    }

    function pauseAllDecks() {
        stopScheduledBufferAudio();
        decks.forEach((d) => {
            try {
                d.video.pause();
            } catch (e) {}
            setDeckGain(d, 0);
        });
    }

    /* ==================== EKSTRAK METADATA & THUMBNAIL RINGAN ==================== */
    const probeQueue = [];
    let isProbing = false;
    const probeVideo = document.createElement('video');
    probeVideo.muted = true;
    probeVideo.playsInline = true;
    probeVideo.preload = 'metadata';

    function enqueueProbe(clip) {
        probeQueue.push(clip);
        if (!isProbing) {
            runNextProbe();
        }
    }

    function runNextProbe() {
        if (!probeQueue.length) {
            isProbing = false;
            try {
                probeVideo.removeAttribute('src');
                probeVideo.load();
            } catch (e) {}
            return;
        }
        isProbing = true;
        const clip = probeQueue.shift();
        if (!state.clips.some((c) => c.id === clip.id)) {
            runNextProbe();
            return;
        }

        probeVideo.src = clip.url;
        probeVideo.load();

        waitVideoEvent(probeVideo, 'loadeddata', 6000).then(() => {
            const rawDur = Number(probeVideo.duration);
            const dur = Number.isFinite(rawDur) && rawDur > 0.1 ? rawDur : 3;
            clip.duration = dur;
            clip.trimEnd = dur;
            clip.width = probeVideo.videoWidth || 1280;
            clip.height = probeVideo.videoHeight || 720;

            const thumbT = clamp(Math.min(0.5, dur * 0.2), 0, Math.max(0, dur - 0.05));
            try {
                probeVideo.currentTime = thumbT;
            } catch (e) {}
            return waitVideoEvent(probeVideo, 'seeked', 1500);
        }).then(() => {
            try {
                if (probeVideo.videoWidth > 0 && probeVideo.videoHeight > 0) {
                    const tc = document.createElement('canvas');
                    tc.width = 160;
                    tc.height = 90;
                    const tctx = tc.getContext('2d');
                    if (tctx) {
                        tctx.fillStyle = '#020617';
                        tctx.fillRect(0, 0, 160, 90);
                        const r = Math.min(160 / probeVideo.videoWidth, 90 / probeVideo.videoHeight);
                        const dw = probeVideo.videoWidth * r;
                        const dh = probeVideo.videoHeight * r;
                        tctx.drawImage(probeVideo, (160 - dw) / 2, (90 - dh) / 2, dw, dh);
                        clip.thumb = tc.toDataURL('image/jpeg', 0.65);
                    }
                }
            } catch (e) {}

            clip.ready = true;
            decodeClipAudio(clip);
            rebuildTimeline();
            renderClipList();
            syncTransformUi();
            drawStaticPreview();
            runNextProbe();
        });
    }

    let clipSeqCounter = 0;

    function formatClipStamp(ts) {
        const n = Number(ts) || 0;
        if (n <= 0) return '';
        try {
            const d = new Date(n);
            if (Number.isNaN(d.getTime())) return '';
            const dd = String(d.getDate()).padStart(2, '0');
            const mm = String(d.getMonth() + 1).padStart(2, '0');
            const hh = String(d.getHours()).padStart(2, '0');
            const mi = String(d.getMinutes()).padStart(2, '0');
            return dd + '/' + mm + ' ' + hh + ':' + mi;
        } catch (e) {
            return '';
        }
    }

    function addVideoFiles(fileList) {
        if (!fileList || !fileList.length) return;
        let added = 0;
        let skipped = 0;

        Array.from(fileList).forEach((file) => {
            const isVid = (file.type && file.type.startsWith('video/'))
                || /\.(mp4|webm|mov|m4v|mkv|ogv|3gp)$/i.test(file.name || '');
            if (!isVid) {
                skipped++;
                return;
            }
            const url = URL.createObjectURL(file);
            const clip = {
                id: makeId(),
                file,
                url,
                name: file.name || ('Video_' + (state.clips.length + 1)),
                size: file.size || 0,
                lastModified: Number(file.lastModified) || Date.now(),
                addedSeq: ++clipSeqCounter,
                width: 1280,
                height: 720,
                duration: 3,
                trimStart: 0,
                trimEnd: 3,
                fit: 'contain',
                x: 0,
                y: 0,
                zoom: 100,
                rotate: 0,
                flipH: false,
                flipV: false,
                volume: 100,
                blurBg: false,
                thumb: '',
                ready: false
            };
            state.clips.push(clip);
            if (!state.selectedId) {
                state.selectedId = clip.id;
            }
            enqueueProbe(clip);
            added++;
        });

        if (added > 0) {
            rebuildTimeline();
            renderClipList();
            syncTransformUi();
            updateGlobalUi();
            toast(added + ' video ditambahkan ke daftar', 'success');
        }
        if (skipped > 0) {
            toast(skipped + ' file dilewati karena bukan format video.', 'error');
        }
    }

    /* ==================== TIMELINE GABUNGAN & SEGMEN ==================== */
    function rebuildTimeline() {
        const list = state.clips;
        if (!list.length) {
            state.segments = [];
            state.totalDuration = 0;
            state.playTime = 0;
            updateStatsUi();
            return;
        }

        const segs = [];
        let cursor = 0;
        for (let i = 0; i < list.length; i++) {
            const c = list[i];
            const effDur = Math.max(0.2, (c.trimEnd || c.duration) - (c.trimStart || 0));
            let transIn = 0;
            if (i > 0 && state.transType !== 'cut') {
                const prevDur = segs[i - 1].effDur;
                transIn = Math.min(state.transDur, effDur * 0.4, prevDur * 0.4);
                transIn = Math.max(0, Math.round(transIn * 100) / 100);
            }
            const start = i === 0 ? 0 : Math.max(0, cursor - transIn);
            const end = start + effDur;
            segs.push({
                index: i,
                clip: c,
                effDur,
                start,
                end,
                transIn
            });
            cursor = end;
        }

        state.segments = segs;
        state.totalDuration = segs[segs.length - 1].end;
        state.playTime = clamp(state.playTime, 0, state.totalDuration);
        updateStatsUi();
    }

    function getActiveStateAt(t) {
        const segs = state.segments;
        if (!segs.length) return { primary: null, incoming: null, progress: 0 };

        for (let i = 0; i < segs.length - 1; i++) {
            const cur = segs[i];
            const nxt = segs[i + 1];
            if (nxt.transIn > 0 && t >= nxt.start && t <= cur.end) {
                const progress = clamp((t - nxt.start) / nxt.transIn, 0, 1);
                return {
                    primary: cur,
                    incoming: nxt,
                    progress
                };
            }
        }

        for (let i = segs.length - 1; i >= 0; i--) {
            if (t >= segs[i].start - 0.001) {
                return {
                    primary: segs[i],
                    incoming: null,
                    progress: 0
                };
            }
        }

        return { primary: segs[0], incoming: null, progress: 0 };
    }

    /* ==================== RENDER KANVAS & TRANSFORMASI POSISI ==================== */
    function drawClipFrame(videoEl, clip, opts) {
        if (!ctx || !canvas || !clip) return;
        const W = canvas.width;
        const H = canvas.height;
        const vw = (videoEl && videoEl.videoWidth) || clip.width || W;
        const vh = (videoEl && videoEl.videoHeight) || clip.height || H;
        if (vw <= 0 || vh <= 0 || !videoEl || videoEl.readyState < 2) return;

        const alpha = opts && typeof opts.alpha === 'number' ? opts.alpha : 1;
        const offsetX = (opts && opts.offsetX) || 0;
        const offsetY = (opts && opts.offsetY) || 0;
        const extraScale = (opts && opts.extraScale) || 1;
        if (alpha <= 0.005) return;

        // Opsi latar blur lembut (bermanfaat untuk video portrait di frame landscape)
        if (clip.blurBg && (!opts || opts.allowBlurBg !== false)) {
            ctx.save();
            ctx.globalAlpha = alpha * 0.72;
            const bScale = Math.max(W / vw, H / vh) * 1.08;
            const bw = vw * bScale;
            const bh = vh * bScale;
            try {
                if (typeof ctx.filter === 'string') {
                    ctx.filter = 'blur(20px) brightness(0.65)';
                    ctx.drawImage(videoEl, (W - bw) / 2, (H - bh) / 2, bw, bh);
                    ctx.filter = 'none';
                } else {
                    scratchBlurCanvas.width = 48;
                    scratchBlurCanvas.height = 48;
                    scratchBlurCtx.drawImage(videoEl, 0, 0, 48, 48);
                    ctx.drawImage(scratchBlurCanvas, (W - bw) / 2, (H - bh) / 2, bw, bh);
                    ctx.fillStyle = 'rgba(0,0,0,0.35)';
                    ctx.fillRect(0, 0, W, H);
                }
            } catch (e) {
                ctx.filter = 'none';
            }
            ctx.restore();
        }

        const rotDeg = ((clip.rotate % 360) + 360) % 360;
        const rotated90 = rotDeg === 90 || rotDeg === 270;
        const effW = rotated90 ? vh : vw;
        const effH = rotated90 ? vw : vh;

        let drawW;
        let drawH;
        if (clip.fit === 'stretch') {
            drawW = rotated90 ? H : W;
            drawH = rotated90 ? W : H;
        } else {
            const fitScale = clip.fit === 'cover'
                ? Math.max(W / effW, H / effH)
                : Math.min(W / effW, H / effH);
            drawW = vw * fitScale;
            drawH = vh * fitScale;
        }

        const zoomScale = clamp(clip.zoom || 100, 20, 400) / 100;
        const posX = W / 2 + ((clip.x || 0) / 100) * (W / 2) + offsetX;
        const posY = H / 2 + ((clip.y || 0) / 100) * (H / 2) + offsetY;

        ctx.save();
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';
        ctx.globalAlpha = alpha;
        ctx.translate(posX, posY);
        ctx.scale(
            (clip.flipH ? -1 : 1) * zoomScale * extraScale,
            (clip.flipV ? -1 : 1) * zoomScale * extraScale
        );
        ctx.rotate((rotDeg * Math.PI) / 180);
        ctx.drawImage(videoEl, -drawW / 2, -drawH / 2, drawW, drawH);
        ctx.restore();
    }

    function drawWatermark() {
        if (!ctx || !canvas || !state.watermarkEnabled) return;
        const text = (state.watermarkText || '').trim();
        if (!text) return;

        const W = canvas.width;
        const H = canvas.height;
        const fontSize = Math.max(15, Math.round(H * 0.028));
        ctx.save();
        ctx.font = '700 ' + fontSize + 'px "Plus Jakarta Sans", system-ui, sans-serif';
        const padX = Math.round(fontSize * 0.65);
        const padY = Math.round(fontSize * 0.42);
        const tw = ctx.measureText(text).width;
        const bx = W - tw - padX * 2 - Math.round(W * 0.025);
        const by = H - fontSize - padY * 2 - Math.round(H * 0.03);

        ctx.fillStyle = 'rgba(2, 6, 23, 0.58)';
        ctx.beginPath();
        if (typeof ctx.roundRect === 'function') {
            ctx.roundRect(bx, by, tw + padX * 2, fontSize + padY * 2, 10);
        } else {
            ctx.rect(bx, by, tw + padX * 2, fontSize + padY * 2);
        }
        ctx.fill();

        ctx.fillStyle = 'rgba(248, 250, 252, 0.94)';
        ctx.textBaseline = 'middle';
        ctx.fillText(text, bx + padX, by + (fontSize + padY * 2) / 2);
        ctx.restore();
    }

    function drawCanvasScene(t, showDragGuide) {
        if (!ctx || !canvas) return;
        syncCanvasDimensions();
        const W = canvas.width;
        const H = canvas.height;

        ctx.fillStyle = state.bgColor || '#050811';
        ctx.fillRect(0, 0, W, H);

        if (!state.segments.length) return;
        const active = getActiveStateAt(t);
        if (!active.primary) return;

        const curSeg = active.primary;
        const nxtSeg = active.incoming;
        const curDeck = decks[curSeg.index % 2];
        const nxtDeck = nxtSeg ? decks[nxtSeg.index % 2] : null;

        if (!nxtSeg || !nxtDeck || state.transType === 'cut') {
            drawClipFrame(curDeck.video, curSeg.clip, { alpha: 1, allowBlurBg: true });
        } else {
            const p = active.progress;
            switch (state.transType) {
                case 'fade_black':
                    if (p < 0.5) {
                        drawClipFrame(curDeck.video, curSeg.clip, { alpha: 1 - p * 2, allowBlurBg: true });
                    } else {
                        drawClipFrame(nxtDeck.video, nxtSeg.clip, { alpha: (p - 0.5) * 2, allowBlurBg: true });
                    }
                    break;
                case 'slide_left':
                    drawClipFrame(curDeck.video, curSeg.clip, { alpha: 1, offsetX: -p * W, allowBlurBg: false });
                    drawClipFrame(nxtDeck.video, nxtSeg.clip, { alpha: 1, offsetX: (1 - p) * W, allowBlurBg: false });
                    break;
                case 'zoom':
                    drawClipFrame(curDeck.video, curSeg.clip, { alpha: 1 - p, extraScale: 1 + p * 0.14, allowBlurBg: true });
                    drawClipFrame(nxtDeck.video, nxtSeg.clip, { alpha: p, extraScale: 0.88 + p * 0.12, allowBlurBg: true });
                    break;
                case 'crossfade':
                default:
                    drawClipFrame(curDeck.video, curSeg.clip, { alpha: 1 - p, allowBlurBg: true });
                    drawClipFrame(nxtDeck.video, nxtSeg.clip, { alpha: p, allowBlurBg: true });
                    break;
            }
        }

        drawWatermark();
        if (window.SVCaptions && typeof window.SVCaptions.draw === 'function') {
            window.SVCaptions.draw(ctx, canvas, state, t);
        }

        // Garis bantu tengah hanya saat pengguna menyeret layar di pratinjau
        if (showDragGuide && !state.isExporting) {
            ctx.save();
            ctx.strokeStyle = 'rgba(0, 229, 255, 0.55)';
            ctx.lineWidth = Math.max(1.5, Math.round(W / 640));
            ctx.setLineDash([8, 6]);
            ctx.beginPath();
            ctx.moveTo(W / 2, 0);
            ctx.lineTo(W / 2, H);
            ctx.moveTo(0, H / 2);
            ctx.lineTo(W, H / 2);
            ctx.stroke();
            ctx.restore();
        }
    }

    function drawStaticPreview(showGuide) {
        if (!state.clips.length) {
            drawCanvasScene(0, false);
            return;
        }
        const active = getActiveStateAt(state.playTime);
        const seg = active.primary || state.segments[0];
        if (!seg) return;

        const deck = decks[seg.index % 2];
        const localT = clamp(seg.clip.trimStart + (state.playTime - seg.start), seg.clip.trimStart, seg.clip.trimEnd);

        const canInstant = deck.clipId === seg.clip.id && deck.video.readyState >= 2
            && (!active.incoming || (decks[active.incoming.index % 2].clipId === active.incoming.clip.id && decks[active.incoming.index % 2].video.readyState >= 2));

        if (canInstant && Math.abs(deck.video.currentTime - localT) <= 0.08) {
            drawCanvasScene(state.playTime, Boolean(showGuide));
            updateHud();
            return;
        }

        const tasks = [loadClipOnDeck(deck, seg.clip, localT)];
        if (active.incoming) {
            const nxt = active.incoming;
            const nxtDeck = decks[nxt.index % 2];
            const nxtT = clamp(nxt.clip.trimStart + (state.playTime - nxt.start), nxt.clip.trimStart, nxt.clip.trimEnd);
            tasks.push(loadClipOnDeck(nxtDeck, nxt.clip, nxtT));
        }

        Promise.all(tasks).then(() => {
            if (!state.isPlaying && !state.isExporting) {
                drawCanvasScene(state.playTime, Boolean(showGuide || state.isDraggingCanvas));
                updateHud();
            }
        });
    }

    /* ==================== ENGINE PLAYBACK & RENDER EKSPOR ==================== */
    function stopLoop() {
        if (state.rafId) {
            cancelAnimationFrame(state.rafId);
            state.rafId = null;
        }
        if (state.renderTimer) {
            clearTimeout(state.renderTimer);
            state.renderTimer = null;
        }
    }

    function syncAudioAndPreload(active) {
        const cur = active.primary;
        const nxt = active.incoming;
        if (!cur) return;

        const curDeck = decks[cur.index % 2];
        const otherDeck = decks[(cur.index + 1) % 2];
        const curBuffered = audio.scheduledSegIndices && audio.scheduledSegIndices.has(cur.index);
        const nxtBuffered = nxt && audio.scheduledSegIndices && audio.scheduledSegIndices.has(nxt.index);

        const curVol = curBuffered ? 0 : clamp((cur.clip.volume ?? 100) / 100, 0, 1.5);
        if (nxt) {
            const nxtVol = nxtBuffered ? 0 : clamp((nxt.clip.volume ?? 100) / 100, 0, 1.5);
            const p = active.progress;
            if (state.audioCrossfade) {
                setDeckGain(curDeck, curVol * (1 - p));
                setDeckGain(otherDeck, nxtVol * p);
            } else {
                setDeckGain(curDeck, p < 0.5 ? curVol : 0);
                setDeckGain(otherDeck, p >= 0.5 ? nxtVol : 0);
            }
        } else {
            setDeckGain(curDeck, curVol);
            setDeckGain(otherDeck, 0);

            // Preload klip berikutnya ke deck yang sedang diam sebelum transisi dimulai
            const upcomingSeg = state.segments[cur.index + 1];
            if (upcomingSeg && otherDeck.clipId !== upcomingSeg.clip.id && !otherDeck.loadingPromise) {
                loadClipOnDeck(otherDeck, upcomingSeg.clip, upcomingSeg.clip.trimStart);
            }
        }
    }

    function playDeckSafely(deck, bufferedByWebAudio) {
        if (!deck || !deck.video || !deck.video.paused) return;
        deck.video.muted = false;
        deck.video.play().catch(() => {
            if (bufferedByWebAudio) {
                deck.video.muted = true;
                deck.video.play().catch(() => {});
            }
        });
    }

    async function ensureActiveDecksPlaying(t, active) {
        const cur = active.primary;
        if (!cur) return true;
        const curDeck = decks[cur.index % 2];
        const curTarget = clamp(cur.clip.trimStart + (t - cur.start), cur.clip.trimStart, cur.clip.trimEnd);

        if (curDeck.clipId !== cur.clip.id || curDeck.video.readyState < 2) {
            await loadClipOnDeck(curDeck, cur.clip, curTarget);
        }
        if (!curDeck.video.seeking && Math.abs(curDeck.video.currentTime - curTarget) > 0.22) {
            try {
                curDeck.video.currentTime = curTarget;
            } catch (e) {}
        }
        const curBuffered = audio.scheduledSegIndices && audio.scheduledSegIndices.has(cur.index);
        playDeckSafely(curDeck, curBuffered);

        const nxt = active.incoming;
        if (nxt) {
            const nxtDeck = decks[nxt.index % 2];
            const nxtTarget = clamp(nxt.clip.trimStart + (t - nxt.start), nxt.clip.trimStart, nxt.clip.trimEnd);
            if (nxtDeck.clipId !== nxt.clip.id || nxtDeck.video.readyState < 2) {
                await loadClipOnDeck(nxtDeck, nxt.clip, nxtTarget);
            }
            if (!nxtDeck.video.seeking && Math.abs(nxtDeck.video.currentTime - nxtTarget) > 0.22) {
                try {
                    nxtDeck.video.currentTime = nxtTarget;
                } catch (e) {}
            }
            const nxtBuffered = audio.scheduledSegIndices && audio.scheduledSegIndices.has(nxt.index);
            playDeckSafely(nxtDeck, nxtBuffered);
        } else {
            const idleDeck = decks[(cur.index + 1) % 2];
            if (!idleDeck.video.paused) {
                idleDeck.video.pause();
            }
        }

        return true;
    }

    let stepBusy = false;
    let playSessionSeq = 0;

    function areSegmentAudiosSettled() {
        for (let i = 0; i < state.segments.length; i++) {
            const clip = state.segments[i].clip;
            if (!clip || !clip.file) continue;
            const entry = clipAudioCache.get(clip.file);
            if (!entry || entry.status === 'pending') return false;
        }
        return true;
    }

    async function runPlaybackTick() {
        if ((!state.isPlaying && !state.isExporting) || state.cancelExport) return;

        if (stepBusy) {
            scheduleNextTick();
            return;
        }
        stepBusy = true;

        try {
            const now = performance.now();
            const rawDt = state.lastRenderTick > 0 ? clamp((now - state.lastRenderTick) / 1000, 0, 0.25) : 0.033;
            state.lastRenderTick = now;

            const activeBefore = getActiveStateAt(state.playTime);
            const curDeckBefore = activeBefore.primary ? decks[activeBefore.primary.index % 2] : null;
            const waitingBuffer = curDeckBefore && curDeckBefore.clipId === activeBefore.primary.clip.id && curDeckBefore.video.readyState < 2;

            const hasLiveAudioClock = audio.ctx
                && audio.ctx.state === 'running'
                && audio.clockBaseCtxTime !== null
                && (audio.scheduledSegIndices.size > 0 || state.isExporting);

            if (hasLiveAudioClock) {
                state.playTime = Math.max(
                    state.playTime,
                    audio.clockBasePlayTime + Math.max(0, audio.ctx.currentTime - audio.clockBaseCtxTime)
                );
            } else if (!waitingBuffer) {
                state.playTime += rawDt;
            }

            if (state.playTime >= state.totalDuration) {
                state.playTime = state.totalDuration;
                drawCanvasScene(state.playTime, false);
                updatePlaybackUi();
                stopScheduledBufferAudio();
                if (state.isExporting) {
                    finishExportRecording();
                } else {
                    stopPlayback(true);
                }
                return;
            }

            const active = getActiveStateAt(state.playTime);
            await ensureActiveDecksPlaying(state.playTime, active);
            syncAudioAndPreload(active);
            drawCanvasScene(state.playTime, false);
            updatePlaybackUi();
            updateHud();

            if (state.isExporting) {
                const pct = state.totalDuration > 0 ? Math.min(99, Math.round((state.playTime / state.totalDuration) * 100)) : 0;
                const clipNum = active.primary ? (active.primary.index + 1) : 1;
                el.progressLabel.textContent = 'Merender klip ' + clipNum + ' dari ' + state.clips.length + '...';
                el.progressPct.textContent = pct + '%';
                el.progressFill.style.width = pct + '%';
                el.progressSub.textContent = 'Waktu: ' + formatTime(state.playTime) + ' / ' + formatTime(state.totalDuration);
            }
        } finally {
            stepBusy = false;
            if ((state.isPlaying || state.isExporting) && !state.cancelExport) {
                scheduleNextTick();
            }
        }
    }

    function scheduleNextTick() {
        stopLoop();
        if (state.isExporting) {
            if (document.hidden) {
                state.renderTimer = setTimeout(runPlaybackTick, 33);
            } else {
                state.rafId = requestAnimationFrame(runPlaybackTick);
            }
        } else {
            state.rafId = requestAnimationFrame(runPlaybackTick);
        }
    }

    async function startPlayback() {
        if (!state.segments.length || state.isExporting) return;
        const mySeq = ++playSessionSeq;
        ensureAudioGraph();
        if (state.playTime >= state.totalDuration - 0.05) {
            state.playTime = 0;
        }
        state.isPlaying = true;
        updateAudioOutputMode();
        updatePlaybackUi();

        const audioReadyPromise = ensureAudioGraphReady();
        if (!areSegmentAudiosSettled()) {
            await Promise.race([
                Promise.allSettled([audioReadyPromise, prepareAllClipAudioBuffers()]),
                new Promise((resolve) => setTimeout(resolve, 400))
            ]);
        } else {
            await audioReadyPromise;
        }

        if (!state.isPlaying || state.isExporting || mySeq !== playSessionSeq) return;
        updateAudioOutputMode();
        scheduleTimelineBufferAudio(state.playTime);
        state.lastRenderTick = performance.now();
        runPlaybackTick();
    }

    function stopPlayback(atEnd) {
        playSessionSeq++;
        state.isPlaying = false;
        stopLoop();
        pauseAllDecks();
        if (atEnd) {
            state.playTime = 0;
            drawStaticPreview();
            if (state.isListeningSpeech) {
                stopSpeechCaptions();
            }
        }
        updatePlaybackUi();
    }

    /* ==================== EKSPOR / GABUNG VIDEO ==================== */
    function sleepMs(ms) {
        return new Promise((resolve) => setTimeout(resolve, Math.max(0, ms || 0)));
    }

    function getExportQualityConfig() {
        const qKey = (el.outQuality && QUALITY_PRESETS[el.outQuality.value]) ? el.outQuality.value : state.outQuality;
        const base = QUALITY_PRESETS[qKey] || QUALITY_PRESETS.high;
        const fpsRaw = Number(el.outFps ? el.outFps.value : state.outFps);
        const fps = [24, 30, 60].includes(fpsRaw) ? fpsRaw : 30;
        const fpsScale = fps >= 50 ? 1.35 : (fps <= 25 ? 0.85 : 1);
        return {
            id: base.id,
            res: base.res,
            videoBps: Math.round(base.videoBps * fpsScale),
            audioBps: base.audioBps,
            fps,
            label: base.label + ' · ' + fps + ' FPS'
        };
    }

    function detectSupportedMimes() {
        if (typeof window.MediaRecorder !== 'function') return [];
        const candidates = [
            { mime: 'video/mp4;codecs=avc1.4D4028,mp4a.40.2', ext: 'mp4', label: 'MP4 (H.264 Main/AAC)' },
            { mime: 'video/mp4;codecs=avc1.42E01E,mp4a.40.2', ext: 'mp4', label: 'MP4 (H.264/AAC)' },
            { mime: 'video/mp4;codecs=avc1,mp4a.40.2', ext: 'mp4', label: 'MP4 (H.264/AAC)' },
            { mime: 'video/mp4', ext: 'mp4', label: 'MP4' },
            { mime: 'video/webm;codecs=vp9,opus', ext: 'webm', label: 'WebM (VP9 + Opus)' },
            { mime: 'video/webm;codecs=vp8,opus', ext: 'webm', label: 'WebM (VP8 + Opus)' },
            { mime: 'video/webm', ext: 'webm', label: 'WebM' }
        ];
        return candidates.filter((c) => {
            try {
                return MediaRecorder.isTypeSupported(c.mime);
            } catch (e) {
                return false;
            }
        });
    }

    function pickExportCodec() {
        const supported = detectSupportedMimes();
        if (!supported.length) return null;
        const pref = el.outFormat ? el.outFormat.value : 'mp4';
        if (pref === 'mp4') {
            return supported.find((s) => s.ext === 'mp4') || supported[0];
        }
        if (pref === 'webm') {
            return supported.find((s) => s.ext === 'webm') || supported[0];
        }
        return supported.find((s) => s.ext === 'mp4')
            || supported.find((s) => s.mime.includes('vp9'))
            || supported.find((s) => s.mime.includes('vp8'))
            || supported[0];
    }

    async function probeWebCodecsMp4Config(width, height, qualityCfg) {
        if (
            typeof window.VideoEncoder !== 'function'
            || typeof window.VideoFrame !== 'function'
            || !window.SVMp4Muxer
        ) {
            return null;
        }

        const isFhd = (width * height) > 921600;
        const vCodecs = isFhd
            ? ['avc1.42E028', 'avc1.42E02A', 'avc1.420028', 'avc1.42002A', 'avc1.4D4028', 'avc1.640028']
            : ['avc1.42E01F', 'avc1.42E028', 'avc1.42001F', 'avc1.42E01E', 'avc1.4D401F', 'avc1.64001F'];

        let videoConfig = null;
        for (let i = 0; i < vCodecs.length; i++) {
            const codec = vCodecs[i];
            const baseCfg = {
                codec,
                width,
                height,
                bitrate: qualityCfg.videoBps,
                framerate: qualityCfg.fps,
                avc: { format: 'avc' }
            };
            const tryList = codec.startsWith('avc1.42')
                ? [
                    { ...baseCfg, bitrateMode: 'variable', latencyMode: 'realtime' },
                    { ...baseCfg, latencyMode: 'realtime' },
                    { ...baseCfg, bitrateMode: 'variable' },
                    baseCfg
                ]
                : [
                    { ...baseCfg, bitrateMode: 'variable', latencyMode: 'realtime' },
                    { ...baseCfg, latencyMode: 'realtime' }
                ];
            for (let j = 0; j < tryList.length; j++) {
                try {
                    const res = await VideoEncoder.isConfigSupported(tryList[j]);
                    if (res && res.supported) {
                        videoConfig = res.config || tryList[j];
                        break;
                    }
                } catch (e) {}
            }
            if (videoConfig) break;
        }
        if (!videoConfig) return null;

        let audioConfig = null;
        let audioSampleRate = 48000;
        if (typeof window.AudioEncoder === 'function' && typeof window.AudioData === 'function') {
            const rates = [48000, 44100];
            const bitrates = Array.from(new Set([qualityCfg.audioBps, 128000, 192000, 96000]));
            outerA:
            for (let r = 0; r < rates.length; r++) {
                const sr = rates[r];
                for (let b = 0; b < bitrates.length; b++) {
                    const br = bitrates[b];
                    const aTries = [
                        { codec: 'mp4a.40.2', sampleRate: sr, numberOfChannels: 2, bitrate: br, aac: { format: 'aac' } },
                        { codec: 'mp4a.40.2', sampleRate: sr, numberOfChannels: 2, bitrate: br }
                    ];
                    for (let k = 0; k < aTries.length; k++) {
                        try {
                            const res = await AudioEncoder.isConfigSupported(aTries[k]);
                            if (res && res.supported) {
                                audioConfig = res.config || aTries[k];
                                audioSampleRate = audioConfig.sampleRate || sr;
                                break outerA;
                            }
                        } catch (e) {}
                    }
                }
            }
        }

        return { videoConfig, audioConfig, audioSampleRate };
    }

    let codecProbeSeq = 0;

    async function refreshCodecBanner() {
        if (!el.codecInfo) return;
        const mySeq = ++codecProbeSeq;
        const pref = el.outFormat ? el.outFormat.value : 'mp4';
        const qCfg = getExportQualityConfig();
        const dim = getTargetCanvasSize();
        const W = dim.w % 2 === 0 ? dim.w : dim.w + 1;
        const H = dim.h % 2 === 0 ? dim.h : dim.h + 1;

        if (pref !== 'webm') {
            const wcMp4 = await probeWebCodecsMp4Config(W, H, qCfg);
            if (mySeq !== codecProbeSeq) return;
            if (wcMp4 && wcMp4.videoConfig) {
                const audLbl = wcMp4.audioConfig ? 'H.264 + AAC' : 'H.264';
                el.codecInfo.textContent = '✓ Mode Sempurna Siap: MP4 (' + audLbl + ' · ' + qCfg.label + ' · Sinkron Audio/Video Akurat).';
                return;
            }
        }

        const supported = detectSupportedMimes();
        if (!supported.length || !canvas || typeof canvas.captureStream !== 'function') {
            el.codecInfo.textContent = '⚠️ Browser ini belum mendukung enkoder video. Gunakan Chrome, Edge, atau Safari terbaru.';
            return;
        }
        const chosen = pickExportCodec();
        if (pref === 'mp4' && chosen && chosen.ext !== 'mp4') {
            el.codecInfo.textContent = 'ℹ️ Browser ini belum mendukung enkoder MP4; hasil cadangan akan disimpan sebagai ' + chosen.label + ' · ' + qCfg.label + '.';
            return;
        }
        el.codecInfo.textContent = '✓ Siap render: ' + (chosen ? chosen.label : 'WebM') + ' · ' + qCfg.label + ' · Diproses langsung di perangkat Anda.';
    }

    function abortPendingExport() {
        if (!state.cancelExport) return false;
        state.isExporting = false;
        state.cancelExport = false;
        pauseAllDecks();
        updateAudioOutputMode();
        if (el.progressWrap) el.progressWrap.hidden = true;
        updateGlobalUi();
        toast('Render video dibatalkan.', 'error');
        drawStaticPreview();
        return true;
    }

    function presentExportResult(blob, ext, mime, formatLabel) {
        if (state.exportUrl) {
            URL.revokeObjectURL(state.exportUrl);
        }
        state.exportBlob = blob;
        state.exportMime = mime;
        state.exportUrl = URL.createObjectURL(blob);

        const safeBase = (el.outName.value || 'Video_Gabungan_SICIBU')
            .trim()
            .replace(/[^a-zA-Z0-9_\-\s]+/g, '')
            .replace(/\s+/g, '_') || 'Video_Gabungan_SICIBU';
        state.exportFileName = safeBase + '.' + ext;

        el.resultVideo.src = state.exportUrl;
        el.btnDownload.href = state.exportUrl;
        el.btnDownload.download = state.exportFileName;
        el.resultMeta.textContent = state.clips.length + ' klip · ' + formatTime(state.totalDuration) + ' · ' + formatBytes(blob.size) + ' · ' + formatLabel;
        el.resultWrap.hidden = false;
        try {
            el.resultWrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } catch (e) {}
    }

    async function renderOfflineTimelineAudio(sampleRate) {
        const OfflineCtx = window.OfflineAudioContext || window.webkitOfflineAudioContext;
        if (!OfflineCtx) return { ok: false, reason: 'unsupported' };

        await prepareAllClipAudioBuffers();
        let hasAnyAudio = false;
        for (let i = 0; i < state.segments.length; i++) {
            const entry = getClipAudioEntry(state.segments[i].clip);
            if (entry && entry.status === 'too_large') {
                return { ok: false, reason: 'too_large' };
            }
            if (entry && entry.status === 'ready' && entry.buffer && (state.segments[i].clip.volume ?? 100) > 0) {
                hasAnyAudio = true;
            }
        }
        if (!hasAnyAudio) {
            return { ok: true, hasAudio: false, buffer: null };
        }

        const totalSamples = Math.max(1024, Math.ceil(state.totalDuration * sampleRate));
        const offCtx = new OfflineCtx(2, totalSamples, sampleRate);
        const limiter = offCtx.createDynamicsCompressor();
        limiter.threshold.value = -1.5;
        limiter.knee.value = 6;
        limiter.ratio.value = 10;
        limiter.attack.value = 0.003;
        limiter.release.value = 0.1;
        limiter.connect(offCtx.destination);

        for (let i = 0; i < state.segments.length; i++) {
            const seg = state.segments[i];
            const entry = getClipAudioEntry(seg.clip);
            if (!entry || entry.status !== 'ready' || !entry.buffer) continue;

            const audioBuffer = entry.buffer;
            const clipOffset = seg.clip.trimStart || 0;
            const segDur = seg.end - seg.start;
            if (clipOffset >= audioBuffer.duration - 0.01 || segDur <= 0.01) continue;

            const safeDur = Math.min(segDur, Math.max(0.01, audioBuffer.duration - clipOffset));
            const targetGain = clamp((seg.clip.volume ?? 100) / 100, 0, 1.5);
            const fadeInDur = state.transType !== 'cut' ? (seg.transIn || 0) : 0;
            const nextSeg = state.segments[i + 1] || null;
            const fadeOutDur = (nextSeg && state.transType !== 'cut') ? (nextSeg.transIn || 0) : 0;
            const fadeInEnd = seg.start + fadeInDur;
            const fadeOutStart = nextSeg ? nextSeg.start : seg.end;

            const src = offCtx.createBufferSource();
            src.buffer = audioBuffer;
            const gainNode = offCtx.createGain();
            const g = gainNode.gain;

            g.setValueAtTime(fadeInDur > 0 ? 0 : targetGain, seg.start);
            if (fadeInDur > 0) {
                if (state.audioCrossfade) {
                    g.linearRampToValueAtTime(targetGain, fadeInEnd);
                } else {
                    g.setValueAtTime(targetGain, seg.start + fadeInDur * 0.5);
                }
            }
            if (fadeOutDur > 0) {
                if (state.audioCrossfade) {
                    g.setValueAtTime(targetGain, fadeOutStart);
                    g.linearRampToValueAtTime(0, seg.end);
                } else {
                    g.setValueAtTime(0, fadeOutStart + fadeOutDur * 0.5);
                }
            }

            src.connect(gainNode);
            gainNode.connect(limiter);
            src.start(seg.start, clipOffset, safeDur);
        }

        const rendered = await offCtx.startRendering();
        return { ok: true, hasAudio: true, buffer: rendered };
    }

    function waitNextVideoFrame(video, timeoutMs) {
        return new Promise((resolve) => {
            let done = false;
            const finish = (meta) => {
                if (done) return;
                done = true;
                clearTimeout(timer);
                resolve(meta);
            };
            const timer = setTimeout(() => {
                finish({ mediaTime: video ? video.currentTime : 0, fallback: true });
            }, timeoutMs || 220);

            if (video && typeof video.requestVideoFrameCallback === 'function') {
                try {
                    video.requestVideoFrameCallback((_now, meta) => {
                        finish({
                            mediaTime: (meta && Number.isFinite(meta.mediaTime)) ? meta.mediaTime : video.currentTime,
                            fallback: false
                        });
                    });
                } catch (e) {
                    requestAnimationFrame(() => finish({ mediaTime: video.currentTime, fallback: true }));
                }
            } else {
                requestAnimationFrame(() => finish({ mediaTime: video ? video.currentTime : 0, fallback: true }));
            }
        });
    }

    async function exportViaWebCodecsMp4(mp4Support, qualityCfg) {
        const fps = qualityCfg.fps;
        const W = canvas.width;
        const H = canvas.height;
        const audioSampleRate = mp4Support.audioSampleRate || 48000;
        const frameDurUs = Math.round(1000000 / fps);
        const minFrameStepSec = fps >= 50 ? 0.013 : (1 / fps) * 0.78;
        const exportRate = (W * H > 921600 || fps >= 50) ? 0.5 : (W * H >= 921600 ? 0.75 : 1.0);

        el.progressLabel.textContent = 'Menyiapkan trek audio & video MP4...';
        el.progressPct.textContent = '3%';
        el.progressFill.style.width = '3%';

        const audioRes = await renderOfflineTimelineAudio(audioSampleRate);
        if (!audioRes.ok) return 'fallback';
        if (audioRes.hasAudio && !mp4Support.audioConfig) return 'fallback';
        if (abortPendingExport()) return 'cancelled';

        const muxer = window.SVMp4Muxer.createMuxer({
            width: W,
            height: H,
            fps,
            sampleRate: audioSampleRate,
            channels: 2,
            audioBitrate: qualityCfg.audioBps
        });

        let encoderErr = null;

        if (audioRes.hasAudio && audioRes.buffer && mp4Support.audioConfig) {
            el.progressLabel.textContent = 'Mengompres audio stereo AAC...';
            el.progressPct.textContent = '7%';
            el.progressFill.style.width = '7%';

            const aEnc = new AudioEncoder({
                output: (chunk, meta) => muxer.addAudioChunk(chunk, meta),
                error: (err) => { encoderErr = err; }
            });
            aEnc.configure(mp4Support.audioConfig);

            const ab = audioRes.buffer;
            const ch0 = ab.getChannelData(0);
            const ch1 = ab.numberOfChannels > 1 ? ab.getChannelData(1) : ch0;
            const blockSize = 1024;
            const totalSmp = ab.length;

            for (let off = 0; off < totalSmp; off += blockSize) {
                if (encoderErr || state.cancelExport) break;
                const count = Math.min(blockSize, totalSmp - off);
                const planar = new Float32Array(count * 2);
                planar.set(ch0.subarray(off, off + count), 0);
                planar.set(ch1.subarray(off, off + count), count);

                const ad = new AudioData({
                    format: 'f32-planar',
                    sampleRate: audioSampleRate,
                    numberOfFrames: count,
                    numberOfChannels: 2,
                    timestamp: Math.round((off / audioSampleRate) * 1000000),
                    data: planar
                });
                aEnc.encode(ad);
                ad.close();

                if (aEnc.encodeQueueSize > 16) {
                    while (aEnc.encodeQueueSize > 6 && !encoderErr && !state.cancelExport) {
                        await sleepMs(6);
                    }
                }
            }

            if (!encoderErr && !state.cancelExport) {
                await aEnc.flush();
            }
            try { aEnc.close(); } catch (e) {}
            if (encoderErr) throw encoderErr;
            if (abortPendingExport()) return 'cancelled';
        }

        const vEnc = new VideoEncoder({
            output: (chunk, meta) => muxer.addVideoChunk(chunk, meta),
            error: (err) => { encoderErr = err; }
        });
        vEnc.configure(mp4Support.videoConfig);

        const encodeCanvasFrame = (tlTimeSec, isKey) => {
            drawCanvasScene(tlTimeSec, false);
            const vf = new VideoFrame(canvas, {
                timestamp: Math.round(tlTimeSec * 1000000),
                duration: frameDurUs
            });
            try {
                vEnc.encode(vf, { keyFrame: isKey });
            } finally {
                vf.close();
            }
        };

        try {
            decks.forEach((d) => {
                d.video.pause();
                d.video.muted = true;
                d.video.volume = 0;
                d.video.preservesPitch = false;
                d.video.playbackRate = exportRate;
            });

            el.progressLabel.textContent = 'Memuat klip pertama untuk render MP4...';
            await loadClipOnDeck(decks[0], state.segments[0].clip, state.segments[0].clip.trimStart);
            if (state.segments.length > 1) {
                await loadClipOnDeck(decks[1], state.segments[1].clip, state.segments[1].clip.trimStart);
            }
            if (abortPendingExport()) return 'cancelled';

            let curIdx = 0;
            let curSeg = state.segments[0];
            let curDeck = decks[0];
            let otherDeck = decks[1];
            let nxtPlaying = false;
            let segJustSwitched = false;
            let lastEncodedT = 0;
            let lastKeyT = 0;
            let frameCount = 1;
            let stallCount = 0;

            state.playTime = 0;
            encodeCanvasFrame(0, true);

            curDeck.video.muted = true;
            curDeck.video.playbackRate = exportRate;
            curDeck.video.play().catch(() => {});

            while (curIdx < state.segments.length && !state.cancelExport && !encoderErr) {
                const meta = await waitNextVideoFrame(curDeck.video, 240);
                if (state.cancelExport || encoderErr) break;

                if (curDeck.video.readyState < 2) {
                    await waitVideoEvent(curDeck.video, 'canplay', 1200);
                    continue;
                }

                const localTime = Math.max(
                    (meta && Number.isFinite(meta.mediaTime)) ? meta.mediaTime : 0,
                    curDeck.video.currentTime || 0
                );
                const nearClipEnd = localTime >= curSeg.clip.trimEnd - 0.012 || curDeck.video.ended;

                if (nearClipEnd) {
                    curDeck.video.pause();
                    curIdx++;
                    if (curIdx >= state.segments.length) break;

                    curSeg = state.segments[curIdx];
                    curDeck = decks[curIdx % 2];
                    otherDeck = decks[(curIdx + 1) % 2];
                    nxtPlaying = false;
                    segJustSwitched = true;
                    stallCount = 0;

                    if (curDeck.clipId !== curSeg.clip.id || curDeck.video.readyState < 2) {
                        await loadClipOnDeck(curDeck, curSeg.clip, curSeg.clip.trimStart);
                    }
                    if (state.cancelExport || encoderErr) break;

                    const curSpanT = curSeg.start + (curDeck.video.currentTime - curSeg.clip.trimStart);
                    if (lastEncodedT - curSpanT > 0.14) {
                        const seekLocal = clamp(
                            curSeg.clip.trimStart + (lastEncodedT - curSeg.start),
                            curSeg.clip.trimStart,
                            Math.max(curSeg.clip.trimStart, curSeg.clip.trimEnd - 0.05)
                        );
                        try {
                            curDeck.video.currentTime = seekLocal;
                            await waitVideoEvent(curDeck.video, 'seeked', 900);
                        } catch (e) {}
                    }

                    curDeck.video.muted = true;
                    curDeck.video.playbackRate = exportRate;
                    if (curDeck.video.paused) {
                        curDeck.video.play().catch(() => {});
                    }
                    continue;
                }

                let t = curSeg.start + (localTime - curSeg.clip.trimStart);

                if (t <= lastEncodedT) {
                    stallCount++;
                    if (curDeck.video.paused && !curDeck.video.ended) {
                        curDeck.video.play().catch(() => {});
                    }
                    if (meta && meta.fallback && stallCount >= 4) {
                        // Jika browser tab ter-throttle/background, majukan langkah halus
                        t = Math.min(state.totalDuration, lastEncodedT + (1 / fps));
                        stallCount = 0;
                    } else {
                        continue;
                    }
                } else {
                    stallCount = 0;
                }

                if ((t - lastEncodedT) < minFrameStepSec && !segJustSwitched) {
                    continue;
                }

                t = Math.min(state.totalDuration, Math.max(t, lastEncodedT + 0.001));
                if (t >= state.totalDuration - 0.004) break;
                state.playTime = t;

                const active = getActiveStateAt(t);
                const nxt = active.incoming;
                if (nxt) {
                    const nxtDeck = decks[nxt.index % 2];
                    const nxtTarget = clamp(nxt.clip.trimStart + (t - nxt.start), nxt.clip.trimStart, nxt.clip.trimEnd);
                    if (nxtDeck.clipId !== nxt.clip.id || nxtDeck.video.readyState < 2) {
                        curDeck.video.pause();
                        await loadClipOnDeck(nxtDeck, nxt.clip, nxtTarget);
                        if (state.cancelExport || encoderErr) break;
                        curDeck.video.play().catch(() => {});
                    }
                    if (!nxtPlaying) {
                        nxtDeck.video.muted = true;
                        nxtDeck.video.playbackRate = exportRate;
                        nxtDeck.video.play().catch(() => {});
                        nxtPlaying = true;
                    }
                } else {
                    if (!otherDeck.video.paused) otherDeck.video.pause();
                    const upcoming = state.segments[curSeg.index + 1];
                    if (upcoming && otherDeck.clipId !== upcoming.clip.id && !otherDeck.loadingPromise) {
                        loadClipOnDeck(otherDeck, upcoming.clip, upcoming.clip.trimStart);
                    }
                }

                // Backpressure halus: perlambat playbackRate sebentar tanpa pause decoder
                if (vEnc.encodeQueueSize >= 4) {
                    curDeck.video.playbackRate = 0.25;
                    if (nxtPlaying && otherDeck && !otherDeck.video.paused) otherDeck.video.playbackRate = 0.25;
                    while (vEnc.encodeQueueSize > 2 && !encoderErr && !state.cancelExport) {
                        await sleepMs(8);
                    }
                    curDeck.video.playbackRate = exportRate;
                    if (nxtPlaying && otherDeck && !otherDeck.video.paused) otherDeck.video.playbackRate = exportRate;
                }

                if (state.cancelExport || encoderErr) break;

                const needKey = segJustSwitched || (t - lastKeyT) >= 2.0;
                encodeCanvasFrame(t, needKey);
                lastEncodedT = t;
                if (needKey) lastKeyT = t;
                segJustSwitched = false;
                frameCount++;

                if (frameCount % 4 === 0) {
                    const pct = state.totalDuration > 0
                        ? Math.min(96, 10 + Math.round((t / state.totalDuration) * 86))
                        : 50;
                    el.progressLabel.textContent = 'Merender MP4 klip ' + (curSeg.index + 1) + ' dari ' + state.clips.length + '...';
                    el.progressPct.textContent = pct + '%';
                    el.progressFill.style.width = pct + '%';
                    el.progressSub.textContent = frameCount + ' frame mulus · ' + formatTime(t) + ' / ' + formatTime(state.totalDuration);
                    updatePlaybackUi();
                }
            }

            if (abortPendingExport()) return 'cancelled';
            if (encoderErr) throw encoderErr;

            if (state.totalDuration - lastEncodedT > 0.02) {
                encodeCanvasFrame(state.totalDuration, false);
            }

            el.progressLabel.textContent = 'Menyusun struktur file MP4 Fast-Start...';
            el.progressPct.textContent = '98%';
            el.progressFill.style.width = '98%';

            await vEnc.flush();
            if (encoderErr) throw encoderErr;

            const result = muxer.finalize();
            state.isExporting = false;
            pauseAllDecks();
            updateAudioOutputMode();
            el.progressWrap.hidden = true;
            updateGlobalUi();

            presentExportResult(result.blob, 'mp4', 'video/mp4', 'MP4 (' + qualityCfg.label + ')');
            toast('Video MP4 selesai dengan hasil mulus!', 'success');
            return 'done';
        } finally {
            try { vEnc.close(); } catch (e) {}
            decks.forEach((d) => {
                try {
                    d.video.pause();
                    d.video.playbackRate = 1.0;
                    d.video.muted = false;
                    d.video.volume = 1;
                } catch (e) {}
                setDeckGain(d, 0);
            });
        }
    }

    async function startExport() {
        if (!state.segments.length || state.isExporting) return;
        const qualityCfg = getExportQualityConfig();
        state.resolution = qualityCfg.res;
        state.outFps = qualityCfg.fps;
        if (el.resolution) el.resolution.value = String(qualityCfg.res);

        stopPlayback(false);
        if (state.isListeningSpeech) {
            stopSpeechCaptions();
        }
        ensureAudioGraph();
        syncCanvasDimensions();

        const pref = el.outFormat ? el.outFormat.value : 'mp4';
        const W = canvas.width;
        const H = canvas.height;

        if (pref !== 'webm') {
            const mp4Support = await probeWebCodecsMp4Config(W, H, qualityCfg);
            if (mp4Support && mp4Support.videoConfig) {
                state.isExporting = true;
                state.cancelExport = false;
                state.playTime = 0;
                updateAudioOutputMode();
                updateGlobalUi();

                el.resultWrap.hidden = true;
                el.progressWrap.hidden = false;
                el.progressFill.style.width = '1%';
                el.progressPct.textContent = '1%';

                try {
                    const wcRes = await exportViaWebCodecsMp4(mp4Support, qualityCfg);
                    if (wcRes === 'done' || wcRes === 'cancelled') return;
                } catch (err) {
                    if (state.cancelExport) {
                        abortPendingExport();
                        return;
                    }
                    state.isExporting = false;
                    updateGlobalUi();
                }
            }
        }

        const chosen = pickExportCodec();
        if (!chosen || !canvas || typeof canvas.captureStream !== 'function') {
            el.progressWrap.hidden = true;
            state.isExporting = false;
            updateGlobalUi();
            toast('Browser tidak mendukung perekaman video.', 'error');
            return;
        }
        if (pref === 'mp4' && chosen.ext !== 'mp4') {
            toast('Enkoder MP4 tidak tersedia di browser ini; merender sebagai ' + chosen.label + '.', 'info');
        }

        state.isExporting = true;
        state.cancelExport = false;
        state.playTime = 0;
        updateAudioOutputMode();
        updateGlobalUi();

        el.resultWrap.hidden = true;
        el.progressWrap.hidden = false;
        el.progressFill.style.width = '0%';
        el.progressPct.textContent = '0%';
        el.progressLabel.textContent = 'Menyiapkan audio & klip pertama...';

        await ensureAudioGraphReady();
        await prepareAllClipAudioBuffers();
        if (abortPendingExport()) return;
        updateAudioOutputMode();

        // Muat klip 1 lebih dulu supaya frame awal tajam tanpa hitam
        await loadClipOnDeck(decks[0], state.segments[0].clip, state.segments[0].clip.trimStart);
        if (state.segments.length > 1) {
            await loadClipOnDeck(decks[1], state.segments[1].clip, state.segments[1].clip.trimStart);
        }
        if (abortPendingExport()) return;
        drawCanvasScene(0, false);

        const canvasStream = canvas.captureStream(qualityCfg.fps);
        const tracks = [...canvasStream.getVideoTracks()];
        if (audio.mediaDest && audio.mediaDest.stream) {
            audio.mediaDest.stream.getAudioTracks().forEach((tr) => tracks.push(tr));
        }
        const combinedStream = new MediaStream(tracks);

        const chunks = [];
        let recorder;
        try {
            recorder = new MediaRecorder(combinedStream, {
                mimeType: chosen.mime,
                videoBitsPerSecond: qualityCfg.videoBps,
                audioBitsPerSecond: qualityCfg.audioBps
            });
        } catch (e) {
            recorder = new MediaRecorder(combinedStream);
        }
        state.recorder = recorder;
        const mimeBase = chosen.mime.split(';')[0] || ('video/' + chosen.ext);

        recorder.ondataavailable = (ev) => {
            if (ev.data && ev.data.size > 0) {
                chunks.push(ev.data);
            }
        };

        recorder.onstop = () => {
            state.isExporting = false;
            stopLoop();
            pauseAllDecks();
            updateAudioOutputMode();

            try {
                canvasStream.getTracks().forEach((t) => t.stop());
            } catch (e) {}

            el.progressWrap.hidden = true;
            updateGlobalUi();

            if (state.cancelExport) {
                state.cancelExport = false;
                toast('Render video dibatalkan.', 'error');
                drawStaticPreview();
                return;
            }

            if (!chunks.length) {
                toast('Gagal membentuk file video. Coba ulangi render.', 'error');
                return;
            }

            const blob = new Blob(chunks, { type: mimeBase });
            presentExportResult(blob, chosen.ext, mimeBase, chosen.ext.toUpperCase() + ' · ' + qualityCfg.label);
            toast('Video selesai digabungkan!', 'success');
        };

        await ensureAudioGraphReady();
        if (abortPendingExport()) return;
        updateAudioOutputMode();
        recorder.start(400);
        scheduleTimelineBufferAudio(0);
        state.lastRenderTick = performance.now();
        runPlaybackTick();
    }

    function finishExportRecording() {
        if (state.recorder && state.recorder.state !== 'inactive') {
            el.progressLabel.textContent = 'Menyelesaikan file video...';
            el.progressPct.textContent = '100%';
            el.progressFill.style.width = '100%';
            try {
                state.recorder.stop();
            } catch (e) {}
        }
    }

    function cancelExport() {
        if (!state.isExporting) return;
        state.cancelExport = true;
        if (state.recorder && state.recorder.state !== 'inactive') {
            try {
                state.recorder.stop();
            } catch (e) {}
        }
    }

    /* ==================== INTERAKSI UI & RENDER DAFTAR ==================== */
    function renderClipList() {
        if (!el.clipList) return;
        if (!state.clips.length) {
            el.clipList.innerHTML = '<div class="sv-empty-list">Belum ada klip. Tambahkan minimal 1 video untuk mengedit atau 2+ video untuk menyambung.</div>';
            return;
        }

        const html = state.clips.map((c, idx) => {
            const eff = Math.max(0.2, (c.trimEnd || c.duration) - (c.trimStart || 0));
            const activeCls = c.id === state.selectedId ? ' active' : '';
            const thumbHtml = c.thumb
                ? '<img src="' + c.thumb + '" alt="">'
                : '<span>🎞️</span>';
            const stamp = formatClipStamp(c.lastModified);
            return (
                '<div class="sv-clip-item' + activeCls + '" draggable="true" data-clip-id="' + escapeHtml(c.id) + '" data-idx="' + idx + '">'
                + '<div class="sv-clip-thumb">' + thumbHtml + '<span class="sv-clip-num">#' + (idx + 1) + '</span></div>'
                + '<div class="sv-clip-meta">'
                + '<div class="sv-clip-name" title="' + escapeHtml(c.name) + '">' + escapeHtml(c.name) + '</div>'
                + '<div class="sv-clip-sub">' + formatTime(eff) + ' (' + eff.toFixed(1) + 'd) · ' + c.width + '×' + c.height + (stamp ? ' · ' + stamp : '') + (c.ready ? '' : ' · memuat...') + '</div>'
                + '</div>'
                + '<div class="sv-clip-ops">'
                + '<label class="sv-order-wrap" title="Ketik angka urutan (1–' + state.clips.length + ') lalu tekan Enter">'
                + '<span>#</span>'
                + '<input type="number" class="sv-order-num" min="1" max="' + state.clips.length + '" value="' + (idx + 1) + '" inputmode="numeric" aria-label="Urutan klip #' + (idx + 1) + '"' + (state.isExporting ? ' disabled' : '') + '>'
                + '</label>'
                + '<button type="button" class="sv-op-btn" data-act="pos" title="Atur posisi &amp; potong klip">📐</button>'
                + '<button type="button" class="sv-op-btn" data-act="dup" title="Duplikat klip">📋</button>'
                + '<button type="button" class="sv-op-btn del" data-act="del" title="Hapus klip">✕</button>'
                + '</div>'
                + '</div>'
            );
        }).join('');

        el.clipList.innerHTML = html;
        bindClipRowEvents();
    }

    let dragSrcIndex = -1;

    function bindClipRowEvents() {
        el.clipList.querySelectorAll('.sv-clip-item').forEach((row) => {
            const clipId = row.getAttribute('data-clip-id');
            const idx = Number(row.getAttribute('data-idx'));

            row.addEventListener('click', (ev) => {
                if (ev.target.closest('.sv-order-wrap')) {
                    ev.stopPropagation();
                    return;
                }
                const btn = ev.target.closest('.sv-op-btn');
                if (btn) {
                    ev.stopPropagation();
                    handleClipAction(btn.getAttribute('data-act'), idx);
                    return;
                }
                selectClipById(clipId, true);
            });

            const orderInp = row.querySelector('.sv-order-num');
            if (orderInp) {
                let applied = false;
                const applyOrder = () => {
                    if (applied || state.isExporting) return;
                    const parsed = parseInt(orderInp.value, 10);
                    if (!Number.isFinite(parsed)) {
                        orderInp.value = String(idx + 1);
                        return;
                    }
                    const targetIdx = clamp(parsed - 1, 0, Math.max(0, state.clips.length - 1));
                    if (targetIdx === idx) {
                        orderInp.value = String(idx + 1);
                        return;
                    }
                    applied = true;
                    moveClip(idx, targetIdx);
                };

                orderInp.addEventListener('click', (ev) => ev.stopPropagation());
                orderInp.addEventListener('focus', () => {
                    row.setAttribute('draggable', 'false');
                    try { orderInp.select(); } catch (e) {}
                });
                orderInp.addEventListener('keydown', (ev) => {
                    if (ev.key === 'Enter') {
                        ev.preventDefault();
                        applyOrder();
                    } else if (ev.key === 'Escape') {
                        orderInp.value = String(idx + 1);
                        orderInp.blur();
                    }
                });
                orderInp.addEventListener('change', applyOrder);
                orderInp.addEventListener('blur', () => {
                    row.setAttribute('draggable', 'true');
                    applyOrder();
                });
            }

            row.addEventListener('dragstart', (ev) => {
                dragSrcIndex = idx;
                row.classList.add('dragging');
                if (ev.dataTransfer) {
                    ev.dataTransfer.effectAllowed = 'move';
                    ev.dataTransfer.setData('text/plain', String(idx));
                }
            });

            row.addEventListener('dragend', () => {
                row.classList.remove('dragging');
                dragSrcIndex = -1;
            });

            row.addEventListener('dragover', (ev) => {
                ev.preventDefault();
                if (ev.dataTransfer) ev.dataTransfer.dropEffect = 'move';
            });

            row.addEventListener('drop', (ev) => {
                ev.preventDefault();
                if (dragSrcIndex < 0 || dragSrcIndex === idx) return;
                moveClip(dragSrcIndex, idx);
            });
        });
    }

    function moveClip(fromIdx, toIdx) {
        if (fromIdx < 0 || toIdx < 0 || fromIdx >= state.clips.length || toIdx >= state.clips.length) return;
        const [item] = state.clips.splice(fromIdx, 1);
        state.clips.splice(toIdx, 0, item);
        stopPlayback(false);
        rebuildTimeline();
        renderClipList();
        jumpToClipStart(item.id);
    }

    function duplicateClip(idx) {
        const src = state.clips[idx];
        if (!src) return;
        const url = URL.createObjectURL(src.file);
        const clone = Object.assign({}, src, {
            id: makeId(),
            url,
            name: src.name + ' (Salinan)'
        });
        state.clips.splice(idx + 1, 0, clone);
        state.selectedId = clone.id;
        rebuildTimeline();
        renderClipList();
        syncTransformUi();
        drawStaticPreview();
        toast('Klip diduplikat.', 'success');
    }

    function deleteClip(idx) {
        const removed = state.clips[idx];
        if (!removed) return;
        stopPlayback(false);
        state.clips.splice(idx, 1);
        try {
            URL.revokeObjectURL(removed.url);
        } catch (e) {}

        if (state.selectedId === removed.id) {
            state.selectedId = state.clips[Math.min(idx, state.clips.length - 1)]?.id || null;
        }
        rebuildTimeline();
        renderClipList();
        syncTransformUi();
        updateGlobalUi();
        drawStaticPreview();
    }

    function switchStudioTab(tabName) {
        document.querySelectorAll('.sv-dock-tab[data-sv-tab]').forEach((btn) => {
            const active = btn.getAttribute('data-sv-tab') === tabName;
            btn.classList.toggle('active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        document.querySelectorAll('.sv-dock-panel[data-sv-panel]').forEach((panel) => {
            panel.hidden = panel.getAttribute('data-sv-panel') !== tabName;
        });
    }

    document.querySelectorAll('.sv-dock-tab[data-sv-tab]').forEach((btn) => {
        btn.addEventListener('click', () => {
            switchStudioTab(btn.getAttribute('data-sv-tab') || 'clips');
        });
    });

    function handleClipAction(act, idx) {
        if (state.isExporting) return;
        if (act === 'pos') {
            const targetClip = state.clips[idx];
            if (targetClip) {
                selectClipById(targetClip.id, true);
                switchStudioTab('position');
            }
            return;
        }
        if (act === 'up') moveClip(idx, idx - 1);
        else if (act === 'down') moveClip(idx, idx + 1);
        else if (act === 'dup') duplicateClip(idx);
        else if (act === 'del') deleteClip(idx);
    }

    function jumpToClipStart(clipId) {
        const seg = state.segments.find((s) => s.clip.id === clipId);
        if (seg) {
            state.playTime = seg.start + (seg.transIn > 0 ? Math.min(0.05, seg.transIn) : 0);
        }
        drawStaticPreview();
        updatePlaybackUi();
        updateHud();
    }

    function selectClipById(clipId, jumpToClip) {
        state.selectedId = clipId;
        renderClipList();
        syncTransformUi();
        if (jumpToClip && !state.isPlaying && !state.isExporting) {
            jumpToClipStart(clipId);
        } else {
            updateHud();
        }
    }

    function syncTransformUi() {
        const c = getSelectedClip();
        const disabled = !c || state.isExporting;

        [
            el.btnApplyAllPos, el.btnResetPos, el.chkBlurBg,
            el.rangeX, el.rangeY, el.rangeZoom, el.rangeVol,
            el.btnRotate90, el.btnFlipH, el.btnFlipV,
            el.trimStart, el.trimEnd
        ].forEach((node) => {
            if (node) node.disabled = disabled;
        });
        fitButtons.forEach((b) => { b.disabled = disabled; });

        if (!c) {
            el.activeClipTitle.textContent = 'Belum ada klip aktif dipilih.';
            el.rangeX.value = 0; el.valX.textContent = '0%';
            el.rangeY.value = 0; el.valY.textContent = '0%';
            el.rangeZoom.value = 100; el.valZoom.textContent = '100%';
            el.rangeVol.value = 100; el.valVol.textContent = '100%';
            el.valRotate.textContent = '0°';
            el.trimStart.value = 0;
            el.trimEnd.value = 0;
            el.clipEffDur.textContent = '0.0 dtk';
            el.btnFlipH.classList.remove('active');
            el.btnFlipV.classList.remove('active');
            return;
        }

        const idx = state.clips.findIndex((item) => item.id === c.id);
        el.activeClipTitle.textContent = 'Mengedit Klip #' + (idx + 1) + ': ' + c.name;
        el.rangeX.value = Math.round(c.x);
        el.valX.textContent = Math.round(c.x) + '%';
        el.rangeY.value = Math.round(c.y);
        el.valY.textContent = Math.round(c.y) + '%';
        el.rangeZoom.value = Math.round(c.zoom);
        el.valZoom.textContent = Math.round(c.zoom) + '%';
        el.rangeVol.value = Math.round(c.volume);
        el.valVol.textContent = Math.round(c.volume) + '%';
        el.valRotate.textContent = c.rotate + '°';
        el.chkBlurBg.checked = Boolean(c.blurBg);
        el.btnFlipH.classList.toggle('active', Boolean(c.flipH));
        el.btnFlipV.classList.toggle('active', Boolean(c.flipV));

        fitButtons.forEach((b) => {
            b.classList.toggle('active', b.getAttribute('data-fit') === c.fit);
        });

        el.trimStart.max = Math.max(0, c.duration - 0.2).toFixed(1);
        el.trimEnd.max = c.duration.toFixed(1);
        el.trimStart.value = Number(c.trimStart || 0).toFixed(1);
        el.trimEnd.value = Number(c.trimEnd || c.duration).toFixed(1);
        const eff = Math.max(0.2, (c.trimEnd || c.duration) - (c.trimStart || 0));
        el.clipEffDur.textContent = eff.toFixed(1) + ' dtk';
        updateHud();
    }

    function updateHud() {
        const hasClips = state.clips.length > 0;
        if (el.stageEmpty) el.stageEmpty.hidden = hasClips;
        if (el.stageHud) el.stageHud.hidden = !hasClips;
        if (!hasClips) return;

        const c = getSelectedClip();
        if (!c) return;
        const idx = state.clips.findIndex((item) => item.id === c.id);
        el.hudClip.textContent = 'Klip #' + (idx + 1) + ' / ' + state.clips.length;
        el.hudPos.textContent = 'X:' + Math.round(c.x) + '% · Y:' + Math.round(c.y) + '% · ' + Math.round(c.zoom) + '% · ' + c.rotate + '°';
    }

    function updateStatsUi() {
        if (el.statClips) el.statClips.textContent = state.clips.length + ' Klip';
        if (el.statDur) el.statDur.textContent = formatTime(state.totalDuration);
        if (el.tabBadgeClips) el.tabBadgeClips.textContent = String(state.clips.length);
        if (el.tabBadgeCaps) el.tabBadgeCaps.textContent = String(state.captions.length);
    }

    function updatePlaybackUi() {
        const has = state.segments.length > 0;
        if (el.btnPlayPause) {
            el.btnPlayPause.disabled = !has || state.isExporting;
            el.btnPlayPause.textContent = state.isPlaying ? '❚❚ Jeda' : '▶ Putar Semua';
        }
        if (el.btnRestart) el.btnRestart.disabled = !has || state.isExporting;
        if (el.scrubber) {
            el.scrubber.disabled = !has || state.isExporting;
            el.scrubber.value = state.totalDuration > 0
                ? String(Math.round((state.playTime / state.totalDuration) * 1000))
                : '0';
        }
        if (el.timeLabel) {
            el.timeLabel.textContent = formatTime(state.playTime) + ' / ' + formatTime(state.totalDuration);
        }
        updateActiveCaptionHighlight(state.playTime);
    }

    function updateGlobalUi() {
        const has = state.clips.length > 0;
        const hasCaps = state.captions.length > 0;
        const busyCap = state.isTranscribingAi || state.isDetectingSpeech;
        if (el.sortMode) el.sortMode.disabled = state.clips.length < 2 || state.isExporting;
        if (el.btnSortApply) el.btnSortApply.disabled = state.clips.length < 2 || state.isExporting;
        if (el.btnReverseOrder) el.btnReverseOrder.disabled = state.clips.length < 2 || state.isExporting;
        if (el.btnClearAll) el.btnClearAll.disabled = !has || state.isExporting || busyCap;
        if (el.clipList) {
            el.clipList.querySelectorAll('.sv-order-num').forEach((inp) => {
                inp.disabled = state.isExporting;
            });
        }
        if (el.btnExport) el.btnExport.disabled = !has || state.isExporting || busyCap;
        if (el.btnCancelExport) el.btnCancelExport.hidden = !state.isExporting;
        if (el.btnPickFiles) el.btnPickFiles.disabled = state.isExporting;
        if (el.btnPickCam) el.btnPickCam.disabled = state.isExporting;
        if (el.btnCapDetectAudio) el.btnCapDetectAudio.disabled = !has || state.isExporting || busyCap;
        if (el.btnCapAiTranscribe) el.btnCapAiTranscribe.disabled = !has || state.isExporting || busyCap;
        if (el.btnCapExportSrt) el.btnCapExportSrt.disabled = !hasCaps;
        if (el.btnCapClear) el.btnCapClear.disabled = !hasCaps || state.isExporting || busyCap;
        updateStatsUi();
        updatePlaybackUi();
        updateHud();
    }

    /* ==================== EVENT LISTENERS ==================== */
    // Panduan lipat
    if (el.btnGuide && el.guideBox) {
        el.btnGuide.addEventListener('click', () => {
            const open = el.guideBox.hidden;
            el.guideBox.hidden = !open;
            el.btnGuide.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    // Upload file & kamera
    if (el.btnPickFiles && el.inputFiles) {
        el.btnPickFiles.addEventListener('click', (e) => {
            e.stopPropagation();
            el.inputFiles.click();
        });
        el.inputFiles.addEventListener('change', (e) => {
            addVideoFiles(e.target.files);
            e.target.value = '';
        });
    }

    if (el.btnPickCam && el.inputCam) {
        el.btnPickCam.addEventListener('click', (e) => {
            e.stopPropagation();
            el.inputCam.click();
        });
        el.inputCam.addEventListener('change', (e) => {
            addVideoFiles(e.target.files);
            e.target.value = '';
        });
    }

    if (el.dropzone) {
        el.dropzone.addEventListener('click', (e) => {
            if (e.target.closest('button')) return;
            if (el.inputFiles && !state.isExporting) el.inputFiles.click();
        });
        el.dropzone.addEventListener('dragover', (e) => {
            e.preventDefault();
            el.dropzone.classList.add('drag-over');
        });
        el.dropzone.addEventListener('dragleave', () => {
            el.dropzone.classList.remove('drag-over');
        });
        el.dropzone.addEventListener('drop', (e) => {
            e.preventDefault();
            el.dropzone.classList.remove('drag-over');
            if (!state.isExporting && e.dataTransfer && e.dataTransfer.files) {
                addVideoFiles(e.dataTransfer.files);
            }
        });
    }

    function extractLeadNumber(name) {
        const clean = String(name || '').replace(/\.[a-z0-9]{2,5}$/i, '');
        const m = clean.match(/\d+/);
        return m ? parseInt(m[0], 10) : Number.POSITIVE_INFINITY;
    }

    function applyClipSort(mode) {
        if (state.clips.length < 2 || state.isExporting) return;
        stopPlayback(false);

        const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });
        const clipDur = (c) => Math.max(0.2, (c.trimEnd || c.duration || 0) - (c.trimStart || 0));
        const clipTime = (c) => Number(c.lastModified) || 0;
        const clipSize = (c) => Number(c.size) || 0;
        const tieBreak = (a, b) => collator.compare(a.name || '', b.name || '') || ((a.addedSeq || 0) - (b.addedSeq || 0));

        let label = 'Nama & Angka (A → Z)';
        switch (mode) {
            case 'time_asc':
                state.clips.sort((a, b) => (clipTime(a) - clipTime(b)) || tieBreak(a, b));
                label = 'Waktu File (Terlama → Terbaru)';
                break;
            case 'time_desc':
                state.clips.sort((a, b) => (clipTime(b) - clipTime(a)) || tieBreak(a, b));
                label = 'Waktu File (Terbaru → Terlama)';
                break;
            case 'number_asc':
                state.clips.sort((a, b) => (extractLeadNumber(a.name) - extractLeadNumber(b.name)) || tieBreak(a, b));
                label = 'Angka di Nama File (1, 2, 10...)';
                break;
            case 'name_desc':
                state.clips.sort((a, b) => collator.compare(b.name || '', a.name || '') || ((a.addedSeq || 0) - (b.addedSeq || 0)));
                label = 'Nama File (Z → A)';
                break;
            case 'dur_asc':
                state.clips.sort((a, b) => (clipDur(a) - clipDur(b)) || tieBreak(a, b));
                label = 'Durasi (Pendek → Panjang)';
                break;
            case 'dur_desc':
                state.clips.sort((a, b) => (clipDur(b) - clipDur(a)) || tieBreak(a, b));
                label = 'Durasi (Panjang → Pendek)';
                break;
            case 'size_asc':
                state.clips.sort((a, b) => (clipSize(a) - clipSize(b)) || tieBreak(a, b));
                label = 'Ukuran File (Kecil → Besar)';
                break;
            case 'size_desc':
                state.clips.sort((a, b) => (clipSize(b) - clipSize(a)) || tieBreak(a, b));
                label = 'Ukuran File (Besar → Kecil)';
                break;
            case 'name_asc':
            default:
                state.clips.sort((a, b) => tieBreak(a, b));
                break;
        }

        rebuildTimeline();
        renderClipList();
        syncTransformUi();
        drawStaticPreview();
        toast('Daftar klip diurutkan: ' + label, 'success');
    }

    el.sortMode?.addEventListener('change', () => {
        if (el.sortMode) applyClipSort(el.sortMode.value);
    });
    el.btnSortApply?.addEventListener('click', () => {
        applyClipSort(el.sortMode ? el.sortMode.value : 'name_asc');
    });
    el.btnReverseOrder?.addEventListener('click', () => {
        if (state.clips.length < 2 || state.isExporting) return;
        stopPlayback(false);
        state.clips.reverse();
        rebuildTimeline();
        renderClipList();
        syncTransformUi();
        drawStaticPreview();
        toast('Urutan daftar klip dibalik.', 'success');
    });

    if (el.btnClearAll) {
        el.btnClearAll.addEventListener('click', () => {
            if (!state.clips.length || state.isExporting) return;
            if (!confirm('Hapus semua klip dari daftar studio ini?')) return;
            stopPlayback(false);
            decks.forEach((d) => {
                d.clipId = null;
                try {
                    d.video.removeAttribute('src');
                    d.video.load();
                } catch (err) {}
            });
            state.clips.forEach((c) => {
                try { URL.revokeObjectURL(c.url); } catch (e) {}
            });
            state.clips = [];
            state.selectedId = null;
            rebuildTimeline();
            renderClipList();
            syncTransformUi();
            updateGlobalUi();
            drawStaticPreview();
        });
    }

    // Pengaturan Stage
    el.aspectRatio?.addEventListener('change', () => {
        state.aspect = el.aspectRatio.value;
        drawStaticPreview();
        refreshCodecBanner();
    });
    el.resolution?.addEventListener('change', () => {
        state.resolution = Number(el.resolution.value) || 720;
        if (state.resolution >= 1080) state.outQuality = 'ultra';
        else if (state.resolution <= 480) state.outQuality = 'low';
        else if (state.outQuality !== 'medium') state.outQuality = 'high';
        if (el.outQuality) el.outQuality.value = state.outQuality;
        drawStaticPreview();
        refreshCodecBanner();
    });
    el.bgColor?.addEventListener('input', () => {
        state.bgColor = el.bgColor.value || '#050811';
        if (!state.isPlaying) drawCanvasScene(state.playTime, false);
    });

    // Pemutar & Scrubber
    el.btnPlayPause?.addEventListener('click', () => {
        if (state.isPlaying) stopPlayback(false);
        else startPlayback();
    });
    el.btnRestart?.addEventListener('click', () => {
        stopPlayback(true);
    });
    el.btnMutePreview?.addEventListener('click', () => {
        state.mutedPreview = !state.mutedPreview;
        el.btnMutePreview.textContent = state.mutedPreview ? '🔇' : '🔊';
        updateAudioOutputMode();
    });
    el.scrubber?.addEventListener('input', () => {
        if (!state.totalDuration || state.isExporting) return;
        if (state.isPlaying) stopPlayback(false);
        state.playTime = (Number(el.scrubber.value) / 1000) * state.totalDuration;
        const active = getActiveStateAt(state.playTime);
        if (active.primary && state.selectedId !== active.primary.clip.id) {
            state.selectedId = active.primary.clip.id;
            renderClipList();
            syncTransformUi();
        }
        updatePlaybackUi();
        drawStaticPreview();
    });

    // Kontrol Transformasi / Edit Posisi Video
    fitButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const c = getSelectedClip();
            if (!c) return;
            c.fit = btn.getAttribute('data-fit') || 'contain';
            syncTransformUi();
            if (!state.isPlaying) drawStaticPreview();
        });
    });

    el.chkBlurBg?.addEventListener('change', () => {
        const c = getSelectedClip();
        if (!c) return;
        c.blurBg = el.chkBlurBg.checked;
        if (!state.isPlaying) drawStaticPreview();
    });

    el.rangeX?.addEventListener('input', () => {
        const c = getSelectedClip();
        if (!c) return;
        c.x = Number(el.rangeX.value);
        el.valX.textContent = Math.round(c.x) + '%';
        updateHud();
        if (!state.isPlaying) drawStaticPreview();
    });

    el.rangeY?.addEventListener('input', () => {
        const c = getSelectedClip();
        if (!c) return;
        c.y = Number(el.rangeY.value);
        el.valY.textContent = Math.round(c.y) + '%';
        updateHud();
        if (!state.isPlaying) drawStaticPreview();
    });

    el.rangeZoom?.addEventListener('input', () => {
        const c = getSelectedClip();
        if (!c) return;
        c.zoom = Number(el.rangeZoom.value);
        el.valZoom.textContent = Math.round(c.zoom) + '%';
        updateHud();
        if (!state.isPlaying) drawStaticPreview();
    });

    el.rangeVol?.addEventListener('input', () => {
        const c = getSelectedClip();
        if (!c) return;
        c.volume = Number(el.rangeVol.value);
        el.valVol.textContent = Math.round(c.volume) + '%';
    });
    el.rangeVol?.addEventListener('change', () => {
        if (state.isPlaying && !state.isExporting && audio.ctx) {
            scheduleTimelineBufferAudio(state.playTime);
        }
    });

    el.btnRotate90?.addEventListener('click', () => {
        const c = getSelectedClip();
        if (!c) return;
        c.rotate = (c.rotate + 90) % 360;
        syncTransformUi();
        if (!state.isPlaying) drawStaticPreview();
    });

    el.btnFlipH?.addEventListener('click', () => {
        const c = getSelectedClip();
        if (!c) return;
        c.flipH = !c.flipH;
        syncTransformUi();
        if (!state.isPlaying) drawStaticPreview();
    });

    el.btnFlipV?.addEventListener('click', () => {
        const c = getSelectedClip();
        if (!c) return;
        c.flipV = !c.flipV;
        syncTransformUi();
        if (!state.isPlaying) drawStaticPreview();
    });

    el.btnResetPos?.addEventListener('click', () => {
        const c = getSelectedClip();
        if (!c) return;
        c.fit = 'contain';
        c.x = 0;
        c.y = 0;
        c.zoom = 100;
        c.rotate = 0;
        c.flipH = false;
        c.flipV = false;
        c.blurBg = false;
        syncTransformUi();
        if (!state.isPlaying) drawStaticPreview();
    });

    el.btnApplyAllPos?.addEventListener('click', () => {
        const c = getSelectedClip();
        if (!c || state.clips.length < 2) return;
        state.clips.forEach((item) => {
            item.fit = c.fit;
            item.x = c.x;
            item.y = c.y;
            item.zoom = c.zoom;
            item.rotate = c.rotate;
            item.flipH = c.flipH;
            item.flipV = c.flipV;
            item.blurBg = c.blurBg;
        });
        if (!state.isPlaying) drawStaticPreview();
        toast('Posisi & tampilan diterapkan ke semua klip (' + state.clips.length + ' klip).', 'success');
    });

    function onTrimChange() {
        const c = getSelectedClip();
        if (!c) return;
        let s = clamp(Number(el.trimStart.value) || 0, 0, Math.max(0, c.duration - 0.2));
        let e = clamp(Number(el.trimEnd.value) || c.duration, s + 0.2, c.duration);
        c.trimStart = s;
        c.trimEnd = e;
        el.clipEffDur.textContent = (e - s).toFixed(1) + ' dtk';
        rebuildTimeline();
        renderClipList();
        updatePlaybackUi();
        if (!state.isPlaying) drawStaticPreview();
    }

    el.trimStart?.addEventListener('change', onTrimChange);
    el.trimEnd?.addEventListener('change', onTrimChange);

    // Drag & Zoom langsung di Kanvas (Pointer Events)
    let dragStartPointer = null;
    let dragStartClipPos = null;

    if (canvas) {
        canvas.addEventListener('pointerdown', (e) => {
            const c = getSelectedClip();
            if (!c || state.isExporting) return;
            state.isDraggingCanvas = true;
            canvas.classList.add('dragging');
            try { canvas.setPointerCapture(e.pointerId); } catch (err) {}
            dragStartPointer = { x: e.clientX, y: e.clientY };
            dragStartClipPos = { x: c.x, y: c.y };
            if (!state.isPlaying) drawCanvasScene(state.playTime, true);
        });

        canvas.addEventListener('pointermove', (e) => {
            if (!state.isDraggingCanvas || !dragStartPointer || !dragStartClipPos) return;
            const c = getSelectedClip();
            if (!c) return;
            const rect = canvas.getBoundingClientRect();
            if (rect.width <= 0 || rect.height <= 0) return;

            const dxPct = ((e.clientX - dragStartPointer.x) / (rect.width / 2)) * 100;
            const dyPct = ((e.clientY - dragStartPointer.y) / (rect.height / 2)) * 100;

            c.x = clamp(Math.round(dragStartClipPos.x + dxPct), -100, 100);
            c.y = clamp(Math.round(dragStartClipPos.y + dyPct), -100, 100);

            // Snap halus ke tengah bila dekat (-2% .. 2%)
            if (Math.abs(c.x) <= 2) c.x = 0;
            if (Math.abs(c.y) <= 2) c.y = 0;

            el.rangeX.value = c.x;
            el.valX.textContent = c.x + '%';
            el.rangeY.value = c.y;
            el.valY.textContent = c.y + '%';
            updateHud();
            if (!state.isPlaying) drawCanvasScene(state.playTime, true);
        });

        const endCanvasDrag = () => {
            if (!state.isDraggingCanvas) return;
            state.isDraggingCanvas = false;
            canvas.classList.remove('dragging');
            dragStartPointer = null;
            dragStartClipPos = null;
            if (!state.isPlaying) drawCanvasScene(state.playTime, false);
        };

        canvas.addEventListener('pointerup', endCanvasDrag);
        canvas.addEventListener('pointercancel', endCanvasDrag);

        canvas.addEventListener('wheel', (e) => {
            const c = getSelectedClip();
            if (!c || state.isExporting) return;
            e.preventDefault();
            const delta = e.deltaY < 0 ? 6 : -6;
            c.zoom = clamp(Math.round(c.zoom + delta), 30, 300);
            el.rangeZoom.value = c.zoom;
            el.valZoom.textContent = c.zoom + '%';
            updateHud();
            if (!state.isPlaying) drawStaticPreview();
        }, { passive: false });
    }

    // Transisi, Watermark & Ekspor
    el.transType?.addEventListener('change', () => {
        state.transType = el.transType.value;
        rebuildTimeline();
        updatePlaybackUi();
        if (!state.isPlaying) drawStaticPreview();
    });
    el.transDur?.addEventListener('input', () => {
        state.transDur = Number(el.transDur.value) || 0.6;
        el.valTransDur.textContent = state.transDur.toFixed(1) + ' dtk';
        rebuildTimeline();
        updatePlaybackUi();
    });
    el.chkAudioCrossfade?.addEventListener('change', () => {
        state.audioCrossfade = el.chkAudioCrossfade.checked;
        if (state.isPlaying && !state.isExporting && audio.ctx) {
            scheduleTimelineBufferAudio(state.playTime);
        }
    });
    el.chkWatermark?.addEventListener('change', () => {
        state.watermarkEnabled = el.chkWatermark.checked;
        if (!state.isPlaying) drawStaticPreview();
    });
    el.watermarkText?.addEventListener('input', () => {
        state.watermarkText = el.watermarkText.value;
        if (state.watermarkEnabled && !state.isPlaying) drawStaticPreview();
    });
    el.outFormat?.addEventListener('change', refreshCodecBanner);
    el.outQuality?.addEventListener('change', () => {
        const qCfg = getExportQualityConfig();
        state.outQuality = qCfg.id;
        state.resolution = qCfg.res;
        if (el.resolution) el.resolution.value = String(qCfg.res);
        drawStaticPreview();
        refreshCodecBanner();
    });
    el.outFps?.addEventListener('change', () => {
        state.outFps = Number(el.outFps.value) || 30;
        refreshCodecBanner();
    });

    el.btnExport?.addEventListener('click', startExport);
    el.btnCancelExport?.addEventListener('click', cancelExport);

    el.btnShare?.addEventListener('click', async () => {
        if (!state.exportBlob) return;
        const file = new File([state.exportBlob], state.exportFileName, { type: state.exportMime });
        if (navigator.share && typeof navigator.canShare === 'function' && navigator.canShare({ files: [file] })) {
            try {
                await navigator.share({
                    title: 'Video Gabungan SICIBU',
                    text: 'Dokumentasi video dari Studio Sambung Video SICIBU.',
                    files: [file]
                });
                return;
            } catch (e) {
                if (e && e.name === 'AbortError') return;
            }
        }
        toast('Gunakan tombol "Simpan Video" di samping lalu kirim file hasilnya via WhatsApp / Galeri.', 'success');
    });

    // Bersihkan ObjectURL saat meninggalkan halaman
    window.addEventListener('beforeunload', () => {
        if (state.isListeningSpeech) {
            stopSpeechCaptions();
        }
        state.clips.forEach((c) => {
            try { URL.revokeObjectURL(c.url); } catch (e) {}
        });
        if (state.exportUrl) {
            try { URL.revokeObjectURL(state.exportUrl); } catch (e) {}
        }
    });

    /* ==================== TOOLS CAPTIONS OTOMATIS ==================== */
    function setCapStatus(msg, isError) {
        if (!el.capStatus) return;
        if (!msg) {
            el.capStatus.hidden = true;
            el.capStatus.textContent = '';
            el.capStatus.classList.remove('error');
            return;
        }
        el.capStatus.hidden = false;
        el.capStatus.textContent = msg;
        el.capStatus.classList.toggle('error', Boolean(isError));
    }

    function sortCaptions() {
        state.captions.sort((a, b) => a.start - b.start);
    }

    function updateActiveCaptionHighlight(t) {
        if (!el.capList || !state.captions.length) return;
        let activeId = null;
        for (let i = 0; i < state.captions.length; i++) {
            const c = state.captions[i];
            if (t >= c.start && t <= c.end) {
                activeId = c.id;
            }
        }
        el.capList.querySelectorAll('.sv-cap-row').forEach((row) => {
            row.classList.toggle('active', row.getAttribute('data-cap-id') === activeId);
        });
    }

    function renderCaptionsList() {
        if (!el.capList) return;
        if (!state.captions.length) {
            el.capList.innerHTML = '<div class="sv-empty-list">Belum ada caption. Pilih salah satu metode di atas atau klik <strong>➕ Tambah Baris</strong>.</div>';
            updateGlobalUi();
            return;
        }

        const html = state.captions.map((c) => (
            '<div class="sv-cap-row" data-cap-id="' + escapeHtml(c.id) + '">'
            + '<div class="sv-cap-times">'
            + '<input type="number" class="sv-input sv-cap-time" data-field="start" step="0.1" min="0" value="' + Number(c.start || 0).toFixed(2) + '" aria-label="Waktu mulai">'
            + '<span>–</span>'
            + '<input type="number" class="sv-input sv-cap-time" data-field="end" step="0.1" min="0.1" value="' + Number(c.end || 0).toFixed(2) + '" aria-label="Waktu selesai">'
            + '</div>'
            + '<input type="text" class="sv-input sv-cap-text-inp" data-field="text" value="' + escapeHtml(c.text || '') + '" placeholder="Teks subtitle...">'
            + '<div class="sv-cap-row-ops">'
            + '<button type="button" class="sv-op-btn" data-cap-act="jump" title="Lompat ke waktu ini">▶</button>'
            + '<button type="button" class="sv-op-btn del" data-cap-act="del" title="Hapus baris">✕</button>'
            + '</div>'
            + '</div>'
        )).join('');

        el.capList.innerHTML = html;
        updateActiveCaptionHighlight(state.playTime);
        updateGlobalUi();

        el.capList.querySelectorAll('.sv-cap-row').forEach((row) => {
            const capId = row.getAttribute('data-cap-id');
            const cap = state.captions.find((item) => item.id === capId);
            if (!cap) return;

            row.querySelector('[data-field="start"]')?.addEventListener('change', (ev) => {
                cap.start = Math.max(0, Number(ev.target.value) || 0);
                if (cap.end <= cap.start) cap.end = Math.round((cap.start + 0.5) * 100) / 100;
                sortCaptions();
                renderCaptionsList();
                if (!state.isPlaying) drawStaticPreview();
            });

            row.querySelector('[data-field="end"]')?.addEventListener('change', (ev) => {
                cap.end = Math.max(cap.start + 0.2, Number(ev.target.value) || (cap.start + 1));
                sortCaptions();
                renderCaptionsList();
                if (!state.isPlaying) drawStaticPreview();
            });

            row.querySelector('[data-field="text"]')?.addEventListener('input', (ev) => {
                cap.text = ev.target.value;
                if (!state.isPlaying) drawStaticPreview();
            });

            row.querySelector('[data-cap-act="jump"]')?.addEventListener('click', () => {
                if (state.isExporting) return;
                if (state.isPlaying) stopPlayback(false);
                state.playTime = clamp(cap.start + 0.05, 0, Math.max(0, state.totalDuration));
                updatePlaybackUi();
                drawStaticPreview();
            });

            row.querySelector('[data-cap-act="del"]')?.addEventListener('click', () => {
                state.captions = state.captions.filter((item) => item.id !== capId);
                renderCaptionsList();
                if (!state.isPlaying) drawStaticPreview();
            });
        });
    }

    function applyGeneratedCaptions(cues, labelInfo) {
        state.captions = (cues || []).map((c) => ({
            id: c.id || makeId(),
            start: Math.max(0, Number(c.start) || 0),
            end: Math.max((Number(c.start) || 0) + 0.3, Number(c.end) || 1.5),
            text: String(c.text || '').trim()
        })).filter((c) => c.text !== '');

        sortCaptions();
        if (state.captions.length > 0 && el.chkCaptions) {
            state.captionsEnabled = true;
            el.chkCaptions.checked = true;
        }
        renderCaptionsList();
        if (!state.isPlaying) drawStaticPreview();
        setCapStatus(labelInfo || (state.captions.length + ' baris caption siap dipakai.'), false);
    }

    // Tabs metode caption
    document.querySelectorAll('.sv-cap-tab').forEach((tab) => {
        tab.addEventListener('click', () => {
            const mode = tab.getAttribute('data-cap-mode');
            document.querySelectorAll('.sv-cap-tab').forEach((t) => t.classList.toggle('active', t === tab));
            document.querySelectorAll('.sv-cap-panel').forEach((p) => {
                p.hidden = p.getAttribute('data-cap-panel') !== mode;
            });
        });
    });

    // Mode 1: Deteksi Segmen Suara + Transkrip Gratis Browser / Sinkron Naskah (Tanpa API Key)
    el.btnCapDetectAudio?.addEventListener('click', async () => {
        if (!state.segments.length || !window.SVCaptions || state.isExporting || state.isDetectingSpeech) return;

        state.isDetectingSpeech = true;
        updateGlobalUi();
        setCapStatus('Mengekstrak dan menganalisis suara dari video...', false);

        try {
            const audioRes = await window.SVCaptions.extractTimelineAudio(state.segments, state.totalDuration);
            const speechSegs = (audioRes.hasAudio && (audioRes.maxAbs || 0) >= 0.0014)
                ? window.SVCaptions.detectSpeechSegments(audioRes.samples, audioRes.sampleRate, 3.2)
                : [];
            const scriptTxt = (el.capScript ? el.capScript.value : '').trim();
            const useOfflineStt = !scriptTxt && Boolean(el.chkCapOfflineStt && el.chkCapOfflineStt.checked);

            if (!audioRes.hasAudio || (audioRes.maxAbs || 0) < 0.0014) {
                if (scriptTxt) {
                    const fallbackCues = window.SVCaptions.splitScriptIntoCues(
                        scriptTxt,
                        [],
                        state.totalDuration,
                        state.captionMaxWords,
                        makeId
                    );
                    applyGeneratedCaptions(fallbackCues, '✓ ' + fallbackCues.length + ' caption dibuat dari naskah (video tidak bersuara).');
                    toast(fallbackCues.length + ' caption dibuat dari naskah.', 'success');
                } else {
                    setCapStatus('Video ini tidak memiliki trek suara / suaranya hening. Tempel naskah di kotak atas untuk menambahkan teks secara manual.', true);
                }
                return;
            }

            if (scriptTxt) {
                const cues = window.SVCaptions.splitScriptIntoCues(
                    scriptTxt,
                    speechSegs,
                    state.totalDuration,
                    state.captionMaxWords,
                    makeId
                );
                applyGeneratedCaptions(cues, '✓ ' + cues.length + ' caption tersinkron ke ' + (speechSegs.length || 1) + ' segmen suara.');
                toast(cues.length + ' caption tersinkron ke suara.', 'success');
                return;
            }

            if (useOfflineStt && typeof window.SVCaptions.transcribeFreeLocalWhisper === 'function') {
                if (!speechSegs.length) {
                    setCapStatus('Suara video terlalu pelan untuk dikenali. Coba naikkan volume klip, tempel naskah, atau pakai Auto-Dengar (Mic).', true);
                    return;
                }
                setCapStatus('Memuat AI suara gratis di browser (unduhan pertama saja, gratis selamanya)...', false);
                const whisperCues = await window.SVCaptions.transcribeFreeLocalWhisper(
                    audioRes.samples,
                    audioRes.sampleRate,
                    {
                        lang: state.captionLang || 'id-ID',
                        maxWords: state.captionMaxWords || 6,
                        totalDuration: state.totalDuration,
                        speechSegments: speechSegs,
                        makeId,
                        onStatus: (msg) => setCapStatus(msg, false)
                    }
                );

                if (whisperCues && whisperCues.length) {
                    applyGeneratedCaptions(whisperCues, '✓ Berhasil mendeteksi ' + whisperCues.length + ' baris ucapan secara gratis tanpa API Key!');
                    toast(whisperCues.length + ' caption ucapan berhasil dibuat!', 'success');
                    return;
                }

                const slotCues = window.SVCaptions.splitScriptIntoCues('', speechSegs, state.totalDuration, state.captionMaxWords, makeId);
                applyGeneratedCaptions(slotCues, 'Ucapan belum terbaca jelas; dibuat ' + slotCues.length + ' slot waktu suara — silakan edit teks di daftar bawah.');
                return;
            }

            if (!speechSegs.length) {
                setCapStatus('Titik suara tidak terdeteksi / video terlalu pelan. Naikkan volume klip atau tempel naskah di kotak atas.', true);
                return;
            }

            const cues = window.SVCaptions.splitScriptIntoCues(
                '',
                speechSegs,
                state.totalDuration,
                state.captionMaxWords,
                makeId
            );
            applyGeneratedCaptions(cues, '✓ ' + cues.length + ' slot waktu suara terdeteksi! Silakan edit teksnya di daftar bawah.');
            toast(cues.length + ' slot suara terdeteksi.', 'success');
        } catch (err) {
            const detail = (err && err.message) ? err.message : 'kesalahan tidak diketahui';
            if (typeof navigator !== 'undefined' && navigator.onLine === false) {
                setCapStatus('Koneksi internet offline sehingga model AI gratis belum bisa diunduh. Hilangkan centang "Kenali ucapan otomatis" untuk mode offline, atau tempel naskah langsung.', true);
            } else {
                setCapStatus('Deteksi ucapan otomatis gagal (' + detail + '). Hilangkan centang di atas untuk membuat slot suara instan, atau pakai tab Auto-Dengar (Mic).', true);
            }
        } finally {
            state.isDetectingSpeech = false;
            updateGlobalUi();
        }
    });

    // Mode 2: Web Speech API Live Auto-Dengar (Mic / Putar Video)
    let speechRec = null;
    let speechSegStart = 0;
    let speechUttStart = null;
    let speechTimerTick = null;

    function getSpeechCurrentTime() {
        return state.clips.length > 0 ? state.playTime : ((performance.now() - speechTimerTick) / 1000);
    }

    function stopSpeechCaptions() {
        state.isListeningSpeech = false;
        state.liveInterimCaption = null;
        speechUttStart = null;
        if (speechRec) {
            try { speechRec.onend = null; speechRec.stop(); } catch (e) {}
            speechRec = null;
        }
        if (el.btnCapSpeechToggle) {
            el.btnCapSpeechToggle.textContent = '🎙️ Mulai Auto-Dengar (Mic)';
            el.btnCapSpeechToggle.classList.remove('danger');
            el.btnCapSpeechToggle.classList.add('primary');
        }
        if (!state.isPlaying) drawStaticPreview();
    }

    function startSpeechCaptions() {
        const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SpeechRec) {
            setCapStatus('Browser ini belum mendukung Web Speech API (gunakan Chrome/Edge terbaru atau pakai tab Deteksi Suara).', true);
            return;
        }

        if (state.isExporting) return;
        const shouldPlay = Boolean(el.chkCapPlayWhileRec && el.chkCapPlayWhileRec.checked && state.clips.length > 0);
        if (shouldPlay) {
            if (state.mutedPreview) {
                state.mutedPreview = false;
                if (el.btnMutePreview) el.btnMutePreview.textContent = '🔊';
                updateAudioOutputMode();
            }
            if (!state.isPlaying) {
                startPlayback();
            }
        }

        speechTimerTick = performance.now();
        speechSegStart = getSpeechCurrentTime();
        speechUttStart = null;
        state.isListeningSpeech = true;
        if (el.chkCaptions) {
            state.captionsEnabled = true;
            el.chkCaptions.checked = true;
        }

        if (el.btnCapSpeechToggle) {
            el.btnCapSpeechToggle.textContent = '⏹️ Hentikan Auto-Dengar';
            el.btnCapSpeechToggle.classList.remove('primary');
            el.btnCapSpeechToggle.classList.add('danger');
        }
        setCapStatus('🎙️ Mendengarkan suara... (nyalakan speaker / ucapkan jelas dekat mikrofon)', false);

        const rec = new SpeechRec();
        rec.lang = state.captionLang === 'jv-ID' || state.captionLang === 'su-ID' ? 'id-ID' : (state.captionLang || 'id-ID');
        rec.continuous = true;
        rec.interimResults = true;
        speechRec = rec;

        rec.onresult = (event) => {
            if (!state.isListeningSpeech) return;
            let interim = '';
            for (let i = event.resultIndex; i < event.results.length; i++) {
                const res = event.results[i];
                const transcript = (res[0] && res[0].transcript ? res[0].transcript : '').trim();
                if (!transcript) continue;

                if (speechUttStart === null) {
                    speechUttStart = Math.max(0, getSpeechCurrentTime() - 0.35);
                }

                if (res.isFinal) {
                    const segStart = speechUttStart !== null ? speechUttStart : speechSegStart;
                    const endT = Math.max(segStart + 0.45, getSpeechCurrentTime());
                    const pieces = window.SVCaptions
                        ? window.SVCaptions.splitIntoWordChunks(transcript, state.captionMaxWords)
                        : [transcript];
                    const span = Math.max(0.45, endT - segStart);
                    const step = span / Math.max(1, pieces.length);
                    let cur = segStart;
                    pieces.forEach((txt) => {
                        state.captions.push({
                            id: makeId(),
                            start: Math.round(cur * 100) / 100,
                            end: Math.round((cur + step) * 100) / 100,
                            text: txt
                        });
                        cur += step;
                    });
                    speechSegStart = endT;
                    speechUttStart = null;
                    state.liveInterimCaption = null;
                    sortCaptions();
                    renderCaptionsList();
                } else {
                    interim += (interim ? ' ' : '') + transcript;
                }
            }

            if (interim) {
                state.liveInterimCaption = {
                    start: speechUttStart !== null ? speechUttStart : speechSegStart,
                    end: (speechUttStart !== null ? speechUttStart : speechSegStart) + 1.5,
                    text: interim,
                    isInterim: true
                };
                setCapStatus('🎙️ Terdengar: "' + interim + '"', false);
            } else {
                state.liveInterimCaption = null;
            }
            if (!state.isPlaying) drawStaticPreview();
        };

        rec.onerror = (ev) => {
            const code = ev && ev.error ? ev.error : 'unknown';
            if (code === 'no-speech') return;
            stopSpeechCaptions();
            if (code === 'not-allowed' || code === 'service-not-allowed') {
                setCapStatus('Izin mikrofon ditolak browser. Aktifkan izin mic atau gunakan mode Deteksi Suara / Transkrip AI.', true);
            } else {
                setCapStatus('Auto-Dengar terhenti (' + code + '). Anda bisa ulangi atau edit manual.', true);
            }
        };

        rec.onend = () => {
            if (state.isListeningSpeech) {
                try { rec.start(); } catch (e) { stopSpeechCaptions(); }
            }
        };

        try {
            rec.start();
        } catch (err) {
            stopSpeechCaptions();
            setCapStatus('Gagal memulai mikrofon: ' + (err && err.message ? err.message : 'coba lagi'), true);
        }
    }

    el.btnCapSpeechToggle?.addEventListener('click', () => {
        if (state.isListeningSpeech) {
            stopSpeechCaptions();
            setCapStatus('✓ Rekaman selesai (' + state.captions.length + ' baris caption).', false);
        } else {
            startSpeechCaptions();
        }
    });

    // Mode 3: AI Transcription via transcribe.php
    try {
        const savedKey = localStorage.getItem('sv_cap_ai_key') || '';
        const savedProv = localStorage.getItem('sv_cap_ai_provider') || 'auto';
        if (savedKey && el.capAiKey) {
            el.capAiKey.value = savedKey;
            if (el.chkCapRememberKey) el.chkCapRememberKey.checked = true;
        }
        if (el.capAiProvider && ['auto', 'gemini', 'openai'].includes(savedProv)) {
            el.capAiProvider.value = savedProv;
        }
    } catch (e) {}

    el.btnCapAiTranscribe?.addEventListener('click', async () => {
        if (!state.segments.length || !window.SVCaptions || state.isExporting || state.isTranscribingAi) return;

        const apiKeyVal = (el.capAiKey ? el.capAiKey.value : '').trim();
        const provVal = el.capAiProvider ? el.capAiProvider.value : 'auto';
        const hasServerAi = el.studioRoot && el.studioRoot.getAttribute('data-has-ai') === '1';

        if (!apiKeyVal && !hasServerAi) {
            setCapStatus('Masukkan Gemini API Key atau OpenAI API Key terlebih dahulu (atau pakai tab Deteksi Suara / Auto-Dengar gratis).', true);
            return;
        }

        try {
            if (el.chkCapRememberKey && el.chkCapRememberKey.checked && apiKeyVal) {
                localStorage.setItem('sv_cap_ai_key', apiKeyVal);
                localStorage.setItem('sv_cap_ai_provider', provVal);
            } else if (el.chkCapRememberKey && !el.chkCapRememberKey.checked) {
                localStorage.removeItem('sv_cap_ai_key');
            }
        } catch (e) {}

        state.isTranscribingAi = true;
        updateGlobalUi();
        setCapStatus('Mengekstrak audio video untuk transkrip AI...', false);

        try {
            const audioRes = await window.SVCaptions.extractTimelineAudio(state.segments, state.totalDuration);
            if (!audioRes.hasAudio) {
                setCapStatus('Video tidak memiliki track audio. Gunakan metode Tempel Naskah atau Dikte Mic.', true);
                return;
            }

            const csrf = el.studioRoot ? (el.studioRoot.getAttribute('data-csrf') || '') : '';
            const chunkSec = 180;
            const samplesPerChunk = audioRes.sampleRate * chunkSec;
            const totalSamples = audioRes.samples.length;
            const totalChunks = Math.max(1, Math.ceil(totalSamples / samplesPerChunk));
            const allCues = [];

            for (let ci = 0; ci < totalChunks; ci++) {
                const s0 = ci * samplesPerChunk;
                const s1 = Math.min(totalSamples, (ci + 1) * samplesPerChunk);
                const chunkDur = (s1 - s0) / audioRes.sampleRate;
                const offsetSec = s0 / audioRes.sampleRate;

                setCapStatus('Mengirim audio ke AI (' + (ci + 1) + '/' + totalChunks + ')...', false);
                const wavBlob = window.SVCaptions.encodeWav16kMono(audioRes.samples, audioRes.sampleRate, s0, s1);

                const fd = new FormData();
                fd.append('audio', wavBlob, 'audio_' + (ci + 1) + '.wav');
                fd.append('mime_type', 'audio/wav');
                fd.append('csrf_token', csrf);
                fd.append('lang', state.captionLang || 'id-ID');
                fd.append('max_words', String(state.captionMaxWords || 6));
                fd.append('duration', chunkDur.toFixed(2));
                fd.append('provider', provVal);
                if (apiKeyVal) fd.append('api_key', apiKeyVal);

                const resp = await fetch('/absensi_sd/modules/sambung_video/transcribe.php', {
                    method: 'POST',
                    body: fd
                });
                const json = await resp.json();
                if (!resp.ok || !json || !json.ok) {
                    throw new Error((json && json.error) ? json.error : ('HTTP ' + resp.status));
                }

                (json.captions || []).forEach((item) => {
                    allCues.push({
                        id: makeId(),
                        start: Math.round((offsetSec + Number(item.start || 0)) * 100) / 100,
                        end: Math.round((offsetSec + Number(item.end || 0)) * 100) / 100,
                        text: String(item.text || '').trim()
                    });
                });
            }

            if (!allCues.length) {
                setCapStatus('AI tidak menemukan ucapan yang terdengar pada video ini.', true);
            } else {
                applyGeneratedCaptions(allCues, '✓ Berhasil membuat ' + allCues.length + ' caption otomatis dengan AI!');
                toast(allCues.length + ' caption AI selesai dibuat!', 'success');
            }
        } catch (err) {
            setCapStatus('Transkrip AI gagal: ' + (err && err.message ? err.message : 'kesalahan jaringan/key'), true);
        } finally {
            state.isTranscribingAi = false;
            updateGlobalUi();
        }
    });

    // Kontrol gaya, posisi, tambah manual, geser waktu, impor/ekspor SRT
    el.chkCaptions?.addEventListener('change', () => {
        state.captionsEnabled = el.chkCaptions.checked;
        if (!state.isPlaying) drawStaticPreview();
    });
    el.capLang?.addEventListener('change', () => { state.captionLang = el.capLang.value; });
    el.capMaxWords?.addEventListener('change', () => { state.captionMaxWords = Number(el.capMaxWords.value) || 6; });
    el.capStyle?.addEventListener('change', () => {
        state.captionStyle = el.capStyle.value;
        if (!state.isPlaying) drawStaticPreview();
    });
    el.capPos?.addEventListener('change', () => {
        state.captionPos = el.capPos.value;
        if (!state.isPlaying) drawStaticPreview();
    });
    el.capSize?.addEventListener('change', () => {
        state.captionSize = el.capSize.value;
        if (!state.isPlaying) drawStaticPreview();
    });
    el.chkCapWordHighlight?.addEventListener('change', () => {
        state.captionWordHighlight = el.chkCapWordHighlight.checked;
        if (!state.isPlaying) drawStaticPreview();
    });
    el.capHighlightColor?.addEventListener('input', () => {
        state.captionHighlightColor = el.capHighlightColor.value || '#facc15';
        if (!state.isPlaying) drawStaticPreview();
    });

    el.btnCapAddManual?.addEventListener('click', () => {
        const s = Math.round(state.playTime * 100) / 100;
        const maxE = state.totalDuration > 0 ? Math.min(state.totalDuration, s + 2.5) : (s + 2.5);
        const e = Math.max(s + 0.5, Math.round(maxE * 100) / 100);
        state.captions.push({ id: makeId(), start: s, end: e, text: 'Tulis caption di sini...' });
        state.captionsEnabled = true;
        if (el.chkCaptions) el.chkCaptions.checked = true;
        sortCaptions();
        renderCaptionsList();
        if (!state.isPlaying) drawStaticPreview();
    });

    function shiftCaptions(delta) {
        if (!state.captions.length) return;
        state.captions.forEach((c) => {
            c.start = Math.max(0, Math.round((c.start + delta) * 100) / 100);
            c.end = Math.max(c.start + 0.3, Math.round((c.end + delta) * 100) / 100);
        });
        sortCaptions();
        renderCaptionsList();
        if (!state.isPlaying) drawStaticPreview();
    }

    el.btnCapShiftMinus?.addEventListener('click', () => shiftCaptions(-0.5));
    el.btnCapShiftPlus?.addEventListener('click', () => shiftCaptions(0.5));

    el.btnCapImportSrt?.addEventListener('click', () => el.inputSrt?.click());
    el.inputSrt?.addEventListener('change', async (ev) => {
        const file = ev.target.files && ev.target.files[0];
        ev.target.value = '';
        if (!file || !window.SVCaptions) return;
        try {
            const text = await file.text();
            const parsed = window.SVCaptions.parseSrt(text, makeId);
            if (!parsed.length) {
                setCapStatus('File SRT/VTT tidak berisi baris subtitle yang valid.', true);
                return;
            }
            applyGeneratedCaptions(parsed, '✓ Berhasil mengimpor ' + parsed.length + ' baris dari ' + file.name);
        } catch (err) {
            setCapStatus('Gagal membaca file subtitle.', true);
        }
    });

    el.btnCapExportSrt?.addEventListener('click', () => {
        if (!state.captions.length || !window.SVCaptions) return;
        const srtText = window.SVCaptions.buildSrt(state.captions);
        const blob = new Blob([srtText], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        const safeBase = (el.outName && el.outName.value ? el.outName.value : 'Video_Gabungan_SICIBU')
            .trim()
            .replace(/[^a-zA-Z0-9_\-\s]+/g, '')
            .replace(/\s+/g, '_') || 'Video_Gabungan_SICIBU';
        a.href = url;
        a.download = safeBase + '.srt';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    el.btnCapClear?.addEventListener('click', () => {
        if (!state.captions.length) return;
        if (!confirm('Hapus semua baris caption?')) return;
        state.captions = [];
        setCapStatus('', false);
        renderCaptionsList();
        if (!state.isPlaying) drawStaticPreview();
    });

    window.addEventListener('beforeunload', pauseAllDecks);

    // Inisialisasi awal
    if (el.watermarkText && el.watermarkText.value.trim()) {
        state.watermarkText = el.watermarkText.value.trim();
    }
    syncCanvasDimensions();
    drawCanvasScene(0, false);
    refreshCodecBanner();
    updateGlobalUi();
})();
