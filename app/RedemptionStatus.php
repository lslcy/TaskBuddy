<?php

namespace App;

enum RedemptionStatus: string
{
    case Reserved = 'reserved';
    case Authorized = 'authorized';
    case Dispensing = 'dispensing';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Failed = 'failed';
    case NeedsReview = 'needs_review';

    /** @return list<self> */
    public static function holding(): array
    {
        return [self::Reserved, self::Authorized, self::Dispensing, self::NeedsReview];
    }

    public function holdsReservation(): bool
    {
        return in_array($this, self::holding(), true);
    }

    public function canMoveTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Reserved => [self::Authorized, self::Cancelled, self::Expired],
            self::Authorized => [self::Dispensing, self::Failed, self::NeedsReview],
            self::Dispensing => [self::Completed, self::Failed, self::NeedsReview],
            self::NeedsReview => [self::Completed, self::Failed],
            default => [],
        }, true);
    }

    public function label(): string
    {
        return $this === self::NeedsReview ? 'Needs review' : ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Reserved, self::NeedsReview => 'orange',
            self::Authorized, self::Dispensing => 'blue',
            self::Completed => 'green',
            self::Failed => 'red',
            self::Expired, self::Cancelled => 'purple',
        };
    }
}
