<?php

use App\Domain\Auth\Models\OtpCode;
use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Staff\Models\Staff;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([
        PermissionsAndRolesSeeder::class,
        CoreCatalogSeeder::class,
        DemoClinicSeeder::class,
    ]);
    Storage::fake('private');
});

it('lets staff send a chat photo and returns photo_url for panel and client', function () {
    $staff = Staff::where('username', 'admin')->firstOrFail();
    $staffToken = $staff->createToken('panel')->plainTextToken;

    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $clientToken = $client->createToken('client-pwa')->plainTextToken;
    $conversation = Conversation::firstOrCreate(
        ['client_id' => $client->id],
        ['status' => 'open']
    );

    $photo = UploadedFile::fake()->image('chat.jpg', 640, 480);

    $send = $this->withToken($staffToken)
        ->post("/panel/v1/chat/conversations/{$conversation->id}/messages", [
            'photo' => $photo,
            'body' => 'عکس برنامه',
        ], ['Accept' => 'application/json']);

    $send->assertCreated()
        ->assertJsonPath('message.body', 'عکس برنامه')
        ->assertJsonStructure(['message' => ['photo_url', 'attachment_url']]);

    $photoUrl = $send->json('message.photo_url');
    expect($photoUrl)->toStartWith('/media/private');
    $this->get($photoUrl)->assertOk();

    $panelThread = $this->withToken($staffToken)
        ->getJson("/panel/v1/chat/conversations/{$conversation->id}")
        ->assertOk();

    $panelMsg = collect($panelThread->json('conversation.messages'))->last();
    expect($panelMsg['photo_url'])->toStartWith('/media/private');

    $clientThread = $this->withToken($clientToken)
        ->getJson('/client/v1/chat')
        ->assertOk();

    $clientMsg = collect($clientThread->json('messages'))->last();
    expect($clientMsg['photo_url'])->toStartWith('/media/private');
});

it('exposes latest OTP code only on panel endpoints', function () {
    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $staff = Staff::where('username', 'admin')->firstOrFail();
    $staffToken = $staff->createToken('panel')->plainTextToken;

    $this->postJson('/client/v1/auth/request-otp', [
        'mobile' => '09121112233',
    ])->assertOk()->assertJsonPath('dev_code', '1234');

    $otp = OtpCode::where('mobile', '09121112233')->latest('id')->first();
    expect($otp)->not->toBeNull();
    expect($otp->code_display)->toBe('1234');
    expect(Hash::check('1234', $otp->code_hash))->toBeTrue();

    $profile = $this->withToken($staffToken)
        ->getJson("/panel/v1/clients/{$client->id}")
        ->assertOk()
        ->assertJsonPath('latest_otp.code', '1234')
        ->assertJsonPath('latest_otp.status', 'valid');

    expect($profile->json('latest_otp.expires_in_seconds'))->toBeGreaterThan(0);

    $this->withToken($staffToken)
        ->getJson("/panel/v1/clients/{$client->id}/latest-otp")
        ->assertOk()
        ->assertJsonPath('latest_otp.code', '1234');

    $conversation = Conversation::firstOrCreate(
        ['client_id' => $client->id],
        ['status' => 'open']
    );

    $this->withToken($staffToken)
        ->getJson("/panel/v1/chat/conversations/{$conversation->id}")
        ->assertOk()
        ->assertJsonPath('conversation.latest_otp.code', '1234');

    // Client auth/me must never leak the staff display field.
    $clientToken = $this->postJson('/client/v1/auth/verify-otp', [
        'mobile' => '09121112233',
        'code' => '1234',
    ])->json('token');

    $me = $this->withToken($clientToken)->getJson('/client/v1/me')->assertOk()->json();
    expect($me)->not->toHaveKey('latest_otp');
    expect(json_encode($me))->not->toContain('code_display');
});
