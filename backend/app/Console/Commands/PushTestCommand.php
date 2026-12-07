<?php

namespace App\Console\Commands;

use App\Domain\Clients\Models\Client;
use App\Services\Push\PushService;
use Illuminate\Console\Command;

/** php artisan push:test 09121112233 "عنوان" "متن" */
class PushTestCommand extends Command
{
    protected $signature = 'push:test {client : client id, code or mobile} {title=اعلان آزمایشی} {body=این یک اعلان آزمایشی از کلینیک حیدری است.} {--url=/home}';

    protected $description = 'Send a test phone notification to all devices of a client';

    public function handle(PushService $push): int
    {
        $key = (string) $this->argument('client');
        $client = Client::where('id', $key)->orWhere('code', $key)->orWhere('mobile', $key)->first();
        if (! $client) {
            $this->error('Client not found.');

            return self::FAILURE;
        }
        if (! $push->isConfigured()) {
            $this->error('VAPID keys missing — run php artisan push:vapid');

            return self::FAILURE;
        }

        $this->line('proxy: '.(PushService::proxyUrl() ? preg_replace('#//[^@/]*@#', '//***@', (string) PushService::proxyUrl()) : 'none'));
        $result = $push->sendToClient($client->id, $push->payload(
            title: (string) $this->argument('title'),
            body: (string) $this->argument('body'),
            url: (string) $this->option('url'),
            tag: 'test',
            kind: 'test',
            clientId: $client->id,
        ), 'test');

        $this->table(['devices', 'sent', 'failed', 'expired'], [[$result['devices'], $result['sent'], $result['failed'], $result['expired']]]);
        foreach ($result['errors'] as $error) {
            $this->warn($error);
        }

        return $result['sent'] > 0 ? self::SUCCESS : self::FAILURE;
    }
}
