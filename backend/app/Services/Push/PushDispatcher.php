<?php

namespace App\Services\Push;

use App\Domain\Messaging\Models\ChatMessage;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Staff\Models\Staff;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Collects notifications produced during a request / command / job and sends them in one
 * concurrent batch at the end (after the HTTP response has been sent to the browser),
 * so a broadcast to hundreds of clients never slows the panel down and no queue worker is needed.
 */
class PushDispatcher
{
    private const FLUSH_AT = 200;

    /** @var list<array{client_id:int, payload:array, category:string}> */
    private array $buffer = [];

    public function __construct(private readonly PushService $push) {}

    public function onInboxCreated(InboxMessage $message): void
    {
        if (! $message->client_id) {
            return;
        }
        $this->queue((int) $message->client_id, $this->push->payloadForInbox($message), PushService::categoryForKind($message->kind));
    }

    public function onChatCreated(ChatMessage $message): void
    {
        if ($message->sender_type !== 'staff') {
            return; // client's own messages and system lines never notify the client
        }
        $clientId = (int) ($message->conversation?->client_id ?? 0);
        if (! $clientId) {
            return;
        }

        $staffName = trim((string) (Staff::whereKey($message->sender_id)->value('name') ?? ''));
        $body = trim((string) $message->body);
        if ($body === '' && $message->attachment_path) {
            $body = '📷 یک عکس فرستاد';
        } elseif ($body === '' && $message->article_id) {
            $body = '📄 یک مطلب برایتان فرستاد';
        }

        $this->queue($clientId, $this->push->payload(
            title: $staffName !== '' ? $staffName.' · کلینیک حیدری' : 'پیام جدید از کلینیک',
            body: Str::limit($body !== '' ? $body : 'پیام جدید دارید', 180, '…'),
            url: '/chat',
            tag: 'chat',
            kind: 'chat',
            clientId: $clientId,
        ), 'chat');
    }

    public function queue(int $clientId, array $payload, string $category): void
    {
        if (! $this->push->isConfigured()) {
            return;
        }
        $this->buffer[] = ['client_id' => $clientId, 'payload' => $payload, 'category' => $category];
        if (count($this->buffer) >= self::FLUSH_AT) {
            $this->flush();
        }
    }

    public function flush(): void
    {
        if ($this->buffer === []) {
            return;
        }
        $items = $this->buffer;
        $this->buffer = [];
        try {
            $this->push->sendMany($items);
        } catch (Throwable $e) {
            Log::warning('push.dispatch_failed', ['error' => $e->getMessage(), 'count' => count($items)]);
        }
    }
}
