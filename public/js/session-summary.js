(() => {
    'use strict';
    const root = document.getElementById('session-summary');
    const notes = document.getElementById('note-content');
    if (!root || !notes) return;
    const find = id => document.getElementById(`summary-${id}`);
    const generate = find('generate'), cancel = find('cancel'), status = find('status');
    const preview = find('preview'), sections = find('sections'), reviewed = find('reviewed');
    const use = find('use'), undo = find('undo');
    const available = !generate.disabled;
    const labels = {concern: 'Concern', discussion: 'Discussion', actions: 'Actions discussed', follow_up: 'Follow-up notes'};
    let requestNumber = 0, controller = null, snapshot = '', draft = null, restore = null;
    const say = message => { status.textContent = message; };
    const clear = () => {
        draft = null; preview.hidden = true; reviewed.checked = false; use.disabled = true;
        sections.replaceChildren();
    };
    const stop = () => {
        requestNumber += 1; controller?.abort(); controller = null;
        cancel.hidden = true; generate.disabled = !available; root.removeAttribute('aria-busy');
    };
    const valid = result => {
        if (!result || result.review_required !== true || typeof result.content !== 'string'
            || result.content.length === 0 || [...result.content].length > 5000 || !result.sections) return false;
        const parts = [];
        for (const [key, label] of Object.entries(labels)) {
            const values = result.sections[key];
            if (!Array.isArray(values) || values.some(value => typeof value !== 'string' || !value.trim() || !snapshot.includes(value))) return false;
            if (values.length) parts.push(`${label}\n${values.join('\n')}`);
        }
        return parts.join('\n\n') === result.content;
    };
    generate.addEventListener('click', async () => {
        if (!available) return;
        if ([...notes.value.trim()].length < 5 || [...notes.value].length > 5000) {
            say('Enter between 5 and 5,000 characters of notes.'); notes.focus(); return;
        }
        stop(); clear(); restore = null; undo.hidden = true;
        snapshot = notes.value; const thisRequest = requestNumber;
        controller = new AbortController(); generate.disabled = true; cancel.hidden = false;
        root.setAttribute('aria-busy', 'true'); say('Organizing notes…');
        try {
            const response = await fetch(root.dataset.url, {
                method: 'POST', credentials: 'same-origin', signal: controller.signal,
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json',
                    'X-CSRF-TOKEN': root.closest('form').querySelector('input[name="_token"]').value},
                body: JSON.stringify({notes: snapshot})
            });
            const result = await response.json().catch(() => null);
            if (thisRequest !== requestNumber || notes.value !== snapshot) return;
            if (!response.ok) throw new Error([403, 409, 422, 429, 503, 504].includes(response.status) && typeof result?.message === 'string'
                ? result.message : 'Note organization failed. Your notes are unchanged.');
            if (!valid(result)) throw new Error('The draft could not be verified. Continue with your original notes.');
            draft = result;
            for (const [key, label] of Object.entries(labels)) {
                const block = document.createElement('div'); block.className = 'mb-3';
                const heading = document.createElement('strong'); heading.textContent = label; block.append(heading);
                if (result.sections[key].length) {
                    for (const text of result.sections[key]) {
                        const paragraph = document.createElement('p'); paragraph.className = 'mb-1';
                        paragraph.style.whiteSpace = 'pre-wrap'; paragraph.textContent = text; block.append(paragraph);
                    }
                } else {
                    const empty = document.createElement('p'); empty.className = 'small text-muted mb-1';
                    empty.textContent = 'No passage selected'; block.append(empty);
                }
                sections.append(block);
            }
            preview.hidden = false; say('Compare the draft with the original notes before using it.');
        } catch (error) {
            if (thisRequest === requestNumber && error.name !== 'AbortError') say(error.message);
        } finally {
            if (thisRequest === requestNumber) {
                controller = null; generate.disabled = !available; cancel.hidden = true; root.removeAttribute('aria-busy');
            }
        }
    });
    cancel.addEventListener('click', () => { stop(); clear(); say('Draft cancelled. Your notes are unchanged.'); });
    notes.addEventListener('input', () => {
        const hadDraft = controller || draft;
        stop(); clear(); restore = null; undo.hidden = true;
        if (hadDraft) say('Notes changed. Create a new draft when ready.');
    });
    reviewed.addEventListener('change', () => { use.disabled = !reviewed.checked || !draft || notes.value !== snapshot; });
    use.addEventListener('click', () => {
        if (!draft || !reviewed.checked || notes.value !== snapshot) return;
        restore = {original: snapshot, applied: draft.content}; notes.value = draft.content;
        clear(); undo.hidden = false; say('Draft added to documentation. Review it before saving.'); notes.focus();
    });
    undo.addEventListener('click', () => {
        if (!restore || notes.value !== restore.applied) { undo.hidden = true; return; }
        notes.value = restore.original; restore = null; undo.hidden = true;
        say('Original notes restored.'); notes.focus();
    });
    notes.form.addEventListener('submit', () => { stop(); });
    window.addEventListener('pagehide', stop);
})();
