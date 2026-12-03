<?php

namespace Tests\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PDO;

final class IsolatedDatabase
{
    public static function enforce(Application $app, string $expected = ':memory:'): Connection
    {
        self::assertAllowedTarget($expected);

        $manager = $app->make('db');
        $name = $manager->getDefaultConnection();
        $config = $app['config']->get("database.connections.{$name}");
        if (! is_array($config) || ($config['database'] ?? null) !== $expected || ! empty($config['url'])
            || isset($config['read']) || isset($config['write'])) {
            throw new LogicException('The configured database does not match the isolated target.');
        }

        $connection = $manager->connection($name);
        if (DB::connection() !== $connection
            || Model::getConnectionResolver()->connection() !== $connection
            || Schema::getConnection() !== $connection
            || $app->make('migrator')->getRepository()->getConnection() !== $connection
            || count($manager->getConnections()) !== 1) {
            throw new LogicException('Database, Eloquent, schema and migration connections must share the isolated connection.');
        }

        self::assertConnected($connection->getPdo(), $expected);
        $app['config']->set('database.connections', [$name => $config]);
        $connection->beforeExecuting(static function (string $query, array $bindings, Connection $active) use ($expected): void {
            self::assertConnected($active->getPdo(), $expected);
        });

        return $connection;
    }

    public static function assertAllowedTarget(string $expected): void
    {
        if ($expected === ':memory:' || preg_match('/\Ataskbuddy_inventory_qa_[a-f0-9]{12}\z/D', $expected)) {
            return;
        }

        $file = realpath($expected);
        $temp = realpath(sys_get_temp_dir());
        if ($file !== false && $temp !== false
            && $file === $expected
            && dirname($file, 2) === $temp
            && preg_match('/\Ataskbuddy-inventory-browser-[a-f0-9]{32}\z/D', basename(dirname($file)))
            && basename($file) === 'browser.sqlite') {
            return;
        }

        throw new LogicException('Testing requires a recognized isolated database. The application database is forbidden.');
    }

    public static function assertConnected(PDO $pdo, string $expected): void
    {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite' && ($expected === ':memory:' || str_ends_with($expected, 'browser.sqlite'))) {
            $databases = $pdo->query('PRAGMA database_list')->fetchAll(PDO::FETCH_ASSOC);
            $main = array_filter($databases, static fn (array $database): bool => $database['name'] !== 'temp');
            $actual = $main[0]['file'] ?? null;
            if (count($main) === 1 && ($main[0]['name'] ?? null) === 'main'
                && ($expected === ':memory:' ? $actual === '' : realpath((string) $actual) === $expected)) {
                return;
            }
        }

        if ($driver === 'mysql' && preg_match('/\Ataskbuddy_inventory_qa_[a-f0-9]{12}\z/D', $expected)
            && $pdo->query('SELECT DATABASE()')->fetchColumn() === $expected) {
            return;
        }

        throw new LogicException('The database selected by PDO does not match the isolated target.');
    }
}
