<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\ChatMessage;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Staff\Models\Staff;
use App\Events\ChatMessageSent;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;

beforeEach(function () {
    $this->seed([
        PermissionsAndRolesSeeder::class,
        CoreCatalogSeeder::class,
        DemoClinicSeeder::class,
    ]);

    // Channel auth needs a driver that can sign socket responses (null cannot).
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb' => [
            'driver' => 'reverb',
            'key' => 'heidari-test-key',
            'secret' => 'heidari-test-secret',
            'app_id' => 'heidari',
            'options' => [
                'host' => '127.0.0.1',
                'port' => 8080,
                'scheme' => 'http',
                'useTLS' => false,
            ],
        ],
    ]);
});

it('authorizes the conversation client on private chat channel', function () {
    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $token = $client->createToken('client-pwa')->plainTextToken;
    $conversation = Conversation::firstOrCreate(
        ['client_id' => $client->id],
        ['status' => 'open']
    );

    $this->withToken($token)
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-chat.'.$conversation->id,
        ])
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

it('authorizes staff with chat.reply on private chat channel', function () {
    $staff = Staff::where('username', 'admin')->firstOrFail();
    $token = $staff->createToken('panel')->plainTextToken;
    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $conversation = Conversation::firstOrCreate(
        ['client_id' => $client->id],
        ['status' => 'open']
    );

    $this->withToken($token)
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-chat.'.$conversation->id,
        ])
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

it('rejects another client on a foreign chat channel', function () {
    $owner = Client::where('mobile', '09121112233')->firstOrFail();
    $other = Client::query()->where('id', '!=', $owner->id)->first();
    expect($other)->not->toBeNull();

    $conversation = Conversation::firstOrCreate(
        ['client_id' => $owner->id],
        ['status' => 'open']
    );
    $token = $other->createToken('client-pwa')->plainTextToken;

    $this->withToken($token)
        ->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-chat.'.$conversation->id,
        ])
        ->assertForbidden();
});

it('shapes ChatMessageSent payload for Echo listeners', function () {
    $client = Client::where('mobile', '09121112233')->firstOrFail();
    $conversation = Conversation::firstOrCreate(
        ['client_id' => $client->id],
        ['status' => 'open']
    );
    $message = ChatMessage::create([
        'conversation_id' => $conversation->id,
        'sender_type' => 'client',
        'sender_id' => $client->id,
        'body' => 'سلام realtime',
    ]);

    $event = new ChatMessageSent($message);
    expect($event->broadcastAs())->toBe('chat.message.sent');
    expect($event->broadcastOn()[0]->name)->toBe('private-chat.'.$conversation->id);

    $payload = $event->broadcastWith();
    expect($payload['body'])->toBe('سلام realtime');
    expect($payload)->toHaveKeys(['photo_url', 'attachment_url', 'article', 'created_at', 'id']);
});
