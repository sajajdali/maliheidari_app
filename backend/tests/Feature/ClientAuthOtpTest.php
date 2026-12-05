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

it('returns known=false and clinic info for unregistered phone numbers', function () {
    $res = $this->postJson('/client/v1/auth/request-otp', [
        'mobile' => '09998887766',
    ]);

    $res->assertOk()
        ->assertJson([
            'known' => false,
        ])
        ->assertJsonStructure([
            'known',
            'clinic' => ['name', 'phone', 'address'],
        ]);
});

it('sends OTP and logs in a registered client with code 1234', function () {
    $this->postJson('/client/v1/auth/request-otp', [
        'mobile' => '09121112233',
    ])->assertOk()
        ->assertJson([
            'known' => true,
            'dev_code' => '1234',
        ]);

    $verify = $this->postJson('/client/v1/auth/verify-otp', [
        'mobile' => '09121112233',
        'code' => '1234',
    ]);

    $verify->assertOk()
        ->assertJsonStructure([
            'token',
            'client' => ['id', 'full_name', 'mobile', 'status', 'has_active_program'],
        ])
        ->assertJsonPath('client.mobile', '09121112233')
        ->assertJsonPath('client.has_active_program', true);

    $token = $verify->json('token');
    $this->withToken($token)
        ->getJson('/client/v1/me')
        ->assertOk()
        ->assertJsonPath('client.mobile', '09121112233');
});

it('blocks invalid OTP after 5 failed attempts', function () {
    $this->postJson('/client/v1/auth/request-otp', [
        'mobile' => '09121112233',
    ])->assertOk();

    for ($i = 0; $i < 5; $i++) {
        $this->postJson('/client/v1/auth/verify-otp', [
            'mobile' => '09121112233',
            'code' => '9999',
        ])->assertStatus(422);
    }

    $this->postJson('/client/v1/auth/verify-otp', [
        'mobile' => '09121112233',
        'code' => '1234',
    ])->assertStatus(429);
});

it('rejects blocked clients at OTP request', function () {
    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $client->update(['status' => 'blocked']);

    $this->postJson('/client/v1/auth/request-otp', [
        'mobile' => '09121112233',
    ])->assertStatus(403)
        ->assertJson(['blocked' => true]);
});
