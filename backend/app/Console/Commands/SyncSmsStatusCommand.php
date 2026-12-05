<?php

namespace App\Console\Commands;

use App\Domain\Messaging\Models\SmsLog;
use App\Services\Sms\SmsManager;
use Illuminate\Console\Command;

class SyncSmsStatusCommand extends Command
{
    protected $signature = 'sms:sync-status';

    protected $description = 'Poll SMS delivery reports for recently sent messages';

    public function handle(SmsManager $sms): int
    {
        $client = $sms->client();
        $logs = SmsLog::query()
            ->where('status', 'sent')
            ->whereNotNull('provider_id')
            ->where('sent_at', '>=', now()->subHours(24))
            ->limit(100)
            ->get();

        foreach ($logs as $log) {
            $res = $client->checkDelivery($log->provider_id);
            if ($res['status'] !== $log->status) {
                $log->update(['status' => $res['status']]);
            }
        }

        $this->info("Synced {$logs->count()} SMS logs.");

        return self::SUCCESS;
    }
}
