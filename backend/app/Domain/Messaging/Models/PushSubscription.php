<?php

namespace App\Domain\Messaging\Models;

use App\Domain\Clients\Models\Client;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One browser / installed-app instance of a client that accepted notifications. */
class PushSubscription extends Model
{
    protected $fillable = [
        'client_id', 'endpoint', 'endpoint_hash', 'public_key', 'auth_token', 'content_encoding',
        'platform', 'browser', 'user_agent', 'standalone',
        'last_success_at', 'last_failure_at', 'failures', 'last_error',
    ];

    protected $hidden = ['endpoint', 'endpoint_hash', 'public_key', 'auth_token'];

    protected function casts(): array
    {
        return [
            'standalone' => 'boolean',
            'last_success_at' => 'datetime',
            'last_failure_at' => 'datetime',
        ];
    }

    public static function hashEndpoint(string $endpoint): string
    {
        return hash('sha256', trim($endpoint));
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** Human label for the panel: «آیفون · اپ نصب‌شده» */
    public function deviceLabel(): string
    {
        $platform = match ($this->platform) {
            'android' => 'اندروید',
            'ios' => 'آیفون',
            'desktop' => 'کامپیوتر',
            default => 'دستگاه دیگر',
        };

        return $platform.($this->browser ? ' · '.$this->browser : '').($this->standalone ? ' · اپ نصب‌شده' : '');
    }
}
