<x-dashboard-layout title="My Redemptions">
    <x-slot:actions><x-button :href="route('student.rewards.index')" kind="secondary" icon="gift">Rewards Store</x-button></x-slot:actions>
    @if ($active)
        <div class="redemption-banner mb-4 flex flex-wrap items-center gap-3">
            <span class="icon-tile tone-orange"><x-icon name="history" /></span>
            <div class="min-w-0 flex-1">
                <h2 class="font-extrabold">Active redemption</h2>
                <p class="panel-caption wrap-anywhere">{{ $active->reward_name_snapshot }} · {{ $active->status->label() }}</p>
            </div>
            <x-button :href="route('student.redemptions.show', $active->reference)">View reservation</x-button>
        </div>
    @endif
    <section class="surface dashboard-panel">
        <h2 class="panel-title">Redemption history</h2>
        <p class="panel-caption">Times shown in Asia/Manila.</p>
        <x-redemption-list :records="$history" />
        <div class="mt-4">{{ $history->links() }}</div>
    </section>
</x-dashboard-layout>
