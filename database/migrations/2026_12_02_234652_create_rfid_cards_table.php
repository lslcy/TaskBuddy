<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rfid_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->string('uid', 20)->unique();
            $table->string('label', 100)->nullable();
            $table->enum('status', ['pending', 'active', 'rejected', 'revoked'])->default('pending');
            $table->foreignId('registered_by')->constrained('users')->restrictOnDelete();
            $table->dateTime('registered_at');
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->string('revocation_reason', 32)->nullable();
            $table->timestamps();

            // Unique indexes permit multiple NULLs, so only active cards occupy this slot.
            $table->unsignedBigInteger('active_student_id')->nullable()
                ->storedAs("case when status = 'active' then student_id else null end")
                ->unique('rfid_cards_one_active_per_student');
            $table->index(['student_id', 'status']);
            $table->index(['registered_by', 'student_id', 'status'], 'rfid_cards_registrar_student_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rfid_cards');
    }
};
