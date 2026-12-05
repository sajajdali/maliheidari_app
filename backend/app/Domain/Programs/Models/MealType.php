<?php

namespace App\Domain\Programs\Models;

use Illuminate\Database\Eloquent\Model;

class MealType extends Model
{
    protected $fillable = ['slug', 'name', 'window_start', 'window_end', 'remind_after_min', 'position', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
