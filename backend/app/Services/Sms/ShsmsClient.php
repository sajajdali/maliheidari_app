<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * SHSMS (shsms.ir) client implemented strictly per shsms-setup-guide.md:
 * - HTTP GET to https://shsms.ir/api/v1/sendms
 * - Headers: Authorization: Bearer <token>, Accept: application/json
 * - Query params: receptor (09XXXXXXXXX), template, param[0], param[1], ...
 * - NO sender query parameter
 * - Explicit connectTimeout(5) and timeout(15)
 * - Preserves empty strings in positional param[] so indices never shift
 */
class ShsmsClient implements SmsClientInterface
{
    public function __construct(
        private readonly string $apiToken,
        private readonly string $endpoint = 'https://shsms.ir/api/v1/sendms',
        private readonly bool $sandbox = false,
    ) {}

    /**
     * Normalize Persian/Arabic digits and +98/0098/98 prefixes to Latin 09XXXXXXXXX.
     * Returns null for masked (e.g. ***) or invalid mobile numbers.
     */
    public static function normalizeMobile(string $input): ?string
    {
        $clean = trim($input);
        if ($clean === '' || str_contains($clean, '*')) {
            return null;
        }

        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $latin = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        $clean = str_replace($persian, $latin, $clean);
        $clean = str_replace($arabic, $latin, $clean);
        $clean = preg_replace('/[\s\-\(\)\+]+/', '', $clean) ?? '';

        if (! preg_match('/^\d+$/', $clean)) {
            return null;
        }

        if (str_starts_with($clean, '0098')) {
            $clean = '0'.substr($clean, 4);
        } elseif (str_starts_with($clean, '98') && strlen($clean) === 12) {
            $clean = '0'.substr($clean, 2);
        } elseif (str_starts_with($clean, '9') && strlen($clean) === 10) {
            $clean = '0'.$clean;
        }

        return preg_match('/^09\d{9}$/', $clean) ? $clean : null;
    }

    /**
     * Strip invisible Bidi isolate characters (U+2066..U+2069) per shsms-setup-guide.md.
     */
    public static function stripBidiIsolates(string $text): string
    {
        return str_replace(["\u{2066}", "\u{2067}", "\u{2068}", "\u{2069}"], '', $text);
    }

    /**
     * Calculate exact SMS segment count (Persian/Unicode UCS-2: 70 / 67; ASCII GSM-7: 160 / 153).
     */
    public static function estimateSegments(string $text): int
    {
        $clean = self::stripBidiIsolates(trim($text));
        if ($clean === '') {
            return 1;
        }

        $isAscii = preg_match('/^[\x20-\x7E\r\n]*$/', $clean) === 1;
        $length = mb_strlen($clean, 'UTF-8');

        if ($isAscii) {
            return $length <= 160 ? 1 : (int) ceil($length / 153);
        }

        return $length <= 70 ? 1 : (int) ceil($length / 67);
    }

    public function sendPattern(string $mobile, string $templateName, array $params): array
    {
        $normalized = self::normalizeMobile($mobile);
        if ($normalized === null) {
            return [
                'ok' => false,
                'provider' => 'shsms',
                'provider_id' => null,
                'http_status' => null,
                'is_sandbox' => $this->sandbox,
                'request_payload' => ['receptor' => $mobile, 'template' => $templateName],
                'error' => 'invalid_mobile_number',
            ];
        }

        $template = trim(self::stripBidiIsolates($templateName));
        if ($template === '') {
            return [
                'ok' => false,
                'provider' => 'shsms',
                'provider_id' => null,
                'http_status' => null,
                'is_sandbox' => $this->sandbox,
                'request_payload' => ['receptor' => $normalized, 'template' => $templateName],
                'error' => 'missing_template_name',
            ];
        }

        // Positional string array preserving empty strings in place
        $positional = [];
        foreach (array_values($params) as $value) {
            $positional[] = self::stripBidiIsolates((string) ($value ?? ''));
        }

        $query = [
            'receptor' => $normalized,
            'template' => $template,
            'param' => $positional,
        ];

        if ($this->sandbox) {
            $id = 'shsms_sandbox_'.Str::lower(Str::random(10));
            Log::info('[SHSMS:sandbox] GET sendms simulated', [
                'endpoint' => $this->endpoint,
                'query' => $query,
                'provider_id' => $id,
            ]);

            return [
                'ok' => true,
                'provider' => 'shsms',
                'provider_id' => $id,
                'http_status' => 200,
                'is_sandbox' => true,
                'request_payload' => $query,
                'error' => null,
            ];
        }

        if (trim($this->apiToken) === '') {
            return [
                'ok' => false,
                'provider' => 'shsms',
                'provider_id' => null,
                'http_status' => null,
                'is_sandbox' => false,
                'request_payload' => $query,
                'error' => 'missing_shsms_api_token',
            ];
        }

        try {
            $response = Http::connectTimeout(5)
                ->timeout(15)
                ->withToken(trim($this->apiToken))
                ->acceptJson()
                ->get($this->endpoint, $query)
                ->throw();

            $json = $response->json();
            $providerId = is_array($json)
                ? (string) ($json['message_id'] ?? $json['id'] ?? $json['data']['message_id'] ?? $json['data']['id'] ?? ('shsms_'.Str::lower(Str::random(8))))
                : 'shsms_'.Str::lower(Str::random(8));

            return [
                'ok' => true,
                'provider' => 'shsms',
                'provider_id' => $providerId,
                'http_status' => $response->status(),
                'is_sandbox' => false,
                'request_payload' => $query,
                'error' => null,
            ];
        } catch (RequestException $e) {
            $status = $e->response?->status();
            $body = $e->response?->body();
            Log::warning('[SHSMS] HTTP request failed', [
                'endpoint' => $this->endpoint,
                'receptor' => $normalized,
                'template' => $template,
                'status' => $status,
                'body' => $body,
            ]);

            return [
                'ok' => false,
                'provider' => 'shsms',
                'provider_id' => null,
                'http_status' => $status,
                'is_sandbox' => false,
                'request_payload' => $query,
                'error' => 'shsms_http_'.($status ?? 'error').': '.Str::limit((string) ($body ?: $e->getMessage()), 240),
            ];
        } catch (Throwable $e) {
            Log::warning('[SHSMS] transport error', [
                'endpoint' => $this->endpoint,
                'receptor' => $normalized,
                'template' => $template,
                'error' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'provider' => 'shsms',
                'provider_id' => null,
                'http_status' => null,
                'is_sandbox' => false,
                'request_payload' => $query,
                'error' => Str::limit($e->getMessage(), 240),
            ];
        }
    }

    public function checkDelivery(string $providerId): array
    {
        return ['status' => 'sent'];
    }

    public function providerName(): string
    {
        return 'shsms';
    }
}
