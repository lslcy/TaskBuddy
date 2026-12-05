<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('point_wallets', fn (Blueprint $table) => $table->unsignedBigInteger('reserved_points')->default(0));
        Schema::table('dispenser_compartments', fn (Blueprint $table) => $table->unsignedInteger('reserved_quantity')->default(0));
        Schema::table('point_transactions', function (Blueprint $table): void {
            $table->foreignId('redemption_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });

        $this->removeCheck('inventory_movements', 'inventory_movements_valid_delta');
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->enum('type', ['restock', 'adjustment', 'configuration', 'redemption'])->change();
            $table->foreignId('redemption_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });

        $this->check('point_wallets', 'wallets_valid_reservation', 'reserved_points BETWEEN 0 AND balance',
            ['reserved_points', 'balance']);
        $this->check('dispenser_compartments', 'compartments_valid_reservation', 'reserved_quantity BETWEEN 0 AND stock_quantity',
            ['reserved_quantity', 'stock_quantity']);
        $this->check('point_transactions', 'points_valid_redemption_link', "
            (type = 'redeemed' AND redemption_id IS NOT NULL AND amount > 0 AND submission_id IS NULL AND task_assignment_id IS NULL)
            OR (type <> 'redeemed' AND redemption_id IS NULL)
        ", ['type', 'redemption_id', 'amount', 'submission_id', 'task_assignment_id']);
        $this->inventoryCheck(true);
    }

    public function down(): void
    {
        if (DB::table('redemptions')->exists()) {
            throw new LogicException('A populated redemption ledger cannot be rolled back.');
        }

        $this->removeCheck('point_transactions', 'points_valid_redemption_link');
        $this->removeCheck('inventory_movements', 'inventory_movements_valid_delta');
        foreach (['point_transactions', 'inventory_movements'] as $ledger) {
            Schema::table($ledger, function (Blueprint $table): void {
                $table->dropForeign(['redemption_id']);
                $table->dropUnique(['redemption_id']);
                $table->dropColumn('redemption_id');
            });
        }
        Schema::table('inventory_movements', fn (Blueprint $table) => $table->enum('type', ['restock', 'adjustment', 'configuration'])->change());
        $this->inventoryCheck(false);
        $this->removeCheck('point_wallets', 'wallets_valid_reservation');
        $this->removeCheck('dispenser_compartments', 'compartments_valid_reservation');
        Schema::table('point_wallets', fn (Blueprint $table) => $table->dropColumn('reserved_points'));
        Schema::table('dispenser_compartments', fn (Blueprint $table) => $table->dropColumn('reserved_quantity'));
    }

    private function inventoryCheck(bool $withRedemption): void
    {
        $regular = "
            ((type = 'configuration' AND quantity_delta = 0 AND metadata IS NOT NULL)
            OR (type = 'restock' AND quantity_delta > 0 AND reward_id IS NOT NULL)
            OR (type = 'adjustment' AND quantity_delta <> 0 AND reward_id IS NOT NULL))
        ";
        $type = $withRedemption
            ? "((redemption_id IS NULL AND {$regular}) OR (redemption_id IS NOT NULL AND type = 'redemption' AND quantity_delta = -1 AND reward_id IS NOT NULL))"
            : $regular;
        $columns = ['stock_before', 'stock_after', 'quantity_delta', 'reason', 'type', 'metadata', 'reward_id'];
        if ($withRedemption) {
            $columns[] = 'redemption_id';
        }

        $this->check('inventory_movements', 'inventory_movements_valid_delta', "
            stock_before BETWEEN 0 AND 2147483647 AND stock_after BETWEEN 0 AND 2147483647
            AND stock_before + quantity_delta = stock_after AND length(trim(reason)) > 0 AND {$type}
        ", $columns);
    }

    /** @param list<string> $columns */
    private function check(string $table, string $name, string $condition, array $columns): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");

            return;
        }

        $condition = preg_replace('/\b('.implode('|', $columns).')\b/', 'NEW.$1', $condition);
        foreach (['INSERT', 'UPDATE'] as $action) {
            DB::unprepared("CREATE TRIGGER {$name}_{$action} BEFORE {$action} ON {$table}
                WHEN NOT ({$condition}) BEGIN SELECT RAISE(ABORT, '{$name}'); END");
        }
    }

    private function removeCheck(string $table, string $name): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT {$name}");

            return;
        }

        foreach (['insert', 'update'] as $action) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}_{$action}");
        }
    }
};
