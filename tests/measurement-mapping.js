'use strict';

const assert = require('node:assert/strict');

global.window = {};

require('../js/measurement-mapping.js');

const mapping = window.VSMMeasurementMapping;

let passed = 0;
let failed = 0;

function check(label, test) {
    try {
        test();
        console.log('[PASS]', label);
        passed++;
    } catch (error) {
        console.error('[FAIL]', label, error.message);
        failed++;
    }
}

const venus = 'N/test/battery/0';
const lighting = 'home/battery/lights_shunt/state';

check('Automatic Venus OS profile', () => {
    assert.equal(mapping.defaultProfile(venus), 'venus');
});

check('Automatic generic MQTT profile', () => {
    assert.equal(mapping.defaultProfile(lighting), 'generic');
});

const venusTests = [
    ['ProductName', '', 1, 'json_text', false],
    ['FirmwareVersion', '', 1, 'json_text', false],
    ['Dc/0/Voltage', 'V', 1, 'json_value', true],
    ['Dc/0/Current', 'A', 1, 'json_value', true],
    ['Dc/0/Power', 'W', 1, 'json_value', true],
    ['Soc', '%', 1, 'json_value', true],
    ['TimeToGo', 'h', 1 / 3600, 'json_value', true],
    ['ConsumedAmphours', 'Ah', 1, 'json_value', true]
];

for (const [field, unit, scale, format, recommended] of venusTests) {
    check('Venus OS ' + field, () => {
        const result = mapping.suggest(
            venus + '/' + field,
            'venus',
            '/value'
        );

        assert.equal(result.unit, unit);
        assert.equal(result.scale, scale);
        assert.equal(result.format, format);
        assert.equal(result.recommended, recommended);
        assert.equal(result.confident, true);
    });
}

const lightingTests = [
    ['voltage', 'V', true],
    ['current', 'A', true],
    ['power', 'W', true],
    ['soc', '%', true],
    ['consumed_ah', 'Ah', true],
    ['time_remaining', 'h', true],
    ['time_remaining_minutes', 'min', false]
];

for (const [field, unit, recommended] of lightingTests) {
    check('JSON battery ' + field, () => {
        const result = mapping.suggest(
            lighting,
            'generic',
            '/' + field,
            'json_value'
        );

        assert.equal(result.unit, unit);
        assert.equal(result.scale, 1);
        assert.equal(result.format, 'json_value');
        assert.equal(result.recommended, recommended);
        assert.equal(result.confident, true);
    });
}

check('Raw VE.Direct voltage scaling', () => {
    const result = mapping.suggest(
        'victron/shunt/v',
        'vedirect_raw'
    );

    assert.equal(result.unit, 'V');
    assert.equal(result.scale, 0.001);
});

check('Converted VE.Direct voltage scaling', () => {
    const result = mapping.suggest(
        'victron/shunt/v',
        'vedirect_converted'
    );

    assert.equal(result.unit, 'V');
    assert.equal(result.scale, 1);
});

check('Generic grid power mapping', () => {
    const result = mapping.suggest(
        'grid_meter/power',
        'generic'
    );

    assert.equal(result.unit, 'W');
    assert.equal(result.scale, 1);
    assert.equal(result.confident, true);
});

check('Unknown JSON text field', () => {
    const result = mapping.suggest(
        lighting,
        'generic',
        '/custom_status',
        'json_text'
    );

    assert.equal(result.format, 'json_text');
    assert.equal(result.confident, false);
    assert.equal(result.recommended, false);
});

console.log(`\n${passed} passed, ${failed} failed.`);

process.exitCode = failed ? 1 : 0;
