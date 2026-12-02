<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->string('subject');
            $table->text('description');
            $table->unsignedInteger('maximum_points');
            $table->unsignedInteger('minimum_points');
            $table->dateTime('deadline_at');
            $table->dateTime('published_at')->nullable();
            $table->enum('status', ['draft', 'published', 'closed'])->default('draft');
            $table->json('draft_student_ids')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->index(['teacher_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
