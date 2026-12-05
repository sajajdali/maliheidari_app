<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;

class RunBackupCommand extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'Execute database backup script';

    public function handle(): int
    {
        $script = base_path('../infra/backup.sh');
        if (! is_file($script)) {
            $this->warn("Backup script not found at {$script}");

            return self::FAILURE;
        }
        $result = Process::run(['bash', $script]);
        $this->line($result->output());

        return $result->successful() ? self::SUCCESS : self::FAILURE;
    }
}
