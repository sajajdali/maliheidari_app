<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Billing\Models\Setting;
use App\Domain\Clients\Models\Client;
use App\Domain\Logging\Models\AiRequest;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Logging\Services\DailySummaryService;
use App\Domain\Programs\Models\Program;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use App\Services\Media\SignedMediaUrl;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Admin view of everything a client has logged: a month of days (list + calendar)
 * and a full breakdown of a single day (meals, foods, macros, deficit).
 */
class PanelFoodLogController extends Controller
{
    public function __construct(private readonly DailySummaryService $summaries) {}

    /**
     * GET /clients/{client}/food-days?month=YYYY-MM
     * Without month: the month of the default day (today, or the last logged day).
     */
    public function days(Request $request, Client $client): JsonResponse
    {
        $this->authorizeClient($request, $client);

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = now($tz)->toDateString();

        $lastLoggedDay = FoodLog::where('client_id', $client->id)
            ->where('status', 'confirmed')
            ->max('day');
        $lastLoggedDay = $lastLoggedDay ? Carbon::parse($lastLoggedDay)->toDateString() : null;
        $firstLoggedDay = FoodLog::where('client_id', $client->id)
            ->where('status', 'confirmed')
            ->min('day');
        $firstLoggedDay = $firstLoggedDay ? Carbon::parse($firstLoggedDay)->toDateString() : null;

        $todayHasLogs = $lastLoggedDay === $today
            || FoodLog::where('client_id', $client->id)->where('status', 'confirmed')->whereDate('day', $today)->exists();

        // Range: explicit from/to, else 31 days ending at `end` (default: today)
        $end = $request->query('end');
        $end = is_string($end) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) ? $end : $today;
        $from = $request->query('from');
        $from = is_string($from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)
            ? $from
            : Carbon::parse($end)->subDays(41)->toDateString();
        if (Carbon::parse($from)->diffInDays(Carbon::parse($end)) > 120) {
            $from = Carbon::parse($end)->subDays(120)->toDateString();
        }

        $programs = Program::with('meals')
            ->where('client_id', $client->id)
            ->orderBy('starts_on')
            ->get();

        $logs = FoodLog::with('programMeal:id,name')
            ->where('client_id', $client->id)
            ->where('status', 'confirmed')
            ->whereDate('day', '>=', $from)
            ->whereDate('day', '<=', $end)
            ->get()
            ->groupBy(fn (FoodLog $l) => $l->day->toDateString());

        $yellow = (int) Setting::getValue('app.yellow_threshold_pct', 85);

        $days = [];
        for ($d = Carbon::parse($end); $d->toDateString() >= $from; $d->subDay()) {
            $iso = $d->toDateString();
            $program = $this->programFor($programs, $iso);
            /** @var Collection<int, FoodLog> $dayLogs */
            $dayLogs = $logs->get($iso, collect());
            $days[] = $this->dayRow($iso, $today, $program, $dayLogs, $yellow);
        }

        $active = $this->programFor($programs, $today) ?? $programs->last();

