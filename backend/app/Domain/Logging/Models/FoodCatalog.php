<?php

namespace App\Domain\Logging\Models;

use Illuminate\Database\Eloquent\Model;

class FoodCatalog extends Model
{
    protected $table = 'food_catalog';

    protected $fillable = [
        'name', 'category', 'default_unit', 'grams_per_unit',
        'kcal_per_100g', 'carbs_per_100g', 'protein_per_100g', 'fat_per_100g', 'fiber_per_100g',
        'aliases',
    ];

    protected function casts(): array
    {
        return ['aliases' => 'array'];
    }
}
