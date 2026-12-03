<?php

namespace Tests\Feature;

use App\InventoryMovementType;
use App\Models\DispenserCompartment;
use App\Models\InventoryMovement;
use App\Models\PointWallet;
use App\Models\Reward;
use App\Models\User;
use App\Services\RewardAvailability;
use App\Services\RewardInventory;
use App\UserRole;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class RewardInventoryTest extends TestCase
{
    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $this->withoutVite();
        $this->manager = User::factory()->create(['role' => UserRole::Teacher, 'can_manage_inventory' => true]);
    }

    public function test_four_empty_compartments_are_initialized_without_invented_capacities(): void
    {
        $compartments = DispenserCompartment::query()->orderBy('code')->get();
        $this->assertSame(['A', 'B', 'C', 'D'], $compartments->pluck('code')->all());
        foreach ($compartments as $compartment) {
            $this->assertNull($compartment->reward_id);
            $this->assertNull($compartment->capacity);
            $this->assertSame(0, $compartment->stock_quantity);
            $this->assertFalse($compartment->is_enabled);
        }
        $this->assertDatabaseCount('rewards', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->actingAs($this->manager)->get(route('teacher.rewards.index'))->assertOk()
            ->assertViewHas('stats', ['rewards' => 0, 'stock' => 0, 'enabled' => 0, 'low' => 0, 'empty' => 0]);
    }

    public function test_the_permission_command_grants_and_revokes_for_existing_teachers_only(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $student = User::factory()->create(['role' => UserRole::Student]);
        $this->assertFalse($teacher->refresh()->can_manage_inventory);
        $this->assertFalse($teacher->can('manage-inventory'));

        $this->artisan('inventory:permission', ['action' => 'grant', 'email' => $student->email])->assertFailed();
        $this->artisan('inventory:permission', ['action' => 'grant', 'email' => $teacher->email])->assertSuccessful();
        $this->assertTrue($teacher->refresh()->can('manage-inventory'));
        $this->artisan('inventory:permission', ['action' => 'revoke', 'email' => $teacher->email])->assertSuccessful();
        $this->assertFalse($teacher->refresh()->can('manage-inventory'));
        $this->assertFalse($student->refresh()->can_manage_inventory);
    }

    public function test_teachers_without_permission_and_students_cannot_mutate_rewards_or_stock(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $student = User::factory()->create(['role' => UserRole::Student, 'can_manage_inventory' => true]);
        $reward = Reward::factory()->create();
        $this->actingAs($teacher)->get(route('teacher.rewards.index'))->assertOk()->assertDontSee('Create Reward');
        $this->get(route('teacher.rewards.history'))->assertOk();
        foreach ([$teacher, $student] as $account) {
            $this->actingAs($account)->post(route('teacher.rewards.store'), $this->rewardInput())->assertForbidden();
            $this->put(route('teacher.rewards.update', $reward), $this->rewardInput())->assertForbidden();
            $this->put(route('teacher.rewards.compartments.update', 'A'), $this->configuration($reward))->assertForbidden();
            $this->post(route('teacher.rewards.compartments.record', 'A'), ['type' => 'restock', 'quantity_delta' => 1])->assertForbidden();
        }
        $this->assertDatabaseCount('rewards', 1);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_manager_can_create_update_and_deactivate_rewards_with_positive_integer_prices(): void
    {
        $this->actingAs($this->manager)->get(route('teacher.rewards.create'))->assertOk();
        foreach ([0, -10, 1.5, '999999999999'] as $price) {
            $this->post(route('teacher.rewards.store'), $this->rewardInput(['points_cost' => $price]))->assertSessionHasErrors('points_cost');
        }

        $this->post(route('teacher.rewards.store'), $this->rewardInput())->assertRedirect(route('teacher.rewards.index'));
        $reward = Reward::query()->sole();
        $this->assertEquals($this->manager->id, $reward->created_by);
        $this->assertSame(20, $reward->points_cost);
        $this->get(route('teacher.rewards.edit', $reward))->assertOk();
        $this->put(route('teacher.rewards.update', $reward), $this->rewardInput([
            'name' => 'Updated Reward', 'points_cost' => 35, 'is_active' => '0',
        ]))->assertRedirect(route('teacher.rewards.index'));
        $this->assertSame('Updated Reward', $reward->refresh()->name);
        $this->assertSame(35, $reward->points_cost);
        $this->assertFalse($reward->is_active);
    }

    public function test_images_are_validated_generated_served_and_replaced_safely(): void
    {
        $disk = Storage::fake('public');
        $this->actingAs($this->manager);
        foreach ([
            UploadedFile::fake()->createWithContent('payload.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            UploadedFile::fake()->createWithContent('wrong.jpg', $this->png()),
            UploadedFile::fake()->createWithContent('invalid.png', 'ordinary text'),
            UploadedFile::fake()->createWithContent('image.png', $this->png())->size(5121),
            UploadedFile::fake()->createWithContent('wide.png', $this->png(4097)),
        ] as $image) {
            $this->post(route('teacher.rewards.store'), $this->rewardInput(['image' => $image]))->assertSessionHasErrors('image');
        }
        $this->assertSame([], $disk->allFiles());

        $this->post(route('teacher.rewards.store'), $this->rewardInput(['image' => UploadedFile::fake()->createWithContent('prize.png', $this->png())]))
            ->assertRedirect(route('teacher.rewards.index'));
        $reward = Reward::query()->sole();
        $old = $reward->image_path;
        $this->assertMatchesRegularExpression('/^reward-images\/[a-f0-9-]+\.png$/', $old);
        $disk->assertExists($old);
        $this->get(route('rewards.image', basename($old)))->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/reward-images/attachment.svg')->assertNotFound();

        $this->put(route('teacher.rewards.update', $reward), $this->rewardInput([
            'image' => UploadedFile::fake()->createWithContent('replacement.png', $this->png()),
        ]))->assertRedirect(route('teacher.rewards.index'));
        $this->assertNotSame($old, $reward->refresh()->image_path);
        $disk->assertMissing($old);
        $disk->assertExists($reward->image_path);
    }

    public function test_an_uploaded_file_is_removed_if_the_reward_database_write_fails(): void
    {
        $disk = Storage::fake('public');
        Reward::creating(static fn () => throw new RuntimeException('Reward fixture failure.'));
        $this->withoutExceptionHandling();

        try {
            $this->actingAs($this->manager)->post(route('teacher.rewards.store'), $this->rewardInput([
                'image' => UploadedFile::fake()->createWithContent('prize.png', $this->png()),
            ]));
            $this->fail('The simulated write failure was not propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Reward fixture failure.', $exception->getMessage());
        }

        $this->assertSame([], $disk->allFiles());
        $this->assertDatabaseCount('rewards', 0);
    }

    public function test_restock_and_adjustment_record_deltas_and_enforce_stock_limits(): void
    {
        $reward = Reward::factory()->create();
        $this->actingAs($this->manager)->put(route('teacher.rewards.compartments.update', 'A'), $this->configuration($reward))
            ->assertRedirect(route('teacher.rewards.index'));
        $record = route('teacher.rewards.compartments.record', 'A');

        $this->post($record, ['type' => 'restock', 'quantity_delta' => 4])->assertRedirect(route('teacher.rewards.index'));
        $this->post($record, ['type' => 'adjustment', 'quantity_delta' => -2])->assertSessionHasErrors('reason');
        $this->post($record, ['type' => 'adjustment', 'quantity_delta' => -6, 'reason' => 'Count correction'])->assertSessionHasErrors('quantity_delta');
        $this->post($record, ['type' => 'restock', 'quantity_delta' => 7])->assertSessionHasErrors('quantity_delta');
        $this->post($record, ['type' => 'adjustment', 'quantity_delta' => -2, 'reason' => 'Count correction'])->assertRedirect(route('teacher.rewards.index'));

        $this->assertDatabaseHas('dispenser_compartments', ['code' => 'A', 'stock_quantity' => 2]);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'restock', 'quantity_delta' => 4, 'stock_before' => 0, 'stock_after' => 4]);
        $this->assertDatabaseHas('inventory_movements', [
            'type' => 'adjustment', 'quantity_delta' => -2, 'stock_before' => 4, 'stock_after' => 2, 'reason' => 'Count correction',
        ]);
        $this->assertDatabaseCount('inventory_movements', 3);
        $this->get(route('teacher.rewards.history', ['type' => 'adjustment', 'compartment' => 'A']))
            ->assertOk()->assertSee('Count correction')->assertDontSee('Compartment configuration updated.');
    }

    public function test_capacity_and_assignment_cannot_change_under_stock_and_history_survives_reassignment(): void
    {
        $first = Reward::factory()->create();
        $second = Reward::factory()->create();
        $this->configureAndStock('A', $first, 4);
        $this->actingAs($this->manager);
        $url = route('teacher.rewards.compartments.update', 'A');

        $this->put($url, $this->configuration($first, ['capacity' => 3]))->assertSessionHasErrors('capacity');
        $this->put($url, $this->configuration($second))->assertSessionHasErrors('reward_id');
        $this->put($url, $this->configuration($first, ['low_stock_threshold' => 11]))->assertSessionHasErrors('low_stock_threshold');
        $this->put($url, $this->configuration($first, ['stock_quantity' => 9]))->assertRedirect(route('teacher.rewards.index'));
        $this->assertDatabaseHas('dispenser_compartments', ['code' => 'A', 'stock_quantity' => 4]);

        app(RewardInventory::class)->record($this->manager, 'A', InventoryMovementType::Adjustment, -4, 'Compartment emptied');
        $this->put($url, $this->configuration($second))->assertRedirect(route('teacher.rewards.index'));
        $this->assertDatabaseHas('dispenser_compartments', ['code' => 'A', 'reward_id' => $second->id, 'stock_quantity' => 0]);
        $this->assertDatabaseHas('inventory_movements', ['reward_id' => $first->id, 'type' => 'restock']);
        $this->assertSame($first->id, InventoryMovement::query()->latest('id')->firstOrFail()->metadata['before']['reward_id']);

        $this->expectException(QueryException::class);
        $first->delete();
    }

    public function test_direct_database_writes_cannot_set_negative_or_excess_stock(): void
    {
        $reward = Reward::factory()->create();
        $this->configureAndStock('A', $reward, 3);
        foreach ([-1, 11] as $quantity) {
            try {
                DispenserCompartment::query()->where('code', 'A')->update(['stock_quantity' => $quantity]);
                $this->fail('Out-of-range stock bypassed the database.');
            } catch (QueryException) {
                $this->assertDatabaseHas('dispenser_compartments', ['code' => 'A', 'stock_quantity' => 3]);
            }
        }
    }

    public function test_stock_write_rolls_back_if_recording_the_movement_fails(): void
    {
        $reward = Reward::factory()->create();
        $this->configureAndStock('A', $reward, 3);
        InventoryMovement::creating(static fn () => throw new RuntimeException('Movement fixture failure.'));

        try {
            app(RewardInventory::class)->record($this->manager, 'A', InventoryMovementType::Restock, 4, null);
            $this->fail('The audit write failure was not propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Movement fixture failure.', $exception->getMessage());
        }

        $this->assertDatabaseHas('dispenser_compartments', ['code' => 'A', 'stock_quantity' => 3]);
        $this->assertDatabaseCount('inventory_movements', 2);
    }

    public function test_history_is_append_only_and_availability_reports_why_a_reward_cannot_be_used(): void
    {
        $unavailable = Reward::factory()->create(['is_active' => false]);
        $active = Reward::factory()->create();
        $this->configureAndStock('A', $unavailable, 5);
        $this->configureAndStock('B', $active, 0);
        $this->configureAndStock('C', $active, 2, enabled: false);
        $available = app(RewardAvailability::class);
        foreach (['A' => 'reward', 'B' => 'quantity', 'C' => 'compartment', 'D' => 'compartment'] as $code => $error) {
            try {
                $available->requireAvailable($code);
                $this->fail('Unavailable inventory was returned.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($error, $exception->errors());
            }
        }

        $movement = InventoryMovement::query()->firstOrFail();
        $movement->reason = 'Rewritten';
        $this->expectException(LogicException::class);
        $movement->save();
    }

    public function test_student_store_uses_eligible_compartments_the_students_wallet_and_never_changes_inventory(): void
    {
        $student = User::factory()->create(['role' => UserRole::Student]);
        $wallet = PointWallet::factory()->for($student, 'student')->create(['balance' => 45]);
        $cheap = Reward::factory()->create(['name' => 'Affordable Notebook', 'points_cost' => 40]);
        $expensive = Reward::factory()->create(['name' => 'Premium Marker', 'points_cost' => 50]);
        $empty = Reward::factory()->create(['name' => 'Empty Pencils', 'points_cost' => 10]);
        $hidden = Reward::factory()->create(['name' => 'Disabled Sticker']);
        $this->configureAndStock('A', $cheap, 2);
        $this->configureAndStock('B', $expensive, 3);
        $this->configureAndStock('C', $empty, 0);
        $this->configureAndStock('D', $hidden, 1, enabled: false);

        $this->actingAs($student)->get(route('student.rewards.index'))
            ->assertOk()->assertViewHas('balance', 45)->assertSee('Affordable Notebook')->assertSee('Insufficient points')
            ->assertSee('Out of stock')->assertSee('No active card')->assertDontSee('Disabled Sticker');
        $this->get(route('student.rewards.index', ['availability' => 'affordable', 'search' => 'Notebook']))
            ->assertOk()->assertSee('Affordable Notebook')->assertDontSee('Premium Marker')->assertDontSee('Empty Pencils');
        $this->get(route('student.rewards.index', ['availability' => 'out-of-stock']))
            ->assertOk()->assertSee('Empty Pencils')->assertDontSee('Affordable Notebook');

        $cheap->update(['is_active' => false]);
        $this->get(route('student.rewards.index'))->assertOk()->assertDontSee('Affordable Notebook');
        $this->assertSame(45, $wallet->refresh()->balance);
        $this->assertDatabaseHas('dispenser_compartments', ['code' => 'A', 'stock_quantity' => 2]);
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertDatabaseCount('rfid_cards', 0);
        $this->assertDatabaseCount('inventory_movements', 7);
    }

    /** @return array<string, mixed> */
    private function rewardInput(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Notebook', 'description' => 'Pocket notebook for class.', 'points_cost' => 20, 'is_active' => '1',
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function configuration(Reward $reward, array $overrides = []): array
    {
        return array_replace(['reward_id' => $reward->id, 'capacity' => 10, 'low_stock_threshold' => 2, 'is_enabled' => '1'], $overrides);
    }

    private function configureAndStock(string $code, Reward $reward, int $quantity, bool $enabled = true): void
    {
        $inventory = app(RewardInventory::class);
        $inventory->configure($this->manager, $code, $reward->id, 10, 2, $enabled);
        if ($quantity > 0) {
            $inventory->record($this->manager, $code, InventoryMovementType::Restock, $quantity, null);
        }
    }

    private function png(int $width = 1): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, 1, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress("\0".str_repeat("\xff", $width * 3)))
            .$chunk('IEND', '');
    }
}
