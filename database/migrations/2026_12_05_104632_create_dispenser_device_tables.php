<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dispenser_devices', function (Blueprint $table): void {
            $table->id();
            $table->unsignedTinyInteger('dispenser_slot')->default(1)->unique();
            $table->string('identifier', 64)->unique();
            $table->string('name', 100);
            $table->char('token_hash', 64)->nullable()->unique();
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_commissioned')->default(false);
            $table->string('firmware_version', 48)->nullable();
            $table->uuid('boot_id')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->string('operational_state', 24)->nullable();
            $table->json('diagnostics')->nullable();
            $table->timestamps();
        });

        Schema::create('device_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dispenser_device_id')->constrained()->restrictOnDelete();
            $table->string('type', 32);
            $table->json('metadata')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('device_identifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dispenser_device_id')->constrained()->restrictOnDelete();
            $table->foreignId('rfid_card_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id');
            $table->text('challenge');
            $table->timestamp('expires_at');
            $table->timestamp('invalidated_at')->nullable();
            $table->timestamps();
            $table->unique(['dispenser_device_id', 'request_id']);
            $table->index(['dispenser_device_id', 'invalidated_at', 'expires_at'], 'device_identifications_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_identifications');
        Schema::dropIfExists('device_events');
        Schema::dropIfExists('dispenser_devices');
    }
};
