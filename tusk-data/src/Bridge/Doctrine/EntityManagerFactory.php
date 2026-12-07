<?php

namespace Tusk\Data\Bridge\Doctrine;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Tusk\Config\Env;
use Tusk\Contracts\Attributes\Factory;

#[Factory(provides: EntityManagerInterface::class, scope: 'request')]
class EntityManagerFactory
{
    private ?Configuration $configuration = null;

    public function __construct(
        private ?Connection $connection = null,
    ) {}

    public function __invoke(): EntityManagerInterface
    {
        $config = $this->configuration ??= $this->createConfiguration();

        if ($this->connection === null) {
            $this->connection = DriverManager::getConnection($this->buildDbParams(), $config);
        }

        return new EntityManager($this->connection, $config);
    }

    private function createConfiguration(): Configuration
    {
        $paths = array_filter(explode(',', Env::get('DB_ENTITY_PATHS', getcwd() . '/src/Domain')));
        $isDevMode = Env::get('APP_ENV', 'development') !== 'production';

        return ORMSetup::createAttributeMetadataConfiguration($paths, $isDevMode);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDbParams(): array
    {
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

        return $dbParams;
    }
}
