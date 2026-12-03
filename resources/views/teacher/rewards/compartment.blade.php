<x-dashboard-layout :title="'Configure Compartment '.$compartment->code"
    description="Assign a reward, enter measured capacity, and set the compartment’s status.">
    @php
        $selection = old('reward_id', $compartment->reward_id);
        $selectedId = is_int($selection) || is_string($selection) ? (string) $selection : '';
        $capacity = old('capacity', $compartment->capacity);
        $enabled = old('is_enabled', $compartment->is_enabled ? '1' : '0');
    @endphp
    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <form action="{{ route('teacher.rewards.compartments.update', $compartment->code) }}" method="POST"
            class="space-y-4" x-data x-on:submit="if (!$refs.confirmation.open) { $event.preventDefault(); $refs.confirmation.showModal() }">
            @csrf
            @method('PUT')
            <x-form-section title="Compartment settings" icon="dispenser">
                <div class="space-y-4">
                    <div>
                        <label for="reward_id" class="mb-2 block text-sm font-semibold">Assigned reward</label>
                        <select id="reward_id" name="reward_id" class="inventory-select w-full"
                            @error('reward_id') aria-invalid="true" aria-describedby="assigned-reward-error" @enderror>
                            <option value="">Unassigned</option>
                            @foreach ($rewards as $reward)
                                <option value="{{ $reward->id }}" @selected($selectedId === (string) $reward->id)>{{ $reward->name }}{{ $reward->is_active ? '' : ' · Inactive' }}</option>
                            @endforeach
                        </select>
                        @error('reward_id')<p id="assigned-reward-error" role="alert" class="inventory-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="capacity" class="mb-2 block text-sm font-semibold">Physical capacity</label>
                            <div class="field-shell" @error('capacity') data-invalid @enderror>
                                <input id="capacity" name="capacity" type="number" min="1" max="{{ \App\Services\RewardInventory::MAX_QUANTITY }}"
                                    step="1" value="{{ is_int($capacity) || is_string($capacity) ? $capacity : '' }}"
                                    aria-describedby="capacity-hint @error('capacity') capacity-error @enderror" @error('capacity') aria-invalid="true" @enderror>
                            </div>
                            <p id="capacity-hint" class="mt-1.5 text-xs text-muted">Leave blank until the physical limit is measured.</p>
                            @error('capacity')<p id="capacity-error" role="alert" class="inventory-error">{{ $message }}</p>@enderror
                        </div>
                        <x-form-field name="low_stock_threshold" label="Low-stock threshold" type="number"
                            :value="$compartment->low_stock_threshold" min="0" :max="\App\Services\RewardInventory::MAX_QUANTITY" step="1" />
                    </div>
                    <div>
                        <label for="is_enabled" class="mb-2 block text-sm font-semibold">Compartment status</label>
                        <select id="is_enabled" name="is_enabled" class="inventory-select w-full" @error('is_enabled') aria-invalid="true" aria-describedby="compartment-status-error" @enderror>
                            <option value="0" @selected($enabled !== '1')>Disabled</option>
                            <option value="1" @selected($enabled === '1')>Enabled</option>
                        </select>
                        @error('is_enabled')<p id="compartment-status-error" role="alert" class="inventory-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </x-form-section>
            <x-inventory-confirmation id="confirm-configuration" label="Review Configuration" title="Save compartment configuration?"
                message="This change will be recorded in the inventory history." confirm-label="Save Configuration" />
        </form>
        <aside class="surface dashboard-panel">
            <span class="icon-tile tone-blue"><x-icon name="card" /></span>
            <h2 class="panel-title mt-3">Recorded inventory</h2>
            <p class="mt-2 text-2xl font-extrabold">{{ $compartment->stock_quantity }} <span class="text-sm font-semibold text-muted">units recorded</span></p>
            <p class="panel-caption">Reconcile recorded stock to zero before changing the assigned reward.</p>
        </aside>
    </div>
</x-dashboard-layout>
