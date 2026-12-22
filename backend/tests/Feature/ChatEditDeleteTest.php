<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\ChatMessage;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Staff\Models\Staff;
use Database\Seeders\CoreCatalogSeeder;
use Database\Seeders\DemoClinicSeeder;
use Database\Seeders\PermissionsAndRolesSeeder;

beforeEach(function () {
    $this->seed([PermissionsAndRolesSeeder::class, CoreCatalogSeeder::class, DemoClinicSeeder::class]);
    $this->client = Client::query()->whereHas('programs')->firstOrFail();
    $this->client->update(['chat_enabled' => true]);
    $this->conv = Conversation::firstOrCreate(['client_id' => $this->client->id], ['status' => 'open']);
    $this->conv->update(['status' => 'open']);
});

it('client edits and deletes own message; staff sees the change', function () {
    $ct = $this->client->createToken('t')->plainTextToken;
    $id = $this->withToken($ct)->postJson('/client/v1/chat/messages', ['body' => 'سلام'])->assertCreated()->json('message.id');

    $this->withToken($ct)->patchJson("/client/v1/chat/messages/{$id}", ['body' => 'سلام خانم دکتر'])
        ->assertOk()->assertJsonPath('message.body', 'سلام خانم دکتر');
    expect(ChatMessage::find($id)->edited_at)->not->toBeNull();

    $this->withToken($ct)->deleteJson("/client/v1/chat/messages/{$id}")->assertOk();
    expect(ChatMessage::find($id))->toBeNull()->and(ChatMessage::withTrashed()->find($id)->deleted_by)->toBe('client');
});

it('client cannot edit a staff message; staff can edit own and delete any', function () {
    $staffMsg = ChatMessage::create(['conversation_id' => $this->conv->id, 'sender_type' => 'staff', 'sender_id' => 1, 'body' => 'برنامه']);
    $clientMsg = ChatMessage::create(['conversation_id' => $this->conv->id, 'sender_type' => 'client', 'sender_id' => $this->client->id, 'body' => 'x']);
    $ct = $this->client->createToken('t')->plainTextToken;
    $this->withToken($ct)->patchJson("/client/v1/chat/messages/{$staffMsg->id}", ['body' => 'hack'])->assertForbidden();
    $this->withToken($ct)->deleteJson("/client/v1/chat/messages/{$staffMsg->id}")->assertForbidden();

    $pt = Staff::where('username', 'admin')->firstOrFail()->createToken('p')->plainTextToken;
    $this->withToken($pt)->patchJson("/panel/v1/chat/messages/{$staffMsg->id}", ['body' => 'برنامهٔ جدید'])->assertOk();
    $this->withToken($pt)->patchJson("/panel/v1/chat/messages/{$clientMsg->id}", ['body' => 'y'])->assertForbidden();
    $this->withToken($pt)->deleteJson("/panel/v1/chat/messages/{$clientMsg->id}")->assertOk();
    expect(ChatMessage::find($clientMsg->id))->toBeNull();
});
