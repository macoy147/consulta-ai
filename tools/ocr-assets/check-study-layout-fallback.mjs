// Runs the actual page controller against a small DOM/worker/network harness.
// No browser, OCR model, server or database is started.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../public/js/study-load-ocr.js', import.meta.url), 'utf8');
const fields = {
    student_name: 'Morgan Rivera', student_id: '00123456', program: 'BSIT', year_level: '4',
    section: 'A', semester: '1st Semester', school_year: '2026-2027', enrollment_status: 'OFFICIALLY ENROLLED',
};
const subject = { edp_code: '00123', subject_code: 'IT-TEST 4', type: '', units: '3', days: 'MWF', time: '1:30 PM - 2:30 PM', room: 'A31' };
const parsed = (subjects = [], overrides = {}) => ({
    fields: { ...fields }, subjects, warnings: subjects.length ? [] : ['Original no-subject warning.'], ...overrides,
});
const recognition = (text, warnings = []) => ({ data: { text }, warnings });
const deferred = () => {
    let resolve;
    const promise = new Promise(done => { resolve = done; });
    return { promise, resolve };
};

class Element {
    constructor(tag = 'div') {
        this.tagName = tag; this.children = []; this.dataset = {}; this.attributes = {};
        this.listeners = {}; this.value = ''; this.textContent = ''; this.hidden = false;
        this.checked = false; this.disabled = false; this.maxLength = 255;
    }
    setAttribute(key, value) { this.attributes[key] = value; }
    removeAttribute(key) { delete this.attributes[key]; }
    addEventListener(name, handler) { (this.listeners[name] ??= []).push(handler); }
    async dispatch(name, event = {}) {
        for (const handler of this.listeners[name] || []) await handler({ target: this, preventDefault() {}, ...event });
    }
    dispatchEvent() { return true; }
    append(child) { child.parent = this; this.children.push(child); }
    replaceChildren(...children) { this.children = []; children.forEach(child => this.append(child)); }
    querySelectorAll(selector) {
        const matches = child => selector === 'input, .ocr-remove'
            ? child.tagName === 'input' || child.className === 'ocr-remove'
            : selector === 'input' ? child.tagName === 'input' : child.dataset.field === selector.match(/data-field="([^"]+)"/)?.[1];
        return this.children.flatMap(child => [...(matches(child) ? [child] : []), ...child.querySelectorAll(selector)]);
    }
    querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
    getContext() { return { fillRect() {}, drawImage() {} }; }
    toBlob(callback) { callback({ type: 'image/png', size: 10 }); }
    reportValidity() { return true; }
    focus() {}
}

