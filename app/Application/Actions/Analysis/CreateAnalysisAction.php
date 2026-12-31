<?php

namespace App\Application\Actions\Analysis;

use App\Application\DTOs\Analysis\AnalysisInputData;
use App\Models\Analysis;

final class CreateAnalysisAction
{
    public function __construct(
        private readonly ExecuteAnalysisAction $executeAnalysis,
    ) {}

    public function execute(AnalysisInputData $input): Analysis
    {
        $analysis = Analysis::create([
            'source_request' => $input->sourceRequest,
            'status' => 'pending',
        ]);

        return $this->executeAnalysis->execute($analysis);
    }
}