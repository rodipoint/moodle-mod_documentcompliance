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
 * Find the issue and expiration dates in text read from a credential document.
 *
 * Pure functions with no browser or Moodle dependencies, so they can be unit tested
 * with Node (see tests/js/datefinder.test.mjs).
 *
 * @module     mod_documentcompliance/datefinder
 * @copyright  2026 Rodi Point Solutions LLC
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const MONTHS = {
    jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12,
};
const MON = '(jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?' +
    '|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)';

// Date patterns, in priority order. Later patterns skip text an earlier one already matched.
const PATTERNS = [
    // 2025-03-15, 2025/03/15.
    {re: /\b(\d{4})([-/.])(\d{1,2})\2(\d{1,2})\b/gi, parse: m => ({y: +m[1], m: +m[3], d: +m[4]})},
    // March 15, 2025 / Mar. 15th 2025.
    {re: new RegExp(`\\b${MON}\\.?\\s+(\\d{1,2})(?:st|nd|rd|th)?\\s*,?\\s+(\\d{4})\\b`, 'gi'),
        parse: m => ({y: +m[3], m: monthNum(m[1]), d: +m[2]})},
    // 15 March 2025 / 15th day of March, 2025 / 15-Mar-25.
    {re: new RegExp(`\\b(\\d{1,2})(?:st|nd|rd|th)?(?:\\s+(?:day\\s+)?of)?[\\s-]+${MON}\\.?\\s*,?[\\s-]+(\\d{4}|\\d{2})\\b`, 'gi'),
        parse: m => ({y: year(m[3]), m: monthNum(m[2]), d: +m[1]})},
    // 03/15/2025, 15.03.2025, 3/15/25 (two-digit years only with "/").
    {re: /\b(\d{1,2})([-/.])(\d{1,2})\2(\d{4}|\d{2})\b/gi, numeric: true,
        parse: m => (m[4].length === 2 && m[2] !== '/') ? null : {a: +m[1], b: +m[3], y: year(m[4])}},
    // March 2027 (no day).
    {re: new RegExp(`\\b${MON}\\.?,?\\s+(\\d{4})\\b`, 'gi'), parse: m => ({y: +m[2], m: monthNum(m[1]), monthOnly: true})},
    // 03/2027 (no day).
    {re: /\b(\d{1,2})[/-](\d{4})\b/gi, parse: m => ({y: +m[2], m: +m[1], monthOnly: true})},
];

// Labels. The label nearest a date decides what kind of date it is.
const EXPIRY_RE = new RegExp([
    String.raw`expir`, String.raw`\bexp\b`, String.raw`\bexp\.`, String.raw`valid\s*(?:until|thru|through|till|to)\b`,
    String.raw`good\s*(?:thru|through|until|till)\b`, String.raw`recert`, String.raw`renew`, String.raw`\bdue\b`,
    String.raw`\buntil\b`, String.raw`\bthrough\b`, String.raw`\bthru\b`, String.raw`\btill\b`, String.raw`end\s*date`,
].join('|'), 'gi');
const ISSUE_RE = new RegExp([
    String.raw`issue`, String.raw`completion`, String.raw`completed`, String.raw`\bcomplete\b`, String.raw`awarded`,
    String.raw`earned`, String.raw`certified`, String.raw`conferred`, String.raw`granted`, String.raw`effective`,
    String.raw`valid\s*from`, String.raw`\bfrom\b`, String.raw`start\s*date`,
    String.raw`(?:training|course|class|exam|test)\s*date`, String.raw`attended`, String.raw`presented`,
    String.raw`passed`, String.raw`achieved`, String.raw`\binitial\b`,
].join('|'), 'gi');
const GENERIC_RE = /\bdated?\b|\bon\b/gi;
// Dates that are never the issue or expiration date.
const NEGATIVE_RE = /birth|\bdob\b|\bborn\b|\bprint(?:ed)?\b|generated|downloaded|revis|\brev\b|\bversion\b|copyright|©/i;
// "01/01/2025 - 01/01/2027" and "01/01/2025 to 01/01/2027".
const RANGE_RE = /^\s*(?:-|–|—|to|thru|through|until|till)\s*$/i;

/**
 * Month number from a month name or abbreviation.
 *
 * @param {string} name
 * @returns {number}
 */
function monthNum(name) {
    return MONTHS[name.slice(0, 3).toLowerCase()];
}

/**
 * Four-digit year from a two- or four-digit year.
 *
 * @param {string} text
 * @returns {number}
 */
function year(text) {
    return text.length === 2 ? 2000 + Number(text) : Number(text);
}

/**
 * Number of days in a month.
 *
 * @param {number} y
 * @param {number} m 1-12
 * @returns {number}
 */
