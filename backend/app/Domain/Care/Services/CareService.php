<?php

namespace App\Domain\Care\Services;

use App\Domain\Care\Models\BodyMeasurement;
use App\Domain\Care\Models\ClinicSession;
use App\Domain\Care\Models\DailyHabit;
use App\Domain\Care\Models\FollowUpRun;
use App\Domain\Care\Models\SessionRequest;
use App\Domain\Clients\Models\Client;
use App\Domain\InBody\Models\InBodyScan;
use App\Domain\Logging\Models\DailySummary;
use App\Domain\Logging\Models\FoodLogItem;
use App\Domain\Programs\Models\Program;
use App\Services\Media\SignedMediaUrl;
use Carbon\Carbon;

/**
 * Read-side of client follow-up: what the home page, progress page and panel show.
 */
class CareService
{
    private const VEG_CATEGORY = 'سبزیجات و سالاد';

    private const SWEET_CATEGORY = 'میان‌وعده و شیرینی';

    private const VEG_WORDS = ['سالاد', 'سبزی', 'کاهو', 'خیار', 'گوجه', 'کلم', 'هویج', 'بروکلی', 'اسفناج', 'کدو', 'بادمجان', 'فلفل', 'کرفس', 'کاسنی', 'لوبیا سبز', 'قارچ', 'شوید', 'جعفری'];

    private const SWEET_WORDS = ['شکر', 'قند', 'شیرینی', 'کیک', 'نوشابه', 'بستنی', 'شکلات', 'آبنبات', 'کلوچه', 'بیسکویت', 'گز', 'سوهان', 'باقلوا', 'عسل', 'مربا', 'دونات', 'پیراشکی', 'آبمیوه صنعتی'];

    public function tz(): string
    {
        return (string) config('services.clinic.timezone', 'Asia/Tehran');
    }

    public function today(): string
    {
        return now($this->tz())->toDateString();
    }

    public function waterTarget(Client $client): int
    {
        return max(1, (int) ($client->water_target ?: CareSettings::get('water.target', 8)));
    }

    public function habit(Client $client, string $day, bool $create = false): ?DailyHabit
    {
        $row = DailyHabit::where('client_id', $client->id)->whereDate('day', $day)->first();
        if (! $row && $create) {
            $row = DailyHabit::create([
                'client_id' => $client->id,
                'day' => $day,
                'water_target' => $this->waterTarget($client),
            ]);
        }

        return $row;
    }

    public function addWater(Client $client, string $day, int $delta): DailyHabit
    {
        $h = $this->habit($client, $day, true);
        $h->water_target = $this->waterTarget($client);
        $h->water_glasses = max(0, min(30, (int) $h->water_glasses + $delta));
        $h->save();

        return $h;
    }

    public function setWalk(Client $client, string $day, bool $walked): DailyHabit
    {
        $h = $this->habit($client, $day, true);
        $h->walked = $walked;
        $h->walk_answered_at = now();
        $h->save();

        return $h;
    }

    public function nextSession(Client $client): ?ClinicSession
    {
        return ClinicSession::where('client_id', $client->id)
            ->where('status', 'scheduled')
            ->where('scheduled_at', '>=', now()->subHours(2))
            ->orderBy('scheduled_at')
            ->first();
    }

    /** First vs latest value for weight, a waist-like measurement and body-fat %. */
    public function progress(Client $client): array
    {
        $weights = $client->weightEntries()->get(['weight_kg', 'recorded_on']);
        $scans = InBodyScan::where('client_id', $client->id)->where('status', 'confirmed')
            ->orderBy('scan_date')->orderBy('id')->get(['pbf', 'weight_kg', 'scan_date']);

        $firstW = $weights->first()?->weight_kg ?? $scans->first()?->weight_kg;
        $lastW = $weights->last()?->weight_kg ?? $scans->last()?->weight_kg;

        $waistArea = null;
        $waistFirst = $waistLast = null;
        foreach (['waist', 'abdomen', 'hips'] as $area) {
            $rows = BodyMeasurement::where('client_id', $client->id)->where('area', $area)->orderBy('measured_on')->get(['value_cm']);
            if ($rows->count() > 0) {
                $waistArea = $area;
                $waistFirst = $rows->first()->value_cm;
                $waistLast = $rows->last()->value_cm;
                break;
            }
        }
        $pbfRows = $scans->filter(fn ($s) => $s->pbf !== null)->values();
        $pbfFirst = $pbfRows->first()?->pbf;
        $pbfLast = $pbfRows->last()?->pbf;

        // a change needs two data points; one weigh-in / scan is not "0 change"
        $d = fn ($a, $b, int $n = 2) => ($a !== null && $b !== null && $n >= 2) ? round((float) $b - (float) $a, 1) : null;
        $wCount = $weights->count() ?: $scans->count();
        $waistCount = $waistArea ? BodyMeasurement::where('client_id', $client->id)->where('area', $waistArea)->count() : 0;

        return [
            'weight' => ['first' => $firstW !== null ? (float) $firstW : null, 'current' => $lastW !== null ? (float) $lastW : null, 'delta' => $d($firstW, $lastW, $wCount)],
            'waist' => [
                'area' => $waistArea,
                'label' => $waistArea ? (CareSettings::areaLabels()[$waistArea] ?? 'دور کمر') : 'دور کمر',
                'first' => $waistFirst, 'current' => $waistLast, 'delta' => $d($waistFirst, $waistLast, $waistCount),
            ],
            'pbf' => ['first' => $pbfFirst !== null ? (float) $pbfFirst : null, 'current' => $pbfLast !== null ? (float) $pbfLast : null, 'delta' => $d($pbfFirst, $pbfLast, $pbfRows->count())],
        ];
    }

