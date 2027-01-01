<?php

namespace App\Domain\Briefs\Services;

use App\Models\Brief;

final class BriefReadinessAssessmentService
{
    public function __construct(
        private readonly BriefQualityValidationService $qualityValidator,
        private readonly BriefTraceabilityService $traceabilityService,
        private readonly BriefConsistencyValidationService $consistencyValidator,
        private readonly BriefCompletenessAnalysisService $completenessAnalyzer,
    ) {}

    /**
     * Backward-compatible assessment entry point.
     */
    public function assess(Brief $brief): array
    {
        $quality = $this->qualityValidator->validate($brief);
        $traceability = $this->traceabilityService->generate($brief);
        $consistency = $this->consistencyValidator->validate($brief);
        $completeness = $this->completenessAnalyzer->analyze($brief);

        return $this->assessFromResults(
            $quality,
            $traceability,
            $consistency,
            $completeness,
        );
    }

    /**
     * Calculate readiness from existing assessment results.
     */
    public function assessFromResults(
        array $quality,
        array $traceability,
        array $consistency,
        array $completeness,
    ): array {
        $issues = [
            ...($quality['issues'] ?? []),
            ...($consistency['issues'] ?? []),
            ...($completeness['issues'] ?? []),
        ];

        $warnings = [
            ...($quality['warnings'] ?? []),
            ...($consistency['warnings'] ?? []),
            ...($completeness['warnings'] ?? []),
        ];

        $highIssues = $this->countSeverity($issues, 'high');
        $mediumIssues = $this->countSeverity($issues, 'medium');
        $criticalIssues = $this->countSeverity($issues, 'critical');

        $highWarnings = $this->countSeverity($warnings, 'high');
        $mediumWarnings = $this->countSeverity($warnings, 'medium');
        $criticalWarnings = $this->countSeverity($warnings, 'critical');

        $score = max(
            0,
            100
                - ($criticalIssues * 25)
                - ($highIssues * 15)
                - ($mediumIssues * 5)
                - ($criticalWarnings * 10)
                - ($highWarnings * 7)
                - ($mediumWarnings * 3)
        );

        $hasCriticalIssues = $criticalIssues > 0;
        $hasHighIssues = $highIssues > 0;

        $status = match (true) {
            $hasCriticalIssues || $hasHighIssues || $score < 60
                => 'not_ready',

            count($issues) > 0 || count($warnings) > 0 || $score < 85
                => 'needs_review',

            default => 'ready',
        };

        return [
            'status' => $status,
            'score' => $score,

            'summary' => [
                'total_issues' => count($issues),
                'total_warnings' => count($warnings),
                'critical_issues' => $criticalIssues,
                'high_issues' => $highIssues,
                'medium_issues' => $mediumIssues,
                'critical_warnings' => $criticalWarnings,
                'high_warnings' => $highWarnings,
                'medium_warnings' => $mediumWarnings,
            ],

            'assessments' => [
                'quality' => [
                    'is_valid' => $quality['is_valid'] ?? null,
                    'issues' => $quality['issues'] ?? [],
                    'warnings' => $quality['warnings'] ?? [],
                ],

                'traceability' => [
                    'source_available' => $traceability['source_available'] ?? false,
                    'evidence_verified' => $traceability['evidence_verified'] ?? 0,
                    'evidence_missing' => $traceability['evidence_missing'] ?? 0,
                    'evidence_invalid' => $traceability['evidence_invalid'] ?? 0,
                    'semantic_review_required' => $traceability['semantic_review_required'] ?? 0,
                    'statement_traceability' => $traceability['statement_traceability'] ?? [],
                    'requirement_coverage' => $traceability['requirement_coverage'] ?? [],
                ],

                'consistency' => [
                    'is_consistent' => $consistency['is_consistent'] ?? false,
                    'issues' => $consistency['issues'] ?? [],
                    'warnings' => $consistency['warnings'] ?? [],
                ],

                'completeness' => [
                    'is_complete' => $completeness['is_complete'] ?? false,
                    'coverage' => $completeness['coverage'] ?? [],
                    'issues' => $completeness['issues'] ?? [],
                    'warnings' => $completeness['warnings'] ?? [],
                ],
            ],

            'issues' => $issues,
            'warnings' => $warnings,

            'scoring' => [
                'method' => 'severity_weighted_heuristic',
                'weights' => [
                    'critical_issue' => 25,
                    'high_issue' => 15,
                    'medium_issue' => 5,
                    'critical_warning' => 10,
                    'high_warning' => 7,
                    'medium_warning' => 3,
                ],
                'score_is_ai_confidence' => false,
            ],

            'assessed_at' => now()->toISOString(),
        ];
    }

    private function countSeverity(array $items, string $severity): int
    {
        return collect($items)
            ->filter(
                fn ($item) =>
                    is_array($item) &&
                    ($item['severity'] ?? null) === $severity
            )
            ->count();
    }
}
