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
                'max_output_tokens' => 4000,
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

        foreach (
            ['in_scope', 'out_of_scope', 'requires_confirmation'] as $key
        ) {
            if (
                !array_key_exists($key, $content['scope']) ||
                !is_array($content['scope'][$key])
            ) {
                throw new InvalidAIResponseException(
                    "Generated project brief has an invalid scope section: {$key}."
                );
            }
        }

        return $content;
    }
}
