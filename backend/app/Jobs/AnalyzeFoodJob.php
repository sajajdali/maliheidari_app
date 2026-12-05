<?php

namespace App\Jobs;

use App\Domain\Logging\Models\FoodLog;
use App\Domain\Logging\Services\FoodAnalyzerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyzeFoodJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $foodLogId,
        public readonly int $remainingKcal = 500,
    ) {
        $this->onQueue('ai');
    }

    public function handle(FoodAnalyzerService $analyzer): void
    {
        $log = FoodLog::find($this->foodLogId);
        if (! $log) {
            return;
        }
        $analyzer->analyze($log, $this->remainingKcal);
    }
}
