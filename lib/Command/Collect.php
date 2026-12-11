<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Command;

use OCA\VictronSolarMonitor\Service\CollectionCoordinator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class Collect extends Command {

    public function __construct(
        private CollectionCoordinator $coordinator
    ) {
        parent::__construct();
    }

    protected function configure(): void {

        $this->setName('victronsolarmonitor:collect')
            ->setDescription('Collect selected MQTT measurements')
            ->addOption(
                'duration',
                null,
                InputOption::VALUE_REQUIRED,
                'Collection duration in seconds (1-30)',
                '10'
            )
            ->addOption(
                'json',
                null,
                InputOption::VALUE_NONE,
                'Display readings as JSON'
            );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {

        $duration = filter_var(
            $input->getOption('duration'),
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                    'max_range' => 30,
                ],
            ]
        );

        if ($duration === false) {
            $output->writeln(
                '<error>Duration must be between 1 and 30 seconds.</error>'
            );

            return 1;
        }

        try {

            $collection = $this->coordinator->collect($duration);

            if (!empty($collection['busy'])) {
                $output->writeln(
                    '<comment>' .
                    ($collection['message'] ??
                        'Collection is currently unavailable.') .
                    '</comment>'
                );

                return 0;
            }

            $cached = $collection;

            if ($input->getOption('json')) {
                $output->writeln(
                    json_encode(
                        $cached,
                        JSON_PRETTY_PRINT |
                        JSON_UNESCAPED_SLASHES |
                        JSON_UNESCAPED_UNICODE |
                        JSON_THROW_ON_ERROR
                    ),
                    OutputInterface::OUTPUT_RAW
                );

                return 0;
            }

            $output->writeln(
                '<info>MQTT collection completed.</info>'
            );

            $output->writeln(
                'Subscriptions: ' .
                $collection['subscriptionCount']
            );

            $output->writeln(
                'Messages received: ' .
                $collection['messageCount']
            );

            $output->writeln(
                'Measurements collected: ' .
                $collection['readingCount'] . ' / ' .
                ($collection['expectedCount'] ??
                    $collection['cachedReadingCount'])
            );

            $output->writeln(
                'Measurements in cache: ' .
                $cached['cachedReadingCount']
            );

            $output->writeln('');

            foreach ($cached['readings'] as $reading) {

                $value = $reading['valid']
                    ? (string) $reading['value']
                    : 'Unavailable (' . $reading['error'] . ')';

                $line = sprintf(
                    '%s | %s: %s %s%s',
                    $reading['device'],
                    $reading['label'],
                    $value,
                    $reading['unit'],
                    $reading['retained'] ? ' [retained]' : ''
                );

                $output->writeln(
                    $line,
                    OutputInterface::OUTPUT_RAW
                );
            }

            $output->writeln('');
            $output->writeln(
                '<info>Latest readings cache verified.</info>'
            );

            return 0;

        } catch (\Throwable $e) {

            $output->writeln(
                'Collection failed: ' . get_class($e),
                OutputInterface::OUTPUT_RAW
            );

            return 1;
        }
    }
}
