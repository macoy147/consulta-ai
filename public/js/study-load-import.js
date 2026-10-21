(() => {
    'use strict';
    const root = document.getElementById('study-load-ocr');
    if (root?.dataset.importMode !== 'true') return;
    const el = name => document.getElementById(`ocr-import-${name}`);
    let preview = null;
    let committing = false;
    let expiryTimer = null;
    let serverReview = false;
    let pendingCancel = Promise.resolve();
    const text = (tag, value, className = '') => {
        const node = document.createElement(tag); node.textContent = value; node.className = className; return node;
    };
    function issue(message) {
        el('issues').textContent = message; el('issues').hidden = !message;
    }
    function invalidate() {
        clearTimeout(expiryTimer); preview = null; el('preview').hidden = true; el('form').hidden = true;
        el('verified').checked = false;
        el('program-name').value = ''; el('source').value = '';
        el('rows').querySelectorAll('[data-ocr-restore-id]').forEach(input => { input.checked = false; });
    }
    async function post(url, body) {
        const response = await fetch(url, {
            method: 'POST', credentials: 'same-origin', headers: {
                'Content-Type': 'application/json', Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            }, body: JSON.stringify(body), signal: AbortSignal.timeout(30000),
        });
        const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
        if (!response.ok || response.redirected || !result) {
            const error = new Error(result?.errors ? Object.values(result.errors).flat().join(' ') : result?.message
                || (response.status === 403 ? 'Your account cannot verify enrollment.' : 'The request could not be completed. Refresh and review the document again.'));
            error.status = response.status; throw error;
        }
        return result;
    }
    root.addEventListener('ocr:import-changed', () => {
        invalidate();
        if (serverReview) {
            serverReview = false;
            pendingCancel = pendingCancel.catch(() => {}).then(() => post(root.dataset.cancelUrl, {}));
            pendingCancel.catch(() => {});
        }
    });
    root.addEventListener('ocr:import-barrier', event => {
        event.detail.promise = pendingCancel.catch(() => post(root.dataset.cancelUrl, {}));
    });
    root.addEventListener('ocr:reader-busy', event => {
        el('form').querySelectorAll('input,button').forEach(node => { node.disabled = Boolean(event.detail); });
        el('rows').querySelectorAll('input').forEach(node => { node.disabled = Boolean(event.detail); });
        el('cancel').disabled = Boolean(event.detail);
    });
    root.addEventListener('ocr:import-preview', event => {
        invalidate();
        const data = event.detail;
        serverReview = Boolean(data.ready && data.preview_token);
        el('preview').hidden = false;
        el('state').textContent = data.ready ? 'Ready for verification' : 'Review required';
        issue((data.issues || []).join(' '));
        el('rows').replaceChildren();
        for (const row of data.rows || []) {
            const tr = document.createElement('tr'); tr.dataset.ocrImportRow = ''; tr.dataset.edpCode = row.extracted.edp_code;
            tr.append(text('td', `${row.extracted.edp_code} · ${row.extracted.subject_code}`));
            tr.append(text('td', row.instructor?.name || 'Unresolved'));
            const meetings = document.createElement('td');
            for (const block of row.meetings || []) meetings.append(text('div', `${block.day_of_week} ${block.start_time.slice(0,5)}–${block.end_time.slice(0,5)} · ${block.room_or_link || 'No room'}`));
            tr.append(meetings);
            const change = text('td', ({add:'Add class',already_enrolled:'Already enrolled',restore:'Restore dropped class'})[row.change] || 'Unresolved');
            if (data.ready && row.change === 'restore') {
                const label = document.createElement('label'); label.className = 'form-check d-block mt-2';
                const box = document.createElement('input'); box.type = 'checkbox'; box.required = true;
                box.dataset.ocrRestoreId = String(row.offering_id); box.className = 'form-check-input';
                // The checkbox is in the match table, outside the verification form.
                box.setAttribute('form','ocr-import-form');
                label.append(box, text('span','Confirm restoration','form-check-label')); change.append(label);
            }
            tr.append(change, text('td', row.issues.length ? row.issues.join(' ') : 'Matched'));
            el('rows').append(tr);
        }
        const preserved = data.preserved_omission_ids?.length || 0;
        el('preserved').textContent = `${preserved} existing enrolled class${preserved === 1 ? '' : 'es'} omitted from this page will remain enrolled.`;
        el('preserved').hidden = !preserved;
        if (data.ready && data.preview_token) {
            preview = data; el('form').hidden = false;
            el('expiry').textContent = `Review expires at ${new Date(data.expires_at).toLocaleTimeString()}.`;
            expiryTimer = setTimeout(() => {
                preview = null; el('form').hidden = true; el('state').textContent = 'Review expired';
                issue('Review matches again before saving.');
            }, Math.max(0, new Date(data.expires_at).getTime() - Date.now()));
        }
        el('preview').scrollIntoView({ behavior:'smooth', block:'start' });
    });
    el('cancel').addEventListener('click', async () => {
        if (committing) return;
        committing = true; root.dispatchEvent(new CustomEvent('ocr:import-busy',{detail:true}));
        try {
            await pendingCancel.catch(() => {});
            await post(root.dataset.cancelUrl, {});
            serverReview = false; invalidate();
        }
        catch (error) { issue(error.message); }
        finally { committing = false; root.dispatchEvent(new CustomEvent('ocr:import-busy',{detail:false})); }
    });
    el('form').addEventListener('submit', async event => {
        event.preventDefault();
        if (committing || !preview || !el('form').reportValidity()) return;
        committing = true;
        const body = { preview_token:preview.preview_token, program_name:el('program-name').value.trim(),
            source_reference:el('source').value.trim(), verified:el('verified').checked,
            restore_dropped_offering_ids:[...el('rows').querySelectorAll('[data-ocr-restore-id]:checked')].map(box => Number(box.dataset.ocrRestoreId)),
        };
        root.dispatchEvent(new CustomEvent('ocr:import-busy',{detail:true}));
        el('form').querySelectorAll('input,button').forEach(node => { node.disabled = true; });
        el('cancel').disabled = true;
        try {
            const result = await post(root.dataset.commitUrl, body);
            root.dispatchEvent(new CustomEvent('ocr:import-saved'));
            window.location.assign(result.redirect_url);
        } catch (error) {
            issue(error.name === 'TimeoutError' ? 'The save result is not confirmed. Check Enrollments before trying again.' : error.message);
            if (error.status === 409 || error.status === 403) { preview = null; el('form').hidden = true; el('state').textContent = 'Review required'; }
        } finally {
            committing = false; root.dispatchEvent(new CustomEvent('ocr:import-busy',{detail:false}));
            el('form').querySelectorAll('input,button').forEach(node => { node.disabled = false; });
            el('cancel').disabled = false;
        }
    });
})();
