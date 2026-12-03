<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rewards', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->text('description');
            $table->unsignedInteger('points_cost');
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'name']);
        });

        Schema::create('dispenser_compartments', function (Blueprint $table): void {
            $table->id();
            $table->enum('code', ['A', 'B', 'C', 'D'])->unique();
            $table->foreignId('reward_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('capacity')->nullable();
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->unsignedInteger('low_stock_threshold')->default(0);
            $table->boolean('is_enabled')->default(false);
            $table->timestamps();
            $table->index(['reward_id', 'is_enabled']);
        });

        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('compartment_id')->constrained('dispenser_compartments')->restrictOnDelete();
            $table->foreignId('reward_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->enum('type', ['restock', 'adjustment', 'configuration']);
            $table->integer('quantity_delta');
            $table->unsignedInteger('stock_before');
            $table->unsignedInteger('stock_after');
            $table->string('reason', 500);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at');
            $table->index(['compartment_id', 'id']);
            $table->index(['type', 'id']);
        });

        $this->constraint('rewards', 'rewards_valid_price', 'points_cost BETWEEN 1 AND 2147483647');
        $this->constraint('dispenser_compartments', 'compartments_valid_inventory', '
            stock_quantity BETWEEN 0 AND 2147483647 AND low_stock_threshold BETWEEN 0 AND 2147483647
            AND (capacity IS NULL OR (capacity BETWEEN 1 AND 2147483647 AND capacity >= stock_quantity AND capacity >= low_stock_threshold))
            AND (capacity IS NOT NULL OR (stock_quantity = 0 AND low_stock_threshold = 0 AND is_enabled = 0))
            AND (reward_id IS NOT NULL OR (stock_quantity = 0 AND is_enabled = 0))
        ', ['stock_quantity', 'low_stock_threshold', 'capacity', 'is_enabled', 'reward_id']);
        $this->constraint('inventory_movements', 'inventory_movements_valid_delta', "
            stock_before BETWEEN 0 AND 2147483647 AND stock_after BETWEEN 0 AND 2147483647
            AND stock_before + quantity_delta = stock_after AND length(trim(reason)) > 0
            AND ((type = 'configuration' AND quantity_delta = 0 AND metadata IS NOT NULL)
                OR (type = 'restock' AND quantity_delta > 0 AND reward_id IS NOT NULL)
                OR (type = 'adjustment' AND quantity_delta <> 0 AND reward_id IS NOT NULL))
        ", ['stock_before', 'stock_after', 'quantity_delta', 'reason', 'type', 'metadata', 'reward_id']);

        $now = now('UTC');
        DB::table('dispenser_compartments')->insert(array_map(
            static fn (string $code): array => ['code' => $code, 'created_at' => $now, 'updated_at' => $now],
            ['A', 'B', 'C', 'D']
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('dispenser_compartments');
        Schema::dropIfExists('rewards');
    }

    /** @param list<string> $columns */
    private function constraint(string $table, string $name, string $expression, array $columns = ['points_cost']): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");

            return;
        }

        // SQLite cannot add a CHECK to an existing table.
        $columnsPattern = '/\b('.implode('|', $columns).')\b/';
        $newValues = preg_replace($columnsPattern, 'NEW.$1', $expression);
        foreach (['INSERT', 'UPDATE'] as $operation) {
            $trigger = $name.'_'.strtolower($operation);
            DB::unprepared("CREATE TRIGGER {$trigger} BEFORE {$operation} ON {$table}
                WHEN NOT ({$newValues}) BEGIN SELECT RAISE(ABORT, '{$name}'); END");
        }
    }
};
