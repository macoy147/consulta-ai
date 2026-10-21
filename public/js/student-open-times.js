const MODES = ['Either', 'Face-to-face', 'Online'];
const SLOT_MODES = ['Face-to-face', 'Online'];
const FAILURE = 'Open times could not be loaded. Try again or enter a preference.';

function exactKeys(value, keys) {
    return value !== null && typeof value === 'object' && !Array.isArray(value)
        && Object.keys(value).sort().join('|') === [...keys].sort().join('|');
}

function validDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return false;
    const [year, month, day] = value.split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1, day));
    return year >= 2000 && date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
}

function validMinute(value) {
    return typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d$/.test(value) && validDate(value.slice(0, 10));
}

export function validateOpenTimes(body, context) {
    if (!exactKeys(body, ['date', 'timezone', 'slots', 'truncated']) || body.date !== context.date
        || body.timezone !== 'Asia/Manila' || typeof body.truncated !== 'boolean'
        || !Array.isArray(body.slots) || body.slots.length > 250) throw new Error(FAILURE);
    const seen = new Set();
    for (const slot of body.slots) {
        if (!exactKeys(slot, ['selection', 'start', 'end', 'mode'])
            || typeof slot.selection !== 'string' || slot.selection.length < 1 || slot.selection.length > 8192
            || /[\u0000-\u0020\u007f]/.test(slot.selection) || !validMinute(slot.start) || !validMinute(slot.end)
            || slot.start.slice(0, 10) !== context.date || slot.end.slice(0, 10) !== context.date
            || slot.end <= slot.start || !SLOT_MODES.includes(slot.mode)
            || (context.mode !== 'Either' && slot.mode !== context.mode)) throw new Error(FAILURE);
        const key = `${slot.start}|${slot.end}|${slot.mode}`;
        if (seen.has(key)) throw new Error(FAILURE);
        seen.add(key);
    }
    return body;
}

export function displayTime(value) {
    // Values are Philippine wall-clock strings. Never convert them through the device timezone.
    const [hour, minute] = value.slice(11).split(':').map(Number);
    return `${hour % 12 || 12}:${String(minute).padStart(2, '0')} ${hour < 12 ? 'AM' : 'PM'}`;
}

