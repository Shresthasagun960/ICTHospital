<?php

namespace App\Providers;

use App\Services\Notifications\AppointmentNotifier;
use App\Services\PharmacyStock;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AppointmentNotifier::class);
        $this->app->singleton(PharmacyStock::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('portal-auth', function (Request $request) {
            return [
                Limit::perMinute(5)->by('portal-auth:' . strtolower((string) $request->input('email')) . '|' . $request->ip()),
                Limit::perMinute(20)->by('portal-auth-ip:' . $request->ip()),
            ];
        });

        RateLimiter::for('portal-booking', function (Request $request) {
            return Limit::perMinute(10)->by('portal-booking:' . (auth('patient')->id() ?: $request->ip()));
        });

        RateLimiter::for('portal-lookup', function (Request $request) {
            return Limit::perMinute(60)->by('portal-lookup:' . $request->ip());
        });
    }
}