    /** Vegetable grams and sweet-item count from the day's confirmed food logs. */
    public function foodQuality(Client $client, string $day): array
    {
        $items = FoodLogItem::query()
            ->join('food_logs', 'food_logs.id', '=', 'food_log_items.food_log_id')
            ->leftJoin('food_catalog', 'food_catalog.id', '=', 'food_log_items.food_catalog_id')
            ->where('food_logs.client_id', $client->id)
            ->whereDate('food_logs.day', $day)
            ->where('food_logs.status', 'confirmed')
            ->get(['food_log_items.name', 'food_log_items.grams', 'food_log_items.amount', 'food_catalog.category']);

        $veg = 0.0;
        $sweets = 0;
        foreach ($items as $it) {
            $name = (string) $it->name;
            $cat = (string) ($it->category ?? '');
            $grams = (float) ($it->grams ?: 0);
            if ($cat === self::VEG_CATEGORY || ($cat === '' && $this->hasWord($name, self::VEG_WORDS))) {
                $veg += $grams > 0 ? $grams : 100;
            }
            if ($cat === self::SWEET_CATEGORY || $this->hasWord($name, self::SWEET_WORDS)) {
                $sweets++;
            }
        }

        return ['veg_g' => (int) round($veg), 'sweets' => $sweets];
    }

