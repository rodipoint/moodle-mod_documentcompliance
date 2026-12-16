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
 * Show a document's PDFs on its page.
 *
 * Desktop browsers show the PDF in a frame with their own viewer. Phones and tablets can't do that
 * reliably, so there the pages are drawn with the bundled PDF.js, fitted to the width of the screen.
 *
 * @module     mod_documentcompliance/pdfviewer
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import nativeImport from 'mod_documentcompliance/nativeimport';
import {mustDrawPages, pageScale, previewScale} from 'mod_documentcompliance/pdflayout';
import Pending from 'core/pending';
import {getString} from 'core/str';

// Start the browser's viewer fitted to the width, without its side panel of page thumbnails (the reader can still
// open it). navpanes and view are read by Chrome and Edge, pagemode and zoom by Firefox.
const VIEWER_OPTIONS = '#navpanes=0&view=FitH&pagemode=none&zoom=page-width';
const SELECTOR = '[data-region="mod_documentcompliance-pdf"]';
// Pages this far outside the visible area are drawn early, so scrolling doesn't show blanks.
const PRELOAD_MARGIN = '100% 0px';

const PREVIEW_SELECTOR = '[data-region="mod_documentcompliance-pdf-preview"]';
// Tallest a preview is shown, in CSS pixels; keep in step with styles.css.
const PREVIEW_HEIGHT = 384;
const IMAGE_SELECTOR = '.mod-documentcompliance-preview img';

/**
 * Show every PDF on the page.
 *
 * @param {{pdfjsUrl: string, pdfWorkerUrl: string}} config Library URLs, from mod_documentcompliance\local\pdfjs.
 */
export function init(config) {
    const draw = mustDrawPages({
        pdfViewerEnabled: navigator.pdfViewerEnabled,
        touch: window.matchMedia('(pointer: coarse)').matches,
    });
    document.querySelectorAll(SELECTOR).forEach(region => {
        if (draw) {
            drawPdf(region, config);
        } else {
            region.append(createFrame(region.dataset.url, region.dataset.filename));
        }
    });
}

/**
 * Draw the first page of each PDF in a table of documents that the server has no preview of, when its row comes near
 * the visible area, and look after the rows' images.
 *
 * @param {{pdfjsUrl: string, pdfWorkerUrl: string}} config Library URLs, from mod_documentcompliance\local\pdfjs.
 */
export function initPreviews(config) {
    const observer = new IntersectionObserver(entries => {
        entries.filter(entry => entry.isIntersecting).forEach(entry => {
            observer.unobserve(entry.target);
            drawPreview(entry.target, config);
        });
    }, {rootMargin: PRELOAD_MARGIN});
    document.querySelectorAll(PREVIEW_SELECTOR).forEach(region => observer.observe(region));
    document.querySelectorAll(IMAGE_SELECTOR).forEach(watchImage);
}

/**
 * Give back the space held for an image once it arrives, or say that it can't be shown.
 *
 * @param {HTMLImageElement} image
 */
function watchImage(image) {
    const settle = async() => {
        image.classList.add('mod-documentcompliance-loaded');
        if (!image.naturalWidth) {
            image.replaceWith(await getString('reportnoimage', 'mod_documentcompliance', image.alt));
        }
    };
    if (image.complete) {
        settle();
        return;
    }
    image.addEventListener('load', settle);
    image.addEventListener('error', settle);
}

/**
 * Draw a PDF's first page in its table row, or say that it can't be shown.
 *
 * @param {HTMLElement} region
 * @param {{pdfjsUrl: string, pdfWorkerUrl: string}} config
 */
async function drawPreview(region, config) {
    const pending = new Pending('mod_documentcompliance/pdfviewer:preview');
    let pdf = null;
    try {
        pdf = await openPdf(region.dataset.url, config);
        const page = await pdf.getPage(1);
        const scale = previewScale(page.getViewport({scale: 1}), PREVIEW_HEIGHT, window.devicePixelRatio);
        const viewport = page.getViewport({scale});
        const canvas = document.createElement('canvas');
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        await page.render({canvasContext: canvas.getContext('2d'), viewport}).promise;
        region.append(canvas);
    } catch (e) {
        window.console.warn('mod_documentcompliance: could not preview the PDF', e);
        region.textContent = await getString('reportnoimage', 'mod_documentcompliance', region.getAttribute('aria-label'));
    } finally {
        // A page may list many PDFs, so give back each one's worker and memory.
        pdf?.destroy();
        pending.resolve();
    }
}

