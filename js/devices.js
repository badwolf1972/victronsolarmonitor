(function () {
    'use strict';

    function init() {

        const container = document.getElementById('vsm-device-config');
        const saveButton = document.getElementById('vsm-save-devices');
        const status = document.getElementById('vsm-device-status');

        if (!container || container.dataset.initialized) {
            return;
        }

        container.dataset.initialized = 'true';

        let devices = [];
        let loaded = false;
        let saving = false;
        let dirty = false;
        let pendingDiscovery = null;

        const samples = new Map();

        const url = OC.generateUrl(
            '/apps/victronsolarmonitor/api/devices'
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

        function markDirty() {
            dirty = true;
            status.className = '';
            status.textContent = 'Unsaved device configuration changes.';
            saveButton.disabled = !loaded || saving;
        }

        function checkbox(value, callback) {
            const input = element('input');
            input.type = 'checkbox';
            input.checked = value;

            input.addEventListener('change', () => {
                callback(input.checked);
                markDirty();
            });

            return input;
        }

        function textInput(value, callback, maxLength = 100) {
            const input = element('input');
            input.type = 'text';
            input.value = value;
            input.maxLength = maxLength;

            input.addEventListener('input', () => {
                callback(input.value);
                markDirty();
            });

            return input;
        }

        function detectFormat(value) {
            try {
                const parsed = JSON.parse(value);

                if (
                    parsed !== null &&
                    typeof parsed === 'object' &&
                    typeof parsed.value === 'number'
                ) {
                    return 'json_value';
                }
            } catch (error) {
                // Plain MQTT payload.
            }

            return 'numeric';
        }

        function previewValue(measurement) {
            const raw = samples.get(measurement.topic);

            if (raw === undefined) {
                return 'Not scanned';
            }

            let value = raw;

            if (measurement.format === 'json_value') {
                try {
                    value = JSON.parse(raw)?.value;
                } catch (error) {
                    return 'Invalid JSON';
                }
            }

            if (
                value === null ||
                value === undefined ||
                typeof value === 'boolean' ||
                typeof value === 'object' ||
                String(value).trim() === ''
            ) {
                return 'Not numeric';
            }

            if (String(measurement.scale).trim() === '') {
                return 'Invalid scale';
            }

            const result = Number(value) * Number(measurement.scale);

            if (!Number.isFinite(result)) {
                return 'Not numeric';
            }

            return Number(result.toFixed(6)) +
                (measurement.unit ? ' ' + measurement.unit : '');
        }

        function mergeDiscovery(discovered) {

            for (const incoming of discovered) {

                let device = devices.find(
                    item => item.prefix === incoming.prefix
                );

                if (!device) {
                    device = {
                        prefix: incoming.prefix,
                        name: incoming.type,
                        type: incoming.type,
                        source: incoming.source,
                        enabled: false,
                        measurements: []
                    };

                    devices.push(device);
                }

                for (const incomingMeasurement of incoming.measurements) {

                    samples.set(
                        incomingMeasurement.topic,
                        incomingMeasurement.value
                    );

                    const existing = device.measurements.find(
                        item => item.topic === incomingMeasurement.topic
                    );

                    if (!existing) {

                        const suggestion =
                            window.VSMMeasurementMapping.suggest(
                                incomingMeasurement.topic
                            );

                        device.measurements.push({
                            topic: incomingMeasurement.topic,
                            label: suggestion.label,
                            unit: suggestion.unit,
                            scale: suggestion.scale,
                            format: detectFormat(incomingMeasurement.value),
                            enabled: false
                        });
                    }
                }
            }

            markDirty();
            render();
        }

        function render() {

            const expandedDevices = new Set(
                Array.from(
                    container.querySelectorAll('details[open]')
                ).map(card => card.dataset.devicePrefix)
            );

            container.replaceChildren();

            if (!devices.length) {
                container.appendChild(element(
                    'p',
                    'No devices configured. Run MQTT discovery to get started.'
                ));

                return;
            }

            for (const device of devices) {

                const card = element(
                    'details',
                    undefined,
                    'vsm-device vsm-config-device'
                );

                card.dataset.devicePrefix = device.prefix;
                card.open = expandedDevices.has(device.prefix);

                const heading = element('summary');

                const title = element(
                    'strong',
                    device.name
                );

                heading.appendChild(title);

                heading.appendChild(element(
                    'span',
                    device.enabled ? 'Enabled' : 'Disabled',
                    'vsm-device-count'
                ));

                card.appendChild(heading);

                card.appendChild(element(
                    'p',
                    device.prefix,
                    'vsm-device-prefix'
                ));

                const controls = element(
                    'div',
                    undefined,
                    'vsm-device-controls'
                );

                const enabledLabel = element('label');

                enabledLabel.appendChild(
                    checkbox(device.enabled, value => {
                        device.enabled = value;
                        heading.lastChild.textContent =
                            value ? 'Enabled' : 'Disabled';
                    })
                );

                enabledLabel.append(' Monitor this device');
                controls.appendChild(enabledLabel);

                const nameLabel = element('label', 'Friendly name: ');

                nameLabel.appendChild(
                    textInput(device.name, value => {
                        device.name = value;
                        title.textContent = value;
                    })
                );

                controls.appendChild(nameLabel);
                const suggestButton = element(
                    'button',
                    'Apply suggested mappings'
                );

                suggestButton.type = 'button';

                suggestButton.addEventListener('click', () => {

                    let count = 0;

                    for (const measurement of device.measurements) {

                        const suggestion =
                            window.VSMMeasurementMapping.suggest(
                                measurement.topic
                            );

                        const originalLabel =
                            measurement.topic.split('/').pop();

                        if (
                            measurement.enabled ||
                            measurement.unit !== '' ||
                            Number(measurement.scale) !== 1 ||
                            measurement.label !== originalLabel
                        ) {
                            continue;
                        }

                        measurement.label = suggestion.label;
                        measurement.unit = suggestion.unit;
                        measurement.scale = suggestion.scale;

                        count++;
                    }

                    if (count > 0) {
                        markDirty();
                        render();
                    }

                    status.textContent = count +
                        ' suggested mappings applied. Existing customised mappings retained.';
                });

                controls.appendChild(suggestButton);

                card.appendChild(controls);

                const wrapper = element(
                    'div',
                    undefined,
                    'vsm-mapping-scroll'
                );

                const table = element(
                    'table',
                    undefined,
                    'vsm-mapping-table'
                );

                const head = element('thead');
                const header = element('tr');

                for (const label of [
                    'Use',
                    'MQTT topic',
                    'Label',
                    'Unit',
                    'Multiplier',
                    'Payload',
                    'Raw value',
                    'Preview'
                ]) {
                    header.appendChild(element('th', label));
                }

                head.appendChild(header);
                table.appendChild(head);

                const body = element('tbody');

                for (const measurement of device.measurements) {

                    const row = element('tr');

                    function cell(content) {
                        const td = element('td');

                        if (typeof content === 'string') {
                            td.textContent = content;
                        } else {
                            td.appendChild(content);
                        }

                        row.appendChild(td);
                    }

                    const preview = element(
                        'span',
                        previewValue(measurement)
                    );

                    function updatePreview() {
                        preview.textContent = previewValue(measurement);
                    }

                    cell(checkbox(
                        measurement.enabled,
                        value => {
                            measurement.enabled = value;
                        }
                    ));

                    const topicCell = element('div');

                    topicCell.appendChild(element(
                        'div',
                        measurement.topic
                    ));

                    const suggestion =
                        window.VSMMeasurementMapping.suggest(
                            measurement.topic
                        );

                    if (suggestion.recommended) {
                        topicCell.appendChild(element(
                            'span',
                            'Recommended',
                            'vsm-recommended'
                        ));
                    }

                    cell(topicCell);

                    cell(textInput(
                        measurement.label,
                        value => {
                            measurement.label = value;
                        }
                    ));

                    cell(textInput(
                        measurement.unit,
                        value => {
                            measurement.unit = value;
                            updatePreview();
                        },
                        20
                    ));

                    const scale = element('input');

                    scale.type = 'number';
                    scale.step = 'any';
                    scale.value = measurement.scale;

                    scale.addEventListener('input', () => {
                        measurement.scale = scale.value;
                        updatePreview();
                        markDirty();
                    });

                    cell(scale);

                    const format = element('select');

                    for (const [value, label] of [
                        ['numeric', 'Numeric'],
                        ['json_value', 'JSON value']
                    ]) {
                        const option = element('option', label);
                        option.value = value;
                        format.appendChild(option);
                    }

                    format.value = measurement.format;

                    format.addEventListener('change', () => {
                        measurement.format = format.value;
                        updatePreview();
                        markDirty();
                    });

                    cell(format);

                    const raw = samples.get(measurement.topic);

                    const rawValue = element(
                        'span',
                        raw === undefined ? 'Not scanned' : raw,
                        'vsm-raw-value'
                    );

                    cell(rawValue);
                    cell(preview);

                    body.appendChild(row);
                }

                table.appendChild(body);
                wrapper.appendChild(table);
                card.appendChild(wrapper);

                const remove = element('button', 'Remove device');
                remove.type = 'button';

                remove.addEventListener('click', () => {
                    if (!window.confirm(
                        'Remove ' + device.name + ' from the configuration?'
                    )) {
                        return;
                    }

                    devices = devices.filter(
                        item => item.prefix !== device.prefix
                    );

                    markDirty();
                    render();
                });

                card.appendChild(remove);
                container.appendChild(card);
            }
        }

        async function load() {

            saveButton.disabled = true;

            try {
                const response = await fetch(url, {
                    credentials: 'same-origin',
                    headers: {
                        requesttoken: OC.requestToken
                    }
                });

                const data = await response.json();

                if (!response.ok || !data.success) {
                    throw new Error(
                        data.message || 'Unable to load devices.'
                    );
                }

                devices = data.devices;
                loaded = true;
                dirty = false;

                status.textContent =
                    devices.length + ' configured device groups loaded.';

                render();

                if (pendingDiscovery) {
                    mergeDiscovery(pendingDiscovery);
                    pendingDiscovery = null;
                }

            } catch (error) {
                status.className = 'error';
                status.textContent = error.message;
            }
        }

        saveButton.addEventListener('click', async () => {

            if (!loaded || saving || !dirty) {
                return;
            }

            saving = true;
            saveButton.disabled = true;

            const snapshot = JSON.stringify(devices);

            status.className = '';
            status.textContent = 'Saving device configuration...';

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        requesttoken: OC.requestToken
                    },
                    body: JSON.stringify({
                        devices: JSON.parse(snapshot)
                    })
                });

                const data = await response.json();

                if (!response.ok || !data.success) {
                    throw new Error(
                        data.message || 'Unable to save devices.'
                    );
                }

                if (JSON.stringify(devices) === snapshot) {
                    dirty = false;
                    status.className = 'success';
                    status.textContent = data.message;
                } else {
                    dirty = true;
                    status.textContent =
                        'Saved. Additional unsaved changes remain.';
                }

            } catch (error) {
                status.className = 'error';
                status.textContent = error.message;
            } finally {
                saving = false;
                saveButton.disabled = !dirty;
            }
        });

        document.addEventListener('vsm:discovery', event => {

            if (!loaded) {
                pendingDiscovery = event.detail.devices;
                return;
            }

            mergeDiscovery(event.detail.devices);
        });

        load();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
