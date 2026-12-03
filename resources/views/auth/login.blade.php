<x-layout title="Sign in">
    @php
        $selectedRole = old('role') === 'teacher' ? 'teacher' : 'student';
    @endphp

    <main class="login-page grid min-h-svh place-items-center px-3 py-4 sm:px-8 sm:py-8">
        <div class="login-card grid w-full max-w-6xl overflow-hidden rounded-3xl border border-white bg-white lg:grid-cols-[1fr_1.04fr]">
            <section class="px-5 py-7 sm:px-14 sm:py-11 xl:px-18 xl:py-12" aria-label="Sign in">
                <header class="text-center">
                    <x-brand :tagline="true" :stacked="true" />
                    <p class="mt-4 text-sm leading-relaxed text-muted sm:text-base">
                        A smarter way to stay productive
                        <span class="block">— and get rewarded!</span>
                    </p>
                </header>

                <form action="{{ route('login.store') }}" method="POST" class="mt-7 space-y-5">
                    @csrf

                    <fieldset @error('role') aria-describedby="role-error" @enderror>
                        <legend class="mb-2 text-sm font-semibold">Sign in as</legend>
                        <div class="grid grid-cols-2 gap-2 rounded-2xl border border-warm-line bg-cream p-1.5">
                            @foreach (['teacher', 'student'] as $role)
                                <label class="cursor-pointer">
                                    <input class="peer sr-only" type="radio" name="role" value="{{ $role }}"
                                        @checked($selectedRole === $role) required>
                                    <span class="flex min-h-11 items-center justify-center gap-2 rounded-xl px-2 text-sm font-bold
                                        text-muted transition hover:bg-orange-soft peer-checked:bg-orange peer-checked:text-navy
                                        peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-navy">
                                        <x-icon :name="$role" class="size-4" />
                                        {{ ucfirst($role) }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('role')
                            <p id="role-error" class="mt-2 text-sm font-medium text-red-700" role="alert">{{ $message }}</p>
                        @enderror
                    </fieldset>

                    <div>
                        <label for="email" class="mb-2 block text-sm font-semibold">Email address</label>
                        <div class="field-shell" @error('email') data-invalid @enderror>
                            <x-icon name="mail" class="text-muted" />
                            <input id="email" name="email" type="email" autocomplete="username"
                                value="{{ is_string(old('email')) ? old('email') : '' }}"
                                placeholder="you@example.com" maxlength="255" required
                                @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                        </div>
                        @error('email')
                            <p id="email-error" class="mt-2 text-sm font-medium text-red-700" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div x-data="{ passwordVisible: false }">
                        <label for="password" class="mb-2 block text-sm font-semibold">Password</label>
                        <div class="field-shell" @error('password') data-invalid @enderror>
                            <x-icon name="lock" class="text-muted" />
                            <input id="password" name="password" type="password" autocomplete="current-password"
                                x-bind:type="passwordVisible ? 'text' : 'password'" placeholder="Enter your password"
                                maxlength="1024" required
                                @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                            <button x-cloak type="button" class="icon-button text-muted hover:bg-cream"
                                x-on:click="passwordVisible = !passwordVisible"
                                x-bind:aria-label="passwordVisible ? 'Hide password' : 'Show password'">
                                <span x-show="!passwordVisible"><x-icon name="eye" /></span>
                                <span x-show="passwordVisible"><x-icon name="eye-off" /></span>
                            </button>
                        </div>
                        @error('password')
                            <p id="password-error" class="mt-2 text-sm font-medium text-red-700" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <x-button class="min-h-12 w-full">Sign in</x-button>
                </form>
            </section>

            <figure class="mascot-panel relative isolate grid min-h-50 place-items-center overflow-hidden sm:min-h-64 lg:min-h-full">
                <span aria-hidden="true" class="mascot-halo"></span>
                <span aria-hidden="true" class="mascot-spark mascot-spark-top"></span>
                <span aria-hidden="true" class="mascot-spark mascot-spark-left"></span>
                <span aria-hidden="true" class="mascot-spark mascot-spark-right"></span>
                <img src="{{ asset('images/taskbuddy-robot.png') }}" alt="TaskBuddy robot holding a gold star"
                    width="1254" height="1254" class="relative h-44 w-44 object-contain sm:h-56 sm:w-56 lg:h-auto lg:w-[92%]">
                <img src="{{ asset('images/taskbuddy-books.svg') }}" alt="" width="180" height="140"
                    class="absolute bottom-[13%] left-[8%] w-[22%] max-w-30 -rotate-8 object-contain">
                <img src="{{ asset('images/taskbuddy-coins.svg') }}" alt="" width="180" height="140"
                    class="absolute top-[21%] right-[9%] w-[18%] max-w-25 rotate-12 object-contain">
            </figure>
        </div>
    </main>
</x-layout>
