<?php

namespace App\Models;

use Database\Factories\PointWalletFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PointWallet extends Model
{
    /** @use HasFactory<PointWalletFactory> */
    use HasFactory;

    protected $attributes = ['balance' => 0, 'reserved_points' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['balance' => 'integer', 'reserved_points' => 'integer'];
    }

    public function availableBalance(): int
    {
        return $this->balance - $this->reserved_points;
    }

    /** @return BelongsTo<User, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** @return HasMany<PointTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class, 'wallet_id');
    }
}