function daysInMonth(y, m) {
    return new Date(y, m, 0).getDate();
}

/**
 * Whether y/m/d is a real calendar date in a plausible range for a credential.
 *
 * @param {{y:number, m:number, d:number}} date
 * @returns {boolean}
 */
function isValid({y, m, d}) {
    return y >= 1950 && y <= 2100 && m >= 1 && m <= 12 && d >= 1 && d <= daysInMonth(y, m);
}

/**
 * Comparable number for a date.
 *
 * @param {{y:number, m:number, d:number}} date
 * @returns {number}
 */
function key({y, m, d}) {
    return y * 10000 + m * 100 + d;
}

/**
 * Add a validity period to a date using calendar arithmetic, matching PHP's DateTime::modify().
 *
 * @param {{y:number, m:number, d:number}} date
 * @param {number} period
 * @param {string} unit days, months or years
 * @returns {{y:number, m:number, d:number}}
 */
export function addPeriod({y, m, d}, period, unit) {
    const result = new Date(y, m - 1, d);
    if (unit === 'days') {
        result.setDate(result.getDate() + period);
    } else if (unit === 'months') {
        result.setMonth(result.getMonth() + period);
    } else {
        result.setFullYear(result.getFullYear() + period);
    }
    return {y: result.getFullYear(), m: result.getMonth() + 1, d: result.getDate()};
}

/**
 * Score a piece of label text: which kind of date it describes, and how close to the date the label is.
 *
 * @param {string} text Label text.
 * @param {boolean} nearEnd True when the label comes before the date (the closest label is at the end).
 * @returns {{kind: string|null, strong: boolean}}
 */
function classify(text, nearEnd = true) {
    const last = (re) => {
        let pos = -1;
        for (const m of text.matchAll(re)) {
            if (!nearEnd) {
                // The label follows the date, so the closest one is the first.
                return m.index;
            }
            pos = m.index + m[0].length;
        }
        return pos;
    };
    const expiry = last(EXPIRY_RE);
    const issue = last(ISSUE_RE);
    if (expiry !== -1 || issue !== -1) {
        let kind;
        if (expiry === -1) {
            kind = 'issue';
        } else if (issue === -1) {
            kind = 'expiry';
        } else if (nearEnd) {
            kind = expiry >= issue ? 'expiry' : 'issue';
        } else {
            kind = expiry <= issue ? 'expiry' : 'issue';
        }
        return {kind, strong: true};
    }
    if (last(GENERIC_RE) !== -1) {
        return {kind: 'issue', strong: false};
    }
    return {kind: null, strong: false};
}

/**
 * Label matches in a line, in order, for column layouts where labels sit on the line above the dates.
 *
 * @param {string} line
 * @returns {Array<{kind: string, pos: number}>}
 */
function labelsInLine(line) {
    const labels = [];
    for (const m of line.matchAll(EXPIRY_RE)) {
        labels.push({kind: 'expiry', pos: m.index, end: m.index + m[0].length});
    }
    for (const m of line.matchAll(ISSUE_RE)) {
        // Skip text already claimed by an expiry label.
        if (!labels.some(l => m.index < l.end && m.index + m[0].length > l.pos)) {
            labels.push({kind: 'issue', pos: m.index, end: m.index + m[0].length});
        }
    }
    return labels.sort((a, b) => a.pos - b.pos);
}

/**
 * Find all date candidates in one line.
 *
 * @param {string} line
 * @returns {Array<object>}
 */
function datesInLine(line) {
    const found = [];
    for (const pattern of PATTERNS) {
        pattern.re.lastIndex = 0;
        for (const m of line.matchAll(pattern.re)) {
            const start = m.index;
            const end = start + m[0].length;
            if (found.some(f => start < f.end && end > f.start)) {
                continue;
            }
            const parsed = pattern.parse(m);
            if (!parsed) {
                continue;
            }
            found.push({start, end, text: m[0], numeric: !!pattern.numeric, ...parsed});
        }
    }
    return found.sort((a, b) => a.start - b.start);
}

/**
 * Resolve day/month order for numeric dates such as 03/04/2025.
 *
 * A date with a part above 12 shows the document's order (15/03/2025 is day-first), and that order
 * is then used for the document's other numeric dates. Otherwise the site preference is used and the
 * date is flagged as ambiguous.
 *
 * @param {Array<object>} candidates
 * @param {boolean} dayFirst Site preference.
 * @returns {boolean} The order used.
 */
