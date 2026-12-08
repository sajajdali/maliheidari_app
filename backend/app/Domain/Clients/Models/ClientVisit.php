<?php

namespace App\Domain\Clients\Models;

use App\Domain\InBody\Models\InBodyScan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientVisit extends Model
{
    protected $fillable = [
        'client_id', 'kind', 'inbody_scan_id', 'staff_id', 'visited_on', 'weight_kg',
        'bmr_kcal', 'maintenance_kcal', 'daily_kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g', 'data',
    ];

    protected function casts(): array
    {
        return ['visited_on' => 'date', 'data' => 'array', 'weight_kg' => 'float'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function inbodyScan(): BelongsTo
    {
        return $this->belongsTo(InBodyScan::class);
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'inbody_scan_id' => $this->inbody_scan_id,
            'visited_on' => $this->visited_on?->toDateString(),
            'created_at' => $this->created_at?->toIso8601String(),
            'weight_kg' => $this->weight_kg,
            'bmr_kcal' => $this->bmr_kcal,
            'daily_kcal' => $this->daily_kcal,
            'protein_g' => $this->protein_g,
            'carbs_g' => $this->carbs_g,
            'fat_g' => $this->fat_g,
            'fiber_g' => $this->fiber_g,
            'edited' => (bool) ($this->data['edited'] ?? false),
        ];
    }
}
