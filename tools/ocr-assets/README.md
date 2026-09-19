# Local OCR runtime assets

Consulta.AI 2.0 serves its OCR worker, recognition engine, and English language data from `public/vendor/tesseract`. Document images stay in the browser while OCR runs. Serving this folder from the app removes the OCR runtime's dependency on a public CDN; the app itself must still be reachable.

Pinned packages are Tesseract.js **7.0.0**, tesseract.js-core **7.0.0**, and `@tesseract.js-data/eng` **1.0.0**. `package-lock.json` records registry integrity hashes. Playwright **1.63.0** is a development-only browser test dependency; no browser is downloaded by setup.

From this directory, rebuild the checked-in runtime files with:

```sh
npm ci --ignore-scripts --omit=dev
npm run copy-assets
```

The copy script verifies exact versions and writes a deterministic `public/vendor/tesseract/manifest.json` with file sizes and SHA-256 hashes. It copies all six embedded-WASM core variants, including the version 7 relaxed-SIMD variants. The worker automatically selects the appropriate variant; a separate `.wasm` file is not needed by these embedded distributions. Only the selected variant is loaded for each user.

The language file is the package's compact `4.0.0_best_int/eng.traineddata.gz` (2,952,873 bytes). It is an LSTM-only model; initialize with OCR Engine Mode 1. Configure all three paths so no default CDN is contacted:

```js
const worker = await Tesseract.createWorker('eng', 1, {
  workerPath: new URL('/vendor/tesseract/worker.min.js', location.origin).href,
  corePath: new URL('/vendor/tesseract/core', location.origin).href,
  langPath: new URL('/vendor/tesseract/lang', location.origin).href,
  gzip: true,
});
```

Use the application's generated asset URLs when deployed under a subdirectory. These options follow the upstream [local installation documentation](https://github.com/naptha/tesseract.js/blob/master/docs/local-installation.md); the six core names are verified against the installed v7 worker source.

Tesseract.js and its core are Apache-2.0. The upstream [language-data repository license](https://github.com/naptha/tessdata/blob/gh-pages/LICENSE) is Apache-2.0; the npm language wrapper's package metadata separately declares MIT. This app redistributes the traineddata, not the wrapper code. Upstream license text, bundle notices, and browser dependency notices are copied alongside the assets. Additional retrieved license sources are [buffer](https://github.com/feross/buffer/blob/master/LICENSE) and [ieee754](https://github.com/feross/ieee754/blob/master/LICENSE).

To verify actual recognition with every non-local network request blocked:

```sh
npm ci --ignore-scripts
node smoke-runtime.mjs
```

On this development computer the script uses an existing Edge or Chrome installation. Elsewhere, set `OCR_BROWSER_EXECUTABLE` to an installed Chromium-compatible browser. The smoke test starts an ephemeral loopback server, creates a synthetic study-load image in memory, checks its recognized text, and closes both browser and server. It does not modify application records.

`smoke-workflow.mjs` additionally checks the signed-in student flow, review/edit/save/restore/export, cancellation, image validation, and mobile layout. Set `OCR_E2E_BASE_URL` to a **disposable seeded loopback app instance** and `OCR_E2E_OUTPUT` to a writable test-output directory, then run `node smoke-workflow.mjs`. This script signs in as the student demo account and writes sample drafts. Use a separate SQLite database and separate `LARAVEL_STORAGE_PATH`; never point this workflow check at the working app database/storage. The script uses the local Edge executable.
