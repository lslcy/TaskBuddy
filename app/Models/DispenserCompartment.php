<?php

namespace App\Models;

use Database\Factories\DispenserCompartmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DispenserCompartment extends Model
{
    /** @use HasFactory<DispenserCompartmentFactory> */
    use HasFactory;

    public const CODES = ['A', 'B', 'C', 'D'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'stock_quantity' => 'integer',
            'reserved_quantity' => 'integer',
            'low_stock_threshold' => 'integer',
            'is_enabled' => 'boolean',
        ];
    }

    /** @return BelongsTo<Reward, $this> */
    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }

    /** @return HasMany<InventoryMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class, 'compartment_id');
    }

    public function isLowStock(): bool
    {
        return $this->is_enabled && $this->stock_quantity > 0 && $this->stock_quantity <= $this->low_stock_threshold;
    }

    public function availableQuantity(): int
    {
        return $this->stock_quantity - $this->reserved_quantity;
    }
}
