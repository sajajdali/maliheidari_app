<?php

namespace App\Domain\Messaging\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InboxMessage extends Model
{
    protected $fillable = [
        'client_id', 'kind', 'title', 'body', 'action_url',
        'show_as_popup', 'popup_seen_at', 'read_at',
        'auto_rule_id', 'broadcast_id', 'sent_by_staff_id',
    ];

    protected function casts(): array
    {
        return [
            'show_as_popup' => 'boolean',
            'popup_seen_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function autoRule(): BelongsTo
    {
        return $this->belongsTo(AutoRule::class);
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'sent_by_staff_id');
    }
}
