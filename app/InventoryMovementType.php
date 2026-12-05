<?php

namespace App;

enum InventoryMovementType: string
{
    case Restock = 'restock';
    case Adjustment = 'adjustment';
    case Configuration = 'configuration';
    case Redemption = 'redemption';

    public function label(): string
    {
        return match ($this) {
            self::Restock => 'Restock',
            self::Adjustment => 'Stock correction',
            self::Configuration => 'Configuration',
            self::Redemption => 'Redemption',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Restock => 'green',
            self::Adjustment => 'orange',
            self::Configuration => 'blue',
            self::Redemption => 'purple',
        };
    }
}
