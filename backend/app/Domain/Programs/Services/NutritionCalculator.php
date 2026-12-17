<?php

namespace App\Domain\Programs\Services;

use App\Domain\Billing\Models\Setting;
use App\Domain\Clients\Models\Client;
use App\Domain\InBody\Models\InBodyScan;
use App\Domain\Programs\Models\DietTemplate;
use InvalidArgumentException;

class NutritionCalculator
{
    /**
     * @param  array{
     *   weight_kg?: ?float,
     *   height_cm?: ?int,
     *   age?: ?int,
     *   gender?: ?string,
     *   ffm_kg?: ?float,
     *   bmr_kcal?: ?int,
     *   recommended_kcal?: ?int,
     *   goal: string,
     *   pace?: string,
     *   activity_level?: string,
     *   is_athlete?: bool,
     *   is_high_protein?: bool,
     *   override_kcal?: ?int,
     * }  $input
     * @return array{
     *   bmr_kcal: int,
     *   maintenance_kcal: int,
     *   adjustment_kcal: int,
     *   daily_kcal: int,
     *   carbs_g: int,
     *   protein_g: int,
     *   fat_g: int,
     *   fiber_g: int,
     *   below_bmr_warning: bool,
     *   source: string,
     * }
     */
    public function calculate(array $input): array
    {
        $weight = (float) ($input['weight_kg'] ?? 70.0);
        $height = (int) ($input['height_cm'] ?? 168);
        $age = (int) ($input['age'] ?? 32);
        $gender = (string) ($input['gender'] ?? 'female');
        $ffm = isset($input['ffm_kg']) && $input['ffm_kg'] > 0 ? (float) $input['ffm_kg'] : null;

        // 1. BMR: InBody first, else Mifflin-St Jeor
        if (! empty($input['bmr_kcal']) && (int) $input['bmr_kcal'] > 0) {
            $bmr = (int) $input['bmr_kcal'];
            $source = 'inbody';
        } else {
            $base = (10 * $weight) + (6.25 * $height) - (5 * $age);
            $bmr = (int) round($gender === 'male' ? $base + 5 : $base - 161);
            $source = 'mifflin';
        }

        // 2. Maintenance: InBody recommended_kcal first, else BMR * activity factor
        $activityMap = [
            'low' => 1.2,
            'light' => 1.375,
            'moderate' => 1.55,
            'active' => 1.725,
        ];
        $activityLevel = (string) ($input['activity_level'] ?? 'light');
        $factor = $activityMap[$activityLevel] ?? 1.375;
        if (! empty($input['is_athlete'])) {
            $factor += 0.1;
        }

        if (! empty($input['recommended_kcal']) && (int) $input['recommended_kcal'] > 0) {
            $maintenance = (int) $input['recommended_kcal'];
        } else {
            $maintenance = (int) round($bmr * $factor);
        }

        // 3. Goal/pace adjustment
        $goal = (string) ($input['goal'] ?? 'lose');
        $pace = (string) ($input['pace'] ?? 'medium');
        $adjustments = Setting::getValue('nutrition.adjustments', [
            'lose' => ['slow' => -500, 'medium' => -800, 'fast' => -1000],
            'gain' => ['slow' => 300, 'medium' => 500, 'fast' => 700],
            'maintain' => ['slow' => 0, 'medium' => 0, 'fast' => 0],
        ]);
        $adjustment = (int) ($adjustments[$goal][$pace] ?? 0);
        // Clinic rule: weight loss = device's recommended calories (or maintenance) minus
        // 300 kcal for women, 500 kcal for men — regardless of pace.
        if ($goal === 'lose') {
            $adjustment = -self::lossDeficit($gender);
        }

        // 4. Target kcal rounded to nearest 10
        $rawTarget = isset($input['override_kcal']) && (int) $input['override_kcal'] > 0
            ? (int) $input['override_kcal']
            : ($maintenance + $adjustment);

        $dailyKcal = (int) (round($rawTarget / 10) * 10);
        if ($dailyKcal < 800) {
            $dailyKcal = 800;
        }

        $belowBmrWarning = $dailyKcal < $bmr;

        // 5. Macros:
        // Protein: FFM * 1.6 (or 2.0 for high-protein); fallback weight * 1.2
        $isHighProtein = ! empty($input['is_high_protein']);
        if ($ffm !== null) {
            $proteinG = (int) round($ffm * ($isHighProtein ? 2.0 : 1.6));
        } else {
            $proteinG = (int) round($weight * ($isHighProtein ? 1.6 : 1.2));
        }

        // Fat: 27% of target kcal / 9
        $fatG = (int) round(($dailyKcal * 0.27) / 9);

        // Carbs: remaining kcal / 4
        $remainingKcalForCarbs = $dailyKcal - ($proteinG * 4) - ($fatG * 9);
        if ($remainingKcalForCarbs < 0) {
            throw new InvalidArgumentException('کالری هدف برای تأمین پروتئین و چربی کافی نیست؛ مقدار کالری را افزایش دهید.');
        }
        $carbsG = (int) round($remainingKcalForCarbs / 4);

        // Fiber: 14g per 1000 kcal
        $fiberG = (int) round(14 * ($dailyKcal / 1000));

        return [
            'bmr_kcal' => $bmr,
            'maintenance_kcal' => $maintenance,
            'adjustment_kcal' => $adjustment,
            'daily_kcal' => $dailyKcal,
            'carbs_g' => $carbsG,
            'protein_g' => $proteinG,
            'fat_g' => $fatG,
            'fiber_g' => $fiberG,
            'below_bmr_warning' => $belowBmrWarning,
            'source' => $source,
        ];
    }

