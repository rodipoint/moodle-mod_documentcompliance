// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Read the issue and expiration dates from an uploaded certificate and pre-fill the form.
 *
 * Runs entirely in the student's browser: PDFs are read with pdf.js, images (and PDFs that are
 * only a picture) with Tesseract.js OCR. Nothing is sent to any outside service. The dates are a
 * suggestion: the student sees them highlighted and can change them, and the server still applies
 * all of its usual checks.
 *
 * @module     mod_documentcompliance/autodetect
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {findCredentialDates, addPeriod} from 'mod_documentcompliance/datefinder';
import nativeImport from 'mod_documentcompliance/nativeimport';
import {getStrings} from 'core/str';

// OCR works best when text is roughly 30px high; small screenshots are scaled up towards this width.
const OCR_TARGET_WIDTH = 2000;
const OCR_MAX_WIDTH = 3000;
const MAX_PDF_PAGES = 2;

// Status messages, loaded as mod_documentcompliance's autodetect_<key> strings.
const STATUS_KEYS = ['reading', 'uploadfirst', 'found', 'check', 'notfound', 'failed', 'ambiguous', 'clamped', 'calculated'];
// Field labels, loaded as mod_documentcompliance's <key> strings.
const LABEL_KEYS = ['issuedate', 'expirationdate'];

let cfg = null;
let lastHandled = null;
let running = 0;

/**
 * Load the status messages and field labels this module shows.
 *
 * Strings come from the string API rather than the init arguments, which Moodle limits in size.
 *
 * @returns {Promise<object>} Key => text.
 */
async function loadStrings() {
    const requests = [
        ...STATUS_KEYS.map(key => ({key: 'autodetect_' + key, component: 'mod_documentcompliance'})),
        ...LABEL_KEYS.map(key => ({key, component: 'mod_documentcompliance'})),
    ];
    const values = await getStrings(requests);
    const keys = [...STATUS_KEYS, ...LABEL_KEYS];
    return Object.fromEntries(keys.map((key, index) => [key, values[index]]));
}

/**
 * Set up auto-detection on the document form.
 *
 * @param {object} config From document_form.php: library URLs, date order, validity period, locale.
 */
export async function init(config) {
    cfg = {...config, strings: await loadStrings()};
    const container = document.getElementById('fitem_id_documentfile');
    if (!container) {
        return;
    }
    // On the edit page the existing file is already listed; only react to a newly chosen file.
    lastHandled = currentFileUrl(container);
    // Until a file is uploaded the dates stay locked, so the student uploads first and then
    // reviews the dates read from it.
    if (!lastHandled) {
        lockDates(true);
        status(cfg.strings.uploadfirst);
    }
    new MutationObserver(() => {
        const url = currentFileUrl(container);
        if (!url && lastHandled) {
            // File removed from the picker.
            lastHandled = null;
            running++;
            clearHighlight();
            lockDates(true);
            status(cfg.strings.uploadfirst);
        } else if (url && url !== lastHandled) {
            lastHandled = url;
            handleFile(url);
        }
    }).observe(container, {childList: true, subtree: true, attributes: true, attributeFilter: ['href']});

    // Disabled fields are not submitted, so unlock them as the form is sent. If client-side
    // validation stops the submission, lock them again while there is still no file.
    const form = container.closest('form');
    if (form) {
        form.addEventListener('submit', () => {
            lockDates(false);
            setTimeout(() => {
                if (!currentFileUrl(container)) {
                    lockDates(true);
                }
            }, 0);
        }, true);
    }
}

/**
 * Enable or disable the issue and expiration date selectors.
 *
 * @param {boolean} locked
 */
function lockDates(locked) {
    for (const name of ['issuedate', 'expirationdate']) {
        for (const part of ['day', 'month', 'year']) {
            const select = document.getElementById(`id_${name}_${part}`);
            if (select) {
                select.disabled = locked;
            }
        }
    }
}

/**
 * URL of the file currently shown in the file picker, if any.
 *
 * @param {HTMLElement} container
 * @returns {string|null}
 */
function currentFileUrl(container) {
    const link = container.querySelector('a[href*="/draftfile.php/"]');
    return link ? link.href : null;
}

/**
 * Show a status message under the file picker.
 *
 * @param {string} message
 * @param {string} type info, success or warning
 */
