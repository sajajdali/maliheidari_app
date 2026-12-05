<?php

namespace App\Domain\Programs\Services;

use App\Domain\Clients\Models\Client;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Programs\Models\DietTemplate;
use App\Domain\Programs\Models\Package;
use App\Domain\Programs\Models\Program;
use App\Domain\Programs\Models\ProgramMeal;
use App\Domain\Staff\Models\AuditLog;
use App\Domain\Staff\Models\Staff;
use App\Services\Sms\SmsManager;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ProgramActivator
{
    public function __construct(
        private readonly SmsManager $sms,
    ) {}

    /**
     * Activate or schedule a program for a client, snapshotting diet_template_meals into program_meals.
     *
     * @param  array<string,mixed>  $data
     */
    public function activate(Client $client, array $data, ?Staff $staff = null, bool $sendSms = true): Program
    {
        $template = DietTemplate::with('meals.mealType')->findOrFail($data['diet_template_id']);
        $package = ! empty($data['package_id']) ? Package::findOrFail($data['package_id']) : null;

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = now($tz)->startOfDay();
        $startsOn = ! empty($data['starts_on'])
            ? Carbon::parse($data['starts_on'], $tz)->startOfDay()
            : $today;

        $durationDays = (int) ($data['duration_days'] ?? $package?->duration_days ?? 30);
        $endsOn = $startsOn->copy()->addDays(max(1, $durationDays) - 1);

        // Validate custom meals or template meals sum to 100%
        $mealsInput = $data['meals'] ?? null;
        if (is_array($mealsInput) && count($mealsInput) > 0) {
            $sum = array_sum(array_map(fn ($m) => (int) ($m['kcal_share_pct'] ?? 0), $mealsInput));
            if ($sum !== 100) {
                throw new InvalidArgumentException('مجموع درصد کالری وعده‌ها باید دقیقاً ۱۰۰٪ باشد.');
            }
        }

        $isScheduled = $startsOn->greaterThan($today);

        $program = DB::transaction(function () use ($client, $template, $package, $data, $staff, $startsOn, $endsOn, $durationDays, $mealsInput, $isScheduled) {
            if (! $isScheduled) {
                // Close any currently active programs cleanly
                Program::query()
                    ->where('client_id', $client->id)
                    ->where('status', 'active')
                    ->update(['status' => 'ended']);
            }

            $dailyKcal = (int) $data['daily_kcal'];

            $program = Program::create([
                'client_id' => $client->id,
                'diet_template_id' => $template->id,
                'package_id' => $package?->id,
                'inbody_scan_id' => $data['inbody_scan_id'] ?? $client->latestConfirmedInBody?->id,
                'order_id' => $data['order_id'] ?? null,
                'created_by_staff_id' => $staff?->id,
                'goal' => $data['goal'] ?? 'lose',
                'pace' => $data['pace'] ?? 'medium',
                'activity_level' => $data['activity_level'] ?? 'light',
                'is_athlete' => (bool) ($data['is_athlete'] ?? false),
                'daily_kcal' => $dailyKcal,
                'carbs_g' => (int) $data['carbs_g'],
                'protein_g' => (int) $data['protein_g'],
                'fat_g' => (int) $data['fat_g'],
                'fiber_g' => (int) $data['fiber_g'],
                'starts_on' => $startsOn->toDateString(),
                'ends_on' => $endsOn->toDateString(),
                'status' => $isScheduled ? 'scheduled' : 'active',
                'bmr_override_confirmed' => (bool) ($data['bmr_override_confirmed'] ?? false),
                'notes' => $data['notes'] ?? null,
            ]);

            // Copy meals into per-client program_meals (never read template at runtime)
            if (is_array($mealsInput) && count($mealsInput) > 0) {
                foreach (array_values($mealsInput) as $idx => $m) {
                    $pct = (int) $m['kcal_share_pct'];
                    ProgramMeal::create([
                        'program_id' => $program->id,
                        'meal_type_id' => $m['meal_type_id'] ?? null,
                        'name' => $m['name'],
                        'position' => $idx + 1,
                        'kcal_share_pct' => $pct,
                        'kcal_target' => (int) round($dailyKcal * $pct / 100),
                        'window_start' => $m['window_start'] ?: null,
                        'window_end' => $m['window_end'] ?: null,
                    ]);
                }
            } else {
                foreach ($template->meals as $idx => $tm) {
                    $pct = (int) $tm->kcal_share_pct;
                    ProgramMeal::create([
                        'program_id' => $program->id,
                        'meal_type_id' => $tm->meal_type_id,
                        'name' => $tm->mealType?->name ?? 'وعده',
                        'position' => $idx + 1,
                        'kcal_share_pct' => $pct,
                        'kcal_target' => (int) round($dailyKcal * $pct / 100),
                        'window_start' => $tm->mealType?->window_start,
                        'window_end' => $tm->mealType?->window_end,
                    ]);
                }
            }

            if (! $isScheduled && $client->status !== 'blocked') {
                $client->update(['status' => 'active']);
            }

            InboxMessage::create([
                'client_id' => $client->id,
                'kind' => 'encourage',
                'title' => 'برنامهٔ شما فعال شد',
                'body' => "{$client->first_name} جان، برنامهٔ {$durationDays} روزهٔ شما با سقف {$dailyKcal} کالری فعال شد. با ثبت دقیق وعده‌ها کنار شما هستیم.",
                'action_url' => '/home',
                'show_as_popup' => true,
                'sent_by_staff_id' => $staff?->id,
            ]);

            AuditLog::record($staff, 'program.activated', $program, null, [
                'client_id' => $client->id,
                'daily_kcal' => $dailyKcal,
                'starts_on' => $program->starts_on->toDateString(),
                'ends_on' => $program->ends_on->toDateString(),
                'status' => $program->status,
            ]);

            return $program->load('meals', 'package', 'dietTemplate');
        });

        if ($sendSms) {
            $this->sms->sendTemplate(
                mobile: $client->mobile,
                templateName: 'program-activated',
                variables: [
                    'name' => $client->first_name,
                    'fullname' => $client->full_name,
                    'days' => (string) $durationDays,
                ],
                clientId: $client->id,
                bypassRestrictions: true,
            );
        }

        return $program;
    }

    /**
     * Renew an existing client's program seamlessly from either today (if expired) or current ends_on + 1 day.
     */
    public function renewFromPackage(Client $client, Package $package, ?int $orderId = null, ?Staff $staff = null): Program
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = now($tz)->startOfDay();
        $lastProgram = $client->activeProgram ?? $client->latestProgram;

        $startsOn = ($lastProgram && $lastProgram->status === 'active' && $lastProgram->ends_on->greaterThanOrEqualTo($today))
            ? $lastProgram->ends_on->copy()->addDay()
            : $today;

        $templateId = $lastProgram?->diet_template_id
            ?? DietTemplate::query()->where('is_active', true)->value('id');

        $dailyKcal = $lastProgram?->daily_kcal ?? 1500;
        $carbsG = $lastProgram?->carbs_g ?? 160;
        $proteinG = $lastProgram?->protein_g ?? 95;
        $fatG = $lastProgram?->fat_g ?? 45;
        $fiberG = $lastProgram?->fiber_g ?? 21;

        return $this->activate($client, [
            'diet_template_id' => $templateId,
            'package_id' => $package->id,
            'order_id' => $orderId,
            'duration_days' => $package->duration_days,
            'starts_on' => $startsOn->toDateString(),
            'goal' => $lastProgram?->goal ?? 'lose',
            'pace' => $lastProgram?->pace ?? 'medium',
            'activity_level' => $lastProgram?->activity_level ?? 'light',
            'is_athlete' => $lastProgram?->is_athlete ?? false,
            'daily_kcal' => $dailyKcal,
            'carbs_g' => $carbsG,
            'protein_g' => $proteinG,
            'fat_g' => $fatG,
            'fiber_g' => $fiberG,
        ], $staff, true);
    }
}
