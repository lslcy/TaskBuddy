<x-dashboard-layout title="My Points">
    <div class="grid gap-4 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <x-wallet-card :balance="$balance" :posted="$wallet?->balance ?? 0" :reserved="$wallet?->reserved_points ?? 0" />
        <section class="surface dashboard-panel" aria-label="Point totals">
            <h2 class="panel-title">Points summary</h2>
            <dl class="mt-3 divide-y divide-warm-line text-sm">
                @foreach (['Total earned' => $earnedTotal, 'Total spent' => $redeemedTotal, 'Approved tasks with awards' => $awardedTasks] as $label => $value)
                    <div class="flex items-baseline justify-between gap-3 py-2.5">
                        <dt class="font-semibold text-muted">{{ $label }}</dt>
                        <dd class="min-w-0 text-right font-heading text-xl font-extrabold wrap-anywhere">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </div>

    <div class="mt-5 grid items-start gap-4 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <section class="surface dashboard-panel" aria-labelledby="point-history">
            <h2 id="point-history" class="panel-title">Point history</h2>
            <form method="GET" action="{{ route('student.points.index') }}" class="mt-3 flex flex-wrap items-center gap-2">
                <div class="field-shell min-w-0 flex-1 basis-36">
                    <x-icon name="search" class="size-4 text-muted" />
                    <label for="point-search" class="sr-only">Search point history</label>
                    <input id="point-search" type="search" name="search" maxlength="255" value="{{ $search }}" placeholder="Search tasks or rewards">
                </div>
                <x-button kind="secondary">Search</x-button>
                @if ($search !== '')<x-button :href="route('student.points.index')" kind="secondary">Clear</x-button>@endif
            </form>
            <div class="mt-4 space-y-3">
                @forelse ($transactions as $transaction)
                    @php
                        $task = $transaction->assignment?->task;
                        $redemption = $transaction->redemption;
                        $awarded = $transaction->created_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE);
                        $scoring = $transaction->scoring;
                        $submitted = $scoring ? \Illuminate\Support\Carbon::parse($scoring['submitted_at'])->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE) : null;
                    @endphp
                    <article class="rounded-xl border border-warm-line bg-[#fffcf8] p-4">
                        <div class="flex flex-wrap items-start gap-3">
                            <span class="icon-tile tone-gold"><x-icon name="star" /></span>
                            <div class="min-w-0 grow">
                                <h3 class="font-extrabold wrap-anywhere">{{ $task?->title ?? $redemption?->reward_name_snapshot ?? $transaction->description }}</h3>
                                @if ($redemption)<a href="{{ route('student.redemptions.show', $redemption->reference) }}" class="text-xs font-bold underline">Redemption details</a>@endif
                                @if ($task)<p class="mt-0.5 text-sm text-muted wrap-anywhere">{{ $task->subject }}</p>@endif
                            </div>
                            <span class="inventory-pill tone-{{ $redemption ? 'purple' : 'gold' }}">{{ $redemption ? '−' : '+' }}{{ $transaction->amount }} points</span>
                        </div>
                        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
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
                                    <dt class="font-semibold text-muted">{{ $redemption ? 'Redeemed' : 'Awarded' }}</dt>
                                <dd><time datetime="{{ $awarded->toIso8601String() }}">{{ $awarded->format('M j, Y g:i A') }}</time></dd>
                            </div>
                        </dl>
                        <p class="mt-2 text-xs text-muted">Times shown in Asia/Manila.</p>
                        @if ($scoring)<x-points-breakdown :scoring="$scoring" :amount="$transaction->amount" />@endif
                    </article>
                @empty
                    @if ($transactions->total())
                        <x-empty-state title="No transactions on this page." art="coins">
                            <x-button :href="$transactions->url(1)" kind="secondary">Back to first page</x-button>
                        </x-empty-state>
                    @elseif ($search !== '')
                        <x-empty-state title="No matching transactions." message="Try a different task, subject, or reward." art="coins" />
                    @else
                        <x-empty-state title="No points earned yet." message="Points appear here after your teacher approves your work." art="robot">
                            <x-button :href="route('student.tasks.index')" kind="secondary">View My Tasks</x-button>
                        </x-empty-state>
                    @endif
                @endforelse
                {{ $transactions->links() }}
            </div>
        </section>

        <x-activity-chart title="Recent earning activity" description="Your latest academic awards, from oldest to newest."
            :series="$activity" unit="points" empty="No awards to chart yet." :show-zeros="true" />
    </div>
</x-dashboard-layout>
