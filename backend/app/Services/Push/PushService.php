<?php

namespace App\Services\Push;

use App\Domain\Billing\Models\Setting;
use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Messaging\Models\PushLog;
use App\Domain\Messaging\Models\PushSubscription;
use App\Services\AI\AiSocksProxy;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Real OS notifications (lock screen, app icon) via the standard Web Push protocol.
 * Google (FCM), Apple and Mozilla push services are reached through the same SOCKS
 * proxy configured for AI («تنظیمات › هوش مصنوعی»), because they are blocked from Iran.
 */
class PushService
{
    public const CATEGORIES = ['reminders', 'messages', 'chat'];

    public const ICON = '/icons/pwa-192.png?v=7';

    public const BADGE = '/icons/badge-96.png?v=1';

    /** Seconds a push may wait on the push service if the phone is offline. */
    private const TTL = ['reminders' => 6 * 3600, 'messages' => 3 * 86400, 'chat' => 3 * 86400, 'test' => 3600];

    private const DROP_AFTER_FAILURES = 10;

    public function isConfigured(): bool
    {
        return (string) config('services.webpush.public_key') !== '' && (string) config('services.webpush.private_key') !== '';
    }

    public static function enabled(): bool
    {
        return filter_var(Setting::getValue('push.enabled', true), FILTER_VALIDATE_BOOLEAN);
    }

    public static function usesProxy(): bool
    {
        return filter_var(Setting::getValue('push.use_proxy', true), FILTER_VALIDATE_BOOLEAN);
    }

    public static function proxyUrl(): ?string
    {
        return self::usesProxy() ? AiSocksProxy::proxyUrl() : null;
    }

    public function publicKey(): ?string
    {
        return config('services.webpush.public_key') ?: null;
    }

    /** reminders = automatic nudges; messages = clinic messages; chat = consultant chat. */
    public static function categoryForKind(?string $kind): string
    {
        return match ($kind) {
            'reminder', 'encourage' => 'reminders',
            'chat' => 'chat',
            default => 'messages',
        };
    }

    /** @return array{reminders: bool, messages: bool, chat: bool} */
    public static function prefsFor(Client $client): array
    {
        $saved = is_array($client->push_prefs) ? $client->push_prefs : [];
        $out = [];
        foreach (self::CATEGORIES as $cat) {
            $out[$cat] = array_key_exists($cat, $saved) ? (bool) $saved[$cat] : true;
        }

        return $out;
    }

    /** Payload for an inbox message (broadcasts, auto-rules, renew, articles…). */
    public function payloadForInbox(InboxMessage $m): array
    {
        return $this->payload(
            title: (string) ($m->title ?: config('services.clinic.name', 'Heidari Diet')),
            body: (string) $m->body,
            url: $m->action_url ?: '/messages',
            tag: 'inbox-'.$m->id,
            kind: (string) $m->kind,
            clientId: (int) $m->client_id,
        );
    }