function resolveNumeric(candidates, dayFirst) {
    const numeric = candidates.filter(c => c.numeric);
    const dmy = numeric.some(c => c.a > 12 && c.b <= 12);
    const mdy = numeric.some(c => c.b > 12 && c.a <= 12);
    const order = dmy !== mdy ? dmy : dayFirst;
    for (const c of numeric) {
        if (c.a > 12 || c.b > 12) {
            [c.d, c.m] = c.a > 12 ? [c.a, c.b] : [c.b, c.a];
        } else {
            [c.d, c.m] = order ? [c.a, c.b] : [c.b, c.a];
            c.ambiguous = c.a !== c.b && dmy === mdy;
        }
    }
    return order;
}

/**
 * A label's kind with a weight: how much it outranks other labels for the same date.
 *
 * @param {{kind: string|null, strong: boolean}} label From classify().
 * @param {number} strongWeight Weight of a strong label.
 * @param {number} weakWeight Weight of a weak one.
 * @returns {{kind: string, weight: number}|null} Null when the text named no kind of date.
 */
function weighted(label, strongWeight, weakWeight) {
    if (!label.kind) {
        return null;
    }
    return {kind: label.kind, weight: label.strong ? strongWeight : weakWeight};
}

/**
 * The nearest non-empty line in the two lines above a line.
 *
 * @param {string[]} lines All lines.
 * @param {number} index Line index.
 * @returns {string} Empty when there is none.
 */
function lineAbove(lines, index) {
    for (let i = index - 1; i >= 0 && i >= index - 2; i--) {
        if (lines[i]) {
            return lines[i];
        }
    }
    return '';
}

/**
 * Every date in the text, each knowing its line and its neighbours on that line.
 *
 * @param {string[]} lines All lines.
 * @returns {object[]} Candidate dates.
 */
function collectCandidates(lines) {
    const candidates = [];
    lines.forEach((line, index) => {
        const dates = datesInLine(line);
        dates.forEach((date, i) => {
            date.line = index;
            date.indexInLine = i;
            date.lineDates = dates;
        });
        candidates.push(...dates);
    });
    return candidates;
}

/**
 * Label from the text just before the date on its own line, including a range such as "03/2025 - 03/2027".
 * A range also marks the date before it as the issue date.
 *
 * @param {object} c Candidate date.
 * @param {string} before Text between the previous date (or the line start) and this one.
 * @returns {{kind: string, weight: number}|null}
 */
function labelBefore(c, before) {
    const prevDate = c.lineDates[c.indexInLine - 1];
    if (prevDate && RANGE_RE.test(before)) {
        if (!prevDate.kind) {
            prevDate.kind = 'issue';
            prevDate.weight = 2;
        }
        return {kind: 'expiry', weight: 3};
    }
    return /[a-z]/i.test(before) ? weighted(classify(before), 3, 1) : null;
}

/**
 * Label from the line above, for column layouts: "Issue date   Expiration date" above "03/15/2025   03/15/2027".
 *
 * @param {object} c Candidate date.
 * @param {string} above The line above, or empty when the date's own line has words before it.
 * @returns {{kind: string, weight: number}|null}
 */
function labelAbove(c, above) {
    if (!above) {
        return null;
    }
    const labels = labelsInLine(above);
    if (labels.length && labels.length === c.lineDates.length) {
        return weighted({kind: labels[c.indexInLine].kind, strong: true}, 2, 1);
    }
    if (labels.length) {
        // Use the label sitting closest above the date.
        const nearest = labels.reduce((a, b) => (Math.abs(b.pos - c.start) < Math.abs(a.pos - c.start) ? b : a));
        return weighted({kind: nearest.kind, strong: true}, 2, 1);
    }
    return weighted(classify(above), 2, 1);
}

/**
 * Label from the line below, for signature-line layouts where the date stands alone above its label.
 *
 * @param {object} c Candidate date.
 * @param {string[]} lines All lines.
 * @returns {{kind: string, weight: number}|null}
 */
function labelBelow(c, lines) {
    const line = lines[c.line];
    if (c.lineDates.length !== 1 || /[a-z]/i.test(line.replace(c.text, ''))) {
        return null;
    }
    const below = c.line + 1 < lines.length ? lines[c.line + 1] : '';
    return weighted(classify(below, false), 1, 1);
}

/**
 * Check a candidate date and give it the kind its label names, if any.
 *
 * @param {object} c Candidate date; its kind and weight are set when a label is found.
 * @param {string[]} lines All lines.
 * @returns {boolean} False when the date is invalid or labelled as something else, such as a date of birth.
 */
