<?php

namespace App\Providers;

use App\Support\HadirRuntime;
use App\Support\LegacyDatabaseGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Event;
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
        HadirRuntime::load();
        Event::listen(CommandStarting::class,
            fn ($event) => LegacyDatabaseGuard::check($event->command));
        // Laravel normally omits console events during PHPUnit. Keep protection active there too.
        if ($this->app->runningInConsole()) {
            $this->app->make(Kernel::class)->rerouteSymfonyCommandEvents();
        }
        RateLimiter::for('login', fn ($request) => Limit::perMinute(30)->by($request->ip()));
    }
}
