<?php

namespace App\Console\Commands;

use App\Domain\Logging\Services\DailySummaryService;
use App\Domain\Programs\Models\Program;
use Illuminate\Console\Command;

class CloseDaySummariesCommand extends Command
{
    protected $signature = 'summaries:close-day {--day=}';

    protected $description = 'Close and finalize daily summaries for yesterday across active programs';

    public function handle(DailySummaryService $service): int
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $day = $this->option('day') ?: now($tz)->subDay()->toDateString();

        $programs = Program::with('client', 'meals')
            ->where('status', 'active')
            ->whereDate('starts_on', '<=', $day)
            ->get();

        $count = 0;
        foreach ($programs as $program) {
            if (! $program->client) {
                continue;
            }
            $service->recalculate($program->client, $program, $day, false);
            $count++;
        }

        $this->info("Closed {$count} daily summaries for {$day}.");

        return self::SUCCESS;
    }
}
