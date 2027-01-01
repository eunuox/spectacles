<?php

namespace App\Application\Actions\Analysis;

use App\Application\DTOs\Analysis\AnalysisInputData;
use App\Application\DTOs\Evidence\EvidenceData;
use App\Application\DTOs\Risk\RiskAssessmentData;
use App\Domain\Evidence\Services\EvidenceVerificationService;
use App\Domain\Requirements\Services\RequirementClassificationService;
use App\Domain\Risk\Enums\RiskLevel;
use App\Domain\Risk\Services\RequirementRiskAssessmentService;
use App\Exceptions\EvidenceVerificationException;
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
                    /*
                     * Verify individual evidence entries.
                     * Unsupported evidence is never persisted.
                     */
                    $verifiedEvidence = [];

                    foreach ($item['evidence'] as $evidence) {
                        $evidenceData = new EvidenceData(
                            sourcePhrase: $evidence['source_phrase'],
                            context: $evidence['context'] ?? null,
                        );

                        if (
                            $this->evidenceVerifier->isVerified(
                                $analysis->source_request,
                                $evidenceData
                            )
                        ) {
                            $verifiedEvidence[] = $evidence;
                        }
                    }

                    /*
                     * Verify the requirement-level source phrase.
                     * Fabricated evidence must fail the analysis.
                     */
                    $sourcePhrase = $item['source_phrase'];

                    if ($sourcePhrase !== null) {
                        $sourcePhraseVerified =
                            $this->evidenceVerifier->isVerified(
                                $analysis->source_request,
                                new EvidenceData(
                                    sourcePhrase: $sourcePhrase
                                )
                            );

                        if (! $sourcePhraseVerified) {
                            throw new EvidenceVerificationException(
                                "Unverified source phrase for requirement: {$item['description']}"
                            );
                        }
                    }

                    $status = $item['status'];
                    $rationale = $item['rationale'] ?? null;

                    /*
                     * A confirmed requirement must have a verified
                     * source phrase and at least one verified evidence entry.
                     */
                    if (
                        $status === 'confirmed' &&
                        (
                            $sourcePhrase === null ||
                            $verifiedEvidence === []
                        )
                    ) {
                        $status = 'unclear';

                        $rationale = trim(
                            ($rationale ? $rationale . ' ' : '') .
                            'Original supporting evidence could not be verified verbatim. Manual review required.'
                        );
                    }

                    /*
                     * Persist the sanitized requirement.
                     */
                    $requirements[] = $analysis->requirements()->create([
                        'description' => $item['description'],
                        'status' => $status,
                        'source_phrase' => $sourcePhrase,
                        'rationale' => $rationale,
                        'evidence' => $verifiedEvidence,
                        'sort_order' => $item['sort_order'],
                    ]);
                }

                /*
                 * Process risk assessments.
                 */
                foreach ($result['risk_assessments'] as $risk) {
                    $index = $risk['requirement_index'];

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

                /*
                 * Process clarification questions.
                 */
                foreach ($result['clarification_questions'] as $question) {
                    $index = $question['requirement_index'];

                    $analysis->clarificationQuestions()->create([
                        'requirement_id' => $index !== null
                            ? $requirements[$index]->id
                            : null,
                        'question' => $question['question'],
                        'rationale' => $question['rationale'] ?? null,
                        'priority' => $question['priority'],
                    ]);
                }

                /*
                 * Mark analysis as completed.
                 */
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
        /*
         * Validate required top-level fields.
         */
        foreach (
            [
                'summary',
                'requirements',
                'risk_assessments',
                'clarification_questions',
            ] as $key
        ) {
            if (! array_key_exists($key, $result)) {
                throw ValidationException::withMessages([
                    'ai_response' => "AI response is missing: {$key}.",
                ]);
            }
        }

        /*
         * Validate top-level data types.
         */
        if (
            ! is_string($result['summary']) ||
            trim($result['summary']) === '' ||
            ! is_array($result['requirements']) ||
            ! array_is_list($result['requirements']) ||
            ! is_array($result['risk_assessments']) ||
            ! array_is_list($result['risk_assessments']) ||
            ! is_array($result['clarification_questions']) ||
            ! array_is_list($result['clarification_questions'])
        ) {
            throw ValidationException::withMessages([
                'ai_response' => 'Invalid analysis response structure.',
            ]);
        }

        /*
         * Validate requirements and prevent duplicates.
         */
        $seenDescriptions = [];

        foreach ($result['requirements'] as $index => $requirement) {
            if (
                ! is_array($requirement) ||
                ! isset($requirement['description']) ||
                ! is_string($requirement['description']) ||
                trim($requirement['description']) === '' ||
                ! isset($requirement['status']) ||
                ! in_array($requirement['status'], [
                    'confirmed',
                    'unclear',
                    'missing',
                ], true) ||
                ! array_key_exists('source_phrase', $requirement) ||
                ! isset($requirement['evidence']) ||
                ! is_array($requirement['evidence']) ||
                ! array_is_list($requirement['evidence']) ||
                ! isset($requirement['sort_order']) ||
                ! is_int($requirement['sort_order']) ||
                $requirement['sort_order'] < 0
            ) {
                throw ValidationException::withMessages([
                    'requirements' =>
                        "Invalid requirement structure at index {$index}.",
                ]);
            }

            $normalizedDescription = mb_strtolower(
                trim($requirement['description'])
            );

            if (isset($seenDescriptions[$normalizedDescription])) {
                throw ValidationException::withMessages([
                    'requirements' =>
                        "Duplicate requirement description at index {$index}.",
                ]);
            }

            $seenDescriptions[$normalizedDescription] = true;

            /*
             * Validate source phrase structure.
             */
            if (
                $requirement['source_phrase'] !== null &&
                (
                    ! is_string($requirement['source_phrase']) ||
                    trim($requirement['source_phrase']) === ''
                )
            ) {
                throw ValidationException::withMessages([
                    'requirements' =>
                        "Invalid source phrase at requirement index {$index}.",
                ]);
            }

            /*
             * Missing requirements cannot contain source evidence.
             */
            if (
                $requirement['status'] === 'missing' &&
                (
                    $requirement['source_phrase'] !== null ||
                    $requirement['evidence'] !== []
                )
            ) {
                throw ValidationException::withMessages([
                    'requirements' =>
                        "Missing requirement at index {$index} cannot contain source evidence.",
                ]);
            }

            /*
             * Confirmed requirements must initially contain evidence.
             * Evidence verification happens separately.
             */
            if (
                $requirement['status'] === 'confirmed' &&
                (
                    $requirement['source_phrase'] === null ||
                    $requirement['evidence'] === []
                )
            ) {
                throw ValidationException::withMessages([
                    'requirements' =>
                        "Confirmed requirement at index {$index} must contain supporting evidence.",
                ]);
            }

            /*
             * Unclear requirements must explain their ambiguity.
             */
            if (
                $requirement['status'] === 'unclear' &&
                (
                    ! isset($requirement['rationale']) ||
                    ! is_string($requirement['rationale']) ||
                    trim($requirement['rationale']) === ''
                )
            ) {
                throw ValidationException::withMessages([
                    'requirements' =>
                        "Unclear requirement at index {$index} must explain its ambiguity.",
                ]);
            }

            if (
                isset($requirement['rationale']) &&
                ! is_string($requirement['rationale'])
            ) {
                throw ValidationException::withMessages([
                    'requirements' =>
                        "Invalid rationale at requirement index {$index}.",
                ]);
            }

            /*
             * Validate individual evidence entries.
             */
            foreach (
                $requirement['evidence'] as $evidenceIndex => $evidence
            ) {
                if (
                    ! is_array($evidence) ||
                    ! isset($evidence['source_phrase']) ||
                    ! is_string($evidence['source_phrase']) ||
                    trim($evidence['source_phrase']) === '' ||
                    (
                        isset($evidence['context']) &&
                        ! is_string($evidence['context'])
                    )
                ) {
                    throw ValidationException::withMessages([
                        'evidence' =>
                            "Invalid evidence at requirement {$index}, evidence {$evidenceIndex}.",
                    ]);
                }
            }
        }

        /*
         * Validate risk assessments and requirement references.
         */
        foreach ($result['risk_assessments'] as $index => $risk) {
            if (
                ! is_array($risk) ||
                ! array_key_exists('requirement_index', $risk) ||
                ! (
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
                ! isset($risk['level']) ||
                ! in_array($risk['level'], [
                    'low',
                    'medium',
                    'high',
                    'critical',
                ], true) ||
                ! isset($risk['score']) ||
                ! is_int($risk['score']) ||
                $risk['score'] < 1 ||
                $risk['score'] > 100 ||
                ! isset($risk['explanation']) ||
                ! is_string($risk['explanation']) ||
                trim($risk['explanation']) === '' ||
                (
                    isset($risk['mitigation']) &&
                    ! is_string($risk['mitigation'])
                )
            ) {
                throw ValidationException::withMessages([
                    'risk_assessments' =>
                        "Invalid risk assessment at index {$index}.",
                ]);
            }
        }

        /*
         * Validate clarification questions and requirement references.
         */
        foreach (
            $result['clarification_questions'] as $index => $question
        ) {
            if (
                ! is_array($question) ||
                ! array_key_exists('requirement_index', $question) ||
                ! (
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
                ! isset($question['question']) ||
                ! is_string($question['question']) ||
                trim($question['question']) === '' ||
                ! isset($question['priority']) ||
                ! is_int($question['priority']) ||
                $question['priority'] < 1 ||
                (
                    isset($question['rationale']) &&
                    ! is_string($question['rationale'])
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