/**
 * Open a PDF with the bundled PDF.js.
 *
 * @param {string} url
 * @param {{pdfjsUrl: string, pdfWorkerUrl: string}} config
 * @returns {Promise<object>} PDF.js document.
 */
async function openPdf(url, config) {
    const pdfjs = await nativeImport(config.pdfjsUrl);
    pdfjs.GlobalWorkerOptions.workerSrc = config.pdfWorkerUrl;
    // Students upload these files, so PDF.js must not turn their contents into code.
    return pdfjs.getDocument({url, isEvalSupported: false}).promise;
}

/**
 * A frame showing the PDF in the browser's own viewer.
 *
 * @param {string} url
 * @param {string} title
 * @returns {HTMLIFrameElement}
 */
function createFrame(url, title) {
    const frame = document.createElement('iframe');
    frame.src = url + VIEWER_OPTIONS;
    frame.title = title;
    frame.className = 'mod-documentcompliance-pdf-frame';
    return frame;
}

/**
 * Open a PDF with PDF.js and draw its pages. If that fails, say so; the link to the file is still there.
 *
 * @param {HTMLElement} region
 * @param {{pdfjsUrl: string, pdfWorkerUrl: string}} config
 */
async function drawPdf(region, config) {
    const pending = new Pending('mod_documentcompliance/pdfviewer:draw');
    try {
        await addPages(region, await openPdf(region.dataset.url, config));
    } catch (e) {
        window.console.warn('mod_documentcompliance: could not show the PDF', e);
        region.textContent = await getString('pdfpreviewfailed', 'mod_documentcompliance');
        region.classList.add('alert', 'alert-info');
    } finally {
        pending.resolve();
    }
}

/**
 * Add a placeholder for each page, drawn when it comes near the visible area and cleared when it leaves.
 *
 * @param {HTMLElement} region
 * @param {object} pdf PDF.js document.
 */
async function addPages(region, pdf) {
    const first = (await pdf.getPage(1)).getViewport({scale: 1});
    const pages = new Map();
    for (let number = 1; number <= pdf.numPages; number++) {
        const canvas = document.createElement('canvas');
        canvas.className = 'mod-documentcompliance-pdf-page';
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', await getString('pdfpage', 'mod_documentcompliance', {number, total: pdf.numPages}));
        // Assume pages are the size of the first until they are drawn, so the scroll bar is about right.
        canvas.style.aspectRatio = `${first.width} / ${first.height}`;
        pages.set(canvas, {pdf, number, canvas, visible: false, task: null});
    }
    region.classList.add('mod-documentcompliance-pdf-pages');
    region.tabIndex = 0;
    region.append(...pages.keys());

    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            const page = pages.get(entry.target);
            page.visible = entry.isIntersecting;
            if (page.visible) {
                drawPage(page);
            } else {
                clearPage(page);
            }
        });
    }, {root: region, rootMargin: PRELOAD_MARGIN});
    pages.forEach((page, canvas) => observer.observe(canvas));
}

/**
 * Draw one page on its canvas.
 *
 * @param {object} page From addPages().
 */
async function drawPage(page) {
    try {
        const source = await page.pdf.getPage(page.number);
        // It may have been scrolled away, or away and back, while it loaded.
        if (!page.visible || page.task) {
            return;
        }
        const base = source.getViewport({scale: 1});
        const viewport = source.getViewport({scale: pageScale(base.width, {
            width: window.screen.width,
            height: window.screen.height,
            pixelRatio: window.devicePixelRatio,
        })});
        page.canvas.width = Math.ceil(viewport.width);
        page.canvas.height = Math.ceil(viewport.height);
        page.canvas.style.aspectRatio = `${base.width} / ${base.height}`;
        page.task = source.render({canvasContext: page.canvas.getContext('2d'), viewport});
        await page.task.promise;
    } catch (e) {
        if (e.name !== 'RenderingCancelledException') {
            window.console.warn(`mod_documentcompliance: could not draw page ${page.number}`, e);
        }
    }
}

/**
 * Give back the memory of a page that is out of sight. Its canvas keeps its place on the page.
 *
 * @param {object} page From addPages().
 */
function clearPage(page) {
    if (page.task) {
        page.task.cancel();
        page.task = null;
        page.canvas.width = 0;
        page.canvas.height = 0;
    }
}
