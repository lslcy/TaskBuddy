<?php

use App\InventoryMovementType;
use App\Models\DispenserCompartment;
use App\Models\InventoryMovement;
use App\Models\PointTransaction;
use App\Models\PointWallet;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\RfidCard;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TaskAssignment;
use App\Models\User;
use App\RedemptionStatus as Status;
use App\Services\PointLedger;
use App\Services\Redemptions;
use App\Services\RewardInventory;
use App\SubmissionStatus;
use App\UserRole;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

require __DIR__.'/inventory-concurrency.php';

/** @param list<array<string, mixed>> $jobs
 * @return list<string>
 */
function redemptionRace(Connection $db, Closure $hold, array $jobs, string $workerScript = __FILE__): array
{
    $processes = [];
    $markers = [];
    try {
        $db->beginTransaction();
        $hold();
        foreach ($jobs as $job) {
            $marker = sys_get_temp_dir().DIRECTORY_SEPARATOR.'taskbuddy-redemption-ready-'.bin2hex(random_bytes(10));
            $markers[] = $marker;
            $process = new Process([PHP_BINARY, $workerScript, 'worker', base64_encode(json_encode($job, JSON_THROW_ON_ERROR)), $marker]);
            $process->setTimeout(25);
            $processes[] = $process;
            $process->start();
        }

        $deadline = microtime(true) + 15;
        do {
            foreach ($processes as $process) {
                verify($process->isRunning(), 'A worker exited before the race. '.trim($process->getErrorOutput()));
            }
            clearstatcache();
            if (count(array_filter($markers, 'is_file')) === count($processes)) {
                break;
            }
            usleep(25000);
        } while (microtime(true) < $deadline);
        verify(count(array_filter($markers, 'is_file')) === count($processes), 'Workers did not reach the race barrier.');
        usleep(160000);
        foreach ($processes as $process) {
            verify($process->isRunning(), 'A worker bypassed the synchronization lock.');
        }

        $db->commit();
        $results = [];
        foreach ($processes as $process) {
            verify($process->wait() === 0, trim($process->getErrorOutput()));
            $results[] = trim($process->getOutput());
        }

        return $results;
    } finally {
        if ($db->transactionLevel() > 0) {
            $db->rollBack();
        }
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop(1);
            }
        }
        foreach ($markers as $marker) {
            if (is_file($marker)) {
                unlink($marker);
            }
        }
    }
}

function lockedAcademicAward(Connection $db, int $submissionId): PointTransaction
{
    $assignmentId = Submission::query()->findOrFail($submissionId)->task_assignment_id;

    return $db->transaction(function () use ($submissionId, $assignmentId): PointTransaction {
        $assignment = TaskAssignment::query()->lockForUpdate()->findOrFail($assignmentId);
        $submission = $assignment->submissions()->lockForUpdate()->findOrFail($submissionId);

        return app(PointLedger::class)->awardAcademic($assignment, $submission);
    });
}

/** @param array<string, mixed> $job */
function redemptionWorker(array $job, string $marker): void
{
    $app = inventoryApp();
    $db = fixtureConnection($app);
    if (isset($job['now'])) {
        Date::setTestNow(Date::parse($job['now'], 'UTC'));
    }

    $service = $app->make(Redemptions::class);
    $student = isset($job['student']) ? User::query()->findOrFail($job['student']) : null;
    file_put_contents($marker, 'ready');

    try {
        $result = match ($job['action']) {
            'reserve' => $service->reserveWebsite($student, $job['code'], $job['key'])->status->value,
            'claim' => $service->claim($job['reference'], $job['uid'], $job['key'])->status->value,
            'cancel' => $service->cancel($student, $job['reference'])->status->value,
            'expire' => 'expired:'.$service->expireDue($job['student']),
            'deliver' => $service->confirmDelivery($job['reference'], $job['key'])->status->value,
            'academic' => 'academic:'.lockedAcademicAward($db, $job['submission'])->amount,
            default => throw new RuntimeException('Unknown redemption race action.'),
        };
        echo $result;
    } catch (ValidationException $exception) {
        echo 'rejected:'.array_key_first($exception->errors());
    }
}

