<?php

namespace App\Domain\Messaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AutoRule extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'title', 'condition_type', 'condition_params', 'filters',
        'frequency_cap', 'channel_app', 'channel_sms', 'app_body',
        'sms_template_id', 'is_active', 'last_run_at',
    ];

    protected function casts(): array
    {
        return [
            'condition_params' => 'array',
            'filters' => 'array',
            'channel_app' => 'boolean',
            'channel_sms' => 'boolean',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function smsTemplate(): BelongsTo
    {
        return $this->belongsTo(SmsTemplate::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AutoRuleRun::class);
    }
}
