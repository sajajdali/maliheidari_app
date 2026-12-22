<?php

namespace App\Domain\Logging\Services;

use App\Domain\Logging\Models\AiRequest;
use App\Domain\Logging\Models\FoodCatalog;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Logging\Models\FoodLogItem;
use App\Services\AI\AiManager;
use App\Services\AI\OpenAiPricing;
use Throwable;

class FoodAnalyzerService
{
    /** @var \Illuminate\Support\Collection<int, FoodCatalog>|null */
    private ?\Illuminate\Support\Collection $catalog = null;

    public function __construct(
        private readonly AiManager $ai,
    ) {}

    /**
     * @param  string  $mode  suggest = AI proposes a fitting amount · eaten = count exactly the amount the client wrote
     */
    public function analyze(FoodLog $log, int $remainingKcal = 500, string $mode = 'suggest'): FoodLog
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
                'mode' => $mode,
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

            $result['items'] = $this->normalizeUnits(array_values($result['items']), (string) $log->raw_input);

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

    /**
     * The AI sometimes picks unusual household units (rice in «لیوان», bread in «کفگیر»).
     * When an item matches the clinic food catalog, convert it to the catalog's customary unit
     * (rice → قاشق غذاخوری, sangak → کف دست) keeping the same grams/calories.
     * A unit the client typed themselves is never changed.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function normalizeUnits(array $items, string $rawInput = ''): array
    {
        $catalog = $this->catalog ??= FoodCatalog::query()->where('grams_per_unit', '>', 0)->get(['name', 'default_unit', 'grams_per_unit', 'aliases']);
        if ($catalog->isEmpty()) {
            return $items;
        }

        foreach ($items as &$item) {
            $name = trim((string) ($item['name'] ?? ''));
            $unit = trim((string) ($item['unit'] ?? ''));
            $grams = (float) ($item['grams'] ?? 0);
            if ($name === '' || $grams <= 0 || $unit === '' || in_array($unit, ['گرم', 'g', 'میلی‌لیتر'], true)) {
                continue;
            }
            if ($rawInput !== '' && mb_strpos($rawInput, $unit) !== false) {
                continue; // client said this unit explicitly
            }
            $match = null;
            $best = 0;
            foreach ($catalog as $food) {
                $names = array_filter(array_merge([(string) $food->name], (array) ($food->aliases ?? [])));
                foreach ($names as $n) {
                    $n = trim((string) $n);
                    // catalog name inside the item name («نان سنگک تازه»), or the item is the catalog's
                    // leading word(s) («برنج» → «برنج سفید…»; «سیب» must not match «سیب‌زمینی»)
                    $hit = mb_strpos($name, $n) !== false || str_starts_with($n, $name.' ');
                    if ($n !== '' && $hit && mb_strlen($n) > $best) {
                        $match = $food;
                        $best = mb_strlen($n);
                    }
                }
            }
            $catUnit = (string) $match?->default_unit;
            // same unit family («عدد» vs «عدد متوسط»): leave as is
            if (! $match || $catUnit === $unit || str_starts_with($catUnit, $unit) || str_starts_with($unit, $catUnit)) {
                continue;
            }
            $amount = round(($grams / (float) $match->grams_per_unit) * 2) / 2;
            if ($amount < 0.5) {
                continue;
            }
            $item['amount'] = $amount;
            $item['unit'] = (string) $match->default_unit;
        }
        unset($item);

        return $items;
    }
}
