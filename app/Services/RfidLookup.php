<?php

namespace App\Services;

use App\Models\RfidCard;
use App\RfidCardStatus;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;

final class RfidLookup
{
    public function __construct(private RfidUid $uids) {}

    public function resolve(string $uid): ?RfidCard
    {
        $canonical = $this->uids->normalize($uid);
        if ($canonical === null) {
            return null;
        }

        return RfidCard::query()
            ->where('uid', $canonical)
            ->where('status', RfidCardStatus::Active)
            ->whereHas('student', fn (Builder $student) => $student->where('role', UserRole::Student)->whereHas('pointWallet'))
            ->with('student.pointWallet')
            ->first();
    }
}
