<x-dashboard-layout title="Inventory History" description="Review recorded stock and compartment changes. Times are shown in Asia/Manila.">
    <section class="surface dashboard-panel">
        <form method="GET" action="{{ route('teacher.rewards.history') }}" class="mb-4 flex flex-wrap items-end gap-2 border-b border-warm-line pb-4">
            <div class="min-w-0">
                <label for="history-compartment" class="mb-1.5 block text-sm font-semibold">Compartment</label>
                <select id="history-compartment" name="compartment" class="inventory-select">
                    <option value="">All compartments</option>
                    @foreach (\App\Models\DispenserCompartment::CODES as $option)
                        <option value="{{ $option }}" @selected($code === $option)>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <div class="min-w-0">
                <label for="history-type" class="mb-1.5 block text-sm font-semibold">Movement type</label>
                <select id="history-type" name="type" class="inventory-select">
                    <option value="">All movements</option>
                    @foreach (\App\InventoryMovementType::cases() as $option)
                        <option value="{{ $option->value }}" @selected($type === $option)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <x-button type="submit" kind="secondary">Apply Filters</x-button>
            @if ($code || $type)<a class="inventory-action" href="{{ route('teacher.rewards.history') }}">Clear</a>@endif
        </form>
        <x-inventory-activity :movements="$movements" :detail="true" />
        <div class="mt-4">{{ $movements->links() }}</div>
    </section>
</x-dashboard-layout>
