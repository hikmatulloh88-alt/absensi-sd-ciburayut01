(function () {
    'use strict';

    const KIT = window.NuvgenPromptKit;
    if (!KIT) return;

    const $ = (id) => document.getElementById(id);
    const STORAGE_KEY = 'sicibu_nuvgen_3prompt_v1';

    const el = {
        duration: $('sdDuration'),
        style: $('sdStyle'),
        lang: $('sdLang'),
        btnReset: $('sdBtnReset'),
        smartPasteInput: $('sdSmartPasteInput'),
        btnCopyAskAi: $('sdBtnCopyAskAi'),
        btnPasteClip: $('sdBtnPasteClip'),
        btnSmartParse: $('sdBtnSmartParse'),
        btnAddChar: $('sdBtnAddChar'),
        charList: $('sdCharList'),
        composerHeading: $('sdComposerHeading'),
        chkUseImgRef: $('sdChkUseImgRef'),
        charChips: $('sdCharChips'),
        settingPreset: $('sdSettingPreset'),
        camera: $('sdCamera'),
        mood: $('sdMood'),
        settingText: $('sdSettingText'),
        action: $('sdAction'),
        speaker: $('sdSpeaker'),
        btnSuggestDlg: $('sdBtnSuggestDlg'),
        btnSpeakDraft: $('sdBtnSpeakDraft'),
        btnCopyDlg: $('sdBtnCopyDlg'),
        dialogue: $('sdDialogue'),
        btnCopyImg: $('sdBtnCopyImg'),
        outImage: $('sdOutImage'),
        durLabel: $('sdDurLabel'),
        btnCopyVid: $('sdBtnCopyVid'),
        outVideo: $('sdOutVideo'),
        btnSaveScene: $('sdBtnSaveScene'),
        btnNextScene: $('sdBtnNextScene'),
        sceneCount: $('sdSceneCount'),
        btnAutoFillDialogs: $('sdBtnAutoFillDialogs'),
        btnDownloadDlgTxt: $('sdBtnDownloadDlgTxt'),
        btnDownloadSrt: $('sdBtnDownloadSrt'),
        btnCopyAllTxt: $('sdBtnCopyAllTxt'),
        sceneList: $('sdSceneList')
    };

    const state = {
        style: 'realistic_film',
        duration: 15,
        lang: 'en',
        useImgRef: true,
        setting: KIT.SETTINGS[0].en,
        characters: [],
        scenes: [],
        editingIdx: -1,
        draft: {
            camera: 'tracking',
            mood: 'natural',
            charIds: [],
            speakerId: '',
            action: '',
            dialogue: ''
        }
    };

    function esc(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function formatTime(sec) {
        const s = Math.max(0, Math.floor(Number(sec) || 0));
        return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
    }

    function toast(msg, type) {
        if (typeof window.showAppToast === 'function') {
            window.showAppToast(msg, type || 'info');
        }
    }

    function saveLocal() {
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify({
                style: state.style,
                duration: state.duration,
                lang: state.lang,
                useImgRef: state.useImgRef,
                setting: state.setting,
                characters: state.characters,
                scenes: state.scenes,
                draft: state.draft
            }));
        } catch (e) {}
    }

    async function copyText(text, btn) {
        let ok = false;
        try {
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                await navigator.clipboard.writeText(text);
                ok = true;
            }
        } catch (e) {}
        if (!ok) {
            try {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.cssText = 'position:fixed;left:-9999px;top:0;';
                document.body.appendChild(ta);
                ta.select();
                ok = document.execCommand('copy');
                ta.remove();
            } catch (e2) {}
        }
        if (ok) {
            if (btn) {
                const old = btn.getAttribute('data-old') || btn.textContent;
                btn.setAttribute('data-old', old);
                btn.textContent = '✓ Tersalin!';
                btn.classList.add('copied');
                setTimeout(() => {
                    btn.textContent = old;
                    btn.classList.remove('copied');
                }, 1500);
            }
            toast('Prompt disalin! Tinggal paste ke Nuvgen / G Flow.', 'success');
        } else {
            toast('Silakan blok teks prompt lalu tekan Ctrl+C.', 'error');
        }
    }

    function getActiveChars(ids) {
        const map = {};
        state.characters.forEach((c) => { map[c.id] = c; });
        const list = (ids || []).map((id) => map[id]).filter(Boolean);
        return list.length ? list : state.characters.slice(0, 1);
    }

    function speakIndonesian(text) {
        const clean = String(text || '').trim();
        if (!clean) {
            toast('Tulis dialog terlebih dahulu untuk tes suara.', 'info');
            return;
        }
        if (!('speechSynthesis' in window)) {
            toast('Browser ini belum mendukung suara otomatis.', 'info');
            return;
        }
        try { window.speechSynthesis.cancel(); } catch (e) {}
        const u = new SpeechSynthesisUtterance(clean);
        u.lang = 'id-ID';
        u.rate = 0.96;
        const voices = window.speechSynthesis.getVoices() || [];
        const idVoice = voices.find((v) => (v.lang || '').toLowerCase().startsWith('id'))
            || voices.find((v) => (v.lang || '').toLowerCase().includes('id'));
        if (idVoice) u.voice = idVoice;
        window.speechSynthesis.speak(u);
    }

    function buildSpeakerOptionsHtml(selectedId) {
        const chars = state.characters || [];
        const opts = chars.map((c) => (
            '<option value="' + esc(c.id) + '"' + (c.id === selectedId ? ' selected' : '') + '>🗣️ ' + esc(c.name) + '</option>'
        ));
        opts.push('<option value="__narrator__"' + (selectedId === '__narrator__' ? ' selected' : '') + '>🎙️ Narator</option>');
        return opts.join('');
    }

    function resolveSpeakerName(beat) {
        const sid = beat.speakerId || (beat.charIds && beat.charIds[0]) || '';
        if (sid === '__narrator__') return '__narrator__';
        const found = state.characters.find((c) => c.id === sid);
        return found ? found.name : '';
    }

    function buildPromptsForBeat(beat, sceneNum) {
        const cfg = {
            style: state.style,
            duration: state.duration,
            lang: state.lang,
            useImgRef: state.useImgRef,
            setting: state.setting,
            camera: beat.camera,
            mood: beat.mood,
            activeChars: getActiveChars(beat.charIds),
            speakerName: resolveSpeakerName(beat),
            action: beat.action,
            dialogue: beat.dialogue,
            sceneNum
        };
        return {
            imagePrompt: KIT.buildSceneImagePrompt(cfg),
            videoPrompt: KIT.buildSceneVideoPrompt(cfg)
        };
    }

    function populateSelects() {
        if (el.style) {
            el.style.innerHTML = Object.keys(KIT.STYLES).map((k) => (
                '<option value="' + k + '">' + esc(KIT.STYLES[k].label) + '</option>'
            )).join('');
        }
        if (el.settingPreset) {
            el.settingPreset.innerHTML = '<option value="">-- Pilih preset lokasi --</option>'
                + KIT.SETTINGS.map((s) => '<option value="' + s.id + '">' + esc(s.label) + '</option>').join('');
        }
        if (el.camera) {
            el.camera.innerHTML = KIT.CAMERAS.map((c) => '<option value="' + c.id + '">' + esc(c.label) + '</option>').join('');
        }
        if (el.mood) {
            el.mood.innerHTML = KIT.MOODS.map((m) => '<option value="' + m.id + '">' + esc(m.label) + '</option>').join('');
        }
    }

    function renderCharacters() {
        if (!el.charList) return;
        el.charList.innerHTML = state.characters.map((ch, idx) => {
            const presetOpts = KIT.CHAR_PRESETS.map((pr) => (
                '<option value="' + esc(pr.id) + '"' + (pr.id === ch.preset ? ' selected' : '') + '>' + esc(pr.label) + '</option>'
            )).join('');
            const charPrompt = KIT.buildCharacterPrompt(ch, state.style, state.lang);
            return (
                '<div class="nv-char-card" data-cidx="' + idx + '">'
                + '<div class="nv-char-top">'
                + '<input type="text" class="nv-input sm sd-c-name" value="' + esc(ch.name) + '" placeholder="Nama tokoh">'
                + '<select class="nv-select sm sd-c-preset">' + presetOpts + '</select>'
                + '<input type="text" class="nv-input sm sd-c-app" value="' + esc(ch.appearance) + '" placeholder="Ciri wajah, rambut, baju lengkap...">'
                + '<button type="button" class="nv-btn primary sm sd-c-copy">📋 Copy Prompt Karakter</button>'
                + '<button type="button" class="nv-btn danger sm sd-c-del"' + (state.characters.length <= 1 ? ' disabled' : '') + '>✕</button>'
                + '</div>'
                + '<div class="nv-char-prompt-preview">' + esc(charPrompt) + '</div>'
                + '</div>'
            );
        }).join('');

        el.charList.querySelectorAll('.nv-char-card').forEach((card) => {
            const idx = Number(card.getAttribute('data-cidx'));
            const ch = state.characters[idx];
            if (!ch) return;
            const previewEl = card.querySelector('.nv-char-prompt-preview');

            const syncCharPreview = () => {
                if (previewEl) previewEl.textContent = KIT.buildCharacterPrompt(ch, state.style, state.lang);
                renderCharChips();
                if (el.speaker) el.speaker.innerHTML = buildSpeakerOptionsHtml(state.draft.speakerId);
                updateLiveOutputs();
                renderScenes();
                saveLocal();
            };

            card.querySelector('.sd-c-name')?.addEventListener('input', (ev) => {
                ch.name = ev.target.value;
                syncCharPreview();
            });
            card.querySelector('.sd-c-preset')?.addEventListener('change', (ev) => {
                ch.preset = ev.target.value;
                const found = KIT.CHAR_PRESETS.find((x) => x.id === ch.preset);
                if (found && found.id !== 'custom') {
                    ch.appearance = state.lang === 'id' ? found.id : found.en;
                    const inp = card.querySelector('.sd-c-app');
                    if (inp) inp.value = ch.appearance;
                }
                syncCharPreview();
            });
            card.querySelector('.sd-c-app')?.addEventListener('input', (ev) => {
                ch.appearance = ev.target.value;
                ch.preset = 'custom';
                syncCharPreview();
            });
            card.querySelector('.sd-c-copy')?.addEventListener('click', (ev) => {
                copyText(KIT.buildCharacterPrompt(ch, state.style, state.lang), ev.currentTarget);
            });
            card.querySelector('.sd-c-del')?.addEventListener('click', () => {
                if (state.characters.length <= 1) return;
                const remId = ch.id;
                state.characters.splice(idx, 1);
                state.draft.charIds = state.draft.charIds.filter((id) => id !== remId);
                state.scenes.forEach((sc) => { sc.charIds = (sc.charIds || []).filter((id) => id !== remId); });
                refreshAll();
            });
        });
    }

    function renderCharChips() {
        if (!el.charChips) return;
        el.charChips.innerHTML = '<span class="nv-muted" style="font-weight:700">Tokoh di adegan ini:</span>'
            + state.characters.map((c) => {
                const act = (state.draft.charIds || []).includes(c.id);
                return '<button type="button" class="nv-pill' + (act ? ' active' : '') + '" data-cid="' + esc(c.id) + '">'
                    + (act ? '✓ ' : '+ ') + esc(c.name) + '</button>';
            }).join('');

        el.charChips.querySelectorAll('.nv-pill').forEach((pill) => {
            pill.addEventListener('click', () => {
                const cid = pill.getAttribute('data-cid');
                const arr = state.draft.charIds || [];
                const idx = arr.indexOf(cid);
                if (idx !== -1) arr.splice(idx, 1);
                else arr.push(cid);
                state.draft.charIds = arr;
                renderCharChips();
                updateLiveOutputs();
                saveLocal();
            });
        });
    }

    function syncComposer() {
        const sceneNum = state.editingIdx >= 0 ? (state.editingIdx + 1) : (state.scenes.length + 1);
        if (el.composerHeading) {
            el.composerHeading.textContent = state.editingIdx >= 0
                ? '🎬 Edit Adegan #' + sceneNum
                : '🎬 Susun Adegan #' + sceneNum;
        }
        if (el.btnSaveScene) {
            el.btnSaveScene.textContent = state.editingIdx >= 0 ? '💾 Simpan Perubahan' : '💾 Simpan Adegan ke Daftar';
        }
        if (el.chkUseImgRef) el.chkUseImgRef.checked = Boolean(state.useImgRef);
        if (el.camera) el.camera.value = state.draft.camera || 'tracking';
        if (el.mood) el.mood.value = state.draft.mood || 'natural';
        if (el.settingText) el.settingText.value = state.setting || '';
        if (el.action) el.action.value = state.draft.action || '';
        if (el.speaker) {
            const defSpk = state.draft.speakerId || (state.draft.charIds && state.draft.charIds[0]) || (state.characters[0] && state.characters[0].id) || '__narrator__';
            state.draft.speakerId = defSpk;
            el.speaker.innerHTML = buildSpeakerOptionsHtml(defSpk);
        }
        if (el.dialogue) el.dialogue.value = state.draft.dialogue || '';
        renderCharChips();
        updateLiveOutputs();
    }

    function updateLiveOutputs() {
        const sceneNum = state.editingIdx >= 0 ? (state.editingIdx + 1) : (state.scenes.length + 1);
        if (el.durLabel) el.durLabel.textContent = String(state.duration);
        const res = buildPromptsForBeat(state.draft, sceneNum);
        if (el.outImage) el.outImage.value = res.imagePrompt;
        if (el.outVideo) el.outVideo.value = res.videoPrompt;
    }

    function renderScenes() {
        if (!el.sceneList) return;
        const dur = Number(state.duration) || 15;
        if (el.sceneCount) {
            el.sceneCount.textContent = state.scenes.length + ' Adegan · Total ' + formatTime(state.scenes.length * dur);
        }

        if (!state.scenes.length) {
            el.sceneList.innerHTML = '<div class="nv-muted">Belum ada adegan di daftar. Susun adegan di atas lalu klik <strong>➕ Simpan &amp; Lanjut Adegan Berikutnya</strong>.</div>';
            return;
        }

        el.sceneList.innerHTML = state.scenes.map((sc, idx) => {
            const t0 = formatTime(idx * dur);
            const t1 = formatTime((idx + 1) * dur);
            const names = getActiveChars(sc.charIds).map((c) => c.name).join(', ');
            const spkId = sc.speakerId || (sc.charIds && sc.charIds[0]) || '__narrator__';
            return (
                '<article class="nv-scene-card' + (sc.done ? ' done' : '') + '" data-sidx="' + idx + '">'
                + '<div class="nv-scene-top">'
                + '<div class="nv-scene-meta">'
                + '<span>Adegan #' + (idx + 1) + '</span>'
                + '<span class="nv-tag">' + t0 + '–' + t1 + ' (' + dur + 'd)</span>'
                + '<span class="nv-tag">' + esc(names) + '</span>'
                + '</div>'
                + '<div class="nv-top-btns">'
                + '<label class="nv-check"><input type="checkbox" class="sd-s-done"' + (sc.done ? ' checked' : '') + '><span>Selesai</span></label>'
                + '<button type="button" class="nv-btn primary sm sd-s-img">📋 Copy Gambar</button>'
                + '<button type="button" class="nv-btn primary sm sd-s-vid">📋 Copy Video</button>'
                + '<button type="button" class="nv-btn muted sm sd-s-edit">✏️ Edit</button>'
                + '<button type="button" class="nv-btn danger sm sd-s-del">✕</button>'
                + '</div>'
                + '</div>'
                + '<div class="nv-muted"><strong>Aksi:</strong> ' + esc(sc.action || '-') + '</div>'
                + '<div class="nv-dlg-row">'
                + '<select class="nv-select sm sd-s-spk" title="Pembicara">' + buildSpeakerOptionsHtml(spkId) + '</select>'
                + '<input type="text" class="nv-input sm sd-s-dlg" value="' + esc(sc.dialogue || '') + '" placeholder="💬 Ketik dialog/narasi adegan ini (opsional) atau klik ✨...">'
                + '<button type="button" class="nv-btn muted sm sd-s-suggest" title="Isi saran dialog otomatis">✨</button>'
                + '<button type="button" class="nv-btn muted sm sd-s-speak" title="Tes dengar suara dialog">🔊</button>'
                + '<button type="button" class="nv-btn muted sm sd-s-copydlg" title="Copy teks dialog ke TTS Nuvgen">📋 Dialog</button>'
                + '</div>'
                + '</article>'
            );
        }).join('');

        el.sceneList.querySelectorAll('.nv-scene-card').forEach((card) => {
            const idx = Number(card.getAttribute('data-sidx'));
            const sc = state.scenes[idx];
            if (!sc) return;

            card.querySelector('.sd-s-done')?.addEventListener('change', (ev) => {
                sc.done = ev.target.checked;
                card.classList.toggle('done', sc.done);
                saveLocal();
            });
            card.querySelector('.sd-s-spk')?.addEventListener('change', (ev) => {
                sc.speakerId = ev.target.value;
                saveLocal();
            });
            card.querySelector('.sd-s-dlg')?.addEventListener('input', (ev) => {
                sc.dialogue = ev.target.value;
                saveLocal();
            });
            card.querySelector('.sd-s-suggest')?.addEventListener('click', () => {
                sc.dialogue = KIT.suggestDialogueForScene(sc, state.characters, state.style, idx);
                const inp = card.querySelector('.sd-s-dlg');
                if (inp) inp.value = sc.dialogue;
                saveLocal();
            });
            card.querySelector('.sd-s-speak')?.addEventListener('click', () => {
                speakIndonesian(sc.dialogue);
            });
            card.querySelector('.sd-s-copydlg')?.addEventListener('click', (ev) => {
                if (!String(sc.dialogue || '').trim()) {
                    toast('Dialog adegan ini masih kosong.', 'info');
                    return;
                }
                copyText(sc.dialogue, ev.currentTarget);
            });
            card.querySelector('.sd-s-img')?.addEventListener('click', (ev) => {
                copyText(buildPromptsForBeat(sc, idx + 1).imagePrompt, ev.currentTarget);
            });
            card.querySelector('.sd-s-vid')?.addEventListener('click', (ev) => {
                copyText(buildPromptsForBeat(sc, idx + 1).videoPrompt, ev.currentTarget);
            });
            card.querySelector('.sd-s-edit')?.addEventListener('click', () => {
                state.editingIdx = idx;
                state.draft = {
                    camera: sc.camera,
                    mood: sc.mood,
                    charIds: (sc.charIds || []).slice(),
                    speakerId: sc.speakerId || (sc.charIds && sc.charIds[0]) || '__narrator__',
                    action: sc.action,
                    dialogue: sc.dialogue
                };
                syncComposer();
                el.action?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                el.action?.focus();
            });
            card.querySelector('.sd-s-del')?.addEventListener('click', () => {
                state.scenes.splice(idx, 1);
                if (state.editingIdx === idx) state.editingIdx = -1;
                refreshAll();
            });
        });
    }

    function refreshAll() {
        if (el.duration) el.duration.value = String(state.duration);
        if (el.style) el.style.value = state.style;
        if (el.lang) el.lang.value = state.lang;
        renderCharacters();
        syncComposer();
        renderScenes();
        saveLocal();
    }

    function commitDraftToScenes(continueNext) {
        const entry = {
            id: state.editingIdx >= 0 ? state.scenes[state.editingIdx].id : KIT.uid('sc'),
            camera: state.draft.camera,
            mood: state.draft.mood,
            charIds: (state.draft.charIds || []).slice(),
            speakerId: state.draft.speakerId || (state.draft.charIds && state.draft.charIds[0]) || '__narrator__',
            action: state.draft.action,
            dialogue: state.draft.dialogue,
            done: state.editingIdx >= 0 ? Boolean(state.scenes[state.editingIdx].done) : false
        };
        if (state.editingIdx >= 0) {
            state.scenes[state.editingIdx] = entry;
            state.editingIdx = -1;
            toast('Perubahan adegan disimpan!', 'success');
        } else {
            state.scenes.push(entry);
            toast('Adegan #' + state.scenes.length + ' masuk ke urutan!', 'success');
        }

        if (continueNext) {
            state.draft = {
                camera: state.scenes.length % 2 === 1 ? 'closeup' : 'ots',
                mood: entry.mood,
                charIds: entry.charIds.slice(),
                speakerId: entry.speakerId,
                action: '',
                dialogue: ''
            };
        }
        refreshAll();
        if (continueNext) el.action?.focus();
    }

    /* ==================== EVENT LISTENERS ==================== */
    el.duration?.addEventListener('change', () => { state.duration = Number(el.duration.value) || 15; updateLiveOutputs(); renderScenes(); saveLocal(); });
    el.style?.addEventListener('change', () => { state.style = el.style.value; renderCharacters(); updateLiveOutputs(); saveLocal(); });
    el.lang?.addEventListener('change', () => {
        state.lang = el.lang.value === 'id' ? 'id' : 'en';
        state.characters.forEach((ch) => {
            if (ch.preset && ch.preset !== 'custom') {
                const found = KIT.CHAR_PRESETS.find((x) => x.id === ch.preset);
                if (found) ch.appearance = state.lang === 'id' ? found.id : found.en;
            }
        });
        renderCharacters();
        updateLiveOutputs();
        saveLocal();
    });
    el.chkUseImgRef?.addEventListener('change', () => { state.useImgRef = el.chkUseImgRef.checked; updateLiveOutputs(); saveLocal(); });
    el.camera?.addEventListener('change', () => { state.draft.camera = el.camera.value; updateLiveOutputs(); saveLocal(); });
    el.mood?.addEventListener('change', () => { state.draft.mood = el.mood.value; updateLiveOutputs(); saveLocal(); });
    el.settingText?.addEventListener('input', () => { state.setting = el.settingText.value; updateLiveOutputs(); saveLocal(); });
    el.settingPreset?.addEventListener('change', () => {
        const s = KIT.SETTINGS.find((x) => x.id === el.settingPreset.value);
        if (s) {
            state.setting = s.en;
            if (el.settingText) el.settingText.value = s.en;
            updateLiveOutputs();
            saveLocal();
        }
    });
    el.action?.addEventListener('input', () => { state.draft.action = el.action.value; updateLiveOutputs(); saveLocal(); });
    el.speaker?.addEventListener('change', () => { state.draft.speakerId = el.speaker.value; updateLiveOutputs(); saveLocal(); });
    el.dialogue?.addEventListener('input', () => { state.draft.dialogue = el.dialogue.value; updateLiveOutputs(); saveLocal(); });
    el.btnSuggestDlg?.addEventListener('click', () => {
        const sceneNum = state.editingIdx >= 0 ? state.editingIdx : state.scenes.length;
        state.draft.dialogue = KIT.suggestDialogueForScene(state.draft, state.characters, state.style, sceneNum);
        if (el.dialogue) el.dialogue.value = state.draft.dialogue;
        updateLiveOutputs();
        saveLocal();
    });
    el.btnSpeakDraft?.addEventListener('click', () => speakIndonesian(state.draft.dialogue));
    el.btnCopyDlg?.addEventListener('click', () => {
        if (!String(state.draft.dialogue || '').trim()) {
            toast('Dialog masih kosong.', 'info');
            return;
        }
        copyText(state.draft.dialogue, el.btnCopyDlg);
    });

    el.btnAutoFillDialogs?.addEventListener('click', () => {
        if (!state.scenes.length) return;
        let filled = 0;
        state.scenes.forEach((sc, idx) => {
            if (!String(sc.dialogue || '').trim()) {
                sc.dialogue = KIT.suggestDialogueForScene(sc, state.characters, state.style, idx);
                if (!sc.speakerId) sc.speakerId = (sc.charIds && sc.charIds[0]) || '__narrator__';
                filled++;
            }
        });
        refreshAll();
        toast(filled > 0 ? ('Berhasil mengisi ' + filled + ' draf dialog!') : 'Semua adegan sudah punya dialog.', 'success');
    });

    el.btnDownloadDlgTxt?.addEventListener('click', () => {
        const txt = KIT.buildDialogueTxt(state.scenes, state.characters, state.duration);
        if (!txt.trim()) {
            toast('Belum ada dialog untuk diunduh. Isi atau klik "Isi Draf Dialog Kosong".', 'info');
            return;
        }
        const blob = new Blob([txt], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'Dialog_TTS_Nuvgen.txt';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    el.btnDownloadSrt?.addEventListener('click', () => {
        const srt = KIT.buildSrtFromScenes(state.scenes, state.characters, state.duration);
        if (!srt.trim()) {
            toast('Belum ada dialog untuk dijadikan subtitle .SRT.', 'info');
            return;
        }
        const blob = new Blob([srt], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'Subtitle_Drama.srt';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    el.btnAddChar?.addEventListener('click', () => {
        const isOdd = state.characters.length % 2 === 1;
        const p = KIT.CHAR_PRESETS[isOdd ? 1 : 0];
        state.characters.push({
            id: KIT.uid('ch'),
            name: 'Tokoh ' + (state.characters.length + 1),
            preset: p.id,
            appearance: state.lang === 'id' ? p.id : p.en
        });
        refreshAll();
    });

    function runSmartStoryParse() {
        const raw = (el.smartPasteInput ? el.smartPasteInput.value : '').trim();
        if (!raw) {
            toast('Tempel dulu teks cerita dari chat AI atau ketik beberapa kalimat di kotak atas.', 'error');
            el.smartPasteInput?.focus();
            return;
        }
        const res = KIT.smartParseAiStory(raw, state.lang);
        if (!res || !res.scenes.length) {
            toast('Teks cerita belum terbaca sebagai adegan, coba tambahkan 1-2 kalimat cerita.', 'error');
            return;
        }
        state.editingIdx = -1;
        state.style = res.style;
        state.setting = res.setting;
        if (el.settingPreset) el.settingPreset.value = '';
        state.characters = res.characters;
        state.scenes = res.scenes;
        const first = res.scenes[0];
        state.draft = {
            camera: first.camera,
            mood: first.mood,
            charIds: first.charIds.slice(),
            action: first.action,
            dialogue: first.dialogue
        };
        refreshAll();
        toast('Berhasil! ' + res.characters.length + ' tokoh & ' + res.scenes.length + ' adegan otomatis siap copy.', 'success');
        el.charList?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    el.btnSmartParse?.addEventListener('click', runSmartStoryParse);

    el.btnCopyAskAi?.addEventListener('click', () => {
        copyText(KIT.buildSimpleAiAskPrompt(state.duration), el.btnCopyAskAi);
    });

    el.btnPasteClip?.addEventListener('click', async () => {
        try {
            if (navigator.clipboard && typeof navigator.clipboard.readText === 'function') {
                const txt = await navigator.clipboard.readText();
                if (txt && el.smartPasteInput) {
                    el.smartPasteInput.value = txt;
                    runSmartStoryParse();
                    return;
                }
            }
        } catch (e) {}
        el.smartPasteInput?.focus();
        toast('Silakan klik di kotak lalu tekan Ctrl+V (atau tahan -> Tempel di HP).', 'info');
    });

    el.btnCopyImg?.addEventListener('click', () => { if (el.outImage) copyText(el.outImage.value, el.btnCopyImg); });
    el.btnCopyVid?.addEventListener('click', () => { if (el.outVideo) copyText(el.outVideo.value, el.btnCopyVid); });
    el.btnSaveScene?.addEventListener('click', () => commitDraftToScenes(false));
    el.btnNextScene?.addEventListener('click', () => commitDraftToScenes(true));

    el.btnReset?.addEventListener('click', () => {
        if (!confirm('Mulai cerita baru? (Semua tokoh & urutan adegan saat ini akan dikosongkan)')) return;
        state.editingIdx = -1;
        state.scenes = [];
        const p0 = KIT.CHAR_PRESETS[0];
        state.characters = [{ id: KIT.uid('ch'), name: 'Tokoh Utama', preset: p0.id, appearance: state.lang === 'id' ? p0.id : p0.en }];
        state.setting = '';
        if (el.settingPreset) el.settingPreset.value = '';
        if (el.smartPasteInput) el.smartPasteInput.value = '';
        state.draft = { camera: 'wide', mood: 'natural', charIds: [state.characters[0].id], action: '', dialogue: '' };
        refreshAll();
        toast('Siap untuk cerita baru!', 'success');
    });

    el.btnCopyAllTxt?.addEventListener('click', () => {
        const lines = ['=== PROMPT KARAKTER ==='];
        state.characters.forEach((c) => {
            lines.push(c.name + ': ' + KIT.buildCharacterPrompt(c, state.style, state.lang));
        });
        lines.push('');
        const dur = Number(state.duration) || 15;
        state.scenes.forEach((sc, idx) => {
            const p = buildPromptsForBeat(sc, idx + 1);
            lines.push('=== ADEGAN #' + (idx + 1) + ' (' + formatTime(idx * dur) + '-' + formatTime((idx + 1) * dur) + ') ===');
            lines.push('[GAMBAR]: ' + p.imagePrompt);
            lines.push('[VIDEO ' + dur + 'd]: ' + p.videoPrompt);
            lines.push('');
        });
        const blob = new Blob([lines.join('\n')], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'Prompt_Nuvgen_Flow.txt';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    // Inisialisasi
    populateSelects();
    let loaded = false;
    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        if (raw) {
            const p = JSON.parse(raw);
            if (p && Array.isArray(p.characters) && p.characters.length) {
                state.style = KIT.STYLES[p.style] ? p.style : 'horror_indo';
                state.duration = [5, 8, 10, 15].includes(Number(p.duration)) ? Number(p.duration) : 15;
                state.lang = p.lang === 'id' ? 'id' : 'en';
                state.useImgRef = p.useImgRef !== false;
                state.setting = String(p.setting || '');
                state.characters = p.characters;
                state.scenes = Array.isArray(p.scenes) ? p.scenes : [];
                if (p.draft) state.draft = { ...state.draft, ...p.draft };
                loaded = true;
            }
        }
    } catch (e) {}

    if (!loaded) {
        const def = JSON.parse(JSON.stringify(KIT.DEFAULT_DATA));
        state.style = def.style;
        state.duration = def.duration;
        state.lang = def.lang;
        state.setting = def.setting;
        state.characters = def.characters;
        state.scenes = def.scenes;
        state.draft = { ...def.scenes[0], charIds: def.scenes[0].charIds.slice() };
    }

    refreshAll();
})();
