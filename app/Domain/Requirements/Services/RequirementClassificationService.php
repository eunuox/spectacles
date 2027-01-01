<?php

namespace App\Domain\Requirements\Services;

use App\Exceptions\InvalidAIResponseException;
use App\Application\DTOs\Analysis\AnalysisInputData;
use App\Infrastructure\AI\Contracts\LLMClientInterface;
use App\Infrastructure\AI\Prompts\RequirementAnalysisPrompt;
use App\Infrastructure\AI\Providers\AdaptionLabs\AdaptionLabsResponseParser;

final class RequirementClassificationService
{
    public function __construct(
        private readonly LLMClientInterface $client,
        private readonly RequirementAnalysisPrompt $prompt,
        private readonly AdaptionLabsResponseParser $parser,
    ) {}

    public function analyse(AnalysisInputData $input): array
    {
        $response = $this->client->generate(
            instructions: $this->prompt->instructions(),
            input: $input->sourceRequest,
            options: [
                // Inherits services.adaption.max_output_tokens.
                'temperature' => 0.2,
            ],
        );

        $finishReason = $this->parser->extractFinishReason($response);

        if ($finishReason === 'length') {
            throw new InvalidAIResponseException(
                'AI analysis response was truncated because the output token limit was reached.'
            );
        }

        return $this->parser->extractJson($response);
    }
}
