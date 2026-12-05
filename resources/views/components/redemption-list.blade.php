@props(['records', 'teacher' => false])

@forelse ($records as $redemption)
    @php($when = $redemption->reserved_at->setTimezone(\App\Models\Task::ACADEMIC_TIMEZONE))
    <article class="redemption-row">
        <span class="icon-tile tone-orange"><x-icon name="gift" /></span>
        <div class="min-w-0 flex-1 basis-36">
            <h3 class="text-sm font-extrabold wrap-anywhere">{{ $redemption->reward_name_snapshot }}</h3>
            @if ($teacher)<p class="mt-0.5 text-xs font-semibold wrap-anywhere">{{ $redemption->student->name }}</p>@endif
            <p class="mt-1 text-xs text-muted">Compartment {{ $redemption->compartment_code_snapshot }} · {{ $redemption->points_cost }} points · {{ $when->format('M j, Y g:i A') }}</p>
        </div>
        <x-redemption-status :status="$redemption->status" />
        <x-button :href="route($teacher ? 'teacher.redemptions.show' : 'student.redemptions.show', $redemption->reference)" kind="secondary">Details</x-button>
    </article>
@empty
    <x-empty-state title="No redemptions to display" message="Transactions appear here once a reward has been reserved." art="gift" />
@endforelse
