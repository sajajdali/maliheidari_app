<?php

namespace App\Domain\Logging\Services;

use App\Domain\Billing\Models\Setting;
use App\Domain\Clients\Models\Client;
use App\Domain\Logging\Enums\DayStatus;
use App\Domain\Logging\Models\DailySummary;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Messaging\Services\AutoRuleRunner;
use App\Domain\Programs\Models\Program;
use App\Domain\Programs\Models\ProgramMeal;
use Carbon\Carbon;

class DailySummaryService
{
    public function recalculate(Client $client, Program $program, string $day, bool $triggerOverCap = true): DailySummary
    {
        $program->loadMissing('meals');

        $logs = FoodLog::query()
            ->where('client_id', $client->id)
            ->where('program_id', $program->id)
            ->whereDate('day', $day)
            ->where('status', 'confirmed')
            ->get();

        $kcalConsumed = (int) $logs->sum('total_kcal');
        $carbsG = round((float) $logs->sum('carbs_g'), 2);
        $proteinG = round((float) $logs->sum('protein_g'), 2);
        $fatG = round((float) $logs->sum('fat_g'), 2);
        $fiberG = round((float) $logs->sum('fiber_g'), 2);

        $loggedMealIds = $logs->pluck('program_meal_id')->unique()->all();
        $mealsExpected = $program->meals->count();
        $mealsLogged = count($loggedMealIds);

        $mealsMissed = $this->countMissedMeals($program, $day, $loggedMealIds);
        $yellowThreshold = (int) Setting::getValue('app.yellow_threshold_pct', 85);

        $status = $this->computeDayStatus(
            kcalConsumed: $kcalConsumed,
            kcalTarget: (int) $program->daily_kcal,
            mealsLogged: $mealsLogged,
            mealsExpected: $mealsExpected,
            yellowThresholdPct: $yellowThreshold,
        );

        $attributes = [
            'program_id' => $program->id,
            'kcal_target' => $program->daily_kcal,
            'kcal_consumed' => $kcalConsumed,
            'carbs_g' => $carbsG,
            'protein_g' => $proteinG,
            'fat_g' => $fatG,
            'fiber_g' => $fiberG,
            'meals_expected' => $mealsExpected,
            'meals_logged' => $mealsLogged,
            'meals_missed' => $mealsMissed,
            'status' => $status->value,
        ];

        $summary = DailySummary::query()
            ->where('client_id', $client->id)
            ->whereDate('day', $day)
            ->first();

        if ($summary) {
            $summary->update($attributes);
        } else {
            $summary = DailySummary::create(array_merge([
                'client_id' => $client->id,
                'day' => $day,
            ], $attributes));
        }

        if ($triggerOverCap && $status === DayStatus::Over) {
            app(AutoRuleRunner::class)->triggerOverCap($client, $program, $day);
        }

        return $summary;
    }

    public function computeDayStatus(
        int $kcalConsumed,
        int $kcalTarget,
        int $mealsLogged,
        int $mealsExpected,
        int $yellowThresholdPct = 85,
    ): DayStatus {
        if ($mealsLogged === 0 && $kcalConsumed === 0) {
            return DayStatus::None;
        }

        if ($kcalConsumed > $kcalTarget) {
            return DayStatus::Over;
        }

        $pct = $kcalTarget > 0 ? ($kcalConsumed / $kcalTarget) * 100 : 0;
        if ($pct >= $yellowThresholdPct) {
            return DayStatus::Near;
        }

        if ($mealsExpected > 0 && $mealsLogged < $mealsExpected) {
            return DayStatus::Partial;
        }

        return DayStatus::Ok;
    }

    /**
     * Evaluate meal state for a given day (logged | missed | due | upcoming).
     * Never reads diet_templates — always evaluates program_meals.
     */
    public function mealState(ProgramMeal $meal, string $day, bool $hasConfirmedLog, ?Carbon $nowLocal = null): string
    {
        if ($hasConfirmedLog) {
            return 'logged';
        }

        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $nowLocal ??= now($tz);
        $todayStr = $nowLocal->toDateString();

        // Free-window meal (null window) is never marked missed
        if (! $meal->window_start || ! $meal->window_end) {
            return 'upcoming';
        }

        if ($day < $todayStr) {
            return 'missed';
        }

        if ($day > $todayStr) {
            return 'upcoming';
        }

        $nowTime = $nowLocal->format('H:i:s');
        $start = strlen($meal->window_start) === 5 ? $meal->window_start.':00' : $meal->window_start;
        $end = strlen($meal->window_end) === 5 ? $meal->window_end.':00' : $meal->window_end;

        if ($nowTime > $end) {
            return 'missed';
        }
        if ($nowTime >= $start && $nowTime <= $end) {
            return 'due';
        }

        return 'upcoming';
    }

    /**
     * @param  array<int,int>  $loggedMealIds
     */
    private function countMissedMeals(Program $program, string $day, array $loggedMealIds): int
    {
        $missed = 0;
        $nowLocal = now(config('services.clinic.timezone', 'Asia/Tehran'));
        foreach ($program->meals as $meal) {
            $state = $this->mealState($meal, $day, in_array($meal->id, $loggedMealIds, true), $nowLocal);
            if ($state === 'missed') {
                $missed++;
            }
        }

        return $missed;
    }
}
