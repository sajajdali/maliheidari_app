<?php

namespace App\Domain\Messaging\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $fillable = [
        'client_id', 'status', 'closed_by_staff_id', 'closed_at',
        'last_message_at', 'unread_staff', 'unread_client',
    ];

    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'closed_by_staff_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class)->orderBy('created_at')->orderBy('id');
    }
}
