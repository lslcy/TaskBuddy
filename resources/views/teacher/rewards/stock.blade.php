<x-dashboard-layout :title="'Record Stock · Compartment '.$compartment->code"
    description="Log a refill or correct recorded stock after counting the compartment.">
    @php
        $operation = old('type', $type->value) === 'adjustment' ? 'adjustment' : 'restock';
        $reason = old('reason');
    @endphp
    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        @if ($compartment->capacity !== null && $compartment->reward)
            <form action="{{ route('teacher.rewards.compartments.record', $compartment->code) }}" method="POST" class="space-y-4"
                x-data="{ operation: @js($operation) }" x-on:submit="if (!$refs.confirmation.open) { $event.preventDefault(); $refs.confirmation.showModal() }">
                @csrf
                <x-form-section title="Stock movement" icon="plus">
                    <div class="space-y-4">
                        <fieldset>
                            <legend class="mb-2 text-sm font-semibold">Movement type</legend>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label class="inventory-choice">
                                    <input name="type" type="radio" value="restock" x-model="operation" @checked($operation === 'restock') required>
                                    <span>Restock</span>
                                </label>
                                <label class="inventory-choice">
                                    <input name="type" type="radio" value="adjustment" x-model="operation" @checked($operation === 'adjustment') required>
                                    <span>Manual correction</span>
                                </label>
                            </div>
                            @error('type')<p role="alert" class="inventory-error">{{ $message }}</p>@enderror
                        </fieldset>
                        <x-form-field name="quantity_delta" label="Quantity change" type="number" step="1"
                            :max="\App\Services\RewardInventory::MAX_QUANTITY" hint="Use a positive number to add units and a negative number to remove them." />
                        <div>
                            <label for="reason" class="mb-2 block text-sm font-semibold">Reason</label>
                            <textarea id="reason" name="reason" maxlength="500" rows="3" class="inventory-textarea"
                                x-bind:required="operation === 'adjustment'" aria-describedby="stock-reason-hint @error('reason') stock-reason-error @enderror"
                                @error('reason') aria-invalid="true" @enderror>{{ is_string($reason) ? $reason : '' }}</textarea>
                            <p id="stock-reason-hint" class="mt-1 text-xs text-muted">Required for manual corrections.</p>
                            @error('reason')<p id="stock-reason-error" role="alert" class="inventory-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </x-form-section>
                <x-inventory-confirmation id="confirm-stock-change" label="Review Stock Change" title="Record this stock change?"
                    message="The quantity change and reason will be saved in the inventory history." confirm-label="Confirm Stock Change" />
            </form>
        @else
            <x-empty-state class="surface" title="Configure the compartment first" message="Assign a reward and enter capacity before recording stock." art="gift">
                <x-button :href="route('teacher.rewards.compartments.edit', $compartment->code)" kind="secondary">Configure compartment</x-button>
            </x-empty-state>
        @endif
        <aside class="surface dashboard-panel">
            <h2 class="panel-title">{{ $compartment->reward?->name ?? 'Unassigned' }}</h2>
            <div class="store-product-image mt-3"><x-reward-image :reward="$compartment->reward" /></div>
            <p class="mt-4 font-bold">{{ $compartment->stock_quantity }} recorded / {{ $compartment->capacity ?? 'Unset' }} capacity</p>
            @if ($compartment->capacity)
                <progress class="progress-track mt-2" max="{{ $compartment->capacity }}" value="{{ $compartment->stock_quantity }}" aria-label="Recorded stock level"></progress>
            @endif
        </aside>
    </div>
</x-dashboard-layout>
