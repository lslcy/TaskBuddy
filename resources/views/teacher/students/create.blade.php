<x-dashboard-layout title="Add Student">
    <form action="{{ route('teacher.students.store') }}" method="POST"
        class="max-w-3xl space-y-4">
        @csrf

        <x-form-section title="Student information" icon="profile">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form-field name="name" label="Full name" autocomplete="name" maxlength="255" />
                <x-form-field name="student_number" label="Student number" maxlength="6" inputmode="numeric"
                    pattern="[0-9]{1,6}" hint="Use up to six digits." />
                <div class="sm:col-span-2"><x-form-field name="email" label="Email address" type="email" autocomplete="off" maxlength="255" /></div>
            </div>
        </x-form-section>

        <x-form-section title="Temporary password" icon="lock"
            description="Share the temporary password directly with the student. They’ll choose their own password when they sign in.">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form-field name="password" label="Temporary password" type="password" hint="Use at least 8 characters."
                    autocomplete="new-password" minlength="8" maxlength="72" />
                <x-form-field name="password_confirmation" label="Confirm temporary password" type="password"
                    autocomplete="new-password" minlength="8" maxlength="72" />
            </div>
        </x-form-section>

        <div class="flex flex-wrap gap-3">
            <x-button type="submit" icon="plus">Add Student</x-button>
            <x-button :href="route('teacher.students.index')" kind="secondary">Cancel</x-button>
        </div>
    </form>
</x-dashboard-layout>
