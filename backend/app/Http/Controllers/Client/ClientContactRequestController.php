<?php

namespace App\Http\Controllers\Client;

use App\Domain\Messaging\Models\ContactRequest;
use App\Http\Controllers\Controller;
use App\Support\ClinicPhones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ClientContactRequestController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:support,appointment'],
            'source' => ['nullable', 'string', 'max:40'],
            'mobile' => ['nullable', 'string', 'max:20'],
            'phone_tapped' => ['nullable', 'string', 'max:40'],
            'phone_label' => ['nullable', 'string', 'max:80'],
        ]);

        $client = Auth::guard('client')->user();
        $mobile = $data['mobile'] ?? null;
        if ($client && empty($mobile)) {
            $mobile = $client->mobile;
        }

        $row = ContactRequest::create([
            'type' => $data['type'],
            'source' => $data['source'] ?? null,
            'client_id' => $client?->id,
            'mobile' => $mobile ? mb_substr(ClinicPhones::digitsOnly($mobile) ?: $mobile, 0, 20) : null,
            'phone_tapped' => isset($data['phone_tapped']) ? mb_substr((string) $data['phone_tapped'], 0, 40) : null,
            'phone_label' => $data['phone_label'] ?? null,
            'status' => 'new',
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);

        return response()->json([
            'request' => [
                'id' => $row->id,
                'type' => $row->type,
                'status' => $row->status,
            ],
            'phones' => ClinicPhones::list(),
        ], 201);
    }
}