    private function hasWord(string $text, array $words): bool
    {
        foreach ($words as $w) {
            if (mb_strpos($text, $w) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * One-sentence end-of-day verdict: encouraging when the day went well, otherwise the single most
     * important thing to fix tomorrow.
     *
     * @return array{text:string,tone:string}
     */
    public function dayReport(Client $client, Program $program, string $day): array
    {
        $name = $client->first_name ?: 'عزیز';
        $s = DailySummary::where('client_id', $client->id)->whereDate('day', $day)->first();
        $h = $this->habit($client, $day);
        $q = $this->foodQuality($client, $day);

        $kcalT = (int) ($s?->kcal_target ?: $program->daily_kcal);
        $kcal = (int) ($s?->kcal_consumed ?? 0);
        $protein = (float) ($s?->protein_g ?? 0);
        $proteinT = (float) ($program->protein_g ?: 0);
        $logged = (int) ($s?->meals_logged ?? 0);
        $expected = max(1, (int) ($s?->meals_expected ?: $program->meals()->count() ?: 4));
        $water = (int) ($h?->water_glasses ?? 0);
        $waterT = $this->waterTarget($client);
        $vegT = (int) CareSettings::get('veg_target_g', 300);

        $issues = [];
        if ($logged === 0) {
            return ['text' => "{$name} جان، امروز هیچ وعده‌ای ثبت نکردی؛ فردا حتماً غذاهاتو وارد کن تا بتونیم کمکت کنیم.", 'tone' => 'warn'];
        }
        if ($kcalT > 0 && $kcal > $kcalT * 1.1) {
            $issues[] = 'امروز از سقف کالری‌ات بیشتر خوردی';
        }
        if ($q['sweets'] >= 2) {
            $issues[] = 'امروز قند و شیرینی زیاد خوردی';
        }
        if ($q['veg_g'] < $vegT * 0.5) {
            $issues[] = 'امروز سبزیجات کافی نخوردی';
        }
        if ($proteinT > 0 && $protein < $proteinT * 0.7) {
            $issues[] = 'پروتئین امروزت کم بود';
        }
        if ($water < $waterT * 0.6) {
            $issues[] = 'آب کم خوردی';
        }
        if ($h && $h->walked === false) {
            $issues[] = 'پیاده‌روی نکردی';
        }
        if ($logged < $expected && count($issues) === 0) {
            $issues[] = 'همهٔ وعده‌هایت را ثبت نکردی';
        }

        if ($issues === []) {
            $extra = ($h && $h->walked) ? ' و پیاده‌روی هم کردی' : '';

            return ['text' => "آفرین {$name}! امروز عالی بودی؛ تغذیه‌ات متعادل بود{$extra}. همین مسیر را ادامه بده 🌿", 'tone' => 'good'];
        }

        $main = $issues[0];
        $second = $issues[1] ?? null;
        $text = "{$name} جان، {$main}".($second ? " و {$second}" : '').'؛ فردا جبرانش کن، ما کنارت هستیم.';

        return ['text' => $text, 'tone' => 'warn'];
    }

    /** Pending (unanswered, < 3 days old) check-in for the home card. */
    public function pendingCheckin(Client $client): ?FollowUpRun
    {
        return FollowUpRun::where('client_id', $client->id)
            ->where('kind', 'checkin')
            ->whereNull('responded_at')
            ->where('created_at', '>=', now()->subDays(3))
            ->latest('id')
            ->first();
    }

    /** Everything the redesigned home page needs besides the food summary. */
    public function homeBlock(Client $client, Program $program, string $day): array
    {
        $today = $this->today();
        $h = $this->habit($client, $day);
        $q = $this->foodQuality($client, $day);
        $next = $this->nextSession($client);
        $checkin = $this->pendingCheckin($client);
        $nowLocal = now($this->tz());
        $walkAskAt = (string) CareSettings::get('walk.ask_at', '21:00');
        $dayNumber = $program->starts_on->diffInDays(Carbon::parse($today)) + 1;

        $yesterday = Carbon::parse($today)->subDay()->toDateString();
        $reportRow = DailyHabit::where('client_id', $client->id)
            ->whereIn('day', [$today, $yesterday])
            ->whereNotNull('report_text')
            ->orderByDesc('day')
            ->first();

        $day40 = (int) CareSettings::get('day40.day', 40);
        $window = (int) CareSettings::get('day40.window_days', 5);

        return [
            'banner' => CareSettings::get('banner'),
            'next_session' => $next?->toCard(),
            'progress' => $this->progress($client),
            'water' => [
                'glasses' => (int) ($h?->water_glasses ?? 0),
                'target' => $this->waterTarget($client),
                'glass_ml' => 250,
                'enabled' => CareSettings::enabled('water'),
            ],
            'walk' => [
                'enabled' => CareSettings::enabled('walk'),
                'walked' => $h?->walked,
                'minutes' => (int) CareSettings::get('walk.minutes', 30),
                // ask from the evening onward (or for a past day)
                'ask' => $day < $today || $nowLocal->format('H:i') >= (string) CareSettings::get('walk.remind_at', '17:00'),
                'ask_at' => $walkAskAt,
            ],
            'veg' => ['eaten_g' => $q['veg_g'], 'target_g' => (int) CareSettings::get('veg_target_g', 300)],
            'sweets' => $q['sweets'],
            'day_report' => $reportRow ? [
                'day' => $reportRow->day->toDateString(),
                'text' => $reportRow->report_text,
                'tone' => $reportRow->report_tone,
            ] : null,
            'checkin' => $checkin ? ['id' => $checkin->id, 'title' => $checkin->title] : null,
            'evaluation_due' => $dayNumber >= $day40 && $dayNumber < $day40 + $window
                ? ['days_left' => max(0, $day40 + $window - $dayNumber)]
                : null,
            'body' => $this->bodyShape($client),
        ];
    }

    /** Inputs for the body schematic: height/weight/gender + first & latest circumference per area. */
    public function bodyShape(Client $client): array
    {
        $latestScan = $client->latestConfirmedInBody()->first();
        $rows = BodyMeasurement::where('client_id', $client->id)->orderBy('measured_on')->get(['area', 'value_cm', 'measured_on']);
        $first = [];
        $latest = [];
        foreach ($rows as $r) {
            $first[$r->area] ??= (float) $r->value_cm;
            $latest[$r->area] = (float) $r->value_cm;
        }
        $progress = $this->progress($client);

        return [
            'gender' => $client->gender,
            'height_cm' => $client->height_cm ? (float) $client->height_cm : ($latestScan?->height_cm ? (float) $latestScan->height_cm : null),
            'weight_kg' => $progress['weight']['current'],
            'start_weight_kg' => $progress['weight']['first'],
            'pbf' => $progress['pbf']['current'],
            'first' => (object) $first,
            'latest' => (object) $latest,
        ];
    }

    /** Full measurement history grouped by date (newest first) for app + panel. */
    public function measurementHistory(Client $client): array
    {
        $labels = CareSettings::areaLabels();
        $rows = BodyMeasurement::where('client_id', $client->id)->orderByDesc('measured_on')->orderBy('area')->get();
        $byDate = [];
        foreach ($rows as $r) {
            $d = $r->measured_on->toDateString();
            $byDate[$d] ??= ['date' => $d, 'values' => []];
            $byDate[$d]['values'][] = [
                'id' => $r->id,
                'area' => $r->area,
                'label' => $labels[$r->area] ?? $r->area,
                'value_cm' => (float) $r->value_cm,
            ];
        }

        return array_values($byDate);
    }

    /** Client-friendly InBody analyses, newest first (no sheet image). */
    public function inbodyReports(Client $client): array
    {
        $scans = InBodyScan::where('client_id', $client->id)
            ->where('status', 'confirmed')
            ->orderByDesc('scan_date')->orderByDesc('id')
            ->get();
        $program = $client->activeProgram()->first() ?? $client->latestProgram()->first();
        $insights = app(InBodyInsights::class);
        $out = [];
        foreach ($scans as $i => $scan) {
            $out[] = $insights->analyze($scan, $client, $scans->get($i + 1), $program);
        }

        return $out;
    }

    /**
     * «جلسات من»: numbered session list (with the weight at each session), the next session with a
     * countdown base, the open request, and the aftercare text.
     */
    public function sessionsPayload(Client $client): array
    {
        $tz = $this->tz();
        $sessions = ClinicSession::where('client_id', $client->id)->orderBy('scheduled_at')->get();
        $weights = $client->weightEntries()->get(['weight_kg', 'recorded_on']);
        $next = $this->nextSession($client);

        $n = 0;
        $prevW = null;
        $list = [];
        foreach ($sessions as $s) {
            $card = $s->toCard();
            $counted = $s->status !== 'cancelled';
            $card['number'] = $counted ? ++$n : null;
            $w = $s->weight_kg;
            if ($w === null && $s->status === 'done') {
                // nearest weigh-in within 3 days of the session
                $d = Carbon::parse($card['date'], $tz);
                $near = $weights->filter(fn ($e) => $e->recorded_on && abs($e->recorded_on->diffInDays($d, false)) <= 3)
                    ->sortBy(fn ($e) => abs($e->recorded_on->diffInDays($d, false)))->first();
                $w = $near ? (float) $near->weight_kg : null;
            }
            $card['weight_kg'] = $w !== null ? round((float) $w, 1) : null;
            $card['weight_delta'] = ($w !== null && $prevW !== null) ? round((float) $w - $prevW, 1) : null;
            if ($w !== null) {
                $prevW = (float) $w;
            }
            $card['is_next'] = $next && $next->id === $s->id;
            $list[] = $card;
        }

        $lastDone = $sessions->where('status', 'done')->filter(fn ($s) => ! $next || $s->scheduled_at->lt($next->scheduled_at))->last();
        $program = $client->activeProgram()->first();
        $countFrom = $lastDone?->scheduled_at ?? $program?->starts_on ?? $next?->created_at;

        $req = SessionRequest::where('client_id', $client->id)->where('status', 'pending')->latest('id')->first();

        return [
            'now' => now()->toIso8601String(),
            'next' => $next ? $next->toCard() + ['number' => collect($list)->firstWhere('id', $next->id)['number'] ?? null] : null,
            'count_from' => $countFrom ? Carbon::parse($countFrom)->toIso8601String() : null,
            'sessions' => array_reverse($list),
            'done_count' => $sessions->where('status', 'done')->count(),
            'request' => $req?->toCard(),
            'treatments' => CareSettings::get('treatments'),
            'aftercare' => [
                'title' => CareSettings::text('aftercare_title'),
                'body' => CareSettings::text('aftercare_body', ['{نام}' => $client->first_name ?: 'عزیز']),
            ],
        ];
    }

    public function jalali(string $iso): string
    {
        try {
            $fmt = new \IntlDateFormatter('fa_IR@calendar=persian', \IntlDateFormatter::FULL, \IntlDateFormatter::NONE, $this->tz(), \IntlDateFormatter::TRADITIONAL, 'EEEE d MMMM');

            return (string) $fmt->format(Carbon::parse($iso, $this->tz()));
        } catch (\Throwable) {
            return $iso;
        }
    }
}
