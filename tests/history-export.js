'use strict';

const assert = require('node:assert/strict');
const exporter = require('../js/history-export.js');
const reports = require('../js/history-reports.js');

let passed = 0;

function check(name, actual, expected) {
    assert.deepEqual(actual, expected, name);
    passed++;
}

check('Null value', exporter.cell(null), '');
check('Undefined value', exporter.cell(undefined), '');
check('NaN value', exporter.cell(NaN), '');
check('Infinity value', exporter.cell(Infinity), '');
check('Zero value', exporter.cell(0), '0');
check('Negative numeric value', exporter.cell(-12.5), '-12.5');
check('Positive numeric value', exporter.cell(26.75), '26.75');
check('Boolean true', exporter.cell(true), 'true');
check('Boolean false', exporter.cell(false), 'false');

check('Plain text',
    exporter.cell('Battery voltage'), '"Battery voltage"');

check('Comma escaping',
    exporter.cell('Battery, main'), '"Battery, main"');

check('Quote escaping',
    exporter.cell('Battery "main"'), '"Battery ""main"""');

check('Newline escaping',
    exporter.cell('Main\nBattery'), '"Main\nBattery"');

check('Equals formula protection',
    exporter.cell('=1+1'), '"\'=1+1"');

check('Plus formula protection',
    exporter.cell('+1+1'), '"\'+1+1"');

check('Minus formula protection',
    exporter.cell('-1+1'), '"\'-1+1"');

check('At formula protection',
    exporter.cell('@SUM(A1)'), '"\'@SUM(A1)"');

check('Leading whitespace formula protection',
    exporter.cell('  =1+1'), '"\'  =1+1"');

check('Leading tab protection',
    exporter.cell('\t=1+1'), '"\'\t=1+1"');

check('Leading newline protection',
    exporter.cell('\n=1+1'), '"\'\n=1+1"');

check('Unicode preserved',
    exporter.cell('Temperature °C'), '"Temperature °C"');

check('CSV line endings',
    exporter.csv([['A', 'B'], [1, 2]]),
    '"A","B"\r\n1,2\r\n');

check('Missing value remains empty',
    exporter.csv([[1, null, 0]]),
    '1,,0\r\n');

check('UTC timestamp',
    exporter.timestamp(1767225600),
    '2026-01-01T00:00:00.000Z');

check('Missing timestamp',
    exporter.timestamp(null), '');

check('Safe filename',
    exporter.filename(['victron', 'Main / Battery', 2026]),
    'victron-Main-Battery-2026.csv');

check('Filename length bounded',
    exporter.filename(['a'.repeat(300)]).length, 184);

const metric = {
    id: 7,
    device: 'Main battery',
    label: 'Voltage',
    unit: 'V',
    metric_kind: 'gauge'
};

let content = exporter.history({
    metric,
    resolution: 'raw',
    points: [
        {timestamp: 1767225600, value: 26.75},
        {timestamp: 1767225660, value: -12.5}
    ]
});

check('Raw export row count',
    content.trimEnd().split('\r\n').length, 3);

check('Raw export contains exact value',
    content.includes(',26.75\r\n'), true);

check('Negative reading preserved',
    content.includes(',-12.5\r\n'), true);

check('Raw export includes metric ID',
    content.includes('7,"Main battery"'), true);

content = exporter.history({
    metric,
    resolution: 'raw',
    points: []
});

check('Empty export contains header only',
    content.trimEnd().split('\r\n').length, 1);

const point = {
    timestamp: 1767225600,
    count: 10,
    min: 20,
    max: 30,
    average: 25,
    sum: 250,
    first: 20,
    last: 30,
    firstAt: 1767225600,
    lastAt: 1767226140,
    counterDelta: null,
    resetCount: 0,
    gapCount: 0,
    coveredSeconds: 0,
    transitionCount: 0,
    unallocatedDelta: null
};

content = exporter.history({
    metric,
    resolution: 'hourly',
    points: [point]
});

check('Summary export contains average column',
    content.includes('"Average"'), true);

check('Summary export contains coverage column',
    content.includes('"Covered seconds"'), true);

check('Summary export contains counter delta column',
    content.includes('"Counter delta"'), true);

check('Summary export preserves numeric statistics',
    content.includes(',10,20,30,25,250,20,30,'), true);

check('Unknown counter delta remains blank',
    content.endsWith(',,0,0,0,0,\r\n'), true);

const current = reports.annual(
    [point],
    2026,
    'gauge',
    1798761600,
    1798761600
);

const baseline = reports.annual(
    [],
    2025,
    'gauge',
    1798761600,
    1798761600
);

content = exporter.report(current, baseline, metric);

check('Report contains 26 data rows',
    content.trimEnd().split('\r\n').length, 27);

check('Current annual report included',
    content.includes('2026,"Annual"'), true);

check('Previous annual report included',
    content.includes('2025,"Annual"'), true);

check('January report included',
    content.includes('2026,"01"'), true);

check('December report included',
    content.includes('2025,"12"'), true);

check('Missing days exported',
    content.includes('"Missing days"'), true);

check('Pending days exported',
    content.includes('"Pending days"'), true);

check('Calendar coverage exported',
    content.includes('"All calendar days recorded"'), true);

console.log(`Historical CSV export: ${passed} passed, 0 failed.`);
