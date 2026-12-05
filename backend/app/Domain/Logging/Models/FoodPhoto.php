<?php

namespace App\Domain\Logging\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodPhoto extends Model
{
    protected $fillable = ['food_log_id', 'image_path', 'width', 'height', 'size_bytes'];

    public function foodLog(): BelongsTo
    {
        return $this->belongsTo(FoodLog::class);
    }
}
