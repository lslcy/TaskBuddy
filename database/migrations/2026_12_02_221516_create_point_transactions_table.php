<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('point_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wallet_id')->constrained('point_wallets')->restrictOnDelete();
            $table->foreignId('submission_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('task_assignment_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('type', 32);
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('balance_after');
            $table->string('description');
            $table->json('scoring')->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['wallet_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('point_transactions');
    }
};
