<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Staff\Models\Staff;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Private chat channel: clients own the conversation; staff need chat.reply
| (or scoped chat.reply.own for assigned clients).
|
*/

Broadcast::channel('chat.{conversationId}', function ($user, int|string $conversationId) {
    $conversation = Conversation::query()->with('client')->find($conversationId);
    if (! $conversation) {
        return false;
    }

    if ($user instanceof Client) {
        return (int) $conversation->client_id === (int) $user->id;
    }

    if ($user instanceof Staff) {
        if (! $conversation->client) {
            return false;
        }

        return $user->canAccessClient($conversation->client, 'chat.reply');
    }

    return false;
});
