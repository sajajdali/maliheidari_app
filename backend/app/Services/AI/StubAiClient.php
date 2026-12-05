<?php

namespace App\Services\AI;

use App\Domain\Logging\Models\FoodCatalog;
use Illuminate\Support\Str;

class StubAiClient implements AiClientInterface
{
    public function __construct(
        private readonly string $model = 'gpt-4o-mini',
    ) {}

    public function analyzeFood(array $payload): array
    {
        $title = trim((string) ($payload['title'] ?? ''));
        $rawInput = trim((string) ($payload['raw_input'] ?? $title));
        $remaining = (int) ($payload['remaining_kcal'] ?? 500);

        $items = $this->matchFromCatalog($rawInput !== '' ? $rawInput : $title);

        if (count($items) === 0) {
            $items = [
                [
                    'name' => $title !== '' ? $title : 'غذای خانگی',
                    'amount' => 1,
                    'unit' => 'پرس متوسط',
                    'grams' => 250,
                    'kcal' => 380,
                    'carbs_g' => 42,
                    'protein_g' => 18,
                    'fat_g' => 14,
                    'fiber_g' => 4,
                    'food_catalog_id' => null,
                ],
            ];
            $isEstimate = true;
        } else {
            $isEstimate = false;
        }

        $totalKcal = (int) round(array_sum(array_column($items, 'kcal')));
        $rec = $totalKcal <= $remaining
            ? "می‌توانی تمام این مقدار ({$totalKcal} کالری) را بخوری؛ بعد از آن ".max(0, $remaining - $totalKcal)." کالری تا سقف امروز باقی می‌ماند."
            : "مقدار کامل حدود {$totalKcal} کالری دارد؛ پیشنهاد ما برای ماندن زیر سقف امروز، خوردن حدود ".max(1, (int) round(($remaining / max(1, $totalKcal)) * 100))."٪ از این مقدار است.";

        $hasImage = ! empty($payload['image_path']);

        return [
            'title' => $title !== '' ? $title : $items[0]['name'],
            'is_estimate' => $isEstimate,
            'recommendation' => $rec,
            'items' => $items,
            'tokens_in' => $hasImage ? 1150 : 340,
            'cached_tokens_in' => 0,
            'tokens_out' => 220,
            'model_used' => $this->model,
            'raw' => ['mode' => 'stub', 'matched_count' => count($items)],
        ];
    }

