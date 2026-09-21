import { copyFile, mkdir, readFile, readdir, writeFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.dirname(fileURLToPath(import.meta.url));
const source = path.join(root, 'node_modules/pdfjs-dist');
const target = path.resolve(root, '../../public/vendor/pdfjs');
const version = '6.3.289';
if (JSON.parse(await readFile(path.join(source, 'package.json'), 'utf8')).version !== version) throw new Error('Install the pinned PDF.js dependency first.');
const files = [];
async function copy(from, to) {
    await mkdir(path.dirname(path.join(target, to)), { recursive: true });
    await copyFile(path.join(source, from), path.join(target, to));
    const bytes = await readFile(path.join(target, to));
    files.push({ path: to, bytes: bytes.length, sha256: createHash('sha256').update(bytes).digest('hex') });
}
for (const name of ['pdf.min.mjs', 'pdf.worker.min.mjs']) await copy('build/' + name, name);
await copy('LICENSE', 'LICENSE');
for (const folder of ['cmaps', 'standard_fonts', 'wasm', 'iccs']) {
    for (const item of await readdir(path.join(source, folder), { withFileTypes: true })) {
        if (item.isFile()) await copy(folder + '/' + item.name, folder + '/' + item.name);
    }
}
await writeFile(path.join(target, 'manifest.json'), JSON.stringify({ package: 'pdfjs-dist', version, source: 'https://github.com/mozilla/pdf.js', license: 'Apache-2.0', files: files.sort((a,b)=>a.path.localeCompare(b.path)) }, null, 2) + '\n');
console.log(JSON.stringify({ version, files: files.length, bytes: files.reduce((sum, file) => sum + file.bytes, 0) }));
