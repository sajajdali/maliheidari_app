<?php

namespace App\Domain\Programs\Models;

use App\Domain\Billing\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Package extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name', 'duration_value', 'duration_unit', 'duration_days',
        'price_toman', 'discount_price_toman', 'is_popular', 'show_in_renew',
        'is_active', 'note', 'position',
    ];

    protected function casts(): array
    {
        return [
            'is_popular' => 'boolean',
            'show_in_renew' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getEffectivePriceAttribute(): int
    {
        return (int) ($this->discount_price_toman ?: $this->price_toman);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
