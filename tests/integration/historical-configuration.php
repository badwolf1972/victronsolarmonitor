<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use OCA\VictronSolarMonitor\Controller\HistoricalConfigurationController;
use OCA\VictronSolarMonitor\Service\HistoricalConfig;

final class TestHistoricalConfigStorage extends \OC\AllConfig {

    public string $stored = '{}';
    public bool $failRead = false;
    public bool $failWrite = false;
    public int $writes = 0;

    public function __construct() {
    }

    public function getAppValue($appName, $key, $default = '') {

        if (
            $appName !== 'victronsolarmonitor' ||
            $key !== 'historical_config'
        ) {
            throw new \LogicException('Unexpected configuration key.');
        }

        if ($this->failRead) {
            throw new \RuntimeException('Simulated read failure.');
        }

        return $this->stored;
    }

    public function setAppValue($appName, $key, $value) {

        if (
            $appName !== 'victronsolarmonitor' ||
            $key !== 'historical_config'
        ) {
            throw new \LogicException('Unexpected configuration key.');
        }

        if ($this->failWrite) {
            throw new \RuntimeException('Simulated write failure.');
        }

        $this->stored = (string) $value;
        $this->writes++;
    }
}

final class TestHistoricalAppConfig extends \OC\AppConfig {

    public int $refreshes = 0;

    public function __construct() {
    }

    public function clearCache(bool $reload = false): void {

        if (!$reload) {
            throw new \LogicException('Expected configuration reload.');
        }

        $this->refreshes++;
    }
}

final class TestHistoricalRequest extends \OC\AppFramework\Http\Request {

    public mixed $settings = null;

    public function __construct() {
    }

    public function getParam(string $key, $default = null) {

        return $key === 'settings'
            ? $this->settings
            : $default;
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

$storage = new TestHistoricalConfigStorage();
$appConfig = new TestHistoricalAppConfig();
$request = new TestHistoricalRequest();

$config = new HistoricalConfig($storage, $appConfig);

$controller = new HistoricalConfigurationController(
    'victronsolarmonitor',
    $request,
    $config
);

$response = $controller->index();

check('Default configuration HTTP 200',
    $response->getStatus() === 200);

check('Default configuration success',
    $response->getData()['success'] === true);

check('Default settings returned',
    $response->getData()['settings'] === HistoricalConfig::DEFAULTS);

check('Configuration GET disables caching',
    noStore($response));

check('Reading configuration does not write settings',
    $storage->writes === 0);

$settings = array_replace(HistoricalConfig::DEFAULTS, [
    'enabled' => true,
    'interval' => 15,
    'rawRetentionDays' => 90,
    'hourlyRetentionDays' => 730,
    'dailyRetentionDays' => 3650,
    'includeRetained' => true,
]);

$request->settings = $settings;

$response = $controller->save();

check('Valid configuration HTTP 200',
    $response->getStatus() === 200);

check('Valid configuration success',
    $response->getData()['success'] === true);

check('Saved settings returned',
    $response->getData()['settings'] === $settings);

check('Configuration POST disables caching',
    noStore($response));

check('Configuration written exactly once',
    $storage->writes === 1);

check('Stored JSON matches submitted settings',
    json_decode($storage->stored, true) === $settings);

check('Saved configuration can be retrieved',
    $controller->index()->getData()['settings'] === $settings);

$original = $storage->stored;

$invalidCases = [
    'Missing settings' => null,
    'String settings' => 'invalid',
    'Empty settings' => [],
    'Incomplete settings' => ['enabled' => true],
    'Unknown setting' => array_replace($settings, [
        'unexpected' => true,
    ]),
    'Invalid interval' => array_replace($settings, [
        'interval' => 17,
    ]),
    'String interval' => array_replace($settings, [
        'interval' => '60',
    ]),
    'Invalid raw retention' => array_replace($settings, [
        'rawRetentionDays' => 366,
    ]),
    'Invalid hourly retention' => array_replace($settings, [
        'hourlyRetentionDays' => 0,
    ]),
    'Invalid daily retention' => array_replace($settings, [
        'dailyRetentionDays' => -1,
    ]),
    'Invalid enabled flag' => array_replace($settings, [
        'enabled' => 'true',
    ]),
    'Invalid retained flag' => array_replace($settings, [
        'includeRetained' => 1,
    ]),
];

foreach ($invalidCases as $name => $invalid) {

    $request->settings = $invalid;

    $response = $controller->save();

    check("$name rejected with HTTP 400",
        $response->getStatus() === 400 &&
        $response->getData()['success'] === false);

    check("$name preserves stored configuration",
        $storage->stored === $original &&
        $storage->writes === 1);

    check("$name response disables caching",
        noStore($response));
}

$storage->failRead = true;

$response = $controller->index();

check('Configuration read failure HTTP 500',
    $response->getStatus() === 500);

check('Read failure hides internal exception',
    $response->getData()['message'] ===
        'Unable to retrieve historical settings.');

check('Read failure disables caching',
    noStore($response));

$request->settings = HistoricalConfig::DEFAULTS;

$response = $controller->save();

check('Save with unavailable configuration HTTP 500',
    $response->getStatus() === 500);

check('Read failure prevents configuration write',
    $storage->stored === $original &&
    $storage->writes === 1);

$storage->failRead = false;
$storage->failWrite = true;

$response = $controller->save();

check('Configuration write failure HTTP 500',
    $response->getStatus() === 500);

check('Write failure hides internal exception',
    $response->getData()['message'] ===
        'Unable to save historical settings.');

check('Write failure preserves previous settings',
    $storage->stored === $original &&
    $storage->writes === 1);

check('Write failure disables caching',
    noStore($response));

$storage->failWrite = false;

$response = $controller->save();

check('Configuration save recovers after failure',
    $response->getStatus() === 200 &&
    $response->getData()['settings'] === HistoricalConfig::DEFAULTS);

check('Recording can be disabled again',
    $config->get()['enabled'] === false);

check('Configuration cache was refreshed',
    $appConfig->refreshes > 0);

$storage->stored = '{invalid-json';

$response = $controller->index();

check('Corrupt stored configuration HTTP 500',
    $response->getStatus() === 500 &&
    $response->getData()['success'] === false);

$storage->stored = '{}';

check('Configuration read recovers',
    $controller->index()->getData()['settings'] ===
        HistoricalConfig::DEFAULTS);

echo "\n$passed passed, 0 failed.\n";
