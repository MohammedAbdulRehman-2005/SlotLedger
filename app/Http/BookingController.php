<?php

declare(strict_types=1);

namespace App\Http;

use App\Seats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingController
{
    public function store(Request $r, int $event): object
    {
        $data = $r->validate(['wait' => 'required|boolean', 'nonce' => 'required|uuid']);
        $profile = app()->environment('integration');
        if ($profile) {
            $before = microtime(true);
            $queries = $inventoryReads = 0;
            $lock = 0.0;
            DB::listen(function ($query) use (&$queries, &$inventoryReads, &$lock) {
                $queries++;
                if (str_contains($query->sql, 'from `inventory`')) {
                    $inventoryReads++;
                    $lock += $query->time;
                }
            });
        }
        $booking = Seats::reserve($event, auth()->id(), (bool) $data['wait'], $data['nonce']);
        if ($profile) {
            $booking->timing = [
                'preMs' => round(($before - $_SERVER['REQUEST_TIME_FLOAT']) * 1000, 2),
                'txnMs' => round((microtime(true) - $before) * 1000, 2),
                'lockQueryMs' => round($lock, 2),
                'queries' => $queries,
                'inventoryReads' => $inventoryReads,
                'worker' => getmypid(),
            ];
            $booking->connection = DB::selectOne('select connection_id() as cid')->cid;
        }

        return response()->json($booking);
    }

    public static function own(int $id): object
    {
        return DB::table('bookings')->where(['id' => $id, 'user_id' => auth()->id()])->firstOrFail();
    }

    public function confirm(int $id): array
    {
        $ok = Seats::run(self::own($id)->event_id, function (Seats $s) use ($id) {
            abort_if($s->event->price, 409, 'Payment required.');

            return $s->confirm($id);
        });
        abort_unless($ok, 409, 'No valid hold.');

        return ['confirmed' => true];
    }

    public function cancel(int $id): object
    {
        return response()->json(Seats::run(self::own($id)->event_id, fn (Seats $s) => $s->cancel($id)));
    }
}
