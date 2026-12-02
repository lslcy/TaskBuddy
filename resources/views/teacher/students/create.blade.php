<x-dashboard-layout title="Add Student">
    <div class="mt-5">
        <a href="{{ route('teacher.students.index') }}" class="text-sm font-bold text-navy underline underline-offset-3">Back to Students</a>
    </div>

    <form action="{{ route('teacher.students.store') }}" method="POST"
        class="mt-4 max-w-3xl space-y-6 rounded-3xl border border-warm-line bg-white p-5 sm:p-7">
        @csrf

        <p class="rounded-xl bg-cream px-4 py-3 text-sm text-muted">
            Share the temporary password directly with the student. They’ll choose their own password when they sign in.
        </p>

        <div class="grid gap-5 sm:grid-cols-2">
            <x-form-field name="name" label="Full name" autocomplete="name" maxlength="255" />
            <x-form-field name="student_number" label="Student number" maxlength="64" />
        </div>

        <x-form-field name="email" label="Email address" type="email" autocomplete="off" maxlength="255" />

        <div class="grid gap-5 sm:grid-cols-2">
            <x-form-field name="password" label="Temporary password" type="password" hint="Use at least 8 characters."
                autocomplete="new-password" minlength="8" maxlength="72" />
            <x-form-field name="password_confirmation" label="Confirm temporary password" type="password"
                autocomplete="new-password" minlength="8" maxlength="72" />
        </div>

        <div class="flex flex-wrap gap-3 border-t border-warm-line pt-5">
            <button type="submit" class="button-primary">Add Student</button>
            <a href="{{ route('teacher.students.index') }}" class="button-secondary">Cancel</a>
        </div>
    </form>
</x-dashboard-layout>
