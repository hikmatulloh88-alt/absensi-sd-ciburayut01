(function (global) {
    'use strict';

    /**
     * Pure-JS Fast-Start ISO-BMFF MP4 Muxer (moov di depan mdat)
     * Mendukung video H.264 (avc1) + audio AAC (mp4a) dari WebCodecs VideoEncoder / AudioEncoder.
     */
    function toUint8(data) {
        if (!data) return new Uint8Array(0);
        if (data instanceof Uint8Array) return data;
        if (ArrayBuffer.isView(data)) {
            return new Uint8Array(data.buffer, data.byteOffset, data.byteLength);
        }
        if (data instanceof ArrayBuffer) return new Uint8Array(data);
        return new Uint8Array(0);
    }

    function chunkToUint8(encodedChunk) {
        const out = new Uint8Array(encodedChunk.byteLength);
        encodedChunk.copyTo(out);
        return out;
    }

    function isValidAvccPayload(bytes) {
        if (!bytes || bytes.length < 5) return false;
        let pos = 0;
        let count = 0;
        while (pos + 4 <= bytes.length) {
            const len = ((bytes[pos] << 24) | (bytes[pos + 1] << 16) | (bytes[pos + 2] << 8) | bytes[pos + 3]) >>> 0;
            if (len === 0 || pos + 4 + len > bytes.length) return false;
            pos += 4 + len;
            count++;
        }
        return count > 0 && pos === bytes.length;
    }

    function splitAnnexBNals(bytes) {
        const nals = [];
        const len = bytes.length;
        let i = 0;
        let nalStart = -1;

        while (i < len) {
            const is4 = i + 3 < len && bytes[i] === 0 && bytes[i + 1] === 0 && bytes[i + 2] === 0 && bytes[i + 3] === 1;
            const is3 = !is4 && i + 2 < len && bytes[i] === 0 && bytes[i + 1] === 0 && bytes[i + 2] === 1;
            if (is4 || is3) {
                if (nalStart >= 0 && i > nalStart) {
                    nals.push(bytes.subarray(nalStart, i));
                }
                i += is4 ? 4 : 3;
                nalStart = i;
            } else {
                i++;
            }
        }
        if (nalStart >= 0 && nalStart < len) {
            nals.push(bytes.subarray(nalStart, len));
        }
        return nals;
    }

    function buildAvccRecord(spsList, ppsList) {
        if (!spsList.length || !ppsList.length) return null;
        const sps0 = spsList[0];
        const profile = sps0.length > 1 ? sps0[1] : 0x42;
        const compat = sps0.length > 2 ? sps0[2] : 0xE0;
        const level = sps0.length > 3 ? sps0[3] : 0x28;

        let total = 7;
        spsList.forEach((s) => { total += 2 + s.length; });
        ppsList.forEach((p) => { total += 2 + p.length; });

        const out = new Uint8Array(total);
        let pos = 0;
        out[pos++] = 1;
        out[pos++] = profile;
        out[pos++] = compat;
        out[pos++] = level;
        out[pos++] = 0xFF;
        out[pos++] = 0xE0 | Math.min(31, spsList.length);
        for (let i = 0; i < Math.min(31, spsList.length); i++) {
            const s = spsList[i];
            out[pos++] = (s.length >>> 8) & 0xFF;
            out[pos++] = s.length & 0xFF;
            out.set(s, pos);
            pos += s.length;
        }
        out[pos++] = Math.min(255, ppsList.length);
        for (let i = 0; i < Math.min(255, ppsList.length); i++) {
            const p = ppsList[i];
            out[pos++] = (p.length >>> 8) & 0xFF;
            out[pos++] = p.length & 0xFF;
            out.set(p, pos);
            pos += p.length;
        }
        return out;
    }

    function normalizeVideoSample(rawBytes, stateObj) {
        if (isValidAvccPayload(rawBytes)) return rawBytes;
        const nals = splitAnnexBNals(rawBytes);
        if (!nals.length) return rawBytes;

        const sps = [];
        const pps = [];
        const slices = [];
        nals.forEach((n) => {
            const nalType = n[0] & 0x1F;
            if (nalType === 7) sps.push(n);
            else if (nalType === 8) pps.push(n);
            else if (nalType !== 9) slices.push(n);
        });

        if (!stateObj.avcDescription && sps.length && pps.length) {
            stateObj.avcDescription = buildAvccRecord(sps, pps);
        }

        const outNals = slices.length ? slices : nals;
        let total = 0;
        outNals.forEach((n) => { total += 4 + n.length; });
        const out = new Uint8Array(total);
        let pos = 0;
        outNals.forEach((n) => {
            const l = n.length;
            out[pos++] = (l >>> 24) & 0xFF;
            out[pos++] = (l >>> 16) & 0xFF;
            out[pos++] = (l >>> 8) & 0xFF;
            out[pos++] = l & 0xFF;
            out.set(n, pos);
            pos += l;
        });
        return out;
    }

    function stripAdtsIfPresent(bytes) {
        if (!bytes || bytes.length <= 7) return bytes;
        if (bytes[0] === 0xFF && (bytes[1] & 0xF6) === 0xF0) {
            const frameLen = ((bytes[3] & 0x03) << 11) | (bytes[4] << 3) | ((bytes[5] >> 5) & 0x07);
            if (frameLen === bytes.length) {
                const headerLen = (bytes[1] & 0x01) ? 7 : 9;
                if (bytes.length > headerLen) {
                    return bytes.subarray(headerLen);
                }
            }
        }
        return bytes;
    }

    function buildAudioSpecificConfig(sampleRate, channels) {
        const rates = [96000, 88200, 64000, 48000, 44100, 32000, 24000, 22050, 16000, 12000, 11025, 8000, 7350];
        let srIdx = rates.indexOf(sampleRate);
        if (srIdx < 0) srIdx = 3; // 48000Hz fallback
        const chCfg = Math.min(7, Math.max(1, channels || 2));
        const aot = 2; // AAC-LC
        const b0 = ((aot << 3) | (srIdx >> 1)) & 0xFF;
        const b1 = (((srIdx & 1) << 7) | (chCfg << 3)) & 0xFF;
        return new Uint8Array([b0, b1]);
    }

    /* ==================== BINARY BOX WRITER HELPERS ==================== */
    function u16(v) {
        return new Uint8Array([(v >>> 8) & 0xFF, v & 0xFF]);
    }

    function u32(v) {
        const x = v >>> 0;
        return new Uint8Array([(x >>> 24) & 0xFF, (x >>> 16) & 0xFF, (x >>> 8) & 0xFF, x & 0xFF]);
    }

    function strBytes(s) {
        const arr = new Uint8Array(s.length);
        for (let i = 0; i < s.length; i++) {
            arr[i] = s.charCodeAt(i) & 0xFF;
        }
        return arr;
    }

    function concat(parts) {
        let len = 0;
        for (let i = 0; i < parts.length; i++) {
            len += parts[i].length;
        }
        const out = new Uint8Array(len);
        let pos = 0;
        for (let i = 0; i < parts.length; i++) {
            out.set(parts[i], pos);
            pos += parts[i].length;
        }
        return out;
    }

    function box(type, ...children) {
        let payloadLen = 0;
        for (let i = 0; i < children.length; i++) {
            payloadLen += children[i].length;
        }
        const out = new Uint8Array(8 + payloadLen);
        const total = out.length >>> 0;
        out[0] = (total >>> 24) & 0xFF;
        out[1] = (total >>> 16) & 0xFF;
        out[2] = (total >>> 8) & 0xFF;
        out[3] = total & 0xFF;
        out[4] = type.charCodeAt(0);
        out[5] = type.charCodeAt(1);
        out[6] = type.charCodeAt(2);
        out[7] = type.charCodeAt(3);
        let pos = 8;
        for (let i = 0; i < children.length; i++) {
            out.set(children[i], pos);
            pos += children[i].length;
        }
        return out;
    }

    function fullBox(type, version, flags, ...children) {
        const vf = new Uint8Array([
            version & 0xFF,
            (flags >>> 16) & 0xFF,
            (flags >>> 8) & 0xFF,
            flags & 0xFF
        ]);
        return box(type, vf, ...children);
    }

    function matrixIdentity() {
        return concat([
            u32(0x00010000), u32(0), u32(0),
            u32(0), u32(0x00010000), u32(0),
            u32(0), u32(0), u32(0x40000000)
        ]);
    }

    function computeDeltaList(samples, timescale, defaultTicks) {
        const n = samples.length;
        if (!n) return { deltas: [], totalTicks: 0 };

        const firstUs = samples[0].timestampUs;
        const ticks = new Array(n);
        for (let i = 0; i < n; i++) {
            const relUs = Math.max(0, samples[i].timestampUs - firstUs);
            ticks[i] = Math.round((relUs * timescale) / 1000000);
        }

        const deltas = new Array(n);
        let acc = 0;
        for (let i = 0; i < n - 1; i++) {
            const d = Math.max(1, ticks[i + 1] - acc);
            deltas[i] = d;
            acc += d;
        }
        deltas[n - 1] = n >= 2 ? deltas[n - 2] : Math.max(1, defaultTicks);
        return { deltas, totalTicks: acc + deltas[n - 1] };
    }

    function buildStts(deltas) {
        const runs = [];
        for (let i = 0; i < deltas.length; i++) {
            const d = deltas[i];
            if (runs.length && runs[runs.length - 1].delta === d) {
                runs[runs.length - 1].count++;
            } else {
                runs.push({ count: 1, delta: d });
            }
        }
        const buf = new Uint8Array(4 + runs.length * 8);
        const dv = new DataView(buf.buffer);
        dv.setUint32(0, runs.length);
        for (let i = 0; i < runs.length; i++) {
            dv.setUint32(4 + i * 8, runs[i].count);
            dv.setUint32(8 + i * 8, runs[i].delta);
        }
        return fullBox('stts', 0, 0, buf);
    }

    function buildStss(samples) {
        const keys = [];
        for (let i = 0; i < samples.length; i++) {
            if (samples[i].isKey) keys.push(i + 1);
        }
        if (!keys.length) return null;
        const buf = new Uint8Array(4 + keys.length * 4);
        const dv = new DataView(buf.buffer);
        dv.setUint32(0, keys.length);
        for (let i = 0; i < keys.length; i++) {
            dv.setUint32(4 + i * 4, keys[i]);
        }
        return fullBox('stss', 0, 0, buf);
    }

    function buildStscSingle() {
        const buf = new Uint8Array(16);
        const dv = new DataView(buf.buffer);
        dv.setUint32(0, 1); // entry_count
        dv.setUint32(4, 1); // first_chunk
        dv.setUint32(8, 1); // samples_per_chunk
        dv.setUint32(12, 1); // sample_description_index
        return fullBox('stsc', 0, 0, buf);
    }

    function buildStsz(samples) {
        const buf = new Uint8Array(8 + samples.length * 4);
        const dv = new DataView(buf.buffer);
        dv.setUint32(0, 0); // variable sample size
        dv.setUint32(4, samples.length);
        for (let i = 0; i < samples.length; i++) {
            dv.setUint32(8 + i * 4, samples[i].data.length);
        }
        return fullBox('stsz', 0, 0, buf);
    }

    function buildStco(samples, mdatPayloadStart) {
        const buf = new Uint8Array(4 + samples.length * 4);
        const dv = new DataView(buf.buffer);
        dv.setUint32(0, samples.length);
        for (let i = 0; i < samples.length; i++) {
            dv.setUint32(4 + i * 4, (mdatPayloadStart + samples[i].relOffset) >>> 0);
        }
        return fullBox('stco', 0, 0, buf);
    }

    function buildEsdsBox(asc, bitrate) {
        const ascLen = asc.length;
        const avgBr = Math.max(32000, bitrate || 128000);
        const buf = new Uint8Array(25 + ascLen);
        let p = 0;

        buf[p++] = 0x03; // ES_Descriptor
        buf[p++] = 23 + ascLen;
        buf[p++] = 0x00; buf[p++] = 0x02; // ES_ID
        buf[p++] = 0x00; // flags

        buf[p++] = 0x04; // DecoderConfigDescriptor
        buf[p++] = 15 + ascLen;
        buf[p++] = 0x40; // MPEG-4 Audio (AAC)
        buf[p++] = 0x15; // AudioStream
        buf[p++] = 0x00; buf[p++] = 0x00; buf[p++] = 0x00; // bufferSizeDB

        const dv = new DataView(buf.buffer);
        dv.setUint32(p, avgBr); p += 4; // maxBitrate
        dv.setUint32(p, avgBr); p += 4; // avgBitrate

        buf[p++] = 0x05; // DecoderSpecificInfo
        buf[p++] = ascLen;
        buf.set(asc, p);
        p += ascLen;

        buf[p++] = 0x06; // SLConfigDescriptor
        buf[p++] = 0x01;
        buf[p++] = 0x02;

        return fullBox('esds', 0, 0, buf);
    }

    function createMuxer(options) {
        const opts = options || {};
        const width = Math.max(2, Number(opts.width) || 1280);
        const height = Math.max(2, Number(opts.height) || 720);
        const fps = Math.max(1, Number(opts.fps) || 30);
        const sampleRate = Number(opts.sampleRate) || 48000;
        const channels = Number(opts.channels) || 2;
        const audioBitrate = Number(opts.audioBitrate) || 128000;

        const stateObj = {
            avcDescription: null,
            audioDescription: null
        };
        const videoSamples = [];
        const audioSamples = [];

        function addVideoChunk(encodedChunk, meta) {
            if (!encodedChunk || encodedChunk.byteLength === 0) return;
            if (meta && meta.decoderConfig && meta.decoderConfig.description && !stateObj.avcDescription) {
                stateObj.avcDescription = new Uint8Array(toUint8(meta.decoderConfig.description));
            }
            const raw = chunkToUint8(encodedChunk);
            const data = normalizeVideoSample(raw, stateObj);
            videoSamples.push({
                kind: 'v',
                data,
                timestampUs: Math.max(0, Number(encodedChunk.timestamp) || 0),
                isKey: encodedChunk.type === 'key',
                relOffset: 0
            });
        }

        function addAudioChunk(encodedChunk, meta) {
            if (!encodedChunk || encodedChunk.byteLength === 0) return;
            if (meta && meta.decoderConfig && meta.decoderConfig.description && !stateObj.audioDescription) {
                stateObj.audioDescription = new Uint8Array(toUint8(meta.decoderConfig.description));
            }
            const raw = chunkToUint8(encodedChunk);
            const data = stripAdtsIfPresent(raw);
            if (!data.length) return;
            audioSamples.push({
                kind: 'a',
                data,
                timestampUs: Math.max(0, Number(encodedChunk.timestamp) || 0),
                relOffset: 0
            });
        }

        function finalize() {
            if (!videoSamples.length) {
                throw new Error('Tidak ada frame video untuk digabungkan ke MP4.');
            }
            if (!stateObj.avcDescription) {
                throw new Error('Konfigurasi decoder H.264 (avcC) tidak tersedia dari browser.');
            }

            // Interleave sample berdasarkan timestamp agar pemutaran & streaming mulus
            const allSamples = videoSamples.concat(audioSamples);
            allSamples.sort((a, b) => a.timestampUs - b.timestampUs);

            let mdatPayloadLen = 0;
            for (let i = 0; i < allSamples.length; i++) {
                allSamples[i].relOffset = mdatPayloadLen;
                mdatPayloadLen += allSamples[i].data.length;
            }

            const vDefaultTicks = Math.max(1, Math.round(90000 / fps));
            const vTiming = computeDeltaList(videoSamples, 90000, vDefaultTicks);
            const videoDurationMs = Math.max(1, Math.round((vTiming.totalTicks / 90000) * 1000));

            const hasAudio = audioSamples.length > 0;
            const aTiming = hasAudio ? computeDeltaList(audioSamples, sampleRate, 1024) : { deltas: [], totalTicks: 0 };
            const audioDurationMs = hasAudio ? Math.max(1, Math.round((aTiming.totalTicks / sampleRate) * 1000)) : 0;

            const movieDurationMs = Math.max(videoDurationMs, audioDurationMs, 1);
            const ftyp = box('ftyp', strBytes('isom'), u32(0x00000200), strBytes('isom'), strBytes('iso2'), strBytes('avc1'), strBytes('mp41'));

            const buildDinf = () => box('dinf', fullBox('dref', 0, 0, u32(1), fullBox('url ', 0, 1)));

            const buildMoov = (mdatPayloadStart) => {
                const mvhd = fullBox(
                    'mvhd', 0, 0,
                    u32(0), u32(0),
                    u32(1000),
                    u32(movieDurationMs),
                    u32(0x00010000),
                    u16(0x0100),
                    new Uint8Array(10),
                    matrixIdentity(),
                    new Uint8Array(24),
                    u32(hasAudio ? 3 : 2)
                );

                // Track 1: Video (H.264 / avc1)
                const vTkhd = fullBox(
                    'tkhd', 0, 3,
                    u32(0), u32(0),
                    u32(1),
                    u32(0),
                    u32(videoDurationMs),
                    new Uint8Array(8),
                    u16(0), u16(0), u16(0), u16(0),
                    matrixIdentity(),
                    u32((width * 65536) >>> 0),
                    u32((height * 65536) >>> 0)
                );
                const vMdhd = fullBox('mdhd', 0, 0, u32(0), u32(0), u32(90000), u32(vTiming.totalTicks), u16(0x55C4), u16(0));
                const vHdlr = fullBox('hdlr', 0, 0, u32(0), strBytes('vide'), new Uint8Array(12), strBytes('VideoHandler\0'));
                const vVmhd = fullBox('vmhd', 0, 1, u16(0), u16(0), u16(0), u16(0));

                const avcC = box('avcC', stateObj.avcDescription);
                const avc1 = box(
                    'avc1',
                    new Uint8Array(6), u16(1),
                    new Uint8Array(16),
                    u16(width), u16(height),
                    u32(0x00480000), u32(0x00480000),
                    u32(0),
                    u16(1),
                    new Uint8Array(32),
                    u16(0x0018),
                    u16(0xFFFF),
                    avcC
                );
                const vStsd = fullBox('stsd', 0, 0, u32(1), avc1);
                const vStss = buildStss(videoSamples);
                const vStblParts = [
                    vStsd,
                    buildStts(vTiming.deltas),
                    ...(vStss ? [vStss] : []),
                    buildStscSingle(),
                    buildStsz(videoSamples),
                    buildStco(videoSamples, mdatPayloadStart)
                ];
                const vTrak = box(
                    'trak',
                    vTkhd,
                    box('mdia', vMdhd, vHdlr, box('minf', vVmhd, buildDinf(), box('stbl', ...vStblParts)))
                );

                const tracks = [vTrak];

                // Track 2: Audio (AAC / mp4a)
                if (hasAudio) {
                    const aTkhd = fullBox(
                        'tkhd', 0, 3,
                        u32(0), u32(0),
                        u32(2),
                        u32(0),
                        u32(audioDurationMs),
                        new Uint8Array(8),
                        u16(0), u16(0), u16(0x0100), u16(0),
                        matrixIdentity(),
                        u32(0), u32(0)
                    );
                    const aMdhd = fullBox('mdhd', 0, 0, u32(0), u32(0), u32(sampleRate), u32(aTiming.totalTicks), u16(0x55C4), u16(0));
                    const aHdlr = fullBox('hdlr', 0, 0, u32(0), strBytes('soun'), new Uint8Array(12), strBytes('SoundHandler\0'));
                    const aSmhd = fullBox('smhd', 0, 0, u16(0), u16(0));

                    const asc = stateObj.audioDescription && stateObj.audioDescription.length
                        ? stateObj.audioDescription
                        : buildAudioSpecificConfig(sampleRate, channels);
                    const esds = buildEsdsBox(asc, audioBitrate);
                    const mp4a = box(
                        'mp4a',
                        new Uint8Array(6), u16(1),
                        new Uint8Array(8),
                        u16(channels), u16(16),
                        u16(0), u16(0),
                        u32((sampleRate * 65536) >>> 0),
                        esds
                    );
                    const aStsd = fullBox('stsd', 0, 0, u32(1), mp4a);
                    const aStbl = box(
                        'stbl',
                        aStsd,
                        buildStts(aTiming.deltas),
                        buildStscSingle(),
                        buildStsz(audioSamples),
                        buildStco(audioSamples, mdatPayloadStart)
                    );
                    const aTrak = box(
                        'trak',
                        aTkhd,
                        box('mdia', aMdhd, aHdlr, box('minf', aSmhd, buildDinf(), aStbl))
                    );
                    tracks.push(aTrak);
                }

                return box('moov', mvhd, ...tracks);
            };

            const moovDummy = buildMoov(0);
            const mdatPayloadStart = ftyp.length + moovDummy.length + 8;
            if (mdatPayloadStart + mdatPayloadLen > 0xFFFFFFFF) {
                throw new Error('Ukuran file melebihi batas MP4 32-bit (4GB). Pilih kualitas lebih ringan atau potong klip.');
            }
            const moovFinal = buildMoov(mdatPayloadStart);
            const mdatHeader = concat([u32(8 + mdatPayloadLen), strBytes('mdat')]);

            const blobParts = [ftyp, moovFinal, mdatHeader];
            for (let i = 0; i < allSamples.length; i++) {
                blobParts.push(allSamples[i].data);
            }

            return {
                blob: new Blob(blobParts, { type: 'video/mp4' }),
                videoFrames: videoSamples.length,
                audioFrames: audioSamples.length,
                durationMs: movieDurationMs
            };
        }

        return {
            addVideoChunk,
            addAudioChunk,
            finalize
        };
    }

    global.SVMp4Muxer = {
        createMuxer
    };
})(window);