function status(message, type = 'info') {
    const box = document.getElementById('documentcompliance-autodetect');
    if (!box) {
        return;
    }
    box.className = message ? `alert alert-${type} py-2 mb-0` : '';
    box.textContent = message;
}

/**
 * Read dates from a newly chosen file and fill in the form.
 *
 * @param {string} url Draft file URL.
 */
async function handleFile(url) {
    const run = ++running;
    clearHighlight();
    status(cfg.strings.reading);
    try {
        const response = await fetch(url, {credentials: 'same-origin'});
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }
        const blob = await response.blob();
        const bytes = new Uint8Array(await blob.arrayBuffer());
        let text = '';
        if (isPdf(bytes)) {
            text = await textFromPdf(bytes);
        } else if (isImage(bytes)) {
            if (isCameraPhoto(bytes)) {
                // Only certificate files are supported, not photos of them.
                if (run === running) {
                    status(cfg.strings.notfound);
                }
                return;
            }
            text = await ocr(await imageToCanvas(blob));
        } else {
            // Word documents and other types: nothing to read.
            if (run === running) {
                status('');
            }
            return;
        }
        if (run !== running) {
            return; // A newer file was chosen while this one was being read.
        }
        applyDates(findCredentialDates(text, {dayFirst: cfg.dayFirst}));
    } catch (e) {
        if (run === running) {
            window.console.warn('mod_documentcompliance: could not read dates from file', e);
            status(cfg.strings.failed, 'warning');
        }
    } finally {
        if (run === running) {
            lockDates(false);
        }
    }
}

/**
 * @param {Uint8Array} bytes
 * @returns {boolean}
 */
function isPdf(bytes) {
    return bytes[0] === 0x25 && bytes[1] === 0x50 && bytes[2] === 0x44 && bytes[3] === 0x46; // %PDF
}

/**
 * PNG, JPEG, GIF, WebP or BMP.
 *
 * @param {Uint8Array} bytes
 * @returns {boolean}
 */
function isImage(bytes) {
    const ascii = String.fromCharCode(...bytes.slice(0, 12));
    return (bytes[0] === 0x89 && ascii.slice(1, 4) === 'PNG') ||
        (bytes[0] === 0xFF && bytes[1] === 0xD8) ||
        ascii.startsWith('GIF8') ||
        (ascii.startsWith('RIFF') && ascii.slice(8, 12) === 'WEBP') ||
        ascii.startsWith('BM');
}

/**
 * Whether a JPEG was taken with a camera (its EXIF data names a camera maker).
 *
 * @param {Uint8Array} bytes
 * @returns {boolean}
 */
function isCameraPhoto(bytes) {
    if (!(bytes[0] === 0xFF && bytes[1] === 0xD8)) {
        return false;
    }
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    let offset = 2;
    while (offset + 4 < bytes.length && bytes[offset] === 0xFF) {
        const marker = bytes[offset + 1];
        const length = view.getUint16(offset + 2);
        if (marker === 0xE1 && String.fromCharCode(...bytes.slice(offset + 4, offset + 8)) === 'Exif') {
            const tiff = offset + 10;
            const little = view.getUint16(tiff) === 0x4949;
            const ifd = tiff + view.getUint32(tiff + 4, little);
            const entries = view.getUint16(ifd, little);
            for (let i = 0; i < entries; i++) {
                const tag = view.getUint16(ifd + 2 + i * 12, little);
                if (tag === 0x010F || tag === 0x0110) { // Make or Model.
                    return true;
                }
            }
            return false;
        }
        if (marker === 0xDA) { // Start of image data: no EXIF.
            return false;
        }
        offset += 2 + length;
    }
    return false;
}

/**
 * Text from a PDF, falling back to OCR when the PDF is only a picture.
 *
 * @param {Uint8Array} bytes
 * @returns {Promise<string>}
 */
