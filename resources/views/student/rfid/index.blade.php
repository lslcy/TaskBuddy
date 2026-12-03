<x-dashboard-layout title="My RFID Card" description="Review card requests, check your active card, and report a lost card.">
    @error('card')
        <p role="alert" class="mb-4 rounded-xl border border-red-200 bg-red-50 p-3.5 text-sm font-semibold text-red-800">{{ $message }}</p>
    @enderror

    <div class="grid gap-4 xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <section class="rfid-hero" aria-labelledby="active-card">
            <div class="rfid-hero-copy">
                <x-rfid-status :status="$active?->status" />
                <h2 id="active-card" class="mt-3 text-2xl font-extrabold wrap-anywhere sm:text-3xl">{{ $active?->displayName() ?? 'Your RFID card' }}</h2>
                @if ($active)
                    <code class="rfid-uid mt-1">{{ $active->uid }}</code>
                    <p class="panel-caption">Automatic reader scanning is coming in a later phase.</p>
                    @if ($passwordConfirmed)
                        <div class="mt-3">
                            <x-rfid-confirmation :id="'lost-card-'.$active->id" :action="route('student.rfid.revoke', $active)"
                                label="Report lost card" title="Revoke this lost card?"
                                message="The card will stop working. Your points stay in your student account."
                                confirm-label="Revoke lost card" kind="danger" />
                        </div>
                    @endif
                @else
                    <p class="panel-caption">Ask a teacher on your roster to request a card, then confirm it here.</p>
                @endif
            </div>
            <img src="{{ asset('images/taskbuddy-rfid.svg') }}" alt="" width="320" height="226" class="rfid-hero-art">
        </section>
        <x-wallet-card :balance="$balance" :href="route('student.points.index')" />
    </div>

    @if (($active || $pending->total()) && ! $passwordConfirmed)
        <section class="surface dashboard-panel mt-4 flex flex-wrap items-center gap-3" aria-label="Password confirmation">
            <span class="icon-tile tone-orange"><x-icon name="lock" /></span>
            <div class="min-w-0 flex-1 basis-48">
                <h2 class="font-extrabold">Unlock card changes</h2>
                <p class="panel-caption">Confirm your password before accepting, rejecting, or revoking a card.</p>
            </div>
            <x-button :href="route('student.rfid.password.confirm')" kind="secondary">Confirm password</x-button>
        </section>
    @endif

    <div class="mt-5 grid items-start gap-4 xl:grid-cols-2">
        <section class="surface dashboard-panel" aria-labelledby="card-requests">
            <h2 id="card-requests" class="panel-title">Pending requests</h2>
            <p class="panel-caption">Match the UID to your physical card before confirming.</p>
            @if ($pending->isNotEmpty())
                <ul class="mt-3 space-y-3">
                    @foreach ($pending as $card)
                        <li class="rounded-xl border border-warm-line bg-cream/60 p-3.5">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="text-sm font-extrabold wrap-anywhere">{{ $card->displayName() }}</h3>
                                    <code class="rfid-uid mt-1 text-sm">{{ $card->uid }}</code>
                                    <p class="mt-1 text-xs text-muted wrap-anywhere">Requested by {{ $card->registrar->name }}</p>
                                </div>
                                <x-rfid-status :status="$card->status" />
                            </div>
                            @if ($passwordConfirmed)
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <x-rfid-confirmation :id="'activate-card-'.$card->id" :action="route('student.rfid.confirm', $card)"
                                        :label="$active ? 'Confirm replacement' : 'Confirm card'"
                                        :title="$active ? 'Replace your active card?' : 'Activate this card?'"
                                        :message="$active ? 'Your previous card will be revoked. Your wallet and points stay with your account.' : 'This card will become active for your student account.'"
                                        :confirm-label="$active ? 'Activate replacement' : 'Activate card'" />
                                    <x-rfid-confirmation :id="'reject-card-'.$card->id" :action="route('student.rfid.reject', $card)"
                                        label="Reject request" title="Reject this request?" message="This card will stay inactive and the request will close."
                                        confirm-label="Reject registration" kind="secondary" />
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <x-empty-state title="No pending requests" message="New requests from your teachers will appear here." art="robot" />
            @endif
            {{ $pending->links() }}
        </section>

        <section class="surface dashboard-panel" aria-labelledby="my-card-history">
            <h2 id="my-card-history" class="panel-title">Card history</h2>
            <p class="panel-caption">Your points stay with your account when you replace or revoke a card. Times are shown in Asia/Manila.</p>
            @forelse ($history as $card)
                <details class="mt-3 overflow-hidden rounded-xl border border-warm-line">
                    <summary class="cursor-pointer bg-cream/60 p-3.5">
                        <span class="inline-flex max-w-full flex-wrap items-baseline gap-x-2 gap-y-1 align-middle">
                            <span class="text-sm font-bold wrap-anywhere">{{ $card->displayName() }}</span>
                            <code class="rfid-uid text-xs">{{ $card->uid }}</code>
                            <x-rfid-status :status="$card->status" />
                        </span>
                    </summary>
                    <div class="px-3.5 pb-3.5"><x-rfid-history :events="$card->events" /></div>
                </details>
            @empty
                <x-empty-state title="No card history yet" message="Your requests and card changes will appear here." />
            @endforelse
            <div class="mt-3">{{ $history->links() }}</div>
        </section>
    </div>
</x-dashboard-layout>
