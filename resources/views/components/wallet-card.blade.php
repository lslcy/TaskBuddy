@props(['balance', 'href' => null])

<section {{ $attributes->class('wallet-card') }} aria-label="Points wallet">
    <div class="wallet-copy">
        <p class="font-semibold text-slate-200">Available points</p>
        <p class="wallet-balance">{{ preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) $balance) }}</p>
        @if ($href)
            <x-button :href="$href" icon="star" class="mt-4">View My Points</x-button>
        @endif
        {{ $slot }}
    </div>
    <div class="wallet-art" aria-hidden="true">
        <img src="{{ asset('images/taskbuddy-coins.svg') }}" alt="" width="180" height="140">
    </div>
</section>
