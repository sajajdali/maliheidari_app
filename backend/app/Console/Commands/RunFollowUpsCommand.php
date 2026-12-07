<?php

namespace App\Console\Commands;

use App\Domain\Care\Services\FollowUpRunner;
use Carbon\Carbon;
use Illuminate\Console\Command;

/** Client follow-up: aftercare, water/walk/meal nudges, check-ins, day 40, session reminders, day report. */
class RunFollowUpsCommand extends Command
{
    protected $signature = 'followups:run {--at= : simulate a local time, e.g. "2026-12-07 10:05"}';

    protected $description = 'Send automatic client follow-ups (water, walk, meals, aftercare, check-ins, day 40, sessions, day report)';

    public function handle(FollowUpRunner $runner): int
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $at = $this->option('at') ? Carbon::parse((string) $this->option('at'), $tz) : null;
        $stats = $runner->run($at);
        $this->line($stats === [] ? 'nothing due' : json_encode($stats, JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
