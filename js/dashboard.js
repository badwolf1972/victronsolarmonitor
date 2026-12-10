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

        function measurementCard(measurement) {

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

            const value = element(
                'div',
                'vsm-measurement-value',
                formatValue(measurement.value)
            );

            if (
                measurement.unit &&
                measurement.value !== null
            ) {
                value.appendChild(element(
                    'span',
                    'vsm-measurement-unit',
                    ' ' + measurement.unit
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

                const grid = element(
                    'div',
                    'vsm-grid'
                );

                for (const measurement of device.measurements) {
                    grid.appendChild(
                        measurementCard(measurement)
                    );
                }

                panel.appendChild(grid);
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
