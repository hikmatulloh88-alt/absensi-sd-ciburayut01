(function () {
    'use strict';

    const GF = window.GFlowBuilder;
    if (!GF) return;

    const $ = (id) => document.getElementById(id);
    const rootEl = $('sdStudioRoot');
    const csrfToken = rootEl ? (rootEl.getAttribute('data-csrf') || '') : '';
    const DRAFT_KEY = 'sicibu_gflow_prompt_v3';

    const el = {
        projectSelect: $('sdProjectSelect'),
        btnSaveProject: $('sdBtnSaveProject'),
        btnDeleteProject: $('sdBtnDeleteProject'),
        starterPills: $('sdStarterPills'),
        setupSummary: $('sdSetupSummary'),
        btnToggleSetup: $('sdBtnToggleSetup'),
        setupBody: $('sdSetupBody'),
        title: $('sdTitle'),
        style: $('sdStyle'),
        settingPreset: $('sdSettingPreset'),
        settingText: $('sdSettingText'),
        btnAddChar: $('sdBtnAddChar'),
        charList: $('sdCharList'),
        clipDuration: $('sdClipDuration'),
        promptLang: $('sdPromptLang'),
        modeHint: $('sdModeHint'),
        activeCharChips: $('sdActiveCharChips'),
        camSelect: $('sdCamSelect'),
        moodSelect: $('sdMoodSelect'),
        actionInput: $('sdActionInput'),
        dialogueInput: $('sdDialogueInput'),
        btnAddToFlow: $('sdBtnAddToFlow'),
        btnCopyLive: $('sdBtnCopyLive'),
        livePromptOut: $('sdLivePromptOut'),
        sceneCountLabel: $('sdSceneCountLabel'),
        totalDurLabel: $('sdTotalDurLabel'),
        btnContinueScene: $('sdBtnContinueScene'),
        btnCopyAll: $('sdBtnCopyAll'),
        btnDownloadTxt: $('sdBtnDownloadTxt'),
        flowList: $('sdFlowList')
    };

    const state = {
        dbId: 0,
        editingClipIndex: -1,
        project: null,
        draft: {
            mode: 'text',
            camera: 'tracking',
            mood: 'natural',
            charIds: ['c1'],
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

    function normalizeProject(raw) {
        const p = raw && typeof raw === 'object' ? raw : {};
        const chars = Array.isArray(p.characters) && p.characters.length
            ? p.characters.map((c) => ({
                id: c.id || GF.uid('ch'),
                name: String(c.name || 'Tokoh'),
                preset: c.preset || 'custom',
                appearance: String(c.appearance || '')
            }))
            : [{ id: 'c1', name: 'Raka', preset: 'sd_boy', appearance: GF.CHAR_PRESETS[0].en }];

        const srcClips = Array.isArray(p.scenes) ? p.scenes : (Array.isArray(p.clips) ? p.clips : []);
        const scenes = srcClips.map((sc) => ({
            id: sc.id || GF.uid('clip'),
            mode: ['text', 'frames', 'ingredients'].includes(sc.mode) ? sc.mode : 'text',
            camera: sc.camera || 'dolly_in',
            mood: sc.mood || 'natural',
            charIds: Array.isArray(sc.charIds) ? sc.charIds : [chars[0].id],
            action: String(sc.action || ''),
            dialogue: String(sc.dialogue || ''),
            done: Boolean(sc.done)
        }));

        return {
            title: String(p.title || 'Cerita Video AI'),
            style: GF.STYLES[p.style] ? p.style : (GF.STYLES[p.styleLock] ? p.styleLock : 'horror_indo'),
            duration: [5, 8, 10].includes(Number(p.duration || p.clipDuration)) ? Number(p.duration || p.clipDuration) : 8,
            lang: p.lang === 'id' ? 'id' : 'en',
            setting: String(p.setting || p.settingLock || ''),
            characters: chars,
            scenes
        };
    }

    function saveDraftLocal() {
        try {
            localStorage.setItem(DRAFT_KEY, JSON.stringify({ dbId: state.dbId, project: state.project, draft: state.draft }));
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
            toast('Prompt disalin! Tinggal tempel ke Nuvgen atau Google Flow.', 'success');
        } else {
            toast('Silakan blok teks prompt lalu tekan Ctrl+C.', 'error');
        }
    }

    function buildPromptForBeat(beat, clipNum) {
        const p = state.project;
        const charMap = {};
        (p.characters || []).forEach((c) => { charMap[c.id] = c; });
        const activeChars = (beat.charIds || []).map((id) => {
            const c = charMap[id];
            if (!c) return null;
            const pr = GF.CHAR_PRESETS.find((x) => x.id === c.preset);
            return { ...c, appearanceId: (pr && pr.id) ? pr.id : c.appearance };
        }).filter(Boolean);

        return GF.buildFlowPrompt({
            mode: beat.mode,
            lang: p.lang,
            style: p.style,
            camera: beat.camera,
            mood: beat.mood,
            duration: p.duration,
            activeChars: activeChars.length ? activeChars : p.characters.slice(0, 1),
            setting: p.setting,
            action: beat.action,
            dialogue: beat.dialogue,
            clipNum
        });
    }

    function populateStaticSelects() {
        if (el.style) {
            el.style.innerHTML = Object.keys(GF.STYLES).map((k) => (
                '<option value="' + k + '">' + esc(GF.STYLES[k].label) + '</option>'
            )).join('');
        }
        if (el.settingPreset) {
            el.settingPreset.innerHTML = '<option value="">-- Pilih lokasi cepat --</option>'
                + GF.SETTINGS.map((s) => '<option value="' + s.id + '">' + esc(s.label) + '</option>').join('');
        }
        if (el.camSelect) {
            el.camSelect.innerHTML = GF.CAMERAS.map((c) => '<option value="' + c.id + '">' + esc(c.label) + '</option>').join('');
        }
        if (el.moodSelect) {
            el.moodSelect.innerHTML = GF.MOODS.map((m) => '<option value="' + m.id + '">' + esc(m.label) + '</option>').join('');
        }
    }

    function renderStarterPills() {
        if (!el.starterPills) return;
        el.starterPills.innerHTML = GF.STARTERS.map((st) => (
            '<button type="button" class="gf-pill" data-st="' + esc(st.id) + '">' + esc(st.label) + '</button>'
        )).join('');
        el.starterPills.querySelectorAll('.gf-pill').forEach((btn) => {
            btn.addEventListener('click', () => {
                const st = GF.STARTERS.find((x) => x.id === btn.getAttribute('data-st'));
                if (!st) return;
                state.dbId = 0;
                state.editingClipIndex = -1;
                if (el.projectSelect) el.projectSelect.value = '';
                state.project = normalizeProject({
                    title: st.label,
                    style: st.style,
                    setting: st.setting,
                    characters: st.chars,
                    scenes: st.clips
                });
                const firstClip = state.project.scenes[0];
                if (firstClip) {
                    state.draft = {
                        mode: firstClip.mode,
                        camera: firstClip.camera,
                        mood: firstClip.mood,
                        charIds: firstClip.charIds.slice(),
                        action: firstClip.action,
                        dialogue: firstClip.dialogue
                    };
                } else {
                    state.draft = {
                        mode: 'text',
                        camera: 'tracking',
                        mood: 'natural',
                        charIds: [state.project.characters[0].id],
                        action: '',
                        dialogue: ''
                    };
                }
                refreshAll();
                toast('Contoh "' + st.label + '" dimuat.', 'success');
            });
        });
    }

    function renderCharactersSetup() {
        if (!el.charList) return;
        const chars = state.project.characters || [];
        el.charList.innerHTML = chars.map((ch, idx) => {
            const opts = GF.CHAR_PRESETS.map((pr) => (
                '<option value="' + esc(pr.id) + '"' + (pr.id === ch.preset ? ' selected' : '') + '>' + esc(pr.label) + '</option>'
            )).join('');
            return (
                '<div class="gf-char-row" data-cidx="' + idx + '">'
                + '<input type="text" class="gf-input sm sd-c-name" value="' + esc(ch.name) + '" placeholder="Nama tokoh">'
                + '<select class="gf-select sm sd-c-preset">' + opts + '</select>'
                + '<input type="text" class="gf-input sm sd-c-app" value="' + esc(ch.appearance) + '" placeholder="Ciri visual tokoh (rambut, baju, usia)...">'
                + '<button type="button" class="gf-btn danger sm sd-c-del"' + (chars.length <= 1 ? ' disabled' : '') + '>✕</button>'
                + '</div>'
            );
        }).join('');

        el.charList.querySelectorAll('.gf-char-row').forEach((row) => {
            const idx = Number(row.getAttribute('data-cidx'));
            const ch = state.project.characters[idx];
            if (!ch) return;

            row.querySelector('.sd-c-name')?.addEventListener('input', (ev) => {
                ch.name = ev.target.value;
                renderActiveCharChips();
                updateLivePrompt();
                renderFlowList();
                saveDraftLocal();
            });
            row.querySelector('.sd-c-preset')?.addEventListener('change', (ev) => {
                ch.preset = ev.target.value;
                const found = GF.CHAR_PRESETS.find((x) => x.id === ch.preset);
                if (found && found.id !== 'custom') {
                    ch.appearance = found.en;
                    const appEl = row.querySelector('.sd-c-app');
                    if (appEl) appEl.value = ch.appearance;
                }
                updateLivePrompt();
                renderFlowList();
                saveDraftLocal();
            });
            row.querySelector('.sd-c-app')?.addEventListener('input', (ev) => {
                ch.appearance = ev.target.value;
                ch.preset = 'custom';
                updateLivePrompt();
                renderFlowList();
                saveDraftLocal();
            });
            row.querySelector('.sd-c-del')?.addEventListener('click', () => {
                if (state.project.characters.length <= 1) return;
                const remId = ch.id;
                state.project.characters.splice(idx, 1);
                state.draft.charIds = state.draft.charIds.filter((id) => id !== remId);
                state.project.scenes.forEach((sc) => {
                    sc.charIds = (sc.charIds || []).filter((id) => id !== remId);
                });
                refreshAll();
            });
        });

        updateSetupSummary();
    }

    function updateSetupSummary() {
        if (!el.setupSummary) return;
        const st = GF.STYLES[state.project.style] || GF.STYLES.realistic_film;
        const names = (state.project.characters || []).map((c) => c.name).filter(Boolean).join(', ');
        el.setupSummary.textContent = ' · ' + (names || '1 Tokoh') + ' · ' + st.label;
    }

    function renderActiveCharChips() {
        if (!el.activeCharChips) return;
        const chars = state.project.characters || [];
        const html = '<span class="gf-muted" style="font-weight:700;">Tokoh di adegan ini:</span>'
            + chars.map((c) => {
                const active = (state.draft.charIds || []).includes(c.id);
                return '<button type="button" class="gf-pill' + (active ? ' active' : '') + '" data-cid="' + esc(c.id) + '">'
                    + (active ? '✓ ' : '+ ') + esc(c.name) + '</button>';
            }).join('');
        el.activeCharChips.innerHTML = html;

        el.activeCharChips.querySelectorAll('.gf-pill').forEach((pill) => {
            pill.addEventListener('click', () => {
                const cid = pill.getAttribute('data-cid');
                const arr = state.draft.charIds || [];
                const idx = arr.indexOf(cid);
                if (idx !== -1) arr.splice(idx, 1);
                else arr.push(cid);
                state.draft.charIds = arr;
                renderActiveCharChips();
                updateLivePrompt();
                saveDraftLocal();
            });
        });
    }

    function syncComposerFromState() {
        const d = state.draft;
        document.querySelectorAll('.gf-mode-btn').forEach((btn) => {
            btn.classList.toggle('active', btn.getAttribute('data-gf-mode') === d.mode);
        });
        if (el.modeHint) {
            if (d.mode === 'frames') {
                el.modeHint.innerHTML = '🎞️ Mode <strong>Frame awal &amp; akhir</strong>: di Nuvgen/Flow, masukkan screenshot frame terakhir video sebelumnya lalu paste prompt ini supaya lanjut mulus.';
            } else if (d.mode === 'ingredients') {
                el.modeHint.innerHTML = '🖼️ Mode <strong>Referensi gambar</strong>: unggah foto Karakter Sheet / lokasi sebagai gambar referensi di Nuvgen atau Google Flow.';
            } else {
                el.modeHint.innerHTML = '📝 Mode <strong>Teks saja</strong>: cocok untuk membuat adegan awal atau lokasi baru cukup dari teks prompt ini.';
            }
        }
        if (el.camSelect) el.camSelect.value = d.camera || 'tracking';
        if (el.moodSelect) el.moodSelect.value = d.mood || 'natural';
        if (el.actionInput) el.actionInput.value = d.action || '';
        if (el.dialogueInput) el.dialogueInput.value = d.dialogue || '';
        if (el.btnAddToFlow) {
            el.btnAddToFlow.textContent = state.editingClipIndex >= 0
                ? '💾 Simpan Perubahan Adegan #' + (state.editingClipIndex + 1)
                : '➕ Simpan ke Urutan Adegan';
        }
        renderActiveCharChips();
        updateLivePrompt();
    }

    function updateLivePrompt() {
        if (!el.livePromptOut) return;
        const clipNum = state.editingClipIndex >= 0 ? (state.editingClipIndex + 1) : (state.project.scenes.length + 1);
        el.livePromptOut.value = buildPromptForBeat(state.draft, clipNum);
    }

    function renderFlowList() {
        if (!el.flowList) return;
        const scenes = state.project.scenes || [];
        const dur = Number(state.project.duration) || 8;
        if (el.sceneCountLabel) el.sceneCountLabel.textContent = scenes.length + ' Klip';
        if (el.totalDurLabel) el.totalDurLabel.textContent = formatTime(scenes.length * dur);

        if (!scenes.length) {
            el.flowList.innerHTML = '<div class="gf-muted">Belum ada adegan tersimpan. Buat prompt di kotak atas lalu klik <strong>➕ Simpan ke Urutan Adegan</strong>.</div>';
            return;
        }

        const modeNames = { text: '📝 Teks saja', frames: '🎞️ Frame awal', ingredients: '🖼️ Referensi gambar' };
        el.flowList.innerHTML = scenes.map((sc, idx) => {
            const t0 = formatTime(idx * dur);
            const t1 = formatTime((idx + 1) * dur);
            const prompt = buildPromptForBeat(sc, idx + 1);
            return (
                '<article class="gf-flow-card' + (sc.done ? ' done' : '') + '" data-idx="' + idx + '">'
                + '<div class="gf-flow-top">'
                + '<div class="gf-flow-meta">'
                + '<span>Adegan #' + (idx + 1) + '</span>'
                + '<span class="gf-tag">' + t0 + '–' + t1 + '</span>'
                + '<span class="gf-tag">' + (modeNames[sc.mode] || '📝 Teks') + '</span>'
                + '</div>'
                + '<div class="gf-btn-group">'
                + '<label class="gf-done-lbl"><input type="checkbox" class="sd-f-done"' + (sc.done ? ' checked' : '') + '><span>Sudah Di-generate</span></label>'
                + '<button type="button" class="gf-btn muted sm sd-f-edit">✏️ Edit</button>'
                + '<button type="button" class="gf-btn primary sm sd-f-copy">📋 Copy</button>'
                + '<button type="button" class="gf-btn danger sm sd-f-del">✕</button>'
                + '</div>'
                + '</div>'
                + (sc.action ? '<div class="gf-flow-idea"><strong>Adegan:</strong> ' + esc(sc.action) + (sc.dialogue ? ' · <em>"' + esc(sc.dialogue) + '"</em>' : '') + '</div>' : '')
                + '<div class="gf-flow-prompt">' + esc(prompt) + '</div>'
                + '</article>'
            );
        }).join('');

        el.flowList.querySelectorAll('.gf-flow-card').forEach((card) => {
            const idx = Number(card.getAttribute('data-idx'));
            const sc = scenes[idx];
            if (!sc) return;

            card.querySelector('.sd-f-done')?.addEventListener('change', (ev) => {
                sc.done = ev.target.checked;
                card.classList.toggle('done', sc.done);
                saveDraftLocal();
            });
            card.querySelector('.sd-f-copy')?.addEventListener('click', (ev) => {
                copyText(buildPromptForBeat(sc, idx + 1), ev.currentTarget);
            });
            card.querySelector('.sd-f-edit')?.addEventListener('click', () => {
                state.editingClipIndex = idx;
                state.draft = {
                    mode: sc.mode,
                    camera: sc.camera,
                    mood: sc.mood,
                    charIds: (sc.charIds || []).slice(),
                    action: sc.action,
                    dialogue: sc.dialogue
                };
                syncComposerFromState();
                el.actionInput?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                el.actionInput?.focus();
            });
            card.querySelector('.sd-f-del')?.addEventListener('click', () => {
                scenes.splice(idx, 1);
                if (state.editingClipIndex === idx) state.editingClipIndex = -1;
                refreshAll();
            });
        });
    }

    function refreshAll() {
        const p = state.project;
        if (el.title) el.title.value = p.title || '';
        if (el.style) el.style.value = p.style || 'horror_indo';
        if (el.settingText) el.settingText.value = p.setting || '';
        if (el.clipDuration) el.clipDuration.value = String(p.duration || 8);
        if (el.promptLang) el.promptLang.value = p.lang || 'en';
        if (el.btnDeleteProject) el.btnDeleteProject.hidden = !(state.dbId > 0);
        renderCharactersSetup();
        syncComposerFromState();
        renderFlowList();
        saveDraftLocal();
    }

    /* ==================== SERVER PROJECT SYNC (api.php) ==================== */
    async function refreshServerProjects() {
        if (!el.projectSelect) return;
        try {
            const resp = await fetch('/absensi_sd/modules/studio_drama/api.php?action=list');
            const json = await resp.json();
            if (!resp.ok || !json || !json.ok) return;
            const opts = ['<option value="">-- Draf Aktif --</option>'];
            (json.projects || []).forEach((p) => {
                opts.push('<option value="' + p.id + '">✨ ' + esc(p.judul) + ' (' + p.total_adegan + ' klip)</option>');
            });
            el.projectSelect.innerHTML = opts.join('');
            if (state.dbId > 0) el.projectSelect.value = String(state.dbId);
        } catch (e) {}
    }

    async function saveProjectToServer() {
        if (!state.project) return;
        if (el.btnSaveProject) el.btnSaveProject.disabled = true;
        try {
            const payload = { ...state.project, genre: state.project.style };
            const fd = new FormData();
            fd.append('action', 'save');
            fd.append('csrf_token', csrfToken);
            fd.append('id', String(state.dbId || 0));
            fd.append('estimasi_detik', String(state.project.scenes.length * (state.project.duration || 8)));
            fd.append('data_json', JSON.stringify(payload));
            const resp = await fetch('/absensi_sd/modules/studio_drama/api.php', { method: 'POST', body: fd });
            const json = await resp.json();
            if (!resp.ok || !json || !json.ok) throw new Error('Gagal menyimpan');
            state.dbId = Number(json.id) || state.dbId;
            saveDraftLocal();
            await refreshServerProjects();
            if (el.btnDeleteProject) el.btnDeleteProject.hidden = !(state.dbId > 0);
            toast('Urutan adegan tersimpan di server!', 'success');
        } catch (e) {
            toast('Tersimpan di browser (gagal kirim ke server).', 'error');
        } finally {
            if (el.btnSaveProject) el.btnSaveProject.disabled = false;
        }
    }

    /* ==================== EVENT LISTENERS ==================== */
    el.btnToggleSetup?.addEventListener('click', () => {
        if (!el.setupBody) return;
        const hidden = !el.setupBody.hidden;
        el.setupBody.hidden = hidden;
        el.btnToggleSetup.setAttribute('aria-expanded', hidden ? 'false' : 'true');
    });

    el.title?.addEventListener('input', () => { state.project.title = el.title.value; saveDraftLocal(); });
    el.style?.addEventListener('change', () => { state.project.style = el.style.value; updateSetupSummary(); updateLivePrompt(); renderFlowList(); saveDraftLocal(); });
    el.settingText?.addEventListener('input', () => { state.project.setting = el.settingText.value; updateLivePrompt(); renderFlowList(); saveDraftLocal(); });
    el.settingPreset?.addEventListener('change', () => {
        const s = GF.SETTINGS.find((x) => x.id === el.settingPreset.value);
        if (s) {
            state.project.setting = s.en;
            if (el.settingText) el.settingText.value = s.en;
            updateLivePrompt();
            renderFlowList();
            saveDraftLocal();
        }
    });
    el.btnAddChar?.addEventListener('click', () => {
        state.project.characters.push({
            id: GF.uid('ch'),
            name: 'Tokoh ' + (state.project.characters.length + 1),
            preset: 'youth_dark',
            appearance: GF.CHAR_PRESETS[2].en
        });
        renderCharactersSetup();
        renderActiveCharChips();
        updateLivePrompt();
        saveDraftLocal();
    });

    document.querySelectorAll('.gf-mode-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.draft.mode = btn.getAttribute('data-gf-mode') || 'text';
            syncComposerFromState();
            saveDraftLocal();
        });
    });

    el.clipDuration?.addEventListener('change', () => {
        state.project.duration = Number(el.clipDuration.value) || 8;
        updateLivePrompt();
        renderFlowList();
        saveDraftLocal();
    });
    el.promptLang?.addEventListener('change', () => {
        state.project.lang = el.promptLang.value === 'id' ? 'id' : 'en';
        updateLivePrompt();
        renderFlowList();
        saveDraftLocal();
    });
    el.camSelect?.addEventListener('change', () => { state.draft.camera = el.camSelect.value; updateLivePrompt(); saveDraftLocal(); });
    el.moodSelect?.addEventListener('change', () => { state.draft.mood = el.moodSelect.value; updateLivePrompt(); saveDraftLocal(); });
    el.actionInput?.addEventListener('input', () => { state.draft.action = el.actionInput.value; updateLivePrompt(); saveDraftLocal(); });
    el.dialogueInput?.addEventListener('input', () => { state.draft.dialogue = el.dialogueInput.value; updateLivePrompt(); saveDraftLocal(); });

    el.btnCopyLive?.addEventListener('click', () => {
        if (el.livePromptOut) copyText(el.livePromptOut.value, el.btnCopyLive);
    });

    el.btnAddToFlow?.addEventListener('click', () => {
        const entry = {
            id: state.editingClipIndex >= 0 ? state.project.scenes[state.editingClipIndex].id : GF.uid('clip'),
            mode: state.draft.mode,
            camera: state.draft.camera,
            mood: state.draft.mood,
            charIds: (state.draft.charIds || []).slice(),
            action: state.draft.action,
            dialogue: state.draft.dialogue,
            done: state.editingClipIndex >= 0 ? Boolean(state.project.scenes[state.editingClipIndex].done) : false
        };
        if (state.editingClipIndex >= 0) {
            state.project.scenes[state.editingClipIndex] = entry;
            state.editingClipIndex = -1;
            toast('Perubahan adegan disimpan!', 'success');
        } else {
            state.project.scenes.push(entry);
            toast('Adegan #' + state.project.scenes.length + ' ditambahkan ke urutan!', 'success');
        }
        syncComposerFromState();
        renderFlowList();
        saveDraftLocal();
    });

    el.btnContinueScene?.addEventListener('click', () => {
        state.editingClipIndex = -1;
        const last = state.project.scenes[state.project.scenes.length - 1];
        state.draft = {
            mode: 'frames', // Sambungan alami di G Flow / Nuvgen pakai Frame awal & akhir
            camera: state.project.scenes.length % 2 === 1 ? 'closeup' : 'ots',
            mood: last ? last.mood : 'natural',
            charIds: last && last.charIds && last.charIds.length ? last.charIds.slice() : [state.project.characters[0].id],
            action: '',
            dialogue: ''
        };
        syncComposerFromState();
        el.actionInput?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        el.actionInput?.focus();
        toast('Siap buat adegan sambungan! Tulis kejadian berikutnya di kotak.', 'info');
    });

    el.btnCopyAll?.addEventListener('click', () => {
        const scenes = state.project.scenes || [];
        if (!scenes.length) return;
        const dur = Number(state.project.duration) || 8;
        const txt = scenes.map((sc, i) => (
            '=== ADEGAN #' + (i + 1) + ' (' + formatTime(i * dur) + ' - ' + formatTime((i + 1) * dur) + ') ===\n'
            + buildPromptForBeat(sc, i + 1)
        )).join('\n\n');
        copyText(txt, el.btnCopyAll);
    });

    el.btnDownloadTxt?.addEventListener('click', () => {
        const scenes = state.project.scenes || [];
        if (!scenes.length) return;
        const dur = Number(state.project.duration) || 8;
        const txt = (state.project.title || 'Prompt Flow & Nuvgen') + '\n\n' + scenes.map((sc, i) => (
            '=== ADEGAN #' + (i + 1) + ' (' + formatTime(i * dur) + ' - ' + formatTime((i + 1) * dur) + ') ===\n'
            + buildPromptForBeat(sc, i + 1)
        )).join('\n\n') + '\n';
        const blob = new Blob([txt], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'Prompt_Flow_Video.txt';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    el.btnSaveProject?.addEventListener('click', saveProjectToServer);
    el.projectSelect?.addEventListener('change', async () => {
        const id = Number(el.projectSelect.value || 0);
        if (!id) return;
        try {
            const resp = await fetch('/absensi_sd/modules/studio_drama/api.php?action=load&id=' + id);
            const json = await resp.json();
            if (!resp.ok || !json || !json.ok || !json.project) throw new Error('Gagal memuat');
            state.dbId = id;
            state.editingClipIndex = -1;
            state.project = normalizeProject(json.project);
            const first = state.project.scenes[0];
            if (first) {
                state.draft = {
                    mode: first.mode, camera: first.camera, mood: first.mood,
                    charIds: first.charIds.slice(), action: first.action, dialogue: first.dialogue
                };
            }
            refreshAll();
            toast('Proyek dimuat!', 'success');
        } catch (e) {
            toast('Gagal memuat proyek.', 'error');
        }
    });

    el.btnDeleteProject?.addEventListener('click', async () => {
        if (!state.dbId || !confirm('Hapus proyek tersimpan ini?')) return;
        try {
            const fd = new FormData();
            fd.append('action', 'delete');
            fd.append('csrf_token', csrfToken);
            fd.append('id', String(state.dbId));
            await fetch('/absensi_sd/modules/studio_drama/api.php', { method: 'POST', body: fd });
            state.dbId = 0;
            if (el.projectSelect) el.projectSelect.value = '';
            await refreshServerProjects();
            refreshAll();
            toast('Proyek dihapus.', 'success');
        } catch (e) {}
    });

    // Inisialisasi
    populateStaticSelects();
    renderStarterPills();

    let restored = false;
    try {
        const raw = localStorage.getItem(DRAFT_KEY);
        if (raw) {
            const parsed = JSON.parse(raw);
            if (parsed && parsed.project) {
                state.dbId = Number(parsed.dbId) || 0;
                state.project = normalizeProject(parsed.project);
                if (parsed.draft) state.draft = { ...state.draft, ...parsed.draft };
                restored = true;
            }
        }
    } catch (e) {}

    if (!restored) {
        const st = GF.STARTERS[0];
        state.project = normalizeProject({
            title: st.label,
            style: st.style,
            setting: st.setting,
            characters: st.chars,
            scenes: st.clips
        });
        state.draft = { ...st.clips[0], charIds: st.clips[0].charIds.slice() };
    }

    refreshAll();
    refreshServerProjects();
})();
