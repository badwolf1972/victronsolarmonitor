(function () {
    'use strict';

    const explicitMappings = {
        voltage_v: ['Voltage', 'V', 1, true],
        power_in_watts: ['Charging power', 'W', 1, true],
        power_out_watts: ['Discharging power', 'W', 1, true],

        current_a: ['Current', 'A', 1, true],
        power_w: ['Power', 'W', 1, true],
        voltage_mv: ['Voltage', 'V', 0.001, true],
        current_ma: ['Current', 'A', 0.001, true],
        power_kw: ['Power', 'W', 1000, true],
        soc_percent: ['State of charge', '%', 1, true],
        soc_pct: ['State of charge', '%', 1, true],
        energy_charged_kwh: ['Energy charged', 'kWh', 1, true],
        energy_discharged_kwh: ['Energy discharged', 'kWh', 1, true],
        energy_import_kwh: ['Energy imported', 'kWh', 1, true],
        energy_export_kwh: ['Energy exported', 'kWh', 1, true],
        yield_today_kwh: ["Today's solar yield", 'kWh', 1, true],
        yield_total_kwh: ['Total solar yield', 'kWh', 1, true],
        temperature_c: ['Temperature', '°C', 1, true],
        frequency_hz: ['Frequency', 'Hz', 1, true],
        battery_voltage_v: ['Battery voltage', 'V', 1, true],
        battery_current_a: ['Battery current', 'A', 1, true],
        battery_power_w: ['Battery power', 'W', 1, true],
        pv_voltage_v: ['Solar panel voltage', 'V', 1, true],
        pv_power_w: ['Solar generation', 'W', 1, true],
        grid_power_w: ['Grid power', 'W', 1, true]
    };

    const gridMappings = {
        power: ['Grid power', 'W', 1, true],
        voltage: ['Grid voltage', 'V', 1, true],
        current: ['Grid current', 'A', 1, true],
        frequency: ['Grid frequency', 'Hz', 1, true],
        apparent_power: ['Apparent power', 'VA', 1, false],
        power_factor: ['Power factor', '', 1, false]
    };

    const venusMappings = {
        'Dc/0/Voltage': ['DC voltage', 'V', 1, true],
        'Dc/0/Current': ['DC current', 'A', 1, true],
        'Dc/0/Power': ['DC power', 'W', 1, true],
        'Dc/0/Temperature': ['Temperature', '°C', 1, true],
        'Soc': ['State of charge', '%', 1, true],
        'ConsumedAmphours': ['Consumed capacity', 'Ah', 1, true],
        'TimeToGo': ['Time remaining', 'h', 1 / 3600, true],
        'Pv/V': ['Solar panel voltage', 'V', 1, true],
        'Pv/I': ['Solar panel current', 'A', 1, true],
        'Yield/Power': ['Solar generation', 'W', 1, true],
        'History/Daily/0/Yield': ["Today's solar yield", 'kWh', 1, true],
        'History/Daily/1/Yield': ["Yesterday's solar yield", 'kWh', 1, false],
        'Ac/Power': ['AC power', 'W', 1, true],
        'Ac/L1/Power': ['L1 power', 'W', 1, true],
        'Ac/L1/Voltage': ['L1 voltage', 'V', 1, true],
        'Ac/L1/Current': ['L1 current', 'A', 1, true],
        'Ac/L2/Power': ['L2 power', 'W', 1, true],
        'Ac/L3/Power': ['L3 power', 'W', 1, true],
        'ProductName': ['Product name', '', 1, false, 'json_text'],
        'FirmwareVersion': ['Firmware version', '', 1, false, 'json_text']
    };

    const abbreviationLabels = {
        v: 'Battery voltage',
        i: 'Battery current',
        p: 'Power',
        soc: 'State of charge',
        ce: 'Consumed capacity',
        ttg: 'Time remaining',
        alarm: 'Alarm status',
        ar: 'Alarm reason',
        bmv: 'Battery monitor model',
        fw: 'Firmware version',
        pid: 'Product identifier',
        ser: 'Serial number',
        vpv: 'Solar panel voltage',
        ppv: 'Solar panel power',
        cs: 'Charging state',
        err: 'Error code',
        h1: 'Deepest discharge',
        h2: 'Last discharge',
        h3: 'Average discharge',
        h4: 'Charge cycles',
        h5: 'Full discharges',
        h6: 'Cumulative consumed capacity',
        h7: 'Minimum battery voltage',
        h8: 'Maximum battery voltage',
        h9: 'Time since full charge',
        h10: 'Automatic synchronisations',
        h11: 'Low voltage alarms',
        h12: 'High voltage alarms',
        h15: 'Minimum auxiliary voltage',
        h16: 'Maximum auxiliary voltage',
        h17: 'Discharged energy',
        h18: 'Charged energy'
    };


    const profiles = {
        generic: 'Generic MQTT',
        venus: 'Victron Venus OS',
        vedirect_raw: 'Victron VE.Direct - raw values',
        vedirect_converted: 'Victron VE.Direct - partially converted bridge'
    };

    const veDirectMappings = {
        v: ['Battery voltage', 'V', 0.001, true],
        i: ['Battery current', 'A', 0.001, true],
        p: ['Battery power', 'W', 1, true],
        soc: ['State of charge', '%', 0.1, true],
        ce: ['Consumed capacity', 'Ah', 0.001, true],
        t: ['Battery temperature', '°C', 1, true],
        ttg: ['Time remaining', 'min', 1, true],
        vpv: ['Solar panel voltage', 'V', 0.001, true],
        ppv: ['Solar generation', 'W', 1, true],
        h1: ['Deepest discharge', 'Ah', 0.001, false],
        h2: ['Last discharge', 'Ah', 0.001, false],
        h3: ['Average discharge', 'Ah', 0.001, false],
        h4: ['Charge cycles', '', 1, true],
        h5: ['Full discharges', '', 1, false],
        h6: ['Cumulative consumed capacity', 'Ah', 0.001, false],
        h7: ['Minimum battery voltage', 'V', 0.001, false],
        h8: ['Maximum battery voltage', 'V', 0.001, false],
        h9: ['Time since full charge', 'h', 1 / 3600, false],
        h10: ['Automatic synchronisations', '', 1, false],
        h11: ['Low voltage alarms', '', 1, false],
        h12: ['High voltage alarms', '', 1, false],
        h15: ['Minimum auxiliary voltage', 'V', 0.001, false],
        h16: ['Maximum auxiliary voltage', 'V', 0.001, false],
        h17: ['Discharged energy', 'kWh', 0.01, false],
        h18: ['Charged energy', 'kWh', 0.01, false],
        alarm: ['Alarm status', '', 1, true, 'text'],
        bmv: ['Battery monitor model', '', 1, false, 'text'],
        fw: ['Firmware version', '', 1, false, 'text'],
        pid: ['Product identifier', '', 1, false, 'text'],
        ser: ['Serial number', '', 1, false, 'text'],
        ar: ['Alarm reason', '', 1, false],
        cs: ['Charging state', '', 1, false],
        err: ['Error code', '', 1, false]
    };

    const solarMappings = {
        i: ['Charging current', 'A', 0.001, true],
        vpv: ['Solar panel voltage', 'V', 0.001, true],
        ppv: ['Solar generation', 'W', 1, true],
        cs: ['Charging state', '', 1, true],
        mppt: ['MPPT status', '', 1, true],
        err: ['Charger error', '', 1, true],
        load: ['Load output', '', 1, true, 'text'],
        h19: ['Lifetime solar yield', 'kWh', 0.01, true],
        h20: ["Today's solar yield", 'kWh', 0.01, true],
        h21: ["Today's maximum power", 'W', 1, true],
        h22: ["Yesterday's solar yield", 'kWh', 0.01, true],
        h23: ["Yesterday's maximum power", 'W', 1, true]
    };

    function defaultProfile(prefix) {
        return prefix.startsWith('N/') ? 'venus' : 'generic';
    }

    const jsonBatteryMappings = {
        voltage: ['Battery voltage', 'V', 1, true],
        current: ['Battery current', 'A', 1, true],
        power: ['Battery power', 'W', 1, true],
        soc: ['State of charge', '%', 1, true],
        consumed_ah: ['Consumed capacity', 'Ah', 1, true],
        time_remaining: ['Time remaining', 'h', 1, true],
        time_remaining_minutes: ['Time remaining (minutes)', 'min', 1, false]
    };

    function suggest(
        topic,
        profile = 'generic',
        jsonPath = '',
        detectedFormat = null
    ) {

        const parts = topic.split('/');

        const customJson = jsonPath !== '' &&
            jsonPath !== '/value';

        const key = customJson
            ? jsonPath.split('/').pop()
                .replace(/~1/g, '/')
                .replace(/~0/g, '~')
                .toLowerCase()
            : parts[parts.length - 1].toLowerCase();

        const battery = /shunt|battery|bmv/i.test(
            parts.slice(0, -1).join('/')
        );

        if (
            customJson &&
            profile === 'generic' &&
            battery &&
            Object.hasOwn(jsonBatteryMappings, key)
        ) {
            const field = jsonBatteryMappings[key];

            return {
                label: field[0],
                unit: field[1],
                scale: field[2],
                recommended: field[3],
                confident: true,
                format: 'json_value'
            };
        }

        let mapping = null;

        const grid = parts.slice(0, -1).some(part =>
            /^(grid|grid_meter|gridmeter|grid-meter)$/i.test(part)
        );

        if (
            profile === 'generic' &&
            grid &&
            Object.hasOwn(gridMappings, key)
        ) {
            mapping = gridMappings[key];
        }

        if (profile === 'venus' && parts[0] === 'N' && parts.length >= 5) {
            mapping = venusMappings[parts.slice(4).join('/')];
        }


        if (!mapping && Object.hasOwn(explicitMappings, key)) {
            mapping = explicitMappings[key];
        }

        if (!mapping && (
            profile === 'vedirect_raw' ||
            profile === 'vedirect_converted'
        )) {
            // H fields differ between battery monitors and MPPTs.
            // Only use battery history mappings for battery topics.
            const battery = /shunt|battery|bmv/i.test(
                parts.slice(0, -1).join('/')
            );

            if (
                Object.hasOwn(veDirectMappings, key) &&
                (!/^h[0-9]+$/.test(key) || battery)
            ) {
                mapping = [...veDirectMappings[key]];

                if (
                    profile === 'vedirect_converted' &&
                    ['v', 'i', 'ce'].includes(key)
                ) {
                    mapping[2] = 1;
                }

                if (
                    profile === 'vedirect_converted' &&
                    key === 'vpv'
                ) {
                    mapping[2] = 1;
                }
            }
        }


        const solar = /solar|mppt|solarcharger/i.test(
            parts.slice(0, -1).join('/')
        );

        if (
            solar &&
            ['vedirect_raw', 'vedirect_converted'].includes(profile) &&
            Object.hasOwn(solarMappings, key)
        ) {
            mapping = [...solarMappings[key]];

            if (
                profile === 'vedirect_converted' &&
                ['i', 'vpv'].includes(key)
            ) {
                mapping[2] = 1;
            }
        }

        if (Array.isArray(mapping)) {
            return {
                label: mapping[0],
                unit: mapping[1],
                scale: mapping[2],
                recommended: mapping[3],
                confident: true,
                format: jsonPath !== ''
                    ? (
                        mapping[4] === 'text' ||
                        mapping[4] === 'json_text'
                            ? 'json_text'
                            : 'json_value'
                    )
                    : mapping[4] || (
                        profile === 'venus' && parts[0] === 'N'
                            ? 'json_value'
                            : 'numeric'
                    )
            };
        }

        const victron = parts[0].toLowerCase() === 'victron';

        const label = victron && Object.hasOwn(abbreviationLabels, key)
            ? abbreviationLabels[key]
            : key.replace(/_/g, ' ')
                .replace(/\b\w/g, c => c.toUpperCase());

        return {
            label: label,
            unit: '',
            scale: 1,
            recommended: false,
            confident: false,
            format: jsonPath !== ''
                ? detectedFormat || 'json_value'
                : null
        };
    }

    window.VSMMeasurementMapping = { suggest, profiles, defaultProfile };

})();
