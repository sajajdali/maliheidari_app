<?php

namespace App\Domain\Care\Models;

use App\Domain\Clients\Models\Client;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClinicSession extends Model
{
    protected $table = 'clinic_sessions';

    protected $fillable = [
        'client_id', 'treatment', 'area', 'weight_kg', 'scheduled_at', 'status', 'note',
        'created_by_staff_id', 'reminded_at',
    ];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'reminded_at' => 'datetime', 'weight_kg' => 'float'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** API shape shared by client app and panel (times in clinic timezone). */
    public function toCard(): array
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $at = $this->scheduled_at->copy()->setTimezone($tz);

        return [
            'id' => $this->id,
            'treatment' => $this->treatment,
            'area' => $this->area,
            'scheduled_at' => $at->toIso8601String(),
            'date' => $at->toDateString(),
            'time' => $at->format('H:i'),
            'status' => $this->status,
            'note' => $this->note,
            'weight_kg' => $this->weight_kg,
        ];
    }
}
