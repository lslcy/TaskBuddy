@props(['balance', 'href' => null, 'posted' => null, 'reserved' => 0])

<section {{ $attributes->class('wallet-card') }} aria-label="Points wallet">
    <div class="wallet-copy">
        <p class="font-semibold text-slate-200">Available points</p>
        <p class="wallet-balance">{{ preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) $balance) }}</p>
        @if ($posted !== null)
            <dl class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-200">
                <div><dt>Posted balance</dt><dd class="font-bold text-white">{{ $posted }}</dd></div>
                <div><dt>Reserved points</dt><dd class="font-bold text-white">{{ $reserved }}</dd></div>
            </dl>
        @endif
        @if ($href)
            <x-button :href="$href" icon="star" class="mt-4">View My Points</x-button>
        @endif
        {{ $slot }}
    </div>
    <div class="wallet-art" aria-hidden="true">
        <img src="{{ asset('images/taskbuddy-coins.svg') }}" alt="" width="180" height="140">
    </div>
</section>
