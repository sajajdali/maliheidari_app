<?php

namespace App\Domain\Messaging\Models;

use App\Domain\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Broadcast extends Model
{
    protected $fillable = [
        'staff_id', 'channel', 'title', 'body', 'sms_template_id', 'filters', 'recipients_count',
    ];

    protected function casts(): array
    {
        return ['filters' => 'array'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function smsTemplate(): BelongsTo
    {
        return $this->belongsTo(SmsTemplate::class);
    }
}
