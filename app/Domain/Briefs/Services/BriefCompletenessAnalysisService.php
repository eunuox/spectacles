<?php

namespace App\Domain\Briefs\Services;

use App\Models\Brief;
use App\Models\Requirement;
use Illuminate\Support\Collection;

final class BriefCompletenessAnalysisService
{
    public function analyze(Brief $brief): array
    {
        $content = is_array($brief->content)
            ? $brief->content
            : [];

        $analysis = $brief->analysis()
            ->with([
                'requirements',
                'riskAssessments',
                'clarificationQuestions',
            ])
            ->first();

        if (!$analysis) {
            return $this->emptyResult();
        }

        $requirements = $analysis->requirements;
        $risks = $analysis->riskAssessments;
        $questions = $analysis->clarificationQuestions;

        $issues = [];
        $warnings = [];

        $representedRequirementIds = $this->representedRequirementIds(
            $content,
            $requirements
        );

        $requirementCoverage = $this->coverage(
            $requirements->count(),
            count($representedRequirementIds)
        );

        // Detect requirements absent from the generated brief.
        foreach ($requirements as $requirement) {
            if (in_array(
                $requirement->id,
                $representedRequirementIds,
                true
            )) {
                continue;
            }

            $issues[] = $this->requirementIssue(
                'UNREPRESENTED_REQUIREMENT',
                'medium',
                $requirement,
                'This requirement is not represented in the brief traceability mappings.'
            );
        }

        // Every unresolved requirement should have a clarification question.
        $questionsByRequirement = $questions
            ->filter(fn ($question) => $question->requirement_id !== null)
            ->groupBy('requirement_id');

        foreach ($requirements as $requirement) {
            if ($requirement->status?->value === 'confirmed') {
                continue;
            }

            $linkedQuestions = $questionsByRequirement->get(
                $requirement->id,
                collect()
            );

            $hasOpenQuestion = $linkedQuestions->contains(
                fn ($question) => $question->status === 'open'
            );

            if (!$hasOpenQuestion) {
                $issues[] = $this->requirementIssue(
                    'MISSING_CLARIFICATION_QUESTION',
                    'high',
                    $requirement,
                    'This unresolved requirement has no open clarification question linked to it.'
                );
            }
        }

        // Validate risk provenance using source risk IDs.
        $briefRisks = is_array($content['risks'] ?? null)
            ? $content['risks']
            : [];

        $validAnalysisRiskIds = $risks
            ->pluck('id')
            ->all();

        $seenRiskIds = [];
        $representedRiskIds = [];

        foreach ($briefRisks as $index => $briefRisk) {
            if (!is_array($briefRisk)) {
                continue;
            }

            $sourceRiskId = $briefRisk['source_risk_id'] ?? null;

            if (
                !is_int($sourceRiskId) ||
                !in_array($sourceRiskId, $validAnalysisRiskIds, true)
            ) {
                $warnings[] = [
                    'code' => 'INVALID_RISK_REFERENCE',
                    'severity' => 'medium',
                    'section' => "risks.{$index}.source_risk_id",
                    'source_risk_id' => $sourceRiskId,
                    'message' => 'The brief risk references an invalid or unknown analysis risk ID.',
                ];

                continue;
            }

            if (in_array($sourceRiskId, $seenRiskIds, true)) {
                $warnings[] = [
                    'code' => 'DUPLICATE_RISK_REFERENCE',
                    'severity' => 'medium',
                    'section' => "risks.{$index}.source_risk_id",
                    'source_risk_id' => $sourceRiskId,
                    'message' => 'Multiple brief risks reference the same analysis risk ID.',
                ];

                continue;
            }

            $seenRiskIds[] = $sourceRiskId;
            $representedRiskIds[] = $sourceRiskId;
        }

        // Check every analysis risk for mitigation and representation.
        foreach ($risks as $risk) {
            if (
                !is_string($risk->mitigation) ||
                trim($risk->mitigation) === ''
            ) {
                $issues[] = [
                    'code' => 'RISK_WITHOUT_MITIGATION',
                    'severity' => 'high',
                    'risk_id' => $risk->id,
                    'message' => 'An analysis risk has no mitigation strategy.',
                ];
            }

            if (!in_array(
                $risk->id,
                $representedRiskIds,
                true
            )) {
                $warnings[] = [
                    'code' => 'ANALYSIS_RISK_NOT_IN_BRIEF',
                    'severity' => 'medium',
                    'risk_id' => $risk->id,
                    'message' => 'An analysis risk is not represented by a valid source risk reference in the generated brief.',
                ];
            }
        }

        // Calculate risk coverage using validated source risk IDs.
        $riskCoverage = $this->coverage(
            $risks->count(),
            count($representedRiskIds)
        );

        // Validate acceptance criteria.
        if (empty($content['acceptance_criteria'])) {
            $warnings[] = [
                'code' => 'ACCEPTANCE_CRITERIA_NOT_DEFINED',
                'severity' => 'medium',
                'section' => 'acceptance_criteria',
                'message' => 'The brief has no acceptance criteria.',
            ];
        }

        // Validate responsibilities.
        foreach ([
            'client_responsibilities',
            'developer_responsibilities',
        ] as $section) {
            if (empty($content[$section])) {
                $warnings[] = [
                    'code' => 'RESPONSIBILITIES_NOT_DEFINED',
                    'severity' => 'low',
                    'section' => $section,
                    'message' => "The {$section} section is empty.",
                ];
            }
        }

        // Question coverage.
        $linkedQuestionRequirementIds = $questions
            ->where('status', 'open')
            ->whereNotNull('requirement_id')
            ->pluck('requirement_id')
            ->unique()
            ->values()
            ->all();

        $unresolvedRequirements = $requirements->filter(
            fn (Requirement $requirement) =>
                $requirement->status?->value !== 'confirmed'
        );

        $coveredUnresolvedCount = $unresolvedRequirements->filter(
            fn (Requirement $requirement) =>
                in_array(
                    $requirement->id,
                    $linkedQuestionRequirementIds,
                    true
                )
        )->count();

        return [
            'is_complete' => count($issues) === 0,
            'issues' => $issues,
            'warnings' => $warnings,

            'coverage' => [
                'requirements' => $requirementCoverage,
                'risks' => $riskCoverage,
                'clarification_questions' => [
                    'total_unresolved_requirements' =>
                        $unresolvedRequirements->count(),

                    'covered_requirements' =>
                        $coveredUnresolvedCount,

                    'uncovered_requirements' =>
                        $unresolvedRequirements->count()
                        - $coveredUnresolvedCount,

                    'coverage_percentage' =>
                        $this->percentage(
                            $unresolvedRequirements->count(),
                            $coveredUnresolvedCount
                        ),
                ],
            ],

            'checked_at' => now()->toISOString(),
        ];
    }

