<?php

declare(strict_types=1);

namespace App\Http;

use App\Events;
use App\Journal;
use App\Models\Event;
use App\Models\User;
use App\Seats;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class Reports
{
    private function rows()
    {
        return DB::table('bookings as b')->leftJoin('tickets as t', 't.booking_id', '=', 'b.id')->leftJoin('payments as p', 'p.booking_id', '=', 'b.id')->leftJoin('refunds as r', 'r.booking_id', '=', 'b.id');
    }

    public function mine(): object
    {
        return $this->rows()->join('events as e', 'e.id', '=', 'b.event_id')->leftJoin('notifications as n', 'n.booking_id', '=', 'b.id')->where('b.user_id', auth()->id())->select('b.*', 'e.name', 'e.venue', 'e.starts_at', 'e.timezone', 'e.cancel_at', 'e.price', 'p.amount', 'p.status as payment', 'r.status as refund', 't.checked_at', 'n.created_at as offered_at', DB::raw('if(t.revoked_at is null,t.token,null) as token'))->orderByDesc('b.id')->get();
    }

    private function participants(Event $event)
    {
        Gate::authorize('manage', $event);

        return $this->rows()->join('users as u', 'b.user_id', '=', 'u.id')->where('b.event_id', $event->id)->select('b.id', 'u.name', 'u.email', 'b.state', 'b.expires_at', 'b.confirmed_at', 't.checked_at', 'p.amount', 'p.status as payment', 'r.status as refund')->orderBy('b.id');
    }

    public function report(Event $event): array
    {
        $rows = $this->participants($event);

        return DB::transaction(function () use ($event, $rows) {
            $summary = $this->rows()->where('b.event_id', $event->id)->selectRaw("count(if(b.state='waiting',1,null)) waiting,count(t.checked_at) attendance,coalesce(sum(if(p.captured_at is not null,p.amount,0)),0) captured,coalesce(sum(if(r.status='processed',p.amount,0)),0) refunded,count(if(p.status='review' or (p.status='late' and coalesce(r.status,'')!='processed') or r.status in ('failed','review'),1,null)) exceptions")->first();
            $trends = [];
            foreach (['confirmed_at', 'checked_at'] as $key) {
                $trends[$key] = $this->rows()->where('b.event_id', $event->id)->whereNotNull($key)->selectRaw("date($key) day,count(*) total")->groupBy('day')->orderBy('day')->get();
            }

            return ['event' => Events::listing()->where('event_id', $event->id)->first(), 'summary' => $summary, 'trends' => $trends, 'people' => $rows->get()];
        });
    }

    public function csv(Event $event): object
    {
        $rows = $this->participants($event);
        Journal::record('participants.exported', $event->id);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Name', 'Email', 'State', 'Confirmed UTC', 'Check-in UTC'], ',', '"', '');
            foreach ($rows->cursor() as $r) {
                $fields = [$r->id, $r->name, $r->email, $r->state, $r->confirmed_at, $r->checked_at];
                fputcsv($out, array_map(fn ($v) => preg_match('/^[\s\p{Z}]*[=+@\-\t\r\n]/u', (string) $v) ? "'".$v : $v, $fields), ',', '"', '');
            }
            fclose($out);
        }, "event-$event->id.csv", ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    public function checkin(Event $event, Request $request): array
    {
        Gate::authorize('manage', $event);
        $token = $request->validate(['token' => 'required|string|regex:/^[0-9a-f]{64}$/D'])['token'];

        return Seats::run($event->id, function (Seats $s) use ($token) {
            $id = DB::table('tickets')->where('token', $token)->value('booking_id');
            abort_unless($id && $s->get($id)->state === 'confirmed', 404, 'Ticket unavailable.');
            $ok = DB::table('tickets')->where('booking_id', $id)->whereNull('checked_at')->whereNull('revoked_at')->update(['checked_at' => now(), 'checked_by' => auth()->id()]);
            abort_unless($ok, 409, 'Ticket already used or revoked.');
            Journal::record('ticket.checked', $id);

            return ['checked' => $id];
        });
    }

    public function admin(): array
    {
        abort_unless(auth()->user()->role === 'admin', 403);

        return ['users' => User::orderByDesc('id')->get(), 'events' => Event::count(), 'confirmed' => DB::table('inventory')->sum('confirmed'), 'audits' => DB::table('audits')->latest('id')->limit(100)->get(), 'payments' => DB::table('payments')->whereIn('status', ['review', 'late', 'creating'])->get(['booking_id', 'status', 'receipt', 'amount', 'updated_at']), 'refunds' => DB::table('refunds')->whereIn('status', ['review', 'failed', 'submitted'])->get(['booking_id', 'receipt', 'status', 'updated_at']), 'webhooks' => DB::table('inbox')->where('status','review')->get(['id', 'kind', 'reason', 'updated_at']), 'failed_jobs' => DB::table('failed_jobs')->count()];
    }
}
