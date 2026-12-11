'use strict';

const assert = require('node:assert/strict');
const reports = require('../js/history-reports.js');

let passed = 0;

function check(name, actual, expected) {
    assert.deepEqual(actual, expected, name);
    passed++;
}

function rejects(name, operation) {
    assert.throws(operation, undefined, name);
    passed++;
}

const DAY = 86400;

const start = Date.UTC(2025, 0, 1) / 1000;
const end = Date.UTC(2026, 0, 1) / 1000;

function point(timestamp, count, average, delta = null) {
    return {
        timestamp,
        count,
        sum: count * average,
        min: average - 1,
        max: average + 1,
        counterDelta: delta,
        transitionCount: delta === null ? 0 : 1,
        resetCount: 0,
        gapCount: 0,
        unallocatedDelta: 0,
        coveredSeconds: delta === null ? 0 : 60
    };
}

check('Normal year length',
    (reports.yearRange(2025).end -
     reports.yearRange(2025).start) / DAY, 365);

check('Leap year length',
    (reports.yearRange(2024).end -
     reports.yearRange(2024).start) / DAY, 366);

check('Leap February',
    (reports.monthRange(2024, 2).end -
     reports.monthRange(2024, 2).start) / DAY, 29);

check('Normal February',
    (reports.monthRange(2025, 2).end -
     reports.monthRange(2025, 2).start) / DAY, 28);

check('December ends at next year',
    reports.monthRange(2025, 12).end, end);

rejects('Invalid month rejected',
    () => reports.monthRange(2025, 13));

rejects('Invalid year rejected',
    () => reports.yearRange(0));

const points = [
    point(start, 10, 10, 2),
    point(start + DAY, 2, 40, 3),
    point(start + 31 * DAY, 4, 20, 5)
];

let report = reports.annual(
    points, 2025, 'counter', end, end
);

check('Twelve monthly reports', report.months.length, 12);
check('Annual sample count', report.samples, 16);
check('Annual weighted average', report.average, 16.25);
check('Annual minimum', report.minimum, 9);
check('Annual maximum', report.maximum, 41);
check('Annual counter change', report.counterDelta, 10);
check('January counter change', report.months[0].counterDelta, 5);
check('February counter change', report.months[1].counterDelta, 5);
check('March missing counter change', report.months[2].counterDelta, null);
check('March missing average', report.months[2].average, null);
check('Recorded days', report.recordedDays, 3);
check('Missing days', report.missingDays, 362);
check('Incomplete year identified', report.allDaysRecorded, false);
check('Counter transitions', report.transitions, 3);
check('Counter days', report.counterDays, 3);
check('Counter duration', report.coveredSeconds, 180);

report = reports.annual(points, 2025, 'gauge', end, end);

check('Gauge counter total unavailable', report.counterDelta, null);
check('Gauge weighted average', report.average, 16.25);

report = reports.annual([], 2025, 'counter', end, end);

check('Empty year samples', report.samples, 0);
check('Empty year average', report.average, null);
check('Empty year counter total', report.counterDelta, null);
check('Empty year missing days', report.missingDays, 365);

report = reports.annual(
    [point(start, 2, 100, 0)],
    2025, 'counter', end, end
);

check('Confirmed zero energy change', report.counterDelta, 0);

report = reports.annual(
    [point(start, 2, 100, null)],
    2025, 'counter', end, end
);

check('Unknown energy change remains null', report.counterDelta, null);

report = reports.annual(
    points.slice(0, 2),
    2025,
    'counter',
    start + 10 * DAY,
    start + 5 * DAY
);

check('Elapsed days', report.elapsedDays, 10);
check('Processed days', report.processedDays, 5);
check('Pending aggregation days', report.pendingDays, 5);
check('Missing processed days', report.missingDays, 3);
check('Current year unfinished', report.periodEnded, false);

report = reports.annual(
    [], 2025, 'counter', start + 10 * DAY, null
);

check('No aggregation progress', report.processedDays, 0);
check('All elapsed days pending', report.pendingDays, 10);

const fullYear = Array.from(
    {length: 365},
    (_, index) => point(start + index * DAY, 10, 20, 2)
);

const complete = reports.annual(
    fullYear, 2025, 'counter', end, end
);

check('Complete year recognised', complete.allDaysRecorded, true);
check('Complete annual energy', complete.counterDelta, 730);
check('Complete year missing days', complete.missingDays, 0);

const previous = {
    ...complete,
    counterDelta: 500
};

let comparison = reports.compare(
    complete, previous, 'counter'
);

check('Complete periods comparable', comparison.comparable, true);
check('Absolute annual change', comparison.absolute, 230);
check('Percentage annual change', comparison.percent, 46);

comparison = reports.compare(
    complete,
    {...previous, allDaysRecorded: false},
    'counter'
);

check('Incomplete comparison flagged', comparison.comparable, false);
check('Incomplete percentage withheld', comparison.percent, null);

comparison = reports.compare(
    complete,
    {...previous, gaps: 1},
    'counter'
);

check('Counter gaps prevent comparison', comparison.comparable, false);

comparison = reports.compare(
    complete,
    {...previous, resets: 1},
    'counter'
);

check('Counter resets prevent comparison', comparison.comparable, false);

check('Zero baseline absolute change',
    reports.difference(100, 0).absolute, 100);

check('Zero baseline percentage unavailable',
    reports.difference(100, 0).percent, null);

check('Missing baseline unavailable',
    reports.difference(100, null).absolute, null);

check('Negative baseline comparison',
    reports.difference(-5, -10).percent, 50);

rejects('Duplicate daily summary rejected',
    () => reports.annual(
        [points[0], points[0]],
        2025, 'counter', end, end
    ));

rejects('Unaligned daily summary rejected',
    () => reports.annual(
        [point(start + 1, 10, 20, 2)],
        2025, 'counter', end, end
    ));

console.log(`Historical reports: ${passed} passed, 0 failed.`);
