<?php

namespace App\Application\Actions\Briefs;

use App\Domain\Briefs\Services\BriefCompletenessAnalysisService;
use App\Domain\Briefs\Services\BriefConsistencyValidationService;
use App\Domain\Briefs\Services\BriefQualityValidationService;
use App\Domain\Briefs\Services\BriefReadinessAssessmentService;
use App\Domain\Briefs\Services\BriefTraceabilityService;
use App\Models\Brief;

final class ValidateBriefAction
{
    public function __construct(
        private readonly BriefQualityValidationService $validator,
        private readonly BriefTraceabilityService $traceabilityService,
        private readonly BriefConsistencyValidationService $consistencyValidator,
        private readonly BriefCompletenessAnalysisService $completenessAnalyzer,
        private readonly BriefReadinessAssessmentService $readinessAssessor,
    ) {}

    public function execute(Brief $brief): array
    {
        $quality = $this->validator->validate($brief);

        $traceability = $this->traceabilityService->generate($brief);

        $consistency = $this->consistencyValidator->validate($brief);

        $completeness = $this->completenessAnalyzer->analyze($brief);

        $readiness = $this->readinessAssessor->assessFromResults(
            $quality,
            $traceability,
            $consistency,
            $completeness,
        );

        return [
            ...$quality,
            'traceability' => $traceability,
            'consistency' => $consistency,
            'completeness' => $completeness,
            'readiness' => $readiness,
        ];
    }
}
