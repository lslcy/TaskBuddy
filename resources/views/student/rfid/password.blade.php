<x-dashboard-layout title="Confirm your password" description="This unlocks RFID card changes for five minutes.">
    <form action="{{ route('student.rfid.password.verify') }}" method="POST" class="max-w-xl space-y-4">
        @csrf
        <x-form-section title="Account verification" icon="lock">
            <x-form-field name="password" label="Current password" type="password" autocomplete="current-password" maxlength="1024" />
        </x-form-section>
        <div class="flex flex-wrap gap-2">
            <x-button type="submit" icon="lock">Confirm password</x-button>
            <x-button :href="route('student.rfid.index')" kind="secondary">Back to My RFID Card</x-button>
        </div>
    </form>
</x-dashboard-layout>
