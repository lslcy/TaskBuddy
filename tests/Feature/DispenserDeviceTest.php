<?php

namespace Tests\Feature;

use App\DeviceEventType;
use App\DeviceOperationalState;
use App\Exceptions\DeviceApiException;
use App\InventoryMovementType;
use App\Models\DeviceIdentification;
use App\Models\DispenserCompartment;
use App\Models\DispenserDevice;
use App\Models\PointWallet;
use App\Models\Reward;
use App\Models\RfidCard;
use App\Models\User;
use App\RedemptionStatus;
use App\RfidCardStatus;
use App\Services\DispenserDevices;
use App\Services\Redemptions;
use App\Services\RewardInventory;
use App\Services\RfidRegistration;
use App\UserRole;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

class DispenserDeviceTest extends TestCase
{
    private const API = 'https://localhost/api/v1/device';

    private string $collectionBoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
        $this->withoutVite();
    }

    public function test_registration_reserves_one_dispenser_slot_without_commissioning_or_provisioning_it(): void
    {
        $this->artisan('device:register', ['identifier' => 'MAIN-01', 'name' => 'Main dispenser'])->assertSuccessful();
        $this->artisan('device:register', ['identifier' => 'other-01', 'name' => 'Other dispenser'])->assertFailed();
        $this->artisan('device:register', ['identifier' => '../invalid', 'name' => 'Invalid'])->assertFailed();

        $device = DispenserDevice::query()->sole();
        $this->assertSame('main-01', $device->identifier);
        $this->assertTrue($device->is_enabled);
        $this->assertFalse($device->is_commissioned);
        $this->assertNull($device->token_hash);
        $this->assertSame(DeviceEventType::Registered, $device->events()->sole()->type);
    }

    public function test_token_command_displays_new_credentials_once_and_rotation_revokes_the_previous_token(): void
    {
        $device = app(DispenserDevices::class)->register('main-01', 'Main dispenser');
        $this->assertSame(0, Artisan::call('device:token', ['identifier' => $device->identifier]));
        preg_match('/tb_device_[0-9a-f]{64}/', Artisan::output(), $firstMatch);
        $this->assertCount(1, $firstMatch);
        $first = $firstMatch[0];
        $this->assertTrue(hash_equals(hash('sha256', $first), $device->fresh()->token_hash));
        $this->assertArrayNotHasKey('token_hash', $device->fresh()->toArray());

        $this->withToken($first)->getJson(self::API.'/health')
            ->assertOk()->assertDontSee($first)->assertHeaderMissing('Set-Cookie');

        $this->assertSame(0, Artisan::call('device:token', ['identifier' => $device->identifier]));
        preg_match('/tb_device_[0-9a-f]{64}/', Artisan::output(), $secondMatch);
        $this->assertCount(1, $secondMatch);
        $second = $secondMatch[0];
        $this->assertFalse(hash_equals($first, $second));
        $this->assertTrue(hash_equals(hash('sha256', $second), $device->fresh()->token_hash));
        $this->getJson(self::API.'/health')->assertUnauthorized()->assertJsonPath('error.code', 'invalid_device_credentials');
        $this->withToken($second)->getJson(self::API.'/health')->assertOk();

        $this->assertSame([DeviceEventType::Registered, DeviceEventType::TokenIssued, DeviceEventType::TokenRotated],
            $device->events()->orderBy('id')->get()->pluck('type')->all());
        $this->assertSame([null, null, null], $device->events()->orderBy('id')->get()->pluck('metadata')->all());
    }

    public function test_revoked_disabled_and_missing_credentials_cannot_authenticate(): void
    {
        [$device, $token] = $this->provision();
        $this->getJson(self::API.'/health')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer realm="TaskBuddy device"');
        $this->withToken('tb_device_'.str_repeat('0', 64))->getJson(self::API.'/health')->assertUnauthorized();

        $device->is_enabled = false;
        $device->saveOrFail();
        $this->withToken($token)->getJson(self::API.'/health')->assertUnauthorized();
        $device->is_enabled = true;
        $device->saveOrFail();

        $this->artisan('device:revoke', ['identifier' => $device->identifier])->assertSuccessful();
        $this->getJson(self::API.'/health')->assertUnauthorized();
        $this->assertTrue($device->fresh()->is_enabled);
        $this->assertNull($device->fresh()->token_hash);

        $this->artisan('device:disable', ['identifier' => $device->identifier])->assertSuccessful();
        $this->artisan('device:token', ['identifier' => $device->identifier])->assertFailed();
        $this->assertSame('Disabled', $device->fresh()->connectionStatus(now('UTC')));
        $this->assertSame(0, Artisan::call('device:token', ['identifier' => $device->identifier, '--enable' => true]));
        $this->assertTrue($device->fresh()->is_enabled);
    }

    public function test_device_api_requires_https_except_on_the_opted_in_isolated_loopback(): void
    {
        [, $token] = $this->provision();
        $this->withToken($token)->getJson('http://127.0.0.1/api/v1/device/health')
            ->assertForbidden()->assertJsonPath('error.code', 'https_required');

        config(['device.allow_loopback_http' => true]);
        $this->getJson('http://127.0.0.1/api/v1/device/health')->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->getJson('http://127.0.0.1/api/v1/device/health')
            ->assertForbidden()->assertJsonPath('error.code', 'https_required');
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->getJson('http://dispenser.test/api/v1/device/health')
            ->assertForbidden()->assertJsonPath('error.code', 'https_required');
    }

    public function test_health_reports_capabilities_and_leaves_actuation_disabled_even_if_a_device_is_marked_commissioned(): void
    {
        [$device, $token] = $this->provision();
        $device->is_commissioned = true;
        $device->saveOrFail();

        $this->withToken($token)->getJson(self::API.'/health')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('api_version', 'v1')
            ->assertJsonPath('device_identifier', $device->identifier)
            ->assertJsonPath('authenticated', true)
            ->assertJsonPath('commissioned', true)
            ->assertJsonPath('capabilities.heartbeat', true)
            ->assertJsonPath('capabilities.rfid_identification', true)
            ->assertJsonPath('capabilities.student_authorization', true)
            ->assertJsonPath('capabilities.physical_actuation', false)
            ->assertJsonStructure(['server_time']);

        foreach (['authorize', 'collection/pin', 'balance', 'rewards', 'claim', 'start', 'delivery', 'simulate'] as $operation) {
            $this->postJson(self::API.'/'.$operation)->assertNotFound()->assertJsonPath('error.code', 'unsupported_operation');
        }
        $this->assertNull($device->fresh()->last_seen_at);
    }

    public function test_https_forwarding_requires_the_loopback_proxy_key_and_an_allowed_device_route(): void
    {
        [, $token] = $this->provision();
        $key = bin2hex(random_bytes(32));
        $keyFile = tempnam(sys_get_temp_dir(), 'taskbuddy-proxy-');
        $this->assertIsString($keyFile);

        try {
            file_put_contents($keyFile, $key);
            config(['device.https_proxy_key_file' => $keyFile]);
            $base = 'http://127.0.0.1:8000/api/v1/device';

            $this->withToken($token)->withHeaders(['X-Forwarded-Proto' => 'https']);
            $this->getJson($base.'/health')->assertForbidden()->assertJsonPath('error.code', 'https_required');
            $this->withHeaders(['X-TaskBuddy-Proxy-Key' => str_repeat('0', 64)])
                ->getJson($base.'/health')->assertForbidden();
            $this->withHeaders(['X-TaskBuddy-Proxy-Key' => $key])
                ->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
                ->getJson($base.'/health')->assertForbidden();

            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
            $this->getJson($base.'/health')->assertOk()->assertJsonPath('authenticated', true);
            $this->postJson($base.'/scan')->assertUnprocessable()->assertJsonPath('error.code', 'invalid_request');
            $this->postJson($base.'/collection/cancel')->assertUnprocessable()->assertJsonPath('error.code', 'invalid_request');
            $this->withToken('invalid')->getJson($base.'/health')->assertUnauthorized();
        } finally {
            unlink($keyFile);
        }
    }

    public function test_heartbeat_validates_telemetry_and_sets_server_owned_connectivity(): void
    {
        $this->freezeSecond();
        [$device, $token] = $this->provision();
        $this->assertSame('Never connected', $device->connectionStatus(now('UTC')));
        $this->withToken($token);
        $this->postJson(self::API.'/heartbeat', [
            'firmware_version' => 'invalid',
            'boot_id' => 'invalid',
            'operational_state' => 'ready_to_dispense',
            'diagnostics' => ['wifi_password' => 'fictional value'],
        ])->assertUnprocessable()->assertJsonPath('error.code', 'invalid_request')
            ->assertJsonStructure(['error' => ['fields' => ['firmware_version', 'boot_id', 'operational_state', 'diagnostics']]])
            ->assertDontSee('fictional value');
        $this->assertNull($device->fresh()->last_seen_at);

        $boot = (string) Str::uuid();
        $body = [
            'firmware_version' => '0.9.1-test',
            'boot_id' => $boot,
            'operational_state' => 'idle',
            'last_seen_at' => '2099-01-01T00:00:00Z',
            'is_commissioned' => true,
            'diagnostics' => ['wifi_rssi_dbm' => -49, 'free_heap_bytes' => 100000],
        ];
        $this->postJson(self::API.'/heartbeat', $body)->assertOk()
            ->assertExactJson(['received' => true, 'last_seen_at' => now('UTC')->toISOString()])
            ->assertHeaderMissing('Set-Cookie');

        $device->refresh();
        $this->assertSame($boot, $device->boot_id);
        $this->assertSame($body['diagnostics'], $device->diagnostics);
        $this->assertFalse($device->is_commissioned);
        $this->assertSame('Online', $device->connectionStatus(now('UTC')));
        $this->travel(89)->seconds();
        $this->assertSame('Online', $device->connectionStatus(now('UTC')));
        $this->travel(1)->seconds();
        $this->assertSame('Offline', $device->connectionStatus(now('UTC')));

        $this->postJson(self::API.'/heartbeat', array_replace($body, ['operational_state' => 'fault']))->assertOk();
        $this->assertSame('Online', $device->fresh()->connectionStatus(now('UTC')));
        $this->assertDatabaseHas('device_events', ['type' => DeviceEventType::ConnectionRestored]);
        $this->assertDatabaseHas('device_events', ['type' => DeviceEventType::StateChanged]);
        $this->assertDatabaseCount('redemptions', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_scan_replays_a_valid_collection_authorization_without_exposing_student_data_or_changing_ledgers(): void
    {
        [, $token] = $this->provision();
        $card = $this->activeCard('C0FFEE01');
        $slot = DispenserCompartment::query()->where('code', 'A')->sole();
        $requestId = (string) Str::uuid();
        $this->withToken($token);
        $first = $this->scan('c0:ff:ee:01', $requestId)->assertOk();
        $authorization = $first->json('collection_authorization');
        $this->assertMatchesRegularExpression('/\Atb_collection_[0-9a-f]{64}\z/', $authorization);
        $first->assertExactJson(['status' => 'authorized', 'request_id' => $requestId,
            'collection_authorization' => $authorization, 'expires_at' => $first->json('expires_at')]);
        $first->assertDontSee($card->student->email)->assertDontSee($card->uid)
            ->assertHeaderMissing('Set-Cookie');
        $this->scan($card->uid, strtoupper($requestId))->assertOk()->assertExactJson($first->json());

        $record = DeviceIdentification::query()->sole();
        $this->assertStringNotContainsString($authorization, $record->getRawOriginal('challenge'));
        $this->assertSame($card->student_id, $record->collectionAuthorization()['student_id']);
        $this->assertLessThanOrEqual(45, now('UTC')->diffInSeconds($record->expires_at));
        $this->assertSame(70, $card->student->pointWallet()->sole()->balance);
        $this->assertSame(0, $card->student->pointWallet()->sole()->reserved_points);
        $this->assertSame($slot->stock_quantity, $slot->fresh()->stock_quantity);
        $this->assertSame($slot->reserved_quantity, $slot->fresh()->reserved_quantity);
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('redemptions', 0);
    }

    public function test_scan_rejects_malformed_unknown_ineligible_and_revoked_cards(): void
    {
        [, $token] = $this->provision();
        $this->withToken($token);
        $this->scan('bad uid')->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['uid']]]);
        $this->scan('A0B0C0D0', 'not-a-uuid')->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['request_id']]]);
        $this->scan('A0B0C0D0')->assertNotFound()->assertJsonPath('error.code', 'card_unavailable');

        $card = $this->activeCard('A0B0C0D0');
        $firstId = (string) Str::uuid();
        $this->scan($card->uid, $firstId)->assertOk();
        foreach ([RfidCardStatus::Revoked, RfidCardStatus::Rejected, RfidCardStatus::Pending] as $status) {
            $other = RfidCard::factory()->for($card->student, 'student')
                ->state(['status' => $status, 'revoked_at' => $status === RfidCardStatus::Revoked ? now('UTC') : null])->create();
            $this->scan($other->uid)->assertNotFound()->assertJsonPath('error.code', 'card_unavailable');
        }
        $card->status = RfidCardStatus::Revoked;
        $card->revoked_at = now('UTC');
        $card->saveOrFail();
        $this->scan($card->uid, $firstId)->assertNotFound()->assertJsonMissingPath('collection_authorization');
        $this->assertDatabaseCount('device_identifications', 1);
    }

    public function test_scan_validates_the_json_body_without_taking_identifiers_from_the_query_string(): void
    {
        [, $token] = $this->provision();
        $this->withToken($token)->post(self::API.'/scan', ['uid' => 'A0B0C0D0'])
            ->assertStatus(415)->assertJsonPath('error.code', 'json_required');
        $this->postJson(self::API.'/scan?uid=A0B0C0D0&request_id='.Str::uuid())
            ->assertUnprocessable()->assertJsonStructure(['error' => ['fields' => ['uid', 'request_id']]]);
        $this->assertDatabaseCount('device_identifications', 0);
    }

    public function test_new_scans_expiry_and_credential_changes_invalidate_previous_identifications(): void
    {
        $this->freezeSecond();
        [$device, $token] = $this->provision();
        $firstCard = $this->activeCard('C0FFEE01');
        $secondCard = $this->activeCard('C0FFEE02');
        $this->withToken($token);

        $firstId = (string) Str::uuid();
        $secondId = (string) Str::uuid();
        $this->scan($firstCard->uid, $firstId)->assertOk();
        $this->scan($secondCard->uid, $firstId)->assertConflict()->assertJsonPath('error.code', 'request_conflict');
        $this->scan($secondCard->uid, $secondId)->assertOk();
        $this->scan($firstCard->uid, $firstId)->assertGone()->assertJsonMissingPath('collection_authorization');
        $this->assertDatabaseCount('device_identifications', 2);
        $this->assertSame(1, DeviceIdentification::query()->whereNull('invalidated_at')->count());

        $this->travel(45)->seconds();
        $this->scan($secondCard->uid, $secondId)->assertGone()->assertJsonPath('error.code', 'collection_unavailable');

        $thirdId = (string) Str::uuid();
        $this->scan($secondCard->uid, $thirdId)->assertOk();
        $replacement = app(DispenserDevices::class)->issueToken($device->identifier);
        $this->scan($secondCard->uid, $thirdId)->assertUnauthorized();
        $this->withToken($replacement)->scan($secondCard->uid, $thirdId)->assertGone();
        $this->assertDatabaseCount('device_identifications', 3);
    }

    public function test_new_boots_and_legacy_identification_challenges_cannot_authorize_a_replayed_request(): void
    {
        [$device, $token] = $this->provision();
        $card = $this->activeCard('C0FFEE01');
        $request = ['uid' => $card->uid, 'request_id' => (string) Str::uuid(), 'boot_id' => (string) Str::uuid()];
        $this->withToken($token)->postJson(self::API.'/scan', $request)
            ->assertConflict()->assertJsonPath('error.code', 'boot_not_current');
        $this->assertDatabaseCount('device_identifications', 0);

        $this->startCollectionBoot();
        $device->identifications()->create(['request_id' => $request['request_id'], 'rfid_card_id' => $card->id,
            'challenge' => bin2hex(random_bytes(32)), 'expires_at' => now('UTC')->addSeconds(45)]);
        $this->scan($card->uid, $request['request_id'])->assertGone();
        $this->assertDatabaseCount('device_identifications', 1);

        $valid = $this->scan($card->uid)->assertOk()->json();
        $previousBoot = $this->collectionBoot;
        $this->startCollectionBoot();
        $this->postJson(self::API.'/scan', ['uid' => $card->uid, 'request_id' => $valid['request_id'], 'boot_id' => $previousBoot])
            ->assertConflict()->assertJsonPath('error.code', 'boot_not_current');
        $this->scan($card->uid, $valid['request_id'])->assertGone();
        $this->assertDatabaseCount('device_identifications', 2);
    }

    public function test_cancellation_is_idempotent_and_cannot_cancel_a_different_collection(): void
    {
        [, $token] = $this->provision();
        $card = $this->activeCard('C0FFEE01');
        $this->withToken($token);
        $first = $this->scan($card->uid)->assertOk()->json();
        $second = $this->scan($card->uid)->assertOk()->json();
        $endpoint = self::API.'/collection/cancel';
        $body = ['request_id' => $second['request_id'], 'collection_authorization' => $second['collection_authorization']];

        $this->postJson($endpoint, array_replace($body, ['collection_authorization' => $first['collection_authorization']]))
            ->assertGone();
        $this->scan($card->uid, $second['request_id'])->assertOk()->assertExactJson($second);
        $this->postJson($endpoint, $body)->assertOk()->assertExactJson(['status' => 'cancelled', 'request_id' => $second['request_id']]);
        $this->postJson($endpoint, $body)->assertOk();
        $this->scan($card->uid, $second['request_id'])->assertGone();
        $this->assertDatabaseCount('redemptions', 0);
    }

    public function test_follow_up_operations_recheck_the_bound_device_student_and_active_card(): void
    {
        [$device, $token] = $this->provision();
        $card = $this->activeCard('C0FFEE01');
        $this->withToken($token);
        $authorization = $this->scan($card->uid)->assertOk()->json();
        $devices = app(DispenserDevices::class);
        $run = fn (DispenserDevice $candidate) => $devices->withCollectionAuthorization($candidate,
            $authorization['request_id'], $authorization['collection_authorization'], fn (RfidCard $active): int => $active->id);
        $this->assertSame($card->id, $run($device->fresh()));

        $otherDevice = DispenserDevice::query()->create(['dispenser_slot' => 2, 'identifier' => 'other-02', 'name' => 'Isolated fixture']);
        $otherDevice->token_hash = hash('sha256', random_bytes(32));
        $otherDevice->saveOrFail();
        $unavailable = static fn (DeviceApiException $error): bool => $error->getStatusCode() === 410;
        $this->assertThrows(fn () => $run($otherDevice), $unavailable);

        $student = $card->student;
        $student->must_change_password = true;
        $student->saveOrFail();
        $this->assertThrows(fn () => $run($device->fresh()), $unavailable);
        $this->scan($card->uid)->assertNotFound();
        $student->must_change_password = false;
        $student->saveOrFail();

        app(RfidRegistration::class)->reportLost($student, $card->id);
        $this->assertThrows(fn () => $run($device->fresh()), $unavailable);
        $this->assertDatabaseCount('redemptions', 0);
    }

    public function test_scan_rate_limit_persists_across_request_ids_and_token_rotation(): void
    {
        [$device, $token] = $this->provision();
        $this->withToken($token);
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->scan('A0B0C0D0')->assertNotFound();
        }

        $replacement = app(DispenserDevices::class)->issueToken($device->identifier);
        $this->withToken($replacement)->scan('A0B0C0D0')->assertTooManyRequests()
            ->assertHeader('Retry-After')->assertJsonPath('error.code', 'rate_limited');
        $this->assertDatabaseCount('device_identifications', 0);
    }

    public function test_device_events_reject_model_updates_and_removals(): void
    {
        [$device] = $this->provision();
        $event = $device->events()->oldest('id')->firstOrFail();
        try {
            $event->update(['type' => DeviceEventType::Disabled]);
            $this->fail('Device event update was accepted.');
        } catch (LogicException) {
            $this->assertSame(DeviceEventType::Registered, $event->fresh()->type);
        }

        $this->expectException(LogicException::class);
        $event->delete();
    }

    public function test_only_inventory_managers_can_see_real_device_monitoring_and_review_records(): void
    {
        $path = route('teacher.dispenser.index');
        $this->get($path)->assertRedirect(route('login'));
        $student = User::factory()->create(['role' => UserRole::Student, 'can_manage_inventory' => true]);
        $this->actingAs($student)->get($path)->assertForbidden();
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $this->actingAs($teacher)->get($path)->assertForbidden();

        $manager = User::factory()->create(['role' => UserRole::Teacher, 'can_manage_inventory' => true]);
        $this->actingAs($manager)->get($path)->assertOk()->assertSee('No dispenser registered')
            ->assertSee('Compartment D')->assertSee('No redemption transactions are awaiting review.');

        [$device, $token] = $this->provision();
        $this->get($path)->assertOk()->assertSee('Never connected')->assertSee('Not commissioned')->assertDontSee($token);
        $device->last_seen_at = now('UTC')->subMinutes(3);
        $device->operational_state = DeviceOperationalState::Fault;
        $device->firmware_version = '0.9.1-test';
        $device->saveOrFail();

        $card = $this->activeCard('C0FFEE01');
        $reward = Reward::factory()->for($manager, 'creator')->create(['name' => 'Fictional geometry kit', 'points_cost' => 20]);
        $inventory = app(RewardInventory::class);
        $inventory->configure($manager, 'A', $reward->id, 10, 2, true);
        $inventory->record($manager, 'A', InventoryMovementType::Restock, 4, 'Isolated fixture');
        $redemptions = app(Redemptions::class);
        $record = $redemptions->reserveWebsite($card->student, 'A', (string) Str::uuid());
        $claimKey = (string) Str::uuid();
        $redemptions->claim($record->reference, $card->uid, $claimKey);
        $redemptions->markUncertain($record->reference, $claimKey, 'Isolated fixture awaiting review');

        $this->get($path)->assertOk()->assertSee('Offline')->assertSee('Fault')->assertSee('0.9.1-test')
            ->assertSee('Physical dispensing unavailable')->assertSee('Fictional geometry kit')
            ->assertSee('4 / 10 in stock')->assertSee('1 held')->assertSee(route('teacher.redemptions.show', $record->reference))
            ->assertDontSee($token)->assertDontSee($device->token_hash);
        $this->assertSame(RedemptionStatus::NeedsReview, $record->fresh()->status);
    }

    public function test_live_status_fragment_reuses_the_monitor_permissions_and_server_clock(): void
    {
        $path = route('teacher.dispenser.status');
        $this->get($path)->assertRedirect(route('login'));
        $student = User::factory()->create(['role' => UserRole::Student]);
        $this->actingAs($student)->get($path)->assertForbidden();
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $this->actingAs($teacher)->get($path)->assertForbidden();

        $this->freezeSecond();
        [$device, $token] = $this->provision();
        $manager = User::factory()->create(['role' => UserRole::Teacher, 'can_manage_inventory' => true]);
        $this->actingAs($manager)->get($path)->assertOk()->assertSee('Never connected');
        $heartbeat = [
            'firmware_version' => '0.9.2-connectivity',
            'boot_id' => (string) Str::uuid(),
            'operational_state' => 'maintenance',
        ];
        $this->withToken($token)->postJson(self::API.'/heartbeat', $heartbeat)->assertOk();
        $this->get($path)->assertOk()->assertSee('Online')->assertSee('Maintenance')->assertSee('0.9.2-connectivity')
            ->assertSee('Physical dispensing unavailable')->assertDontSee($token);
        $this->travel(90)->seconds();
        $this->get($path)->assertOk()->assertSee('Offline');
        $this->postJson(self::API.'/heartbeat', $heartbeat)->assertOk();
        $this->get($path)->assertOk()->assertSee('Online');
        app(DispenserDevices::class)->deactivate($device->identifier, disable: true);
        $this->get($path)->assertOk()->assertSee('Disabled');

        $this->assertDatabaseCount('redemptions', 0);
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    /** @return array{DispenserDevice, string} */
    private function provision(): array
    {
        $devices = app(DispenserDevices::class);
        $device = $devices->register('main-01', 'Main dispenser');

        return [$device, $devices->issueToken($device->identifier)];
    }

    private function scan(string $uid, ?string $requestId = null): TestResponse
    {
        if ($this->collectionBoot === '') {
            $this->startCollectionBoot();
        }

        return $this->postJson(self::API.'/scan', ['uid' => $uid, 'request_id' => $requestId ?? (string) Str::uuid(),
            'boot_id' => $this->collectionBoot]);
    }

    private function startCollectionBoot(): void
    {
        $this->collectionBoot = (string) Str::uuid();
        $this->postJson(self::API.'/heartbeat', ['firmware_version' => '0.9.3-rfid',
            'boot_id' => $this->collectionBoot, 'operational_state' => 'maintenance'])->assertOk();
    }

    private function activeCard(string $uid): RfidCard
    {
        $card = RfidCard::factory()->active()->create(['uid' => $uid]);
        PointWallet::factory()->for($card->student, 'student')->create(['balance' => 70]);

        return $card;
    }
}
