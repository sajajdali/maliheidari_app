<?php

namespace App\Domain\Messaging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SmsTemplate extends Model
{
    protected $fillable = ['provider_name', 'title', 'params_map', 'preview_text', 'status', 'is_system'];

    protected function casts(): array
    {
        return [
            'params_map' => 'array',
            'is_system' => 'boolean',
        ];
    }

    public function autoRules(): HasMany
    {
        return $this->hasMany(AutoRule::class);
    }
}
