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
 * Unit tests for amd/src/datefinder.js. Run with: node --test 'tests/js/*.test.mjs'
 *
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import test from 'node:test';
import assert from 'node:assert/strict';
import {findCredentialDates, addPeriod} from '../../amd/src/datefinder.js';

const ymd = (r) => (r ? `${r.y}-${String(r.m).padStart(2, '0')}-${String(r.d).padStart(2, '0')}` : null);
const check = (text, issue, expiry, options = {}) => {
    const result = findCredentialDates(text, options);
    assert.deepEqual([ymd(result.issue), ymd(result.expiry)], [issue, expiry]);
    return result;
};

test('inline labels, US numeric dates', () => {
    check(`BLS Provider
Jane Student
Issue Date: 03/15/2025
Recommended Renewal Date: 03/2027
eCard Code: 245512345678`, '2025-03-15', '2027-03-31');
});

test('labels on the line above, column layout', () => {
    check(`Training Center Name   Instructor
Issue Date        Expiration Date
03/15/2025        03/15/2027`, '2025-03-15', '2027-03-15');
});

test('month names and "valid through"', () => {
    check(`Certificate of Completion
This certifies that Jane Student has successfully completed
Food Handler Training
Date Completed: January 8, 2026
Valid through January 8, 2029`, '2026-01-08', '2029-01-08');
});

test('day-month-year words', () => {
    check(`Awarded on the 15th day of March, 2025
Expires 15 March 2028`, '2025-03-15', '2028-03-15');
});

test('ISO dates', () => {
    check('Issued: 2025-11-02  Expires: 2026-11-02', '2025-11-02', '2026-11-02');
});

test('date range', () => {
    check('Certification valid 06/01/2025 - 05/31/2027', '2025-06-01', '2027-05-31');
    check('Valid from 1 June 2025 to 31 May 2027', '2025-06-01', '2027-05-31');
});

test('ignores date of birth and print date', () => {
    check(`Name: Jane Student
Date of Birth: 04/12/1990
Completion Date: 09/30/2025
Expiration: 09/30/2027
Printed 10/02/2025`, '2025-09-30', '2027-09-30');
});

test('only a completion date', () => {
    check('Date of completion: Feb 3, 2026', '2026-02-03', null);
});

test('signature-line layout, label under the date', () => {
    check(`Certificate of Achievement
Jane Student
05/20/2025
Date
Instructor Signature`, '2025-05-20', null);
});

test('no labels: earliest is issue, latest is expiry', () => {
    const r = check(`OSHA 10-Hour Construction
Jane Student
04/01/2025
04/01/2030`, '2025-04-01', '2030-04-01');
    assert.equal(r.guessed, true);
});

test('day-first document detected from a date with day above 12', () => {
    const r = check('Issued 25/03/2025 Expires 04/03/2027', '2025-03-25', '2027-03-04');
    assert.equal(r.expiry.ambiguous, false);
});

test('ambiguous numeric dates use the preference and are flagged', () => {
    let r = check('Issued 04/03/2025 Expires 04/03/2027', '2025-04-03', '2027-04-03');
    assert.equal(r.issue.ambiguous, true);
    r = check('Issued 04/03/2025 Expires 04/03/2027', '2025-03-04', '2027-03-04', {dayFirst: true});
    assert.equal(r.issue.ambiguous, true);
});

test('expiry before issue is dropped', () => {
    check('Issue date: 05/05/2025 Expiration date: 05/05/2024', '2025-05-05', null);
});

test('no dates at all', () => {
    check('Certificate of Completion\nJane Student\nFirst Aid', null, null);
});

test('ignores impossible dates and ID numbers', () => {
    check('Card # 4521-8890-2231\nIssued 13/45/2025\nIssue date: 07/04/2025', '2025-07-04', null);
});

test('OCR spacing noise', () => {
    check('Issue  Date :   March   3 ,  2025\nExp.  Date  :  March 3, 2027', '2025-03-03', '2027-03-03');
});

test('addPeriod matches PHP calendar arithmetic', () => {
    assert.equal(ymd(addPeriod({y: 2025, m: 3, d: 15}, 2, 'years')), '2027-03-15');
    assert.equal(ymd(addPeriod({y: 2024, m: 2, d: 29}, 1, 'years')), '2025-03-01');
    assert.equal(ymd(addPeriod({y: 2025, m: 1, d: 31}, 6, 'months')), '2025-07-31');
    assert.equal(ymd(addPeriod({y: 2025, m: 11, d: 1}, 90, 'days')), '2026-01-30');
});
