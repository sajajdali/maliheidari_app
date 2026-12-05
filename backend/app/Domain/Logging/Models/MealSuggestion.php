<?php

namespace App\Domain\Logging\Models;

use Illuminate\Database\Eloquent\Model;

/** Phase 2 preparation model — intentionally unused in Phase 1. */
class MealSuggestion extends Model
{
    protected $fillable = [
        'program_id', 'program_meal_id', 'day', 'title', 'items',
        'kcal', 'carbs_g', 'protein_g', 'fat_g', 'fiber_g',
    ];

    protected function casts(): array
    {
        return [
            'day' => 'date',
            'items' => 'array',
        ];
    }
}
