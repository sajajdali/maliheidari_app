<?php

namespace App\Domain\Programs\Services;

use App\Domain\Clients\Models\Client;

/**
 * Nutrition targets for a client WITHOUT an InBody scan, from gender, age, height, wrist and weight.
 *  - BMR: Mifflin-St Jeor (via NutritionCalculator)
 *  - frame size: height ÷ wrist (small / medium / large)
 *  - lean mass (FFM): Boer formula → protein 1.6 g/kg FFM
 *  - target weight: Hamwi ideal weight adjusted for frame, +5 kg (clinic rule: never "mannequin" thin), floor BMI 21.5
 */
class BodyEstimator
{
    public function __construct(private readonly NutritionCalculator $calc) {}

    /** @return array<string, mixed>|null null when the profile is incomplete */
    public function forClient(Client $client, ?float $weight = null, string $goal = 'lose', string $pace = 'medium'): ?array
    {
        $weight ??= $client->weightEntries()->latest('recorded_on')->value('weight_kg');
        $age = $client->birth_date ? $client->birth_date->age : null;
        if (! $weight || ! $client->height_cm || ! $client->gender || ! $age) {
            return null;
        }

        return $this->estimate($client->gender, (int) $age, (float) $client->height_cm, $client->wrist_cm ? (float) $client->wrist_cm : null, (float) $weight, $goal, $pace);
    }

    /** @return array<string, mixed> */
    public function estimate(string $gender, int $age, float $height, ?float $wrist, float $weight, string $goal = 'lose', string $pace = 'medium'): array
    {
        $male = $gender === 'male';
        $h = $height / 100;
        $bmi = round($weight / ($h * $h), 1);

        // frame size from height/wrist ratio
        $frame = 'medium';
        if ($wrist) {
            $r = $height / $wrist;
            $frame = $male ? ($r > 10.4 ? 'small' : ($r < 9.6 ? 'large' : 'medium')) : ($r > 11.0 ? 'small' : ($r < 10.1 ? 'large' : 'medium'));
        }

        // Hamwi ideal body weight (+/-10% for frame), then clinic rule +5 kg, floor BMI 21.5
        $inchesOver5ft = max(0, ($height - 152.4) / 2.54);
        $ibw = $male ? 48 + 2.7 * $inchesOver5ft : 45.5 + 2.2 * $inchesOver5ft;
        $ibw *= ['small' => 0.9, 'medium' => 1.0, 'large' => 1.1][$frame];
        $target = round(max($ibw + 5, 21.5 * $h * $h), 1);

        // lean mass (Boer)
        $ffm = round($male ? 0.407 * $weight + 0.267 * $height - 19.2 : 0.252 * $weight + 0.473 * $height - 48.3, 1);

        $n = $this->calc->calculate([
            'weight_kg' => $weight,
            'height_cm' => (int) round($height),
            'age' => $age,
            'gender' => $gender,
            'ffm_kg' => $ffm,
            'goal' => $goal,
            'pace' => $pace,
            'activity_level' => 'light',
        ]);

        return [
            'source' => 'estimate',
            'gender' => $gender,
            'age' => $age,
            'height_cm' => $height,
            'wrist_cm' => $wrist,
            'weight_kg' => $weight,
            'bmi' => $bmi,
            'bmi_label' => match (true) {
                $bmi < 18.5 => 'کم‌وزن',
                $bmi < 25 => 'وزن طبیعی',
                $bmi < 30 => 'اضافه‌وزن',
                default => 'چاقی',
            },
            'frame' => $frame,
            'frame_label' => ['small' => 'استخوان‌بندی ریز', 'medium' => 'استخوان‌بندی متوسط', 'large' => 'استخوان‌بندی درشت'][$frame],
            'ffm_kg' => $ffm,
            'target_weight_kg' => $target,
            'to_target_kg' => round($weight - $target, 1),
            'bmr_kcal' => $n['bmr_kcal'],
            'maintenance_kcal' => $n['maintenance_kcal'],
            'daily_kcal' => $n['daily_kcal'],
            'protein_g' => $n['protein_g'],
            'carbs_g' => $n['carbs_g'],
            'fat_g' => $n['fat_g'],
            'fiber_g' => $n['fiber_g'],
            'below_bmr_warning' => $n['below_bmr_warning'],
        ];
    }
}
