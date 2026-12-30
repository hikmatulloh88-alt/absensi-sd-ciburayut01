(function (global) {
    'use strict';

    const decodedCache = new WeakMap();
    let sharedDecodeCtx = null;

    function clamp(val, min, max) {
        return Math.min(max, Math.max(min, val));
    }

    function getSharedDecodeCtx() {
        const AudioCtx = global.AudioContext || global.webkitAudioContext;
        if (!AudioCtx) return null;
        if (!sharedDecodeCtx || sharedDecodeCtx.state === 'closed') {
            sharedDecodeCtx = new AudioCtx();
        }
        return sharedDecodeCtx;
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

    function splitIntoWordChunks(text, maxWords) {
        const clean = String(text || '').replace(/\s+/g, ' ').trim();
        if (!clean) return [];

        const limit = Math.max(2, Number(maxWords) || 6);
        const rawClauses = clean
            .split(/(?<=[.!?;\n])\s+|\n+/)
            .map((s) => s.trim())
            .filter(Boolean);

        const result = [];
        rawClauses.forEach((clause) => {
            const words = clause.split(/\s+/).filter(Boolean);
            if (words.length <= limit) {
                result.push(words.join(' '));
                return;
            }
            for (let i = 0; i < words.length; i += limit) {
                result.push(words.slice(i, i + limit).join(' '));
            }
        });
        return result;
    }

    async function decodeClipMono(file, targetRate) {
        if (!file || typeof file.arrayBuffer !== 'function') return null;
        const cached = decodedCache.get(file);
        if (cached && cached.sampleRate === targetRate) {
            return cached;
        }

        const ctx = getSharedDecodeCtx();
        if (!ctx) return null;

        try {
            const buf = await file.arrayBuffer();
            const audioBuf = await decodeAudioDataCompat(ctx, buf);
            if (!audioBuf || audioBuf.length <= 0 || audioBuf.numberOfChannels <= 0) {
                return null;
            }
            const srcRate = audioBuf.sampleRate;
            const srcLen = audioBuf.length;
            const nCh = Math.max(1, audioBuf.numberOfChannels);

            const mono = new Float32Array(srcLen);
            for (let ch = 0; ch < nCh; ch++) {
                const data = audioBuf.getChannelData(ch);
                for (let i = 0; i < srcLen; i++) {
                    mono[i] += data[i] / nCh;
                }
            }

            if (srcRate === targetRate) {
                const res = { sampleRate: targetRate, samples: mono };
                decodedCache.set(file, res);
                return res;
            }

            const ratio = srcRate / targetRate;
            const outLen = Math.max(1, Math.floor(srcLen / ratio));
            const resampled = new Float32Array(outLen);
            for (let i = 0; i < outLen; i++) {
                const srcPos = i * ratio;
                const idx = Math.floor(srcPos);
                const frac = srcPos - idx;
                const s0 = mono[idx] || 0;
                const s1 = mono[Math.min(srcLen - 1, idx + 1)] || s0;
                resampled[i] = s0 + (s1 - s0) * frac;
            }

            const res = { sampleRate: targetRate, samples: resampled };
            decodedCache.set(file, res);
            return res;
        } catch (err) {
            // Klip tanpa track audio atau codec audio tak terbaca
            return null;
        }
    }

    async function extractTimelineAudio(segments, totalDuration) {
        const rate = 16000;
        const totalSamples = Math.max(1, Math.ceil((totalDuration || 1) * rate));
        const mix = new Float32Array(totalSamples);
        let hasAudio = false;
        let maxAbs = 0;

        for (let i = 0; i < segments.length; i++) {
            const seg = segments[i];
            if (!seg || !seg.clip || !seg.clip.file) continue;
            const vol = clamp((seg.clip.volume ?? 100) / 100, 0, 1.5);
            if (vol <= 0.001) continue;

            const decoded = await decodeClipMono(seg.clip.file, rate);
            if (!decoded || !decoded.samples.length) continue;

            hasAudio = true;
            const trimStartIdx = Math.max(0, Math.floor((seg.clip.trimStart || 0) * rate));
            const trimEndIdx = Math.min(decoded.samples.length, Math.floor((seg.clip.trimEnd || seg.clip.duration) * rate));
            const destStartIdx = Math.max(0, Math.floor(seg.start * rate));
            const len = Math.max(0, Math.min(trimEndIdx - trimStartIdx, totalSamples - destStartIdx));

            for (let k = 0; k < len; k++) {
                const mixed = clamp(mix[destStartIdx + k] + decoded.samples[trimStartIdx + k] * vol, -1, 1);
                mix[destStartIdx + k] = mixed;
                const a = Math.abs(mixed);
                if (a > maxAbs) maxAbs = a;
            }
        }

        return { sampleRate: rate, samples: mix, hasAudio, maxAbs };
    }

    function computeRmsFrames(samples, sampleRate, frameMs) {
        const ms = frameMs || 40;
        const hop = Math.max(160, Math.round((sampleRate * ms) / 1000));
        const nFrames = Math.floor(samples.length / hop);
        const rms = new Float32Array(Math.max(0, nFrames));
        let maxRms = 0;
        for (let f = 0; f < nFrames; f++) {
            const base = f * hop;
            let sum = 0;
            for (let j = 0; j < hop; j++) {
                const s = samples[base + j];
                sum += s * s;
            }
            const val = Math.sqrt(sum / hop);
            rms[f] = val;
            if (val > maxRms) maxRms = val;
        }
        return { rms, hop, nFrames, frameMs: ms, maxRms };
    }

    function detectSpeechSegments(samples, sampleRate, maxCueDurSec) {
        const { rms, hop, nFrames, frameMs, maxRms } = computeRmsFrames(samples, sampleRate, 40);
        if (nFrames <= 0 || maxRms < 0.0014) {
            return [];
        }

        const sorted = Array.from(rms).sort((a, b) => a - b);
        const noiseFloor = sorted[Math.floor(sorted.length * 0.15)] || 0;
        const p95 = sorted[Math.min(sorted.length - 1, Math.floor(sorted.length * 0.95))] || maxRms;
        let threshold = clamp(Math.max(0.0028, noiseFloor * 1.9, p95 * 0.16), 0.0028, 0.045);

        const active = new Uint8Array(nFrames);
        let activeCount = 0;
        for (let f = 0; f < nFrames; f++) {
            if (rms[f] >= threshold) {
                active[f] = 1;
                activeCount++;
            }
        }

        if (activeCount === 0 && p95 >= 0.0016) {
            threshold = Math.max(0.0016, sorted[Math.floor(sorted.length * 0.65)] || p95 * 0.45);
            for (let f = 0; f < nFrames; f++) {
                active[f] = rms[f] >= threshold ? 1 : 0;
            }
        }

        // Jembatani jeda singkat <= 0.36 detik antar kata
        const bridgeFrames = Math.round(0.36 / (frameMs / 1000));
        let gap = 0;
        let inVoice = false;
        for (let f = 0; f < nFrames; f++) {
            if (active[f]) {
                if (inVoice && gap > 0 && gap <= bridgeFrames) {
                    for (let b = f - gap; b < f; b++) active[b] = 1;
                }
                inVoice = true;
                gap = 0;
            } else if (inVoice) {
                gap++;
            }
        }

        const rawSegs = [];
        let segStart = -1;
        const totalDur = samples.length / sampleRate;
        const secPerFrame = hop / sampleRate;

        for (let f = 0; f < nFrames; f++) {
            if (active[f] && segStart === -1) {
                segStart = f;
            } else if (!active[f] && segStart !== -1) {
                const s = Math.max(0, segStart * secPerFrame - 0.06);
                const e = Math.min(totalDur, f * secPerFrame + 0.08);
                if (e - s >= 0.22) rawSegs.push({ start: s, end: e });
                segStart = -1;
            }
        }
        if (segStart !== -1) {
            const s = Math.max(0, segStart * secPerFrame - 0.06);
            const e = totalDur;
            if (e - s >= 0.22) rawSegs.push({ start: s, end: e });
        }

        // Pecah segmen terlalu panjang di titik energi terendah agar mudah dibaca
        const maxSeg = clamp(Number(maxCueDurSec) || 3.2, 1.5, 6.0);
        const splitSegs = [];
        rawSegs.forEach((seg) => {
            const dur = seg.end - seg.start;
            if (dur <= maxSeg) {
                splitSegs.push({ start: round2(seg.start), end: round2(seg.end) });
                return;
            }
            const parts = Math.max(2, Math.ceil(dur / 2.6));
            let cur = seg.start;
            for (let p = 0; p < parts; p++) {
                let targetEnd = (p === parts - 1) ? seg.end : (seg.start + ((p + 1) * dur) / parts);
                if (p < parts - 1) {
                    const centerFrame = Math.round(targetEnd / secPerFrame);
                    const win = Math.round(0.35 / secPerFrame);
                    let bestF = centerFrame;
                    let bestV = Infinity;
                    for (let f = Math.max(1, centerFrame - win); f <= Math.min(nFrames - 1, centerFrame + win); f++) {
                        if (rms[f] < bestV) {
                            bestV = rms[f];
                            bestF = f;
                        }
                    }
                    targetEnd = clamp(bestF * secPerFrame, cur + 0.45, seg.end - 0.45);
                }
                splitSegs.push({ start: round2(cur), end: round2(targetEnd) });
                cur = targetEnd;
            }
        });

        return splitSegs;
    }

    function round2(n) {
        return Math.round((Number(n) || 0) * 100) / 100;
    }

    function splitScriptIntoCues(scriptText, speechSegments, totalDuration, maxWords, makeId) {
        const chunks = splitIntoWordChunks(scriptText, maxWords);
        const cues = [];

        if (!chunks.length) {
            speechSegments.forEach((seg, idx) => {
                cues.push({
                    id: makeId(),
                    start: round2(seg.start),
                    end: round2(seg.end),
                    text: '[Teks Suara #' + (idx + 1) + ']'
                });
            });
            return cues;
        }

        const targets = (speechSegments && speechSegments.length)
            ? speechSegments
            : [{ start: 0, end: Math.max(1, totalDuration || 3) }];

        const totalSegDur = targets.reduce((acc, s) => acc + Math.max(0.25, s.end - s.start), 0);
        const totalChars = chunks.reduce((acc, c) => acc + Math.max(3, c.length), 0);

        let chunkIdx = 0;
        let segIdx = 0;
        let segCursor = targets[0].start;

        while (chunkIdx < chunks.length && segIdx < targets.length) {
            const seg = targets[segIdx];
            const remainingChunks = chunks.length - chunkIdx;
            const remainingSegs = targets.length - segIdx;
            const text = chunks[chunkIdx];
            const share = (Math.max(3, text.length) / totalChars) * totalSegDur;

            if (remainingChunks === 1 && remainingSegs === 1) {
                cues.push({ id: makeId(), start: round2(segCursor), end: round2(Math.max(segCursor + 0.4, seg.end)), text });
                break;
            }

            let cueEnd = segCursor + Math.max(0.55, share);
            if (cueEnd >= seg.end - 0.15 || (remainingChunks === remainingSegs)) {
                cueEnd = Math.max(segCursor + 0.4, seg.end);
                cues.push({ id: makeId(), start: round2(segCursor), end: round2(cueEnd), text });
                segIdx++;
                if (segIdx < targets.length) {
                    segCursor = targets[segIdx].start;
                }
            } else {
                cues.push({ id: makeId(), start: round2(segCursor), end: round2(cueEnd), text });
                segCursor = cueEnd;
            }
            chunkIdx++;
        }

        // Jika masih ada sisa baris naskah, bagi rata pada segmen terakhir
        if (chunkIdx < chunks.length && cues.length) {
            const last = cues[cues.length - 1];
            const tail = chunks.slice(chunkIdx);
            const span = Math.max(0.8, last.end - last.start);
            const step = span / (tail.length + 1);
            last.end = round2(last.start + step);
            let cur = last.end;
            tail.forEach((txt) => {
                cues.push({ id: makeId(), start: round2(cur), end: round2(cur + step), text: txt });
                cur += step;
            });
        }

        return cues;
    }

    function encodeWav16kMono(samples, sampleRate, startSample, endSample) {
        const s0 = Math.max(0, Math.floor(startSample || 0));
        const s1 = Math.min(samples.length, Math.floor(endSample || samples.length));
        const len = Math.max(0, s1 - s0);
        const buffer = new ArrayBuffer(44 + len * 2);
        const view = new DataView(buffer);

        const writeStr = (off, str) => {
            for (let i = 0; i < str.length; i++) view.setUint8(off + i, str.charCodeAt(i));
        };

        writeStr(0, 'RIFF');
        view.setUint32(4, 36 + len * 2, true);
        writeStr(8, 'WAVE');
        writeStr(12, 'fmt ');
        view.setUint32(16, 16, true);
        view.setUint16(20, 1, true);
        view.setUint16(22, 1, true);
        view.setUint32(24, sampleRate, true);
        view.setUint32(28, sampleRate * 2, true);
        view.setUint16(32, 2, true);
        view.setUint16(34, 16, true);
        writeStr(36, 'data');
        view.setUint32(40, len * 2, true);

        let offset = 44;
        for (let i = 0; i < len; i++) {
            const s = clamp(samples[s0 + i], -1, 1);
            view.setInt16(offset, s < 0 ? s * 0x8000 : s * 0x7FFF, true);
            offset += 2;
        }
        return new Blob([buffer], { type: 'audio/wav' });
    }

    function parseSrtTimestamp(str) {
        const m = String(str || '').trim().match(/^(?:(\d{1,2}):)?(\d{1,2}):(\d{1,2})[,.](\d{1,3})$/);
        if (!m) return NaN;
        const h = Number(m[1] || 0);
        const min = Number(m[2] || 0);
        const sec = Number(m[3] || 0);
        const ms = Number(String(m[4]).padEnd(3, '0').slice(0, 3));
        return h * 3600 + min * 60 + sec + ms / 1000;
    }

    function parseSrt(raw, makeId) {
        const text = String(raw || '').replace(/\r\n?/g, '\n').replace(/^WEBVTT[^\n]*\n+/i, '').trim();
        if (!text) return [];
        const blocks = text.split(/\n{2,}/);
        const out = [];
        blocks.forEach((blk) => {
            const lines = blk.split('\n').map((l) => l.trim()).filter(Boolean);
            const timeIdx = lines.findIndex((l) => l.indexOf('-->') !== -1);
            if (timeIdx === -1) return;
            const parts = lines[timeIdx].split('-->');
            const s = parseSrtTimestamp(parts[0]);
            const e = parseSrtTimestamp((parts[1] || '').split(/\s+/)[0]);
            if (!Number.isFinite(s) || !Number.isFinite(e)) return;
            const body = lines.slice(timeIdx + 1).join(' ').replace(/<[^>]+>/g, '').trim();
            if (!body) return;
            out.push({
                id: makeId(),
                start: round2(Math.max(0, s)),
                end: round2(Math.max(s + 0.3, e)),
                text: body
            });
        });
        return out;
    }

    function formatSrtTime(sec) {
        const totalMs = Math.max(0, Math.round((Number(sec) || 0) * 1000));
        const h = Math.floor(totalMs / 3600000);
        const m = Math.floor((totalMs % 3600000) / 60000);
        const s = Math.floor((totalMs % 60000) / 1000);
        const ms = totalMs % 1000;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0') + ',' + String(ms).padStart(3, '0');
    }

    function buildSrt(captions) {
        return (captions || []).map((c, i) => (
            (i + 1) + '\n' + formatSrtTime(c.start) + ' --> ' + formatSrtTime(c.end) + '\n' + String(c.text || '').trim()
        )).join('\n\n') + '\n';
    }

    function findActiveCaption(state, t) {
        if (!state.captionsEnabled) return null;
        if (state.liveInterimCaption && state.liveInterimCaption.text) {
            return state.liveInterimCaption;
        }
        const list = state.captions || [];
        let found = null;
        for (let i = 0; i < list.length; i++) {
            const c = list[i];
            if (t >= c.start && t <= c.end && String(c.text || '').trim() !== '') {
                found = c;
            }
        }
        return found;
    }

    function wrapWordsIntoLines(ctx, words, maxLineWidth) {
        const lines = [];
        let curLine = [];
        let curWordsCount = 0;

        words.forEach((word, globalIdx) => {
            const testStr = curLine.map((w) => w.word).concat(word).join(' ');
            if (curLine.length > 0 && ctx.measureText(testStr).width > maxLineWidth) {
                lines.push(curLine);
                curLine = [{ word, idx: globalIdx }];
            } else {
                curLine.push({ word, idx: globalIdx });
            }
            curWordsCount++;
        });
        if (curLine.length) lines.push(curLine);
        return { lines, totalWords: curWordsCount };
    }

    function draw(ctx, canvas, state, t) {
        if (!ctx || !canvas) return;
        const cap = findActiveCaption(state, t);
        if (!cap) return;

        const cleanText = String(cap.text || '').replace(/\s+/g, ' ').trim();
        if (!cleanText) return;

        const W = canvas.width;
        const H = canvas.height;
        const sizeFactor = ({
            small: 0.034,
            medium: 0.044,
            large: 0.055,
            xlarge: 0.068
        })[state.captionSize || 'medium'] || 0.044;

        const fontSize = Math.max(16, Math.round(H * sizeFactor));
        const lineHeight = Math.round(fontSize * 1.28);
        const padX = Math.round(fontSize * 0.55);
        const padY = Math.round(fontSize * 0.34);

        ctx.save();
        ctx.font = '800 ' + fontSize + 'px "Plus Jakarta Sans", system-ui, -apple-system, sans-serif';
        ctx.textBaseline = 'middle';
        ctx.textAlign = 'left';

        const words = cleanText.split(/\s+/).filter(Boolean);
        const { lines, totalWords } = wrapWordsIntoLines(ctx, words, W * 0.84);
        if (!lines.length) {
            ctx.restore();
            return;
        }

        const spaceW = ctx.measureText(' ').width;
        const lineWidths = lines.map((ln) => {
            let lw = 0;
            ln.forEach((item, i) => {
                lw += ctx.measureText(item.word).width + (i > 0 ? spaceW : 0);
            });
            return lw;
        });

        const maxLineW = Math.max(...lineWidths);
        const boxW = Math.min(W * 0.92, maxLineW + padX * 2);
        const boxH = lines.length * lineHeight + padY * 2;

        let anchorY;
        if (state.captionPos === 'top') {
            anchorY = H * 0.13 + boxH / 2;
        } else if (state.captionPos === 'middle') {
            anchorY = H * 0.5;
        } else {
            const bottomFactor = state.watermarkEnabled ? 0.81 : 0.86;
            anchorY = H * bottomFactor - boxH / 2;
        }
        anchorY = clamp(anchorY, boxH / 2 + 12, H - boxH / 2 - 12);

        const boxX = (W - boxW) / 2;
        const boxY = anchorY - boxH / 2;
        const style = state.captionStyle || 'karaoke_yellow';
        const hiColor = state.captionHighlightColor || '#facc15';

        // Latar kotak / pil subtitle
        if (style === 'box_dark' || style === 'karaoke_yellow' || style === 'pill_accent') {
            ctx.save();
            ctx.beginPath();
            const rad = style === 'pill_accent' ? Math.min(24, boxH / 2) : Math.round(fontSize * 0.35);
            if (typeof ctx.roundRect === 'function') {
                ctx.roundRect(boxX, boxY, boxW, boxH, rad);
            } else {
                ctx.rect(boxX, boxY, boxW, boxH);
            }
            if (style === 'box_dark') {
                ctx.fillStyle = 'rgba(2, 6, 23, 0.78)';
                ctx.fill();
            } else if (style === 'karaoke_yellow') {
                ctx.fillStyle = 'rgba(2, 6, 23, 0.58)';
                ctx.fill();
            } else {
                ctx.fillStyle = 'rgba(15, 23, 42, 0.88)';
                ctx.fill();
                ctx.lineWidth = Math.max(2, Math.round(fontSize * 0.08));
                ctx.strokeStyle = hiColor;
                ctx.stroke();
            }
            ctx.restore();
        }

        const dur = Math.max(0.15, (cap.end || 0) - (cap.start || 0));
        const prog = clamp((t - (cap.start || 0)) / dur, 0, 0.999);
        const activeWordIdx = (state.captionWordHighlight && !cap.isInterim)
            ? Math.floor(prog * totalWords)
            : -1;

        lines.forEach((ln, li) => {
            const lw = lineWidths[li];
            let cursorX = (W - lw) / 2;
            const cy = boxY + padY + li * lineHeight + lineHeight / 2;

            ln.forEach((item, wi) => {
                if (wi > 0) cursorX += spaceW;
                const isActive = item.idx === activeWordIdx;

                ctx.save();
                ctx.lineJoin = 'round';
                ctx.miterLimit = 2;
                ctx.lineWidth = style === 'clean_outline'
                    ? Math.max(3, Math.round(fontSize * 0.22))
                    : Math.max(2, Math.round(fontSize * 0.14));
                ctx.strokeStyle = 'rgba(0, 0, 0, 0.92)';
                ctx.shadowColor = 'rgba(0, 0, 0, 0.65)';
                ctx.shadowBlur = Math.round(fontSize * 0.18);
                ctx.shadowOffsetY = 2;

                ctx.strokeText(item.word, cursorX, cy);
                ctx.fillStyle = isActive ? hiColor : '#ffffff';
                ctx.fillText(item.word, cursorX, cy);
                ctx.restore();

                cursorX += ctx.measureText(item.word).width;
            });
        });

        ctx.restore();
    }

    const TRANSFORMERS_CDN = 'https://cdn.jsdelivr.net/npm/@huggingface/transformers@3';
    const DEFAULT_WHISPER_MODEL = 'onnx-community/whisper-base';
    let cachedWhisperWorker = null;
    let cachedMainTranscriber = null;
    let cachedMainModelId = '';

    function mapWhisperLang(langCode) {
        if (langCode === 'en-US') return 'english';
        return 'indonesian';
    }

    function normalizeAudioForStt(samples) {
        const len = samples ? samples.length : 0;
        const out = new Float32Array(len);
        let peak = 0;
        for (let i = 0; i < len; i++) {
            const v = Math.abs(samples[i]);
            if (v > peak) peak = v;
        }
        const gain = (peak > 0.002 && peak < 0.45) ? Math.min(12, 0.78 / peak) : 1;
        for (let i = 0; i < len; i++) {
            out[i] = clamp(samples[i] * gain, -1, 1);
        }
        return out;
    }

    function formatDownloadProgress(data, onStatus) {
        if (!data || typeof onStatus !== 'function') return;
        if (data.status === 'progress' && typeof data.progress === 'number') {
            const shortFile = String(data.file || 'model').split('/').pop();
            onStatus('Mengunduh AI suara gratis (' + shortFile + '): ' + Math.round(data.progress) + '% — hanya sekali download');
        } else if (data.status === 'initiate') {
            onStatus('Menyiapkan komponen AI suara gratis di browser...');
        } else if (data.status === 'ready') {
            onStatus('Model siap! Mengenali ucapan dalam audio video...');
        }
    }

    function runWhisperInWorker(audioCopy, modelId, language, onStatus) {
        return new Promise((resolve, reject) => {
            if (typeof Worker !== 'function') {
                reject(new Error('Worker tidak tersedia'));
                return;
            }
            try {
                if (!cachedWhisperWorker) {
                    const workerSrc = [
                        "import { pipeline, env } from '" + TRANSFORMERS_CDN + "';",
                        "env.allowLocalModels = false;",
                        "let activePipe = null;",
                        "let activeModel = '';",
                        "self.onmessage = async (ev) => {",
                        "  const msg = ev.data || {};",
                        "  if (msg.type !== 'run') return;",
                        "  try {",
                        "    if (!activePipe || activeModel !== msg.model) {",
                        "      activePipe = await pipeline('automatic-speech-recognition', msg.model, {",
                        "        dtype: 'q8',",
                        "        device: 'wasm',",
                        "        progress_callback: (d) => self.postMessage({ type: 'progress', data: d })",
                        "      });",
                        "      activeModel = msg.model;",
                        "    }",
                        "    self.postMessage({ type: 'status', text: 'Mengenali ucapan dari audio video...' });",
                        "    const out = await activePipe(msg.audio, {",
                        "      language: msg.language || 'indonesian',",
                        "      task: 'transcribe',",
                        "      return_timestamps: true,",
                        "      chunk_length_s: 30,",
                        "      stride_length_s: 5",
                        "    });",
                        "    self.postMessage({ type: 'done', result: out });",
                        "  } catch (err) {",
                        "    self.postMessage({ type: 'error', error: (err && err.message) ? err.message : String(err) });",
                        "  }",
                        "};"
                    ].join('\n');
                    const blobUrl = URL.createObjectURL(new Blob([workerSrc], { type: 'text/javascript' }));
                    cachedWhisperWorker = new Worker(blobUrl, { type: 'module' });
                    setTimeout(() => { try { URL.revokeObjectURL(blobUrl); } catch (e) {} }, 15000);
                }
            } catch (err) {
                cachedWhisperWorker = null;
                reject(err);
                return;
            }

            const w = cachedWhisperWorker;
            const cleanup = () => {
                w.onmessage = null;
                w.onerror = null;
            };

            w.onmessage = (ev) => {
                const msg = ev.data || {};
                if (msg.type === 'progress') {
                    formatDownloadProgress(msg.data, onStatus);
                } else if (msg.type === 'status' && typeof onStatus === 'function') {
                    onStatus(msg.text || 'Memproses audio...');
                } else if (msg.type === 'done') {
                    cleanup();
                    resolve(msg.result);
                } else if (msg.type === 'error') {
                    cleanup();
                    reject(new Error(msg.error || 'Transkrip browser gagal'));
                }
            };
            w.onerror = (ev) => {
                cleanup();
                try { w.terminate(); } catch (e) {}
                cachedWhisperWorker = null;
                reject(new Error('Worker modul gagal dimuat: ' + ((ev && ev.message) || 'unknown')));
            };

            w.postMessage(
                { type: 'run', model: modelId, language, audio: audioCopy },
                [audioCopy.buffer]
            );
        });
    }

    async function runWhisperOnMainThread(audioCopy, modelId, language, onStatus) {
        const mod = await import(TRANSFORMERS_CDN);
        if (mod.env) {
            mod.env.allowLocalModels = false;
        }
        if (!cachedMainTranscriber || cachedMainModelId !== modelId) {
            cachedMainTranscriber = await mod.pipeline('automatic-speech-recognition', modelId, {
                dtype: 'q8',
                device: 'wasm',
                progress_callback: (d) => formatDownloadProgress(d, onStatus)
            });
            cachedMainModelId = modelId;
        }
        if (typeof onStatus === 'function') {
            onStatus('Mengenali ucapan dari audio video...');
        }
        return cachedMainTranscriber(audioCopy, {
            language,
            task: 'transcribe',
            return_timestamps: true,
            chunk_length_s: 30,
            stride_length_s: 5
        });
    }

    function chunkHasAudioSignal(rmsInfo, sampleRate, startSec, endSec) {
        if (!rmsInfo || !rmsInfo.nFrames) return true;
        const rate = sampleRate || 16000;
        const secPerFrame = rmsInfo.hop / rate;
        const f0 = Math.max(0, Math.floor((startSec - 0.35) / secPerFrame));
        const f1 = Math.min(rmsInfo.nFrames - 1, Math.ceil((endSec + 0.35) / secPerFrame));
        let maxV = 0;
        for (let f = f0; f <= f1; f++) {
            if (rmsInfo.rms[f] > maxV) maxV = rmsInfo.rms[f];
        }
        return maxV >= 0.0009;
    }

    function isNoiseMarkerOnly(text) {
        const t = String(text || '').trim();
        if (!t) return true;
        if (t.startsWith('[') && t.endsWith(']') && t.indexOf(']') === t.length - 1) return true;
        if (t.startsWith('(') && t.endsWith(')') && t.indexOf(')') === t.length - 1) return true;
        const stripped = t.replace(/[\s♪🎵]+/g, '');
        return stripped === '';
    }

    async function transcribeFreeLocalWhisper(samples, sampleRate, opts) {
        const options = opts || {};
        const totalDur = Math.max(0.5, Number(options.totalDuration) || (samples.length / sampleRate));
        const maxWords = Math.max(2, Number(options.maxWords) || 6);
        const makeId = typeof options.makeId === 'function' ? options.makeId : () => ('cap_' + Math.random().toString(36).slice(2, 9));
        const onStatus = options.onStatus;
        const lang = mapWhisperLang(options.lang || 'id-ID');
        const modelId = options.model || DEFAULT_WHISPER_MODEL;

        const normAudio = normalizeAudioForStt(samples);
        const rmsInfo = computeRmsFrames(samples, sampleRate, 40);

        let result;
        try {
            const copyForWorker = new Float32Array(normAudio);
            result = await runWhisperInWorker(copyForWorker, modelId, lang, onStatus);
        } catch (workerErr) {
            const msg = String((workerErr && workerErr.message) || '');
            const isWorkerBootIssue = msg.indexOf('Worker tidak tersedia') !== -1
                || msg.indexOf('Worker modul gagal dimuat') !== -1;
            if (!isWorkerBootIssue) {
                throw workerErr;
            }
            result = await runWhisperOnMainThread(normAudio, modelId, lang, onStatus);
        }

        const rawChunks = Array.isArray(result && result.chunks) ? result.chunks : [];
        const outCues = [];

        rawChunks.forEach((chunk) => {
            if (!chunk) return;
            const txt = String(chunk.text || '').replace(/\s+/g, ' ').trim();
            if (isNoiseMarkerOnly(txt)) return;

            const ts = Array.isArray(chunk.timestamp) ? chunk.timestamp : [0, null];
            const s = round2(clamp(Number(ts[0]) || 0, 0, Math.max(0, totalDur - 0.2)));
            const rawE = (ts[1] !== null && ts[1] !== undefined && Number.isFinite(Number(ts[1])))
                ? Number(ts[1])
                : Math.min(totalDur, s + Math.max(1.2, txt.split(/\s+/).length * 0.48));
            const e = round2(clamp(Math.max(s + 0.35, rawE), s + 0.35, totalDur));

            if (!chunkHasAudioSignal(rmsInfo, sampleRate, s, e)) return;

            const parts = splitIntoWordChunks(txt, maxWords);
            if (parts.length <= 1) {
                outCues.push({ id: makeId(), start: s, end: e, text: txt });
                return;
            }
            const span = Math.max(0.4, e - s);
            const totalChars = parts.reduce((acc, p) => acc + Math.max(2, p.length), 0);
            let cur = s;
            parts.forEach((part, idx) => {
                const dur = idx === parts.length - 1 ? Math.max(0.35, e - cur) : Math.max(0.35, (Math.max(2, part.length) / totalChars) * span);
                const partEnd = idx === parts.length - 1 ? e : Math.min(e, cur + dur);
                outCues.push({ id: makeId(), start: round2(cur), end: round2(Math.max(cur + 0.3, partEnd)), text: part });
                cur = partEnd;
            });
        });

        if (!outCues.length && result && typeof result.text === 'string') {
            const cleaned = result.text.replace(/\s+/g, ' ').trim();
            if (!isNoiseMarkerOnly(cleaned)) {
                const speechSegs = Array.isArray(options.speechSegments) && options.speechSegments.length
                    ? options.speechSegments
                    : detectSpeechSegments(samples, sampleRate, 3.2);
                return splitScriptIntoCues(cleaned, speechSegs, totalDur, maxWords, makeId);
            }
        }

        return outCues;
    }

    global.SVCaptions = {
        extractTimelineAudio,
        detectSpeechSegments,
        splitScriptIntoCues,
        splitIntoWordChunks,
        transcribeFreeLocalWhisper,
        encodeWav16kMono,
        parseSrt,
        buildSrt,
        draw
    };
})(window);
