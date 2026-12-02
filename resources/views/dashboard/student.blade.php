<x-dashboard-layout title="Student dashboard">
    <x-dashboard-overview :sections="[
        ['Rewards', 'gift', 'Browse and redeem rewards when the store opens.'],
    ]">
        This is your space for keeping track of tasks, points, and rewards.

        <x-slot:summary>
            <section aria-label="Task summary" class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-warm-line bg-white p-5">
                <div class="flex items-center gap-3">
                    <span class="grid size-10 place-items-center rounded-xl bg-orange-soft"><x-icon name="tasks" /></span>
                    <div>
                        <p class="text-sm font-semibold text-muted">Assigned tasks</p>
                        <p class="text-xl font-extrabold">{{ $taskCount }}</p>
                    </div>
                </div>
                <a href="{{ route('student.tasks.index') }}" class="button-primary">View My Tasks</a>
            </section>
            <section aria-labelledby="dashboard-points" class="mt-5 rounded-2xl border border-warm-line bg-white p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-orange-soft"><x-icon name="star" /></span>
                        <div class="min-w-0">
                            <h2 id="dashboard-points" class="text-sm font-semibold text-muted">Available points</h2>
                            <p class="text-xl font-extrabold wrap-anywhere">{{ $pointBalance }}</p>
                        </div>
                    </div>
                    <a href="{{ route('student.points.index') }}" class="button-primary">View My Points</a>
                </div>
                <h3 class="mt-5 font-bold">Recent points earned</h3>
                <ul class="mt-2 divide-y divide-warm-line">
                    @forelse ($recentPoints as $transaction)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2.5 text-sm">
                            <span class="min-w-0 font-semibold wrap-anywhere">{{ $transaction->assignment?->task?->title ?? $transaction->description }}</span>
                            <span class="font-bold">+{{ $transaction->amount }} points</span>
                        </li>
                    @empty
                        <li class="py-2.5 text-sm text-muted">No points earned yet.</li>
                    @endforelse
                </ul>
            </section>
            <section aria-labelledby="submission-summary" class="mt-5 rounded-2xl border border-warm-line bg-white p-5">
                <h2 id="submission-summary" class="text-xl font-extrabold">Your submissions</h2>
                <dl class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                    @foreach (['awaiting' => 'Awaiting submission', 'pending' => 'Pending review', 'approved' => 'Approved tasks', 'revision_required' => 'Revision required'] as $key => $label)
                        <div class="rounded-xl bg-cream p-3">
                            <dt class="text-sm font-semibold text-muted">{{ $label }}</dt>
                            <dd class="mt-1 text-xl font-extrabold">{{ $counts[$key] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        </x-slot:summary>
    </x-dashboard-overview>
</x-dashboard-layout>
