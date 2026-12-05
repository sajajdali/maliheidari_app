<?php

namespace App\Console\Commands;

use App\Domain\Clients\Models\Client;
use App\Domain\Logging\Models\DailySummary;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class WarmDashboardCacheCommand extends Command
{
    protected $signature = 'dashboard:warm-cache';

    protected $description = 'Precompute dashboard KPI summary cache';

    public function handle(): int
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = now($tz)->toDateString();

        Cache::put('panel:dashboard:summary', [
            'active_clients' => Client::where('status', 'active')->count(),
            'expired_clients' => Client::where('status', 'expired')->count(),
            'logged_today' => DailySummary::whereDate('day', $today)->where('meals_logged', '>', 0)->count(),
            'warmed_at' => now()->toIso8601String(),
        ], now()->addMinutes(10));

        $this->info('Dashboard cache warmed.');

        return self::SUCCESS;
    }
}
