(function () {
    'use strict';

    function init() {

        const form = document.getElementById(
            'vsm-collection-form'
        );

        if (!form || form.dataset.initialized) {
            return;
        }

        form.dataset.initialized = 'true';

        const get = id => document.getElementById(id);

        const save = get('vsm-save-collection');
        const result = get('vsm-collection-result');
        const badge = get('vsm-collector-state');

        const radios = Array.from(
            form.querySelectorAll(
                'input[name="vsm-collection-mode"]'
            )
        );

        let savedMode = null;
        let supported = false;
        let heartbeatSupported = false;
        let collectorReady = false;
        let busy = false;
        let refreshing = false;
        let statusAvailable = false;

        function selectedMode() {

            const selected = radios.find(
                radio => radio.checked
            );

            return selected ? selected.value : null;
        }

        function setText(id, value) {

            get(id).textContent = value ?? '--';
        }

        function showResult(message, success) {

            result.textContent = message;
            result.className = success
                ? 'success'
                : 'error';
        }

        function canSelectRealtime() {
            return savedMode === 'realtime' ||
                (heartbeatSupported && collectorReady);
        }

        function updateControls() {

            radios.forEach(radio => {

                radio.disabled =
                    busy ||
                    !statusAvailable ||
                    !supported ||
                    (
                        radio.value === 'realtime' &&
                        !canSelectRealtime()
                    );
            });

            const selected = selectedMode();

            save.disabled =
                busy ||
                refreshing ||
                !statusAvailable ||
                !supported ||
                selected === null ||
                selected === savedMode ||
                (
                    selected === 'realtime' &&
                    !canSelectRealtime()
                );
        }

        function setBadge(label, state = '') {

            badge.textContent = label;

            badge.className =
                'vsm-collector-badge' +
                (state ? ' vsm-' + state : '');
        }

        function formatAge(age) {

            if (
                typeof age !== 'number' ||
                !Number.isFinite(age)
            ) {
                return '--';
            }

            if (age < 60) {
                return age + ' seconds ago';
            }

            if (age < 3600) {
                return Math.floor(age / 60) +
                    ' minutes ago';
            }

            if (age < 86400) {
                return Math.floor(age / 3600) +
                    ' hours ago';
            }

            return Math.floor(age / 86400) +
                ' days ago';
        }

        async function request(endpoint, method, data) {

            const options = {
                method,
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'requesttoken': OC.requestToken
                }
            };

            if (data !== undefined) {

                options.headers['Content-Type'] =
                    'application/json';

                options.body = JSON.stringify(data);
            }

            const response = await fetch(
                OC.generateUrl(
                    '/apps/victronsolarmonitor/api/collection/' +
                    endpoint
                ),
                options
            );

            const payload = await response.json();

            if (!response.ok || !payload.success) {

                throw new Error(
                    payload.message ||
                    'Collection request failed.'
                );
            }

            return payload;
        }

        function render(data) {

            const previousSelection = selectedMode();

            const dirty =
                savedMode !== null &&
                previousSelection !== null &&
                previousSelection !== savedMode;

            savedMode = data.mode;

            supported = data.renewableLocking === true;

            heartbeatSupported =
                data.heartbeatSupported === true;

            statusAvailable = true;

            if (!dirty) {

                radios.forEach(radio => {

                    radio.checked =
                        radio.value === savedMode;
                });
            }

            const collector = data.collector || {};

            collectorReady =
                collector.running === true &&
                collector.state !== 'delayed';

            if (
                savedMode === 'standard' &&
                selectedMode() === 'realtime' &&
                !canSelectRealtime()
            ) {
                radios.forEach(radio => {
                    radio.checked = radio.value === savedMode;
                });
            }
            const stats = collector.statistics || {};

            setText(
                'vsm-collector-mode',
                savedMode === 'realtime'
                    ? 'Real-time'
                    : savedMode === 'standard'
                        ? 'Standard'
                        : 'Unknown'
            );

            setText(
                'vsm-collector-locking',
                supported
                    ? 'Supported'
                    : 'Unavailable'
            );

            const connections = {
                connected: 'Connected',
                disconnected: 'Disconnected',
                connecting: 'Connecting',
                unknown: 'Unknown'
            };

            setText(
                'vsm-collector-connection',
                connections[collector.connection] ||
                    'Unknown'
            );

            setText(
                'vsm-collector-heartbeat',
                formatAge(collector.age)
            );

            setText(
                'vsm-collector-subscriptions',
                collector.connection === 'disconnected'
                    ? 0
                    : collector.connection === 'connected'
                        ? stats.subscriptionCount
                        : null
            );

            setText(
                'vsm-collector-measurements',
                typeof stats.readingCount === 'number' &&
                typeof stats.expectedCount === 'number'
                    ? stats.readingCount + ' / ' +
                        stats.expectedCount
                    : '--'
            );

            setText(
                'vsm-collector-messages',
                stats.messageCount
            );

            let notice = '';

            if (!supported) {

                setBadge(
                    'Locking unavailable',
                    'unhealthy'
                );

                notice =
                    'A compatible renewable locking backend ' +
                    'is required for collection.';

            } else if (
                savedMode === 'realtime' &&
                !heartbeatSupported
            ) {

                setBadge(
                    'Monitoring unavailable',
                    'unhealthy'
                );

                notice =
                    'Real-time collector monitoring is ' +
                    'not supported by this server.';

            } else if (!collector.running) {

                if (savedMode === 'standard') {

                    setBadge('Standard mode');

                    notice =
                        'Standard collection runs approximately every 5 minutes. ' +
                        'Install and start the optional collector service ' +
                        'to enable real-time collection.';

                } else {

                    setBadge(
                        collector.state === 'stale'
                            ? 'Heartbeat expired'
                            : 'Collector not detected',
                        'unhealthy'
                    );

                    notice =
                        'Waiting for the real-time collector service. ' +
                        'Your saved collection mode has been preserved. ' +
                        'Collection will resume when the service recovers.';
                }

            } else {

                switch (collector.state) {

                    case 'collecting':

                        if (
                            collector.connection === 'connected' &&
                            savedMode === 'realtime'
                        ) {
                            setBadge(
                                'Collecting',
                                'healthy'
                            );
                        } else {
                            setBadge(
                                'Changing mode',
                                'warning'
                            );
                        }

                        break;

                    case 'standby':

                        setBadge('Standby');

                        notice =
                            savedMode === 'standard'
                                ? 'Standard collection uses ' +
                                  'Nextcloud background jobs.'
                                : 'Waiting for real-time ' +
                                  'collection to begin.';

                        break;

                    case 'connecting':

                        setBadge(
                            'Connecting',
                            'warning'
                        );

                        break;

                    case 'reconnecting':

                        setBadge(
                            'Reconnecting',
                            'warning'
                        );

                        notice =
                            'The collector is attempting to ' +
                            'restore its MQTT connection.';

                        break;

                    case 'delayed':

                        setBadge(
                            'Heartbeat delayed',
                            'warning'
                        );

                        notice =
                            'The collector has not reported ' +
                            'recently. Its current MQTT ' +
                            'connection cannot be confirmed.';

                        break;

                    case 'busy':

                        setBadge(
                            'Waiting for lock',
                            'warning'
                        );

                        notice =
                            'Another collection may still ' +
                            'hold the collection lock.';

                        break;

                    case 'no_measurements':

                        setBadge(
                            'No measurements',
                            'warning'
                        );

                        notice =
                            'Enable measurements in the ' +
                            'device configuration below.';

                        break;

                    case 'starting':

                        setBadge('Starting');

                        break;

                    case 'waiting':

                        setBadge('Waiting');

                        break;

                    default:

                        setBadge(
                            'Unknown',
                            'warning'
                        );
                }
            }

            setText(
                'vsm-collector-notice',
                notice
            );

            updateControls();
        }

        async function refresh() {

            if (
                refreshing ||
                busy ||
                document.hidden ||
                !form.isConnected
            ) {
                return;
            }

            refreshing = true;

            updateControls();

            try {

                const data = await request(
                    'status',
                    'GET'
                );

                render(data);

            } catch (error) {

                statusAvailable = false;
                collectorReady = false;

                setBadge(
                    'Status unavailable',
                    'warning'
                );

                [
                    'mode',
                    'connection',
                    'locking',
                    'heartbeat',
                    'subscriptions',
                    'measurements',
                    'messages'
                ].forEach(key => {

                    setText(
                        'vsm-collector-' + key,
                        '--'
                    );
                });

                setText(
                    'vsm-collector-notice',
                    'Unable to retrieve the current ' +
                    'collector status. Retrying automatically.'
                );

            } finally {

                refreshing = false;

                updateControls();
            }
        }

        radios.forEach(radio => {

            radio.addEventListener(
                'change',
                updateControls
            );
        });

        form.addEventListener('submit', async event => {

            event.preventDefault();

            if (
                busy ||
                refreshing ||
                !statusAvailable ||
                !supported
            ) {
                return;
            }

            const mode = selectedMode();

            if (
                !mode ||
                mode === savedMode ||
                (
                    mode === 'realtime' &&
                    !canSelectRealtime()
                )
            ) {
                return;
            }

            busy = true;

            updateControls();

            result.className = '';

            result.textContent =
                'Saving collection settings...';

            try {

                const data = await request(
                    'save',
                    'POST',
                    { mode }
                );

                savedMode = data.mode;

                radios.forEach(radio => {

                    radio.checked =
                        radio.value === savedMode;
                });

                showResult(
                    data.message,
                    true
                );

                document.dispatchEvent(
                    new Event('vsm:collection-saved')
                );

            } catch (error) {

                showResult(
                    error.message ||
                    'Unable to save collection settings.',
                    false
                );

            } finally {

                busy = false;

                updateControls();

                await refresh();
            }
        });

        const timer = window.setInterval(() => {

            if (!form.isConnected) {

                window.clearInterval(timer);

                document.removeEventListener(
                    'visibilitychange',
                    refresh
                );

                return;
            }

            refresh();

        }, 5000);

        document.addEventListener(
            'visibilitychange',
            refresh
        );

        refresh();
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
