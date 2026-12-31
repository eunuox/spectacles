<?php

namespace App\Application\DTOs\Analysis;

use App\Application\DTOs\Requirements\RequirementData;
use App\Application\DTOs\Risk\RiskAssessmentData;

final readonly class AnalysisResultData
{
    /**
     * @param RequirementData[] $requirements
     * @param RiskAssessmentData[] $riskAssessments
     * @param array<int, array{question: string, rationale?: string, priority: int}> $clarificationQuestions
     */
    public function __construct(
        public string $summary,
        public array $requirements,
        public array $riskAssessments,
        public array $clarificationQuestions,
    ) {}
}
