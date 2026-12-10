<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Command;

use OCA\VictronSolarMonitor\Service\CollectorHeartbeat;
use OCA\VictronSolarMonitor\Service\StreamCoordinator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class Status extends Command {

    public function __construct(
        private CollectorHeartbeat $heartbeat,
        private StreamCoordinator $coordinator
    ) {
        parent::__construct();
    }

    protected function configure(): void {

        $this->setName('victronsolarmonitor:status')
            ->setDescription(
                'Display collection mode and collector heartbeat status'
            );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {

        try {

            $status = [
                'mode' => $this->coordinator->getMode(),
                'heartbeatSupported' =>
                    $this->heartbeat->isSupported(),
                'collector' => $this->heartbeat->get(),
            ];

            $output->writeln(
                json_encode(
                    $status,
                    JSON_PRETTY_PRINT |
                    JSON_UNESCAPED_SLASHES |
                    JSON_THROW_ON_ERROR
                ),
                OutputInterface::OUTPUT_RAW
            );

            return 0;

        } catch (\Throwable $e) {

            $output->writeln(
                '<error>Unable to retrieve collector status.</error>'
            );

            return 1;
        }
    }
}
