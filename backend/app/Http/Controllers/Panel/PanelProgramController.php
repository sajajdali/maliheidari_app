<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\Client;
use App\Domain\InBody\Models\WeightEntry;
use App\Domain\Logging\Models\DailySummary;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Programs\Models\DietTemplate;
use App\Domain\Programs\Models\Package;
use App\Domain\Programs\Models\Program;
use App\Domain\Programs\Services\NutritionCalculator;
use App\Domain\Programs\Services\ProgramActivator;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelProgramController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $todayCarbon = now($tz)->startOfDay();
        $today = $todayCarbon->toDateString();

        $baseClients = Client::with([
            'activeProgram.package',
            'activeProgram.dietTemplate',
            'latestProgram.package',
            'latestProgram.dietTemplate',
        ])->withCount([
            'visits',
            'visits as inbody_visits_count' => fn ($q) => $q->where('kind', 'inbody'),
            'visits as manual_visits_count' => fn ($q) => $q->where('kind', 'manual'),
        ]);

        if ($staff->hasScopedOnly('clients.view')) {
            $baseClients->where('assigned_staff_id', $staff->id);
        }

        $allClients = (clone $baseClients)->orderByDesc('id')->get();
        $expiringLimit = $todayCarbon->copy()->addDays(7)->toDateString();

        $counts = [
            'all' => $allClients->count(),
            'active' => $allClients->where('status', 'active')->count(),
            'expiring' => $allClients->filter(fn (Client $c) => $c->status === 'active' && $c->activeProgram && $c->activeProgram->ends_on->toDateString() <= $expiringLimit && $c->activeProgram->ends_on->toDateString() >= $today)->count(),
            'ended' => $allClients->where('status', 'expired')->count(),
            'no_program' => $allClients->where('status', 'no_program')->count(),
        ];

        $filter = $request->query('filter', 'all');
        $dietFilter = $request->query('diet_template_id');
        $pkgFilter = $request->query('package_id');
        $q = trim((string) $request->query('q', ''));
        $sort = $request->query('sort', 'newest');

        $filtered = $allClients->filter(function (Client $c) use ($filter, $dietFilter, $pkgFilter, $q, $today, $expiringLimit) {
            $prog = $c->activeProgram ?? $c->latestProgram;

            if ($filter === 'active' && $c->status !== 'active') {
                return false;
            }
            if ($filter === 'expiring') {
                if ($c->status !== 'active' || ! $c->activeProgram) {
                    return false;
                }
                $eo = $c->activeProgram->ends_on->toDateString();
                if ($eo < $today || $eo > $expiringLimit) {
                    return false;
                }
            }
            if ($filter === 'ended' && $c->status !== 'expired') {
                return false;
            }
            if ($filter === 'no_program' && $c->status !== 'no_program') {
                return false;
            }
            if ($dietFilter && (int) ($prog?->diet_template_id) !== (int) $dietFilter) {
                return false;
            }
            if ($pkgFilter && (int) ($prog?->package_id) !== (int) $pkgFilter) {
                return false;
            }
            if ($q !== '') {
                $hay = mb_strtolower($c->full_name.' '.$c->mobile.' '.$c->code);
                if (! str_contains($hay, mb_strtolower($q))) {
                    return false;
                }
            }

            return true;
        });

        $clientIds = $filtered->pluck('id');
        $summariesByClient = DailySummary::whereIn('client_id', $clientIds)
            ->whereDate('day', '>=', $todayCarbon->copy()->subDays(29)->toDateString())
            ->get()
            ->groupBy('client_id');

        $weightsByClient = WeightEntry::whereIn('client_id', $clientIds)
            ->orderBy('recorded_on')
            ->get()
            ->groupBy('client_id');

        $rows = $filtered->map(function (Client $c) use ($todayCarbon, $tz, $summariesByClient, $weightsByClient) {
            $prog = $c->activeProgram ?? $c->latestProgram;
            $daysTotal = $prog ? max(1, $prog->starts_on->diffInDays($prog->ends_on) + 1) : 0;
            $daysLeft = $prog ? max(0, (int) $todayCarbon->diffInDays(Carbon::parse($prog->ends_on, $tz), false)) : 0;

            $sums = $summariesByClient->get($c->id, collect());
            $compliance = $sums->count() > 0 ? (int) round(($sums->where('meals_logged', '>', 0)->count() / $sums->count()) * 100) : 0;

            $ws = $weightsByClient->get($c->id, collect());
            $wChange = $ws->count() >= 2
                ? round((float) $ws->last()->weight_kg - (float) $ws->first()->weight_kg, 1)
                : null;

            return [
                'id' => $prog?->id ?? ('c-'.$c->id),
                'client_id' => $c->id,
                'client' => [
                    'id' => $c->id,
                    'code' => $c->code,
                    'full_name' => $c->full_name,
                    'avatar_url' => $c->avatar_url,
                    'mobile' => $c->mobile,
                    'status' => $c->status,
                    'chat_enabled' => $c->chat_enabled,
                ],
                'status' => $c->status,
                'package_name' => $prog?->package?->name,
                'diet_template_name' => $prog?->dietTemplate?->name,
                'daily_kcal' => $prog?->daily_kcal,
                'starts_on' => $prog?->starts_on?->toDateString(),
                'ends_on' => $prog?->ends_on?->toDateString(),
                'days_total' => $daysTotal,
                'days_remaining' => $daysLeft,
                'progress_pct' => $daysTotal > 0 ? min(100, max(0, (int) round((($daysTotal - $daysLeft) / $daysTotal) * 100))) : 0,
                'compliance_pct' => $compliance,
                'weight_change_kg' => $wChange,
                'registered_at' => $c->created_at?->toIso8601String(),
                'visits' => [
                    'total' => (int) $c->visits_count,
                    'inbody' => (int) $c->inbody_visits_count,
                    'manual' => (int) $c->manual_visits_count,
                ],
            ];
        })->values();

        if ($sort === 'ends_soon') {
            $rows = $rows->sortBy(fn ($r) => $r['ends_on'] ?? '9999-12-31')->values();
        } elseif ($sort === 'oldest') {
            $rows = $rows->sortBy('client_id')->values();
        } elseif ($sort === 'newest') {
            $rows = $rows->sortByDesc('client_id')->values();
        } elseif ($sort === 'compliance_low' || $sort === 'lowest_compliance') {
            $rows = $rows->sortBy('compliance_pct')->values();
        }

        return response()->json([
            'counts' => $counts,
            'programs' => $rows,
            'templates' => DietTemplate::where('is_active', true)->get(['id', 'name']),
            'packages' => Package::orderBy('position')->get(['id', 'name']),
        ]);
    }

    public function suggest(Request $request, Client $client, NutritionCalculator $calculator): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'programs.manage'), 403);

        $data = $request->validate([
            'goal' => ['nullable', 'in:lose,maintain,gain'],
            'pace' => ['nullable', 'in:slow,medium,fast'],
            'activity_level' => ['nullable', 'in:low,light,moderate,active'],
            'is_athlete' => ['nullable', 'boolean'],
            'diet_template_id' => ['nullable', 'integer', 'exists:diet_templates,id'],
            'weight_kg' => ['nullable', 'numeric', 'min:25', 'max:250'],
            'height_cm' => ['nullable', 'numeric', 'min:90', 'max:230'],
            'bmr_kcal' => ['nullable', 'integer', 'min:700', 'max:4500'],
            'ffm_kg' => ['nullable', 'numeric', 'min:15', 'max:150'],
            'recommended_kcal' => ['nullable', 'integer', 'min:700', 'max:4500'],
            'override_kcal' => ['nullable', 'integer', 'min:700', 'max:5000'],
        ]);

        $template = ! empty($data['diet_template_id'])
            ? DietTemplate::with('meals.mealType')->find($data['diet_template_id'])
            : DietTemplate::with('meals.mealType')->where('is_active', true)->first();

        $scan = $client->latestConfirmedInBody()->first();
        $suggestion = $calculator->suggestForClient(
            client: $client,
            scan: $scan,
            template: $template,
            goal: (string) ($data['goal'] ?? 'lose'),
            pace: (string) ($data['pace'] ?? 'medium'),
            activityLevel: (string) ($data['activity_level'] ?? 'light'),
            isAthlete: (bool) ($data['is_athlete'] ?? false),
            overrideKcal: isset($data['override_kcal']) ? (int) $data['override_kcal'] : null,
        );

        return response()->json([
            'client' => [
                'id' => $client->id,
                'code' => $client->code,
                'full_name' => $client->full_name,
                'avatar_url' => $client->avatar_url,
                'mobile' => $client->mobile,
                'height_cm' => $client->height_cm,
                'gender' => $client->gender,
            ],
            'inbody' => $scan ? [
                'id' => $scan->id,
                'weight_kg' => (float) $scan->weight_kg,
                'target_weight_kg' => $scan->target_weight_kg ? (float) $scan->target_weight_kg : null,
                'bmr_kcal' => $scan->bmr_kcal,
                'pbf' => $scan->pbf ? (float) $scan->pbf : null,
                'smm_kg' => $scan->smm_kg ? (float) $scan->smm_kg : null,
            ] : null,
            'suggestion' => $suggestion,
            'meals_preview' => $suggestion['meals'] ?? [],
            'templates' => DietTemplate::with('meals.mealType')->where('is_active', true)->get(),
            'packages' => Package::where('is_active', true)->orderBy('position')->get(),
        ]);
    }

    public function activate(Request $request, Client $client, ProgramActivator $activator): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'programs.manage'), 403);

        $data = $request->validate([
            'diet_template_id' => ['required', 'integer', 'exists:diet_templates,id'],
            'package_id' => ['nullable', 'integer', 'exists:packages,id'],
            'inbody_scan_id' => ['nullable', 'integer', 'exists:inbody_scans,id'],
            'goal' => ['required', 'in:lose,maintain,gain'],
            'pace' => ['nullable', 'in:slow,medium,fast'],
            'activity_level' => ['nullable', 'in:low,light,moderate,active'],
            'is_athlete' => ['nullable', 'boolean'],
            'starts_on' => ['nullable', 'date'],
            'duration_days' => ['nullable', 'integer', 'min:7', 'max:365'],
            'daily_kcal' => ['required', 'integer', 'min:800', 'max:5000'],
            'protein_g' => ['required', 'integer', 'min:20', 'max:400'],
            'carbs_g' => ['required', 'integer', 'min:0', 'max:800'],
            'fat_g' => ['required', 'integer', 'min:10', 'max:250'],
            'fiber_g' => ['required', 'integer', 'min:5', 'max:100'],
            'bmr_override_confirmed' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'meals' => ['nullable', 'array'],
            'send_sms' => ['nullable', 'boolean'],
        ]);

        $latestInBody = $client->latestConfirmedInBody()->first();
        if ($latestInBody?->bmr_kcal && $data['daily_kcal'] < $latestInBody->bmr_kcal && empty($data['bmr_override_confirmed'])) {
            return response()->json([
                'message' => 'کالری هدف کمتر از متابولیسم پایه (BMR) است. لطفا تیک تایید کارشناس را فعال کنید.',
                'code' => 'below_bmr_confirmation_required',
                'bmr_kcal' => $latestInBody->bmr_kcal,
            ], 422);
        }

        $program = $activator->activate($client, $data, $staff, (bool) ($data['send_sms'] ?? true));

        return response()->json(['program' => $program], 201);
    }

    public function expiredClients(Request $request): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $todayCarbon = now($tz)->startOfDay();

        $query = Client::with(['assignedStaff:id,name', 'latestProgram.package', 'latestProgram.dietTemplate'])
            ->where('status', 'expired');

        if ($staff->hasScopedOnly('clients.view')) {
            $query->where('assigned_staff_id', $staff->id);
        }

        if ($q = trim((string) $request->query('q', ''))) {
            $query->where(fn ($sub) => $sub
                ->where('first_name', 'like', "%{$q}%")
                ->orWhere('last_name', 'like', "%{$q}%")
                ->orWhere('mobile', 'like', "%{$q}%")
                ->orWhere('code', 'like', "%{$q}%"));
        }

        $allExpired = $query->orderByDesc('updated_at')->limit(150)->get();
        $ids = $allExpired->pluck('id');

        $weightsByClient = WeightEntry::whereIn('client_id', $ids)->orderBy('recorded_on')->get()->groupBy('client_id');
        $sumsByClient = DailySummary::whereIn('client_id', $ids)->get()->groupBy('client_id');
        $lastMsgs = InboxMessage::whereIn('client_id', $ids)->orderByDesc('id')->get()->groupBy('client_id');

        $clients = $allExpired->map(function (Client $c) use ($todayCarbon, $tz, $weightsByClient, $sumsByClient, $lastMsgs) {
            $prog = $c->latestProgram;
            $endsOn = $prog?->ends_on?->toDateString();
            $daysSince = $endsOn ? max(0, (int) Carbon::parse($endsOn, $tz)->diffInDays($todayCarbon, false)) : null;

            $ws = $weightsByClient->get($c->id, collect());
            $wChange = $ws->count() >= 2 ? round((float) $ws->last()->weight_kg - (float) $ws->first()->weight_kg, 1) : null;

            $sums = $sumsByClient->get($c->id, collect());
            $compliance = $sums->count() > 0 ? (int) round(($sums->where('meals_logged', '>', 0)->count() / $sums->count()) * 100) : 0;

            $lastMsg = $lastMsgs->get($c->id, collect())->first();

            return array_merge($c->toArray(), [
                'full_name' => $c->full_name,
                'avatar_url' => $c->avatar_url,
                'last_package_name' => $prog?->package?->name,
                'ends_on' => $endsOn,
                'days_since_end' => $daysSince,
                'weight_change_kg' => $wChange,
                'compliance_pct' => $compliance,
                'last_renewal_msg_at' => $lastMsg?->created_at?->toIso8601String(),
            ]);
        });

        return response()->json(['clients' => $clients->values()]);
    }
}
