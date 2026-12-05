<?php

namespace App\Console\Commands;

use App\Domain\Messaging\Models\SmsLog;
use App\Services\Sms\SmsManager;
use Illuminate\Console\Command;

class ReleaseHeldSmsCommand extends Command
{
    protected $signature = 'sms:release-held';

    protected $description = 'Dispatch SMS messages held outside the allowed send window';

    public function handle(SmsManager $sms): int
    {
        $held = SmsLog::query()
            ->where('status', 'held')
            ->where('held_until', '<=', now())
            ->get();

        foreach ($held as $log) {
            $sms->dispatchLog($log);
        }

        $this->info("Released {$held->count()} held SMS messages.");

        return self::SUCCESS;
    }
}
