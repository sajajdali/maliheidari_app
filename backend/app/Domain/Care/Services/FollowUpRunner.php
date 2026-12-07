<?php

namespace App\Domain\Care\Services;

use App\Domain\Care\Models\ClinicSession;
use App\Domain\Care\Models\DailyHabit;
use App\Domain\Care\Models\FollowUpRun;
use App\Domain\Clients\Models\Client;
use App\Domain\Logging\Models\FoodLog;
use App\Domain\Messaging\Models\InboxMessage;
use App\Domain\Programs\Models\Program;
use App\Services\Push\PushService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Automatic client follow-up, run every 5 minutes by the scheduler (followups:run).
 *
 * Push-only nudges (water, walk, log meals) do not clutter the inbox; meaningful messages
 * (aftercare, check-in, day 40, session reminder, day report) go to the inbox too, and the
 * inbox observer turns them into phone notifications.
 * Every send is recorded in follow_up_runs with a unique run_key, so nothing is sent twice.
 */
class FollowUpRunner
{
    /** How late (minutes) a timed nudge may still go out — avoids a burst after downtime. */
    private const GRACE_MIN = 60;

    public function __construct(
        private readonly CareService $care,
        private readonly PushService $push,
    ) {}

    /** @return array<string,int> counts per kind */
    public function run(?Carbon $nowLocal = null): array
    {
        CareSettings::flush();
        $nowLocal ??= now($this->care->tz());
        $stats = [];

        $programs = Program::with(['client', 'meals'])
            ->where('status', 'active')
            ->whereDate('starts_on', '<=', $nowLocal->toDateString())
            ->whereDate('ends_on', '>=', $nowLocal->toDateString())
            ->get();

        foreach ($programs as $program) {
            $client = $program->client;
            if (! $client || $client->trashed()) {
                continue;
            }
            try {
                foreach ($this->runForClient($client, $program, $nowLocal) as $kind) {
                    $stats[$kind] = ($stats[$kind] ?? 0) + 1;
                }
            } catch (\Throwable $e) {
                Log::warning('followups: client failed', ['client' => $client->id, 'error' => $e->getMessage()]);
            }
        }

        foreach ($this->sessionReminders($nowLocal) as $kind) {
            $stats[$kind] = ($stats[$kind] ?? 0) + 1;
        }

        return $stats;
    }

