(function () {
    'use strict';

    function init() {

        const panel = document.getElementById(
            'vsm-history-estimate'
        );

        if (!panel || panel.dataset.initialized) {
            return;
        }

        panel.dataset.initialized = 'true';

        const get = id => document.getElementById(id);

        const form = get('vsm-history-form');
        const fields = get('vsm-history-fields');
        const status = get('vsm-estimate-status');
        const content = get('vsm-estimate-content');
        const refresh = get('vsm-estimate-refresh');

        let configuration = null;
        let requestId = 0;

        const number = new Intl.NumberFormat();

        function write(id, value) {

            get('vsm-estimate-' + id).textContent =
                typeof value === 'number'
                    ? number.format(value)
                    : value;
        }

        function render() {

            if (!configuration) {
                return;
            }

            if (fields.disabled) {

                content.hidden = true;

                status.textContent =
                    'Waiting for historical settings...';

                return;
            }

            const enabled =
                get('vsm-history-enabled').checked;

            const interval =
                Number(get('vsm-history-interval').value);

            const raw =
                Number(get('vsm-history-raw').value);

            const hourly =
                Number(get('vsm-history-hourly').value);

            const daily =
                Number(get('vsm-history-daily').value);

            const validInteger = (value, min, max) =>
                Number.isInteger(value) &&
                value >= min &&
                value <= max;

            if (
                ![5, 10, 15, 30, 60, 120, 300, 600, 900]
                    .includes(interval) ||
                !validInteger(raw, 1, 365) ||
                !validInteger(hourly, 1, 3650) ||
                !validInteger(daily, 0, 36500) ||
                get('vsm-history-daily').value === ''
            ) {

                content.hidden = true;

                status.textContent =
                    'Enter valid historical settings to calculate estimates.';

                return;
            }

            const measurements = configuration.measurements;

            const effective = Math.max(
                interval,
                configuration.mode === 'realtime' ? 5 : 300
            );

            const active = enabled ? measurements : 0;

            const rawPerDay =
                Math.ceil(86400 / effective) * active;

            write('measurements', measurements);

            write(
                'mode',
                configuration.mode === 'realtime'
                    ? 'Real-time'
                    : 'Standard'
            );

            write('interval', effective + ' seconds');

            write('raw-day', rawPerDay);

            write('raw-total', rawPerDay * raw);

            write('hourly-total', active * 24 * hourly);

            write('daily-year', active * 365);

            write(
                'daily-total',
                daily === 0
                    ? 'Indefinite'
                    : number.format(active * daily) + ' rows'
            );

            let note = '';

            if (!enabled) {

                note =
                    'Historical recording is disabled in the selected ' +
                    'settings. Existing history is preserved.';

            } else if (configuration.mode === 'standard') {

                note =
                    'Standard mode assumes a five-minute Nextcloud ' +
                    'cron schedule. Actual collection intervals may vary.';

            } else if (interval < 30) {

                note =
                    'Short recording intervals can generate substantial ' +
                    'database growth. Consider a longer interval.';
            }

            write('note', note);

            status.textContent = '';

            content.hidden = false;
        }

        async function load() {

            const currentRequest = ++requestId;

            configuration = null;

            refresh.disabled = true;

            content.hidden = true;

            status.textContent = 'Loading storage estimate...';

            try {

                const response = await fetch(
                    OC.generateUrl(
                        '/apps/victronsolarmonitor/api/history/estimate'
                    ),
                    {
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            Accept: 'application/json',
                            requesttoken: OC.requestToken
                        }
                    }
                );

                const data = await response.json();

                if (currentRequest !== requestId) {
                    return;
                }

                if (
                    !response.ok ||
                    data.success !== true ||
                    !Number.isSafeInteger(data.measurements) ||
                    data.measurements < 0 ||
                    !['standard', 'realtime'].includes(data.mode)
                ) {
                    throw new Error('Invalid estimator response.');
                }

                configuration = data;

                render();

            } catch (error) {

                if (currentRequest === requestId) {

                    configuration = null;

                    content.hidden = true;

                    status.textContent =
                        'Unable to load storage estimates. Try refreshing.';
                }

            } finally {

                if (currentRequest === requestId) {
                    refresh.disabled = false;
                }
            }
        }

        form.addEventListener('input', render);
        form.addEventListener('change', render);

        refresh.addEventListener('click', load);

        document.addEventListener(
            'vsm:history-settings-updated',
            render
        );

        document.addEventListener(
            'vsm:devices-saved',
            load
        );

        document.addEventListener(
            'vsm:collection-saved',
            load
        );

        load();
    }

    if (document.readyState === 'loading') {

        document.addEventListener('DOMContentLoaded', init);

    } else {

        init();
    }

})();
