<?php

declare(strict_types=1);
use App\Journal;
use App\Models\User;
use App\Razorpay;
use App\Reconcile;
use App\Seats;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('ledger:admin {email}', function () {
    DB::transaction(function () {
        $user = User::whereEmail($this->argument('email'))->firstOrFail();
        $user->organizer_requested_at = null;
        $user->role = 'admin';
        $user->save();
        Journal::record('admin.granted', $user->id);
    });
});
Artisan::command('ledger:organizer {id}', function () {
    $id = $this->argument('id');
    if (! app()->environment('local', 'integration') || ! ctype_digit($id)) {
        return 1;
    }
    $user = User::findOrFail($id);
    if (! $this->confirm("Grant organizer access to {$user->email}?")) {
        return 1;
    }

    return DB::transaction(function () use ($id, $user) {
        $account = User::lockForUpdate()->findOrFail($id);
        if ($account->email !== $user->email || $account->role !== 'attendee' || $account->suspended || ! $account->organizer_requested_at) {
            $this->error('An active attendee with a pending request is required.');
            return 1;
        }
        $account->role = 'organizer';
        $account->organizer_requested_at = null;
        $account->save();
        Journal::record('organizer.granted', $account->id);
        $this->info('Organizer access granted. Refresh SlotLedger to continue.');
        return 0;
    });
});
Artisan::command('ledger:sweep', function () {
    DB::table('bookings')->where(fn ($q) => $q->where('state', 'waiting')->orWhere(fn ($q) => $q->where('state', 'held')->where('expires_at', '<=', now())))->distinct()->pluck('event_id')->each(fn ($id) => Seats::sweep($id));
});
Artisan::command('ledger:check', function () {
    $bad = 0;
    foreach (DB::table('inventory')->pluck('event_id') as $id) {
        $result = Seats::check($id);
        $this->line(json_encode($result));
        if (! $result['ok']) {
            $bad++;
        }
    }

    return (int) ($bad > 0);
});
Schedule::command('ledger:sweep')->everyMinute();
Artisan::command('ledger:sync', function () {
    if (! app(Razorpay::class)->configured()) {
        return;
    }
    foreach (['inbox' => ['inbox', 'id', ['received', 'review']], 'refund' => ['refunds', 'booking_id', ['requested', 'submitted', 'pending', 'review']], 'payment' => ['payments', 'booking_id', ['ordered', 'creating', 'review']]] as $kind => [$table,$key,$statuses]) {
        DB::table($table)->whereIn('status', $statuses)->orderBy($key)->chunkById(100, function ($rows) use ($kind, $key) {
            foreach ($rows as $row) {
                Reconcile::dispatch($kind, $row->$key);
            }
        }, $key);
    }
});
Schedule::command('ledger:sync')->everyFiveMinutes();
