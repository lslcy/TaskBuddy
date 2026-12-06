<?php

use App\Exceptions\DeviceApiException;
use App\Models\DeviceIdentification;
use App\Models\DispenserDevice;
use App\Models\PointWallet;
use App\Models\RfidCard;
use App\Services\DispenserDevices;
use App\Services\RfidRegistration;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

require __DIR__.'/redemption-concurrency.php';

/** @param array{uid: string, request_id: string, boot_id: string} $job */
function deviceWorker(array $job, string $marker): void
{
    $app = inventoryApp();
    fixtureConnection($app);
    $authenticated = DispenserDevice::query()->sole();
    verify(file_put_contents($marker, 'ready') !== false, 'Could not signal worker readiness.');

    try {
        $result = $app->make(DispenserDevices::class)->authorizeScan($authenticated, $job['uid'], $job['request_id'], $job['boot_id']);
        echo hash('sha256', $result->collectionAuthorization()['token'])."\n";
    } catch (DeviceApiException $exception) {
        echo $exception->getStatusCode()."\n";
    }
}

function deviceSuite(): void
{
    $app = inventoryApp();
    $db = fixtureConnection($app);
    verify($app->make(Kernel::class)->call('migrate', ['--database' => $db->getName(), '--force' => true, '--no-interaction' => true]) === 0,
        'Device fixture migrations failed.');
    $devices = $app->make(DispenserDevices::class);
    $device = $devices->register('fixture-01', 'Isolated test dispenser');
    $devices->issueToken($device->identifier);
    $boot = (string) Str::uuid();
    $devices->heartbeat($device->fresh(), ['boot_id' => $boot, 'firmware_version' => '0.9.3-rfid', 'operational_state' => 'maintenance']);
    $card = RfidCard::factory()->active()->create();
    PointWallet::factory()->for($card->student, 'student')->create();
    $otherCard = RfidCard::factory()->active()->create();
    PointWallet::factory()->for($otherCard->student, 'student')->create();
    $hold = static fn () => DispenserDevice::query()->lockForUpdate()->findOrFail($device->id);

    $scan = ['uid' => $card->uid, 'request_id' => (string) Str::uuid(), 'boot_id' => $boot];
    $results = redemptionRace($db, $hold, [$scan, $scan], __FILE__);
    verify(DeviceIdentification::query()->count() === 1
        && $results[0] === $results[1]
        && $results[0] === hash('sha256', DeviceIdentification::query()->sole()->collectionAuthorization()['token']),
        'Concurrent retries failed to share one persisted authorization.');
    echo "Duplicate scans: one persisted collection authorization.\n";

    $next = ['uid' => $otherCard->uid, 'request_id' => (string) Str::uuid(), 'boot_id' => $boot];
    $another = ['uid' => $card->uid, 'request_id' => (string) Str::uuid(), 'boot_id' => $boot];
    $results = redemptionRace($db, $hold, [$next, $another], __FILE__);
    verify(DeviceIdentification::query()->count() === 3
        && DeviceIdentification::query()->whereNull('invalidated_at')->count() === 1
        && $results[0] !== $results[1],
        'Concurrent different scans left more than one active identification.');
    echo "Competing scans: only one identification remains active.\n";

    $new = ['uid' => $card->uid, 'request_id' => (string) Str::uuid(), 'boot_id' => $boot];
    $rotate = static fn () => $devices->issueToken($device->identifier);
    verify(redemptionRace($db, $rotate, [$new, $new], __FILE__) === ['401', '401']
        && DeviceIdentification::query()->count() === 3
        && ! DeviceIdentification::query()->whereNull('invalidated_at')->exists(),
        'A scan authenticated before rotation wrote with the revoked credential.');
    verify(! $db->table('redemptions')->exists() && ! $db->table('point_transactions')->exists()
        && ! $db->table('inventory_movements')->exists(), 'Identification changed a business ledger.');
    echo "Rotation race: stale writes rejected and business ledgers untouched.\n";

    $revoke = fn () => $app->make(RfidRegistration::class)->reportLost($card->student, $card->id);
    verify(redemptionRace($db, $revoke, [$new, $new], __FILE__) === ['404', '404']
        && DeviceIdentification::query()->count() === 3,
        'A scan obtained collection authorization after the card was revoked.');
    echo "Card revocation race: stale scans rejected.\n";
}

try {
    match ($argv[1] ?? null) {
        null => runProvisioner(__FILE__),
        'suite' => deviceSuite(),
        'worker' => deviceWorker(json_decode(base64_decode($argv[2]), true, flags: JSON_THROW_ON_ERROR), $argv[3]),
        default => throw new RuntimeException('Unknown device verifier operation.'),
    };
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
}
