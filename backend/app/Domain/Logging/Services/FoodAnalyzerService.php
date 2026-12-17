<?php

namespace App\Domain\Logging\Services;

use App\Domain\Logging\Models\AiRequest;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Logging\Models\FoodLogItem;
use App\Services\AI\AiManager;
use App\Services\AI\OpenAiPricing;
use Throwable;

class FoodAnalyzerService
{
    public function __construct(
        private readonly AiManager $ai,
    ) {}

    public function analyze(FoodLog $log, int $remainingKcal = 500): FoodLog
    {
        $log->loadMissing('programMeal', 'photos');
        $client = $this->ai->client('food');
        $started = microtime(true);

        try {
            // Strictly no PII (no name/mobile) sent to OpenAI.
            // The AI proxy sometimes exits in a refused region (403) or the model returns nothing:
            // retry a couple of times before giving up, so the client doesn't get a 0-calorie result.
            $payload = [
                'title' => $log->title,
                'raw_input' => $log->raw_input,
                'image_path' => $log->photos->first()?->image_path,
                'remaining_kcal' => max(0, $remainingKcal),
                'meal_name' => $log->programMeal?->name ?? 'وعده',
            ];
            $result = null;
            $lastError = null;
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                try {
                    $result = $client->analyzeFood($payload);
                    if (! empty($result['items'])) {
                        break;
                    }
                } catch (Throwable $e) {
                    $lastError = $e;
                }
                if ($attempt < 3 && ! $client->isSimulated()) {
                    usleep(1_200_000);
                }
            }
            if ($result === null) {
                throw $lastError ?? new \RuntimeException('food analysis failed');
            }
            if (empty($result['items'])) {
                throw new \RuntimeException('food analysis returned no items');
            }

            $log->items()->delete();
            $totalKcal = 0;
            $carbs = 0.0;
            $protein = 0.0;
            $fat = 0.0;
            $fiber = 0.0;

            foreach (array_values($result['items']) as $idx => $item) {
                $kcal = (float) ($item['kcal'] ?? 0);
                $c = (float) ($item['carbs_g'] ?? 0);
                $p = (float) ($item['protein_g'] ?? 0);
                $f = (float) ($item['fat_g'] ?? 0);
                $fi = (float) ($item['fiber_g'] ?? 0);

                FoodLogItem::create([
                    'food_log_id' => $log->id,
                    'food_catalog_id' => $item['food_catalog_id'] ?? null,
                    'name' => (string) ($item['name'] ?? 'ماده غذایی'),
                    'amount' => (float) ($item['amount'] ?? 1),
                    'unit' => (string) ($item['unit'] ?? 'گرم'),
                    'grams' => isset($item['grams']) ? (float) $item['grams'] : null,
                    'kcal' => round($kcal, 2),
                    'carbs_g' => round($c, 2),
                    'protein_g' => round($p, 2),
                    'fat_g' => round($f, 2),
                    'fiber_g' => round($fi, 2),
                    'user_edited' => false,
                    'position' => $idx + 1,
                ]);

                $totalKcal += $kcal;
                $carbs += $c;
                $protein += $p;
                $fat += $f;
                $fiber += $fi;
            }

            $log->update([
                'title' => $result['title'] ?: $log->title,
                'status' => 'ready',
                'total_kcal' => (int) round($totalKcal),
                'carbs_g' => round($carbs, 2),
                'protein_g' => round($protein, 2),
                'fat_g' => round($fat, 2),
                'fiber_g' => round($fiber, 2),
                'ai_recommendation' => $result['recommendation'] ?? null,
                'is_estimate' => (bool) ($result['is_estimate'] ?? false),
            ]);

            $modelUsed = (string) ($result['model_used'] ?? $client->modelName());
            $tokensIn = (int) ($result['tokens_in'] ?? 0);
            $cachedIn = (int) ($result['cached_tokens_in'] ?? 0);
            $tokensOut = (int) ($result['tokens_out'] ?? 0);
            $cost = OpenAiPricing::calculate($modelUsed, $tokensIn, $tokensOut, $cachedIn);

            AiRequest::create([
                'client_id' => $log->client_id,
                'kind' => $log->method === 'photo' ? 'food_photo' : 'food_text',
                'subject_type' => FoodLog::class,
                'subject_id' => $log->id,
                'provider' => $client->providerName(),
                'model' => $modelUsed,
                'prompt_version' => 'food.v1',
                'tokens_in' => $tokensIn,
                'cached_tokens_in' => $cachedIn,
                'tokens_out' => $tokensOut,
                'input_cost_usd' => $cost['input_cost_usd'],
                'output_cost_usd' => $cost['output_cost_usd'],
                'cost_usd' => $cost['cost_usd'],
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'status' => 'ok',
                'is_simulated' => $client->isSimulated(),
                'raw_response' => $result['raw'],
            ]);
        } catch (Throwable $e) {
            $log->update(['status' => 'failed']);

            AiRequest::create([
                'client_id' => $log->client_id,
                'kind' => $log->method === 'photo' ? 'food_photo' : 'food_text',
                'subject_type' => FoodLog::class,
                'subject_id' => $log->id,
                'provider' => $client->providerName(),
                'model' => $client->modelName(),
                'prompt_version' => 'food.v1',
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'status' => 'error',
                'is_simulated' => $client->isSimulated(),
                'error' => $e->getMessage(),
            ]);
        }

        return $log->fresh(['items', 'photos']);
    }
}
