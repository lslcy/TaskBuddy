<?php

namespace App\Models;

use App\RedemptionStatus;
use Database\Factories\RedemptionEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable(['actor_id', 'type', 'previous_status', 'new_status', 'metadata'])]
class RedemptionEvent extends Model
{
    /** @use HasFactory<RedemptionEventFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        $reject = static fn () => throw new LogicException('Redemption events are append-only.');
        static::updating($reject);
        static::deleting($reject);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['previous_status' => RedemptionStatus::class, 'new_status' => RedemptionStatus::class,
            'metadata' => 'array', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<Redemption, $this> */
    public function redemption(): BelongsTo
    {
        return $this->belongsTo(Redemption::class);
    }
}
