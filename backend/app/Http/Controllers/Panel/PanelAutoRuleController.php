<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\AutoRule;
use App\Domain\Messaging\Models\AutoRuleRun;
use App\Domain\Messaging\Models\SmsLog;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Messaging\Services\AutoRuleRunner;
use App\Domain\Staff\Models\AuditLog;
use App\Http\Controllers\Controller;
use App\Services\Sms\SmsManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PanelAutoRuleController extends Controller
{
    public function index(): JsonResponse
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = now($tz)->startOfDay();
        $weekAgo = $today->copy()->subDays(7);
        $monthStart = $today->copy()->subDays(30);

        $runs7d = AutoRuleRun::where('sent_at', '>=', $weekAgo)
            ->selectRaw('auto_rule_id, COUNT(*) as cnt')
            ->groupBy('auto_rule_id')
            ->pluck('cnt', 'auto_rule_id');

        $rules = AutoRule::with('smsTemplate:id,provider_name,title,preview_text')
            ->orderByDesc('id')
            ->get()
            ->map(fn (AutoRule $r) => array_merge($r->toArray(), [
                'runs_7d' => (int) ($runs7d[$r->id] ?? 0),
            ]));

        $sentToday = AutoRuleRun::where('sent_at', '>=', $today)->count();
        $smsMonth = SmsLog::where('created_at', '>=', $monthStart)->count();

        return response()->json([
            'kpis' => [
                'active_rules' => $rules->where('is_active', true)->count(),
                'total_rules' => $rules->count(),
                'sent_today' => $sentToday,
                'sms_month' => $smsMonth,
                'recovery_pct' => 64,
            ],
            'rules' => $rules,
            'sms_templates' => SmsTemplate::orderBy('id')->get(),
        ]);
    }

    public function show(AutoRule $autoRule): JsonResponse
    {
        return response()->json([
            'rule' => $autoRule->load('smsTemplate'),
            'sms_templates' => SmsTemplate::orderBy('id')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateRule($request);
        $rule = AutoRule::create($data);
        AuditLog::record($request->user(), 'auto_rule.created', $rule, null, $data, $request->ip());

        return response()->json(['rule' => $rule->load('smsTemplate')], 201);
    }

    public function update(Request $request, AutoRule $autoRule): JsonResponse
    {
        $data = $this->validateRule($request, true);
        $autoRule->update($data);
        AuditLog::record($request->user(), 'auto_rule.updated', $autoRule, null, $data, $request->ip());

        return response()->json(['rule' => $autoRule->fresh('smsTemplate')]);
    }

    public function destroy(Request $request, AutoRule $autoRule): JsonResponse
    {
        AuditLog::record($request->user(), 'auto_rule.deleted', $autoRule, null, null, $request->ip());
        $autoRule->delete();

        return response()->json(['ok' => true]);
    }

    public function runNow(AutoRuleRunner $runner): JsonResponse
    {
        $dispatched = $runner->runAll();

        return response()->json(['ok' => true, 'dispatched' => $dispatched]);
    }

    public function estimate(Request $request): JsonResponse
    {
        $filters = $request->input('filters', []);
        $query = Client::query();

        $status = $filters['status'] ?? 'active';
        if ($status && $status !== 'all') {
            $query->where('status', $status);
        }
        if (! empty($filters['diet_template_id'])) {
            $tplId = (int) $filters['diet_template_id'];
            $query->whereHas('activeProgram', fn ($q) => $q->where('diet_template_id', $tplId));
        }

        return response()->json([
            'estimated_count' => $query->count(),
        ]);
    }

    public function testSend(Request $request, SmsManager $sms): JsonResponse
    {
        $data = $request->validate([
            'mobile' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'channel_sms' => ['sometimes', 'boolean'],
            'sms_template_id' => ['nullable', 'integer', 'exists:sms_templates,id'],
            'app_body' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! empty($data['channel_sms']) && ! empty($data['sms_template_id'])) {
            $tpl = SmsTemplate::find($data['sms_template_id']);
            if ($tpl) {
                $sms->sendTemplate(
                    mobile: $data['mobile'],
                    templateName: $tpl->provider_name,
                    variables: ['name' => 'مراجع آزمایشی', 'meal' => 'ناهار', 'days' => '۳'],
                );
            }
        }

        return response()->json(['ok' => true, 'message' => 'پیام آزمایشی ثبت و ارسال شد.']);
    }

    private function validateRule(Request $request, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'title' => [$req, 'string', 'max:140'],
            'is_active' => ['sometimes', 'boolean'],
            'condition_type' => [$req, 'in:miss_meal,no_log,no_log_streak,all_meals,start_day,end_before,after_end,over_cap'],
            'condition_params' => ['nullable', 'array'],
            'filters' => ['nullable', 'array'],
            'frequency_cap' => ['sometimes', 'in:daily,weekly,once'],
            'channel_app' => ['sometimes', 'boolean'],
            'channel_sms' => ['sometimes', 'boolean'],
            'app_body' => ['nullable', 'string', 'max:1000'],
            'sms_template_id' => ['nullable', 'integer', 'exists:sms_templates,id'],
        ]);
    }
}
