<?php

namespace App\Models;

use App\RfidCardEventType;
use Database\Factories\RfidCardEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['actor_id', 'type', 'metadata'])]
class RfidCardEvent extends Model
{
    /** @use HasFactory<RfidCardEventFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        $rejectChange = static fn () => throw new LogicException('RFID card events are append-only.');
        static::updating($rejectChange);
        static::deleting($rejectChange);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => RfidCardEventType::class,
            'metadata' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<RfidCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(RfidCard::class, 'rfid_card_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