export function attachOpenTimes(form, dependencies = {}) {
    const picker = form.querySelector('[data-student-slot-picker]');
    if (!picker) return null;
    const document = form.ownerDocument;
    const window = document.defaultView;
    const send = dependencies.fetch ?? window.fetch.bind(window);
    const Abort = dependencies.AbortController ?? window.AbortController;
    const find = selector => form.querySelector(selector);
    const subject = find('#study_load_item_id');
    const day = find('#open_times_date');
    const mode = find('#open_times_mode');
    const load = find('[data-open-times-load]');
    const results = find('[data-open-times-results]');
    const choices = find('#open_times_slot');
    const use = find('[data-open-times-use]');
    const clear = find('[data-open-times-clear]');
    const status = find('#open_times_status');
    const token = find('#preferred_slot_selection');
    const manualDate = find('#preferred_date');
    const manualTime = find('#preferred_time');
    const manualMode = find('#preferred_mode');
    const endpoint = new URL(picker.dataset.endpoint, window.location.href);
    if (endpoint.origin !== window.location.origin || endpoint.search || endpoint.hash) return null;
    let sequence = 0, pending = null, displayed = null, slots = [], applied = null;

    const context = () => ({item: subject.value, date: day.value, mode: mode.value});
    const key = value => JSON.stringify([value.item, value.date, value.mode]);
    const say = message => { status.textContent = message; };
    const resetToken = () => { token.value = ''; applied = null; clear.disabled = true; };
    function option(value, label) {
        const node = document.createElement('option');
        node.value = value; node.textContent = label;
        return node;
    }
    function invalidate(message = '') {
        sequence++; pending?.abort(); pending = null;
        resetToken(); displayed = null; slots = [];
        choices.replaceChildren(option('', 'Select a time'));
        choices.disabled = true; use.disabled = true; results.hidden = true;
        load.disabled = !subject.value; picker.removeAttribute('aria-busy');
        say(message || (!subject.value ? 'Choose a verified subject to view open times.' : ''));
    }
    function current(revision, snapshot) {
        return revision === sequence && key(snapshot) === key(context());
    }
    async function loadTimes() {
        invalidate();
        const snapshot = context();
        if (!snapshot.item) return;
        if (!validDate(snapshot.date) || !MODES.includes(snapshot.mode)) { say('Choose a valid date and meeting mode.'); return; }
        const revision = sequence;
        const controller = new Abort(); pending = controller;
        load.disabled = true; picker.setAttribute('aria-busy', 'true'); say('Loading open times…');
        const url = new URL(endpoint);
        url.search = new URLSearchParams({study_load_item_id: snapshot.item, date: snapshot.date, mode: snapshot.mode}).toString();
        try {
            const response = await send(url.href, {method: 'GET', credentials: 'same-origin', cache: 'no-store', redirect: 'error', headers: {Accept: 'application/json'}, signal: controller.signal});
            if (!current(revision, snapshot)) return;
            if (!response.ok) {
                say(response.status === 422 ? 'Open times are unavailable for this subject or date. Refresh the page or enter a preference.' : FAILURE);
                return;
            }
            const body = validateOpenTimes(await response.json(), snapshot);
            if (!current(revision, snapshot)) return;
            slots = body.slots; displayed = key(snapshot);
            if (!slots.length) { say('No open times for this date.'); return; }
            choices.replaceChildren(option('', 'Select a time'), ...slots.map((slot, index) => option(String(index), `${displayTime(slot.start)} – ${displayTime(slot.end)} · ${slot.mode}`)));
            choices.disabled = false; results.hidden = false;
            say(body.truncated ? 'Only the earliest 250 open times are shown.' : '');
        } catch (error) {
            if (current(revision, snapshot) && error.name !== 'AbortError') say(FAILURE);
        } finally {
            if (current(revision, snapshot)) { pending = null; load.disabled = !subject.value; picker.removeAttribute('aria-busy'); }
        }
    }
    function selected() {
        if (displayed !== key(context()) || !/^(0|[1-9]\d*)$/.test(choices.value)) return null;
        return slots[Number(choices.value)] ?? null;
    }
    load.addEventListener('click', loadTimes);
    document.getElementById('open-times-form').addEventListener('submit', event => { event.preventDefault(); loadTimes(); });
    choices.addEventListener('change', () => { resetToken(); use.disabled = !selected(); say(''); });
    use.addEventListener('click', () => {
        const slot = selected();
        if (!slot) { invalidate('Choose an open time again.'); return; }
        manualDate.value = slot.start.slice(0, 10); manualTime.value = slot.start.slice(11); manualMode.value = slot.mode;
        token.value = slot.selection; applied = {context: key(context()), date: manualDate.value, time: manualTime.value, mode: manualMode.value};
        clear.disabled = false; say('Preferred time selected.');
    });
    clear.addEventListener('click', () => { resetToken(); choices.value = ''; use.disabled = true; say('Selection cleared.'); });
    for (const control of [subject, day, mode]) {
        for (const event of ['input', 'change']) control.addEventListener(event, () => invalidate(token.value ? 'Selection cleared.' : ''));
    }
    for (const control of [manualDate, manualTime, manualMode]) {
        for (const event of ['input', 'change']) control.addEventListener(event, () => invalidate(token.value ? 'Selection cleared.' : ''));
    }
    form.addEventListener('submit', event => {
        // Unexpected DOM changes must not silently turn a still-present selection into a manual request.
        if (token.value && (!applied || applied.context !== key(context()) || applied.date !== manualDate.value || applied.time !== manualTime.value || applied.mode !== manualMode.value)) {
            event.preventDefault(); invalidate('That preferred time has changed. Choose another time or enter a preference.');
        }
    });
    window.addEventListener('pageshow', event => { if (event.persisted) invalidate('Choose an open time again or enter a preference.'); });
    invalidate(); picker.hidden = false;
    return {loadTimes};
}

if (typeof document !== 'undefined') {
    const form = document.querySelector('#request-form');
    if (form) attachOpenTimes(form);
}
