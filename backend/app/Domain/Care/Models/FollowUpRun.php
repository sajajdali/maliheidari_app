<?php

namespace App\Domain\Care\Models;

use Illuminate\Database\Eloquent\Model;

class FollowUpRun extends Model
{
    protected $fillable = ['client_id', 'kind', 'run_key', 'title', 'response', 'response_note', 'responded_at'];

    protected function casts(): array
    {
        return ['responded_at' => 'datetime'];
    }
}
