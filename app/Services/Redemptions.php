<?php

namespace App\Services;

use App\Models\DispenserCompartment;
use App\Models\PointWallet;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\RfidCard;
use App\Models\User;
use App\RedemptionSource;
use App\RedemptionStatus as Status;
use App\RfidCardStatus;
use App\UserRole;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

final class Redemptions
{
    public function __construct(
        private RewardAvailability $availability,
        private RewardInventory $inventory,
        private PointLedger $ledger,
        private RfidLookup $cards,
        private RfidUid $uids,
    ) {}

    /** @param array{reward_id: int, points: int, deadline: int}|null $quote */
    public function reserveWebsite(User $student, string $code, string $key, ?array $quote = null): Redemption
    {
        return $this->reserve($student, $code, $key, RedemptionSource::Website, null, $quote);
    }

    /** For a trusted device integration after separate, authenticated authorization. */
    public function reservePhysical(string $uid, string $code, string $key): Redemption
    {
        $card = $this->cards->resolve($uid);
        if ($card === null) {
            throw ValidationException::withMessages(['card' => 'An active RFID card is required.']);
        }

        return $this->reserve($card->student, $code, $key, RedemptionSource::Physical, $card->id, null);
    }

    public function findWebsiteReservation(string $uid): ?Redemption
    {
        $card = $this->cards->resolve($uid);
        if ($card === null) {
            return null;
        }

        $this->expireDue($card->student_id);

        return Redemption::query()->where('rfid_card_id', $card->id)
            ->where('source', RedemptionSource::Website)->where('status', Status::Reserved)
            ->where('expires_at', '>', now('UTC'))->first();
    }

