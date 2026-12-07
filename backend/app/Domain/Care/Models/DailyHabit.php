<?php

namespace App\Domain\Care\Models;

use Illuminate\Database\Eloquent\Model;

class DailyHabit extends Model
{
    protected $fillable = [
        'client_id', 'day', 'water_glasses', 'water_target', 'walked', 'walk_answered_at',
        'report_text', 'report_tone', 'report_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'day' => 'date',
            'walked' => 'boolean',
            'walk_answered_at' => 'datetime',
            'report_sent_at' => 'datetime',
        ];
    }
}
