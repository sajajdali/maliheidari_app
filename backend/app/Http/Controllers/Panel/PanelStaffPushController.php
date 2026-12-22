<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Messaging\Models\StaffPushSubscription;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use App\Services\Push\PushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The logged-in staff member's own devices for chat notifications. */
class PanelStaffPushController extends Controller
{
    public function __construct(private readonly PushService $push) {}

    public function config(Request $request): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();

        return response()->json([
            'configured' => $this->push->isConfigured(),
            'public_key' => $this->push->publicKey(),
            'devices' => StaffPushSubscription::where('staff_id', $staff->id)->count(),
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'starts_with:https://'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'content_encoding' => ['nullable', 'string', 'max:20'],
        ]);

        StaffPushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'staff_id' => $staff->id,
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $data['content_encoding'] ?? 'aes128gcm',
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
                'failures' => 0,
            ],
        );

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);
        StaffPushSubscription::where('staff_id', $staff->id)->where('endpoint_hash', hash('sha256', $data['endpoint']))->delete();

        return response()->json(['ok' => true]);
    }
}
