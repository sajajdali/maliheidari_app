<?php

namespace App\Events;

use App\Domain\Messaging\Models\ChatMessage;
use App\Services\Media\SignedMediaUrl;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChatMessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly ChatMessage $message) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('chat.'.$this->message->conversation_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'chat.message.sent';
    }

    public function broadcastWith(): array
    {
        $photoUrl = $this->message->attachment_path
            ? SignedMediaUrl::forPath($this->message->attachment_path)
            : null;

        $article = null;
        if ($this->message->article_id) {
            $art = $this->message->article()->with('category')->first();
            if ($art) {
                $article = [
                    'id' => $art->id,
                    'slug' => $art->slug,
                    'title' => $art->title,
                    'read_minutes' => $art->read_minutes,
                    'category' => $art->category?->name,
                    'cover_url' => $art->cover_path
                        ? SignedMediaUrl::forPath($art->cover_path)
                        : '/assets/2868d8d23f989ae00bfdeaca8e32cc49.jpg',
                ];
            }
        }

        return [
            'id' => $this->message->id,
            'conversation_id' => $this->message->conversation_id,
            'sender_type' => $this->message->sender_type,
            'sender_id' => $this->message->sender_id,
            'body' => $this->message->body,
            'photo_url' => $photoUrl,
            'attachment_url' => $photoUrl,
            'article' => $article,
            'read_at' => $this->message->read_at?->toIso8601String(),
            'created_at' => $this->message->created_at?->toIso8601String(),
        ];
    }
}
