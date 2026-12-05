<?php

namespace App\Domain\Messaging\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactRequest extends Model
{
    protected $fillable = [
        'type',
        'source',
        'client_id',
        'mobile',
        'phone_tapped',
        'phone_label',
        'status',
        'ip',
        'user_agent',
        'seen_at',
        'seen_by_staff_id',
    ];

    protected function casts(): array
    {
        return [
            'seen_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function seenBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'seen_by_staff_id');
    }
}