function redemptionSuite(): void
{
    $app = inventoryApp();
    $db = fixtureConnection($app);
    verify($app->make(Kernel::class)->call('migrate', ['--database' => $db->getName(), '--force' => true, '--no-interaction' => true]) === 0, 'Fixture migrations failed.');
    verify(User::query()->count() === 0 && Redemption::query()->count() === 0, 'The verified fixture did not start empty.');

    $manager = User::factory()->create(['role' => UserRole::Teacher, 'can_manage_inventory' => true]);
    $student = User::factory()->create(['role' => UserRole::Student]);
    $other = User::factory()->create(['role' => UserRole::Student]);
    $wallet = PointWallet::factory()->for($student, 'student')->create(['balance' => 0]);
    PointWallet::factory()->for($other, 'student')->create(['balance' => 100]);
    $card = RfidCard::factory()->for($student, 'student')->active()->create();
    $otherCard = RfidCard::factory()->for($other, 'student')->active()->create();
    $stock = $app->make(RewardInventory::class);
    $service = $app->make(Redemptions::class);
    foreach (['A' => 1, 'B' => 5, 'C' => 5] as $code => $quantity) {
        $reward = Reward::factory()->for($manager, 'creator')->create(['points_cost' => 30]);
        $stock->configure($manager, $code, $reward->id, 10, 2, true);
        $stock->record($manager, $code, InventoryMovementType::Restock, $quantity, null);
    }

    $task = Task::factory()->for($manager, 'teacher')->published()->create(['minimum_points' => 50, 'maximum_points' => 50]);
    $taskTwo = Task::factory()->for($manager, 'teacher')->published()->create(['minimum_points' => 50, 'maximum_points' => 50]);
    $assign = static fn (Task $task) => TaskAssignment::factory()->for($task)->for($student, 'student')->create(['assigned_at' => now('UTC')->subMinute()]);
    $academicOne = Submission::factory()->for($assign($task), 'assignment')->create(['status' => SubmissionStatus::Approved]);
    $academicTwo = Submission::factory()->for($assign($taskTwo), 'assignment')->create(['status' => SubmissionStatus::Approved]);
    verify(lockedAcademicAward($db, $academicOne->id)->amount === 50, 'The initial academic wallet credit was incorrect.');

    $newKey = static fn () => (string) Str::uuid();
    $reserve = static fn (User $actor, string $code): array => ['action' => 'reserve', 'student' => $actor->id, 'code' => $code, 'key' => $newKey()];
    $claim = static fn (Redemption $record, RfidCard $card, string $key): array => ['action' => 'claim', 'reference' => $record->reference, 'uid' => $card->uid, 'key' => $key];
    $studentLock = static fn () => User::query()->whereKey($student->id)->lockForUpdate()->sole();
    $walletLock = static fn () => PointWallet::query()->whereKey($wallet->id)->lockForUpdate()->sole();

    $results = redemptionRace($db, static fn () => DispenserCompartment::query()->where('code', 'A')->lockForUpdate()->sole(),
        [$reserve($student, 'A'), $reserve($other, 'A')]);
    sort($results);
    verify($results === ['rejected:quantity', 'reserved'], 'The last item could be held more than once.');
    $winner = Redemption::query()->holding()->sole();
    $service->cancel(User::query()->findOrFail($winner->student_id), $winner->reference);
    echo "Last item race: one hold, one stock rejection.\n";

    $results = redemptionRace($db, $studentLock, [$reserve($student, 'B'), $reserve($student, 'C')]);
    sort($results);
    verify($results === ['rejected:reservation', 'reserved'] && $student->redemptions()->holding()->count() === 1, 'One student obtained multiple holds.');
    $service->cancel($student, $student->redemptions()->holding()->sole()->reference);
    echo "Same-student race: only one unresolved reservation.\n";

    $target = $service->reserveWebsite($student, 'B', $newKey());
    $key = $newKey();
    $service->claim($target->reference, $card->uid, $key);
    verify($service->startDispensing($target->reference, $key), 'Actuation start was not accepted.');
    $deliver = ['action' => 'deliver', 'reference' => $target->reference, 'key' => $key];
    $results = redemptionRace($db, $walletLock, [['action' => 'academic', 'submission' => $academicTwo->id], $deliver]);
    verify($results === ['academic:50', 'completed'] && $wallet->refresh()->balance === 70 && $wallet->reserved_points === 0,
        'Parallel academic posting and settlement lost a wallet update.');
    verify($wallet->transactions()->count() === 3, 'Unexpected wallet posting count.');
    echo "Academic approval versus settlement: both postings retained, balance 70.\n";

    $target = $service->reserveWebsite($student, 'B', $newKey());
    $key = $newKey();
    $results = redemptionRace($db, $studentLock, [
        ['action' => 'cancel', 'student' => $student->id, 'reference' => $target->reference],
        $claim($target, $card, $key),
    ]);
    verify(in_array($results, [['cancelled', 'rejected:reservation'], ['rejected:reservation', 'authorized']], true), 'Cancel and claim both took effect.');
    if ($target->refresh()->status === Status::Authorized) {
        verify($wallet->refresh()->reserved_points === 30, 'Cancellation released an authorized hold.');
        $service->confirmNonDelivery($target->reference, $key, 'No actuation in the isolated fixture');
    }
    echo "Cancel versus claim: only one state change won.\n";

    $target = $service->reserveWebsite($student, 'B', $newKey());
    $boundary = $target->expires_at->toIso8601String();
    $results = redemptionRace($db, $studentLock, [
        ['action' => 'expire', 'student' => $student->id, 'now' => $boundary],
        $claim($target, $card, $newKey()) + ['now' => $boundary],
    ]);
    verify($results[1] === 'expired' && $target->refresh()->status === Status::Expired
        && $target->events()->where('type', 'reservation_expired')->count() === 1 && $wallet->refresh()->reserved_points === 0,
        'The expiry boundary allowed an expired reservation to be claimed.');
    echo "Expiry versus claim at the deadline: one expiry, no authorization.\n";

    $target = $service->reserveWebsite($student, 'B', $newKey());
    $key = $newKey();
    $service->claim($target->reference, $card->uid, $key);
    verify($service->startDispensing($target->reference, $key), 'The fixture could not start dispensing.');
    $deliver = ['action' => 'deliver', 'reference' => $target->reference, 'key' => $key];
    verify(redemptionRace($db, $walletLock, [$deliver, $deliver]) === ['completed', 'completed']
        && PointTransaction::query()->where('redemption_id', $target->id)->count() === 1
        && InventoryMovement::query()->where('redemption_id', $target->id)->count() === 1,
        'Duplicate delivery posted twice.');
    echo "Duplicate delivery: one point debit, one stock movement.\n";

    $one = $service->reservePhysical($card->uid, 'B', $newKey());
    $two = $service->reservePhysical($otherCard->uid, 'C', $newKey());
    $results = redemptionRace($db, static fn () => User::query()->whereIn('id', [$student->id, $other->id])->orderBy('id')->lockForUpdate()->get(),
        [$claim($one, $card, $newKey()), $claim($two, $otherCard, $newKey())]);
    sort($results);
    verify($results === ['authorized', 'rejected:reservation'] && Redemption::query()->where('machine_slot', 1)->count() === 1,
        'The shared machine accepted multiple authorizations.');
    echo 'Competing physical claims: one exclusive claim. '.$db->getPdo()->query('SELECT VERSION()')->fetchColumn().".\n";
}

if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) {
    return;
}

try {
    match ($argv[1] ?? null) {
        null => runProvisioner(__FILE__),
        'suite' => redemptionSuite(),
        'worker' => redemptionWorker(json_decode(base64_decode($argv[2]), true, flags: JSON_THROW_ON_ERROR), $argv[3]),
        default => throw new RuntimeException('Unknown redemption verifier operation.'),
    };
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
}
