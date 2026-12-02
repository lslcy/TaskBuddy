<x-dashboard-layout title="My Points">
    <section aria-labelledby="available-points" class="dashboard-hero mt-6 rounded-3xl border border-warm-line p-5 sm:p-7">
        <div class="flex items-center gap-4">
            <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-orange-soft"><x-icon name="star" class="size-7 fill-orange stroke-navy" /></span>
            <div class="min-w-0">
                <h2 id="available-points" class="text-sm font-semibold text-muted">Available points</h2>
                <p class="mt-0.5 text-3xl leading-tight font-extrabold wrap-anywhere">{{ $balance }}</p>
            </div>
        </div>
        <dl class="mt-5 grid grid-cols-2 gap-4 border-t border-warm-line pt-4 sm:grid-cols-3">
            <div class="min-w-0">
                <dt class="text-sm font-semibold text-muted">Total earned</dt>
                <dd class="mt-1 text-xl font-extrabold wrap-anywhere">{{ $earnedTotal }}</dd>
            </div>
            <div>
                <dt class="text-sm font-semibold text-muted">Total redeemed</dt>
                <dd class="mt-1 text-xl font-extrabold">0</dd>
            </div>
            <div>
                <dt class="text-sm font-semibold text-muted">Approved tasks with awards</dt>
                <dd class="mt-1 text-xl font-extrabold">{{ $awardedTasks }}</dd>
            </div>
        </dl>
    </section>

    <section aria-labelledby="point-history" class="mt-6">
        <h2 id="point-history" class="text-xl font-extrabold">Point history</h2>
        <div class="mt-3 space-y-3">
            @forelse ($transactions as $transaction)
                @php
                    $task = $transaction->assignment?->task;
                    $awarded = $transaction->created_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE);
                    $scoring = $transaction->scoring;
                    $submitted = $scoring ? \Illuminate\Support\Carbon::parse($scoring['submitted_at'])->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE) : null;
                @endphp
                <article class="rounded-2xl border border-warm-line bg-white p-5 sm:p-6">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h3 class="font-extrabold wrap-anywhere">{{ $task?->title ?? $transaction->description }}</h3>
                            @if ($task)
                                <p class="mt-0.5 text-sm text-muted wrap-anywhere">{{ $task->subject }}</p>
                            @endif
                        </div>
                        <span class="rounded-full bg-orange-soft px-3 py-1 text-sm font-bold">+{{ $transaction->amount }} points</span>
                    </div>
                    <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                        @if ($submitted)
                            <div>
                                <dt class="font-semibold text-muted">Submitted</dt>
                                <dd><time datetime="{{ $submitted->toIso8601String() }}">{{ $submitted->format('M j, Y g:i A') }}</time></dd>
                            </div>
                            <div>
                                <dt class="font-semibold text-muted">Completion duration</dt>
                                <dd>{{ \Carbon\CarbonInterval::seconds(intdiv(max(0, $scoring['elapsed_microseconds']), 1_000_000))->cascade()->forHumans(short: true) }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="font-semibold text-muted">Awarded</dt>
                            <dd><time datetime="{{ $awarded->toIso8601String() }}">{{ $awarded->format('M j, Y g:i A') }}</time></dd>
                        </div>
                    </dl>
                    <p class="mt-2 text-xs text-muted">Times shown in Asia/Manila.</p>
                    @if ($scoring)
                        <x-points-breakdown :scoring="$scoring" :amount="$transaction->amount" />
                    @endif
                </article>
            @empty
                <div class="rounded-2xl border border-warm-line bg-white p-6 text-center">
                    <h3 class="font-extrabold">{{ $transactions->total() ? 'No transactions on this page.' : 'No points earned yet.' }}</h3>
                    @if ($transactions->total())
                        <a href="{{ $transactions->url(1) }}" class="button-secondary mt-3">Back to first page</a>
                    @else
                        <p class="mt-1 text-sm text-muted">Points appear here after your teacher approves your work.</p>
                        <a href="{{ route('student.tasks.index') }}" class="button-secondary mt-3">View My Tasks</a>
                    @endif
                </div>
            @endforelse
            {{ $transactions->links() }}
        </div>
    </section>
</x-dashboard-layout>
