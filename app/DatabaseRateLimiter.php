<?php

declare(strict_types=1);

namespace App;

use Illuminate\Cache\RateLimiter;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DatabaseRateLimiter extends RateLimiter
{
    // Commit the timer, counter creation and increment together. Laravel wraps
    // conflicts inside the database cache's nested increment as DeadlockException.
    // Only retry the cache operation, never a controller or a provider call.
    public function increment($key, $decaySeconds = 60, $amount = 1)
    {
        return retry(
            5,
            fn () => DB::transaction(fn () => parent::increment($key, $decaySeconds, $amount)),
            fn (int $attempt) => random_int(5, 25) * $attempt,
            fn (Throwable $error) => $error instanceof DeadlockException
                || ($error instanceof QueryException && (string) $error->getCode() === '40001')
        );
    }
}
