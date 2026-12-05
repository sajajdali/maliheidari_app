<?php

namespace App\Domain\Programs\Models;

use App\Domain\Logging\Models\FoodLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgramMeal extends Model
{
    protected $fillable = [
        'program_id', 'meal_type_id', 'name', 'position',
        'kcal_share_pct', 'kcal_target', 'window_start', 'window_end',
    ];

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function mealType(): BelongsTo
    {
        return $this->belongsTo(MealType::class);
    }

    public function foodLogs(): HasMany
    {
        return $this->hasMany(FoodLog::class);
    }
}
