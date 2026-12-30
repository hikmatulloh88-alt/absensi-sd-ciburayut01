(function () {
    'use strict';

    const GF = window.GFlowBuilder;
    if (!GF) return;

    const $ = (id) => document.getElementById(id);
    const rootEl = $('sdStudioRoot');
    const csrfToken = rootEl ? (rootEl.getAttribute('data-csrf') || '') : '';
    const DRAFT_KEY = 'sicibu_gflow_prompt_v4';
    const PAGE_STEP = 25;

    const el = {
        projectSelect: $('sdProjectSelect'),
        btnNewFilm: $('sdBtnNewFilm'),
        btnSaveProject: $('sdBtnSaveProject'),
        btnDeleteProject: $('sdBtnDeleteProject'),
        starterPills: $('sdStarterPills'),
        setupSummary: $('sdSetupSummary'),
        btnToggleStoryImport: $('sdBtnToggleStoryImport'),
        btnToggleSetup: $('sdBtnToggleSetup'),
        bulkStoryBody: $('sdBulkStoryBody'),
        guideMinutes: $('sdGuideMinutes'),
        btnCopyAiGuide: $('sdBtnCopyAiGuide'),
        bulkStoryInput: $('sdBulkStoryInput'),
        activeChapNameInline: $('sdActiveChapNameInline'),
        btnApplyStoryCurrent: $('sdBtnApplyStoryCurrent'),
        btnApplyStoryNewChap: $('sdBtnApplyStoryNewChap'),
        btnClearBulkStory: $('sdBtnClearBulkStory'),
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
        totalFilmLabel: $('sdTotalFilmLabel'),
        btnContinueScene: $('sdBtnContinueScene'),
        btnCopyAll: $('sdBtnCopyAll'),
        btnDownloadTxt: $('sdBtnDownloadTxt'),
        btnExportBackup: $('sdBtnExportBackup'),
        btnImportBackup: $('sdBtnImportBackup'),
        inputBackup: $('sdInputBackup'),
        chapterTabs: $('sdChapterTabs'),
        btnAddChapter: $('sdBtnAddChapter'),
        btnRenameChapter: $('sdBtnRenameChapter'),
        btnDeleteChapter: $('sdBtnDeleteChapter'),
        filterGroup: $('sdFilterGroup'),
        cntAll: $('sdCntAll'),
        cntPending: $('sdCntPending'),
        cntDone: $('sdCntDone'),
        chapMetaLabel: $('sdChapMetaLabel'),
        flowList: $('sdFlowList'),
        loadMoreWrap: $('sdLoadMoreWrap'),
        btnShowMoreClips: $('sdBtnShowMoreClips')
    };

    const state = {
        dbId: 0,
        activeChapterId: '',
        editingClipIndex: -1,
        filterMode: 'all',
        showLimit: PAGE_STEP,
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
        const h = Math.floor(s / 3600);
        const m = Math.floor((s % 3600) / 60);
        const r = s % 60;
        if (h > 0) {
            return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
        }
        return String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
    }

    function toast(msg, type) {
        if (typeof window.showAppToast === 'function') {
            window.showAppToast(msg, type || 'info');
        }
    }

    function normalizeSceneItem(sc, fallbackCharId) {
        return {
            id: (sc && sc.id) || GF.uid('clip'),
            mode: (sc && ['text', 'frames', 'ingredients'].includes(sc.mode)) ? sc.mode : 'text',
            camera: (sc && sc.camera) || 'dolly_in',
            mood: (sc && sc.mood) || 'natural',
            charIds: (sc && Array.isArray(sc.charIds)) ? sc.charIds : (fallbackCharId ? [fallbackCharId] : []),
            action: String((sc && sc.action) || ''),
            dialogue: String((sc && sc.dialogue) || ''),
            done: Boolean(sc && sc.done)
        };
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
            : [{ id: 'c1', name: 'Tokoh Utama', preset: 'sd_boy', appearance: GF.CHAR_PRESETS[0].en }];

        const defCharId = chars[0].id;
        let chapters = [];

        if (Array.isArray(p.chapters) && p.chapters.length) {
            chapters = p.chapters.map((ch, idx) => ({
                id: ch.id || GF.uid('bab'),
                name: String(ch.name || ('Bab ' + (idx + 1))),
                scenes: Array.isArray(ch.scenes) ? ch.scenes.map((s) => normalizeSceneItem(s, defCharId)) : []
            }));
        } else {
            const legacyScenes = Array.isArray(p.scenes) ? p.scenes : (Array.isArray(p.clips) ? p.clips : []);
            chapters = [{
                id: GF.uid('bab'),
                name: 'Bab 1: Pembuka',
                scenes: legacyScenes.map((s) => normalizeSceneItem(s, defCharId))
            }];
        }

        return {
            title: String(p.title || 'Film Drama Baru'),
            style: GF.STYLES[p.style] ? p.style : (GF.STYLES[p.styleLock] ? p.styleLock : 'realistic_film'),
            duration: [5, 8, 10].includes(Number(p.duration || p.clipDuration)) ? Number(p.duration || p.clipDuration) : 8,
            lang: p.lang === 'id' ? 'id' : 'en',
            setting: String(p.setting || p.settingLock || ''),
            characters: chars,
            chapters
        };
    }

    function getActiveChapter() {
        const chaps = (state.project && state.project.chapters) || [];
        const found = chaps.find((c) => c.id === state.activeChapterId);
        if (found) return found;
        if (chaps[0]) {
            state.activeChapterId = chaps[0].id;
            return chaps[0];
        }
        return null;
    }

    function getGlobalOffsetBeforeChapter(chapId) {
        let total = 0;
        const chaps = (state.project && state.project.chapters) || [];
        for (let i = 0; i < chaps.length; i++) {
            if (chaps[i].id === chapId) break;
            total += (chaps[i].scenes || []).length;
        }
        return total;
    }

    function getTotalProjectClips() {
        return ((state.project && state.project.chapters) || []).reduce((acc, c) => acc + (c.scenes ? c.scenes.length : 0), 0);
    }

    function saveDraftLocal() {
        try {
            localStorage.setItem(DRAFT_KEY, JSON.stringify({
                dbId: state.dbId,
                activeChapterId: state.activeChapterId,
                project: state.project,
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
            toast('Berhasil disalin ke clipboard!', 'success');
        } else {
            toast('Silakan blok teks lalu tekan Ctrl+C.', 'error');
        }
    }

    function buildPromptForBeat(beat, globalClipNum) {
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
            clipNum: globalClipNum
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
                if (getTotalProjectClips() > 0 && !confirm('Ganti isi proyek saat ini dengan "' + st.label + '"?')) return;
                loadStarterObject(st);
                toast('"' + st.label + '" siap digunakan.', 'success');
            });
        });
    }

    function loadStarterObject(st) {
        state.dbId = 0;
        state.editingClipIndex = -1;
        state.showLimit = PAGE_STEP;
        state.filterMode = 'all';
        if (el.projectSelect) el.projectSelect.value = '';
        state.project = normalizeProject({
            title: st.id === 'kosong' ? 'Film Drama Saya' : st.label,
            style: st.style,
            setting: st.setting,
            characters: st.chars,
            scenes: st.clips
        });
        state.activeChapterId = state.project.chapters[0].id;
        const firstClip = st.clips && st.clips[0];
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
                state.project.chapters.forEach((chap) => {
                    chap.scenes.forEach((sc) => {
                        sc.charIds = (sc.charIds || []).filter((id) => id !== remId);
                    });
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
        el.activeCharChips.innerHTML = '<span class="gf-muted" style="font-weight:700;">Tokoh di adegan ini:</span>'
            + chars.map((c) => {
                const active = (state.draft.charIds || []).includes(c.id);
                return '<button type="button" class="gf-pill' + (active ? ' active' : '') + '" data-cid="' + esc(c.id) + '">'
                    + (active ? '✓ ' : '+ ') + esc(c.name) + '</button>';
            }).join('');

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
        const chap = getActiveChapter();
        document.querySelectorAll('.gf-mode-btn').forEach((btn) => {
            btn.classList.toggle('active', btn.getAttribute('data-gf-mode') === d.mode);
        });
        if (el.modeHint) {
            if (d.mode === 'frames') {
                el.modeHint.innerHTML = '🎞️ Mode <strong>Frame awal &amp; akhir</strong>: di Nuvgen/Flow, masukkan screenshot frame terakhir video sebelumnya lalu paste prompt ini supaya lanjut mulus.';
            } else if (d.mode === 'ingredients') {
                el.modeHint.innerHTML = '🖼️ Mode <strong>Referensi gambar</strong>: unggah foto Karakter Sheet / lokasi sebagai gambar referensi di Nuvgen atau Google Flow.';
            } else {
                el.modeHint.innerHTML = '📝 Mode <strong>Teks saja</strong>: cocok untuk membuat adegan awal atau pindah ke lokasi baru cukup dari teks prompt ini.';
            }
        }
        if (el.camSelect) el.camSelect.value = d.camera || 'tracking';
        if (el.moodSelect) el.moodSelect.value = d.mood || 'natural';
        if (el.actionInput) el.actionInput.value = d.action || '';
        if (el.dialogueInput) el.dialogueInput.value = d.dialogue || '';
        if (el.btnAddToFlow) {
            const cName = chap ? chap.name : 'Bab 1';
            el.btnAddToFlow.textContent = state.editingClipIndex >= 0
                ? '💾 Simpan Perubahan Adegan'
                : '➕ Simpan ke ' + cName;
        }
        renderActiveCharChips();
        updateLivePrompt();
    }

    function updateLivePrompt() {
        if (!el.livePromptOut) return;
        const chap = getActiveChapter();
        const offset = chap ? getGlobalOffsetBeforeChapter(chap.id) : 0;
        const localNum = state.editingClipIndex >= 0 ? (state.editingClipIndex + 1) : ((chap ? chap.scenes.length : 0) + 1);
        el.livePromptOut.value = buildPromptForBeat(state.draft, offset + localNum);
    }

    function renderChapterBar() {
        const chaps = (state.project && state.project.chapters) || [];
        const activeChap = getActiveChapter();
        const dur = Number(state.project && state.project.duration) || 8;

        if (el.activeChapNameInline && activeChap) {
            el.activeChapNameInline.textContent = activeChap.name;
        }
        if (el.btnDeleteChapter) {
            el.btnDeleteChapter.disabled = chaps.length <= 1;
        }
        if (el.chapterTabs) {
            el.chapterTabs.innerHTML = chaps.map((ch) => {
                const isAct = activeChap && ch.id === activeChap.id;
                return '<button type="button" class="gf-chapter-tab' + (isAct ? ' active' : '') + '" data-chap-id="' + esc(ch.id) + '">'
                    + esc(ch.name) + ' (' + ch.scenes.length + ')'
                    + '</button>';
            }).join('');

            el.chapterTabs.querySelectorAll('.gf-chapter-tab').forEach((btn) => {
                btn.addEventListener('click', () => {
                    state.activeChapterId = btn.getAttribute('data-chap-id');
                    state.editingClipIndex = -1;
                    state.showLimit = PAGE_STEP;
                    refreshAll();
                });
            });
        }

        const totalAll = getTotalProjectClips();
        if (el.totalFilmLabel) {
            el.totalFilmLabel.textContent = 'Total Film: ' + totalAll + ' Klip · ' + formatTime(totalAll * dur);
        }
    }

    function renderFlowList() {
        if (!el.flowList) return;
        const chap = getActiveChapter();
        const scenes = (chap && chap.scenes) || [];
        const dur = Number(state.project.duration) || 8;
        const offset = chap ? getGlobalOffsetBeforeChapter(chap.id) : 0;

        const doneCount = scenes.filter((s) => s.done).length;
        const pendCount = scenes.length - doneCount;
        if (el.cntAll) el.cntAll.textContent = String(scenes.length);
        if (el.cntPending) el.cntPending.textContent = String(pendCount);
        if (el.cntDone) el.cntDone.textContent = String(doneCount);
        if (el.chapMetaLabel && chap) {
            el.chapMetaLabel.textContent = chap.name + ': ' + scenes.length + ' klip (' + formatTime(scenes.length * dur) + ')';
        }

        if (el.filterGroup) {
            el.filterGroup.querySelectorAll('[data-filter]').forEach((b) => {
                b.classList.toggle('active', b.getAttribute('data-filter') === state.filterMode);
            });
        }

        const indexed = scenes.map((sc, idx) => ({ sc, idx })).filter((item) => {
            if (state.filterMode === 'pending') return !item.sc.done;
            if (state.filterMode === 'done') return Boolean(item.sc.done);
            return true;
        });

        if (!indexed.length) {
            el.flowList.innerHTML = '<div class="gf-muted">Belum ada adegan pada tampilan ini. Gunakan kotak di atas atau tombol <strong>📥 Masukkan Cerita Baru</strong> untuk mengisi adegan.</div>';
            if (el.loadMoreWrap) el.loadMoreWrap.hidden = true;
            return;
        }

        const visible = indexed.slice(0, state.showLimit);
        const modeNames = { text: '📝 Teks saja', frames: '🎞️ Frame awal', ingredients: '🖼️ Referensi gambar' };

        el.flowList.innerHTML = visible.map(({ sc, idx }) => {
            const globalIdx = offset + idx;
            const t0 = formatTime(globalIdx * dur);
            const t1 = formatTime((globalIdx + 1) * dur);
            const prompt = buildPromptForBeat(sc, globalIdx + 1);
            return (
                '<article class="gf-flow-card' + (sc.done ? ' done' : '') + '" data-idx="' + idx + '">'
                + '<div class="gf-flow-top">'
                + '<div class="gf-flow-meta">'
                + '<span>Adegan #' + (globalIdx + 1) + '</span>'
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

        if (el.loadMoreWrap && el.btnShowMoreClips) {
            const rem = indexed.length - visible.length;
            el.loadMoreWrap.hidden = rem <= 0;
            if (rem > 0) {
                el.btnShowMoreClips.textContent = 'Tampilkan ' + Math.min(PAGE_STEP, rem) + ' Klip Lagi (sisa ' + rem + ')';
            }
        }

        el.flowList.querySelectorAll('.gf-flow-card').forEach((card) => {
            const idx = Number(card.getAttribute('data-idx'));
            const sc = scenes[idx];
            if (!sc) return;

            card.querySelector('.sd-f-done')?.addEventListener('change', (ev) => {
                sc.done = ev.target.checked;
                saveDraftLocal();
                renderFlowList();
            });
            card.querySelector('.sd-f-copy')?.addEventListener('click', (ev) => {
                copyText(buildPromptForBeat(sc, offset + idx + 1), ev.currentTarget);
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
        renderChapterBar();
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
            const totalClips = getTotalProjectClips();
            const payload = { ...state.project, genre: state.project.style };
            const fd = new FormData();
            fd.append('action', 'save');
            fd.append('csrf_token', csrfToken);
            fd.append('id', String(state.dbId || 0));
            fd.append('estimasi_detik', String(totalClips * (state.project.duration || 8)));
            fd.append('data_json', JSON.stringify(payload));
            const resp = await fetch('/absensi_sd/modules/studio_drama/api.php', { method: 'POST', body: fd });
            const json = await resp.json();
            if (!resp.ok || !json || !json.ok) throw new Error((json && json.error) || 'Gagal menyimpan');
            state.dbId = Number(json.id) || state.dbId;
            saveDraftLocal();
            await refreshServerProjects();
            if (el.btnDeleteProject) el.btnDeleteProject.hidden = !(state.dbId > 0);
            toast('Proyek film (' + totalClips + ' klip) tersimpan di server!', 'success');
        } catch (err) {
            toast((err && err.message) || 'Tersimpan lokal di browser.', 'error');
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

    el.btnToggleStoryImport?.addEventListener('click', () => {
        if (!el.bulkStoryBody) return;
        const hidden = !el.bulkStoryBody.hidden;
        el.bulkStoryBody.hidden = hidden;
        el.btnToggleStoryImport.setAttribute('aria-expanded', hidden ? 'false' : 'true');
        if (!hidden) el.bulkStoryInput?.focus();
    });

    el.btnNewFilm?.addEventListener('click', () => {
        if (getTotalProjectClips() > 0 && !confirm('Mulai proyek film baru yang kosong? (Klik Simpan dulu bila proyek sekarang ingin disimpan ke server).')) {
            return;
        }
        loadStarterObject(GF.STARTERS[GF.STARTERS.length - 1]);
        if (el.bulkStoryBody) el.bulkStoryBody.hidden = false;
        if (el.setupBody) el.setupBody.hidden = false;
        toast('Film baru siap! Atur tokoh lalu tempel cerita hasil diskusi AI.', 'success');
    });

    el.btnCopyAiGuide?.addEventListener('click', () => {
        const mins = el.guideMinutes ? Number(el.guideMinutes.value) : 5;
        const txt = GF.buildPlainChatAiGuide(state.project.title, state.project.characters, mins);
        copyText(txt, el.btnCopyAiGuide);
    });

    function importBulkStory(asNewChapter) {
        const raw = (el.bulkStoryInput ? el.bulkStoryInput.value : '').trim();
        if (!raw) {
            toast('Tempelkan dulu teks cerita dari chat AI atau ketik beberapa kalimat adegan.', 'error');
            el.bulkStoryInput?.focus();
            return;
        }
        const chaps = state.project.chapters;
        const isFirstChap = asNewChapter ? false : (chaps.indexOf(getActiveChapter()) === 0);
        const newClips = GF.parseFreeStoryToClips(raw, state.project.characters, { isFirstChapter: isFirstChap });
        if (!newClips.length) {
            toast('Cerita belum bisa dipecah, tambahkan kalimat yang jelas.', 'error');
            return;
        }

        if (asNewChapter) {
            const newChap = {
                id: GF.uid('bab'),
                name: 'Bab ' + (chaps.length + 1),
                scenes: newClips
            };
            chaps.push(newChap);
            state.activeChapterId = newChap.id;
            toast('Dibuat ' + newChap.name + ' berisi ' + newClips.length + ' klip!', 'success');
        } else {
            const chap = getActiveChapter();
            if (!chap) return;
            if (chap.scenes.length > 0) {
                if (!confirm('Bab "' + chap.name + '" sudah berisi ' + chap.scenes.length + ' adegan. Ganti isinya dengan cerita baru ini?')) {
                    return;
                }
            }
            chap.scenes = newClips;
            toast(newClips.length + ' klip dimasukkan ke ' + chap.name + '!', 'success');
        }

        state.editingClipIndex = -1;
        state.showLimit = PAGE_STEP;
        if (el.bulkStoryInput) el.bulkStoryInput.value = '';
        if (el.bulkStoryBody) el.bulkStoryBody.hidden = true;
        refreshAll();
        el.flowList?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    el.btnApplyStoryCurrent?.addEventListener('click', () => importBulkStory(false));
    el.btnApplyStoryNewChap?.addEventListener('click', () => importBulkStory(true));
    el.btnClearBulkStory?.addEventListener('click', () => { if (el.bulkStoryInput) el.bulkStoryInput.value = ''; });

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
        renderChapterBar();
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
        const chap = getActiveChapter();
        if (!chap) return;
        const entry = {
            id: state.editingClipIndex >= 0 ? chap.scenes[state.editingClipIndex].id : GF.uid('clip'),
            mode: state.draft.mode,
            camera: state.draft.camera,
            mood: state.draft.mood,
            charIds: (state.draft.charIds || []).slice(),
            action: state.draft.action,
            dialogue: state.draft.dialogue,
            done: state.editingClipIndex >= 0 ? Boolean(chap.scenes[state.editingClipIndex].done) : false
        };
        if (state.editingClipIndex >= 0) {
            chap.scenes[state.editingClipIndex] = entry;
            state.editingClipIndex = -1;
            toast('Perubahan adegan disimpan!', 'success');
        } else {
            chap.scenes.push(entry);
            toast('Disimpan ke ' + chap.name + ' (Total ' + chap.scenes.length + ' klip)!', 'success');
        }
        renderChapterBar();
        syncComposerFromState();
        renderFlowList();
        saveDraftLocal();
    });

    el.btnContinueScene?.addEventListener('click', () => {
        const chap = getActiveChapter();
        if (!chap) return;
        state.editingClipIndex = -1;
        const last = chap.scenes[chap.scenes.length - 1];
        state.draft = {
            mode: 'frames',
            camera: chap.scenes.length % 2 === 1 ? 'closeup' : 'ots',
            mood: last ? last.mood : 'natural',
            charIds: last && last.charIds && last.charIds.length ? last.charIds.slice() : [state.project.characters[0].id],
            action: '',
            dialogue: ''
        };
        syncComposerFromState();
        el.actionInput?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        el.actionInput?.focus();
    });

    // Kelola Bab
    el.btnAddChapter?.addEventListener('click', () => {
        const chaps = state.project.chapters;
        const name = prompt('Nama Bab baru:', 'Bab ' + (chaps.length + 1));
        if (name === null) return;
        const newChap = { id: GF.uid('bab'), name: name.trim() || ('Bab ' + (chaps.length + 1)), scenes: [] };
        chaps.push(newChap);
        state.activeChapterId = newChap.id;
        state.editingClipIndex = -1;
        state.showLimit = PAGE_STEP;
        refreshAll();
    });

    el.btnRenameChapter?.addEventListener('click', () => {
        const chap = getActiveChapter();
        if (!chap) return;
        const name = prompt('Ubah nama Bab:', chap.name);
        if (name && name.trim()) {
            chap.name = name.trim();
            refreshAll();
        }
    });

    el.btnDeleteChapter?.addEventListener('click', () => {
        const chaps = state.project.chapters;
        const chap = getActiveChapter();
        if (!chap || chaps.length <= 1) return;
        if (!confirm('Hapus "' + chap.name + '" beserta isinya?')) return;
        const idx = chaps.indexOf(chap);
        chaps.splice(idx, 1);
        state.activeChapterId = chaps[Math.max(0, idx - 1)].id;
        state.editingClipIndex = -1;
        refreshAll();
    });

    el.filterGroup?.addEventListener('click', (ev) => {
        const btn = ev.target.closest('[data-filter]');
        if (!btn) return;
        state.filterMode = btn.getAttribute('data-filter') || 'all';
        state.showLimit = PAGE_STEP;
        renderFlowList();
    });

    el.btnShowMoreClips?.addEventListener('click', () => {
        state.showLimit += PAGE_STEP;
        renderFlowList();
    });

    el.btnCopyAll?.addEventListener('click', () => {
        const chap = getActiveChapter();
        const scenes = (chap && chap.scenes) || [];
        if (!scenes.length) return;
        const dur = Number(state.project.duration) || 8;
        const offset = getGlobalOffsetBeforeChapter(chap.id);
        const txt = scenes.map((sc, i) => (
            '=== ADEGAN #' + (offset + i + 1) + ' (' + formatTime((offset + i) * dur) + ' - ' + formatTime((offset + i + 1) * dur) + ') ===\n'
            + buildPromptForBeat(sc, offset + i + 1)
        )).join('\n\n');
        copyText(txt, el.btnCopyAll);
    });

    el.btnDownloadTxt?.addEventListener('click', () => {
        const chaps = state.project.chapters || [];
        if (!getTotalProjectClips()) return;
        const dur = Number(state.project.duration) || 8;
        let globalIdx = 0;
        const blocks = [state.project.title || 'Proyek Film Panjang', ''];
        chaps.forEach((chap) => {
            blocks.push('==============================');
            blocks.push(chap.name.toUpperCase());
            blocks.push('==============================');
            (chap.scenes || []).forEach((sc) => {
                globalIdx++;
                const t0 = formatTime((globalIdx - 1) * dur);
                const t1 = formatTime(globalIdx * dur);
                blocks.push('--- Adegan #' + globalIdx + ' (' + t0 + ' - ' + t1 + ') ---');
                blocks.push(buildPromptForBeat(sc, globalIdx));
                blocks.push('');
            });
        });
        const blob = new Blob([blocks.join('\n')], { type: 'text/plain;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'Naskah_Prompt_Film.txt';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });

    el.btnExportBackup?.addEventListener('click', () => {
        const blob = new Blob([JSON.stringify(state.project, null, 2)], { type: 'application/json;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        const safe = String(state.project.title || 'Proyek_Film').replace(/[^a-zA-Z0-9_\-\s]/g, '').trim().replace(/\s+/g, '_') || 'Proyek_Film';
        a.href = url;
        a.download = safe + '.drama';
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        toast('File cadangan film diunduh.', 'success');
    });

    el.btnImportBackup?.addEventListener('click', () => el.inputBackup?.click());
    el.inputBackup?.addEventListener('change', async (ev) => {
        const f = ev.target.files && ev.target.files[0];
        ev.target.value = '';
        if (!f) return;
        try {
            const parsed = JSON.parse(await f.text());
            state.dbId = 0;
            state.editingClipIndex = -1;
            if (el.projectSelect) el.projectSelect.value = '';
            state.project = normalizeProject(parsed);
            state.activeChapterId = state.project.chapters[0].id;
            refreshAll();
            toast('File film berhasil dibuka!', 'success');
        } catch (e) {
            toast('File cadangan film tidak valid.', 'error');
        }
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
            state.showLimit = PAGE_STEP;
            state.project = normalizeProject(json.project);
            state.activeChapterId = state.project.chapters[0].id;
            const first = state.project.chapters[0] && state.project.chapters[0].scenes[0];
            if (first) {
                state.draft = {
                    mode: first.mode, camera: first.camera, mood: first.mood,
                    charIds: first.charIds.slice(), action: first.action, dialogue: first.dialogue
                };
            }
            refreshAll();
            toast('Proyek film dimuat!', 'success');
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
                state.activeChapterId = parsed.activeChapterId || (state.project.chapters[0] && state.project.chapters[0].id);
                if (parsed.draft) state.draft = { ...state.draft, ...parsed.draft };
                restored = true;
            }
        }
    } catch (e) {}

    if (!restored) {
        loadStarterObject(GF.STARTERS[0]);
    } else {
        refreshAll();
    }
    refreshServerProjects();
})();
