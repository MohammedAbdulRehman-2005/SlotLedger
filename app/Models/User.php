<?php

declare(strict_types=1);

namespace App\Models;

class User extends \Illuminate\Foundation\Auth\User
{
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'organizer_requested_at'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'suspended' => 'boolean'];
    }
}
