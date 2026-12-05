<x-dashboard-layout title="Transaction Details">
    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <div class="min-w-0"><x-redemption-details :redemption="$redemption" :teacher="true" /></div>
        @if ($redemption->status === \App\RedemptionStatus::NeedsReview)
            @can('manage-inventory')
                <form action="{{ route('teacher.redemptions.reconcile', $redemption->reference) }}" method="POST" class="min-w-0"
                    x-data x-on:submit="if (!$refs.confirmation.open) { $event.preventDefault(); $refs.confirmation.showModal() }">
                    @csrf
                    <x-form-section title="Reconcile physical outcome" icon="approval" description="Verify whether the student received the reward before resolving this transaction.">
                        <div class="space-y-4">
                            @if ($errors->any())<p role="alert" class="inventory-error">{{ $errors->first() }}</p>@endif
                            <div>
                                <label for="outcome" class="mb-1.5 block text-sm font-bold">Verified outcome</label>
                                <select id="outcome" name="outcome" class="inventory-select w-full" required>
                                    <option value="">Choose the verified outcome</option>
                                    <option value="delivered" @selected(old('outcome') === 'delivered')>Delivered</option>
                                    <option value="not_delivered" @selected(old('outcome') === 'not_delivered')>Not delivered</option>
                                </select>
                            </div>
                            <div>
                                <label for="reason" class="mb-1.5 block text-sm font-bold">Verification reason</label>
                                <textarea id="reason" name="reason" class="inventory-textarea" maxlength="500" rows="3" required>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                            </div>
                            <label class="flex items-start gap-2.5 text-sm font-semibold">
                                <input type="checkbox" name="confirmed" value="1" class="mt-1 accent-orange" required>
                                I verified the actual physical outcome.
                            </label>
                            <x-button type="button" x-ref="review" x-on:click="if ($el.form.reportValidity()) $refs.confirmation.showModal()" aria-haspopup="dialog">Review Outcome</x-button>
                        </div>
                    </x-form-section>
                    <dialog x-ref="confirmation" x-on:close="$refs.review.focus()" class="rfid-dialog" aria-labelledby="outcome-title">
                        <h2 id="outcome-title" class="panel-title">Record this outcome?</h2>
                        <p class="panel-caption">A confirmed delivery posts the reserved points and stock deductions. Confirmed non-delivery releases both holds.</p>
                        <div class="mt-4 flex flex-wrap justify-end gap-2">
                            <x-button type="button" kind="secondary" x-on:click="$refs.confirmation.close()" autofocus>Go back</x-button>
                            <x-button type="submit">Record Verified Outcome</x-button>
                        </div>
                    </dialog>
                </form>
            @else
                <p class="surface dashboard-panel text-sm text-muted">An inventory manager must verify the outcome and resolve the holds.</p>
            @endcan
        @endif
    </div>
</x-dashboard-layout>
