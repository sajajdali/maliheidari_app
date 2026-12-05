<?php

namespace App\Domain\Logging\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Programs\Models\Program;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailySummary extends Model
{
    protected $fillable = [
        'client_id', 'program_id', 'day', 'kcal_target', 'kcal_consumed',
        'carbs_g', 'protein_g', 'fat_g', 'fiber_g',
        'meals_expected', 'meals_logged', 'meals_missed', 'status',
    ];

    protected function casts(): array
    {
        return ['day' => 'date'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }
}
