<?php

namespace App\Http\Controllers\Client;

use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\PushLog;
use App\Domain\Messaging\Models\PushSubscription;
use App\Http\Controllers\Controller;
use App\Services\Push\PushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Client side of real phone notifications (Web Push). */
class ClientPushController extends Controller
{
    public function __construct(private readonly PushService $push) {}

    public function config(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();

        return response()->json([
            'enabled' => $this->push->isConfigured() && PushService::enabled(),
            'public_key' => $this->push->publicKey(),
            'prefs' => PushService::prefsFor($client),
            'devices' => $client->pushSubscriptions()->count(),
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $data = $this->validateSubscription($request);

        $sub = $this->upsert($client->id, $data, $request);

        return response()->json(['ok' => true, 'id' => $sub->id, 'devices' => $client->pushSubscriptions()->count()]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);

        PushSubscription::where('client_id', $client->id)
            ->where('endpoint_hash', PushSubscription::hashEndpoint($data['endpoint']))
            ->delete();

        return response()->json(['ok' => true, 'devices' => $client->pushSubscriptions()->count()]);
    }

    /**
     * Called by the service worker when the browser rotates the subscription
     * (pushsubscriptionchange). No auth token is available there, so the old
     * endpoint — a long unguessable URL only the device knows — identifies it.
     */
    public function resubscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'old_endpoint' => ['required', 'string', 'max:2000'],
            'endpoint' => ['required', 'url', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        $old = PushSubscription::where('endpoint_hash', PushSubscription::hashEndpoint($data['old_endpoint']))->first();
        abort_unless($old, 404);

        $this->upsert((int) $old->client_id, $data + ['platform' => $old->platform, 'standalone' => $old->standalone], $request);
        if ($old->endpoint !== $data['endpoint']) {
            $old->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function updatePrefs(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $data = $request->validate([
            'reminders' => ['sometimes', 'boolean'],
            'messages' => ['sometimes', 'boolean'],
            'chat' => ['sometimes', 'boolean'],
        ]);
        $client->update(['push_prefs' => array_merge(PushService::prefsFor($client), $data)]);

        return response()->json(['prefs' => PushService::prefsFor($client->fresh())]);
    }

    public function test(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        abort_unless($this->push->isConfigured(), 422, 'ارسال اعلان روی سرور هنوز راه‌اندازی نشده است.');
        abort_if($client->pushSubscriptions()->count() === 0, 422, 'هنوز اعلان روی این گوشی فعال نشده است.');

        $result = $this->push->sendToClient($client->id, $this->push->payload(
            title: 'اعلان‌ها فعال است ✅',
            body: 'از این به بعد یادآوری‌ها و پیام‌های کلینیک حیدری همین‌جا، حتی وقتی گوشی قفل است، می‌رسد.',
            url: '/profile',
            tag: 'test',
            kind: 'test',
            clientId: $client->id,
        ), 'test');

        return response()->json($result + ['ok' => $result['sent'] > 0]);
    }

    /** Service worker receipt: the push really reached this device (no auth; nid is a 24-char secret). */
    public function ack(Request $request): JsonResponse
    {
        $data = $request->validate(['nid' => ['required', 'string', 'size:24', 'alpha_num']]);
        PushLog::where('nid', $data['nid'])->whereNull('delivered_at')->update(['delivered_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** Did the test notification reach each device? (polled by the app for a few seconds after «ارسال آزمایشی») */
    public function testStatus(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $data = $request->validate(['nids' => ['required', 'array', 'max:10'], 'nids.*' => ['string', 'size:24']]);
        $logs = PushLog::where('client_id', $client->id)->whereIn('nid', $data['nids'])->get(['nid', 'platform', 'delivered_at']);

        return response()->json([
            'devices' => $logs->map(fn ($l) => ['platform' => $l->platform, 'delivered' => $l->delivered_at !== null])->values(),
            'delivered' => $logs->whereNotNull('delivered_at')->count(),
            'total' => $logs->count(),
        ]);
    }

    private function validateSubscription(Request $request): array
    {
        return $request->validate([
            'endpoint' => ['required', 'url', 'max:2000', 'starts_with:https://'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', 'in:aes128gcm,aesgcm'],
            'platform' => ['nullable', 'in:android,ios,desktop,other'],
            'standalone' => ['nullable', 'boolean'],
        ]);
    }

    private function upsert(int $clientId, array $data, Request $request): PushSubscription
    {
        $ua = (string) $request->userAgent();

        // One device = one row. If another account used this phone before, the device now belongs to this client.
        return PushSubscription::updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($data['endpoint'])],
            [
                'client_id' => $clientId,
                'endpoint' => trim($data['endpoint']),
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['content_encoding'] ?? 'aes128gcm',
                'platform' => $data['platform'] ?? $this->guessPlatform($ua),
                'browser' => $this->guessBrowser($ua),
                'user_agent' => mb_substr($ua, 0, 250),
                'standalone' => (bool) ($data['standalone'] ?? false),
                'failures' => 0,
                'last_error' => null,
            ],
        );
    }

    private function guessPlatform(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => 'ios',
            (bool) preg_match('/Android/i', $ua) => 'android',
            (bool) preg_match('/Windows|Macintosh|Linux|CrOS/i', $ua) => 'desktop',
            default => 'other',
        };
    }

    private function guessBrowser(string $ua): ?string
    {
        return match (true) {
            (bool) preg_match('/SamsungBrowser/i', $ua) => 'Samsung Internet',
            (bool) preg_match('/EdgA?\//i', $ua) => 'Edge',
            (bool) preg_match('/Firefox|FxiOS/i', $ua) => 'Firefox',
            (bool) preg_match('/OPR\//i', $ua) => 'Opera',
            (bool) preg_match('/CriOS|Chrome/i', $ua) => 'Chrome',
            (bool) preg_match('/Safari/i', $ua) => 'Safari',
            default => null,
        };
    }
}
