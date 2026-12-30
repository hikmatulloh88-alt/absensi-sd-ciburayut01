(function (global) {
    'use strict';

    const decodedCache = new WeakMap();

    function clamp(val, min, max) {
        return Math.min(max, Math.max(min, val));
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
        if (!file) return null;
        const cached = decodedCache.get(file);
        if (cached && cached.sampleRate === targetRate) {
            return cached;
        }

        const AudioCtx = global.AudioContext || global.webkitAudioContext;
        if (!AudioCtx) return null;

        const ctx = new AudioCtx();
        try {
            const buf = await file.arrayBuffer();
            const audioBuf = await ctx.decodeAudioData(buf.slice(0));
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
        } finally {
            try { await ctx.close(); } catch (e) {}
        }
    }

    async function extractTimelineAudio(segments, totalDuration) {
        const rate = 16000;
        const totalSamples = Math.max(1, Math.ceil((totalDuration || 1) * rate));
        const mix = new Float32Array(totalSamples);
        let hasAudio = false;

        for (let i = 0; i < segments.length; i++) {
            const seg = segments[i];
            if (!seg || !seg.clip || !seg.clip.file) continue;
            const decoded = await decodeClipMono(seg.clip.file, rate);
            if (!decoded || !decoded.samples.length) continue;

            hasAudio = true;
            const vol = clamp((seg.clip.volume ?? 100) / 100, 0, 1.5);
            const trimStartIdx = Math.max(0, Math.floor((seg.clip.trimStart || 0) * rate));
            const trimEndIdx = Math.min(decoded.samples.length, Math.floor((seg.clip.trimEnd || seg.clip.duration) * rate));
            const destStartIdx = Math.max(0, Math.floor(seg.start * rate));
            const len = Math.max(0, Math.min(trimEndIdx - trimStartIdx, totalSamples - destStartIdx));

            for (let k = 0; k < len; k++) {
                mix[destStartIdx + k] = clamp(mix[destStartIdx + k] + decoded.samples[trimStartIdx + k] * vol, -1, 1);
            }
        }

        return { sampleRate: rate, samples: mix, hasAudio };
    }

    function detectSpeechSegments(samples, sampleRate, maxCueDurSec) {
        const frameMs = 40;
        const hop = Math.max(160, Math.round((sampleRate * frameMs) / 1000));
        const nFrames = Math.floor(samples.length / hop);
        if (nFrames <= 0) return [];

        const rms = new Float32Array(nFrames);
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

        if (maxRms < 0.0025) {
            return [];
        }

        const sorted = Array.from(rms).sort((a, b) => a - b);
        const noiseFloor = sorted[Math.floor(sorted.length * 0.25)] || 0;
        const threshold = Math.min(0.055, Math.max(0.007, noiseFloor * 2.5, maxRms * 0.13));

        const active = new Uint8Array(nFrames);
        for (let f = 0; f < nFrames; f++) {
            active[f] = rms[f] >= threshold ? 1 : 0;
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
                if (e - s >= 0.26) rawSegs.push({ start: s, end: e });
                segStart = -1;
            }
        }
        if (segStart !== -1) {
            const s = Math.max(0, segStart * secPerFrame - 0.06);
            const e = totalDur;
            if (e - s >= 0.26) rawSegs.push({ start: s, end: e });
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

    global.SVCaptions = {
        extractTimelineAudio,
        detectSpeechSegments,
        splitScriptIntoCues,
        splitIntoWordChunks,
        encodeWav16kMono,
        parseSrt,
        buildSrt,
        draw
    };
})(window);
