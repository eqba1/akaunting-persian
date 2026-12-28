/**
 * Date-range contract for the dashboard picker: the only place where dates
 * are converted, validated or turned into a URL.
 *
 * Values are Gregorian ISO dates ('YYYY-MM-DD'), exactly what the server
 * reads from `start_date` / `end_date`. Calendars (Jalali or Gregorian) are
 * only a way of laying out and naming days. Internally a day is a Julian
 * Day Number, so month and year arithmetic never goes through the browser's
 * time zone.
 *
 * The Jalali arithmetic follows the published jalaali-js algorithm
 * (Borkowski's 2820-year cycle breaks); it is verified day by day against
 * that library and against the server's calendar in tests/e2e.
 */

const JALALI_BREAKS = [-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178];

const MIN_YEAR = 1900;
const MAX_YEAR = 2199;

/** Same limit as App\Utilities\DateRange::MAX_DAYS. */
export const MAX_DAYS = 3660;

const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

function div(a, b) {
    return ~~(a / b);
}

function mod(a, b) {
    return a - ~~(a / b) * b;
}

function jalCal(jy) {
    const gy = jy + 621;
    let leapJ = -14;
    let jp = JALALI_BREAKS[0];
    let jump = 0;

    if (jy < jp || jy >= JALALI_BREAKS[JALALI_BREAKS.length - 1]) {
        throw new RangeError('Jalali year out of range: ' + jy);
    }

    for (let i = 1; i < JALALI_BREAKS.length; i += 1) {
        const jm = JALALI_BREAKS[i];

        jump = jm - jp;

        if (jy < jm) {
            break;
        }

        leapJ = leapJ + div(jump, 33) * 8 + div(mod(jump, 33), 4);
        jp = jm;
    }

    let n = jy - jp;

    leapJ = leapJ + div(n, 33) * 8 + div(mod(n, 33) + 3, 4);

    if (mod(jump, 33) === 4 && jump - n === 4) {
        leapJ += 1;
    }

    const leapG = div(gy, 4) - div((div(gy, 100) + 1) * 3, 4) - 150;
    const march = 20 + leapJ - leapG;

    if (jump - n < 6) {
        n = n - jump + div(jump + 4, 33) * 33;
    }

    let leap = mod(mod(n + 1, 33) - 1, 4);

    if (leap === -1) {
        leap = 4;
    }

    return { leap, gy, march };
}

function gregorianToDay(gy, gm, gd) {
    let d = div((gy + div(gm - 8, 6) + 100100) * 1461, 4) + div(153 * mod(gm + 9, 12) + 2, 5) + gd - 34840408;

    d = d - div(div(gy + 100100 + div(gm - 8, 6), 100) * 3, 4) + 752;

    return d;
}

function dayToGregorian(jdn) {
    let j = 4 * jdn + 139361631;

    j = j + div(div(4 * jdn + 183187720, 146097) * 3, 4) * 4 - 3908;

    const i = div(mod(j, 1461), 4) * 5 + 308;
    const d = div(mod(i, 153), 5) + 1;
    const m = mod(div(i, 153), 12) + 1;
    const y = div(j, 1461) - 100100 + div(8 - m, 6);

    return { y, m, d };
}

function jalaliToDay(jy, jm, jd) {
    const r = jalCal(jy);

    return gregorianToDay(r.gy, 3, r.march) + (jm - 1) * 31 - div(jm, 7) * (jm - 7) + jd - 1;
}

function dayToJalali(jdn) {
    const gy = dayToGregorian(jdn).y;
    let jy = gy - 621;
    const r = jalCal(jy);
    let k = jdn - gregorianToDay(gy, 3, r.march);

    if (k >= 0) {
        if (k <= 185) {
            return { y: jy, m: 1 + div(k, 31), d: mod(k, 31) + 1 };
        }

        k -= 186;
    } else {
        jy -= 1;
        k += 179;

        if (r.leap === 1) {
            k += 1;
        }
    }

    return { y: jy, m: 7 + div(k, 30), d: mod(k, 30) + 1 };
}

function isGregorianLeap(y) {
    return (y % 4 === 0 && y % 100 !== 0) || y % 400 === 0;
}

export function isJalaliLeap(jy) {
    return jalCal(jy).leap === 0;
}

const calendars = {
    jalali: {
        name: 'jalali',
        // Saturday first.
        weekStart: 6,
        toDay: jalaliToDay,
        fromDay: dayToJalali,
        monthLength(y, m) {
            if (m <= 6) return 31;
            if (m <= 11) return 30;

            return isJalaliLeap(y) ? 30 : 29;
        },
    },
    gregorian: {
        name: 'gregorian',
        // Sunday first.
        weekStart: 0,
        toDay: gregorianToDay,
        fromDay: dayToGregorian,
        monthLength(y, m) {
            return [31, isGregorianLeap(y) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][m - 1];
        },
    },
};

