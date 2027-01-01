<?php

namespace App\Jobs;

use App\Application\Actions\Analysis\ExecuteAnalysisAction;
use App\Models\Analysis;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class ProcessAnalysisJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 210;

    public function __construct(
        public readonly int $analysisId,
    ) {}

    public function handle(
        ExecuteAnalysisAction $executeAnalysis,
    ): void {
        $analysis = Analysis::findOrFail($this->analysisId);

        $executeAnalysis->execute($analysis);
    }

    public function failed(?\Throwable $exception): void
    {
        Analysis::whereKey($this->analysisId)->update([
            'status' => 'failed',
            'error_message' => $exception?->getMessage()
                ?? 'Analysis job failed.',
            'completed_at' => now(),
        ]);
    }
}
