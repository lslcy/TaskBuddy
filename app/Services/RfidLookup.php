<?php

namespace App\Services;

use App\Models\RfidCard;
use App\Models\User;
use App\RfidCardStatus;
use App\UserRole;
use Illuminate\Database\Eloquent\Builder;

final class RfidLookup
{
    public function __construct(private RfidUid $uids) {}

    public function resolve(string $uid): ?RfidCard
    {
        return $this->eligibleCard($uid)?->load('student.pointWallet');
    }

    public function eligibleCard(string $uid): ?RfidCard
    {
        $canonical = $this->uids->normalize($uid);
        if ($canonical === null) {
            return null;
        }

        return RfidCard::query()
            ->where('uid', $canonical)
            ->where('status', RfidCardStatus::Active)
            ->whereHas('student', fn (Builder $student) => $student->where('role', UserRole::Student)->whereHas('pointWallet'))
            ->first();
    }

    /** Acquire the student and card locks in the existing RFID revocation order. */
    public function lockCollectionCard(int $cardId, int $studentId): ?RfidCard
    {
        $student = User::query()->where('role', UserRole::Student)->where('must_change_password', false)
            ->lockForUpdate()->find($studentId);
        if ($student === null) {
            return null;
        }

        $card = $student->rfidCards()->where('status', RfidCardStatus::Active)->lockForUpdate()->find($cardId);

        return $card && $student->pointWallet()->lockForUpdate()->first(['id']) ? $card : null;
    }
}
