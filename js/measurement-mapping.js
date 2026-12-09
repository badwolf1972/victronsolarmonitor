(function () {
    'use strict';

    const explicitMappings = {
        voltage_v: ['Voltage', 'V', 1, true],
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
        'ProductName': ['Product name', '', 1, false],
        'FirmwareVersion': ['Firmware version', '', 1, false]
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

    function suggest(topic) {

        const parts = topic.split('/');
        const key = parts[parts.length - 1].toLowerCase();

        let mapping = null;

        if (parts[0] === 'N' && parts.length >= 5) {
            mapping = venusMappings[parts.slice(4).join('/')];
        }

        if (!mapping) {
            mapping = explicitMappings[key];
        }

        if (Array.isArray(mapping)) {
            return {
                label: mapping[0],
                unit: mapping[1],
                scale: mapping[2],
                recommended: mapping[3],
                confident: true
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
            confident: false
        };
    }

    window.VSMMeasurementMapping = { suggest };

})();
