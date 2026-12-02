<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_assignment_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->text('answer_text')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_original_name')->nullable();
            $table->string('attachment_mime_type')->nullable();
            $table->unsignedInteger('attachment_size')->nullable();
            $table->dateTime('submitted_at');
            $table->enum('status', ['pending', 'approved', 'revision_required'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('feedback')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique(['task_assignment_id', 'attempt_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submissions');
    }
};
