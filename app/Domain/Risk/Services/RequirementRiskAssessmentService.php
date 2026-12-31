<?php

namespace App\Domain\Risk\Services;

use App\Application\DTOs\Risk\RiskAssessmentData;
use App\Domain\Risk\Enums\RiskLevel;

final class RequirementRiskAssessmentService
{
    public function assess(
        RiskAssessmentData $assessment,
    ): RiskAssessmentData {
        if ($assessment->score < 1 || $assessment->score > 100) {
            throw new \InvalidArgumentException(
                'Risk score must be between 1 and 100.'
            );
        }

        $expectedLevel = match (true) {
            $assessment->score >= 85 => RiskLevel::CRITICAL,
            $assessment->score >= 65 => RiskLevel::HIGH,
            $assessment->score >= 35 => RiskLevel::MEDIUM,
            default => RiskLevel::LOW,
        };

        return new RiskAssessmentData(
            level: $expectedLevel,
            score: $assessment->score,
            explanation: $assessment->explanation,
            mitigation: $assessment->mitigation,
        );
    }
}