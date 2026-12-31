<?php

declare(strict_types=1);

namespace App\Http;

use App\Payments;
use App\Razorpay;
use App\Reconcile;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController
{
    public function order(int $id, Payments $payments): array
    {
        return $payments->order(BookingController::own($id));
    }

    public function verify(int $id, Request $r, Payments $payments): array
    {
        BookingController::own($id);
        $payments->verify($id, $r->validate(['razorpay_order_id' => 'required|string', 'razorpay_payment_id' => 'required|regex:/^pay_[a-zA-Z0-9]+$/D', 'razorpay_signature' => 'required|string|size:64']));

        return ['verified' => true];
    }

    public function hook(Request $r, Razorpay $gateway): object
    {
        $gateway->webhook($r->getContent(), (string) $r->header('X-Razorpay-Signature'));
        $ref = $r->header('X-Razorpay-Event-Id');
        $data = json_decode($r->getContent(), true);
        $kind = $data['event'] ?? '';
        abort_unless(is_string($ref) && preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $ref) && in_array($kind, ['payment.captured', 'payment.failed', 'refund.processed', 'refund.failed'], true), 422);
        $refund = str_starts_with($kind, 'refund.');
        $item = $data['payload'][$refund ? 'refund' : 'payment']['entity'] ?? [];
        $payment = $refund ? ($item['payment_id'] ?? '') : ($item['id'] ?? '');
        abort_unless(preg_match('/^pay_[a-zA-Z0-9]+$/D', $payment) && ($refund ? isset($item['id']) : isset($item['order_id'])), 422);
        DB::transaction(function () use ($kind, $ref, $item, $payment, $refund) {
            try {
                $id = DB::table('inbox')->insertGetId(['kind' => $kind, 'event_ref' => $ref, 'payment_ref' => $payment, 'order_ref' => $refund ? null : $item['order_id'], 'refund_ref' => $refund ? $item['id'] : null]);
            } catch (UniqueConstraintViolationException) {
                return;
            }
            Reconcile::dispatch('inbox', $id);
        }, 5);

        return response()->json(['accepted' => true],202);
    }
}
