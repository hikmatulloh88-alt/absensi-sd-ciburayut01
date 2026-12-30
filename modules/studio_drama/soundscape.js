(function (global) {
    'use strict';

    // Generator musik suasana & efek suara 100% Web Audio sintetis (tanpa file MP3 eksternal)
    function createMoodPlayer(audioCtx, targetNode) {
        let activeMood = 'none';
        let timerId = null;
        let activeNodes = [];
        const moodGain = audioCtx.createGain();
        moodGain.gain.value = 0.45;
        moodGain.connect(targetNode);

        function stopAllNodes() {
            if (timerId) {
                clearInterval(timerId);
                timerId = null;
            }
            const list = activeNodes.splice(0, activeNodes.length);
            list.forEach((n) => {
                try { if (typeof n.stop === 'function') n.stop(); } catch (e) {}
                try { n.disconnect(); } catch (e2) {}
            });
        }

        function createNoiseSource(filterType, freq, qVal, gainVal) {
            const sampleRate = audioCtx.sampleRate || 44100;
            const len = sampleRate * 2;
            const buf = audioCtx.createBuffer(1, len, sampleRate);
            const data = buf.getChannelData(0);
            let lastOut = 0;
            for (let i = 0; i < len; i++) {
                const white = Math.random() * 2 - 1;
                lastOut = (lastOut + 0.035 * white) / 1.035;
                data[i] = lastOut * 2.2;
            }
            const src = audioCtx.createBufferSource();
            src.buffer = buf;
            src.loop = true;
            const filter = audioCtx.createBiquadFilter();
            filter.type = filterType;
            filter.frequency.value = freq;
            filter.Q.value = qVal || 1;
            const g = audioCtx.createGain();
            g.gain.value = gainVal;
            src.connect(filter);
            filter.connect(g);
            g.connect(moodGain);
            src.start();
            activeNodes.push(src, filter, g);
            return g;
        }

        function playTone(freq, type, durSec, peakGain, delaySec) {
            const now = audioCtx.currentTime + (delaySec || 0);
            const osc = audioCtx.createOscillator();
            const g = audioCtx.createGain();
            osc.type = type || 'sine';
            osc.frequency.setValueAtTime(freq, now);
            g.gain.setValueAtTime(0.0001, now);
            g.gain.linearRampToValueAtTime(peakGain || 0.12, now + Math.min(0.08, durSec * 0.25));
            g.gain.exponentialRampToValueAtTime(0.0001, now + durSec);
            osc.connect(g);
            g.connect(moodGain);
            osc.start(now);
            osc.stop(now + durSec + 0.03);
        }

        function startMood(mood) {
            stopAllNodes();
            activeMood = mood || 'none';
            if (!mood || mood === 'none') return;

            if (mood === 'hujan') {
                createNoiseSource('bandpass', 950, 0.7, 0.36);
                createNoiseSource('lowpass', 240, 0.8, 0.18);
                return;
            }

            if (mood === 'horor') {
                createNoiseSource('bandpass', 340, 1.4, 0.25);
                const drone = audioCtx.createOscillator();
                const drone2 = audioCtx.createOscillator();
                const g = audioCtx.createGain();
                drone.type = 'sawtooth';
                drone.frequency.value = 55; // A1
                drone2.type = 'sine';
                drone2.frequency.value = 58.27; // Beat disonan lembut
                const lp = audioCtx.createBiquadFilter();
                lp.type = 'lowpass';
                lp.frequency.value = 180;
                g.gain.value = 0.22;
                drone.connect(lp);
                drone2.connect(lp);
                lp.connect(g);
                g.connect(moodGain);
                drone.start();
                drone2.start();
                activeNodes.push(drone, drone2, lp, g);

                let step = 0;
                timerId = setInterval(() => {
                    step++;
                    if (step % 4 === 0) playTone(880 + (step % 3) * 110, 'sine', 1.4, 0.04, 0);
                }, 900);
                return;
            }

            if (mood === 'tegang') {
                const bassNotes = [73.42, 73.42, 87.31, 69.3];
                let idx = 0;
                const tick = () => {
                    playTone(bassNotes[idx % bassNotes.length], 'triangle', 0.48, 0.22, 0);
                    if (idx % 2 === 1) playTone(220, 'sine', 0.12, 0.05, 0.12);
                    idx++;
                };
                tick();
                timerId = setInterval(tick, 520);
                return;
            }

            if (mood === 'haru') {
                const chords = [
                    [220, 261.63, 329.63], // Am
                    [174.61, 220, 261.63], // F
                    [261.63, 329.63, 392.0], // C
                    [196.0, 246.94, 293.66]  // G
                ];
                let idx = 0;
                const playChord = () => {
                    const ch = chords[idx % chords.length];
                    ch.forEach((f, i) => playTone(f, 'sine', 1.9, 0.075, i * 0.09));
                    idx++;
                };
                playChord();
                timerId = setInterval(playChord, 2100);
                return;
            }

            if (mood === 'ceria') {
                const notes = [523.25, 659.25, 783.99, 659.25, 587.33, 659.25, 880, 783.99];
                let idx = 0;
                const playNote = () => {
                    playTone(notes[idx % notes.length], 'triangle', 0.34, 0.11, 0);
                    if (idx % 4 === 0) playTone(261.63, 'sine', 0.65, 0.09, 0);
                    idx++;
                };
                playNote();
                timerId = setInterval(playNote, 420);
            }
        }

        return {
            setMood(mood) {
                if (mood === activeMood && (mood === 'none' || activeNodes.length || timerId)) return;
                startMood(mood);
            },
            setVolume(val01) {
                const v = Math.max(0, Math.min(1, Number(val01) || 0));
                try {
                    moodGain.gain.setTargetAtTime(v, audioCtx.currentTime, 0.05);
                } catch (e) {
                    moodGain.gain.value = v;
                }
            },
            stop() {
                activeMood = 'none';
                stopAllNodes();
            }
        };
    }

    function pickBestVoice(langPrefix) {
        if (!('speechSynthesis' in global)) return null;
        const voices = global.speechSynthesis.getVoices() || [];
        const pref = (langPrefix || 'id').toLowerCase();
        return voices.find((v) => (v.lang || '').toLowerCase().startsWith(pref))
            || voices.find((v) => (v.lang || '').toLowerCase().includes('id'))
            || null;
    }

    function speakLine(text, opts, onDone) {
        if (!('speechSynthesis' in global) || !String(text || '').trim()) {
            if (typeof onDone === 'function') onDone();
            return null;
        }
        try { global.speechSynthesis.cancel(); } catch (e) {}
        const u = new SpeechSynthesisUtterance(String(text));
        const options = opts || {};
        u.lang = options.lang || 'id-ID';
        u.pitch = Math.max(0.5, Math.min(1.8, Number(options.pitch) || 1.0));
        u.rate = Math.max(0.6, Math.min(1.5, Number(options.rate) || 0.98));
        const v = pickBestVoice('id');
        if (v) u.voice = v;
        if (typeof onDone === 'function') {
            u.onend = onDone;
            u.onerror = onDone;
        }
        global.speechSynthesis.speak(u);
        return u;
    }

    function stopSpeech() {
        if ('speechSynthesis' in global) {
            try { global.speechSynthesis.cancel(); } catch (e) {}
        }
    }

    async function startMicDubRecorder() {
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function' || typeof MediaRecorder !== 'function') {
            throw new Error('Browser ini tidak mendukung perekaman mikrofon.');
        }
        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
        const chunks = [];
        const mime = MediaRecorder.isTypeSupported('audio/webm;codecs=opus')
            ? 'audio/webm;codecs=opus'
            : (MediaRecorder.isTypeSupported('audio/webm') ? 'audio/webm' : '');
        const rec = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream);
        const startMs = performance.now();

        rec.ondataavailable = (ev) => {
            if (ev.data && ev.data.size > 0) chunks.push(ev.data);
        };

        const donePromise = new Promise((resolve, reject) => {
            rec.onstop = () => {
                stream.getTracks().forEach((t) => { try { t.stop(); } catch (e) {} });
                const durSec = Math.max(0.6, (performance.now() - startMs) / 1000);
                const blob = new Blob(chunks, { type: rec.mimeType || 'audio/webm' });
                resolve({ blob, durationSec: Math.round(durSec * 10) / 10 });
            };
            rec.onerror = (ev) => {
                stream.getTracks().forEach((t) => { try { t.stop(); } catch (e) {} });
                reject((ev && ev.error) || new Error('Rekaman mikrofon gagal'));
            };
        });

        rec.start(200);
        return {
            stop() {
                if (rec.state !== 'inactive') {
                    try { rec.stop(); } catch (e) {}
                }
                return donePromise;
            }
        };
    }

    global.SDSoundscape = {
        createMoodPlayer,
        speakLine,
        stopSpeech,
        startMicDubRecorder
    };
})(window);
