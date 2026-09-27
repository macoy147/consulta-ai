(() => {
    'use strict';
    const root = document.getElementById('session-transcription');
    const notes = document.getElementById('note-content');
    if (!root || !notes) return;
    const find = name => document.getElementById(`transcription-${name}`);
    const appointment = find('appointment'), file = find('audio'), permission = find('permission');
    const generate = find('generate'), cancel = find('cancel'), status = find('status');
    const preview = find('preview'), text = find('text'), reviewed = find('reviewed');
    const use = find('use'), undo = find('undo');
    const available = !generate.disabled;
    let sequence = 0, controller = null, draft = null, restore = null;
    const length = value => [...value].length;
    const say = value => { status.textContent = value; };
    const stop = () => {
        sequence += 1; controller?.abort(); controller = null;
        generate.disabled = !available; cancel.hidden = true; root.removeAttribute('aria-busy');
    };
    const clear = () => {
        draft = null; text.value = ''; reviewed.checked = false; use.disabled = true; preview.hidden = true;
    };
    const source = () => ({id: Number(appointment.value), revision: Number(appointment.selectedOptions[0]?.dataset.revision)});
    const validSource = value => Number.isSafeInteger(value.id) && value.id > 0 && Number.isSafeInteger(value.revision) && value.revision > 0;
    const changed = () => {
        const pending = !!controller || !!draft;
        stop(); clear();
        if (pending) say('Recording or meeting changed. Transcribe again when ready.');
    };
    file.addEventListener('change', changed);
    appointment.addEventListener('change', changed);
    permission.addEventListener('change', changed);
    generate.addEventListener('click', async () => {
        if (!available) return;
        const audio = file.files?.[0], selected = source();
        if (!validSource(selected)) { say('Choose an available completed meeting.'); appointment.focus(); return; }
        if (!audio || !/\.wav$/i.test(audio.name) || audio.size < 44 || audio.size > 8 * 1024 * 1024) {
            say('Choose a WAV recording up to 8 MB.'); file.focus(); return;
        }
        if (!permission.checked) { say('Confirm permission from everyone recorded.'); permission.focus(); return; }
        stop(); clear(); const current = sequence;
        controller = new AbortController(); generate.disabled = true; cancel.hidden = false;
        root.setAttribute('aria-busy', 'true'); say('Transcribing recording…');
        const data = new FormData(); data.append('audio', audio, 'recording.wav');
        data.append('appointment_id', String(selected.id)); data.append('appointment_revision', String(selected.revision));
        data.append('recording_permission', '1');
        try {
            const response = await fetch(root.dataset.url, {method: 'POST', credentials: 'same-origin', signal: controller.signal,
                headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': notes.form.querySelector('input[name="_token"]').value}, body: data});
            const result = await response.json().catch(() => null);
            if (current !== sequence) return;
            if (!response.ok) throw new Error([403,409,422,429,503,504].includes(response.status) && typeof result?.message === 'string'
                ? result.message : 'The recording could not be transcribed. Documentation is unchanged.');
            if (result?.engine !== 'whisper' || result.language !== 'en' || result.review_required !== true
                || result.appointment_id !== selected.id || result.appointment_revision !== selected.revision
                || typeof result.text !== 'string' || !result.text.trim() || length(result.text) > 5000) {
                throw new Error('The transcript could not be verified. Documentation is unchanged.');
            }
            draft = selected; text.value = result.text; preview.hidden = false;
            say('Transcript ready for review. Documentation is unchanged.'); text.focus();
        } catch (error) {
            if (current === sequence && error.name !== 'AbortError') say(error.message);
        } finally {
            if (current === sequence) {
                controller = null; generate.disabled = !available; cancel.hidden = true; root.removeAttribute('aria-busy');
            }
        }
    });
    cancel.addEventListener('click', () => {
        stop(); clear(); file.value = ''; say('Transcription cancelled. Documentation is unchanged.');
    });
    text.addEventListener('input', () => { reviewed.checked = false; use.disabled = true; });
    reviewed.addEventListener('change', () => { use.disabled = !draft || !reviewed.checked || !text.value.trim() || length(text.value) > 5000; });
    notes.addEventListener('input', () => { restore = null; undo.hidden = true; });
    use.addEventListener('click', () => {
        if (!draft || !reviewed.checked || !permission.checked || !text.value.trim() || length(text.value) > 5000) return;
        const selected = source();
        if (selected.id !== draft.id || selected.revision !== draft.revision) { changed(); return; }
        const original = notes.value;
        const appended = (original.trim() ? original.replace(/\s+$/, '') + '\n\n' : '') + text.value.trim();
        if (length(appended) > 5000) { say('Combined documentation exceeds 5,000 characters. Shorten the reviewed text before appending.'); return; }
        notes.value = appended; notes.dispatchEvent(new Event('input', {bubbles: true}));
        restore = {original, applied: appended}; undo.hidden = false; clear();
        say('Reviewed transcript appended. Save documentation when ready.'); notes.focus();
    });
    undo.addEventListener('click', () => {
        if (!restore || notes.value !== restore.applied) { restore = null; undo.hidden = true; return; }
        notes.value = restore.original; notes.dispatchEvent(new Event('input', {bubbles: true}));
        restore = null; undo.hidden = true; say('Previous documentation restored.'); notes.focus();
    });
    notes.form.addEventListener('submit', stop);
    window.addEventListener('pagehide', () => { stop(); clear(); file.value = ''; restore = null; });
})();
