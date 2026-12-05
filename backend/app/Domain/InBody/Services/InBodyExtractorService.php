<?php

namespace App\Domain\InBody\Services;

use App\Domain\InBody\Models\InBodyScan;
use App\Domain\Logging\Models\AiRequest;
use App\Services\AI\AiManager;
use App\Services\AI\OpenAiPricing;
use Throwable;

class InBodyExtractorService
{
    public function __construct(
        private readonly AiManager $ai,
    ) {}

    public function extract(InBodyScan $scan): InBodyScan
    {
        $scan->loadMissing('client');
        $scan->update(['status' => 'extracting']);
        $aiClient = $this->ai->client('inbody');
        $started = microtime(true);

        try {
            // Do NOT pass PII (name/mobile) to OpenAI; only anthropometric hints for stub realism
            $lastWeight = $scan->client?->weightEntries()->latest('recorded_on')->value('weight_kg');
            $result = $aiClient->extractInBody([
                'image_path' => $scan->image_path,
                'hint_weight' => $lastWeight ? (float) $lastWeight : null,
                'hint_height' => $scan->client?->height_cm,
                'hint_gender' => $scan->client?->gender,
            ]);

            $values = $result['values'];
            $nameOnSheet = $result['name_on_sheet'] ?? $scan->client?->full_name;
            $nameMatch = $nameOnSheet && $scan->client
                ? $this->namesMatch($nameOnSheet, $scan->client->full_name)
                : true;

            $scan->update(array_merge([
                'device_model' => $result['device_model'],
                'scan_date' => $result['scan_date'],
                'scan_time' => $result['scan_time'] ?? now(config('services.clinic.timezone', 'Asia/Tehran'))->format('H:i'),
                'status' => 'needs_review',
                'raw_values' => $values,
                'values' => $values,
                'confidence' => $result['confidence'],
                'edited_fields' => [],
                'name_on_sheet' => $nameOnSheet,
                'name_match' => $nameMatch,
            ], $this->indexedColumnsFromValues($values)));

            $modelUsed = (string) ($result['model_used'] ?? $aiClient->modelName());
            $tokensIn = (int) ($result['tokens_in'] ?? 0);
            $cachedIn = (int) ($result['cached_tokens_in'] ?? 0);
            $tokensOut = (int) ($result['tokens_out'] ?? 0);
            $cost = OpenAiPricing::calculate($modelUsed, $tokensIn, $tokensOut, $cachedIn);

            AiRequest::create([
                'client_id' => $scan->client_id,
                'kind' => 'inbody',
                'subject_type' => InBodyScan::class,
                'subject_id' => $scan->id,
                'provider' => $aiClient->providerName(),
                'model' => $modelUsed,
                'prompt_version' => 'inbody.v1',
                'tokens_in' => $tokensIn,
                'cached_tokens_in' => $cachedIn,
                'tokens_out' => $tokensOut,
                'input_cost_usd' => $cost['input_cost_usd'],
                'output_cost_usd' => $cost['output_cost_usd'],
                'cost_usd' => $cost['cost_usd'],
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'status' => 'ok',
                'is_simulated' => $aiClient->isSimulated(),
                'raw_response' => $result['raw'],
            ]);
        } catch (Throwable $e) {
            $scan->update(['status' => 'failed']);

            AiRequest::create([
                'client_id' => $scan->client_id,
                'kind' => 'inbody',
                'subject_type' => InBodyScan::class,
                'subject_id' => $scan->id,
                'provider' => $aiClient->providerName(),
                'model' => $aiClient->modelName(),
                'prompt_version' => 'inbody.v1',
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
                'status' => 'error',
                'is_simulated' => $aiClient->isSimulated(),
                'error' => $e->getMessage(),
            ]);

            // Surface PDF conversion / hard failures to the panel API response.
            if (str_contains($e->getMessage(), 'PDF قابل تبدیل نیست')) {
                throw $e;
            }
        }

        return $scan->fresh();
    }

    /**
     * @param  array<string,mixed>  $values
     * @return array<string,mixed>
     */
    public function indexedColumnsFromValues(array $values): array
    {
        $keys = [
            'height_cm', 'age', 'gender',
            'weight_kg', 'tbw_l', 'protein_kg', 'minerals_kg', 'ecw_ratio',
            'smm_kg', 'bfm_kg', 'pbf', 'bmi', 'ffm_kg',
            'bmr_kcal', 'recommended_kcal', 'visceral_level', 'inbody_score', 'whr',
            'obesity_degree', 'smi',
            'target_weight_kg', 'weight_control_kg', 'fat_control_kg', 'muscle_control_kg',
            'seg_lean_ra_kg', 'seg_lean_ra_pct', 'seg_lean_la_kg', 'seg_lean_la_pct',
            'seg_lean_tr_kg', 'seg_lean_tr_pct', 'seg_lean_rl_kg', 'seg_lean_rl_pct',
            'seg_lean_ll_kg', 'seg_lean_ll_pct',
            'seg_fat_ra_kg', 'seg_fat_ra_pct', 'seg_fat_la_kg', 'seg_fat_la_pct',
            'seg_fat_tr_kg', 'seg_fat_tr_pct', 'seg_fat_rl_kg', 'seg_fat_rl_pct',
            'seg_fat_ll_kg', 'seg_fat_ll_pct',
        ];
        $cols = [];
        foreach ($keys as $k) {
            if (array_key_exists($k, $values) && $values[$k] !== null && $values[$k] !== '') {
                $cols[$k] = $values[$k];
            }
        }

        return $cols;
    }

    private function namesMatch(string $sheet, string $client): bool
    {
        $norm = fn (string $s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', str_replace(['ي', 'ك'], ['ی', 'ک'], $s)) ?? ''));

        return $norm($sheet) === $norm($client);
    }
}
