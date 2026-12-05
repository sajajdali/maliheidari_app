<?php

namespace App\Services\AI;

/**
 * Exact OpenAI API token pricing in USD per 1,000,000 tokens.
 */
final class OpenAiPricing
{
    /**
     * @var array<string, array{label:string, input:float, cached_input:float, output:float}>
     */
    public const MODELS = [
        'gpt-4o-mini' => [
            'label' => 'GPT-4o mini (سریع و اقتصادی)',
            'input' => 0.15,
            'cached_input' => 0.075,
            'output' => 0.60,
        ],
        'gpt-4o' => [
            'label' => 'GPT-4o (دقت بالا برای Vision و InBody)',
            'input' => 2.50,
            'cached_input' => 1.25,
            'output' => 10.00,
        ],
        'gpt-4.1-mini' => [
            'label' => 'GPT-4.1 mini (متعادل و جدید)',
            'input' => 0.40,
            'cached_input' => 0.10,
            'output' => 1.60,
        ],
        'gpt-4.1-nano' => [
            'label' => 'GPT-4.1 nano (فوق‌اقتصادی)',
            'input' => 0.10,
            'cached_input' => 0.025,
            'output' => 0.40,
        ],
        'gpt-4.1' => [
            'label' => 'GPT-4.1 (حداکثر دقت تحلیلی)',
            'input' => 2.00,
            'cached_input' => 0.50,
            'output' => 8.00,
        ],
        'o4-mini' => [
            'label' => 'o4-mini (استدلالی)',
            'input' => 1.10,
            'cached_input' => 0.275,
            'output' => 4.40,
        ],
    ];

    /**
     * Resolve pricing rates for a model name (supports dated snapshot IDs like gpt-4o-mini-2024-07-18).
     *
     * @return array{label:string, input:float, cached_input:float, output:float}
     */
    public static function ratesFor(string $model): array
    {
        $normalized = strtolower(trim($model));
        if (isset(self::MODELS[$normalized])) {
            return self::MODELS[$normalized];
        }

        // Match longest prefix first so gpt-4o-mini-2024-07-18 matches gpt-4o-mini before gpt-4o
        $keys = array_keys(self::MODELS);
        usort($keys, fn (string $a, string $b) => strlen($b) <=> strlen($a));

        foreach ($keys as $key) {
            if (str_starts_with($normalized, $key)) {
                return self::MODELS[$key];
            }
        }

        return self::MODELS['gpt-4o-mini'];
    }

    /**
     * Calculate exact USD cost breakdown from token counts.
     *
     * @return array{input_cost_usd:string, output_cost_usd:string, cost_usd:string}
     */
    public static function calculate(string $model, int $tokensIn, int $tokensOut, int $cachedTokensIn = 0): array
    {
        $rates = self::ratesFor($model);

        $safeIn = max(0, $tokensIn);
        $safeCached = min($safeIn, max(0, $cachedTokensIn));
        $uncachedIn = $safeIn - $safeCached;
        $safeOut = max(0, $tokensOut);

        $inputCost = ($uncachedIn / 1_000_000) * $rates['input']
            + ($safeCached / 1_000_000) * $rates['cached_input'];
        $outputCost = ($safeOut / 1_000_000) * $rates['output'];
        $totalCost = $inputCost + $outputCost;

        return [
            'input_cost_usd' => number_format($inputCost, 8, '.', ''),
            'output_cost_usd' => number_format($outputCost, 8, '.', ''),
            'cost_usd' => number_format($totalCost, 8, '.', ''),
        ];
    }

    /**
     * @return array<int, array{id:string, label:string, input_per_1m_usd:float, cached_input_per_1m_usd:float, output_per_1m_usd:float}>
     */
    public static function catalog(): array
    {
        $list = [];
        foreach (self::MODELS as $id => $r) {
            $list[] = [
                'id' => $id,
                'label' => $r['label'],
                'input_per_1m_usd' => $r['input'],
                'cached_input_per_1m_usd' => $r['cached_input'],
                'output_per_1m_usd' => $r['output'],
            ];
        }

        return $list;
    }
}
