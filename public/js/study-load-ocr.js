(() => {
    'use strict';
    const root = document.getElementById('study-load-ocr');
    if (!root) return;
    const el = (id) => document.getElementById(`ocr-${id}`);
    const isTeachingLoad = root.dataset.documentType === 'teaching_load';
    const isImport = root.dataset.importMode === 'true';
    const importAccount = () => el(isTeachingLoad ? 'import-faculty' : 'import-student');
    const documentSlug = isTeachingLoad ? 'teaching-load' : 'study-load';
    const fieldNames = isTeachingLoad
        ? ['faculty_name', 'faculty_id', 'department', 'semester', 'school_year']
        : ['student_name', 'student_id', 'program', 'year_level', 'section', 'semester', 'school_year', 'enrollment_status'];
    const subjectNames = isTeachingLoad
        ? ['edp_code', 'subject_code', 'type', 'units', 'section', 'days', 'time', 'room']
        : ['edp_code', 'subject_code', 'type', 'units', 'days', 'time', 'room'];
    const subjectLabels = isTeachingLoad
        ? ['EDP code', 'Subject code', 'Type', 'Units', 'Section', 'Days', 'Time', 'Room']
        : ['EDP code', 'Subject code', 'Type', 'Units', 'Days', 'Time', 'Room'];
    const subjectLimits = isTeachingLoad ? [50, 50, 30, 20, 80, 80, 100, 100] : [50, 50, 30, 20, 80, 100, 100];
    let sourceCanvas = null;
    let sourceUrl = null;
    let activeWorker = null;
    let activeRequest = null;
    let operation = 0;
    let busy = false;
    let saving = false;
    let dirty = false;
    let isSample = false;
    let rawText = '';
    let resultReader = 'unknown';
    let selectedPdf = null;
    let selectedPdfPage = 1;
    let sourceName = '';
    let activePreparation = null;
    let truncated = false;
    let accountRevision = 0;
    let loadingDraft = false;

    function invalidateImport() {
        if (isImport) root.dispatchEvent(new CustomEvent('ocr:import-changed'));
    }

    function message(text, kind = 'info') {
        el('message').textContent = text;
        el('message').className = `alert alert-${kind}`;
        el('message').hidden = !text;
    }

    function updateButtons() {
        el('read').disabled = busy || saving || !sourceCanvas;
        el('file').disabled = busy || saving;
        if (el('draft-file')) el('draft-file').disabled = busy || saving;
        el('sample').disabled = busy || saving;
        el('reader').disabled = busy || saving;
        el('pdf-page').disabled = busy || saving;
        el('read').textContent = selectedPdf ? 'Read page' : 'Read image';
        el('save').disabled = busy || saving;
        el('export').disabled = busy || saving;
        el('add-subject').disabled = busy || saving;
        if (isImport) importAccount().disabled = busy || saving;
        el('review-form').querySelectorAll('input, .ocr-remove').forEach((input) => { input.disabled = busy || saving; });
        root.setAttribute('aria-busy', String(busy || saving));
        el('progress-area').hidden = !busy;
        el('cancel').disabled = loadingDraft;
        if (isImport) root.dispatchEvent(new CustomEvent('ocr:reader-busy',{detail:busy || saving}));
    }

    function markChanged() {
        invalidateImport();
        dirty = true;
        el('reviewed').checked = false;
        el('save-status').textContent = 'Unsaved changes. Review again before saving.';
    }

    function addSubject(subject = {}, changed = true) {
        if (el('subjects').children.length >= 40) {
            message('Maximum 40 subjects per draft.', 'warning');
            return;
        }
        const row = document.createElement('tr');
        subjectNames.forEach((key, index) => {
            const cell = document.createElement('td');
            const input = document.createElement('input');
            input.type = 'text';
            input.dataset.field = key;
            input.setAttribute('aria-label', subjectLabels[index]);
            input.maxLength = subjectLimits[index];
            input.value = subject[key] ?? '';
            input.required = index < 2;
            if (key === 'units') input.inputMode = 'decimal';
            cell.append(input);
            row.append(cell);
        });
        const action = document.createElement('td');
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'ocr-remove';
        remove.textContent = '×';
        remove.setAttribute('aria-label', `Remove ${subject.subject_code || 'subject'} row`);
        remove.addEventListener('click', () => { row.remove(); markChanged(); });
        action.append(remove);
        row.append(action);
        el('subjects').append(row);
        if (changed) { markChanged(); row.querySelector('input').focus(); }
    }

    function showResult(result, saved = false) {
        invalidateImport();
        truncated = Boolean(result.truncated) || (result.subjects || []).length > 40 || (result.warnings || []).some(value => /^Only the first 40 subject rows/.test(value));
        fieldNames.forEach((name) => { el(name).value = result.fields?.[name] ?? ''; });
        el('subjects').replaceChildren();
        (result.subjects || []).forEach((subject) => addSubject(subject, false));
        el('raw-text').value = rawText;
        el('result-reader').textContent = resultReader === 'trocr' ? 'Read with TrOCR' : resultReader === 'tesseract' ? 'Read with Standard (Tesseract)' : 'Reader not recorded';
        el('sample-result').hidden = !isSample;
        el('warning-list').replaceChildren();
        (result.warnings || []).forEach((warning) => {
            const item = document.createElement('li');
            item.textContent = warning;
            el('warning-list').append(item);
        });
        el('warnings').hidden = !el('warning-list').children.length;
        el('empty').hidden = true;
        el('review-form').hidden = false;
        el('reviewed').checked = false;
        dirty = !saved;
        el('save-status').textContent = saved
            ? `Saved draft restored${result.saved_at ? ` · ${new Date(result.saved_at).toLocaleString()}` : ''}`
            : 'Review required before saving.';
    }

    async function post(url, body) {
        const response = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify(body), signal: AbortSignal.timeout(30000),
        });
        if (response.redirected || response.status === 401 || response.status === 419) {
            throw new Error(`Your sign-in has expired. Sign in again, then reopen the ${documentSlug} reader.`);
        }
        const isJson = response.headers.get('content-type')?.includes('application/json');
        const result = isJson ? await response.json() : null;
        if (!response.ok) {
            if (result?.errors) throw new Error(Object.values(result.errors).flat().join(' '));
            if (response.status === 429) throw new Error('Please wait a minute before trying again.');
            throw new Error(result?.message || 'The draft could not be processed. Please try again.');
        }
        if (!result) throw new Error('The server returned an unexpected response. Refresh the page and try again.');
        return result;
    }

    function confirmReplacement() {
        return !dirty || window.confirm(isImport ? 'Replace this unsaved document review?' : 'Replace your unsaved OCR review? Your previously saved draft will remain available.');
    }

    function displaySource(canvas, url, name, sample) {
        invalidateImport();
        truncated = false;
        if (sourceUrl) URL.revokeObjectURL(sourceUrl);
        sourceUrl = url;
        sourceCanvas = canvas;
        isSample = sample;
        dirty = false;
        rawText = '';
        resultReader = 'unknown';
        el('preview').src = url;
        el('open-image').href = url;
        el('preview-container').hidden = false;
        el('file-name').textContent = name;
        el('review-form').hidden = true;
        el('empty').hidden = false;
        el('reviewed').checked = false;
        updateButtons();
    }

    async function preparePdf(file, pageNumber, current) {
        if (!window.ConsultaPdf) throw new Error('The PDF reader could not load. Refresh the page and try again.');
        const controller = new AbortController();
        activePreparation = controller;
        let candidate = null;
        const timer = setTimeout(() => {
            if (current === operation) cancelReading('PDF preparation took too long. Choose a smaller file.');
        }, 30000);
        try {
            if (file) candidate = await ConsultaPdf.open(file, root.dataset.pdfUrl, controller.signal);
            const handle = candidate || selectedPdf;
            if (current !== operation) return false;
            const canvas = await ConsultaPdf.render(handle, pageNumber, controller.signal);
            const blob = await new Promise((resolve, reject) => canvas.toBlob(value => value ? resolve(value) : reject(new Error('The PDF preview could not be prepared.')), 'image/png'));
            if (current !== operation) return false;
            if (candidate) {
                selectedPdf?.destroy();
                selectedPdf = candidate;
                candidate = null;
                sourceName = file.name;
            }
            selectedPdfPage = pageNumber;
            const select = el('pdf-page');
            select.replaceChildren();
            for (let number = 1; number <= selectedPdf.document.numPages; number++) select.add(new Option(String(number), String(number)));
            select.value = String(pageNumber);
            el('pdf-page-count').textContent = `of ${selectedPdf.document.numPages}`;
            el('pdf-controls').hidden = false;
            displaySource(canvas, URL.createObjectURL(blob), `${sourceName} · Page ${pageNumber} of ${selectedPdf.document.numPages}`, false);
            message('PDF page ready. Select “Read page”.');
            return true;
        } finally {
            clearTimeout(timer);
            candidate?.destroy();
            if (activePreparation === controller) activePreparation = null;
        }
    }

    async function selectDocument(file, current) {
        if (file.size > 8 * 1024 * 1024) throw new Error('The file is larger than 8 MB. Choose a smaller file.');
        if (file.type === 'application/pdf' || /\.pdf$/i.test(file.name)) return preparePdf(file, 1, current);
        return selectImage(file, false, current);
    }

    async function selectImage(file, sample, current) {
        if (!file) return false;
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) throw new Error('Choose a PDF, JPG, PNG or WebP file.');
        if (file.size > 8 * 1024 * 1024) throw new Error('The image is larger than 8 MB. Choose a smaller image.');
        const nextUrl = URL.createObjectURL(file);
        try {
            const image = new Image();
            image.src = nextUrl;
            await image.decode();
            if (current !== operation) { URL.revokeObjectURL(nextUrl); return false; }
            const width = image.naturalWidth;
            const height = image.naturalHeight;
            if (!width || !height || width * height > 24000000 || width > 12000 || height > 12000) throw new Error('Choose an image below 24 megapixels with each side under 12,000 pixels.');
            // Small portal screenshots need larger glyphs for the printed-text reader.
            // Keep clear, larger documents at native size and bound the canvas in both cases.
            const longestSide = Math.max(width, height);
            const scale = Math.min(longestSide < 1500 ? 3 : 1, 3000 / longestSide);
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(width * scale);
            canvas.height = Math.round(height * scale);
            const context = canvas.getContext('2d');
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            if (scale > 1) context.imageSmoothingQuality = 'high';
            context.drawImage(image, 0, 0, canvas.width, canvas.height);
            selectedPdf?.destroy();
            selectedPdf = null;
            sourceName = file.name;
            el('pdf-controls').hidden = true;
            displaySource(canvas, nextUrl, `${file.name} · ${sample ? 'Fictional sample' : 'Selected image'}`, sample);
            message(sample ? 'Fictional sample ready.' : 'Image ready. Select “Read image”.');
            updateButtons();
            return true;
        } catch (error) {
            URL.revokeObjectURL(nextUrl);
            throw error;
        }
    }

    function cancelReading(text = 'Reading cancelled.') {
        if (loadingDraft) return;
        operation++;
        const worker = activeWorker;
        activeWorker = null;
        const request = activeRequest;
        activeRequest = null;
        activePreparation?.abort();
        activePreparation = null;
        if (selectedPdf) el('pdf-page').value = String(selectedPdfPage);
        busy = false;
        if (request) request.abort();
        if (worker) Promise.resolve(worker.terminate()).catch(() => {});
        updateButtons();
        message(text, 'warning');
    }

    async function retryStudyTableLayout(worker, current, original) {
        try {
            el('progress-label').textContent = 'Checking the subject table…';
            await worker.setParameters({ tessedit_pageseg_mode: '4', preserve_interword_spaces: '1' });
            if (current !== operation) return null;
            const result = await worker.recognize(sourceCanvas, {}, { text: true, blocks: true });
            if (current !== operation) return null;
            const refined = window.ConsultaOcrQuality
                ? await ConsultaOcrQuality.enhance(worker, sourceCanvas, result, () => current === operation)
                : { text: result.data.text, warnings: [] };
            if (current !== operation) return null;
            const text = refined.text.trim();
            if (!text || text.length > 40000) return null;
            const parsed = await post(root.dataset.parseUrl, { raw_text: text });
            if (current !== operation) return null;
            const bounded = (value, limit) => typeof value === 'string' && Array.from(value).length <= limit;
            const normalize = value => value.replace(/\s+/gu, ' ').trim();
            const validFields = parsed.fields && fieldNames.every(name =>
                bounded(parsed.fields[name], el(name).maxLength)
                && (!original.fields?.[name]?.trim()
                    || normalize(parsed.fields[name]) === normalize(original.fields[name])));
            const validRows = Array.isArray(parsed.subjects) && parsed.subjects.length > 0 && parsed.subjects.length <= 40
                && parsed.subjects.every(row => row && subjectNames.every((name, index) => bounded(row[name], subjectLimits[index]))
                    && row.edp_code.trim() && row.subject_code.trim());
            if (!validFields || !validRows) return null;
            parsed.warnings = [...new Set([...(parsed.warnings || []), ...refined.warnings])];
            return { text, parsed };
        } catch {
            // A failed optional layout pass must not discard the completed first read.
            return null;
        }
    }

    async function readImage() {
        if (!sourceCanvas || busy || saving) return;
        if (!confirmReplacement()) return;
        const reader = el('reader').value;
        if (reader === 'trocr' && el('reader').selectedOptions[0]?.disabled) { message('TrOCR is currently unavailable.', 'warning'); return; }
        if (reader !== 'trocr' && !window.Tesseract) { message('The image reader could not load. Refresh this page and try again.', 'danger'); return; }
        invalidateImport();
        const current = ++operation;
        busy = true;
        updateButtons();
        el('progress').value = 0;
        el('progress-label').textContent = reader === 'trocr' ? 'Preparing TrOCR…' : 'Preparing reader…';
        message(reader === 'trocr' ? 'TrOCR is reading the image…' : 'Reading image…');
        let worker = null;
        const timer = setTimeout(() => {
            if (current === operation) cancelReading('Reading took too long. Try a smaller, clearer image.');
        }, reader === 'trocr' ? 240000 : 120000);
        try {
            if (reader === 'trocr') {
                const parsed = await readWithTrocr(current);
                if (current !== operation) return;
                rawText = parsed.text.trim();
                resultReader = 'trocr';
                isSample = isSample || /FICTIONAL SAMPLE|SAMPLE STUDY LOAD/i.test(rawText);
                showResult(parsed);
                el('progress').value = 100;
                message(`Text read with TrOCR. ${parsed.subjects.length} subject${parsed.subjects.length === 1 ? '' : 's'} detected.`, 'success');
                return;
            }
            const engine = root.dataset.engineUrl;
            worker = await Tesseract.createWorker('eng', 1, {
                workerPath: `${engine}/worker.min.js`, corePath: `${engine}/core`, langPath: `${engine}/lang`, gzip: true, workerBlobURL: false,
                logger: (event) => {
                    if (current !== operation) return;
                    const recognizing = event.status === 'recognizing text';
                    el('progress-label').textContent = recognizing ? `Reading text · ${Math.round(event.progress * 100)}%` : 'Preparing reader…';
                    el('progress').value = recognizing ? 15 + event.progress * 75 : Math.min(15, (event.progress || 0) * 15);
                },
                errorHandler: () => {},
            });
            if (current !== operation) return;
            activeWorker = worker;
            await worker.setParameters({ tessedit_pageseg_mode: '6', preserve_interword_spaces: '1' });
            const result = await worker.recognize(sourceCanvas, {}, { text: true, blocks: true });
            if (current !== operation) return;
            el('progress-label').textContent = 'Checking uncertain text…';
            const refined = window.ConsultaOcrQuality
                ? await ConsultaOcrQuality.enhance(worker, sourceCanvas, result, () => current === operation)
                : { text: result.data.text, warnings: [] };
            if (current !== operation) return;
            let extracted = refined.text.trim();
            const recognizedSample = isSample || /FICTIONAL SAMPLE|SAMPLE STUDY LOAD/i.test(extracted);
            if (!extracted) throw new Error('No readable text was found. Try a clearer, upright photo with the whole page visible.');
            if (extracted.length > 40000) throw new Error(`There is too much text in this image. Choose only the ${documentSlug} page.`);
            el('progress').value = 95;
            el('progress-label').textContent = isTeachingLoad ? 'Organizing faculty details and classes…' : 'Organizing student details and subjects…';
            let parsed = await post(root.dataset.parseUrl, { raw_text: extracted });
            if (current !== operation) return;
            parsed.warnings = [...new Set([...(parsed.warnings || []), ...refined.warnings])];
            // Ruled tables can disappear in the uniform-block pass. Try one alternate
            // layout only when no rows were parsed, retaining a whole consistent result.
            if (!isTeachingLoad && Array.isArray(parsed.subjects) && parsed.subjects.length === 0) {
                const alternate = await retryStudyTableLayout(worker, current, parsed);
                if (current !== operation) return;
                if (alternate) { extracted = alternate.text; parsed = alternate.parsed; }
            }
            rawText = extracted;
            resultReader = 'tesseract';
            isSample = recognizedSample || /FICTIONAL SAMPLE|SAMPLE STUDY LOAD/i.test(extracted);
            showResult(parsed);
            el('progress').value = 100;
            message(`Text read. ${parsed.subjects.length} subject${parsed.subjects.length === 1 ? '' : 's'} detected.`, 'success');
        } catch (error) {
            if (current === operation) message(error.name === 'TimeoutError' ? 'The server took too long to respond. Try reading the image again.' : error.message || 'Reading failed. Try a clearer image.', 'danger');
        } finally {
            clearTimeout(timer);
            if (worker) { try { await worker.terminate(); } catch {} }
            if (current === operation) { activeWorker = null; activeRequest = null; busy = false; updateButtons(); }
        }
    }

    async function readWithTrocr(current) {
        const controller = new AbortController();
        activeRequest = controller;
        const canvas = sourceCanvas;
        const toBlob = (type, quality) => new Promise((resolve, reject) => {
            canvas.toBlob((blob) => blob ? resolve(blob) : reject(new Error('The image could not be prepared. Choose another image.')), type, quality);
        });
        let blob = await toBlob('image/png');
        if (current !== operation) return null;
        if (blob.size > 8 * 1024 * 1024) blob = await toBlob('image/jpeg', 0.9);
        if (current !== operation) return null;
        if (blob.size > 8 * 1024 * 1024) throw new Error('The prepared image is larger than 8 MB. Choose a smaller image.');
        const body = new FormData();
        body.append('image', blob, `${documentSlug}.${blob.type === 'image/jpeg' ? 'jpg' : 'png'}`);
        el('progress-label').textContent = 'TrOCR is reading text…';
        el('progress').removeAttribute('value');
        const response = await fetch(root.dataset.extractUrl, {
            method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body, signal: controller.signal,
        });
        if (current !== operation) return null;
        if (response.redirected || response.status === 401 || response.status === 419) {
            throw new Error(`Your sign-in has expired. Sign in again, then reopen the ${documentSlug} reader.`);
        }
        const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
        if (current !== operation) return null;
        if (!response.ok) {
            if (result?.errors) throw new Error(Object.values(result.errors).flat().join(' '));
            const fallback = {
                413: 'The server could not accept this image size. Choose a smaller image.',
                429: 'TrOCR is busy. Please try again shortly.',
                503: 'TrOCR is currently unavailable.',
                504: 'TrOCR took too long. Try a smaller, clearer image.',
            };
            throw new Error(result?.message || fallback[response.status] || 'TrOCR could not read the image. Please try again.');
        }
        if (result?.engine !== 'trocr' || typeof result.text !== 'string' || !result.fields || !Array.isArray(result.subjects) || !Array.isArray(result.warnings)) {
            throw new Error('TrOCR returned an unexpected response. Try reading the image again.');
        }
        if (!result.text.trim()) throw new Error('No readable text was found. Try a clearer, upright photo with the whole page visible.');
        if (result.text.length > 40000) throw new Error(`There is too much text in this image. Choose only the ${documentSlug} page.`);
        return result;
    }

    function draftData() {
        const fields = Object.fromEntries(fieldNames.map((name) => [name, el(name).value.trim()]));
        const subjects = Array.from(el('subjects').children).map((row) => Object.fromEntries(subjectNames.map((name) => [name, row.querySelector(`[data-field="${name}"]`).value.trim()])));
        return { fields, subjects, raw_text: rawText, reader: resultReader, is_sample: isSample, truncated, review_confirmed: el('reviewed').checked,
            ...(isTeachingLoad ? { document_type: 'teaching_load' } : {}) };
    }

    function reviewedData() {
        if (!el('review-form').reportValidity()) return null;
        const draft = draftData();
        if (!draft.subjects.length) { message('Add at least one subject and its EDP code before saving a draft.', 'warning'); return null; }
        return draft;
    }

    function validImportedDraft(draft) {
        const object = value => value && typeof value === 'object' && !Array.isArray(value);
        const bounded = (value, limit) => typeof value === 'string' && Array.from(value).length <= limit;
        return object(draft) && draft.verified === false && draft.status === 'unverified_review_draft'
            && object(draft.fields) && Object.keys(draft.fields).length === fieldNames.length
            && fieldNames.every(name => bounded(draft.fields[name], el(name).maxLength))
            && Array.isArray(draft.subjects) && draft.subjects.length >= 1 && draft.subjects.length <= 40
            && draft.subjects.every(row => object(row) && Object.keys(row).length === subjectNames.length
                && subjectNames.every((name, index) => bounded(row[name], subjectLimits[index])))
            && bounded(draft.raw_text, 40000) && ['tesseract', 'trocr', 'unknown'].includes(draft.reader)
            && typeof draft.is_sample === 'boolean' && typeof draft.truncated === 'boolean'
            && Array.isArray(draft.warnings) && draft.warnings.length <= 10
            && draft.warnings.every(warning => bounded(warning, 1000));
    }

    el('file').addEventListener('change', async (event) => {
        const file = event.target.files[0];
        event.target.value = '';
        if (!file || busy || saving || !confirmReplacement()) return;
        invalidateImport();
        const current = ++operation;
        busy = true; updateButtons();
        el('progress-label').textContent = 'Opening document…';
        el('progress').value = 0;
        try { await selectDocument(file, current); }
        catch (error) { if (current === operation) message(error.message || 'This image could not be opened. Choose another file.', 'danger'); }
        finally { if (current === operation) { busy = false; updateButtons(); } }
    });
    if (isImport && !isTeachingLoad && el('draft-file')) {
        el('draft-file').addEventListener('change', async event => {
            const file = event.target.files[0];
            event.target.value = '';
            if (!file || busy || saving || !confirmReplacement()) return;
            invalidateImport();
            const current = ++operation;
            const selectedAccount = importAccount().value;
            const revision = accountRevision;
            busy = true; loadingDraft = true; updateButtons();
            el('progress-label').textContent = 'Opening reviewed draft…';
            el('progress').removeAttribute('value');
            try {
                const barrier = { promise: Promise.resolve() };
                root.dispatchEvent(new CustomEvent('ocr:import-barrier', { detail: barrier }));
                await barrier.promise;
                if (current !== operation || revision !== accountRevision || selectedAccount !== importAccount().value) return;
                // Also revoke a retained review from a prior page load before uploading any bytes.
                await post(root.dataset.cancelUrl, {});
                if (current !== operation || revision !== accountRevision || selectedAccount !== importAccount().value) return;
                // The server checks size and content before returning any editable fields.
                const body = new FormData(); body.append('draft', file);
                const response = await fetch(root.dataset.loadDraftUrl, { method: 'POST', credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body, signal: AbortSignal.timeout(30000) });
                const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
                if (!response.ok || response.redirected || !result?.draft) {
                    throw new Error(result?.errors ? Object.values(result.errors).flat().join(' ') : result?.message
                        || 'The reviewed draft could not be loaded. Refresh and try again.');
                }
                if (current !== operation || revision !== accountRevision || selectedAccount !== importAccount().value) return;
                const draft = result.draft;
                if (!validImportedDraft(draft)) {
                    throw new Error('The server returned an invalid reviewed draft.');
                }
                if (sourceUrl) URL.revokeObjectURL(sourceUrl);
                selectedPdf?.destroy(); selectedPdf = null; selectedPdfPage = 1;
                sourceUrl = null; sourceCanvas = null; sourceName = '';
                el('preview').removeAttribute('src'); el('open-image').removeAttribute('href');
                el('preview-container').hidden = true; el('file-name').textContent = '';
                el('pdf-controls').hidden = true; el('pdf-page').replaceChildren();
                rawText = draft.raw_text; resultReader = draft.reader; isSample = draft.is_sample;
                showResult(draft);
                el('result-reader').textContent = `Draft reader: ${resultReader === 'trocr' ? 'TrOCR' : resultReader === 'tesseract' ? 'Standard (Tesseract)' : 'Not recorded'}`;
                el('save-status').textContent = 'Unverified draft loaded. Original document not included.';
                message('Unverified draft loaded. Original document not included.', 'success');
            } catch (error) {
                if (current === operation) message(error.message || 'The reviewed draft could not be loaded.', 'danger');
            } finally {
                loadingDraft = false;
                if (current === operation) { busy = false; updateButtons(); }
            }
        });
    }
    el('pdf-page').addEventListener('change', async (event) => {
        const nextPage = Number(event.target.value);
        if (!selectedPdf || busy || saving || !confirmReplacement()) { event.target.value = String(selectedPdfPage); return; }
        invalidateImport();
        const current = ++operation;
        busy = true; updateButtons();
        el('progress-label').textContent = 'Preparing PDF page…';
        el('progress').removeAttribute('value');
        try { await preparePdf(null, nextPage, current); }
        catch (error) { if (current === operation) { event.target.value = String(selectedPdfPage); message(error.message || 'The PDF page could not be opened.', 'danger'); } }
        finally { if (current === operation) { busy = false; updateButtons(); } }
    });
    el('sample').addEventListener('click', async () => {
        if (busy || saving || !confirmReplacement()) return;
        invalidateImport();
        const current = ++operation;
        busy = true; updateButtons();
        el('progress-label').textContent = 'Opening sample…';
        el('progress').value = 0;
        try {
            const response = await fetch(root.dataset.sampleUrl, { signal: AbortSignal.timeout(15000) });
            if (current !== operation) return;
            if (!response.ok) throw new Error('The sample image could not load. Please try again.');
            const file = new File([await response.blob()], `${documentSlug}-sample.png`, { type: 'image/png' });
            if (current !== operation) return;
            const selected = await selectImage(file, true, current);
            if (current !== operation) return;
            busy = false; updateButtons();
            if (selected) await readImage();
        } catch (error) { if (current === operation) message(error.message || 'The sample could not load.', 'danger'); }
        finally { if (current === operation) { busy = false; updateButtons(); } }
    });
    el('read').addEventListener('click', readImage);
    el('cancel').addEventListener('click', () => cancelReading());
    el('add-subject').addEventListener('click', () => addSubject());
    el('review-form').addEventListener('input', (event) => { if (event.target.id !== 'ocr-reviewed') markChanged(); });
    el('review-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || saving) return;
        const draft = reviewedData();
        if (!draft) return;
        if (isImport && !importAccount().reportValidity()) return;
        invalidateImport();
        saving = true; updateButtons();
        try {
            if (isImport) {
                const barrier = { promise: Promise.resolve() };
                root.dispatchEvent(new CustomEvent('ocr:import-barrier', { detail: barrier }));
                await barrier.promise;
            }
            const result = await post(root.dataset.saveUrl, isImport ? {
                fields: draft.fields, subjects: draft.subjects, is_sample: draft.is_sample,
                review_confirmed: draft.review_confirmed, truncated,
                [isTeachingLoad ? 'faculty_user_id' : 'student_user_id']: importAccount().value,
                raw_text: draft.raw_text,
            } : draft);
            if (isImport) {
                root.dispatchEvent(new CustomEvent('ocr:import-preview', { detail: result }));
                el('save-status').textContent = result.ready ? 'Matches ready for institutional verification.' : 'Resolve the unmatched details and review again.';
                return;
            }
            dirty = false;
            el('save-status').textContent = `Draft saved · ${new Date(result.draft.saved_at).toLocaleString()}`;
            if (el('view-study-load')) el('view-study-load').hidden = false;
            message('Unverified draft saved.', 'success');
        } catch (error) { message(error.message || 'The draft could not be saved. Your edits are still here.', 'danger'); }
        finally { saving = false; updateButtons(); }
    });
    el('export').addEventListener('click', () => {
        const draft = reviewedData();
        if (!draft) return;
        delete draft.review_confirmed;
        const exportData = { ...draft, truncated, verified: false, status: 'unverified_review_draft', exported_at: new Date().toISOString() };
        const url = URL.createObjectURL(new Blob([JSON.stringify(exportData, null, 2)], { type: 'application/json' }));
        const link = document.createElement('a');
        link.href = url; link.download = `${documentSlug}-review-draft.json`; link.click();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    window.addEventListener('beforeunload', (event) => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    if (isImport) {
        importAccount().addEventListener('change', () => { accountRevision++; markChanged(); });
        el('reviewed').addEventListener('change', () => { if (!el('reviewed').checked) invalidateImport(); });
        root.addEventListener('ocr:import-busy', event => { saving = Boolean(event.detail); updateButtons(); });
        root.addEventListener('ocr:import-saved', () => { dirty = false; });
    }
    try {
        const draft = JSON.parse(document.getElementById('ocr-initial-draft').textContent);
        if (draft) { rawText = draft.raw_text || ''; resultReader = ['tesseract', 'trocr'].includes(draft.reader) ? draft.reader : 'unknown'; isSample = Boolean(draft.is_sample); showResult(draft, true); }
    } catch { message('The saved draft could not be displayed. You can read an image to begin a new draft.', 'warning'); }
    updateButtons();
})();
