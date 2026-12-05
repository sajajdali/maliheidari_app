<?php

namespace App\Domain\Programs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DietTemplate extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'description', 'is_high_protein', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_high_protein' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function meals(): HasMany
    {
        return $this->hasMany(DietTemplateMeal::class)->orderBy('position');
    }

    public function programs(): HasMany
    {
        return $this->hasMany(Program::class);
    }
}
