<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class StubSmsClient implements SmsClientInterface
{
    public function sendPattern(string $mobile, string $templateName, array $params): array
    {
        $normalized = ShsmsClient::normalizeMobile($mobile) ?? $mobile;
        $id = 'stub_'.Str::lower(Str::random(10));
        $payload = [
            'receptor' => $normalized,
            'template' => $templateName,
            'param' => array_values(array_map(fn ($v) => (string) ($v ?? ''), $params)),
        ];

        Log::info('[SMS:stub] pattern dispatched', [
            'payload' => $payload,
            'provider_id' => $id,
        ]);

        return [
            'ok' => true,
            'provider' => 'stub',
            'provider_id' => $id,
            'http_status' => 200,
            'is_sandbox' => true,
            'request_payload' => $payload,
            'error' => null,
        ];
    }

    public function checkDelivery(string $providerId): array
    {
        return ['status' => 'delivered'];
    }

    public function providerName(): string
    {
        return 'stub';
    }
}
