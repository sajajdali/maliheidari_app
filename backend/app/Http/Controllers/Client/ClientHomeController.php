<?php

namespace App\Http\Controllers\Client;

use App\Domain\Care\Services\CareService;
use App\Domain\Clients\Models\Client;
use App\Domain\Content\Models\FeaturedArticle;
use App\Domain\Logging\Models\DailySummary;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Logging\Services\DailySummaryService;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\InboxMessage;
use App\Http\Controllers\Controller;
use App\Services\Media\SignedMediaUrl;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientHomeController extends Controller
{
    public function today(Request $request, DailySummaryService $summaries, CareService $care): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = $request->query('day') ?: now($tz)->toDateString();
        $program = $client->activeProgram()->with('meals')->first();
        abort_unless($program, 402, 'دوره فعالی یافت نشد.');

        $summary = $summaries->recalculate($client, $program, $today, false);

        $logs = FoodLog::with('items', 'photos')
            ->where('client_id', $client->id)
            ->whereDate('day', $today)
            ->where('status', 'confirmed')
            ->orderBy('logged_at')
            ->get();

        $mealSlots = $program->meals->map(function ($pm) use ($logs, $summaries, $today) {
            $slotLogs = $logs->where('program_meal_id', $pm->id)->values();
            $loggedKcal = (int) $slotLogs->sum('total_kcal');
            $state = $summaries->mealState($pm, $today, $slotLogs->isNotEmpty());

            return [
                'id' => $pm->id,
                'program_meal_id' => $pm->id,
                'meal_type_id' => $pm->meal_type_id,
                'name' => $pm->name,
                'position' => $pm->position,
                'kcal_target' => (int) $pm->kcal_target,
                'kcal_share_pct' => (int) $pm->kcal_share_pct,
                'window_start' => $pm->window_start ? substr($pm->window_start, 0, 5) : null,
                'window_end' => $pm->window_end ? substr($pm->window_end, 0, 5) : null,
                'logged_kcal' => $loggedKcal,
                'kcal_consumed' => $loggedKcal,
                'state' => $state,
                'logs' => $slotLogs->map(fn (FoodLog $l) => [
                    'id' => $l->id,
                    'program_meal_id' => $l->program_meal_id,
                    'day' => $l->day->toDateString(),
                    'title' => $l->title,
                    'method' => $l->method,
                    'status' => $l->status,
                    'raw_input' => $l->raw_input,
                    'total_kcal' => (int) $l->total_kcal,
                    'protein_g' => (float) $l->protein_g,
                    'carbs_g' => (float) $l->carbs_g,
                    'fat_g' => (float) $l->fat_g,
                    'fiber_g' => (float) $l->fiber_g,
                    'ai_recommendation' => $l->ai_recommendation,
                    'logged_at' => $l->logged_at?->toIso8601String(),
                    'items' => $l->items->map(fn ($it) => [
                        'id' => $it->id,
                        'name' => $it->name,
                        'amount' => (float) $it->amount,
                        'unit' => $it->unit,
                        'grams' => $it->grams ? (float) $it->grams : null,
                        'kcal' => (float) $it->kcal,
                        'protein_g' => (float) $it->protein_g,
                        'carbs_g' => (float) $it->carbs_g,
                        'fat_g' => (float) $it->fat_g,
                        'fiber_g' => (float) $it->fiber_g,
                    ]),
                    'photos' => $l->photos->map(fn ($p) => [
                        'id' => $p->id,
                        'url' => SignedMediaUrl::forPath($p->image_path),
                    ]),
                ]),
            ];
        });

        $featured = FeaturedArticle::with('article.category')
            ->whereDate('day', '<=', $today)
            ->orderByDesc('day')
            ->first();

        $featuredArticle = $featured?->article && $featured->article->status === 'published'
            ? [
                'id' => $featured->article->id,
                'slug' => $featured->article->slug,
                'kind' => $featured->article->kind,
                'title' => $featured->article->title,
                'summary' => $featured->article->summary,
                'cover_url' => $featured->article->cover_path ? SignedMediaUrl::forPath($featured->article->cover_path) : '/assets/2868d8d23f989ae00bfdeaca8e32cc49.jpg',
                'read_minutes' => $featured->article->read_minutes,
                'published_at' => $featured->article->published_at?->toIso8601String(),
                'views_count' => $featured->article->views_count,
                'category' => $featured->article->category ? [
                    'id' => $featured->article->category->id,
                    'name' => $featured->article->category->name,
                    'slug' => $featured->article->category->slug,
                ] : null,
            ]
            : null;

        $unreadInboxCount = InboxMessage::where('client_id', $client->id)->whereNull('read_at')->count();
        $unreadChatCount = (int) (Conversation::where('client_id', $client->id)->value('unread_client') ?? 0);

        $todayStart = now($tz)->startOfDay();
        $kcalOverToday = max(0, (int) $summary->kcal_consumed - (int) $summary->kcal_target);
        $activePopups = InboxMessage::where('client_id', $client->id)
            ->where('show_as_popup', true)
            ->whereNull('popup_seen_at')
            ->where('created_at', '>=', $todayStart)
            ->orderByDesc('id')
            ->limit(8)
            ->get(['id', 'kind', 'title', 'body', 'action_url', 'show_as_popup', 'popup_seen_at', 'read_at', 'created_at'])
            ->filter(function (InboxMessage $msg) use ($kcalOverToday) {
                $title = (string) ($msg->title ?? '');
                $isOverCapAlert = str_contains($title, 'سقف') || str_contains($title, 'عبور');
                if ($isOverCapAlert && $kcalOverToday <= 0) {
                    return false;
                }

                return true;
            })
            ->take(3)
            ->values();

        // Week strip statuses (Saturday -> Friday containing selected day)
        $center = Carbon::parse($today, $tz);
        $daysSinceSaturday = ($center->dayOfWeek + 1) % 7; // Sat=0, Sun=1, ..., Fri=6
        $weekStart = $center->copy()->subDays($daysSinceSaturday);
        $weekEnd = $weekStart->copy()->addDays(6);
        $weekSummaries = DailySummary::where('client_id', $client->id)
            ->whereBetween('day', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->get()
            ->keyBy(fn (DailySummary $s) => $s->day->toDateString());

        $todayStr = now($tz)->toDateString();
        $logGate = $program->foodLogGate($today);
        $weekDays = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $weekStart->copy()->addDays($i);
            $dStr = $d->toDateString();
            $s = $weekSummaries->get($dStr);
            $dayGate = $program->foodLogGate($dStr, $todayStr);
            $weekDays[] = [
                'day' => $dStr,
                'status' => $s ? $s->status : ($dStr > $todayStr ? 'future' : 'none'),
                'kcal_consumed' => $s ? (int) $s->kcal_consumed : 0,
                'kcal_target' => $s ? (int) $s->kcal_target : (int) $program->daily_kcal,
                'is_today' => $dStr === $todayStr,
                'can_log' => $dayGate['can_log'],
                'log_block_reason' => $dayGate['reason'],
            ];
        }

        $daysTotal = max(1, $program->starts_on->diffInDays($program->ends_on) + 1);
        $dayNumber = min($daysTotal, max(1, $program->starts_on->diffInDays(Carbon::parse($today)) + 1));
        $daysRemaining = max(0, Carbon::parse($today)->diffInDays($program->ends_on, false));

        $latestScan = $client->latestConfirmedInBody()->first();
        $curWeight = $latestScan?->weight_kg ? (float) $latestScan->weight_kg : null;
        $targetWeight = $latestScan?->target_weight_kg ? (float) $latestScan->target_weight_kg : null;

        return response()->json([
            'day' => $today,
            'today' => $todayStr,
            'can_log' => $logGate['can_log'],
            'log_block_reason' => $logGate['reason'],
            'log_block_message' => $logGate['message'],
            'body_stats' => [
                'current_weight_kg' => $curWeight,
                'target_weight_kg' => $targetWeight,
                'excess_weight_kg' => ($curWeight !== null && $targetWeight !== null) ? round(max(0, $curWeight - $targetWeight), 1) : null,
                'bmr_kcal' => $latestScan?->bmr_kcal,
            ],
            'program' => [
                'id' => $program->id,
                'status' => $program->status,
                'goal' => $program->goal,
                'starts_on' => $program->starts_on->toDateString(),
                'ends_on' => $program->ends_on->toDateString(),
                'day_number' => $dayNumber,
                'days_total' => $daysTotal,
                'days_remaining' => $daysRemaining,
                'daily_kcal' => (int) $program->daily_kcal,
                'protein_g' => (int) $program->protein_g,
                'carbs_g' => (int) $program->carbs_g,
                'fat_g' => (int) $program->fat_g,
                'fiber_g' => (int) $program->fiber_g,
            ],
            'summary' => [
                'day' => $today,
                'kcal_target' => (int) $summary->kcal_target,
                'kcal_consumed' => (int) $summary->kcal_consumed,
                'kcal_remaining' => max(0, (int) $summary->kcal_target - (int) $summary->kcal_consumed),
                'kcal_over' => max(0, (int) $summary->kcal_consumed - (int) $summary->kcal_target),
                'protein_g' => (float) $summary->protein_g,
                'carbs_g' => (float) $summary->carbs_g,
                'fat_g' => (float) $summary->fat_g,
                'fiber_g' => (float) $summary->fiber_g,
                'meals_logged' => (int) $summary->meals_logged,
                'meals_expected' => (int) $summary->meals_expected,
                'meals_missed' => (int) $summary->meals_missed,
                'status' => $summary->status,
            ],
            'week_days' => $weekDays,
            'meals' => $mealSlots,
            'featured_article' => $featuredArticle,
            'must_read_article' => $featuredArticle,
            'unread_inbox_count' => $unreadInboxCount,
            'unread_inbox' => $unreadInboxCount,
            'unread_chat' => $unreadChatCount,
            'popups' => $activePopups,
            'chat_enabled' => $client->chat_enabled,
            'care' => $care->homeBlock($client, $program, $today),
        ]);
    }

    public function calendarMonth(Request $request, DailySummaryService $summariesService): JsonResponse
    {
        /** @var Client $client */
        $client = $request->user();
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $todayStr = now($tz)->toDateString();
        $from = $request->query('from', now($tz)->subDays(29)->toDateString());
        $to = $request->query('to', $todayStr);
        $program = $client->activeProgram()->with('meals')->first();

        $summaries = DailySummary::where('client_id', $client->id)
            ->whereBetween('day', [$from, $to])
            ->orderBy('day')
            ->get()
            ->keyBy(fn (DailySummary $s) => $s->day->toDateString());

        $logsByDay = FoodLog::where('client_id', $client->id)
            ->whereBetween('day', [$from, $to])
            ->where('status', 'confirmed')
            ->get()
            ->groupBy(fn (FoodLog $l) => $l->day->toDateString());

        $days = [];
        $cursor = Carbon::parse($from, $tz);
        $end = Carbon::parse($to, $tz);
        while ($cursor->lte($end)) {
            $dStr = $cursor->toDateString();
            $s = $summaries->get($dStr);
            $dayLogs = $logsByDay->get($dStr, collect());
            $mealsDetail = $program ? $program->meals->map(function ($pm) use ($dayLogs, $summariesService, $dStr) {
                $slotLogs = $dayLogs->where('program_meal_id', $pm->id);
                $kcal = (int) $slotLogs->sum('total_kcal');

                return [
                    'id' => $pm->id,
                    'name' => $pm->name,
                    'kcal_target' => (int) $pm->kcal_target,
                    'logged_kcal' => $kcal,
                    'logged' => $slotLogs->isNotEmpty(),
                    'state' => $summariesService->mealState($pm, $dStr, $slotLogs->isNotEmpty()),
                ];
            })->values() : [];

            $dayGate = $program
                ? $program->foodLogGate($dStr, $todayStr)
                : ['can_log' => false, 'reason' => 'no_program', 'message' => 'دوره فعالی یافت نشد.'];
            $days[] = [
                'day' => $dStr,
                'kcal_target' => $s ? (int) $s->kcal_target : (int) ($program?->daily_kcal ?? 0),
                'kcal_consumed' => $s ? (int) $s->kcal_consumed : 0,
                'protein_g' => $s ? (float) $s->protein_g : 0,
                'carbs_g' => $s ? (float) $s->carbs_g : 0,
                'fat_g' => $s ? (float) $s->fat_g : 0,
                'meals_logged' => $s ? (int) $s->meals_logged : 0,
                'meals_expected' => $s ? (int) $s->meals_expected : ($program ? $program->meals->count() : 4),
                'status' => $s ? $s->status : ($dStr > $todayStr ? 'future' : 'none'),
                'in_program' => $program ? $program->coversDay($dStr) : false,
                'can_log' => (bool) $dayGate['can_log'],
                'log_block_reason' => $dayGate['reason'],
                'meals' => $mealsDetail,
            ];
            $cursor->addDay();
        }

        $streak = 0;
        $byDay = DailySummary::where('client_id', $client->id)
            ->whereDate('day', '<=', $todayStr)
            ->orderByDesc('day')
            ->limit(60)
            ->get()
            ->keyBy(fn (DailySummary $s) => $s->day->toDateString());
        $sc = now($tz)->copy();
        for ($i = 0; $i < 60; $i++) {
            $d = $sc->toDateString();
            $row = $byDay->get($d);
            if ($row && $row->meals_logged > 0) {
                $streak++;
                $sc->subDay();
            } else {
                if ($i === 0) {
                    $sc->subDay();
                    continue;
                }
                break;
            }
        }

        return response()->json([
            'from' => $from,
            'to' => $to,
            'today' => $todayStr,
            'streak_days' => $streak,
            'program' => $program ? [
                'id' => $program->id,
                'daily_kcal' => (int) $program->daily_kcal,
                'starts_on' => $program->starts_on->toDateString(),
                'ends_on' => $program->ends_on->toDateString(),
            ] : null,
            'days' => $days,
        ]);
    }
}
