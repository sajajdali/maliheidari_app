<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\AdminNote;
use App\Domain\Logging\Models\AiRequest;
use App\Domain\Clients\Models\Client;
use App\Domain\Clients\Models\ClientDisease;
use App\Domain\Clients\Models\ClientFormField;
use App\Domain\InBody\Models\ProgressPhoto;
use App\Domain\InBody\Models\WeightEntry;
use App\Domain\Logging\Models\DailySummary;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Messaging\Models\ChatMessage;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Messaging\Models\SmsLog;
use App\Domain\Staff\Models\AuditLog;
use App\Domain\Staff\Models\Staff;
use App\Domain\Programs\Services\BodyEstimator;
use App\Http\Controllers\Controller;
use App\Services\Auth\LatestOtpPresenter;
use App\Services\Media\SignedMediaUrl;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelClientController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        $query = Client::with(['assignedStaff:id,name', 'activeProgram.package', 'activeProgram.dietTemplate', 'latestProgram.package', 'latestProgram.dietTemplate'])
            ->withCount([
                'visits',
                'visits as inbody_visits_count' => fn ($q) => $q->where('kind', 'inbody'),
                'visits as manual_visits_count' => fn ($q) => $q->where('kind', 'manual'),
            ]);

        if ($staff->hasScopedOnly('clients.view')) {
            $query->where('assigned_staff_id', $staff->id);
        }

        if ($status = $request->query('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($assigned = $request->query('assigned_staff_id')) {
            $query->where('assigned_staff_id', (int) $assigned);
        }

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('mobile', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $clients = $query->orderByDesc('id')->paginate(min(100, max(10, (int) $request->query('per_page', 30))));
        $clients->getCollection()->transform(function (Client $c) {
            $prog = $c->activeProgram ?? $c->latestProgram;

            return array_merge($c->toArray(), [
                'full_name' => $c->full_name,
                'avatar_url' => $c->avatar_url,
                'active_program' => $c->activeProgram ? [
                    'id' => $c->activeProgram->id,
                    'daily_kcal' => $c->activeProgram->daily_kcal,
                    'starts_on' => $c->activeProgram->starts_on->toDateString(),
                    'ends_on' => $c->activeProgram->ends_on->toDateString(),
                    'package_name' => $c->activeProgram->package?->name,
                    'diet_template_name' => $c->activeProgram->dietTemplate?->name,
                ] : null,
                'daily_kcal' => $prog?->daily_kcal,
                'ends_on' => $prog?->ends_on?->toDateString(),
                'registered_at' => $c->created_at?->toIso8601String(),
            ]);
        });

        return response()->json($clients);
    }

    public function formFields(): JsonResponse
    {
        return response()->json([
            'fields' => ClientFormField::orderBy('position')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();

        $data = $request->validate([
            'mobile' => ['required', 'string', 'regex:/^09\d{9}$/', 'unique:clients,mobile'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:120'],
            'gender' => ['nullable', 'in:female,male'],
            'birth_date' => ['nullable', 'date'],
            'height_cm' => ['nullable', 'integer', 'min:90', 'max:230'],
            'national_id' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:80'],
            'job' => ['nullable', 'string', 'max:100'],
            'referrer' => ['nullable', 'string', 'max:120'],
            'assigned_staff_id' => ['nullable', 'integer', 'exists:staff,id'],
            'diseases' => ['nullable', 'array'],
            'diseases.*' => ['string', 'max:120'],
        ]);

        $nextNum = (int) Client::withTrashed()->max('id') + 1001;
        $code = 'HC-'.$nextNum;
        while (Client::withTrashed()->where('code', $code)->exists()) {
            $nextNum++;
            $code = 'HC-'.$nextNum;
        }

        $client = Client::create([
            'code' => $code,
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'mobile' => $data['mobile'],
            'email' => $data['email'] ?? null,
            'gender' => $data['gender'] ?? 'female',
            'birth_date' => $data['birth_date'] ?? null,
            'height_cm' => $data['height_cm'] ?? null,
            'national_id' => $data['national_id'] ?? null,
            'city' => $data['city'] ?? null,
            'job' => $data['job'] ?? null,
            'referrer' => $data['referrer'] ?? null,
            'assigned_staff_id' => $data['assigned_staff_id'] ?? $staff->id,
            'status' => 'no_program',
            'chat_enabled' => true,
        ]);

        foreach (($data['diseases'] ?? []) as $disease) {
            if (trim($disease) !== '') {
                ClientDisease::create(['client_id' => $client->id, 'name' => trim($disease)]);
            }
        }

        AuditLog::record($staff, 'client.created', $client, null, ['mobile' => $client->mobile], $request->ip());

        return response()->json([
            'client' => array_merge($client->load('diseases')->toArray(), ['full_name' => $client->full_name]),
        ], 201);
    }

    public function show(Request $request, Client $client): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.view'), 403);

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $todayCarbon = now($tz)->startOfDay();

        $client->load([
            'assignedStaff:id,name',
            'diseases',
            'adminNotes.staff:id,name',
            'inbodyScans' => fn ($q) => $q->orderByDesc('scan_date')->orderByDesc('id')->limit(20),
            'weightEntries' => fn ($q) => $q->orderBy('recorded_on')->limit(200),
            'programs' => fn ($q) => $q->orderBy('starts_on')->with('meals', 'package', 'dietTemplate'),
            'questionnaireResponses.answers.question',
        ]);

        // B17: Merge ALL weight entries + confirmed InBody scans across all periods chronologically
        $weightMap = [];
        foreach ($client->weightEntries as $we) {
            $d = $we->recorded_on->toDateString();
            $weightMap[$d] = [
                'date' => $d,
                'recorded_on' => $d,
                'weight_kg' => (float) $we->weight_kg,
                'source' => $we->source,
                'note' => $we->note,
            ];
        }
        foreach ($client->inbodyScans as $scan) {
            if ($scan->weight_kg !== null && $scan->scan_date) {
                $d = $scan->scan_date->toDateString();
                if (! isset($weightMap[$d])) {
                    $weightMap[$d] = [
                        'date' => $d,
                        'recorded_on' => $d,
                        'weight_kg' => (float) $scan->weight_kg,
                        'source' => 'inbody',
                        'note' => $scan->device_model,
                    ];
                }
            }
        }
        ksort($weightMap);
        $weightSeries = array_values($weightMap);

        $latestInBody = $client->inbodyScans->first();
        $firstWeight = count($weightSeries) ? $weightSeries[0]['weight_kg'] : ($latestInBody?->weight_kg ? (float) $latestInBody->weight_kg : null);
        $currentWeight = count($weightSeries) ? $weightSeries[count($weightSeries) - 1]['weight_kg'] : ($latestInBody?->weight_kg ? (float) $latestInBody->weight_kg : null);
        $targetWeight = $latestInBody?->target_weight_kg ? (float) $latestInBody->target_weight_kg : null;

        $summaries30d = DailySummary::where('client_id', $client->id)
            ->whereDate('day', '>=', $todayCarbon->copy()->subDays(29)->toDateString())
            ->orderBy('day')
            ->get();

        $recentLogs = FoodLog::with('items', 'photos', 'programMeal')
            ->where('client_id', $client->id)
            ->where('status', 'confirmed')
            ->orderByDesc('day')
            ->orderByDesc('id')
            ->limit(80)
            ->get()
            ->map(fn (FoodLog $l) => [
                'id' => $l->id,
                'day' => $l->day->toDateString(),
                'meal_name' => $l->programMeal?->name ?? 'وعده',
                'title' => $l->title,
                'method' => $l->method,
                'total_kcal' => (int) $l->total_kcal,
                'protein_g' => (float) $l->protein_g,
                'carbs_g' => (float) $l->carbs_g,
                'fat_g' => (float) $l->fat_g,
                'logged_at' => $l->logged_at?->toIso8601String(),
                'items' => $l->items,
                'photos' => $l->photos->map(fn ($p) => ['id' => $p->id, 'url' => SignedMediaUrl::forPath($p->image_path)]),
            ]);

        $progressPhotos = ProgressPhoto::where('client_id', $client->id)
            ->orderByDesc('taken_on')
            ->get()
            ->map(fn (ProgressPhoto $p) => [
                'id' => $p->id,
                'taken_on' => $p->taken_on->toDateString(),
                'angle' => $p->angle,
                'weight_kg' => $p->weight_kg ? (float) $p->weight_kg : null,
                'url' => SignedMediaUrl::forPath($p->image_path),
            ]);

        $activeProgram = $client->activeProgram()->with('meals', 'package', 'dietTemplate')->first();
        $activeProgramPayload = null;
        if ($activeProgram) {
            $daysRem = max(0, (int) $todayCarbon->diffInDays(Carbon::parse($activeProgram->ends_on, $tz), false));
            $loggedDays = $summaries30d->where('meals_logged', '>', 0)->count();
            $totalTracked = max(1, $summaries30d->count());
            $activeProgramPayload = array_merge($activeProgram->toArray(), [
                'days_remaining' => $daysRem,
                'compliance_pct' => (int) round(($loggedDays / $totalTracked) * 100),
            ]);
        }

        // Communications (Chat, SMS, Inbox)
        $conv = Conversation::where('client_id', $client->id)->first();
        $chatMessages = $conv
            ? $conv->messages()->orderByDesc('id')->limit(30)->get()->reverse()->values()
            : collect();
        $smsLogs = SmsLog::where('client_id', $client->id)->orderByDesc('id')->limit(20)->get();
        $inboxMessages = InboxMessage::where('client_id', $client->id)->orderByDesc('id')->limit(20)->get();

        return response()->json([
            'client' => array_merge($client->toArray(), [
                'full_name' => $client->full_name,
                'avatar_url' => $client->avatar_url,
                'age' => $client->birth_date ? Carbon::parse($client->birth_date)->age : ($latestInBody?->age ?? null),
            ]),
            // no-InBody path: profile + estimated targets (activation falls back to these when there is no scan)
            // every uploaded InBody sheet (image/PDF) for the gallery in the client file
            'inbody_sheets' => $client->inbodyScans->map(fn ($s) => [
                'id' => $s->id,
                'scan_date' => $s->scan_date?->toDateString(),
                'created_at' => $s->created_at?->toIso8601String(),
                'status' => $s->status,
                'file_name' => $s->file_name,
                'is_pdf' => str_contains((string) $s->mime_type, 'pdf'),
                'url' => $s->image_path ? \App\Services\Media\SignedMediaUrl::forPath($s->image_path) : null,
                'weight_kg' => $s->weight_kg !== null ? (float) $s->weight_kg : null,
                'pbf' => $s->pbf !== null ? (float) $s->pbf : null,
                'smm_kg' => $s->smm_kg !== null ? (float) $s->smm_kg : null,
                'inbody_score' => $s->inbody_score,
            ])->values(),
            'body_profile' => PanelBodyEstimateController::profile($client),
            'body_estimate' => PanelBodyEstimateController::currentEstimate($client),
            'visits' => $client->visits()->orderByDesc('visited_on')->orderByDesc('id')->limit(100)->get()->map->toPayload()->values(),
            'visit_counts' => [
                'total' => $client->visits()->count(),
                'inbody' => $client->visits()->where('kind', 'inbody')->count(),
                'manual' => $client->visits()->where('kind', 'manual')->count(),
            ],
            'active_program' => $activeProgramPayload,
            'weight_summary' => [
                'first_weight_kg' => $firstWeight,
                'current_weight_kg' => $currentWeight,
                'target_weight_kg' => $targetWeight,
                'total_change_kg' => ($firstWeight !== null && $currentWeight !== null) ? round($currentWeight - $firstWeight, 1) : 0,
                'to_target_kg' => ($currentWeight !== null && $targetWeight !== null) ? round($currentWeight - $targetWeight, 1) : null,
                'series' => $weightSeries,
            ],
            'summaries_30d' => $summaries30d,
            'recent_logs' => $recentLogs,
            'progress_photos' => $progressPhotos,
            'conversation_id' => $conv?->id,
            'latest_otp' => LatestOtpPresenter::forMobile($client->mobile),
            'communications' => [
                'chat' => $chatMessages,
                'sms' => $smsLogs,
                'inbox' => $inboxMessages,
            ],
            'usage_summary' => [
                'ai' => [
                    'requests' => (int) AiRequest::where('client_id', $client->id)->count(),
                    'total_tokens' => (int) AiRequest::where('client_id', $client->id)->selectRaw('COALESCE(SUM(tokens_in + tokens_out), 0) as agg')->value('agg'),
                    'cost_usd' => round((float) AiRequest::where('client_id', $client->id)->sum('cost_usd'), 6),
                ],
                'sms' => [
                    'messages' => (int) SmsLog::where('client_id', $client->id)->count(),
                    'parts' => (int) SmsLog::where('client_id', $client->id)->sum('segments'),
                    'cost_toman' => (int) SmsLog::where('client_id', $client->id)->sum('cost_toman'),
                ],
            ],
        ]);
    }

    public function update(Request $request, Client $client): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.edit'), 403);

        $data = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:80'],
            'last_name' => ['sometimes', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:120'],
            'gender' => ['sometimes', 'in:female,male'],
            'birth_date' => ['nullable', 'date'],
            'height_cm' => ['nullable', 'integer', 'min:90', 'max:230'],
            'city' => ['nullable', 'string', 'max:80'],
            'job' => ['nullable', 'string', 'max:100'],
            'assigned_staff_id' => ['nullable', 'integer', 'exists:staff,id'],
            'status' => ['sometimes', 'in:no_program,active,expired,blocked'],
        ]);

        $before = $client->only(array_keys($data));
        $client->update($data);
        AuditLog::record($staff, 'client.updated', $client, $before, $data, $request->ip());

        $fresh = $client->fresh();

        return response()->json([
            'client' => array_merge($fresh->toArray(), [
                'full_name' => $fresh->full_name,
                'avatar_url' => $fresh->avatar_url,
            ]),
        ]);
    }

    public function toggleChat(Request $request, Client $client): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessPermission('chat.toggle'), 403);
        abort_unless($staff->canAccessClient($client, 'clients.view'), 403);

        $data = $request->validate([
            'chat_enabled' => ['required', 'boolean'],
        ]);

        $enabled = (bool) $data['chat_enabled'];
        $client->update(['chat_enabled' => $enabled]);

        $conv = Conversation::firstOrCreate(['client_id' => $client->id]);
        $conv->update([
            'status' => $enabled ? 'open' : 'closed',
            'closed_by_staff_id' => $enabled ? null : $staff->id,
            'closed_at' => $enabled ? null : now(),
        ]);

        ChatMessage::create([
            'conversation_id' => $conv->id,
            'sender_type' => 'system',
            'sender_id' => $staff->id,
            'body' => $enabled ? 'مدیر کلینیک گفتگو را باز کرد' : 'مدیر کلینیک گفتگو را بست',
        ]);

        AuditLog::record($staff, 'client.chat_toggled', $client, null, ['chat_enabled' => $enabled], $request->ip());

        return response()->json(['client_id' => $client->id, 'chat_enabled' => $enabled]);
    }

    public function storeNote(Request $request, Client $client): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.view'), 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:3000'],
            'pinned' => ['sometimes', 'boolean'],
        ]);

        $note = AdminNote::create([
            'client_id' => $client->id,
            'staff_id' => $staff->id,
            'body' => trim($data['body']),
            'pinned' => (bool) ($data['pinned'] ?? false),
        ]);

        return response()->json(['note' => $note->load('staff:id,name')], 201);
    }

    public function storeWeight(Request $request, Client $client): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.edit'), 403);

        $data = $request->validate([
            'recorded_on' => ['required', 'date'],
            'weight_kg' => ['required', 'numeric', 'min:25', 'max:250'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $entry = WeightEntry::create([
            'client_id' => $client->id,
            'recorded_on' => $data['recorded_on'],
            'weight_kg' => $data['weight_kg'],
            'source' => 'clinic',
            'note' => $data['note'] ?? null,
        ]);

        return response()->json(['weight' => $entry], 201);
    }

    public function storeProgressPhoto(Request $request, Client $client): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.edit'), 403);

        $data = $request->validate([
            'taken_on' => ['required', 'date'],
            'angle' => ['required', 'in:front,side,back'],
            'weight_kg' => ['nullable', 'numeric', 'min:25', 'max:250'],
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,bmp,avif', 'max:10240'],
        ]);

        $path = app(\App\Services\Media\ImageOptimizer::class)->store($request->file('photo'), "progress-photos/{$client->id}", 'progress')['path'];
        $photo = ProgressPhoto::create([
            'client_id' => $client->id,
            'taken_on' => $data['taken_on'],
            'angle' => $data['angle'],
            'image_path' => $path,
            'weight_kg' => $data['weight_kg'] ?? null,
            'uploaded_by' => 'staff',
        ]);

        return response()->json([
            'photo' => [
                'id' => $photo->id,
                'taken_on' => $photo->taken_on->toDateString(),
                'angle' => $photo->angle,
                'weight_kg' => $photo->weight_kg,
                'url' => SignedMediaUrl::forPath($photo->image_path),
            ],
        ], 201);
    }

    public function latestOtp(Request $request, Client $client): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless(
            $staff->canAccessClient($client, 'clients.view') || $staff->canAccessClient($client, 'chat.reply'),
            403
        );

        return response()->json([
            'latest_otp' => LatestOtpPresenter::forMobile($client->mobile),
        ]);
    }

    public function destroy(Request $request, Client $client): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessPermission('clients.delete'), 403);

        AuditLog::record($staff, 'client.deleted', $client, ['mobile' => $client->mobile], null, $request->ip());
        $client->delete();

        return response()->json(['ok' => true]);
    }
}