    /** @return list<string> kinds sent */
    public function runForClient(Client $client, Program $program, Carbon $now): array
    {
        $sent = [];
        $today = $now->toDateString();
        $dayNumber = $program->starts_on->diffInDays(Carbon::parse($today)) + 1;
        $vars = ['{نام}' => $client->first_name ?: 'عزیز', '{روز}' => $this->fa($dayNumber)];

        // 1) Day 1: post-device aftercare, as soon as the program is active.
        if (CareSettings::enabled('aftercare') && $dayNumber <= 3 && $program->created_at?->gt(now()->subDays(3))) {
            if ($this->sendAftercare($client, "aftercare:program:{$program->id}")) {
                $sent[] = 'aftercare';
            }
        }

        // 2) Every N days: "how are you?" check-in with one-tap answers on the home page.
        $every = max(1, (int) CareSettings::get('checkin.every_days', 14));
        if (CareSettings::enabled('checkin') && $dayNumber > 1 && $dayNumber % $every === 0 && $this->due($now, CareSettings::get('checkin.at', '11:00'), 600)) {
            $key = "checkin:{$program->id}:{$dayNumber}";
            $title = CareSettings::text('checkin_title', $vars);
            if ($this->claim($client, 'checkin', $key, $title)) {
                $this->inbox($client, 'encourage', $title, CareSettings::text('checkin_body', $vars), '/home');
                $sent[] = 'checkin';
            }
        }

        // 3) Day 40: come in for evaluation + next session within the next N days.
        $d40 = (int) CareSettings::get('day40.day', 40);
        if (CareSettings::enabled('day40') && $dayNumber === $d40 && $this->due($now, CareSettings::get('day40.at', '10:00'), 600)) {
            $v = $vars + ['{مهلت}' => $this->fa((int) CareSettings::get('day40.window_days', 5))];
            $title = CareSettings::text('day40_title', $v);
            if ($this->claim($client, 'day40', "day40:{$program->id}", $title)) {
                $this->inbox($client, 'reminder', $title, CareSettings::text('day40_body', $v), '/chat', true);
                $sent[] = 'day40';
            }
        }

        $habit = $this->care->habit($client, $today);
        $target = $this->care->waterTarget($client);
        $glasses = (int) ($habit?->water_glasses ?? 0);

        // 4) Water every N hours inside the daytime window, until the daily target is reached.
        if (CareSettings::enabled('water') && $glasses < $target) {
            $slot = $this->waterSlot($now);
            if ($slot !== null) {
                $v = $vars + ['{لیوان}' => $this->fa($glasses), '{هدف}' => $this->fa($target)];
                if ($this->claim($client, 'water', "water:{$client->id}:{$today}:{$slot}", CareSettings::text('water_title', $v))) {
                    $this->pushOnly($client, CareSettings::text('water_title', $v), CareSettings::text('water_body', $v), '/home#water', "water-{$today}");
                    $sent[] = 'water';
                }
            }
        }

        // 5) Walk: daily reminder, then an evening "did you walk?" if not answered yet.
        if (CareSettings::enabled('walk') && $habit?->walked === null) {
            $v = $vars + ['{دقیقه}' => $this->fa((int) CareSettings::get('walk.minutes', 30))];
            if ($this->due($now, CareSettings::get('walk.remind_at', '17:00'))
                && $this->claim($client, 'walk', "walk:{$client->id}:{$today}", CareSettings::text('walk_title', $v))) {
                $this->pushOnly($client, CareSettings::text('walk_title', $v), CareSettings::text('walk_body', $v), '/home#walk', "walk-{$today}");
                $sent[] = 'walk';
            }
            if ($this->due($now, CareSettings::get('walk.ask_at', '21:00'))
                && $this->claim($client, 'walk_ask', "walk_ask:{$client->id}:{$today}", CareSettings::text('walk_ask_title', $v))) {
                $this->pushOnly($client, CareSettings::text('walk_ask_title', $v), CareSettings::text('walk_ask_body', $v), '/home#walk', "walk-{$today}");
                $sent[] = 'walk_ask';
            }
        }

        // 6) "Log your food" when meals whose window has passed are still empty.
        if (CareSettings::enabled('log_meals')) {
            foreach ((array) CareSettings::get('log_meals_times', []) as $t) {
                if (! $this->due($now, (string) $t)) {
                    continue;
                }
                $missing = $this->missingMeals($client, $program, $today, $now);
                if ($missing === []) {
                    continue;
                }
                $v = $vars + ['{وعده}' => implode(' و ', array_slice($missing, 0, 2))];
                if ($this->claim($client, 'log_meals', "log_meals:{$client->id}:{$today}:{$t}", CareSettings::text('log_meals_title', $v))) {
                    $this->pushOnly($client, CareSettings::text('log_meals_title', $v), CareSettings::text('log_meals_body', $v), '/home', "log-{$today}");
                    $sent[] = 'log_meals';
                }
            }
        }

        // 7) End of day: one-sentence verdict (encouraging or corrective).
        if (CareSettings::enabled('day_report') && $now->format('H:i') >= (string) CareSettings::get('day_report_at', '22:30')) {
            if ($this->sendDayReport($client, $program, $today)) {
                $sent[] = 'day_report';
            }
        }

        return $sent;
    }

    public function sendDayReport(Client $client, Program $program, string $day, bool $force = false): bool
    {
        $key = "day_report:{$client->id}:{$day}";
        if ($force) {
            FollowUpRun::where('run_key', $key)->delete();
        }
        $report = $this->care->dayReport($client, $program, $day);
        if (! $this->claim($client, 'day_report', $key, 'گزارش امروز')) {
            return false;
        }
        $habit = $this->care->habit($client, $day, true);
        $habit->update(['report_text' => $report['text'], 'report_tone' => $report['tone'], 'report_sent_at' => now()]);
        $this->inbox($client, $report['tone'] === 'good' ? 'encourage' : 'reminder', 'گزارش امروز', $report['text'], '/home');

        return true;
    }

    /** Aftercare instructions (fixed text from settings). Also called when a session is marked done. */
    public function sendAftercare(Client $client, string $key): bool
    {
        // never twice on the same day (program start + a same-day session)
        $todayKey = 'aftercare-day:'.$client->id.':'.now($this->care->tz())->toDateString();
        if (FollowUpRun::where('run_key', $todayKey)->exists()) {
            FollowUpRun::firstOrCreate(['run_key' => $key], ['client_id' => $client->id, 'kind' => 'aftercare', 'title' => 'merged']);

            return false;
        }
        $vars = ['{نام}' => $client->first_name ?: 'عزیز'];
        $title = CareSettings::text('aftercare_title', $vars);
        if (! $this->claim($client, 'aftercare', $key, $title)) {
            return false;
        }
        FollowUpRun::firstOrCreate(['run_key' => $todayKey], ['client_id' => $client->id, 'kind' => 'aftercare_day', 'title' => $title]);
        $this->inbox($client, 'manual', $title, CareSettings::text('aftercare_body', $vars), '/sessions', true);

        return true;
    }

