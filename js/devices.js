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


        function isNumeric(value) {
            if (typeof value === 'number') {
                return Number.isFinite(value);
            }

            if (typeof value !== 'string') {
                return false;
            }

            return /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?$/i
                .test(value.trim()) &&
                Number.isFinite(Number(value));
        }

        function isJsonFormat(format) {
            return ['json_value', 'json_text'].includes(format);
        }

        function measurementPath(measurement) {
            return isJsonFormat(measurement.format)
                ? measurement.jsonPath ?? '/value'
                : '';
        }

        function extractJson(raw, path) {

            if (
                !path.startsWith('/') ||
                /~(?![01])/.test(path)
            ) {
                return undefined;
            }

            let value = JSON.parse(raw);

            for (const segment of path.slice(1).split('/')) {

                const key = segment
                    .replace(/~1/g, '/')
                    .replace(/~0/g, '~');

                if (
                    value === null ||
                    typeof value !== 'object' ||
                    !Object.hasOwn(value, key)
                ) {
                    return undefined;
                }

                if (
                    Array.isArray(value) &&
                    !/^(0|[1-9][0-9]*)$/.test(key)
                ) {
                    return undefined;
                }

                value = value[key];
            }

            return value;
        }

        function detectFormat(value) {
            try {
                const parsed = JSON.parse(value);

                if (
                    parsed !== null &&
                    typeof parsed === 'object' &&
                    Object.hasOwn(parsed, 'value')
                ) {
                    return typeof parsed.value === 'string' &&
                        !isNumeric(parsed.value)
                        ? 'json_text'
                        : 'json_value';
                }
            } catch (error) {
                // Plain MQTT payload.
            }

            return isNumeric(value) ? 'numeric' : 'text';
        }

        function previewValue(measurement, profile = 'generic') {
            const raw = samples.get(measurement.topic);

            if (raw === undefined) {
                return 'Not scanned';
            }

            let value = raw;

            if (
                measurement.format === 'json_value' ||
                measurement.format === 'json_text'
            ) {
                try {
                    value = extractJson(
                        raw,
                        measurementPath(measurement)
                    );
                } catch (error) {
                    return 'Invalid JSON';
                }
            }

            if (
                value === null ||
                value === undefined ||
                String(value).trim() === '' ||
                /^(null|undefined|unknown|unavailable|nan|n\/a|---)$/i
                    .test(String(value).trim())
            ) {
                return 'Unavailable';
            }

            if (
                measurement.format === 'text' ||
                measurement.format === 'json_text'
            ) {
                return typeof value === 'object'
                    ? 'Invalid text'
                    : String(value);
            }

            if (!isNumeric(value)) {
                return 'Not numeric';
            }

            const jsonPath = measurementPath(measurement);

            const key = jsonPath && jsonPath !== '/value'
                ? jsonPath.split('/').pop()
                    .replace(/~1/g, '/')
                    .replace(/~0/g, '~')
                    .toLowerCase()
                : measurement.topic.split('/').pop().toLowerCase();

            const veDirect =
                profile === 'vedirect_raw' ||
                profile === 'vedirect_converted';

            if (veDirect && key === 'ttg' && Number(value) === -1) {
                return 'Unavailable';
            }

            if (!isNumeric(measurement.scale)) {
                return 'Invalid scale';
            }

            const result = Number(value) * Number(measurement.scale);

            if (!Number.isFinite(result)) {
                return 'Unavailable';
            }

            if (
                key === 'soc' &&
                measurement.unit === '%' &&
                (result < 0 || result > 100)
            ) {
                return 'Invalid SOC';
            }


            // Match the PHP VE.Direct status decoder.
            if (
                veDirect &&
                ['cs', 'mppt', 'err'].includes(key) &&
                !measurement.unit &&
                Number(measurement.scale) === 1
            ) {
                if (
                    !Number.isInteger(result) ||
                    result < 0 ||
                    result > 65535
                ) {
                    return 'Invalid status code';
                }

                const states = {"cs": {"0": "Off", "2": "Fault", "3": "Bulk", "4": "Absorption", "5": "Float", "6": "Storage", "7": "Equalisation", "9": "Inverting", "11": "Power supply", "245": "Starting up", "246": "Repeated absorption", "247": "Auto equalisation", "248": "BatterySafe", "252": "External control"}, "mppt": {"0": "Off", "1": "Voltage or current limited", "2": "MPPT active"}, "err": {"0": "No errors"}};

                return states[key][result] ??
                    (key === 'err'
                        ? 'Error code ' + result
                        : 'Unknown code ' + result);
            }

            return Number(result.toFixed(6)) +
                (measurement.unit ? ' ' + measurement.unit : '');
        }

        function mergeDiscovery(discovered) {

            samples.clear();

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
                        profile: window.VSMMeasurementMapping
                            .defaultProfile(incoming.prefix),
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

                    const incomingFormat =
                        incomingMeasurement.format ||
                        detectFormat(incomingMeasurement.value);

                    const incomingPath =
                        incomingMeasurement.jsonPath ??
                        (isJsonFormat(incomingFormat) ? '/value' : '');

                    const existing = device.measurements.find(
                        item =>
                            item.topic === incomingMeasurement.topic &&
                            measurementPath(item) === incomingPath
                    );

                    if (!existing) {

                        const suggestion =
                            window.VSMMeasurementMapping.suggest(
                                incomingMeasurement.topic,
                                device.profile,
                                incomingPath,
                                incomingFormat
                            );

                        device.measurements.push({
                            topic: incomingMeasurement.topic,
                            jsonPath: incomingPath,
                            label: suggestion.label,
                            unit: suggestion.unit,
                            scale: suggestion.scale,
                            format: suggestion.format &&
                                isJsonFormat(suggestion.format) ===
                                    isJsonFormat(incomingFormat)
                                ? suggestion.format
                                : incomingFormat,
                            protected: false,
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
                    device.prefix,
                    'vsm-heading-prefix'
                ));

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

                const profileLabel = element(
                    'label',
                    'Measurement profile: '
                );

                const profileSelect = element('select');

                for (const [value, label] of Object.entries(
                    window.VSMMeasurementMapping.profiles
                )) {
                    const option = element('option', label);
                    option.value = value;
                    profileSelect.appendChild(option);
                }

                profileSelect.value = device.profile;

                profileSelect.addEventListener('change', () => {
                    device.profile = profileSelect.value;
                    markDirty();
                    render();

                    status.textContent =
                        'Profile changed. Apply suggested mappings to update unlocked measurements.';
                });

                profileLabel.appendChild(profileSelect);
                controls.appendChild(profileLabel);

                function getSuggestion(measurement) {
                    return window.VSMMeasurementMapping.suggest(
                        measurement.topic,
                        device.profile,
                        measurementPath(measurement),
                        measurement.format
                    );
                }

                const unlockButton = element(
                    'button',
                    'Unlock unselected mappings'
                );

                unlockButton.type = 'button';

                unlockButton.addEventListener('click', () => {

                    if (!window.confirm(
                        'Unlock all unselected measurements? ' +
                        'Selected measurements will remain protected. ' +
                        'Review customised mappings before applying suggestions.'
                    )) {
                        return;
                    }

                    for (const measurement of device.measurements) {
                        if (!measurement.enabled) {
                            measurement.protected = false;
                        }
                    }

                    markDirty();
                    render();
                });

                controls.appendChild(unlockButton);

                const suggestButton = element(
                    'button',
                    'Apply suggested mappings'
                );

                suggestButton.type = 'button';

                suggestButton.addEventListener('click', () => {

                    let count = 0;

                    for (const measurement of device.measurements) {

                        if (measurement.protected) {
                            continue;
                        }

                        const suggestion = getSuggestion(measurement);

                        if (!suggestion.confident) {
                            continue;
                        }

                        measurement.label = suggestion.label;
                        measurement.unit = suggestion.unit;
                        measurement.scale = suggestion.scale;

                        if (
                            suggestion.format &&
                            isJsonFormat(suggestion.format) ===
                                isJsonFormat(measurement.format)
                        ) {
                            measurement.format = suggestion.format;
                        }

                        count++;
                    }

                    markDirty();
                    render();

                    status.textContent = count +
                        ' suggested mappings applied. Protected mappings retained.';
                });

                controls.appendChild(suggestButton);

                const recommendButton = element(
                    'button',
                    'Select recommended measurements'
                );

                recommendButton.type = 'button';

                recommendButton.addEventListener('click', () => {

                    let count = 0;

                    for (const measurement of device.measurements) {

                        const suggestion = getSuggestion(measurement);

                        if (
                            suggestion.recommended &&
                            suggestion.confident &&
                            !measurement.protected
                        ) {
                            measurement.label = suggestion.label;
                            measurement.unit = suggestion.unit;
                            measurement.scale = suggestion.scale;
                            if (
                                suggestion.format &&
                                isJsonFormat(suggestion.format) ===
                                    isJsonFormat(measurement.format)
                            ) {
                                measurement.format = suggestion.format;
                            }

                            measurement.enabled = true;
                            count++;
                        }
                    }

                    markDirty();
                    render();

                    status.textContent = count +
                        ' recommended measurements configured and selected.';
                });

                controls.appendChild(recommendButton);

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
                    'JSON path',
                    'Label',
                    'Unit',
                    'Multiplier',
                    'Payload',
                    'Raw value',
                    'Preview',
                    'Protect'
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
                        previewValue(measurement, device.profile)
                    );

                    function updatePreview() {
                        preview.textContent = previewValue(measurement, device.profile);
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

                    const suggestion = getSuggestion(measurement);

                    if (suggestion.recommended) {
                        topicCell.appendChild(element(
                            'span',
                            'Recommended',
                            'vsm-recommended'
                        ));
                    }

                    cell(topicCell);

                    const protect = checkbox(
                        measurement.protected,
                        value => {
                            measurement.protected = value;
                        }
                    );

                    protect.title =
                        'Protect this mapping from automatic changes';

                    function protectMapping() {
                        measurement.protected = true;
                        protect.checked = true;
                    }

                    const jsonPathInput = textInput(
                        measurementPath(measurement),
                        value => {
                            measurement.jsonPath = value;
                            protectMapping();
                            updatePreview();
                        },
                        512
                    );

                    jsonPathInput.placeholder = '/value';

                    jsonPathInput.title =
                        'JSON extraction path, for example /voltage';

                    jsonPathInput.disabled =
                        !isJsonFormat(measurement.format);

                    cell(jsonPathInput);

                    cell(textInput(
                        measurement.label,
                        value => {
                            measurement.label = value;
                            protectMapping();
                        }
                    ));

                    cell(textInput(
                        measurement.unit,
                        value => {
                            measurement.unit = value;
                            protectMapping();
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
                            protectMapping();
                        updatePreview();
                        markDirty();
                    });

                    cell(scale);

                    const format = element('select');

                    for (const [value, label] of [
                        ['numeric', 'Numeric'],
                        ['json_value', 'JSON value'],
                        ['text', 'Text'],
                        ['json_text', 'JSON text']
                    ]) {
                        const option = element('option', label);
                        option.value = value;
                        format.appendChild(option);
                    }

                    format.value = measurement.format;

                    format.addEventListener('change', () => {
                        measurement.format = format.value;

                        if (isJsonFormat(measurement.format)) {
                            measurement.jsonPath =
                                measurement.jsonPath || '/value';
                        } else {
                            measurement.jsonPath = '';
                        }

                        jsonPathInput.value =
                            measurementPath(measurement);

                        jsonPathInput.disabled =
                            !isJsonFormat(measurement.format);

                        protectMapping();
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
                    cell(protect);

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

                for (const device of devices) {
                    device.profile = device.profile ||
                        window.VSMMeasurementMapping
                            .defaultProfile(device.prefix);

                    for (const measurement of device.measurements) {
                        measurement.protected =
                            measurement.protected ?? true;

                        measurement.jsonPath =
                            measurementPath(measurement);
                    }
                }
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

                document.dispatchEvent(
                    new Event('vsm:devices-saved')
                );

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
