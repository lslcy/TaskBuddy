<?php

namespace App\Models;

use App\RedemptionSource;
use App\RedemptionStatus;
use Database\Factories\RedemptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable(['reference', 'idempotency_key', 'student_id', 'wallet_id', 'rfid_card_id', 'reward_id', 'compartment_id',
    'source', 'status', 'points_cost', 'reward_name_snapshot', 'compartment_code_snapshot', 'reserved_at', 'expires_at'])]
#[Hidden(['idempotency_key', 'claim_key', 'holding_student', 'machine_slot'])]
class Redemption extends Model
{
    /** @use HasFactory<RedemptionFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(function (self $redemption): void {
            if ($redemption->isDirty(['reference', 'idempotency_key', 'student_id', 'wallet_id', 'rfid_card_id',
                'reward_id', 'compartment_id', 'source', 'points_cost', 'reward_name_snapshot', 'compartment_code_snapshot',
                'reserved_at', 'expires_at'])) {
                throw new LogicException('Redemption snapshots cannot change.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Redemption history cannot be deleted.'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        $dates = ['reserved_at', 'expires_at', 'authorized_at', 'claim_expires_at', 'dispensing_started_at', 'completed_at',
            'cancelled_at', 'expired_at', 'failed_at'];

        return array_fill_keys($dates, 'immutable_datetime') + [
            'source' => RedemptionSource::class,
            'status' => RedemptionStatus::class,
            'points_cost' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** @return HasMany<RedemptionEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(RedemptionEvent::class);
    }

    /** @param Builder<Redemption> $query */
    public function scopeHolding(Builder $query): void
    {
        $query->whereIn('status', RedemptionStatus::holding());
    }
}
