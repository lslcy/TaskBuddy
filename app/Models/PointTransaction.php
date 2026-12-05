<?php

namespace App\Models;

use App\PointTransactionType;
use Database\Factories\PointTransactionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PointTransaction extends Model
{
    /** @use HasFactory<PointTransactionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected static function booted(): void
    {
        $rejectChange = static fn () => throw new LogicException('Point transactions are append-only.');
        static::updating($rejectChange);
        static::deleting($rejectChange);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'balance_after' => 'integer',
            'type' => PointTransactionType::class,
            'scoring' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PointWallet, $this> */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(PointWallet::class, 'wallet_id');
    }

    /** @return BelongsTo<Submission, $this> */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    /** @return BelongsTo<TaskAssignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TaskAssignment::class, 'task_assignment_id');
    }

    /** @return BelongsTo<Redemption, $this> */
    public function redemption(): BelongsTo
    {
        return $this->belongsTo(Redemption::class);
    }

    /** @param Builder<PointTransaction> $query */
    public function scopeEarned(Builder $query): void
    {
        $query->where('type', PointTransactionType::Earned);
    }
}
