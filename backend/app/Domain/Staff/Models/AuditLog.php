<?php

namespace App\Domain\Staff\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'staff_id', 'action', 'subject_type', 'subject_id', 'before', 'after', 'ip', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public static function record(?Staff $staff, string $action, ?Model $subject = null, ?array $before = null, ?array $after = null, ?string $ip = null): self
    {
        return static::create([
            'staff_id' => $staff?->id,
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'before' => $before,
            'after' => $after,
            'ip' => $ip ?? request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
