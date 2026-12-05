<?php

namespace App\Domain\Clients\Models;

use Illuminate\Database\Eloquent\Model;

class ClientFormField extends Model
{
    protected $primaryKey = 'field_key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['field_key', 'label', 'is_visible', 'is_required', 'position'];

    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
            'is_required' => 'boolean',
        ];
    }
}
