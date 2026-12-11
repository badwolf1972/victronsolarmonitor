<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use OCA\VictronSolarMonitor\Db\HistoricalSampleStore;
use OCA\VictronSolarMonitor\Db\HistoricalBusyException;
use OCA\VictronSolarMonitor\Service\HistoricalRecorder;
use OCA\VictronSolarMonitor\Service\HistoricalSettingsProvider;
use OCA\VictronSolarMonitor\Service\HistoricalWriteLock;
use OCA\VictronSolarMonitor\Service\HistoricalConfig;
use Psr\Clock\ClockInterface;
use Psr\Log\AbstractLogger;

final class RecorderTestClock implements ClockInterface {

    public int $timestamp = 1797008400;

    public function now(): DateTimeImmutable {

        return new DateTimeImmutable('@' . $this->timestamp);
    }
}

final class RecorderTestSettings implements HistoricalSettingsProvider {

    public array $settings = HistoricalConfig::DEFAULTS;

    public int $calls = 0;

    public bool $fail = false;

    public function get(): array {

        $this->calls++;

        if ($this->fail) {
            throw new RuntimeException('Simulated configuration failure');
        }

        return $this->settings;
    }
}

final class RecorderTestStore implements HistoricalSampleStore {

    public int $calls = 0;

    public array $samples = [];

    public bool $busy = false;

    public bool $fail = false;

    public function store(array $samples): array {

        $this->calls++;

        if ($this->busy) {
            throw new HistoricalBusyException('Simulated contention');
        }

        if ($this->fail) {
            throw new RuntimeException('Simulated database failure');
        }

        foreach ($samples as $sample) {
            $this->samples[] = $sample;
        }

        return [
            'received' => count($samples),
            'inserted' => count($samples),
            'duplicates' => 0,
            'late' => 0,
        ];
    }
}

final class RecorderTestLock implements HistoricalWriteLock {

    public bool $busy = false;

    public bool $held = false;

    public int $acquisitions = 0;

    public int $releases = 0;

    public function acquire(): ?string {

        $this->acquisitions++;

        if ($this->busy || $this->held) {
            return null;
        }

        $this->held = true;

        return 'test-lock-token';
    }

    public function release(string $token): void {

        if ($token !== 'test-lock-token' || !$this->held) {
            throw new LogicException('Invalid lock release');
        }

        $this->held = false;

        $this->releases++;
    }
}

final class RecorderTestLogger extends AbstractLogger {

    public array $messages = [];

    public bool $fail = false;

    public function log(
        $level,
        string|Stringable $message,
        array $context = []
    ): void {

        if ($this->fail) {
            throw new RuntimeException('Simulated logging failure');
        }

        $this->messages[] = [
            'level' => $level,
            'message' => (string) $message,
            'context' => $context,
        ];
    }
}

$passed = 0;

function check(bool $condition, string $message): void {

    global $passed;

    if (!$condition) {
        throw new RuntimeException("[FAIL] $message");
    }

    $passed++;

    echo "[PASS] $message\n";
}

$clock = new RecorderTestClock();
$settings = new RecorderTestSettings();
$store = new RecorderTestStore();
$lock = new RecorderTestLock();
$logger = new RecorderTestLogger();

$recorder = new HistoricalRecorder(
    $settings,
    $store,
    $logger,
    $lock,
    $clock
);

function snapshot(
    int $timestamp,
    array $overrides = [],
    array $collectionOverrides = []
): array {

    $reading = array_replace([
        'device' => 'test-battery',
        'topic' => 'test/battery/voltage',
        'jsonPath' => '',
        'label' => 'Battery voltage',
        'unit' => 'V',
        'profile' => 'generic',
        'format' => 'numeric',
        'scale' => 1,
        'valid' => true,
        'type' => 'numeric',
        'retained' => false,
        'value' => 26.75,
        'receivedAt' => $timestamp,
    ], $overrides);

    return array_replace([
        'success' => true,
        'historicalSourceId' => hash('sha256', 'test-source'),
        'readings' => [$reading],
    ], $collectionOverrides);
}

// Disabled recording.

$recorder->record(snapshot($clock->timestamp));

check($store->calls === 0,
    'Disabled recording avoids database writes');

check($lock->acquisitions === 0,
    'Disabled recording avoids lock acquisition');

// Normal recording.

$settings->settings['enabled'] = true;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === 1,
    'Fresh measurement stored');

check(count($store->samples) === 1,
    'One historical sample recorded');

check($store->samples[0]['numeric_value'] === 26.75,
    'Original numeric precision preserved');

