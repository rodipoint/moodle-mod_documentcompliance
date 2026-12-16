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
 * Decisions about how to show a PDF: who draws it, and how large.
 *
 * Pure functions with no browser or Moodle dependencies, so they can be unit tested
 * with Node (see tests/js/pdflayout.test.mjs).
 *
 * @module     mod_documentcompliance/pdflayout
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Phones limit the memory all canvases may use, so pages are never drawn wider than this.
const MAX_PAGE_PIXELS = 1600;
// Beyond two pixels per CSS pixel a sharper page is hard to see but costs much more memory.
const MAX_PIXEL_RATIO = 2;

/**
 * Whether the page must draw the PDF itself instead of leaving it to the browser's viewer in a frame.
 *
 * Android browsers have no viewer, and iOS shows only the first page in a frame while still reporting
 * that it has one, so every device used mainly by touch counts.
 *
 * @param {{pdfViewerEnabled: (boolean|undefined), touch: boolean}} device
 * @returns {boolean}
 */
export function mustDrawPages({pdfViewerEnabled, touch}) {
    return touch || pdfViewerEnabled === false;
}

/**
 * Scale to draw a page at so it stays sharp at full width in either orientation.
 *
 * @param {number} pageWidth Page width at scale 1.
 * @param {{width: number, height: number, pixelRatio: number}} screen Size in CSS pixels.
 * @returns {number}
 */
export function pageScale(pageWidth, {width, height, pixelRatio}) {
    const pixels = Math.max(width, height) * Math.min(pixelRatio || 1, MAX_PIXEL_RATIO);
    return Math.min(pixels, MAX_PAGE_PIXELS) / pageWidth;
}

/**
 * Scale to draw a preview at so it stays sharp at the height it is shown.
 *
 * @param {{width: number, height: number}} page Page size at scale 1.
 * @param {number} shownHeight Height in CSS pixels.
 * @param {number} pixelRatio
 * @returns {number}
 */
export function previewScale({width, height}, shownHeight, pixelRatio) {
    const pixels = shownHeight * Math.min(pixelRatio || 1, MAX_PIXEL_RATIO);
    return Math.min(pixels / height, MAX_PAGE_PIXELS / width);
}
