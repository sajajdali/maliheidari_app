<?php

namespace App\Services\AI;

use App\Domain\Billing\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class OpenAiClient implements AiClientInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl = 'https://api.openai.com/v1',
        private readonly ?string $socksProxyUrl = null,
    ) {}

    public function analyzeFood(array $payload): array
    {
        $systemPrompt = trim((string) (file_get_contents(__DIR__.'/prompts/food.v1.md') ?: ''));
        $custom = trim((string) Setting::getValue('ai.base_prompt', ''));
        if ($custom !== '') {
            $systemPrompt .= "\n".$custom;
        }
        $systemPrompt .= "\nپاسخ را فقط به صورت یک آبجکت JSON معتبر برگردان.";

        $userText = "وعده: {$payload['meal_name']}\n"
            ."نام غذا: {$payload['title']}\n"
            .'توضیح: '.($payload['raw_input'] ?? '')."\n"
            ."کالری باقی‌مانده امروز: {$payload['remaining_kcal']}"
            .(($payload['mode'] ?? 'suggest') === 'eaten'
                ? "\nحالت: مراجع این غذا را «خورده است». amount و unit هر قلم را دقیقاً از متن مراجع بردار (مثلاً «۵ عدد خرما» → amount=5, unit=عدد) و کالری و درشت‌مغذی همان مقدار را حساب کن؛ مقدار را کم یا زیاد نکن. اگر مقداری ننوشته، یک واحد معمول در نظر بگیر."
                : "\nحالت: مراجع می‌خواهد بداند «چقدر بخورد». برای هر قلم مقدار مناسب را با توجه به کالری باقی‌مانده پیشنهاد بده.");

        $userContent = $this->buildUserContent($userText, $payload['image_path'] ?? null);

        $res = $this->chatCompletion($systemPrompt, $userContent, 1400, 45);
        $parsed = $this->decodeJsonContent((string) ($res['choices'][0]['message']['content'] ?? '{}'));

        $usage = $res['usage'] ?? [];

        return [
            'title' => (string) ($parsed['title'] ?? $payload['title']),
            'is_estimate' => (bool) ($parsed['is_estimate'] ?? false),
            'recommendation' => (string) ($parsed['recommendation'] ?? ''),
            'items' => is_array($parsed['items'] ?? null) ? $parsed['items'] : [],
            'tokens_in' => (int) ($usage['prompt_tokens'] ?? 0),
            'cached_tokens_in' => (int) ($usage['prompt_tokens_details']['cached_tokens'] ?? 0),
            'tokens_out' => (int) ($usage['completion_tokens'] ?? 0),
            'model_used' => (string) ($res['model'] ?? $this->model),
            'raw' => $res,
        ];
    }

    public function extractInBody(array $payload): array
    {
        $systemPrompt = trim((string) (file_get_contents(__DIR__.'/prompts/inbody.v1.md') ?: ''));
        $systemPrompt .= "\nپاسخ را فقط به صورت یک آبجکت JSON معتبر برگردان.";

        $userContent = $this->buildUserContent(
            'همه مقادیر برگه InBody موجود در این فایل (PDF یا تصویر) را با دقت استخراج کن و به فرمت JSON برگردان.',
            $payload['image_path'] ?? null,
        );

        $res = $this->chatCompletion($systemPrompt, $userContent, 2400, 75);
        $parsed = $this->decodeJsonContent((string) ($res['choices'][0]['message']['content'] ?? '{}'));

        $usage = $res['usage'] ?? [];

        return [
            'device_model' => (string) ($parsed['device_model'] ?? 'InBody'),
            'name_on_sheet' => $parsed['name_on_sheet'] ?? null,
            'scan_date' => (string) ($parsed['scan_date'] ?? now(config('services.clinic.timezone', 'Asia/Tehran'))->toDateString()),
            'scan_time' => $parsed['scan_time'] ?? null,
            'values' => is_array($parsed['values'] ?? null) ? $parsed['values'] : [],
            'ranges' => is_array($parsed['ranges'] ?? null) ? $parsed['ranges'] : [],
            'confidence' => is_array($parsed['confidence'] ?? null) ? $parsed['confidence'] : [],
            'tokens_in' => (int) ($usage['prompt_tokens'] ?? 0),
            'cached_tokens_in' => (int) ($usage['prompt_tokens_details']['cached_tokens'] ?? 0),
            'tokens_out' => (int) ($usage['completion_tokens'] ?? 0),
            'model_used' => (string) ($res['model'] ?? $this->model),
            'raw' => $res,
        ];
    }

    public function providerName(): string
    {
        return 'openai';
    }

    public function modelName(): string
    {
        return $this->model;
    }

    public function isSimulated(): bool
    {
        return false;
    }

    /**
     * Build OpenAI multimodal user content with proper MIME detection.
     * Supports both native PDF (`type: file`) or rasterized PNG fallback, and image (`image_url`).
     *
     * @return string|array<int, array<string, mixed>>
     */
    private function buildUserContent(string $text, ?string $filePath): string|array
    {
        if (! $filePath || ! Storage::disk('private')->exists($filePath)) {
            return $text;
        }

        $bytes = Storage::disk('private')->get($filePath);
        $mime = $this->detectMime($bytes, $filePath);

        if ($mime === 'application/pdf') {
            $pngBytes = $this->tryConvertPdfFirstPageToPng(Storage::disk('private')->path($filePath));
            if ($pngBytes !== null) {
                return [
                    ['type' => 'text', 'text' => $text],
                    [
                        'type' => 'image_url',
                        'image_url' => [
                            'url' => 'data:image/png;base64,'.base64_encode($pngBytes),
                            'detail' => 'high',
                        ],
                    ],
                ];
            }

            // Raw PDF yields poor OCR — refuse instead of guessing from a low-res PDF file.
            throw new \RuntimeException('PDF قابل تبدیل نیست، عکس برگه را بفرستید');
        }

        return [
            ['type' => 'text', 'text' => $text],
            [
                'type' => 'image_url',
                'image_url' => [
                    'url' => 'data:'.$mime.';base64,'.base64_encode($bytes),
                    'detail' => 'high',
                ],
            ],
        ];
    }

    private function detectMime(string $bytes, string $filePath): string
    {
        if (str_starts_with($bytes, '%PDF-')) {
            return 'application/pdf';
        }
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->buffer($bytes);
            if (is_string($detected) && in_array($detected, ['application/pdf', 'image/png', 'image/webp', 'image/jpeg', 'image/gif'], true)) {
                return $detected;
            }
        }
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        return match ($ext) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
    }

    private function tryConvertPdfFirstPageToPng(string $absolutePdfPath): ?string
    {
        // Try Imagick extension first if installed
        if (extension_loaded('imagick') && class_exists(\Imagick::class)) {
            try {
                $im = new \Imagick();
                $im->setResolution(200, 200);
                $im->readImage($absolutePdfPath.'[0]');
                $im->setImageFormat('png');
                $blob = $im->getImageBlob();
                $im->clear();
                $im->destroy();

                return $blob ?: null;
            } catch (\Throwable) {
                // Fallback below
            }
        }

        // Try pdftoppm (poppler-utils). Prefer configured absolute path, then common installs.
        $configured = trim((string) config('services.ai.pdftoppm_path', ''));
        $candidates = array_values(array_filter([
            $configured !== '' ? $configured : null,
            trim((string) @shell_exec('command -v pdftoppm 2>/dev/null')),
            '/opt/homebrew/bin/pdftoppm',
            '/usr/local/bin/pdftoppm',
            '/usr/bin/pdftoppm',
        ]));

        foreach ($candidates as $pdftoppm) {
            if (! is_executable($pdftoppm) && ! is_file($pdftoppm)) {
                continue;
            }
            $tmpPrefix = sys_get_temp_dir().'/inbody_'.uniqid('', true);
            @exec(escapeshellarg($pdftoppm).' -png -r 200 -f 1 -l 1 '.escapeshellarg($absolutePdfPath).' '.escapeshellarg($tmpPrefix).' 2>/dev/null');
            $outFile = $tmpPrefix.'-1.png';
            if (is_file($outFile)) {
                $data = @file_get_contents($outFile);
                @unlink($outFile);

                return $data !== false ? $data : null;
            }
        }

        return null;
    }

    private function usesCompletionTokensParam(): bool
    {
        $m = strtolower($this->model);

        return str_starts_with($m, 'gpt-5')
            || str_starts_with($m, 'o1')
            || str_starts_with($m, 'o3')
            || str_starts_with($m, 'o4');
    }

    /**
     * @param  string|array<int, array<string, mixed>>  $userContent
     * @return array<string, mixed>
     */
    private function chatCompletion(string $systemPrompt, string|array $userContent, int $maxTokens, int $timeoutSec): array
    {
        $endpoint = rtrim($this->baseUrl, '/').'/chat/completions';

        $pending = Http::connectTimeout(10)
            ->timeout($timeoutSec)
            ->withToken($this->apiKey)
            ->acceptJson();

        $proxy = $this->socksProxyUrl ?? AiSocksProxy::proxyUrl();
        if (is_string($proxy) && $proxy !== '') {
            $pending = $pending->withOptions(['proxy' => $proxy]);
        }

        $payload = [
            'model' => $this->model,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userContent],
            ],
        ];

        if ($this->usesCompletionTokensParam()) {
            $payload['max_completion_tokens'] = $maxTokens;
        } else {
            $payload['temperature'] = 0.1;
            $payload['max_tokens'] = $maxTokens;
        }

        return $pending
            ->post($endpoint, $payload)
            ->throw()
            ->json();
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJsonContent(string $text): array
    {
        $decoded = json_decode($text, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        if (preg_match('/\{[\s\S]*\}/', $text, $m)) {
            return json_decode($m[0], true) ?: [];
        }

        return [];
    }
}