function harness({ reads, responses, teaching = false, reader = 'tesseract', enhance, qualityEnabled = true } = {}) {
    const nodes = new Map();
    const node = id => {
        if (!nodes.has(id)) nodes.set(id, new Element());
        return nodes.get(id);
    };
    const root = node('study-load-ocr');
    root.dataset = { documentType: teaching ? 'teaching_load' : 'study_load', engineUrl: '/engine', parseUrl: '/parse', extractUrl: '/extract' };
    node('ocr-initial-draft').textContent = 'null';
    node('ocr-reader').value = reader;
    node('ocr-reader').selectedOptions = [{ disabled: false }];
    const network = [], workers = [], timers = new Map();
    let timerId = 0, responseIndex = 0;
    const context = {
        document: {
            getElementById: node,
            querySelector: () => ({ content: 'test-csrf' }),
            createElement: tag => new Element(tag),
        },
        Image: class { naturalWidth = 1500; naturalHeight = 1000; async decode() {} },
        URL: { createObjectURL: () => 'blob:test', revokeObjectURL() {} },
        AbortSignal: { timeout: () => undefined }, AbortController,
        FormData: class { append() {} },
        setTimeout: (fn, milliseconds) => { timers.set(++timerId, { fn, milliseconds }); return timerId; },
        clearTimeout: id => timers.delete(id),
        confirm: () => true, addEventListener() {},
        fetch: async (url, options) => {
            const index = responseIndex++;
            network.push({ url, body: url === '/parse' ? JSON.parse(options.body) : options.body });
            const value = typeof responses[index] === 'function' ? await responses[index]() : responses[index];
            if (value instanceof Error) throw value;
            assert.notEqual(value, undefined, `Unexpected network request ${index} to ${url}`);
            return { ok: true, status: 200, redirected: false, headers: { get: () => 'application/json' }, json: async () => structuredClone(value) };
        },
        Tesseract: {
            createWorker: async () => {
                const plan = reads[workers.length];
                const worker = {
                    mode: null, modes: [], calls: [], terminated: 0,
                    async setParameters(params) { this.mode = params.tessedit_pageseg_mode; this.modes.push(this.mode); },
                    async recognize(canvas) {
                        const index = this.calls.length;
                        this.calls.push({ mode: this.mode, canvas });
                        const value = typeof plan[index] === 'function' ? await plan[index]() : plan[index];
                        if (value instanceof Error) throw value;
                        assert.notEqual(value, undefined, `Unexpected recognition pass ${index}`);
                        return value;
                    },
                    async terminate() { this.terminated++; },
                };
                workers.push(worker);
                return worker;
            },
        },
        ConsultaOcrQuality: {
            enhance: enhance || (async (worker, canvas, result) => ({ text: result.data.text, warnings: result.warnings || [] })),
        },
    };
    if (!qualityEnabled) delete context.ConsultaOcrQuality;
    context.window = context;
    vm.runInNewContext(source, context, { filename: 'study-load-ocr.js' });
    return {
        node: id => node(`ocr-${id}`), workers, network, timers, root,
        async select() {
            await node('ocr-file').dispatch('change', { target: { files: [{ name: 'fictional.png', type: 'image/png', size: 100 }] } });
        },
        read: () => node('ocr-read').dispatch('click'),
        cancel: () => node('ocr-cancel').dispatch('click'),
        raw: () => node('ocr-raw-text').value,
        warnings: () => node('ocr-warning-list').children.map(item => item.textContent),
        subjectCount: () => node('ocr-subjects').children.length,
    };
}

const passed = [];
async function test(name, run) { await run(); passed.push(name); }

await test('A successful first read uses one recognition and one parse.', async () => {
    const h = harness({ reads: [[recognition('first')]], responses: [parsed([subject])] });
    await h.select(); await h.read();
    assert.equal(h.raw(), 'first'); assert.equal(h.subjectCount(), 1);
    assert.deepEqual(h.workers[0].modes, ['6']); assert.equal(h.network.length, 1);
    assert.equal(h.workers[0].terminated, 1); assert.equal(h.timers.size, 0);
});

await test('A zero-row study load accepts one whole alternate result with agreeing metadata.', async () => {
    const alternative = parsed([subject], { fields: { ...fields, student_name: ' Morgan   Rivera ' }, warnings: ['Alternate review warning.'] });
    const h = harness({ reads: [[recognition('first', ['Original quality warning.']), recognition('alternate', ['Alternate quality warning.'])]], responses: [parsed(), alternative] });
    await h.select(); await h.read();
    assert.equal(h.raw(), 'alternate'); assert.equal(h.subjectCount(), 1);
    assert.equal(h.node('student_name').value, ' Morgan   Rivera ');
    assert.deepEqual(h.warnings(), ['Alternate review warning.', 'Alternate quality warning.']);
    assert.deepEqual(h.workers[0].modes, ['6', '4']); assert.equal(h.network.length, 2);
    assert.equal(h.workers[0].calls[0].canvas, h.workers[0].calls[1].canvas);
});

await test('Conflicting or lost metadata rejects the entire alternate result.', async () => {
    for (const [name, replacement] of Object.entries(fields).flatMap(([name]) => [[name, 'changed'], [name, '']])) {
        const h = harness({ reads: [[recognition('first', ['Keep quality warning.']), recognition('alternate')]],
            responses: [parsed(), parsed([subject], { fields: { ...fields, [name]: replacement } })] });
        await h.select(); await h.read();
        assert.equal(h.raw(), 'first', name); assert.equal(h.subjectCount(), 0, name);
        assert.equal(h.node(name).value, fields[name], name);
        assert.deepEqual(h.warnings(), ['Original no-subject warning.', 'Keep quality warning.']);
    }
});

