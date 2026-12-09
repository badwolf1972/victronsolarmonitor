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

            results.appendChild(element(
                'p',
                'Discovered measurements are available in the device configuration below.'
            ));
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

                    document.dispatchEvent(
                        new CustomEvent('vsm:discovery', {
                            detail: data
                        })
                    );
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
