@props(['teacher' => false])

@php($name = str(auth()->user()->name)->before(' '))

<section class="welcome-banner" aria-labelledby="welcome-heading">
    <div class="welcome-copy">
        <h2 id="welcome-heading">Welcome back, <span>{{ $name }}!</span></h2>
        <p>{{ $teacher ? 'Plan assignments, check deadlines, and review work from your class.' : 'Pick up where you left off and see what you’ve earned.' }}</p>
        {{ $slot }}
    </div>
    <div class="welcome-art" aria-hidden="true">
        <span class="welcome-orbit"></span>
        <img class="welcome-robot" src="{{ asset('images/taskbuddy-robot.png') }}" alt="" width="1254" height="1254">
        <img class="welcome-decoration" src="{{ asset($teacher ? 'images/taskbuddy-books.svg' : 'images/taskbuddy-coins.svg') }}" alt="" width="180" height="140">
    </div>
</section>
