<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Event extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['published' => 'boolean'];
    }

    public function open(): bool
    {
        return $this->published && $this->opens_at <= now()->toDateTimeString() && now()->toDateTimeString() < $this->closes_at;
    }
}
