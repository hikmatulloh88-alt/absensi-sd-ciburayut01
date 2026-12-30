(function () {
    'use strict';

    const ENG = window.SDPromptEngine;
    if (!ENG) return;

    const $ = (id) => document.getElementById(id);
    const rootEl = $('sdStudioRoot');
    const csrfToken = rootEl ? (rootEl.getAttribute('data-csrf') || '') : '';
    const DRAFT_KEY = 'sicibu_omni_prompt_drama_v2';

    const el = {
        statScenes: $('sdStatScenes'),
        statDur: $('sdStatDur'),
        statDone: $('sdStatDone'),
        projectSelect: $('sdProjectSelect'),
        btnNewProject: $('sdBtnNewProject'),
        btnSaveProject: $('sdBtnSaveProject'),
        btnDeleteProject: $('sdBtnDeleteProject'),
        btnExportJson: $('sdBtnExportJson'),
        btnImportJson: $('sdBtnImportJson'),
        inputJson: $('sdInputJson'),
        saveStatus: $('sdSaveStatus'),
        btnToggleAiCollab: $('sdBtnToggleAiCollab'),
        aiCollabBody: $('sdAiCollabBody'),
        aiIdea: $('sdAiIdea'),
        aiClipCount: $('sdAiClipCount'),
        btnCopyAiPrompt: $('sdBtnCopyAiPrompt'),
        btnDownloadBlankTpl: $('sdBtnDownloadBlankTpl'),
        aiPasteBox: $('sdAiPasteBox'),
        btnImportAiPaste: $('sdBtnImportAiPaste'),
        btnClearAiPaste: $('sdBtnClearAiPaste'),
        tplGrid: $('sdTemplateGrid'),
        title: $('sdTitle'),
        styleLock: $('sdStyleLock'),
        clipDur: $('sdClipDur'),
        aspect: $('sdAspect'),
        promptLang: $('sdPromptLang'),
        btnAddChar: $('sdBtnAddChar'),
        charList: $('sdCharList'),
        settingLock: $('sdSettingLock'),
        settingPreset: $('sdSettingPreset'),
        storyInput: $('sdStoryInput'),
        targetClips: $('sdTargetClips'),
        btnGenerateClips: $('sdBtnGenerateClips'),
        btnExtendClip: $('sdBtnExtendClip'),
        btnCopyAll: $('sdBtnCopyAll'),
        btnDownloadTxt: $('sdBtnDownloadTxt'),
        clipCards: $('sdClipCards')
    };

    const state = {
        dbId: 0,
        project: null
    };

    function esc(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function clamp(v, min, max) {
        return Math.min(max, Math.max(min, v));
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

    function normalizeProject(raw) {
        const p = raw && typeof raw === 'object' ? raw : {};
        const chars = Array.isArray(p.characters) && p.characters.length
            ? p.characters.map((c) => ({
                id: c.id || ENG.uid('ch'),
                name: String(c.name || 'Tokoh'),
                preset: c.preset || 'custom',
                appearance: String(c.appearance || '')
            }))
            : [{ id: ENG.uid('ch'), name: 'Raka', preset: 'sd_boy', appearance: ENG.CHAR_PRESETS[0].en }];

        const clipsSrc = Array.isArray(p.scenes) ? p.scenes : (Array.isArray(p.clips) ? p.clips : []);
        const scenes = clipsSrc.map((sc) => ({
            id: sc.id || ENG.uid('clip'),
            action: String(sc.action || sc.title || ''),
            dialogue: String(sc.dialogue || ''),
            camera: sc.camera || 'medium',
            charIds: Array.isArray(sc.charIds) ? sc.charIds : (chars[0] ? [chars[0].id] : []),
            done: Boolean(sc.done)
        }));

        return {
            title: String(p.title || 'Drama AI 8 Detik'),
            genre: String(p.genre || p.styleLock || 'realistic_film'),
            styleLock: ENG.STYLE_LOCKS[p.styleLock] ? p.styleLock : 'realistic_film',
            clipDuration: [5, 8, 10, 15].includes(Number(p.clipDuration)) ? Number(p.clipDuration) : 8,
            aspect: ['16:9', '9:16', '1:1'].includes(p.aspect) ? p.aspect : '16:9',
            promptLang: ['en_id', 'en', 'id'].includes(p.promptLang) ? p.promptLang : 'en_id',
            settingLock: String(p.settingLock || ''),
            story: String(p.story || ''),
            characters: chars,
            scenes
        };
    }

    function saveDraftLocal() {
        try {
            localStorage.setItem(DRAFT_KEY, JSON.stringify({ dbId: state.dbId || 0, project: state.project }));
        } catch (e) {}
    }

    function updateStats() {
        const scenes = (state.project && state.project.scenes) || [];
        const dur = scenes.length * (Number(state.project && state.project.clipDuration) || 8);
        const doneCount = scenes.filter((s) => s.done).length;
        if (el.statScenes) el.statScenes.textContent = String(scenes.length);
        if (el.statDur) el.statDur.textContent = formatTime(dur);
        if (el.statDone) el.statDone.textContent = doneCount + '/' + scenes.length;
    }

    async function copyTextSafe(text, btnEl) {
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
            if (btnEl) {
                const orig = btnEl.getAttribute('data-orig-lbl') || btnEl.textContent;
                btnEl.setAttribute('data-orig-lbl', orig);
                btnEl.textContent = '✓ Tersalin!';
                btnEl.classList.add('copied');
                setTimeout(() => {
                    btnEl.textContent = orig;
                    btnEl.classList.remove('copied');
                }, 1600);
            }
            toast('Prompt disalin! Tinggal tempel ke Omni Flash.', 'success');
        } else {
            toast('Gagal menyalin otomatis, blok teks di kotak lalu Ctrl+C.', 'error');
        }
    }

    function syncFormFromProject() {
        const p = state.project;
        if (!p) return;
        if (el.title) el.title.value = p.title || '';
        if (el.styleLock) el.styleLock.value = p.styleLock || 'realistic_film';
        if (el.clipDur) el.clipDur.value = String(p.clipDuration || 8);
        if (el.aspect) el.aspect.value = p.aspect || '16:9';
        if (el.promptLang) el.promptLang.value = p.promptLang || 'en_id';
        if (el.settingLock) el.settingLock.value = p.settingLock || '';
        if (el.storyInput) el.storyInput.value = p.story || '';
        if (el.btnDeleteProject) el.btnDeleteProject.hidden = !(state.dbId > 0);
    }

    function renderTemplates() {
        if (!el.tplGrid) return;
        el.tplGrid.innerHTML = ENG.TEMPLATES.map((tpl) => (
            '<button type="button" class="sd-tpl-card" data-tpl="' + esc(tpl.id) + '">'
            + '<strong>' + esc(tpl.label) + '</strong>'
            + '<small>' + esc(tpl.desc) + '</small>'
            + '</button>'
        )).join('');

        el.tplGrid.querySelectorAll('.sd-tpl-card').forEach((btn) => {
            btn.addEventListener('click', () => {
                const tplId = btn.getAttribute('data-tpl');
                const tpl = ENG.TEMPLATES.find((t) => t.id === tplId);
                if (!tpl) return;
                if (state.project.scenes.length && !confirm('Ganti proyek aktif dengan contoh "' + tpl.label + '"?')) {
                    return;
                }
                state.dbId = 0;
                if (el.projectSelect) el.projectSelect.value = '';
                const base = normalizeProject(tpl.data);
                if (base.story) {
                    base.scenes = ENG.buildClipsFromStory(base.story, 'auto', base.characters);
                }
                state.project = base;
                refreshAll();
                toast('Contoh cerita dimuat! Tinggal copy prompt atau ubah sesuai ide Anda.', 'success');
            });
        });
    }

    function renderCharacters() {
        if (!el.charList) return;
        const chars = state.project.characters || [];
        el.charList.innerHTML = chars.map((ch, idx) => {
            const presetOpts = ENG.CHAR_PRESETS.map((pr) => (
                '<option value="' + esc(pr.id) + '"' + (pr.id === ch.preset ? ' selected' : '') + '>' + esc(pr.label) + '</option>'
            )).join('');
            return (
                '<div class="sd-char-row" data-cidx="' + idx + '">'
                + '<input type="text" class="sd-input sm sd-ch-name" value="' + esc(ch.name) + '" placeholder="Nama tokoh (mis. Raka)">'
                + '<select class="sd-select sm sd-ch-preset" title="Pilih ciri fisik cepat">' + presetOpts + '</select>'
                + '<input type="text" class="sd-input sm sd-ch-app" value="' + esc(ch.appearance) + '" placeholder="Ciri wajah, umur, rambut & baju tetap...">'
                + '<button type="button" class="sd-btn danger sm sd-ch-del" title="Hapus tokoh"' + (chars.length <= 1 ? ' disabled' : '') + '>✕</button>'
                + '</div>'
            );
        }).join('');

        el.charList.querySelectorAll('.sd-char-row').forEach((row) => {
            const idx = Number(row.getAttribute('data-cidx'));
            const ch = state.project.characters[idx];
            if (!ch) return;

            row.querySelector('.sd-ch-name')?.addEventListener('input', (ev) => {
                ch.name = ev.target.value;
                refreshGeneratedPromptsOnly();
                saveDraftLocal();
            });
            row.querySelector('.sd-ch-preset')?.addEventListener('change', (ev) => {
                ch.preset = ev.target.value;
                const found = ENG.CHAR_PRESETS.find((p) => p.id === ch.preset);
                if (found && found.id !== 'custom') {
                    ch.appearance = state.project.promptLang === 'id' ? found.id : found.en;
                    const appInp = row.querySelector('.sd-ch-app');
                    if (appInp) appInp.value = ch.appearance;
                }
                refreshGeneratedPromptsOnly();
                saveDraftLocal();
            });
            row.querySelector('.sd-ch-app')?.addEventListener('input', (ev) => {
                ch.appearance = ev.target.value;
                ch.preset = 'custom';
                refreshGeneratedPromptsOnly();
                saveDraftLocal();
            });
            row.querySelector('.sd-ch-del')?.addEventListener('click', () => {
                if (state.project.characters.length <= 1) return;
                const removedId = ch.id;
                state.project.characters.splice(idx, 1);
                state.project.scenes.forEach((sc) => {
                    sc.charIds = (sc.charIds || []).filter((id) => id !== removedId);
                });
                refreshAll();
            });
        });
    }

    function refreshGeneratedPromptsOnly() {
        const scenes = state.project.scenes || [];
        document.querySelectorAll('.sd-clip-card').forEach((card) => {
            const idx = Number(card.getAttribute('data-sidx'));
            const sc = scenes[idx];
            const out = card.querySelector('.sd-prompt-out');
            if (sc && out) {
                out.value = ENG.buildClipPrompt(state.project, sc, idx, scenes.length);
            }
        });
        updateStats();
    }

    function renderClips() {
        if (!el.clipCards) return;
        const scenes = state.project.scenes || [];
        const chars = state.project.characters || [];
        const dur = Number(state.project.clipDuration) || 8;

        if (!scenes.length) {
            el.clipCards.innerHTML = '<div class="sd-muted" style="padding:14px 4px;">Belum ada rangkaian klip. Tulis ide cerita di atas lalu klik <strong>✨ Pecah Cerita Jadi Prompt 8 Detik</strong> atau klik <strong>➕ Sambung Adegan Baru (+8d)</strong>.</div>';
            updateStats();
            return;
        }

        el.clipCards.innerHTML = scenes.map((sc, idx) => {
            const t0 = formatTime(idx * dur);
            const t1 = formatTime((idx + 1) * dur);
            const promptText = ENG.buildClipPrompt(state.project, sc, idx, scenes.length);

            const charPills = chars.map((c) => {
                const active = (sc.charIds || []).includes(c.id);
                return '<button type="button" class="sd-pill-toggle' + (active ? ' active' : '') + '" data-cid="' + esc(c.id) + '">'
                    + (active ? '✓ ' : '+ ') + esc(c.name) + '</button>';
            }).join('');

            const camOpts = ENG.CAMERA_OPTIONS.map((cm) => (
                '<option value="' + esc(cm.id) + '"' + (cm.id === sc.camera ? ' selected' : '') + '>' + esc(cm.label) + '</option>'
            )).join('');

            return (
                '<article class="sd-clip-card' + (sc.done ? ' done' : '') + '" data-sidx="' + idx + '">'
                + '<div class="sd-clip-top">'
                + '<div class="sd-clip-badge">'
                + '<span>🎬 Klip #' + (idx + 1) + '</span>'
                + '<span class="sd-clip-time">' + t0 + ' – ' + t1 + ' (' + dur + 'd)</span>'
                + '</div>'
                + '<div class="sd-btn-group">'
                + '<label class="sd-done-check"><input type="checkbox" class="sd-chk-done"' + (sc.done ? ' checked' : '') + '><span>Sudah Di-generate</span></label>'
                + '<button type="button" class="sd-btn muted sm sd-mv-up"' + (idx === 0 ? ' disabled' : '') + ' title="Geser naik">↑</button>'
                + '<button type="button" class="sd-btn muted sm sd-mv-dn"' + (idx === scenes.length - 1 ? ' disabled' : '') + ' title="Geser turun">↓</button>'
                + '<button type="button" class="sd-btn danger sm sd-del-clip" title="Hapus klip">✕</button>'
                + '</div>'
                + '</div>'

                + '<div class="sd-char-pills"><span class="sd-muted" style="font-weight:700;">Tokoh tampil:</span>' + charPills + '</div>'

                + '<div class="sd-clip-grid">'
                + '<label class="sd-field"><span>Kejadian / Aksi di Klip #' + (idx + 1) + '</span>'
                + '<input type="text" class="sd-input sm sd-sc-action" value="' + esc(sc.action) + '" placeholder="Apa yang dilakukan tokoh selama ' + dur + ' detik ini?"></label>'
                + '<label class="sd-field"><span>Sudut Kamera</span>'
                + '<select class="sd-select sm sd-sc-cam">' + camOpts + '</select></label>'
                + '<label class="sd-field"><span>Dialog / Suara (Opsional)</span>'
                + '<input type="text" class="sd-input sm sd-sc-dlg" value="' + esc(sc.dialogue) + '" placeholder="Kalimat ucapan tokoh (jika bersuara)"></label>'
                + '</div>'

                + (idx > 0 ? '<div class="sd-ref-tip">💡 <strong>Tips Nyambung di Omni Flash:</strong> Screenshot/pakai frame terakhir video <strong>Klip #' + idx + '</strong> sebagai gambar awal (First Frame), lalu tempel prompt di bawah!</div>' : '')

                + '<div class="sd-prompt-box-wrap">'
                + '<textarea class="sd-prompt-out" rows="4" readonly aria-label="Prompt Klip ' + (idx + 1) + '">' + esc(promptText) + '</textarea>'
                + '<button type="button" class="sd-btn primary sd-copy-btn">📋 Copy Prompt</button>'
                + '</div>'
                + '</article>'
            );
        }).join('');

        el.clipCards.querySelectorAll('.sd-clip-card').forEach((card) => {
            const idx = Number(card.getAttribute('data-sidx'));
            const sc = scenes[idx];
            if (!sc) return;

            card.querySelector('.sd-chk-done')?.addEventListener('change', (ev) => {
                sc.done = ev.target.checked;
                card.classList.toggle('done', sc.done);
                updateStats();
                saveDraftLocal();
            });
            card.querySelector('.sd-mv-up')?.addEventListener('click', () => {
                if (idx <= 0) return;
                [scenes[idx - 1], scenes[idx]] = [scenes[idx], scenes[idx - 1]];
                refreshAll();
            });
            card.querySelector('.sd-mv-dn')?.addEventListener('click', () => {
                if (idx >= scenes.length - 1) return;
                [scenes[idx + 1], scenes[idx]] = [scenes[idx], scenes[idx + 1]];
                refreshAll();
            });
            card.querySelector('.sd-del-clip')?.addEventListener('click', () => {
                scenes.splice(idx, 1);
                refreshAll();
            });
            card.querySelectorAll('.sd-pill-toggle').forEach((pill) => {
                pill.addEventListener('click', () => {
                    const cid = pill.getAttribute('data-cid');
                    const list = sc.charIds || [];
                    const pos = list.indexOf(cid);
                    if (pos !== -1) list.splice(pos, 1);
                    else list.push(cid);
                    sc.charIds = list;
                    pill.classList.toggle('active', pos === -1);
                    const ch = chars.find((c) => c.id === cid);
                    if (ch) pill.textContent = (pos === -1 ? '✓ ' : '+ ') + ch.name;
                    refreshGeneratedPromptsOnly();
                    saveDraftLocal();
                });
            });
            card.querySelector('.sd-sc-action')?.addEventListener('input', (ev) => {
                sc.action = ev.target.value;
                refreshGeneratedPromptsOnly();
                saveDraftLocal();
            });
            card.querySelector('.sd-sc-cam')?.addEventListener('change', (ev) => {
                sc.camera = ev.target.value;
                refreshGeneratedPromptsOnly();
                saveDraftLocal();
            });
            card.querySelector('.sd-sc-dlg')?.addEventListener('input', (ev) => {
                sc.dialogue = ev.target.value;
                refreshGeneratedPromptsOnly();
                saveDraftLocal();
            });
            const copyBtn = card.querySelector('.sd-copy-btn');
            const outTa = card.querySelector('.sd-prompt-out');
            copyBtn?.addEventListener('click', () => {
                if (outTa) copyTextSafe(outTa.value, copyBtn);
            });
        });

        updateStats();
    }

    function refreshAll() {
        syncFormFromProject();
        renderCharacters();
        renderClips();
        saveDraftLocal();
    }

    /* ==================== SIMPAN & MUAT SERVER (api.php) ==================== */
    async function refreshServerProjectList() {
        if (!el.projectSelect) return;
        try {
            const resp = await fetch('/absensi_sd/modules/studio_drama/api.php?action=list');
            const json = await resp.json();
            if (!resp.ok || !json || !json.ok) return;
            const opts = ['<option value="">-- Draf Aktif Saat Ini --</option>'];
            (json.projects || []).forEach((p) => {
                opts.push('<option value="' + p.id + '">🎭 ' + esc(p.judul) + ' (' + p.total_adegan + ' klip)</option>');
            });
            el.projectSelect.innerHTML = opts.join('');
            if (state.dbId > 0) el.projectSelect.value = String(state.dbId);
        } catch (e) {}
    }

    async function saveToServer() {
        if (!state.project) return;
        if (el.btnSaveProject) el.btnSaveProject.disabled = true;
        if (el.saveStatus) el.saveStatus.textContent = 'Menyimpan...';
        try {
            const estDur = state.project.scenes.length * (Number(state.project.clipDuration) || 8);
            const payload = { ...state.project, genre: state.project.styleLock };
            const fd = new FormData();
            fd.append('action', 'save');
            fd.append('csrf_token', csrfToken);
            fd.append('id', String(state.dbId || 0));
            fd.append('estimasi_detik', String(estDur));
            fd.append('data_json', JSON.stringify(payload));
            const resp = await fetch('/absensi_sd/modules/studio_drama/api.php', { method: 'POST', body: fd });
            const json = await resp.json();
            if (!resp.ok || !json || !json.ok) throw new Error((json && json.error) || 'Gagal menyimpan');
            state.dbId = Number(json.id) || state.dbId;
            saveDraftLocal();
            await refreshServerProjectList();
            if (el.btnDeleteProject) el.btnDeleteProject.hidden = !(state.dbId > 0);
            if (el.saveStatus) el.saveStatus.textContent = '✓ Tersimpan di server SICIBU';
            toast('Rangkaian prompt tersimpan di server!', 'success');
        } catch (err) {
            if (el.saveStatus) el.saveStatus.textContent = 'Tersimpan di browser';
            toast((err && err.message) || 'Gagal menyimpan ke server.', 'error');
        } finally {
            if (el.btnSaveProject) el.btnSaveProject.disabled = false;
        }
    }

    /* ==================== EVENT LISTENERS ==================== */
    el.title?.addEventListener('input', () => { state.project.title = el.title.value; saveDraftLocal(); });
    el.styleLock?.addEventListener('change', () => { state.project.styleLock = el.styleLock.value; refreshGeneratedPromptsOnly(); saveDraftLocal(); });
    el.clipDur?.addEventListener('change', () => { state.project.clipDuration = Number(el.clipDur.value) || 8; renderClips(); saveDraftLocal(); });
    el.aspect?.addEventListener('change', () => { state.project.aspect = el.aspect.value; refreshGeneratedPromptsOnly(); saveDraftLocal(); });
    el.promptLang?.addEventListener('change', () => { state.project.promptLang = el.promptLang.value; refreshGeneratedPromptsOnly(); saveDraftLocal(); });
    el.settingLock?.addEventListener('input', () => { state.project.settingLock = el.settingLock.value; refreshGeneratedPromptsOnly(); saveDraftLocal(); });
    el.storyInput?.addEventListener('input', () => { state.project.story = el.storyInput.value; saveDraftLocal(); });

    el.settingPreset?.addEventListener('change', () => {
        const key = el.settingPreset.value;
        if (key && ENG.SETTING_PRESETS[key]) {
            state.project.settingLock = ENG.SETTING_PRESETS[key];
            if (el.settingLock) el.settingLock.value = state.project.settingLock;
            refreshGeneratedPromptsOnly();
            saveDraftLocal();
        }
    });

    el.btnAddChar?.addEventListener('click', () => {
        const n = state.project.characters.length + 1;
        state.project.characters.push({
            id: ENG.uid('ch'),
            name: 'Tokoh ' + n,
            preset: 'youth_dark',
            appearance: ENG.CHAR_PRESETS[2].en
        });
        refreshAll();
    });

    el.btnGenerateClips?.addEventListener('click', () => {
        const story = (el.storyInput ? el.storyInput.value : '').trim();
        if (!story) {
            toast('Tulis ide cerita terlebih dahulu di kotak Langkah 2!', 'error');
            el.storyInput?.focus();
            return;
        }
        state.project.story = story;
        const target = el.targetClips ? el.targetClips.value : 'auto';
        const clips = ENG.buildClipsFromStory(story, target, state.project.characters);
        if (!clips.length) {
            toast('Cerita belum bisa dipecah, tambahkan beberapa kalimat.', 'error');
            return;
        }
        state.project.scenes = clips;
        refreshAll();
        toast('Berhasil memecah cerita menjadi ' + clips.length + ' prompt siap copy!', 'success');
        el.clipCards?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    el.btnExtendClip?.addEventListener('click', () => {
        const scenes = state.project.scenes;
        const chars = state.project.characters;
        const prev = scenes[scenes.length - 1];
        scenes.push({
            id: ENG.uid('clip'),
            action: '',
            dialogue: '',
            camera: scenes.length % 2 === 0 ? 'follow' : 'ots',
            charIds: prev && prev.charIds && prev.charIds.length ? prev.charIds.slice() : (chars[0] ? [chars[0].id] : []),
            done: false
        });
        refreshAll();
        const inputs = el.clipCards?.querySelectorAll('.sd-sc-action');
        if (inputs && inputs.length) inputs[inputs.length - 1].focus();
    });

    el.btnCopyAll?.addEventListener('click', () => {
        const scenes = state.project.scenes || [];
        if (!scenes.length) return;
        const dur = Number(state.project.clipDuration) || 8;
        const txt = scenes.map((sc, i) => (
            '=== KLIP #' + (i + 1) + ' (' + formatTime(i * dur) + ' - ' + formatTime((i + 1) * dur) + ') ===\n'
            + ENG.buildClipPrompt(state.project, sc, i, scenes.length)
        )).join('\n\n');
        copyTextSafe(txt, el.btnCopyAll);
    });

    el.btnDownloadTxt?.addEventListener('click', () => {
        const scenes = state.project.scenes || [];
        if (!scenes.length) return;
        const dur = Number(state.project.clipDuration) || 8;
        const header = (state.project.title || 'Drama AI') + '\nLatar: ' + (state.project.settingLock || '-') + '\n\n';
        const body = scenes.map((sc, i) => (
            '=== KLIP #' + (i + 1) + ' (' + formatTime(i * dur) + ' - ' + formatTime((i + 1) * dur) + ') ===\n'
            + ENG.buildClipPrompt(state.project, sc, i, scenes.length)
        )).join('\n\n');
        const blob = new Blob([header + body + '\n'], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        const safeName = String(state.project.title || 'Prompt_Drama_AI').replace(/[^a-zA-Z0-9_\-\s]/g, '').trim().replace(/\s+/g, '_') || 'Prompt_Drama_AI';
        a.href = url;
        a.download = safeName + '.txt';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    function downloadJsonFile(obj, baseName) {
        const blob = new Blob([JSON.stringify(obj, null, 2)], { type: 'application/json;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        const safe = String(baseName || 'Template_Film_AI').replace(/[^a-zA-Z0-9_\-\s]/g, '').trim().replace(/\s+/g, '_') || 'Template_Film_AI';
        a.href = url;
        a.download = safe + '.json';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    function applyParsedAiProject(rawText, clearPasteOnSuccess) {
        try {
            const parsed = ENG.parseAiProjectPayload(rawText);
            state.dbId = 0;
            if (el.projectSelect) el.projectSelect.value = '';
            state.project = normalizeProject(parsed);
            refreshAll();
            if (clearPasteOnSuccess && el.aiPasteBox) {
                el.aiPasteBox.value = '';
            }
            toast('Berhasil memuat "' + state.project.title + '" (' + state.project.scenes.length + ' klip siap copy)!', 'success');
            el.clipCards?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (err) {
            toast((err && err.message) || 'Gagal membaca JSON proyek film.', 'error');
        }
    }

    el.btnToggleAiCollab?.addEventListener('click', () => {
        if (!el.aiCollabBody) return;
        const nextHidden = !el.aiCollabBody.hidden;
        el.aiCollabBody.hidden = nextHidden;
        el.btnToggleAiCollab.setAttribute('aria-expanded', nextHidden ? 'false' : 'true');
    });

    el.btnCopyAiPrompt?.addEventListener('click', () => {
        const prompt = ENG.buildAiMasterPrompt({
            idea: (el.aiIdea ? el.aiIdea.value : '') || (el.storyInput ? el.storyInput.value : '') || (state.project && state.project.title),
            clipCount: el.aiClipCount ? Number(el.aiClipCount.value) : 5,
            clipDuration: state.project ? state.project.clipDuration : 8,
            aspect: state.project ? state.project.aspect : '16:9',
            styleLock: state.project ? state.project.styleLock : 'realistic_film',
            promptLang: state.project ? state.project.promptLang : 'en_id'
        });
        copyTextSafe(prompt, el.btnCopyAiPrompt);
    });

    el.btnDownloadBlankTpl?.addEventListener('click', () => {
        const tplObj = ENG.buildBlankFilmTemplate(state.project);
        downloadJsonFile(tplObj, 'Template_Proyek_Film_8Detik');
        toast('Template kosong (.JSON) diunduh! Kirim ke Gemini/AI untuk diisi.', 'success');
    });

    el.btnImportAiPaste?.addEventListener('click', () => {
        applyParsedAiProject(el.aiPasteBox ? el.aiPasteBox.value : '', true);
    });

    el.btnClearAiPaste?.addEventListener('click', () => {
        if (el.aiPasteBox) el.aiPasteBox.value = '';
    });

    el.btnExportJson?.addEventListener('click', () => {
        downloadJsonFile(state.project, (state.project && state.project.title) || 'Proyek_Film_AI');
        toast('File proyek .JSON berhasil diunduh.', 'success');
    });

    el.btnImportJson?.addEventListener('click', () => el.inputJson?.click());
    el.inputJson?.addEventListener('change', async (ev) => {
        const file = ev.target.files && ev.target.files[0];
        ev.target.value = '';
        if (!file) return;
        try {
            const txt = await file.text();
            applyParsedAiProject(txt, false);
        } catch (err) {
            toast('Gagal membaca file JSON.', 'error');
        }
    });

    el.btnNewProject?.addEventListener('click', () => {
        if (!confirm('Buat proyek cerita baru?')) return;
        state.dbId = 0;
        if (el.projectSelect) el.projectSelect.value = '';
        state.project = normalizeProject(ENG.TEMPLATES[ENG.TEMPLATES.length - 1].data);
        refreshAll();
    });

    el.btnSaveProject?.addEventListener('click', saveToServer);

    el.projectSelect?.addEventListener('change', async () => {
        const id = Number(el.projectSelect.value || 0);
        if (!id) return;
        try {
            const resp = await fetch('/absensi_sd/modules/studio_drama/api.php?action=load&id=' + id);
            const json = await resp.json();
            if (!resp.ok || !json || !json.ok || !json.project) throw new Error('Gagal memuat proyek');
            state.dbId = id;
            state.project = normalizeProject(json.project);
            refreshAll();
            toast('Proyek "' + state.project.title + '" dimuat.', 'success');
        } catch (err) {
            toast('Gagal memuat proyek.', 'error');
        }
    });

    el.btnDeleteProject?.addEventListener('click', async () => {
        if (!state.dbId || !confirm('Hapus proyek prompt ini dari server?')) return;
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
            await refreshServerProjectList();
            refreshAll();
            toast('Proyek dihapus.', 'success');
        } catch (err) {
            toast('Gagal menghapus proyek.', 'error');
        }
    });

    // Inisialisasi awal
    renderTemplates();
    let loaded = false;
    try {
        const saved = localStorage.getItem(DRAFT_KEY);
        if (saved) {
            const parsed = JSON.parse(saved);
            if (parsed && parsed.project) {
                state.dbId = clamp(Number(parsed.dbId) || 0, 0, 9999999);
                state.project = normalizeProject(parsed.project);
                loaded = true;
            }
        }
    } catch (e) {}

    if (!loaded) {
        const tpl = ENG.TEMPLATES[0].data;
        const base = normalizeProject(tpl);
        base.scenes = ENG.buildClipsFromStory(base.story, 'auto', base.characters);
        state.project = base;
    }

    refreshAll();
    refreshServerProjectList();
})();