        return response()->json([
            'client' => [
                'id' => $client->id,
                'full_name' => $client->full_name,
                'avatar_url' => $client->avatar_url,
                'code' => $client->code,
            ],
            'today' => $today,
            'today_has_logs' => $todayHasLogs,
            'last_logged_day' => $lastLoggedDay,
            'first_logged_day' => $firstLoggedDay,
            'default_day' => $todayHasLogs ? $today : ($lastLoggedDay ?? $today),
            'range' => ['from' => $from, 'end' => $end],
            'program' => $active ? $this->programTargets($active) : null,
            'days' => $days,
            'totals' => $this->rangeTotals($days),
        ]);
    }

    /**
     * GET /clients/{client}/food-days/{day}
     */
    public function day(Request $request, Client $client, string $day): JsonResponse
    {
        $this->authorizeClient($request, $client);
        abort_unless((bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $day), 422, 'تاریخ نامعتبر است.');

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $nowLocal = now($tz);
        $today = $nowLocal->toDateString();

        $programs = Program::with(['meals' => fn ($q) => $q->orderBy('position')])
            ->where('client_id', $client->id)
            ->orderBy('starts_on')
            ->get();
        $program = $this->programFor($programs, $day);

        $allLogs = FoodLog::with(['items' => fn ($q) => $q->orderBy('position')->orderBy('id'), 'photos', 'programMeal:id,name'])
            ->where('client_id', $client->id)
            ->whereDate('day', $day)
            ->orderBy('logged_at')
            ->orderBy('id')
            ->get();

        $confirmed = $allLogs->where('status', 'confirmed')->values();
        $pending = $allLogs->where('status', '!=', 'confirmed')->values();

        $aiByLog = AiRequest::query()
            ->where('subject_type', FoodLog::class)
            ->whereIn('subject_id', $allLogs->pluck('id'))
            ->get()
            ->groupBy('subject_id');

        $serialize = fn (FoodLog $l) => $this->serializeLog($l, $aiByLog->get($l->id, collect()));

        $meals = [];
        $usedLogIds = [];
        if ($program) {
            foreach ($program->meals as $meal) {
                $mealLogs = $confirmed->where('program_meal_id', $meal->id)->values();
                $usedLogIds = array_merge($usedLogIds, $mealLogs->pluck('id')->all());
                $kcal = (int) round($mealLogs->sum('total_kcal'));
                $meals[] = [
                    'id' => $meal->id,
                    'name' => $meal->name,
                    'window_start' => $meal->window_start ? substr((string) $meal->window_start, 0, 5) : null,
                    'window_end' => $meal->window_end ? substr((string) $meal->window_end, 0, 5) : null,
                    'kcal_target' => (int) $meal->kcal_target,
                    'kcal' => $kcal,
                    'protein_g' => round((float) $mealLogs->sum('protein_g'), 1),
                    'carbs_g' => round((float) $mealLogs->sum('carbs_g'), 1),
                    'fat_g' => round((float) $mealLogs->sum('fat_g'), 1),
                    'fiber_g' => round((float) $mealLogs->sum('fiber_g'), 1),
                    'state' => $this->summaries->mealState($meal, $day, $mealLogs->isNotEmpty(), $nowLocal),
                    'logs' => $mealLogs->map($serialize)->all(),
                ];
            }
        }

        $orphans = $confirmed->reject(fn (FoodLog $l) => in_array($l->id, $usedLogIds, true))->values();
        if ($orphans->isNotEmpty()) {
            $meals[] = [
                'id' => null,
                'name' => 'خارج از وعده‌های برنامه',
                'window_start' => null,
                'window_end' => null,
                'kcal_target' => 0,
                'kcal' => (int) round($orphans->sum('total_kcal')),
                'protein_g' => round((float) $orphans->sum('protein_g'), 1),
                'carbs_g' => round((float) $orphans->sum('carbs_g'), 1),
                'fat_g' => round((float) $orphans->sum('fat_g'), 1),
                'fiber_g' => round((float) $orphans->sum('fiber_g'), 1),
                'state' => 'logged',
                'logs' => $orphans->map($serialize)->all(),
            ];
        }

        $yellow = (int) Setting::getValue('app.yellow_threshold_pct', 85);
        $row = $this->dayRow($day, $today, $program, $confirmed, $yellow);
        $targets = $program ? $this->programTargets($program) : null;

        $nutrients = [];
        foreach (['kcal' => 'daily_kcal', 'protein_g' => 'protein_g', 'carbs_g' => 'carbs_g', 'fat_g' => 'fat_g', 'fiber_g' => 'fiber_g'] as $key => $targetKey) {
            $consumed = $key === 'kcal' ? (float) $row['kcal'] : (float) $row[$key];
            $target = $targets ? (float) $targets[$targetKey] : 0.0;
            $nutrients[$key] = [
                'consumed' => round($consumed, 1),
                'target' => round($target, 1),
                'diff' => round($target - $consumed, 1), // + = still short (deficit), - = over
                'pct' => $target > 0 ? (int) round($consumed / $target * 100) : null,
            ];
        }

        $prev = FoodLog::where('client_id', $client->id)->where('status', 'confirmed')->whereDate('day', '<', $day)->max('day');
        $next = FoodLog::where('client_id', $client->id)->where('status', 'confirmed')->whereDate('day', '>', $day)->min('day');

        $methods = $confirmed->groupBy(fn (FoodLog $l) => $this->sourceKey($l, $aiByLog->get($l->id, collect())))->map->count();

        return response()->json([
            'day' => $day,
            'is_today' => $day === $today,
            'is_future' => $day > $today,
            'summary' => $row,
            'program' => $targets,
            'nutrients' => $nutrients,
            'meals' => $meals,
            'pending_logs' => $pending->map($serialize)->values()->all(),
            'sources' => $methods,
            'ai' => [
                'requests' => $aiByLog->flatten()->count(),
                'cost_usd' => round((float) $aiByLog->flatten()->sum('cost_usd'), 5),
            ],
            'prev_logged_day' => $prev ? Carbon::parse($prev)->toDateString() : null,
            'next_logged_day' => $next ? Carbon::parse($next)->toDateString() : null,
        ]);
    }

    private function authorizeClient(Request $request, Client $client): void
    {
        /** @var Staff $staff */
        $staff = $request->user();
        abort_unless($staff->canAccessClient($client, 'clients.view'), 403);
    }

    /**
     * @param  Collection<int, Program>  $programs
     */
    private function programFor(Collection $programs, string $day): ?Program
    {
        return $programs
            ->filter(fn (Program $p) => $p->starts_on && $p->starts_on->toDateString() <= $day
                && (! $p->ends_on || $p->ends_on->toDateString() >= $day))
            ->sortByDesc('starts_on')
            ->first();
    }

    private function programTargets(Program $program): array
    {
        return [
            'id' => $program->id,
            'daily_kcal' => (int) $program->daily_kcal,
            'protein_g' => (float) $program->protein_g,
            'carbs_g' => (float) $program->carbs_g,
            'fat_g' => (float) $program->fat_g,
            'fiber_g' => (float) $program->fiber_g,
            'starts_on' => $program->starts_on?->toDateString(),
            'ends_on' => $program->ends_on?->toDateString(),
            'meals_count' => $program->meals->count(),
        ];
    }

    /**
     * @param  Collection<int, FoodLog>  $logs
     */
    private function dayRow(string $iso, string $today, ?Program $program, Collection $logs, int $yellow): array
    {
        $kcal = (int) round($logs->sum('total_kcal'));
        $mealsLogged = $logs->pluck('program_meal_id')->filter()->unique()->count();
        $mealsExpected = $program ? $program->meals->count() : 0;
        $target = $program ? (int) $program->daily_kcal : 0;

        if ($iso > $today) {
            $status = 'future';
        } elseif (! $program && $logs->isEmpty()) {
            $status = 'out';
        } else {
            $status = $this->summaries->computeDayStatus($kcal, $target, $mealsLogged, $mealsExpected, $yellow)->value;
            if ($iso === $today && in_array($status, ['partial', 'none'], true)) {
                $status = $logs->isEmpty() ? 'today_empty' : 'today';
            }
        }

        return [
            'day' => $iso,
            'is_today' => $iso === $today,
            'in_program' => (bool) $program,
            'status' => $status,
            'kcal' => $kcal,
            'kcal_target' => $target,
            'protein_g' => round((float) $logs->sum('protein_g'), 1),
            'carbs_g' => round((float) $logs->sum('carbs_g'), 1),
            'fat_g' => round((float) $logs->sum('fat_g'), 1),
            'fiber_g' => round((float) $logs->sum('fiber_g'), 1),
            'meals_expected' => $mealsExpected,
            'meals_logged' => $mealsLogged,
            'logs_count' => $logs->count(),
            'photo_count' => $logs->where('method', 'photo')->count(),
            'last_logged_at' => optional($logs->max('logged_at'))->toIso8601String(),
            'titles' => $logs->sortBy('logged_at')->pluck('title')->filter()->take(4)->values()->all(),
        ];
    }

    private function rangeTotals(array $days): array
    {
        $logged = array_values(array_filter($days, fn ($d) => $d['logs_count'] > 0));
        $n = count($logged);
        $counts = array_count_values(array_column($days, 'status'));

        return [
            'logged_days' => $n,
            'program_days' => count(array_filter($days, fn ($d) => $d['in_program'] && $d['status'] !== 'future')),
            'avg_kcal' => $n ? (int) round(array_sum(array_column($logged, 'kcal')) / $n) : 0,
            'avg_protein_g' => $n ? round(array_sum(array_column($logged, 'protein_g')) / $n, 1) : 0,
            'ok' => $counts['ok'] ?? 0,
            'near' => $counts['near'] ?? 0,
            'over' => $counts['over'] ?? 0,
            'partial' => $counts['partial'] ?? 0,
            'none' => ($counts['none'] ?? 0),
        ];
    }

    private function sourceKey(FoodLog $log, Collection $ai): string
    {
        if ($log->method === 'photo') {
            return 'photo';
        }
        if ($ai->isNotEmpty() || $log->ai_recommendation) {
            return 'text_ai';
        }

        return 'catalog';
    }

    private function serializeLog(FoodLog $log, Collection $ai): array
    {
        $req = $ai->sortByDesc('id')->first();

        return [
            'id' => $log->id,
            'title' => $log->title,
            'status' => $log->status,
            'source' => $this->sourceKey($log, $ai),
            'method' => $log->method,
            'raw_input' => $log->raw_input,
            'ai_recommendation' => $log->ai_recommendation,
            'is_estimate' => (bool) $log->is_estimate,
            'logged_at' => $log->logged_at?->toIso8601String(),
            'meal_name' => $log->programMeal?->name,
            'kcal' => (int) round((float) $log->total_kcal),
            'protein_g' => round((float) $log->protein_g, 1),
            'carbs_g' => round((float) $log->carbs_g, 1),
            'fat_g' => round((float) $log->fat_g, 1),
            'fiber_g' => round((float) $log->fiber_g, 1),
            'edited_by_client' => $log->items->contains(fn ($i) => (bool) $i->user_edited),
            'items' => $log->items->map(fn ($i) => [
                'id' => $i->id,
                'name' => $i->name,
                'amount' => $i->amount !== null ? (float) $i->amount : null,
                'unit' => $i->unit,
                'grams' => $i->grams !== null ? (float) $i->grams : null,
                'kcal' => (int) round((float) $i->kcal),
                'protein_g' => round((float) $i->protein_g, 1),
                'carbs_g' => round((float) $i->carbs_g, 1),
                'fat_g' => round((float) $i->fat_g, 1),
                'fiber_g' => round((float) $i->fiber_g, 1),
                'user_edited' => (bool) $i->user_edited,
            ])->values()->all(),
            'photos' => $log->photos->map(fn ($p) => [
                'id' => $p->id,
                'url' => SignedMediaUrl::forPath($p->image_path),
            ])->values()->all(),
            'ai' => $req ? [
                'model' => $req->model,
                'simulated' => (bool) $req->is_simulated,
                'status' => $req->status,
                'duration_ms' => (int) $req->duration_ms,
                'cost_usd' => (float) $req->cost_usd,
            ] : null,
        ];
    }
}
