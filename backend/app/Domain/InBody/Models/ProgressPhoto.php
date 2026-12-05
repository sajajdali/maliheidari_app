<?php

namespace App\Domain\InBody\Models;

use App\Domain\Clients\Models\Client;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProgressPhoto extends Model
{
    use SoftDeletes;

    protected $fillable = ['client_id', 'image_path', 'angle', 'taken_on', 'weight_kg', 'uploaded_by'];

    protected function casts(): array
    {
        return ['taken_on' => 'date'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
