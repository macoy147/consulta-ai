const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');
const source = readFileSync('public/js/priority-review.js', 'utf8');

function element() {
    return { textContent: '', value: '', hidden: false, disabled: false, required: false, style: {}, children: [], listeners: {},
        append(...nodes) { this.children.push(...nodes); }, replaceChildren() { this.children = []; },
        setAttribute(name, value) { this[name] = value; }, addEventListener(name, handler) { this.listeners[name] = handler; },
        reportValidity() { return true; } };
}
function state(changes = {}) {
    return { revision: 1, status: 'ok', can_review: true, can_analyze: true, faculty_decision: null,
        suggestion: { status: 'ok', priority: 'High', possible_urgent: true, input_sha256: 'a'.repeat(64),
            model: 'qwen3:4b-instruct', rubric_version: 'v2.1',
            raw_evidence: { meaningful_current_academic_impact: { value: true, evidence: '<script>untrusted excerpt</script>' } },
            effective_flags: { meaningful_current_academic_impact: false },
            evidence_issues: [{ field: 'meaningful_current_academic_impact', issue: 'true_excerpt_not_verbatim' }],
            resolved: { raw_contradiction: true, consistency_failures: ['routine_only_with_current_impact'] } }, ...changes };
}
async function setup(data = state(), replies = []) {
    const nodes = {};
    for (const id of ['review','state','status','validation','analyze','refresh','form','notes','action','priority','possible','save','manual-link','result','evidence','provenance','suggestion','urgent','warnings','diagnostics','decision']) nodes[id] = element();
    nodes.review.dataset = { showUrl: '/show', analyzeUrl: '/analyze', reviewUrl: '/review' };
    nodes.form.elements = ['action','priority','possible','notes','save'].map(id => nodes[id]);
    nodes.action.options = ['', 'accepted', 'modified', 'overridden', 'manual'].map(value => ({ value }));
    const calls = []; let reloads = 0;
    const context = { document: { getElementById: id => nodes[id.replace('priority-ai-', '')], createElement: element, querySelector: () => ({ content: 'fixture-csrf' }) },
        window: { location: { reload() { reloads++; } }, setTimeout, clearTimeout }, AbortController,
        fetch: async (url, options) => {
            calls.push({ url, options });
            const reply = calls.length === 1 ? { body: data } : replies.shift();
            if (reply instanceof Error) throw reply;
            return { ok: !reply.status || reply.status === 200, status: reply.status || 200, json: async () => reply.body };
        } };
    vm.runInNewContext(source, context);
    await new Promise(setImmediate);
    return { nodes, calls, reloads: () => reloads,
        async event(id, event) { await nodes[id].listeners[event]({ preventDefault() {} }); await new Promise(setImmediate); } };
}

test('GET renders raw untrusted excerpts as text and discloses grounding and contradiction warnings', async () => {
    const ui = await setup();
    assert.equal(ui.calls.length, 1); assert.equal(ui.calls[0].options.method, 'GET');
    assert.equal(ui.nodes.evidence.children[0].children[2].textContent, '<script>untrusted excerpt</script>');
    assert.match(ui.nodes.warnings.textContent, /true_excerpt_not_verbatim/);
    assert.match(ui.nodes.warnings.textContent, /signals conflict/);
    assert.match(ui.nodes.diagnostics.textContent, /routine_only_with_current_impact/);
    assert.equal(ui.nodes.suggestion.textContent, 'High'); assert.equal(ui.nodes.urgent.textContent, 'Yes');
    assert.match(ui.nodes.validation.textContent, /Pending human/); assert.equal(ui.reloads(), 0);
});

