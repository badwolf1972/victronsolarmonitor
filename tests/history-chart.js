'use strict';

const assert = require('node:assert/strict');
const chart = require('../js/history-chart.js');

let passed = 0;

function check(name, actual, expected) {
    assert.deepEqual(actual, expected, name);
    passed++;
}

function rejects(name, operation) {
    assert.throws(operation, undefined, name);
    passed++;
}

const raw = [
    {timestamp: 100, value: -20},
    {timestamp: 160, value: 0},
    {timestamp: 220, value: 50},
    {timestamp: 280, value: null}
];

let stats = chart.statistics(raw, 'raw');

check('Raw sample count', stats.count, 3);
check('Negative minimum', stats.minimum, -20);
check('Raw maximum', stats.maximum, 50);
check('Raw average', stats.average, 10);
check('Raw counter delta unavailable', stats.counterDelta, null);

stats = chart.statistics([], 'raw');

check('Empty sample count', stats.count, 0);
check('Empty minimum', stats.minimum, null);
check('Empty maximum', stats.maximum, null);
check('Empty average', stats.average, null);
check('Empty counter delta', stats.counterDelta, null);

const summaries = [
    {
        timestamp: 3600,
        count: 10,
        sum: 100,
        min: 5,
        max: 15,
        average: 10,
        last: 12,
        counterDelta: 2,
        transitionCount: 9,
        resetCount: 0,
        gapCount: 0,
        unallocatedDelta: 0,
        coveredSeconds: 540
    },
    {
        timestamp: 7200,
        count: 2,
        sum: 80,
        min: 30,
        max: 50,
        average: 40,
        last: 50,
        counterDelta: 3,
        transitionCount: 1,
        resetCount: 1,
        gapCount: 2,
        unallocatedDelta: 7,
        coveredSeconds: 60
    }
];

stats = chart.statistics(summaries, 'hourly');

check('Combined sample count', stats.count, 12);
check('Sample-weighted average', stats.average, 15);
check('Combined minimum', stats.minimum, 5);
check('Combined maximum', stats.maximum, 50);
check('Counter delta total', stats.counterDelta, 5);
check('Counter transitions', stats.transitions, 10);
check('Counter resets', stats.resets, 1);
check('Counter gaps', stats.gaps, 2);
check('Unallocated change', stats.unallocated, 7);
check('Counter coverage duration', stats.coveredSeconds, 600);

stats = chart.statistics(summaries, 'daily');

check('Daily weighted average', stats.average, 15);
check('Daily counter total', stats.counterDelta, 5);

stats = chart.statistics([
    {
        count: 1,
        sum: 100,
        min: 100,
        max: 100,
        counterDelta: null,
        transitionCount: 0
    }
], 'hourly');

check('Unknown counter change is not zero',
    stats.counterDelta, null);

stats = chart.statistics([
    {
        count: 2,
        sum: 200,
        min: 100,
        max: 100,
        counterDelta: 0,
        transitionCount: 1
    }
], 'hourly');

check('Confirmed zero counter change',
    stats.counterDelta, 0);

let lines = chart.series(raw, 'raw', 'average');

check('Raw graph series count', lines.length, 1);
check('Raw negative reading', lines[0].points[0].value, -20);
check('Raw zero preserved', lines[0].points[1].value, 0);
check('Raw missing reading', lines[0].points[3].value, null);

lines = chart.series(summaries, 'hourly', 'range');

check('Range graph has two lines', lines.length, 2);
check('Minimum graph values',
    lines[0].points.map(p => p.value), [5, 30]);
check('Maximum graph values',
    lines[1].points.map(p => p.value), [15, 50]);

lines = chart.series(summaries, 'hourly', 'average');

check('Average graph values',
    lines[0].points.map(p => p.value), [10, 40]);

lines = chart.series(summaries, 'hourly', 'last');

check('Last reading graph values',
    lines[0].points.map(p => p.value), [12, 50]);

lines = chart.series(summaries, 'hourly', 'counterDelta');

check('Counter graph values',
    lines[0].points.map(p => p.value), [2, 3]);

const gaps = [
    {timestamp: 100, value: 10},
    {timestamp: 160, value: 11},
    {timestamp: 220, value: null},
    {timestamp: 280, value: 12},
    {timestamp: 4000, value: 13}
];

let segments = chart.segments(gaps, 1800);

check('Missing values split graph lines', segments.length, 3);
check('First segment length', segments[0].length, 2);
check('Second segment length', segments[1].length, 1);
check('Long gap splits graph', segments[2].length, 1);

check('Empty graph segments', chart.segments([], 3600), []);

segments = chart.segments([
    {timestamp: 3600, value: 1},
    {timestamp: 7200, value: 2},
    {timestamp: 14400, value: 3}
], 3600);

check('Missing hourly bucket breaks line', segments.length, 2);

segments = chart.segments([
    {timestamp: 86400, value: 1},
    {timestamp: 172800, value: 2},
    {timestamp: 345600, value: 3}
], 86400);

check('Missing daily bucket breaks line', segments.length, 2);

check('Empty graph bounds', chart.bounds([]), null);

check('All missing graph bounds',
    chart.bounds([{points: [{value: null}]}]), null);

check('Constant zero graph bounds',
    chart.bounds([{points: [{value: 0}]}]),
    {minimum: -0.01, maximum: 0.01});

check('Constant positive graph bounds',
    chart.bounds([{points: [{value: 100}]}]),
    {minimum: 95, maximum: 105});

check('Constant negative graph bounds',
    chart.bounds([{points: [{value: -100}]}]),
    {minimum: -105, maximum: -95});

check('Mixed graph bounds',
    chart.bounds([{points: [{value: -20}, {value: 20}]}]),
    {minimum: -22, maximum: 22});

let range = chart.dateRange('2026-12-11', '2026-12-11');

check('Single day inclusive selection',
    range.end - range.start, 86400);

check('UTC start alignment', range.start % 86400, 0);
check('UTC end alignment', range.end % 86400, 0);

range = chart.dateRange('2026-12-01', '2026-12-07');

check('Seven day inclusive selection',
    range.end - range.start, 7 * 86400);

range = chart.dateRange('2024-02-28', '2024-03-01');

check('Leap year date range',
    range.end - range.start, 3 * 86400);

range = chart.dateRange('2026-03-28', '2026-03-30');

check('UTC range unaffected by daylight saving',
    range.end - range.start, 3 * 86400);

rejects('Reversed dates rejected',
    () => chart.dateRange('2026-12-11', '2026-12-09'));

rejects('Invalid dates rejected',
    () => chart.dateRange('invalid', '2026-12-11'));

rejects('Empty dates rejected',
    () => chart.dateRange('', ''));

console.log(`Historical chart: ${passed} passed, 0 failed.`);
