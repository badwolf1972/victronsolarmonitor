<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Command;

use OCA\VictronSolarMonitor\Service\StreamCoordinator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Stream extends Command {

    private bool $running = true;

    public function __construct(
        private StreamCoordinator $coordinator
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

        $retryDelay = 5;
        $lastState = '';
        $lastReport = 0;
        $totalMessages = 0;
        $totalSnapshots = 0;

        while ($this->running) {

            try {

                $state = $this->coordinator->stream(
                    fn (): bool => $this->running,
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
                    }
                );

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
    }

    private function wait(int $seconds): void {

        $until = microtime(true) + $seconds;

        while (
            $this->running &&
            microtime(true) < $until
        ) {
            usleep(200000);
        }
    }
}
