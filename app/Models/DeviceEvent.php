<?php

namespace App\Models;

use App\DeviceEventType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

#[Fillable(['type', 'metadata'])]
class DeviceEvent extends Model
{
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        $rejectChange = static fn () => throw new LogicException('Device events are append-only.');
        static::updating($rejectChange);
        static::deleting($rejectChange);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => DeviceEventType::class, 'metadata' => 'array', 'created_at' => 'immutable_datetime'];
    }
}
