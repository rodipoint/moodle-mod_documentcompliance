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
 * Keep the expiration date within the credential's validity period as the student picks dates.
 *
 * If the chosen expiration date is after the issue date plus the validity period, it is moved back
 * to that latest allowed date. The server applies the same rule, so this only saves a round trip.
 *
 * @module     mod_documentcompliance/expiryclamp
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {addPeriod} from 'mod_documentcompliance/datefinder';

const PARTS = ['day', 'month', 'year'];

/**
 * The select element for one part of a Moodle date selector.
 *
 * @param {string} name Field name, e.g. issuedate.
 * @param {string} part day, month or year.
 * @returns {HTMLSelectElement|null}
 */
const field = (name, part) => document.getElementById(`id_${name}_${part}`);

/**
 * The date shown in a date selector.
 *
 * @param {string} name Field name.
 * @returns {{y: number, m: number, d: number}|null}
 */
const read = (name) => {
    const [d, m, y] = PARTS.map((part) => field(name, part));
    if (!d || !m || !y) {
        return null;
    }
    return {y: parseInt(y.value, 10), m: parseInt(m.value, 10), d: parseInt(d.value, 10)};
};

/**
 * Show a date in a date selector, if its year is one of the choices.
 *
 * @param {string} name Field name.
 * @param {{y: number, m: number, d: number}} date Date to show.
 */
const write = (name, date) => {
    const year = field(name, 'year');
    if (!year.querySelector(`option[value="${date.y}"]`)) {
        return;
    }
    year.value = String(date.y);
    field(name, 'month').value = String(date.m);
    field(name, 'day').value = String(date.d);
};

/**
 * Compare two dates.
 *
 * @param {{y: number, m: number, d: number}} a First date.
 * @param {{y: number, m: number, d: number}} b Second date.
 * @returns {number} Negative, zero or positive, like a sort comparator.
 */
const compare = (a, b) => (a.y - b.y) || (a.m - b.m) || (a.d - b.d);

/**
 * Watch the date selectors and pull the expiration date back within the validity period.
 *
 * @param {number} period How many units a credential is valid for.
 * @param {string} unit days, months or years.
 */
export const init = (period, unit) => {
    const clamp = () => {
        const issue = read('issuedate');
        const expiry = read('expirationdate');
        if (!issue || !expiry) {
            return;
        }
        const latest = addPeriod(issue, period, unit);
        if (compare(expiry, latest) > 0) {
            write('expirationdate', latest);
        }
    };
    ['issuedate', 'expirationdate'].forEach((name) => {
        PARTS.forEach((part) => field(name, part)?.addEventListener('change', clamp));
    });
};
