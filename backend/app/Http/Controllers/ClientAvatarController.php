<?php

namespace App\Http\Controllers;

use App\Domain\Clients\Models\Client;
use App\Domain\Staff\Models\AuditLog;
use App\Domain\Staff\Models\Staff;
use App\Services\Media\ImageOptimizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Profile photo of a client: uploaded by staff in the panel or by the client in the app. Always stored as a square WebP. */
class ClientAvatarController extends Controller
{
    private const RULES = ['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,bmp,avif', 'max:12288']];

    public function __construct(private readonly ImageOptimizer $images) {}

    public function panelStore(Request $request, Client $client): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.edit'), 403);
        $request->validate(self::RULES);
        $url = $this->replace($client, $request);
        AuditLog::record($staff, 'client.avatar_updated', $client, null, ['avatar_path' => $client->avatar_path], $request->ip());

        return response()->json(['avatar_url' => $url]);
    }

    public function panelDestroy(Request $request, Client $client): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.edit'), 403);
        $this->remove($client);
        AuditLog::record($staff, 'client.avatar_removed', $client, null, null, $request->ip());

        return response()->json(['avatar_url' => null]);
    }

    public function clientStore(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $request->validate(self::RULES);

        return response()->json(['avatar_url' => $this->replace($client, $request)]);
    }

    public function clientDestroy(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $this->remove($client);

        return response()->json(['avatar_url' => null]);
    }

    private function replace(Client $client, Request $request): ?string
    {
        $stored = $this->images->store($request->file('photo'), "avatars/{$client->id}", 'avatar');
        abort_unless($stored['converted'], 422, 'این فایل عکس قابل‌خواندن نیست. یک عکس JPG، PNG یا WebP انتخاب کنید.');
        $old = $client->avatar_path;
        $client->forceFill(['avatar_path' => $stored['path']])->save();
        if ($old && $old !== $stored['path']) {
            Storage::disk('private')->delete($old);
        }

        return $client->avatar_url;
    }

    private function remove(Client $client): void
    {
        if ($client->avatar_path) {
            Storage::disk('private')->delete($client->avatar_path);
        }
        $client->forceFill(['avatar_path' => null])->save();
    }
}
