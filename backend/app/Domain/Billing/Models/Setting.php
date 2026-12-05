<?php

namespace App\Domain\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value', 'is_encrypted', 'updated_by_staff_id'];

    protected function casts(): array
    {
        return ['is_encrypted' => 'boolean'];
    }

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $row = static::query()->find($key);
        if (! $row || $row->value === null) {
            return $default;
        }

        $raw = $row->is_encrypted ? Crypt::decryptString($row->value) : $row->value;
        $decoded = json_decode($raw, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $raw;
    }

    public static function setValue(string $key, mixed $value, bool $encrypt = false, ?int $staffId = null): self
    {
        $serialized = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);
        $stored = $encrypt && $serialized !== '' ? Crypt::encryptString($serialized) : $serialized;

        return static::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => $stored,
                'is_encrypted' => $encrypt,
                'updated_by_staff_id' => $staffId,
            ]
        );
    }

    public static function hasSecret(string $key): bool
    {
        $row = static::query()->find($key);

        return $row !== null && $row->value !== null && $row->value !== '';
    }
}
