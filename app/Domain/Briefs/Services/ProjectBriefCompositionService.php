<?php

namespace App\Domain\Briefs\Services;

use App\Infrastructure\AI\Contracts\LLMClientInterface;
use App\Infrastructure\AI\Prompts\ProjectBriefPrompt;
use App\Infrastructure\AI\Providers\AdaptionLabs\AdaptionLabsResponseParser;

final class ProjectBriefCompositionService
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

        return $this->parser->extractJson($response);
    }
}