function labelCandidate(c, lines) {
    // Month-only dates: an expiry runs to the end of the month, an issue date from the start.
    if (c.monthOnly) {
        c.d = 1;
    }
    if (!isValid(c)) {
        return false;
    }
    const line = lines[c.line];
    const prevDate = c.lineDates[c.indexInLine - 1];
    const nextDate = c.lineDates[c.indexInLine + 1];
    const before = line.slice(prevDate ? prevDate.end : 0, c.start);
    const after = line.slice(c.end, nextDate ? nextDate.start : c.end + 40);
    const above = /[a-z]/i.test(before) ? '' : lineAbove(lines, c.line);

    if (NEGATIVE_RE.test(before) || (above && NEGATIVE_RE.test(above) && c.lineDates.length === 1)) {
        return false;
    }
    const label = labelBefore(c, before)
        || labelAbove(c, above)
        || (/[a-z]/i.test(after) ? weighted(classify(after, false), 1, 1) : null)
        || labelBelow(c, lines);
    if (label && (!c.kind || label.weight > c.weight)) {
        c.kind = label.kind;
        c.weight = label.weight;
    }
    return true;
}

/**
 * Fill a missing issue or expiration date from the dates that have no label.
 *
 * @param {object|null} issue Labelled issue date.
 * @param {object|null} expiry Labelled expiration date.
 * @param {object[]} unlabeled Dates without a label, earliest first.
 * @returns {{issue: object|null, expiry: object|null, guessed: boolean}}
 */
function fillFromUnlabeled(issue, expiry, unlabeled) {
    if (!issue && !expiry && unlabeled.length) {
        // No labels: use the earliest date as the issue date and the latest as the expiration date.
        const last = unlabeled[unlabeled.length - 1];
        return {issue: unlabeled[0], expiry: key(last) > key(unlabeled[0]) ? last : null, guessed: true};
    }
    if (issue && !expiry) {
        const later = unlabeled.filter(c => key(c) > key(issue));
        if (later.length === 1) {
            return {issue, expiry: later[0], guessed: true};
        }
    } else if (expiry && !issue) {
        const earlier = unlabeled.filter(c => key(c) < key(expiry));
        if (earlier.length === 1) {
            return {issue: earlier[0], expiry, guessed: true};
        }
    }
    return {issue, expiry, guessed: false};
}

/**
 * Choose the issue and expiration dates from the usable candidates.
 *
 * @param {object[]} usable Valid candidates, labelled where possible.
 * @returns {{issue: object|null, expiry: object|null, guessed: boolean}}
 */
function chooseDates(usable) {
    const pick = (kind, preferLatest) => usable
        .filter(c => c.kind === kind)
        .sort((a, b) => (b.weight - a.weight) || (preferLatest ? key(b) - key(a) : key(a) - key(b)))[0] || null;

    const expiry = pick('expiry', true);
    let issue = pick('issue', false);
    if (issue && issue === expiry) {
        issue = null;
    }
    const unlabeled = usable.filter(c => !c.kind).sort((a, b) => key(a) - key(b));
    const chosen = fillFromUnlabeled(issue, expiry, unlabeled);
    if (chosen.issue && chosen.expiry && key(chosen.expiry) <= key(chosen.issue)) {
        // Labels contradict each other; keep the issue date and let the student enter the expiration date.
        chosen.expiry = null;
    }
    return chosen;
}

/**
 * A chosen date as returned to the caller.
 *
 * @param {object|null} c Candidate date.
 * @param {boolean} endOfMonth Whether a month-only date means its last day (expiry) rather than its first (issue).
 * @returns {object|null}
 */
function result(c, endOfMonth) {
    if (!c) {
        return null;
    }
    const d = c.monthOnly && endOfMonth ? daysInMonth(c.y, c.m) : c.d;
    return {y: c.y, m: c.m, d, ambiguous: !!c.ambiguous, monthOnly: !!c.monthOnly};
}

/**
 * Find the issue and expiration dates in a credential's text.
 *
 * @param {string} text Text read from the document (lines separated by newlines).
 * @param {{dayFirst?: boolean}} options dayFirst: read 03/04/2025 as 3 April when the document gives no clue.
 * @returns {{issue: object|null, expiry: object|null, guessed: boolean}}
 *   Each date is {y, m, d, ambiguous, monthOnly}. guessed is true when a date was picked without a label.
 */
export function findCredentialDates(text, {dayFirst = false} = {}) {
    const lines = String(text).split(/\r?\n/).map(l => l.replace(/\s+/g, ' ').trim());
    const candidates = collectCandidates(lines);
    resolveNumeric(candidates, dayFirst);
    // Labelling runs in line order: a range can mark the date before it as the issue date.
    const usable = candidates.filter(c => labelCandidate(c, lines));
    const {issue, expiry, guessed} = chooseDates(usable);
    return {issue: result(issue, false), expiry: result(expiry, true), guessed};
}
