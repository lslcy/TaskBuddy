<?php

namespace Tests\Unit;

use LogicException;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsolatedDatabase;

class DatabaseIsolationTest extends TestCase
{
    public function test_the_application_database_is_not_an_allowed_test_target(): void
    {
        $this->expectException(LogicException::class);
        IsolatedDatabase::assertAllowedTarget('taskbuddy_db');
    }

    public function test_unrecognized_database_names_are_rejected(): void
    {
        $this->expectException(LogicException::class);
        IsolatedDatabase::assertAllowedTarget('pretend_test_db');
    }

    public function test_a_pdo_that_does_not_match_the_selected_target_is_rejected(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $this->expectException(LogicException::class);
        IsolatedDatabase::assertConnected($pdo, 'taskbuddy_inventory_qa_123456abcdef');
    }

    public function test_a_sqlite_connection_cannot_attach_other_databases(): void
    {
        $pdo = new PDO('sqlite::memory:');
        IsolatedDatabase::assertConnected($pdo, ':memory:');
        $pdo->exec("ATTACH DATABASE ':memory:' AS extra");
        $this->expectException(LogicException::class);
        IsolatedDatabase::assertConnected($pdo, ':memory:');
    }
}