async function textFromPdf(bytes) {
    const pdfjs = await nativeImport(cfg.pdfjsUrl);
    pdfjs.GlobalWorkerOptions.workerSrc = cfg.pdfWorkerUrl;
    const pdf = await pdfjs.getDocument({data: bytes, isEvalSupported: false}).promise;
    try {
        const pages = Math.min(pdf.numPages, MAX_PDF_PAGES);
        const parts = [];
        for (let n = 1; n <= pages; n++) {
            const page = await pdf.getPage(n);
            parts.push(pageText(await page.getTextContent()));
        }
        const text = parts.join('\n');
        if (/[a-z]{3}/i.test(text) && /\d/.test(text)) {
            return text;
        }
        // No usable text layer: render the first page and read it with OCR.
        const page = await pdf.getPage(1);
        const base = page.getViewport({scale: 1});
        const viewport = page.getViewport({scale: Math.min(4, OCR_TARGET_WIDTH / base.width)});
        const canvas = document.createElement('canvas');
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        const context = canvas.getContext('2d');
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        await page.render({canvasContext: context, viewport}).promise;
        return ocr(canvas);
    } finally {
        pdf.destroy();
    }
}

/**
 * Rebuild lines from pdf.js text items, which arrive as positioned fragments.
 *
 * @param {object} content pdf.js TextContent.
 * @returns {string}
 */
function pageText(content) {
    const rows = [];
    for (const item of content.items) {
        if (!item.str || !item.str.trim()) {
            continue;
        }
        const x = item.transform[4];
        const y = item.transform[5];
        const height = Math.abs(item.transform[3]) || 10;
        let row = rows.find(r => Math.abs(r.y - y) < height * 0.5);
        if (!row) {
            row = {y, items: []};
            rows.push(row);
        }
        row.items.push({x, width: item.width, str: item.str});
    }
    rows.sort((a, b) => b.y - a.y); // PDF y runs bottom to top.
    return rows.map(row => {
        row.items.sort((a, b) => a.x - b.x);
        let line = '';
        let end = null;
        for (const item of row.items) {
            // Keep a wide gap between columns so labels and dates stay apart.
            if (end !== null) {
                line += gapText(item.x - end);
            }
            line += item.str;
            end = item.x + item.width;
        }
        return line;
    }).join('\n');
}

/**
 * Draw an image on a canvas at a size that suits OCR.
 *
 * @param {Blob} blob
 * @returns {Promise<HTMLCanvasElement>}
 */
async function imageToCanvas(blob) {
    const bitmap = await createImageBitmap(blob);
    let scale = 1;
    if (bitmap.width < OCR_TARGET_WIDTH) {
        scale = Math.min(3, OCR_TARGET_WIDTH / bitmap.width);
    } else if (bitmap.width > OCR_MAX_WIDTH) {
        scale = OCR_MAX_WIDTH / bitmap.width;
    }
    const canvas = document.createElement('canvas');
    canvas.width = Math.round(bitmap.width * scale);
    canvas.height = Math.round(bitmap.height * scale);
    const context = canvas.getContext('2d');
    context.fillStyle = '#fff'; // Transparent PNGs: OCR needs a solid background.
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.imageSmoothingQuality = 'high';
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();
    return canvas;
}

/**
 * Read text from a canvas with Tesseract.js, using only the copies bundled with the plugin.
 *
 * @param {HTMLCanvasElement} canvas
 * @returns {Promise<string>}
 */
async function ocr(canvas) {
    const Tesseract = (await nativeImport(cfg.tesseractUrl)).default;
    const worker = await Tesseract.createWorker('eng', 1, {
        workerPath: cfg.tesseractWorkerUrl,
        corePath: cfg.tesseractCorePath,
        langPath: cfg.tesseractLangPath,
        workerBlobURL: false,
        gzip: true,
    });
    try {
        const {data} = await worker.recognize(canvas);
        return data.text || '';
    } finally {
        await worker.terminate();
    }
}

/**
 * Spacing for the gap between two pieces of text on a PDF line.
 *
 * @param {number} gap Gap width in PDF units.
 * @returns {string} Four spaces for a column gap, one for a word gap, none when the pieces touch.
 */
function gapText(gap) {
    if (gap > 20) {
        return '    ';
    }
    return gap > 1 ? ' ' : '';
}

/**
 * The expiration date to fill in: the detected one, or the issue date plus the validity period when the
 * certificate shows none, pulled back to that latest allowed date when it is later.
 *
 * @param {{issue: object|null, expiry: object|null}} found Detected dates.
 * @returns {{expiry: object|null, clamped: boolean}}
 */
