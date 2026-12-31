<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Http\Request;

class Active
{
    public function handle(Request $r, \Closure $next): mixed
    {
        abort_if($r->user()->suspended, 403);

        return $next($r);
    }
}
