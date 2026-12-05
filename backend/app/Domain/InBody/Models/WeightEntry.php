<?php

namespace App\Domain\InBody\Models;

use App\Domain\Clients\Models\Client;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeightEntry extends Model
{
    protected $fillable = ['client_id', 'weight_kg', 'recorded_on', 'source', 'inbody_scan_id', 'note'];

    protected function casts(): array
    {
        return ['recorded_on' => 'date'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function inbodyScan(): BelongsTo
    {
        return $this->belongsTo(InBodyScan::class);
    }
}
