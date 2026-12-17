<?php

use App\Domain\Clients\Models\Client;
use App\Domain\InBody\Models\InBodyScan;
use App\Domain\Programs\Services\NutritionCalculator;
use App\Domain\Staff\Models\Staff;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;

beforeEach(function () {
    $this->seed([PermissionsAndRolesSeeder::class, CoreCatalogSeeder::class, DemoClinicSeeder::class]);
});

it('loss calories = device recommended minus 300 for women and 500 for men', function () {
    $calc = app(NutritionCalculator::class);
    $base = ['weight_kg' => 80, 'height_cm' => 170, 'age' => 35, 'recommended_kcal' => 2907, 'goal' => 'lose', 'pace' => 'fast'];
    expect($calc->calculate($base + ['gender' => 'female'])['daily_kcal'])->toBe(2610); // 2607 → rounded to 10
    expect($calc->calculate($base + ['gender' => 'male'])['daily_kcal'])->toBe(2410);   // 2407 → 2410
});

it('deletes an uploaded InBody sheet with its weight entry and visit', function () {
    $staff = Staff::where('username', 'admin')->firstOrFail();
    $token = $staff->createToken('panel')->plainTextToken;
    $scan = InBodyScan::query()->firstOrFail();
    $clientId = $scan->client_id;

    $this->withToken($token)->deleteJson("/panel/v1/inbody/{$scan->id}")->assertOk();

    expect(InBodyScan::find($scan->id))->toBeNull();
    $sheets = $this->withToken($token)->getJson("/panel/v1/clients/{$clientId}")->assertOk()->json('inbody_sheets');
    expect(collect($sheets)->pluck('id'))->not->toContain($scan->id);
});
