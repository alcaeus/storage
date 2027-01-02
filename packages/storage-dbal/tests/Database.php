<?php

declare(strict_types=1);

namespace Alcaeus\Tests\Storage\DBAL;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Tools\DsnParser;

use function array_reverse;
use function getenv;

/** Connects to the database that DATABASE_URL names, or to SQLite in memory */
final class Database
{
    public static function connect(): Connection
    {
        $url = getenv('DATABASE_URL');
        $parser = new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql']);
        $connection = DriverManager::getConnection(
            $url === false || $url === '' ? ['driver' => 'pdo_sqlite', 'memory' => true] : $parser->parse($url),
        );

        if ($connection->getDatabasePlatform() instanceof SQLitePlatform) {
            $connection->executeStatement('PRAGMA foreign_keys = ON');
        }

        return $connection;
    }

    /** Replaces the tables of the schema, which may exist from an earlier run */
    public static function create(Connection $connection, Schema $schema): void
    {
        $manager = $connection->createSchemaManager();

        // Referencing tables come last in the schema, so they are dropped first
        foreach (array_reverse($schema->getTables()) as $table) {
            if (! $manager->tablesExist([$table->getName()])) {
                continue;
            }

            $manager->dropTable($table->getName());
        }

        $manager->createSchemaObjects($schema);
    }
}
