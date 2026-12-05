<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('redemptions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('reference')->unique();
            $table->uuid('idempotency_key');
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('wallet_id')->constrained('point_wallets')->restrictOnDelete();
            $table->foreignId('rfid_card_id')->constrained()->restrictOnDelete();
            $table->foreignId('reward_id')->constrained()->restrictOnDelete();
            $table->foreignId('compartment_id')->constrained('dispenser_compartments')->restrictOnDelete();
            $table->enum('source', ['website', 'physical']);
            $table->enum('status', ['reserved', 'authorized', 'dispensing', 'completed', 'cancelled', 'expired', 'failed', 'needs_review']);
            $table->unsignedInteger('points_cost');
            $table->string('reward_name_snapshot', 120);
            $table->char('compartment_code_snapshot', 1);
            $table->dateTime('reserved_at');
            $table->dateTime('expires_at');
            $table->uuid('claim_key')->nullable()->unique();
            foreach (['authorized_at', 'claim_expires_at', 'dispensing_started_at', 'completed_at', 'cancelled_at', 'expired_at', 'failed_at'] as $field) {
                $table->dateTime($field)->nullable();
            }
            $table->string('failure_reason', 500)->nullable();
            $table->timestamps();

            $table->unsignedBigInteger('holding_student')->nullable()
                ->storedAs("CASE WHEN status IN ('reserved', 'authorized', 'dispensing', 'needs_review') THEN student_id ELSE NULL END")
                ->unique('redemptions_one_hold_per_student');
            $table->unsignedTinyInteger('machine_slot')->nullable()
                ->storedAs("CASE WHEN status IN ('authorized', 'dispensing', 'needs_review') THEN 1 ELSE NULL END")
                ->unique('redemptions_one_machine_claim');
            $table->unique(['student_id', 'idempotency_key']);
            $table->index(['student_id', 'id']);
            $table->index(['status', 'expires_at']);
            $table->index(['status', 'claim_expires_at']);
        });

        Schema::create('redemption_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('redemption_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('type', 40);
            $table->string('previous_status', 20)->nullable();
            $table->string('new_status', 20);
            $table->json('metadata')->nullable();
            $table->dateTime('created_at');
            $table->index(['redemption_id', 'id']);
        });

        $this->check('redemptions', 'redemptions_valid_snapshot',
            'points_cost BETWEEN 1 AND 2147483647 AND expires_at > reserved_at AND compartment_code_snapshot IN (\'A\', \'B\', \'C\', \'D\')',
            ['points_cost', 'expires_at', 'reserved_at', 'compartment_code_snapshot']);
    }

    public function down(): void
    {
        if (DB::table('redemptions')->exists()) {
            throw new LogicException('A populated redemption history cannot be rolled back.');
        }

        Schema::dropIfExists('redemption_events');
        Schema::dropIfExists('redemptions');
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
};
