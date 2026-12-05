<?php

namespace App\Domain\Clients\Models;

use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    protected $fillable = ['set', 'section', 'position', 'code', 'label', 'type', 'options', 'is_active'];

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