    /** @param array{reward_id: int, points: int, deadline: int}|null $quote */
    private function reserve(User $student, string $code, string $key, RedemptionSource $source, ?int $cardId, ?array $quote): Redemption
    {
        abort_unless($student->role === UserRole::Student, 403);
        $this->assertKey($key);
        $this->expireDue();

        return DB::transaction(function () use ($student, $code, $key, $source, $cardId, $quote): Redemption {
            $student = User::query()->where('role', UserRole::Student)->lockForUpdate()->findOrFail($student->id);
            abort_if($student->must_change_password, 403);

            $existing = $student->redemptions()->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                if ($existing->compartment_code_snapshot !== $code || $existing->source !== $source
                    || ($cardId !== null && $existing->rfid_card_id !== $cardId)) {
                    throw ValidationException::withMessages(['reservation' => 'This confirmation was already used for a different reservation.']);
                }

                return $existing;
            }

            if ($student->redemptions()->holding()->exists()) {
                throw ValidationException::withMessages(['reservation' => 'Resolve your existing reservation before creating another.']);
            }

            $card = $student->activeRfidCard()->lockForUpdate()->first();
            if ($card === null || ($cardId !== null && $card->id !== $cardId)) {
                throw ValidationException::withMessages(['card' => 'Confirm an active RFID card before reserving a reward.']);
            }

            $wallet = $student->pointWallet()->lockForUpdate()->firstOrFail();
            $compartment = $this->availability->requireAvailable($code, lock: true);
            $reward = $compartment->reward;
            if ($quote !== null && ($quote['reward_id'] !== $reward->id || $quote['points'] !== $reward->points_cost
                || $quote['deadline'] <= now('UTC')->timestamp)) {
                throw ValidationException::withMessages(['reward' => 'The reward or price changed, or the confirmation expired. Review the current offer.']);
            }
            if ($wallet->availableBalance() < $reward->points_cost) {
                throw ValidationException::withMessages(['points' => 'You do not have enough available points.']);
            }

            $now = now('UTC')->toImmutable();
            $redemption = $student->redemptions()->create([
                'reference' => (string) Str::uuid(),
                'idempotency_key' => $key,
                'wallet_id' => $wallet->id,
                'rfid_card_id' => $card->id,
                'reward_id' => $reward->id,
                'compartment_id' => $compartment->id,
                'source' => $source,
                'status' => Status::Reserved,
                'points_cost' => $reward->points_cost,
                'reward_name_snapshot' => $reward->name,
                'compartment_code_snapshot' => $compartment->code,
                'reserved_at' => $now,
                'expires_at' => $now->addSeconds(max(1, config('redemption.reservation_seconds'))),
            ]);

            $wallet->reserved_points += $redemption->points_cost;
            $wallet->saveOrFail();
            $compartment->reserved_quantity++;
            $compartment->saveOrFail();
            $this->audit($redemption, null, 'reserved', $source === RedemptionSource::Website ? $student : null);

            return $redemption;
        }, 3);
    }

    public function cancel(User $student, string $reference): Redemption
    {
        return $this->locked($reference, function (Redemption $redemption, PointWallet $wallet, DispenserCompartment $compartment) use ($student): Redemption {
            abort_unless($redemption->student_id === $student->id && $student->role === UserRole::Student, 404);

            if ($redemption->status === Status::Cancelled || $this->expireLocked($redemption, $wallet, $compartment)) {
                return $redemption;
            }

            return $this->transition($redemption, $wallet, $compartment, Status::Cancelled, 'student_cancelled', $student);
        });
    }

    /** A repeated claim returns the same state and claim key, never a new authorization. */
    public function claim(string $reference, string $uid, string $key): Redemption
    {
        $this->assertKey($key);
        $canonical = $this->uids->normalize($uid);

        try {
            return $this->locked($reference, function (Redemption $redemption, PointWallet $wallet, DispenserCompartment $compartment, RfidCard $card, Reward $reward) use ($canonical, $key): Redemption {
                if ($canonical === null || $card->uid !== $canonical) {
                    throw ValidationException::withMessages(['card' => 'This card cannot claim the reservation.']);
                }
                $this->expireLocked($redemption, $wallet, $compartment);
                if ($redemption->claim_key === $key || $redemption->status === Status::Expired) {
                    return $redemption;
                }
                if ($card->status !== RfidCardStatus::Active || ! $reward->is_active || ! $compartment->is_enabled
                    || $compartment->reward_id !== $reward->id) {
                    throw ValidationException::withMessages(['reservation' => 'This reservation is no longer eligible for collection.']);
                }
                if ($redemption->status !== Status::Reserved || Redemption::query()->where('machine_slot', 1)->exists()) {
                    throw ValidationException::withMessages(['reservation' => 'The dispenser already has a claim or the reservation has changed.']);
                }

                $redemption->claim_key = $key;
                $redemption->claim_expires_at = now('UTC')->addSeconds(max(1, config('redemption.claim_timeout_seconds')));

                return $this->transition($redemption, $wallet, $compartment, Status::Authorized, 'claimed');
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['reservation' => 'The dispenser already has a claim or this claim key was used.']);
        }
    }

    /** True only for the request that first records actuation start. Never actuate on a replay. */
    public function startDispensing(string $reference, string $key): bool
    {
        return $this->locked($reference, function (Redemption $redemption, PointWallet $wallet, DispenserCompartment $compartment) use ($key): bool {
            $this->assertClaim($redemption, $key);
            if ($this->expireLocked($redemption, $wallet, $compartment) || $redemption->status !== Status::Authorized) {
                return false;
            }

            $redemption->claim_expires_at = now('UTC')->addSeconds(max(1, config('redemption.claim_timeout_seconds')));
            $this->transition($redemption, $wallet, $compartment, Status::Dispensing, 'actuation_started');

            return true;
        });
    }

    public function confirmDelivery(string $reference, string $key): Redemption
    {
        return $this->deviceOutcome($reference, $key, Status::Completed, 'delivery_confirmed', null);
    }

    public function confirmNonDelivery(string $reference, string $key, string $reason): Redemption
    {
        return $this->deviceOutcome($reference, $key, Status::Failed, 'non_delivery_confirmed', $this->reason($reason));
    }

    public function markUncertain(string $reference, string $key, string $reason): Redemption
    {
        return $this->deviceOutcome($reference, $key, Status::NeedsReview, 'outcome_uncertain', $this->reason($reason));
    }

    private function deviceOutcome(string $reference, string $key, Status $outcome, string $event, ?string $reason): Redemption
    {
        return $this->locked($reference, function (Redemption $redemption, PointWallet $wallet, DispenserCompartment $compartment) use ($key, $outcome, $event, $reason): Redemption {
            $this->assertClaim($redemption, $key);
            $this->expireLocked($redemption, $wallet, $compartment);
            if ($redemption->status === $outcome || $redemption->status === Status::NeedsReview) {
                return $redemption;
            }

            return $this->transition($redemption, $wallet, $compartment, $outcome, $event, reason: $reason);
        });
    }

    public function reconcile(User $manager, string $reference, bool $delivered, string $reason): Redemption
    {
        Gate::forUser($manager)->authorize('manage-inventory');
        $reason = $this->reason($reason);

        return $this->locked($reference, function (Redemption $redemption, PointWallet $wallet, DispenserCompartment $compartment) use ($manager, $delivered, $reason): Redemption {
            if ($redemption->status !== Status::NeedsReview) {
                throw ValidationException::withMessages(['reservation' => 'Only uncertain transactions can be reconciled.']);
            }

            return $this->transition($redemption, $wallet, $compartment, $delivered ? Status::Completed : Status::Failed,
                'manually_reconciled', $manager, $reason);
        });
    }

    public function expireDue(?int $studentId = null): int
    {
        $now = now('UTC');
        $changed = 0;
        Redemption::query()->when($studentId !== null, fn (Builder $query) => $query->where('student_id', $studentId))
            ->where(function (Builder $query) use ($now): void {
                $query->where(fn (Builder $reserved) => $reserved->where('status', Status::Reserved)->where('expires_at', '<=', $now))
                    ->orWhere(fn (Builder $claimed) => $claimed->whereIn('status', [Status::Authorized, Status::Dispensing])
                        ->where('claim_expires_at', '<=', $now));
            })->select(['id', 'reference'])->eachById(function (Redemption $record) use (&$changed): void {
                $expired = $this->locked($record->reference,
                    fn (Redemption $redemption, PointWallet $wallet, DispenserCompartment $compartment): bool => $this->expireLocked($redemption, $wallet, $compartment));
                if ($expired) {
                    $changed++;
                }
            });

        return $changed;
    }

    /** Called while the RFID service holds the student and card locks. */
    public function invalidateCard(RfidCard $card, User $actor): void
    {
        $record = Redemption::query()->where('rfid_card_id', $card->id)->holding()->first();
        if ($record === null) {
            return;
        }

        $this->locked($record->reference, function (Redemption $redemption, PointWallet $wallet, DispenserCompartment $compartment) use ($actor): void {
            if ($this->expireLocked($redemption, $wallet, $compartment)) {
                return;
            }
            if ($redemption->status === Status::Reserved) {
                $this->transition($redemption, $wallet, $compartment, Status::Cancelled, 'card_invalidated', $actor, 'The registered RFID card was revoked.');
            } elseif (in_array($redemption->status, [Status::Authorized, Status::Dispensing], true)) {
                $this->transition($redemption, $wallet, $compartment, Status::NeedsReview, 'card_invalidated', $actor, 'The RFID card was revoked after the machine claimed the transaction.');
            }
        });
    }

    private function expireLocked(Redemption $redemption, PointWallet $wallet, DispenserCompartment $compartment): bool
    {
        $now = now('UTC');
        if ($redemption->status === Status::Reserved && $redemption->expires_at <= $now) {
            $this->transition($redemption, $wallet, $compartment, Status::Expired, 'reservation_expired');

            return true;
        }
        if (in_array($redemption->status, [Status::Authorized, Status::Dispensing], true)
            && $redemption->claim_expires_at !== null && $redemption->claim_expires_at <= $now) {
            $this->transition($redemption, $wallet, $compartment, Status::NeedsReview, 'claim_timed_out', reason: 'Collection timed out after the machine claimed the transaction.');

            return true;
        }

        return false;
    }

    private function transition(
        Redemption $redemption,
        PointWallet $wallet,
        DispenserCompartment $compartment,
        Status $next,
        string $event,
        ?User $actor = null,
        ?string $reason = null,
    ): Redemption {
        $previous = $redemption->status;
        if (! $previous->canMoveTo($next)) {
            throw ValidationException::withMessages(['reservation' => 'This action is unavailable for the current transaction status.']);
        }
        if ($next === Status::Completed) {
            $this->ledger->debitRedemption($wallet, $redemption);
            $this->inventory->dispenseReserved($compartment, $redemption, $actor);
        } elseif (! $next->holdsReservation()) {
            if ($wallet->reserved_points < $redemption->points_cost || $compartment->reserved_quantity < 1) {
                throw new LogicException('The redemption holds are missing.');
            }
            $wallet->reserved_points -= $redemption->points_cost;
            $wallet->saveOrFail();
            $compartment->reserved_quantity--;
            $compartment->saveOrFail();
        }

        $redemption->status = $next;
        $field = match ($next) {
            Status::Authorized => 'authorized_at',
            Status::Dispensing => 'dispensing_started_at',
            Status::Completed => 'completed_at',
            Status::Cancelled => 'cancelled_at',
            Status::Expired => 'expired_at',
            Status::Failed => 'failed_at',
            default => null,
        };
        if ($field !== null) {
            $redemption->{$field} = now('UTC');
        }
        $redemption->failure_reason = $reason;
        $redemption->saveOrFail();
        $this->audit($redemption, $previous, $event, $actor, $reason);

        return $redemption;
    }

    private function audit(Redemption $redemption, ?Status $previous, string $type, ?User $actor, ?string $reason = null): void
    {
        $redemption->events()->create([
            'actor_id' => $actor?->id,
            'type' => $type,
            'previous_status' => $previous,
            'new_status' => $redemption->status,
            'metadata' => $reason === null ? null : ['reason' => $reason],
        ]);
    }

    private function locked(string $reference, Closure $callback): mixed
    {
        $record = Redemption::query()->where('reference', $reference)->firstOrFail();

        return DB::transaction(function () use ($record, $callback): mixed {
            User::query()->lockForUpdate()->findOrFail($record->student_id);
            $card = RfidCard::query()->lockForUpdate()->findOrFail($record->rfid_card_id);
            $wallet = PointWallet::query()->lockForUpdate()->findOrFail($record->wallet_id);
            $compartment = DispenserCompartment::query()->lockForUpdate()->findOrFail($record->compartment_id);
            $reward = Reward::query()->lockForUpdate()->findOrFail($record->reward_id);
            $redemption = Redemption::query()->lockForUpdate()->findOrFail($record->id);

            return $callback($redemption, $wallet, $compartment, $card, $reward);
        }, 3);
    }

    private function assertKey(string $key): void
    {
        if (! Str::isUuid($key)) {
            throw ValidationException::withMessages(['reservation' => 'Use a valid reservation or claim key.']);
        }
    }

    private function assertClaim(Redemption $redemption, string $key): void
    {
        if ($redemption->claim_key === null || ! hash_equals($redemption->claim_key, $key)) {
            throw ValidationException::withMessages(['reservation' => 'The claim does not match this transaction.']);
        }
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Provide a reason of up to 500 characters.']);
        }

        return $reason;
    }
}
