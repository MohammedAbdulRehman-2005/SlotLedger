<?php

declare(strict_types=1);

namespace App;

use App\Models\Event;
use Illuminate\Support\Facades\DB;

final class Seats
{
    private function __construct(public Event $event, private object $stock, private bool $queueOnly = false) {}

    private function rows()
    {
        return DB::table('bookings')->where('event_id', $this->event->id);
    }

    public function available(): int
    {
        return $this->stock->capacity - $this->stock->held - $this->stock->confirmed;
    }

    public static function run(int $id, callable $action): mixed
    {
        return self::exclusive($id, $action, false);
    }

    private static function exclusive(int $id, callable $action, bool $deferFull): mixed
    {
        return DB::transaction(function () use ($id, $action, $deferFull) {
            $q = DB::table('inventory')->where('event_id', $id);
            $stock = $q->lockForUpdate()->firstOrFail();
            // Decide only when we reach the front of the lock queue. Under a
            // burst the last seat can disappear while a request is blocked.
            if ($deferFull && $stock->capacity === $stock->held + $stock->confirmed) {
                return null;
            }
            $before = [$stock->confirmed, $stock->held];
            $self = new self(Event::lockForUpdate()->findOrFail($id), $stock);
            $self->expire();
            $self->promote();
            $available = $self->available();
            $result = $action($self);
            if ($self->available() > $available) {
                $self->promote();
            }
            if ($before !== [$stock->confirmed, $stock->held]) {
                $q->update(['confirmed' => $stock->confirmed, 'held' => $stock->held]);
            }

            return $result;
        }, 5);
    }

    public static function sweep(int $id): void
    {
        self::run($id, fn () => null);
    }

    private function expire(): void
    {
        if ($this->stock->held === 0) {
            return;
        }
        $count = $this->rows()->where('state', 'held')->where('expires_at', '<=', now())->update(['state' => 'expired', 'expires_at' => null]);
        $this->stock->held -= $count;
    }

    private function expiry(): string
    {
        return min(now()->addSeconds(config('ledger.hold'))->toDateTimeString(), $this->event->starts_at);
    }

    private function promote(): void
    {
        if (! $this->event->open() || ! $this->available()) {
            return;
        }
        $ids = $this->rows()->where('state', 'waiting')->whereIn('user_id', DB::table('users')->select('id')->where('suspended', 0))->orderBy('id')->limit($this->available())->lockForUpdate()->pluck('id');
        foreach ($ids->chunk(500) as $batch) {
            $this->rows()->whereIn('id', $batch)->update(['state' => 'held', 'expires_at' => $this->expiry()]);
            $this->stock->held += $batch->count();
            DB::table('notifications')->insert($batch->map(fn ($id) => ['booking_id' => $id])->values()->all());
        }
    }

    public static function reserve(int $eventId, int $user, bool $wait, string $nonce): object
    {
        $book = fn (self $seats) => $seats->book($user, $wait, $nonce);
        $result = self::exclusive($eventId, $book, $wait && DB::transactionLevel() === 0);
        if ($result !== null) {
            return $result;
        }

        // A shared inventory lock excludes every writer but permits concurrent queue
        // inserts for distinct users. Never upgrade it or use a prior read snapshot.
        $queued = DB::transaction(function () use ($eventId, $user, $nonce) {
            $stock = DB::table('inventory')->where('event_id', $eventId)->sharedLock()->firstOrFail();
            if ($stock->capacity !== $stock->held + $stock->confirmed) {
                return null;
            }
            $event = Event::sharedLock()->findOrFail($eventId);
            $account = DB::table('users')->where('id', $user)->lockForUpdate()->firstOrFail();
            abort_if($account->suspended, 403);
            $seats = new self($event, $stock, true);
            // First consistent read follows the user mutex so a nonce replay
            // observes its predecessor. An expiry needs the exclusive path.
            if ($stock->held && $seats->rows()->where('state', 'held')->where('expires_at', '<=', now())->exists()) {
                return null;
            }

            return $seats->book($user, true, $nonce);
        }, 5);

        return $queued ?? self::run($eventId, $book);
    }

    public function get(int $id): object
    {
        return $this->rows()->where('id', $id)->lockForUpdate()->firstOrFail();
    }

    public function book(int $user, bool $wait, string $nonce): object
    {
        $previous = DB::table('requests')->where(['user_id' => $user, 'nonce' => $nonce])->value('booking_id');
        if ($previous) {
            return $this->get($previous);
        }
        $active = $this->rows()->where(['user_id' => $user, 'active' => 1]);
        // The user row already protects a missing active key on the shared path.
        // Locking its index gap here would make unrelated concurrent inserts collide.
        $existing = $this->queueOnly ? $active->first() : $active->lockForUpdate()->first();
        if (! $existing) {
            abort_unless($this->event->open(), 409, 'Registration is closed.');
            $free = ! $this->queueOnly && $this->available() > 0;
            abort_unless($free || $wait, 409, 'All seats are taken.');
            $id = $this->rows()->insertGetId(['event_id' => $this->event->id, 'user_id' => $user, 'state' => $free ? 'held' : 'waiting', 'expires_at' => $free ? $this->expiry() : null]);
            if ($free) {
                $this->stock->held++;
            }
        } else {
            $id = $existing->id;
        }
        DB::table('requests')->insert(['user_id' => $user, 'nonce' => $nonce, 'booking_id' => $id]);

        return $existing ?? $this->get($id);
    }

    public function confirm(int $id): bool
    {
        $b = $this->get($id);
        if ($b->state === 'confirmed') {
            return true;
        }
        if ($b->state !== 'held' || $b->expires_at <= now()->toDateTimeString()) {
            $this->expire();

            return false;
        }
        $this->rows()->where('id', $id)->update(['state' => 'confirmed', 'confirmed_at' => now(), 'expires_at' => null]);
        $this->stock->held--;
        $this->stock->confirmed++;
        DB::table('tickets')->insert(['booking_id' => $id, 'token' => bin2hex(random_bytes(32))]);

        return true;
    }

    public function cancel(int $id): object
    {
        $b = $this->get($id);
        $status = Status::from($b->state);
        if (! $b->active) {
            return $b;
        }
        if ($status === Status::Confirmed) {
            abort_if($this->event->cancel_at <= now()->toDateTimeString() || DB::table('tickets')->where('booking_id', $id)->value('checked_at'), 409, 'Cancellation unavailable.');
            DB::table('tickets')->where('booking_id', $id)->update(['revoked_at' => now()]);
            if ($this->event->price) {
                Payments::requestRefund($id);
            }
        }
        if ($status->occupies()) {
            $this->stock->{$b->state}--;
        }
        $this->rows()->where('id', $id)->update(['state' => 'cancelled', 'cancelled_at' => now(), 'expires_at' => null]);
        Journal::record('booking.cancelled', $id);

        return $this->get($id);
    }

    public static function check(int $id): array
    {
        return DB::transaction(function () use ($id) {
            $i = DB::table('inventory')->where('event_id', $id)->lockForUpdate()->firstOrFail();
            $counts = DB::table('bookings')->where('event_id', $id)->selectRaw('state,count(*) n')->groupBy('state')->pluck('n', 'state');
            $ok = $i->held === ($counts['held'] ?? 0) && $i->confirmed === ($counts['confirmed'] ?? 0) && $i->capacity >= $i->held + $i->confirmed;
            if (! $ok) {
                Journal::record('counter.mismatch', $id, compact('i','counts'));
            }

            return compact('ok','i','counts');
        }, 5);
    }
}
