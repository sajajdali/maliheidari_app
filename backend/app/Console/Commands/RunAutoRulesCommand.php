<?php

namespace App\Console\Commands;

use App\Domain\Messaging\Services\AutoRuleRunner;
use Illuminate\Console\Command;

class RunAutoRulesCommand extends Command
{
    protected $signature = 'auto-rules:run';

    protected $description = 'Evaluate active auto-rules and dispatch app/SMS messages';

    public function handle(AutoRuleRunner $runner): int
    {
        $count = $runner->runAll();
        $this->info("Dispatched {$count} auto-rule messages.");

        return self::SUCCESS;
    }
}
