<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Command;

use OCA\VictronSolarMonitor\Service\StreamCoordinator;
use OCA\VictronSolarMonitor\Service\CollectorHeartbeat;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Stream extends Command {

    private bool $running = true;

    private string $instanceId = '';
    private string $state = 'starting';
    private string $connection = 'unknown';
    private float $nextHeartbeat = 0;
    private array $statistics = [];

    public function __construct(
        private StreamCoordinator $coordinator,
        private CollectorHeartbeat $heartbeat
    ) {
        parent::__construct();
    }

    protected function configure(): void {

        $this->setName('victronsolarmonitor:stream')
            ->setDescription(
                'Run the real-time MQTT measurement collector'
            );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {

        if (!function_exists('pcntl_async_signals')) {

            $output->writeln(
                '<error>PHP PCNTL extension is required.</error>'
            );

            return 1;
        }

        pcntl_async_signals(true);

        pcntl_signal(SIGTERM, function (): void {
            $this->running = false;
        });

        pcntl_signal(SIGINT, function (): void {
            $this->running = false;
        });

        $output->writeln(
            '<info>Victron Solar Monitor streaming service started.</info>'
        );

        if (!$this->heartbeat->isSupported()) {
            $output->writeln(
                '<error>Compatible shared locking cache required.</error>'
            );
            return 1;
        }

        $this->instanceId = bin2hex(random_bytes(16));

        if (!$this->heartbeat->acquire($this->instanceId)) {
            $output->writeln(
                '<error>Another streaming collector owns the service.</error>'
            );
            return 1;
        }

        try {

            $this->publishHeartbeat(true);

            $retryDelay = 5;
            $lastState = '';
            $lastReport = 0;
            $totalMessages = 0;
            $totalSnapshots = 0;

            while ($this->running) {

                try {

                    $state = $this->coordinator->stream(
                        function (): bool {
                            $this->publishHeartbeat();
                            return $this->running;
                        },
                        function (array $snapshot) use (
                            $output,
                            &$retryDelay,
                            &$lastReport,
                            &$totalMessages,
                            &$totalSnapshots
                        ): void {

                            $retryDelay = 5;

                            $totalMessages += $snapshot['messageCount'];
                            $totalSnapshots++;

                            $this->statistics = [
                                'messageCount' => $snapshot['messageCount'],
                                'readingCount' => $snapshot['readingCount'],
                                'expectedCount' => count($snapshot['expected']),
                                'subscriptionCount' => $snapshot['subscriptionCount'],
                                'snapshotAt' => $snapshot['collectedAt'],
                            ];

                            $this->publishHeartbeat(true);

                            if (
                                !$output->isVerbose() &&
                                time() - $lastReport < 60
                            ) {
                                return;
                            }

                            $lastReport = time();

                            $output->writeln(sprintf(
                                '[%s] Messages: %d | Snapshots: %d | Measurements: %d/%d',
                                date('Y-m-d H:i:s'),
                                $totalMessages,
                                $totalSnapshots,
                                $snapshot['readingCount'],
                                count($snapshot['expected'])
                            ));

                            $totalMessages = 0;
                            $totalSnapshots = 0;
                        },
                        function (string $connection): void {
                            $this->connection = $connection;

                            $this->state = match ($connection) {
                                'connected' => 'collecting',
                                'connecting' => 'connecting',
                                default => 'waiting',
                            };

                            $this->publishHeartbeat(true);
                        }
                    );

                    $this->state = match ($state) {
                        'disabled' => 'standby',
                        'busy' => 'busy',
                        'empty' => 'no_measurements',
                        default => 'waiting',
                    };

                    $this->connection = 'disconnected';

                    if ($state !== 'completed') {
                        $this->statistics = [];
                    }

                    $this->publishHeartbeat(true);

                    if ($state !== $lastState) {

                        $output->writeln(
                            'Collector state: ' . $state
                        );

                        $lastState = $state;

                        if ($state !== 'completed') {
                            $lastReport = 0;
                            $totalMessages = 0;
                            $totalSnapshots = 0;
                        }
                    }

                    $retryDelay = 5;

                    $this->wait(
                        $state === 'completed' ? 1 : 5
                    );

                } catch (\Throwable $e) {

                    $this->state = 'reconnecting';
                    $this->connection = 'disconnected';
                    $this->statistics = [];

                    $this->publishHeartbeat(true);

                    $output->writeln(
                        'Streaming error: ' . get_class($e),
                        OutputInterface::OUTPUT_RAW
                    );

                    $output->writeln(
                        'Retrying in ' . $retryDelay . ' seconds.'
                    );

                    $this->wait($retryDelay);

                    $retryDelay = min(
                        60,
                        $retryDelay * 2
                    );
                }
            }

            $output->writeln(
                '<info>Streaming service stopped cleanly.</info>'
            );

            return 0;

        } catch (\Throwable $e) {

            $output->writeln(
                '<error>Collector heartbeat or ownership failure.</error>'
            );

            return 1;

        } finally {

            try {
                $this->state = 'stopped';
                $this->connection = 'disconnected';
                $this->publishHeartbeat(true);
            } catch (\Throwable $e) {
                // Ownership or cache may no longer be available.
            }

            try {
                $this->heartbeat->release($this->instanceId);
            } catch (\Throwable $e) {
                // Ownership will expire automatically.
            }
        }
    }

    private function publishHeartbeat(bool $force = false): void {

        if (!$force && microtime(true) < $this->nextHeartbeat) {
            return;
        }

        $this->heartbeat->update(
            $this->instanceId,
            $this->state,
            $this->connection,
            $this->statistics
        );

        $this->nextHeartbeat = microtime(true) + 5;
    }

    private function wait(int $seconds): void {

        $until = microtime(true) + $seconds;

        while (
            $this->running &&
            microtime(true) < $until
        ) {
            $this->publishHeartbeat();
            usleep(200000);
        }
    }
}
