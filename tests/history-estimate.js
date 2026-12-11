'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

let passed = 0;
let requests = 0;
let failRequest = false;

let configuration = {
    success: true,
    measurements: 34,
    mode: 'realtime'
};

class Element {

    constructor() {
        this.dataset = {};
        this.listeners = {};
        this.value = '';
        this.checked = false;
        this.disabled = false;
        this.hidden = false;
        this.textContent = '';
    }

    addEventListener(name, callback) {
        (this.listeners[name] ??= []).push(callback);
    }

    async emit(name) {
        for (const callback of this.listeners[name] || []) {
            await callback();
        }
    }
}

const elements = new Map();

function get(id) {
    if (!elements.has(id)) {
        elements.set(id, new Element());
    }

    return elements.get(id);
}

const document = new Element();

document.readyState = 'complete';
document.getElementById = get;

const context = {
    document,
    Intl,
    OC: {
        requestToken: 'test-token',
        generateUrl: path => path
    },
    fetch: async () => {

        requests++;

        if (failRequest) {
            throw new Error('Simulated network failure');
        }

        const data = { ...configuration };

        return {
            ok: true,
            json: async () => data
        };
    }
};

const form = get('vsm-history-form');

const content = get('vsm-estimate-content');

const fields = get('vsm-history-fields');

const refresh = get('vsm-estimate-refresh');

const format = value =>
    new Intl.NumberFormat().format(value);

function check(name, actual, expected) {

    assert.deepEqual(actual, expected, name);

    passed++;

    console.log('[PASS] ' + name);
}

function text(key) {
    return get('vsm-estimate-' + key).textContent;
}

function set(key, value) {
    get('vsm-history-' + key).value = String(value);
}

function settle() {
    return new Promise(resolve => setImmediate(resolve));
}

async function main() {

    get('vsm-history-enabled').checked = true;

    set('interval', 60);
    set('raw', 30);
    set('hourly', 365);
    set('daily', 0);

    vm.runInNewContext(
        fs.readFileSync(
            'js/history-estimate.js',
            'utf8'
        ),
        context
    );

    await settle();

    check('Initial estimator request', requests, 1);

    check('Estimator content visible',
        content.hidden, false);

    check('Eligible measurement count',
        text('measurements'), format(34));

    check('Real-time collection mode',
        text('mode'), 'Real-time');

    check('Default effective interval',
        text('interval'), '60 seconds');

    check('Default daily raw estimate',
        text('raw-day'), format(48960));

    check('Default retained raw estimate',
        text('raw-total'), format(1468800));

    check('Default retained hourly estimate',
        text('hourly-total'), format(297840));

    check('Annual daily summaries',
        text('daily-year'), format(12410));

    check('Indefinite daily retention',
        text('daily-total'), 'Indefinite');

    set('interval', 5);

    await form.emit('change');

    check('Five-second daily raw estimate',
        text('raw-day'), format(587520));

    check('Five-second retained raw estimate',
        text('raw-total'), format(17625600));

    check('Short interval warning',
        text('note').includes('substantial'), true);

    check('Local changes require no API request',
        requests, 1);

    set('raw', 10);

    await form.emit('input');

    check('Raw retention updates immediately',
        text('raw-total'), format(5875200));

    set('hourly', 30);

    await form.emit('input');

    check('Hourly retention updates immediately',
        text('hourly-total'), format(24480));

    set('daily', 365);

    await form.emit('input');

    check('Finite daily retention',
        text('daily-total'), format(12410) + ' rows');

    get('vsm-history-enabled').checked = false;

    await form.emit('change');

    check('Disabled recording produces no raw rows',
        text('raw-day'), format(0));

    check('Disabled recording produces no hourly rows',
        text('hourly-total'), format(0));

    check('Disabled recording produces no daily rows',
        text('daily-year'), format(0));

    check('Disabled recording preserves measurement count',
        text('measurements'), format(34));

    check('Disabled recording explains existing history',
        text('note').includes('preserved'), true);

    get('vsm-history-enabled').checked = true;

    set('raw', 30);
    set('hourly', 365);
    set('daily', 0);
    set('interval', 60);

    configuration.mode = 'standard';

    await document.emit('vsm:collection-saved');

    check('Collection save refreshes estimate',
        requests, 2);

    check('Standard collection mode',
        text('mode'), 'Standard');

    check('Standard effective interval',
        text('interval'), '300 seconds');

    check('Standard daily raw estimate',
        text('raw-day'), format(9792));

    check('Standard cron assumption explained',
        text('note').includes('five-minute'), true);

    set('interval', 900);

    await form.emit('change');

    check('Longer standard recording interval respected',
        text('interval'), '900 seconds');

    check('Fifteen-minute daily raw estimate',
        text('raw-day'), format(3264));

    configuration.measurements = 40;

    await document.emit('vsm:devices-saved');

    check('Device save refreshes estimate',
        requests, 3);

    check('Updated measurement count',
        text('measurements'), format(40));

    check('Updated daily raw estimate',
        text('raw-day'), format(3840));

    set('raw', 366);

    await form.emit('input');

    check('Invalid retention hides estimate',
        content.hidden, true);

    set('raw', 30);

    await form.emit('input');

    check('Valid retention restores estimate',
        content.hidden, false);

    set('daily', '');

    await form.emit('input');

    check('Empty daily retention rejected',
        content.hidden, true);

    set('daily', 0);

    await form.emit('input');

    check('Indefinite daily retention restored',
        content.hidden, false);

    fields.disabled = true;

    await document.emit('vsm:history-settings-updated');

    check('Unavailable historical settings hide estimate',
        content.hidden, true);

    fields.disabled = false;

    await document.emit('vsm:history-settings-updated');

    check('Available historical settings restore estimate',
        content.hidden, false);

    failRequest = true;

    await refresh.emit('click');

    check('Network failure hides stale estimate',
        content.hidden, true);

    check('Network failure permits retry',
        refresh.disabled, false);

    check('Network failure displays message',
        text('status').includes('Unable to load'), true);

    failRequest = false;

    await refresh.emit('click');

    check('Manual refresh recovers after network failure',
        content.hidden, false);

    configuration.measurements = -1;

    await refresh.emit('click');

    check('Invalid server measurement count rejected',
        content.hidden, true);

    configuration.measurements = 0;

    await refresh.emit('click');

    check('Zero measurements accepted',
        content.hidden, false);

    check('Zero measurements produce zero rows',
        text('raw-day'), format(0));

    configuration.mode = 'invalid';

    await refresh.emit('click');

    check('Invalid collection mode rejected',
        content.hidden, true);

    configuration.mode = 'realtime';
    configuration.measurements = 34;

    await refresh.emit('click');

    check('Valid configuration restores estimate',
        content.hidden, false);

    console.log(`\n${passed} passed, 0 failed.`);
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
