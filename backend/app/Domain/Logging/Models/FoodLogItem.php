<?php

namespace App\Domain\Logging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodLogItem extends Model
{
    protected $fillable = [
        'food_log_id', 'food_catalog_id', 'name', 'amount', 'unit', 'grams',
        'kcal', 'carbs_g', 'protein_g', 'fat_g', 'fiber_g', 'user_edited', 'position',
    ];

    protected function casts(): array
    {
        return ['user_edited' => 'boolean'];
    }

    public function foodLog(): BelongsTo
    {
        return $this->belongsTo(FoodLog::class);
    }

    public function catalog(): BelongsTo
    {
        return $this->belongsTo(FoodCatalog::class, 'food_catalog_id');
    }
}
