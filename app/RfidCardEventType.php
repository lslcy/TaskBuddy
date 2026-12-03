<?php

namespace App;

enum RfidCardEventType: string
{
    case Requested = 'requested';
    case Activated = 'activated';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Invalidated = 'invalidated';
    case Revoked = 'revoked';
    case Replaced = 'replaced';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Registration requested',
            self::Activated => 'Card confirmed',
            self::Rejected => 'Registration rejected',
            self::Cancelled => 'Request cancelled by teacher',
            self::Invalidated => 'Request invalidated',
            self::Revoked => 'Card reported lost',
            self::Replaced => 'Card replaced',
        };
    }
}
