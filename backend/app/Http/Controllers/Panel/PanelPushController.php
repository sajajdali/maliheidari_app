<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\PushLog;
use App\Domain\Messaging\Models\PushSubscription;
use App\Domain\Staff\Models\AuditLog;
use App\Http\Controllers\Controller;
use App\Services\AI\AiSocksProxy;
use App\Services\Push\PushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Panel view of phone notifications: per-client devices, test sends, global stats. */
class PanelPushController extends Controller
{
    public function __construct(private readonly PushService $push) {}

    public function client(Request $request, Client $client): JsonResponse
    {
        abort_unless($request->user()->canAccessClient($client, 'clients.view'), 403);

        $devices = PushSubscription::where('client_id', $client->id)->orderByDesc('updated_at')->get()
            ->map(fn (PushSubscription $s) => [
                'id' => $s->id,
                'label' => $s->deviceLabel(),
                'platform' => $s->platform,
                'standalone' => $s->standalone,
                'created_at' => $s->created_at?->toIso8601String(),
                'last_success_at' => $s->last_success_at?->toIso8601String(),
                'failures' => $s->failures,
                'last_error' => $s->last_error,
            ]);

        $logs = PushLog::where('client_id', $client->id)->orderByDesc('id')->limit(15)->get()
            ->map(fn (PushLog $l) => [
                'id' => $l->id,
                'title' => $l->title,
                'category' => $l->category,
                'status' => $l->status,
                'platform' => $l->platform,
                'error' => $l->error,
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'configured' => $this->push->isConfigured(),
            'enabled' => PushService::enabled(),
            'prefs' => PushService::prefsFor($client),
            'devices' => $devices,
            'logs' => $logs,
        ]);
    }

    public function testClient(Request $request, Client $client): JsonResponse
    {
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.view'), 403);
        abort_unless($this->push->isConfigured(), 422, 'کلیدهای اعلان (VAPID) روی سرور ساخته نشده است.');
        abort_if($client->pushSubscriptions()->count() === 0, 422, 'این مراجع هنوز اعلان را روی گوشی‌اش فعال نکرده است.');

        $result = $this->push->sendToClient($client->id, $this->push->payload(
            title: 'سلام '.$client->first_name.' 👋',
            body: 'این یک اعلان آزمایشی از کلینیک حیدری است. اگر این را می‌بینید، اعلان‌ها درست کار می‌کند.',
            url: '/home',
            tag: 'test',
            kind: 'test',
            clientId: $client->id,
        ), 'test');

        AuditLog::record($staff, 'push.test_sent', $client, null, ['sent' => $result['sent'], 'failed' => $result['failed']], $request->ip());

        return response()->json($result + ['ok' => $result['sent'] > 0]);
    }

    public function removeDevice(Request $request, Client $client, PushSubscription $subscription): JsonResponse
    {
        abort_unless($request->user()->canAccessClient($client, 'clients.edit'), 403);
        abort_unless($subscription->client_id === $client->id, 404);
        $subscription->delete();

        return response()->json(['ok' => true]);
    }

    /** Settings › اعلان‌ها */
    public function overview(): JsonResponse
    {
        $proxy = AiSocksProxy::settingsSnapshot();
        $since = now()->subDays(7);

        return response()->json([
            'configured' => $this->push->isConfigured(),
            'enabled' => PushService::enabled(),
            'use_proxy' => PushService::usesProxy(),
            'proxy_ready' => AiSocksProxy::proxyUrl() !== null,
            'proxy_label' => $proxy['host'] !== '' ? $proxy['host'].':'.$proxy['port'] : null,
            'public_key' => $this->push->publicKey(),
            'stats' => [
                'clients' => PushSubscription::distinct('client_id')->count('client_id'),
                'active_clients' => Client::where('status', 'active')->count(),
                'devices' => PushSubscription::count(),
                'android' => PushSubscription::where('platform', 'android')->count(),
                'ios' => PushSubscription::where('platform', 'ios')->count(),
                'sent_7d' => PushLog::where('status', 'sent')->where('created_at', '>=', $since)->count(),
                'failed_7d' => PushLog::where('status', 'failed')->where('created_at', '>=', $since)->count(),
                'expired_7d' => PushLog::where('status', 'expired')->where('created_at', '>=', $since)->count(),
            ],
            'last_error' => PushLog::where('status', 'failed')->latest('id')->value('error'),
        ]);
    }
}
