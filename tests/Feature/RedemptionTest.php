<?php

namespace Tests\Feature;

use App\InventoryMovementType;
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
use App\RedemptionSource;
use App\RedemptionStatus as Status;
use App\RfidCardStatus;
use App\Services\PointLedger;
use App\Services\Redemptions;
use App\Services\RewardInventory;
use App\Services\RfidRegistration;
use App\SubmissionStatus;
use App\UserRole;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class RedemptionTest extends TestCase
{
    private User $manager;

    private User $student;

    private Reward $reward;

    private Redemptions $redemptions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $this->withoutVite();
        $this->manager = User::factory()->create(['role' => UserRole::Teacher, 'can_manage_inventory' => true]);
        $this->student = $this->studentWithWallet();
        $this->reward = $this->configure('A', 30, 1);
        $this->redemptions = app(Redemptions::class);
    }

    public function test_browser_confirmation_creates_a_single_reservation_and_does_not_post_a_deduction(): void
    {
        $this->card($this->student);
        $confirmationPage = $this->actingAs($this->student)->get(route('student.redemptions.create', 'A'))->assertOk();
        $quote = $confirmationPage->viewData('confirmation');
        $route = route('student.redemptions.store', 'A');
        $first = $this->post($route, ['confirmation' => $quote, 'points_cost' => 1])->assertRedirect();
        $this->post($route, ['confirmation' => $quote])->assertRedirect($first->headers->get('Location'));

        $reservation = Redemption::query()->sole();
        $this->assertSame(Status::Reserved, $reservation->status);
        $this->assertSame(30, $reservation->points_cost);
        $this->assertHolds(100, 30, 1, 1);
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertDatabaseMissing('inventory_movements', ['type' => 'redemption']);

        $this->get(route('student.redemptions.show', $reservation->reference))->assertOk()->assertSee('RFID collection');
        $this->get(route('student.rewards.index', ['availability' => 'out-of-stock']))->assertOk()
            ->assertViewHas('balance', 70)->assertSee('Out of stock');
        $this->get(route('student.points.index'))->assertOk()->assertViewHas('balance', 70);

        $this->reserveRejected(fn () => $this->reserve(), 'reservation');
    }

    public function test_reservation_rejects_missing_pending_and_revoked_cards(): void
    {
        $this->reserveRejected(fn () => $this->reserve(), 'card');
        foreach ([RfidCardStatus::Pending, RfidCardStatus::Revoked] as $status) {
            $card = RfidCard::factory()->for($this->student, 'student')->create(['status' => $status]);
            $this->reserveRejected(fn () => $this->reserve(), 'card');
            $this->reserveRejected(fn () => $this->redemptions->reservePhysical($card->uid, 'A', $this->uuid()), 'card');
            $this->assertNull($this->redemptions->findWebsiteReservation($card->uid));
        }
        $this->assertDatabaseCount('redemptions', 0);
    }

    public function test_reservation_rejects_insufficient_points_stock_and_inactive_offers(): void
    {
        $this->card($this->student);
        $this->reward->update(['points_cost' => 101]);
        $this->reserveRejected(fn () => $this->reserve(), 'points');
        $this->reward->update(['points_cost' => 30, 'is_active' => false]);
        $this->reserveRejected(fn () => $this->reserve(), 'reward');
        $this->reward->update(['is_active' => true]);
        $this->reserveRejected(fn () => $this->reserve('D'), 'compartment');

        $first = $this->reserve();
        $competitor = $this->studentWithWallet();
        $this->card($competitor);
        $this->reserveRejected(fn () => $this->redemptions->reserveWebsite($competitor, 'A', $this->uuid()), 'quantity');
        $this->assertSame(Status::Reserved, $first->refresh()->status);
    }

    public function test_price_snapshots_and_the_confirmed_offer_are_enforced(): void
    {
        $this->card($this->student);
        $this->actingAs($this->student);
        $quote = $this->get(route('student.redemptions.create', 'A'))->assertOk()->viewData('confirmation');
        $this->reward->update(['points_cost' => 40]);
        $this->post(route('student.redemptions.store', 'A'), ['confirmation' => $quote])->assertSessionHasErrors('reward');
        $reservation = $this->reserve();
        $this->reward->update(['points_cost' => 50, 'name' => 'Renamed reward']);
        $this->assertSame(40, $reservation->refresh()->points_cost);
        $this->assertNotSame('Renamed reward', $reservation->reward_name_snapshot);
        $this->assertHolds(100, 40, 1, 1);
    }

    public function test_unclaimed_cancellation_and_expiry_only_release_the_holds(): void
    {
        $this->card($this->student);
        $reservation = $this->reserve();
        $this->actingAs($this->student)->post(route('student.redemptions.cancel', $reservation->reference))
            ->assertRedirect(route('student.redemptions.show', $reservation->reference));
        $this->assertSame(Status::Cancelled, $reservation->refresh()->status);
        $this->assertSame(Status::Cancelled, $this->redemptions->cancel($this->student, $reservation->reference)->status);
        $this->assertHolds(100, 0, 1, 0);
        $second = $this->reserve();
        $this->travel(5)->minutes();
        $this->artisan('redemptions:expire')->expectsOutput('Redemptions updated: 1.')->assertSuccessful();
        $this->artisan('redemptions:expire')->expectsOutput('Redemptions updated: 0.')->assertSuccessful();
        $this->assertSame(Status::Expired, $second->refresh()->status);
        $this->assertHolds(100, 0, 1, 0);
        $this->assertDatabaseCount('point_transactions', 0);
    }

    public function test_internal_claim_start_and_settlement_are_idempotent(): void
    {
        $card = $this->card($this->student);
        $reservation = $this->reserve();
        $key = $this->uuid();
        $this->assertSame($reservation->id, $this->redemptions->findWebsiteReservation($card->uid)?->id);
        $this->assertSame(Status::Authorized, $this->redemptions->claim($reservation->reference, $card->uid, $key)->status);
        $this->assertSame(Status::Authorized, $this->redemptions->claim($reservation->reference, $card->uid, $key)->status);
        $this->reserveRejected(fn () => $this->redemptions->cancel($this->student, $reservation->reference), 'reservation');
        $this->assertTrue($this->redemptions->startDispensing($reservation->reference, $key));
        $this->assertFalse($this->redemptions->startDispensing($reservation->reference, $key));
        $this->assertSame(Status::Completed, $this->redemptions->confirmDelivery($reservation->reference, $key)->status);
        $this->assertSame(Status::Completed, $this->redemptions->confirmDelivery($reservation->reference, $key)->status);
        $this->reserveRejected(fn () => $this->redemptions->confirmNonDelivery($reservation->reference, $key, 'Contradictory result'), 'reservation');
        $this->assertHolds(70, 0, 0, 0);
        $this->assertDatabaseHas('point_transactions', ['redemption_id' => $reservation->id, 'type' => 'redeemed', 'amount' => 30, 'balance_after' => 70]);
        $this->assertDatabaseHas('inventory_movements', ['redemption_id' => $reservation->id, 'quantity_delta' => -1, 'stock_after' => 0]);
        $this->assertSame(1, PointTransaction::query()->count());
        $this->assertSame(1, InventoryMovement::query()->where('type', InventoryMovementType::Redemption)->count());
        $this->assertSame(4, $reservation->events()->count());
    }

    public function test_confirmed_non_delivery_and_uncertain_outcomes_have_distinct_hold_effects(): void
    {
        $card = $this->card($this->student);
        $physical = $this->redemptions->reservePhysical($card->uid, 'A', $this->uuid());
        $this->assertSame(RedemptionSource::Physical, $physical->source);
        $key = $this->uuid();
        $this->redemptions->claim($physical->reference, $card->uid, $key);
        $this->redemptions->confirmNonDelivery($physical->reference, $key, 'Actuation never started');
        $this->assertSame(Status::Failed, $physical->refresh()->status);
        $this->assertHolds(100, 0, 1, 0);

        $reservation = $this->reserve();
        $otherKey = $this->uuid();
        $this->redemptions->claim($reservation->reference, $card->uid, $otherKey);
        $this->travel(5)->minutes();
        $this->assertSame(1, $this->redemptions->expireDue());
        $this->assertSame(Status::NeedsReview, $reservation->refresh()->status);
        $this->assertSame(Status::NeedsReview, $this->redemptions->confirmDelivery($reservation->reference, $otherKey)->status);
        $this->assertHolds(100, 30, 1, 1);
        $this->assertDatabaseCount('point_transactions', 0);
    }

    public function test_teacher_history_is_scoped_and_reconciliation_requires_authorization_and_evidence(): void
    {
        $card = $this->card($this->student);
        $reservation = $this->reserve();
        $key = $this->uuid();
        $this->redemptions->claim($reservation->reference, $card->uid, $key);
        $this->redemptions->markUncertain($reservation->reference, $key, 'Physical outcome could not be established.');

        $other = $this->studentWithWallet();
        $this->actingAs($other)->get(route('student.redemptions.show', $reservation->reference))->assertNotFound();
        $this->post(route('student.redemptions.cancel', $reservation->reference))->assertNotFound();

        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $show = route('teacher.redemptions.show', $reservation->reference);
        $reconcile = route('teacher.redemptions.reconcile', $reservation->reference);
        $this->actingAs($teacher)->get($show)->assertNotFound();
        $teacher->students()->attach($this->student);
        $this->get($show)->assertOk()->assertSee('Needs review')->assertDontSee('Review Outcome');
        $this->post($reconcile, ['outcome' => 'delivered', 'reason' => 'Count verified', 'confirmed' => '1'])->assertForbidden();

        $this->actingAs($this->manager)->get(route('teacher.redemptions.index'))->assertOk();
        $this->get($show)->assertOk()->assertSee('Review Outcome');
        $this->post($reconcile, ['outcome' => 'delivered'])->assertSessionHasErrors(['reason', 'confirmed']);
        $this->post($reconcile, ['outcome' => 'delivered', 'reason' => 'Verified the delivered item', 'confirmed' => '1'])->assertRedirect($show);
        $this->assertSame(Status::Completed, $reservation->refresh()->status);
        $event = $reservation->events()->latest('id')->firstOrFail();
        $this->assertSame($this->manager->id, $event->actor_id);
        $this->assertSame('Verified the delivered item', $event->metadata['reason']);
    }

    public function test_stock_configuration_and_reward_deactivation_protect_holds(): void
    {
        $this->card($this->student);
        $this->reserve();
        $inventory = app(RewardInventory::class);
        $this->reserveRejected(fn () => $inventory->record($this->manager, 'A', InventoryMovementType::Adjustment, -1, 'Manual count'), 'quantity_delta');
        $this->reserveRejected(fn () => $inventory->configure($this->manager, 'A', $this->reward->id, 10, 0, false), 'is_enabled');
        $this->actingAs($this->manager)->put(route('teacher.rewards.update', $this->reward), [
            'name' => $this->reward->name, 'description' => $this->reward->description, 'points_cost' => 30, 'is_active' => '0',
        ])->assertSessionHasErrors('is_active');
        $this->assertHolds(100, 30, 1, 1);
    }

    public function test_rfid_revocation_cancels_unclaimed_and_flags_claimed_transactions(): void
    {
        $card = $this->card($this->student);
        $registration = app(RfidRegistration::class);
        $unclaimed = $this->reserve();
        $registration->reportLost($this->student, $card->id);
        $this->assertSame(Status::Cancelled, $unclaimed->refresh()->status);
        $this->assertHolds(100, 0, 1, 0);
        $this->reserveRejected(fn () => $this->redemptions->claim($unclaimed->reference, $card->uid, $this->uuid()), 'reservation');

        $replacement = $this->card($this->student);
        $claimed = $this->reserve();
        $this->redemptions->claim($claimed->reference, $replacement->uid, $this->uuid());
        $registration->reportLost($this->student, $replacement->id);
        $this->assertSame(Status::NeedsReview, $claimed->refresh()->status);
        $this->assertHolds(100, 30, 1, 1);
    }

    public function test_academic_posting_and_redemption_maintain_the_same_wallet_ledger(): void
    {
        $this->card($this->student);
        $this->student->pointWallet()->update(['balance' => 0]);
        $first = $this->awardAcademic();
        $reservation = $this->reserve();
        $second = $this->awardAcademic();
        $this->assertHolds($first->amount + $second->amount, 30, 1, 1);
        $confirmed = $this->start($reservation);
        $this->redemptions->confirmDelivery($reservation->reference, $confirmed);
        $expectedBalance = $first->amount + $second->amount - 30;
        $this->assertHolds($expectedBalance, 0, 0, 0);
        $this->assertSame($expectedBalance, (int) PointTransaction::query()->earned()->sum('amount') - 30);
        $this->assertSame($expectedBalance, PointTransaction::query()->latest('id')->firstOrFail()->balance_after);
        $this->assertSame(0, (int) InventoryMovement::query()->sum('quantity_delta'));
    }

    public function test_a_ledger_failure_rolls_back_the_whole_settlement(): void
    {
        $this->card($this->student);
        $reservation = $this->reserve();
        $key = $this->start($reservation);
        InventoryMovement::creating(static function (InventoryMovement $movement): void {
            if ($movement->type === InventoryMovementType::Redemption) {
                throw new RuntimeException('Movement write failed');
            }
        });

        try {
            $this->redemptions->confirmDelivery($reservation->reference, $key);
            $this->fail('Expected settlement failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Movement write failed', $exception->getMessage());
        }

        $this->assertSame(Status::Dispensing, $reservation->refresh()->status);
        $this->assertSame(3, $reservation->events()->count());
        $this->assertHolds(100, 30, 1, 1);
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertDatabaseMissing('inventory_movements', ['redemption_id' => $reservation->id]);
    }

    public function test_database_rejects_a_second_unresolved_transaction_for_the_same_student(): void
    {
        $this->card($this->student);
        $reservation = $this->reserve();
        $duplicate = $reservation->replicate(['reference', 'idempotency_key', 'holding_student', 'machine_slot']);
        $duplicate->reference = $this->uuid();
        $duplicate->idempotency_key = $this->uuid();
        $this->expectException(UniqueConstraintViolationException::class);
        $duplicate->save();
    }

    public function test_a_points_write_failure_leaves_the_stock_and_hold_unchanged(): void
    {
        $this->card($this->student);
        $reservation = $this->reserve();
        $key = $this->start($reservation);
        PointTransaction::creating(static fn () => throw new RuntimeException('Point debit failed'));

        try {
            $this->redemptions->confirmDelivery($reservation->reference, $key);
            $this->fail('Expected point debit failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Point debit failed', $exception->getMessage());
        }

        $this->assertSame(Status::Dispensing, $reservation->refresh()->status);
        $this->assertHolds(100, 30, 1, 1);
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertDatabaseMissing('inventory_movements', ['redemption_id' => $reservation->id]);
    }

    private function card(User $student): RfidCard
    {
        return RfidCard::factory()->for($student, 'student')->active()->create();
    }

    private function studentWithWallet(): User
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        PointWallet::factory()->for($student, 'student')->create(['balance' => 100]);

        return $student;
    }

    private function configure(string $code, int $cost, int $quantity): Reward
    {
        $reward = Reward::factory()->for($this->manager, 'creator')->create(['points_cost' => $cost]);
        $inventory = app(RewardInventory::class);
        $inventory->configure($this->manager, $code, $reward->id, 10, 2, true);
        $inventory->record($this->manager, $code, InventoryMovementType::Restock, $quantity, null);

        return $reward;
    }

    private function reserve(string $code = 'A'): Redemption
    {
        return $this->redemptions->reserveWebsite($this->student, $code, $this->uuid());
    }

    private function uuid(): string
    {
        return (string) Str::uuid();
    }

    private function assertHolds(int $posted, int $reserved, int $stock, int $held): void
    {
        $this->assertDatabaseHas('point_wallets', ['student_id' => $this->student->id, 'balance' => $posted, 'reserved_points' => $reserved]);
        $this->assertDatabaseHas('dispenser_compartments', ['code' => 'A', 'stock_quantity' => $stock, 'reserved_quantity' => $held]);
    }

    private function reserveRejected(callable $call, string $field): void
    {
        try {
            $call();
            $this->fail("Expected validation error for {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function start(Redemption $reservation): string
    {
        $key = $this->uuid();
        $this->redemptions->claim($reservation->reference, $this->student->activeRfidCard()->sole()->uid, $key);
        $this->redemptions->startDispensing($reservation->reference, $key);

        return $key;
    }

    private function awardAcademic(): PointTransaction
    {
        $task = Task::factory()->for($this->manager, 'teacher')->published()->create(['maximum_points' => 50, 'minimum_points' => 50]);
        $assignment = TaskAssignment::factory()->for($task)->for($this->student, 'student')
            ->create(['assigned_at' => now('UTC')->subHour()]);
        $submission = Submission::factory()->for($assignment, 'assignment')->create(['status' => SubmissionStatus::Approved]);

        return DB::transaction(fn () => app(PointLedger::class)->awardAcademic($assignment, $submission));
    }
}