    public function suggestForClient(
        Client $client,
        ?InBodyScan $scan,
        ?DietTemplate $template,
        string $goal = 'lose',
        string $pace = 'medium',
        string $activityLevel = 'light',
        bool $isAthlete = false,
        ?int $overrideKcal = null,
    ): array {
        $age = $client->birth_date ? $client->birth_date->age : 32;
        $latestWeight = $scan?->weight_kg
            ?? $client->weightEntries()->latest('recorded_on')->value('weight_kg')
            ?? 70.0;

        $calc = $this->calculate([
            'weight_kg' => (float) $latestWeight,
            'height_cm' => $client->height_cm ?: 168,
            'age' => $age,
            'gender' => $client->gender ?: 'female',
            'ffm_kg' => $scan?->ffm_kg ? (float) $scan->ffm_kg : null,
            'bmr_kcal' => $scan?->bmr_kcal,
            'recommended_kcal' => $scan?->recommended_kcal,
            'goal' => $goal,
            'pace' => $pace,
            'activity_level' => $activityLevel,
            'is_athlete' => $isAthlete,
            'is_high_protein' => (bool) ($template?->is_high_protein ?? false),
            'override_kcal' => $overrideKcal,
        ]);

        $meals = [];
        if ($template) {
            $template->loadMissing('meals.mealType');
            foreach ($template->meals as $tm) {
                $meals[] = [
                    'meal_type_id' => $tm->meal_type_id,
                    'name' => $tm->mealType?->name ?? 'وعده',
                    'position' => $tm->position,
                    'kcal_share_pct' => $tm->kcal_share_pct,
                    'kcal_target' => (int) round($calc['daily_kcal'] * $tm->kcal_share_pct / 100),
                    'window_start' => $tm->mealType?->window_start,
                    'window_end' => $tm->mealType?->window_end,
                ];
            }
        }

        return array_merge($calc, ['meals' => $meals]);
    }

    /** Daily deficit for weight loss: women 300, men 500 (unknown → 500). */
    public static function lossDeficit(?string $gender): int
    {
        return $gender === 'female' ? 300 : 500;
    }
}
