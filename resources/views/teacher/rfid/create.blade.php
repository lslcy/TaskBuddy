<x-dashboard-layout title="Register RFID card" description="Choose a roster student and enter the physical card’s UID.">
    @php
        $selection = old('student_id', $selected);
        $selection = is_string($selection) || is_int($selection) ? (string) $selection : null;
    @endphp
    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1.55fr)_minmax(0,1fr)]">
        @if ($students->isEmpty())
            <x-empty-state class="surface" title="Your roster is empty" message="Add a student before requesting card registration." art="robot">
                <x-button :href="route('teacher.students.create')" icon="plus">Add Student</x-button>
            </x-empty-state>
        @else
            <form action="{{ route('teacher.rfid.store') }}" method="POST" class="min-w-0 space-y-4">
                @csrf
                <x-form-section title="Student and card details" icon="card">
                    <div class="space-y-4">
                        <div>
                            <label for="student_id" class="mb-2 block text-sm font-semibold">Student</label>
                            <select id="student_id" name="student_id" required class="min-h-12 w-full rounded-xl border border-warm-line bg-white px-3 text-sm"
                                @error('student_id') aria-invalid="true" aria-describedby="student-id-error" @enderror>
                                <option value="">Choose a student</option>
                                @foreach ($students as $student)
                                    <option value="{{ $student->id }}" @selected($selection === (string) $student->id)>
                                        {{ $student->name }}{{ $student->studentProfile ? ' · '.$student->studentProfile->student_number : '' }}{{ $student->activeRfidCard ? ' · Has an active card' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('student_id')<p id="student-id-error" role="alert" class="mt-1.5 text-sm font-medium text-red-700">{{ $message }}</p>@enderror
                        </div>
                        <x-form-field name="uid" label="Card UID" maxlength="64" autocomplete="off" spellcheck="false"
                            autocapitalize="characters" hint="Enter the 4-, 7-, or 10-byte hexadecimal UID. Colons or spaces between bytes are accepted." />
                        <div>
                            <label for="label" class="mb-2 block text-sm font-semibold">Card label <span class="font-normal text-muted">(optional)</span></label>
                            <div class="field-shell" @error('label') data-invalid @enderror>
                                <input id="label" name="label" type="text" maxlength="100" placeholder="e.g. Blue key card"
                                    value="{{ is_string(old('label')) ? old('label') : '' }}"
                                    @error('label') aria-invalid="true" aria-describedby="rfid-label-error" @enderror>
                            </div>
                            @error('label')<p id="rfid-label-error" role="alert" class="mt-1.5 text-sm font-medium text-red-700">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </x-form-section>
                <div class="flex flex-wrap gap-2">
                    <x-button type="submit" icon="plus">Request registration</x-button>
                    <x-button :href="route('teacher.rfid.index')" kind="secondary">Cancel</x-button>
                </div>
            </form>
        @endif

        <aside class="surface dashboard-panel">
            <img src="{{ asset('images/taskbuddy-rfid.svg') }}" alt="" width="320" height="226" class="mx-auto w-48 max-w-full">
            <h2 class="panel-title mt-2">Find the card UID</h2>
            <ol class="mt-3 list-decimal space-y-2 ps-5 text-sm leading-relaxed text-muted">
                <li>Open the Serial Monitor for the ESP32 running your RC522 test sketch.</li>
                <li>Hold the intended card next to the RC522 reader and locate its UID in the output.</li>
                <li>Copy the UID here, including any leading zeros.</li>
            </ol>
            <p class="mt-4 rounded-xl bg-cream p-3 text-sm text-muted">If the student already has an active card, it stays active until the student confirms the replacement.</p>
        </aside>
    </div>
</x-dashboard-layout>
