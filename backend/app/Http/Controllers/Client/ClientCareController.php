<?php

namespace App\Http\Controllers\Client;

use App\Domain\Care\Models\FollowUpRun;
use App\Domain\Care\Models\SessionRequest;
use App\Domain\Care\Services\CareService;
use App\Domain\Care\Services\CareSettings;
use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\ChatMessage;
use App\Domain\Messaging\Models\Conversation;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientCareController extends Controller
{
    public function __construct(private readonly CareService $care) {}

    /** +1 / -1 glass of water for a day (default today). */
    public function water(Request $request): JsonResponse
    {
        $data = $request->validate([
            'delta' => ['required', 'integer', 'between:-5,5'],
            'day' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $day = $this->day($data['day'] ?? null);
        $h = $this->care->addWater($request->user(), $day, (int) $data['delta']);

        return response()->json(['day' => $day, 'glasses' => (int) $h->water_glasses, 'target' => (int) $h->water_target]);
    }

    public function walk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'walked' => ['required', 'boolean'],
            'day' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $day = $this->day($data['day'] ?? null);
        $h = $this->care->setWalk($request->user(), $day, (bool) $data['walked']);

        return response()->json(['day' => $day, 'walked' => $h->walked]);
    }

    /** One-tap answer to the periodic "how are you?" check-in; bad answers also land in the clinic chat. */
    public function answerCheckin(Request $request, FollowUpRun $run): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        abort_unless($run->client_id === $client->id && $run->kind === 'checkin', 404);
        $data = $request->validate([
            'response' => ['required', 'in:good,ok,bad'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $run->update(['response' => $data['response'], 'response_note' => $data['note'] ?? null, 'responded_at' => now()]);

        if ($data['response'] !== 'good' || ! empty($data['note'])) {
            $label = ['good' => 'خوبم 😊', 'ok' => 'معمولی‌ام 😐', 'bad' => 'خوب نیستم 😔'][$data['response']];
            $conversation = Conversation::firstOrCreate(['client_id' => $client->id], ['status' => 'open']);
            ChatMessage::create([
                'conversation_id' => $conversation->id,
                'sender_type' => 'client',
                'sender_id' => $client->id,
                'body' => trim("پاسخ احوال‌پرسی: {$label}\n".($data['note'] ?? '')),
            ]);
            $conversation->increment('unread_staff');
            $conversation->update(['last_message_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    /** Sizes, InBody sheets, body schematic inputs and weight history. */
    public function progress(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();

        return response()->json([
            'areas' => CareSettings::get('areas'),
            'progress' => $this->care->progress($client),
            'body' => $this->care->bodyShape($client),
            'measurements' => $this->care->measurementHistory($client),
            'inbody' => $this->care->inbodyReports($client),
            'weights' => $client->weightEntries()->get(['weight_kg', 'recorded_on'])->map(fn ($w) => [
                'date' => $w->recorded_on?->toDateString(),
                'weight_kg' => (float) $w->weight_kg,
            ])->values(),
        ]);
    }

    public function sessions(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();

        return response()->json($this->care->sessionsPayload($client));
    }

    /** Client asks the clinic for a session; one open request at a time (re-sending updates it). */
    public function requestSession(Request $request): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $data = $request->validate([
            'treatment' => ['nullable', 'string', 'max:80'],
            'when' => ['required', 'in:asap,this_week,next_week,date'],
            'preferred_date' => ['nullable', 'required_if:when,date', 'date_format:Y-m-d', 'after_or_equal:today'],
            'time_pref' => ['required', 'in:morning,noon,evening,any'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $req = SessionRequest::where('client_id', $client->id)->where('status', 'pending')->first() ?? new SessionRequest(['client_id' => $client->id]);
        $req->fill([
            'treatment' => $data['treatment'] ?? null,
            'when' => $data['when'],
            'preferred_date' => $data['when'] === 'date' ? $data['preferred_date'] : null,
            'time_pref' => $data['time_pref'],
            'note' => $data['note'] ?? null,
            'status' => 'pending',
        ])->save();

        // the secretary sees it in the client file and in the chat centre
        $card = $req->toCard();
        $when = $card['when'] === 'date' && $card['preferred_date'] ? $this->care->jalali($card['preferred_date']) : $card['when_text'];
        $conversation = Conversation::firstOrCreate(['client_id' => $client->id], ['status' => 'open']);
        ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_type' => 'client',
            'sender_id' => $client->id,
            'body' => trim('📅 درخواست جلسه'.($card['treatment'] ? " ({$card['treatment']})" : '')."\nزمان: {$when} · {$card['time_text']}".($card['note'] ? "\n{$card['note']}" : '')),
        ]);
        $conversation->increment('unread_staff');
        $conversation->update(['last_message_at' => now()]);

        return response()->json(['request' => $card], 201);
    }

    public function cancelSessionRequest(Request $request, SessionRequest $sessionRequest): JsonResponse
    {
        abort_unless($sessionRequest->client_id === $request->user()->id, 404);
        if ($sessionRequest->status === 'pending') {
            $sessionRequest->update(['status' => 'cancelled']);
        }

        return response()->json(['ok' => true]);
    }

    private function day(?string $day): string
    {
        $today = $this->care->today();

        // only today or the previous 2 days may be edited
        return ($day && $day <= $today && $day >= now($this->care->tz())->subDays(2)->toDateString()) ? $day : $today;
    }
}
