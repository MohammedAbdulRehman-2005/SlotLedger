<?php

declare(strict_types=1);

namespace App\Providers;

use App\DatabaseRateLimiter;
use Illuminate\Cache\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class LedgerProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->app->extend(RateLimiter::class, fn ($original, $app) => new DatabaseRateLimiter(
            $app['cache']->driver(config('cache.limiter'))
        ));
        if (config('database.default') !== 'mysql') {
            throw new \LogicException('SlotLedger requires MySQL 8');
        }
        if ($this->app->isProduction()) {
            config(['session.secure' => true, 'app.debug' => false]);
            if (! str_starts_with(config('app.url'), 'https://')) {
                throw new \LogicException('Production requires HTTPS');
            }
        }
        if (filled(config('ledger.key')) && ! str_starts_with(config('ledger.key'), 'rzp_test_')) {
            throw new \LogicException('Only Razorpay test keys are allowed');
        }
        config(['cors.paths' => [], 'session.http_only' => true, 'session.same_site' => 'lax']);
    }
}
