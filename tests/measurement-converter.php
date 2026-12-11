<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/Service/MeasurementIdentity.php';

require_once __DIR__
    . '/../lib/Service/MeasurementConverter.php';

use OCA\VictronSolarMonitor\Service\MeasurementConverter;

$converter = new MeasurementConverter();

$tests = [
    ['Solar generation', '8', 'ppv', 'numeric',
        'W', 1, 'vedirect_converted', 8.0],

    ['Night-time solar generation', '0', 'ppv', 'numeric',
        'W', 1, 'vedirect_converted', 0.0],

    ['Converted panel voltage', '30.58', 'vpv', 'numeric',
        'V', 1, 'vedirect_converted', 30.58],

    ['Raw panel voltage', '30580', 'vpv', 'numeric',
        'V', 0.001, 'vedirect_raw', 30.58],

    ['Bulk charging', '3', 'cs', 'numeric',
        '', 1, 'vedirect_converted', 'Bulk'],

    ['Absorption charging', '4', 'cs', 'numeric',
        '', 1, 'vedirect_converted', 'Absorption'],

    ['Float charging', '5', 'cs', 'numeric',
        '', 1, 'vedirect_converted', 'Float'],

    ['Charger off', '0', 'cs', 'numeric',
        '', 1, 'vedirect_raw', 'Off'],

    ['MPPT active', '2', 'mppt', 'numeric',
        '', 1, 'vedirect_converted', 'MPPT active'],

    ['No charger errors', '0', 'err', 'numeric',
        '', 1, 'vedirect_converted', 'No errors'],

    ['Charger error code', '17', 'err', 'numeric',
        '', 1, 'vedirect_converted', 'Error code 17'],

    ['Unknown charging state', '99', 'cs', 'numeric',
        '', 1, 'vedirect_converted', 'Unknown code 99'],

    ['Invalid charging state', '3.5', 'cs', 'numeric',
        '', 1, 'vedirect_converted', null],

    ['Lifetime solar yield', '106314', 'h19', 'numeric',
        'kWh', 0.01, 'vedirect_converted', 1063.14],

    ['Daily solar yield', '13', 'h20', 'numeric',
        'kWh', 0.01, 'vedirect_converted', 0.13],


    ['Converted voltage', '26.036', 'v', 'numeric',
        'V', 1, 'vedirect_converted', 26.036],

    ['Converted current', '-6.142', 'i', 'numeric',
        'A', 1, 'vedirect_converted', -6.142],

    ['Converted capacity', '-107.98', 'ce', 'numeric',
        'Ah', 1, 'vedirect_converted', -107.98],

    ['State of charge', '469', 'soc', 'numeric',
        '%', 0.1, 'vedirect_converted', 46.9],

    ['Raw VE.Direct voltage', '26036', 'v', 'numeric',
        'V', 0.001, 'vedirect_raw', 26.036],

    ['Raw VE.Direct current', '-6142', 'i', 'numeric',
        'A', 0.001, 'vedirect_raw', -6.142],

    ['Raw VE.Direct capacity', '-107980', 'ce', 'numeric',
        'Ah', 0.001, 'vedirect_raw', -107.98],

    ['Battery power', '-160', 'p', 'numeric',
        'W', 1, 'vedirect_converted', -160.0],

    ['Time remaining', '735', 'ttg', 'numeric',
        'min', 1, 'vedirect_converted', 735.0],

    ['Unavailable time remaining', '-1', 'ttg', 'numeric',
        'min', 1, 'vedirect_raw', null],

    ['Firmware leading zero', '0419', 'fw', 'text',
        '', 1, 'vedirect_raw', '0419'],

    ['Hexadecimal product identifier', '0xA389', 'pid', 'text',
        '', 1, 'vedirect_raw', '0xA389'],

    ['Alarm status', 'OFF', 'alarm', 'text',
        '', 1, 'vedirect_raw', 'OFF'],

    ['Venus OS numeric', '{"value":26.036}', 'Voltage',
        'json_value', 'V', 1, 'venus', 26.036],

    ['Venus OS text', '{"value":"SmartShunt"}', 'ProductName',
        'json_text', '', 1, 'venus', 'SmartShunt'],

    ['Venus OS time remaining', '{"value":3600}', 'TimeToGo',
        'json_value', 'h', 1 / 3600, 'venus', 1.0],

    ['Venus OS null', '{"value":null}', 'Voltage',
        'json_value', 'V', 1, 'venus', null],

    ['Invalid JSON', '{"value":', 'Voltage',
        'json_value', 'V', 1, 'venus', null],

    ['Missing JSON value', '{"other":12}', 'Voltage',
        'json_value', 'V', 1, 'venus', null],

    ['Unavailable payload', 'unavailable', 'v', 'numeric',
        'V', 1, 'generic', null],

    ['Empty payload', '', 'v', 'numeric',
        'V', 1, 'generic', null],

    ['Valid zero', '0', 'p', 'numeric',
        'W', 1, 'generic', 0.0],

    ['Invalid hexadecimal numeric', '0xA389', 'pid', 'numeric',
        '', 1, 'generic', null],

    ['Invalid SOC', '1500', 'soc', 'numeric',
        '%', 0.1, 'vedirect_raw', null],

    ['Negative SOC', '-10', 'soc', 'numeric',
        '%', 0.1, 'vedirect_raw', null],

    ['Scientific notation', '1.25e3', 'p', 'numeric',
        'W', 1, 'generic', 1250.0],

    ['Boolean numeric rejected', '{"value":true}', 'Voltage',
        'json_value', 'V', 1, 'venus', null],

    ['Boolean text', '{"value":false}', 'Alarm',
        'json_text', '', 1, 'venus', 'false'],

    ['Invalid multiplier', '26', 'v', 'numeric',
        'V', '', 'generic', null],

    ['Historical capacity', '-227042', 'h1', 'numeric',
        'Ah', 0.001, 'vedirect_raw', -227.042],

    ['Historical energy', '163959', 'h17', 'numeric',
        'kWh', 0.01, 'vedirect_raw', 1639.59],

    ['Oversized payload', str_repeat('a', 2049), 'model', 'text',
        '', 1, 'generic', null],
];

$passed = 0;
$failed = 0;

foreach ($tests as $test) {

    [
        $name, $payload, $topic, $format,
        $unit, $scale, $profile, $expected
    ] = $test;

    $result = $converter->convert(
        $payload,
        [
            'topic' => $topic,
            'format' => $format,
            'unit' => $unit,
            'scale' => $scale,
        ],
        $profile
    );

    if ($expected === null) {
        $ok = !$result['valid'] && $result['value'] === null;
    } elseif (is_float($expected)) {
        $ok = $result['valid'] &&
            is_float($result['value']) &&
            abs($result['value'] - $expected) < 0.000001;
    } else {
        $ok = $result['valid'] &&
            $result['value'] === $expected;
    }

    if ($ok) {
        echo "[PASS] $name\n";
        $passed++;
    } else {
        echo "[FAIL] $name\n";
        echo '       Expected: ' . var_export($expected, true) . "\n";
        echo '       Received: ' . json_encode($result) . "\n";
        $failed++;
    }
}

echo "\n$passed passed, $failed failed.\n";

exit($failed > 0 ? 1 : 0);
