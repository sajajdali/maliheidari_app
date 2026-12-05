<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\Client;
use App\Domain\Content\Models\Article;
use App\Domain\Logging\Models\DailySummary;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Programs\Models\Program;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelDashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var Staff $staff */
        $staff = $request->user();
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $todayCarbon = now($tz)->startOfDay();
        $today = $todayCarbon->toDateString();
        $yesterday = $todayCarbon->copy()->subDay()->toDateString();

        $clientQuery = Client::query();
        if ($staff->hasScopedOnly('clients.view')) {
            $clientQuery->where('assigned_staff_id', $staff->id);
        }
        $clientIds = (clone $clientQuery)->pluck('id');

        $activeCount = (clone $clientQuery)->where('status', 'active')->count();
        $expiredCount = (clone $clientQuery)->where('status', 'expired')->count();
        $noProgramCount = (clone $clientQuery)->where('status', 'no_program')->count();

        $todaySummaries = DailySummary::whereIn('client_id', $clientIds)
            ->whereDate('day', $today)
            ->get()
            ->keyBy('client_id');

        $yesterdaySummaries = DailySummary::whereIn('client_id', $clientIds)
            ->whereDate('day', $yesterday)
            ->get()
            ->keyBy('client_id');

        $okToday = $todaySummaries->whereIn('status', ['ok', 'near'])->count();
        $overToday = $todaySummaries->where('status', 'over')->count();
        $partialToday = $todaySummaries->where('status', 'partial')->count();
        $loggedAnyToday = $todaySummaries->where('meals_logged', '>', 0)->count();
        $missingToday = max(0, $activeCount - $loggedAnyToday);

        $fullLoggedToday = $todaySummaries->filter(fn (DailySummary $s) => $s->meals_expected > 0 && $s->meals_logged >= $s->meals_expected)->count();
        $missedYesterdayCount = $yesterdaySummaries->filter(fn (DailySummary $s) => $s->meals_missed > 0 || $s->meals_logged < $s->meals_expected)->count();

        $unreadChats = Conversation::whereIn('client_id', $clientIds)
            ->where('unread_staff', '>', 0)
            ->count();

        // 14-day stacked chart: accurate client counts per day across 4 buckets
        $chartDays = [];
        $all14 = DailySummary::whereIn('client_id', $clientIds)
            ->whereBetween('day', [$todayCarbon->copy()->subDays(13)->toDateString(), $today])
            ->get()
            ->groupBy(fn (DailySummary $s) => $s->day->toDateString());

        for ($i = 13; $i >= 0; $i--) {
            $d = $todayCarbon->copy()->subDays($i)->toDateString();
            $rows = $all14->get($d, collect());
            $ok = $rows->whereIn('status', ['ok', 'near'])->count();
            $partial = $rows->where('status', 'partial')->count();
            $over = $rows->where('status', 'over')->count();
            $logged = $ok + $partial + $over;
            $none = max($rows->where('status', 'none')->count(), max(0, $activeCount - $logged));
            $chartDays[] = [
                'day' => $d,
                'ok' => $ok,
                'partial' => $partial,
                'over' => $over,
                'none' => $none,
            ];
        }

        $expiringSoon = Program::with('client', 'package')
            ->whereIn('client_id', $clientIds)
            ->where('status', 'active')
            ->whereBetween('ends_on', [$today, $todayCarbon->copy()->addDays(7)->toDateString()])
            ->orderBy('ends_on')
            ->limit(10)
            ->get()
            ->map(function (Program $p) use ($todayCarbon, $tz) {
                $daysLeft = max(0, (int) $todayCarbon->diffInDays(Carbon::parse($p->ends_on, $tz), false));

                return [
                    'program_id' => $p->id,
                    'client_id' => $p->client_id,
                    'code' => $p->client?->code,
                    'full_name' => $p->client?->full_name,
                    'avatar_url' => $p->client?->avatar_url,
                    'mobile' => $p->client?->mobile,
                    'package_name' => $p->package?->name,
                    'ends_on' => $p->ends_on->toDateString(),
                    'days_left' => $daysLeft,
                    'days_remaining' => $daysLeft,
                ];
            });

        $recentChats = Conversation::with(['client', 'messages' => fn ($q) => $q->latest('id')->limit(1)])
            ->whereIn('client_id', $clientIds)
            ->where('status', 'open')
            ->where('unread_staff', '>', 0)
            ->orderByDesc('last_message_at')
            ->limit(6)
            ->get()
            ->map(function (Conversation $c) {
                $preview = $c->messages->first()?->body;

                return [
                    'id' => $c->id,
                    'client_id' => $c->client_id,
                    'code' => $c->client?->code,
                    'full_name' => $c->client?->full_name,
                    'client_name' => $c->client?->full_name,
                    'avatar_url' => $c->client?->avatar_url,
                    'unread_staff' => $c->unread_staff,
                    'last_message_at' => $c->last_message_at?->toIso8601String(),
                    'wait_minutes' => $c->last_message_at ? max(1, (int) $c->last_message_at->diffInMinutes(now())) : 0,
                    'preview' => $preview,
                    'last_message' => $preview,
                    'chat_closed' => ! (bool) ($c->client?->chat_enabled ?? true),
                ];
            });

        // Follow-ups table: active clients with missed meals, over cap, expiring soon, or no log today
        $activeClients = Client::with(['activeProgram'])
            ->whereIn('id', $clientIds)
            ->where('status', 'active')
            ->get();

        $followUps = [];
        foreach ($activeClients as $c) {
            $prog = $c->activeProgram;
            $ts = $todaySummaries->get($c->id);
            $daysLeft = $prog ? max(0, (int) $todayCarbon->diffInDays(Carbon::parse($prog->ends_on, $tz), false)) : null;

            $issueType = null;
            $issueLabel = null;
            if ($ts && $ts->status === 'over') {
                $issueType = 'over';
                $issueLabel = 'بیشتر از سقف ('.($ts->kcal_consumed - $ts->kcal_target).'+)';
            } elseif ($ts && $ts->meals_missed > 0) {
                $issueType = 'missed';
                $issueLabel = $ts->meals_missed.' وعده ثبت‌نشده';
            } elseif ($daysLeft !== null && $daysLeft <= 7) {
                $issueType = 'expiring';
                $issueLabel = $daysLeft === 0 ? 'پایان اشتراک امروز' : $daysLeft.' روز تا پایان اشتراک';
            } elseif (! $ts || $ts->meals_logged === 0) {
                $issueType = 'no_log';
                $issueLabel = 'امروز بدون ثبت';
            }

            if ($issueType) {
                $followUps[] = [
                    'client_id' => $c->id,
                    'code' => $c->code,
                    'full_name' => $c->full_name,
                    'avatar_url' => $c->avatar_url,
                    'mobile' => $c->mobile,
                    'issue_type' => $issueType,
                    'issue_label' => $issueLabel,
                    'last_activity_at' => $c->last_seen_at?->toIso8601String(),
                    'last_activity' => $c->last_seen_at?->toIso8601String(),
                    'ends_on' => $prog?->ends_on?->toDateString(),
                    'days_left' => $daysLeft,
                    'days_remaining' => $daysLeft,
                ];
            }
        }

        $articles = Article::where('status', 'published')
            ->orderByDesc('published_at')
            ->limit(20)
            ->get(['id', 'slug', 'title']);

        $totalClients = (clone $clientQuery)->count();

        return response()->json([
            'today' => $today,
            'counts' => [
                'total_clients' => $totalClients,
                'active_clients' => $activeCount,
                'unread_chats' => $unreadChats,
            ],
            'kpis' => [
                'active_clients' => $activeCount,
                'expired_clients' => $expiredCount,
                'no_program_clients' => $noProgramCount,
                'logged_today' => $loggedAnyToday,
                'full_logged_today' => $fullLoggedToday,
                'logged_ok_today' => $fullLoggedToday,
                'logged_today_rate' => $activeCount > 0 ? round(($loggedAnyToday / $activeCount) * 100) : 0,
                'on_target_today' => $okToday,
                'over_today' => $overToday,
                'over_cap_today' => $overToday,
                'missed_yesterday' => $missedYesterdayCount,
                'missing_today' => $missingToday,
                'expiring_soon' => $expiringSoon->count(),
                'expiring_7d' => $expiringSoon->count(),
                'expiring_today' => $expiringSoon->where('days_left', 0)->count(),
                'unread_chats' => $unreadChats,
                'compliance_pct' => $activeCount > 0 ? round(($loggedAnyToday / $activeCount) * 100) : 0,
            ],
            'chart_14d' => $chartDays,
            'donut' => [
                'ok' => $okToday,
                'partial' => $partialToday,
                'over' => $overToday,
                'none' => $missingToday,
                'total' => $activeCount,
            ],
            'today_donut' => [
                'ok' => $okToday,
                'partial' => $partialToday,
                'over' => $overToday,
                'none' => $missingToday,
                'total' => $activeCount,
            ],
            'follow_ups' => $followUps,
            'followups' => $followUps,
            'expiring_soon' => $expiringSoon,
            'unread_conversations' => $recentChats,
            'waiting_chats' => $recentChats,
            'published_articles' => $articles,
        ]);
    }
}
