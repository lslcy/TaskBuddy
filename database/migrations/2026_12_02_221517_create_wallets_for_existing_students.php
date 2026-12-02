<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->select('id')->where('role', 'student')->chunkById(500, function (Collection $students): void {
            $now = now('UTC');
            DB::table('point_wallets')->insertOrIgnore($students->map(fn (object $student): array => [
                'student_id' => $student->id,
                'balance' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        });
    }

    /** Keep wallets that may have been credited since this migration ran. */
    public function down(): void {}
};
