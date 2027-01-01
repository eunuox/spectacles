<?php

namespace App\Domain\Briefs\Services;

use App\Exceptions\InvalidAIResponseException;
use App\Infrastructure\AI\Contracts\LLMClientInterface;
use App\Infrastructure\AI\Prompts\ProjectBriefPrompt;
use App\Infrastructure\AI\Providers\AdaptionLabs\AdaptionLabsResponseParser;

class ProjectBriefCompositionService
{
    public function __construct(
        private readonly LLMClientInterface $client,
        private readonly ProjectBriefPrompt $prompt,
        private readonly AdaptionLabsResponseParser $parser,
    ) {}

    public function compose(array $analysisResult): array
    {
        $response = $this->client->generate(
            instructions: $this->prompt->instructions(),
            input: json_encode(
                $analysisResult,
                JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT
            ),
            options: [
                // Uses services.adaption.max_output_tokens
                // through AdaptionLabsClient.
                'temperature' => 0.2,
            ],
        );

        $finishReason = $this->parser->extractFinishReason($response);

        if ($finishReason === 'length') {
            throw new InvalidAIResponseException(
                'Project brief generation was truncated because the output token limit was reached.'
            );
        }

        $content = $this->parser->extractJson($response);

        $requiredSections = [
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
            'requirement_traceability',
        ];

        foreach ($requiredSections as $section) {
            if (!array_key_exists($section, $content)) {
                throw new InvalidAIResponseException(
                    "Generated project brief is missing section: {$section}."
                );
            }
        }

        $arraySections = [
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

        if (
            !is_string($content['project_overview']) ||
            trim($content['project_overview']) === '' ||
            !is_array($content['scope'])
        ) {
            throw new InvalidAIResponseException(
                'Generated project brief contains invalid section types.'
            );
        }

        foreach ($arraySections as $section) {
            if (!is_array($content[$section])) {
                throw new InvalidAIResponseException(
                    "Generated project brief has an invalid section type: {$section}."
                );
            }
        }

        foreach (['in_scope', 'out_of_scope', 'requires_confirmation'] as $key) {
            if (
                !array_key_exists($key, $content['scope']) ||
                !is_array($content['scope'][$key])
            ) {
                throw new InvalidAIResponseException(
                    "Generated project brief has an invalid scope section: {$key}."
                );
            }
        }

        $this->validateRequirementTraceability(
            $content,
            $analysisResult['requirements'] ?? []
        );

        $this->validateRiskTraceability(
            $content['risks'],
            $analysisResult['risk_assessments'] ?? []
        );

        return $content;
    }

    private function validateRequirementTraceability(
        array $content,
        array $requirements
    ): void {
        $traceability = $content['requirement_traceability'];

        if (!is_array($traceability)) {
            throw new InvalidAIResponseException(
                'Requirement traceability must be an object.'
            );
        }

        $validRequirementIds = [];

        foreach ($requirements as $requirement) {
            if (isset($requirement['id'])) {
                $validRequirementIds[] = (int) $requirement['id'];
            }
        }

        foreach ($traceability as $path => $ids) {
            if (!is_string($path) || !is_array($ids) || $ids === []) {
                throw new InvalidAIResponseException(
                    'Requirement traceability contains an invalid mapping.'
                );
            }

            $statement = $this->resolveStatementPath($content, $path);

            if (
                !is_string($statement) ||
                trim($statement) === ''
            ) {
                throw new InvalidAIResponseException(
                    "Requirement traceability references an invalid statement path: {$path}."
                );
            }

            if (count($ids) !== count(array_unique($ids))) {
                throw new InvalidAIResponseException(
                    "Requirement traceability contains duplicate IDs at path: {$path}."
                );
            }

            foreach ($ids as $id) {
                if (
                    !is_int($id) ||
                    !in_array($id, $validRequirementIds, true)
                ) {
                    throw new InvalidAIResponseException(
                        "Requirement traceability contains an invalid requirement ID at path: {$path}."
                    );
                }
            }
        }

        if ($validRequirementIds !== [] && $traceability === []) {
            throw new InvalidAIResponseException(
                'Requirement traceability is empty despite the presence of analysed requirements.'
            );
        }
    }

    private function validateRiskTraceability(
        array $risks,
        array $riskAssessments
    ): void {
        $validRiskLevels = [];

        foreach ($riskAssessments as $assessment) {
            $id = $assessment['id'] ?? null;
            $level = $assessment['level'] ?? null;

            if ($level instanceof \BackedEnum) {
                $level = $level->value;
            }

            if (
                !is_int($id) ||
                !is_string($level) ||
                !in_array(
                    $level,
                    ['low', 'medium', 'high', 'critical'],
                    true
                )
            ) {
                throw new InvalidAIResponseException(
                    'Analysis contains an invalid risk assessment.'
                );
            }

            $validRiskLevels[$id] = $level;
        }

        $validRiskIds = array_keys($validRiskLevels);
        $usedRiskIds = [];

        foreach ($risks as $index => $risk) {
            if (!is_array($risk)) {
                throw new InvalidAIResponseException(
                    "Invalid risk object at index: {$index}."
                );
            }

            foreach (['risk', 'level', 'mitigation', 'source_risk_id'] as $field) {
                if (!array_key_exists($field, $risk)) {
                    throw new InvalidAIResponseException(
                        "Risk at index {$index} is missing field: {$field}."
                    );
                }
            }

            foreach (['risk', 'mitigation'] as $field) {
                if (
                    !is_string($risk[$field]) ||
                    trim($risk[$field]) === ''
                ) {
                    throw new InvalidAIResponseException(
                        "Risk at index {$index} has an invalid {$field}."
                    );
                }
            }

            if (
                !is_string($risk['level']) ||
                !in_array(
                    $risk['level'],
                    ['low', 'medium', 'high', 'critical'],
                    true
                )
            ) {
                throw new InvalidAIResponseException(
                    "Risk at index {$index} has an unsupported severity level."
                );
            }

            $sourceRiskId = $risk['source_risk_id'];

            if (
                !is_int($sourceRiskId) ||
                !array_key_exists($sourceRiskId, $validRiskLevels)
            ) {
                throw new InvalidAIResponseException(
                    "Risk at index {$index} references an invalid source risk ID."
                );
            }

            if (in_array($sourceRiskId, $usedRiskIds, true)) {
                throw new InvalidAIResponseException(
                    "Duplicate source risk ID: {$sourceRiskId}."
                );
            }

            if ($risk['level'] !== $validRiskLevels[$sourceRiskId]) {
                throw new InvalidAIResponseException(
                    "Risk at index {$index} does not preserve its source severity level."
                );
            }

            $usedRiskIds[] = $sourceRiskId;
        }

        $missingRiskIds = array_diff($validRiskIds, $usedRiskIds);

        if ($missingRiskIds !== []) {
            throw new InvalidAIResponseException(
                'Generated brief omitted one or more analysis risks.'
            );
        }
    }

    private function resolveStatementPath(
        array $content,
        string $path
    ): mixed {
        if ($path === 'project_overview') {
            return $content['project_overview'] ?? null;
        }

        $segments = explode('.', $path);

        // Structured risk statement paths:
        // risks.0.risk
        // risks.0.mitigation
        if (
            count($segments) === 3 &&
            $segments[0] === 'risks' &&
            ctype_digit($segments[1]) &&
            in_array($segments[2], ['risk', 'mitigation'], true)
        ) {
            $index = (int) $segments[1];

            return $content['risks'][$index][$segments[2]] ?? null;
        }

        $allowedRoots = [
            'objectives',
            'functional_requirements',
            'non_functional_requirements',
            'deliverables',
            'constraints_and_deadlines',
            'client_responsibilities',
            'developer_responsibilities',
            'assumptions',
            'dependencies',
            'unresolved_requirements',
            'open_questions',
            'acceptance_criteria',
            'implementation_considerations',
            'scope',
        ];

        if (!in_array($segments[0], $allowedRoots, true)) {
            return null;
        }

        $value = $content;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return null;
            }

            $value = $value[$segment];
        }

        return $value;
    }
}
