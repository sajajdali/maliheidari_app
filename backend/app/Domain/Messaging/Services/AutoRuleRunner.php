<?php

namespace App\Domain\Messaging\Services;

use App\Domain\Clients\Models\Client;
use App\Domain\Logging\Models\DailySummary;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Messaging\Models\AutoRule;
use App\Domain\Messaging\Models\AutoRuleRun;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Programs\Models\Program;
use App\Services\Sms\SmsManager;
use Carbon\Carbon;
use Illuminate\Database\QueryException;

class AutoRuleRunner
{
    public function __construct(
        private readonly SmsManager $sms,
    ) {}

    public function runAll(?Carbon $nowLocal = null): int
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $nowLocal ??= now($tz);
        $dispatched = 0;

        $rules = AutoRule::with('smsTemplate')
            ->where('is_active', true)
            ->where('condition_type', '!=', 'over_cap')
            ->get();

        foreach ($rules as $rule) {
            $count = $this->runRule($rule, $nowLocal);
            $dispatched += $count;
            $rule->update(['last_run_at' => now()]);
        }

        return $dispatched;
    }

    public function runRule(AutoRule $rule, ?Carbon $nowLocal = null): int
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $nowLocal ??= now($tz);
        $today = $nowLocal->toDateString();
        $params = $rule->condition_params ?? [];
        $sendTime = (string) ($params['send_time'] ?? '');

        if ($sendTime !== '' && $nowLocal->format('H:i') < $sendTime) {
            return 0;
        }

        $dispatched = 0;

        if ($rule->condition_type === 'after_end') {
            $n = max(1, (int) ($params['n'] ?? 2));
            $targetEnd = $nowLocal->copy()->subDays($n)->toDateString();
            $clients = Client::query()
                ->where('status', 'expired')
                ->with(['latestProgram'])
                ->get();

            foreach ($clients as $client) {
                $prog = $client->latestProgram;
                if (! $prog || $prog->ends_on->toDateString() !== $targetEnd) {
                    continue;
                }
                if (! $this->passesFilters($rule, $prog)) {
                    continue;
                }
                $runKey = $this->buildRunKey($rule, "after_end:{$prog->id}");
                if ($this->dispatchToClient($rule, $client, $runKey, [
                    'name' => $client->first_name,
                    'fullname' => $client->full_name,
                    'days' => (string) $n,
                    'enddate' => $prog->ends_on->toDateString(),
                    'percent' => (string) ($params['percent'] ?? 10),
                ])) {
                    $dispatched++;
                }
            }

            return $dispatched;
        }

        $programs = Program::with(['client', 'meals'])
            ->where('status', 'active')
            ->get();

        foreach ($programs as $program) {
            $client = $program->client;
            if (! $client || $client->status !== 'active') {
                continue;
            }
            if (! $this->passesFilters($rule, $program)) {
                continue;
            }

            switch ($rule->condition_type) {
                case 'miss_meal':
                    $delayMin = (int) ($params['delay_min'] ?? 0);
                    $mealTypeFilter = $params['meal_type_id'] ?? null;

                    $loggedIds = FoodLog::query()
                        ->where('client_id', $client->id)
                        ->where('program_id', $program->id)
                        ->whereDate('day', $today)
                        ->where('status', 'confirmed')
                        ->pluck('program_meal_id')
                        ->all();

                    foreach ($program->meals as $meal) {
                        if ($mealTypeFilter && (int) $meal->meal_type_id !== (int) $mealTypeFilter) {
                            continue;
                        }
                        if (! $meal->window_end || in_array($meal->id, $loggedIds, true)) {
                            continue;
                        }
                        $deadline = $nowLocal->copy()->setTimeFromTimeString($meal->window_end)->addMinutes($delayMin);
                        if ($nowLocal->greaterThanOrEqualTo($deadline)) {
                            $runKey = $this->buildRunKey($rule, "{$today}:meal:{$meal->id}");
                            if ($this->dispatchToClient($rule, $client, $runKey, [
                                'name' => $client->first_name,
                                'fullname' => $client->full_name,
                                'meal' => $meal->name,
                                'days' => (string) $program->daysLeft($today),
                                'enddate' => $program->ends_on->toDateString(),
                            ])) {
                                $dispatched++;
                            }
                        }
                    }
                    break;

                case 'no_log':
                    $hasLog = FoodLog::query()
                        ->where('client_id', $client->id)
                        ->whereDate('day', $today)
                        ->where('status', 'confirmed')
                        ->exists();
                    if (! $hasLog) {
                        $runKey = $this->buildRunKey($rule, $today);
                        if ($this->dispatchToClient($rule, $client, $runKey, [
                            'name' => $client->first_name,
                            'fullname' => $client->full_name,
                            'days' => (string) $program->daysLeft($today),
                            'enddate' => $program->ends_on->toDateString(),
                        ])) {
                            $dispatched++;
                        }
                    }
                    break;

                case 'no_log_streak':
                    $n = max(1, (int) ($params['n'] ?? 2));
                    $streak = true;
                    for ($d = 1; $d <= $n; $d++) {
                        $checkDay = $nowLocal->copy()->subDays($d)->toDateString();
                        if ($checkDay < $program->starts_on->toDateString()) {
                            $streak = false;
                            break;
                        }
                        $hasAny = FoodLog::query()
                            ->where('client_id', $client->id)
                            ->whereDate('day', $checkDay)
                            ->where('status', 'confirmed')
                            ->exists();
                        if ($hasAny) {
                            $streak = false;
                            break;
                        }
                    }
                    if ($streak) {
                        $runKey = $this->buildRunKey($rule, $today);
                        if ($this->dispatchToClient($rule, $client, $runKey, [
                            'name' => $client->first_name,
                            'fullname' => $client->full_name,
                            'days' => (string) $n,
                        ])) {
                            $dispatched++;
                        }
                    }
                    break;

                case 'all_meals':
                    $n = max(1, (int) ($params['n'] ?? 1));
                    $ok = true;
                    for ($d = 0; $d < $n; $d++) {
                        $checkDay = $nowLocal->copy()->subDays($d)->toDateString();
                        $sum = DailySummary::query()
                            ->where('client_id', $client->id)
                            ->whereDate('day', $checkDay)
                            ->first();
                        if (! $sum || $sum->meals_expected === 0 || $sum->meals_logged < $sum->meals_expected) {
                            $ok = false;
                            break;
                        }
                    }
                    if ($ok) {
                        $runKey = $this->buildRunKey($rule, $today);
                        if ($this->dispatchToClient($rule, $client, $runKey, [
                            'name' => $client->first_name,
                            'fullname' => $client->full_name,
                            'days' => (string) $n,
                        ])) {
                            $dispatched++;
                        }
                    }
                    break;

                case 'start_day':
                    $n = max(1, (int) ($params['n'] ?? 1));
                    $dayIndex = (int) $program->starts_on->copy()->startOfDay()->diffInDays($nowLocal->copy()->startOfDay(), false) + 1;
                    if ($dayIndex === $n) {
                        $runKey = $this->buildRunKey($rule, "prog:{$program->id}:day:{$n}");
                        if ($this->dispatchToClient($rule, $client, $runKey, [
                            'name' => $client->first_name,
                            'fullname' => $client->full_name,
                            'days' => (string) $program->daysLeft($today),
                            'enddate' => $program->ends_on->toDateString(),
                        ])) {
                            $dispatched++;
                        }
                    }
                    break;

                case 'end_before':
                    $n = max(1, (int) ($params['n'] ?? 3));
                    $daysLeft = (int) $nowLocal->copy()->startOfDay()->diffInDays($program->ends_on->copy()->startOfDay(), false);
                    if ($daysLeft === $n) {
                        $runKey = $this->buildRunKey($rule, "prog:{$program->id}:end_before:{$n}");
                        if ($this->dispatchToClient($rule, $client, $runKey, [
                            'name' => $client->first_name,
                            'fullname' => $client->full_name,
                            'days' => (string) $n,
                            'enddate' => $program->ends_on->toDateString(),
                        ])) {
                            $dispatched++;
                        }
                    }
                    break;
            }
        }

        return $dispatched;
    }

    public function triggerOverCap(Client $client, Program $program, string $day): int
    {
        $rules = AutoRule::with('smsTemplate')
            ->where('is_active', true)
            ->where('condition_type', 'over_cap')
            ->get();

        $dispatched = 0;
        foreach ($rules as $rule) {
            if (! $this->passesFilters($rule, $program)) {
                continue;
            }
            $runKey = $this->buildRunKey($rule, $day);
            if ($this->dispatchToClient($rule, $client, $runKey, [
                'name' => $client->first_name,
                'fullname' => $client->full_name,
                'days' => (string) $program->daysLeft($day),
                'enddate' => $program->ends_on->toDateString(),
            ])) {
                $dispatched++;
            }
            $rule->update(['last_run_at' => now()]);
        }

        return $dispatched;
    }

    private function passesFilters(AutoRule $rule, Program $program): bool
    {
        $filters = $rule->filters ?? [];
        if (! empty($filters['diet_template_id']) && (int) $program->diet_template_id !== (int) $filters['diet_template_id']) {
            return false;
        }
        if (! empty($filters['package_id']) && (int) $program->package_id !== (int) $filters['package_id']) {
            return false;
        }

        return true;
    }

    private function buildRunKey(AutoRule $rule, string $contextKey): string
    {
        return match ($rule->frequency_cap) {
            'once' => 'once',
            'weekly' => now()->format('o-W'),
            default => $contextKey,
        };
    }

    /**
     * @param  array<string,string>  $vars
     */
    private function dispatchToClient(AutoRule $rule, Client $client, string $runKey, array $vars): bool
    {
        $vars['fullname'] ??= (string) ($client->full_name ?: $client->first_name);

        try {
            AutoRuleRun::create([
                'auto_rule_id' => $rule->id,
                'client_id' => $client->id,
                'run_key' => $runKey,
                'sent_at' => now(),
            ]);
        } catch (QueryException) {
            // Unique constraint prevents duplicate sends
            return false;
        }

        if ($rule->channel_app && $rule->app_body) {
            $body = strtr($rule->app_body, [
                '{نام}' => $vars['name'] ?? $client->first_name,
                '{وعده}' => $vars['meal'] ?? '',
                '{روز_مانده}' => $vars['days'] ?? '',
                '{تاریخ_پایان}' => $vars['enddate'] ?? '',
            ]);

            $kind = match ($rule->condition_type) {
                'all_meals', 'start_day' => 'encourage',
                'end_before', 'after_end' => 'renew',
                default => 'reminder',
            };

            InboxMessage::create([
                'client_id' => $client->id,
                'kind' => $kind,
                'title' => $rule->title,
                'body' => $body,
                'action_url' => in_array($rule->condition_type, ['end_before', 'after_end'], true) ? '/renew' : '/home',
                'show_as_popup' => true,
                'auto_rule_id' => $rule->id,
            ]);
        }

        if ($rule->channel_sms && $rule->smsTemplate) {
            $this->sms->sendTemplate(
                mobile: $client->mobile,
                templateName: $rule->smsTemplate->provider_name,
                variables: $vars,
                clientId: $client->id,
            );
        }

        return true;
    }
}
