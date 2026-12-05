<?php

namespace App\Http\Controllers\Client;

use App\Domain\Clients\Models\Client;
use App\Domain\Content\Models\Article;
use App\Domain\Messaging\Models\ChatMessage;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\InboxMessage;
use App\Events\ChatMessageSent;
use App\Http\Controllers\Controller;
use App\Services\Media\SignedMediaUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientChatController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $conversation = Conversation::firstOrCreate(
            ['client_id' => $client->id],
            ['status' => $client->chat_enabled ? 'open' : 'closed']
        );

        $conversation->messages()
            ->where('sender_type', 'staff')
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
        $conversation->update(['unread_client' => 0]);

        $messages = $conversation->messages()->orderBy('id')->limit(150)->get();
        $articleIds = $messages->pluck('article_id')->filter()->unique()->all();
        $articles = $articleIds ? Article::with('category')->whereIn('id', $articleIds)->get()->keyBy('id') : collect();

        $isOpen = $client->chat_enabled && $conversation->status === 'open';
        $unreadInbox = InboxMessage::where('client_id', $client->id)->whereNull('read_at')->count();

        return response()->json([
            'chat_enabled' => $isOpen,
            'conversation_id' => $conversation->id,
            'closed_at' => $conversation->closed_at?->toIso8601String(),
            'unread_inbox' => $unreadInbox,
            'messages' => $messages->map(fn (ChatMessage $m) => $this->serializeMessage($m, $articles)),
        ]);
    }

    public function storeMessage(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $conversation = Conversation::firstOrCreate(
            ['client_id' => $client->id],
            ['status' => $client->chat_enabled ? 'open' : 'closed']
        );

        if (! $client->chat_enabled || $conversation->status === 'closed') {
            return response()->json([
                'message' => 'امکان ارسال پیام در حال حاضر بسته است. در صورت نیاز می‌توانید پیام‌های قبلی را مشاهده کنید.',
                'code' => 'chat_closed',
            ], 403);
        }

        $data = $request->validate([
            'body' => ['required_without:photo', 'nullable', 'string', 'max:2000'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,bmp,avif', 'max:10240'],
        ]);

        $attachmentPath = null;
        if ($request->hasFile('photo')) {
            $attachmentPath = app(\App\Services\Media\ImageOptimizer::class)->store($request->file('photo'), "chat/{$client->id}", 'chat')['path'];
        }

        $msg = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'client',
            'sender_id' => $client->id,
            'body' => trim((string) ($data['body'] ?? '')),
            'attachment_path' => $attachmentPath,
        ]);

        $conversation->increment('unread_staff');
        $conversation->update(['last_message_at' => now()]);

        try {
            broadcast(new ChatMessageSent($msg));
        } catch (\Throwable) {
            // Optional Reverb
        }

        return response()->json(['message' => $this->serializeMessage($msg, collect())], 201);
    }

    private function serializeMessage(ChatMessage $m, $articles): array
    {
        $art = $m->article_id ? $articles->get($m->article_id) : null;

        $photoUrl = $m->attachment_path ? SignedMediaUrl::forPath($m->attachment_path) : null;

        return [
            'id' => $m->id,
            'conversation_id' => $m->conversation_id,
            'sender_type' => $m->sender_type,
            'sender_id' => $m->sender_id,
            'body' => $m->body,
            'photo_url' => $photoUrl,
            'attachment_url' => $photoUrl,
            'article' => $art ? [
                'id' => $art->id,
                'slug' => $art->slug,
                'title' => $art->title,
                'read_minutes' => $art->read_minutes,
                'category' => $art->category?->name,
                'cover_url' => $art->cover_path ? SignedMediaUrl::forPath($art->cover_path) : '/assets/2868d8d23f989ae00bfdeaca8e32cc49.jpg',
            ] : null,
            'read_at' => $m->read_at?->toIso8601String(),
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }
}