check(!$lock->held && $lock->releases === 1,
    'Historical lock released after successful write');

// Duplicate suppression.

$recorder->record(snapshot($clock->timestamp));

check($store->calls === 1,
    'Repeated snapshot suppressed');

$clock->timestamp += 10;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === 1,
    'Additional reading in same bucket suppressed');

$clock->timestamp += 50;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === 2,
    'Next recording bucket accepted');

// Invalid and stale readings.

$clock->timestamp += 120;

$before = $store->calls;

$recorder->record(snapshot($clock->timestamp - 61));

check($store->calls === $before,
    'Stale measurement rejected');

$recorder->record(snapshot($clock->timestamp + 6));

check($store->calls === $before,
    'Future measurement rejected');

$recorder->record(snapshot(
    $clock->timestamp,
    ['valid' => false]
));

check($store->calls === $before,
    'Invalid measurement rejected');

$recorder->record(snapshot(
    $clock->timestamp,
    ['retained' => true]
));

check($store->calls === $before,
    'Retained MQTT measurement excluded');

$recorder->record(snapshot(
    $clock->timestamp,
    [],
    ['success' => false]
));

check($store->calls === $before,
    'Failed collection snapshot rejected');

$recorder->record(snapshot(
    $clock->timestamp,
    [],
    ['historicalSourceId' => 'invalid']
));

check($store->calls === $before,
    'Invalid MQTT source identity rejected');

// Historical cache lock contention.

$lock->busy = true;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before,
    'Occupied historical lock prevents database write');

$lock->busy = false;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before + 1,
    'Recording resumes after lock becomes available');

// Database transaction contention.

$clock->timestamp += 60;

$store->busy = true;

$before = $store->calls;
$warnings = count($logger->messages);

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before + 1,
    'Database contention handled');

check(!$lock->held,
    'Historical lock released after database contention');

check(count($logger->messages) === $warnings,
    'Normal contention does not generate warning');

$store->busy = false;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before + 2,
    'Database contention retried immediately');

// Database failure and recovery.

$clock->timestamp += 60;

$store->fail = true;

$recorder->record(snapshot($clock->timestamp));

check(!$lock->held,
    'Historical lock released after database failure');

check(count($logger->messages) === $warnings + 1,
    'Database failure logged');

$before = $store->calls;

$store->fail = false;

$clock->timestamp += 59;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before,
    'Database retry delay respected');

$clock->timestamp++;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before + 1,
    'Recording resumes after sixty seconds');

// Recording interval change.

$before = $store->calls;

$settings->settings['interval'] = 5;

$clock->timestamp += 5;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before + 1,
    'Changed recording interval takes effect');

// Different MQTT source.

$before = $store->calls;

$recorder->record(snapshot(
    $clock->timestamp,
    [],
    ['historicalSourceId' => hash('sha256', 'second-source')]
));

check($store->calls === $before + 1,
    'Different MQTT source recorded independently');

$last = count($store->samples) - 1;

check(
    $store->samples[$last]['identity'] !==
    $store->samples[$last - 1]['identity'],
    'Different source produces separate historical identity'
);

// Retained messages explicitly enabled.

$settings->settings['includeRetained'] = true;

$clock->timestamp += 5;

$before = $store->calls;

$recorder->record(snapshot(
    $clock->timestamp,
    ['retained' => true]
));

check($store->calls === $before + 1,
    'Retained messages accepted when explicitly enabled');

// Configuration failure.

$settings->fail = true;

$before = $store->calls;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before,
    'Configuration failure prevents database write');

$settings->fail = false;

$clock->timestamp += 60;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before + 1,
    'Recorder recovers from configuration failure');

// Simultaneous database and logging failure.

$clock->timestamp += 60;

$store->fail = true;
$logger->fail = true;

$recorder->record(snapshot($clock->timestamp));

check(!$lock->held,
    'Combined database and logging failure contained');

$store->fail = false;
$logger->fail = false;

$clock->timestamp += 60;

$before = $store->calls;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before + 1,
    'Recorder recovers after combined failure');

// Disable and re-enable recording.

$settings->settings['enabled'] = false;

$before = $store->calls;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before,
    'Recording can be disabled dynamically');

$settings->settings['enabled'] = true;

$clock->timestamp += 5;

$recorder->record(snapshot($clock->timestamp));

check($store->calls === $before + 1,
    'Recording can be re-enabled dynamically');

check(!$lock->held,
    'No historical lock left occupied');

echo "\n$passed historical recorder tests passed.\n";
