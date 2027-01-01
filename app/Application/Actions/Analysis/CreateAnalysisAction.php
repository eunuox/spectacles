<?php

namespace App\Application\Actions\Analysis;

use App\Application\DTOs\Analysis\AnalysisInputData;
use App\Jobs\ProcessAnalysisJob;
use App\Models\Analysis;

final class CreateAnalysisAction
{
    public function execute(AnalysisInputData $input): Analysis
    {
        $analysis = Analysis::create([
            'source_request' => $input->sourceRequest,
            'status' => 'pending',
        ]);

        ProcessAnalysisJob::dispatch($analysis->id);

        return $analysis;
    }
}
