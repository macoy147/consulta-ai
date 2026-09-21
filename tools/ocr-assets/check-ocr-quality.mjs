import { chromium } from 'playwright';
import { readFile } from 'node:fs/promises';

// Behavioral boundaries for conservative rereading; no app server, model or database required.
const browser = await chromium.launch({
    executablePath: process.env.OCR_BROWSER_EXECUTABLE
        || (process.platform === 'win32' ? 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe' : undefined),
    headless: true,
});

try {
    const page = await browser.newPage();
    await page.route('**/*', (route) => route.abort());
    await page.addScriptTag({ content: await readFile(new URL('../../public/js/ocr-quality.js', import.meta.url), 'utf8') });
    const tests = await page.evaluate(async () => {
        const { enhance } = window.ConsultaOcrQuality;
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 600;
        const context = canvas.getContext('2d');
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        const equal = (actual, expected, label) => {
            if (actual !== expected) throw new Error(`${label}: expected ${JSON.stringify(expected)}, received ${JSON.stringify(actual)}`);
        };
        const word = (text, confidence, x = 10) => ({ text, confidence, bbox: { x0: x, y0: 10, x1: x + 30, y1: 25 } });
        const result = (text, words) => ({ data: { text, blocks: [{ paragraphs: [{ lines: [{ text, words }] }] }] } });
        let calls = 0;
        const worker = (responses) => ({
            setParameters: async () => {},
            recognize: async () => {
                calls++;
                return { data: responses[Math.min(calls - 1, responses.length - 1)] };
            },
        });
        const passed = [];
        let input = result('unclear\n', [word('unclear', 50)]);
        let output = await enhance(worker([{ text: 'clear', confidence: 95 }, { text: 'clear', confidence: 93 }, { text: 'other', confidence: 96 }]), canvas, input);
        equal(output.text, 'clear\n', 'Strong consensus');
        equal(calls, 3, 'Three contrast rereads');
        passed.push('Two strong agreeing rereads replace only the uncertain span.');

        calls = 0;
        output = await enhance(worker([{ text: 'first', confidence: 99 }, { text: 'second', confidence: 99 }, { text: 'third', confidence: 99 }]), canvas, input);
        equal(output.text, input.data.text, 'Disagreement');
        equal(output.warnings.length, 1, 'Disagreement warning');
        passed.push('Disagreement preserves the original and warns.');

        calls = 0;
        output = await enhance(worker([{ text: 'clear', confidence: 84 }]), canvas, input);
        equal(output.text, input.data.text, 'Weak consensus');
        passed.push('Weak consensus cannot replace the original.');

        for (const [original, replacement] of [['3', '13'], ['ABC', 'XABC']]) {
            calls = 0;
            input = result(`${original} unclear\n`, [word(original, 96), word('unclear', 50, 45)]);
            output = await enhance(worker([{ text: `${replacement} clear`, confidence: 99 }]), canvas, input);
            equal(output.text, input.data.text, 'Protected whole token');
        }
        passed.push('High-confidence numbers and words must remain exact whole tokens.');

        calls = 0;
        input = result('  unclear    beside  \n', [word('unclear', 50), word('beside', 96, 200)]);
        output = await enhance(worker([{ text: 'clear', confidence: 99 }]), canvas, input);
        equal(output.text, '  clear    beside  \n', 'Surrounding spacing');
        passed.push('Surrounding lines and spacing remain unchanged.');

        calls = 0;
        let current = true;
        const cancellingWorker = {
            setParameters: async () => {},
            recognize: async () => { calls++; current = false; return { data: { text: 'clear', confidence: 99 } }; },
        };
        let errorName = '';
        try {
            await enhance(cancellingWorker, canvas, result('unclear\n', [word('unclear', 50)]), () => current);
        } catch (error) { errorName = error.name; }
        equal(errorName, 'AbortError', 'Cancellation');
        equal(calls, 1, 'No further reads after cancellation');
        passed.push('A late reread is ignored after cancellation.');

        calls = 0;
        const rows = Array.from({ length: 20 }, (_, index) => ({
            text: `bad${index}\n`,
            words: [{ ...word(`bad${index}`, 50), bbox: { x0: 10, y0: index * 25 + 10, x1: 50, y1: index * 25 + 25 } }],
        }));
        const many = { data: { text: rows.map((line) => line.text).join(''), blocks: [{ paragraphs: [{ lines: rows }] }] } };
        output = await enhance(worker([{ text: 'uncertain', confidence: 20 }]), canvas, many);
        equal(calls, 36, 'Bounded region rereads');
        equal(output.text, many.data.text, 'Bounded fallback');
        equal(output.warnings.length, 1, 'Unread regions warning');
        passed.push('At most 12 regions and 36 rereads are attempted.');

        output = await enhance({ setParameters: async () => {}, recognize: async () => { throw new Error('Reader failed'); } }, canvas, result('unclear\n', [word('unclear', 50)]));
        equal(output.text, 'unclear\n', 'Failure fallback');
        equal(output.warnings.length, 1, 'Failure warning');
        passed.push('A refinement failure preserves completed full-page recognition.');

        return passed;
    });
    console.log(JSON.stringify({ passed: tests.length, tests }));
} finally {
    await browser.close();
}
