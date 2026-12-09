<?php

declare(strict_types=1);

namespace OCA\VictronSolarMonitor\Settings;

use OCP\Settings\IIconSection;
use OCP\IURLGenerator;

class AdminSection implements IIconSection {

    public function __construct(
        private IURLGenerator $urlGenerator
    ) {
    }

    public function getID(): string {
        return 'victronsolarmonitor';
    }

    public function getName(): string {
        return 'Victron Solar Monitor';
    }

    public function getPriority(): int {
        return 80;
    }

    public function getIcon(): string {
        return $this->urlGenerator->imagePath(
            'victronsolarmonitor',
            'app.svg'
        );
    }
}
