<?php

namespace App\Providers;

use App\Models\FootballMatch;
use App\Models\User;
use App\Services\GuestPredictions;
use App\Support\Attribution;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use App\Observers\FootballMatchObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($path = config('app.public_path')) {
            $oldPublic = $this->app->publicPath();
            $this->app->usePublicPath($path);
            // filesystems.php was loaded before providers, so rebind its default link too.
            $links = config('filesystems.links', []);
            unset($links[$oldPublic.'/storage'], $links[base_path('public/storage')]);
            $links[$path.'/storage'] = storage_path('app/public');
            config(['filesystems.links' => $links]);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Register model observers
        FootballMatch::observe(FootballMatchObserver::class);

        // The posting bot's API (/api/social-queue), per IP.
        \Illuminate\Support\Facades\RateLimiter::for('social-queue-read', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(60)->by($request->ip()));
        // The agent API: per token (by IP when there is none).
        \Illuminate\Support\Facades\RateLimiter::for('agent-api', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute((int) config('agent.per_minute', 120))
            ->by('agent:'.($request->bearerToken() ? hash('sha256', $request->bearerToken()) : $request->ip())));
        \Illuminate\Support\Facades\RateLimiter::for('agent-api-write', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute((int) config('agent.writes_per_minute', 20))
            ->by('agent-write:'.hash('sha256', (string) $request->bearerToken())));
        // Account signup (POST /register) and the War council signup, per visitor IP.
        \Illuminate\Support\Facades\RateLimiter::for('register', fn ($request) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(5)->by('register-minute:'.$request->ip()),
            \Illuminate\Cache\RateLimiting\Limit::perHour(20)->by('register-hour:'.$request->ip()),
        ]);
        \Illuminate\Support\Facades\RateLimiter::for('social-queue-write', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by($request->ip()));

        // A visitor's guest picks and league invite follow them into their account.
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                try {
                    app(GuestPredictions::class)->claim($event->user, request());
                } catch (\Throwable $e) {
                    Log::warning('Guest predictions could not be claimed', ['user_id' => $event->user->id, 'error' => $e->getMessage()]);
                }
            }
        });

        // Every signup path (email, Google, X) stores the visitor's first-touch source.
        User::creating(function (User $user) {
            foreach (Attribution::forUser() as $key => $value) {
                if (blank($user->{$key})) {
                    $user->{$key} = $value;
                }
            }
        });

        // A signup that missed the cookie (Google's redirect landed on the other host)
        // is filled in on the next request that still has the touch.
        Event::listen(Login::class, function (Login $event) {
            if (!$event->user instanceof User) {
                return;
            }
            $dirty = false;
            foreach (Attribution::forUser() as $key => $value) {
                if (blank($event->user->{$key})) {
                    $event->user->{$key} = $value;
                    $dirty = true;
                }
            }
            if ($dirty) {
                $event->user->save();
            }
        });
    }
}