await test('A sample marker recognized only in the first pass survives accepted replacement text.', async () => {
    const h = harness({ reads: [[recognition('FICTIONAL SAMPLE first'), recognition('alternate without marker')], [recognition('new document')]],
        responses: [parsed(), parsed([subject]), parsed([subject])] });
    await h.select(); await h.read();
    assert.equal(h.raw(), 'alternate without marker'); assert.equal(h.subjectCount(), 1);
    assert.equal(h.node('sample-result').hidden, false);
    await h.select(); await h.read();
    assert.equal(h.raw(), 'new document'); assert.equal(h.node('sample-result').hidden, true);
});

await test('Previously empty metadata may be recovered without merging fields.', async () => {
    const h = harness({ reads: [[recognition('first'), recognition('alternate')]],
        responses: [parsed([], { fields: { ...fields, section: '' } }), parsed([subject])] });
    await h.select(); await h.read();
    assert.equal(h.raw(), 'alternate'); assert.equal(h.node('section').value, 'A');
});

await test('Invalid or still-empty alternate rows retain the original without a retry loop.', async () => {
    for (const rows of [[], [{ ...subject, edp_code: '' }], [{ ...subject, subject_code: ' ' }], [{ ...subject, units: 3 }],
        [{ ...subject, room: 'x'.repeat(101) }], Array.from({ length: 41 }, () => subject)]) {
        const h = harness({ reads: [[recognition('first'), recognition('alternate')]], responses: [parsed(), parsed(rows)] });
        await h.select(); await h.read();
        assert.equal(h.raw(), 'first'); assert.equal(h.subjectCount(), 0);
        assert.equal(h.workers[0].calls.length, 2); assert.equal(h.network.length, 2);
    }
});

await test('Unreadable or oversized alternate text is never submitted for parsing.', async () => {
    for (const text of [' ', 'x'.repeat(40001)]) {
        const h = harness({ reads: [[recognition('first'), recognition(text)]], responses: [parsed()] });
        await h.select(); await h.read();
        assert.equal(h.raw(), 'first'); assert.equal(h.network.length, 1);
    }
});

await test('Recognition, refinement and parse errors in the optional pass retain the completed first result.', async () => {
    for (const stage of ['recognize', 'refine', 'parse']) {
        const h = harness({ reads: [[recognition('first'), stage === 'recognize' ? new Error('Reader failed') : recognition('alternate')]],
            responses: [parsed(), new Error('Parse failed')],
            enhance: async (worker, canvas, result) => {
                if (stage === 'refine' && result.data.text === 'alternate') throw new Error('Refinement failed');
                return { text: result.data.text, warnings: [] };
            } });
        await h.select(); await h.read();
        assert.equal(h.raw(), 'first'); assert.equal(h.subjectCount(), 0);
        assert.deepEqual(h.warnings(), ['Original no-subject warning.']);
        assert.equal(h.root.attributes['aria-busy'], 'false'); assert.equal(h.workers[0].terminated, 1);
    }
});

await test('The alternate layout can recover a table when optional text refinement is unavailable.', async () => {
    const h = harness({ qualityEnabled: false, reads: [[recognition('first'), recognition('alternate')]],
        responses: [parsed(), parsed([subject])] });
    await h.select(); await h.read();
    assert.equal(h.raw(), 'alternate'); assert.equal(h.subjectCount(), 1);
    assert.deepEqual(h.workers[0].modes, ['6', '4']);
});

await test('A repeated read creates a new worker and begins in the original layout mode.', async () => {
    const h = harness({ reads: [[recognition('first'), recognition('alternate')], [recognition('repeat')]],
        responses: [parsed(), parsed([subject]), parsed([subject])] });
    await h.select(); await h.read(); await h.read();
    assert.equal(h.raw(), 'repeat'); assert.equal(h.workers.length, 2);
    assert.deepEqual(h.workers.map(worker => worker.modes), [['6', '4'], ['6']]);
    assert.ok(h.workers.every(worker => worker.terminated === 1));
});

