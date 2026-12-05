<?php

namespace App\Domain\Messaging\Models;

use App\Domain\Clients\Models\Client;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AutoRuleRun extends Model
{
    public $timestamps = false;

    protected $fillable = ['auto_rule_id', 'client_id', 'run_key', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AutoRule::class, 'auto_rule_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
