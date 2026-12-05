<?php

namespace App\Domain\Logging\Models;

use App\Domain\Clients\Models\Client;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRequest extends Model
{
    protected $fillable = [
        'client_id', 'kind', 'subject_type', 'subject_id', 'provider', 'model',
        'prompt_version', 'tokens_in', 'cached_tokens_in', 'tokens_out',
        'input_cost_usd', 'output_cost_usd', 'cost_usd',
        'duration_ms', 'status', 'is_simulated', 'error', 'raw_response',
    ];

    protected function casts(): array
    {
        return [
            'raw_response' => 'array',
            'is_simulated' => 'boolean',
            'input_cost_usd' => 'decimal:8',
            'output_cost_usd' => 'decimal:8',
            'cost_usd' => 'decimal:8',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
