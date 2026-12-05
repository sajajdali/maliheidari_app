<?php

namespace App\Jobs;

use App\Domain\InBody\Models\InBodyScan;
use App\Domain\InBody\Services\InBodyExtractorService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ExtractInBodyJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $scanId)
    {
        $this->onQueue('ai');
    }

    public function handle(InBodyExtractorService $extractor): void
    {
        $scan = InBodyScan::find($this->scanId);
        if (! $scan) {
            return;
        }
        $extractor->extract($scan);
    }
}
