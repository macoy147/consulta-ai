(() => {
    'use strict';

    const panel = document.getElementById('concern-ai-review');
    const form = document.getElementById('concern-review-form');
    if (!panel || !form) return;

    const find = suffix => document.getElementById(`concern-ai-${suffix}`);
    const analyze = find('analyze');
    const cancel = find('cancel');
    const status = find('status');
    const result = find('result');
    const use = find('use');
    const warning = find('warning');
    const fields = {
        category: form.elements.namedItem('concern_category_id'),
        priority: document.getElementById('concern-review-priority'),
        notes: form.elements.namedItem('review_notes'),
    };
    const initial = Object.fromEntries(Object.entries(fields).map(([name, field]) => [name, field.value]));
    const edited = () => Object.entries(fields).some(([name, field]) => field.value !== initial[name]);
    let generation = 0;
    let controller = null;
    let suggestion = null;
    let busy = false;
    let applied = false;
    const priorities = { Low: 'Low', Normal: 'Moderate', High: 'High', Urgent: 'Urgent' };
    const semanticLabels = ['academic', 'attendance', 'behavioral', 'advising', 'performance', 'welfare', 'referral', 'other'];
    const semanticRoutes = {
        academic: 'subject_consultation',
        attendance: 'subject_consultation',
        performance: 'subject_consultation',
        advising: 'academic_advising',
        other: 'general_consultation',
    };
    const mappingMessages = {
        subject_required: 'No current verified subject is linked. Choose the review category manually.',
        manual_category: 'Choose the review category manually.',
        referral_required: 'A staff referral decision is required.',
        category_unavailable: 'The suggested review category is unavailable. Choose another category.',
    };

    function updateUse() {
        const unavailable = !suggestion || !suggestion.usable_category || suggestion.category.uncertain || suggestion.truncated;
        use.disabled = busy || unavailable || edited() || applied;
        if (suggestion) {
            const messages = [];
            if (edited() && !applied) messages.push('Your unsaved review is unchanged. Apply any further changes manually below.');
            if (suggestion.category.mapping_reason) messages.push(mappingMessages[suggestion.category.mapping_reason]);
            else if (suggestion.category.uncertain || !suggestion.usable_category) messages.push('Category needs manual review.');
            if (suggestion.sentiment?.uncertain) messages.push('Sentiment needs manual review.');
            if (suggestion.truncated) messages.push('Only part of this concern was analyzed. Review the full concern.');
            warning.textContent = messages.join(' ');
            warning.hidden = messages.length === 0;
        }
    }

    function setBusy(value) {
        busy = value;
        panel.setAttribute('aria-busy', String(value));
        analyze.disabled = value;
        cancel.hidden = !value;
        updateUse();
    }

    function cancelPending(message) {
        generation += 1;
        controller?.abort();
        controller = null;
        setBusy(false);
        if (message) status.textContent = message;
    }

    function validScore(value) {
        return typeof value === 'number' && Number.isFinite(value) && value >= 0 && value <= 1;
    }

    function validate(data) {
        const profile = data?.profile === undefined ? 'routing-v1' : data.profile;
        const semantic = data?.semantic_category;
        const semanticValid = profile === 'semantic-v1'
            ? semantic && semanticLabels.includes(semantic.code) && typeof semantic.name === 'string'
                && validScore(semantic.score) && typeof semantic.uncertain === 'boolean'
            : profile === 'routing-v1' && (semantic === null || semantic === undefined);
        const mappingReason = data?.category?.mapping_reason;
        const mappingValid = mappingReason === undefined || mappingReason === null
            || Object.hasOwn(mappingMessages, mappingReason);
        const sourceValid = data?.input_source === undefined || ['student', 'faculty', 'unrecorded'].includes(data.input_source);
        const sentimentValid = data?.input_source === 'faculty' ? data.sentiment === null
            : data?.sentiment && validScore(data.sentiment.score) && typeof data.sentiment.label === 'string'
                && (data.sentiment.uncertain === undefined || typeof data.sentiment.uncertain === 'boolean');
        if (!data || data.review_required !== true || typeof data.usable_category !== 'boolean'
            || typeof data.truncated !== 'boolean' || !data.category || !sourceValid || !sentimentValid || !data.priority
            || !semanticValid || !mappingValid
            || typeof data.category.name !== 'string' || typeof data.category.uncertain !== 'boolean'
            || !validScore(data.category.score)
            || !Object.hasOwn(priorities, data.priority.label)
            || (data.priority.display_label !== undefined && data.priority.display_label !== priorities[data.priority.label])
            || typeof data.priority.score !== 'number' || !Number.isFinite(data.priority.score)
            || data.priority.score < 0 || data.priority.score > 100
            || !Array.isArray(data.priority.factors) || !data.priority.factors.every(factor => typeof factor === 'string')) {
            throw new Error('AI analysis could not be read. Try again.');
        }
        if (data.usable_category && ![...fields.category.options].some(option => option.value === String(data.category.id))) {
            throw new Error('The available categories changed. Reload this request before reviewing.');
        }
        if (data.usable_category && profile === 'semantic-v1'
            && (mappingReason || semantic.uncertain || !Object.hasOwn(semanticRoutes, semantic.code)
                || data.category.code !== semanticRoutes[semantic.code])) {
            throw new Error('This suggestion requires manual category review.');
        }
        return data;
    }

    function show(data) {
        suggestion = data;
        const semantic = data.semantic_category;
        find('semantic-field').hidden = !semantic;
        find('semantic').textContent = semantic ? (semantic.uncertain ? `${semantic.name} · Needs review` : semantic.name) : '';
        find('semantic-score').textContent = semantic ? `Model score: ${(semantic.score * 100).toFixed(1)}%` : '';
        find('category-label').textContent = semantic ? 'Review category' : 'Suggested category';
        find('category').textContent = data.category.uncertain ? 'Uncertain' : data.category.name;
        find('category-score').textContent = semantic ? '' : `Model score: ${(data.category.score * 100).toFixed(1)}%`;
        const facultyInput = data.input_source === 'faculty';
        find('source').hidden = !facultyInput;
        find('source').textContent = facultyInput ? 'Faculty-authored concern' : '';
        find('sentiment-field').hidden = facultyInput;
        find('sentiment').textContent = data.sentiment ? (data.sentiment.uncertain ? 'Uncertain' : data.sentiment.label) : '';
        find('sentiment-score').textContent = data.sentiment ? `Model score: ${(data.sentiment.score * 100).toFixed(1)}%` : '';
        find('priority').textContent = priorities[data.priority.label];
        find('priority-score').textContent = `Rule score: ${data.priority.score}`;
        const factors = find('factors');
        factors.replaceChildren(...data.priority.factors.map(factor => {
            const item = document.createElement('li');
            item.textContent = factor;
            return item;
        }));
        factors.hidden = data.priority.factors.length === 0;
        result.hidden = false;
        status.textContent = 'Not saved. Review required.';
        updateUse();
    }

    analyze.addEventListener('click', async () => {
        if (busy) return;
        const current = ++generation;
        const aborter = new AbortController();
        controller = aborter;
        suggestion = null;
        result.hidden = true;
        setBusy(true);
        status.textContent = 'Analyzing concern…';
        // The server has its own process deadline; the browser also releases its controls if a connection stalls.
        const deadline = window.setTimeout(() => {
            if (generation === current) cancelPending('Analysis timed out. Try again.');
        }, 240000);
        try {
            const response = await fetch(panel.dataset.analyzeUrl, {
                method: 'POST',
                credentials: 'same-origin',
                signal: aborter.signal,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (generation !== current) return;
            if (!response.ok) {
                const messages = {
                    401: 'Sign in again to analyze this concern.',
                    403: 'This concern is no longer available for your review.',
                    404: 'This concern is no longer available for review.',
                    409: 'This request changed. Reload it before reviewing.',
                    419: 'Your session expired. Reload this page.',
                    422: 'This concern cannot be analyzed. Review it manually.',
                    429: 'AI analysis is busy. Try again shortly.',
                    503: 'AI analysis unavailable. Try again later or review manually.',
                    504: 'Analysis timed out. Try again or review manually.',
                };
                throw new Error(messages[response.status] || 'AI analysis failed. Try again or review manually.');
            }
            const data = validate(await response.json());
            if (generation !== current) return;
            show(data);
        } catch (error) {
            if (generation !== current || error.name === 'AbortError') return;
            status.textContent = error instanceof TypeError
                ? 'Connection interrupted. Try again.'
                : error instanceof SyntaxError ? 'AI analysis could not be read. Try again.' : error.message;
        } finally {
            window.clearTimeout(deadline);
            if (generation === current) {
                controller = null;
                setBusy(false);
            }
        }
    });

    cancel.addEventListener('click', () => cancelPending('Analysis cancelled. Your review is unchanged.'));
    form.addEventListener('input', updateUse);
    form.addEventListener('change', updateUse);
    use.addEventListener('click', () => {
        updateUse();
        if (use.disabled) return;
        fields.category.value = String(suggestion.category.id);
        if (!fields.priority.disabled) fields.priority.value = suggestion.priority.label;
        applied = true;
        document.getElementById('concern-review-details').open = true;
        fields.notes.focus();
        status.textContent = 'Not saved. Review and save below.';
        updateUse();
    });
    window.addEventListener('pagehide', () => cancelPending());
})();
