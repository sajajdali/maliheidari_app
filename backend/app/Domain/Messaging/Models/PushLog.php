<?php

namespace App\Domain\Messaging\Models;

use Illuminate\Database\Eloquent\Model;

class PushLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'client_id', 'push_subscription_id', 'category', 'kind', 'title',
        'status', 'platform', 'error', 'duration_ms', 'created_at', 'nid', 'delivered_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
