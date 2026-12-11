<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use OCA\VictronSolarMonitor\Controller\HistoricalEstimateController;
use OCA\VictronSolarMonitor\Service\DeviceConfig;
use OCA\VictronSolarMonitor\Service\StreamCoordinator;

final class TestEstimateStorage extends \OC\AllConfig {

    public string $stored = '[]';
    public bool $failRead = false;
    public int $reads = 0;
    public int $writes = 0;

    public function __construct() {
    }

    public function getAppValue($appName, $key, $default = '') {

        if (
            $appName !== 'victronsolarmonitor' ||
            $key !== 'monitored_devices'
        ) {
            throw new \LogicException(
                'Unexpected configuration key.'
            );
        }

        $this->reads++;

        if ($this->failRead) {
            throw new \RuntimeException(
                'Simulated configuration read failure.'
            );
        }

        return $this->stored;
    }

    public function setAppValue($appName, $key, $value) {

        $this->writes++;

        throw new \LogicException(
            'Estimator must not write configuration.'
        );
    }
}

final class TestEstimateStream extends StreamCoordinator {

    public string $mode = 'standard';
    public bool $failRead = false;

    public function __construct() {
    }

    public function getMode(): string {

        if ($this->failRead) {
            throw new \RuntimeException(
                'Simulated collection mode failure.'
            );
        }

        return $this->mode;
    }
}

final class TestEstimateRequest
    extends \OC\AppFramework\Http\Request {

    public function __construct() {
    }
}

$passed = 0;

function check(string $name, bool $condition): void {

    global $passed;

    if (!$condition) {
        throw new \RuntimeException("[FAIL] $name");
    }

    $passed++;

    echo "[PASS] $name\n";
}

function noStore($response): bool {

    $headers = array_change_key_case(
        $response->getHeaders(),
        CASE_LOWER
    );

    return ($headers['cache-control'] ?? null) === 'no-store';
}

function measurement(
    string $topic,
    array $overrides = []
): array {

    return array_replace([
        'topic' => $topic,
        'format' => 'numeric',
        'enabled' => true,
        'unit' => '',
        'scale' => 1,
    ], $overrides);
}

function device(
    array $measurements,
    string $profile = 'generic',
    bool $enabled = true
): array {

    return [
        'enabled' => $enabled,
        'profile' => $profile,
        'measurements' => $measurements,
    ];
}

$storage = new TestEstimateStorage();

$stream = new TestEstimateStream();

$controller = new HistoricalEstimateController(
    new TestEstimateRequest(),
    new DeviceConfig($storage),
    $stream
);

$response = $controller->index();

check('Empty configuration HTTP 200',
    $response->getStatus() === 200);

check('Empty configuration success',
    $response->getData()['success'] === true);

check('Empty configuration has zero measurements',
    $response->getData()['measurements'] === 0);

check('Standard collection mode returned',
    $response->getData()['mode'] === 'standard');

check('Successful response disables caching',
    noStore($response));

$devices = [
    device([
        measurement('battery/voltage'),
        measurement('battery/current'),
        measurement('battery/power'),
        measurement('battery/soc'),
        measurement('battery/name', [
            'format' => 'text',
        ]),
        measurement('battery/disabled', [
            'enabled' => false,
        ]),
    ]),
    device([
        measurement('lights/state', [
            'format' => 'json_value',
            'jsonPath' => '/voltage',
        ]),
        measurement('lights/state', [
            'format' => 'json_value',
            'jsonPath' => '/current',
        ]),
        measurement('lights/state', [
            'format' => 'json_value',
            'jsonPath' => '/power',
        ]),
        measurement('lights/state', [
            'format' => 'json_text',
            'jsonPath' => '/status',
        ]),
    ]),
    device([
        measurement('charger/cs'),
        measurement('charger/mppt'),
        measurement('charger/err'),
        measurement('charger/v'),
    ], 'vedirect_raw'),
    device([
        measurement('disabled/voltage'),
        measurement('disabled/current'),
    ], 'generic', false),
];

$storage->stored = json_encode(
    $devices,
    JSON_THROW_ON_ERROR
);

$stream->mode = 'realtime';

$response = $controller->index();

check('Configured devices HTTP 200',
    $response->getStatus() === 200);

check('Eligible numeric measurements counted correctly',
    $response->getData()['measurements'] === 8);

check('Real-time collection mode returned',
    $response->getData()['mode'] === 'realtime');

check('Response exposes only required fields',
    array_keys($response->getData()) === [
        'success',
        'measurements',
        'mode',
    ]);

check('Configured response disables caching',
    noStore($response));

$devices[0]['enabled'] = false;

$storage->stored = json_encode(
    $devices,
    JSON_THROW_ON_ERROR
);

$response = $controller->index();

check('Updated device configuration reflected immediately',
    $response->getData()['measurements'] === 4);

$stream->mode = 'standard';

$response = $controller->index();

check('Updated collection mode reflected immediately',
    $response->getData()['mode'] === 'standard');

$stream->mode = 'invalid';

$response = $controller->index();

check('Invalid collection mode HTTP 500',
    $response->getStatus() === 500);

check('Invalid collection mode reports failure',
    $response->getData()['success'] === false);

check('Invalid collection mode disables caching',
    noStore($response));

$stream->mode = 'realtime';
$stream->failRead = true;

$response = $controller->index();

check('Collection mode read failure HTTP 500',
    $response->getStatus() === 500);

check('Collection mode failure hides internal exception',
    $response->getData()['message'] ===
        'Unable to calculate historical storage estimates.');

check('Collection mode failure disables caching',
    noStore($response));

$stream->failRead = false;
$storage->failRead = true;

$response = $controller->index();

check('Device configuration read failure HTTP 500',
    $response->getStatus() === 500);

check('Device configuration failure reports failure',
    $response->getData()['success'] === false);

check('Device configuration failure hides internal exception',
    $response->getData()['message'] ===
        'Unable to calculate historical storage estimates.');

check('Device configuration failure disables caching',
    noStore($response));

$storage->failRead = false;

$storage->stored = '{invalid-json';

$response = $controller->index();

check('Corrupt device JSON HTTP 500',
    $response->getStatus() === 500);

check('Corrupt device JSON reports failure',
    $response->getData()['success'] === false);

check('Corrupt device JSON disables caching',
    noStore($response));

$storage->stored = 'null';

$response = $controller->index();

check('Invalid device configuration type HTTP 500',
    $response->getStatus() === 500);

$storage->stored = '[]';

$response = $controller->index();

check('Estimator recovers after configuration failures',
    $response->getStatus() === 200);

check('Recovered response returns zero measurements',
    $response->getData()['measurements'] === 0);

check('Recovered response returns correct mode',
    $response->getData()['mode'] === 'realtime');

check('Recovered response disables caching',
    noStore($response));

check('Estimator never writes configuration',
    $storage->writes === 0);

echo "\n$passed passed, 0 failed.\n";
