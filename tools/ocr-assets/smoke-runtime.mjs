import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';
import { readFile } from 'node:fs/promises';
import http from 'node:http';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright';

const toolsDirectory = path.dirname(fileURLToPath(import.meta.url));
const assetsDirectory = path.resolve(toolsDirectory, '../../public/vendor/tesseract');
const executablePath = [
  process.env.OCR_BROWSER_EXECUTABLE,
  'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
  'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
].find(candidate => candidate && existsSync(candidate));
if (!executablePath) throw new Error('Set OCR_BROWSER_EXECUTABLE to an installed Chromium-compatible browser.');

const server = http.createServer(async (request, response) => {
  try {
    const pathname = new URL(request.url, 'http://127.0.0.1').pathname;
    if (pathname === '/') {
      response.writeHead(200, { 'Content-Type': 'text/html' });
      response.end('<!doctype html><title>Local OCR smoke test</title><script src="/tesseract.min.js"></script>');
      return;
    }
    const filename = path.resolve(assetsDirectory, `.${decodeURIComponent(pathname)}`);
    if (!filename.startsWith(`${assetsDirectory}${path.sep}`)) {
      response.writeHead(403).end();
      return;
    }
    const content = await readFile(filename);
    response.writeHead(200, { 'Content-Type': filename.endsWith('.js') ? 'application/javascript' : 'application/octet-stream' });
    response.end(content);
  } catch {
    response.writeHead(404).end();
  }
});

await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const origin = `http://127.0.0.1:${server.address().port}`;
let browser;
try {
  browser = await chromium.launch({ executablePath, headless: true });
  const context = await browser.newContext({ serviceWorkers: 'block' });
  const blockedRequests = [];
  const localRequests = [];
  await context.route('**/*', route => {
    if (route.request().url().startsWith(`${origin}/`)) return route.continue();
    blockedRequests.push(route.request().url());
    return route.abort();
  });
  context.on('request', request => localRequests.push(request.url()));
  const page = await context.newPage();
  await page.goto(origin);
  const result = await page.evaluate(async () => {
    const canvas = document.createElement('canvas');
    canvas.width = 1400;
    canvas.height = 420;
    const drawing = canvas.getContext('2d');
    drawing.fillStyle = '#fff';
    drawing.fillRect(0, 0, canvas.width, canvas.height);
    drawing.fillStyle = '#000';
    drawing.font = '42px Arial';
    ['STUDY LOAD', 'Student Name: ALEX SAMPLE', 'Student ID: DEMO-2026-001', 'CS 101 Introduction to Computing 3'].forEach((line, index) => drawing.fillText(line, 60, 80 + index * 85));
    const worker = await Tesseract.createWorker('eng', 1, {
      workerPath: `${location.origin}/worker.min.js`,
      corePath: `${location.origin}/core`,
      langPath: `${location.origin}/lang`,
      workerBlobURL: false,
      cacheMethod: 'none',
      gzip: true,
    });
    try {
      const { data } = await worker.recognize(canvas);
      return { text: data.text, confidence: data.confidence };
    } finally {
      await worker.terminate();
    }
  });
  assert.match(result.text, /STUDY LOAD/);
  assert.match(result.text, /ALEX SAMPLE/);
  assert.match(result.text, /DEMO-2026-001/);
  assert.match(result.text, /Introduction to Computing/);
  assert.deepEqual(blockedRequests, [], 'The OCR runtime attempted an external network request.');
  assert(localRequests.some(url => url.endsWith('/lang/eng.traineddata.gz')), 'Expected locally served English language data.');
  assert(localRequests.some(url => url.includes('/core/tesseract-core-')), 'Expected a locally served core variant.');
  console.log(JSON.stringify({ passed: true, browser: executablePath, confidence: result.confidence, text: result.text, localRequests }, null, 2));
} finally {
  if (browser) await browser.close();
  await new Promise(resolve => server.close(resolve));
}
