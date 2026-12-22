<?php

namespace App\Domain\Messaging\Models;

use Illuminate\Database\Eloquent\Model;

class StaffPushSubscription extends Model
{
    protected $fillable = [
        'staff_id', 'endpoint', 'endpoint_hash', 'public_key', 'auth_token', 'content_encoding',
        'user_agent', 'last_success_at', 'failures',
    ];

    protected function casts(): array
    {
        return ['last_success_at' => 'datetime'];
    }
}