function allowedExpiry(found) {
    const issue = found.issue || readDate('issuedate');
    if (!cfg.validity || !issue) {
        return {expiry: found.expiry, clamped: false};
    }
    const max = addPeriod(issue, cfg.validity.period, cfg.validity.unit);
    if (!found.expiry) {
        // The certificate shows no expiration date: use the full validity period.
        return {expiry: max, clamped: false};
    }
    if (compare(found.expiry, max) > 0) {
        return {expiry: max, clamped: true};
    }
    return {expiry: found.expiry, clamped: false};
}

/**
 * The message telling the student which dates were filled in, and how far to trust them.
 *
 * @param {{issue: object|null, expiry: object|null, guessed: boolean}} found Detected dates.
 * @param {string[]} filled Descriptions of the dates filled in.
 * @param {object|null} expiry The expiration date filled in.
 * @param {boolean} clamped Whether the detected expiration date was pulled back.
 * @returns {string}
 */
function resultMessage(found, filled, expiry, clamped) {
    let message = `${cfg.strings.found} ${filled.join('; ')}.`;
    if (found.issue?.ambiguous || found.expiry?.ambiguous) {
        message += ' ' + cfg.strings.ambiguous;
    }
    if (!found.expiry && expiry) {
        message += ' ' + cfg.strings.calculated;
    }
    if (clamped) {
        message += ' ' + cfg.strings.clamped.replace('{date}', formatDate(found.expiry));
    }
    return message + ' ' + cfg.strings.check;
}

/**
 * Put detected dates into the form and tell the student what happened.
 *
 * @param {{issue: object|null, expiry: object|null, guessed: boolean}} found
 */
function applyDates(found) {
    if (!found.issue && !found.expiry) {
        status(cfg.strings.notfound);
        return;
    }
    const filled = [];
    if (found.issue && setDate('issuedate', found.issue)) {
        filled.push(`${cfg.strings.issuedate}: ${formatDate(found.issue)}`);
    }
    const {expiry, clamped} = allowedExpiry(found);
    if (expiry && setDate('expirationdate', expiry)) {
        filled.push(`${cfg.strings.expirationdate}: ${formatDate(expiry)}`);
    }
    if (!filled.length) {
        status(cfg.strings.notfound);
        return;
    }
    status(resultMessage(found, filled, expiry, clamped), clamped || found.guessed ? 'warning' : 'success');
}

/**
 * @param {object} a
 * @param {object} b
 * @returns {number}
 */
function compare(a, b) {
    return (a.y - b.y) || (a.m - b.m) || (a.d - b.d);
}

/**
 * Set a Moodle date_selector (three selects: day, month, year).
 *
 * @param {string} name Element name.
 * @param {{y:number, m:number, d:number}} date
 * @returns {boolean} False when the selector cannot show that year.
 */
function setDate(name, {y, m, d}) {
    const parts = {day: d, month: m, year: y};
    const selects = {};
    for (const part of Object.keys(parts)) {
        selects[part] = document.getElementById(`id_${name}_${part}`);
        if (!selects[part] || !selects[part].querySelector(`option[value="${parts[part]}"]`)) {
            return false;
        }
    }
    for (const part of ['year', 'month', 'day']) {
        selects[part].value = String(parts[part]);
        selects[part].dispatchEvent(new Event('change', {bubbles: true}));
    }
    const group = document.getElementById(`fgroup_id_${name}`) || document.getElementById(`fitem_id_${name}`);
    if (group) {
        group.classList.add('documentcompliance-autofilled');
    }
    return true;
}

/**
 * Current value of a date_selector.
 *
 * @param {string} name
 * @returns {{y:number, m:number, d:number}|null}
 */
function readDate(name) {
    const get = (part) => document.getElementById(`id_${name}_${part}`);
    if (!get('day') || !get('month') || !get('year')) {
        return null;
    }
    return {y: +get('year').value, m: +get('month').value, d: +get('day').value};
}

/**
 * Remove the highlight from previously filled dates.
 */
function clearHighlight() {
    document.querySelectorAll('.documentcompliance-autofilled').forEach(el => el.classList.remove('documentcompliance-autofilled'));
}

/**
 * Date in the student's language, e.g. "15 March 2027".
 *
 * @param {{y:number, m:number, d:number}} date
 * @returns {string}
 */
function formatDate({y, m, d}) {
    try {
        return new Date(y, m - 1, d).toLocaleDateString(cfg.locale, {day: 'numeric', month: 'long', year: 'numeric'});
    } catch (e) {
        return `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
    }
}
