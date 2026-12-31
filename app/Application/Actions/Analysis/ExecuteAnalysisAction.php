<?php

namespace App\Application\Actions\Analysis;

use App\Application\DTOs\Analysis\AnalysisInputData;
use App\Application\DTOs\Evidence\EvidenceData;
use App\Application\DTOs\Risk\RiskAssessmentData;
use App\Domain\Evidence\Services\EvidenceVerificationService;
use App\Domain\Requirements\Services\RequirementClassificationService;
use App\Domain\Risk\Enums\RiskLevel;
use App\Domain\Risk\Services\RequirementRiskAssessmentService;
use App\Models\Analysis;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ExecuteAnalysisAction
{
    public function __construct(
        private readonly RequirementClassificationService $classificationService,
        private readonly EvidenceVerificationService $evidenceVerifier,
        private readonly RequirementRiskAssessmentService $riskService,
    ) {}

    public function execute(Analysis $analysis): Analysis
    {
        $analysis->update([
            'status' => 'processing',
            'started_at' => now(),
            'completed_at' => null,
            'error_message' => null,
        ]);

        try {
            $result = $this->classificationService->analyse(
                new AnalysisInputData($analysis->source_request)
            );

            $this->validateResult($result);

            return DB::transaction(function () use ($analysis, $result) {
                $analysis->requirements()->delete();
                $analysis->riskAssessments()->delete();
                $analysis->clarificationQuestions()->delete();

                $requirements = [];

                foreach ($result['requirements'] as $item) {
                    foreach ($item['evidence'] as $evidence) {
                        $this->evidenceVerifier->verify(
                            $analysis->source_request,
                            new EvidenceData(
                                sourcePhrase: $evidence['source_phrase'],
                                context: $evidence['context'] ?? null,
                            )
                        );
                    }

                    $requirements[] = $analysis->requirements()->create([
                        'description' => $item['description'],
                        'status' => $item['status'],
                        'source_phrase' => $item['source_phrase'] ?? null,
                        'rationale' => $item['rationale'] ?? null,
                        'evidence' => $item['evidence'],
                        'sort_order' => $item['sort_order'],
                    ]);
                }

                foreach ($result['risk_assessments'] as $risk) {
                    $index = $risk['requirement_index'];

                    if (
                        $index !== null &&
                        !array_key_exists($index, $requirements)
                    ) {
                        throw ValidationException::withMessages([
                            'risk_assessments' =>
                                "Risk references invalid requirement index: {$index}.",
                        ]);
                    }

                    $assessment = $this->riskService->assess(
                        new RiskAssessmentData(
                            level: RiskLevel::from($risk['level']),
                            score: $risk['score'],
                            explanation: $risk['explanation'],
                            mitigation: $risk['mitigation'] ?? null,
                        )
                    );

                    $analysis->riskAssessments()->create([
                        'requirement_id' => $index !== null
                            ? $requirements[$index]->id
                            : null,
                        'level' => $assessment->level,
                        'score' => $assessment->score,
                        'explanation' => $assessment->explanation,
                        'mitigation' => $assessment->mitigation,
                    ]);
                }

                foreach ($result['clarification_questions'] as $question) {
                    $index = $question['requirement_index'];

                    if (
                        $index !== null &&
                        !array_key_exists($index, $requirements)
                    ) {
                        throw ValidationException::withMessages([
                            'clarification_questions' =>
                                "Clarification question references invalid requirement index: {$index}.",
                        ]);
                    }

                    $analysis->clarificationQuestions()->create([
                        'requirement_id' => $index !== null
                            ? $requirements[$index]->id
                            : null,
                        'question' => $question['question'],
                        'rationale' => $question['rationale'] ?? null,
                        'priority' => $question['priority'],
                    ]);
                }

                $analysis->update([
                    'status' => 'completed',
                    'result_summary' => $result['summary'],
                    'completed_at' => now(),
                ]);

                return $analysis->fresh([
                    'requirements',
                    'riskAssessments',
                    'clarificationQuestions',
                ]);
            });
        } catch (\Throwable $exception) {
            $analysis->update([
                'status' => 'failed',
                'error_message' => $exception->getMessage(),
                'completed_at' => now(),
            ]);

            throw $exception;
        }
    }

    private function validateResult(array $result): void
    {
        foreach ([
            'summary',
            'requirements',
            'risk_assessments',
            'clarification_questions',
        ] as $key) {
            if (!array_key_exists($key, $result)) {
                throw ValidationException::withMessages([
                    'ai_response' => "AI response is missing: {$key}",
                ]);
            }
        }

        if (
            !is_string($result['summary']) ||
            trim($result['summary']) === '' ||
            !is_array($result['requirements']) ||
            !array_is_list($result['requirements']) ||
            !is_array($result['risk_assessments']) ||
            !array_is_list($result['risk_assessments']) ||
            !is_array($result['clarification_questions']) ||
            !array_is_list($result['clarification_questions'])
        ) {
            throw ValidationException::withMessages([
                'ai_response' => 'Invalid analysis response structure.',
            ]);
        }

        foreach ($result['requirements'] as $index => $requirement) {
            if (
                !is_array($requirement) ||
                !isset($requirement['description']) ||
                !is_string($requirement['description']) ||
                trim($requirement['description']) === '' ||
                !isset($requirement['status']) ||
                !in_array($requirement['status'], [
                    'confirmed',
                    'unclear',
                    'missing',
                ], true) ||
                !isset($requirement['evidence']) ||
                !is_array($requirement['evidence']) ||
                !array_is_list($requirement['evidence']) ||
                !isset($requirement['sort_order']) ||
                !is_int($requirement['sort_order'])
            ) {
                throw ValidationException::withMessages([
                    'requirements' =>
                        "Invalid requirement structure at index {$index}.",
                ]);
            }

            if (
                $requirement['status'] === 'missing' &&
                $requirement['evidence'] !== []
            ) {
                throw ValidationException::withMessages([
                    'requirements' =>
                        "Missing requirement at index {$index} cannot contain evidence.",
                ]);
            }

            foreach ($requirement['evidence'] as $evidenceIndex => $evidence) {
                if (
                    !is_array($evidence) ||
                    !isset($evidence['source_phrase']) ||
                    !is_string($evidence['source_phrase']) ||
                    trim($evidence['source_phrase']) === '' ||
                    (
                        isset($evidence['context']) &&
                        !is_string($evidence['context'])
                    )
                ) {
                    throw ValidationException::withMessages([
                        'evidence' =>
                            "Invalid evidence at requirement {$index}, evidence {$evidenceIndex}.",
                    ]);
                }
            }
        }

        foreach ($result['risk_assessments'] as $index => $risk) {
            if (
                !is_array($risk) ||
                !array_key_exists('requirement_index', $risk) ||
                !(
                    $risk['requirement_index'] === null ||
                    (
                        is_int($risk['requirement_index']) &&
                        $risk['requirement_index'] >= 0 &&
                        array_key_exists(
                            $risk['requirement_index'],
                            $result['requirements']
                        )
                    )
                ) ||
                !isset($risk['level']) ||
                !in_array($risk['level'], [
                    'low',
                    'medium',
                    'high',
                    'critical',
                ], true) ||
                !isset($risk['score']) ||
                !is_int($risk['score']) ||
                $risk['score'] < 1 ||
                $risk['score'] > 100 ||
                !isset($risk['explanation']) ||
                !is_string($risk['explanation']) ||
                trim($risk['explanation']) === '' ||
                (
                    isset($risk['mitigation']) &&
                    !is_string($risk['mitigation'])
                )
            ) {
                throw ValidationException::withMessages([
                    'risk_assessments' =>
                        "Invalid risk assessment at index {$index}.",
                ]);
            }
        }

        foreach ($result['clarification_questions'] as $index => $question) {
            if (
                !is_array($question) ||
                !array_key_exists('requirement_index', $question) ||
                !(
                    $question['requirement_index'] === null ||
                    (
                        is_int($question['requirement_index']) &&
                        $question['requirement_index'] >= 0 &&
                        array_key_exists(
                            $question['requirement_index'],
                            $result['requirements']
                        )
                    )
                ) ||
                !isset($question['question']) ||
                !is_string($question['question']) ||
                trim($question['question']) === '' ||
                !isset($question['priority']) ||
                !is_int($question['priority']) ||
                $question['priority'] < 1 ||
                (
                    isset($question['rationale']) &&
                    !is_string($question['rationale'])
                )
            ) {
                throw ValidationException::withMessages([
                    'clarification_questions' =>
                        "Invalid clarification question at index {$index}.",
                ]);
            }
        }
    }
}
