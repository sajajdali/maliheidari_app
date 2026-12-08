<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Staff\Models\Staff;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;

beforeEach(function () {
    $this->seed([PermissionsAndRolesSeeder::class, CoreCatalogSeeder::class, DemoClinicSeeder::class]);
});

it('records a no-device visit with birth date and expert-edited targets, and counts visits', function () {
    $staff = Staff::where('username', 'admin')->firstOrFail();
    $token = $staff->createToken('panel')->plainTextToken;
    $client = Client::orderBy('id')->firstOrFail();

    $calc = $this->withToken($token)->postJson("/panel/v1/clients/{$client->id}/body-estimate", [
        'gender' => 'female', 'birth_date' => '1990-08-12', 'height_cm' => 165, 'wrist_cm' => 15, 'weight_kg' => 72,
    ])->assertOk();
    expect($calc->json('profile.birth_date'))->toBe('1990-08-12');
    expect($calc->json('estimate.bmr_kcal'))->toBeGreaterThan(1000);

    $this->withToken($token)->postJson("/panel/v1/clients/{$client->id}/body-estimate/confirm", [
        'weight_kg' => 72, 'bmr_kcal' => 1400, 'daily_kcal' => 1500, 'protein_g' => 100,
        'carbs_g' => 150, 'fat_g' => 50, 'fiber_g' => 25, 'edited' => true,
    ])->assertOk()->assertJsonPath('estimate.daily_kcal', 1500)->assertJsonPath('estimate.edited', true);

    $show = $this->withToken($token)->getJson("/panel/v1/clients/{$client->id}")->assertOk();
    expect($show->json('visit_counts.manual'))->toBeGreaterThanOrEqual(1);
    expect($show->json('visits.0.kind'))->toBe('manual');
    expect($show->json('body_estimate.protein_g'))->toBe(100);

    $list = $this->withToken($token)->getJson('/panel/v1/programs')->assertOk();
    $ids = collect($list->json('programs'))->pluck('client_id')->all();
    expect($ids)->toBe(collect($ids)->sortDesc()->values()->all());
    expect($list->json('programs.0.registered_at'))->not->toBeNull();
});
