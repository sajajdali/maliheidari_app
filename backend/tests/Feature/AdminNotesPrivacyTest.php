<?php

use App\Domain\Clients\Models\AdminNote;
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

it('never leaks admin_notes on any client API response while exposing them to authorized staff', function () {
    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $owner = Staff::where('username', 'm.heidari')->firstOrFail();

    $secretText = 'محرمانه-یادداشت-داخلی-فقط-کارشناس-99182';
    AdminNote::create([
        'client_id' => $client->id,
        'staff_id' => $owner->id,
        'body' => $secretText,
    ]);

    $clientToken = $client->createToken('client')->plainTextToken;

    foreach (['/client/v1/me', '/client/v1/home/today', '/client/v1/profile', '/client/v1/inbox', '/client/v1/chat'] as $endpoint) {
        $res = $this->withToken($clientToken)->getJson($endpoint)->assertOk();
        expect($res->getContent())->not->toContain($secretText)
            ->and($res->getContent())->not->toContain('admin_notes');
    }

    $staffToken = $owner->createToken('panel')->plainTextToken;
    $panelRes = $this->withToken($staffToken)
        ->getJson("/panel/v1/clients/{$client->id}")
        ->assertOk();

    $noteBodies = collect($panelRes->json('client.admin_notes'))->pluck('body')->all();
    expect($noteBodies)->toContain($secretText);
});
