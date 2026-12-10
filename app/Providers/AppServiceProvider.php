<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Sync\Jobs\FansApiJob;
use App\Integrations\FansApi\FansApiClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FansApiClient::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict();

        RateLimiter::for(
            FansApiJob::RATE_LIMITER,
            fn (): Limit => Limit::perMinute(config()->integer('fansapi.jobs_per_minute')),
        );
    }
}
