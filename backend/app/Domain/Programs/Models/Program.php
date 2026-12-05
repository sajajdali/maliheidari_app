<?php

namespace App\Domain\Programs\Models;

use App\Domain\Clients\Models\Client;
use App\Domain\InBody\Models\InBodyScan;
use App\Domain\Logging\Models\DailySummary;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Staff\Models\Staff;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Program extends Model
{
    protected $fillable = [
        'client_id', 'diet_template_id', 'package_id', 'inbody_scan_id',
        'order_id', 'created_by_staff_id',
        'goal', 'pace', 'activity_level', 'is_athlete',
        'daily_kcal', 'carbs_g', 'protein_g', 'fat_g', 'fiber_g',
        'starts_on', 'ends_on', 'status', 'bmr_override_confirmed', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_athlete' => 'boolean',
            'bmr_override_confirmed' => 'boolean',
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function dietTemplate(): BelongsTo
    {
        return $this->belongsTo(DietTemplate::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function inbodyScan(): BelongsTo
    {
        return $this->belongsTo(InBodyScan::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'created_by_staff_id');
    }

    public function meals(): HasMany
    {
        return $this->hasMany(ProgramMeal::class)->orderBy('position');
    }

    public function foodLogs(): HasMany
    {
        return $this->hasMany(FoodLog::class);
    }

    public function dailySummaries(): HasMany
    {
        return $this->hasMany(DailySummary::class);
    }

    public function daysLeft(?string $today = null): int
    {
        $ref = $today ? now(config('services.clinic.timezone', 'Asia/Tehran'))->parse($today)->startOfDay()
            : now(config('services.clinic.timezone', 'Asia/Tehran'))->startOfDay();

        return (int) max(0, $ref->diffInDays($this->ends_on->copy()->startOfDay(), false) + 1);
    }

    /**
     * Calendar-day inclusive window for the package in Asia/Tehran date strings.
     */
    public function coversDay(string $day): bool
    {
        $d = \Carbon\Carbon::parse($day)->toDateString();

        return $d >= $this->starts_on->toDateString() && $d <= $this->ends_on->toDateString();
    }

    /**
     * Food logging is allowed only for today-or-past calendar days inside [starts_on .. ends_on].
     *
     * @return array{can_log: bool, reason: string|null, message: string|null}
     */
    public function foodLogGate(string $day, ?string $today = null): array
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today ??= now($tz)->toDateString();
        $d = \Carbon\Carbon::parse($day, $tz)->toDateString();
        $start = $this->starts_on->toDateString();
        $end = $this->ends_on->toDateString();

        if ($d < $start) {
            return [
                'can_log' => false,
                'reason' => 'before_start',
                'message' => 'برنامه‌ات هنوز شروع نشده یا این روز خارج از روزهای بسته است. ثبت غذا فقط از روز شروع برنامه ممکن است.',
            ];
        }

        if ($d > $end) {
            return [
                'can_log' => false,
                'reason' => 'after_end',
                'message' => 'این روز خارج از بازهٔ برنامه است. ثبت غذا فقط تا پایان دوره مجاز است.',
            ];
        }

        if ($d > $today) {
            return [
                'can_log' => false,
                'reason' => 'future',
                'message' => 'ثبت غذا برای روزهای آینده ممکن نیست. برای ثبت، امروز را انتخاب کن.',
            ];
        }

        return ['can_log' => true, 'reason' => null, 'message' => null];
    }

    /**
     * Abort with a clear Persian 422 when the day is not loggable.
     */
    public function assertFoodLogDayAllowed(string $day, ?string $today = null): void
    {
        $gate = $this->foodLogGate($day, $today);
        if (! $gate['can_log']) {
            abort(response()->json([
                'message' => $gate['message'],
                'code' => 'food_log_day_blocked',
                'reason' => $gate['reason'],
            ], 422));
        }
    }
}