    public function payload(string $title, string $body, string $url = '/home', ?string $tag = null, string $kind = 'message', ?int $clientId = null, ?string $image = null): array
    {
        return array_filter([
            'title' => Str::limit(trim(strip_tags($title)), 80, '…'),
            'body' => Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($body)) ?? ''), 180, '…'),
            'url' => $this->safeUrl($url),
            'tag' => $tag ?: 'hd-'.Str::random(6),
            'kind' => $kind,
            'icon' => self::ICON,
            'badge' => self::BADGE,
            'image' => $image,
            'badge_count' => $clientId ? $this->unreadCount($clientId) : null,
            'ts' => now()->getTimestampMs(),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Send many notifications in one concurrent batch.
     *
     * @param  list<array{client_id:int, payload:array, category:string}>  $items
     * @return array{sent:int, failed:int, expired:int, skipped:int, devices:int, errors:list<string>, nids:list<string>}
     */
    public function sendMany(array $items): array
    {
        $stats = ['sent' => 0, 'failed' => 0, 'expired' => 0, 'skipped' => 0, 'devices' => 0, 'errors' => [], 'nids' => []];
        if ($items === [] || ! $this->isConfigured()) {
            return $stats;
        }
        $forced = array_filter($items, fn ($i) => $i['category'] === 'test');
        if (! self::enabled() && count($forced) === 0) {
            return $stats;
        }

        $clientIds = array_values(array_unique(array_map(fn ($i) => (int) $i['client_id'], $items)));
        $clients = Client::query()->whereIn('id', $clientIds)->get(['id', 'push_prefs'])->keyBy('id');
        $subs = PushSubscription::query()->whereIn('client_id', $clientIds)->get()->groupBy('client_id');

        $webPush = $this->makeWebPush();
        /** @var array<string, list<array{sub: PushSubscription, item: array}>> $pending */
        $pending = [];

        foreach ($items as $item) {
            $isTest = $item['category'] === 'test';
            if (! $isTest && ! self::enabled()) {
                continue;
            }
            $client = $clients->get((int) $item['client_id']);
            if (! $client) {
                continue;
            }
            if (! $isTest && ! (self::prefsFor($client)[$item['category']] ?? true)) {
                $stats['skipped']++;

                continue;
            }
            foreach ($subs->get($client->id, collect()) as $sub) {
                $options = [
                    'TTL' => self::TTL[$item['category']] ?? 86400,
                    'urgency' => 'high',
                ];
                if ($item['category'] === 'chat') {
                    $options['topic'] = 'chat'; // collapses unseen chat pushes on the push service
                }
                // per-device receipt id: the service worker posts it back to /push/ack when it arrives
                $nid = Str::random(24);
                $payload = $item['payload'] + ['nid' => $nid];
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $sub->endpoint,
                        'publicKey' => $sub->public_key,
                        'authToken' => $sub->auth_token,
                        'contentEncoding' => $sub->content_encoding ?: 'aes128gcm',
                    ]),
                    json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $options,
                );
                $pending[$sub->endpoint][] = ['sub' => $sub, 'item' => $item + ['nid' => $nid]];
                $stats['devices']++;
            }
        }

        if ($stats['devices'] === 0) {
            return $stats;
        }

        $started = microtime(true);
        try {
            foreach ($webPush->flush(100) as $report) {
                $entry = array_shift($pending[$report->getEndpoint()]);
                if (! $entry) {
                    continue;
                }
                $this->handleReport($report, $entry['sub'], $entry['item'], $stats, $started);
            }
        } catch (Throwable $e) {
            Log::warning('push.flush_failed', ['error' => $e->getMessage()]);
            foreach ($pending as $entries) {
                foreach ($entries as $entry) {
                    $stats['failed']++;
                    $this->log($entry['sub'], $entry['item'], 'failed', $this->shortError($e->getMessage()), $started);
                }
            }
            $stats['errors'][] = $this->shortError($e->getMessage());
        }

        $stats['errors'] = array_values(array_unique($stats['errors']));

        return $stats;
    }

    public function sendToClient(int $clientId, array $payload, string $category): array
    {
        return $this->sendMany([['client_id' => $clientId, 'payload' => $payload, 'category' => $category]]);
    }

    /**
     * Notify panel staff devices (e.g. «سارا پیام داد»). Expired devices are removed.
     *
     * @param  list<int>  $staffIds
     * @return array{sent:int, failed:int, devices:int}
     */
    public function sendToStaff(array $staffIds, string $title, string $body, string $url, string $tag): array
    {
        $stats = ['sent' => 0, 'failed' => 0, 'devices' => 0];
        if ($staffIds === [] || ! $this->isConfigured()) {
            return $stats;
        }
        $subs = \App\Domain\Messaging\Models\StaffPushSubscription::query()->whereIn('staff_id', $staffIds)->get();
        if ($subs->isEmpty()) {
            return $stats;
        }
        $payload = json_encode([
            'title' => Str::limit(trim(strip_tags($title)), 80, '…'),
            'body' => Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($body)) ?? ''), 180, '…'),
            'url' => str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : '/',
            'tag' => $tag,
            'icon' => '/icons/apple-touch-icon.png',
            'ts' => now()->getTimestampMs(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $webPush = $this->makeWebPush();
        $byEndpoint = [];
        foreach ($subs as $sub) {
            $webPush->queueNotification(
                Subscription::create([
                    'endpoint' => $sub->endpoint,
                    'publicKey' => $sub->public_key,
                    'authToken' => $sub->auth_token,
                    'contentEncoding' => $sub->content_encoding ?: 'aes128gcm',
                ]),
                $payload,
                ['TTL' => 3600, 'urgency' => 'high', 'topic' => 'chat'],
            );
            $byEndpoint[$sub->endpoint] = $sub;
            $stats['devices']++;
        }
        try {
            foreach ($webPush->flush(100) as $report) {
                $sub = $byEndpoint[$report->getEndpoint()] ?? null;
                if (! $sub) {
                    continue;
                }
                if ($report->isSuccess()) {
                    $stats['sent']++;
                    $sub->forceFill(['last_success_at' => now(), 'failures' => 0])->save();
                } elseif ($report->isSubscriptionExpired()) {
                    $stats['failed']++;
                    $sub->delete();
                } else {
                    $stats['failed']++;
                    $sub->forceFill(['failures' => (int) $sub->failures + 1])->save();
                }
            }
        } catch (Throwable $e) {
            Log::warning('push.staff_flush_failed', ['error' => $e->getMessage()]);
        }

        return $stats;
    }

    /** Unread inbox + unread chat — shown as the app-icon badge. */
    public function unreadCount(int $clientId): int
    {
        $inbox = InboxMessage::where('client_id', $clientId)->whereNull('read_at')->count();
        $chat = (int) (Conversation::where('client_id', $clientId)->value('unread_client') ?? 0);

        return $inbox + $chat;
    }

    private function handleReport($report, PushSubscription $sub, array $item, array &$stats, float $started): void
    {
        if ($report->isSuccess()) {
            $stats['sent']++;
            if (! empty($item['nid'])) {
                $stats['nids'][] = $item['nid'];
            }
            $sub->forceFill(['last_success_at' => now(), 'failures' => 0, 'last_error' => null])->save();
            $this->log($sub, $item, 'sent', null, $started);

            return;
        }

        $reason = $this->shortError($report->getReason());
        if ($report->isSubscriptionExpired()) {
            // 404/410: the user uninstalled the app or revoked permission.
            $stats['expired']++;
            $this->log($sub, $item, 'expired', $reason, $started);
            $sub->delete();

            return;
        }

        $stats['failed']++;
        $stats['errors'][] = $reason;
        $failures = (int) $sub->failures + 1;
        $this->log($sub, $item, 'failed', $reason, $started);
        if ($failures >= self::DROP_AFTER_FAILURES && (! $sub->last_success_at || $sub->last_success_at->lt(now()->subDays(14)))) {
            $sub->delete();

            return;
        }
        $sub->forceFill(['failures' => $failures, 'last_failure_at' => now(), 'last_error' => $reason])->save();
    }

    private function log(PushSubscription $sub, array $item, string $status, ?string $error, float $started): void
    {
        try {
            PushLog::create([
                'client_id' => $sub->client_id,
                'push_subscription_id' => $sub->id,
                'nid' => $item['nid'] ?? null,
                'category' => $item['category'],
                'kind' => $item['payload']['kind'] ?? null,
                'title' => Str::limit((string) ($item['payload']['title'] ?? ''), 185, '…'),
                'status' => $status,
                'platform' => $sub->platform,
                'error' => $error,
                'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            ]);
        } catch (Throwable) {
            // logging must never break delivery
        }
    }

    private function makeWebPush(): WebPush
    {
        $clientOptions = ['connect_timeout' => 10];
        if ($proxy = self::proxyUrl()) {
            $clientOptions['proxy'] = $proxy;
        }

        $webPush = new WebPush(
            ['VAPID' => [
                'subject' => (string) config('services.webpush.subject'),
                'publicKey' => (string) config('services.webpush.public_key'),
                'privateKey' => (string) config('services.webpush.private_key'),
            ]],
            [],
            (int) config('services.webpush.timeout', 20),
            $clientOptions,
        );
        $webPush->setReuseVAPIDHeaders(true);

        return $webPush;
    }

    /** Only same-app paths are allowed as click targets. */
    private function safeUrl(string $url): string
    {
        $url = trim($url);

        return ($url !== '' && str_starts_with($url, '/') && ! str_starts_with($url, '//')) ? $url : '/home';
    }

    private function shortError(string $message): string
    {
        $message = preg_replace('/\s+/', ' ', $message) ?? $message;
        if (str_contains($message, 'cURL error 7') || str_contains($message, 'cURL error 97') || str_contains(strtolower($message), 'proxy')) {
            return 'اتصال به پروکسی برقرار نشد — تنظیمات پروکسی هوش مصنوعی را بررسی کنید.';
        }
        if (str_contains($message, 'cURL error 28')) {
            return 'زمان اتصال به سرور اعلان تمام شد (پروکسی یا اینترنت سرور).';
        }
        if (str_contains($message, '403')) {
            return 'سرور اعلان درخواست را رد کرد (403) — احتمالاً بدون پروکسی ارسال شده یا کلید VAPID عوض شده است.';
        }

        return Str::limit($message, 240, '…');
    }
}
