<?php

namespace App\Console\Commands;

use App\Domain\Programs\Models\Program;
use Illuminate\Console\Command;

class RolloverProgramsCommand extends Command
{
    protected $signature = 'programs:rollover';

    protected $description = 'End expired programs, activate scheduled programs starting today, and sync client statuses';

    public function handle(): int
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = now($tz)->toDateString();

        // 1. End programs whose ends_on < today
        $ended = Program::with('client')
            ->where('status', 'active')
            ->whereDate('ends_on', '<', $today)
            ->get();

        foreach ($ended as $prog) {
            $prog->update(['status' => 'ended']);
            $hasNext = Program::query()
                ->where('client_id', $prog->client_id)
                ->where('status', 'scheduled')
                ->whereDate('starts_on', '<=', $today)
                ->exists();

            if (! $hasNext && $prog->client && $prog->client->status === 'active') {
                $prog->client->update(['status' => 'expired']);
            }
        }

        // 2. Activate scheduled programs whose starts_on <= today
        $starting = Program::with('client')
            ->where('status', 'scheduled')
            ->whereDate('starts_on', '<=', $today)
            ->get();

        foreach ($starting as $prog) {
            $prog->update(['status' => 'active']);
            if ($prog->client && $prog->client->status !== 'blocked') {
                $prog->client->update(['status' => 'active']);
            }
        }

        $this->info("Rollover complete: ended={$ended->count()}, activated={$starting->count()}.");

        return self::SUCCESS;
    }
}
