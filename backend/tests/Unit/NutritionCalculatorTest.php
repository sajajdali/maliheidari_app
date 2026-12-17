<?php

use App\Domain\Programs\Services\NutritionCalculator;
use Database\Seeders\CoreCatalogSeeder;

beforeEach(function () {
    $this->seed(CoreCatalogSeeder::class);
    $this->calculator = app(NutritionCalculator::class);
});

it('prefers InBody BMR and recommended kcal when available', function () {
    $result = $this->calculator->calculate([
        'weight_kg' => 82,
        'height_cm' => 165,
        'age' => 34,
        'gender' => 'female',
        'ffm_kg' => 50,
        'bmr_kcal' => 1450,
        'recommended_kcal' => 2250,
        'goal' => 'lose',
        'pace' => 'medium',
        'is_high_protein' => false,
    ]);

    expect($result['source'])->toBe('inbody')
        ->and($result['bmr_kcal'])->toBe(1450)
        ->and($result['maintenance_kcal'])->toBe(2250)
        // clinic rule: women lose with recommended − 300
        ->and($result['adjustment_kcal'])->toBe(-300)
        ->and($result['daily_kcal'])->toBe(1950)
        ->and($result['below_bmr_warning'])->toBeFalse()
        ->and($result['protein_g'])->toBe(80)
        ->and($result['fat_g'])->toBe((int) round(1950 * 0.27 / 9))
        ->and($result['fiber_g'])->toBe((int) round(1950 / 1000 * 14));
});

it('falls back to Mifflin-St Jeor when InBody values are absent', function () {
    $result = $this->calculator->calculate([
        'weight_kg' => 80,
        'height_cm' => 175,
        'age' => 30,
        'gender' => 'male',
        'goal' => 'maintain',
        'pace' => 'medium',
        'activity_level' => 'moderate',
    ]);

    // Mifflin male = 10*80 + 6.25*175 - 5*30 + 5 = 800 + 1093.75 - 150 + 5 = 1749
    expect($result['source'])->toBe('mifflin')
        ->and($result['bmr_kcal'])->toBe(1749)
        ->and($result['maintenance_kcal'])->toBe((int) round(1749 * 1.55))
        ->and($result['daily_kcal'])->toBe((int) (round((int) round(1749 * 1.55) / 10) * 10));
});

it('flags below_bmr_warning when target kcal drops under BMR', function () {
    $result = $this->calculator->calculate([
        'weight_kg' => 70,
        'ffm_kg' => 45,
        'bmr_kcal' => 1500,
        'recommended_kcal' => 2100,
        'goal' => 'lose',
        'pace' => 'fast',
        'override_kcal' => 1100, // expert sets 1100 < BMR 1500
    ]);

    expect($result['daily_kcal'])->toBe(1100)
        ->and($result['below_bmr_warning'])->toBeTrue();
});

it('uses 2.0 g/kg FFM protein for high-protein templates', function () {
    $result = $this->calculator->calculate([
        'weight_kg' => 78,
        'ffm_kg' => 55,
        'bmr_kcal' => 1550,
        'recommended_kcal' => 2400,
        'goal' => 'lose',
        'pace' => 'slow',
        'is_high_protein' => true,
    ]);

    expect($result['protein_g'])->toBe(110);
});

it('throws when calorie target cannot cover protein and fat', function () {
    expect(fn () => $this->calculator->calculate([
        'weight_kg' => 120,
        'ffm_kg' => 95,
        'bmr_kcal' => 2200,
        'recommended_kcal' => 2400,
        'goal' => 'lose',
        'pace' => 'fast',
        'is_high_protein' => true,
        'override_kcal' => 800,
    ]))->toThrow(InvalidArgumentException::class);
});
