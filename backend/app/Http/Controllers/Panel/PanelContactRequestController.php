<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Messaging\Models\ContactRequest;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelContactRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $type = $request->query('type');

        $q = ContactRequest::query()
            ->with([
                'client:id,first_name,last_name,mobile,code,avatar_path',
                'seenBy:id,name',
            ])
            ->orderByDesc('id');

        if (in_array($status, ['new', 'seen', 'done'], true)) {
            $q->where('status', $status);
        }
        if (in_array($type, ['support', 'appointment'], true)) {
            $q->where('type', $type);
        }

        $rows = $q->limit(200)->get();

        return response()->json([
            'requests' => $rows->map(fn (ContactRequest $r) => $this->serialize($r))->values(),
            'counts' => [
                'new' => ContactRequest::where('status', 'new')->count(),
                'seen' => ContactRequest::where('status', 'seen')->count(),
                'done' => ContactRequest::where('status', 'done')->count(),
            ],
        ]);
    }

    public function update(Request $request, ContactRequest $contactRequest): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:new,seen,done'],
        ]);

        /** @var Staff $staff */
        $staff = $request->user();
        $patch = ['status' => $data['status']];
        if ($data['status'] === 'seen' || $data['status'] === 'done') {
            $patch['seen_at'] = $contactRequest->seen_at ?? now();
            $patch['seen_by_staff_id'] = $contactRequest->seen_by_staff_id ?? $staff->id;
        }
        if ($data['status'] === 'new') {
            $patch['seen_at'] = null;
            $patch['seen_by_staff_id'] = null;
        }

        $contactRequest->update($patch);

        return response()->json([
            'request' => $this->serialize($contactRequest->fresh(['client:id,first_name,last_name,mobile,code,avatar_path', 'seenBy:id,name'])),
        ]);
    }

    private function serialize(ContactRequest $r): array
    {
        $client = $r->client;

        return [
            'id' => $r->id,
            'type' => $r->type,
            'source' => $r->source,
            'status' => $r->status,
            'mobile' => $r->mobile,
            'phone_tapped' => $r->phone_tapped,
            'phone_label' => $r->phone_label,
            'ip' => $r->ip,
            'created_at' => $r->created_at?->toIso8601String(),
            'seen_at' => $r->seen_at?->toIso8601String(),
            'seen_by' => $r->seenBy ? ['id' => $r->seenBy->id, 'name' => $r->seenBy->name] : null,
            'client' => $client ? [
                'id' => $client->id,
                'code' => $client->code,
                'full_name' => trim(($client->first_name ?? '').' '.($client->last_name ?? '')),
                'mobile' => $client->mobile,
                'avatar_url' => $client->avatar_url,
            ] : null,
        ];
    }
}
