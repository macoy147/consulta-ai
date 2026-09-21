/* Conservative, bounded rereading of uncertain text; never substitutes known record values. */
(() => {
    'use strict';

    const MAX_GROUPS = 12;
    const THRESHOLDS = [150, 170, 190];
    const REVIEW_WARNING = 'Some text remains uncertain. Compare the details with the document before saving.';
    const normalize = (text) => String(text || '').replace(/\s+/g, ' ').trim();
    const cancelled = () => new DOMException('Reading cancelled.', 'AbortError');

    function findGroups(data) {
        const text = data.text;
        const groups = [];
        let cursor = 0;
        for (const block of data.blocks || []) {
            for (const paragraph of block.paragraphs || []) {
                for (const line of paragraph.lines || []) {
                    if (!line.text || !Array.isArray(line.words)) continue;
                    const lineStart = text.indexOf(line.text, cursor);
                    if (lineStart < 0) continue;
                    cursor = lineStart + line.text.length;
                    let wordCursor = 0;
                    let group = [];
                    const finish = () => {
                        if (!group.length) return;
                        if (group.length <= 8 && group.some((word) => word.confidence < 80)) {
                            const box = {
                                x0: Math.min(...group.map((word) => word.bbox.x0)),
                                y0: Math.min(...group.map((word) => word.bbox.y0)),
                                x1: Math.max(...group.map((word) => word.bbox.x1)),
                                y1: Math.max(...group.map((word) => word.bbox.y1)),
                            };
                            const height = box.y1 - box.y0;
                            if (height >= 5 && height <= 60 && box.x1 - box.x0 <= 1200) {
                                groups.push({
                                    words: group, box,
                                    confidence: Math.min(...group.map((word) => word.confidence)),
                                    start: lineStart + group[0].start,
                                    end: lineStart + group[group.length - 1].end,
                                });
                            }
                        }
                        group = [];
                    };
                    for (const word of line.words) {
                        const wordText = String(word.text || '');
                        const start = wordText ? line.text.indexOf(wordText, wordCursor) : -1;
                        if (start < 0 || !word.bbox || !Object.values(word.bbox).every(Number.isFinite) || !Number.isFinite(word.confidence)) {
                            finish();
                            continue;
                        }
                        const previous = group[group.length - 1];
                        const height = Math.max(word.bbox.y1 - word.bbox.y0, previous ? previous.bbox.y1 - previous.bbox.y0 : 0);
                        if (previous && word.bbox.x0 - previous.bbox.x1 > height * 1.5) finish();
                        group.push({ ...word, start, end: start + wordText.length });
                        wordCursor = start + wordText.length;
                    }
                    finish();
                }
            }
        }
        return groups;
    }

    function prepareCrop(source, box, threshold) {
        const height = box.y1 - box.y0;
        const pad = Math.max(6, Math.round(height * 0.45));
        const x = Math.max(0, box.x0 - pad);
        const y = Math.max(0, box.y0 - pad);
        const width = Math.min(source.width, box.x1 + pad) - x;
        const cropHeight = Math.min(source.height, box.y1 + pad) - y;
        if (width <= 0 || cropHeight <= 0) return null;
        const scale = Math.min(4, 40 / height);
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(width * scale));
        canvas.height = Math.max(1, Math.round(cropHeight * scale));
        const context = canvas.getContext('2d', { willReadFrequently: true });
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.imageSmoothingQuality = 'high';
        context.drawImage(source, x, y, width, cropHeight, 0, 0, canvas.width, canvas.height);
        const pixels = context.getImageData(0, 0, canvas.width, canvas.height);
        for (let index = 0; index < pixels.data.length; index += 4) {
            const gray = Math.round(0.299 * pixels.data[index] + 0.587 * pixels.data[index + 1] + 0.114 * pixels.data[index + 2]);
            const value = gray < threshold ? 0 : 255;
            pixels.data[index] = pixels.data[index + 1] = pixels.data[index + 2] = value;
        }
        context.putImageData(pixels, 0, 0);
        return canvas;
    }

    function retainsConfidentWords(text, words) {
        const tokens = text.split(/\s+/);
        let cursor = 0;
        for (const word of words.filter((item) => item.confidence >= 90)) {
            const position = tokens.indexOf(word.text, cursor);
            if (position < 0) return false;
            cursor = position + 1;
        }
        return true;
    }

    async function enhance(worker, canvas, result, shouldContinue = () => true) {
        const data = result?.data || result || {};
        const original = typeof data.text === 'string' ? data.text : '';
        if (!shouldContinue()) throw cancelled();
        const groups = findGroups({ ...data, text: original });
        if (!groups.length) return { text: original, warnings: [] };
        const selected = groups.slice().sort((first, second) => first.confidence - second.confidence).slice(0, MAX_GROUPS);
        const changes = [];
        let uncertain = groups.length > selected.length;
        try {
            await worker.setParameters({ tessedit_pageseg_mode: '7' });
            if (!shouldContinue()) throw cancelled();
            for (const group of selected) {
                const votes = new Map();
                for (const threshold of THRESHOLDS) {
                    if (!shouldContinue()) throw cancelled();
                    const crop = prepareCrop(canvas, group.box, threshold);
                    if (!crop) continue;
                    const reread = await worker.recognize(crop);
                    if (!shouldContinue()) throw cancelled();
                    const text = normalize(reread.data?.text);
                    const confidence = reread.data?.confidence;
                    if (!text || text.length > 200 || !Number.isFinite(confidence) || confidence < 85 || confidence < group.confidence + 10) continue;
                    if (!retainsConfidentWords(text, group.words)) continue;
                    const vote = votes.get(text) || { text, count: 0, confidence: 0 };
                    vote.count++;
                    vote.confidence += confidence;
                    votes.set(text, vote);
                }
                const winners = [...votes.values()].filter((vote) => vote.count >= 2);
                if (winners.length !== 1) {
                    uncertain = true;
                    continue;
                }
                const winner = winners[0];
                if (normalize(original.slice(group.start, group.end)) !== winner.text) {
                    changes.push({ start: group.start, end: group.end, text: winner.text });
                }
            }
        } catch (error) {
            if (!shouldContinue() || error?.name === 'AbortError') throw cancelled();
            // A refinement failure must not discard the completed full-page recognition.
            uncertain = true;
        } finally {
            if (shouldContinue()) {
                try { await worker.setParameters({ tessedit_pageseg_mode: '6' }); } catch { /* The caller owns worker cleanup. */ }
            }
        }
        if (!shouldContinue()) throw cancelled();
        let text = original;
        for (const change of changes.sort((first, second) => second.start - first.start)) {
            text = text.slice(0, change.start) + change.text + text.slice(change.end);
        }
        return { text, warnings: uncertain ? [REVIEW_WARNING] : [] };
    }

    window.ConsultaOcrQuality = Object.freeze({ enhance });
})();
