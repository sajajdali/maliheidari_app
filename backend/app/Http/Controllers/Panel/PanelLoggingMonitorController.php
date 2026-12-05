<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Logging\Models\FoodLog;
use App\Domain\Logging\Services\DailySummaryService;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Programs\Models\Program;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelLoggingMonitorController extends Controller
{
    public function today(Request $request, DailySummaryService $summaries): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $nowLocal = now($tz);
        $day = $request->query('day') ?: $nowLocal->toDateString();
        $statusFilter = $request->query('status', 'all');
        $mealFilter = $request->query('meal_name');

        $programQuery = Program::with([
            'client:id,code,first_name,last_name,avatar_path,mobile,status,assigned_staff_id,chat_enabled',
            'meals',
        ])->where('status', 'active');

        if ($staff->hasScopedOnly('clients.view')) {
            $programQuery->whereHas('client', fn ($q) => $q->where('assigned_staff_id', $staff->id));
        }

        if ($q = trim((string) $request->query('q', ''))) {
            $programQuery->whereHas('client', fn ($c) => $c
                ->where('first_name', 'like', "%{$q}%")
                ->orWhere('last_name', 'like', "%{$q}%")
                ->orWhere('mobile', 'like', "%{$q}%")
                ->orWhere('code', 'like', "%{$q}%"));
        }

        $programs = $programQuery->get();
        $clientIds = $programs->pluck('client_id')->unique();

        $logsAll = FoodLog::whereIn('client_id', $clientIds)
            ->whereDate('day', $day)
            ->where('status', 'confirmed')
            ->get()
            ->groupBy('client_id');

        $lastMsgs = InboxMessage::whereIn('client_id', $clientIds)
            ->orderByDesc('id')
            ->get()
            ->groupBy('client_id');

        $allRows = [];
        $allLoggedCount = 0;
        $hasMissedCount = 0;
        $hasDueCount = 0;
        $noLogsCount = 0;

        foreach ($programs as $program) {
            $client = $program->client;
            if (! $client) {
                continue;
            }
            $logs = $logsAll->get($client->id, collect());
            $loggedKcal = (int) $logs->sum('total_kcal');
            $mealsLogged = $logs->pluck('program_meal_id')->filter()->unique()->count();
            $mealsExpected = $program->meals->count();

            $mealStatuses = $program->meals->map(function ($pm) use ($logs, $summaries, $day, $nowLocal) {
                $slotLogs = $logs->where('program_meal_id', $pm->id);
                $hasLog = $slotLogs->isNotEmpty();

                return [
                    'program_meal_id' => $pm->id,
                    'name' => $pm->name,
                    'window_start' => $pm->window_start ? substr($pm->window_start, 0, 5) : null,
                    'window_end' => $pm->window_end ? substr($pm->window_end, 0, 5) : null,
                    'kcal_target' => (int) $pm->kcal_target,
                    'logged_kcal' => (int) $slotLogs->sum('total_kcal'),
                    'state' => $summaries->mealState($pm, $day, $hasLog, $nowLocal),
                ];
            })->values();

            $missedCount = $mealStatuses->where('state', 'missed')->count();
            $dueCount = $mealStatuses->where('state', 'due')->count();
            $dayStatus = $summaries->computeDayStatus($loggedKcal, (int) $program->daily_kcal, $mealsLogged, $mealsExpected)->value;

            if ($missedCount === 0 && $mealsLogged > 0) {
                $allLoggedCount++;
            }
            if ($missedCount > 0) {
                $hasMissedCount++;
            }
            if ($dueCount > 0) {
                $hasDueCount++;
            }
            if ($mealsLogged === 0) {
                $noLogsCount++;
            }

            $row = [
                'client_id' => $client->id,
                'code' => $client->code,
                'full_name' => $client->full_name,
                'avatar_url' => $client->avatar_url,
                'mobile' => $client->mobile,
                'chat_enabled' => $client->chat_enabled,
                'program_id' => $program->id,
                'daily_kcal' => (int) $program->daily_kcal,
                'kcal_consumed' => $loggedKcal,
                'meals_logged' => $mealsLogged,
                'meals_expected' => $mealsExpected,
                'missed_count' => $missedCount,
                'due_count' => $dueCount,
                'status' => $dayStatus,
                'last_message_at' => $lastMsgs->get($client->id, collect())->first()?->created_at?->toIso8601String(),
                'meals' => $mealStatuses,
            ];

            $allRows[] = $row;
        }

        $filteredRows = collect($allRows)->filter(function ($r) use ($statusFilter, $mealFilter) {
            if ($mealFilter && $mealFilter !== 'all') {
                if (! collect($r['meals'])->contains('name', $mealFilter)) {
                    return false;
                }
            }
            if ($statusFilter === 'missed' || $statusFilter === 'missed_meal') {
                return $r['missed_count'] > 0;
            }
            if ($statusFilter === 'none') {
                return $r['meals_logged'] === 0;
            }
            if ($statusFilter === 'complete') {
                return $r['missed_count'] === 0 && $r['meals_logged'] > 0;
            }

            return true;
        })->values();

        return response()->json([
            'day' => $day,
            'now_time' => $nowLocal->format('H:i'),
            'kpis' => [
                'all_logged' => $allLoggedCount,
                'has_missed' => $hasMissedCount,
                'has_due' => $hasDueCount,
                'no_logs' => $noLogsCount,
            ],
            'rows' => $filteredRows,
        ]);
    }
}
