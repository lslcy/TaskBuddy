<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('tasks', function (Blueprint $table): void {
            $table->dateTime('deadline_at', 6)->change();
            $table->dateTime('published_at', 6)->nullable()->change();
        });

        Schema::table('task_assignments', function (Blueprint $table): void {
            $table->dateTime('assigned_at', 6)->change();
        });

        Schema::table('submissions', function (Blueprint $table): void {
            $table->dateTime('submitted_at', 6)->change();
        });
    }

    /** Preserve recorded fractional timestamps on rollback. */
    public function down(): void {}
};
