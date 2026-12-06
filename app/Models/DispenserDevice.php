<?php

namespace App\Models;

use App\DeviceOperationalState;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['dispenser_slot', 'identifier', 'name'])]
#[Hidden(['token_hash', 'boot_id', 'diagnostics'])]
class DispenserDevice extends Model
{
    public const SLOT = 1;

    protected $attributes = ['is_enabled' => true, 'is_commissioned' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_commissioned' => 'boolean',
            'last_seen_at' => 'immutable_datetime',
            'operational_state' => DeviceOperationalState::class,
            'diagnostics' => 'array',
        ];
    }

    /** @return HasMany<DeviceEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(DeviceEvent::class);
    }

    /** @return HasMany<DeviceIdentification, $this> */
    public function identifications(): HasMany
    {
        return $this->hasMany(DeviceIdentification::class);
    }

    public function connectionStatus(CarbonInterface $now): string
    {
        return match (true) {
            ! $this->is_enabled => 'Disabled',
            $this->last_seen_at === null => 'Never connected',
            $this->token_hash === null || $this->last_seen_at->lte($now->copy()->subSeconds((int) config('device.heartbeat_stale_seconds'))) => 'Offline',
            default => 'Online',
        };
    }
}
