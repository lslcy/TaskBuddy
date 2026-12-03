<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rfid_card_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rfid_card_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->enum('type', ['requested', 'activated', 'rejected', 'cancelled', 'invalidated', 'revoked', 'replaced']);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at');
            $table->index(['rfid_card_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rfid_card_events');
    }
};
