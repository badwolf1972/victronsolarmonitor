(function () {
    'use strict';

    function init() {

        const button = document.getElementById(
            'vsm-discover'
        );

        if (!button || button.dataset.initialized) {
            return;
        }

        button.dataset.initialized = 'true';

        const status = document.getElementById(
            'vsm-discovery-status'
        );

        const results = document.getElementById(
            'vsm-discovery-results'
        );

        const filters = document.getElementById(
            'vsm-discovery-filters'
        );

        function element(tag, text, className) {
            const node = document.createElement(tag);

            if (text !== undefined) {
                node.textContent = text;
            }

            if (className) {
                node.className = className;
            }

            return node;
        }

        function render(data) {

            results.replaceChildren();

            const summary = element(
                'p',
                data.deviceCount + ' device groups, ' +
                data.topicCount + ' unique topics, ' +
                data.messageCount + ' messages received.'
            );

            results.appendChild(summary);

            if (data.truncated) {
                results.appendChild(element(
                    'p',
                    'Some results were truncated for safety.'
                ));
            }

            if (!data.devices.length) {
                results.appendChild(element(
                    'p',
                    'No devices discovered. Check the topic filters.'
                ));

                return;
            }

            for (const device of data.devices) {

                const card = element(
                    'details',
                    undefined,
                    'vsm-device'
                );

                const heading = element('summary');

                heading.appendChild(element(
                    'strong',
                    device.type
                ));

                heading.appendChild(element(
                    'span',
                    device.measurementCount + ' topics',
                    'vsm-device-count'
                ));

                card.appendChild(heading);

                card.appendChild(element(
                    'p',
                    device.prefix,
                    'vsm-device-prefix'
                ));

                card.appendChild(element(
                    'p',
                    'Source: ' + device.source,
                    'vsm-help'
                ));

                const table = element('table');
                const head = element('thead');
                const header = element('tr');

                header.appendChild(element('th', 'Topic'));
                header.appendChild(element('th', 'Value'));

                head.appendChild(header);
                table.appendChild(head);

                const body = element('tbody');

                for (const measurement of device.measurements) {
                    const row = element('tr');

                    row.appendChild(element(
                        'td',
                        measurement.topic
                    ));

                    row.appendChild(element(
                        'td',
                        measurement.value
                    ));

                    body.appendChild(row);
                }

                table.appendChild(body);
                card.appendChild(table);
                results.appendChild(card);
            }
        }

        button.addEventListener('click', async () => {

            const topicFilters = filters.value
                .split(/\r?\n/)
                .map(value => value.trim())
                .filter(Boolean);

            if (!topicFilters.length) {
                status.textContent =
                    'Enter at least one MQTT topic filter.';
                return;
            }

            button.disabled = true;
            results.replaceChildren();

            status.className = '';
            status.textContent =
                'Discovering devices... Please wait approximately 10 seconds.';

            try {

                const url = OC.generateUrl(
                    '/apps/victronsolarmonitor/api/discovery/scan'
                );

                const response = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'requesttoken': OC.requestToken
                    },
                    body: JSON.stringify({
                        filters: topicFilters
                    })
                });

                const data = await response.json();

                status.textContent = data.message;
                status.className =
                    data.success ? 'success' : 'error';

                if (data.success) {
                    render(data);
                }

            } catch (error) {
                status.className = 'error';
                status.textContent =
                    'Unable to complete MQTT discovery.';
            } finally {
                button.disabled = false;
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener(
            'DOMContentLoaded',
            init
        );
    } else {
        init();
    }
})();
