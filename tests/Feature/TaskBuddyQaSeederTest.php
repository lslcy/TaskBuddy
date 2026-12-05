<?php

namespace Tests\Feature;

use Database\Seeders\TaskBuddyQaSeeder;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use LogicException;
use PDO;
use PDOStatement;
use Tests\TestCase;

class TaskBuddyQaSeederTest extends TestCase
{
    public function test_qa_seed_requires_the_local_environment(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The TaskBuddy QA seeder requires APP_ENV=local.');

        $this->app->call([$this->app->make(TaskBuddyQaSeeder::class), 'run']);
    }

    public function test_qa_seed_rejects_the_application_database_configuration_before_connecting(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabaseName')->willReturn('taskbuddy_db');
        $connection->expects($this->never())->method('getPdo');
        DB::shouldReceive('connection')->once()->andReturn($connection);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The TaskBuddy QA seeder requires the taskbuddy_qa database.');

        $this->app->call([$this->app->make(TaskBuddyQaSeeder::class), 'run']);
    }

    public function test_qa_seed_rejects_a_pdo_connection_that_selects_the_application_database(): void
    {
        $this->app->detectEnvironment(fn (): string => 'local');

        $result = $this->createMock(PDOStatement::class);
        $result->method('fetchColumn')->willReturn('taskbuddy_db');
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->with(PDO::ATTR_DRIVER_NAME)->willReturn('mysql');
        $pdo->expects($this->once())->method('query')->with('SELECT DATABASE()')->willReturn($result);

        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabaseName')->willReturn('taskbuddy_qa');
        $connection->method('getPdo')->willReturn($pdo);
        $connection->expects($this->never())->method('transaction');
        DB::shouldReceive('connection')->once()->andReturn($connection);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The active MariaDB connection must select taskbuddy_qa');

        $this->app->call([$this->app->make(TaskBuddyQaSeeder::class), 'run']);
    }
}
