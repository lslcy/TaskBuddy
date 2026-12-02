<?php

namespace Database\Seeders;

use App\Models\User;
use App\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class TaskBuddyDevelopmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('TaskBuddy demo accounts can only be seeded in the local environment.');
        }

        $accounts = [];
        foreach (UserRole::cases() as $role) {
            $email = $role->value.'@taskbuddy.test';
            $password = null;
            $user = User::query()->firstOrCreate(['email' => $email], function () use ($role, &$password): array {
                $password = Str::password(20, symbols: false);

                return [
                    'name' => 'Demo '.ucfirst($role->value),
                    'role' => $role,
                    'password' => $password,
                ];
            });
            $accounts[$role->value] = $user;

            if ($user->wasRecentlyCreated) {
                $this->command?->info("Created {$email} with password {$password}");
            } else {
                $this->command?->line("Existing account kept for {$email}.");
            }
        }

        $teacher = $accounts[UserRole::Teacher->value];
        $student = $accounts[UserRole::Student->value];

        if ($teacher->role !== UserRole::Teacher || $student->role !== UserRole::Student) {
            $this->command?->warn('The demo accounts have unexpected roles. Sample roster data was skipped.');

            return;
        }

        DB::transaction(function () use ($teacher, $student): void {
            $student->studentProfile()->firstOrCreate([], ['student_number' => '00000001']);
            $student->pointWallet()->firstOrCreate();
            $teacher->students()->syncWithoutDetaching([$student->getKey()]);
        });
    }
}
