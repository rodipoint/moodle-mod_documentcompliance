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
 * Load a native ES module by URL.
 *
 * The bundled PDF.js and Tesseract.js are ES modules. Moodle's AMD build turns every import()
 * it sees into a RequireJS require(), which can't load them, so the import() is kept out of
 * the build's sight inside a Function, as core/import does on newer Moodle versions.
 *
 * @module     mod_documentcompliance/nativeimport
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// eslint-disable-next-line no-new-func
export default new Function('url', 'return import(url)');
