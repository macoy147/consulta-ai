import { copyFile, mkdir, readFile, readdir, writeFile } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const toolsDirectory = path.dirname(fileURLToPath(import.meta.url));
const modulesDirectory = path.join(toolsDirectory, 'node_modules');
const destination = path.resolve(toolsDirectory, '../../public/vendor/tesseract');
const expectedVersions = {
  'tesseract.js': '7.0.0',
  'tesseract.js-core': '7.0.0',
  '@tesseract.js-data/eng': '1.0.0',
};

for (const [name, version] of Object.entries(expectedVersions)) {
  const installed = JSON.parse(await readFile(path.join(modulesDirectory, name, 'package.json'), 'utf8'));
  if (installed.version !== version) {
    throw new Error(`Expected ${name}@${version}; found ${installed.version}. Run npm ci --ignore-scripts.`);
  }
}

const files = [];
async function copy(source, relativeDestination) {
  const target = path.join(destination, relativeDestination);
  await mkdir(path.dirname(target), { recursive: true });
  await copyFile(source, target);
  const content = await readFile(target);
  files.push({ path: relativeDestination.replaceAll('\\', '/'), bytes: content.length, sha256: createHash('sha256').update(content).digest('hex') });
}

for (const filename of ['tesseract.min.js', 'worker.min.js', 'tesseract.min.js.LICENSE.txt', 'worker.min.js.LICENSE.txt']) {
  await copy(path.join(modulesDirectory, 'tesseract.js/dist', filename), filename);
}

// These six entry points include their WASM binaries. No extra .wasm download is needed.
// Supplying the directory lets the worker choose scalar/SIMD/relaxed-SIMD and LSTM variants.
const coreDirectory = path.join(modulesDirectory, 'tesseract.js-core');
const coreFiles = (await readdir(coreDirectory)).filter(name => /^tesseract-core(?:-[a-z]+)*\.wasm\.js$/.test(name)).sort();
if (coreFiles.length !== 6) throw new Error(`Expected six core variants; found ${coreFiles.length}.`);
for (const filename of coreFiles) await copy(path.join(coreDirectory, filename), `core/${filename}`);

await copy(path.join(modulesDirectory, '@tesseract.js-data/eng/4.0.0_best_int/eng.traineddata.gz'), 'lang/eng.traineddata.gz');

const packageLicenses = {
  'tesseract.js': 'LICENSE.md',
  'tesseract.js-core': 'LICENSE',
  'bmp-js': 'LICENSE',
  'idb-keyval': 'LICENCE',
  'is-url': 'LICENSE-MIT',
  'regenerator-runtime': 'LICENSE',
  'wasm-feature-detect': 'LICENSE',
  'zlibjs': 'LICENSE',
};
for (const [name, filename] of Object.entries(packageLicenses)) {
  await copy(path.join(modulesDirectory, name, filename), `licenses/${name}.txt`);
}
for (const filename of (await readdir(path.join(toolsDirectory, 'licenses'))).sort()) {
  await copy(path.join(toolsDirectory, 'licenses', filename), `licenses/${filename}`);
}

const manifest = {
  packages: expectedVersions,
  languageData: 'English, 4.0.0_best_int (LSTM-only integer model)',
  licenses: {
    'tesseract.js': 'Apache-2.0',
    'tesseract.js-core': 'Apache-2.0',
    'English traineddata': 'Apache-2.0 (upstream naptha/tessdata LICENSE); npm wrapper metadata declares MIT',
  },
  sources: {
    runtime: 'https://github.com/naptha/tesseract.js',
    core: 'https://github.com/naptha/tesseract.js-core',
    languageData: 'https://github.com/naptha/tessdata',
  },
  files: files.sort((a, b) => a.path.localeCompare(b.path, 'en')),
};
await writeFile(path.join(destination, 'manifest.json'), `${JSON.stringify(manifest, null, 2)}\n`);
const bytes = files.reduce((sum, entry) => sum + entry.bytes, 0);
console.log(`Copied ${files.length} files (${bytes.toLocaleString('en-US')} bytes) to ${destination}`);
