<?php

namespace App\Services;

use App\DeviceEventType;
use App\DeviceOperationalState;
use App\Exceptions\DeviceApiException;
use App\Models\DeviceIdentification;
use App\Models\DispenserDevice;
use App\Models\RfidCard;
use Carbon\CarbonInterface;
use Closure;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final class DispenserDevices
{
    public function __construct(private RfidLookup $rfid) {}

    public function register(string $identifier, string $name): DispenserDevice
    {
        $identifier = strtolower(trim($identifier));
        $name = trim($name);
        if (! preg_match('/\A[a-z0-9][a-z0-9-]{2,63}\z/', $identifier)
            || $name === '' || mb_strlen($name) > 100 || preg_match('/[\x00-\x1f\x7f]/', $name)) {
            throw new DomainException('Use a 3–64 character device identifier (letters, digits, hyphens) and a name up to 100 characters.');
        }

        try {
            return DB::transaction(function () use ($identifier, $name): DispenserDevice {
                $device = DispenserDevice::query()->create([
                    'dispenser_slot' => DispenserDevice::SLOT,
                    'identifier' => $identifier,
                    'name' => $name,
                ]);
                $device->events()->create(['type' => DeviceEventType::Registered]);

                return $device;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('A dispenser is already registered. Use its identifier to provision a replacement credential.');
        }
    }

    public function issueToken(string $identifier, bool $enable = false): string
    {
        return DB::transaction(function () use ($identifier, $enable): string {
            $device = $this->lockByIdentifier($identifier);
            if (! $device->is_enabled && ! $enable) {
                throw new DomainException('This device is disabled. Use --enable to re-enable it and issue a new token.');
            }

            $token = 'tb_device_'.bin2hex(random_bytes(32));
            $tokenEvent = $device->token_hash === null ? DeviceEventType::TokenIssued : DeviceEventType::TokenRotated;
            $wasDisabled = ! $device->is_enabled;
            $device->token_hash = hash('sha256', $token);
            $device->is_enabled = true;
            $device->saveOrFail();
            $this->invalidateIdentifications($device, now('UTC'));
            $device->events()->create(['type' => $tokenEvent]);
            if ($wasDisabled) {
                $device->events()->create(['type' => DeviceEventType::Enabled]);
            }

            return $token;
        }, 3);
    }

    public function deactivate(string $identifier, bool $disable): void
    {
        DB::transaction(function () use ($identifier, $disable): void {
            $device = $this->lockByIdentifier($identifier);
            $hadCredential = $device->token_hash !== null;
            $wasEnabled = $device->is_enabled;
            $device->token_hash = null;
            if ($disable) {
                $device->is_enabled = false;
            }
            $device->saveOrFail();
            $this->invalidateIdentifications($device, now('UTC'));
            if ($hadCredential) {
                $device->events()->create(['type' => DeviceEventType::TokenRevoked]);
            }
            if ($disable && $wasEnabled) {
                $device->events()->create(['type' => DeviceEventType::Disabled]);
            }
        }, 3);
    }

    /** @param array{firmware_version: string, boot_id: string, operational_state: string, diagnostics?: array<string, int>} $input */
    public function heartbeat(DispenserDevice $authenticatedDevice, array $input): DispenserDevice
    {
        return DB::transaction(function () use ($authenticatedDevice, $input): DispenserDevice {
            $device = $this->lockAuthenticatedDevice($authenticatedDevice);
            $now = now('UTC')->startOfSecond();
            $previousConnection = $device->connectionStatus($now);
            $previousState = $device->operational_state;
            $previousFirmware = $device->firmware_version;
            $bootChanged = $device->boot_id !== $input['boot_id'];

            $device->firmware_version = $input['firmware_version'];
            $device->boot_id = $input['boot_id'];
            $device->operational_state = DeviceOperationalState::from($input['operational_state']);
            $device->diagnostics = $input['diagnostics'] ?? null;
            $device->last_seen_at = $now;
            $device->saveOrFail();

            if ($bootChanged) {
                $this->invalidateIdentifications($device, $now);
            }
            if ($previousConnection === 'Never connected') {
                $device->events()->create(['type' => DeviceEventType::HeartbeatReceived]);
            } else {
                if ($previousConnection === 'Offline') {
                    $device->events()->create(['type' => DeviceEventType::ConnectionRestored]);
                }
                if ($bootChanged) {
                    $device->events()->create(['type' => DeviceEventType::BootChanged]);
                }
                if ($previousState !== $device->operational_state) {
                    $device->events()->create([
                        'type' => DeviceEventType::StateChanged,
                        'metadata' => ['previous' => $previousState?->value, 'state' => $device->operational_state->value],
                    ]);
                }
                if ($previousFirmware !== $device->firmware_version) {
                    $device->events()->create(['type' => DeviceEventType::FirmwareChanged]);
                }
            }

            return $device;
        }, 3);
    }

    public function authorizeScan(DispenserDevice $authenticatedDevice, string $uid, string $requestId, string $bootId): DeviceIdentification
    {
        return DB::transaction(function () use ($authenticatedDevice, $uid, $requestId, $bootId): DeviceIdentification {
            $device = $this->lockAuthenticatedDevice($authenticatedDevice);
            if ($device->boot_id !== $bootId) {
                throw new DeviceApiException(409, 'boot_not_current', 'Send a heartbeat for the current boot before scanning.');
            }

            $match = $this->rfid->eligibleCard($uid);
            $card = $match ? $this->rfid->lockCollectionCard($match->id, $match->student_id) : null;
            if ($card === null || $card->uid !== $match->uid) {
                throw new DeviceApiException(404, 'card_unavailable', 'That card is unavailable for collection.');
            }

            $now = now('UTC')->startOfSecond();
            $existing = $device->identifications()->where('request_id', $requestId)->first();
            if ($existing !== null) {
                if ($existing->rfid_card_id !== $card->id) {
                    throw new DeviceApiException(409, 'request_conflict', 'This request ID is already bound to a different scan.');
                }
                $authorization = $existing->collectionAuthorization();
                if ($existing->invalidated_at !== null || $existing->expires_at->lte($now)
                    || $authorization === null || $authorization['boot_id'] !== $bootId
                    || $authorization['student_id'] !== $card->student_id) {
                    throw $this->collectionUnavailable();
                }

                return $existing;
            }

            $this->invalidateIdentifications($device, $now);

            return $device->identifications()->create([
                'request_id' => $requestId,
                'rfid_card_id' => $card->id,
                'challenge' => json_encode([
                    'token' => 'tb_collection_'.bin2hex(random_bytes(32)),
                    'student_id' => $card->student_id,
                    'boot_id' => $bootId,
                ], JSON_THROW_ON_ERROR),
                'expires_at' => $now->copy()->addSeconds((int) config('device.collection_authorization_seconds', 45)),
            ]);
        }, 3);
    }

    public function cancelCollection(DispenserDevice $authenticatedDevice, string $requestId, #[SensitiveParameter] string $token): void
    {
        DB::transaction(function () use ($authenticatedDevice, $requestId, $token): void {
            $device = $this->lockAuthenticatedDevice($authenticatedDevice);
            [$record] = $this->findCollectionAuthorization($device, $requestId, $token);
            $now = now('UTC');
            if ($record->invalidated_at === null && $record->expires_at->gt($now)) {
                $record->invalidated_at = $now;
                $record->saveOrFail();
            }
        }, 3);
    }

    /**
     * Execute a later collection operation while the device, student, and card are locked.
     *
     * @template TResult
     *
     * @param  Closure(RfidCard): TResult  $operation
     * @return TResult
     */
    public function withCollectionAuthorization(
        DispenserDevice $authenticatedDevice,
        string $requestId,
        #[SensitiveParameter] string $token,
        Closure $operation,
    ): mixed {
        return DB::transaction(function () use ($authenticatedDevice, $requestId, $token, $operation): mixed {
            $device = $this->lockAuthenticatedDevice($authenticatedDevice);
            [$record, $authorization] = $this->findCollectionAuthorization($device, $requestId, $token);
            if ($record->invalidated_at !== null || $record->expires_at->lte(now('UTC'))
                || $authorization['boot_id'] !== $device->boot_id) {
                throw $this->collectionUnavailable();
            }

            $card = $this->rfid->lockCollectionCard($record->rfid_card_id, $authorization['student_id']);
            if ($card === null || $record->expires_at->lte(now('UTC'))) {
                throw $this->collectionUnavailable();
            }

            return $operation($card);
        }, 3);
    }

    /** @return array{DeviceIdentification, array{token: string, student_id: int, boot_id: string}} */
    private function findCollectionAuthorization(DispenserDevice $device, string $requestId, #[SensitiveParameter] string $token): array
    {
        $record = $device->identifications()->where('request_id', $requestId)->first();
        $authorization = $record?->collectionAuthorization();
        if ($authorization === null || ! hash_equals($authorization['token'], $token)) {
            throw $this->collectionUnavailable();
        }

        return [$record, $authorization];
    }

    private function collectionUnavailable(): DeviceApiException
    {
        return new DeviceApiException(410, 'collection_unavailable', 'Tap an eligible card again with a new request ID.');
    }

    private function lockByIdentifier(string $identifier): DispenserDevice
    {
        return DispenserDevice::query()->where('identifier', strtolower(trim($identifier)))->lockForUpdate()->first()
            ?? throw new DomainException('No registered device matches that identifier.');
    }

    private function lockAuthenticatedDevice(DispenserDevice $authenticatedDevice): DispenserDevice
    {
        $device = DispenserDevice::query()->lockForUpdate()->find($authenticatedDevice->getKey());
        if ($device === null || ! $device->is_enabled || $device->token_hash === null
            || $device->token_hash !== $authenticatedDevice->token_hash) {
            throw DeviceApiException::unauthorized();
        }

        return $device;
    }

    private function invalidateIdentifications(DispenserDevice $device, CarbonInterface $now): void
    {
        $device->identifications()->whereNull('invalidated_at')->where('expires_at', '>', $now)
            ->update(['invalidated_at' => $now]);
    }
}
