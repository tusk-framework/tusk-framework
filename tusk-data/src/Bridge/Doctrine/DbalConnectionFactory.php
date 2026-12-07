<?php

namespace Tusk\Data\Bridge\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\ORMSetup;
use Tusk\Config\Env;
use Tusk\Contracts\Attributes\Factory;

#[Factory(provides: Connection::class, scope: 'singleton')]
class DbalConnectionFactory
{
    public function __invoke(): Connection
    {
        $paths = array_filter(explode(',', Env::get('DB_ENTITY_PATHS', getcwd() . '/src/Domain')));
        $isDevMode = Env::get('APP_ENV', 'development') !== 'production';

        $config = ORMSetup::createAttributeMetadataConfiguration($paths, $isDevMode);

        $dbParams = [
            'driver'   => Env::get('DB_DRIVER', 'pdo_sqlite'),
            'host'     => Env::get('DB_HOST', '127.0.0.1'),
            'port'     => Env::get('DB_PORT', 3306),
            'user'     => Env::get('DB_USER', 'root'),
            'password' => Env::get('DB_PASSWORD', ''),
            'dbname'   => Env::get('DB_NAME', 'tusk'),
        ];

        if ($dbParams['driver'] === 'pdo_sqlite') {
            $dbParams['path'] = Env::get('DB_PATH', getcwd() . '/database/database.sqlite');
        }

        return DriverManager::getConnection($dbParams, $config);
    }
}
