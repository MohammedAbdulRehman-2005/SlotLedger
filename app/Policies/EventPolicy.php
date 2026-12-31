<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function create(User $user): bool
    {
        return ! $user->suspended && $user->role === 'organizer';
    }

    public function manage(User $user, Event $event): bool
    {
        return $this->create($user) && $event->user_id === $user->id;
    }
}
