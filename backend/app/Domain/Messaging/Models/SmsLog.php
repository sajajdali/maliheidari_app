<?php

namespace App\Domain\Messaging\Models;

use App\Domain\Clients\Models\Client;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SmsLog extends Model
{
    protected $fillable = [
        'client_id', 'mobile', 'provider', 'sms_template_id', 'template_name',
        'params', 'request_payload', 'segments', 'cost_toman',
        'status', 'is_sandbox', 'provider_id', 'http_status',
        'error', 'held_until', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'params' => 'array',
            'request_payload' => 'array',
            'is_sandbox' => 'boolean',
            'held_until' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(SmsTemplate::class, 'sms_template_id');
    }
}
