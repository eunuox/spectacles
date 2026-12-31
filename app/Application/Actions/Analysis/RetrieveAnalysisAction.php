<?php

namespace App\Application\Actions\Analysis;

use App\Models\Analysis;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final class RetrieveAnalysisAction
{
    public function execute(int $id): Analysis
    {
        return Analysis::with([
            'requirements',
            'riskAssessments',
            'clarificationQuestions',
            'brief',
        ])->findOrFail($id);
    }
}