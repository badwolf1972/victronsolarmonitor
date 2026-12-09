<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\BackgroundJob;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IConfig;
use Psr\Log\LoggerInterface;
use OCA\VictronSolarMonitor\Service\BrokerConfig;
use OCA\VictronSolarMonitor\Service\CollectionCoordinator;

class CollectReadings extends TimedJob {

    public function __construct(
        ITimeFactory $time,
        private IConfig $config,
        private BrokerConfig $broker,
        private CollectionCoordinator $coordinator,
        private LoggerInterface $logger
    ) {
        parent::__construct($time);

        $this->setInterval(240);
        $this->setAllowParallelRuns(false);
    }

    protected function run($argument): void {

        $mode = $this->config->getAppValue(
            'victronsolarmonitor',
            'collection_mode',
            'standard'
        );

        if ($mode !== 'standard') {
            return;
        }

        try {

            $settings = $this->broker->get();

            if ($settings['host'] === '') {
                return;
            }

            $this->coordinator->collect(5);

        } catch (\Throwable $e) {

            $this->logger->warning(
                'Victron Solar Monitor automatic collection failed.',
                [
                    'app' => 'victronsolarmonitor',
                    'exceptionType' => get_class($e),
                ]
            );
        }
    }
}
