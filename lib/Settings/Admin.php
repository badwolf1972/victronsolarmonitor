<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Settings;

use OCP\Settings\ISettings;
use OCP\AppFramework\Http\TemplateResponse;
use OCA\VictronSolarMonitor\Service\BrokerConfig;

class Admin implements ISettings {

    public function __construct(
        private BrokerConfig $config
    ) {
    }

    public function getForm(): TemplateResponse {
        return new TemplateResponse(
            'victronsolarmonitor',
            'admin',
            $this->config->getPublic()
        );
    }

    public function getSection(): string {
        return 'victronsolarmonitor';
    }

    public function getPriority(): int {
        return 10;
    }
}
