<?php

declare(strict_types=1);

namespace App;

use App\Models\Event;
use Illuminate\Support\Facades\DB;

class Events
{
    public static function listing()
    {
        return DB::table('events')->join('inventory', 'event_id', '=', 'events.id')->orderBy('starts_at');
    }

    public function save(array $data, int $owner, ?Event $event = null): Event
    {
        return DB::transaction(function () use ($data, $owner, $event) {
            $capacity = $data['capacity'];
            unset($data['capacity']);
            if (! $event) {
                $event = Event::create($data + ['user_id' => $owner]);
                DB::table('inventory')->insert(['event_id' => $event->id, 'capacity' => $capacity]);
            } else {
                $q = DB::table('inventory')->where('event_id', $event->id);
                $i = $q->lockForUpdate()->first();
                $event = Event::lockForUpdate()->findOrFail($event->id);
                abort_if($capacity < $i->held + $i->confirmed, 409, 'Capacity below allocated seats.');
                abort_if($event->starts_at <= now()->toDateTimeString(), 409, 'Event already started.');
                if (DB::table('bookings')->where('event_id', $event->id)->whereNotNull('active')->exists()) {
                    abort_if($event->price != (int) $data['price'] || $event->cancel_at !== $data['cancel_at'], 409, 'Existing participants lock the price and cancellation deadline.');
                }
                $event->update($data);
                $q->update(compact('capacity'));
                Seats::sweep($event->id);
            }
            Journal::record('event.saved', $event->id, ['published' => $event->published, 'capacity' => $capacity]);

            return $event;
        }, 5);
    }
}
