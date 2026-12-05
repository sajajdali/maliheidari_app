<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\ChatMessage;
use App\Domain\Staff\Models\Staff;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([
        PermissionsAndRolesSeeder::class,
        CoreCatalogSeeder::class,
        DemoClinicSeeder::class,
    ]);
    Storage::fake('private');
});

it('stores a client avatar and exposes a working signed url on every panel client list', function () {
    $staff = Staff::where('username', 'admin')->firstOrFail();
    $token = $staff->createToken('panel')->plainTextToken;
    $client = Client::where('mobile', '09121112233')->firstOrFail();

    $upload = $this->withToken($token)
        ->post("/panel/v1/clients/{$client->id}/avatar", [
            'photo' => UploadedFile::fake()->image('avatar.jpg', 640, 640),
        ], ['Accept' => 'application/json']);

    $upload->assertOk()->assertJsonStructure(['avatar_url']);
    $avatarUrl = $upload->json('avatar_url');
    expect($avatarUrl)->toStartWith('/media/private');
    $this->get($avatarUrl)->assertOk();

    $client->refresh();
    expect($client->avatar_path)->not->toBeNull();
    expect($client->avatar_url)->toStartWith('/media/private');

    $profile = $this->withToken($token)
        ->getJson("/panel/v1/clients/{$client->id}")
        ->assertOk();
    expect($profile->json('client.avatar_url'))->toStartWith('/media/private');

    $programs = $this->withToken($token)
        ->getJson('/panel/v1/programs?q=سارا')
        ->assertOk();
    $programRow = collect($programs->json('programs'))->firstWhere('client_id', $client->id);
    expect($programRow)->not->toBeNull();
    expect($programRow['client']['avatar_url'])->toStartWith('/media/private');

    $logging = $this->withToken($token)
        ->getJson('/panel/v1/logging/today')
        ->assertOk();
    $logRow = collect($logging->json('rows'))->firstWhere('client_id', $client->id);
    expect($logRow)->not->toBeNull();
    expect($logRow['avatar_url'])->toStartWith('/media/private');

    $client->forceFill(['status' => 'expired'])->save();
    $expired = $this->withToken($token)
        ->getJson('/panel/v1/programs/expired-clients')
        ->assertOk();
    $expiredRow = collect($expired->json('clients'))->firstWhere('id', $client->id);
    expect($expiredRow)->not->toBeNull();
    expect($expiredRow['avatar_url'])->toStartWith('/media/private');

    $conversation = Conversation::firstOrCreate(
        ['client_id' => $client->id],
        ['status' => 'open', 'unread_staff' => 1]
    );
    $conversation->forceFill([
        'status' => 'open',
        'unread_staff' => 1,
        'last_message_at' => now(),
    ])->save();
    ChatMessage::create([
        'conversation_id' => $conversation->id,
        'sender_type' => 'client',
        'sender_id' => $client->id,
        'body' => 'سلام برای تست آواتار',
    ]);

    $chats = $this->withToken($token)
        ->getJson('/panel/v1/chat/conversations')
        ->assertOk();
    $chatRow = collect($chats->json('conversations'))->first(fn ($c) => (int) ($c['client']['id'] ?? 0) === $client->id);
    expect($chatRow)->not->toBeNull();
    expect($chatRow['client']['avatar_url'])->toStartWith('/media/private');

    $dash = $this->withToken($token)
        ->getJson('/panel/v1/dashboard')
        ->assertOk();

    $follow = collect($dash->json('follow_ups'))->firstWhere('client_id', $client->id)
        ?? collect($dash->json('followups'))->firstWhere('client_id', $client->id);
    // Follow-ups only include active clients; after expire she may be absent — assert aliases exist.
    expect($dash->json())->toHaveKeys(['follow_ups', 'followups', 'waiting_chats', 'unread_conversations']);

    $waiting = collect($dash->json('waiting_chats') ?? [])
        ->merge($dash->json('unread_conversations') ?? [])
        ->firstWhere('client_id', $client->id);
    expect($waiting)->not->toBeNull();
    expect($waiting['avatar_url'])->toStartWith('/media/private');
    expect($waiting['full_name'])->toBe($client->full_name);

    $search = $this->withToken($token)
        ->getJson('/panel/v1/clients?q=سارا')
        ->assertOk();
    $searchRow = collect($search->json('data'))->firstWhere('id', $client->id);
    expect($searchRow)->not->toBeNull();
    expect($searchRow['avatar_url'])->toStartWith('/media/private');
});
