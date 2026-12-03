<?php

namespace App\Models;

use Database\Factories\RewardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'points_cost', 'is_active'])]
class Reward extends Model
{
    /** @use HasFactory<RewardFactory> */
    use HasFactory;

    protected $attributes = ['is_active' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['points_cost' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<DispenserCompartment, $this> */
    public function compartments(): HasMany
    {
        return $this->hasMany(DispenserCompartment::class);
    }

    /** @param Builder<Reward> $query */
    public function scopeSearch(Builder $query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $query->where(fn (Builder $reward) => $reward->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("description LIKE ? ESCAPE '!'", [$pattern]));
    }
}
