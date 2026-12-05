<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Staff\Models\Staff;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;

beforeEach(function () {
    $this->seed([
        PermissionsAndRolesSeeder::class,
        CoreCatalogSeeder::class,
        DemoClinicSeeder::class,
    ]);
});

it('locks staff account for 15 minutes after 5 failed password attempts', function () {
    for ($i = 0; $i < 4; $i++) {
        $this->postJson('/panel/v1/auth/login', [
            'username' => 'admin',
            'password' => 'WrongPass!',
        ])->assertStatus(422);
    }

    // 5th attempt triggers lock (429)
    $this->postJson('/panel/v1/auth/login', [
        'username' => 'admin',
        'password' => 'WrongPass!',
    ])->assertStatus(429);

    // Even the correct password is rejected while locked
    $this->postJson('/panel/v1/auth/login', [
        'username' => 'admin',
        'password' => 'Admin@2026',
    ])->assertStatus(429);
});

it('enforces permission 403 for restricted staff roles', function () {
    $contentStaff = Staff::where('username', 'content')->firstOrFail();
    $token = $contentStaff->createToken('panel')->plainTextToken;

    // Content role can access articles
    $this->withToken($token)->getJson('/panel/v1/articles')->assertOk();

    // Content role cannot access staff management, settings, or clients
    $this->withToken($token)->getJson('/panel/v1/staff')->assertStatus(403);
    $this->withToken($token)->getJson('/panel/v1/settings')->assertStatus(403);
    $this->withToken($token)->getJson('/panel/v1/clients')->assertStatus(403);
});

it('enforces .own client isolation between expert.1 and expert.2', function () {
    $expert1 = Staff::where('username', 'expert.1')->firstOrFail();
    $expert2 = Staff::where('username', 'expert.2')->firstOrFail();

    $sara = Client::where('mobile', '09121112233')->firstOrFail(); // assigned to expert.1
    $reza = Client::where('mobile', '09122223344')->firstOrFail(); // assigned to expert.2

    expect($sara->assigned_staff_id)->toBe($expert1->id);
    expect($reza->assigned_staff_id)->toBe($expert2->id);

    $token1 = $expert1->createToken('panel')->plainTextToken;

    // expert.1 sees Sara in list, NOT Reza
    $list = $this->withToken($token1)->getJson('/panel/v1/clients')->assertOk();
    $ids = collect($list->json('data'))->pluck('id')->all();
    expect($ids)->toContain($sara->id)
        ->and($ids)->not->toContain($reza->id);

    // expert.1 can open Sara, gets 403 on Reza
    $this->withToken($token1)->getJson("/panel/v1/clients/{$sara->id}")->assertOk();
    $this->withToken($token1)->getJson("/panel/v1/clients/{$reza->id}")->assertStatus(403);
});
