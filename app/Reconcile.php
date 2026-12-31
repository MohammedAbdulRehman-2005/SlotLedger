<?php

declare(strict_types=1);

namespace App;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class Reconcile implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $kind, public int $id) {}

    public function handle(Payments $payments): void
    {
        try {
            match ($this->kind) {
                'inbox' => $payments->inbox($this->id),
                'refund' => $payments->syncRefund($this->id),
                'payment' => $payments->reconcile($this->id)
            };
        } catch (\Throwable $e) {
            Journal::record($this->kind.'.review', $this->id, ['error' => class_basename($e)]);
            throw new \RuntimeException('Provider reconciliation requires review');
        }
    }
}
