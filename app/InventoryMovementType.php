<?php

namespace App;

enum InventoryMovementType: string
{
    case Restock = 'restock';
    case Adjustment = 'adjustment';
    case Configuration = 'configuration';

    public function label(): string
    {
        return match ($this) {
            self::Restock => 'Restock',
            self::Adjustment => 'Stock correction',
            self::Configuration => 'Configuration',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Restock => 'green',
            self::Adjustment => 'orange',
            self::Configuration => 'blue',
        };
    }
}
