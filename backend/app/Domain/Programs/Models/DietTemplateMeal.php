<?php

namespace App\Domain\Programs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DietTemplateMeal extends Model
{
    protected $fillable = ['diet_template_id', 'meal_type_id', 'position', 'kcal_share_pct'];

    public function dietTemplate(): BelongsTo
    {
        return $this->belongsTo(DietTemplate::class);
    }

    public function mealType(): BelongsTo
    {
        return $this->belongsTo(MealType::class);
    }
}
