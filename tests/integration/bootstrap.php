<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    throw new RuntimeException('CLI execution only.');
}

$root = getenv('HOME')
    . '/nextcloud-development/integration-nextcloud';

require_once $root . '/3rdparty/autoload.php';
require_once $root . '/lib/composer/autoload.php';
require_once $root . '/lib/OC.php';

OC::$CLI = true;
OC::$SERVERROOT = $root;

$config = new OC\Config($root . '/config/');
$systemConfig = new OC\SystemConfig($config);

$required = [
    'dbtype' => 'mysql',
    'dbname' => 'vsm_integration_test',
    'dbuser' => 'vsm_test',
    'dbhost' => 'localhost',
    'dbpassword' => '',
    'dbtableprefix' => 'oc_',
];

foreach ($required as $key => $value) {
    if ($systemConfig->getValue($key) !== $value) {
        throw new RuntimeException(
            "Unsafe integration configuration: $key"
        );
    }
}

OC::$server = new OC\Server('', $config);

OC::$server->registerService(
    OC\SystemConfig::class,
    fn () => $systemConfig
);

OC::$server->registerService(
    Psr\Log\LoggerInterface::class,
    fn () => new Psr\Log\NullLogger()
);

OC::$server->registerService(
    OCP\Profiler\IProfiler::class,
    fn () => new OC\Profiler\Profiler($systemConfig)
);

OC::$server->registerService(
    OCP\IRequestId::class,
    fn () => new class implements OCP\IRequestId {
        public function getId(): string {
            return 'vsm-integration-test';
        }
    }
);

spl_autoload_register(
    static function (string $class): void {

        $prefix = 'OCA\\VictronSolarMonitor\\';

        if (!str_starts_with($class, $prefix)) {
            return;
        }

        $relative = substr($class, strlen($prefix));

        $file = dirname(__DIR__, 2)
            . '/lib/'
            . str_replace('\\', '/', $relative)
            . '.php';

        if (is_file($file)) {
            require_once $file;
        }
    }
);

echo "[PASS] Isolated integration bootstrap loaded.\n";