for (const priority of ['Low', 'Moderate', 'High']) test(`explicit ${priority} acceptance submits the revision/hash and reloads`, async () => {
    const data = state(); data.suggestion.priority = priority;
    const ui = await setup(data, [{ body: {} }]);
    ui.nodes.action.value = 'accepted'; await ui.event('action', 'change');
    assert.equal(ui.nodes.priority.value, priority); assert.equal(ui.nodes.notes.required, false);
    await ui.event('form', 'submit');
    const sent = JSON.parse(ui.calls[1].options.body);
    assert.deepEqual(sent, { revision: 1, input_sha256: 'a'.repeat(64), decision: 'accepted', priority, possible_urgent: true, review_notes: null });
    assert.equal(ui.calls[1].url, '/review'); assert.equal(ui.calls[1].options.headers['X-CSRF-TOKEN'], 'fixture-csrf');
    assert.equal(ui.reloads(), 1);
});

test('manual unsuitable assessment uses the existing review endpoint and requires a reason', async () => {
    const ui = await setup(state(), [{ body: {} }]);
    ui.nodes.action.value = 'manual'; await ui.event('action', 'change');
    assert.equal(ui.nodes.notes.required, true);
    ui.nodes.priority.value = 'Low'; ui.nodes.possible.value = 'no'; ui.nodes.notes.value = 'Unsupported model evidence; manual review.';
    await ui.event('form','submit');
    assert.equal(JSON.parse(ui.calls[1].options.body).decision, 'manual'); assert.equal(ui.reloads(), 1);
});

for (const status of ['failed','unavailable']) test(`${status} output has no invented values and allows manual assessment only`, async () => {
    const ui = await setup(state({ status, suggestion: { status, priority: null, possible_urgent: null, input_sha256: 'b'.repeat(64) } }));
    assert.equal(ui.nodes.suggestion.textContent, 'No result'); assert.equal(ui.nodes.urgent.textContent, 'No result');
    assert.equal(ui.nodes.action.options.find(o => o.value === 'accepted').disabled, true);
    assert.equal(ui.nodes.action.options.find(o => o.value === 'manual').disabled, false);
    assert.equal(ui.nodes.priority.value, ''); assert.equal(ui.nodes.possible.value, '');
});

for (const status of ['not_analyzed','disabled']) test(`${status} displays no recommendation and links the separate intake manual review`, async () => {
    const ui = await setup(state({ status, suggestion: null, can_review: false, can_analyze: status === 'not_analyzed' }));
    assert.equal(ui.nodes.form.hidden, true); assert.equal(ui.nodes.result.hidden, true); assert.equal(ui.nodes['manual-link'].hidden, false);
});

test('analysis shows pending then reloads the changed assessment tokens; it does not post a decision', async () => {
    const ui = await setup(state({ suggestion: null, can_review: false, status: 'not_analyzed' }), [{ body: state() }]);
    await ui.event('analyze','click');
    assert.equal(ui.nodes.state.textContent, 'Pending'); assert.equal(ui.calls[1].url, '/analyze'); assert.equal(ui.reloads(), 1);
    assert.equal(ui.calls.some(c => c.url === '/review'), false);
});

test('stale evidence is shown with warning but review is unavailable', async () => {
    const ui = await setup(state({ status: 'stale', can_review: false }));
    assert.equal(ui.nodes.form.hidden, true); assert.match(ui.nodes.warnings.textContent, /earlier concern/);
    await ui.event('form','submit'); assert.equal(ui.calls.length, 1);
});

test('a blocked request exposes its reason and no manual intake shortcut', async () => {
    const ui = await setup(state({ suggestion:null, status:'not_analyzed', can_review:false, can_analyze:false, review_block_reason:'Wait for the student response before reviewing.' }));
    assert.equal(ui.nodes.form.hidden,true); assert.equal(ui.nodes.analyze.hidden,true); assert.equal(ui.nodes['manual-link'].hidden,true);
    assert.match(ui.nodes.status.textContent,/Wait for the student response/);
});

