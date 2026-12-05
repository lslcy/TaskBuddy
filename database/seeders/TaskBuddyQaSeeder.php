<?php

namespace Database\Seeders;

use App\InventoryMovementType;
use App\Models\DispenserCompartment;
use App\Models\Reward;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use App\Services\PointLedger;
use App\Services\RewardInventory;
use App\Services\RfidRegistration;
use App\SubmissionStatus;
use App\TaskStatus;
use App\UserRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use PDO;

class TaskBuddyQaSeeder extends Seeder
{
    private const DATABASE = 'taskbuddy_qa';

    private const ACCOUNTS = [
        'inventory.teacher' => ['Morgan Vale', UserRole::Teacher],
        'classroom.teacher' => ['Rowan Finch', UserRole::Teacher],
        'avery.student' => ['Avery Brook', UserRole::Student],
        'jules.student' => ['Jules Reed', UserRole::Student],
        'riley.student' => ['Riley Frost', UserRole::Student],
    ];

    public function run(PointLedger $ledger, RfidRegistration $rfid, RewardInventory $inventory): void
    {
        if (! app()->environment('local')) {
            throw new LogicException('The TaskBuddy QA seeder requires APP_ENV=local.');
        }

        $connection = DB::connection();
        if ($connection->getDatabaseName() !== self::DATABASE) {
            throw new LogicException('The TaskBuddy QA seeder requires the taskbuddy_qa database.');
        }

        $this->assertSelectedDatabase($connection->getPdo());
        $credentials = $connection->transaction(function () use ($connection, $ledger, $rfid, $inventory): array {
            $this->assertSelectedDatabase($connection->getPdo());
            $compartments = DispenserCompartment::query()->orderBy('code')->lockForUpdate()->get();
            $emails = array_map($this->email(...), array_keys(self::ACCOUNTS));
            $existing = User::query()->whereIn('email', $emails)->get()->keyBy('email');
            if ($existing->isNotEmpty()) {
                foreach (self::ACCOUNTS as $alias => [, $role]) {
                    if ($existing->get($this->email($alias))?->role !== $role) {
                        throw new LogicException('The QA email addresses are reserved. Use a separate, empty taskbuddy_qa database.');
                    }
                }

                return [];
            }

            if ($compartments->pluck('code')->all() !== DispenserCompartment::CODES
                || $compartments->contains(fn (DispenserCompartment $compartment): bool => $compartment->reward_id !== null
                    || $compartment->capacity !== null || $compartment->stock_quantity !== 0
                    || $compartment->reserved_quantity !== 0 || $compartment->low_stock_threshold !== 0
                    || $compartment->is_enabled)
                || DB::table('inventory_movements')->exists()) {
                throw new LogicException('Initial QA data requires the four empty compartments created by migrations.');
            }

            $accounts = [];
            $credentials = [];
            foreach (self::ACCOUNTS as $alias => [$name, $role]) {
                $email = $this->email($alias);
                $password = Str::password(24, symbols: false);
                $user = new User(compact('name', 'email', 'password'));
                $user->role = $role;
                $user->can_manage_inventory = $alias === 'inventory.teacher';
                $user->saveOrFail();
                $accounts[$alias] = $user;
                $credentials[$email] = $password;
            }

            $manager = $accounts['inventory.teacher'];
            $teacher = $accounts['classroom.teacher'];
            $avery = $accounts['avery.student'];
            $jules = $accounts['jules.student'];
            $riley = $accounts['riley.student'];

            foreach ([[$avery, '810001'], [$jules, '810002'], [$riley, '810003']] as [$student, $number]) {
                $student->studentProfile()->create(['student_number' => $number]);
                $student->pointWallet()->create();
            }
            $manager->students()->attach([$avery->id, $jules->id]);
            $teacher->students()->attach($riley);

            $this->seedAcademics($manager, $teacher, $avery, $jules, $riley, $ledger);

            $card = $rfid->requestCard($manager, $avery->id, 'FACA0001', 'Fictional QA card');
            $rfid->confirm($avery, $card->id);
            $rfid->requestCard($manager, $jules->id, 'FACA0002', 'Fictional QA request');

            $this->seedInventory($manager, $inventory);

            return $credentials;
        }, attempts: 3);

        if ($credentials === []) {
            $this->command?->info('QA accounts already exist. Existing QA data and passwords were kept.');

            return;
        }

        foreach ($credentials as $email => $password) {
            $this->command?->info("Created {$email} with password {$password}");
        }
    }

