<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

/**
 * Creates the VAPID key pair that signs every phone notification and stores it in .env.
 * Safe to run on every deploy: existing keys are never replaced unless --force is given
 * (replacing them silently disconnects every phone that already enabled notifications).
 */
class PushVapidCommand extends Command
{
    protected $signature = 'push:vapid {--force : Replace existing keys (all devices must re-enable notifications)} {--show : Print the public key}';

    protected $description = 'Generate Web Push (VAPID) keys into backend/.env if missing';

    public function handle(): int
    {
        $envPath = base_path('.env');
        if (! is_file($envPath) || ! is_writable($envPath)) {
            $this->error('.env not found or not writable: '.$envPath);

            return self::FAILURE;
        }

        $env = (string) file_get_contents($envPath);
        $hasKeys = preg_match('/^VAPID_PUBLIC_KEY=\S+/m', $env) && preg_match('/^VAPID_PRIVATE_KEY=\S+/m', $env);

        if ($hasKeys && ! $this->option('force')) {
            $this->info('VAPID keys already exist — kept as is.');
            if ($this->option('show')) {
                preg_match('/^VAPID_PUBLIC_KEY=(\S+)/m', $env, $m);
                $this->line('public: '.($m[1] ?? ''));
            }

            return self::SUCCESS;
        }

        $keys = VAPID::createVapidKeys();
        $values = [
            'VAPID_PUBLIC_KEY' => $keys['publicKey'],
            'VAPID_PRIVATE_KEY' => $keys['privateKey'],
        ];
        if (! preg_match('/^VAPID_SUBJECT=\S+/m', $env)) {
            $values['VAPID_SUBJECT'] = 'https://maliheidari.ir';
        }

        foreach ($values as $key => $value) {
            if (preg_match("/^{$key}=.*$/m", $env)) {
                $env = (string) preg_replace("/^{$key}=.*$/m", "{$key}={$value}", $env);
            } else {
                $env = rtrim($env, "\n")."\n{$key}={$value}\n";
            }
        }
        file_put_contents($envPath, $env);

        $this->info('VAPID keys written to .env. Run `php artisan config:cache` if config is cached.');
        if ($this->option('show')) {
            $this->line('public: '.$keys['publicKey']);
        }

        return self::SUCCESS;
    }
}
