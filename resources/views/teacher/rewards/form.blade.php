<x-dashboard-layout :title="$reward ? 'Edit Reward' : 'Create Reward'"
    description="Set the reward’s price and presentation. Assign it to a compartment from the inventory dashboard.">
    @php
        $description = old('description', $reward?->description);
        $active = old('is_active', $reward?->is_active ? '1' : '0');
    @endphp

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]">
        <form class="space-y-4" method="POST" enctype="multipart/form-data"
            action="{{ $reward ? route('teacher.rewards.update', $reward) : route('teacher.rewards.store') }}">
            @csrf
            @if ($reward)@method('PUT')@endif
            <x-form-section title="Reward details" icon="gift">
                <div class="space-y-4">
                    <x-form-field name="name" label="Reward name" :value="$reward?->name" maxlength="120" />
                    <div>
                        <label for="description" class="mb-2 block text-sm font-semibold">Description</label>
                        <textarea id="description" name="description" rows="4" maxlength="2000" required class="inventory-textarea"
                            @error('description') aria-invalid="true" aria-describedby="reward-description-error" @enderror>{{ is_string($description) ? $description : '' }}</textarea>
                        @error('description')<p id="reward-description-error" role="alert" class="inventory-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-form-field name="points_cost" label="Point price" type="number" :value="$reward?->points_cost"
                            min="1" :max="\App\Services\RewardInventory::MAX_QUANTITY" step="1" />
                        <div>
                            <label for="is_active" class="mb-2 block text-sm font-semibold">Reward status</label>
                            <select id="is_active" name="is_active" class="inventory-select w-full" @error('is_active') aria-invalid="true" aria-describedby="reward-active-error" @enderror>
                                <option value="0" @selected($active !== '1')>Inactive</option>
                                <option value="1" @selected($active === '1')>Active</option>
                            </select>
                            @error('is_active')<p id="reward-active-error" role="alert" class="inventory-error">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="drop-zone">
                        <label for="reward-image" class="block text-sm font-bold">{{ $reward?->image_path ? 'Replace reward image' : 'Reward image (optional)' }}</label>
                        <p id="reward-image-hint" class="mt-1 text-xs text-muted">JPEG, PNG, or WebP. Up to 5 MB and 4096 × 4096 pixels.</p>
                        <input id="reward-image" name="image" type="file" accept=".jpg,.jpeg,.png,.webp"
                            aria-describedby="reward-image-hint @error('image') reward-image-error @enderror"
                            @error('image') aria-invalid="true" @enderror
                            class="mt-3 w-full min-w-0 rounded-lg bg-white p-1.5 text-sm file:me-2 file:cursor-pointer file:rounded-md file:bg-orange-soft file:px-2.5 file:py-2 file:font-bold">
                        @error('image')<p id="reward-image-error" role="alert" class="inventory-error">{{ $message }}</p>@enderror
                    </div>
                </div>
            </x-form-section>
            <div class="flex flex-wrap gap-2">
                <x-button type="submit" icon="approval">{{ $reward ? 'Save Reward' : 'Create Reward' }}</x-button>
                <x-button :href="route('teacher.rewards.index')" kind="secondary">Cancel</x-button>
            </div>
        </form>
        <aside class="surface dashboard-panel">
            <h2 class="panel-title">{{ $reward?->image_path ? 'Current image' : 'Default reward artwork' }}</h2>
            <div class="store-product-image mt-3"><x-reward-image :reward="$reward" /></div>
        </aside>
    </div>
</x-dashboard-layout>