    private function assertSelectedDatabase(PDO $pdo): void
    {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql'
            || $pdo->query('SELECT DATABASE()')->fetchColumn() !== self::DATABASE) {
            throw new LogicException('The active MariaDB connection must select taskbuddy_qa before QA data can be written.');
        }
    }

    private function email(string $alias): string
    {
        return $alias.'@qa.taskbuddy.test';
    }

    private function seedAcademics(
        User $manager, User $teacher, User $avery, User $jules, User $riley, PointLedger $ledger,
    ): void {
        $now = CarbonImmutable::now('UTC')->startOfSecond();
        $assignedAt = $now->subDay();

        $task = $this->task($manager, 'QA · Water Cycle Sketch', 'Science',
            'Label evaporation, condensation, and precipitation in a simple diagram.', $now->addDays(6), $assignedAt);
        foreach ([$avery, $jules] as $student) {
            $assignment = $this->assign($task, $student, $assignedAt);
            $approved = $student->is($avery);
            $attempt = $assignment->submissions()->create([
                'attempt_number' => 1,
                'answer_text' => 'Water evaporates, condenses into clouds, and returns as precipitation.',
                'submitted_at' => $now->subHours(6),
                'status' => $approved ? SubmissionStatus::Approved : SubmissionStatus::Pending,
                'reviewed_by' => $approved ? $manager->id : null,
                'reviewed_at' => $approved ? $now->subHour() : null,
                'feedback' => $approved ? 'All three stages are correctly named.' : null,
            ]);
            if ($approved) {
                $ledger->awardAcademic($assignment, $attempt);
            }
        }

        $reading = $this->task($teacher, 'QA · Reading Reflection', 'English',
            'Write one paragraph about a fictional character and a decision they make.', $now->addDays(7), $assignedAt);
        $this->assign($reading, $riley, $assignedAt);
        $this->task($manager, 'QA · Fraction Practice', 'Math',
            'Compare three pairs of simple fractions and explain your reasoning.', $now->addDays(8));
    }

    private function task(
        User $teacher, string $title, string $subject, string $description,
        CarbonImmutable $deadline, ?CarbonImmutable $publishedAt = null,
    ): Task {
        $task = $teacher->tasks()->make([
            'title' => $title,
            'subject' => $subject,
            'description' => $description,
            'maximum_points' => 60,
            'minimum_points' => 10,
            'deadline_at' => $deadline,
        ]);
        if ($publishedAt !== null) {
            $task->status = TaskStatus::Published;
            $task->published_at = $publishedAt;
        }
        $task->saveOrFail();

        return $task;
    }

    private function assign(Task $task, User $student, CarbonImmutable $assignedAt): TaskAssignment
    {
        return $task->assignments()->create([
            'student_id' => $student->id,
            'assigned_at' => $assignedAt,
        ]);
    }

    private function seedInventory(User $manager, RewardInventory $inventory): void
    {
        $fixtures = [
            ['A', 'QA Pocket Notebook', 'A small notebook for study notes.', 25, 12, 6, true],
            ['B', 'QA Star Stickers', 'Gold star stickers for a planner.', 15, 8, 2, true],
            ['C', 'QA Bookmark', 'A colorful paper bookmark.', 10, 10, 0, true],
            ['D', 'QA Pencil', 'A pencil for classroom sketches.', 12, 10, 0, false],
        ];
        foreach ($fixtures as [$code, $name, $description, $cost, $capacity, $quantity, $enabled]) {
            $reward = new Reward(['name' => $name, 'description' => $description, 'points_cost' => $cost, 'is_active' => true]);
            $reward->creator()->associate($manager);
            $reward->saveOrFail();

            $inventory->configure($manager, $code, $reward->id, $capacity, 2, $enabled);
            if ($quantity > 0) {
                $inventory->record($manager, $code, InventoryMovementType::Restock, $quantity, 'Initial fictional QA stock.');
            }
        }
    }
}