await test('Cancellation during alternate recognition discards its late text and makes no parse request.', async () => {
    const entered = deferred(), late = deferred();
    const h = harness({ reads: [[recognition('first'), () => { entered.resolve(); return late.promise; }]], responses: [parsed()] });
    await h.select(); const reading = h.read(); await entered.promise;
    await h.cancel(); late.resolve(recognition('late alternate')); await reading;
    assert.equal(h.network.length, 1); assert.equal(h.raw(), '');
    assert.equal(h.node('message').textContent, 'Reading cancelled.'); assert.equal(h.subjectCount(), 0);
    assert.equal(h.root.attributes['aria-busy'], 'false');
});

await test('Cancellation during alternate refinement prevents a late parse or result.', async () => {
    const entered = deferred(), late = deferred();
    const h = harness({ reads: [[recognition('first'), recognition('alternate')]], responses: [parsed()],
        enhance: async (worker, canvas, result) => {
            if (result.data.text === 'alternate') { entered.resolve(); return late.promise; }
            return { text: result.data.text, warnings: [] };
        } });
    await h.select(); const reading = h.read(); await entered.promise;
    await h.cancel(); late.resolve({ text: 'late refined alternate', warnings: [] }); await reading;
    assert.equal(h.network.length, 1); assert.equal(h.raw(), '');
    assert.equal(h.node('message').textContent, 'Reading cancelled.');
});

await test('A cancelled sample read and its stale alternate parse cannot replace or mark a new result.', async () => {
    const entered = deferred(), late = deferred();
    const h = harness({ reads: [[recognition('FICTIONAL SAMPLE first'), recognition('late alternate')], [recognition('new read')]],
        responses: [parsed(), () => { entered.resolve(); return late.promise; }, parsed([subject])] });
    await h.select(); const reading = h.read(); await entered.promise;
    await h.cancel(); await h.read();
    late.resolve(parsed([subject], { fields: { ...fields, section: 'OLD' } })); await reading;
    assert.equal(h.raw(), 'new read'); assert.equal(h.node('section').value, 'A');
    assert.equal(h.subjectCount(), 1); assert.equal(h.root.attributes['aria-busy'], 'false');
    assert.equal(h.node('sample-result').hidden, true);
});

await test('The existing overall deadline cancels the alternate pass without a new budget.', async () => {
    const entered = deferred(), late = deferred();
    const h = harness({ reads: [[recognition('first'), () => { entered.resolve(); return late.promise; }]], responses: [parsed()] });
    await h.select(); const reading = h.read(); await entered.promise;
    assert.equal(h.timers.size, 1);
    const timer = [...h.timers.values()][0]; assert.equal(timer.milliseconds, 120000); timer.fn();
    late.resolve(recognition('late alternate')); await reading;
    assert.equal(h.raw(), ''); assert.equal(h.network.length, 1); assert.equal(h.timers.size, 0);
    assert.match(h.node('message').textContent, /Reading took too long/);
});

await test('Teaching-load Standard and TrOCR do not use the study-load retry.', async () => {
    const faculty = harness({ teaching: true, reads: [[recognition('faculty')]], responses: [parsed()] });
    await faculty.select(); await faculty.read();
    assert.deepEqual(faculty.workers[0].modes, ['6']); assert.equal(faculty.network.length, 1);
    const trocr = harness({ reader: 'trocr', reads: [], responses: [{ ...parsed(), engine: 'trocr', text: 'model text' }] });
    await trocr.select(); await trocr.read();
    assert.equal(trocr.workers.length, 0); assert.equal(trocr.network.length, 1);
    assert.equal(trocr.network[0].url, '/extract'); assert.equal(trocr.raw(), 'model text');
});

console.log(JSON.stringify({ passed: passed.length, checks: passed, actualOcr: false, browserStarted: false }));
