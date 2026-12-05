<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\Client;
use App\Domain\Logging\Models\AiRequest;
use App\Domain\Messaging\Models\SmsLog;
use App\Domain\Staff\Models\Staff;
use App\Http\Controllers\Controller;
use App\Services\AI\OpenAiPricing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PanelUsageController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        return response()->json([
            'period' => (string) $request->query('period', 'all'),
            'ai' => $this->buildAiSummary($request),
            'sms' => $this->buildSmsSummary($request),
            'pricing_catalog' => OpenAiPricing::catalog(),
        ]);
    }

    public function ai(Request $request): JsonResponse
    {
        return response()->json([
            'period' => (string) $request->query('period', 'all'),
            'ai' => $this->buildAiSummary($request),
            'pricing_catalog' => OpenAiPricing::catalog(),
        ]);
    }

    public function sms(Request $request): JsonResponse
    {
        return response()->json([
            'period' => (string) $request->query('period', 'all'),
            'sms' => $this->buildSmsSummary($request),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAiSummary(Request $request): array
    {
        /** @var Staff $staff */
        $staff = $request->user();
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $period = (string) $request->query('period', 'all');
        $search = trim((string) $request->query('q', ''));
        $kind = trim((string) $request->query('kind', ''));

        $base = AiRequest::query();
        $this->applyStaffClientScope($base, $staff);

        if ($kind !== '' && in_array($kind, ['food_photo', 'food_text', 'inbody'], true)) {
            $base->where('kind', $kind);
        }

        // Fixed time-window KPIs (always visible regardless of selected period)
        $todayStartUtc = now($tz)->startOfDay()->utc();
        $monthStartUtc = now($tz)->startOfMonth()->utc();

        $allTimeCost = (float) (clone $base)->sum('cost_usd');
        $monthCost = (float) (clone $base)->where('created_at', '>=', $monthStartUtc)->sum('cost_usd');
        $todayCost = (float) (clone $base)->where('created_at', '>=', $todayStartUtc)->sum('cost_usd');

        $filtered = clone $base;
        $this->applyPeriodFilter($filtered, $period, $tz);

        if ($search !== '') {
            $matchingIds = Client::query()
                ->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('mobile', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                })
                ->pluck('id');
            $filtered->whereIn('client_id', $matchingIds);
        }

        $agg = (clone $filtered)
            ->selectRaw('
                COUNT(*) as total_requests,
                SUM(CASE WHEN status = "ok" THEN 1 ELSE 0 END) as ok_requests,
                SUM(CASE WHEN status != "ok" THEN 1 ELSE 0 END) as error_requests,
                COALESCE(SUM(tokens_in), 0) as total_tokens_in,
                COALESCE(SUM(cached_tokens_in), 0) as total_cached_tokens_in,
                COALESCE(SUM(tokens_out), 0) as total_tokens_out,
                COALESCE(SUM(cost_usd), 0) as period_cost_usd,
                COALESCE(SUM(CASE WHEN is_simulated = 0 THEN cost_usd ELSE 0 END), 0) as live_cost_usd,
                COALESCE(SUM(CASE WHEN is_simulated = 1 THEN cost_usd ELSE 0 END), 0) as simulated_cost_usd
            ')
            ->first();

        $totalReq = (int) ($agg->total_requests ?? 0);
        $periodCost = round((float) ($agg->period_cost_usd ?? 0), 6);
        $tokensIn = (int) ($agg->total_tokens_in ?? 0);
        $tokensOut = (int) ($agg->total_tokens_out ?? 0);

        // Per-client USD spend aggregation
        $perClientRows = (clone $filtered)
            ->selectRaw('
                client_id,
                COUNT(*) as requests,
                SUM(CASE WHEN kind = "food_photo" THEN 1 ELSE 0 END) as food_photo_count,
                SUM(CASE WHEN kind = "food_text" THEN 1 ELSE 0 END) as food_text_count,
                SUM(CASE WHEN kind = "inbody" THEN 1 ELSE 0 END) as inbody_count,
                COALESCE(SUM(tokens_in), 0) as tokens_in,
                COALESCE(SUM(tokens_out), 0) as tokens_out,
                COALESCE(SUM(cost_usd), 0) as cost_usd,
                COALESCE(SUM(CASE WHEN is_simulated = 0 THEN cost_usd ELSE 0 END), 0) as live_cost_usd,
                MAX(created_at) as last_used_at
            ')
            ->groupBy('client_id')
            ->orderByDesc(DB::raw('COALESCE(SUM(cost_usd), 0)'))
            ->limit(100)
            ->get();

        $clientIds = $perClientRows->pluck('client_id')->filter()->unique()->values();
        $clientsMap = Client::withTrashed()
            ->whereIn('id', $clientIds)
            ->get(['id', 'code', 'first_name', 'last_name', 'avatar_path', 'mobile', 'status'])
            ->keyBy('id');

        $byClient = $perClientRows->map(function ($row) use ($clientsMap) {
            /** @var Client|null $c */
            $c = $row->client_id ? $clientsMap->get($row->client_id) : null;
            $tIn = (int) $row->tokens_in;
            $tOut = (int) $row->tokens_out;

            return [
                'client_id' => $row->client_id ? (int) $row->client_id : null,
                'code' => $c?->code ?? '—',
                'full_name' => $c ? $c->full_name : 'عمومی / بدون مراجع',
                'avatar_url' => $c?->avatar_url,
                'mobile' => $c?->mobile ?? '—',
                'status' => $c?->status ?? 'unknown',
                'requests' => (int) $row->requests,
                'food_photo_count' => (int) $row->food_photo_count,
                'food_text_count' => (int) $row->food_text_count,
                'inbody_count' => (int) $row->inbody_count,
                'tokens_in' => $tIn,
                'tokens_out' => $tOut,
                'total_tokens' => $tIn + $tOut,
                'cost_usd' => round((float) $row->cost_usd, 6),
                'live_cost_usd' => round((float) $row->live_cost_usd, 6),
                'last_used_at' => $row->last_used_at,
            ];
        })->values();

        $byModel = (clone $filtered)
            ->selectRaw('
                model,
                COUNT(*) as requests,
                COALESCE(SUM(tokens_in), 0) as tokens_in,
                COALESCE(SUM(tokens_out), 0) as tokens_out,
                COALESCE(SUM(cost_usd), 0) as cost_usd
            ')
            ->groupBy('model')
            ->orderByDesc(DB::raw('COALESCE(SUM(cost_usd), 0)'))
            ->get()
            ->map(fn ($r) => [
                'model' => (string) $r->model,
                'requests' => (int) $r->requests,
                'tokens_in' => (int) $r->tokens_in,
                'tokens_out' => (int) $r->tokens_out,
                'cost_usd' => round((float) $r->cost_usd, 6),
            ]);

        $byKind = (clone $filtered)
            ->selectRaw('
                kind,
                COUNT(*) as requests,
                COALESCE(SUM(tokens_in), 0) as tokens_in,
                COALESCE(SUM(tokens_out), 0) as tokens_out,
                COALESCE(SUM(cost_usd), 0) as cost_usd
            ')
            ->groupBy('kind')
            ->orderByDesc(DB::raw('COALESCE(SUM(cost_usd), 0)'))
            ->get()
            ->map(fn ($r) => [
                'kind' => (string) $r->kind,
                'requests' => (int) $r->requests,
                'tokens_in' => (int) $r->tokens_in,
                'tokens_out' => (int) $r->tokens_out,
                'cost_usd' => round((float) $r->cost_usd, 6),
            ]);

        // 14-day daily spend chart
        $daily14d = [];
        for ($i = 13; $i >= 0; $i--) {
            $dayLocal = now($tz)->subDays($i);
            $dayStart = $dayLocal->copy()->startOfDay()->utc();
            $dayEnd = $dayLocal->copy()->endOfDay()->utc();
            $dayAgg = (clone $base)
                ->whereBetween('created_at', [$dayStart, $dayEnd])
                ->selectRaw('COUNT(*) as requests, COALESCE(SUM(cost_usd), 0) as cost_usd, COALESCE(SUM(tokens_in + tokens_out), 0) as tokens')
                ->first();

            $daily14d[] = [
                'day' => $dayLocal->toDateString(),
                'requests' => (int) ($dayAgg->requests ?? 0),
                'cost_usd' => round((float) ($dayAgg->cost_usd ?? 0), 6),
                'tokens' => (int) ($dayAgg->tokens ?? 0),
            ];
        }

        $recent = (clone $filtered)
            ->with('client:id,code,first_name,last_name,avatar_path,mobile')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (AiRequest $r) => [
                'id' => $r->id,
                'client_id' => $r->client_id,
                'client_name' => $r->client ? $r->client->full_name : '—',
                'kind' => $r->kind,
                'provider' => $r->provider,
                'model' => $r->model,
                'tokens_in' => (int) $r->tokens_in,
                'cached_tokens_in' => (int) $r->cached_tokens_in,
                'tokens_out' => (int) $r->tokens_out,
                'cost_usd' => round((float) $r->cost_usd, 6),
                'duration_ms' => (int) $r->duration_ms,
                'status' => $r->status,
                'is_simulated' => (bool) $r->is_simulated,
                'error' => $r->error,
                'created_at' => $r->created_at?->toIso8601String(),
            ]);

        return [
            'totals' => [
                'total_cost_usd' => round($allTimeCost, 6),
                'period_cost_usd' => $periodCost,
                'month_cost_usd' => round($monthCost, 6),
                'today_cost_usd' => round($todayCost, 6),
                'live_cost_usd' => round((float) ($agg->live_cost_usd ?? 0), 6),
                'simulated_cost_usd' => round((float) ($agg->simulated_cost_usd ?? 0), 6),
                'total_requests' => $totalReq,
                'ok_requests' => (int) ($agg->ok_requests ?? 0),
                'error_requests' => (int) ($agg->error_requests ?? 0),
                'total_tokens_in' => $tokensIn,
                'total_cached_tokens_in' => (int) ($agg->total_cached_tokens_in ?? 0),
                'total_tokens_out' => $tokensOut,
                'total_tokens' => $tokensIn + $tokensOut,
                'avg_cost_per_request_usd' => $totalReq > 0 ? round($periodCost / $totalReq, 6) : 0.0,
            ],
            'by_client' => $byClient,
            'by_model' => $byModel,
            'by_kind' => $byKind,
            'daily_14d' => $daily14d,
            'recent_requests' => $recent,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSmsSummary(Request $request): array
    {
        /** @var Staff $staff */
        $staff = $request->user();
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $period = (string) $request->query('period', 'all');
        $search = trim((string) $request->query('q', ''));

        $base = SmsLog::query();
        $this->applyStaffClientScope($base, $staff);

        $todayStartUtc = now($tz)->startOfDay()->utc();
        $monthStartUtc = now($tz)->startOfMonth()->utc();

        $todaySent = (clone $base)
            ->whereIn('status', ['sent', 'delivered'])
            ->where('created_at', '>=', $todayStartUtc)
            ->count();
        $monthSent = (clone $base)
            ->whereIn('status', ['sent', 'delivered'])
            ->where('created_at', '>=', $monthStartUtc)
            ->count();
        $monthCost = (int) (clone $base)
            ->whereIn('status', ['sent', 'delivered'])
            ->where('created_at', '>=', $monthStartUtc)
            ->sum('cost_toman');

        $filtered = clone $base;
        $this->applyPeriodFilter($filtered, $period, $tz);

        if ($search !== '') {
            $matchingIds = Client::query()
                ->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('mobile', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                })
                ->pluck('id');
            $filtered->where(function ($q) use ($matchingIds, $search) {
                $q->whereIn('client_id', $matchingIds)->orWhere('mobile', 'like', "%{$search}%");
            });
        }

        $agg = (clone $filtered)
            ->selectRaw('
                COUNT(*) as total_logs,
                SUM(CASE WHEN status IN ("sent", "delivered") THEN 1 ELSE 0 END) as total_sent,
                SUM(CASE WHEN status = "failed" THEN 1 ELSE 0 END) as total_failed,
                SUM(CASE WHEN status = "held" THEN 1 ELSE 0 END) as total_held,
                SUM(CASE WHEN status IN ("sent", "delivered") AND is_sandbox = 1 THEN 1 ELSE 0 END) as total_sandbox,
                SUM(CASE WHEN status IN ("sent", "delivered") AND is_sandbox = 0 THEN 1 ELSE 0 END) as live_sent,
                COALESCE(SUM(CASE WHEN status IN ("sent", "delivered") THEN segments ELSE 0 END), 0) as total_segments,
                COALESCE(SUM(CASE WHEN status IN ("sent", "delivered") THEN cost_toman ELSE 0 END), 0) as total_cost_toman
            ')
            ->first();

        $perClientRows = (clone $filtered)
            ->selectRaw('
                client_id,
                SUM(CASE WHEN status IN ("sent", "delivered") THEN 1 ELSE 0 END) as sent_count,
                SUM(CASE WHEN status = "failed" THEN 1 ELSE 0 END) as failed_count,
                SUM(CASE WHEN status IN ("sent", "delivered") AND is_sandbox = 1 THEN 1 ELSE 0 END) as sandbox_count,
                COALESCE(SUM(CASE WHEN status IN ("sent", "delivered") THEN segments ELSE 0 END), 0) as segments,
                COALESCE(SUM(CASE WHEN status IN ("sent", "delivered") THEN cost_toman ELSE 0 END), 0) as cost_toman,
                MAX(COALESCE(sent_at, created_at)) as last_sent_at
            ')
            ->groupBy('client_id')
            ->orderByDesc(DB::raw('SUM(CASE WHEN status IN ("sent", "delivered") THEN 1 ELSE 0 END)'))
            ->limit(100)
            ->get();

        $clientIds = $perClientRows->pluck('client_id')->filter()->unique()->values();
        $clientsMap = Client::withTrashed()
            ->whereIn('id', $clientIds)
            ->get(['id', 'code', 'first_name', 'last_name', 'avatar_path', 'mobile'])
            ->keyBy('id');

        $byClient = $perClientRows->map(function ($row) use ($clientsMap) {
            /** @var Client|null $c */
            $c = $row->client_id ? $clientsMap->get($row->client_id) : null;

            return [
                'client_id' => $row->client_id ? (int) $row->client_id : null,
                'code' => $c?->code ?? '—',
                'full_name' => $c ? $c->full_name : 'تست / بدون مراجع',
                'avatar_url' => $c?->avatar_url,
                'mobile' => $c?->mobile ?? '—',
                'sent_count' => (int) $row->sent_count,
                'failed_count' => (int) $row->failed_count,
                'sandbox_count' => (int) $row->sandbox_count,
                'segments' => (int) $row->segments,
                'cost_toman' => (int) $row->cost_toman,
                'last_sent_at' => $row->last_sent_at,
            ];
        })->values();

        $byTemplate = (clone $filtered)
            ->selectRaw('
                template_name,
                COUNT(*) as count,
                SUM(CASE WHEN status IN ("sent", "delivered") THEN 1 ELSE 0 END) as sent_count,
                COALESCE(SUM(CASE WHEN status IN ("sent", "delivered") THEN segments ELSE 0 END), 0) as segments,
                COALESCE(SUM(CASE WHEN status IN ("sent", "delivered") THEN cost_toman ELSE 0 END), 0) as cost_toman
            ')
            ->groupBy('template_name')
            ->orderByDesc(DB::raw('COUNT(*)'))
            ->get()
            ->map(fn ($r) => [
                'template_name' => (string) $r->template_name,
                'count' => (int) $r->count,
                'sent_count' => (int) $r->sent_count,
                'segments' => (int) $r->segments,
                'cost_toman' => (int) $r->cost_toman,
            ]);

        $recent = (clone $filtered)
            ->with('client:id,code,first_name,last_name,avatar_path,mobile')
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (SmsLog $l) => [
                'id' => $l->id,
                'client_id' => $l->client_id,
                'client_name' => $l->client ? $l->client->full_name : '—',
                'mobile' => $l->mobile,
                'provider' => $l->provider,
                'template_name' => $l->template_name,
                'params' => $l->params ?? [],
                'segments' => (int) $l->segments,
                'cost_toman' => (int) $l->cost_toman,
                'status' => $l->status,
                'is_sandbox' => (bool) $l->is_sandbox,
                'http_status' => $l->http_status,
                'error' => $l->error,
                'sent_at' => $l->sent_at?->toIso8601String(),
                'created_at' => $l->created_at?->toIso8601String(),
            ]);

        return [
            'totals' => [
                'total_logs' => (int) ($agg->total_logs ?? 0),
                'total_sent' => (int) ($agg->total_sent ?? 0),
                'total_failed' => (int) ($agg->total_failed ?? 0),
                'total_held' => (int) ($agg->total_held ?? 0),
                'total_sandbox' => (int) ($agg->total_sandbox ?? 0),
                'live_sent' => (int) ($agg->live_sent ?? 0),
                'total_segments' => (int) ($agg->total_segments ?? 0),
                'total_cost_toman' => (int) ($agg->total_cost_toman ?? 0),
                'month_sent' => $monthSent,
                'month_cost_toman' => $monthCost,
                'today_sent' => $todaySent,
            ],
            'by_client' => $byClient,
            'by_template' => $byTemplate,
            'recent_logs' => $recent,
        ];
    }

    private function applyStaffClientScope(Builder $query, Staff $staff): void
    {
        if ($staff->hasScopedOnly('clients.view')) {
            $ownedIds = Client::where('assigned_staff_id', $staff->id)->pluck('id');
            $query->whereIn('client_id', $ownedIds);
        }
    }

    private function applyPeriodFilter(Builder $query, string $period, string $tz): void
    {
        $from = match ($period) {
            'today' => now($tz)->startOfDay()->utc(),
            '7d' => now($tz)->subDays(6)->startOfDay()->utc(),
            '30d' => now($tz)->subDays(29)->startOfDay()->utc(),
            'month' => now($tz)->startOfMonth()->utc(),
            default => null,
        };

        if ($from) {
            $query->where('created_at', '>=', $from);
        }
    }
}
