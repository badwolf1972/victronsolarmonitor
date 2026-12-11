<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function integrationConnection(): OC\DB\Connection {

    $factory = new OC\DB\ConnectionFactory(
        OCP\Server::get(OC\SystemConfig::class)
    );

    $connection = $factory->getConnection(
        'mysql',
        [
            'host' => 'localhost',
            'dbname' => 'vsm_integration_test',
            'user' => 'vsm_test',
            'password' => '',
            'tablePrefix' => 'oc_',
        ]
    );

    $database = $connection->fetchOne(
        'SELECT DATABASE()'
    );

    $account = $connection->fetchOne(
        'SELECT CURRENT_USER()'
    );

    if (
        $database !== 'vsm_integration_test' ||
        $account !== 'vsm_test@localhost'
    ) {
        throw new RuntimeException(
            'Database isolation check failed.'
        );
    }

    $connection->executeStatement(
        'SET SESSION innodb_lock_wait_timeout = 2'
    );

    return $connection;
}
