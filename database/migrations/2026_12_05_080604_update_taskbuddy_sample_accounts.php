<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (['teacher' => 'Teacher', 'student' => 'Student'] as $role => $name) {
                DB::table('users')
                    ->where('email', $role.'@taskbuddy.test')
                    ->where('role', $role)
                    ->where('name', 'Demo '.$name)
                    ->update(['name' => $name, 'updated_at' => now()]);
            }

            $studentId = DB::table('users')
                ->where('email', 'student@taskbuddy.test')
                ->where('role', 'student')
                ->value('id');

            if ($studentId !== null && ! DB::table('student_profiles')->where('student_number', '000001')->exists()) {
                DB::table('student_profiles')
                    ->where('user_id', $studentId)
                    ->where('student_number', '00000001')
                    ->update(['student_number' => '000001', 'updated_at' => now()]);
            }
        });
    }

    public function down(): void {}
};
