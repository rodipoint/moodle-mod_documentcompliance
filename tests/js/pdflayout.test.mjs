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
 * Unit tests for amd/src/pdflayout.js. Run with: node --test 'tests/js/*.test.mjs'
 *
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import test from 'node:test';
import assert from 'node:assert/strict';
import {mustDrawPages, pageScale, previewScale} from '../../amd/src/pdflayout.js';

test('desktop browsers with a PDF viewer use it', () => {
    assert.equal(mustDrawPages({pdfViewerEnabled: true, touch: false}), false);
});

test('a browser too old to say is assumed to have a viewer', () => {
    assert.equal(mustDrawPages({pdfViewerEnabled: undefined, touch: false}), false);
});

test('pages are drawn without a viewer, and on touch devices even if they report one', () => {
    assert.equal(mustDrawPages({pdfViewerEnabled: false, touch: false}), true);
    assert.equal(mustDrawPages({pdfViewerEnabled: true, touch: true}), true);
});

test('pages fill the longer side of the screen, so rotating keeps them sharp', () => {
    const portrait = pageScale(600, {width: 360, height: 600, pixelRatio: 1});
    assert.equal(portrait, 1);
    assert.equal(pageScale(600, {width: 600, height: 360, pixelRatio: 1}), portrait);
});

test('pixel ratio counts up to two, and a missing one is one', () => {
    assert.equal(pageScale(600, {width: 300, height: 600, pixelRatio: 2}), 2);
    assert.equal(pageScale(600, {width: 300, height: 600, pixelRatio: 3}), 2);
    assert.equal(pageScale(600, {width: 300, height: 600, pixelRatio: undefined}), 1);
});

test('pages are never wider than the memory cap', () => {
    assert.equal(pageScale(800, {width: 1024, height: 1366, pixelRatio: 2}) * 800, 1600);
});

test('previews are as sharp as the height they are shown at, within the memory cap', () => {
    assert.equal(previewScale({width: 600, height: 800}, 400, 1), 0.5);
    assert.equal(previewScale({width: 600, height: 800}, 400, 3), 1);
    assert.equal(previewScale({width: 600, height: 800}, 400, undefined), 0.5);
    assert.equal(previewScale({width: 3200, height: 100}, 400, 1), 0.5);
});
