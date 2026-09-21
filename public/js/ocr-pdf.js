(() => {
    'use strict';
    let library;
    const cancelled = () => new DOMException('Document preparation cancelled.', 'AbortError');
    const check = signal => { if (signal.aborted) throw cancelled(); };
    const destroy = task => { try { Promise.resolve(task.destroy()).catch(() => {}); } catch {} };

    async function open(file, assetUrl, signal) {
        check(signal);
        const base = new URL(assetUrl.replace(/\/$/, '') + '/', location.href);
        library ??= import(new URL('pdf.min.mjs', base).href).catch(error => { library = null; throw error; });
        const pdfjs = await library;
        check(signal);
        pdfjs.GlobalWorkerOptions.workerSrc = new URL('pdf.worker.min.mjs', base).href;
        const bytes = new Uint8Array(await file.arrayBuffer());
        check(signal);
        const task = pdfjs.getDocument({
            data: bytes, isEvalSupported: false, enableXfa: false,
            maxImageSize: 24000000, canvasMaxAreaInBytes: 96000000,
            cMapUrl: new URL('cmaps/', base).href, cMapPacked: true,
            standardFontDataUrl: new URL('standard_fonts/', base).href,
            wasmUrl: new URL('wasm/', base).href, iccUrl: new URL('iccs/', base).href,
        });
        const abort = () => destroy(task);
        signal.addEventListener('abort', abort, { once: true });
        let passwordRequired = false;
        const password = new Promise((resolve, reject) => {
            task.onPassword = () => { passwordRequired = true; reject(new Error('Password required')); destroy(task); };
        });
        try {
            const document = await Promise.race([task.promise, password]);
            check(signal);
            if (document.numPages < 1 || document.numPages > 20) throw new Error('Choose a PDF with 1–20 pages.');
            return { document, destroy: () => destroy(task) };
        } catch (error) {
            destroy(task);
            if (signal.aborted) throw cancelled();
            if (passwordRequired || error.name === 'PasswordException') throw new Error('This PDF requires a password. Choose an unlocked copy.');
            if (error.message === 'Choose a PDF with 1–20 pages.') throw error;
            throw new Error('This PDF could not be opened. Choose a valid, unlocked PDF.');
        } finally { signal.removeEventListener('abort', abort); }
    }

    async function render(handle, pageNumber, signal) {
        check(signal);
        if (!Number.isInteger(pageNumber) || pageNumber < 1 || pageNumber > handle.document.numPages) throw new Error('Choose a valid PDF page.');
        const page = await handle.document.getPage(pageNumber);
        check(signal);
        const initial = page.getViewport({ scale: 1 });
        if (![initial.width, initial.height].every(value => Number.isFinite(value) && value > 0)) throw new Error('This PDF page has an invalid size.');
        // Rasterize at a legible resolution while keeping the canvas below nine megapixels.
        const scale = Math.min(4, 3000 / Math.max(initial.width, initial.height));
        const viewport = page.getViewport({ scale });
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.floor(viewport.width));
        canvas.height = Math.max(1, Math.floor(viewport.height));
        const task = page.render({ canvasContext: canvas.getContext('2d'), viewport, background: '#ffffff' });
        const abort = () => task.cancel();
        signal.addEventListener('abort', abort, { once: true });
        try { await task.promise; check(signal); return canvas; }
        catch (error) {
            if (signal.aborted || error.name === 'RenderingCancelledException') throw cancelled();
            throw new Error('This PDF page could not be displayed. Choose another page or file.');
        } finally { signal.removeEventListener('abort', abort); page.cleanup(); }
    }
    window.ConsultaPdf = { open, render };
})();
