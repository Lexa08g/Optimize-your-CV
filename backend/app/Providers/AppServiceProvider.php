<?php

namespace App\Providers;

use App\Services\Ai\Contracts\AiProviderInterface;
use App\Services\Ai\UniversalAiProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiProviderInterface::class, fn () => new UniversalAiProvider);
    }

    public function boot(): void
    {
        RateLimiter::for('job-extract', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip());
        });

        RateLimiter::for('ai-actions', function (Request $request) {
            return Limit::perMinute(20)->by($request->ip());
        });
    }
}
