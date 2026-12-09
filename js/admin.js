(function () {
    'use strict';

    function init() {
        const form = document.getElementById('vsm-mqtt-form');

        if (!form || form.dataset.initialized) {
            return;
        }

        form.dataset.initialized = 'true';

        const get = id => document.getElementById(id);
        const save = get('vsm-save');
        const test = get('vsm-test');
        const result = get('vsm-result');

        function show(message, success) {
            result.textContent = message;
            result.className = success ? 'success' : 'error';
        }

        function busy(state) {
            save.disabled = state;
            test.disabled = state;
        }

        async function request(endpoint, data) {
            const url = OC.generateUrl(
                '/apps/victronsolarmonitor/api/configuration/' +
                endpoint
            ).replace(
                /\/(?:index\.php\/)?apps\/victronsolarmonitor\//,
                '/index.php/apps/victronsolarmonitor/'
            );

            const response = await fetch(
                url,
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'requesttoken': OC.requestToken
                    },
                    body: JSON.stringify(data)
                }
            );

            return await response.json();
        }

        form.addEventListener('submit', async event => {
            event.preventDefault();
            busy(true);

            result.className = '';
            result.textContent = 'Saving settings...';

            try {
                const data = await request('save', {
                    host: get('vsm-host').value.trim(),
                    port: Number(get('vsm-port').value),
                    username: get('vsm-username').value,
                    password: get('vsm-password').value,
                    tls: get('vsm-tls').checked,
                    clearPassword:
                        get('vsm-clear-password').checked
                });

                show(data.message, data.success);

                if (data.success) {
                    const password = get('vsm-password');
                    const clear = get('vsm-clear-password');

                    if (clear.checked) {
                        password.placeholder =
                            'No password configured';
                    } else if (password.value !== '') {
                        password.placeholder = 'Password saved';
                    }

                    password.value = '';
                    clear.checked = false;
                }

            } catch (error) {
                show('Unable to save MQTT settings.', false);
            } finally {
                busy(false);
            }
        });

        test.addEventListener('click', async () => {
            busy(true);

            result.className = '';
            result.textContent = 'Testing MQTT connection...';

            try {
                const data = await request('test', {});

                let message = data.message;

                if (data.success &&
                    typeof data.latency === 'number') {
                    message += ' (' + data.latency + ' ms)';
                }

                show(message, data.success);

            } catch (error) {
                show('Unable to test MQTT connection.', false);
            } finally {
                busy(false);
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
