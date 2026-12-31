<?php

declare(strict_types=1);

namespace App;

use Razorpay\Api\Api;
use Razorpay\Api\Request;

class Razorpay
{
    public function configured(): bool
    {
        return preg_match('/^rzp_test_[a-zA-Z0-9]+$/D', (string) config('ledger.key')) === 1 && filled(config('ledger.secret'));
    }

    private function api(): Api
    {
        abort_unless($this->configured(), 503, 'Razorpay test payments are not configured.');

        return new Api(config('ledger.key'), config('ledger.secret'));
    }

    public function create(object $p): array
    {
        return $this->api()->order->create(['receipt' => $p->receipt, 'amount' => $p->amount, 'currency' => 'INR'])->toArray();
    }

    public function findOrder(string $receipt): array
    {
        return $this->api()->order->all(compact('receipt'))->toArray()['items'];
    }

    public function payments(string $order): array
    {
        return $this->api()->order->fetch($order)->payments()->toArray()['items'];
    }

    public function payment(string $ref): array
    {
        return $this->api()->payment->fetch($ref)->toArray();
    }

    public function refund(object $p, string $receipt): array
    {
        $api = $this->api();
        $payment = $api->payment->fetch($p->payment_ref);
        $api->setHeader('X-Refund-Idempotency', $receipt);
        try {
            return $payment->refund(['amount' => $p->amount, 'receipt' => $receipt, 'speed' => 'normal'])->toArray();
        } finally {
            Request::removeHeader('X-Refund-Idempotency');
        }
    }

    public function refunds(string $payment): array
    {
        return $this->api()->payment->fetch($payment)->fetchMultipleRefund()->toArray()['items'];
    }

    public function fetchRefund(string $id): array
    {
        return $this->api()->refund->fetch($id)->toArray();
    }

    public function verify(string $order, string $payment, string $signature): void
    {
        abort_unless($this->configured() && hash_equals(hash_hmac('sha256', "$order|$payment", config('ledger.secret')), $signature), 403, 'Invalid payment signature.');
    }

    public function webhook(string $raw, string $signature): void
    {
        $key = config('ledger.hook');
        abort_unless($this->configured() && filled($key) && $key !== config('ledger.secret') && hash_equals(hash_hmac('sha256', $raw, $key), $signature), 403, 'Invalid webhook signature.');
    }
}
