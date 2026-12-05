<?php

namespace App\Domain\Auth\Models;

use Illuminate\Database\Eloquent\Model;

class OtpCode extends Model
{
    protected $fillable = ['mobile', 'code_hash', 'code_display', 'expires_at', 'attempts', 'used_at', 'ip'];

    protected $hidden = ['code_hash', 'code_display'];

    protected function casts(): array
    {
        return [
            'code_display' => 'encrypted',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
