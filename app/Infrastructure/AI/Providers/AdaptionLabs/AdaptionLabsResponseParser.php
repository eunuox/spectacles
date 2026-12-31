<?php

namespace App\Infrastructure\AI\Providers\AdaptionLabs;

use App\Exceptions\InvalidAIResponseException;

final class AdaptionLabsResponseParser
{
    public function extractText(array $response): string
    {
        $text = $response['choices'][0]['message']['content'] ?? null;

        if (!is_string($text) || trim($text) === '') {
            throw new InvalidAIResponseException(
                'Adaption Labs returned no usable text.'
            );
        }

        return trim($text);
    }

    public function extractJson(array $response): array
    {
        $text = $this->extractText($response);

        try {
            $decoded = json_decode(
                $text,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $exception) {
            throw new InvalidAIResponseException(
                'AI returned invalid JSON.',
                previous: $exception
            );
        }

        if (!is_array($decoded)) {
            throw new InvalidAIResponseException(
                'AI response must contain a JSON object.'
            );
        }

        return $decoded;
    }

    public function extractUsage(array $response): array
    {
        return $response['usage'] ?? [];
    }

    public function extractFinishReason(array $response): ?string
    {
        $reason = $response['choices'][0]['finish_reason'] ?? null;

        return is_string($reason) ? $reason : null;
    }
}