test('recorded decision displays stored reviewer/time/reason and offers no second review', async () => {
    const ui = await setup(state({ can_review: false, can_analyze: false, reviewer_name: 'Fixture Faculty', faculty_decision: { decision: 'overridden', priority: 'Moderate', possible_urgent: false, reviewed_by: 12, reviewed_at: '2026-12-01T00:00:00Z', review_notes: 'Verified recovery opportunity.' } }));
    assert.equal(ui.nodes.state.textContent, 'Already reviewed');
    assert.match(ui.nodes.decision.textContent, /Moderate/); assert.match(ui.nodes.decision.textContent, /Fixture Faculty/);
    assert.match(ui.nodes.decision.textContent, /Verified recovery opportunity/);
    assert.equal(ui.nodes.form.hidden, true); assert.equal(ui.nodes.analyze.hidden, true);
    await ui.event('form','submit'); assert.equal(ui.calls.length, 1);
});

test('a historical decision never validates a changed concern', async () => {
    const ui = await setup(state({ status: 'stale', can_review: false, can_analyze: false, faculty_decision: { decision: 'accepted', priority: 'High', possible_urgent: true } }));
    assert.match(ui.nodes.validation.textContent, /does not validate the changed concern/);
    assert.equal(ui.nodes.form.hidden, true);
});

for (const status of [403,409,419,503]) test(`${status} response blocks conflicting retry and requires reload`, async () => {
    const ui = await setup(state(), [{ status }]);
    ui.nodes.action.value = 'accepted'; await ui.event('action','change'); await ui.event('form','submit');
    assert.equal(ui.reloads(), 0); assert.equal(ui.nodes.form.hidden, true);
    await ui.event('form','submit'); assert.equal(ui.calls.length, 2);
});

test('validation error retains the form and selected values for correction', async () => {
    const ui = await setup(state(), [{ status: 422 }]);
    ui.nodes.action.value = 'overridden'; ui.nodes.priority.value = 'Low'; ui.nodes.possible.value = 'no';
    await ui.event('form','submit');
    assert.equal(ui.nodes.form.hidden, false); assert.equal(ui.nodes.priority.value, 'Low'); assert.equal(ui.reloads(), 0);
});

test('network failure never fabricates a result or approval', async () => {
    const ui = await setup(state({ suggestion: null, can_review: false, status: 'not_analyzed' }), [new TypeError('fixture offline')]);
    await ui.event('analyze','click'); assert.equal(ui.nodes.form.hidden, true); assert.equal(ui.reloads(), 0);
    assert.match(ui.nodes.status.textContent, /Reload to check/);
});

for (const locked of [false, true]) test(`category/sentiment preview preserves the separate priority decision (locked=${locked})`, async () => {
    const nodes = {};
    const get = id => nodes[id] ||= element();
    get('concern-ai-review').dataset = { analyzeUrl: '/category-preview' };
    const category = element(); category.value = '1'; category.options = [{ value:'1' }, { value:'2' }];
    const priority = get('concern-review-priority'); priority.value = 'High'; priority.disabled = locked;
    const notes = element(); notes.value = ''; notes.focus = () => {};
    get('concern-review-form').elements = { namedItem: name => ({ concern_category_id:category, priority, review_notes:notes }[name]) };
    let calls = 0;
    const context = { document: { getElementById:get, querySelector:()=>({content:'fixture-csrf'}), createElement:element },
        window: { setTimeout, clearTimeout, addEventListener() {} }, AbortController,
        fetch: async () => { calls++; return { ok:true, json:async()=>({ review_required:true, usable_category:true, truncated:false,
            category:{id:2,name:'Advising',score:0.9,uncertain:false},sentiment:{label:'neutral',score:0.8,uncertain:false},priority:{label:'Low',score:20,factors:[]} }) }; } };
    vm.runInNewContext(readFileSync('public/js/concern-review.js','utf8'),context);
    await get('concern-ai-analyze').listeners.click();
    assert.equal(get('concern-ai-use').disabled,false);
    get('concern-ai-use').listeners.click();
    assert.equal(category.value,'2'); assert.equal(priority.value,locked?'High':'Low');
    assert.match(get('concern-ai-status').textContent,/Not saved/); assert.equal(calls,1);
    assert.equal(get('concern-ai-sentiment').textContent,'neutral');
});
