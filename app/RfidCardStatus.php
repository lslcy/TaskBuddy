<?php

namespace App;

enum RfidCardStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Rejected = 'rejected';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending confirmation',
            self::Active => 'Active',
            self::Rejected => 'Request closed',
            self::Revoked => 'Revoked',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'orange',
            self::Active => 'green',
            self::Rejected => 'purple',
            self::Revoked => 'red',
        };
    }
}
