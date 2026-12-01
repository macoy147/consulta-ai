(() => {
    'use strict';
    const panel = document.getElementById('priority-ai-review');
    if (!panel) return;
    const el = id => document.getElementById(`priority-ai-${id}`);
    const labels = ['Low', 'Moderate', 'High'];
    let current = null;
    let busy = false;
    let invalidated = false;
    const text = (id, value) => { el(id).textContent = value; };
    const describe = value => value === undefined || value === null ? 'Not recorded' : typeof value === 'object' ? JSON.stringify(value, null, 2) : String(value);
    const stateNames = { not_analyzed: 'Not analyzed', disabled: 'Unavailable', ok: 'Available', failed: 'Failed', unavailable: 'Unavailable', stale: 'Stale evidence' };

    function controls() {
        const canReview = !!current?.can_review && !current.faculty_decision && !invalidated;
        el('analyze').hidden = !current?.can_analyze || invalidated;
        el('analyze').disabled = busy;
        el('form').hidden = !canReview;
        for (const field of el('form').elements) field.disabled = busy;
        el('notes').required = el('action').value !== 'accepted';
        const hasAi = current?.suggestion?.status === 'ok';
        for (const option of el('action').options) {
            option.disabled = !!option.value && option.value !== 'manual' && !hasAi;
        }
        el('manual-link').hidden = !current || !!current.suggestion || !!current.faculty_decision || !!current.review_block_reason;
        panel.setAttribute('aria-busy', String(busy));
    }

    function render(data) {
        if (!data || !Number.isInteger(data.revision) || typeof data.can_review !== 'boolean' || typeof data.can_analyze !== 'boolean') throw new Error('Unreadable response');
        current = data;
        const payload = data.suggestion;
        const decision = data.faculty_decision;
        text('state', decision ? 'Already reviewed' : (stateNames[data.status] || 'Unavailable'));
        text('status', data.review_block_reason || (data.status === 'stale' ? 'The concern changed. Refresh the analysis before reviewing.' : payload?.status === 'ok' ? 'Suggestion available. Human confirmation is required.' : 'No academic-priority result is available. Use an authorized manual assessment or try analysis when available.'));
        text('validation', decision ? (data.status === 'stale' ? 'Historical priority decision. It does not validate the changed concern; priority amendment is unavailable here.' : 'Priority decision recorded. Category and intake recipient have a separate validation status below.') : 'Pending human priority review. Analysis does not approve category, priority, routing or a formal case action.');
        el('result').hidden = !payload;
        el('evidence').replaceChildren();
        el('provenance').replaceChildren();
        if (payload) {
            text('suggestion', labels.includes(payload.priority) ? payload.priority : 'No result');
            text('urgent', typeof payload.possible_urgent === 'boolean' ? (payload.possible_urgent ? 'Yes' : 'No') : 'No result');
            const warnings = [];
            if (data.status === 'stale') warnings.push('Evidence belongs to an earlier concern and cannot be approved.');
            for (const issue of payload.evidence_issues || []) warnings.push(`${describe(issue.field)}: ${describe(issue.issue)}`);
            const resolved = payload.resolved || {};
            if (resolved.raw_contradiction) warnings.push('Raw routine/current-impact signals conflict. Inspect resolver diagnostics.');
            if (resolved.consistency_failures?.length) warnings.push(`Raw consistency warnings: ${describe(resolved.consistency_failures)}`);
            text('warnings', warnings.length ? `Evidence requires attention. ${warnings.join(' ')} Original excerpts are preserved; they are not verified facts.` : '');
            el('warnings').hidden = !warnings.length;
            for (const [signal, raw] of Object.entries(payload.raw_evidence || {})) {
                const row = document.createElement('tr');
                for (const value of [signal.replaceAll('_', ' '), describe(raw.value), raw.evidence, describe(payload.effective_flags?.[signal])]) {
                    const cell = document.createElement('td');
                    cell.textContent = value;
                    cell.style.whiteSpace = 'pre-wrap';
                    row.append(cell);
                }
                el('evidence').append(row);
            }
            for (const key of ['model', 'model_digest', 'classifier_version', 'rubric_version', 'prompt_sha256', 'input_sha256', 'timestamp', 'duration_seconds']) {
                const name = document.createElement('dt');
                name.textContent = key.replaceAll('_', ' ');
                const value = document.createElement('dd');
                value.textContent = describe(payload[key]);
                value.style.overflowWrap = 'anywhere';
                el('provenance').append(name, value);
            }
            text('diagnostics', JSON.stringify({ evidence_issues: payload.evidence_issues || [], resolved: payload.resolved || {}, error_code: payload.error?.code || null }, null, 2));
        }
        el('decision').hidden = !decision;
        if (decision) text('decision', `Recorded decision: ${describe(decision.decision)}. Academic priority: ${describe(decision.priority)}. Possible Urgent: ${decision.possible_urgent ? 'Yes' : 'No'}. Reviewer: ${data.reviewer_name || 'Reviewer unavailable'} (ID ${describe(decision.reviewed_by)}). Reviewed at: ${describe(decision.reviewed_at)}. Reason: ${decision.review_notes || 'Acceptance; no additional reason recorded.'} Priority amendment is unavailable here.`);
        el('action').value = '';
        el('priority').value = '';
        el('possible').value = '';
        controls();
    }

    async function request(url, body) {
        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(), body === undefined ? 30000 : 620000);
        try {
            const response = await fetch(url, {
                method: body === undefined ? 'GET' : 'POST', credentials: 'same-origin', cache: 'no-store', signal: controller.signal,
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '', 'X-Requested-With': 'XMLHttpRequest' },
                ...(body === undefined ? {} : { body: JSON.stringify(body) }),
            });
            if (!response.ok) {
                const messages = { 401: 'Sign in again.', 403: 'This record is no longer authorized for your review.', 404: 'This record is unavailable.', 409: 'The record changed or was already reviewed. Reload before continuing.', 419: 'Your session expired. Reload this page.', 422: 'Check the decision, selected values and required reason.', 429: 'Analysis is busy. Reload and try again shortly.', 503: 'The analysis service is unavailable. Reload to check stored evidence and authorized manual review.' };
                const error = new Error(messages[response.status] || 'The request could not be completed. Reload the current record.');
                error.conflict = response.status !== 422;
                throw error;
            }
            return await response.json();
        } finally { window.clearTimeout(timer); }
    }

    function failure(error) {
        if (error.conflict !== false) invalidated = true;
        text('state', error.conflict === false ? 'Review not recorded' : 'Unavailable');
        text('status', error.conflict === undefined ? 'Connection or response failed. Reload to check the current record before another action.' : error.message);
    }

    el('refresh').addEventListener('click', () => window.location.reload());
    el('action').addEventListener('change', () => {
        if (el('action').value === 'accepted' && current?.suggestion?.status === 'ok') {
            el('priority').value = current.suggestion.priority;
            el('possible').value = current.suggestion.possible_urgent ? 'yes' : 'no';
        }
        controls();
    });
    el('analyze').addEventListener('click', async () => {
        if (busy || !current?.can_analyze || invalidated) return;
        busy = true; controls(); text('state', 'Pending'); text('status', 'Analyzing the stored concern. No decision has been approved.');
        try {
            await request(panel.dataset.analyzeUrl, {});
            // Initial-review forms bind the assessment fingerprint; analysis changes that token.
            window.location.reload();
        } catch (error) { failure(error); busy = false; controls(); }
    });
    el('form').addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || !current?.can_review || invalidated || !el('form').reportValidity()) return;
        busy = true; controls(); text('status', 'Recording the authorized priority decision.');
        try {
            await request(panel.dataset.reviewUrl, {
                revision: current.revision, input_sha256: current.suggestion.input_sha256,
                decision: el('action').value, priority: el('priority').value,
                possible_urgent: el('possible').value === 'yes', review_notes: el('notes').value || null,
            });
            window.location.reload();
        } catch (error) { failure(error); busy = false; controls(); }
    });
    busy = true; controls();
    request(panel.dataset.showUrl).then(render).catch(failure).finally(() => { busy = false; controls(); });
})();
