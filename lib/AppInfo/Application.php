<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\AppInfo;

use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCA\VictronSolarMonitor\Db\HistoricalRollupStore;
use OCA\VictronSolarMonitor\Db\HistoricalRollupRepository;
use OCA\VictronSolarMonitor\Db\HistoricalRetentionStore;
use OCA\VictronSolarMonitor\Db\HistoricalRetentionRepository;
use OCA\VictronSolarMonitor\Db\HistoricalSampleStore;
use OCA\VictronSolarMonitor\Db\HistoricalRepository;
use OCA\VictronSolarMonitor\Service\HistoricalSettingsProvider;
use OCA\VictronSolarMonitor\Service\HistoricalConfig;
use OCA\VictronSolarMonitor\Service\HistoricalWriteLock;
use OCA\VictronSolarMonitor\Service\HistoricalLock;

class Application extends App implements IBootstrap {

    public const APP_ID = 'victronsolarmonitor';

    public function __construct(array $urlParams = []) {

        parent::__construct(self::APP_ID, $urlParams);
    }

    public function register(
        IRegistrationContext $context
    ): void {

        $context->registerServiceAlias(
            HistoricalRollupStore::class,
            HistoricalRollupRepository::class
        );

        $context->registerServiceAlias(
            HistoricalRetentionStore::class,
            HistoricalRetentionRepository::class
        );

        $context->registerServiceAlias(
            HistoricalSampleStore::class,
            HistoricalRepository::class
        );

        $context->registerServiceAlias(
            HistoricalSettingsProvider::class,
            HistoricalConfig::class
        );

        $context->registerServiceAlias(
            HistoricalWriteLock::class,
            HistoricalLock::class
        );
    }

    public function boot(IBootContext $context): void {
    }
}