    private function representedRequirementIds(
        array $content,
        Collection $requirements
    ): array {
        $traceability = $content['requirement_traceability'] ?? [];

        if (!is_array($traceability)) {
            return [];
        }

        $validIds = $requirements->pluck('id')->all();

        $represented = [];

        foreach ($traceability as $path => $ids) {
            if (
                !is_string($path) ||
                !is_array($ids) ||
                $ids === []
            ) {
                continue;
            }

            $statement = data_get($content, $path);

            if (!is_string($statement) || trim($statement) === '') {
                continue;
            }

            foreach ($ids as $id) {
                if (
                    is_int($id) &&
                    in_array($id, $validIds, true)
                ) {
                    $represented[] = $id;
                }
            }
        }

        return array_values(array_unique($represented));
    }

    private function coverage(int $total, int $represented): array
    {
        return [
            'total' => $total,
            'represented' => $represented,
            'unrepresented' => max(0, $total - $represented),
            'percentage' => $this->percentage($total, $represented),
        ];
    }

    private function percentage(int $total, int $represented): float
    {
        return $total > 0
            ? round(($represented / $total) * 100, 2)
            : 0.0;
    }

    private function requirementIssue(
        string $code,
        string $severity,
        Requirement $requirement,
        string $message
    ): array {
        return [
            'code' => $code,
            'severity' => $severity,
            'requirement_id' => $requirement->id,
            'description' => $requirement->description,
            'message' => $message,
        ];
    }

    private function emptyResult(): array
    {
        return [
            'is_complete' => true,
            'issues' => [],
            'warnings' => [],
            'coverage' => [
                'requirements' => $this->coverage(0, 0),
                'risks' => $this->coverage(0, 0),
                'clarification_questions' => [
                    'total_unresolved_requirements' => 0,
                    'covered_requirements' => 0,
                    'uncovered_requirements' => 0,
                    'coverage_percentage' => 0.0,
                ],
            ],
            'checked_at' => now()->toISOString(),
        ];
    }
}
