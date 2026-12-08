<?php

use App\Domain\Clients\Models\Client;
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

it('returns 402 on all protected endpoints for expired clients while keeping /me, /packages, and /orders accessible', function () {
    $expiredClient = Client::where('mobile', '09124445566')->firstOrFail();
    expect($expiredClient->status)->toBe('expired');

    $token = $expiredClient->createToken('test')->plainTextToken;

    // Protected routes must return 402
    $this->withToken($token)->getJson('/client/v1/home/today')->assertStatus(402)->assertJsonPath('code', 'subscription_expired');
    $this->withToken($token)->getJson('/client/v1/calendar/month')->assertStatus(402);
    $this->withToken($token)->postJson('/client/v1/food-logs', ['text' => 'یک سیب'])->assertStatus(402);
    $this->withToken($token)->getJson('/client/v1/chat')->assertStatus(402);
    $this->withToken($token)->getJson('/client/v1/articles')->assertStatus(402);
    // profile (and logout) stay reachable without a package
    $this->withToken($token)->getJson('/client/v1/profile')->assertOk();

    // Allowed renewal routes remain 200/201
    $this->withToken($token)->getJson('/client/v1/me')->assertOk()->assertJsonPath('client.has_active_program', false);
    $packagesRes = $this->withToken($token)->getJson('/client/v1/packages')->assertOk();
    $packageId = $packagesRes->json('packages.0.id');
    expect($packageId)->not->toBeNull();

    $orderRes = $this->withToken($token)->postJson('/client/v1/orders', [
        'package_id' => $packageId,
    ])->assertStatus(201);

    $authority = $orderRes->json('authority');
    expect($authority)->not->toBeNull();

    // Idempotent payment callback activates renewal & unlocks client
    $this->getJson("/client/v1/payments/callback/zarinpal?Authority={$authority}&Status=OK")
        ->assertOk()
        ->assertJsonPath('paid', true);

    // Second callback with same authority is idempotent and does not double-extend
    $programEndFirst = $expiredClient->fresh()->activeProgram()->firstOrFail()->ends_on->toDateString();

    $this->getJson("/client/v1/payments/callback/zarinpal?Authority={$authority}&Status=OK")
        ->assertOk()
        ->assertJsonPath('paid', true);

    expect($expiredClient->fresh()->activeProgram()->firstOrFail()->ends_on->toDateString())
        ->toBe($programEndFirst);

    // Now protected routes work! (clear in-memory test auth guard cache so fresh client status is read)
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson('/client/v1/home/today')->assertOk();
});
