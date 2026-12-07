<?php

namespace App\Domain\Care\Models;

use Illuminate\Database\Eloquent\Model;

class BodyMeasurement extends Model
{
    protected $fillable = ['client_id', 'measured_on', 'area', 'value_cm', 'staff_id'];

    protected function casts(): array
    {
        return ['measured_on' => 'date', 'value_cm' => 'float'];
    }
}
