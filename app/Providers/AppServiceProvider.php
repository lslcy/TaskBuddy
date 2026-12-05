<?php

namespace App\Providers;

use App\Models\User;
use App\UserRole;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-inventory', static fn (User $user): bool => $user->role === UserRole::Teacher && $user->can_manage_inventory);
        RateLimiter::for('rfid-registration', fn (Request $request) => Limit::perMinute(8)->by($request->user()->id));
        RateLimiter::for('rfid-card-change', fn (Request $request) => Limit::perMinute(10)->by($request->user()->id));
        RateLimiter::for('rfid-password', fn (Request $request) => Limit::perMinute(5)->by($request->user()->id));
        RateLimiter::for('redemption-change', fn (Request $request) => Limit::perMinute(12)->by($request->user()->id));
    }
}
