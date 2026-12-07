<?php

namespace App\Domain\Care\Models;

use Illuminate\Database\Eloquent\Model;

class SessionRequest extends Model
{
    protected $fillable = [
        'client_id', 'treatment', 'when', 'preferred_date', 'time_pref', 'note',
        'status', 'clinic_session_id', 'handled_by_staff_id', 'handled_at',
    ];

    protected function casts(): array
    {
        return ['preferred_date' => 'date', 'handled_at' => 'datetime'];
    }

    public const WHEN = ['asap' => 'هرچه زودتر', 'this_week' => 'همین هفته', 'next_week' => 'هفتهٔ بعد', 'date' => 'تاریخ مشخص'];

    public const TIME = ['morning' => 'صبح', 'noon' => 'ظهر', 'evening' => 'عصر', 'any' => 'فرقی نمی‌کند'];

    public function toCard(): array
    {
        return [
            'id' => $this->id,
            'treatment' => $this->treatment,
            'when' => $this->when,
            'when_text' => self::WHEN[$this->when] ?? $this->when,
            'preferred_date' => $this->preferred_date?->toDateString(),
            'time_pref' => $this->time_pref,
            'time_text' => self::TIME[$this->time_pref] ?? $this->time_pref,
            'note' => $this->note,
            'status' => $this->status,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
