<x-layout title="Change temporary password">
    <main class="login-page grid min-h-svh place-items-center px-4 py-6 sm:px-8 sm:py-10">
        <section class="login-card relative w-full max-w-xl overflow-hidden rounded-3xl border border-white bg-white p-6 sm:p-9"
            aria-labelledby="change-password-title">
            <x-brand :tagline="true" />
            <img src="{{ asset('images/taskbuddy-robot.png') }}" alt="" width="1254" height="1254"
                class="pointer-events-none absolute top-2 right-4 hidden size-20 object-contain sm:block">

            <h1 id="change-password-title" class="mt-7 text-2xl font-extrabold tracking-tight sm:text-3xl">Change your temporary password</h1>
            <p class="mt-2 text-sm text-muted">Choose a new password to open your student dashboard.</p>

            <form action="{{ route('student.password.update') }}" method="POST" class="mt-6 space-y-5">
                @csrf
                @method('PUT')

                <x-form-field name="current_password" label="Temporary password" type="password" autocomplete="current-password" />
                <x-form-field name="password" label="New password" type="password" hint="Use at least 8 characters."
                    autocomplete="new-password" minlength="8" maxlength="72" />
                <x-form-field name="password_confirmation" label="Confirm new password" type="password"
                    autocomplete="new-password" minlength="8" maxlength="72" />

                <button type="submit" class="button-primary w-full">Save password</button>
            </form>

            <form action="{{ route('logout') }}" method="POST" class="mt-4 text-center">
                @csrf
                <button type="submit" class="button-secondary">Log out</button>
            </form>
        </section>
    </main>
</x-layout>
