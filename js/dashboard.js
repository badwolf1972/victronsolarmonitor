(function () {
    'use strict';

    function init() {

        const status = document.getElementById(
            'vsm-dashboard-status'
        );

        const container = document.getElementById(
            'vsm-dashboard-devices'
        );

        if (!status || !container) {
            return;
        }

        let busy = false;

        function element(tag, className, text) {

            const node = document.createElement(tag);

            if (className) {
                node.className = className;
            }

            if (text !== undefined) {
                node.textContent = text;
            }

            return node;
        }

        function formatValue(value) {

            if (value === null || value === undefined) {
                return '--';
            }

            if (typeof value === 'number') {
                return value.toLocaleString(undefined, {
                    maximumFractionDigits: 6
                });
            }

            return String(value);
        }

        function formatAge(seconds) {

            if (seconds === null) {
                return 'Awaiting data';
            }

            if (seconds < 60) {
                return seconds + 's ago';
            }

            if (seconds < 3600) {
                return Math.floor(seconds / 60) + 'm ago';
            }

            return Math.floor(seconds / 3600) + 'h ago';
        }

        function measurementKey(device, measurement) {

            const jsonPath = measurement.jsonPath || '';

            if (jsonPath && jsonPath !== '/value') {
                return jsonPath.split('/').pop()
                    .replace(/~1/g, '/')
                    .replace(/~0/g, '~')
                    .toLowerCase();
            }

            const topic = measurement.topic || '';
            const prefix = (device.prefix || '') + '/';

            return topic.startsWith(prefix)
                ? topic.slice(prefix.length).toLowerCase()
                : topic.toLowerCase();
        }

        function measurementGroup(device, measurement) {
            const key = measurementKey(device, measurement);
            const veDirect = [
                'vedirect_raw',
                'vedirect_converted'
            ].includes(device.profile);

            if (
                (veDirect && /^h(20|21|22|23)$/.test(key)) ||
                /^(yield_today_kwh|yield_yesterday_kwh)$/.test(key) ||
                key.startsWith('history/daily/')
            ) {
                return 'daily';
            }

            if (
                (veDirect && /^h[0-9]+$/.test(key)) ||
                /^(energy_charged_kwh|energy_discharged_kwh|yield_total_kwh)$/.test(key)
            ) {
                return 'lifetime';
            }

            return 'live';
        }

        function measurementPriority(device, measurement) {
            const key = measurementKey(device, measurement);

            const priorities = [
                ['ppv', 'yield/power', 'pv_power_w'],
                ['soc', 'soc_percent', 'soc_pct'],
                ['cs', 'state'],
                ['p', 'dc/0/power', 'battery_power_w', 'power'],
                ['power_in_watts'],
                ['power_out_watts'],
                ['ttg', 'timetogo', 'time_remaining', 'time_remaining_minutes'],
                ['vpv', 'pv/v', 'pv_voltage_v'],
                ['v', 'dc/0/voltage', 'battery_voltage_v', 'voltage'],
                ['i', 'dc/0/current', 'battery_current_a', 'current'],
                ['t', 'dc/0/temperature'],
                ['mppt'],
                ['err', 'alarm'],
                ['load'],
                ['h20', 'yield_today_kwh', 'history/daily/0/yield'],
                ['h21'],
                ['h22', 'yield_yesterday_kwh', 'history/daily/1/yield'],
                ['h23'],
                ['h19', 'yield_total_kwh'],
                ['h4']
            ];

            const rank = priorities.findIndex(
                keys => keys.includes(key)
            );

            return rank === -1 ? 100 : rank;
        }

        function batteryState(device) {
            const current = device.measurements.find(m =>
                ['i', 'dc/0/current', 'battery_current_a', 'current']
                    .includes(measurementKey(device, m)) &&
                m.unit === 'A' &&
                m.status === 'fresh' &&
                typeof m.value === 'number' &&
                Number.isFinite(m.value)
            );

            const hasSoc = device.measurements.some(m =>
                ['soc', 'soc_percent', 'soc_pct']
                    .includes(measurementKey(device, m))
            );

            if (!current || !hasSoc) {
                return null;
            }

            if (current.value > 0.1) {
                return {
                    label: 'Charging',
                    state: 'charging'
                };
            }

            if (current.value < -0.1) {
                return {
                    label: 'Discharging',
                    state: 'discharging'
                };
            }

            return {
                label: 'Idle',
                state: 'idle'
            };
        }

        function appendMeasurementGroups(panel, device) {
            const groups = [
                ['live', 'Live measurements'],
                ['daily', 'Daily statistics'],
                ['lifetime', 'Lifetime statistics']
            ];

            for (const [group, label] of groups) {
                const measurements = device.measurements
                    .filter(m => measurementGroup(device, m) === group)
                    .sort((a, b) =>
                        measurementPriority(device, a) -
                        measurementPriority(device, b)
                    );

                if (!measurements.length) {
                    continue;
                }

                const section = element(
                    'div',
                    'vsm-measurement-group'
                );

                section.appendChild(element(
                    'h3',
                    'vsm-group-heading',
                    label
                ));

                const grid = element('div', 'vsm-grid');

                for (const measurement of measurements) {
                    grid.appendChild(
                        measurementCard(measurement, device)
                    );
                }

                section.appendChild(grid);
                panel.appendChild(section);
            }
        }

        function measurementCard(measurement, device) {

            const card = element(
                'div',
                'vsm-measurement vsm-reading-' +
                    measurement.status
            );

            card.appendChild(element(
                'div',
                'vsm-measurement-label',
                measurement.label
            ));

            let displayValue = formatValue(measurement.value);
            let displayUnit = measurement.unit;

            const key = measurementKey(device, measurement);

            const veDirect = [
                'vedirect_raw',
                'vedirect_converted'
            ].includes(device.profile);

            if (
                measurementGroup(device, measurement) === 'lifetime' &&
                measurement.unit === 'kWh' &&
                typeof measurement.value === 'number' &&
                Number.isFinite(measurement.value)
            ) {
                displayValue = measurement.value.toLocaleString(
                    undefined,
                    {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    }
                );
            }

            if (
                (
                    ['ttg', 'timetogo', 'time_remaining', 'time_remaining_minutes'].includes(key) ||
                    (veDirect && key === 'h9')
                ) &&
                typeof measurement.value === 'number' &&
                Number.isFinite(measurement.value) &&
                measurement.value >= 0 &&
                ['min', 'h'].includes(measurement.unit)
            ) {
                const minutes = Math.round(
                    measurement.value *
                    (measurement.unit === 'h' ? 60 : 1)
                );

                const hours = Math.floor(minutes / 60);
                const remainder = minutes % 60;

                displayValue = hours > 0
                    ? hours + 'h ' + remainder + 'm'
                    : remainder + 'm';

                displayUnit = '';
            }

            const value = element(
                'div',
                'vsm-measurement-value',
                displayValue
            );

            if (
                displayUnit &&
                measurement.value !== null
            ) {
                value.appendChild(element(
                    'span',
                    'vsm-measurement-unit',
                    ' ' + displayUnit
                ));
            }

            card.appendChild(value);

            if (
                measurement.unit === '%' &&
                typeof measurement.value === 'number' &&
                measurement.value >= 0 &&
                measurement.value <= 100
            ) {

                const track = element(
                    'div',
                    'vsm-charge-track'
                );

                const fill = element(
                    'div',
                    'vsm-charge-fill'
                );

                fill.style.width = measurement.value + '%';

                track.appendChild(fill);
                card.appendChild(track);
            }

            const labels = {
                fresh: 'Received ' + formatAge(measurement.age),
                stale: 'Stale · ' + formatAge(measurement.age),
                retained: 'Retained MQTT value · age unknown',
                waiting: 'Awaiting MQTT data',
                unavailable: 'Unavailable'
            };

            card.appendChild(element(
                'div',
                'vsm-measurement-status',
                labels[measurement.status] || 'Unknown'
            ));

            return card;
        }

        function energyOverview(data) {
            const panel = element(
                'section',
                'vsm-device-panel vsm-energy-overview'
            );

            panel.appendChild(element(
                'h2',
                'vsm-device-name',
                'Energy overview'
            ));

            const grid = element('div', 'vsm-grid');

            const metrics = [
                {
                    keys: ['ppv', 'yield/power', 'pv_power_w'],
                    unit: 'W',
                    label: 'Solar generation'
                },
                {
                    keys: [
                        'h20',
                        'yield_today_kwh',
                        'history/daily/0/yield'
                    ],
                    unit: 'kWh',
                    label: "Today's solar yield"
                },
                {
                    keys: ['soc', 'soc_percent', 'soc_pct'],
                    unit: '%',
                    label: 'Battery state of charge'
                },
                {
                    keys: ['ttg', 'timetogo', 'time_remaining', 'time_remaining_minutes'],
                    unit: ['min', 'h'],
                    label: 'Battery time remaining'
                },
                {
                    keys: [
                        'power',
                        'power_w',
                        'grid_power_w',
                        'ac/power'
                    ],
                    unit: 'W',
                    label: 'Grid power',
                    deviceType: 'grid meter'
                },
                {
                    keys: ['power'],
                    unit: 'W',
                    label: 'Battery power',
                    deviceType: 'battery monitor'
                },
                {
                    keys: ['power_in_watts'],
                    unit: 'W',
                    label: 'Battery charging power',
                    deviceType: 'battery monitor'
                },
                {
                    keys: ['power_out_watts'],
                    unit: 'W',
                    label: 'Battery discharging power',
                    deviceType: 'battery monitor'
                }
            ];

            for (const metric of metrics) {
                const matches = [];

                for (const device of data.devices) {
                    if (
                        metric.deviceType &&
                        String(device.type || '').trim().toLowerCase() !==
                            metric.deviceType
                    ) {
                        continue;
                    }

                    const units = Array.isArray(metric.unit)
                        ? metric.unit
                        : [metric.unit];

                    const measurement = device.measurements.find(m =>
                        metric.keys.includes(
                            measurementKey(device, m)
                        ) &&
                        units.includes(m.unit)
                    );

                    if (measurement) {
                        matches.push({device, measurement});
                    }
                }

                for (const {device, measurement} of matches) {
                    const label = matches.length > 1 ||
                        metric.deviceType === 'battery monitor' ||
                        metric.label.startsWith('Battery ')
                        ? metric.label + ' — ' + device.name
                        : metric.label;

                    grid.appendChild(measurementCard({
                        ...measurement,
                        label
                    }, device));
                }
            }

            if (!grid.childElementCount) {
                return null;
            }

            panel.appendChild(grid);

            return panel;
        }

        function render(data) {

            const mode = data.mode === 'standard'
                ? 'Standard collection'
                : 'Real-time collection';

            if (!data.configured) {
                status.textContent = 'MQTT broker not configured';
            } else if (!data.collectedAt) {
                status.textContent =
                    mode + ' · Awaiting first collection';
            } else {
                status.textContent =
                    mode + ' · Last collection: ' +
                    new Date(
                        data.collectedAt * 1000
                    ).toLocaleString();
            }

            const fragment = document.createDocumentFragment();

            const overview = energyOverview(data);

            if (overview) {
                fragment.appendChild(overview);
            }


            if (!data.devices.length) {
                fragment.appendChild(element(
                    'div',
                    'vsm-card',
                    'No monitored devices or measurements selected.'
                ));
            }

            for (const device of data.devices) {

                const panel = element(
                    'section',
                    'vsm-device-panel'
                );

                panel.appendChild(element(
                    'h2',
                    'vsm-device-name',
                    device.name
                ));

                panel.appendChild(element(
                    'p',
                    'vsm-device-type',
                    device.type
                ));

                const battery = batteryState(device);

                if (battery) {
                    panel.appendChild(element(
                        'div',
                        'vsm-battery-state vsm-battery-' +
                            battery.state,
                        battery.label
                    ));
                }

                appendMeasurementGroups(panel, device);
                fragment.appendChild(panel);
            }

            container.replaceChildren(fragment);
        }

        async function refresh() {

            if (busy || document.hidden) {
                return;
            }

            busy = true;

            try {

                const response = await fetch(
                    OC.generateUrl(
                        '/apps/victronsolarmonitor/api/dashboard'
                    ),
                    {
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            requesttoken: OC.requestToken,
                            Accept: 'application/json'
                        }
                    }
                );

                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }

                const data = await response.json();

                if (!data.success) {
                    throw new Error('Dashboard API failed');
                }

                render(data);

            } catch (error) {

                status.textContent =
                    'Unable to refresh monitoring data. ' +
                    'Displayed readings may be outdated.';

                console.warn(
                    'Victron Solar Monitor:',
                    error.message
                );

            } finally {
                busy = false;
            }
        }

        refresh();

        window.setInterval(refresh, 5000);

        document.addEventListener(
            'visibilitychange',
            function () {
                if (!document.hidden) {
                    refresh();
                }
            }
        );
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