export function calendar(name) {
    return calendars[name] || calendars.gregorian;
}

function pad(value, length = 2) {
    return String(value).padStart(length, '0');
}

/** A real Gregorian date in 'YYYY-MM-DD' within the supported years, else null. */
export function parseIso(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(typeof value === 'string' ? value : '');

    if (! match) {
        return null;
    }

    const y = Number(match[1]);
    const m = Number(match[2]);
    const d = Number(match[3]);

    if (y < MIN_YEAR || y > MAX_YEAR || m < 1 || m > 12 || d < 1 || d > calendars.gregorian.monthLength(y, m)) {
        return null;
    }

    return { y, m, d };
}

export function isoToDay(iso) {
    const g = parseIso(iso);

    return g ? gregorianToDay(g.y, g.m, g.d) : null;
}

export function dayToIso(jdn) {
    const g = dayToGregorian(jdn);

    return pad(g.y, 4) + '-' + pad(g.m) + '-' + pad(g.d);
}

/** 0 = Sunday … 6 = Saturday. */
export function weekday(jdn) {
    return mod(jdn + 1, 7);
}

/** Two ISO dates in either order → {start, end}; null unless both are valid and within MAX_DAYS. */
export function normalizeRange(a, b) {
    const first = isoToDay(a);
    const second = isoToDay(b);

    if (first === null || second === null) {
        return null;
    }

    const start = Math.min(first, second);
    const end = Math.max(first, second);

    if (end - start + 1 > MAX_DAYS) {
        return null;
    }

    return { start: dayToIso(start), end: dayToIso(end) };
}

/** True only for an already ordered, complete, valid range. */
export function isValidRange(range) {
    if (! range || isoToDay(range.start) === null || isoToDay(range.end) === null) {
        return false;
    }

    const normalized = normalizeRange(range.start, range.end);

    return !! normalized && normalized.start === range.start && normalized.end === range.end;
}

export function rangeLength(range) {
    return isValidRange(range) ? isoToDay(range.end) - isoToDay(range.start) + 1 : 0;
}

/**
 * The dashboard URL for a range. `null` means "no custom range" (the server
 * default). An invalid range throws: it must never be sent.
 */
export function buildRangeUrl(base, range) {
    const url = new URL(base, window.location.origin);

    url.searchParams.delete('start_date');
    url.searchParams.delete('end_date');

    if (range !== null) {
        if (! isValidRange(range)) {
            throw new RangeError('Refusing to build a URL for an invalid date range');
        }

        url.searchParams.set('start_date', range.start);
        url.searchParams.set('end_date', range.end);
    }

    return url.toString();
}

export function toPersianDigits(text) {
    return String(text).replace(/\d/g, (digit) => PERSIAN_DIGITS[Number(digit)]);
}

/** Calendar parts of an ISO date: {y, m, d} in the given calendar. */
export function partsOf(iso, calendarName) {
    const jdn = isoToDay(iso);

    return jdn === null ? null : calendar(calendarName).fromDay(jdn);
}

/** 'YYYY/MM/DD' in the given calendar, optionally with Persian digits. */
export function formatIso(iso, calendarName, persianDigits = false) {
    const p = partsOf(iso, calendarName);

    if (! p) {
        return '';
    }

    const text = pad(p.y, 4) + '/' + pad(p.m) + '/' + pad(p.d);

    return persianDigits ? toPersianDigits(text) : text;
}

/**
 * Weeks of a calendar month: arrays of 7 cells, each null (padding) or
 * {iso, day}. The first column is the calendar's week start.
 */
export function monthGrid(calendarName, y, m) {
    const cal = calendar(calendarName);
    const first = cal.toDay(y, m, 1);
    const length = cal.monthLength(y, m);
    const offset = mod(weekday(first) - cal.weekStart + 7, 7);
    const cells = [];

    for (let i = 0; i < offset; i += 1) {
        cells.push(null);
    }

    for (let d = 1; d <= length; d += 1) {
        cells.push({ iso: dayToIso(first + d - 1), day: d });
    }

    while (cells.length % 7 !== 0) {
        cells.push(null);
    }

    const weeks = [];

    for (let i = 0; i < cells.length; i += 7) {
        weeks.push(cells.slice(i, i + 7));
    }

    return weeks;
}

/** Month {y, m} moved by `delta` months in the given calendar. */
export function addMonths(y, m, delta) {
    const index = y * 12 + (m - 1) + delta;

    return { y: Math.floor(index / 12), m: mod(index, 12) + 1 };
}
