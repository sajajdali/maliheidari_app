<?php

namespace App\Domain\Logging\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\Programs\Models\Program;
use App\Domain\Programs\Models\ProgramMeal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FoodLog extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'client_id', 'program_id', 'program_meal_id', 'suggestion_id',
        'day', 'title', 'method', 'status',
        'total_kcal', 'carbs_g', 'protein_g', 'fat_g', 'fiber_g',
        'raw_input', 'ai_recommendation', 'is_estimate', 'logged_at',
    ];

    protected function casts(): array
    {
        return [
            'day' => 'date',
            'is_estimate' => 'boolean',
            'logged_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function programMeal(): BelongsTo
    {
        return $this->belongsTo(ProgramMeal::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(FoodLogItem::class)->orderBy('position');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(FoodPhoto::class);
    }
}