    /** @return list<string> */
    private function sessionReminders(Carbon $now): array
    {
        if (! CareSettings::enabled('session_reminder') || ! $this->dueOpen($now, CareSettings::get('session_reminder_at', '18:00'))) {
            return [];
        }
        $sent = [];
        $tomorrowStart = $now->copy()->addDay()->startOfDay()->setTimezone(config('app.timezone'));
        $tomorrowEnd = $now->copy()->addDay()->endOfDay()->setTimezone(config('app.timezone'));
        $sessions = ClinicSession::with('client')
            ->where('status', 'scheduled')
            ->whereNull('reminded_at')
            ->whereBetween('scheduled_at', [$tomorrowStart, $tomorrowEnd])
            ->get();
        foreach ($sessions as $s) {
            if (! $s->client) {
                continue;
            }
            $card = $s->toCard();
            $vars = [
                '{نام}' => $s->client->first_name ?: 'عزیز',
                '{تاریخ}' => $this->jalali($card['date']),
                '{ساعت}' => $this->fa($card['time']),
                '{درمان}' => trim($s->treatment.($s->area ? ' – '.$s->area : '')),
            ];
            $title = CareSettings::text('session_title', $vars);
            if ($this->claim($s->client, 'session_reminder', "session:{$s->id}", $title)) {
                $this->inbox($s->client, 'reminder', $title, CareSettings::text('session_body', $vars), '/sessions', true);
                $s->update(['reminded_at' => now()]);
                $sent[] = 'session_reminder';
            }
        }

        return $sent;
    }

    /** @return list<string> names of meals whose window already ended without a confirmed log */
    private function missingMeals(Client $client, Program $program, string $day, Carbon $now): array
    {
        $loggedMealIds = FoodLog::where('client_id', $client->id)->whereDate('day', $day)
            ->where('status', 'confirmed')->pluck('program_meal_id')->filter()->unique()->all();
        $hm = $now->format('H:i');
        $out = [];
        foreach ($program->meals as $m) {
            $end = $m->window_end ? substr((string) $m->window_end, 0, 5) : null;
            if ($end && $end <= $hm && ! in_array($m->id, $loggedMealIds, true)) {
                $out[] = $m->name;
            }
        }

        return $out;
    }

    /** Current water slot index if a slot time passed within the grace window, else null. */
    private function waterSlot(Carbon $now): ?int
    {
        [$sh, $sm] = array_map('intval', explode(':', (string) CareSettings::get('water.start', '08:00')));
        [$eh, $em] = array_map('intval', explode(':', (string) CareSettings::get('water.end', '22:00')));
        $every = max(1, (int) CareSettings::get('water.every_hours', 2)) * 60;
        $mins = $now->hour * 60 + $now->minute;
        $start = $sh * 60 + $sm;
        $end = $eh * 60 + $em;
        if ($mins < $start || $mins > $end) {
            return null;
        }
        $slot = intdiv($mins - $start, $every);
        $slotAt = $start + $slot * $every;

        return ($mins - $slotAt) <= 30 ? $slot : null;
    }

    private function due(Carbon $now, string $at, int $graceMin = self::GRACE_MIN): bool
    {
        $hm = $now->format('H:i');
        if ($hm < $at) {
            return false;
        }
        [$h, $m] = array_map('intval', explode(':', $at));

        return ($now->hour * 60 + $now->minute) - ($h * 60 + $m) <= $graceMin;
    }

    private function dueOpen(Carbon $now, string $at): bool
    {
        return $now->format('H:i') >= $at;
    }

    private function claim(Client $client, string $kind, string $key, ?string $title = null): bool
    {
        try {
            FollowUpRun::create(['client_id' => $client->id, 'kind' => $kind, 'run_key' => $key, 'title' => $title]);

            return true;
        } catch (QueryException) {
            return false;
        }
    }

    private function inbox(Client $client, string $kind, string $title, string $body, string $url, bool $popup = false): void
    {
        InboxMessage::create([
            'client_id' => $client->id,
            'kind' => $kind,
            'title' => $title,
            'body' => $body,
            'action_url' => $url,
            'show_as_popup' => $popup,
        ]);
    }

    private function pushOnly(Client $client, string $title, string $body, string $url, string $tag): void
    {
        $this->push->sendToClient(
            $client->id,
            $this->push->payload(title: $title, body: $body, url: $url, tag: $tag, kind: 'reminder', clientId: $client->id),
            'reminders',
        );
    }

    private function fa(int|string $v): string
    {
        return strtr((string) $v, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
    }

    private function jalali(string $iso): string
    {
        try {
            $fmt = new \IntlDateFormatter('fa_IR@calendar=persian', \IntlDateFormatter::FULL, \IntlDateFormatter::NONE, $this->care->tz(), \IntlDateFormatter::TRADITIONAL, 'EEEE d MMMM');

            return (string) $fmt->format(Carbon::parse($iso, $this->care->tz()));
        } catch (\Throwable) {
            return $iso;
        }
    }
}
