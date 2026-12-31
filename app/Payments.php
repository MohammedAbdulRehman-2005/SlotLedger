<?php

declare(strict_types=1);

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Payments
{
    public function __construct(private Razorpay $gateway) {}

    private static function row(int $id)
    {
        return DB::table('payments')->where('booking_id', $id);
    }

    private static function refundRow(int $id)
    {
        return DB::table('refunds')->where('booking_id', $id);
    }

    public function order(object $booking): array
    {
        abort_unless($this->gateway->configured(), 503, 'Razorpay test payments are not configured.');
        $id = $booking->id;
        [$p,$create] = Seats::run($booking->event_id, function (Seats $s) use ($id) {
            abort_unless($s->get($id)->state === 'held' && $s->event->price > 0, 409, 'An active paid reservation is required.');
            $existing = self::row($id)->lockForUpdate()->first();
            if ($existing) {
                return [$existing, false];
            }
            DB::table('payments')->insert(['booking_id' => $id, 'amount' => $s->event->price, 'receipt' => (string) Str::uuid(), 'status' => 'creating']);

            return [self::row($id)->first(), true];
        });
        if ($create) {
            try {
                $this->bind($p, $this->gateway->create($p));
            } catch (\Throwable $e) {
                self::row($id)->whereNull('order_ref')->update(['status' => 'review']);
                Journal::record('order.uncertain', $id);
                abort(503, 'Order needs reconciliation. No second order will be created.');
            }
        }
        $p = self::row($id)->first();
        abort_unless($p->status === 'ordered', 409, 'Order unavailable or awaiting reconciliation.');

        return ['key' => config('ledger.key'), 'order_id' => $p->order_ref, 'currency' => 'INR', 'amount' => $p->amount];
    }

    private function bind(object $p, array $order): void
    {
        abort_unless($order['receipt'] === $p->receipt && $order['amount'] === $p->amount && $order['currency'] === 'INR' && preg_match('/^order_[a-zA-Z0-9]+$/D', $order['id']), 409);
        self::row($p->booking_id)->whereNull('order_ref')->update(['order_ref' => $order['id'], 'status' => 'ordered']);
    }

    public function verify(int $id, array $input): void
    {
        $p = self::row($id)->firstOrFail();
        abort_unless($p->order_ref && $p->order_ref === $input['razorpay_order_id'], 409);
        $ref = $input['razorpay_payment_id'];
        $this->gateway->verify($p->order_ref, $ref, $input['razorpay_signature']);
        abort_unless($this->capture($p, $ref), 409, 'Capture not verified for an active hold. Check payment history.');
    }

    private function capture(object $p, string $ref): bool
    {
        $remote = $this->gateway->payment($ref);
        abort_unless($remote['id'] === $ref && $remote['order_id'] === $p->order_ref && $remote['amount'] === $p->amount && $remote['currency'] === 'INR', 409, 'Payment mismatch.');
        if ($remote['status'] !== 'captured' || ! $remote['captured'] || ($remote['amount_refunded'] ?? 0) > 0) {
            return false;
        }
        $id = $p->booking_id;
        $event = DB::table('bookings')->where('id', $id)->value('event_id');

        return Seats::run($event, function (Seats $s) use ($id, $ref) {
            $b = $s->get($id);
            $p = self::row($id)->lockForUpdate()->firstOrFail();
            if ($p->payment_ref) {
                abort_unless($p->payment_ref === $ref, 409);

                return $b->state === 'confirmed';
            }
            $valid = $b->state === 'held' && $s->confirm($id);
            self::row($id)->update(['payment_ref' => $ref, 'status' => $valid ? 'captured' : 'late', 'captured_at' => now()]);
            if (! $valid) {
                self::requestRefund($id);
            }
            Journal::record($valid ? 'capture.confirmed' : 'capture.late', $id);

            return $valid;
        });
    }

    public static function requestRefund(int $id): void
    {
        $p = self::row($id)->lockForUpdate()->firstOrFail();
        abort_unless($p->payment_ref, 409);
        if (! self::refundRow($id)->exists()) {
            DB::table('refunds')->insert(['booking_id' => $id, 'receipt' => (string) Str::uuid(), 'status' => 'requested']);
        }
    }

    public function syncRefund(int $id): void
    {
        $p = self::row($id)->firstOrFail();
        $q = self::refundRow($id);
        $r = $q->firstOrFail();
        if (in_array($r->status, ['processed', 'failed'])) {
            return;
        }
        if ($r->status === 'requested') {
            if (! self::refundRow($id)->where('status', 'requested')->update(['status' => 'submitted'])) {
                return;
            }
            try {
                $result = $this->gateway->refund($p, $r->receipt);
                abort_unless($result['payment_id'] === $p->payment_ref && $result['amount'] === $p->amount, 409);
                $q->whereNull('refund_ref')->update(['refund_ref' => $result['id'], 'status' => 'pending']);
            } catch (\Throwable $e) {
                self::refundRow($id)->whereNull('refund_ref')->update(['status' => 'review']);
                Journal::record('refund.uncertain', $id);

                return;
            }
            $r = self::refundRow($id)->first();
        }
        if (! $r->refund_ref) {
            $matches = array_values(array_filter($this->gateway->refunds($p->payment_ref), fn ($item) => ($item['receipt'] ?? null) === $r->receipt));
            if (count($matches) !== 1) {
                self::refundRow($id)->whereNull('refund_ref')->update(['status' => 'review']);

                return;
            }
            $r->refund_ref = $matches[0]['id'];
        }
        $remote = $this->gateway->fetchRefund($r->refund_ref);
        abort_unless($remote['id'] === $r->refund_ref && $remote['payment_id'] === $p->payment_ref && $remote['amount'] === $p->amount && $remote['currency'] === 'INR', 409);
        $status = in_array($remote['status'], ['pending', 'processed', 'failed']) ? $remote['status'] : 'review';
        self::refundRow($id)->whereNotIn('status', ['processed', 'failed'])->update(['status' => $status, 'refund_ref' => $r->refund_ref]);
    }

    public function reconcile(int $id): void
    {
        $p = self::row($id)->firstOrFail();
        if ($p->payment_ref) {
            return;
        }
        if (! $p->order_ref) {
            $matches = array_values(array_filter($this->gateway->findOrder($p->receipt), fn ($item) => $item['receipt'] === $p->receipt));
            if (count($matches) !== 1) {
                self::row($id)->whereNull('order_ref')->update(['status' => 'review']);

                return;
            }
            $this->bind($p, $matches[0]);
            $p = self::row($id)->first();
        }
        foreach ($this->gateway->payments($p->order_ref) as $payment) {
            if ($payment['status'] === 'captured') {
                $this->capture($p, $payment['id']);
            }
        }
    }

    public function inbox(int $id): void
    {
        $q = DB::table('inbox')->where('id', $id);
        $event = $q->firstOrFail();
        if ($event->status === 'processed') {
            return;
        }
        try {
            if ($event->refund_ref) {
                $p = DB::table('payments')->where('payment_ref', $event->payment_ref)->firstOrFail();
                $this->syncRefund($p->booking_id);
                abort_unless(self::refundRow($p->booking_id)->value('refund_ref') === $event->refund_ref, 409);
            } else {
                $p = DB::table('payments')->where('order_ref', $event->order_ref)->firstOrFail();
                $confirmed = $this->capture($p, $event->payment_ref);
                if (! $confirmed && $event->kind === 'payment.captured' && ! self::row($p->booking_id)->value('payment_ref')) {
                    abort(409);
                }
            }
            $q->update(['status' => 'processed', 'reason' => null]);
        } catch (\Throwable $e) {
            $q->where('status','!=','processed')->update(['status' => 'review', 'reason' => class_basename($e)]);
        }
    }
}
