<?php

declare(strict_types=1);

namespace App;

use Illuminate\Support\Facades\DB;

class Journal
{
    public static function record(string $action, int $subject, array $details = []): void
    {
        DB::table('audits')->insert(['user_id' => auth()->id(), 'action' => $action, 'subject' => $subject, 'details' => json_encode($details, JSON_THROW_ON_ERROR)]);
    }
}