    public function extractInBody(array $payload): array
    {
        $w = (float) ($payload['hint_weight'] ?? 78.4);
        $h = (int) ($payload['hint_height'] ?? 166);
        $gender = $payload['hint_gender'] ?? 'female';
        $hm = max(1.2, $h / 100);
        $bmi = round($w / ($hm * $hm), 1);
        $pbf = $gender === 'male' ? 26.4 : 34.8;
        $bfm = round($w * ($pbf / 100), 1);
        $ffm = round($w - $bfm, 1);
        $smm = round($ffm * 0.54, 1);
        $bmr = (int) round(370 + 21.6 * $ffm);
        $rec = (int) round($bmr * 1.35);
        $target = round($hm * $hm * 22.0, 1);
        $wCtrl = round($target - $w, 1);
        $obesityDeg = round(($w / max(30, $target)) * 100, 0);
        $smi = round(($smm * 0.72) / ($hm * $hm), 1);

        $values = [
            'height_cm' => $h,
            'age' => 34,
            'gender' => $gender,
            'weight_kg' => $w,
            'tbw_l' => round($ffm * 0.73, 1),
            'protein_kg' => round($ffm * 0.20, 1),
            'minerals_kg' => round($ffm * 0.07, 1),
            'ecw_ratio' => 0.382,
            'smm_kg' => $smm,
            'bfm_kg' => $bfm,
            'pbf' => $pbf,
            'bmi' => $bmi,
            'ffm_kg' => $ffm,
            'bmr_kcal' => $bmr,
            'recommended_kcal' => $rec,
            'visceral_level' => $bmi > 27 ? 11 : 7,
            'inbody_score' => $bmi > 27 ? 68 : 77,
            'whr' => 0.89,
            'obesity_degree' => $obesityDeg,
            'smi' => $smi,
            'target_weight_kg' => $target,
            'weight_control_kg' => $wCtrl,
            'fat_control_kg' => $wCtrl < 0 ? $wCtrl : 0.0,
            'muscle_control_kg' => 0.0,
            // Segmental Lean (5 regions)
            'seg_lean_ra_kg' => round($ffm * 0.049, 2),
            'seg_lean_ra_pct' => 102.4,
            'seg_lean_la_kg' => round($ffm * 0.048, 2),
            'seg_lean_la_pct' => 101.2,
            'seg_lean_tr_kg' => round($ffm * 0.435, 1),
            'seg_lean_tr_pct' => 99.4,
            'seg_lean_rl_kg' => round($ffm * 0.157, 2),
            'seg_lean_rl_pct' => 100.6,
            'seg_lean_ll_kg' => round($ffm * 0.155, 2),
            'seg_lean_ll_pct' => 99.8,
            // Segmental Fat (5 regions)
            'seg_fat_ra_kg' => round($bfm * 0.068, 1),
            'seg_fat_ra_pct' => 152.0,
            'seg_fat_la_kg' => round($bfm * 0.068, 1),
            'seg_fat_la_pct' => 150.5,
            'seg_fat_tr_kg' => round($bfm * 0.515, 1),
            'seg_fat_tr_pct' => 176.0,
            'seg_fat_rl_kg' => round($bfm * 0.158, 1),
            'seg_fat_rl_pct' => 138.0,
            'seg_fat_ll_kg' => round($bfm * 0.155, 1),
            'seg_fat_ll_pct' => 136.5,
        ];

        $confidence = [
            'height_cm' => 0.99,
            'age' => 0.99,
            'gender' => 0.99,
            'weight_kg' => 0.99,
            'tbw_l' => 0.96,
            'protein_kg' => 0.95,
            'minerals_kg' => 0.94,
            'ecw_ratio' => 0.92,
            'smm_kg' => 0.97,
            'bfm_kg' => 0.96,
            'pbf' => 0.98,
            'bmi' => 0.98,
            'ffm_kg' => 0.95,
            'bmr_kcal' => 0.94,
            'recommended_kcal' => 0.68,
            'visceral_level' => 0.66,
            'inbody_score' => 0.93,
            'whr' => 0.91,
            'obesity_degree' => 0.92,
            'smi' => 0.90,
            'target_weight_kg' => 0.94,
            'weight_control_kg' => 0.93,
            'fat_control_kg' => 0.92,
            'muscle_control_kg' => 0.90,
            'seg_lean_ra_kg' => 0.94, 'seg_lean_ra_pct' => 0.94,
            'seg_lean_la_kg' => 0.94, 'seg_lean_la_pct' => 0.94,
            'seg_lean_tr_kg' => 0.95, 'seg_lean_tr_pct' => 0.95,
            'seg_lean_rl_kg' => 0.94, 'seg_lean_rl_pct' => 0.94,
            'seg_lean_ll_kg' => 0.94, 'seg_lean_ll_pct' => 0.94,
            'seg_fat_ra_kg' => 0.91, 'seg_fat_ra_pct' => 0.91,
            'seg_fat_la_kg' => 0.91, 'seg_fat_la_pct' => 0.91,
            'seg_fat_tr_kg' => 0.92, 'seg_fat_tr_pct' => 0.92,
            'seg_fat_rl_kg' => 0.91, 'seg_fat_rl_pct' => 0.91,
            'seg_fat_ll_kg' => 0.91, 'seg_fat_ll_pct' => 0.91,
        ];

        $tz = config('services.clinic.timezone', 'Asia/Tehran');

        return [
            'device_model' => 'InBody 570',
            'name_on_sheet' => null,
            'scan_date' => now($tz)->toDateString(),
            'scan_time' => now($tz)->format('H:i'),
            'values' => $values,
            'confidence' => $confidence,
            'tokens_in' => 1420,
            'cached_tokens_in' => 0,
            'tokens_out' => 640,
            'model_used' => $this->model,
            'raw' => ['mode' => 'stub'],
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
        return true;
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    private function matchFromCatalog(string $text): array
    {
        $normalized = $this->normalizePersian($text);
        $catalog = FoodCatalog::query()->get();
        $found = [];

        foreach ($catalog as $food) {
            $needles = array_merge([$food->name], is_array($food->aliases) ? $food->aliases : []);
            foreach ($needles as $needle) {
                $n = $this->normalizePersian((string) $needle);
                if ($n !== '' && Str::contains($normalized, $n)) {
                    $amount = $this->extractQuantityNear($normalized, $n);
                    $grams = round($amount * (float) $food->grams_per_unit, 1);
                    $factor = $grams / 100.0;
                    $found[$food->id] = [
                        'food_catalog_id' => $food->id,
                        'name' => $food->name,
                        'amount' => $amount,
                        'unit' => $food->default_unit,
                        'grams' => $grams,
                        'kcal' => round((float) $food->kcal_per_100g * $factor, 1),
                        'carbs_g' => round((float) $food->carbs_per_100g * $factor, 1),
                        'protein_g' => round((float) $food->protein_per_100g * $factor, 1),
                        'fat_g' => round((float) $food->fat_per_100g * $factor, 1),
                        'fiber_g' => round((float) $food->fiber_per_100g * $factor, 1),
                    ];
                    break;
                }
            }
            if (count($found) >= 5) {
                break;
            }
        }

        return array_values($found);
    }

    private function normalizePersian(string $s): string
    {
        $s = str_replace(['ي', 'ك', '‌'], ['ی', 'ک', ' '], $s);
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $arabic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $latin = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        return mb_strtolower(str_replace($arabic, $latin, str_replace($persian, $latin, $s)));
    }

    private function extractQuantityNear(string $text, string $needle): float
    {
        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:کفگیر|قاشق|عدد|لیوان|برش|تکه|سیخ|کف دست|گرم|پرس)?\s*'.preg_quote($needle, '/').'/u', $text, $m)) {
            $val = (float) $m[1];

            return $val > 0 && $val <= 20 ? $val : 1.0;
        }
        if (preg_match('/'.preg_quote($needle, '/').'\s*(\d+(?:\.\d+)?)/u', $text, $m)) {
            $val = (float) $m[1];

            return $val > 0 && $val <= 20 ? $val : 1.0;
        }

        return 1.0;
    }
}
