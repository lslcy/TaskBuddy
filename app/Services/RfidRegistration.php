<?php

namespace App\Services;

use App\Models\RfidCard;
use App\Models\User;
use App\RfidCardEventType;
use App\RfidCardStatus;
use App\UserRole;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RfidRegistration
{
    public function __construct(private RfidUid $uids, private Redemptions $redemptions) {}

    public function requestCard(User $teacher, int $studentId, string $uid, ?string $label): RfidCard
    {
        abort_unless($teacher->role === UserRole::Teacher, 403);

        $canonical = $this->uids->normalize($uid);
        if ($canonical === null) {
            throw ValidationException::withMessages(['uid' => 'Enter a valid 4-, 7-, or 10-byte hexadecimal UID.']);
        }

        try {
            return DB::transaction(function () use ($teacher, $studentId, $canonical, $label): RfidCard {
                $student = $this->lockStudent($studentId);
                abort_unless($this->hasRosterMembership($teacher->id, $student->id), 404);

                $card = $student->rfidCards()->create([
                    'uid' => $canonical,
                    'label' => $label,
                    'registered_by' => $teacher->id,
                    'registered_at' => now('UTC'),
                ]);
                $this->record($card, $teacher, RfidCardEventType::Requested);

                return $card;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['uid' => 'This RFID UID is unavailable. Use a different card.']);
        }
    }

    public function cancel(User $teacher, int|string $cardId): void
    {
        abort_unless($teacher->role === UserRole::Teacher, 403);
        $studentId = RfidCard::query()->where('registered_by', $teacher->id)->findOrFail($cardId)->student_id;

        DB::transaction(function () use ($teacher, $studentId, $cardId): void {
            $student = $this->lockStudent($studentId);
            abort_unless($this->hasRosterMembership($teacher->id, $student->id), 404);

            $card = $student->rfidCards()->where('registered_by', $teacher->id)->lockForUpdate()->findOrFail($cardId);
            $this->requireStatus($card, RfidCardStatus::Pending);
            $this->closeRequest($card, $teacher, RfidCardEventType::Cancelled);
        }, 3);
    }

    public function confirm(User $actor, int|string $cardId): bool
    {
        return DB::transaction(function () use ($actor, $cardId): bool {
            $student = $this->lockStudent($actor->id);
            $card = $student->rfidCards()->lockForUpdate()->findOrFail($cardId);
            $this->requireStatus($card, RfidCardStatus::Pending);

            if (! $this->hasRosterMembership($card->registered_by, $student->id)) {
                $this->closeRequest($card, $actor, RfidCardEventType::Invalidated, ['reason' => 'roster_removed']);

                return false;
            }

            $previous = $student->activeRfidCard()->lockForUpdate()->first();
            if ($previous !== null) {
                $this->revoke($previous, $actor, RfidCardEventType::Replaced, 'replaced', [
                    'replacement_card_id' => $card->id,
                ]);
            }

            $card->status = RfidCardStatus::Active;
            $card->confirmed_at = now('UTC');
            $card->saveOrFail();
            $this->record($card, $actor, RfidCardEventType::Activated, $previous ? ['previous_card_id' => $previous->id] : null);

            $otherRequests = $student->rfidCards()->where('status', RfidCardStatus::Pending)->lockForUpdate()->get();
            foreach ($otherRequests as $request) {
                $this->closeRequest($request, $actor, RfidCardEventType::Invalidated, ['reason' => 'another_card_confirmed']);
            }

            return true;
        }, 3);
    }

    public function reject(User $actor, int|string $cardId): void
    {
        DB::transaction(function () use ($actor, $cardId): void {
            $card = $this->lockStudent($actor->id)->rfidCards()->lockForUpdate()->findOrFail($cardId);
            $this->requireStatus($card, RfidCardStatus::Pending);
            $this->closeRequest($card, $actor, RfidCardEventType::Rejected);
        }, 3);
    }

    public function reportLost(User $actor, int|string $cardId): void
    {
        DB::transaction(function () use ($actor, $cardId): void {
            $card = $this->lockStudent($actor->id)->rfidCards()->lockForUpdate()->findOrFail($cardId);
            $this->requireStatus($card, RfidCardStatus::Active);
            $this->revoke($card, $actor, RfidCardEventType::Revoked, 'lost');
        }, 3);
    }

    /** Call within the roster removal transaction while holding the student row lock. */
    public function invalidateRosterRequests(User $teacher, User $student): void
    {
        $requests = $student->rfidCards()->where('registered_by', $teacher->id)
            ->where('status', RfidCardStatus::Pending)->lockForUpdate()->get();

        foreach ($requests as $request) {
            $this->closeRequest($request, $teacher, RfidCardEventType::Invalidated, ['reason' => 'roster_removed']);
        }
    }

    private function lockStudent(int $id): User
    {
        return User::query()->where('role', UserRole::Student)->lockForUpdate()->findOrFail($id);
    }

    private function hasRosterMembership(int $teacherId, int $studentId): bool
    {
        return DB::table('teacher_student')->where('teacher_id', $teacherId)
            ->where('student_id', $studentId)->lockForUpdate()->first() !== null;
    }

    private function requireStatus(RfidCard $card, RfidCardStatus $expected): void
    {
        if ($card->status !== $expected) {
            throw ValidationException::withMessages(['card' => 'This card has already changed. Refresh the page to see its current status.']);
        }
    }

    /** @param array<string, int|string>|null $metadata */
    private function closeRequest(RfidCard $card, User $actor, RfidCardEventType $type, ?array $metadata = null): void
    {
        $card->status = RfidCardStatus::Rejected;
        $card->saveOrFail();
        $this->record($card, $actor, $type, $metadata);
    }

    /** @param array<string, int|string>|null $metadata */
    private function revoke(RfidCard $card, User $actor, RfidCardEventType $type, string $reason, ?array $metadata = null): void
    {
        $card->status = RfidCardStatus::Revoked;
        $card->revoked_at = now('UTC');
        $card->revocation_reason = $reason;
        $card->saveOrFail();
        $this->redemptions->invalidateCard($card, $actor);
        $this->record($card, $actor, $type, $metadata);
    }

    /** @param array<string, int|string>|null $metadata */
    private function record(RfidCard $card, User $actor, RfidCardEventType $type, ?array $metadata = null): void
    {
        $card->events()->create([
            'actor_id' => $actor->id,
            'type' => $type,
            'metadata' => $metadata,
        ]);
    }
}
