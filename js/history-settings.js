(function () {
    'use strict';

    function init() {

        const form = document.getElementById('vsm-history-form');

        if (!form || form.dataset.initialized) {
            return;
        }

        form.dataset.initialized = 'true';

        const get = id => document.getElementById(id);

        const fields = get('vsm-history-fields');
        const result = get('vsm-history-result');
        const save = get('vsm-history-save');

        let savedSettings = null;
        let busy = false;

        function show(message, success) {

            result.textContent = message;
            result.className = success ? 'success' : 'error';
        }

        function readSettings() {

            return {
                enabled: get('vsm-history-enabled').checked,
                interval: Number(get('vsm-history-interval').value),
                rawRetentionDays: Number(get('vsm-history-raw').value),
                hourlyRetentionDays: Number(get('vsm-history-hourly').value),
                dailyRetentionDays: Number(get('vsm-history-daily').value),
                includeRetained: get('vsm-history-retained').checked
            };
        }

        function updateControls() {

            fields.disabled = busy || savedSettings === null;

            save.disabled =
                fields.disabled ||
                JSON.stringify(readSettings()) ===
                    JSON.stringify(savedSettings);

            document.dispatchEvent(
                new Event('vsm:history-settings-updated')
            );
        }

        function render(settings) {

            get('vsm-history-enabled').checked =
                settings.enabled === true;

            get('vsm-history-interval').value =
                String(settings.interval);

            get('vsm-history-raw').value =
                String(settings.rawRetentionDays);

            get('vsm-history-hourly').value =
                String(settings.hourlyRetentionDays);

            get('vsm-history-daily').value =
                String(settings.dailyRetentionDays);

            get('vsm-history-retained').checked =
                settings.includeRetained === true;

            savedSettings = readSettings();

            updateControls();
        }

        async function request(method, settings) {

            const options = {
                method,
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'requesttoken': OC.requestToken
                }
            };

            if (settings !== undefined) {

                options.headers['Content-Type'] = 'application/json';

                options.body = JSON.stringify({ settings });
            }

            const response = await fetch(
                OC.generateUrl(
                    '/apps/victronsolarmonitor/api/history/configuration'
                ),
                options
            );

            const payload = await response.json();

            if (!response.ok || payload.success !== true) {

                throw new Error(
                    payload.message ||
                    'Historical configuration request failed.'
                );
            }

            return payload;
        }

        function reducesRetention(previous, next) {

            return (
                next.rawRetentionDays < previous.rawRetentionDays ||
                next.hourlyRetentionDays < previous.hourlyRetentionDays ||
                (
                    next.dailyRetentionDays !== 0 &&
                    (
                        previous.dailyRetentionDays === 0 ||
                        next.dailyRetentionDays < previous.dailyRetentionDays
                    )
                )
            );
        }

        form.addEventListener('input', updateControls);
        form.addEventListener('change', updateControls);

        form.addEventListener('submit', async event => {

            event.preventDefault();

            if (busy || savedSettings === null) {
                return;
            }

            if (!form.reportValidity()) {
                return;
            }

            const settings = readSettings();

            if (reducesRetention(savedSettings, settings)) {

                const confirmed = window.confirm(
                    'Reducing retention periods may permanently delete ' +
                    'older historical data when automatic retention runs. ' +
                    'Do you want to continue?'
                );

                if (!confirmed) {
                    return;
                }
            }

            busy = true;
            updateControls();

            result.className = '';
            result.textContent = 'Saving historical settings...';

            try {

                const data = await request('POST', settings);

                render(data.settings);

                show(
                    data.message || 'Historical settings saved.',
                    true
                );

            } catch (error) {

                show(
                    error.message ||
                    'Unable to save historical settings.',
                    false
                );

            } finally {

                busy = false;
                updateControls();
            }
        });

        async function load() {

            busy = true;
            updateControls();

            try {

                const data = await request('GET');

                render(data.settings);

                result.textContent = '';
                result.className = '';

            } catch (error) {

                show(
                    'Unable to load historical settings. ' +
                    'Reload this page to try again.',
                    false
                );

            } finally {

                busy = false;
                updateControls();
            }
        }

        load();
    }

    if (document.readyState === 'loading') {

        document.addEventListener('DOMContentLoaded', init);

    } else {

        init();
    }

})();
