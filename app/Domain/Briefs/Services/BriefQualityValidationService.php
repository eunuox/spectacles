<?php

namespace App\Domain\Briefs\Services;

use App\Models\Brief;
use App\Models\Requirement;

final class BriefQualityValidationService
{
    private const REQUIRED_SECTIONS = [
        'project_overview',
        'objectives',
        'scope',
        'functional_requirements',
        'non_functional_requirements',
        'deliverables',
        'constraints_and_deadlines',
        'client_responsibilities',
        'developer_responsibilities',
        'assumptions',
        'dependencies',
        'risks',
        'unresolved_requirements',
        'open_questions',
        'acceptance_criteria',
        'implementation_considerations',
    ];

    private const ARRAY_SECTIONS = [
        'objectives',
        'functional_requirements',
        'non_functional_requirements',
        'deliverables',
        'constraints_and_deadlines',
        'client_responsibilities',
        'developer_responsibilities',
        'assumptions',
        'dependencies',
        'risks',
        'unresolved_requirements',
        'open_questions',
        'acceptance_criteria',
        'implementation_considerations',
    ];

    private const RISK_LEVELS = [
        'low',
        'medium',
        'high',
        'critical',
    ];

    public function validate(Brief $brief): array
    {
        $content = is_array($brief->content)
            ? $brief->content
            : [];

        $analysis = $brief->analysis()->with([
            'requirements',
            'clarificationQuestions',
            'riskAssessments',
        ])->first();

        $issues = [];
        $warnings = [];

        // Validate required sections.
        foreach (self::REQUIRED_SECTIONS as $section) {
            if (!array_key_exists($section, $content)) {
                $issues[] = $this->issue(
                    'MISSING_SECTION',
                    'high',
                    $section,
                    "Required section '{$section}' is missing."
                );
            }
        }

        // Validate array section types.
        foreach (self::ARRAY_SECTIONS as $section) {
            if (
                array_key_exists($section, $content) &&
                !is_array($content[$section])
            ) {
                $issues[] = $this->issue(
                    'INVALID_SECTION_TYPE',
                    'high',
                    $section,
                    "Section '{$section}' must be an array."
                );
            }
        }

        // Validate project overview.
        if (
            !isset($content['project_overview']) ||
            !is_string($content['project_overview']) ||
            trim($content['project_overview']) === ''
        ) {
            $issues[] = $this->issue(
                'EMPTY_PROJECT_OVERVIEW',
                'high',
                'project_overview',
                'Project overview is missing or empty.'
            );
        }

        // Validate scope structure.
        $scope = $content['scope'] ?? null;

        if (!is_array($scope)) {
            $issues[] = $this->issue(
                'INVALID_SCOPE',
                'high',
                'scope',
                'Scope must contain the three scope categories.'
            );
        } else {
            foreach ([
                'in_scope',
                'out_of_scope',
                'requires_confirmation',
            ] as $key) {
                if (!isset($scope[$key]) || !is_array($scope[$key])) {
                    $issues[] = $this->issue(
                        'INVALID_SCOPE_CATEGORY',
                        'high',
                        "scope.{$key}",
                        "Scope category '{$key}' must be an array."
                    );

                    continue;
                }

                foreach ($scope[$key] as $index => $item) {
                    if (!is_string($item) || trim($item) === '') {
                        $issues[] = $this->issue(
                            'INVALID_SCOPE_ITEM',
                            'medium',
                            "scope.{$key}.{$index}",
                            'Scope items must be non-empty strings.'
                        );
                    }
                }
            }
        }

        // Validate ordinary string-based sections.
        foreach (self::ARRAY_SECTIONS as $section) {
            if (
                $section === 'risks' ||
                !is_array($content[$section] ?? null)
            ) {
                continue;
            }

            foreach ($content[$section] as $index => $item) {
                if (!is_string($item) || trim($item) === '') {
                    $issues[] = $this->issue(
                        'INVALID_SECTION_ITEM',
                        'medium',
                        "{$section}.{$index}",
                        'Section items must be non-empty strings.'
                    );
                }
            }
        }

        // Validate structured risk records and their provenance.
        if (is_array($content['risks'] ?? null)) {
            $analysisRiskIds = $analysis
                ? $analysis->riskAssessments->pluck('id')->all()
                : [];

            $seenRiskIds = [];

            foreach ($content['risks'] as $index => $risk) {
                $path = "risks.{$index}";

                if (!is_array($risk)) {
                    $issues[] = $this->issue(
                        'INVALID_RISK_STRUCTURE',
                        'medium',
                        $path,
                        'Risk entries must be structured objects.'
                    );

                    continue;
                }

                foreach ([
                    'risk',
                    'level',
                    'mitigation',
                ] as $field) {
                    if (
                        !isset($risk[$field]) ||
                        !is_string($risk[$field]) ||
                        trim($risk[$field]) === ''
                    ) {
                        $issues[] = $this->issue(
                            'INVALID_RISK_FIELD',
                            'medium',
                            "{$path}.{$field}",
                            "Risk field '{$field}' must be a non-empty string."
                        );
                    }
                }

                // Validate risk level.
                if (
                    isset($risk['level']) &&
                    is_string($risk['level']) &&
                    !in_array(
                        $risk['level'],
                        self::RISK_LEVELS,
                        true
                    )
                ) {
                    $issues[] = $this->issue(
                        'INVALID_RISK_LEVEL',
                        'medium',
                        "{$path}.level",
                        'Risk level must be low, medium, high, or critical.'
                    );
                }

                // Validate source risk reference.
                $sourceRiskId = $risk['source_risk_id'] ?? null;

                if (
                    !is_int($sourceRiskId) ||
                    $sourceRiskId <= 0
                ) {
                    $issues[] = $this->issue(
                        'INVALID_RISK_REFERENCE',
                        'medium',
                        "{$path}.source_risk_id",
                        'Risk source_risk_id must be a positive integer.'
                    );

                    continue;
                }

                if (!in_array(
                    $sourceRiskId,
                    $analysisRiskIds,
                    true
                )) {
                    $issues[] = $this->issue(
                        'INVALID_RISK_REFERENCE',
                        'medium',
                        "{$path}.source_risk_id",
                        'Risk source_risk_id does not reference an existing analysis risk.'
                    );

                    continue;
                }

                if (in_array($sourceRiskId, $seenRiskIds, true)) {
                    $issues[] = $this->issue(
                        'DUPLICATE_RISK_REFERENCE',
                        'medium',
                        "{$path}.source_risk_id",
                        'Multiple brief risks reference the same analysis risk.'
                    );

                    continue;
                }

                $seenRiskIds[] = $sourceRiskId;
            }
        }

        // Warn when acceptance criteria are empty.
        if (
            is_array($content['acceptance_criteria'] ?? null) &&
            empty($content['acceptance_criteria'])
        ) {
            $warnings[] = $this->issue(
                'MISSING_ACCEPTANCE_CRITERIA',
                'medium',
                'acceptance_criteria',
                'No acceptance criteria have been defined.'
            );
        }

        // Cross-check brief against original analysis.
        if ($analysis) {
            $requirements = $analysis->requirements;

            $unresolved = $requirements->filter(
                fn (Requirement $requirement) =>
                    $requirement->status?->value !== 'confirmed'
            );

            $documentedUnresolved = !empty(
                $content['unresolved_requirements']
            );

            $documentedConfirmation = is_array($scope)
                && !empty($scope['requires_confirmation']);

            if (
                $unresolved->isNotEmpty() &&
                !$documentedUnresolved &&
                !$documentedConfirmation
            ) {
                $issues[] = $this->issue(
                    'UNRESOLVED_REQUIREMENTS_NOT_DOCUMENTED',
                    'high',
                    'unresolved_requirements',
                    'The analysis contains unresolved requirements, but the brief does not document them.'
                );
            }

            // Confirmed requirements must retain supporting evidence.
            foreach ($requirements as $requirement) {
                if ($requirement->status?->value !== 'confirmed') {
                    continue;
                }

                if (
                    !$requirement->source_phrase &&
                    empty($requirement->evidence)
                ) {
                    $issues[] = $this->issue(
                        'CONFIRMED_REQUIREMENT_WITHOUT_EVIDENCE',
                        'high',
                        'requirements',
                        "Confirmed requirement #{$requirement->id} has no supporting evidence."
                    );
                }
            }

            $warnings[] = $this->issue(
                'SEMANTIC_TRACEABILITY_REVIEW_REQUIRED',
                'medium',
                'brief_content',
                'Review generated statements against the original request. Structural validation cannot establish semantic support or detect every fabricated claim.'
            );
        }

        // Calculate structural quality score.
        $highIssues = collect($issues)
            ->where('severity', 'high')
            ->count();

        $mediumIssues = collect($issues)
            ->where('severity', 'medium')
            ->count();

        $score = max(
            0,
            100 - ($highIssues * 15) - ($mediumIssues * 5)
        );

        return [
            'is_valid' => count($issues) === 0,
            'score' => $score,
            'issues' => $issues,
            'warnings' => $warnings,
            'checked_at' => now()->toISOString(),
        ];
    }

    private function issue(
        string $code,
        string $severity,
        string $section,
        string $message,
    ): array {
        return [
            'code' => $code,
            'severity' => $severity,
            'section' => $section,
            'message' => $message,
        ];
    }
}
