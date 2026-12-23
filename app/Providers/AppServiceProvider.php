<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Icons;
use App\Support\Permissions;
use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(Settings::class);
        $this->app->singleton(Icons::class);
    }

    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        foreach (Permissions::keys() as $permission) {
            Gate::define($permission, fn (User $user) => $user->allows($permission));
        }

        RateLimiter::for('login', fn (Request $r) => [Limit::perMinute(6)->by(strtolower((string) $r->input('email')).$r->ip()), Limit::perMinute(30)->by($r->ip())]);
        RateLimiter::for('public-forms', fn (Request $r) => [Limit::perMinute(8)->by($r->ip()), Limit::perDay(80)->by($r->ip())]);
        RateLimiter::for('otp', fn (Request $r) => [Limit::perMinute(2)->by('ip'.$r->ip()), Limit::perHour(5)->by('phone'.normalise_phone($r->input('phone')))]);
    }
}
