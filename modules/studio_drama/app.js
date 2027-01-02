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
        btnCopyAskAi: $('sdBtnCopyAskAi'),
        smartPasteInput: $('sdSmartPasteInput'),
        btnPasteClip: $('sdBtnPasteClip'),
        btnSmartParse: $('sdBtnSmartParse'),
        bulkDlgInput: $('sdBulkDlgInput'),
        btnPasteDlgClip: $('sdBtnPasteDlgClip'),
        btnApplyBulkDlg: $('sdBtnApplyBulkDlg'),
        btnAddChar: $('sdBtnAddChar'),
        charList: $('sdCharList'),
        sceneCount: $('sdSceneCount'),
        chkRelayMode: $('sdChkRelayMode'),
        btnAddScene: $('sdBtnAddScene'),
        btnCopyAllTxt: $('sdBtnCopyAllTxt'),
        sceneList: $('sdSceneList')
    };

    const state = {
        style: 'cdrama_modern',
        duration: 15,
        lang: 'en',
        relayMode: true,
        setting: KIT.SETTINGS[0].en,
        characters: [],
        scenes: [],
        editingIdx: -1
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
                relayMode: state.relayMode,
                useImgRef: true,
                setting: state.setting,
                characters: state.characters,
                scenes: state.scenes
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

    function buildPromptsForBeat(beat, sceneNum) {
        const cfg = {
            style: state.style,
            duration: state.duration,
            lang: state.lang,
            useImgRef: true,
            relayMode: state.relayMode,
            setting: state.setting,
            camera: beat.camera || 'dolly_in',
            mood: beat.mood || 'natural',
            activeChars: getActiveChars(beat.charIds),
            action: beat.action || '',
            dialogue: beat.dialogue || '',
            sceneNum
        };
        return {
            imagePrompt: KIT.buildSceneImagePrompt(cfg),
            videoPrompt: KIT.buildSceneVideoPrompt(cfg)
        };
    }

    function populateTopSelects() {
        if (el.style) {
            el.style.innerHTML = Object.keys(KIT.STYLES).map((k) => (
                '<option value="' + k + '">' + esc(KIT.STYLES[k].label) + '</option>'
            )).join('');
        }
    }

    function renderCharacters() {
        if (!el.charList) return;
        const validIds = new Set(KIT.CHAR_PRESETS.map((pr) => pr.id));

        el.charList.innerHTML = state.characters.map((ch, idx) => {
            const curPreset = validIds.has(ch.preset) ? ch.preset : 'custom';
            ch.preset = curPreset;
            const presetOpts = KIT.CHAR_PRESETS.map((pr) => (
                '<option value="' + esc(pr.id) + '"' + (pr.id === curPreset ? ' selected' : '') + '>' + esc(pr.label) + '</option>'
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
            const presetSel = card.querySelector('.sd-c-preset');

            const syncCharPreview = (reRenderList) => {
                if (previewEl) previewEl.textContent = KIT.buildCharacterPrompt(ch, state.style, state.lang);
                if (reRenderList) renderScenes();
                saveLocal();
            };

            card.querySelector('.sd-c-name')?.addEventListener('input', (ev) => {
                ch.name = ev.target.value;
                syncCharPreview(true);
            });
            presetSel?.addEventListener('change', (ev) => {
                ch.preset = ev.target.value;
                const found = KIT.CHAR_PRESETS.find((x) => x.id === ch.preset);
                if (found && found.id !== 'custom') {
                    ch.appearance = state.lang === 'id' ? found.indo : found.en;
                    const inp = card.querySelector('.sd-c-app');
                    if (inp) inp.value = ch.appearance;
                }
                syncCharPreview(false);
            });
            card.querySelector('.sd-c-app')?.addEventListener('input', (ev) => {
                ch.appearance = ev.target.value;
                ch.preset = 'custom';
                if (presetSel) presetSel.value = 'custom';
                syncCharPreview(false);
            });
            card.querySelector('.sd-c-copy')?.addEventListener('click', (ev) => {
                copyText(KIT.buildCharacterPrompt(ch, state.style, state.lang), ev.currentTarget);
            });
            card.querySelector('.sd-c-del')?.addEventListener('click', () => {
                if (state.characters.length <= 1) return;
                const remId = ch.id;
                state.characters.splice(idx, 1);
                state.scenes.forEach((sc) => { sc.charIds = (sc.charIds || []).filter((id) => id !== remId); });
                refreshAll();
            });
        });
    }

    function renderInlineEditorHtml(sc) {
        const pills = state.characters.map((c) => {
            const act = (sc.charIds || []).includes(c.id);
            return '<button type="button" class="nv-pill sd-e-pill' + (act ? ' active' : '') + '" data-cid="' + esc(c.id) + '">'
                + (act ? '✓ ' : '+ ') + esc(c.name) + '</button>';
        }).join('');
        const camOpts = KIT.CAMERAS.map((c) => (
            '<option value="' + esc(c.id) + '"' + (c.id === (sc.camera || 'tracking') ? ' selected' : '') + '>' + esc(c.label) + '</option>'
        )).join('');
        const moodOpts = KIT.MOODS.map((m) => (
            '<option value="' + esc(m.id) + '"' + (m.id === (sc.mood || 'natural') ? ' selected' : '') + '>' + esc(m.label) + '</option>'
        )).join('');

        return (
            '<div class="nv-inline-edit">'
            + '<div class="nv-pills-row"><span class="nv-muted" style="font-weight:700">Tokoh di adegan:</span>' + pills + '</div>'
            + '<label class="nv-field"><span>Kejadian / Aksi Adegan</span>'
            + '<textarea class="nv-textarea sd-e-act" rows="2" placeholder="Tuliskan aksi visual di adegan ini...">' + esc(sc.action || '') + '</textarea>'
            + '</label>'
            + '<div class="nv-row3">'
            + '<label class="nv-field"><span>Kamera</span><select class="nv-select sm sd-e-cam">' + camOpts + '</select></label>'
            + '<label class="nv-field"><span>Ekspresi</span><select class="nv-select sm sd-e-mood">' + moodOpts + '</select></label>'
            + '<label class="nv-field"><span>Lokasi Cerita</span><input type="text" class="nv-input sm sd-e-set" value="' + esc(state.setting || '') + '" placeholder="Lokasi latar..."></label>'
            + '</div>'
            + '</div>'
        );
    }

    function formatTimingText(timing) {
        if (!timing || !timing.words) return 'Tanpa dialog (hening / visual)';
        if (timing.overBudget) {
            return '⚠️ ' + timing.words + '/' + timing.maxWords + ' kata (~' + timing.estSec + 'd) — terlalu panjang, rawan terpotong!';
        }
        return '✓ ' + timing.words + '/' + timing.maxWords + ' kata (~' + timing.estSec + 'd · aman)';
    }

    function renderScenes() {
        if (!el.sceneList) return;
        const dur = Number(state.duration) || 15;
        if (el.sceneCount) {
            el.sceneCount.textContent = state.scenes.length + ' Adegan · Total ' + formatTime(state.scenes.length * dur);
        }

        if (!state.scenes.length) {
            el.sceneList.innerHTML = '<div class="nv-muted">Belum ada adegan di daftar. Tempel cerita di kotak atas atau klik <strong>➕ Tambah Adegan</strong>.</div>';
            return;
        }

        el.sceneList.innerHTML = state.scenes.map((sc, idx) => {
            const t0 = formatTime(idx * dur);
            const t1 = formatTime((idx + 1) * dur);
            const names = getActiveChars(sc.charIds).map((c) => c.name).join(', ');
            const isEdit = state.editingIdx === idx;
            const timing = KIT.analyzeDialogTiming(sc.dialogue || '', dur);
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
                + '<button type="button" class="nv-btn muted sm sd-s-edit">' + (isEdit ? '✓ Tutup Edit' : '✏️ Edit') + '</button>'
                + '<button type="button" class="nv-btn danger sm sd-s-del">✕</button>'
                + '</div>'
                + '</div>'
                + (isEdit
                    ? renderInlineEditorHtml(sc)
                    : '<div class="nv-muted"><strong>Aksi:</strong> ' + esc(sc.action || '-') + '</div>')
                + '<div class="nv-dlg-row">'
                + '<textarea class="nv-textarea sd-s-dlg" rows="2" placeholder="💬 Dialog / percakapan adegan ini (usahakan maks ' + timing.maxWords + ' kata agar tidak terpotong di klip ' + dur + 'd)...">' + esc(sc.dialogue || '') + '</textarea>'
                + '<div class="nv-dlg-tools">'
                + '<button type="button" class="nv-btn muted sm sd-s-copydlg" title="Copy teks dialog saja">📋 Copy Dialog</button>'
                + '<button type="button" class="nv-btn accent sm sd-s-split"' + (timing.overBudget ? '' : ' hidden') + ' title="Pecah dialog panjang jadi 2 adegan berurutan">✂️ Pecah Adegan</button>'
                + '</div>'
                + '</div>'
                + '<div class="nv-timing-bar">'
                + '<span class="nv-timing-pill' + (timing.overBudget ? ' warn' : '') + '">' + formatTimingText(timing) + '</span>'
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
            card.querySelector('.sd-s-dlg')?.addEventListener('input', (ev) => {
                sc.dialogue = ev.target.value;
                const tm = KIT.analyzeDialogTiming(sc.dialogue, state.duration);
                const pill = card.querySelector('.nv-timing-pill');
                const splitBtn = card.querySelector('.sd-s-split');
                if (pill) {
                    pill.textContent = formatTimingText(tm);
                    pill.classList.toggle('warn', tm.overBudget);
                }
                if (splitBtn) splitBtn.hidden = !tm.overBudget;
                saveLocal();
            });
            card.querySelector('.sd-s-split')?.addEventListener('click', () => {
                const [part1, part2] = KIT.splitDialogueInTwo(sc.dialogue);
                if (!part2) {
                    toast('Dialog sudah singkat, cukup potong sedikit kata.', 'info');
                    return;
                }
                sc.dialogue = part1;
                const nextScene = {
                    id: KIT.uid('sc'),
                    camera: sc.camera === 'wide' ? 'dolly_in' : 'closeup',
                    mood: sc.mood,
                    charIds: (sc.charIds || []).slice(),
                    action: 'melanjutkan posisi & percakapan langsung dari akhir Adegan #' + (idx + 1),
                    dialogue: part2,
                    done: false
                };
                state.scenes.splice(idx + 1, 0, nextScene);
                refreshAll();
                toast('Adegan #' + (idx + 1) + ' dipecah menjadi 2 adegan nyambung agar dialog tidak terpotong!', 'success');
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
                state.editingIdx = (state.editingIdx === idx) ? -1 : idx;
                renderScenes();
                if (state.editingIdx === idx) {
                    el.sceneList.querySelector('[data-sidx="' + idx + '"] .sd-e-act')?.focus();
                }
            });
            card.querySelector('.sd-s-del')?.addEventListener('click', () => {
                state.scenes.splice(idx, 1);
                if (state.editingIdx === idx) state.editingIdx = -1;
                else if (state.editingIdx > idx) state.editingIdx--;
                refreshAll();
            });

            // Inline editor listeners (aktif hanya saat card sedang di-edit)
            card.querySelectorAll('.sd-e-pill').forEach((pill) => {
                pill.addEventListener('click', () => {
                    const cid = pill.getAttribute('data-cid');
                    const arr = sc.charIds || [];
                    const pos = arr.indexOf(cid);
                    if (pos !== -1) arr.splice(pos, 1);
                    else arr.push(cid);
                    sc.charIds = arr;
                    saveLocal();
                    renderScenes();
                });
            });
            card.querySelector('.sd-e-act')?.addEventListener('input', (ev) => {
                sc.action = ev.target.value;
                saveLocal();
            });
            card.querySelector('.sd-e-cam')?.addEventListener('change', (ev) => {
                sc.camera = ev.target.value;
                saveLocal();
            });
            card.querySelector('.sd-e-mood')?.addEventListener('change', (ev) => {
                sc.mood = ev.target.value;
                saveLocal();
            });
            card.querySelector('.sd-e-set')?.addEventListener('input', (ev) => {
                state.setting = ev.target.value;
                saveLocal();
            });
        });
    }

    function refreshAll() {
        if (el.duration) el.duration.value = String(state.duration);
        if (el.style) el.style.value = state.style;
        if (el.lang) el.lang.value = state.lang;
        if (el.chkRelayMode) el.chkRelayMode.checked = Boolean(state.relayMode);
        renderCharacters();
        renderScenes();
        saveLocal();
    }

    /* ==================== EVENT LISTENERS ==================== */
    el.duration?.addEventListener('change', () => { state.duration = Number(el.duration.value) || 15; renderScenes(); saveLocal(); });
    el.style?.addEventListener('change', () => { state.style = el.style.value; renderCharacters(); saveLocal(); });
    el.chkRelayMode?.addEventListener('change', () => { state.relayMode = Boolean(el.chkRelayMode.checked); saveLocal(); });
    el.lang?.addEventListener('change', () => {
        state.lang = el.lang.value === 'id' ? 'id' : 'en';
        state.characters.forEach((ch) => {
            if (ch.preset && ch.preset !== 'custom') {
                const found = KIT.CHAR_PRESETS.find((x) => x.id === ch.preset);
                if (found) ch.appearance = state.lang === 'id' ? found.indo : found.en;
            }
        });
        renderCharacters();
        saveLocal();
    });

    function applyBulkDialogs() {
        if (!state.scenes.length) {
            toast('Buat atau tempel daftar adegan terlebih dahulu.', 'error');
            return;
        }
        const raw = (el.bulkDlgInput ? el.bulkDlgInput.value : '').trim();
        if (!raw) {
            toast('Tempelkan daftar dialog (#1, #2, ...) terlebih dahulu.', 'error');
            el.bulkDlgInput?.focus();
            return;
        }
        const cnt = KIT.parseBulkDialogsIntoScenes(raw, state.scenes);
        if (!cnt) {
            toast('Belum ada baris dialog yang cocok dengan urutan adegan.', 'info');
            return;
        }
        refreshAll();
        toast(cnt + ' dialog digabung ke urutan adegan & Prompt Video!', 'success');
    }

    el.btnApplyBulkDlg?.addEventListener('click', applyBulkDialogs);

    el.btnPasteDlgClip?.addEventListener('click', async () => {
        try {
            if (navigator.clipboard && typeof navigator.clipboard.readText === 'function') {
                const txt = await navigator.clipboard.readText();
                if (txt && el.bulkDlgInput) {
                    el.bulkDlgInput.value = txt;
                    applyBulkDialogs();
                    return;
                }
            }
        } catch (e) {}
        el.bulkDlgInput?.focus();
        toast('Silakan klik kotak dialog lalu tekan Ctrl+V (atau Tempel).', 'info');
    });

    el.btnAddChar?.addEventListener('click', () => {
        const isOdd = state.characters.length % 2 === 1;
        const p = KIT.CHAR_PRESETS[isOdd ? 1 : 0];
        state.characters.push({
            id: KIT.uid('ch'),
            name: 'Tokoh ' + (state.characters.length + 1),
            preset: p.id,
            appearance: state.lang === 'id' ? p.indo : p.en
        });
        refreshAll();
    });

    el.btnAddScene?.addEventListener('click', () => {
        const firstId = state.characters[0]?.id;
        state.scenes.push({
            id: KIT.uid('sc'),
            camera: state.scenes.length % 2 === 0 ? 'tracking' : 'closeup',
            mood: 'natural',
            charIds: firstId ? [firstId] : [],
            action: '',
            dialogue: '',
            done: false
        });
        state.editingIdx = state.scenes.length - 1;
        refreshAll();
        el.sceneList?.querySelector('[data-sidx="' + state.editingIdx + '"] .sd-e-act')?.focus();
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
        state.characters = res.characters;
        state.scenes = res.scenes;
        refreshAll();
        toast('Berhasil! ' + res.characters.length + ' tokoh & ' + res.scenes.length + ' adegan otomatis siap copy.', 'success');
        el.charList?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    el.btnSmartParse?.addEventListener('click', runSmartStoryParse);

    el.btnCopyAskAi?.addEventListener('click', () => {
        copyText(KIT.buildSimpleAiAskPrompt(state.duration, state.style), el.btnCopyAskAi);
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

    el.btnReset?.addEventListener('click', () => {
        if (!confirm('Mulai cerita baru? (Semua tokoh & urutan adegan saat ini akan dikosongkan)')) return;
        state.editingIdx = -1;
        state.scenes = [];
        const p0 = KIT.CHAR_PRESETS[0];
        state.characters = [{ id: KIT.uid('ch'), name: 'Tokoh Utama', preset: p0.id, appearance: state.lang === 'id' ? p0.indo : p0.en }];
        state.setting = '';
        if (el.smartPasteInput) el.smartPasteInput.value = '';
        if (el.bulkDlgInput) el.bulkDlgInput.value = '';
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
    populateTopSelects();
    let loaded = false;
    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        if (raw) {
            const p = JSON.parse(raw);
            if (p && Array.isArray(p.characters) && p.characters.length) {
                const validPresetIds = new Set(KIT.CHAR_PRESETS.map((pr) => pr.id));
                state.style = KIT.STYLES[p.style] ? p.style : 'cdrama_modern';
                state.duration = [5, 8, 10, 15].includes(Number(p.duration)) ? Number(p.duration) : 15;
                state.lang = p.lang === 'id' ? 'id' : 'en';
                state.relayMode = p.relayMode !== false;
                state.setting = String(p.setting || '');
                state.characters = p.characters.map((ch) => ({
                    ...ch,
                    preset: validPresetIds.has(ch.preset) ? ch.preset : 'custom'
                }));
                state.scenes = Array.isArray(p.scenes) ? p.scenes : [];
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
    }

    refreshAll();
})();
