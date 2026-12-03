<?php

namespace App\Providers;

use App\Models\Campaign;
use App\Models\User;
use App\Services\AdAccounting;
use App\Support\Money;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AdAccounting::class);
    }

    public function boot(): void
    {
        // Matches the string length used by the original 2017 migrations.
        Schema::defaultStringLength(191);

        $this->configureProxies();
        $this->configureAuthorization();

        // Ad, click and rewarded tracking URLs must be public even when an
        // adserver reaches this app on a private address (docker stack).
        if ($this->app->environment('production') && config('app.url')) {
            URL::forceRootUrl(config('app.url'));
            if (str_starts_with((string) config('app.url'), 'https://')) {
                URL::forceScheme('https');
            }
        }
        $this->configureRateLimiting();
        $this->configureViews();

        Password::defaults(function () {
            $rule = Password::min(10)->letters()->numbers();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });
    }

    private function configureProxies(): void
    {
        $proxies = config('adnetwork.trusted_proxies');

        if (is_string($proxies) && trim($proxies) !== '') {
            TrustProxies::at(trim($proxies) === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
    }

    private function configureAuthorization(): void
    {
        Gate::define('admin', fn (User $user) => $user->isAdmin());
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request) => Limit::perHour(10)->by($request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('publisher-api', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        RateLimiter::for('ad-click', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));

        // Rewarded ads straight from game SDKs: per device and unit, and per IP (NAT).
        RateLimiter::for('rewarded', fn (Request $request) => [
            Limit::perMinute(30)->by('rw-dev:'.$request->input('device_id').'|'.$request->route('unit')),
            Limit::perMinute(600)->by('rw-ip:'.$request->ip()),
        ]);
        RateLimiter::for('connect', fn (Request $request) => Limit::perMinute(20)->by('connect:'.$request->ip()));
        RateLimiter::for('rewarded-track', fn (Request $request) => Limit::perMinute(120)->by('rw-t:'.$request->ip()));
        // An adserver speaks for many players: limit per publisher and per player.
        RateLimiter::for('mediation', fn (Request $request) => [
            Limit::perMinute(6000)->by('med:'.$request->user()?->id),
            Limit::perMinute(30)->by('med-dev:'.$request->input('device_id').'|'.$request->route('unit')),
        ]);
    }

    private function configureViews(): void
    {
        Blade::directive('money', fn (string $expression) => '<?php echo e(\\'.Money::class."::format($expression)); ?>");

        View::composer('layouts.app', function ($view) {
            $user = auth()->user();

            $view->with([
                'advertiserBalance' => $user?->advertiser_balance,
                'publisherBalance' => $user?->publisher_balance,
                'exchangeCredits' => $user?->exchange_credit_micros,
                // Exchange-only advertisers spend credits, so no low-balance warning for them.
                'isAdvertiser' => $user ? $user->campaigns()->where('funding', Campaign::FUNDING_CASH)->exists() : false,
            ]);
        });
    }
}
